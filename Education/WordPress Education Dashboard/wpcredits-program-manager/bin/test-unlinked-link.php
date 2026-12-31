<?php
/**
 * The unlinked-row link control on the manager reconciliation card.
 *
 * Three Students rows name no institution. A program manager links one to an institution from
 * this card, and no institution ever does: the import collapses every hit outside a school's
 * own roster into one neutral refusal precisely so that a school cannot walk the base address
 * by address, and a self-service adopt control would hand it that back.
 *
 * What each block pins, and why it is worth pinning:
 *
 * - **The write this control makes is what fires an automation.** `Add students to Students
 *   Reports and Feedback` creates a Students Reports row and a Feedback row as soon as a
 *   Students row holds a name, an address, an institution link and a mentor at one of five
 *   statuses. A row that already has the other three is one write away from firing it, and
 *   that write is this link. So a row carrying a mentor at one of those statuses is refused,
 *   and so is a row whose address already has a Students Reports row. Those two refusals are
 *   the whole of why this control is a manager's and not a school's.
 * - Both are decided against a **live** read. `wpcpm_roster_unlinked` is as old as the last
 *   sync, and a mentor assigned in the base an hour ago is exactly the case that turns a row
 *   the card offered into a row the handler must refuse.
 * - A refused row is not written: no PATCH, no roster row, no audit entry, nothing.
 * - One rule, asked twice. The card asks it of the index row so it does not offer a control
 *   that would be refused; the handler asks the same function of the live record. Written
 *   once, so the two cannot drift into telling a manager different things about one row.
 * - The handler runs the capability, then `check_admin_referer()`, then
 *   `WPCPM_Institution_Policy::decide()` (spec 5.4), and the order assertions fail when one of
 *   the three is missing rather than passing on `false < 12`.
 * - The nonce is keyed to the Students row, so a token taken from the control of a row the
 *   site is willing to link is not a token for the row beside it.
 * - Airtable failing to answer is not "there is no second row": every read failure ends with
 *   nothing written.
 * - The PATCH carries the institution link and no other cell. Every other cell on that row is
 *   somebody else's writing.
 * - The institution is picked in the one field for a long list (1.123.29), its ids the row's, so
 *   two forms on one page never share one, and the list leaves out the SPAM records.
 *
 * Run from the plugin root:  php bin/test-unlinked-link.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['opts']     = array();
$GLOBALS['umeta']    = array();
$GLOBALS['users']    = array();
$GLOBALS['posts']    = array();
$GLOBALS['pmeta']    = array();
$GLOBALS['uid']      = 0;
$GLOBALS['manage']   = array();
$GLOBALS['index']    = array();
$GLOBALS['unlinked'] = array();
$GLOBALS['inserted'] = array();
$GLOBALS['nonces']   = array();

// Every request the client was asked to make, and the answers it was told to give.
$GLOBALS['at'] = array(
	'reads'        => array(),
	'pages'        => array(),
	'writes'       => array(),
	'records'      => array(),
	'page'         => array(),
	'record_error' => false,
	'page_error'   => false,
	'write_error'  => false,
);

class WP_Error {
	private $code, $message, $data;
	public function __construct( $c = '', $m = '', $d = array() ) { $this->code = $c; $this->message = $m; $this->data = $d; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}
class WP_User {
	public $ID = 0, $display_name = '', $user_email = '', $user_login = '', $roles = array();
	public function __construct( $id = 0, $name = '', $email = '', $roles = array() ) {
		$this->ID = $id; $this->display_name = $name; $this->user_email = $email;
		$this->user_login = strtolower( str_replace( ' ', '', $name ) ); $this->roles = $roles;
	}
	public function exists() { return $this->ID > 0; }
}
class WP_Post {
	public $ID = 0, $post_title = '', $post_content = '', $post_type = '', $post_status = 'publish', $post_author = 0, $post_date_gmt = '';
}
/** The one query the card makes itself; this suite is about the list below it. */
class WP_User_Query {
	public function __construct( $args = array() ) {}
	public function get_results() { return array(); }
}

function is_wp_error( $t ) { return $t instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function _x( $s, $c, $d = null ) { return $s; }
function _n( $s, $p, $n, $d = null ) { return 1 === (int) $n ? $s : $p; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_attr__( $s, $d = null ) { return esc_html( $s ); }
function esc_url( $s ) { return (string) $s; }
function wp_json_encode( $v ) { return json_encode( $v ); }
function sanitize_text_field( $s ) { return trim( str_replace( array( "\r", "\n" ), '', strip_tags( (string) $s ) ) ); }
function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function sanitize_email( $e ) { return trim( (string) $e ); }
function is_email( $e ) { return (bool) filter_var( (string) $e, FILTER_VALIDATE_EMAIL ); }
function wp_unslash( $v ) { return $v; }
function absint( $v ) { return abs( (int) $v ); }
function add_action( $h, $c = null, $p = 10, $n = 1 ) { $GLOBALS['hooks'][] = $h; }
function register_post_type() {}
function number_format_i18n( $n, $d = 0 ) { return (string) $n; }
function human_time_diff( $a, $b = 0 ) { return '4 hours'; }
function wp_date( $f, $t = null ) { return gmdate( $f, null === $t ? 1756800000 : $t ); }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ] ); return true; }
function get_user_meta( $id, $k, $single = false ) { return $GLOBALS['umeta'][ (int) $id ][ $k ] ?? ''; }
function update_user_meta( $id, $k, $v ) { $GLOBALS['umeta'][ (int) $id ][ $k ] = $v; return true; }
// The flash slashes what it writes for core's user meta, which unslashes it; this one keeps what it
// is handed, so the slash is the identity here (bin/test-flash.php holds the flash to core's).
function wp_slash( $v ) { return $v; }
function delete_user_meta( $id, $k ) { unset( $GLOBALS['umeta'][ (int) $id ][ $k ] ); return true; }
function get_current_user_id() { return $GLOBALS['uid']; }
function wp_get_current_user() { return $GLOBALS['users'][ $GLOBALS['uid'] ] ?? new WP_User( 0 ); }
require_once __DIR__ . '/stubs/caps.php';
function get_user_by( $field, $value ) {
	foreach ( $GLOBALS['users'] as $user ) {
		if ( 'id' === $field && $user->ID === (int) $value ) { return $user; }
		if ( 'email' === $field && 0 === strcasecmp( (string) $user->user_email, (string) $value ) ) { return $user; }
	}
	return false;
}
function wp_insert_post( $a, $error = false ) {
	static $next = 500;
	// The database refusing the next inserts, as many as a check asks for.
	if ( ! empty( $GLOBALS['insert_fails'] ) ) {
		--$GLOBALS['insert_fails'];
		return new WP_Error( 'db_insert_error', 'Could not insert post into the database.' );
	}
	$post                          = new WP_Post();
	$post->ID                      = ++$next;
	$post->post_title              = $a['post_title'] ?? '';
	$post->post_content            = $a['post_content'] ?? '';
	$post->post_type               = $a['post_type'] ?? 'post';
	$post->post_status             = $a['post_status'] ?? 'publish';
	$post->post_author             = (int) ( $a['post_author'] ?? 0 );
	$GLOBALS['posts'][ $post->ID ] = $post;
	return $post->ID;
}

// As core's update: the fields given set on the post already there, kept as the insert keeps them; its ID, or 0 for
// none. Since eraser fix 7 a history row's words are written by one, after the key that lists the row.
function wp_update_post( $postarr, $wp_error = false ) {
	$id = (int) ( $postarr['ID'] ?? 0 );
	if ( ! isset( $GLOBALS['posts'][ $id ] ) ) { return $wp_error ? new WP_Error( 'invalid_post', 'no post' ) : 0; }
	foreach ( array( 'post_title', 'post_content', 'post_status' ) as $field ) {
		if ( isset( $postarr[ $field ] ) ) { $GLOBALS['posts'][ $id ]->$field = $postarr[ $field ]; }
	}
	return $id;
}
function get_post_meta( $id, $key = '', $single = false ) {
	$rows = $GLOBALS['pmeta'][ (int) $id ][ $key ] ?? array();
	return $single ? ( $rows ? $rows[0] : '' ) : $rows;
}
// A meta key a check lets the database write only so many more times, then refuses.
function update_post_meta( $id, $key, $value ) {
	if ( isset( $GLOBALS['meta_writes_left'][ $key ] ) ) {
		if ( $GLOBALS['meta_writes_left'][ $key ] <= 0 ) { return false; }
		--$GLOBALS['meta_writes_left'][ $key ];
	}
	$GLOBALS['pmeta'][ (int) $id ][ $key ] = array( $value );
	return true;
}
// The record's own store asks for its posts by type, status, author and one meta pair, in post ID order, IDs when asked:
// answered from `$GLOBALS['posts']` for that type alone, so every other query answers nothing, as before.
function get_posts( $a = array() ) {
	if ( 'wpcpm_enrollment' !== ( $a['post_type'] ?? '' ) ) { return array(); }
	$out = array();
	foreach ( $GLOBALS['posts'] as $post ) {
		if ( $post->post_type !== $a['post_type'] ) { continue; }
		if ( isset( $a['post_status'] ) && ! in_array( $post->post_status, (array) $a['post_status'], true ) ) { continue; }
		if ( isset( $a['author'] ) && (int) $post->post_author !== (int) $a['author'] ) { continue; }
		if ( isset( $a['author__in'] ) && ! in_array( (int) $post->post_author, array_map( 'intval', (array) $a['author__in'] ), true ) ) { continue; }
		if ( isset( $a['meta_key'] ) ) {
			$rows = $GLOBALS['pmeta'][ $post->ID ][ $a['meta_key'] ] ?? array();
			$low  = array_map( static function ( $r ) { return is_scalar( $r ) ? strtolower( (string) $r ) : ''; }, $rows );
			if ( array() === $rows || ( isset( $a['meta_value'] ) && ! in_array( strtolower( (string) $a['meta_value'] ), $low, true ) ) ) { continue; }
		}
		$out[] = $post;
	}
	usort( $out, static function ( $x, $y ) { return $x->ID - $y->ID; } );
	return ( isset( $a['fields'] ) && 'ids' === $a['fields'] ) ? array_map( static function ( $p ) { return $p->ID; }, $out ) : $out;
}
/** Records what the nonce was keyed to, which is half of what the order assertions read. */
function check_admin_referer( $a = -1, $q = '_wpnonce' ) {
	$GLOBALS['nonces'][] = $a;
	if ( ! empty( $GLOBALS['nonce_fails'] ) ) { throw new Exception( 'nonce:' . $a ); }
	return true;
}
function wp_nonce_field( $a = '', $n = '_wpnonce', $r = true, $e = true ) { echo '<input type="hidden" name="_wpnonce" value="nonce-' . esc_attr( $a ) . '" />'; }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
// The way back to a tab of the screen, which the handler builds with the one argument core's takes.
function add_query_arg( $k, $v = '', $u = '' ) { return $u . ( false === strpos( $u, '?' ) ? '?' : '&' ) . $k . '=' . $v; }
function home_url( $p = '/' ) { return 'https://example.test' . $p; }
function wp_safe_redirect( $to ) { throw new Exception( 'redirect:' . $to ); }
function wp_die( $m = '', $c = 0 ) { throw new Exception( 'wp_die:' . $m ); }
// What the Link picker's one field reaches of WordPress (`WPCPM_Dashboards::render_combo()`): core's
// `selected()`, a string comparison as core's is, and the script it registers and enqueues, recorded.
$GLOBALS['registered'] = array();
$GLOBALS['enqueued']   = array();
function selected( $a, $b, $echo = true ) {
	$out = ( (string) $a === (string) $b ) ? " selected='selected'" : '';
	if ( $echo ) { echo $out; }
	return $out;
}
function wp_register_script( $h, $src, $deps = array(), $ver = false, $footer = false ) { $GLOBALS['registered'][ $h ] = $src; }
function wp_script_is( $h, $list = 'enqueued' ) { return 'registered' === $list ? isset( $GLOBALS['registered'][ $h ] ) : in_array( $h, $GLOBALS['enqueued'], true ); }
function wp_enqueue_script( $h ) { $GLOBALS['enqueued'][] = $h; }
function remove_accents( $text, $locale = '' ) { return (string) $text; }

define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/' );
define( 'WPCPM_VERSION', 'test' );

// Declares add_filter() and apply_filters(), which run what is hooked: the program map is made of filters.
require_once __DIR__ . '/stubs/compiled-seeds.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-request.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-flash.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-form-errors.php';
// The real one field for a long list, which the Link picker is drawn with.
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboards.php';

/* ---- the other pieces, stubbed to their contracts ----------------------- */

if ( ! class_exists( 'WPCPM_Mentors_Sync' ) ) {
	class WPCPM_Mentors_Sync {
		const RECORD_ID_PATTERN = '/^rec[A-Za-z0-9]{14}$/';
		public static function is_record_id( $v ) { return (bool) preg_match( self::RECORD_ID_PATTERN, trim( (string) $v ) ); }
		public static function wporg_username( $raw ) { return trim( (string) $raw, '/ ' ); }
		/**
		 * The column names, spelled as the base spells them.
		 *
		 * `Educational Institutions` is plural with a capital I on the Students table and
		 * singular with a small one on Students Reports, and `Tutor ` ends in a space. All
		 * three are pinned here because a handler that guessed at one of them would write
		 * nothing and report success.
		 */
		public static function fields() {
			return array(
				'student_record_name' => 'Full Name',
				'student_email'       => 'Email',
				'student_status'      => 'Status',
				'student_institution' => 'Educational Institutions',
				'student_start'       => 'Start Date',
				'student_end'         => 'End Date',
				'student_mentor'      => 'Mentor',
				'student_profile'     => 'WP Profile',
				'student_study'       => 'Your field of study',
				'student_tutor'       => 'Tutor ',
				'student_import_key'  => 'Site import key',
				'report_email'        => 'Email',
				'report_instituton'   => 'Educational institution',
			);
		}
	}
}

if ( ! class_exists( 'WPCPM_Students_Sync' ) ) {
	/** The three keys the reconciliation card's own query reads. */
	class WPCPM_Students_Sync {
		const META_INSTITUTION = 'wpcpm_student_institution';
		const META_ACTIVE      = 'wpcpm_student_active';
		const META_PROGRAM     = 'wpcpm_student_program';
	}
}

if ( ! class_exists( 'WPCPM_Settings' ) ) {
	class WPCPM_Settings {
		public static function get() {
			return array(
				'students_table' => 'tbla8GZg5x6NY7aWt',
				'reports_table'  => 'tbljYkkVGbeoaWEtY',
			);
		}
		public static function get_value( $key ) { $s = self::get(); return $s[ $key ] ?? ''; }
		public static function is_connected() { return true; }
	}
}

if ( ! class_exists( 'WPCPM_Institutions_Index' ) ) {
	class WPCPM_Institutions_Index {
		public static function rows() { return $GLOBALS['index']; }
		public static function row( $r ) { return $GLOBALS['index'][ $r ] ?? null; }
		public static function has( $r ) { return isset( $GLOBALS['index'][ $r ] ); }
		public static function read() { return array( 'v' => 1, 'read' => 1756800000, 'rows' => $GLOBALS['index'] ); }
		// The record of institutions is Airtable's here unless a check says the site keeps it (asked since 1.123.102).
		public static function on_site() { return ! empty( $GLOBALS['institutions_on_site'] ); }
	}
}

if ( ! class_exists( 'WPCPM_Roster_Index' ) ) {
	/**
	 * The index, with the one write this control makes recorded rather than stored.
	 *
	 * `insert()` is what puts a linked student on their new roster before the next sync run, so
	 * a refusal that reached it would be a student filed under a school by a write that never
	 * landed. Recorded so the refusal assertions can say it did not happen.
	 */
	class WPCPM_Roster_Index {
		public static function unlinked() { return $GLOBALS['unlinked']; }
		public static function rows( $id ) { return array(); }
		public static function counts() {
			return array( 'v' => 1, 'read' => 1756796400, 'institutions' => array(), 'reconciliation' => array() );
		}
		public static function insert( $id, array $row ) { $GLOBALS['inserted'][] = array( $id, $row ); }
	}
}

if ( ! class_exists( 'WPCPM_Institution_Members' ) ) {
	/**
	 * Membership, which this control never rests on.
	 *
	 * Linking is manager-only, so the policy answers on the manager ground every time and the
	 * member ground is never the one that decides. Answering "no memberships" is therefore the
	 * honest contract for this suite: if a refusal here ever started depending on this, the
	 * fence would have grown a route the card does not draw.
	 */
	class WPCPM_Institution_Members {
		const META_RECORD_ID = 'wpcpm_institution_record_id';
		public static function memberships_of( $user ) { return array(); }
		public static function institution_of( $user ) { return ''; }
	}
}

if ( ! class_exists( 'WPCPM_Institution_Agreement' ) ) {
	/** The gate the member ground applies. A manager passes every action without it. */
	class WPCPM_Institution_Agreement {
		public static function is_settled( $id ) { return true; }
	}
}

if ( ! class_exists( 'WPCPM_Airtable' ) ) {
	/**
	 * The client, recording every request and answering whatever the scenario set.
	 *
	 * The point of most of these assertions is what it was **not** asked to do: a refused row
	 * leaves `writes` empty, and a read that fails leaves it empty too.
	 */
	class WPCPM_Airtable {
		public function __construct( $settings = null ) {}
		public function get_record( $table, $record_id ) {
			$GLOBALS['at']['reads'][] = array( $table, $record_id );
			if ( $GLOBALS['at']['record_error'] ) {
				return new WP_Error( 'wpcpm_airtable_http', 'Airtable did not answer.' );
			}
			return array(
				'id'     => $record_id,
				'fields' => $GLOBALS['at']['records'][ $record_id ] ?? array(),
			);
		}
		public function fetch_page( $table, array $args = array() ) {
			$GLOBALS['at']['pages'][] = array( $table, $args['formula'] ?? '', $args['fields'] ?? array() );
			if ( $GLOBALS['at']['page_error'] ) {
				return new WP_Error( 'wpcpm_airtable_http', 'Airtable did not answer.' );
			}
			return array( 'records' => $GLOBALS['at']['page'], 'offset' => null );
		}
		public function update_records( $table, array $records ) {
			$GLOBALS['at']['writes'][] = array( $table, $records );
			if ( $GLOBALS['at']['write_error'] ) {
				return new WP_Error( 'wpcpm_airtable_422', 'INVALID_VALUE_FOR_COLUMN' );
			}
			$out = array();
			foreach ( $records as $record ) { $out[ $record['id'] ] = true; }
			return $out;
		}
		/** The real one lowercases both sides when the flag is set; so does this. */
		public function formula_in( $field, array $values, $lower = false ) {
			$values = array_values( array_filter( array_map( 'strval', $values ), 'strlen' ) );
			if ( empty( $values ) ) { return ''; }
			$needle = $lower ? strtolower( $values[0] ) : $values[0];
			return sprintf( "%s({%s}) = '%s'", $lower ? 'LOWER' : '', $field, $needle );
		}
		public static function flatten( $value, $glue = ', ' ) {
			if ( is_array( $value ) ) {
				if ( isset( $value['name'] ) && is_scalar( $value['name'] ) ) { return (string) $value['name']; }
				$parts = array();
				foreach ( $value as $item ) {
					if ( is_scalar( $item ) ) { $parts[] = (string) $item; } elseif ( is_array( $item ) && isset( $item['name'] ) ) { $parts[] = (string) $item['name']; }
				}
				return implode( $glue, array_filter( $parts, 'strlen' ) );
			}
			return is_scalar( $value ) ? (string) $value : '';
		}
		public static function link_ids( $value ) {
			if ( ! is_array( $value ) ) { return array(); }
			$ids = array();
			foreach ( $value as $item ) {
				if ( is_string( $item ) && 0 === strpos( $item, 'rec' ) ) { $ids[] = $item; } elseif ( is_array( $item ) && ! empty( $item['id'] ) ) { $ids[] = (string) $item['id']; }
			}
			return $ids;
		}
	}
}

require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-audit.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-policy.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-module.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sync-module.php';
// Before the Institutions module, which uses it: PHP declares a class only once its traits are.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/trait-wpcpm-accounts-screen.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions.php';
// Run again by its own check below with the freeze loaded and no freeze stored, so every case answers as it did before
// the freeze existed both with the class and without it.
if ( in_array( 'loaded', array_slice( $argv, 1 ), true ) ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-move-card.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-freeze.php';
}
// The real rule for a test name, which the one helper asks (Ruling 21), and the helper itself.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsors-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-test-institutions.php';

/* ---- runner ------------------------------------------------------------- */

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

function has( $haystack, $needle ) { return false !== strpos( (string) $haystack, (string) $needle ); }

/**
 * Whether one call comes before another in a method body, with both of them present.
 *
 * `strpos()` answers a missing needle with false, and `false < 12` is true in PHP, so an order
 * assertion written that way goes on saying ok for a method that has lost the very check it
 * was meant to pin. Absence is the answer no, whichever of the two is missing.
 *
 * @param string $body   The method body.
 * @param string $first  The call that must come first.
 * @param string $second The call that must follow it.
 * @return bool
 */
function before( $body, $first, $second ) {
	$one = strpos( (string) $body, $first );
	$two = strpos( (string) $body, $second );

	return false !== $one && false !== $two && $one < $two;
}

/**
 * The body of one method, by brace depth: enough to read the order of two calls.
 *
 * @param string $source File contents.
 * @param string $name   Method name.
 * @return string|null
 */
function method_body( $source, $name ) {
	if ( ! preg_match( '/function\s+' . preg_quote( $name, '/' ) . '\s*\([^)]*\)\s*(?::\s*[^{]+)?\{/', $source, $m, PREG_OFFSET_CAPTURE ) ) {
		return null;
	}
	$offset = $m[0][1] + strlen( $m[0][0] );
	$depth  = 1;
	$end    = $offset;
	$length = strlen( $source );
	while ( $end < $length && $depth > 0 ) {
		if ( '{' === $source[ $end ] ) { ++$depth; } elseif ( '}' === $source[ $end ] ) { --$depth; }
		++$end;
	}
	return substr( $source, $offset, $end - $offset - 1 );
}

/**
 * A private method of the module, callable, built once per name.
 *
 * @param string $name Method name.
 * @return ReflectionMethod
 */
function method( $name ) {
	static $built = array();

	if ( ! isset( $built[ $name ] ) ) {
		$built[ $name ] = new ReflectionMethod( 'WPCPM_Institutions', $name );

		// Needed on PHP 7.4, which this plugin still supports; a no-op since 8.1 and
		// deprecated in 8.5, where calling it unconditionally prints a notice per call.
		if ( PHP_VERSION_ID < 80100 ) {
			$built[ $name ]->setAccessible( true );
		}
	}

	return $built[ $name ];
}

/** The shared rule, asked the way the card asks it. */
function blocked( array $row ) {
	return method( 'link_block' )->invoke( null, $row );
}

/** The reconciliation card's HTML, drawn for one manager. */
function render_card( $viewer ) {
	$GLOBALS['uid'] = (int) $viewer;

	ob_start();
	method( 'render_reconciliation' )->invokeArgs(
		new WPCPM_Institutions(),
		array( WPCPM_Roster_Index::counts(), WPCPM_Institutions_Index::read(), array( 'contact_not_member' => 0 ) )
	);

	return (string) ob_get_clean();
}

/**
 * Press Link as one user with one posted form, and say how the handler ended.
 *
 * Every recording is cleared first, the queued outcome included, so "nothing was written" and
 * "it was refused for this reason" are statements about this press rather than about whatever
 * the press before it left lying in user meta.
 *
 * @param int   $viewer Acting user ID.
 * @param array $post   The posted form.
 * @return string 'redirect:...' or 'wp_die:...' or ''.
 */
function press_link( $viewer, array $post ) {
	$GLOBALS['uid']          = (int) $viewer;
	$GLOBALS['nonces']       = array();
	$GLOBALS['inserted']     = array();
	$GLOBALS['posts']        = array();
	$GLOBALS['at']['reads']  = array();
	$GLOBALS['at']['pages']  = array();
	$GLOBALS['at']['writes'] = array();
	unset( $GLOBALS['umeta'][ (int) $viewer ]['wpcpm_flash'] );
	// phpcs:ignore WordPress.Security.NonceVerification.Missing
	$_POST = $post;

	$went = '';

	try {
		( new WPCPM_Institutions() )->handle_link();
	} catch ( Exception $e ) {
		$went = $e->getMessage();
	}

	// Every press of the run, kept and never cleared: how it ended, what it read, wrote and inserted, its outcome and
	// its rows. With the setting off the whole run's presses are pinned to what the code before the site's record answered.
	$GLOBALS['press_log'][] = array( $went, $GLOBALS['at']['reads'], $GLOBALS['at']['pages'], $GLOBALS['at']['writes'], $GLOBALS['inserted'], outcome( $viewer ), audit_rows() );

	return $went;
}

/** The queued outcome for one user, read without consuming it. */
function outcome( $viewer ) {
	return $GLOBALS['umeta'][ (int) $viewer ]['wpcpm_flash']['institutions_link'] ?? null;
}

/** Just the outcome's slug. */
function outcome_status( $viewer ) {
	$flash = outcome( $viewer );

	return is_array( $flash ) ? $flash['status'] : '';
}

/** Every audit row written, as kind and institution. */
function audit_rows() {
	$rows = array();

	foreach ( $GLOBALS['posts'] as $id => $post ) {
		if ( WPCPM_Institution_Audit::POST_TYPE !== $post->post_type ) { continue; }
		$rows[] = array(
			get_post_meta( $id, WPCPM_Institution_Audit::META_KIND, true ),
			get_post_meta( $id, WPCPM_Institution_Audit::META_INSTITUTION, true ),
			get_post_meta( $id, WPCPM_Institution_Audit::META_GROUND, true ),
			get_post_meta( $id, WPCPM_Institution_Audit::META_EVIDENCE, true ),
			get_post_meta( $id, WPCPM_Institution_Audit::META_SUBJECT, true ),
		);
	}

	return $rows;
}

/* ---- fixtures ------------------------------------------------------------ */

$A = 'recSEED0000000001'; // The TEST institution, which is what the module is built against.
$B = 'recSEED0000000002';
$C = 'recZZZZZZZZZZZZZZ'; // Well-formed, never indexed.

// Five Students rows with no institution, one per shape the card has to tell apart.
$CLEAN     = 'recCLEAN000000001';
$MENTORED  = 'recMENTOR00000001';
$REPORTED  = 'recREPORT00000001';
$NOEMAIL   = 'recNOEMAIL0000001';
$MALFORMED = 'recBAD';

// Two SPAM records, one stored with a space after the stage, which the Link picker leaves out, and one
// that is not moving forward, which it keeps: a student filed long ago may belong to it.
$SPAM        = 'recSPAMINST000001';
$SPACED_SPAM = 'recSPAMINST000002';
$STOPPED     = 'recSTOPPED0000001';

$GLOBALS['index'] = array(
	$A           => array( 'record_id' => $A, 'name' => 'TEST - Institution 20 ', 'stage' => 'Confirmed' ),
	$B           => array( 'record_id' => $B, 'name' => 'Universidad Example', 'stage' => 'Confirmed' ),
	$SPAM        => array( 'record_id' => $SPAM, 'name' => 'Spam Institute', 'stage' => 'SPAM' ),
	$SPACED_SPAM => array( 'record_id' => $SPACED_SPAM, 'name' => 'Spaced Spam Institute', 'stage' => 'SPAM ' ),
	$STOPPED     => array( 'record_id' => $STOPPED, 'name' => 'Stopped School', 'stage' => 'Not Moving Forward' ),
);

/**
 * One row in the roster index's shape.
 *
 * @param string $record_id Students record ID.
 * @param array  $changes   What this row differs by.
 * @return array
 */
function roster_row( $record_id, array $changes = array() ) {
	return array_merge(
		array(
			'record_id'      => $record_id,
			'name'           => 'A Student',
			'email'          => 'a@example.test',
			'email_key'      => 'a@example.test',
			'status'         => 'Not moving forward',
			'institution'    => '',
			'start'          => '2026-02-01',
			'end'            => '',
			'has_mentor'     => false,
			'username'       => '',
			'field_of_study' => '',
			'tutor'          => '',
			'import_key'     => '',
			'reports'        => array(),
			'user_id'        => 0,
		),
		$changes
	);
}

$GLOBALS['unlinked'] = array(
	$CLEAN     => roster_row( $CLEAN, array( 'name' => 'Clean Row', 'email' => 'clean@example.test', 'email_key' => 'clean@example.test' ) ),
	$MENTORED  => roster_row( $MENTORED, array( 'name' => 'Mentored Row', 'email' => 'mentored@example.test', 'email_key' => 'mentored@example.test', 'status' => 'In Sensei', 'has_mentor' => true ) ),
	$REPORTED  => roster_row( $REPORTED, array( 'name' => 'Reported Row', 'email' => 'reported@example.test', 'email_key' => 'reported@example.test', 'reports' => array( 'recRPT00000000001' ) ) ),
	$NOEMAIL   => roster_row( $NOEMAIL, array( 'name' => 'No Address Row', 'email' => '', 'email_key' => '' ) ),
	$MALFORMED => roster_row( $MALFORMED, array( 'name' => 'Malformed Row' ) ),
);

$GLOBALS['users'] = array(
	1 => new WP_User( 1, 'Ada Admin', 'admin@example.test', array( 'administrator' ) ),
	2 => new WP_User( 2, 'Max Manager', 'max@example.test', array( 'administrator' ) ),
	3 => new WP_User( 3, 'Pia Program', 'pia@example.test', array( 'administrator' ) ),
	9 => new WP_User( 9, 'Sam School', 'sam@example.test', array( 'wpcpm_institution' ) ),
);
$GLOBALS['manage'] = array( 1, 2, 3, 4 );

/**
 * A live Students record, in the shape the API returns one.
 *
 * @param array $changes Cells that differ from a clean unlinked row.
 * @return array
 */
function live_row( array $changes = array() ) {
	return array_merge(
		array(
			'Full Name' => 'Clean Row',
			'Email'     => 'Clean@example.test',
			'Status'    => 'Not moving forward',
			'WP Profile' => 'https://profiles.wordpress.org/student-one/',
		),
		$changes
	);
}

$GLOBALS['at']['records'] = array(
	$CLEAN    => live_row(),
	$MENTORED => live_row( array( 'Status' => 'In Sensei', 'Mentor' => array( 'recMNT00000000001' ) ) ),
	$REPORTED => live_row( array( 'Email' => 'reported@example.test' ) ),
	$NOEMAIL  => live_row( array( 'Email' => '' ) ),
);

/* ---- the rule the card and the handler share ---------------------------- */

echo "\n=== One rule, asked of the index row and of the live record ===\n";

ck( 'a row with no institution, no mentor and no reports row may be linked', blocked( roster_row( $CLEAN ) ), '' );

// The refusal this whole control exists for. `Add students to Students Reports and Feedback`
// fires the moment the fourth condition is met, and the link is the fourth condition. The
// five statuses are the automation's Status condition as read on 10 September 2026.
// `Designer Track` was missing from the constant until 1.99.3, which left a mentored Designer
// Track row guarded by the address check alone.
foreach ( array( 'In Sensei', 'In Sensei Self-onboarding', 'In Sensei 50h', 'Developer Track', 'Designer Track' ) as $status ) {
	ck(
		'a mentored row at "' . $status . '" is refused: the link would fire the reports automation',
		blocked( roster_row( $CLEAN, array( 'has_mentor' => true, 'status' => $status ) ) ),
		'automation'
	);
}

// Both halves are needed, and neither on its own is this refusal: a mentor at a status the
// automation does not watch cannot fire it, and a watched status with nobody assigned cannot
// either. Refusing on one half alone would block rows a manager has every reason to link.
ck( 'a mentored row at a status the automation ignores is not refused for it', blocked( roster_row( $CLEAN, array( 'has_mentor' => true, 'status' => 'Graduate' ) ) ), '' );
ck( 'nor is an unmentored row at a watched status', blocked( roster_row( $CLEAN, array( 'status' => 'In Sensei' ) ) ), '' );

// The second refusal. A reports row for this address means the program already holds the
// record the automation would otherwise make, so the link would leave it holding two.
ck( 'a row whose address already has a Students Reports row is refused', blocked( roster_row( $CLEAN, array( 'reports' => array( 'recRPT00000000001' ) ) ) ), 'reports-row' );

// The address is the only join between the two tables, so a row without one cannot be checked
// at all. Refusing is not pedantry: passing would be the site saying "no second row exists"
// on the strength of a question it never asked.
ck( 'a row with no address is refused, because the reports check cannot be run', blocked( roster_row( $CLEAN, array( 'email' => '', 'email_key' => '' ) ) ), 'no-address' );

// This list is a copy of the base as it was at the last sync. A row somebody linked in
// Airtable this morning is not this control's business, and saying so names the sync as the
// fix rather than writing a link over a link.
ck( 'a row that already names an institution is refused', blocked( roster_row( $CLEAN, array( 'institution' => $B ) ) ), 'already-linked' );

// Order matters where two reasons are true at once: the cheaper answer must not hide the one
// that costs a request, and the one that is not this control's business at all comes first.
ck( 'a linked row that also has a mentor is answered as linked', blocked( roster_row( $CLEAN, array( 'institution' => $B, 'has_mentor' => true, 'status' => 'In Sensei' ) ) ), 'already-linked' );
ck( 'a mentored row that also has a reports row is answered as the automation refusal', blocked( roster_row( $CLEAN, array( 'has_mentor' => true, 'status' => 'In Sensei', 'reports' => array( 'recRPT00000000001' ) ) ) ), 'automation' );

/* ---- the card ------------------------------------------------------------ */

echo "\n=== The card ===\n";

$html = render_card( 1 );

ck( 'the list is drawn under an anchor the handler can return to', has( $html, '<h3 id="wpcpm-unlinked">Rows with no institution</h3>' ), true );
ck( 'every unlinked row is named with its status', array(
	has( $html, '<li>Clean Row <span class="wpcpm-inst-muted">Not moving forward</span>' ),
	has( $html, '<li>Mentored Row <span class="wpcpm-inst-muted">In Sensei</span>' ),
	has( $html, '<li>No Address Row <span class="wpcpm-inst-muted">Not moving forward</span>' ),
), array( true, true, true ) );

ck( 'the row that may be linked gets a control', has( $html, 'name="wpcpm_student" value="' . $CLEAN . '"' ), true );
ck( 'posting to the module\'s own action', has( $html, '<input type="hidden" name="action" value="wpcpm_institutions_link" />' ), true );

// Every control is on one page. A nonce keyed to the action rather than the row would let a
// token taken from the row the site is willing to link be posted for the row beside it, which
// is a row it refuses: the refusal would then rest on the markup, which is not a check.
ck( 'under a nonce keyed to that row', has( $html, 'value="nonce-wpcpm_institutions_link_' . $CLEAN . '"' ), true );

// The one field for a long list, as the Email log's filter by email is: labeled, taking typing and
// narrowing, the plain select still what the form sends without the script. It opens on its prompt,
// so a press with nothing chosen sends nothing the handler would link.
preg_match( '#<select name="wpcpm_institution" id="wpcpm-link-' . $CLEAN . '" autocomplete="off" required>(.*?)</select>#s', $html, $link_select );
ck( 'the institution is chosen from the index, not typed, in one field that takes typing, wrapped for the wp-admin field rules', array(
	has( $html, '<form class="wpcpm-inst-link wpcpm-admin-picker" method="post"' ),
	has( $html, '<div class="wpcpm-admin-combo"><label for="wpcpm-link-' . $CLEAN . '" id="wpcpm-link-' . $CLEAN . '-label">Institution to link this row to</label> <select name="wpcpm_institution" id="wpcpm-link-' . $CLEAN . '" autocomplete="off" required>' ),
	has( $html, '<input type="text" id="wpcpm-link-' . $CLEAN . '-input" class="wpcpm-dashboard__switcher-input" role="combobox"' ),
	has( $html, '</div> </div> <button type="submit" class="button">Link</button></form>' ),
	in_array( WPCPM_Dashboards::SWITCHER_SCRIPT, $GLOBALS['enqueued'], true ),
	0 === strpos( $link_select[1] ?? '', '<option value="" selected=\'selected\'>Choose an institution</option>' ),
	has( $link_select[1] ?? '', '<option value="' . $A . '">' ),
	has( $link_select[1] ?? '', '<option value="' . $B . '">Universidad Example</option>' ),
), array( true, true, true, true, true, true, true, true ) );

// A SPAM record is no institution a student belongs to. "SPAM " is SPAM too; Not Moving Forward stays.
ck( 'the picker leaves out the SPAM records, "SPAM " among them, and keeps the one not moving forward', array(
	array_keys( method( 'link_choices' )->invoke( null ) ),
	has( $link_select[1] ?? '', 'Spam Institute' ),
), array( array( $STOPPED, $A, $B ), false ) );

// Every Link form is on one page, one per row, so each field's ids are its row's.
ob_start();
method( 'render_link_form' )->invokeArgs( new WPCPM_Institutions(), array( $CLEAN, 'Clean Row', method( 'link_choices' )->invoke( null ) ) );
method( 'render_link_form' )->invokeArgs( new WPCPM_Institutions(), array( $NOEMAIL, 'No Address Row', method( 'link_choices' )->invoke( null ) ) );
$two_forms = (string) ob_get_clean();
preg_match_all( '#\sid="([^"]*)"#', $two_forms, $two_ids );
ck( 'two forms on one page carry distinct ids, each field\'s its own row\'s', array(
	array_keys( array_filter( array_count_values( $two_ids[1] ), function ( $n ) { return 1 !== $n; } ) ),
	has( $two_forms, 'id="wpcpm-link-' . $CLEAN . '"' ) && has( $two_forms, 'id="wpcpm-link-' . $NOEMAIL . '"' ),
	has( $two_forms, 'aria-controls="wpcpm-link-' . $NOEMAIL . '-list"' ),
), array( array(), true, true ) );

// Ten institution names in the base end in a space and two Confirmed records have no name at
// all. A picker that printed the stored string would show a manager two entries that look
// identical, which is how a student ends up filed under the wrong one of a near-pair.
// $A is a test institution (its name starts with TEST): its entry says so in words, where the picker takes text only (Ruling 20).
ck( 'and the names print trimmed, a test institution\'s with "(Test)" after it', array(
	has( $html, '<option value="' . $A . '">TEST - Institution 20 (Test)</option>' ),
	has( $html, '<option value="' . $A . '">TEST - Institution 20</option>' ),
	has( $html, '<option value="' . $B . '">Universidad Example</option>' ),
), array( true, false, true ) );

// The three rows the card will not offer a control for, each said in the words the handler
// would use if somebody pressed anyway.
ck( 'the mentored row gets the automation refusal instead of a control', array(
	has( $html, 'name="wpcpm_student" value="' . $MENTORED . '"' ),
	has( $html, 'This row carries a mentor and a status the Airtable automation watches' ),
), array( false, true ) );
ck( 'the row with a reports row gets that refusal', array(
	has( $html, 'name="wpcpm_student" value="' . $REPORTED . '"' ),
	has( $html, 'A Students Reports row already exists for this row&#039;s address' ),
), array( false, true ) );
ck( 'the row with no address gets that one', array(
	has( $html, 'name="wpcpm_student" value="' . $NOEMAIL . '"' ),
	has( $html, 'This row carries no address, and the address is the only join between the two tables' ),
), array( false, true ) );

// A stored option is not a guaranteed shape, and a row this site cannot address in Airtable is
// a row no control here could ever act on. It is listed, and the standing instruction is what
// it gets instead.
ck( 'a row with no usable record ID is listed and offered nothing', array(
	has( $html, '<li>Malformed Row <span class="wpcpm-inst-muted">Not moving forward</span></li>' ),
	has( $html, 'name="wpcpm_student" value="' . $MALFORMED . '"' ),
	has( $html, 'Set Educational Institutions on that row in Airtable.' ),
), array( true, false, true ) );

// Drawing the list costs no request. The card is one of eight on a screen a manager opens all
// day, and a control that paged the base per row would take the rate limit away from the syncs.
ck( 'and drawing the whole card asks Airtable nothing', array( $GLOBALS['at']['reads'], $GLOBALS['at']['pages'] ), array( array(), array() ) );

/* ---- the order every handler in this module runs in ---------------------- */

echo "\n=== Capability, nonce, policy, and only then the network ===\n";

$src     = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions.php' );
$handler = method_body( $src, 'handle_link' );
// verify() is the module base's: one copy for every module's screen, the sync modules' since 1.90.0.
$verify  = method_body( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-module.php' ), 'verify' );

ck( 'the handler carries the nonce and the policy, and verify() carries the capability', array(
	has( $handler, '$this->verify(' ),
	has( $verify, 'current_user_can' ),
	has( $verify, 'check_admin_referer' ),
	has( $handler, 'WPCPM_Institution_Policy::decide(' ),
), array( true, true, true, true ) );
ck( 'it verifies before it decides', before( $handler, '$this->verify(', 'WPCPM_Institution_Policy::decide(' ), true );
ck( 'and verify() checks the capability before the nonce', before( $verify, 'current_user_can', 'check_admin_referer' ), true );
ck( 'and decides before anything reaches Airtable', before( $handler, 'WPCPM_Institution_Policy::decide(', 'new WPCPM_Airtable' ), true );
ck( 'it asks about the action the import asks about', has( $handler, 'ACT_ADD_STUDENT' ), true );
ck( 'and refuses with the one refusal', has( $handler, 'WPCPM_Institution_Policy::refusal()' ), true );

// The order assertion above used to be `strpos( $body, 'a' ) < strpos( $body, 'b' )`, which
// passes with the first check deleted, because a missing needle is false and `false < 12` is
// true. Both directions are pinned so nobody writes the passing-when-broken form again.
$only_nonce = 'nonce only: check_admin_referer';
$only_cap   = 'capability only: current_user_can';
ck( 'an order assertion says no when either check is missing, where strpos() said yes', array(
	before( $only_nonce, 'current_user_can', 'check_admin_referer' ),
	before( $only_cap, 'current_user_can', 'check_admin_referer' ),
	strpos( $only_nonce, 'current_user_can' ) < strpos( $only_nonce, 'check_admin_referer' ),
), array( false, false, true ) );

// The only two things read from the form are which row and which institution. Whether that row
// carries a mentor, what its status is and what its address is are read from the base, because
// they are the facts the refusals rest on and a form cannot be asked about them.
// The institution's field is read by the class's own constant (`WPCPM_Institutions::ARG_INSTITUTION`), which the form
// that draws it names it with too, so it is read here through that constant's value.
preg_match_all( '/posted_(?:text|key|id)\(\s*(\'[^\']+\'|self::[A-Z_]+)/', $handler, $posted );
$read_fields = array_map(
	static function ( $argument ) {
		return 'self::ARG_INSTITUTION' === $argument ? WPCPM_Institutions::ARG_INSTITUTION : trim( $argument, "'" );
	},
	$posted[1]
);
ck( 'the handler reads two fields from the form and no more', $read_fields, array( 'wpcpm_student', 'wpcpm_institution' ) );

$nobody = press_link( 9, array( 'wpcpm_student' => $CLEAN, 'wpcpm_institution' => $B ) );
ck( 'somebody without the capability is refused', has( $nobody, 'wp_die:You do not have permission' ), true );
ck( 'before the nonce is looked at, and before anything else happens', array( $GLOBALS['nonces'], $GLOBALS['at']['reads'], $GLOBALS['at']['writes'] ), array( array(), array(), array() ) );

$GLOBALS['nonce_fails'] = true;
$bad_nonce              = press_link( 1, array( 'wpcpm_student' => $CLEAN, 'wpcpm_institution' => $B ) );
$GLOBALS['nonce_fails'] = false;
ck( 'a request with the wrong nonce stops at it', has( $bad_nonce, 'nonce:wpcpm_institutions_link_' . $CLEAN ), true );
ck( 'and reaches neither the policy nor the base', array( $GLOBALS['at']['reads'], $GLOBALS['at']['writes'] ), array( array(), array() ) );

// The one way a capability holder is refused by the fence: `decide()` cannot resolve the
// acting user, so it answers `no-user` and no ground is tried. User 4 holds the capability and
// has no account, which is the shape a deleted user leaves mid-request.
$no_user = press_link( 4, array( 'wpcpm_student' => $CLEAN, 'wpcpm_institution' => $B ) );
ck( 'a request the policy refuses gets the policy\'s own refusal', has( $no_user, 'wp_die:That record is not on your roster.' ), true );
ck( 'and nothing is read or written for it', array( $GLOBALS['at']['reads'], $GLOBALS['at']['writes'] ), array( array(), array() ) );

/* ---- the two refusals, live --------------------------------------------- */

echo "\n=== The two refusals, decided against the base and not against the list ===\n";

$GLOBALS['at']['page'] = array();
$mentored              = press_link( 1, array( 'wpcpm_student' => $MENTORED, 'wpcpm_institution' => $B ) );

ck( 'the mentored row is refused', outcome_status( 1 ), 'automation' );
ck( 'and the row is not written', $GLOBALS['at']['writes'], array() );
ck( 'nor put on anybody\'s roster', $GLOBALS['inserted'], array() );
ck( 'nor logged as something that happened', audit_rows(), array() );
// The list is on the Sync and storage tab, with the reconciliation card that draws it: the screen
// opens on its queue, so an address without the tab would land a tab away from the sentence.
ck( 'the manager lands back on the list, on the Sync and storage tab that holds it', $mentored, 'redirect:https://example.test/wp-admin/admin.php?page=wpcpm-institutions&tab=sync#wpcpm-unlinked' );

// The reports lookup is a second request. A row the automation already covers is refused
// whatever that lookup would have said, so it is never made.
ck( 'and the reports lookup is not even made for it', $GLOBALS['at']['pages'], array() );

$GLOBALS['at']['page'] = array( array( 'id' => 'recRPT00000000001', 'fields' => array( 'Email' => 'reported@example.test' ) ) );
press_link( 1, array( 'wpcpm_student' => $REPORTED, 'wpcpm_institution' => $B ) );

ck( 'a row whose address already has a reports row is refused', outcome_status( 1 ), 'reports-row' );
ck( 'and nothing is written for it either', array( $GLOBALS['at']['writes'], $GLOBALS['inserted'], audit_rows() ), array( array(), array(), array() ) );
ck( 'the lookup went to the reports table by address, lowercased on both sides', $GLOBALS['at']['pages'], array(
	array( 'tbljYkkVGbeoaWEtY', "LOWER({Email}) = 'reported@example.test'", array( 'Email' ) ),
) );

// **The point of reading live.** This row is clean in the index the card drew from, and a
// mentor was assigned in the base since the last sync. A control that trusted the list would
// write the link and make the duplicate.
$GLOBALS['at']['records'][ $CLEAN ] = live_row( array( 'Status' => 'Developer Track', 'Mentor' => array( array( 'id' => 'recMNT00000000001' ) ) ) );
$GLOBALS['at']['page']              = array();
press_link( 1, array( 'wpcpm_student' => $CLEAN, 'wpcpm_institution' => $B ) );

ck( 'a row the list calls clean is refused when the base says it has a mentor now', outcome_status( 1 ), 'automation' );
ck( 'and it is the base that was asked', $GLOBALS['at']['reads'], array( array( 'tbla8GZg5x6NY7aWt', $CLEAN ) ) );
ck( 'and nothing was written', $GLOBALS['at']['writes'], array() );

$GLOBALS['at']['records'][ $CLEAN ] = live_row();

// The same freshness the other way: a row the base says is already linked cannot be linked
// again, however this list still describes it.
$GLOBALS['at']['records'][ $CLEAN ]['Educational Institutions'] = array( $A );
press_link( 1, array( 'wpcpm_student' => $CLEAN, 'wpcpm_institution' => $B ) );

ck( 'a row the base already links is refused', outcome_status( 1 ), 'already-linked' );
ck( 'and is not written over', $GLOBALS['at']['writes'], array() );

unset( $GLOBALS['at']['records'][ $CLEAN ]['Educational Institutions'] );

/* ---- failing closed ------------------------------------------------------ */

echo "\n=== Failing closed ===\n";

$GLOBALS['at']['record_error'] = true;
press_link( 1, array( 'wpcpm_student' => $CLEAN, 'wpcpm_institution' => $B ) );
$GLOBALS['at']['record_error'] = false;

ck( 'a row the base would not describe is not written', array( outcome_status( 1 ), $GLOBALS['at']['writes'] ), array( 'read-failed', array() ) );

// "Airtable did not answer" is not "there is no reports row". This is the assertion that keeps
// somebody from reading an empty result out of an error and calling the row clean.
$GLOBALS['at']['page_error'] = true;
press_link( 1, array( 'wpcpm_student' => $CLEAN, 'wpcpm_institution' => $B ) );
$GLOBALS['at']['page_error'] = false;

ck( 'a reports lookup that failed is not an empty reports lookup', array( outcome_status( 1 ), $GLOBALS['at']['writes'] ), array( 'read-failed', array() ) );

// A record ID the site has never read would go into Airtable unchecked, and a mistyped one is
// a link to nothing that no later screen would show as wrong.
press_link( 1, array( 'wpcpm_student' => $CLEAN, 'wpcpm_institution' => $C ) );
ck( 'a well-formed institution the site has never read is refused', array( outcome_status( 1 ), $GLOBALS['at']['reads'] ), array( 'unknown-institution', array() ) );

press_link( 1, array( 'wpcpm_student' => $CLEAN, 'wpcpm_institution' => 'the university' ) );
ck( 'and so is a posted value that is not a record ID at all', array( outcome_status( 1 ), $GLOBALS['at']['reads'] ), array( 'bad-record', array() ) );

// Pressed with "Choose an institution" still chosen: the field says so, and nothing is read or written.
$students_before = $GLOBALS['at']['records'][ $CLEAN ];
press_link( 1, array( 'wpcpm_student' => $CLEAN, 'wpcpm_institution' => '' ) );
ck( 'Link with no institution chosen is refused at the field, and nothing is written', array(
	outcome( 1 ),
	$GLOBALS['at']['reads'],
	$GLOBALS['at']['writes'],
	$GLOBALS['inserted'],
	audit_rows(),
	$GLOBALS['at']['records'][ $CLEAN ] === $students_before,
), array( array( 'status' => 'link-no-institution', 'detail' => $CLEAN ), array(), array(), array(), array(), true ) );
$link_message = new ReflectionMethod( 'WPCPM_Institutions', 'link_message' );
if ( PHP_VERSION_ID < 80100 ) {
	$link_message->setAccessible( true );
}
ck( 'and its sentence says to choose first and that nothing was written', $link_message->invoke( null, 'link-no-institution' ), 'Choose an institution first. Nothing was written.' );
ck( 'off: the done, already-linked and write-failed sentences are the copies\' own, byte for byte', array(
	$link_message->invoke( null, WPCPM_Institutions::LINK_DONE ),
	$link_message->invoke( null, WPCPM_Institutions::LINK_ALREADY ),
	$link_message->invoke( null, WPCPM_Institutions::LINK_WRITE_FAILED ),
), array(
	'The row is linked. It is on that institution\'s roster now, and it stays on this list until the next sync rebuilds it.',
	'This row already names an institution. This list is as old as the last sync; run one to rebuild it.',
	'Airtable refused the change, so the row is exactly where it was.',
) );

/** The next page the same person reads: the flash handed to a person of their own, who has read nothing yet. */
function next_page( $from, $to ) {
	$GLOBALS['umeta'][ (int) $to ]['wpcpm_flash'] = $GLOBALS['umeta'][ (int) $from ]['wpcpm_flash'] ?? array();
	unset( $GLOBALS['umeta'][ (int) $from ]['wpcpm_flash'] );
}

next_page( 1, 41 );
$refused_card = render_card( 41 );
$field_id     = 'wpcpm-link-' . $CLEAN;
ck( 'the refused row\'s field is marked, and says why beside itself', array(
	has( $refused_card, '<select name="wpcpm_institution" id="' . $field_id . '" autocomplete="off" aria-invalid="true" aria-describedby="' . $field_id . '-problem" required>' ),
	has( $refused_card, '<p class="wpcpm-field__problem" id="' . $field_id . '-problem">Choose an institution first. Nothing was written.</p>' ),
	substr_count( $refused_card, 'aria-invalid="true"' ) >= 2,
), array( true, true, true ) );
ck( 'and the summary above the list links to that field', array(
	has( $refused_card, '<div class="wpcpm-errors inline" role="alert" tabindex="-1"><h4 class="wpcpm-errors__title">One answer needs a change</h4>' ),
	has( $refused_card, '<a href="#' . $field_id . '">Institution to link this row to</a>: Choose an institution first. Nothing was written.' ),
	has( $refused_card, 'Nothing was written.</li>' ),
), array( true, true, true ) );
ck( 'no other row is marked', substr_count( $refused_card, 'wpcpm-field__problem' ), 1 );
ck( 'the link form is guarded against a second press with its busy word, and the institution control is required', array(
	has( $refused_card, 'data-wpcpm-once data-wpcpm-busy="Linking">' ),
	has( $refused_card, 'autocomplete="off" required>' ) || has( $refused_card, ' required>' ),
), array( true, true ) );

// A PATCH that came back an error leaves the row where it was, so nothing may be written on
// this side of it either: a roster row for a link the base refused is a student filed under a
// school that has never heard of them.
$GLOBALS['at']['write_error'] = true;
press_link( 1, array( 'wpcpm_student' => $CLEAN, 'wpcpm_institution' => $B ) );
$GLOBALS['at']['write_error'] = false;

ck( 'a refused PATCH leaves no roster row and no audit row', array( outcome_status( 1 ), $GLOBALS['inserted'], audit_rows() ), array( 'write-failed', array(), array() ) );

/* ---- the row it does link ------------------------------------------------ */

echo "\n=== The row it does link ===\n";

$GLOBALS['at']['page'] = array();
$linked                = press_link( 2, array( 'wpcpm_student' => $CLEAN, 'wpcpm_institution' => $B ) );

ck( 'the link is written', outcome_status( 2 ), 'linked' );
ck( 'and the manager is told which institution', is_array( outcome( 2 ) ) ? outcome( 2 )['detail'] : '', 'Universidad Example' );

// One PATCH, to the Students table, carrying the link and nothing else. Every other cell on
// that row is somebody else's writing, and a PATCH that carried a copy read a moment earlier
// would be this site overwriting the base with it.
ck( 'one PATCH, on the Students table, carrying the institution link and no other cell', $GLOBALS['at']['writes'], array(
	array(
		'tbla8GZg5x6NY7aWt',
		array( array( 'id' => $CLEAN, 'fields' => array( 'Educational Institutions' => array( $B ) ) ) ),
	),
) );

// On the roster now rather than after the next sync run: a manager who has just linked a
// student and is told to come back later cannot tell a slow index from a write that did not land.
ck( 'the student is on that institution\'s roster immediately', count( $GLOBALS['inserted'] ), 1 );
ck( 'under the institution they were linked to', $GLOBALS['inserted'][0][0], $B );
ck( 'as the live record describes them, with the link stamped on the row', array(
	$GLOBALS['inserted'][0][1]['record_id'],
	$GLOBALS['inserted'][0][1]['institution'],
	$GLOBALS['inserted'][0][1]['name'],
	$GLOBALS['inserted'][0][1]['email_key'],
	$GLOBALS['inserted'][0][1]['username'],
), array( $CLEAN, $B, 'Clean Row', 'clean@example.test', 'https://profiles.wordpress.org/student-one' ) );

// The ground is the fence's answer and not an assumption about who pressed: decision 2 says a
// manager passes every action as `manager`, and the log is where that is read back. The
// evidence is `live`, because that is what the two refusals were decided against.
ck( 'one audit row, on the manager ground, against a live read', audit_rows(), array(
	array( 'student_linked', $B, 'manager', 'live', $CLEAN ),
) );

ck( 'and the manager lands back on the list', has( $linked, '#wpcpm-unlinked' ), true );

// A fresh manager per rendered outcome: `WPCPM_Flash::take()` memoizes per user and channel
// for the life of the request, which is right in production and wrong for a suite that draws
// two outcomes in one process.
$success = render_card( 2 );
ck( 'the card says what happened, where it happened', has( $success, 'The row is linked to Universidad Example.' ), true );

press_link( 3, array( 'wpcpm_student' => $MENTORED, 'wpcpm_institution' => $B ) );
$refused = render_card( 3 );
ck( 'and a refusal says nothing was written before it says why', has( $refused, 'Nothing was written. This row carries a mentor and a status the Airtable automation watches' ), true );
// Core's script moves every notice without the class `inline` to just under the screen's heading,
// so both carry it, or the sentence would leave the card the manager lands on for the top of the tab.
ck( 'both stay in the card, as notices core\'s script leaves where they are printed', array(
	has( $success, '<div class="notice notice-success inline is-dismissible"><p>The row is linked to Universidad Example.' ),
	has( $refused, '<div class="notice notice-error inline is-dismissible"><p>Nothing was written.' ),
), array( true, true ) );

echo "\n=== While the record is frozen for the move, a link waits (People R2) ===\n";

// Loaded here when the run did not load it first: every check above ran with no freeze class.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-move-card.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-freeze.php';
if ( ! class_exists( 'WPCPM_Mentor_Availability' ) ) {
	/** No account here has a zone of its own. */
	class WPCPM_Mentor_Availability {
		public static function has_timezone( $user_id ) { return false; }
	}
}

/**
 * A new request: what the flash read in the last one is forgotten, as it is between two pages.
 */
function frozen_new_request() {
	$memo = new ReflectionProperty( 'WPCPM_Flash', 'taken' );
	if ( PHP_VERSION_ID < 80100 ) {
		$memo->setAccessible( true );
	}
	$memo->setValue( null, array() );
}

$frozen_state    = array( 'since' => 1798416300, 'until' => 1798423200, 'by' => 3, 'moved' => 0 );
$frozen_sentence = "The program's records are being moved to this site. You can read everything; saving comes back by Monday 28 December, 02:00\u{00A0}UTC.";

$GLOBALS['at']['page'] = array();
press_link( 2, array( 'wpcpm_student' => $CLEAN, 'wpcpm_institution' => $B ) );
ck( 'not frozen, with the freeze loaded: the link reads, writes and lands as before', array( outcome_status( 2 ), count( $GLOBALS['at']['reads'] ), count( $GLOBALS['at']['writes'] ) ), array( 'linked', 1, 1 ) );

$GLOBALS['opts']['wpcpm_people_freeze'] = $frozen_state;
$went                                    = press_link( 2, array( 'wpcpm_student' => $CLEAN, 'wpcpm_institution' => $B ) );
ck( 'frozen, a link asks Airtable nothing, writes nothing, puts no one on a roster, writes no history row, and lands on frozen',
	array( $GLOBALS['at']['reads'], $GLOBALS['at']['pages'], $GLOBALS['at']['writes'], $GLOBALS['inserted'], audit_rows(), outcome( 2 ), has( $went, '#wpcpm-unlinked' ) ),
	array( array(), array(), array(), array(), array(), array( 'status' => 'frozen', 'detail' => '' ), true ) );
ck( 'and the constant names it', WPCPM_Institutions::LINK_FROZEN, 'frozen' );
$GLOBALS['nonce_fails'] = true;
$went                   = press_link( 2, array( 'wpcpm_student' => $CLEAN, 'wpcpm_institution' => $B ) );
$GLOBALS['nonce_fails'] = false;
ck( 'frozen, a post with a bad nonce is still refused by the nonce', array( $went, outcome( 2 ) ), array( 'nonce:' . WPCPM_Institutions::ACTION_LINK . '_' . $CLEAN, null ) );

press_link( 2, array( 'wpcpm_student' => $CLEAN, 'wpcpm_institution' => $B ) );
frozen_new_request();
$frozen_card = render_card( 2 );
ck( 'the card says nothing was written, then the freeze\'s card line, in the notice every refusal is drawn in',
	has( $frozen_card, '<div class="notice notice-error inline is-dismissible"><p>Nothing was written. ' . esc_html( $frozen_sentence ) . '</p></div>' ),
	true );

press_link( 2, array( 'wpcpm_student' => $CLEAN, 'wpcpm_institution' => $B ) );
unset( $GLOBALS['opts']['wpcpm_people_freeze'] );
frozen_new_request();
$lifted_card = render_card( 2 );
ck( 'lifted before the card is drawn: no notice is printed, and the outcome is gone',
	array( has( $lifted_card, 'Nothing was written.' ), has( $lifted_card, 'notice-error' ), outcome( 2 ) ),
	array( false, false, null ) );

// With the setting off, every press of this run reads, writes and ends as the code did before the site kept the record:
// the presses recorded above, pinned to that code's answer.
ck( 'off: every press of the run, what it read, wrote and inserted, its outcome and its rows, as the code before the site kept the record', array( count( $GLOBALS['press_log'] ), sha1( serialize( $GLOBALS['press_log'] ) ) ), array( 20, 'a6154669aae66744ce37d5ff560a8e6da73ff92a' ) );

if ( ! in_array( 'loaded', array_slice( $argv, 1 ), true ) ) {
	exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' loaded 2>&1', $loaded_out, $loaded_status );
	ck( 'the whole suite again with the freeze loaded first and no freeze stored: every case answers as before', array( $loaded_status, 0 === strpos( (string) end( $loaded_out ), 'ALL PASS (' ) ), array( 0, true ) );
}

/* ---- prose --------------------------------------------------------------- */

echo "\n=== Prose ===\n";

$dashes = array();

foreach ( array( 'includes/modules/class-wpcpm-institutions.php', 'bin/test-unlinked-link.php' ) as $rel ) {
	if ( preg_match( '/\x{2013}|\x{2014}/u', (string) file_get_contents( WPCPM_PLUGIN_DIR . $rel ) ) ) {
		$dashes[] = $rel;
	}
}

ck( 'no dash but the plain hyphen in either file', $dashes, array() );

echo "\n=== A Track Builder track, once its automation item is ticked (1.100.0) ===\n";

// The program map first: the tracks module names its status constants in the four original tracks'
// pairs, which PHP evaluates the first time the module is used.
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-program.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tracks/class-wpcpm-tracks.php';

WPCPM_Tracks::init();

$GLOBALS['opts'][ WPCPM_Tracks::OPT_TRACKS ] = array(
	'Marketing Track' => array( 'key' => 'marketing', 'label' => 'Marketing Track', 'course_url' => '', 'course_id' => 0, 'hours' => null, 'hue' => 'cyan', 'source' => 'definition', 'automation' => false, 'post' => 7 ),
);
WPCPM_Tracks::flush();
ck( 'until somebody ticks the item, the site has no reason to think the automation watches the track', blocked( roster_row( $CLEAN, array( 'has_mentor' => true, 'status' => 'Marketing Track' ) ) ) !== WPCPM_Institutions::LINK_AUTOMATION, true );

$GLOBALS['opts'][ WPCPM_Tracks::OPT_TRACKS ]['Marketing Track']['automation'] = true;
WPCPM_Tracks::flush();
ck( 'once it is ticked, a mentored row at the track is refused like the five', blocked( roster_row( $CLEAN, array( 'has_mentor' => true, 'status' => 'Marketing Track' ) ) ), WPCPM_Institutions::LINK_AUTOMATION );
ck( 'and the list the guard reads is the pinned five, then the ticked track', WPCPM_Institutions::automation_statuses(), array( 'In Sensei', 'In Sensei Self-onboarding', 'In Sensei 50h', 'Developer Track', 'Designer Track', 'Marketing Track' ) );

unset( $GLOBALS['opts'][ WPCPM_Tracks::OPT_TRACKS ] );
WPCPM_Tracks::flush();

echo "\n=== The programs an institution may be offered (decision 10) ===\n";

// The four original tracks as the site runs them, compiled from their seeds
// (bin/stubs/compiled-seeds.php): the section above left the site with no compiled track at all.
wpcpm_seed_compiled_options( $GLOBALS['opts'] );

// The real offered_programs() method is the gate that blocks ungated tracks from both flows.
// It returns statuses that appear in both labels() and automation_statuses().
$expected_built_in = array(
	WPCPM_Program::STATUS_150H => 'WordPress Credits Program 150h',
	WPCPM_Program::STATUS_50H  => 'WordPress Credits Program 50h',
	WPCPM_Program::STATUS_DEV  => 'Developer Track',
	WPCPM_Program::STATUS_DESIGN => 'Designer Track',
);

ck( 'on a site that runs the four original tracks and no other, offered_programs returns their four statuses',
    WPCPM_Institutions::offered_programs(),
    $expected_built_in );

// Read from the compiled index and from nothing beside it: the map's hand-written rows are gone (the
// Track Builder design's section 8), so what the next two pin is that the index is where the four are
// read, in its order and under its names.
ck( 'the four statuses offered are the compiled index\'s own, in the order it keeps them',
    array_keys( WPCPM_Institutions::offered_programs() ),
    array_keys( wpcpm_compiled_seeds()['rows'] ) );

$GLOBALS['opts'][ WPCPM_Tracks::OPT_TRACKS ][ WPCPM_Program::STATUS_DEV ]['label'] = 'Developer Track, renamed';
WPCPM_Tracks::flush();

ck( 'and each is offered under the name its compiled row carries, so a name changed there alone is the one offered',
    WPCPM_Institutions::offered_programs()[ WPCPM_Program::STATUS_DEV ],
    'Developer Track, renamed' );

wpcpm_seed_compiled_options( $GLOBALS['opts'] );

// Test the gating logic: a status not in automation_statuses() is not offered, even if present in labels().
// The four built-in statuses are always in AUTOMATION_STATUSES, so they always appear.
// This can be tested by checking that offered_programs() is the intersection of labels() and automation_statuses().
$labels = WPCPM_Program::labels();
$automation = WPCPM_Institutions::automation_statuses();
$offered = WPCPM_Institutions::offered_programs();

ck( 'every status in offered_programs is in both labels and automation_statuses',
    array_keys( $offered ),
    array_intersect( array_keys( $labels ), $automation ) );

ck( 'offered_programs preserves the order that labels() gives',
    array_keys( $offered ),
    array_filter( array_keys( $labels ), function ( $s ) use ( $automation ) {
        return in_array( (string) $s, $automation, true );
    } ) );


echo "\n=== Once the site keeps the record, every live track is offered ===\n";

// The reader of the mode, stood in: the real one reads the setting, which this suite's settings do not hold. Closed
// until a check opens it, so every check above ran as it did before the class existed.
if ( ! class_exists( 'WPCPM_People' ) ) {
	class WPCPM_People {
		public static function on_site() { return ! empty( $GLOBALS['people_on_site'] ); }
	}
}

// A fifth live track whose reports automation item nobody ticked, after the four original tracks.
$GLOBALS['opts'][ WPCPM_Tracks::OPT_TRACKS ]['Traducteurs Track'] = array( 'key' => 'traducteurs', 'label' => 'Traducteurs Track', 'course_url' => '', 'course_id' => 0, 'hours' => null, 'hue' => 'cyan', 'source' => 'definition', 'automation' => false, 'post' => 21 );
WPCPM_Tracks::flush();

$GLOBALS['people_on_site'] = false;
$gate_labels               = WPCPM_Program::labels();
$gate_automation           = WPCPM_Institutions::automation_statuses();
$gate_off                  = WPCPM_Institutions::offered_programs();

ck( 'off: a fifth live track whose automation item is not ticked is not offered, and what is offered is still labels() and automation_statuses() together, in labels()\' order',
    array( isset( $gate_labels['Traducteurs Track'] ), isset( $gate_off['Traducteurs Track'] ), $gate_off, array_keys( $gate_off ) ),
    array( true, false, $expected_built_in, array_values( array_intersect( array_keys( $gate_labels ), $gate_automation ) ) ) );

$GLOBALS['people_on_site'] = true;
$gate_on                   = WPCPM_Institutions::offered_programs();
$gate_on_automation        = WPCPM_Institutions::automation_statuses();
$GLOBALS['people_on_site'] = false;

ck( 'site mode: every live track is offered, labels() whole and in its order, the unticked fifth track among them',
    array( $gate_on, isset( $gate_on['Traducteurs Track'] ), $gate_on['Traducteurs Track'] ?? '' ),
    array( $gate_labels, true, 'Traducteurs Track' ) );
ck( 'and the automation\'s list, which the link guard reads, is the same in both modes, the unticked track not in it',
    array( $gate_on_automation === $gate_automation, in_array( 'Traducteurs Track', $gate_on_automation, true ) ),
    array( true, false ) );
ck( 'and with the setting off again the gate is as before', WPCPM_Institutions::offered_programs(), $gate_off );

unset( $GLOBALS['opts'][ WPCPM_Tracks::OPT_TRACKS ]['Traducteurs Track'] );
WPCPM_Tracks::flush();

echo "\n=== Once the site keeps the record, an Administrator's link writes the enrollment's school ===\n";

// The site's own record, real, read through the real roster: the keys, the states, the store under the lock's real
// statements, and the reader of the mode stood in above. Loaded here, after every check of the copies.
require_once __DIR__ . '/stubs/options-lock-wpdb.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-lock.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-keys.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-states.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-language.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollments.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-roster.php';
if ( ! function_exists( 'get_post' ) ) {
	function get_post( $id = null ) { return is_object( $id ) ? $id : ( $GLOBALS['posts'][ (int) $id ] ?? null ); }
}
if ( ! function_exists( '_prime_post_caches' ) ) {
	function _prime_post_caches( $ids, $terms = true, $meta = true ) {}
}
if ( ! function_exists( 'delete_post_meta' ) ) {
	function delete_post_meta( $id, $key, $value = '' ) { $had = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ); unset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ); return $had; }
}
if ( ! function_exists( 'wp_cache_delete' ) ) {
	function wp_cache_delete( $key, $group = '' ) { return true; }
}
if ( ! function_exists( 'do_action' ) ) {
	function do_action( $hook, ...$args ) { $GLOBALS['actions'][] = array_merge( array( $hook ), $args ); }
}

$E63 = 'recSTU0000000063B';
$E64 = 'recSTU0000000064B';

/**
 * The record with two enrollments of Students rows: 63's, enrolled with a mentor and no school, and 64's, at B.
 */
function site_link_world() {
	global $B, $E63, $E64;
	$GLOBALS['people_on_site'] = true;
	$GLOBALS['posts']          = array();
	$GLOBALS['pmeta']          = array();
	$GLOBALS['actions']        = array();
	$GLOBALS['inserted']       = array();
	$GLOBALS['at']['reads']    = array();
	$GLOBALS['at']['pages']    = array();
	$GLOBALS['at']['writes']   = array();
	unset( $GLOBALS['opts']['wpcpm_person_63'] );
	foreach ( array(
		930 => array( $E63, 63, array( 'name' => 'Enrolled Example', 'email' => 'enrolled.example@example.org', 'status' => 'In Sensei', 'state' => 'enrolled', 'current' => '1', 'institution' => '', 'mentor' => 'recMENTOR00000063' ) ),
		931 => array( $E64, 64, array( 'name' => 'Placed Example', 'email' => 'placed.example@example.org', 'status' => 'In Sensei', 'state' => 'enrolled', 'current' => '1', 'institution' => $B ) ),
	) as $id => $made ) {
		$post                    = new WP_Post();
		$post->ID                = $id;
		$post->post_type         = WPCPM_Enrollments::POST_TYPE;
		$post->post_status       = 'private';
		$post->post_title        = $made[0];
		$post->post_author       = (string) $made[1];
		$GLOBALS['posts'][ $id ] = $post;
		foreach ( array_merge( array( 'key' => $made[0] ), $made[2] ) as $field => $value ) {
			$GLOBALS['pmeta'][ $id ][ WPCPM_Enrollments::FIELDS[ $field ] ] = array( $value );
		}
		$GLOBALS['pmeta'][ $id ][ WPCPM_Enrollments::META_AIRTABLE ][] = 'students:' . $made[0];
	}
}

/** Press Link once the site keeps the record, the record left in place; how the handler ended. */
function press_on_site( $viewer, array $post ) {
	$GLOBALS['uid'] = (int) $viewer;
	unset( $GLOBALS['umeta'][ (int) $viewer ]['wpcpm_flash'] );
	frozen_new_request();
	$_POST = $post;
	try {
		( new WPCPM_Institutions() )->handle_link();
	} catch ( Exception $e ) {
		return $e->getMessage();
	}
	return '';
}

/** The rows the institution keeps, and the enrollment's history: kind, institution, ground, evidence, subject. */
function site_audit( $kind ) {
	return array_values( array_filter( audit_rows(), static function ( $row ) use ( $kind ) { return $kind === $row[0]; } ) );
}

/** The store's announcements of a change: the key, the fields changed and who changed them. */
function site_link_changes() {
	$out = array();
	foreach ( $GLOBALS['actions'] as $action ) {
		if ( 'wpcpm_enrollment_changed' === $action[0] ) {
			$out[] = array( $action[1], $action[2], $action[3] );
		}
	}
	return $out;
}

$nothing_asked = array( array(), array(), array(), array() );
$asked         = static function () {
	return array( $GLOBALS['at']['reads'], $GLOBALS['at']['pages'], $GLOBALS['at']['writes'], $GLOBALS['inserted'] );
};

site_link_world();
$went = press_on_site( 2, array( 'wpcpm_student' => $E63, 'wpcpm_institution' => $A ) );
ck( 'site: a student enrolled with no school, linked to A: linked, with no detail, back on the card', array( outcome( 2 ), substr( $went, -strlen( '#' . WPCPM_Institutions::ANCHOR_UNLINKED ) ) ), array( array( 'status' => WPCPM_Institutions::LINK_DONE, 'detail' => '' ), '#' . WPCPM_Institutions::ANCHOR_UNLINKED ) );
ck( 'site: the enrollment names A now, written through the store on the manager ground', array( WPCPM_Enrollments::get( 930 )['institution'], site_link_changes() ), array( $A, array( array( $E63, array( 'institution' => array( 'from' => '', 'to' => $A ) ), 2 ) ) ) );
ck( 'site: one row in A\'s history, the link, on the manager ground, and one on the enrollment\'s', array( site_audit( WPCPM_Institutions::LOG_LINKED ), count( site_audit( 'enrollment_changed' ) ), site_audit( 'enrollment_changed' )[0][2] ?? null ), array( array( array( WPCPM_Institutions::LOG_LINKED, $A, 'manager', 'live', $E63 ) ), 1, 'manager' ) );
ck( 'site: nothing is asked of Airtable or written to the roster index, and the mentor and the status are not asked about', $asked(), $nothing_asked );
$site_done = 'The student is linked. They are on the roster of the institution you chose.';
ck( 'site: the done sentence, letter for letter', has( render_card( 2 ), '<div class="notice notice-success inline is-dismissible"><p>' . esc_html( $site_done ) . '</p></div>' ), true );

site_link_world();
press_on_site( 2, array( 'wpcpm_student' => ' ' . $E63 . ' ', 'wpcpm_institution' => $A ) );
ck( 'site: a key padded with spaces links the same enrollment', array( outcome_status( 2 ), WPCPM_Enrollments::get( 930 )['institution'] ), array( WPCPM_Institutions::LINK_DONE, $A ) );

site_link_world();
press_on_site( 2, array( 'wpcpm_student' => $E64, 'wpcpm_institution' => $A ) );
ck( 'site: an enrollment that names B already: refused, nothing written, nothing asked', array( outcome( 2 ), WPCPM_Enrollments::get( 931 )['institution'], site_link_changes(), audit_rows(), $asked() ), array( array( 'status' => WPCPM_Institutions::LINK_ALREADY, 'detail' => '' ), $B, array(), array(), $nothing_asked ) );
ck( 'site: and says so, letter for letter', has( render_card( 2 ), '<p>Nothing was written. ' . esc_html( 'This student\'s record already names an institution.' ) . '</p>' ), true );

site_link_world();
press_on_site( 2, array( 'wpcpm_student' => 'recNOSUCH00000063', 'wpcpm_institution' => $A ) );
$no_such = outcome_status( 2 );
site_link_world();
press_on_site( 2, array( 'wpcpm_student' => 'not a key', 'wpcpm_institution' => $A ) );
ck( 'site: a key no enrollment holds, and a value that is no key: refused, nothing written or asked', array( $no_such, outcome_status( 2 ), site_link_changes(), audit_rows(), $asked() ), array( WPCPM_Institutions::LINK_BAD_RECORD, WPCPM_Institutions::LINK_BAD_RECORD, array(), array(), $nothing_asked ) );

site_link_world();
$GLOBALS['opts']['wpcpm_person_63'] = (string) ( time() + 600 );
press_on_site( 2, array( 'wpcpm_student' => $E63, 'wpcpm_institution' => $A ) );
unset( $GLOBALS['opts']['wpcpm_person_63'] );
ck( 'site: the person\'s lock held: write-failed with no detail, nothing written, no row', array( outcome( 2 ), WPCPM_Enrollments::get( 930 )['institution'], audit_rows(), $asked() ), array( array( 'status' => WPCPM_Institutions::LINK_WRITE_FAILED, 'detail' => '' ), '', array(), $nothing_asked ) );
ck( 'site: and says so, letter for letter', has( render_card( 2 ), '<p>Nothing was written. ' . esc_html( 'The site could not save the change, so the student is where they were.' ) . '</p>' ), true );

site_link_world();
$GLOBALS['insert_fails']     = 1;
$GLOBALS['meta_writes_left'] = array( WPCPM_Enrollments::META_INSTITUTION => 1 );
press_on_site( 2, array( 'wpcpm_student' => $E63, 'wpcpm_institution' => $A ) );
$GLOBALS['insert_fails']     = 0;
$GLOBALS['meta_writes_left'] = array();
ck( 'site: the history row refused and the school not put back: the school stands, so the link is done and the institution\'s row written', array( outcome( 2 ), WPCPM_Enrollments::get( 930 )['institution'], site_audit( WPCPM_Institutions::LOG_LINKED ), count( site_audit( 'enrollment_changed' ) ) ), array( array( 'status' => WPCPM_Institutions::LINK_DONE, 'detail' => '' ), $A, array( array( WPCPM_Institutions::LOG_LINKED, $A, 'manager', 'live', $E63 ) ), 0 ) );
ck( 'site: and the notice says the student is linked', has( render_card( 2 ), '<div class="notice notice-success inline is-dismissible"><p>' . esc_html( $site_done ) . '</p></div>' ), true );

site_link_world();
$GLOBALS['insert_fails'] = 1;
press_on_site( 2, array( 'wpcpm_student' => $E63, 'wpcpm_institution' => $A ) );
$GLOBALS['insert_fails'] = 0;
ck( 'site: the history row refused and the school put back: write-failed, the student where they were, no row', array( outcome( 2 ), WPCPM_Enrollments::get( 930 )['institution'], audit_rows() ), array( array( 'status' => WPCPM_Institutions::LINK_WRITE_FAILED, 'detail' => '' ), '', array() ) );

// Two enrollments of Students row 63: the current one keeps a Students Reports ID as its key, and an older one, closed,
// has no school either.
site_link_world();
$GLOBALS['pmeta'][930][ WPCPM_Enrollments::META_KEY ]       = array( 'recREP0000000063A' );
$GLOBALS['pmeta'][930][ WPCPM_Enrollments::META_START ]     = array( '2026-10-01' );
$GLOBALS['pmeta'][930][ WPCPM_Enrollments::META_AIRTABLE ][] = 'reports:recREP0000000063A';
$older              = new WP_Post();
$older->ID          = 929;
$older->post_type   = WPCPM_Enrollments::POST_TYPE;
$older->post_status = 'private';
$older->post_title  = 'enrOLDTRACK000063';
$older->post_author = '63';
$GLOBALS['posts'][929] = $older;
foreach ( array( 'key' => 'enrOLDTRACK000063', 'name' => 'Enrolled Example', 'email' => 'enrolled.example@example.org', 'status' => 'In Sensei', 'state' => 'graduated', 'institution' => '', 'start' => '2025-10-01' ) as $field => $value ) {
	$GLOBALS['pmeta'][929][ WPCPM_Enrollments::FIELDS[ $field ] ] = array( $value );
}
$GLOBALS['pmeta'][929][ WPCPM_Enrollments::META_AIRTABLE ][] = 'students:' . $E63;
press_on_site( 2, array( 'wpcpm_student' => $E63, 'wpcpm_institution' => $A ) );
ck( 'site: by a Students ID two enrollments share, the link writes the current one, as the school\'s claim reads it, and not the older', array( outcome_status( 2 ), WPCPM_Enrollments::get( 930 )['institution'], WPCPM_Enrollments::get( 929 )['institution'] ), array( WPCPM_Institutions::LINK_DONE, $A, '' ) );
ck( 'site: the institution\'s row is about the enrollment\'s own key, not the Students ID posted', site_audit( WPCPM_Institutions::LOG_LINKED ), array( array( WPCPM_Institutions::LOG_LINKED, $A, 'manager', 'live', 'recREP0000000063A' ) ) );

site_link_world();
$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => 1798416300, 'until' => 1798423200, 'by' => 3, 'moved' => 0 );
press_on_site( 2, array( 'wpcpm_student' => $E63, 'wpcpm_institution' => $A ) );
unset( $GLOBALS['opts']['wpcpm_people_freeze'] );
ck( 'site and frozen: the link waits, nothing written or asked', array( outcome_status( 2 ), WPCPM_Enrollments::get( 930 )['institution'], audit_rows(), $asked() ), array( WPCPM_Institutions::LINK_FROZEN, '', array(), $nothing_asked ) );

echo "\n=== The card of the students with no institution, once the site keeps the record ===\n";

/** The site's own card of the students with no institution, drawn for one manager. */
function render_unplaced_card( $viewer, array $rows ) {
	$GLOBALS['uid'] = (int) $viewer;
	ob_start();
	method( 'render_unplaced' )->invoke( new WPCPM_Institutions(), $rows );
	return (string) ob_get_clean();
}

site_link_world();
$own_key  = WPCPM_People_Keys::mint_enrollment();
$unplaced = array(
	array( 'record_id' => $E63, 'name' => 'Enrolled Example', 'email' => 'enrolled.example@example.org', 'status' => 'In Sensei', 'has_mentor' => true ),
	array( 'record_id' => $own_key, 'name' => 'Made Here Example', 'email' => '', 'status' => 'In Sensei', 'has_mentor' => true ),
);
unset( $GLOBALS['umeta'][2]['wpcpm_flash'] );
$site_card = render_unplaced_card( 2, $unplaced );
$site_text = html_entity_decode( $site_card, ENT_QUOTES );
ck( 'site: every student listed has a control, the one with a mentor, the one with no address and the one the site made alike', substr_count( $site_card, 'name="wpcpm_student" value="' ), 2 );
ck( 'site: the question says what Link does, and nothing on the card says Airtable or Students Reports', array(
	false !== strpos( $site_text, 'Link Made Here Example to the institution chosen here? This puts the student on that institution\'s roster.' ),
	false !== strpos( $site_text, 'Institution to link this student to' ),
	1 === preg_match( '/airtable|students reports/i', $site_text ),
), array( true, true, false ) );
ck( 'site: with every student placed and no press to answer, nothing is drawn', render_unplaced_card( 2, array() ), '' );
press_on_site( 2, array( 'wpcpm_student' => $E63, 'wpcpm_institution' => $A ) );
$answered = html_entity_decode( render_unplaced_card( 2, array() ), ENT_QUOTES );
ck( 'site: after the press that placed the last one the card is drawn once more, for its answer', array(
	false !== strpos( $answered, 'The student is linked. They are on the roster of the institution you chose.' ),
	false !== strpos( $answered, 'Every student\'s record names an institution.' ),
), array( true, true ) );
$said_link = static function ( $status ) { return method( 'link_message' )->invoke( null, $status ); };
$said_five = array( WPCPM_Institutions::LINK_DONE, WPCPM_Institutions::LINK_ALREADY, WPCPM_Institutions::LINK_BAD_RECORD, WPCPM_Institutions::LINK_NO_INSTITUTION, WPCPM_Institutions::LINK_WRITE_FAILED );
ck( 'site: none of the five outcomes a press can have there says Airtable, a sync or the Students table', array_values( array_filter( array_map( $said_link, $said_five ), static function ( $said ) { return '' === $said || 1 === preg_match( '/airtable|sync|students table/i', $said ); } ) ), array() );

ck( 'site: a student or a school the site has no record of is said so, and what to do', array( $said_link( WPCPM_Institutions::LINK_BAD_RECORD ), $said_link( WPCPM_Institutions::LINK_NO_INSTITUTION ) ), array( 'The site found no record of that student, or no such institution. Reload the page and try again.', 'That institution is not in the site\'s list of institutions. Reload the page and choose again.' ) );

$GLOBALS['people_on_site'] = false;
ck( 'and before the switch both are said as they were', array( $said_link( WPCPM_Institutions::LINK_BAD_RECORD ), $said_link( WPCPM_Institutions::LINK_NO_INSTITUTION ) ), array( 'That control did not name a Students row and an institution this site can act on.', 'That institution is not in the pipeline index. Run a sync and try again.' ) );

// The Institutions check (words only): with the students' record still in Airtable and the institutions' on the site,
// the run that fills the pipeline index syncs with nothing, and the refusal names it; the other is as it was.
$GLOBALS['institutions_on_site'] = true;
ck( 'and once the site keeps the institutions\' record, the students\' still in Airtable, the refusal names the Institutions check', array( $said_link( WPCPM_Institutions::LINK_BAD_RECORD ), $said_link( WPCPM_Institutions::LINK_NO_INSTITUTION ) ), array( 'That control did not name a Students row and an institution this site can act on.', 'That institution is not in the pipeline index. Run the Institutions check and try again.' ) );
$GLOBALS['institutions_on_site'] = false;

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );

exit( $fails ? 1 : 0 );
