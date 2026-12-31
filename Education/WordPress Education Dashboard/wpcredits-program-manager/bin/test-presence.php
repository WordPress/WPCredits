<?php
/**
 * Who else is online, for Administrators only (Presence, Release A).
 *
 * What this pins, and why:
 *
 * - Presence API lets anybody who may edit some kind of post read who is online, sponsors among them. The must-use
 *   file `mu/wpcpm-presence-check.php` answers that question in its place: an account that may manage the program,
 *   and nobody else.
 * - The file can be lost, or an older one can stay behind. The plugin then switches Presence API's recording off and
 *   reads no name, and what was written before goes on the next request of anybody, before anything reads it: until
 *   then Presence API's own check would answer, and that one lets a sponsor in. A delete can fail, so meanwhile
 *   nothing of Presence API that shows a person runs at all.
 * - Two answers of Presence API to a Heartbeat beat ask only whether the reader may edit the post: one names whoever has
 *   it open, the other keeps the reader. A sponsor may edit their own posts, so neither runs for them.
 *
 * A constant and a function cannot be taken back once PHP has them, so each state of the site is a world of its own:
 * the suite runs itself again, with the name of the world, and counts what differs there as its own.
 *
 * Run from the plugin root:  php bin/test-presence.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$world = isset( $argv[1] ) ? (string) $argv[1] : 'good';

define( 'ABSPATH', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/wp-content/plugins/wpcredits-program-manager/' );
define( 'WPCPM_VERSION', '0-test' );

/*
 * The site
 * --------------------------------------------------------------------
 */

$GLOBALS['hooks']     = array();
$GLOBALS['wp_filter'] = array();
$GLOBALS['uid']       = 0;
// Who may what: `*` for every capability, or a list. Invented accounts.
$GLOBALS['caps']  = array(
	1 => array( 'wpcpm_manage_program', 'edit_posts', 'edit_post:5' ),
	2 => array( 'wpcpm_manage_program', 'edit_posts' ),
	3 => array( 'edit_posts', 'edit_post:5' ),
	4 => array( 'read' ),
);
$GLOBALS['types'] = array( 5 => 'post' );
$GLOBALS['names'] = array( 1 => 'Example Ada', 2 => 'Example Bea', 3 => 'Example Sponsor', 4 => 'Example Student' );

// Hooks as WordPress keeps them, so that a callback can be taken off its hook, also by one that runs before it.
class WP_Hook { public $callbacks = array(); }
function add_action( $hook, $cb, $priority = 10, $args = 1 ) { add_filter( $hook, $cb, $priority, $args ); }
function add_filter( $hook, $cb, $priority = 10, $args = 1 ) {
	$GLOBALS['hooks'][ $hook ][]   = array( $cb, $priority, $args );
	$GLOBALS['wp_filter'][ $hook ] = $GLOBALS['wp_filter'][ $hook ] ?? new WP_Hook();
	$GLOBALS['wp_filter'][ $hook ]->callbacks[ $priority ][] = array( 'function' => $cb, 'accepted_args' => $args );
	ksort( $GLOBALS['wp_filter'][ $hook ]->callbacks );
}
function remove_filter( $hook, $cb, $priority = 10 ) {
	foreach ( $GLOBALS['wp_filter'][ $hook ]->callbacks[ $priority ] ?? array() as $at => $one ) {
		if ( $one['function'] === $cb ) {
			unset( $GLOBALS['wp_filter'][ $hook ]->callbacks[ $priority ][ $at ] );
		}
	}
}
function apply_filters( $hook, $value, ...$more ) {
	foreach ( array_keys( $GLOBALS['wp_filter'][ $hook ]->callbacks ?? array() ) as $priority ) {
		foreach ( $GLOBALS['wp_filter'][ $hook ]->callbacks[ $priority ] as $one ) {
			$value = call_user_func_array( $one['function'], array_slice( array_merge( array( $value ), $more ), 0, $one['accepted_args'] ) );
		}
	}
	return $value;
}
function get_current_user_id() { return $GLOBALS['uid']; }
function user_can( $id, $cap, ...$args ) { return in_array( $args ? $cap . ':' . $args[0] : $cap, $GLOBALS['caps'][ (int) $id ] ?? array(), true ); }
function current_user_can( $cap, ...$args ) { return user_can( $GLOBALS['uid'], $cap, ...$args ); }
function get_userdata( $id ) { return isset( $GLOBALS['names'][ (int) $id ] ) ? (object) array( 'ID' => (int) $id, 'display_name' => $GLOBALS['names'][ (int) $id ], 'user_login' => 'account-' . (int) $id ) : false; }
function number_format_i18n( $n ) { return number_format( $n ); }
function __( $text, $domain = '' ) { return $text; }
function _n( $one, $many, $n, $domain = '' ) { return 1 === (int) $n ? $one : $many; }
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function sanitize_text_field( $text ) { return trim( strip_tags( (string) $text ) ); }
function wp_unslash( $value ) { return is_string( $value ) ? stripslashes( $value ) : $value; }
function admin_url( $path = '' ) { return 'https://example.test/wp-admin/' . $path; }
function wp_create_nonce( $action ) { return 'nonce-of-' . $action; }
class Stopped extends Exception {}
function check_ajax_referer( $action, $field ) { if ( ( $_POST[ $field ] ?? '' ) !== wp_create_nonce( $action ) ) { throw new Stopped( 'refused' ); } return 1; }
function wp_send_json_success( $data = null ) { throw new Stopped( 'done' ); }
$GLOBALS['openings'] = 0;
function wp_generate_password( $length, $special = true, $extra = false ) { return $special ? '!' : str_pad( 'open' . ( ++$GLOBALS['openings'] ), $length, 'x' ); }
$GLOBALS['scripts'] = array();
function wp_register_script( $handle, $src, $deps = array(), $version = false, $footer = false ) { $GLOBALS['scripts'][ $handle ] = array( 'src' => $src, 'deps' => $deps, 'version' => $version, 'footer' => $footer, 'data' => array(), 'on' => false ); }
function wp_script_is( $handle, $list = 'enqueued' ) { return isset( $GLOBALS['scripts'][ $handle ] ) && ( 'registered' === $list || $GLOBALS['scripts'][ $handle ]['on'] ); }
function wp_localize_script( $handle, $name, $data ) { $GLOBALS['scripts'][ $handle ]['data'][ $name ] = $data; }
function wp_enqueue_script( $handle ) { $GLOBALS['scripts'][ $handle ]['on'] = true; }
function get_post_type( $id ) { return $GLOBALS['types'][ (int) $id ] ?? false; }

/*
 * Presence API, as far as the plugin asks it, its rows in an array. `without:<function>` is a world where one of its
 * functions is not there, `off` one where none is, `earlier` and `unnumbered` one with another version of it.
 * --------------------------------------------------------------------
 */

$GLOBALS['rows']    = array();
$GLOBALS['written'] = 0;

// `without:` has the must-use file in place, `missing-without:` has not.
$without = false !== strpos( $world, ':' ) ? substr( $world, strpos( $world, ':' ) + 1 ) : '';
$missing = 0 === strpos( $world, 'missing' );

// Rows from before this request. A name starting with `_` is Presence API's own bookkeeping: a room's version, and the
// lock on a post while that feature is on.
$before = array(
	'admin/online|user-1'                          => 1,
	'wpcpm/student:recA|wpcpm-1-aaaaaaaaaaaa'      => 1,
	'wpcpm/student:recA|wpcpm-2-aaaaaaaaaaaa'      => 2,
	'postType/post:5|editor-3'                     => 3,
	'admin/online|nobody'                          => 0,
	'admin/online|_version'                        => 0,
	'postType/post:5|_edit_lock'                   => 2,
);
foreach ( $before as $row => $user_id ) {
	$GLOBALS['rows'][ $row ] = (object) array( 'room' => strstr( $row, '|', true ), 'client_id' => substr( strstr( $row, '|' ), 1 ), 'user_id' => $user_id, 'data' => array() );
}

/**
 * The database, as far as the plugin looks at Presence API's table itself. Anything else asked of it is kept.
 */
class WPCPM_Test_Wpdb {
	public $presence = '', $asked = array(), $quiet = array(), $silent = false;
	public function esc_like( $text ) { return addcslashes( (string) $text, '_%\\' ); }
	public function prepare( $query, ...$args ) { return preg_replace_callback( '/%[is]/', function ( $m ) use ( &$args ) { $arg = array_shift( $args ); return '%i' === $m[0] ? "`$arg`" : "'$arg'"; }, $query ); }
	public function suppress_errors( $on = true ) { $was = $this->silent; $this->silent = (bool) $on; return $was; }
	public function get_col( $query ) {
		$this->asked[] = $query;
		$this->quiet[] = $this->silent;
		$people        = array();
		foreach ( $GLOBALS['rows'] as $row ) {
			if ( '_' !== $row->client_id[0] ) {
				$people[ $row->user_id ] = (string) $row->user_id; // As a column comes back from MySQL: strings.
			}
		}
		return array_values( $people );
	}
}
$GLOBALS['wpdb'] = new WPCPM_Test_Wpdb();
if ( 'off' !== $world ) {
	$GLOBALS['wpdb']->presence = 'wp_presence';
}
$GLOBALS['removed'] = array();
if ( 'off' !== $world && 'wp_remove_user_presence' !== $without ) {
	function wp_remove_user_presence( $user_id, $args = array() ) {
		$GLOBALS['removed'][] = $user_id;
		foreach ( $GLOBALS['rows'] as $name => $row ) {
			if ( $row->user_id === $user_id && ( '_' !== $row->client_id[0] || empty( $args['skip_reserved'] ) ) ) {
				unset( $GLOBALS['rows'][ $name ] );
			}
		}
		return true;
	}
}
$GLOBALS['opts'] = array( 'active_plugins' => array( 'akismet/akismet.php' ) );
function get_option( $name, $default = false ) { return $GLOBALS['opts'][ $name ] ?? $default; }
function get_site_option( $name, $default = false ) { return $GLOBALS['opts'][ 'network ' . $name ] ?? $default; }

if ( 'off' !== $world && 'wp_set_presence' !== $without ) {
	function wp_set_presence( $room, $client_id, $state, $args = array() ) {
		// As 0.22.0: its bookkeeping is written whatever the switch says, a person only while it records.
		if ( '_' !== $client_id[0] && function_exists( 'wp_presence_recording_enabled' ) && ! wp_presence_recording_enabled() ) {
			return false;
		}
		++$GLOBALS['written'];
		$GLOBALS['rows'][ $room . '|' . $client_id ] = (object) array( 'room' => $room, 'client_id' => $client_id, 'user_id' => (int) ( $args['user_id'] ?? 0 ), 'data' => $state );
		return true;
	}
}
if ( 'off' !== $world && 'wp_get_presence' !== $without ) {
	function wp_get_presence( $room, $args = array() ) {
		return array_values( array_filter( $GLOBALS['rows'], function ( $row ) use ( $room ) { return $row->room === $room; } ) );
	}
}
if ( 'off' !== $world && 'wp_remove_presence' !== $without ) {
	function wp_remove_presence( $room, $client_id ) { unset( $GLOBALS['rows'][ $room . '|' . $client_id ] ); return true; }
}
if ( 'off' !== $world && 'wp_presence_recording_enabled' !== $without ) {
	$GLOBALS['switch'] = true;
	function wp_presence_recording_enabled() { return (bool) apply_filters( 'wp_presence_recording_enabled', $GLOBALS['switch'] ); }
}
$GLOBALS['table'] = true;
if ( 'off' !== $world && 'wp_presence_is_available' !== $without ) {
	function wp_presence_is_available() { return $GLOBALS['table'] && ( ! function_exists( 'wp_presence_recording_enabled' ) || wp_presence_recording_enabled() ); }
}
$GLOBALS['features'] = array( 'stale-screen' => false );
if ( 'off' !== $world ) {
	function wp_presence_feature_enabled( $feature ) { return $GLOBALS['features'][ $feature ] ?? true; }
}
if ( 'off' !== $world && 'unnumbered' !== $world ) {
	define( 'WP_PRESENCE_VERSION', false !== strpos( $world, 'earlier' ) ? '0.21.9' : '0.22.0' );
}

/*
 * What Presence API 0.22.0 hangs on WordPress's hooks before the plugin starts, by the names it has there. The two that
 * answer a beat after asking only for the right to edit the post do here what they do there; the rest write down that
 * they ran.
 */
$GLOBALS['ran'] = array();
function wp_presence_editors_column_heartbeat_received( $response, $data ) {
	foreach ( (array) ( $data['wp-check-locked-posts'] ?? array() ) as $key ) {
		if ( current_user_can( 'edit_post', (int) substr( $key, 5 ) ) ) {
			$response['presence-fragments']['editors'][ $key ] = 'Example Bea';
		}
	}
	return $response;
}
function wp_presence_editor_heartbeat_received( $response, $data, $screen_id ) {
	$post = (int) ( $data['presence-editor-ping']['post_id'] ?? 0 );
	if ( $post && current_user_can( 'edit_post', $post ) ) {
		wp_set_presence( 'postType/post:' . $post, 'editor-' . get_current_user_id(), array(), array( 'user_id' => get_current_user_id() ) );
		$response['presence-heartbeat-collaborators'] = 2;
	}
	return $response;
}
class WP_Presence_Widget_Active_Posts {
	public static function register() { $GLOBALS['ran'][] = 'the dashboard widget'; }
	public static function heartbeat_received( $response ) { return $response + array( 'presence-widget' => 1 ); }
}
function wp_presence_register_rest_routes() { $GLOBALS['ran'][] = 'the routes'; }
function wp_presence_register_abilities() { $GLOBALS['ran'][] = 'the abilities'; }
function wp_presence_admin_bar_node() { $GLOBALS['ran'][] = 'the toolbar'; }
function wp_presence_register_post_list_columns() { $GLOBALS['ran'][] = 'the posts list'; }
function wp_presence_schedule_cleanup() { $GLOBALS['ran'][] = 'the cleaning up'; }
function wp_presence_users_views( $views ) { $GLOBALS['ran'][] = 'the count of who is online on Users'; return $views; }
function wp_presence_filter_online_users() { $GLOBALS['ran'][] = 'the list of who is online on Users'; }
function wp_presence_enqueue_heartbeat_ping() { $GLOBALS['ran'][] = 'the check-in of a page'; }
function wp_presence_enqueue_synced_pattern_notice() { $GLOBALS['ran'][] = 'the notice on a pattern'; }
function wp_presence_get_post_lock( $value ) { $GLOBALS['ran'][] = 'the lock on a post'; return $value; }
// WordPress's own answer about a lock, and somebody else's callbacks beside Presence API's.
function wp_check_locked_posts( $response, $data ) { return isset( $data['wp-check-locked-posts'] ) ? $response + array( 'wp-check-locked-posts' => 'Example Bea is currently editing' ) : $response; }
function presence_of_mind( $value = null ) { $GLOBALS['ran'][] = 'somebody else\'s'; return $value; }

/** The hooks on which Presence API shows who is online, a Heartbeat beat apart, with what it hangs there. */
$shows = array(
	'rest_api_init'               => 'wp_presence_register_rest_routes',
	'wp_abilities_api_init'       => 'wp_presence_register_abilities',
	'admin_bar_menu'              => 'wp_presence_admin_bar_node',
	'admin_init'                  => 'wp_presence_register_post_list_columns',
	'wp_dashboard_setup'          => array( 'WP_Presence_Widget_Active_Posts', 'register' ),
	'views_users'                 => 'wp_presence_users_views',
	'pre_get_users'               => 'wp_presence_filter_online_users',
	'enqueue_block_editor_assets' => 'wp_presence_enqueue_synced_pattern_notice',
	'admin_enqueue_scripts'       => 'wp_presence_enqueue_heartbeat_ping',
	'wp_enqueue_scripts'          => 'wp_presence_enqueue_heartbeat_ping',
);

if ( 'off' !== $world ) {
	foreach ( $shows as $hook => $callback ) {
		add_filter( $hook, $callback, 'admin_bar_menu' === $hook ? 80 : 10 );
		add_filter( $hook, 'presence_of_mind', 80 );
	}
	add_action( 'admin_init', 'wp_presence_schedule_cleanup' );
	add_filter( 'get_post_metadata', 'wp_presence_get_post_lock' );
	add_filter( 'heartbeat_received', 'wp_check_locked_posts', 10, 2 );
	add_filter( 'heartbeat_received', 'wp_presence_editor_heartbeat_received', 10, 3 );
	add_filter( 'heartbeat_received', array( 'WP_Presence_Widget_Active_Posts', 'heartbeat_received' ) );
	add_filter( 'heartbeat_received', 'wp_presence_editors_column_heartbeat_received', 13, 2 );
}
// As Presence API 0.22.0 reads a post's room.
function wp_presence_parse_room( $room ) {
	return preg_match( '#^postType/([^:]+):(\d+)$#', $room, $m ) ? array( 'post_type' => $m[1], 'post_id' => (int) $m[2] ) : false;
}

if ( 'taken' === $world ) {
	// Somebody else answers the question already: another file, or a later WordPress.
	function wp_can_access_presence_room( $room, $user_id = 0 ) { return true; }
}
if ( 'old' === $world ) {
	define( 'WPCPM_PRESENCE_CHECK', 0 );
} elseif ( ! $missing && 'off' !== $world ) {
	require_once WPCPM_PLUGIN_DIR . 'mu/wpcpm-presence-check.php';
}

// The must-use file with the plugin switched off or removed: Presence API is asked before this plugin's class is there.
$alone = array( function_exists( 'wp_presence_recording_enabled' ) ? wp_presence_recording_enabled() : null, apply_filters( 'wp_presence_current_user_can_access_screen', true, 'post/5' ) );

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-request.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ui.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-presence.php';

$fail  = 0;
$total = 0;
function ck( $label, $actual, $expected = true ) {
	global $fail, $total;
	++$total;
	$ok = $actual === $expected;
	if ( ! $ok ) {
		++$fail;
	}
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n";
	if ( ! $ok ) {
		echo '       expected: ' . var_export( $expected, true ) . "\n       actual:   " . var_export( $actual, true ) . "\n";
	}
}
function finish() {
	global $fail, $total;
	printf( "%s (%d checks)\n", $fail ? sprintf( '%d FAILED', $fail ) : 'ALL PASS', $total );
	exit( $fail ? 1 : 0 );
}

/** Runs every hook on which Presence API shows who is online, and answers which of its own ran. */
function shown_by_the_api( $shows ) {
	$GLOBALS['ran'] = array();
	foreach ( array_keys( $shows ) as $hook ) {
		apply_filters( $hook, null );
	}
	return array_values( array_diff( $GLOBALS['ran'], array( 'somebody else\'s', 'the cleaning up' ) ) );
}
/** One account's page checks in with whatever it likes to send. Its hooks come back as they were: each beat is a request of its own. */
function beats_as( $id, $data, $screen = 'edit-post' ) {
	$was            = array( $GLOBALS['uid'], isset( $GLOBALS['wp_filter']['heartbeat_received'] ) ? $GLOBALS['wp_filter']['heartbeat_received']->callbacks : array() );
	$GLOBALS['uid'] = $id;
	$answer         = apply_filters( 'heartbeat_received', array( 'server_time' => 1 ), $data, $screen );
	$GLOBALS['uid'] = $was[0];
	$GLOBALS['wp_filter']['heartbeat_received']->callbacks = $was[1];
	return $answer;
}

WPCPM_Presence::init();
// What the request that starts the plugin did to the rows it found.
$swept = array( count( $GLOBALS['wpdb']->asked ), $GLOBALS['removed'], array_keys( $GLOBALS['rows'] ) );

/*
 * The other worlds, each run by the suite itself
 * --------------------------------------------------------------------
 */

if ( 'good' !== $world ) {
	if ( 'off' === $world ) {
		// A site that has never had Presence API, or switched it off.
		$GLOBALS['uid'] = 1;
		$heard          = array( 'server_time' => 1 );
		ck( 'no line, no script, no answer to a check-in, and nothing to say in the health card', array( WPCPM_Presence::ready(), WPCPM_Presence::line( 'student', 'recA' ), $GLOBALS['scripts'], WPCPM_Presence::on_heartbeat( $heard, array( 'wpcpm-presence' => array( 'kind' => 'student', 'key' => 'recA', 'opening' => 'aaaaaaaaaaaa' ) ) ), WPCPM_Presence::health_line() ), array( false, '', array(), $heard, '' ) );
		ck( 'no look at a table that is not there, nothing to remove, and every row that is somebody else\'s stays', $swept, array( 0, array(), array_keys( $before ) ) );
		ck( 'Presence API is not active', WPCPM_Presence::api_active(), false );
		$GLOBALS['opts']['active_plugins'][] = 'presence-api/presence-api.php';
		ck( 'it is when the site has it switched on and this request left it out, as WP-CLI can', WPCPM_Presence::api_active(), true );
		$GLOBALS['opts'] = array( 'network active_sitewide_plugins' => array( 'presence-api-main/presence-api.php' => 1 ) );
		ck( 'and when a network has, whatever its folder is called', WPCPM_Presence::api_active(), true );
		$GLOBALS['opts'] = array( 'active_plugins' => array( 'other/not-presence-api.php' ) );
		ck( 'another plugin with a name like it is not it', WPCPM_Presence::api_active(), false );
		finish();
	}

	if ( $missing && '' !== $without ) {
		ck( "without $without the rows are not looked at, and nothing breaks", $swept, array( 0, array(), array_keys( $before ) ) );
		ck( 'and nothing that shows a person runs', shown_by_the_api( $shows ), array() );
		finish();
	}

	if ( 'wp_presence_is_available' === $without ) {
		$GLOBALS['uid'] = 1;
		ck( "without $without the switch alone says whether it records", array( WPCPM_Presence::ready(), ( function () { $GLOBALS['switch'] = false; return WPCPM_Presence::ready(); } )() ), array( true, false ) );
		finish();
	}

	if ( '' !== $without ) {
		ck( "without $without the plugin does nothing with presence", WPCPM_Presence::ready(), false );
		finish();
	}

	if ( 'earlier' === $world || 'unnumbered' === $world ) {
		$GLOBALS['uid'] = 1;
		ck( 'the check is in place, and still the plugin does nothing with a version it was never tried with', array( WPCPM_Presence::check_in_place(), WPCPM_Presence::ready(), WPCPM_Presence::line( 'student', 'recA' ) ), array( true, false, '' ) );
		ck( 'nor may that version record or show anybody: who else it asks, and what its addresses take, is not known here', array( wp_presence_recording_enabled(), shown_by_the_api( $shows ), beats_as( 3, array( 'presence-editor-ping' => array( 'post_id' => 5 ) ) ) ), array( false, array(), array( 'server_time' => 1 ) ) );
		finish();
	}

	if ( 'missing-earlier' === $world ) {
		ck( 'an earlier version is not asked to remove rows: before 0.18.4 it took the locks on posts with them', $swept, array( 0, array(), array_keys( $before ) ) );
		ck( 'and nothing of it that shows a person runs, so the rows it keeps show nobody', shown_by_the_api( $shows ), array() );
		finish();
	}

	ck( 'the check is not in place', WPCPM_Presence::check_in_place(), false );
	ck( 'recording that is on is switched off, and off stays off', array( WPCPM_Presence::recording( true ), WPCPM_Presence::recording( false ) ), array( false, false ) );
	ck( 'and Presence API, asked itself, answers that it records nothing', wp_presence_recording_enabled(), false );
	ck( 'so the plugin does nothing with presence', WPCPM_Presence::ready(), false );

	ck( 'the first request without the check removes every row that says who is online, whoever it is about, after one look', array( $swept[0], array_count_values( $swept[1] ) ), array( 1, array( 1 => 1, 2 => 1, 3 => 1, 0 => 1 ) ) );
	ck( 'Presence API\'s own bookkeeping stays: a room\'s version, and a lock that keeps two people from saving over each other', $swept[2], array( 'admin/online|_version', 'postType/post:5|_edit_lock' ) );
	ck( 'the look asks for accounts only, and says nothing in the log if the table is gone', array( $GLOBALS['wpdb']->asked, $GLOBALS['wpdb']->quiet, $GLOBALS['wpdb']->silent ), array( array( "SELECT DISTINCT user_id FROM `wp_presence` WHERE client_id NOT LIKE '\\_%'" ), array( true ), false ) );
	ck( 'nothing of Presence API that shows a person runs, on any of its hooks', shown_by_the_api( $shows ), array() );
	$GLOBALS['ran'] = array();
	foreach ( array( 'admin_init', 'get_post_metadata', 'admin_bar_menu' ) as $hook ) {
		apply_filters( $hook, null );
	}
	ck( 'what it does for itself still runs, its cleaning up and its locks on posts, and so does somebody else\'s code on the same hooks', $GLOBALS['ran'], array( 'the cleaning up', 'somebody else\'s', 'the lock on a post', 'somebody else\'s' ) );
	$asked = array( 'wp-check-locked-posts' => array( 'post-5' ), 'presence-editor-ping' => array( 'post_id' => 5 ) );
	ck( 'a beat is answered by WordPress alone, about its own lock, for a sponsor and for an Administrator', array( beats_as( 3, $asked ), beats_as( 1, $asked ) ), array_fill( 0, 2, array( 'server_time' => 1, 'wp-check-locked-posts' => 'Example Bea is currently editing' ) ) );
	WPCPM_Presence::sweep();
	ck( 'the next request looks once more and has nothing to remove', array( count( $GLOBALS['wpdb']->asked ), count( $GLOBALS['removed'] ) ), array( 2, 4 ) );
	$GLOBALS['rows'] = array();

	// Review focus 5: the check goes missing while people are online.
	$GLOBALS['uid'] = 1;
	$here           = WPCPM_Presence::place( 'student', 'recA' );
	ck( 'Presence API keeps nobody, whoever asks it', array( wp_set_presence( $here, 'wpcpm-2-aaaaaaaaaaaa', array(), array( 'user_id' => 2 ) ), $GLOBALS['rows'] ), array( false, array() ) );
	$GLOBALS['rows'][ $here . '|wpcpm-2-aaaaaaaaaaaa' ] = (object) array( 'room' => $here, 'client_id' => 'wpcpm-2-aaaaaaaaaaaa', 'user_id' => 2, 'data' => array() );
	ck( 'a row that is still alive gives no name', array( count( wp_get_presence( $here ) ), WPCPM_Presence::others( $here ) ), array( 1, array() ) );
	$GLOBALS['written'] = 0;
	WPCPM_Presence::arrive( $here, 'bbbbbbbbbbbb' );
	WPCPM_Presence::leave( $here, 'bbbbbbbbbbbb' );
	ck( 'and nothing is written', array( $GLOBALS['written'], count( $GLOBALS['rows'] ) ), array( 0, 1 ) );
	ck( 'the health card\'s line says what is off, that saving works, who can put it right, and why', WPCPM_Presence::health_line(), 'The list of who is online is switched off, and so is the line that says who else has a record open. Saving works as before. Ask the person who maintains the site to put the file wpcpm-presence-check.php back in wp-content/mu-plugins: it limits the list to Administrators, and it is missing or out of date.' );
	ck( 'the record\'s page draws no line and loads no script', array( WPCPM_Presence::line( 'student', 'recA' ), $GLOBALS['scripts'] ), array( '', array() ) );
	ck( 'and a page that was open already gets no answer, which empties its line', WPCPM_Presence::on_heartbeat( array( 'server_time' => 1 ), array( 'wpcpm-presence' => array( 'kind' => 'student', 'key' => 'recA', 'opening' => 'aaaaaaaaaaaa' ) ) ), array( 'server_time' => 1 ) );
	finish();
}

echo "=== Nothing is swept while the check is in place ===\n";

ck( 'no look at the table, and every row stays', $swept, array( 0, array(), array_keys( $before ) ) );
ck( 'Presence API is active', WPCPM_Presence::api_active(), true );
$GLOBALS['rows'] = array();

echo "\n=== The check: an Administrator, and nobody else ===\n";

ck( 'the file says which version it is, and it is the one the plugin asks for', array( WPCPM_PRESENCE_CHECK, WPCPM_Presence::CHECK_VERSION, WPCPM_Presence::check_in_place() ), array( 1, 1, true ) );
ck( 'nobody signed in is refused', wp_can_access_presence_room( 'admin/online' ), false );
ck( 'an account that may edit posts and not manage the program, a sponsor\'s, is refused: who is online, a record, and its own post', array( wp_can_access_presence_room( 'admin/online', 3 ), wp_can_access_presence_room( 'wpcpm/student:recA', 3 ), wp_can_access_presence_room( 'postType/post:5', 3 ) ), array( false, false, false ) );
ck( 'an account with neither right is refused', wp_can_access_presence_room( 'admin/online', 4 ), false );
ck( 'an Administrator reads who is online and who has a record open', array( wp_can_access_presence_room( 'admin/online', 1 ), wp_can_access_presence_room( 'wpcpm/student:recA', 1 ) ), array( true, true ) );
$GLOBALS['uid'] = 1;
ck( 'with no account named it is the reader\'s own right', wp_can_access_presence_room( 'admin/online' ), true );
$GLOBALS['uid'] = 0;
ck( 'a post is for an Administrator who may edit that post', array( wp_can_access_presence_room( 'postType/post:5', 1 ), wp_can_access_presence_room( 'postType/post:5', 2 ) ), array( true, false ) );
ck( 'and a place that names another kind of post than the post is, is refused', wp_can_access_presence_room( 'postType/page:5', 1 ), false );

echo "\n=== The two questions, and the net ===\n";

ck( 'an Administrator is shown and may see; a sponsor, a student and nobody are neither', array( WPCPM_Presence::is_shown( 1 ), WPCPM_Presence::may_see( 1 ), WPCPM_Presence::is_shown( 3 ), WPCPM_Presence::may_see( 3 ), WPCPM_Presence::is_shown( 4 ), WPCPM_Presence::may_see( 4 ), WPCPM_Presence::is_shown( 0 ), WPCPM_Presence::may_see( 0 ) ), array( true, true, false, false, false, false, false, false ) );
ck( 'with the check in place recording stays as the site set it while nobody is signed in yet, as when somebody signs in', array( WPCPM_Presence::recording( true ), WPCPM_Presence::recording( false ) ), array( true, false ) );
/** Whether Presence API records, asked by one account. */
function records_for( $id, $on = true ) { $was = $GLOBALS['uid']; $GLOBALS['uid'] = $id; $says = WPCPM_Presence::recording( $on ); $GLOBALS['uid'] = $was; return $says; }
ck( 'and for an Administrator; for a sponsor or a student nothing records, wherever they are', array( records_for( 1 ), records_for( 1, false ), records_for( 3 ), records_for( 4 ) ), array( true, false, false, false ) );
ck( 'the two nets, the must-use file\'s and the plugin\'s, are the last to answer, so no other code can switch recording on after them', array_map( static function ( $hook ) { return array( is_array( $hook[0] ) ? $hook[0][1] : $hook[0], $hook[1] ); }, $GLOBALS['hooks']['wp_presence_recording_enabled'] ), array( array( 'wpcpm_presence_check_guarded', PHP_INT_MAX ), array( 'recording', PHP_INT_MAX ) ) );
ck( 'the plugin is ready', WPCPM_Presence::ready(), true );
$GLOBALS['switch'] = false;
ck( 'and is not while the site has recording switched off', WPCPM_Presence::ready(), false );
$GLOBALS['switch'] = true;

$GLOBALS['table'] = false;
ck( 'nor while Presence API says that it is not available, without its table for one', WPCPM_Presence::ready(), false );
$GLOBALS['table'] = true;

ck( 'it has nothing to say while all is well', WPCPM_Presence::health_line(), '' );

echo "\n=== Presence API's own answers that ask only for the right to edit a post ===\n";

ck( 'with the check in place all of Presence API stays where it was', count( shown_by_the_api( $shows ) ), count( $shows ) );
$list = array( 'wp-check-locked-posts' => array( 'post-5' ) );
$edit = array( 'presence-editor-ping' => array( 'post_id' => 5 ) );
$lock = array( 'server_time' => 1, 'wp-check-locked-posts' => 'Example Bea is currently editing' );
ck( 'an Administrator on the posts list is told who has a post open', beats_as( 1, $list ), $lock + array( 'presence-widget' => 1, 'presence-fragments' => array( 'editors' => array( 'post-5' => 'Example Bea' ) ) ) );
ck( 'a sponsor there, who may edit the same post, gets WordPress\'s own word on the lock and nothing of Presence API', beats_as( 3, $list ), $lock );
$GLOBALS['rows'] = array();
ck( 'a sponsor in the editor is not told how many are there', beats_as( 3, $edit, 'post' ), array( 'server_time' => 1 ) );
ck( 'and is not kept there', array_keys( $GLOBALS['rows'] ), array() );
$GLOBALS['uid'] = 3;
wp_set_presence( 'postType/post:5', 'editor-3', array(), array( 'user_id' => 3 ) );
$GLOBALS['uid'] = 0;
ck( 'nor when something else of Presence API writes for them', array_keys( $GLOBALS['rows'] ), array() );
beats_as( 1, $edit, 'post' );
ck( 'an Administrator in the editor is', array_keys( $GLOBALS['rows'] ), array( 'postType/post:5|editor-1' ) );
ck( 'the reader\'s right is asked before any other answer to the beat', $GLOBALS['hooks']['heartbeat_received'][4], array( array( 'WPCPM_Presence', 'guard_heartbeat' ), PHP_INT_MIN, 1 ) );

/** Whether an account may read or raise the version of a screen, where Presence API says it may. */
function screen_for( $id, $may = true ) { $was = $GLOBALS['uid']; $GLOBALS['uid'] = $id; $says = apply_filters( 'wp_presence_current_user_can_access_screen', $may, 'post/5' ); $GLOBALS['uid'] = $was; return $says; }
ck( 'while the notice about an old screen is switched off nobody may write to it: its address stays open in Presence API', array( screen_for( 1 ), screen_for( 3 ), screen_for( 4 ) ), array( false, false, false ) );
$GLOBALS['features']['stale-screen'] = true;
ck( 'switched on it is for Administrators only, because it names who saved last, and as Presence API decides', array( screen_for( 1 ), screen_for( 1, false ), screen_for( 3 ) ), array( true, false, false ) );
$GLOBALS['features']['stale-screen'] = false;
$GLOBALS['rows'] = array();

echo "\n=== Who has a record open ===\n";

/** What Presence API keeps now: `<room>|<client id>` by account. */
function kept() { return array_map( function ( $row ) { return $row->user_id; }, $GLOBALS['rows'] ); }
/** The others on a place, as one account reads them. */
function seen_by( $id, $place ) {
	$was            = $GLOBALS['uid'];
	$GLOBALS['uid'] = $id;
	$names          = WPCPM_Presence::others( $place );
	$GLOBALS['uid'] = $was;
	return $names;
}
/** One account opens, or leaves, a place. */
function opens( $id, $place, $opening ) { $was = $GLOBALS['uid']; $GLOBALS['uid'] = $id; WPCPM_Presence::arrive( $place, $opening ); $GLOBALS['uid'] = $was; }
function leaves( $id, $place, $opening ) { $was = $GLOBALS['uid']; $GLOBALS['uid'] = $id; WPCPM_Presence::leave( $place, $opening ); $GLOBALS['uid'] = $was; }

ck( 'a place is the kind and the key, for a student, a mentor and a school', array( WPCPM_Presence::place( 'student', 'recA' ), WPCPM_Presence::place( 'mentor', 'mnt_1' ), WPCPM_Presence::place( 'school', 'lead-12' ) ), array( 'wpcpm/student:recA', 'wpcpm/mentor:mnt_1', 'wpcpm/school:lead-12' ) );
ck( 'any other kind, no key, and a key that is not letters, digits, - and _ have none', array( WPCPM_Presence::place( 'sponsor', 'recA' ), WPCPM_Presence::place( 'student', '' ), WPCPM_Presence::place( 'student', 'rec A' ), WPCPM_Presence::place( 'student', "recA\n" ), WPCPM_Presence::place( 'student', 'recA:1' ) ), array( '', '', '', '', '' ) );
ck( 'a key of 100 characters is the longest', array( WPCPM_Presence::place( 'student', str_repeat( 'a', 100 ) ), WPCPM_Presence::place( 'student', str_repeat( 'a', 101 ) ) ), array( 'wpcpm/student:' . str_repeat( 'a', 100 ), '' ) );

$here = WPCPM_Presence::place( 'student', 'recA' );

opens( 1, $here, 'aaaaaaaaaaaa' );
ck( 'opening a record keeps one row: the record\'s key, the account\'s number and this opening, no name', array( kept(), $GLOBALS['rows'][ $here . '|wpcpm-1-aaaaaaaaaaaa' ]->data ), array( array( $here . '|wpcpm-1-aaaaaaaaaaaa' => 1 ), array() ) );
ck( 'alone, a reader sees nobody, themselves neither', seen_by( 1, $here ), array() );
ck( 'another Administrator sees who it is', seen_by( 2, $here ), array( 'Example Ada' ) );
ck( 'on another record nobody is seen', seen_by( 2, WPCPM_Presence::place( 'mentor', 'recA' ) ), array() );

// Review focus 1.
opens( 1, $here, 'bbbbbbbbbbbb' );
ck( 'with the record open in two tabs a reader still never sees their own name', array( count( $GLOBALS['rows'] ), seen_by( 1, $here ) ), array( 2, array() ) );
ck( 'and another reads that name once', seen_by( 2, $here ), array( 'Example Ada' ) );
leaves( 1, $here, 'aaaaaaaaaaaa' );
ck( 'closing one of the two tabs removes that opening only, and the name stays', array( kept(), seen_by( 2, $here ) ), array( array( $here . '|wpcpm-1-bbbbbbbbbbbb' => 1 ), array( 'Example Ada' ) ) );
leaves( 2, $here, 'bbbbbbbbbbbb' );
ck( 'nobody can take away another\'s opening', seen_by( 2, $here ), array( 'Example Ada' ) );
leaves( 1, $here, 'bbbbbbbbbbbb' );
ck( 'closing the last one takes the name away', array( kept(), seen_by( 2, $here ) ), array( array(), array() ) );

// Review focus 3.
$GLOBALS['caps'][6]  = array( 'wpcpm_manage_program' );
$GLOBALS['names'][6] = 'Example Cyd';
opens( 1, $here, 'aaaaaaaaaaaa' );
opens( 6, $here, 'cccccccccccc' );
ck( 'the names are in order, whoever came first', array( seen_by( 2, $here ), ( function () use ( $here ) { $GLOBALS['names'][6] = 'example aaron'; $n = seen_by( 2, $here ); $GLOBALS['names'][6] = 'Example Cyd'; return $n; } )() ), array( array( 'Example Ada', 'Example Cyd' ), array( 'example aaron', 'Example Ada' ) ) );
$GLOBALS['caps'][6] = array( 'read' );
ck( 'an account that lost its right while its row is alive is not named', array( count( $GLOBALS['rows'] ), seen_by( 2, $here ) ), array( 2, array( 'Example Ada' ) ) );
unset( $GLOBALS['caps'][6], $GLOBALS['names'][6] );
ck( 'nor is a deleted one', array( count( $GLOBALS['rows'] ), seen_by( 2, $here ) ), array( 2, array( 'Example Ada' ) ) );

$GLOBALS['rows']    = array();
$GLOBALS['written'] = 0;
opens( 1, $here, 'aaaaaaaaaaaa' );
ck( 'a sponsor, a student and a visitor read no name', array( seen_by( 3, $here ), seen_by( 4, $here ), seen_by( 0, $here ) ), array( array(), array(), array() ) );
opens( 3, $here, 'dddddddddddd' );
opens( 4, $here, 'dddddddddddd' );
opens( 0, $here, 'dddddddddddd' );
ck( 'and are not kept themselves', array( $GLOBALS['written'], kept() ), array( 1, array( $here . '|wpcpm-1-aaaaaaaaaaaa' => 1 ) ) );
opens( 1, '', 'aaaaaaaaaaaa' );
opens( 1, $here, '' );
opens( 1, $here, 'not an opening' );
ck( 'no place, no opening, or one of another shape writes nothing', array( $GLOBALS['written'], WPCPM_Presence::others( '' ) ), array( 1, array() ) );
$GLOBALS['switch'] = false;
opens( 2, $here, 'eeeeeeeeeeee' );
ck( 'with recording switched off nothing is written and no name is read', array( $GLOBALS['written'], seen_by( 2, $here ) ), array( 1, array() ) );
$GLOBALS['switch'] = true;
$GLOBALS['rows']   = array();

echo "\n=== The words ===\n";

ck( 'nobody else is no words at all', WPCPM_Presence::words( array() ), '' );
ck( 'one', WPCPM_Presence::words( array( 'Example Ada' ) ), 'Example Ada has this open too.' );
ck( 'two', WPCPM_Presence::words( array( 'Example Ada', 'Example Bea' ) ), 'Example Ada and Example Bea have this open too.' );
ck( 'three', WPCPM_Presence::words( array( 'Example Ada', 'Example Bea', 'Example Cyd' ) ), 'Example Ada, Example Bea and 1 other have this open too.' );
ck( 'four', WPCPM_Presence::words( array( 'Example Ada', 'Example Bea', 'Example Cyd', 'Example Dee' ) ), 'Example Ada, Example Bea and 2 others have this open too.' );

echo "\n=== The line on a record's page ===\n";

/** What one account's page draws for a record. */
function drawn_for( $id, $kind, $key ) {
	$was            = $GLOBALS['uid'];
	$GLOBALS['uid'] = $id;
	$html           = WPCPM_Presence::line( $kind, $key );
	$GLOBALS['uid'] = $was;
	return $html;
}

$GLOBALS['openings'] = 0;
ck( 'a sponsor, a student, a visitor, and a kind or a key that is none, get nothing: no box, no row, no script', array( drawn_for( 3, 'student', 'recA' ), drawn_for( 4, 'student', 'recA' ), drawn_for( 0, 'student', 'recA' ), drawn_for( 1, 'sponsor', 'recA' ), drawn_for( 1, 'student', '' ), kept(), $GLOBALS['scripts'] ), array( '', '', '', '', '', array(), array() ) );
ck( 'alone, an Administrator gets the box with nothing in it, not even a space, for a screen reader to hear what comes', drawn_for( 1, 'student', 'recA' ), '<div class="wpcpm-presence" role="status" data-wpcpm-kind="student" data-wpcpm-key="recA" data-wpcpm-opening="open1xxxxxxx"></div>' );
ck( 'and their opening is kept', kept(), array( 'wpcpm/student:recA|wpcpm-1-open1xxxxxxx' => 1 ) );
ck( 'the second one reads who was there first', drawn_for( 2, 'student', 'recA' ), '<div class="wpcpm-presence" role="status" data-wpcpm-kind="student" data-wpcpm-key="recA" data-wpcpm-opening="open2xxxxxxx"><p class="wpcpm-ui-intro">Example Ada has this open too.</p></div>' );
$GLOBALS['names'][1] = 'Example <b>Ada</b>';
ck( 'a name is printed as text', false !== strpos( drawn_for( 2, 'student', 'recA' ), '<p class="wpcpm-ui-intro">Example &lt;b&gt;Ada&lt;/b&gt; has this open too.</p>' ) );
$GLOBALS['names'][1] = 'Example Ada';
$script = $GLOBALS['scripts']['wpcpm-presence'] ?? array();
ck( 'the page loads the check-in, in the footer, after Heartbeat and jQuery', array( $script['src'] ?? '', $script['deps'] ?? '', $script['footer'] ?? '', $script['on'] ?? '' ), array( WPCPM_PLUGIN_URL . 'assets/js/presence.js', array( 'heartbeat', 'jquery' ), true, true ) );
ck( 'with where to say goodbye, its nonce, 30 seconds between two check-ins, and the 150 a name stands', $script['data'] ?? '', array( 'wpcpmPresence' => array( 'ajax' => 'https://example.test/wp-admin/admin-ajax.php', 'nonce' => 'nonce-of-wpcpm_presence_leave', 'every' => 30, 'keep' => 150 ) ) );

/** Whether a stylesheet holds a rule, whatever its spaces and line breaks. */
function has_rule( $sheet, $rule ) { return false !== strpos( (string) preg_replace( '/\s+/', '', (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/css/' . $sheet ) ), (string) preg_replace( '/\s+/', '', $rule ) ); }
ck( 'under a record\'s name and facts the line and the details keep a block between them, and the details keep theirs while the box is empty', array( has_rule( 'dashboard-frame.css', '.wpcpm-frame .wpcpm-ui-item__facts + .wpcpm-presence:not( :empty ), .wpcpm-frame .wpcpm-ui-item__facts + .wpcpm-presence + .wpcpm-ui-table { margin-top: var( --wpcpm-f-block ); }' ) ), array( true ) );
ck( 'the empty box takes no room among a page\'s blocks, and is not hidden from a screen reader either', array( has_rule( 'dashboard-frame.css', '.wpcpm-frame .wpcpm-presence:empty { position: absolute; }' ), has_rule( 'dashboard-frame.css', '.wpcpm-presence:empty { display: none' ) ), array( true, false ) );
ck( 'and what follows it on the Institution Dashboard keeps the head\'s distance, in both widths', array( has_rule( 'institution.css', '.wpcpm-frame .wpcpm-institution > .wpcpm-head + *, .wpcpm-frame .wpcpm-institution > .wpcpm-presence + *,' ), has_rule( 'institution.css', '@media ( max-width: 782px ) { .wpcpm-frame .wpcpm-institution > .wpcpm-head + *, .wpcpm-frame .wpcpm-institution > .wpcpm-presence + *,' ) ), array( true, true ) );

ck( 'the Administrator guide says what the line is and what it is not, in the words the owner approved, under Start here', 1 === substr_count( (string) strstr( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'docs/sections/60-admin-start.md' ), "\n### ", true ), "\n\nWhen another Administrator has the same student, mentor or school open, a line at the top of the page says who. It does not lock the page: agree with them who saves.\n" ) );

echo "\n=== The check-in ===\n";

/** One account's page checks in; `$asks` is what it sends. */
function beats( $id, $asks ) {
	$was            = $GLOBALS['uid'];
	$GLOBALS['uid'] = $id;
	$answer         = apply_filters( 'heartbeat_received', array( 'other' => 1 ), null === $asks ? array( 'other' => 1 ) : array( 'wpcpm-presence' => $asks ), 'front' );
	$GLOBALS['uid'] = $was;
	unset( $answer['presence-widget'] );
	return $answer;
}
$asks            = array( 'kind' => 'student', 'key' => 'recA', 'opening' => 'aaaaaaaaaaaa' );
$GLOBALS['rows'] = array();

ck( 'a check-in keeps the opening, and alone is answered with no words and a fresh nonce for the goodbye', array( beats( 1, $asks ), kept() ), array( array( 'other' => 1, 'wpcpm-presence' => array( 'words' => '', 'nonce' => 'nonce-of-wpcpm_presence_leave' ) ), array( 'wpcpm/student:recA|wpcpm-1-aaaaaaaaaaaa' => 1 ) ) );
ck( 'with another there it is answered with who', beats( 2, array( 'opening' => 'bbbbbbbbbbbb' ) + $asks ), array( 'other' => 1, 'wpcpm-presence' => array( 'words' => 'Example Ada has this open too.', 'nonce' => 'nonce-of-wpcpm_presence_leave' ) ) );
$GLOBALS['rows'] = array_slice( $GLOBALS['rows'], 0, 1, true );
ck( 'a sponsor, a student and a visitor who ask are not answered', array( beats( 3, $asks ), beats( 4, $asks ), beats( 0, $asks ) ), array_fill( 0, 3, array( 'other' => 1 ) ) );
ck( 'nor is a kind that is not on the list, half a question, or no question', array( beats( 1, array( 'kind' => 'sponsor' ) + $asks ), beats( 1, array( 'kind' => array( 'student' ) ) + $asks ), beats( 1, array( 'opening' => '' ) + $asks ), beats( 1, 'student' ), beats( 1, null ) ), array_fill( 0, 5, array( 'other' => 1 ) ) );
ck( 'and none of them was kept', kept(), array( 'wpcpm/student:recA|wpcpm-1-aaaaaaaaaaaa' => 1 ) );

echo "\n=== The leaving ===\n";

/** One account's page says goodbye; answers how the handler ended. */
function goodbye( $id, $posted ) {
	$was            = $GLOBALS['uid'];
	$GLOBALS['uid'] = $id;
	$_POST          = $posted;
	try {
		foreach ( $GLOBALS['hooks']['wp_ajax_wpcpm_presence_leave'] ?? array() as $one ) {
			call_user_func( $one[0] );
		}
		$ended = 'ran on';
	} catch ( Stopped $e ) {
		$ended = $e->getMessage();
	}
	$GLOBALS['uid'] = $was;
	$_POST          = array();
	return $ended;
}
$says = $asks + array( 'nonce' => 'nonce-of-wpcpm_presence_leave' );

ck( 'a wrong nonce is refused and nothing goes', array( goodbye( 1, array( 'nonce' => 'x' ) + $asks ), count( kept() ) ), array( 'refused', 1 ) );
ck( 'another\'s goodbye does not take the opening away', array( goodbye( 2, $says ), count( kept() ) ), array( 'done', 1 ) );
ck( 'the reader\'s own does', array( goodbye( 1, $says ), kept() ), array( 'done', array() ) );
ck( 'a visitor has no such address', isset( $GLOBALS['hooks']['wp_ajax_nopriv_wpcpm_presence_leave'] ), false );

echo "\n=== The script, in node ===\n";

$node = trim( (string) shell_exec( 'command -v node 2>/dev/null' ) );

if ( '' === $node ) {
	echo "skip presence.js was not run: node is not on the path\n";
} else {
	$out    = array();
	$status = 0;
	exec( escapeshellarg( $node ) . ' ' . escapeshellarg( __DIR__ . '/js/presence.js' ) . ' ' . escapeshellarg( WPCPM_PLUGIN_DIR . 'assets/js/presence.js' ) . ' 2>&1', $out, $status );
	echo implode( "\n", $out ) . "\n";
	$shown = array( count( preg_grep( '/^(ok   |FAIL )/', $out ) ), count( preg_grep( '/^FAIL /', $out ) ) );
	ck( 'every scenario of bin/js/presence.js ran, and none differs', array( $status, (string) end( $out ), $shown[0] > 0 ), array( 0, $shown[0] . ' scenarios, 0 differ', true ) );
}

$GLOBALS['rows'] = array();

ck( 'the must-use file by itself, with this plugin switched off or removed, lets Presence API record nobody, nor say who saved a screen last: the guards on what it shows are the plugin\'s', array( $alone, wp_presence_recording_enabled() ), array( array( false, false ), true ) );

echo "\n=== The other states of the site ===\n";

$worlds = array(
	'missing'                               => 'the must-use file is missing',
	'old'                                   => 'the must-use file is an older one',
	'missing-without:wp_remove_user_presence' => 'the must-use file is missing and Presence API has no wp_remove_user_presence()',
	'missing-earlier'                       => 'the must-use file is missing and Presence API is an earlier version',
	'earlier'                               => 'Presence API is an earlier version than the one this is tried with',
	'unnumbered'                            => 'Presence API does not say its version',
	'off'                                   => 'Presence API is not active',
	'taken'                                 => 'somebody else answers the question before the must-use file does',
	'without:wp_set_presence'               => 'Presence API lost wp_set_presence()',
	'without:wp_get_presence'               => 'Presence API lost wp_get_presence()',
	'without:wp_remove_presence'            => 'Presence API lost wp_remove_presence()',
	'without:wp_presence_recording_enabled' => 'Presence API lost wp_presence_recording_enabled()',
	'without:wp_presence_is_available'      => 'Presence API has no wp_presence_is_available()',
);

foreach ( $worlds as $name => $said ) {
	$out    = array();
	$status = 0;
	exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' ' . escapeshellarg( $name ) . ' 2>&1', $out, $status );
	echo "--- $said\n     " . implode( "\n     ", $out ) . "\n";
	ck( "nothing differs when $said", array( $status, 1 === preg_match( '/^ALL PASS \([1-9]\d* checks\)$/', (string) end( $out ) ) ), array( 0, true ) );
}

echo "\n";
finish();
