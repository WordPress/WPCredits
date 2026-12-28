<?php
/**
 * Pulls institutions in from Airtable and keeps them in sync with the local
 * institutions table. Each program has its own independent connection, since each
 * can live in a completely different Airtable base.
 *
 * A program can read the Education Directory feed instead: a public address
 * that lists its confirmed schools and needs no token. See SOURCE_FEED.
 *
 * WPCC is not one of them — see PROGRAM_KEYS and EPM_Campus_Connect.
 *
 * @package Education_Programs_Map
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Syncs each program's institutions from its own Airtable base into the local table.
 */
class EPM_Airtable {

	const OPTION_NAME      = 'epm_airtable_settings';
	const LAST_RESULT_NAME = 'epm_airtable_last_result';
	const CRON_HOOK        = 'epm_airtable_auto_sync';
	const CRON_INTERVAL    = 'epm_weekly';

	/**
	 * Marks the institutions table rows this sync owns, so its hiding pass can
	 * never touch rows imported by the Campus Connect events sync (which also
	 * writes "wpcc"-tagged rows).
	 */
	const SOURCE = 'airtable';

	/**
	 * Where a program's institutions are read from: its own Airtable base, or
	 * the Education Directory feed. Both write rows this sync owns (SOURCE), so
	 * a program that changes its source hides what the new one does not list.
	 */
	const SOURCE_AIRTABLE = 'airtable';
	const SOURCE_FEED     = 'feed';

	/**
	 * Goes before a feed's key in the column the Airtable sync keeps its record
	 * ID in, so the two can never be taken for each other: no Airtable record
	 * ID holds a colon.
	 */
	const FEED_PREFIX = 'feed:';

	/**
	 * The programs that read the feed unless their settings say otherwise, and
	 * the address each reads. Every other program reads Airtable.
	 *
	 * @var array<string,string>
	 */
	const DEFAULT_FEEDS = array(
		'wpcredits' => 'https://wordpresseducation.org/wp-json/wpcpm/v1/partner-places',
	);

	/**
	 * The programs that can each have their own institutions-table connection.
	 *
	 * WPCC is deliberately absent: Campus Connect activity is imported from the
	 * WordCamp Central events table by EPM_Campus_Connect instead, which reads a
	 * different Airtable base with a completely different shape. Having both would
	 * mean two connections claiming the same program.
	 *
	 * @var string[]
	 */
	const PROGRAM_KEYS = array( 'wpcredits', 'student_club' );

	/**
	 * Hook the weekly auto-sync interval and its cron event into WordPress.
	 */
	public function __construct() {
		add_filter( 'cron_schedules', array( $this, 'register_schedule' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- interval is intentionally 7 days; see register_schedule().
		add_action( self::CRON_HOOK, array( __CLASS__, 'run_scheduled_syncs' ) );
	}

	/**
	 * Register the "every 7 days" cron interval used for auto-sync.
	 *
	 * @param array $schedules Existing cron schedules.
	 * @return array
	 */
	public function register_schedule( $schedules ) {
		$schedules[ self::CRON_INTERVAL ] = array(
			'interval' => 7 * DAY_IN_SECONDS,
			'display'  => __( 'Every 7 Days', 'education-programs-map' ),
		);

		return $schedules;
	}

	/**
	 * Schedule the recurring sync if any program has auto-sync enabled and
	 * configured; unschedule it if none do. Call this after any connection is saved.
	 */
	public static function maybe_schedule() {
		$any_enabled = false;

		foreach ( self::PROGRAM_KEYS as $program ) {
			$settings = self::get_settings( $program );
			if ( ! empty( $settings['auto_sync'] ) && self::is_configured( $program ) ) {
				$any_enabled = true;
				break;
			}
		}

		// The Campus Connect events sync shares this one weekly event rather than
		// scheduling a second, so its auto-sync toggle has to be considered here too.
		if ( ! $any_enabled && EPM_Campus_Connect::is_auto_sync_ready() ) {
			$any_enabled = true;
		}

		$scheduled = wp_next_scheduled( self::CRON_HOOK );

		if ( $any_enabled && ! $scheduled ) {
			wp_schedule_event( time(), self::CRON_INTERVAL, self::CRON_HOOK );
		} elseif ( ! $any_enabled && $scheduled ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
		}
	}

	/**
	 * Cron callback: run a sync for every program that has auto-sync enabled.
	 */
	public static function run_scheduled_syncs() {
		foreach ( self::PROGRAM_KEYS as $program ) {
			$settings = self::get_settings( $program );
			if ( ! empty( $settings['auto_sync'] ) && self::is_configured( $program ) ) {
				self::store_result( $program, self::run_sync( $program ), 'auto' );
			}
		}

		if ( EPM_Campus_Connect::is_auto_sync_ready() ) {
			EPM_Campus_Connect::store_result( EPM_Campus_Connect::run_sync(), 'auto' );
		}
	}

	/**
	 * Save the outcome of a sync (manual or automatic) for display in the admin screen.
	 *
	 * @param string         $program Program key the sync was run for.
	 * @param array|WP_Error $result  Return value of run_sync().
	 * @param string         $trigger Either 'manual' or 'auto'.
	 */
	public static function store_result( $program, $result, $trigger ) {
		$all = get_option( self::LAST_RESULT_NAME );
		$all = is_array( $all ) ? $all : array();

		$record = array(
			'trigger'   => $trigger,
			'timestamp' => time(),
		);

		if ( is_wp_error( $result ) ) {
			$record['error'] = $result->get_error_message();
		} else {
			$record['created'] = $result['created'];
			$record['updated'] = $result['updated'];
			$record['hidden']  = $result['hidden'];
			$record['skipped'] = $result['skipped'];
		}

		$all[ $program ] = $record;

		update_option( self::LAST_RESULT_NAME, $all, false );
	}

	/**
	 * Get the outcome of the most recent sync for a program, if any.
	 *
	 * @param string $program Program key.
	 * @return array|null
	 */
	public static function get_last_result( $program ) {
		$all = get_option( self::LAST_RESULT_NAME );
		return is_array( $all ) && isset( $all[ $program ] ) ? $all[ $program ] : null;
	}

	/**
	 * Default connection settings for a single program.
	 *
	 * @param string $program Program key. A program of DEFAULT_FEEDS reads the feed.
	 * @return array<string,mixed>
	 */
	public static function defaults( $program = '' ) {
		$feed_url = self::DEFAULT_FEEDS[ $program ] ?? '';

		return array(
			'source'          => '' !== $feed_url ? self::SOURCE_FEED : self::SOURCE_AIRTABLE,
			'feed_url'        => $feed_url,
			'token'           => '',
			'base_id'         => '',
			'table_name'      => 'Institutions',
			'countries_table' => 'Countries',
			'filter_formula'  => "{Current Stage}='Confirmed'",
			'auto_sync'       => false,
		);
	}

	/**
	 * Get the current connection settings for one program, merged with defaults.
	 *
	 * @param string $program Program key.
	 * @return array<string,mixed>
	 */
	public static function get_settings( $program ) {
		$all    = get_option( self::OPTION_NAME );
		$all    = is_array( $all ) ? $all : array();
		$stored = isset( $all[ $program ] ) && is_array( $all[ $program ] ) ? $all[ $program ] : array();

		$settings = wp_parse_args( $stored, self::defaults( $program ) );

		// Only the two known sources are accepted; anything else is the program's default.
		if ( ! in_array( $settings['source'], array( self::SOURCE_AIRTABLE, self::SOURCE_FEED ), true ) ) {
			$settings['source'] = self::defaults( $program )['source'];
		}

		return $settings;
	}

	/**
	 * Save the connection settings for one program, leaving the others untouched.
	 *
	 * @param string $program  Program key.
	 * @param array  $settings Settings to save for that program.
	 */
	public static function save_settings( $program, array $settings ) {
		$all             = get_option( self::OPTION_NAME );
		$all             = is_array( $all ) ? $all : array();
		$all[ $program ] = $settings;

		update_option( self::OPTION_NAME, $all, false );
	}

	/**
	 * Whether enough settings are present to attempt a sync for a program.
	 *
	 * @param string $program Program key.
	 * @return bool
	 */
	public static function is_configured( $program ) {
		$settings = self::get_settings( $program );

		// The feed is public: its address is all a sync needs.
		if ( self::SOURCE_FEED === $settings['source'] ) {
			return '' !== $settings['feed_url'];
		}

		return '' !== $settings['token'] && '' !== $settings['base_id'] && '' !== $settings['table_name'];
	}

	/**
	 * Build a record-ID => name map for the linked "Countries" table.
	 *
	 * @param array  $settings Connection settings for the relevant program.
	 * @param string $table    Countries table name or ID.
	 * @return array<string,string>|WP_Error
	 */
	private static function fetch_country_names( $settings, $table ) {
		$records = EPM_Airtable_Client::fetch_all( $settings['token'], $settings['base_id'], $table, array( 'fields' => array( 'Name' ) ) );

		if ( is_wp_error( $records ) ) {
			return $records;
		}

		$map = array();
		foreach ( $records as $record ) {
			$map[ $record['id'] ] = $record['fields']['Name'] ?? '';
		}

		return $map;
	}

	/**
	 * Pull matching institution records from a program's Airtable base, geocode
	 * them, and upsert them into the local institutions table. Any previously-synced
	 * institution (for this program) whose Airtable record no longer matches the
	 * filter is hidden from the public map rather than deleted.
	 *
	 * @param string $program Program key to sync and assign to imported institutions.
	 * @return array{created:int,updated:int,hidden:int,skipped:string[]}|WP_Error
	 */
	public static function run_sync( $program ) {
		if ( self::SOURCE_FEED === self::get_settings( $program )['source'] ) {
			return self::run_feed_sync( $program );
		}

		if ( ! self::is_configured( $program ) ) {
			return new WP_Error( 'epm_airtable_not_configured', __( 'Add an Airtable token, base ID, and table name before syncing.', 'education-programs-map' ) );
		}

		$settings = self::get_settings( $program );

		$countries = self::fetch_country_names( $settings, $settings['countries_table'] );
		if ( is_wp_error( $countries ) ) {
			return $countries;
		}

		$fields_to_fetch = array( 'Name', 'City', 'Country', 'Website' );
		$params          = array( 'fields' => $fields_to_fetch );
		if ( '' !== $settings['filter_formula'] ) {
			$params['filterByFormula'] = $settings['filter_formula'];
		}

		$records = EPM_Airtable_Client::fetch_all( $settings['token'], $settings['base_id'], $settings['table_name'], $params );
		if ( is_wp_error( $records ) ) {
			return $records;
		}

		$created     = 0;
		$updated     = 0;
		$skipped     = array();
		$matched_ids = array();

		foreach ( $records as $record ) {
			// Recorded before anything can skip the record: it still matches the filter, so
			// a marker it already has must stay on the map even if this run cannot update it.
			$matched_ids[] = $record['id'];

			$fields = $record['fields'] ?? array();
			$name   = sanitize_text_field( trim( (string) ( $fields['Name'] ?? '' ) ) );
			$city   = sanitize_text_field( trim( (string) ( $fields['City'] ?? '' ) ) );

			if ( '' === $name || '' === $city ) {
				$skipped[] = ( '' !== $name ? $name : $record['id'] ) . ' — ' . __( 'missing name or city', 'education-programs-map' );
				continue;
			}

			$country = '';
			foreach ( (array) ( $fields['Country'] ?? array() ) as $country_id ) {
				if ( ! empty( $countries[ $country_id ] ) ) {
					$country = sanitize_text_field( $countries[ $country_id ] );
					break;
				}
			}

			$location = EPM_Geocoder::geocode( $city, $country );
			if ( ! $location ) {
				$skipped[] = "{$name} — " . __( 'could not determine coordinates', 'education-programs-map' );
				continue;
			}

			$website = trim( (string) ( $fields['Website'] ?? '' ) );
			if ( '' !== $website && ! preg_match( '#^https?://#i', $website ) ) {
				$website = 'https://' . $website;
			}

			$data = array(
				'name'             => $name,
				'city'             => $city,
				'country'          => $country,
				'latitude'         => $location['lat'],
				'longitude'        => $location['lng'],
				'programs'         => array( $program ),
				'event_count'      => 0,
				'website'          => $website ? esc_url_raw( $website ) : '',
				'wpcc_url'         => '',
				'student_club_url' => '',
				'airtable_id'      => $record['id'],
				'source'           => self::SOURCE,
				'hidden'           => false,
			);

			$existing = EPM_DB::get_by_airtable_id( $record['id'] );

			if ( $existing ) {
				// Keep manually-added programs/links intact; only refresh the Airtable-sourced fields.
				$data['programs']         = array_unique( array_merge( EPM_DB::parse_programs( $existing->programs ), array( $program ) ) );
				$data['wpcc_url']         = $existing->wpcc_url;
				$data['student_club_url'] = $existing->student_club_url;
				$data['event_count']      = $existing->event_count;

				EPM_DB::update( $existing->id, $data );
				++$updated;
			} else {
				EPM_DB::insert( $data );
				++$created;
			}

			// Be a good citizen towards the free geocoding service; avoid hammering it.
			usleep( 500000 );
		}

		$hidden = EPM_DB::hide_airtable_records_except( $program, $matched_ids, self::SOURCE );

		return array(
			'created' => $created,
			'updated' => $updated,
			'hidden'  => $hidden,
			'skipped' => $skipped,
		);
	}

	/**
	 * Read a program's institutions from the Education Directory feed and upsert
	 * them into the local institutions table.
	 *
	 * A school is known by the feed's key, stored behind FEED_PREFIX where the
	 * Airtable sync stores its record ID. On the first sync from the feed no row
	 * holds such a key yet, so an institution the Airtable sync made for this
	 * program is taken over by its name (trimmed, whatever the case) and given the
	 * key, instead of a second row being added for the same school. The same
	 * holds if the feed's keys ever change: a row whose key the feed no longer
	 * lists is taken over by its name.
	 *
	 * After the whole feed has been read, the institutions this sync owns that
	 * the feed does not list are hidden, the ones Airtable made included. A feed
	 * that could not be read, or that lists nothing, is an error returned before
	 * anything is written or hidden. Institutions added by hand are never touched.
	 *
	 * @param string $program Program key to sync and assign to imported institutions.
	 * @return array{created:int,updated:int,hidden:int,skipped:string[]}|WP_Error
	 */
	private static function run_feed_sync( $program ) {
		$settings = self::get_settings( $program );

		if ( '' === $settings['feed_url'] ) {
			return new WP_Error( 'epm_feed_not_configured', __( 'Save the feed address before syncing.', 'education-programs-map' ) );
		}

		$places = EPM_Feed_Client::fetch_places( $settings['feed_url'] );
		if ( is_wp_error( $places ) ) {
			return $places;
		}

		$listed = array();
		foreach ( $places as $place ) {
			$listed[ self::FEED_PREFIX . $place['key'] ] = true;
		}

		// The institutions a sync made for this program that the feed does not list by
		// key: the ones the Airtable sync made, and any whose key the feed has dropped.
		// By name, each can be taken over once.
		$unclaimed = array();
		foreach ( EPM_DB::get_all( $program ) as $row ) {
			if ( self::SOURCE === $row->source && '' !== (string) $row->airtable_id && ! isset( $listed[ $row->airtable_id ] ) && in_array( $program, EPM_DB::parse_programs( $row->programs ), true ) ) {
				$unclaimed[ self::fold_name( $row->name ) ][] = $row;
			}
		}

		$created     = 0;
		$updated     = 0;
		$skipped     = array();
		$matched_ids = array();

		foreach ( $places as $place ) {
			$feed_id = self::FEED_PREFIX . $place['key'];

			// Recorded before anything can skip the place: the feed still lists it, so a
			// marker it already has must stay on the map even if this run cannot update it.
			$matched_ids[] = $feed_id;

			$name    = self::fit( sanitize_text_field( trim( $place['name'] ) ) );
			$city    = isset( $place['city'] ) && is_string( $place['city'] ) ? self::fit( sanitize_text_field( trim( $place['city'] ) ) ) : '';
			$country = isset( $place['country'] ) && is_string( $place['country'] ) ? self::fit( sanitize_text_field( trim( $place['country'] ) ) ) : '';
			$lat     = $place['lat'] ?? null;
			$lng     = $place['lng'] ?? null;
			$placed  = ( is_int( $lat ) || is_float( $lat ) ) && ( is_int( $lng ) || is_float( $lng ) ) && abs( $lat ) <= 90 && abs( $lng ) <= 180;

			$existing = EPM_DB::get_by_airtable_id( $feed_id );
			if ( ! $existing && ! empty( $unclaimed[ self::fold_name( $name ) ] ) ) {
				$existing = array_shift( $unclaimed[ self::fold_name( $name ) ] );

				// Until it is given the feed's key below, the row is kept by the ID it has.
				$matched_ids[] = $existing->airtable_id;
			}

			if ( '' === $name || ( ! $placed && '' === $city ) ) {
				$skipped[] = ( '' !== $name ? $name : $place['key'] ) . ' - ' . __( 'missing name or city', 'education-programs-map' );
				continue;
			}

			if ( $placed ) {
				$location = array(
					'lat' => (float) $lat,
					'lng' => (float) $lng,
				);
			} else {
				$location = EPM_Geocoder::geocode( $city, $country );

				// Be a good citizen towards the free geocoding service; avoid hammering it.
				usleep( 500000 );
			}

			if ( ! $location ) {
				$skipped[] = $name . ' - ' . __( 'could not determine coordinates', 'education-programs-map' );
				continue;
			}

			$website = isset( $place['website'] ) && is_string( $place['website'] ) && preg_match( '#^https?://#i', $place['website'] ) ? esc_url_raw( $place['website'] ) : '';

			// An address longer than its column is left out: the marker matters more than its link.
			if ( strlen( $website ) > 255 ) {
				$website = '';
			}

			$data = array(
				'name'             => $name,
				'city'             => $city,
				'country'          => $country,
				'latitude'         => $location['lat'],
				'longitude'        => $location['lng'],
				'programs'         => array( $program ),
				'event_count'      => 0,
				'website'          => $website,
				'wpcc_url'         => '',
				'student_club_url' => '',
				'airtable_id'      => $feed_id,
				'source'           => self::SOURCE,
				'hidden'           => false,
			);

			if ( $existing ) {
				// Keep manually-added programs/links intact; only refresh the feed-sourced fields.
				$data['programs']         = array_unique( array_merge( EPM_DB::parse_programs( $existing->programs ), array( $program ) ) );
				$data['wpcc_url']         = $existing->wpcc_url;
				$data['student_club_url'] = $existing->student_club_url;
				$data['event_count']      = $existing->event_count;

				$saved = EPM_DB::update( $existing->id, $data );
			} else {
				$saved = EPM_DB::insert( $data );
			}

			// A save the database refused is no marker: counting it would report one that is not there.
			if ( is_wp_error( $saved ) ) {
				$skipped[] = $name . ' - ' . __( 'could not be saved to the database', 'education-programs-map' );
				continue;
			}

			if ( $existing ) {
				++$updated;
			} else {
				++$created;
			}
		}

		$hidden = EPM_DB::hide_airtable_records_except( $program, $matched_ids, self::SOURCE );

		return array(
			'created' => $created,
			'updated' => $updated,
			'hidden'  => $hidden,
			'skipped' => $skipped,
		);
	}

	/**
	 * A value cut to fit its column, counted in bytes.
	 *
	 * The institutions table takes the charset the site had when it was made, and on a
	 * latin1 table a VARCHAR(191) holds 191 bytes, not 191 characters. A longer value
	 * makes the whole save fail. mb_strcut() cuts to a count of bytes on a whole character.
	 *
	 * @param string $value The value.
	 * @param int    $bytes The most bytes the column holds.
	 * @return string
	 */
	private static function fit( $value, $bytes = 191 ) {
		if ( strlen( $value ) <= $bytes ) {
			return $value;
		}

		$ellipsis = '...';

		return rtrim( mb_strcut( $value, 0, $bytes - strlen( $ellipsis ), 'UTF-8' ) ) . $ellipsis;
	}

	/**
	 * Whether the ID an institution holds is a feed's key, not an Airtable record ID.
	 *
	 * @param string $airtable_id What the institution's `airtable_id` column holds.
	 * @return bool
	 */
	public static function is_feed_id( $airtable_id ) {
		return 0 === strpos( (string) $airtable_id, self::FEED_PREFIX );
	}

	/**
	 * A name as two names are compared: trimmed, in lower case.
	 *
	 * @param string $name An institution's name.
	 * @return string
	 */
	private static function fold_name( $name ) {
		$name = trim( (string) $name );

		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $name, 'UTF-8' ) : strtolower( $name );
	}
}
