<?php
/**
 * What the Overview reads of the program, stood in, for the suites that draw it.
 *
 * The Overview reads what waits for a decision and when each sync ran through the Administrator
 * Dashboard's cards (`WPCPM_Administrators_Cards::collect()`, which reads `health()` with the rest),
 * and the cards read through the classes that own the data. bin/test-overview.php draws the screen
 * in the worlds its checks need, and bin/test-admin-menu.php draws it through the real admin class
 * with the real tools, for its title and its words. Both stand the same owners in, here, so a class
 * the cards come to read fails both suites in one place rather than in two copies of it.
 *
 * Every stand-in answers from `$GLOBALS['overview_reads']`, and a key a suite leaves out answers what
 * a new site holds: nothing waiting, no sync running, no scan yet. Named for this file rather than for
 * the screen, since a suite's own `$overview` at the top of its script is that same global. The keys:
 *
 * - `applications`: how many institution applications wait, all of them open;
 * - `agreements`: the Collaboration Agreements waiting for review, as post IDs, each a post the suite
 *   seeds, since the cards read how long each has waited;
 * - `drafts` and `due`: the semester reports to review and the semesters due for drafting, as rows;
 * - `requests`: the open mentor requests, ID => facts, `overdue` among them;
 * - `locked`: the accounts locked today;
 * - `sponsor_posts` and `sponsor_applications`: the rows waiting, and `sponsor_agreements`, ID =>
 *   the facts of a document waiting for review;
 * - `events_shown`: whether the Events card is in use, Sponsor tiers switched on, which a new site
 *   does not have; and `sponsor_events`: the events waiting for the program's OK, as rows, counted
 *   only while the card is in use;
 * - `sponsor_drafts`: the sponsors' reports drafted and not finished, ID => the report's `sponsor`
 *   and `until`, each a post the suite seeds; and `sponsor_due`: the terms owed a report, as rows,
 *   both read by the reports' stand-ins, which bin/test-overview.php keeps for itself (below);
 * - `offers`, ID => offer, and `codes`, ID => the offer's code counts;
 * - `mentor_applications`: how many mentor applications wait in the Mentors screen's queue;
 * - `duplicates`: the Student Duplicate Finder's last report, or none before its first scan;
 * - `progress`: audience => where its sync is (`running`, `label`, `error`);
 * - `institutions`, record ID => the pipeline index's row; `roster`, record ID => that institution's roster rows; and
 *   `unlinked`: the roster rows that name no institution (1.123.93, the students waiting to graduate).
 *
 * When each sync last ran is the option it keeps (`OPT_LAST`) and when it runs next is the cron, both
 * the suite's own, since the cards read those through WordPress. The rest of WordPress is each
 * suite's too, and so are the other classes the cards read, which each suite loads or stands in: the
 * settings, the semesters and the Institutions module's open states. The sponsors' records, their
 * dashboards and what they said lately are read through classes left out here, which the cards
 * guard: the Overview shows none of them.
 *
 * Of the sponsors' events and reports, the three classes the cards read for the Events card and the
 * Sponsor reports card, one is stood in here. The Events card's queue (`WPCPM_Sponsor_Event_Queue`)
 * is read by the cards and by two other readers: the Administrator Dashboard's notices (`messages()`)
 * and the Sponsors screen, whose menu bubble counts the waiting events (`count_waiting()`) and whose
 * Waiting for review tab lists them (`waiting_rows()`, `time_fact()`). Its stand-in has every member
 * the cards call and none of the others': the notices and the bubble ask only where the class has
 * the member, and the tab draws its list only while `shown()` says the events are in use, which
 * bin/test-admin-menu.php, the one suite here that loads the Sponsors module, never switches on.
 * The reports' store and
 * their screen (`WPCPM_Sponsor_Report`, `WPCPM_Sponsor_Report_Screen`) are stood in by
 * bin/test-overview.php alone: bin/test-admin-menu.php loads the real Sponsors module, which, wherever
 * the two classes exist, calls members of both that no stand-in here has, so that suite leaves them
 * out, and the cards' guard, both or neither, leaves the Sponsor reports tile out with them, as a new
 * site has no report to count. A suite that loads the Sponsors module must not stand those two in.
 *
 * Beside what the cards read, the members the two suites' other readers ask of the same classes: the
 * Institutions and Sponsors entries count their menu bubbles with `pending_count()` and
 * `awaiting_review()`, the Mentor Status Checker describes itself with the mentors sync's column
 * names, and the Events card, which bin/test-overview.php draws empty for the address its row
 * action carries, draws its body through the queue's `render()`.
 *
 * Loaded with `require_once __DIR__ . '/stubs/overview-reads.php';` from a suite's header.
 */

$GLOBALS['overview_reads'] = array(); // What the program holds, by the keys above.

/**
 * What the program holds under a key, or what a new site holds.
 *
 * @param string $key  One of the keys above.
 * @param mixed  $none What a new site holds.
 * @return mixed
 */
function wpcpm_overview_holds( $key, $none ) {
	return array_key_exists( $key, $GLOBALS['overview_reads'] ) ? $GLOBALS['overview_reads'][ $key ] : $none;
}

/**
 * Where an audience's sync is: idle, and never failed, unless the suite says otherwise.
 *
 * @param string $audience `students`, `mentors` or `institutions`.
 * @return array
 */
function wpcpm_overview_progress( $audience ) {
	$progress = (array) wpcpm_overview_holds( 'progress', array() );

	return isset( $progress[ $audience ] ) ? (array) $progress[ $audience ] : array(
		'running' => false,
		'phase'   => '',
		'label'   => '',
		'error'   => '',
	);
}

/* ---- what the test-institution helper reads --------------------------------- */

// The cards and the menu bubble count real institutions only (1.123.55), so the helper and the
// real sponsors index (which holds the rule on a name) load over this file. This world holds no
// test institution: the index stand-in below holds no row, the application titles come from a
// `$wpdb` that holds no post, and no institution account acts for an institution.

if ( ! class_exists( 'WPCPM_Sponsors_Index' ) ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsors-index.php';
}

if ( ! class_exists( 'WPCPM_Test_Institutions' ) ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-test-institutions.php';
}

if ( ! class_exists( 'WPCPM_Overview_Wpdb' ) ) {
	/** A `$wpdb` whose one prepared read of titles finds no post. */
	class WPCPM_Overview_Wpdb {
		public $posts = 'wp_posts';

		public function prepare( $query, ...$args ) {
			return $query;
		}

		public function get_results( $query, $output = 'OBJECT' ) {
			return array();
		}
	}
}

if ( ! isset( $GLOBALS['wpdb'] ) ) {
	$GLOBALS['wpdb'] = new WPCPM_Overview_Wpdb();
}

if ( ! class_exists( 'WPCPM_Institution_Members' ) ) {
	/** No institution account acts for an institution here. */
	class WPCPM_Institution_Members {
		public static function institution_of( $user = null ) {
			return '';
		}
	}
}

if ( ! function_exists( 'get_posts' ) ) {
	/** The real sponsors index reads its rows with this: no sponsor post here, so no row. */
	function get_posts( $args = array() ) {
		return array();
	}
}

if ( ! function_exists( 'get_post_meta' ) ) {
	/** No post holds any meta here. */
	function get_post_meta( $id, $key = '', $single = false ) {
		return $single ? '' : array();
	}
}

/* ---- the institutions' queues ---------------------------------------------- */

/**
 * Institution applications: every one that waits is open, so none is rejected or spam. The states
 * are the real class's, which the Institutions module's open states are made of.
 */
class WPCPM_Institution_Application {
	const STATE_NEW      = 'new';
	const STATE_HELD     = 'held';
	const STATE_INFO     = 'info';
	const STATE_REJECTED = 'rejected';
	const STATE_SPAM     = 'spam';
	const STATE_APPROVED = 'approved';
	const QUERY_QUEUE    = 'wpcpm_app_id';
	const POST_TYPE      = 'wpcpm_inst_app';

	/** The rows the dashboard's card draws, which the Overview never does, so none is built. */
	public static function applications( $states, $limit = 0 ) {
		return array();
	}

	/** The IDs a total is counted from: as many open ones as wait, and no closed one. */
	public static function application_ids( $states ) {
		$open = (int) wpcpm_overview_holds( 'applications', 0 );

		return in_array( self::STATE_REJECTED, (array) $states, true ) || $open < 1 ? array() : range( 1, $open );
	}

	/** The Institutions entry's bubble: the applications that wait. */
	public static function pending_ids( $limit = 0 ) {
		$open = (int) wpcpm_overview_holds( 'applications', 0 );

		return $open < 1 ? array() : range( 1, $open );
	}

	public static function pending_count( $limit = 0 ) {
		return count( self::pending_ids( $limit ) );
	}
}

// The applications card's two lists are the real class's, over the IDs above, with what it asks of WordPress.
if ( ! function_exists( 'absint' ) ) {
	function absint( $value ) { return abs( (int) $value ); }
}
if ( ! function_exists( 'wp_unslash' ) ) {
	function wp_unslash( $value ) { return $value; }
}
if ( ! function_exists( 'get_current_user_id' ) ) {
	function get_current_user_id() { return 0; }
}
if ( ! function_exists( '_prime_post_caches' ) ) {
	function _prime_post_caches( $ids, $update_term_cache = true, $update_meta_cache = true ) { $GLOBALS['primed'][] = array_values( (array) $ids ); }
}
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-request.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-list-state.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-application-lists.php';

/** Collaboration Agreements: those waiting for review, and none returned or revoked. */
class WPCPM_Institution_Agreement {
	const STATE_RETURNED   = 'returned';
	const STATE_REVOKED    = 'revoked';
	const META_INSTITUTION = '_wpcpm_agr_institution';
	const META_NOTE        = '_wpcpm_agr_note';

	public static function awaiting_review( $limit = 200 ) {
		return (array) wpcpm_overview_holds( 'agreements', array() );
	}

	public static function in_state( $state, $limit = 50 ) {
		return array();
	}
}

/** Mentor requests: the open ones with their facts, and none closed. */
class WPCPM_Institution_Request {
	const META_INSTITUTION = '_wpcpm_req_institution';

	public static function open_requests( $limit = 20 ) {
		return array_keys( (array) wpcpm_overview_holds( 'requests', array() ) );
	}

	public static function closed_requests( $limit = 20 ) {
		return array();
	}

	public static function facts( $id ) {
		$requests = (array) wpcpm_overview_holds( 'requests', array() );

		return isset( $requests[ $id ] ) ? (array) $requests[ $id ] : array();
	}
}

/** Semester reports: those to review and the semesters due, and none approved. */
class WPCPM_Semester_Report {
	public static function queue() {
		return (array) wpcpm_overview_holds( 'drafts', array() );
	}

	public static function due( $today ) {
		return (array) wpcpm_overview_holds( 'due', array() );
	}

	public static function approved_since( $from ) {
		return array();
	}
}

/** The accounts the roster's refusal ceiling locked today. */
class WPCPM_Institution_Roster {
	public static function locked_today() {
		return (array) wpcpm_overview_holds( 'locked', array() );
	}
}

/**
 * The pipeline index, read for the programs' figures, which the Overview does not show, and for the students waiting
 * to graduate (1.123.93): the institutions under `institutions`, none on a new site.
 */
class WPCPM_Institutions_Index {
	/**
	 * The institutions' own switch, turned with the students' and mentors' in these suites unless a check sets it
	 * apart, to draw a screen while the site keeps one record and not the other.
	 */
	public static function on_site() {
		return ! empty( $GLOBALS['institutions_on_site'] ?? $GLOBALS['people_on_site'] ?? false );
	}

	public static function rows() {
		return (array) wpcpm_overview_holds( 'institutions', array() );
	}

	public static function row( $record_id ) {
		return null;
	}
}

/**
 * The roster index, read for the students waiting to graduate (1.123.93): each institution's rows under `roster`,
 * by record ID, and the rows that name no institution under `unlinked`; none on a new site.
 */
class WPCPM_Roster_Index {
	public static function rows( $record_id ) {
		$roster = (array) wpcpm_overview_holds( 'roster', array() );

		return isset( $roster[ (string) $record_id ] ) ? (array) $roster[ (string) $record_id ] : array();
	}

	public static function read( $record_id ) {
		return array(
			'v'    => 4,
			'read' => 0,
			'rows' => self::rows( $record_id ),
		);
	}

	public static function unlinked() {
		return (array) wpcpm_overview_holds( 'unlinked', array() );
	}

	public static function counts() {
		return array(
			'v'            => 4,
			'read'         => 0,
			'institutions' => array_fill_keys( array_keys( (array) wpcpm_overview_holds( 'roster', array() ) ), array() ),
		);
	}
}

/** The program map, read for the same figures: no track. */
class WPCPM_Program {
	const STATUS_PENDING = 'Pending graduation';

	public static function labels() {
		return array();
	}

	public static function track( $status ) {
		return '';
	}
}

/* ---- the sponsors' queues --------------------------------------------------- */

// Each read answers at most the rows its limit asks for, oldest first, as the real ones do: the
// cards read a sponsor queue's rows at their own limit and how many wait, the posts and the
// agreements at one more than the Sponsors screen's ceiling and the applications in full, so a
// queue longer than the cards' limit counts more than they draw.

/** Sponsor posts waiting for review. */
class WPCPM_Sponsor_Posts {
	public static function pending_all( $limit = 50 ) {
		return array_slice( (array) wpcpm_overview_holds( 'sponsor_posts', array() ), 0, max( 1, (int) $limit ) );
	}
}

/** Sponsor offers, and changes to live ones, waiting for review (1.123.18). */
class WPCPM_Sponsor_Offer_Review {
	public static function waiting_all( $limit = 50 ) {
		return array_slice( (array) wpcpm_overview_holds( 'sponsor_offers', array() ), 0, max( 1, (int) $limit ) );
	}
}

/** Sponsor Collaboration Agreements: the documents waiting for review, and none out of force. */
class WPCPM_Sponsor_Agreement {
	public static function awaiting_review( $limit = 50 ) {
		return array_slice( array_keys( (array) wpcpm_overview_holds( 'sponsor_agreements', array() ) ), 0, max( 1, (int) $limit ) );
	}

	public static function revoked_all( $limit = 50 ) {
		return array();
	}

	public static function review_facts( $id ) {
		$documents = (array) wpcpm_overview_holds( 'sponsor_agreements', array() );

		return isset( $documents[ $id ] ) ? (array) $documents[ $id ] : array();
	}
}

/** Sponsor applications waiting for a decision. */
class WPCPM_Sponsor_Application {
	const QUERY_QUEUE = 'wpcpm_sapp_id';

	public static function queue_facts( $limit = 50 ) {
		return array_slice( (array) wpcpm_overview_holds( 'sponsor_applications', array() ), 0, max( 1, (int) $limit ) );
	}

	/** The Sponsors entry's bubble and the cards' count: the applications that wait, at most `$limit`, or every one for 0. */
	public static function pending_count( $limit = 0 ) {
		$waiting = (array) wpcpm_overview_holds( 'sponsor_applications', array() );

		return count( (int) $limit > 0 ? array_slice( $waiting, 0, (int) $limit ) : $waiting );
	}

	/** What the Administrator Dashboard's card asks of it for its lists, which the Overview draws nothing of. */
	public static function open_states() {
		return array( 'new', 'held', 'info' );
	}

	/** The decided ones. */
	public static function decided_states() {
		return array( 'spam', 'rejected', 'approved' );
	}

	/** None: the lists are another suite's (bin/test-application-lists.php). */
	public static function application_ids( $states ) {
		unset( $states );
		return array();
	}
}

/** Sponsors' offers: a live one is live whatever its last day, since no check dates one. */
class WPCPM_Sponsor_Offers {
	const KIND_CODES = 'codes';

	public static function all() {
		return (array) wpcpm_overview_holds( 'offers', array() );
	}

	public static function live() {
		return array_values(
			array_filter(
				self::all(),
				static function ( $offer ) {
					return 'live' === $offer['state'];
				}
			)
		);
	}

	public static function is_live( array $offer, $today = '' ) {
		return 'live' === $offer['state'];
	}
}

/** An offer's codes: how many are left, and no claim. */
class WPCPM_Sponsor_Codes {
	public static function counts( $offer_id ) {
		$codes = (array) wpcpm_overview_holds( 'codes', array() );

		return isset( $codes[ $offer_id ] ) ? (array) $codes[ $offer_id ] : array(
			'available' => 0,
			'claimed'   => 0,
			'void'      => 0,
			'total'     => 0,
		);
	}

	public static function claims( $offer_id ) {
		return array();
	}
}

/* ---- the sponsors' events ---------------------------------------------------- */

/**
 * The Events card's queue: in use while the world says so, and then the events waiting for the
 * program's OK, as the rows `data()` answers; none coming up, which no tile counts. Out of use, it
 * reads nothing, as the real one does.
 */
class WPCPM_Sponsor_Event_Queue {
	public static function shown() {
		return (bool) wpcpm_overview_holds( 'events_shown', false );
	}

	public static function data() {
		return array(
			'waiting'  => self::shown() ? array_values( (array) wpcpm_overview_holds( 'sponsor_events', array() ) ) : array(),
			'upcoming' => array(),
		);
	}

	/** As the real one counts: the events waiting. */
	public static function count_for_tile( array $data ) {
		return isset( $data['waiting'] ) && is_array( $data['waiting'] ) ? count( $data['waiting'] ) : 0;
	}

	/** The card's lists and forms, which no check reads, since the card is drawn for its frame: none. */
	public static function render( array $data ) {}
}

/* ---- the mentors' queue ------------------------------------------------------ */

/** Mentor applications waiting for a decision (1.122.31): the number, all the cards read of them. */
class WPCPM_Mentor_Application {
	public static function waiting_count() {
		return (int) wpcpm_overview_holds( 'mentor_applications', 0 );
	}
}

/* ---- the syncs, the scan, the storage and the mail -------------------------- */

class WPCPM_Students_Sync {
	const OPT_LAST  = 'wpcpm_students_last_sync';
	const CRON_AUTO = 'wpcpm_students_daily';

	public static function progress() {
		return wpcpm_overview_progress( 'students' );
	}
}

class WPCPM_Mentors_Sync {
	const OPT_LAST   = 'wpcpm_mentors_last_sync';
	const CRON_DAILY = 'wpcpm_mentors_daily';

	/** The rule the helper judges a record ID by. */
	public static function is_record_id( $value ) {
		return is_scalar( $value ) && (bool) preg_match( '/^rec[A-Za-z0-9]{14}$/', trim( (string) $value ) );
	}

	public static function progress() {
		return wpcpm_overview_progress( 'mentors' );
	}

	/** The statuses the programs' figures count, which the Overview does not show: none. */
	public static function tracked_statuses() {
		return array(
			'active' => array(),
			'past'   => array(),
		);
	}

	/** The column names the Mentor Status Checker's description reads, on the Tools screen. */
	public static function fields() {
		return array(
			'mentor_name'    => 'Full Name',
			'mentor_profile' => 'WordPress profile',
			'mentor_status'  => 'Status',
		);
	}
}

class WPCPM_Institutions_Sync {
	const OPT_LAST   = 'wpcpm_institutions_last_sync';
	const CRON_DAILY = 'wpcpm_institutions_sync_daily';

	public static function progress() {
		return wpcpm_overview_progress( 'institutions' );
	}

	/** As the real one reads it: the option the run stamps when it finishes. */
	public static function last_read() {
		return (int) get_option( self::OPT_LAST, 0 );
	}
}

/** The Student Duplicate Finder's last scan: its report, or none before the first scan. */
class WPCPM_Duplicates_Scan {
	public static function report() {
		return wpcpm_overview_holds( 'duplicates', null );
	}
}

/** The private storage probe, which has never run. */
class WPCPM_Private_Files {
	public static function probe_result() {
		return null;
	}

	public static function verdict( array $result ) {
		return 'unknown';
	}
}

/** The invitation run: nothing queued. */
class WPCPM_Mail {
	public static function run() {
		return array();
	}

	public static function queued() {
		return 0;
	}
}

/** The email log, which a new site has, empty: nothing sent, nothing failed. */
class WPCPM_Mail_Log {
	const KEEP_DAYS     = 30;
	const STATUS_FAILED = 'failed';

	public static function exists() {
		return true;
	}

	public static function count_since( $since_utc ) {
		return 0;
	}

	public static function latest() {
		return null;
	}

	public static function failures_since( $since_utc ) {
		return 0;
	}

	public static function status_label( $status ) {
		return 'Not recorded';
	}
}
