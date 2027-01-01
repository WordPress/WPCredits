<?php
/**
 * WPCPM_People_Gates: who has a Student Report Card and who is a mentor, asked of the record in site mode.
 *
 * What each block pins, and why:
 *
 * - **The table.** `rule()` answers each of the 21 gates' row, gate by gate; a gate the table does not hold answers
 *   '' and decides nothing.
 * - **Off.** With the setting off, for every gate and every account, `card_gate()` and `mentor_gate()` answer what
 *   `WPCPM_Students_Dashboard::is_student()` and `WPCPM_Mentors_Dashboard::is_mentor()` answer, and no enrollment or
 *   mentor record is read. A source check: the two old functions are called in the one place each that keeps them
 *   (the gate functions, the active-mentor narrowing and the reader's copies branch), so no caller has one left.
 * - **Site mode.** The reader real on the enrollment and mentor record stand-ins: the student gates answer
 *   `WPCPM_People::has_card()` and the mentor gates `WPCPM_People::is_mentor()`, for eleven accounts that tell the
 *   copies' rule from the record's (among them a mentor the record says is active whose account holds neither the
 *   role nor the stamp). Then each gate through its own caller, once for an account the record says yes
 *   to and the copies say no to, and once the other way round.
 * - **Frozen.** The gates are readers: the freeze changes none of their answers.
 *
 * Run from the plugin root:  php bin/test-people-gates.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

// ---- The stand-in site (the suite's own) --------------------------------------------------

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/' );
define( 'WPCPM_VERSION', 'test' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WEEK_IN_SECONDS', 604800 );

$GLOBALS['opts']    = array();
$GLOBALS['umeta']   = array();
$GLOBALS['users']   = array();
$GLOBALS['queries'] = array();
$GLOBALS['current'] = null;
$GLOBALS['manage']  = array();
$GLOBALS['edit_others'] = array();
$GLOBALS['post_reads']  = 0;

class WP_Error {
	private $code;
	private $message;
	public function __construct( $code = '', $message = '' ) {
		$this->code    = $code;
		$this->message = $message;
	}
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
}

class WP_User {
	public $ID           = 0;
	public $display_name = '';
	public $user_email   = '';
	public $user_login   = '';
	public $roles        = array();
	public function __construct( $id = 0, $name = '', $email = '', array $roles = array() ) {
		$this->ID           = (int) $id;
		$this->display_name = $name;
		$this->user_email   = $email;
		$this->user_login   = strtolower( str_replace( ' ', '', $name ) );
		$this->roles        = $roles;
	}
	public function exists() { return $this->ID > 0; }
}

class WP_Admin_Bar {
	public $nodes = array();
	public function add_node( $node ) { $this->nodes[] = $node; }
}

/** Thrown in place of `exit` after a redirect. */
class Redirected extends Exception {}

/** Thrown in place of `wp_die()`. */
class Died extends Exception {}

/** Thrown in place of a JSON answer that ends the request. */
class Answered extends Exception {}

function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function esc_html__( $s, $d = null ) { return $s; }
function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; }
function _x( $s, $c, $d = null ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_url( $s ) { return (string) $s; }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function wp_unslash( $v ) { return $v; }
function wp_slash( $v ) { return $v; }
function absint( $v ) { return abs( (int) $v ); }
function apply_filters( $tag, $value ) {
	if ( 'wpcpm_program_tracks' === $tag ) {
		return array( 'Designer Track' => 'design', 'Dropped out' => 'design' );
	}
	return $value;
}
function add_action() {}
function add_filter() {}
function add_shortcode() {}
function do_action() {}
function is_email( $s ) { return false !== strpos( (string) $s, '@' ); }
function get_option( $key, $fallback = false ) { return array_key_exists( $key, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $key ] : $fallback; }
function update_option( $key, $value, $autoload = null ) { $GLOBALS['opts'][ $key ] = $value; return true; }
function get_user_meta( $id, $key = '', $single = false ) {
	$value = isset( $GLOBALS['umeta'][ (int) $id ][ $key ] ) ? $GLOBALS['umeta'][ (int) $id ][ $key ] : null;
	if ( null === $value ) {
		return $single ? '' : array();
	}
	return $single ? $value : array( $value );
}
function update_user_meta( $id, $key, $value ) { $GLOBALS['umeta'][ (int) $id ][ $key ] = $value; return true; }
function get_user_by( $field, $value ) {
	foreach ( $GLOBALS['users'] as $user ) {
		if ( ( 'id' === $field && $user->ID === (int) $value ) || ( 'email' === $field && $user->user_email === $value ) || ( 'login' === $field && $user->user_login === $value ) ) {
			return $user;
		}
	}
	return false;
}
function wp_get_current_user() { return $GLOBALS['current'] instanceof WP_User ? $GLOBALS['current'] : new WP_User( 0 ); }
function get_current_user_id() { return wp_get_current_user()->ID; }
function user_can( $user, $cap, ...$args ) {
	$id = is_object( $user ) ? (int) $user->ID : (int) $user;
	if ( 'wpcpm_manage_program' === $cap ) {
		return in_array( $id, $GLOBALS['manage'], true );
	}
	if ( 'edit_others_posts' === $cap ) {
		return in_array( $id, $GLOBALS['edit_others'], true );
	}
	return false;
}
function current_user_can( $cap, ...$args ) { return user_can( get_current_user_id(), $cap ); }
function home_url( $path = '/' ) { return 'https://example.test' . $path; }
function add_query_arg( $args, $value = '', $url = '' ) {
	if ( ! is_array( $args ) ) {
		$args  = array( $args => $value );
	} else {
		$url = $value;
	}
	foreach ( $args as $key => $value ) {
		$url .= ( false === strpos( $url, '?' ) ? '?' : '&' ) . $key . '=' . $value;
	}
	return $url;
}
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
function wp_parse_str( $string, &$result ) { parse_str( $string, $result ); }
function wp_get_referer() { return isset( $GLOBALS['referer'] ) ? $GLOBALS['referer'] : false; }
function check_admin_referer( $action = -1 ) { return true; }
function wp_safe_redirect( $url ) { throw new Redirected( $url ); }
function wp_die( $message = '', $title = '', $args = array() ) { throw new Died( is_string( $message ) ? $message : '' ); }
function wp_send_json_success( $data = null ) { throw new Answered( 'success' ); }
function cache_users( $ids ) {}
function remove_accents( $s ) { return (string) $s; }
function get_queried_object_id() { return 0; }
function wp_script_is( $handle, $list = 'enqueued' ) { return true; }
function wp_register_script() {}
function wp_enqueue_script() {}
function selected( $a, $b, $echo = true ) { return (string) $a === (string) $b ? " selected='selected'" : ''; }
function get_userdata( $id ) { return get_user_by( 'id', $id ); }
function get_permalink( $id ) { return 'https://example.test/page-' . (int) $id . '/'; }
function get_post_status( $id ) { return isset( $GLOBALS['posts'][ (int) $id ] ) ? $GLOBALS['posts'][ (int) $id ]->post_status : false; }

/** The users query, for the arguments the dashboards send; every query is recorded. */
function get_users( $args = array() ) {
	$GLOBALS['queries'][] = $args;
	$found                = array();

	foreach ( $GLOBALS['users'] as $user ) {
		$meta = isset( $GLOBALS['umeta'][ $user->ID ] ) ? $GLOBALS['umeta'][ $user->ID ] : array();

		if ( isset( $args['role'] ) && ! in_array( $args['role'], $user->roles, true ) ) {
			continue;
		}
		if ( isset( $args['meta_key'] ) && ( ! array_key_exists( $args['meta_key'], $meta ) || (string) $meta[ $args['meta_key'] ] !== (string) $args['meta_value'] ) ) {
			continue;
		}
		if ( isset( $args['meta_query'][0]['key'] ) && ! array_key_exists( $args['meta_query'][0]['key'], $meta ) ) {
			continue;
		}

		$found[] = $user;
	}

	if ( isset( $args['orderby'] ) && 'display_name' === $args['orderby'] ) {
		usort( $found, static function ( $a, $b ) { return strcmp( $a->display_name, $b->display_name ); } );
	}
	if ( isset( $args['number'] ) && $args['number'] > 0 ) {
		$found = array_slice( $found, 0, (int) $args['number'] );
	}
	if ( isset( $args['fields'] ) && 'ID' === $args['fields'] ) {
		$found = array_map( static function ( $user ) { return (object) array( 'ID' => (string) $user->ID ); }, $found );
	}

	return $found;
}

// ---- The record's stand-ins ---------------------------------------------------------------------
//
// The posts and their meta as the reader's suites keep them. Every read of the record is counted: a query in
// `$GLOBALS['pqueries']`, a single post in `$GLOBALS['post_reads']`, so a check can say that nothing was read.

$GLOBALS['posts']         = array();
$GLOBALS['pmeta']         = array();
$GLOBALS['pqueries']      = array();
$GLOBALS['post_statuses'] = array();
$GLOBALS['last_changed']  = 1;

class WP_Post {
	public $ID          = 0;
	public $post_type   = 'post';
	public $post_status = 'draft';
	public $post_title  = '';
	public $post_author = '0';
	public $post_date_gmt = '';
}

function wp_cache_get_last_changed( $group ) { return 'posts' === $group ? '0.' . $GLOBALS['last_changed'] : '0.1'; }
function posts_changed() { ++$GLOBALS['last_changed']; }
function register_post_type( $type, $args = array() ) {}
function register_post_status( $status, $args = array() ) { $GLOBALS['post_statuses'][ $status ] = $args; }
function update_meta_cache( $type, $ids ) {}
function _prime_post_caches( $ids, $update_term_cache = true, $update_meta_cache = true ) {}
function get_transient( $name ) { return false; }
function get_post( $id ) {
	++$GLOBALS['post_reads'];
	if ( is_object( $id ) ) {
		return $id;
	}
	return isset( $GLOBALS['posts'][ (int) $id ] ) ? $GLOBALS['posts'][ (int) $id ] : null;
}
function get_post_meta( $id, $key = '', $single = false ) {
	$rows = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $key ] : array();
	$rows = array_map(
		static function ( $value ) {
			return is_array( $value ) ? $value : ( null === $value ? '' : (string) $value );
		},
		$rows
	);
	if ( $single ) {
		return empty( $rows ) ? '' : $rows[0];
	}
	return $rows;
}
function get_posts( $args = array() ) {
	$GLOBALS['pqueries'][] = $args;
	$known                 = array_merge( array( 'publish', 'draft', 'pending', 'private', 'trash' ), array_keys( $GLOBALS['post_statuses'] ) );
	$out                   = array();

	foreach ( $GLOBALS['posts'] as $post ) {
		if ( isset( $args['post_type'] ) && $post->post_type !== $args['post_type'] ) {
			continue;
		}
		if ( ! in_array( $post->post_status, array_intersect( (array) ( isset( $args['post_status'] ) ? $args['post_status'] : 'publish' ), $known ), true ) ) {
			continue;
		}
		if ( isset( $args['author'] ) && (int) $post->post_author !== (int) $args['author'] ) {
			continue;
		}
		if ( isset( $args['author__in'] ) && ! in_array( (int) $post->post_author, array_map( 'intval', (array) $args['author__in'] ), true ) ) {
			continue;
		}
		if ( isset( $args['meta_key'] ) ) {
			$match = false;
			foreach ( get_post_meta( $post->ID, $args['meta_key'], false ) as $have ) {
				if ( is_scalar( $have ) && 0 === strcasecmp( (string) $have, (string) ( isset( $args['meta_value'] ) ? $args['meta_value'] : '' ) ) ) {
					$match = true;
				}
			}
			if ( ! $match ) {
				continue;
			}
		}
		foreach ( isset( $args['meta_query'] ) ? (array) $args['meta_query'] : array() as $clause ) {
			if ( is_array( $clause ) && ! in_array( (string) $clause['value'], get_post_meta( $post->ID, $clause['key'], false ), true ) ) {
				continue 2;
			}
		}
		$out[] = $post;
	}

	usort( $out, static function ( $a, $b ) { return $a->ID - $b->ID; } );

	if ( isset( $args['fields'] ) && 'ids' === $args['fields'] ) {
		$out = array_map( static function ( $post ) { return $post->ID; }, $out );
	}

	return $out;
}

/** What the record was asked since the last call: queries and single reads. */
function record_reads_since() {
	$made                = count( $GLOBALS['pqueries'] ) + $GLOBALS['post_reads'];
	$GLOBALS['pqueries'] = array();
	$GLOBALS['post_reads'] = 0;

	return $made;
}

// The stand-ins of the callers' neighbours: a sponsor's and a school's members, a student by status, a school's
// roster, each answering from a list the suite fills.
$GLOBALS['sponsor_members']     = array();
$GLOBALS['institution_members'] = array();

class WPCPM_Sponsor_Members {
	public static function is_member( $user = null, $record = '' ) {
		$user = WPCPM_Roles::resolve_user( $user );
		return $user instanceof WP_User && in_array( $user->ID, $GLOBALS['sponsor_members'], true );
	}
}

class WPCPM_Institution_Members {
	const LEVEL_TUTOR = 'tutor';

	public static function is_member( $user = null ) {
		$user = WPCPM_Roles::resolve_user( $user );
		return $user instanceof WP_User && in_array( $user->ID, $GLOBALS['institution_members'], true );
	}

	public static function level_of( $user ) { return ''; }
}

class WPCPM_Institution_Roster {
	public static function resolve_institution( $user, $switcher = true ) { return ''; }
}

class WPCPM_Sponsor_Tools {
	public static function is_current_student( $user ) { return false; }
}

class WPCPM_Call_Calendar {
	const STYLE     = 'wpcpm-call-calendar';
	const ANCHOR = 'wpcpm-calls';
}

require_once __DIR__ . '/stubs/compiled-seeds.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-settings.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-airtable.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-request.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-flash.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-program.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roster-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-dashboard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-dashboard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-states.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-keys.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollments.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-records.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-views.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-freeze.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-notices.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboards.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-tool.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-handbook.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-handbook-assistant.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ability-answers.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-flags.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-calls.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-availability.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsors-dashboard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions-dashboard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-event.php';

// The gates, when the plugin holds them (the loader's line is the controller's).
if ( is_file( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-gates.php' ) ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-gates.php';
}

WPCPM_Enrollments::register_post_status();

wpcpm_seed_compiled_options( $GLOBALS['opts'] );

$fails = 0;
$total = 0;

/**
 * Assert and report.
 *
 * @param string $label What is checked.
 * @param mixed  $got   Actual.
 * @param mixed  $want  Expected.
 */
function ck( $label, $got, $want ) {
	global $fails, $total;
	++$total;
	if ( $got === $want ) {
		echo 'ok   ' . $label . "\n";
		return;
	}
	++$fails;
	echo 'FAIL ' . $label . "\n";
	echo '       expected: ' . var_export( $want, true ) . "\n";
	echo '       actual:   ' . var_export( $got, true ) . "\n";
}

/** An account's ID, or what was answered in its place. */
function user_id_of( $user ) {
	return $user instanceof WP_User ? $user->ID : $user;
}

/** The setting that puts the record in charge, on or off. */
function site( $on ) {
	$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = array( 'people_on_site' => (bool) $on, 'student_home' => true, 'sponsor_home' => true, 'institution_home' => true );
}

/** The current account, by ID (0 for nobody). */
function act_as( $id ) {
	$GLOBALS['current'] = $id > 0 ? $GLOBALS['users'][ $id ] : null;
}

/** A private static method of a class, called. */
function call_private( $class, $method, array $args = array() ) {
	$reflection = new ReflectionMethod( $class, $method );
	if ( PHP_VERSION_ID < 80100 ) {
		$reflection->setAccessible( true );
	}

	return $reflection->invokeArgs( null, $args );
}

/** What a closure does: what it returned, or the signal it threw as 'redirect:<url>', 'die' or 'json'. */
function outcome( callable $run ) {
	try {
		return $run();
	} catch ( Redirected $e ) {
		return 'redirect:' . $e->getMessage();
	} catch ( Died $e ) {
		return 'die';
	} catch ( Answered $e ) {
		return 'json';
	}
}

/** A student gate asked through `card_gate()`; null while the method is not there. */
function ask_student( $gate, $user ) {
	return method_exists( 'WPCPM_Students_Dashboard', 'card_gate' ) ? WPCPM_Students_Dashboard::card_gate( $gate, $user ) : null;
}

/** A mentor gate asked through `mentor_gate()`; null while the method is not there. */
function ask_mentor( $gate, $user ) {
	return method_exists( 'WPCPM_Mentors_Dashboard', 'mentor_gate' ) ? WPCPM_Mentors_Dashboard::mentor_gate( $gate, $user ) : null;
}

/** A call into the gates' class; null while the class is not there. */
function gates( $method, ...$args ) {
	return class_exists( 'WPCPM_People_Gates' ) ? WPCPM_People_Gates::$method( ...$args ) : null;
}

// ---- The site: eleven accounts, the record, two pages --------------------------------------------

function rec_post( $type, $status, $title, $author, array $meta, array $rows = array() ) {
	$GLOBALS['next_id'] = isset( $GLOBALS['next_id'] ) ? $GLOBALS['next_id'] + 1 : 100;

	$post              = new WP_Post();
	$post->ID          = $GLOBALS['next_id'];
	$post->post_type   = $type;
	$post->post_status = $status;
	$post->post_title  = $title;
	$post->post_author = (string) (int) $author;

	$GLOBALS['posts'][ $post->ID ] = $post;

	foreach ( $meta as $key => $value ) {
		$GLOBALS['pmeta'][ $post->ID ][ $key ] = in_array( $key, $rows, true ) ? array_values( $value ) : array( $value );
	}

	posts_changed();

	return $post->ID;
}

function rec_enrollment( $author, array $fields ) {
	$meta = array();

	foreach ( $fields as $field => $value ) {
		$meta[ WPCPM_Enrollments::FIELDS[ $field ] ] = $value;
	}

	$meta[ WPCPM_Enrollments::META_AIRTABLE ] = array();

	return rec_post( WPCPM_Enrollments::POST_TYPE, 'private', $fields['key'], $author, $meta, array( WPCPM_Enrollments::META_AIRTABLE ) );
}

function rec_mentor( $author, array $fields ) {
	$meta = array();

	foreach ( $fields as $field => $value ) {
		$meta[ WPCPM_Mentor_Records::FIELDS[ $field ] ] = $value;
	}

	return rec_post( WPCPM_Mentor_Records::POST_TYPE, 'private', $fields['key'], $author, $meta );
}

$GLOBALS['users'] = array(
	51 => new WP_User( 51, 'Student Fiftyone', 'student.51@example.org', array( 'wpcpm_student' ) ),
	52 => new WP_User( 52, 'Student Fiftytwo', 'student.52@example.org', array( 'subscriber' ) ),
	53 => new WP_User( 53, 'Student Fiftythree', 'student.53@example.org', array( 'subscriber' ) ),
	54 => new WP_User( 54, 'Student Fiftyfour', 'student.54@example.org', array( 'wpcpm_student' ) ),
	55 => new WP_User( 55, 'Student Fiftyfive', 'student.55@example.org', array( 'subscriber' ) ),
	61 => new WP_User( 61, 'Mentor Sixtyone', 'mentor.61@example.org', array( 'wpcpm_mentor' ) ),
	62 => new WP_User( 62, 'Mentor Sixtytwo', 'mentor.62@example.org', array( 'wpcpm_mentor' ) ),
	63 => new WP_User( 63, 'Mentor Sixtythree', 'mentor.63@example.org', array( 'wpcpm_mentor' ) ),
	64 => new WP_User( 64, 'Mentor Sixtyfour', 'mentor.64@example.org', array( 'administrator' ) ),
	65 => new WP_User( 65, 'Aaron Inactive', 'mentor.65@example.org', array( 'wpcpm_mentor' ) ),
	68 => new WP_User( 68, 'Mentor Sixtyeight', 'mentor.68@example.org', array( 'subscriber' ) ),
	90 => new WP_User( 90, 'Administrator Ninety', 'admin.90@example.org', array( 'administrator' ) ),
);

$GLOBALS['umeta'][54] = array( 'wpcpm_student_record_id' => 'recSTUDENT5400001' );
$GLOBALS['umeta'][62] = array( 'wpcpm_mentor_record_id' => 'recMENTOR62000001', 'wpcpm_mentor_active' => '1' );
$GLOBALS['umeta'][64] = array( 'wpcpm_mentor_record_id' => 'recMENTOR64000001' );

rec_enrollment( 51, array( 'key' => 'recREPORT51000001', 'name' => 'Student Fiftyone', 'email' => 'student.51@example.org', 'track' => 'design', 'status' => 'Designer Track', 'state' => 'enrolled', 'current' => '1', 'start' => '2026-09-01' ) );
rec_enrollment( 52, array( 'key' => 'recREPORT52000001', 'name' => 'Student Fiftytwo', 'email' => 'student.52@example.org', 'track' => 'design', 'status' => 'Dropped out', 'state' => 'dropped_out', 'closed_from' => 'enrolled', 'start' => '2025-03-01' ) );
rec_enrollment( 53, array( 'key' => 'recREPORT53000001', 'name' => 'Student Fiftythree', 'email' => 'student.53@example.org', 'status' => '', 'state' => 'registered', 'current' => '1', 'start' => '2026-01-01' ) );
rec_enrollment( 55, array( 'key' => 'recREPORT55000001', 'name' => 'Student Fiftyfive', 'email' => 'student.55@example.org', 'track' => 'design', 'status' => 'Graduate', 'state' => 'graduated', 'closed_from' => 'enrolled', 'start' => '2025-02-01' ) );

rec_mentor( 61, array( 'key' => 'recMENTOR61000001', 'state' => 'active', 'name' => 'Mentor Sixtyone', 'email' => 'mentor.61@example.org', 'since' => '2026-01-01' ) );
rec_mentor( 62, array( 'key' => 'recMENTOR62000001', 'state' => 'inactive', 'name' => 'Mentor Sixtytwo', 'email' => 'mentor.62@example.org', 'since' => '2025-01-01' ) );
rec_mentor( 64, array( 'key' => 'recMENTOR64000001', 'state' => 'active', 'name' => 'Mentor Sixtyfour', 'email' => 'mentor.64@example.org', 'since' => '2026-02-01' ) );
rec_mentor( 65, array( 'key' => 'recMENTOR65000001', 'state' => 'inactive', 'name' => 'Aaron Inactive', 'email' => 'mentor.65@example.org', 'since' => '2025-06-01' ) );
rec_mentor( 68, array( 'key' => 'recMENTOR68000001', 'state' => 'active', 'name' => 'Mentor Sixtyeight', 'email' => 'mentor.68@example.org', 'since' => '2026-03-01' ) );

// The two pages, published.
foreach ( array( 701 => WPCPM_Students_Dashboard::OPT_PAGE, 702 => WPCPM_Mentors_Dashboard::OPT_PAGE ) as $page_id => $option ) {
	$page              = new WP_Post();
	$page->ID          = $page_id;
	$page->post_type   = 'page';
	$page->post_status = 'publish';

	$GLOBALS['posts'][ $page_id ] = $page;
	$GLOBALS['opts'][ $option ]   = $page_id;
}

$student_page = 'https://example.test/page-701/';
$mentor_page  = 'https://example.test/page-702/';

$student_accounts = array( 51, 52, 53, 54, 55, 61, 62, 63, 64, 65, 68 );
$mentor_accounts  = array( 51, 52, 53, 54, 55, 61, 62, 63, 64, 65, 68 );

$student_gates = array( 'S1', 'S2', 'S3', 'S4', 'S5', 'S6', 'S7', 'S8', 'S9', 'S10', 'S11' );
$mentor_gates  = array( 'M1', 'M2', 'M3', 'M4', 'M5', 'M6', 'M7', 'M8', 'M9', 'M10' );

// ---- The table ------------------------------------------------------------------------------

echo "=== The table ===\n";

site( true );

$table = array(
	'S1'  => 'card',
	'S2'  => 'card',
	'S3'  => 'card',
	'S4'  => 'card',
	'S5'  => 'card',
	'S6'  => 'card',
	'S7'  => 'card',
	'S8'  => 'card',
	'S9'  => 'card',
	'S10' => 'card',
	'S11' => 'card',
	'M1'  => 'mentor',
	'M2'  => 'mentor',
	'M3'  => 'mentor',
	'M4'  => 'mentor',
	'M5'  => 'mentor',
	'M6'  => 'mentor',
	'M7'  => 'mentor',
	'M8'  => 'mentor',
	'M9'  => 'mentor',
	'M10' => 'mentor',
);

ck( 'the class is loaded and final', class_exists( 'WPCPM_People_Gates' ) && ( new ReflectionClass( 'WPCPM_People_Gates' ) )->isFinal(), true );

foreach ( $table as $gate => $rule ) {
	ck( 'rule( ' . $gate . ' ) is ' . $rule, gates( 'rule', $gate ), $rule );
	ck( 'decides( ' . $gate . ' ) in site mode', gates( 'decides', $gate ), true );
}

ck( 'the table holds 21 gates and no other', class_exists( 'WPCPM_People_Gates' ) ? array_keys( ( new ReflectionClass( 'WPCPM_People_Gates' ) )->getReflectionConstant( 'GATES' )->getValue() ) : null, array_keys( $table ) );
ck( 'rule( S99 ) is empty', gates( 'rule', 'S99' ), '' );
ck( 'decides( S99 ) is false in site mode', gates( 'decides', 'S99' ), false );
ck( 'card_gate( S99, 51 ) answers is_student( 51 )', ask_student( 'S99', 51 ), WPCPM_Students_Dashboard::is_student( 51 ) );
ck( 'card_gate( S99, 52 ) answers is_student( 52 )', ask_student( 'S99', 52 ), WPCPM_Students_Dashboard::is_student( 52 ) );
ck( 'mentor_gate( M99, 62 ) answers is_mentor( 62 )', ask_mentor( 'M99', 62 ), WPCPM_Mentors_Dashboard::is_mentor( 62 ) );
ck( 'mentor_gate( M99, 61 ) answers is_mentor( 61 )', ask_mentor( 'M99', 61 ), WPCPM_Mentors_Dashboard::is_mentor( 61 ) );

ck( 'student( S99, 52 ) answers false: the table does not hold it', gates( 'student', 'S99', 52 ), false );
ck( 'mentor( M99, 61 ) answers false: the table does not hold it', gates( 'mentor', 'M99', 61 ), false );
ck( 'student( M1, 51 ) answers false: a mentor rule is no student rule', gates( 'student', 'M1', 51 ), false );
ck( 'mentor( S1, 61 ) answers false: a student rule is no mentor rule', gates( 'mentor', 'S1', 61 ), false );

site( false );

ck( 'decides( S1 ) is false with the setting off', gates( 'decides', 'S1' ), false );
ck( 'decides( M1 ) is false with the setting off', gates( 'decides', 'M1' ), false );
ck( 'rule( S1 ) still answers its row with the setting off', gates( 'rule', 'S1' ), 'card' );

// ---- Off ------------------------------------------------------------------------------------

echo "=== Off: every gate answers what it answers today, and reads no record ===\n";

site( false );
record_reads_since();

$off_wrong = array();

foreach ( $student_gates as $gate ) {
	foreach ( $student_accounts as $id ) {
		$got  = ask_student( $gate, $id );
		$want = WPCPM_Students_Dashboard::is_student( $id );

		if ( $got !== $want ) {
			$off_wrong[] = $gate . ':' . $id;
		}
	}
}

ck( 'off: the 11 student gates answer is_student() for the eleven accounts', $off_wrong, array() );

$off_wrong = array();

foreach ( $mentor_gates as $gate ) {
	foreach ( $mentor_accounts as $id ) {
		$got  = ask_mentor( $gate, $id );
		$want = WPCPM_Mentors_Dashboard::is_mentor( $id );

		if ( $got !== $want ) {
			$off_wrong[] = $gate . ':' . $id;
		}
	}
}

ck( 'off: the 10 mentor gates answer is_mentor() for the eleven accounts', $off_wrong, array() );
ck( 'off: no enrollment and no mentor record was read', record_reads_since(), 0 );

$off_wrong = array();

foreach ( array( 51, 52, 55, 61, 64 ) as $id ) {
	act_as( $id );

	if ( ask_student( 'S2', null ) !== WPCPM_Students_Dashboard::is_student() || ask_mentor( 'M2', null ) !== WPCPM_Mentors_Dashboard::is_mentor() ) {
		$off_wrong[] = $id;
	}
}

act_as( 0 );

ck( 'off: a gate asked with no account reads the current one, as the old call did', $off_wrong, array() );
ck( 'off: still no record read', record_reads_since(), 0 );

ck( 'off: is_active_mentor( 62 ) is the role-or-flag answer', WPCPM_Mentors_Dashboard::is_active_mentor( 62 ), true );
ck( 'off: is_active_mentor( 63 ) is the role-or-flag answer', WPCPM_Mentors_Dashboard::is_active_mentor( 63 ), true );
ck( 'off: is_active_mentor( 64 ) needs the stamp and not a zero flag', WPCPM_Mentors_Dashboard::is_active_mentor( 64 ), true );
ck( 'off: is_active_mentor( 52 ) is false', WPCPM_Mentors_Dashboard::is_active_mentor( 52 ), false );
ck( 'off: is_active_mentor( 68 ) is false: the record is not asked, and the account holds no role and no stamp', WPCPM_Mentors_Dashboard::is_active_mentor( 68 ), false );

$GLOBALS['umeta'][64]['wpcpm_mentor_active'] = '0';
ck( 'off: is_active_mentor( 64 ) is false once the stamp is flagged 0', WPCPM_Mentors_Dashboard::is_active_mentor( 64 ), false );
ck( 'off: and is a former mentor then, by the copies alone; a held role outranks the flag, and a student is none', array( WPCPM_Mentors_Dashboard::is_former_mentor( 64 ), WPCPM_Mentors_Dashboard::is_former_mentor( 62 ), WPCPM_Mentors_Dashboard::is_former_mentor( 52 ) ), array( true, false, false ) );
unset( $GLOBALS['umeta'][64]['wpcpm_mentor_active'] );

ck( 'off: is_active_mentor( 64 ) read no record', record_reads_since(), 0 );

// ---- The source: no caller keeps an old call ------------------------------------------------

echo "=== The source: the old two functions are called where they stay ===\n";

$found_student = array();
$found_mentor  = array();
$iterator      = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WPCPM_PLUGIN_DIR . 'includes', FilesystemIterator::SKIP_DOTS ) );

foreach ( $iterator as $file ) {
	if ( 'php' !== $file->getExtension() ) {
		continue;
	}

	$tokens   = token_get_all( (string) file_get_contents( $file->getPathname() ) );
	$code     = '';
	$function = '';
	$line_map = array();

	foreach ( $tokens as $token ) {
		if ( is_array( $token ) ) {
			if ( in_array( $token[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) {
				continue;
			}
			$code .= $token[1];
		} else {
			$code .= $token;
		}
	}

	// The enclosing function of each call: the last `function name` before it.
	$pattern = '/(WPCPM_Students_Dashboard|WPCPM_Mentors_Dashboard|self)\s*::\s*(is_student|is_mentor)\s*\(/';

	if ( ! preg_match_all( $pattern, $code, $matches, PREG_OFFSET_CAPTURE ) ) {
		continue;
	}

	foreach ( $matches[0] as $index => $match ) {
		$before = substr( $code, 0, $match[1] );
		preg_match_all( '/function\s+&?\s*([A-Za-z0-9_]+)\s*\(/', $before, $names );
		$function = $names[1] ? end( $names[1] ) : '';
		$place    = basename( $file->getPathname() ) . ':' . $function;
		$class    = $matches[1][ $index ][0];
		$method   = $matches[2][ $index ][0];

		if ( 'is_student' === $method && in_array( $class, array( 'WPCPM_Students_Dashboard', 'self' ), true ) ) {
			$found_student[] = $place;
		}

		if ( 'is_mentor' === $method && in_array( $class, array( 'WPCPM_Mentors_Dashboard', 'self' ), true ) ) {
			$found_mentor[] = $place;
		}
	}
}

sort( $found_student );
sort( $found_mentor );

ck(
	'is_student() is called in card_gate() and the reader\'s copies branch only',
	$found_student,
	array( 'class-wpcpm-people.php:has_card', 'class-wpcpm-people.php:is_student', 'class-wpcpm-students-dashboard.php:card_gate' )
);
ck(
	'is_mentor() is called in mentor_gate(), the active-mentor narrowing and the reader only',
	$found_mentor,
	array( 'class-wpcpm-mentors-dashboard.php:is_active_mentor', 'class-wpcpm-mentors-dashboard.php:mentor_gate', 'class-wpcpm-people.php:is_mentor' )
);

// ---- The source: the gate each place passes -------------------------------------------------

echo "=== The source: each place passes the gate of its own row ===\n";

$passed = array();
$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WPCPM_PLUGIN_DIR . 'includes', FilesystemIterator::SKIP_DOTS ) );

foreach ( $iterator as $file ) {
	if ( 'php' !== $file->getExtension() ) {
		continue;
	}

	$code = '';

	foreach ( token_get_all( (string) file_get_contents( $file->getPathname() ) ) as $token ) {
		if ( is_array( $token ) && in_array( $token[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) {
			continue;
		}
		$code .= is_array( $token ) ? $token[1] : $token;
	}

	// The name a call passes as a literal: the two gate functions, and the table's own test (the active-mentor reader's
	// M9, and the narrowing of the mentors a page opens, which asks it once before it asks the gate).
	if ( ! preg_match_all( "/(?:card_gate|mentor_gate|decides)\s*\(\s*'([SM][0-9]+)'/", $code, $matches, PREG_OFFSET_CAPTURE ) ) {
		continue;
	}

	foreach ( $matches[1] as $match ) {
		preg_match_all( '/function\s+&?\s*([A-Za-z0-9_]+)\s*\(/', substr( $code, 0, $match[1] ), $names );
		$passed[] = basename( $file->getPathname() ) . ':' . ( $names[1] ? end( $names[1] ) : '' ) . ':' . $match[0];
	}
}

sort( $passed );

$expected = array(
	'class-wpcpm-administrator-guide-view.php:may_read:S11',
	'class-wpcpm-administrator-guide-view.php:may_read:M10',
	'class-wpcpm-administrator-updates-view.php:audience_of:S11',
	'class-wpcpm-administrator-updates-view.php:audience_of:M10',
	'class-wpcpm-notices.php:applies_to:S1',
	'class-wpcpm-notices.php:applies_to:M1',
	'class-wpcpm-dashboards.php:links:S2',
	'class-wpcpm-dashboards.php:links:M2',
	'class-wpcpm-handbook-assistant.php:user_can_ask:S3',
	'class-wpcpm-handbook-assistant.php:user_can_ask:M3',
	'class-wpcpm-handbook-assistant.php:user_can_ask:M3',
	'class-wpcpm-students-dashboard.php:requested_student:S4',
	'class-wpcpm-students-dashboard.php:resolve_student:S4',
	'class-wpcpm-ability-answers.php:student_card:S4',
	'class-wpcpm-students-dashboard.php:should_route:S6',
	'class-wpcpm-students-dashboard.php:admin_bar_link:S7',
	'class-wpcpm-student-flags.php:is_followed:S8',
	'class-wpcpm-student-flags.php:may_say_talked:S9',
	'class-wpcpm-mentor-calls.php:bounce:S10',
	'class-wpcpm-sponsors-dashboard.php:should_route:M4',
	'class-wpcpm-institutions-dashboard.php:should_route:M5',
	'class-wpcpm-mentor-availability.php:user_can_edit:M6',
	'class-wpcpm-mentors-dashboard.php:admin_bar_link:M7',
	'class-wpcpm-mentors-dashboard.php:requested_mentor:M8',
	'class-wpcpm-mentors-dashboard.php:resolve_mentor:M8',
	'class-wpcpm-mentors-dashboard.php:openable_mentors:M8',
	'class-wpcpm-mentors-dashboard.php:openable_mentors:M8',
	'class-wpcpm-ability-answers.php:mentor_card:M8',
	'class-wpcpm-mentor-card.php:report_card:M8',
	'class-wpcpm-mentors-dashboard.php:is_active_mentor:M9',
);
sort( $expected );

ck( 'each of the 30 places that ask passes the gate of its own row, and the narrowing of the mentors a page opens passes M8', $passed, $expected );

// ---- Site mode, every gate ----------------------------------------------------------------------

echo "=== Site mode: the record's answer, gate by gate ===\n";

site( true );
record_reads_since();

$student_answers = array( 51 => true, 52 => true, 53 => false, 54 => false, 55 => true );
$mentor_answers  = array( 61 => true, 62 => false, 63 => false, 64 => true, 65 => false, 68 => true );

foreach ( $student_gates as $gate ) {
	foreach ( $student_answers as $id => $want ) {
		ck( 'site: ' . $gate . ' for ' . $id . ' is ' . var_export( $want, true ), ask_student( $gate, $id ), $want );
	}
}

foreach ( $mentor_gates as $gate ) {
	foreach ( $mentor_answers as $id => $want ) {
		ck( 'site: ' . $gate . ' for ' . $id . ' is ' . var_export( $want, true ), ask_mentor( $gate, $id ), $want );
	}
}

ck( 'site: the student gates read the record', record_reads_since() > 0, true );

ck( 'site: the reader answers the same: has_card( 55 )', WPCPM_People::has_card( 55 ), true );
ck( 'site: the reader answers the same: has_card( 53 )', WPCPM_People::has_card( 53 ), false );
ck( 'site: the reader answers the same: is_mentor( 64 )', WPCPM_People::is_mentor( 64 ), true );

ck( 'site: the old is_student() still answers the copies for 55 (no role, no stamp)', WPCPM_Students_Dashboard::is_student( 55 ), false );
ck( 'site: the old is_mentor() still answers the copies for 62 (the role)', WPCPM_Mentors_Dashboard::is_mentor( 62 ), true );
ck( 'site: the old is_mentor() says no for 68 (no role, no stamp) while the record says yes', array( WPCPM_Mentors_Dashboard::is_mentor( 68 ), ask_mentor( 'M1', 68 ) ), array( false, true ) );

echo "=== M9: one answer, the record's ===\n";

ck( 'site: is_active_mentor( 62 ) is false although the role and a flag of 1 say yes', WPCPM_Mentors_Dashboard::is_active_mentor( 62 ), false );
ck( 'site: is_active_mentor( 61 ) is true', WPCPM_Mentors_Dashboard::is_active_mentor( 61 ), true );
ck( 'site: is_active_mentor( 63 ) is false: a role given by hand opens nothing', WPCPM_Mentors_Dashboard::is_active_mentor( 63 ), false );
ck( 'site: is_active_mentor( 64 ) is true with no role', WPCPM_Mentors_Dashboard::is_active_mentor( 64 ), true );
ck( 'site: is_active_mentor( 68 ) is true with neither the role nor the stamp: the record decides', WPCPM_Mentors_Dashboard::is_active_mentor( 68 ), true );
ck( 'site: is_active_mentor( 65 ) is false: an inactive record', WPCPM_Mentors_Dashboard::is_active_mentor( 65 ), false );

$GLOBALS['umeta'][64]['wpcpm_mentor_active'] = '0';
ck( 'site: is_active_mentor( 64 ) is true although the stamp is flagged 0: the record decides', WPCPM_Mentors_Dashboard::is_active_mentor( 64 ), true );
unset( $GLOBALS['umeta'][64]['wpcpm_mentor_active'] );

ck( 'site: is_active_mentor( 999 ) is false for an account that is not there', WPCPM_Mentors_Dashboard::is_active_mentor( 999 ), false );

$former = array();

foreach ( array( 52, 61, 62, 63, 64, 65, 68, 999 ) as $id ) {
	if ( WPCPM_Mentors_Dashboard::is_former_mentor( $id ) ) {
		$former[] = $id;
	}
}

ck( 'site: a former mentor is an account whose own mentor record is inactive, and nobody else: not a student, not an active mentor, not a role given by hand', $former, array( 62, 65 ) );

echo "=== A registrant is not a student ===\n";

ck( 'site: student( S1, 53 ) is false: a registrant has no card', gates( 'student', 'S1', 53 ), false );
ck( 'site: student( S1, 55 ) is true: a graduate has one', gates( 'student', 'S1', 55 ), true );
ck( 'site: student( S1, 54 ) is false: the role and a stamp with no enrollment hold none', gates( 'student', 'S1', 54 ), false );

// ---- Each gate through its caller ---------------------------------------------------------------

echo "=== Each gate through its caller, in site mode ===\n";

site( true );
$GLOBALS['manage']         = array( 90 );
$GLOBALS['edit_others']    = array( 90 );
$GLOBALS['umeta'][52]['wpcpm_student_active'] = '1';

// S1 and M1: a notice to students reaches 52 and not 53; a notice to mentors misses 62.
ck( 'S1: a notice to students reaches 52', WPCPM_Notices::applies_to( 'student', 52 ), true );
ck( 'S1: a notice to students does not reach 53', WPCPM_Notices::applies_to( 'student', 53 ), false );
ck( 'M1: a notice to mentors misses 62', WPCPM_Notices::applies_to( 'mentor', 62 ), false );
ck( 'M1: a notice to mentors reaches 61', WPCPM_Notices::applies_to( 'mentor', 61 ), true );
ck( 'M1: a notice to mentors reaches 68, who holds neither the role nor the stamp', WPCPM_Notices::applies_to( 'mentor', 68 ), true );

// S2 and M2.
act_as( 55 );
$links = WPCPM_Dashboards::links();
$by_id = array();
foreach ( $links as $link ) {
	$by_id[ $link['id'] ] = $link;
}
ck( 'S2: the toolbar\'s Student Report Card is the own link of 55', isset( $by_id['wpcpm-student-dashboard'] ) ? array( $by_id['wpcpm-student-dashboard']['title'], $by_id['wpcpm-student-dashboard']['own'] ) : null, array( 'Student Report Card', true ) );

act_as( 53 );
$links = WPCPM_Dashboards::links();
ck( 'S2: nothing for 53', count( $links ), 0 );

act_as( 63 );
$links = WPCPM_Dashboards::links();
ck( 'M2: no Mentor Report Card link for 63', count( $links ), 0 );

act_as( 61 );
$links = WPCPM_Dashboards::links();
ck( 'M2: the link for 61', count( $links ) > 0 ? $links[0]['id'] : null, 'wpcpm-mentor-dashboard' );
act_as( 68 );
$links = WPCPM_Dashboards::links();
ck( 'M2: the link for 68', count( $links ) > 0 ? $links[0]['id'] : null, 'wpcpm-mentor-dashboard' );
act_as( 0 );

// S3 and M3.
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['handbook_access'] = 'program';
ck( 'S3: user_can_ask() at program for 52', WPCPM_Handbook_Assistant::user_can_ask( 52 ), true );
ck( 'S3: user_can_ask() at program for 53 (a registrant)', WPCPM_Handbook_Assistant::user_can_ask( 53 ), false );
ck( 'M3: user_can_ask() at program for 61', WPCPM_Handbook_Assistant::user_can_ask( 61 ), true );
unset( $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['handbook_access'] );
ck( 'M3: 63 cannot ask at the default access', WPCPM_Handbook_Assistant::user_can_ask( 63 ), false );
ck( 'M3: 61 can ask at the default access', WPCPM_Handbook_Assistant::user_can_ask( 61 ), true );
ck( 'M3: 62 cannot ask at the default access', WPCPM_Handbook_Assistant::user_can_ask( 62 ), false );
ck( 'M3: 68 can ask at the default access', WPCPM_Handbook_Assistant::user_can_ask( 68 ), true );

// S4: an Administrator opens 52's card and not 54's; student_card() answers 52's address and null for 54.
act_as( 90 );
$admin = $GLOBALS['users'][90];
$_GET  = array( 'wpcpm_student_view' => '52' );
ck( 'S4: an Administrator opens 52\'s card', user_id_of( call_private( 'WPCPM_Students_Dashboard', 'resolve_student', array( $admin, true ) ) ), 52 );
$_GET = array( 'wpcpm_student_view' => '54' );
ck( 'S4: an Administrator does not open 54\'s card', user_id_of( call_private( 'WPCPM_Students_Dashboard', 'resolve_student', array( $admin, true ) ) ) !== 54, true );
$_GET = array();
act_as( 55 );
ck( 'S4: 55 reads their own card', user_id_of( call_private( 'WPCPM_Students_Dashboard', 'resolve_student', array( $GLOBALS['users'][55], false ) ) ), 55 );
act_as( 53 );
ck( 'S4: 53 has no card of their own', call_private( 'WPCPM_Students_Dashboard', 'resolve_student', array( $GLOBALS['users'][53], false ) ), null );
act_as( 90 );
ck( 'S4: student_card( 52 ) answers 52\'s address', call_private( 'WPCPM_Ability_Answers', 'student_card', array( 52 ) ), $student_page . '?wpcpm_student_view=52' );
ck( 'S4: student_card( 54 ) answers null', call_private( 'WPCPM_Ability_Answers', 'student_card', array( 54 ) ), null );
act_as( 0 );

// S5: the mover handler is gone with the students' saved order; only the meta name stays for uninstall.
ck( 'S5: handle_move() is gone and META_MODULES stays', array( method_exists( 'WPCPM_Students_Dashboard', 'handle_move' ), WPCPM_Students_Dashboard::META_MODULES ), array( false, 'wpcpm_student_modules' ) );

// S6: 55 is routed, 53 is not.
ck( 'S6: 55 is routed to the card', call_private( 'WPCPM_Students_Dashboard', 'should_route', array( 55 ) ), true );
ck( 'S6: 53 is not routed', call_private( 'WPCPM_Students_Dashboard', 'should_route', array( 53 ) ), false );
ck( 'S6: 54 is not routed (a role and a stamp, no enrollment)', call_private( 'WPCPM_Students_Dashboard', 'should_route', array( 54 ) ), false );
ck( 'S6: the active flag still narrows: 52 flagged 0 with no role is not routed', ( static function () { $GLOBALS['umeta'][52]['wpcpm_student_active'] = '0'; $r = call_private( 'WPCPM_Students_Dashboard', 'should_route', array( 52 ) ); $GLOBALS['umeta'][52]['wpcpm_student_active'] = '1'; return $r; } )(), false );

// S7: the admin bar link for 52.
act_as( 52 );
$bar = new WP_Admin_Bar();
WPCPM_Students_Dashboard::admin_bar_link( $bar );
ck( 'S7: the admin bar link for 52', array_map( static function ( $node ) { return $node['id']; }, $bar->nodes ), array( 'wpcpm-my-program' ) );
act_as( 53 );
$bar = new WP_Admin_Bar();
WPCPM_Students_Dashboard::admin_bar_link( $bar );
ck( 'S7: none for 53', $bar->nodes, array() );
act_as( 0 );

// S8: 52 is followed while the flag is 1, and the flag still decides.
ck( 'S8: is_followed( 52 ) with the active flag at 1', WPCPM_Student_Flags::is_followed( 52 ), true );
$GLOBALS['umeta'][52]['wpcpm_student_active'] = '0';
ck( 'S8: is_followed( 52 ) with the flag at 0: the flag still decides', WPCPM_Student_Flags::is_followed( 52 ), false );
$GLOBALS['umeta'][52]['wpcpm_student_active'] = '1';
ck( 'S8: is_followed( 53 ) is false', WPCPM_Student_Flags::is_followed( 53 ), false );

// S9: a student marks their own card.
act_as( 52 );
ck( 'S9: 52 may say they talked', WPCPM_Student_Flags::may_say_talked( 52 ), true );
act_as( 53 );
ck( 'S9: 53 may not', WPCPM_Student_Flags::may_say_talked( 53 ), false );
act_as( 0 );

// S10: after a call action 52 lands on the Student Report Card; 63 lands on the Mentor Report Card.
unset( $GLOBALS['referer'] );
act_as( 52 );
ck( 'S10: 52 lands on the Student Report Card', 0 === strpos( (string) outcome( static function () { call_private( 'WPCPM_Mentor_Calls', 'bounce', array( 'booked' ) ); return 'returned'; } ), 'redirect:' . $student_page ), true );
act_as( 53 );
ck( 'S10: 53 lands on the Mentor Report Card', 0 === strpos( (string) outcome( static function () { call_private( 'WPCPM_Mentor_Calls', 'bounce', array( 'booked' ) ); return 'returned'; } ), 'redirect:' . $mentor_page ), true );
act_as( 0 );

// M4 and M5: a representative who is 62 is sent to the dashboard; 61 is not.
$GLOBALS['sponsor_members']     = array( 61, 62 );
$GLOBALS['institution_members'] = array( 61, 62 );
ck( 'M4: a sponsor\'s representative who is 62 is sent to the Sponsor Dashboard', call_private( 'WPCPM_Sponsors_Dashboard', 'should_route', array( 62 ) ), true );
ck( 'M4: one who is 61 is not', call_private( 'WPCPM_Sponsors_Dashboard', 'should_route', array( 61 ) ), false );
ck( 'M5: a school\'s representative who is 62 is sent to the Institution Dashboard', call_private( 'WPCPM_Institutions_Dashboard', 'should_route', array( 62 ) ), true );
ck( 'M5: one who is 61 is not', call_private( 'WPCPM_Institutions_Dashboard', 'should_route', array( 61 ) ), false );
$GLOBALS['sponsor_members']     = array();
$GLOBALS['institution_members'] = array();

// M6: 62 cannot edit their own schedule; 61 can.
ck( 'M6: 62 cannot edit their schedule', WPCPM_Mentor_Availability::user_can_edit( 62, 62 ), false );
ck( 'M6: 61 can edit theirs', WPCPM_Mentor_Availability::user_can_edit( 61, 61 ), true );
ck( 'M6: 68 can edit theirs', WPCPM_Mentor_Availability::user_can_edit( 68, 68 ), true );

// M7: no link for 63; one for 61.
act_as( 63 );
$bar = new WP_Admin_Bar();
WPCPM_Mentors_Dashboard::admin_bar_link( $bar );
ck( 'M7: no link for 63', $bar->nodes, array() );
act_as( 61 );
$bar = new WP_Admin_Bar();
WPCPM_Mentors_Dashboard::admin_bar_link( $bar );
ck( 'M7: a link for 61', count( $bar->nodes ), 1 );
act_as( 68 );
$bar = new WP_Admin_Bar();
WPCPM_Mentors_Dashboard::admin_bar_link( $bar );
ck( 'M7: a link for 68', count( $bar->nodes ), 1 );
act_as( 0 );

// M8: an Administrator cannot open 62's page; mentor_card() is null for 62.
act_as( 90 );
$_GET = array( 'wpcpm_mentor' => '62' );
ck( 'M8: an Administrator does not open 62\'s page', user_id_of( call_private( 'WPCPM_Mentors_Dashboard', 'resolve_mentor', array( $admin, true ) ) ) !== 62, true );
$_GET = array( 'wpcpm_mentor' => '61' );
ck( 'M8: an Administrator opens 61\'s page', user_id_of( call_private( 'WPCPM_Mentors_Dashboard', 'resolve_mentor', array( $admin, true ) ) ), 61 );
$_GET = array();
act_as( 0 );
ck( 'M8: mentor_card( 62 ) is null', call_private( 'WPCPM_Ability_Answers', 'mentor_card', array( $GLOBALS['users'][62] ) ), null );
ck( 'M8: mentor_card( 61 ) is the page with the account', call_private( 'WPCPM_Ability_Answers', 'mentor_card', array( $GLOBALS['users'][61] ) ), $mentor_page . '?wpcpm_mentor=61' );

// M9: 62 is in no sponsor event's mentor audience; 64 is.
ck( 'M9: 62 is in no event\'s mentor audience', WPCPM_Sponsor_Event::audience_of( 62 ), '' );
ck( 'M9: 64 is in the mentors\' audience', WPCPM_Sponsor_Event::audience_of( 64 ), WPCPM_Sponsor_Event::AUDIENCE_MENTORS );
ck( 'M9: 61 is in the mentors\' audience', WPCPM_Sponsor_Event::audience_of( 61 ), WPCPM_Sponsor_Event::AUDIENCE_MENTORS );
ck( 'M9: 68 is in the mentors\' audience', WPCPM_Sponsor_Event::audience_of( 68 ), WPCPM_Sponsor_Event::AUDIENCE_MENTORS );
ck( 'M9: the sign-in routing for 62 is not a mentor\'s', call_private( 'WPCPM_Mentors_Dashboard', 'should_route', array( 62 ) ), false );

// The Mentor Report Card for an Administrator: the fallback and the switcher offer only the mentors M8 opens, 65 (an
// inactive record, sorted first by name) among the ones it does not.
/** The names the "Viewing as mentor" switcher offers, as drawn. */
function switcher_names( WP_User $current ) {
	ob_start();
	call_private( 'WPCPM_Mentors_Dashboard', 'render_mentor_switcher', array( $current ) );
	$html = (string) ob_get_clean();

	return array_values( array_filter( array( 'Aaron Inactive', 'Mentor Sixtyeight', 'Mentor Sixtyfour', 'Mentor Sixtyone', 'Mentor Sixtythree', 'Mentor Sixtytwo' ), static function ( $name ) use ( $html ) { return false !== strpos( $html, $name ); } ) );
}

act_as( 90 );
$_GET = array();
ck( 'M8: the list an Administrator may open leaves out 65 and 62', array_map( 'user_id_of', call_private( 'WPCPM_Mentors_Dashboard', 'openable_mentors' ) ), array( 68, 64, 61 ) );
ck( 'M8: an Administrator who asks for nobody lands on the first mentor the page opens, not on 65', user_id_of( call_private( 'WPCPM_Mentors_Dashboard', 'resolve_mentor', array( $admin, true ) ) ), 68 );
$_GET = array( 'wpcpm_mentor' => '65' );
ck( 'M8: one who asks for 65 by name is refused and is not handed 65', user_id_of( call_private( 'WPCPM_Mentors_Dashboard', 'resolve_mentor', array( $admin, true ) ) ), 68 );
$_GET = array( 'wpcpm_mentor' => '62' );
ck( 'M8: one who asks for 62 by name is not handed 62', user_id_of( call_private( 'WPCPM_Mentors_Dashboard', 'resolve_mentor', array( $admin, true ) ) ), 68 );
$_GET = array();
ck( 'M8: the switcher lists the mentors the page opens and neither 65 nor 62', switcher_names( $GLOBALS['users'][61] ), array( 'Mentor Sixtyeight', 'Mentor Sixtyfour', 'Mentor Sixtyone' ) );

site( false );
ck( 'M8 off: the list is every holder of the role or the stamp, 65 and 62 included, as it was', array_map( 'user_id_of', call_private( 'WPCPM_Mentors_Dashboard', 'openable_mentors' ) ), array( 65, 64, 61, 63, 62 ) );
ck( 'M8 off: the fallback lands on the first of them', user_id_of( call_private( 'WPCPM_Mentors_Dashboard', 'resolve_mentor', array( $admin, true ) ) ), 65 );
ck( 'M8 off: the switcher lists them all', switcher_names( $GLOBALS['users'][61] ), array( 'Aaron Inactive', 'Mentor Sixtyfour', 'Mentor Sixtyone', 'Mentor Sixtythree', 'Mentor Sixtytwo' ) );
site( true );
act_as( 0 );

// ---- Frozen -----------------------------------------------------------------------------------

echo "=== Frozen: a reader answers the same ===\n";

$free_student = array();
$free_mentor  = array();

foreach ( $student_gates as $gate ) {
	foreach ( $student_accounts as $id ) {
		$free_student[ $gate . ':' . $id ] = ask_student( $gate, $id );
	}
}
foreach ( $mentor_gates as $gate ) {
	foreach ( $mentor_accounts as $id ) {
		$free_mentor[ $gate . ':' . $id ] = ask_mentor( $gate, $id );
	}
}
$free_active = array( WPCPM_Mentors_Dashboard::is_active_mentor( 61 ), WPCPM_Mentors_Dashboard::is_active_mentor( 62 ), WPCPM_Mentors_Dashboard::is_active_mentor( 64 ) );

$GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] = array( 'since' => 1764000000, 'until' => 1764003600, 'by' => 90 );

$frozen_student = array();
$frozen_mentor  = array();

foreach ( $student_gates as $gate ) {
	foreach ( $student_accounts as $id ) {
		$frozen_student[ $gate . ':' . $id ] = ask_student( $gate, $id );
	}
}
foreach ( $mentor_gates as $gate ) {
	foreach ( $mentor_accounts as $id ) {
		$frozen_mentor[ $gate . ':' . $id ] = ask_mentor( $gate, $id );
	}
}

ck( 'frozen: the record is frozen in this check', WPCPM_People_Freeze::holds(), true );
ck( 'frozen: every student gate answers as not frozen', $frozen_student, $free_student );
ck( 'frozen: every mentor gate answers as not frozen', $frozen_mentor, $free_mentor );
ck( 'frozen: is_active_mentor() answers as not frozen', array( WPCPM_Mentors_Dashboard::is_active_mentor( 61 ), WPCPM_Mentors_Dashboard::is_active_mentor( 62 ), WPCPM_Mentors_Dashboard::is_active_mentor( 64 ) ), $free_active );
ck( 'frozen: the answers are the record\'s, not an empty set', array( $frozen_student['S1:55'], $frozen_student['S1:53'], $frozen_mentor['M1:64'], $frozen_mentor['M1:62'] ), array( true, false, true, false ) );

unset( $GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] );

// ---- The two rules no row uses yet ---------------------------------------------------------------

echo "=== A row that says role or record ===\n";

site( true );

$gates_source = is_file( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-gates.php' ) ? (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-gates.php' ) : '';
$variant      = str_replace(
	array( 'final class WPCPM_People_Gates {', "'S1'  => 'card',", "'S2'  => 'card',", "'M1'  => 'mentor',", "'M2'  => 'mentor',", "'M3'  => 'mentor',", "'M3'  => 'role'," ),
	array( 'final class WPCPM_People_Gates_Variant {', "'S1'  => 'role',", "'S2'  => 'record',", "'M1'  => 'role',", "'M2'  => 'record',", "'M3'  => 'mentor',", "'M3'  => 'role'," ),
	$gates_source
);

ck( 'the class is rewritten for the check: one row of each rule', array( false !== strpos( $variant, "'S1'  => 'role'," ), false !== strpos( $variant, "'S2'  => 'record'," ), false !== strpos( $variant, "'M1'  => 'role'," ) ), array( true, true, true ) );

if ( '' !== $gates_source && ! class_exists( 'WPCPM_People_Gates_Variant', false ) ) {
	eval( '?>' . $variant ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- The suite's own copy of the class, under another name.
}

$variant_call = static function ( $method, ...$args ) {
	return class_exists( 'WPCPM_People_Gates_Variant', false ) ? WPCPM_People_Gates_Variant::$method( ...$args ) : null;
};

ck( 'a row that says role: rule() gives role', $variant_call( 'rule', 'S1' ), 'role' );
ck( 'a row that says role: the record decides nothing there, so the gate asks the old function', $variant_call( 'decides', 'S1' ), false );
ck( 'a row that says role: a mentor row too', array( $variant_call( 'rule', 'M1' ), $variant_call( 'decides', 'M1' ) ), array( 'role', false ) );
ck( 'a row that says role: the reader answers nothing for it', array( $variant_call( 'student', 'S1', 51 ), $variant_call( 'mentor', 'M1', 61 ) ), array( false, false ) );
ck( 'a row that says record: rule() gives record and the record decides', array( $variant_call( 'rule', 'S2' ), $variant_call( 'decides', 'S2' ) ), array( 'record', true ) );
ck(
	'a row that says record: a current or Graduated enrollment counts, a dropped out one and an account with no enrollment do not',
	array( $variant_call( 'student', 'S2', 51 ), $variant_call( 'student', 'S2', 55 ), $variant_call( 'student', 'S2', 52 ), $variant_call( 'student', 'S2', 54 ) ),
	array( true, true, false, false )
);
ck( 'a row that says record: the card row beside it still counts the dropped out one', $variant_call( 'student', 'S3', 52 ), true );
ck( 'a mentor row that says record answers nothing: only the mentor rule is a mentor\'s', array( $variant_call( 'rule', 'M2' ), $variant_call( 'decides', 'M2' ), $variant_call( 'mentor', 'M2', 61 ) ), array( 'record', true, false ) );
ck( 'the rows of the class itself are unchanged by the check', array( gates( 'rule', 'S1' ), gates( 'rule', 'S2' ), gates( 'rule', 'M1' ) ), array( 'card', 'card', 'mentor' ) );

site( false );
ck( 'a row that says record decides nothing with the setting off', $variant_call( 'decides', 'S2' ), false );
site( true );

// ---- What the page says to an account with no card (1.123.160) ----------------------------------

echo "=== The Student Report Card of an account with no card ===\n";

function shortcode_atts( $pairs, $atts, $shortcode = '' ) { return array_merge( $pairs, (array) $atts ); }
function is_user_logged_in() { return get_current_user_id() > 0; }
function wp_enqueue_style() {}
function wp_kses( $html, $allowed ) { return strip_tags( $html, '<' . implode( '><', array_keys( $allowed ) ) . '>' ); }
function wp_hash( $data ) { return md5( 'gates' . $data ); }
function wp_timezone() { return new DateTimeZone( 'UTC' ); }
function wp_date( $format, $time = null, $zone = null ) { return gmdate( $format, $time ); }
function get_post_time( $format, $gmt, $post ) { return strtotime( get_post( $post )->post_date_gmt . ' UTC' ); }

/** The history of an enrollment, from a list the checks fill. */
class WPCPM_Institution_Audit {
	public static function entries_for_enrollment( $key, $limit = 50, $every = false ) {
		return isset( $GLOBALS['history'][ $key ] ) ? $GLOBALS['history'][ $key ] : array();
	}
}

/** The page's frame, left out: the notice as it is handed in. */
class WPCPM_Dashboard_Frame {
	public static function notice( $page, $title, $notice ) { return $notice; }
}

require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-registration.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-registration-form.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-administrators-cards.php';

$GLOBALS['history']              = array();
$GLOBALS['opts']['date_format']  = 'j F Y';
$GLOBALS['users'][71]            = new WP_User( 71, 'Sam Example', 'sam.71@example.org', array( 'subscriber' ) );
$GLOBALS['users'][72]            = new WP_User( 72, 'Sam Example', 'other.72@example.org', array( 'subscriber' ) );

/** The registration form's page, published, and whether the form takes registrations. */
function registration_form( $open ) {
	$page              = new WP_Post();
	$page->ID          = 703;
	$page->post_type   = 'page';
	$page->post_status = 'publish';

	$GLOBALS['posts'][703] = $page;
	$GLOBALS['opts'][ WPCPM_Student_Registration_Form::OPT_PAGE ] = 703;
	$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['student_registrations_enabled'] = $open;
}

/** A post made on a day. */
function dated( $post_id, $day ) {
	$GLOBALS['posts'][ $post_id ]->post_date_gmt = $day . ' 09:00:00';

	return $post_id;
}

/** A registration of an address, in a state. */
function registered( $address, $state, $day, array $more = array() ) {
	return dated(
		rec_post(
			WPCPM_Student_Registration::POST_TYPE,
			'private',
			'Sam Example',
			0,
			$more + array(
				WPCPM_Student_Registration::META_EMAIL => WPCPM_Student_Registration::email_hash( $address ),
				WPCPM_Student_Registration::META_STATE => $state,
			)
		),
		$day
	);
}

/** Take posts out again. */
function gone( ...$ids ) {
	foreach ( $ids as $id ) {
		unset( $GLOBALS['posts'][ $id ], $GLOBALS['pmeta'][ $id ] );
	}
	posts_changed();
}

/** What the page says to an account, as one line of words. */
function page_words( $id ) {
	act_as( $id );
	$words = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( strip_tags( WPCPM_Students_Dashboard::render() ), ENT_QUOTES ) ) );
	act_as( 0 );

	return $words;
}

site( true );
registration_form( true );
$GLOBALS['manage'] = array( 90 );

$is_in   = 'Your registration for the WordPress Credits Program is in.';
$next    = ' An Administrator looks at it next, and after that you get an email. If you have a question, write to education@wordpressfoundation.org.';
$no_card = 'This page is for program students. Your account is not linked to a student record. To join the program, fill in the student registration form. If you think this is wrong, write to education@wordpressfoundation.org.';

// 53 is the author of an enrollment at Waiting for a decision.
foreach ( WPCPM_Enrollments::by_person( 53 ) as $post_id ) {
	dated( $post_id, '2026-12-28' );
}
ck( 'an account whose own enrollment waits for a decision reads that it is in and since when, what comes next, and whom to write to', page_words( 53 ), $is_in . ' We received it on 28 December 2026.' . $next );

act_as( 53 );
ck( '   and the address is a link to write to', false !== strpos( WPCPM_Students_Dashboard::render(), '<a href="mailto:education@wordpressfoundation.org">education@wordpressfoundation.org</a>' ), true );
act_as( 0 );

ck( 'an account with no registration keeps the sentence, with the way in and the address', page_words( 71 ), $no_card );

act_as( 71 );
ck( '   and the way in is a link to the form', false !== strpos( WPCPM_Students_Dashboard::render(), '<a href="https://example.test/page-703/">student registration form</a>' ), true );
act_as( 0 );

registration_form( false );
ck( '   while no registration is taken, the address alone', page_words( 71 ), str_replace( ' To join the program, fill in the student registration form.', '', $no_card ) );
registration_form( true );

// Held by its address alone, as every registration of the form is until an Administrator enrolls the student.
$held = array( 'key' => 'enrWAITSADDRESS71', 'name' => 'Sam Example', 'email' => 'sam.71@example.org', 'status' => '', 'state' => 'registered', 'current' => '1' );
$one  = dated( rec_enrollment( 0, $held ), '2026-12-29' );
ck( 'an enrollment held by the account\'s own address counts, with no account on it yet', page_words( 71 ), $is_in . ' We received it on 29 December 2026.' . $next );
ck( '   and somebody of the same name with another address is told nothing of it', page_words( 72 ), $no_card );

// The switch made it: its post's day is the switch's, and the registration knows the person's.
$GLOBALS['history']['enrWAITSADDRESS71'] = array( array( 'kind' => 'enrollment_changed', 'time' => 1, 'data' => array( 'made' => 'switch' ) ) );
ck( 'one the switch made, its registration gone: in, with no day, since the site does not know it', page_words( 71 ), $is_in . $next );
$two = registered( 'Sam.71@example.org', 'written', '2026-12-20', array( WPCPM_Student_Registration::META_OUTCOME => array( 'enrollment' => 'enrWAITSADDRESS71' ) ) );
ck( '   and with its registration there, the day of the registration', page_words( 71 ), $is_in . ' We received it on 20 December 2026.' . $next );
gone( $one );
ck( 'a registration that was made into an enrollment says nothing by itself', page_words( 71 ), $no_card );
gone( $two );

$one = dated( rec_enrollment( 0, array( 'state' => 'not_moving_forward', 'closed_from' => 'registered', 'current' => '' ) + $held ), '2026-12-29' );
ck( 'a registration that was not continued is not described as waiting', page_words( 71 ), $no_card );
gone( $one );

$one = dated( rec_enrollment( 0, array( 'state' => 'spam', 'closed_from' => 'registered', 'current' => '' ) + $held ), '2026-12-29' );
ck( '   nor one marked as spam', page_words( 71 ), $no_card );
gone( $one );

// A registration whose address is confirmed and that is not an enrollment yet.
foreach ( array( 'waiting', 'failed' ) as $state ) {
	$one = registered( 'sam.71@example.org', $state, '2026-12-27', array( WPCPM_Student_Registration::META_CONFIRMED => strtotime( '2026-12-30 10:00:00 UTC' ) ) );
	ck( 'a registration at "' . $state . '" is in, since its address was confirmed', page_words( 71 ), $is_in . ' We received it on 30 December 2026.' . $next );
	gone( $one );
}
foreach ( array( 'unconfirmed', 'spam', 'already', 'account' ) as $state ) {
	$one = registered( 'sam.71@example.org', $state, '2026-12-27' );
	ck( 'a registration at "' . $state . '" is not described as waiting', page_words( 71 ), $no_card );
	gone( $one );
}

$one = registered( 'sam.71@example.org', 'waiting', '2026-12-27' );
site( false );
registration_form( true );
ck( 'with the setting off a waiting registration is in, by the day it was sent', page_words( 71 ), $is_in . ' We received it on 27 December 2026.' . $next );
gone( $one );
record_reads_since();
ck( '   and the enrollments are not read', array( page_words( 53 ), array_filter( $GLOBALS['pqueries'], static function ( $query ) { return isset( $query['post_type'] ) && WPCPM_Enrollments::POST_TYPE === $query['post_type']; } ) ), array( $no_card, array() ) );
site( true );

echo "=== The Mentor Report Card of an account that is no active mentor ===\n";

foreach ( array( 'wp_enqueue_script', 'wp_script_is', 'wp_register_script', 'wp_localize_script', 'rest_url', 'esc_url_raw', 'wp_create_nonce' ) as $loader ) {
	if ( ! function_exists( $loader ) ) {
		eval( 'function ' . $loader . '() { return ""; }' );
	}
}

/** What the Mentor Report Card says to an account, as one line of words. */
function mentor_page_words( $id ) {
	act_as( $id );
	$words = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( strip_tags( WPCPM_Mentors_Dashboard::render( array() ) ), ENT_QUOTES ) ) );
	act_as( 0 );

	return $words;
}

ck( 'a former mentor reads that the account is not active and whom to write to, whether the role is still held or not',
	array( mentor_page_words( 65 ), mentor_page_words( 62 ) ),
	array_fill( 0, 2, 'Your mentor account is not active. If you think this is wrong, write to education@wordpressfoundation.org.' ) );
ck( 'an account that never mentored reads whose page this is', mentor_page_words( 52 ), 'This page is for program mentors. Your account does not hold the Mentor role.' );

// ---- The loader line ---------------------------------------------------------------------------

echo "=== The class stands alone ===\n";

$source = '';

if ( is_file( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-gates.php' ) ) {
	foreach ( token_get_all( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-gates.php' ) ) as $token ) {
		if ( is_array( $token ) && in_array( $token[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) {
			continue;
		}
		$source .= is_array( $token ) ? $token[1] : $token;
	}
}

ck( 'the class asks no mode of its own in student() and mentor()', 1 === substr_count( $source, 'on_site()' ), true );
ck( 'the class does not call the old functions', false === strpos( $source, 'Students_Dashboard::is_student' ) && false === strpos( $source, 'Mentors_Dashboard::is_mentor' ), true );

echo "\n" . ( $total - $fails ) . ' of ' . $total . " checks passed.\n";

exit( $fails > 0 ? 1 : 0 );
