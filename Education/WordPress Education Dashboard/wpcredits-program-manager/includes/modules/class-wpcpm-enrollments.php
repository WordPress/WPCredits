<?php
/**
 * The site's record of an enrollment (Students and mentors off Airtable, release 1).
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Loaded here as well as by the plugin, since many suites load this class with a handful of others.
require_once dirname( __DIR__ ) . '/class-wpcpm-read-once.php';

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
 * **The account is the post's author** (`post_author`, 0 for a person held by address until there is an account, and
 * again once the account is deleted: `release_account()`).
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
 * `insert()` refuses a second (`wpcpm_enr_current`). The site's writers see a person both ways (`current_of_person()`):
 * an account with its own address, an address with the account whose own address it is and with every enrollment
 * stored at it; the fill sees an account or an address (`current_of()`'s person). The writers' test and the fill's
 * read the person's enrollments from the database itself, never from this request's copies, nor from WordPress's copy
 * of a query this request asked before; the readers keep theirs. Every change of a person's record is made under the
 * person's lock (`with_lock()`, `WPCPM_Lock`, which is not re-entrant): `insert()`, `patch()`,
 * `patch_entries()`, `assign_account()`, `release_account()`, `stamp_mailed()`, `unstamp_mailed()`, `erase()`,
 * `clear_access()` and `remove()` take it themselves, so none may be called from work that already holds the same
 * person's lock, and each refuses (`wpcpm_person_locked`) when the person read under it is no longer the one whose
 * lock it took; `fill()` uses its caller's person locks and takes the authors' ownership guards.
 *
 * **A writer decides from a fresh read.** WordPress keeps, for each request, the row and the meta of every post it has
 * read and answers from that copy until the request itself writes the post, so a read made again under the lock
 * would still be the request's old copy. Every writer above lets go of its request's copies of the enrollment
 * (`forget()`) before the read that names whose lock it takes and again before the read under the lock that decides
 * what it writes; `fill()` before it reads the post its caller's lock covers, and, finding the post by its key, each
 * post its lookups consider before that post's meta decides, and `insert()` before it takes up a post left with no
 * key. A save may name the values its page was drawn on (`patch()`'s `$expect`): one the database no longer holds
 * under the lock refuses the save. A writer of one entry of a map (`patch_entries()`: a feedback form, a graduation's
 * key) merges it into the map as that fresh read holds it, so two writers of one map at once keep each other's
 * entries.
 *
 * **An erased enrollment stays erased.** An erased enrollment is known by what `erase()` leaves (`is_erased()`):
 * the name "Erased" with the address and the username blank, so a person who is named "Erased" and still holds an
 * address is none. From then `patch()` and `patch_entries()` refuse a change that gives a blanked field a value again
 * (`wpcpm_enr_erased`) and write nothing, while a field the erasure keeps is written as before; `fill()` writes
 * nothing to it. Before that, from the moment an erasure marks it, an enrollment is that erasure's alone: `patch()`,
 * `patch_entries()`, `fill()`, `clear_access()` and the state move write nothing to it (`erasing_refusal()`) until
 * its erasure finishes, and only `erase()` under that erasure's mark blanks it.
 *
 * **Every change of a field is announced.** `patch()` fires `wpcpm_enrollment_changed` once, after the lock is let go,
 * with the key, the fields changed (each `from` and `to`) and the actor, and writes one `enrollment_changed` history
 * row before that, still under the lock (`WPCPM_Institution_Audit::record_enrollment()`). `patch_entries()`,
 * `assign_account()`, `release_account()` and `erase()` do the same. A sealed certificate code is never handed to a
 * listener: where the graduation's `from` or `to` holds one, the action holds the word `sealed` (`announced()`).
 * `insert()` writes one row when it makes an enrollment and fires `wpcpm_enrollment_made` once the lock is let go.
 * The state moves only through `WPCPM_Enrollment_States::move()`, which fires `wpcpm_enrollment_moved`.
 * The emails' stamps (`stamp_mailed()`, `unstamp_mailed()`) are the sender's bookkeeping: no row, and an action of
 * their own, `wpcpm_enrollment_mailed`, for what counts the emails. `remove()` writes its row and fires
 * `wpcpm_enrollment_removed`. A change the history cannot hold did not happen (design 3.7): every writer puts back
 * what it wrote when the log refuses the row, and announces nothing.
 *
 * **For readers.** Whether an enrollment is current is read from its state (`WPCPM_Enrollment_States::is_current()`),
 * never from the `current` flag alone: between two of a move's writes the flag can lag the state for a moment.
 * `reason` is shown only at Dropped out: it is kept on the record through a Reopen, and the history holds it.
 *
 * **The history keeps no personal value.** A patch's row says that a personal field changed (`HISTORY_CHANGED_ONLY`)
 * and keeps the value before and after only for the others (`HISTORY_FROM_TO`), since no export or erase tool reaches
 * the audit log. A mentor is named in a row by key, never by name: `history_sentence()` names them when a row is
 * drawn. An actor that is no whole number of zero or more would read as the system's, so `patch()` refuses it
 * (`wpcpm_move_ground`) before anything.
 *
 * Private everywhere: no public URL, no admin list, no REST route. No email, no Airtable request, no option (the
 * person's lock is `WPCPM_Lock`'s row, never an option read or written here).
 */
final class WPCPM_Enrollments {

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
	private static function with_account_guard( $user_id, callable $work, $allow_missing = false ) {
		if ( $user_id <= 0 ) {
			return $allow_missing ? $work( 0 ) : $work();
		}

		$name  = self::account_guard_name( $user_id );
		$token = WPCPM_Lock::take( $name, self::LOCK_TTL );

		if ( '' === $token ) {
			return self::person_locked();
		}

		try {
			if ( function_exists( 'wp_cache_delete' ) ) {
				wp_cache_delete( $user_id, 'users' );
			}

			if ( ! get_userdata( $user_id ) ) {
				return $allow_missing ? $work( 0 ) : self::cannot_hold( 'user_id' );
			}

			return $allow_missing ? $work( (int) $user_id ) : $work();
		} finally {
			WPCPM_Lock::release( $name, $token );
		}
	}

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

	/** Post meta: the accessibility needs, never in a view. */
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

	/** Fields `insert()` never writes as given: the key is written last, `current` follows the state, the Airtable rows are written apart, the stamp is the fill's. */
	private const NOT_WRITTEN = array( 'key', 'current', 'airtable', 'source' );

	/** Where an enrollment made by `insert()` came from: '' for the site with no more said. */
	private const SOURCES = array( '', 'registration', 'import', 'switch', 'administrator' );

	/** The states at which the track and its status may change: Waiting for a decision and Enrolled. */
	private const TRACK_STATES = array( 'registered', 'enrolled' );

	/**
	 * The fields `erase()` blanks, each to what an empty field reads. The name "Erased", with the address and the
	 * username blank, is also the mark an erased enrollment is known by (`is_erased()`). A graduation day chosen ahead
	 * is cleared, so that an erased enrollment is never moved by the daily run.
	 */
	private const ERASED = array(
		'name'         => 'Erased',
		'email'        => '',
		'username'     => '',
		'reason'       => '',
		'answers'      => array(),
		'files'        => array(),
		'registration' => array(),
		'access'       => '',
		'graduates_on' => '',
		'alumni'       => array(),
		'feedback'     => array(),
		'help_desk'    => '',
	);

	/** Fields only a move writes (`WPCPM_Enrollment_States::move()`, A6): `patch()` refuses them. */
	private const MOVED_ONLY = array( 'state', 'current', 'closed_from' );

	/** Fields `patch()` never writes: the key is fixed at its first write, the Airtable rows are read-only, the stamp is the fill's, the access needs are written only when an enrollment is made or filled. */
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
	 * (it is the fill's stamp). `access` is written when given. `airtable` writes one row for each of the three tables
	 * whose value is a record ID; anything else in it is left out.
	 *
	 * **In the history, then announced.** Under the lock, after the fields and the Airtable rows and before the key,
	 * one `enrollment_changed` row is written, its data `array( 'made' => $source )`, its message by the source. When
	 * the log refuses it, the key is not written: the post is left to be taken up by its title, and the answer is
	 * `wpcpm_enr_write`. Once the lock is let go, `wpcpm_enrollment_made` is fired with the key, the state, the actor
	 * and the source, only when the answer is the post ID.
	 *
	 * **One current enrollment per person.** An enrollment at a current state is refused (`wpcpm_enr_current`) while
	 * the person holds another current one, the person seen whole (`current_of_person()`): for an account, its own and
	 * what its own address holds with no account; for the address given, with or without an account, what it holds
	 * with no account, any stored at it under an account, and the one of the account whose own address it is. A
	 * removed enrollment is never the current one. A person with neither an account nor an address is found by
	 * nobody, so nothing is refused for them. Closed enrollments are taken in any number.
	 *
	 * **Under the person's lock**, taken here (`with_lock()`), so two inserts for one person at once cannot both pass
	 * the rule: the second is refused with `wpcpm_person_locked` and writes nothing. An insert for an address that is
	 * an account's own also takes that account's lock, after the address's and not waiting, as `assign_account()`
	 * takes its two, so a give or a Reopen of that account's enrollment cannot pass at the same moment; a held lock
	 * answers `wpcpm_person_locked`. The lock is not re-entrant, so no caller holding either lock may call this. A
	 * field refused before the lock takes no lock.
	 *
	 * @param array  $fields Field names of `FIELDS` with their values, plus `user_id` (the account, 0 for a person
	 *                       held by address). `key` is required and must pass `WPCPM_People_Keys::is_enrollment_key()`
	 *                       as given; `state` is required and must be a state of `WPCPM_Enrollment_States`; `email` is
	 *                       kept trimmed and lowercased; `airtable` is `array( 'students' => rec|'', 'reports' =>
	 *                       rec|'', 'feedback' => rec|'' )`.
	 * @param mixed  $actor  Who makes it, 0 for the system: a whole number of zero or more (else `wpcpm_move_ground`).
	 * @param string $ground The audit's ground the enrollment is made on (else `wpcpm_audit_ground`).
	 * @param string $source Where it came from: '', `registration`, `import`, `switch` or `administrator` (else
	 *                       `wpcpm_enr_field` on `source`).
	 * @param bool   $confirmed Whether the person confirmed the address, by the link a registration is sent: kept in the
	 *                       history row as `confirmed`, and not at all when nobody did.
	 * @return int|WP_Error The post ID, or why it was refused: `wpcpm_enr_key`, `wpcpm_enr_field`, `wpcpm_enr_state`,
	 *                      `wpcpm_move_ground`, `wpcpm_audit_ground`, `wpcpm_enr_exists`, `wpcpm_enr_current`,
	 *                      `wpcpm_person_locked`, or `wpcpm_enr_write` when the database refuses a write or the log
	 *                      its row. An `email` that is not a string, and a `mentor` that is neither '' nor a key
	 *                      `WPCPM_People_Keys::is_mentor_key()` takes, are `wpcpm_enr_field`.
	 */
	public static function insert( array $fields, $actor = 0, $ground = 'system', $source = '', bool $confirmed = false ) {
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

		$refused = self::actor_and_ground( $actor, $ground );

		if ( null !== $refused ) {
			return $refused;
		}

		if ( ! is_string( $source ) || ! in_array( $source, self::SOURCES, true ) ) {
			return self::cannot_hold( 'source' );
		}

		$email = isset( $fields['email'] ) && is_string( $fields['email'] ) ? self::address( $fields['email'] ) : '';
		$made  = array(
			'actor'     => (int) $actor,
			'ground'    => $ground,
			'source'    => $source,
			'confirmed' => $confirmed,
		);

		$post_id = self::with_person(
			$user_id,
			$email,
			static function () use ( $fields, $key, $user_id, $state, $email, $made ) {
				return self::with_account_guard(
					$user_id,
					static function () use ( $fields, $key, $user_id, $state, $email, $made ) {
						return self::insert_locked( $fields, $key, $user_id, $state, $email, $made );
					}
				);
			}
		);

		if ( is_int( $post_id ) ) {
			do_action( 'wpcpm_enrollment_made', $key, $state, (int) $actor, $source );
		}

		return $post_id;
	}

	/**
	 * The two checks every writer of release 2 makes first, as `patch()` makes them: an actor that is no whole number
	 * of zero or more would read as the system's, and a ground no history row can carry would leave a change nobody
	 * could account for.
	 *
	 * @param mixed $actor  Who acts.
	 * @param mixed $ground The audit's ground.
	 * @return WP_Error|null The refusal, or null when both may stand.
	 */
	private static function actor_and_ground( $actor, $ground ): ?WP_Error {
		if ( null === self::account_id( $actor ) ) {
			return new WP_Error( 'wpcpm_move_ground', __( 'That change is not yours to make.', 'wpcredits-program-manager' ) );
		}

		if ( ! is_string( $ground ) || ! in_array( $ground, WPCPM_Institution_Audit::grounds(), true ) ) {
			return new WP_Error( 'wpcpm_audit_ground', __( 'An audit row needs the ground the action was allowed on.', 'wpcredits-program-manager' ) );
		}

		return null;
	}

	/**
	 * The history's sentence for an enrollment made by `insert()`, by where it came from.
	 *
	 * @param string $source A source of `SOURCES`.
	 * @return string
	 */
	private static function made_message( $source ): string {
		switch ( $source ) {
			case 'registration':
				return __( 'The enrollment was made from a registration.', 'wpcredits-program-manager' );
			case 'import':
				return __( 'The enrollment was made by a school\'s import.', 'wpcredits-program-manager' );
			case 'switch':
				return __( 'The enrollment was made at the move, from a registration.', 'wpcredits-program-manager' );
			case 'administrator':
				return __( 'The enrollment was made by an Administrator.', 'wpcredits-program-manager' );
			default:
				return __( 'The enrollment was made on the site.', 'wpcredits-program-manager' );
		}
	}

	/**
	 * The part of `insert()` made under the person's lock: the checks that read the record, then the writes.
	 *
	 * @param array  $fields  The fields, checked by `insert()`.
	 * @param string $key     The enrollment key.
	 * @param int    $user_id The account, 0 for a person held by address.
	 * @param string $state   The state, a state of `WPCPM_Enrollment_States`.
	 * @param string $email   The address, trimmed and lowercased, '' for none.
	 * @param array  $made    The history row's `actor`, `ground` and `source`, checked by `insert()`.
	 * @return int|WP_Error As `insert()`.
	 */
	private static function insert_locked( array $fields, $key, $user_id, $state, $email, array $made ) {
		if ( 0 !== self::find_by_key( $key, true ) ) {
			return self::exists();
		}

		$post_id = self::half_written( $key, false );

		// A post this request read with no key may have been written whole by another request since: it is read
		// afresh, and taken up only while it still holds no key.
		if ( 0 !== $post_id ) {
			self::forget( $post_id );

			if ( '' !== (string) get_post_meta( $post_id, self::META_KEY, true ) ) {
				return self::exists();
			}
		}

		// A removed post is never brought back: its key stays held.
		if ( 0 !== $post_id && 'private' !== get_post_status( $post_id ) ) {
			return self::exists();
		}

		// The person seen both ways. A post half written has no key, so it is never the current one counted here.
		if ( WPCPM_Enrollment_States::is_current( $state ) && 0 !== self::current_of_person( $user_id, $email, $post_id ) ) {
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

		// The row before the key: a post whose row the log refused holds no key, so no reader answers it and the next
		// insert of its key takes it up again.
		$row = WPCPM_Institution_Audit::record_enrollment(
			array(
				'kind'       => WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED,
				'enrollment' => $key,
				'subject'    => $key,
				'actor'      => $made['actor'],
				'ground'     => $made['ground'],
				'evidence'   => WPCPM_Institution_Audit::EVIDENCE_LIVE,
				'message'    => self::made_message( $made['source'] ),
				'data'       => array( 'made' => $made['source'] ) + ( $made['confirmed'] ? array( 'confirmed' => true ) : array() ),
			)
		);

		if ( is_wp_error( $row ) ) {
			return self::write_refused();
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

		// Every field in one call, each row as it is stored, so an array is still to be taken apart: a list of enrollments
		// asked WordPress twenty-seven times for each of them (1.123.186).
		$stored = get_post_meta( $post_id );
		$stored = is_array( $stored ) ? $stored : array();

		foreach ( self::FIELDS as $field => $meta_key ) {
			$rows = isset( $stored[ $meta_key ] ) ? (array) $stored[ $meta_key ] : array();

			if ( 'airtable' === $field ) {
				$record[ $field ] = self::airtable_of( $rows );
				continue;
			}

			$record[ $field ] = isset( $rows[0] ) ? maybe_unserialize( $rows[0] ) : '';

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
		return self::keyed( $key, $with_removed, false );
	}

	/**
	 * `find_by_key()`'s answer, read afresh for the fill when `$fresh`: each query asked past WordPress's copy of a
	 * query, and each post it lists let go of before its meta decides (`listed()`).
	 *
	 * @param mixed $key          An enrollment key or an old Airtable ID, as stored (not trimmed).
	 * @param bool  $with_removed Whether a removed enrollment is found too.
	 * @param bool  $fresh        Whether the posts are read from the database itself.
	 * @return int The post ID, 0 for none.
	 */
	private static function keyed( $key, $with_removed, bool $fresh ): int {
		if ( ! WPCPM_People_Keys::is_enrollment_key( $key ) ) {
			return 0;
		}

		if ( $fresh ) {
			return self::looked_up( $key, $with_removed, true );
		}

		// A mentor's page asks after each student many times: answered once while no post or field is written (1.123.186).
		return WPCPM_Read_Once::posts(
			self::question( $key, $with_removed ),
			static function () use ( $key, $with_removed ) {
				return self::looked_up( $key, $with_removed, false );
			}
		);
	}

	/**
	 * Find many keys in one pass, so `find_by_key()` answers each of them afterwards without asking the database: for a list
	 * that asks after each of its rows. One query for the keys themselves, and one more for the ones that are old Airtable IDs.
	 *
	 * @param array $keys Enrollment keys or old Airtable IDs, as stored; anything else is passed over.
	 */
	public static function look_up( array $keys ): void {
		$changed = function_exists( 'wp_cache_get_last_changed' ) ? (string) wp_cache_get_last_changed( 'posts' ) : '';
		$keys    = array_values( array_unique( array_filter( $keys, array( 'WPCPM_People_Keys', 'is_enrollment_key' ) ) ) );

		if ( '' === $changed || array() === $keys ) {
			return;
		}

		$found  = self::holding( self::META_KEY, $keys );
		$others = array_values( array_diff( $keys, array_keys( $found ) ) );
		$old    = array();

		foreach ( $others as $key ) {
			array_push( $old, 'reports:' . $key, 'students:' . $key );
		}

		$old     = array() !== $old ? self::holding( self::META_AIRTABLE, $old ) : array();
		$answers = array();

		foreach ( $keys as $key ) {
			$answers[ self::question( $key, false ) ] = $found[ $key ] ?? $old[ 'reports:' . $key ] ?? $old[ 'students:' . $key ] ?? 0;
		}

		WPCPM_Read_Once::posts_found( $answers, $changed );
	}

	/**
	 * The live enrollments that hold some values at a meta key, each value's first in post order, as `looked_up()` finds one.
	 *
	 * @param string   $meta_key `META_KEY` or `META_AIRTABLE`.
	 * @param string[] $values   The values.
	 * @return int[] Value => post ID; a value no written enrollment holds exactly is not there.
	 */
	private static function holding( $meta_key, array $values ): array {
		$asked = array_fill_keys( $values, true );
		$found = array();
		$ids   = self::listed(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => self::READ_STATUSES,
				'meta_query'       => array(
					array(
						'key'     => $meta_key,
						'value'   => $values,
						'compare' => 'IN',
					),
				),
				'fields'           => 'ids',
				'numberposts'      => -1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
			),
			false
		);

		foreach ( $ids as $id ) {
			if ( ! self::has_key( $id ) ) {
				continue;
			}

			foreach ( (array) get_post_meta( $id, $meta_key, false ) as $value ) {
				if ( is_string( $value ) && isset( $asked[ $value ] ) && ! isset( $found[ $value ] ) ) {
					$found[ $value ] = $id;
				}
			}
		}

		return $found;
	}

	/**
	 * Take a reading of every live enrollment for the answer to where each of them is, so `find_by_key()` asks the database for
	 * none of them in this request. Called by the one reader of them all, `WPCPM_People_Views`.
	 *
	 * @param array[] $records Every live enrollment, as `get()` answers it, in post order: the first post of a key is the one
	 *                         `find_by_key()` finds.
	 * @param string  $changed `wp_cache_get_last_changed( 'posts' )` as it was before the reading began.
	 */
	public static function read_all( array $records, $changed ): void {
		$found = array();

		foreach ( $records as $record ) {
			$found += array( self::question( $record['key'], false ) => $record['post_id'] );
		}

		WPCPM_Read_Once::posts_found( $found, $changed );
	}

	/**
	 * The name `keyed()`'s answer for a key is kept under.
	 *
	 * @param string $key          An enrollment key or an old Airtable ID.
	 * @param bool   $with_removed Whether a removed enrollment is found too.
	 * @return string
	 */
	private static function question( $key, $with_removed ): string {
		return ( $with_removed ? 'any enrollment ' : 'enrollment ' ) . $key;
	}

	/**
	 * `keyed()`'s answer, asked of the posts.
	 *
	 * @param string $key          An enrollment key or an old Airtable ID.
	 * @param bool   $with_removed Whether a removed enrollment is found too.
	 * @param bool   $fresh        Whether the posts are read from the database itself.
	 * @return int The post ID, 0 for none.
	 */
	private static function looked_up( $key, $with_removed, bool $fresh ): int {
		$statuses = $with_removed ? self::ALL_STATUSES : self::READ_STATUSES;

		foreach ( array( array( self::META_KEY, $key ), array( self::META_AIRTABLE, 'reports:' . $key ), array( self::META_AIRTABLE, 'students:' . $key ) ) as $pair ) {
			$query = array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => $statuses,
				'meta_key'         => $pair[0],
				'meta_value'       => $pair[1],
				'fields'           => 'ids',
				'numberposts'      => -1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
			);
			$ids   = $fresh ? self::listed( $query, true ) : get_posts( $query );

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
	 * Every live enrollment an account authors. Deleting the account releases these to their stored addresses before
	 * WordPress moves or leaves its posts, in either mode. Removed enrollments and posts without a key are not read.
	 *
	 * @param mixed $user_id An account's ID, as an integer or its digits.
	 * @param bool  $fresh   Whether the list and each post on it are read from the database itself, past this request's
	 *                       copies, for a long run that asks about somebody another request may have changed since.
	 * @return int[] Post IDs, by start date ascending, an enrollment with no start date after every dated one, then by
	 *               post ID; `array()` for 0 (a person with no account is found by `by_email()`) and for anything that
	 *               is no account's ID.
	 */
	public static function by_person( $user_id, $fresh = false ): array {
		return self::held_by( $user_id, (bool) $fresh );
	}

	/**
	 * `by_person()`'s list, read afresh for the one-current test of the writers when `$fresh` (`listed()`).
	 *
	 * @param mixed $user_id An account's ID, as an integer or its digits.
	 * @param bool  $fresh   Whether the list and each post on it are read from the database itself.
	 * @return int[] Post IDs, as `by_person()` answers them.
	 */
	private static function held_by( $user_id, bool $fresh ): array {
		$user_id = self::account_id( $user_id );

		if ( null === $user_id || 0 === $user_id ) {
			return array();
		}

		if ( $fresh ) {
			return self::held_now( $user_id, true );
		}

		// A page asks whose enrollments these are several times for one person: answered once while no post or field is
		// written (1.123.186).
		return WPCPM_Read_Once::posts(
			'enrollments of account ' . $user_id,
			static function () use ( $user_id ) {
				return self::held_now( $user_id, false );
			}
		);
	}

	/**
	 * `held_by()`'s answer, asked of the posts.
	 *
	 * @param int  $user_id An account.
	 * @param bool $fresh   Whether the posts are read from the database itself.
	 * @return int[]
	 */
	private static function held_now( int $user_id, bool $fresh ): array {
		$ids = self::listed(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => self::READ_STATUSES,
				'author'           => $user_id,
				'fields'           => 'ids',
				'numberposts'      => -1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
			),
			$fresh
		);

		$found = array();

		foreach ( $ids as $id ) {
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
		return self::held_at( $email, false );
	}

	/**
	 * `by_email()`'s list, read afresh for the one-current test of the writers when `$fresh` (`listed()`).
	 *
	 * @param mixed $email An address, trimmed and lowercased before it is looked up.
	 * @param bool  $fresh Whether the list and each post on it are read from the database itself.
	 * @return int[] Post IDs, as `by_email()` answers them.
	 */
	private static function held_at( $email, bool $fresh ): array {
		$email = is_string( $email ) ? self::address( $email ) : '';

		if ( '' === $email ) {
			return array();
		}

		$ids = self::listed(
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
			),
			$fresh
		);

		$found = array();

		// The database compares a meta value without regard to letter case or accents: only the address stored
		// exactly counts.
		foreach ( $ids as $id ) {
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
	 * class allows, the first in `by_person()`'s order is answered. Every reader's test, from this request's copies;
	 * the fill asks the same person from the database itself (`current_in()`).
	 *
	 * @param mixed  $user_id An account's ID, 0 for a person held by address.
	 * @param string $email   The address of a person with no account; read only when `$user_id` is 0.
	 * @return int The post ID, 0 for none.
	 */
	public static function current_of( $user_id, $email = '' ): int {
		return self::current_in( $user_id, $email, false );
	}

	/**
	 * `current_of()`'s answer, read afresh for the fill when `$fresh`: the account's list, else the address's, asked
	 * past WordPress's copy of a query and each post on it let go of before its state is read (`listed()`). The cost
	 * falls on a unit the fill writes at a current state, one query and one priming of the person's enrollments; a
	 * unit whose hash is unchanged is answered before.
	 *
	 * @param mixed  $user_id An account's ID, 0 for a person held by address.
	 * @param string $email   The address of a person with no account; read only when `$user_id` is 0.
	 * @param bool   $fresh   Whether the list and each post on it are read from the database itself.
	 * @return int The post ID, 0 for none.
	 */
	private static function current_in( $user_id, $email, bool $fresh ): int {
		$user_id = self::account_id( $user_id );

		if ( null === $user_id ) {
			return 0;
		}

		return self::first_current( $user_id > 0 ? self::held_by( $user_id, $fresh ) : self::held_at( $email, $fresh ), 0 );
	}

	/**
	 * A person's current enrollment, the person seen whole: an account with its own address, and the address an
	 * enrollment is stored at with the account whose own address it is. The test of one current enrollment a person
	 * that the site's writers ask before they make or keep a person's enrollment current (`insert()`,
	 * `assign_account()`, a change of the stored address in `patch()`, and a Reopen in
	 * `WPCPM_Enrollment_States::move()`). `current_of()` stays every reader's test, and answers as it did; the fill
	 * asks its person afresh (`current_in()`).
	 *
	 * For an account: the account's (`by_person()`); else one that the account's own address holds with no account.
	 * For an address, alone or beside an account (the enrollment's stored address): one the address holds with no
	 * account (`by_email()`); else one stored at that address under any account, so an enrollment given to its
	 * account still holds the address it was made for; else one held by the account whose own address it is, so an
	 * account's address that changed on the enrollment still holds its own. An address that is the account's own is
	 * asked once.
	 *
	 * Addresses are compared exactly, as `by_email()` compares them: the database finds a stored address and an
	 * account's address without regard to letter case, accents or trailing spaces, and only the one held exactly
	 * counts. An account's own address is compared in lower case, since the store keeps addresses lowercased; an
	 * account is found by its address only, never by a login. A removed enrollment, and a post whose key was never
	 * written, is never the current one.
	 *
	 * **Read from the database itself.** The writers ask this under the person's lock, so each list is asked past
	 * WordPress's copy of a query this request asked before, and each post on it is read past this request's copies
	 * of its row and its meta (`listed()`): an enrollment another request reopened, or made, since this request read
	 * the person's is seen. The cost is bounded by the person's enrollments: one query a list (two to four lists, the
	 * account's, its own address's, the stored address's and the account whose own address it is), and each post on a
	 * list let go of and read again with the others of that list in one priming. `by_person()`, `by_email()` and
	 * `current_of()` keep the copies, for every other reader.
	 *
	 * @param mixed  $user_id An account's ID, 0 for a person held by address.
	 * @param string $email   The person's address: of a person with no account, or the address an account's
	 *                        enrollment is stored at; '' for none.
	 * @param mixed  $except  An enrollment's post ID that never counts, so a writer's own enrollment is never counted
	 *                        against itself; 0 for none.
	 * @return int The post ID, 0 for none.
	 */
	public static function current_of_person( $user_id, $email = '', $except = 0 ): int {
		$user_id = self::account_id( $user_id );
		$except  = is_numeric( $except ) ? (int) $except : 0;

		if ( null === $user_id ) {
			return 0;
		}

		$found = 0;
		$own   = '';

		if ( $user_id > 0 ) {
			$found = self::first_current( self::held_by( $user_id, true ), $except );
			$own   = self::own_address( $user_id );

			if ( 0 === $found && '' !== $own ) {
				$found = self::first_current( self::held_at( $own, true ), $except );
			}
		}

		$email = is_string( $email ) ? self::address( $email ) : '';

		if ( 0 !== $found || '' === $email ) {
			return $found;
		}

		// The account's own address was asked above.
		if ( '' === $own || self::address( $own ) !== $email ) {
			$found = self::first_current( self::held_at( $email, true ), $except );
		}

		if ( 0 === $found ) {
			$found = self::first_current( self::stored_at( $email ), $except );
		}

		if ( 0 === $found ) {
			$account = self::account_at( $email );
			$found   = $account > 0 && $account !== $user_id ? self::first_current( self::held_by( $account, true ), $except ) : 0;
		}

		return $found;
	}

	/**
	 * The first enrollment of a list at a current state, one post passed over. The state is read as the list's own
	 * priming read it: from the database for a list read afresh (`listed()`), else from this request's copies.
	 *
	 * @param int[] $ids    Post IDs, in a lookup's order.
	 * @param int   $except A post ID that never counts, 0 for none.
	 * @return int The post ID, 0 for none.
	 */
	private static function first_current( array $ids, $except ): int {
		foreach ( $ids as $id ) {
			if ( $id !== $except && WPCPM_Enrollment_States::is_current( get_post_meta( $id, self::META_STATE, true ) ) ) {
				return $id;
			}
		}

		return 0;
	}

	/**
	 * The enrollments stored at an address under any account, an address's own among them, in `by_person()`'s
	 * order. A removed enrollment, and a post whose key was never written, is in no answer. Asked only by the writers'
	 * one-current test, so always read from the database itself (`listed()`).
	 *
	 * @param string $email An address, trimmed and lowercased.
	 * @return int[] Post IDs.
	 */
	private static function stored_at( $email ): array {
		$ids = self::listed(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => self::READ_STATUSES,
				'meta_key'         => self::META_EMAIL,
				'meta_value'       => $email,
				'fields'           => 'ids',
				'numberposts'      => -1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
			),
			true
		);

		$found = array();

		// The database compares a meta value without regard to letter case or accents: only the address stored
		// exactly counts.
		foreach ( $ids as $id ) {
			if ( get_post_meta( (int) $id, self::META_EMAIL, true ) === $email && self::has_key( (int) $id ) ) {
				$found[] = (int) $id;
			}
		}

		return self::in_order( $found );
	}

	/**
	 * The enrollments that name a track, whatever their state, in the order they were made; a removed one, and a post
	 * whose key was never written, is in no answer. Always read from the database itself (`listed()`), since a track is
	 * taken off the live site by it (`WPCPM_People::count_on_track()`).
	 *
	 * @param string $track A track's key.
	 * @return int[] Post IDs.
	 */
	public static function on_track( $track ): array {
		$track = (string) $track;

		if ( '' === $track ) {
			return array();
		}

		$ids = self::listed(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => self::READ_STATUSES,
				'meta_key'         => self::META_TRACK,
				'meta_value'       => $track,
				'fields'           => 'ids',
				'numberposts'      => -1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
			),
			true
		);

		return array_values(
			array_filter(
				$ids,
				static function ( int $id ) use ( $track ): bool {
					return get_post_meta( $id, self::META_TRACK, true ) === $track && self::has_key( $id );
				}
			)
		);
	}

	/**
	 * The IDs a lookup's query answers, their posts and meta read into the caches in one go (`prime()`).
	 *
	 * Fresh, for the writers' one-current test: the query is asked with `cache_results` false, since WordPress answers
	 * a query this request asked before from its own copy of the answer, which another request's write does not
	 * change; and each post listed is let go of (`forget()`, its row and its meta) before the priming, which then reads
	 * it from the database. Not fresh, as every reader asks: as WordPress answers.
	 *
	 * @param array $query The query, for IDs.
	 * @param bool  $fresh Whether it is read from the database itself.
	 * @return int[] Post IDs, as the query answered them.
	 */
	private static function listed( array $query, bool $fresh ): array {
		if ( $fresh ) {
			$query['cache_results'] = false;

			// Another request may have written, which nothing kept in this one can show.
			WPCPM_Read_Once::forget_posts();
		}

		$ids = array_map( 'intval', (array) get_posts( $query ) );

		if ( $fresh ) {
			foreach ( $ids as $id ) {
				self::forget( $id );
			}
		}

		self::prime( $ids );

		return $ids;
	}

	/**
	 * The account whose own address an address is: found by the address, never by a login, and taken only when its
	 * address in lower case is the address exactly, since the database finds an address without regard to letter
	 * case, accents or trailing spaces.
	 *
	 * @param string $email An address, trimmed and lowercased.
	 * @return int The account's ID, 0 for none.
	 */
	private static function account_at( $email ): int {
		$user = get_user_by( 'email', $email );

		if ( ! is_object( $user ) || ! isset( $user->user_email ) || ! is_string( $user->user_email ) ) {
			return 0;
		}

		return strtolower( $user->user_email ) === $email ? (int) $user->ID : 0;
	}

	/**
	 * An account's own address, lowercased as the store keeps addresses.
	 *
	 * @param int $user_id An account's ID above 0.
	 * @return string The address, '' for an account that is gone or holds none.
	 */
	private static function own_address( $user_id ): string {
		$user = get_userdata( $user_id );

		if ( ! is_object( $user ) || ! isset( $user->user_email ) || ! is_string( $user->user_email ) ) {
			return '';
		}

		return strtolower( $user->user_email );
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
	 * Run work under a person's lock, held for the given lifetime, or `LOCK_TTL` seconds by default.
	 *
	 * The lock is let go after the work, in a `finally`, so an exception the work throws lets it go too and then goes
	 * on to the caller. `WPCPM_Lock` is not re-entrant: work that asks for the same person's lock again, `insert()`
	 * and `patch()` among it, is refused.
	 *
	 * @param mixed    $user_id An account's ID, 0 for a person held by address.
	 * @param string   $email   The address of a person with no account.
	 * @param callable $work    Called with no arguments.
	 * @param int      $ttl     How long the lock holds at most, in seconds.
	 * @return mixed What `$work` returns, or `wpcpm_person_locked` while somebody else holds the lock.
	 */
	public static function with_lock( $user_id, $email, callable $work, $ttl = self::LOCK_TTL ) {
		$name  = self::lock_name( $user_id, $email );
		$token = WPCPM_Lock::take( $name, $ttl );

		if ( '' === $token ) {
			return self::person_locked();
		}

		try {
			return $work();
		} finally {
			WPCPM_Lock::release( $name, $token );
		}
	}

	/**
	 * Run work under the locks of a whole person, as every writer of a person takes them: the address's first, then
	 * the account's (the one given, else the one whose own address it is), neither waiting, so a give, an insert or a
	 * Reopen for the same person cannot pass at the same moment. With no address, the account's alone, or for nobody
	 * the lock `with_lock()` names for no address. Each lock is let go after the work, on every path.
	 *
	 * @param int      $user_id An account's ID, 0 for a person held by address.
	 * @param string   $email   The address, trimmed and lowercased; '' for none.
	 * @param callable $work    Called with no arguments.
	 * @return mixed What `$work` returns, or `wpcpm_person_locked` while somebody else holds either lock.
	 */
	private static function with_person( $user_id, $email, callable $work ) {
		if ( '' === $email ) {
			return self::with_lock( $user_id, '', $work );
		}

		return self::with_lock(
			0,
			$email,
			static function () use ( $user_id, $email, $work ) {
				$account = $user_id > 0 ? $user_id : self::account_at( $email );

				return $account > 0 ? self::with_lock( $account, '', $work ) : $work();
			}
		);
	}

	/**
	 * Change fields of an enrollment other than its state.
	 *
	 * Takes the person's lock itself (the post's author, or its stored address for a person with no account), reads
	 * the enrollment again under it, and writes only the fields whose value changes, in the order of `FIELDS`. The
	 * address is kept trimmed and lowercased. A change of the address to another one is the new address's person's
	 * change too, whoever holds the enrollment: that lock is taken as well, not waiting, and a current enrollment is
	 * refused (`wpcpm_enr_current`) when the whole person holds another current one (`current_of_person()`): the
	 * account's, its own address's, and at the new address what it holds, what is stored at it under an account and
	 * the one of the account whose own address it is. Once the lock is let go, fires
	 * `wpcpm_enrollment_changed` once when anything changed. When the database refuses a write part way, the fields
	 * written before it stay written and are announced, and the refusal is answered, carrying them as its data
	 * (`array( 'changes' => ... )`, in the shape of a whole patch's answer). An address is a string, and a person
	 * with no account keeps one: emptying it is refused (`wpcpm_enr_field`), since nobody could find them again. A
	 * mentor is '' or a key `WPCPM_People_Keys::is_mentor_key()` takes as given; anything else is refused
	 * (`wpcpm_enr_field`), since the history's sentence would print it as given.
	 *
	 * **A save names the values it was made on** (`$expect`), the values the page that asked for it showed. Each is
	 * checked as a field of `$changes` is, before anything; under the lock, from the read there, a field whose stored
	 * value (as `as_read()` reads it, so an address in other letters or with spaces is the same, and by its contents,
	 * `by_contents()`, so a map's keys may come back in any order while a list keeps its own) is not the one expected
	 * refuses the save (`wpcpm_enr_changed`): nothing is written, no history row, no action, and the page shows the
	 * enrollment as it is now. `user_id`, whose enrollment it was then, may be named too, and so may `state`, which a
	 * save reads and never writes: a school's choice of a track counts only while the student waits for a decision.
	 * With none, nothing is compared.
	 *
	 * @param mixed  $post_id An enrollment's post ID.
	 * @param array  $changes Field name => new value. `state`, `current` and `closed_from` move only through
	 *                        `WPCPM_Enrollment_States::move()`.
	 * @param mixed  $actor   Who changes it, 0 for the system; passed to the action as an integer.
	 * @param string $ground  The audit's ground the change is made on; the history row's (task A6).
	 * @param array  $expect  Field name => the value the save was made on; none for no comparison.
	 * @return array|WP_Error Field => `array( 'from' => mixed, 'to' => mixed )`, each as `get()` reads it, `array()`
	 *                        when nothing changed; or why nothing was changed: `wpcpm_enr_use_move`,
	 *                        `wpcpm_enr_field`, `wpcpm_enr_unknown`, `wpcpm_enr_removed`, `wpcpm_enr_changed` (a
	 *                        value of `$expect` the enrollment no longer holds), `wpcpm_enr_current`,
	 *                        `wpcpm_person_locked`, `wpcpm_enr_track_state` (the track or its status changed at a
	 *                        state but Waiting for a decision and Enrolled), `wpcpm_enr_erased` (a value given back to
	 *                        a field an erasure blanked), `wpcpm_enr_erasing` (an enrollment being erased,
	 *                        `erasing_refusal()`), `wpcpm_audit_ground` (a ground no history row can carry),
	 *                        `wpcpm_move_ground` (an actor that is no whole number of zero or more), both refused
	 *                        before anything; or `wpcpm_enr_write`, its data `array( 'changes' => ... )`: what stayed
	 *                        written when a write was refused part way, or `array()` when the history row was
	 *                        refused and every field was put back (what the database would not put back stays,
	 *                        and is carried and announced).
	 */
	public static function patch( $post_id, array $changes, $actor, $ground, array $expect = array() ) {
		$refused = self::actor_and_ground( $actor, $ground );

		if ( null !== $refused ) {
			return $refused;
		}

		// The values the save was made on are checked as the values it writes are; the account and the state, which no
		// patch writes, are compared alone.
		$compared_alone = array(
			'user_id' => true,
			'state'   => true,
		);

		foreach ( array( $changes, array_diff_key( $expect, $compared_alone ) ) as $given ) {
			foreach ( array_keys( $given ) as $field ) {
				if ( in_array( $field, self::MOVED_ONLY, true ) ) {
					return new WP_Error( 'wpcpm_enr_use_move', __( 'Change the state with a move.', 'wpcredits-program-manager' ) );
				}
			}

			foreach ( $given as $field => $value ) {
				if ( ! isset( self::FIELDS[ $field ] ) ) {
					return self::no_field( $field );
				}

				if ( in_array( $field, self::NOT_PATCHED, true ) || self::holds_object( $value ) || ( 'email' === $field && ! is_string( $value ) ) || ! self::takes_mentor( $field, $value ) ) {
					return self::cannot_hold( $field );
				}
			}
		}

		return self::change( $post_id, $changes, null, (int) $actor, $ground, $expect );
	}

	/**
	 * Change some entries of one map of an enrollment, leaving every other entry as the database holds it when the
	 * change is written: a feedback form's entry, a graduation's key. Two writers of one map at the same moment, each
	 * changing its own entry, then keep each other's.
	 *
	 * Under the person's lock, from a fresh read of the enrollment there (as `patch()` reads it), the field's stored map
	 * gets each entry of `$set` written over it, or added, whole, and each key of `$unset` taken out; every other key
	 * stays as stored. Then the write is `patch()`'s for that field: only when the map changes, one history row and,
	 * once the lock is let go, one `wpcpm_enrollment_changed`. A map stored as no array is taken as an empty one.
	 *
	 * @param mixed  $post_id An enrollment's post ID.
	 * @param string $field   A field whose value is a map, one `patch()` may write: `tutor`, `answers`, `files`,
	 *                        `registration`, `graduation`, `alumni`, `feedback` or `mailed`.
	 * @param array  $set     Key => the entry to hold, each whole.
	 * @param array  $unset   The keys to take out: each a text or a whole number, none of them a key of `$set`.
	 * @param mixed  $actor   Who changes it, 0 for the system; passed to the action as an integer.
	 * @param string $ground  The audit's ground the change is made on.
	 * @return array|WP_Error As `patch()` answers: `array( $field => array( 'from' => the map stored, 'to' => the map
	 *                        written ) )`, `array()` when nothing changed; or as `patch()` refuses: an actor or a ground
	 *                        refused before anything; `wpcpm_enr_field` for a field that is no such map, or none, as
	 *                        `patch()` refuses an unknown field, and for an entry or a key the map cannot hold;
	 *                        `wpcpm_enr_unknown`, `wpcpm_enr_removed`, `wpcpm_person_locked`, `wpcpm_enr_erasing`,
	 *                        `wpcpm_enr_erased`, `wpcpm_enr_write`.
	 */
	public static function patch_entries( $post_id, $field, array $set, array $unset, $actor, $ground ) { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.unsetFound -- The interface's own name for the keys taken out.
		$refused = self::actor_and_ground( $actor, $ground );

		if ( null !== $refused ) {
			return $refused;
		}

		// A map patch() may write: an array field, none of the fields patch() never writes.
		if ( ! is_string( $field ) || ! in_array( $field, self::ARRAY_FIELDS, true ) || in_array( $field, self::NOT_PATCHED, true ) ) {
			return self::no_field( is_scalar( $field ) ? $field : gettype( $field ) );
		}

		if ( self::holds_object( $set ) ) {
			return self::cannot_hold( $field );
		}

		// A key to take out is one an array can hold, and never one written by the same call.
		foreach ( $unset as $key ) {
			if ( ! ( is_string( $key ) || is_int( $key ) ) || array_key_exists( $key, $set ) ) {
				return self::cannot_hold( $field );
			}
		}

		return self::change(
			$post_id,
			array(),
			array(
				'field' => $field,
				'set'   => $set,
				'unset' => array_values( $unset ),
			),
			(int) $actor,
			$ground
		);
	}

	/**
	 * The part `patch()` and `patch_entries()` share once their arguments are checked: the enrollment read afresh, its
	 * person's lock, the writes under it, and the change announced once the lock is let go.
	 *
	 * The first read names whose lock is taken, so it is made afresh too (`forget()`): a writer whose request read the
	 * enrollment earlier, before another request gave it its student's account or removed it, takes the account's lock,
	 * or is refused, rather than writing under the lock of a person who no longer holds it.
	 *
	 * @param mixed      $post_id An enrollment's post ID.
	 * @param array      $changes Field => new value, checked; `array()` when `$entries` is given.
	 * @param array|null $entries `field`, `set` and `unset` of `patch_entries()`, checked; null for a patch.
	 * @param int        $actor   Who changes it.
	 * @param string     $ground  The audit's ground.
	 * @param array      $expect  The values the save was made on, checked by `patch()`; none for `patch_entries()`.
	 * @return array|WP_Error As `patch()`.
	 */
	private static function change( $post_id, array $changes, $entries, $actor, $ground, array $expect = array() ) {
		self::forget( $post_id );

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
			static function () use ( $record, $changes, $entries, $lock, $actor, $ground, $expect ) {
				return self::patch_locked( $record['post_id'], $changes, $entries, $lock, $actor, $ground, $expect );
			}
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( array() !== $result['changes'] ) {
			do_action( 'wpcpm_enrollment_changed', $result['key'], self::announced( $result['changes'] ), $actor );
		}

		return null === $result['error'] ? $result['changes'] : $result['error'];
	}

	/**
	 * The fill's writer: make or write an enrollment by the fill's hash (task A15a).
	 *
	 * **Uses the caller's person lock.** It also takes each positive author's ownership guard. The caller holds
	 * the account's or address's lock (both when the person changes), and the fill's lock for a new post. `WPCPM_Lock`
	 * is not re-entrant. A caller that names the locks it holds (`$locks`) is checked: the post's person, read under
	 * them, must be one of theirs, or nothing is written and the answer is `wpcpm_person_locked`, since the account or
	 * the address changed between the caller's read and its lock. With none named, nothing is checked. **Fires no action of this plugin** (WordPress's own hooks of a post write run as they always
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
	 * is written when given; a `source` given is the stamp's own and ignored. `airtable` holds exactly the rows
	 * given, one per table whose value is a record ID, never doubled; a table given '' holds none, and a malformed ID
	 * is dropped, counted, and leaves that table's stored row as it was (item 34).
	 *
	 * **The key is fixed at its first write** (item 33): a post that holds a key keeps it, whatever key the fields
	 * name, so the caller that found the post by an old Students or Students Reports ID passes its `$post_id`. Found
	 * by its key, each post the lookups consider is read from the database before its meta decides, so a post another
	 * request wrote whole, or erased, since this request read it is read as stored. A new post's key is written last
	 * of the record, and the stamp after it; a post half written (its title the key, no key meta) is taken up again,
	 * its leftover rows deleted first, and written whole whatever its stamp says.
	 *
	 * **A removed enrollment counts as gone** (item 14): a fill of its key writes nothing and answers `written` false.
	 * **An erased enrollment stays erased** (`is_erased()`, read under the caller's lock): a fill writes nothing to it,
	 * whatever the base's row still holds, and answers `written` false.
	 *
	 * **One current enrollment per person.** A current state is refused (`wpcpm_enr_current`) while the person (the
	 * account, else the address, read from the database itself: `current_in()`) holds another current one; and a
	 * current enrollment is never made for nobody, with neither an account nor an address (item 43, `wpcpm_enr_field`
	 * on `email`).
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
	 * @param array  $locks   The names of the persons' locks the caller holds (`lock_name()`), or none.
	 * @return array|WP_Error `array( 'post_id' => int, 'written' => bool, 'dropped' => int )`, `dropped` the malformed
	 *                        Airtable IDs left out, `written` false for an enrollment erased or being erased; or why
	 *                        nothing was written: `wpcpm_enr_key`, `wpcpm_enr_field`,
	 *                        `wpcpm_enr_state`, `wpcpm_enr_unknown` (a post given that is no enrollment, or another
	 *                        key's half-written post), `wpcpm_enr_current`, `wpcpm_person_locked` (the post's person
	 *                        holds none of the locks named), or `wpcpm_enr_write` (the database refused a write, or the
	 *                        log its row; what was written is put back).
	 */
	public static function fill( array $fields, $hash, $post_id = 0, array $locks = array() ) {
		$key = isset( $fields['key'] ) ? $fields['key'] : null;

		if ( ! WPCPM_People_Keys::is_enrollment_key( $key ) ) {
			return new WP_Error( 'wpcpm_enr_key', __( 'That is not an enrollment key.', 'wpcredits-program-manager' ) );
		}

		foreach ( $fields as $field => $value ) {
			if ( 'user_id' !== $field && ! isset( self::FIELDS[ $field ] ) ) {
				return self::no_field( $field );
			}

			if ( self::holds_object( $value ) || ( 'email' === $field && ! is_string( $value ) ) || ( 'airtable' === $field && ! is_array( $value ) ) || ! self::takes_mentor( $field, $value ) ) {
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
			// Read afresh under the caller's lock: what this request read of the post before may be stale.
			self::forget( $post_id );

			$post       = get_post( $post_id );
			$stored_key = $post ? (string) get_post_meta( $post_id, self::META_KEY, true ) : '';

			if ( ! $post || self::POST_TYPE !== $post->post_type || ! in_array( $post->post_status, self::ALL_STATUSES, true ) || ( '' === $stored_key && $post->post_title !== $key ) ) {
				return self::unknown();
			}

			$half = '' === $stored_key;
		} else {
			// Each post the lookups consider is read afresh before its meta decides: a post this request read with no
			// key may have been written whole, and erased, by another request since.
			$post_id = self::keyed( $key, true, true );

			if ( 0 === $post_id ) {
				$post_id = self::half_written( $key, true );
				$half    = 0 !== $post_id;
			}
		}

		$is_new = 0 === $post_id || $half;
		$stored = $is_new ? null : self::get( $post_id );

		if ( ! $is_new && null === $stored ) {
			return self::unknown();
		}

		// The post's person, read under the caller's locks, is still the one the caller locked for.
		if ( array() !== $locks && null !== $stored && ! in_array( self::lock_name( $stored['user_id'], is_string( $stored['email'] ) ? $stored['email'] : '' ), $locks, true ) ) {
			return self::person_locked();
		}

		// A removed enrollment is never written again nor brought back: its key stays held, and it counts as gone.
		if ( ( null !== $stored && $stored['removed'] ) || ( $half && WPCPM_People_Keys::STATUS_REMOVED === get_post_status( $post_id ) ) ) {
			return self::filled( $post_id, false, 0 );
		}

		// An erasure made on the site holds: the base's row that still holds the person writes nothing back. A record
		// whose erasure has begun is that erasure's alone: nothing is written to it either, until the erasure finishes.
		if ( null !== $stored && ( self::is_erased( $stored ) || null !== self::erasing_refusal( $post_id ) ) ) {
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
			$holder = self::current_in( $author, $email, true );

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

		$before_author = $post_id > 0 ? (int) get_post( $post_id )->post_author : 0;
		$write         = static function ( $rollback_author = null ) use ( $post_id, $is_new, $half, $key, $author, $want, $rows, $hash, $files, $dropped, $unstamped ) {
			return self::with_account_guard(
				$author,
				static function () use ( $post_id, $is_new, $half, $key, $author, $want, $rows, $hash, $files, $dropped, $unstamped, $rollback_author ) {
					return self::fill_write( $post_id, $is_new, $half, $key, $author, $want, $rows, array( $hash, $files ), $dropped, $unstamped, $rollback_author );
				}
			);
		};

		return $before_author !== $author ? self::with_account_guard( $before_author, $write, true ) : $write();
	}

	/**
	 * Remove an enrollment, on an Administrator's command only: its post moves to `WPCPM_People_Keys::STATUS_REMOVED`.
	 * Nothing is deleted, and no other part of it changes (task A15a).
	 *
	 * Under the person's lock, read again there, afresh: an account or an address read there that is not the one whose
	 * lock was taken is refused (`wpcpm_person_locked`). One `enrollment_changed` history row is written, its data
	 * `array( 'removed' => true )`, on the `system` ground for actor 0 (the command's) and the `manager` ground for an
	 * Administrator; when the log refuses it, the status is put back and the answer is `wpcpm_enr_write`, its data
	 * `array( 'removed' => true )` when even the put-back was refused and the enrollment stayed removed. Once the lock
	 * is let go, `wpcpm_enrollment_removed` is fired with the enrollment's key. An enrollment already removed answers
	 * true, writes nothing and fires nothing. The caller passes the operator's account ID and has checked the
	 * operator's capability: nothing here asks who is signed in.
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

		$post_id = self::find_by_key( $key, true );

		// Read afresh: this read names whose lock is taken.
		self::forget( $post_id );

		$record = self::get( $post_id );

		if ( null === $record ) {
			return self::unknown();
		}

		if ( $record['removed'] ) {
			return true;
		}

		$email = is_string( $record['email'] ) ? $record['email'] : '';
		$lock  = self::lock_name( $record['user_id'], $email );
		$gone  = false;

		$answer = self::with_lock(
			$record['user_id'],
			$email,
			static function () use ( $record, $lock, $actor, &$gone ) {
				$post_id = $record['post_id'];

				// The enrollment as the database holds it now: another request may have removed it since the first
				// read, or given it an account or another address.
				self::forget( $post_id );

				$now = self::get( $post_id );

				if ( null === $now ) {
					return self::unknown();
				}

				if ( $now['removed'] ) {
					return true;
				}

				// The account or the address changed between the first read and the lock: the lock held is another
				// person's.
				if ( self::lock_name( $now['user_id'], is_string( $now['email'] ) ? $now['email'] : '' ) !== $lock ) {
					return self::person_locked();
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

				$gone = true;

				return true;
			}
		);

		if ( $gone ) {
			do_action( 'wpcpm_enrollment_removed', $record['key'] );
		}

		return $answer;
	}

	/**
	 * Give an enrollment held by an address its student's account (design 9.6): the one writer that changes
	 * an enrollment's author outside the fill. Takes the account's deletion guard and checks afresh, past the users
	 * cache, that the account exists before writing.
	 *
	 * Takes the stored address's lock, then inside it the account's, neither waiting, and reads the enrollment again
	 * under both. An author already the account answers true and writes nothing; an author that is another account is
	 * refused, since the path is from an address to an account only. A current enrollment is refused while the account
	 * holds another current one, the whole person asked (`current_of_person()`): its own, one its own address holds with
	 * no account, and what the address this enrollment is stored at holds; this one never counted. Then one `enrollment_changed` row is written, its data `array( 'account' => true )`,
	 * and the author after it: a row the log refuses writes nothing, and an author the database refuses leaves the
	 * row, announces nothing and is written by the next call. Once both locks are let go,
	 * `wpcpm_enrollment_changed` is fired with `user_id` from 0 to the account.
	 *
	 * @param mixed  $post_id An enrollment's post ID.
	 * @param mixed  $user_id The account: a whole number above 0.
	 * @param mixed  $actor   Who gives it, 0 for the system; a whole number of zero or more.
	 * @param string $ground  The audit's ground.
	 * @return true|WP_Error True; or why nothing was written: `wpcpm_move_ground`, `wpcpm_audit_ground`,
	 *                       `wpcpm_enr_field` (on `user_id`: no account, or an author that is another account),
	 *                       `wpcpm_enr_unknown`, `wpcpm_enr_removed`, `wpcpm_person_locked`, `wpcpm_enr_current`, or
	 *                       `wpcpm_enr_write` (the log refused the row, so nothing was written; or the database refused
	 *                       the author, which the next call writes).
	 */
	public static function assign_account( $post_id, $user_id, $actor, $ground ) {
		$refused = self::actor_and_ground( $actor, $ground );

		if ( null !== $refused ) {
			return $refused;
		}

		$user_id = self::account_id( $user_id );

		if ( null === $user_id || 0 === $user_id ) {
			return self::cannot_hold( 'user_id' );
		}

		// Read afresh: this read names the address whose lock is taken.
		self::forget( $post_id );

		$record = self::get( $post_id );

		if ( null === $record ) {
			return self::unknown();
		}

		if ( $record['removed'] ) {
			return self::removed();
		}

		$email  = is_string( $record['email'] ) ? $record['email'] : '';
		$actor  = (int) $actor;
		$result = self::with_lock(
			0,
			$email,
			static function () use ( $record, $user_id, $email, $actor, $ground ) {
				return self::with_lock(
					$user_id,
					'',
					static function () use ( $record, $user_id, $email, $actor, $ground ) {
						return self::with_account_guard(
							$user_id,
							static function () use ( $record, $user_id, $email, $actor, $ground ) {
								return self::assign_locked( $record['post_id'], $user_id, $email, $actor, $ground );
							}
						);
					}
				);
			}
		);

		if ( ! is_array( $result ) ) {
			return $result;
		}

		$changes = array(
			'user_id' => array(
				'from' => 0,
				'to'   => $user_id,
			),
		);

		do_action( 'wpcpm_enrollment_changed', $result['key'], self::announced( $changes ), $actor );

		return true;
	}

	/**
	 * The part of `assign_account()` made under both locks.
	 *
	 * @param int    $post_id An enrollment's post ID.
	 * @param int    $user_id The account.
	 * @param string $email   The address whose lock is held.
	 * @param int    $actor   Who gives it.
	 * @param string $ground  The audit's ground.
	 * @return array|true|WP_Error `array( 'key' => string )` once written; true when the author is already the account.
	 */
	private static function assign_locked( $post_id, $user_id, $email, $actor, $ground ) {
		self::forget( $post_id );

		$record = self::get( $post_id );

		if ( null === $record ) {
			return self::unknown();
		}

		if ( $record['removed'] ) {
			return self::removed();
		}

		if ( $user_id === $record['user_id'] ) {
			return true;
		}

		if ( 0 !== $record['user_id'] ) {
			return self::cannot_hold( 'user_id' );
		}

		// The address changed between the first read and the lock: the lock held is another person's.
		if ( ( is_string( $record['email'] ) ? $record['email'] : '' ) !== $email ) {
			return self::person_locked();
		}

		// The whole person: the account, its own address and the address this enrollment is stored at, this enrollment
		// never counted against itself.
		if ( WPCPM_Enrollment_States::is_current( $record['state'] ) && 0 !== self::current_of_person( $user_id, $email, $record['post_id'] ) ) {
			return new WP_Error( 'wpcpm_enr_current', __( 'This student already has a current enrollment. Close it first, or change its track.', 'wpcredits-program-manager' ) );
		}

		// The row before the author, as insert() writes its row before its key: a request cut short between the two
		// leaves the row with no account given, and the next call writes the author and a row of its own.
		$row = WPCPM_Institution_Audit::record_enrollment(
			array(
				'kind'       => WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED,
				'enrollment' => $record['key'],
				'subject'    => $record['key'],
				'actor'      => $actor,
				'ground'     => $ground,
				'evidence'   => WPCPM_Institution_Audit::EVIDENCE_LIVE,
				'message'    => __( 'Given the student\'s account.', 'wpcredits-program-manager' ),
				'data'       => array( 'account' => true ),
			)
		);

		// A change the history cannot hold did not happen: nothing was written.
		if ( is_wp_error( $row ) ) {
			return self::write_refused();
		}

		// An author the database refuses leaves the row: nothing is announced, and the next call writes the author.
		if ( ! self::set_author( $record['post_id'], $user_id ) ) {
			return self::write_refused();
		}

		return array( 'key' => $record['key'] );
	}

	/**
	 * Take an account that is being deleted off every enrollment it holds: each is held by its stored address again,
	 * as before the account was given, so WordPress's "Attribute all content to" moves none of them to another account
	 * and a deletion without it leaves none under an author that is gone. `WPCPM_People::on_account_deleted()` calls it
	 * from `delete_user`, before WordPress moves or deletes anything. Nothing is deleted, and the stored address is left
	 * exactly as it is.
	 *
	 * Reads afresh every post of the type the account authors, at both statuses, keyed or half written. Takes, none
	 * waiting and all before any write, the lock of each distinct address those posts hold, in sorted order, then the
	 * account's, the order `assign_account()` takes its two, then every supplied mentor's lock in key order.
	 * One refused lets go of those taken, and nothing is written.
	 * Under them it reads the account's posts again afresh: a post whose address is not one whose lock is held (another
	 * request changed it between the two reads) refuses the whole, with nothing written. Then, in post order, an
	 * enrollment not removed gets one `enrollment_changed` row, its data `array( 'account' => false )`, and the author 0
	 * after it, as `assign_account()` writes its row before the author; a removed enrollment and a post half written get
	 * the author 0 and no row, since no reader answers them. A row the log refuses stops there, that post's author
	 * unchanged; an author the database refuses stops there and leaves the row, and the next call writes the author and
	 * a row of its own. What was released before a refusal stays released.
	 *
	 * Neither `insert()` nor `patch()` is called, so the one-current rule is not asked: the account goes whatever its
	 * addresses hold, and an address may then hold two current enrollments, which an Administrator settles. Once the
	 * locks are let go, `wpcpm_enrollment_changed` is fired for each keyed enrollment released, with `user_id` from the
	 * account to 0, so the views rebuild the person and clear the account's keys. No name and no address goes into a
	 * row's data. Mentor releases use `release_account_locked()` under the same set of locks and are announced after
	 * every release lock is let go too. A refused mentor row stops the remaining releases and keeps earlier writes.
	 *
	 * @param mixed  $user_id The account being deleted: a whole number above 0.
	 * @param mixed  $actor   Who deletes it, 0 for the system; a whole number of zero or more.
	 * @param string $ground  The audit's ground.
	 * @param array  $mentors Mentor post IDs to release under the same locks, by key or by post ID for an unkeyed title; each entry
	 *                        is a list of IDs, or one ID.
	 * @return array|WP_Error `array( 'released' => int[] )`, the posts whose author was taken off, in post order (none
	 *                        for an account that holds none); or why not: `wpcpm_move_ground`, `wpcpm_audit_ground`,
	 *                        `wpcpm_enr_field` (on `user_id`: 0 or no account's ID), `wpcpm_person_locked` (a lock
	 *                        another request holds, or an address changed under the locks), each with nothing written;
	 *                        or `wpcpm_enr_write`, its data `array( 'released' => int[] )`, the posts released before
	 *                        the refusal; or a mentor store refusal.
	 */
	public static function release_account( $user_id, $actor, $ground, array $mentors = array() ) {
		$refused = self::actor_and_ground( $actor, $ground );

		if ( null !== $refused ) {
			return $refused;
		}

		$user_id = self::account_id( $user_id );

		if ( null === $user_id || 0 === $user_id ) {
			return self::cannot_hold( 'user_id' );
		}

		// Read afresh: these reads name the addresses whose locks are taken, each once, in the order of their names.
		$emails = array();

		foreach ( self::authored( $user_id ) as $post_id ) {
			$email = self::stored_email( $post_id );

			if ( '' !== $email ) {
				$emails[ self::lock_name( 0, $email ) ] = $email;
			}
		}

		ksort( $emails );

		$locks  = array_merge( array_keys( $emails ), array( self::lock_name( $user_id ) ) );
		$actor  = (int) $actor;
		$emails = array_values( $emails );

		ksort( $mentors, SORT_STRING );

		$done = self::with_locks(
			$emails,
			$user_id,
			static function () use ( $user_id, $locks, $actor, $ground, $mentors ) {
				return self::with_mentor_locks(
					array_keys( $mentors ),
					static function () use ( $user_id, $locks, $actor, $ground, $mentors ) {
						$done            = self::release_locked( $user_id, $locks, $actor, $ground );
						$done['mentors'] = array();

						if ( is_wp_error( $done['answer'] ) ) {
							return $done;
						}

						foreach ( $mentors as $post_ids ) {
							foreach ( (array) $post_ids as $post_id ) {
								$result = WPCPM_Mentor_Records::release_account_locked( $post_id, $actor, $ground, $user_id );

								if ( is_wp_error( $result ) ) {
									$done['answer'] = $result;
									break 2;
								}

								if ( is_array( $result ) ) {
									$done['mentors'][] = $result;
								}
							}
						}

						return $done;
					}
				);
			}
		);

		// A lock refused: nothing was written.
		if ( ! is_array( $done ) ) {
			return $done;
		}

		$changes = array(
			'user_id' => array(
				'from' => $user_id,
				'to'   => 0,
			),
		);

		foreach ( $done['keys'] as $key ) {
			do_action( 'wpcpm_enrollment_changed', $key, self::announced( $changes ), $actor );
		}

		foreach ( $done['mentors'] as $result ) {
			WPCPM_Mentor_Records::announce_release( $result, $actor );
		}

		return $done['answer'];
	}

	/**
	 * Take each mentor lock in key order before running work, and let every one go before returning.
	 *
	 * @param string[] $keys Mentor keys in sorted order.
	 * @param callable $work Called only once all locks are held.
	 * @return mixed The work's answer, or a refused lock.
	 */
	private static function with_mentor_locks( array $keys, callable $work ) {
		if ( array() === $keys ) {
			return $work();
		}

		$key = array_shift( $keys );

		// A post whose title is no mentor key cannot be resumed by a mentor writer.
		if ( is_numeric( $key ) ) {
			return self::with_mentor_locks( $keys, $work );
		}

		return WPCPM_Mentor_Records::with_lock(
			$key,
			static function () use ( $keys, $work ) {
				return self::with_mentor_locks( $keys, $work );
			}
		);
	}

	/**
	 * The part of `release_account()` made under the locks.
	 *
	 * @param int      $user_id The account being deleted.
	 * @param string[] $locks   The names of the locks held.
	 * @param int      $actor   Who deletes it.
	 * @param string   $ground  The audit's ground.
	 * @return array `answer` (as `release_account()` answers) and `keys` (the keyed enrollments released, to announce).
	 */
	private static function release_locked( $user_id, array $locks, $actor, $ground ): array {
		$posts = array();

		// Every post read again, and every address checked before any write: an address another request gave a post
		// after the locks were named is a person whose lock is not held.
		foreach ( self::authored( $user_id ) as $post_id ) {
			$email = self::stored_email( $post_id );

			if ( '' !== $email && ! in_array( self::lock_name( 0, $email ), $locks, true ) ) {
				return array(
					'answer' => self::person_locked(),
					'keys'   => array(),
				);
			}

			$posts[ $post_id ] = $email;
		}

		$released = array();
		$keys     = array();

		foreach ( $posts as $post_id => $email ) {
			$record = self::get( $post_id );
			$keyed  = null !== $record && ! $record['removed'];

			// The row before the author, as assign_account() writes them: a request cut short between the two leaves
			// the account on the enrollment, and the next call writes the author and a row of its own.
			if ( $keyed ) {
				$row = WPCPM_Institution_Audit::record_enrollment(
					array(
						'kind'       => WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED,
						'enrollment' => $record['key'],
						'subject'    => $record['key'],
						'actor'      => $actor,
						'ground'     => $ground,
						'evidence'   => WPCPM_Institution_Audit::EVIDENCE_LIVE,
						'message'    => '' === $email ? __( 'The student\'s account was deleted. The enrollment holds no address, so nobody holds it now.', 'wpcredits-program-manager' ) : __( 'The student\'s account was deleted, so the enrollment is held by its address again.', 'wpcredits-program-manager' ),
						'data'       => array( 'account' => false ),
					)
				);

				// A change the history cannot hold did not happen: this post keeps its account.
				if ( is_wp_error( $row ) ) {
					return array(
						'answer' => self::write_refused( array( 'released' => $released ) ),
						'keys'   => $keys,
					);
				}
			}

			if ( ! self::set_author( $post_id, 0 ) ) {
				return array(
					'answer' => self::write_refused( array( 'released' => $released ) ),
					'keys'   => $keys,
				);
			}

			$released[] = $post_id;

			if ( $keyed ) {
				$keys[] = $record['key'];
			}
		}

		return array(
			'answer' => array( 'released' => $released ),
			'keys'   => $keys,
		);
	}

	/**
	 * Every post of the type an account authors, at both statuses, keyed or half written, read afresh (`listed()`),
	 * in post order.
	 *
	 * @param int $user_id An account's ID above 0.
	 * @return int[] Post IDs.
	 */
	private static function authored( $user_id ): array {
		$ids = self::listed(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => self::ALL_STATUSES,
				'author'           => $user_id,
				'fields'           => 'ids',
				'numberposts'      => -1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
			),
			true
		);

		$found = array();

		foreach ( $ids as $id ) {
			$post = get_post( (int) $id );

			if ( $post && self::POST_TYPE === $post->post_type && (int) $post->post_author === $user_id ) {
				$found[] = (int) $id;
			}
		}

		sort( $found );

		return $found;
	}

	/**
	 * The address a post holds as stored, '' for none.
	 *
	 * @param int $post_id A post.
	 * @return string
	 */
	private static function stored_email( $post_id ): string {
		$email = get_post_meta( $post_id, self::META_EMAIL, true );

		return is_string( $email ) ? $email : '';
	}

	/**
	 * Run work under the locks of several addresses, in the order given, and then of an account, none waiting, each
	 * taken inside the one before by `with_lock()`: one refused lets go of those taken, and the work does not run.
	 *
	 * @param string[] $emails  Addresses, as stored.
	 * @param int      $user_id An account's ID above 0.
	 * @param callable $work    Called with no arguments.
	 * @return mixed What `$work` returns, or `wpcpm_person_locked` while somebody else holds one of the locks.
	 */
	private static function with_locks( array $emails, $user_id, callable $work ) {
		if ( array() === $emails ) {
			return self::with_lock( $user_id, '', $work );
		}

		$email = array_shift( $emails );

		return self::with_lock(
			0,
			$email,
			static function () use ( $emails, $user_id, $work ) {
				return self::with_locks( $emails, $user_id, $work );
			}
		);
	}

	/**
	 * Stamp an email as sent to an enrollment's student (design 10.2): one key of `_wpcpm_enr_mailed`, written under the
	 * person's lock only when the key is absent, or when the stamp held is one made before the move (`before`) that
	 * still owes the email (`owed` true) and the new one is the site's. The sender's bookkeeping, as the fill's stamp
	 * is the fill's: no history row; the mail log is its record.
	 *
	 * Once written, `wpcpm_enrollment_mailed` is fired with the enrollment's key and the email keys stamped, here the
	 * one. It is for what counts the emails, and is not `wpcpm_enrollment_changed`, whose listeners rebuild the views
	 * and give accounts. A sender that named its locks still holds them while it fires: a listener takes no person's
	 * lock and writes nothing of the record.
	 *
	 * A sender that reads, sends and stamps under the person's lock already holds it, and the lock is not re-entrant:
	 * it names the locks it holds (`$locks`), and the method takes none, but checks that the person of the enrollment,
	 * read here, is one of theirs. With none named, the method takes the person's lock itself.
	 *
	 * @param mixed  $post_id An enrollment's post ID.
	 * @param string $key     The email's key (`enrollment-welcome` for every track's welcome).
	 * @param array  $stamp   `at` (int), `by` (`site` or `before`), `id` (the email id sent, or ''), `owed` (bool).
	 * @param array  $locks   The names of the persons' locks the caller holds (`lock_name()`), or none.
	 * @return bool|WP_Error True once written; false when the key is held and the stamp may not replace it; or
	 *                       `wpcpm_enr_field` (on `mailed`), `wpcpm_enr_unknown`, `wpcpm_enr_removed`,
	 *                       `wpcpm_person_locked`, `wpcpm_enr_write`.
	 */
	public static function stamp_mailed( $post_id, $key, array $stamp, array $locks = array() ) {
		if ( ! is_string( $key ) || '' === $key || ! isset( $stamp['at'], $stamp['by'], $stamp['id'] ) || ! array_key_exists( 'owed', $stamp ) || ! is_int( $stamp['at'] ) || ! in_array( $stamp['by'], array( 'site', 'before' ), true ) || ! is_string( $stamp['id'] ) || ! is_bool( $stamp['owed'] ) ) {
			return self::cannot_hold( 'mailed' );
		}

		$stamp = array(
			'at'   => $stamp['at'],
			'by'   => $stamp['by'],
			'id'   => $stamp['id'],
			'owed' => $stamp['owed'],
		);
		$whose = '';

		$written = self::under_person(
			$post_id,
			false,
			static function ( array $record ) use ( $key, $stamp, &$whose ) {
				$mailed = is_array( $record['mailed'] ) ? $record['mailed'] : array();
				$whose  = $record['key'];

				if ( isset( $mailed[ $key ] ) ) {
					$held = $mailed[ $key ];

					// Only a stamp of before the move that still owes the email gives way, and only to the site's.
					if ( ! ( is_array( $held ) && isset( $held['by'] ) && 'before' === $held['by'] && ! empty( $held['owed'] ) && 'site' === $stamp['by'] ) ) {
						return false;
					}
				}

				$mailed[ $key ] = $stamp;

				return self::write_meta( $record['post_id'], self::META_MAILED, $mailed ) ? true : self::write_refused();
			},
			$locks
		);

		if ( true === $written ) {
			do_action( 'wpcpm_enrollment_mailed', $whose, array( $key ) );
		}

		return $written;
	}

	/**
	 * Take stamps off an enrollment, at a Reopen: each key given that `_wpcpm_enr_mailed` holds, under the person's
	 * lock, or under the locks a caller names, as `stamp_mailed()`. No history row; `wpcpm_enrollment_mailed` is fired
	 * as there, once, with the keys taken off, when there was one.
	 *
	 * @param mixed $post_id An enrollment's post ID.
	 * @param array $keys    The emails' keys.
	 * @param array $locks   The names of the persons' locks the caller holds (`lock_name()`), or none.
	 * @return int|WP_Error How many it removed; or `wpcpm_enr_unknown`, `wpcpm_enr_removed`, `wpcpm_person_locked`,
	 *                      `wpcpm_enr_write`.
	 */
	public static function unstamp_mailed( $post_id, array $keys, array $locks = array() ) {
		$whose = '';
		$off   = array();

		$removed = self::under_person(
			$post_id,
			false,
			static function ( array $record ) use ( $keys, &$whose, &$off ) {
				$mailed = is_array( $record['mailed'] ) ? $record['mailed'] : array();
				$whose  = $record['key'];

				foreach ( $keys as $key ) {
					if ( is_string( $key ) && array_key_exists( $key, $mailed ) ) {
						unset( $mailed[ $key ] );
						$off[] = $key;
					}
				}

				if ( array() === $off ) {
					return 0;
				}

				return self::write_meta( $record['post_id'], self::META_MAILED, $mailed ) ? count( $off ) : self::write_refused();
			},
			$locks
		);

		if ( is_int( $removed ) && $removed > 0 ) {
			do_action( 'wpcpm_enrollment_mailed', $whose, $off );
		}

		return $removed;
	}

	/**
	 * The eraser's writer (design 13.2): every personal field of an enrollment blanked, a removed one too, so the
	 * eraser leaves no personal value on any post. The name becomes "Erased"; the address, the username, the reason,
	 * the accessibility needs and the help desk link ''; the answers, the files, the registration, what the student
	 * left for and the feedback empty; the tutor's address and official contacts blanked, the tutor's name kept; a
	 * graduation day chosen ahead cleared, so the daily run never moves the enrollment; and the sealed code leaves the
	 * graduation. The key, the track, the status, the state, the institution, the mentor, the tutor's name, the dates,
	 * the hours, the graduation's date and certificate day, and the emails' stamps are kept, for the counts. From then
	 * the enrollment is known as erased (`is_erased()`): no write but another erasure gives a blanked field a value
	 * again (`wpcpm_enr_erased`), and the fill writes nothing to it. A stored file is not
	 * deleted here: the eraser does that before it calls this. It does not depend on the setting.
	 *
	 * Under the person's lock, and only under the mark of the erasure that hands it the record
	 * (`WPCPM_People_Privacy::carries()`), read there: a record that does not carry that mark is not that erasure's,
	 * and nothing of it is written (`wpcpm_enr_erasing`). One `enrollment_changed` row, its data
	 * `array( 'erased' => true )`, on the `system` ground for actor 0 and the `manager` ground otherwise; a row the log
	 * refuses, or a write the database refuses, puts every field written back, the last first. Once the lock is let
	 * go, one `wpcpm_enrollment_changed` with the blanked fields in `patch()`'s shape, never the code; with no field
	 * blanked, none. Nothing left to blank writes nothing.
	 *
	 * @param mixed  $post_id An enrollment's post ID.
	 * @param mixed  $actor   Who erases, 0 for the system; a whole number of zero or more.
	 * @param string $mark    The mark of the erasure that hands the record, as the record carries it.
	 * @return array|WP_Error The names of the fields blanked, in the order of `FIELDS`, then `graduation` when the
	 *                        sealed code was removed; or `wpcpm_move_ground`, `wpcpm_enr_unknown`,
	 *                        `wpcpm_person_locked`, `wpcpm_enr_erasing`, `wpcpm_enr_write`, the last with the data
	 *                        `array( 'changes' => ... )` once a field was written: the fields the database would not
	 *                        put back, as `put_back()` gives them, none when every one went back.
	 */
	public static function erase( $post_id, $actor, $mark ) {
		$actor = self::account_id( $actor );

		if ( null === $actor ) {
			return new WP_Error( 'wpcpm_move_ground', __( 'That change is not yours to make.', 'wpcredits-program-manager' ) );
		}

		$result = self::under_person(
			$post_id,
			true,
			static function ( array $record ) use ( $actor, $mark ) {
				// Read under the lock: a record that carries another mark, or none, is not this erasure's to erase.
				if ( ! class_exists( 'WPCPM_People_Privacy' ) || ! WPCPM_People_Privacy::carries( $record['post_id'], $mark ) ) {
					return self::being_erased();
				}

				return self::erase_locked( $record, $actor );
			}
		);

		if ( ! is_array( $result ) ) {
			return $result;
		}

		if ( array() !== $result['changes'] ) {
			do_action( 'wpcpm_enrollment_changed', $result['key'], self::announced( $result['changes'] ), $actor );
		}

		// The sealed code is named in the answer, so the eraser counts it removed, and never in the action.
		return $result['code'] ? array_merge( array_keys( $result['changes'] ), array( 'graduation' ) ) : array_keys( $result['changes'] );
	}

	/**
	 * The retention's writer (design 13.3): an enrollment's accessibility needs deleted, the one field `patch()` may
	 * not write. It asks no state, no setting and no freeze: which enrollment is old enough, and when, is the
	 * caller's rule. A removed enrollment is taken too, since its needs are still stored.
	 *
	 * Under the person's lock, the enrollment read again there: first the needs' meta row deleted, then one
	 * `enrollment_changed` history row, its data `array( 'access' => array( 'changed' => true ) )` (no value), on the
	 * `system` ground for actor 0 and the `manager` ground otherwise. A row the log refuses writes the needs back as
	 * they were; a delete the database refuses writes no row. No action is fired: no view holds the needs, and
	 * `wpcpm_enrollment_changed` would hand them to every listener.
	 *
	 * @param mixed $post_id An enrollment's post ID.
	 * @param mixed $actor   Who deletes them, 0 for the system; a whole number of zero or more.
	 * @return bool|WP_Error True once deleted; false when the stored needs were '' already (nothing written, no row);
	 *                       or `wpcpm_move_ground` (before anything), `wpcpm_enr_unknown`, `wpcpm_person_locked`,
	 *                       `wpcpm_enr_erasing` (`erasing_refusal()`), `wpcpm_enr_write`.
	 */
	public static function clear_access( $post_id, $actor = 0 ) {
		$actor = self::account_id( $actor );

		if ( null === $actor ) {
			return new WP_Error( 'wpcpm_move_ground', __( 'That change is not yours to make.', 'wpcredits-program-manager' ) );
		}

		return self::under_person(
			$post_id,
			true,
			static function ( array $record ) use ( $actor ) {
				return self::clear_access_locked( $record, $actor );
			}
		);
	}

	/**
	 * The part of `clear_access()` made under the person's lock.
	 *
	 * @param array $record The enrollment, read under the lock.
	 * @param int   $actor  Who deletes them.
	 * @return bool|WP_Error As `clear_access()`.
	 */
	private static function clear_access_locked( array $record, $actor ) {
		$post_id = $record['post_id'];
		$needs   = $record['access'];

		if ( '' === $needs ) {
			return false;
		}

		$erasing = self::erasing_refusal( $post_id );

		if ( null !== $erasing ) {
			return $erasing;
		}

		if ( ! delete_post_meta( $post_id, self::META_ACCESS ) && '' !== get_post_meta( $post_id, self::META_ACCESS, true ) ) {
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
				'message'    => __( 'The accessibility needs were deleted.', 'wpcredits-program-manager' ),
				'data'       => array( 'access' => array( 'changed' => true ) ),
			)
		);

		// A deletion the history cannot hold did not happen: the needs go back as they were.
		if ( is_wp_error( $row ) ) {
			self::write_meta( $post_id, self::META_ACCESS, $needs );

			return self::write_refused();
		}

		return true;
	}

	/**
	 * The part of `erase()` made under the person's lock.
	 *
	 * @param array $record The enrollment, read under the lock.
	 * @param int   $actor  Who erases.
	 * @return array|WP_Error `array( 'key' => string, 'changes' => field => from and to, 'code' => bool )`, `code`
	 *                        whether the sealed code was removed; or `wpcpm_enr_write`, as `erase()` gives it.
	 */
	private static function erase_locked( array $record, $actor ) {
		$post_id = $record['post_id'];
		$changes = array();
		$want    = array();

		foreach ( self::ERASED as $field => $to ) {
			if ( self::as_read( $field, $record[ $field ] ) !== self::as_read( $field, $to ) ) {
				$changes[ $field ] = array(
					'from' => $record[ $field ],
					'to'   => $to,
				);
				$want[ $field ]    = $to;
			}
		}

		// The tutor's name is kept, for the counts by tutor; the tutor's address and official contacts go.
		$tutor = self::erased_tutor( $record['tutor'] );

		if ( $record['tutor'] !== $tutor ) {
			$changes['tutor'] = array(
				'from' => $record['tutor'],
				'to'   => $tutor,
			);
			$want['tutor']    = $tutor;
		}

		// The sealed code leaves the graduation, whose dates are kept.
		if ( is_array( $record['graduation'] ) && array_key_exists( 'code', $record['graduation'] ) ) {
			$graduation = $record['graduation'];
			unset( $graduation['code'] );
			$want['graduation'] = $graduation;
		}

		if ( array() === $want ) {
			return array(
				'key'     => $record['key'],
				'changes' => array(),
				'code'    => false,
			);
		}

		$written = array();
		$before  = array();

		// Every other field first, then the name, the username and the address last: a request cut short before the
		// address leaves the record holding the address it is found by, and one stored with no address reads as erased
		// (`is_erased()`) only once every other field is blank.
		foreach ( array_merge( array_diff( array_keys( self::FIELDS ), array( 'name', 'username', 'email' ) ), array( 'name', 'username', 'email' ) ) as $field ) {
			if ( ! array_key_exists( $field, $want ) ) {
				continue;
			}

			$before[ $field ] = get_post_meta( $post_id, self::FIELDS[ $field ], false );

			if ( ! self::write_meta( $post_id, self::FIELDS[ $field ], $want[ $field ] ) ) {
				return self::erase_refused( $post_id, $written, $before );
			}

			$written[ $field ] = array(
				'from' => $record[ $field ],
				'to'   => $want[ $field ],
			);
		}

		$row = WPCPM_Institution_Audit::record_enrollment(
			array(
				'kind'       => WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED,
				'enrollment' => $record['key'],
				'subject'    => $record['key'],
				'actor'      => $actor,
				'ground'     => 0 === $actor ? WPCPM_Institution_Audit::GROUND_SYSTEM : WPCPM_Institution_Audit::GROUND_MANAGER,
				'evidence'   => WPCPM_Institution_Audit::EVIDENCE_LIVE,
				'message'    => __( 'Erased at the person\'s request.', 'wpcredits-program-manager' ),
				'data'       => array( 'erased' => true ),
			)
		);

		// An erasure the history cannot hold did not happen: every field goes back as it was, and the refusal names the
		// fields the database would not put back, as a patch's does.
		if ( is_wp_error( $row ) ) {
			return self::erase_refused( $post_id, $written, $before );
		}

		$ordered = array();

		foreach ( array_keys( self::FIELDS ) as $field ) {
			if ( isset( $changes[ $field ] ) ) {
				$ordered[ $field ] = $changes[ $field ];
			}
		}

		return array(
			'key'     => $record['key'],
			'changes' => $ordered,
			'code'    => array_key_exists( 'graduation', $want ),
		);
	}

	/**
	 * A refused erase put back: every field it wrote back as it was, the last first. The record keeps its mark, so the
	 * next erasure of the address takes it up again.
	 *
	 * @param int   $post_id An enrollment's post ID.
	 * @param array $written Field => `array( 'from', 'to' )`, as written.
	 * @param array $before  Field => the meta rows it held before the erase wrote it, or tried to.
	 * @return WP_Error `wpcpm_enr_write`, its data `array( 'changes' => ... )`: the fields not put back.
	 */
	private static function erase_refused( $post_id, array $written, array $before ): WP_Error {
		return self::write_refused( array( 'changes' => self::put_back( $post_id, $written, $before ) ) );
	}

	/**
	 * The refusal of a write to an enrollment whose erasure has begun: it carries an erasure's mark
	 * (`WPCPM_People_Privacy::erasing()`, read past this request's copy of its meta), and until that erasure finishes
	 * no writer but its store's erase writes it. Every writer of a field the erase blanks, and the state move
	 * (`WPCPM_Enrollment_States::move()`), asks it under the lock it writes under, before its first write; the account
	 * is still given or let go (`assign_account()`, `release_account()`). Null for a record that carries no mark.
	 *
	 * @param int $post_id An enrollment's post ID.
	 * @return WP_Error|null `wpcpm_enr_erasing`, or null.
	 */
	public static function erasing_refusal( $post_id ): ?WP_Error {
		return class_exists( 'WPCPM_People_Privacy' ) && WPCPM_People_Privacy::erasing( (int) $post_id ) ? self::being_erased() : null;
	}

	/**
	 * Run work about the enrollment a key names under its person's lock, as a writer outside the store runs it when it
	 * keeps something of the person's keyed to the enrollment (a mentor's note, a call or its attendance, a history
	 * row): the enrollment read again there (`under_person()`, removed ones included), and the work refused before it
	 * starts while the enrollment carries an erasure's mark (`erasing_refusal()`) or once it reads erased
	 * (`is_erased()`), so nothing an erasure deletes is written about the record again. The lock is let go after the
	 * work, on every path. A key no enrollment holds, removed ones included, names no record an erasure finds: the work
	 * runs as it is, with no lock, and is handed null. A refusal as a person being changed is said, once the lock is
	 * let go, as the enrollment then reads: an erasure that ran whole between the reads changed the lock's name.
	 *
	 * @param mixed    $key  An enrollment key, or an old Airtable ID an enrollment came from.
	 * @param callable $work Called with the enrollment read under the lock, or null for a key no enrollment holds.
	 * @return mixed What `$work` returns; or `wpcpm_person_locked` (the lock held elsewhere, or the enrollment moved to
	 *               another person between the reads), `wpcpm_enr_erasing`, `wpcpm_enr_erased`, or
	 *               `wpcpm_enr_unknown` for an enrollment gone between the reads.
	 */
	public static function with_key( $key, callable $work ) {
		$post_id = is_string( $key ) && '' !== trim( $key ) ? self::find_by_key( trim( $key ), true ) : 0;

		if ( 0 === $post_id ) {
			return $work( null );
		}

		$answer = self::under_person(
			$post_id,
			true,
			static function ( array $record ) use ( $work ) {
				$erasing = self::erasing_refusal( $record['post_id'] );

				if ( null !== $erasing ) {
					return $erasing;
				}

				if ( self::is_erased( $record ) ) {
					return self::erased();
				}

				return $work( $record );
			}
		);

		// Refused as a person being changed: an erasure that ran whole between the first read and the lock blanked
		// the address the lock was named by. Nothing was written; the refusal is said as the record now reads.
		if ( $answer instanceof WP_Error && 'wpcpm_person_locked' === $answer->get_error_code() ) {
			self::forget( $post_id );

			$now     = self::get( $post_id );
			$erasing = null === $now ? null : self::erasing_refusal( $post_id );

			if ( null !== $erasing ) {
				return $erasing;
			}

			if ( null !== $now && self::is_erased( $now ) ) {
				return self::erased();
			}
		}

		return $answer;
	}

	/**
	 * Run work on an enrollment under its person's lock, the enrollment read again there: the account, or the stored
	 * address for a person with no account, as `patch()` takes it. A caller that holds the lock already names it
	 * (`$locks`): no lock is taken, and the work runs only when the person of the enrollment is one of theirs.
	 *
	 * Both reads are made afresh (`forget()`): the first, which names the lock (or, under a caller's lock, is the one
	 * the work is given), and the one under the lock.
	 *
	 * @param mixed    $post_id      An enrollment's post ID.
	 * @param bool     $with_removed Whether a removed enrollment is taken too.
	 * @param callable $work         Called with the enrollment read under the lock.
	 * @param array    $locks        The names of the persons' locks the caller holds, or none.
	 * @return mixed What `$work` returns; or `wpcpm_enr_unknown`, `wpcpm_enr_removed`, `wpcpm_person_locked`.
	 */
	private static function under_person( $post_id, $with_removed, callable $work, array $locks = array() ) {
		self::forget( $post_id );

		$record = self::get( $post_id );

		if ( null === $record ) {
			return self::unknown();
		}

		if ( $record['removed'] && ! $with_removed ) {
			return self::removed();
		}

		$email = is_string( $record['email'] ) ? $record['email'] : '';
		$lock  = self::lock_name( $record['user_id'], $email );

		// The caller holds the lock: it is the person's own, or nothing is written.
		if ( array() !== $locks ) {
			return in_array( $lock, $locks, true ) ? $work( $record ) : self::person_locked();
		}

		return self::with_lock(
			$record['user_id'],
			$email,
			static function () use ( $record, $with_removed, $lock, $work ) {
				self::forget( $record['post_id'] );

				$now = self::get( $record['post_id'] );

				if ( null === $now ) {
					return self::unknown();
				}

				if ( $now['removed'] && ! $with_removed ) {
					return self::removed();
				}

				// The account or the address changed between the first read and the lock.
				if ( self::lock_name( $now['user_id'], is_string( $now['email'] ) ? $now['email'] : '' ) !== $lock ) {
					return self::person_locked();
				}

				return $work( $now );
			}
		);
	}

	/**
	 * Let go of this request's copies of an enrollment's post row and meta, so that the next read of it comes from the
	 * database.
	 *
	 * WordPress keeps, for each request, the row and the meta of every post it has read, and answers every later read
	 * from them until the request itself writes that post. A writer that decided from that copy, even one that reads
	 * again under the person's lock, would undo what another request wrote in between: on a live site the window would
	 * be the whole request. Every read that decides what a writer writes, and whose lock it takes, is made after this.
	 * It reads nothing itself. Where WordPress's object cache is not loaded there is no copy to let go of.
	 *
	 * @param mixed $post_id A post ID; anything that is no positive whole number is passed over.
	 * @return void
	 */
	private static function forget( $post_id ): void {
		$post_id = is_numeric( $post_id ) ? (int) $post_id : 0;

		if ( $post_id <= 0 || ! function_exists( 'wp_cache_delete' ) ) {
			return;
		}

		WPCPM_Read_Once::forget_posts();

		wp_cache_delete( $post_id, 'posts' );
		wp_cache_delete( $post_id, 'post_meta' );
	}

	/**
	 * A map with some entries written over it and some taken out, every other entry as it was, in its place.
	 *
	 * @param mixed $stored   The map as stored; anything that is no array is an empty map.
	 * @param array $set      Key => the entry, each whole.
	 * @param array $take_out The keys to take out.
	 * @return array
	 */
	private static function merged( $stored, array $set, array $take_out ): array {
		$map = is_array( $stored ) ? $stored : array();

		foreach ( $set as $key => $value ) {
			$map[ $key ] = $value;
		}

		foreach ( $take_out as $key ) {
			unset( $map[ $key ] );
		}

		return $map;
	}

	/**
	 * Whether an enrollment was erased: its name is the erasure's "Erased" and its address and its username are blank,
	 * as `erase()` leaves them. A person whose name is "Erased" and who still holds an address or a username is no
	 * erased enrollment, and nothing is refused for a name.
	 *
	 * @param array $record An enrollment, as `get()` reads it.
	 * @return bool
	 */
	public static function is_erased( array $record ): bool {
		foreach ( array( 'name', 'email', 'username' ) as $field ) {
			$value = array_key_exists( $field, $record ) ? $record[ $field ] : '';

			if ( self::as_read( $field, $value ) !== self::as_read( $field, self::ERASED[ $field ] ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether a change would give an erased enrollment back what its erasure blanked.
	 *
	 * An erased enrollment is one `is_erased()` knows, read with the record under the lock. On one, a change gives
	 * something back when it gives a field `erase()` blanks any other value than its blank; the tutor any value beside
	 * the name, which the erasure keeps; or the graduation a code.
	 * A field the erasure keeps (the state, the track, the school, the mentor, the dates, the hours, the graduation's
	 * date and day) may be changed as before.
	 *
	 * @param array $record  The enrollment, read under the lock.
	 * @param array $changes Field => the value the change would write.
	 * @return bool
	 */
	private static function gives_back( array $record, array $changes ): bool {
		if ( ! self::is_erased( $record ) ) {
			return false;
		}

		foreach ( $changes as $field => $value ) {
			if ( isset( self::ERASED[ $field ] ) && self::as_read( $field, $value ) !== self::as_read( $field, self::ERASED[ $field ] ) ) {
				return true;
			}

			if ( 'tutor' === $field && self::holds_value( is_array( $value ) ? array_diff_key( $value, array( 'name' => true ) ) : $value ) ) {
				return true;
			}

			if ( 'graduation' === $field && is_array( $value ) && array_key_exists( 'code', $value ) && self::holds_value( $value['code'] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a value holds anything but blanks: a text, a number or a true, at any depth.
	 *
	 * @param mixed $value A value.
	 * @return bool
	 */
	private static function holds_value( $value ): bool {
		if ( is_array( $value ) ) {
			foreach ( $value as $inner ) {
				if ( self::holds_value( $inner ) ) {
					return true;
				}
			}

			return false;
		}

		return '' !== self::as_stored( $value );
	}

	/**
	 * The tutor as an erasure leaves it: the name kept, for the counts by tutor; the address, the official contacts
	 * and anything else beside the name blanked, a list to `array()` and any other value to ''. A tutor stored as
	 * something other than an array is blanked whole.
	 *
	 * @param mixed $tutor The tutor as stored.
	 * @return array
	 */
	private static function erased_tutor( $tutor ): array {
		if ( ! is_array( $tutor ) ) {
			return array();
		}

		foreach ( $tutor as $key => $value ) {
			if ( 'name' !== $key ) {
				$tutor[ $key ] = is_array( $value ) ? array() : '';
			}
		}

		return $tutor;
	}

	/**
	 * A change as `wpcpm_enrollment_changed` hands it to its listeners: a sealed certificate code inside the
	 * graduation's `from` or `to` is the word `sealed`, so that no listener is ever handed a code, sealed or not. The
	 * stored record and the writer's own answer are left as they are.
	 *
	 * @param array $changes Field => `array( 'from' => ..., 'to' => ... )`.
	 * @return array
	 */
	private static function announced( array $changes ): array {
		if ( ! isset( $changes['graduation'] ) || ! is_array( $changes['graduation'] ) ) {
			return $changes;
		}

		foreach ( array( 'from', 'to' ) as $side ) {
			if ( isset( $changes['graduation'][ $side ] ) && is_array( $changes['graduation'][ $side ] ) && array_key_exists( 'code', $changes['graduation'][ $side ] ) && self::holds_value( $changes['graduation'][ $side ]['code'] ) ) {
				$changes['graduation'][ $side ]['code'] = 'sealed';
			}
		}

		return $changes;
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
	 * @param int      $post_id The post, 0 for a new one.
	 * @param bool     $is_new  Whether the record is written whole: a new post, or one half written.
	 * @param bool     $half    Whether the post was half written, its leftover rows deleted first.
	 * @param string   $key     The key a new post is given.
	 * @param int      $author  The account, 0 for a person held by address.
	 * @param array    $want    Field => the value to hold, null for no row.
	 * @param array    $rows    The `_wpcpm_enr_airtable` rows to hold, in order, or null to leave them.
	 * @param array    $hash    The stamp's two parts: the hash given, and the digest of the files written.
	 * @param int      $dropped   The malformed Airtable IDs left out.
	 * @param bool     $unstamped Whether the post holds a key and no stamp: its row names every field it holds.
	 * @param int|null $rollback_author The original author checked under its guard, or null to keep the stored author.
	 * @return array|WP_Error As `fill()`.
	 */
	private static function fill_write( $post_id, $is_new, $half, $key, $author, array $want, $rows, $hash, $dropped, $unstamped = false, $rollback_author = null ) {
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
			self::put_back_rows( $post_id, $before, $is_new, null === $rollback_author ? $before_author : $rollback_author );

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
	 * The part of `patch()` and `patch_entries()` made under the person's lock: the enrollment read again, afresh,
	 * what changes, the writes. For `patch_entries()` the field's new map is built here, from that read.
	 *
	 * @param int        $post_id An enrollment's post ID.
	 * @param array      $changes The changes, checked by `patch()`.
	 * @param array|null $entries `field`, `set` and `unset`, checked by `patch_entries()`; null for a patch.
	 * @param string     $lock    The name of the lock held.
	 * @param int        $actor   Who changes it, 0 for the system.
	 * @param string     $ground  The audit's ground, checked by `patch()`.
	 * @param array      $expect  The values the save was made on, checked by `patch()`; none to compare.
	 * @return array|WP_Error `array( 'key' => string, 'changes' => array, 'error' => WP_Error|null )`, or why nothing
	 *                        was written.
	 */
	private static function patch_locked( $post_id, array $changes, $entries, $lock, $actor, $ground, array $expect = array() ) {
		self::forget( $post_id );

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
			return self::person_locked();
		}

		$erasing = self::erasing_refusal( $post_id );

		if ( null !== $erasing ) {
			return $erasing;
		}

		// A page drawn before somebody else changed the enrollment: nothing is saved, and the page shows it as it is
		// now. A map is compared by its contents, whatever order its keys come back in.
		foreach ( $expect as $field => $value ) {
			if ( self::by_contents( self::as_read( $field, $record[ $field ] ) ) !== self::by_contents( self::as_read( $field, $value ) ) ) {
				return new WP_Error( 'wpcpm_enr_changed', __( 'This enrollment was changed while the page was open, so nothing was saved. Here it is as it is now.', 'wpcredits-program-manager' ) );
			}
		}

		// One map's entries over the map as it is stored now, every other entry kept.
		if ( null !== $entries ) {
			$changes = array( $entries['field'] => self::merged( $record[ $entries['field'] ], $entries['set'], $entries['unset'] ) );
		}

		if ( self::gives_back( $record, $changes ) ) {
			return self::erased();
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

		// The track and the status the student follows on it change only while the enrollment waits for a decision or
		// is enrolled (design 3.3); a value given as it is changes nothing and is no change of the track.
		if ( ( isset( $diff['track'] ) || isset( $diff['status'] ) ) && ! in_array( $record['state'], self::TRACK_STATES, true ) ) {
			return new WP_Error( 'wpcpm_enr_track_state', __( 'The track can be changed only while the enrollment is waiting for a decision or enrolled.', 'wpcredits-program-manager' ) );
		}

		if ( isset( $diff['email'] ) ) {
			$new_email = is_string( $diff['email']['to'] ) ? $diff['email']['to'] : '';

			// A person with no account is found by the address alone: with none, nobody could find them again, and the
			// one-current rule could not hold for them. An account's enrollment may hold no address.
			if ( 0 === $record['user_id'] && '' === $new_email ) {
				return self::cannot_hold( 'email' );
			}

			if ( '' === $new_email ) {
				return self::write_changes( $record['post_id'], $record['key'], $diff, $actor, $ground );
			}

			// The new address's person: its lock taken too, and the lock of the account whose own address it is
			// unless that account's lock is held already, neither waiting; then the whole person asked at it.
			return self::with_lock(
				0,
				$new_email,
				static function () use ( $record, $diff, $new_email, $actor, $ground ) {
					$work = static function () use ( $record, $diff, $new_email, $actor, $ground ) {
						if ( WPCPM_Enrollment_States::is_current( $record['state'] ) && 0 !== self::current_of_person( $record['user_id'], $new_email, $record['post_id'] ) ) {
							return new WP_Error( 'wpcpm_enr_current', __( 'This student already has a current enrollment. Close it first, or change its track.', 'wpcredits-program-manager' ) );
						}

						return self::write_changes( $record['post_id'], $record['key'], $diff, $actor, $ground );
					};

					$account = self::account_at( $new_email );

					return $account > 0 && $account !== $record['user_id'] ? self::with_lock( $account, '', $work ) : $work();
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
					'message'    => WPCPM_Language::for_the_record(
						static function () use ( $written ) {
							return self::history_message( $written );
						}
					),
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
	 * Put back the fields a patch or an erase wrote, the last first, each to the rows it held before.
	 *
	 * @param int   $post_id An enrollment's post ID.
	 * @param array $written Field => `array( 'from', 'to' )`, as written.
	 * @param array $before  Field => the meta rows it held before the write.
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
	 * The history's sentence for the fields a patch wrote, one sentence each, in the order of `FIELDS`: the mentor
	 * ("Mentor changed from %1$s to %2$s.", design 9.4, or "%s was assigned." and "%s was unassigned." when one side is
	 * empty), every other field by its words ("%s changed."), which never show a value. The row stores the mentors by
	 * key, so no row holds a mentor's name; `history_sentence()` names them when the row is drawn, and the track with
	 * them (`track_sentence()`).
	 *
	 * @param array $written Field => `array( 'from', 'to' )`, or a row's data, in which a mentor keeps both.
	 * @param bool  $names   Whether the mentors and the tracks are named (when a row is drawn), or the mentors given by
	 *                       key and the track by its words alone (when it is stored).
	 * @return string
	 */
	private static function history_message( array $written, $names = false ): string {
		$words     = self::field_words();
		$sentences = array();

		foreach ( $written as $field => $pair ) {
			if ( 'mentor' === $field ) {
				$from = is_array( $pair ) && isset( $pair['from'] ) && is_scalar( $pair['from'] ) ? (string) $pair['from'] : '';
				$to   = is_array( $pair ) && isset( $pair['to'] ) && is_scalar( $pair['to'] ) ? (string) $pair['to'] : '';
				$from = $names ? self::mentor_name( $from ) : $from;
				$to   = $names ? self::mentor_name( $to ) : $to;

				if ( '' === $from ) {
					/* translators: %s: the mentor, by name, or by key when no record names them. */
					$sentences[] = sprintf( __( '%s was assigned.', 'wpcredits-program-manager' ), $to );
				} elseif ( '' === $to ) {
					/* translators: %s: the mentor, by name, or by key when no record names them. */
					$sentences[] = sprintf( __( '%s was unassigned.', 'wpcredits-program-manager' ), $from );
				} else {
					/* translators: 1: the mentor before, 2: the mentor after, each by name, or by key when no record names them. */
					$sentences[] = sprintf( __( 'Mentor changed from %1$s to %2$s.', 'wpcredits-program-manager' ), $from, $to );
				}

				continue;
			}

			if ( 'track' === $field && $names && self::has_both( $pair ) ) {
				$sentences[] = self::track_sentence( self::track_name( $pair['from'] ), self::track_name( $pair['to'] ) );

				continue;
			}

			/* translators: %s: what changed on an enrollment, such as "Start date". */
			$sentences[] = sprintf( __( '%s changed.', 'wpcredits-program-manager' ), isset( $words[ $field ] ) ? $words[ $field ] : $field );
		}

		return implode( ' ', $sentences );
	}

	/**
	 * A history row's sentence as it is drawn. A row about a change of an enrollment's mentor or its track stores both
	 * by key (so no row holds a mentor's name): its sentence is built again from its data, the same sentences,
	 * each mentor named by the record that holds the key now, and a key no record holds printed as the key; the track
	 * named as the site names it now. A row about the making of an enrollment is told by where it came from, so an older
	 * one, stored in shorter words, names what was made too. Every other row answers its stored message.
	 *
	 * @param array $entry A row as `WPCPM_Institution_Audit::entries_for_enrollment()` answers it.
	 * @return string
	 */
	public static function history_sentence( array $entry ): string {
		$message = self::old_records_words( isset( $entry['message'] ) && is_scalar( $entry['message'] ) ? (string) $entry['message'] : '' );
		$data    = isset( $entry['data'] ) && is_array( $entry['data'] ) ? $entry['data'] : array();

		if ( isset( $entry['kind'], $data['made'] ) && WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED === $entry['kind'] ) {
			return self::made_message( $data['made'] );
		}

		if ( ! isset( $entry['kind'] ) || WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED !== $entry['kind'] || ( ! self::has_both( $data['mentor'] ?? null ) && ! self::has_both( $data['track'] ?? null ) ) ) {
			return $message;
		}

		return self::history_message( $data, true );
	}

	/**
	 * Whether a history row keeps a field's value before and after.
	 *
	 * @param mixed $pair What the row's data holds of the field.
	 * @return bool
	 */
	private static function has_both( $pair ): bool {
		return is_array( $pair ) && array_key_exists( 'from', $pair ) && array_key_exists( 'to', $pair );
	}

	/**
	 * What a change of the track says once the tracks are named. The same track on both sides is a choice of the track
	 * the record already held, and reads as one that was set.
	 *
	 * @param string $from The track before, '' for none.
	 * @param string $to   The track after, '' for none.
	 * @return string
	 */
	private static function track_sentence( string $from, string $to ): string {
		if ( '' === $to ) {
			/* translators: %s: a track's name. */
			return sprintf( __( 'The track %s was removed.', 'wpcredits-program-manager' ), $from );
		}

		if ( '' === $from || $from === $to ) {
			/* translators: %s: a track's name. */
			return sprintf( __( 'Track set to %s.', 'wpcredits-program-manager' ), $to );
		}

		/* translators: 1: the track before, 2: the track after, each by name. */
		return sprintf( __( 'Track changed from %1$s to %2$s.', 'wpcredits-program-manager' ), $from, $to );
	}

	/**
	 * A track as the history names it: the live track's name, the key itself for one that is not live, or '' for none.
	 *
	 * @param mixed $value A track's key, as the enrollment holds it.
	 * @return string
	 */
	private static function track_name( $value ): string {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';

		if ( '' === $value || ! class_exists( 'WPCPM_Tracks' ) || ! class_exists( 'WPCPM_Program' ) ) {
			return $value;
		}

		foreach ( WPCPM_Tracks::live() as $status => $track ) {
			if ( ! isset( $track['key'] ) || (string) $track['key'] !== $value ) {
				continue;
			}

			$name = (string) ( WPCPM_Program::labels()[ $status ] ?? $track['label'] ?? '' );

			return '' !== $name ? $name : $value;
		}

		return $value;
	}

	/**
	 * What the fill and the move stored in a history row, or as a note's author, in the words a screen shows once the
	 * site keeps the record: the old records, never Airtable by name. Only their own fixed sentences are answered in
	 * other words; every other text, a person's own included, is answered as it is stored, and so is every text while
	 * the site does not keep the record. Nothing stored is changed.
	 *
	 * @param string $text A history row's stored message, or a note's stored author.
	 * @return string
	 */
	public static function old_records_words( $text ): string {
		$text = (string) $text;

		if ( false === stripos( $text, 'Airtable' ) || ! class_exists( 'WPCPM_People' ) || ! WPCPM_People::on_site() ) {
			return $text;
		}

		$plain = trim( $text );

		if ( in_array( $plain, array( 'Filled from Airtable.', __( 'Filled from Airtable.', 'wpcredits-program-manager' ) ), true ) ) {
			return __( 'Brought over from the old records.', 'wpcredits-program-manager' );
		}

		$authors = array(
			'Imported from Airtable',
			'Changed in Airtable',
			'Imported from Airtable (a record comment)',
			__( 'Imported from Airtable', 'wpcredits-program-manager' ),
			__( 'Changed in Airtable', 'wpcredits-program-manager' ),
			__( 'Imported from Airtable (a record comment)', 'wpcredits-program-manager' ),
		);

		if ( in_array( $plain, $authors, true ) ) {
			return __( 'Brought over from the old records', 'wpcredits-program-manager' );
		}

		$end = ' brought over from Airtable.';

		if ( strlen( $plain ) > strlen( $end ) && substr( $plain, -strlen( $end ) ) === $end ) {
			/* translators: %s: a count of notes and record comments, such as "2 notes and 1 record comment". */
			return sprintf( __( '%s brought over from the old records.', 'wpcredits-program-manager' ), substr( $plain, 0, -strlen( $end ) ) );
		}

		return $text;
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
	 * A value as a save's expected value is compared (`patch()`'s `$expect`): an array with its keys sorted, at every
	 * depth, so a page that sends a map's keys back in another order names the same value, while a list, whose keys
	 * are its positions, keeps its order; anything else as it is.
	 *
	 * @param mixed $value A value as `as_read()` reads it.
	 * @return mixed
	 */
	private static function by_contents( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}

		$value = array_map( array( __CLASS__, 'by_contents' ), $value );

		ksort( $value, SORT_STRING );

		return $value;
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
	 * Read afresh for the fill (`listed()`); `insert()` reads the post it finds again itself before it takes it up.
	 *
	 * @param string $key   An enrollment key.
	 * @param bool   $fresh Whether the posts are read from the database itself.
	 * @return int The post ID, 0 for none.
	 */
	private static function half_written( $key, bool $fresh ): int {
		$query = array(
			'post_type'        => self::POST_TYPE,
			'post_status'      => self::ALL_STATUSES,
			'title'            => $key,
			'fields'           => 'ids',
			'numberposts'      => -1,
			'orderby'          => 'ID',
			'order'            => 'ASC',
			'suppress_filters' => true,
		);
		$ids   = $fresh ? self::listed( $query, true ) : get_posts( $query );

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
	 * @param array $rows What its post holds at `META_AIRTABLE`, a row a table.
	 * @return array `students`, `reports` and `feedback`, each a record ID or ''.
	 */
	private static function airtable_of( array $rows ): array {
		$airtable = array_fill_keys( self::AIRTABLE_TABLES, '' );

		foreach ( $rows as $row ) {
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
	 * The refusal while somebody else holds a person's lock, or the person changed under it.
	 *
	 * @return WP_Error
	 */
	private static function person_locked(): WP_Error {
		return new WP_Error( 'wpcpm_person_locked', __( 'Somebody else is changing this student\'s record. Try again in a minute.', 'wpcredits-program-manager' ) );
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
	 * The refusal for a write to an enrollment being erased, or an erase handed a record that does not carry its mark.
	 *
	 * @return WP_Error
	 */
	private static function being_erased(): WP_Error {
		return new WP_Error( 'wpcpm_enr_erasing', __( 'This record is being erased. Run the erasure again in Tools > Erase Personal Data to finish it.', 'wpcredits-program-manager' ) );
	}

	/**
	 * The refusal of a write that would give an erased enrollment back what its erasure blanked, or of work about an
	 * erased enrollment (`with_key()`).
	 *
	 * @return WP_Error
	 */
	private static function erased(): WP_Error {
		return new WP_Error( 'wpcpm_enr_erased', __( 'This enrollment was erased at the person\'s request: what was erased is not written again.', 'wpcredits-program-manager' ) );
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
