<?php
/**
 * Where an address of a retired wp-admin screen leads now (1.123.139; the Students screen since 1.123.140, the Mentors
 * screen since 1.123.141, the Sponsors screen since 1.123.143; the Track Builder too).
 *
 * What this pins: every form of the Institutions, the Students, the Mentors and the Sponsors screen's address, from its tabs, its
 * emails and its links, has one new place on the Administrator Dashboard; a value in the address that is no record and
 * no number is dropped, never carried; a tab of the Settings screen whose settings are cards now leads to their group,
 * and the tabs that stay do not (1.123.144); an address the table does not know answers '', so the caller
 * changes nothing; and nothing is answered while the dashboard's page is missing, or while the site does
 * not draw the view the address would open.
 *
 * Run from the plugin root:  php bin/test-admin-redirects.php
 */
if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );

function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function absint( $v ) { return abs( (int) $v ); }
function add_query_arg( array $args, $url ) {
	foreach ( $args as $k => $v ) { $url .= ( false === strpos( $url, '?' ) ? '?' : '&' ) . $k . '=' . $v; }
	return $url;
}
function admin_url( $path = '' ) { return 'https://example.test/wp-admin/' . $path; }
function wp_unslash( $v ) { return $v; }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function current_user_can( $cap ) { return ( 'manage_wpcredits' === $cap && $GLOBALS['manages'] ) || ( 'list_users' === $cap && $GLOBALS['lists_users'] ); }
$GLOBALS['lists_users'] = true;
function add_action( $hook, $callback, $priority = 10 ) { $GLOBALS['hooked'][ $hook ][] = $callback; }
class Went extends Exception {}
function wp_safe_redirect( $url, $status = 302 ) { throw new Went( $status . ' ' . $url ); }

class WPCPM_Roles { const CAP_MANAGE = 'manage_wpcredits'; const ROLE_ADMIN = 'administrator'; }
class WPCPM_Program { const STATUS_PENDING = 'Pending Graduation'; public static function track( $status ) { return 'Example Track' === $status ? 'example' : ''; } }
class WPCPM_People { public static function on_site() { return $GLOBALS['people']; } }
class WPCPM_Administrators_Cards { public static function site_keeps_all() { return $GLOBALS['on_site']; } }
class WPCPM_Institutions_Index {
	public static function rows() { return array( 'recEXAMPLE0000001' => array( 'name' => 'Example & Sons' ), 'recEXAMPLE0000002' => array( 'name' => 'Example Two' ) ); }
}
class WPCPM_Mentors_Sync {
	public static function is_record_id( $v ) { return 1 === preg_match( '/^rec[A-Za-z0-9]{14}$/', (string) $v ); }
}
class WPCPM_Administrators_Dashboard {
	const ARG_INSTITUTION = 'wpcpm_institution';
	const ARG_SPONSOR     = 'wpcpm_sponsor';
	public static function page_url() { return (string) $GLOBALS['admin_page']; }
	public static function is_view( $view ) { return ! in_array( (string) $view, $GLOBALS['views_off'], true ); }
	public static function sponsor_application_url( $id ) { return self::page_url() . '?wpcpm_sapp_id=' . (int) $id . '#wpcpm-sponsor-application-' . (int) $id; }
	public static function application_url( $id ) { return self::page_url() . '?wpcpm_app_id=' . (int) $id . '#wpcpm-application-' . (int) $id; }
	public static function view_url( $view = 'overview' ) { return 'overview' === $view ? self::page_url() : self::page_url() . '?wpcpm_view=' . $view; }
	public static function card_url( $card, $item = '' ) { require_once __DIR__ . '/stubs/card-url.php'; return wpcpm_test_card_url( self::page_url(), $card, $item ); }
	public static function asked_card_url( $card, array $args = array(), $item = '' ) { return add_query_arg( array( 'wpcpm_card' => $card ) + $args, strtok( self::card_url( $card ), '#' ) ) . '#' . ( '' !== $item ? $item : 'wpcpm-' . $card ); }
}

class WP_Post { public $ID = 0; public $state = ''; public function __construct( $id = 0, $state = '' ) { $this->ID = $id; $this->state = $state; } }
/** Two applications to mentor: one that waits for the course, one taken for spam. */
class WPCPM_Mentor_Application {
	const STATE_SPAM = 'spam';
	public static function by_reference( $reference ) { return array( 'MAPP-2026-0007' => new WP_Post( 907, 'selected' ), 'MAPP-2026-0008' => new WP_Post( 908, 'spam' ) )[ $reference ] ?? null; }
	public static function state_of( $post ) { return $post->state; }
}

/** The sponsors' record: a key the site made and one that came with the move, and whether the move is complete. */
class WPCPM_Sponsors_Index { public static function is_key( $v ) { return is_string( $v ) && 1 === preg_match( '/^(rec|spo)[A-Za-z0-9]{14}\z/', $v ); } }
class WPCPM_Sponsors_Migration { public static function report() { return array( 'complete' => $GLOBALS['sponsors_here'] ); } }

class WPCPM_Institutions_Dashboard {
	public static function page_url() { return (string) $GLOBALS['school_page']; }
	public static function card_url( $card, $record ) { return '' === $GLOBALS['school_page'] ? '' : $GLOBALS['school_page'] . '?wpcpm_institution_view=' . $record . '#wpcpm-' . $card; }
}

function __( $s, $d = null ) { return $s; }
/** The Settings page's own addresses are bin/test-settings-view.php's; its cards' names of the groups are the real ones. */
class WPCPM_Settings_Screen {
	const PROGRAM_TAB = 'program';
	const MOVED_TABS  = array( 'people' => 'students', 'institutions' => 'institutions', 'sponsors' => 'sponsors' );
	public static function settings_url( $tab = '' ) { return admin_url( 'admin.php?page=wpcpm-settings' ) . ( '' === $tab ? '' : '&tab=' . $tab ); }
	/** A settings form of a page that is gone, if one was posted: bin/test-settings-view.php has what it answers. */
	public static function answer_moved_form(): void { if ( ! empty( $_POST['posted'] ) ) { throw new Went( 'the settings form is answered' ); } }
}
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-guide-jobs.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-checker-cards.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-settings-cards.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-request.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-settings-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-notices-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-admin-redirects.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tracks/class-wpcpm-track-definition.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-tracks-view.php';

$fail  = 0;
$total = 0;
function ck( $label, $actual, $expected ) {
	global $fail, $total;
	$total++;
	$ok = $actual === $expected;
	if ( ! $ok ) { $fail++; }
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n";
	if ( ! $ok ) { echo '       exp: ' . var_export( $expected, true ) . '  got: ' . var_export( $actual, true ) . "\n"; }
}
function to( array $query ) { return WPCPM_Admin_Redirects::target( array( 'page' => 'wpcpm-institutions' ) + $query ); }

$page   = 'https://example.test/administrator-dashboard/';
$school = 'recEXAMPLE0000001';

$GLOBALS['on_site']     = true;
$GLOBALS['people']      = true;
$GLOBALS['manages']     = true;
$GLOBALS['admin_page']  = $page;
$GLOBALS['school_page'] = 'https://example.test/institution-dashboard/';
$GLOBALS['views_off']   = array();
$GLOBALS['sponsors_here'] = true;

ck( 'the bare screen and its first tab are the applications on the Overview', array( to( array() ), to( array( 'tab' => 'queue' ) ) ), array( $page . '#wpcpm-applications', $page . '#wpcpm-applications' ) );
ck( 'an application\'s own address opens that application', to( array( 'wpcpm_app_id' => '905' ) ), $page . '?wpcpm_app_id=905#wpcpm-application-905' );
ck( 'and on any tab the application wins, as it did on the old screen\'s queue', to( array( 'tab' => 'queue', 'wpcpm_app_id' => '905' ) ), $page . '?wpcpm_app_id=905#wpcpm-application-905' );
ck( 'an application that is no number is the list', to( array( 'wpcpm_app_id' => 'x"y' ) ), $page . '#wpcpm-applications' );
ck( 'Pipeline is Partnerships', to( array( 'tab' => 'pipeline' ) ), $page . '?wpcpm_view=talks' );
ck( 'and narrowed to the schools with no agreement, the Agreements view, which lists them first', to( array( 'tab' => 'pipeline', 'wpcpm_filter' => 'agreement_gap' ) ), $page . '?wpcpm_view=institution-agreements' );
ck( 'Accounts is the Accounts view', to( array( 'tab' => 'accounts' ) ), $page . '?wpcpm_view=institution-accounts' );
ck( 'with a school, the people of that school on its own page, its case kept', to( array( 'tab' => 'accounts', 'wpcpm_institution' => $school ) ), 'https://example.test/institution-dashboard/?wpcpm_institution_view=' . $school . '#wpcpm-people' );
$GLOBALS['school_page'] = '';
ck( 'or the Accounts view while the schools\' page is missing', to( array( 'tab' => 'accounts', 'wpcpm_institution' => $school ) ), $page . '?wpcpm_view=institution-accounts' );
$GLOBALS['school_page'] = 'https://example.test/institution-dashboard/';
ck( 'with a search, every account narrowed to it, its plus kept', to( array( 'tab' => 'accounts', 's' => ' rep+one@example.org ' ) ), $page . '?wpcpm_view=institution-accounts&wpcpm_accounts_show=all&wpcpm_accounts_find=rep%2Bone%40example.org' );
ck( 'and a value that is no record is dropped', to( array( 'tab' => 'accounts', 'wpcpm_institution' => 'https://evil.example/' ) ), $page . '?wpcpm_view=institution-accounts' );
ck( 'Semester reports and Agreements are their own views', array( to( array( 'tab' => 'reports' ) ), to( array( 'tab' => 'agreements' ) ) ), array( $page . '?wpcpm_view=institution-reports', $page . '?wpcpm_view=institution-agreements' ) );
ck( 'Checks and storage is the card that runs the check and the storage test', to( array( 'tab' => 'sync' ) ), $page . '?wpcpm_view=settings&wpcpm_settings=checks#wpcpm-health' );
ck( 'a tab nobody knows is the first one, as it was', to( array( 'tab' => 'nope' ) ), $page . '#wpcpm-applications' );
ck( 'a list in place of a word is read as nothing', to( array( 'tab' => array( 'accounts' ), 'wpcpm_app_id' => array( '9' ) ) ), $page . '#wpcpm-applications' );
ck( 'another screen\'s address, and none, are left alone', array( WPCPM_Admin_Redirects::target( array( 'page' => 'wpcpm-settings' ) ), WPCPM_Admin_Redirects::target( array() ) ), array( '', '' ) );

$GLOBALS['views_off'] = array( 'institution-accounts' );
ck( 'a view the site does not draw is no new place, so the reader is not sent round', to( array( 'tab' => 'accounts' ) ), '' );
$GLOBALS['views_off']  = array();
$GLOBALS['admin_page'] = '';
ck( 'and nothing is while the dashboard\'s page is missing', array( to( array() ), to( array( 'tab' => 'accounts' ) ) ), array( '', '' ) );

// The addresses the plugin itself writes: the new place once the screen has moved, the screen's own while it has not.
$old   = 'https://example.test/wp-admin/admin.php?page=wpcpm-institutions';
$asked = static function () use ( $school ) {
	return array(
		WPCPM_Admin_Redirects::institutions(),
		WPCPM_Admin_Redirects::institutions( 'reports' ),
		WPCPM_Admin_Redirects::institutions( '', array( 'wpcpm_app_id' => 905 ) ),
		WPCPM_Admin_Redirects::institutions( 'accounts', array( 'wpcpm_institution' => $school ) ),
		WPCPM_Admin_Redirects::institutions( 'accounts', array( 's' => 'rep+one@example.org' ), '', 'wpcpm-accounts-list' ),
		WPCPM_Admin_Redirects::institutions( '', array(), 'requests', 'wpcpm-queue' ),
	);
};
$olds  = array(
	$old,
	$old . '&tab=reports',
	$old . '&wpcpm_app_id=905',
	$old . '&tab=accounts&wpcpm_institution=' . $school,
	$old . '&tab=accounts&s=rep%2Bone%40example.org#wpcpm-accounts-list',
	$old . '#wpcpm-queue',
);
ck( 'while the dashboard\'s page is missing the screen has not moved, and the plugin\'s own links lead to it', array( WPCPM_Admin_Redirects::institutions_moved(), $asked() ), array( false, $olds ) );
$GLOBALS['admin_page'] = $page;
$GLOBALS['on_site']    = false;
ck( 'nor while the site does not keep both records', array( WPCPM_Admin_Redirects::institutions_moved(), $asked() ), array( false, $olds ) );
$GLOBALS['on_site']     = true;
$GLOBALS['school_page'] = '';
ck( 'nor while the schools\' own page is missing: a school\'s people and its agreement would have no place', array( WPCPM_Admin_Redirects::institutions_moved(), $asked() ), array( false, $olds ) );
$GLOBALS['school_page'] = 'https://example.test/institution-dashboard/';
ck( 'once it has moved, every link leads to the new place, a card where one is named', array( WPCPM_Admin_Redirects::institutions_moved(), $asked() ), array(
	true,
	array(
		$page . '#wpcpm-applications',
		$page . '?wpcpm_view=institution-reports',
		$page . '?wpcpm_app_id=905#wpcpm-application-905',
		'https://example.test/institution-dashboard/?wpcpm_institution_view=' . $school . '#wpcpm-people',
		$page . '?wpcpm_view=institution-accounts&wpcpm_accounts_show=all&wpcpm_accounts_find=rep%2Bone%40example.org',
		$page . '#wpcpm-requests',
	),
) );

// An old address opened: WordPress has no page at it, and its refusal is replaced by the new place, for an Administrator.
$open = static function ( $plugin_page, array $get ) {
	$GLOBALS['plugin_page'] = $plugin_page;
	$_GET                   = $get;
	try {
		WPCPM_Admin_Redirects::handle_denied_page();
	} catch ( Went $went ) {
		return $went->getMessage();
	}
	return 'left to WordPress';
};
WPCPM_Admin_Redirects::boot();
$handler = array( array( 'WPCPM_Admin_Redirects', 'handle_denied_page' ) );
ck( 'the hooks are WordPress\'s own, before each refusal: since 7.2 a page the menu does not hold has one of its own', $GLOBALS['hooked'], array( 'wp_admin_page_not_found' => $handler, 'admin_page_access_denied' => $handler ) );
$tab = array( 'page' => 'wpcpm-institutions', 'tab' => 'agreements' );
ck( 'an Administrator is taken to the new place', $open( 'wpcpm-institutions', $tab ), '302 ' . $page . '?wpcpm_view=institution-agreements' );
$_POST = array( 'posted' => '1' );
ck( 'a settings form posted to it is answered first, so what was typed is not dropped without a word, and whatever screen is gone', array( $open( 'wpcpm-institutions', $tab ), $open( 'wpcpm-tool-that-moved', array() ) ), array( 'the settings form is answered', 'the settings form is answered' ) );
$GLOBALS['manages'] = false;
ck( 'anybody else gets WordPress\'s refusal', $open( 'wpcpm-institutions', $tab ), 'left to WordPress' );
$GLOBALS['manages'] = true;
$_POST              = array();
ck( 'so does a name that only reads as the screen\'s, and another screen', array( $open( 'WPCPM-institutions', $tab ), $open( 'wpcpm-tool-nope', array( 'page' => 'wpcpm-tool-nope' ) ) ), array( 'left to WordPress', 'left to WordPress' ) );
$GLOBALS['on_site'] = false;
ck( 'and the screen itself while it has not moved', $open( 'wpcpm-institutions', $tab ), 'left to WordPress' );

// The Students screen: its accounts are the Students view, its registrations a view of their own, its interests a card.
$GLOBALS['on_site'] = true;
$at      = static function ( array $query ) { return WPCPM_Admin_Redirects::target( array( 'page' => 'wpcpm-students' ) + $query ); };
$list    = $page . '?wpcpm_view=students';
$forms   = $page . '?wpcpm_view=student-registrations';
$card    = $page . '?wpcpm_card=student-interests#wpcpm-student-interests';
ck( 'the bare Students screen, its first tab, its sync and a tab nobody knows are the Students view', array( $at( array() ), $at( array( 'tab' => 'accounts' ) ), $at( array( 'tab' => 'sync' ) ), $at( array( 'tab' => 'nope' ) ) ), array( $list, $list, $list, $list ) );
ck( 'a search was over every account, so it opens the list of every student, its plus kept', $at( array( 'tab' => 'accounts', 's' => ' student+one@example.org ' ) ), $list . '&wpcpm_students_show=all&wpcpm_students_find=student%2Bone%40example.org' );
ck( 'so does one institution\'s students: the old address held its name, the list takes its record', $at( array( 'wpcpm_institution' => 'Example & Sons' ) ), $list . '&wpcpm_students_show=all&wpcpm_students_institution=' . $school );
ck( 'a name no institution has now stays the filter, so the list is empty and names it, never every student', array( $at( array( 'wpcpm_institution' => 'Example Three' ) ), $at( array( 'wpcpm_institution' => 'Example Three', 's' => 'ada' ) ) ), array( $list . '&wpcpm_students_show=all&wpcpm_students_institution=Example%20Three', $list . '&wpcpm_students_show=all&wpcpm_students_institution=Example%20Three&wpcpm_students_find=ada' ) );
ck( 'the students waiting to graduate are their own list, of one institution too', array( $at( array( 'wpcpm_student_status' => 'Pending Graduation' ) ), $at( array( 'wpcpm_student_status' => 'Pending Graduation', 'wpcpm_institution' => 'Example & Sons' ) ) ), array( $list . '&wpcpm_students_show=pending', $list . '&wpcpm_students_show=pending&wpcpm_students_institution=' . $school ) );
ck( 'a track\'s status opens the current students on it', $at( array( 'wpcpm_student_status' => 'Example Track' ) ), $list . '&wpcpm_students_show=current&wpcpm_students_track=example' );
ck( 'paused, graduated and dropped out are lists of their own', array( $at( array( 'wpcpm_student_status' => 'Paused' ) ), $at( array( 'wpcpm_student_status' => 'Graduate' ) ), $at( array( 'wpcpm_student_status' => 'Dropped out' ) ) ), array( $list . '&wpcpm_students_show=paused', $list . '&wpcpm_students_show=graduated', $list . '&wpcpm_students_show=left' ) );
ck( 'any other status opens every student', $at( array( 'wpcpm_student_status' => 'Example Status' ) ), $list . '&wpcpm_students_show=all' );
ck( 'the never invited and the invited are a choice in the list', array( $at( array( 'wpcpm_view' => 'never-invited' ) ), $at( array( 'wpcpm_view' => 'invited' ) ), $at( array( 'wpcpm_view' => 'other' ) ) ), array( $list . '&wpcpm_students_show=all&wpcpm_students_invite=never', $list . '&wpcpm_students_show=all&wpcpm_students_invite=sent', $list ) );
ck( 'Registrations is its own view', $at( array( 'tab' => 'registrations' ) ), $forms );
ck( 'each of its lists opens as itself: the ones that could not be written are the ones that need an Administrator', array( $at( array( 'tab' => 'registrations', 'sreg_view' => 'all' ) ), $at( array( 'tab' => 'registrations', 'sreg_view' => 'waiting' ) ), $at( array( 'tab' => 'registrations', 'sreg_view' => 'failed' ) ), $at( array( 'tab' => 'registrations', 'sreg_view' => 'unconfirmed' ) ), $at( array( 'tab' => 'registrations', 'sreg_view' => 'spam' ) ), $at( array( 'tab' => 'registrations', 'sreg_view' => 'nope' ) ) ), array( $forms, $forms . '&wpcpm_registrations_show=waiting', $forms . '&wpcpm_registrations_show=needs', $forms . '&wpcpm_registrations_show=unconfirmed', $forms . '&wpcpm_registrations_show=spam', $forms ) );
ck( 'Interests, which the email of a new one names, is the card, drawn even when it is empty', array( $at( array( 'tab' => 'interests' ) ), $at( array( 'tab' => 'interests', 'sint_view' => 'new' ) ), $at( array( 'tab' => 'interests', 'sint_view' => 'held' ) ) ), array( $card, $card, $card ) );
$fold = $page . '?wpcpm_card=student-interests&wpcpm_student_interests_page=1#wpcpm-student-interests-answered';
ck( 'and the answered ones are its fold, open', array( $at( array( 'tab' => 'interests', 'sint_view' => 'contacted' ) ), $at( array( 'tab' => 'interests', 'sint_view' => 'closed' ) ), $at( array( 'tab' => 'interests', 'sint_view' => 'spam', 'sint_paged' => '3' ) ) ), array( $fold, $fold, $fold ) );
ck( 'a list in place of a word is read as nothing', $at( array( 'tab' => array( 'interests' ), 's' => array( 'x' ), 'wpcpm_institution' => array( 'x' ), 'wpcpm_student_status' => array( 'x' ) ) ), $list );
$GLOBALS['views_off'] = array( 'student-registrations' );
ck( 'a view the site does not draw is no new place', $at( array( 'tab' => 'registrations' ) ), '' );
$GLOBALS['views_off'] = array();

$was   = 'https://example.test/wp-admin/admin.php?page=wpcpm-students';
$asks  = static function () {
	return array(
		WPCPM_Admin_Redirects::students(),
		WPCPM_Admin_Redirects::students( 'sync' ),
		WPCPM_Admin_Redirects::students( 'registrations' ),
		WPCPM_Admin_Redirects::students( 'interests' ),
		WPCPM_Admin_Redirects::students( '', array( 'wpcpm_student_status' => 'Pending Graduation' ) ),
		WPCPM_Admin_Redirects::students( 'accounts', array( 's' => 'student+one@example.org' ), 'wpcpm-accounts-list' ),
	);
};
$were  = array( $was, $was . '&tab=sync', $was . '&tab=registrations', $was . '&tab=interests', $was . '&wpcpm_student_status=Pending%20Graduation', $was . '&tab=accounts&s=student%2Bone%40example.org#wpcpm-accounts-list' );
$GLOBALS['people'] = false;
ck( 'while the site does not keep the students\' record the screen has not moved, and the plugin\'s links lead to it', array( WPCPM_Admin_Redirects::students_moved(), $asks(), $open( 'wpcpm-students', array( 'page' => 'wpcpm-students' ) ) ), array( false, $were, 'left to WordPress' ) );
$GLOBALS['people']     = true;
$GLOBALS['admin_page'] = '';
ck( 'nor while the dashboard\'s page is missing', array( WPCPM_Admin_Redirects::students_moved(), $asks() ), array( false, $were ) );
$GLOBALS['admin_page'] = $page;
$GLOBALS['on_site']    = false;
ck( 'it moves whether or not the site keeps the institutions\' record: nothing of it is theirs', array( WPCPM_Admin_Redirects::students_moved(), $asks() ), array(
	true,
	array( $list, $list, $forms, $card, $list . '&wpcpm_students_show=pending', $list . '&wpcpm_students_show=all&wpcpm_students_find=student%2Bone%40example.org' ),
) );
ck( 'and an old address opened leads to the new place, for an Administrator', $open( 'wpcpm-students', array( 'page' => 'wpcpm-students', 'tab' => 'interests' ) ), '302 ' . $card );
$GLOBALS['manages'] = false;
ck( 'anybody else gets WordPress\'s refusal', $open( 'wpcpm-students', array( 'page' => 'wpcpm-students' ) ), 'left to WordPress' );
$GLOBALS['manages'] = true;
ck( 'the page WordPress named is the one answered, whatever the address says', $open( 'wpcpm-students', array( 'page' => 'wpcpm-institutions', 'tab' => 'reports' ) ), 'left to WordPress' );

// The Mentors screen: its accounts are the Mentors view, its engagement Mentor activity (1.123.164), its applications a view of their own.
$to_m    = static function ( array $query ) { return WPCPM_Admin_Redirects::target( array( 'page' => 'wpcpm-mentors' ) + $query ); };
$mentors = $page . '?wpcpm_view=mentors';
$applied = $page . '?wpcpm_view=mentor-applications';
$active  = $page . '?wpcpm_view=mentor-activity';
ck( 'the bare Mentors screen, its accounts, its sync and a tab nobody knows are the Mentors view, and its engagement is Mentor activity', array_map( $to_m, array( array(), array( 'tab' => 'accounts' ), array( 'tab' => 'engagement' ), array( 'tab' => 'sync' ), array( 'tab' => 'nope' ) ) ), array( $mentors, $mentors, $active, $mentors, $mentors ) );
ck( 'a search was over every account, so it opens the list of every mentor, its plus kept', $to_m( array( 'tab' => 'accounts', 's' => ' mentor+one@example.org ' ) ), $mentors . '&wpcpm_mentors_show=all&wpcpm_mentors_find=mentor%2Bone%40example.org' );
ck( 'the never invited, the invited and those with no student are choices in the list, with the search', array_map( $to_m, array( array( 'wpcpm_view' => 'never-invited' ), array( 'tab' => 'accounts', 'wpcpm_view' => 'invited' ), array( 'wpcpm_view' => 'no-students' ), array( 'wpcpm_view' => 'no-students', 's' => 'ada' ), array( 'wpcpm_view' => 'other' ) ) ), array(
	$mentors . '&wpcpm_mentors_show=all&wpcpm_mentors_invite=never',
	$mentors . '&wpcpm_mentors_show=all&wpcpm_mentors_invite=sent',
	$mentors . '&wpcpm_mentors_show=all&wpcpm_mentors_students=without',
	$mentors . '&wpcpm_mentors_show=all&wpcpm_mentors_students=without&wpcpm_mentors_find=ada',
	$mentors,
) );
$engaged = static function ( $view, $s = '' ) use ( $to_m ) { return $to_m( array( 'tab' => 'engagement', 'engagement_view' => $view ) + ( '' !== $s ? array( 's' => $s ) : array() ) ); };
ck( 'each view of the engagement opens as itself, over the active mentors as it was', array_map( $engaged, array( 'all', 'active', 'students', 'never', 'quiet', 'idle', 'no-hours', 'staff' ) ), array(
	$active . '&wpcpm_activity_show=all',
	$active,
	$active . '&wpcpm_activity_students=with',
	$active . '&wpcpm_activity_follow=never',
	$active . '&wpcpm_activity_follow=quiet',
	$active . '&wpcpm_activity_follow=idle',
	$active . '&wpcpm_activity_follow=no-hours',
	$active . '&wpcpm_activity_show=administrators',
) );
ck( 'its search looked in every mentor, and in a view in that view', array( $engaged( '', 'ada' ), $engaged( 'idle', 'ada' ) ), array( $active . '&wpcpm_activity_show=all&wpcpm_activity_find=ada', $active . '&wpcpm_activity_follow=idle&wpcpm_activity_find=ada' ) );
$form = static function ( array $more ) use ( $to_m ) { return $to_m( array( 'tab' => 'queue' ) + $more ); };
ck( 'the applications, which the email of a new one names, are their own view, and each of their lists its set there', array_map( $form, array( array(), array( 'mapp_view' => 'waiting' ), array( 'mapp_view' => 'info' ), array( 'mapp_view' => 'second' ), array( 'mapp_view' => 'selected' ), array( 'mapp_view' => 'active' ), array( 'mapp_view' => 'lapsed' ) ) ), array( $applied, $applied, $applied . '&wpcpm_mentor_applications_show=info', $applied . '&wpcpm_mentor_applications_show=second', $applied . '&wpcpm_mentor_applications_show=course', $applied . '&wpcpm_mentor_applications_show=made', $applied . '&wpcpm_mentor_applications_show=lapsed' ) );
ck( 'one looked up by its reference opens on its own page', $form( array( 'mapp_ref' => ' MAPP-2026-0007 ', 'mapp_view' => 'lapsed' ) ), $applied . '&wpcpm_mentor_applications_one=907' );
ck( 'one taken for spam gets the answer a reference nobody has gets: a search', array( $form( array( 'mapp_ref' => 'MAPP-2026-0008' ) ), $form( array( 'mapp_ref' => 'MAPP-2026-0009' ) ) ), array( $applied . '&wpcpm_mentor_applications_show=all&wpcpm_mentor_applications_find=MAPP-2026-0008', $applied . '&wpcpm_mentor_applications_show=all&wpcpm_mentor_applications_find=MAPP-2026-0009' ) );
ck( 'a list in place of a word is read as nothing', array( $form( array( 'mapp_ref' => array( 'x' ), 'mapp_view' => array( 'lapsed' ) ) ), $to_m( array( 'tab' => array( 'queue' ), 's' => array( 'x' ), 'wpcpm_view' => array( 'invited' ) ) ) ), array( $applied, $mentors ) );
$GLOBALS['views_off'] = array( 'mentors', 'mentor-applications', 'mentor-activity' );
ck( 'a view the site does not draw is no new place', array( $to_m( array() ), $form( array() ), $engaged( 'idle' ) ), array( '', '', '' ) );
$GLOBALS['views_off'] = array();

$is   = 'https://example.test/wp-admin/admin.php?page=wpcpm-mentors';
$asks = static function () {
	return array(
		WPCPM_Admin_Redirects::mentors(),
		WPCPM_Admin_Redirects::mentors( 'sync' ),
		WPCPM_Admin_Redirects::mentors( 'engagement', array( 'engagement_view' => 'idle' ) ),
		WPCPM_Admin_Redirects::mentors( 'queue' ),
		WPCPM_Admin_Redirects::mentors( 'queue', array( 'mapp_ref' => 'MAPP-2026-0007' ) ),
		WPCPM_Admin_Redirects::mentors( 'accounts', array( 's' => 'mentor+one@example.org' ), 'wpcpm-accounts-list' ),
	);
};
$were = array( $is, $is . '&tab=sync', $is . '&tab=engagement&engagement_view=idle', $is . '&tab=queue', $is . '&tab=queue&mapp_ref=MAPP-2026-0007', $is . '&tab=accounts&s=mentor%2Bone%40example.org#wpcpm-accounts-list' );
$GLOBALS['people'] = false;
ck( 'while the site does not keep the record the Mentors screen has not moved, and the plugin\'s links lead to it', array( WPCPM_Admin_Redirects::mentors_moved(), $asks(), $open( 'wpcpm-mentors', array( 'page' => 'wpcpm-mentors' ) ) ), array( false, $were, 'left to WordPress' ) );
$GLOBALS['people'] = true;
ck( 'once it has moved, every link leads to the new place', array( WPCPM_Admin_Redirects::mentors_moved(), $asks() ), array( true, array( $mentors, $mentors, $active . '&wpcpm_activity_follow=idle', $applied, $applied . '&wpcpm_mentor_applications_one=907', $mentors . '&wpcpm_mentors_show=all&wpcpm_mentors_find=mentor%2Bone%40example.org' ) ) );
ck( 'and an old address opened leads to the new place, for an Administrator', $open( 'wpcpm-mentors', array( 'page' => 'wpcpm-mentors', 'tab' => 'queue', 'mapp_ref' => 'MAPP-2026-0007' ) ), '302 ' . $applied . '&wpcpm_mentor_applications_one=907' );
$GLOBALS['manages'] = false;
ck( 'anybody else gets WordPress\'s refusal', $open( 'wpcpm-mentors', array( 'page' => 'wpcpm-mentors' ) ), 'left to WordPress' );
$GLOBALS['manages'] = true;

// The Settings screen (1.123.144): its page stays in wp-admin's menu for Security, Mail and Advanced, so an address of a tab
// that became cards is met as the page loads.
$settings_page = $page . '?wpcpm_view=settings';
$settings_open = static function ( array $get ) {
	$_GET = array( 'page' => 'wpcpm-settings' ) + $get;
	try {
		WPCPM_Admin_Redirects::handle_settings_page();
		return 'the screen opens';
	} catch ( Went $went ) {
		return $went->getMessage();
	} finally {
		$_GET = array();
	}
};
ck( 'each tab whose settings are cards now leads to the page of Settings that holds them', array_map( $settings_open, array( array( 'tab' => 'people' ), array( 'tab' => 'institutions' ), array( 'tab' => 'sponsors' ) ) ), array( '302 ' . $settings_page . '&wpcpm_settings=students', '302 ' . $settings_page . '&wpcpm_settings=institutions', '302 ' . $settings_page . '&wpcpm_settings=sponsors' ) );
ck( 'and the tab that holds the cards while the dashboard has no page leads to the page of Settings its address names, or to the first', array_map( $settings_open, array( array( 'tab' => 'program' ), array( 'tab' => 'program', 'wpcpm_settings' => 'areas' ), array( 'tab' => 'program', 'wpcpm_settings' => 'nope' ) ) ), array( '302 ' . $settings_page, '302 ' . $settings_page . '&wpcpm_settings=areas', '302 ' . $settings_page ) );
ck( 'the tabs that stay, the hidden Connection tab, no tab and one nobody knows open the screen', array_map( $settings_open, array( array( 'tab' => 'security' ), array( 'tab' => 'mail' ), array( 'tab' => 'advanced' ), array( 'tab' => 'connection' ), array(), array( 'tab' => 'nope' ), array( 'tab' => array( 'people' ) ) ) ), array_fill( 0, 7, 'the screen opens' ) );
$GLOBALS['admin_page'] = '';
ck( 'while the dashboard has no page the settings have not moved, and every address opens the screen, which draws the cards itself', array( WPCPM_Admin_Redirects::settings_moved(), $settings_open( array( 'tab' => 'people' ) ), $settings_open( array( 'tab' => 'program' ) ) ), array( false, 'the screen opens', 'the screen opens' ) );
$GLOBALS['admin_page'] = $page;
$GLOBALS['manages']    = false;
ck( 'somebody who does not manage the program is left to the screen, which refuses them', $settings_open( array( 'tab' => 'people' ) ), 'the screen opens' );
$GLOBALS['manages'] = true;

// The Sponsors screen (1.123.143): its lists of companies are one view, a company its own page in it, the offers a view of
// their own, and what waits is on the Overview.
$to_s     = static function ( array $query ) { return WPCPM_Admin_Redirects::target( array( 'page' => 'wpcpm-sponsors' ) + $query ); };
$sponsors = $page . '?wpcpm_view=sponsors';
$offers   = $page . '?wpcpm_view=sponsor-offers';
$company  = 'spoEXAMPLE0000001';
$moved_in = 'recEXAMPLE0000009';
ck( 'the bare Sponsors screen, its first tab and a tab nobody knows are the Overview, with no anchor: the old one is the card\'s, and the browser carries it over', array_map( $to_s, array( array(), array( 'tab' => 'queue' ), array( 'tab' => 'nope' ) ) ), array( $page, $page, $page ) );
ck( 'an application\'s own address, which its email carries, opens that application', array( $to_s( array( 'wpcpm_sapp_id' => '905' ) ), $to_s( array( 'tab' => 'queue', 'wpcpm_sapp_id' => '905' ) ) ), array( $page . '?wpcpm_sapp_id=905#wpcpm-sponsor-application-905', $page . '?wpcpm_sapp_id=905#wpcpm-sponsor-application-905' ) );
ck( 'the sponsors, their accounts and their agreements are one list, and the listing is at its end', array_map( $to_s, array( array( 'tab' => 'sponsors' ), array( 'tab' => 'accounts' ), array( 'tab' => 'agreements' ), array( 'tab' => 'listing' ) ) ), array( $sponsors, $sponsors, $sponsors, $sponsors . '#wpcpm-sponsors-listing' ) );
ck( 'a company opens at its record or its accounts, each a page of its own, its capitals kept', array( $to_s( array( 'tab' => 'sponsors', 'edit' => $company ) ), $to_s( array( 'edit' => $moved_in ) ), $to_s( array( 'tab' => 'accounts', 'wpcpm_sponsor' => $company ) ) ), array( $sponsors . '&wpcpm_sponsor=' . $company . '&wpcpm_sponsor_page=record#wpcpm-sponsor-record', $sponsors . '&wpcpm_sponsor=' . $moved_in . '&wpcpm_sponsor_page=record#wpcpm-sponsor-record', $sponsors . '&wpcpm_sponsor=' . $company . '&wpcpm_sponsor_page=accounts#wpcpm-sponsor-people' ) );
ck( 'and the argument of the page is the company\'s page\'s own', array( WPCPM_Admin_Redirects::ARG_SPONSOR_PAGE, substr_count( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-record-view.php' ), "const ARG_PAGE = 'wpcpm_sponsor_page';" ) ), array( 'wpcpm_sponsor_page', 1 ) );
ck( 'and a value that is no key is dropped', array( $to_s( array( 'edit' => 'https://evil.example/' ) ), $to_s( array( 'tab' => 'accounts', 'wpcpm_sponsor' => array( $company ) ) ) ), array( $page, $sponsors ) );
ck( 'the companies with no account, the never invited and the invited are a choice in the list', array_map( $to_s, array( array( 'tab' => 'accounts', 'wpcpm_view' => 'no-account' ), array( 'tab' => 'accounts', 'wpcpm_view' => 'never-invited' ), array( 'tab' => 'accounts', 'wpcpm_view' => 'invited' ), array( 'tab' => 'accounts', 'wpcpm_view' => 'other' ) ) ), array( $sponsors . '&wpcpm_sponsors_account=none', $sponsors . '&wpcpm_sponsors_show=all&wpcpm_sponsors_account=never', $sponsors . '&wpcpm_sponsors_show=all&wpcpm_sponsors_account=sent', $sponsors ) );
ck( 'a search was over every account, so it opens every company, its plus kept', array( $to_s( array( 'tab' => 'accounts', 's' => ' sponsor+one@example.org ' ) ), $to_s( array( 'tab' => 'accounts', 'wpcpm_view' => 'invited', 's' => 'ada' ) ) ), array( $sponsors . '&wpcpm_sponsors_show=all&wpcpm_sponsors_find=sponsor%2Bone%40example.org', $sponsors . '&wpcpm_sponsors_show=all&wpcpm_sponsors_account=sent&wpcpm_sponsors_find=ada' ) );
ck( 'the offers are their own view, the interests a card under All sponsors, the reports a card drawn even when it is empty', array_map( $to_s, array( array( 'tab' => 'offers' ), array( 'tab' => 'interests' ), array( 'tab' => 'reports' ) ) ), array( $offers, $page . '?wpcpm_view=sponsors#wpcpm-interests', $page . '?wpcpm_card=sponsor-reports#wpcpm-sponsor-reports' ) );
ck( 'one offer, which the email about a code that did not work names, opens on who claimed, where the code is dealt with; a value that is no number is the list', array( $to_s( array( 'tab' => 'offers', 'wpcpm_sponsor_offers_one' => '77' ) ), $to_s( array( 'tab' => 'offers', 'wpcpm_sponsor_offers_one' => 'x' ) ) ), array( $offers . '&wpcpm_sponsor_offers_one=77&wpcpm_sponsor_offers_part=claims', $offers ) );
$view = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-offers-view.php' );
ck( 'and its arguments are the offers view\'s own', array( WPCPM_Admin_Redirects::ARG_ONE_OFFER, substr_count( $view, "const ARG_ONE = 'wpcpm_sponsor_offers_one';" ), WPCPM_Admin_Redirects::OFFER_CLAIMS, substr_count( $view, "const ARG_PART = 'wpcpm_sponsor_offers_part';" ), substr_count( $view, "const PART_CLAIMS = 'claims';" ) ), array( 'wpcpm_sponsor_offers_one', 1, array( 'wpcpm_sponsor_offers_part' => 'claims' ), 1, 1 ) );
ck( 'one report opens in the editor, whatever the tab', array( $to_s( array( 'tab' => 'reports', 'wpcpm_sreport' => '41' ) ), $to_s( array( 'wpcpm_sreport' => 'x' ) ) ), array( $sponsors . '&wpcpm_sreport=41#wpcpm-sreport-editor', $page ) );
$GLOBALS['views_off'] = array( 'sponsors', 'sponsor-offers' );
ck( 'a view the site does not draw is no new place', array_map( $to_s, array( array( 'tab' => 'sponsors' ), array( 'edit' => $company ), array( 'tab' => 'offers' ) ) ), array( '', '', '' ) );
$GLOBALS['views_off'] = array();

$is   = 'https://example.test/wp-admin/admin.php?page=wpcpm-sponsors';
$asks = static function () use ( $company ) {
	return array(
		WPCPM_Admin_Redirects::sponsors(),
		WPCPM_Admin_Redirects::sponsors( 'queue', array(), 'sponsor-posts', 'wpcpm-sponsor-posts' ),
		WPCPM_Admin_Redirects::sponsors( 'queue', array( 'wpcpm_sapp_id' => 905 ) ),
		WPCPM_Admin_Redirects::sponsors( 'sponsors', array( 'edit' => $company ) ),
		WPCPM_Admin_Redirects::sponsors( 'offers' ),
		WPCPM_Admin_Redirects::sponsors( 'offers', array( WPCPM_Admin_Redirects::ARG_ONE_OFFER => 77 ) ),
		WPCPM_Admin_Redirects::sponsors( 'offers', array(), 'offers-low' ),
	);
};
$were = array( $is, $is . '&tab=queue#wpcpm-sponsor-posts', $is . '&tab=queue&wpcpm_sapp_id=905', $is . '&tab=sponsors&edit=' . $company, $is . '&tab=offers', $is . '&tab=offers&wpcpm_sponsor_offers_one=77', $is . '&tab=offers' );
$GLOBALS['sponsors_here'] = false;
ck( 'while the move of the sponsors to the site is not complete the screen has not moved, and the plugin\'s links lead to it', array( WPCPM_Admin_Redirects::sponsors_moved(), $asks(), $open( 'wpcpm-sponsors', array( 'page' => 'wpcpm-sponsors' ) ) ), array( false, $were, 'left to WordPress' ) );
$GLOBALS['sponsors_here'] = true;
$GLOBALS['admin_page']    = '';
ck( 'nor while the dashboard\'s page is missing', array( WPCPM_Admin_Redirects::sponsors_moved(), $asks() ), array( false, $were ) );
$GLOBALS['admin_page'] = $page;
$GLOBALS['people']     = false;
ck( 'it moves whether or not the site keeps the students\' record: every link leads to the new place, a card where one is named', array( WPCPM_Admin_Redirects::sponsors_moved(), $asks() ), array( true, array( $page, $page . '?wpcpm_card=sponsor-posts#wpcpm-sponsor-posts', $page . '?wpcpm_sapp_id=905#wpcpm-sponsor-application-905', $sponsors . '&wpcpm_sponsor=' . $company . '&wpcpm_sponsor_page=record#wpcpm-sponsor-record', $offers, $offers . '&wpcpm_sponsor_offers_one=77&wpcpm_sponsor_offers_part=claims', $offers . '&wpcpm_card=offers-low#wpcpm-offers-low' ) ) );
$GLOBALS['people'] = true;
ck( 'and an old address opened leads to the new place, for an Administrator', $open( 'wpcpm-sponsors', array( 'page' => 'wpcpm-sponsors', 'tab' => 'sponsors', 'edit' => $company ) ), '302 ' . $sponsors . '&wpcpm_sponsor=' . $company . '&wpcpm_sponsor_page=record#wpcpm-sponsor-record' );
$GLOBALS['manages'] = false;
ck( 'anybody else gets WordPress\'s refusal', $open( 'wpcpm-sponsors', array( 'page' => 'wpcpm-sponsors' ) ), 'left to WordPress' );
$GLOBALS['manages'] = true;

// The Track Builder's screen: each of its addresses has one page of the dashboard's view, and a question's column goes over letter for letter.
$ib     = 'wpcpm-tool-track-builder';
$tracks = $page . '?wpcpm_view=tracks';
$built  = static function ( array $query ) use ( $open, $ib ) { return $open( $ib, array( 'page' => $ib ) + $query ); };
ck( 'each address of the Track Builder\'s old screen leads to its page on the dashboard', array_map( $built, array(
	'the list'  => array(),
	'new'       => array( 'wpcpm_new' => '1' ),
	'a copy'    => array( 'wpcpm_duplicate' => '13' ),
	'a track'   => array( 'wpcpm_track' => '13' ),
	'a lesson'  => array( 'wpcpm_track' => '13', 'wpcpm_lesson' => '77' ),
	'a column'  => array( 'wpcpm_track' => '13', 'wpcpm_question' => 'Your blog' ),
	'preview'   => array( 'wpcpm_preview' => '13' ),
	'publish'   => array( 'wpcpm_publish' => '13' ),
	'history'   => array( 'wpcpm_history' => '13' ),
	'no number' => array( 'wpcpm_track' => 'x"y', 'wpcpm_question' => array( 'a list' ) ),
) ), array(
	'the list'  => '302 ' . $tracks,
	'new'       => '302 ' . $tracks . '&wpcpm_new=1',
	'a copy'    => '302 ' . $tracks . '&wpcpm_duplicate=13',
	'a track'   => '302 ' . $tracks . '&wpcpm_track=13',
	'a lesson'  => '302 ' . $tracks . '&wpcpm_track=13&wpcpm_track_page=questions&wpcpm_group=onboarding&wpcpm_lesson=77',
	'a column'  => '302 ' . $tracks . '&wpcpm_track=13&wpcpm_question=Your%20blog',
	'preview'   => '302 ' . $tracks . '&wpcpm_track=13&wpcpm_track_page=preview',
	'publish'   => '302 ' . $tracks . '&wpcpm_track=13&wpcpm_track_page=publish',
	'history'   => '302 ' . $tracks . '&wpcpm_track=13&wpcpm_track_page=history',
	'no number' => '302 ' . $tracks,
) );
$odd = array( 'Company ', 'Ads & posts', 'A+B tests', 'Talk #2', '100% done', '50%20 off', 'Slack/GitHub notes', 'Café notes', 'CAPITALS and small', 'It\'s "quoted"', 'back\\slash' );
ck( 'a question\'s column arrives letter for letter, whatever it holds', array_map( static function ( $column ) use ( $built ) {
	parse_str( (string) parse_url( $built( array( 'wpcpm_track' => '13', 'wpcpm_question' => $column ) ), PHP_URL_QUERY ), $read );
	return $read['wpcpm_question'] ?? null;
}, $odd ), $odd );
$GLOBALS['manages'] = false;
ck( 'anybody but an Administrator gets WordPress\'s refusal', $built( array( 'wpcpm_track' => '13' ) ), 'left to WordPress' );
$GLOBALS['manages'] = true;
$GLOBALS['people']  = false;
$ib_airtable        = $built( array( 'wpcpm_track' => '13' ) );
$GLOBALS['people']     = true;
$GLOBALS['admin_page'] = '';
ck( 'and the old screen is left alone while Airtable keeps the record, and while the dashboard\'s page is missing', array( $ib_airtable, $built( array( 'wpcpm_track' => '13' ) ) ), array( 'left to WordPress', 'left to WordPress' ) );
$GLOBALS['admin_page'] = $page;

// The plugin's own three: the old Overview, Administrators and Tools (the owner, 31 December 2026).
$program = static function ( array $get ) {
	$_GET = $get;
	try {
		WPCPM_Admin_Redirects::handle_program_page();
	} catch ( Went $went ) {
		return $went->getMessage();
	} finally {
		$_GET = array();
	}
	return 'left to WordPress';
};
$users      = '302 https://example.test/wp-admin/users.php?role=administrator';
$admins     = 'wpcpm-administrators';
$there      = array( $program( array( 'page' => 'wpcpm' ) ), $open( 'wpcpm-tools', array( 'page' => 'wpcpm-tools' ) ), $open( $admins, array( 'page' => $admins ) ), $open( $admins, array( 'page' => $admins, 'tab' => 'capabilities' ) ) );
$GLOBALS['admin_page'] = '';
$not_there  = array( $program( array( 'page' => 'wpcpm' ) ), $open( 'wpcpm-tools', array( 'page' => 'wpcpm-tools' ) ), $open( $admins, array( 'page' => $admins ) ) );
$GLOBALS['admin_page'] = $page;
$GLOBALS['manages']    = false;
$no_right   = array( $program( array( 'page' => 'wpcpm' ) ), $open( 'wpcpm-tools', array( 'page' => 'wpcpm-tools' ) ), $open( $admins, array( 'page' => $admins ) ) );
$GLOBALS['manages']    = true;
ck( 'the plugin\'s own address and Tools open the dashboard\'s Overview, and Administrators WordPress\'s own list of them, both its tabs', $there, array( '302 ' . $page, '302 ' . $page, $users, $users ) );
ck( 'while the dashboard\'s page is missing the plugin\'s own address opens Settings, which says so, Administrators still opens that list, and Tools is a page of the menu', $not_there, array( '302 https://example.test/wp-admin/admin.php?page=wpcpm-settings', 'left to WordPress', $users ) );
ck( 'and somebody who cannot manage the program is taken nowhere', $no_right, array_fill( 0, 3, 'left to WordPress' ) );
$GLOBALS['lists_users'] = false;
$no_list = array( $open( $admins, array( 'page' => $admins ) ), $open( $admins, array( 'page' => $admins, 's' => 'ana' ) ) );
$GLOBALS['admin_page'] = '';
$no_list[] = $open( $admins, array( 'page' => $admins ) );
$GLOBALS['admin_page']  = $page;
$GLOBALS['lists_users'] = true;
ck( 'somebody who manages the program and may not open the list of accounts is taken to the dashboard\'s Overview, or to Settings while its page is missing, never to a refusal', $no_list, array( '302 ' . $page, '302 ' . $page, '302 https://example.test/wp-admin/admin.php?page=wpcpm-settings' ) );
ck( 'the search on Administrators goes along, cleaned and encoded, and nothing else of the address does', array(
	$open( $admins, array( 'page' => $admins, 's' => 'ana+b&c@example.org', 'orderby' => 'login', 'paged' => '3' ) ),
	$open( $admins, array( 'page' => $admins, 's' => '<b>Ana</b> Example' ) ),
	$open( $admins, array( 'page' => $admins, 's' => array( 'x' ) ) ),
), array( $users . '&s=ana%2Bb%26c%40example.org', $users . '&s=Ana%20Example', $users ) );

// No other file of the plugin writes one of the four screens' addresses, so none can be left behind; and no text sends
// anybody to one of them but those the site says only while the screen is still there: an Airtable sync's, by its words,
// and the ones named below.
$written = array();
$named   = array();
$sent    = array();
$mentored = array();
$sponsored = array();
$own     = array();
$read    = 0;
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WPCPM_PLUGIN_DIR . 'includes', FilesystemIterator::SKIP_DOTS ) ) as $file ) {
	if ( 'php' !== $file->getExtension() ) { continue; }
	++$read;
	foreach ( token_get_all( (string) file_get_contents( $file->getPathname() ) ) as $token ) {
		if ( ! is_array( $token ) || ! in_array( $token[0], array( T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML ), true ) ) { continue; }
		if ( 1 === preg_match( '/wpcpm-(?:institutions|students|mentors)(?![\w-])|^[\'"]wpcpm-sponsors[\'"]$|page=wpcpm-sponsors(?![\w-])/', $token[1] ) ) { $written[] = $file->getBasename(); }
		if ( 1 === preg_match( '/wpcpm-administrators(?![\w-])|page=wpcpm(?:-tools)?(?![\w-])/', $token[1] ) ) { $own[] = $file->getBasename(); }
		if ( 1 === preg_match( '/Students (?:and \w+ )?screen|and Students screens|Students > |(?:Interests|Registrations) tab/', $token[1] ) && 1 !== preg_match( '/Airtable|\bsync|mentors run/', $token[1] ) ) { $sent[] = $token[1]; }
		if ( 1 === preg_match( '/Mentors (?:and \w+ )?screen|and Mentors screens|Mentors > |Engagement tab/', $token[1] ) && 1 !== preg_match( '/Airtable|\bsync|\bA run\b/', $token[1] ) ) { $mentored[] = $token[1]; }
		if ( 1 === preg_match( '/Sponsors (?:and \w+ )?screen|Sponsors > |Tier box|Handbook listing tab/', $token[1] ) ) { $sponsored[] = $file->getBasename() . ': ' . $token[1]; }
		if ( false !== strpos( $token[1], 'Institutions screen' ) && false === strpos( $token[1], 'Sync and storage tab' ) ) { $named[] = $token[1]; }
	}
}
ck( 'the whole plugin is read', $read > 200, true );
ck( 'no other file writes one of the four screens\' addresses', array_values( array_unique( $written ) ), array( 'class-wpcpm-admin-redirects.php' ) );
ck( 'nor one of the plugin\'s own three', array_values( array_unique( $own ) ), array( 'class-wpcpm-admin-redirects.php' ) );
ck( 'and the one text that names the screen is its own link, drawn only until it has moved', $named, array( "'Open on the Institutions screen'" ) );
ck( 'and so is the Students screen, but in the texts that speak of the sync or the base, said only while they are in use', $sent, array( "'Open on the Students screen'" ) );
ck( 'and the Mentors screen: the row that opens it and the way to its engagement, both drawn only until it has moved', $mentored, array( "'on the Mentors screen'", "'Open the Mentors screen\\'s Engagement tab'" ) );
// Each of these has another text beside it, chosen by `sponsors_moved()`, and the suite of its class draws both.
sort( $sponsored );
ck( 'and the Sponsors screen: the texts that send an Administrator to it, each drawn only until it has moved', $sponsored, array(
	"class-wpcpm-administrators-cards.php: 'Open on the Sponsors screen'",
	"class-wpcpm-overview-lines.php: 'Open on the Sponsors screen'",
	"class-wpcpm-sponsor-application.php: 'Nothing was approved. The contact address already belongs to an account on this site, so approving would hand that person a sponsor\\'s dashboard. Ask the company for another address, or, if the company is already a sponsor here, attach the existing account on purpose from Manage accounts on the Sponsors screen\\'s Accounts tab.'",
	"class-wpcpm-sponsor-application.php: 'The site already holds a sponsor with this name or website, and approving creates a second one. If it is the same company, reject this application and attach the person\\'s account from Manage accounts on the Sponsors screen\\'s Accounts tab, or use Create account on its No account view for an Approved sponsor with no account.'",
	"class-wpcpm-sponsor-application.php: 'These sponsors match on the name or on the website host. Approving creates a second record: if this is the same company, reject the application and attach the person\\'s account from Manage accounts on the Sponsors screen\\'s Accounts tab, or use Create account on its No account view for an Approved sponsor with no account.'",
	"class-wpcpm-sponsor-posts.php: 'Posting is off for this sponsor. Switch it on from Manage accounts on the Sponsors screen\\'s Accounts tab.'",
) );

// Header notices, the tool that became Notices under Program updates. Its own suite, bin/test-notices-view.php, opens the address.
$notices_at = $page . '?wpcpm_view=updates&wpcpm_updates=notices';
$GLOBALS['on_site'] = $GLOBALS['people'] = $GLOBALS['sponsors_here'] = false;
$notices_to = array( WPCPM_Admin_Redirects::notices_moved(), WPCPM_Admin_Redirects::target( array( 'page' => 'wpcpm-tool-header-notices' ) ) );
$GLOBALS['admin_page'] = '';
$notices_to = array_merge( $notices_to, array( WPCPM_Admin_Redirects::notices_moved(), WPCPM_Admin_Redirects::target( array( 'page' => 'wpcpm-tool-header-notices' ) ) ) );
$GLOBALS['admin_page'] = $page;
ck( 'the Header notices tool is Notices, whichever records the site keeps; while the dashboard\'s page is missing its address leads nowhere', $notices_to, array( true, $notices_at, false, '' ) );
ck( 'the address of a tool that is still in wp-admin is left alone, and so is the Track Builder\'s until it has moved', array( WPCPM_Admin_Redirects::target( array( 'page' => 'wpcpm-tool-duplicate-finder' ) ), WPCPM_Admin_Redirects::tracks_moved(), WPCPM_Admin_Redirects::target( array( 'page' => $ib ) ) ), array( '', false, '' ) );
$notices_named = array();
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WPCPM_PLUGIN_DIR . 'includes', FilesystemIterator::SKIP_DOTS ) ) as $file ) {
	if ( 'php' === $file->getExtension() && false !== strpos( (string) file_get_contents( $file->getPathname() ), 'wpcpm-tool-header-notices' ) ) { $notices_named[] = $file->getBasename(); }
}
ck( 'and no other file writes its old address', $notices_named, array( 'class-wpcpm-admin-redirects.php' ) );

printf( "\n%s (%d checks)\n", $fail ? sprintf( '%d FAILED', $fail ) : 'ALL PASS', $total );
exit( $fail ? 1 : 0 );
