<?php
/**
 * Reading a list of students an institution wants enrolled.
 *
 * This file reads and decides; it never writes. It takes the text of a CSV, or the single row a
 * one-student form posts, turns it into cleaned rows, and checks each of them against the two
 * Airtable tables and this site's accounts to give it a verdict. Nothing here creates a record,
 * writes a post, sends mail or touches a superglobal: the staging, the ceilings, the form and
 * the creation loop are separate pieces, and a test asserts this file reaches none of them.
 *
 * The reading is in two halves that can be used apart. `parse()` and `clean_rows()` need no
 * network at all, which is what lets the shape of a school's file be tested exhaustively; only
 * `check_against_base()` goes out, and it only ever reads. Once the site keeps the students' and
 * mentors' record, `check_against_record()` judges the same rows against that record instead and
 * goes out to nothing.
 *
 * @package WPCredits_Program_Manager
 */

defined( 'ABSPATH' ) || exit;

/**
 * Parse and clean the rows of an institution's import.
 *
 * **Nothing here trusts the file.** It arrives from a person outside the program, describing
 * people who are not on this site yet, and it is on its way to a spreadsheet a program manager
 * will open and to an automation that puts a name in a subject line. So the rules below refuse
 * more than a CSV reader usually would, and they refuse loudly: a row that cannot be cleaned is
 * named with its line number rather than quietly dropped, because a school that pasted thirty
 * students and got twenty-eight has to be told which two and why.
 */
final class WPCPM_Institution_Import {

	/**
	 * The most rows one batch may carry.
	 *
	 * A term's intake at the largest institution in the program is a long way under this. What
	 * the ceiling is really for is the file that is not an intake at all: a whole address book,
	 * or a probe. Refused with the count, before a row is parsed.
	 *
	 * @var int
	 */
	const MAX_ROWS = 300;

	/**
	 * The most bytes of CSV that will be read.
	 *
	 * 256KB is around ten times the largest plausible intake as text. The check is on the bytes
	 * rather than on the row count because the row count is not known until the thing has been
	 * parsed, which is the work this ceiling exists to avoid doing.
	 *
	 * @var int
	 */
	const MAX_BYTES = 262144;

	/**
	 * The longest a tutor's name may be.
	 *
	 * The column in the base is free text. This is the form's own ceiling, kept here so a paste
	 * cannot carry a paragraph into a field every roster prints in a table cell.
	 *
	 * @var int
	 */
	const MAX_TUTOR = 120;

	/**
	 * The domain the sample list's example student lives at.
	 *
	 * `WPCPM_Institution_Export::sample_csv()` writes its one row at this domain, a name reserved for
	 * tests that no mailbox can ever belong to. Spelled out here rather than read from that class,
	 * which would make this file load the export for the sake of one string; the import suite
	 * reads the sample's body with this reader and fails the day the two stop agreeing.
	 *
	 * @var string
	 */
	const SAMPLE_DOMAIN = 'example.test';

	/**
	 * A row that can be created.
	 *
	 * @var string
	 */
	const OK = 'ok';

	/**
	 * A row that failed cleaning: named, and not created.
	 *
	 * @var string
	 */
	const INVALID = 'invalid';

	/**
	 * Two rows of the same file describing the same person. Neither is created.
	 *
	 * @var string
	 */
	const DUPLICATE_FILE = 'duplicate-file';

	/**
	 * This student is already on this institution's roster. Not created, and said plainly.
	 *
	 * @var string
	 */
	const EXISTS_HERE = 'exists-here';

	/**
	 * A hit somewhere the institution is not allowed to be told about. Not created.
	 *
	 * **The one verdict whose reason is never shown.** The hit may be a student at another
	 * university, a row nobody has linked yet, or an account on this site belonging to a mentor
	 * or a program manager. Answering each of those differently would turn a preview into a
	 * membership oracle: paste three hundred addresses, read three hundred different answers,
	 * and learn who is in the program. Every one of them gets the same sentence, and the reason
	 * is stored for a program manager to read.
	 *
	 * @var string
	 */
	const BLOCKED = 'blocked';

	/**
	 * Somebody of a similar name is already on this roster. A warning, not a refusal.
	 *
	 * @var string
	 */
	const NEAR_NAME = 'near-name';

	/**
	 * The post that holds one checked list until somebody confirms or cancels it.
	 *
	 * Eighteen characters. `register_post_type()` refuses a name over twenty and returns a
	 * `WP_Error` that nothing reads, so an over-long name is a type that silently does not
	 * exist while `get_posts()` goes on querying it; `bin/test-roles.php` measures every one
	 * this plugin declares, for the release where that happened.
	 *
	 * @var string
	 */
	const POST_TYPE = 'wpcpm_import_batch';

	/** Parse, clean, check and stage. Writes a batch post and nothing in Airtable. */
	const ACTION_CHECK = 'wpcpm_import_check';

	/** Create the clean rows of one staged batch. */
	const ACTION_CONFIRM = 'wpcpm_import_confirm';

	/** The next slice of a batch already being created. */
	const ACTION_CONTINUE = 'wpcpm_import_continue';

	/** Discard a staged batch. */
	const ACTION_CANCEL = 'wpcpm_import_cancel';

	/** Carries on creating when nobody is watching the page. */
	const CRON_TICK = 'wpcpm_import_tick';

	/** Checked, and waiting for somebody to confirm or cancel it. */
	const STATE_STAGED = 'staged';

	/** Being created. Cannot be canceled: some of it exists. */
	const STATE_CREATING = 'creating';

	/** Finished, whatever the mix of created, blocked and failed rows. */
	const STATE_DONE = 'done';

	/** Stopped part way, because the institution or the member stopped being allowed. */
	const STATE_BLOCKED = 'blocked';

	/** The institution the batch is for. Read from here and never from a form. */
	const META_INSTITUTION = '_wpcpm_batch_institution';

	/** One of the four states above. */
	const META_STATE = '_wpcpm_batch_state';

	/** The checked rows, each with its verdict and, once created, its record ID. */
	const META_ROWS = '_wpcpm_batch_rows';

	/** The batch-wide answers: program, start, end, and the confirmation that was ticked. */
	const META_VALUES = '_wpcpm_batch_values';

	/** Columns the file carried that this import does not read, listed back to the school. */
	const META_UNKNOWN = '_wpcpm_batch_unknown';

	/**
	 * What the school typed or sent, for as long as the list is checked and waiting, so that one mistake can be corrected
	 * without typing the rest again. It goes with the list, and the moment the list starts being created.
	 */
	const META_TYPED = '_wpcpm_batch_typed';

	/** When a batch stopped moving, so the purge knows what to count from. */
	const META_SETTLED_AT = '_wpcpm_batch_settled_at';

	/**
	 * How long a finished batch is kept.
	 *
	 * **These rows hold a school's list of names and email addresses**, which is why they are
	 * kept for a bounded time rather than forever. A month is long enough for a program manager
	 * to answer "what did that import actually do" while a school is still asking, and the
	 * created students are on the roster and in Airtable either way: what is thrown away is the
	 * working copy of the list, not the record of the people.
	 *
	 * @var int
	 */
	const KEEP_DONE_DAYS = 30;

	/**
	 * How long a batch nobody confirmed is kept.
	 *
	 * A week, and shorter than a finished one for the reason that it is worth less: nothing was
	 * created from it, so it is a list of names sitting on the site to no end. A school that
	 * still wants those students sends the list again, which the duplicate ladder makes safe.
	 *
	 * @var int
	 */
	const KEEP_STAGED_DAYS = 7;

	/**
	 * How many checks one institution may run in an hour.
	 *
	 * A person correcting a file and trying again does it two or three times. Five is above
	 * that and far below the rate at which somebody would learn anything by feeding addresses
	 * in and reading which came back blocked.
	 *
	 * @var int
	 */
	const CHECKS_PER_HOUR = 5;

	/**
	 * How many rows one institution may have checked in a day.
	 *
	 * Twice the largest intake in the program, so no real term is ever refused, and a ceiling
	 * on the total work a single school can ask of the base whatever it splits it into.
	 *
	 * @var int
	 */
	const ROWS_PER_DAY = 600;

	/**
	 * How many checks one account may run in an hour, beside the school's `CHECKS_PER_HOUR`.
	 *
	 * The school's number, defined from it so the two cannot drift: one coordinator at one school
	 * is held as the school is. Counted for the account whichever school it checks for, so an
	 * account that checks for several schools is held to this many in all.
	 *
	 * @var int
	 */
	const MEMBER_CHECKS_PER_HOUR = self::CHECKS_PER_HOUR;

	/**
	 * How many rows one account may have checked in a day, beside the school's `ROWS_PER_DAY`.
	 *
	 * The school's number, defined from it so the two cannot drift: a coordinator who checks a
	 * list of `MAX_ROWS`, corrects it and checks it again still fits the day. Counted for the
	 * account across every school it checks for.
	 *
	 * @var int
	 */
	const MEMBER_ROWS_PER_DAY = self::ROWS_PER_DAY;

	/**
	 * How many rows of a school's checked lists may come back as ones that cannot be imported in
	 * a day before the school's history says so (`note_unimportable()`).
	 *
	 * @var int
	 */
	const UNIMPORTABLE_PER_DAY = 20;

	/** The kind of the history row that says a day's lists held many rows that could not be imported. */
	const LOG_UNIMPORTABLE = 'import_rows_unimportable';

	/**
	 * How many rows of one account's confirmed lists may be held in a day, once the site keeps the record.
	 *
	 * A held row is one the site knows from outside the school: the preview draws it as a row nobody knows, and the
	 * summary after the list is created counts it among those not enrolled from here. Past this many in a day (counted
	 * by `claim_held()`, across every school the account checks for), the account's next check is refused in the
	 * hour's own words (`may_check()`), so a member cannot go on feeding addresses in to learn who is known.
	 *
	 * @var int
	 */
	const HELD_PER_DAY = 10;

	/** The kind of the history row that says a member's check was refused for the rows their lists held today. */
	const LOG_REFUSED = 'import_refused';

	/**
	 * What an institution's creation lock is called.
	 *
	 * Declared here rather than beside the loop that takes it, because this class owns the
	 * batch and everything in the options table named after one: `delete_all()` has to remove
	 * these, and a module that reads and decides should not have to name a module that writes
	 * in order to tidy up after it.
	 *
	 * @var string
	 */
	const LOCK_PREFIX = 'wpcpm_import_lock_';

	/**
	 * How many addresses go into one query against the base.
	 *
	 * The formula is an `OR()` of one test per value and Airtable has a ceiling on its length,
	 * so three hundred rows are asked about in six requests rather than one that is refused or
	 * three hundred that are throttled.
	 *
	 * @var int
	 */
	const CHUNK = 50;

	/**
	 * The columns this import understands, and what a school may call them.
	 *
	 * Spellings rather than a schema: the file comes from whatever the school's registry
	 * exports, and refusing "E-mail" because the code wanted "email" would send a person back to
	 * edit a header row by hand. Everything is compared after `header_key()` has flattened case,
	 * spaces, dots and dashes, so `Full Name`, `full_name` and `FULL-NAME` are one spelling and
	 * do not each need a line here.
	 *
	 * A column outside this list is not an error. It is listed back to the school so they can
	 * see it was ignored, which is friendlier than refusing a file for carrying a `Notes` column
	 * the registry always exports.
	 *
	 * @return array<string, string[]> Canonical key to accepted header spellings.
	 */
	public static function aliases() {
		$aliases = array(
			'name'           => array( 'name', 'full_name', 'fullname', 'student', 'student_name', 'nombre', 'imie_i_nazwisko' ),
			'email'          => array( 'email', 'e_mail', 'mail', 'email_address', 'correo' ),
			'profile'        => array( 'profile', 'wp_profile', 'wordpress_profile', 'wordpress_org_profile', 'wordpress_org', 'wporg', 'username', 'handle' ),
			'field_of_study' => array( 'field_of_study', 'field', 'study', 'studies', 'course_of_study' ),
			'tutor'          => array( 'tutor', 'tutor_name', 'supervisor' ),
			// Read only to be checked against the batch, never stored on a row: the program and
			// the start date are properties of the whole import, chosen on the form.
			'start_date'     => array( 'start_date', 'start', 'starts', 'internship_start_date' ),
			'program'        => array( 'program', 'programme', 'status', 'track' ),
		);

		/**
		 * Filter the header spellings an import accepts.
		 *
		 * @param array<string, string[]> $aliases Canonical key to accepted spellings.
		 */
		return (array) apply_filters( 'wpcpm_import_aliases', $aliases );
	}

	/**
	 * The columns that end up on a student's record.
	 *
	 * `start_date` and `program` are deliberately absent: they are read from a file only to be
	 * checked against the batch, and a row never carries its own.
	 *
	 * @return string[]
	 */
	public static function columns() {
		return array( 'name', 'email', 'profile', 'field_of_study', 'tutor' );
	}

	/**
	 * Hooks.
	 *
	 * Called from `WPCPM_Institutions::init()` beside the other institution modules.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
		// The same daily event the application retention runs on: one promise about how long
		// this site keeps somebody's name, kept in one place.
		add_action( WPCPM_Institutions::CRON_PURGE, array( __CLASS__, 'purge_batches' ) );
	}

	/**
	 * Remove every trace of the import on uninstall.
	 *
	 * **The batch posts are the reason this method exists.** Each one holds a school's list of
	 * names and email addresses, and until this was written an uninstall left every one of them
	 * in the database: the plugin would be gone and the people would still be there. The locks
	 * go with them, because a request that died holding one leaves a row nothing else would ever
	 * clear, and so does `wpcpm_import_log`, by name: the log of checks a version before 1.123.27
	 * wrote, which names who ran what and which nothing writes or reads now.
	 *
	 * The students created by an import are not touched. They are records in Airtable and
	 * accounts on this site, and both are people rather than plugin state, which is the same
	 * line `uninstall.php` draws everywhere else.
	 *
	 * @return int How many batch posts were removed.
	 */
	public static function delete_all() {
		$removed = 0;

		$found = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);

		foreach ( $found as $post_id ) {
			if ( wp_delete_post( (int) $post_id, true ) ) {
				++$removed;
			}
		}

		delete_option( 'wpcpm_import_log' );

		global $wpdb;

		// One query rather than a read of every institution: a lock is named after a record ID
		// and the institutions this site once knew about are exactly what is being deleted, so
		// there is no list left to walk.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::LOCK_PREFIX ) . '%' ) );

		return $removed;
	}

	/**
	 * Stamp a batch as having stopped moving.
	 *
	 * Called wherever a batch reaches a state it will not leave on its own. Without it the
	 * purge would have to guess from the post's dates, and a post's modified time is not
	 * touched by `update_post_meta()`, so every batch would look as old as its creation.
	 *
	 * What was typed goes too: a list that stopped is corrected by nobody.
	 *
	 * @param int $post_id Batch post ID.
	 */
	public static function settle( $post_id ) {
		self::forget_typed( $post_id );
		update_post_meta( (int) $post_id, self::META_SETTLED_AT, time() );
	}

	/**
	 * Throw away batches nobody needs any more.
	 *
	 * **A batch post is a school's list of names and addresses**, and until this existed there
	 * was no rule that ever removed one: a check run once left those names on the site
	 * indefinitely. Runs on the same daily cron the application retention uses, because they
	 * are the same kind of promise about the same kind of data.
	 *
	 * The two windows are constants rather than settings on purpose. The application retention
	 * is configurable because a program may genuinely want to keep a rejected application for a
	 * year; nobody wants a longer copy of a working list, and a setting would only be a way to
	 * turn a data-protection rule off by accident.
	 *
	 * The locks go too. They are short-lived by design, but a request that died holding one
	 * leaves a row nothing else will ever remove.
	 *
	 * @return int How many batches were deleted.
	 */
	public static function purge_batches() {
		$windows = array(
			self::STATE_DONE    => self::KEEP_DONE_DAYS,
			self::STATE_BLOCKED => self::KEEP_DONE_DAYS,
			self::STATE_STAGED  => self::KEEP_STAGED_DAYS,
		);

		$purged = 0;

		foreach ( $windows as $state => $days ) {
			$cutoff = time() - ( $days * DAY_IN_SECONDS );

			$found = get_posts(
				array(
					'post_type'      => self::POST_TYPE,
					'post_status'    => 'private',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'meta_query'     => array(
						array(
							'key'   => self::META_STATE,
							'value' => $state,
						),
					),
				)
			);

			foreach ( $found as $post_id ) {
				$settled = (int) get_post_meta( $post_id, self::META_SETTLED_AT, true );

				// A staged batch never settles, so its clock starts when it was staged. A
				// finished one that predates the stamp falls back to the same date, which is
				// older than its real one and so only ever deletes it sooner: erring towards
				// keeping a list longer would be the wrong way to be wrong here.
				if ( ! $settled ) {
					$settled = (int) get_post_time( 'U', true, $post_id );
				}

				if ( $settled > $cutoff ) {
					continue;
				}

				// A list whose request about its held and failed rows is open is kept, whatever its age: its rows are
				// where an Administrator reads the names and addresses to write to the school about. Once the request
				// is closed the list goes by its own clock.
				if ( class_exists( 'WPCPM_Institution_Request' ) && WPCPM_Institution_Request::held_for_batch( (int) $post_id, true ) > 0 ) {
					continue;
				}

				if ( wp_delete_post( (int) $post_id, true ) ) {
					++$purged;
				}
			}
		}

		return $purged;
	}

	/**
	 * The tutors this institution has, by name.
	 *
	 * **This institution's own list, kept on the site, and never the program's.** Each school lists its
	 * tutors in the Tutors section of its People card (`WPCPM_Institution_Tutors`), so a picker offering them
	 * tells a school only about its own. It reads nothing from Airtable, which it used to ask for the whole
	 * Tutors table on a half-day cache, and keeps no cache of its own: the list is one read of the school's
	 * record, which WordPress already holds for the request.
	 *
	 * @param string $institution Airtable Institutions record ID.
	 * @return string[] Names, sorted, without duplicates.
	 */
	public static function tutors( $institution ) {
		$institution = trim( (string) $institution );

		if ( ! WPCPM_Mentors_Sync::is_record_id( $institution ) ) {
			return array();
		}

		return WPCPM_Institution_Tutors::names( $institution );
	}

	/**
	 * Register the batch post type.
	 *
	 * Private, unqueryable, and mapped to a capability type nothing is granted, so these are
	 * reachable only through this module's own reads. A batch holds a school's list of names
	 * and addresses; it must not be one URL guess away from anybody.
	 */
	public static function register_post_type() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Import batches', 'wpcredits-program-manager' ),
					'singular_name' => __( 'Import batch', 'wpcredits-program-manager' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => false,
				'show_in_menu'        => false,
				'show_in_rest'        => false,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'supports'            => array( 'title', 'author' ),
				'capability_type'     => array( 'wpcpm_import_batch', 'wpcpm_import_batches' ),
				'map_meta_cap'        => true,
			)
		);
	}

	/**
	 * Whether this institution may run a check at all, before anything is read.
	 *
	 * **Two ceilings, and this is only the half that can be answered early.** The hourly one is
	 * a count of checks, so it is claimed here, before a byte of the file is parsed. The daily
	 * one is a count of rows, and the row count is not known until the file has been read; what
	 * can be said here is whether the day is already full, which refuses the common case
	 * cheaply. `claim_rows()` takes the real number afterwards.
	 *
	 * Both are nuisance controls rather than entitlements. What they are really for is the file
	 * that is not an intake: an address book fed in to see which rows come back blocked. That
	 * reading is answered by the single blank refusal every outside hit gets, and by this.
	 *
	 * Given the account that checks, its own two ceilings are asked beside the school's
	 * (`MEMBER_CHECKS_PER_HOUR`, `MEMBER_ROWS_PER_DAY`), refused under codes of their own
	 * (`member_too_often`, `member_rows_today`) so the account is told its own limit: the
	 * account's hour is claimed first and given back when the school's is then full.
	 *
	 * @param string $institution Airtable Institutions record ID.
	 * @param int    $user_id     The account that checks, or 0 for the school's ceilings alone.
	 * @return array{ok:bool,problem:string,detail:array}
	 */
	public static function may_check( $institution, $user_id = 0 ) {
		$institution = trim( (string) $institution );

		if ( '' === $institution ) {
			return self::refusal( 'no_institution' );
		}

		$user_id = absint( $user_id );

		if ( self::rows_used( $institution ) >= self::ROWS_PER_DAY ) {
			return self::refusal( 'rows_full', array( 'max' => self::ROWS_PER_DAY ) );
		}

		if ( $user_id > 0 && self::rows_used_by( $user_id ) >= self::MEMBER_ROWS_PER_DAY ) {
			return self::refusal( 'member_rows_full', array( 'max' => self::MEMBER_ROWS_PER_DAY ) );
		}

		// Once the site keeps the record, a member whose confirmed lists held more than `HELD_PER_DAY` rows today is
		// refused before anything is claimed, in the words and with the detail of the school's own hour, so the
		// refusal reads as any other too-often one. Administrators are told in the school's history.
		if ( $user_id > 0 && class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() ) {
			$held = self::held_used_by( $user_id );

			if ( $held > self::HELD_PER_DAY ) {
				self::note_held_refusal( $institution, $user_id, $held );

				return self::refusal( 'too_often', array( 'max' => self::CHECKS_PER_HOUR ) );
			}
		}

		$member = $user_id > 0 ? self::member_key( 'import-check', $user_id ) : '';

		if ( '' !== $member && ! WPCPM_Ceiling::claim( $member, self::MEMBER_CHECKS_PER_HOUR, HOUR_IN_SECONDS ) ) {
			return self::refusal( 'member_too_often', array( 'max' => self::MEMBER_CHECKS_PER_HOUR ) );
		}

		if ( ! WPCPM_Ceiling::claim( WPCPM_Ceiling::key( 'import-check', $institution ), self::CHECKS_PER_HOUR, HOUR_IN_SECONDS ) ) {
			if ( '' !== $member ) {
				WPCPM_Ceiling::release( $member, HOUR_IN_SECONDS );
			}

			return self::refusal( 'too_often', array( 'max' => self::CHECKS_PER_HOUR ) );
		}

		return array(
			'ok'      => true,
			'problem' => '',
			'detail'  => array(),
		);
	}

	/**
	 * Claim a file's rows against the day's allowance.
	 *
	 * All of them or none: a batch that would cross the line is refused whole, rather than let
	 * part way in and stopped in the middle with half a school's term created.
	 *
	 * Given the account that checks, its own day is claimed first (`MEMBER_ROWS_PER_DAY`,
	 * refused as `member_rows_today`) and given back when the school's then refuses the list.
	 *
	 * @param string $institution Airtable Institutions record ID.
	 * @param int    $rows        How many rows the file holds.
	 * @param int    $user_id     The account that checks, or 0 for the school's ceiling alone.
	 * @return array{ok:bool,problem:string,detail:array}
	 */
	public static function claim_rows( $institution, $rows, $user_id = 0 ) {
		$rows = max( 0, (int) $rows );

		if ( 0 === $rows ) {
			return array(
				'ok'      => true,
				'problem' => '',
				'detail'  => array(),
			);
		}

		$member = absint( $user_id ) > 0 ? self::member_key( 'import-rows', $user_id ) : '';

		if ( '' !== $member && ! WPCPM_Ceiling::claim( $member, self::MEMBER_ROWS_PER_DAY, DAY_IN_SECONDS, $rows ) ) {
			$used = WPCPM_Ceiling::count( $member, DAY_IN_SECONDS );

			// A day with rows left says to send fewer; a full one cannot take any list.
			return self::refusal(
				$used >= self::MEMBER_ROWS_PER_DAY ? 'member_rows_full' : 'member_rows_today',
				array(
					'max'  => self::MEMBER_ROWS_PER_DAY,
					'used' => $used,
					'rows' => $rows,
				)
			);
		}

		$claimed = WPCPM_Ceiling::claim(
			WPCPM_Ceiling::key( 'import-rows', trim( (string) $institution ) ),
			self::ROWS_PER_DAY,
			DAY_IN_SECONDS,
			$rows
		);

		if ( ! $claimed ) {
			if ( '' !== $member ) {
				WPCPM_Ceiling::release( $member, DAY_IN_SECONDS, $rows );
			}

			$used = self::rows_used( $institution );

			return self::refusal(
				$used >= self::ROWS_PER_DAY ? 'rows_full' : 'rows_today',
				array(
					'max'  => self::ROWS_PER_DAY,
					'used' => $used,
					'rows' => $rows,
				)
			);
		}

		return array(
			'ok'      => true,
			'problem' => '',
			'detail'  => array(),
		);
	}

	/**
	 * The ceiling key of one account's checks or rows.
	 *
	 * @param string $kind    `import-check` or `import-rows`.
	 * @param int    $user_id The account.
	 * @return string
	 */
	public static function member_key( $kind, $user_id ) {
		return WPCPM_Ceiling::key( (string) $kind . '-account', (string) absint( $user_id ) );
	}

	/**
	 * How many rows of this institution's lists checked today could not be imported.
	 *
	 * @param string $institution Airtable Institutions record ID.
	 * @return int
	 */
	public static function unimportable_today( $institution ) {
		return (int) WPCPM_Ceiling::count( WPCPM_Ceiling::key( 'import-unimportable', trim( (string) $institution ) ), DAY_IN_SECONDS );
	}

	/**
	 * Count a checked list's rows that cannot be imported, and note a day of many.
	 *
	 * The rows counted are the `BLOCKED` ones, whose reason only the base's answer gave and which
	 * the school is told nothing more about. Counted per school and day; when a day's count first
	 * passes `UNIMPORTABLE_PER_DAY`, one row goes to the school's history saying how many, with
	 * the account whose list passed it, and no more rows that day. No email, and nothing about a
	 * student: no address, no name.
	 *
	 * @param string $institution Airtable Institutions record ID.
	 * @param int    $user_id     The account that checked the list.
	 * @param array  $rows        The rows as `check_against_base()` judged them.
	 * @param string $ground      The ground the account checked it on.
	 * @return bool Whether a history row was written.
	 */
	public static function note_unimportable( $institution, $user_id, array $rows, $ground ) {
		$institution = trim( (string) $institution );
		$blocked     = 0;

		foreach ( $rows as $row ) {
			if ( is_array( $row ) && isset( $row['verdict'] ) && self::BLOCKED === $row['verdict'] ) {
				++$blocked;
			}
		}

		if ( '' === $institution || 0 === $blocked ) {
			return false;
		}

		// Counted as the import's rows are, in one claim of the list's amount. The school's day
		// holds no more rows than `ROWS_PER_DAY`, so its count of these holds no more either.
		WPCPM_Ceiling::claim( WPCPM_Ceiling::key( 'import-unimportable', $institution ), self::ROWS_PER_DAY, DAY_IN_SECONDS, $blocked );

		$count = self::unimportable_today( $institution );

		// Once a day: a limit of one is exact within its window, and its window is the count's.
		if ( $count <= self::UNIMPORTABLE_PER_DAY || ! WPCPM_Ceiling::claim( WPCPM_Ceiling::key( 'import-unimportable-noted', $institution ), 1, DAY_IN_SECONDS ) ) {
			return false;
		}

		$user_id = absint( $user_id );

		WPCPM_Institution_Audit::record(
			array(
				'kind'        => self::LOG_UNIMPORTABLE,
				'institution' => $institution,
				'subject'     => (string) $user_id,
				'actor'       => $user_id,
				'ground'      => (string) $ground,
				'evidence'    => WPCPM_Institution_Audit::EVIDENCE_LIVE,
				'message'     => sprintf(
					/* translators: %d: how many rows of the day's checked lists could not be imported. */
					__( '%d rows of that day\'s lists could not be imported by the time of this check.', 'wpcredits-program-manager' ),
					$count
				),
				'data'        => array(
					'rows' => $count,
					'user' => $user_id,
				),
			)
		);

		return true;
	}

	/**
	 * How many rows this institution has had checked today.
	 *
	 * @param string $institution Airtable Institutions record ID.
	 * @return int
	 */
	public static function rows_used( $institution ) {
		return (int) WPCPM_Ceiling::count( WPCPM_Ceiling::key( 'import-rows', trim( (string) $institution ) ), DAY_IN_SECONDS );
	}

	/**
	 * How many rows one account has had checked today, across every school it checks for (`MEMBER_ROWS_PER_DAY`).
	 *
	 * @param int $user_id The account.
	 * @return int
	 */
	public static function rows_used_by( $user_id ) {
		return (int) WPCPM_Ceiling::count( self::member_key( 'import-rows', $user_id ), DAY_IN_SECONDS );
	}

	/**
	 * How many rows of one account's confirmed lists were held today, across every school (`claim_held()`).
	 *
	 * @param int $user_id The account.
	 * @return int
	 */
	public static function held_used_by( $user_id ) {
		return (int) WPCPM_Ceiling::count( WPCPM_Ceiling::key( 'import-held-member', (string) absint( $user_id ) ), DAY_IN_SECONDS );
	}

	/**
	 * Count rows of a confirmed list that were held, for the account that confirmed it: no limit here, the count is
	 * what `may_check()` reads against `HELD_PER_DAY`. Nothing for no account or no row.
	 *
	 * @param int $user_id The account.
	 * @param int $count   How many of the list's rows were held.
	 * @return bool Whether anything was counted.
	 */
	public static function claim_held( $user_id, $count ) {
		$user_id = absint( $user_id );
		$count   = (int) $count;

		if ( 0 === $user_id || $count < 1 ) {
			return false;
		}

		return WPCPM_Ceiling::claim( WPCPM_Ceiling::key( 'import-held-member', (string) $user_id ), PHP_INT_MAX, DAY_IN_SECONDS, $count );
	}

	/**
	 * Tell the school's history that a member's check was refused for the rows their lists held today.
	 *
	 * One row a day for a member at a school, however often the refused member presses again, as the module's other
	 * counted refusal is written once a day (`note_unimportable()`): the member as actor, on the member's ground, with
	 * the count and no student in it.
	 *
	 * @param string $institution Airtable Institutions record ID.
	 * @param int    $user_id     The member.
	 * @param int    $held        How many rows the member's lists held today.
	 * @return bool Whether a history row was written.
	 */
	private static function note_held_refusal( $institution, $user_id, $held ) {
		if ( '' === $institution || ! WPCPM_Ceiling::claim( WPCPM_Ceiling::key( 'import-held-noted', $institution, (string) $user_id ), 1, DAY_IN_SECONDS ) ) {
			return false;
		}

		$written = WPCPM_Institution_Audit::record(
			array(
				'kind'        => self::LOG_REFUSED,
				'institution' => $institution,
				'subject'     => (string) $user_id,
				'actor'       => $user_id,
				'ground'      => WPCPM_Institution_Audit::GROUND_MEMBER,
				'evidence'    => WPCPM_Institution_Audit::EVIDENCE_LIVE,
				'message'     => sprintf(
					/* translators: %d: how many rows of a member's lists may be held in a day. */
					__( 'A list check was refused: this member\'s lists held more than %d students known elsewhere today.', 'wpcredits-program-manager' ),
					self::HELD_PER_DAY
				),
				'data'        => array( 'held' => (int) $held ),
			)
		);

		return ! is_wp_error( $written );
	}

	/**
	 * The batch this institution has in hand, staged or part way through being created.
	 *
	 * **One list at a time**, so a school cannot stage six lists and confirm them in an order
	 * nobody intended. A list nobody has confirmed yet is in hand, and so is a batch being
	 * created: a school allowed to send a second list while the first was half created would
	 * have two imports writing to one roster with one lock between them. Refusing the second
	 * check is the caller's business rather than this method's; this is the question the screen
	 * and the check handler both ask, and a staged batch is the answer before a creating one.
	 *
	 * A `done` or `blocked` batch is not in hand: the first has finished and the second has
	 * stopped for good, and neither may keep a school from importing again. That the students
	 * already created are not created twice is the duplicate ladder's job, and it can do it,
	 * because every created row was put on this institution's roster the moment it was made.
	 *
	 * @param string $institution Airtable Institutions record ID.
	 * @return int Post ID, or 0.
	 */
	public static function active_for( $institution ) {
		$staged = self::in_state( $institution, self::STATE_STAGED );

		return $staged > 0 ? $staged : self::in_state( $institution, self::STATE_CREATING );
	}

	/**
	 * One institution's batch in one state.
	 *
	 * Two queries rather than one with an `IN`: the states are asked about in a fixed order,
	 * so a school with a staged list and a stalled one is shown the staged one every time
	 * rather than whichever the database preferred.
	 *
	 * @param string $institution Airtable Institutions record ID.
	 * @param string $state       One of the four batch states.
	 * @return int Post ID, or 0.
	 */
	private static function in_state( $institution, $state ) {
		$found = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'private',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_query'     => array(
					array(
						'key'   => self::META_INSTITUTION,
						'value' => trim( (string) $institution ),
					),
					array(
						'key'   => self::META_STATE,
						'value' => (string) $state,
					),
				),
			)
		);

		return empty( $found ) ? 0 : (int) $found[0];
	}

	/**
	 * Store a checked list, and answer with its post ID.
	 *
	 * **The institution is written here and read from here for the whole life of the batch.**
	 * Every later handler reads `_wpcpm_batch_institution` off the post rather than off the
	 * request, so a confirm posted by somebody who has since moved, or forged with another
	 * school's ID in the form, still decides against the institution the batch was staged for.
	 *
	 * @param string $institution Airtable Institutions record ID, from `resolve_institution()`.
	 * @param int    $author      The member who ran the check.
	 * @param array  $values      Batch-wide answers: `status`, `start`, `end`, `confirmed`.
	 * @param array  $rows        Checked rows.
	 * @param array  $unknown     Columns the file carried that this import does not read.
	 * @param array  $typed       What was typed: the form's `page`, and its `values` by field.
	 * @return int Post ID, or 0 when the post could not be created.
	 */
	public static function stage( $institution, $author, array $values, array $rows, array $unknown = array(), array $typed = array() ) {
		$institution = trim( (string) $institution );

		if ( '' === $institution ) {
			return 0;
		}

		$post_id = wp_insert_post(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'private',
				'post_author' => (int) $author,
				// Never a name from the file. A post title is the one field of a private post
				// that tends to escape into an admin list or a search result, and this one is
				// read by nobody: the screen renders the rows, not the title.
				'post_title'  => sprintf( 'Import %s', $institution ),
			),
			true
		);

		if ( is_wp_error( $post_id ) || ! $post_id ) {
			return 0;
		}

		update_post_meta( $post_id, self::META_INSTITUTION, $institution );
		update_post_meta( $post_id, self::META_STATE, self::STATE_STAGED );
		update_post_meta( $post_id, self::META_VALUES, $values );
		// The file's words as slashed copies: post meta unslashes what it is handed and the rows
		// and headers were read unslashed, so a backslash in a name would otherwise be gone.
		update_post_meta( $post_id, self::META_ROWS, wp_slash( $rows ) );
		update_post_meta( $post_id, self::META_UNKNOWN, wp_slash( array_values( $unknown ) ) );

		if ( array() !== $typed ) {
			update_post_meta( $post_id, self::META_TYPED, wp_slash( $typed ) );
		}

		return (int) $post_id;
	}

	/**
	 * What was typed for a list that is checked and waits for its reader.
	 *
	 * @param int $post_id Batch post ID.
	 * @return array{page:string,values:array<string,string>}|array{} Empty for a list in any other state, for one checked
	 *                                                                before what was typed was kept, and for none.
	 */
	public static function typed( $post_id ): array {
		$batch = self::batch( $post_id );
		$typed = is_array( $batch ) && self::STATE_STAGED === $batch['state'] ? get_post_meta( (int) $post_id, self::META_TYPED, true ) : array();

		if ( ! is_array( $typed ) || ! isset( $typed['page'], $typed['values'] ) || ! is_string( $typed['page'] ) || ! is_array( $typed['values'] ) ) {
			return array();
		}

		return array(
			'page'   => $typed['page'],
			'values' => array_map( 'strval', array_filter( $typed['values'], 'is_scalar' ) ),
		);
	}

	/**
	 * Drop what was typed for a list, which is personal data nobody can correct any more once the list is being created.
	 *
	 * @param int $post_id Batch post ID.
	 */
	public static function forget_typed( $post_id ): void {
		delete_post_meta( (int) $post_id, self::META_TYPED );
	}

	/**
	 * One batch, or null.
	 *
	 * @param int $post_id Batch post ID.
	 * @return array|null `institution`, `state`, `values`, `rows`, `unknown`, `author`.
	 */
	public static function batch( $post_id ) {
		$post_id = (int) $post_id;
		$post    = get_post( $post_id );

		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return null;
		}

		$rows    = get_post_meta( $post_id, self::META_ROWS, true );
		$values  = get_post_meta( $post_id, self::META_VALUES, true );
		$unknown = get_post_meta( $post_id, self::META_UNKNOWN, true );

		return array(
			'id'          => $post_id,
			'institution' => (string) get_post_meta( $post_id, self::META_INSTITUTION, true ),
			'state'       => (string) get_post_meta( $post_id, self::META_STATE, true ),
			'values'      => is_array( $values ) ? $values : array(),
			'rows'        => is_array( $rows ) ? $rows : array(),
			'unknown'     => is_array( $unknown ) ? $unknown : array(),
			'author'      => (int) $post->post_author,
		);
	}

	/**
	 * Discard a staged batch.
	 *
	 * **Only a staged one.** A batch being created, or one that has finished, has records in
	 * Airtable behind it: deleting the post would leave those rows with nothing on this site
	 * that remembers why they exist, and the `Site import key` on them pointing at a batch that
	 * is gone. The screen says so rather than offering a control that would lie.
	 *
	 * @param int $post_id Batch post ID.
	 * @return bool Whether it was deleted.
	 */
	public static function cancel( $post_id ) {
		// Read past this request's copy: a check of a corrected list takes its time, and the list may have started being
		// created since.
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( (int) $post_id, 'post_meta' );
		}

		$batch = self::batch( $post_id );

		if ( ! is_array( $batch ) || self::STATE_STAGED !== $batch['state'] ) {
			return false;
		}

		return (bool) wp_delete_post( (int) $post_id, true );
	}

	/**
	 * A refusal, in the shape the ceilings answer with.
	 *
	 * @param string $problem Key.
	 * @param array  $detail  Whatever the caller needs to say it.
	 * @return array{ok:bool,problem:string,detail:array}
	 */
	private static function refusal( $problem, array $detail = array() ) {
		return array(
			'ok'      => false,
			'problem' => (string) $problem,
			'detail'  => $detail,
		);
	}

	/**
	 * Turn the text of a CSV into rows.
	 *
	 * @param string $text  The file's bytes, or the contents of the paste box.
	 * @param array  $batch Batch values to check a `start_date` or `program` column against:
	 *                      `status` and `start`. An empty array skips that check.
	 * @return array{ok:bool,problem:string,detail:array,rows:array,unknown:array,whole:bool,delimiter:string}
	 *         `whole` says whether every column of the header was read; `problem` is one of `empty`, `too_large`, `not_utf8`, `no_header`, `no_columns`,
	 *         `no_rows`, `too_many_rows`, `batch_mismatch`, and `detail` carries whatever the
	 *         caller needs to say it: a count, a list of missing columns, a list of line numbers.
	 */
	public static function parse( $text, array $batch = array() ) {
		$text = (string) $text;

		if ( strlen( $text ) > self::MAX_BYTES ) {
			return self::refuse(
				'too_large',
				array(
					'bytes' => strlen( $text ),
					'max'   => self::MAX_BYTES,
				)
			);
		}

		// A byte order mark is what Excel writes and what every naive parser then reads as part
		// of the first header's name, so `Name` arrives as `\xEF\xBB\xBFName` and matches
		// nothing. Stripped before the encoding check, since the mark is valid UTF-8 and would
		// pass it either way.
		$text = preg_replace( '/^\xEF\xBB\xBF/', '', $text );

		// **Refused rather than repaired.** A Latin-1 export is the common way this arrives and
		// the temptation is to convert it, but a converter has to guess the source encoding, and
		// guessing wrong turns "Fidélitas" into "FidÃ©litas" on a record that is then created,
		// synced and printed on a report. A person can re-export as UTF-8 in one click; nobody
		// can un-mangle a name once it is in the base.
		if ( ! mb_check_encoding( $text, 'UTF-8' ) ) {
			return self::refuse( 'not_utf8', array() );
		}

		if ( '' === trim( $text ) ) {
			return self::refuse( 'empty', array() );
		}

		$delimiter = self::delimiter( $text );
		$lines     = self::read_csv( $text, $delimiter );

		if ( empty( $lines ) ) {
			return self::refuse( 'no_header', array() );
		}

		$header  = array_shift( $lines );
		$map     = self::map_header( $header );
		$missing = array_values( array_diff( array( 'name', 'email' ), array_keys( $map['columns'] ) ) );

		// Name and email are what a student record cannot be created without. Everything else
		// this import reads is optional, so a file with only those two columns is a valid file.
		if ( ! empty( $missing ) ) {
			return self::refuse(
				'no_columns',
				array(
					'missing' => $missing,
					'found'   => array_keys( $map['columns'] ),
				)
			);
		}

		$rows     = array();
		$mismatch = array();
		$line     = 1;

		foreach ( $lines as $cells ) {
			++$line;

			// A trailing newline gives one empty row, and a school's export often carries a run
			// of them. An empty row is not a person and not a mistake, so it is dropped without
			// being counted or named.
			if ( self::is_blank( $cells ) ) {
				continue;
			}

			$row = array( 'line' => $line );

			foreach ( $map['columns'] as $key => $index ) {
				$row[ $key ] = isset( $cells[ $index ] ) ? trim( (string) $cells[ $index ] ) : '';
			}

			// The program and the start date belong to the batch, so a column carrying them may
			// only agree. Disagreeing is not a row-level problem to be cleaned away: it means
			// the file describes a different import from the one the form describes, and one of
			// the two is wrong in a way only the person can settle.
			if ( ! empty( $batch ) && ! self::agrees_with_batch( $row, $batch ) ) {
				$mismatch[] = $line;
			}

			foreach ( array( 'start_date', 'program' ) as $checked ) {
				unset( $row[ $checked ] );
			}

			$rows[] = $row;

			if ( count( $rows ) > self::MAX_ROWS ) {
				return self::refuse( 'too_many_rows', array( 'max' => self::MAX_ROWS ) );
			}
		}

		if ( ! empty( $mismatch ) ) {
			return self::refuse( 'batch_mismatch', array( 'lines' => $mismatch ) );
		}

		if ( empty( $rows ) ) {
			return self::refuse( 'no_rows', array() );
		}

		return array(
			'ok'        => true,
			'problem'   => '',
			'detail'    => array(),
			'rows'      => $rows,
			'unknown'   => $map['unknown'],
			'whole'     => count( $map['columns'] ) === count( $header ),
			'delimiter' => $delimiter,
		);
	}

	/**
	 * Clean one row and give it a verdict.
	 *
	 * **The rule the whole method follows**: a field a record cannot be created without refuses
	 * the row when it fails; an optional field that fails is dropped, named in `warnings`, kept as
	 * it was typed in `left_out` (reason => what was typed), and the row goes on. So a mistyped field of study costs a school one column and not one
	 * student, while a name that is not a name costs them the row, which is the only honest
	 * answer when the record would carry it.
	 *
	 * @param array $raw One row from `parse()`.
	 * @return array The row with `verdict`, `problems`, `warnings` and `left_out`, plus `email_key` and
	 *               `handle` for the duplicate ladder to compare on.
	 */
	public static function clean_row( array $raw ) {
		$row = array(
			'line'           => isset( $raw['line'] ) ? (int) $raw['line'] : 0,
			'name'           => '',
			'email'          => '',
			'email_key'      => '',
			'profile'        => '',
			'handle'         => '',
			'field_of_study' => '',
			'tutor'          => '',
			'verdict'        => self::OK,
			'problems'       => array(),
			'warnings'       => array(),
			'left_out'       => array(),
			// Written by the ladder, and present from the start so every row has one shape:
			// `detail` is what the institution is shown about this verdict, `manager_reason` is
			// what only a program manager sees. A renderer reading a key that exists on some
			// rows and not others is how one of them ends up printed by accident.
			'detail'         => array(),
			'manager_reason' => '',
		);

		$raw_name = isset( $raw['name'] ) ? (string) $raw['name'] : '';
		$name     = self::text( $raw_name );

		if ( '' === $name ) {
			$row['problems'][] = 'name_missing';
		} elseif ( self::has_control( $raw_name ) ) {
			// **On the raw cell, and before `text()` has run.** `sanitize_text_field()` removes
			// tabs and newlines, so a check made after it can never see the thing it is looking
			// for: a name arriving with a tab in it is a row torn out of another table, and it
			// would have been silently repaired into a plausible name instead of refused.
			$row['problems'][] = 'name_control';
		} elseif ( self::is_formula( $name ) ) {
			// **A name is exported to a spreadsheet by every program manager who runs a report,
			// and it lands in the subject line of the welcome automation.** A leading `=`, `+`,
			// `-` or `@` is a formula to Excel, Numbers and Sheets alike, so a cell reading
			// `=HYPERLINK(...)` becomes a live link in somebody's download. No real name begins
			// with those characters, so refusing costs nobody anything. Prefixing an apostrophe
			// is what the exports do; here, where the value is about to be created rather than
			// printed, the row is refused instead - the apostrophe would end up in the base and
			// then in the student's certificate.
			$row['problems'][] = 'name_formula';
		} elseif ( mb_strlen( $name ) < 2 || mb_strlen( $name ) > 200 ) {
			$row['problems'][] = 'name_length';
		} else {
			$row['name'] = $name;
		}

		$email = sanitize_email( isset( $raw['email'] ) ? trim( (string) $raw['email'] ) : '' );

		if ( '' === $email ) {
			$row['problems'][] = 'email_missing';
		} elseif ( ! is_email( $email ) ) {
			$row['problems'][] = 'email_invalid';
		} elseif ( self::is_sample_address( $email ) ) {
			// **The sample list's example student is not a student.** The list a school downloads
			// holds one row at this domain, and a school that sends it back unchanged would otherwise
			// create the example student, with the welcome automation writing to an address nobody reads.
			// Refused as a failed address is, with `email` left empty and a reason of its own, so
			// the row says it is the example and the rows beside it import as usual.
			$row['problems'][] = 'email_sample';
		} else {
			$row['email'] = $email;
			// Everything downstream compares on this and never on the printed address: Airtable
			// holds addresses as they were typed, and `Anna@institution.example` and
			// `anna@institution.example` are the same mailbox and the same person.
			$row['email_key'] = strtolower( trim( $email ) );
		}

		$profile = isset( $raw['profile'] ) ? trim( (string) $raw['profile'] ) : '';

		if ( '' !== $profile ) {
			$handle = self::handle_typed( $profile );

			if ( '' === $handle ) {
				// Optional, so the row survives without it. Named, because a school that pasted
				// a column of profiles would otherwise never learn that none of them were read.
				$row['warnings'][] = 'profile_unreadable';

				$row['left_out']['profile_unreadable'] = self::as_typed( $profile );
			} else {
				$row['handle'] = $handle;
				// Stored canonically rather than as typed. The base holds these as URLs, the
				// duplicate ladder compares handles, and a column of `@handle`, `handle` and
				// three spellings of the URL is what a school's file actually contains.
				$row['profile'] = 'https://profiles.wordpress.org/' . $handle . '/';
			}
		}

		$study = isset( $raw['field_of_study'] ) ? trim( (string) $raw['field_of_study'] ) : '';

		if ( '' !== $study ) {
			$matched = self::match_choice( $study, WPCPM_Institution_Student_Form::choices( 'field_of_study' ) );

			if ( '' === $matched ) {
				// `create_records()` sends no typecast, so a value spelled any other way is a 422
				// for the whole record. Dropping the field is what keeps one misspelling from
				// costing the school the student.
				$row['warnings'][] = 'field_of_study_unknown';

				$row['left_out']['field_of_study_unknown'] = self::as_typed( $study );
			} else {
				$row['field_of_study'] = $matched;
			}
		}

		$raw_tutor = isset( $raw['tutor'] ) ? (string) $raw['tutor'] : '';
		$tutor     = self::text( $raw_tutor );

		if ( '' !== $tutor ) {
			if ( self::is_formula( $tutor ) || self::has_control( $raw_tutor ) ) {
				// The same reasoning as the name, and the same characters. Optional here, so it
				// is dropped rather than refusing a student their place over a staff member's
				// name in the wrong column.
				$row['warnings'][] = 'tutor_rejected';

				$row['left_out'][ self::is_formula( $tutor ) ? 'tutor_formula' : 'tutor_control' ] = self::as_typed( $raw_tutor );
			} elseif ( mb_strlen( $tutor ) > self::MAX_TUTOR ) {
				$row['warnings'][] = 'tutor_too_long';

				$row['left_out']['tutor_too_long'] = self::as_typed( $raw_tutor );
			} else {
				$row['tutor'] = $tutor;
			}
		}

		if ( ! empty( $row['problems'] ) ) {
			$row['verdict'] = self::INVALID;
		}

		return $row;
	}

	/**
	 * Clean every row, then find the people described twice in one file.
	 *
	 * **Both rows are blocked, never one of them.** A file listing the same address twice is a
	 * file whose author has lost track of it, and picking one of the two to create would be this
	 * plugin deciding which of a school's two lines was the real one. Naming both, with the line
	 * numbers, hands that back to the person who can answer it.
	 *
	 * The comparison runs on `email_key` and on the WordPress.org handle separately, because two
	 * rows can carry one person under two addresses, and a handle is as much an identity here as
	 * a mailbox is.
	 *
	 * @param array $rows Rows from `parse()`.
	 * @return array Cleaned rows, in file order.
	 */
	public static function clean_rows( array $rows ) {
		$clean = array();

		foreach ( $rows as $raw ) {
			$clean[] = self::clean_row( (array) $raw );
		}

		foreach ( array( 'email_key', 'handle' ) as $field ) {
			$seen = array();

			foreach ( $clean as $index => $row ) {
				$value = isset( $row[ $field ] ) ? (string) $row[ $field ] : '';

				// A row already refused for its own reasons is not compared: it is not going to
				// be created, so calling it somebody's duplicate as well would only bury the
				// reason it was actually refused.
				if ( '' === $value || self::INVALID === $row['verdict'] ) {
					continue;
				}

				if ( ! isset( $seen[ $value ] ) ) {
					$seen[ $value ] = $index;
					continue;
				}

				$first = $seen[ $value ];

				foreach ( array( $first, $index ) as $hit ) {
					$clean[ $hit ]['verdict'] = self::DUPLICATE_FILE;
				}

				// Each row names the other, so neither preview line is the one that has to be
				// read alongside its partner to make sense.
				$clean[ $index ]['duplicate_of'] = $clean[ $first ]['line'];
				$clean[ $first ]['duplicate_of'] = $clean[ $index ]['line'];
			}
		}

		return $clean;
	}

	/**
	 * Check cleaned rows against the base and this site.
	 *
	 * **Six steps, and the institution learns the answer to only one of them.** A row that hits
	 * this institution's own roster is told so, in detail, because it is their own list. A row
	 * that hits anything else is told it cannot be imported from here and nothing more: which
	 * other university, whether the person has an account, whether a record exists at all are
	 * all facts about people outside this school, and a preview that answered them per row would
	 * be a lookup service for anyone who could paste a list of addresses.
	 *
	 * Rows already refused by the cleaner are not looked up: they are not going to be created,
	 * and asking about them would spend requests to change nothing.
	 *
	 * @param array          $rows        Rows from `clean_rows()`.
	 * @param string         $institution Airtable Institutions record ID this import is for.
	 * @param WPCPM_Airtable $airtable    A configured client.
	 * @param array          $settings    Plugin settings, for the two table IDs.
	 * @return array|WP_Error The rows with their verdicts, or the first error from the base.
	 */
	public static function check_against_base( array $rows, $institution, $airtable, array $settings ) {
		$fields  = WPCPM_Mentors_Sync::fields();
		$pending = array();

		foreach ( $rows as $index => $row ) {
			if ( self::OK === $row['verdict'] ) {
				$pending[ $index ] = $row;
			}
		}

		if ( empty( $pending ) ) {
			return $rows;
		}

		$emails  = array();
		$handles = array();

		foreach ( $pending as $row ) {
			if ( '' !== $row['email_key'] ) {
				$emails[] = $row['email_key'];
			}

			// Under three characters is not a handle worth a substring search: `FIND('an', ...)`
			// matches most of the base and every one of those rows would then be discarded in
			// PHP, which is a request spent to learn nothing.
			if ( '' !== $row['handle'] && mb_strlen( $row['handle'] ) >= 3 ) {
				$handles[] = $row['handle'];
			}
		}

		$students = self::lookup_by_email( $airtable, $settings['students_table'], $fields['student_email'], $emails, $fields, 'students' );

		if ( is_wp_error( $students ) ) {
			return $students;
		}

		$reports = self::lookup_by_email( $airtable, $settings['reports_table'], $fields['report_email'], $emails, $fields, 'reports' );

		if ( is_wp_error( $reports ) ) {
			return $reports;
		}

		$by_handle = self::lookup_by_handle( $airtable, $settings, $fields, $handles );

		if ( is_wp_error( $by_handle ) ) {
			return $by_handle;
		}

		$roster = WPCPM_Roster_Index::rows( $institution );

		foreach ( $pending as $index => $row ) {
			$rows[ $index ] = self::judge( $row, $institution, $students, $reports, $by_handle, $roster );
		}

		return $rows;
	}

	/**
	 * Check cleaned rows against the site's own record, once the site keeps the students' and mentors' record.
	 *
	 * **The same order as `check_against_base()`, and the same promise, kept harder.** This school's own roster comes
	 * first, read from the record (`WPCPM_People::roster_rows()`, every enrollment at this school that a roster shows,
	 * current or not): a row whose address is on it is `EXISTS_HERE`, with the name, the state's one word
	 * (`WPCPM_Enrollment_States::words()`), the start and the enrollment's key, as a member reads it on that roster
	 * anyway. Then a resemblance to a name on the same rows is `NEAR_NAME`, as today.
	 *
	 * About anybody else, nothing at all. A row whose address or WordPress.org username the site knows from anywhere
	 * else gets the verdict a row nobody knows would get (`OK`, or `NEAR_NAME` for the same resemblance), so the
	 * preview draws, counts and says it exactly as it draws an unknown row: "Ready to create." What sets it apart is
	 * `held` (true; false on every other row judged here) and a `manager_reason`, which only the staged batch keeps,
	 * for an Administrator, and from which the creation loop enrolls nobody. `detail` stays as an unknown row's. The
	 * reasons, the first that holds named: `enrollment here, not on the roster` (an enrollment of this school that no
	 * roster shows: Spam or Duplicated), `enrollment elsewhere` (an
	 * enrollment of any state that stores the address, whoever holds it, or one held by the account that has the
	 * address, whatever address it stores; at another school or at none), `username on a record` (an enrollment whose
	 * WordPress.org username is the row's), `registration` (one that holds the address,
	 * `WPCPM_Student_Registration::held_for()`), `mentor record` (one of any state with the address), `account on this
	 * site` (an account of any kind with the address). An erased enrollment keeps no address and no username, so it
	 * holds nothing.
	 *
	 * **Every row costs the same reads, known or not**, so the time a check takes says nothing either: the roster once;
	 * for each address one accounts query, for the account's ID and address alone (a found account's meta is never
	 * read), and one registration lookup; then, once for the whole list, one query of the enrollments that store an
	 * address or a username of the list, one query of the enrollments of the accounts found (asked for no post when
	 * none was found, but asked all the same), and every mentor record. Nothing here reads more because an earlier read
	 * found somebody. What still differs is the registration's own rule: for a written registration `held_for()` reads
	 * the enrollment it names, a few indexed queries, which cannot be told apart over a network within the check's
	 * allowances of five checks an hour and a few hundred rows a day.
	 *
	 * It asks nothing of Airtable and builds no client.
	 *
	 * @param array  $rows        Rows from `clean_rows()`.
	 * @param string $institution Airtable Institutions record ID this import is for.
	 * @param array  $settings    Plugin settings. Nothing here reads them: the signature is `check_against_base()`'s
	 *                            with no client, so the two are called alike.
	 * @return array The rows with their verdicts.
	 */
	public static function check_against_record( array $rows, $institution, array $settings ): array {
		unset( $settings );

		$institution = trim( (string) $institution );
		$pending     = array();

		foreach ( $rows as $index => $row ) {
			if ( self::OK === $row['verdict'] ) {
				$pending[ $index ] = $row;
			}
		}

		if ( empty( $pending ) ) {
			return $rows;
		}

		$roster = WPCPM_People::roster_rows( $institution, WPCPM_People::SOURCE_RECORD );
		$known  = self::known_on_record( $pending );

		foreach ( $pending as $index => $row ) {
			$rows[ $index ] = self::judge_on_record( $row, $institution, $roster, $known );
		}

		return $rows;
	}

	/**
	 * What the record knows of a list's addresses and usernames, read once for the whole list.
	 *
	 * @param array $pending The rows still `OK` after cleaning.
	 * @return array `enrollments` (address => the enrollments that store it, in post order), `handles` (username =>
	 *               true, for one an enrollment holds), `accounts` (address => the account's ID), `authors` (account
	 *               ID => true, for one that holds an enrollment), `registrations` (address => true, for one a
	 *               registration holds) and `mentors` (address => true, for one a mentor record holds).
	 */
	private static function known_on_record( array $pending ) {
		$known   = array(
			'enrollments'   => array(),
			'handles'       => array(),
			'accounts'      => array(),
			'authors'       => array(),
			'registrations' => array(),
			'mentors'       => array(),
		);
		$emails  = array();
		$handles = array();

		foreach ( $pending as $row ) {
			if ( '' !== $row['email_key'] ) {
				$emails[ $row['email_key'] ] = true;
			}

			if ( '' !== $row['handle'] ) {
				$handles[ $row['handle'] ] = true;
			}
		}

		$emails  = array_map( 'strval', array_keys( $emails ) );
		$handles = array_map( 'strval', array_keys( $handles ) );

		// Asked for every address alike, whatever an earlier read found. The account is read for its ID and its address
		// alone, never whole: a found account then costs the one query a missing one does, where `get_user_by()` would
		// also read its meta. The accounts query searches one term, so it is one query an address; the address it
		// answers is compared again here, exactly, since a search term that opens with a star is read as a wildcard.
		foreach ( $emails as $email ) {
			foreach ( (array) get_users(
				array(
					'blog_id'        => 0,
					'search'         => $email,
					'search_columns' => array( 'user_email' ),
					'fields'         => array( 'ID', 'user_email' ),
					'number'         => 2,
					'count_total'    => false,
				)
			) as $user ) {
				if ( is_object( $user ) && isset( $user->ID, $user->user_email ) && (int) $user->ID > 0 && strtolower( trim( (string) $user->user_email ) ) === $email ) {
					$known['accounts'][ $email ] = (int) $user->ID;
				}
			}

			// The asking registration is none, so a waiting one holds the address as an older one would.
			if ( null !== WPCPM_Student_Registration::held_for( WPCPM_Student_Registration::email_hash( $email ), PHP_INT_MAX ) ) {
				$known['registrations'][ $email ] = true;
			}
		}

		$clauses = array(
			'relation' => 'OR',
			array(
				'key'     => WPCPM_Enrollments::META_EMAIL,
				'value'   => $emails,
				'compare' => 'IN',
			),
		);

		if ( ! empty( $handles ) ) {
			$clauses[] = array(
				'key'     => WPCPM_Enrollments::META_USERNAME,
				'value'   => $handles,
				'compare' => 'IN',
			);
		}

		foreach ( self::enrollments_where( array( 'meta_query' => $clauses ) ) as $record ) {
			// The database compares without regard to letter case: what is stored is compared again here, exactly.
			$email  = strtolower( trim( (string) $record['email'] ) );
			$handle = WPCPM_Mentors_Sync::wporg_username( (string) $record['username'] );

			if ( '' !== $email && in_array( $email, $emails, true ) ) {
				$known['enrollments'][ $email ][] = $record;
			}

			if ( '' !== $handle && in_array( $handle, $handles, true ) ) {
				$known['handles'][ $handle ] = true;
			}
		}

		// An account's enrollment may store another address than the account's own. Asked even when no address has an
		// account, for no post at all, so a list with none costs what a list with some does.
		$authors = array_values( array_unique( $known['accounts'] ) );

		foreach ( self::enrollments_where( empty( $authors ) ? array( 'post__in' => array( 0 ) ) : array( 'author__in' => $authors ) ) as $record ) {
			$known['authors'][ (int) $record['user_id'] ][] = trim( (string) $record['institution'] );
		}

		foreach ( WPCPM_Mentor_Records::all() as $mentor ) {
			$email = strtolower( trim( (string) $mentor['email'] ) );

			if ( '' !== $email ) {
				$known['mentors'][ $email ] = true;
			}
		}

		return $known;
	}

	/**
	 * The live enrollments a query finds, read whole, in post order: one query, the posts and their meta read into the
	 * caches in one go, so reading each asks the database nothing more. A removed enrollment is in no answer.
	 *
	 * @param array $where The query's own arguments: a `meta_query`, `author__in` or `post__in`.
	 * @return array[] Enrollments, as `WPCPM_Enrollments::get()` answers them.
	 */
	private static function enrollments_where( array $where ) {
		$ids = array_map(
			'intval',
			(array) get_posts(
				array_merge(
					array(
						'post_type'        => WPCPM_Enrollments::POST_TYPE,
						'post_status'      => WPCPM_Enrollments::READ_STATUSES,
						'fields'           => 'ids',
						'numberposts'      => -1,
						'orderby'          => 'ID',
						'order'            => 'ASC',
						'suppress_filters' => true,
					),
					$where
				)
			)
		);

		if ( ! empty( $ids ) ) {
			_prime_post_caches( $ids, false, true );
		}

		$records = array();

		foreach ( $ids as $id ) {
			$record = WPCPM_Enrollments::get( $id );

			if ( null !== $record && empty( $record['removed'] ) ) {
				$records[] = $record;
			}
		}

		return $records;
	}

	/**
	 * One row's verdict on the record, given what `known_on_record()` found.
	 *
	 * @param array  $row         A cleaned row.
	 * @param string $institution The institution this import is for.
	 * @param array  $roster      This institution's roster rows, from the record.
	 * @param array  $known       `known_on_record()`'s answer.
	 * @return array
	 */
	private static function judge_on_record( array $row, $institution, array $roster, array $known ) {
		$email = (string) $row['email_key'];

		$stored  = isset( $known['enrollments'][ $email ] ) ? $known['enrollments'][ $email ] : array();
		$line    = null;
		$record  = null;
		$current = false;

		// Of this school's lines with the address, the one whose enrollment is current, else the last: a student whose
		// earlier enrollment here closed and whose later one runs is told the one that runs.
		foreach ( $roster as $candidate ) {
			if ( $current || '' === $email || ! isset( $candidate['email_key'] ) || strtolower( trim( (string) $candidate['email_key'] ) ) !== $email ) {
				continue;
			}

			$line    = $candidate;
			$record  = self::roster_enrollment( $candidate, $institution, $stored );
			$current = null !== $record && WPCPM_Enrollment_States::is_current( (string) $record['state'] );
		}

		if ( null !== $line ) {
			$row['verdict'] = self::EXISTS_HERE;
			$row['held']    = false;
			$row['detail']  = array(
				'name'   => isset( $line['name'] ) ? (string) $line['name'] : '',
				'status' => null !== $record ? WPCPM_Enrollment_States::words( (string) $record['state'] ) : ( isset( $line['status'] ) ? (string) $line['status'] : '' ),
				'start'  => isset( $line['start'] ) ? (string) $line['start'] : '',
				'record' => null !== $record ? (string) $record['key'] : ( isset( $line['record_id'] ) ? (string) $line['record_id'] : '' ),
			);

			return $row;
		}

		$account = isset( $known['accounts'][ $email ] ) ? $known['accounts'][ $email ] : 0;
		$schools = $account > 0 && isset( $known['authors'][ $account ] ) ? $known['authors'][ $account ] : array();

		foreach ( $stored as $enrollment ) {
			$schools[] = trim( (string) $enrollment['institution'] );
		}

		$reason = '';

		// An enrollment of this school that no roster shows (Spam or Duplicated) is named as here, so the Administrator
		// who reads the staged list looks for it at this school.
		if ( in_array( $institution, $schools, true ) ) {
			$reason = 'enrollment here, not on the roster';
		} elseif ( ! empty( $schools ) ) {
			$reason = 'enrollment elsewhere';
		} elseif ( '' !== $row['handle'] && isset( $known['handles'][ $row['handle'] ] ) ) {
			$reason = 'username on a record';
		} elseif ( isset( $known['registrations'][ $email ] ) ) {
			$reason = 'registration';
		} elseif ( isset( $known['mentors'][ $email ] ) ) {
			$reason = 'mentor record';
		} elseif ( $account > 0 ) {
			$reason = 'account on this site';
		}

		// The verdict a row nobody knows would get, whatever was found: a resemblance warns as it does today.
		$near = self::near_name( $row['name'], $roster );

		if ( '' !== $near ) {
			$row['verdict'] = self::NEAR_NAME;
			$row['detail']  = array( 'near' => $near );
		}

		$row['held'] = '' !== $reason;

		if ( '' !== $reason ) {
			$row['manager_reason'] = $reason;
		}

		return $row;
	}

	/**
	 * The enrollment behind one of this school's roster rows: of the enrollments that store the row's address, the one
	 * at this school whose own key is the row's, as each enrollment has a row of its own; else none, and the row then
	 * speaks for itself. An enrollment of another school is never taken, though it may come from the same Students row
	 * and store the same address.
	 *
	 * @param array  $line        A roster row.
	 * @param string $institution This school.
	 * @param array  $records     The enrollments that store the row's address.
	 * @return array|null
	 */
	private static function roster_enrollment( array $line, $institution, array $records ) {
		$wanted = isset( $line['record_id'] ) ? (string) $line['record_id'] : '';
		$found  = null;

		foreach ( $records as $record ) {
			if ( trim( (string) $record['institution'] ) !== $institution ) {
				continue;
			}

			if ( (string) $record['key'] === $wanted ) {
				$found = $record;
			}
		}

		return $found;
	}

	/**
	 * One row's verdict, given everything the ladder found.
	 *
	 * The order is deliberate. This institution's own roster is checked first, so a school
	 * re-uploading last term's file is told "already on your roster" rather than the blank
	 * refusal, which would be both unhelpful and untrue. Everything else collapses to one
	 * answer.
	 *
	 * @param array  $row         A cleaned row.
	 * @param string $institution The institution this import is for.
	 * @param array  $students    Students rows by email key.
	 * @param array  $reports     Students Reports rows by email key.
	 * @param array  $by_handle   Rows from either table, by handle.
	 * @param array  $roster      This institution's index rows.
	 * @return array
	 */
	private static function judge( array $row, $institution, array $students, array $reports, array $by_handle, array $roster ) {
		$student = isset( $students[ $row['email_key'] ] ) ? $students[ $row['email_key'] ] : null;
		$report  = isset( $reports[ $row['email_key'] ] ) ? $reports[ $row['email_key'] ] : null;

		if ( is_array( $student ) && in_array( $institution, $student['institutions'], true ) ) {
			$row['verdict'] = self::EXISTS_HERE;
			$row['detail']  = array(
				'name'   => $student['name'],
				'status' => $student['status'],
				'start'  => $student['start'],
				'record' => $student['record_id'],
			);

			return $row;
		}

		// A reports row on this institution with no Students row behind it is a state only a
		// program manager can finish, and saying so is more use than the blank refusal: the
		// school is not being kept from anything, the record is half-made.
		if ( ! is_array( $student ) && is_array( $report ) && in_array( $institution, $report['institutions'], true ) ) {
			$row['verdict'] = self::EXISTS_HERE;
			$row['detail']  = array(
				'name'         => $report['name'],
				'status'       => $report['status'],
				'start'        => '',
				'record'       => '',
				'reports_only' => true,
			);

			return $row;
		}

		// **From here down, one answer.** What differs between these branches is only what a
		// program manager is told afterwards.
		$reason = '';

		if ( is_array( $student ) ) {
			$reason = empty( $student['institutions'] )
				? 'students row with no institution'
				: 'students row at another institution';
		} elseif ( is_array( $report ) ) {
			$reason = 'students reports row elsewhere';
		} elseif ( '' !== $row['handle'] && isset( $by_handle[ $row['handle'] ] ) ) {
			$reason = 'wordpress.org profile already on a record';
		} elseif ( '' !== $row['email'] && get_user_by( 'email', $row['email'] ) ) {
			// A site account of any kind: a student, a mentor, a program manager, another
			// school's member. Which of those it is, is exactly what must not be answered.
			$reason = 'account on this site';
		}

		if ( '' !== $reason ) {
			$row['verdict']        = self::BLOCKED;
			$row['manager_reason'] = $reason;
			// Nothing shown. The sentence the institution sees is one constant, written where
			// the preview is rendered, so no branch here can accidentally vary it.
			$row['detail'] = array();

			return $row;
		}

		$near = self::near_name( $row['name'], $roster );

		if ( '' !== $near ) {
			// Soft: the row is still created. Two people at one university do share a name, and
			// refusing on a resemblance would make the school argue with a robot about it.
			$row['verdict'] = self::NEAR_NAME;
			$row['detail']  = array( 'near' => $near );
		}

		return $row;
	}

	/**
	 * Rows of one table whose address is in this list, keyed by lowercased address.
	 *
	 * @param WPCPM_Airtable $airtable A configured client.
	 * @param string         $table    Table ID.
	 * @param string         $column   The email column's name in that table.
	 * @param string[]       $emails   Lowercased addresses.
	 * @param array          $fields   `WPCPM_Mentors_Sync::fields()`.
	 * @param string         $kind     `students` or `reports`, for the columns to read back.
	 * @return array|WP_Error
	 */
	private static function lookup_by_email( $airtable, $table, $column, array $emails, array $fields, $kind ) {
		$found = array();

		if ( empty( $emails ) ) {
			return $found;
		}

		$wanted = 'students' === $kind
			? array( $fields['student_record_name'], $fields['student_email'], $fields['student_status'], $fields['student_institution'], $fields['student_start'] )
			: array( $fields['report_name'], $fields['report_email'], $fields['report_status'], $fields['report_instituton'] );

		foreach ( array_chunk( array_unique( $emails ), self::CHUNK ) as $chunk ) {
			$records = $airtable->fetch_all(
				$table,
				array(
					// The third argument is what makes this a comparison of mailboxes rather
					// than of spellings: the base holds addresses as they were typed.
					'formula' => $airtable->formula_in( $column, $chunk, true ),
					'fields'  => $wanted,
				)
			);

			if ( is_wp_error( $records ) ) {
				return $records;
			}

			foreach ( $records as $record ) {
				$row = self::shape_hit( $record, $fields, $kind );

				if ( '' !== $row['email_key'] ) {
					$found[ $row['email_key'] ] = $row;
				}
			}
		}

		return $found;
	}

	/**
	 * Rows of either table carrying one of these handles, keyed by handle.
	 *
	 * **`FIND()` finds candidates; PHP decides.** The base holds profiles as URLs, so a handle
	 * has to be looked for inside them, and a substring search says yes to `student-three`
	 * inside `other-student-three`. Every value that comes back is put through the same
	 * normalizer the import used on the file and compared for exact equality, which also means
	 * a row holding `profiles.wordpress.org/student-one` and one holding
	 * `https://profiles.wordpress.org/student-one/` both match, and neither can be defeated by
	 * writing the URL a third way.
	 *
	 * @param WPCPM_Airtable $airtable A configured client.
	 * @param array          $settings Plugin settings.
	 * @param array          $fields   `WPCPM_Mentors_Sync::fields()`.
	 * @param string[]       $handles  Handles of three characters or more.
	 * @return array|WP_Error
	 */
	private static function lookup_by_handle( $airtable, array $settings, array $fields, array $handles ) {
		$found = array();

		if ( empty( $handles ) ) {
			return $found;
		}

		$tables = array(
			array( $settings['students_table'], $fields['student_profile'] ),
			array( $settings['reports_table'], $fields['report_profile'] ),
		);

		foreach ( $tables as $pair ) {
			list( $table, $column ) = $pair;

			foreach ( array_chunk( array_unique( $handles ), self::CHUNK ) as $chunk ) {
				$records = $airtable->fetch_all(
					$table,
					array(
						'formula' => $airtable->formula_contains( $column, $chunk ),
						'fields'  => array( $column ),
					)
				);

				if ( is_wp_error( $records ) ) {
					return $records;
				}

				foreach ( $records as $record ) {
					$cells  = isset( $record['fields'] ) && is_array( $record['fields'] ) ? $record['fields'] : array();
					$value  = WPCPM_Airtable::flatten( isset( $cells[ $column ] ) ? $cells[ $column ] : '' );
					$handle = WPCPM_Mentors_Sync::wporg_username( $value );

					if ( '' !== $handle && in_array( $handle, $chunk, true ) ) {
						$found[ $handle ] = true;
					}
				}
			}
		}

		return $found;
	}

	/**
	 * The fields of one hit, in the shape `judge()` reads.
	 *
	 * @param array  $record One Airtable record.
	 * @param array  $fields `WPCPM_Mentors_Sync::fields()`.
	 * @param string $kind   `students` or `reports`.
	 * @return array
	 */
	private static function shape_hit( array $record, array $fields, $kind ) {
		$cells = isset( $record['fields'] ) && is_array( $record['fields'] ) ? $record['fields'] : array();
		$get   = function ( $column ) use ( $cells ) {
			return WPCPM_Airtable::flatten( isset( $cells[ $column ] ) ? $cells[ $column ] : '' );
		};

		if ( 'students' === $kind ) {
			$email = $get( $fields['student_email'] );

			return array(
				'record_id'    => isset( $record['id'] ) ? (string) $record['id'] : '',
				'name'         => $get( $fields['student_record_name'] ),
				'email_key'    => strtolower( trim( $email ) ),
				'status'       => $get( $fields['student_status'] ),
				'start'        => $get( $fields['student_start'] ),
				'institutions' => WPCPM_Airtable::link_ids( isset( $cells[ $fields['student_institution'] ] ) ? $cells[ $fields['student_institution'] ] : array() ),
			);
		}

		$email = $get( $fields['report_email'] );

		return array(
			'record_id'    => isset( $record['id'] ) ? (string) $record['id'] : '',
			'name'         => $get( $fields['report_name'] ),
			'email_key'    => strtolower( trim( $email ) ),
			'status'       => $get( $fields['report_status'] ),
			'start'        => '',
			'institutions' => WPCPM_Airtable::link_ids( isset( $cells[ $fields['report_instituton'] ] ) ? $cells[ $fields['report_instituton'] ] : array() ),
		);
	}

	/**
	 * A name already on this roster that this one resembles, or ''.
	 *
	 * Compared on the letters alone, with case, spacing and punctuation removed, so that
	 * "Anna Kowalska" and "anna kowalska" are one person and "Anna Kowalska-Nowak" is not. The
	 * point is a school re-typing somebody they already sent, not fuzzy matching: this is a
	 * warning attached to a row that still gets created, and a cleverer comparison would only
	 * produce warnings nobody can act on.
	 *
	 * @param string $name   The cleaned name from the file.
	 * @param array  $roster This institution's index rows.
	 * @return string The roster name it resembles, or ''.
	 */
	private static function near_name( $name, array $roster ) {
		$key = self::name_key( $name );

		if ( '' === $key ) {
			return '';
		}

		foreach ( $roster as $row ) {
			$other = isset( $row['name'] ) ? (string) $row['name'] : '';

			if ( '' !== $other && self::name_key( $other ) === $key ) {
				return $other;
			}
		}

		return '';
	}

	/**
	 * A name reduced to its letters and digits, lowercased.
	 *
	 * @param string $name A name.
	 * @return string
	 */
	private static function name_key( $name ) {
		$key = preg_replace( '/[^\p{L}\p{N}]+/u', '', (string) $name );

		return function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $key ) : strtolower( (string) $key );
	}

	/**
	 * Which delimiter a file uses, read from its first line.
	 *
	 * Excel writes semicolons in most of the countries this program runs in, because the comma
	 * is the decimal separator there. Guessing from the header rather than from the whole file
	 * keeps a comma inside a quoted name from voting.
	 *
	 * @param string $text The file.
	 * @return string One character.
	 */
	private static function delimiter( $text ) {
		$first = preg_split( '/\r\n|\r|\n/', $text );
		$first = isset( $first[0] ) ? $first[0] : '';

		$counts = array(
			','  => substr_count( $first, ',' ),
			';'  => substr_count( $first, ';' ),
			"\t" => substr_count( $first, "\t" ),
		);

		arsort( $counts );
		$best = key( $counts );

		// A single-column file has none of them, and a comma is the answer that makes
		// `fgetcsv()` return that one column rather than nothing.
		return $counts[ $best ] > 0 ? $best : ',';
	}

	/**
	 * Read the text as CSV.
	 *
	 * Through `php://temp` and `fgetcsv()` rather than `explode()` and `str_getcsv()` per line,
	 * because a quoted field may contain the line ending: a school's file with an address on two
	 * lines inside quotes is valid CSV, and splitting on newlines first would tear it in half and
	 * then complain about the half.
	 *
	 * @param string $text      The file.
	 * @param string $delimiter One character.
	 * @return array[] Rows of cells.
	 */
	private static function read_csv( $text, $delimiter ) {
		// `php://temp` is memory, not the filesystem. WP_Filesystem exists so a plugin does not
		// write into a hosting account's files directly; nothing here touches a file at all, and
		// routing an in-memory stream through it would need a real temporary file, which is the
		// opposite of what this module promises about never storing a school's list.
		//
		// The ignore sits on the line above the call and not above this paragraph: it applies to
		// the next line only, and it spent one commit above four lines of prose, silencing them.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$handle = fopen( 'php://temp', 'r+' );

		if ( false === $handle ) {
			return array();
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- as above.
		fwrite( $handle, $text );
		rewind( $handle );

		$rows = array();

		// The assignment is in the condition because that is the shape `fgetcsv()` has: it
		// answers with a row or with false, and reading it twice per iteration would parse the
		// file twice. The silence is for a malformed enclosure, which it warns about rather than
		// refusing, and a PHP warning printed into a dashboard page is not how this reports a
		// bad file - `parse()` does that, with a key the caller turns into a sentence.
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
		while ( false !== ( $cells = @fgetcsv( $handle, 0, $delimiter, '"', '"' ) ) ) {
			$rows[] = is_array( $cells ) ? $cells : array();
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- as above.
		fclose( $handle );

		return $rows;
	}

	/**
	 * Match the header row against the columns this import knows.
	 *
	 * @param array $header The first row's cells.
	 * @return array{columns:array<string,int>,unknown:string[]}
	 */
	private static function map_header( array $header ) {
		$aliases = self::aliases();
		$columns = array();
		$unknown = array();

		foreach ( $header as $index => $cell ) {
			$key   = self::header_key( $cell );
			$found = '';

			if ( '' === $key ) {
				continue;
			}

			foreach ( $aliases as $canonical => $spellings ) {
				if ( in_array( $key, $spellings, true ) ) {
					$found = $canonical;
					break;
				}
			}

			if ( '' === $found ) {
				$unknown[] = trim( (string) $cell );
				continue;
			}

			// First wins. A file with two `Email` columns is odd but not fatal, and reading the
			// first is at least predictable; taking the last would depend on which the export
			// happened to put where.
			if ( ! isset( $columns[ $found ] ) ) {
				$columns[ $found ] = (int) $index;
			}
		}

		return array(
			'columns' => $columns,
			'unknown' => $unknown,
		);
	}

	/**
	 * Flatten a header cell to something comparable.
	 *
	 * @param string $cell As written in the file.
	 * @return string
	 */
	private static function header_key( $cell ) {
		$key = strtolower( trim( (string) $cell ) );
		$key = preg_replace( '/[^a-z0-9]+/', '_', $key );

		return trim( (string) $key, '_' );
	}

	/**
	 * Whether a row's own `start_date` and `program` cells agree with the batch.
	 *
	 * Empty agrees with anything: a school whose export always carries the columns should not
	 * have to strip them. A program may be named by the status the base holds or by the label
	 * this plugin prints, because both are things a person could reasonably have typed.
	 *
	 * @param array $row   One parsed row.
	 * @param array $batch `status` and `start`.
	 * @return bool
	 */
	private static function agrees_with_batch( array $row, array $batch ) {
		$start = isset( $row['start_date'] ) ? trim( (string) $row['start_date'] ) : '';

		$wanted = trim( (string) ( isset( $batch['start'] ) ? $batch['start'] : '' ) );

		if ( '' !== $start && $wanted !== $start ) {
			return false;
		}

		$program = isset( $row['program'] ) ? strtolower( trim( (string) $row['program'] ) ) : '';

		if ( '' === $program ) {
			return true;
		}

		$status = trim( (string) ( isset( $batch['status'] ) ? $batch['status'] : '' ) );
		$names  = array( strtolower( $status ), strtolower( WPCPM_Program::label( $status ) ) );

		return in_array( $program, $names, true );
	}

	/**
	 * A text cell, with its whitespace collapsed.
	 *
	 * `sanitize_text_field()` already drops tabs and newlines, so the control-character test has
	 * to run on the value before this does. Collapsing runs of spaces is what turns a name
	 * pasted out of a PDF into the name that goes on a certificate.
	 *
	 * @param string $raw The cell.
	 * @return string
	 */
	public static function text( $raw ) {
		$value = sanitize_text_field( (string) $raw );
		$value = preg_replace( '/\s+/u', ' ', $value );

		return trim( (string) $value );
	}

	/**
	 * The WordPress.org username a school typed for a student's profile: one username, an @handle, or an address on
	 * wordpress.org. Anything else is none (1.123.160): the reader of the profiles on record drops what a username cannot
	 * hold, so words and another site's address came back as somebody's username and were saved as the student's profile.
	 *
	 * @param string $typed The cell, trimmed.
	 * @return string The username in small letters, or ''.
	 */
	private static function handle_typed( $typed ) {
		$typed = trim( $typed, " \t<>" );

		$ours  = '/(?:^|\.)wordpress\.org$/i';

		// Another site's address, or the site's own name with nobody's after it.
		if ( ( 1 === preg_match( '#^(?:https?://)?([^/\s@]+\.[^/\s@]+)/#i', $typed, $host ) && 1 !== preg_match( $ours, $host[1] ) ) || 1 === preg_match( $ours, $typed ) ) {
			return '';
		}

		return WPCPM_Mentors_Sync::typed_username( $typed );
	}

	/**
	 * A cell the import leaves out, as it was typed, for the sentence that names it: on one line, and its first
	 * characters when it is a paragraph. Its tags stay, so a caller escapes it where it prints it.
	 *
	 * @param string $raw The cell.
	 * @return string
	 */
	private static function as_typed( $raw ) {
		$typed = trim( (string) preg_replace( '/[\s\p{Cc}]+/u', ' ', (string) $raw ) );

		return mb_strlen( $typed ) > self::MAX_TUTOR ? trim( mb_substr( $typed, 0, self::MAX_TUTOR ) ) . '...' : $typed;
	}

	/**
	 * Whether an address is the sample list's example, or a subdomain of it.
	 *
	 * Compared in lower case, so `Ana@EXAMPLE.TEST` is the example whatever the spreadsheet did to
	 * the case. A domain that only ends in the same letters, `myexample.test`, is somebody else's, and
	 * so is one that continues past it, `example.test.org`; the dot in front is what tells them apart.
	 *
	 * @param string $email An address `is_email()` has accepted.
	 * @return bool
	 */
	private static function is_sample_address( $email ) {
		$at = strrpos( $email, '@' );

		if ( false === $at ) {
			return false;
		}

		$domain = strtolower( substr( $email, $at + 1 ) );

		return self::SAMPLE_DOMAIN === $domain || '.' . self::SAMPLE_DOMAIN === substr( $domain, -strlen( '.' . self::SAMPLE_DOMAIN ) );
	}

	/**
	 * Whether a value would be read as a formula by a spreadsheet.
	 *
	 * @param string $value Cleaned text.
	 * @return bool
	 */
	public static function is_formula( $value ) {
		return '' !== $value && false !== strpos( '=+-@', substr( $value, 0, 1 ) );
	}

	/**
	 * Whether a value carries a character that breaks a row apart downstream.
	 *
	 * **Callers pass the raw cell, never the cleaned one.** `sanitize_text_field()` removes
	 * tabs and newlines, so this run after it would always answer no and the rule would look
	 * enforced while enforcing nothing. That is how it was written first, and the suite caught
	 * it: a name with a tab in it was being repaired into a plausible name rather than refused.
	 *
	 * @param string $value The cell, as the file had it.
	 * @return bool
	 */
	public static function has_control( $value ) {
		return (bool) preg_match( '/[\t\r\n|]/', (string) $value );
	}

	/**
	 * Match a value against a list of choices, ignoring case and spacing.
	 *
	 * @param string   $value   What the file said.
	 * @param string[] $choices The base's own values.
	 * @return string The choice as the base spells it, or ''.
	 */
	private static function match_choice( $value, array $choices ) {
		$wanted = self::header_key( $value );

		foreach ( $choices as $choice ) {
			if ( self::header_key( $choice ) === $wanted ) {
				return (string) $choice;
			}
		}

		return '';
	}

	/**
	 * Whether every cell of a row is empty.
	 *
	 * @param array $cells One row.
	 * @return bool
	 */
	private static function is_blank( array $cells ) {
		foreach ( $cells as $cell ) {
			if ( '' !== trim( (string) $cell ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * A refusal, in the shape `parse()` promises.
	 *
	 * @param string $problem Key.
	 * @param array  $detail  Whatever the caller needs to say it.
	 * @return array
	 */
	private static function refuse( $problem, array $detail ) {
		return array(
			'ok'        => false,
			'problem'   => (string) $problem,
			'detail'    => $detail,
			'rows'      => array(),
			'unknown'   => array(),
			'delimiter' => ',',
		);
	}
}
