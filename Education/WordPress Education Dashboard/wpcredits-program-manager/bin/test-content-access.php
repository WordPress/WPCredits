<?php
/**
 * WPCPM_Content_Access: the query filter gates what it says it gates.
 *
 * The class docblock promises that "the query filter hides restricted posts from listings". It
 * did not, on the one query that matters most: the main query on the blog index, the Updates
 * category, every feed and front-end search has no `post_type` set when `pre_get_posts` fires
 * (WordPress fills it in afterwards), and `(array) ''` is a non-empty array that intersects
 * nothing, so the filter returned before adding its meta query. A logged-out visitor could list
 * every gated title and confirm phrases inside gated bodies with `?s=`. Stubs only what the
 * method touches; the cases are the ones the review reproduced.
 *
 * Run from the plugin root:  php bin/test-content-access.php
 */
if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );

function is_admin() { return false; }
function get_current_user_id() { return 0; }
function user_can( $u, $c ) { return false; }
function apply_filters( $tag, $value ) { return $value; }
function __( $s, $d = null ) { return $s; }
function get_post( $p = null ) { return $p instanceof WP_Post ? $p : $GLOBALS['current_post'] ?? null; }
function get_post_meta( $id, $key, $single = false ) { return $GLOBALS['levels'][ $id ] ?? ''; }
function is_user_logged_in() { return ! empty( $GLOBALS['signed_in'] ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function add_action( $hook, $callback, $priority = 10, $args = 1 ) { $GLOBALS['hooks'][] = $hook; }
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) { $GLOBALS['hooks'][] = $hook; }

class WP_Query {
	public $vars      = array( 'post_type' => '' );
	public $set_calls = array();
	public function __construct( $vars = array() ) { $this->vars = array_merge( $this->vars, $vars ); }
	public function is_singular() { return false; }
	public function get( $k, $d = '' ) { return isset( $this->vars[ $k ] ) ? $this->vars[ $k ] : $d; }
	public function set( $k, $v ) { $this->set_calls[ $k ] = $v; }
}
class WP_Role {}
class WP_User {}
class WP_Post {
	public $ID = 0, $post_type = 'post', $post_status = 'publish';
	public function __construct( $id = 0, $type = 'post', $status = 'publish' ) { $this->ID = $id; $this->post_type = $type; $this->post_status = $status; }
}
// As WordPress answers it since 5.7: a viewable type (publicly queryable, or built in and public)
// and a viewable status. Post and page are; the Track Builder's `wpcpm_track` is registered
// `public` and `publicly_queryable` false, so it is not, whatever its status (SURFACES-2).
function is_post_publicly_viewable( $post = null ) {
	return $post instanceof WP_Post && in_array( $post->post_type, array( 'post', 'page' ), true ) && 'publish' === $post->post_status;
}
class WPCPM_Roles {
	const ROLE_ADMIN = 'administrator';
	const CAP_MANAGE = 'wpcpm_manage_program';
	const CAP_VIEW_STUDENT = 'wpcpm_view_student_content';
	const CAP_VIEW_MENTOR  = 'wpcpm_view_mentor_content';
	const ROLE_MENTOR      = 'wpcpm_mentor';
	public static function custom_roles() { return array( 'wpcpm_student' => array( 'label' => 'Student', 'cap' => 'wpcpm_view_student_content' ), 'wpcpm_mentor' => array( 'label' => 'Mentor', 'cap' => 'wpcpm_view_mentor_content' ) ); }
	public static function resolve_user( $u = null ) { return null; }
}
/** Whether the reader is a former mentor, and what one reads: the class has its own suites. */
class WPCPM_Mentors_Dashboard {
	public static function is_former_mentor( $user = null ) { return ! empty( $GLOBALS['former'] ); }
	public static function not_active_line() { return 'Your mentor account is not active. If you think this is wrong, write to <a href="mailto:somebody@example.org">somebody@example.org</a>.'; }
}

require WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-content-access.php';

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
function gated( WP_Query $q ) {
	WPCPM_Content_Access::filter_queries( $q );
	return isset( $q->set_calls['meta_query'] );
}

echo "=== The main query is gated, whatever WordPress has filled in by then ===\n";

ck( 'the home, archive, feed and search query, whose post_type is still empty, is gated', gated( new WP_Query() ), true );
ck( 'an explicit post query is gated', gated( new WP_Query( array( 'post_type' => 'post' ) ) ), true );
ck( 'a query for every type is gated', gated( new WP_Query( array( 'post_type' => 'any' ) ) ), true );
ck( 'an array of types that includes ours is gated', gated( new WP_Query( array( 'post_type' => array( 'nav_menu_item', 'page' ) ) ) ), true );
ck( 'a query for other types only is left alone', gated( new WP_Query( array( 'post_type' => 'attachment' ) ) ), false );
ck( 'and so is an array of other types', gated( new WP_Query( array( 'post_type' => array( 'attachment', 'revision' ) ) ) ), false );
ck( 'an empty string inside an array counts for nothing', gated( new WP_Query( array( 'post_type' => array( '', 'attachment' ) ) ) ), false );
ck( 'a query the plugin marks ungated is left alone', gated( new WP_Query( array( WPCPM_Content_Access::QUERY_UNGATED => true ) ) ), false );
ck( 'and an unmarked query with the same shape is still gated', gated( new WP_Query( array( 'post_type' => 'post' ) ) ), true );

echo "\n=== Feeds have their own hooks, and both are taken ===\n";

$GLOBALS['hooks'] = array();
WPCPM_Content_Access::init();
ck( 'the feed body runs through the content filter', in_array( 'the_content_feed', $GLOBALS['hooks'], true ), true );
ck( 'and the feed excerpt, which never passes the_excerpt, through the excerpt filter', in_array( 'the_excerpt_rss', $GLOBALS['hooks'], true ), true );
ck( 'the oEmbed endpoint is gated', in_array( 'oembed_response_data', $GLOBALS['hooks'], true ), true );

// SURFACES-2: before WordPress 6.8, the plugin's floor being 6.5, core's oEmbed endpoint answered
// for any post in publish status that a URL resolves to, a private type's included, and a track
// carries no access level, so it read as public: its name and its publisher's name and author URL
// reached a logged-out requester. The filter now answers nothing for a post the public cannot view.
ck( 'oEmbed answers nothing for a published post of a type the public cannot view, though it carries no access level',
	array( WPCPM_Content_Access::get_level( new WP_Post( 7, 'wpcpm_track' ) ), WPCPM_Content_Access::filter_oembed( array( 'title' => 'x' ), new WP_Post( 7, 'wpcpm_track' ) ) ),
	array( 'public', false ) );
ck( 'and passes a public post through', WPCPM_Content_Access::filter_oembed( array( 'title' => 'x' ), new WP_Post( 8, 'post' ) ), array( 'title' => 'x' ) );

$src = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-content-access.php' );
ck( 'the docblock says listings, feeds and search, which is now true', false !== strpos( $src, 'listings, feeds and search' ), true );

echo "\n=== The Students and mentors level (Sponsors module, Phase S3) ===\n";

$shared = WPCPM_Content_Access::levels();
ck( 'the Students and mentors level exists and grants on either marker capability', isset( $shared[ WPCPM_Content_Access::LEVEL_STUDENTS_MENTORS ] ) ? $shared[ WPCPM_Content_Access::LEVEL_STUDENTS_MENTORS ] : null, array(
	'label' => 'Students and mentors',
	'cap'   => array( WPCPM_Roles::CAP_VIEW_STUDENT, WPCPM_Roles::CAP_VIEW_MENTOR ),
) );
ck( 'it sits between the role levels and Administrators only', array_search( WPCPM_Content_Access::LEVEL_STUDENTS_MENTORS, array_keys( $shared ), true ) === count( $shared ) - 2, true );

echo "\n=== What a reader without the level is told ===\n";

/** The notice in place of a post's body, for a signed-in reader who does not have its level. */
function told( $level, $former ) {
	$GLOBALS['signed_in']    = true;
	$GLOBALS['former']       = $former;
	$GLOBALS['levels'][9]    = $level;
	$GLOBALS['current_post'] = new WP_Post( 9, 'page' );
	return WPCPM_Content_Access::filter_content( '<p>The page.</p>' );
}
$ended = '<p class="wpcpm-restricted">Your mentor account is not active. If you think this is wrong, write to <a href="mailto:somebody@example.org">somebody@example.org</a>.</p>';
ck( 'a former mentor on a page for mentors reads that the account is not active and whom to write to, on either level a mentor reads',
	array( told( WPCPM_Roles::ROLE_MENTOR, true ), told( WPCPM_Content_Access::LEVEL_STUDENTS_MENTORS, true ) ), array( $ended, $ended ) );
ck( 'on a page that was never for mentors the level is what they read, as everybody else does',
	array( told( WPCPM_Roles::ROLE_ADMIN, true ), told( WPCPM_Roles::ROLE_MENTOR, false ) ),
	array(
		'<p class="wpcpm-restricted">This content is limited to: Administrators only. Your account does not have that level of access.</p>',
		'<p class="wpcpm-restricted">This content is limited to: Mentor level. Your account does not have that level of access.</p>',
	) );

echo "\n=== The login form says why it was opened ===\n";

function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function wp_unslash( $v ) { return is_string( $v ) ? stripslashes( $v ) : $v; }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function esc_url_raw( $u ) { return (string) $u; }
function url_to_postid( $url ) { return 'https://example.test/guide/' === $url ? 9 : 0; }

/** What the login form prints over its boxes, for a request with these arguments and a page of this level behind it. */
function said_at_login( array $request, $level = 'wpcpm_mentor', $signed_in = false, $status = 'publish' ) {
	$_REQUEST                = $request;
	$GLOBALS['signed_in']    = $signed_in;
	$GLOBALS['levels'][9]    = $level;
	$GLOBALS['current_post'] = new WP_Post( 9, 'page', $status );
	$said                    = WPCPM_Content_Access::login_reason( '<p>Before.</p>' );
	$_REQUEST                = array();
	return $said;
}
$to  = array( 'redirect_to' => 'https://example.test/guide/' );
$why = '<p>Before.</p><p class="message">Only people with an account can open that page. Log in to continue.</p>';
ck( 'somebody sent from a members\' page reads why, after what the form already says, and again after a wrong password',
	array( said_at_login( $to ), said_at_login( $to + array( 'action' => 'login', 'log' => 'somebody' ) ) ), array( $why, $why ) );
ck( 'and the words name no level: a page for Administrators only reads the same, so nobody is told it is for every member', said_at_login( $to, 'administrator' ), $why );
ck( 'nobody else does: a login of its own, an address of no page here, a public page, a page not published, a lost password, somebody signed in',
	array_unique( array(
		said_at_login( array() ),
		said_at_login( array( 'redirect_to' => 'https://example.test/wp-admin/' ) ),
		said_at_login( array( 'redirect_to' => array( 'https://example.test/guide/' ) ) ),
		said_at_login( $to, 'public' ),
		said_at_login( $to, 'wpcpm_mentor', false, 'private' ),
		said_at_login( $to + array( 'action' => 'lostpassword' ) ),
		said_at_login( $to, 'wpcpm_mentor', true ),
	) ), array( '<p>Before.</p>' ) );
$GLOBALS['hooks'] = array();
WPCPM_Content_Access::init();
ck( 'and it is on the login form\'s own hook', in_array( 'login_message', $GLOBALS['hooks'], true ), true );

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );
exit( $fails ? 1 : 0 );
