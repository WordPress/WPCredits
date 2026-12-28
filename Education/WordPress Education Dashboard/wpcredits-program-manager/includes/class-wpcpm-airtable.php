<?php
/**
 * Airtable REST API client.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Airtable client, shared by every module and tool.
 *
 * Pages are fetched one at a time rather than in a `do…while` loop so a sync can
 * stop mid-table when its time budget runs out and resume from the stored offset
 * on the next cron tick.
 *
 * Reads are the common case. Records are written through three calls (DUPLICATES-11):
 * `create_records()`, which the modules use to add rows; `update_records()`, which they use to
 * change rows, as the Mentor Status Checker does to move a mentor's status; and
 * `delete_records()`, which exists for the Student Duplicate Finder alone (its spec's 2.5 and
 * 7.3) and is the plugin's only delete in Airtable. Writing records needs the
 * `data.records:write` scope on the token, which a read-only token will not have. The base's
 * structure is changed by `create_field()` alone, which adds a column with the schema token and
 * never removes one.
 *
 * Every request goes through `request()`, which keeps this process under Airtable's
 * five-a-second ceiling and honors a 429 for as long as Airtable asked. Both matter
 * because a 429 does not refuse one request, it refuses every request for the base for
 * thirty seconds - from every client - and two live-read paths on this site can be
 * reached by Subscriber-based accounts.
 *
 * **Closed once the site keeps both records** (`is_closed()`): no request leaves then, whoever asks, and each
 * call answers `wpcpm_airtable_closed`. The one way past it is `by_hand()`, for the WP-CLI commands a person runs
 * to read the old base. No filter and no setting opens it.
 */
class WPCPM_Airtable {

	const API_BASE  = 'https://api.airtable.com/v0';
	const PAGE_SIZE = 100;

	/**
	 * Where the last schema read is kept for the track editor's line.
	 *
	 * @var string
	 */
	const SCHEMA_TRANSIENT = 'wpcpm_airtable_schema';

	/**
	 * How long that copy serves before the editor reads the base again: fifteen minutes.
	 *
	 * @var int
	 */
	const SCHEMA_TTL = 900;

	/**
	 * Where the bases the token can open are kept for the Settings screen's Base ID list.
	 *
	 * @var string
	 */
	const BASES_TRANSIENT = 'wpcpm_airtable_bases';

	/**
	 * Where the options of the single-select columns the Settings screen lists are kept, one entry a
	 * base, table and column.
	 *
	 * @var string
	 */
	const OPTIONS_TRANSIENT = 'wpcpm_airtable_options';

	/**
	 * How long those two lists serve before the screen reads them again: a day. They change when
	 * somebody edits the base's structure, which is rare, and a value saved that a stale list lacks
	 * is still offered, so nothing is lost while a list waits to be read again.
	 *
	 * @var int
	 */
	const LISTS_TTL = 86400;

	/**
	 * Where the Settings screen remembers a read of the bases or of the schema that failed, one entry a
	 * read and a token and base, so the screens that draw lists from them do not each wait again on an
	 * Airtable that did not answer (`WPCPM_Settings_Choices`). Dropped with the lists
	 * (`forget_lists()`).
	 *
	 * @var string
	 */
	const FAILED_TRANSIENT = 'wpcpm_airtable_failed';

	/**
	 * How long a failed read is remembered before it is asked again: five minutes. Long enough that a
	 * hanging Airtable costs one wait, not one a draw, and short enough that a screen opened a little
	 * later reads the lists again without anybody asking.
	 *
	 * @var int
	 */
	const FAILED_TTL = 300;

	/**
	 * The most pages of bases one read asks for, so a list Airtable kept paging could not hold a
	 * page draw for ever.
	 *
	 * @var int
	 */
	const BASES_PAGES = 10;

	/**
	 * The shape of an Airtable record ID: `rec` and fourteen alphanumerics.
	 *
	 * Held on the client because it is a fact about Airtable, and every module that stores,
	 * receives or fences on a record ID tests it. The only shared copy used to live on the
	 * Mentors sync, which made the Institutions policy depend on the Mentors module for the
	 * one check its whole fence rests on; `WPCPM_Mentors_Sync::is_record_id()` is an alias of
	 * `is_record_id()` below for one release.
	 */
	const RECORD_ID_PATTERN = '/^rec[A-Za-z0-9]{14}$/';

	/**
	 * Airtable's published ceiling: five requests per second per base.
	 *
	 * The sixth is not queued, it is answered 429, and from that moment the base
	 * refuses every request for thirty seconds. RATE_WINDOW is the second the five are
	 * counted over.
	 */
	const RATE_LIMIT  = 5;
	const RATE_WINDOW = 1;

	/** Seconds to stay away after a 429 that does not say. Airtable sends 30. */
	const BACKOFF_DEFAULT = 30;

	/** Longest remaining backoff a cron or WP-CLI process sleeps out rather than refuses. */
	const BACKOFF_SLEEP_MAX = 5;

	/** Option holding the Unix time until which the base has asked to be left alone. */
	const BACKOFF_OPTION = 'wpcpm_airtable_backoff';

	/**
	 * Plugin settings.
	 *
	 * @var array
	 */
	private $settings;

	/**
	 * Start times of the requests this process made within the last RATE_WINDOW, oldest first.
	 *
	 * @var float[]
	 */
	private static $recent = array();

	/**
	 * Unix time until which requests are refused, 0 when they are not.
	 *
	 * Mirrors BACKOFF_OPTION for the process that saw the 429, so it does not go back
	 * to the database to learn what it was just told.
	 *
	 * @var int
	 */
	private static $backoff_until = 0;

	/**
	 * Stand-in for `microtime( true )`. Null means the real clock. See for_tests().
	 *
	 * @var callable|null
	 */
	private static $clock = null;

	/**
	 * Stand-in for sleeping. Null means really sleeping. See for_tests().
	 *
	 * @var callable|null
	 */
	private static $sleeper = null;

	/**
	 * Stand-in for the "may this process block for a few seconds" check. See for_tests().
	 *
	 * @var callable|null
	 */
	private static $can_wait = null;

	/**
	 * Whether a command run by hand holds the old base open. See by_hand().
	 *
	 * @var bool
	 */
	private static $by_hand = false;

	/**
	 * Whether by_hand() has asked to be closed when the request shuts down. Asked once.
	 *
	 * @var bool
	 */
	private static $closes_at_shutdown = false;

	/**
	 * Constructor.
	 *
	 * @param array|null $settings Optional settings override.
	 */
	public function __construct( $settings = null ) {
		$this->settings = is_array( $settings ) ? $settings : WPCPM_Settings::get();
	}

	/**
	 * Seconds one request of this client may take before WordPress gives up on it (1.123.95).
	 *
	 * Twenty for every client, as before; a caller that has a person waiting on a bounded errand, the status a finished
	 * Feedback form 3 sets, asks its own client for less (`set_timeout()`), and no other client changes.
	 *
	 * @var float
	 */
	private $timeout = 20;

	/**
	 * Set how long each request of this client may take, from one second up to the usual twenty.
	 *
	 * @param float $seconds Seconds.
	 * @return $this
	 */
	public function set_timeout( $seconds ) {
		$this->timeout = max( 1, min( 20, (float) $seconds ) );

		return $this;
	}

	/**
	 * Fetch a single page of records.
	 *
	 * @param string $table  Table ID or name.
	 * @param array  $args   {
	 *     Optional query arguments.
	 *
	 *     @type string   $formula filterByFormula expression.
	 *     @type string[] $fields  Field names to return, or field IDs. All fields when empty.
	 *     @type string   $offset  Pagination offset from a previous response.
	 *     @type bool     $by_id   Key each record's fields by field ID rather than by name
	 *                             (`returnFieldsByFieldId`), so a read pinned to field IDs, as the
	 *                             outcome figures are, does not depend on what the columns are
	 *                             called. Off by default.
	 * }
	 * @return array|WP_Error `array( 'records' => array, 'offset' => string|null )`.
	 */
	public function fetch_page( $table, array $args = array() ) {
		$guard = $this->guard();
		if ( is_wp_error( $guard ) ) {
			return $guard;
		}

		if ( empty( $table ) ) {
			return new WP_Error( 'wpcpm_no_table', self::site_keeps_people() ? __( 'No table of the old base is set for this. Tell the person who maintains the site.', 'wpcredits-program-manager' ) : __( 'No Airtable table was specified.', 'wpcredits-program-manager' ) );
		}

		$query = array( 'pageSize' => self::PAGE_SIZE );

		if ( ! empty( $args['formula'] ) ) {
			$query['filterByFormula'] = $args['formula'];
		}
		if ( ! empty( $args['offset'] ) ) {
			$query['offset'] = $args['offset'];
		}
		if ( ! empty( $args['by_id'] ) ) {
			$query['returnFieldsByFieldId'] = 'true';
		}

		$url = $this->query_url( $table, $query );

		// Airtable expects repeated `fields[]=` params, which http_build_query() would
		// write as `fields[0]=`, so they are appended by hand, encoded the same way.
		if ( ! empty( $args['fields'] ) ) {
			foreach ( (array) $args['fields'] as $field ) {
				$url .= '&fields%5B%5D=' . rawurlencode( $field );
			}
		}

		$response = $this->request( $url );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		return array(
			'records' => ( ! empty( $response['records'] ) && is_array( $response['records'] ) ) ? $response['records'] : array(),
			'offset'  => isset( $response['offset'] ) ? (string) $response['offset'] : null,
		);
	}

	/**
	 * Walk every page of a table. Use only where the record count is known small.
	 *
	 * One read stops at a hundred pages, ten thousand rows. A table with more than that still has an
	 * offset to give, and the rows read so far are a part of it a caller would count as the whole: so
	 * that read answers `wpcpm_airtable_capped` instead (1.123.58, LOG-23), and nothing is counted.
	 *
	 * @param string $table Table ID or name.
	 * @param array  $args  See fetch_page().
	 * @return array|WP_Error Flat list of records.
	 */
	public function fetch_all( $table, array $args = array() ) {
		$records = array();
		$offset  = null;
		$safety  = 0;

		do {
			$args['offset'] = $offset;
			$page           = $this->fetch_page( $table, $args );

			if ( is_wp_error( $page ) ) {
				return $page;
			}

			$records = array_merge( $records, $page['records'] );
			$offset  = $page['offset'];
			++$safety;
		} while ( $offset && $safety < 100 );

		if ( $offset ) {
			return new WP_Error(
				'wpcpm_airtable_capped',
				sprintf(
					/* translators: %s: the most rows one read takes, as a number. */
					self::site_keeps_people() ? __( 'The old base has more than %s rows to give for this read, and one read stops at that many, so nothing was counted.', 'wpcredits-program-manager' ) : __( 'Airtable has more than %s rows to give for this read, and one read stops at that many, so nothing was counted.', 'wpcredits-program-manager' ),
					number_format_i18n( 10000 )
				)
			);
		}

		return $records;
	}

	/**
	 * Read a single record.
	 *
	 * Used to re-confirm a value immediately before writing over it, so a change
	 * someone else made in Airtable since the queue was built is not clobbered.
	 *
	 * @param string $table     Table ID or name.
	 * @param string $record_id Airtable record ID.
	 * @return array|WP_Error Record array with `id` and `fields`.
	 */
	public function get_record( $table, $record_id ) {
		$guard = $this->guard();
		if ( is_wp_error( $guard ) ) {
			return $guard;
		}

		$response = $this->request( $this->table_url( $table ) . '/' . rawurlencode( $record_id ) );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		return array(
			'id'     => isset( $response['id'] ) ? (string) $response['id'] : (string) $record_id,
			'fields' => ( ! empty( $response['fields'] ) && is_array( $response['fields'] ) ) ? $response['fields'] : array(),
		);
	}

	/**
	 * Read every comment of one record, page by page (Institutions off Airtable, release 2: the import).
	 *
	 * Airtable keeps a record's comments apart from its cells, behind a scope of their own
	 * (`data.recordComments:read`): a token without it is answered 403, which comes back here as the
	 * request's error with its status, so the caller can say which scope to add. One read stops at a
	 * hundred pages, as `fetch_all()` does.
	 *
	 * @param string $table     Table ID or name.
	 * @param string $record_id Airtable record ID.
	 * @return array|WP_Error Each comment, oldest page first, as `array( 'id', 'text', 'created' (Airtable's
	 *                        ISO 8601 time), 'author_name', 'author_email' )`, every value a string.
	 */
	public function fetch_comments( $table, $record_id ) {
		$guard = $this->guard();
		if ( is_wp_error( $guard ) ) {
			return $guard;
		}

		if ( empty( $table ) ) {
			return new WP_Error( 'wpcpm_no_table', __( 'No Airtable table was specified.', 'wpcredits-program-manager' ) );
		}

		if ( ! self::is_record_id( $record_id ) ) {
			return new WP_Error( 'wpcpm_airtable_record', __( 'That is not an Airtable record ID.', 'wpcredits-program-manager' ) );
		}

		$base     = $this->table_url( $table ) . '/' . rawurlencode( trim( (string) $record_id ) ) . '/comments?';
		$comments = array();
		$offset   = '';
		$pages    = 0;

		do {
			$query = array( 'pageSize' => self::PAGE_SIZE );

			if ( '' !== $offset ) {
				$query['offset'] = $offset;
			}

			$response = $this->request( $base . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 ) );

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			foreach ( ( isset( $response['comments'] ) && is_array( $response['comments'] ) ) ? $response['comments'] : array() as $comment ) {
				if ( ! is_array( $comment ) ) {
					continue;
				}

				$author     = isset( $comment['author'] ) && is_array( $comment['author'] ) ? $comment['author'] : array();
				$comments[] = array(
					'id'           => isset( $comment['id'] ) && is_scalar( $comment['id'] ) ? (string) $comment['id'] : '',
					'text'         => isset( $comment['text'] ) && is_scalar( $comment['text'] ) ? (string) $comment['text'] : '',
					'created'      => isset( $comment['createdTime'] ) && is_scalar( $comment['createdTime'] ) ? (string) $comment['createdTime'] : '',
					'author_name'  => isset( $author['name'] ) && is_scalar( $author['name'] ) ? (string) $author['name'] : '',
					'author_email' => isset( $author['email'] ) && is_scalar( $author['email'] ) ? (string) $author['email'] : '',
				);
			}

			$offset = isset( $response['offset'] ) && is_scalar( $response['offset'] ) ? (string) $response['offset'] : '';
			++$pages;
		} while ( '' !== $offset && $pages < 100 );

		if ( '' !== $offset ) {
			return new WP_Error(
				'wpcpm_airtable_capped',
				sprintf(
					/* translators: %s: the most rows one read takes, as a number. */
					__( 'Airtable has more than %s rows to give for this read, and one read stops at that many, so nothing was counted.', 'wpcredits-program-manager' ),
					number_format_i18n( 10000 )
				)
			);
		}

		return $comments;
	}

	/**
	 * Create records.
	 *
	 * `typecast` is deliberately **not** sent: it lets Airtable coerce an unknown single-select
	 * value into a new choice, so one typo would add an option to the column rather than fail.
	 * Everything written here is validated against the choices the base already has.
	 *
	 * Airtable takes ten records a request, so a longer list is sent in several. A request that fails
	 * after others went through answers its error with the IDs those created under `created`, beside
	 * the status the error carried (1.123.58, LOG-13): they are records the base holds now, and a
	 * caller that retried the list without them would create them twice.
	 *
	 * @param string $table   Table ID or name.
	 * @param array  $records List of `array( 'fields' => array )`.
	 * @return array|WP_Error List of created record IDs, in order, or the failing request's error with
	 *                        the IDs created before it under `created`.
	 */
	public function create_records( $table, array $records ) {
		$guard = $this->guard();
		if ( is_wp_error( $guard ) ) {
			return $guard;
		}

		$records = array_values(
			array_filter(
				$records,
				static function ( $record ) {
					return ! empty( $record['fields'] ) && is_array( $record['fields'] );
				}
			)
		);

		if ( empty( $records ) ) {
			return array();
		}

		$created = array();

		foreach ( array_chunk( $records, 10 ) as $chunk ) {
			$response = $this->request(
				$this->table_url( $table ),
				'POST',
				array( 'records' => array_values( $chunk ) )
			);

			if ( is_wp_error( $response ) ) {
				$data            = (array) $response->get_error_data();
				$data['created'] = $created;

				return new WP_Error( $response->get_error_code(), $response->get_error_message(), $data );
			}

			foreach ( ( isset( $response['records'] ) && is_array( $response['records'] ) ) ? $response['records'] : array() as $record ) {
				if ( ! empty( $record['id'] ) ) {
					$created[] = (string) $record['id'];
				}
			}
		}

		return $created;
	}

	/**
	 * Update records.
	 *
	 * Airtable accepts at most ten records per PATCH, so longer lists are chunked.
	 *
	 * @param string $table   Table ID or name.
	 * @param array  $records List of `array( 'id' => string, 'fields' => array )`.
	 * @return array|WP_Error Map of record ID => true, or the first failing chunk's error.
	 */
	public function update_records( $table, array $records ) {
		$guard = $this->guard();
		if ( is_wp_error( $guard ) ) {
			return $guard;
		}

		$records = array_values(
			array_filter(
				$records,
				static function ( $record ) {
					return ! empty( $record['id'] ) && ! empty( $record['fields'] );
				}
			)
		);

		if ( empty( $records ) ) {
			return array();
		}

		$updated = array();

		foreach ( array_chunk( $records, 10 ) as $chunk ) {
			$response = $this->request(
				$this->table_url( $table ),
				'PATCH',
				array( 'records' => array_values( $chunk ) )
			);

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			foreach ( $chunk as $record ) {
				$updated[ $record['id'] ] = true;
			}
		}

		return $updated;
	}

	/**
	 * Delete records.
	 *
	 * Airtable deletes at most ten records a request, named as repeated `records[]` query
	 * parameters, so a longer list goes ten at a time. They are appended by hand and encoded the way
	 * `fetch_page()` appends `fields[]`: `http_build_query()` would number them, `records[0]=`, and
	 * that is not the parameter Airtable reads.
	 *
	 * **A stopped run says how far it got.** The Student Duplicate Finder keeps a copy of each row
	 * before it asks for the delete and settles the copy only for the rows Airtable confirms, so a
	 * failure part of the way through hands back the rows already deleted, in the error's data under
	 * `deleted`, instead of losing them the way a plain error would. Only what Airtable confirms is
	 * reported deleted: a row it does not list in its answer is not counted as gone.
	 *
	 * @param string   $table Table ID or name.
	 * @param string[] $ids   Record IDs; anything else, and any repeat, is dropped before sending.
	 * @return array|WP_Error Map of record ID => true for every row Airtable deleted, or the first
	 *                        failing batch's error with the IDs deleted before it under `deleted`.
	 */
	public function delete_records( $table, array $ids ) {
		$guard = $this->guard();
		if ( is_wp_error( $guard ) ) {
			return $guard;
		}

		$ids = array_values( array_unique( array_filter( array_map( 'trim', array_map( 'strval', $ids ) ), array( __CLASS__, 'is_record_id' ) ) ) );

		if ( empty( $ids ) ) {
			return array();
		}

		$deleted = array();

		foreach ( array_chunk( $ids, 10 ) as $chunk ) {
			$params = array();

			foreach ( $chunk as $id ) {
				$params[] = 'records%5B%5D=' . rawurlencode( $id );
			}

			$response = $this->request( $this->table_url( $table ) . '?' . implode( '&', $params ), 'DELETE' );

			if ( is_wp_error( $response ) ) {
				$data            = (array) $response->get_error_data();
				$data['deleted'] = array_keys( $deleted );

				return new WP_Error( $response->get_error_code(), $response->get_error_message(), $data );
			}

			foreach ( isset( $response['records'] ) && is_array( $response['records'] ) ? $response['records'] : array() as $record ) {
				if ( is_array( $record ) && ! empty( $record['deleted'] ) && isset( $record['id'] ) && in_array( (string) $record['id'], $chunk, true ) ) {
					$deleted[ (string) $record['id'] ] = true;
				}
			}
		}

		return $deleted;
	}

	/**
	 * Read the base schema, including each field's description.
	 *
	 * Field descriptions live on the schema endpoint, not on records, so they
	 * need this separate call. It needs the `schema.bases:read` scope on the
	 * token - a scope a records-only token will not have, which is why callers
	 * are expected to treat a failure here as cosmetic and carry on.
	 *
	 * @return array|WP_Error Map of table ID => array( 'name' => string, 'primary' => string, 'fields' => array( field name => description ), 'columns' => array( field name => array( 'type' => string, 'options' => array ) ), 'ids' => array( field ID => field name ) ).
	 */
	public function fetch_schema() {
		$guard = $this->guard();
		if ( is_wp_error( $guard ) ) {
			return $guard;
		}

		$url      = trailingslashit( self::API_BASE ) . 'meta/bases/' . rawurlencode( $this->settings['base_id'] ) . '/tables';
		$response = $this->request( $url );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		if ( empty( $response['tables'] ) || ! is_array( $response['tables'] ) ) {
			return new WP_Error( 'wpcpm_airtable_no_schema', __( 'Airtable returned no table schema.', 'wpcredits-program-manager' ) );
		}

		$schema = array();

		foreach ( $response['tables'] as $table ) {
			if ( empty( $table['id'] ) ) {
				continue;
			}

			$fields     = array();
			$columns    = array();
			$ids        = array();
			$primary_id = isset( $table['primaryFieldId'] ) ? (string) $table['primaryFieldId'] : '';
			$primary    = '';

			if ( ! empty( $table['fields'] ) && is_array( $table['fields'] ) ) {
				foreach ( $table['fields'] as $field ) {
					if ( empty( $field['name'] ) ) {
						continue;
					}

					// Keyed by name, because that is what the rest of the plugin
					// addresses fields by. An absent description is stored as an
					// empty string so the caller can tell "read, but blank" from
					// "never read".
					$fields[ (string) $field['name'] ] = isset( $field['description'] ) ? trim( (string) $field['description'] ) : '';

					// The type and its options, in a map of their own. `fields` keeps its old
					// shape, name to description, because the mentors sync stores exactly that
					// and reads it back for the mentor page; publishing needs the type, so it
					// reads `columns` (the design's 7.1).
					$columns[ (string) $field['name'] ] = array(
						'type'    => isset( $field['type'] ) ? (string) $field['type'] : '',
						'options' => ( isset( $field['options'] ) && is_array( $field['options'] ) ) ? $field['options'] : array(),
					);

					// The primary field's *name*, resolved from the ID the schema
					// reports. This is the only reliable way to know which column
					// carries a record's display value: a records response gives no
					// hint, and its field order cannot be relied on.
					if ( '' !== $primary_id && isset( $field['id'] ) && (string) $field['id'] === $primary_id ) {
						$primary = (string) $field['name'];
					}

					// Each field's name by its ID, for a read pinned to field IDs (1.122.24): the outcome
					// figures' dry run prints the name the base gives each ID it counts.
					if ( isset( $field['id'] ) && '' !== (string) $field['id'] ) {
						$ids[ (string) $field['id'] ] = (string) $field['name'];
					}
				}
			}

			$schema[ (string) $table['id'] ] = array(
				'name'    => isset( $table['name'] ) ? (string) $table['name'] : '',
				'primary' => $primary,
				'fields'  => $fields,
				'columns' => $columns,
				'ids'     => $ids,
			);
		}

		// Every successful read refills the copy the editor draws from, so the preflight, the
		// run's re-read and the mentors sync keep it current without being asked to (the
		// design's decision 24). Nothing reads it back but `cached_schema()`.
		set_transient(
			self::SCHEMA_TRANSIENT,
			array(
				'read'   => time(),
				'schema' => $schema,
			),
			self::SCHEMA_TTL
		);

		return $schema;
	}

	/**
	 * The schema as it was last read, when that was recent, or a fresh read.
	 *
	 * For the line at the top of the track editor and nothing else: a screen somebody opens many
	 * times an hour cannot wait on Airtable each time, and the number it shows is advice. The
	 * publish screen's preflight keeps calling `fetch_schema()`, because the number that decides
	 * what gets created in the base is never a cached one (the design's decision 24).
	 *
	 * @return array|WP_Error `schema` as `fetch_schema()` returns it and `age` in seconds, 0 for
	 *                        a read made now; or the error a fresh read failed with when nothing
	 *                        recent is held.
	 */
	public function cached_schema() {
		$held = get_transient( self::SCHEMA_TRANSIENT );

		if ( is_array( $held ) && isset( $held['read'], $held['schema'] ) && is_array( $held['schema'] ) ) {
			return array(
				'schema' => $held['schema'],
				'age'    => max( 0, time() - (int) $held['read'] ),
			);
		}

		$schema = $this->fetch_schema();

		if ( is_wp_error( $schema ) ) {
			return $schema;
		}

		return array(
			'schema' => $schema,
			'age'    => 0,
		);
	}

	/**
	 * The bases the token can open, for the Settings screen's Base ID list; an empty list when they
	 * cannot be read (`read_bases()` says why).
	 *
	 * @return array<string, string> Base ID => its name, in Airtable's order.
	 */
	public function bases() {
		$bases = $this->read_bases();

		return is_wp_error( $bases ) ? array() : $bases;
	}

	/**
	 * The bases the token can open, or why they cannot be read.
	 *
	 * Airtable lists them at `meta/bases`, a page at a time, and only for a token holding the
	 * `schema.bases:read` scope. A read, never a write. The list is kept for a day beside a
	 * fingerprint of the token that read it, never the token itself, so a different token has its
	 * own bases read rather than being handed another token's. A failure keeps nothing here: the
	 * Settings screen, whose list this is, remembers it five minutes (`FAILED_TRANSIENT`).
	 *
	 * @return array<string, string>|WP_Error Base ID => its name, in Airtable's order; or the error:
	 *                                        `wpcpm_no_token` with no token, `wpcpm_airtable_closed`
	 *                                        once the site keeps both records, the request's own error
	 *                                        (a refused token, a missing scope, an Airtable out of
	 *                                        reach), or `wpcpm_airtable_bad_response`.
	 */
	public function read_bases() {
		$guard = $this->guard();

		// The bases are listed for the token alone: no base need be set yet to choose one.
		if ( is_wp_error( $guard ) && 'wpcpm_no_base' !== $guard->get_error_code() ) {
			return $guard;
		}

		$print = hash( 'sha256', (string) $this->settings['api_token'] );
		$held  = get_transient( self::BASES_TRANSIENT );

		if ( is_array( $held ) && isset( $held['print'], $held['bases'] ) && is_array( $held['bases'] ) && $print === $held['print'] ) {
			return $held['bases'];
		}

		$bases  = array();
		$offset = '';
		$pages  = 0;

		do {
			$url      = trailingslashit( self::API_BASE ) . 'meta/bases' . ( '' !== $offset ? '?offset=' . rawurlencode( $offset ) : '' );
			$response = $this->request( $url );

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			if ( ! isset( $response['bases'] ) || ! is_array( $response['bases'] ) ) {
				return new WP_Error( 'wpcpm_airtable_bad_response', __( 'Airtable returned an unexpected response.', 'wpcredits-program-manager' ) );
			}

			foreach ( $response['bases'] as $base ) {
				if ( is_array( $base ) && ! empty( $base['id'] ) ) {
					$bases[ (string) $base['id'] ] = isset( $base['name'] ) ? (string) $base['name'] : '';
				}
			}

			$offset = isset( $response['offset'] ) && is_string( $response['offset'] ) ? $response['offset'] : '';
			++$pages;
		} while ( '' !== $offset && $pages < self::BASES_PAGES );

		set_transient(
			self::BASES_TRANSIENT,
			array(
				'print' => $print,
				'bases' => $bases,
			),
			self::LISTS_TTL
		);

		return $bases;
	}

	/**
	 * The options of one single-select column, for the Settings screen's status and stage lists; an
	 * empty list when they cannot be read (`read_field_options()` says why).
	 *
	 * @param string $table Table ID, or the table's name.
	 * @param string $field The column's name.
	 * @return string[] The options' names, in the base's order.
	 */
	public function field_options( $table, $field ) {
		$options = $this->read_field_options( $table, $field );

		return is_wp_error( $options ) ? array() : $options;
	}

	/**
	 * The options of one single-select column, or why they cannot be read.
	 *
	 * Read from the base's schema, the one read Airtable answers a column's options to: the table's
	 * fields address takes only the POST that creates a column. A read, never a write, and so it
	 * needs the `schema.bases:read` scope. The options are kept for a day, longer than the schema's
	 * own fifteen-minute copy, since a column's options change with the base's structure and the
	 * screen is opened far more often than that changes. A failure keeps nothing here; a failed read
	 * of the schema they come from is what the Settings screen remembers (`FAILED_TRANSIENT`).
	 *
	 * @param string        $table  Table ID, or the table's name.
	 * @param string        $field  The column's name.
	 * @param callable|null $schema Answers the base's schema, as `fetch_schema()` does, or the error
	 *                              its read failed with, for a caller that holds the schema already
	 *                              and would not have it read twice; null reads it through
	 *                              `cached_schema()`. Asked only when the options are not held.
	 * @return string[]|WP_Error The options' names, in the base's order; or the error: the schema
	 *                           read's own, `wpcpm_airtable_no_table` for a table the base lacks or
	 *                           none named, `wpcpm_airtable_no_column` for a column the table lacks or
	 *                           none named, `wpcpm_airtable_not_select` for one that holds no options.
	 */
	public function read_field_options( $table, $field, $schema = null ) {
		$table = (string) $table;
		$field = (string) $field;

		// No table named, nothing to read: said without asking Airtable anything.
		if ( '' === $table ) {
			return self::table_in( array(), $table );
		}

		// Nor a column named: only a filter over a sync's column map can make one blank, and a
		// sentence naming a column with no name would read as a slip of the screen's.
		if ( '' === $field ) {
			return new WP_Error(
				'wpcpm_airtable_no_column',
				__( 'No column is set.', 'wpcredits-program-manager' ),
				array(
					'table' => $table,
					'field' => '',
				)
			);
		}

		$key  = ( isset( $this->settings['base_id'] ) ? (string) $this->settings['base_id'] : '' ) . '|' . $table . '|' . $field;
		$held = get_transient( self::OPTIONS_TRANSIENT );
		$held = is_array( $held ) ? $held : array();

		if ( isset( $held[ $key ]['read'], $held[ $key ]['options'] ) && is_array( $held[ $key ]['options'] ) && time() - (int) $held[ $key ]['read'] < self::LISTS_TTL ) {
			return $held[ $key ]['options'];
		}

		$read = is_callable( $schema ) ? call_user_func( $schema ) : $this->schema_or_error();

		if ( is_wp_error( $read ) ) {
			return $read;
		}

		$found = self::table_in( is_array( $read ) ? $read : array(), $table );

		if ( is_wp_error( $found ) ) {
			return $found;
		}

		$name = isset( $found['name'] ) && '' !== (string) $found['name'] ? (string) $found['name'] : $table;

		if ( ! isset( $found['columns'][ $field ] ) ) {
			return new WP_Error(
				'wpcpm_airtable_no_column',
				/* translators: 1: an Airtable table's name, 2: a column's name. */
				sprintf( __( 'The %1$s table has no %2$s column.', 'wpcredits-program-manager' ), $name, $field ),
				array(
					'table' => $name,
					'field' => $field,
				)
			);
		}

		$choices = isset( $found['columns'][ $field ]['options']['choices'] ) && is_array( $found['columns'][ $field ]['options']['choices'] ) ? $found['columns'][ $field ]['options']['choices'] : array();
		$options = array();

		foreach ( $choices as $choice ) {
			$option = is_array( $choice ) && isset( $choice['name'] ) && is_scalar( $choice['name'] ) ? trim( (string) $choice['name'] ) : '';

			if ( '' !== $option ) {
				$options[] = $option;
			}
		}

		if ( array() === $options ) {
			return new WP_Error(
				'wpcpm_airtable_not_select',
				/* translators: 1: an Airtable table's name, 2: a column's name. */
				sprintf( __( 'The %1$s table\'s %2$s column holds no options to choose from.', 'wpcredits-program-manager' ), $name, $field ),
				array(
					'table' => $name,
					'field' => $field,
				)
			);
		}

		$held[ $key ] = array(
			'read'    => time(),
			'options' => $options,
		);

		set_transient( self::OPTIONS_TRANSIENT, $held, self::LISTS_TTL );

		return $options;
	}

	/**
	 * One table of a schema read, by its ID or else by its name, since a setting may hold either.
	 *
	 * @param array  $schema Table ID => the table, as `fetch_schema()` answers it.
	 * @param string $table  Table ID or name.
	 * @return array|WP_Error The table; or `wpcpm_airtable_no_table` for none named or one the base
	 *                        lacks.
	 */
	public static function table_in( array $schema, $table ) {
		$table = (string) $table;

		if ( '' === $table ) {
			return new WP_Error( 'wpcpm_airtable_no_table', __( 'No table is set.', 'wpcredits-program-manager' ), array( 'table' => '' ) );
		}

		if ( isset( $schema[ $table ] ) && is_array( $schema[ $table ] ) ) {
			return $schema[ $table ];
		}

		foreach ( $schema as $candidate ) {
			if ( is_array( $candidate ) && isset( $candidate['name'] ) && $table === (string) $candidate['name'] ) {
				return $candidate;
			}
		}

		return new WP_Error(
			'wpcpm_airtable_no_table',
			/* translators: %s: the Airtable table ID or name a setting holds. */
			sprintf( __( 'The base has no table %s.', 'wpcredits-program-manager' ), $table ),
			array( 'table' => $table )
		);
	}

	/**
	 * Forget the copies of the base's lists this client keeps: the bases, the schema and the column
	 * options, so each is read from Airtable again the next time it is asked for, and the reads of them
	 * that failed, which the Settings screen would otherwise not ask again for five minutes
	 * (`FAILED_TRANSIENT`). For a Save of the Connection tab, which can change the token or the base
	 * they are read with, and for the button that reads them again when Airtable has changed.
	 */
	public static function forget_lists() {
		delete_transient( self::SCHEMA_TRANSIENT );
		delete_transient( self::BASES_TRANSIENT );
		delete_transient( self::OPTIONS_TRANSIENT );
		delete_transient( self::FAILED_TRANSIENT );
	}

	/**
	 * The schema as `cached_schema()` holds or reads it, without its age, or the error the read
	 * failed with.
	 *
	 * @return array|WP_Error
	 */
	private function schema_or_error() {
		$read = $this->cached_schema();

		if ( is_wp_error( $read ) ) {
			return $read;
		}

		return isset( $read['schema'] ) && is_array( $read['schema'] ) ? $read['schema'] : new WP_Error( 'wpcpm_airtable_no_schema', __( 'Airtable returned no table schema.', 'wpcredits-program-manager' ) );
	}

	/**
	 * Create one column on a table.
	 *
	 * The only call in this client that uses the schema token. Everything else keeps using the
	 * everyday one, which stays at records plus schema read, so the syncs that run every three
	 * hours never hold the right to change the base's structure (the design's 7.2).
	 *
	 * A column created drops the schema this client holds for the track editor, which was read
	 * before the column existed.
	 *
	 * @param string $table Table ID or name.
	 * @param array  $field The field body: `name`, `type` and, for some types, `options`, as
	 *                      `WPCPM_Track_Columns::field()` builds it.
	 * @return array|WP_Error The created field as Airtable describes it, or an error.
	 *                        `wpcpm_airtable_field_exists` means the name is taken, which
	 *                        publishing answers by reading that column rather than stopping.
	 */
	public function create_field( $table, array $field ) {
		if ( self::is_closed() ) {
			return self::closed_error();
		}

		if ( empty( $this->settings['schema_token'] ) ) {
			return new WP_Error(
				'wpcpm_no_schema_token',
				__( 'No Airtable schema token is configured, so the site cannot create columns. Add one on the WPCredits Program > Settings screen, or create the columns by hand from the list on the publish screen.', 'wpcredits-program-manager' )
			);
		}

		if ( empty( $this->settings['base_id'] ) ) {
			return new WP_Error( 'wpcpm_no_base', __( 'The Airtable Base ID is missing from the plugin settings.', 'wpcredits-program-manager' ) );
		}

		$url = trailingslashit( self::API_BASE ) . 'meta/bases/' . rawurlencode( $this->settings['base_id'] ) . '/tables/' . rawurlencode( $table ) . '/fields';

		$response = $this->request( $url, 'POST', $field, (string) $this->settings['schema_token'] );

		if ( is_wp_error( $response ) ) {
			$data       = $response->get_error_data();
			$status     = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;
			$error_type = is_array( $data ) && isset( $data['error_type'] ) ? (string) $data['error_type'] : '';

			// Airtable refuses a taken name with a 422 and error type DUPLICATE_OR_EMPTY_FIELD_NAME.
			// Publishing reads the column again and counts it as landed when its type is right,
			// because somebody making it by hand is the documented way to work without a schema
			// token (the design's 7.2 step 1). Other 422 errors (bad type or options) must come
			// back as the error request() built, with Airtable's message intact.
			if ( 422 === $status && 'DUPLICATE_OR_EMPTY_FIELD_NAME' === $error_type ) {
				return new WP_Error(
					'wpcpm_airtable_field_exists',
					sprintf(
						/* translators: %s: column name. */
						__( 'Airtable already has a column named "%s" on this table.', 'wpcredits-program-manager' ),
						isset( $field['name'] ) ? (string) $field['name'] : ''
					),
					$data
				);
			}

			return $response;
		}

		// The copy `cached_schema()` serves was read before this column existed: the preflight's
		// own read refills it seconds before a publish starts creating. Kept, it had the track
		// page say for fifteen minutes that publishing will create the columns publishing had just
		// created, "Read from Airtable just now". Dropped here, by the client that keeps it, so
		// every path that lands a column leaves the next read to go to the base (PUBLISH-LEARN-5).
		delete_transient( self::SCHEMA_TRANSIENT );

		return $response;
	}

	/**
	 * Verify the token and base by asking one table for one record.
	 *
	 * @param string $table Table ID or name.
	 * @return true|WP_Error
	 */
	public function test_connection( $table ) {
		$guard = $this->guard();
		if ( is_wp_error( $guard ) ) {
			return $guard;
		}

		$response = $this->request( $this->query_url( $table, array( 'maxRecords' => 1 ) ) );

		return is_wp_error( $response ) ? $response : true;
	}

	/**
	 * Build an `OR({Field}='a',{Field}='b')` formula, or a bare equality for one value.
	 *
	 * With `$lower`, each test becomes `LOWER({Field}) = 'value'` with the value lowercased
	 * here before it is quoted, so an address stored as `Ann@Example.org` still finds its
	 * row. The field side is lowercased by Airtable's own LOWER() because that is the side
	 * this code does not hold, and Airtable's LOWER() is Unicode-aware: it folds `Ł` in a
	 * name as readily as `A` in an address. The needle side is lowercased by PHP, and PHP's
	 * folding is not guaranteed to agree with Airtable's outside ASCII - `strtolower()`
	 * leaves `Ł` alone, and even `mb_strtolower()` follows its own tables, which nobody has
	 * checked against Airtable's for every letter of every script. That is why this flag
	 * is only right for values that are ASCII by nature, which is to say email addresses,
	 * and never for names: a name formula built this way prints 0 students for
	 * an institution whose name carries Ł, with every line of code looking correct.
	 *
	 * With `$trim`, the column is wrapped in Airtable's TRIM() as well, outside LOWER() when both
	 * are asked, and each value is trimmed here, so a cell typed with a space around it still
	 * matches. A value that is nothing once trimmed is dropped rather than turned into a test for
	 * an empty cell. The duplicate finder's re-read asks for both flags, since the scan groups a
	 * row by its address trimmed and lowercased (the final fix wave of DUPLICATES-4).
	 *
	 * @param string   $field  Field name.
	 * @param string[] $values Accepted values.
	 * @param bool     $lower  Compare case-insensitively. Only for ASCII-natured values such as emails.
	 * @param bool     $trim   Compare with the spaces around the cell and the value left out.
	 * @return string Empty string when there is nothing to filter on.
	 */
	public function formula_in( $field, array $values, $lower = false, $trim = false ) {
		$values = array_map( 'strval', $values );
		$values = array_values( array_filter( $trim ? array_map( 'trim', $values ) : $values, 'strlen' ) );

		if ( empty( $values ) ) {
			return '';
		}

		$column = '{' . $this->escape_field_name( $field ) . '}';
		$column = $lower ? 'LOWER(' . $column . ')' : $column;
		$column = $trim ? 'TRIM(' . $column . ')' : $column;
		$tests  = array();

		foreach ( $values as $value ) {
			// mbstring is on every host this plugin has met but is not something WordPress
			// requires; for the ASCII values the lower flag is meant for the two agree anyway, so
			// the fallback loses nothing.
			if ( $lower ) {
				$value = function_exists( 'mb_strtolower' ) ? mb_strtolower( $value ) : strtolower( $value );
			}

			$tests[] = $column . ' = ' . $this->quote( $value );
		}

		if ( 1 === count( $tests ) ) {
			return $tests[0];
		}

		return 'OR(' . implode( ',', $tests ) . ')';
	}

	/**
	 * A formula matching rows whose field contains any of these needles.
	 *
	 * **`FIND()` is a substring test, and the caller must finish the job in PHP.** This exists
	 * for the columns that hold a WordPress.org profile, where the base has a URL and the thing
	 * being looked for is a handle, so equality would miss every row: `student-one` has to find
	 * `https://profiles.wordpress.org/student-one/`. The cost of that is that `student-three`
	 * also finds `other-student-three`, so every row this returns is a candidate and not a match,
	 * and the caller normalizes both sides and compares them exactly before believing it.
	 *
	 * The quoting lives here, with `formula_in()` and the escaper, rather than in the modules
	 * that build queries. A second place that assembles a formula out of somebody's file is a
	 * second place to get the escaping wrong, and the value being searched for here arrives in a
	 * CSV from outside the program.
	 *
	 * @param string   $field   Column name.
	 * @param string[] $needles Values to look for.
	 * @param bool     $lower   Compare against `LOWER()` of the column, which is the usual case
	 *                          for a handle: the base's URLs are cased however they were pasted.
	 * @return string A formula, or '' when there is nothing to look for.
	 */
	public function formula_contains( $field, array $needles, $lower = true ) {
		$needles = array_values( array_filter( array_map( 'strval', $needles ), 'strlen' ) );

		if ( empty( $needles ) ) {
			return '';
		}

		$field  = $this->escape_field_name( $field );
		$column = $lower ? sprintf( 'LOWER({%s})', $field ) : sprintf( '{%s}', $field );
		$tests  = array();

		foreach ( $needles as $needle ) {
			if ( $lower ) {
				$needle = function_exists( 'mb_strtolower' ) ? mb_strtolower( $needle ) : strtolower( $needle );
			}

			$tests[] = sprintf( 'FIND(%s, %s) > 0', $this->quote( $needle ), $column );
		}

		if ( 1 === count( $tests ) ) {
			return $tests[0];
		}

		return 'OR(' . implode( ',', $tests ) . ')';
	}

	/**
	 * Reduce an Airtable cell to a scalar string.
	 *
	 * Handles the three shapes the API returns for the fields this plugin reads:
	 * scalars, single-select objects, and arrays of linked-record objects.
	 *
	 * @param mixed  $value Raw cell value.
	 * @param string $glue  Separator for multi-value cells.
	 * @return string
	 */
	public static function flatten( $value, $glue = ', ' ) {
		if ( is_array( $value ) ) {
			// A single-select read through the REST API is a plain string, but a
			// linked record or lookup is an array - of scalars or of objects.
			if ( isset( $value['name'] ) && is_scalar( $value['name'] ) ) {
				return (string) $value['name'];
			}

			$parts = array();
			foreach ( $value as $item ) {
				if ( is_scalar( $item ) ) {
					$parts[] = (string) $item;
				} elseif ( is_array( $item ) && isset( $item['name'] ) && is_scalar( $item['name'] ) ) {
					$parts[] = (string) $item['name'];
				}
			}

			return implode( $glue, array_filter( $parts, 'strlen' ) );
		}

		if ( is_scalar( $value ) ) {
			return (string) $value;
		}

		return '';
	}

	/**
	 * Whether a value is an Airtable record ID.
	 *
	 * Surrounding whitespace is forgiven, because IDs arrive out of cells, query strings and
	 * pasted CSVs. A non-scalar is not one, rather than a string-conversion warning followed
	 * by the same answer.
	 *
	 * @param mixed $value Value to test.
	 * @return bool
	 */
	public static function is_record_id( $value ) {
		return is_scalar( $value ) && 1 === preg_match( self::RECORD_ID_PATTERN, trim( (string) $value ) );
	}

	/**
	 * Extract linked record IDs from a link cell.
	 *
	 * @param mixed $value Raw cell value.
	 * @return string[]
	 */
	public static function link_ids( $value ) {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$ids = array();
		foreach ( $value as $item ) {
			if ( is_string( $item ) && 0 === strpos( $item, 'rec' ) ) {
				$ids[] = $item;
			} elseif ( is_array( $item ) && ! empty( $item['id'] ) ) {
				$ids[] = (string) $item['id'];
			}
		}

		return $ids;
	}

	/**
	 * Seconds until Airtable will take requests again, 0 when it will now.
	 *
	 * For screens: a page that gets `wpcpm_airtable_rate_limited` back can say how long
	 * the wait is instead of "something went wrong", and a sync panel can say why the
	 * last tick did nothing.
	 *
	 * @return int
	 */
	public static function backoff_remaining() {
		return self::seconds_until( self::backoff_until() );
	}

	/**
	 * Replace the clock, the sleeper and the may-this-process-block check. Test-only.
	 *
	 * Pacing and backoff are about elapsed time, and a suite that really slept through
	 * them would take half a minute per assertion. Nothing in the plugin calls this;
	 * bin/test-airtable.php does, with a clock it advances by hand, a sleeper that
	 * records what it was asked for, and a check it flips between "page render" and
	 * "cron", which the suite could not otherwise reach because it runs under the CLI
	 * itself. Each argument is a callable, or null for the real thing. Recent request
	 * starts and any recorded backoff are forgotten too, so every scenario begins clean.
	 *
	 * @param callable|null $clock    Returns the current Unix time as a float.
	 * @param callable|null $sleeper  Receives the number of seconds to pause for.
	 * @param callable|null $can_wait Returns whether this process may block for a few seconds.
	 */
	public static function for_tests( $clock = null, $sleeper = null, $can_wait = null ) {
		self::$clock         = $clock;
		self::$sleeper       = $sleeper;
		self::$can_wait      = $can_wait;
		self::$recent        = array();
		self::$backoff_until = 0;
	}

	/**
	 * Perform an authenticated request and decode the response.
	 *
	 * @param string     $url    Absolute request URL.
	 * @param string     $method HTTP method.
	 * @param array|null $body   Optional payload, JSON-encoded.
	 * @param string     $token  Token to authenticate with. The everyday one when empty; the
	 *                           schema token is passed here by `create_field()` alone.
	 * @return array|WP_Error Decoded response body.
	 */
	private function request( $url, $method = 'GET', $body = null, $token = '' ) {
		// The last door, whatever the caller asked before it: nothing is sent once the site keeps both records.
		if ( self::is_closed() ) {
			return self::closed_error();
		}

		// A 429 seen earlier - by this process, or through the option by any other - is
		// honored before anything is sent. Airtable counts the requests it refuses, so
		// every one sent inside the window pushes the base's thirty seconds out again,
		// for everybody.
		$until = self::backoff_until();

		if ( $until > 0 ) {
			$wait = self::seconds_until( $until );

			if ( $wait > 0 ) {
				// A sync under cron or WP-CLI has nobody waiting on it, so a few seconds'
				// pause is cheaper than abandoning the tick and coming back next time.
				// A page render cannot sit for thirty seconds - the visitor sees a hung
				// tab, and PHP's own time limit is not much longer - so it gets the error
				// at once and the screen can say what is happening. Cron gets the same
				// answer for a long wait, because a tick spent asleep is a tick that did
				// no work and the next one is minutes away anyway.
				if ( $wait <= self::BACKOFF_SLEEP_MAX && self::can_wait() ) {
					self::pause( $wait );

					// Another process may have been refused while this one slept and pushed the
					// window out again. Its record outranks the memory of our own.
					$again = self::seconds_until( self::backoff_until() );

					if ( $again > 0 ) {
						return self::rate_limited( $again );
					}
				} else {
					return self::rate_limited( $wait );
				}
			}

			// Slept out or long gone: forget it, so the option does not linger for the
			// next reader, and so a fresh 429 below is recorded as the new one it is.
			self::clear_backoff();
		}

		self::pace();

		$args = array(
			'method'  => $method,
			'timeout' => $this->timeout,
			'headers' => array(
				'Authorization' => 'Bearer ' . ( '' !== (string) $token ? (string) $token : $this->settings['api_token'] ),
				'Accept'        => 'application/json',
			),
		);

		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}

		$response = wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			// WordPress's own words name the address asked, which says nothing to a reader once the site keeps the record.
			return self::site_keeps_people()
				? new WP_Error( $response->get_error_code(), __( 'The old base did not answer. If it still does not answer in a few minutes, tell the person who maintains the site.', 'wpcredits-program-manager' ), $response->get_error_data() )
				: $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		// Told off. Record how long for, where the next request - from this process or
		// any other - will see it, and hand back an error the caller can tell apart from
		// a real failure, because the right response to this one is "try again later",
		// not "check the token".
		if ( 429 === $code ) {
			$wait = self::retry_after( $response );

			self::record_backoff( $wait );

			return self::rate_limited( $wait );
		}

		if ( $code < 200 || $code > 299 ) {
			$detail = '';
			if ( isset( $data['error'] ) ) {
				if ( is_array( $data['error'] ) ) {
					$detail = isset( $data['error']['message'] ) ? $data['error']['message'] : ( isset( $data['error']['type'] ) ? $data['error']['type'] : '' );
				} else {
					$detail = (string) $data['error'];
				}
			}

			$message = self::site_keeps_people()
				? sprintf(
					/* translators: 1: HTTP status code, 2: error detail returned by the old base. */
					__( 'The old base refused the request (HTTP %1$d: %2$s). If it still refuses in a few minutes, tell the person who maintains the site.', 'wpcredits-program-manager' ),
					$code,
					$detail ? rtrim( trim( $detail ), '.' ) : __( 'no further detail', 'wpcredits-program-manager' )
				)
				: sprintf(
					/* translators: 1: HTTP status code, 2: error detail returned by Airtable. */
					__( 'Airtable request failed (HTTP %1$d): %2$s', 'wpcredits-program-manager' ),
					$code,
					$detail ? $detail : __( 'no further detail', 'wpcredits-program-manager' )
				);

			// A 403 almost always means a missing token scope rather than a bad
			// request, and Airtable's own message does not say which one. Naming the
			// scope turns a dead end into something fixable. Once the site keeps the
			// record the Settings screen's connection section lists the scopes.
			if ( ! self::site_keeps_people() && ( 403 === $code || 401 === $code ) ) {
				if ( 'GET' !== strtoupper( $method ) && false !== strpos( $url, '/meta/bases/' ) ) {
					// Two different things wear this status on a schema write, and neither is
					// visible from here: the scope, and who owns the token. Naming both is the
					// difference between a fixable message and a dead end (the design's 7.2).
					$message .= ' ' . __( 'This was a change to the base structure, so the token needs the "schema.bases:write" scope and must belong to somebody with the base creator role on this base.', 'wpcredits-program-manager' );
				} elseif ( 'GET' !== strtoupper( $method ) ) {
					$message .= ' ' . __( 'This was a write, so the token most likely lacks the "data.records:write" scope. Add it at airtable.com/create/tokens, or use report-only mode.', 'wpcredits-program-manager' );
				} elseif ( false !== strpos( $url, '/meta/bases/' ) ) {
					$message .= ' ' . __( 'This was a schema read, so the token most likely lacks the "schema.bases:read" scope.', 'wpcredits-program-manager' );
				} else {
					$message .= ' ' . __( 'Check that the token has the "data.records:read" scope and access to this base.', 'wpcredits-program-manager' );
				}
			}

			return new WP_Error(
				'wpcpm_airtable_error',
				$message,
				array(
					'status'     => $code,
					'error_type' => isset( $data['error'] ) && is_array( $data['error'] ) && isset( $data['error']['type'] ) ? (string) $data['error']['type'] : '',
				)
			);
		}

		if ( ! is_array( $data ) ) {
			return new WP_Error( 'wpcpm_airtable_bad_response', self::site_keeps_people() ? __( 'The old base did not answer as expected. If it still does not in a few minutes, tell the person who maintains the site.', 'wpcredits-program-manager' ) : __( 'Airtable returned an unexpected response.', 'wpcredits-program-manager' ) );
		}

		return $data;
	}

	/**
	 * Hold the next request back until it is not the sixth to start within a second.
	 *
	 * In-process only: the record of recent starts is a static, so two PHP processes
	 * talking to the base at once do not see each other's requests. Cross-process
	 * protection is the 429 handling in request(), where the first process to be told
	 * off records the backoff in an option every other process reads before sending.
	 * This pacing exists so that one sync - the one caller that fires requests back to
	 * back - does not earn that 429 on its own.
	 */
	private static function pace() {
		$now = self::now();

		self::forget_old_starts( $now );

		if ( count( self::$recent ) >= self::RATE_LIMIT ) {
			// The next request may start the moment the oldest of the last five falls
			// out of the window, and not a moment sooner.
			$wait = self::$recent[ count( self::$recent ) - self::RATE_LIMIT ] + self::RATE_WINDOW - $now;

			if ( $wait > 0 ) {
				self::pause( $wait );

				$now = self::now();
				self::forget_old_starts( $now );
			}
		}

		self::$recent[] = $now;
	}

	/**
	 * Drop recorded request starts that are older than the rate window.
	 *
	 * @param float $now Current Unix time.
	 */
	private static function forget_old_starts( $now ) {
		$floor = $now - self::RATE_WINDOW;

		self::$recent = array_values(
			array_filter(
				self::$recent,
				static function ( $started ) use ( $floor ) {
					return $started > $floor;
				}
			)
		);
	}

	/**
	 * How long a 429 asked us to stay away, in whole seconds.
	 *
	 * @param array $response Raw HTTP API response.
	 * @return int
	 */
	private static function retry_after( $response ) {
		$header = wp_remote_retrieve_header( $response, 'retry-after' );

		// Requests hands back a list when a header was sent twice; the first is as good
		// as any.
		if ( is_array( $header ) ) {
			$header = reset( $header );
		}

		$header = trim( (string) $header );

		// The header may also carry an HTTP date. Airtable never sends one, and thirty
		// seconds is what its 429 means whatever the header says, so anything that is
		// not a plain number of seconds falls back to that rather than being parsed.
		if ( '' === $header || ! is_numeric( $header ) || (float) $header <= 0 ) {
			return self::BACKOFF_DEFAULT;
		}

		return (int) ceil( (float) $header );
	}

	/**
	 * The error every refused request returns, distinguishable from a real failure.
	 *
	 * @param int $seconds Seconds until Airtable will take requests again.
	 * @return WP_Error
	 */
	private static function rate_limited( $seconds ) {
		return new WP_Error(
			'wpcpm_airtable_rate_limited',
			self::site_keeps_people()
				? __( 'The old base is busy. Try again in a few minutes.', 'wpcredits-program-manager' )
				: sprintf(
					/* translators: %d: number of seconds. */
					_n(
						'Airtable asked us to wait %d second before sending more requests.',
						'Airtable asked us to wait %d seconds before sending more requests.',
						$seconds,
						'wpcredits-program-manager'
					),
					$seconds
				),
			array(
				'status'      => 429,
				'retry_after' => $seconds,
			)
		);
	}

	/**
	 * Unix time until which the base has asked to be left alone, 0 when it has not.
	 *
	 * The static answers for the process that saw the 429; the option answers for every
	 * other one, and is only consulted when the static has nothing. The common case
	 * therefore costs at most one query per process, and none at all once WordPress has
	 * cached the option as missing.
	 *
	 * @return int
	 */
	private static function backoff_until() {
		// The later of the two, always. The static is this process's own memory; the option
		// is every other process's, and one of them may have been refused again while this
		// one was counting down its own window. Reading the option on every call costs one
		// cached lookup, against the HTTP request it precedes.
		return max( self::$backoff_until, (int) get_option( self::BACKOFF_OPTION, 0 ) );
	}

	/**
	 * Remember a 429, for this process and every other.
	 *
	 * Not autoloaded: the option exists for thirty seconds at a time, and every page
	 * load that never talks to Airtable has no use for it.
	 *
	 * @param int $seconds Seconds to stay away, from now.
	 */
	private static function record_backoff( $seconds ) {
		self::$backoff_until = (int) ceil( self::now() ) + (int) $seconds;

		update_option( self::BACKOFF_OPTION, self::$backoff_until, false );
	}

	/**
	 * Forget a recorded 429, for this process and every other.
	 */
	private static function clear_backoff() {
		self::$backoff_until = 0;

		delete_option( self::BACKOFF_OPTION );
	}

	/**
	 * Whole seconds from now until a Unix time, 0 when it has passed.
	 *
	 * @param int $until Unix time.
	 * @return int
	 */
	private static function seconds_until( $until ) {
		$left = $until - self::now();

		return $left > 0 ? (int) ceil( $left ) : 0;
	}

	/**
	 * Whether this process may block for a few seconds without anyone noticing.
	 *
	 * @return bool
	 */
	private static function can_wait() {
		if ( null !== self::$can_wait ) {
			return (bool) call_user_func( self::$can_wait );
		}

		return wp_doing_cron() || 'cli' === PHP_SAPI;
	}

	/**
	 * Current Unix time, with fractions.
	 *
	 * @return float
	 */
	private static function now() {
		if ( null !== self::$clock ) {
			return (float) call_user_func( self::$clock );
		}

		return microtime( true );
	}

	/**
	 * Pause this process.
	 *
	 * Whole seconds go through sleep() and the remainder through usleep(), because
	 * usleep() with more than a second is not something every platform accepts.
	 *
	 * @param float $seconds Seconds to pause for.
	 */
	private static function pause( $seconds ) {
		if ( null !== self::$sleeper ) {
			call_user_func( self::$sleeper, $seconds );
			return;
		}

		$whole = (int) floor( $seconds );

		if ( $whole > 0 ) {
			sleep( $whole );
		}

		$fraction = $seconds - $whole;

		if ( $fraction > 0 ) {
			usleep( (int) ceil( $fraction * 1000000 ) );
		}
	}

	/**
	 * Whether the site keeps the record of students and mentors (`WPCPM_People::on_site()`). Every error of this class
	 * that a screen then prints calls Airtable the old base; its code and data stay the same.
	 *
	 * @return bool
	 */
	private static function site_keeps_people() {
		return class_exists( 'WPCPM_People' ) && WPCPM_People::on_site();
	}

	/**
	 * Whether the old base is closed: the site keeps the record of students and mentors and that of institutions, and
	 * no command run by hand holds the base open (`by_hand()`). With either record still in Airtable it is open.
	 *
	 * @phpstan-impure It reads two settings, which a request can change (the way back turns them off).
	 *
	 * @return bool
	 */
	public static function is_closed() {
		return ! self::$by_hand && self::site_keeps_people() && class_exists( 'WPCPM_Institutions_Index' ) && WPCPM_Institutions_Index::on_site();
	}

	/**
	 * Run a WP-CLI command that needs the old base although it is closed, and close it again when the command ends or
	 * stops part way.
	 *
	 * For a command a person runs, and for nothing else: `people_import --archive`, `people_import --comments-only`
	 * and `mentor_airtable_row`. Outside WP-CLI it runs what it is given and opens nothing. The way back needs none
	 * of this: it turns `people_on_site` off first, and the base is open from then on.
	 *
	 * @param callable $command What to run.
	 * @return mixed What it answers.
	 */
	public static function by_hand( callable $command ) {
		$before        = self::$by_hand;
		self::$by_hand = defined( 'WP_CLI' ) && WP_CLI;

		// A command that ends in `exit`, as `WP_CLI::error()` does, never reaches the `finally` below. The base is
		// closed first of everything that runs at shutdown, so nothing that runs there finds it open.
		if ( self::$by_hand && ! self::$closes_at_shutdown ) {
			self::$closes_at_shutdown = true;

			add_action( 'shutdown', array( __CLASS__, 'close_at_shutdown' ), PHP_INT_MIN );
		}

		try {
			return call_user_func( $command );
		} finally {
			self::$by_hand = $before;
		}
	}

	/**
	 * Close the old base when the request shuts down: for a command run by hand that ended in `exit` inside
	 * by_hand(), whose `finally` never ran.
	 */
	public static function close_at_shutdown() {
		self::$by_hand = false;
	}

	/**
	 * What every call answers while the old base is closed.
	 *
	 * @return WP_Error
	 */
	private static function closed_error() {
		return new WP_Error( 'wpcpm_airtable_closed', __( 'The site works from its own records, so nothing is read from the old base or sent to it.', 'wpcredits-program-manager' ) );
	}

	/**
	 * Bail early when the old base is closed, or the connection settings are incomplete.
	 *
	 * @return true|WP_Error
	 */
	private function guard() {
		// Before the token and the base are asked: once the site keeps both records, neither is anybody's to add.
		if ( self::is_closed() ) {
			return self::closed_error();
		}

		$site = self::site_keeps_people();

		if ( $site && ( empty( $this->settings['api_token'] ) || empty( $this->settings['base_id'] ) ) ) {
			return new WP_Error( empty( $this->settings['api_token'] ) ? 'wpcpm_no_token' : 'wpcpm_no_base', __( 'The connection to the old base is not set up, so nothing was sent to it. Tell the person who maintains the site.', 'wpcredits-program-manager' ) );
		}

		if ( empty( $this->settings['api_token'] ) ) {
			return new WP_Error( 'wpcpm_no_token', __( 'No Airtable Personal Access Token is configured. Add one on the WPCredits Program > Settings screen.', 'wpcredits-program-manager' ) );
		}

		if ( empty( $this->settings['base_id'] ) ) {
			return new WP_Error( 'wpcpm_no_base', __( 'The Airtable Base ID is missing from the plugin settings.', 'wpcredits-program-manager' ) );
		}

		return true;
	}

	/**
	 * Base URL for one table.
	 *
	 * @param string $table Table ID or name.
	 * @return string
	 */
	private function table_url( $table ) {
		return trailingslashit( self::API_BASE ) . rawurlencode( $this->settings['base_id'] ) . '/' . rawurlencode( $table );
	}

	/**
	 * A table URL with a query string, every value percent-encoded.
	 *
	 * Not `add_query_arg()`. That function does not encode the values it is handed (core
	 * says the caller must), and the URL normalizer WP_Http then runs leaves `+`, `&` and
	 * `=` exactly as they are. So a formula built from a plus-addressed email reached
	 * Airtable with the plus decoded as a space: `anna+wp@example.org` matched no row, and
	 * the roster fence told an institution a real student was not on its roster. An
	 * ampersand inside a value ended the parameter and started another. RFC 3986 encoding
	 * makes a value a value whatever is in it, which is the treatment `fields[]` always had.
	 *
	 * @param string $table Table ID or name.
	 * @param array  $query Query parameters, unencoded.
	 * @return string
	 */
	private function query_url( $table, array $query ) {
		return $this->table_url( $table ) . '?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 );
	}

	/**
	 * Escape a field name for use inside curly braces in a formula.
	 *
	 * @param string $name Field name.
	 * @return string
	 */
	private function escape_field_name( $name ) {
		return str_replace( array( '\\', '}' ), array( '\\\\', '\\}' ), $name );
	}

	/**
	 * Quote and escape a string literal for a formula.
	 *
	 * @param string $value Literal value.
	 * @return string
	 */
	private function quote( $value ) {
		return "'" . str_replace( array( '\\', "'" ), array( '\\\\', "\\'" ), $value ) . "'";
	}
}
