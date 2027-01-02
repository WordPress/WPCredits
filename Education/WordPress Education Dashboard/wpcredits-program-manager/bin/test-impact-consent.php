<?php
/**
 * A graduate's own yes to being shown on the Student Impact page (`WPCPM_Impact_Consent`): the box on the Student
 * Report Card, the press, what is kept and what the history says, the privacy tools, and what the public page is then
 * answered (`wpcpm_graduates_shown`).
 *
 * What is pinned here and why:
 *
 * - **Nobody is shown who did not agree in their own account.** The box is off until the graduate ticks it. The yes is
 *   the graduate's alone: an Administrator, a mentor, a school's representative, another student and a visitor are
 *   each refused, with nothing written, whatever account number the post names and whatever nonce it carries.
 * - **An Administrator may only take a graduate off**, after a question, since they cannot put them back.
 * - **Who sees the box**: an account with an enrollment at Graduated, and an Administrator on that graduate's card.
 *   A student before graduation, a mentor and a school never do.
 * - **What is kept** is one key on the account: the time of the yes and the WordPress.org username it was given for;
 *   unticking removes it. Each press that changes something leaves one line in the enrollment's history, with who made
 *   it. A yes whose line cannot be written is not kept; a no always is, line or not. The card and the history say
 *   what is kept after the press, never what was asked.
 * - **Nobody is shown through somebody else's yes**: a yes holds for its own username only, and none is taken while
 *   another person's enrollment holds that username.
 * - **An untick is answered at once**: the very next answer to the public page has nothing of the person.
 *
 * The enrollments, the graduates, the history, the flash, the request and the parts are the real classes. Every name
 * and address is invented.
 *
 * Run from the plugin root:  php bin/test-impact-consent.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/all-post-meta.php';

// ---- The stand-in site ----------------------------------------------------------------------

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/' );
define( 'WPCPM_VERSION', 'test' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WEEK_IN_SECONDS', 604800 );

$GLOBALS['opts']          = array();
$GLOBALS['umeta']         = array();
$GLOBALS['users']         = array();
$GLOBALS['posts']         = array();
$GLOBALS['pmeta']         = array();
$GLOBALS['pages']         = array();
$GLOBALS['post_statuses'] = array();
$GLOBALS['filters']       = array();
$GLOBALS['actions']       = array();
$GLOBALS['writes']        = array(); // Every write of an account's or a post's, by name.
$GLOBALS['mails']         = array();
$GLOBALS['caps']          = array();
$GLOBALS['uid']           = 0;
$GLOBALS['next_id']       = 1000;
$GLOBALS['insert_fails']  = false;
$GLOBALS['purged']        = array(); // Every post whose kept copies were let go of.
$GLOBALS['meta_fails']    = ''; // 'update' or 'delete': the database refuses that write of the yes.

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

class WP_Post {
	public $ID           = 0;
	public $post_type    = 'post';
	public $post_status  = 'draft';
	public $post_title   = '';
	public $post_name    = '';
	public $post_content = '';
	public $post_date_gmt = '2026-12-31 12:00:00';
	public $post_author  = '0';
}

/** What a redirect or a refusal ends the request with. */
class WPCPM_Test_End extends Exception {
	public $title = '';
}

function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; }
function _x( $s, $c, $d = null ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_url( $s ) { return esc_html( $s ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function esc_attr__( $s, $d = null ) { return esc_html( $s ); }
function sanitize_text_field( $s ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $s ) ) ); }
function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_html_class( $s ) { return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $s ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function wp_unslash( $v ) { return is_array( $v ) ? array_map( 'wp_unslash', $v ) : ( is_string( $v ) ? stripslashes( $v ) : $v ); }
function wp_slash( $v ) { return is_array( $v ) ? array_map( 'wp_slash', $v ) : ( is_string( $v ) ? addslashes( $v ) : $v ); }
function absint( $v ) { return abs( (int) $v ); }
function remove_accents( $s ) { return (string) $s; }
function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); }
function untrailingslashit( $s ) { return rtrim( (string) $s, '/' ); }
function wp_parse_url( $url, $part = -1 ) { return parse_url( (string) $url, $part ); }
function is_email( $s ) { return false !== strpos( (string) $s, chr( 64 ) ); }
function is_admin() { return false; }
function is_multisite() { return false; }
function determine_locale() { return 'en_US'; }
function get_locale() { return 'en_US'; }
function wp_date( $format, $time = null ) { return gmdate( $format, null === $time ? time() : (int) $time ); }
function date_i18n( $format, $time = null ) { return gmdate( $format, null === $time ? time() : (int) $time ); }
function mysql2date( $format, $date ) { return gmdate( $format, (int) strtotime( $date . ' UTC' ) ); }
function home_url( $path = '' ) { return 'https://example.test' . $path; }
function admin_url( $path = '' ) { return 'https://example.test/wp-admin/' . $path; }
function get_avatar_url( $who, $args = array() ) { return 'https://example.test/avatar.png'; }
function wp_get_referer() { return false; }
function add_query_arg( ...$args ) {
	$url  = is_array( $args[0] ) ? $args[1] : $args[2];
	$add  = is_array( $args[0] ) ? $args[0] : array( $args[0] => $args[1] );
	$bits = array();
	foreach ( $add as $name => $value ) {
		$bits[] = $name . '=' . $value;
	}
	return array() === $bits ? $url : $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . implode( '&', $bits );
}

function add_filter( $tag, $callback, $priority = 10, $args = 1 ) { $GLOBALS['filters'][ $tag ][] = array( $callback, $args ); return true; }
function add_action( $tag, $callback = null, $priority = 10, $args = 1 ) { $GLOBALS['actions'][ $tag ][] = array( $callback, $args ); return true; }
function apply_filters( $tag, $value, ...$more ) {
	foreach ( isset( $GLOBALS['filters'][ $tag ] ) ? $GLOBALS['filters'][ $tag ] : array() as $listener ) {
		$value = call_user_func_array( $listener[0], array_slice( array_merge( array( $value ), $more ), 0, $listener[1] ) );
	}
	return $value;
}
function do_action( $tag, ...$args ) {
	foreach ( isset( $GLOBALS['actions'][ $tag ] ) ? $GLOBALS['actions'][ $tag ] : array() as $listener ) {
		call_user_func_array( $listener[0], array_slice( $args, 0, $listener[1] ) );
	}
}
function add_shortcode() {}
function wp_mail( $to ) { $GLOBALS['mails'][] = $to; return true; }

function get_option( $key, $fallback = false ) {
	if ( 'date_format' === $key ) {
		return 'j F Y';
	}
	return array_key_exists( $key, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $key ] : $fallback;
}
function update_option( $key, $value, $autoload = null ) { $GLOBALS['opts'][ $key ] = $value; return true; }
function get_transient( $name ) { return false; }
function wp_cache_get_last_changed( $group ) { return '0.' . $GLOBALS['next_id']; }

function get_user_meta( $id, $key = '', $single = false ) {
	$value = isset( $GLOBALS['umeta'][ (int) $id ][ $key ] ) ? $GLOBALS['umeta'][ (int) $id ][ $key ] : null;
	if ( null === $value ) {
		return $single ? '' : array();
	}
	return $single ? $value : array( $value );
}
function update_user_meta( $id, $key, $value ) {
	if ( 'update' === $GLOBALS['meta_fails'] && 'wpcpm_impact_shown' === $key ) {
		return false;
	}
	$GLOBALS['writes'][]                    = array( 'update_user_meta', (int) $id, $key );
	$GLOBALS['umeta'][ (int) $id ][ $key ] = is_int( $value ) ? (string) $value : wp_unslash( $value );
	return true;
}
function delete_user_meta( $id, $key ) {
	if ( 'delete' === $GLOBALS['meta_fails'] && 'wpcpm_impact_shown' === $key ) {
		return false;
	}
	$GLOBALS['writes'][] = array( 'delete_user_meta', (int) $id, $key );
	$had                 = isset( $GLOBALS['umeta'][ (int) $id ][ $key ] );
	unset( $GLOBALS['umeta'][ (int) $id ][ $key ] );
	return $had;
}
function get_userdata( $id ) { return isset( $GLOBALS['users'][ (int) $id ] ) ? $GLOBALS['users'][ (int) $id ] : false; }
function get_user_by( $field, $value ) {
	foreach ( $GLOBALS['users'] as $user ) {
		// The database matches an address without regard to letter case.
		if ( ( 'id' === strtolower( $field ) && $user->ID === (int) $value ) || ( 'email' === $field && 0 === strcasecmp( $user->user_email, (string) $value ) ) ) {
			return $user;
		}
	}
	return false;
}
function wp_get_current_user() { return get_userdata( $GLOBALS['uid'] ) ? get_userdata( $GLOBALS['uid'] ) : new WP_User( 0 ); }
function get_current_user_id() { return (int) $GLOBALS['uid']; }
function user_can( $user, $cap ) {
	$id = is_object( $user ) ? (int) $user->ID : (int) $user;
	return in_array( $cap, isset( $GLOBALS['caps'][ $id ] ) ? $GLOBALS['caps'][ $id ] : array(), true );
}
function current_user_can( $cap ) { return user_can( $GLOBALS['uid'], $cap ); }
function get_users( $args = array() ) {
	$found = array();
	foreach ( $GLOBALS['users'] as $user ) {
		$meta = isset( $GLOBALS['umeta'][ $user->ID ] ) ? $GLOBALS['umeta'][ $user->ID ] : array();
		if ( isset( $args['meta_query'][0]['key'] ) && ! array_key_exists( $args['meta_query'][0]['key'], $meta ) ) {
			continue;
		}
		$found[] = (object) array( 'ID' => (string) $user->ID );
	}
	return $found;
}

/** A nonce of the signed-in account for one action, as core's: another account's, or another action's, never passes. */
function wp_create_nonce( $action = -1 ) { return 'n' . substr( md5( $GLOBALS['uid'] . '|' . $action ), 0, 9 ); }
function wp_verify_nonce( $nonce, $action = -1 ) { return wp_create_nonce( $action ) === $nonce ? 1 : false; }
function wp_nonce_field( $action = -1, $name = '_wpnonce', $referer = true, $display = true ) {
	$field = '<input type="hidden" name="' . $name . '" value="' . wp_create_nonce( $action ) . '" />';
	if ( $display ) {
		echo $field;
	}
	return $field;
}
function wp_referer_field( $display = true ) { return ''; }
function wp_nonce_ays( $action ) { throw new WPCPM_Test_End( 'expired', 403 ); }
function check_admin_referer( $action = -1, $name = '_wpnonce' ) {
	if ( ! wp_verify_nonce( isset( $_REQUEST[ $name ] ) ? $_REQUEST[ $name ] : '', $action ) ) {
		wp_nonce_ays( $action );
	}
	return 1;
}
function wp_die( $message = '', $title = '', $args = array() ) {
	$end        = new WPCPM_Test_End( (string) $message, isset( $args['response'] ) ? (int) $args['response'] : 500 );
	$end->title = $title;
	throw $end;
}
function wp_safe_redirect( $url ) { throw new WPCPM_Test_End( (string) $url, 302 ); }

function register_post_type( $type, $args = array() ) {}
function register_post_status( $status, $args = array() ) { $GLOBALS['post_statuses'][ $status ] = $args; }
function update_meta_cache( $type, $ids ) {}
function _prime_post_caches( $ids, $update_term_cache = true, $update_meta_cache = true ) {}
function get_post( $id ) { return is_object( $id ) ? $id : ( isset( $GLOBALS['posts'][ (int) $id ] ) ? $GLOBALS['posts'][ (int) $id ] : null ); }
function get_post_status( $id ) { $post = get_post( $id ); return $post ? $post->post_status : false; }
function get_post_time( $format, $gmt, $post ) { return strtotime( get_post( $post )->post_date_gmt . ' UTC' ); }
function get_permalink( $post ) { $post = get_post( $post ); return $post ? 'https://example.test/' . $post->post_name . '/' : false; }
function get_page_by_path( $path ) {
	foreach ( $GLOBALS['posts'] as $post ) {
		if ( 'page' === $post->post_type && $path === $post->post_name ) {
			return $post;
		}
	}
	return null;
}
function get_post_meta( $id, $key = '', $single = false ) {
	if ( '' === $key ) { return wpcpm_test_all_meta( $id ); }
	$rows = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $key ] : array();
	$rows = array_map( static function ( $value ) { return is_array( $value ) ? $value : (string) $value; }, $rows );
	if ( $single ) {
		return array() === $rows ? '' : $rows[0];
	}
	return $rows;
}
function update_post_meta( $id, $key, $value ) {
	$GLOBALS['writes'][]                   = array( 'update_post_meta', (int) $id, $key );
	$GLOBALS['pmeta'][ (int) $id ][ $key ] = array( wp_unslash( $value ) );
	return true;
}
function wp_insert_post( $post, $wp_error = false ) {
	$GLOBALS['writes'][] = array( 'wp_insert_post', 0, $post['post_type'] );
	if ( $GLOBALS['insert_fails'] ) {
		return new WP_Error( 'db_insert_error', 'refused' );
	}
	$row = new WP_Post();
	foreach ( wp_unslash( $post ) as $field => $value ) {
		$row->$field = $value;
	}
	$row->ID                          = $GLOBALS['next_id']++;
	$GLOBALS['posts'][ $row->ID ] = $row;
	return $row->ID;
}
function wp_update_post( $post, $wp_error = false ) {
	foreach ( wp_unslash( $post ) as $field => $value ) {
		$GLOBALS['posts'][ (int) $post['ID'] ]->$field = $value;
	}
	return (int) $post['ID'];
}
function clean_post_cache( $id ) { $GLOBALS['purged'][] = (int) $id; }
function wp_delete_post( $id ) { unset( $GLOBALS['posts'][ (int) $id ], $GLOBALS['pmeta'][ (int) $id ] ); return true; }
function get_posts( $args = array() ) {
	$known = array_merge( array( 'publish', 'draft', 'pending', 'private', 'trash' ), array_keys( $GLOBALS['post_statuses'] ) );
	$out   = array();
	foreach ( $GLOBALS['posts'] as $post ) {
		if ( isset( $args['post_type'] ) && $post->post_type !== $args['post_type'] ) {
			continue;
		}
		if ( ! in_array( $post->post_status, array_intersect( (array) ( isset( $args['post_status'] ) ? $args['post_status'] : 'publish' ), $known ), true ) ) {
			continue;
		}
		if ( ! empty( $args['author__in'] ) && ! in_array( (int) $post->post_author, array_map( 'intval', (array) $args['author__in'] ), true ) ) {
			continue;
		}
		if ( ! empty( $args['author'] ) && (int) $post->post_author !== (int) $args['author'] ) {
			continue;
		}
		// The database compares without regard to letter case; `IN` asks for any of a list.
		if ( isset( $args['meta_key'] ) && ! in_array( strtolower( (string) get_post_meta( $post->ID, $args['meta_key'], true ) ), array_map( 'strtolower', (array) $args['meta_value'] ), true ) ) {
			continue;
		}
		$out[] = $post;
	}
	usort( $out, static function ( $a, $b ) { return $a->ID - $b->ID; } );
	// The history asks for its rows newest first.
	if ( WPCPM_Institution_Audit::POST_TYPE === $args['post_type'] ) {
		$out = array_reverse( $out );
	}
	return isset( $args['fields'] ) && 'ids' === $args['fields'] ? array_map( static function ( $post ) { return $post->ID; }, $out ) : $out;
}

require_once __DIR__ . '/stubs/compiled-seeds.php';
foreach ( array( 'roles', 'settings', 'airtable', 'roster-index', 'dashboards', 'request', 'flash', 'dates', 'language', 'icons', 'form-errors', 'ui', 'dashboard-card', 'contribution-teams', 'program', 'wporg-profile', 'report-card-frame' ) as $file ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-' . $file . '.php';
}
foreach ( array( 'mentors-sync', 'students-sync', 'students-dashboard', 'mentors-dashboard', 'enrollment-states', 'people-keys', 'enrollments', 'mentor-records', 'people-views', 'people', 'people-move-card', 'people-freeze', 'institution-audit', 'student-registration-form', 'student-report-form', 'impact-consent', 'graduates' ) as $file ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-' . $file . '.php';
}

WPCPM_Enrollments::register_post_status();

$fails = 0;
$total = 0;

/** Assert and report. */
function ck( $label, $got, $want ) {
	global $fails, $total;
	++$total;
	if ( $got === $want ) {
		echo 'ok   ' . $label . "\n";
		return;
	}
	++$fails;
	echo 'FAIL ' . $label . "\n       expected: " . var_export( $want, true ) . "\n       actual:   " . var_export( $got, true ) . "\n";
}

// ---- The people -----------------------------------------------------------------------------

/** Put an enrollment straight into the stand-in's tables. */
function enrollment( $author, array $fields, $status = 'private' ) {
	$post              = new WP_Post();
	$post->ID          = $GLOBALS['next_id']++;
	$post->post_type   = WPCPM_Enrollments::POST_TYPE;
	$post->post_status = $status;
	$post->post_title  = $fields['key'];
	$post->post_author = (string) (int) $author;

	$GLOBALS['posts'][ $post->ID ] = $post;
	foreach ( $fields as $field => $value ) {
		$GLOBALS['pmeta'][ $post->ID ][ WPCPM_Enrollments::FIELDS[ $field ] ] = array( $value );
	}
	return $post->ID;
}

const GRADUATE = 11;
const TWO      = 12;
const NO_NAME  = 13;
const ENROLLED = 14;
const PENDING  = 15;
const MENTOR   = 16;
const SCHOOL   = 17;
const ADMIN    = 18;
const REMOVED  = 19;
const NOT_ASKED = 20;
const TWO_FORMS = 21;

foreach ( array(
	GRADUATE => array( 'Ada Example', 'wpcpm_student' ),
	TWO      => array( 'Tove Example', 'wpcpm_student' ),
	NO_NAME  => array( 'Nils Example', 'wpcpm_student' ),
	ENROLLED => array( 'Enid Example', 'wpcpm_student' ),
	PENDING  => array( 'Pia Example', 'wpcpm_student' ),
	MENTOR   => array( 'Max Example', 'wpcpm_mentor' ),
	SCHOOL   => array( 'Sol Example', 'wpcpm_institution' ),
	ADMIN    => array( 'Admin Example', 'administrator' ),
	REMOVED  => array( 'Remi Example', 'wpcpm_student' ),
	NOT_ASKED => array( 'Una Example', 'wpcpm_student' ),
	TWO_FORMS => array( 'Dua Example', 'wpcpm_student' ),
) as $id => $who ) {
	$GLOBALS['users'][ $id ] = new WP_User( $id, $who[0], strtolower( explode( ' ', $who[0] )[0] ) . '@example.org', array( $who[1] ) );
}
$GLOBALS['caps'][ ADMIN ] = array( WPCPM_Roles::CAP_MANAGE );

$e_ada = enrollment( GRADUATE, array( 'key' => 'recEXAMPLEADA0001', 'name' => 'Ada Example', 'email' => 'ada@example.org', 'username' => 'adaexample', 'state' => 'graduated', 'answers' => array( 'Main Contribution Team' => 'Core' ) ) );
enrollment( TWO, array( 'key' => 'recEXAMPLETOVE001', 'name' => 'Tove Example', 'email' => 'tove@example.org', 'username' => 'toveexample', 'state' => 'graduated' ) );
enrollment( TWO, array( 'key' => 'recEXAMPLETOVE002', 'name' => 'Tove Example', 'email' => 'tove@example.org', 'username' => 'toveexample', 'state' => 'enrolled' ) );
enrollment( NO_NAME, array( 'key' => 'recEXAMPLENILS001', 'name' => 'Nils Example', 'email' => 'nils@example.org', 'username' => '', 'state' => 'graduated', 'track' => '150h' ) );
enrollment( NOT_ASKED, array( 'key' => 'recEXAMPLEUNA0001', 'name' => 'Una Example', 'email' => 'una@example.org', 'username' => '', 'state' => 'graduated', 'track' => 'design' ) );
enrollment( TWO_FORMS, array( 'key' => 'recEXAMPLEDUA0001', 'name' => 'Dua Example', 'email' => 'dua@example.org', 'username' => '', 'state' => 'graduated', 'track' => '150h' ) );
enrollment( TWO_FORMS, array( 'key' => 'recEXAMPLEDUA0002', 'name' => 'Dua Example', 'email' => 'dua@example.org', 'username' => 'duaexample', 'state' => 'enrolled', 'current' => '1', 'track' => '150h' ) );
enrollment( ENROLLED, array( 'key' => 'recEXAMPLEENID001', 'name' => 'Enid Example', 'email' => 'enid@example.org', 'username' => 'enidexample', 'state' => 'enrolled' ) );
enrollment( PENDING, array( 'key' => 'recEXAMPLEPIA0001', 'name' => 'Pia Example', 'email' => 'pia@example.org', 'username' => 'piaexample', 'state' => 'pending' ) );
enrollment( REMOVED, array( 'key' => 'recEXAMPLEREMI001', 'name' => 'Remi Example', 'email' => 'remi@example.org', 'username' => 'remiexample', 'state' => 'graduated' ), WPCPM_People_Keys::STATUS_REMOVED );

$card              = new WP_Post();
$card->ID          = 900;
$card->post_type   = 'page';
$card->post_status = 'publish';
$card->post_name   = 'student-dashboard';
$GLOBALS['posts'][900] = $card;
$GLOBALS['opts'][ WPCPM_Students_Dashboard::OPT_PAGE ] = 900;

$impact              = new WP_Post();
$impact->ID          = 901;
$impact->post_type   = 'page';
$impact->post_status = 'publish';
$impact->post_name   = 'student-impact';
$GLOBALS['posts'][901] = $impact;

/** Turn the site's record on or off. */
function on_site( $on ) { $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = array( 'people_on_site' => (bool) $on ); }
on_site( true );

/** A new request: what the flash read in the one before is forgotten. */
function next_request() {
	$taken = new ReflectionProperty( 'WPCPM_Flash', 'taken' );
	if ( PHP_VERSION_ID < 80100 ) {
		$taken->setAccessible( true );
	}
	$taken->setValue( null, array() );
}

/** The box as one account sees it on another's card. */
function box( $student, $viewer ) {
	next_request();
	$GLOBALS['uid'] = $viewer;
	ob_start();
	if ( method_exists( 'WPCPM_Impact_Consent', 'render' ) ) {
		WPCPM_Impact_Consent::render( get_userdata( $student ), $viewer ? get_userdata( $viewer ) : new WP_User( 0 ) );
	}
	return (string) ob_get_clean();
}

/**
 * A post of the form, as an account signed in sends it from a page drawn just before: how the request ended, as
 * `code text`.
 *
 * @param int         $viewer  Who posts; 0 for nobody signed in.
 * @param int         $student Whose account the post names.
 * @param bool        $tick    Whether the box is ticked.
 * @param array       $more    Other fields.
 * @param string|null $nonce   The nonce; the account's own for that student when not given.
 */
function press( $viewer, $student, $tick, array $more = array(), $nonce = null ) {
	next_request();
	$GLOBALS['uid']    = $viewer;
	$GLOBALS['writes'] = array();
	$_POST             = array_merge(
		array(
			'action'   => 'wpcpm_impact_consent',
			'student'  => (string) $student,
			'_wpnonce' => null === $nonce ? wp_create_nonce( 'wpcpm_impact_consent_' . $student ) : $nonce,

			'wpcpm_impact_username' => WPCPM_Graduates::account( (int) $student )['username'],
		),
		$tick ? array( 'wpcpm_impact_show' => '1' ) : array(),
		$more
	);
	$_REQUEST          = $_POST;

	try {
		if ( method_exists( 'WPCPM_Impact_Consent', 'handle' ) ) {
			WPCPM_Impact_Consent::handle();
		}
	} catch ( WPCPM_Test_End $end ) {
		return $end->getCode() . ' ' . $end->getMessage();
	}
	return 'no end';
}

/** Whether an account holds the yes. */
function holds( $id ) { return isset( $GLOBALS['umeta'][ $id ]['wpcpm_impact_shown'] ); }

/** Give an account a yes from the last day of 2026, as a press keeps it. */
function agreed( $id, $username ) {
	unset( $GLOBALS['umeta'][ $id ]['wpcpm_impact_before'] );
	$GLOBALS['umeta'][ $id ]['wpcpm_impact_shown'] = array( 'at' => 1798700000, 'username' => $username );
}

/** The username an account had agreed under before it changed: a note, never a yes. */
function noted( $id ) { return $GLOBALS['umeta'][ $id ]['wpcpm_impact_before'] ?? ''; }

/** The last line of an enrollment's history. */
function last_line( $key ) {
	$rows = history( $key );
	return end( $rows );
}

/** The words of a piece of markup, on one line. */
function said( $html ) { return trim( preg_replace( '/\s+/', ' ', html_entity_decode( strip_tags( str_replace( array( '<p', '<li' ), array( ' <p', ' <li' ), $html ) ), ENT_QUOTES ) ) ); }

/** Change a field of an enrollment, as the store does and says. */
function change( $post_id, $field, $to ) {
	$meta = WPCPM_Enrollments::FIELDS[ $field ];
	$from = get_post_meta( $post_id, $meta, true );

	$GLOBALS['pmeta'][ $post_id ][ $meta ] = array( $to );
	$key                                   = get_post_meta( $post_id, WPCPM_Enrollments::META_KEY, true );
	if ( 'state' === $field ) {
		do_action( 'wpcpm_enrollment_moved', $key, $from, $to, ADMIN );
	} else {
		do_action( 'wpcpm_enrollment_changed', $key, array( $field => array( 'from' => $from, 'to' => $to ) ), ADMIN );
	}
}

/** The history rows of an enrollment, oldest first: message, actor and ground. */
function history( $key ) {
	return array_map(
		static function ( $row ) { return array( $row['message'], (int) $row['actor'], $row['ground'] ); },
		array_reverse( array_values( array_filter( WPCPM_Institution_Audit::entries_for_enrollment( $key, 0 ), 'is_array' ) ) )
	);
}

/** Who the public page is told of. */
function shown() { return array_column( apply_filters( 'wpcpm_graduates_shown', null )['graduates'], 'username' ); }

/** The writes of the last press, but for the message shown after it. */
function writes() {
	return array_values( array_filter( $GLOBALS['writes'], static function ( $write ) { return 'wpcpm_flash' !== $write[2]; } ) );
}

// The report form of the 150-hour track asks for the WordPress.org profile, the design track's does not.
add_filter(
	'wpcpm_report_form_fields',
	static function ( $fields, $track ) { return '150h' === $track ? array( 'WordPress Profile' => array( 'type' => 'url' ) ) : array( 'Hours' => array( 'type' => 'number' ) ); },
	10,
	2
);

WPCPM_Graduates::init();
if ( method_exists( 'WPCPM_Impact_Consent', 'init' ) ) {
	WPCPM_Impact_Consent::init();
}

// ---- Who sees the box -------------------------------------------------------------------------

echo "=== Who sees the box ===\n";

$own = box( GRADUATE, GRADUATE );

ck( 'a graduate sees the box and its button on their own card', array( substr_count( $own, 'type="checkbox"' ), false !== strpos( $own, 'Show me on the Student Impact page' ), 1 === preg_match( '#<button type="submit"[^>]*>Save</button>#', $own ) ), array( 1, true, true ) );
ck( 'the box is off until they tick it', false !== strpos( $own, 'checked' ), false );
ck( 'a graduate with two programs, one still under way, sees it once', substr_count( box( TWO, TWO ), 'type="checkbox"' ), 1 );
ck( 'a student before graduation, one pending graduation, and one whose enrollment was removed see nothing', array( box( ENROLLED, ENROLLED ), box( PENDING, PENDING ), box( REMOVED, REMOVED ) ), array( '', '', '' ) );
ck( 'a mentor, a school\'s representative, another student and a visitor see nothing on a graduate\'s card', array( box( GRADUATE, MENTOR ), box( GRADUATE, SCHOOL ), box( GRADUATE, TWO ), box( GRADUATE, 0 ) ), array( '', '', '', '' ) );
ck( 'an Administrator sees nothing on the card of a student before graduation', box( ENROLLED, ADMIN ), '' );
on_site( false );
ck( 'and nobody sees it while the site does not keep the record', array( box( GRADUATE, GRADUATE ), box( GRADUATE, ADMIN ) ), array( '', '' ) );
on_site( true );

$text = trim( preg_replace( '/\s+/', ' ', html_entity_decode( strip_tags( str_replace( '<', ' <', $own ) ), ENT_QUOTES ) ) );
foreach ( array(
	'If you tick the box, anyone on the web can see:',
	'your name, profile photo and WordPress.org username, with a link to your profile',
	'your contribution team',
	'your impact and contribution figures for the last 12 months, and how many contributions were high-impact',
	'whether you contributed in the last 90 days',
	'your place in the list',
	'The page shows the most active graduates who agreed.',
	'Your card appears when WordPress.org has a profile under your username, and that can take up to a week.',
	'You can untick the box at any time, and your card then goes within a few minutes.',
) as $sentence ) {
	ck( 'beside the box: ' . $sentence, false !== strpos( $text, $sentence ), true );
}
ck( 'and all of it is read before the box', strpos( $own, 'within a few minutes' ) < strpos( $own, 'type="checkbox"' ), true );
ck( 'the page is linked by its own address while it is published', false !== strpos( $own, 'href="https://example.test/student-impact/"' ), true );
$impact->post_status = 'draft';
ck( 'and not linked while it is not', array( false !== strpos( box( GRADUATE, GRADUATE ), 'student-impact/' ), substr_count( box( GRADUATE, GRADUATE ), 'type="checkbox"' ) ), array( false, 1 ) );
$impact->post_status = 'publish';

ck( 'no number is promised, since a setting of the page decides it', 1 === preg_match( '/\b50\b/', $text ), false );

$form     = 'href="https://example.test/student-dashboard/?wpcpm_view=report#wpcpm-report-form"';
$mail     = 'href="mailto:' . WPCPM_Student_Registration_Form::CONTACT . '"';
$nameless = box( NO_NAME, NO_NAME );
ck( 'a graduate with no username whose report form asks for the profile is sent there', array( false !== strpos( said( $nameless ), 'The page needs your WordPress.org username, and we have none for you. Add your WordPress.org profile in your report form, then come back here.' ), false !== strpos( $nameless, $form ), false !== strpos( $nameless, $mail ) ), array( true, true, false ) );
foreach ( array( 'whose form does not ask for it' => NOT_ASKED, 'whose form now belongs to another program' => TWO_FORMS ) as $who => $id ) {
	$asked = box( $id, $id );
	ck( 'one ' . $who . ' reads whom to write to', array( false !== strpos( said( $asked ), 'The page needs your WordPress.org username, and we have none for you. To add it, write to ' . WPCPM_Student_Registration_Form::CONTACT . '.' ), false !== strpos( $asked, $form ), false !== strpos( $asked, $mail ) ), array( true, false, true ) );
}
ck( 'with no username there is no box to tick: a yes is for one', array( substr_count( $nameless, 'type="checkbox"' ), substr_count( $nameless, '<form' ) ), array( 0, 0 ) );
ck( 'and one with a username does not', false !== strpos( $own, 'mailto:' ), false );
ck( 'the form posts to admin-post.php with a nonce of its own for this student', array( false !== strpos( $own, 'action="https://example.test/wp-admin/admin-post.php"' ), false !== strpos( $own, 'value="' . ( box( GRADUATE, GRADUATE ) ? wp_create_nonce( 'wpcpm_impact_consent_' . GRADUATE ) : '' ) . '"' ) ), array( true, true ) );

// ---- The graduate agrees, and no longer does ---------------------------------------------------

echo "\n=== The graduate's own press ===\n";

$card_at = 'https://example.test/student-dashboard/?wpcpm_view=program';

ck( 'nobody is shown before anybody agreed', shown(), array() );
$before = time();
ck( 'a graduate who ticks and saves goes back to the box', press( GRADUATE, GRADUATE, true ), '302 ' . $card_at . '#wpcpm-impact' );
$kept = get_user_meta( GRADUATE, 'wpcpm_impact_shown', true );
ck( 'what is kept is one key with the time of the yes and the username it is for, and nothing else', array( array_diff( array_keys( (array) ( $GLOBALS['umeta'][ GRADUATE ] ?? array() ) ), array( 'wpcpm_flash' ) ), is_array( $kept ) ? array_keys( $kept ) : $kept, $kept['username'] ?? null, isset( $kept['at'] ) && $kept['at'] >= $before && $kept['at'] <= time() ), array( array( 'wpcpm_impact_shown' ), array( 'at', 'username' ), 'adaexample', true ) );
ck( 'the enrollment\'s history says so, with who did it', history( 'recEXAMPLEADA0001' ), array( array( 'Agreed to be shown on the Student Impact page.', GRADUATE, 'student' ) ) );
ck( 'and the public page is told of them', shown(), array( 'adaexample' ) );
$own = box( GRADUATE, GRADUATE );
ck( 'the box is ticked now, and the page says it was saved', array( 1 === preg_match( '/<input type="checkbox"[^>]* checked/', $own ), substr_count( $own, 'data-wpcpm-card-message' ), false !== strpos( $own, 'Saved.' ) ), array( true, 1, true ) );
ck( 'the message is shown once', substr_count( box( GRADUATE, GRADUATE ), 'data-wpcpm-card-message' ), 0 );
$first = get_user_meta( GRADUATE, 'wpcpm_impact_shown', true );
press( GRADUATE, GRADUATE, true );
ck( 'a second save of the same box writes nothing: no line, no new time', array( writes(), count( history( 'recEXAMPLEADA0001' ) ), get_user_meta( GRADUATE, 'wpcpm_impact_shown', true ) === $first ), array( array(), 1, true ) );

press( GRADUATE, GRADUATE, false );
ck( 'unticking removes the key', holds( GRADUATE ), false );
$answer = serialize( apply_filters( 'wpcpm_graduates_shown', null ) );
ck( 'and the very next answer has nothing of the person', array( shown(), false !== stripos( $answer, 'ada' ) ), array( array(), false ) );
ck( 'the history says that too', history( 'recEXAMPLEADA0001' ), array( array( 'Agreed to be shown on the Student Impact page.', GRADUATE, 'student' ), array( 'Took themselves off the Student Impact page.', GRADUATE, 'student' ) ) );
press( GRADUATE, GRADUATE, false );
ck( 'and an untick with no yes to remove writes nothing', array( writes(), count( history( 'recEXAMPLEADA0001' ) ) ), array( array(), 2 ) );

press( TWO, TWO, true );
ck( 'a graduate with two programs is shown once, and the line stands on the graduated one', array( shown(), count( history( 'recEXAMPLETOVE001' ) ), count( history( 'recEXAMPLETOVE002' ) ) ), array( array( 'toveexample' ), 1, 0 ) );
press( TWO, TWO, false );

press( NO_NAME, NO_NAME, true );
ck( 'a yes needs a username it is for: one with none is refused, and nothing is written', array( holds( NO_NAME ), writes(), false !== strpos( said( box( NO_NAME, NO_NAME ) ), 'Your choice was not saved. The reason is below.' ) ), array( false, array(), true ) );

// ---- One yes, one username -----------------------------------------------------------------------

echo "\n=== One yes, one username ===\n";

ck( 'above the box the page says whose card it is, by the enrollment\'s name and username', array( false !== strpos( said( box( GRADUATE, GRADUATE ) ), 'The name and username on your card: Ada Example, @adaexample.' ), strpos( box( GRADUATE, GRADUATE ), '@adaexample' ) < strpos( box( GRADUATE, GRADUATE ), 'type="checkbox"' ) ), array( true, true ) );
ck( 'and links the profile, so that a typing mistake is seen', false !== strpos( box( GRADUATE, GRADUATE ), 'href="https://profiles.wordpress.org/adaexample/"' ), true );
$GLOBALS['pmeta'][ $e_ada ][ WPCPM_Enrollments::FIELDS['name'] ] = array( 'Ada M. Example' );
ck( 'the name is the one the page prints, not the account\'s', false !== strpos( said( box( GRADUATE, GRADUATE ) ), 'on your card: Ada M. Example, @adaexample.' ), true );
$GLOBALS['pmeta'][ $e_ada ][ WPCPM_Enrollments::FIELDS['name'] ] = array( 'Ada Example' );

press( GRADUATE, GRADUATE, true );
$lines = count( history( 'recEXAMPLEADA0001' ) );
change( $e_ada, 'username', 'toveexample-2' );
$changed = box( GRADUATE, GRADUATE );
$renamed = array( 'Taken off the Student Impact page: their WordPress.org username changed after they agreed.', 0, 'system' );
ck( 'after a change of the username nobody is shown, under the old one or the new', shown(), array() );
ck( 'the yes ends at once, with one line of the site\'s own, and only a note of the old username stays', array( holds( GRADUATE ), noted( GRADUATE ), count( history( 'recEXAMPLEADA0001' ) ) - $lines, last_line( 'recEXAMPLEADA0001' ) ), array( false, 'adaexample', 1, $renamed ) );
ck( 'the box is off again and says why', array( substr_count( $changed, 'type="checkbox"' ), false !== strpos( $changed, ' checked' ), false !== strpos( said( $changed ), 'Your WordPress.org username changed from @adaexample to @toveexample-2 since you agreed. Tick the box again to be shown.' ) ), array( 1, false, true ) );
$seen = box( GRADUATE, ADMIN );
ck( 'an Administrator reads the same, with nobody to take off', array( false !== strpos( $seen, 'Not agreed' ), false !== strpos( said( $seen ), 'They agreed as @adaexample. Their username changed after that, so they are not shown until they agree again.' ), substr_count( $seen, '<form' ) ), array( true, true, 0 ) );
change( $e_ada, 'username', 'adaexample' );
$back = box( GRADUATE, GRADUATE );
ck( 'changed back, and nobody pressed anything: still no yes, the box is off and says why', array( holds( GRADUATE ), shown(), count( history( 'recEXAMPLEADA0001' ) ) - $lines, false !== strpos( $back, ' checked' ), false !== strpos( said( $back ), 'Your WordPress.org username changed since you agreed. Tick the box again to be shown.' ) ), array( false, array(), 1, false, true ) );
ck( 'and what an Administrator reads is still true', false !== strpos( said( box( GRADUATE, ADMIN ) ), 'They agreed as @adaexample. Their username changed after that, so they are not shown until they agree again.' ), true );
change( $e_ada, 'username', 'toveexample-3' );
change( $e_ada, 'username', 'toveexample-2' );
ck( 'more changes add no line: there is no yes to end', array( noted( GRADUATE ), count( history( 'recEXAMPLEADA0001' ) ) - $lines ), array( 'adaexample', 1 ) );
press( GRADUATE, GRADUATE, true );
$now = box( GRADUATE, GRADUATE );
ck( 'a new tick is a yes for the new username, with its own line, and the reason and the note are gone', array( shown(), noted( GRADUATE ), count( history( 'recEXAMPLEADA0001' ) ) - $lines, 1 === preg_match( '/<input type="checkbox"[^>]* checked/', $now ), false !== strpos( $now, 'since you agreed' ) ), array( array( 'toveexample-2' ), '', 2, true, false ) );
change( $e_ada, 'username', 'adaexample' );
$lines = count( history( 'recEXAMPLEADA0001' ) );
press( GRADUATE, GRADUATE, false );
ck( 'a save with the box off removes the note, with no line: nothing is left behind', array( holds( GRADUATE ), noted( GRADUATE ), count( history( 'recEXAMPLEADA0001' ) ) - $lines, false !== strpos( said( box( GRADUATE, GRADUATE ) ), 'Saved. You are not shown on the Student Impact page.' ), false !== strpos( box( GRADUATE, GRADUATE ), 'since you agreed' ) ), array( false, '', 0, true, false ) );

$later = enrollment( GRADUATE, array( 'key' => 'recEXAMPLEADA0003', 'name' => 'Ada Example', 'email' => 'ada@example.org', 'username' => 'adaexample-3', 'state' => 'enrolled' ) );
press( GRADUATE, GRADUATE, true );
change( $later, 'state', 'graduated' );
ck( 'a newer graduated enrollment brings another username: the yes ends too, with the line there', array( holds( GRADUATE ), noted( GRADUATE ), last_line( 'recEXAMPLEADA0003' ) ), array( false, 'adaexample', $renamed ) );
unset( $GLOBALS['posts'][ $later ], $GLOBALS['pmeta'][ $later ] );
press( GRADUATE, GRADUATE, true );
$lines                 = count( history( 'recEXAMPLEADA0001' ) );
$GLOBALS['meta_fails'] = 'delete';
change( $e_ada, 'username', 'adaexample-2' );
$GLOBALS['meta_fails'] = '';
ck( 'the database refuses to end it: nobody is shown, no line, and an Administrator can still take them off', array( shown(), count( history( 'recEXAMPLEADA0001' ) ) - $lines, false !== strpos( box( GRADUATE, ADMIN ), 'Take off the page' ) ), array( array(), 0, true ) );
change( $e_ada, 'username', 'adaexample' );
press( GRADUATE, GRADUATE, false );

$drawn = box( GRADUATE, GRADUATE );
ck( 'the form carries the username that the page showed', 1 === preg_match( '/<input type="hidden" name="wpcpm_impact_username" value="adaexample">/', $drawn ), true );
ck( 'an Administrator\'s does not: it takes no yes', array( press( GRADUATE, GRADUATE, true ), false !== strpos( box( GRADUATE, ADMIN ), 'wpcpm_impact_username' ) ), array( '302 ' . $card_at . '#wpcpm-impact', false ) );
press( GRADUATE, GRADUATE, false );
$lines = count( history( 'recEXAMPLEADA0001' ) );
change( $e_ada, 'username', 'strangerexample' ); // In another tab, or by an Administrator, while the page is open.
press( GRADUATE, GRADUATE, true, array( 'wpcpm_impact_username' => 'adaexample' ) );
$other = box( GRADUATE, GRADUATE );
ck( 'the username changed while the page was open: no yes is kept, for the old one or the new, and no line', array( holds( GRADUATE ), writes(), count( history( 'recEXAMPLEADA0001' ) ) - $lines ), array( false, array(), 0 ) );
ck( 'the card says why, shows the new username, and the box is off', array( 1 === preg_match( '/is-error[^>]*>Your choice was not saved: the username on your card changed after you opened this page\. Check it below, then tick the box again\.</', $other ), false !== strpos( said( $other ), 'on your card: Ada Example, @strangerexample.' ), false !== strpos( $other, ' checked' ) ), array( true, true, false ) );
press( GRADUATE, GRADUATE, true, array( 'wpcpm_impact_username' => '' ) );
ck( 'nor is a yes kept that names no username', holds( GRADUATE ), false );
press( GRADUATE, GRADUATE, true );
ck( 'the next tick, from the page that shows the new one, is a yes for it', shown(), array( 'strangerexample' ) );
press( GRADUATE, GRADUATE, false, array( 'wpcpm_impact_username' => 'adaexample' ) );
ck( 'a no is taken from any page', holds( GRADUATE ), false );
change( $e_ada, 'username', 'adaexample' );

press( GRADUATE, GRADUATE, true );
change( $e_ada, 'username', 'toveexample' );
$taken = box( GRADUATE, GRADUATE );
ck( 'changed to a username another person\'s enrollment holds: neither of the two is shown', shown(), array() );
ck( 'the page says whom to write to and names nobody else, and does not ask for a new tick', array( false !== strpos( said( $taken ), 'Another enrollment in the program has the username @toveexample too, so nobody is shown under it. If you want to be on the page, write to ' . WPCPM_Student_Registration_Form::CONTACT . '.' ), false !== strpos( $taken, 'href="mailto:' . WPCPM_Student_Registration_Form::CONTACT . '"' ), false !== strpos( $taken, 'Tove' ), false !== strpos( $taken, 'Tick the box again' ) ), array( true, true, false, false ) );
press( GRADUATE, GRADUATE, true );
$refusal = box( GRADUATE, GRADUATE );
ck( 'the yes is refused: nothing is written, the box is off, and the card says so once', array( writes(), shown(), 1 === preg_match( '/is-error[^>]*>Your choice was not saved\. The reason is below\.</', $refusal ), false !== strpos( $refusal, ' checked' ) ), array( array(), array(), true, false ) );
press( TWO, TWO, true );
ck( 'and refused to the other person as well', array( holds( TWO ), shown() ), array( false, array() ) );
ck( 'an Administrator reads why, and no promise that somebody can correct it', array( false !== strpos( said( box( TWO, ADMIN ) ), 'Another enrollment in the program has the username @toveexample too, so nobody is shown under it.' ), false !== strpos( box( TWO, ADMIN ), 'corrected' ) ), array( true, false ) );
change( $e_ada, 'username', 'adaexample' );
press( TWO, TWO, true );
ck( 'corrected: the other can agree, and the first is asked again', array( shown(), holds( GRADUATE ) ), array( array( 'toveexample' ), false ) );
press( GRADUATE, GRADUATE, true );
change( $e_ada, 'username', 'toveexample' );
$kept = box( TWO, TWO );
ck( 'somebody shown whose username another person then takes is shown no more, and reads why; their own tick stands', array( shown(), 1 === preg_match( '/<input type="checkbox"[^>]* checked/', $kept ), false !== strpos( said( $kept ), 'Another enrollment in the program has the username @toveexample too' ) ), array( array(), true, true ) );
press( TWO, TWO, true );
$stands = box( TWO, TWO );
ck( 'and a save that leaves the tick is told that the yes stands and that the card is not shown, and the reason is below', array( writes(), 1 === preg_match( '/is-info[^>]*>You agreed, and that stands\. Your card is not shown now\. The reason is below\.</', $stands ), false !== strpos( $stands, 'not saved' ), 1 === preg_match( '/<input type="checkbox"[^>]* checked/', $stands ), false !== strpos( said( $stands ), 'so nobody is shown under it.' ) ), array( array(), true, false, true, true ) );
press( TWO, TWO, false );
ck( 'they may still untick', holds( TWO ), false );
change( $e_ada, 'username', 'adaexample' );
press( GRADUATE, GRADUATE, false );
$older = enrollment( 0, array( 'key' => 'recEXAMPLEADAOLD1', 'name' => 'Ada Example', 'email' => 'ada.at.school@example.org', 'username' => 'adaexample', 'state' => 'dropped_out' ) );
ck( 'when the other enrollment is their own older one, with no account, the sentence is still true', array( false !== strpos( said( box( GRADUATE, GRADUATE ) ), 'Another enrollment in the program has the username @adaexample too' ), stripos( said( box( GRADUATE, GRADUATE ) ) . said( box( GRADUATE, ADMIN ) ), 'somebody else' ), stripos( said( box( GRADUATE, ADMIN ) ), 'another person' ) ), array( true, false, false ) );
unset( $GLOBALS['posts'][ $older ], $GLOBALS['pmeta'][ $older ] );

// ---- Nobody else --------------------------------------------------------------------------------

echo "\n=== Nobody else ===\n";

/** A refusal: its code, and that nothing was written and nobody agreed. */
function refused( $end, $student ) { return array( (int) $end, $GLOBALS['writes'], holds( $student ) ); }

ck( 'a wrong nonce changes nothing', refused( press( GRADUATE, GRADUATE, true, array(), 'wrong' ), GRADUATE ), array( 403, array(), false ) );
ck( 'nor does the graduate\'s own nonce with another person\'s account number', refused( press( GRADUATE, TWO, true, array(), wp_create_nonce( 'wpcpm_impact_consent_' . GRADUATE ) ), TWO ), array( 403, array(), false ) );
foreach ( array( 'another graduate' => TWO, 'a mentor' => MENTOR, 'a school\'s representative' => SCHOOL, 'an Administrator' => ADMIN, 'nobody signed in' => 0 ) as $who => $viewer ) {
	ck( $who . ' cannot agree for a graduate, whatever the nonce', refused( press( $viewer, GRADUATE, true, array( 'wpcpm_confirmed' => '1' ) ), GRADUATE ), array( 403, array(), false ) );
}
foreach ( array( 'a student before graduation' => ENROLLED, 'one pending graduation' => PENDING, 'one whose enrollment was removed' => REMOVED, 'a mentor' => MENTOR ) as $who => $id ) {
	ck( $who . ' cannot agree for themselves', refused( press( $id, $id, true ), $id ), array( 403, array(), false ) );
}
ck( 'a post that names no account is refused', array( (int) press( ADMIN, 0, false ), $GLOBALS['writes'] ), array( 403, array() ) );
ck( 'the press has no way in for a visitor', array( isset( $GLOBALS['actions']['admin_post_wpcpm_impact_consent'] ), isset( $GLOBALS['actions']['admin_post_nopriv_wpcpm_impact_consent'] ) ), array( true, false ) );

press( GRADUATE, GRADUATE, true );
foreach ( array( 'another graduate' => TWO, 'a mentor' => MENTOR, 'a school\'s representative' => SCHOOL, 'nobody signed in' => 0 ) as $who => $viewer ) {
	ck( $who . ' cannot take a graduate off either', refused( press( $viewer, GRADUATE, false, array( 'wpcpm_confirmed' => '1' ) ), GRADUATE ), array( 403, array(), true ) );
}

// ---- An Administrator ----------------------------------------------------------------------------

echo "\n=== An Administrator on the graduate's card ===\n";

$seen = box( GRADUATE, ADMIN );
ck( 'an Administrator reads that the graduate agreed and when, with no box to tick', array( false !== strpos( $seen, 'Agreed on ' . gmdate( 'j F Y' ) ), substr_count( $seen, 'type="checkbox"' ), false !== strpos( $seen, '>Save<' ) ), array( true, 0, false ) );
ck( 'and may take them off, after a question', array( 1 === preg_match( '#<button type="submit"[^>]*data-wpcpm-confirm="[^"]+"[^>]*>Take off the page#', $seen ) ), array( true ) );

$asked = press( ADMIN, GRADUATE, false );
ck( 'with no JavaScript the question comes on a page of its own, and nothing is changed yet', array( (int) $asked, false !== strpos( $asked, 'Take Ada Example off the Student Impact page?' ), $GLOBALS['writes'], holds( GRADUATE ) ), array( 200, true, array(), true ) );
ck( 'a yes takes the graduate off and goes back to their card', press( ADMIN, GRADUATE, false, array( 'wpcpm_confirmed' => '1' ) ), '302 ' . $card_at . '&wpcpm_student_view=' . GRADUATE . '#wpcpm-impact' );
$rows = history( 'recEXAMPLEADA0001' );
ck( 'the yes is gone, nobody is shown, and the history names the Administrator', array( holds( GRADUATE ), shown(), end( $rows ) ), array( false, array(), array( 'Taken off the Student Impact page by an Administrator.', ADMIN, 'manager' ) ) );
$seen = box( GRADUATE, ADMIN );
ck( 'the card then says so, that the graduate did not agree, and offers no way to put them on', array( substr_count( $seen, 'data-wpcpm-card-message' ), false !== strpos( $seen, 'Not agreed' ), substr_count( $seen, '<form' ) ), array( 1, true, 0 ) );
ck( 'only the graduate can agree: the card says that', false !== strpos( $seen, 'Only the graduate can agree, in their own account.' ), true );

// ---- What can go wrong ---------------------------------------------------------------------------

echo "\n=== What can go wrong ===\n";

$GLOBALS['insert_fails'] = true;
press( GRADUATE, GRADUATE, true );
ck( 'a yes whose line cannot be written is not kept, and the graduate is told', array( holds( GRADUATE ), 1 === preg_match( '/is-error[^>]*>[^<]*not saved/', box( GRADUATE, GRADUATE ) ) ), array( false, true ) );
agreed( GRADUATE, 'adaexample' );
press( GRADUATE, GRADUATE, false );
ck( 'a no is kept, line or not', holds( GRADUATE ), false );
$GLOBALS['insert_fails'] = false;

/** What the card and the history say after a press: the card's message, and whether a line was added. */
function told( $student, $viewer, $lines ) {
	preg_match( '#data-wpcpm-card-message[^>]*>(.*?)</p>#s', box( $student, $viewer ), $message );
	return array( said( $message[1] ?? '' ), count( history( 'recEXAMPLEADA0001' ) ) - $lines );
}

$not_saved = array( 'Your choice was not saved. Please try again.', 0 );
$lines     = count( history( 'recEXAMPLEADA0001' ) );

$GLOBALS['meta_fails'] = 'update';
press( GRADUATE, GRADUATE, true );
ck( 'a yes the database refuses: the card says that it was not saved, and the history says nothing', array( holds( GRADUATE ), told( GRADUATE, GRADUATE, $lines ) ), array( false, $not_saved ) );
$GLOBALS['meta_fails'] = '';
press( GRADUATE, GRADUATE, true );
$lines                 = count( history( 'recEXAMPLEADA0001' ) );
$GLOBALS['meta_fails'] = 'delete';
press( GRADUATE, GRADUATE, false );
ck( 'a no the database refuses: the same, and the box is still ticked', array( shown(), told( GRADUATE, GRADUATE, $lines ), 1 === preg_match( '/<input type="checkbox"[^>]* checked/', box( GRADUATE, GRADUATE ) ) ), array( array( 'adaexample' ), $not_saved, true ) );
press( ADMIN, GRADUATE, false, array( 'wpcpm_confirmed' => '1' ) );
ck( 'and an Administrator\'s removal that is refused', array( shown(), told( GRADUATE, ADMIN, $lines ) ), array( array( 'adaexample' ), $not_saved ) );
$erased = WPCPM_Impact_Consent::erase( 'ada@example.org' );
ck( 'the erase tool says that something is left', array( $erased['items_removed'], $erased['items_retained'] ), array( false, true ) );
$GLOBALS['meta_fails'] = '';
press( GRADUATE, GRADUATE, false );

$GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] = array( 'since' => time() - 60, 'until' => time() + HOUR_IN_SECONDS, 'by' => ADMIN );
$frozen                                      = WPCPM_People_Freeze::holds();
press( GRADUATE, GRADUATE, true );
ck( 'while the record is frozen nobody agrees', array( $frozen, holds( GRADUATE ), writes() ), array( true, false, array() ) );
ck( 'and the card says until when', false !== strpos( box( GRADUATE, GRADUATE ), 'Saving is paused until' ), true );
press( GRADUATE, GRADUATE, true );
agreed( TWO, 'toveexample' );
press( TWO, TWO, false );
ck( 'and a no is still kept', holds( TWO ), false );
unset( $GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] );
ck( 'a page drawn only after the freeze ended says that the choice was not saved, once', array( substr_count( box( GRADUATE, GRADUATE ), '>Your choice was not saved, because the records were being moved. Please try again.<' ), substr_count( box( GRADUATE, GRADUATE ), 'data-wpcpm-card-message' ) ), array( 1, 0 ) );

press( GRADUATE, GRADUATE, true );
$GLOBALS['pmeta'][ $e_ada ][ WPCPM_Enrollments::META_STATE ] = array( 'paused' );
ck( 'an enrollment at another state: not shown and no box, whatever the account holds', array( holds( GRADUATE ), shown(), box( GRADUATE, GRADUATE ) ), array( true, array(), '' ) );
$GLOBALS['pmeta'][ $e_ada ][ WPCPM_Enrollments::META_STATE ] = array( 'graduated' );

// ---- A yes goes with the graduation ---------------------------------------------------------------

echo "\n=== A yes goes with the graduation ===\n";

$gone = array( 'Taken off the Student Impact page: they have no enrollment at Graduated any more.', 0, 'system' );
change( $e_ada, 'state', 'enrolled' );
ck( 'the last graduated enrollment moves to another state: the yes goes, with a line of the site\'s own', array( holds( GRADUATE ), last_line( 'recEXAMPLEADA0001' ) ), array( false, $gone ) );
change( $e_ada, 'state', 'graduated' );
$GLOBALS['umeta'][ GRADUATE ]['wpcpm_impact_before'] = 'adaexample-1';
$lines = count( history( 'recEXAMPLEADA0001' ) );
change( $e_ada, 'state', 'paused' );
ck( 'a note of an old username goes with it too, with no line', array( noted( GRADUATE ), count( history( 'recEXAMPLEADA0001' ) ) - $lines ), array( '', 0 ) );
change( $e_ada, 'state', 'graduated' );
$again = box( GRADUATE, GRADUATE );
ck( 'graduated again: they are asked again, and not shown before they say yes', array( shown(), substr_count( $again, 'type="checkbox"' ), false !== strpos( $again, ' checked' ) ), array( array(), 1, false ) );

press( GRADUATE, GRADUATE, true );
$lines = count( history( 'recEXAMPLEADA0001' ) );
$two   = enrollment( GRADUATE, array( 'key' => 'recEXAMPLEADA0002', 'name' => 'Ada Example', 'email' => 'ada@example.org', 'username' => 'adaexample', 'state' => 'graduated' ) );
change( $two, 'state', 'paused' );
ck( 'one of two graduated enrollments moves: the yes stands', array( holds( GRADUATE ), shown(), count( history( 'recEXAMPLEADA0002' ) ) ), array( true, array( 'adaexample' ), 0 ) );
$GLOBALS['posts'][ $e_ada ]->post_status = WPCPM_People_Keys::STATUS_REMOVED;
do_action( 'wpcpm_enrollment_removed', 'recEXAMPLEADA0001' );
ck( 'the last one is removed: the yes goes, with the line on the removed one', array( holds( GRADUATE ), last_line( 'recEXAMPLEADA0001' ) ), array( false, $gone ) );
$GLOBALS['posts'][ $e_ada ]->post_status = 'private';
unset( $GLOBALS['posts'][ $two ], $GLOBALS['pmeta'][ $two ] );

press( GRADUATE, GRADUATE, true );
$GLOBALS['posts'][ $e_ada ]->post_author = '0';
do_action( 'wpcpm_enrollment_changed', 'recEXAMPLEADA0001', array( 'user_id' => array( 'from' => GRADUATE, 'to' => 0 ) ), ADMIN );
ck( 'the account is deleted, and so taken off its enrollment, which stays at Graduated: the yes goes, and the line says why', array( holds( GRADUATE ), last_line( 'recEXAMPLEADA0001' ) ), array( false, array( 'Taken off the Student Impact page: no account holds this enrollment any more.', 0, 'system' ) ) );
$GLOBALS['posts'][ $e_ada ]->post_author = (string) GRADUATE;

press( GRADUATE, GRADUATE, true );
change( $e_ada, 'username', '' );
ck( 'the username is emptied: nobody is shown, and the yes, which was for it, goes with a line', array( shown(), holds( GRADUATE ), last_line( 'recEXAMPLEADA0001' ) ), array( array(), false, array( 'Taken off the Student Impact page: no WordPress.org username is on their enrollment any more.', 0, 'system' ) ) );
change( $e_ada, 'username', 'adaexample' );
ck( 'and does not come back with the username', array( shown(), false !== strpos( box( GRADUATE, GRADUATE ), ' checked' ) ), array( array(), false ) );

press( GRADUATE, GRADUATE, true );
$lines = count( history( 'recEXAMPLEADA0001' ) );
change( $e_ada, 'name', 'Ada M. Example' );
change( $e_ada, 'name', 'Ada Example' );
ck( 'any other change of the enrollment leaves the yes as it is, with no line', array( shown(), count( history( 'recEXAMPLEADA0001' ) ) - $lines ), array( array( 'adaexample' ), 0 ) );
on_site( false );
do_action( 'wpcpm_enrollment_changed', 'recEXAMPLEADA0001', array( 'name' => array( 'from' => 'Ada', 'to' => 'Ada' ) ), ADMIN );
ck( 'nor does one while the site does not keep the record: who is a graduate is then not known here', holds( GRADUATE ), true );
on_site( true );
do_action( 'wpcpm_enrollment_changed', 'recEXAMPLENOBODY1', array( 'state' => array( 'from' => '', 'to' => '' ) ), ADMIN );
ck( 'a key no enrollment has changes nothing', shown(), array( 'adaexample' ) );

$kept_ada = $GLOBALS['pmeta'][ $e_ada ];
$lines    = count( history( 'recEXAMPLEADA0001' ) );
/** Erase an enrollment, as the store does and says: the name reads Erased, the address and the username nothing. */
function erase_enrollment( $post_id ) {
	$key  = get_post_meta( $post_id, WPCPM_Enrollments::META_KEY, true );
	$from = get_post_meta( $post_id, WPCPM_Enrollments::META_USERNAME, true );
	foreach ( array( 'name' => 'Erased', 'email' => '', 'username' => '' ) as $field => $blank ) {
		$GLOBALS['pmeta'][ $post_id ][ WPCPM_Enrollments::FIELDS[ $field ] ] = array( $blank );
	}
	do_action( 'wpcpm_enrollment_changed', $key, array( 'username' => array( 'from' => $from, 'to' => '' ) ), ADMIN );
}
erase_enrollment( $e_ada );
ck( 'the enrollment is erased: the yes goes, and nothing new is written about an erased person', array( holds( GRADUATE ), shown(), count( history( 'recEXAMPLEADA0001' ) ) - $lines ), array( false, array(), 0 ) );
$GLOBALS['pmeta'][ $e_ada ] = $kept_ada;

// ---- The public page's kept copy ------------------------------------------------------------------

echo "\n=== The public page's kept copy ===\n";

/** Whether something let go of the page's kept copy, once at least and of no other post; it is forgotten after. */
function purged() {
	$ids               = array_values( array_unique( $GLOBALS['purged'] ) );
	$GLOBALS['purged'] = array();
	return $ids;
}

$page = array( 901 );
purged();
press( GRADUATE, GRADUATE, true );
ck( 'a yes tells the host that the page changed', purged(), $page );
press( GRADUATE, GRADUATE, true );
box( GRADUATE, GRADUATE );
ck( 'a press that changes nothing does not, and neither does reading the card', purged(), array() );
press( GRADUATE, GRADUATE, false );
ck( 'a no does', purged(), $page );
press( GRADUATE, GRADUATE, true );
purged();
press( ADMIN, GRADUATE, false );
ck( 'the question before a removal does not', purged(), array() );
press( ADMIN, GRADUATE, false, array( 'wpcpm_confirmed' => '1' ) );
ck( 'an Administrator\'s removal does', purged(), $page );
$GLOBALS['meta_fails'] = 'update';
press( GRADUATE, GRADUATE, true );
$GLOBALS['meta_fails'] = '';
ck( 'a yes that was not kept does not', purged(), array() );
agreed( GRADUATE, 'adaexample' );
WPCPM_Impact_Consent::erase( 'ada@example.org' );
ck( 'the erase tool does', purged(), $page );
WPCPM_Impact_Consent::erase( 'ada@example.org' );
ck( 'and does not when there was no yes', purged(), array() );

foreach ( array( 'state' => 'paused', 'username' => 'adaexample-2', 'name' => 'Ada M. Example', 'answers' => array( 'Main Contribution Team' => 'Docs' ) ) as $field => $to ) {
	agreed( GRADUATE, 'adaexample' );
	$from = get_post_meta( $e_ada, WPCPM_Enrollments::FIELDS[ $field ], true );
	change( $e_ada, $field, $to );
	ck( 'a change of what the card shows or stands on does, for somebody who agreed: ' . $field, purged(), $page );
	change( $e_ada, $field, $from );
}
agreed( GRADUATE, 'adaexample' );
$GLOBALS['posts'][ $e_ada ]->post_status = WPCPM_People_Keys::STATUS_REMOVED;
purged();
do_action( 'wpcpm_enrollment_removed', 'recEXAMPLEADA0001' );
ck( 'and so does a removed enrollment', purged(), $page );
$GLOBALS['posts'][ $e_ada ]->post_status = 'private';

agreed( TWO, 'toveexample' );
$before = shown();
change( $e_ada, 'username', 'toveexample' );
ck( 'somebody who did not agree takes the username of somebody shown: that card goes, and the copy with it', array( $before, shown(), purged() ), array( array( 'toveexample' ), array(), $page ) );
change( $e_ada, 'username', 'adaexample' );
purged();

// Another enrollment comes, goes, or changes state. Each case: who is shown after it, and whether the copy went.
$new = enrollment( 0, array( 'key' => 'recEXAMPLENEW0001', 'name' => 'New Example', 'email' => 'new@example.org', 'username' => 'toveexample', 'state' => 'enrolled' ) );
do_action( 'wpcpm_enrollment_made', 'recEXAMPLENEW0001', 'enrolled', ADMIN, 'import' );
ck( 'a new enrollment brings the username of somebody shown: the copy goes with their card', array( shown(), purged() ), array( array(), $page ) );
change( $new, 'state', 'spam' );
ck( 'it was spam: the card is back, and the copy without it goes', array( shown(), purged() ), array( array( 'toveexample' ), $page ) );
change( $new, 'state', 'enrolled' );
ck( 'it is taken back out of Spam: the copy goes with the card', array( shown(), purged() ), array( array(), $page ) );
$GLOBALS['posts'][ $new ]->post_status = WPCPM_People_Keys::STATUS_REMOVED;
do_action( 'wpcpm_enrollment_removed', 'recEXAMPLENEW0001' );
ck( 'it is removed: the card is back, and the copy without it goes', array( shown(), purged() ), array( array( 'toveexample' ), $page ) );
$GLOBALS['posts'][ $new ]->post_status = 'private';
$GLOBALS['pmeta'][ $new ][ WPCPM_Enrollments::META_USERNAME ] = array( 'newexample' );
do_action( 'wpcpm_enrollment_made', 'recEXAMPLENEW0001', 'enrolled', ADMIN, 'import' );
$GLOBALS['pmeta'][ $new ][ WPCPM_Enrollments::META_USERNAME ] = array( 'adaexample' );
do_action( 'wpcpm_enrollment_made', 'recEXAMPLENEW0001', 'enrolled', ADMIN, 'import' );
$GLOBALS['pmeta'][ $new ][ WPCPM_Enrollments::META_USERNAME ] = array( '' );
do_action( 'wpcpm_enrollment_made', 'recEXAMPLENEW0001', 'enrolled', ADMIN, 'import' );
ck( 'a new one with a username of its own, with the one of somebody who did not agree, or with none changes nothing', array( shown(), purged() ), array( array( 'toveexample' ), array() ) );
unset( $GLOBALS['posts'][ $new ], $GLOBALS['pmeta'][ $new ] );
press( TWO, TWO, false );
purged();
change( $e_ada, 'state', 'enrolled' );
change( $e_ada, 'state', 'graduated' );
ck( 'a student who did not agree moves: nothing on the page changed', purged(), array() );
unset( $GLOBALS['posts'][901] );
press( GRADUATE, GRADUATE, true );
ck( 'on a site without the page there is no copy to let go of, and the yes is kept', array( purged(), holds( GRADUATE ) ), array( array(), true ) );
$GLOBALS['posts'][901] = $impact;
press( GRADUATE, GRADUATE, false );

// ---- An erased person ------------------------------------------------------------------------------

echo "\n=== An erased person ===\n";

// Student Impact keeps a reading of every graduate's profile, agreed or not. It listens to this action.
$erased = array();
add_action( 'wpcpm_username_erased', static function ( $username ) use ( &$erased ) { $erased[] = $username; } );

agreed( GRADUATE, 'adaexample' );
WPCPM_Impact_Consent::erase( 'ada@example.org' );
ck( 'the erase tool says which username is gone', $erased, array( 'adaexample' ) );
WPCPM_Impact_Consent::erase( 'ada@example.org' );
WPCPM_Impact_Consent::erase( 'nobody@example.org' );
ck( 'and nothing more when there is no yes to erase', $erased, array( 'adaexample' ) );
$erased = array();
erase_enrollment( $e_ada );
ck( 'so does an erased enrollment, whether its person agreed or not', $erased, array( 'adaexample' ) );
$GLOBALS['pmeta'][ $e_ada ] = $kept_ada;
$erased                     = array();
change( $e_ada, 'username', '' );
change( $e_ada, 'username', 'adaexample' );
change( $e_ada, 'state', 'paused' );
change( $e_ada, 'state', 'graduated' );
ck( 'an emptied or changed username, or a move, erases nobody', $erased, array() );

// The username of an erased person that somebody else in the program has now is not gone: what was read under it is theirs.
$e_other = enrollment( 999, array( 'key' => 'recEXAMPLEOTHER01', 'name' => 'Olive Example', 'email' => 'olive@example.org', 'username' => 'adaexample-1', 'state' => 'graduated' ) );
unset( $GLOBALS['umeta'][ GRADUATE ]['wpcpm_impact_shown'] );
$GLOBALS['umeta'][ GRADUATE ]['wpcpm_impact_before'] = 'adaexample-1';
$erased = array();
WPCPM_Impact_Consent::erase( 'ada@example.org' );
ck( 'the erase tool does not say that a username is gone while somebody else has it', array( noted( GRADUATE ), $erased ), array( '', array() ) );
change( $e_other, 'username', 'adaexample' );
$erased = array();
erase_enrollment( $e_ada );
ck( 'nor does an erased enrollment, while another one has it', $erased, array() );
erase_enrollment( $e_other );
ck( 'the last enrollment with it does', $erased, array( 'adaexample' ) );
$GLOBALS['pmeta'][ $e_ada ] = $kept_ada;
unset( $GLOBALS['posts'][ $e_other ], $GLOBALS['pmeta'][ $e_other ] );
$erased = array();

// ---- The privacy tools ---------------------------------------------------------------------------

echo "\n=== The privacy tools ===\n";

$exporters = apply_filters( 'wp_privacy_personal_data_exporters', array( 'other' => 1 ) );
$erasers   = apply_filters( 'wp_privacy_personal_data_erasers', array( 'other' => 1 ) );
ck( 'WordPress\'s two tools are told of it, and keep what they had', array( array_keys( $exporters ), array_keys( $erasers ) ), array( array( 'other', 'wpcpm-impact-page' ), array( 'other', 'wpcpm-impact-page' ) ) );
$export = isset( $exporters['wpcpm-impact-page'] ) ? $exporters['wpcpm-impact-page']['callback'] : static function () { return array( 'data' => array(), 'done' => null ); };
$erase  = isset( $erasers['wpcpm-impact-page'] ) ? $erasers['wpcpm-impact-page']['callback'] : static function () { return array(); };

agreed( GRADUATE, 'adaexample' );
$got = call_user_func( $export, 'ada@example.org', 1 );
ck( 'the export says that they agreed, when, and for which username', array( isset( $got['data'][0]['data'] ) ? $got['data'][0]['data'] : null, count( $got['data'] ), $got['done'] ), array( array( array( 'name' => 'Agreed to be shown on the Student Impact page', 'value' => '31 December 2026' ), array( 'name' => 'WordPress.org username they agreed to be shown under', 'value' => 'adaexample' ) ), 1, true ) );
unset( $GLOBALS['umeta'][ GRADUATE ]['wpcpm_impact_shown'] );
$GLOBALS['umeta'][ GRADUATE ]['wpcpm_impact_before'] = 'adaexample-1';
$got = call_user_func( $export, 'ada@example.org', 1 );
ck( 'and the username of a yes that a change ended', array( $got['data'][0]['data'] ?? null, count( $got['data'] ) ), array( array( array( 'name' => 'WordPress.org username they had agreed to be shown under before it changed', 'value' => 'adaexample-1' ) ), 1 ) );
$erased = array();
ck( 'the erasure removes that as well, and says which username is gone', array( call_user_func( $erase, 'ada@example.org', 1 )['items_removed'], noted( GRADUATE ), $erased ), array( true, '', array( 'adaexample-1' ) ) );
agreed( GRADUATE, 'adaexample' );
ck( 'nothing for a person who did not agree, for an address no account holds, and on a second page', array( call_user_func( $export, 'tove@example.org', 1 )['data'], call_user_func( $export, 'nobody@example.org', 1 )['data'], call_user_func( $export, 'ada@example.org', 2 )['data'] ), array( array(), array(), array() ) );
ck( 'the erasure removes it, once', array( call_user_func( $erase, 'ada@example.org', 1 ), holds( GRADUATE ), shown(), call_user_func( $erase, 'ada@example.org', 1 ) ), array( array( 'items_removed' => true, 'items_retained' => false, 'messages' => array(), 'done' => true ), false, array(), array( 'items_removed' => false, 'items_retained' => false, 'messages' => array(), 'done' => true ) ) );

// ---- The card ------------------------------------------------------------------------------------

echo "\n=== On the card ===\n";

/** My profile as the Student Report Card draws it, by the card's own method. */
function profile( array $program, $student, $viewer ) {
	next_request();
	$GLOBALS['uid'] = $viewer;
	$draw           = new ReflectionMethod( 'WPCPM_Students_Dashboard', 'render_program' );
	if ( PHP_VERSION_ID < 80100 ) {
		$draw->setAccessible( true );
	}
	WPCPM_UI::enter( 'report-cards' );
	ob_start();
	$draw->invoke( null, $program, get_userdata( $student ), get_userdata( $viewer ) );
	$html = (string) ob_get_clean();
	WPCPM_UI::leave();
	return $html;
}

$details = array( 'program' => 'Graduated', 'username' => 'adaexample', 'email' => 'ada@example.org' );
$drawn   = profile( $details, GRADUATE, GRADUATE );
ck( 'the box is the last thing under My profile, inside its block', array( strpos( $drawn, 'My profile' ) < strpos( $drawn, 'id="wpcpm-impact"' ), strrpos( $drawn, '</table>' ) < strpos( $drawn, 'id="wpcpm-impact"' ), substr_count( $drawn, 'id="wpcpm-impact"' ), '</section>' === substr( $drawn, -10 ) ), array( true, true, 1, true ) );
ck( 'and stands there before the program details are read', substr_count( profile( array(), GRADUATE, GRADUATE ), 'id="wpcpm-impact"' ), 1 );
ck( 'an Administrator on that card gets the choice and no box', array( substr_count( profile( $details, GRADUATE, ADMIN ), 'id="wpcpm-impact"' ), substr_count( profile( $details, GRADUATE, ADMIN ), 'type="checkbox"' ) ), array( 1, 0 ) );
ck( 'a student before graduation has no trace of it', array( strpos( profile( $details, ENROLLED, ENROLLED ), 'wpcpm-impact' ), strpos( profile( array(), PENDING, PENDING ), 'wpcpm-impact' ) ), array( false, false ) );
ck( 'the My programs view hands the profile who reads it', substr_count( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-dashboard.php' ), 'self::render_program( $program, $student, $viewer );' ), 1 );

ck( 'no email was sent by any of it', $GLOBALS['mails'], array() );
$source = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-impact-consent.php' );
ck( 'no dash a copy rule refuses, in the class or this suite', (bool) preg_match( '/\x{2014}|\x{2013}/u', $source . file_get_contents( __FILE__ ) ), false );

// ---- The layout harness's drawings ----------------------------------------------------------------

if ( function_exists( 'wpcpm_layout_keep' ) ) {
	$grid = static function ( $student, $viewer ) use ( $details ) { return '<div class="wpcpm-student__grid">' . profile( $details, $student, $viewer ) . '</div>'; };
	unset( $GLOBALS['umeta'][ GRADUATE ]['wpcpm_impact_shown'] );
	wpcpm_layout_keep( 'Student Impact: a graduate who has not agreed', $grid( GRADUATE, GRADUATE ), 'student/program' );
	wpcpm_layout_keep( 'Student Impact: a graduate with no username, their form asks for it', $grid( NO_NAME, NO_NAME ), 'student/program' );
	wpcpm_layout_keep( 'Student Impact: a graduate with no username, to write in', $grid( NOT_ASKED, NOT_ASKED ), 'student/program' );
	press( GRADUATE, GRADUATE, true );
	wpcpm_layout_keep( 'Student Impact: a graduate, saved', $grid( GRADUATE, GRADUATE ), 'student/program' );
	change( $e_ada, 'username', 'adaexample-2' );
	wpcpm_layout_keep( 'Student Impact: a graduate whose username changed', $grid( GRADUATE, GRADUATE ), 'student/program' );
	wpcpm_layout_keep( 'Student Impact: an Administrator, the username changed', $grid( GRADUATE, ADMIN ), 'student/program' );
	change( $e_ada, 'username', 'toveexample' );
	press( GRADUATE, GRADUATE, true );
	wpcpm_layout_keep( 'Student Impact: a graduate whose username somebody else has, refused', $grid( GRADUATE, GRADUATE ), 'student/program' );
	change( $e_ada, 'username', 'adaexample' );
	press( GRADUATE, GRADUATE, true );
	wpcpm_layout_keep( 'Student Impact: an Administrator, agreed', $grid( GRADUATE, ADMIN ), 'student/program' );
	press( ADMIN, GRADUATE, false, array( 'wpcpm_confirmed' => '1' ) );
	wpcpm_layout_keep( 'Student Impact: an Administrator, taken off', $grid( GRADUATE, ADMIN ), 'student/program' );
}

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );

exit( $fails ? 1 : 0 );
