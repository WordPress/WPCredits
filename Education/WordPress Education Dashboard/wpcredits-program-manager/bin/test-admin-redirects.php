<?php
/**
 * Where an address of a retired wp-admin screen leads now (1.123.139).
 *
 * What this pins: every form of the Institutions screen's address, from its tabs, its emails and its
 * links, has one new place on the Administrator Dashboard; a value in the address that is no record and
 * no number is dropped, never carried; an address the table does not know answers '', so the caller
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
function current_user_can( $cap ) { return 'manage_wpcredits' === $cap && $GLOBALS['manages']; }
function add_action( $hook, $callback, $priority = 10 ) { $GLOBALS['hooked'][ $hook ][] = $callback; }
class Went extends Exception {}
function wp_safe_redirect( $url, $status = 302 ) { throw new Went( $status . ' ' . $url ); }

class WPCPM_Roles { const CAP_MANAGE = 'manage_wpcredits'; }
class WPCPM_Administrators_Cards { public static function site_keeps_all() { return $GLOBALS['on_site']; } }
class WPCPM_Mentors_Sync {
	public static function is_record_id( $v ) { return 1 === preg_match( '/^rec[A-Za-z0-9]{14}$/', (string) $v ); }
}
class WPCPM_Administrators_Dashboard {
	const ARG_INSTITUTION = 'wpcpm_institution';
	public static function page_url() { return (string) $GLOBALS['admin_page']; }
	public static function is_view( $view ) { return ! in_array( (string) $view, $GLOBALS['views_off'], true ); }
	public static function application_url( $id ) { return self::page_url() . '?wpcpm_app_id=' . (int) $id . '#wpcpm-application-' . (int) $id; }
	public static function view_url( $view = 'overview' ) { return 'overview' === $view ? self::page_url() : self::page_url() . '?wpcpm_view=' . $view; }
	public static function card_url( $card, $item = '' ) { require_once __DIR__ . '/stubs/card-url.php'; return wpcpm_test_card_url( self::page_url(), $card, $item ); }
}

class WPCPM_Institutions_Dashboard {
	public static function page_url() { return (string) $GLOBALS['school_page']; }
	public static function card_url( $card, $record ) { return '' === $GLOBALS['school_page'] ? '' : $GLOBALS['school_page'] . '?wpcpm_institution_view=' . $record . '#wpcpm-' . $card; }
}

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-admin-redirects.php';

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
$GLOBALS['manages']     = true;
$GLOBALS['admin_page']  = $page;
$GLOBALS['school_page'] = 'https://example.test/institution-dashboard/';
$GLOBALS['views_off']   = array();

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
ck( 'Checks and storage is the card that runs the check and the storage test', to( array( 'tab' => 'sync' ) ), $page . '?wpcpm_view=watch#wpcpm-health' );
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
$GLOBALS['manages'] = false;
ck( 'anybody else gets WordPress\'s refusal', $open( 'wpcpm-institutions', $tab ), 'left to WordPress' );
$GLOBALS['manages'] = true;
ck( 'so does a name that only reads as the screen\'s, and another screen', array( $open( 'WPCPM-institutions', $tab ), $open( 'wpcpm-students', array( 'page' => 'wpcpm-students' ) ) ), array( 'left to WordPress', 'left to WordPress' ) );
$GLOBALS['on_site'] = false;
ck( 'and the screen itself while it has not moved', $open( 'wpcpm-institutions', $tab ), 'left to WordPress' );

// No other file of the plugin writes the screen's address, so none can be left behind; and no text sends anybody to the
// screen but the two an Airtable sync needs, which the site says only while that sync still runs.
$written = array();
$named   = array();
$read    = 0;
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WPCPM_PLUGIN_DIR . 'includes', FilesystemIterator::SKIP_DOTS ) ) as $file ) {
	if ( 'php' !== $file->getExtension() ) { continue; }
	++$read;
	foreach ( token_get_all( (string) file_get_contents( $file->getPathname() ) ) as $token ) {
		if ( ! is_array( $token ) || ! in_array( $token[0], array( T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML ), true ) ) { continue; }
		if ( 1 === preg_match( '/wpcpm-institutions(?![\w-])/', $token[1] ) ) { $written[] = $file->getBasename(); }
		if ( false !== strpos( $token[1], 'Institutions screen' ) && false === strpos( $token[1], 'Sync and storage tab' ) ) { $named[] = $token[1]; }
	}
}
ck( 'the whole plugin is read', $read > 200, true );
ck( 'no other file writes the screen\'s address', array_values( array_unique( $written ) ), array( 'class-wpcpm-admin-redirects.php' ) );
ck( 'and the one text that names the screen is its own link, drawn only until it has moved', $named, array( "'Open on the Institutions screen'" ) );

printf( "\n%s (%d checks)\n", $fail ? sprintf( '%d FAILED', $fail ) : 'ALL PASS', $total );
exit( $fail ? 1 : 0 );
