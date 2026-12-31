<?php
/**
 * The Student Duplicate Finder's screen and handlers.
 *
 * `WPCPM_Duplicate_Finder` and `WPCPM_Duplicate_Finder_Screen` against a report the real scan
 * wrote from a base this suite holds, with the real rules, vault, seal, request readers and
 * flash. What each block pins, and why:
 *
 * - **The capability first, then the nonce, on every door**: the list, the confirmation, View
 *   copy, Scan now, Cancel, the progress tick and Delete. Somebody without the capability meets
 *   wp_die() or a 403, and no nonce is even looked at (spec 3.9 and 7.3).
 * - **The Delete button's nonce is tied to exactly the rows the confirmation listed** (spec
 *   7.2): the same rows in any order are the same token, one row more is another, a posted
 *   value that is neither a student key nor a table and record pair never reaches the hash, and a scan that rewrites the report between the two presses changes the token.
 * - The list ticks nothing by itself, gives a Ready student one checkbox and a student who needs
 *   a decision one per row that may go, shows a row the site points at as a disabled checkbox
 *   that points at its reason, and says why nothing can be ticked while deleting is switched off.
 *   While a scan runs, the list stays and Review selection waits.
 * - The confirmation lists what a press of Delete removes and what was left out, the rows that
 *   would leave a student no row in a table among them, and Back to the list returns with the
 *   same ticks.
 * - The notice after a delete says what went, what was refused and why, and when to try again,
 *   and a press refused as a whole says why nothing was deleted.
 * - **While the finder is not listed, every press comes back to the Tools screen, which says what happened once**: the
 *   finder has no page then, and its own address would answer with WordPress's permission error.
 * - The log holds no name and no address, and offers View copy behind a nonce keyed to the copy;
 *   a copy opens whole for a manager, and not at all once it is erased.
 * - **Every table scrolls sideways in a box a keyboard reaches** (1.122.36): a tab stop named by
 *   the words above the table, a student's by their name and address, so no two boxes of a screen
 *   share a name, not even two students' of one name; a group on the list, which holds every
 *   student, and a region elsewhere; the source opens no box another way, and the box's focus ring
 *   is wp-admin's own.
 *
 * Fixtures are synthetic: example.test addresses and record IDs that spell what they are.
 *
 * Run from the plugin root:  php bin/test-duplicate-finder.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/wp-content/plugins/wpcredits-program-manager/' );
define( 'WPCPM_VERSION', 'test' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'ARRAY_A', 'ARRAY_A' );

class RedirectSignal extends Exception {}
class DieSignal extends Exception {}
class JsonSignal extends Exception {
	public $payload;
	public function __construct( array $payload ) { parent::__construct( 'json' ); $this->payload = $payload; }
}

$GLOBALS['opts']      = array();
$GLOBALS['umeta']     = array();
$GLOBALS['posts']     = array();
$GLOBALS['meta']      = array();
$GLOBALS['cron']      = array();
$GLOBALS['hooks']     = array();
$GLOBALS['enqueued']  = array();
$GLOBALS['usermeta']  = array();
$GLOBALS['postmeta']  = array();
$GLOBALS['nonces']    = array();
$GLOBALS['caps']      = true;
$GLOBALS['uid']       = 1;
$GLOBALS['switch']    = false;
$GLOBALS['connected'] = true;
$GLOBALS['now']       = time();

class WP_Error {
	private $code, $message, $data;
	public function __construct( $c = '', $m = '', $d = null ) { $this->code = $c; $this->message = $m; $this->data = $d; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}
class WP_Post {
	public $ID = 0, $post_type = '', $post_status = '', $post_title = '', $post_content = '', $post_author = 0, $post_date_gmt = '';
}
class WP_User {
	public $ID = 0, $display_name = '';
	public function __construct( $id, $name ) { $this->ID = $id; $this->display_name = $name; }
}

function is_wp_error( $t ) { return $t instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_attr__( $s, $d = null ) { return esc_html( $s ); }
function esc_url( $s ) { return (string) $s; }
function wp_kses( $s, $allowed ) { return $s; }
function number_format_i18n( $n ) { return (string) $n; }
function wp_date( $f, $t = null ) { return gmdate( $f, null === $t ? time() : (int) $t ); }
function human_time_diff( $a, $b = null ) { return '2 hours'; }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function add_query_arg( $key, $value, $url ) { return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . $key . '=' . rawurlencode( (string) $value ); }
function wp_create_nonce( $action ) { return 'n-' . $action; }
function wp_nonce_url( $url, $action ) { return $url . '&_wpnonce=' . wp_create_nonce( $action ); }
// Core's fields, as it prints them, ids included, so a screen that gives two elements one id shows it.
function wp_referer_field( $display = true ) {
	$field = '<input type="hidden" name="_wp_http_referer" value="/wp-admin/admin.php?page=wpcpm-tool-duplicate-finder" />';
	if ( $display ) {
		echo $field;
	}
	return $field;
}
function wp_nonce_field( $action = -1, $name = '_wpnonce', $referer = true, $display = true ) {
	$field = '<input type="hidden" id="' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( wp_create_nonce( $action ) ) . '" />' . ( $referer ? wp_referer_field( false ) : '' );
	if ( $display ) {
		echo $field;
	}
	return $field;
}
function check_admin_referer( $action = -1, $arg = '_wpnonce' ) { $GLOBALS['nonces'][] = $action; return 1; }
function check_ajax_referer( $action = -1, $arg = false ) { $GLOBALS['nonces'][] = $action; return 1; }
function wp_die( $m = '', $c = 0 ) { throw new DieSignal( (string) $m ); }
function wp_safe_redirect( $u ) { throw new RedirectSignal( $u ); }
function wp_send_json_error( $d = null, $c = null ) { throw new JsonSignal( array( 'success' => false, 'data' => $d, 'code' => $c ) ); }
function wp_send_json_success( $d = null ) { throw new JsonSignal( array( 'success' => true, 'data' => $d ) ); }
function submit_button( $text = null, $type = 'primary', $name = 'submit', $wrap = true, $other = null ) {
	$id     = is_array( $other ) && isset( $other['id'] ) ? $other['id'] : $name;
	$button = '<input type="submit" name="' . esc_attr( $name ) . '" id="' . esc_attr( $id ) . '" class="button button-' . esc_attr( $type ) . '" value="' . esc_attr( $text ) . '" />';

	echo $wrap ? '<p class="submit">' . $button . '</p>' : $button;
}
function checked( $checked, $current = true, $display = true ) {
	$result = (string) $checked === (string) $current ? " checked='checked'" : '';
	if ( $display ) {
		echo $result;
	}
	return $result;
}
function get_userdata( $id ) { return 7 === (int) $id ? new WP_User( 7, 'Pat Manager' ) : false; }
function get_current_user_id() { return $GLOBALS['uid']; }
function get_user_meta( $id, $k, $single = false ) { return isset( $GLOBALS['umeta'][ (int) $id ][ $k ] ) ? $GLOBALS['umeta'][ (int) $id ][ $k ] : ''; }
function update_user_meta( $id, $k, $v ) { $GLOBALS['umeta'][ (int) $id ][ $k ] = $v; return true; }
// The flash slashes what it writes for core's user meta, which unslashes it; this one keeps what it
// is handed, so the slash is the identity here (bin/test-flash.php holds the flash to core's).
function wp_slash( $v ) { return $v; }
function delete_user_meta( $id, $k ) { unset( $GLOBALS['umeta'][ (int) $id ][ $k ] ); return true; }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function wp_unslash( $v ) { return $v; }
function absint( $v ) { return abs( (int) $v ); }
function wp_json_encode( $v ) { return json_encode( $v ); }
function add_action( $hook, $callback, $priority = 10, $args = 1 ) { $GLOBALS['hooks'][ $hook ][] = $callback; return true; }
function wp_enqueue_style( $handle, $src = '', $deps = array() ) { $GLOBALS['enqueued'][] = array( 'style', $handle, $deps ); }
function wp_enqueue_script( $handle, $src = '', $deps = array() ) { $GLOBALS['enqueued'][] = array( 'script', $handle, $deps ); }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function add_option( $k, $v, $dep = '', $a = null ) {
	if ( array_key_exists( $k, $GLOBALS['opts'] ) ) {
		return false;
	}
	$GLOBALS['opts'][ $k ] = $v;
	return true;
}
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ] ); return true; }
function wp_next_scheduled( $hook ) { return isset( $GLOBALS['cron'][ $hook ] ) ? $GLOBALS['cron'][ $hook ] : false; }
function wp_get_scheduled_event( $hook ) { return false; }
function wp_schedule_event( $ts, $recurrence, $hook ) { $GLOBALS['cron'][ $hook ] = $ts; return true; }
function wp_schedule_single_event( $ts, $hook ) { $GLOBALS['cron'][ $hook ] = $ts; return true; }
function wp_clear_scheduled_hook( $hook ) { unset( $GLOBALS['cron'][ $hook ] ); return 0; }
function wp_insert_post( $args, $wp_error = false ) {
	static $next = 100;
	$post                = new WP_Post();
	$post->ID            = ++$next;
	$post->post_type     = $args['post_type'];
	$post->post_status   = $args['post_status'];
	$post->post_title    = $args['post_title'];
	$post->post_content  = $args['post_content'];
	$post->post_author   = (int) $args['post_author'];
	$post->post_date_gmt = gmdate( 'Y-m-d H:i:s', $GLOBALS['now'] );
	$GLOBALS['posts'][ $post->ID ] = $post;
	return $post->ID;
}
function get_post( $id ) { return isset( $GLOBALS['posts'][ (int) $id ] ) ? $GLOBALS['posts'][ (int) $id ] : null; }
function wp_update_post( $args ) {
	if ( isset( $GLOBALS['posts'][ (int) $args['ID'] ] ) && array_key_exists( 'post_content', $args ) ) {
		$GLOBALS['posts'][ (int) $args['ID'] ]->post_content = $args['post_content'];
	}
	return (int) $args['ID'];
}
function wp_delete_post( $id, $force = false ) { unset( $GLOBALS['posts'][ (int) $id ], $GLOBALS['meta'][ (int) $id ] ); return true; }
function update_post_meta( $id, $k, $v ) { $GLOBALS['meta'][ (int) $id ][ $k ] = $v; return true; }
function get_post_meta( $id, $k = '', $single = false ) { return isset( $GLOBALS['meta'][ (int) $id ][ $k ] ) ? $GLOBALS['meta'][ (int) $id ][ $k ] : ''; }
function get_posts( $args ) {
	$posts = array_filter( $GLOBALS['posts'], static function ( $p ) use ( $args ) { return $p->post_type === $args['post_type']; } );
	krsort( $posts );
	if ( isset( $args['numberposts'] ) && $args['numberposts'] > 0 ) {
		$posts = array_slice( $posts, 0, (int) $args['numberposts'], true );
	}
	return ( isset( $args['fields'] ) && 'ids' === $args['fields'] ) ? array_keys( $posts ) : array_values( $posts );
}
require_once __DIR__ . '/stubs/caps.php';
require_once __DIR__ . '/stubs/scroll-regions.php';

/* ---- the other pieces, stubbed to their contracts ----------------------- */

class WPCPM_Roles {
	const CAP_MANAGE = 'wpcpm_manage_program';
}
/** Airtable, as the suite holds it in $GLOBALS['base']. The scan reads whole tables. */
class WPCPM_Airtable {
	/** How many clients were made: the retired page and a copy opened in site mode make none. */
	public static $made = 0;
	public function __construct( $settings = null ) { ++self::$made; }
	public function fetch_page( $table, array $args = array() ) {
		return array( 'records' => isset( $GLOBALS['base'][ $table ] ) ? $GLOBALS['base'][ $table ] : array(), 'offset' => null );
	}
	public static function is_record_id( $value ) { return is_scalar( $value ) && 1 === preg_match( '/^rec[A-Za-z0-9]{14}$/', trim( (string) $value ) ); }
}
class WPCPM_Settings {
	public static function get() { return array( 'base_id' => 'appTEST', 'students_table' => 'tblSTUDENTS', 'reports_table' => 'tblREPORTS', 'feedback_table' => 'tblFEEDBACK', 'duplicate_delete_enabled' => $GLOBALS['switch'] ); }
	public static function is_connected() { return $GLOBALS['connected']; }
	// The fingerprints a settings form carries (1.123.58): none here, the screen's own suite reads them.
	public static function drawn_fields( $scope ) { return ''; }
	/** The reader's one setting, `people_on_site`, from `$GLOBALS['on_site']`: off unless a check turns it on. */
	public static function get_value( $key, $fallback = null ) { return 'people_on_site' === $key ? ! empty( $GLOBALS['on_site'] ) : $fallback; }
}
class WPCPM_Students_Sync {
	const EVERY_THREE_HOURS = 'wpcpm_three_hours';
	public static function register_interval() {}
	public static function cycle_start() { return 1788998400; }
}
class WPCPM_Mentors_Sync {
	public static function tracked_statuses( $settings = null ) {
		$active = array( 'In Sensei', 'In Sensei 50h', 'Developer Track', 'Designer Track', 'Paused', 'Pending graduation' );
		return array( 'active' => $active, 'past' => array( 'Graduate', 'Dropped out' ), 'all' => $active );
	}
}
class WPCPM_Program {
	public static function labels() { return array( 'In Sensei' => '150h' ); }
	public static function track( $status ) { return '150h'; }
}
class WPCPM_Student_Report_Form {
	public static function fields( $track ) { return array( 'Beginner WordPress User - final grade' => array() ); }
}
class WPCPM_Mentors {
	public static function format_duration( $seconds ) { return gmdate( 'H:i:s', (int) $seconds ); }
}
class Test_WPDB {
	public $usermeta = 'wp_usermeta', $postmeta = 'wp_postmeta', $posts = 'wp_posts';
	public function prepare( $sql, $args ) { return array( $sql, (array) $args ); }
	public function get_results( $prepared, $output = null ) {
		list( $sql, $ids ) = $prepared;
		$rows = array();
		foreach ( false !== strpos( $sql, 'wp_usermeta' ) ? $GLOBALS['usermeta'] : $GLOBALS['postmeta'] as $row ) {
			if ( in_array( $row['meta_value'], $ids, true ) ) {
				$rows[] = $row;
			}
		}
		return $rows;
	}
}
$GLOBALS['wpdb'] = new Test_WPDB();

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-secret.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-request.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-flash.php';
// The rows the finder's Settings section is drawn with, and the Settings screen whose handler its Save
// posts to, as the plugin's loader requires them.
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-form-errors.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-settings-rows.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-settings-screen.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-guide-jobs.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-checker-cards.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-settings-cards.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-settings-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-tool.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-duplicate-rules.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-duplicates-scan.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-duplicate-vault.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-duplicate-delete.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-duplicate-finder-screen.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-duplicate-finder.php';
// The Tools screen, which the finder's presses come back to while it has no page of its own.
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-admin.php';
// The reader, the freeze and the UTC form the freeze's line writes its time in: the setting off and nothing frozen in
// every block but the one about them.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-freeze.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-move-card.php';

/** The registry, holding the finder alone: what the Tools screen draws its cards and its notices from. */
class WPCPM_Tools {
	public static function all() { return array( 'duplicate-finder' => $GLOBALS['finder'] ); }
	public static function listed() { return array_filter( self::all(), static function ( $tool ) { return $tool->listed(); } ); }
	public static function get( $id ) { return 'duplicate-finder' === $id ? $GLOBALS['finder'] : null; }
}

$fails = 0;
$total = 0;

/**
 * Assert and report.
 *
 * @param string $label What is being checked.
 * @param mixed  $got   Actual.
 * @param mixed  $want  Expected.
 */
function ck( $label, $got, $want ) {
	global $fails, $total;

	++$total;

	if ( $got === $want ) {
		printf( "ok   %s\n", $label );
		return;
	}

	++$fails;
	printf( "FAIL %s\n     got:  %s\n     want: %s\n", $label, var_export( $got, true ), var_export( $want, true ) );
}

/**
 * A record ID that says what it is.
 *
 * @param string $tag Up to fourteen letters and digits.
 * @return string
 */
function rid( $tag ) {
	return 'rec' . str_pad( strtoupper( $tag ), 14, '0' );
}

/**
 * A record in the shape the API returns.
 *
 * @param string $tag     Record ID tag.
 * @param string $created ISO 8601.
 * @param array  $fields  Cells.
 * @return array
 */
function record( $tag, $created, array $fields ) {
	return array(
		'id'          => rid( $tag ),
		'createdTime' => $created,
		'fields'      => $fields,
	);
}

/**
 * Knock on one door: run a handler or the screen, and say how it ended.
 *
 * @param callable $fn The handler.
 * @return mixed 'returned', 'die', 'redirect <url>', or the JSON a tick answered with.
 */
function door( callable $fn ) {
	$GLOBALS['nonces'] = array();
	ob_start();

	try {
		$fn();
		$out = 'returned';
	} catch ( RedirectSignal $e ) {
		$out = 'redirect ' . $e->getMessage();
	} catch ( DieSignal $e ) {
		$out = 'die';
	} catch ( JsonSignal $e ) {
		$out = $e->payload;
	}

	$GLOBALS['html'] = (string) ob_get_clean();

	return $out;
}

/**
 * The screen, as the current user sees it with this request.
 *
 * @param array $get  Query arguments.
 * @param array $post Posted fields.
 * @return string The markup.
 */
function page( array $get = array(), array $post = array() ) {
	global $finder;

	$_GET  = $get;
	$_POST = $post;
	door( array( $finder, 'render_admin_page' ) );
	$_GET  = array();
	$_POST = array();

	return $GLOBALS['html'];
}

/**
 * The notices the Tools screen draws for the next request of the person who pressed: somebody of an id of their own who
 * holds the same user meta, since a flash is remembered for its reader for the length of a request.
 *
 * @return string[] Each notice's whole markup.
 */
function tools_notices() {
	$from             = $GLOBALS['uid'];
	$GLOBALS['uid']   = 1000 + $from;
	$GLOBALS['umeta'][ $GLOBALS['uid'] ] = isset( $GLOBALS['umeta'][ $from ] ) ? $GLOBALS['umeta'][ $from ] : array();

	door( array( new WPCPM_Admin(), 'render_tools' ) );
	preg_match_all( '#<div class="notice .*?</div>#s', $GLOBALS['html'], $found );

	return $found[0];
}

/**
 * Whether the markup holds this text.
 *
 * @param string $html   Markup.
 * @param string $needle Text.
 * @return bool
 */
function has( $html, $needle ) {
	return false !== strpos( $html, $needle );
}

/**
 * The ids a screen gives more than one of its elements, and how many.
 *
 * @param string $html Markup.
 * @return array<string, int>
 */
function ids_twice( $html ) {
	preg_match_all( '#\sid="([^"]*)"#', $html, $ids );

	return array_filter(
		array_count_values( $ids[1] ),
		static function ( $times ) {
			return $times > 1;
		}
	);
}

/**
 * Each nonce field a screen prints under the name `check_admin_referer()` reads: its id and its value.
 *
 * @param string $html Markup.
 * @return array[]
 */
function nonce_fields( $html ) {
	preg_match_all( '#<input type="hidden" id="([^"]*)" name="_wpnonce" value="([^"]*)" />#', $html, $found, PREG_SET_ORDER );

	return array_map(
		static function ( $field ) {
			return array( $field[1], $field[2] );
		},
		$found
	);
}

/*
 * The base: Ada is Ready (an older row in each table with nothing attached); Bo needs a decision
 * (the newest Students row did not move forward while the older one is live), and his name is
 * markup, which the screen must print as text; Cy needs a decision because the site's account
 * points at his older report row.
 */
$GLOBALS['base'] = array(
	'tblSTUDENTS' => array(
		record( 'stuold', '2026-01-27T10:00:00.000Z', array( 'Email' => 'ada@example.test', 'Full Name' => 'Ada Example', 'Status' => 'Not moving forward' ) ),
		record( 'stunew', '2026-09-09T10:00:00.000Z', array( 'Email' => 'ada@example.test', 'Full Name' => 'Ada Example', 'Status' => 'In Sensei' ) ),
		record( 'othold', '2026-02-01T10:00:00.000Z', array( 'Email' => 'bo@example.test', 'Full Name' => 'Bo <b>Example</b>', 'Status' => 'In Sensei' ) ),
		record( 'othnew', '2026-08-01T10:00:00.000Z', array( 'Email' => 'bo@example.test', 'Full Name' => 'Bo <b>Example</b>', 'Status' => 'Not moving forward' ) ),
		record( 'lkstu', '2026-03-01T10:00:00.000Z', array( 'Email' => 'cy@example.test', 'Full Name' => 'Cy Example', 'Status' => 'In Sensei' ) ),
	),
	'tblREPORTS'  => array(
		record( 'repold', '2026-02-02T10:00:00.000Z', array( 'Email' => 'ada@example.test', 'Name' => 'Ada Example', 'Status' => 'Not moving forward' ) ),
		record( 'repnew', '2026-09-09T10:00:05.000Z', array( 'Email' => 'ada@example.test', 'Name' => 'Ada Example', 'Status' => 'In Sensei' ) ),
		record( 'lkold', '2026-03-02T10:00:00.000Z', array( 'Email' => 'cy@example.test', 'Name' => 'Cy Example', 'Status' => 'Not moving forward' ) ),
		record( 'lknew', '2026-06-02T10:00:00.000Z', array( 'Email' => 'cy@example.test', 'Name' => 'Cy Example', 'Status' => 'In Sensei' ) ),
	),
	'tblFEEDBACK' => array(
		record( 'fbold', '2026-02-02T10:00:00.000Z', array( 'Email' => 'ada@example.test', 'Name' => 'Ada Example' ) ),
		record( 'fbnew', '2026-09-09T10:00:05.000Z', array( 'Email' => 'ada@example.test', 'Name' => 'Ada Example', 'Course' => 'In Sensei' ) ),
	),
);
$GLOBALS['usermeta'] = array( array( 'user_id' => 9, 'meta_key' => 'wpcpm_student_record_id', 'meta_value' => rid( 'lkold' ) ) );

$finder = new WPCPM_Duplicate_Finder();
$ada    = WPCPM_Duplicate_Rules::key( 'ada@example.test' );
$url    = 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-duplicate-finder';
$tools  = 'https://example.test/wp-admin/admin.php?page=wpcpm-tools';

/* ---- the tool ------------------------------------------------------------ */

echo "\n=== A tool with a page of its own ===\n";

ck( 'the Student Duplicate Finder, at its own page slug', array( $finder->id(), $finder->label(), $finder->page_slug() ), array( 'duplicate-finder', 'Student Duplicate Finder', 'wpcpm-tool-duplicate-finder' ) );
ck( 'the Tools screen\'s card says when nothing has been scanned yet', $finder->status_line(), 'No scan has run yet.' );

$GLOBALS['connected'] = false;
$not_connected        = array( $finder->status_line(), $finder->is_ready() );
$GLOBALS['connected'] = true;
ck( 'and, with Airtable not connected, why the finder cannot run, which the Tools screen prints as its warning', $not_connected, array( 'Airtable is not connected yet, so this tool cannot run.', false ) );
ck( 'it keeps one setting, whether deleting is on, saved under its own scope', array( method_exists( $finder, 'settings_keys' ) ? $finder->settings_keys() : null, method_exists( $finder, 'settings_scope' ) ? $finder->settings_scope() : null ), array( array( 'duplicate_delete_enabled' ), 'tool:duplicate-finder' ) );

$finder->boot();
ck( 'boot hooks Scan now, Cancel, Delete, the progress tick, the scan, the copies and the assets', array_values( array_diff( array( 'admin_post_wpcpm_duplicates_scan_now', 'admin_post_wpcpm_duplicates_cancel', 'admin_post_wpcpm_duplicates_delete', 'wp_ajax_wpcpm_duplicates_progress', 'wpcpm_duplicates_scan', 'wpcpm_duplicates_tick', 'wpcpm_duplicates_purge', 'init', 'admin_enqueue_scripts' ), array_keys( $GLOBALS['hooks'] ) ) ), array() );
ck( 'and no admin-post door for the confirmation or View copy, which are pages and change nothing', array( isset( $GLOBALS['hooks']['admin_post_wpcpm_duplicates_review'] ), isset( $GLOBALS['hooks']['admin_post_wpcpm_duplicates_view'] ) ), array( false, false ) );
ck( 'the scan is on the clock from the first boot, 150 minutes into the cycle', isset( $GLOBALS['cron']['wpcpm_duplicates_scan'] ) ? $GLOBALS['cron']['wpcpm_duplicates_scan'] : 0, 1788998400 + 150 * MINUTE_IN_SECONDS );

$finder->enqueue_assets( 'wpcredits-program_page_wpcpm-tool-duplicate-finder' );
ck( 'its stylesheet builds on the plugin\'s admin sheet, and its script loads, on its own screen', $GLOBALS['enqueued'], array( array( 'style', 'wpcpm-duplicates', array( 'wpcpm-admin' ) ), array( 'script', 'wpcpm-duplicates', array() ) ) );
$GLOBALS['enqueued'] = array();
$finder->enqueue_assets( 'wpcredits-program_page_wpcpm-settings' );
ck( 'and on no other', $GLOBALS['enqueued'], array() );

/* ---- the doors -------------------------------------------------------------- */

echo "\n=== The capability first, then the nonce, on every door ===\n";

$GLOBALS['caps'] = false;
$shut            = array();
foreach ( array( 'handle_scan', 'handle_cancel', 'handle_delete', 'render_admin_page' ) as $method ) {
	$_POST           = array( 'wpcpm_review' => '1', 'wpcpm_students' => array( $ada ) );
	$shut[ $method ] = array( door( array( $finder, $method ) ), $GLOBALS['nonces'] );
}
$_POST              = array();
$_GET               = array( 'wpcpm_copy' => '101' );
$shut['View copy'] = array( door( array( $finder, 'render_admin_page' ) ), $GLOBALS['nonces'] );
$_GET               = array();
ck( 'without the capability every door is wp_die(), and no nonce is looked at', $shut, array_fill_keys( array( 'handle_scan', 'handle_cancel', 'handle_delete', 'render_admin_page', 'View copy' ), array( 'die', array() ) ) );

$tick = door( array( $finder, 'handle_tick' ) );
ck( 'and the progress tick answers 403 before its nonce', array( $tick['success'], $tick['code'], $GLOBALS['nonces'] ), array( false, 403, array() ) );
$GLOBALS['caps'] = true;

echo "\n=== Scan now, the progress tick and Cancel ===\n";

$GLOBALS['connected'] = false;
ck( 'Scan now with Airtable not connected: back to the screen, and no scan', array( door( array( $finder, 'handle_scan' ) ), $GLOBALS['nonces'], WPCPM_Duplicates_Scan::is_running() ), array( 'redirect ' . $url, array( 'wpcpm_duplicates_scan_now' ), false ) );
$GLOBALS['connected'] = true;

ck( 'Scan now: under its own nonce, a scan starts and the screen comes back', array( door( array( $finder, 'handle_scan' ) ), $GLOBALS['nonces'], WPCPM_Duplicates_Scan::is_running() ), array( 'redirect ' . $url, array( 'wpcpm_duplicates_scan_now' ), true ) );

$state            = get_option( WPCPM_Duplicates_Scan::OPT_STATE );
$state['started'] = 1;
update_option( WPCPM_Duplicates_Scan::OPT_STATE, $state );
$GLOBALS['uid']   = 24;
ck( 'Scan now while a scan runs: back to the screen, and the running scan left as it was', array( door( array( $finder, 'handle_scan' ) ), get_option( WPCPM_Duplicates_Scan::OPT_STATE )['started'] ), array( 'redirect ' . $url, 1 ) );
ck( 'with a notice that says so', has( page(), 'A scan is already running; its progress is shown below.' ), true );
$GLOBALS['uid']   = 1;

ck( 'Cancel: under its own nonce, the scan stops', array( door( array( $finder, 'handle_cancel' ) ), $GLOBALS['nonces'], WPCPM_Duplicates_Scan::is_running() ), array( 'redirect ' . $url, array( 'wpcpm_duplicates_cancel' ), false ) );

door( array( $finder, 'handle_scan' ) );
$tick = door( array( $finder, 'handle_tick' ) );
ck( 'the tick runs a slice under its own nonce and answers with progress; this base takes one', array( $tick['success'], $GLOBALS['nonces'], $tick['data']['running'] ), array( true, array( 'wpcpm_duplicates_progress' ), false ) );
ck( 'and the list is written: three duplicated students, one of them Ready', array( WPCPM_Duplicates_Scan::report()['counts']['addresses'], WPCPM_Duplicates_Scan::report()['counts']['ready'] ), array( 3, 1 ) );
ck( 'which the Tools screen\'s card now reads', 0 === strpos( $finder->status_line(), '3 duplicated students, read ' ), true );

/* ---- the list ------------------------------------------------------------------- */

echo "\n=== The list ===\n";

$GLOBALS['switch'] = true;
$html              = page();
$ada_box           = '<input type="checkbox" name="wpcpm_students[]" value="' . $ada . '" data-rows="students reports feedback" data-ready />';

// The list's own boxes: the switch in the Settings section above it is ticked, deleting being on.
ck( 'nothing in the list is ticked by itself', has( preg_match( '#<form method="post" action="[^"]*" class="wpcpm-duplicates__form" data-wpcpm-duplicates>.*?</form>#s', $html, $list_form ) ? $list_form[0] : $html, ' checked' ), false );
ck( 'a Ready student has one checkbox, for their older row in each table, named for what it does', array( has( $html, $ada_box ), has( $html, 'Delete the 3 older rows of <span id="wpcpm-dup-' . $ada . '-name">Ada Example</span>' ) ), array( true, true ) );
ck( 'and no checkbox on a row of their own', has( $html, 'value="students:' . rid( 'stuold' ) . '"' ), false );
ck( 'a student who needs a decision has a checkbox on each row that may go, named for screen readers', array( has( $html, 'name="wpcpm_rows[]" value="students:' . rid( 'othold' ) . '"' ), has( $html, 'name="wpcpm_rows[]" value="students:' . rid( 'othnew' ) . '"' ), has( $html, 'aria-label="Delete the Students row ' . rid( 'othold' ) . ' of Bo &lt;b&gt;Example&lt;/b&gt;"' ) ), array( true, true, true ) );
ck( 'a row the site points at: a disabled checkbox that points at its reason', array( has( $html, '<input type="checkbox" disabled aria-describedby="wpcpm-dup-why-' . rid( 'lkold' ) . '"' ), has( $html, '<td id="wpcpm-dup-why-' . rid( 'lkold' ) . '">The site points at it: a site account. Delete the other one instead.</td>' ), has( $html, 'aria-label="The Students Reports row ' . rid( 'lkold' ) . ' of Cy Example cannot be deleted"' ) ), array( true, true, true ) );
ck( 'and the On the site column says what', has( $html, '<td>a site account</td>' ), true );
ck( 'every row links to its record in Airtable', has( $html, 'href="https://airtable.com/appTEST/tblREPORTS/' . rid( 'repold' ) . '"' ), true );
ck( 'the tiles: students, ready, needing a decision, and rows per table', array( has( $html, '<li>3 duplicated students</li>' ), has( $html, '<li>1 ready: every older row is a clean delete candidate</li>' ), has( $html, '<li>2 need a decision</li>' ), has( $html, '<li>Feedback: 1 proposed for deletion, 0 held</li>' ) ), array( true, true, true, true ) );
ck( 'a name is printed as text, never as markup', array( has( $html, 'Bo &lt;b&gt;Example&lt;/b&gt;' ), has( $html, '<b>Example</b>' ) ), array( true, false ) );
ck( 'Review selection posts the ticks back to this screen under the review nonce', array( has( $html, '<form method="post" action="' . $url . '" class="wpcpm-duplicates__form" data-wpcpm-duplicates>' ), has( $html, 'value="n-wpcpm_duplicates_review"' ), has( $html, '<input type="hidden" name="wpcpm_review" value="1" />' ) ), array( true, true, true ) );
ck( 'Select all ready and Clear ship hidden, for the script to show', array( has( $html, 'data-wpcpm-select-ready hidden' ), has( $html, 'data-wpcpm-clear hidden' ) ), array( true, true ) );
ck( 'and they stay hidden without the script, over core\'s display: inline-block for every .button', 1 === preg_match( '/\.wpcpm-duplicates__bar \.button\[hidden\] \{\s*display: none;\s*\}/', (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/css/duplicate-finder.css' ) ), true );

$dup_js = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/js/duplicate-finder.js' );
ck( 'the script disables the red Delete button on submit, and leaves a running scan\'s list alone without Select all ready', array( has( $dup_js, "querySelectorAll( '.wpcpm-duplicates__delete' )" ), 1 === preg_match( '/if \( ! ready \) \{\s*return;\s*\}/', $dup_js ) ), array( true, true ) );

ck( 'the log starts empty', has( $html, 'Nothing has been deleted yet.' ), true );

$GLOBALS['switch'] = false;
$html              = page();
ck( 'deleting switched off: no checkbox at all, the list says why, and Review selection is disabled', array( has( $html, 'name="wpcpm_students[]"' ), has( $html, 'name="wpcpm_rows[]"' ), has( $html, 'Deleting is switched off, so this list is read-only.' ), has( $html, ' disabled>Review selection</button>' ) ), array( false, false, true, true ) );
ck( 'and says where it is turned on: in the Settings section of this screen, linked, rather than on another screen', array( has( $html, 'An Administrator turns it on in the <a href="#settings">Settings</a> section above the list.' ), has( $html, 'page=wpcpm-settings' ) ), array( true, false ) );

/**
 * Where a piece of markup first occurs on the screen.
 *
 * @param string $html   Markup.
 * @param string $needle Text.
 * @return int|null Null when it does not occur.
 */
function at( $html, $needle ) {
	$found = strpos( $html, $needle );

	return false === $found ? null : $found;
}

$settings_at = at( $html, '<h2 id="settings">Settings</h2>' );
ck( 'the screen opens on its Settings section: after its heading and its notices, before the scan and the list', array( null !== $settings_at && at( $html, '<h1>Student Duplicate Finder</h1>' ) < $settings_at, null !== $settings_at && $settings_at < at( $html, '<h2>Scan</h2>' ), substr_count( $html, 'id="settings"' ) ), array( true, true, 1 ) );

preg_match( '#<h2 id="settings">Settings</h2>.*?<form\b([^>]*)>(.*?)</form>#s', $html, $section );
preg_match_all( '#\bname="([a-z_]+)(?:\[\])?"#', isset( $section[2] ) ? $section[2] : '', $posted );
ck( 'its one form posts the finder\'s own scope to the settings handler, under the settings nonce, holding its one switch, off as stored, and one Save',
    isset( $section[2] ) ? array( has( $section[2], '<input type="hidden" name="wpcpm_tab" value="tool:duplicate-finder" />' ), has( $section[2], 'name="wpcpm_save_settings"' ), array_values( array_diff( $posted[1], array( 'wpcpm_save_settings', '_wp_http_referer', 'wpcpm_tab', 'submit' ) ) ), has( $section[2], '<input type="checkbox" name="duplicate_delete_enabled" value="1"> Let administrators delete the duplicated rows they select and confirm' ), substr_count( $section[2], 'Save settings' ) ) : null,
    array( true, true, array( 'duplicate_delete_enabled' ), true, 1 ) );

$GLOBALS['switch'] = true;
ck( 'and with deleting on, its box is ticked', has( page(), '<input type="checkbox" name="duplicate_delete_enabled" value="1" checked=\'checked\'> Let administrators delete' ), true );

WPCPM_Duplicates_Scan::start();
$html = page();
WPCPM_Duplicates_Scan::cancel();
ck( 'while a scan runs: its progress bar, the list still there, and Review selection waiting', array( has( $html, 'data-wpcpm-progress data-action="wpcpm_duplicates_progress" data-nonce="n-wpcpm_duplicates_progress"' ), has( $html, $ada_box ), has( $html, ' disabled>Review selection</button>' ) ), array( true, true, true ) );

// The list holds two forms beside the Settings section's: Scan now, or Cancel scan while a scan runs,
// and the list itself. Each carries its nonce under the name its handler reads, in a field with an id
// of its own, where core's field takes its id from its name and gave two elements of the screen one.
$running_list = $html;
$idle_list    = page();

ck( 'the list\'s forms each carry their nonce under the name their handler reads, each field with an id of its own, and no element of the screen, a scan running or not, shares an id',
    array( nonce_fields( $idle_list ), nonce_fields( $running_list ), ids_twice( $idle_list ), ids_twice( $running_list ) ),
    array(
        array( array( 'wpcpm-duplicates-scan-nonce', 'n-wpcpm_duplicates_scan_now' ), array( 'wpcpm-duplicates-review-nonce', 'n-wpcpm_duplicates_review' ) ),
        array( array( 'wpcpm-duplicates-cancel-nonce', 'n-wpcpm_duplicates_cancel' ), array( 'wpcpm-duplicates-review-nonce', 'n-wpcpm_duplicates_review' ) ),
        array(),
        array(),
    ) );

/* ---- the confirmation --------------------------------------------------------------- */

echo "\n=== The confirmation, and Back to the list ===\n";

$chosen = array( 'wpcpm_review' => '1', 'wpcpm_students' => array( $ada ), 'wpcpm_rows' => array( 'students:' . rid( 'othold' ), 'students:' . rid( 'stunew' ) ) );
$token  = 'wpcpm_duplicates_delete_' . WPCPM_Duplicate_Finder::rows_hash( WPCPM_Duplicate_Rules::expand( WPCPM_Duplicates_Scan::report(), array( $ada ), array( 'students:' . rid( 'othold' ), 'students:' . rid( 'stunew' ) ) )['rows'] );
$html   = page( array(), $chosen );

ck( 'it is read under the review nonce', $GLOBALS['nonces'], array( 'wpcpm_duplicates_review' ) );
ck( 'it says what a press of Delete removes', has( $html, '4 rows will be deleted from Airtable: Students 2, Students Reports 1, Feedback 1. A sealed copy of each row is kept on this site for 30 days.' ), true );
ck( 'and what was left out, and why', has( $html, 'Ada Example: Students ' . rid( 'stunew' ) . ': This row cannot be deleted from the finder.' ), true );
ck( 'the red button posts to admin-post under a nonce tied to this selection', array( has( $html, 'value="n-' . $token . '"' ), has( $html, 'name="action" value="wpcpm_duplicates_delete"' ), has( $html, '<button type="submit" class="button button-primary wpcpm-duplicates__delete">Delete 4 rows from Airtable</button>' ) ), array( true, true, true ) );
ck( 'Back to the list carries the same ticks', array( has( $html, '<input type="hidden" name="wpcpm_back" value="1" />' ), substr_count( $html, '<input type="hidden" name="wpcpm_students[]" value="' . $ada . '" />' ) ), array( true, 2 ) );
ck( 'and its two forms, Delete and Back to the list, each carry their nonce in a field with an id of its own, no element of the screen sharing an id',
    array( nonce_fields( $html ), ids_twice( $html ) ),
    array( array( array( 'wpcpm-duplicates-delete-nonce', 'n-' . $token ), array( 'wpcpm-duplicates-back-nonce', 'n-wpcpm_duplicates_review' ) ), array() ) );

// Bo's newest Students row is under review, so each of his two can be ticked; ticking both would
// leave him none, which the press refuses, so the confirmation must not offer it (DUPLICATES-7).
$html = page( array(), array( 'wpcpm_review' => '1', 'wpcpm_rows' => array( 'students:' . rid( 'othold' ), 'students:' . rid( 'othnew' ) ) ) );
ck(
	'every row a table holds for a student: the confirmation offers no delete, and lists each as the last row',
	array(
		has( $html, 'Nothing in this selection can be deleted.' ),
		has( $html, 'wpcpm-duplicates__delete' ),
		has( $html, '<li>Bo &lt;b&gt;Example&lt;/b&gt;: Students ' . rid( 'othold' ) . ': It is the last row this address has in the table.</li>' ),
		has( $html, '<li>Bo &lt;b&gt;Example&lt;/b&gt;: Students ' . rid( 'othnew' ) . ': It is the last row this address has in the table.</li>' ),
	),
	array( true, false, true, true )
);

$GLOBALS['switch'] = false;
$html              = page( array(), $chosen );
$GLOBALS['switch'] = true;
ck( 'deleting switched off: the button is there, disabled, with the reason and where deleting is turned on', array( has( $html, 'wpcpm-duplicates__delete" disabled>' ), has( $html, 'Deleting is switched off: an Administrator turns it on in the Settings section above the list.' ), has( $html, 'id="settings"' ) ), array( true, true, false ) );

WPCPM_Duplicates_Scan::start();
$html = page( array(), $chosen );
WPCPM_Duplicates_Scan::cancel();
ck( 'a scan running during the confirmation: the button is there, disabled, with the reason', array( has( $html, 'wpcpm-duplicates__delete" disabled>' ), has( $html, 'A scan is running and is about to write a new list.' ) ), array( true, true ) );

$html = page( array(), array( 'wpcpm_back' => '1', 'wpcpm_students' => array( $ada ), 'wpcpm_rows' => array( 'students:' . rid( 'othold' ) ) ) );
ck( 'Back to the list: read under the review nonce, with the same boxes ticked and no others', array( $GLOBALS['nonces'], has( $html, 'data-ready checked />' ), has( $html, 'value="students:' . rid( 'othold' ) . '" data-rows="students" checked' ), has( $html, 'value="students:' . rid( 'othnew' ) . '" data-rows="students" checked' ) ), array( array( 'wpcpm_duplicates_review' ), true, true, false ) );

/* ---- delete ------------------------------------------------------------------------------ */

echo "\n=== Delete: the nonce is tied to exactly the rows listed ===\n";

$pick = static function ( $table, $tag ) {
	return array( 'table' => $table, 'id' => rid( $tag ) );
};
$two  = WPCPM_Duplicate_Finder::rows_hash( array( $pick( 'students', 'othold' ), $pick( 'reports', 'lknew' ) ) );
ck( 'the same rows in any order are the same token', WPCPM_Duplicate_Finder::rows_hash( array( $pick( 'reports', 'lknew' ), $pick( 'students', 'othold' ) ) ), $two );
ck( 'one row more is another', WPCPM_Duplicate_Finder::rows_hash( array( $pick( 'students', 'othold' ), $pick( 'reports', 'lknew' ), $pick( 'students', 'othnew' ) ) ) === $two, false );
ck( 'a student\'s key stands for the rows the report gives it: her three older rows', WPCPM_Duplicate_Finder::rows_hash( WPCPM_Duplicate_Rules::expand( WPCPM_Duplicates_Scan::report(), array( $ada ), array() )['rows'] ), WPCPM_Duplicate_Finder::rows_hash( array( $pick( 'feedback', 'fbold' ), $pick( 'reports', 'repold' ), $pick( 'students', 'stuold' ) ) ) );

// A user of their own, because a flash is read once per user and request.
$GLOBALS['uid']    = 21;
$GLOBALS['switch'] = false;
$_POST             = array(
	'wpcpm_students' => array( $ada, 'not-a-key', array( 'nested' ) ),
	'wpcpm_rows'     => array( 'students:' . rid( 'othold' ), 'wp_users:' . rid( 'othnew' ), 'students:recSHORT', 'students:' . rid( 'othold' ) ),
);
$out               = door( array( $finder, 'handle_delete' ) );
$_POST             = array();
ck( 'Delete checks the nonce of exactly the rows its student keys and pairs stand for, and of nothing else', $GLOBALS['nonces'], array( 'wpcpm_duplicates_delete_' . WPCPM_Duplicate_Finder::rows_hash( WPCPM_Duplicate_Rules::expand( WPCPM_Duplicates_Scan::report(), array( $ada ), array( 'students:' . rid( 'othold' ) ) )['rows'] ) ) );
ck( 'then hands them to the delete and comes back to the screen', $out, 'redirect ' . $url );
ck( 'where the notice says what the delete answered, and where deleting is turned on', has( page(), 'Nothing was deleted: deleting is switched off, and an Administrator turns it on in the Settings section above the list.' ), true );

// A scan that finishes between the two presses can change what a student's key stands for; the
// token then no longer matches, so the confirmation's token cannot delete the new set.
$GLOBALS['uid'] = 23;
$saved          = get_option( WPCPM_Duplicates_Scan::OPT_REPORT );
WPCPM_Duplicates_Scan::drop_deleted( array( array( 'key' => $ada, 'table' => 'feedback', 'id' => rid( 'fbold' ) ) ) );
$_POST = array( 'wpcpm_students' => array( $ada ), 'wpcpm_rows' => array( 'students:' . rid( 'othold' ), 'students:' . rid( 'stunew' ) ) );
door( array( $finder, 'handle_delete' ) );
$_POST = array();
update_option( WPCPM_Duplicates_Scan::OPT_REPORT, $saved );
ck( 'a report rewritten between the confirmation and the delete gives another token, so the confirmation\'s no longer opens the delete', array( count( $GLOBALS['nonces'] ), $GLOBALS['nonces'][0] === $token ), array( 1, false ) );

$GLOBALS['uid'] = 22;
WPCPM_Flash::set(
	WPCPM_Duplicate_Finder::FLASH,
	array(
		'status'  => 'stopped',
		'deleted' => array( 'students' => 0, 'reports' => 0, 'feedback' => 1 ),
		'refused' => array( array( 'key' => $ada, 'table' => 'reports', 'id' => rid( 'repold' ), 'code' => 'site' ) ),
		'detail'  => 'Airtable asked us to wait 30 seconds before sending more requests.',
		'until'   => gmmktime( 12, 0, 0, 10, 11, 2026 ),
	)
);
$html = page();
ck( 'a stopped delete: what Airtable said, which is when to try again, what went, and until when its copy stays', has( $html, 'Airtable stopped the delete part of the way through: Airtable asked us to wait 30 seconds before sending more requests. Deleted 1 row: Students 0, Students Reports 0, Feedback 1. A sealed copy of each is kept until 11 October 2026. Rows it did not confirm are checked again by the daily run.' ), true );
ck( 'and each row it left out, with why', has( $html, '<li>Students Reports ' . rid( 'repold' ) . ': The site points at it now.</li>' ), true );

$GLOBALS['uid'] = 25;
WPCPM_Flash::set( WPCPM_Duplicate_Finder::FLASH, array( 'status' => 'delete-running' ) );
ck( 'a Delete pressed while another delete ran: nothing was deleted, and what to do (DUPLICATES-1)', has( page(), '<div class="notice notice-warning is-dismissible"><p>Nothing was deleted: another delete was running. Review the selection again once it has finished.</p>' ), true );

$GLOBALS['uid'] = 27;
WPCPM_Flash::set(
	WPCPM_Duplicate_Finder::FLASH,
	array(
		'status'  => 'deleted',
		'deleted' => array( 'students' => 0, 'reports' => 0, 'feedback' => 1 ),
		'refused' => array( array( 'key' => $ada, 'table' => 'reports', 'id' => rid( 'repold' ), 'code' => 'frozen' ) ),
		'detail'  => '',
		'until'   => gmmktime( 12, 0, 0, 10, 11, 2026 ),
	)
);
ck( 'a delete the freeze stopped between batches: what went, and each row not sent with its reason, letter for letter',
	has( page(), '<li>Students Reports ' . rid( 'repold' ) . ': Not deleted: the students&#039; and mentors&#039; record was frozen for the move before this row&#039;s turn.</li>' ), true );

$GLOBALS['uid'] = 26;
WPCPM_Flash::set( WPCPM_Duplicate_Finder::FLASH, array( 'status' => 'refs-failed' ) );
ck( 'a Delete whose read of the site\'s references failed: nothing was deleted, and why (DUPLICATES-3)', has( page(), '<div class="notice notice-error is-dismissible"><p>Nothing was deleted: the site could not read which of its records point at these rows, so they could not be checked again.</p>' ), true );
$GLOBALS['uid']    = 1;
$GLOBALS['switch'] = true;

/* ---- frozen, and once the site keeps the record --------------------------------------------- */

echo "\n=== While the record is frozen, and once the site keeps it ===\n";

$frozen_line = "The program's records are being moved to this site. You can read everything; saving comes back by Monday 28 December, 02:00\u{00A0}UTC.";
$retired     = "The Student Duplicate Finder is retired: the site works from its own records, so there is nothing to scan or delete here.";
$freeze      = array( 'since' => 1798416300, 'until' => 1798423200, 'by' => 3, 'moved' => 0 );

// A user of their own for each press, because a flash is read once per user and request.
$GLOBALS['uid']                              = 31;
$GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] = $freeze;
$_POST                                       = array( 'wpcpm_students' => array( $ada ) );
$out                                         = door( array( $finder, 'handle_delete' ) );
$_POST                                       = array();
$html                                        = page();
ck( 'a Delete pressed while the record is frozen comes back to the screen, whose notice is the freeze\'s line for a press that typed nothing, letter for letter',
	array( $out, has( $html, '<div class="notice notice-warning is-dismissible"><p>' . esc_html( $frozen_line ) . '</p></div>' ), substr_count( $html, 'saving comes back by' ) ),
	array( 'redirect ' . $url, true, 1 ) );
ck( 'and nothing was deleted: the student is still on the list', has( $html, '<input type="checkbox" name="wpcpm_students[]" value="' . $ada . '"' ), true );

$GLOBALS['uid'] = 32;
WPCPM_Flash::set( WPCPM_Duplicate_Finder::FLASH, array( 'status' => 'frozen' ) );
unset( $GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] );
ck( 'a frozen notice whose freeze was lifted before the page is drawn is not drawn, empty or otherwise', has( page(), 'is-dismissible' ), false );

$GLOBALS['uid']     = 33;
$GLOBALS['on_site'] = true;
$site_list          = page();
ck( 'in site mode the tool draws its heading and the retired sentence, letter for letter, and nothing else: no Settings section, no Scan now, no list, no log',
	$site_list,
	'<div class="wrap wpcpm-wrap wpcpm-duplicates"><h1>Student Duplicate Finder</h1><p>' . esc_html( $retired ) . '</p></div>' );
$GLOBALS['site_pictures']['duplicate-finder'] = $site_list;

$GLOBALS['uid']                              = 34;
$GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] = $freeze;
$_POST                                       = array( 'wpcpm_students' => array( $ada ) );
$out                                         = door( array( $finder, 'handle_delete' ) );
$_POST                                       = array();
unset( $GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] );
$html = page();
ck( 'a Delete pressed in site mode, frozen or not, deletes nothing and comes back to the Tools screen, and the finder\'s own page would still say the retired sentence once and nothing else',
	array( $out, $html, WPCPM_Duplicates_Scan::report()['counts']['addresses'] ),
	array( 'redirect ' . $tools, $site_list, 3 ) );

$GLOBALS['uid'] = 35;
$out            = door( array( $finder, 'handle_scan' ) );
$scan_flash     = WPCPM_Flash::peek( WPCPM_Duplicate_Finder::FLASH );
ck( 'Scan now pressed in site mode starts nothing, leaves the outcome retired and not an error, and comes back to the Tools screen',
	array( $out, $scan_flash, WPCPM_Duplicates_Scan::is_running(), page() ), array( 'redirect ' . $tools, array( 'status' => 'retired' ), false, $site_list ) );

ck( 'the Tools screen\'s line for the tool says it is retired, before it asks whether Airtable is connected',
	array( $finder->status_line(), ( static function () { $GLOBALS['connected'] = false; $line = $GLOBALS['finder']->status_line(); $GLOBALS['connected'] = true; return $line; } )() ),
	array( 'Retired.', 'Retired.' ) );
ck( 'and prints it as a plain line, not as the warning of a tool that cannot run: in site mode a tool needs no connection',
	array( $finder->is_ready(), ( static function () { $GLOBALS['connected'] = false; $ready = $GLOBALS['finder']->is_ready(); $GLOBALS['connected'] = true; return $ready; } )() ),
	array( true, true ) );

// The log of deletes and its copies stay readable under the retired sentence for their thirty days.
$GLOBALS['uid']        = 37;
$site_copies           = array(
	WPCPM_Duplicate_Vault::keep( 'students', record( 'sitelogone', '2026-01-07T10:00:00.000Z', array( 'Email' => 'one@example.test', 'Full Name' => 'One Example', 'Status' => 'Not moving forward' ) ), 7, time() ),
	WPCPM_Duplicate_Vault::keep( 'reports', record( 'sitelogtwo', '2026-01-08T10:00:00.000Z', array( 'Email' => 'two@example.test', 'Name' => 'Two Example', 'Status' => 'Not moving forward' ) ), 7, time() ),
);
WPCPM_Duplicate_Vault::confirm( $site_copies );
WPCPM_Airtable::$made = 0;
$site_logged          = page();
ck( 'with a log of two deletes the retired page draws the heading, the retired sentence, then both entries and their copy links, as the page draws them with the setting off',
	array(
		0 === strpos( $site_logged, '<div class="wrap wpcpm-wrap wpcpm-duplicates"><h1>Student Duplicate Finder</h1><p>' . esc_html( $retired ) . '</p><div class="wpcpm-card"><h2 id="wpcpm-dup-log-title">Deleted rows</h2>' ),
		has( $site_logged, '<td><code>' . rid( 'sitelogone' ) . '</code></td><td>2026-01-07</td><td>Not moving forward</td>' ),
		has( $site_logged, '<td><code>' . rid( 'sitelogtwo' ) . '</code></td><td>2026-01-08</td><td>Not moving forward</td>' ),
		has( $site_logged, 'href="' . $url . '&wpcpm_copy=' . $site_copies[0] . '&_wpnonce=n-wpcpm_duplicates_view_' . $site_copies[0] . '"' ),
		has( $site_logged, 'href="' . $url . '&wpcpm_copy=' . $site_copies[1] . '&_wpnonce=n-wpcpm_duplicates_view_' . $site_copies[1] . '"' ),
	),
	array( true, true, true, true, true ) );
ck( 'and no form: nothing posts a scan, a review or a delete, and no Settings section, scan panel or list',
	array( substr_count( $site_logged, '<form' ), has( $site_logged, 'wpcpm_duplicates_scan_now' ), has( $site_logged, 'wpcpm_review' ), has( $site_logged, 'wpcpm_duplicates_delete' ), has( $site_logged, 'id="settings"' ), has( $site_logged, '<h2>Scan</h2>' ), has( $site_logged, 'name="wpcpm_students[]"' ), WPCPM_Airtable::$made ),
	array( 0, false, false, false, false, false, false, 0 ) );
$GLOBALS['site_pictures']['duplicate-finder-log'] = $site_logged;

$site_review = page( array(), array( 'wpcpm_review' => '1', 'wpcpm_students' => array( $ada ) ) );
ck( 'a review posted from a page drawn before the switch draws the retired page, with no confirmation and no Delete button',
	array( $site_review, has( $site_review, 'Confirm the delete' ), has( $site_review, 'wpcpm-duplicates__delete' ) ),
	array( $site_logged, false, false ) );

$site_view = page( array( 'wpcpm_copy' => (string) $site_copies[0] ) );
ck( 'a copy opens in site mode as before, from the site\'s own sealed copy, Airtable asked nothing',
	array( $GLOBALS['nonces'], has( $site_view, '<th scope="row">Email</th><td>one@example.test</td>' ), WPCPM_Airtable::$made ),
	array( array( 'wpcpm_duplicates_view_' . $site_copies[0] ), true, 0 ) );

foreach ( $site_copies as $site_copy ) {
	wp_delete_post( $site_copy, true );
}

$GLOBALS['uid'] = 36;
WPCPM_Flash::set( WPCPM_Duplicate_Finder::FLASH, array( 'status' => 'retired' ) );
$GLOBALS['on_site'] = false;
ck( 'with the setting off the Tools screen\'s line is as before', 0 === strpos( $finder->status_line(), '3 duplicated students, read ' ), true );
$html               = page();
ck( 'a retired notice left from a press in site mode is not drawn once the setting is off again, and the tool is back whole',
	array( has( $html, 'is-dismissible' ), has( $html, $retired ), has( $html, '<h2>Scan</h2>' ), has( $html, 'id="settings"' ) ),
	array( false, false, true, true ) );
$GLOBALS['uid'] = 1;

/* ---- a form left open from before the switch ------------------------------------------------ */

echo "\n=== A form left open from before the switch comes back to the Tools screen ===\n";

$retired_notice = '<div class="notice notice-warning is-dismissible"><p>' . esc_html( $retired ) . '</p></div>';
$cancel_notice  = '<div class="notice notice-info is-dismissible"><p>Scan canceled. The last list stays.</p></div>';
$running_state  = array( 'phase' => 'students', 'started' => 1, 'touched' => 1 );
$presses        = array(
	'Scan now'                                     => array( 'handle_scan', null, $retired_notice ),
	'Scan now, a scan still going from before'     => array( 'handle_scan', $running_state, $retired_notice ),
	'Cancel'                                       => array( 'handle_cancel', $running_state, $cancel_notice ),
	'Delete'                                       => array( 'handle_delete', null, $retired_notice ),
);
$press_uid      = 40;
$switch_was     = $GLOBALS['switch'];

// Deleting switched off, so a Delete with the setting off is refused before Airtable is asked.
$GLOBALS['switch'] = false;

foreach ( $presses as $pressed => $press ) {
	foreach ( array( 'on' => true, 'off' => false ) as $press_state => $press_on ) {
		$GLOBALS['uid']     = ++$press_uid;
		$GLOBALS['on_site'] = $press_on;
		delete_option( WPCPM_Duplicates_Scan::OPT_STATE );

		if ( null !== $press[1] ) {
			update_option( WPCPM_Duplicates_Scan::OPT_STATE, $press[1] );
		}

		$_POST = array( 'wpcpm_students' => array( $ada ) );
		$out   = door( array( $finder, $press[0] ) );
		$_POST = array();
		$left  = WPCPM_Flash::peek( WPCPM_Duplicate_Finder::FLASH );

		if ( $press_on ) {
			$said = array( tools_notices(), tools_notices() );
			ck( $pressed . ', the setting on: back to the Tools screen, which says what happened once and not a second time',
				array( $out, $said ),
				array( 'redirect ' . $tools, array( array( $press[2] ), array() ) ) );
		} else {
			ck( $pressed . ', the setting off: back to the finder\'s own screen, and the Tools screen neither says it nor uses it up',
				array( $out, tools_notices(), is_array( $left ), WPCPM_Flash::peek( WPCPM_Duplicate_Finder::FLASH ) === $left ),
				array( 'redirect ' . $url, array(), true, true ) );
		}
	}
}

// The tick answers with JSON and redirects nowhere, in either state; in site mode it ends a scan still going.
foreach ( array( 'on' => true, 'off' => false ) as $press_state => $press_on ) {
	$GLOBALS['uid']     = ++$press_uid;
	$GLOBALS['on_site'] = $press_on;
	delete_option( WPCPM_Duplicates_Scan::OPT_STATE );

	if ( $press_on ) {
		update_option( WPCPM_Duplicates_Scan::OPT_STATE, $running_state );
	}

	$out = door( array( $finder, 'handle_tick' ) );
	ck( 'the progress tick, the setting ' . $press_state . ': JSON and no redirect, no scan left going, and no message for the Tools screen',
		array( is_array( $out ) && true === $out['success'], WPCPM_Duplicates_Scan::is_running(), WPCPM_Flash::peek( WPCPM_Duplicate_Finder::FLASH ) ),
		array( true, false, '' ) );
}

// The finder's own address, which WordPress refuses while the menu holds no page there: `admin_page_access_denied` is
// its last word before the refusal, for a page opened and for a form posted to it alike.
$GLOBALS['on_site'] = true;
$GLOBALS['hooks']   = array();
$finder->boot();
$on_denied = isset( $GLOBALS['hooks']['admin_page_access_denied'] ) ? $GLOBALS['hooks']['admin_page_access_denied'] : array();
ck( 'boot listens on admin_page_access_denied, with the setting on', array( $finder->listed(), $on_denied ), array( false, array( array( $finder, 'handle_denied_page' ) ) ) );
// WordPress 7.2 says a page its menu does not hold does not exist, on a hook of its own, and never reaches the older one.
ck( 'and on WordPress 7.2\'s hook for a page that does not exist', $GLOBALS['hooks']['wp_admin_page_not_found'] ?? array(), array( array( $finder, 'handle_denied_page' ) ) );

$GLOBALS['on_site'] = false;
$GLOBALS['hooks']   = array();
$finder->boot();
ck( 'and with the setting off', array( $finder->listed(), isset( $GLOBALS['hooks']['admin_page_access_denied'] ) ? $GLOBALS['hooks']['admin_page_access_denied'] : array() ), array( true, array( array( $finder, 'handle_denied_page' ) ) ) );

/**
 * WordPress refusing an admin page: what the listeners on the action do with it, and what each leaves.
 *
 * WordPress names the page it was asked for in `$plugin_page` before it reads the menu (`wp-admin/admin.php`): the
 * address's own word as `plugin_basename()` leaves it, which takes the slashes round it off and keeps everything
 * else, capitals and signs too.
 *
 * @param bool        $on    Whether the site keeps the students' and mentors' record.
 * @param string|null $slug  The page asked for, or null for an address that names none.
 * @param array       $post  What the request posted.
 * @param bool        $caps  Whether the person can manage the program.
 * @param bool        $named Whether WordPress named the page: false stands for the action fired from somewhere else.
 * @return array How it ended, and the finder's waiting message.
 */
function denied( $on, $slug, array $post = array(), $caps = true, $named = true ) {
	global $press_uid, $on_denied;

	$GLOBALS['uid']         = ++$press_uid;
	$GLOBALS['on_site']     = $on;
	$GLOBALS['caps']        = $caps;
	$GLOBALS['plugin_page'] = null === $slug || ! $named ? null : trim( str_replace( '\\', '/', $slug ), '/' );
	$_GET                   = null === $slug ? array() : array( 'page' => $slug );
	$_POST                  = $post;

	$out = door(
		static function () use ( $on_denied ) {
			foreach ( $on_denied as $listener ) {
				call_user_func( $listener );
			}
		}
	);

	$_GET                   = array();
	$_POST                  = array();
	$GLOBALS['caps']        = true;
	$GLOBALS['plugin_page'] = null;

	return array( $out, WPCPM_Flash::peek( WPCPM_Duplicate_Finder::FLASH ) );
}

$finder_page  = 'wpcpm-tool-duplicate-finder';
$denied_posts = array(
	'opened (GET)'                            => array(),
	'posted to by Review selection (POST)'    => array( 'wpcpm_review' => '1', 'wpcpm_students' => array( $ada ) ),
	'posted to by the settings Save (POST)'   => array( WPCPM_Settings_Screen::SETTINGS_NONCE => 'x', 'wpcpm_tab' => 'tool:duplicate-finder', 'duplicate_delete_enabled' => '1' ),
);

foreach ( $denied_posts as $asked_how => $denied_post ) {
	$before = $GLOBALS['opts'];
	$ended  = denied( true, $finder_page, $denied_post );
	$kept   = $GLOBALS['opts'] === $before;
	ck( 'the finder\'s address ' . $asked_how . ', the setting on: a manager is sent to the Tools screen, which says the retired sentence once and not a second time, and nothing is saved',
		array( $ended[0], $kept, tools_notices(), tools_notices() ),
		array( 'redirect ' . $tools, true, array( $retired_notice ), array() ) );
}

ck( 'a person who cannot manage the program is not redirected from the finder\'s address, and no message is left', array( denied( true, $finder_page, array(), false ), denied( true, $finder_page, $denied_posts['posted to by Review selection (POST)'], false ) ), array( array( 'returned', '' ), array( 'returned', '' ) ) );
ck( 'another page refused, or an address that names none, is not redirected, and no message is left', array( denied( true, 'wpcpm-tool-nope' ), denied( true, null ) ), array( array( 'returned', '' ), array( 'returned', '' ) ) );

// The page is the one WordPress named, letter for letter. A name that only reads as the finder's once its capitals and
// signs are taken out is another page, and keeps WordPress's own refusal.
$denied_aliases = array();
foreach ( array( 'WPCPM-tool-duplicate-finder', 'wpcpm-tool-duplicate-finder!', ' wpcpm-tool-duplicate-finder', 'wpcpm-tool-duplicate-finder ', 'wpcpm tool duplicate finder', 'wpcpm-tool-duplicate-finder%', 'wpcpm-tool-duplicate-finder/x', 'x/wpcpm-tool-duplicate-finder' ) as $denied_alias ) {
	$denied_aliases[ $denied_alias ] = denied( true, $denied_alias, $denied_posts['posted to by Review selection (POST)'] );
}
ck( 'a page whose name differs from the finder\'s by a capital, a space, a sign or a folder is not redirected, and no message is left',
	array_unique( $denied_aliases, SORT_REGULAR ),
	array( 'WPCPM-tool-duplicate-finder' => array( 'returned', '' ) ) );

// A slash round the name is not part of it to WordPress, which would open the finder's page for such an address while
// the finder is listed. It is the finder's page here too.
$denied_slashed = array();
foreach ( array( 'wpcpm-tool-duplicate-finder/', '/wpcpm-tool-duplicate-finder', '\\wpcpm-tool-duplicate-finder\\' ) as $slashed ) {
	$denied_slashed[ $slashed ] = denied( true, $slashed );
	$denied_slashed[ $slashed ] = array( $denied_slashed[ $slashed ][0], tools_notices() );
}
ck( 'the finder\'s name with a slash round it is the finder\'s page to WordPress, and is sent to the Tools screen like it',
	array_unique( $denied_slashed, SORT_REGULAR ),
	array( 'wpcpm-tool-duplicate-finder/' => array( 'redirect ' . $tools, array( $retired_notice ) ) ) );
ck( 'the finder\'s name in the address alone, with no page named by WordPress, is not redirected', denied( true, $finder_page, array(), true, false ), array( 'returned', '' ) );
ck( 'with the setting off the finder\'s address is not redirected, opened or posted to, and no message is left', array( denied( false, $finder_page ), denied( false, $finder_page, $denied_posts['posted to by Review selection (POST)'] ) ), array( array( 'returned', '' ), array( 'returned', '' ) ) );

// A delete the switch overtook says on the Tools screen what it says on the finder's own.
$GLOBALS['uid']     = ++$press_uid;
$GLOBALS['on_site'] = true;
WPCPM_Flash::set( WPCPM_Duplicate_Finder::FLASH, array( 'status' => 'deleted', 'deleted' => array( 'students' => 1 ), 'until' => 1798423200 ) );
ck( 'a delete that went through before the switch says what it deleted, in its own words',
	tools_notices(),
	array( '<div class="notice notice-success is-dismissible"><p>Deleted 1 row: Students 1, Students Reports 0, Feedback 0. A sealed copy of each is kept until 28 December 2026.</p></div>' ) );

delete_option( WPCPM_Duplicates_Scan::OPT_STATE );
$GLOBALS['switch']  = $switch_was;
$GLOBALS['on_site'] = false;
$GLOBALS['uid']     = 1;

/* ---- the log and View copy ------------------------------------------------------------------ */

echo "\n=== The log and View copy ===\n";

$kept = WPCPM_Duplicate_Vault::keep( 'students', record( 'gone', '2026-01-05T10:00:00.000Z', array( 'Email' => 'gone@example.test', 'Full Name' => 'Gone Example', 'Status' => 'Not moving forward' ) ), 7, time() );
WPCPM_Duplicate_Vault::confirm( array( $kept ) );
WPCPM_Duplicate_Vault::keep( 'feedback', record( 'wait', '2026-01-06T10:00:00.000Z', array( 'Email' => 'wait@example.test', 'Name' => 'Wait Example' ) ), 7, time() );

$html = page();
$log  = substr( $html, (int) strpos( $html, '<h2 id="wpcpm-dup-log-title">Deleted rows</h2>' ) );
ck( 'the log: when, who, the table, the record, the created date and the status', has( $log, '<td>Pat Manager</td><td>Students</td><td><code>' . rid( 'gone' ) . '</code></td><td>2026-01-05</td><td>Not moving forward</td>' ), true );
ck( 'View copy, behind a nonce keyed to the copy', has( $log, 'href="' . $url . '&wpcpm_copy=' . $kept . '&_wpnonce=n-wpcpm_duplicates_view_' . $kept . '"' ), true );
ck( 'a delete Airtable did not confirm says so', has( $log, 'Airtable did not confirm this delete; the daily run checks it again.' ), true );
ck( 'and the log holds no name and no address', array( has( $log, 'Gone Example' ), has( $log, 'gone@example.test' ), has( $log, 'wait@example.test' ) ), array( false, false, false ) );

$html = page( array( 'wpcpm_copy' => (string) $kept ) );
ck( 'View copy: under its own nonce, the row whole, for typing back by hand, and no Settings section, which is the list\'s', array( $GLOBALS['nonces'], has( $html, '<th scope="row">Email</th><td>gone@example.test</td>' ), has( $html, 'There is no automatic restore' ), has( $html, 'id="settings"' ) ), array( array( 'wpcpm_duplicates_view_' . $kept ), true, true, false ) );

WPCPM_Duplicate_Vault::purge( static function () { return null; }, time() + 31 * DAY_IN_SECONDS );
$html = page( array( 'wpcpm_copy' => (string) $kept ) );
ck( 'and once erased, it opens no more', array( has( $html, 'This copy has been erased: copies are kept for 30 days.' ), has( $html, 'gone@example.test' ) ), array( true, false ) );
ck( 'while the log keeps the entry', has( page(), 'Erased after 30 days.' ), true );
ck( 'and the delete Airtable never confirmed is erased too, its entry saying so (DUPLICATES-6)', has( page(), '<td><code>' . rid( 'wait' ) . '</code></td><td>2026-01-06</td><td></td><td>Erased after 30 days. Airtable never confirmed this delete, so the row may still be there.</td>' ), true );

/* ---- the tables' boxes ------------------------------------------------------------------------ */

echo "\n=== The tables scroll by keyboard (1.122.36) ===\n";

/*
 * Every table of the finder is 960px wide at least and scrolls sideways in a box of its own, so
 * the page never does. Until 1.122.36 the box took no focus: a box that scrolls but cannot be
 * focused is out of a keyboard's reach in Safari when it holds no link or button, and a screen
 * reader does not announce it. Each box is now a tab stop named by the words above its table, as
 * the Administrator Dashboard's tables were made in 1.122.35: a student's by their name and
 * address (two students may share a name, never an address), the log's and a copy's by their
 * headings. A student's box on the list is a group rather than a region: the list holds every
 * duplicated student, some sixty on the live site, and as many regions would bury the screen's
 * landmarks; the confirmation's boxes, a copy's and the log's are regions. Read off the markup
 * each screen draws, so a table drawn without the box, or a box whose name points at nothing or
 * at an id printed twice, fails here.
 */
$box_of = static function ( $role, $name ) {
	return array(
		'box'      => 'div.wpcpm-duplicates__scroll',
		'tabindex' => '0',
		'role'     => $role,
		'alone'    => true,
		'name'     => $name,
	);
};
$region = static function ( $name ) use ( $box_of ) {
	return $box_of( 'region', $name );
};
$group  = static function ( $name ) use ( $box_of ) {
	return $box_of( 'group', $name );
};
$bo     = WPCPM_Duplicate_Rules::key( 'bo@example.test' );
$cy     = WPCPM_Duplicate_Rules::key( 'cy@example.test' );
$twin   = WPCPM_Duplicate_Rules::key( 'ada.twin@example.test' );

// A second Ada Example at another address, with an older Students row that is a clean delete
// candidate: the list's names tell the two apart by the address, or two boxes share a name.
$GLOBALS['base']['tblSTUDENTS'][] = record( 'twinold', '2026-01-28T10:00:00.000Z', array( 'Email' => 'ada.twin@example.test', 'Full Name' => 'Ada Example', 'Status' => 'Not moving forward' ) );
$GLOBALS['base']['tblSTUDENTS'][] = record( 'twinnew', '2026-09-10T10:00:00.000Z', array( 'Email' => 'ada.twin@example.test', 'Full Name' => 'Ada Example', 'Status' => 'In Sensei' ) );
door( array( $finder, 'handle_scan' ) );
door( array( $finder, 'handle_tick' ) );
ck( 'with a second Ada Example at another address scanned, the list holds four students, both Adas Ready', array( WPCPM_Duplicates_Scan::report()['counts']['addresses'], WPCPM_Duplicates_Scan::report()['counts']['ready'], WPCPM_Duplicates_Scan::is_running() ), array( 4, 2, false ) );

$list_on           = page();
$GLOBALS['switch'] = false;
$list_off          = page();
$GLOBALS['switch'] = true;
$confirm           = page( array(), $chosen );
$shown             = WPCPM_Duplicate_Vault::keep( 'students', record( 'shown', '2026-01-07T10:00:00.000Z', array( 'Email' => 'shown@example.test', 'Full Name' => 'Shown Example' ) ), 7, time() );
WPCPM_Duplicate_Vault::confirm( array( $shown ) );
$copy = page( array( 'wpcpm_copy' => (string) $shown ) );

$students = array( $group( 'Ada Example ada.twin@example.test' ), $group( 'Ada Example ada@example.test' ), $group( 'Bo <b>Example</b> bo@example.test' ), $group( 'Cy Example cy@example.test' ) );
ck( 'the list: each student\'s table sits alone in a box that is a tab stop and a group named by their name and address, the two Adas by their own, and the log\'s in a region named by its heading; the one table outside a box is the Settings section\'s, which core stacks on a phone', scroll_boxes( $list_on, 'wpcpm-duplicates__scroll' ), array( 'boxes' => array_merge( $students, array( $region( 'Deleted rows' ) ) ), 'loose' => array( 'form-table' ) ) );
ck( 'and the same with deleting switched off, when a Ready student\'s name is a heading rather than the words of a checkbox', scroll_boxes( $list_off, 'wpcpm-duplicates__scroll' ), array( 'boxes' => array_merge( $students, array( $region( 'Deleted rows' ) ) ), 'loose' => array( 'form-table' ) ) );
ck( 'the confirmation: each student\'s rows in a box named by the heading above them, their name and address', scroll_boxes( $confirm, 'wpcpm-duplicates__scroll' ), array( 'boxes' => array( $region( 'Ada Example ada@example.test' ), $region( 'Bo <b>Example</b> bo@example.test' ) ), 'loose' => array() ) );
ck( 'View copy: the row in a box named by the screen\'s heading', scroll_boxes( $copy, 'wpcpm-duplicates__scroll' ), array( 'boxes' => array( $region( 'A deleted row' ) ), 'loose' => array() ) );

$names_of = static function ( $html ) {
	return array_column( scroll_boxes( $html, 'wpcpm-duplicates__scroll' )['boxes'], 'name' );
};
ck( 'no two boxes of a screen share a name, and no element of a screen shares an id', array( array_map( static function ( $html ) use ( $names_of ) { return count( $names_of( $html ) ) === count( array_unique( $names_of( $html ) ) ); }, array( $list_on, $list_off, $confirm, $copy ) ), array_map( 'ids_twice', array( $list_on, $list_off, $confirm, $copy ) ) ), array( array( true, true, true, true ), array( array(), array(), array(), array() ) ) );

ck( 'the names are the words already on the screen, each given an id of its own and drawn as before', array(
	has( $list_on, '<label class="wpcpm-duplicates__pick"><input type="checkbox" name="wpcpm_students[]" value="' . $ada . '" data-rows="students reports feedback" data-ready /> Delete the 3 older rows of <span id="wpcpm-dup-' . $ada . '-name">Ada Example</span></label> <span class="wpcpm-duplicates__email" id="wpcpm-dup-' . $ada . '-email">ada@example.test</span>' ),
	has( $list_on, '<h3 id="wpcpm-dup-' . $bo . '-name">Bo &lt;b&gt;Example&lt;/b&gt;</h3> <span class="wpcpm-duplicates__email" id="wpcpm-dup-' . $bo . '-email">bo@example.test</span>' ),
	has( $list_off, '<h3 id="wpcpm-dup-' . $ada . '-name">Ada Example</h3> <span class="wpcpm-duplicates__email" id="wpcpm-dup-' . $ada . '-email">ada@example.test</span>' ),
	has( $list_on, '<div class="wpcpm-duplicates__scroll" tabindex="0" role="group" aria-labelledby="wpcpm-dup-' . $cy . '-name wpcpm-dup-' . $cy . '-email"><table class="widefat striped"><thead>' ),
	has( $list_on, '<div class="wpcpm-duplicates__scroll" tabindex="0" role="group" aria-labelledby="wpcpm-dup-' . $twin . '-name wpcpm-dup-' . $twin . '-email"><table class="widefat striped"><thead>' ),
	has( $list_on, '<h2 id="wpcpm-dup-log-title">Deleted rows</h2><div class="wpcpm-duplicates__scroll" tabindex="0" role="region" aria-labelledby="wpcpm-dup-log-title"><table class="widefat striped"><thead>' ),
	has( $confirm, '<h3 id="wpcpm-dup-' . $ada . '-title">Ada Example <span class="wpcpm-duplicates__email">ada@example.test</span></h3><div class="wpcpm-duplicates__scroll" tabindex="0" role="region" aria-labelledby="wpcpm-dup-' . $ada . '-title"><table class="widefat striped"><thead>' ),
	has( $copy, '<h2 id="wpcpm-dup-copy-title">A deleted row</h2>' ),
	has( $copy, '<div class="wpcpm-duplicates__scroll" tabindex="0" role="region" aria-labelledby="wpcpm-dup-copy-title"><table class="widefat striped"><tbody>' ),
), array( true, true, true, true, true, true, true, true, true ) );
ck( 'a Ready student\'s checkbox still reads as before: the id is on a span inside its words, which keep their order', preg_match( '#<label class="wpcpm-duplicates__pick">(<input [^>]*value="' . $ada . '"[^>]*>.*?)</label>#s', $list_on, $pick ) ? trim( preg_replace( '/\s+/', ' ', strip_tags( $pick[1] ) ) ) : null, 'Delete the 3 older rows of Ada Example' );

// Read off the source too, for a table no screen above reaches: the finder's four tables each open
// right after their box, which one helper prints, and no box is printed any other way, so a fifth
// table drawn without the box, or a box drawn without its tab stop or its name, fails here.
$screen_source = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-duplicate-finder-screen.php' );
ck( 'in the source, the four tables each open right after their box, which scroll_open() alone prints, a tab stop named by the words above it, a group for a student on the list and a region elsewhere', array(
	substr_count( $screen_source, '<table' ),
	preg_match_all( '/self::scroll_open\( [^;]+ \);\s*echo \'<table class="widefat striped">/', $screen_source ),
	substr_count( $screen_source, 'self::scroll_open(' ),
	substr_count( $screen_source, 'class="wpcpm-duplicates__scroll"' ),
	has( $screen_source, 'printf( \'<div class="wpcpm-duplicates__scroll" tabindex="0" role="%1$s" aria-labelledby="%2$s">\', esc_attr( \'group\' === $role ? \'group\' : \'region\' ), esc_attr( implode( \' \', $labels ) ) );' ),
	preg_match_all( '/self::scroll_open\( array\( \$name_id, \$email_id \), \'group\' \);/', $screen_source ),
	preg_match_all( '/self::scroll_open\( array\( [^)]+ \) \);/', $screen_source ),
), array( 4, 4, 4, 1, true, 1, 3 ) );

// The box scrolls as it did, and its focus ring is wp-admin's own: the three declarations
// WordPress's own admin stylesheet gives a focused link's ring, `a:focus` in
// wp-admin/css/common.css (WordPress 7.1), its 2px rounding, the admin color scheme's ring at the
// scheme's focus width, and the outline Windows High Contrast mode draws instead. A box-shadow,
// outside the box, so the box's own overflow never clips it.
$dup_css = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/css/duplicate-finder.css' );
ck( 'the box scrolls sideways, positioned, as before', scroll_css_decls( $dup_css, '.wpcpm-duplicates__scroll' ), array( 'overflow-x' => 'auto', 'position' => 'relative' ) );
ck( 'and draws wp-admin\'s focus ring when the keyboard reaches it, outside the box', scroll_css_decls( $dup_css, '.wpcpm-duplicates__scroll:focus-visible' ), array( 'border-radius' => '2px', 'box-shadow' => '0 0 0 var( --wp-admin-border-width-focus, 1.5px ) var( --wp-admin-theme-color, #3858e9 )', 'outline' => '2px solid transparent' ) );


/* ---- the log's pending row and a copy, once the site keeps the record ---------------------- */

echo "\n=== The log's pending row and a copy, once the site keeps the record ===\n";

// The log as the screen draws it, from entries of fixed times, so the drawing is the same on every run: one delete
// Airtable confirmed, with its copy, and one it did not.
$dl_entries = array(
	array( 'when' => 1790000000, 'by' => 7, 'table' => 'students', 'record' => rid( 'logkept' ), 'created' => '2026-01-05', 'status' => 'Not moving forward', 'state' => WPCPM_Duplicate_Vault::STATE_DELETED, 'expires' => 1792592000, 'copy' => 4401 ),
	array( 'when' => 1790000060, 'by' => 7, 'table' => 'feedback', 'record' => rid( 'logwait' ), 'created' => '2026-01-06', 'status' => '', 'state' => WPCPM_Duplicate_Vault::STATE_PENDING, 'expires' => 1792592060, 'copy' => 4402 ),
);
$dl_record  = array(
	'id'          => rid( 'logkept' ),
	'createdTime' => '2026-01-05T10:00:00.000Z',
	'fields'      => array( 'Email' => 'kept@example.test', 'Full Name' => 'Źdźbło Łąkowe', 'Status' => 'Not moving forward' ),
);
$dl_log     = new ReflectionMethod( 'WPCPM_Duplicate_Finder_Screen', 'render_log' );
// Needed on PHP 7.4, which this plugin still supports; a no-op since 8.1.
if ( PHP_VERSION_ID < 80100 ) {
	$dl_log->setAccessible( true );
}
$dl_draw    = static function ( $on ) use ( $dl_log, $dl_entries, $dl_record, $url ) {
	$GLOBALS['on_site'] = $on;
	ob_start();
	$dl_log->invoke( null, $dl_entries, $url );
	$log = ob_get_clean();
	ob_start();
	WPCPM_Duplicate_Finder_Screen::render_copy( 4401, $dl_record, $url );
	$copy               = ob_get_clean();
	$GLOBALS['on_site'] = false;

	return array( $log, $copy );
};

list( $dl_off_log, $dl_off_copy ) = $dl_draw( false );
ck( 'off: the log with one pending and one deleted entry, and a copy, are today\'s drawings, byte for byte',
	array( md5( $dl_off_log ), md5( $dl_off_copy ), has( $dl_off_log, 'Airtable did not confirm this delete; the daily run checks it again.' ), has( $dl_off_copy, 'the Airtable automation' ) ),
	array( '160300455123f9bb64232f370ebb4c29', '44c2c061e5cb3c633badbb43a540187f', true, true ) );

list( $dl_site_log, $dl_site_copy ) = $dl_draw( true );
$GLOBALS['site_pictures']['duplicate-finder-pending'] = $dl_site_log;
$GLOBALS['site_pictures']['duplicate-finder-copy']    = $dl_site_copy;
ck( 'site mode: the pending row\'s cell says the row may still be in the old base and the copy is erased after its 30 days, letter for letter, names no Airtable, and the deleted row is drawn as before',
	array(
		has( $dl_site_log, '<td><code>' . rid( 'logwait' ) . '</code></td><td>2026-01-06</td><td></td><td>This delete was not confirmed, so the row may still be in the old base. The copy is erased after its 30 days.</td>' ),
		has( $dl_site_log, 'the daily run checks it again' ),
		has( $dl_site_log . $dl_site_copy, 'Airtable' ),
		str_replace( 'This delete was not confirmed, so the row may still be in the old base. The copy is erased after its 30 days.', 'Airtable did not confirm this delete; the daily run checks it again.', $dl_site_log ) === $dl_off_log,
	),
	array( true, false, false, true ) );

// A copy erased at its 30 days whose delete was never confirmed.
$dl_draw_erased = static function ( $on ) use ( $dl_log, $url ) {
	$GLOBALS['on_site'] = $on;
	ob_start();
	$dl_log->invoke( null, array( array( 'when' => 1790000000, 'by' => 7, 'table' => 'students', 'record' => rid( 'loggone' ), 'created' => '2026-01-05', 'status' => '', 'state' => 'erased', 'unconfirmed' => true, 'expires' => 1792592000, 'copy' => 4403 ) ), $url );
	$GLOBALS['on_site'] = false;

	return ob_get_clean();
};
ck( 'a copy erased with its delete never confirmed: off, Airtable never confirmed it; in site mode the row may still be in the old base, and no Airtable is named',
	array(
		has( $dl_draw_erased( false ), '<td>Erased after 30 days. Airtable never confirmed this delete, so the row may still be there.</td>' ),
		has( $dl_draw_erased( true ), '<td>Erased after 30 days. This delete was not confirmed, so the row may still be in the old base.</td>' ),
		has( $dl_draw_erased( true ), 'Airtable' ),
	),
	array( true, true, false ) );
ck( 'site mode: a copy says it is for reading only, letter for letter, and names no Airtable automation; the row is drawn as before',
	array(
		has( $dl_site_copy, '<p>Record ' . rid( 'logkept' ) . ', created 2026-01-05, as it was when it was deleted. The site keeps the students&#039; and mentors&#039; record now, so this copy is for reading only.</p>' ),
		has( $dl_site_copy, 'the Airtable automation' ),
		has( $dl_site_copy, '<th scope="row">Full Name</th><td>Źdźbło Łąkowe</td>' ),
	),
	array( true, false, true ) );
ck( 'both site-mode drawings, pinned', array( md5( $dl_site_log ), md5( $dl_site_copy ) ), array( '67e8f89287b9a660cf24e08615e51fab', '842303219d3ef1c0d6021e0d07ce2f09' ) );
ck( 'and with the setting off again both are today\'s', $dl_draw( false ), array( $dl_off_log, $dl_off_copy ) );

echo "\n=== Out of the menu once the site keeps the record, the daily erase still running ===\n";

// The Tools registry lists a tool in the menu, on the Tools screen and on the Overview only while the tool says it is
// listed (bin/test-admin-menu.php holds the three), and boots every tool it holds, listed or not. So the finder, out of
// sight, is still booted, and its boot still puts the daily erase of the sealed copies on its hook and on the clock:
// a copy past its thirty days is erased by the hook as it is with the tool in the menu.
$listed_by_state = array();
$erase_by_state  = array();

foreach ( array( 'off' => false, 'on' => true ) as $listed_state => $listed_on ) {
	$GLOBALS['on_site'] = $listed_on;
	$GLOBALS['hooks']   = array();
	$GLOBALS['cron']    = array();

	$listed_by_state[ $listed_state ] = method_exists( $finder, 'listed' ) ? $finder->listed() : 'no such method';

	$finder->boot();

	foreach ( $GLOBALS['hooks']['init'] as $on_init ) {
		if ( array( 'WPCPM_Duplicate_Vault', 'schedule' ) === $on_init ) {
			call_user_func( $on_init );
		}
	}

	// A copy of a confirmed delete, thirty days old and a minute.
	$old_copy = WPCPM_Duplicate_Vault::keep( 'students', record( 'old' . $listed_state, '2026-01-05T10:00:00.000Z', array( 'Email' => 'old@example.test', 'Full Name' => 'Old Example' ) ), 7, time() );
	WPCPM_Duplicate_Vault::confirm( array( $old_copy ) );
	update_post_meta( $old_copy, WPCPM_Duplicate_Vault::META_EXPIRES, time() - MINUTE_IN_SECONDS );
	$sealed_before = '' !== get_post( $old_copy )->post_content;

	foreach ( isset( $GLOBALS['hooks'][ WPCPM_Duplicate_Vault::CRON_PURGE ] ) ? $GLOBALS['hooks'][ WPCPM_Duplicate_Vault::CRON_PURGE ] : array() as $on_purge ) {
		call_user_func( $on_purge );
	}

	$erase_by_state[ $listed_state ] = array(
		isset( $GLOBALS['hooks'][ WPCPM_Duplicate_Vault::CRON_PURGE ] ) ? $GLOBALS['hooks'][ WPCPM_Duplicate_Vault::CRON_PURGE ] : array(),
		false !== wp_next_scheduled( WPCPM_Duplicate_Vault::CRON_PURGE ),
		$sealed_before,
		get_post( $old_copy ) instanceof WP_Post ? get_post( $old_copy )->post_content : 'the post is gone',
		get_post_meta( $old_copy, WPCPM_Duplicate_Vault::META_STATE ),
	);

	wp_delete_post( $old_copy, true );
}

$GLOBALS['on_site'] = false;
$erased_whole       = array( array( array( 'WPCPM_Duplicate_Vault', 'purge' ) ), true, true, '', 'erased' );

ck( 'the finder is listed until the site keeps the students\' and mentors\' record, and not then',
	$listed_by_state,
	array( 'off' => true, 'on' => false ) );
ck( 'listed or not, its boot hooks the daily erase and puts it on the clock, and the hook erases the sealed cells of a copy past its thirty days and keeps its log entry',
	$erase_by_state,
	array( 'off' => $erased_whole, 'on' => $erased_whole ) );

echo "\n=== Uninstall ===\n";

update_option( WPCPM_Duplicate_Delete::OPT_LOCK, time() );
$finder->uninstall();
ck( 'uninstall leaves no delete lock behind, with the list and the copies', array( get_option( WPCPM_Duplicate_Delete::OPT_LOCK, 'none' ), get_option( WPCPM_Duplicates_Scan::OPT_REPORT, 'none' ), WPCPM_Duplicate_Vault::entries() ), array( 'none', 'none', array() ) );

foreach ( array( 'includes/tools/class-wpcpm-duplicate-finder.php', 'includes/tools/class-wpcpm-duplicate-finder-screen.php', 'assets/js/duplicate-finder.js', 'assets/css/duplicate-finder.css' ) as $file ) {
	ck( 'no dash but the plain hyphen in ' . $file, 1 === preg_match( '/\x{2013}|\x{2014}/u', (string) file_get_contents( WPCPM_PLUGIN_DIR . $file ) ), false );
}

// A question sent to a mentor is named in words, not by its type.
ck( 'a reference held by a question to a mentor reads in words, and twice as a count',
    array(
        WPCPM_Duplicate_Finder_Screen::refs( array( array( 'kind' => 'wpcpm_question', 'key' => '_wpcpm_student_record_id' ) ) ),
        WPCPM_Duplicate_Finder_Screen::refs( array( array( 'kind' => 'wpcpm_question', 'key' => 'a' ), array( 'kind' => 'wpcpm_question', 'key' => 'b' ) ) ),
    ),
    array( 'a question to a mentor', '2 × a question to a mentor' ) );

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );

exit( $fails ? 1 : 0 );
