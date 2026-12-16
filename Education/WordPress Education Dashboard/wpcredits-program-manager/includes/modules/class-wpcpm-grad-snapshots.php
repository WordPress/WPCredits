<?php
/**
 * The post-graduation snapshots: the routes the snapshot script uses, and the privacy tools that reach what it keeps.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The post-graduation snapshot script reads the graduates and writes one snapshot a graduate a month to the site,
 * through two routes under `wpcpm/v1` that answer only the account that holds the capability `wpcpm_snapshots`
 * (given to no role; the controller grants it to the one account the script signs in as).
 *
 * - `GET /graduates`: with the site keeping the record, one row a username (`username`, `month`, `track`) from the
 *   live enrollments at Graduated, read in one query; with the setting off, `source` `copies` and nobody, and nothing
 *   read, since the copies hold no graduation date. Nothing else is answered: no name, address, key or account.
 * - `POST /snapshots`: a JSON object whose keys are the ten fields of the Airtable Snapshots table
 *   (`bin/fixtures/archive-tables-fields.json`). One private post of the type `wpcpm_grad_snapshot` a username and
 *   month, found by its pair (`META_PAIR`) under a lock; a second request for the pair replaces the first.
 *
 * Snapshots are not the people's record: the routes answer in both modes and under the freeze, and write no history
 * row, send no email and make no Airtable request.
 *
 * **A post is written whole.** The row first and the pair last, so a request cut short leaves a post no ordinary
 * reader finds: ordinary readers find a snapshot by its pair. The privacy tools also read the insertion marker on the
 * post itself, and a refused deletion keeps a retry marker on the post until it is removed.
 *
 * **The privacy tools.** A person's snapshots are found by the WordPress.org usernames of the enrollments the
 * exporter and the eraser reach: the asked account's, wherever they are stored, and those stored at the address that
 * nobody or an account that is gone holds, removed ones included, never another live account's; compared exactly.
 * The eraser is registered ahead of the one that blanks those usernames, so WordPress asks it first; it deletes for
 * good.
 */
final class WPCPM_Grad_Snapshots {

	/** The post type a snapshot is kept under. */
	const POST_TYPE = 'wpcpm_grad_snapshot';

	/** The route that lists the graduates, under `wpcpm/v1`. */
	const ROUTE_GRADUATES = '/graduates';

	/** The route that takes a snapshot, under `wpcpm/v1`. */
	const ROUTE_SNAPSHOTS = '/snapshots';

	/** The id of the exporter and the eraser, and of the group they list. */
	const PRIVACY_ID = 'wpcpm-grad-snapshots';

	/** The capability both routes answer, until `WPCPM_Roles::CAP_SNAPSHOTS` reaches this branch. */
	private const CAP = 'wpcpm_snapshots';

	/** The routes' namespace. */
	private const REST_NAMESPACE = 'wpcpm/v1';

	/** Post meta: the pair, `<username>|<Y-m>`. Written last. */
	private const META_PAIR = '_wpcpm_gsnap_pair';

	/** Post meta: the row, the ten fields in order. */
	private const META_ROW = '_wpcpm_gsnap_row';

	/** Post meta: the lowercased privacy address kept on a snapshot while its deletion is pending retry. */
	private const META_ERASING = '_wpcpm_gsnap_erasing';

	/** The fields of a snapshot, in order: the names of `bin/fixtures/archive-tables-fields.json`'s `snapshots_fields`. */
	private const FIELDS = array(
		'Snapshot',
		'WP Username',
		'Snapshot Date',
		'Grad Date',
		'Grad Date Source',
		'Months Since Grad',
		'Recent 30d',
		'Recent 90d',
		'Recent 365d',
		'Track',
	);

	/** The choices of `Grad Date Source`: the fixture's `snapshots_choices`. */
	private const SOURCES = array( 'badge', 'airtable', 'unknown', 'course' );

	/** The fields that hold a count. */
	private const COUNTS = array( 'Months Since Grad', 'Recent 30d', 'Recent 90d', 'Recent 365d' );

	/** The lock's name before the pair's hash; its `wpcpm_people_` prefix is swept by the uninstaller. */
	private const LOCK_PREFIX = 'wpcpm_people_snapshot_';

	/** How long the pair's lock is held, in seconds. */
	private const LOCK_TTL = 30;

	/** Snapshots on a page of the export. */
	private const PRIVACY_PAGE = 50;

	/** Every status a snapshot post can be at. */
	private const ALL_STATUSES = array( 'publish', 'future', 'draft', 'pending', 'private', 'trash', 'auto-draft', 'inherit' );

	/**
	 * Hooks. Called from `wpcpm_bootstrap()`.
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );

		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );

		// Ahead of the eraser that blanks the usernames this one finds a person's snapshots by.
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ), 5 );
	}

	/**
	 * Register the post type: invisible everywhere. The only way to read or write a snapshot is this class.
	 */
	public static function register_post_type(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => false,
				'show_in_menu'        => false,
				'show_in_rest'        => false,
				'show_in_nav_menus'   => false,
				'can_export'          => false,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'delete_with_user'    => false,
				'supports'            => array( 'title' ),
				// A capability pair nobody is granted, so no role reaches a snapshot through a generic post screen.
				'capability_type'     => array( 'wpcpm_grad_snapshot', 'wpcpm_grad_snapshots' ),
				'map_meta_cap'        => true,
			)
		);
	}

	/**
	 * Register the two routes, each allowed only to the account that holds the capability.
	 */
	public static function register_routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE_GRADUATES,
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_graduates' ),
				'permission_callback' => array( __CLASS__, 'permitted' ),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE_SNAPSHOTS,
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_snapshot' ),
				'permission_callback' => array( __CLASS__, 'permitted' ),
			)
		);
	}

	/**
	 * Whether the signed-in account holds the capability. Nobody signed in, or an account without it, is refused
	 * by core with its `rest_forbidden` (401 and 403).
	 *
	 * @return bool
	 */
	public static function permitted(): bool {
		return current_user_can( self::capability() );
	}

	/**
	 * `GET /graduates`: the graduates the script writes snapshots for.
	 *
	 * @param WP_REST_Request $request The request. Unused: the route takes no argument.
	 * @return WP_REST_Response `v`, `source` (`record` or `copies`), `count` and `graduates` (each `username`, `month`
	 *                          as Y-m or '', `track`); never a name, an address, a key or an account.
	 */
	public static function rest_graduates( WP_REST_Request $request ): WP_REST_Response { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found,VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- the REST dispatcher always hands the callback a request; see the docblock.
		$on_site = WPCPM_People::on_site();

		// The copies hold no graduation date, so with the setting off nothing is read and the script keeps reading
		// Airtable until `source` is `record`.
		$rows = $on_site ? self::graduates_from_record() : array();

		$response = new WP_REST_Response(
			array(
				'v'         => 1,
				'source'    => $on_site ? 'record' : 'copies',
				'count'     => count( $rows ),
				'graduates' => $rows,
			),
			200
		);

		$response->header( 'Cache-Control', 'private, no-store' );

		return $response;
	}

	/**
	 * `POST /snapshots`: keep one snapshot, or replace the pair's.
	 *
	 * @param WP_REST_Request $request The request; its JSON body is one object whose keys are among `FIELDS`.
	 * @return WP_REST_Response 201 `stored`, 200 `replaced`, 400 with `code` and `message` for a body refused, 409
	 *                          `wpcpm_snapshot_busy` while another request writes the pair, 500 `wpcpm_snapshot_write`.
	 */
	public static function rest_snapshot( WP_REST_Request $request ): WP_REST_Response {
		$body = $request->get_json_params();
		$body = is_array( $body ) ? $body : array();
		$row  = self::row_of( $body );

		if ( $row instanceof WP_REST_Response ) {
			return $row;
		}

		$pair  = $row['WP Username'] . '|' . substr( $row['Snapshot Date'], 0, 7 );
		$name  = self::LOCK_PREFIX . md5( $pair );
		$token = WPCPM_Lock::take( $name, self::LOCK_TTL );

		if ( '' === $token ) {
			return self::refusal( 'wpcpm_snapshot_busy', __( 'Another request is writing this snapshot. Try again in a minute.', 'wpcredits-program-manager' ), 409 );
		}

		try {
			$post_id = self::find_pair( $pair );

			if ( 0 === $post_id ) {
				return self::store( $row, $pair );
			}

			return self::replace( $post_id, $row );
		} finally {
			WPCPM_Lock::release( $name, $token );
		}
	}

	/**
	 * Delete every snapshot, at any status, half-written ones included, with its meta, for good. Uninstall only.
	 *
	 * @return int How many posts were deleted.
	 */
	public static function delete_all(): int {
		$ids = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => self::ALL_STATUSES,
				'numberposts'      => -1,
				'fields'           => 'ids',
				'suppress_filters' => true,
			)
		);

		$deleted = 0;

		foreach ( (array) $ids as $id ) {
			if ( wp_delete_post( (int) $id, true ) ) {
				++$deleted;
			}
		}

		return $deleted;
	}

	/**
	 * The snapshots' entry in WordPress's Export Personal Data tool.
	 *
	 * @param array $exporters WordPress's exporters.
	 * @return array The same, with the snapshots'.
	 */
	public static function register_exporter( $exporters ): array {
		$exporters = is_array( $exporters ) ? $exporters : array();

		$exporters[ self::PRIVACY_ID ] = array(
			'exporter_friendly_name' => __( 'Post-graduation snapshots', 'wpcredits-program-manager' ),
			'callback'               => array( __CLASS__, 'export' ),
		);

		return $exporters;
	}

	/**
	 * The snapshots' entry in WordPress's Erase Personal Data tool.
	 *
	 * @param array $erasers WordPress's erasers.
	 * @return array The same, with the snapshots'.
	 */
	public static function register_eraser( $erasers ): array {
		$erasers = is_array( $erasers ) ? $erasers : array();

		$erasers[ self::PRIVACY_ID ] = array(
			'eraser_friendly_name' => __( 'Post-graduation snapshots', 'wpcredits-program-manager' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);

		return $erasers;
	}

	/**
	 * WordPress's Export Personal Data tool: the snapshots of the usernames a person's address holds. Read in both
	 * modes.
	 *
	 * @param string $email The address.
	 * @param int    $page  The page, from 1.
	 * @return array{data:array,done:bool}
	 */
	public static function export( $email, $page = 1 ): array {
		$page  = max( 1, (int) $page );
		$ids   = self::snapshots_of( self::usernames( $email ), $email );
		$rows  = array();
		$items = array();

		foreach ( $ids as $id ) {
			$row = get_post_meta( $id, self::META_ROW, true );

			if ( ! is_array( $row ) ) {
				$post = get_post( $id );
				$row  = $post instanceof WP_Post ? array(
					'Snapshot'    => $post->post_title,
					'WP Username' => explode( '|', (string) $post->post_excerpt, 2 )[0],
				) : array();
			}

			$rows[] = array(
				'id'  => $id,
				'row' => $row,
			);
		}

		usort(
			$rows,
			static function ( $a, $b ) {
				$by_day = strcmp( self::text_of( $a['row'], 'Snapshot Date' ), self::text_of( $b['row'], 'Snapshot Date' ) );

				return 0 !== $by_day ? $by_day : $a['id'] - $b['id'];
			}
		);

		foreach ( array_slice( $rows, ( $page - 1 ) * self::PRIVACY_PAGE, self::PRIVACY_PAGE ) as $found ) {
			$data = array();

			foreach ( self::FIELDS as $field ) {
				if ( ! isset( $found['row'][ $field ] ) || ! is_scalar( $found['row'][ $field ] ) ) {
					continue;
				}

				$data[] = array(
					'name'  => $field,
					'value' => esc_html( (string) $found['row'][ $field ] ),
				);
			}

			$items[] = array(
				'group_id'    => self::PRIVACY_ID,
				'group_label' => __( 'Post-graduation snapshots', 'wpcredits-program-manager' ),
				'item_id'     => self::PRIVACY_ID . '-' . $found['id'],
				'data'        => $data,
			);
		}

		return array(
			'data' => $items,
			'done' => $page * self::PRIVACY_PAGE >= count( $rows ),
		);
	}

	/**
	 * WordPress's Erase Personal Data tool: the same snapshots, deleted for good. Runs in both modes and under the
	 * freeze, since snapshots are not the people's record. One call deletes them all, so it is done at once.
	 *
	 * @param string $email The address.
	 * @param int    $page  The page, from 1; not read, for the reason above.
	 * @return array{items_removed:bool,items_retained:bool,messages:array,done:bool}
	 */
	public static function erase( $email, $page = 1 ): array {
		unset( $page );

		$address  = is_string( $email ) ? strtolower( trim( $email ) ) : '';
		$removed  = false;
		$retained = false;

		foreach ( self::snapshots_of( self::usernames( $email ), $address ) as $id ) {
			$post = get_post( $id );

			// The query names the type, but a `pre_get_posts` filter still runs: only a snapshot is marked or deleted.
			if ( ! $post || self::POST_TYPE !== get_post_type( $id ) ) {
				continue;
			}

			$pair  = (string) get_post_meta( $id, self::META_PAIR, true );
			$key   = '' !== $pair ? $pair : (string) $post->post_excerpt;
			$name  = self::LOCK_PREFIX . md5( $key );
			$token = WPCPM_Lock::take( $name, self::LOCK_TTL );

			if ( '' === $token ) {
				// The pair's own write may have deleted its unfinished post meanwhile: a gone post is nothing to retain.
				$retained = self::mark_erasing( $id, $address ) || $retained;
				continue;
			}

			try {
				if ( ! self::mark_erasing( $id, $address ) ) {
					continue;
				}

				if ( wp_delete_post( $id, true ) ) {
					$removed = true;
				} else {
					$retained = true;
				}
			} finally {
				WPCPM_Lock::release( $name, $token );
			}
		}

		// A mark added while `store()` deleted its own unfinished post is a row on no post, which no query reaches
		// again (`snapshots_of()` joins the posts). Once nothing is retained no snapshot needs the mark for a retry, so
		// every row of it is deleted, whatever post it is on.
		if ( ! $retained && '' !== $address ) {
			delete_metadata( 'post', 0, self::META_ERASING, wp_slash( $address ), true );
		}

		return array(
			'items_removed'  => $removed,
			'items_retained' => $retained,
			'messages'       => $retained ? array( __( 'A snapshot could not be deleted just now. Run the erasure again.', 'wpcredits-program-manager' ) ) : array(),
			'done'           => true,
		);
	}

	/**
	 * The capability the routes answer: the roles class's constant once it reaches this branch, else the private copy.
	 *
	 * @return string
	 */
	private static function capability(): string {
		return defined( 'WPCPM_Roles::CAP_SNAPSHOTS' ) ? (string) constant( 'WPCPM_Roles::CAP_SNAPSHOTS' ) : self::CAP;
	}

	/**
	 * The graduates the record holds: the live enrollments at Graduated, in one query with their meta primed, one row a
	 * username, from the enrollment with the latest graduation date, then the higher post ID. A row stands where its
	 * username first appeared.
	 *
	 * @return array[] Each `username`, `month` (Y-m, '' when the date is missing or no day) and `track`.
	 */
	private static function graduates_from_record(): array {
		$ids = get_posts(
			array(
				'post_type'        => WPCPM_Enrollments::POST_TYPE,
				'post_status'      => WPCPM_Enrollments::READ_STATUSES,
				'meta_key'         => WPCPM_Enrollments::META_STATE,
				'meta_value'       => WPCPM_Enrollment_States::GRADUATED,
				'fields'           => 'ids',
				'numberposts'      => -1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
			)
		);
		$ids = array_map( 'intval', (array) $ids );

		if ( array() === $ids ) {
			return array();
		}

		_prime_post_caches( $ids, false, true );
		sort( $ids );

		$chosen = array();

		foreach ( $ids as $post_id ) {
			$record = WPCPM_Enrollments::get( $post_id );

			// The database compares a meta value without regard to letter case; a state is compared exactly.
			if ( null === $record || $record['removed'] || WPCPM_Enrollment_States::GRADUATED !== $record['state'] ) {
				continue;
			}

			$username = WPCPM_Mentors_Sync::typed_username( $record['username'] );

			if ( '' === $username ) {
				continue;
			}

			$date = is_array( $record['graduation'] ) && isset( $record['graduation']['date'] ) && self::is_day( $record['graduation']['date'] ) ? $record['graduation']['date'] : '';

			// Ascending by ID, so a tie on the date goes to the later post, and a dated one beats one with no date.
			if ( ! isset( $chosen[ $username ] ) || $date >= $chosen[ $username ]['date'] ) {
				$chosen[ $username ] = array(
					'date'  => $date,
					'track' => is_string( $record['track'] ) ? $record['track'] : '',
				);
			}
		}

		$rows = array();

		foreach ( $chosen as $username => $found ) {
			$rows[] = array(
				'username' => (string) $username,
				'month'    => '' === $found['date'] ? '' : substr( $found['date'], 0, 7 ),
				'track'    => $found['track'],
			);
		}

		return $rows;
	}

	/**
	 * Check a body and build the row to store.
	 *
	 * @param array $body The decoded JSON body.
	 * @return array|WP_REST_Response The ten fields in order, or the refusal.
	 */
	private static function row_of( array $body ) {
		foreach ( array_keys( $body ) as $key ) {
			if ( ! in_array( (string) $key, self::FIELDS, true ) ) {
				/* translators: %s: the name of a field of the request. */
				return self::refusal( 'wpcpm_snapshot_field', sprintf( __( 'The snapshot has a field this site does not keep: %s.', 'wpcredits-program-manager' ), self::plain( (string) $key ) ), 400 );
			}
		}

		$typed = $body['WP Username'] ?? '';

		// Only a string is asked of `typed_username()`; the username it gives may be 60 characters at most (WordPress's `user_login` is no longer).
		$username = is_string( $typed ) ? WPCPM_Mentors_Sync::typed_username( $typed ) : '';

		if ( '' === $username || 60 < strlen( $username ) ) {
			return self::refusal( 'wpcpm_snapshot_username', __( 'The snapshot needs a WordPress.org username.', 'wpcredits-program-manager' ), 400 );
		}

		$date = $body['Snapshot Date'] ?? null;

		if ( ! self::is_day( $date ) ) {
			return self::date_refusal();
		}

		$grad_date = $body['Grad Date'] ?? null;

		if ( null !== $grad_date && '' !== $grad_date && ! self::is_day( $grad_date ) ) {
			return self::date_refusal();
		}

		$source = $body['Grad Date Source'] ?? null;

		if ( null !== $source && '' !== $source && ( ! is_string( $source ) || ! in_array( $source, self::SOURCES, true ) ) ) {
			return self::value_refusal( 'Grad Date Source' );
		}

		$track = $body['Track'] ?? null;

		if ( null !== $track && '' !== $track && ( ! is_string( $track ) || 1 !== preg_match( '/^[a-z0-9-]{1,40}\z/', $track ) ) ) {
			return self::value_refusal( 'Track' );
		}

		$row = array();

		foreach ( self::FIELDS as $field ) {
			$row[ $field ] = $body[ $field ] ?? null;
		}

		foreach ( self::COUNTS as $field ) {
			if ( null !== $row[ $field ] && ( ! is_int( $row[ $field ] ) || $row[ $field ] < 0 ) ) {
				return self::refusal( 'wpcpm_snapshot_number', __( 'A count must be a whole number of 0 or more.', 'wpcredits-program-manager' ), 400 );
			}
		}

		$row['WP Username'] = $username;
		$row['Snapshot']    = $username . ' ' . substr( $date, 0, 7 );

		return $row;
	}

	/**
	 * Write a pair's first post: the row, then the pair last, so a post with no pair is read by nobody.
	 *
	 * @param array  $row  The row.
	 * @param string $pair The pair.
	 * @return WP_REST_Response 201 `stored`, or the write refused.
	 */
	private static function store( array $row, string $pair ): WP_REST_Response {
		$post_id = wp_insert_post(
			array(
				'post_type'    => self::POST_TYPE,
				'post_status'  => 'private',
				'post_title'   => $row['Snapshot'],
				'post_author'  => 0,
				// Written at insertion so privacy tools still reach a post stopped before its meta writes.
				'post_excerpt' => $pair,
			),
			true
		);

		if ( is_wp_error( $post_id ) || (int) $post_id < 1 ) {
			return self::write_refused();
		}

		if ( ! add_post_meta( (int) $post_id, self::META_ROW, wp_slash( $row ), true ) ) {
			wp_delete_post( (int) $post_id, true );

			return self::write_refused();
		}

		if ( ! add_post_meta( (int) $post_id, self::META_PAIR, wp_slash( $pair ), true ) ) {
			wp_delete_post( (int) $post_id, true );

			return self::write_refused();
		}

		return new WP_REST_Response( array( 'stored' => true ), 201 );
	}

	/**
	 * Replace the row of a pair's post.
	 *
	 * @param int   $post_id The post.
	 * @param array $row     The new row.
	 * @return WP_REST_Response 200 `replaced`, or the write refused.
	 */
	private static function replace( int $post_id, array $row ): WP_REST_Response {
		// Core answers false for a value already held as well as for a refused write.
		if ( ! update_post_meta( $post_id, self::META_ROW, wp_slash( $row ) ) && get_post_meta( $post_id, self::META_ROW, true ) !== $row ) {
			return self::write_refused();
		}

		return new WP_REST_Response( array( 'replaced' => true ), 200 );
	}

	/**
	 * The post a pair is kept in. The database compares a meta value without regard to letter case, so the pair is
	 * compared exactly in PHP.
	 *
	 * @param string $pair The pair.
	 * @return int The post ID, 0 for none.
	 */
	private static function find_pair( string $pair ): int {
		$ids = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => array( 'private' ),
				'meta_key'         => self::META_PAIR,
				'meta_value'       => $pair,
				'fields'           => 'ids',
				'numberposts'      => -1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
			)
		);

		foreach ( (array) $ids as $id ) {
			if ( in_array( $pair, get_post_meta( (int) $id, self::META_PAIR, false ), true ) ) {
				return (int) $id;
			}
		}

		return 0;
	}

	/**
	 * The WordPress.org usernames of the enrollments an address holds: its account's, and those held by the address
	 * alone, removed ones too (their snapshots outlive them). Nothing for an address that is none, and no username of
	 * another person's enrollment: one stored at the address but held by another live account is that account's.
	 *
	 * @param mixed $email The address.
	 * @return string[] Each username once, as `WPCPM_Mentors_Sync::typed_username()` takes it; none left blank.
	 */
	private static function usernames( $email ): array {
		$email = is_string( $email ) ? strtolower( trim( $email ) ) : '';

		if ( '' === $email || ! is_email( $email ) ) {
			return array();
		}

		$ids   = array();
		$asked = 0;
		$user  = get_user_by( 'email', $email );

		// The database matches an address without regard to accents; only an account whose own address is this one counts.
		if ( $user && ! empty( $user->ID ) && strtolower( trim( (string) $user->user_email ) ) === $email ) {
			$asked = (int) $user->ID;
			$ids   = array_map(
				'intval',
				(array) get_posts(
					array(
						'post_type'        => WPCPM_Enrollments::POST_TYPE,
						'post_status'      => WPCPM_Enrollments::ALL_STATUSES,
						'author'           => $asked,
						'fields'           => 'ids',
						'numberposts'      => -1,
						'orderby'          => 'ID',
						'order'            => 'ASC',
						'suppress_filters' => true,
					)
				)
			);
		}

		$held = get_posts(
			array(
				'post_type'        => WPCPM_Enrollments::POST_TYPE,
				'post_status'      => WPCPM_Enrollments::ALL_STATUSES,
				'meta_key'         => WPCPM_Enrollments::META_EMAIL,
				'meta_value'       => $email,
				'fields'           => 'ids',
				'numberposts'      => -1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
			)
		);

		_prime_post_caches( array_map( 'intval', (array) $held ), false, true );

		$accounts = array();

		foreach ( (array) $held as $id ) {
			if ( strtolower( trim( (string) get_post_meta( (int) $id, WPCPM_Enrollments::META_EMAIL, true ) ) ) !== $email ) {
				continue;
			}

			$post   = get_post( (int) $id );
			$author = $post ? (int) $post->post_author : 0;

			// As `WPCPM_People_Privacy::records()` decides it: held by nobody, by the asked account, or by an account that is gone.
			if ( $author > 0 && $author !== $asked && ! isset( $accounts[ $author ] ) ) {
				$accounts[ $author ] = is_object( get_userdata( $author ) );
			}

			if ( 0 === $author || $author === $asked || ! $accounts[ $author ] ) {
				$ids[] = (int) $id;
			}
		}

		$ids = array_values( array_unique( $ids ) );

		if ( array() === $ids ) {
			return array();
		}

		_prime_post_caches( $ids, false, true );

		$usernames = array();

		foreach ( $ids as $id ) {
			$record = WPCPM_Enrollments::get( $id );

			if ( null === $record ) {
				continue;
			}

			$username = WPCPM_Mentors_Sync::typed_username( $record['username'] );

			if ( '' !== $username ) {
				$usernames[ $username ] = true;
			}
		}

		return array_map( 'strval', array_keys( $usernames ) );
	}

	/**
	 * Keep the privacy address on a snapshot until it is deleted, so a retry still finds it after another eraser
	 * clears the enrollment's username.
	 *
	 * **A row added to a post that is gone is taken away again.** `store()` deletes its own unfinished post when a
	 * write is refused, and does it under the pair's lock, which a busy erasure does not hold: a mark added after that
	 * delete is a row on no post that keeps the address and that no query reaches again. So once the row is in, the
	 * post is read past this request's copy, and when it is gone the address is deleted from it.
	 *
	 * A mark the database refuses changes nothing else: the post keeps its username and bar, which find it again, and
	 * the people eraser stops before it blanks the usernames while a snapshot is retained. A read past the cache that
	 * the database could not answer (`$wpdb->last_error`) counts as a post that is still there.
	 *
	 * @param int    $post_id The snapshot post ID.
	 * @param string $address Lowercased email address.
	 * @return bool Whether the post is still there to erase.
	 */
	private static function mark_erasing( int $post_id, string $address ): bool {
		if ( '' === $address || in_array( $address, get_post_meta( $post_id, self::META_ERASING, false ), true ) ) {
			return true;
		}

		if ( false === add_post_meta( $post_id, self::META_ERASING, wp_slash( $address ) ) ) {
			return true;
		}

		wp_cache_delete( $post_id, 'posts' );

		if ( get_post( $post_id ) instanceof WP_Post ) {
			return true;
		}

		// A read the database could not answer is no proof the post is gone: it is still there to erase, and the
		// mark stays for the retry.
		global $wpdb;

		if ( isset( $wpdb->last_error ) && '' !== (string) $wpdb->last_error ) {
			return true;
		}

		delete_post_meta( $post_id, self::META_ERASING, wp_slash( $address ) );

		return false;
	}

	/**
	 * The snapshots of a person: those carrying their durable retry address, plus any whose insertion marker or
	 * committed pair starts with one of their usernames and a bar, compared exactly in PHP.
	 *
	 * @param string[] $usernames Usernames.
	 * @param mixed    $email     The privacy request address.
	 * @return int[] Post IDs, ascending, each once.
	 */
	private static function snapshots_of( array $usernames, $email ): array {
		$email = is_string( $email ) ? strtolower( trim( $email ) ) : '';

		if ( '' === $email || ! is_email( $email ) ) {
			return array();
		}

		$found  = array();
		$marked = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => self::ALL_STATUSES,
				'meta_key'         => self::META_ERASING,
				'meta_value'       => $email,
				'fields'           => 'ids',
				'numberposts'      => -1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
			)
		);
		$marked = array_map( 'intval', (array) $marked );

		if ( array() !== $marked ) {
			_prime_post_caches( $marked, false, true );

			foreach ( $marked as $id ) {
				if ( in_array( $email, get_post_meta( $id, self::META_ERASING, false ), true ) ) {
					$found[ $id ] = true;
				}
			}
		}

		if ( array() !== $usernames ) {
			$all = get_posts(
				array(
					'post_type'        => self::POST_TYPE,
					'post_status'      => self::ALL_STATUSES,
					'fields'           => 'ids',
					'numberposts'      => -1,
					'orderby'          => 'ID',
					'order'            => 'ASC',
					'suppress_filters' => true,
				)
			);
			$all = array_map( 'intval', (array) $all );

			if ( array() !== $all ) {
				_prime_post_caches( $all, false, true );
			}

			$prefixes = array();

			foreach ( $usernames as $username ) {
				$prefixes[] = $username . '|';
			}

			foreach ( $all as $id ) {
				if ( isset( $found[ $id ] ) ) {
					continue;
				}

				$post    = get_post( $id );
				$excerpt = $post instanceof WP_Post ? (string) $post->post_excerpt : '';

				foreach ( $prefixes as $prefix ) {
					if ( 0 === strpos( $excerpt, $prefix ) ) {
						$found[ $id ] = true;
						continue 2;
					}
				}

				foreach ( get_post_meta( $id, self::META_PAIR, false ) as $pair ) {
					if ( ! is_string( $pair ) ) {
						continue;
					}

					foreach ( $prefixes as $prefix ) {
						if ( 0 === strpos( $pair, $prefix ) ) {
							$found[ $id ] = true;
							continue 3;
						}
					}
				}
			}
		}

		$ids = array_keys( $found );

		sort( $ids );

		return $ids;
	}

	/**
	 * Whether a value is a day written Y-m-d that reads back to itself.
	 *
	 * @param mixed $value A value.
	 * @return bool
	 */
	private static function is_day( $value ): bool {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}\z/', $value ) ) {
			return false;
		}

		$day = DateTime::createFromFormat( '!Y-m-d', $value, new DateTimeZone( 'UTC' ) );

		return false !== $day && $day->format( 'Y-m-d' ) === $value;
	}

	/**
	 * A field of a stored row as text, '' when it holds none.
	 *
	 * @param array  $row   A row.
	 * @param string $field A field's name.
	 * @return string
	 */
	private static function text_of( array $row, string $field ): string {
		return isset( $row[ $field ] ) && is_scalar( $row[ $field ] ) ? (string) $row[ $field ] : '';
	}

	/**
	 * A key as plain text no longer than a line, for a sentence that names it.
	 *
	 * @param string $text A key.
	 * @return string
	 */
	private static function plain( string $text ): string {
		$text = sanitize_text_field( $text );

		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 60, 'UTF-8' ) : substr( $text, 0, 60 );
	}

	/**
	 * A refusal.
	 *
	 * @param string $code    The code.
	 * @param string $message The sentence.
	 * @param int    $status  The HTTP status.
	 * @return WP_REST_Response
	 */
	private static function refusal( string $code, string $message, int $status ): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'code'    => $code,
				'message' => $message,
			),
			$status
		);
	}

	/**
	 * The refusal of a date that is no day.
	 *
	 * @return WP_REST_Response
	 */
	private static function date_refusal(): WP_REST_Response {
		return self::refusal( 'wpcpm_snapshot_date', __( "Give the snapshot's date as YYYY-MM-DD.", 'wpcredits-program-manager' ), 400 );
	}

	/**
	 * The refusal of a value a field does not take.
	 *
	 * @param string $field The field's name.
	 * @return WP_REST_Response
	 */
	private static function value_refusal( string $field ): WP_REST_Response {
		/* translators: %s: the name of a field of the request. */
		return self::refusal( 'wpcpm_snapshot_field', sprintf( __( 'The snapshot has a field this site does not keep: %s.', 'wpcredits-program-manager' ), $field ), 400 );
	}

	/**
	 * The refusal of a write the database did not take.
	 *
	 * @return WP_REST_Response
	 */
	private static function write_refused(): WP_REST_Response {
		return self::refusal( 'wpcpm_snapshot_write', __( 'The snapshot could not be written. Try again in a while.', 'wpcredits-program-manager' ), 500 );
	}
}
