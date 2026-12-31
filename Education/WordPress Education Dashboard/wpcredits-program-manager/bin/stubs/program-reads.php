<?php
/**
 * What the menu's lines and the tools' status lines read of the program, stood in, for bin/test-admin-menu.php.
 *
 * The Institutions and Sponsors entries count what waits for their bubbles, the Mentor Status Checker describes itself
 * with the mentors sync's column names, and the Student Duplicate Finder says when it last scanned. Every stand-in
 * answers from `$GLOBALS['program_reads']`, and a key a suite leaves out answers what a new site holds: nothing waiting,
 * no sync running, no scan yet. The keys are the words each stand-in asks `wpcpm_program_holds()` for.
 *
 * The sponsors' reports (`WPCPM_Sponsor_Report`, `WPCPM_Sponsor_Report_Screen`) are not stood in: the real Sponsors
 * module calls members of both that no stand-in here has, wherever the two classes exist.
 */

$GLOBALS['program_reads'] = array(); // What the program holds, by the keys above.

/**
 * What the program holds under a key, or what a new site holds.
 *
 * @param string $key  One of the keys above.
 * @param mixed  $none What a new site holds.
 * @return mixed
 */
function wpcpm_program_holds( $key, $none ) {
	return array_key_exists( $key, $GLOBALS['program_reads'] ) ? $GLOBALS['program_reads'][ $key ] : $none;
}

/**
 * Where an audience's sync is: idle, and never failed, unless the suite says otherwise.
 *
 * @param string $audience `students`, `mentors` or `institutions`.
 * @return array
 */
function wpcpm_program_progress( $audience ) {
	$progress = (array) wpcpm_program_holds( 'progress', array() );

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

if ( ! class_exists( 'WPCPM_Program_Reads_Wpdb' ) ) {
	/** A `$wpdb` whose one prepared read of titles finds no post. */
	class WPCPM_Program_Reads_Wpdb {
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
	$GLOBALS['wpdb'] = new WPCPM_Program_Reads_Wpdb();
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

	/** The rows the dashboard's card draws: none is built here. */
	public static function applications( $states, $limit = 0 ) {
		return array();
	}

	/** The IDs a total is counted from: as many open ones as wait, and no closed one. */
	public static function application_ids( $states ) {
		$open = (int) wpcpm_program_holds( 'applications', 0 );

		return in_array( self::STATE_REJECTED, (array) $states, true ) || $open < 1 ? array() : range( 1, $open );
	}

	/** The Institutions entry's bubble: the applications that wait. */
	public static function pending_ids( $limit = 0 ) {
		$open = (int) wpcpm_program_holds( 'applications', 0 );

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
		return (array) wpcpm_program_holds( 'agreements', array() );
	}

	public static function in_state( $state, $limit = 50 ) {
		return array();
	}
}

/** Mentor requests: the open ones with their facts, and none closed. */
class WPCPM_Institution_Request {
	const META_INSTITUTION = '_wpcpm_req_institution';

	public static function open_requests( $limit = 20 ) {
		return array_keys( (array) wpcpm_program_holds( 'requests', array() ) );
	}

	public static function closed_requests( $limit = 20 ) {
		return array();
	}

	public static function facts( $id ) {
		$requests = (array) wpcpm_program_holds( 'requests', array() );

		return isset( $requests[ $id ] ) ? (array) $requests[ $id ] : array();
	}
}

/** Semester reports: those to review and the semesters due, and none approved. */
class WPCPM_Semester_Report {
	public static function queue() {
		return (array) wpcpm_program_holds( 'drafts', array() );
	}

	public static function due( $today ) {
		return (array) wpcpm_program_holds( 'due', array() );
	}

	public static function approved_since( $from ) {
		return array();
	}
}

/** The accounts the roster's refusal ceiling locked today. */
class WPCPM_Institution_Roster {
	public static function locked_today() {
		return (array) wpcpm_program_holds( 'locked', array() );
	}
}

/**
 * The pipeline index, read for the students waiting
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
		return (array) wpcpm_program_holds( 'institutions', array() );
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
		$roster = (array) wpcpm_program_holds( 'roster', array() );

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
		return (array) wpcpm_program_holds( 'unlinked', array() );
	}

	public static function counts() {
		return array(
			'v'            => 4,
			'read'         => 0,
			'institutions' => array_fill_keys( array_keys( (array) wpcpm_program_holds( 'roster', array() ) ), array() ),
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
		return array_slice( (array) wpcpm_program_holds( 'sponsor_posts', array() ), 0, max( 1, (int) $limit ) );
	}
}

/** Sponsor offers, and changes to live ones, waiting for review (1.123.18). */
class WPCPM_Sponsor_Offer_Review {
	public static function waiting_all( $limit = 50 ) {
		return array_slice( (array) wpcpm_program_holds( 'sponsor_offers', array() ), 0, max( 1, (int) $limit ) );
	}
}

/** Sponsor Collaboration Agreements: the documents waiting for review, and none out of force. */
class WPCPM_Sponsor_Agreement {
	public static function awaiting_review( $limit = 50 ) {
		return array_slice( array_keys( (array) wpcpm_program_holds( 'sponsor_agreements', array() ) ), 0, max( 1, (int) $limit ) );
	}

	public static function revoked_all( $limit = 50 ) {
		return array();
	}

	public static function review_facts( $id ) {
		$documents = (array) wpcpm_program_holds( 'sponsor_agreements', array() );

		return isset( $documents[ $id ] ) ? (array) $documents[ $id ] : array();
	}
}

/** Sponsor applications waiting for a decision. */
class WPCPM_Sponsor_Application {
	const QUERY_QUEUE = 'wpcpm_sapp_id';

	public static function queue_facts( $limit = 50 ) {
		return array_slice( (array) wpcpm_program_holds( 'sponsor_applications', array() ), 0, max( 1, (int) $limit ) );
	}

	/** The Sponsors entry's bubble and the cards' count: the applications that wait, at most `$limit`, or every one for 0. */
	public static function pending_count( $limit = 0 ) {
		$waiting = (array) wpcpm_program_holds( 'sponsor_applications', array() );

		return count( (int) $limit > 0 ? array_slice( $waiting, 0, (int) $limit ) : $waiting );
	}

	/** What the Administrator Dashboard's card asks of it for its lists. */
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
		return (array) wpcpm_program_holds( 'offers', array() );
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
		$codes = (array) wpcpm_program_holds( 'codes', array() );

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
		return (bool) wpcpm_program_holds( 'events_shown', false );
	}

	public static function data() {
		return array(
			'waiting'  => self::shown() ? array_values( (array) wpcpm_program_holds( 'sponsor_events', array() ) ) : array(),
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
		return (int) wpcpm_program_holds( 'mentor_applications', 0 );
	}
}

/* ---- the syncs, the scan, the storage and the mail -------------------------- */

class WPCPM_Students_Sync {
	const OPT_LAST  = 'wpcpm_students_last_sync';
	const CRON_AUTO = 'wpcpm_students_daily';

	public static function progress() {
		return wpcpm_program_progress( 'students' );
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
		return wpcpm_program_progress( 'mentors' );
	}

	/** The statuses the programs' figures count: none. */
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
		return wpcpm_program_progress( 'institutions' );
	}

	/** As the real one reads it: the option the run stamps when it finishes. */
	public static function last_read() {
		return (int) get_option( self::OPT_LAST, 0 );
	}
}

/** The Student Duplicate Finder's last scan: its report, or none before the first scan. */
class WPCPM_Duplicates_Scan {
	public static function report() {
		return wpcpm_program_holds( 'duplicates', null );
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
