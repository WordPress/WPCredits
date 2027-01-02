<?php
/**
 * The site's record of a mentor (Students and mentors off Airtable, release 1).
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Loaded here as well as by the plugin, since many suites load this class with a handful of others.
require_once dirname( __DIR__ ) . '/class-wpcpm-read-once.php';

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
 * written) and, given the same hash again, writes nothing at all. It takes the account's guard and writes no history row:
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
 * **The site's writers** (`insert()`, `patch()`, `set_state()`, `erase()`, `release_account()`) each take the mentor's
 * own lock (`with_lock()`, `LOCK_PREFIX` and the key), read the record again under it, write only what changes, write one
 * `mentor_rec_changed` history row while the lock is held, and fire `wpcpm_mentor_rec_changed` once after it is
 * let go. A change the history cannot hold did not happen: when the log refuses the row, what was written is put
 * back and nothing is fired, but for a field the database would not put back, which the refusal carries as its data
 * and the action announces, as `WPCPM_Enrollments` announces a partial write. A history row names the fields that changed and never holds a personal value.
 *
 * **No key is minted here.** `fill()` and `insert()` take the key they are given; the callers that make a record
 * on the site mint one with `WPCPM_People_Keys::mint_mentor()`, which throws an `Exception` when the system
 * has no source of randomness, and they handle it there.
 *
 * Private everywhere: no public URL, no admin list, no REST route. No email, no Airtable request, no option but
 * the lock's own row.
 */
final class WPCPM_Mentor_Records {

	/**
	 * The ownership guard shared by deletion and writers of a positive author.
	 *
	 * @param int $user_id The account.
	 * @return string
	 */
	public static function account_guard_name( $user_id ): string {
		return 'wpcpm_account_delete_' . (int) $user_id;
	}

	/**
	 * Write under the account's guard, checking its existence past the request's cached user row.
	 *
	 * @param int      $user_id      The account, or zero for no account.
	 * @param callable $work         The writer, including any put-back. With $allow_missing, receives the safe rollback author.
	 * @param bool     $allow_missing Allow moving off a missing account, using zero as the rollback author.
	 * @return mixed The writer's answer or its existing refusal.
	 */
	public static function with_account_guard( $user_id, callable $work, $allow_missing = false ) {
		if ( $user_id <= 0 ) {
			return $allow_missing ? $work( 0 ) : $work();
		}

		$name  = self::account_guard_name( $user_id );
		$token = WPCPM_Lock::take( $name, self::LOCK_TTL );

		if ( '' === $token ) {
			return self::locked();
		}

		try {
			if ( function_exists( 'wp_cache_delete' ) ) {
				wp_cache_delete( $user_id, 'users' );
			}

			if ( ! get_userdata( $user_id ) ) {
				return $allow_missing ? $work( 0 ) : self::write_refused();
			}

			return $allow_missing ? $work( (int) $user_id ) : $work();
		} finally {
			WPCPM_Lock::release( $name, $token );
		}
	}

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

	/**
	 * Post meta: the hours the mentor said they gave, one entry a month (1.123.164): `'2026-12' => array( 'hours' =>
	 * float, 'areas' => the contribution areas by name, 'at' => when it was saved )`. Only the mentor's own save writes
	 * it (`WPCPM_Mentor_Hours`); never the hours available per week, which are `META_HOURS`.
	 */
	const META_GIVEN = '_wpcpm_mrec_given';

	/**
	 * Post meta: how many students the mentor can take at a time, as they said it: a whole number, where 0 is none for
	 * now, or '' while they have not said (`WPCPM_Mentor_Places`). For planning alone: no one is given or refused a
	 * student by it.
	 */
	const META_PLACES = '_wpcpm_mrec_places';

	/** Post meta: the Mentors record ID it came from, read-only. */
	const META_AIRTABLE = '_wpcpm_mrec_airtable';

	/** Post meta: the fill's hash, `array( 'hash' => string, 'at' => int )`. */
	const META_SOURCE = '_wpcpm_mrec_source';

	/**
	 * Post meta: the record as it stood before a fill began to change it (`array( 'author' => int, 'meta' => rows )`),
	 * kept until that fill's history row and completion stamp are written. Not a field: no reader or export shows it.
	 * It holds the record's personal values, so the erase deletes it under the mentor's lock (`erase()`).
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
		'given'       => self::META_GIVEN,
		'places'      => self::META_PLACES,
		'airtable'    => self::META_AIRTABLE,
		'source'      => self::META_SOURCE,
	);

	/** The mentor's lock: this prefix and the mentor key (`WPCPM_Lock`), the name the fill locks by too. */
	const LOCK_PREFIX = 'wpcpm_mrec_';

	/** How long the mentor's lock is held at most, in seconds. */
	private const LOCK_TTL = 30;

	/** The fields whose history keeps the value before and after; every other field keeps only that it changed. */
	private const HISTORY_FROM_TO = array( 'state', 'hours', 'application', 'since', 'places' );

	/** The fields a patch may not write: the key and the Airtable ID are fixed, the state moves by `set_state()`. */
	private const NOT_PATCHED = array( 'key', 'state', 'airtable', 'source' );

	/** The fields `erase()` blanks, each to its empty value. */
	private const ERASED = array(
		'name'        => 'Erased',
		'email'       => '',
		'profile'     => '',
		'sponsorship' => array(),
		'answers'     => array(),
		'help_desk'   => '',
		// '', as a record with no answers reads: one erased before the hours were kept has no row of them, and is erased.
		'given'       => '',
		'places'      => '',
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

		// Asked for each student of a list: answered once while no post or field is written (1.123.186).
		return WPCPM_Read_Once::posts(
			( $with_removed ? 'any mentor ' : 'mentor ' ) . $key,
			static function () use ( $key, $with_removed ) {
				return self::looked_up( $key, $with_removed );
			}
		);
	}

	/**
	 * `find_by_key()`'s answer, asked of the posts.
	 *
	 * @param string $key          A mentor key.
	 * @param bool   $with_removed Whether a removed record is found too.
	 * @return int The post ID, 0 for none.
	 */
	private static function looked_up( $key, $with_removed ): int {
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
	 * @param bool  $fresh   Whether the lookup and each post it finds are read from the database itself, past this
	 *                       request's copies, for a long run that asks about somebody another request may have changed
	 *                       since.
	 * @return int The post ID, 0 for none.
	 */
	public static function for_user( $user_id, $fresh = false ): int {
		$user_id = is_numeric( $user_id ) ? (int) $user_id : 0;

		if ( $user_id <= 0 ) {
			return 0;
		}

		$query = array(
			'post_type'        => self::POST_TYPE,
			'post_status'      => self::READ_STATUSES,
			'author'           => $user_id,
			'fields'           => 'ids',
			'numberposts'      => -1,
			'orderby'          => 'ID',
			'order'            => 'ASC',
			'suppress_filters' => true,
		);

		if ( $fresh ) {
			$query['cache_results'] = false;

			WPCPM_Read_Once::forget_posts();

			$ids = get_posts( $query );

			foreach ( (array) $ids as $id ) {
				wp_cache_delete( (int) $id, 'posts' );
				wp_cache_delete( (int) $id, 'post_meta' );
			}

			return self::first_whole( (array) $ids );
		}

		// A mentor's page asks who the mentor is for each student: answered once while no post or field is written (1.123.186).
		return WPCPM_Read_Once::posts(
			'mentor of account ' . $user_id,
			static function () use ( $query ) {
				return self::first_whole( (array) get_posts( $query ) );
			}
		);
	}

	/**
	 * The first post of a list that holds its key. A post whose key was never written is half a record, taken up by the next
	 * fill of its key: no reader answers it.
	 *
	 * @param array $ids Post IDs.
	 * @return int The post ID, 0 for none.
	 */
	private static function first_whole( array $ids ): int {
		foreach ( $ids as $id ) {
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

		// Every field in one call, each row as it is stored, so an array is still to be taken apart (1.123.186).
		$stored = get_post_meta( $post_id );

		foreach ( self::FIELDS as $field => $meta_key ) {
			$record[ $field ] = is_array( $stored ) && isset( $stored[ $meta_key ][0] ) ? maybe_unserialize( $stored[ $meta_key ][0] ) : '';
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
	 * and `written` false, as a record being erased does (`WPCPM_People_Privacy::erasing()`), which no writer but
	 * the erase writes until its erasure finishes, and as an erased one does (`reads_erased()`). The key is written after the fields and the hash last: a post left by a fill cut short or
	 * whose key write was refused (its title is the key, its key meta missing) is answered by no reader and is taken
	 * up again, its leftover rows deleted first, never doubled. Takes the account's ownership guard, fires no action,
	 * writes no history row. A caller that writes history passes `$complete` false and commits `META_SOURCE`
	 * only after its history row succeeds. Under the guard, once every check has passed, the copy a caller gives as
	 * `$keep` is written first and the completion stamp taken off next, before the account or a field changes.
	 *
	 * @param array      $fields   Field names of `FIELDS` with their values, plus `user_id` (the account, 0 for
	 *                              none). `key` is required and must pass `WPCPM_People_Keys::is_mentor_key()` as
	 *                              given; `state`, required for a new record, is `ACTIVE` or `INACTIVE`; `email`
	 *                              is kept trimmed and lowercased.
	 * @param string     $hash     The fill's hash of the row.
	 * @param int        $post_id  The record's post when the caller knows it, else 0 to find it by key.
	 * @param bool       $complete Whether to write the completion stamp after the fields.
	 * @param array|null $keep     The record as it stands (`array( 'author' => int, 'meta' => rows )`), kept under
	 *                              `META_BEFORE` before the first write of an existing record; null to keep none.
	 * @return array|WP_Error `array( 'post_id' => int, 'written' => bool )`, or why it was refused:
	 *                        `wpcpm_mrec_key`, `wpcpm_mrec_field`, `wpcpm_mrec_state`, `wpcpm_mrec_twice`,
	 *                        `wpcpm_mrec_unknown`, or `wpcpm_mrec_write` when the database refuses a write.
	 */
	public static function fill( array $fields, $hash, $post_id = 0, $complete = true, $keep = null ) {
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

		// A removed record is never written again; a record being erased is its erasure's alone until the erasure
		// finishes, and an erasure made on the site holds, as the enrollments' fill keeps it: the base's row that still
		// holds the person writes nothing back. None is written, and the copy a caller gives is kept for none.
		if ( ! $is_new && ( WPCPM_People_Keys::STATUS_REMOVED === get_post_status( $post_id ) || null !== self::erasing_refusal( $post_id ) || self::reads_erased( $post_id ) ) ) {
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

		return self::with_account_guard(
			$user_id,
			static function () use ( $is_new, $post_id, $key, $user_id, $author_changes, $half, $fields, $hash, $complete, $keep ) {
				// The record as it stood, kept before anything changes, so a fill cut short is compared and put back by it.
				if ( ! $is_new && null !== $keep && false === update_post_meta( $post_id, self::META_BEFORE, wp_slash( $keep ) ) && get_post_meta( $post_id, self::META_BEFORE, true ) !== $keep ) {
					return self::write_refused();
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
	 * The name of the lock for a stored mentor key.
	 *
	 * @param string $key A mentor key.
	 * @return string
	 */
	public static function lock_name( $key ): string {
		return self::LOCK_PREFIX . $key;
	}

	/**
	 * Run work under the mentor's lock, held `LOCK_TTL` seconds at most.
	 *
	 * The lock is let go after the work, in a `finally`, so an exception the work throws lets it go too and then goes
	 * on to the caller. `WPCPM_Lock` is not re-entrant: no writer of this class may be called from inside `$work`,
	 * since each takes the same lock itself and would be refused. `release_account_locked()` is the exception:
	 * its caller already holds this lock and announces the returned change after letting it go.
	 *
	 * @param mixed    $key  A mentor key, as stored (not trimmed).
	 * @param callable $work Called with no arguments.
	 * @return mixed What `$work` returns; `wpcpm_mrec_key` for a key `WPCPM_People_Keys::is_mentor_key()` refuses,
	 *               before any lock; `wpcpm_mrec_locked` while somebody else holds the lock.
	 */
	public static function with_lock( $key, callable $work ) {
		if ( ! WPCPM_People_Keys::is_mentor_key( $key ) ) {
			return self::not_a_key();
		}

		$name  = self::lock_name( $key );
		$token = WPCPM_Lock::take( $name, self::LOCK_TTL );

		if ( '' === $token ) {
			return self::locked();
		}

		try {
			return $work();
		} finally {
			WPCPM_Lock::release( $name, $token );
		}
	}

	/**
	 * The refusal shared by the mentor lock and the account guard.
	 *
	 * @return WP_Error
	 */
	private static function locked(): WP_Error {
		return new WP_Error( 'wpcpm_mrec_locked', __( 'Somebody else is changing this mentor\'s record. Try again in a minute.', 'wpcredits-program-manager' ) );
	}

	/**
	 * Make a mentor record on the site.
	 *
	 * Checks the actor, the ground and the fields before the lock (a refusal then writes nothing and takes no lock);
	 * under the mentor's lock refuses a key any record holds, a removed one included, or a post half written under it
	 * (`wpcpm_mrec_exists`), and an account that holds a live record (`wpcpm_mrec_twice`). Writes the fields in the
	 * order of `FIELDS`, the key last, so a post cut short is answered by no reader, then one history row, that the
	 * record was made on the site, its data `array( 'made' => $source )`. When a write or the row is refused, every
	 * meta row the post holds is deleted, the key first: the post is left to be taken up by its title, as `fill()`
	 * leaves a half-written one. Once the lock is let go, fires `wpcpm_mentor_rec_changed` with `made`.
	 *
	 * @param array  $fields Field names of `FIELDS` with their values, plus `user_id` (the account, 0 for none). `key`
	 *                       is required and must pass `WPCPM_People_Keys::is_mentor_key()` as given; `state` is
	 *                       required, `ACTIVE` or `INACTIVE`; `email` is kept trimmed and lowercased; a `source`
	 *                       given is ignored (the hash is the fill's own); country, languages and expertise by name.
	 * @param mixed  $actor  Who makes it, 0 for the system.
	 * @param string $ground The audit's ground.
	 * @param string $source What made it, lowercase letters and underscores (`activation`), else `system`.
	 * @return int|WP_Error The post ID, or why not: `wpcpm_move_ground`, `wpcpm_audit_ground`, `wpcpm_mrec_key`,
	 *                      `wpcpm_mrec_state`, `wpcpm_mrec_field`, `wpcpm_mrec_locked`, `wpcpm_mrec_exists`,
	 *                      `wpcpm_mrec_twice`, or `wpcpm_mrec_write`.
	 */
	public static function insert( array $fields, $actor = 0, $ground = 'system', $source = '' ) {
		$refused = self::refuse_actor_ground( $actor, $ground );

		if ( null !== $refused ) {
			return $refused;
		}

		$key = isset( $fields['key'] ) ? $fields['key'] : null;

		if ( ! WPCPM_People_Keys::is_mentor_key( $key ) ) {
			return self::not_a_key();
		}

		if ( ! isset( $fields['state'] ) || ! self::is_state( $fields['state'] ) ) {
			return self::not_a_state();
		}

		foreach ( array_keys( $fields ) as $field ) {
			if ( 'user_id' !== $field && ! isset( self::FIELDS[ $field ] ) ) {
				return self::no_field( $field );
			}
		}

		$user_id = self::account_id( array_key_exists( 'user_id', $fields ) ? $fields['user_id'] : 0 );

		if ( null === $user_id ) {
			return self::no_field( 'user_id' );
		}

		$actor  = (int) $actor;
		$source = is_string( $source ) && 1 === preg_match( '/^[a-z_]+\z/', $source ) ? $source : 'system';

		$post_id = self::with_lock(
			$key,
			static function () use ( $fields, $key, $user_id, $actor, $ground, $source ) {
				return self::with_account_guard(
					$user_id,
					static function () use ( $fields, $key, $user_id, $actor, $ground, $source ) {
						return self::insert_locked( $fields, $key, $user_id, $actor, $ground, $source );
					}
				);
			}
		);

		if ( is_int( $post_id ) ) {
			do_action(
				'wpcpm_mentor_rec_changed',
				$key,
				array(
					'made' => array(
						'from' => false,
						'to'   => true,
					),
				),
				$actor
			);
		}

		return $post_id;
	}

	/**
	 * Change fields of a mentor record other than its key, its state and its Airtable ID.
	 *
	 * Under the mentor's lock it reads the record again and writes only the fields whose value changes, in the order of
	 * `FIELDS`, then one history row, "%s changed." for each field written. When a write or the row is refused, what
	 * was written is put back and the answer is `wpcpm_mrec_write`; a field the database would not put back is its
	 * data (`array( 'changes' => ... )`) and is announced by the action. Once the lock is let go, fires
	 * `wpcpm_mentor_rec_changed` once when anything changed. The account is not a field here: it moves by the fill.
	 *
	 * @param mixed  $post_id A mentor record's post ID.
	 * @param array  $changes Field name => new value.
	 * @param mixed  $actor   Who changes it, 0 for the system.
	 * @param string $ground  The audit's ground.
	 * @param array  $expect  Field name, or `user_id`, => the value the change was made on, compared with the one the
	 *                        record holds under the lock; none for no comparison.
	 * @return array|WP_Error Field => `array( 'from' => as `get()` read it, 'to' => as given )`, `array()` when
	 *                        nothing changed; or why nothing was changed: `wpcpm_move_ground`, `wpcpm_audit_ground`,
	 *                        `wpcpm_mrec_field`, `wpcpm_mrec_changed` (a value of `$expect` the record no longer
	 *                        holds), `wpcpm_mrec_unknown` (an unknown or removed record),
	 *                        `wpcpm_mrec_erased` (erasure begun or done), `wpcpm_mrec_locked`, `wpcpm_mrec_write`.
	 */
	public static function patch( $post_id, array $changes, $actor, $ground, array $expect = array() ) {
		$refused = self::refuse_actor_ground( $actor, $ground );

		if ( null !== $refused ) {
			return $refused;
		}

		foreach ( array_keys( $changes ) as $field ) {
			if ( ! isset( self::FIELDS[ $field ] ) || in_array( $field, self::NOT_PATCHED, true ) ) {
				return self::no_field( $field );
			}
		}

		foreach ( array_keys( $expect ) as $field ) {
			if ( ! isset( self::FIELDS[ $field ] ) && 'user_id' !== $field ) {
				return self::no_field( $field );
			}
		}

		$record = self::get( $post_id );

		if ( null === $record || $record['removed'] ) {
			return self::unknown();
		}

		$actor  = (int) $actor;
		$result = self::with_lock(
			$record['key'],
			static function () use ( $record, $changes, $actor, $ground, $expect ) {
				self::forget( $record['post_id'] );

				$now = self::get( $record['post_id'] );

				if ( null === $now || $now['removed'] ) {
					return self::unknown();
				}

				// A record whose erasure has begun, or that is erased, takes no change.
				$erasing = self::erasing_refusal( $now['post_id'] );

				if ( null !== $erasing ) {
					return $erasing;
				}

				if ( class_exists( 'WPCPM_People_Privacy' ) && WPCPM_People_Privacy::is_erased( $now, true ) ) {
					return self::erased();
				}

				foreach ( $expect as $field => $value ) {
					if ( self::as_stored( $now[ $field ] ) !== self::as_stored( $value ) ) {
						return new WP_Error( 'wpcpm_mrec_changed', __( 'This mentor\'s record was changed in the meantime, so nothing was saved.', 'wpcredits-program-manager' ) );
					}
				}

				$diff = array();

				foreach ( array_keys( self::FIELDS ) as $field ) {
					if ( ! array_key_exists( $field, $changes ) ) {
						continue;
					}

					$to = $changes[ $field ];

					if ( 'email' === $field && is_string( $to ) ) {
						$to = strtolower( trim( $to ) );
					}

					if ( self::as_stored( $now[ $field ] ) !== self::as_stored( $to ) ) {
						$diff[ $field ] = array(
							'from' => $now[ $field ],
							'to'   => $to,
						);
					}
				}

				return self::write_changes( $now['post_id'], $now['key'], $diff, $actor, $ground, self::stored_message( $diff ), self::history_data( $diff ) );
			}
		);

		if ( is_wp_error( $result ) ) {
			self::announce_stayed( $record['key'], $result, $actor );
			return $result;
		}

		if ( array() !== $result ) {
			do_action( 'wpcpm_mentor_rec_changed', $record['key'], $result, $actor );
		}

		return $result;
	}

	/**
	 * Take an address off a mentor record, for the erasure of the person it was stored for.
	 *
	 * Under the mentor's lock it reads the record again and writes only `email`, as '', and only when the address the
	 * record holds then is the one given (both trimmed and lowercased): a record corrected to another address in the
	 * meantime keeps it. A record whose erasure has begun is its erasure's alone, and takes it no more than any other
	 * change (`wpcpm_mrec_erased`); an erased one, holding no address, is left as it is.
	 * A record with no address, one already blank, or one at another address is left as it is and the answer is
	 * `array()`. One history row, "Email address changed.", is written as `patch()` writes it, and what was written is
	 * put back when the row is refused. Once the lock is let go, fires `wpcpm_mentor_rec_changed` when the address
	 * changed.
	 *
	 * @param mixed  $post_id A mentor record's post ID.
	 * @param string $address The address to take off.
	 * @param mixed  $actor   Who erases, 0 for the system.
	 * @param string $ground  The audit's ground.
	 * @return array|WP_Error `array( 'email' => array( 'from' => ..., 'to' => '' ) )`, `array()` when nothing changed;
	 *                        or why not: `wpcpm_move_ground`, `wpcpm_audit_ground`, `wpcpm_mrec_unknown` (an unknown
	 *                        or removed record), `wpcpm_mrec_erased` (erasure begun), `wpcpm_mrec_locked`,
	 *                        `wpcpm_mrec_write`.
	 */
	public static function blank_address( $post_id, $address, $actor, $ground ) {
		$refused = self::refuse_actor_ground( $actor, $ground );

		if ( null !== $refused ) {
			return $refused;
		}

		$record = self::get( $post_id );

		if ( null === $record || $record['removed'] ) {
			return self::unknown();
		}

		$actor   = (int) $actor;
		$address = is_string( $address ) ? strtolower( trim( $address ) ) : '';
		$result  = self::with_lock(
			$record['key'],
			static function () use ( $record, $address, $actor, $ground ) {
				self::forget( $record['post_id'] );

				$now = self::get( $record['post_id'] );

				if ( null === $now || $now['removed'] ) {
					return self::unknown();
				}

				$erasing = self::erasing_refusal( $now['post_id'] );

				if ( null !== $erasing ) {
					return $erasing;
				}

				$diff = array();

				if ( '' !== $address && is_string( $now['email'] ) && strtolower( trim( $now['email'] ) ) === $address ) {
					$diff['email'] = array(
						'from' => $now['email'],
						'to'   => '',
					);
				}

				return self::write_changes( $now['post_id'], $now['key'], $diff, $actor, $ground, self::stored_message( $diff ), self::history_data( $diff ) );
			}
		);

		if ( is_wp_error( $result ) ) {
			self::announce_stayed( $record['key'], $result, $actor );
			return $result;
		}

		if ( array() !== $result ) {
			do_action( 'wpcpm_mentor_rec_changed', $record['key'], $result, $actor );
		}

		return $result;
	}

	/**
	 * Make a mentor active or inactive.
	 *
	 * Under the mentor's lock it reads the state again; to the state held it answers true and writes nothing.
	 * Otherwise it writes the state and one history row, "Moved from %1$s to %2$s.", its data the state before and
	 * after and the note, trimmed, when one is given (kept in the row's data only). When the row is refused the state
	 * is put back and the answer is `wpcpm_mrec_write`; a state the database would not put back is its data and is
	 * announced. Once the lock is let go, fires `wpcpm_mentor_rec_changed`
	 * with `state`.
	 *
	 * @param mixed  $key   A mentor key.
	 * @param string $state `ACTIVE` or `INACTIVE`.
	 * @param array  $args  `actor` (0 for the system), `ground` (`system` when not given), `note`.
	 * @return true|WP_Error True, or why not: `wpcpm_move_ground`, `wpcpm_audit_ground`, `wpcpm_mrec_state`,
	 *                       `wpcpm_mrec_unknown` (an unknown or removed key), `wpcpm_mrec_erased` (erasure begun or
	 *                       done), `wpcpm_mrec_locked`,
	 *                       `wpcpm_mrec_write`.
	 */
	public static function set_state( $key, $state, array $args = array() ) {
		$actor  = array_key_exists( 'actor', $args ) ? $args['actor'] : 0;
		$ground = array_key_exists( 'ground', $args ) ? $args['ground'] : WPCPM_Institution_Audit::GROUND_SYSTEM;
		$note   = isset( $args['note'] ) && is_string( $args['note'] ) ? trim( $args['note'] ) : '';

		$refused = self::refuse_actor_ground( $actor, $ground );

		if ( null !== $refused ) {
			return $refused;
		}

		if ( ! self::is_state( $state ) ) {
			return self::not_a_state();
		}

		if ( 0 === self::find_by_key( $key ) ) {
			return self::unknown();
		}

		$actor  = (int) $actor;
		$result = self::with_lock(
			$key,
			static function () use ( $key, $state, $actor, $ground, $note ) {
				$post_id = self::find_by_key( $key );

				self::forget( $post_id );

				$record = self::get( $post_id );

				if ( null === $record || $record['removed'] ) {
					return self::unknown();
				}

				// A record whose erasure has begun, or that is erased, takes no new state or note.
				$erasing = self::erasing_refusal( $record['post_id'] );

				if ( null !== $erasing ) {
					return $erasing;
				}

				if ( class_exists( 'WPCPM_People_Privacy' ) && WPCPM_People_Privacy::is_erased( $record, true ) ) {
					return self::erased();
				}

				if ( $record['state'] === $state ) {
					return array();
				}

				$diff = array(
					'state' => array(
						'from' => $record['state'],
						'to'   => $state,
					),
				);
				$data = self::history_data( $diff );

				if ( '' !== $note ) {
					$data['note'] = $note;
				}

				$words = self::state_words();

				/* translators: 1: the state before, such as "Active", 2: the state after. */
				$message = sprintf( __( 'Moved from %1$s to %2$s.', 'wpcredits-program-manager' ), isset( $words[ $record['state'] ] ) ? $words[ $record['state'] ] : (string) $record['state'], $words[ $state ] );

				return self::write_changes( $record['post_id'], $key, $diff, $actor, $ground, $message, $data );
			}
		);

		if ( is_wp_error( $result ) ) {
			self::announce_stayed( $key, $result, $actor );
			return $result;
		}

		if ( array() !== $result ) {
			do_action( 'wpcpm_mentor_rec_changed', $key, $result, $actor );
		}

		return true;
	}

	/**
	 * Erase a mentor's personal values, for the eraser of WordPress's privacy tools.
	 *
	 * The name becomes "Erased"; the address, the profile and the help desk link become ''; the sponsorship and the
	 * application's answers become empty lists (a company's name beside a country can point at one mentor). The key,
	 * the state, the country, `since`, the languages, the expertise, the hours, the application and the Airtable ID
	 * are kept. A removed record is erased too: its values are still stored. Under the mentor's lock, and only under
	 * the mark of the erasure that hands it the record (`WPCPM_People_Privacy::carries()`), read there: a record that
	 * does not carry that mark is not that erasure's, and nothing of it is written (`wpcpm_mrec_erased`). The copy a
	 * fill cut short kept (`META_BEFORE`), which holds the record's values as they were, is deleted first and never
	 * put back. Then one history row, "Erased.", its data `array( 'erased' => true )`, on the `manager` ground for an
	 * actor above 0, else `system`. When a write or the row is refused, what was written is put back and the answer
	 * is `wpcpm_mrec_write`; a field the database would not put back is its data and is announced. Once the lock is
	 * let go, fires `wpcpm_mentor_rec_changed` with each field blanked.
	 *
	 * @param mixed  $post_id A mentor record's post ID.
	 * @param mixed  $actor   Who erases it, 0 for the system.
	 * @param string $mark    The mark of the erasure that hands the record, as the record carries it.
	 * @return array|WP_Error The names of the fields blanked, in the order of `FIELDS` (`array()` when each was blank
	 *                        already); or why not: `wpcpm_move_ground`, `wpcpm_mrec_unknown`, `wpcpm_mrec_erased`,
	 *                        `wpcpm_mrec_locked`, `wpcpm_mrec_write`.
	 */
	public static function erase( $post_id, $actor, $mark ) {
		if ( null === self::account_id( $actor ) ) {
			return self::not_yours();
		}

		$record = self::get( $post_id );

		if ( null === $record ) {
			return self::unknown();
		}

		$actor  = (int) $actor;
		$ground = $actor > 0 ? WPCPM_Institution_Audit::GROUND_MANAGER : WPCPM_Institution_Audit::GROUND_SYSTEM;
		$result = self::with_lock(
			$record['key'],
			static function () use ( $record, $actor, $ground, $mark ) {
				self::forget( $record['post_id'] );

				$now = self::get( $record['post_id'] );

				if ( null === $now ) {
					return self::unknown();
				}

				// Read under the lock: a record that carries another mark, or none, is not this erasure's to erase.
				if ( ! class_exists( 'WPCPM_People_Privacy' ) || ! WPCPM_People_Privacy::carries( $now['post_id'], $mark ) ) {
					return self::being_erased();
				}

				// The copy holds the record's values as they were: it goes first, and is read again.
				if ( array() !== get_post_meta( $now['post_id'], self::META_BEFORE, false ) ) {
					delete_post_meta( $now['post_id'], self::META_BEFORE );

					if ( array() !== get_post_meta( (int) $now['post_id'], self::META_BEFORE, false ) ) {
						return self::write_refused();
					}
				}

				$diff = array();

				foreach ( self::ERASED as $field => $blank ) {
					if ( self::as_stored( $now[ $field ] ) !== self::as_stored( $blank ) ) {
						$diff[ $field ] = array(
							'from' => $now[ $field ],
							'to'   => $blank,
						);
					}
				}

				$diff = array_intersect_key( array_merge( self::FIELDS, $diff ), $diff );

				// Every other field first, then the name and the address last: a request cut short before the address
				// leaves the record holding the address it is found by, and one stored with no address reads "Erased"
				// only once every other field is blank.
				foreach ( array( 'name', 'email' ) as $last ) {
					if ( isset( $diff[ $last ] ) ) {
						$entry = $diff[ $last ];
						unset( $diff[ $last ] );
						$diff[ $last ] = $entry;
					}
				}

				$written = self::write_changes( $now['post_id'], $now['key'], $diff, $actor, $ground, __( 'Erased.', 'wpcredits-program-manager' ), array( 'erased' => true ) );

				// Answered, and announced, in the order of FIELDS, as every other writer's change.
				return is_array( $written ) ? array_intersect_key( array_merge( self::FIELDS, $written ), $written ) : $written;
			}
		);

		if ( is_wp_error( $result ) ) {
			self::announce_stayed( $record['key'], $result, $actor );
			return $result;
		}

		if ( array() !== $result ) {
			do_action( 'wpcpm_mentor_rec_changed', $record['key'], $result, $actor );
		}

		return array_keys( $result );
	}

	/**
	 * Take an account that is being deleted off its mentor record: the record is held by nobody, so WordPress's
	 * "Attribute all content to" does not hand it to another account. `WPCPM_People::on_account_deleted()` calls it
	 * from `delete_user`, before WordPress moves anything. The state, `since` and every field stay as they are.
	 *
	 * Under the mentor's lock it reads the record again, afresh: an author already 0 answers true and writes nothing.
	 * Otherwise one `mentor_rec_changed` row, its data `array( 'account' => false )`, and the author 0 after it; a row
	 * the log refuses writes nothing. A removed record gets the author 0 and no row. Once the lock is let go, a live
	 * record fires `wpcpm_mentor_rec_changed` with `user_id` from the account to 0.
	 *
	 * @param mixed  $post_id A mentor record's post ID.
	 * @param mixed  $actor   Who deletes the account, 0 for the system.
	 * @param string $ground  The audit's ground.
	 * @return true|WP_Error True; or why not: `wpcpm_move_ground`, `wpcpm_audit_ground`, `wpcpm_mrec_unknown`,
	 *                       `wpcpm_mrec_locked`, `wpcpm_mrec_write` (the row or the author refused).
	 */
	public static function release_account( $post_id, $actor, $ground ) {
		$refused = self::refuse_actor_ground( $actor, $ground );

		if ( null !== $refused ) {
			return $refused;
		}

		$record = self::get( $post_id );

		if ( null === $record ) {
			return self::unknown();
		}

		$result = self::with_lock(
			$record['key'],
			static function () use ( $post_id, $actor, $ground ) {
				return self::release_account_locked( $post_id, $actor, $ground );
			}
		);

		if ( is_array( $result ) ) {
			self::announce_release( $result, (int) $actor );
			return true;
		}

		return $result;
	}

	/**
	 * Release under the caller's mentor lock, without taking a lock or announcing the change.
	 *
	 * The caller holds `lock_name()` for this record and announces the returned change after all its locks go.
	 *
	 * @param int      $post_id The mentor record's post.
	 * @param mixed    $actor   Who deletes the account.
	 * @param string   $ground  The audit's ground.
	 * @param int|null $expected_author The departing account for a coordinated release, or null for any author.
	 * @return array|true|WP_Error The key and former author to announce, true for no action, or a refusal.
	 */
	public static function release_account_locked( $post_id, $actor, $ground, $expected_author = null ) {
		$refused = self::refuse_actor_ground( $actor, $ground );

		if ( null !== $refused ) {
			return $refused;
		}

		$record = self::get( $post_id );

		// A half-written post has no readable record, but must not follow core's reassignment.
		if ( null === $record && null !== $expected_author ) {
			if ( function_exists( 'wp_cache_delete' ) ) {
				wp_cache_delete( $post_id, 'posts' );
				wp_cache_delete( $post_id, 'post_meta' );
			}

			$record = self::get( $post_id );
			$post   = get_post( $post_id );

			if ( null === $record && $post && self::POST_TYPE === $post->post_type && in_array( $post->post_status, self::ALL_STATUSES, true ) && ! WPCPM_People_Keys::is_mentor_key( get_post_meta( $post_id, self::META_KEY, true ) ) ) {
				if ( (int) $expected_author !== (int) $post->post_author ) {
					return true;
				}

				$moved = wp_update_post(
					array(
						'ID'          => $post_id,
						'post_author' => 0,
					),
					true
				);

				return is_wp_error( $moved ) || ! $moved ? self::write_refused() : true;
			}
		}

		if ( null === $record ) {
			return self::unknown();
		}

		$actor = (int) $actor;

		// Read afresh: this request's copy of the post would not show another request's write.
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( $record['post_id'], 'posts' );
			wp_cache_delete( $record['post_id'], 'post_meta' );
		}

		$now = self::get( $record['post_id'] );

		if ( null === $now || $now['key'] !== $record['key'] ) {
			return self::unknown();
		}

		if ( 0 === $now['user_id'] || ( null !== $expected_author && (int) $expected_author !== $now['user_id'] ) ) {
			return true;
		}

		// The row before the author: a row the log refuses leaves the record as it was.
		if ( ! $now['removed'] ) {
			$row = WPCPM_Institution_Audit::record_mentor_rec(
				array(
					'kind'       => WPCPM_Institution_Audit::KIND_MENTOR_REC_CHANGED,
					'mentor_rec' => $now['key'],
					'subject'    => $now['key'],
					'actor'      => $actor,
					'ground'     => $ground,
					'evidence'   => WPCPM_Institution_Audit::EVIDENCE_LIVE,
					'message'    => __( 'The mentor\'s account was deleted, so nobody holds this mentor record now.', 'wpcredits-program-manager' ),
					'data'       => array( 'account' => false ),
				)
			);

			if ( is_wp_error( $row ) ) {
				return self::write_refused();
			}
		}

		$moved = wp_update_post(
			array(
				'ID'          => $now['post_id'],
				'post_author' => 0,
			),
			true
		);

		if ( is_wp_error( $moved ) || ! $moved ) {
			return self::write_refused();
		}

		return $now['removed'] ? true : array(
			'key'  => $now['key'],
			'from' => $now['user_id'],
		);
	}

	/**
	 * Announce a released live record after the caller has let every release lock go.
	 *
	 * @param array $result The key and former author from `release_account_locked()`.
	 * @param int   $actor  Who deletes the account.
	 * @return void
	 */
	public static function announce_release( array $result, $actor ): void {
		do_action(
			'wpcpm_mentor_rec_changed',
			$result['key'],
			array(
				'user_id' => array(
					'from' => $result['from'],
					'to'   => 0,
				),
			),
			$actor
		);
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
	 * The part of `insert()` made under the mentor's lock: the checks that read the record, then the writes and the
	 * history row.
	 *
	 * @param array  $fields  The fields, checked by `insert()`.
	 * @param string $key     The mentor key.
	 * @param int    $user_id The account, 0 for none.
	 * @param int    $actor   Who makes it.
	 * @param string $ground  The audit's ground.
	 * @param string $source  What made it.
	 * @return int|WP_Error As `insert()`.
	 */
	private static function insert_locked( array $fields, $key, $user_id, $actor, $ground, $source ) {
		if ( 0 !== self::find_by_key( $key, true ) || 0 !== self::half_written( $key ) ) {
			return new WP_Error( 'wpcpm_mrec_exists', __( 'This mentor key is already in use.', 'wpcredits-program-manager' ) );
		}

		if ( $user_id > 0 && 0 !== self::for_user( $user_id ) ) {
			return new WP_Error( 'wpcpm_mrec_twice', __( 'This account already has a mentor record.', 'wpcredits-program-manager' ) );
		}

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

		// The fields first, the key last, as `fill()` writes them: a post cut short is answered by no reader.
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

		foreach ( $metas as $meta_key => $value ) {
			if ( ! self::write_meta( $post_id, $meta_key, $value ) ) {
				self::unwrite( $post_id );
				return self::write_refused();
			}
		}

		$row = WPCPM_Institution_Audit::record_mentor_rec(
			array(
				'kind'       => WPCPM_Institution_Audit::KIND_MENTOR_REC_CHANGED,
				'mentor_rec' => $key,
				'subject'    => $key,
				'actor'      => $actor,
				'ground'     => $ground,
				'evidence'   => WPCPM_Institution_Audit::EVIDENCE_LIVE,
				'message'    => self::made_message(),
				'data'       => array( 'made' => $source ),
			)
		);

		// A record the history cannot hold was not made: the post is left with no meta, to be taken up by its title.
		if ( is_wp_error( $row ) ) {
			self::unwrite( $post_id );
			return self::write_refused();
		}

		return $post_id;
	}

	/**
	 * What the history says of a record `insert()` made.
	 *
	 * @return string
	 */
	private static function made_message(): string {
		return __( 'The mentor\'s record was made on the site.', 'wpcredits-program-manager' );
	}

	/**
	 * A history row's sentence as it is drawn: its stored message, but a row about the making of a record says what was
	 * made, also when it was stored in the older, shorter words ("Made on the site."). Nothing stored is changed.
	 *
	 * @param array $entry A row as `WPCPM_Institution_Audit::entries_for_mentor_rec()` answers it.
	 * @return string Plain text; '' for a row with no words.
	 */
	public static function history_sentence( array $entry ): string {
		if ( isset( $entry['kind'], $entry['data']['made'] ) && WPCPM_Institution_Audit::KIND_MENTOR_REC_CHANGED === $entry['kind'] ) {
			return self::made_message();
		}

		return isset( $entry['message'] ) && is_scalar( $entry['message'] ) ? trim( WPCPM_Enrollments::old_records_words( (string) $entry['message'] ) ) : '';
	}

	/**
	 * Delete every meta row of a post a refused `insert()` made, the key first, so no reader answers it from the
	 * first deletion on.
	 *
	 * @param int $post_id The post.
	 */
	private static function unwrite( $post_id ): void {
		delete_post_meta( $post_id, self::META_KEY );

		foreach ( self::FIELDS as $meta_key ) {
			if ( self::META_KEY !== $meta_key ) {
				delete_post_meta( $post_id, $meta_key );
			}
		}
	}

	/**
	 * Write a writer's changes under the mentor's lock, then its one history row. When a write or the row is refused,
	 * what was written is put back, the last first, and the answer is `wpcpm_mrec_write`, its data
	 * `array( 'changes' => ... )`: the fields the database would not put back, which the writer announces.
	 *
	 * @param int    $post_id A mentor record's post ID.
	 * @param string $key     Its key.
	 * @param array  $diff    Field => `array( 'from', 'to' )`, in the order of `FIELDS`.
	 * @param int    $actor   Who changes it.
	 * @param string $ground  The audit's ground.
	 * @param string $message The history row's sentence.
	 * @param array  $data    The history row's data.
	 * @return array|WP_Error The changes written, `array()` when there were none (no row then); or `wpcpm_mrec_write`.
	 */
	private static function write_changes( $post_id, $key, array $diff, $actor, $ground, $message, array $data ) {
		if ( array() === $diff ) {
			return array();
		}

		$before  = array();
		$written = array();

		foreach ( $diff as $field => $pair ) {
			$before[ $field ] = get_post_meta( $post_id, self::FIELDS[ $field ], false );

			if ( ! self::write_meta( $post_id, self::FIELDS[ $field ], $pair['to'] ) ) {
				return self::refused_changes( $post_id, $written, $before );
			}

			$written[ $field ] = $pair;
		}

		$row = WPCPM_Institution_Audit::record_mentor_rec(
			array(
				'kind'       => WPCPM_Institution_Audit::KIND_MENTOR_REC_CHANGED,
				'mentor_rec' => $key,
				'subject'    => $key,
				'actor'      => $actor,
				'ground'     => $ground,
				'evidence'   => WPCPM_Institution_Audit::EVIDENCE_LIVE,
				'message'    => $message,
				'data'       => $data,
			)
		);

		// A change the history cannot hold did not happen (design 3.7).
		if ( is_wp_error( $row ) ) {
			return self::refused_changes( $post_id, $written, $before );
		}

		return $written;
	}

	/**
	 * A writer's refused changes put back, the last first.
	 *
	 * @param int   $post_id A mentor record's post ID.
	 * @param array $written Field => `array( 'from', 'to' )`, as written.
	 * @param array $before  Field => the meta rows it held before.
	 * @return WP_Error `wpcpm_mrec_write`, its data `array( 'changes' => ... )`: the fields not put back.
	 */
	private static function refused_changes( $post_id, array $written, array $before ): WP_Error {
		return self::write_refused( array( 'changes' => self::put_back( $post_id, $written, $before ) ) );
	}

	/**
	 * Put back the fields a writer wrote, the last first, each to the row it held before, or to none.
	 *
	 * @param int   $post_id A mentor record's post ID.
	 * @param array $written Field => `array( 'from', 'to' )`, as written.
	 * @param array $before  Field => the meta rows it held before.
	 * @return array The fields the database would not put back, as `$written` gave them, in their order.
	 */
	private static function put_back( $post_id, array $written, array $before ): array {
		$stayed = array();

		foreach ( array_reverse( $written, true ) as $field => $pair ) {
			$meta_key = self::FIELDS[ $field ];
			$rows     = isset( $before[ $field ] ) ? (array) $before[ $field ] : array();

			if ( array() === $rows ) {
				$back = delete_post_meta( $post_id, $meta_key ) || array() === get_post_meta( $post_id, $meta_key, false );
			} else {
				$back = self::write_meta( $post_id, $meta_key, $rows[0] );
			}

			if ( ! $back ) {
				$stayed[ $field ] = $pair;
			}
		}

		return array_reverse( $stayed, true );
	}

	/**
	 * Announce the fields a refused write left changed, so the views, the accounts and the emails follow what the
	 * record holds, as `WPCPM_Enrollments::patch()` announces a partial write. Nothing for any other refusal.
	 *
	 * @param string   $key    The mentor key.
	 * @param WP_Error $error  The writer's refusal.
	 * @param int      $actor  Who made the change.
	 */
	private static function announce_stayed( $key, WP_Error $error, $actor ): void {
		$data = 'wpcpm_mrec_write' === $error->get_error_code() ? $error->get_error_data() : null;

		if ( is_array( $data ) && ! empty( $data['changes'] ) && is_array( $data['changes'] ) ) {
			do_action( 'wpcpm_mentor_rec_changed', $key, $data['changes'], $actor );
		}
	}

	/**
	 * Write one meta row, and say whether the database holds the value afterwards.
	 *
	 * @param int    $post_id  A post.
	 * @param string $meta_key A meta key.
	 * @param mixed  $value    The value.
	 * @return bool
	 */
	private static function write_meta( $post_id, $meta_key, $value ): bool {
		// Slashed because core unslashes post meta on its way in, and a backslash in a name is a character.
		// update_post_meta() answers false for a value it already holds as well as for a refused write.
		return false !== update_post_meta( $post_id, $meta_key, wp_slash( $value ) ) || self::as_stored( get_post_meta( $post_id, $meta_key, true ) ) === self::as_stored( $value );
	}

	/**
	 * A writer's changes as its history row keeps them: the value before and after for a field of
	 * `HISTORY_FROM_TO`, and for any other field only that it changed, so no row holds a personal value.
	 *
	 * @param array $diff Field => `array( 'from', 'to' )`.
	 * @return array
	 */
	private static function history_data( array $diff ): array {
		$data = array();

		foreach ( $diff as $field => $pair ) {
			$data[ $field ] = in_array( $field, self::HISTORY_FROM_TO, true ) ? $pair : array( 'changed' => true );
		}

		return $data;
	}

	/**
	 * The history's sentence as the row keeps it, in the site's language whoever makes the change.
	 *
	 * @param array $diff Field => `array( 'from', 'to' )`.
	 * @return string
	 */
	private static function stored_message( array $diff ): string {
		return WPCPM_Language::for_the_record(
			static function () use ( $diff ) {
				return self::history_message( $diff );
			}
		);
	}

	/**
	 * The history's sentence for a patch: "%s changed." for each field written, by its words, which never show a value, but
	 * for the number of students a mentor can take: the value before and after is what an Administrator looks for there.
	 *
	 * @param array $diff Field => `array( 'from', 'to' )`.
	 * @return string
	 */
	private static function history_message( array $diff ): string {
		$words     = array(
			'name'        => __( 'Name', 'wpcredits-program-manager' ),
			'email'       => __( 'Email address', 'wpcredits-program-manager' ),
			'profile'     => __( 'WordPress.org profile', 'wpcredits-program-manager' ),
			'country'     => __( 'Country', 'wpcredits-program-manager' ),
			'languages'   => __( 'Languages', 'wpcredits-program-manager' ),
			'expertise'   => __( 'Expertise', 'wpcredits-program-manager' ),
			'sponsorship' => __( 'Sponsorship', 'wpcredits-program-manager' ),
			'hours'       => __( 'Available hours per week', 'wpcredits-program-manager' ),
			'answers'     => __( 'Application answers', 'wpcredits-program-manager' ),
			'application' => __( 'Application', 'wpcredits-program-manager' ),
			'help_desk'   => __( 'Help desk link', 'wpcredits-program-manager' ),
			'since'       => __( 'Since', 'wpcredits-program-manager' ),
			'given'       => __( 'Hours given', 'wpcredits-program-manager' ),
		);
		$sentences = array();

		foreach ( array_keys( $diff ) as $field ) {
			if ( 'places' === $field ) {
				$sentences[] = sprintf(
					/* translators: 1: the number before, 2: the number now. Either can be the words "not said". */
					__( 'Number of students the mentor can take changed from %1$s to %2$s.', 'wpcredits-program-manager' ),
					self::places_words( $diff[ $field ]['from'] ),
					self::places_words( $diff[ $field ]['to'] )
				);
				continue;
			}

			/* translators: %s: what changed on a mentor record, such as "Country". */
			$sentences[] = sprintf( __( '%s changed.', 'wpcredits-program-manager' ), isset( $words[ $field ] ) ? $words[ $field ] : $field );
		}

		return implode( ' ', $sentences );
	}

	/**
	 * How many students a mentor can take, as the history says it.
	 *
	 * @param mixed $value A value of `META_PLACES`.
	 * @return string
	 */
	private static function places_words( $value ): string {
		$value = self::as_stored( $value );

		return '' === $value ? __( 'not said', 'wpcredits-program-manager' ) : (string) $value;
	}

	/**
	 * The words of the two states, as the Mentors view's tags show them.
	 *
	 * @return array<string, string>
	 */
	private static function state_words(): array {
		return array(
			self::ACTIVE   => __( 'Active', 'wpcredits-program-manager' ),
			self::INACTIVE => __( 'Inactive', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * The refusal of an actor that is no whole number of zero or more, or of a ground no history row can carry.
	 *
	 * @param mixed $actor  Who makes the change.
	 * @param mixed $ground The audit's ground.
	 * @return WP_Error|null Null when both may stand.
	 */
	private static function refuse_actor_ground( $actor, $ground ): ?WP_Error {
		// An actor read as 0 would be the system's: one that is no whole number of zero or more is nobody's change.
		if ( null === self::account_id( $actor ) ) {
			return self::not_yours();
		}

		if ( ! is_string( $ground ) || ! in_array( $ground, WPCPM_Institution_Audit::grounds(), true ) ) {
			return new WP_Error( 'wpcpm_audit_ground', __( 'An audit row needs the ground the action was allowed on.', 'wpcredits-program-manager' ) );
		}

		return null;
	}

	/**
	 * An account's or an actor's ID as given: an integer of zero or more, or the digits of one.
	 *
	 * @param mixed $value The value given.
	 * @return int|null Null for a value that is no such ID.
	 */
	private static function account_id( $value ): ?int {
		if ( is_int( $value ) ) {
			return $value >= 0 ? $value : null;
		}

		if ( is_string( $value ) && ctype_digit( $value ) && (string) (int) $value === $value ) {
			return (int) $value;
		}

		return null;
	}

	/**
	 * The refusal of a key that is not a mentor key.
	 *
	 * @return WP_Error
	 */
	private static function not_a_key(): WP_Error {
		return new WP_Error( 'wpcpm_mrec_key', __( 'That is not a mentor key.', 'wpcredits-program-manager' ) );
	}

	/**
	 * The refusal of a state that is neither of the two.
	 *
	 * @return WP_Error
	 */
	private static function not_a_state(): WP_Error {
		return new WP_Error( 'wpcpm_mrec_state', __( 'A mentor is active or inactive.', 'wpcredits-program-manager' ) );
	}

	/**
	 * The refusal of a field the writer does not take.
	 *
	 * @param mixed $field The field's name.
	 * @return WP_Error
	 */
	private static function no_field( $field ): WP_Error {
		/* translators: %s: the name of a field. */
		return new WP_Error( 'wpcpm_mrec_field', sprintf( __( 'The mentor record has no field %s.', 'wpcredits-program-manager' ), is_scalar( $field ) ? (string) $field : '' ) );
	}

	/**
	 * The refusal of a change made by nobody the plugin knows.
	 *
	 * @return WP_Error
	 */
	private static function not_yours(): WP_Error {
		return new WP_Error( 'wpcpm_move_ground', __( 'That change is not yours to make.', 'wpcredits-program-manager' ) );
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
	 * The refusal of a write to a mentor record whose erasure has begun: it carries an erasure's mark
	 * (`WPCPM_People_Privacy::erasing()`, read past this request's copy of its meta), and until that erasure finishes
	 * no writer but the erase writes it. Every writer asks it under the mentor's lock, before its first write: the
	 * fill, `patch()`, `set_state()` and `blank_address()`; the account is still let go (`release_account()`). Null for
	 * a record that carries no mark.
	 *
	 * @param int $post_id A mentor record's post ID.
	 * @return WP_Error|null `wpcpm_mrec_erased`, or null.
	 */
	private static function erasing_refusal( $post_id ): ?WP_Error {
		return class_exists( 'WPCPM_People_Privacy' ) && WPCPM_People_Privacy::erasing( (int) $post_id ) ? self::being_erased() : null;
	}

	/**
	 * Let go of this request's copies of a record's post and meta, so the read after it is the database's own: under
	 * the record's lock, `patch()`, `blank_address()`, `set_state()` and `erase()` read what another request wrote
	 * before the lock was taken, and decide on it.
	 *
	 * @param int $post_id A mentor record's post ID.
	 */
	private static function forget( $post_id ): void {
		WPCPM_Read_Once::forget_posts();

		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( (int) $post_id, 'posts' );
			wp_cache_delete( (int) $post_id, 'post_meta' );
		}
	}

	/**
	 * Whether a mentor was erased at their own request, told by the name and the address alone: "Erased" and none.
	 * `erase()` writes those two last, so a record reads so only when nothing about the person is left on it. For the
	 * views, whose rows (`WPCPM_People::mentor()`) hold no more; a mentor whose name is "Erased" and who still holds
	 * an address is no erased mentor. The record stays active, and the account it belongs to may still exist.
	 *
	 * @param array $row A mentor record, or a mentor's row, with `name` and `email`.
	 * @return bool
	 */
	public static function is_erased( array $row ): bool {
		foreach ( array( 'name', 'email' ) as $field ) {
			$value = isset( $row[ $field ] ) && is_scalar( $row[ $field ] ) ? trim( (string) $row[ $field ] ) : '';

			if ( self::ERASED[ $field ] !== $value ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether a mentor record reads erased (`WPCPM_People_Privacy::is_erased()`), read past this request's copies of
	 * its post and meta. False on a site without the eraser.
	 *
	 * @param int $post_id A mentor record's post ID.
	 * @return bool
	 */
	private static function reads_erased( $post_id ): bool {
		if ( ! class_exists( 'WPCPM_People_Privacy' ) ) {
			return false;
		}

		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( (int) $post_id, 'posts' );
			wp_cache_delete( (int) $post_id, 'post_meta' );
		}

		$record = self::get( (int) $post_id );

		return null !== $record && WPCPM_People_Privacy::is_erased( $record, true );
	}

	/**
	 * The refusal for a write to a record being erased, or an erase handed a record that does not carry its mark.
	 *
	 * @return WP_Error
	 */
	private static function being_erased(): WP_Error {
		return new WP_Error( 'wpcpm_mrec_erased', __( 'This record is being erased. Run the erasure again in Tools > Erase Personal Data to finish it.', 'wpcredits-program-manager' ) );
	}

	/**
	 * The refusal for a change of an erased record.
	 *
	 * @return WP_Error
	 */
	private static function erased(): WP_Error {
		return new WP_Error( 'wpcpm_mrec_erased', __( 'The mentor record is erased.', 'wpcredits-program-manager' ) );
	}

	/**
	 * The refusal for a write the database did not take.
	 *
	 * @param array|null $data `array( 'changes' => ... )` from a writer: the fields that stayed changed.
	 * @return WP_Error
	 */
	private static function write_refused( $data = null ): WP_Error {
		return new WP_Error( 'wpcpm_mrec_write', __( 'The mentor record could not be written. Try again in a while.', 'wpcredits-program-manager' ), $data );
	}
}
