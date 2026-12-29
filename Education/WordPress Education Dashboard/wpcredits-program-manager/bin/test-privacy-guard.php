<?php
/**
 * WPCPM_Privacy_Guard: the three doors WordPress leaves open on a site full of real names.
 *
 * `?author=N` answers 200 for every existing account with the display name as its title, which
 * the syncs set to the person's real name; `redirect_canonical()` then 301s to `/author/<login>/`
 * for anyone who authored a published row of any type, and the plugin stored calls, notes and
 * audit rows as published with the person as author. The users REST route and the users sitemap
 * are the same list through two more doors. The guard closes all three for anybody without the
 * manage capability, and flips the rows written before it to `private` once.
 *
 * Run from the plugin root:  php bin/test-privacy-guard.php
 */
if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );

$GLOBALS['hooks']    = array();
$GLOBALS['filters']  = array();
$GLOBALS['manage']   = false;
$GLOBALS['uid']      = 0;
$GLOBALS['author']   = false;
$GLOBALS['status']   = array();
$GLOBALS['nocache']  = 0;
$GLOBALS['opts']     = array();
$GLOBALS['ended']    = 0;
$GLOBALS['db']       = array();

class WP_Error {
	private $code, $message, $data;
	public function __construct( $c = '', $m = '', $d = null ) { $this->code = $c; $this->message = $m; $this->data = $d; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}
class WP_Query {
	public $is_404 = false;
	public function set_404() { $this->is_404 = true; }
}
class WP_REST_Request {
	private $route, $params;
	public function __construct( $route, $params = array() ) { $this->route = $route; $this->params = $params; }
	public function get_route() { return $this->route; }
	public function get_param( $k ) { return isset( $this->params[ $k ] ) ? $this->params[ $k ] : null; }
}
class WP_REST_Controller {}
class WP_REST_Users_Controller extends WP_REST_Controller {}
class Example_Users_Controller extends WP_REST_Users_Controller {}
class WP_REST_Posts_Controller extends WP_REST_Controller {}
class WPCPM_Roles { const CAP_MANAGE = 'wpcpm_manage_program'; }
class WPCPM_Mentor_Calls { const POST_TYPE = 'wpcpm_mentor_call'; }
class WPCPM_Mentor_Notes { const POST_TYPE = 'wpcpm_mentor_note'; }
class WPCPM_Institution_Audit { const POST_TYPE = 'wpcpm_audit_entry'; }
class WPCPM_Institution_Record { const POST_TYPE = 'wpcpm_inst_record'; }
class WPCPM_Institution_Talk_Notes { const POST_TYPE = 'wpcpm_inst_note'; }
class WPCPM_Institution_Leads { const POST_TYPE = 'wpcpm_inst_lead'; }
class WPCPM_Mentor_Records { const POST_TYPE = 'wpcpm_mentor_rec'; }
class WPCPM_Person_Notes { const POST_TYPE = 'wpcpm_person_note'; }
class WPCPM_Enrollments { const POST_TYPE = 'wpcpm_enrollment'; public static function find_by_key( $key, $with_removed = false ) { return 0; } }
class WPCPM_Grad_Snapshots { const POST_TYPE = 'wpcpm_grad_snapshot'; }
class FakeDB {
	public $posts = 'wp_posts';
	public $updates = array();
	public function prepare( $q, ...$a ) { return vsprintf( str_replace( '%s', "'%s'", $q ), $a ); }
	public function get_col( $q ) { $ids = array(); foreach ( $GLOBALS['db'] as $id => $row ) { if ( false !== strpos( $q, "'" . $row['type'] . "'" ) && 'publish' === $row['status'] ) { $ids[] = $id; } } return $ids; }
	public function update( $table, $data, $where ) { $n = 0; foreach ( $GLOBALS['db'] as $id => $row ) { if ( $row['type'] === $where['post_type'] && $row['status'] === $where['post_status'] ) { $GLOBALS['db'][ $id ]['status'] = $data['post_status']; ++$n; } } $this->updates[] = $where['post_type']; return $n; }
}
$wpdb = new FakeDB();

function add_action( $hook, $callback, $priority = 10, $args = 1 ) { $GLOBALS['hooks'][] = array( $hook, $priority ); }
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) { $GLOBALS['hooks'][] = array( $hook, $priority ); $GLOBALS['filters'][ $hook ] = array( $callback, $args ); }
function is_author() { return $GLOBALS['author']; }
require_once __DIR__ . '/stubs/caps.php';
function is_user_logged_in() { return $GLOBALS['uid'] > 0; }
function get_current_user_id() { return $GLOBALS['uid']; }
function status_header( $code ) { $GLOBALS['status'][] = (int) $code; }
function nocache_headers() { ++$GLOBALS['nocache']; }
function apply_filters( $tag, $value ) { return $value; }
function get_404_template() { return '/nonexistent/404.php'; }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function clean_post_cache( $id ) {}
function rest_authorization_required_code() { return $GLOBALS['uid'] > 0 ? 403 : 401; }
function __( $s, $d = null ) { return $s; }

require WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-privacy-guard.php';

$total = 0;
$fails = 0;
function ck( $label, $actual, $expected ) {
	global $total, $fails;
	++$total;
	if ( $actual === $expected ) {
		echo "ok   $label\n";
		return;
	}
	++$fails;
	echo "FAIL $label\n     got:  " . var_export( $actual, true ) . "\n     want: " . var_export( $expected, true ) . "\n";
}

WPCPM_Privacy_Guard::for_tests( function () { ++$GLOBALS['ended']; } );

echo "=== The hooks, and the one priority that matters ===\n";

WPCPM_Privacy_Guard::init();
$author_guard = null;
foreach ( $GLOBALS['hooks'] as $hook ) { if ( 'template_redirect' === $hook[0] ) { $author_guard = $hook[1]; } }
ck( 'the author guard runs on template_redirect', is_int( $author_guard ), true );
ck( 'before redirect_canonical() at priority 10, so the 301 to /author/<login>/ never fires', $author_guard < 10, true );
ck( 'the users sitemap provider filter is taken', in_array( array( 'wp_sitemaps_add_provider', 10 ), $GLOBALS['hooks'], true ), true );
ck( 'and the REST dispatch filter', in_array( array( 'rest_pre_dispatch', 10 ), $GLOBALS['hooks'], true ), true );

echo "\n=== Author archives ===\n";

$wp_query = new WP_Query();
$GLOBALS['author'] = true;
$GLOBALS['manage'] = false;
WPCPM_Privacy_Guard::deny_author_archives();
ck( 'a visitor asking for an author archive gets a 404', $GLOBALS['status'], array( 404 ) );
ck( 'with no-cache headers, so no cache keeps a 200 for them', $GLOBALS['nocache'], 1 );
ck( 'the main query is told it is a 404', $wp_query->is_404, true );
ck( 'and the request ends there', $GLOBALS['ended'], 1 );

$GLOBALS['status'] = array();
$GLOBALS['manage'] = true;
WPCPM_Privacy_Guard::deny_author_archives();
ck( 'a program manager still reaches the archive', $GLOBALS['status'], array() );

$GLOBALS['manage'] = false;
$GLOBALS['author'] = false;
WPCPM_Privacy_Guard::deny_author_archives();
ck( 'and a page that is not an archive is untouched', $GLOBALS['status'], array() );

echo "\n=== The users sitemap and the users REST route ===\n";

ck( 'the users provider is dropped', WPCPM_Privacy_Guard::drop_users_sitemap( 'provider', 'users' ), false );
ck( 'and every other provider kept', WPCPM_Privacy_Guard::drop_users_sitemap( 'provider', 'posts' ), 'provider' );

$refused = WPCPM_Privacy_Guard::refuse_user_routes( null, null, new WP_REST_Request( '/wp/v2/users' ) );
ck( 'a visitor listing users is refused', $refused instanceof WP_Error ? $refused->get_error_data()['status'] : 'allowed', 401 );
$refused = WPCPM_Privacy_Guard::refuse_user_routes( null, null, new WP_REST_Request( '/wp/v2/users/7' ) );
ck( 'and reading one user', $refused instanceof WP_Error, true );
$GLOBALS['uid'] = 7;
ck( 'a signed-in person may read their own record', WPCPM_Privacy_Guard::refuse_user_routes( null, null, new WP_REST_Request( '/wp/v2/users/7' ) ), null );
ck( 'and /me', WPCPM_Privacy_Guard::refuse_user_routes( null, null, new WP_REST_Request( '/wp/v2/users/me' ) ), null );
$refused = WPCPM_Privacy_Guard::refuse_user_routes( null, null, new WP_REST_Request( '/wp/v2/users/8' ) );
ck( 'but not somebody else\'s', $refused instanceof WP_Error ? $refused->get_error_data()['status'] : 'allowed', 403 );
ck( 'nor the list', WPCPM_Privacy_Guard::refuse_user_routes( null, null, new WP_REST_Request( '/wp/v2/users' ) ) instanceof WP_Error, true );
$GLOBALS['manage'] = true;
ck( 'a manager may list users', WPCPM_Privacy_Guard::refuse_user_routes( null, null, new WP_REST_Request( '/wp/v2/users' ) ), null );
$GLOBALS['manage'] = false;
ck( 'other routes pass through untouched', WPCPM_Privacy_Guard::refuse_user_routes( null, null, new WP_REST_Request( '/wp/v2/posts' ) ), null );
ck( 'and a result already decided is left alone', WPCPM_Privacy_Guard::refuse_user_routes( 'decided', null, new WP_REST_Request( '/wp/v2/users' ) ), 'decided' );

echo "\n=== The users routes, compared as core matches them ===\n";

$route_answer = function ( $route ) {
	$r = WPCPM_Privacy_Guard::refuse_user_routes( null, null, new WP_REST_Request( $route ) );
	return $r instanceof WP_Error ? array( $r->get_error_code(), $r->get_error_message(), $r->get_error_data()['status'] ) : $r;
};
$refusal = function ( $status ) {
	return array( 'rest_forbidden', 'Sorry, you are not allowed to list users on this site.', $status );
};

foreach ( array( 0 => 401, 7 => 403 ) as $who => $status ) {
	$GLOBALS['uid'] = $who;
	$label          = $who ? 'a signed-in person without the manage capability' : 'a visitor';
	foreach ( array( '/wp/v2/Users', '/WP/V2/USERS', '/Wp/v2/users/8', '/wp/v2/USERS/8/application-passwords' ) as $route ) {
		ck( "$route is refused to $label, with the same answer", $route_answer( $route ), $refusal( $status ) );
	}
}
$GLOBALS['uid'] = 0;
ck( 'a visitor asking for /wp/v2/USERS/me is refused', $route_answer( '/wp/v2/USERS/me' ), $refusal( 401 ) );
$GLOBALS['uid'] = 7;
ck( '/wp/v2/USERS/me is its owner\'s', $route_answer( '/wp/v2/USERS/me' ), null );
ck( '/WP/V2/USERS/ME too', $route_answer( '/WP/V2/USERS/ME' ), null );
ck( '/WP/V2/USERS/7 is its owner\'s', $route_answer( '/WP/V2/USERS/7' ), null );
ck( 'and /Wp/V2/Users/7/application-passwords', $route_answer( '/Wp/V2/Users/7/application-passwords' ), null );
$GLOBALS['manage'] = true;
foreach ( array( '/wp/v2/Users', '/WP/V2/USERS', '/Wp/v2/users/8', '/wp/v2/USERS/me' ) as $route ) {
	ck( "a holder of the manage capability passes $route", $route_answer( $route ), null );
}
$GLOBALS['manage'] = false;

echo "\n=== The lower-case routes answer as they did ===\n";

$GLOBALS['uid'] = 0;
ck( 'a visitor: /wp/v2/users', $route_answer( '/wp/v2/users' ), $refusal( 401 ) );
ck( 'a visitor: /wp/v2/users/7', $route_answer( '/wp/v2/users/7' ), $refusal( 401 ) );
ck( 'a visitor: /wp/v2/users/me', $route_answer( '/wp/v2/users/me' ), $refusal( 401 ) );
ck( 'a visitor: /wp/v2/users/me/application-passwords', $route_answer( '/wp/v2/users/me/application-passwords' ), $refusal( 401 ) );
ck( 'a visitor: /wp/v2/usersx is another route', $route_answer( '/wp/v2/usersx' ), null );
$GLOBALS['uid'] = 7;
ck( 'signed in: /wp/v2/users', $route_answer( '/wp/v2/users' ), $refusal( 403 ) );
ck( 'signed in: /wp/v2/users/8', $route_answer( '/wp/v2/users/8' ), $refusal( 403 ) );
ck( 'signed in: /wp/v2/users/7', $route_answer( '/wp/v2/users/7' ), null );
ck( 'signed in: /wp/v2/users/me', $route_answer( '/wp/v2/users/me' ), null );
ck( 'signed in: /wp/v2/users/7/application-passwords', $route_answer( '/wp/v2/users/7/application-passwords' ), null );
ck( 'signed in: /wp/v2/users/8/application-passwords', $route_answer( '/wp/v2/users/8/application-passwords' ), $refusal( 403 ) );
ck( 'a posts route passes', $route_answer( '/wp/v2/posts' ), null );
ck( 'and a plugin route', $route_answer( '/wpcredits/v1/students' ), null );

echo "\n=== The handler WordPress matched decides ===\n";

$handler_answer = function ( $controller, $method, $route, $params = array(), $response = null ) {
	$handler = array( 'callback' => array( $controller, $method ) );
	$r       = WPCPM_Privacy_Guard::refuse_user_handler( $response, $handler, new WP_REST_Request( $route, $params ) );
	return $r instanceof WP_Error ? array( $r->get_error_code(), $r->get_error_message(), $r->get_error_data()['status'] ) : $r;
};
$users = new WP_REST_Users_Controller();
$posts = new WP_REST_Posts_Controller();

foreach ( array( 0 => 401, 7 => 403 ) as $who => $status ) {
	$GLOBALS['uid'] = $who;
	$label          = $who ? 'a signed-in person' : 'a visitor';
	ck( "the users list is refused to $label whatever the route says", $handler_answer( $users, 'get_items', '/anything/at/all' ), $refusal( $status ) );
	ck( "and somebody else's record, to $label", $handler_answer( $users, 'get_item', '/x', array( 'id' => 8 ) ), $refusal( $status ) );
	ck( "and a controller that extends the users controller, to $label", $handler_answer( new Example_Users_Controller(), 'get_items', '/elsewhere' ), $refusal( $status ) );
	ck( "a writer of somebody else's record, to $label", $handler_answer( $users, 'update_item', '/x', array( 'id' => 8 ) ), $refusal( $status ) );
}
$GLOBALS['uid'] = 0;
ck( 'a visitor\'s "current user" is refused', $handler_answer( $users, 'get_current_item', '/x' ), $refusal( 401 ) );
ck( 'a visitor gets no record by id 0', $handler_answer( $users, 'get_item', '/x', array( 'id' => 0 ) ), $refusal( 401 ) );
$GLOBALS['uid'] = 7;
ck( 'the current user\'s own record passes', $handler_answer( $users, 'get_current_item', '/x' ), null );
ck( 'and a write to it', $handler_answer( $users, 'update_current_item', '/x' ), null );
ck( 'their record by their own id passes', $handler_answer( $users, 'get_item', '/x', array( 'id' => '7' ) ), null );
ck( 'and a write to it', $handler_answer( $users, 'update_item', '/x', array( 'id' => 7 ) ), null );
ck( 'but the list with id=7 in the query is still the list', $handler_answer( $users, 'get_items', '/x', array( 'id' => 7 ) ), $refusal( 403 ) );
$GLOBALS['manage'] = true;
ck( 'a holder of the manage capability passes the list', $handler_answer( $users, 'get_items', '/x' ), null );
ck( 'and somebody else\'s record', $handler_answer( $users, 'get_item', '/x', array( 'id' => 8 ) ), null );
$GLOBALS['manage'] = false;
ck( 'a handler of another controller passes', $handler_answer( $posts, 'get_items', '/wp/v2/users' ), null );
ck( 'a handler that is no method passes', WPCPM_Privacy_Guard::refuse_user_handler( null, array( 'callback' => 'strlen' ), new WP_REST_Request( '/x' ) ), null );
ck( 'an answer another filter gave goes through', $handler_answer( $users, 'get_items', '/x', array(), 'decided' ), 'decided' );
ck( 'and the filter is taken on rest_request_before_callbacks', in_array( array( 'rest_request_before_callbacks', 10 ), $GLOBALS['hooks'], true ), true );
$GLOBALS['uid'] = 7;

echo "\n=== Core's user abilities are offered to nobody ===\n";

// WordPress 7.2 registers `core/users-query`, public, and answers it to any signed-in account with
// the people who have published; the ones WordPress is adding, to create, change and delete a user,
// are named `core/user-*`. `public` offers an ability to clients such as an AI app, `show_in_rest` gives it a
// REST route, and `mcp.public` is the MCP Adapter's own flag, which wins over `public` there.
$offered = array( 'label' => 'Query Users', 'category' => 'user', 'meta' => array( 'public' => true, 'show_in_rest' => true, 'mcp' => array( 'public' => true, 'type' => 'tool' ), 'annotations' => array( 'readonly' => true ) ) );
$closed  = array( 'label' => 'Query Users', 'category' => 'user', 'meta' => array( 'public' => false, 'show_in_rest' => false, 'mcp' => array( 'public' => false, 'type' => 'tool' ), 'annotations' => array( 'readonly' => true ) ) );
foreach ( array( 'core/users-query', 'core/user-create', 'core/user-update', 'core/user-delete' ) as $name ) {
	ck( "$name is closed, and nothing else about it changes", WPCPM_Privacy_Guard::close_user_abilities( $offered, $name ), $closed );
}
$flags = array( 'public' => false, 'show_in_rest' => false, 'mcp' => array( 'public' => false ) );
ck( 'one registered with no meta is closed too', WPCPM_Privacy_Guard::close_user_abilities( array( 'label' => 'x' ), 'core/users-query' ), array( 'label' => 'x', 'meta' => $flags ) );
ck( 'and one whose meta is no array', WPCPM_Privacy_Guard::close_user_abilities( array( 'meta' => 'x' ), 'core/users-query' ), array( 'meta' => $flags ) );
ck( 'and one whose MCP meta is no array', WPCPM_Privacy_Guard::close_user_abilities( array( 'meta' => array( 'mcp' => true ) ), 'core/users-query' ), array( 'meta' => array( 'mcp' => array( 'public' => false ), 'public' => false, 'show_in_rest' => false ) ) );
foreach ( array( 'core/get-user-info', 'core/content-query', 'core/settings-get', 'wpcpm/program-counts', 'example/core/users-query' ) as $name ) {
	ck( "$name is left as it was registered", WPCPM_Privacy_Guard::close_user_abilities( $offered, $name ), $offered );
}
ck( 'arguments that are no array go through', WPCPM_Privacy_Guard::close_user_abilities( null, 'core/users-query' ), null );
ck( 'and a name that is no string', WPCPM_Privacy_Guard::close_user_abilities( $offered, null ), $offered );
ck( 'the filter is taken last, so no other filter opens them again', in_array( array( 'wp_register_ability_args', PHP_INT_MAX ), $GLOBALS['hooks'], true ), true );
list( $callback, $accepted ) = $GLOBALS['filters']['wp_register_ability_args'];
ck( 'by a method that exists', is_callable( $callback ), true );
ck( 'which is given the arguments and the name, both of which it needs', $accepted, 2 );
ck( 'and closes the list when core calls it that way', call_user_func_array( $callback, array_slice( array( $offered, 'core/users-query' ), 0, $accepted ) ), $closed );

echo "\n=== The rows written before the guard are flipped once ===\n";

$GLOBALS['db'] = array(
	1 => array( 'type' => 'wpcpm_mentor_call', 'status' => 'publish' ),
	2 => array( 'type' => 'wpcpm_mentor_note', 'status' => 'publish' ),
	3 => array( 'type' => 'wpcpm_audit_entry', 'status' => 'publish' ),
	4 => array( 'type' => 'post', 'status' => 'publish' ),
	5 => array( 'type' => 'wpcpm_mentor_call', 'status' => 'trash' ),
	6 => array( 'type' => 'wpcpm_inst_record', 'status' => 'publish' ),
	7 => array( 'type' => 'wpcpm_inst_note', 'status' => 'publish' ),
	8 => array( 'type' => 'wpcpm_inst_lead', 'status' => 'publish' ),
	9 => array( 'type' => 'wpcpm_mentor_rec', 'status' => 'publish' ),
	10 => array( 'type' => 'wpcpm_person_note', 'status' => 'publish' ),
	11 => array( 'type' => 'wpcpm_enrollment', 'status' => 'publish' ),
	12 => array( 'type' => 'wpcpm_grad_snapshot', 'status' => 'publish' ),
);
WPCPM_Privacy_Guard::maybe_upgrade();
ck( 'the three private types are made private', array( $GLOBALS['db'][1]['status'], $GLOBALS['db'][2]['status'], $GLOBALS['db'][3]['status'] ), array( 'private', 'private', 'private' ) );
ck( 'and so is the institution record, which names an institution\'s contact and who signs for it', $GLOBALS['db'][6]['status'], 'private' );
ck( 'and a partnership note, which names the people a school talks with (Institutions release 2)', $GLOBALS['db'][7]['status'], 'private' );
ck( 'and a lead, which names a contact person and an address (Institutions release 2)', $GLOBALS['db'][8]['status'], 'private' );
ck( 'and a mentor record and a person note, which name a mentor and the people a note is about (People release 1)', array( $GLOBALS['db'][9]['status'], $GLOBALS['db'][10]['status'] ), array( 'private', 'private' ) );
ck( 'and an enrollment, which names a student and holds their report answers (People release 1)', $GLOBALS['db'][11]['status'], 'private' );
ck( 'and a graduate\'s snapshot, which names a graduate and the program they finished (People release 2)', $GLOBALS['db'][12]['status'], 'private' );
ck( 'a real post is not', $GLOBALS['db'][4]['status'], 'publish' );
ck( 'nor a trashed row', $GLOBALS['db'][5]['status'], 'trash' );
ck( 'the schema version is recorded', (int) get_option( WPCPM_Privacy_Guard::OPT_VERSION ), WPCPM_Privacy_Guard::SCHEMA_VERSION );
$before = count( $wpdb->updates );
WPCPM_Privacy_Guard::maybe_upgrade();
ck( 'and a second load does nothing', count( $wpdb->updates ), $before );

echo "\n=== Nothing the plugin keeps about people is published ===\n";

$publish = array();
foreach ( array( 'class-wpcpm-mentor-calls.php', 'class-wpcpm-mentor-notes.php', 'class-wpcpm-institution-audit.php', 'class-wpcpm-institution-record.php', 'class-wpcpm-institution-talk-notes.php', 'class-wpcpm-institution-leads.php', 'class-wpcpm-group-sessions.php', 'class-wpcpm-mentor-records.php', 'class-wpcpm-person-notes.php', 'class-wpcpm-enrollments.php', 'class-wpcpm-grad-snapshots.php' ) as $file ) {
	$src = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/' . $file );
	if ( preg_match( "/'post_status'\s*=>\s*'publish'/", $src ) ) {
		$publish[] = $file;
	}
}
ck( 'no call, note, session, audit row, institution record, partnership note, lead, mentor record, person note, enrollment or snapshot is inserted as publish', $publish, array() );
ck( 'the guard names the types it flips', WPCPM_Privacy_Guard::private_post_types(), array( 'wpcpm_mentor_call', 'wpcpm_mentor_note', 'wpcpm_audit_entry', 'wpcpm_inst_record', 'wpcpm_inst_note', 'wpcpm_inst_lead', 'wpcpm_mentor_rec', 'wpcpm_person_note', 'wpcpm_enrollment', 'wpcpm_grad_snapshot' ) );
ck( 'ten types in all', count( WPCPM_Privacy_Guard::private_post_types() ), 10 );

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );
exit( $fails ? 1 : 0 );
