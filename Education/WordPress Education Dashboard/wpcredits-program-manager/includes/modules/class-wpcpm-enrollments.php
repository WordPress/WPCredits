<?php
/**
 * The site's record of an enrollment (Students and mentors off Airtable, release 1).
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One private post of the type `wpcpm_enrollment` per enrollment: one person on one track, every field in post meta.
 *
 * **Keyed by the enrollment key.** An enrollment from Airtable keeps its Students Reports record ID as its key, else
 * its Students record ID; an enrollment made on the site gets a site key (`WPCPM_People_Keys::is_enrollment_key()`
 * takes both). The key is the post's title and nothing else: no name is ever a title.
 *
 * **Found by an old ID too.** The Airtable rows an enrollment came from are kept under one meta key, one row each
 * (`students:<rec>`, `reports:<rec>`, `feedback:<rec>`), so `find_by_key()` answers a bookmark, a roster link or a
 * note that carries a Students or a Students Reports ID with the enrollment it belongs to.
 *
 * **The account is the post's author** (`post_author`, 0 for a person held by address until there is an account).
 *
 * **Removal is a status, never a delete.** The status `WPCPM_People_Keys::STATUS_REMOVED` is registered here, the
 * one registration of it in the plugin; the mentor records and the notes write it too. A removed enrollment is in no
 * reader's answer unless the reader asks for it (`find_by_key()`'s second argument); `get()` reads it and says so.
 * Only `delete_all()`, for uninstall, deletes.
 *
 * **Every query names its statuses**: `READ_STATUSES` for the readers, `ALL_STATUSES` for the lookups that take a
 * removed enrollment and for `delete_all()`. Never `any`, which leaves out a status registered with
 * `exclude_from_search` true. None of this class's queries may run before `init`: a query keeps only the statuses
 * registered when it runs, so a lookup with the with-removed argument made earlier misses a removed post (uninstall,
 * which runs no init, calls `register_post_status()` itself before `delete_all()`).
 *
 * **A post half written is taken up again.** `insert()` writes the key last, so a post whose writes were cut short
 * has no key: no reader answers it, and the next `insert()` of its key finds it by its title and writes it whole.
 *
 * **No key is minted here.** `insert()` takes the key it is given; a writer that makes an enrollment on the site mints
 * one with `WPCPM_People_Keys::mint_enrollment()`, which throws an `Exception` when the system has no source of
 * randomness, and handles it there.
 *
 * **One person, one current enrollment, one lock.** A person is an account (the post's author), or, with no account,
 * an address (`email`, kept trimmed and lowercased). At most one of a person's enrollments is at a current state:
 * `insert()` refuses a second (`wpcpm_enr_current`). Every change of a person's record is made under the person's lock
 * (`with_lock()`, `WPCPM_Lock`, which is not re-entrant): `insert()` and `patch()` take it themselves, so neither may
 * be called from work that already holds the same person's lock; `fill()` (A15a) takes none, its caller holds it.
 *
 * **Every change of a field is announced.** `patch()` fires `wpcpm_enrollment_changed` once, after the lock is let go,
 * with the key, the fields changed (each `from` and `to`) and the actor, and writes one `enrollment_changed` history
 * row before that, still under the lock (`WPCPM_Institution_Audit::record_enrollment()`, A6). The state moves only
 * through `WPCPM_Enrollment_States::move()` (A6), which fires `wpcpm_enrollment_moved`; `insert()` fires nothing. A
 * change the history cannot hold did not happen (design 3.7): `move()` and `patch()` put back what they wrote when the
 * log refuses the row, and announce nothing.
 *
 * **For readers.** Whether an enrollment is current is read from its state (`WPCPM_Enrollment_States::is_current()`),
 * never from the `current` flag alone: between two of a move's writes the flag can lag the state for a moment.
 * `reason` is shown only at Dropped out: it is kept on the record through a Reopen, and the history holds it.
 *
 * **The history keeps no personal value.** A patch's row says that a personal field changed (`HISTORY_CHANGED_ONLY`)
 * and keeps the value before and after only for the others (`HISTORY_FROM_TO`), since no export or erase tool reaches
 * the audit log. An actor that is no whole number of zero or more would read as the system's, so `patch()` refuses it
 * (`wpcpm_move_ground`) before anything.
 *
 * Private everywhere: no public URL, no admin list, no REST route. No email, no Airtable request, no option (the
 * person's lock is `WPCPM_Lock`'s row, never an option read or written here).
 */
final class WPCPM_Enrollments {

	/** One post per enrollment. */
	const POST_TYPE = 'wpcpm_enrollment';

	/** Post meta: the enrollment key. */
	const META_KEY = '_wpcpm_enr_key';

	/** Post meta: the student's full name. */
	const META_NAME = '_wpcpm_enr_name';

	/** Post meta: the address, trimmed and lowercased. */
	const META_EMAIL = '_wpcpm_enr_email';

	/** Post meta: the WordPress.org username. */
	const META_USERNAME = '_wpcpm_enr_username';

	/** Post meta: the track's key. */
	const META_TRACK = '_wpcpm_enr_track';

	/** Post meta: the track's own status words, as the base sends them. */
	const META_STATUS = '_wpcpm_enr_status';

	/** Post meta: the state, a key of `WPCPM_Enrollment_States::states()`. */
	const META_STATE = '_wpcpm_enr_state';

	/** Post meta: `1` while the state is current; no row once closed. */
	const META_CURRENT = '_wpcpm_enr_current';

	/** Post meta: the state an enrollment left when it closed. */
	const META_CLOSED_FROM = '_wpcpm_enr_closed_from';

	/** Post meta: why the student dropped out. */
	const META_REASON = '_wpcpm_enr_reason';

	/** Post meta: an Institutions record ID. */
	const META_INSTITUTION = '_wpcpm_enr_institution';

	/** Post meta: a mentor key. */
	const META_MENTOR = '_wpcpm_enr_mentor';

	/** Post meta: the tutor's name and address. */
	const META_TUTOR = '_wpcpm_enr_tutor';

	/** Post meta: the start date, Y-m-d. */
	const META_START = '_wpcpm_enr_start';

	/** Post meta: the end date, Y-m-d. */
	const META_END = '_wpcpm_enr_end';

	/** Post meta: the hours, as typed. */
	const META_HOURS = '_wpcpm_enr_hours';

	/** Post meta: the report answers, column name => value. */
	const META_ANSWERS = '_wpcpm_enr_answers';

	/** Post meta: the screenshots and files, column => list. */
	const META_FILES = '_wpcpm_enr_files';

	/** Post meta: when the report was last edited. */
	const META_EDITED = '_wpcpm_enr_edited';

	/** Post meta: the registration answers. */
	const META_REGISTRATION = '_wpcpm_enr_registration';

	/** Post meta: the accessibility needs, never in a view; never written in release 1. */
	const META_ACCESS = '_wpcpm_enr_access';

	/** Post meta: the graduation date, the day the code was given, and the code sealed. */
	const META_GRADUATION = '_wpcpm_enr_graduation';

	/** Post meta: the Graduate action's day. */
	const META_GRADUATES_ON = '_wpcpm_enr_graduates_on';

	/** Post meta: what the student left for after the program. */
	const META_ALUMNI = '_wpcpm_enr_alumni';

	/** Post meta: the Feedback row's answers. */
	const META_FEEDBACK = '_wpcpm_enr_feedback';

	/** Post meta: the help desk link. */
	const META_HELP_DESK = '_wpcpm_enr_help_desk';

	/** Post meta: the emails sent, email id => time and where. */
	const META_MAILED = '_wpcpm_enr_mailed';

	/** Post meta: the Airtable rows it came from, one row each, `<table>:<record ID>`; read-only. */
	const META_AIRTABLE = '_wpcpm_enr_airtable';

	/** Post meta: the fill's hash, `array( 'hash' => string, 'at' => int )`. */
	const META_SOURCE = '_wpcpm_enr_source';

	/** Every field by name, each under its meta key, in design 3.2's order. */
	const FIELDS = array(
		'key'          => self::META_KEY,
		'name'         => self::META_NAME,
		'email'        => self::META_EMAIL,
		'username'     => self::META_USERNAME,
		'track'        => self::META_TRACK,
		'status'       => self::META_STATUS,
		'state'        => self::META_STATE,
		'current'      => self::META_CURRENT,
		'closed_from'  => self::META_CLOSED_FROM,
		'reason'       => self::META_REASON,
		'institution'  => self::META_INSTITUTION,
		'mentor'       => self::META_MENTOR,
		'tutor'        => self::META_TUTOR,
		'start'        => self::META_START,
		'end'          => self::META_END,
		'hours'        => self::META_HOURS,
		'answers'      => self::META_ANSWERS,
		'files'        => self::META_FILES,
		'edited'       => self::META_EDITED,
		'registration' => self::META_REGISTRATION,
		'access'       => self::META_ACCESS,
		'graduation'   => self::META_GRADUATION,
		'graduates_on' => self::META_GRADUATES_ON,
		'alumni'       => self::META_ALUMNI,
		'feedback'     => self::META_FEEDBACK,
		'help_desk'    => self::META_HELP_DESK,
		'mailed'       => self::META_MAILED,
		'airtable'     => self::META_AIRTABLE,
		'source'       => self::META_SOURCE,
	);

	/** The person's lock: this prefix and the account's ID, or a hash of the address for a person with no account. */
	const LOCK_PREFIX = 'wpcpm_person_';

	/** How long the person's lock is held, in seconds. */
	const LOCK_TTL = 30;

	/** The statuses an enrollment is read in. */
	const READ_STATUSES = array( 'private' );

	/** Every status an enrollment can have: read, and removed (`WPCPM_People_Keys::STATUS_REMOVED`). */
	const ALL_STATUSES = array( 'private', WPCPM_People_Keys::STATUS_REMOVED );

	/** The Airtable tables an enrollment keeps a row ID of, in the order they are written. */
	private const AIRTABLE_TABLES = array( 'students', 'reports', 'feedback' );

	/** An Airtable record ID, as kept in `META_AIRTABLE`. */
	private const RECORD_ID_PATTERN = '/^rec[A-Za-z0-9]{14}\z/';

	/** Fields `insert()` never writes as given: the stamp is the fill's, `current` follows the state, the access needs are release 2's. */
	private const NOT_WRITTEN = array( 'key', 'current', 'access', 'airtable', 'source' );

	/** Fields only a move writes (`WPCPM_Enrollment_States::move()`, A6): `patch()` refuses them. */
	private const MOVED_ONLY = array( 'state', 'current', 'closed_from' );

	/** Fields `patch()` never writes: the key is fixed at its first write, the Airtable rows are read-only, the stamp is the fill's, the access needs are release 2's. */
	private const NOT_PATCHED = array( 'key', 'airtable', 'source', 'access' );

	/**
	 * The fields a patch may write whose values are personal: their history row records only that they changed,
	 * never a value, since no export or erase tool reaches the audit log (the controller's ruling of A6's review).
	 * With `HISTORY_FROM_TO`, every field a patch may write is in exactly one list (bin/test-enrollments.php pins it).
	 */
	private const HISTORY_CHANGED_ONLY = array( 'name', 'email', 'username', 'tutor', 'answers', 'files', 'registration', 'alumni', 'feedback', 'graduation', 'mailed', 'reason', 'help_desk' );

	/** The fields a patch may write whose history row keeps the value before and after. */
	private const HISTORY_FROM_TO = array( 'mentor', 'track', 'status', 'institution', 'start', 'end', 'hours', 'edited', 'graduates_on' );

	/** Fields that hold an array: `get()` answers `array()` for one never written, '' for any other field. */
	private const ARRAY_FIELDS = array( 'tutor', 'answers', 'files', 'registration', 'graduation', 'alumni', 'feedback', 'mailed', 'source' );

	/**
	 * Hooks. Called from `wpcpm_bootstrap()`.
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
		add_action( 'init', array( __CLASS__, 'register_post_status' ) );
	}

	/**
	 * Register the post type: invisible everywhere. The only way to read or write an enrollment is this class.
	 */
	public static function register_post_type(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Enrollments', 'wpcredits-program-manager' ),
					'singular_name' => __( 'Enrollment', 'wpcredits-program-manager' ),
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
				// The account is the post's author: deleting the account never deletes the enrollment.
				'delete_with_user'    => false,
				'supports'            => array( 'title' ),
				// A capability pair nobody is granted, so no role reaches an enrollment through a generic post screen.
				'capability_type'     => array( 'wpcpm_enrollment', 'wpcpm_enrollments' ),
				'map_meta_cap'        => true,
			)
		);
	}

	/**
	 * Register the status a removed enrollment, mentor record or note is given. WordPress's trash schedule never
	 * touches it, since it is not `trash`, and no list, search or screen shows it.
	 */
	public static function register_post_status(): void {
		register_post_status(
			WPCPM_People_Keys::STATUS_REMOVED,
			array(
				'public'                    => false,
				'internal'                  => true,
				'exclude_from_search'       => true,
				'show_in_admin_all_list'    => false,
				'show_in_admin_status_list' => false,
			)
		);
	}

	/**
	 * Make an enrollment.
	 *
	 * Writes every field it is given under its meta key, the key last, so a post whose writes are cut short has no key
	 * and is taken up again by the next insert of the same key. A field not given is not written. `current` is not
	 * taken as given: it is `1` at a current state and not written at a closed one. A `source` given is not written
	 * (it is the fill's stamp), nor `access` (release 2's). `airtable` writes one row for each of the three tables
	 * whose value is a record ID; anything else in it is left out.
	 *
	 * **One current enrollment per person.** An enrollment at a current state is refused (`wpcpm_enr_current`) while
	 * the person holds another current one (`current_of()`): the account's, or, for `user_id` 0, the address's. A
	 * removed enrollment is never the current one. A person with neither an account nor an address is found by
	 * nobody, so nothing is refused for them. Closed enrollments are taken in any number.
	 *
	 * **Under the person's lock**, taken here (`with_lock()`), so two inserts for one person at once cannot both pass
	 * the rule: the second is refused with `wpcpm_person_locked` and writes nothing. The lock is not re-entrant, so no
	 * caller holding the same person's lock may call this. A field refused before the lock takes no lock.
	 *
	 * @param array $fields Field names of `FIELDS` with their values, plus `user_id` (the account, 0 for a person
	 *                      held by address). `key` is required and must pass `WPCPM_People_Keys::is_enrollment_key()`
	 *                      as given; `state` is required and must be a state of `WPCPM_Enrollment_States`; `email` is
	 *                      kept trimmed and lowercased; `airtable` is `array( 'students' => rec|'', 'reports' =>
	 *                      rec|'', 'feedback' => rec|'' )`.
	 * @param int   $actor  Who makes it, 0 for the system. Not written by this release's insert.
	 * @return int|WP_Error The post ID, or why it was refused: `wpcpm_enr_key`, `wpcpm_enr_field`, `wpcpm_enr_state`,
	 *                      `wpcpm_enr_exists`, `wpcpm_enr_current`, `wpcpm_person_locked`, or `wpcpm_enr_write` when
	 *                      the database refuses a write. An `email` that is not a string, and a `mentor` that is
	 *                      neither '' nor a key `WPCPM_People_Keys::is_mentor_key()` takes, are `wpcpm_enr_field`.
	 */
	public static function insert( array $fields, $actor = 0 ) {
		unset( $actor );

		$key = isset( $fields['key'] ) ? $fields['key'] : null;

		if ( ! WPCPM_People_Keys::is_enrollment_key( $key ) ) {
			return new WP_Error( 'wpcpm_enr_key', __( 'That is not an enrollment key.', 'wpcredits-program-manager' ) );
		}

		foreach ( $fields as $field => $value ) {
			if ( 'user_id' !== $field && ! isset( self::FIELDS[ $field ] ) ) {
				return self::no_field( $field );
			}

			// An object is no field's value: it would be stored serialized, and read back as something else.
			if ( self::holds_object( $value ) || ( 'email' === $field && ! is_string( $value ) ) || ! self::takes_mentor( $field, $value ) ) {
				return self::cannot_hold( $field );
			}
		}

		// The account: an ID of zero or more, as an integer or its digits. Anything else would file the enrollment
		// under an address, or under another account.
		$user_id = self::account_id( array_key_exists( 'user_id', $fields ) ? $fields['user_id'] : 0 );

		if ( null === $user_id ) {
			return self::cannot_hold( 'user_id' );
		}
		$state = isset( $fields['state'] ) ? $fields['state'] : null;

		if ( ! is_string( $state ) || ! array_key_exists( $state, WPCPM_Enrollment_States::states() ) ) {
			return self::not_a_state();
		}

		// A current enrollment has left no state; a closed one left a current state, or none recorded. Any other
		// closed-from could never be reopened.
		$closed_from = array_key_exists( 'closed_from', $fields ) ? $fields['closed_from'] : '';

		if ( WPCPM_Enrollment_States::is_current( $state ) ? '' !== $closed_from : ( '' !== $closed_from && ! in_array( $closed_from, WPCPM_Enrollment_States::current_states(), true ) ) ) {
			return self::not_a_state();
		}

		$email = isset( $fields['email'] ) && is_string( $fields['email'] ) ? self::address( $fields['email'] ) : '';

		return self::with_lock(
			$user_id,
			$email,
			static function () use ( $fields, $key, $user_id, $state, $email ) {
				return self::insert_locked( $fields, $key, $user_id, $state, $email );
			}
		);
	}

	/**
	 * The part of `insert()` made under the person's lock: the checks that read the record, then the writes.
	 *
	 * @param array  $fields  The fields, checked by `insert()`.
	 * @param string $key     The enrollment key.
	 * @param int    $user_id The account, 0 for a person held by address.
	 * @param string $state   The state, a state of `WPCPM_Enrollment_States`.
	 * @param string $email   The address, trimmed and lowercased, '' for none.
	 * @return int|WP_Error As `insert()`.
	 */
	private static function insert_locked( array $fields, $key, $user_id, $state, $email ) {
		if ( 0 !== self::find_by_key( $key, true ) ) {
			return self::exists();
		}

		$post_id = self::half_written( $key );

		// A removed post is never brought back: its key stays held.
		if ( 0 !== $post_id && 'private' !== get_post_status( $post_id ) ) {
			return self::exists();
		}

		// A post half written has no key, so it is never the current one counted here.
		if ( WPCPM_Enrollment_States::is_current( $state ) && 0 !== self::current_of( $user_id, $email ) ) {
			return new WP_Error( 'wpcpm_enr_current', __( 'This student already has a current enrollment. Close it first, or change its track.', 'wpcredits-program-manager' ) );
		}

		if ( 0 === $post_id ) {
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
		} else {
			// The rows an earlier attempt left go first, so this insert's fields are the post's whole record.
			foreach ( self::FIELDS as $meta_key ) {
				delete_post_meta( $post_id, $meta_key );
			}

			if ( (int) get_post( $post_id )->post_author !== $user_id ) {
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
		}

		$metas = array();

		foreach ( self::FIELDS as $field => $meta_key ) {
			if ( in_array( $field, self::NOT_WRITTEN, true ) || ! array_key_exists( $field, $fields ) ) {
				continue;
			}

			$value = $fields[ $field ];

			if ( 'email' === $field && is_string( $value ) ) {
				$value = self::address( $value );
			}

			$metas[ $meta_key ] = $value;
		}

		if ( WPCPM_Enrollment_States::is_current( $state ) ) {
			$metas[ self::META_CURRENT ] = '1';
		}

		foreach ( $metas as $meta_key => $value ) {
			if ( ! self::write_meta( $post_id, $meta_key, $value ) ) {
				return self::write_refused();
			}
		}

		$airtable = isset( $fields['airtable'] ) && is_array( $fields['airtable'] ) ? $fields['airtable'] : array();

		foreach ( self::AIRTABLE_TABLES as $table ) {
			$record = isset( $airtable[ $table ] ) ? $airtable[ $table ] : '';

			if ( is_string( $record ) && 1 === preg_match( self::RECORD_ID_PATTERN, $record ) && ! add_post_meta( $post_id, self::META_AIRTABLE, $table . ':' . $record, false ) ) {
				return self::write_refused();
			}
		}

		// The key last: a post that has it was written whole.
		if ( ! self::write_meta( $post_id, self::META_KEY, $key ) ) {
			return self::write_refused();
		}

		return $post_id;
	}

	/**
	 * An enrollment, removed or not.
	 *
	 * @param mixed $post_id A post ID.
	 * @return array|null Every field by its name (a field never written as ''), `airtable` in the shape `insert()`
	 *                    takes, plus `post_id`, `user_id` (the post's author) and `removed`; null for a post that is
	 *                    not an enrollment, or one whose key was never written.
	 */
	public static function get( $post_id ): ?array {
		$post_id = is_numeric( $post_id ) ? (int) $post_id : 0;
		$post    = $post_id > 0 ? get_post( $post_id ) : null;

		if ( ! $post || self::POST_TYPE !== $post->post_type || ! in_array( $post->post_status, self::ALL_STATUSES, true ) ) {
			return null;
		}

		$record = array();

		foreach ( self::FIELDS as $field => $meta_key ) {
			$record[ $field ] = 'airtable' === $field ? self::airtable_of( $post_id ) : get_post_meta( $post_id, $meta_key, true );

			if ( '' === $record[ $field ] && in_array( $field, self::ARRAY_FIELDS, true ) ) {
				$record[ $field ] = array();
			}
		}

		if ( ! WPCPM_People_Keys::is_enrollment_key( $record['key'] ) ) {
			return null;
		}

		$record['post_id'] = $post_id;
		$record['user_id'] = (int) $post->post_author;
		$record['removed'] = WPCPM_People_Keys::STATUS_REMOVED === $post->post_status;

		return $record;
	}

	/**
	 * The enrollment of a key: by its own key first, then by a Students Reports ID it came from, then by a Students ID.
	 *
	 * @param mixed $key          An enrollment key or an old Airtable ID, as stored (not trimmed).
	 * @param bool  $with_removed Whether a removed enrollment is found too.
	 * @return int The post ID, 0 for none.
	 */
	public static function find_by_key( $key, $with_removed = false ): int {
		if ( ! WPCPM_People_Keys::is_enrollment_key( $key ) ) {
			return 0;
		}

		$statuses = $with_removed ? self::ALL_STATUSES : self::READ_STATUSES;

		foreach ( array( array( self::META_KEY, $key ), array( self::META_AIRTABLE, 'reports:' . $key ), array( self::META_AIRTABLE, 'students:' . $key ) ) as $pair ) {
			$ids = get_posts(
				array(
					'post_type'        => self::POST_TYPE,
					'post_status'      => $statuses,
					'meta_key'         => $pair[0],
					'meta_value'       => $pair[1],
					'fields'           => 'ids',
					'numberposts'      => -1,
					'orderby'          => 'ID',
					'order'            => 'ASC',
					'suppress_filters' => true,
				)
			);

			// The database compares a meta value without regard to letter case, and a key is case-sensitive: only a
			// row holding the value exactly counts, and only on a post whose key was written.
			foreach ( (array) $ids as $id ) {
				$id = (int) $id;

				if ( in_array( $pair[1], get_post_meta( $id, $pair[0], false ), true ) && WPCPM_People_Keys::is_enrollment_key( get_post_meta( $id, self::META_KEY, true ) ) ) {
					return $id;
				}
			}
		}

		return 0;
	}

	/**
	 * A person's enrollments, held by their account.
	 *
	 * Found by the post's author alone: nothing here checks that the account still exists. An account deleted through
	 * WordPress's own screen leaves its enrollments with an author that is gone, and they are found under that author
	 * ID like any other; with "Attribute all content to", core moves them to the other account, and they are that
	 * account's from then on (plan section 11, item 38). A removed enrollment, and a post whose key was never written,
	 * is in no answer.
	 *
	 * @param mixed $user_id An account's ID, as an integer or its digits.
	 * @return int[] Post IDs, by start date ascending, an enrollment with no start date after every dated one, then by
	 *               post ID; `array()` for 0 (a person with no account is found by `by_email()`) and for anything that
	 *               is no account's ID.
	 */
	public static function by_person( $user_id ): array {
		$user_id = self::account_id( $user_id );

		if ( null === $user_id || 0 === $user_id ) {
			return array();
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

		$found = array();

		self::prime( (array) $ids );

		foreach ( (array) $ids as $id ) {
			$post = get_post( (int) $id );

			if ( $post && (int) $post->post_author === $user_id && self::has_key( (int) $id ) ) {
				$found[] = (int) $id;
			}
		}

		return self::in_order( $found );
	}

	/**
	 * The enrollments held by an address with no account (`post_author` 0). An account's enrollment that carries the
	 * same address is the account's, never listed here.
	 *
	 * @param mixed $email An address; trimmed and lowercased, as it is stored, before it is looked up.
	 * @return int[] Post IDs, in `by_person()`'s order; `array()` for no address. A removed enrollment is in no answer.
	 */
	public static function by_email( $email ): array {
		$email = is_string( $email ) ? self::address( $email ) : '';

		if ( '' === $email ) {
			return array();
		}

		$ids = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => self::READ_STATUSES,
				// An author of 0 filters nothing in a query, so the posts of no account are asked for by author__in.
				'author__in'       => array( 0 ),
				'meta_key'         => self::META_EMAIL,
				'meta_value'       => $email,
				'fields'           => 'ids',
				'numberposts'      => -1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
			)
		);

		$found = array();

		self::prime( (array) $ids );

		// The database compares a meta value without regard to letter case or accents: only the address stored
		// exactly counts.
		foreach ( (array) $ids as $id ) {
			$post = get_post( (int) $id );

			if ( $post && 0 === (int) $post->post_author && get_post_meta( (int) $id, self::META_EMAIL, true ) === $email && self::has_key( (int) $id ) ) {
				$found[] = (int) $id;
			}
		}

		return self::in_order( $found );
	}

	/**
	 * A person's current enrollment: the one at a current state of `WPCPM_Enrollment_States`.
	 *
	 * An account's is found by the account alone (`by_person()`), whatever address is given beside it; a person with
	 * no account by the address (`by_email()`). As `by_person()`, nothing here checks that the account still exists:
	 * a post whose author is no account any more is found under that author ID (item 38). A removed enrollment is
	 * never the current one (item 14). Should a person hold more than one at a current state, which no writer of this
	 * class allows, the first in `by_person()`'s order is answered.
	 *
	 * @param mixed  $user_id An account's ID, 0 for a person held by address.
	 * @param string $email   The address of a person with no account; read only when `$user_id` is 0.
	 * @return int The post ID, 0 for none.
	 */
	public static function current_of( $user_id, $email = '' ): int {
		$user_id = self::account_id( $user_id );

		if ( null === $user_id ) {
			return 0;
		}

		foreach ( $user_id > 0 ? self::by_person( $user_id ) : self::by_email( $email ) as $id ) {
			if ( WPCPM_Enrollment_States::is_current( get_post_meta( $id, self::META_STATE, true ) ) ) {
				return $id;
			}
		}

		return 0;
	}

	/**
	 * The name of a person's lock: `LOCK_PREFIX` and the account's ID, or, for a person with no account,
	 * `LOCK_PREFIX` and the first 32 hex characters of the sha256 of the address, trimmed and lowercased as it is
	 * stored, so one address in any letter case is one person.
	 *
	 * @param mixed  $user_id An account's ID, 0 (or anything that is no account's ID) for a person held by address.
	 * @param string $email   The address; read only when there is no account.
	 * @return string
	 */
	public static function lock_name( $user_id, $email = '' ): string {
		$user_id = self::account_id( $user_id );

		if ( null !== $user_id && $user_id > 0 ) {
			return self::LOCK_PREFIX . $user_id;
		}

		return self::LOCK_PREFIX . substr( hash( 'sha256', is_string( $email ) ? self::address( $email ) : '' ), 0, 32 );
	}

	/**
	 * Run work under a person's lock, held `LOCK_TTL` seconds at most.
	 *
	 * The lock is let go after the work, in a `finally`, so an exception the work throws lets it go too and then goes
	 * on to the caller. `WPCPM_Lock` is not re-entrant: work that asks for the same person's lock again, `insert()`
	 * and `patch()` among it, is refused.
	 *
	 * @param mixed    $user_id An account's ID, 0 for a person held by address.
	 * @param string   $email   The address of a person with no account.
	 * @param callable $work    Called with no arguments.
	 * @return mixed What `$work` returns, or `wpcpm_person_locked` while somebody else holds the lock.
	 */
	public static function with_lock( $user_id, $email, callable $work ) {
		$name  = self::lock_name( $user_id, $email );
		$token = WPCPM_Lock::take( $name, self::LOCK_TTL );

		if ( '' === $token ) {
			return new WP_Error( 'wpcpm_person_locked', __( 'Somebody else is changing this student\'s record. Try again in a minute.', 'wpcredits-program-manager' ) );
		}

		try {
			return $work();
		} finally {
			WPCPM_Lock::release( $name, $token );
		}
	}

	/**
	 * Change fields of an enrollment other than its state.
	 *
	 * Takes the person's lock itself (the post's author, or its stored address for a person with no account), reads
	 * the enrollment again under it, and writes only the fields whose value changes, in the order of `FIELDS`. The
	 * address is kept trimmed and lowercased. A change of the address of a person with no account is the new
	 * address's person's change too: it waits for that lock as well, and a current enrollment is refused
	 * (`wpcpm_enr_current`) when the new address holds a current one. Once the lock is let go, fires
	 * `wpcpm_enrollment_changed` once when anything changed. When the database refuses a write part way, the fields
	 * written before it stay written and are announced, and the refusal is answered, carrying them as its data
	 * (`array( 'changes' => ... )`, in the shape of a whole patch's answer). An address is a string, and a person
	 * with no account keeps one: emptying it is refused (`wpcpm_enr_field`), since nobody could find them again. A
	 * mentor is '' or a key `WPCPM_People_Keys::is_mentor_key()` takes as given; anything else is refused
	 * (`wpcpm_enr_field`), since the history's sentence would print it as given.
	 *
	 * @param mixed  $post_id An enrollment's post ID.
	 * @param array  $changes Field name => new value. `state`, `current` and `closed_from` move only through
	 *                        `WPCPM_Enrollment_States::move()`.
	 * @param mixed  $actor   Who changes it, 0 for the system; passed to the action as an integer.
	 * @param string $ground  The audit's ground the change is made on; the history row's (task A6).
	 * @return array|WP_Error Field => `array( 'from' => mixed, 'to' => mixed )`, each as `get()` reads it, `array()`
	 *                        when nothing changed; or why nothing was changed: `wpcpm_enr_use_move`,
	 *                        `wpcpm_enr_field`, `wpcpm_enr_unknown`, `wpcpm_enr_removed`, `wpcpm_enr_current`,
	 *                        `wpcpm_person_locked`, `wpcpm_audit_ground` (a ground no history row can carry),
	 *                        `wpcpm_move_ground` (an actor that is no whole number of zero or more), both refused
	 *                        before anything; or `wpcpm_enr_write`, its data `array( 'changes' => ... )`: what stayed
	 *                        written when a write was refused part way, or `array()` when the history row was
	 *                        refused and every field was put back (what the database would not put back stays,
	 *                        and is carried and announced).
	 */
	public static function patch( $post_id, array $changes, $actor, $ground ) {
		// An actor read as 0 would be the system's: one that is no whole number of zero or more is nobody's change.
		if ( null === self::account_id( $actor ) ) {
			return new WP_Error( 'wpcpm_move_ground', __( 'That change is not yours to make.', 'wpcredits-program-manager' ) );
		}

		// The history row carries the ground: one no row can carry would leave a change nobody could account for.
		if ( ! is_string( $ground ) || ! in_array( $ground, WPCPM_Institution_Audit::grounds(), true ) ) {
			return new WP_Error( 'wpcpm_audit_ground', __( 'An audit row needs the ground the action was allowed on.', 'wpcredits-program-manager' ) );
		}

		foreach ( array_keys( $changes ) as $field ) {
			if ( in_array( $field, self::MOVED_ONLY, true ) ) {
				return new WP_Error( 'wpcpm_enr_use_move', __( 'Change the state with a move.', 'wpcredits-program-manager' ) );
			}
		}

		foreach ( $changes as $field => $value ) {
			if ( ! isset( self::FIELDS[ $field ] ) ) {
				return self::no_field( $field );
			}

			if ( in_array( $field, self::NOT_PATCHED, true ) || self::holds_object( $value ) || ( 'email' === $field && ! is_string( $value ) ) || ! self::takes_mentor( $field, $value ) ) {
				return self::cannot_hold( $field );
			}
		}

		$record = self::get( $post_id );

		if ( null === $record ) {
			return self::unknown();
		}

		if ( $record['removed'] ) {
			return self::removed();
		}

		$lock   = self::lock_name( $record['user_id'], is_string( $record['email'] ) ? $record['email'] : '' );
		$result = self::with_lock(
			$record['user_id'],
			is_string( $record['email'] ) ? $record['email'] : '',
			static function () use ( $record, $changes, $lock, $actor, $ground ) {
				return self::patch_locked( $record['post_id'], $changes, $lock, (int) $actor, $ground );
			}
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( array() !== $result['changes'] ) {
			do_action( 'wpcpm_enrollment_changed', $result['key'], $result['changes'], (int) $actor );
		}

		return null === $result['error'] ? $result['changes'] : $result['error'];
	}

	/**
	 * The fill's writer: make or write an enrollment by the fill's hash (task A15a).
	 *
	 * **Takes no lock.** Its caller, `WPCPM_People_Fill::apply()`, holds the person's lock around it (and, for a change
	 * of the account or the address, both persons' locks; for a new post, the fill's own lock too), since `WPCPM_Lock`
	 * is not re-entrant. **Fires no action of this plugin** (WordPress's own hooks of a post write run as they always
	 * do): a fill is not a move, so no view, email or account of the plugin reacts to it.
	 *
	 * **By hash.** With the stored hash equal to `$hash`, and the account given the one the post already names, it
	 * writes nothing at all and answers `written` false. A changed account is written even under the same hash
	 * (section 11, item 16), and so are other `files` under the same hash. Otherwise only the fields whose value
	 * changes are written, each as `get()` would read it, then the stamp (`source`: the hash given, the digest of the
	 * files written, item 117, and the time). The stamp of an existing post is cleared before its first write and the
	 * new one written after the history row, so a request cut short mid-write leaves the post with no stamp: the next
	 * fill writes it again, and its row names every field it holds.
	 *
	 * **Every field it is given, and no other.** An omitted field is never cleared (item 15). `state`, `current` and
	 * `closed_from` are written as Airtable says, Airtable being in charge: `current` follows the state (`1` at a
	 * current state, no row at a closed one), `closed_from` is '' at a current state (no row) and, at a closed state,
	 * a current state, design 3.2's Enrolled (Waiting for a decision for Spam) when none is given (item 35). `access`
	 * is never written in release 1; a `source` given is the stamp's own and ignored. `airtable` holds exactly the rows
	 * given, one per table whose value is a record ID, never doubled; a table given '' holds none, and a malformed ID
	 * is dropped, counted, and leaves that table's stored row as it was (item 34).
	 *
	 * **The key is fixed at its first write** (item 33): a post that holds a key keeps it, whatever key the fields
	 * name, so the caller that found the post by an old Students or Students Reports ID passes its `$post_id`. A new
	 * post's key is written last of the record, and the stamp after it; a post half written (its title the key, no key
	 * meta) is taken up again, its leftover rows deleted first, and written whole whatever its stamp says.
	 *
	 * **A removed enrollment counts as gone** (item 14): a fill of its key writes nothing and answers `written` false.
	 *
	 * **One current enrollment per person.** A current state is refused (`wpcpm_enr_current`) while the person (the
	 * account, else the address) holds another current one; and a current enrollment is never made for nobody, with
	 * neither an account nor an address (item 43, `wpcpm_enr_field` on `email`).
	 *
	 * **A change is in the history or it did not happen** (item 47). Each fill that writes a field or the account
	 * writes one `enrollment_filled` row, actor 0 on the `system` ground, its data the names of the fields written and
	 * no value (item 48). When the log refuses the row, every meta row and the author are put back as they were, a new
	 * post is left with no meta at all to be taken up by its title, and the answer is `wpcpm_enr_write`. A stamp
	 * rewritten with no field changed is the fill's own bookkeeping: it writes no row and answers `written` false.
	 *
	 * @param array  $fields  Field names of `FIELDS` with their values, plus `user_id` (the account, 0 for a person
	 *                        held by address), as `insert()` takes them. `key` is required; `state` is required for a
	 *                        new post.
	 * @param string $hash    The fill's hash of the unit.
	 * @param int    $post_id The enrollment's post when the caller found it, else 0 to find it by key.
	 * @return array|WP_Error `array( 'post_id' => int, 'written' => bool, 'dropped' => int )`, `dropped` the malformed
	 *                        Airtable IDs left out; or why nothing was written: `wpcpm_enr_key`, `wpcpm_enr_field`,
	 *                        `wpcpm_enr_state`, `wpcpm_enr_unknown` (a post given that is no enrollment, or another
	 *                        key's half-written post), `wpcpm_enr_current`, or `wpcpm_enr_write` (the database refused
	 *                        a write, or the log its row; what was written is put back).
	 */
	public static function fill( array $fields, $hash, $post_id = 0 ) {
		$key = isset( $fields['key'] ) ? $fields['key'] : null;

		if ( ! WPCPM_People_Keys::is_enrollment_key( $key ) ) {
			return new WP_Error( 'wpcpm_enr_key', __( 'That is not an enrollment key.', 'wpcredits-program-manager' ) );
		}

		foreach ( $fields as $field => $value ) {
			if ( 'user_id' !== $field && ! isset( self::FIELDS[ $field ] ) ) {
				return self::no_field( $field );
			}

			if ( 'access' === $field || self::holds_object( $value ) || ( 'email' === $field && ! is_string( $value ) ) || ( 'airtable' === $field && ! is_array( $value ) ) || ! self::takes_mentor( $field, $value ) ) {
				return self::cannot_hold( $field );
			}
		}

		$has_user = array_key_exists( 'user_id', $fields );
		$user_id  = self::account_id( $has_user ? $fields['user_id'] : 0 );

		if ( null === $user_id ) {
			return self::cannot_hold( 'user_id' );
		}

		$hash    = is_scalar( $hash ) ? (string) $hash : '';
		$post_id = is_numeric( $post_id ) ? (int) $post_id : 0;
		$half    = false;

		if ( $post_id > 0 ) {
			$post       = get_post( $post_id );
			$stored_key = $post ? (string) get_post_meta( $post_id, self::META_KEY, true ) : '';

			if ( ! $post || self::POST_TYPE !== $post->post_type || ! in_array( $post->post_status, self::ALL_STATUSES, true ) || ( '' === $stored_key && $post->post_title !== $key ) ) {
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

		$is_new = 0 === $post_id || $half;
		$stored = $is_new ? null : self::get( $post_id );

		if ( ! $is_new && null === $stored ) {
			return self::unknown();
		}

		// A removed enrollment is never written again nor brought back: its key stays held, and it counts as gone.
		if ( ( null !== $stored && $stored['removed'] ) || ( $half && WPCPM_People_Keys::STATUS_REMOVED === get_post_status( $post_id ) ) ) {
			return self::filled( $post_id, false, 0 );
		}

		$author = $has_user ? $user_id : ( null !== $stored ? $stored['user_id'] : 0 );

		// The files' digest, kept beside the hash (section 11, item 117): the files given, else the stored digest.
		$stored_files = null !== $stored && is_array( $stored['source'] ) && isset( $stored['source']['files'] ) ? (string) $stored['source']['files'] : '';
		$files        = array_key_exists( 'files', $fields ) ? self::files_digest( $fields['files'] ) : $stored_files;

		if ( null !== $stored && $author === $stored['user_id'] && is_array( $stored['source'] ) && isset( $stored['source']['hash'] ) && (string) $stored['source']['hash'] === $hash && $stored_files === $files ) {
			return self::filled( $post_id, false, 0 );
		}

		$state = array_key_exists( 'state', $fields ) ? $fields['state'] : ( null !== $stored ? $stored['state'] : null );

		if ( ! is_string( $state ) || ! array_key_exists( $state, WPCPM_Enrollment_States::states() ) ) {
			return self::not_a_state();
		}

		$open        = WPCPM_Enrollment_States::is_current( $state );
		$closed_from = array_key_exists( 'closed_from', $fields ) ? $fields['closed_from'] : ( null !== $stored ? $stored['closed_from'] : '' );
		$closed_from = is_scalar( $closed_from ) ? (string) $closed_from : '';

		if ( $open ) {
			$closed_from = '';
		} elseif ( '' === $closed_from ) {
			$closed_from = WPCPM_Enrollment_States::SPAM === $state ? WPCPM_Enrollment_States::REGISTERED : WPCPM_Enrollment_States::ENROLLED;
		} elseif ( ! in_array( $closed_from, WPCPM_Enrollment_States::current_states(), true ) ) {
			return self::not_a_state();
		}

		$email = array_key_exists( 'email', $fields ) ? self::address( $fields['email'] ) : ( null !== $stored && is_string( $stored['email'] ) ? $stored['email'] : '' );

		if ( $open && 0 === $author && '' === $email ) {
			return self::cannot_hold( 'email' );
		}

		if ( $open ) {
			$holder = self::current_of( $author, $email );

			if ( 0 !== $holder && $holder !== $post_id ) {
				return new WP_Error( 'wpcpm_enr_current', __( 'This student already has a current enrollment. Close it first, or change its track.', 'wpcredits-program-manager' ) );
			}
		}

		// What each meta key is to hold: the fields given, the state's two derived ones, '' or null for no row.
		$want = array();

		foreach ( self::FIELDS as $field => $meta_key ) {
			if ( in_array( $field, array( 'key', 'current', 'closed_from', 'airtable', 'source' ), true ) || ! array_key_exists( $field, $fields ) ) {
				continue;
			}

			$want[ $field ] = 'email' === $field ? $email : $fields[ $field ];
		}

		$want['current']     = $open ? '1' : null;
		$want['closed_from'] = $open ? null : $closed_from;

		list( $rows, $dropped ) = self::airtable_rows( array_key_exists( 'airtable', $fields ) ? $fields['airtable'] : null, $is_new ? array() : (array) get_post_meta( $post_id, self::META_AIRTABLE, false ) );

		// A post that holds a key and no stamp was cut short or put back part way: what it holds is not known to the
		// history, so its row names every field it holds, whatever differs now (section 11, item 121).
		$unstamped = null !== $stored && ! ( is_array( $stored['source'] ) && isset( $stored['source']['hash'] ) );

		return self::fill_write( $post_id, $is_new, $half, $key, $author, $want, $rows, array( $hash, $files ), $dropped, $unstamped );
	}

	/**
	 * Remove an enrollment, on an Administrator's command only: its post moves to `WPCPM_People_Keys::STATUS_REMOVED`.
	 * Nothing is deleted, and no other part of it changes (task A15a).
	 *
	 * Under the person's lock, read again there. One `enrollment_changed` history row is written, its data
	 * `array( 'removed' => true )`, on the `system` ground for actor 0 (the command's) and the `manager` ground for an
	 * Administrator; when the log refuses it, the status is put back and the answer is `wpcpm_enr_write`, its data
	 * `array( 'removed' => true )` when even the put-back was refused and the enrollment stayed removed. No action of
	 * this plugin is fired. An enrollment already removed answers true and writes nothing. The caller passes the
	 * operator's account ID and has checked the operator's capability: nothing here asks who is signed in.
	 *
	 * @param mixed $key   An enrollment key or an old Airtable ID it came from, as `find_by_key()` takes it.
	 * @param mixed $actor The operator's account ID, 0 for the system; a whole number of zero or more.
	 * @return true|WP_Error True; or `wpcpm_move_ground` (an actor that is no whole number of zero or more),
	 *                       `wpcpm_enr_unknown` (no enrollment holds the key), `wpcpm_person_locked`, or
	 *                       `wpcpm_enr_write`.
	 */
	public static function remove( $key, $actor ) {
		$actor = self::account_id( $actor );

		if ( null === $actor ) {
			return new WP_Error( 'wpcpm_move_ground', __( 'That change is not yours to make.', 'wpcredits-program-manager' ) );
		}

		$record = self::get( self::find_by_key( $key, true ) );

		if ( null === $record ) {
			return self::unknown();
		}

		if ( $record['removed'] ) {
			return true;
		}

		return self::with_lock(
			$record['user_id'],
			is_string( $record['email'] ) ? $record['email'] : '',
			static function () use ( $record, $actor ) {
				$post_id = $record['post_id'];

				if ( WPCPM_People_Keys::STATUS_REMOVED === get_post_status( $post_id ) ) {
					return true;
				}

				if ( ! self::set_status( $post_id, WPCPM_People_Keys::STATUS_REMOVED ) ) {
					return self::write_refused();
				}

				$row = WPCPM_Institution_Audit::record_enrollment(
					array(
						'kind'       => WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED,
						'enrollment' => $record['key'],
						'subject'    => $record['key'],
						'actor'      => $actor,
						'ground'     => 0 === $actor ? WPCPM_Institution_Audit::GROUND_SYSTEM : WPCPM_Institution_Audit::GROUND_MANAGER,
						'evidence'   => WPCPM_Institution_Audit::EVIDENCE_LIVE,
						'message'    => __( 'Removed from the site\'s record.', 'wpcredits-program-manager' ),
						'data'       => array( 'removed' => true ),
					)
				);

				// A removal the history cannot hold did not happen: the post is put back where it was. When even that is
				// refused, the answer says the enrollment stayed removed.
				if ( is_wp_error( $row ) ) {
					return self::set_status( $post_id, 'private' ) ? self::write_refused() : self::write_refused( array( 'removed' => true ) );
				}

				return true;
			}
		);
	}

	/**
	 * Delete every enrollment at both statuses, with its meta, a half-written one included. Uninstall only.
	 *
	 * @return int How many enrollments were deleted.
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
	 * The part of `fill()` that writes: the post, the author, the fields that change, the Airtable rows, the key of a
	 * new post, the stamp, then the history row; everything put back when a write or the row is refused.
	 *
	 * @param int    $post_id The post, 0 for a new one.
	 * @param bool   $is_new  Whether the record is written whole: a new post, or one half written.
	 * @param bool   $half    Whether the post was half written, its leftover rows deleted first.
	 * @param string $key     The key a new post is given.
	 * @param int    $author  The account, 0 for a person held by address.
	 * @param array  $want    Field => the value to hold, null for no row.
	 * @param array  $rows    The `_wpcpm_enr_airtable` rows to hold, in order, or null to leave them.
	 * @param array  $hash    The stamp's two parts: the hash given, and the digest of the files written.
	 * @param int    $dropped   The malformed Airtable IDs left out.
	 * @param bool   $unstamped Whether the post holds a key and no stamp: its row names every field it holds.
	 * @return array|WP_Error As `fill()`.
	 */
	private static function fill_write( $post_id, $is_new, $half, $key, $author, array $want, $rows, $hash, $dropped, $unstamped = false ) {
		if ( 0 === $post_id ) {
			$post_id = wp_insert_post(
				wp_slash(
					array(
						'post_type'   => self::POST_TYPE,
						'post_status' => 'private',
						'post_title'  => $key,
						'post_author' => $author,
					)
				),
				true
			);

			if ( is_wp_error( $post_id ) || ! $post_id ) {
				return self::write_refused();
			}

			$post_id = (int) $post_id;
		} elseif ( $half ) {
			// The rows an earlier attempt left go first, so this fill's fields are the post's whole record.
			foreach ( self::FIELDS as $meta_key ) {
				delete_post_meta( $post_id, $meta_key );
			}
		}

		$before_author = (int) get_post( $post_id )->post_author;
		$before        = array(); // Meta key => the rows it held before this fill, for the put-back.
		$written       = array(); // The names of the fields written, in the order of FIELDS.

		// The stamp goes before the first write of an existing post, and the new one comes after the history row: a
		// request cut short anywhere between leaves no stamp, and the next fill writes the post with a row.
		if ( ! $is_new ) {
			$before[ self::META_SOURCE ] = (array) get_post_meta( $post_id, self::META_SOURCE, false );

			if ( array() !== $before[ self::META_SOURCE ] && ! delete_post_meta( $post_id, self::META_SOURCE ) ) {
				return self::write_refused();
			}
		}

		if ( $before_author !== $author ) {
			if ( ! self::set_author( $post_id, $author ) ) {
				return self::write_refused();
			}

			if ( ! $is_new ) {
				$written[] = 'user_id';
			}
		}

		$failed = false;

		foreach ( self::FIELDS as $field => $meta_key ) {
			if ( 'airtable' === $field && null !== $rows ) {
				$have = (array) get_post_meta( $post_id, $meta_key, false );

				if ( array_values( $have ) !== $rows ) {
					$before[ $meta_key ] = $have;

					if ( ! self::write_rows( $post_id, $meta_key, $have, $rows ) ) {
						$failed = true;
						break;
					}

					$written[] = $field;
				}

				continue;
			}

			if ( ! array_key_exists( $field, $want ) ) {
				continue;
			}

			$have = (array) get_post_meta( $post_id, $meta_key, false );
			$to   = $want[ $field ];

			// No row wanted: the field reads '' (or array() for an array field) once its rows are gone.
			if ( null === $to || ( ( '' === $to || array() === $to ) && array() === $have ) ) {
				if ( array() !== $have ) {
					$before[ $meta_key ] = $have;

					if ( ! ( delete_post_meta( $post_id, $meta_key ) || array() === get_post_meta( $post_id, $meta_key, false ) ) ) {
						$failed = true;
						break;
					}

					$written[] = $field;
				}

				continue;
			}

			if ( 1 === count( $have ) && self::as_read( $field, $have[0] ) === self::as_read( $field, $to ) ) {
				continue;
			}

			$before[ $meta_key ] = $have;

			if ( ! self::write_meta( $post_id, $meta_key, $to ) ) {
				$failed = true;
				break;
			}

			$written[] = $field;
		}

		// The key last of the record, so a post that holds it was written whole; the stamp after the history row, so a
		// post whose stamp is missing is written again.
		if ( ! $failed && $is_new ) {
			$before[ self::META_KEY ] = array();

			if ( self::write_meta( $post_id, self::META_KEY, $key ) ) {
				array_unshift( $written, 'key' );
			} else {
				$failed = true;
			}
		}

		if ( ! $failed && $unstamped ) {
			$held = array();

			foreach ( self::FIELDS as $field => $meta_key ) {
				$value = get_post_meta( $post_id, $meta_key, true );

				if ( ( array_key_exists( $field, $want ) || ( 'airtable' === $field && null !== $rows ) ) && '' !== $value && array() !== $value ) {
					$held[] = $field;
				}
			}

			$written = array_values( array_intersect( array_merge( array( 'user_id' ), array_keys( self::FIELDS ) ), array_merge( $written, $held ) ) );
		}

		if ( ! $failed && array() !== $written ) {
			$row = WPCPM_Institution_Audit::record_enrollment(
				array(
					'kind'       => WPCPM_Institution_Audit::KIND_ENROLLMENT_FILLED,
					'enrollment' => $is_new ? $key : (string) get_post_meta( $post_id, self::META_KEY, true ),
					'subject'    => $is_new ? $key : (string) get_post_meta( $post_id, self::META_KEY, true ),
					'actor'      => 0,
					'ground'     => WPCPM_Institution_Audit::GROUND_SYSTEM,
					'evidence'   => WPCPM_Institution_Audit::EVIDENCE_LIVE,
					'message'    => __( 'Filled from Airtable.', 'wpcredits-program-manager' ),
					'data'       => array( 'fields' => $written ),
				)
			);

			$failed = is_wp_error( $row );
		}

		// A change the history cannot hold did not happen (design 3.7): every row and the author go back as they were.
		if ( $failed ) {
			self::put_back_rows( $post_id, $before, $is_new, $before_author );

			return self::write_refused();
		}

		// The stamp last, after the history row. A stamp the database refuses leaves the post with none: what was
		// written is in the history, and the next fill writes the post again, with a row.
		self::write_meta(
			$post_id,
			self::META_SOURCE,
			array(
				'hash'  => (string) $hash[0],
				'files' => (string) $hash[1],
				'at'    => time(),
			)
		);

		return self::filled( $post_id, array() !== $written, $dropped );
	}

	/**
	 * The `_wpcpm_enr_airtable` rows a fill is to hold: one `<table>:<record ID>` per table given a record ID, in
	 * `AIRTABLE_TABLES`' order; a table given '' holds none; a table given a malformed ID keeps the row it holds.
	 *
	 * @param mixed $given The `airtable` field, null when it was not given.
	 * @param array $have  The rows the post holds.
	 * @return array array( rows or null to leave them, how many malformed IDs were dropped ).
	 */
	private static function airtable_rows( $given, array $have ): array {
		if ( null === $given ) {
			return array( null, 0 );
		}

		$rows    = array();
		$dropped = 0;

		foreach ( self::AIRTABLE_TABLES as $table ) {
			$record = isset( $given[ $table ] ) ? $given[ $table ] : '';

			if ( '' === $record ) {
				continue;
			}

			if ( is_string( $record ) && 1 === preg_match( self::RECORD_ID_PATTERN, $record ) ) {
				$rows[] = $table . ':' . $record;
				continue;
			}

			++$dropped;

			foreach ( $have as $row ) {
				if ( is_string( $row ) && 0 === strpos( $row, $table . ':' ) ) {
					$rows[] = $row;
					break;
				}
			}
		}

		// The rows kept in the order the post holds them, the new ones after, so an unchanged set reads as unchanged.
		$kept = array_values( array_intersect( array_map( 'strval', $have ), $rows ) );

		return array( array_values( array_unique( array_merge( $kept, $rows ) ) ), $dropped );
	}

	/**
	 * Make a meta key hold exactly these rows: the rows it holds that are not wanted go, the missing ones are added;
	 * rows that hold a duplicate all go, and the wanted ones are added once.
	 *
	 * @param int    $post_id  A post.
	 * @param string $meta_key A meta key of several rows.
	 * @param array  $have     The rows it holds.
	 * @param array  $rows     The rows it is to hold.
	 * @return bool Whether the database took every write.
	 */
	private static function write_rows( $post_id, $meta_key, array $have, array $rows ): bool {
		$have = array_map( 'strval', $have );

		// Rows that hold a duplicate are written again whole: every row goes and the wanted ones are added once, so a
		// post already doubled heals at its next fill (section 11, item 165).
		if ( count( array_unique( $have ) ) !== count( $have ) ) {
			if ( ! delete_post_meta( $post_id, $meta_key ) ) {
				return false;
			}

			foreach ( $rows as $row ) {
				if ( ! add_post_meta( $post_id, $meta_key, wp_slash( $row ), false ) ) {
					return false;
				}
			}

			return true;
		}

		foreach ( array_diff( $have, $rows ) as $row ) {
			if ( ! delete_post_meta( $post_id, $meta_key, wp_slash( $row ) ) ) {
				return false;
			}
		}

		foreach ( array_diff( $rows, $have ) as $row ) {
			if ( ! add_post_meta( $post_id, $meta_key, wp_slash( $row ), false ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Put back what a fill wrote (section 11, item 121): the stamp is cleared first, then every meta row it touched goes
	 * back to the rows it held and the author to the one it had, and the old stamp is written last, only when all of it
	 * came back. So a failure anywhere in the put-back leaves no stamp, and the next fill writes again, with a row. A
	 * post written whole is left with no meta at all, half written, to be taken up again by its title.
	 *
	 * @param int   $post_id A post.
	 * @param array $before  Meta key => the rows it held before.
	 * @param bool  $is_new  Whether the post was written whole.
	 * @param int   $author  The author it had.
	 */
	private static function put_back_rows( $post_id, array $before, $is_new, $author ): void {
		$stamp = isset( $before[ self::META_SOURCE ] ) ? $before[ self::META_SOURCE ] : (array) get_post_meta( $post_id, self::META_SOURCE, false );

		delete_post_meta( $post_id, self::META_SOURCE );

		if ( $is_new ) {
			foreach ( self::FIELDS as $meta_key ) {
				delete_post_meta( $post_id, $meta_key );
			}

			if ( (int) get_post( $post_id )->post_author !== $author ) {
				self::set_author( $post_id, $author );
			}

			return;
		}

		$whole = true;

		foreach ( array_reverse( $before, true ) as $meta_key => $rows ) {
			if ( self::META_SOURCE === $meta_key ) {
				continue;
			}

			// update_post_meta() with no previous value sets every row of the key: a key that can hold several rows, or
			// that holds several now, is deleted and its rows added again, so a put-back never multiplies a row (item 165).
			if ( 1 === count( $rows ) && self::META_AIRTABLE !== $meta_key && count( (array) get_post_meta( $post_id, $meta_key, false ) ) <= 1 ) {
				$whole = self::write_meta( $post_id, $meta_key, $rows[0] ) && $whole;
				continue;
			}

			delete_post_meta( $post_id, $meta_key );

			foreach ( $rows as $row ) {
				add_post_meta( $post_id, $meta_key, wp_slash( $row ), false );
			}

			$whole = array_values( (array) get_post_meta( $post_id, $meta_key, false ) ) === array_values( $rows ) && $whole;
		}

		if ( (int) get_post( $post_id )->post_author !== $author ) {
			$whole = self::set_author( $post_id, $author ) && $whole;
		}

		if ( $whole && 1 === count( $stamp ) ) {
			self::write_meta( $post_id, self::META_SOURCE, $stamp[0] );
		}
	}

	/**
	 * Give a post another author.
	 *
	 * @param int $post_id A post.
	 * @param int $author  The account, 0 for none.
	 * @return bool Whether the database took it.
	 */
	private static function set_author( $post_id, $author ): bool {
		$moved = wp_update_post(
			array(
				'ID'          => $post_id,
				'post_author' => $author,
			),
			true
		);

		return ! is_wp_error( $moved ) && (bool) $moved;
	}

	/**
	 * Give a post another status.
	 *
	 * @param int    $post_id A post.
	 * @param string $status  `private` or `WPCPM_People_Keys::STATUS_REMOVED`.
	 * @return bool Whether the database took it.
	 */
	private static function set_status( $post_id, $status ): bool {
		$moved = wp_update_post(
			array(
				'ID'          => $post_id,
				'post_status' => $status,
			),
			true
		);

		return ! is_wp_error( $moved ) && (bool) $moved;
	}

	/**
	 * The digest of an enrollment's files, kept in its stamp beside the fill's hash (section 11, item 117): '' for
	 * none. `WPCPM_People_Fill` digests the files it would hand over the same way, to know a unit unchanged.
	 *
	 * @param mixed $files Column => list of entries.
	 * @return string
	 */
	private static function files_digest( $files ): string {
		if ( ! is_array( $files ) || empty( $files ) ) {
			return '';
		}

		return hash( 'sha256', serialize( $files ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- A digest's input, never stored or read back.
	}

	/**
	 * `fill()`'s answer.
	 *
	 * @param int  $post_id The post.
	 * @param bool $written Whether a field or the account was written.
	 * @param int  $dropped The malformed Airtable IDs left out.
	 * @return array
	 */
	private static function filled( $post_id, $written, $dropped ): array {
		return array(
			'post_id' => (int) $post_id,
			'written' => (bool) $written,
			'dropped' => (int) $dropped,
		);
	}

	/**
	 * The part of `patch()` made under the person's lock: the enrollment read again, what changes, the writes.
	 *
	 * @param int    $post_id An enrollment's post ID.
	 * @param array  $changes The changes, checked by `patch()`.
	 * @param string $lock    The name of the lock held.
	 * @param int    $actor   Who changes it, 0 for the system.
	 * @param string $ground  The audit's ground, checked by `patch()`.
	 * @return array|WP_Error `array( 'key' => string, 'changes' => array, 'error' => WP_Error|null )`, or why nothing
	 *                        was written.
	 */
	private static function patch_locked( $post_id, array $changes, $lock, $actor, $ground ) {
		$record = self::get( $post_id );

		if ( null === $record ) {
			return self::unknown();
		}

		if ( $record['removed'] ) {
			return self::removed();
		}

		$email = is_string( $record['email'] ) ? $record['email'] : '';

		// The account or the address changed between the first read and the lock: the lock held is another person's.
		if ( self::lock_name( $record['user_id'], $email ) !== $lock ) {
			return new WP_Error( 'wpcpm_person_locked', __( 'Somebody else is changing this student\'s record. Try again in a minute.', 'wpcredits-program-manager' ) );
		}

		$diff = array();

		foreach ( array_keys( self::FIELDS ) as $field ) {
			if ( ! array_key_exists( $field, $changes ) ) {
				continue;
			}

			$to = self::as_read( $field, $changes[ $field ] );

			if ( self::as_read( $field, $record[ $field ] ) !== $to ) {
				$diff[ $field ] = array(
					'from' => $record[ $field ],
					'to'   => $to,
				);
			}
		}

		if ( 0 === $record['user_id'] && isset( $diff['email'] ) ) {
			$new_email = is_string( $diff['email']['to'] ) ? $diff['email']['to'] : '';

			// A person with no account is found by the address alone: with none, nobody could find them again, and the
			// one-current rule could not hold for them.
			if ( '' === $new_email ) {
				return self::cannot_hold( 'email' );
			}

			return self::with_lock(
				0,
				$new_email,
				static function () use ( $record, $diff, $new_email, $actor, $ground ) {
					if ( WPCPM_Enrollment_States::is_current( $record['state'] ) && 0 !== self::current_of( 0, $new_email ) ) {
						return new WP_Error( 'wpcpm_enr_current', __( 'This student already has a current enrollment. Close it first, or change its track.', 'wpcredits-program-manager' ) );
					}

					return self::write_changes( $record['post_id'], $record['key'], $diff, $actor, $ground );
				}
			);
		}

		return self::write_changes( $record['post_id'], $record['key'], $diff, $actor, $ground );
	}

	/**
	 * Write a patch's changes, under the person's lock, then its one history row, and say what was written.
	 *
	 * The row is part of the change: written while the lock is held, before the action, for what was written alone.
	 * When the log refuses it, the fields stay written (and are announced by `patch()`), and the answer is the
	 * refusal of a partial write, carrying the changes, so the caller knows the history is short of them.
	 *
	 * @param int    $post_id An enrollment's post ID.
	 * @param string $key     Its key.
	 * @param array  $diff    Field => `array( 'from', 'to' )`, in the order of `FIELDS`.
	 * @param int    $actor   Who changes it, 0 for the system.
	 * @param string $ground  The audit's ground.
	 * @return array `array( 'key' => string, 'changes' => array, 'error' => WP_Error|null )`: the changes written, and
	 *               the refusal of the write that stopped it, or of the history row, if one did.
	 */
	private static function write_changes( $post_id, $key, array $diff, $actor, $ground ): array {
		$written = array();
		$before  = array();
		$error   = null;

		foreach ( $diff as $field => $pair ) {
			$before[ $field ] = get_post_meta( $post_id, self::FIELDS[ $field ], false );

			if ( ! self::write_meta( $post_id, self::FIELDS[ $field ], $pair['to'] ) ) {
				$error = true;
				break;
			}

			$written[ $field ] = $pair;
		}

		if ( array() !== $written ) {
			$row = WPCPM_Institution_Audit::record_enrollment(
				array(
					'kind'       => WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED,
					'enrollment' => $key,
					'subject'    => $key,
					'actor'      => $actor,
					'ground'     => $ground,
					'evidence'   => WPCPM_Institution_Audit::EVIDENCE_LIVE,
					'message'    => self::history_message( $written ),
					'data'       => self::history_data( $written ),
				)
			);

			// A change the history cannot hold did not happen (design 3.7): what this patch wrote is put back, and only
			// a field the database will not put back stays, to be announced as a partial write.
			if ( is_wp_error( $row ) ) {
				$error   = true;
				$written = self::put_back( $post_id, $written, $before );
			}
		}

		// The refusal says what was written before it, as the answer of a whole patch would.
		if ( null !== $error ) {
			$error = self::write_refused( array( 'changes' => $written ) );
		}

		return array(
			'key'     => $key,
			'changes' => $written,
			'error'   => $error,
		);
	}

	/**
	 * Put back the fields a patch wrote, the last first, each to the rows it held before.
	 *
	 * @param int   $post_id An enrollment's post ID.
	 * @param array $written Field => `array( 'from', 'to' )`, as written.
	 * @param array $before  Field => the meta rows it held before the patch.
	 * @return array The fields the database would not put back, as `$written` gave them.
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
	 * A patch's changes as its history row keeps them: the value before and after for a field of `HISTORY_FROM_TO`,
	 * and for a personal field only that it changed.
	 *
	 * @param array $written Field => `array( 'from', 'to' )`.
	 * @return array
	 */
	private static function history_data( array $written ): array {
		$data = array();

		foreach ( $written as $field => $pair ) {
			$data[ $field ] = ( in_array( $field, self::HISTORY_CHANGED_ONLY, true ) || ! in_array( $field, self::HISTORY_FROM_TO, true ) ) ? array( 'changed' => true ) : $pair;
		}

		return $data;
	}

	/**
	 * The history's sentence for the fields a patch wrote, one sentence each, in the order of `FIELDS`: the mentor by
	 * name ("Mentor changed from %1$s to %2$s.", design 9.4, or "%s was assigned." and "%s was unassigned." when one
	 * side is empty), every other field by its words ("%s changed."), which never show a value.
	 *
	 * @param array $written Field => `array( 'from', 'to' )`.
	 * @return string
	 */
	private static function history_message( array $written ): string {
		$words     = self::field_words();
		$sentences = array();

		foreach ( $written as $field => $pair ) {
			if ( 'mentor' === $field ) {
				$from = self::mentor_name( $pair['from'] );
				$to   = self::mentor_name( $pair['to'] );

				if ( '' === $from ) {
					/* translators: %s: the mentor, by name. */
					$sentences[] = sprintf( __( '%s was assigned.', 'wpcredits-program-manager' ), $to );
				} elseif ( '' === $to ) {
					/* translators: %s: the mentor, by name. */
					$sentences[] = sprintf( __( '%s was unassigned.', 'wpcredits-program-manager' ), $from );
				} else {
					/* translators: 1: the mentor before, by name, 2: the mentor after, by name. */
					$sentences[] = sprintf( __( 'Mentor changed from %1$s to %2$s.', 'wpcredits-program-manager' ), $from, $to );
				}

				continue;
			}

			/* translators: %s: what changed on an enrollment, such as "Start date". */
			$sentences[] = sprintf( __( '%s changed.', 'wpcredits-program-manager' ), isset( $words[ $field ] ) ? $words[ $field ] : $field );
		}

		return implode( ' ', $sentences );
	}

	/**
	 * A mentor as the history names them: the mentor record's name, the value itself when no record holds it, or ''
	 * for none.
	 *
	 * @param mixed $value A mentor key, as the enrollment holds it.
	 * @return string
	 */
	private static function mentor_name( $value ): string {
		$value = is_scalar( $value ) ? (string) $value : '';

		if ( '' === $value ) {
			return '';
		}

		// A removed record still names the mentor the history meant.
		$record = class_exists( 'WPCPM_Mentor_Records' ) ? WPCPM_Mentor_Records::get( WPCPM_Mentor_Records::find_by_key( $value, true ) ) : null;
		$name   = is_array( $record ) && is_string( $record['name'] ) ? trim( $record['name'] ) : '';

		return '' !== $name ? $name : $value;
	}

	/**
	 * The words the history uses for each field a patch may write.
	 *
	 * @return array<string, string> Field name => translated words.
	 */
	private static function field_words(): array {
		return array(
			'name'         => __( 'Name', 'wpcredits-program-manager' ),
			'email'        => __( 'Email address', 'wpcredits-program-manager' ),
			'username'     => __( 'WordPress.org username', 'wpcredits-program-manager' ),
			'track'        => __( 'Track', 'wpcredits-program-manager' ),
			'status'       => __( 'Track status', 'wpcredits-program-manager' ),
			'reason'       => __( 'Reason', 'wpcredits-program-manager' ),
			'institution'  => __( 'Institution', 'wpcredits-program-manager' ),
			'tutor'        => __( 'Tutor', 'wpcredits-program-manager' ),
			'start'        => __( 'Start date', 'wpcredits-program-manager' ),
			'end'          => __( 'End date', 'wpcredits-program-manager' ),
			'hours'        => __( 'Hours', 'wpcredits-program-manager' ),
			'answers'      => __( 'Report answers', 'wpcredits-program-manager' ),
			'files'        => __( 'Screenshots and files', 'wpcredits-program-manager' ),
			'edited'       => __( 'Report last edited', 'wpcredits-program-manager' ),
			'registration' => __( 'Registration answers', 'wpcredits-program-manager' ),
			'graduation'   => __( 'Graduation', 'wpcredits-program-manager' ),
			'graduates_on' => __( 'Graduation day', 'wpcredits-program-manager' ),
			'alumni'       => __( 'After the program', 'wpcredits-program-manager' ),
			'feedback'     => __( 'Feedback', 'wpcredits-program-manager' ),
			'help_desk'    => __( 'Help desk link', 'wpcredits-program-manager' ),
			'mailed'       => __( 'Emails sent', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * A field's value as `get()` reads it back: the address trimmed and lowercased, every other scalar as post meta
	 * gives it (a string), an array as it is.
	 *
	 * @param string $field A field name.
	 * @param mixed  $value A value given or read.
	 * @return mixed
	 */
	private static function as_read( $field, $value ) {
		if ( 'email' === $field && is_string( $value ) ) {
			return self::address( $value );
		}

		return is_array( $value ) ? $value : self::as_stored( $value );
	}

	/**
	 * The posts in a person's order: by start date ascending, an enrollment with no start date after every dated
	 * one, then by post ID.
	 *
	 * @param int[] $ids Post IDs.
	 * @return int[]
	 */
	private static function in_order( array $ids ): array {
		$starts = array();

		foreach ( $ids as $id ) {
			$start         = get_post_meta( $id, self::META_START, true );
			$starts[ $id ] = is_string( $start ) ? $start : '';
		}

		usort(
			$ids,
			static function ( $a, $b ) use ( $starts ) {
				if ( ( '' === $starts[ $a ] ) !== ( '' === $starts[ $b ] ) ) {
					return '' === $starts[ $a ] ? 1 : -1;
				}

				$by_date = strcmp( $starts[ $a ], $starts[ $b ] );

				return 0 !== $by_date ? $by_date : $a - $b;
			}
		);

		return $ids;
	}

	/**
	 * Read the posts a lookup found and their meta into the caches in one go, so the loop that reads each one asks
	 * the database nothing more (core's `_prime_post_caches()`, which skips a post already cached).
	 *
	 * @param array $ids Post IDs, as the query answered them.
	 */
	private static function prime( array $ids ): void {
		$ids = array_map( 'intval', $ids );

		if ( array() !== $ids ) {
			_prime_post_caches( $ids, false, true );
		}
	}

	/**
	 * Whether a post holds its key, so was written whole.
	 *
	 * @param int $post_id A post.
	 * @return bool
	 */
	private static function has_key( $post_id ): bool {
		return WPCPM_People_Keys::is_enrollment_key( get_post_meta( $post_id, self::META_KEY, true ) );
	}

	/**
	 * An address as it is stored and compared: trimmed and lowercased.
	 *
	 * @param string $email An address.
	 * @return string
	 */
	private static function address( $email ): string {
		return strtolower( trim( $email ) );
	}

	/**
	 * A post an insert of this key left with no key meta, its writes cut short: found by its title, which is the key
	 * alone, compared exactly.
	 *
	 * @param string $key An enrollment key.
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
	 * The Airtable rows of an enrollment, in the shape `insert()` takes.
	 *
	 * @param int $post_id An enrollment's post.
	 * @return array `students`, `reports` and `feedback`, each a record ID or ''.
	 */
	private static function airtable_of( $post_id ): array {
		$airtable = array_fill_keys( self::AIRTABLE_TABLES, '' );

		foreach ( (array) get_post_meta( $post_id, self::META_AIRTABLE, false ) as $row ) {
			$parts = is_string( $row ) ? explode( ':', $row, 2 ) : array();

			if ( 2 === count( $parts ) && isset( $airtable[ $parts[0] ] ) && '' === $airtable[ $parts[0] ] ) {
				$airtable[ $parts[0] ] = $parts[1];
			}
		}

		return $airtable;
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
	 * An account's ID as given: an integer of zero or more, or the digits of one. A digit string whose number reads
	 * back as other digits (too long to be an ID, or with a leading zero) would file the enrollment under another
	 * account, so it is none.
	 *
	 * @param mixed $value The `user_id` given.
	 * @return int|null The ID, 0 for a person held by address; null for a value that is no account's ID.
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
	 * Whether a value may stand in the `mentor` field: '' (nobody) or a key `WPCPM_People_Keys::is_mentor_key()`
	 * takes as given. Anything else would be printed as given by the history's sentence. Any other field is
	 * not this rule's.
	 *
	 * @param string $field A field's name.
	 * @param mixed  $value Its value.
	 * @return bool
	 */
	private static function takes_mentor( $field, $value ): bool {
		return 'mentor' !== $field || '' === $value || WPCPM_People_Keys::is_mentor_key( $value );
	}

	/**
	 * Whether a value is an object or holds one at any depth.
	 *
	 * @param mixed $value A field's value.
	 * @return bool
	 */
	private static function holds_object( $value ): bool {
		if ( is_object( $value ) ) {
			return true;
		}

		if ( is_array( $value ) ) {
			foreach ( $value as $inner ) {
				if ( self::holds_object( $inner ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * The refusal for a field the enrollment does not have.
	 *
	 * @param mixed $field The field's name.
	 * @return WP_Error
	 */
	private static function no_field( $field ): WP_Error {
		/* translators: %s: the name of a field. */
		return new WP_Error( 'wpcpm_enr_field', sprintf( __( 'The enrollment has no field %s.', 'wpcredits-program-manager' ), (string) $field ) );
	}

	/**
	 * The refusal for a field the enrollment has, given a value it cannot take.
	 *
	 * @param mixed $field The field's name.
	 * @return WP_Error
	 */
	private static function cannot_hold( $field ): WP_Error {
		/* translators: %s: the name of a field. */
		return new WP_Error( 'wpcpm_enr_field', sprintf( __( 'The enrollment\'s field %s cannot hold that value.', 'wpcredits-program-manager' ), (string) $field ) );
	}

	/**
	 * The refusal for a state, or a closed-from, that is not one.
	 *
	 * @return WP_Error
	 */
	private static function not_a_state(): WP_Error {
		return new WP_Error( 'wpcpm_enr_state', __( 'That is not a state of an enrollment.', 'wpcredits-program-manager' ) );
	}

	/**
	 * The refusal for a key already held.
	 *
	 * @return WP_Error
	 */
	private static function exists(): WP_Error {
		return new WP_Error( 'wpcpm_enr_exists', __( 'An enrollment with that key already exists.', 'wpcredits-program-manager' ) );
	}

	/**
	 * The refusal for a post that is no enrollment.
	 *
	 * @return WP_Error
	 */
	private static function unknown(): WP_Error {
		return new WP_Error( 'wpcpm_enr_unknown', __( 'The enrollment was not found.', 'wpcredits-program-manager' ) );
	}

	/**
	 * The refusal for a change of a removed enrollment.
	 *
	 * @return WP_Error
	 */
	private static function removed(): WP_Error {
		return new WP_Error( 'wpcpm_enr_removed', __( 'This enrollment was removed.', 'wpcredits-program-manager' ) );
	}

	/**
	 * The refusal for a write the database did not take.
	 *
	 * @param array|null $data What the caller was told was written before it, as `array( 'changes' => ... )`; none
	 *                         for a write that left nothing written.
	 * @return WP_Error
	 */
	private static function write_refused( $data = null ): WP_Error {
		$error = __( 'The enrollment could not be written. Try again in a while.', 'wpcredits-program-manager' );

		return null === $data ? new WP_Error( 'wpcpm_enr_write', $error ) : new WP_Error( 'wpcpm_enr_write', $error, $data );
	}
}
