<?php
/**
 * The site's record of a mentor (Students and mentors off Airtable, release 1).
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One private post of the type `wpcpm_mentor_rec` per mentor, never two per account.
 *
 * **Keyed by the mentor key.** A mentor from Airtable keeps its Mentors record ID as its key; a mentor
 * activated on the site after the switch gets a site key (`WPCPM_People_Keys::is_mentor_key()` takes both).
 * The key is the post's title and nothing else: no name is ever a title.
 *
 * **The account is the post's author** (`post_author`, 0 for a mentor with no account yet). One account holds
 * one record: a second record for an account that holds one under another key is refused. A removed record
 * no longer counts, so an account whose record was removed may hold a new one.
 *
 * **The fill writes by hash.** `fill()` keeps the fill's hash of the row (`META_SOURCE`, with the time it was
 * written) and, given the same hash again, writes nothing at all. It takes no lock and writes no history row:
 * its caller, `WPCPM_People_Fill::apply()`, writes the `mentor_rec_changed` row through the audit.
 *
 * **Removal is a status, never a delete.** `remove()` moves a record to `WPCPM_People_Keys::STATUS_REMOVED`,
 * which `WPCPM_Enrollments` registers; this class writes the status and never registers it. A removed record
 * is in no reader's answer, and a later fill of its key writes nothing and brings nothing back. Only
 * `delete_all()`, for uninstall, deletes.
 *
 * **Every query names its statuses**: `READ_STATUSES` for the readers, `ALL_STATUSES` for the lookups that
 * take a removed record and for `delete_all()`. Never `any`, which leaves out a status registered with
 * `exclude_from_search` true.
 *
 * **No key is minted here.** `fill()` takes the key it is given; the writers of release 2 that make a record
 * on the site mint one with `WPCPM_People_Keys::mint_mentor()`, which throws an `Exception` when the system
 * has no source of randomness, and they handle it there.
 *
 * Private everywhere: no public URL, no admin list, no REST route. No email, no Airtable request, no option.
 */
final class WPCPM_Mentor_Records {

	/** One post per mentor. */
	const POST_TYPE = 'wpcpm_mentor_rec';

	/** A mentor who mentors. */
	const ACTIVE = 'active';

	/** A mentor who does not, for now. */
	const INACTIVE = 'inactive';

	/** Post meta: the mentor key. */
	const META_KEY = '_wpcpm_mrec_key';

	/** Post meta: `ACTIVE` or `INACTIVE`. */
	const META_STATE = '_wpcpm_mrec_state';

	/** Post meta: the mentor's full name. */
	const META_NAME = '_wpcpm_mrec_name';

	/** Post meta: the address, trimmed and lowercased. */
	const META_EMAIL = '_wpcpm_mrec_email';

	/** Post meta: the WordPress.org profile. */
	const META_PROFILE = '_wpcpm_mrec_profile';

	/** Post meta: one country, its name where the fill resolved the link, else its Countries record ID. */
	const META_COUNTRY = '_wpcpm_mrec_country';

	/** Post meta: the languages, by name. */
	const META_LANGUAGES = '_wpcpm_mrec_languages';

	/** Post meta: the contribution areas, by name. */
	const META_EXPERTISE = '_wpcpm_mrec_expertise';

	/** Post meta: the sponsorship, as the fill gives it. */
	const META_SPONSORSHIP = '_wpcpm_mrec_sponsorship';

	/** Post meta: the hours available per week. */
	const META_HOURS = '_wpcpm_mrec_hours';

	/** Post meta: the application's answers. */
	const META_ANSWERS = '_wpcpm_mrec_answers';

	/** Post meta: a `wpcpm_ment_app` post ID, 0 for none. */
	const META_APPLICATION = '_wpcpm_mrec_application';

	/** Post meta: the help desk link. */
	const META_HELP_DESK = '_wpcpm_mrec_help_desk';

	/** Post meta: since when the person mentors. */
	const META_SINCE = '_wpcpm_mrec_since';

	/** Post meta: the Mentors record ID it came from, read-only. */
	const META_AIRTABLE = '_wpcpm_mrec_airtable';

	/** Post meta: the fill's hash, `array( 'hash' => string, 'at' => int )`. */
	const META_SOURCE = '_wpcpm_mrec_source';

	/**
	 * Post meta: the record as it stood before a fill began to change it (`array( 'author' => int, 'meta' => rows )`),
	 * kept until that fill's history row and completion stamp are written. Not a field: no reader or export shows it.
	 */
	const META_BEFORE = '_wpcpm_mrec_before';

	/** Every field by name, each under its meta key. */
	const FIELDS = array(
		'key'         => self::META_KEY,
		'state'       => self::META_STATE,
		'name'        => self::META_NAME,
		'email'       => self::META_EMAIL,
		'profile'     => self::META_PROFILE,
		'country'     => self::META_COUNTRY,
		'languages'   => self::META_LANGUAGES,
		'expertise'   => self::META_EXPERTISE,
		'sponsorship' => self::META_SPONSORSHIP,
		'hours'       => self::META_HOURS,
		'answers'     => self::META_ANSWERS,
		'application' => self::META_APPLICATION,
		'help_desk'   => self::META_HELP_DESK,
		'since'       => self::META_SINCE,
		'airtable'    => self::META_AIRTABLE,
		'source'      => self::META_SOURCE,
	);

	/** The statuses a record is read in. */
	const READ_STATUSES = array( 'private' );

	/** Every status a record can have: read, and removed (`WPCPM_People_Keys::STATUS_REMOVED`). */
	const ALL_STATUSES = array( 'private', WPCPM_People_Keys::STATUS_REMOVED );

	/**
	 * Hooks. Called from `wpcpm_bootstrap()`.
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
	}

	/**
	 * Register the post type: invisible everywhere. The only way to read or write a record is this class.
	 */
	public static function register_post_type(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Mentor records', 'wpcredits-program-manager' ),
					'singular_name' => __( 'Mentor record', 'wpcredits-program-manager' ),
				),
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
				// The account is the post's author: deleting the account never deletes the record.
				'delete_with_user'    => false,
				'supports'            => array( 'title' ),
				// A capability pair nobody is granted, so no role reaches a record through a generic post screen.
				'capability_type'     => array( 'wpcpm_mentor_rec', 'wpcpm_mentor_recs' ),
				'map_meta_cap'        => true,
			)
		);
	}

	/**
	 * The record of a key.
	 *
	 * The database compares a meta value without regard to letter case, and two record IDs can differ by case alone,
	 * so every post the query finds is read again and only one whose stored key is the key asked, byte for byte, is
	 * answered, as `WPCPM_Enrollments::find_by_key()` does.
	 *
	 * @param mixed $key          A mentor key, as stored (not trimmed).
	 * @param bool  $with_removed Whether a removed record is found too.
	 * @return int The post ID, 0 for none.
	 */
	public static function find_by_key( $key, $with_removed = false ): int {
		if ( ! WPCPM_People_Keys::is_mentor_key( $key ) ) {
			return 0;
		}

		$ids = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => $with_removed ? self::ALL_STATUSES : self::READ_STATUSES,
				'meta_key'         => self::META_KEY,
				'meta_value'       => $key,
				'fields'           => 'ids',
				'numberposts'      => -1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
			)
		);

		foreach ( (array) $ids as $id ) {
			if ( get_post_meta( (int) $id, self::META_KEY, true ) === $key ) {
				return (int) $id;
			}
		}

		return 0;
	}

	/**
	 * The account's one record.
	 *
	 * @param mixed $user_id An account's ID.
	 * @return int The post ID, 0 for none.
	 */
	public static function for_user( $user_id ): int {
		$user_id = is_numeric( $user_id ) ? (int) $user_id : 0;

		if ( $user_id <= 0 ) {
			return 0;
		}

		$ids = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => self::READ_STATUSES,
				'author'           => $user_id,
				'fields'           => 'ids',
				'numberposts'      => -1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
			)
		);

		// A post whose key was never written is half a record, taken up by the next fill of its key: no reader
		// answers it.
		foreach ( (array) $ids as $id ) {
			if ( '' !== (string) get_post_meta( (int) $id, self::META_KEY, true ) ) {
				return (int) $id;
			}
		}

		return 0;
	}

	/**
	 * A record, removed or not.
	 *
	 * @param mixed $post_id A post ID.
	 * @return array|null Every field by its name, plus `post_id`, `user_id` (the post's author) and `removed`;
	 *                    null for a post that is not a mentor record, or one whose key was never written.
	 */
	public static function get( $post_id ): ?array {
		$post_id = is_numeric( $post_id ) ? (int) $post_id : 0;
		$post    = $post_id > 0 ? get_post( $post_id ) : null;

		if ( ! $post || self::POST_TYPE !== $post->post_type || ! in_array( $post->post_status, self::ALL_STATUSES, true ) ) {
			return null;
		}

		$record = array();

		foreach ( self::FIELDS as $field => $meta_key ) {
			$record[ $field ] = get_post_meta( $post_id, $meta_key, true );
		}

		if ( ! WPCPM_People_Keys::is_mentor_key( $record['key'] ) ) {
			return null;
		}

		$record['application'] = (int) $record['application'];
		$record['post_id']     = $post_id;
		$record['user_id']     = (int) $post->post_author;
		$record['removed']     = WPCPM_People_Keys::STATUS_REMOVED === $post->post_status;

		return $record;
	}

	/**
	 * Every record, removed ones left out, in the order they were made.
	 *
	 * @param string $state `ACTIVE`, `INACTIVE`, or '' for both.
	 * @return array[] Each `key`, `post_id`, `user_id`, `name`, `email`, `state`, `country`, `since`.
	 */
	public static function all( $state = '' ): array {
		$query = array(
			'post_type'        => self::POST_TYPE,
			'post_status'      => self::READ_STATUSES,
			'fields'           => 'ids',
			'numberposts'      => -1,
			'orderby'          => 'ID',
			'order'            => 'ASC',
			'suppress_filters' => true,
		);

		if ( '' !== $state ) {
			if ( ! self::is_state( $state ) ) {
				return array();
			}

			$query['meta_key']   = self::META_STATE;
			$query['meta_value'] = $state;
		}

		$ids = array_map( 'intval', (array) get_posts( $query ) );

		if ( empty( $ids ) ) {
			return array();
		}

		// The ids-only query primes nothing: the posts and their meta are read here in one go (core's
		// `_prime_post_caches()`, which skips a post already cached), so the `get()` of each row asks the database
		// nothing more, as `WPCPM_Enrollments` primes its lookups.
		_prime_post_caches( $ids, false, true );

		$rows = array();

		foreach ( $ids as $id ) {
			$record = self::get( $id );

			if ( null === $record || $record['removed'] ) {
				continue;
			}

			$rows[] = array(
				'key'     => $record['key'],
				'post_id' => $record['post_id'],
				'user_id' => $record['user_id'],
				'name'    => $record['name'],
				'email'   => $record['email'],
				'state'   => $record['state'],
				'country' => $record['country'],
				'since'   => $record['since'],
			);
		}

		return $rows;
	}

	/**
	 * The fill's writer: make or write a record by hash.
	 *
	 * Writes every field it is given (a `source` given is ignored: it is the hash's own), then the hash with the
	 * time. A field omitted is never cleared. With the stored hash equal to `$hash` and the account given the one
	 * the record already names, it writes nothing and answers `written` false; a changed account is written even
	 * under the same hash. A removed record is never written again nor brought back: its key answers its post
	 * and `written` false. The key is written after the fields and the hash last: a post left by a fill cut short or
	 * whose key write was refused (its title is the key, its key meta missing) is answered by no reader and is taken
	 * up again, its leftover rows deleted first, never doubled. Takes no lock (the caller holds the person's), fires no action,
	 * writes no history row. A caller that writes history passes `$complete` false and commits `META_SOURCE`
	 * only after its history row succeeds.
	 *
	 * @param array  $fields  Field names of `FIELDS` with their values, plus `user_id` (the account, 0 for
	 *                        none). `key` is required and must pass `WPCPM_People_Keys::is_mentor_key()` as
	 *                        given; `state`, required for a new record, is `ACTIVE` or `INACTIVE`; `email`
	 *                        is kept trimmed and lowercased.
	 * @param string $hash    The fill's hash of the row.
	 * @param int    $post_id The record's post when the caller knows it, else 0 to find it by key.
	 * @param bool   $complete Whether to write the completion stamp after the fields.
	 * @return array|WP_Error `array( 'post_id' => int, 'written' => bool )`, or why it was refused:
	 *                        `wpcpm_mrec_key`, `wpcpm_mrec_field`, `wpcpm_mrec_state`, `wpcpm_mrec_twice`,
	 *                        `wpcpm_mrec_unknown`, or `wpcpm_mrec_write` when the database refuses a write.
	 */
	public static function fill( array $fields, $hash, $post_id = 0, $complete = true ) {
		$key = isset( $fields['key'] ) ? $fields['key'] : null;

		if ( ! WPCPM_People_Keys::is_mentor_key( $key ) ) {
			return new WP_Error( 'wpcpm_mrec_key', __( 'That is not a mentor key.', 'wpcredits-program-manager' ) );
		}

		foreach ( array_keys( $fields ) as $field ) {
			if ( 'user_id' !== $field && ! isset( self::FIELDS[ $field ] ) ) {
				/* translators: %s: the name of a field. */
				return new WP_Error( 'wpcpm_mrec_field', sprintf( __( 'The mentor record has no field %s.', 'wpcredits-program-manager' ), (string) $field ) );
			}
		}

		$hash    = is_scalar( $hash ) ? (string) $hash : '';
		$post_id = is_numeric( $post_id ) ? (int) $post_id : 0;
		$half    = false;

		if ( $post_id > 0 ) {
			$post = get_post( $post_id );

			$stored_key = $post ? (string) get_post_meta( $post_id, self::META_KEY, true ) : '';

			if ( ! $post || self::POST_TYPE !== $post->post_type || ! in_array( $post->post_status, self::ALL_STATUSES, true ) || ( '' === $stored_key ? $post->post_title !== $key : $stored_key !== $key ) ) {
				return self::unknown();
			}

			$half = '' === $stored_key;
		} else {
			$post_id = self::find_by_key( $key, true );

			if ( 0 === $post_id ) {
				$post_id = self::half_written( $key );
				$half    = 0 !== $post_id;
			}
		}

		$is_new = 0 === $post_id;

		// A post half written is written whole, as a new record is: its state is required.
		if ( array_key_exists( 'state', $fields ) ? ! self::is_state( $fields['state'] ) : ( $is_new || $half ) ) {
			return new WP_Error( 'wpcpm_mrec_state', __( 'A mentor is active or inactive.', 'wpcredits-program-manager' ) );
		}

		if ( ! $is_new && WPCPM_People_Keys::STATUS_REMOVED === get_post_status( $post_id ) ) {
			return array(
				'post_id' => $post_id,
				'written' => false,
			);
		}

		$has_user = array_key_exists( 'user_id', $fields );
		$user_id  = $has_user && is_numeric( $fields['user_id'] ) ? max( 0, (int) $fields['user_id'] ) : 0;

		if ( $user_id > 0 ) {
			$holder = self::for_user( $user_id );

			if ( 0 !== $holder && $holder !== $post_id ) {
				return new WP_Error( 'wpcpm_mrec_twice', __( 'This account already has a mentor record.', 'wpcredits-program-manager' ) );
			}
		}

		$author_changes = ! $is_new && $has_user && (int) get_post( $post_id )->post_author !== $user_id;

		if ( ! $is_new && ! $half && ! $author_changes ) {
			$stored = get_post_meta( $post_id, self::META_SOURCE, true );

			if ( is_array( $stored ) && isset( $stored['hash'] ) && (string) $stored['hash'] === $hash ) {
				return array(
					'post_id' => $post_id,
					'written' => false,
				);
			}
		}

		// Invalidate completion before changing either the account or the fields.
		if ( ! $is_new ) {
			delete_post_meta( $post_id, self::META_SOURCE );

			if ( '' !== get_post_meta( $post_id, self::META_SOURCE, true ) ) {
				return self::write_refused();
			}
		}

		if ( $is_new ) {
			$post_id = wp_insert_post(
				wp_slash(
					array(
						'post_type'   => self::POST_TYPE,
						'post_status' => 'private',
						'post_title'  => $key,
						'post_author' => $user_id,
					)
				),
				true
			);

			if ( is_wp_error( $post_id ) || ! $post_id ) {
				return self::write_refused();
			}

			$post_id = (int) $post_id;
		} elseif ( $author_changes ) {
			$moved = wp_update_post(
				array(
					'ID'          => $post_id,
					'post_author' => $user_id,
				),
				true
			);

			if ( is_wp_error( $moved ) || ! $moved ) {
				return self::write_refused();
			}
		}

		// The rows an earlier attempt left go first, so this fill's fields are the post's whole record.
		if ( $half ) {
			foreach ( self::FIELDS as $meta_key ) {
				delete_post_meta( $post_id, $meta_key );
			}
		}

		// The fields first, then the key, so a post that holds its key was written whole and a post cut short before
		// it is answered by no reader and taken up by the next fill; the hash last, so a write cut short is written
		// again (section 11, item 165, as `WPCPM_Enrollments` writes its key).
		$metas = array();

		foreach ( self::FIELDS as $field => $meta_key ) {
			if ( 'key' === $field || 'source' === $field || ! array_key_exists( $field, $fields ) ) {
				continue;
			}

			$value = $fields[ $field ];

			if ( 'email' === $field && is_string( $value ) ) {
				$value = strtolower( trim( $value ) );
			}

			$metas[ $meta_key ] = $value;
		}

		$metas[ self::META_KEY ] = $key;

		if ( $complete ) {
			$metas[ self::META_SOURCE ] = array(
				'hash' => $hash,
				'at'   => time(),
			);
		}

		foreach ( $metas as $meta_key => $value ) {
			// Slashed because core unslashes post meta on its way in, and a backslash in a name is a character.
			// update_post_meta() answers false for a value it already holds as well as for a refused write.
			if ( false === update_post_meta( $post_id, $meta_key, wp_slash( $value ) ) && self::as_stored( get_post_meta( $post_id, $meta_key, true ) ) !== self::as_stored( $value ) ) {
				return self::write_refused();
			}
		}

		return array(
			'post_id' => $post_id,
			'written' => true,
		);
	}

	/**
	 * Remove a record: its post moves to `WPCPM_People_Keys::STATUS_REMOVED`. Nothing is deleted.
	 *
	 * @param mixed $key A mentor key.
	 * @return true|WP_Error True, also for a record already removed; `wpcpm_mrec_unknown` for a key no record
	 *                       holds, or `wpcpm_mrec_write` when the database refuses the write.
	 */
	public static function remove( $key ) {
		$post_id = self::find_by_key( $key, true );

		if ( 0 === $post_id ) {
			return self::unknown();
		}

		if ( WPCPM_People_Keys::STATUS_REMOVED === get_post_status( $post_id ) ) {
			return true;
		}

		$moved = wp_update_post(
			array(
				'ID'          => $post_id,
				'post_status' => WPCPM_People_Keys::STATUS_REMOVED,
			),
			true
		);

		if ( is_wp_error( $moved ) || ! $moved ) {
			return self::write_refused();
		}

		return true;
	}

	/**
	 * Delete every record at both statuses, with its meta. Uninstall only.
	 *
	 * @return int How many records were deleted.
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
	 * A post a fill of this key left with no key meta, its key write refused: found by its title, which is the
	 * key alone, compared exactly.
	 *
	 * @param string $key A mentor key.
	 * @return int The post ID, 0 for none.
	 */
	private static function half_written( $key ): int {
		$ids = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => self::ALL_STATUSES,
				'title'            => $key,
				'fields'           => 'ids',
				'numberposts'      => -1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
			)
		);

		// The database finds a title without regard to letter case, and a key is case-sensitive: only a post whose title
		// is this key exactly is taken up.
		foreach ( (array) $ids as $id ) {
			$post = get_post( (int) $id );

			if ( $post && $post->post_title === $key && '' === (string) get_post_meta( (int) $id, self::META_KEY, true ) ) {
				return (int) $id;
			}
		}

		return 0;
	}

	/**
	 * Whether a value is one of the two states.
	 *
	 * @param mixed $state Candidate.
	 * @return bool
	 */
	private static function is_state( $state ): bool {
		return self::ACTIVE === $state || self::INACTIVE === $state;
	}

	/**
	 * A value as post meta gives it back: every scalar a string, false and null empty, arrays the same way inside.
	 *
	 * @param mixed $value A value written or read.
	 * @return mixed
	 */
	private static function as_stored( $value ) {
		if ( is_array( $value ) ) {
			return array_map( array( __CLASS__, 'as_stored' ), $value );
		}

		if ( is_bool( $value ) ) {
			return $value ? '1' : '';
		}

		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * The refusal for a record not found.
	 *
	 * @return WP_Error
	 */
	private static function unknown(): WP_Error {
		return new WP_Error( 'wpcpm_mrec_unknown', __( 'The mentor record was not found.', 'wpcredits-program-manager' ) );
	}

	/**
	 * The refusal for a write the database did not take.
	 *
	 * @return WP_Error
	 */
	private static function write_refused(): WP_Error {
		return new WP_Error( 'wpcpm_mrec_write', __( 'The mentor record could not be written. Try again in a while.', 'wpcredits-program-manager' ) );
	}
}
