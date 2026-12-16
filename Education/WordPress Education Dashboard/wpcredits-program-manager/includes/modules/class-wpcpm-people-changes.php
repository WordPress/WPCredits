<?php
/**
 * Students and mentors off Airtable - the list of changes for a way back (design 8.9, frame 4.21): every change the
 * site made to the students' and mentors' record since a time, as CSV on standard output, for an Administrator to type
 * into Airtable by hand.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * `wp wpcredits people_changes --since=<time>`, read from the history rows of three kinds (`enrollment_moved`,
 * `enrollment_changed`, `mentor_rec_changed`) and nothing else.
 *
 * - **A reader.** It writes nothing: no option, no row, no file. It runs in either mode and while the record is
 *   frozen, and asks neither. The CSV goes to standard output and nowhere else.
 * - **One line for each field a row names**, oldest row first, the row's ID breaking a tie. A field that was changed
 *   without its values being kept (`changed`) is printed as the record holds it now; everything else as the row holds it.
 * - **A graduation's sealed code is never printed**, whatever the row or the record holds.
 * - **No hook.** Nothing calls this class but the command, so it has no `init()`.
 */
final class WPCPM_People_Changes {

	/** The kinds of history row it lists. A fill's row, an import's row and a program's row are not changes of the site's. */
	private const KINDS = array(
		WPCPM_Institution_Audit::KIND_ENROLLMENT_MOVED,
		WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED,
		WPCPM_Institution_Audit::KIND_MENTOR_REC_CHANGED,
	);

	/** The columns of a line, in the order they are printed. */
	private const COLUMNS = array( 'when', 'kind', 'key', 'airtable', 'field', 'from', 'to', 'by', 'ground' );

	/** What the actor column says for a change the site made by itself. */
	private const SITE = 'site';

	/**
	 * Every line of every change written at or after a time.
	 *
	 * @param int|string $since A Unix time; a row written in that very second is listed.
	 * @return array[] Lines, each `when` (UTC, `Y-m-d H:i:s`), `kind`, `key`, `airtable`, `field`, `from`, `to`, `by` and
	 *                 `ground`, all text.
	 */
	public static function rows( $since ): array {
		$since = is_numeric( $since ) ? max( 0, (int) $since ) : 0;

		$posts = get_posts(
			array(
				'post_type'        => WPCPM_Institution_Audit::POST_TYPE,
				'post_status'      => 'private',
				'numberposts'      => -1,
				'orderby'          => array(
					'date' => 'ASC',
					'ID'   => 'ASC',
				),
				'suppress_filters' => true,
				'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- once, at the way back.
					array(
						'key'     => WPCPM_Institution_Audit::META_KIND,
						'value'   => self::KINDS,
						'compare' => 'IN',
					),
				),
				'date_query'       => array(
					array(
						'column'    => 'post_date_gmt',
						'after'     => gmdate( 'Y-m-d H:i:s', $since ),
						'inclusive' => true,
					),
				),
			)
		);

		$listed = array();

		foreach ( (array) $posts as $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}

			$at = strtotime( (string) $post->post_date_gmt . ' UTC' );

			// The query is asked for the second, and this is the second asked: a row before it is never listed.
			if ( false === $at || $at < $since ) {
				continue;
			}

			$listed[] = array( $at, (int) $post->ID, $post );
		}

		usort(
			$listed,
			static function ( $a, $b ) {
				return array( $a[0], $a[1] ) <=> array( $b[0], $b[1] );
			}
		);

		$lines = array();
		$known = array();

		foreach ( $listed as $item ) {
			foreach ( self::lines_of( $item[2], $item[0], $known ) as $line ) {
				$lines[] = $line;
			}
		}

		return $lines;
	}

	/**
	 * The CSV of lines: the header, then each line, as the schools' export writes a file (byte order mark, line ends, a
	 * cell that starts a formula guarded).
	 *
	 * @param array[] $rows As `rows()` answers.
	 * @return string
	 */
	public static function csv( array $rows ): string {
		$matrix = array(
			array(
				__( 'When (UTC)', 'wpcredits-program-manager' ),
				__( 'Kind', 'wpcredits-program-manager' ),
				__( 'Key', 'wpcredits-program-manager' ),
				__( 'Airtable IDs', 'wpcredits-program-manager' ),
				__( 'Field', 'wpcredits-program-manager' ),
				__( 'From', 'wpcredits-program-manager' ),
				__( 'To', 'wpcredits-program-manager' ),
				__( 'By', 'wpcredits-program-manager' ),
				__( 'Ground', 'wpcredits-program-manager' ),
			),
		);

		foreach ( $rows as $row ) {
			$cells = array();

			foreach ( self::COLUMNS as $column ) {
				$cells[] = is_array( $row ) && isset( $row[ $column ] ) && is_scalar( $row[ $column ] ) ? (string) $row[ $column ] : '';
			}

			$matrix[] = $cells;
		}

		return WPCPM_Institution_Export::csv( $matrix );
	}

	/**
	 * `wp wpcredits people_changes --since=<time>`: print the changes, as CSV, to standard output.
	 *
	 * @param array $args       Positional arguments (none are used).
	 * @param array $assoc_args `since`.
	 */
	public static function command( array $args, array $assoc_args ): void {
		$since = self::since_of( $assoc_args['since'] ?? null );

		if ( null === $since ) {
			WP_CLI::error( __( 'Give the time to list from, in UTC: --since="2026-12-28 02:00".', 'wpcredits-program-manager' ) );
			return;
		}

		WP_CLI::line( self::csv( self::rows( $since ) ) );
	}

	/**
	 * A `--since` as given: digits (a Unix time), or a UTC time as `Y-m-d H:i` or `Y-m-d H:i:s` that reads back to
	 * itself, so a date that does not exist, or a time with a zone or a word in it, is no time.
	 *
	 * @param mixed $value The option's value.
	 * @return int|null The Unix time, or null for anything else.
	 */
	private static function since_of( $value ): ?int {
		if ( ! is_string( $value ) ) {
			return null;
		}

		if ( 1 === preg_match( '/^[0-9]{1,15}\z/', $value ) ) {
			return (int) $value;
		}

		foreach ( array( '!Y-m-d H:i', '!Y-m-d H:i:s' ) as $format ) {
			$date = DateTimeImmutable::createFromFormat( $format, $value, new DateTimeZone( 'UTC' ) );

			if ( $date instanceof DateTimeImmutable && $date->format( ltrim( $format, '!' ) ) === $value ) {
				return $date->getTimestamp();
			}
		}

		return null;
	}

	/**
	 * The lines one history row gives.
	 *
	 * @param WP_Post $post  The row.
	 * @param int     $at    When it was written, a Unix time.
	 * @param array   $known The records read so far in this run, by kind and key (kept between calls).
	 * @return array[] Lines, as `rows()` answers them.
	 */
	private static function lines_of( WP_Post $post, int $at, array &$known ): array {
		$kind = (string) get_post_meta( $post->ID, WPCPM_Institution_Audit::META_KIND, true );

		if ( ! in_array( $kind, self::KINDS, true ) ) {
			return array();
		}

		$is_mentor = WPCPM_Institution_Audit::KIND_MENTOR_REC_CHANGED === $kind;
		$key       = trim( (string) get_post_meta( $post->ID, $is_mentor ? WPCPM_Institution_Audit::META_MENTOR_REC : WPCPM_Institution_Audit::META_ENROLLMENT, true ) );

		if ( '' === $key ) {
			return array();
		}

		$data = get_post_meta( $post->ID, WPCPM_Institution_Audit::META_DATA, true );

		// A row with no data is one a request stopped on its way (eraser fix 7b): it changed nothing, and gives no line.
		if ( ! is_array( $data ) ) {
			return array();
		}

		// The mentor fill's own rows are of the changing kind; their data holds the fields it filled, as no writer of the
		// site's own does. Airtable already holds what it filled, so they are left out, as the switch's stamps leave them.
		if ( array_key_exists( 'fields', $data ) ) {
			return array();
		}

		// The notes import's own mentor rows are of the changing kind too; their data is the two counts it brought over
		// (no writer of the site's own writes a count alone). Airtable already holds those notes, so they are left out,
		// as their enrollment twin (`enrollment_imported`) is.
		if ( $is_mentor && array( 'comments', 'notes' ) === self::sorted_keys( $data ) && is_int( $data['notes'] ) && is_int( $data['comments'] ) ) {
			return array();
		}

		$id = $is_mentor ? 'mentor:' . $key : 'enrollment:' . $key;

		if ( ! array_key_exists( $id, $known ) ) {
			$known[ $id ] = self::record_of( $is_mentor, $key );
		}

		$record = $known[ $id ];
		$base   = array(
			'when'     => gmdate( 'Y-m-d H:i:s', $at ),
			'kind'     => $kind,
			'key'      => $key,
			'airtable' => self::airtable_of( $is_mentor, $record ),
			'by'       => self::actor_of( (int) get_post_meta( $post->ID, WPCPM_Institution_Audit::META_ACTOR, true ) ),
			'ground'   => (string) get_post_meta( $post->ID, WPCPM_Institution_Audit::META_GROUND, true ),
		);

		$lines = array();

		if ( WPCPM_Institution_Audit::KIND_ENROLLMENT_MOVED === $kind ) {
			$lines[] = self::line( $base, 'state', self::text( 'state', $data['from'] ?? '' ), self::text( 'state', $data['to'] ?? '' ) );

			foreach ( array( 'reason', 'note' ) as $field ) {
				$value = self::text( $field, $data[ $field ] ?? '' );

				if ( '' !== $value ) {
					$lines[] = self::line( $base, $field, '', $value );
				}
			}

			return $lines;
		}

		foreach ( $data as $field => $value ) {
			$field = (string) $field;

			if ( is_array( $value ) && array_key_exists( 'from', $value ) && array_key_exists( 'to', $value ) ) {
				$lines[] = self::line( $base, $field, self::text( $field, $value['from'] ), self::text( $field, $value['to'] ) );
			} elseif ( is_array( $value ) && array( 'changed' ) === array_keys( $value ) && true === $value['changed'] ) {
				$lines[] = self::line( $base, $field, '', self::text( $field, is_array( $record ) && array_key_exists( $field, $record ) ? $record[ $field ] : '' ) );
			} else {
				$lines[] = self::line( $base, $field, '', self::text( $field, $value ) );
			}
		}

		return $lines;
	}

	/**
	 * A row's data keys, sorted.
	 *
	 * @param array $data The row's data.
	 * @return string[]
	 */
	private static function sorted_keys( array $data ): array {
		$keys = array_map( 'strval', array_keys( $data ) );
		sort( $keys );

		return $keys;
	}

	/**
	 * One line.
	 *
	 * @param array  $base  The columns every line of a row shares.
	 * @param string $field The field.
	 * @param string $from  The value before.
	 * @param string $to    The value after.
	 * @return array
	 */
	private static function line( array $base, string $field, string $from, string $to ): array {
		$line = array();

		foreach ( self::COLUMNS as $column ) {
			$line[ $column ] = $base[ $column ] ?? '';
		}

		$line['field'] = $field;
		$line['from']  = $from;
		$line['to']    = $to;

		return $line;
	}

	/**
	 * A value as a cell holds it: text as it is, a whole number as its digits, anything else (a list, true or false) as
	 * JSON. A graduation's sealed code is taken out of it first, wherever it sits, so no code is ever printed.
	 *
	 * @param string $field The field the value is of.
	 * @param mixed  $value The value.
	 * @return string
	 */
	private static function text( string $field, $value ): string {
		if ( 'graduation' === $field && is_array( $value ) ) {
			unset( $value['code'] );
		}

		if ( is_string( $value ) ) {
			return $value;
		}

		if ( is_int( $value ) || is_float( $value ) ) {
			return (string) $value;
		}

		if ( null === $value ) {
			return '';
		}

		// Readable letters and slashes: this is typed into a base by a person.
		$json = wp_json_encode( $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );

		return is_string( $json ) ? $json : '';
	}

	/**
	 * The record a row is about, as it is now, a removed one too.
	 *
	 * @param bool   $is_mentor Whether it is a mentor record (else an enrollment).
	 * @param string $key       Its key.
	 * @return array|null The record, null when the store holds none.
	 */
	private static function record_of( bool $is_mentor, string $key ): ?array {
		$store = $is_mentor ? 'WPCPM_Mentor_Records' : 'WPCPM_Enrollments';

		if ( ! class_exists( $store ) ) {
			return null;
		}

		$post_id = (int) $store::find_by_key( $key, true );

		return $post_id > 0 ? $store::get( $post_id ) : null;
	}

	/**
	 * A record's Airtable IDs as one cell: an enrollment's `students`, `reports` and `feedback` in that order, a mentor
	 * record's one, joined by a space, the empty ones left out.
	 *
	 * @param bool       $is_mentor Whether it is a mentor record.
	 * @param array|null $record    The record now.
	 * @return string
	 */
	private static function airtable_of( bool $is_mentor, ?array $record ): string {
		if ( null === $record || ! isset( $record['airtable'] ) ) {
			return '';
		}

		$ids = $is_mentor ? array( $record['airtable'] ) : array_map(
			static function ( $table ) use ( $record ) {
				return is_array( $record['airtable'] ) && isset( $record['airtable'][ $table ] ) ? $record['airtable'][ $table ] : '';
			},
			array( 'students', 'reports', 'feedback' )
		);

		return implode(
			' ',
			array_filter(
				array_map(
					static function ( $id ) {
						return is_string( $id ) ? trim( $id ) : '';
					},
					$ids
				),
				static function ( $value ) {
					return '' !== (string) $value;
				}
			)
		);
	}

	/**
	 * Who made a change: the account's login, `site` for the site itself, the ID alone for an account that is gone.
	 *
	 * @param int $actor The account's ID, 0 for the site.
	 * @return string
	 */
	private static function actor_of( int $actor ): string {
		if ( $actor <= 0 ) {
			return self::SITE;
		}

		$user = get_userdata( $actor );

		return $user && isset( $user->user_login ) && '' !== (string) $user->user_login ? (string) $user->user_login : (string) $actor;
	}
}
