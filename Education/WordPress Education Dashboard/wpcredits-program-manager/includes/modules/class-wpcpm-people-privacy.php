<?php
/**
 * WordPress's privacy tools for the students' and mentors' record.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WordPress's Export Personal Data tool gives a person, by their address, what the site's own record holds about
 * them as a student and as a mentor: each enrollment with the Administrators' notes about it and its history, the
 * mentor record with its own, and the registrations sent from the address but one whose address was never confirmed,
 * which may hold what a stranger typed. Its Erase Personal Data tool erases the same person from the record and keeps
 * every count the program reports (`erase()`), and deletes every registration of the address, confirmed or not, and
 * every one from another address whose outcome names one of their enrollments.
 *
 * **It reads the record whether or not the site keeps it yet.** The exporter never asks the setting
 * `people_on_site`, nor the freeze: while the setting is off the record is the shadow the fill writes, and what it
 * holds about a person is theirs to be handed all the same. The exporter writes nothing but one option, once, and
 * never on a visitor's page.
 *
 * **Whose a record is.** A person is asked for by an address, compared exactly, in lower case, as the stores keep
 * one: the database finds a stored address without regard to letter case, accents or a space at its end, so every
 * record a query finds is read again and kept only when it holds the address itself. An enrollment or a mentor
 * record is the person's when the account whose own address it is holds it, or when it is stored at the address and
 * no account holds it: none ever did, or the one that did is no account any more. A record stored at the address
 * that another account holds is that account's (the store can hold one from before the move, when an account was
 * tied to a row by its stamp, whatever the row's address): the export says only that the address is stored there,
 * and `person()` lists it apart, so that nobody is handed, and nothing erases, another person's record by the look
 * of an address.
 *
 * **Nobody else is named.** A history row about a change of mentor names the mentor by role, never by name or by
 * key; a note is exported without the Administrator who wrote it; a row is exported without who made the change;
 * the tutor is a name, never an address, in an enrollment, in its registration answers and in a registration. A
 * mentor record is exported only for the mentor it is about. A school is its name, never a record ID, except in a school's list (below): one the site
 * holds no name for has no line elsewhere. No value is a record ID of any kind, an Airtable one or a key the site minted:
 * where the fill could not resolve a link (a language, a country) and kept its Airtable record ID, that ID is left
 * out, alone or from its list. The record's own key is the one exception, below.
 *
 * **Never exported**: a certificate code, sealed or not (the sealed code of `graduation` is never read, and a value
 * under a certificate code column is left out wherever a record keeps answers by column: the report's, the
 * registration's, the feedback's, what came after the program, a mentor's); the emails' stamps; the `airtable`
 * field, the Airtable rows a record came from; the fill's stamp and the key a school's import stamped a row with;
 * the mentor's key; and of a stored file anything but its name, so no path on the server, no attachment ID and no
 * address of the file. Two things that look like those are exported: a record filled from Airtable keeps an
 * Airtable record ID as its own key, which is its "Reference" and the "About" of its notes and history; and a
 * file's name can be the base name of the stored file, which is a name and no path.
 *
 * **A mentor's notes and calls about a student** are exported and erased by the enrollment's key, with the setting off
 * as on: every note at `private` whose students hold one of the person's keys (the Need help? note a student wrote
 * is exported by the student questions' tool, by the account, and erased with the rest), and every call or session at
 * `private` or in the trash whose records hold a key or whose attendees hold the account. The erasure is made inside
 * each enrollment's own step, under the mentors' booking locks: a note or a call about the person alone is deleted for
 * good, a group session's note or session keeps the other students and loses the person's rows alone, its words as
 * the mentor wrote them.
 *
 * **A mentor's applications and a person's rows in a school's lists** are exported and erased by the address, with the
 * setting off as on: every application stored under the hash of the address at any status, and the one a mentor record
 * of the person names, each with its answers and its history; and every row of every school's import list whose address
 * key, else its address, is the address. The erasure deletes each application for good through its own store
 * (`WPCPM_Mentor_Application::forget()`, which keeps what the application counted for the feed and a line of the log),
 * under the application's lock. In a list that has finished, a row of the person is blanked to "Erased" and keeps its
 * state, line and reasons, and a resembling name another row holds of a person it erased is blanked; a list is never
 * deleted here, and one still importing is left as it is until it has finished.
 *
 * **Retention (`retain()`).** Called by the daily run in site mode only and never while frozen: deletes an
 * enrollment's accessibility needs through the enrollments store (`WPCPM_Enrollments::clear_access()`) `ACCESS_DAYS`
 * days after it closed, deletes for good an enrollment marked Spam from Waiting for a decision `SPAM_DAYS` days after
 * that move (with its stored files, Administrators' notes and history rows), and deletes a
 * half-written enrollment post older than a day.
 *
 * The exporter sends no email, makes no Airtable request, takes no lock and fires no action. The eraser sends no
 * email and makes no Airtable request either; it writes through the stores, which take their locks and fire their
 * actions, and writes of a record itself only its own mark (`META_ERASING`).
 *
 * **A marked record is its erasure's alone.** The mark is written under the record's lock once the record is read
 * there as the person's, by the rules above, and from then on nothing changes whose record it is: no account
 * change, no new address and no correction. Every writer of an enrollment or a mentor record but the erasing store
 * refuses a record that carries a mark, under the lock it writes under, before its first write; the store erases
 * only under the mark it is handed (`WPCPM_Enrollments::erase()`, `WPCPM_Mentor_Records::erase()`); and the mark
 * comes off only once the record reads back erased, with no note, no file and no kept copy left (`finish()`).
 */
final class WPCPM_People_Privacy {

	/** The exporter's key in WordPress's list, and how every group and item of the export starts. */
	const ID = 'wpcpm-people';

	/** How many days after an enrollment closes its accessibility needs are deleted. */
	const ACCESS_DAYS = 90;

	/** How many days after an enrollment was marked Spam it is deleted for good. */
	const SPAM_DAYS = 30;

	/**
	 * Post meta: the eraser's mark on a record whose erasure it began, `wp_hash()` of the address being erased as
	 * `address()` cleans it, one row. Written first, inside the record's lock, once the record is read there as the
	 * person's (`mark()`), before any of its files, notes or rows is touched, and so before its store erases it field
	 * by field; deleted once the record reads back erased whole (`finish()`). A request stopped anywhere in between
	 * leaves a record the next erasure of the address finds by this mark, whatever address or account it holds by
	 * then, and finishes; no erasure of another address writes over it or touches it.
	 *
	 * Known limit: the mark is `wp_hash()` of the address, keyed by the site's salts, so a record that lost its address
	 * and has no account is found by no call if the salts change between the stop and the next erasure (a store that
	 * writes the address last leaves a stopped record its address).
	 */
	private const META_ERASING = '_wpcpm_erasing';

	/** How many items one call of the exporter answers, and how many records one call of the eraser takes up. */
	private const PAGE = 50;

	/**
	 * What `WPCPM_Enrollments::erase()` blanks, each to what an empty field reads: the store's own list, which it keeps
	 * private, copied value for value. An enrollment is erased once every one of them reads so and its graduation
	 * keeps no certificate code.
	 */
	private const ERASED_ENROLLMENT = array(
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

	/** What `WPCPM_Mentor_Records::erase()` blanks, the same way: the store's own private list, copied. */
	private const ERASED_MENTOR = array(
		'name'        => 'Erased',
		'email'       => '',
		'profile'     => '',
		'sponsorship' => array(),
		'answers'     => array(),
		'help_desk'   => '',
	);

	/** The option that holds when these tools first ran, which the switch's guard reads. */
	private const TOOLS_SINCE = 'wpcpm_people_tools_since';

	/**
	 * The tutor's address, by the key three lists give it: a registration's answers
	 * (`WPCPM_Student_Registration_Form::fields()`), the answers that become cells
	 * (`WPCPM_Student_Airtable_Row::ANSWERS`, which names its Students column) and the fill's Students columns
	 * (`WPCPM_People_Fill::COLUMNS`).
	 */
	private const TUTOR_ADDRESS = 'tutor_email';

	/** The school, by the key of a registration's answers (`WPCPM_Student_Airtable_Row::ANSWERS`). */
	private const SCHOOL = 'institution';

	/** The key a school's import stamped a row with, by the fill's key for its column (`WPCPM_People_Fill::COLUMNS`). */
	private const IMPORT_KEY = 'import_key';

	/** The status a mentor's note is kept at. */
	private const NOTE_STATUS = 'private';

	/** The students sync's mentor card on a student's account (`WPCPM_Students_Sync::META_MENTOR`). */
	private const COPIES_MENTOR_CARD = 'wpcpm_student_mentor';

	/** The mentors sync's list of a mentor's students on their account (`WPCPM_Mentors_Sync::META_MENTEES`). */
	private const COPIES_MENTEES = 'wpcpm_mentees';

	/** The enrollment an account's keys follow, by its key (`WPCPM_Students_Sync::META_RECORD_ID`). */
	private const ACCOUNT_RECORD_ID = 'wpcpm_student_record_id';

	/** The statuses a mentor's call is kept at: `private`, and the trash for a call that was cancelled. */
	private const CALL_STATUSES = array( 'private', 'trash' );

	/**
	 * Hooks: WordPress's exporters and erasers. Called from `wpcpm_bootstrap()`, with the setting off as on.
	 *
	 * The time the tools first ran is written once and never again: `add_option()` writes only a name that is not
	 * there. Autoload is off, as for every option of the record, so the write's own look at the options table would
	 * be a query on every page of a site with no persistent object cache: it is made only in the admin (its ajax
	 * among it), in a cron run and under WP-CLI, never on a visitor's page. The switch's guard reads the time in the
	 * admin or under WP-CLI, so the request that asks has set it at the latest.
	 */
	public static function init(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );

		if ( is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			add_option( self::TOOLS_SINCE, time(), '', false );
		}
	}

	/**
	 * The record's entry in WordPress's Export Personal Data tool. Untyped, as the plugin's other exporters are: what
	 * another plugin left on the filter that is no list is given back as it came, and nothing throws.
	 *
	 * @param mixed $exporters WordPress's exporters.
	 * @return mixed The same, with the record's under `ID` when it is a list.
	 */
	public static function register_exporter( $exporters ) {
		if ( ! is_array( $exporters ) ) {
			return $exporters;
		}

		$exporters[ self::ID ] = array(
			'exporter_friendly_name' => __( 'Students\' and mentors\' record', 'wpcredits-program-manager' ),
			'callback'               => array( __CLASS__, 'export' ),
		);

		return $exporters;
	}

	/**
	 * The record's entry in WordPress's Erase Personal Data tool, under the same name as its exporter. Untyped, as
	 * `register_exporter()` is: what another plugin left on the filter that is no list is given back as it came.
	 *
	 * @param mixed $erasers WordPress's erasers.
	 * @return mixed The same, with the record's under `ID` when it is a list.
	 */
	public static function register_eraser( $erasers ) {
		if ( ! is_array( $erasers ) ) {
			return $erasers;
		}

		$erasers[ self::ID ] = array(
			'eraser_friendly_name' => __( 'Students\' and mentors\' record', 'wpcredits-program-manager' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);

		return $erasers;
	}

	/**
	 * WordPress's Export Personal Data tool: what the record holds about the person at an address.
	 *
	 * In this order: each enrollment, then the Administrators' notes about it, then its history, oldest first; an
	 * enrollment stored at the address that another account holds, as its address alone; the mentor record, its notes
	 * and its history; a mentor record stored at the address that another account holds, as its address alone; each
	 * registration; then a mentor's notes about the person's enrollments, oldest first, and the calls and sessions the
	 * person's enrollments or account are on, soonest first; then the person's mentor applications, the history of each,
	 * and their rows in the schools' lists. `PAGE` items a call, in the same order every call. A value is escaped for the page WordPress
	 * builds, and an empty one is left out. A page beyond the last answers no items and done, however large.
	 *
	 * Every call builds the whole list again and cuts its page out by offset. A row added or removed between two
	 * calls of one export can therefore send an item twice or leave one out; the window is the seconds between the
	 * tool's calls, and a second export mends it.
	 *
	 * @param string $email The address.
	 * @param int    $page  The page, from 1.
	 * @return array `data` (the items, each `group_id`, `group_label`, `item_id` and `data`) and `done`.
	 */
	public static function export( $email, $page = 1 ): array {
		$page  = self::page_number( $page );
		$items = self::items( self::person( $email ) );
		$pages = (int) ceil( count( $items ) / self::PAGE );

		if ( $page > $pages ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}

		return array(
			'data' => array_slice( $items, ( $page - 1 ) * self::PAGE, self::PAGE ),
			'done' => $page >= $pages,
		);
	}

	/**
	 * WordPress's Erase Personal Data tool: the person at an address erased from the record, every count the program
	 * reports kept (design 13.2).
	 *
	 * The person is `person()`'s, the exporter's: the records the address or its account holds, and apart the records
	 * stored at the address that another account holds. Beside them, the records that carry this address's mark
	 * (`META_ERASING`): an erasure of the address began them and was stopped, perhaps inside a store's erase, so no
	 * address and perhaps no account finds them any more, and this one finishes them. A record that carries the mark is
	 * this erasure's whatever account or address it holds by now, since nothing but its erasure writes it once marked;
	 * one that carries another address's mark is that erasure's, and is left as it is and said. Nothing is taken up for
	 * its name.
	 * In this order, the freeze read afresh from its own row at the start and again before each record and each step
	 * after them (`WPCPM_People_Freeze::holds_fresh()`), all of it inside one batch of the views:
	 *
	 * 1. Each enrollment not erased yet, after its name has been taken out of the other rows of the schools' lists
	 *    (`unname_lists()`: a resembling name, in the lists of the enrollment's school, and the row that is the
	 *    enrollment's own, its `record_id` or the record its `detail` names, blanked whole, in the lists that have
	 *    finished; one write refused leaves the enrollments whole). An enrollment a list that has not finished
	 *    importing names, by its key or by a resembling name in a list of its school, is left whole too, said once, and
	 *    taken up by the next erasure: its stored files (those its `files`
	 *    names, and those the fill's registry stored for its report rows, `WPCPM_People_Files::OPT`, whose entries then go too), the Administrators' notes
	 *    about it, a mentor's notes and calls about it (`erase_mentoring()`: a note about nobody else deleted, a group
	 *    session's note or session losing this person alone, each call deleted for good, all under the mentors' booking
	 *    locks, so a lock held leaves the enrollment whole), the reason and the note in each row of its history (a move to Dropped out says only where it went
	 *    from and to), the row that owes a mentor a telling about it (`WPCPM_Mentor_Assigned::OWED_PREFIX`), the
	 *    registrations from another address whose outcome names it, each under its own address's lock, and last the
	 *    enrollment itself, by its store (`WPCPM_Enrollments::erase()`): "Erased", its key, track, state, school,
	 *    dates and hours kept. A record is erased only once nothing else of it is left, so one left this time is taken
	 *    up whole by the next erasure. The record gets the address's mark (`mark()`), read again after its write,
	 *    under its lock and once read there as the person's, before any of its files is touched, so the files' sync,
	 *    which lists and fetches no file of a row such a record holds (`erased_rows()`), adds nothing of it from then
	 *    on, and no writer but its store's erase writes it. The store erases it only under that mark; once it has, the
	 *    record is read back under its lock, and the mark is deleted and read again only when every field reads
	 *    erased, no note of it is kept and no registry entry of it is left (`finish()`).
	 * 2. The mentor record not erased yet, marked first the same way: its notes, the note in each row of its history,
	 *    the older rows of other enrollments whose data names it as their mentor, said again by keys alone as the store
	 *    says them (so the row draws "Erased" from then, and no name is left in its words), the rows owing it a telling
	 *    (`WPCPM_Mentor_Assigned::forget_mentor()`), the application it names, as the record names it once marked and read
	 *    again (deleted as in step 5; one left leaves the record whole, with its address, for the next erasure to find them both), and last the record, by its store
	 *    (`WPCPM_Mentor_Records::erase()`), the copy a fill cut short kept (`WPCPM_Mentor_Records::META_BEFORE`) among
	 *    what it deletes; it is read back as an enrollment is, that copy gone among what it reads.
	 * 3. Each record stored at the address that another account holds and that this erasure did not mark: the address
	 *    taken off by its store's own writer, and nothing else of it touched. Whoever controls an address must not
	 *    erase a record another account holds.
	 * 4. Each enrollment of the person erased whole, carrying no mark, that the fill's registry still holds an entry of:
	 *    its files and entries as in step 1 (`delete_registered()`). The eraser reads and writes nothing of another
	 *    person's records.
	 * 5. Once every record is done and none was left for the next erasure: what the account keeps of the person
	 *    (`account()`, the calls it is on that no enrollment reached first), the registrations sent from the address, under the address's lock, and the posts a request left
	 *    half written, an enrollment's or a mentor record's, at the address or by the account, each deleted for good.
	 *    Then the mentor applications of the address and the one a mentor record of the person names, each deleted
	 *    for good under its own lock, read again under it, by its store (`erase_applications()`), and the person's
	 *    rows in the schools' lists (`erase_lists()`): in a list at `done` or `blocked` a row at the address, or the row
	 *    of one of the person's enrollments, is blanked to "Erased" and a resembling name another row holds of one
	 *    erased is blanked first; a list still importing is left, and said, for the next erasure.
	 *
	 * A record is erased when every field its store blanks reads blank (`is_erased()`) and it carries no mark of the
	 * address, and only then passed over, so the calls WordPress repeats end: at most `PAGE` records a call, `done`
	 * false while more are left. Every write and delete of the eraser's own is read again after it (the notes, each
	 * registry entry, the rows owing a telling, each meta key of the account, each post deleted, the mark): one refused,
	 * or still there, is said, and its record waits whole for the next erasure, as do a record being changed at that
	 * moment (its lock held), a history row the log would not change, a registration under its lock and a file whose
	 * delete failed. A record whose mark was refused is not begun. A stored file is deleted once a call. It is left, and
	 * said, when another person's enrollment also names it or another account is its author; that does not end the
	 * paging, so `done` stays false while more pages are left and no work was blocked. The files lock is renewed
	 * before each file is deleted and before the list is written: a lock another request took over ends the deletions,
	 * writes nothing more, and is said as a record being changed. What is left is said in a
	 * sentence each, once; a call that left something is done, so the Administrator reads why at once, except a busy
	 * registration Restore, which asks WordPress to retry after that request finishes.
	 *
	 * Frozen at the start, nothing is read or written: retained, the freeze's line, done. A freeze begun inside a record
	 * lets that record finish, then nothing more is written: the call stops before the next record or step the same
	 * way. The setting decides nothing but one sentence: while the site does not keep the record, the last call says
	 * the person's rows in Airtable must be erased too, since the next fill would bring them back. No history row of
	 * its own: the stores write theirs. No email, no Airtable request.
	 *
	 * @param string $email The address.
	 * @param int    $page  WordPress's count of its calls; not read: each call takes up what is not erased yet.
	 * @return array `items_removed`, `items_retained`, `messages` and `done`, as WordPress reads them.
	 */
	public static function erase( $email, $page = 1 ): array {
		unset( $page );

		$run = array(
			'removed'  => false,
			'retained' => false,
			'stopped'  => false,
			'again'    => false,
			'messages' => array(),
			'files'    => array(),
		);

		if ( '' === self::address( $email ) ) {
			return self::erasure( $run, true );
		}

		if ( WPCPM_People_Freeze::holds_fresh() ) {
			self::stop( $run );

			return self::erasure( $run, true );
		}

		$work = static function () use ( $email, &$run ) {
			return self::erase_person( self::person( $email ), $run );
		};

		$more = class_exists( 'WPCPM_People_Views' ) ? WPCPM_People_Views::batch( $work ) : $work();
		$done = empty( $run['restore_busy'] ) && ( ! $more || $run['again'] || $run['stopped'] );

		if ( $done && ! WPCPM_People::on_site() ) {
			$run['messages'][] = __( 'Until the site keeps the record, erase this person\'s rows in Airtable too, or the next fill brings them back.', 'wpcredits-program-manager' );
		}

		return self::erasure( $run, $done );
	}

	/**
	 * Retention, called by the daily run (`WPCPM_Student_Graduation::daily()`), in site mode only and never while
	 * frozen (design 13.3):
	 *
	 * 1. Accessibility needs: cleared through the enrollments store (`WPCPM_Enrollments::clear_access()`) once
	 *    `ACCESS_DAYS` days have passed since the enrollment's newest move into a closed state, or since the switch
	 *    (`WPCPM_People_Switch::switched_at()`) when it has none; a switch time of 0 passes it over.
	 * 2. Spam: an enrollment at `spam` whose every `enrollment_moved` row goes between `registered` and `spam` is
	 *    deleted for good once `SPAM_DAYS` days have passed since its newest move to `spam`, or since the switch when
	 *    it has no move row at all and was made at or before the switch; under the person's lock, read afresh, its
	 *    stored files, Administrators' notes, history rows and post go. The views of a deleted enrollment are not
	 *    rebuilt here: the daily run wraps its steps in the views' batch and books one rebuild after them, which drops
	 *    the list row and the roster entry.
	 * 3. Half-written enrollments: a post of the enrollment type at either status with no key whose `post_date_gmt` is
	 *    more than `DAY_IN_SECONDS` before `$now` is deleted for good with its meta, under the address's and the
	 *    account's locks, taken without waiting, around a fresh read and the delete. A post that names nobody (no
	 *    account and no stored address) is kept, since no lock could cover it; one cut between its name and its
	 *    address stays for that reason.
	 *
	 * @param int $now Unix time of the run; 0 for `time()`.
	 * @return array{access_cleared: int, spam_deleted: int, half_deleted: int}
	 */
	public static function retain( $now = 0 ): array {
		$done = array(
			'access_cleared' => 0,
			'spam_deleted'   => 0,
			'half_deleted'   => 0,
		);

		if ( ! self::on_site() || self::frozen_now() ) {
			return $done;
		}

		$now = (int) $now;

		if ( $now <= 0 ) {
			$now = time();
		}

		$stopped                = false;
		$done['access_cleared'] = self::retain_access( $now, $stopped );

		if ( ! $stopped ) {
			$done['spam_deleted'] = self::retain_spam( $now, $stopped );
		}

		if ( ! $stopped ) {
			$done['half_deleted'] = self::retain_half_written( $now, $stopped );
		}

		return $done;
	}

	/**
	 * Clear accessibility needs on closed enrollments once `ACCESS_DAYS` days have passed since they closed.
	 *
	 * One query of enrollments at both statuses whose `META_ACCESS` is not '' and whose `META_STATE` is closed, then
	 * their `enrollment_moved` rows in one batch query. Each due enrollment is cleared through
	 * `WPCPM_Enrollments::clear_access( $post_id, 0 )` alone; `false` and `WP_Error` count nothing so the next day's
	 * run tries again.
	 *
	 * @param int  $now     Unix time of the run.
	 * @param bool $stopped Set to true if a freeze began or site mode turned off during the loop.
	 * @return int How many enrollments had their accessibility needs cleared.
	 */
	private static function retain_access( $now, &$stopped ): int {
		$closed = WPCPM_Enrollment_States::closed_states();
		$ids    = array_map(
			'intval',
			(array) get_posts(
				array(
					'post_type'        => WPCPM_Enrollments::POST_TYPE,
					'post_status'      => WPCPM_Enrollments::ALL_STATUSES,
					'fields'           => 'ids',
					'numberposts'      => -1,
					'orderby'          => 'ID',
					'order'            => 'ASC',
					'suppress_filters' => true,
					'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- once a day, closed enrollments that still hold accessibility needs.
						'relation' => 'AND',
						array(
							'key'     => WPCPM_Enrollments::META_ACCESS,
							'value'   => '',
							'compare' => '!=',
						),
						array(
							'key'     => WPCPM_Enrollments::META_STATE,
							'value'   => $closed,
							'compare' => 'IN',
						),
					),
				)
			)
		);

		if ( array() === $ids ) {
			return 0;
		}

		_prime_post_caches( $ids, false, true );

		$records = array();

		foreach ( $ids as $id ) {
			$record = WPCPM_Enrollments::get( $id );

			if ( null !== $record && '' !== (string) $record['access'] && in_array( (string) $record['state'], $closed, true ) ) {
				$records[ $id ] = $record;
			}
		}

		if ( array() === $records ) {
			return 0;
		}

		$moves    = self::moves_for( array_values( array_unique( array_column( $records, 'key' ) ) ) );
		$switched = null;
		$cleared  = 0;

		foreach ( $records as $id => $record ) {
			$day = self::closed_day( isset( $moves[ $record['key'] ] ) ? $moves[ $record['key'] ] : array(), $closed );

			if ( 0 === $day ) {
				$day = self::switch_day( $id, $switched );
			}

			if ( $day <= 0 || $day + self::ACCESS_DAYS * DAY_IN_SECONDS > $now ) {
				continue;
			}

			if ( self::frozen_now() || ! self::on_site() ) {
				$stopped = true;
				break;
			}

			// The state read at the start may be old by now: it is read again from the table.
			self::forget_copies( $id );
			$fresh = WPCPM_Enrollments::get( $id );

			if ( null === $fresh || ! in_array( (string) $fresh['state'], $closed, true ) ) {
				continue;
			}

			if ( true === WPCPM_Enrollments::clear_access( $id, 0 ) ) {
				++$cleared;
			}
		}

		return $cleared;
	}

	/**
	 * Delete for good Spam enrollments that came only from Waiting for a decision once `SPAM_DAYS` days have passed.
	 *
	 * Under the person's lock: its stored files, Administrators' notes, every history row of its key, then the post
	 * with its meta, and its notes once more. The views are left to the rebuild the daily run books after its steps.
	 *
	 * @param int  $now     Unix time of the run.
	 * @param bool $stopped Set to true if a freeze began or site mode turned off during the loop.
	 * @return int How many Spam enrollments were deleted.
	 */
	private static function retain_spam( $now, &$stopped ): int {
		$ids = array_map(
			'intval',
			(array) get_posts(
				array(
					'post_type'        => WPCPM_Enrollments::POST_TYPE,
					'post_status'      => WPCPM_Enrollments::ALL_STATUSES,
					'meta_key'         => WPCPM_Enrollments::META_STATE, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- once a day, enrollments at Spam.
					'meta_value'       => WPCPM_Enrollment_States::SPAM, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- once a day, enrollments at Spam.
					'fields'           => 'ids',
					'numberposts'      => -1,
					'orderby'          => 'ID',
					'order'            => 'ASC',
					'suppress_filters' => true,
				)
			)
		);

		if ( array() === $ids ) {
			return 0;
		}

		_prime_post_caches( $ids, false, true );

		$records = array();

		foreach ( $ids as $id ) {
			$record = WPCPM_Enrollments::get( $id );

			if ( null !== $record && WPCPM_Enrollment_States::SPAM === $record['state'] ) {
				$records[ $id ] = $record;
			}
		}

		if ( array() === $records ) {
			return 0;
		}

		$moves    = self::moves_for( array_values( array_unique( array_column( $records, 'key' ) ) ) );
		$switched = null;
		$deleted  = 0;

		foreach ( $records as $id => $record ) {
			$moves_of = isset( $moves[ $record['key'] ] ) ? $moves[ $record['key'] ] : array();

			$day = self::spam_day( $record, $moves_of, array() === $moves_of ? self::switch_day( $id, $switched, (string) $record['key'] ) : 0 );

			if ( ! self::spam_due( $day, $now ) ) {
				continue;
			}

			if ( self::frozen_now() || ! self::on_site() ) {
				$stopped = true;
				break;
			}

			$email = is_string( $record['email'] ) ? $record['email'] : '';
			$lock  = WPCPM_Enrollments::lock_name( $record['user_id'], $email );
			$gone  = WPCPM_Enrollments::with_lock(
				$record['user_id'],
				$email,
				static function () use ( $id, $lock, $now, &$switched ) {
					return self::delete_spam_locked( $id, $lock, $now, $switched );
				}
			);

			if ( true === $gone ) {
				++$deleted;
			}
		}

		return $deleted;
	}

	/**
	 * Delete one Spam enrollment under the person's lock: read the record afresh from the table, with its history,
	 * then delete stored files, Administrators' notes, history rows (non-move rows first, move rows last), the post
	 * with its meta, and the notes once more.
	 *
	 * @param int      $post_id  The enrollment's post ID.
	 * @param string   $lock     The lock name held.
	 * @param int      $now      Unix time of the run.
	 * @param int|null $switched Cached `switched_at()` value, loaded lazily.
	 * @return bool True once deleted; false when skipped or anything could not be deleted.
	 */
	private static function delete_spam_locked( $post_id, $lock, $now, &$switched ): bool {
		self::forget_copies( $post_id );

		$record = WPCPM_Enrollments::get( $post_id );

		if ( null === $record ) {
			return false;
		}

		$email = is_string( $record['email'] ) ? $record['email'] : '';

		// One being erased is its erasure's alone: it waits for the erasure to finish.
		if ( WPCPM_Enrollments::lock_name( $record['user_id'], $email ) !== $lock || self::erasing( $post_id ) ) {
			return false;
		}

		$key   = (string) $record['key'];
		$rows  = WPCPM_Institution_Audit::entries_for_enrollment( $key, 0 );
		$moves = array();

		foreach ( $rows as $row ) {
			if ( WPCPM_Institution_Audit::KIND_ENROLLMENT_MOVED === $row['kind'] ) {
				$data    = isset( $row['data'] ) && is_array( $row['data'] ) ? $row['data'] : array();
				$moves[] = array(
					'from' => isset( $data['from'] ) && is_string( $data['from'] ) ? $data['from'] : '',
					'to'   => isset( $data['to'] ) && is_string( $data['to'] ) ? $data['to'] : '',
					'time' => (int) $row['time'],
				);
			}
		}

		$day = self::spam_day( $record, $moves, array() === $moves ? self::switch_day( $post_id, $switched, $key ) : 0 );

		if ( ! self::spam_due( $day, $now ) ) {
			return false;
		}

		$run = array(
			'removed'  => false,
			'retained' => false,
			'stopped'  => false,
			'again'    => false,
			'messages' => array(),
			'files'    => array(),
		);

		$left  = ! self::delete_registered( $record, array( 'user_id' => (int) $record['user_id'] ), array( (int) $record['post_id'] ), $run );
		$notes = WPCPM_Person_Notes::delete_for( $key );

		if ( $notes['left'] > 0 ) {
			$left = true;
		}

		if ( $left ) {
			return false;
		}

		$move_ids  = array();
		$other_ids = array();

		// Every row the key lists goes with the registration, one its writer did not finish among them (eraser fix 7b).
		foreach ( WPCPM_Institution_Audit::entries_for_enrollment( $key, 0, true ) as $row ) {
			if ( WPCPM_Institution_Audit::KIND_ENROLLMENT_MOVED === $row['kind'] ) {
				$move_ids[] = (int) $row['id'];
			} else {
				$other_ids[] = (int) $row['id'];
			}
		}

		foreach ( array_merge( $other_ids, $move_ids ) as $row_id ) {
			if ( ! ( wp_delete_post( $row_id, true ) && ! get_post( $row_id ) ) ) {
				return false;
			}
		}

		if ( ! ( wp_delete_post( $post_id, true ) && ! get_post( $post_id ) ) ) {
			return false;
		}

		// A note written while the rest went has no enrollment left to be found by: it goes now.
		WPCPM_Person_Notes::delete_for( $key );

		return true;
	}

	/**
	 * Delete half-written enrollment posts at either status with no key whose `post_date_gmt` is more than a day old.
	 *
	 * @param int  $now     Unix time of the run.
	 * @param bool $stopped Set to true if a freeze began or site mode turned off during the loop.
	 * @return int How many half-written enrollment posts were deleted.
	 */
	private static function retain_half_written( $now, &$stopped ): int {
		$cutoff = $now - DAY_IN_SECONDS;
		$ids    = array_map(
			'intval',
			(array) get_posts(
				array(
					'post_type'        => WPCPM_Enrollments::POST_TYPE,
					'post_status'      => WPCPM_Enrollments::ALL_STATUSES,
					'fields'           => 'ids',
					'numberposts'      => -1,
					'orderby'          => 'ID',
					'order'            => 'ASC',
					'suppress_filters' => true,
					'date_query'       => array(
						array(
							'column'    => 'post_date_gmt',
							'before'    => gmdate( 'Y-m-d H:i:s', $cutoff ),
							'inclusive' => false,
						),
					),
					'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- once a day, half-written enrollment posts with no key.
						'relation' => 'OR',
						array(
							'key'     => WPCPM_Enrollments::META_KEY,
							'compare' => 'NOT EXISTS',
						),
						array(
							'key'   => WPCPM_Enrollments::META_KEY,
							'value' => '',
						),
					),
				)
			)
		);

		if ( array() === $ids ) {
			return 0;
		}

		_prime_post_caches( $ids, false, true );

		$deleted = 0;

		foreach ( $ids as $post_id ) {
			// The query's own copies narrow the list; what is deleted is read afresh under the locks.
			if ( null === self::half_written_owner( $post_id, $cutoff, false ) ) {
				continue;
			}

			if ( self::delete_half_written( $post_id, $cutoff, $stopped ) ) {
				++$deleted;
			}

			if ( $stopped ) {
				break;
			}
		}

		return $deleted;
	}

	/**
	 * Delete one half-written enrollment post under the address's and the account's locks, taken in that order
	 * without waiting and let go on every path: a lock that cannot be taken keeps the post for a later run. The post
	 * is read afresh once the locks are held, and goes only if it is still half-written and still the same person's.
	 *
	 * @param int  $post_id The post.
	 * @param int  $cutoff  Unix time before which a half-written post is old enough to go.
	 * @param bool $stopped Set to true if a freeze began or site mode turned off.
	 * @return bool Whether the post was deleted.
	 */
	private static function delete_half_written( $post_id, $cutoff, &$stopped ): bool {
		$owner = self::half_written_owner( $post_id, $cutoff, true );

		if ( null === $owner ) {
			return false;
		}

		$names = array();

		if ( '' !== $owner['email'] ) {
			$names[] = WPCPM_Enrollments::lock_name( 0, $owner['email'] );
		}

		if ( $owner['author'] > 0 ) {
			$names[] = WPCPM_Enrollments::lock_name( $owner['author'] );
		}

		// No lock covers a post that names nobody: a retry of its insert would hold none of the same.
		if ( array() === $names ) {
			return false;
		}

		$tokens = array();

		try {
			foreach ( array_unique( $names ) as $name ) {
				$token = WPCPM_Lock::take( $name, WPCPM_Enrollments::LOCK_TTL );

				if ( '' === $token ) {
					return false;
				}

				$tokens[ $name ] = $token;
			}

			if ( self::half_written_owner( $post_id, $cutoff, true ) !== $owner ) {
				return false;
			}

			if ( self::frozen_now() || ! self::on_site() ) {
				$stopped = true;

				return false;
			}

			return (bool) wp_delete_post( $post_id, true ) && ! get_post( $post_id );
		} finally {
			foreach ( array_reverse( $tokens, true ) as $name => $token ) {
				WPCPM_Lock::release( $name, $token );
			}
		}
	}

	/**
	 * Whose a post is while it is half-written: an enrollment post, at either status, with no key and made more than
	 * a day before `$cutoff`.
	 *
	 * @param int  $post_id The post.
	 * @param int  $cutoff  Unix time before which a half-written post is old enough to go.
	 * @param bool $fresh   Whether the request's copies of the post and its meta are dropped first.
	 * @return array|null `array( 'author' => int, 'email' => string )`, or null when it is not such a post.
	 */
	private static function half_written_owner( $post_id, $cutoff, $fresh ): ?array {
		if ( $fresh ) {
			self::forget_copies( $post_id );
		}

		$post = get_post( $post_id );

		if ( ! $post instanceof WP_Post || WPCPM_Enrollments::POST_TYPE !== $post->post_type || ! in_array( $post->post_status, WPCPM_Enrollments::ALL_STATUSES, true ) ) {
			return null;
		}

		if ( '' !== trim( (string) get_post_meta( $post_id, WPCPM_Enrollments::META_KEY, true ) ) ) {
			return null;
		}

		$created = self::post_gmt_time( $post );

		if ( $created <= 0 || $created >= $cutoff ) {
			return null;
		}

		return array(
			'author' => (int) $post->post_author,
			'email'  => trim( (string) get_post_meta( $post_id, WPCPM_Enrollments::META_EMAIL, true ) ),
		);
	}

	/**
	 * Drop the request's copies of a post and of its meta, so the next read comes from the table.
	 *
	 * @param int $post_id The post.
	 */
	private static function forget_copies( $post_id ): void {
		wp_cache_delete( $post_id, 'post_meta' );
		wp_cache_delete( $post_id, 'posts' );
	}

	/**
	 * The day a record with no move row counts from. A post made at or before the switch counts from the switch's
	 * day. A post made after it counts from its own day when its key has no history row of any kind: every site
	 * insert writes its "made" row before its key, and only the Spam deletion removes history rows, so such a post is
	 * a deletion cut short. Any other post is passed over (0): a record made on the site afterwards has its own moves.
	 *
	 * @param int      $post_id  The enrollment's post ID.
	 * @param int|null $switched Cached `switched_at()` value, loaded lazily.
	 * @param string   $key      The enrollment's key, or '' when the caller has none.
	 * @param-out int  $switched
	 * @return int
	 */
	private static function switch_day( $post_id, &$switched, $key = '' ): int {
		if ( null === $switched ) {
			$switched = self::switched_at();
		}

		if ( $switched <= 0 ) {
			return 0;
		}

		$post = get_post( $post_id );
		$made = $post instanceof WP_Post ? self::post_gmt_time( $post ) : 0;

		if ( $made > 0 && $made <= $switched ) {
			return $switched;
		}

		return '' !== $key && $made > 0 && array() === WPCPM_Institution_Audit::entries_for_enrollment( $key, 0 ) ? $made : 0;
	}

	/**
	 * Batch-read `enrollment_moved` history rows for a set of enrollment keys, exact key match in PHP; a row with no
	 * data, which its writer did not finish, is passed over.
	 *
	 * @param string[] $keys Enrollment keys.
	 * @return array<string, array[]> Key => list of `array( 'from', 'to', 'time' )`.
	 */
	private static function moves_for( array $keys ): array {
		$wanted = array();

		foreach ( $keys as $key ) {
			if ( is_string( $key ) && '' !== $key ) {
				$wanted[ $key ] = true;
			}
		}

		if ( array() === $wanted ) {
			return array();
		}

		$by_key = array();

		foreach ( array_chunk( array_keys( $wanted ), 200 ) as $chunk ) {
			$ids = array_map(
				'intval',
				(array) get_posts(
					array(
						'post_type'        => WPCPM_Institution_Audit::POST_TYPE,
						'post_status'      => 'private',
						'fields'           => 'ids',
						'numberposts'      => -1,
						'orderby'          => 'ID',
						'order'            => 'ASC',
						'suppress_filters' => true,
						'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- once a day, move rows of the enrollments retention inspects.
							'relation' => 'AND',
							array(
								'key'   => WPCPM_Institution_Audit::META_KIND,
								'value' => WPCPM_Institution_Audit::KIND_ENROLLMENT_MOVED,
							),
							array(
								'key'     => WPCPM_Institution_Audit::META_ENROLLMENT,
								'value'   => $chunk,
								'compare' => 'IN',
							),
						),
					)
				)
			);

			if ( array() === $ids ) {
				continue;
			}

			_prime_post_caches( $ids, false, true );

			foreach ( $ids as $id ) {
				$post = get_post( $id );

				if ( ! $post instanceof WP_Post || WPCPM_Institution_Audit::POST_TYPE !== $post->post_type ) {
					continue;
				}

				if ( WPCPM_Institution_Audit::KIND_ENROLLMENT_MOVED !== get_post_meta( $id, WPCPM_Institution_Audit::META_KIND, true ) ) {
					continue;
				}

				$key = (string) get_post_meta( $id, WPCPM_Institution_Audit::META_ENROLLMENT, true );

				if ( ! isset( $wanted[ $key ] ) ) {
					continue;
				}

				$data = get_post_meta( $id, WPCPM_Institution_Audit::META_DATA, true );

				// A move row with no data is one a request stopped on its way (eraser fix 7b): it moved nothing.
				if ( ! is_array( $data ) ) {
					continue;
				}

				$by_key[ $key ][] = array(
					'from' => isset( $data['from'] ) && is_string( $data['from'] ) ? $data['from'] : '',
					'to'   => isset( $data['to'] ) && is_string( $data['to'] ) ? $data['to'] : '',
					'time' => (int) get_post_time( 'U', true, $post ),
				);
			}
		}

		return $by_key;
	}

	/**
	 * The time of the newest `enrollment_moved` row whose `to` is a closed state, or 0 when there is none.
	 *
	 * @param array[]  $moves  Move rows (`from`, `to`, `time`).
	 * @param string[] $closed Closed state keys.
	 * @return int
	 */
	private static function closed_day( array $moves, array $closed ): int {
		$day = 0;

		foreach ( $moves as $move ) {
			if ( in_array( $move['to'], $closed, true ) && $move['time'] > $day ) {
				$day = $move['time'];
			}
		}

		return $day;
	}

	/**
	 * The day a Spam enrollment counts `SPAM_DAYS` from, or 0 when it is ineligible for deletion or has no day.
	 *
	 * @param array   $record   The enrollment, as `WPCPM_Enrollments::get()` reads it.
	 * @param array[] $moves    Its `enrollment_moved` rows (`from`, `to`, `time`).
	 * @param int     $switched The day it counts from when it has no move row: the switch's, from `switch_day()`, or 0.
	 * @return int
	 */
	private static function spam_day( array $record, array $moves, $switched ): int {
		if ( WPCPM_Enrollment_States::SPAM !== $record['state'] ) {
			return 0;
		}

		$closed_from = is_string( $record['closed_from'] ) ? $record['closed_from'] : '';

		if ( '' !== $closed_from && WPCPM_Enrollment_States::REGISTERED !== $closed_from ) {
			return 0;
		}

		if ( array() === $moves ) {
			return $switched > 0 ? $switched : 0;
		}

		$day = 0;

		foreach ( $moves as $move ) {
			$to_spam   = WPCPM_Enrollment_States::REGISTERED === $move['from'] && WPCPM_Enrollment_States::SPAM === $move['to'];
			$from_spam = WPCPM_Enrollment_States::SPAM === $move['from'] && WPCPM_Enrollment_States::REGISTERED === $move['to'];

			if ( ! $to_spam && ! $from_spam ) {
				return 0;
			}

			if ( $to_spam && $move['time'] > $day ) {
				$day = $move['time'];
			}
		}

		return $day;
	}

	/**
	 * Whether a Spam enrollment's day has reached `SPAM_DAYS` by `$now`.
	 *
	 * @param int $day Unix time from `spam_day()`, 0 for none.
	 * @param int $now Unix time of the run.
	 * @return bool
	 */
	private static function spam_due( $day, $now ): bool {
		return $day > 0 && $day + self::SPAM_DAYS * DAY_IN_SECONDS <= $now;
	}

	/**
	 * A post's `post_date_gmt` parsed in UTC, or 0 when empty or invalid.
	 *
	 * @param WP_Post $post The post.
	 * @return int
	 */
	private static function post_gmt_time( WP_Post $post ): int {
		$date = is_string( $post->post_date_gmt ) ? trim( $post->post_date_gmt ) : '';

		if ( '' === $date || '0000-00-00 00:00:00' === $date ) {
			return 0;
		}

		$parsed = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $date, new DateTimeZone( 'UTC' ) );

		return $parsed instanceof DateTimeImmutable && $parsed->format( 'Y-m-d H:i:s' ) === $date ? $parsed->getTimestamp() : 0;
	}

	/**
	 * Whether the record is frozen, asked afresh when the freeze class supports it.
	 *
	 * @return bool
	 */
	private static function frozen_now(): bool {
		if ( ! class_exists( 'WPCPM_People_Freeze' ) ) {
			return false;
		}

		return (bool) WPCPM_People_Freeze::holds_fresh();
	}

	/**
	 * Whether the site keeps the students' and mentors' record.
	 *
	 * @return bool
	 */
	private static function on_site(): bool {
		return class_exists( 'WPCPM_People' ) && WPCPM_People::on_site();
	}

	/**
	 * When the switch turned site mode on, or 0 when the switch class is not loaded or holds no time.
	 *
	 * @return int
	 */
	private static function switched_at(): int {
		return class_exists( 'WPCPM_People_Switch' ) ? max( 0, (int) WPCPM_People_Switch::switched_at() ) : 0;
	}

	/**
	 * A page as a whole number from 1: what is no number is the first page, and a number too large to be a whole
	 * one is the largest there is, which is beyond any list.
	 *
	 * @param mixed $page The page, as it was handed.
	 * @return int
	 */
	private static function page_number( $page ): int {
		if ( ! is_scalar( $page ) ) {
			return 1;
		}

		if ( is_string( $page ) && is_numeric( $page ) ) {
			$page = $page + 0;
		}

		if ( is_float( $page ) ) {
			if ( is_nan( $page ) || $page < 1 ) {
				return 1;
			}

			return $page >= PHP_INT_MAX ? PHP_INT_MAX : (int) $page;
		}

		return max( 1, (int) $page );
	}

	/**
	 * An address as both tools take one: trimmed and lowercased, or '' for anything `is_email()` does not take.
	 *
	 * @param mixed $email The address, as WordPress hands it.
	 * @return string
	 */
	private static function address( $email ): string {
		$email = is_string( $email ) ? strtolower( trim( $email ) ) : '';

		return '' !== $email && is_email( $email ) ? $email : '';
	}

	/**
	 * The person at an address: their account and what the record holds of them.
	 *
	 * The address is trimmed and lowercased; '' or anything `is_email()` does not take answers the empty person and
	 * reads nothing. The account is the one whose own address, in lower case, is the address exactly. `enrollments`
	 * and `mentors` are the records that are the person's, removed ones among them (a removed record still holds its
	 * values), each as its store's `get()` reads it, in post ID order. `elsewhere` holds, apart, the records stored
	 * at the address that another account holds: they are that account's, and only the address in them is this
	 * person's. A post with no key is in no list.
	 *
	 * @param mixed $email The address, as WordPress hands it.
	 * @return array `email` (cleaned, '' for none), `user_id` (0 for none), `enrollments`, `mentors`, `registrations`
	 *               (`WP_Post[]`, in post ID order) and `elsewhere` (`enrollments` and `mentors`).
	 */
	private static function person( $email ): array {
		$person = array(
			'email'         => '',
			'user_id'       => 0,
			'enrollments'   => array(),
			'mentors'       => array(),
			'registrations' => array(),
			'elsewhere'     => array(
				'enrollments' => array(),
				'mentors'     => array(),
			),
		);

		$email = self::address( $email );

		if ( '' === $email ) {
			return $person;
		}

		$person['email'] = $email;

		// The database finds an account's address without regard to letter case or accents: only the account whose
		// own address is the address counts.
		$user = get_user_by( 'email', $email );

		if ( is_object( $user ) && isset( $user->user_email ) && is_string( $user->user_email ) && strtolower( $user->user_email ) === $email ) {
			$person['user_id'] = (int) $user->ID;
		}

		list( $person['enrollments'], $person['elsewhere']['enrollments'] ) = self::records( WPCPM_Enrollments::POST_TYPE, WPCPM_Enrollments::META_EMAIL, WPCPM_Enrollments::ALL_STATUSES, array( 'WPCPM_Enrollments', 'get' ), $email, $person['user_id'] );
		list( $person['mentors'], $person['elsewhere']['mentors'] )         = self::records( WPCPM_Mentor_Records::POST_TYPE, WPCPM_Mentor_Records::META_EMAIL, WPCPM_Mentor_Records::ALL_STATUSES, array( 'WPCPM_Mentor_Records', 'get' ), $email, $person['user_id'] );

		$person['registrations'] = self::registrations( $email );

		return $person;
	}

	/**
	 * The records of one store that an address or its account reaches: one query by the stored address and, with an
	 * account, one by the author, at every status the store has, the posts and their meta read in one go.
	 *
	 * @param string   $post_type The store's post type.
	 * @param string   $meta_key  The meta key the store keeps the address under.
	 * @param string[] $statuses  Every status of the store, a removed record's among them.
	 * @param callable $get       The store's `get()`.
	 * @param string   $email     The address, cleaned.
	 * @param int      $user_id   The account whose own address it is, 0 for none.
	 * @return array[] Two lists, each in post ID order: the records that are the person's, and the records stored at
	 *                 the address that another account holds.
	 */
	private static function records( $post_type, $meta_key, array $statuses, callable $get, $email, $user_id ): array {
		$lookups = array(
			array(
				'meta_key'   => $meta_key,
				'meta_value' => $email,
			),
		);

		if ( $user_id > 0 ) {
			$lookups[] = array( 'author' => $user_id );
		}

		$ids = array();

		foreach ( $lookups as $lookup ) {
			$found = get_posts(
				array_merge(
					array(
						'post_type'        => $post_type,
						'post_status'      => $statuses,
						'fields'           => 'ids',
						'numberposts'      => -1,
						'orderby'          => 'ID',
						'order'            => 'ASC',
						'suppress_filters' => true,
					),
					$lookup
				)
			);

			foreach ( (array) $found as $id ) {
				$ids[ (int) $id ] = (int) $id;
			}
		}

		ksort( $ids );

		if ( array() !== $ids ) {
			_prime_post_caches( array_values( $ids ), false, true );
		}

		$theirs    = array();
		$elsewhere = array();

		foreach ( $ids as $id ) {
			$record = call_user_func( $get, $id );

			if ( ! is_array( $record ) ) {
				continue;
			}

			if ( self::theirs( $record, $email, $user_id ) ) {
				$theirs[] = $record;
			} elseif ( is_string( $record['email'] ) && $record['email'] === $email ) {
				$elsewhere[] = $record;
			}
		}

		return array( $theirs, $elsewhere );
	}

	/**
	 * Whether a record is the person's: held by the person's account, or stored at the address exactly, as the
	 * database compares it, and held by nobody or by an account that is gone, so the address is all that holds it.
	 * `records()` finds the person's by it, and `mark()` asks it again under the record's lock before it marks one.
	 *
	 * @param array  $record  An enrollment or a mentor record, as its store's `get()` reads it.
	 * @param string $email   The address, cleaned.
	 * @param int    $user_id The account whose own address it is, 0 for none.
	 * @return bool
	 */
	private static function theirs( array $record, $email, $user_id ): bool {
		$holder = (int) $record['user_id'];

		if ( $user_id > 0 && $holder === (int) $user_id ) {
			return true;
		}

		return is_string( $record['email'] ) && $record['email'] === $email && ( 0 === $holder || ! is_object( get_userdata( $holder ) ) );
	}

	/**
	 * The registrations sent from an address, whatever became of each, in post ID order. A registration keeps its
	 * address as a hash alone (`WPCPM_Student_Registration::email_hash()`), so it is found by that hash, compared
	 * exactly. The hash is salted with the site's keys: after those keys change, an export no longer finds the
	 * registrations sent before.
	 *
	 * @param string $email The address, cleaned.
	 * @return WP_Post[]
	 */
	private static function registrations( $email ): array {
		$hash = WPCPM_Student_Registration::email_hash( $email );

		if ( '' === $hash ) {
			return array();
		}

		$ids = get_posts(
			array(
				'post_type'        => WPCPM_Student_Registration::POST_TYPE,
				// Whatever became of it: a registration is stored private at every state, and deleted for good.
				'post_status'      => 'private',
				'meta_key'         => WPCPM_Student_Registration::META_EMAIL,
				'meta_value'       => $hash,
				'fields'           => 'ids',
				'numberposts'      => -1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
			)
		);

		$ids = array_map( 'intval', (array) $ids );

		if ( array() !== $ids ) {
			_prime_post_caches( $ids, false, true );
		}

		$found = array();

		foreach ( $ids as $id ) {
			$post = WPCPM_Student_Registration::registration( $id );

			if ( null !== $post && WPCPM_Student_Registration::email_of( $post ) === $hash ) {
				$found[] = $post;
			}
		}

		return $found;
	}

	/**
	 * The eraser's work for one person, inside the views' batch: the records not erased yet, the person's and those
	 * that carry the address's mark (`marked()`), and the person's enrollments erased whole that the fill's registry
	 * still holds an entry of, at most `PAGE` of them, each after a fresh read of the freeze; then, once no record is
	 * left and none was left for the next erasure, the account, the registrations and the half-written posts. A record
	 * that carries the mark is this erasure's whatever address or account it holds now, erased whole or not, and is
	 * taken up until it reads back erased (`finish()`); it is never also one whose address alone goes.
	 *
	 * @param array $person A person of `person()`.
	 * @param array $run    The call's answer so far, written here.
	 * @return bool Whether records are left for another call.
	 */
	private static function erase_person( array $person, array &$run ): bool {
		// Ensure snapshots are deleted before enrollments lose their usernames, even if called directly.
		if ( class_exists( 'WPCPM_Grad_Snapshots' ) ) {
			$snapshots      = WPCPM_Grad_Snapshots::erase( $person['email'] );
			$run['removed'] = $run['removed'] || ! empty( $snapshots['items_removed'] );

			if ( ! empty( $snapshots['items_retained'] ) ) {
				$message = ! empty( $snapshots['messages'][0] ) ? (string) $snapshots['messages'][0] : self::changing();
				self::note_retained( $run, $message, true );

				return false;
			}
		}

		if ( ! self::erase_parity( $person, $run ) ) {
			return false;
		}

		$actor       = (int) get_current_user_id();
		$mark        = wp_hash( $person['email'] );
		$marked      = self::marked( $mark );
		$enrollments = array();
		$mentors     = array();
		$tasks       = array();

		foreach ( array_merge( $person['enrollments'], $marked['enrollments'] ) as $record ) {
			$enrollments[ (int) $record['post_id'] ] = $record;
		}

		foreach ( array_merge( $person['mentors'], $marked['mentors'] ) as $record ) {
			$mentors[ (int) $record['post_id'] ] = $record;
		}

		ksort( $enrollments );
		ksort( $mentors );

		// The enrollments this erasure takes as its own: the ones it marks and the ones that carry its mark. One that
		// carries another erasure's mark is that erasure's: its name stays on the schools' lists, its rows there are not
		// this erasure's, and a file it names is another person's to this erasure (`own_of()`).
		$mine     = self::own_of( $enrollments, $mark );
		$own      = array_keys( $mine );
		$registry = self::registry();

		// A record keeps the mark until its erasure is finished: one erased whole that carries it still is taken up
		// again. One erased whole with no mark that the registry still holds an entry of is taken up for its files and
		// entries alone.
		foreach ( $enrollments as $id => $record ) {
			if ( ! self::is_erased( $record ) || isset( $marked['enrollments'][ $id ] ) || self::has_kept_notes( $record, false ) ) {
				$tasks[] = array( 'enrollment', $record );
			} elseif ( self::holds_entry( $registry, $record ) ) {
				$tasks[] = array( 'registry', $record );
			}
		}

		foreach ( $mentors as $id => $record ) {
			if ( ! self::is_erased( $record, true ) || isset( $marked['mentors'][ $id ] ) || self::has_kept_notes( $record, true ) ) {
				$tasks[] = array( 'mentor', $record );
			}
		}

		// A record at the address that another account holds loses the address alone, unless this erasure marked it.
		foreach ( $person['elsewhere']['enrollments'] as $record ) {
			if ( ! isset( $enrollments[ (int) $record['post_id'] ] ) ) {
				$tasks[] = array( 'elsewhere', $record );
			}
		}

		foreach ( $person['elsewhere']['mentors'] as $record ) {
			if ( ! isset( $mentors[ (int) $record['post_id'] ] ) ) {
				$tasks[] = array( 'elsewhere mentor', $record );
			}
		}

		// The names of the enrollments about to be erased go from the other rows of the schools' lists before the
		// enrollments do: once an enrollment is erased nothing finds its name any more. A name goes from the lists of the
		// enrollment's school only.
		$named  = array();
		$keys   = self::row_keys_of( $mine );
		$wanted = false;

		foreach ( $tasks as $task ) {
			$name = 'enrollment' === $task[0] && isset( $mine[ (int) $task[1]['post_id'] ] ) && is_string( $task[1]['name'] ) ? trim( $task[1]['name'] ) : '';

			if ( '' !== $name && self::ERASED_ENROLLMENT['name'] !== $name ) {
				$named[ $name ][ self::cell( $task[1], 'institution' ) ] = true;
			}

			$wanted = $wanted || 'enrollment' === $task[0];
		}

		// A list still importing that names an enrollment about to be erased keeps it: the list's rows are written only
		// once it has finished, and nothing finds the name or the key of an enrollment once it is erased.
		$lists     = $wanted ? self::batch_ids() : array();
		$importing = self::importing_names( $lists );

		foreach ( array_slice( $tasks, 0, self::PAGE ) as $task ) {
			if ( ! self::go_on( $run ) ) {
				return false;
			}

			if ( 'enrollment' === $task[0] && array() !== $named ) {
				$unnamed = self::unname_lists( $lists, $named, $keys, $run );
				$named   = array();

				if ( ! $unnamed ) {
					return false;
				}
			}

			if ( 'enrollment' === $task[0] && self::kept_by_list( $importing, $task[1], $run ) ) {
				continue;
			}

			if ( 'enrollment' === $task[0] ) {
				self::erase_enrollment( $task[1], $person, $own, $mark, $actor, $run );
			} elseif ( 'registry' === $task[0] && '' !== self::mark_on( (int) $task[1]['post_id'] ) ) {
				// Erased whole, and marked by another erasure since: its files and entries are that erasure's to finish.
				self::note_retained( $run, self::erasing_words() );
			} elseif ( 'registry' === $task[0] ) {
				self::delete_registered( $task[1], $person, $own, $run );
			} elseif ( 'mentor' === $task[0] ) {
				self::erase_mentor( $task[1], $person, $mark, $actor, $run );
			} else {
				self::take_address_off( $task[1], 'elsewhere mentor' === $task[0], $person, $actor, $run );
			}
		}

		if ( count( $tasks ) > self::PAGE ) {
			return true;
		}

		// A record left for the next erasure (being changed, a write refused, a row or a file that would not go) is
		// not done yet: what the account keeps, the registrations and the half-written posts wait for the call that
		// finishes it.
		if ( $run['again'] ) {
			return false;
		}

		// Read again: a record another erasure marked while this one ran is that erasure's by now.
		$mine = self::own_of( $enrollments, $mark );

		if ( self::go_on( $run ) ) {
			self::account( $person, array_keys( $mine ), $run );
		}

		if ( self::go_on( $run ) ) {
			self::erase_registrations( $person, $run );
		}

		if ( self::go_on( $run ) ) {
			self::erase_half_written( $person, $run );
		}

		if ( self::go_on( $run ) ) {
			self::erase_applications( $person, $run );
		}

		if ( self::go_on( $run ) ) {
			self::erase_lists( $person, self::row_keys_of( $mine ), $run );
		}

		return false;
	}

	/**
	 * The enrollments an erasure takes as its own, each read past this request's copy of its meta: the ones that carry
	 * no mark, which it marks before it writes anything of them, and the ones that carry its own mark. One that carries
	 * another erasure's mark is left out.
	 *
	 * @param array[] $records Enrollments, post ID => the record as `WPCPM_Enrollments::get()` reads it.
	 * @param string  $mark    This erasure's mark, `wp_hash()` of the address.
	 * @return array[] The ones of them that are this erasure's, post ID => the record.
	 */
	private static function own_of( array $records, $mark ): array {
		$own = array();

		foreach ( $records as $id => $record ) {
			$on = self::mark_on( (int) $id );

			if ( '' === $on || $mark === $on ) {
				$own[ $id ] = $record;
			}
		}

		return $own;
	}

	/**
	 * The records that carry a mark (`META_ERASING`): an erasure of the address the mark is made of began them and was
	 * stopped before it finished, so this erasure finishes them. One query a store, by the meta key and its value; each
	 * found is read again past this request's copy of its meta and kept only when its mark is this one exactly, so a
	 * record another address's erasure began is left for that erasure.
	 *
	 * @param string $mark The mark, `wp_hash()` of the address.
	 * @return array[] `enrollments` and `mentors`, each post ID => the record as its store's `get()` reads it.
	 */
	private static function marked( $mark ): array {
		$found  = array(
			'enrollments' => array(),
			'mentors'     => array(),
		);
		$stores = array(
			'enrollments' => array( WPCPM_Enrollments::POST_TYPE, WPCPM_Enrollments::ALL_STATUSES, array( 'WPCPM_Enrollments', 'get' ) ),
			'mentors'     => array( WPCPM_Mentor_Records::POST_TYPE, WPCPM_Mentor_Records::ALL_STATUSES, array( 'WPCPM_Mentor_Records', 'get' ) ),
		);

		foreach ( $stores as $list => $store ) {
			$ids = array_map(
				'intval',
				(array) get_posts(
					array(
						'post_type'        => $store[0],
						'post_status'      => $store[1],
						'meta_key'         => self::META_ERASING,
						'meta_value'       => $mark,
						'fields'           => 'ids',
						'numberposts'      => -1,
						'orderby'          => 'ID',
						'order'            => 'ASC',
						'suppress_filters' => true,
						'cache_results'    => false,
					)
				)
			);

			foreach ( $ids as $id ) {
				wp_cache_delete( $id, 'post_meta' );
			}

			if ( array() !== $ids ) {
				_prime_post_caches( $ids, false, true );
			}

			foreach ( $ids as $id ) {
				// The database compares a meta value without regard to letter case: only this mark itself counts.
				if ( self::mark_on( $id ) !== $mark ) {
					continue;
				}

				$record = call_user_func( $store[2], $id );

				if ( is_array( $record ) ) {
					$found[ $list ][ $id ] = $record;
				}
			}
		}

		return $found;
	}

	/**
	 * Work on a record that carries this erasure's mark under the lock the record is held by now (`lock_of()` of the
	 * record as given), taken without waiting, the record read again past this request's copies under it: the work is
	 * done only while the record is held by that same lock and carries this erasure's mark, and the lock is kept until
	 * the work is done. A lock somebody else holds, or a record held by another lock by the time
	 * it is taken, touches nothing and is said, for the next erasure: that request may be erasing the record. A record
	 * gone, or one that no longer carries this mark (another erasure's, or nobody's), touches nothing and says nothing.
	 *
	 * @param array    $record The record, as its store's `get()` read it.
	 * @param bool     $mentor Whether it is a mentor record.
	 * @param string   $mark   This erasure's mark.
	 * @param array    $run    The call's answer so far.
	 * @param callable $work   Called with the record as read under the lock; answers whether it did all it had to.
	 * @return bool|null What the work answered; false, said, when the lock was not to be had; null for a record gone
	 *                   or one another erasure's mark, or none, is on.
	 */
	private static function with_mark( array $record, $mentor, $mark, array &$run, callable $work ) {
		$post_id = (int) $record['post_id'];
		$lock    = self::lock_of( $record, $mentor );
		$token   = WPCPM_Lock::take( $lock, WPCPM_Enrollments::LOCK_TTL );

		if ( '' === $token ) {
			self::note_retained( $run, self::changing(), true );

			return false;
		}

		try {
			self::forget_copies( $post_id );

			$now = $mentor ? WPCPM_Mentor_Records::get( $post_id ) : WPCPM_Enrollments::get( $post_id );

			if ( null === $now || self::mark_on( $post_id ) !== $mark ) {
				return null;
			}

			// Held by another lock by now: an account linked or let go, or another address, since the record was read.
			if ( self::lock_of( $now, $mentor ) !== $lock ) {
				self::note_retained( $run, self::changing(), true );

				return false;
			}

			return (bool) $work( $now );
		} finally {
			WPCPM_Lock::release( $lock, $token );
		}
	}

	/**
	 * Whether an erasure of a record has begun: its post carries a mark, read past this request's copy of its meta.
	 * Such a record is that erasure's alone until it finishes: every writer of the stores but the erase refuses it
	 * (`WPCPM_Enrollments::erasing_refusal()`, `WPCPM_Mentor_Records::fill()` and its other writers), and so do the
	 * notes' writers, the import and the files' sync.
	 *
	 * @param int $post_id The record's post.
	 * @return bool
	 */
	public static function erasing( $post_id ): bool {
		return '' !== self::mark_on( (int) $post_id );
	}

	/**
	 * Whether a record carries one erasure's mark exactly, read past this request's copy of its meta: the stores'
	 * erase asks it under the record's lock, and erases only the record that carries the mark it is handed.
	 *
	 * @param int    $post_id The record's post.
	 * @param string $mark    The mark, `wp_hash()` of an address.
	 * @return bool
	 */
	public static function carries( $post_id, $mark ): bool {
		return is_string( $mark ) && '' !== $mark && self::mark_on( (int) $post_id ) === $mark;
	}

	/**
	 * What a record being erased by another erasure says: the refusal its writers give.
	 *
	 * @return string
	 */
	private static function erasing_words(): string {
		return __( 'This record is being erased. Run the erasure again in Tools > Erase Personal Data to finish it.', 'wpcredits-program-manager' );
	}

	/**
	 * The mark a record carries, read past this request's copy of its meta: '' for none.
	 *
	 * @param int $post_id The record's post.
	 * @return string
	 */
	private static function mark_on( $post_id ): string {
		wp_cache_delete( $post_id, 'post_meta' );

		$mark = get_post_meta( $post_id, self::META_ERASING, true );

		return is_string( $mark ) ? $mark : '';
	}

	/**
	 * The lock a record is held by now, as its store takes it: an enrollment's person's, by the account that holds it,
	 * else by its address (`WPCPM_Enrollments::lock_name()`), and a mentor record's own, by its key.
	 *
	 * @param array $record The record, as its store's `get()` reads it.
	 * @param bool  $mentor Whether it is a mentor record.
	 * @return string
	 */
	private static function lock_of( array $record, $mentor ): string {
		if ( $mentor ) {
			return WPCPM_Mentor_Records::LOCK_PREFIX . $record['key'];
		}

		return WPCPM_Enrollments::lock_name( $record['user_id'], is_string( $record['email'] ) ? $record['email'] : '' );
	}

	/**
	 * The fields a record's store's erase writes: the ones `ERASED_ENROLLMENT` or `ERASED_MENTOR` names, and an
	 * enrollment's tutor and graduation, whose address and sealed code its store takes off.
	 *
	 * @param bool $mentor Whether it is a mentor record.
	 * @return string[]
	 */
	private static function store_fields( $mentor ): array {
		$fields = array_keys( $mentor ? self::ERASED_MENTOR : self::ERASED_ENROLLMENT );

		if ( ! $mentor ) {
			$fields[] = 'tutor';
			$fields[] = 'graduation';
		}

		return $fields;
	}

	/**
	 * Which of the fields of a record its store's erase writes (`store_fields()`) read as their store's blank, each
	 * compared as the stores compare a value (`as_stored()`): one `ERASED_ENROLLMENT` or `ERASED_MENTOR` names as its
	 * value there, an enrollment's address trimmed and lowercased as its store reads one; an enrollment's tutor as its
	 * store's erase leaves one, its name kept and everything beside it blank, a list to an empty list and any other
	 * value to ''; and its graduation with no certificate code.
	 *
	 * @param array $record The record, as its store's `get()` reads it.
	 * @param bool  $mentor Whether it is a mentor record.
	 * @return bool[] Field => whether it reads as its store's blank, in the order of `store_fields()`.
	 */
	private static function blanks( array $record, $mentor ): array {
		$erased = $mentor ? self::ERASED_MENTOR : self::ERASED_ENROLLMENT;
		$blanks = array();

		foreach ( self::store_fields( $mentor ) as $field ) {
			$value = array_key_exists( $field, $record ) ? $record[ $field ] : null;

			if ( 'graduation' === $field ) {
				$blanks[ $field ] = ! ( is_array( $value ) && array_key_exists( 'code', $value ) );

				continue;
			}

			if ( 'tutor' === $field ) {
				$blank = is_array( $value ) ? $value : array();

				foreach ( $blank as $key => $part ) {
					if ( 'name' !== $key ) {
						$blank[ $key ] = is_array( $part ) ? array() : '';
					}
				}
			} else {
				$blank = $erased[ $field ];

				if ( ! $mentor && 'email' === $field && is_string( $value ) ) {
					$value = strtolower( trim( $value ) );
				}
			}

			$blanks[ $field ] = self::as_stored( $value ) === self::as_stored( $blank );
		}

		return $blanks;
	}

	/**
	 * The mark written on a record first, under the lock the record is held by, before anything of it is deleted, and
	 * read again. The record is read again under the lock first, past this request's copies, and the answer is that
	 * read. A record that carries this erasure's mark already is this erasure's, whatever it holds by now: the mark was
	 * written once the record was the person's, and no account given or let go, no new address and no correction since
	 * takes it from the erasure. A record that carries no mark is marked only while, read there, it is still the
	 * person's (`theirs()`). A record that carries another erasure's mark is that erasure's: nothing of it is written,
	 * and that is said with the refusal its writers give. A record held by another lock than the one taken by now, one
	 * that is no longer the person's, or a mark that does not read, is left as it is and said, for the next erasure; a
	 * record gone says nothing.
	 *
	 * @param array  $record The record, as its store's `get()` read it.
	 * @param bool   $mentor Whether it is a mentor record.
	 * @param string $lock   The lock held, as `lock_of()` named it from that read.
	 * @param array  $person The person.
	 * @param string $mark   The mark, `wp_hash()` of the address.
	 * @param array  $run    The call's answer so far.
	 * @return array|null The record as read under the lock, carrying the mark; null when it does not.
	 */
	private static function mark( array $record, $mentor, $lock, array $person, $mark, array &$run ): ?array {
		$post_id = (int) $record['post_id'];

		self::forget_copies( $post_id );

		$now = $mentor ? WPCPM_Mentor_Records::get( $post_id ) : WPCPM_Enrollments::get( $post_id );

		if ( null === $now ) {
			return null;
		}

		if ( self::lock_of( $now, $mentor ) !== $lock ) {
			self::note_retained( $run, self::changing(), true );

			return null;
		}

		$on = self::mark_on( $post_id );

		if ( $mark === $on ) {
			return $now;
		}

		// Another erasure's record: that erasure finishes it, so the steps after the records do not wait for it.
		if ( '' !== $on ) {
			self::note_retained( $run, self::erasing_words() );

			return null;
		}

		if ( ! self::theirs( $now, $person['email'], $person['user_id'] ) ) {
			self::note_retained( $run, self::changing(), true );

			return null;
		}

		update_post_meta( $post_id, self::META_ERASING, $mark );

		if ( self::mark_on( $post_id ) !== $mark ) {
			self::note_retained( $run, self::changing(), true );

			return null;
		}

		return $now;
	}

	/**
	 * A record its store erased read back under the lock it is held by now (`with_mark()`), and its mark taken off
	 * (`unmark_locked()`) only once it reads erased whole (`erased_whole()`). Anything else keeps the mark and is said,
	 * and the next erasure of the address takes the record up again by it. A record gone, or one that no longer
	 * carries this mark (another request of the same erasure finished it), says nothing.
	 *
	 * @param int    $post_id The record's post.
	 * @param bool   $mentor  Whether it is a mentor record.
	 * @param string $mark    The mark, `wp_hash()` of the address.
	 * @param array  $run     The call's answer so far.
	 */
	private static function finish( $post_id, $mentor, $mark, array &$run ): void {
		self::forget_copies( $post_id );

		$record = $mentor ? WPCPM_Mentor_Records::get( $post_id ) : WPCPM_Enrollments::get( $post_id );

		if ( null === $record ) {
			return;
		}

		self::with_mark(
			$record,
			$mentor,
			$mark,
			$run,
			static function ( array $now ) use ( $mentor, $mark, &$run ) {
				if ( ! self::kept_notes(
					array(
						'enrollments' => $mentor ? array() : array( $now ),
						'mentors'     => $mentor ? array( $now ) : array(),
					),
					$run
				)
					|| ! self::erased_whole( $now, $mentor ) ) {
					self::note_retained( $run, self::changing(), true );

					return false;
				}

				return self::unmark_locked( (int) $now['post_id'], $mark, $run );
			}
		);
	}

	/**
	 * Whether a record reads erased whole, as read under its lock: every field its store's erase writes blank
	 * (`is_erased()`), no note of it kept at any status (`WPCPM_Person_Notes::held_for()`), no row of its history
	 * holding a reason or a note (`history_blank()`), and for an enrollment no entry of it in the fill's registry, so
	 * no stored file of it, and no mentor's note, call or session attendance keyed to it (`mentoring_gone()`), and for
	 * a mentor record no copy a fill cut short kept (`WPCPM_Mentor_Records::META_BEFORE`). One written for the key
	 * after the erasure took them out keeps the mark on, and the next erasure takes it out.
	 *
	 * @param array $record The record, as its store's `get()` read it under the lock.
	 * @param bool  $mentor Whether it is a mentor record.
	 * @return bool
	 */
	private static function erased_whole( array $record, $mentor ): bool {
		if ( ! self::is_erased( $record, $mentor ) || WPCPM_Person_Notes::held_for( $record['key'] ) ) {
			return false;
		}

		if ( $mentor ) {
			return array() === get_post_meta( (int) $record['post_id'], WPCPM_Mentor_Records::META_BEFORE, false )
				&& self::history_blank( WPCPM_Institution_Audit::entries_for_mentor_rec( $record['key'], 0, true ) );
		}

		return ! self::holds_entry( self::registry(), $record )
			&& self::mentoring_gone( $record['key'] )
			&& self::history_blank( WPCPM_Institution_Audit::entries_for_enrollment( $record['key'], 0, true ) );
	}

	/**
	 * The mark deleted from a record and read again: one still there is said, and the next erasure of the address
	 * takes the record up again by it. Called under the lock the record is held by now, once it was read there
	 * carrying this mark and erased whole (`finish()`).
	 *
	 * @param int    $post_id The record's post.
	 * @param string $mark    The mark, `wp_hash()` of the address.
	 * @param array  $run     The call's answer so far.
	 * @return bool Whether the mark is gone.
	 */
	private static function unmark_locked( $post_id, $mark, array &$run ): bool {
		$deleted = delete_post_meta( $post_id, self::META_ERASING, $mark );

		if ( self::mark_on( $post_id ) === $mark ) {
			self::note_retained( $run, self::changing(), true );

			return false;
		}

		if ( $deleted ) {
			$run['removed'] = true;
		}

		return true;
	}

	/**
	 * One enrollment erased: marked first (`mark()`), under the lock its person is held by, taken without waiting;
	 * then its files, its registry entries, its notes, its history's reasons and notes, a mentor's notes and calls
	 * about it, the row owing its mentor a telling and the registrations that name it from another address. Once
	 * nothing of those was left the lock is let go, and its store erases it under the mark
	 * (`WPCPM_Enrollments::erase()`), taking the lock again; then an entry of its own the registry kept for a file
	 * another owner keeps goes, and the record is read back (`finish()`).
	 *
	 * @param array  $record An enrollment of the person, or one that carries the mark, as `WPCPM_Enrollments::get()`
	 *                       reads it.
	 * @param array  $person The person.
	 * @param int[]  $own    The post IDs of the person's enrollments and of those that carry the mark, none that
	 *                       carries another erasure's mark (`own_of()`).
	 * @param string $mark   The address's mark (`mark()`).
	 * @param int    $actor  Who erases.
	 * @param array  $run    The call's answer so far.
	 */
	private static function erase_enrollment( array $record, array $person, array $own, $mark, $actor, array &$run ): void {
		// Taken without waiting and let go before the store's own erase, which takes it again: a writer that comes in
		// between finds the mark and is refused, and a person being changed at this moment is left for the next erasure.
		$name  = self::lock_of( $record, false );
		$token = WPCPM_Lock::take( $name, WPCPM_Enrollments::LOCK_TTL );

		if ( '' === $token ) {
			self::note_retained( $run, self::changing(), true );

			return;
		}

		try {
			// Marked before any file is touched: the files' sync lists and fetches nothing of a record that carries a mark.
			$now = self::mark( $record, false, $name, $person, $mark, $run );

			if ( null === $now ) {
				return;
			}

			$left = ! self::delete_registered( $now, $person, $own, $run );
			$left = ! self::delete_notes( $now['key'], $run ) || $left;
			$left = ! self::kept_notes(
				array(
					'enrollments' => array( $now ),
					'mentors'     => array(),
				),
				$run
			) || $left;

			// A mentor's notes and calls about it: one refused leaves the enrollment whole for the next erasure.
			if ( ! self::erase_mentoring( array( (string) $now['key'] ), (int) $now['user_id'], false, $run ) ) {
				return;
			}

			$left = ! self::blank_rows( WPCPM_Institution_Audit::entries_for_enrollment( $now['key'], 0, true ), $run ) || $left;

			// Nobody is told about a student who asked to be erased: the row that would tell their mentor goes.
			$owed = WPCPM_Mentor_Assigned::OWED_PREFIX . $now['key'];

			if ( self::option_held( $owed ) ) {
				delete_option( $owed );

				if ( self::option_held( $owed ) ) {
					self::note_retained( $run, self::changing(), true );
					$left = true;
				} else {
					$run['removed'] = true;
				}
			}

			$left = ! self::erase_linked_registrations( (string) $now['key'], $run ) || $left;

			if ( $left ) {
				return;
			}
		} finally {
			WPCPM_Lock::release( $name, $token );
		}

		if ( ! self::tally( WPCPM_Enrollments::erase( $record['post_id'], $actor, $mark ), 'wpcpm_enr_unknown', $run ) ) {
			return;
		}

		// Erased whole now: an entry of its own that stayed because its file is kept for another owner goes too.
		self::forget_copies( (int) $record['post_id'] );

		$erased = WPCPM_Enrollments::get( $record['post_id'] );

		if ( is_array( $erased ) && self::is_erased( $erased ) && self::holds_entry( self::registry(), $erased ) ) {
			self::delete_registered( $erased, $person, $own, $run );
		}

		self::finish( (int) $record['post_id'], false, $mark, $run );
	}

	/**
	 * The mentor record erased: marked first (`mark()`), under the mentor's lock, taken without waiting; then its
	 * notes, its history's notes, the older rows of other enrollments whose data names it as their mentor, said again
	 * by keys alone, the rows owing it a telling and the application it names. Once nothing of those was left the lock
	 * is let go, and its store erases it under the mark (`WPCPM_Mentor_Records::erase()`), taking the lock again, the
	 * copy a fill cut short kept among what it deletes; then the record is read back (`finish()`). An application left
	 * (its lock held, a delete refused) leaves the record whole, with its address, so the next erasure finds both.
	 *
	 * @param array  $record The person's mentor record, or one that carries the mark, as `WPCPM_Mentor_Records::get()`
	 *                       reads it.
	 * @param array  $person The person.
	 * @param string $mark   The address's mark (`mark()`).
	 * @param int    $actor  Who erases.
	 * @param array  $run    The call's answer so far.
	 */
	private static function erase_mentor( array $record, array $person, $mark, $actor, array &$run ): void {
		// Taken without waiting and let go before the store's own erase, which takes it again: a writer that comes in
		// between finds the mark and is refused, and a record being changed at this moment is left for the next erasure.
		$name  = self::lock_of( $record, true );
		$token = WPCPM_Lock::take( $name, WPCPM_Enrollments::LOCK_TTL );

		if ( '' === $token ) {
			self::note_retained( $run, self::changing(), true );

			return;
		}

		try {
			// Marked before anything is deleted: a record that carries a mark takes no note, from the card or the import.
			// The record is read again under the lock: the application it names is the one it names now.
			$now = self::mark( $record, true, $name, $person, $mark, $run );

			if ( null === $now ) {
				return;
			}

			$left = ! self::delete_notes( $now['key'], $run );
			$left = ! self::kept_notes(
				array(
					'enrollments' => array(),
					'mentors'     => array( $now ),
				),
				$run
			) || $left;
			$left = ! self::blank_rows( WPCPM_Institution_Audit::entries_for_mentor_rec( $now['key'], 0, true ), $run ) || $left;
			$left = ! self::unname_mentor( (string) $now['key'], $run ) || $left;

			// An erased mentor is told about nobody: the rows that would tell them go.
			$owed = WPCPM_Mentor_Assigned::forget_mentor( $now['key'] );

			if ( $owed['deleted'] > 0 ) {
				$run['removed'] = true;
			}

			if ( $owed['left'] > 0 ) {
				self::note_retained( $run, self::changing(), true );
				$left = true;
			}

			// The application the record names is found by the record alone: the record keeps its address until it is gone.
			$left = ! self::erase_named_applications( $now, $run ) || $left;

			if ( $left ) {
				return;
			}
		} finally {
			WPCPM_Lock::release( $name, $token );
		}

		if ( ! self::tally( WPCPM_Mentor_Records::erase( $record['post_id'], $actor, $mark ), 'wpcpm_mrec_unknown', $run ) ) {
			return;
		}

		self::finish( (int) $record['post_id'], true, $mark, $run );
	}

	/**
	 * A record's notes deleted for good (`WPCPM_Person_Notes::delete_for()`): a note it could not delete, or one still
	 * there when read again, is said, and the record waits for the next erasure.
	 *
	 * @param string $key The record's key.
	 * @param array  $run The call's answer so far.
	 * @return bool False when a note was left.
	 */
	private static function delete_notes( $key, array &$run ): bool {
		$notes = WPCPM_Person_Notes::delete_for( $key );

		if ( $notes['deleted'] > 0 ) {
			$run['removed'] = true;
		}

		if ( $notes['left'] > 0 ) {
			self::note_retained( $run, self::changing(), true );

			return false;
		}

		return true;
	}

	/**
	 * A mentor's notes and calls about enrollments, or the calls of an account, erased.
	 *
	 * Every booking lock the calls need (`WPCPM_Mentor_Calls::lock_for()`) is taken first, without waiting: one refused
	 * leaves every note and call as it is. Under the locks the calls are read again past this request's copy. A note
	 * about the person alone is deleted for good; a note about others too keeps them, its words as the mentor wrote
	 * them, and loses the person's key alone. A call is deleted for good; a session keeps its other attendees and loses
	 * this one. Each delete is read again: one WordPress refused is said, and waits for the next erasure.
	 *
	 * @param string[] $keys       The enrollment keys whose notes and calls go; none for an account's calls alone.
	 * @param int      $user_id    The account of the enrollment, or the account whose calls go; 0 for none.
	 * @param bool     $by_account Whether the calls are found by the account, not by the keys.
	 * @param array    $run        The call's answer so far.
	 * @return bool False when something was left.
	 */
	private static function erase_mentoring( array $keys, $user_id, $by_account, array &$run ): bool {
		$user_id = (int) $user_id;
		$locked  = array();
		$whole   = true;

		// Without the notes and the calls there is no telling whether any is left: the enrollment waits.
		if ( ! self::mentoring_loaded() ) {
			self::note_retained( $run, self::changing(), true );

			return false;
		}

		try {
			$calls = self::locked_calls( $keys, $by_account ? $user_id : 0, $locked, $run );

			if ( null === $calls ) {
				return false;
			}

			foreach ( self::notes_of( $keys ) as $note ) {
				$whole = self::erase_note( $note, $keys, $run ) && $whole;
			}

			foreach ( $calls as $call ) {
				$whole = self::erase_call( $call, $keys, $user_id, $by_account, $run ) && $whole;
			}
		} finally {
			foreach ( array_keys( $locked ) as $mentor ) {
				WPCPM_Mentor_Calls::unlock_for( $mentor );
			}
		}

		return $whole;
	}

	/**
	 * The calls to erase, with their mentors' booking locks taken. A call another request booked meanwhile is found by
	 * reading again under the locks, and its mentor's lock taken in turn.
	 *
	 * @param string[] $keys    The enrollment keys.
	 * @param int      $user_id The account whose calls go, 0 for none.
	 * @param array    $locked  The mentors whose lock is held, written here.
	 * @param array    $run     The call's answer so far.
	 * @return WP_Post[]|null Null when a lock was refused, said once.
	 */
	private static function locked_calls( array $keys, $user_id, array &$locked, array &$run ) {
		for ( $pass = 0; $pass < 3; ++$pass ) {
			$calls = self::calls_of( $keys, $user_id );
			$need  = array();

			foreach ( $calls as $call ) {
				$mentor = (int) get_post_meta( $call->ID, WPCPM_Mentor_Calls::META_MENTOR, true );

				if ( ! isset( $locked[ $mentor ] ) ) {
					$need[ $mentor ] = true;
				}
			}

			if ( array() === $need ) {
				return $calls;
			}

			foreach ( array_keys( $need ) as $mentor ) {
				if ( ! WPCPM_Mentor_Calls::lock_for( $mentor ) ) {
					self::note_retained( $run, self::changing(), true );

					return null;
				}

				$locked[ $mentor ] = true;
			}

			// What was read before the lock is not what the lock guards.
			foreach ( $calls as $call ) {
				WPCPM_Mentor_Calls::forget_cached( $call->ID );
			}
		}

		self::note_retained( $run, self::changing(), true );

		return null;
	}

	/**
	 * One mentor's note about the person erased: deleted for good when it is about nobody else, else the person's key
	 * taken off it and the rest left as the mentor wrote it.
	 *
	 * @param WP_Post  $note The note.
	 * @param string[] $keys The enrollment keys being erased.
	 * @param array    $run  The call's answer so far.
	 * @return bool False when something was left.
	 */
	private static function erase_note( WP_Post $note, array $keys, array &$run ): bool {
		$others = array_diff( self::meta_rows( $note->ID, WPCPM_Mentor_Notes::META_STUDENT ), $keys );

		if ( array() === $others ) {
			return self::delete_post( $note->ID, $run );
		}

		foreach ( (array) get_post_meta( $note->ID, WPCPM_Mentor_Notes::META_STUDENT, false ) as $row ) {
			if ( is_scalar( $row ) && in_array( trim( (string) $row ), $keys, true ) ) {
				delete_post_meta( $note->ID, WPCPM_Mentor_Notes::META_STUDENT, $row );
			}
		}

		if ( array() !== array_intersect( self::meta_rows( $note->ID, WPCPM_Mentor_Notes::META_STUDENT ), $keys ) ) {
			self::note_retained( $run, self::changing(), true );

			return false;
		}

		$run['removed'] = true;

		return true;
	}

	/**
	 * One call or session of the person erased, under its mentor's booking lock: a call is deleted for good; a
	 * session loses this attendee and keeps the others. A call that is no longer the person's under the lock is left
	 * alone.
	 *
	 * @param WP_Post  $call       The call.
	 * @param string[] $keys       The enrollment keys being erased.
	 * @param int      $user_id    The account, 0 for none.
	 * @param bool     $by_account Whether the call was found by the account.
	 * @param array    $run        The call's answer so far.
	 * @return bool False when something was left.
	 */
	private static function erase_call( WP_Post $call, array $keys, $user_id, $by_account, array &$run ): bool {
		WPCPM_Mentor_Calls::forget_cached( $call->ID );

		$call = get_post( $call->ID );

		if ( ! $call instanceof WP_Post || ! in_array( $call->post_status, self::CALL_STATUSES, true ) ) {
			return true;
		}

		$theirs = array_intersect( WPCPM_Mentor_Calls::attendee_records( $call->ID ), $keys );

		if ( array() === $theirs && ! ( $by_account && in_array( $user_id, WPCPM_Mentor_Calls::attendees( $call->ID ), true ) ) ) {
			return true;
		}

		if ( WPCPM_Mentor_Calls::capacity( $call->ID ) <= 1 ) {
			return self::delete_post( $call->ID, $run );
		}

		WPCPM_Mentor_Calls::remove_attendee( $call->ID, $user_id, $by_account ? '' : (string) reset( $theirs ) );
		WPCPM_Mentor_Calls::forget_cached( $call->ID );

		if ( array() !== array_intersect( WPCPM_Mentor_Calls::attendee_records( $call->ID ), $keys ) || ( $user_id > 0 && in_array( $user_id, WPCPM_Mentor_Calls::attendees( $call->ID ), true ) && ( $by_account || array() !== $theirs ) ) ) {
			self::note_retained( $run, self::changing(), true );

			return false;
		}

		$run['removed'] = true;

		return true;
	}

	/**
	 * A record stored at the person's address that another account holds, which this erasure did not mark: the address
	 * taken off by the record's own store, which writes its history row, and nothing else of it touched. Each store
	 * takes the address off only while, under its lock, the record still holds the address asked for: a mentor
	 * record's store answers that nothing changed for one holding another address by then, and an enrollment's, asked
	 * with the address it is expected to hold (`WPCPM_Enrollments::patch()`'s `$expect`), refuses, and that is said, for
	 * the next erasure. A record another erasure is erasing is that erasure's: its store refuses it, and that is said
	 * with the store's refusal. A removed record takes no write, so its address stays, and that is said.
	 *
	 * @param array $record The record, as its store's `get()` reads it.
	 * @param bool  $mentor Whether it is a mentor record.
	 * @param array $person The person.
	 * @param int   $actor  Who erases.
	 * @param array $run    The call's answer so far.
	 */
	private static function take_address_off( array $record, $mentor, array $person, $actor, array &$run ): void {
		$removed = __( 'The address is also stored on a removed record that another account holds, and was left there.', 'wpcredits-program-manager' );

		if ( ! empty( $record['removed'] ) ) {
			self::note_retained( $run, $removed );

			return;
		}

		$ground = $actor > 0 ? WPCPM_Institution_Audit::GROUND_MANAGER : WPCPM_Institution_Audit::GROUND_SYSTEM;

		self::forget_copies( (int) $record['post_id'] );

		$now = $mentor ? null : WPCPM_Enrollments::get( $record['post_id'] );

		// An enrollment that no longer holds the address (it was corrected) takes no write.
		if ( is_array( $now ) && self::address( $now['email'] ) !== $person['email'] ) {
			$done = array();
		} else {
			$done = $mentor ? WPCPM_Mentor_Records::blank_address( $record['post_id'], $person['email'], $actor, $ground ) : WPCPM_Enrollments::patch( $record['post_id'], array( 'email' => '' ), $actor, $ground, array( 'email' => $person['email'] ) );
		}

		if ( is_wp_error( $done ) ) {
			if ( in_array( $done->get_error_code(), array( 'wpcpm_enr_removed', 'wpcpm_mrec_unknown' ), true ) ) {
				self::note_retained( $run, $removed );
			} elseif ( in_array( $done->get_error_code(), array( 'wpcpm_enr_erasing', 'wpcpm_mrec_erased' ), true ) ) {
				self::note_retained( $run, self::erasing_words() );
			} else {
				self::note_retained( $run, self::changing(), true );
			}

			return;
		}

		if ( array() !== $done ) {
			$run['removed'] = true;
		}
	}

	/**
	 * What the person's account keeps of them: what they typed and did not save (`WPCPM_Flash::META`), the Feedback
	 * form 3 sent and its move to Pending graduation still owed (`WPCPM_Student_Graduation::META_SENT`, `::META_OWED`),
	 * the invitation still owed (`WPCPM_People_Accounts::META_INVITE_OWED`), what they agreed to in the third feedback
	 * form, with its wording and their quote (`WPCPM_Student_Feedback::META_REPORT_PERMISSIONS`), and their pictures:
	 * each one their map names (`WPCPM_Student_Report_Form::META_IMAGES`), then the map. An account that holds one of
	 * the person's enrollments also loses every attachment it is the author of at status `private`, as the Student
	 * Report Card stores its pictures; an attachment at `inherit`, as the Media Library stores one (a sponsor's logo, a
	 * sponsor post's images), stays unless the person's records or their map name it. Each key is read again after its
	 * delete, past this request's copy: one still there is said, and waits for the next erasure. The account, its
	 * login, its address and its name are WordPress's and stay.
	 *
	 * @param array $person The person.
	 * @param int[] $own    The post IDs of the person's enrollments.
	 * @param array $run    The call's answer so far.
	 */
	private static function account( array $person, array $own, array &$run ): void {
		$user_id = $person['user_id'];

		if ( $user_id <= 0 ) {
			return;
		}

		// The calls the account is on that no enrollment of the person reached: one booked under a key they no longer hold.
		self::erase_mentoring( array(), $user_id, true, $run );

		foreach ( array( WPCPM_Flash::META, WPCPM_Student_Graduation::META_SENT, WPCPM_Student_Graduation::META_OWED, WPCPM_People_Accounts::META_INVITE_OWED, WPCPM_Student_Feedback::META_REPORT_PERMISSIONS ) as $key ) {
			self::delete_user_key( $user_id, $key, $run );
		}

		$map    = get_user_meta( $user_id, WPCPM_Student_Report_Form::META_IMAGES, true );
		$mapped = array();

		foreach ( is_array( $map ) ? $map : array() as $attachment ) {
			$mapped += self::target_of( array( 'attachment' => $attachment ) );
		}

		$targets = $mapped;
		$student = false;

		foreach ( $person['enrollments'] as $record ) {
			$student = $student || (int) $record['user_id'] === $user_id;
		}

		if ( $student ) {
			$authored = get_posts(
				array(
					'post_type'        => 'attachment',
					'post_status'      => 'private',
					'author'           => $user_id,
					'fields'           => 'ids',
					'numberposts'      => -1,
					'orderby'          => 'ID',
					'order'            => 'ASC',
					'suppress_filters' => true,
				)
			);

			foreach ( (array) $authored as $attachment ) {
				$targets += self::target_of( array( 'attachment' => $attachment ) );
			}
		}

		self::delete_files( $targets, array( 0, $user_id ), $own, $run );

		// The map goes once none of its pictures failed to: one that failed keeps it, so the next erasure finds it.
		foreach ( array_keys( $mapped ) as $target ) {
			if ( 'failed' === $run['files'][ $target ] ) {
				return;
			}
		}

		self::delete_user_key( $user_id, WPCPM_Student_Report_Form::META_IMAGES, $run );
	}

	/**
	 * One meta key of an account deleted, and read again past this request's copy: one still there is said, and
	 * waits for the next erasure.
	 *
	 * @param int    $user_id The account.
	 * @param string $key     The meta key.
	 * @param array  $run     The call's answer so far.
	 */
	private static function delete_user_key( $user_id, $key, array &$run ): void {
		if ( ! metadata_exists( 'user', $user_id, $key ) ) {
			return;
		}

		delete_user_meta( $user_id, $key );

		if ( self::user_meta_held( $user_id, $key ) ) {
			self::note_retained( $run, self::changing(), true );
		} else {
			$run['removed'] = true;
		}
	}

	/**
	 * The registrations sent from the address, whatever became of each, deleted for good with their answers, their
	 * consent evidence, their signals and their queue's stamps, under the address's lock, so the hourly run and a
	 * new registration cannot work on one meanwhile, and so no waiting registration makes the person again. A lock
	 * held leaves them for the next erasure. Each form's Restore lock also keeps a Restore from writing after deletion.
	 *
	 * @param array $person The person.
	 * @param array $run    The call's answer so far.
	 */
	private static function erase_registrations( array $person, array &$run ): void {
		if ( array() === $person['registrations'] ) {
			return;
		}

		$lock  = WPCPM_Student_Registration::lock_name( $person['email'] );
		$token = WPCPM_Lock::take( $lock, WPCPM_Student_Registration::LOCK_TTL );

		if ( '' === $token ) {
			self::note_retained( $run, self::changing(), true );

			return;
		}

		try {
			// Read again under the lock: one sent meanwhile goes too.
			foreach ( self::registrations( $person['email'] ) as $post ) {
				$id           = (int) $post->ID;
				$restore_lock = WPCPM_Student_Registration::restore_lock_name( $id );
				$restore_held = WPCPM_Lock::take( $restore_lock, WPCPM_Student_Registration::LOCK_TTL );

				if ( '' === $restore_held ) {
					self::note_retained( $run, self::changing(), true );
					$run['restore_busy'] = true;

					continue;
				}

				try {
					self::delete_post( $id, $run );
				} finally {
					WPCPM_Lock::release( $restore_lock, $restore_held );
				}
			}
		} finally {
			WPCPM_Lock::release( $lock, $token );
		}
	}

	/**
	 * The registrations sent from another address that name one of the person's enrollments in what became of them
	 * (`enrollment`, the one written, or `enrollment_try`, the one tried), deleted for good, each under the lock of
	 * its own address, built from the hash it stores, and read again under it. One query, by the key as the database
	 * keeps it in a list; each found is kept only when it names the key exactly. A lock held, or an address changed
	 * between the query and the lock, leaves them, and the enrollment, for the next erasure.
	 *
	 * @param string $key An enrollment's key.
	 * @param array  $run The call's answer so far.
	 * @return bool False when one was left.
	 */
	private static function erase_linked_registrations( $key, array &$run ): bool {
		$ids = get_posts(
			array(
				'post_type'        => WPCPM_Student_Registration::POST_TYPE,
				'post_status'      => 'private',
				'fields'           => 'ids',
				'numberposts'      => -1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
				'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- once an enrollment, by its key in what became of a registration.
					array(
						'key'     => WPCPM_Student_Registration::META_OUTCOME,
						'value'   => '"' . $key . '"',
						'compare' => 'LIKE',
					),
				),
			)
		);

		$ids        = array_map( 'intval', (array) $ids );
		$by_address = array();

		if ( array() !== $ids ) {
			_prime_post_caches( $ids, false, true );
		}

		foreach ( $ids as $id ) {
			$post = WPCPM_Student_Registration::registration( $id );

			if ( null !== $post && self::names_enrollment( $post, $key ) ) {
				$by_address[ WPCPM_Student_Registration::email_of( $post ) ][] = $id;
			}
		}

		$ok = true;

		foreach ( $by_address as $hash => $found ) {
			$lock  = WPCPM_Student_Registration::LOCK_PREFIX . substr( (string) $hash, 0, 32 );
			$token = WPCPM_Lock::take( $lock, WPCPM_Student_Registration::LOCK_TTL );

			if ( '' === $token ) {
				self::note_retained( $run, self::changing(), true );
				$ok = false;

				continue;
			}

			try {
				foreach ( $found as $id ) {
					// Read again under the lock: the hourly run may have worked on it meanwhile, and one whose address
					// changed meanwhile is under another address's lock, not this one, so it is left for the next erasure.
					WPCPM_Student_Registration::forget_cached( $id );
					$post = WPCPM_Student_Registration::registration( $id );

					if ( null === $post || ! self::names_enrollment( $post, $key ) ) {
						continue;
					}

					if ( WPCPM_Student_Registration::email_of( $post ) !== (string) $hash ) {
						self::note_retained( $run, self::changing(), true );
						$ok = false;

						continue;
					}

					$ok = self::delete_post( $id, $run ) && $ok;
				}
			} finally {
				WPCPM_Lock::release( $lock, $token );
			}
		}

		return $ok;
	}

	/**
	 * Whether a registration names an enrollment, exactly, as the one written or the one tried.
	 *
	 * @param WP_Post $post A registration.
	 * @param string  $key  An enrollment's key.
	 * @return bool
	 */
	private static function names_enrollment( WP_Post $post, $key ): bool {
		$outcome = WPCPM_Student_Registration::outcome_of( $post );

		foreach ( array( 'enrollment', 'enrollment_try' ) as $side ) {
			if ( isset( $outcome[ $side ] ) && is_scalar( $outcome[ $side ] ) && trim( (string) $outcome[ $side ] ) === $key ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * A post deleted for good, with its meta, and read again: one still there is said, and waits for the next erasure.
	 *
	 * @param int   $id  The post.
	 * @param array $run The call's answer so far.
	 * @return bool False when it was left.
	 */
	private static function delete_post( $id, array &$run ): bool {
		if ( wp_delete_post( $id, true ) && ! get_post( $id ) ) {
			$run['removed'] = true;

			return true;
		}

		self::note_retained( $run, self::changing(), true );

		return false;
	}

	/**
	 * The posts a request killed half way left of the person, enrollments and mentor records alike: a post of either
	 * store with no key, stored at the address exactly or by the account. No reader answers one, and it can hold a
	 * name and an address. Each is deleted for good, with its meta, unless a lock it could be written under is held
	 * at this moment: then they wait for the next erasure.
	 *
	 * @param array $person The person.
	 * @param array $run    The call's answer so far.
	 */
	private static function erase_half_written( array $person, array &$run ): void {
		$stores = array(
			array( WPCPM_Enrollments::POST_TYPE, WPCPM_Enrollments::META_EMAIL, WPCPM_Enrollments::META_KEY, WPCPM_Enrollments::ALL_STATUSES ),
			array( WPCPM_Mentor_Records::POST_TYPE, WPCPM_Mentor_Records::META_EMAIL, WPCPM_Mentor_Records::META_KEY, WPCPM_Mentor_Records::ALL_STATUSES ),
		);
		$found  = array();
		$locks  = array( WPCPM_Enrollments::lock_name( 0, $person['email'] ) );

		if ( $person['user_id'] > 0 ) {
			$locks[] = WPCPM_Enrollments::lock_name( $person['user_id'] );
		}

		foreach ( $stores as $store ) {
			$lookups = array(
				array(
					'meta_key'   => $store[1],
					'meta_value' => $person['email'],
				),
			);

			if ( $person['user_id'] > 0 ) {
				$lookups[] = array( 'author' => $person['user_id'] );
			}

			foreach ( $lookups as $lookup ) {
				$ids = get_posts(
					array_merge(
						array(
							'post_type'        => $store[0],
							'post_status'      => $store[3],
							'fields'           => 'ids',
							'numberposts'      => -1,
							'orderby'          => 'ID',
							'order'            => 'ASC',
							'suppress_filters' => true,
						),
						$lookup
					)
				);

				foreach ( (array) $ids as $id ) {
					$id   = (int) $id;
					$post = get_post( $id );

					// A whole record is erased by its store, never deleted here.
					if ( ! $post || '' !== (string) get_post_meta( $id, $store[2], true ) ) {
						continue;
					}

					// Found by the address as the database compares it: only the address held exactly counts.
					if ( isset( $lookup['author'] ) ? (int) $post->post_author === $person['user_id'] : get_post_meta( $id, $store[1], true ) === $person['email'] ) {
						$found[ $id ] = $id;

						if ( WPCPM_Mentor_Records::POST_TYPE === $store[0] ) {
							$locks[] = WPCPM_Mentor_Records::LOCK_PREFIX . $post->post_title;
						}
					}
				}
			}
		}

		if ( array() === $found ) {
			return;
		}

		foreach ( array_unique( $locks ) as $lock ) {
			if ( self::locked( $lock ) ) {
				self::note_retained( $run, self::changing(), true );

				return;
			}
		}

		ksort( $found );

		foreach ( $found as $id ) {
			self::delete_post( $id, $run );
		}
	}

	/**
	 * An enrollment's stored files deleted, and the fill's registry entries of its report rows forgotten: the files its
	 * `files` names and those the registry stored for its rows (an Airtable copy taken off the enrollment stays in the
	 * registry), each once. A registry entry goes once its file is gone, or when it never stored one; an erased
	 * enrollment's own entry also goes when its file is kept for another owner (while that owner's own entry stays), so
	 * nothing is left to retry on every later erasure. An entry whose file failed to delete is kept.
	 *
	 * **Under the files lock** (`WPCPM_People_Files::with_lock()`), from the read of the registry through the files'
	 * deletion and the entries' forgetting (`forget_entries()`), so the sync, which writes the list under the same lock
	 * and reads it afresh, can neither add an entry meanwhile nor save an older copy over the forgetting. The lock is
	 * the innermost: it is taken here with whatever person's lock the caller holds, and nothing in it takes another.
	 * Held by another request after its wait, nothing of the record is touched and it is said, as a record being
	 * changed is: the next erasure takes it up whole.
	 *
	 * @param array $record An enrollment of the person.
	 * @param array $person The person.
	 * @param int[] $own    The post IDs of the person's enrollments.
	 * @param array $run    The call's answer so far.
	 * @return bool False when a file failed to go, or an entry was left.
	 */
	private static function delete_registered( array $record, array $person, array $own, array &$run ): bool {
		$done = WPCPM_People_Files::with_lock(
			static function () use ( $record, $person, $own, &$run ) {
				$registry = self::registry();
				$rows     = self::registry_rows( $record );
				$targets  = self::files_of( $record['files'] );
				$mine     = array();

				foreach ( $registry as $id => $entry ) {
					if ( self::entry_for( $entry, $rows ) ) {
						$mine[ $id ] = true;
						$targets    += self::target_of( isset( $entry['stored'] ) ? $entry['stored'] : null );
					}
				}

				$ok     = self::delete_files( $targets, array( 0, (int) $person['user_id'], (int) $record['user_id'] ), $own, $run );
				$erased = self::is_erased( $record );
				$forget = array();

				foreach ( $registry as $id => $entry ) {
					$file      = self::target_of( is_array( $entry ) && isset( $entry['stored'] ) ? $entry['stored'] : null );
					$own_entry = isset( $mine[ $id ] );
					$named     = $own_entry || array() !== array_intersect_key( $file, $targets );
					$states    = $own_entry && $erased ? array( 'deleted', 'gone', 'kept' ) : array( 'deleted', 'gone' );
					$gone      = true;

					foreach ( array_keys( $file ) as $target ) {
						$gone = $gone && isset( $run['files'][ $target ] ) && in_array( $run['files'][ $target ], $states, true );
					}

					if ( $named && $gone ) {
						$forget[] = (string) $id;
					}
				}

				return self::forget_entries( $forget, $run ) && $ok;
			}
		);

		if ( ! $done['held'] ) {
			self::note_retained( $run, self::changing(), true );

			return false;
		}

		return (bool) $done['value'];
	}

	/**
	 * Entries of the fill's registry forgotten, through the one writer of the list
	 * (`WPCPM_People_Files::forget_entries()`): read afresh under the files lock and only these IDs unset, so an entry a
	 * sync stored meanwhile stays; then read again. An entry still there is said, and its enrollment waits for the next
	 * erasure. Called inside `delete_registered()`, which holds the lock.
	 *
	 * @param array $ids The entries' IDs.
	 * @param array $run The call's answer so far.
	 * @return bool False when an entry was left.
	 */
	private static function forget_entries( array $ids, array &$run ): bool {
		$here = array_keys( array_intersect_key( self::registry(), array_flip( $ids ) ) );

		if ( array() === $here ) {
			return true;
		}

		if ( ! WPCPM_People_Files::forget_entries( $here ) ) {
			self::note_retained( $run, self::changing(), true );

			return false;
		}

		$run['removed'] = true;

		return true;
	}

	/**
	 * The fill's registry as the table holds it, past this request's copies.
	 *
	 * @return array Entry ID => entry.
	 */
	private static function registry(): array {
		$registry = self::fresh_option( WPCPM_People_Files::OPT, array() );

		return is_array( $registry ) ? $registry : array();
	}

	/**
	 * The rows the registry knows an enrollment's files by: its key, and its Students Reports row when it came from
	 * Airtable.
	 *
	 * @param array $record An enrollment.
	 * @return string[]
	 */
	private static function registry_rows( array $record ): array {
		$airtable = is_array( $record['airtable'] ) ? $record['airtable'] : array();
		$rows     = array( (string) $record['key'] );

		if ( isset( $airtable['reports'] ) && is_string( $airtable['reports'] ) && '' !== $airtable['reports'] ) {
			$rows[] = $airtable['reports'];
		}

		return $rows;
	}

	/**
	 * Whether a registry entry is of one of the rows.
	 *
	 * @param mixed    $entry A registry entry.
	 * @param string[] $rows  The rows.
	 * @return bool
	 */
	private static function entry_for( $entry, array $rows ): bool {
		return is_array( $entry ) && isset( $entry['row'] ) && is_scalar( $entry['row'] ) && in_array( (string) $entry['row'], $rows, true );
	}

	/**
	 * Whether the registry holds an entry of an enrollment: one whose row is its key or its Students Reports row,
	 * compared exactly.
	 *
	 * @param array $registry The registry, as `registry()` reads it.
	 * @param array $record   An enrollment.
	 * @return bool
	 */
	private static function holds_entry( array $registry, array $record ): bool {
		$rows = self::registry_rows( $record );

		foreach ( $registry as $entry ) {
			if ( self::entry_for( $entry, $rows ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Which of the Students Reports rows an enrollment holds that is erased whole or carries an erasure mark
	 * (`META_ERASING`), for the files' sync: it lists and fetches no file of such a row (`WPCPM_People_Files`). One
	 * query, of the enrollments whose key or Students Reports row is one of the rows and that are named "Erased" or
	 * carry a mark, each read again and kept only when it is erased whole (`is_erased()`) or carries a mark still, and
	 * the rows it holds (`registry_rows()`) compared exactly, letter case included, as `entry_for()` compares them. Nothing
	 * is read for no rows. A row of no enrollment, or of one neither erased nor marked, is not answered. The query is
	 * not answered from cached results, and every post and its meta found is dropped from this request's caches before
	 * it is read, so a request that read an enrollment before its erasure still sees the erasure.
	 *
	 * @param string[] $rows The rows: record IDs of Students Reports rows, or local keys.
	 * @return string[] The rows among them that such an enrollment holds, each once.
	 */
	public static function erased_rows( array $rows ): array {
		$rows = array_values(
			array_unique(
				array_filter(
					array_map( 'strval', $rows ),
					static function ( $row ) {
						return '' !== $row;
					}
				)
			)
		);

		if ( array() === $rows ) {
			return array();
		}

		$ids = array_map(
			'intval',
			(array) get_posts(
				array(
					'post_type'        => WPCPM_Enrollments::POST_TYPE,
					'post_status'      => WPCPM_Enrollments::ALL_STATUSES,
					'fields'           => 'ids',
					'numberposts'      => -1,
					'orderby'          => 'ID',
					'order'            => 'ASC',
					'suppress_filters' => true,
					'cache_results'    => false,
					'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- once a page of the files' sync, and once a file it fetched.
						'relation' => 'AND',
						array(
							'relation' => 'OR',
							array(
								'key'     => WPCPM_Enrollments::META_KEY,
								'value'   => $rows,
								'compare' => 'IN',
							),
							array(
								'key'     => WPCPM_Enrollments::META_AIRTABLE,
								'value'   => array_map(
									static function ( $row ) {
										return 'reports:' . $row;
									},
									$rows
								),
								'compare' => 'IN',
							),
						),
						array(
							'relation' => 'OR',
							array(
								'key'   => WPCPM_Enrollments::META_NAME,
								'value' => self::ERASED_ENROLLMENT['name'],
							),
							array(
								'key'     => self::META_ERASING,
								'compare' => 'EXISTS',
							),
						),
					),
				)
			)
		);

		// Each enrollment is read from the table: this request's copy of it, or of its meta, may be from before an erasure.
		foreach ( $ids as $id ) {
			self::forget_copies( $id );
		}

		if ( array() !== $ids ) {
			_prime_post_caches( $ids, false, true );
		}

		$held = array();

		foreach ( $ids as $id ) {
			$record = WPCPM_Enrollments::get( $id );

			// The database finds a name and a mark without regard to letter case: only an enrollment erased whole, or one
			// that carries a mark, counts, and a row only as written.
			if ( is_array( $record ) && ( self::is_erased( $record ) || '' !== self::mark_on( $id ) ) ) {
				$held = array_merge( $held, array_intersect( self::registry_rows( $record ), $rows ) );
			}
		}

		return array_values( array_unique( $held ) );
	}

	/**
	 * Stored files deleted, each once a call: an attachment by `wp_delete_attachment()`, for good, a private file by
	 * `WPCPM_Private_Files::forget()`. A file stays, and that is said, when an enrollment of somebody else names it too
	 * in its current files or the registry (one query of their enrollments, each read again and compared exactly) or when an
	 * account other than the ones given is the attachment's author. An attachment that is not there any more is gone.
	 *
	 * @param array $targets What to delete, as `target_of()` names them.
	 * @param int[] $authors The authors an attachment of the person may have: nobody, the account, the record's holder.
	 * @param int[] $own     The post IDs of the person's enrollments.
	 * @param array $run     The call's answer so far; `files` holds what became of each file.
	 * @return bool False when a file failed to go, or the files lock was lost to another request part way (said as a
	 *              record being changed, the files not reached left for the next erasure).
	 */
	private static function delete_files( array $targets, array $authors, array $own, array &$run ): bool {
		$todo = array_diff_key( $targets, $run['files'] );
		$lost = false;

		if ( array() !== $todo ) {
			$shared = self::named_elsewhere( $todo, $own );

			foreach ( $todo as $id => $target ) {
				// Under the files lock, a deletion that takes long may outlast the lease: it is moved on before each file,
				// and a lease another request took over ends the deletions here.
				if ( WPCPM_People_Files::holding() && ! WPCPM_People_Files::renew() ) {
					$lost = true;
					break;
				}

				$run['files'][ $id ] = isset( $shared[ $id ] ) ? 'kept' : self::delete_file( $target, $authors );
			}
		}

		$ok = true;

		foreach ( array_keys( $targets ) as $id ) {
			if ( ! isset( $run['files'][ $id ] ) ) {
				continue;
			}

			if ( 'kept' === $run['files'][ $id ] ) {
				self::note_retained( $run, __( 'A stored file that is also another person\'s was left as it is.', 'wpcredits-program-manager' ) );
			} elseif ( 'failed' === $run['files'][ $id ] ) {
				self::note_retained( $run, __( 'A stored file could not be deleted. Run the erasure again.', 'wpcredits-program-manager' ), true );
				$ok = false;
			} elseif ( 'deleted' === $run['files'][ $id ] ) {
				$run['removed'] = true;
			}
		}

		if ( $lost ) {
			self::note_retained( $run, self::changing(), true );

			return false;
		}

		return $ok;
	}

	/**
	 * One stored file deleted.
	 *
	 * @param array $target  `array( 'attachment', ID )` or `array( 'path', path )`.
	 * @param int[] $authors The authors the attachment may have.
	 * @return string `deleted`, `gone` (no such attachment), `kept` (another account's) or `failed`.
	 */
	private static function delete_file( array $target, array $authors ): string {
		if ( 'path' === $target[0] ) {
			return true === WPCPM_Private_Files::forget( $target[1] ) ? 'deleted' : 'failed';
		}

		$post = get_post( $target[1] );

		if ( ! $post || 'attachment' !== $post->post_type ) {
			return 'gone';
		}

		if ( ! in_array( (int) $post->post_author, $authors, true ) ) {
			return 'kept';
		}

		return wp_delete_attachment( $target[1], true ) ? 'deleted' : 'failed';
	}

	/**
	 * The files of a list that an enrollment of somebody else names too, in its current files or its registry rows.
	 * One query at both statuses finds the enrollments whose files hold any target as a serialized list, or whose
	 * key or Students Reports row the matching registry entries name. Each is read by its store and compared exactly.
	 * Registry entries of an enrollment erased whole establish no ownership, so stale entries can still be cleaned up.
	 *
	 * @param array $targets What to delete, as `target_of()` names them.
	 * @param int[] $own     The post IDs of the person's enrollments.
	 * @return array<string, true> The targets somebody else names.
	 */
	private static function named_elsewhere( array $targets, array $own ): array {
		if ( array() === $targets ) {
			return array();
		}

		$clauses = array( 'relation' => 'OR' );

		foreach ( $targets as $target ) {
			$id = (string) $target[1];

			// As a list is serialized: an attachment ID stored as a number or as text, a path as text.
			$needles = 'path' === $target[0] ? array( '"' . $id . '"' ) : array( '"attachment";i:' . $id . ';', '"attachment";s:' . strlen( $id ) . ':"' . $id . '";' );

			foreach ( $needles as $needle ) {
				$clauses[] = array(
					'key'     => WPCPM_Enrollments::META_FILES,
					'value'   => $needle,
					'compare' => 'LIKE',
				);
			}
		}

		$registered = array();

		foreach ( self::registry() as $entry ) {
			$file = self::target_of( is_array( $entry ) && isset( $entry['stored'] ) ? $entry['stored'] : null );
			$file = array_intersect_key( $targets, $file );

			if ( array() !== $file && is_array( $entry ) && isset( $entry['row'] ) && is_scalar( $entry['row'] ) && '' !== (string) $entry['row'] ) {
				$row = (string) $entry['row'];

				if ( ! isset( $registered[ $row ] ) ) {
					$registered[ $row ] = array();
				}

				$registered[ $row ] += $file;
			}
		}

		if ( array() !== $registered ) {
			$rows      = array_keys( $registered );
			$clauses[] = array(
				'key'     => WPCPM_Enrollments::META_KEY,
				'value'   => $rows,
				'compare' => 'IN',
			);
			$clauses[] = array(
				'key'     => WPCPM_Enrollments::META_AIRTABLE,
				'value'   => array_map(
					static function ( $row ) {
						return 'reports:' . $row;
					},
					$rows
				),
				'compare' => 'IN',
			);
		}

		$ids = get_posts(
			array(
				'post_type'        => WPCPM_Enrollments::POST_TYPE,
				'post_status'      => WPCPM_Enrollments::ALL_STATUSES,
				'fields'           => 'ids',
				'numberposts'      => -1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
				'meta_query'       => $clauses, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- once a call, only for a person whose records hold files.
			)
		);

		$other = array();

		foreach ( (array) $ids as $id ) {
			$id = (int) $id;

			if ( ! in_array( $id, $own, true ) ) {
				$other[] = $id;
			}
		}

		if ( array() !== $other ) {
			_prime_post_caches( $other, false, true );
		}

		$shared = array();

		foreach ( $other as $id ) {
			$record = WPCPM_Enrollments::get( $id );

			if ( null !== $record ) {
				$shared += array_fill_keys( array_keys( array_intersect_key( $targets, self::files_of( $record['files'] ) ) ), true );

				if ( ! self::is_erased( $record ) ) {
					foreach ( self::registry_rows( $record ) as $row ) {
						if ( isset( $registered[ $row ] ) ) {
							$shared += array_fill_keys( array_keys( $registered[ $row ] ), true );
						}
					}
				}
			}
		}

		return $shared;
	}

	/**
	 * The stored files an enrollment's `files` names, as `target_of()` names them, in their order.
	 *
	 * @param mixed $files Column => list of entries.
	 * @return array
	 */
	private static function files_of( $files ): array {
		$targets = array();

		foreach ( is_array( $files ) ? $files : array() as $entries ) {
			foreach ( is_array( $entries ) ? $entries : array() as $entry ) {
				$targets += self::target_of( $entry );
			}
		}

		return $targets;
	}

	/**
	 * A stored file as the eraser names it: `a:<ID>` for an attachment above 0, `p:<path>` for a private file, each
	 * with its kind and its ID or path.
	 *
	 * @param mixed $entry A stored entry: `attachment`, or `path`.
	 * @return array Name => `array( kind, ID or path )`; empty for no file.
	 */
	private static function target_of( $entry ): array {
		$targets = array();

		if ( ! is_array( $entry ) ) {
			return $targets;
		}

		if ( isset( $entry['attachment'] ) && is_numeric( $entry['attachment'] ) && (int) $entry['attachment'] > 0 ) {
			$targets[ 'a:' . (int) $entry['attachment'] ] = array( 'attachment', (int) $entry['attachment'] );
		}

		if ( isset( $entry['path'] ) && is_string( $entry['path'] ) && '' !== $entry['path'] ) {
			$targets[ 'p:' . $entry['path'] ] = array( 'path', $entry['path'] );
		}

		return $targets;
	}

	/**
	 * The reason and the note in each row of a record's history blanked, through the log's own writer
	 * (`WPCPM_Institution_Audit::erase_values()`): the kind, the ground, the actor and the time stay. A move to Dropped
	 * out kept its reason in its words too; it says from then where it went from and to, as any other move says. Its
	 * words are written again whenever they are not that sentence, its reason blank or not, so a request stopped
	 * between the row's data and its words leaves nothing for long.
	 *
	 * @param array[] $rows The rows, as the audit's readers answer them.
	 * @param array   $run  The call's answer so far.
	 * @return bool False when the log would not change a row.
	 */
	private static function blank_rows( array $rows, array &$run ): bool {
		$ok = true;

		foreach ( $rows as $row ) {
			$words = self::row_words( $row );

			if ( null === $words ) {
				continue;
			}

			$ok = self::tally( WPCPM_Institution_Audit::erase_values( $row['id'], $words[0], $words[1] ), '', $run ) && $ok;
		}

		return $ok;
	}

	/**
	 * What `blank_rows()` takes out of one row of a record's history: the reason and the note it still holds, and for
	 * a move to Dropped out whose words are not yet the sentence any other move says, those words. The read-back asks
	 * it too (`history_blank()`), so a row written for the key after the erasure blanked its history keeps the mark on.
	 *
	 * @param array $row A row, as the audit's readers answer it.
	 * @return array|null `array( string[] $blank, string|null $message )`, or null when the row holds nothing of it.
	 */
	private static function row_words( array $row ): ?array {
		$data    = isset( $row['data'] ) && is_array( $row['data'] ) ? $row['data'] : array();
		$blank   = array();
		$message = null;

		foreach ( array( 'reason', 'note' ) as $key ) {
			if ( array_key_exists( $key, $data ) && '' !== $data[ $key ] && null !== $data[ $key ] ) {
				$blank[] = $key;
			}
		}

		if ( isset( $row['kind'] ) && WPCPM_Institution_Audit::KIND_ENROLLMENT_MOVED === $row['kind'] && isset( $data['to'] ) && WPCPM_Enrollment_States::DROPPED_OUT === $data['to'] ) {
			$moved = sprintf(
				/* translators: 1: the state the enrollment left, 2: the state it moved to, each in its words. */
				__( 'Moved from %1$s to %2$s.', 'wpcredits-program-manager' ),
				self::state_words( isset( $data['from'] ) ? $data['from'] : '' ),
				self::state_words( $data['to'] )
			);

			$message = isset( $row['message'] ) && (string) $row['message'] === $moved ? null : $moved;
		}

		return array() === $blank && null === $message ? null : array( $blank, $message );
	}

	/**
	 * Whether no row of a record's history holds anything `blank_rows()` takes out (`row_words()`).
	 *
	 * @param array[] $rows The rows, as the audit's readers answer them.
	 * @return bool
	 */
	private static function history_blank( array $rows ): bool {
		foreach ( $rows as $row ) {
			if ( is_array( $row ) && null !== self::row_words( $row ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether no mentor's note and no call or session keeps an enrollment key, as `erase_mentoring()` finds them:
	 * false when the notes and calls are not loaded, since then nobody can tell.
	 *
	 * @param string $key The enrollment's key.
	 * @return bool
	 */
	private static function mentoring_gone( $key ): bool {
		$keys = array( trim( (string) $key ) );

		return self::mentoring_loaded() && array() === self::notes_of( $keys ) && array() === self::calls_of( $keys, 0 );
	}

	/**
	 * The older rows that name a mentor in their words: a row written before the store kept mentors by key holds the
	 * names there. Each `enrollment_changed` row whose data names the record's key as the mentor before or after is
	 * said again as the store says such a row when it stores one, by keys alone (`history_words()`), through the log's
	 * own writer, so it draws the record's name ("Erased") from then; a row that says so already is not written. The
	 * rows are found by the key in their data, never by the words: one query of the log, by the kind and the key as
	 * the database keeps it in a list, each row then read and kept only when its data names the key exactly.
	 *
	 * @param string $key The mentor record's key.
	 * @param array  $run The call's answer so far.
	 * @return bool False when the log would not change a row.
	 */
	private static function unname_mentor( $key, array &$run ): bool {
		$ids = array_map(
			'intval',
			(array) get_posts(
				array(
					'post_type'        => WPCPM_Institution_Audit::POST_TYPE,
					'post_status'      => 'any',
					'fields'           => 'ids',
					'numberposts'      => -1,
					'orderby'          => 'ID',
					'order'            => 'ASC',
					'suppress_filters' => true,
					'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- once a mentor record, by its key in the rows' data.
						array(
							'key'   => WPCPM_Institution_Audit::META_KIND,
							'value' => WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED,
						),
						array(
							'key'     => WPCPM_Institution_Audit::META_DATA,
							'value'   => '"' . $key . '"',
							'compare' => 'LIKE',
						),
					),
				)
			)
		);

		if ( array() !== $ids ) {
			_prime_post_caches( $ids, false, true );
		}

		$ok = true;

		foreach ( $ids as $id ) {
			$post = get_post( $id );
			$data = get_post_meta( $id, WPCPM_Institution_Audit::META_DATA, true );
			$pair = is_array( $data ) && isset( $data['mentor'] ) && is_array( $data['mentor'] ) ? $data['mentor'] : array();

			if ( ! $post || WPCPM_Institution_Audit::POST_TYPE !== $post->post_type || WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED !== get_post_meta( $id, WPCPM_Institution_Audit::META_KIND, true ) ) {
				continue;
			}

			$named = false;

			foreach ( array( 'from', 'to' ) as $side ) {
				$named = $named || ( isset( $pair[ $side ] ) && is_scalar( $pair[ $side ] ) && trim( (string) $pair[ $side ] ) === $key );
			}

			if ( ! $named ) {
				continue;
			}

			$message = self::history_words( $data );

			if ( (string) $post->post_content === $message ) {
				continue;
			}

			$ok = self::tally( WPCPM_Institution_Audit::erase_values( $id, array(), $message ), '', $run ) && $ok;
		}

		return $ok;
	}

	/**
	 * A history row's words as the enrollments' store writes them when it stores a row (`WPCPM_Enrollments`'s
	 * `history_message()`, which is private), by keys: the mentor ("Mentor changed from %1$s to %2$s.", or "%s was
	 * assigned." and "%s was unassigned." when one side is empty), every other field by its words ("%s changed."). The
	 * same sentences, letter for letter, with the same notes for translators.
	 *
	 * @param array $written Field => `array( 'from', 'to' )`, or a row's data, in which a mentor keeps both.
	 * @return string
	 */
	private static function history_words( array $written ): string {
		$words     = self::history_field_words();
		$sentences = array();

		foreach ( $written as $field => $pair ) {
			if ( 'mentor' === $field ) {
				$from = is_array( $pair ) && isset( $pair['from'] ) && is_scalar( $pair['from'] ) ? (string) $pair['from'] : '';
				$to   = is_array( $pair ) && isset( $pair['to'] ) && is_scalar( $pair['to'] ) ? (string) $pair['to'] : '';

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

			/* translators: %s: what changed on an enrollment, such as "Start date". */
			$sentences[] = sprintf( __( '%s changed.', 'wpcredits-program-manager' ), isset( $words[ $field ] ) ? $words[ $field ] : $field );
		}

		return implode( ' ', $sentences );
	}

	/**
	 * The words the enrollments' history uses for each field a patch may write, as the store has them (its private
	 * `field_words()`).
	 *
	 * @return array<string, string> Field name => translated words.
	 */
	private static function history_field_words(): array {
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
	 * A store's answer counted: something done is removed; a refusal is retained, with the sentence for a record being
	 * changed, but for one that is not there any more, which leaves nothing to say.
	 *
	 * @param mixed  $done    What the writer answered: a list of what changed, true or false, or a refusal.
	 * @param string $missing The refusal of a record that is not there any more, or ''.
	 * @param array  $run     The call's answer so far.
	 * @return bool False for a refusal.
	 */
	private static function tally( $done, $missing, array &$run ): bool {
		if ( is_wp_error( $done ) ) {
			if ( '' === $missing || $missing !== $done->get_error_code() ) {
				self::note_retained( $run, self::changing(), true );
			}

			return false;
		}

		if ( true === $done || ( is_array( $done ) && array() !== $done ) ) {
			$run['removed'] = true;
		}

		return true;
	}

	/**
	 * Whether a record is erased: every field its store's erase writes (`store_fields()`) reads as its store's blank
	 * (`blanks()`): its name the stores' "Erased" among them, an
	 * enrollment's tutor as its store's erase leaves one, its name kept and everything beside it blank, and an
	 * enrollment's graduation with no certificate code. A record half erased (a request stopped inside the store's
	 * erase, or a write it refused, the tutor's among them) is not, so the next erasure of the address finishes it, by
	 * its mark (`META_ERASING`) when no address finds it any more. The mentors' teller asks it too
	 * (`WPCPM_Mentor_Assigned`), so an erased mentor record is told nothing.
	 *
	 * @param array $record An enrollment or a mentor record, as its store's `get()` reads it.
	 * @param bool  $mentor Whether it is a mentor record.
	 * @return bool
	 */
	public static function is_erased( array $record, $mentor = false ): bool {
		return ! in_array( false, self::blanks( $record, (bool) $mentor ), true );
	}

	/**
	 * A value as the stores compare one: a list item by item, true as '1', false as '', every other scalar as text,
	 * and anything else as ''.
	 *
	 * @param mixed $value A value.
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
	 * An option read from the table, past every copy this request holds: its own entry in the object cache, and its
	 * place in WordPress's lists of options known absent and of options loaded at the start.
	 *
	 * @param string $name     The option.
	 * @param mixed  $fallback What an absent option answers.
	 * @return mixed
	 */
	private static function fresh_option( $name, $fallback = false ) {
		wp_cache_delete( $name, 'options' );

		foreach ( array( 'notoptions', 'alloptions' ) as $list ) {
			$cached = wp_cache_get( $list, 'options', true );

			if ( is_array( $cached ) && array_key_exists( $name, $cached ) ) {
				unset( $cached[ $name ] );
				wp_cache_set( $list, $cached, 'options' );
			}
		}

		return get_option( $name, $fallback );
	}

	/**
	 * Whether an option is in the table, read past every copy this request holds.
	 *
	 * @phpstan-impure It reads the table afresh, so two asks of one request can answer differently.
	 *
	 * @param string $name The option.
	 * @return bool
	 */
	private static function option_held( $name ): bool {
		$absent = new stdClass();

		return self::fresh_option( $name, $absent ) !== $absent;
	}

	/**
	 * Whether an account still has a meta key, read past this request's copy of its meta.
	 *
	 * @param int    $user_id The account.
	 * @param string $key     The meta key.
	 * @return bool
	 */
	private static function user_meta_held( $user_id, $key ): bool {
		wp_cache_delete( $user_id, 'user_meta' );

		return metadata_exists( 'user', $user_id, $key );
	}

	/**
	 * Whether another request holds a lock now, as its row says.
	 *
	 * @param string $name The lock's name.
	 * @return bool
	 */
	private static function locked( $name ): bool {
		return WPCPM_Lock::until( $name ) > time();
	}

	/**
	 * Whether to go on to the next record: the freeze read afresh from its own row. Frozen, the call stops there, and
	 * says so once.
	 *
	 * @param array $run The call's answer so far.
	 * @return bool
	 */
	private static function go_on( array &$run ): bool {
		if ( $run['stopped'] ) {
			return false;
		}

		if ( ! WPCPM_People_Freeze::holds_fresh() ) {
			return true;
		}

		self::stop( $run );

		return false;
	}

	/**
	 * The call stops for the freeze: retained, with the freeze's own line.
	 *
	 * @param array $run The call's answer so far.
	 */
	private static function stop( array &$run ): void {
		$run['stopped'] = true;

		self::note_retained( $run, WPCPM_People_Freeze::card_line() );
	}

	/**
	 * Something left, and the sentence that says why.
	 *
	 * @param array  $run      The call's answer so far.
	 * @param string $sentence What the Administrator reads.
	 * @param bool   $again    Whether it is left for the next erasure to take up, so the steps after the records wait.
	 */
	private static function note_retained( array &$run, $sentence, $again = false ): void {
		$run['retained']   = true;
		$run['again']      = $run['again'] || $again;
		$run['messages'][] = (string) $sentence;
	}

	/**
	 * What a record being changed at that moment says.
	 *
	 * @return string
	 */
	private static function changing(): string {
		return __( 'A record was being changed at that moment and was left as it is. Run the erasure again.', 'wpcredits-program-manager' );
	}

	/**
	 * A state in its words, else as it is kept.
	 *
	 * @param mixed $state A state's key.
	 * @return string
	 */
	private static function state_words( $state ): string {
		$state = is_scalar( $state ) ? (string) $state : '';
		$words = WPCPM_Enrollment_States::words( $state );

		return '' !== $words ? $words : $state;
	}

	/**
	 * The eraser's answer as WordPress reads it: each sentence once.
	 *
	 * @param array $run  The call's answer.
	 * @param bool  $done Whether the erasure is done.
	 * @return array
	 */
	private static function erasure( array $run, $done ): array {
		$not_empty = static function ( $piece ) {
			return '' !== (string) $piece;
		};

		return array(
			'items_removed'  => $run['removed'],
			'items_retained' => $run['retained'],
			'messages'       => array_values( array_unique( array_filter( $run['messages'], $not_empty ) ) ),
			'done'           => (bool) $done,
		);
	}

	/**
	 * Every item of a person's export, in `export()`'s order. A registration whose address was never confirmed is left
	 * out: it is nobody's until its link is followed, and what it holds may be a stranger's typing.
	 *
	 * @param array $person A person of `person()`.
	 * @return array[] WordPress's items.
	 */
	private static function items( array $person ): array {
		$items = array();

		// Named once a call, not once for each enrollment: the sync's names pass a filter each time they are read.
		$without = array() !== $person['enrollments'] ? self::not_answers() : array();

		foreach ( $person['enrollments'] as $record ) {
			$items[] = self::enrollment_item( $record, $without );
			$items   = array_merge(
				$items,
				self::note_items( $record['key'] ),
				self::history_items( $record['key'], WPCPM_Institution_Audit::entries_for_enrollment( $record['key'], 0 ), false )
			);
		}

		foreach ( $person['elsewhere']['enrollments'] as $record ) {
			$items[] = self::address_item( 'enrollments', $record );
		}

		foreach ( $person['mentors'] as $record ) {
			$items[] = self::mentor_item( $record );
			$items   = array_merge(
				$items,
				self::note_items( $record['key'] ),
				self::history_items( $record['key'], WPCPM_Institution_Audit::entries_for_mentor_rec( $record['key'], 0 ), true )
			);
		}

		foreach ( $person['elsewhere']['mentors'] as $record ) {
			$items[] = self::address_item( 'mentor', $record );
		}

		// Export only states that hold confirmed answers; unconfirmed, publishing, spam, and empty or unknown states are left out.
		$confirmed_states = array(
			WPCPM_Student_Registration::STATE_WAITING,
			WPCPM_Student_Registration::STATE_WRITTEN,
			WPCPM_Student_Registration::STATE_ACCOUNT,
			WPCPM_Student_Registration::STATE_ALREADY,
			WPCPM_Student_Registration::STATE_FAILED,
		);

		foreach ( $person['registrations'] as $post ) {
			if ( in_array( WPCPM_Student_Registration::state_of( $post ), $confirmed_states, true ) ) {
				$items[] = self::registration_item( $post );
			}
		}

		return array_merge( $items, self::mentoring_items( $person ), self::application_items( $person ), self::list_items( $person ), self::parity_items( $person ), self::kept_note_items( $person ) );
	}

	/**
	 * Collect a person's values in the saved parity report's terms, by the comparison's one rule: a value is the
	 * person's only when it is proven theirs, and an export never carries a value the site holds as another person's.
	 *
	 * The person's own addresses are the address asked for and each address their records store that the site does not
	 * hold as another person's (`parity_foreign_address()`). Their own usernames are the usernames and profiles their
	 * records store, as stored and as typed, that the site does not hold as another person's
	 * (`parity_foreign_username()`). A name alone never establishes ownership.
	 *
	 * @param array $person The person.
	 * @param array $report The saved parity report.
	 * @return array The person with `parity_posts`, `parity_schools`, `parity_keys`, `parity_emails`,
	 *               `parity_usernames`, `parity_mentor_subjects`, `parity_mentor_rows` and `parity_unheld`.
	 */
	private static function parity_person( array $person, array $report ): array {
		$records   = array_merge( $person['enrollments'], $person['mentors'] );
		$emails    = array();
		$usernames = array();
		$posts     = array();
		$schools   = array();

		foreach ( $records as $record ) {
			if ( isset( $record['post_id'] ) && (int) $record['post_id'] > 0 ) {
				$posts[ (int) $record['post_id'] ] = true;
			}
		}

		foreach ( $person['enrollments'] as $record ) {
			$school = isset( $record['institution'] ) ? self::text( $record['institution'] ) : '';

			if ( '' !== $school ) {
				$schools[ $school ] = $school;
			}
		}

		$person['parity_posts']   = $posts;
		$person['parity_schools'] = array_values( $schools );

		if ( '' !== $person['email'] ) {
			$emails[ $person['email'] ] = true;
		}

		foreach ( $records as $record ) {
			$address = isset( $record['email'] ) ? self::address( $record['email'] ) : '';

			if ( '' !== $address && ! isset( $emails[ $address ] ) && ! self::parity_foreign_address( $person, $address ) ) {
				$emails[ $address ] = true;
			}

			foreach ( array( 'username', 'profile' ) as $field ) {
				$raw = isset( $record[ $field ] ) && is_string( $record[ $field ] ) ? trim( $record[ $field ] ) : '';

				if ( '' === $raw || isset( $usernames[ $raw ] ) || self::parity_foreign_username( $person, $raw ) ) {
					continue;
				}

				$usernames[ $raw ] = true;
				$typed             = class_exists( 'WPCPM_Mentors_Sync' ) ? WPCPM_Mentors_Sync::typed_username( $raw ) : '';

				if ( '' !== $typed ) {
					$usernames[ $typed ] = true;
				}
			}
		}

		// Only the person's own rows: a row of another person's that holds one of their values is not theirs whole
		// (`parity_side_claim()`).
		$person['parity_keys']      = self::row_keys_of( $records );
		$person['parity_emails']    = array_map( 'strval', array_keys( $emails ) );
		$person['parity_usernames'] = array_map( 'strval', array_keys( $usernames ) );

		return self::parity_unheld( self::parity_mentor_sides( $person, $report ), $report );
	}

	/**
	 * Whether the site holds an address as another person's: another account's own address, or the address an
	 * enrollment or a mentor record stores that is not one of the person's records, at any status.
	 *
	 * @param array  $person The person, with `parity_posts`.
	 * @param string $value  An address, or what the report holds in an address's place.
	 * @return bool
	 */
	private static function parity_foreign_address( array $person, $value ): bool {
		$address = self::parity_value_key( 'address', $value );

		if ( '' === $address ) {
			return false;
		}

		// The database finds an account's address without regard to letter case or accents: only an account whose own
		// address is the address holds it.
		$user = get_user_by( 'email', $address );

		if ( is_object( $user ) && isset( $user->user_email ) && (int) $user->ID !== (int) $person['user_id'] && strtolower( trim( (string) $user->user_email ) ) === $address ) {
			return true;
		}

		$stores = array(
			array( WPCPM_Enrollments::POST_TYPE, WPCPM_Enrollments::META_EMAIL, WPCPM_Enrollments::ALL_STATUSES ),
			array( WPCPM_Mentor_Records::POST_TYPE, WPCPM_Mentor_Records::META_EMAIL, WPCPM_Mentor_Records::ALL_STATUSES ),
		);

		foreach ( $stores as $store ) {
			$clause = array(
				'key'   => $store[1],
				'value' => $address,
			);

			foreach ( self::parity_posts_by( $store, $clause ) as $post_id ) {
				if ( isset( $person['parity_posts'][ $post_id ] ) ) {
					continue;
				}

				foreach ( (array) get_post_meta( $post_id, $store[1], false ) as $stored ) {
					if ( is_string( $stored ) && strtolower( trim( $stored ) ) === $address ) {
						return true;
					}
				}
			}
		}

		return false;
	}

	/**
	 * Whether the site holds a username as another person's: another account's login, or the username an enrollment
	 * stores or the profile a mentor record stores, as stored or as typed, on a record that is not one of the
	 * person's, at any status.
	 *
	 * @param array  $person The person, with `parity_posts`.
	 * @param string $value  A username or a profile, as the report or a record holds it.
	 * @return bool
	 */
	private static function parity_foreign_username( array $person, $value ): bool {
		$value = trim( (string) $value );
		$typed = class_exists( 'WPCPM_Mentors_Sync' ) ? WPCPM_Mentors_Sync::typed_username( $value ) : '';
		$names = array_values(
			array_unique(
				array_filter(
					array( $value, $typed ),
					static function ( $v ) {
						return '' !== $v;
					}
				)
			)
		);

		if ( array() === $names ) {
			return false;
		}

		foreach ( $names as $name ) {
			$user = get_user_by( 'login', $name );

			if ( is_object( $user ) && isset( $user->user_login ) && (int) $user->ID !== (int) $person['user_id'] && strtolower( (string) $user->user_login ) === strtolower( $name ) ) {
				return true;
			}
		}

		$stores = array(
			array( WPCPM_Enrollments::POST_TYPE, WPCPM_Enrollments::META_USERNAME, WPCPM_Enrollments::ALL_STATUSES ),
			array( WPCPM_Mentor_Records::POST_TYPE, WPCPM_Mentor_Records::META_PROFILE, WPCPM_Mentor_Records::ALL_STATUSES ),
		);
		$clause = array(
			'key'     => '',
			'value'   => '' !== $typed ? $typed : $value,
			'compare' => 'LIKE',
		);

		foreach ( $stores as $store ) {
			$clause['key'] = $store[1];

			// A profile is a link or a name as it was typed: every row that holds the username is read, and only one
			// that is it, as stored or as typed, holds it.
			foreach ( self::parity_posts_by( $store, $clause ) as $post_id ) {
				if ( isset( $person['parity_posts'][ $post_id ] ) ) {
					continue;
				}

				foreach ( (array) get_post_meta( $post_id, $store[1], false ) as $stored ) {
					$stored       = is_string( $stored ) ? trim( $stored ) : '';
					$stored_typed = '' !== $stored && class_exists( 'WPCPM_Mentors_Sync' ) ? WPCPM_Mentors_Sync::typed_username( $stored ) : '';

					if ( ( '' !== $stored && in_array( $stored, $names, true ) ) || ( '' !== $stored_typed && in_array( $stored_typed, $names, true ) ) ) {
						return true;
					}
				}
			}
		}

		return false;
	}

	/**
	 * The posts of one store whose meta holds a clause's value, at every status the store has.
	 *
	 * @param array $store  The post type, the meta key and the statuses.
	 * @param array $clause One meta query clause.
	 * @return int[]
	 */
	private static function parity_posts_by( array $store, array $clause ): array {
		return array_map(
			'intval',
			(array) get_posts(
				array(
					'post_type'        => $store[0],
					'post_status'      => $store[2],
					'fields'           => 'ids',
					'numberposts'      => -1,
					'orderby'          => 'ID',
					'order'            => 'ASC',
					'suppress_filters' => true,
					'meta_query'       => array( $clause ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- an export or an erasure, once a value it has to prove.
				)
			)
		);
	}

	/**
	 * The mentor answers of the saved report that are a mentor person's by a key: the sides of a card's `mentor.*`
	 * answers and of a roster row's `mentor_name:<Students ID>`.
	 *
	 * **A card** (`student:<ID>`): while its two sides named two mentor records the report holds them in
	 * `mentor.record_id`, and each side is the mentor's whose key that side names. While both named one record the
	 * report holds no key answer, and the card's own key decides both sides: the key the account's card of the copies
	 * names (`parity_copies_mentor()`), else the one its card of the record follows (`parity_record_mentor()`). Only
	 * when neither card names a key is a side the mentor's by that side's own address or username.
	 *
	 * **A roster row**: the record's side is the mentor's when an enrollment kept under that Students ID names one of
	 * their keys and the side is that mentor record's name, the name the roster reads for the enrollment it was paired
	 * with. Today's side is the mentor's by today's keys: the cards of the copies of those enrollments' accounts when
	 * any names a key, all of them the mentor's, else the mentors sync's list on the mentor's account
	 * (`wpcpm_mentees`), by an enrollment's key or its Students or Students Reports ID. With no such key a side is not
	 * the mentor's here.
	 *
	 * @param array $person The person, with `parity_emails` and `parity_usernames`.
	 * @param array $report The saved parity report.
	 * @return array The person with `parity_mentor_subjects` (subject => sides) and `parity_mentor_rows` (Students ID
	 *               => `names`, the mentor's names the record's side may hold, and `today`, whether today's side is
	 *               theirs).
	 */
	private static function parity_mentor_sides( array $person, array $report ): array {
		$person['parity_mentor_subjects'] = array();
		$person['parity_mentor_rows']     = array();
		$mentors                          = self::row_keys_of( $person['mentors'] );
		$names                            = array();
		$accounts                         = array( (int) $person['user_id'] );

		if ( array() === $mentors ) {
			return $person;
		}

		foreach ( $person['mentors'] as $record ) {
			$key = isset( $record['key'] ) ? self::text( $record['key'] ) : '';

			if ( '' !== $key ) {
				$names[ $key ] = isset( $record['name'] ) ? self::text( $record['name'] ) : '';
			}

			$accounts[] = isset( $record['user_id'] ) ? (int) $record['user_id'] : 0;
		}

		$cards = array();
		$rows  = array();

		foreach ( isset( $report['parts'] ) && is_array( $report['parts'] ) ? $report['parts'] : array() as $part ) {
			foreach ( is_array( $part ) && isset( $part['answers'] ) && is_array( $part['answers'] ) ? $part['answers'] : array() as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}

				$subject = isset( $row['subject'] ) ? (string) $row['subject'] : '';
				$raw_key = isset( $row['field'] ) ? (string) $row['field'] : '';
				$field   = explode( ':', $raw_key, 2 );

				if ( 2 === count( $field ) && 'mentor_name' === $field[0] && self::is_record_id( $field[1] ) ) {
					$rows[ $field[1] ] = $field[1];
					continue;
				}

				if ( 0 !== strpos( $subject, 'student:' ) || 0 !== strpos( $raw_key, 'mentor.' ) ) {
					continue;
				}

				if ( ! isset( $cards[ $subject ] ) ) {
					$cards[ $subject ] = array(
						'keys'   => null,
						'copies' => false,
						'record' => false,
					);
				}

				if ( 'mentor.record_id' === $raw_key ) {
					$cards[ $subject ]['keys'] = array(
						'copies' => isset( $row['copies'] ) ? self::text( $row['copies'] ) : '',
						'record' => isset( $row['record'] ) ? self::text( $row['record'] ) : '',
					);
					continue;
				}

				foreach ( array( 'copies', 'record' ) as $side ) {
					$val = isset( $row[ $side ] ) && is_string( $row[ $side ] ) ? trim( $row[ $side ] ) : '';

					if ( '' !== $val && ( ( 'mentor.email' === $raw_key && self::parity_holds_address( $person, $val ) ) || ( 'mentor.username' === $raw_key && self::parity_holds_username( $person, $val ) ) ) ) {
						$cards[ $subject ][ $side ] = true;
					}
				}
			}
		}

		if ( array() === $cards && array() === $rows ) {
			return $person;
		}

		$under = array() !== $rows ? self::parity_row_enrollments( array_values( $rows ) ) : array();
		$users = $accounts;

		foreach ( array_keys( $cards ) as $subject ) {
			$users[] = (int) substr( $subject, strlen( 'student:' ) );
		}

		foreach ( $under as $records ) {
			foreach ( $records as $record ) {
				$users[] = (int) $record['user_id'];
			}
		}

		$users = array_values( array_unique( array_filter( $users ) ) );

		if ( array() !== $users ) {
			update_meta_cache( 'user', $users );
		}

		foreach ( $cards as $subject => $card ) {
			$user_id = (int) substr( $subject, strlen( 'student:' ) );

			if ( null !== $card['keys'] ) {
				$copies = in_array( $card['keys']['copies'], $mentors, true );
				$record = in_array( $card['keys']['record'], $mentors, true );
			} else {
				$key = $user_id > 0 ? self::parity_copies_mentor( $user_id ) : '';
				$key = '' === $key && $user_id > 0 ? self::parity_record_mentor( $user_id ) : $key;

				if ( '' !== $key ) {
					$copies = in_array( $key, $mentors, true );
					$record = $copies;
				} else {
					$copies = $card['copies'];
					$record = $card['record'];
				}
			}

			$sides = self::parity_sides( $copies, $record );

			if ( array() !== $sides ) {
				$person['parity_mentor_subjects'][ $subject ] = $sides;
			}
		}

		if ( array() === $rows ) {
			return $person;
		}

		// The mentors sync's list on the mentor's account names its students by their Students Reports ID, and the
		// list the site writes by the enrollment's key.
		$listed = array();

		foreach ( array_values( array_unique( array_filter( $accounts ) ) ) as $account ) {
			foreach ( (array) get_user_meta( $account, self::COPIES_MENTEES, true ) as $item ) {
				$id = is_array( $item ) && isset( $item['record_id'] ) ? self::text( $item['record_id'] ) : '';

				if ( '' !== $id ) {
					$listed[ $id ] = $id;
				}
			}
		}

		foreach ( $rows as $rid ) {
			$records = isset( $under[ $rid ] ) ? $under[ $rid ] : array();
			$named   = array();
			$carded  = array();

			foreach ( $records as $record ) {
				$key = is_string( $record['mentor'] ) ? trim( $record['mentor'] ) : '';

				if ( '' !== $key && isset( $names[ $key ] ) && '' !== $names[ $key ] ) {
					$named[] = $names[ $key ];
				}

				$card = (int) $record['user_id'] > 0 ? self::parity_copies_mentor( (int) $record['user_id'] ) : '';

				if ( '' !== $card ) {
					$carded[ $card ] = $card;
				}
			}

			$today = array() !== $carded ? array() === array_diff( array_values( $carded ), $mentors ) : array() !== array_intersect( self::row_keys_of( $records ), array_values( $listed ) );

			if ( array() !== $named || $today ) {
				$person['parity_mentor_rows'][ (string) $rid ] = array(
					'names' => array_values( array_unique( $named ) ),
					'today' => $today,
				);
			}
		}

		return $person;
	}

	/**
	 * The enrollments kept under some Students IDs, at every status: each under the Students row its record follows,
	 * or, for an enrollment the site made, under its own key.
	 *
	 * @param string[] $rids Students IDs.
	 * @return array[] Students ID => enrollments, as `WPCPM_Enrollments::get()` reads them, in post ID order.
	 */
	private static function parity_row_enrollments( array $rids ): array {
		$under = array();

		foreach ( array_chunk( array_values( array_unique( array_map( 'strval', $rids ) ) ), 100 ) as $chunk ) {
			$ids = array_map(
				'intval',
				(array) get_posts(
					array(
						'post_type'        => WPCPM_Enrollments::POST_TYPE,
						'post_status'      => WPCPM_Enrollments::ALL_STATUSES,
						'fields'           => 'ids',
						'numberposts'      => -1,
						'orderby'          => 'ID',
						'order'            => 'ASC',
						'suppress_filters' => true,
						'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- an export or an erasure of a mentor, once a page of their roster rows.
							'relation' => 'OR',
							array(
								'key'     => WPCPM_Enrollments::META_AIRTABLE,
								'value'   => array_map(
									static function ( $rid ) {
										return 'students:' . $rid;
									},
									$chunk
								),
								'compare' => 'IN',
							),
							array(
								'key'     => WPCPM_Enrollments::META_KEY,
								'value'   => $chunk,
								'compare' => 'IN',
							),
						),
					)
				)
			);

			if ( array() !== $ids ) {
				_prime_post_caches( $ids, false, true );
			}

			foreach ( $ids as $post_id ) {
				$record = WPCPM_Enrollments::get( $post_id );

				if ( null === $record ) {
					continue;
				}

				$airtable = isset( $record['airtable'] ) && is_array( $record['airtable'] ) ? $record['airtable'] : array();

				// The database compares a meta value without regard to letter case; an ID is compared exactly.
				foreach ( array_unique( array( isset( $airtable['students'] ) ? self::text( $airtable['students'] ) : '', self::text( $record['key'] ) ) ) as $rid ) {
					if ( '' !== $rid && in_array( $rid, $chunk, true ) ) {
						$under[ $rid ][ $post_id ] = $record;
					}
				}
			}
		}

		return array_map( 'array_values', $under );
	}

	/**
	 * The sides named by two flags, in the report's order.
	 *
	 * @param bool $copies Whether today's side is named.
	 * @param bool $record Whether the record's side is named.
	 * @return string[]
	 */
	private static function parity_sides( $copies, $record ): array {
		return array_keys(
			array_filter(
				array(
					'copies' => (bool) $copies,
					'record' => (bool) $record,
				)
			)
		);
	}

	/**
	 * The mentor key an account's card of the copies names (`WPCPM_Students_Sync::META_MENTOR`), '' for none.
	 *
	 * @param int $user_id The account.
	 * @return string
	 */
	private static function parity_copies_mentor( int $user_id ): string {
		$card = get_user_meta( $user_id, self::COPIES_MENTOR_CARD, true );

		return is_array( $card ) && isset( $card['record_id'] ) && is_scalar( $card['record_id'] ) ? trim( (string) $card['record_id'] ) : '';
	}

	/**
	 * The mentor key of the enrollment an account's card of the record follows (`WPCPM_People_Views::account_keys_for()`,
	 * without the profiles, which writes nothing), '' for none.
	 *
	 * @param int $user_id The account.
	 * @return string
	 */
	private static function parity_record_mentor( int $user_id ): string {
		if ( ! class_exists( 'WPCPM_People_Views' ) ) {
			return '';
		}

		$keys    = WPCPM_People_Views::account_keys_for( $user_id, false );
		$key     = isset( $keys[ self::ACCOUNT_RECORD_ID ] ) && is_string( $keys[ self::ACCOUNT_RECORD_ID ] ) ? $keys[ self::ACCOUNT_RECORD_ID ] : '';
		$post_id = '' !== $key ? WPCPM_Enrollments::find_by_key( $key, true ) : 0;
		$record  = $post_id > 0 ? WPCPM_Enrollments::get( $post_id ) : null;

		return null !== $record && is_string( $record['mentor'] ) ? trim( $record['mentor'] ) : '';
	}

	/**
	 * Whether a value is one of the person's addresses.
	 *
	 * @param array  $person The person, with `parity_emails`.
	 * @param string $value  A value.
	 * @return bool
	 */
	private static function parity_holds_address( array $person, $value ): bool {
		$address = self::address( $value );

		return '' !== $address && in_array( $address, $person['parity_emails'], true );
	}

	/**
	 * Whether a value is one of the person's usernames, as stored or as typed.
	 *
	 * @param array  $person The person, with `parity_usernames`.
	 * @param string $value  A value, trimmed.
	 * @return bool
	 */
	private static function parity_holds_username( array $person, $value ): bool {
		$typed = class_exists( 'WPCPM_Mentors_Sync' ) ? WPCPM_Mentors_Sync::typed_username( $value ) : $value;

		return in_array( $value, $person['parity_usernames'], true ) || ( '' !== $typed && in_array( $typed, $person['parity_usernames'], true ) );
	}

	/**
	 * A value as the comparison's proof keeps it: an address trimmed and in lower case, a username trimmed.
	 *
	 * @param string $kind  `address` or `username`.
	 * @param mixed  $value The value.
	 * @return string
	 */
	private static function parity_value_key( $kind, $value ): string {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';

		return 'address' === $kind ? strtolower( $value ) : $value;
	}

	/**
	 * How one side of a saved parity answer is the person's: `true` when it is, `false` when it is not, or `address`
	 * or `username` when it is theirs unless the site holds that value as another person's.
	 *
	 * A username or address side is theirs when it is one of their own usernames or addresses. On their own row (a
	 * subject of their account, or a Students ID or an enrollment key of their records) it is theirs unless the site
	 * holds it as another person's, and so is it on a mentor's side of a card that the mentor's key ties to them. A
	 * name side is theirs only through a key: their own row, or a mentor's side that a key ties to them
	 * (`parity_mentor_sides()`). Airtable carrying a value on the wrong row is what the report records, and the row's
	 * other values are still the other person's.
	 *
	 * @param array  $row    A saved answer row.
	 * @param array  $person The person prepared by `parity_person()`.
	 * @param string $side   `copies` or `record`.
	 * @return bool|string
	 */
	private static function parity_side_claim( array $row, array $person, $side ) {
		$val = isset( $row[ $side ] ) && is_string( $row[ $side ] ) ? trim( $row[ $side ] ) : '';

		if ( '' === $val ) {
			return false;
		}

		$subject = isset( $row['subject'] ) ? (string) $row['subject'] : '';
		$raw_key = isset( $row['field'] ) ? (string) $row['field'] : '';
		$field   = explode( ':', $raw_key, 2 );
		$account = 0 === strpos( $subject, 'student:' ) || 0 === strpos( $subject, 'mentor:' );
		$own     = $account && $person['user_id'] > 0 && in_array( $subject, array( 'student:' . $person['user_id'], 'mentor:' . $person['user_id'] ), true );

		if ( $own && 'name' === $raw_key && 0 === strpos( $subject, 'student:' ) ) {
			return true;
		}

		if ( $account && 'email' === $raw_key ) {
			if ( self::parity_holds_address( $person, $val ) ) {
				return true;
			}

			return $own ? 'address' : false;
		}

		if ( 2 === count( $field ) && in_array( $field[0], array( 'name', 'username', 'email_key', 'email' ), true ) ) {
			$own_row = in_array( $field[1], $person['parity_keys'], true );

			if ( 'name' === $field[0] ) {
				return $own_row;
			}

			$kind = 'username' === $field[0] ? 'username' : 'address';

			if ( 'username' === $kind ? self::parity_holds_username( $person, $val ) : self::parity_holds_address( $person, $val ) ) {
				return true;
			}

			return $own_row ? $kind : false;
		}

		if ( 2 === count( $field ) && 'mentor_name' === $field[0] ) {
			if ( ! isset( $person['parity_mentor_rows'][ $field[1] ] ) ) {
				return false;
			}

			$tie = $person['parity_mentor_rows'][ $field[1] ];

			return 'copies' === $side ? (bool) $tie['today'] : in_array( $val, $tie['names'], true );
		}

		if ( 0 === strpos( $subject, 'student:' ) && in_array( $raw_key, array( 'mentor.name', 'mentor.email', 'mentor.username' ), true ) ) {
			$keyed = isset( $person['parity_mentor_subjects'][ $subject ] ) && in_array( $side, $person['parity_mentor_subjects'][ $subject ], true );

			if ( 'mentor.name' === $raw_key ) {
				return $keyed;
			}

			$kind = 'mentor.email' === $raw_key ? 'address' : 'username';

			if ( 'address' === $kind ? self::parity_holds_address( $person, $val ) : self::parity_holds_username( $person, $val ) ) {
				return true;
			}

			return $keyed ? $kind : false;
		}

		return false;
	}

	/**
	 * The sides of a saved parity answer that hold this person's values: `copies`, `record`, both or none, by
	 * `parity_side_claim()`; a side that is theirs unless the site holds its value as another person's is theirs when
	 * `parity_unheld()` found that the site does not.
	 *
	 * @param array $row    A saved answer row.
	 * @param array $person The person prepared by `parity_person()`.
	 * @return string[]
	 */
	private static function parity_personal_sides( array $row, array $person ): array {
		$sides = array();

		foreach ( array( 'copies', 'record' ) as $side ) {
			$claim = self::parity_side_claim( $row, $person, $side );

			if ( true === $claim || ( is_string( $claim ) && isset( $person['parity_unheld'][ $claim ][ self::parity_value_key( $claim, $row[ $side ] ) ] ) ) ) {
				$sides[] = $side;
			}
		}

		return $sides;
	}

	/**
	 * The addresses of a saved problem or comparison row's `who`, each once, none empty.
	 *
	 * @param array $row A saved problem or comparison row.
	 * @return string[]
	 */
	private static function parity_who_list( array $row ): array {
		$who = isset( $row['who'] ) && is_string( $row['who'] ) ? trim( $row['who'] ) : '';

		return '' === $who ? array() : array_values(
			array_unique(
				array_filter(
					array_map( 'trim', explode( ',', $who ) ),
					static function ( $v ) {
						return '' !== $v;
					}
				)
			)
		);
	}

	/**
	 * Whether every record a saved row names, other than the school of one of the person's enrollments, is one of the
	 * person's keys, and it names one at least.
	 *
	 * @param array $row    A saved problem or comparison row.
	 * @param array $person The person prepared by `parity_person()`.
	 * @return bool
	 */
	private static function parity_row_is_theirs( array $row, array $person ): bool {
		$named = 0;

		foreach ( isset( $row['records'] ) && is_array( $row['records'] ) ? $row['records'] : array() as $record ) {
			$record = self::text( $record );

			if ( '' === $record || in_array( $record, $person['parity_schools'], true ) ) {
				continue;
			}

			if ( ! in_array( $record, $person['parity_keys'], true ) ) {
				return false;
			}

			++$named;
		}

		return $named > 0;
	}

	/**
	 * Split a problem or comparison row's `who` field into this person's addresses and any other addresses.
	 *
	 * An address is the person's when it is one of their own. It is theirs too when it is the row's only address, the
	 * row is about their own records alone (`parity_row_is_theirs()`), and the site does not hold it as another
	 * person's (`parity_unheld()`): the row was written for them, at an address they once had.
	 *
	 * @param array $row    A saved problem or comparison row.
	 * @param array $person The person prepared by `parity_person()`.
	 * @return array{mine: string[], others: string[]}
	 */
	private static function parity_who_parts( array $row, array $person ): array {
		$parts  = self::parity_who_list( $row );
		$mine   = array();
		$others = array();

		foreach ( $parts as $part ) {
			if ( self::parity_holds_address( $person, $part ) ) {
				$mine[] = $part;
			} else {
				$others[] = $part;
			}
		}

		if ( array() === $mine && 1 === count( $parts ) && self::parity_row_is_theirs( $row, $person ) && isset( $person['parity_unheld']['address'][ self::parity_value_key( 'address', $parts[0] ) ] ) ) {
			$mine   = $parts;
			$others = array();
		}

		return array(
			'mine'   => $mine,
			'others' => $others,
		);
	}

	/**
	 * The values of the saved report that are the person's unless the site holds them as another person's, each
	 * asked once: those the site does not hold as another person's are theirs.
	 *
	 * @param array $person The person, with everything `parity_side_claim()` and `parity_row_is_theirs()` read.
	 * @param array $report The saved parity report.
	 * @return array The person with `parity_unheld` (`address` and `username`, each value => true).
	 */
	private static function parity_unheld( array $person, array $report ): array {
		$person['parity_unheld'] = array(
			'address'  => array(),
			'username' => array(),
		);
		$asked                   = $person['parity_unheld'];

		foreach ( isset( $report['parts'] ) && is_array( $report['parts'] ) ? $report['parts'] : array() as $part ) {
			if ( ! is_array( $part ) ) {
				continue;
			}

			foreach ( isset( $part['answers'] ) && is_array( $part['answers'] ) ? $part['answers'] : array() as $row ) {
				foreach ( is_array( $row ) ? array( 'copies', 'record' ) : array() as $side ) {
					$claim = self::parity_side_claim( $row, $person, $side );

					if ( is_string( $claim ) ) {
						$asked[ $claim ][ self::parity_value_key( $claim, $row[ $side ] ) ] = true;
					}
				}
			}

			foreach ( array( 'rows', 'problems' ) as $kind ) {
				foreach ( isset( $part[ $kind ] ) && is_array( $part[ $kind ] ) ? $part[ $kind ] : array() as $row ) {
					$parts = is_array( $row ) ? self::parity_who_list( $row ) : array();

					if ( 1 === count( $parts ) && ! self::parity_holds_address( $person, $parts[0] ) && self::parity_row_is_theirs( $row, $person ) ) {
						$asked['address'][ self::parity_value_key( 'address', $parts[0] ) ] = true;
					}
				}
			}
		}

		foreach ( $asked as $kind => $values ) {
			foreach ( array_keys( $values ) as $value ) {
				$value = (string) $value;

				if ( '' !== $value && ! ( 'address' === $kind ? self::parity_foreign_address( $person, $value ) : self::parity_foreign_username( $person, $value ) ) ) {
					$person['parity_unheld'][ $kind ][ $value ] = true;
				}
			}
		}

		return $person;
	}

	/**
	 * Count blocking rows directly on a stored parity report structure.
	 *
	 * @param array $report The stored parity report.
	 * @return int
	 */
	private static function parity_blocking_count( array $report ): int {
		$count = 0;

		foreach ( isset( $report['parts'] ) && is_array( $report['parts'] ) ? $report['parts'] : array() as $part ) {
			foreach ( array( 'problems', 'rows', 'flags' ) as $kind ) {
				foreach ( isset( $part[ $kind ] ) && is_array( $part[ $kind ] ) ? $part[ $kind ] : array() as $row ) {
					if ( is_array( $row ) && ! empty( $row['blocks'] ) ) {
						++$count;
					}
				}
			}
		}

		return $count;
	}

	/**
	 * Whether a switch sitting is currently in progress.
	 *
	 * @return bool
	 */
	private static function switch_in_progress(): bool {
		$steps = self::fresh_option( 'wpcpm_people_switch_steps', array() );

		if ( ! is_array( $steps ) ) {
			return false;
		}

		unset( $steps['earlier'] );

		return array() !== $steps;
	}

	/**
	 * Export the personal values saved for this person in the parity report.
	 *
	 * @param array $person The person.
	 * @return array[] Export items.
	 */
	private static function parity_items( array $person ): array {
		$items  = array();
		$report = get_option( 'wpcpm_people_parity', array() );

		if ( ! is_array( $report ) || empty( $report['parts'] ) || ! is_array( $report['parts'] ) ) {
			return array();
		}

		$person = self::parity_person( $person, $report );

		foreach ( $report['parts'] as $part ) {
			foreach ( isset( $part['answers'] ) && is_array( $part['answers'] ) ? $part['answers'] : array() as $row ) {
				$sides = is_array( $row ) ? self::parity_personal_sides( $row, $person ) : array();
				$data  = array();

				if ( in_array( 'copies', $sides, true ) && isset( $row['copies'] ) && '' !== self::text( $row['copies'] ) ) {
					$data[] = array( __( 'Previous value', 'wpcredits-program-manager' ), $row['copies'], true );
				}

				if ( in_array( 'record', $sides, true ) && isset( $row['record'] ) && '' !== self::text( $row['record'] ) ) {
					$data[] = array( __( 'Current value', 'wpcredits-program-manager' ), $row['record'], true );
				}

				if ( array() !== $data ) {
					$items[] = self::item( 'parity', count( $items ), $data );
				}
			}

			foreach ( array( 'rows', 'problems' ) as $kind ) {
				foreach ( isset( $part[ $kind ] ) && is_array( $part[ $kind ] ) ? $part[ $kind ] : array() as $row ) {
					if ( ! is_array( $row ) ) {
						continue;
					}

					$split = self::parity_who_parts( $row, $person );

					if ( array() === $split['mine'] ) {
						continue;
					}

					$items[] = self::item(
						'parity',
						count( $items ),
						array(
							array( __( 'Email', 'wpcredits-program-manager' ), implode( ', ', $split['mine'] ), true ),
						)
					);
				}
			}
		}

		return $items;
	}

	/**
	 * Remove this person's personal values from `wpcpm_people_parity` while keeping the rest of the report and any
	 * switch guard evidence intact. Acquires the switch lock and then the fill lock, both before any person lock.
	 *
	 * **Found first, locked only then.** The person's values are looked for on the copy just read: a person the
	 * report holds nothing of is done without either lock, so a fill that holds its lock across its ticks does not
	 * hold up their erasure. Once something is found, the report is read again under both locks and blanked there.
	 *
	 * @param array $person The person.
	 * @param array $run    The erasure's answer.
	 * @return bool Whether erasure can continue.
	 */
	private static function erase_parity( array $person, array &$run ): bool {
		$peek = self::fresh_option( 'wpcpm_people_parity', array() );

		if ( ! is_array( $peek ) || empty( $peek['parts'] ) || ! is_array( $peek['parts'] ) || ! class_exists( 'WPCPM_People_Parity' ) ) {
			return true;
		}

		$peeked  = self::parity_person( $person, $peek );
		$touched = false;

		if ( self::parity_blanked( $peek, $peeked, $touched ) === $peek ) {
			return true;
		}

		$held = array();

		try {
			foreach ( array( 'wpcpm_people_switch', 'wpcpm_people_fill' ) as $lock ) {
				$token = WPCPM_Lock::take( $lock, 120 );

				if ( '' === $token ) {
					self::note_retained( $run, __( 'The saved comparison is being changed. Run the erasure again.', 'wpcredits-program-manager' ), true );

					return false;
				}

				$held[ $lock ] = $token;
			}

			$report = self::fresh_option( 'wpcpm_people_parity', array() );

			if ( ! is_array( $report ) || empty( $report['parts'] ) || ! is_array( $report['parts'] ) ) {
				return true;
			}

			$blocking_before  = self::parity_blocking_count( $report );
			$touched_blocking = false;
			$blanked          = self::parity_blanked( $report, $report === $peek ? $peeked : self::parity_person( $person, $report ), $touched_blocking );

			if ( self::parity_blocking_count( $blanked ) !== $blocking_before ) {
				self::note_retained( $run, __( 'A blocking row in the saved comparison could not be erased without changing the switch guard.', 'wpcredits-program-manager' ), true );

				return false;
			}

			if ( $blanked !== $report ) {
				if ( ! WPCPM_People_Parity::save( $blanked ) ) {
					self::note_retained( $run, __( 'The saved comparison could not be erased. Run the erasure again.', 'wpcredits-program-manager' ), true );

					return false;
				}

				$run['removed'] = true;

				if ( $touched_blocking && ( self::switch_in_progress() || ! WPCPM_People::on_site() ) ) {
					$run['messages'][] = __( 'A blocking row in the saved comparison was kept without personal values so the switch guard stays intact.', 'wpcredits-program-manager' );
				}
			}

			return true;
		} finally {
			foreach ( array_reverse( $held, true ) as $lock => $token ) {
				WPCPM_Lock::release( $lock, $token );
			}
		}
	}

	/**
	 * A stored parity report with this person's values blanked: each answer's sides that are theirs, and their
	 * addresses in each row's `who`. A row keeps `case`, `blocks`, `records` and `note`, so a blocking row stays
	 * blocking for the switch guard.
	 *
	 * @param array $report           The stored parity report, with `parts`.
	 * @param array $person           The person prepared by `parity_person()` for this report.
	 * @param bool  $touched_blocking Set to true when a blocking row's `who` changed.
	 * @return array The report, the same when nothing of the person is in it.
	 */
	private static function parity_blanked( array $report, array $person, &$touched_blocking ): array {
		foreach ( array_keys( $report['parts'] ) as $group ) {
			if ( isset( $report['parts'][ $group ]['answers'] ) && is_array( $report['parts'][ $group ]['answers'] ) ) {
				foreach ( $report['parts'][ $group ]['answers'] as $index => $row ) {
					foreach ( is_array( $row ) ? self::parity_personal_sides( $row, $person ) : array() as $side ) {
						if ( isset( $row[ $side ] ) && '' !== $row[ $side ] ) {
							$report['parts'][ $group ]['answers'][ $index ][ $side ] = '';
						}
					}
				}
			}

			foreach ( array( 'rows', 'problems' ) as $kind ) {
				if ( ! isset( $report['parts'][ $group ][ $kind ] ) || ! is_array( $report['parts'][ $group ][ $kind ] ) ) {
					continue;
				}

				foreach ( $report['parts'][ $group ][ $kind ] as $index => $row ) {
					if ( ! is_array( $row ) ) {
						continue;
					}

					$split = self::parity_who_parts( $row, $person );

					if ( array() === $split['mine'] ) {
						continue;
					}

					$report['parts'][ $group ][ $kind ][ $index ]['who'] = implode( ', ', $split['others'] );

					if ( ! empty( $row['blocks'] ) ) {
						$touched_blocking = true;
					}
				}
			}
		}

		return $report;
	}

	/**
	 * The record-keyed note channels for a person's enrollments and mentor records, leaving other flash channels alone:
	 * the typing a refused note, move, Make inactive or details save keeps on each card.
	 *
	 * @param array $person The person.
	 * @return string[] Channels.
	 */
	private static function note_channels( array $person ): array {
		if ( ! class_exists( 'WPCPM_Flash' ) ) {
			return array();
		}

		$channels = array();

		foreach ( array(
			'enrollments' => array( 'enrollment-note:', 'enrollment-move:', 'enrollment-details:' ),
			'mentors'     => array( 'mentor-note:', 'mentor-state:', 'mentor-details:' ),
		) as $kind => $prefixes ) {
			if ( empty( $person[ $kind ] ) || ! is_array( $person[ $kind ] ) ) {
				continue;
			}

			foreach ( self::row_keys_of( $person[ $kind ] ) as $key ) {
				foreach ( $prefixes as $prefix ) {
					$channels[] = WPCPM_Flash::KEPT_CHANNEL . $prefix . $key;
				}
			}
		}

		return array_values( array_unique( $channels ) );
	}

	/**
	 * Whether a record still has redraw note text waiting in any account's flash meta.
	 *
	 * @param array $record The record.
	 * @param bool  $mentor Whether it is a mentor record.
	 * @return bool
	 */
	private static function has_kept_notes( array $record, bool $mentor ): bool {
		$channels = self::note_channels(
			array(
				'enrollments' => $mentor ? array() : array( $record ),
				'mentors'     => $mentor ? array( $record ) : array(),
			)
		);

		if ( array() === $channels ) {
			return false;
		}

		foreach ( get_users(
			array(
				'meta_key' => WPCPM_Flash::META,
				'fields'   => 'ID',
			)
		) as $id ) {
			$pending = get_user_meta( (int) $id, WPCPM_Flash::META, true );

			if ( ! is_array( $pending ) ) {
				continue;
			}

			foreach ( $channels as $channel ) {
				if ( isset( $pending[ $channel ] ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Export unsaved note text kept for this person's records, without naming the holding account.
	 *
	 * @param array $person The person.
	 * @return array[] Export items.
	 */
	private static function kept_note_items( array $person ): array {
		$channels = self::note_channels( $person );

		if ( array() === $channels ) {
			return array();
		}

		$items = array();
		$ids   = array_map(
			'intval',
			(array) get_users(
				array(
					'meta_key' => WPCPM_Flash::META,
					'fields'   => 'ID',
				)
			)
		);
		sort( $ids );

		$labels = array(
			'note'   => __( 'Note', 'wpcredits-program-manager' ),
			'reason' => __( 'Reason', 'wpcredits-program-manager' ),
			'why'    => __( 'Reason', 'wpcredits-program-manager' ),
		);

		foreach ( $ids as $id ) {
			$pending = get_user_meta( $id, WPCPM_Flash::META, true );

			if ( ! is_array( $pending ) ) {
				continue;
			}

			foreach ( $channels as $channel ) {
				if ( ! isset( $pending[ $channel ]['values'] ) || ! is_array( $pending[ $channel ]['values'] ) ) {
					continue;
				}

				$rows = array();

				foreach ( $labels as $field => $label ) {
					if ( isset( $pending[ $channel ]['values'][ $field ] ) && '' !== self::text( $pending[ $channel ]['values'][ $field ] ) ) {
						$rows[] = array( $label, $pending[ $channel ]['values'][ $field ], true );
					}
				}

				if ( array() !== $rows ) {
					$items[] = self::item( 'kept-notes', count( $items ), $rows );
				}
			}
		}

		return $items;
	}

	/**
	 * Remove record-keyed redraw notes from every account that holds them, leaving all other flash channels intact.
	 * Compares the prior value when writing and verifies the channels are gone after writing; a refusal leaves the
	 * record intact for retry.
	 *
	 * @param array $person The person.
	 * @param array $run    The erasure's answer.
	 * @return bool Whether every targeted channel is gone.
	 */
	private static function kept_notes( array $person, array &$run ): bool {
		$channels = self::note_channels( $person );

		if ( array() === $channels ) {
			return true;
		}

		foreach ( get_users(
			array(
				'meta_key' => WPCPM_Flash::META,
				'fields'   => 'ID',
			)
		) as $id ) {
			$user_id = (int) $id;
			$pending = get_user_meta( $user_id, WPCPM_Flash::META, true );

			if ( ! is_array( $pending ) ) {
				continue;
			}

			$left = $pending;

			foreach ( $channels as $channel ) {
				unset( $left[ $channel ] );
			}

			if ( $left === $pending ) {
				continue;
			}

			if ( array() === $left ) {
				delete_user_meta( $user_id, WPCPM_Flash::META, wp_slash( $pending ) );
			} else {
				update_user_meta( $user_id, WPCPM_Flash::META, wp_slash( $left ), $pending );
			}

			wp_cache_delete( $user_id, 'user_meta' );
			$after = get_user_meta( $user_id, WPCPM_Flash::META, true );

			if ( is_array( $after ) ) {
				foreach ( $channels as $channel ) {
					if ( isset( $after[ $channel ] ) ) {
						self::note_retained( $run, self::changing(), true );

						return false;
					}
				}
			}

			$run['removed'] = true;
		}

		return true;
	}

	/**
	 * The mentor applications that are the person's: every one stored under the hash of the address, at any status,
	 * and the one a mentor record of the person names, each once, in post ID order. The database finds a hash without
	 * regard to letter case, so each one found is read again and kept only when it holds the address's own hash.
	 *
	 * @param array $person A person of `person()`.
	 * @return WP_Post[]
	 */
	private static function applications_of( array $person ): array {
		if ( '' === $person['email'] || ! class_exists( 'WPCPM_Mentor_Application' ) ) {
			return array();
		}

		$hash  = WPCPM_Mentor_Application::email_hash( $person['email'] );
		$found = array();

		foreach ( (array) get_posts(
			array(
				'post_type'   => WPCPM_Mentor_Application::POST_TYPE,
				'post_status' => 'any',
				'fields'      => 'ids',
				'numberposts' => -1,
				'orderby'     => 'ID',
				'order'       => 'ASC',
				'meta_key'    => WPCPM_Mentor_Application::META_EMAIL,
				'meta_value'  => $hash,
			)
		) as $id ) {
			if ( (string) get_post_meta( (int) $id, WPCPM_Mentor_Application::META_EMAIL, true ) === $hash ) {
				$found[ (int) $id ] = true;
			}
		}

		foreach ( self::named_applications( $person ) as $id ) {
			$found[ $id ] = true;
		}

		ksort( $found );

		$posts = array();

		foreach ( array_keys( $found ) as $id ) {
			$post = WPCPM_Mentor_Application::application( $id );

			if ( null !== $post ) {
				$posts[] = $post;
			}
		}

		return $posts;
	}

	/**
	 * The applications the person's mentor records name, whoever sent them.
	 *
	 * @param array $person A person of `person()`.
	 * @return int[]
	 */
	private static function named_applications( array $person ): array {
		$ids = array();

		foreach ( $person['mentors'] as $record ) {
			$id = isset( $record['application'] ) && is_scalar( $record['application'] ) ? (int) $record['application'] : 0;

			if ( $id > 0 ) {
				$ids[ $id ] = $id;
			}
		}

		return array_values( $ids );
	}

	/**
	 * An application's state in its words, as the queue says it, else as it is kept.
	 *
	 * @param mixed $state An application's state.
	 * @return string
	 */
	private static function application_state( $state ): string {
		$state = is_scalar( $state ) ? (string) $state : '';

		switch ( $state ) {
			case WPCPM_Mentor_Application::STATE_NEW:
			case WPCPM_Mentor_Application::STATE_HELD:
				return __( 'Waiting', 'wpcredits-program-manager' );
			case WPCPM_Mentor_Application::STATE_INFO:
				return __( 'Asked for more information', 'wpcredits-program-manager' );
			case WPCPM_Mentor_Application::STATE_SECOND:
				return __( 'Second opinion', 'wpcredits-program-manager' );
			case WPCPM_Mentor_Application::STATE_SELECTED:
				return __( 'Selected (course pending)', 'wpcredits-program-manager' );
			case WPCPM_Mentor_Application::STATE_ACTIVE:
				return __( 'Activated', 'wpcredits-program-manager' );
			case WPCPM_Mentor_Application::STATE_LAPSED:
				return __( 'Lapsed', 'wpcredits-program-manager' );
			case WPCPM_Mentor_Application::STATE_SPAM:
				return __( 'Spam', 'wpcredits-program-manager' );
			case WPCPM_Mentor_Application::STATE_DECLINED:
				return __( 'Declined', 'wpcredits-program-manager' );
		}

		return $state;
	}

	/**
	 * The words of each question of the application form, by its key.
	 *
	 * @return string[]
	 */
	private static function application_labels(): array {
		$labels = array();

		if ( ! class_exists( 'WPCPM_Mentor_Application_Form' ) ) {
			return $labels;
		}

		foreach ( (array) WPCPM_Mentor_Application_Form::fields() as $key => $spec ) {
			if ( is_array( $spec ) && isset( $spec['label'] ) && is_scalar( $spec['label'] ) && '' !== trim( (string) $spec['label'] ) ) {
				$labels[ (string) $key ] = trim( (string) $spec['label'] );
			}
		}

		return $labels;
	}

	/**
	 * An answer of an application as text: a tick is Yes, a list is joined by commas, an empty one is ''.
	 *
	 * @param mixed $value An answer, as the form keeps it.
	 * @return string
	 */
	private static function answer_words( $value ): string {
		if ( true === $value ) {
			return __( 'Yes', 'wpcredits-program-manager' );
		}

		if ( is_array( $value ) ) {
			$not_empty = static function ( $piece ) {
				return '' !== (string) $piece;
			};

			return implode( ', ', array_filter( array_map( array( __CLASS__, 'answer_words' ), $value ), $not_empty ) );
		}

		return self::text( $value );
	}

	/**
	 * The person's mentor applications, each with its answers, then the history of each, one item for each row.
	 *
	 * @param array $person A person of `person()`.
	 * @return array[] WordPress's items.
	 */
	private static function application_items( array $person ): array {
		$posts   = self::applications_of( $person );
		$labels  = array() !== $posts ? self::application_labels() : array();
		$items   = array();
		$history = array();

		foreach ( $posts as $post ) {
			$reference = WPCPM_Mentor_Application::reference_of( $post );
			$rows      = array(
				array( __( 'Reference', 'wpcredits-program-manager' ), $reference, true ),
				array( __( 'Sent on', 'wpcredits-program-manager' ), self::utc( self::gmt_minute( $post->post_date_gmt ) ) ),
				array( __( 'State', 'wpcredits-program-manager' ), self::application_state( WPCPM_Mentor_Application::state_of( $post ) ), true ),
			);

			foreach ( WPCPM_Mentor_Application::fields_of( $post ) as $key => $value ) {
				$rows[] = array( isset( $labels[ (string) $key ] ) ? $labels[ (string) $key ] : (string) $key, self::answer_words( $value ), true );
			}

			$items[] = self::item( 'applications', (int) $post->ID, $rows );

			foreach ( array_values( WPCPM_Mentor_Application::events( (int) $post->ID ) ) as $index => $event ) {
				$history[] = self::item(
					'application-history',
					(int) $post->ID . '-' . ( $index + 1 ),
					array(
						array( __( 'Reference', 'wpcredits-program-manager' ), $reference, true ),
						array( __( 'When', 'wpcredits-program-manager' ), $event['at'] > 0 ? self::utc( gmdate( 'Y-m-d H:i', $event['at'] ) ) : '' ),
						array( __( 'What', 'wpcredits-program-manager' ), $event['event'], true ),
						array( __( 'Note', 'wpcredits-program-manager' ), $event['note'], true ),
					)
				);
			}
		}

		return array_merge( $items, $history );
	}

	/**
	 * Every school's import list, by post ID, at any status.
	 *
	 * @return int[]
	 */
	private static function batch_ids(): array {
		return array_map(
			'intval',
			(array) get_posts(
				array(
					'post_type'   => WPCPM_Institution_Import::POST_TYPE,
					'post_status' => 'any',
					'fields'      => 'ids',
					'numberposts' => -1,
					'orderby'     => 'ID',
					'order'       => 'ASC',
				)
			)
		);
	}

	/**
	 * A cell of a list's row as text, trimmed, or ''.
	 *
	 * @param mixed  $row A row of a list.
	 * @param string $key The cell.
	 * @return string
	 */
	private static function cell( $row, $key ): string {
		return is_array( $row ) && isset( $row[ $key ] ) && is_scalar( $row[ $key ] ) ? trim( (string) $row[ $key ] ) : '';
	}

	/**
	 * Whether a row of a list is the person's: its address key, else its address, trimmed and lower-cased, is the
	 * address exactly, or its address is, or it is the row of an enrollment of the person: its `record_id`, or the
	 * record its `detail` names, is the key of one. A school's list made the enrollment from that row, or a later list
	 * found the student already on the roster, so the row holds the person's name, address and answers whichever
	 * address the person is asked about.
	 *
	 * @param mixed    $row     A row of a list.
	 * @param string   $address The address, cleaned.
	 * @param string[] $keys    The keys of the person's enrollments.
	 * @return bool
	 */
	private static function list_holds( $row, $address, array $keys = array() ): bool {
		return self::holds_address( $row, $address ) || self::names_record( $row, $keys );
	}

	/**
	 * Whether a row of a list is at the address: its address, or its address's key, is exactly it.
	 *
	 * @param mixed  $row     A row of a list.
	 * @param string $address The address, cleaned.
	 * @return bool
	 */
	private static function holds_address( $row, $address ): bool {
		$key = strtolower( self::cell( $row, 'email_key' ) );
		$own = strtolower( self::cell( $row, 'email' ) );

		return '' !== $address && ( ( '' !== $key ? $key : $own ) === $address || $own === $address );
	}

	/**
	 * Whether a row of a list is the row of one of the enrollments: its `record_id`, or the record its `detail` names,
	 * is one of the keys.
	 *
	 * @param mixed    $row  A row of a list.
	 * @param string[] $keys The keys of the enrollments.
	 * @return bool
	 */
	private static function names_record( $row, array $keys ): bool {
		if ( array() === $keys || ! is_array( $row ) ) {
			return false;
		}

		$detail = isset( $row['detail'] ) && is_array( $row['detail'] ) ? $row['detail'] : array();

		return in_array( self::cell( $row, 'record_id' ), $keys, true ) || in_array( self::cell( $detail, 'record' ), $keys, true );
	}

	/**
	 * A row of a list erased: what the person gave is blank and the name reads "Erased"; the state, the line, the
	 * tutor, the reasons, the verdict and the record are kept, so a request's drawing stays whole.
	 *
	 * @param array $row A row of a list.
	 * @return array
	 */
	private static function blanked_row( array $row ): array {
		return array_merge(
			$row,
			array(
				'name'           => self::ERASED_ENROLLMENT['name'],
				'email'          => '',
				'email_key'      => '',
				'profile'        => '',
				'handle'         => '',
				'field_of_study' => '',
				'detail'         => array(),
			)
		);
	}

	/**
	 * The sentence for a list that holds the person's address and has not finished importing.
	 *
	 * @return string
	 */
	private static function list_wait(): string {
		return __( 'A school\'s list that holds this address has not finished importing, so it was left as it is. Run the erasure again once it has finished.', 'wpcredits-program-manager' );
	}

	/**
	 * The sentence for a list that has not finished importing and names the person only by a record, not by their
	 * address.
	 *
	 * @param string $school The school's name.
	 * @param string $made   The day the list was made.
	 * @return string
	 */
	private static function list_names( $school, $made ): string {
		/* translators: 1: a school's name, 2: a date, as "2026-12-02". */
		return sprintf( __( 'A list of students for %1$s made on %2$s still names this person and has not finished importing. Finish or remove that list, then erase this person\'s data again.', 'wpcredits-program-manager' ), $school, $made );
	}

	/**
	 * The sentence for an enrollment kept because a list that has not finished importing still names it.
	 *
	 * @param string $school The school's name.
	 * @param string $made   The day the list was made.
	 * @return string
	 */
	private static function list_hold( $school, $made ): string {
		/* translators: 1: a school's name, 2: a date, as "2026-12-02". */
		return sprintf( __( 'This student\'s enrollment at %1$s was kept because a list of students made on %2$s still names it. Finish or remove that list, then erase this person\'s data again.', 'wpcredits-program-manager' ), $school, $made );
	}

	/**
	 * The sentence for a list that has not changed for longer than the staged lists are kept: it holds nothing back.
	 *
	 * @param string $school The school's name.
	 * @param string $made   The day the list was made.
	 * @return string
	 */
	private static function list_stale( $school, $made ): string {
		/* translators: 1: a school's name, 2: a date, as "2026-12-02". */
		return sprintf( __( 'A list of students for %1$s made on %2$s has not changed for more than seven days. Names in it were not erased. Finish or remove that list.', 'wpcredits-program-manager' ), $school, $made );
	}

	/**
	 * A list's school by its name, else "a school": a record's key is not a name.
	 *
	 * @param string $record_id The school's record.
	 * @return string
	 */
	private static function school_words( $record_id ): string {
		$record_id = trim( (string) $record_id );
		$name      = self::institution_name( $record_id );

		return '' !== $name ? $name : __( 'a school', 'wpcredits-program-manager' );
	}

	/**
	 * The day a list was made, as "2026-12-02", or ''.
	 *
	 * @param int $id The list.
	 * @return string
	 */
	private static function made_on( $id ): string {
		$post = get_post( (int) $id );

		return $post instanceof WP_Post ? substr( self::gmt_minute( $post->post_date_gmt ), 0, 10 ) : '';
	}

	/**
	 * Whether a list that has not finished importing has not changed for more than the days the staged lists are kept:
	 * its newest time is its date, its last change, the day it settled or, on the site only (it is written only there),
	 * the day it was confirmed.
	 *
	 * @param int $id The list.
	 * @return bool
	 */
	private static function is_stale( $id ): bool {
		$id    = (int) $id;
		$post  = get_post( $id );
		$times = array( (int) get_post_meta( $id, WPCPM_Institution_Import::META_SETTLED_AT, true ) );

		// The day a list was confirmed is written on the site only, so it counts there only.
		if ( class_exists( 'WPCPM_Institution_Create' ) ) {
			$times[] = (int) get_post_meta( $id, WPCPM_Institution_Create::META_CONFIRMED_AT, true );
		}

		if ( $post instanceof WP_Post ) {
			foreach ( array( $post->post_date_gmt, $post->post_modified_gmt ) as $gmt ) {
				$time    = is_string( $gmt ) && '' !== $gmt && '0000-00-00 00:00:00' !== $gmt ? strtotime( $gmt . ' UTC' ) : false;
				$times[] = false === $time ? 0 : (int) $time;
			}
		}

		return max( $times ) < time() - WPCPM_Institution_Import::KEEP_STAGED_DAYS * DAY_IN_SECONDS;
	}

	/**
	 * What the lists that have not finished importing name: for each, its school, the day it was made, whether it has
	 * gone stale, the resembling names (`near`) by name, and the keys of enrollments (a row's `record_id`, or the
	 * record its `detail` names). Each list's state is read afresh before its rows; a finished list's rows are not read.
	 *
	 * @param int[] $ids The lists.
	 * @return array[] Each `id`, `school`, `stale`, `names` (as keys) and `keys` (as keys).
	 */
	private static function importing_names( array $ids ): array {
		$held = array();

		if ( ! class_exists( 'WPCPM_Institution_Import' ) ) {
			return $held;
		}

		foreach ( $ids as $id ) {
			wp_cache_delete( (int) $id, 'post_meta' );

			if ( self::list_settled( get_post_meta( (int) $id, WPCPM_Institution_Import::META_STATE, true ) ) ) {
				continue;
			}

			$batch = WPCPM_Institution_Import::batch( $id );

			if ( null === $batch || self::list_settled( $batch['state'] ) ) {
				continue;
			}

			$list = array(
				'id'     => (int) $id,
				'school' => trim( (string) $batch['institution'] ),
				'stale'  => self::is_stale( $id ),
				'names'  => array(),
				'keys'   => array(),
			);

			foreach ( $batch['rows'] as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}

				$detail = isset( $row['detail'] ) && is_array( $row['detail'] ) ? $row['detail'] : array();
				$near   = self::cell( $detail, 'near' );

				if ( '' !== $near ) {
					$list['names'][ $near ] = true;
				}

				foreach ( array( self::cell( $row, 'record_id' ), self::cell( $detail, 'record' ) ) as $key ) {
					if ( '' !== $key ) {
						$list['keys'][ $key ] = true;
					}
				}
			}

			$held[] = $list;
		}

		return $held;
	}

	/**
	 * Whether a list that has not finished importing keeps an enrollment not erased yet, because it names it by one of
	 * its keys or by its name as a resembling name in a list of its school. Only the enrollment is kept, counted as
	 * retained with the sentence that says why; the call goes on. A list that has gone stale keeps nothing and is said.
	 *
	 * @param array $held   `importing_names()`.
	 * @param array $record An enrollment, as `WPCPM_Enrollments::get()` reads it.
	 * @param array $run    The call's answer so far.
	 * @return bool Whether the enrollment is kept.
	 */
	private static function kept_by_list( array $held, array $record, array &$run ): bool {
		if ( self::is_erased( $record ) ) {
			return false;
		}

		$name   = self::cell( $record, 'name' );
		$school = self::cell( $record, 'institution' );
		$keys   = self::row_keys_of( array( $record ) );
		$kept   = false;

		foreach ( $held as $list ) {
			$names = '' !== $name && $list['school'] === $school && isset( $list['names'][ $name ] );

			if ( ! $names && array() === array_intersect_key( $list['keys'], array_flip( $keys ) ) ) {
				continue;
			}

			if ( $list['stale'] ) {
				self::note_retained( $run, self::list_stale( self::school_words( $list['school'] ), self::made_on( $list['id'] ) ) );

				continue;
			}

			$run['told'][ $list['id'] ] = true;

			if ( ! $kept ) {
				self::note_retained( $run, self::list_hold( self::school_words( '' !== $school ? $school : $list['school'] ), self::made_on( $list['id'] ) ) );
			}

			$kept = true;
		}

		return $kept;
	}

	/**
	 * Whether a list has finished, so its rows may be written: it is done or blocked.
	 *
	 * @param mixed $state A list's state.
	 * @return bool
	 */
	private static function list_settled( $state ): bool {
		return in_array( $state, array( WPCPM_Institution_Import::STATE_DONE, WPCPM_Institution_Import::STATE_BLOCKED ), true );
	}

	/**
	 * The person's rows in the schools' lists, each in its own item, in list order: the school, the day the list was
	 * sent, the line and what the person gave. Never the tutor, a reason or what a row resembles.
	 *
	 * @param array $person A person of `person()`.
	 * @return array[] WordPress's items.
	 */
	private static function list_items( array $person ): array {
		$items = array();

		if ( '' === $person['email'] || ! class_exists( 'WPCPM_Institution_Import' ) ) {
			return $items;
		}

		$keys = self::row_keys_of( $person['enrollments'] );

		foreach ( self::batch_ids() as $id ) {
			$batch = WPCPM_Institution_Import::batch( $id );

			if ( null === $batch ) {
				continue;
			}

			$post   = get_post( $id );
			$school = self::institution_name( $batch['institution'] );
			$school = '' !== $school ? $school : $batch['institution'];
			$sent   = $post instanceof WP_Post ? self::utc( self::gmt_minute( $post->post_date_gmt ) ) : '';

			foreach ( array_values( $batch['rows'] ) as $index => $row ) {
				if ( ! self::list_holds( $row, $person['email'], $keys ) ) {
					continue;
				}

				$line    = '' !== self::cell( $row, 'line' ) ? self::cell( $row, 'line' ) : (string) ( $index + 1 );
				$items[] = self::item(
					'lists',
					$id . '-' . $line,
					array(
						array( __( 'School', 'wpcredits-program-manager' ), $school, true ),
						array( __( 'Sent on', 'wpcredits-program-manager' ), $sent ),
						array( __( 'Line', 'wpcredits-program-manager' ), $line ),
						array( __( 'Name', 'wpcredits-program-manager' ), self::cell( $row, 'name' ), true ),
						array( __( 'Email address', 'wpcredits-program-manager' ), self::cell( $row, 'email' ), true ),
						array( __( 'WordPress.org profile', 'wpcredits-program-manager' ), self::cell( $row, 'profile' ), true ),
						array( __( 'Field of study', 'wpcredits-program-manager' ), self::cell( $row, 'field_of_study' ), true ),
					)
				);
			}
		}

		return $items;
	}

	/**
	 * The person's mentor applications deleted for good, each by its own store, which keeps what it counted for the
	 * feed and a line of the log. Each is taken under its own lock, not waiting, and read again under it; one whose
	 * lock is held, or which WordPress will not delete, is left whole and said, for the next erasure. An application
	 * of any state goes.
	 *
	 * @param array $person A person of `person()`.
	 * @param array $run    The call's answer so far.
	 */
	private static function erase_applications( array $person, array &$run ): void {
		if ( '' === $person['email'] ) {
			return;
		}

		if ( ! class_exists( 'WPCPM_Mentor_Application' ) ) {
			self::note_retained( $run, self::changing() );

			return;
		}

		$hash  = WPCPM_Mentor_Application::email_hash( $person['email'] );
		$named = self::named_applications( $person );

		foreach ( self::applications_of( $person ) as $post ) {
			self::erase_application( (int) $post->ID, $hash, $named, $run, false );
		}
	}

	/**
	 * The applications a mentor record names deleted, each as `erase_application()` does, and held back for the next
	 * erasure when one is left.
	 *
	 * @param array $record The mentor record, as `WPCPM_Mentor_Records::get()` reads it.
	 * @param array $run    The call's answer so far.
	 * @return bool False when an application was left.
	 */
	private static function erase_named_applications( array $record, array &$run ): bool {
		$named = self::named_applications( array( 'mentors' => array( $record ) ) );

		if ( array() === $named ) {
			return true;
		}

		if ( ! class_exists( 'WPCPM_Mentor_Application' ) ) {
			self::note_retained( $run, self::changing(), true );

			return false;
		}

		$whole = true;

		foreach ( $named as $id ) {
			$whole = self::erase_application( $id, '', $named, $run, true ) && $whole;
		}

		return $whole;
	}

	/**
	 * One mentor application deleted for good, under its own lock, not waiting, read again under it: one whose lock is
	 * held, or which WordPress will not delete, is left whole and said.
	 *
	 * @param int    $id    The application's post.
	 * @param string $hash  `WPCPM_Mentor_Application::email_hash()` of the address.
	 * @param int[]  $named The applications a mentor record of the person names.
	 * @param array  $run   The call's answer so far.
	 * @param bool   $again Whether what is left holds back the rest of the erasure, as a record left does.
	 * @return bool False when the application was left.
	 */
	private static function erase_application( $id, $hash, array $named, array &$run, $again ): bool {
		$lock  = WPCPM_Mentor_Application::lock_name( $id );
		$token = WPCPM_Lock::take( $lock, WPCPM_Mentor_Application::LOCK_TTL );

		if ( '' === $token ) {
			self::note_retained( $run, self::changing(), $again );

			return false;
		}

		try {
			WPCPM_Mentor_Application::forget_cached( $id );

			$fresh = WPCPM_Mentor_Application::application( $id );

			// One another request deleted, or one that is not the person's under the lock, is not touched.
			if ( null === $fresh || ( ! in_array( $id, $named, true ) && (string) get_post_meta( $id, WPCPM_Mentor_Application::META_EMAIL, true ) !== $hash ) ) {
				return true;
			}

			if ( WPCPM_Mentor_Application::forget( $fresh, 0, (int) get_current_user_id() ) && null === get_post( $id ) ) {
				$run['removed'] = true;

				return true;
			}

			self::note_retained( $run, self::changing(), $again );

			return false;
		} finally {
			WPCPM_Lock::release( $lock, $token );
		}
	}

	/**
	 * The person's rows in the schools' lists erased. A list still staged or being created that holds the address is
	 * left as it is and said, for the next erasure: it ends by itself. In every list at `done` or `blocked`, first a
	 * resembling name held by another row, of a person's name about to be erased, is blanked (so a stop between the
	 * two leaves the names to be found again), then each row of the person is blanked to "Erased", its state, line,
	 * reasons and record kept so a request's drawing stays whole. The rows are written back whole, only when
	 * something changed, and read again after each write. A list is never deleted here. A row is the person's when it
	 * is at the address or is the row of one of their enrollments (its `record_id`, or the record its `detail` names).
	 *
	 * @param array    $person A person of `person()`.
	 * @param string[] $keys   The keys of the person's enrollments.
	 * @param array    $run    The call's answer so far.
	 */
	private static function erase_lists( array $person, array $keys, array &$run ): void {
		$address = $person['email'];

		if ( '' === $address ) {
			return;
		}

		if ( ! class_exists( 'WPCPM_Institution_Import' ) ) {
			self::note_retained( $run, self::changing() );

			return;
		}

		$settled = array();
		$names   = array();
		$waiting = false;

		foreach ( self::batch_ids() as $id ) {
			$batch = WPCPM_Institution_Import::batch( $id );

			if ( null === $batch ) {
				continue;
			}

			$mine = false;
			$at   = false;

			foreach ( $batch['rows'] as $row ) {
				if ( self::list_holds( $row, $address, $keys ) ) {
					$mine = true;
					$at   = $at || self::holds_address( $row, $address );
					$name = self::cell( $row, 'name' );

					if ( self::list_settled( $batch['state'] ) && '' !== $name && self::ERASED_ENROLLMENT['name'] !== $name ) {
						$names[ $name ][ trim( (string) $batch['institution'] ) ] = true;
					}
				}
			}

			if ( self::list_settled( $batch['state'] ) ) {
				$settled[] = $id;
			} elseif ( $mine && self::is_stale( $id ) ) {
				self::note_retained( $run, self::list_stale( self::school_words( $batch['institution'] ), self::made_on( $id ) ) );
			} elseif ( $mine && empty( $run['told'][ $id ] ) ) {
				if ( $at ) {
					$waiting = true;
				} else {
					self::note_retained( $run, self::list_names( self::school_words( $batch['institution'] ), self::made_on( $id ) ) );
				}
			}
		}

		if ( $waiting ) {
			self::note_retained( $run, self::list_wait() );
		}

		// A resembling name goes before the row it resembles, whole: it is found by that row's name.
		if ( ! self::unname_lists( $settled, $names, array(), $run ) ) {
			return;
		}

		foreach ( $settled as $id ) {
			$batch = self::settled_list( $id );

			if ( null === $batch ) {
				continue;
			}

			$rows    = $batch['rows'];
			$changed = false;

			foreach ( $rows as $index => $row ) {
				if ( self::list_holds( $row, $address, $keys ) ) {
					$rows[ $index ] = self::blanked_row( $row );
					$changed        = true;
				}
			}

			if ( $changed ) {
				self::write_rows( $id, $rows, $run );
			}
		}
	}

	/**
	 * Names taken out of the other rows of the lists that have finished: a resembling name (`near`) that is one of the
	 * names, in a list of a school the name is of, and the row of an enrollment whose key is one of the keys (its
	 * `record_id`, or the record its `detail` names), which is blanked whole. Each list is read afresh
	 * and written back whole only when something changed, read again after the write.
	 *
	 * @param int[]    $ids   The lists.
	 * @param array    $names The names, each with the schools whose lists it goes from, as keys.
	 * @param string[] $keys  The keys of the enrollments the rows may name.
	 * @param array    $run   The call's answer so far.
	 * @return bool False when a write was refused or did not hold.
	 */
	private static function unname_lists( array $ids, array $names, array $keys, array &$run ): bool {
		if ( array() === $names || ! class_exists( 'WPCPM_Institution_Import' ) ) {
			return true;
		}

		foreach ( $ids as $id ) {
			$batch = self::settled_list( $id );

			if ( null === $batch ) {
				continue;
			}

			$rows    = $batch['rows'];
			$changed = false;
			$school  = trim( (string) $batch['institution'] );

			foreach ( $rows as $index => $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}

				// The row of an enrollment about to be erased is the person's own: it goes whole, now, while the key is
				// there to find it.
				if ( self::names_record( $row, $keys ) ) {
					$rows[ $index ] = self::blanked_row( $row );
					$changed        = true;

					continue;
				}

				if ( isset( $row['detail'] ) && is_array( $row['detail'] ) && isset( $row['detail']['near'] ) && is_string( $row['detail']['near'] ) && isset( $names[ trim( $row['detail']['near'] ) ][ $school ] ) ) {
					$rows[ $index ]['detail']['near'] = '';
					$changed                          = true;
				}
			}

			if ( $changed && ! self::write_rows( $id, $rows, $run ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * One list read afresh, past this request's copy of its meta, when it has finished.
	 *
	 * @param int $id The list.
	 * @return array|null The list as the import reads it, or null for one that is gone or has not finished.
	 */
	private static function settled_list( $id ) {
		wp_cache_delete( (int) $id, 'post_meta' );

		$batch = WPCPM_Institution_Import::batch( $id );

		return null !== $batch && self::list_settled( $batch['state'] ) ? $batch : null;
	}

	/**
	 * A list's rows written back whole, and read again: one WordPress refused is said, and waits for the next erasure.
	 *
	 * @param int   $id   The list.
	 * @param array $rows Its rows.
	 * @param array $run  The call's answer so far.
	 * @return bool Whether the rows are there.
	 */
	private static function write_rows( $id, array $rows, array &$run ): bool {
		update_post_meta( $id, WPCPM_Institution_Import::META_ROWS, wp_slash( $rows ) );
		wp_cache_delete( (int) $id, 'post_meta' );

		$back = WPCPM_Institution_Import::batch( $id );

		if ( null !== $back && $back['rows'] === $rows ) {
			$run['removed'] = true;

			return true;
		}

		self::note_retained( $run, self::changing(), true );

		return false;
	}

	/**
	 * What a mentor wrote about the person's enrollments and the calls they were on, after the registrations: the
	 * notes first, oldest first, then the calls, soonest first. A note holds the person's own key and no other
	 * student's, never its author; a call holds its time and, for a one-to-one call, the zone and the topic of the
	 * student who booked it. A Need help? note is the person's own words and is exported by the student questions'
	 * tool, so it is left out here.
	 *
	 * @param array $person A person of `person()`.
	 * @return array[] WordPress's items.
	 */
	private static function mentoring_items( array $person ): array {
		$keys  = self::keys_of( $person['enrollments'] );
		$items = array();

		if ( ! self::mentoring_loaded() ) {
			return $items;
		}

		foreach ( self::notes_of( $keys ) as $note ) {
			if ( WPCPM_Mentor_Notes::SOURCE_NEED_HELP === sanitize_key( (string) get_post_meta( $note->ID, WPCPM_Mentor_Notes::META_SOURCE, true ) ) ) {
				continue;
			}

			$items[] = self::item(
				'mentor-notes',
				(int) $note->ID,
				array(
					array( __( 'About', 'wpcredits-program-manager' ), array_values( array_intersect( self::meta_rows( $note->ID, WPCPM_Mentor_Notes::META_STUDENT ), $keys ) ), true ),
					array( __( 'Written on', 'wpcredits-program-manager' ), self::utc( self::gmt_minute( $note->post_date_gmt ) ) ),
					array( __( 'Note', 'wpcredits-program-manager' ), wp_specialchars_decode( (string) $note->post_content, ENT_QUOTES ), true ),
				)
			);
		}

		foreach ( self::calls_of( $keys, (int) $person['user_id'] ) as $call ) {
			$facts = WPCPM_Mentor_Calls::details( $call );
			$rows  = array(
				array( __( 'Kind', 'wpcredits-program-manager' ), $facts['is_group'] ? __( 'Group session', 'wpcredits-program-manager' ) : __( 'Call', 'wpcredits-program-manager' ) ),
				array( __( 'Starts', 'wpcredits-program-manager' ), $facts['start'] > 0 ? self::utc( gmdate( 'Y-m-d H:i', $facts['start'] ) ) : '' ),
				array( __( 'Ends', 'wpcredits-program-manager' ), $facts['end'] > 0 ? self::utc( gmdate( 'Y-m-d H:i', $facts['end'] ) ) : '' ),
			);

			// A session's zone and topic are its mentor's and the other students', not the person's.
			if ( ! $facts['is_group'] ) {
				$rows[] = array( __( 'Time zone', 'wpcredits-program-manager' ), $facts['zone'] );
				$rows[] = array( __( 'Topic', 'wpcredits-program-manager' ), wp_specialchars_decode( (string) $facts['topic'], ENT_QUOTES ), true );
			}

			$rows[]  = array( __( 'State', 'wpcredits-program-manager' ), 'trash' === $call->post_status ? __( 'Canceled', 'wpcredits-program-manager' ) : __( 'Booked', 'wpcredits-program-manager' ) );
			$items[] = self::item( 'calls', (int) $call->ID, $rows );
		}

		return $items;
	}

	/**
	 * Whether the mentors' notes and calls are loaded: the plugin loads both. The export of a context that loads the
	 * privacy class alone leaves both groups out; its erasure leaves the enrollment whole, since it cannot tell what is
	 * left.
	 *
	 * @return bool
	 */
	private static function mentoring_loaded(): bool {
		return class_exists( 'WPCPM_Mentor_Notes' ) && class_exists( 'WPCPM_Mentor_Calls' );
	}

	/**
	 * The keys of some enrollments, trimmed, each once.
	 *
	 * @param array[] $records Enrollments, as `WPCPM_Enrollments::get()` reads them.
	 * @return string[]
	 */
	private static function keys_of( array $records ): array {
		$keys = array();

		foreach ( $records as $record ) {
			$key = isset( $record['key'] ) && is_string( $record['key'] ) ? trim( $record['key'] ) : '';

			if ( '' !== $key ) {
				$keys[ $key ] = $key;
			}
		}

		return array_values( $keys );
	}

	/**
	 * The keys a list's rows name an enrollment by: its own key, and the Students and Reports records it is kept under
	 * in the base, trimmed, each once. A list made before the site kept the record names the student by one of those.
	 *
	 * @param array[] $records Enrollments, as `WPCPM_Enrollments::get()` reads them.
	 * @return string[]
	 */
	private static function row_keys_of( array $records ): array {
		$keys = array();

		foreach ( $records as $record ) {
			$airtable = isset( $record['airtable'] ) && is_array( $record['airtable'] ) ? $record['airtable'] : array();

			foreach ( array( isset( $record['key'] ) ? $record['key'] : '', isset( $airtable['students'] ) ? $airtable['students'] : '', isset( $airtable['reports'] ) ? $airtable['reports'] : '' ) as $key ) {
				$key = is_string( $key ) ? trim( $key ) : '';

				if ( '' !== $key ) {
					$keys[ $key ] = $key;
				}
			}
		}

		return array_values( $keys );
	}

	/**
	 * The rows of a post's meta key, as text, trimmed, each once, none empty.
	 *
	 * @param int    $post_id The post.
	 * @param string $key     The meta key.
	 * @return string[]
	 */
	private static function meta_rows( $post_id, $key ): array {
		$rows = array();

		foreach ( (array) get_post_meta( (int) $post_id, $key, false ) as $row ) {
			$row = is_scalar( $row ) ? trim( (string) $row ) : '';

			if ( '' !== $row && ! in_array( $row, $rows, true ) ) {
				$rows[] = $row;
			}
		}

		return $rows;
	}

	/**
	 * A time kept in UTC as the minute it is, or '' when the post has none.
	 *
	 * @param mixed $gmt A `post_date_gmt`.
	 * @return string `Y-m-d H:i`.
	 */
	private static function gmt_minute( $gmt ): string {
		$time = is_string( $gmt ) && '' !== $gmt && '0000-00-00 00:00:00' !== $gmt ? strtotime( $gmt . ' UTC' ) : false;

		return false === $time ? '' : gmdate( 'Y-m-d H:i', $time );
	}

	/**
	 * The mentors' notes whose students include one of the enrollment keys, oldest first. The database compares
	 * without regard to letter case or accents, so each note found is read again and kept only when one of its rows
	 * is one of the keys exactly, after `trim()`. Read afresh: the query past WordPress's copy of its answer, and each
	 * note's rows past this request's copy of its meta, so a row another request wrote is seen.
	 *
	 * @param string[] $keys Enrollment keys, trimmed.
	 * @return WP_Post[] Every audience and every source.
	 */
	private static function notes_of( array $keys ): array {
		if ( array() === $keys ) {
			return array();
		}

		$found = get_posts(
			array(
				'post_type'        => WPCPM_Mentor_Notes::POST_TYPE,
				'post_status'      => self::NOTE_STATUS,
				'numberposts'      => -1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
				'cache_results'    => false,
				'meta_query'       => array(
					array(
						'key'     => WPCPM_Mentor_Notes::META_STUDENT,
						'value'   => $keys,
						'compare' => 'IN',
					),
				),
			)
		);
		$notes = array();

		foreach ( (array) $found as $note ) {
			if ( ! $note instanceof WP_Post ) {
				continue;
			}

			self::forget_copies( (int) $note->ID );

			if ( array() !== array_intersect( self::meta_rows( $note->ID, WPCPM_Mentor_Notes::META_STUDENT ), $keys ) ) {
				$notes[] = $note;
			}
		}

		usort(
			$notes,
			static function ( $a, $b ) {
				return array( (string) $a->post_date_gmt, (int) $a->ID ) <=> array( (string) $b->post_date_gmt, (int) $b->ID );
			}
		);

		return $notes;
	}

	/**
	 * The calls and sessions of the enrollment keys or of an account, kept or cancelled, soonest first, each once.
	 * Read again after the query, as the notes are: a call is kept when one of its records is one of the keys
	 * exactly, or when the account is among its attendees, its rows read past this request's copy of its meta.
	 *
	 * @param string[] $keys    Enrollment keys, trimmed.
	 * @param int      $user_id The account, 0 for none.
	 * @return WP_Post[]
	 */
	private static function calls_of( array $keys, $user_id ): array {
		$user_id = (int) $user_id;
		$clauses = array();

		if ( array() !== $keys ) {
			$clauses[] = array(
				'key'     => WPCPM_Mentor_Calls::META_RECORD,
				'value'   => $keys,
				'compare' => 'IN',
			);
		}

		if ( $user_id > 0 ) {
			$clauses[] = array(
				'key'   => WPCPM_Mentor_Calls::META_STUDENT,
				'value' => $user_id,
				'type'  => 'NUMERIC',
			);
		}

		if ( array() === $clauses ) {
			return array();
		}

		$clauses['relation'] = 'OR';

		$found = get_posts(
			array(
				'post_type'        => WPCPM_Mentor_Calls::POST_TYPE,
				'post_status'      => self::CALL_STATUSES,
				'numberposts'      => -1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
				'cache_results'    => false,
				'meta_query'       => $clauses,
			)
		);
		$calls = array();

		foreach ( (array) $found as $call ) {
			if ( ! $call instanceof WP_Post ) {
				continue;
			}

			WPCPM_Mentor_Calls::forget_cached( $call->ID );

			if ( array() !== array_intersect( WPCPM_Mentor_Calls::attendee_records( $call->ID ), $keys ) || ( $user_id > 0 && in_array( $user_id, WPCPM_Mentor_Calls::attendees( $call->ID ), true ) ) ) {
				$calls[] = $call;
			}
		}

		usort(
			$calls,
			static function ( $a, $b ) {
				return array( (int) get_post_meta( $a->ID, WPCPM_Mentor_Calls::META_START, true ), (int) $a->ID ) <=> array( (int) get_post_meta( $b->ID, WPCPM_Mentor_Calls::META_START, true ), (int) $b->ID );
			}
		);

		return $calls;
	}

	/**
	 * One enrollment, every value that is the person's under its name.
	 *
	 * Left out: the sealed certificate code and the track `graduation` names, the mentor, the emails' stamps, the
	 * Airtable rows it came from, the fill's stamp, the track's own status words, the time the report was last
	 * edited, the state it closed from, the tutor's address and the school's contacts, and of the registration
	 * answers the two columns that are no answer of the person's (`not_answers()`). A stored file is its name, a
	 * school its name or no line.
	 *
	 * @param array    $record  An enrollment, as `WPCPM_Enrollments::get()` reads it.
	 * @param string[] $without The columns of the registration answers that are left out, as `not_answers()` names them.
	 * @return array WordPress's item.
	 */
	private static function enrollment_item( array $record, array $without ): array {
		$tutor      = is_array( $record['tutor'] ) ? $record['tutor'] : array();
		$graduation = is_array( $record['graduation'] ) ? $record['graduation'] : array();
		$state      = self::text( $record['state'] );
		$words      = WPCPM_Enrollment_States::words( $state );

		$rows = array(
			array( __( 'Reference', 'wpcredits-program-manager' ), $record['key'], true ),
			array( __( 'Name', 'wpcredits-program-manager' ), $record['name'] ),
			array( __( 'Email address', 'wpcredits-program-manager' ), $record['email'] ),
			array( __( 'WordPress.org username', 'wpcredits-program-manager' ), $record['username'] ),
			array( __( 'Track', 'wpcredits-program-manager' ), self::track_label( self::text( $record['track'] ) ) ),
			array( __( 'State', 'wpcredits-program-manager' ), '' !== $words ? $words : $state ),
			array( __( 'Institution', 'wpcredits-program-manager' ), self::institution_name( self::text( $record['institution'] ) ) ),
			array( __( 'Start date', 'wpcredits-program-manager' ), $record['start'] ),
			array( __( 'End date', 'wpcredits-program-manager' ), $record['end'] ),
			array( __( 'Hours', 'wpcredits-program-manager' ), $record['hours'] ),
			array( __( 'Tutor', 'wpcredits-program-manager' ), isset( $tutor['name'] ) ? $tutor['name'] : '' ),
		);

		/* translators: %s: a question of the student's report, as its column is named. */
		$rows = array_merge( $rows, self::columns( __( 'Answer: %s', 'wpcredits-program-manager' ), $record['answers'] ) );

		foreach ( is_array( $record['files'] ) ? $record['files'] : array() as $column => $entries ) {
			foreach ( is_array( $entries ) ? $entries : array() as $entry ) {
				// The name alone: an entry also holds where the file is kept, which is the site's and not the person's.
				/* translators: %s: the question a file was sent for, as its column is named. */
				$rows[] = array( sprintf( __( 'File: %s', 'wpcredits-program-manager' ), $column ), is_array( $entry ) && isset( $entry['name'] ) ? $entry['name'] : '' );
			}
		}

		/* translators: %s: a question of the registration, as its column is named. */
		$rows = array_merge( $rows, self::columns( __( 'Registration: %s', 'wpcredits-program-manager' ), $record['registration'], $without ) );
		/* translators: %s: what the student left for after the program, as its column is named. */
		$rows = array_merge( $rows, self::columns( __( 'After the program: %s', 'wpcredits-program-manager' ), $record['alumni'] ) );

		foreach ( is_array( $record['feedback'] ) ? $record['feedback'] : array() as $form ) {
			// The answers alone: a form also names the mentor it was about, who is somebody else.
			/* translators: %s: a question of a feedback form, as its column is named. */
			$rows = array_merge( $rows, self::columns( __( 'Feedback: %s', 'wpcredits-program-manager' ), is_array( $form ) && isset( $form['answers'] ) ? $form['answers'] : array() ) );
		}

		$rows[] = array( __( 'Reason', 'wpcredits-program-manager' ), $record['reason'] );
		$rows[] = array( __( 'Accessibility needs', 'wpcredits-program-manager' ), $record['access'] );
		$rows[] = array( __( 'Help desk link', 'wpcredits-program-manager' ), $record['help_desk'] );
		$rows[] = array( __( 'Graduation date', 'wpcredits-program-manager' ), isset( $graduation['date'] ) ? $graduation['date'] : '' );
		$rows[] = array( __( 'Graduation day chosen', 'wpcredits-program-manager' ), $record['graduates_on'] );
		$rows[] = array( __( 'Certificate day', 'wpcredits-program-manager' ), isset( $graduation['code_date'] ) ? $graduation['code_date'] : '' );

		return self::item( 'enrollments', $record['key'], $rows );
	}

	/**
	 * One mentor record, every value that is the mentor's under its name. Left out: the application's post, the
	 * Airtable row it came from and the fill's stamp.
	 *
	 * @param array $record A mentor record, as `WPCPM_Mentor_Records::get()` reads it.
	 * @return array WordPress's item.
	 */
	private static function mentor_item( array $record ): array {
		$state  = self::text( $record['state'] );
		$states = array(
			WPCPM_Mentor_Records::ACTIVE   => __( 'Active', 'wpcredits-program-manager' ),
			WPCPM_Mentor_Records::INACTIVE => __( 'Inactive', 'wpcredits-program-manager' ),
		);
		$since  = is_numeric( $record['since'] ) ? (int) $record['since'] : 0;

		$rows = array(
			array( __( 'Reference', 'wpcredits-program-manager' ), $record['key'], true ),
			array( __( 'Name', 'wpcredits-program-manager' ), $record['name'] ),
			array( __( 'Email address', 'wpcredits-program-manager' ), $record['email'] ),
			array( __( 'WordPress.org profile', 'wpcredits-program-manager' ), $record['profile'] ),
			array( __( 'Country', 'wpcredits-program-manager' ), $record['country'] ),
			array( __( 'Languages', 'wpcredits-program-manager' ), $record['languages'] ),
			array( __( 'Expertise', 'wpcredits-program-manager' ), $record['expertise'] ),
			array( __( 'Hours', 'wpcredits-program-manager' ), $record['hours'] ),
			array( __( 'State', 'wpcredits-program-manager' ), isset( $states[ $state ] ) ? $states[ $state ] : $state ),
			array( __( 'Mentor since', 'wpcredits-program-manager' ), $since > 0 ? gmdate( 'Y-m-d', $since ) : '' ),
		);

		/* translators: %s: a question of the mentor's application, as its column is named. */
		$rows = array_merge( $rows, self::columns( __( 'Answer: %s', 'wpcredits-program-manager' ), $record['answers'] ) );
		/* translators: %s: a question about the mentor's sponsorship, as its column is named. */
		$rows = array_merge( $rows, self::columns( __( 'Sponsorship: %s', 'wpcredits-program-manager' ), $record['sponsorship'] ) );

		$rows[] = array( __( 'Help desk link', 'wpcredits-program-manager' ), $record['help_desk'] );

		return self::item( 'mentor', $record['key'], $rows );
	}

	/**
	 * A record stored at the person's address that another account holds: the address, which is the person's, and
	 * nothing else of it. The item is told by the record's post, never by its key, which is the other person's.
	 *
	 * @param string $group  `enrollments` or `mentor`.
	 * @param array  $record The record, as its store's `get()` reads it.
	 * @return array WordPress's item.
	 */
	private static function address_item( $group, array $record ): array {
		return self::item( $group, (int) $record['post_id'], array( array( __( 'Email address', 'wpcredits-program-manager' ), $record['email'] ) ) );
	}

	/**
	 * The Administrators' notes about a record, newest first, each without who wrote it.
	 *
	 * @param string $key An enrollment key or a mentor key.
	 * @return array[] WordPress's items.
	 */
	private static function note_items( $key ): array {
		$items = array();

		foreach ( WPCPM_Person_Notes::for_key( $key ) as $note ) {
			$items[] = self::item(
				'notes',
				(int) $note['id'],
				array(
					array( __( 'About', 'wpcredits-program-manager' ), $key, true ),
					array( __( 'Written on', 'wpcredits-program-manager' ), self::utc( $note['date'] ) ),
					array( __( 'Note', 'wpcredits-program-manager' ), $note['text'] ),
				)
			);
		}

		return $items;
	}

	/**
	 * The history of a record, oldest first: what each row is about, when, its sentence, and the note the row kept,
	 * when it kept one (a move's, a graduation day's, a mentor's made inactive): free text about the person. Who made
	 * a change is not exported, nor is anything else of a row's data.
	 *
	 * **A writer that keeps a text under `note` in a history row's data publishes it to the person**, through this
	 * export, whatever the row is about: the note is read by its key alone. Only a text is a note: a list under that
	 * key, a note one level down and a row's reason are not, so nothing rides out with it.
	 *
	 * @param string $key    An enrollment key or a mentor key.
	 * @param array  $rows   The rows, newest first, as the audit's readers answer them.
	 * @param bool   $mentor Whether the rows are a mentor record's.
	 * @return array[] WordPress's items.
	 */
	private static function history_items( $key, array $rows, $mentor ): array {
		$items = array();

		foreach ( array_reverse( $rows ) as $row ) {
			$note = isset( $row['data']['note'] ) && is_string( $row['data']['note'] ) ? $row['data']['note'] : '';

			$items[] = self::item(
				'history',
				(int) $row['id'],
				array(
					array( __( 'About', 'wpcredits-program-manager' ), $key, true ),
					array( __( 'When', 'wpcredits-program-manager' ), self::utc( gmdate( 'Y-m-d H:i', (int) $row['time'] ) ) ),
					array( __( 'What', 'wpcredits-program-manager' ), $mentor ? self::mentor_sentence( $row ) : self::enrollment_sentence( $row ) ),
					array( __( 'Note', 'wpcredits-program-manager' ), $note ),
				)
			);
		}

		return $items;
	}

	/**
	 * The sentence of a row about an enrollment, never empty.
	 *
	 * A row about a change of mentor is drawn by the store with the mentors' names
	 * (`WPCPM_Enrollments::history_sentence()`), and an older one stores them in its words. Here the store draws the
	 * same sentences from the row's data with the role in each mentor's place, so the person reads that their mentor
	 * changed and neither who the mentor was nor a key of theirs. Every other row is its stored sentence, which
	 * names nobody; one with no words is said by its kind. A row whose stored words name a mentor and whose data
	 * holds no mentor would be exported as stored; no writer makes such a row.
	 *
	 * @param array $row A row, as `WPCPM_Institution_Audit::entries_for_enrollment()` answers it.
	 * @return string
	 */
	private static function enrollment_sentence( array $row ): string {
		$data = isset( $row['data'] ) && is_array( $row['data'] ) ? $row['data'] : array();
		$kind = isset( $row['kind'] ) ? (string) $row['kind'] : '';

		if ( WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED === $kind && array_key_exists( 'mentor', $data ) ) {
			$pair = is_array( $data['mentor'] ) ? $data['mentor'] : array();
			$from = isset( $pair['from'] ) && is_scalar( $pair['from'] ) && '' !== (string) $pair['from'];
			$to   = isset( $pair['to'] ) && is_scalar( $pair['to'] ) && '' !== (string) $pair['to'];

			if ( $from !== $to ) {
				// One side alone: "A mentor was assigned." or "The mentor was unassigned.".
				$data['mentor'] = array(
					'from' => $from ? _x( 'The mentor', 'in place of a mentor\'s name in the sentence "%s was unassigned."', 'wpcredits-program-manager' ) : '',
					'to'   => $to ? _x( 'A mentor', 'in place of a mentor\'s name in the sentence "%s was assigned."', 'wpcredits-program-manager' ) : '',
				);
			} else {
				// Both, or a row that says only that the mentor changed: "Mentor changed from one mentor to another.".
				$data['mentor'] = array(
					'from' => _x( 'one mentor', 'in place of the first mentor\'s name in the sentence "Mentor changed from %1$s to %2$s."', 'wpcredits-program-manager' ),
					'to'   => _x( 'another', 'in place of the second mentor\'s name in the sentence "Mentor changed from %1$s to %2$s."', 'wpcredits-program-manager' ),
				);
			}

			$row['data'] = $data;
		}

		$sentence = trim( WPCPM_Enrollments::history_sentence( $row ) );

		if ( '' !== $sentence ) {
			return $sentence;
		}

		return WPCPM_Institution_Audit::KIND_ENROLLMENT_MOVED === $kind ? __( 'The enrollment was moved.', 'wpcredits-program-manager' ) : __( 'The enrollment was changed.', 'wpcredits-program-manager' );
	}

	/**
	 * The sentence of a row about a mentor record, never empty: its stored words, which name nobody, or, for a row
	 * with none, that the record was changed.
	 *
	 * @param array $row A row, as `WPCPM_Institution_Audit::entries_for_mentor_rec()` answers it.
	 * @return string
	 */
	private static function mentor_sentence( array $row ): string {
		$sentence = isset( $row['message'] ) && is_scalar( $row['message'] ) ? trim( (string) $row['message'] ) : '';

		return '' !== $sentence ? $sentence : __( 'The mentor record was changed.', 'wpcredits-program-manager' );
	}

	/**
	 * One registration: when it was sent, where it stands, each answer under its question's words, or under its key
	 * when the form no longer asks it, and the evidence of what was agreed to. The school is its name, or has no line;
	 * the tutor's address is the tutor's and is left out. What the form kept beside those (what its checks raised,
	 * what became of it, its title, the queue's times) is not exported.
	 *
	 * @param WP_Post $post A registration.
	 * @return array WordPress's item.
	 */
	private static function registration_item( WP_Post $post ): array {
		$state  = WPCPM_Student_Registration::state_of( $post );
		$states = array(
			WPCPM_Student_Registration::STATE_WAITING => __( 'Waiting', 'wpcredits-program-manager' ),
			WPCPM_Student_Registration::STATE_WRITTEN => __( 'Written', 'wpcredits-program-manager' ),
			WPCPM_Student_Registration::STATE_ACCOUNT => __( 'Has an account', 'wpcredits-program-manager' ),
			WPCPM_Student_Registration::STATE_ALREADY => __( 'Registered already', 'wpcredits-program-manager' ),
			WPCPM_Student_Registration::STATE_FAILED  => __( 'Could not be written', 'wpcredits-program-manager' ),
		);
		$labels = class_exists( 'WPCPM_Student_Registration_Form' ) ? WPCPM_Student_Registration_Form::fields() : array();
		// A registration confirmed days after it was sent has its post dated when it was confirmed; the time it was sent
		// is kept beside it.
		$sent = (int) get_post_meta( (int) $post->ID, WPCPM_Student_Registration::META_SENT_ON, true );
		$sent = $sent > 0 ? $sent : (int) get_post_time( 'U', true, $post );

		$rows = array(
			array( __( 'Sent on', 'wpcredits-program-manager' ), self::utc( gmdate( 'Y-m-d H:i:s', $sent ) ) ),
			array( __( 'State', 'wpcredits-program-manager' ), isset( $states[ $state ] ) ? $states[ $state ] : $state ),
		);

		foreach ( WPCPM_Student_Registration::fields_of( $post ) as $key => $answer ) {
			$key = (string) $key;

			if ( self::TUTOR_ADDRESS === $key ) {
				continue;
			}

			if ( self::SCHOOL === $key ) {
				$answer = self::institution_name( self::text( $answer ) );
			}

			$rows[] = array( isset( $labels[ $key ]['label'] ) && is_string( $labels[ $key ]['label'] ) && '' !== $labels[ $key ]['label'] ? $labels[ $key ]['label'] : $key, $answer );
		}

		return self::item( 'registrations', (int) $post->ID, array_merge( $rows, self::consent_rows( WPCPM_Student_Registration::consent_of( $post ) ) ) );
	}

	/**
	 * The evidence of what a registration agreed to, as the Student Interest exporter gives a person its own
	 * (`WPCPM_Student_Interest::consent_rows()`), under that exporter's words: the sentence, the policy's address,
	 * when, and the shortened address and the browser the form was sent from, each left out when it is not stored.
	 *
	 * A value that is no text and no number is left out, never joined into a line. The time is kept as a Unix time
	 * and said as every time here is; a time of 0 is no time and has no line, and one kept another way is given as
	 * stored. Every value has its tags stripped before it is said: the form strips the sentence when it stores it, so
	 * this is a guard. The older keys a consent can hold, the policy's post and when it was saved, are not exported.
	 *
	 * @param array $consent The evidence, as `WPCPM_Student_Registration::consent_of()` answers it.
	 * @return array[] Each a name and a value.
	 */
	private static function consent_rows( array $consent ): array {
		$labels = array(
			'sentence' => __( 'Agreed to, about privacy', 'wpcredits-program-manager' ),
			'url'      => __( 'Privacy policy', 'wpcredits-program-manager' ),
			'at'       => __( 'Agreed at', 'wpcredits-program-manager' ),
			'ip'       => __( 'Sent from the address', 'wpcredits-program-manager' ),
			'agent'    => __( 'Sent from the browser', 'wpcredits-program-manager' ),
		);
		$rows   = array();

		foreach ( $labels as $key => $label ) {
			$value = isset( $consent[ $key ] ) && ( is_string( $consent[ $key ] ) || is_int( $consent[ $key ] ) || is_float( $consent[ $key ] ) ) ? trim( (string) $consent[ $key ] ) : '';

			if ( 'at' === $key && ctype_digit( $value ) ) {
				$value = (int) $value > 0 ? self::utc( gmdate( 'Y-m-d H:i:s', (int) $value ) ) : '';
			}

			$rows[] = array( $label, wp_strip_all_tags( $value ) );
		}

		return $rows;
	}

	/**
	 * The columns of an enrollment's registration answers that are no answer of the person's, by the names their
	 * writers keep them under: the tutor's address, as an enrollment made on the site holds it (the Students column
	 * `WPCPM_Student_Airtable_Row::ANSWERS` names for it, by the sync's name) and as the fill names the same column,
	 * and the fill's bookkeeping column, the key a school's import stamped the row with.
	 *
	 * A column is known by the name it has now. One the site's filter (`wpcpm_mentors_fields`) named differently on
	 * the day an enrollment was made is not known by that older name; the live site uses the shipped name. And a
	 * key missing from one of the three lists does not stop the export as a missing class does:
	 * bin/test-people-privacy.php checks that the three keys are in their lists, and that check is the guard.
	 *
	 * @return string[] Column names, compared exactly.
	 */
	private static function not_answers(): array {
		$fill  = WPCPM_People_Fill::COLUMNS['students'];
		$sync  = WPCPM_Mentors_Sync::fields();
		$named = WPCPM_Student_Airtable_Row::ANSWERS[ self::TUTOR_ADDRESS ];
		$names = array( $fill[ self::TUTOR_ADDRESS ], $fill[ self::IMPORT_KEY ] );

		if ( isset( $sync[ $named ] ) && is_scalar( $sync[ $named ] ) ) {
			$names[] = (string) $sync[ $named ];
		}

		return array_values( array_unique( $names ) );
	}

	/**
	 * One item as WordPress reads it: its group, an ID no other item has, and its rows, each value as text, escaped
	 * for the page WordPress builds, an empty one left out. No value is a record ID (`shown()`), but for a row that
	 * says the record's own key, which is marked and said as it is.
	 *
	 * @param string     $group The group, the end of its ID: `enrollments`, `notes`, `history`, `mentor`,
	 *                          `registrations`, `mentor-notes`, `calls`, `applications`, `application-history` or
	 *                          `lists`.
	 * @param string|int $id    What tells the item from the others of its group: a key or a post ID.
	 * @param array[]    $rows  Each a name and a value, and `true` after them for a row that is said as it is: the
	 *                          record's own key, or words a person wrote.
	 * @return array `group_id`, `group_label`, `item_id` and `data`.
	 */
	private static function item( $group, $id, array $rows ): array {
		$labels = array(
			'enrollments'   => __( 'Enrollments', 'wpcredits-program-manager' ),
			'notes'         => __( 'Administrators\' notes', 'wpcredits-program-manager' ),
			'history'       => __( 'History', 'wpcredits-program-manager' ),
			'mentor'        => __( 'Mentor record', 'wpcredits-program-manager' ),
			'registrations' => __( 'Registrations', 'wpcredits-program-manager' ),
			'mentor-notes'  => __( 'Mentors\' notes', 'wpcredits-program-manager' ),
			'calls'         => __( 'Calls with a mentor', 'wpcredits-program-manager' ),
		);
		$data   = array();

		$labels += array(
			'applications'        => __( 'Mentor applications', 'wpcredits-program-manager' ),
			'application-history' => __( 'Mentor application history', 'wpcredits-program-manager' ),
			'lists'               => __( 'Schools\' lists', 'wpcredits-program-manager' ),
			'parity'              => __( 'Saved comparison', 'wpcredits-program-manager' ),
			'kept-notes'          => __( 'Unsaved notes', 'wpcredits-program-manager' ),
		);

		foreach ( $rows as $row ) {
			$value = ! empty( $row[2] ) ? self::text( $row[1] ) : self::shown( $row[1] );

			if ( '' !== $value ) {
				$data[] = array(
					'name'  => (string) $row[0],
					'value' => esc_html( $value ),
				);
			}
		}

		return array(
			'group_id'    => self::ID . '-' . $group,
			'group_label' => $labels[ $group ],
			'item_id'     => self::ID . '-' . $group . '-' . $id,
			'data'        => $data,
		);
	}

	/**
	 * A column's rows, each under the column's name: an empty value is left out, and so is a certificate code
	 * column, should a record ever hold one, told as the fill tells one (`WPCPM_People_Fill::CODE_PREFIX`: its name,
	 * the spaces before it aside and in any letter case, starts with the prefix).
	 *
	 * @param string   $format  The row's name, with `%s` for the column.
	 * @param mixed    $values  Column name => value, as a record keeps them.
	 * @param string[] $without Columns left out, by their names, compared exactly.
	 * @return array[] Each a name and a value.
	 */
	private static function columns( $format, $values, array $without = array() ): array {
		$rows = array();

		foreach ( is_array( $values ) ? $values : array() as $column => $value ) {
			if ( 0 === stripos( ltrim( (string) $column ), WPCPM_People_Fill::CODE_PREFIX ) || in_array( (string) $column, $without, true ) ) {
				continue;
			}

			$rows[] = array( sprintf( $format, $column ), $value );
		}

		return $rows;
	}

	/**
	 * A value as text: a scalar trimmed, a list joined by commas, anything else ''.
	 *
	 * @param mixed $value A value, as a record keeps it.
	 * @return string
	 */
	private static function text( $value ): string {
		if ( is_array( $value ) ) {
			$not_empty = static function ( $piece ) {
				return '' !== (string) $piece;
			};

			return implode( ', ', array_filter( array_map( array( __CLASS__, 'text' ), $value ), $not_empty ) );
		}

		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}

	/**
	 * A value as the export says it: as text, with every record ID left out. Where the fill could not resolve a link
	 * it kept the Airtable record ID in the name's place (a language, a country), and a record ID tells a person
	 * nothing: one that is the whole value answers '', so its line is left out; one in a list is left out of the
	 * list; and one in the text the fill joins from a linked cell, its parts between commas, is left out of the text.
	 * A text with no record ID among its parts is said as it is kept.
	 *
	 * A record ID is what the keys class takes for an enrollment key or a mentor key (`WPCPM_People_Keys`): an
	 * Airtable record ID, and a key the site minted.
	 *
	 * @param mixed $value A value, as a record keeps it.
	 * @return string
	 */
	private static function shown( $value ): string {
		if ( is_array( $value ) ) {
			$not_empty = static function ( $piece ) {
				return '' !== (string) $piece;
			};

			return implode( ', ', array_filter( array_map( array( __CLASS__, 'shown' ), $value ), $not_empty ) );
		}

		$text = self::text( $value );

		if ( self::is_record_id( $text ) ) {
			return '';
		}

		if ( false === strpos( $text, ',' ) ) {
			return $text;
		}

		$parts = array_map( 'trim', explode( ',', $text ) );
		$kept  = array();

		foreach ( $parts as $part ) {
			if ( ! self::is_record_id( $part ) ) {
				$kept[] = $part;
			}
		}

		$not_empty = static function ( $piece ) {
			return '' !== (string) $piece;
		};

		return count( $kept ) === count( $parts ) ? $text : implode( ', ', array_filter( $kept, $not_empty ) );
	}

	/**
	 * Whether a text is a record ID, by the keys class's own tests: an enrollment key or a mentor key, which is
	 * every Airtable record ID and every key the site mints.
	 *
	 * @param string $text A text, trimmed.
	 * @return bool
	 */
	private static function is_record_id( $text ): bool {
		return WPCPM_People_Keys::is_enrollment_key( $text ) || WPCPM_People_Keys::is_mentor_key( $text );
	}

	/**
	 * A time with its clock said, so that nobody reads it on the wrong one. Every time here is kept in UTC.
	 *
	 * @param mixed $time A date and time in UTC, as text.
	 * @return string '' for none.
	 */
	private static function utc( $time ): string {
		$time = self::text( $time );

		/* translators: %s: a date and a time, as "2026-12-28 02:00". */
		return '' === $time ? '' : sprintf( __( '%s UTC', 'wpcredits-program-manager' ), $time );
	}

	/**
	 * A track by its words: the live track's label, else the key the enrollment keeps.
	 *
	 * @param string $key A track's key.
	 * @return string
	 */
	private static function track_label( $key ): string {
		if ( '' === $key || ! class_exists( 'WPCPM_Tracks' ) ) {
			return $key;
		}

		foreach ( WPCPM_Tracks::live() as $row ) {
			if ( isset( $row['key'], $row['label'] ) && (string) $row['key'] === $key && is_scalar( $row['label'] ) && '' !== trim( (string) $row['label'] ) ) {
				return (string) $row['label'];
			}
		}

		return $key;
	}

	/**
	 * A school by its name, as the institutions index holds it. A school is never said by its record ID: one the
	 * index holds no name for answers '', and its line is left out.
	 *
	 * @param string $record_id An Institutions record ID.
	 * @return string
	 */
	private static function institution_name( $record_id ): string {
		if ( '' === $record_id || ! class_exists( 'WPCPM_Institutions_Index' ) ) {
			return '';
		}

		$row = WPCPM_Institutions_Index::row( $record_id );

		return is_array( $row ) && isset( $row['name'] ) && is_scalar( $row['name'] ) ? trim( (string) $row['name'] ) : '';
	}
}
