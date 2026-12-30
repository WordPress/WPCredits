<?php
/**
 * Does pressing Save actually save?
 *
 * This exists because it did not. Adding a field took three edits - render it, sanitize it in
 * `WPCPM_Settings::save()`, and add it to a hand-written allowlist in the save handler - and
 * forgetting the third produced a field that renders, accepts what you type, posts it, and
 * discards it without a word. Twenty-one settings were in that state, including the AI
 * provider and its key, which is how it was found: somebody entered a key and it vanished.
 *
 * The allowlist is now derived from the defaults, and this suite pins that: every setting the
 * form renders must survive a round trip through the real handler.
 *
 * Run from the plugin root:  php bin/test-settings.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'MONTH_IN_SECONDS', 2592000 );

$GLOBALS['opts'] = array();

class WP_Error {
	private $code, $message, $data;
	public function __construct( $c = '', $m = '', $d = null ) { $this->code = $c; $this->message = $m; $this->data = $d; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}
class WP_User {
	public $ID = 0, $roles = array(), $display_name = '', $user_login = '';
	public function __construct( $id = 0 ) { $this->ID = $id; }
	public function exists() { return $this->ID > 0; }
}
class WP_Post { public $ID = 0, $post_content = '', $post_status = 'publish', $post_title = '', $post_name = '', $post_type = 'post', $post_author = 0, $post_date_gmt = ''; }

function is_wp_error( $t ) { return $t instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function get_transient( $k ) { return $GLOBALS['opts'][ 'T_' . $k ] ?? false; }
function set_transient( $k, $v, $e = 0 ) { $GLOBALS['opts'][ 'T_' . $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['opts'][ 'T_' . $k ] ); return true; }
function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function esc_html_e( $s, $d = null ) { echo esc_html( $s ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_attr__( $s, $d = null ) { return esc_html( $s ); }
function esc_url( $s ) { return $s; }
/**
 * Honors the protocol allowlist, as the real one does, and does what core does since 6.9 with text that
 * names no scheme: it is given https:// when https is the first protocol allowed, http:// otherwise, and
 * the spaces typed in it become %20, all before the allowlist is asked. So "not a link at all" is kept
 * as https://not%20a%20link%20at%20all where https is the only protocol allowed, as it is for the
 * agreement wording's address and the mentors' course link, and a check that expects it refused would pass
 * here and fail on the site. A relative link (/, # or ?) and a PHP file name are left alone, as in core.
 *
 * A pass-through stub here would make the "a javascript: endpoint is refused" assertion pass
 * no matter what the plugin did, which is worse than not asserting it.
 */
function esc_url_raw( $u, $protocols = null ) {
	$u = trim( (string) $u );

	if ( '' === $u ) {
		return '';
	}

	$u = str_replace( ' ', '%20', $u );

	if ( false === strpos( $u, ':' ) && ! in_array( $u[0], array( '/', '#', '?' ), true ) && ! preg_match( '/^[a-z0-9-]+?\.php/i', $u ) ) {
		$u = ( is_array( $protocols ) && 'https' === reset( $protocols ) ? 'https://' : 'http://' ) . $u;
	}

	$scheme = strtolower( (string) parse_url( $u, PHP_URL_SCHEME ) );

	if ( null === $protocols ) {
		$protocols = array( 'http', 'https', 'mailto' );
	}

	return in_array( $scheme, (array) $protocols, true ) ? $u : '';
}
function esc_textarea( $s ) { return esc_html( $s ); }
/**
 * Core's, in the two ways a status list tells apart (BUILDER-3's fix round): a "<" that opens no tag
 * is kept as `&lt;` rather than taken with the rest of the line, and every run of spaces, tabs and
 * line breaks is one space. A stand-in that did neither could not see a guard compare a raw status
 * with a sanitized one.
 *
 * @param mixed $s The value.
 * @return string
 */
function sanitize_text_field( $s ) {
	$s = (string) $s;

	if ( false !== strpos( $s, '<' ) ) {
		$s = preg_replace_callback(
			'%<[^>]*?((?=<)|>|$)%',
			function ( $m ) {
				return false === strpos( $m[0], '>' ) ? esc_html( $m[0] ) : $m[0];
			},
			$s
		);
		$s = strip_tags( $s );
	}

	return trim( preg_replace( '/[\r\n\t ]+/', ' ', $s ) );
}
function sanitize_textarea_field( $s ) { return trim( (string) $s ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
/**
 * Strips what the real one strips, so a junk address does not become a valid-looking one
 * by accident here and get asserted as kept.
 */
function sanitize_email( $e ) {
	$e = (string) $e;

	if ( strlen( $e ) < 3 || false === strpos( $e, '@', 1 ) || substr_count( $e, '@' ) > 1 ) {
		return '';
	}

	list( $local, $domain ) = explode( '@', $e, 2 );

	$local  = preg_replace( '/[^a-zA-Z0-9!#$%&\'*+\/=?^_`{|}~\.\[\]-]/', '', $local );
	$domain = preg_replace( '/[^a-zA-Z0-9\.\-]/', '', $domain );

	return ( '' === $local || '' === $domain ) ? '' : $local . '@' . $domain;
}
function is_email( $e ) { return false !== filter_var( (string) $e, FILTER_VALIDATE_EMAIL ) ? $e : false; }
function wp_unslash( $v ) { return $v; }
function absint( $v ) { return abs( (int) $v ); }
// A filter a check hooks answers through its callback, with every argument the plugin passes; any
// other value passes through.
$GLOBALS['filters'] = array();
function apply_filters( $t, $v, ...$args ) { return isset( $GLOBALS['filters'][ $t ] ) ? call_user_func( $GLOBALS['filters'][ $t ], $v, ...$args ) : $v; }
// The pages the site has, by path, as `get_page_by_path()` finds them, and each page's address: the
// screen's section intros link the page the program manager guide is published at.
$GLOBALS['pages'] = array();
function get_page_by_path( $path, $output = 'OBJECT', $type = 'page' ) { return $GLOBALS['pages'][ $path ] ?? null; }
function get_permalink( $post = 0 ) { return $post instanceof WP_Post ? 'https://example.test/' . $post->post_name . '/' : false; }
function add_action() {} function add_filter() {}
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ] ); return true; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( (string) $u, $c ); }
function wp_timezone_string() { return 'UTC'; }
require_once __DIR__ . '/stubs/caps.php';
$GLOBALS['caps'] = true; // the settings screen is a manager's
function check_admin_referer( $a = -1, $q = '_wpnonce' ) { return true; }
// Kept, so a check can say where a save sent the manager back to.
function wp_safe_redirect( $to ) { $GLOBALS['redirected_to'] = $to; throw new Exception( 'redirect' ); }
function add_query_arg( $k, $v, $u ) { return $u . ( false === strpos( $u, '?' ) ? '?' : '&' ) . $k . '=' . $v; }
function wp_die( $m = '' ) { throw new Exception( 'wp_die: ' . $m ); }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
// The accounts holding the program's capability, as the Security tab's "Who may connect" lists them,
// and the REST address Claude connects at once the MCP Adapter plugin is active.
$GLOBALS['users'] = array();
function get_users( $args = array() ) { return array_values( $GLOBALS['users'] ); }
function get_userdata( $id ) { return isset( $GLOBALS['users'][ (int) $id ] ) ? $GLOBALS['users'][ (int) $id ] : false; }
// The site's clock for the Latest calls' times: UTC, in the formats WordPress itself starts with.
function wp_date( $format, $time = null ) { return gmdate( $format, $time ); }
$GLOBALS['rest_root'] = 'https://example.test/wp-json/';
function rest_url( $path = '' ) { return $GLOBALS['rest_root'] . ltrim( (string) $path, '/' ); }
function home_url( $p = '' ) { return 'https://example.test' . $p; }
function get_bloginfo( $k = 'name' ) { return 'Test'; }
function wp_specialchars_decode( $s, $q = null ) { return (string) $s; }
function number_format_i18n( $n, $d = 0 ) { return (string) $n; }
// Kept, so a flash can be read back from the raw meta the real WPCPM_Flash writes (BUILDER-3).
$GLOBALS['umeta'] = array();
function get_user_meta( $id, $k, $s = false ) { return $GLOBALS['umeta'][ (int) $id ][ $k ] ?? ''; }
function update_user_meta( $id, $k, $v ) { $GLOBALS['umeta'][ (int) $id ][ $k ] = $v; return true; }
// The flash slashes what it writes for core's user meta, which unslashes it; this one keeps what it
// is handed, so the slash is the identity here (bin/test-flash.php holds the flash to core's).
function wp_slash( $v ) { return $v; }
function delete_user_meta( $id, $k ) { unset( $GLOBALS['umeta'][ (int) $id ][ $k ] ); return true; }
// User 1 unless a check signs somebody else in: a flash is read once per user and request, so a check
// that reads a second notice reads it as a second user.
function get_current_user_id() { return isset( $GLOBALS['signed_in'] ) ? (int) $GLOBALS['signed_in'] : 1; }
function wp_get_current_user() { return new WP_User( get_current_user_id() ); }
// The screen's own drawing, as core prints it, so each tab can be drawn and read back the way a
// browser would post its forms: the nonce field is core's input, its id its name, then the referer.
function wp_create_nonce( $action = -1 ) { return 'nonce:' . $action; }
function wp_referer_field( $display = true ) {
	$field = '<input type="hidden" name="_wp_http_referer" value="/wp-admin/admin.php?page=wpcpm-settings" />';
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
function submit_button( $text = null, $type = 'primary', $name = 'submit', $wrap = true, $other = null ) {
	$id = is_array( $other ) && isset( $other['id'] ) ? $other['id'] : $name;
	echo '<p class="submit"><input type="submit" name="' . esc_attr( $name ) . '" id="' . esc_attr( $id ) . '" class="button button-' . esc_attr( $type ) . '" value="' . esc_attr( $text ) . '" /></p>';
}
function checked( $checked, $current = true, $display = true ) {
	$result = (string) $checked === (string) $current ? " checked='checked'" : '';
	if ( $display ) {
		echo $result;
	}
	return $result;
}
function selected( $selected, $current = true, $display = true ) {
	$result = (string) $selected === (string) $current ? " selected='selected'" : '';
	if ( $display ) {
		echo $result;
	}
	return $result;
}
function wp_kses( $s, $allowed = array() ) { return strip_tags( (string) $s, '<code>' ); }
function human_time_diff( $from, $to = 0 ) { return '2 hours'; }
function disabled( $disabled, $current = true, $display = true ) {
	$result = (string) $disabled === (string) $current ? " disabled='disabled'" : '';
	if ( $display ) {
		echo $result;
	}
	return $result;
}
// The Mentor Status Checker's screen asks whether the plugin it replaced is still active: it is not.
function is_plugin_active( $plugin ) { return false; }
// A result row the checker's screen draws is filled in from its defaults, as core's does it.
function wp_parse_args( $args, $defaults = array() ) { return array_merge( (array) $defaults, (array) $args ); }
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/' );
define( 'WPCPM_VERSION', 'test' );

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-admin-redirects.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-settings.php';
// The lists the screen draws its choices from, as the plugin's loader requires them. Neither the
// Airtable client nor the Institutions module is loaded here, so every list answers nothing and each
// tab draws the text inputs and textareas it always had, which the checks below read back.
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-settings-choices.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-request.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-flash.php';
// The guide index, as the plugin loads it, over the SQLite stand-in of the database: the tool's screen
// reads what it holds.
require_once __DIR__ . '/stubs/sqlite-wpdb.php';
/**
 * The SQLite stand-in, with the options table this suite keeps in `$GLOBALS['opts']`: a read of one option's row
 * straight from the table, as the switch of the students' and mentors' record makes under its lock, is answered from
 * it, as the column holds it (an array serialized). Every other statement goes to SQLite.
 */
class Settings_Suite_Wpdb extends WPCPM_Test_Wpdb {
	public $options = 'wp_options';
	public function get_var( $sql ) {
		if ( 1 !== preg_match( "/^SELECT option_value FROM wp_options WHERE option_name = '([a-z0-9_]+)'$/", (string) $sql, $m ) ) {
			return parent::get_var( $sql );
		}
		$this->last_error = '';
		// A check can make the read of one row fail (`$GLOBALS['wpdb_fail_read']`, its name), as a lock wait does.
		if ( ( $GLOBALS['wpdb_fail_read'] ?? '' ) === $m[1] ) {
			$this->last_error = 'Lock wait timeout exceeded; try restarting transaction';
			return null;
		}
		if ( ! array_key_exists( $m[1], $GLOBALS['opts'] ) ) {
			return null;
		}
		$value = $GLOBALS['opts'][ $m[1] ];
		return is_array( $value ) || is_object( $value ) ? serialize( $value ) : (string) $value;
	}
}
$GLOBALS['wpdb'] = new Settings_Suite_Wpdb();
$GLOBALS['wpdb']->create_guide_tables();
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-guide-text.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-guide-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-guide-search.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-guide-sources.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-ai-call.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-handbook-answer.php';
// The AI Mentor's persona, which the Need help? screen draws and its Save keeps (AI Mentor R3).
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-tutor.php';
// The rows every settings form is drawn with, and the settings screen with its own save handler,
// pressed for real in the BUILDER-3 section below.
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-form-errors.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-settings-rows.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-settings-screen.php';

/**
 * The one piece of the Institutions module the save of the switch asks (the whole-branch wave of release 2,
 * W1): whether the setting may be turned on, answered from `$GLOBALS['move_answer']` (true by default), each
 * ask counted. Its three questions are bin/test-institutions-sync.php's and bin/test-institution-agreement.php's.
 */
class WPCPM_Institutions_Index {
	public static function on_site() {
		return ! empty( WPCPM_Settings::get_value( 'institutions_on_site', false ) );
	}
	public static function may_turn_on() {
		$GLOBALS['move_asked'] = ( $GLOBALS['move_asked'] ?? 0 ) + 1;
		// What the other record's switch was at that moment, and how many rows the program's history held.
		$GLOBALS['move_asked_with'][] = array( ! empty( WPCPM_Settings::get_value( 'people_on_site', false ) ), count( $GLOBALS['program_rows'] ?? array() ) );
		return $GLOBALS['move_answer'] ?? true;
	}
}

/**
 * And the list of index changes owed (W2): emptied by the save that changes the switch, each call noting what the
 * switch was stored as at that moment.
 */
class WPCPM_Institution_Agreement {
	public static function forget_index_debts() {
		$GLOBALS['debts_forgotten'][] = ! empty( WPCPM_Settings::get()['institutions_on_site'] );
		return true;
	}
}

/** And the copies Airtable has not taken yet (W4): the schools' names, from `$GLOBALS['copy_names']`. */
// The module's one way of changing the switch, the real one, over the two stand-ins above (round 2, point 5).
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions-switch.php';
// The switch of the students' and mentors' record, real, and the reader it asks whether the setting is on.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-switch.php';
// The object cache, empty: every option is read from `$GLOBALS['opts']`, so there is no copy for the switch to let go
// or to set when it reads its rows afresh under its lock.
if ( ! function_exists( 'wp_cache_get' ) ) {
	function wp_cache_get( $key, $group = '', $force = false, &$found = null ) { $found = false; return false; }
}
if ( ! function_exists( 'wp_cache_set' ) ) {
	function wp_cache_set( $key, $value, $group = '', $expire = 0 ) { return true; }
}
if ( ! function_exists( 'wp_cache_delete' ) ) {
	function wp_cache_delete( $key, $group = '' ) { return true; }
}
// The switch's lock, which its way back takes: stood in, free unless a check says another process holds it until a
// time (`$GLOBALS['switch_lock_until']`), since this suite holds the screen, not the lock. A check can say another
// request holds a named lock (`$GLOBALS['locks_held']`, a registration's address among them), or that the switch's
// lock was taken over while the way back held it, until a time (`$GLOBALS['switch_lock_lost']`).
if ( ! class_exists( 'WPCPM_Lock' ) ) {
	class WPCPM_Lock {
		public static function take( $name, $ttl ) { return empty( $GLOBALS['switch_lock_until'] ) && ! in_array( (string) $name, (array) ( $GLOBALS['locks_held'] ?? array() ), true ) ? 'settings-suite' : ''; }
		public static function extend( $name, $token, $ttl ) { return empty( $GLOBALS['switch_lock_lost'] ) ? (string) $token : ''; }
		public static function release( $name, $token ) { return true; }
		public static function until( $name ) { return (int) ( $GLOBALS['switch_lock_until'] ?? 0 ) + (int) ( $GLOBALS['switch_lock_lost'] ?? 0 ); }
	}
}

// The track rules, whose comparison of a status with the past statuses the "Past students" section
// below holds the save to: the real one, since a stand-in would only agree with itself.
require_once WPCPM_PLUGIN_DIR . 'includes/tracks/class-wpcpm-track-definition.php';
// The three tools that keep settings, whose own IDs and labels name the scopes their settings save
// under, and whose own screens draw those settings: the real classes, since a scope named from a
// stand-in's ID would prove nothing.
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-tool.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-slack.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-mentor-checker-slack.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-mentor-checker.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-duplicate-finder.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-handbook.php';
// And the Emails tool, which keeps no settings but is registered: the Mail tab links its Log through
// the registry, so the real tool answers for its own address.
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-emails.php';
// The guide the Resources section links for program managers, which the Administrator Dashboard's
// Resources button opens and the screen's intros leave alone: the real list, since a stand-in's
// address would only agree with itself.
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-handbook-assistant.php';
// The enrollment ceilings the Institutions tab states: the real ones.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-import.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-areas.php';
// The Security tab's Latest calls: the date class, the abilities' labels (the real ones, since the table
// prints them) and a stand-in of the audit log that answers what a check sets. The real log's shape is
// pinned by bin/test-audit.php; the stand-in's rows carry the keys `entry_from()` gives.
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dates.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-abilities.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ability-answers.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-mcp.php';
require_once __DIR__ . '/stubs/scroll-regions.php';

class WPCPM_Institution_Audit {
	const KIND_PEOPLE_MOVED  = 'people_moved';
	const KIND_PEOPLE_FROZEN = 'people_frozen';
	const GROUND_MANAGER    = 'manager';
	const GROUND_SYSTEM     = 'system';
	const EVIDENCE_LIVE     = 'live';
	// The keys a way back cut short reads its own row back by; this stand-in keeps its rows in `program_rows`, so none
	// is found and the row is written.
	const POST_TYPE    = 'wpcpm_audit_entry';
	const META_PROGRAM = '_wpcpm_log_program';
	const META_KIND    = '_wpcpm_log_kind';
	const META_DATA    = '_wpcpm_log_data';

	public static $entries = array();
	public static $asked   = array();

	/**
	 * The rows about the program's own work, kept in `$GLOBALS['program_rows']`; refused while `refuse_program_row` is
	 * set, or, when it is a function, for each row it answers true for.
	 */
	public static function record_program( array $entry ) {
		$refuse = $GLOBALS['refuse_program_row'] ?? false;

		if ( $refuse instanceof Closure ? $refuse( $entry ) : ! empty( $refuse ) ) {
			return new WP_Error( 'db_insert_error', 'Could not insert post into the database.' );
		}

		$GLOBALS['program_rows'][] = $entry;

		return count( $GLOBALS['program_rows'] );
	}

	public static function mcp_entries( $limit = 100 ) {
		self::$asked[] = $limit;

		return $limit > 0 ? array_slice( self::$entries, 0, $limit ) : self::$entries;
	}

	// The persona field's fold reads the last save (1.123.110): `$persona_saves` stands in for the rows.
	public static $persona_saves = array();
	public static function tutor_persona_saves( $limit = 5 ) {
		return array_slice( self::$persona_saves, 0, max( 1, (int) $limit ) );
	}

	// A Need help? save that changes the AI Mentor's persona asks for this row (bin/test-tutor.php and bin/test-audit.php pin it).
	public static function record_tutor_persona( $actor, array $before, array $after ) {
		return 1;
	}
}

/**
 * The dashboards whose pages the landing-page rows link to, each at its published address, or at ''
 * once a check takes the page away.
 */
class WPCPM_Mentors_Dashboard {
	public static $url = 'https://example.test/mentor-report-card/';

	public static function page_url() {
		return self::$url;
	}
}

/** As above, for students. */
class WPCPM_Students_Dashboard {
	public static $url = 'https://example.test/student-dashboard/';

	public static function page_url() {
		return self::$url;
	}
}

/** As above, for institutions. */
class WPCPM_Institutions_Dashboard {
	public static $url = 'https://example.test/institution-dashboard/';

	public static function page_url() {
		return self::$url;
	}
}

/** As above, for sponsors. */
require_once __DIR__ . '/stubs/sponsor-card-url.php';
class WPCPM_Sponsors_Dashboard {
	const VIEW_ARG         = 'wpcpm_view';
	const VIEW_OFFERS      = 'offers';
	const VIEW_SPONSORSHIP = 'sponsorship';
	public static function card_url( $card, $record = '', $item = '' ) { return wpcpm_test_sponsor_card_url( self::page_url(), $card, $record, $item ); }
	public static $url = 'https://example.test/sponsor-dashboard/';

	public static function page_url() {
		return self::$url;
	}
}

/** The two-factor policy, as the Security tab reads it: whether the plugin is active, and its count. */
class WPCPM_Two_Factor {
	public static $available = true;
	public static $roles     = array();

	public static function status() {
		return array( 'available' => self::$available, 'roles' => self::$roles );
	}

	public static function required_roles() {
		return (array) WPCPM_Settings::get_value( 'two_factor_roles', array() );
	}
}

/**
 * The mentors sync's column names, which the Mentor Status Checker's screen reads beside its own
 * settings, and which say where the Mentors table's statuses are.
 */
class WPCPM_Mentors_Sync {
	const OPT_STATE = 'wpcpm_mentors_state';
	public static function is_record_id( $value ) { return (bool) preg_match( '/^rec[A-Za-z0-9]{14}$/', trim( (string) $value ) ); }
	public static function fields() {
		return array( 'mentor_name' => 'Full Name', 'mentor_profile' => 'WordPress profile', 'mentor_status' => 'Status', 'report_status' => 'Status' );
	}
}


/** The Countries table's map, as the areas read it: two countries, by record ID. */
class WPCPM_Countries {
	public static function all() { return array( 'recPOLAND00000001' => array( 'name' => 'Poland' ), 'recEGYPT00000001' => array( 'name' => 'Egypt' ) ); }
	public static function options() { return array_map( static function ( $row ) { return $row['name']; }, self::all() ); }
	public static function name_of( $id ) { return self::all()[ $id ]['name'] ?? ''; }
}
/** The one-field choice, as a select the checks can read: the script that turns it into a combobox is not under test here. */
class WPCPM_Dashboards {
	public static function compare_names( $a, $b ) { return strnatcasecmp( (string) $a, (string) $b ); }
	public static function render_combo( array $args ) { echo '<select name="' . esc_attr( $args['name'] ) . '" id="' . esc_attr( $args['id'] ) . '"></select>'; }
}
function remove_accents( $s ) { return (string) $s; }

/** The mail layer, for the Mail tab: what is queued; and every email the way back sends, kept in `$GLOBALS['mailed']`. */
class WPCPM_Mail {
	public static $queued = 0;

	public static function queued() {
		return self::$queued;
	}

	public static function send_to( $address, $mail_id, $build ) {
		$GLOBALS['mailed'][] = array( $address, $mail_id );

		return true;
	}
}

/** The email log, for the Mail tab's Recent mail: how many failed, and since when it was asked. */
class WPCPM_Mail_Log {
	const KEEP_DAYS     = 30;
	const STATUS_FAILED = 'failed';

	public static $failed = 0;
	public static $asked  = array();

	public static function failures_since( $since_utc ) {
		self::$asked[] = $since_utc;

		return self::$failed;
	}
}

/**
 * One method's source, from its signature to its closing brace at class indent.
 *
 * @param string $source The class file.
 * @param string $name   The method's name.
 * @return string The method, or '' when the class has none by that name.
 */
function method_source( $source, $name ) {
	if ( ! preg_match( '/\n\t(?:public |private |protected )?(?:static )?function ' . preg_quote( $name, '/' ) . '\(/', $source, $m, PREG_OFFSET_CAPTURE ) ) {
		return '';
	}

	$method = substr( $source, $m[0][1] );
	$end    = strpos( $method, "\n\t}\n" );

	return false === $end ? $method : substr( $method, 0, $end );
}

$fail = 0;
function ck( $label, $actual, $expected ) {
	global $fail;
	$ok = $actual === $expected;
	if ( ! $ok ) { $fail++; }
	echo ( $ok ? "ok   " : "FAIL " ) . $label . "\n";
	if ( ! $ok ) {
		echo "       expected: " . var_export( $expected, true ) . "\n";
		echo "       actual:   " . var_export( $actual, true ) . "\n";
	}
}

/* ---- every rendered field survives a save ------------------------------- */

echo "=== Nothing the form renders is discarded ===\n";

// Every form that saves settings: the Settings screen's tabs, and the Settings section each of three
// tools draws on its own screen, posting to the same handler.
$screen_source = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-settings-screen.php' );
$tool_files    = array(
	'mentor-status-checker' => 'includes/tools/class-wpcpm-mentor-checker.php',
	'duplicate-finder'      => 'includes/tools/class-wpcpm-duplicate-finder.php',
	'handbook'              => 'includes/tools/class-wpcpm-handbook.php',
);
$tool_sources  = '';

foreach ( $tool_files as $tool_file ) {
	$tool_sources .= (string) file_get_contents( WPCPM_PLUGIN_DIR . $tool_file );
}

$forms_source = $screen_source . $tool_sources;
$defaults     = WPCPM_Settings::defaults();

// The fields the forms put on the page, however they draw them: through one of the shared row
// helpers, or by hand.
$rendered = array();

preg_match_all( "/WPCPM_Settings_Rows::(?:text|number|select|checklist|reviewers|landing)_row\(\s*\n?\s*'([a-z_]+)'/", $forms_source, $m );
$rendered = array_merge( $rendered, $m[1] );

preg_match_all( '/name="([a-z_]+)(?:\[\])?"/', $forms_source, $m );
$rendered = array_merge( $rendered, $m[1] );

$rendered = array_values( array_intersect( array_unique( $rendered ), array_keys( $defaults ) ) );

ck( 'the forms render a meaningful number of settings', array( count( $rendered ) > 20 ), array( true ) );

// One set of row helpers for every settings form, public and static, so the Settings screen and each
// tool's Settings section draw a setting the same way. Asked before anything is drawn with them.
$helpers = array();

foreach ( array( 'text_row', 'number_row', 'select_row', 'checklist_row', 'reviewers_row', 'landing_row', 'close_row', 'details_after', 'open_details', 'close_details', 'screen_reader_about', 'typed' ) as $helper ) {
	$found              = method_exists( 'WPCPM_Settings_Rows', $helper ) ? new ReflectionMethod( 'WPCPM_Settings_Rows', $helper ) : null;
	$helpers[ $helper ] = null === $found ? null : array( $found->isPublic(), $found->isStatic() );
}

ck( 'the row helpers are one class\'s, public and static, shared by the Settings screen and the tools, and neither keeps a copy of its own',
    array( $helpers, preg_match_all( '/function (?:text|number|select|checklist|reviewers|textarea|landing)_row\(/', $forms_source ) ),
    array( array_fill_keys( array_keys( $helpers ), array( true, true ) ), 0 ) );

// A hand-drawn row with a fold ends through the rows' own closer, which draws the fold named for the
// row, and a fold opened by hand is closed by the rows' own closer: neither the screen nor a tool
// draws a fold directly, writes its end tag or ends a row after one by hand, so no fold goes unnamed.
ck( 'a hand-drawn row with a fold ends, and a fold opened by hand closes, through the rows class, so every fold is named for its row',
    array( substr_count( $forms_source, 'WPCPM_Settings_Rows::details_after(' ), substr_count( $forms_source, '</details>' ), substr_count( $forms_source, "echo '</td></tr>';" ) ),
    array( 0, 0, 0 ) );

// The handler reads from the defaults, so what it forwards is derivable rather than listed.
// Asserted by *reading the source*: the failure being pinned is a hand-written list drifting
// from the form, and a list cannot drift if there is not one.
ck( 'the handler derives its keys from the defaults, not a hand-written list',
    array(
        false !== strpos( $screen_source, '$defaults = WPCPM_Settings::defaults();' ),
        false !== strpos( $screen_source, "\$keys = array( 'api_token'" ),
    ),
    array( true, false ) );

// A round trip through the real sanitizer for every non-boolean field, with a value that is
// recognizably ours coming back. Every key in the defaults must appear here or in the
// boolean probe below, and that is asserted, so a setting cannot be added without its
// round trip - the failure this file exists for is a field that saves nothing.
$probe = array(
	'api_token'                     => 'patTESTTOKEN1234567890',
	'schema_token'                  => 'patSCHEMATOKEN9876543210',
	'base_id'                       => 'appPROBE0000000001',
	'mentors_table'                 => 'tblPROBE0000000002',
	'mentor_status'                 => 'Probe active',
	'reports_table'                 => 'tblPROBE0000000003',
	'students_table'                => 'tblPROBE0000000004',
	'tutors_table'                  => 'tblPROBE0000000014',
	'feedback_table'                => 'tblPROBE0000000005',
	'institutions_table'            => 'tblPROBE0000000001',
	'teams_table'                   => 'tblPROBE0000000006',
	'institutions_name_field'       => 'Probe institution',
	'teams_name_field'              => 'Probe field',
	'student_statuses'              => array( 'Probe current', 'Probe paused' ),
	'past_statuses'                 => array( 'Probe past' ),
	'on_inactive'                   => 'keep',
	'handbook_model'                => 'gemini-2.5-flash',
	'handbook_backup_model'         => 'probe-backup',
	'handbook_access'               => 'program',
	'handbook_limit'                => '35',
	// The AI Mentor (AI Mentor R3).
	'tutor_accounts'                => "student-a\nstudent-b",
	'tutor_turns'                   => '45',
	// The Help Center release: who the AI Mentor is open to, off its default of every student, and the
	// site's daily cap for all students together, off its default of 300.
	'tutor_open'                    => 'listed',
	'tutor_site_turns'              => '450',
	'student_on_inactive'           => 'keep',
	'checker_source_status'         => 'Probe status',
	'checker_target_status'         => 'Probe target',
	'checker_course_slug'           => 'probe-course',
	'checker_course_title'          => 'Probe course',
	'checker_completion_phrase'     => 'Probe phrase',
	'checker_timeline_filter'       => 'all',
	'checker_max_pages'             => '7',
	'checker_batch_size'            => '4',
	'checker_request_delay'         => '250',
	'checker_cache_ttl'             => '7200',
	// Put together, not written out: GitHub's push protection reads a webhook-shaped literal as a secret.
	'checker_slack_webhook'         => 'https://hooks.slack.com/services/' . 'T0PROBE/B0PROBE/probeprobeprobe',
	'checker_slack_channel'         => '#probe-channel',
	// Institutions module.
	'countries_table'               => 'tblPROBE0000000008',
	'countries_name_field'          => 'Probe country',
	'institution_new_stage'         => 'Probe stage',
	'institution_active_stages'     => array( 'Probe stage', 'Probe confirmed' ),
	'two_factor_roles'              => array( 'administrator', 'wpcpm_mentor' ),
	// Claude access (MCP), 1.123.30: the switch is probed with the other switches below.
	'mcp_users'                     => array( 3, 7, 12 ),
	'mcp_calls_per_hour'            => '300',
	'mcp_calls_per_day'             => '900',
	'mcp_people_per_hour'           => '25',
	'mcp_log_days'                  => '30',
	'institution_on_inactive'       => 'keep',
	'application_spam_days'         => '45',
	'application_rejected_days'     => '400',
	'application_approved_days'     => '90',
	'application_trusted_proxy'     => '203.0.113.7',
	'agreement_max_mb'              => '20',
	'agreement_uploads_per_day'     => '8',
	'agreement_generations_per_day' => '15',
	'agreement_review_days'         => '5',
	'agreement_doc_url'             => 'https://docs.google.com/document/d/PROBEDOC/edit',
	'agreement_notify'              => 'one@example.org,two@example.org',
	'agreement_discard_days'        => '60',
	'invite_retention_days'         => '45',
	// The semester report approval flow.
	'report_autodraft_grace_days'   => '30',
	'report_notify'                 => 'one@example.org,two@example.org',
	// The Sponsors module.
	'sponsor_on_inactive'           => 'revoke',
	'sponsor_notify'                => 'probe-one@example.org,probe-two@example.org',
	'logo_max_kb'                   => '2048',
	'offer_low_stock'               => '250',
	'sponsor_tier_grace_until'      => '2027-03-31',
	// Mentor applications (1.122.31).
	'mentor_notify'                 => 'probe-one@example.test,probe-two@example.test',
	'mentor_course_link'            => 'https://learn.example.test/course/probe/?group=PROBE',
	'mentor_lapse_days'             => '120',
	'student_registration_stages'   => array( 'Confirmed', 'Student' ),
	// Interest from students (1.123.64): who is told of a new one.
	'student_interest_notify'       => 'probe-one@example.test,probe-two@example.test',
	// Quiet students: the switch, and the days, which the probe sets off their defaults.
	'student_flags_mode'            => 'preview',
	'student_quiet_days'            => '21',
	// Cohort planning (1.123.68): students per mentor, off its default of 3.
	'students_per_mentor'           => '4',
	// The Emails tool's contact address (1.122.19).
	'mail_contact'                  => 'programs@example.test',
	// The areas of responsibility (Institutions off Airtable, R1): a region's Administrator, and a
	// country moved out of the region the plugin ships. The move comes back as the override it makes.
	'institution_areas'             => array( 'countries' => array(), 'regions' => array( 'europe' => 12 ) ),
	'institution_regions'           => array( 'move_country' => 'recEGYPT00000001', 'move_region' => 'middle-east' ),
);
$probe_comes_back = array( 'institution_regions' => array( 'recEGYPT00000001' => 'middle-east' ) );

$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = WPCPM_Settings::defaults();

$saved = WPCPM_Settings::save( $probe );

foreach ( $probe as $key => $value ) {
	// Integers are posted as strings and come back cast; everything else comes back as sent.
	$expected = is_int( $defaults[ $key ] ) ? (int) $value : $value;
	$expected = array_key_exists( $key, $probe_comes_back ) ? $probe_comes_back[ $key ] : $expected;

	ck( sprintf( '%s survives the save', $key ), array( $saved[ $key ] ), array( $expected ) );
}

// Every checkbox, flipped away from its default so a value stuck at the default shows.
$bool_probe = array();

foreach ( $defaults as $key => $default ) {
	if ( is_bool( $default ) ) {
		$bool_probe[ $key ] = ! $default;
	}
}

$saved = WPCPM_Settings::save( $bool_probe );

foreach ( $bool_probe as $key => $value ) {
	ck( sprintf( '%s can be flipped to %s', $key, var_export( $value, true ) ), array( $saved[ $key ] ), array( $value ) );
}

echo "\n=== The schema token, the second secret ===\n";

$GLOBALS['opts'] = array( WPCPM_Settings::OPT_NAME => array( 'schema_token' => 'patKEEPME0000000000' ) );

ck( 'a blank schema token leaves the stored one alone, as the everyday token does',
    WPCPM_Settings::save( array( 'schema_token' => '' ) )['schema_token'], 'patKEEPME0000000000' );

$GLOBALS['opts'] = array( WPCPM_Settings::OPT_NAME => array( 'schema_token' => 'patKEEPME0000000000' ) );

ck( 'the mask coming back on submit never overwrites it either',
    WPCPM_Settings::save( array( 'schema_token' => WPCPM_Settings::masked_schema_token() ) )['schema_token'], 'patKEEPME0000000000' );

$GLOBALS['opts'] = array( WPCPM_Settings::OPT_NAME => array( 'schema_token' => 'patKEEPME0000000000' ) );

// A field that only ever shows a mask has no other way to say "take it away", and a site that
// has finished creating columns should be able to put the right back.
ck( 'and the word remove clears it, which is the only way to take the right away again',
    WPCPM_Settings::save( array( 'schema_token' => 'Remove' ) )['schema_token'], '' );

$GLOBALS['opts'] = array( WPCPM_Settings::OPT_NAME => array( 'schema_token' => 'patKEEPME0000000000' ) );

ck( 'the mask shows the last four characters and nothing else',
    WPCPM_Settings::masked_schema_token(), str_repeat( "\u{2022}", 12 ) . '0000' );

ck( 'and the site knows whether it may create columns at all',
    array( WPCPM_Settings::has_schema_token(), ( function () { $GLOBALS['opts'] = array( WPCPM_Settings::OPT_NAME => array( 'schema_token' => '' ) ); return WPCPM_Settings::has_schema_token(); } )() ),
    array( true, false ) );

ck( 'every setting has a round-trip probe',
    array_values( array_diff( array_keys( $defaults ), array_keys( $probe ), array_keys( $bool_probe ) ) ),
    array() );

ck( 'and every probe names a real setting',
    array_values( array_diff( array_keys( $probe ), array_keys( $defaults ) ) ),
    array() );

/* ---- the shapes that are easy to get wrong ------------------------------ */

echo "\n=== Awkward shapes ===\n";

// An unchecked checkbox posts nothing, so "off" and "this form did not render it" look the
// same. The handler always supplies every boolean, which is why this works.
$saved = WPCPM_Settings::save( array( 'handbook_enabled' => false ) );
ck( 'a boolean can be switched off', array( $saved['handbook_enabled'] ), array( false ) );

$saved = WPCPM_Settings::save( array( 'handbook_enabled' => '1' ) );
ck( 'and on again', array( $saved['handbook_enabled'] ), array( true ) );

// Send to mentors (AI Mentor R2): off by default, on the Need help? screen's scope, read as `handbook_enabled` is.
ck( 'Send to mentors ships off', array( WPCPM_Settings::defaults()['handbook_to_mentors'] ?? null ), array( false ) );
ck( 'and belongs to the Need help? screen\'s scope', array( in_array( 'handbook_to_mentors', WPCPM_Settings::scope_keys( 'tool:handbook' ), true ) ), array( true ) );
$saved = WPCPM_Settings::save( array( 'handbook_to_mentors' => '1' ) );
ck( 'it can be switched on', array( $saved['handbook_to_mentors'] ), array( true ) );
$saved = WPCPM_Settings::save( array( 'handbook_limit' => '35' ) );
ck( 'a save that does not name it leaves it as it was', array( $saved['handbook_to_mentors'] ), array( true ) );
$saved = WPCPM_Settings::save( array( 'handbook_to_mentors' => '' ) );
ck( 'and it can be switched off again', array( $saved['handbook_to_mentors'] ), array( false ) );

// The AI Mentor's settings (AI Mentor R3): the accounts it is open to and the messages a day, under Need help?'s scope.
ck( 'the AI Mentor is open to nobody and allows 30 messages a day by default',
    array( WPCPM_Settings::defaults()['tutor_accounts'] ?? null, WPCPM_Settings::defaults()['tutor_turns'] ?? null ), array( '', 30 ) );
ck( 'both belong to the Need help? screen\'s scope',
    array( in_array( 'tutor_accounts', WPCPM_Settings::scope_keys( 'tool:handbook' ), true ), in_array( 'tutor_turns', WPCPM_Settings::scope_keys( 'tool:handbook' ), true ) ), array( true, true ) );
$saved = WPCPM_Settings::save( array( 'tutor_accounts' => "  student-a \n\nStudent-B\r\n", 'tutor_turns' => '45' ) );
ck( 'the accounts are saved one a line, trimmed, blank lines gone, and the turns as a number',
    array( $saved['tutor_accounts'], $saved['tutor_turns'] ), array( "student-a\nStudent-B", 45 ) );
$saved = WPCPM_Settings::save( array( 'tutor_turns' => '9999' ) );
ck( 'the turns are capped at 200', array( $saved['tutor_turns'], $saved['tutor_accounts'] ), array( 200, "student-a\nStudent-B" ) );
$saved = WPCPM_Settings::save( array( 'tutor_turns' => '-5' ) );
ck( 'and held at 1 at the least', $saved['tutor_turns'], 1 );
$saved = WPCPM_Settings::save( array( 'tutor_accounts' => '' ) );
ck( 'an empty box means nobody', $saved['tutor_accounts'], '' );
WPCPM_Settings::save( array( 'tutor_turns' => '30' ) );

// Who can use the AI Mentor, and its turns a day for all students together (the Help Center release, the owner's
// decisions of 14 Dec 2026: every student by default, and the site's cap a setting, 300 as the code had it).
ck( 'the AI Mentor is open to every student by default, and answers 300 messages a day for all students together',
    array( WPCPM_Settings::defaults()['tutor_open'] ?? null, WPCPM_Settings::defaults()['tutor_site_turns'] ?? null ), array( 'students', 300 ) );
ck( 'both belong to the Need help? screen\'s scope',
    array( in_array( 'tutor_open', WPCPM_Settings::scope_keys( 'tool:handbook' ), true ), in_array( 'tutor_site_turns', WPCPM_Settings::scope_keys( 'tool:handbook' ), true ) ), array( true, true ) );
$saved = WPCPM_Settings::save( array( 'tutor_open' => 'listed' ) );
ck( 'the list can be chosen', $saved['tutor_open'], 'listed' );
$saved = WPCPM_Settings::save( array( 'tutor_open' => 'students' ) );
ck( 'and every student again', $saved['tutor_open'], 'students' );
$saved = WPCPM_Settings::save( array( 'tutor_open' => 'listed' ) );
$saved = WPCPM_Settings::save( array( 'tutor_open' => 'nobody' ) );
ck( 'anything else is every student, the default', $saved['tutor_open'], 'students' );
$saved = WPCPM_Settings::save( array( 'tutor_site_turns' => '1200' ) );
ck( 'the turns for all students are saved as a number', $saved['tutor_site_turns'], 1200 );
$saved = WPCPM_Settings::save( array( 'tutor_site_turns' => '20000' ) );
ck( 'capped at 10,000', $saved['tutor_site_turns'], 10000 );
$saved = WPCPM_Settings::save( array( 'tutor_site_turns' => '0' ) );
ck( 'and held at 1 at the least', $saved['tutor_site_turns'], 1 );
$saved = WPCPM_Settings::save( array( 'tutor_site_turns' => '450' ) );
$saved = WPCPM_Settings::save( array( 'tutor_site_turns' => 'abc' ) );
ck( 'something that is not a number leaves the saved turns as they were', $saved['tutor_site_turns'], 450 );
WPCPM_Settings::save( array( 'tutor_site_turns' => '300' ) );

// The plugin stores no AI key and chooses no provider (version 4: Settings > Connectors does), so a
// key or a provider posted is not a setting, is not saved, and no mask of one exists to post back.
$saved = WPCPM_Settings::save( array( 'handbook_key' => 'AQ.the-real-key', 'handbook_provider' => 'gemini', 'handbook_limit' => '33' ) );
ck( 'a posted AI key and provider are ignored: neither is a setting, nor in the stored option, while the setting posted beside them is saved',
    array( array_key_exists( 'handbook_key', $saved ), array_key_exists( 'handbook_provider', $saved ), array_key_exists( 'handbook_key', $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] ), array_key_exists( 'handbook_provider', $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] ), $saved['handbook_limit'], method_exists( 'WPCPM_Settings', 'masked_handbook_key' ) ),
    array( false, false, false, false, 33, false ) );

// The checker's Slack webhook is a secret of the same kind (7 October 2026): the screen shows a
// mask, blank and the mask keep it, the word "remove" takes it away, and only an incoming webhook
// on hooks.slack.com is taken - the message names mentors, so a typo must not send it elsewhere.
$hook  = 'https://hooks.slack.com/services/' . 'T00000000/B00000000/' . 'therealsecretpart';
$saved = WPCPM_Settings::save( array( 'checker_slack_webhook' => '  ' . $hook . ' ' ), 'tool:mentor-status-checker' );
ck( 'a Slack incoming webhook is saved, trimmed', $saved['checker_slack_webhook'], $hook );
ck( 'and the screen is only ever given a mask of it, ending as it ends',
    array( false === strpos( WPCPM_Settings::masked_slack_webhook(), 'services' ), substr( WPCPM_Settings::masked_slack_webhook(), -4 ) ),
    array( true, 'part' ) );

$saved = WPCPM_Settings::save( array( 'checker_slack_webhook' => WPCPM_Settings::masked_slack_webhook() ), 'tool:mentor-status-checker' );
$blank = WPCPM_Settings::save( array( 'checker_slack_webhook' => '' ), 'tool:mentor-status-checker' );
ck( 'posting the mask back, or nothing, keeps it', array( $saved['checker_slack_webhook'], $blank['checker_slack_webhook'] ), array( $hook, $hook ) );

$refused = WPCPM_Settings::save( array( 'checker_slack_webhook' => 'https://example.test/services/T0/B0/x' ), 'tool:mentor-status-checker' );
ck( 'an address that is not a Slack incoming webhook is refused: the one saved stays, and the sentence says why',
    array( $refused['checker_slack_webhook'], WPCPM_Settings::last_refused() ), array( $hook, array( 'checker_slack_webhook' => 'Give the address Slack showed when the incoming webhook was made, or type remove to clear it. The webhook saved before was kept.' ) ) );

$listed = WPCPM_Settings::save( array( 'checker_slack_webhook' => array( $hook . 'x' ) ), 'tool:mentor-status-checker' );
ck( 'a webhook posted as a list, which no form of the plugin\'s sends, is refused like any other bad value rather than ending the save',
    array( $listed['checker_slack_webhook'], array_keys( WPCPM_Settings::last_refused() ) ), array( $hook, array( 'checker_slack_webhook' ) ) );

$removed = WPCPM_Settings::save( array( 'checker_slack_webhook' => 'Remove' ), 'tool:mentor-status-checker' );
ck( 'the word remove takes it away, and then there is no mask to show',
    array( $removed['checker_slack_webhook'], WPCPM_Settings::masked_slack_webhook() ), array( '', '' ) );

$channel = WPCPM_Settings::save( array( 'checker_slack_channel' => ' #mentors ' ), 'tool:mentor-status-checker' );
ck( 'the channel the message names is saved as typed, trimmed', $channel['checker_slack_channel'], '#mentors' );

// The Emails tool's Contact address in emails, which every email's footer names (1.122.19): an
// address, or blank for none; anything else keeps the one saved, and the Signature and footer tab
// is told why.
$contact = WPCPM_Settings::save( array( 'mail_contact' => ' programs@example.test ' ), 'tool:emails' );
$typo    = WPCPM_Settings::save( array( 'mail_contact' => 'programs@' ), 'tool:emails' );
ck( 'the contact address in emails is saved trimmed, and one that is not an address is refused: the one saved stays, and the sentence says why; the old notice flash is gone',
    array( $contact['mail_contact'], $typo['mail_contact'], WPCPM_Settings::last_refused(), WPCPM_Flash::take( 'emails-contact-refused' ) ),
    array( 'programs@example.test', 'programs@example.test', array( 'mail_contact' => 'Enter one email address, such as program@example.org, or leave the box empty to name none. The address saved before was kept.' ), '' ) );
ck( 'and a blank one clears it', WPCPM_Settings::save( array( 'mail_contact' => '' ), 'tool:emails' )['mail_contact'], '' );

$saved = WPCPM_Settings::save( array( 'handbook_access' => 'nonsense' ) );
ck( 'an unknown audience falls back to mentors', array( $saved['handbook_access'] ), array( 'mentor' ) );

$saved = WPCPM_Settings::save( array( 'handbook_limit' => '9999' ) );
ck( 'the rate limit is capped', array( $saved['handbook_limit'] ), array( 200 ) );

// Google AI Studio is the only provider, so there is no endpoint to configure and nothing
// here should invent one.
ck( 'no endpoint setting exists to be got wrong',
    array( array_key_exists( 'handbook_endpoint', WPCPM_Settings::defaults() ) ), array( false ) );

/* ---- the institutions settings ------------------------------------------ */

echo "\n=== Institutions settings ===\n";

// The settings screen does not render the four institution switches yet, so a save of the
// existing form omits them. That must leave them alone - the same input switches off a
// checkbox the form does render, which is the contrast being pinned.
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = array_merge(
	WPCPM_Settings::defaults(),
	array(
		'institution_provision' => true,
		'institution_home'      => true,
		'applications_enabled'  => true,
		'import_enabled'        => true,
		'auto_sync'             => true,
	)
);

$saved = WPCPM_Settings::save( array( 'base_id' => 'appPROBE0000000002' ) );

foreach ( array( 'institution_provision', 'institution_home', 'applications_enabled', 'import_enabled' ) as $flag ) {
	ck( sprintf( '%s survives a save that omits it', $flag ), array( $saved[ $flag ] ), array( true ) );
}

ck( 'while a checkbox the form renders is switched off by the same save', array( $saved['auto_sync'] ), array( false ) );

$saved = WPCPM_Settings::save( array( 'institution_provision' => '', 'institution_home' => '0' ) );
ck( 'and an explicit off is honoured', array( $saved['institution_provision'], $saved['institution_home'] ), array( false, false ) );

// Each integer is clamped at both ends. The floors are the point: a typo of 0 in a retention
// field would otherwise purge everything on the next cron run.
$ranges = array(
	'application_spam_days'         => array( 1, 365 ),
	'application_rejected_days'     => array( 30, 3650 ),
	'application_approved_days'     => array( 0, 3650 ),
	'agreement_max_mb'              => array( 1, 50 ),
	'agreement_uploads_per_day'     => array( 1, 50 ),
	'agreement_generations_per_day' => array( 1, 100 ),
	'agreement_review_days'         => array( 1, 60 ),
	'agreement_discard_days'        => array( 7, 365 ),
	'invite_retention_days'         => array( 7, 365 ),
);

foreach ( $ranges as $key => $range ) {
	$saved = WPCPM_Settings::save( array( $key => (string) ( $range[0] - 1 ) ) );
	ck( sprintf( '%s is floored at %d', $key, $range[0] ), array( $saved[ $key ] ), array( $range[0] ) );

	$saved = WPCPM_Settings::save( array( $key => (string) ( $range[1] + 1 ) ) );
	ck( sprintf( '%s is capped at %d', $key, $range[1] ), array( $saved[ $key ] ), array( $range[1] ) );

	$saved = WPCPM_Settings::save( array( $key => (string) $range[0] ) );
	ck( sprintf( '%s accepts its floor', $key ), array( $saved[ $key ] ), array( $range[0] ) );
}

// The notify list: commas or newlines, valid addresses kept once; an entry that is no address refuses
// the list, which keeps what was stored and says which entries (SET-02, 1.123.58).
$saved = WPCPM_Settings::save( array( 'agreement_notify' => "one@example.org,\ntwo@example.org, one@example.org\n\n  three@example.org  " ) );
ck( 'agreement_notify keeps the addresses, each once, in the order typed',
    array( $saved['agreement_notify'], WPCPM_Settings::last_refused() ), array( 'one@example.org,two@example.org,three@example.org', array() ) );

$saved = WPCPM_Settings::save(
	array(
		'agreement_notify' => "one@example.org, not-an-address\ntwo@example.org,name@\n@example.org, one@example.org\n\n  three@example.org  ",
	)
);
ck( 'and refuses a list with an entry that is no address: the stored list stays, and the sentence names each wrong entry as typed',
    array( $saved['agreement_notify'], WPCPM_Settings::last_refused() ),
    array( 'one@example.org,two@example.org,three@example.org', array( 'agreement_notify' => '"not-an-address", "name@", "@example.org" are not email addresses, so the list was not saved. Correct them or remove them, then save again.' ) ) );

$saved = WPCPM_Settings::save( array( 'agreement_notify' => "nothing\njavascript:alert(1) one@example.org" ) );
ck( 'two wrong entries are each named, in quotes', WPCPM_Settings::last_refused(), array( 'agreement_notify' => '"nothing", "javascript:alert(1)" are not email addresses, so the list was not saved. Correct them or remove them, then save again.' ) );

$saved = WPCPM_Settings::save( array( 'agreement_notify' => 'one@example.org, typo@' ) );
ck( 'and a single wrong entry in the singular', WPCPM_Settings::last_refused(), array( 'agreement_notify' => '"typo@" is not an email address, so the list was not saved. Correct it or remove it, then save again.' ) );

$saved = WPCPM_Settings::save( array( 'agreement_notify' => '' ) );
ck( 'a list the save would empty is refused too, unless its box says every Administrator account',
    array( $saved['agreement_notify'], WPCPM_Settings::last_refused() ),
    array( 'one@example.org,two@example.org,three@example.org', array( 'agreement_notify' => 'Name at least one address, or tick the box above to mail every Administrator account.' ) ) );

$saved = WPCPM_Settings::save( array( 'agreement_notify' => 'kept-below@example.org', 'agreement_notify' . WPCPM_Settings::EVERYONE_SUFFIX => true ) );
ck( 'the box "Mail every Administrator account instead of the people below" writes the list empty, whatever the list below it holds, and refuses nothing',
    array( $saved['agreement_notify'], WPCPM_Settings::last_refused() ), array( '', array() ) );

$saved = WPCPM_Settings::save( array( 'agreement_notify' => 'not-an-address', 'agreement_notify' . WPCPM_Settings::EVERYONE_SUFFIX => true ) );
ck( 'and with the box ticked a list that is no address is not read at all', array( $saved['agreement_notify'], WPCPM_Settings::last_refused() ), array( '', array() ) );

$saved = WPCPM_Settings::save( array( 'agreement_notify' => '' ) );
ck( 'an empty list with the box unticked is refused even when the stored list is empty, the stored list kept', array( $saved['agreement_notify'], array_keys( WPCPM_Settings::last_refused() ) ), array( '', array( 'agreement_notify' ) ) );

$saved = WPCPM_Settings::patch( array( 'report_notify' => '', 'report_notify' . WPCPM_Settings::EVERYONE_SUFFIX => true ) );
ck( 'a patch carrying the box writes the list empty, as wp wpcredits setting set <key> everyone does', array( $saved['report_notify'], WPCPM_Settings::last_refused() ), array( '', array() ) );

WPCPM_Settings::save( array( 'agreement_notify' => "one@example.org,\ntwo@example.org,three@example.org" ) );

$saved = WPCPM_Settings::save( array( 'agreement_notify' => 'kept@example.org' ) );
$saved = WPCPM_Settings::save( array( 'base_id' => 'appPROBE0000000003' ) );
ck( 'a save that omits the field leaves it alone', array( $saved['agreement_notify'] ), array( 'kept@example.org' ) );

$saved = WPCPM_Settings::save( array( 'agreement_notify' => 'A@Example.org, a@example.org' ) );
ck( 'one mailbox typed two ways is kept once', array( $saved['agreement_notify'] ), array( 'a@example.org' ) );

$saved = WPCPM_Settings::save( array( 'agreement_notify' => array( array( 'nested' ), 'b@example.org' ) ) );
ck( 'a nested array in a crafted request is skipped, not fatal', array( $saved['agreement_notify'] ), array( 'b@example.org' ) );

// The trusted proxy is compared with `REMOTE_ADDR`, so it is an IP or nothing. A value that
// can never match would read as a setting while trusting no header, which is empty in disguise;
// a list, a range or a URL is refused for the same reason, since none of them is one address.
foreach ( array(
	'not an ip'                => '',
	'203.0.113.7, 203.0.113.8' => '',
	'203.0.113.0/24'           => '',
	'https://203.0.113.7'      => '',
	'203.0.113.7'              => '203.0.113.7',
	' 203.0.113.7 '            => '203.0.113.7',
	'2001:db8::7'              => '2001:db8::7',
	''                         => '',
) as $typed => $want ) {
	$saved = WPCPM_Settings::save( array( 'application_trusted_proxy' => $typed ) );
	ck( sprintf( 'application_trusted_proxy refuses or keeps "%s"', $typed ), $saved['application_trusted_proxy'], $want );
}

$saved = WPCPM_Settings::save( array( 'application_trusted_proxy' => '203.0.113.7' ) );
$saved = WPCPM_Settings::save( array( 'base_id' => 'appPROBE0000000004' ) );
ck( 'a save that omits the proxy leaves it alone', $saved['application_trusted_proxy'], '203.0.113.7' );

$saved = WPCPM_Settings::save( array( 'application_trusted_proxy' => array( '203.0.113.7' ) ) );
ck( 'an array in a crafted request is dropped, not fatal', $saved['application_trusted_proxy'], '' );

// The generation ceiling is clamped like the other counts; its floor is 1 because 0 would refuse
// every institution its own template.
$saved = WPCPM_Settings::save( array( 'agreement_generations_per_day' => '250' ) );
ck( 'agreement_generations_per_day is capped at 100', $saved['agreement_generations_per_day'], 100 );
$saved = WPCPM_Settings::save( array( 'agreement_generations_per_day' => '0' ) );
ck( 'and floored at 1', $saved['agreement_generations_per_day'], 1 );
$saved = WPCPM_Settings::save( array( 'agreement_generations_per_day' => '10' ) );
ck( 'and the default of ten is inside the range', $saved['agreement_generations_per_day'], WPCPM_Settings::defaults()['agreement_generations_per_day'] );

// The save handler reads every rendered checkbox unconditionally and skips the ones the
// form does not render yet; the two lists must agree with the form itself, or a switch is
// either silently turned off on every save or silently never saved.
preg_match( '/const UNRENDERED_SWITCHES = array\((.*?)\);/', $screen_source, $m );
preg_match_all( "/'([a-z_]+)'/", isset( $m[1] ) ? $m[1] : '', $listed );
preg_match_all( '/name="([a-z_]+)"/', $forms_source, $rendered );
// A landing page's switch is drawn by the row helper the four landing pages share, which names it.
preg_match_all( "/WPCPM_Settings_Rows::landing_row\(\s*\n?\s*'([a-z_]+)'/", $forms_source, $landing_switches );
$rendered[1] = array_merge( $rendered[1], $landing_switches[1] );
$switches    = array_keys( array_filter( WPCPM_Settings::defaults(), 'is_bool' ) );

// **The list being empty is a fine answer, and used not to be.** This asserted it was not
// empty, on the reasoning that a switch was always going to be waiting for its screen. Then
// the import's screen shipped, the last entry came out, and the assertion failed for the
// state everybody wants: every switch has a box. What actually matters is the pairing below,
// and a switch that had no box and no entry would still be caught by it.
ck( 'the declared list is a list, whether or not anything is in it', is_array( $listed[1] ), true );
ck( 'every switch is either rendered by the form or declared unrendered',
    array_values( array_diff( $switches, $rendered[1], $listed[1] ) ), array() );
ck( 'and none is both', array_values( array_intersect( $rendered[1], $listed[1] ) ), array() );

$keep = $GLOBALS['opts'];
$GLOBALS['opts'] = array( WPCPM_Settings::OPT_NAME => array( 'student_statuses' => array() ) );
WPCPM_Settings::maybe_upgrade();
ck( 'a saved but empty status list is given every status a version has added', $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['student_statuses'], array( 'Paused', 'Pending graduation', 'Designer Track' ) );
$GLOBALS['opts'] = $keep;

// The stage list goes through the same loop as the status lists.
$saved = WPCPM_Settings::save( array( 'institution_active_stages' => " Confirmed \n\nConfirmed\n<b>Student</b>\n" ) );
ck( 'institution_active_stages is split, trimmed, stripped and de-duplicated',
    array( $saved['institution_active_stages'] ), array( array( 'Confirmed', 'Student' ) ) );

$saved = WPCPM_Settings::save( array( 'institution_on_inactive' => 'delete' ) );
ck( 'institution_on_inactive never becomes anything but keep or revoke', array( $saved['institution_on_inactive'] ), array( 'revoke' ) );

/* ---- the two statuses reach a saved list --------------------------------- */

echo "\n=== The statuses a new version adds reach a saved list ===\n";

// Both syncs build their Airtable formula from the saved list, so a site that saved before
// a status existed fetches none of its students while every line of code looks right.
$three = array( 'In Sensei', 'In Sensei 50h', 'Developer Track' );
// The default, in the order `defaults()` lists it: the four tracks, then the two states.
$all   = array( 'In Sensei', 'In Sensei 50h', 'Developer Track', 'Designer Track', 'Paused', 'Pending graduation' );
// What a version-0 site's list of three grows into. The appends land at the end, version by
// version, so this is the default's members in the order the upgrade added them.
$five  = array( 'In Sensei', 'In Sensei 50h', 'Developer Track', 'Paused', 'Pending graduation', 'Designer Track' );

$GLOBALS['opts'] = array(
	WPCPM_Settings::OPT_NAME => array(
		'student_statuses' => $three,
		'base_id'          => 'appSAVED0000000001',
	),
);

WPCPM_Settings::maybe_upgrade();

ck( 'every missing status is appended to a saved list of three, oldest version first', $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['student_statuses'], $five );
ck( 'the rest of the option is untouched', $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['base_id'], 'appSAVED0000000001' );
ck( 'and the version is stamped', get_option( WPCPM_Settings::OPT_VERSION ), WPCPM_Settings::SETTINGS_VERSION );

$GLOBALS['opts'] = array(
	WPCPM_Settings::OPT_NAME => array( 'student_statuses' => array( 'In Sensei', 'Pending graduation' ) ),
);

WPCPM_Settings::maybe_upgrade();

ck( 'only the missing ones are appended, after what was there',
    $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['student_statuses'], array( 'In Sensei', 'Pending graduation', 'Paused', 'Designer Track' ) );

// Already has them: nothing is written to the option at all.
$GLOBALS['opts'] = array(
	WPCPM_Settings::OPT_NAME => array( 'student_statuses' => $five ),
);
$before = $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ];

WPCPM_Settings::maybe_upgrade();

ck( 'a list that already has them is left alone', $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ], $before );
ck( 'but the version is still stamped', get_option( WPCPM_Settings::OPT_VERSION ), WPCPM_Settings::SETTINGS_VERSION );

// Idempotent: a second run on an upgraded site changes nothing.
$GLOBALS['opts'] = array(
	WPCPM_Settings::OPT_NAME => array( 'student_statuses' => $three ),
);
WPCPM_Settings::maybe_upgrade();
$after_once = $GLOBALS['opts'];
WPCPM_Settings::maybe_upgrade();
ck( 'a second run changes nothing', $GLOBALS['opts'], $after_once );

// A site that has never saved has no option to migrate: the new default already holds both.
$GLOBALS['opts'] = array();

WPCPM_Settings::maybe_upgrade();

ck( 'with no saved option, the version is stamped', get_option( WPCPM_Settings::OPT_VERSION ), WPCPM_Settings::SETTINGS_VERSION );
ck( 'and no option is invented', array_key_exists( WPCPM_Settings::OPT_NAME, $GLOBALS['opts'] ), false );
ck( 'the default carries all six', WPCPM_Settings::get_value( 'student_statuses' ), $all );

// A saved option from before the list existed at all inherits the default rather than
// getting a two-item list written over it.
$GLOBALS['opts'] = array(
	WPCPM_Settings::OPT_NAME => array( 'base_id' => 'appSAVED0000000002' ),
);

WPCPM_Settings::maybe_upgrade();

ck( 'a saved option with no list is not given one', array_key_exists( 'student_statuses', $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] ), false );
ck( 'so it reads the default', WPCPM_Settings::get_value( 'student_statuses' ), $all );

// The point of the version key: a manager who removes a status on purpose must not find it
// back after the next request.
$GLOBALS['opts'] = array(
	WPCPM_Settings::OPT_NAME => array( 'student_statuses' => $three ),
);

WPCPM_Settings::maybe_upgrade();
WPCPM_Settings::save( array( 'student_statuses' => array( 'In Sensei', 'In Sensei 50h', 'Developer Track', 'Pending graduation' ) ) );
WPCPM_Settings::maybe_upgrade();

ck( 'a status a manager removed stays removed',
    WPCPM_Settings::get_value( 'student_statuses' ), array( 'In Sensei', 'In Sensei 50h', 'Developer Track', 'Pending graduation' ) );

/* ---- the Designer Track reaches a saved list, and only once -------------- */

// Version 3, added with the Designer Track. The rule this pins is the one the version key
// exists for: a status is appended by the version that introduced it and never again, so a
// manager who takes one out later keeps it out. `Developer Track` shipped before there was
// an upgrade path at all and is in no version's list, so it is the case that proves the
// difference: the same run that appends `Designer Track` must leave it removed.
$GLOBALS['opts'] = array(
	WPCPM_Settings::OPT_NAME => array( 'student_statuses' => array( 'In Sensei', 'In Sensei 50h', 'Developer Track', 'Paused', 'Pending graduation' ) ),
	WPCPM_Settings::OPT_VERSION => 2,
);

WPCPM_Settings::maybe_upgrade();

ck( 'a version-2 list gains the Designer Track and nothing else',
    $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['student_statuses'],
    array( 'In Sensei', 'In Sensei 50h', 'Developer Track', 'Paused', 'Pending graduation', 'Designer Track' ) );
ck( 'and the version moves to 4, the one version that also takes the AI key out', get_option( WPCPM_Settings::OPT_VERSION ), 4 );
ck( 'which is what the class calls current', WPCPM_Settings::SETTINGS_VERSION, 4 );

/* ---- version 4: the plugin stores no AI key and no provider --------------- */

// Need help? answers through the provider set up in Settings > Connectors (AI Mentor R1), so the stored
// provider and key are deleted from the option once, with the marker of the retired-model move they
// belonged to, and every other setting stays exactly as stored. A site already at 4 is not touched, and a
// save made at the old version cannot carry the two forward past the migration.
$stored_before = array(
	'student_statuses'  => array( 'In Sensei', 'Paused' ),
	'base_id'           => 'appSAVED0000000003',
	'handbook_model'    => 'my-own-model',
	'handbook_limit'    => 35,
	'handbook_provider' => 'gemini',
	'handbook_key'      => 'AQ.the-old-key',
	'on_inactive'       => 'keep',
);
$GLOBALS['opts'] = array(
	WPCPM_Settings::OPT_NAME        => $stored_before,
	WPCPM_Settings::OPT_VERSION     => 3,
	'wpcpm_handbook_model_fixed'    => 2,
);

WPCPM_Settings::maybe_upgrade();

$stored_after = $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ];
$expected     = $stored_before;
unset( $expected['handbook_provider'], $expected['handbook_key'] );

ck( 'version 3 to 4 deletes the stored provider and key, the retired-model marker, and nothing else',
    array( $stored_after, array_key_exists( 'wpcpm_handbook_model_fixed', $GLOBALS['opts'] ), get_option( WPCPM_Settings::OPT_VERSION ) ),
    array( $expected, false, 4 ) );

// Once: a site stamped 4 is not touched, whatever it holds.
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['handbook_key'] = 'AQ.put-back-by-hand';
$GLOBALS['opts']['wpcpm_handbook_model_fixed']               = 2;
$held                                                        = $GLOBALS['opts'];
WPCPM_Settings::maybe_upgrade();

ck( 'a site at version 4 is not touched', $GLOBALS['opts'], $held );

// A site that never saved has nothing to delete, and the marker goes all the same.
$GLOBALS['opts'] = array( WPCPM_Settings::OPT_VERSION => 3, 'wpcpm_handbook_model_fixed' => 2 );
WPCPM_Settings::maybe_upgrade();

ck( 'a site that never saved has no option invented, and loses the marker', array( array_key_exists( WPCPM_Settings::OPT_NAME, $GLOBALS['opts'] ), array_key_exists( 'wpcpm_handbook_model_fixed', $GLOBALS['opts'] ) ), array( false, false ) );

// A Save of the Mentor settings tab (it reads "Currently mentoring", so it stamps the version) at the old
// version writes the option back from what is stored: the two keys must not go with it.
$GLOBALS['opts'] = array(
	WPCPM_Settings::OPT_NAME    => array( 'handbook_provider' => 'gemini', 'handbook_key' => 'AQ.the-old-key', 'base_id' => 'appSAVED0000000004' ),
	WPCPM_Settings::OPT_VERSION => 3,
);
WPCPM_Settings::save( array( 'student_statuses' => array( 'In Sensei' ) ), 'people' );

ck( 'a save at the old version that stamps the new one writes neither key back, so the migration is not skipped past them',
    array( array_key_exists( 'handbook_provider', $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] ), array_key_exists( 'handbook_key', $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] ), $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['base_id'] ),
    array( false, false, 'appSAVED0000000004' ) );

// A manager who deliberately removed the Developer Track: version 2 is stamped, so the
// version-2 appends are done, and the version-3 append must not smuggle the old one back.
$GLOBALS['opts'] = array(
	WPCPM_Settings::OPT_NAME => array( 'student_statuses' => array( 'In Sensei', 'In Sensei 50h', 'Paused', 'Pending graduation' ) ),
	WPCPM_Settings::OPT_VERSION => 2,
);

WPCPM_Settings::maybe_upgrade();

ck( 'a status a manager removed before this version is not put back by it',
    $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['student_statuses'],
    array( 'In Sensei', 'In Sensei 50h', 'Paused', 'Pending graduation', 'Designer Track' ) );

// Already has it: no write at all, and a second run changes nothing.
$GLOBALS['opts'] = array(
	WPCPM_Settings::OPT_NAME    => array( 'student_statuses' => $all, 'base_id' => 'appSAVED0000000003' ),
	WPCPM_Settings::OPT_VERSION => 2,
);
$before = $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ];

WPCPM_Settings::maybe_upgrade();

ck( 'a list that already names the Designer Track is untouched', $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ], $before );

$after_once = $GLOBALS['opts'];
WPCPM_Settings::maybe_upgrade();
ck( 'and a second run at the current version changes nothing', $GLOBALS['opts'], $after_once );

// A manager who removes it *after* this version has been stamped keeps it removed, which is
// the same rule one version on.
WPCPM_Settings::save( array( 'student_statuses' => array( 'In Sensei', 'Designer Track' ) ) );
WPCPM_Settings::save( array( 'student_statuses' => array( 'In Sensei' ) ) );
WPCPM_Settings::maybe_upgrade();
ck( 'a Designer Track a manager removes after the upgrade stays removed',
    WPCPM_Settings::get_value( 'student_statuses' ), array( 'In Sensei' ) );

// And a fresh save on a site that never ran the upgrade stamps the version itself, so the
// upgrade cannot arrive later and put back what that save left out.
$GLOBALS['opts'] = array();

WPCPM_Settings::save( array( 'student_statuses' => array( 'In Sensei' ) ) );
ck( 'save() stamps the version', get_option( WPCPM_Settings::OPT_VERSION ), WPCPM_Settings::SETTINGS_VERSION );

WPCPM_Settings::maybe_upgrade();
ck( 'so an upgrade after a save appends nothing', WPCPM_Settings::get_value( 'student_statuses' ), array( 'In Sensei' ) );

// The address of the agreement wording is rendered as a link on a manager's screen, so it is
// held to https and to Google's own hosts rather than taken as typed.
foreach ( array(
	'http://docs.google.com/document/d/x'   => '',
	'https://evil.example/document/d/x'     => '',
	'javascript:alert(1)'                   => '',
	'not a url at all'                      => '',
	'https://drive.google.com/drive/f/abc'  => 'https://drive.google.com/drive/f/abc',
) as $typed => $want ) {
	$saved = WPCPM_Settings::save( array( 'agreement_doc_url' => $typed ) );
	ck( sprintf( 'agreement_doc_url refuses or keeps %s', $typed ), $saved['agreement_doc_url'], $want );
}

/* ---- the Institutions module has a tab of its own ------------------------- */

// It used to be one row at the foot of the Students card, under a heading that said Students
// module, which is where a program manager would never look for it. The other four had no
// control at all and could only be changed in code. They are the Institutions tab's now, and the
// tabs section at the end holds every tab to exactly its own settings.
$card = method_source( $screen_source, 'render_institution_settings' );

ck( 'the Institutions tab exists and is named for its audience', method_exists( 'WPCPM_Settings_Screen', 'settings_tabs' ) ? ( WPCPM_Settings_Screen::settings_tabs()['institutions'] ?? null ) : null, 'Institutions' );

foreach ( array( 'applications_enabled', 'institution_home', 'institution_provision', 'institution_on_inactive', 'agreement_review_days', 'agreement_notify', 'agreement_doc_url' ) as $name ) {
	// Drawn by hand, or through a row helper named with the setting, as the reviewer lists are.
	ck( sprintf( '%s has a control on it', $name ), false !== strpos( $card, 'name="' . $name . '"' ) || 1 === preg_match( "/WPCPM_Settings_Rows::[a-z]+_row\(\s*'" . preg_quote( $name, '/' ) . "'/", $card ), true );
}

$people_forms = forms_of( draw_settings( 'people' ) );

ck( 'and the application form is not filed under Students and mentors', in_array( 'applications_enabled', isset( $people_forms[0] ) ? $people_forms[0]['fields'] : array( 'applications_enabled' ), true ), false );

// A rendered checkbox is read unconditionally on save, so the two that moved must be off the
// unrendered list or the first save of this screen would switch them both off.
// The list is empty today, so the pattern has to allow `array()` with nothing between the
// parentheses: written to expect a value, it matched nothing and the two reads below were of
// an array key that was not there.
$found = preg_match( '/const UNRENDERED_SWITCHES = array\((.*?)\);/s', $screen_source, $unrendered );

ck( 'the unrendered list is where the check looks for it', $found, 1 );

ck( 'the two switches that gained a control are off the unrendered list', array(
	false !== strpos( $unrendered[1], "'institution_home'" ),
	false !== strpos( $unrendered[1], "'institution_provision'" ),
), array( false, false ) );


echo "\n=== Three fields that must never be blank ===\n";

// formula_in() turns an empty list into no filter at all, so a blank status setting does not
// fetch nobody, it fetches every row of the table: an account and a role for every SPAM and
// rejected row, or, for the current-student list alone, the revocation of every current student.
// The default goes back in and the screen is told.
$GLOBALS['flash'] = array();
$blank = WPCPM_Settings::save( array( 'mentor_status' => '', 'student_statuses' => '', 'institution_active_stages' => '' ) );
$saved = WPCPM_Settings::get();
ck( 'a blank mentor status is put back to the default', $saved['mentor_status'], WPCPM_Settings::defaults()['mentor_status'] );
ck( 'so is a blank current-student list', $saved['student_statuses'], WPCPM_Settings::defaults()['student_statuses'] );
ck( 'and the blank institution stages', $saved['institution_active_stages'], WPCPM_Settings::defaults()['institution_active_stages'] );
// Asserted by reading the source: save() queues the restored fields, and the notice reads the same
// channel with the labels. (The user-meta stand-ins keep what they are given since BUILDER-3,
// whose section below reads a refusal back from the raw meta.)
$settings_src = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-settings.php' );
ck( 'save() tells the screen which fields it restored', false !== strpos( $settings_src, "WPCPM_Flash::set( 'settings-defaults', \$restored );" ), true );
ck( 'and the notice reads that channel', false !== strpos( $settings_src, "WPCPM_Flash::take( 'settings-defaults' )" ), true );
// And the stage an approved application's institution starts at, which a manager can reach on the
// Advanced tab: blank, the approval would fall back to the same default without a word, so the
// default goes back in and the notice names it as it names the other three.
ck( 'the labels the notice prints are the four fields\' own', WPCPM_Settings::never_blank(), array( 'mentor_status' => 'Mentor status to sync', 'student_statuses' => 'Currently mentoring', 'institution_active_stages' => 'Institution pipeline stages', 'institution_new_stage' => 'Institution starting stage' ) );
$filled = WPCPM_Settings::save( array( 'mentor_status' => 'Active' ) );
ck( 'a filled field is saved as given', WPCPM_Settings::get()['mentor_status'], 'Active' );

echo "\n=== Semester report settings ===\n";

$defaults = WPCPM_Settings::defaults();
ck( 'the three report settings and their defaults', array( $defaults['report_autodraft'], $defaults['report_autodraft_grace_days'], $defaults['report_notify'] ), array( true, 45, '' ) );

$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = WPCPM_Settings::defaults();
$saved = WPCPM_Settings::save( array( 'report_autodraft_grace_days' => '2', 'report_notify' => "one@example.org, junk\nadministrator@example.test" ) );
ck( 'the grace has a floor of a week', $saved['report_autodraft_grace_days'], 7 );
ck( 'the addresses are held to the agreement ones\' rule: an entry that is no address refuses the list', array( $saved['report_notify'], WPCPM_Settings::last_refused() ), array( '', array( 'report_notify' => '"junk" is not an email address, so the list was not saved. Correct it or remove it, then save again.' ) ) );
$saved = WPCPM_Settings::save( array( 'report_notify' => "one@example.org\nadministrator@example.test" ) );
ck( 'and a list of addresses is saved as the comma list', $saved['report_notify'], 'one@example.org,administrator@example.test' );
ck( 'a save that does not carry the switch leaves it on', $saved['report_autodraft'], true );
$saved = WPCPM_Settings::save( array( 'report_autodraft' => '', 'report_autodraft_grace_days' => '900' ) );
ck( 'the switch carried empty is off', $saved['report_autodraft'], false );
ck( 'and the grace has a ceiling of a year', $saved['report_autodraft_grace_days'], 365 );

echo "\n=== Sponsors module settings ===\n";

// The fifth audience's settings (design spec of 4 September 2026, section 5).
ck( 'sponsors are routed home at login by default, like everybody', WPCPM_Settings::defaults()['sponsor_home'], true );
ck( 'a sponsor that stops being Approved keeps its accounts unless told otherwise', WPCPM_Settings::defaults()['sponsor_on_inactive'], 'keep' );
ck( 'interest mail falls back to every manager', WPCPM_Settings::defaults()['sponsor_notify'], '' );
ck( 'a logo may be a megabyte', WPCPM_Settings::defaults()['logo_max_kb'], 1024 );

$saved = WPCPM_Settings::save( array( 'sponsor_on_inactive' => 'anything', 'logo_max_kb' => '999999', 'sponsor_notify' => ' administrator@example.test ' ) );
ck( 'an unknown on-inactive answer reads as keep', $saved['sponsor_on_inactive'], 'keep' );
ck( 'and revoke is the one other answer', WPCPM_Settings::save( array( 'sponsor_on_inactive' => 'revoke' ) )['sponsor_on_inactive'], 'revoke' );
ck( 'the logo ceiling is clamped', $saved['logo_max_kb'], 8192 );
ck( 'the notify list is trimmed', $saved['sponsor_notify'], 'administrator@example.test' );
ck( 'and cleaned like its siblings: split, lowered, the non-addresses dropped, duplicates gone',
	WPCPM_Settings::save( array( 'sponsor_notify' => 'Administrator@example.test, not-an-address administrator@example.test' ) )['sponsor_notify'],
	'administrator@example.test' );

// 1.111.0: the sponsor record lives on the site and no sync reads a sponsor table any more, so the
// settings screen neither asks for the program team's table nor promises what a sync will do. The
// status set on a sponsor is the record, and the leaving rule says what changing it does.
// Read from the class that draws the Settings screen, whose Sponsors tab holds these rows.
ck( 'the settings screen asks for no Team Members table and names no sponsors sync',
	array( strpos( $screen_source, 'Team Members' ), strpos( $screen_source, 'sponsors sync' ), strpos( $screen_source, 'on the next sync' ), strpos( $screen_source, 'the sync copies' ), strpos( $screen_source, 'Airtable\\\'s Status' ), strpos( $screen_source, 'created in Airtable until' ) ),
	array( false, false, false, false, false, false ) );
ck( 'and the Sponsors tab says what a status change and an approval do, and what the logo ceiling applies to',
	array(
		false !== strpos( $screen_source, "__( 'What happens to a sponsor\\'s accounts when its status is no longer Approved.', 'wpcredits-program-manager' )" ),
		false !== strpos( $screen_source, "__( 'The status is the record: choose the other answer to have a change of status remove the accounts of a sponsor that is no longer Approved.', 'wpcredits-program-manager' )" ),
		false !== strpos( $screen_source, 'nothing becomes a sponsor until somebody approves it' ),
		false !== strpos( $screen_source, "esc_html__( 'Applies to the logos sponsors upload and the ones sent with an application: PNG, JPEG and WebP only, never SVG.', 'wpcredits-program-manager' )" ),
	),
	array( true, true, true, true ) );

$defaults = WPCPM_Settings::defaults();
ck( 'the tiers switch is off and the grace date is 2026-12-31 by default', array( $defaults['sponsor_tiers_live'], $defaults['sponsor_tier_grace_until'] ), array( false, '2026-12-31' ) );

$saved = WPCPM_Settings::save( array( 'sponsor_tier_grace_until' => '2026-13-40' ) );
$saved = WPCPM_Settings::save( array( 'sponsor_tier_grace_until' => '' ) );
ck( 'a malformed grace date keeps the stored one, and an empty one too', $saved['sponsor_tier_grace_until'], '2026-12-31' );

$saved = WPCPM_Settings::save( array( 'sponsor_tier_grace_until' => '2027-03-31' ) );
ck( 'a real grace date is taken', $saved['sponsor_tier_grace_until'], '2027-03-31' );

echo "\n=== Mentor applications settings (1.122.31) ===\n";

$defaults = WPCPM_Settings::defaults();
ck( 'the mentor form is off until an Administrator switches it on, a new application is told to every Administrator, no course link is set, and a selected application lapses after 90 days',
	array( $defaults['mentor_applications_enabled'], $defaults['mentor_notify'], $defaults['mentor_course_link'], $defaults['mentor_lapse_days'] ),
	array( false, '', '', 90 ) );

$saved = WPCPM_Settings::save( array( 'mentor_notify' => 'Ida@Example.test, ida@example.test', 'mentor_course_link' => ' https://learn.example.test/course/mentors/?group=EXAMPLE ', 'mentor_lapse_days' => '1000' ) );
ck( 'the notice list is cleaned as its siblings are: split, lowered, duplicates gone', $saved['mentor_notify'], 'ida@example.test' );
ck( 'and held to their rule: an entry that is no address refuses it', array( WPCPM_Settings::save( array( 'mentor_notify' => 'ida@example.test, not-an-address' ) )['mentor_notify'], array_keys( WPCPM_Settings::last_refused() ) ), array( 'ida@example.test', array( 'mentor_notify' ) ) );
ck( 'the course link is kept as an https link, trimmed', $saved['mentor_course_link'], 'https://learn.example.test/course/mentors/?group=EXAMPLE' );
ck( 'the days are clamped: 365 at most, 14 at least', array( $saved['mentor_lapse_days'], WPCPM_Settings::save( array( 'mentor_lapse_days' => '3' ) )['mentor_lapse_days'] ), array( 365, 14 ) );

// Refused by every version of WordPress: another scheme than https. Text with no scheme at all is not
// among them, because core's answer to it changed in 6.9: it is given https:// when https is the only
// protocol allowed, so "not a link at all" is kept as https://not%20a%20link%20at%20all, where earlier
// versions gave it http:// and refused it. What the site does on 6.9 and later is pinned after the loop.
foreach ( array( 'http://learn.example.test/course/mentors/', 'javascript:alert(1)', 'http://example.test/course' ) as $typed ) {
	ck( sprintf( 'and a course link that is not https is refused, the link saved before kept, with the sentence that says why: %s', $typed ),
		array( WPCPM_Settings::save( array( 'mentor_course_link' => $typed ) )['mentor_course_link'], WPCPM_Settings::last_refused() ),
		array( 'https://learn.example.test/course/mentors/?group=EXAMPLE', array( 'mentor_course_link' => 'Give a link that starts with https://. The link saved before was kept.' ) ) );
}

ck( 'a course link emptied on purpose is saved as none, refusing nothing', array( WPCPM_Settings::save( array( 'mentor_course_link' => '  ' ) )['mentor_course_link'], WPCPM_Settings::last_refused() ), array( '', array() ) );
WPCPM_Settings::save( array( 'mentor_course_link' => 'https://learn.example.test/course/mentors/?group=EXAMPLE' ) );

ck( 'and a course link typed with no scheme is given https and kept, as WordPress 6.9 and later gives it',
	WPCPM_Settings::save( array( 'mentor_course_link' => 'learn.example.test/course' ) )['mentor_course_link'], 'https://learn.example.test/course' );

echo "\n=== Student registrations settings (1.123.54) ===\n";

// On means accepting writes into the shared base from anybody on the internet, so the switch is off
// until a person turns it on, and the form offers the institutions that are Confirmed alone.
$registration_before_umeta = $GLOBALS['umeta'];
$registration_before_opts  = $GLOBALS['opts'];
store_settings( WPCPM_Settings::defaults() );
$defaults = WPCPM_Settings::defaults();
ck( 'student registrations are off until a person switches them on, and the form offers the Confirmed institutions alone',
	array( $defaults['student_registrations_enabled'], $defaults['student_registration_stages'] ),
	array( false, array( 'Confirmed' ) ) );

$registration_scopes = array();

foreach ( array_keys( WPCPM_Settings::scopes() ) as $scope_name ) {
	foreach ( array( 'student_registrations_enabled', 'student_registration_stages' ) as $registration_key ) {
		if ( in_array( $registration_key, WPCPM_Settings::scope_keys( $scope_name ), true ) ) {
			$registration_scopes[ $registration_key ][] = $scope_name;
		}
	}
}

ck( 'both are in the Students and mentors tab\'s scope and in no other', $registration_scopes,
	array( 'student_registrations_enabled' => array( 'people' ), 'student_registration_stages' => array( 'people' ) ) );
ck( 'and they follow the mentor lapse days there, the two settings of the interest from students after them since 1.123.64, students per mentor last since 1.123.68',
	array_slice( WPCPM_Settings::scope_keys( 'people' ), -9 ), array( 'mentor_lapse_days', 'student_registrations_enabled', 'student_registration_stages', 'student_interest_open', 'student_interest_notify', 'student_flags_mode', 'student_quiet_days', 'student_checklist_enabled', 'students_per_mentor' ) );

$ratio_of = static function ( $ratio ) {
	return WPCPM_Settings::save( array( 'students_per_mentor' => $ratio ), 'people' )['students_per_mentor'];
};
ck( 'students per mentor is 3 until a person says otherwise, and in the Students and mentors tab alone', array( $defaults['students_per_mentor'], array_keys( array_filter( array( 'people' => in_array( 'students_per_mentor', WPCPM_Settings::scope_keys( 'people' ), true ), 'institutions' => in_array( 'students_per_mentor', WPCPM_Settings::scope_keys( 'institutions' ), true ), 'advanced' => in_array( 'students_per_mentor', WPCPM_Settings::scope_keys( 'advanced' ), true ) ) ) ) ), array( 3, array( 'people' ) ) );
ck( 'and it is held to 1 to 20', array( $ratio_of( 0 ), $ratio_of( 99 ), $ratio_of( '5' ), $ratio_of( 1 ), $ratio_of( 20 ) ), array( 1, 20, 5, 1, 20 ) );
store_settings( $defaults );

// Quiet students: the switch is off and the quiet is two weeks until a person says otherwise, both live
// on the Students and mentors tab, and the save holds the mode to its three words and the days to 7..60.
ck( 'the first-week checklist is off until a person turns it on, and its box is in the Students and mentors tab alone', array( $defaults['student_checklist_enabled'], array_keys( array_filter( array( 'people' => in_array( 'student_checklist_enabled', WPCPM_Settings::scope_keys( 'people' ), true ), 'institutions' => in_array( 'student_checklist_enabled', WPCPM_Settings::scope_keys( 'institutions' ), true ), 'sponsors' => in_array( 'student_checklist_enabled', WPCPM_Settings::scope_keys( 'sponsors' ), true ) ) ) ) ), array( false, array( 'people' ) ) );
ck( 'quiet students are off, at 14 days, until a person says otherwise', array( $defaults['student_flags_mode'], $defaults['student_quiet_days'] ), array( 'off', 14 ) );

$flag_scopes = array();

foreach ( array_keys( WPCPM_Settings::scopes() ) as $scope_name ) {
	foreach ( array( 'student_flags_mode', 'student_quiet_days' ) as $flag_key ) {
		if ( in_array( $flag_key, WPCPM_Settings::scope_keys( $scope_name ), true ) ) {
			$flag_scopes[ $flag_key ][] = $scope_name;
		}
	}
}

ck( 'settings_clean: both are in the Students and mentors tab\'s scope and in no other', $flag_scopes, array( 'student_flags_mode' => array( 'people' ), 'student_quiet_days' => array( 'people' ) ) );

$mode_of = static function ( $mode ) {
	return WPCPM_Settings::save( array( 'student_flags_mode' => $mode ), 'people' )['student_flags_mode'];
};
$days_of = static function ( $days ) {
	return WPCPM_Settings::save( array( 'student_quiet_days' => $days ), 'people' )['student_quiet_days'];
};

ck( 'settings_clean: the mode keeps off, preview and on, and turns anything else into off', array( $mode_of( 'off' ), $mode_of( 'preview' ), $mode_of( 'on' ), $mode_of( 'loud' ), $mode_of( 'ON ' ) ), array( 'off', 'preview', 'on', 'off', 'on' ) );
ck( 'and the days are held to 7 to 60', array( $days_of( 3 ), $days_of( 99 ), $days_of( '20' ), $days_of( 7 ), $days_of( 60 ) ), array( 7, 60, 20, 7, 60 ) );

store_settings( array_merge( $defaults, array( 'student_flags_mode' => 'preview' ) ) );
ck( 'a save of another tab leaves the mode as stored', WPCPM_Settings::save( array(), 'sponsors' )['student_flags_mode'], 'preview' );
store_settings( $defaults );

$ticked   = WPCPM_Settings::save( array( 'student_registrations_enabled' => '1' ), 'people' )['student_registrations_enabled'];
$unticked = WPCPM_Settings::save( array(), 'people' )['student_registrations_enabled'];
ck( 'a save of the tab with the box ticked stores true, and without it false', array( $ticked, $unticked ), array( true, false ) );

store_settings( array_merge( $defaults, array( 'student_registrations_enabled' => true ) ) );
ck( 'while a patch that does not name it, or a save of another tab, leaves it on',
	array( WPCPM_Settings::patch( array( 'mentor_lapse_days' => '40' ) )['student_registrations_enabled'], WPCPM_Settings::save( array(), 'sponsors' )['student_registrations_enabled'] ),
	array( true, true ) );
ck( 'and a patch can switch it off and on again',
	array( WPCPM_Settings::patch( array( 'student_registrations_enabled' => false ) )['student_registrations_enabled'], WPCPM_Settings::patch( array( 'student_registrations_enabled' => '1' ) )['student_registrations_enabled'] ),
	array( false, true ) );

store_settings( $defaults );
ck( 'the institutions offered are the boxes ticked, the empty value that makes unticking every box a post dropped',
	WPCPM_Settings::save( array( 'student_registration_stages' => array( '', 'Confirmed', 'Student' ) ), 'people' )['student_registration_stages'],
	array( 'Confirmed', 'Student' ) );
ck( 'and none ticked, the empty value alone, saves an empty list',
	WPCPM_Settings::save( array( 'student_registration_stages' => array( '' ) ), 'people' )['student_registration_stages'],
	array() );
ck( 'an empty list is not put back (Ruling 21): the default is not restored and no notice is queued',
	array( WPCPM_Settings::get()['student_registration_stages'], $GLOBALS['umeta'][1][ WPCPM_Flash::META ]['settings-defaults'] ?? null, array_key_exists( 'student_registration_stages', WPCPM_Settings::never_blank() ) ),
	array( array(), null, false ) );
ck( 'and a save of another tab leaves the list as it was',
	WPCPM_Settings::save( array(), 'sponsors' )['student_registration_stages'], array() );

$GLOBALS['umeta'] = $registration_before_umeta;
$GLOBALS['opts']  = $registration_before_opts;

echo "\n=== Make mentors from applications (1.122.33) ===\n";

// Owner item 1: nothing activates on the live site until a person switches this on at the launch.
// The checks below store their own copy; the one the suite had is put back after them.
$opts_before_activation  = $GLOBALS['opts'];
$umeta_before_activation = $GLOBALS['umeta'];
store_settings( WPCPM_Settings::defaults() );
$activation_default  = WPCPM_Settings::defaults()['mentor_activation_enabled'];
$activation_ticked   = WPCPM_Settings::save( array( 'mentor_activation_enabled' => '1' ), 'people' )['mentor_activation_enabled'];
$activation_unticked = WPCPM_Settings::save( array(), 'people' )['mentor_activation_enabled'];
ck( 'Make mentors from applications is off by default, saved by the Students and mentors tab, and kept off when it is unticked',
	array( $activation_default, in_array( 'mentor_activation_enabled', WPCPM_Settings::scope_keys( 'people' ), true ), $activation_ticked, $activation_unticked ),
	array( false, true, true, false ) );
store_settings( array_merge( WPCPM_Settings::defaults(), array( 'mentor_activation_enabled' => true ) ) );
ck( 'and a save of another tab, a save that names no tab without it, or a patch of another setting leaves it on',
	array( WPCPM_Settings::save( array(), 'sponsors' )['mentor_activation_enabled'], WPCPM_Settings::save( array( 'mentor_lapse_days' => '30' ) )['mentor_activation_enabled'], WPCPM_Settings::patch( array( 'mentor_lapse_days' => '40' ) )['mentor_activation_enabled'] ),
	array( true, true, true ) );
$GLOBALS['opts']  = $opts_before_activation;
$GLOBALS['umeta'] = $umeta_before_activation;

// The mentor-assigned email's switch: on until a person turns it off, saved by the Students and mentors
// tab, which reads an unticked box as off, and left as it was by a save of any other tab.
$opts_before_assigned  = $GLOBALS['opts'];
$umeta_before_assigned = $GLOBALS['umeta'];
store_settings( WPCPM_Settings::defaults() );
$assigned_default  = WPCPM_Settings::defaults()['mentor_assigned_email'] ?? 'missing';
$assigned_ticked   = WPCPM_Settings::save( array( 'mentor_assigned_email' => '1' ), 'people' )['mentor_assigned_email'] ?? 'missing';
$assigned_unticked = WPCPM_Settings::save( array(), 'people' )['mentor_assigned_email'] ?? 'missing';
ck( 'Email a mentor when a student is assigned to them is on by default, in the Students and mentors tab alone, saved on when ticked and off when the tab is saved without it',
	array( $assigned_default, array_keys( array_filter( array_map( static function ( $scope ) { return in_array( 'mentor_assigned_email', WPCPM_Settings::scope_keys( $scope ), true ); }, array_combine( array_keys( WPCPM_Settings::scopes() ), array_keys( WPCPM_Settings::scopes() ) ) ) ) ), $assigned_ticked, $assigned_unticked ),
	array( true, array( 'people' ), true, false ) );
store_settings( array_merge( WPCPM_Settings::defaults(), array( 'mentor_assigned_email' => false ) ) );
ck( 'and a save of another tab, a save that names no tab, or a patch of another setting leaves it as it was',
	array( WPCPM_Settings::save( array(), 'sponsors' )['mentor_assigned_email'] ?? 'missing', WPCPM_Settings::save( array( 'mentor_lapse_days' => '30' ) )['mentor_assigned_email'] ?? 'missing', WPCPM_Settings::patch( array( 'mentor_lapse_days' => '40' ) )['mentor_assigned_email'] ?? 'missing' ),
	array( false, false, false ) );
$GLOBALS['opts']  = $opts_before_assigned;
$GLOBALS['umeta'] = $umeta_before_assigned;

echo "\n=== Stop checking mentors in Airtable (1.122.33) ===\n";

// The Mentor Status Checker reads the site's applications first and Airtable's mentors after them until a person
// ticks this. It is a stop, so a save of the checker's screen from a page that does not draw it, which posts no
// box, leaves Airtable's mentors checked. Like the box above, the checks store their own copy.
$opts_before_stop  = $GLOBALS['opts'];
$umeta_before_stop = $GLOBALS['umeta'];
store_settings( WPCPM_Settings::defaults() );
$stop_default  = WPCPM_Settings::defaults()['checker_skip_airtable'];
$stop_ticked   = WPCPM_Settings::save( array( 'checker_skip_airtable' => '1' ), 'tool:mentor-status-checker' )['checker_skip_airtable'];
$stop_unticked = WPCPM_Settings::save( array( 'checker_batch_size' => '5' ), 'tool:mentor-status-checker' )['checker_skip_airtable'];
ck( 'Stop checking mentors in Airtable is unticked by default, saved by the checker\'s own form and in its settings keys, and a save of that form without it keeps Airtable\'s mentors checked',
	array( $stop_default, in_array( 'checker_skip_airtable', WPCPM_Settings::scope_keys( 'tool:mentor-status-checker' ), true ), in_array( 'checker_skip_airtable', ( new WPCPM_Mentor_Checker() )->settings_keys(), true ), $stop_ticked, $stop_unticked ),
	array( false, true, true, true, false ) );
ck( 'and the checker\'s own settings keys are the keys of its scope, no more and no fewer',
	( function () { $own = ( new WPCPM_Mentor_Checker() )->settings_keys(); sort( $own ); $scope = WPCPM_Settings::scope_keys( 'tool:mentor-status-checker' ); sort( $scope ); return $own === $scope; } )(), true );
store_settings( array_merge( WPCPM_Settings::defaults(), array( 'checker_skip_airtable' => true ) ) );
ck( 'while a save of another tab, or a patch of another setting, leaves it ticked',
	array( WPCPM_Settings::save( array(), 'sponsors' )['checker_skip_airtable'], WPCPM_Settings::save( array( 'mentor_lapse_days' => '30' ), 'people' )['checker_skip_airtable'], WPCPM_Settings::patch( array( 'checker_batch_size' => '4' ) )['checker_skip_airtable'] ),
	array( true, true, true ) );
ck( 'and a patch can tick it and take the tick away', array( WPCPM_Settings::patch( array( 'checker_skip_airtable' => false ) )['checker_skip_airtable'], WPCPM_Settings::patch( array( 'checker_skip_airtable' => '1' ) )['checker_skip_airtable'] ), array( false, true ) );
store_settings( array_merge( WPCPM_Settings::defaults(), array( 'checker_skip_airtable' => true ) ) );
ck( 'and the checker\'s configuration carries it for the runner', array( WPCPM_Mentor_Checker::config()['skip_airtable'], ( function () { store_settings( WPCPM_Settings::defaults() ); return WPCPM_Mentor_Checker::config()['skip_airtable']; } )() ), array( true, false ) );
$GLOBALS['opts']  = $opts_before_stop;
$GLOBALS['umeta'] = $umeta_before_stop;

echo "\n=== S2: the tools switches and the low-stock default ===\n";
$defaults = WPCPM_Settings::defaults();
ck( 'students see the Tools section by default, mentors do not', array( $defaults['tools_students'], $defaults['tools_mentors'] ), array( true, false ) );
ck( 'the low-stock threshold defaults to ten codes', $defaults['offer_low_stock'], 10 );

$saved = WPCPM_Settings::save( array( 'offer_low_stock' => '0' ) );
ck( 'a low-stock threshold of zero is floored at one', $saved['offer_low_stock'], 1 );
$saved = WPCPM_Settings::save( array( 'offer_low_stock' => '5000' ) );
ck( 'and five thousand is capped at a thousand', $saved['offer_low_stock'], 1000 );
$saved = WPCPM_Settings::save( array( 'offer_low_stock' => '19' ) );
ck( 'while an ordinary value is kept as given', $saved['offer_low_stock'], 19 );

// tools_students and tools_mentors join the same guarded flags list sponsor_home is in
// (see save()): absent from an input means "leave it as it was", not "off". A checkbox
// already off - set here explicitly, since a fresh run starts every flag at its default
// of on - stays off when a later save does not mention it, exactly like sponsor_home.
WPCPM_Settings::save( array( 'tools_students' => '' ) );
$saved = WPCPM_Settings::save( array( 'tools_mentors' => '1' ) );
ck( 'tools_students stays off when a save omits it, like sponsor_home', $saved['tools_students'], false );
ck( 'tools_mentors carried as 1 reads as on', $saved['tools_mentors'], true );

echo "\n=== A published track's status joins the list, and nothing leaves it (1.101.0) ===\n";

$GLOBALS['opts'] = array( WPCPM_Settings::OPT_NAME => array( 'student_statuses' => array( 'In Sensei', 'Paused' ) ) );
ck( 'a status the list lacks is appended', array( WPCPM_Settings::add_student_status( 'Marketing Track' ), $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['student_statuses'] ), array( true, array( 'In Sensei', 'Paused', 'Marketing Track' ) ) );
ck( 'a status it holds is not added twice, and nothing is taken away', array( WPCPM_Settings::add_student_status( 'Marketing Track' ), $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['student_statuses'] ), array( false, array( 'In Sensei', 'Paused', 'Marketing Track' ) ) );
ck( 'trimmed like every status, and nothing for an empty one', array( WPCPM_Settings::add_student_status( ' Writing Track ' ), WPCPM_Settings::add_student_status( '  ' ), end( $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['student_statuses'] ) ), array( true, false, 'Writing Track' ) );
$GLOBALS['opts'] = array( WPCPM_Settings::OPT_NAME => array( 'api_token' => 'kept' ) );
WPCPM_Settings::add_student_status( 'Marketing Track' );
ck( 'a saved option with no list starts from the default one, and keeps its other settings', array( $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['student_statuses'], $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['api_token'] ), array( array_merge( WPCPM_Settings::defaults()['student_statuses'], array( 'Marketing Track' ) ), 'kept' ) );

echo "\n=== The Student Duplicate Finder's switch (1.102.0) ===\n";

// Off until a manager turns it on, the way the import's switch shipped: a delete removes rows from
// the shared base, so the finder ships scanning and listing and deleting nothing (spec decision
// 3.10). The generic checks above already hold that the box is rendered and that it can be flipped.
ck( 'deleting duplicates is off until a manager turns it on', isset( WPCPM_Settings::defaults()['duplicate_delete_enabled'] ) ? WPCPM_Settings::defaults()['duplicate_delete_enabled'] : null, false );
ck( 'and the switch is a checkbox of its own, in the Settings section of the finder\'s own screen', false !== strpos( (string) file_get_contents( WPCPM_PLUGIN_DIR . $tool_files['duplicate-finder'] ), 'name="duplicate_delete_enabled"' ), true );

echo "\n=== Saving the settings compiles the tracks again ===\n";

// "Currently mentoring" and the past statuses are rules every published track was compiled
// against, so a save that changed them left the live site running the last compile's answer until
// something unrelated published (the design's decision 14).
class WPCPM_Track_Store {
	public static $compiled = 0;

	public static function compile() {
		++self::$compiled;

		return array();
	}
}

$compiled_before = WPCPM_Track_Store::$compiled;
WPCPM_Settings::save( array( 'student_statuses' => array( 'In Sensei' ) ) );

// The recompile hangs on the settings screen's own handler, not on `save()`: `save()`'s callers once
// included the handbook's model migration on `init` priority 5, before the track post type is
// registered at 10 (the T2b whole-branch review). The migration writes through `patch()` now, which
// asks the compile question for itself, only when it changed a status list. Asserted by reading the
// sources, because what is being pinned is which method carries the call.
ck( 'saving through the sanitiser alone compiles nothing', WPCPM_Track_Store::$compiled - $compiled_before, 0 );

$settings_source = (string) file_get_contents( __DIR__ . '/../includes/class-wpcpm-settings.php' );

ck( 'and the sanitizer carries no compile at all: neither save() nor the writer it shares holds one, and the class\'s only one is patch()\'s',
    array(
        substr_count( method_source( $settings_source, 'save' ) . method_source( $settings_source, 'write' ), 'WPCPM_Track_Store::compile()' ),
        substr_count( method_source( $settings_source, 'patch' ), 'WPCPM_Track_Store::compile()' ),
        substr_count( $settings_source, 'WPCPM_Track_Store::compile()' ),
    ),
    array( 0, 1, 1 ) );

ck( 'the settings screen handler compiles after it saves the scope its form named, which is what decision 14 asks for',
    array(
        false !== strpos( $screen_source, '$saved = WPCPM_Settings::save( $input, $scope );' ),
        false !== strpos( $screen_source, 'WPCPM_Track_Store::compile();' ),
        strpos( $screen_source, '$saved = WPCPM_Settings::save( $input, $scope );' ) < strpos( $screen_source, 'WPCPM_Track_Store::compile();' ),
    ),
    array( true, true, true ) );

echo "\n=== A Settings page drawn before a publish keeps the published track's status (BUILDER-3) ===\n";

// The deep check of 1.109.1, BUILDER-3: the form posted "Currently mentoring" whole from its
// textarea, so a Settings tab drawn before a track was published and saved after it wrote the old
// list back, and the next students sync took the Student role from everybody on the track. The
// form now carries the list as it drew it, and a save that would take a live track's status out
// is refused, naming the track (the design's 7.5). Pressed through the real handler.

/** The compiled tracks, stood in for the one thing the save asks of them: which run from their definitions. */
class WPCPM_Tracks {
	public static $live = array();

	public static function live() {
		return self::$live;
	}
}

/**
 * Press Save on the Students and mentors tab the way a page drew it: the textarea as typed, the
 * list the page drew beside it, every switch as it was drawn, and any other field given.
 *
 * @param string[] $drawn The list the page drew.
 * @param string   $typed What the textarea holds when Save is pressed.
 * @param array    $extra Other fields, by name.
 * @param bool     $carry Whether the page carried the drawn list; a page drawn before 1.110.0 did not.
 * @return string How the handler ended.
 */
function press_settings( array $drawn, $typed, array $extra = array(), $carry = true ) {
	$settings = WPCPM_Settings::get();
	// The Students and mentors tab, which draws both status lists and posts its own name.
	$_POST = array_merge(
		array(
			WPCPM_Settings_Screen::SETTINGS_NONCE     => 'x',
			WPCPM_Settings_Screen::SETTINGS_TAB_FIELD => 'people',
			'student_statuses'                        => $typed,
		),
		$extra
	);

	if ( $carry ) {
		$_POST[ WPCPM_Settings::FIELD_DRAWN_STATUSES ] = $drawn;
	}

	foreach ( WPCPM_Settings::defaults() as $key => $default ) {
		if ( is_bool( $default ) && ! empty( $settings[ $key ] ) ) {
			$_POST[ $key ] = '1';
		}
	}

	$ended = 'no outcome';

	try {
		( new WPCPM_Settings_Screen() )->handle_settings_save();
	} catch ( Exception $e ) {
		$ended = $e->getMessage();
	}

	$_POST = array();

	return $ended;
}

$GLOBALS['opts']  = array(
	WPCPM_Settings::OPT_NAME    => WPCPM_Settings::defaults(),
	WPCPM_Settings::OPT_VERSION => WPCPM_Settings::SETTINGS_VERSION,
);
$GLOBALS['umeta'] = array();
$six              = WPCPM_Settings::get()['student_statuses'];

// Tab A draws the Settings screen; tab B publishes a track of somebody's own, which appends its
// status; tab A is saved for something else.
WPCPM_Settings::add_student_status( 'Mentor Track' );
WPCPM_Tracks::$live = array( 'Mentor Track' => array( 'key' => 'mentor', 'label' => 'Mentor Track', 'source' => 'definition', 'post' => 41 ) );
$seven              = array_merge( $six, array( 'Mentor Track' ) );

ck( 'a page drawn before a track was published, saved after it for something else, keeps the track\'s status and saves the rest',
    array( press_settings( $six, implode( "\n", $six ), array( 'mentor_status' => 'Active, changed' ) ), WPCPM_Settings::get()['student_statuses'], WPCPM_Settings::get()['mentor_status'] ),
    array( 'redirect', $seven, 'Active, changed' ) );

ck( 'and the same page with the list changed keeps the change, with the status gained since it was drawn put after it',
    array( press_settings( $six, "In Sensei\nIn Sensei 50h\nDeveloper Track\nDesigner Track\nPending graduation" ), WPCPM_Settings::get()['student_statuses'] ),
    array( 'redirect', array( 'In Sensei', 'In Sensei 50h', 'Developer Track', 'Designer Track', 'Pending graduation', 'Mentor Track' ) ) );

$compiled_then  = WPCPM_Track_Store::$compiled;
$drawn_now      = WPCPM_Settings::get()['student_statuses'];
$without_mentor = implode( "\n", array_diff( $drawn_now, array( 'Mentor Track' ) ) );
$kept_presses   = array();

// The ruling of BUILDER-3's fix round, 23 September 2026: such a save is not refused whole. Everything
// else it posts is saved as ever, Currently mentoring stays as stored, and the screen gets both
// notices: saved, and why the list was left as it was. Each press here changes the mentor status too,
// so each shows the rest was saved. Neither status list changes, so there is nothing to compile: the
// live tracks were compiled against the lists as they still are.
foreach ( array(
	'taken out on a page drawn now' => array( $drawn_now, $without_mentor, true ),
	'on a page from before 1.110.0' => array( array(), $without_mentor, false ),
	'blanked'                       => array( $drawn_now, '', true ),
) as $case => $page ) {
	$GLOBALS['umeta']      = array();
	$ended                 = press_settings( $page[0], $page[1], array( 'mentor_status' => 'Changed, ' . $case ), $page[2] );
	$queued                = $GLOBALS['umeta'][1][ WPCPM_Flash::META ] ?? array();
	$kept_presses[ $case ] = array( $ended, $queued['settings'] ?? null, $queued['settings-refused'] ?? null, $queued['settings-defaults'] ?? null, WPCPM_Settings::get()['mentor_status'], WPCPM_Settings::get()['student_statuses'] );
}

$kept_by = array( 'Mentor Track' => 'Mentor Track' );

ck( 'a save whose Currently mentoring change would take a live track\'s status out saves everything else, and leaves the list as stored, however the page came to lack the status, with both notices and the track named, and compiles nothing, since neither list changed',
    array( $kept_presses, WPCPM_Track_Store::$compiled - $compiled_then ),
    array(
        array(
            'taken out on a page drawn now' => array( 'redirect', 'saved', $kept_by, null, 'Changed, taken out on a page drawn now', $drawn_now ),
            'on a page from before 1.110.0' => array( 'redirect', 'saved', $kept_by, null, 'Changed, on a page from before 1.110.0', $drawn_now ),
            'blanked'                       => array( 'redirect', 'saved', $kept_by, null, 'Changed, blanked', $drawn_now ),
        ),
        0,
    ) );

// A live track whose status the list already lacks is not the save's doing: an unrelated change to
// the list saves, and the Track Builder's list flags the track, which is where the ruling puts that
// state. Only a save that would take a status out is refused.
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['student_statuses'] = array( 'In Sensei', 'Paused' );
WPCPM_Tracks::$live['Writing Track'] = array( 'key' => 'writing', 'label' => 'Writing Track', 'source' => 'definition', 'post' => 42 );

ck( 'a live status the stored list already lacks does not refuse an unrelated change to the list',
    array( press_settings( array( 'In Sensei', 'Paused' ), 'In Sensei' ), WPCPM_Settings::get()['student_statuses'] ),
    array( 'redirect', array( 'In Sensei' ) ) );

unset( WPCPM_Tracks::$live['Writing Track'] );
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['student_statuses'] = $drawn_now;

// Once the track is off the live site, taking its status out is the manager's decision (7.5).
WPCPM_Tracks::$live = array();

ck( 'and once the track is off the live site, its status may leave the list',
    array( press_settings( $drawn_now, $without_mentor ), in_array( 'Mentor Track', WPCPM_Settings::get()['student_statuses'], true ) ),
    array( 'redirect', false ) );

// A blanked textarea on a page drawn before the list gained a status (the fix round of BUILDER-3):
// the gained status was merged into the blank and written alone, past the never-blank rule and
// its notice, and with live tracks the refusal named every track but the one the blank would
// drop. A blank is a blank however stale the page: the defaults go back, and the notice says so.
$GLOBALS['opts']    = array(
	WPCPM_Settings::OPT_NAME    => WPCPM_Settings::defaults(),
	WPCPM_Settings::OPT_VERSION => WPCPM_Settings::SETTINGS_VERSION,
);
$GLOBALS['umeta']   = array();
WPCPM_Tracks::$live = array();
WPCPM_Settings::add_student_status( 'Mentor Track' );

ck( 'a blank on a page drawn before the list gained a status is saved as the default list, with the notice that says so',
    array( press_settings( $six, '' ), WPCPM_Settings::get()['student_statuses'], $GLOBALS['umeta'][1][ WPCPM_Flash::META ]['settings-defaults'] ?? null ),
    array( 'redirect', $six, array( 'student_statuses' ) ) );

$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['student_statuses'] = $seven;
$GLOBALS['umeta'] = array();
WPCPM_Tracks::$live = array(
	'In Sensei'       => array( 'key' => '150h', 'label' => 'WordPress Credits Program 150h', 'source' => 'definition', 'post' => 11 ),
	'In Sensei 50h'   => array( 'key' => '50h', 'label' => 'WordPress Credits Program 50h', 'source' => 'definition', 'post' => 12 ),
	'Developer Track' => array( 'key' => 'dev', 'label' => 'Developer Track', 'source' => 'definition', 'post' => 13 ),
	'Designer Track'  => array( 'key' => 'design', 'label' => 'Designer Track', 'source' => 'definition', 'post' => 14 ),
	'Mentor Track'    => array( 'key' => 'mentor', 'label' => 'Mentor Track', 'source' => 'definition', 'post' => 41 ),
);
press_settings( $six, '' );

ck( 'and with every track live, the blank is held against the default list, so only the track it would drop is named',
    array( $GLOBALS['umeta'][1][ WPCPM_Flash::META ]['settings-refused'] ?? null, WPCPM_Settings::get()['student_statuses'] ),
    array( array( 'Mentor Track' => 'Mentor Track' ), $seven ) );

WPCPM_Tracks::$live = array();

// The other half of the rule: Currently mentoring is written only when the person changed the
// textarea (the fix round of BUILDER-3, which found nothing pinning it). Another administrator took
// Paused out after this page was drawn, and this page is saved for something else with the textarea
// as it was drawn: the list stays as stored, Paused out, rather than the drawn list written back.
$GLOBALS['opts']  = array(
	WPCPM_Settings::OPT_NAME    => WPCPM_Settings::defaults(),
	WPCPM_Settings::OPT_VERSION => WPCPM_Settings::SETTINGS_VERSION,
);
$GLOBALS['umeta'] = array();
$without_paused   = array_values( array_diff( $six, array( 'Paused' ) ) );

$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['student_statuses'] = $without_paused;

ck( 'a textarea nobody changed leaves the list as stored, so a status another administrator took out since the page was drawn stays out',
    array( press_settings( $six, implode( "\n", $six ), array( 'mentor_status' => 'Active, again' ) ), WPCPM_Settings::get()['student_statuses'], WPCPM_Settings::get()['mentor_status'] ),
    array( 'redirect', $without_paused, 'Active, again' ) );

// A live status as its track holds it may not be what the list holds: publishing appends it trimmed
// alone, and the list is sanitized when it is read, which folds a run of spaces into one and keeps a
// "<" that opens no tag as `&lt;`. Compared raw, such a status was never found in the list, and
// taking it out slipped past the guard (the fix round of BUILDER-3). Both are judged sanitized now.
$GLOBALS['opts']  = array(
	WPCPM_Settings::OPT_NAME    => WPCPM_Settings::defaults(),
	WPCPM_Settings::OPT_VERSION => WPCPM_Settings::SETTINGS_VERSION,
);
$GLOBALS['umeta'] = array();
WPCPM_Settings::add_student_status( 'Mentor  Track' );
WPCPM_Settings::add_student_status( 'Less < More' );
WPCPM_Tracks::$live = array(
	'Mentor  Track' => array( 'key' => 'mentor', 'label' => 'Mentor Track', 'source' => 'definition', 'post' => 41 ),
	'Less < More'   => array( 'key' => 'less', 'label' => 'Less or More Track', 'source' => 'definition', 'post' => 43 ),
);
$drawn_odd = WPCPM_Settings::get()['student_statuses'];

press_settings( $drawn_odd, implode( "\n", $six ) );

ck( 'a live status holding a run of spaces or a "<" is judged as the list keeps it, so a save taking it out is caught too',
    array( $GLOBALS['umeta'][1][ WPCPM_Flash::META ]['settings-refused'] ?? null, WPCPM_Settings::get()['student_statuses'] ),
    array( array( 'Mentor  Track' => 'Mentor Track', 'Less < More' => 'Less or More Track' ), $drawn_odd ) );

WPCPM_Tracks::$live = array();

$GLOBALS['umeta'] = array();

echo "\n=== A live track's status is kept out of \"Past students\" ===\n";

// A past status is refused to every track (`status_refused`), and a Settings save compiles
// (decision 14), so a save putting a live track's status among the past statuses took the track off
// the live site with nothing standing in: its students lost its form, and with the 150-hour track
// every student on no track lost theirs too (decision 34). The twin of BUILDER-3's rule: the list
// stays as stored, everything else is saved, and a notice names each track; with neither list
// changed, nothing is compiled. Pressed through the real handler.
$GLOBALS['opts']    = array(
	WPCPM_Settings::OPT_NAME    => WPCPM_Settings::defaults(),
	WPCPM_Settings::OPT_VERSION => WPCPM_Settings::SETTINGS_VERSION,
);
$GLOBALS['umeta']   = array();
WPCPM_Tracks::$live = array(
	'In Sensei'       => array( 'key' => '150h', 'label' => 'WordPress Credits Program 150h', 'post' => 11 ),
	'In Sensei 50h'   => array( 'key' => '50h', 'label' => 'WordPress Credits Program 50h', 'post' => 12 ),
	'Developer Track' => array( 'key' => 'dev', 'label' => 'Developer Track', 'post' => 13 ),
	'Designer Track'  => array( 'key' => 'design', 'label' => 'Designer Track', 'post' => 14 ),
	'Mentor Track'    => array( 'key' => 'mentor', 'label' => 'Mentor Track', 'post' => 41 ),
);
$past_stored   = WPCPM_Settings::get()['past_statuses'];
$compiled_then = WPCPM_Track_Store::$compiled;
$ended         = press_settings( $six, implode( "\n", $six ), array( 'past_statuses' => "Graduate\nDropped out\nIn Sensei 50h\nMentor Track", 'mentor_status' => 'Active, past' ) );
$queued        = $GLOBALS['umeta'][1][ WPCPM_Flash::META ] ?? array();

ck( 'a save putting live tracks\' statuses among the past statuses saves everything else, leaves the list as stored, and names each track, one of the four original tracks included, and compiles nothing, since neither list changed',
    array( $ended, $queued['settings'] ?? null, $queued['settings-past-refused'] ?? null, WPCPM_Settings::get()['past_statuses'], WPCPM_Settings::get()['mentor_status'], WPCPM_Track_Store::$compiled - $compiled_then ),
    array( 'redirect', 'saved', array( 'In Sensei 50h' => 'WordPress Credits Program 50h', 'Mentor Track' => 'Mentor Track' ), $past_stored, 'Active, past', 0 ) );

// The rule compares folded, case and runs of spaces aside, so a past status typed in lower case
// took the track off as surely as one typed as the track holds it.
$GLOBALS['umeta'] = array();
press_settings( $six, implode( "\n", $six ), array( 'past_statuses' => "Graduate\nDropped out\n  in  sensei  " ) );

ck( 'a past status is judged as the track rules judge it, so "in  sensei" in lower case is caught as the 150-hour track\'s status',
    array( $GLOBALS['umeta'][1][ WPCPM_Flash::META ]['settings-past-refused'] ?? null, WPCPM_Settings::get()['past_statuses'] ),
    array( array( 'In Sensei' => 'WordPress Credits Program 150h' ), $past_stored ) );

$GLOBALS['umeta'] = array();

ck( 'a past status no live track holds is saved as ever, with no notice',
    array( press_settings( $six, implode( "\n", $six ), array( 'past_statuses' => "Graduate\nDropped out\nWithdrawn" ) ), WPCPM_Settings::get()['past_statuses'], $GLOBALS['umeta'][1][ WPCPM_Flash::META ]['settings-past-refused'] ?? null ),
    array( 'redirect', array( 'Graduate', 'Dropped out', 'Withdrawn' ), null ) );

// A live status the stored list already holds, which only a hand edit can leave there since Publish
// refuses a past status, is not the save's doing: keeping the list would not keep the track, which
// the Track Builder's list shows as left out. As BUILDER-3's rule treats a status Currently
// mentoring already lacks, an unrelated change to the list saves.
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['past_statuses'] = array( 'Graduate', 'Mentor Track' );
$GLOBALS['umeta']                                             = array();

ck( 'a live status the stored list already holds does not refuse an unrelated change to the list',
    array( press_settings( $six, implode( "\n", $six ), array( 'past_statuses' => "Graduate\nMentor Track\nDropped out" ) ), WPCPM_Settings::get()['past_statuses'], $GLOBALS['umeta'][1][ WPCPM_Flash::META ]['settings-past-refused'] ?? null ),
    array( 'redirect', array( 'Graduate', 'Mentor Track', 'Dropped out' ), null ) );

// Once a track is off the live site, its status may become a past status, as it may then leave
// Currently mentoring (7.5).
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['past_statuses'] = $past_stored;
$GLOBALS['umeta']                                             = array();
unset( WPCPM_Tracks::$live['Mentor Track'] );

ck( 'and once the track is off the live site, its status may join the list',
    array( press_settings( $six, implode( "\n", $six ), array( 'past_statuses' => "Graduate\nDropped out\nMentor Track" ) ), WPCPM_Settings::get()['past_statuses'], $GLOBALS['umeta'][1][ WPCPM_Flash::META ]['settings-past-refused'] ?? null ),
    array( 'redirect', array( 'Graduate', 'Dropped out', 'Mentor Track' ), null ) );

WPCPM_Tracks::$live = array();

$GLOBALS['umeta'] = array();

echo "\n=== A save writes only the settings of the tab that posted it ===\n";

// The screen is tabs, each its own form with its own Save, and three tools keep their settings on
// their own screens (the Settings design of 28 September 2026). A save that went on
// writing every setting its input lacked would switch off every box and reset every leaving rule
// the posting form does not draw, the first time one tab saved alone. So each form names its scope,
// a save reads that scope's settings alone, and everything outside it stays as it was.

/**
 * The weekly check's schedule, stood in for the one call a save makes of it, and the last run the
 * checker's screen reads: none, unless a check gives it one.
 */
class WPCPM_Mentor_Checker_Runner {
	public static $synced   = array();
	public static $last_run = array();

	public static function sync_cron( $enabled ) {
		self::$synced[] = (bool) $enabled;
	}

	public static function get_last_run() {
		return self::$last_run;
	}

	public static function summarize( array $rows ) {
		return array( 'checked' => count( $rows ), 'completed' => 0, 'eligible' => 0, 'waiting' => 0, 'promoted' => 0, 'activated' => 0, 'skipped' => 0, 'failed' => 0, 'problems' => 0 );
	}

	public static function waits_for_switch( array $row ) {
		return false;
	}

	public static function note_of( array $row ) {
		return isset( $row['action_note'] ) ? (string) $row['action_note'] : '';
	}
}

/**
 * Make mentors from applications as it ships, off, which the checker's screen reads to say how many
 * applications wait for it.
 */
class WPCPM_Mentor_Activation {
	public static function enabled() {
		return false;
	}
}

/**
 * The Emails tool at an address of its own, as a site's `wpcpm_tools` filter could register it: the
 * Mail tab's links to the Log are the registered tool's address, whatever it is.
 */
class Moved_Emails_Tool extends WPCPM_Emails {
	public function admin_url() {
		return 'https://example.test/wp-admin/admin.php?page=moved-emails';
	}
}

/**
 * The tool registry, over the three real tools that keep settings and the Emails tool the Mail tab
 * links, less any a check takes out of it, as a site's `wpcpm_tools` filter may, or in place of
 * which it registers another by the same ID.
 */
class WPCPM_Tools {
	public static $removed = array();
	public static $instead = array();

	public static function all() {
		$all = array();

		foreach ( array( 'mentor-status-checker', 'duplicate-finder', 'handbook', 'emails' ) as $id ) {
			$all[ $id ] = self::get( $id );
		}

		return array_filter( $all );
	}

	public static function listed() {
		return array_filter( self::all(), static function ( $tool ) { return $tool->listed(); } );
	}

	public static function get( $id ) {
		if ( isset( self::$instead[ $id ] ) && ! in_array( $id, self::$removed, true ) ) {
			return self::$instead[ $id ];
		}

		foreach ( array( new WPCPM_Mentor_Checker(), new WPCPM_Duplicate_Finder(), new WPCPM_Handbook(), new WPCPM_Emails() ) as $tool ) {
			if ( $tool->id() === $id && ! in_array( $id, self::$removed, true ) ) {
				return $tool;
			}
		}

		return null;
	}
}

/**
 * Press Save on one form: the nonce, the tab the form names, and exactly the fields given.
 *
 * @param string|null $tab     The tab the form names, or null for a form that names none.
 * @param array       $fields  The other fields, by name.
 * @param string      $handler The class whose handler is pressed.
 * @return string How the handler ended.
 */
function press_tab( $tab, array $fields, $handler = 'WPCPM_Settings_Screen' ) {
	// A Save that turns a record off is confirmed here, as the second box confirms it; the checks of the second box
	// pass false for it.
	$confirmed = array( 'institutions_on_site_back' => '1', 'people_on_site_back' => '1' );
	$_POST     = array_filter( array_merge( array( WPCPM_Settings_Screen::SETTINGS_NONCE => 'x' ), $confirmed, $fields ), static function ( $value ) { return false !== $value; } );

	if ( null !== $tab ) {
		$_POST['wpcpm_tab'] = $tab;
	}

	$GLOBALS['redirected_to'] = null;
	$ended                    = 'no outcome';

	try {
		( new $handler() )->handle_settings_save();
	} catch ( Exception $e ) {
		$ended = $e->getMessage();
	}

	$_POST = array();

	return $ended;
}

/**
 * The settings that differ from a stored copy, sorted.
 *
 * @param array $before The settings as they were.
 * @return string[]
 */
function settings_changed_since( array $before ) {
	$changed = array();

	foreach ( WPCPM_Settings::get() as $key => $value ) {
		if ( ! array_key_exists( $key, $before ) || $before[ $key ] !== $value ) {
			$changed[] = $key;
		}
	}

	sort( $changed );

	return $changed;
}

/**
 * Store a copy of the settings, stamped with the current version.
 *
 * @param array $settings The settings.
 */
function store_settings( array $settings ) {
	$GLOBALS['opts']  = array(
		WPCPM_Settings::OPT_NAME    => $settings,
		WPCPM_Settings::OPT_VERSION => WPCPM_Settings::SETTINGS_VERSION,
	);
	$GLOBALS['umeta'] = array();
}

$scopes   = WPCPM_Settings::scopes();
$defaults = WPCPM_Settings::defaults();
$in_scope = array();

foreach ( $scopes as $keys ) {
	$in_scope = array_merge( $in_scope, $keys );
}

$not_once = array();

foreach ( array_keys( $defaults ) as $key ) {
	$times = count( array_keys( $in_scope, $key, true ) );

	if ( 1 !== $times ) {
		$not_once[ $key ] = $times;
	}
}

ck( 'every setting is in exactly one scope, so a setting added without one, or put in two, fails here', $not_once, array() );
ck( 'and no scope names a setting that does not exist', array_values( array_diff( $in_scope, array_keys( $defaults ) ) ), array() );
ck( 'the scopes are the six tabs that save, in their order, then the four tools that keep settings; Mail saves nothing of its own',
    array_keys( $scopes ),
    array( 'connection', 'people', 'institutions', 'sponsors', 'security', 'advanced', 'tool:mentor-status-checker', 'tool:duplicate-finder', 'tool:handbook', 'tool:emails' ) );

$tool_scopes = array();

foreach ( array( new WPCPM_Mentor_Checker(), new WPCPM_Duplicate_Finder(), new WPCPM_Handbook(), new WPCPM_Emails() ) as $tool ) {
	$tool_scopes[] = 'tool:' . $tool->id();
}

ck( 'each tool\'s scope is named from the tool\'s own ID, as its screen posts it', array_values( array_intersect( $tool_scopes, array_keys( $scopes ) ) ), $tool_scopes );

// Where each setting goes: the design's table of tabs, then each tool's own. The tables and columns
// no screen drew belong with the others on Connection; Advanced holds the rest of what had no control.
// The Team Members and Sponsors tables and the Sponsors name column went with the sponsors sync
// (1.111.0), and the Sponsors tab holds the tiers' switch and grace date, as the design's Sponsors
// row gives them.
$by_design = array(
	'connection'                 => array( 'api_token', 'schema_token', 'base_id', 'mentors_table', 'reports_table', 'students_table', 'institutions_table', 'teams_table', 'tutors_table', 'feedback_table', 'countries_table', 'institutions_name_field', 'teams_name_field', 'countries_name_field' ),
	'people'                     => array( 'student_statuses', 'past_statuses', 'mentor_status', 'on_inactive', 'student_on_inactive', 'send_welcome_email', 'mentor_assigned_email', 'auto_sync', 'mentor_home', 'student_home', 'mentor_applications_enabled', 'mentor_activation_enabled', 'mentor_notify', 'mentor_course_link', 'mentor_lapse_days', 'student_registrations_enabled', 'student_registration_stages', 'student_interest_open', 'student_interest_notify', 'student_flags_mode', 'student_quiet_days', 'student_checklist_enabled', 'students_per_mentor' ),
	'institutions'               => array( 'applications_enabled', 'import_enabled', 'institution_provision', 'institution_home', 'institution_on_inactive', 'agreement_review_days', 'agreement_notify', 'agreement_doc_url', 'report_autodraft', 'report_autodraft_grace_days', 'report_notify', 'institution_areas', 'institution_regions' ),
	'sponsors'                   => array( 'sponsor_applications_enabled', 'sponsor_home', 'sponsor_on_inactive', 'sponsor_notify', 'logo_max_kb', 'tools_students', 'tools_mentors', 'offer_low_stock', 'sponsor_tiers_live', 'sponsor_tier_grace_until' ),
	'security'                   => array( 'two_factor_roles', 'mcp_enabled', 'mcp_users', 'mcp_calls_per_hour', 'mcp_calls_per_day', 'mcp_people_per_hour', 'mcp_log_days' ),
	'advanced'                   => array( 'institutions_on_site', 'people_shadow', 'people_on_site', 'institution_new_stage', 'institution_active_stages', 'application_spam_days', 'application_rejected_days', 'application_approved_days', 'application_trusted_proxy', 'agreement_max_mb', 'agreement_uploads_per_day', 'agreement_generations_per_day', 'agreement_discard_days', 'invite_retention_days' ),
	'tool:mentor-status-checker' => array_values( array_filter( array_keys( $defaults ), static function ( $key ) { return 0 === strpos( $key, 'checker_' ); } ) ),
	'tool:duplicate-finder'      => array( 'duplicate_delete_enabled' ),
	'tool:handbook'              => array_values( array_filter( array_keys( $defaults ), static function ( $key ) { return 0 === strpos( $key, 'handbook_' ) || 0 === strpos( $key, 'tutor_' ); } ) ),
	'tool:emails'                => array( 'mail_contact' ),
);

$sorted = static function ( array $map ) {
	foreach ( $map as $scope => $keys ) {
		sort( $keys );
		$map[ $scope ] = $keys;
	}

	return $map;
};

ck( 'each scope holds the settings the design gives its tab or tool, fifteen for the Mentor Status Checker (its Slack webhook and channel since 1.122.4, Stop checking mentors in Airtable since 1.122.33) and eleven for Need help? (its provider and key are in Settings > Connectors since version 4; Send to mentors since 1.123.103; the AI Mentor accounts, turns and memory; who can use the AI Mentor and its turns for all students together since the Help Center release)',
    array( $sorted( $scopes ), count( $by_design['tool:mentor-status-checker'] ), count( $by_design['tool:handbook'] ) ),
    array( $sorted( $by_design ), 15, 11 ) );

// Every setting stored at its default with every switch on, and a save handed the round-trip probe
// with every switch off: every setting the save may write shows as a change.
$switched_on = $defaults;

foreach ( $switched_on as $key => $default ) {
	if ( is_bool( $default ) ) {
		$switched_on[ $key ] = true;
	}
}

$everything = $probe;

foreach ( $defaults as $key => $default ) {
	if ( is_bool( $default ) ) {
		$everything[ $key ] = false;
	}
}

foreach ( $scopes as $scope => $keys ) {
	store_settings( $switched_on );
	WPCPM_Settings::save( $everything, $scope );

	$own = $keys;
	sort( $own );

	ck( sprintf( 'a save of %s writes its own %d settings and no other, though its input holds every setting', $scope, count( $keys ) ), settings_changed_since( $switched_on ), $own );
}

// The eleven settings the one form's save writes whatever its input holds: a leaving rule reads as its
// fallback answer when absent, a switch as off. Stored at the other answer and on, so a write shows.
// The eleventh is Stop checking mentors in Airtable (1.122.33), a stop for the reason its own section gives.
$ten = array(
	'on_inactive'             => 'people',
	'send_welcome_email'      => 'people',
	'auto_sync'               => 'people',
	'mentor_home'             => 'people',
	'student_home'            => 'people',
	'student_on_inactive'     => 'people',
	'institution_on_inactive' => 'institutions',
	'sponsor_on_inactive'     => 'sponsors',
	'checker_cron_enabled'    => 'tool:mentor-status-checker',
	'checker_cron_promotes'   => 'tool:mentor-status-checker',
	'checker_skip_airtable'   => 'tool:mentor-status-checker',
);

$other_answers = array_merge(
	$switched_on,
	array(
		'on_inactive'             => 'keep',
		'student_on_inactive'     => 'keep',
		'institution_on_inactive' => 'keep',
		'sponsor_on_inactive'     => 'revoke',
	)
);

$written_by = array_fill_keys( array_keys( $ten ), array() );

foreach ( array_keys( $scopes ) as $scope ) {
	store_settings( $other_answers );
	WPCPM_Settings::save( array(), $scope );

	foreach ( array_keys( $ten ) as $key ) {
		if ( WPCPM_Settings::get()[ $key ] !== $other_answers[ $key ] ) {
			$written_by[ $key ][] = $scope;
		}
	}
}

foreach ( $ten as $key => $own ) {
	ck( sprintf( '%s, which every save used to write whether or not its input held it, is written by a save of %s alone', $key, $own ), $written_by[ $key ], array( $own ) );
}

// A save that names no scope is every scope's, by the rules the screen's single form was saved by:
// every setting is read, the eleven are written from any input, and the other switches only when the
// input holds them. The screen's one form is the caller that needs it, until each tab posts its own.
store_settings( $switched_on );
WPCPM_Settings::save( $everything );
$every_key = array_keys( $defaults );
sort( $every_key );

ck( 'a save that names no scope reads every scope\'s settings', settings_changed_since( $switched_on ), $every_key );

store_settings( $other_answers );
WPCPM_Settings::save( array() );
$the_ten = array_keys( $ten );
sort( $the_ten );

ck( 'and writes the eleven from any input, leaving every other switch as it was, as the single form\'s save did', settings_changed_since( $other_answers ), $the_ten );
// From the same stored settings each time, so the two agree because they are the same save rather than
// because the second starts where the first left off.
store_settings( $other_answers );
$named_empty = WPCPM_Settings::save( array(), '' );
store_settings( $other_answers );
$named_none = WPCPM_Settings::save( array() );

ck( 'and naming no scope is the same as naming the empty one, from the same stored settings', $named_none, $named_empty );

// The unticked box: a tab's form draws every box of its scope, and a box left unticked posts
// nothing, so in a tab's own save a switch the input lacks is off, the ones that used to be left
// alone included.
store_settings( $switched_on );
WPCPM_Settings::save( array( 'tools_mentors' => '1', 'logo_max_kb' => '2048' ), 'sponsors' );
$sponsors_after = WPCPM_Settings::get();
WPCPM_Settings::save( array( 'handbook_model' => 'gemini-2.5-flash' ), 'tool:handbook' );

ck( 'a box of the tab being saved that the input lacks is off, as an unticked box posts nothing, and the same for a tool\'s switch',
    array( $sponsors_after['sponsor_applications_enabled'], $sponsors_after['sponsor_home'], $sponsors_after['tools_students'], $sponsors_after['tools_mentors'], WPCPM_Settings::get()['handbook_enabled'] ),
    array( false, false, false, true, false ) );

// The case the design names: a Sponsors save handed the Mentors settings leaves them as stored.
store_settings( $other_answers );
WPCPM_Settings::save( array( 'send_welcome_email' => '', 'auto_sync' => false, 'mentor_home' => '0', 'student_home' => false, 'on_inactive' => 'revoke', 'mentor_status' => 'Changed', 'sponsor_home' => '1' ), 'sponsors' );
$after = WPCPM_Settings::get();

ck( 'a Sponsors save whose input holds the Mentors settings leaves every one of them as stored',
    array( $after['send_welcome_email'], $after['auto_sync'], $after['mentor_home'], $after['student_home'], $after['on_inactive'], $after['mentor_status'], $after['sponsor_home'] ),
    array( true, true, true, true, 'keep', $other_answers['mentor_status'], true ) );

// The three that cannot be blank go back to their defaults, with the notice, on the tab that holds
// them. A blank stored outside the tab being saved (before the guard, or by hand) is that tab's to
// put right: both syncs refuse to start on it, and a notice about it after a Sponsors save would
// name a setting the manager never touched.
store_settings( $defaults );
WPCPM_Settings::save( array( 'mentor_status' => '', 'student_statuses' => '' ), 'people' );
$people_blank = array( WPCPM_Settings::get()['mentor_status'], WPCPM_Settings::get()['student_statuses'], $GLOBALS['umeta'][1][ WPCPM_Flash::META ]['settings-defaults'] ?? null );

store_settings( $defaults );
WPCPM_Settings::save( array( 'institution_active_stages' => '' ), 'advanced' );
$advanced_blank = array( WPCPM_Settings::get()['institution_active_stages'], $GLOBALS['umeta'][1][ WPCPM_Flash::META ]['settings-defaults'] ?? null );

ck( 'a setting that cannot be blank is still put back to its default, with its notice, by a save of the tab that holds it',
    array( $people_blank, $advanced_blank ),
    array(
        array( $defaults['mentor_status'], $defaults['student_statuses'], array( 'mentor_status', 'student_statuses' ) ),
        array( $defaults['institution_active_stages'], array( 'institution_active_stages' ) ),
    ) );

store_settings( array_merge( $defaults, array( 'mentor_status' => '' ) ) );
WPCPM_Settings::save( array( 'logo_max_kb' => '2048' ), 'sponsors' );

ck( 'while a blank stored outside the tab being saved is left for that tab, with no notice',
    array( WPCPM_Settings::get()['mentor_status'], $GLOBALS['umeta'][1][ WPCPM_Flash::META ]['settings-defaults'] ?? null ),
    array( '', null ) );

// A scope this version does not have is not every scope: read that way, a mistyped name would let
// one tab's form reset every setting the others hold.
store_settings( $switched_on );
$GLOBALS['opts'][ WPCPM_Settings::OPT_VERSION ] = 2;
$before_opts                                    = $GLOBALS['opts'];
$returned                                       = WPCPM_Settings::save( $everything, 'no-such-tab' );

ck( 'a save naming a scope this version does not have writes nothing, and hands back the settings as they are',
    array( $GLOBALS['opts'] === $before_opts, $returned === WPCPM_Settings::get() ),
    array( true, true ) );

// Stamping the settings version vouches for the status lists (see `maybe_upgrade()`), which only
// the form that carries them can do.
store_settings( $defaults );
$GLOBALS['opts'][ WPCPM_Settings::OPT_VERSION ] = 2;
WPCPM_Settings::save( array( 'logo_max_kb' => '2048' ), 'sponsors' );
$version_after_sponsors = get_option( WPCPM_Settings::OPT_VERSION );
WPCPM_Settings::save( array( 'mentor_status' => 'Active' ), 'people' );

ck( 'only a save of the tab that carries the status lists stamps the settings version',
    array( $version_after_sponsors, get_option( WPCPM_Settings::OPT_VERSION ) ),
    array( 2, WPCPM_Settings::SETTINGS_VERSION ) );

// The weekly schedule follows the checker's settings, so it is looked at only when a save changed
// one of them.
store_settings( $defaults );
$synced_then = count( WPCPM_Mentor_Checker_Runner::$synced );
WPCPM_Settings::save( array( 'logo_max_kb' => '2048', 'sponsor_home' => '1' ), 'sponsors' );
WPCPM_Settings::save( array( 'base_id' => 'appPROBE0000000005' ) );
$synced_by_others = count( WPCPM_Mentor_Checker_Runner::$synced ) - $synced_then;
WPCPM_Settings::save( array( 'checker_batch_size' => '5' ), 'tool:mentor-status-checker' );
$synced_by_batch = count( WPCPM_Mentor_Checker_Runner::$synced ) - $synced_then;
WPCPM_Settings::save( array( 'checker_batch_size' => '5' ), 'tool:mentor-status-checker' );
$synced_by_same = count( WPCPM_Mentor_Checker_Runner::$synced ) - $synced_then;
WPCPM_Settings::save( array( 'checker_batch_size' => '5', 'checker_cron_enabled' => '1' ), 'tool:mentor-status-checker' );

ck( 'the weekly check is rescheduled only by a save that changed one of the checker\'s settings, not by another tab\'s or by one that changed none of them, and with the switch as saved',
    array( $synced_by_others, $synced_by_batch, $synced_by_same, count( WPCPM_Mentor_Checker_Runner::$synced ) - $synced_then, end( WPCPM_Mentor_Checker_Runner::$synced ) ),
    array( 0, 1, 1, 2, true ) );

// Through the handler: what the Save on a tab sends, and where it leaves the manager.
$six_statuses = $defaults['student_statuses'];
$past_as_is   = implode( "\n", $defaults['past_statuses'] );

store_settings( $other_answers );
WPCPM_Tracks::$live = array();
$compiled_then      = WPCPM_Track_Store::$compiled;
$synced_then        = count( WPCPM_Mentor_Checker_Runner::$synced );
$ended              = press_tab( 'sponsors', array( 'sponsor_home' => '1', 'tools_students' => '1', 'logo_max_kb' => '2048', 'auto_sync' => '', 'mentor_home' => '', 'mentor_status' => 'Changed' ) );
$queued             = $GLOBALS['umeta'][1][ WPCPM_Flash::META ] ?? array();
$after              = WPCPM_Settings::get();

ck( 'Save on the Sponsors tab writes its settings, its unticked boxes off, and nothing else, whatever else the request holds',
    array( settings_changed_since( $other_answers ), $after['sponsor_home'], $after['tools_students'], $after['logo_max_kb'], $after['auto_sync'], $after['mentor_home'], $after['mentor_status'] ),
    array( array( 'logo_max_kb', 'sponsor_applications_enabled', 'sponsor_on_inactive', 'sponsor_tiers_live', 'tools_mentors' ), true, true, 2048, true, true, $other_answers['mentor_status'] ) );

ck( 'and says so naming the tab, and goes back to it, with nothing compiled or rescheduled',
    array( $ended, $queued['settings'] ?? null, $queued['settings-scope'] ?? null, $GLOBALS['redirected_to'], WPCPM_Track_Store::$compiled - $compiled_then, count( WPCPM_Mentor_Checker_Runner::$synced ) - $synced_then ),
    array( 'redirect', 'saved', 'sponsors', 'https://example.test/wp-admin/admin.php?page=wpcpm-settings&tab=sponsors', 0, 0 ) );

store_settings( $switched_on );
$ended  = press_tab( 'tool:handbook', array( 'handbook_model' => 'gemini-2.5-flash', 'auto_sync' => '' ) );
$queued = $GLOBALS['umeta'][1][ WPCPM_Flash::META ] ?? array();

// Back to the tool's own screen, whose Settings section holds the tool's settings: the Settings
// screen has no tab for them.
ck( 'a tool\'s settings save under the tool\'s scope the same way, and go back to the tool\'s own screen, where its Settings section is',
    array( settings_changed_since( $switched_on ), $queued['settings-scope'] ?? null, $GLOBALS['redirected_to'] ),
    array( array( 'handbook_enabled', 'handbook_model', 'handbook_to_mentors', 'tutor_memory' ), 'tool:handbook', 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-handbook' ) );

// A tab this version does not have is refused whole: the save does not guess which settings the
// form held, and writes none of them.
store_settings( $switched_on );
$before_opts   = $GLOBALS['opts'];
$compiled_then = WPCPM_Track_Store::$compiled;
$synced_then   = count( WPCPM_Mentor_Checker_Runner::$synced );
$ended         = press_tab( 'no-such-tab', array( 'mentor_status' => 'Changed', 'student_statuses' => "In Sensei\nSomething new", 'checker_cron_enabled' => '1' ) );
$queued        = $GLOBALS['umeta'][1][ WPCPM_Flash::META ] ?? array();

ck( 'Save from a form naming a tab this version does not have is refused: nothing written, compiled or rescheduled, and the refusal said on the screen it goes back to',
    array( $ended, $GLOBALS['opts'] === $before_opts, WPCPM_Track_Store::$compiled - $compiled_then, count( WPCPM_Mentor_Checker_Runner::$synced ) - $synced_then, $queued['settings'] ?? null, $queued['settings-scope'] ?? null, $GLOBALS['redirected_to'] ),
    array( 'redirect', true, 0, 0, 'refused', '', 'https://example.test/wp-admin/admin.php?page=wpcpm-settings' ) );

// Every form on the screen names its tab, so one that names none is a page drawn before the screen
// had tabs, or no page of this screen at all. Read as every scope, as the single form once was, its
// Save would switch off every box and reset every leaving rule of every tab it did not draw: it is
// refused whole, like a tab this version does not have, and the manager is told to reload.
store_settings( $switched_on );
$before_opts   = $GLOBALS['opts'];
$compiled_then = WPCPM_Track_Store::$compiled;
$synced_then   = count( WPCPM_Mentor_Checker_Runner::$synced );
$ended         = press_tab( null, array( 'student_statuses' => implode( "\n", $six_statuses ), WPCPM_Settings::FIELD_DRAWN_STATUSES => $six_statuses, 'past_statuses' => $past_as_is, 'logo_max_kb' => '2048', 'mentor_status' => 'Changed', 'sponsor_home' => '1' ) );
$queued        = $GLOBALS['umeta'][1][ WPCPM_Flash::META ] ?? array();

ck( 'Save from a form that names no tab, such as a page drawn before the screen had tabs, is refused: nothing written, compiled or rescheduled, and the refusal said on the screen it goes back to',
    array( $ended, $GLOBALS['opts'] === $before_opts, WPCPM_Track_Store::$compiled - $compiled_then, count( WPCPM_Mentor_Checker_Runner::$synced ) - $synced_then, $queued['settings'] ?? null, $queued['settings-scope'] ?? null, $GLOBALS['redirected_to'] ),
    array( 'redirect', true, 0, 0, 'refused', '', 'https://example.test/wp-admin/admin.php?page=wpcpm-settings' ) );

// A scope still queued from a notice that was never drawn cannot name a later save: every outcome
// sets the scope its notice names, a tab's save to that tab and a refusal's to nothing.
store_settings( $switched_on );
WPCPM_Flash::set( 'settings-scope', 'sponsors' );
press_tab( 'people', array( 'mentor_status' => 'Active' ) );
$scope_after_tab = $GLOBALS['umeta'][1][ WPCPM_Flash::META ]['settings-scope'] ?? null;
WPCPM_Flash::set( 'settings-scope', 'sponsors' );
press_tab( null, array( 'logo_max_kb' => '2048' ) );
$scope_after_none = $GLOBALS['umeta'][1][ WPCPM_Flash::META ]['settings-scope'] ?? null;
WPCPM_Flash::set( 'settings-scope', 'sponsors' );
press_tab( 'no-such-tab', array( 'logo_max_kb' => '4096' ) );
$scope_after_refused = $GLOBALS['umeta'][1][ WPCPM_Flash::META ]['settings-scope'] ?? null;

// An outcome that names no scope, the lists read again, queues its notice through the same door,
// which sets the scope with it. The mail layer queues none since 1.122.19: the Mail tab's sample
// buttons, whose handler did, are gone, and Send me a test in the Emails tool says its own.
$scope_after_lists = null;
$mail_source       = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-mail.php' );

if ( is_callable( array( 'WPCPM_Settings_Screen', 'flash_outcome' ) ) ) {
	WPCPM_Flash::set( 'settings-scope', 'sponsors' );
	WPCPM_Settings_Screen::flash_outcome( 'lists-read' );
	$scope_after_lists = array( $GLOBALS['umeta'][1][ WPCPM_Flash::META ]['settings'] ?? null, $GLOBALS['umeta'][1][ WPCPM_Flash::META ]['settings-scope'] ?? null );
}

ck( 'a scope left queued by a notice nobody saw is replaced on every outcome, so it cannot name another tab\'s save, a refusal or the lists read again, and the mail layer queues no notice of this screen\'s',
    array( $scope_after_tab, $scope_after_none, $scope_after_refused, $scope_after_lists, substr_count( $mail_source, 'WPCPM_Settings_Screen::flash_outcome( ' ), substr_count( $mail_source, "WPCPM_Flash::set( 'settings'" ) ),
    array( 'people', '', '', array( 'lists-read', '' ), 0, 0 ) );

// The tracks are compiled against the two status lists, so only a save that changed one of them
// has anything to compile (decision 14).
store_settings( $defaults );
$compiled_then = WPCPM_Track_Store::$compiled;
press_tab( 'sponsors', array( 'logo_max_kb' => '2048' ) );
$by_sponsors = WPCPM_Track_Store::$compiled - $compiled_then;
press_tab( 'people', array( 'student_statuses' => implode( "\n", $six_statuses ), WPCPM_Settings::FIELD_DRAWN_STATUSES => $six_statuses, 'past_statuses' => $past_as_is, 'mentor_status' => 'Active, changed' ) );
$by_people_as_is = WPCPM_Track_Store::$compiled - $compiled_then;
press_tab( 'people', array( 'student_statuses' => implode( "\n", $six_statuses ) . "\nWriting Track", WPCPM_Settings::FIELD_DRAWN_STATUSES => $six_statuses, 'past_statuses' => $past_as_is ) );
$by_current = WPCPM_Track_Store::$compiled - $compiled_then;
$drawn_then = WPCPM_Settings::get()['student_statuses'];
press_tab( 'people', array( 'student_statuses' => implode( "\n", $drawn_then ), WPCPM_Settings::FIELD_DRAWN_STATUSES => $drawn_then, 'past_statuses' => $past_as_is . "\nWithdrawn" ) );
$by_past = WPCPM_Track_Store::$compiled - $compiled_then;
press_tab( 'connection', array( 'student_statuses' => implode( "\n", $drawn_then ), WPCPM_Settings::FIELD_DRAWN_STATUSES => $drawn_then, 'past_statuses' => $past_as_is . "\nWithdrawn\nAnother", 'base_id' => 'appPROBE0000000006' ) );
$by_connection = WPCPM_Track_Store::$compiled - $compiled_then;

ck( 'the tracks are compiled only by a save that changed a status list: not by another tab\'s, not by one that left both lists as they were, once for Currently mentoring, once for Past students, and not by the Connection tab\'s though its request carries a changed list',
    array( $by_sponsors, $by_people_as_is, $by_current, $by_past, $by_connection ),
    array( 0, 0, 1, 2, 2 ) );

// The refusals that keep a live track's status in Currently mentoring and out of Past students are
// about the lists a save reads: on the tab that holds the lists they stand as ever, and another tab's
// Save, whatever its request holds for the lists, is neither refused over them nor told it was.
store_settings( $defaults );
WPCPM_Settings::add_student_status( 'Mentor Track' );
WPCPM_Tracks::$live = array( 'Mentor Track' => array( 'key' => 'mentor', 'label' => 'Mentor Track', 'source' => 'definition', 'post' => 41 ) );
$with_mentor        = WPCPM_Settings::get()['student_statuses'];

press_tab( 'sponsors', array( 'logo_max_kb' => '2048', 'student_statuses' => implode( "\n", $six_statuses ), 'past_statuses' => $past_as_is . "\nMentor Track" ) );
$queued_by_sponsors = $GLOBALS['umeta'][1][ WPCPM_Flash::META ] ?? array();
$lists_by_sponsors  = array( WPCPM_Settings::get()['student_statuses'], WPCPM_Settings::get()['past_statuses'] );

$GLOBALS['umeta'] = array();
press_tab( 'people', array( 'student_statuses' => implode( "\n", $six_statuses ), WPCPM_Settings::FIELD_DRAWN_STATUSES => $with_mentor, 'past_statuses' => $past_as_is . "\nMentor Track" ) );
$queued_by_people = $GLOBALS['umeta'][1][ WPCPM_Flash::META ] ?? array();

ck( 'a live track\'s status is still kept in Currently mentoring and out of Past students by a save of the tab that holds them, and another tab\'s save neither touches the lists nor says it refused them',
    array( $queued_by_sponsors['settings-refused'] ?? null, $queued_by_sponsors['settings-past-refused'] ?? null, $lists_by_sponsors, $queued_by_people['settings-refused'] ?? null, $queued_by_people['settings-past-refused'] ?? null, WPCPM_Settings::get()['student_statuses'], WPCPM_Settings::get()['past_statuses'] ),
    array( null, null, array( $with_mentor, $defaults['past_statuses'] ), array( 'Mentor Track' => 'Mentor Track' ), array( 'Mentor Track' => 'Mentor Track' ), $with_mentor, $defaults['past_statuses'] ) );

WPCPM_Tracks::$live = array();

// A switch that ships before its box is carried as stored, on a tab's save as on the one form's:
// for a switch the form has no box for, absent means nothing, not off.
class WPCPM_Settings_Screen_Unrendered extends WPCPM_Settings_Screen {
	const UNRENDERED_SWITCHES = array( 'sponsor_home', 'auto_sync' );
}

store_settings( $switched_on );
press_tab( 'sponsors', array( 'logo_max_kb' => '2048' ), 'WPCPM_Settings_Screen_Unrendered' );
$tab_kept = array( WPCPM_Settings::get()['sponsor_home'], WPCPM_Settings::get()['tools_students'] );
press_tab( 'people', array( 'mentor_status' => 'Active' ), 'WPCPM_Settings_Screen_Unrendered' );

ck( 'a switch declared unrendered keeps its stored value when its own tab is saved, on the Sponsors tab and on Students and mentors alike, while a drawn box left unticked is off',
    array( $tab_kept, WPCPM_Settings::get()['auto_sync'], WPCPM_Settings::get()['mentor_home'] ),
    array( array( true, false ), true, false ) );

// What the screen says once a save lands: the tab's own name, or the tool's.
$said = array();

foreach ( array_merge( array( '' ), array_keys( $scopes ) ) as $scope ) {
	$said[ $scope ] = WPCPM_Settings_Screen::settings_messages( $scope )['saved'];
}

ck( 'the notice names the tab, or the tool, that was saved',
    $said,
    array(
        ''                           => array( 'success', 'Settings saved.' ),
        'connection'                 => array( 'success', 'Connection settings saved.' ),
        'people'                     => array( 'success', 'Students and mentors settings saved.' ),
        'institutions'               => array( 'success', 'Institutions settings saved.' ),
        'sponsors'                   => array( 'success', 'Sponsors settings saved.' ),
        'security'                   => array( 'success', 'Security settings saved.' ),
        'advanced'                   => array( 'success', 'Advanced settings saved.' ),
        'tool:mentor-status-checker' => array( 'success', 'Settings saved for the Mentor Status Checker tool.' ),
        'tool:duplicate-finder'      => array( 'success', 'Settings saved for the Student Duplicate Finder tool.' ),
        'tool:handbook'              => array( 'success', 'Settings saved for the Need help? tool.' ),
        'tool:emails'                => array( 'success', 'Settings saved for the Emails tool.' ),
    ) );

$messages = WPCPM_Settings_Screen::settings_messages();

ck( 'every outcome the settings flash can carry has words, the refusal among them as an error that says what the form asked for',
    array( array_keys( $messages ), $messages['refused'], $messages['saved-except'] ),
    array( array( 'saved', 'saved-except', 'refused', 'log-cleared', 'lists-read' ), array( 'error', 'Nothing was saved: the form asked to save settings this screen does not have. Reload the page and save again.' ), array( 'warning', 'The settings marked below were not saved. Everything else was saved.' ) ) );

WPCPM_Tracks::$live = array();
$GLOBALS['umeta']   = array();

// One answer to which settings a scope saves, asked by both the handler and save(), so the two cannot
// drift: the scope's own, every setting for none, and nothing at all for a scope this version does
// not have, which both refuse rather than read as every scope.
ck( 'one answer says which settings a scope saves: every setting for none, the scope\'s own for a scope, and none at all for a scope this version does not have',
    array( WPCPM_Settings::scope_keys( '' ), WPCPM_Settings::scope_keys( 'sponsors' ), WPCPM_Settings::scope_keys( 'tool:handbook' ), WPCPM_Settings::scope_keys( 'no-such-tab' ) ),
    array( array_keys( $defaults ), $scopes['sponsors'], $scopes['tool:handbook'], null ) );

$settings_source = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-settings.php' );

ck( 'and the save handler and save() both ask it, while neither resolves a scope on its own',
    array(
        substr_count( method_source( $screen_source, 'handle_settings_save' ), 'WPCPM_Settings::scope_keys( $scope )' ),
        substr_count( method_source( $settings_source, 'save' ), 'self::scope_keys( $scope )' ),
        substr_count( method_source( $screen_source, 'handle_settings_save' ) . method_source( $settings_source, 'save' ), 'scopes()' ),
    ),
    array( 1, 1, 0 ) );

echo "\n=== A page drawn earlier writes only what the person changed (1.123.58) ===\n";

// A signed-in person of its own: `WPCPM_Flash::take()` memoizes per request, and the screens drawn above
// have already taken these channels as person 1.
$GLOBALS['signed_in'] = 61;

/**
 * The fingerprints a tab's form carries, as a browser posts them: setting => fingerprint.
 *
 * @param string $scope The tab.
 * @return array<string, string>
 */
function drawn_post( $scope ) {
	preg_match_all( '#name="' . preg_quote( WPCPM_Settings::FIELD_DRAWN, '#' ) . '\[([a-z0-9_]+)\]" value="([a-f0-9]{32})"#', WPCPM_Settings::drawn_fields( $scope ), $found, PREG_SET_ORDER );

	$drawn = array();

	foreach ( $found as $field ) {
		$drawn[ $field[1] ] = $field[2];
	}

	return $drawn;
}

/**
 * Run something as the next request of the person signed in now: a person of its own id, holding the
 * user meta the person held, so `WPCPM_Flash::take()`'s per-request memo does not hide what the
 * request before it left (a handler redirects and exits, so in production nothing is memoized across
 * the two).
 *
 * @param callable $run What the next request does.
 * @return mixed What it returns.
 */
function next_request( $run ) {
	static $next = 900;

	$from = $GLOBALS['signed_in'];

	++$next;

	$GLOBALS['umeta'][ $next ] = isset( $GLOBALS['umeta'][ $from ] ) ? $GLOBALS['umeta'][ $from ] : array();
	$GLOBALS['signed_in']      = $next;
	$result                    = $run();
	$GLOBALS['signed_in']      = $from;

	return $result;
}

$people_page = array_merge(
	$defaults,
	array(
		'mentor_applications_enabled' => false,
		'mentor_course_link'          => 'https://learn.example.test/course/one/',
		'mentor_lapse_days'           => 90,
		'mentor_notify'               => 'ida@example.test',
	)
);

store_settings( $people_page );
$drawn = drawn_post( 'people' );
ck( 'the form carries a fingerprint for every setting of its scope, and no other', array_keys( $drawn ), $scopes['people'] );
store_settings( array_merge( $people_page, array( 'api_token' => 'patEXAMPLE0000000000001' ) ) );
ck( 'and a fingerprint is no setting\'s value: a secret the page masks never reaches it', array( substr_count( WPCPM_Settings::drawn_fields( 'connection' ), WPCPM_Settings::FIELD_DRAWN . '[api_token]' ), strpos( WPCPM_Settings::drawn_fields( 'connection' ), 'patEXAMPLE' ) ), array( 1, false ) );
store_settings( $people_page );
ck( 'a scope this version does not have draws none', array( WPCPM_Settings::drawn_fields( 'no-such-tab' ), WPCPM_Settings::drawn_fields( '' ) ), array( '', '' ) );

// The page as drawn, posted back with one change: the lapse days.
$as_drawn = array(
	'student_statuses'      => implode( "\n", (array) $people_page['student_statuses'] ),
	'past_statuses'         => implode( "\n", (array) $people_page['past_statuses'] ),
	'mentor_status'         => $people_page['mentor_status'],
	'on_inactive'           => $people_page['on_inactive'],
	'student_on_inactive'   => $people_page['student_on_inactive'],
	'mentor_notify'         => $people_page['mentor_notify'],
	'mentor_course_link'    => $people_page['mentor_course_link'],
	'mentor_lapse_days'     => '120',
	WPCPM_Settings::FIELD_DRAWN => $drawn,
);

foreach ( array( 'send_welcome_email', 'auto_sync', 'mentor_home', 'student_home', 'mentor_activation_enabled', 'student_registrations_enabled' ) as $flag ) {
	if ( ! empty( $people_page[ $flag ] ) ) {
		$as_drawn[ $flag ] = '1';
	}
}

// Meanwhile the command line switches the mentor form on: the 17 October 2026 case.
store_settings( array_merge( $people_page, array( 'mentor_applications_enabled' => true ) ) );
press_tab( 'people', $as_drawn );
ck( 'a switch changed elsewhere since the page was drawn is not switched back by a Save of that page',
    array( WPCPM_Settings::get()['mentor_applications_enabled'], WPCPM_Settings::get()['mentor_lapse_days'], WPCPM_Settings::last_kept() ),
    array( true, 120, array() ) );

store_settings( array_merge( $people_page, array( 'mentor_course_link' => 'https://learn.example.test/course/two/' ) ) );
press_tab( 'people', array_merge( $as_drawn, array( 'mentor_course_link' => 'https://learn.example.test/course/three/' ) ) );
ck( 'a setting the person changed and that changed elsewhere since too keeps the stored value, and is named',
    array( WPCPM_Settings::get()['mentor_course_link'], WPCPM_Settings::last_kept(), $GLOBALS['umeta'][ $GLOBALS['signed_in'] ][ WPCPM_Flash::META ][ WPCPM_Settings_Screen::kept_channel( 'people' ) ] ?? null, WPCPM_Settings::get()['mentor_lapse_days'] ),
    array( 'https://learn.example.test/course/two/', array( 'mentor_course_link' ), array( 'mentor_course_link' ), 120 ) );

store_settings( array_merge( $people_page, array( 'mentor_course_link' => 'https://learn.example.test/course/two/' ) ) );
press_tab( 'people', array_merge( $as_drawn, array( 'mentor_course_link' => 'https://learn.example.test/course/two/' ) ) );
ck( 'one changed to the same value in both places is no conflict', array( WPCPM_Settings::get()['mentor_course_link'], WPCPM_Settings::last_kept() ), array( 'https://learn.example.test/course/two/', array() ) );

store_settings( $people_page );
press_tab( 'people', array_merge( $as_drawn, array( 'mentor_course_link' => 'https://learn.example.test/course/three/' ) ) );
ck( 'with nothing changed elsewhere, the person\'s change is written', array( WPCPM_Settings::get()['mentor_course_link'], WPCPM_Settings::last_kept() ), array( 'https://learn.example.test/course/three/', array() ) );

store_settings( array_merge( $people_page, array( 'mentor_applications_enabled' => true ) ) );
$no_prints = $as_drawn;
unset( $no_prints[ WPCPM_Settings::FIELD_DRAWN ] );
press_tab( 'people', $no_prints );
ck( 'a form that carries no fingerprints is saved as before, every setting as posted', WPCPM_Settings::get()['mentor_applications_enabled'], false );

store_settings( array_merge( $people_page, array( 'mentor_course_link' => 'https://learn.example.test/course/two/' ) ) );
press_tab( 'people', array_merge( $as_drawn, array( 'mentor_course_link' => 'http://learn.example.test/plain/' ) ) );
ck( 'a refused setting is refused, not named as changed elsewhere, and its typing and sentence wait for the tab',
    array( WPCPM_Settings::get()['mentor_course_link'], WPCPM_Settings::last_kept(), next_request( static function () { return WPCPM_Flash::kept( WPCPM_Settings_Screen::kept_form( 'people' ) ); } ), $GLOBALS['umeta'][ $GLOBALS['signed_in'] ][ WPCPM_Flash::META ]['settings'] ?? null ),
    array( 'https://learn.example.test/course/two/', array(), array( 'values' => array( 'mentor_course_link' => 'http://learn.example.test/plain/' ), 'problems' => array( 'mentor_course_link' => 'Give a link that starts with https://. The link saved before was kept.' ) ), 'saved-except' ) );

ck( 'the fingerprint reads a value as text: an integer and its numeral, true and "1", false, null and "" are alike',
    array( WPCPM_Settings::fingerprint( 90 ) === WPCPM_Settings::fingerprint( '90' ), WPCPM_Settings::fingerprint( true ) === WPCPM_Settings::fingerprint( '1' ), WPCPM_Settings::fingerprint( false ) === WPCPM_Settings::fingerprint( null ), WPCPM_Settings::fingerprint( array( 'a' ) ) === WPCPM_Settings::fingerprint( array( 'b' ) ) ),
    array( true, true, true, false ) );

ck( 'a posted fingerprint is taken only for a setting there is, and only in a fingerprint\'s shape',
    WPCPM_Settings::drawn_from( array( 'mentor_lapse_days' => str_repeat( 'a', 32 ), 'no_such_setting' => str_repeat( 'b', 32 ), 'mentor_notify' => 'not-a-print', 'auto_sync' => array( 'x' ) ) ),
    array( 'mentor_lapse_days' => str_repeat( 'a', 32 ) ) );

store_settings( array_merge( $defaults, array( 'api_token' => 'patEXAMPLE0000000000002' ) ) );
$connection_drawn = drawn_post( 'connection' );
$token_mask       = WPCPM_Settings::masked_token();
store_settings( array_merge( $defaults, array( 'api_token' => 'patEXAMPLE0000000000003' ) ) );
press_tab( 'connection', array( 'api_token' => $token_mask, 'base_id' => (string) $defaults['base_id'], WPCPM_Settings::FIELD_DRAWN => $connection_drawn ) );
ck( 'a token rotated elsewhere since is kept by a Save that posts its mask, with no warning', array( WPCPM_Settings::get()['api_token'], WPCPM_Settings::last_kept() ), array( 'patEXAMPLE0000000000003', array() ) );
store_settings( $defaults );
unset( $GLOBALS['signed_in'] );

echo "\n=== What a Save did not write is marked at its field (1.123.58) ===\n";

// Each scenario is a signed-in person of its own: `WPCPM_Flash::take()` memoizes per request.
$GLOBALS['signed_in'] = 71;
$link_said            = 'Give a link that starts with https://. The link saved before was kept.';
$link_label           = "Mentors' course invitation link";

store_settings( array_merge( $people_page, array( 'mentor_course_link' => 'https://learn.example.test/course/two/' ) ) );
press_tab( 'people', array_merge( $as_drawn, array( 'mentor_course_link' => 'http://learn.example.test/plain/' ) ) );
$refused_tab = next_request( static function () { return draw_settings( 'people' ); } );

ck( 'a refused setting\'s row is drawn again from the typing, marked aria-invalid, with its sentence beside it',
    array(
        1 === preg_match( '#<input type="url" id="wpcpm-mentor_course_link" name="mentor_course_link" value="http://learn\.example\.test/plain/" class="regular-text" aria-invalid="true" aria-describedby="wpcpm-mentor_course_link-problem" autocomplete="off" />#', $refused_tab ),
        false !== strpos( $refused_tab, 'autocomplete="off" /><p class="wpcpm-field__problem" id="wpcpm-mentor_course_link-problem">' . $link_said . '</p>' ),
        false !== strpos( $refused_tab, 'value="https://learn.example.test/course/two/"' ),
    ),
    array( true, true, false ) );

$summary = WPCPM_Form_Errors::summary(
	array( 'mentor_course_link' => $link_said ),
	array( 'mentor_course_link' => array( 'id' => 'wpcpm-mentor_course_link', 'label' => $link_label ) ),
	array( 'class' => 'notice notice-error inline' )
);

ck( 'the tab opens with the summary, linking the refused setting by its label, and the outcome notice is the warning',
    array(
        false !== strpos( $summary, '<a href="#wpcpm-mentor_course_link">' . htmlspecialchars( $link_label, ENT_QUOTES ) . '</a>' ),
        false !== strpos( $refused_tab, $summary ),
        strpos( $refused_tab, $summary ) < strpos( $refused_tab, '<h2>' ),
        false !== strpos( $refused_tab, '<div class="notice notice-warning is-dismissible"><p>The settings marked below were not saved. Everything else was saved.</p></div>' ),
        strpos( $refused_tab, 'notice-warning is-dismissible' ) < strpos( $refused_tab, $summary ),
    ),
    array( true, true, true, true, true ) );
// WordPress's common.js moves every .notice under the page's heading on DOM ready, and a moved summary
// loses the focus forms.js gave it; core leaves .notice.inline where it is (1.123.58, trial T8).
ck( 'the admin summary\'s classes include inline, so it stays in the form and keeps its focus',
    array( WPCPM_Form_Errors::ADMIN_CLASS, 1 === preg_match( '#<div class="wpcpm-errors notice notice-error inline" role="alert" tabindex="-1">#', $refused_tab ) ),
    array( 'notice notice-error inline', true ) );

$GLOBALS['signed_in'] = 72;
ck( 'and the next page shows none of it',
    array( false !== strpos( draw_settings( 'people' ), 'wpcpm-field__problem' ), false !== strpos( draw_settings( 'people' ), 'wpcpm-errors' ) ),
    array( false, false ) );

// A kept setting: the conflict case of the section above.
$GLOBALS['signed_in'] = 73;
store_settings( array_merge( $people_page, array( 'mentor_course_link' => 'https://learn.example.test/course/two/' ) ) );
press_tab( 'people', array_merge( $as_drawn, array( 'mentor_course_link' => 'https://learn.example.test/course/three/' ) ) );
$kept_tab    = next_request( static function () { return draw_settings( 'people' ); } );
$kept_said   = 'Changed elsewhere after this page was opened, so the value saved then is shown and yours was not saved. Check it, and save again if yours should win.';
$kept_report = WPCPM_Form_Errors::summary(
	array( 'mentor_course_link' => $kept_said ),
	array( 'mentor_course_link' => array( 'id' => 'wpcpm-mentor_course_link', 'label' => $link_label ) ),
	array( 'class' => 'notice notice-warning inline', 'heading' => 'One setting changed since you opened this page' )
);

ck( 'a kept setting is named in a warning above the tab and marked at its field',
    array(
        false !== strpos( $kept_tab, $kept_report ),
        false !== strpos( $kept_tab, '<p class="wpcpm-field__problem" id="wpcpm-mentor_course_link-problem">' . $kept_said . '</p>' ),
        false !== strpos( $kept_tab, 'name="mentor_course_link" value="https://learn.example.test/course/two/"' ),
        false !== strpos( $kept_tab, '<div class="notice notice-success is-dismissible">' ),
        false !== strpos( $kept_report, 'notice notice-warning' ),
    ),
    array( true, true, true, true, true ) );

// What a Save left for a page that was never drawn is gone after the next Save of the scope.
$GLOBALS['signed_in'] = 81;
store_settings( array_merge( $people_page, array( 'mentor_course_link' => 'https://learn.example.test/course/two/' ) ) );
press_tab( 'people', array_merge( $as_drawn, array( 'mentor_course_link' => 'http://learn.example.test/plain/' ) ) );
$left = $GLOBALS['umeta'][81][ WPCPM_Flash::META ] ?? array();
$GLOBALS['umeta'][82] = array( WPCPM_Flash::META => $left );
$GLOBALS['signed_in'] = 82;
press_tab( 'people', array_merge( $as_drawn, array( 'mentor_course_link' => 'https://learn.example.test/course/two/', 'mentor_lapse_days' => '120' ) ) );
$after_save = $GLOBALS['umeta'][82][ WPCPM_Flash::META ] ?? array();
$later_page = next_request( static function () { return draw_settings( 'people' ); } );

ck( 'a refusal kept and never drawn is not drawn after a later successful Save of the scope: the entry is gone and the page shows no old typing',
    array(
        isset( $left[ WPCPM_Flash::KEPT_CHANNEL . WPCPM_Settings_Screen::kept_form( 'people' ) ] ),
        isset( $after_save[ WPCPM_Flash::KEPT_CHANNEL . WPCPM_Settings_Screen::kept_form( 'people' ) ] ),
        false !== strpos( $later_page, 'wpcpm-errors' ),
        false !== strpos( $later_page, 'http://learn.example.test/plain/' ),
    ),
    array( true, false, false, false ) );

$GLOBALS['signed_in'] = 83;
store_settings( array_merge( $people_page, array( 'mentor_course_link' => 'https://learn.example.test/course/two/' ) ) );
press_tab( 'people', array_merge( $as_drawn, array( 'mentor_course_link' => 'https://learn.example.test/course/three/' ) ) );
$conflict_meta        = $GLOBALS['umeta'][83][ WPCPM_Flash::META ] ?? array();
$GLOBALS['umeta'][84] = array( WPCPM_Flash::META => $conflict_meta );
$GLOBALS['signed_in'] = 84;
press_tab( 'people', $as_drawn );
$clean_meta = $GLOBALS['umeta'][84][ WPCPM_Flash::META ] ?? array();

ck( 'a Save with no conflict leaves no settings-kept warning for the next form, whichever tab or tool it is',
    array( isset( $conflict_meta[ WPCPM_Settings_Screen::kept_channel( 'people' ) ] ), isset( $clean_meta[ WPCPM_Settings_Screen::kept_channel( 'people' ) ] ), false !== strpos( next_request( static function () { return draw_settings( 'institutions' ); } ), 'wpcpm-errors' ) ),
    array( true, false, false ) );

// The warning waits on a channel of the tab's own (the fix wave of 1.123.58): a conflict on People
// whose page was never drawn is not printed on Institutions, where none of its fields is drawn, and
// waits for the People tab, which names it at its field.
$GLOBALS['signed_in'] = 85;
store_settings( array_merge( $people_page, array( 'mentor_course_link' => 'https://learn.example.test/course/two/' ) ) );
press_tab( 'people', array_merge( $as_drawn, array( 'mentor_course_link' => 'https://learn.example.test/course/three/' ) ) );
$other_tab = next_request( static function () { return draw_settings( 'institutions' ); } );
$own_tab   = next_request( static function () { return draw_settings( 'people' ); } );

ck( 'a conflict on one tab warns on that tab only, and not on another',
    array( false !== strpos( $other_tab, 'changed since you opened this page' ), false !== strpos( $own_tab, $kept_report ) ),
    array( false, true ) );

// And a Save of another tab before the People page is drawn leaves the People tab's warning waiting.
$GLOBALS['signed_in'] = 86;
store_settings( array_merge( $people_page, array( 'mentor_course_link' => 'https://learn.example.test/course/two/' ) ) );
press_tab( 'people', array_merge( $as_drawn, array( 'mentor_course_link' => 'https://learn.example.test/course/three/' ) ) );
press_tab( 'institutions', array() );
$after_other_save = $GLOBALS['umeta'][86][ WPCPM_Flash::META ] ?? array();
$own_tab          = next_request( static function () { return draw_settings( 'people' ); } );

ck( 'a Save on one tab leaves another tab\'s pending warning',
    array( isset( $after_other_save[ WPCPM_Settings_Screen::kept_channel( 'people' ) ] ), false !== strpos( $own_tab, $kept_report ) ),
    array( true, true ) );

// The box above each Who is mailed list.
$GLOBALS['signed_in'] = 74;
store_settings( array_merge( $defaults, array( 'agreement_notify' => '', 'report_notify' => 'pat@program.example' ) ) );
$boxes_tab = draw_settings( 'institutions' );
$box_label = 'Mail every Administrator account instead of the people below';

ck( 'each Who is mailed row draws the box above its list, ticked while the stored list is empty and not otherwise',
    array(
        false !== strpos( $boxes_tab, '<input type="checkbox" name="agreement_notify_everyone" value="1" checked="checked"' ),
        false !== strpos( $boxes_tab, '<input type="checkbox" name="report_notify_everyone" value="1" />' ),
        false !== strpos( $boxes_tab, 'name="report_notify_everyone" value="1" checked' ),
        2 === substr_count( $boxes_tab, $box_label ),
        strpos( $boxes_tab, 'name="agreement_notify_everyone"' ) < strpos( $boxes_tab, 'name="agreement_notify"' ),
        strpos( $boxes_tab, 'name="report_notify_everyone"' ) < strpos( $boxes_tab, 'name="report_notify"' ),
    ),
    array( true, true, false, true, true, true ) );

$GLOBALS['signed_in'] = 75;
store_settings( array_merge( $defaults, array( 'mentor_notify' => 'ida@example.test', 'sponsor_notify' => '' ) ) );
ck( 'and so do the Sponsors and Students and mentors tabs, for the lists they hold',
    array(
        false !== strpos( draw_settings( 'people' ), '<input type="checkbox" name="mentor_notify_everyone" value="1" />' ),
        false !== strpos( draw_settings( 'sponsors' ), '<input type="checkbox" name="sponsor_notify_everyone" value="1" checked="checked"' ),
    ),
    array( true, true ) );

// A reviewer list refused draws its typing back, the bad entries named.
$GLOBALS['signed_in'] = 76;
$choices_cache = new ReflectionProperty( 'WPCPM_Settings_Choices', 'read' );

if ( PHP_VERSION_ID < 80100 ) {
	$choices_cache->setAccessible( true );
}

$choices_were = $choices_cache->getValue();
$choices_cache->setValue( null, array_merge( (array) $choices_were, array( 'managers' => array( 'Administrators' => array( 'ana@program.example' => 'Ana', 'pat@program.example' => 'Pat' ) ) ) ) );

store_settings( array_merge( $defaults, array( 'agreement_notify' => 'pat@program.example' ) ) );
$institutions_as_drawn = array();

foreach ( $scopes['institutions'] as $key ) {
	if ( is_bool( $defaults[ $key ] ) ) {
		continue;
	}

	$institutions_as_drawn[ $key ] = is_array( $defaults[ $key ] ) ? implode( "\n", $defaults[ $key ] ) : (string) $defaults[ $key ];
}

foreach ( $scopes['institutions'] as $key ) {
	if ( is_bool( $defaults[ $key ] ) && ! empty( $defaults[ $key ] ) ) {
		$institutions_as_drawn[ $key ] = '1';
	}
}

$institutions_as_drawn[ WPCPM_Settings::FIELD_DRAWN ] = drawn_post( 'institutions' );
$institutions_as_drawn['agreement_notify']            = array( 'ana@program.example', 'typo@, also-wrong' );
// The other list is empty as stored, so its box was drawn ticked and posts as ticked.
$institutions_as_drawn['report_notify' . WPCPM_Settings::EVERYONE_SUFFIX] = '1';
press_tab( 'institutions', $institutions_as_drawn );
$reviewers_said = '"typo@", "also-wrong" are not email addresses, so the list was not saved. Correct them or remove them, then save again.';
$reviewers_tab  = next_request( static function () { return draw_settings( 'institutions' ); } );
$choices_cache->setValue( null, $choices_were );

ck( 'a reviewer list refused draws its typing back on the Other addresses line, the bad entries named',
    array(
        WPCPM_Settings::get()['agreement_notify'],
        WPCPM_Settings::last_refused(),
        1 === preg_match( '#<input type="checkbox" name="agreement_notify\[\]" value="ana@program\.example" checked=\'checked\' />#', $reviewers_tab ),
        1 === preg_match( '#<input type="checkbox" name="agreement_notify\[\]" value="pat@program\.example" />#', $reviewers_tab ),
        1 === preg_match( '#<input type="text" id="wpcpm-agreement_notify-other" name="agreement_notify\[\]" value="typo@, also-wrong" class="regular-text" placeholder="[^"]*" autocomplete="off" aria-invalid="true" aria-describedby="wpcpm-agreement_notify-other-problem" />#', $reviewers_tab ),
        false !== strpos( $reviewers_tab, '<p class="wpcpm-field__problem" id="wpcpm-agreement_notify-other-problem">' . htmlspecialchars( $reviewers_said, ENT_QUOTES ) . '</p>' ),
        false !== strpos( $reviewers_tab, '<a href="#wpcpm-agreement_notify-other">Who is emailed about institutions</a>' ),
    ),
    array( 'pat@program.example', array( 'agreement_notify' => $reviewers_said ), true, true, true, true, true ) );

unset( $GLOBALS['signed_in'] );
store_settings( $defaults );

echo "\n=== Writing some settings and leaving the rest: patch() ===\n";

// The handbook's migration moves a site off a retired model or provider on `init`, one setting at a
// time. Through save() with no scope it took the single form's rules and wrote the four leaving rules
// and six switches from its one-setting input: the landing pages, the invitation emails, the sync and
// the weekly check went off, and each leaving rule went to its fallback answer. patch() writes the
// settings it is given, each by the rule save() applies to it, and leaves every other one as stored.
store_settings( $other_answers );
$GLOBALS['opts'][ WPCPM_Settings::OPT_VERSION ] = 2;
$synced_then                                    = count( WPCPM_Mentor_Checker_Runner::$synced );
$compiled_then                                  = WPCPM_Track_Store::$compiled;
$patched                                        = WPCPM_Settings::patch( array( 'handbook_model' => 'gemini-2.5-flash' ) );

ck( 'patch() of one setting writes that setting alone: the four leaving rules and the six switches stay as stored, and so does everything else',
    array( settings_changed_since( $other_answers ), array_intersect_key( WPCPM_Settings::get(), $ten ), $patched['handbook_model'] ),
    array( array( 'handbook_model' ), array_intersect_key( $other_answers, $ten ), 'gemini-2.5-flash' ) );

ck( 'and, touching neither status list nor the checker, stamps no version, reschedules nothing and compiles nothing',
    array( get_option( WPCPM_Settings::OPT_VERSION ), count( WPCPM_Mentor_Checker_Runner::$synced ) - $synced_then, WPCPM_Track_Store::$compiled - $compiled_then ),
    array( 2, 0, 0 ) );

store_settings( array_merge( $defaults, array( 'api_token' => 'patKEEPME0000000000' ) ) );
$patched = WPCPM_Settings::patch(
	array(
		'logo_max_kb'       => '999999',
		'handbook_limit'    => '9999',
		'agreement_notify'  => 'A@Example.org, not-an-address a@example.org',
		'api_token'         => '',
		'on_inactive'       => 'delete',
	)
);

ck( 'each setting patched is held to save()\'s rule for it: clamped, refused, cleaned, a blank token left alone, an unknown answer read as the fallback',
    array( $patched['logo_max_kb'], $patched['handbook_limit'], $patched['agreement_notify'], $patched['api_token'], $patched['on_inactive'], array_keys( WPCPM_Settings::last_refused() ) ),
    array( 8192, 200, '', 'patKEEPME0000000000', 'revoke', array( 'agreement_notify' ) ) );

// The word remove takes the token away once the site keeps both records, and only then.
$removals = array();
foreach ( array( array( true, true ), array( true, false ), array( false, true ), array( false, false ) ) as $on ) {
	store_settings( array_merge( $defaults, array( 'api_token' => 'patKEEPME0000000000', 'people_on_site' => $on[0], 'institutions_on_site' => $on[1] ) ) );
	$removals[] = WPCPM_Settings::patch( array( 'api_token' => ' Remove ' ) )['api_token'];
}
ck( 'typing remove clears the token once the site keeps both records; with a record still in Airtable the token stays exactly as it was, and the word is never stored as one',
	$removals, array( '', 'patKEEPME0000000000', 'patKEEPME0000000000', 'patKEEPME0000000000' ) );
$cleaned = array();
foreach ( array( array( true, true ), array( false, false ) ) as $on ) {
	foreach ( array( '<b></b>', '<i> </i>' ) as $nothing ) {
		store_settings( array_merge( $defaults, array( 'api_token' => 'patKEEPME0000000000', 'people_on_site' => $on[0], 'institutions_on_site' => $on[1] ) ) );
		$cleaned[] = WPCPM_Settings::patch( array( 'api_token' => $nothing ) )['api_token'];
	}
}
ck( 'a value that cleans to nothing is no token and leaves the stored one alone, in either state', array_unique( $cleaned ), array( 'patKEEPME0000000000' ) );
// The second review of 28 Dec 2026 (B): the word and the mask are told by the cleaned value too, which is the one
// that would be stored. Tags around either are gone once it is cleaned.
$words  = array();
$masked = array();
foreach ( array( 'both' => array( true, true ), 'people' => array( true, false ), 'institutions' => array( false, true ), 'neither' => array( false, false ) ) as $state => $on ) {
	foreach ( array( '<b>remove</b>', 'remove<br>', '<i>Remove</i>' ) as $word ) {
		store_settings( array_merge( $defaults, array( 'api_token' => 'patKEEPME0000000000', 'people_on_site' => $on[0], 'institutions_on_site' => $on[1] ) ) );
		$words[ $state ][] = WPCPM_Settings::patch( array( 'api_token' => $word ) )['api_token'];
	}
	store_settings( array_merge( $defaults, array( 'api_token' => 'patKEEPME0000000000', 'people_on_site' => $on[0], 'institutions_on_site' => $on[1] ) ) );
	$masked[ $state ] = WPCPM_Settings::patch( array( 'api_token' => '<i>' . WPCPM_Settings::masked_token() . '</i>' ) )['api_token'];
}
ck( 'B: a value that only cleans to the word is the word: it clears the token once the site keeps both records, leaves it as it was in the other three states, and is stored in none',
	$words,
	array(
		'both'         => array( '', '', '' ),
		'people'       => array( 'patKEEPME0000000000', 'patKEEPME0000000000', 'patKEEPME0000000000' ),
		'institutions' => array( 'patKEEPME0000000000', 'patKEEPME0000000000', 'patKEEPME0000000000' ),
		'neither'      => array( 'patKEEPME0000000000', 'patKEEPME0000000000', 'patKEEPME0000000000' ),
	) );
ck( 'B: a value that is the mask once it is cleaned stores nothing, in any state', $masked, array_fill_keys( array( 'both', 'people', 'institutions', 'neither' ), 'patKEEPME0000000000' ) );

// The same for the schema token, the second field of the same secret: found by the implementer of the fixes above.
$schema_got = array();
foreach ( array( '<b>remove</b>', 'remove<br>', '<i>' . 'MASK' . '</i>', '<b></b>' ) as $typed ) {
	$GLOBALS['opts'] = array( WPCPM_Settings::OPT_NAME => array( 'schema_token' => 'patKEEPME0000000000' ) );
	$typed           = str_replace( 'MASK', WPCPM_Settings::masked_schema_token(), $typed );
	$schema_got[]    = WPCPM_Settings::save( array( 'schema_token' => $typed ) )['schema_token'];
}
ck( 'B: the schema token too: a value that only cleans to the word clears it, and one that cleans to the mask or to nothing leaves it as it was',
	$schema_got, array( '', '', 'patKEEPME0000000000', 'patKEEPME0000000000' ) );
store_settings( array_merge( $defaults, array( 'api_token' => 'patKEEPME0000000000', 'people_on_site' => true, 'institutions_on_site' => true ) ) );
ck( 'and there a blank token field still leaves it alone', WPCPM_Settings::patch( array( 'api_token' => '' ) )['api_token'], 'patKEEPME0000000000' );

store_settings( $defaults );
WPCPM_Settings::patch( array( 'mentor_status' => '' ) );
$patched_blank = array( WPCPM_Settings::get()['mentor_status'], $GLOBALS['umeta'][1][ WPCPM_Flash::META ]['settings-defaults'] ?? null );

store_settings( array_merge( $defaults, array( 'student_statuses' => array() ) ) );
WPCPM_Settings::patch( array( 'handbook_model' => 'gemini-2.5-flash' ) );

ck( 'a setting that cannot be blank is put back with its notice when it is patched blank, and a blank stored in one not patched is left, with no notice',
    array( $patched_blank, WPCPM_Settings::get()['student_statuses'], $GLOBALS['umeta'][1][ WPCPM_Flash::META ]['settings-defaults'] ?? null ),
    array( array( $defaults['mentor_status'], array( 'mentor_status' ) ), array(), null ) );

store_settings( $defaults );
$GLOBALS['opts'][ WPCPM_Settings::OPT_VERSION ] = 2;
WPCPM_Settings::patch( array( 'past_statuses' => array( 'Graduate', 'Withdrawn' ) ) );
$version_after_past = get_option( WPCPM_Settings::OPT_VERSION );
WPCPM_Settings::patch( array( 'student_statuses' => array( 'In Sensei' ) ) );

ck( 'the settings version is stamped only by a patch of Currently mentoring, the list the version vouches for',
    array( $version_after_past, get_option( WPCPM_Settings::OPT_VERSION ) ),
    array( 2, WPCPM_Settings::SETTINGS_VERSION ) );

store_settings( $defaults );
$synced_then = count( WPCPM_Mentor_Checker_Runner::$synced );
WPCPM_Settings::patch( array( 'handbook_model' => 'gemini-2.5-flash' ) );
$synced_by_other = count( WPCPM_Mentor_Checker_Runner::$synced ) - $synced_then;
WPCPM_Settings::patch( array( 'checker_cron_enabled' => '1' ) );
$synced_by_switch = count( WPCPM_Mentor_Checker_Runner::$synced ) - $synced_then;
WPCPM_Settings::patch( array( 'checker_cron_enabled' => '1' ) );

ck( 'the weekly check is rescheduled only by a patch that changed one of its settings, with the switch as patched',
    array( $synced_by_other, $synced_by_switch, count( WPCPM_Mentor_Checker_Runner::$synced ) - $synced_then, end( WPCPM_Mentor_Checker_Runner::$synced ) ),
    array( 0, 1, 1, true ) );

store_settings( $defaults );
$compiled_then = WPCPM_Track_Store::$compiled;
WPCPM_Settings::patch( array( 'handbook_model' => 'gemini-2.5-flash' ) );
$compiled_by_other = WPCPM_Track_Store::$compiled - $compiled_then;
WPCPM_Settings::patch( array( 'student_statuses' => $defaults['student_statuses'] ) );
$compiled_by_same = WPCPM_Track_Store::$compiled - $compiled_then;
WPCPM_Settings::patch( array( 'student_statuses' => array_merge( $defaults['student_statuses'], array( 'Writing Track' ) ) ) );
$compiled_by_current = WPCPM_Track_Store::$compiled - $compiled_then;
WPCPM_Settings::patch( array( 'past_statuses' => array( 'Graduate', 'Dropped out', 'Withdrawn' ) ) );

ck( 'the tracks are compiled by a patch only when it changed a status list, the question the handler asks after a save',
    array( $compiled_by_other, $compiled_by_same, $compiled_by_current, WPCPM_Track_Store::$compiled - $compiled_then ),
    array( 0, 0, 1, 2 ) );

// A patch of a status list is asked the two questions the settings handler asks before a save: one
// that would take a live track's status out of Currently mentoring, or put one among the past
// statuses, leaves that list as stored and writes the rest, as a Save does.
store_settings( $defaults );
WPCPM_Settings::add_student_status( 'Mentor Track' );
WPCPM_Tracks::$live = array( 'Mentor Track' => array( 'key' => 'mentor', 'label' => 'Mentor Track', 'source' => 'definition', 'post' => 41 ) );
$held_current       = WPCPM_Settings::get()['student_statuses'];
$compiled_then      = WPCPM_Track_Store::$compiled;
$patch_dropped      = WPCPM_Settings::patch( array( 'student_statuses' => $defaults['student_statuses'], 'handbook_limit' => '35' ) );
$patch_ended        = WPCPM_Settings::patch( array( 'past_statuses' => array_merge( $defaults['past_statuses'], array( 'Mentor Track' ) ), 'logo_max_kb' => '2048' ) );
$compiled_refused   = WPCPM_Track_Store::$compiled - $compiled_then;
$patch_kept         = WPCPM_Settings::patch( array( 'student_statuses' => array_merge( $held_current, array( 'Writing Track' ) ), 'past_statuses' => array_merge( $defaults['past_statuses'], array( 'Withdrawn' ) ) ) );

ck( 'a patch that would take a live track\'s status out of Currently mentoring, or put one among the past statuses, leaves that list as stored and writes the rest, compiling nothing, and a patch neither refuses is written and compiled',
    array( $patch_dropped['student_statuses'], $patch_dropped['handbook_limit'], $patch_ended['past_statuses'], $patch_ended['logo_max_kb'], $compiled_refused, $patch_kept['student_statuses'], $patch_kept['past_statuses'], WPCPM_Track_Store::$compiled - $compiled_then ),
    array( $held_current, 35, $defaults['past_statuses'], 2048, 0, array_merge( $held_current, array( 'Writing Track' ) ), array_merge( $defaults['past_statuses'], array( 'Withdrawn' ) ), 1 ) );

WPCPM_Tracks::$live = array();

$GLOBALS['umeta'] = array();

echo "\n=== The screen is tabs in WordPress's own bar, each tab its own form ===\n";

// The Settings design of 28 September 2026: seven tabs in core's own tab bar, each a form of its own
// with its own Save posting the tab it is, so a save writes that tab's settings and leaves the rest
// as they are; and each of the three tools that keep settings draws them in a Settings section on its
// own screen, one form posting the tool's scope to the same handler. Drawn through the real screen
// and the real tools, and read back the way a browser would post each form.

/**
 * The settings screen as a manager opening it at this tab sees it.
 *
 * @param string|null $tab The `tab` query argument, or null for an address that names none.
 * @return string The screen's markup.
 */
function draw_settings( $tab ) {
	$_GET = null === $tab ? array() : array( 'tab' => $tab );

	ob_start();
	( new WPCPM_Settings_Screen() )->render_settings();
	$html = (string) ob_get_clean();

	$_GET = array();

	return $html;
}

/**
 * A tool's Settings section, as its screen draws it.
 *
 * @param string $id The tool's ID.
 * @return string The section's markup, or '' when the tool draws none.
 */
function draw_tool_settings( $id ) {
	$tool = WPCPM_Tools::get( $id );

	if ( null === $tool || ! method_exists( $tool, 'render_settings' ) ) {
		return '';
	}

	ob_start();
	$tool->render_settings();

	return (string) ob_get_clean();
}

/**
 * A tool's whole screen, as a manager opening it sees it.
 *
 * @param string $id  The tool's ID.
 * @param array  $get The query arguments.
 * @return string The screen's markup.
 */
function draw_tool_screen( $id, array $get = array() ) {
	$_GET = $get;

	ob_start();
	WPCPM_Tools::get( $id )->render_admin_page();
	$html = (string) ob_get_clean();

	$_GET = array();

	return $html;
}

/**
 * The tabs the screen's bar draws, in its order: core's newer bar, a navigation region named for
 * a screen reader, holding plain links.
 *
 * @param string $html The screen.
 * @return array[]|null Each tab's address, its label, whether its class marks it as the tab shown,
 *                      and whether it says so to a screen reader; null when there is no bar.
 */
function tab_bar_of( $html ) {
	if ( ! preg_match( '#<nav class="nav-tab-wrapper wp-clearfix" aria-label="Secondary menu">(.*?)</nav>#s', $html, $bar ) ) {
		return null;
	}

	preg_match_all( '#<a href="([^"]*)" class="nav-tab( nav-tab-active)?"( aria-current="page")?>([^<]*)</a>#', $bar[1], $links, PREG_SET_ORDER );

	$tabs = array();

	foreach ( $links as $link ) {
		$tabs[] = array( $link[1], $link[4], '' !== $link[2], '' !== $link[3] );
	}

	return $tabs;
}

/**
 * The forms the screen draws, each as a browser would post it.
 *
 * @param string $html The screen.
 * @return array[] Each form's opening tag and markup, the tab it names (null for none), the settings
 *                 it posts (sorted, a list's `[]` dropped, the nonce and the drawn list left out),
 *                 whether it carries the settings nonce, and how many Save buttons it has.
 */
function forms_of( $html ) {
	preg_match_all( '#<form\b([^>]*)>(.*?)</form>#s', $html, $found, PREG_SET_ORDER );

	$plumbing = array( WPCPM_Settings_Screen::SETTINGS_NONCE, '_wp_http_referer', 'wpcpm_tab', 'submit', WPCPM_Settings::FIELD_DRAWN_STATUSES );
	$forms    = array();

	foreach ( $found as $form ) {
		preg_match_all( '#<(?:input|select|textarea)\b[^>]*?\bname="([^"]+)"#', $form[2], $names );

		$fields = array();

		foreach ( $names[1] as $name ) {
			// The fingerprints of what the form was drawn with (1.123.58) and the boxes above the Who is
			// mailed lists are plumbing, as the nonce is: no setting is stored under either.
			if ( 0 === strpos( $name, WPCPM_Settings::FIELD_DRAWN . '[' ) || substr( $name, -strlen( WPCPM_Settings::EVERYONE_SUFFIX ) ) === WPCPM_Settings::EVERYONE_SUFFIX ) {
				continue;
			}

			// A nested name posts its setting's own key first: institution_areas[regions][europe].
			$name = preg_replace( '/\[.*$/', '', $name );

			if ( ! in_array( $name, $plumbing, true ) ) {
				$fields[ $name ] = true;
			}
		}

		$fields = array_keys( $fields );
		sort( $fields );

		$forms[] = array(
			'open'   => $form[1],
			'body'   => $form[2],
			'tab'    => preg_match( '#<input type="hidden" name="wpcpm_tab" value="([^"]*)" />#', $form[2], $tab ) ? $tab[1] : null,
			'fields' => $fields,
			'nonce'  => false !== strpos( $form[2], 'name="' . WPCPM_Settings_Screen::SETTINGS_NONCE . '"' ),
			'saves'  => preg_match_all( '#<input type="submit"[^>]*value="Save settings"#', $form[2] ),
		);
	}

	return $forms;
}

/**
 * The sections the screen draws: each heading, its intro, and whether a form table of rows follows.
 *
 * @param string $html The screen.
 * @return array[] Each: the heading, the intro's words before its link, where the link goes, the
 *                 link's own words, what it adds for a screen reader, and whether the rows follow in
 *                 a form table.
 */
function sections_of( $html ) {
	$html = preg_replace( '#<nav class="nav-tab-wrapper[^"]*"[^>]*>.*?</nav>#s', '', $html );

	preg_match_all( '#<h2>([^<]*)</h2>(\s*<p class="description wpcpm-settings__intro">(.*?)</p>)?(\s*<table class="form-table" role="presentation">)?#s', $html, $found, PREG_SET_ORDER );

	$sections = array();

	foreach ( $found as $section ) {
		$intro = isset( $section[3] ) ? $section[3] : '';
		$link  = preg_match( '#^(.*?) <a href="([^"]*)" target="_blank" rel="noopener noreferrer">([^<]*)<span class="screen-reader-text"> ([^<]*)</span></a>$#s', $intro, $parts ) ? $parts : array( '', $intro, '', '', '' );

		$sections[] = array(
			'heading' => $section[1],
			'intro'   => $link[1],
			'href'    => $link[2],
			'link'    => $link[3],
			'hidden'  => html_entity_decode( $link[4], ENT_QUOTES ),
			'rows'    => isset( $section[4] ) && '' !== $section[4],
		);
	}

	return $sections;
}

/**
 * The value a field is drawn with: an input's value, or a textarea's text.
 *
 * @param string $html The screen.
 * @param string $name The field's name.
 * @return string|null Null when the screen draws no such field.
 */
function drawn_value( $html, $name ) {
	$quoted = preg_quote( $name, '#' );

	if ( preg_match( '#<textarea\b[^>]*\bname="' . $quoted . '"[^>]*>(.*?)</textarea>#s', $html, $m ) ) {
		return html_entity_decode( $m[1], ENT_QUOTES );
	}

	if ( preg_match( '#<input\b[^>]*\bname="' . $quoted . '"[^>]*\bvalue="([^"]*)"#', $html, $m ) ) {
		return html_entity_decode( $m[1], ENT_QUOTES );
	}

	return null;
}

$want_tabs = array(
	'connection'   => 'Connection',
	'people'       => 'Students and mentors',
	'institutions' => 'Institutions',
	'sponsors'     => 'Sponsors',
	'security'     => 'Security',
	'mail'         => 'Mail',
	'advanced'     => 'Advanced',
);
$saving        = array( 'connection', 'people', 'institutions', 'sponsors', 'security', 'advanced' );
$settings_home = 'https://example.test/wp-admin/admin.php?page=wpcpm-settings';

// The four tools that keep settings, each by its ID, its scope and the address of its Settings
// section: its screen, or for the Emails tool the Signature and footer tab, where the footer that
// names its contact address is.
$keeping = array(
	'mentor-status-checker' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-mentor-status-checker',
	'duplicate-finder'      => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-duplicate-finder',
	'handbook'              => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-handbook',
	'emails'                => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-emails&tab=footer',
);

ck( 'the screen has the design\'s seven tabs in its order, and no tab for the tools, whose settings are on their own screens',
    method_exists( 'WPCPM_Settings_Screen', 'settings_tabs' ) ? WPCPM_Settings_Screen::settings_tabs() : null,
    $want_tabs );

ck( 'each tab has an address of its own, and the screen\'s own address names none',
    array( WPCPM_Settings_Screen::settings_url(), WPCPM_Settings_Screen::settings_url( 'sponsors' ), WPCPM_Settings_Screen::settings_url( 'advanced' ) ),
    array( $settings_home, $settings_home . '&tab=sponsors', $settings_home . '&tab=advanced' ) );

store_settings( $defaults );

$drawn_bars = array();
$want_bars  = array();

foreach ( array_keys( $want_tabs ) as $shown ) {
	$drawn_bars[ $shown ] = tab_bar_of( draw_settings( $shown ) );
	$want_bars[ $shown ]  = array();

	foreach ( $want_tabs as $slug => $label ) {
		$want_bars[ $shown ][] = array( $settings_home . '&tab=' . $slug, $label, $slug === $shown, $slug === $shown );
	}
}

ck( 'the bar is WordPress\'s own, every tab in order at its address, and the tab shown marked as the one shown, to the eye and to a screen reader, and no other',
    $drawn_bars, $want_bars );

// Core's newer bars are a navigation region, not a heading: a heading around the links made the seven
// tabs one heading to anybody moving through the screen by its headings.
$bar_screen = draw_settings( 'people' );

ck( 'and it is a navigation region, as core\'s newer bars are, the screen\'s one bar, and no heading holds it',
    array( substr_count( $bar_screen, '<nav class="nav-tab-wrapper wp-clearfix" aria-label="Secondary menu">' ), substr_count( $bar_screen, 'nav-tab-wrapper' ), preg_match( '#<h[1-6][^>]*nav-tab-wrapper#', $bar_screen ) ),
    array( 1, 1, 0 ) );

// A tab the bar holds but the screen draws no sections for, which only a tab added to the bar and to
// the scopes without its sections here could be, draws no form: its Save would post the tab's scope
// with none of its switches, and the save reads a switch it does not receive as off.
$sectionless = null;

if ( method_exists( 'WPCPM_Settings_Screen', 'render_tab_form' ) ) {
	$tab_form = new ReflectionMethod( 'WPCPM_Settings_Screen', 'render_tab_form' );

	if ( PHP_VERSION_ID < 80100 ) {
		$tab_form->setAccessible( true );
	}

	ob_start();
	$tab_form->invoke( new WPCPM_Settings_Screen(), 'no-such-tab', $defaults );
	$sectionless = (string) ob_get_clean();
}

ck( 'a tab with no sections to draw draws no form, no field and no Save, and says so, rather than another tab\'s sections under its name',
    null === $sectionless ? null : array( substr_count( $sectionless, '<form' ), preg_match( '#\sname="#', $sectionless ), substr_count( $sectionless, 'Save settings' ), html_entity_decode( strip_tags( $sectionless ), ENT_QUOTES ) ),
    array( 0, 0, 0, 'This tab has nothing to show yet, so it has nothing to save.' ) );

$fallbacks = array();

foreach ( array( 'none' => null, 'empty' => '', 'unknown' => 'no-such-tab', 'a tool\'s scope' => 'tool:handbook', 'the Tools tab, which is gone' => 'tools' ) as $case => $asked ) {
	$html  = draw_settings( $asked );
	$shown = array();

	foreach ( (array) tab_bar_of( $html ) as $tab ) {
		if ( $tab[2] ) {
			$shown[] = $tab[1];
		}
	}

	$fallbacks[ $case ] = array( $shown, array_column( forms_of( $html ), 'tab' ) );
}

// Connection's own form, then the button that reads the Airtable lists again, a form of its own.
ck( 'an address that names no tab, or one the screen does not have, the Tools tab a bookmark may keep among them, draws Connection',
    $fallbacks,
    array_fill_keys( array( 'none', 'empty', 'unknown', 'a tool\'s scope', 'the Tools tab, which is gone' ), array( array( 'Connection' ), array( 'connection', null ) ) ) );

// A check per tab that saves: one form, holding exactly the settings a save of that tab writes. A
// field missing from it would be a setting its Save switches off or leaves unreachable; a field of
// another tab's would be one it posts and throws away.
$on_a_form = array();

foreach ( $saving as $slug ) {
	$own = WPCPM_Settings::scope_keys( $slug );
	sort( $own );

	$drawn = array();

	foreach ( forms_of( draw_settings( $slug ) ) as $form ) {
		$drawn[]   = array( $form['tab'], $form['nonce'], $form['saves'], $form['fields'] );
		$on_a_form = array_merge( $on_a_form, $form['fields'] );
	}

	// The Connection tab has a second form after its own: the button that reads the Airtable lists
	// again, posting its action and nonce to admin-post.php and no setting.
	$want = array( array( $slug, true, 1, $own ) );

	if ( 'connection' === $slug ) {
		$want[] = array( null, false, 0, array( '_wpnonce', 'action' ) );
	}

	ck( sprintf( 'the %s tab is one form, with the nonce and one Save, posting "%s" and holding exactly the %d settings a save of it writes%s', $want_tabs[ $slug ], $slug, count( $own ), 'connection' === $slug ? ', then the form that reads the lists again' : '' ),
	    $drawn,
	    $want );
}

// No tab draws a tool's settings any more, nor does the address of the Tools tab a bookmark may
// keep: each tool that keeps some draws them on its own screen.
$tool_keys = array();

foreach ( array_keys( $keeping ) as $id ) {
	$tool_keys = array_merge( $tool_keys, (array) WPCPM_Settings::scope_keys( 'tool:' . $id ) );
}

$on_tabs = array();

foreach ( array_merge( array_keys( $want_tabs ), array( 'tools' ) ) as $slug ) {
	foreach ( forms_of( draw_settings( $slug ) ) as $form ) {
		$on_tabs = array_merge( $on_tabs, array_intersect( $form['fields'], $tool_keys ), null === $form['tab'] || 0 !== strpos( $form['tab'], 'tool:' ) ? array() : array( $form['tab'] ) );
	}
}

ck( 'no tab of the Settings screen draws a tool\'s settings, or a form posting a tool\'s scope', $on_tabs, array() );

// Each tool's Settings section: its heading, then one form, since a form posts one scope, with the
// nonce and a Save of its own, posting the tool's scope and holding exactly the settings a save of
// that scope writes, which are the settings the tool says it keeps.
$drawn = array();
$want  = array();

foreach ( array_keys( $keeping ) as $id ) {
	$html = draw_tool_settings( $id );
	$tool = WPCPM_Tools::get( $id );
	$own  = WPCPM_Settings::scope_keys( 'tool:' . $id );
	$says = method_exists( $tool, 'settings_keys' ) ? $tool->settings_keys() : array();

	sort( $own );
	sort( $says );

	$forms = array();

	foreach ( forms_of( $html ) as $form ) {
		$forms[]   = array( $form['open'], $form['tab'], $form['nonce'], $form['saves'], $form['fields'] );
		$on_a_form = array_merge( $on_a_form, $form['fields'] );
	}

	preg_match_all( '#<input type="submit"[^>]*\bid="([^"]*)"#', $html, $button_ids );

	$drawn[ $id ] = array(
		substr_count( $html, '<h2 id="settings">Settings</h2>' ),
		method_exists( $tool, 'settings_scope' ) ? $tool->settings_scope() : null,
		$says,
		$forms,
		$button_ids[1],
	);
	// Need help?'s form also posts the AI Mentor persona, which is no setting: it is kept in its own option.
	$fields       = 'handbook' === $id ? array_merge( $own, array( 'tutor_persona' ) ) : $own;
	sort( $fields );
	$want[ $id ]  = array( 1, 'tool:' . $id, $own, array( array( ' method="post" action=""', 'tool:' . $id, true, 1, $fields ) ), array( 'wpcpm-save-' . $id ) );
}

ck( 'each tool that keeps settings draws them in a Settings section: one form, with the nonce and a Save of its own, posting the tool\'s scope and holding exactly the settings it says it keeps, which a save of that scope writes',
    $drawn, $want );

// A tool that keeps no settings, as the Header notices and the Track Builder keep none of these,
// draws no section at all.
$keeps_none = new class() extends WPCPM_Tool {
	public function id() {
		return 'keeps-none';
	}

	public function label() {
		return 'Keeps none';
	}

	public function description() {
		return '';
	}

	public function render_admin_page() {}
};

ob_start();

if ( method_exists( $keeps_none, 'render_settings' ) ) {
	$keeps_none->render_settings();
}

$none_drawn = (string) ob_get_clean();

ck( 'a tool that keeps no settings says so, and draws no Settings section',
    array( method_exists( $keeps_none, 'settings_keys' ) ? $keeps_none->settings_keys() : null, $none_drawn ),
    array( array(), '' ) );

$times_drawn = array_count_values( $on_a_form );
$not_once    = array();

foreach ( array_keys( $defaults ) as $key ) {
	if ( 1 !== ( $times_drawn[ $key ] ?? 0 ) ) {
		$not_once[ $key ] = $times_drawn[ $key ] ?? 0;
	}
}

ck( 'every setting has a control on exactly one form, a tab\'s or a tool\'s Settings section, the ones no screen drew before among them', $not_once, array() );

echo "\n=== Each section's intro links its part of the site's own program manager guide ===\n";

// The sections of each tab, as the design lists them. Each opens with one sentence and a link to its
// part of the program manager guide as this site publishes it: the page at the path
// `administrator-guide`, which holds the guide bin/build-docs.php builds, opened at the id the
// build gives the tab's heading in guide 31. Not the handbook page the Resources section links,
// which has none of these parts.

/**
 * The page the program manager guide is published at, as `get_page_by_path()` answers it.
 *
 * @param string $status The page's status.
 * @return WP_Post
 */
function guide_page( $status ) {
	$page              = new WP_Post();
	$page->ID          = 560;
	$page->post_name   = 'administrator-guide';
	$page->post_status = $status;

	return $page;
}

/**
 * The ids bin/build-docs.php gave one part's headings in the program manager guide, read from the
 * built guide inside that part: from the part's first heading to the next part's.
 *
 * The build numbers a heading that repeats within a guide, so an id is a part's own only when it is
 * read inside the part: a heading added to an earlier part under a name guide 31 also has would take
 * the plain id, and guide 31's would become `-2`. The parts and their order are the build's own
 * list, and each heading of the built guide is held to its part's source, level and words, so a
 * built guide the parts no longer make cannot pass for one they do.
 *
 * @param string $part A file of docs/sections, without its extension.
 * @return array The part's ids, in order, and whether the built guide's headings are its parts'.
 */
function guide_part_ids( $part ) {
	$build = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'bin/docs-guides.php' );
	$built = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'docs/build/administrators.html' );

	preg_match( "/'administrators'\s*=>\s*array\(.*?'parts'\s*=>\s*array\(([^)]*)\)/s", $build, $list );
	preg_match_all( "/'([0-9a-z-]+)'/", isset( $list[1] ) ? $list[1] : '', $parts );
	preg_match_all( '#<h([2-4]) class="wp-block-heading(?: wpcpm-guide-ref)?" id="([a-z0-9-]+)">(.*?)</h\1>#s', $built, $headings, PREG_SET_ORDER );

	$ids     = array();
	$at      = 0;
	$matched = in_array( $part, $parts[1], true );

	foreach ( $parts[1] as $name ) {
		preg_match_all( '/^(#{2,4}) (.+)$/m', (string) file_get_contents( WPCPM_PLUGIN_DIR . 'docs/sections/' . $name . '.md' ), $source, PREG_SET_ORDER );

		foreach ( $source as $heading ) {
			$made  = isset( $headings[ $at ] ) ? $headings[ $at ] : null;
			$words = str_replace( array( '**', '*', '`' ), '', preg_replace( '/\[([^\]]+)\]\([^)]*\)/', '$1', rtrim( $heading[2] ) ) );

			if ( null === $made || strlen( $heading[1] ) !== (int) $made[1] || html_entity_decode( strip_tags( $made[3] ), ENT_QUOTES ) !== $words ) {
				$matched = false;
			}

			if ( $name === $part && null !== $made ) {
				$ids[] = $made[2];
			}

			++$at;
		}
	}

	return array( $ids, $matched && count( $headings ) === $at );
}

list( $part_31, $lined_up ) = guide_part_ids( '31-admin-settings' );

// The sentinel is an id the built guide has in another part: guide 32's heading for Need help?, the
// part right after guide 31's. A reading that let another part's ids into guide 31's list would hold
// it, and an intro anchor pointing into guide 32 would pass; the id has to be in the built guide for
// its absence from the list to prove anything.
$built_guide = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'docs/build/administrators.html' );

// The guide has no part on the Connection tab: it describes the site that keeps its own records, where the bar does
// not list that tab, so its id is not among them either.
ck( 'the built guide is its parts, heading for heading, in the build\'s order, so the ids of guide 31\'s own part can be read from it, a tab\'s among them, and neither the Connection tab\'s nor another part\'s id is',
    array( $lined_up, count( $part_31 ), in_array( 'the-students-and-mentors-tab', $part_31, true ), in_array( 'the-connection-tab', $part_31, true ), 1 === substr_count( $built_guide, ' id="need-help"' ), in_array( 'need-help', $part_31, true ) ),
    array( true, 7, true, false, true, false ) );

$GLOBALS['pages'] = array( 'administrator-guide' => guide_page( 'publish' ) );
$guide_home       = 'https://example.test/administrator-guide/';

// Each tab's sections, as the design lists them, each with the id of its tab's heading in guide 31,
// which covers the sections of the tab together.
$design_sections = array(
	'connection'   => array(
		'Airtable' => 'the-connection-tab',
		'Tables'   => 'the-connection-tab',
	),
	'people'       => array(
		'Who is on the program' => 'the-students-and-mentors-tab',
		'When someone leaves'   => 'the-students-and-mentors-tab',
		'Accounts'              => 'the-students-and-mentors-tab',
		'Landing pages'         => 'the-students-and-mentors-tab',
		'Student registrations' => 'the-students-and-mentors-tab',
		'Interest from students' => 'the-students-and-mentors-tab',
		'Quiet students'        => 'the-students-and-mentors-tab',
		'New students'          => 'the-students-and-mentors-tab',
		'Cohort planning'       => 'the-students-and-mentors-tab',
		'Mentor applications'   => 'the-students-and-mentors-tab',
	),
	'institutions' => array(
		'Applications and enrollment'             => 'the-institutions-tab',
		'Areas of responsibility'                 => 'the-institutions-tab',
		'Landing page'                            => 'the-institutions-tab',
		'When an institution leaves the pipeline' => 'the-institutions-tab',
		'Collaboration Agreements'                => 'the-institutions-tab',
		'Semester reports'                        => 'the-institutions-tab',
	),
	'sponsors'     => array(
		'Applications'                         => 'the-sponsors-tab',
		'Landing page'                         => 'the-sponsors-tab',
		'When a sponsor is no longer Approved' => 'the-sponsors-tab',
		'Interest mail'                        => 'the-sponsors-tab',
		'Offers'                               => 'the-sponsors-tab',
		'Tiers'                                => 'the-sponsors-tab',
	),
	'security'     => array(
		'Two-factor authentication' => 'the-security-tab',
		'Claude access (MCP)'       => 'the-security-tab',
	),
	'mail'         => array(
		'Invitations' => 'the-mail-tab',
		'Recent mail' => 'the-mail-tab',
	),
	'advanced'     => array(
		'Pipeline stages' => 'the-advanced-tab',
		'Applications'    => 'the-advanced-tab',
		'Agreements'      => 'the-advanced-tab',
		'Invitations'     => 'the-advanced-tab',
	),
);
$anchors_used = array();
$not_in_31    = array();

foreach ( $design_sections as $slug => $headings ) {
	$html  = draw_settings( $slug );
	$drawn = array();
	$want  = array();

	foreach ( sections_of( $html ) as $section ) {
		$anchor = 0 === strpos( $section['href'], $guide_home . '#' ) ? substr( $section['href'], strlen( $guide_home ) + 1 ) : null;

		$drawn[] = array(
			$section['heading'],
			'' !== $section['intro'] && '.' === substr( $section['intro'], -1 ) && ! preg_match( '/[.?!] /', $section['intro'] ),
			$anchor,
			$section['link'],
			$section['hidden'],
			$section['rows'],
		);

		$anchors_used[] = $anchor;
	}

	// The link reads "Administrator guide" to the eye, and to a screen reader names the section it
	// opens the guide at, since a tab's list of links would otherwise read the same words once a
	// section.
	foreach ( $headings as $heading => $anchor ) {
		$want[] = array( $heading, true, $anchor, 'Administrator guide', 'about ' . $heading . ' (opens in a new tab)', 'mail' !== $slug );

		if ( ! in_array( $anchor, $part_31, true ) ) {
			$not_in_31[] = $anchor;
		}
	}

	ck( sprintf( 'the %s tab\'s sections are the design\'s, in its order, each its heading, one sentence ending in a link to the tab\'s part of the program manager guide on this site, named for a screen reader, then its rows in a form table%s', $want_tabs[ $slug ], 'mail' === $slug ? ' (Mail\'s are its links)' : '' ),
	    array( $drawn, preg_match_all( '#<h2[ >]#', preg_replace( '#<nav class="nav-tab-wrapper[^"]*"[^>]*>.*?</nav>#s', '', $html ) ) ),
	    array( $want, count( $headings ) ) );
}

// But the Connection tab's two, drawn here before the switch: the guide has no part on that tab, and once the site
// keeps both records its sections link none (the checks under "The Connection tab leaves the bar" hold that).
ck( 'and every section\'s anchor is an id of guide 31\'s own part of the built guide, but the Connection tab\'s two, which the guide has no part on', $not_in_31, array( 'the-connection-tab', 'the-connection-tab' ) );

ck( 'and each tab sends the manager to a part of its own', count( array_unique( $anchors_used ) ), count( $design_sections ) );

// The Resources section's address is another page's: the program's handbook page, which the
// Administrator Dashboard's Resources button opens and which has none of these parts.
ck( 'the Resources section still links the program\'s handbook page, whatever the intros link',
    WPCPM_Handbook_Assistant::guides()['administrator']['url'], 'https://make.wordpress.org/community/handbook/education/credits/' );

// With no published page at the path, an intro says its sentence and links nothing, rather than
// sending the manager to a page that is not there or that they would read as a draft.
$unlinked = array();

foreach ( array( 'no page' => null, 'a draft' => 'draft', 'a private page' => 'private', 'a trashed page' => 'trash' ) as $case => $status ) {
	$GLOBALS['pages'] = null === $status ? array() : array( 'administrator-guide' => guide_page( $status ) );
	$intros           = array();

	foreach ( array_keys( $design_sections ) as $slug ) {
		preg_match_all( '#<p class="description wpcpm-settings__intro">(.*?)</p>#s', draw_settings( $slug ), $found );

		$intros = array_merge( $intros, $found[1] );
	}

	$unlinked[ $case ] = array( count( $intros ), count( preg_grep( '#<a\b#', $intros ) ), count( preg_grep( '/^[^<]+\.$/', $intros ) ) );
}

ck( 'with no published page at that path, whether there is none, a draft, a private or a trashed one, each of the 32 intros says its sentence and links nothing',
    $unlinked, array_fill_keys( array( 'no page', 'a draft', 'a private page', 'a trashed page' ), array( 32, 0, 32 ) ) );

// A site that publishes the guide elsewhere says where, and a filter that answers no address leaves
// the intros without a link, as a missing page does.
$GLOBALS['pages'] = array( 'administrator-guide' => guide_page( 'publish' ) );
$heard            = array();

$GLOBALS['filters']['wpcpm_settings_guide_url'] = function ( $url, $page = null ) use ( &$heard ) {
	$heard[] = array( $url, $page instanceof WP_Post ? $page->ID : null );

	return 'https://guides.example/program-manager/#contents';
};
$moved = array_column( sections_of( draw_settings( 'connection' ) ), 'href' );

$GLOBALS['filters']['wpcpm_settings_guide_url'] = function () {
	return '';
};
$gone = array_column( sections_of( draw_settings( 'connection' ) ), 'href' );

unset( $GLOBALS['filters']['wpcpm_settings_guide_url'] );

ck( 'the wpcpm_settings_guide_url filter is given the page\'s address and the page, and the intros link the address it answers, its own fragment dropped for the section\'s',
    array( isset( $heard[0] ) ? $heard[0] : null, $moved ),
    array( array( $guide_home, 560 ), array( 'https://guides.example/program-manager/#the-connection-tab', 'https://guides.example/program-manager/#the-connection-tab' ) ) );
ck( 'and a filter that answers no address leaves the intros without a link', $gone, array( '', '' ) );

$GLOBALS['pages'] = array();

// Mail saves nothing: it says what is waiting to be sent, and links where the invitations' wording is
// and where the record of what went out is. Its four sample buttons, a form each, went in 1.122.19,
// with Send me a test on each template's editor in the Emails tool in their place.
WPCPM_Mail::$queued = 3;
$mail_html          = draw_settings( 'mail' );
WPCPM_Mail::$queued = 0;

ck( 'the Mail tab has no form and no Save: its sample buttons are gone, and with them their action',
    array( forms_of( $mail_html ), substr_count( $mail_html, 'value="Save settings"' ), false !== strpos( $mail_html, 'wpcpm_send_test_mail' ) ),
    array( array(), 0, false ) );
ck( 'it draws what is waiting to be sent, the way to the email templates and the way to the email log',
    array( false !== strpos( $mail_html, '3 invitations are waiting to be sent.' ), false !== strpos( $mail_html, '<a class="button" href="https://example.test/wp-admin/admin.php?page=wpcpm-tool-emails&tab=templates">Open the email templates</a>' ), false !== strpos( $mail_html, '<a class="button" href="https://example.test/wp-admin/admin.php?page=wpcpm-tool-emails&tab=log">Open the email log</a>' ) ),
    array( true, true, true ) );

// Recent mail points to the Emails tool's Log, which keeps every email for 30 days, and says how many
// failed in that time, linked to them; with none failed it says nothing of failures.
WPCPM_Mail_Log::$failed = 2;
WPCPM_Mail_Log::$asked  = array();
$mail_failed_html       = draw_settings( 'mail' );
WPCPM_Mail_Log::$failed = 0;
$asked_since            = isset( WPCPM_Mail_Log::$asked[0] ) ? (int) strtotime( WPCPM_Mail_Log::$asked[0] . ' UTC' ) : 0;

ck( 'Recent mail says the log keeps every email for 30 days, and counts the failures of those 30 days, linked to the failed emails',
    array( false !== strpos( $mail_failed_html, 'Every email the site sends is kept for 30 days in WPCredits Program &gt; Tools &gt; Emails, where it can be searched and filtered.' ), false !== strpos( $mail_failed_html, '2 emails failed in the last 30 days. <a href="https://example.test/wp-admin/admin.php?page=wpcpm-tool-emails&tab=log&status=failed">Show the failed emails</a>' ), abs( $asked_since - ( time() - 30 * DAY_IN_SECONDS ) ) <= 5, false !== strpos( $mail_html, 'failed in the last 30 days' ) ),
    array( true, true, true, false ) );

// The Log's links are found through the registry: the registered tool's own address with the Log tab,
// the failed emails' link adding the status; a tool registered at another address is linked at that one
// (the registry is asked, not the fallback); and with the tool filtered out the link is the address it
// would have.
WPCPM_Mail_Log::$failed = 2;
$log_links              = array();

foreach ( array( 'the tool registered' => array(), 'at another address' => array( 'emails' => new Moved_Emails_Tool() ), 'filtered out' => array() ) as $case => $registered ) {
	WPCPM_Tools::$instead = $registered;
	WPCPM_Tools::$removed = 'filtered out' === $case ? array( 'emails' ) : array();
	$drawn_mail           = draw_settings( 'mail' );

	$log_links[ $case ] = array(
		preg_match( '#<a class="button" href="([^"]*)">Open the email log</a>#', $drawn_mail, $open ) ? $open[1] : null,
		preg_match( '#<a href="([^"]*)">Show the failed emails</a>#', $drawn_mail, $failed_link ) ? $failed_link[1] : null,
		preg_match( '#<a class="button" href="([^"]*)">Open the email templates</a>#', $drawn_mail, $templates_link ) ? $templates_link[1] : null,
	);
}

WPCPM_Tools::$instead   = array();
WPCPM_Tools::$removed   = array();
WPCPM_Mail_Log::$failed = 0;

ck( 'Recent mail links the Log, and Invitations the templates, at the Emails tool\'s own address with their tab, as the registry has it, and at the address the tool would have when it is filtered out',
    $log_links,
    array(
        'the tool registered' => array( 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-emails&tab=log', 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-emails&tab=log&status=failed', 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-emails&tab=templates' ),
        'at another address'  => array( 'https://example.test/wp-admin/admin.php?page=moved-emails&tab=log', 'https://example.test/wp-admin/admin.php?page=moved-emails&tab=log&status=failed', 'https://example.test/wp-admin/admin.php?page=moved-emails&tab=templates' ),
        'filtered out'        => array( 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-emails&tab=log', 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-emails&tab=log&status=failed', 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-emails&tab=templates' ),
    ) );

$twice = array();

foreach ( array_keys( $want_tabs ) as $slug ) {
	preg_match_all( '#\sid="([^"]*)"#', 'mail' === $slug ? $mail_html : draw_settings( $slug ), $ids );

	foreach ( array_count_values( $ids[1] ) as $id => $times ) {
		if ( $times > 1 ) {
			$twice[ $slug ][ $id ] = $times;
		}
	}
}

ck( 'and no tab of the screen gives two of its elements one id', $twice, array() );

// The Advanced tab: the eleven settings that had no control on any screen, the switch of the
// institutions' record (R2), the fill's (People R1) and the students' and mentors' record's (People R2),
// each drawn with the value stored, and each held by its Save to the rule `WPCPM_Settings::save()` always
// held it to. The switches are ticked in the probe, off their defaults.
$advanced = WPCPM_Settings::scope_keys( 'advanced' );

store_settings( $defaults );

$stored        = WPCPM_Settings::save( array_intersect_key( array_merge( $probe, array( 'institutions_on_site' => '1', 'people_shadow' => '1', 'people_on_site' => '1' ) ), array_flip( $advanced ) ), 'advanced' );
$advanced_html = draw_settings( 'advanced' );
$drawn         = array();
$want          = array();

foreach ( $advanced as $key ) {
	$drawn[ $key ] = drawn_value( $advanced_html, $key );
	$want[ $key ]  = is_array( $stored[ $key ] ) ? implode( "\n", $stored[ $key ] ) : (string) $stored[ $key ];
}

$still_default = array();

foreach ( $advanced as $key ) {
	if ( $stored[ $key ] === $defaults[ $key ] ) {
		$still_default[] = $key;
	}
}

ck( 'the Advanced tab draws each of its fourteen settings with the value stored, none of them the default',
    array( count( $drawn ), $drawn, $still_default ),
    array( 14, $want, array() ) );

store_settings( $defaults );

press_tab(
	'advanced',
	array(
		'institution_new_stage'         => '   ',
		'institution_active_stages'     => " Confirmed \n\nConfirmed\n<b>Student</b>\n",
		'application_spam_days'         => '0',
		'application_rejected_days'     => '99999',
		'application_approved_days'     => '-5',
		'application_trusted_proxy'     => '203.0.113.0/24',
		'agreement_max_mb'              => '500',
		'agreement_uploads_per_day'     => '0',
		'agreement_generations_per_day' => '1000',
		'agreement_discard_days'        => '1',
		'invite_retention_days'         => '9999',
	)
);

$after = WPCPM_Settings::get();

ck( 'Save on the Advanced tab holds each setting to its rule: a blank starting stage back to its default with the notice, the stages cleaned like the status lists, each number clamped, and a range refused as the trusted proxy, which must be one address',
    array( array_intersect_key( $after, array_flip( $advanced ) ), $GLOBALS['umeta'][1][ WPCPM_Flash::META ]['settings-defaults'] ?? null ),
    array(
        array(
            'institution_new_stage'         => 'First Contact Made',
            'institution_active_stages'     => array( 'Confirmed', 'Student' ),
            'institutions_on_site'          => false,
            'people_shadow'                 => false,
            'people_on_site'                => false,
            'application_spam_days'         => 1,
            'application_rejected_days'     => 3650,
            'application_approved_days'     => 0,
            'application_trusted_proxy'     => '',
            'agreement_max_mb'              => 50,
            'agreement_uploads_per_day'     => 1,
            'agreement_generations_per_day' => 100,
            'agreement_discard_days'        => 7,
            'invite_retention_days'         => 365,
        ),
        array( 'institution_new_stage' ),
    ) );

// The notice says why for each setting it put back, and only the reasons true of it: the starting
// stage filters no sync, so it is not told that a sync would read every row.
WPCPM_Flash::set( 'settings-defaults', array( 'institution_new_stage' ) );
ob_start();
WPCPM_Settings::render_notices();
$stage_notice = (string) ob_get_clean();

$GLOBALS['signed_in'] = 2;
WPCPM_Flash::set( 'settings-defaults', array( 'mentor_status', 'institution_new_stage' ) );
ob_start();
WPCPM_Settings::render_notices();
$both_notice = (string) ob_get_clean();

$GLOBALS['signed_in'] = 3;
WPCPM_Flash::set( 'settings-defaults', array( 'institution_active_stages' ) );
ob_start();
WPCPM_Settings::render_notices();
$stages_notice = (string) ob_get_clean();
unset( $GLOBALS['signed_in'] );

ck( 'the notice names a starting stage it put back, with its default, and gives it its own reason rather than the syncs\' one, both reasons when a sync\'s setting went back beside it, and the pipeline stages theirs, which filter no read either',
    array(
        false !== strpos( $stage_notice, 'Institution starting stage (now First Contact Made)' ),
        false !== strpos( $stage_notice, 'a sync would read every row' ),
        false !== strpos( $stage_notice, 'created in Airtable at the starting stage' ),
        false !== strpos( $both_notice, 'a sync would read every row' ) && false !== strpos( $both_notice, 'created in Airtable at the starting stage' ),
        false !== strpos( $stages_notice, 'count every institution as having left it' ),
        false !== strpos( $stages_notice, 'a sync would read every row' ),
    ),
    array( true, false, true, true, true, false ) );

// Each number says the limits its save holds it to, so the browser refuses what the save would
// quietly clamp, and a limit changed on one side and not the other fails here.
$drawn = array();
$want  = array();

foreach ( $advanced as $key ) {
	if ( ! is_int( $defaults[ $key ] ) ) {
		continue;
	}

	$drawn[ $key ] = preg_match( '#name="' . $key . '" value="[^"]*" min="(-?\d+)" max="(-?\d+)"#', $advanced_html, $limits ) ? array( (int) $limits[1], (int) $limits[2] ) : null;

	store_settings( $defaults );
	$floor = WPCPM_Settings::save( array( $key => '-999999' ), 'advanced' )[ $key ];
	$cap   = WPCPM_Settings::save( array( $key => '999999' ), 'advanced' )[ $key ];

	$want[ $key ] = array( $floor, $cap );
}

ck( 'each of the eight numbers on the Advanced tab says the limits its save holds it to', array( count( $drawn ), $drawn ), array( 8, $want ) );

// The institutions' record (R2, Task 10): one switch, off by default, in the Advanced scope alone, drawn
// as one checkbox row with the design's words. A Save of the tab with the box ticked turns it on, one
// with the box unticked turns it off, and a save of another tab or a patch that does not name it leaves
// it as it was.
store_settings( $defaults );

$record_scopes = array();

foreach ( $scopes as $scope => $keys ) {
	if ( in_array( 'institutions_on_site', $keys, true ) ) {
		$record_scopes[] = $scope;
	}
}

ck( 'institutions_on_site is false by default and in the advanced scope alone',
    array( array_key_exists( 'institutions_on_site', $defaults ) ? $defaults['institutions_on_site'] : null, $record_scopes ),
    array( false, array( 'advanced' ) ) );

$record_html = html_entity_decode( draw_settings( 'advanced' ), ENT_QUOTES );

// The description is the design's two sentences: the first is the row's one sentence of help, and the
// second is in the row's Details fold, as every row's help past its first sentence is.
ck( 'the Advanced tab draws it as one checkbox row, with its label, its box\'s words, its sentence of help and the rest in its fold',
    array(
        substr_count( $record_html, 'name="institutions_on_site"' ),
        1 === preg_match( '#<tr><th scope="row">Institutions\' record</th><td><label><input type="checkbox" name="institutions_on_site" value="1"> The site keeps the record</label><p class="description">On from the switch: the sync stops reading the Institutions and Countries tables, and no change is sent to Airtable.</p>#', $record_html ),
        1 === preg_match( '#name="institutions_on_site".*?<details[^>]*>.*?Off, the sync reads Airtable and rewrites the site\'s list\. Once on, it stays on\..*?</details>\s*</td></tr>#s', $record_html ),
    ),
    array( 1, true, true ) );

press_tab( 'advanced', array( 'institutions_on_site' => '1' ) );
$record_on = WPCPM_Settings::get()['institutions_on_site'];
WPCPM_Settings::save( array( 'base_id' => 'appPROBE0000000003' ) );
$record_kept = WPCPM_Settings::get()['institutions_on_site'];
press_tab( 'institutions', array() );
$record_other_tab = WPCPM_Settings::get()['institutions_on_site'];
$record_drawn_on  = draw_settings( 'advanced' );
press_tab( 'advanced', array( 'institutions_on_site' => false, 'agreement_max_mb' => '23' ) );

ck( 'a Save of the Advanced tab with the box ticked turns it on, and a patch and another tab leave it on',
    array( $record_on, $record_kept, $record_other_tab ),
    array( true, true, true ) );
ck( 'once on it has no row, and the form carries it as stored',
    array( substr_count( $record_drawn_on, 'name="institutions_on_site"' ), substr_count( $record_drawn_on, '<input type="hidden" name="institutions_on_site" value="1" />' ), false !== strpos( $record_drawn_on, 'Institutions&#039; record' ) ),
    array( 1, 1, false ) );
ck( 'a Save without it is refused for it alone: it stays on, and the rest of the tab is saved',
    array( WPCPM_Settings::get()['institutions_on_site'], WPCPM_Settings::get()['agreement_max_mb'] ),
    array( true, 23 ) );
store_settings( $defaults );

// A record goes back to the old base only on a second yes. Unticked alone, the box stays on, the tab's other settings
// are saved, the switch is asked nothing, and the row draws the second box, which it draws at no other time. For both
// records, and the box ticked again is an ordinary Save.
foreach ( array( 'people_on_site' ) as $back_key ) {
	store_settings( array_merge( $defaults, array( 'institutions_on_site' => true, 'people_on_site' => true ) ) );
	$GLOBALS['signed_in'] = 64;
	$back_other           = 'institutions_on_site' === $back_key ? 'people_on_site' : 'institutions_on_site';
	$back_box             = 'name="' . $back_key . '_back"';
	$back_before          = draw_settings( 'advanced' );
	$back_no              = array( 'institutions_on_site_back' => false, 'people_on_site_back' => false, $back_other => '1' );

	press_tab( 'advanced', array_merge( $back_no, array( 'agreement_max_mb' => '21' ) ) );
	$back_kept = array( WPCPM_Settings::get()[ $back_key ], WPCPM_Settings::get()[ $back_other ], WPCPM_Settings::get()['agreement_max_mb'], $GLOBALS['umeta'][64][ WPCPM_Flash::META ]['settings'] ?? null );
	$back_said = next_request( static function () { return WPCPM_Flash::kept( WPCPM_Settings_Screen::kept_form( 'advanced' ) )['problems']; } );
	press_tab( 'advanced', array_merge( $back_no, array( 'agreement_max_mb' => '21' ) ) );
	// The page the Save goes back to, then the same page opened again by the request after it.
	list( $back_after, $back_settled ) = next_request( static function () { $first = draw_settings( 'advanced' ); return array( $first, next_request( static function () { return draw_settings( 'advanced' ); } ) ); } );

	press_tab( 'advanced', array_merge( $back_no, array( $back_key => '1', 'agreement_max_mb' => '22' ) ) );
	$back_again = array( WPCPM_Settings::get()[ $back_key ], WPCPM_Settings::get()['agreement_max_mb'] );

	press_tab( 'advanced', array_merge( $back_no, array( $back_key . '_back' => '1' ) ) );
	$back_done = array( WPCPM_Settings::get()[ $back_key ], WPCPM_Settings::get()[ $back_other ] );

	ck( 'back_asks_twice, ' . $back_key . ': unticked alone it stays on with a sentence and the rest of the tab is saved; ticked again is an ordinary Save; with the second box it is turned off, and the other record stays',
	    array( $back_kept, array_keys( $back_said ), false !== strpos( (string) reset( $back_said ), 'Yes, go back to the old base' ), $back_again, $back_done ),
	    array( array( true, true, 21, 'saved-except' ), array( $back_key ), true, array( true, 22 ), array( false, true ) ) );

	ck( 'back_box_drawn, ' . $back_key . ': the second box is drawn once, unticked, only on the page after such a Save, with the record\'s own box still ticked',
	    array( substr_count( $back_before, $back_box ), substr_count( $back_after, $back_box . ' value="1"> Yes, go back to the old base' ), substr_count( $back_settled, $back_box ), substr_count( $back_after, $back_other . '_back' ), 1 === preg_match( '#name="' . $back_key . '" value="1" checked#', $back_after ) ),
	    array( 0, 1, 0, 0, true ) );
}

store_settings( $defaults );

// The whole-branch wave, W1: the save that turns the switch on asks the module first. Refused, the switch stays
// off with the module's sentence, the tab's other settings are saved, and the outcome is the tab's saved-except.
$move_sentence = 'The institutions\' record was not moved: the sync is running. Wait until it finishes, then save again.';

store_settings( $defaults );
$GLOBALS['signed_in']   = 64;
$GLOBALS['move_asked']  = 0;
$GLOBALS['move_answer'] = new WP_Error( 'wpcpm_move_running', $move_sentence );
press_tab( 'advanced', array( 'institutions_on_site' => '1', 'agreement_max_mb' => '20' ) );
$move_refused = array(
	WPCPM_Settings::get()['institutions_on_site'],
	WPCPM_Settings::get()['agreement_max_mb'],
	$GLOBALS['move_asked'],
	next_request( static function () { return WPCPM_Flash::kept( WPCPM_Settings_Screen::kept_form( 'advanced' ) )['problems']; } ),
	$GLOBALS['umeta'][64][ WPCPM_Flash::META ]['settings'] ?? null,
);

ck( 'switch_save_refused: a refused switch stays off with the module\'s sentence, another setting of the tab is saved in the same post, and the outcome says the rest was saved',
    $move_refused,
    array( false, 20, 1, array( 'institutions_on_site' => $move_sentence ), 'saved-except' ) );

store_settings( $defaults );
$GLOBALS['move_answer'] = new WP_Error( 'wpcpm_move_running', $move_sentence );
press_tab( 'advanced', array( 'institutions_on_site' => '1' ) );
$move_drawn = html_entity_decode( next_request( static function () { return draw_settings( 'advanced' ); } ), ENT_QUOTES );

ck( 'and the tab it goes back to says the sentence, with the box drawn unticked',
    array( false !== strpos( $move_drawn, $move_sentence ), 1 === preg_match( '#name="institutions_on_site" value="1"> #', $move_drawn ) ),
    array( true, true ) );

store_settings( $defaults );
$GLOBALS['move_asked']  = 0;
$GLOBALS['move_answer'] = true;
press_tab( 'advanced', array( 'institutions_on_site' => '1' ) );
$move_on = array( WPCPM_Settings::get()['institutions_on_site'], $GLOBALS['move_asked'], $GLOBALS['umeta'][64][ WPCPM_Flash::META ]['settings'] ?? null );

// Already on, a save asks nothing; turning it off is refused, in its own sentence, and does not ask the module.
$GLOBALS['move_asked']  = 0;
$GLOBALS['move_answer'] = new WP_Error( 'wpcpm_move_running', $move_sentence );
press_tab( 'advanced', array( 'institutions_on_site' => '1', 'agreement_max_mb' => '30' ) );
$move_again = array( WPCPM_Settings::get()['institutions_on_site'], WPCPM_Settings::get()['agreement_max_mb'], $GLOBALS['move_asked'] );
press_tab( 'advanced', array( 'institutions_on_site' => false ) );
$move_off = array( WPCPM_Settings::get()['institutions_on_site'], $GLOBALS['move_asked'], $GLOBALS['umeta'][64][ WPCPM_Flash::META ]['settings'] ?? null );
press_tab( 'institutions', array() );
$move_elsewhere = $GLOBALS['move_asked'];

ck( 'switch_save_passes: the module answering yes turns it on; a save with it on asks nothing; one turning it off is refused without asking; another tab asks nothing',
    array( $move_on, $move_again, $move_off, $move_elsewhere ),
    array( array( true, 1, 'saved' ), array( true, 30, 0 ), array( true, 0, 'saved-except' ), 0 ) );

// W2: a save that turns the switch on empties the list of index changes owed before the new
// value is stored; a save that leaves it as it was, or whose switch is refused, empties nothing.
store_settings( $defaults );
$GLOBALS['debts_forgotten'] = array();
$GLOBALS['move_answer']     = true;
press_tab( 'advanced', array( 'institutions_on_site' => '1' ) );
$debts_on = $GLOBALS['debts_forgotten'];
press_tab( 'advanced', array( 'institutions_on_site' => '1' ) );
press_tab( 'institutions', array() );
$debts_same = $GLOBALS['debts_forgotten'];
press_tab( 'advanced', array( 'institutions_on_site' => false ) );
$debts_off = $GLOBALS['debts_forgotten'];
store_settings( $defaults );
$GLOBALS['move_answer'] = new WP_Error( 'wpcpm_move_running', $move_sentence );
press_tab( 'advanced', array( 'institutions_on_site' => '1' ) );

// A box posted as the page drew it, the switch turned on elsewhere since: no change, so nothing is emptied or asked.
$GLOBALS['move_answer']     = true;
$GLOBALS['move_asked']      = 0;
store_settings( array_merge( $defaults, array( 'institutions_on_site' => true ) ) );
$debts_before = $GLOBALS['debts_forgotten'];
press_tab( 'advanced', array( WPCPM_Settings::FIELD_DRAWN => array( 'institutions_on_site' => WPCPM_Settings::fingerprint( false ) ) ) );
$debts_drawn = array( WPCPM_Settings::get()['institutions_on_site'], $GLOBALS['debts_forgotten'] === $debts_before );
store_settings( $defaults );
press_tab( 'advanced', array( 'institutions_on_site' => '1', WPCPM_Settings::FIELD_DRAWN => array( 'institutions_on_site' => WPCPM_Settings::fingerprint( true ) ) ) );
$debts_drawn[] = WPCPM_Settings::get()['institutions_on_site'];
$debts_drawn[] = $GLOBALS['move_asked'];
$debts_drawn[] = $GLOBALS['debts_forgotten'] === $debts_before;

ck( 'and a box posted as the page drew it changes nothing elsewhere made, so it empties nothing and asks nothing',
    $debts_drawn,
    array( true, true, false, 0, true ) );

ck( 'owed_list_emptied_by_save: turning it on empties the list once, before the value is stored; a save leaving it, and a refused one, on or off, empty nothing',
    array( $debts_on, $debts_same, $debts_off, $GLOBALS['debts_forgotten'] ),
    array( array( false ), array( false ), array( false ), array( false ) ) );

$GLOBALS['move_answer']     = true;
$GLOBALS['move_asked']      = 0;
$GLOBALS['debts_forgotten'] = array();
unset( $GLOBALS['signed_in'] );
store_settings( $defaults );

// The fill of the site's record of students and mentors (People R1, A16a): one switch, off by default and kept off
// on the live site until the product owner turns it on, in the Advanced scope alone, right after the institutions'
// record; drawn as one checkbox row in the Pipeline stages section, right after that row and the same way. A Save of
// the tab turns it on or off; a save of another tab, a patch or a save of every scope that does not name it leaves it.
$shadow_scopes = array();

foreach ( $scopes as $scope => $keys ) {
	if ( in_array( 'people_shadow', $keys, true ) ) {
		$shadow_scopes[] = $scope;
	}
}

$shadow_advanced = WPCPM_Settings::scope_keys( 'advanced' );

ck( 'people_shadow is false by default, in the advanced scope alone, and listed right after institutions_on_site',
    array(
        array_key_exists( 'people_shadow', $defaults ) ? $defaults['people_shadow'] : null,
        $shadow_scopes,
        array_slice( $shadow_advanced, (int) array_search( 'institutions_on_site', $shadow_advanced, true ), 2 ),
    ),
    array( false, array( 'advanced' ), array( 'institutions_on_site', 'people_shadow' ) ) );

store_settings( $defaults );

$shadow_html  = html_entity_decode( draw_settings( 'advanced' ), ENT_QUOTES );
$shadow_label = 'Students\' and mentors\' record, filling';
// The description's two sentences: the first is the row's one sentence of help, and the second is in its fold,
// before the off hint, as the institutions' record row keeps its design's second sentence.
$shadow_row   = '<tr><th scope="row">Students\' and mentors\' record, filling</th><td><label><input type="checkbox" name="people_shadow" value="1"> Fill the site\'s record from Airtable at each sync</label><p class="description">Each students and mentors sync also copies what Airtable holds into the site\'s own record of students and mentors, and compares the two.</p>';
$shadow_at    = strpos( $shadow_html, $shadow_row );
$record_at    = strpos( $shadow_html, '<tr><th scope="row">Institutions\' record</th>' );
$stage_at     = strpos( $shadow_html, 'name="institution_new_stage"' );
$pipeline_at  = strpos( $shadow_html, '>Pipeline stages<' );
$rows_between = false !== $record_at && false !== $shadow_at ? substr_count( substr( $shadow_html, $record_at, $shadow_at - $record_at ), '<tr' ) : -1;

ck( 'the Advanced tab draws one people_shadow row, its label, its box unticked, its description and its hint letter for letter',
    array(
        substr_count( $shadow_html, 'name="people_shadow"' ),
        false !== $shadow_at,
        1 === preg_match( '#name="people_shadow" value="1"> Fill the site\'s record from Airtable at each sync</label><p class="description">[^<]*</p><details[^>]*>.*?<p>No page reads that record until the move; the Watch view\'s card Students and mentors move shows what each fill found\.</p><p>Off, the syncs read Airtable as they do now and fill nothing\.</p></details>\s*</td></tr>#s', $shadow_html ),
        false !== strpos( $shadow_html, 'about ' . $shadow_label ),
    ),
    array( 1, true, true, true ) );

ck( 'in the Pipeline stages section, right after the Institutions\' record row and before the starting stage',
    array( false !== $pipeline_at && $pipeline_at < $record_at, $record_at < $shadow_at, $shadow_at < $stage_at, $rows_between ),
    array( true, true, true, 1 ) );

press_tab( 'advanced', array( 'people_shadow' => '1' ) );
$shadow_on = WPCPM_Settings::get()['people_shadow'];
$shadow_drawn_on = 1 === preg_match( '#name="people_shadow" value="1" checked#', draw_settings( 'advanced' ) );
WPCPM_Settings::save( array( 'base_id' => 'appPROBE0000000004' ) );
$shadow_kept_save = WPCPM_Settings::get()['people_shadow'];
WPCPM_Settings::patch( array( 'agreement_max_mb' => 21 ) );
$shadow_kept_patch = WPCPM_Settings::get()['people_shadow'];
$shadow_kept_tabs  = array();

foreach ( array_keys( $scopes ) as $scope ) {
	if ( 'advanced' !== $scope ) {
		WPCPM_Settings::save( array(), $scope );
		$shadow_kept_tabs[ $scope ] = WPCPM_Settings::get()['people_shadow'];
	}
}

press_tab( 'institutions', array() );
$shadow_kept_tab = WPCPM_Settings::get()['people_shadow'];
press_tab( 'advanced', array() );
$shadow_off = WPCPM_Settings::get()['people_shadow'];

ck( 'a Save of the Advanced tab with the box ticked stores true and draws it ticked; a save of every scope, a patch, a save of each other scope and a Save of another tab leave it; a Save with the box unticked stores false',
    array( $shadow_on, $shadow_drawn_on, $shadow_kept_save, $shadow_kept_patch, array_unique( array_values( $shadow_kept_tabs ) ), $shadow_kept_tab, $shadow_off ),
    array( true, true, true, true, array( true ), true, false ) );

WPCPM_Settings::save( array( 'people_shadow' => 'yes' ), 'advanced' );
$shadow_text = WPCPM_Settings::get()['people_shadow'];
WPCPM_Settings::save( array( 'people_shadow' => '' ), 'advanced' );
$shadow_blank = WPCPM_Settings::get()['people_shadow'];
WPCPM_Settings::patch( array( 'people_shadow' => 1 ) );
$shadow_patched = WPCPM_Settings::get()['people_shadow'];

ck( 'it saves as a boolean, whatever is posted for it, through a scope\'s save and through a patch',
    array( $shadow_text, $shadow_blank, $shadow_patched ),
    array( true, false, true ) );

ck( 'turning it on asks nothing of the institutions\' record: the switch of the institutions\' record is not asked',
    array( $GLOBALS['move_asked'], WPCPM_Settings::get()['institutions_on_site'] ),
    array( 0, false ) );

store_settings( $defaults );

/**
 * The Advanced tab as drawn, without the people_on_site row and the fingerprint the form carries for it: what the tab
 * drew before the row was added.
 *
 * @param string $html The tab's markup.
 * @return string
 */
function tab_without_record_row( $html ) {
	$html = preg_replace( '#<tr><th scope="row">[^<]*</th><td><label><input type="checkbox" name="people_on_site".*?</td></tr>#s', '', $html, 1 );

	return preg_replace( '#<input type="hidden" name="wpcpm_drawn\[people_on_site\]" value="[a-f0-9]{32}" />#', '', $html, 1 );
}

// The students' and mentors' record (People R2): the setting `people_on_site`, off by default, in the Advanced scope
// alone right after `people_shadow`, and drawn in the row right after that one, the same way. It is never turned on by
// a Save: the switch's command does that, so a ticked box is refused with the command's sentence while the rest of the
// tab is saved. A Save that unticks it runs the way back (`WPCPM_People_Switch::off()`).
$on_site_scopes = array();

foreach ( $scopes as $scope => $keys ) {
	if ( in_array( 'people_on_site', $keys, true ) ) {
		$on_site_scopes[] = $scope;
	}
}

$on_site_advanced = WPCPM_Settings::scope_keys( 'advanced' );

ck( 'people_on_site is false by default, in the advanced scope alone, and listed right after people_shadow',
    array(
        array_key_exists( 'people_on_site', $defaults ) ? $defaults['people_on_site'] : null,
        $on_site_scopes,
        array_slice( $on_site_advanced, (int) array_search( 'people_shadow', $on_site_advanced, true ), 2 ),
    ),
    array( false, array( 'advanced' ), array( 'people_shadow', 'people_on_site' ) ) );

$on_site_saved = array();

foreach ( array( 'one' => '1', 'yes' => 'yes', 'int' => 1, 'list' => array( 1 ), 'blank' => '' ) as $how => $posted ) {
	store_settings( $defaults );
	WPCPM_Settings::save( array( 'people_on_site' => $posted ), 'advanced' );
	$on_site_saved[ $how ] = WPCPM_Settings::get()['people_on_site'];
}

store_settings( array_merge( $defaults, array( 'people_on_site' => true ) ) );
WPCPM_Settings::save( array(), 'advanced' );
$on_site_saved['absent'] = WPCPM_Settings::get()['people_on_site'];
store_settings( array_merge( $defaults, array( 'people_on_site' => true ) ) );
WPCPM_Settings::save( array( 'people_on_site' => '' ), 'people' );
$on_site_saved['other scope'] = WPCPM_Settings::get()['people_on_site'];

ck( 'a save of the advanced scope stores it as a boolean, true for 1, yes and a list and false for a blank or an absent box; a save of another scope leaves it',
    $on_site_saved,
    array( 'one' => true, 'yes' => true, 'int' => true, 'list' => true, 'blank' => false, 'absent' => false, 'other scope' => true ) );

store_settings( $defaults );

$on_site_html = html_entity_decode( draw_settings( 'advanced' ), ENT_QUOTES );
$on_site_row  = '<tr><th scope="row">Students\' and mentors\' record</th><td><label><input type="checkbox" name="people_on_site" value="1"> The site keeps the record</label><p class="description">Turned on with wp wpcredits people_switch on the day of the move.</p>';
$on_site_at   = strpos( $on_site_html, $on_site_row );
$filling_at   = strpos( $on_site_html, '<tr><th scope="row">Students\' and mentors\' record, filling</th>' );
$stage_row_at = strpos( $on_site_html, 'name="institution_new_stage"' );

ck( 'the Advanced tab draws one people_on_site row, its label, its box unticked, its description, its fold\'s sentence and its hint letter for letter, and no On since',
    array(
        substr_count( $on_site_html, 'name="people_on_site"' ),
        false !== $on_site_at,
        1 === preg_match( '#name="people_on_site" value="1"> The site keeps the record</label><p class="description">[^<]*</p><details[^>]*>.*?<p>From then both syncs stop reading Airtable, every change is made on the site, and the site sends the students\' and mentors\' emails\.</p><p>Off, the syncs read Airtable again and rewrite the site\'s copies\.</p></details>\s*</td></tr>#s', $on_site_html ),
        false !== strpos( $on_site_html, 'about Students\' and mentors\' record' ),
        false !== strpos( $on_site_html, 'On since' ),
    ),
    array( 1, true, true, true, false ) );

ck( 'right after the people_shadow row and before the starting stage',
    array(
        false !== $filling_at && $filling_at < $on_site_at,
        $on_site_at < $stage_row_at,
        false !== $filling_at && false !== $on_site_at ? substr_count( substr( $on_site_html, $filling_at, $on_site_at - $filling_at ), '<tr' ) : -1,
    ),
    array( true, true, 1 ) );

store_settings( array_merge( $defaults, array( 'people_on_site' => true ) ) );
$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] = array( 7 => array( 'at' => 1798423500, 'by' => 3, 'facts' => array() ) );
$on_since_no_card = array( class_exists( 'WPCPM_People_Move_Card' ), 1 === preg_match( '#<p class="description">On since the switch\.</p><details#', draw_settings( 'advanced' ) ) );

ck( 'on, with step 7 stamped, where the Watch card that writes a time in UTC is not loaded: On since says the switch, and no time',
    $on_since_no_card,
    array( false, true ) );

// The Watch card's form of a time has one home: its own class, loaded from here on.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-move-card.php';

$screen_source = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-settings-screen.php' );

ck( 'the screen keeps no form of a time of its own, and the On since line asks the one reader of the mode, not the tab\'s drawn values',
    array( method_exists( 'WPCPM_Settings_Screen', 'utc_time' ), substr_count( $screen_source, 'l j F, H:i' ), 1 === preg_match( '/\$since\s*=\s*class_exists\( \'WPCPM_People\' \)\s*&&\s*WPCPM_People::on_site\(\)\s*\?\s*WPCPM_People_Switch::switched_at\(\)\s*:\s*0;/', $screen_source ) ),
    array( false, 0, true ) );

store_settings( array_merge( $defaults, array( 'people_on_site' => true ) ) );
$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] = array( 7 => array( 'at' => 1798423500, 'by' => 3, 'facts' => array() ) );
$on_since_html = draw_settings( 'advanced' );
store_settings( array_merge( $defaults, array( 'people_on_site' => true ) ) );
$on_no_stamp_html = draw_settings( 'advanced' );

ck( 'on, with step 7 stamped, the box is ticked and On since says the time in the Watch card\'s UTC form, right after the description; on with no stamp, no On since',
    array(
        1 === preg_match( '#name="people_on_site" value="1" checked#', $on_since_html ),
        1 === preg_match( '#name="people_on_site"[^>]*>[^<]*</label><p class="description">[^<]*</p><p class="description">On since Monday 28 December, 02:05' . "\u{00A0}" . 'UTC\.</p><details#', $on_since_html ),
        1 === preg_match( '#name="people_on_site" value="1" checked#', $on_no_stamp_html ),
        false !== strpos( $on_no_stamp_html, 'On since' ),
    ),
    array( true, true, true, false ) );

// What a way back did, said at the row while the record is off: one cut short and how to finish it, or, once one is
// finished, when the record went back to Airtable and how many accounts it kept, read from the sitting set aside.
// The history's stand-in keeps its rows in `$GLOBALS['program_rows']`, so the way back's own read of the history finds
// none, as the command's suite has it.
//
// From here on the registrations' own classes and the freeze are the real ones, as the switch's suite loads them, on
// post stand-ins of its shape (`$GLOBALS['posts']`, `$GLOBALS['pmeta']`), so a Save made between the switch's steps 7
// and 8 tells the sitting's registered already registrations and lifts its freeze as the way back does. The
// enrollments' store, the guard and the email templates are stood in as far as the way back reaches them. Nothing
// drawn or saved above reads either class.
$GLOBALS['posts']      = array();
$GLOBALS['pmeta']      = array();
$GLOBALS['posts_next'] = 500;
$GLOBALS['mailed']     = array();
if ( ! function_exists( 'wp_insert_post' ) ) {
	function wp_insert_post( array $a, $wp_error = false ) {
		$id   = $GLOBALS['posts_next']++;
		$post = new WP_Post();
		foreach ( array_merge( $a, array( 'ID' => $id, 'post_date_gmt' => $a['post_date_gmt'] ?? gmdate( 'Y-m-d H:i:s' ) ) ) as $k => $v ) {
			if ( property_exists( $post, $k ) ) {
				$post->$k = $v;
			}
		}
		$GLOBALS['posts'][ $id ] = $post;
		return $id;
	}
}
if ( ! function_exists( 'wp_update_post' ) ) {
	function wp_update_post( $a, $wp_error = false ) {
		$a = (array) $a;
		if ( ! isset( $GLOBALS['posts'][ (int) $a['ID'] ] ) ) {
			return 0;
		}
		foreach ( $a as $k => $v ) {
			if ( property_exists( $GLOBALS['posts'][ (int) $a['ID'] ], $k ) ) {
				$GLOBALS['posts'][ (int) $a['ID'] ]->$k = $v;
			}
		}
		return (int) $a['ID'];
	}
}
if ( ! function_exists( 'get_post' ) ) {
	function get_post( $id ) { return $GLOBALS['posts'][ (int) $id ] ?? null; }
}
if ( ! function_exists( 'get_post_meta' ) ) {
	function get_post_meta( $id, $k, $single = false ) { return isset( $GLOBALS['pmeta'][ $id ][ $k ] ) ? $GLOBALS['pmeta'][ $id ][ $k ] : ''; }
}
if ( ! function_exists( 'update_post_meta' ) ) {
	function update_post_meta( $id, $k, $v ) { $GLOBALS['pmeta'][ $id ][ $k ] = $v; return true; }
}
if ( ! function_exists( 'delete_post_meta' ) ) {
	function delete_post_meta( $id, $k ) { unset( $GLOBALS['pmeta'][ $id ][ $k ] ); return true; }
}
if ( ! function_exists( 'wp_hash' ) ) {
	function wp_hash( $data ) { return md5( 'suite-salt|' . $data ); }
}
if ( ! function_exists( 'wp_cache_delete' ) ) {
	function wp_cache_delete( $key, $group = '' ) { return true; }
}
if ( ! function_exists( 'register_post_type' ) ) {
	function register_post_type( $type, $args = array() ) {}
}
if ( ! function_exists( 'get_user_by' ) ) {
	function get_user_by( $field, $value ) { return false; }
}
/**
 * The posts of a type whose meta match every clause given (a key that exists, a key and its value, a value `IN` a list,
 * or a list whose stored form is `NOT LIKE` a text), newest first, or oldest first when `orderby` is a list asking ASC.
 */
if ( ! function_exists( 'get_posts' ) ) {
	function get_posts( $args = array() ) {
		$out   = array();
		$order = isset( $args['orderby'] ) && is_array( $args['orderby'] ) ? strtoupper( (string) reset( $args['orderby'] ) ) : 'DESC';
		$posts = 'ASC' === $order ? $GLOBALS['posts'] : array_reverse( $GLOBALS['posts'], true );
		foreach ( $posts as $id => $post ) {
			if ( ( $args['post_type'] ?? '' ) !== $post->post_type ) {
				continue;
			}
			foreach ( (array) ( $args['meta_query'] ?? array() ) as $clause ) {
				if ( ! is_array( $clause ) || ! isset( $clause['key'] ) ) {
					continue;
				}
				$has     = isset( $GLOBALS['pmeta'][ $id ][ $clause['key'] ] );
				$stored  = $has ? $GLOBALS['pmeta'][ $id ][ $clause['key'] ] : '';
				$compare = strtoupper( (string) ( $clause['compare'] ?? '=' ) );
				if ( 'NOT LIKE' === $compare ) {
					if ( false !== strpos( is_array( $stored ) ? serialize( $stored ) : (string) $stored, (string) $clause['value'] ) ) {
						continue 2;
					}
					continue;
				}
				if ( ! $has ) {
					continue 2;
				}
				if ( 'IN' === $compare ) {
					if ( ! in_array( (string) $stored, array_map( 'strval', (array) $clause['value'] ), true ) ) {
						continue 2;
					}
				} elseif ( array_key_exists( 'value', $clause ) && (string) $stored !== (string) $clause['value'] ) {
					continue 2;
				}
			}
			$out[] = 'ids' === ( $args['fields'] ?? '' ) ? $id : $post;
		}
		$limit = (int) ( $args['numberposts'] ?? -1 );
		return $limit > 0 ? array_slice( $out, 0, $limit ) : $out;
	}
}
if ( ! class_exists( 'WPCPM_Form_Guard' ) ) {
	class WPCPM_Form_Guard {
		const MAIL_PER_DAY = 3;
		public static function claim_mail( $key, $limit, $address ) { return true; }
	}
}
if ( ! class_exists( 'WPCPM_Mail_Templates' ) ) {
	class WPCPM_Mail_Templates {
		public static function program_contact() { return ''; }
		public static function mail( $id, array $values, array $args = array() ) { return array(); }
	}
}
if ( ! class_exists( 'WPCPM_Enrollments' ) ) {
	/** What the way back reads of the enrollments' store: its post type, both statuses and the key's meta. It holds none. */
	class WPCPM_Enrollments {
		const POST_TYPE    = 'wpcpm_enrollment';
		const ALL_STATUSES = array( 'private', 'wpcpm_removed' );
		const META_KEY     = '_wpcpm_enr_key';

		public static function find_by_key( $key, $with_removed = false ) {
			return 0;
		}
	}
}
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-typed-text.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-keys.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-registration.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-registration-process.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-freeze.php';

/** The eight stamps of a switch that ended, step 7 at 02:05 UTC on 28 December. */
function record_steps() {
	$steps = array();
	for ( $step = 1; $step <= 8; $step++ ) {
		$steps[ $step ] = array( 'at' => 1798423200 + 60 * $step, 'by' => 3, 'facts' => array() );
	}
	$steps[7]['at'] = 1798423500;
	return $steps;
}

/** A sitting set aside, the way back that set it aside begun at a time, with the accounts it kept. */
function record_set_aside( $at, $kept ) {
	return array( 'at' => $at + 5, 'by' => 3, 'back' => array( 'at' => $at, 'by' => 3, 'kept' => $kept ), 'steps' => record_steps() );
}

/** The record's row as the Advanced tab draws it: from its box to the end of its description lines, before the fold. */
function record_row_lines( $html ) {
	return 1 === preg_match( '#name="people_on_site"[^>]*>[^<]*</label>(.*?)<details#s', $html, $m ) ? $m[1] : '';
}

$cut_line  = '<p class="description">Turned on with wp wpcredits people_switch on the day of the move.</p><p class="description">A way back was cut short. Save with the box unticked, or run wp wpcredits setting set people_on_site off, to finish it.</p>';
$went_line = static function ( $when, $kept ) {
	return '<p class="description">Turned on with wp wpcredits people_switch on the day of the move.</p><p class="description">The record went back to Airtable on ' . $when . "\u{00A0}" . 'UTC. ' . ( 1 === $kept ? 'Account kept' : 'Accounts kept' ) . ': ' . $kept . '.</p>';
};
$plain_line = '<p class="description">Turned on with wp wpcredits people_switch on the day of the move.</p>';
$outside_line = $plain_line . '<p class="description">The setting was turned off outside the switch, so the way back is not finished. Save with the box unticked, or run wp wpcredits setting set people_on_site off, to finish it.</p>';

store_settings( $defaults );
$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] = record_steps() + array( 'back' => array( 'at' => 1798425000, 'by' => 3, 'kept' => 2 ) );
$cut_html = draw_settings( 'advanced' );
store_settings( $defaults );
$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] = array( 'earlier' => array( record_set_aside( 1798425000, 2 ) ) );
$went_html = draw_settings( 'advanced' );
store_settings( $defaults );
$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] = array( 'earlier' => array( record_set_aside( 1798000000, 5 ), record_set_aside( 1798425000, 1 ) ) );
$went_one_html = draw_settings( 'advanced' );
store_settings( $defaults );
$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] = array( 'earlier' => array( record_set_aside( 1798000000, 5 ) ), 'back' => array( 'at' => 1798425000, 'by' => 3, 'kept' => 2 ) );
$cut_and_went_html = draw_settings( 'advanced' );
store_settings( array_merge( $defaults, array( 'people_on_site' => true ) ) );
$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] = array( 'earlier' => array( record_set_aside( 1798000000, 5 ) ), 7 => array( 'at' => 1798423500, 'by' => 3, 'facts' => array() ) );
$on_again_html = draw_settings( 'advanced' );
store_settings( $defaults );
$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] = record_steps();
$stamps_only_html = draw_settings( 'advanced' );
store_settings( array_merge( $defaults, array( 'people_on_site' => true ) ) );
$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] = record_steps() + array( 'back' => array( 'at' => 1798425000, 'by' => 3, 'kept' => 2 ) );
$cut_on_html = draw_settings( 'advanced' );

// While the box is ticked the description says to keep it so, and what an untick would do.
$kept_line = '<p class="description">Keep this ticked: unticked and saved, the site goes back to the old base at once and rewrites what it shows from it.</p>';

ck( 'off with a way back cut short: the row says so and how to finish it, on a line of its own right after the description',
	record_row_lines( $cut_html ),
	$cut_line );
ck( 'off after a completed way back: when the record went back to Airtable, in the Watch card\'s UTC form, and how many accounts were kept, read from the sitting set aside',
	record_row_lines( $went_html ),
	$went_line( 'Monday 28 December, 02:30', 2 ) );
ck( 'two sittings set aside: the newest is said, one account in the singular',
	record_row_lines( $went_one_html ),
	$went_line( 'Monday 28 December, 02:30', 1 ) );
ck( 'a way back cut short after an earlier one was finished: the one cut short is said, and not the earlier',
	record_row_lines( $cut_and_went_html ),
	$cut_line );
ck( 'on again after a sitting was set aside: On since alone, nothing of the earlier sitting',
	record_row_lines( $on_again_html ),
	$kept_line . '<p class="description">On since Monday 28 December, 02:05' . "\u{00A0}" . 'UTC.</p>' );
ck( 'off with stamps and nothing set aside or cut short: the setting was turned off outside the switch, and the row says how to finish the way back, on a line of its own right after the description',
	record_row_lines( $stamps_only_html ),
	$outside_line );
ck( 'on with a way back cut short before its setting was written: On since, then the way back cut short and how to finish it',
	record_row_lines( $cut_on_html ),
	$kept_line . '<p class="description">On since Monday 28 December, 02:05' . "\u{00A0}" . 'UTC.</p><p class="description">A way back was cut short. Save with the box unticked, or run wp wpcredits setting set people_on_site off, to finish it.</p>' );

// A Save with the box unticked while a way back is cut short finishes it, as the command does.
store_settings( $defaults );
$GLOBALS['signed_in']                              = 64;
$GLOBALS['program_rows']                           = array();
$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] = record_steps() + array( 'back' => array( 'at' => 1798425000, 'by' => 3, 'kept' => 2 ) );
press_tab( 'advanced', array( 'agreement_max_mb' => '23', WPCPM_Settings::FIELD_DRAWN => array( 'people_on_site' => WPCPM_Settings::fingerprint( false ) ) ) );
$finished_saved = array(
	WPCPM_Settings::get()['people_on_site'],
	WPCPM_Settings::get()['agreement_max_mb'],
	array_map( static function ( $row ) { return array( $row['kind'], $row['data'], $row['actor'] ); }, $GLOBALS['program_rows'] ),
	array_keys( (array) get_option( WPCPM_People_Switch::OPT_STEPS, array() ) ),
	$GLOBALS['umeta'][64][ WPCPM_Flash::META ]['settings'] ?? null,
	next_request( static function () { return WPCPM_Flash::kept( WPCPM_Settings_Screen::kept_form( 'advanced' ) )['problems']; } ),
);
$finished_drawn = next_request( static function () { return draw_settings( 'advanced' ); } );

ck( 'a Save of the tab with the box unticked while a way back is cut short: the way back is finished (its row, by the one who began it), the sitting set aside, the setting off, the rest of the tab saved, nothing refused',
	$finished_saved,
	array( false, 23, array( array( 'people_moved', array( 'to' => 'airtable' ), 3 ) ), array( 'earlier' ), 'saved', array() ) );
ck( 'and the tab it goes back to says when the record went back and how many accounts were kept, then to run the students sync now',
	record_row_lines( $finished_drawn ),
	$went_line( 'Monday 28 December, 02:30', 2 ) . '<ul class="description"><li>Run the students sync now, so that the schools&#039; rosters follow Airtable again.</li></ul>' );

store_settings( $defaults );
$GLOBALS['program_rows'] = array();
press_tab( 'advanced', array( 'agreement_max_mb' => '24' ) );
ck( 'off with nothing cut short: a Save asks nothing of the way back and writes no row', array( $GLOBALS['program_rows'], array_key_exists( WPCPM_People_Switch::OPT_STEPS, $GLOBALS['opts'] ), WPCPM_Settings::get()['agreement_max_mb'] ), array( array(), false, 24 ) );
unset( $GLOBALS['signed_in'] );

// A Save made between the switch's steps 7 and 8, with the freeze and the registrations as the switch leaves them: what
// the way back said after its two counts is drawn as a short list under the record's row on the tab the Save goes back
// to, and why it stopped, when it did, as the row's warning. The notice at the top says the tab was saved.
$busy_sentence      = '1 registration was being changed elsewhere at that moment, so the way back is not finished. A change that was cut short holds its place for five minutes at most. Save with the box unticked, or run wp wpcredits setting set people_on_site off, to finish it.';
$lift_sentence      = 'The freeze could not be lifted, because the change could not be written to the history, so the way back is not finished. Save with the box unticked, or run wp wpcredits setting set people_on_site off, to finish it.';
$lost_sentence      = 'The switch is running in another process, or one that stopped still holds its place until Monday 28 December, 02:05' . "\u{00A0}" . 'UTC. Wait, then save again.';
$told_lines         = '<ul class="description"><li>Registered already email sent: 1.</li><li>The freeze is lifted.</li><li>Run the students sync now, so that the schools\' rosters follow Airtable again.</li></ul>';
$stop_at_row        = static function ( $sentence ) {
	return '<p class="wpcpm-field__problem" id="wpcpm-people_on_site-problem">' . $sentence . '</p>';
};
$stop_box           = '<input type="checkbox" id="wpcpm-people_on_site" aria-invalid="true" aria-describedby="wpcpm-people_on_site-problem" name="people_on_site" value="1"> The site keeps the record</label>';
// The record's stop as the top of the tab says it: a summary of its own, headed in the stops' own words, the record's
// label leading to its box, which the warning describes, then the sentence.
$stop_summary       = static function ( $sentence ) {
	return '<div class="wpcpm-errors notice notice-error inline" role="alert" tabindex="-1"><h2 class="wpcpm-errors__title">The way back is not finished</h2><ul class="wpcpm-errors__list"><li><a href="#wpcpm-people_on_site">Students\' and mentors\' record</a>: ' . $sentence . '</li></ul></div>';
};
// Each summary at the top of a tab: its heading, and what it lists.
$summaries          = static function ( $html ) {
	preg_match_all( '#<div class="wpcpm-errors[^"]*"[^>]*><h2 class="wpcpm-errors__title">(.*?)</h2><ul class="wpcpm-errors__list">(.*?)</ul></div>#s', $html, $m, PREG_SET_ORDER );
	return array_map( static function ( $one ) { return array( $one[1], $one[2] ); }, $m );
};
$clause             = 'Save with the box unticked, or run wp wpcredits setting set people_on_site off, to finish it.';
$went_now           = static function ( $kept ) use ( $went_line ) {
	$earlier = WPCPM_People_Switch::earlier();
	$at      = (int) ( end( $earlier )['back']['at'] ?? 0 );
	return $went_line( str_replace( "\u{00A0}UTC", '', WPCPM_People_Move_Card::utc( $at ) ), $kept );
};

/**
 * The site between the switch's steps 7 and 8: steps 1 to 7 stamped, step 6's value of the Mentor Status Checker kept,
 * the sitting's freeze holding since the time step 1 kept, and three registrations of the sitting, two made into
 * enrollments and one filed as registered already with nothing sent to it. The record on, or written off by hand.
 *
 * @param bool $on Whether the record is on.
 * @return int[] The registrations' post IDs: the two made into enrollments, then the one filed already.
 */
function record_between_seven_and_eight( $on = true ) {
	store_settings( array_merge( $GLOBALS['defaults'], array( 'people_on_site' => $on, 'checker_skip_airtable' => true ) ) );
	$GLOBALS['posts']        = array();
	$GLOBALS['pmeta']        = array();
	$GLOBALS['program_rows'] = array();
	$GLOBALS['mailed']       = array();
	$GLOBALS['locks_held']   = array();
	$ids                     = array();
	foreach ( array( 'Źdźbło Łąkowe' => 'zdzblo@example.org', 'Wahat Kawa' => 'wahat@example.org', 'Pădure Înaltă' => 'padure@example.org' ) as $name => $address ) {
		$ids[] = WPCPM_Student_Registration::store( array( 'name' => $name, 'email' => $address, 'track' => 'Developer Track' ), 'waiting', array(), array() );
	}
	WPCPM_Student_Registration::set_state( $ids[0], 'written', array( 'enrollment' => 'enrSITE00000REG01' ) );
	WPCPM_Student_Registration::set_state( $ids[1], 'written', array( 'enrollment' => 'enrSITE00000REG02' ) );
	WPCPM_Student_Registration::set_state( $ids[2], 'already' );
	$steps = array();
	for ( $step = 1; $step <= 7; $step++ ) {
		$steps[ $step ] = array( 'at' => 1798423200 + 60 * $step, 'by' => 3, 'facts' => array() );
	}
	$steps[7]['at']    = 1798423500;
	$steps[1]['facts'] = array( 'since' => 1798416300 );
	$steps[2]['facts'] = array( 'registrations' => array( $ids[0] => 'enrSITE00000REG01', $ids[1] => 'enrSITE00000REG02', $ids[2] => 'already' ) );
	$steps['kept']     = array( 'checker_skip_airtable' => false );
	$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] = $steps;
	$GLOBALS['opts'][ WPCPM_People_Freeze::OPT ]       = array( 'since' => 1798416300, 'until' => 1798423200, 'by' => 3, 'moved' => 0 );
	return $ids;
}

/** The registrations' states now, in the order given. */
function reg_states( array $ids ) {
	return array_map( static function ( $id ) { return get_post_meta( $id, WPCPM_Student_Registration::META_STATE, true ); }, $ids );
}

$GLOBALS['signed_in'] = 64;
$between              = record_between_seven_and_eight();
press_tab( 'advanced', array( 'agreement_max_mb' => '31', WPCPM_Settings::FIELD_DRAWN => array( 'people_on_site' => WPCPM_Settings::fingerprint( true ) ) ) );
$between_saved = array(
	WPCPM_Settings::get()['people_on_site'],
	WPCPM_Settings::get()['agreement_max_mb'],
	WPCPM_Settings::get()['checker_skip_airtable'],
	reg_states( $between ),
	$GLOBALS['mailed'],
	WPCPM_People_Freeze::holds(),
	array_map( static function ( $row ) { return array( $row['kind'], $row['data'], $row['actor'] ); }, $GLOBALS['program_rows'] ),
	array_keys( (array) get_option( WPCPM_People_Switch::OPT_STEPS, array() ) ),
	$GLOBALS['umeta'][64][ WPCPM_Flash::META ]['settings'] ?? null,
);
$between_drawn = html_entity_decode( next_request( static function () { return draw_settings( 'advanced' ); } ), ENT_QUOTES );
// The same person's next page: drawn by a request that starts from what the first drawing left.
$between_again = html_entity_decode(
	next_request(
		static function () {
			draw_settings( 'advanced' );
			return next_request( static function () { return draw_settings( 'advanced' ); } );
		}
	),
	ENT_QUOTES
);

ck( 'a Save with the box unticked between steps 7 and 8: the record off, the rest of the tab saved, step 6\'s value put back, both registrations back, the one filed already told, the freeze lifted, the way back\'s row and the lift\'s, the sitting set aside, and the notice says saved',
	$between_saved,
	array( false, 31, false, array( 'waiting', 'waiting', 'already' ), array( array( 'padure@example.org', 'student-registration-already' ) ), false, array( array( 'people_moved', array( 'to' => 'airtable' ), 64 ), array( 'people_frozen', array( 'state' => 'off', 'until' => 1798423200, 'why' => 'back' ), 64 ) ), array( 'earlier' ), 'saved' ) );
ck( '   the tab it goes back to: when the record went back, then what the way back said after its counts, as a short list under the row; no warning at the row or at the top',
	array( record_row_lines( $between_drawn ), substr_count( $between_drawn, 'wpcpm-field__problem' ), substr_count( $between_drawn, 'changed since you opened this page' ), substr_count( $between_drawn, 'wpcpm-errors' ) ),
	array( $went_now( 0 ) . $told_lines, 0, 0, 0 ) );
ck( '   drawn once: the next drawing has no list',
	record_row_lines( $between_again ),
	$went_now( 0 ) );

// Stopped by an address another request holds at both askings: the setting off and saved, the list, and the way back's
// busy sentence as the row's warning, with the way back cut short drawn under it.
$between = record_between_seven_and_eight();
$GLOBALS['locks_held'] = array( WPCPM_Student_Registration::lock_name( 'padure@example.org' ) );
press_tab( 'advanced', array( 'agreement_max_mb' => '32', WPCPM_Settings::FIELD_DRAWN => array( 'people_on_site' => WPCPM_Settings::fingerprint( true ) ) ) );
$GLOBALS['locks_held'] = array();
$busy_saved            = array( WPCPM_Settings::get()['people_on_site'], WPCPM_Settings::get()['agreement_max_mb'], reg_states( $between ), $GLOBALS['mailed'], WPCPM_People_Freeze::holds(), WPCPM_People_Switch::cut_short(), $GLOBALS['umeta'][64][ WPCPM_Flash::META ]['settings'] ?? null );
$busy_drawn            = html_entity_decode( next_request( static function () { return draw_settings( 'advanced' ); } ), ENT_QUOTES );

ck( 'stopped by an address held elsewhere: the record off, the rest saved, both registrations back, nobody told, the freeze holding, the way back cut short, and the notice says saved',
	$busy_saved,
	array( false, 32, array( 'waiting', 'waiting', 'already' ), array(), true, true, 'saved' ) );
ck( '   the tab it goes back to: the busy sentence as the row\'s warning, the box pointing to it, then the line it said; the warning says how to finish it, so the way back cut short is not said again under it',
	array( false !== strpos( $busy_drawn, $stop_box ), record_row_lines( $busy_drawn ) ),
	array( true, $stop_at_row( $busy_sentence ) . $plain_line . '<ul class="description"><li>Registered already emails sent: 0.</li></ul>' ) );
ck( '   the top of the tab: a summary of the stop\'s own, headed that the way back is not finished, names the record, its label leading to the box the warning describes, with the busy sentence; no summary asks for an answer to change',
	array( substr_count( $busy_drawn, $stop_summary( $busy_sentence ) ), substr_count( $busy_drawn, 'needs a change' ), count( $summaries( $busy_drawn ) ) ),
	array( 1, 0, 1 ) );
// The same person's next page, before the way back is finished: nothing kept for it, so the row says the way back was
// cut short and how to finish it, once.
$busy_later = html_entity_decode(
	next_request(
		static function () {
			draw_settings( 'advanced' );
			return next_request( static function () { return draw_settings( 'advanced' ); } );
		}
	),
	ENT_QUOTES
);
ck( '   how to finish it is said twice on that tab, in the summary and at the row; on a tab drawn later, the way back still cut short and nothing kept, once, in the line under the row, with no summary',
	array( substr_count( $busy_drawn, $clause ), substr_count( $busy_later, $clause ), record_row_lines( $busy_later ), count( $summaries( $busy_later ) ), WPCPM_People_Switch::cut_short() ),
	array( 2, 1, $cut_line, 0, true ) );

// Then a Save with the box unticked as drawn finishes it, and says so the same way.
press_tab( 'advanced', array( WPCPM_Settings::FIELD_DRAWN => array( 'people_on_site' => WPCPM_Settings::fingerprint( false ) ) ) );
$busy_finished = array( reg_states( $between ), $GLOBALS['mailed'], WPCPM_People_Freeze::holds(), array_keys( (array) get_option( WPCPM_People_Switch::OPT_STEPS, array() ) ) );
$busy_end_html = html_entity_decode( next_request( static function () { return draw_settings( 'advanced' ); } ), ENT_QUOTES );

ck( '   a Save then finishes it: the one filed already told, the freeze lifted, the sitting set aside; the tab says when the record went back and what the way back said',
	array( $busy_finished, record_row_lines( $busy_end_html ) ),
	array( array( array( 'waiting', 'waiting', 'already' ), array( array( 'padure@example.org', 'student-registration-already' ) ), false, array( 'earlier' ) ), $went_now( 0 ) . $told_lines ) );

// Stopped by the lift's row, refused: the way back's own sentence as the row's warning.
$between                       = record_between_seven_and_eight();
$GLOBALS['refuse_program_row'] = static function ( $entry ) { return 'people_frozen' === $entry['kind']; };
press_tab( 'advanced', array( 'agreement_max_mb' => '33', WPCPM_Settings::FIELD_DRAWN => array( 'people_on_site' => WPCPM_Settings::fingerprint( true ) ) ) );
$GLOBALS['refuse_program_row'] = false;
$lift_saved                    = array( WPCPM_Settings::get()['people_on_site'], WPCPM_Settings::get()['agreement_max_mb'], $GLOBALS['mailed'], WPCPM_People_Freeze::holds(), WPCPM_People_Switch::cut_short(), $GLOBALS['umeta'][64][ WPCPM_Flash::META ]['settings'] ?? null );
$lift_drawn                    = html_entity_decode( next_request( static function () { return draw_settings( 'advanced' ); } ), ENT_QUOTES );

ck( 'stopped by the lift\'s row, refused: the record off, the rest saved, the one filed already told, the freeze holding, the way back cut short, and the notice says saved',
	$lift_saved,
	array( false, 33, array( array( 'padure@example.org', 'student-registration-already' ) ), true, true, 'saved' ) );
ck( '   the tab it goes back to: the freeze not lifted and the way back not finished, as the row\'s warning, then the line it said',
	array( false !== strpos( $lift_drawn, $stop_box ), record_row_lines( $lift_drawn ) ),
	array( true, $stop_at_row( $lift_sentence ) . $plain_line . '<ul class="description"><li>Registered already email sent: 1.</li></ul>' ) );
ck( '   the top of the tab: the stop\'s own summary, headed that the way back is not finished, names the record, with the freeze not lifted; no summary asks for an answer to change',
	array( substr_count( $lift_drawn, $stop_summary( $lift_sentence ) ), substr_count( $lift_drawn, 'needs a change' ), count( $summaries( $lift_drawn ) ) ),
	array( 1, 0, 1 ) );

// Stopped by the switch's lock taken over while the way back held it: a Save's own words, which end with saving again.
$between                     = record_between_seven_and_eight();
$GLOBALS['switch_lock_lost'] = 1798423500;
press_tab( 'advanced', array( 'agreement_max_mb' => '34', WPCPM_Settings::FIELD_DRAWN => array( 'people_on_site' => WPCPM_Settings::fingerprint( true ) ) ) );
$lost_drawn                  = html_entity_decode( next_request( static function () { return draw_settings( 'advanced' ); } ), ENT_QUOTES );
$GLOBALS['switch_lock_lost'] = 0;

ck( 'stopped by the switch\'s lock taken over: the record off, the rest saved, the way back cut short; at the row the running sentence a Save reads, and no list',
	array( WPCPM_Settings::get()['people_on_site'], WPCPM_Settings::get()['agreement_max_mb'], WPCPM_People_Switch::cut_short(), record_row_lines( $lost_drawn ) ),
	array( false, 34, true, $stop_at_row( $lost_sentence ) . $plain_line ) );
ck( '   the top of the tab: the stop\'s own summary, headed that the way back is not finished, names the record, with the running sentence; no summary asks for an answer to change',
	array( substr_count( $lost_drawn, $stop_summary( $lost_sentence ) ), substr_count( $lost_drawn, 'needs a change' ), count( $summaries( $lost_drawn ) ) ),
	array( 1, 0, 1 ) );

// Stopped by two addresses held elsewhere, on a Save whose ticked Institutions' record box is refused: the count is said
// at the row and in the stop's summary, and the refused box keeps a summary of its own under its own heading.
$between = record_between_seven_and_eight();
$fourth  = WPCPM_Student_Registration::store( array( 'name' => 'Brzoza Wysoka', 'email' => 'brzoza@example.org', 'track' => 'Developer Track' ), 'waiting', array(), array() );
WPCPM_Student_Registration::set_state( $fourth, 'already' );
$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ][2]['facts']['registrations'][ $fourth ] = 'already';
$GLOBALS['locks_held']  = array( WPCPM_Student_Registration::lock_name( 'padure@example.org' ), WPCPM_Student_Registration::lock_name( 'brzoza@example.org' ) );
$GLOBALS['move_answer'] = new WP_Error( 'wpcpm_move_running', $move_sentence );
press_tab( 'advanced', array( 'agreement_max_mb' => '38', 'institutions_on_site' => '1', WPCPM_Settings::FIELD_DRAWN => array( 'people_on_site' => WPCPM_Settings::fingerprint( true ) ) ) );
$GLOBALS['locks_held']  = array();
$GLOBALS['move_answer'] = true;
$two_drawn              = html_entity_decode( next_request( static function () { return draw_settings( 'advanced' ); } ), ENT_QUOTES );
$busy_two               = '2 registrations were being changed elsewhere at that moment, so the way back is not finished. A change that was cut short holds its place for five minutes at most. Save with the box unticked, or run wp wpcredits setting set people_on_site off, to finish it.';
$two_summaries          = $summaries( $two_drawn );

ck( 'stopped by two addresses held elsewhere: the record off, the rest saved, the Institutions\' record left off, nobody told, the freeze holding, the way back cut short; at the row the busy sentence with its count of two, then the line it said',
	array( WPCPM_Settings::get()['people_on_site'], WPCPM_Settings::get()['agreement_max_mb'], WPCPM_Settings::get()['institutions_on_site'], $GLOBALS['mailed'], WPCPM_People_Freeze::holds(), WPCPM_People_Switch::cut_short(), record_row_lines( $two_drawn ) ),
	array( false, 38, false, array(), true, true, $stop_at_row( $busy_two ) . $plain_line . '<ul class="description"><li>Registered already emails sent: 0.</li></ul>' ) );
ck( '   the top of the tab: the refused box\'s summary under its own heading with its sentence and not the stop, then the stop\'s own summary with the busy sentence and its count of two',
	array( count( $two_summaries ), $two_summaries[0][0] ?? null, false !== strpos( $two_summaries[0][1] ?? '', $move_sentence ), false !== strpos( $two_summaries[0][1] ?? '', 'way back' ), substr_count( $two_drawn, $stop_summary( $busy_two ) ) ),
	array( 2, 'One answer needs a change', true, false, 1 ) );

// A Save stopped short, then the way back finished elsewhere before the tab it goes back to was drawn: the stop is no
// longer so, and neither the row nor the top of the tab says it; what the Save's way back said is still listed.
$between               = record_between_seven_and_eight();
$GLOBALS['locks_held'] = array( WPCPM_Student_Registration::lock_name( 'padure@example.org' ) );
press_tab( 'advanced', array( 'agreement_max_mb' => '36', WPCPM_Settings::FIELD_DRAWN => array( 'people_on_site' => WPCPM_Settings::fingerprint( true ) ) ) );
$GLOBALS['locks_held'] = array();
$stale_cut_short       = WPCPM_People_Switch::cut_short();
WPCPM_People_Switch::off( 3 );
$stale_drawn = html_entity_decode( next_request( static function () { return draw_settings( 'advanced' ); } ), ENT_QUOTES );

ck( 'a Save stopped short, then the way back finished elsewhere before its tab was drawn: no warning at the row, the box not marked, no summary at the top; when the record went back, then the line the Save\'s way back said',
	array( $stale_cut_short, WPCPM_People_Switch::cut_short(), record_row_lines( $stale_drawn ), substr_count( $stale_drawn, 'wpcpm-field__problem' ), substr_count( $stale_drawn, 'aria-invalid' ), substr_count( $stale_drawn, 'wpcpm-errors' ) ),
	array( true, false, $went_now( 0 ) . '<ul class="description"><li>Registered already emails sent: 0.</li></ul>', 0, 0, 0 ) );

// The record on with a way back cut short before its setting's write, and a tab drawn before the switch turned it on,
// posted with the box unticked as drawn: the Save leaves the record on and runs nothing of the way back.
store_settings( array_merge( $defaults, array( 'people_on_site' => true ) ) );
$GLOBALS['program_rows']                           = array();
$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] = record_steps() + array( 'back' => array( 'at' => 1798425000, 'by' => 3, 'kept' => 2 ) );
$on_cut_steps                                      = get_option( WPCPM_People_Switch::OPT_STEPS );
unset( $GLOBALS['umeta'][64][ WPCPM_Flash::META ][ WPCPM_Settings_Screen::way_back_channel( 'advanced' ) ] );
press_tab( 'advanced', array( 'agreement_max_mb' => '37', WPCPM_Settings::FIELD_DRAWN => array( 'people_on_site' => WPCPM_Settings::fingerprint( false ) ) ) );

ck( 'the record on with a way back cut short, and a tab drawn before the switch posted with the box unticked: the record left on, the rest saved, no row, the steps as they were, nothing kept for the tab of a way back',
	array( WPCPM_Settings::get()['people_on_site'], WPCPM_Settings::get()['agreement_max_mb'], $GLOBALS['program_rows'], get_option( WPCPM_People_Switch::OPT_STEPS ) === $on_cut_steps, $GLOBALS['umeta'][64][ WPCPM_Flash::META ][ WPCPM_Settings_Screen::way_back_channel( 'advanced' ) ] ?? null ),
	array( true, 37, array(), true, null ) );

// The record written off by hand after step 7: the row says so, and a Save with the box unticked finishes it as a way
// back, told and lifted as between steps 7 and 8.
$between      = record_between_seven_and_eight( false );
$outside_html = html_entity_decode( next_request( static function () { return draw_settings( 'advanced' ); } ), ENT_QUOTES );
press_tab( 'advanced', array( 'agreement_max_mb' => '35', WPCPM_Settings::FIELD_DRAWN => array( 'people_on_site' => WPCPM_Settings::fingerprint( false ) ) ) );
$outside_saved = array(
	WPCPM_Settings::get()['people_on_site'],
	WPCPM_Settings::get()['agreement_max_mb'],
	WPCPM_Settings::get()['checker_skip_airtable'],
	reg_states( $between ),
	$GLOBALS['mailed'],
	WPCPM_People_Freeze::holds(),
	array_map( static function ( $row ) { return array( $row['kind'], $row['data'], $row['actor'] ); }, $GLOBALS['program_rows'] ),
	array_keys( (array) get_option( WPCPM_People_Switch::OPT_STEPS, array() ) ),
	$GLOBALS['umeta'][64][ WPCPM_Flash::META ]['settings'] ?? null,
);
$outside_end_html = html_entity_decode( next_request( static function () { return draw_settings( 'advanced' ); } ), ENT_QUOTES );

ck( 'the record written off by hand after step 7: the row says the setting was turned off outside the switch and how to finish the way back',
	record_row_lines( $outside_html ),
	$outside_line );
ck( '   a Save with the box unticked finishes it as a way back: the rest saved, step 6\'s value put back, both registrations back, the one filed already told, the freeze lifted, the two rows, the sitting set aside, and the notice says saved',
	$outside_saved,
	array( false, 35, false, array( 'waiting', 'waiting', 'already' ), array( array( 'padure@example.org', 'student-registration-already' ) ), false, array( array( 'people_moved', array( 'to' => 'airtable' ), 64 ), array( 'people_frozen', array( 'state' => 'off', 'until' => 1798423200, 'why' => 'back' ), 64 ) ), array( 'earlier' ), 'saved' ) );
ck( '   the tab it goes back to: when the record went back, then what the way back said after its counts',
	record_row_lines( $outside_end_html ),
	$went_now( 0 ) . $told_lines );

// Written off by hand after step 7, a Save with the box unticked finishing its way back is refused: a read under the
// switch's lock that fails, or the lock held elsewhere. Nothing of the way back is written and it is still owed, so the
// refusal is the way back's stop, under the stop's own heading with the item's own sentence, and no answer is asked to
// change; the row says the sentence, then how to finish the way back.
$unread_sentence = 'The setting could not be read just now, so the switch wrote nothing. Try again in a while.';
foreach ( array( WPCPM_People_Switch::OPT_STEPS => 'the steps\' row', WPCPM_Settings::OPT_NAME => 'the setting\'s row' ) as $row => $named ) {
	$between                   = record_between_seven_and_eight( false );
	$GLOBALS['wpdb_fail_read'] = $row;
	press_tab( 'advanced', array( 'agreement_max_mb' => '39', WPCPM_Settings::FIELD_DRAWN => array( 'people_on_site' => WPCPM_Settings::fingerprint( false ) ) ) );
	$GLOBALS['wpdb_fail_read'] = '';
	$unread_saved              = array( WPCPM_Settings::get()['people_on_site'], WPCPM_Settings::get()['agreement_max_mb'], reg_states( $between ), $GLOBALS['program_rows'], array_keys( (array) get_option( WPCPM_People_Switch::OPT_STEPS, array() ) ), WPCPM_People_Switch::turned_off_outside(), $GLOBALS['umeta'][64][ WPCPM_Flash::META ]['settings'] ?? null );
	$unread_drawn              = html_entity_decode( next_request( static function () { return draw_settings( 'advanced' ); } ), ENT_QUOTES );

	ck( 'written off by hand after step 7, a Save with the box unticked, a read of ' . $named . ' that fails under the switch\'s lock: the record off, the rest saved, the registrations as they were, no row, the steps as they were, the way back still owed, and the notice says saved',
		$unread_saved,
		array( false, 39, array( 'written', 'written', 'already' ), array(), array( 1, 2, 3, 4, 5, 6, 7, 'kept' ), true, 'saved' ) );
	ck( '   the top of the tab: the stop\'s own summary, once, headed that the way back is not finished, with the item\'s own sentence; no summary asks for an answer to change; at the row the sentence, the box pointing to it, then the line that says how to finish the way back',
		array( substr_count( $unread_drawn, $stop_summary( $unread_sentence ) ), substr_count( $unread_drawn, '>The way back is not finished<' ), substr_count( $unread_drawn, 'needs a change' ), count( $summaries( $unread_drawn ) ), false !== strpos( $unread_drawn, $stop_box ), record_row_lines( $unread_drawn ) ),
		array( 1, 1, 0, 1, true, $stop_at_row( $unread_sentence ) . $outside_line ) );
}

// Then a Save that reads the rows finishes it, and the tab says what that way back said, to the students sync. The tab
// drawn in between took what the refused Save left.
$GLOBALS['umeta'][64][ WPCPM_Flash::META ] = array();
press_tab( 'advanced', array( WPCPM_Settings::FIELD_DRAWN => array( 'people_on_site' => WPCPM_Settings::fingerprint( false ) ) ) );
$unread_end_html = html_entity_decode( next_request( static function () { return draw_settings( 'advanced' ); } ), ENT_QUOTES );
ck( '   a Save then finishes it: both registrations back, the one filed already told, the freeze lifted, the sitting set aside; the tab says when the record went back and what the way back said, with no summary',
	array( reg_states( $between ), $GLOBALS['mailed'], WPCPM_People_Freeze::holds(), array_keys( (array) get_option( WPCPM_People_Switch::OPT_STEPS, array() ) ), record_row_lines( $unread_end_html ), count( $summaries( $unread_end_html ) ) ),
	array( array( 'waiting', 'waiting', 'already' ), array( array( 'padure@example.org', 'student-registration-already' ) ), false, array( 'earlier' ), $went_now( 0 ) . $told_lines, 0 ) );

$between                      = record_between_seven_and_eight( false );
$GLOBALS['switch_lock_until'] = 1798423500;
press_tab( 'advanced', array( 'agreement_max_mb' => '40', WPCPM_Settings::FIELD_DRAWN => array( 'people_on_site' => WPCPM_Settings::fingerprint( false ) ) ) );
$GLOBALS['switch_lock_until'] = 0;
$held_saved                   = array( WPCPM_Settings::get()['people_on_site'], WPCPM_Settings::get()['agreement_max_mb'], reg_states( $between ), $GLOBALS['program_rows'], WPCPM_People_Switch::turned_off_outside(), $GLOBALS['umeta'][64][ WPCPM_Flash::META ]['settings'] ?? null );
$held_drawn                   = html_entity_decode( next_request( static function () { return draw_settings( 'advanced' ); } ), ENT_QUOTES );

ck( 'written off by hand after step 7, a Save with the box unticked while another process holds the switch\'s lock: the record off, the rest saved, the registrations as they were, no row, the way back still owed, and the notice says saved',
	$held_saved,
	array( false, 40, array( 'written', 'written', 'already' ), array(), true, 'saved' ) );
ck( '   the top of the tab: the stop\'s own summary, once, headed that the way back is not finished, with the running sentence a Save reads; no summary asks for an answer to change; at the row the sentence, then the line that says how to finish the way back',
	array( substr_count( $held_drawn, $stop_summary( $lost_sentence ) ), substr_count( $held_drawn, '>The way back is not finished<' ), substr_count( $held_drawn, 'needs a change' ), count( $summaries( $held_drawn ) ), record_row_lines( $held_drawn ) ),
	array( 1, 1, 0, 1, $stop_at_row( $lost_sentence ) . $outside_line ) );

// A way back cut short by a busy stop, then a Save with the box unticked refused the same two ways: the refusal says
// only why this Save did nothing, so the row still says the way back was cut short and how to finish it, as it says the
// setting was turned off outside the switch.
foreach ( array( 'read' => $unread_sentence, 'lock' => $lost_sentence ) as $kind => $refusal ) {
	record_between_seven_and_eight();
	$GLOBALS['locks_held'] = array( WPCPM_Student_Registration::lock_name( 'padure@example.org' ) );
	press_tab( 'advanced', array( 'agreement_max_mb' => '36', WPCPM_Settings::FIELD_DRAWN => array( 'people_on_site' => WPCPM_Settings::fingerprint( true ) ) ) );
	$GLOBALS['locks_held'] = array();
	// The tab drawn in between took what the busy Save left.
	$GLOBALS['umeta'][64][ WPCPM_Flash::META ] = array();
	if ( 'read' === $kind ) {
		$GLOBALS['wpdb_fail_read'] = WPCPM_Settings::OPT_NAME;
	} else {
		$GLOBALS['switch_lock_until'] = 1798423500;
	}
	press_tab( 'advanced', array( 'agreement_max_mb' => '41', WPCPM_Settings::FIELD_DRAWN => array( 'people_on_site' => WPCPM_Settings::fingerprint( false ) ) ) );
	$GLOBALS['wpdb_fail_read']    = '';
	$GLOBALS['switch_lock_until'] = 0;
	$cut_refused_saved            = array( WPCPM_Settings::get()['people_on_site'], WPCPM_Settings::get()['agreement_max_mb'], WPCPM_People_Switch::cut_short(), $GLOBALS['umeta'][64][ WPCPM_Flash::META ]['settings'] ?? null );
	$cut_refused_drawn            = html_entity_decode( next_request( static function () { return draw_settings( 'advanced' ); } ), ENT_QUOTES );

	ck( 'a way back cut short by a busy stop, then a Save with the box unticked refused by ' . ( 'read' === $kind ? 'a read of the setting\'s row that fails under the switch\'s lock' : 'another process holding the switch\'s lock' ) . ': the record off, the rest saved, the way back still cut short, and the notice says saved; the stop\'s own summary once with the refusal\'s sentence, no summary asks for an answer to change; at the row the sentence, then the line that says the way back was cut short and how to finish it',
		array( $cut_refused_saved, substr_count( $cut_refused_drawn, $stop_summary( $refusal ) ), substr_count( $cut_refused_drawn, 'needs a change' ), count( $summaries( $cut_refused_drawn ) ), record_row_lines( $cut_refused_drawn ) ),
		array( array( false, 41, true, 'saved' ), 1, 0, 1, $stop_at_row( $refusal ) . $cut_line ) );
}

// The registrations and the freeze as the rest of the suite found them.
$GLOBALS['posts']  = array();
$GLOBALS['pmeta']  = array();
$GLOBALS['mailed'] = array();
unset( $GLOBALS['signed_in'] );

$on_site_command = 'Turn the students\' and mentors\' record on with wp wpcredits people_switch: it runs in steps that must be able to resume.';

store_settings( $defaults );
$GLOBALS['signed_in']   = 64;
$GLOBALS['program_rows'] = array();
press_tab( 'advanced', array( 'people_on_site' => '1', 'agreement_max_mb' => '20' ) );

ck( 'a Save with the box ticked while stored off leaves it off, saves the tab\'s other settings, keeps the command\'s sentence for the row, and writes no history',
    array(
        WPCPM_Settings::get()['people_on_site'],
        WPCPM_Settings::get()['agreement_max_mb'],
        next_request( static function () { return WPCPM_Flash::kept( WPCPM_Settings_Screen::kept_form( 'advanced' ) )['problems']; } ),
        $GLOBALS['umeta'][64][ WPCPM_Flash::META ]['settings'] ?? null,
        $GLOBALS['program_rows'],
    ),
    array( false, 20, array( 'people_on_site' => $on_site_command ), 'saved-except', array() ) );

store_settings( $defaults );
press_tab( 'advanced', array( 'people_on_site' => '1' ) );
$on_site_refused_drawn = html_entity_decode( next_request( static function () { return draw_settings( 'advanced' ); } ), ENT_QUOTES );

ck( 'and the tab it goes back to says the sentence, with the box drawn unticked',
    array( false !== strpos( $on_site_refused_drawn, $on_site_command ), 1 === preg_match( '#name="people_on_site" value="1"> #', $on_site_refused_drawn ) ),
    array( true, true ) );

store_settings( array_merge( $defaults, array( 'people_on_site' => true ) ) );
$GLOBALS['program_rows'] = array();
press_tab( 'advanced', array( 'agreement_max_mb' => '25', WPCPM_Settings::FIELD_DRAWN => array( 'people_on_site' => WPCPM_Settings::fingerprint( true ) ) ) );

ck( 'a Save with the box unticked while stored on runs the way back: one people_moved row, data to airtable; the setting off and the rest saved',
    array(
        WPCPM_Settings::get()['people_on_site'],
        WPCPM_Settings::get()['agreement_max_mb'],
        array_map( static function ( $row ) { return array( $row['kind'], $row['data'], $row['actor'], $row['ground'] ); }, $GLOBALS['program_rows'] ),
        $GLOBALS['umeta'][64][ WPCPM_Flash::META ]['settings'] ?? null,
        WPCPM_Settings::last_kept(),
    ),
    array( false, 25, array( array( 'people_moved', array( 'to' => 'airtable' ), 64, 'manager' ) ), 'saved', array() ) );

store_settings( array_merge( $defaults, array( 'people_on_site' => true ) ) );
$GLOBALS['program_rows'] = array();
$GLOBALS['refuse_program_row'] = true;
press_tab( 'advanced', array( 'agreement_max_mb' => '26' ) );
$GLOBALS['refuse_program_row'] = false;

ck( 'the way back\'s row refused: the setting stays on with the history\'s sentence for the row, and the rest is saved',
    array(
        WPCPM_Settings::get()['people_on_site'],
        WPCPM_Settings::get()['agreement_max_mb'],
        next_request( static function () { return WPCPM_Flash::kept( WPCPM_Settings_Screen::kept_form( 'advanced' ) )['problems']; } ),
        $GLOBALS['program_rows'],
    ),
    array( true, 26, array( 'people_on_site' => 'The change could not be written to the history, so it was not made. Try again in a while.' ), array() ) );

// A box posted as the page drew it is no change, whatever the stored value is now: nothing is asked or written.
store_settings( array_merge( $defaults, array( 'people_on_site' => true ) ) );
$GLOBALS['program_rows'] = array();
press_tab( 'advanced', array( 'people_on_site' => '1', WPCPM_Settings::FIELD_DRAWN => array( 'people_on_site' => WPCPM_Settings::fingerprint( true ) ) ) );
$as_drawn = array( WPCPM_Settings::get()['people_on_site'], $GLOBALS['program_rows'] );
store_settings( array_merge( $defaults, array( 'people_on_site' => true ) ) );
press_tab( 'advanced', array( WPCPM_Settings::FIELD_DRAWN => array( 'people_on_site' => WPCPM_Settings::fingerprint( false ) ) ) );
$as_drawn[] = WPCPM_Settings::get()['people_on_site'];
$as_drawn[] = $GLOBALS['program_rows'];
store_settings( $defaults );
press_tab( 'advanced', array( 'people_on_site' => '1', WPCPM_Settings::FIELD_DRAWN => array( 'people_on_site' => WPCPM_Settings::fingerprint( true ) ) ) );
$as_drawn[] = WPCPM_Settings::get()['people_on_site'];
$as_drawn[] = $GLOBALS['umeta'][64][ WPCPM_Flash::META ]['settings'] ?? null;

ck( 'a box posted as drawn changes nothing: on and ticked, or drawn off while stored on, or drawn on while stored off, writes no row and keeps the stored value',
    $as_drawn,
    array( true, array(), true, array(), false, 'saved' ) );

// A tab drawn before the switch turned the record on, saved after it: the box comes back unticked, as it was drawn.
// The record stays on, the rest of the tab is saved, the way back is not run, and the tab says why in the setting's
// own words, at the row and in the warning at its top.
$stale_sentence   = 'The students\' and mentors\' record was turned on after this page was drawn, so it was left on.';
$changed_sentence = 'Changed elsewhere after this page was opened, so the value saved then is shown and yours was not saved. Check it, and save again if yours should win.';

store_settings( array_merge( $defaults, array( 'people_on_site' => true ) ) );
$GLOBALS['program_rows'] = array();
press_tab( 'advanced', array( 'agreement_max_mb' => '27', WPCPM_Settings::FIELD_DRAWN => array( 'people_on_site' => WPCPM_Settings::fingerprint( false ) ) ) );
$stale_saved = array(
	WPCPM_Settings::get()['people_on_site'],
	WPCPM_Settings::get()['agreement_max_mb'],
	$GLOBALS['program_rows'],
	$GLOBALS['umeta'][64][ WPCPM_Flash::META ]['settings'] ?? null,
	next_request( static function () { return WPCPM_Flash::kept( WPCPM_Settings_Screen::kept_form( 'advanced' ) )['problems']; } ),
);
$stale_drawn = html_entity_decode( next_request( static function () { return draw_settings( 'advanced' ); } ), ENT_QUOTES );

ck( 'a tab drawn while the record was off, saved with the box unticked once it is on: the record stays on, the rest of the tab is saved, the way back is not run, no row is written, and nothing is refused',
    $stale_saved,
    array( true, 27, array(), 'saved', array() ) );

ck( 'the tab it goes back to says why in the warning at its top, the row\'s name leading to the box, and at the row, with the box drawn ticked; the sentence letter for letter, twice, and not the one of a setting changed elsewhere',
    array(
        false !== strpos( $stale_drawn, '<div class="wpcpm-errors notice notice-warning inline" role="alert" tabindex="-1"><h2 class="wpcpm-errors__title">One setting changed since you opened this page</h2><ul class="wpcpm-errors__list"><li><a href="#wpcpm-people_on_site">Students\' and mentors\' record</a>: ' . $stale_sentence . '</li></ul></div>' ),
        1 === preg_match( '#<input type="checkbox" id="wpcpm-people_on_site" aria-invalid="true" aria-describedby="wpcpm-people_on_site-problem" name="people_on_site" value="1"[^>]*checked[^>]*> The site keeps the record</label><p class="wpcpm-field__problem" id="wpcpm-people_on_site-problem">' . preg_quote( $stale_sentence, '#' ) . '</p><p class="description">#', $stale_drawn ),
        substr_count( $stale_drawn, $stale_sentence ),
        substr_count( $stale_drawn, $changed_sentence ),
    ),
    array( true, true, 2, 0 ) );

ck( 'and it draws no second box, which would offer a way back nobody asked for', substr_count( $stale_drawn, 'people_on_site_back' ), 0 );

// Another setting of the tab changed elsewhere in the same Save keeps its own sentence beside the record's.
store_settings( array_merge( $defaults, array( 'people_on_site' => true, 'agreement_max_mb' => 14 ) ) );
press_tab( 'advanced', array( 'agreement_max_mb' => '28', WPCPM_Settings::FIELD_DRAWN => array( 'people_on_site' => WPCPM_Settings::fingerprint( false ), 'agreement_max_mb' => WPCPM_Settings::fingerprint( 10 ) ) ) );
$stale_both = html_entity_decode( next_request( static function () { return draw_settings( 'advanced' ); } ), ENT_QUOTES );

ck( 'with another setting of the tab changed elsewhere in the same Save: two settings in the warning, each with its own sentence, and both stored values kept',
    array( WPCPM_Settings::get()['people_on_site'], WPCPM_Settings::get()['agreement_max_mb'], false !== strpos( $stale_both, 'Two settings changed since you opened this page' ), substr_count( $stale_both, $stale_sentence ), substr_count( $stale_both, $changed_sentence ) ),
    array( true, 14, true, 2, 2 ) );

// The box ticked on a tab drawn before the switch, and a box left unticked while the record is off, say nothing.
store_settings( array_merge( $defaults, array( 'people_on_site' => true ) ) );
press_tab( 'advanced', array( 'people_on_site' => '1', WPCPM_Settings::FIELD_DRAWN => array( 'people_on_site' => WPCPM_Settings::fingerprint( false ) ) ) );
$not_stale = array( WPCPM_Settings::get()['people_on_site'], substr_count( next_request( static function () { return draw_settings( 'advanced' ); } ), 'was turned on after this page was drawn' ) );
store_settings( $defaults );
press_tab( 'advanced', array( WPCPM_Settings::FIELD_DRAWN => array( 'people_on_site' => WPCPM_Settings::fingerprint( false ) ) ) );
$not_stale[] = WPCPM_Settings::get()['people_on_site'];
$not_stale[] = substr_count( next_request( static function () { return draw_settings( 'advanced' ); } ), 'was turned on after this page was drawn' );

ck( 'ticked on a tab drawn before the switch, the record stays on and nothing is said; unticked as drawn while the record is off, it stays off and nothing is said',
    $not_stale,
    array( true, 0, false, 0 ) );

// The switch's lock held by another process when the box is unticked: the refusal at the row is a Save's, not a
// command's. It ends with what a person who pressed Save does next, and the command's own sentence is as it was.
store_settings( array_merge( $defaults, array( 'people_on_site' => true ) ) );
$GLOBALS['program_rows']      = array();
$GLOBALS['switch_lock_until'] = 1798423500;
press_tab( 'advanced', array( 'agreement_max_mb' => '29', WPCPM_Settings::FIELD_DRAWN => array( 'people_on_site' => WPCPM_Settings::fingerprint( true ) ) ) );
$running_at_row               = next_request( static function () { return WPCPM_Flash::kept( WPCPM_Settings_Screen::kept_form( 'advanced' ) )['problems']; } );
$running_command              = WPCPM_People_Switch::off( 3 );
$GLOBALS['switch_lock_until'] = 0;

ck( 'the box unticked while another process holds the switch\'s lock: the record stays on, the rest of the tab is saved, no row, and the sentence kept for the row ends "Wait, then save again."; the command\'s own ends "run the command again"',
    array( WPCPM_Settings::get()['people_on_site'], WPCPM_Settings::get()['agreement_max_mb'], $GLOBALS['program_rows'], $running_at_row, $running_command instanceof WP_Error ? array( $running_command->get_error_code(), $running_command->get_error_message() ) : $running_command ),
    array(
        true,
        29,
        array(),
        array( 'people_on_site' => 'The switch is running in another process, or one that stopped still holds its place until Monday 28 December, 02:05' . "\u{00A0}" . 'UTC. Wait, then save again.' ),
        array( 'wpcpm_people_switch_running', 'The switch is running in another process, or one that stopped still holds its place until Monday 28 December, 02:05' . "\u{00A0}" . 'UTC. Wait, then run the command again.' ),
    ) );

// A Save of another tab while the record is on carries no box of it, and says nothing of it.
store_settings( array_merge( $defaults, array( 'people_on_site' => true ) ) );
press_tab( 'institutions', array() );

ck( 'a Save of another tab while the record is on leaves it on and keeps no warning for that tab',
    array( WPCPM_Settings::get()['people_on_site'], next_request( static function () { return WPCPM_Flash::take( WPCPM_Settings_Screen::kept_channel( 'institutions' ) ); } ) ),
    array( true, '' ) );

// A box refused, ticked while the record is off, says its sentence at the row too, the row's name in the summary
// leading to the box.
store_settings( $defaults );
press_tab( 'advanced', array( 'people_on_site' => '1' ) );
$refused_at_row = html_entity_decode( next_request( static function () { return draw_settings( 'advanced' ); } ), ENT_QUOTES );

ck( 'a ticked box refused says the command\'s sentence at the row as well, and the summary\'s line leads to the box',
    array(
        1 === preg_match( '#<input type="checkbox" id="wpcpm-people_on_site" aria-invalid="true" aria-describedby="wpcpm-people_on_site-problem" name="people_on_site" value="1"> The site keeps the record</label><p class="wpcpm-field__problem" id="wpcpm-people_on_site-problem">' . preg_quote( $on_site_command, '#' ) . '</p>#', $refused_at_row ),
        false !== strpos( $refused_at_row, '<a href="#wpcpm-people_on_site">Students\' and mentors\' record</a>: ' . $on_site_command ),
    ),
    array( true, true ) );
ck( '   under the answers\' own heading, not the way back\'s: the box was ticked, so no way back was asked',
    array( count( $summaries( $refused_at_row ) ), $summaries( $refused_at_row )[0][0] ?? null, substr_count( $refused_at_row, '>The way back is not finished<' ) ),
    array( 1, 'One answer needs a change', 0 ) );

// Both records' switches changed in one Save of the tab.
store_settings( $defaults );
$GLOBALS['program_rows'] = array();
$GLOBALS['move_asked']   = 0;
$GLOBALS['move_answer']  = new WP_Error( 'wpcpm_move_running', $move_sentence );
press_tab( 'advanced', array( 'people_on_site' => '1', 'institutions_on_site' => '1', 'agreement_max_mb' => '21' ) );

ck( 'both boxes ticked, the institutions\' change refused: both stay off, each keeps its own sentence, the rest of the tab is saved, no row',
    array(
        WPCPM_Settings::get()['people_on_site'],
        WPCPM_Settings::get()['institutions_on_site'],
        WPCPM_Settings::get()['agreement_max_mb'],
        $GLOBALS['move_asked'],
        next_request( static function () { return WPCPM_Flash::kept( WPCPM_Settings_Screen::kept_form( 'advanced' ) )['problems']; } ),
        $GLOBALS['program_rows'],
    ),
    array( false, false, 21, 1, array( 'institutions_on_site' => $move_sentence, 'people_on_site' => $on_site_command ), array() ) );

store_settings( array_merge( $defaults, array( 'people_on_site' => true ) ) );
$GLOBALS['program_rows']    = array();
$GLOBALS['move_asked']      = 0;
$GLOBALS['move_asked_with'] = array();
$GLOBALS['move_answer']     = true;
press_tab( 'advanced', array( 'institutions_on_site' => '1', WPCPM_Settings::FIELD_DRAWN => array( 'people_on_site' => WPCPM_Settings::fingerprint( true ) ) ) );

ck( 'the people box unticked while the institutions\' is ticked: the way back runs first, so the institutions\' record is asked with the students\' and mentors\' already off and its row written; then the institutions\' record turns on',
    array(
        WPCPM_Settings::get()['people_on_site'],
        WPCPM_Settings::get()['institutions_on_site'],
        $GLOBALS['move_asked_with'],
        array_map( static function ( $row ) { return array( $row['kind'], $row['data'] ); }, $GLOBALS['program_rows'] ),
        $GLOBALS['umeta'][64][ WPCPM_Flash::META ]['settings'] ?? null,
    ),
    array( false, true, array( array( false, 1 ) ), array( array( 'people_moved', array( 'to' => 'airtable' ) ) ), 'saved' ) );

store_settings( array_merge( $defaults, array( 'people_on_site' => true, 'institutions_on_site' => true ) ) );
$GLOBALS['program_rows']       = array();
$GLOBALS['debts_forgotten']    = array();
$GLOBALS['refuse_program_row'] = true;
press_tab( 'advanced', array( 'agreement_max_mb' => '22', WPCPM_Settings::FIELD_DRAWN => array( 'people_on_site' => WPCPM_Settings::fingerprint( true ), 'institutions_on_site' => WPCPM_Settings::fingerprint( true ) ) ) );
$GLOBALS['refuse_program_row'] = false;

ck( 'both boxes unticked, the way back refused: the students\' and mentors\' record stays on with the history\'s sentence, the institutions\' is refused in its own sentence, and the rest of the tab is saved',
    array(
        WPCPM_Settings::get()['people_on_site'],
        WPCPM_Settings::get()['institutions_on_site'],
        WPCPM_Settings::get()['agreement_max_mb'],
        count( $GLOBALS['debts_forgotten'] ),
        next_request( static function () { return WPCPM_Flash::kept( WPCPM_Settings_Screen::kept_form( 'advanced' ) )['problems']; } ),
        $GLOBALS['umeta'][64][ WPCPM_Flash::META ]['settings'] ?? null,
    ),
    array( true, true, 22, 0, array( 'institutions_on_site' => 'The institutions\' record stays on the site: this cannot be turned off.', 'people_on_site' => 'The change could not be written to the history, so it was not made. Try again in a while.' ), 'saved-except' ) );

$GLOBALS['move_answer'] = true;

// Off: the tab as it ships draws what it drew before the row was added, but for the row and its fingerprint.
store_settings( $defaults );
$GLOBALS['program_rows'] = array();
press_tab( 'advanced', array( 'agreement_max_mb' => '12' ) );

ck( 'off: a Save with the box as drawn asks nothing and writes no row, and saves the rest',
    array( WPCPM_Settings::get()['people_on_site'], WPCPM_Settings::get()['agreement_max_mb'], $GLOBALS['program_rows'], $GLOBALS['umeta'][64][ WPCPM_Flash::META ]['settings'] ?? null ),
    array( false, 12, array(), 'saved' ) );

store_settings( $defaults );

ck( 'off: the Advanced tab with every setting as it ships is the drawing before the row was added, but for the row and its fingerprint',
    md5( tab_without_record_row( draw_settings( 'advanced' ) ) ),
    '0cb25695dff3b865f389c446491b2b2b' );

// And with the row left in: the whole tab, the record's row and its fingerprint included, is byte for byte the drawing
// taken before the row could carry a sentence kept for it.
ck( 'off: the whole Advanced tab with every setting as it ships, the record\'s row included, is byte for byte the drawing taken before the row drew a kept sentence',
    md5( draw_settings( 'advanced' ) ),
    'a84b489076c4c0693eefbd047403f835' );

unset( $GLOBALS['signed_in'] );
store_settings( $defaults );

// Where each Save goes: back to the tab it was pressed on, and from a tool's Settings section to the
// tool's own screen, where the section is.
$went = array();
$want = array();

foreach ( array_keys( $scopes ) as $scope ) {
	store_settings( $defaults );
	press_tab( $scope, array() );

	$went[ $scope ] = $GLOBALS['redirected_to'];
	$want[ $scope ] = 0 === strpos( $scope, 'tool:' ) ? $keeping[ substr( $scope, strlen( 'tool:' ) ) ] : $settings_home . '&tab=' . $scope;
}

ck( 'Save on each tab goes back to that tab, and in a tool\'s Settings section to the tool\'s own screen', $went, $want );

// A tool taken out of the registry, as a site's filter may, has no screen to go back to: its scope's
// Save, from a page drawn before, is saved as ever and goes back to the Settings screen, whose notice
// names no tool it cannot find.
store_settings( $defaults );
WPCPM_Tools::$removed = array( 'handbook' );
press_tab( 'tool:handbook', array( 'handbook_limit' => '35' ) );
$unregistered         = array( WPCPM_Settings::get()['handbook_limit'], $GLOBALS['redirected_to'], WPCPM_Settings_Screen::settings_messages( 'tool:handbook' )['saved'] );
WPCPM_Tools::$removed = array();

ck( 'the Save of a tool that is not registered is saved, goes back to the Settings screen, and names no tool',
    $unregistered, array( 35, $settings_home, array( 'success', 'Settings saved.' ) ) );

// And the notice it leaves is read there: on the tool's screen, above its Settings section, naming the
// tool. A flash is read once a request, so each tool's is read by a person of its own.
$notices = array();
$signed  = 10;

foreach ( array_keys( $keeping ) as $id ) {
	$GLOBALS['signed_in'] = ++$signed;
	store_settings( $defaults );
	press_tab( 'tool:' . $id, array() );

	$html           = draw_tool_settings( $id );
	$notices[ $id ] = preg_match( '#^<div class="notice notice-success is-dismissible"><p>([^<]*)</p></div><div class="wpcpm-card"><h2 id="settings">Settings</h2>#', $html, $said ) ? $said[1] : null;
}

unset( $GLOBALS['signed_in'] );

ck( 'and the notice a tool\'s Save leaves is printed on the tool\'s screen, above its Settings section, naming the tool',
    $notices,
    array(
        'mentor-status-checker' => 'Settings saved for the Mentor Status Checker tool.',
        'duplicate-finder'      => 'Settings saved for the Student Duplicate Finder tool.',
        'handbook'              => 'Settings saved for the Need help? tool.',
        'emails'                => 'Settings saved for the Emails tool.',
    ) );

$GLOBALS['umeta'] = array();

echo "\n=== A setting that holds a choice from a known list is drawn from the list ===\n";

// The Settings design of 28 September 2026: the settings typed by hand although each holds a
// choice from a known list are drawn as selects and checkbox lists, each falling back to the text
// input it replaced when its list cannot be read. bin/test-settings-choices.php draws each through
// the real screen with its list answering and refused; this pins which row helper draws which
// setting, the Settings screen's and the tools' Settings sections', so a field moved back to a typed
// input fails here by name.
$drawn_by = array();

foreach ( array( 'text_row', 'select_row', 'checklist_row', 'reviewers_row' ) as $helper ) {
	preg_match_all( "/WPCPM_Settings_Rows::" . $helper . "\(\s*\n?\s*'([a-z_]+)'/", $forms_source, $m );

	$drawn_by[ $helper ] = array_values( array_unique( $m[1] ) );
	sort( $drawn_by[ $helper ] );
}

$chosen = array( 'base_id', 'mentors_table', 'reports_table', 'students_table', 'institutions_table', 'teams_table', 'tutors_table', 'feedback_table', 'countries_table', 'institutions_name_field', 'teams_name_field', 'countries_name_field', 'mentor_status', 'checker_source_status', 'checker_target_status', 'institution_new_stage' );
// The quiet students switch (Off, Preview, On) is a select of its own, a list of three, not a choice from Airtable.
$offered_by_select = array_merge( $chosen, array( 'handbook_model', 'handbook_backup_model', 'student_flags_mode' ) );
sort( $chosen );
sort( $offered_by_select );

ck( 'the base, the eight tables, the three name columns, the three statuses and the starting stage are each one choice of a select, and the quiet students switch, and the model too once the provider lists models to choose from',
    $drawn_by['select_row'], $offered_by_select );

// The provider lists no models, so the only list there could be is the default beside the model
// saved, which looks like a choice and offers none. The field is the text input it always was,
// holding the model saved.
store_settings( array_merge( $defaults, array( 'handbook_model' => 'gemini-2.5-flash' ) ) );
$model_row = draw_tool_settings( 'handbook' );
store_settings( $defaults );

ck( 'the model is typed while the provider lists no models, the field holding the model saved, with no select',
    array( false !== strpos( $model_row, '<input type="text" id="wpcpm-handbook_model" name="handbook_model" value="gemini-2.5-flash" class="regular-text" autocomplete="off" />' ), preg_match( '#<select\b[^>]*name="handbook_model"#', $model_row ) ),
    array( true, 0 ) );
ck( 'the two status lists and the pipeline stages are checkbox lists',
    $drawn_by['checklist_row'], array( 'institution_active_stages', 'past_statuses', 'student_registration_stages', 'student_statuses' ) );
ck( 'the five reviewer lists, the interest from students\' since 1.123.64, are the program managers to tick, with a line for other addresses',
    $drawn_by['reviewers_row'], array( 'agreement_notify', 'mentor_notify', 'report_notify', 'sponsor_notify', 'student_interest_notify' ) );
// The reviewer lists are drawn by the two helpers every other field is, not by markup of their own:
// the program managers through the checkbox list, and with nobody to list, the text input.
$rows_source      = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-settings-rows.php' );
$reviewers_source = method_source( $rows_source, 'reviewers_row' );

ck( 'a reviewer list is drawn through the checkbox list and the text input rows, and prints no input of its own',
    array( false !== strpos( $reviewers_source, 'self::checklist_row(' ), false !== strpos( $reviewers_source, 'self::text_row(' ), false !== strpos( $reviewers_source, '<input' ), false !== strpos( $reviewers_source, '<fieldset' ) ),
    array( true, true, false, false ) );


ck( 'and the course title and slug are still typed, since learn.wordpress.org has no list to read them from',
    array( in_array( 'checker_course_title', $drawn_by['text_row'], true ), in_array( 'checker_course_slug', $drawn_by['text_row'], true ) ),
    array( true, true ) );

// The save's side of the boxes. A checkbox list posts its ticked boxes as an array, in the order the
// lists draw them, which is not the order the list is stored in; a textarea posts its lines in the
// order somebody typed them. So boxes holding the statuses the page drew leave the list as stored,
// and a textarea whose lines were put in another order is a change, as it always was.
$drawn_six = WPCPM_Settings::defaults()['student_statuses'];
$shuffled  = array_reverse( $drawn_six );

ck( 'Currently mentoring posted as boxes holding the statuses the page drew, in another order, is the list unchanged, which leaves it as stored',
    WPCPM_Settings::student_statuses_from( array( 'student_statuses' => array_merge( array( '' ), $shuffled ), WPCPM_Settings::FIELD_DRAWN_STATUSES => $drawn_six ) ),
    null );
ck( 'while the same statuses typed one a line in another order are a change, written as typed',
    WPCPM_Settings::student_statuses_from( array( 'student_statuses' => implode( "\n", $shuffled ), WPCPM_Settings::FIELD_DRAWN_STATUSES => $drawn_six ) ),
    $shuffled );
ck( 'and boxes that changed the list keep the statuses still ticked in the order they are stored in, the empty value that makes an all-clear list post dropped',
    WPCPM_Settings::student_statuses_from( array( 'student_statuses' => array( '', 'Paused', 'In Sensei' ), WPCPM_Settings::FIELD_DRAWN_STATUSES => $drawn_six ) ),
    array( 'In Sensei', 'Paused' ) );
ck( 'as do boxes posted with no list drawn beside them, the newly ticked after the rest',
    WPCPM_Settings::student_statuses_from( array( 'student_statuses' => array( '', 'Graduate', 'Paused', 'In Sensei' ) ) ),
    array( 'In Sensei', 'Paused', 'Graduate' ) );

// A status gained since the page was drawn, a track published meanwhile: boxes that changed the list
// keep it, where the stored list holds it, as the textarea's save keeps it after the rest.
$gained_stored = array_merge( array_slice( $drawn_six, 0, 2 ), array( 'Mentor Track' ), array_slice( $drawn_six, 2 ) );
store_settings( array_merge( $defaults, array( 'student_statuses' => $gained_stored ) ) );

ck( 'and boxes that changed a list drawn before a status joined it keep that status where the stored list holds it',
    WPCPM_Settings::student_statuses_from( array( 'student_statuses' => array_values( array_diff( $drawn_six, array( 'Paused' ) ) ), WPCPM_Settings::FIELD_DRAWN_STATUSES => $drawn_six ) ),
    array_values( array_diff( $gained_stored, array( 'Paused' ) ) ) );

store_settings( $defaults );

// A reviewer list posted as boxes and the Other addresses line: each entry is split as the text is,
// so the list saved is the comma list the text input saved for the same addresses.
store_settings( $defaults );

ck( 'a reviewer list posted as boxes and an Other addresses line saves the comma list its text input saved for the same addresses',
    array(
        WPCPM_Settings::save( array( 'agreement_notify' => array( 'Ana@Program.example', 'pat@program.example', 'Board@Partner.example, second@partner.example second@partner.example' ) ), 'institutions' )['agreement_notify'],
        WPCPM_Settings::save( array( 'agreement_notify' => 'Ana@Program.example, pat@program.example, Board@Partner.example, second@partner.example second@partner.example' ), 'institutions' )['agreement_notify'],
    ),
    array_fill( 0, 2, 'ana@program.example,pat@program.example,board@partner.example,second@partner.example' ) );

store_settings( $defaults );

echo "\n=== Help is one sentence under each control, and the rest is in a Details fold ===\n";

// The Settings design of 28 September 2026: one sentence of help under each control, and whatever
// else a row has to say, the reasons and the consequences, in a Details fold under it, closed until
// somebody opens it. Every tab is drawn, the Security tab in each of its states and the Mail tab
// with invitations waiting, and each line a person reads is measured there, where it is printed.

/**
 * The paragraphs and the notes in some markup, each its class, the words a person reads, and its
 * markup.
 *
 * @param string $html The markup.
 * @return array[]
 */
function notes_of( $html ) {
	preg_match_all( '#<p\b([^>]*)>(.*?)</p>|<span class="description">(.*?)</span>#s', $html, $found, PREG_SET_ORDER );

	$notes = array();

	foreach ( $found as $note ) {
		$span    = isset( $note[3] ) && '' !== $note[3];
		$inner   = $span ? $note[3] : $note[2];
		$class   = $span ? 'span' : ( preg_match( '#class="([^"]*)"#', $note[1], $c ) ? $c[1] : '' );
		$notes[] = array( $class, trim( html_entity_decode( strip_tags( $inner ), ENT_QUOTES ) ), trim( $inner ) );
	}

	return $notes;
}

/**
 * The rows a drawn screen has: each row's label, its cell, what the cell says outside any fold, and
 * its folds.
 *
 * @param string $html The screen.
 * @return array[]
 */
function rows_of( $html ) {
	preg_match_all( '#<tr><th scope="row">(.*?)</th><td>(.*?)</td></tr>#s', $html, $found, PREG_SET_ORDER );

	$rows = array();

	foreach ( $found as $row ) {
		preg_match_all( '#<details\b.*?</details>#s', $row[2], $folds );

		$rows[] = array(
			'label' => trim( html_entity_decode( strip_tags( $row[1] ), ENT_QUOTES ) ),
			'cell'  => $row[2],
			'said'  => notes_of( preg_replace( '#<details\b.*?</details>#s', '', $row[2] ) ),
			'folds' => $folds[0],
		);
	}

	return $rows;
}

/**
 * One row's help, the paragraphs a person reads under its control, and what its fold holds.
 *
 * @param string $html  The screen.
 * @param string $label The row's label.
 * @return array|null The help's paragraphs and the fold's, or null when the screen has no such row.
 */
function help_of( $html, $label ) {
	foreach ( rows_of( $html ) as $row ) {
		if ( $label !== $row['label'] ) {
			continue;
		}

		$help = array();
		$fold = array();

		foreach ( $row['said'] as $note ) {
			if ( 'description' === $note[0] ) {
				$help[] = $note[1];
			}
		}

		foreach ( $row['folds'] as $details ) {
			foreach ( notes_of( $details ) as $note ) {
				$fold[] = $note[1];
			}
		}

		return array( $help, $fold );
	}

	return null;
}

/**
 * How many sentences some words are: one, and one more for each full stop, question or exclamation
 * mark that a capital, a figure or a quote follows.
 *
 * @param string $words The words.
 * @return int
 */
function sentences_in( $words ) {
	return 1 + preg_match_all( '/[.?!]["\')]*\s+(?=[A-Z0-9"(])/', $words );
}

store_settings( $defaults );

// Drawn with no page at the guide's path, so an intro is its sentence alone, which is what is
// measured of it.
$states = array();

foreach ( array_keys( $want_tabs ) as $slug ) {
	$states[ $slug ] = draw_settings( $slug );
}

WPCPM_Two_Factor::$available                         = false;
$states['security, with the Two Factor plugin off'] = draw_settings( 'security' );
WPCPM_Two_Factor::$available                         = true;
WPCPM_Two_Factor::$roles                             = array( array( 'label' => 'Administrator', 'covered' => 1, 'total' => 2, 'app' => 1 ) );
$states['security, with its count']                 = draw_settings( 'security' );
WPCPM_Two_Factor::$roles                             = array();
WPCPM_Mail::$queued                                  = 3;
$states['mail, with invitations waiting']           = draw_settings( 'mail' );
WPCPM_Mail::$queued                                  = 0;

// The people who manage the program have one name on every screen, Administrators, the role they
// hold, and the Security row gives them that name too, first among the roles a code is asked of.
preg_match_all( '#<label><input type="checkbox" name="two_factor_roles\[\]" value="([^"]*)"[^>]*> ([^<]*)</label>#', $states['security'], $role_boxes, PREG_SET_ORDER );

ck( 'the Security row offers the second factor to Administrators, by the name every screen gives the people who manage the program, then to each of the plugin\'s roles by its own',
    array_column( $role_boxes, 2, 1 ),
    array(
		'administrator'     => 'Administrators',
		'wpcpm_student'     => 'Student',
		'wpcpm_mentor'      => 'Mentor',
		'wpcpm_institution' => 'Institution',
		'wpcpm_sponsor'     => 'Sponsor',
	) );

// And each tool's Settings section, on the tool's own screen, held to the same rules.
foreach ( array_keys( $keeping ) as $id ) {
	$states[ 'tool: ' . $id ] = draw_tool_settings( $id );
}

// Send to mentors (AI Mentor R2): the row follows Questions per person per hour, its box named for the
// setting, its help one sentence outside the fold and the second inside it.
$row = $states['tool: handbook'];
ck( 'Need help? draws Send to mentors after Questions per person per hour, its box named handbook_to_mentors',
    array( false !== strpos( $row, 'Send to mentors' ), strpos( $row, 'Questions per person per hour' ) < strpos( $row, 'Send to mentors' ), false !== strpos( $row, 'name="handbook_to_mentors" value="1"' ), false !== strpos( $row, 'Let a student send a question to their mentor' ) ),
    array( true, true, true, true ) );
ck( 'with its first sentence outside the row\'s fold and Leave it off until mentors are told inside it',
    array(
        false !== strpos( $row, 'A student with a mentor can send a question Need help? could not answer to their mentor, who gets an email and sees it on the Mentor Report Card.</p>' ),
        false !== strpos( $row, 'Leave it off until mentors are told.' ),
        false !== strpos( $row, 'Mentor Report Card. Leave it off' ),
    ),
    array( true, true, false ) );

// The AI Mentor section (AI Mentor R3): after Send to mentors, the accounts, the persona and the turns a day.
ck( 'Need help? draws an AI Mentor section after Send to mentors, with its three rows in order',
    array(
        false !== strpos( $row, '<h3>AI Mentor</h3>' ),
        strpos( $row, 'Send to mentors' ) < strpos( $row, '<h3>AI Mentor</h3>' ),
        strpos( $row, '<h3>AI Mentor</h3>' ) < strpos( $row, 'AI Mentor for these accounts' ),
        strpos( $row, 'AI Mentor for these accounts' ) < strpos( $row, 'AI Mentor persona' ),
        strpos( $row, 'AI Mentor persona' ) < strpos( $row, 'AI Mentor turns a day' ),
    ),
    array( true, true, true, true, true ) );
ck( 'Who can use the AI Mentor comes first in the section, two choices named tutor_open, Every student chosen by default',
    array(
        strpos( $row, '<h3>AI Mentor</h3>' ) < strpos( $row, 'Who can use the AI Mentor' ),
        strpos( $row, 'Who can use the AI Mentor' ) < strpos( $row, 'AI Mentor for these accounts' ),
        false !== strpos( $row, '<input type="radio" name="tutor_open" value="students" checked=\'checked\'> Every student</label>' ),
        false !== strpos( $row, '<input type="radio" name="tutor_open" value="listed"> Only the accounts listed below</label>' ),
        false !== strpos( $row, 'Administrators use the AI Mentor as themselves either way. A student also needs a record on this site.</p></details>' ),
        true,
    ),
    array( true, true, true, true, true, true ) );
ck( 'F2: its hint says what choosing the list does: students not on it lose the AI Mentor, and the next nightly run deletes their AI Mentor notes',
    false !== strpos( $row, '<p class="description">If you choose Only the accounts listed below, students not on the list lose the AI Mentor, and the next nightly run deletes their AI Mentor notes.</p>' ),
    true );
ck( 'the accounts are a box named tutor_accounts, its help saying the list is used only when chosen',
    array( false !== strpos( $row, 'name="tutor_accounts"' ), false !== strpos( $row, 'Used when the list is chosen above: logins of the student accounts that see the AI Mentor card, one a line.</p>' ), false !== strpos( $row, 'Empty: nobody.' ), false !== strpos( $row, 'While the list is used, taking an account off it deletes its AI Mentor notes at the next nightly run.' ), false !== strpos( $row, 'AI Mentor card, one a line. Empty' ) ), array( true, true, true, true, false ) );
ck( 'the persona is a box named tutor_persona, its help the plan\'s',
    array( false !== strpos( $row, 'name="tutor_persona"' ), false !== strpos( $row, 'How the AI Mentor speaks.</p>' ), false !== strpos( $row, 'The program\'s rules are fixed and added after it.' ), false !== strpos( $row, 'speaks. The program' ) ), array( true, true, true, false ) );
ck( 'and under its help, outside the fold, the warning that students can make the AI Mentor repeat it (finding 4 of the OWASP review of 27 Nov 2026)',
    array( false !== strpos( $row, 'How the AI Mentor speaks.</p><p class="description wpcpm-warning">Students can make the AI Mentor repeat this text, so keep anything private out of it.</p>' ) ), array( true ) );
ck( 'the turns are a number from 1 to 200 named tutor_turns, holding 30, its help the plan\'s',
    array( false !== strpos( $row, 'name="tutor_turns" value="30" min="1" max="200"' ), false !== strpos( $row, 'How many messages one student may send a day.' ) ), array( true, true ) );
ck( 'the turns for all students together are a number from 1 to 10,000 named tutor_site_turns, holding 300, after the turns a day',
    array(
        false !== strpos( $row, 'AI Mentor turns a day for all students together' ),
        false !== strpos( $row, 'name="tutor_site_turns" value="300" min="1" max="10000"' ),
        false !== strpos( $row, 'The most messages the AI Mentor answers in a day for every student together.' ),
        strpos( $row, 'name="tutor_turns"' ) < strpos( $row, 'name="tutor_site_turns"' ),
        strpos( $row, 'name="tutor_site_turns"' ) < strpos( $row, 'name="tutor_memory"' ),
    ),
    array( true, true, true, true, true ) );
ck( 'Remember earlier sessions is a checkbox named tutor_memory, on by default, noting nothing stored is deleted when off',
    array( false !== strpos( $row, 'Remember earlier sessions' ), false !== strpos( $row, 'name="tutor_memory" value="1"' ), false !== strpos( $row, 'nothing already stored is deleted.' ) ), array( true, true, true ) );
$GLOBALS['opts']['wpcpm_tutor_persona'] = 'Speak like a coach.';
ck( 'the persona box holds what is saved, and is empty when nothing is',
    array( false !== strpos( draw_tool_settings( 'handbook' ), '>Speak like a coach.</textarea>' ), false !== strpos( $row, '></textarea>' ) ), array( true, true ) );
unset( $GLOBALS['opts']['wpcpm_tutor_persona'] );
$default_persona = WPCPM_Tutor::default_persona();
ck( 'while no persona is saved the box shows the default as its placeholder, never as its value, so saving the form never stores it',
    array( false !== strpos( $row, ' placeholder="' . esc_attr( $default_persona ) . '"' ), false !== strpos( $row, '></textarea>' ), false !== strpos( $row, '>' . $default_persona . '</textarea>' ) ),
    array( true, true, false ) );
ck( 'and the other textarea rows draw no placeholder',
    array( false !== strpos( $row, 'name="tutor_accounts"' ), 1 === substr_count( $row, ' placeholder="' ) ), array( true, true ) );

// Saved by the same form post as the others, behind the same nonce and capability checks.
press_tab( 'tool:handbook', array( 'tutor_persona' => 'Be kind and brief.', 'tutor_turns' => '40' ) );
ck( 'Save on the Need help? screen keeps the persona in its own option, with the other settings',
    array( $GLOBALS['opts']['wpcpm_tutor_persona'] ?? null, WPCPM_Settings::get()['tutor_turns'] ), array( 'Be kind and brief.', 40 ) );
press_tab( 'tool:handbook', array( 'tutor_turns' => '30' ) );
ck( 'a save that does not carry the persona leaves it as it was',
    $GLOBALS['opts']['wpcpm_tutor_persona'] ?? null, 'Be kind and brief.' );
press_tab( 'sponsors', array( 'tutor_persona' => 'Not for this form.' ) );
ck( 'and another form\'s save cannot change it',
    $GLOBALS['opts']['wpcpm_tutor_persona'] ?? null, 'Be kind and brief.' );
press_tab( 'tool:handbook', array( 'tutor_persona' => '' ) );
ck( 'an empty box removes it, so the default speaks', array_key_exists( 'wpcpm_tutor_persona', $GLOBALS['opts'] ), false );

// And Need help?'s Who can ask names them so too, beside the mentors or alone.
preg_match_all( '#<label><input type="radio" name="handbook_access" value="([^"]*)"[^>]*> ([^<]*)</label>#', $states['tool: handbook'], $asking, PREG_SET_ORDER );

ck( 'and Need help?\'s Who can ask names them Administrators too, beside the mentors or alone',
    array_column( $asking, 2, 1 ),
    array(
		'mentor'  => 'Mentors and administrators',
		'program' => 'Students, institutions and sponsors as well',
		'any'     => 'Anybody logged in to this site',
		'manage'  => 'Administrators only',
	) );

$too_long    = array();
$two_or_more = array();
$bad_folds   = array();
$fold_names  = array();
$folds       = 0;

$rows_file_source = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-settings-rows.php' );

// Two rows print two paragraphs of help by design, each one sentence: Past students, whose group of
// the live tracks' statuses says once, under its name, why each of its boxes is locked; and the
// Security row with the Two Factor plugin off, which says above the boxes that nobody is asked, and
// under them what turning the plugin on does.
$two_by_design = array( 'Past students', 'security, with the Two Factor plugin off: Roles that must use it' );

foreach ( $states as $state => $html ) {
	$in_rows = 0;

	foreach ( rows_of( $html ) as $row ) {
		$helps = 0;

		foreach ( $row['said'] as $note ) {
			if ( strlen( $note[1] ) > 160 ) {
				$too_long[ $state . ': ' . $row['label'] ][] = $note[1];
			}

			// The row's help, not a warning, the sentence saying why a field is typed, or the
			// address of a page.
			if ( 'description' !== $note[0] || preg_match( '#^<a\b[^>]*>[^<]*</a>$#', $note[2] ) ) {
				continue;
			}

			++$helps;

			if ( sentences_in( $note[1] ) > 1 ) {
				$two_or_more[ $state . ': ' . $row['label'] ][] = $note[1];
			}
		}

		// One sentence under the control, not one sentence a paragraph: a second paragraph of help
		// is a second sentence all the same.
		if ( $helps > 1 && ! in_array( $row['label'], $two_by_design, true ) && ! in_array( $state . ': ' . $row['label'], $two_by_design, true ) ) {
			$two_or_more[ $state . ': ' . $row['label'] ][] = $helps . ' paragraphs of help';
		}

		foreach ( $row['folds'] as $details ) {
			++$folds;
			++$in_rows;

			// "Details" to the eye, and to a screen reader the row it belongs to, since a tab's list
			// of controls would otherwise read "Details" once a row.
			if ( ! preg_match( '#^<details class="wpcpm-settings__details"><summary>Details<span class="screen-reader-text"> about ([^<]*)</span></summary>(?!</details>).+</details>$#s', $details, $named ) ) {
				$bad_folds[ $state ][] = $row['label'] . ': not a closed Details fold, named for a screen reader, holding something';
			} elseif ( html_entity_decode( $named[1], ENT_QUOTES ) !== $row['label'] ) {
				$bad_folds[ $state ][] = $row['label'] . ': its fold is named for "' . html_entity_decode( $named[1], ENT_QUOTES ) . '"';
			} else {
				$fold_names[ $state ][] = $named[1];
			}
		}

		if ( count( $row['folds'] ) > 1 ) {
			$bad_folds[ $state ][] = $row['label'] . ': more than one fold';
		}

		if ( array() !== $row['folds'] && ! preg_match( '#</details>$#', $row['cell'] ) ) {
			$bad_folds[ $state ][] = $row['label'] . ': the fold is not the last thing under the control';
		}
	}

	// The screen's own lines, outside the rows: the intros' sentences, the Connection tab's line
	// over its button, and the Mail tab's lines.
	foreach ( notes_of( preg_replace( array( '#<tr><th scope="row">.*?</td></tr>#s', '#<details\b.*?</details>#s' ), '', $html ) ) as $note ) {
		if ( false !== strpos( $note[0], 'description' ) && strlen( $note[1] ) > 160 ) {
			$too_long[ $state ][] = $note[1];
		}
	}

	// A tool's section may open, as a tab's intro never does, on a sentence with its fold under it,
	// the fold named for the section it opens.
	$intro_folds = 0 === strpos( $state, 'tool: ' ) ? preg_match_all( '#<h2 id="settings">Settings</h2><p class="description">[^<]*</p><details class="wpcpm-settings__details"><summary>Details<span class="screen-reader-text"> about Settings</span></summary>(?!</details>).+?</details><form\b#s', $html ) : 0;

	if ( substr_count( $html, '<details' ) !== $in_rows + $intro_folds ) {
		$bad_folds[ $state ][] = 'a fold outside a row';
	}
}

ck( 'no line of help any tab or tool\'s Settings section prints outside a fold is longer than 160 characters', $too_long, array() );
ck( 'and each row\'s help outside its fold is one sentence, in one paragraph but for the two rows that print a second by design',
    $two_or_more, array() );
ck( 'and every fold is one closed Details fold, its summary "Details" to the eye and to a screen reader "Details about" its row\'s label, last under its row\'s control, holding what the row\'s help leaves out',
    array( $folds > 20, $bad_folds ), array( true, array() ) );

// One pattern, one helper: a guide link and a fold's summary each add, for a screen reader alone, what
// they belong to, so no two of a screen's links, and no two of its folds, read alike.
$read_alike = array();

foreach ( $fold_names as $state => $names ) {
	if ( count( $names ) !== count( array_unique( $names ) ) ) {
		$read_alike[] = $state . ': folds';
	}
}

$GLOBALS['pages'] = array( 'administrator-guide' => guide_page( 'publish' ) );

foreach ( array_keys( $design_sections ) as $slug ) {
	$hidden = array_column( sections_of( draw_settings( $slug ) ), 'hidden' );

	if ( count( $hidden ) !== count( array_unique( $hidden ) ) || in_array( '', $hidden, true ) ) {
		$read_alike[] = $slug . ': guide links';
	}
}

$GLOBALS['pages'] = array();

ck( 'the guide links and the folds say what they belong to through one helper, and no two links or folds of one screen read alike to a screen reader',
    array( substr_count( method_source( $screen_source, 'section_heading' ), 'WPCPM_Settings_Rows::screen_reader_about( ' ), substr_count( method_source( $rows_file_source, 'open_details' ), 'self::screen_reader_about( ' ), $read_alike ),
    array( 1, 1, array() ) );

// The Need help? section's intro, 275 characters on the Settings screen's card: one sentence on the
// tool's own screen, and the rest in the fold under it, every word of it kept.
preg_match( '#<h2 id="settings">Settings</h2><p class="description">([^<]*)</p>(<details class="wpcpm-settings__details"><summary>Details<span class="screen-reader-text"> about Settings</span></summary>.*?</details>)<form\b#s', $states['tool: handbook'], $handbook_intro );

ck( 'the Need help? section\'s intro, once 275 characters, is one sentence, and the rest is in the fold under it',
    isset( $handbook_intro[1] ) ? array( html_entity_decode( $handbook_intro[1], ENT_QUOTES ), array_column( notes_of( $handbook_intro[2] ), 1 ) ) : null,
    array(
        'A question box for people on the program, answered from this site\'s guides and the WordPress Credits handbook.',
        array( 'The site keeps an index of its guides, the FAQ and the handbook, finds the passages a question needs, and the AI provider set up in Settings > Connectors writes the answer from them. Each question, and the passages found for it, go to that company.' ),
    ) );

// Where a sponsor's people are invited follows the sponsors' own screen, whoever keeps the students' record: one
// sentence of the invitations' fold names it, and only that one changes when the screen moves.
if ( ! class_exists( 'WPCPM_Sponsors_Migration' ) ) {
	class WPCPM_Sponsors_Migration { public static function report() { return array( 'complete' => ! empty( $GLOBALS['sponsors_here'] ) ); } }
}
if ( ! class_exists( 'WPCPM_Administrators_Dashboard' ) ) {
	class WPCPM_Administrators_Dashboard { public static function page_url() { return 'https://example.test/administrator-dashboard/'; } }
}
$invited_here             = help_of( $states['people'], 'Invitation emails' )[1];
$GLOBALS['sponsors_here'] = true;
$invited_moved            = help_of( draw_settings( 'people' ), 'Invitation emails' )[1];
$GLOBALS['sponsors_here'] = false;
ck( 'where a sponsor\'s people are invited is said in a sentence of its own: the Accounts tab of the Sponsors screen until it has moved, All sponsors after, and no other sentence changes',
    array( array_values( array_diff( $invited_here, $invited_moved ) ), array_values( array_diff( $invited_moved, $invited_here ) ) ),
    array(
        array( 'Sponsors\' people are invited one at a time, from the Accounts tab of the Sponsors screen.' ),
        array( 'Sponsors\' people are invited under All sponsors on the Administrator Dashboard, one or several companies at once.' ),
    ) );

// The texts that ran past 300 characters: each is one sentence now, and the rest is in its fold,
// every word of it kept.
ck( 'the texts that ran past 300 characters are one sentence each, the rest in its fold',
    array(
        'Schema token'                       => help_of( $states['connection'], 'Schema token' ),
        'Invitation emails'                  => help_of( $states['people'], 'Invitation emails' ),
        'Automatic sync'                     => help_of( $states['people'], 'Automatic sync' ),
        'Enrollment lists from institutions' => help_of( $states['institutions'], 'Enrollment lists from institutions' ),
        'Create accounts automatically'      => help_of( $states['institutions'], 'Create accounts automatically' ),
    ),
    array(
        'Schema token'                       => array(
            array( 'Optional, and used by the Track Builder alone: the token that creates a track\'s columns when it is published.' ),
            array( 'It needs the "schema.bases:write" scope and must belong to somebody with the base creator role on the base. Leave blank to keep the current one, or type remove to take it away. Without it, publishing lists the columns for somebody to create by hand.' ),
        ),
        'Invitation emails'                  => array(
            array( 'Off by default: a first sync creates around ninety accounts at once, so leave this off unless you mean to email all of them.' ),
            array(
                'Invitations are queued and sent a few at a time rather than all inside the sync, so a mail limit cannot swallow half of them unnoticed. You can also invite people one at a time on the Accounts tab of the Mentors, Institutions and Students screens, or tick several in the Students or Mentors screen\'s list and invite them together.',
                'Sponsors\' people are invited one at a time, from the Accounts tab of the Sponsors screen.',
                'A mentor whose account already existed gets the same email, once each time they become active. An Administrator is never sent it, and an account matched by username alone is not linked until Confirm is pressed under Needs confirming on the Mentors screen. A run that would send it to more than five such mentors at once sends none, and those accounts wait in the Accounts tab too.',
                'A mentor made from an application is sent theirs whatever this says, since it carries the welcome, except an Administrator, and a mentor whose account is not yet confirmed as the person\'s.',
            ),
        ),
        'Automatic sync'                     => array(
            array( 'Runs the students, mentors and institutions syncs every three hours, the mentors half an hour after the students.' ),
            array( 'The student rows carry what people are shown on their cards, and the students run is the expensive one, reading a WordPress.org profile per mentor, cached for twelve hours; the mentors run reads the Mentors, Students Reports and Students tables and the names in the tables they link to, and no WordPress.org profile. A run already in progress is left to finish rather than restarted. The students and mentors runs can also be run by hand from the Students and Mentors screens.' ),
        ),
        'Enrollment lists from institutions' => array(
            array( 'Adds an "Enroll students" section to the Institution Dashboard, where a school chooses the program and the term and then adds one student or sends a CSV.' ),
            array(
                'The list is read and checked against the program records, and the school sees what was understood before anything is created. While this is off the section does not appear at all.',
                'Ceilings per institution: 5 checks an hour and 600 students a day. Files are read and never stored.',
            ),
        ),
        'Create accounts automatically'      => array(
            array( 'From the Contact Email Airtable holds, and only for a Confirmed institution whose agreement is recorded and that has never had a member.' ),
            array( 'An address that already belongs to an account is left alone, and the institution is listed with the reason under No account, in Accounts. With this off, accounts are created only when somebody presses Create account there.' ),
        ),
    ) );

// G10 (1.123.104): Create accounts automatically names where the address comes from in each mode. While Airtable keeps
// the record its words are byte for byte as before; once the site keeps it, they name the institution's own contact
// email, which Your institution's details corrects. The fold is the same in both.
$provision_airtable = help_of( draw_settings( 'institutions' ), 'Create accounts automatically' );
press_tab( 'advanced', array( 'institutions_on_site' => '1' ) );
$provision_site = help_of( draw_settings( 'institutions' ), 'Create accounts automatically' );
$provision_kept = WPCPM_Settings::get()['institutions_on_site'];
store_settings( array_merge( WPCPM_Settings::get(), array( 'institutions_on_site' => false ) ) );
ck( 'g10_provision_airtable: while Airtable keeps the record, the row\'s words are as they were',
    $provision_airtable[0],
    array( 'From the Contact Email Airtable holds, and only for a Confirmed institution whose agreement is recorded and that has never had a member.' ) );
ck( 'g10_provision_site: once the site keeps the record, they name the institution\'s contact email, and the fold is the same',
    array( $provision_site[0], $provision_site[1] === $provision_airtable[1], $provision_kept ),
    array( array( 'From the institution\'s contact email on the site, and only for a Confirmed institution whose agreement is recorded and that has never had a member.' ), true, true ) );

// The mentor-assigned email's row sits in Accounts, after the invitation emails and before the sync.
$assigned_label = 'Students assigned to a mentor';
$assigned_help  = help_of( $states['people'], $assigned_label );
$assigned_order = array();
foreach ( rows_of( $states['people'] ) as $assigned_row ) {
	if ( in_array( $assigned_row['label'], array( 'Invitation emails', $assigned_label, 'Automatic sync' ), true ) ) {
		$assigned_order[] = $assigned_row['label'];
	}
}
$assigned_cell = '';
foreach ( rows_of( $states['people'] ) as $assigned_row ) {
	if ( $assigned_label === $assigned_row['label'] ) {
		$assigned_cell = $assigned_row;
	}
}
ck( 'the Students assigned to a mentor row follows the invitation emails row, with its checkbox, its one sentence of help and one closed Details fold',
	array(
		$assigned_order,
		is_array( $assigned_cell ) && 1 === preg_match( '#<input type="checkbox" name="mentor_assigned_email" value="1" checked=\'checked\'> Email a mentor when a student is assigned to them</label>#', $assigned_cell['cell'] ),
		$assigned_help,
		is_array( $assigned_cell ) ? array( count( $assigned_cell['folds'] ), false === strpos( $assigned_cell['folds'][0] ?? '', ' open' ), 1 === preg_match( '#<summary>Details<span class="screen-reader-text"> about Students assigned to a mentor</span></summary>#', $assigned_cell['folds'][0] ?? '' ) ) : null,
	),
	array(
		array( 'Invitation emails', $assigned_label, 'Automatic sync' ),
		true,
		array(
			array( 'One email per mentor per sync lists every student just assigned to them, and nobody is emailed about students already on their list.' ),
			array( 'A student moved over from another mentor counts as assigned, and the former mentor is not told. Past students and students of a test institution are left out. Until the welcome emails Airtable sends are switched off, the mentor is also copied on the student\'s welcome email. The text is "Student assigned, to the mentor" on the Emails screen.' ),
		),
		array( 1, true, true ),
	) );

// The institution emails' one setting says what it is (1.123.26). Its key, `agreement_notify`, is who
// `WPCPM_Institutions::notify_managers()` writes to unless told another, so it was who got every new
// institution application, the agreement reminders, the template notice and a last member leaving,
// under a label that said agreements; and with it empty every account that can manage the program
// was written to, which the row did not say until somebody counted the mail.
$institution_mail = help_of( $states['institutions'], 'Who is emailed about institutions' );
// The row's label is a `<label>` while the field is the text input a list stands in for.
preg_match( '#<tr><th scope="row">(?:<label[^>]*>)?Who is emailed about institutions(?:</label>)?</th>.*?</tr>#s', $states['institutions'], $institution_mail_row );
ck( 'the setting who gets the institution emails is named for them, and says in its sentence what they are and who gets them with nobody named',
    array(
        null !== $institution_mail,
        isset( $institution_mail[0] ) ? $institution_mail[0] : null,
        null === help_of( $states['institutions'], 'Who reviews agreements' ),
    ),
    array( true, array( 'Unassigned applications, agreements, reminders, template problems, details changes and a last member leaving; with nobody named, all Administrators get them.' ), true ) );
ck( 'with nobody named, a notice under the field says what that means, before the fold, and it posts under the key it always had',
    array(
        isset( $institution_mail_row[0] ) && false !== strpos( $institution_mail_row[0], '<p class="description wpcpm-warning">Nobody is named, so every Administrator account gets these emails.</p><details' ),
        isset( $institution_mail_row[0] ) && 1 === preg_match( '#name="agreement_notify(\[\])?"#', $institution_mail_row[0] ),
    ),
    array( true, true ) );
ck( 'its fold lists the emails one by one',
    isset( $institution_mail[1][0] ) ? $institution_mail[1][0] : null,
    'They are: a new application from an institution that no area gives to an Administrator with an address, a signed agreement uploaded for review, the nightly reminder of agreements waiting past the review days, the notice that the agreement template cannot be used, an institution\'s details corrected, a request to correct them and its withdrawal, and an institution\'s last member leaving.' );
// The Check against the Doc button this row named was drawn on no screen; the address is linked
// from the Agreement template card, and the row says so.
$settings_guide = (string) preg_replace( '/\s+/', ' ', (string) file_get_contents( WPCPM_PLUGIN_DIR . 'docs/sections/31-admin-settings.md' ) );
ck( 'The agreement wording says where the Doc is linked from, and neither it nor the guide promises a Check against the Doc button',
    array(
        help_of( $states['institutions'], 'The agreement wording' )[0] ?? null,
        stripos( $states['institutions'] . $settings_guide, 'Check against the Doc' ),
    ),
    array( array( 'The Google Doc the plugin\'s copy of the Collaboration Agreement came from, linked from the template in Agreements; Google addresses only.' ), false ) );
ck( 'Agreement review says the applications are marked overdue by it too, in its one sentence',
    help_of( $states['institutions'], 'Agreement review' )[0] ?? null,
    array( 'How long a signed agreement or an institution\'s application may wait before the queue marks it overdue, and an agreement before the nightly reminder names it.' ) );

// The six emails Tools > Emails says go to it name it as the screen does, quoted, as a setting is.
$institution_templates = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/mail/templates/institutions.php' );
ck( 'the six institution emails that go to it name it, quoted, and none by its old name',
    array(
        substr_count( $institution_templates, 'to the addresses in "Who is emailed about institutions", or, with none set, to every Administrator.' ),
        substr_count( $institution_templates, 'Who reviews agreements' ),
    ),
    array( 6, 0 ) );

store_settings( array_merge( $defaults, array( 'agreement_notify' => 'one@example.org' ) ) );
$named_tab = draw_settings( 'institutions' );
store_settings( $defaults );
preg_match( '#<tr><th scope="row">(?:<label[^>]*>)?Who is emailed about institutions(?:</label>)?</th>.*?</tr>#s', $named_tab, $named_row );
ck( 'and with somebody named, no notice', isset( $named_row[0] ) ? strpos( $named_row[0], 'Nobody is named' ) : null, false );

preg_match( '#<tr><th scope="row">Make mentors from applications</th>.*?</tr>#s', $states['people'], $activation_row );

// The form writes nothing to Airtable; a mentor made from an application does, which its own switch
// says. The fold's second paragraph names the privacy policy the form links (1.123.24).
ck( 'the fold of Applications from mentors says the form writes nothing to Airtable, which is true of the form alone',
    help_of( $states['people'], 'Applications from mentors' )[1][0] ?? null,
    'Every application is stored for an Administrator to decide on the Mentors screen\'s Waiting for review tab, and the form writes nothing to Airtable. While this is off the page shows one sentence saying applications are closed, and an Administrator a second saying why.' );

ck( 'the Mentor applications section draws Make mentors from applications after the form\'s own switch: its box, off by default, one sentence saying it waits for the launch, and its fold what waits meanwhile',
    array(
        isset( $activation_row[0] ) ? $activation_row[0] : null,
        strpos( $states['people'], '>Applications from mentors</th>' ) < strpos( $states['people'], '>Make mentors from applications</th>' ) && strpos( $states['people'], '>Make mentors from applications</th>' ) < strpos( $states['people'], 'Who is mailed' ),
    ),
    array(
        '<tr><th scope="row">Make mentors from applications</th><td><label><input type="checkbox" name="mentor_activation_enabled" value="1"> Make a mentor of each selected applicant whose course shows, or for whom The course is completed is pressed</label><p class="description">Off by default.</p><details class="wpcpm-settings__details"><summary>Details<span class="screen-reader-text"> about Make mentors from applications</span></summary><p>While it is off, an applicant whose course shows waits under Course pending.</p></details></td></tr>',
        true,
    ) );

// The Student registrations section (1.123.54), drawn with the institutions' stages as Airtable would
// list them: the lists are read through a private cache, so the check fills it for the one draw.
$choices_cache = new ReflectionProperty( 'WPCPM_Settings_Choices', 'read' );

if ( PHP_VERSION_ID < 80100 ) {
	$choices_cache->setAccessible( true );
}

$choices_before = $choices_cache->getValue();
$choices_cache->setValue( null, array_merge( (array) $choices_before, array( 'options|' . $defaults['institutions_table'] . '|Current Stage' => array( 'Confirmed' => 'Confirmed', 'Student' => 'Student', 'Under Review' => 'Under Review' ) ) ) );
store_settings( $defaults );
$registration_tab = draw_settings( 'people' );
$choices_cache->setValue( null, $choices_before );

preg_match( '#<tr><th scope="row">Registrations from students</th>.*?</tr>#s', $registration_tab, $registration_row );
preg_match( '#<tr><th scope="row">Institutions offered</th>.*?</tr>#s', $registration_tab, $offered_row );

ck( 'the Student registrations section is drawn after Landing pages and before Mentor applications, with its intro',
	array(
		strpos( $registration_tab, '<h2>Landing pages</h2>' ) < strpos( $registration_tab, '<h2>Student registrations</h2>' ) && strpos( $registration_tab, '<h2>Student registrations</h2>' ) < strpos( $registration_tab, '<h2>Mentor applications</h2>' ),
		false !== strpos( $registration_tab, '<h2>Student registrations</h2>' ),
		false !== strpos( $registration_tab, 'Whether students can register through the form on this site, and which institutions the form offers.' ),
	),
	array( true, true, true ) );
ck( 'Registrations from students is a box, off by default, with the sentence about the page, and the missing-page line while the form does not exist',
	array(
		isset( $registration_row[0] ) && false !== strpos( $registration_row[0], '<input type="checkbox" name="student_registrations_enabled" value="1"> Take student registrations through the form on this site</label>' ),
		help_of( $registration_tab, 'Registrations from students' )[0] ?? null,
		isset( $registration_row[0] ) && false !== strpos( $registration_row[0], '<p class="description wpcpm-warning">The page is missing: re-activate the plugin to recreate it.</p>' ),
	),
	array( true, array( 'A public page anybody can post to.' ), true ) );
ck( 'its fold says what a registration writes and where the Administrators see it, then the privacy policy the consent box links',
	help_of( $registration_tab, 'Registrations from students' )[1] ?? null,
	array(
		'Each registration is written to the Airtable Students table with an empty Status, as the Airtable form writes it, unless the address belongs to an account on this site or is registered already; the Registrations tab of the Students screen lists every one. While this is off the page shows one sentence saying registrations are closed, and an Administrator a second saying why.',
		'The form\'s consent box links to the WordPress.org privacy policy, not to this site\'s own privacy page.',
	) );
ck( 'Institutions offered is a checklist of the institutions\' stages Airtable lists, Confirmed ticked and the others not, with the empty value that lets every box be unticked',
	array(
		isset( $offered_row[0] ) && false !== strpos( $offered_row[0], '<input type="hidden" name="student_registration_stages[]" value="" />' ),
		isset( $offered_row[0] ) && false !== strpos( $offered_row[0], '<input type="checkbox" name="student_registration_stages[]" value="Confirmed" checked=\'checked\' /> Confirmed' ),
		isset( $offered_row[0] ) && false !== strpos( $offered_row[0], '<input type="checkbox" name="student_registration_stages[]" value="Student" /> Student' ),
		isset( $offered_row[0] ) && false !== strpos( $offered_row[0], '<input type="checkbox" name="student_registration_stages[]" value="Under Review" /> Under Review' ),
	),
	array( true, true, true, true ) );
ck( 'its help says which stage is read and its fold what an empty list does and when a new partner appears',
	help_of( $registration_tab, 'Institutions offered' ),
	array(
		array( 'The Current Stage of the institutions the form lists; an institution at another stage is not offered.' ),
		array( 'With none ticked, or no institution at a ticked stage, the form says registrations are closed. A new partner appears after the next institutions sync, every three hours.' ),
	) );

store_settings( array_merge( $defaults, array( 'student_registrations_enabled' => true, 'student_registration_stages' => array( 'Student' ) ) ) );
$typed_tab = draw_settings( 'people' );
store_settings( $defaults );
preg_match( '#<tr><th scope="row">(?:<label[^>]*>)?Institutions offered(?:</label>)?</th>.*?</tr>#s', $typed_tab, $typed_row );
ck( 'with no list to draw, Institutions offered is the typed textarea of the pipeline stages row, one stage a line, holding the stage saved',
	array(
		isset( $typed_row[0] ) && 1 === preg_match( '#<textarea[^>]*name="student_registration_stages"[^>]*>Student</textarea>#', $typed_row[0] ),
		isset( $typed_row[0] ) && false !== strpos( $typed_row[0], 'Type one stage per line.' ),
		false !== strpos( $typed_tab, 'name="student_registrations_enabled" value="1" checked=\'checked\'' ),
	),
	array( true, true, true ) );

preg_match( '#<tr><th scope="row">Token scopes</th>.*?</tr>#s', $states['connection'], $scopes_row );
preg_match( '#<tr><th scope="row">Automatic sync</th>.*?</tr>#s', $states['people'], $sync_row );

ck( 'the Token scopes row says one sentence, and its fold holds the scopes, each with what it is for, the schema scope with every list the screens draw from Airtable, and the line saying the list is the reference',
    isset( $scopes_row[0] ) ? $scopes_row[0] : null,
    '<tr><th scope="row">Token scopes</th><td><p class="description">Set the scopes listed under Details on the token itself at airtable.com/create/tokens, and give it access to the WPCredits base.</p><details class="wpcpm-settings__details"><summary>Details<span class="screen-reader-text"> about Token scopes</span></summary><ul class="wpcpm-scopes"><li><code>data.records:read</code> <strong>Required</strong><br /><span class="description">Reading mentors, students and tutors.</span></li><li><code>data.records:write</code> <strong>Required for anything the site writes to Airtable</strong><br /><span class="description">Everything the site writes to Airtable needs it, student registrations among them. Changing a mentor&#039;s status when you promote them: without it the Mentor Status Checker can still run in report-only mode, but promoting fails. It also writes the Mentors row a mentor made from an application gets, a new row or the Status of the row that already holds the person: without it that mentor is made and invited all the same, and Airtable&#039;s refusal waits on the application. The launch&#039;s check row, which WP-CLI writes and deletes, needs it too.</span></li><li><code>schema.bases:read</code> <strong>Required for student registrations, optional otherwise</strong><br /><span class="description">Student registrations are written to Airtable only with it: without it they wait on this site. Listing the bases, tables, columns, statuses and stages the Settings tabs and the Mentor Status Checker&#039;s screen offer, and reading each column&#039;s description from Airtable. Without it each of those settings is typed, and the built-in descriptions are shown instead. It also lets the Mentors row a mentor made from an application gets carry the applicant&#039;s answers: without it the row holds the name, profile, email and Status alone, and the site never updates it later.</span></li></ul><p>Scopes cannot be checked from here without writing to the base, so this list is the reference.</p></details></td></tr>' );
ck( 'and the Automatic sync row its switch, one sentence, and its fold',
    isset( $sync_row[0] ) ? $sync_row[0] : null,
    '<tr><th scope="row">Automatic sync</th><td><label><input type="checkbox" name="auto_sync" value="1" checked=\'checked\'> Read Airtable on a schedule</label><p class="description">Runs the students, mentors and institutions syncs every three hours, the mentors half an hour after the students.</p><details class="wpcpm-settings__details"><summary>Details<span class="screen-reader-text"> about Automatic sync</span></summary><p>The student rows carry what people are shown on their cards, and the students run is the expensive one, reading a WordPress.org profile per mentor, cached for twelve hours; the mentors run reads the Mentors, Students Reports and Students tables and the names in the tables they link to, and no WordPress.org profile. A run already in progress is left to finish rather than restarted. The students and mentors runs can also be run by hand from the Students and Mentors screens.</p></details></td></tr>' );

// The save keeps one valid address or none (`WPCPM_Settings::save()`), so a range typed in comes back
// empty: the help says so where the address is typed.
ck( 'the trusted proxy\'s help says it is one address, not a range, and its fold what a range is saved as',
    help_of( $states['advanced'], 'Trusted proxy' ),
    array(
        array( 'The one IP address, not a range, of the proxy whose forwarded header the application forms believe for a sender\'s address.' ),
        array( 'The forms\' limits count by the sender\'s address, so leave it empty unless the site sits behind a proxy: anybody can send that header. Anything but one address, a range included, is refused, and the address saved before is kept.' ),
    ) );

// Two helps joined from two sentences into one keep the referent the second sentence had: it is the
// starting stage that cannot be left blank, not the application, and a rejected application is
// deleted that many days after the decision, not after anything else; one the checks held has no
// decision, and goes that many days after the last thing that happened to it.
ck( 'the starting stage\'s help says the stage cannot be left blank, and the rejected applications\' help from when the days are counted',
    array( help_of( $states['advanced'], 'Institution starting stage' )[0], help_of( $states['advanced'], 'Rejected kept for (days)' )[0] ),
    array(
        array( 'The Current Stage an institution is created at in Airtable when its application is approved; the stage cannot be left blank.' ),
        array( 'A rejected, declined or lapsed application is deleted this many days after the decision, and one the checks held, after the last thing that happened to it.' ),
    ) );

// The Token scopes help sends the manager to the fold by the word the fold's summary shows, one string
// for the translators, so a translation cannot name the fold one way and show it another.

ck( 'the Token scopes help names its fold by the word the fold shows, the one string the rows class gives for it',
    array( substr_count( method_source( $screen_source, 'render_scopes_row' ), 'WPCPM_Settings_Rows::details_word()' ), substr_count( $rows_file_source, "__( 'Details', 'wpcredits-program-manager' )" ), substr_count( $screen_source, 'listed under Details' ) ),
    array( 1, 1, 0 ) );

// A section whose heading is its only row's label says the same thing twice, and a section named as
// a tab is ("Mail" on the Sponsors tab, beside the Mail tab) reads as a way to that tab.
$repeated = array();

foreach ( array_keys( $design_sections ) as $slug ) {
	foreach ( preg_split( '#(?=<h2>)#', preg_replace( '#<nav class="nav-tab-wrapper[^"]*"[^>]*>.*?</nav>#s', '', $states[ $slug ] ) ) as $section ) {
		if ( ! preg_match( '#^<h2>([^<]*)</h2>#', $section, $heading ) ) {
			continue;
		}

		$heading = html_entity_decode( $heading[1], ENT_QUOTES );

		if ( in_array( $heading, array_column( rows_of( $section ), 'label' ), true ) || in_array( $heading, $want_tabs, true ) ) {
			$repeated[ $want_tabs[ $slug ] ][] = $heading;
		}
	}
}

ck( 'no section\'s heading is the label of a row it holds, or the name of a tab', $repeated, array() );

$GLOBALS['umeta'] = array();

echo "\n=== The stylesheet: the intros' spacing applies, and a fold reads as something to open ===\n";

/**
 * The rules of a stylesheet, comments dropped: each selector, one at a time, with its declarations.
 *
 * @param string $css The stylesheet.
 * @return array[] Each: the selector, and its declarations as property => value.
 */
function css_rules( $css ) {
	preg_match_all( '#([^{}]+)\{([^}]*)\}#', preg_replace( '#/\*.*?\*/#s', '', $css ), $found, PREG_SET_ORDER );

	$rules = array();

	foreach ( $found as $rule ) {
		$declared = array();

		foreach ( array_filter( array_map( 'trim', explode( ';', $rule[2] ) ) ) as $declaration ) {
			list( $property, $value ) = array_map( 'trim', explode( ':', $declaration, 2 ) + array( '', '' ) );
			$declared[ strtolower( $property ) ] = $value;
		}

		foreach ( array_map( 'trim', explode( ',', $rule[1] ) ) as $selector ) {
			$rules[] = array( preg_replace( '/\s+/', ' ', $selector ), $declared );
		}
	}

	return $rules;
}

/**
 * A selector's specificity, as a browser ranks it: its ids, then its classes, attributes and
 * pseudo-classes, then its elements and pseudo-elements.
 *
 * @param string $selector One selector.
 * @return int[]
 */
function specificity( $selector ) {
	return array(
		preg_match_all( '/#[\w-]+/', $selector ),
		preg_match_all( '/\.[\w-]+|\[[^\]]*\]|(?<!:):(?!:)[\w-]+/', $selector ),
		preg_match_all( '/(?:^|[\s>+~])[a-z][\w-]*/i', $selector ) + preg_match_all( '/::[\w-]+/', $selector ),
	);
}

$admin_css = css_rules( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/css/admin.css' ) );
$intro_css = array();
$fold_css  = array();

foreach ( $admin_css as $rule ) {
	if ( false !== strpos( $rule[0], 'wpcpm-settings__intro' ) && isset( $rule[1]['margin'] ) ) {
		$intro_css[] = array( $rule[0], specificity( $rule[0] ) >= specificity( 'p.description' ) );
	}

	if ( '.wpcpm-settings__details summary' === $rule[0] ) {
		$fold_css[] = array( $rule[1]['color'] ?? null, $rule[1]['cursor'] ?? null );
	}
}

// Core's `p.description { margin: 2px 0 5px; }` (wp-admin/css/edit.css) outranks a class alone, so a
// rule for the intro's class alone never applied; the element and the class together rank with
// core's, and the plugin's stylesheet is printed after core's.
ck( 'the intros\' spacing rule is at least as specific as core\'s p.description, so it applies',
    $intro_css, array( array( 'p.wpcpm-settings__intro', true ) ) );
ck( 'and a fold\'s summary is a line in WordPress\'s link color that the pointer shows can be clicked',
    $fold_css, array( array( '#2271b1', 'pointer' ) ) );

echo "\n=== One name for each thing: the title, the landing pages, the leaving rules ===\n";

// The Settings design of 28 September 2026: the screen is titled with its name under the plugin's
// menu, every audience has a landing page by that name, and the four rules for somebody who leaves
// offer the same two answers in the same order.

store_settings( $defaults );

preg_match_all( '#<h1>(.*?)</h1>#s', draw_settings( 'connection' ), $title );

ck( 'the screen\'s title is its name under the WPCredits Program menu, Settings, as the menu titles the page',
    $title[1], array( 'Settings' ) );

/**
 * A landing page's row as drawn: its label, the address printed under its switch, and the sentence
 * printed in place of the address when the page is missing.
 *
 * @param string $html The tab.
 * @param string $name The switch's name.
 * @return array|null Null when the tab draws no such switch.
 */
function landing_row( $html, $name ) {
	foreach ( rows_of( $html ) as $row ) {
		if ( false === strpos( $row['cell'], 'name="' . $name . '"' ) ) {
			continue;
		}

		return array(
			$row['label'],
			preg_match( '#<p class="description"><a href="([^"]*)">\1</a></p>#', $row['cell'], $address ) ? $address[1] : null,
			preg_match( '#<p class="description wpcpm-warning">([^<]*)</p>#', $row['cell'], $missing ) ? html_entity_decode( $missing[1], ENT_QUOTES ) : null,
		);
	}

	return null;
}

$landing_tabs = array(
	'mentor_home'      => 'people',
	'student_home'     => 'people',
	'institution_home' => 'institutions',
	'sponsor_home'     => 'sponsors',
);

$published = array();

foreach ( $landing_tabs as $name => $tab ) {
	$published[ $name ] = landing_row( draw_settings( $tab ), $name );
}

WPCPM_Mentors_Dashboard::$url      = '';
WPCPM_Students_Dashboard::$url     = '';
WPCPM_Institutions_Dashboard::$url = '';
WPCPM_Sponsors_Dashboard::$url     = '';

$missing = array();

foreach ( $landing_tabs as $name => $tab ) {
	$missing[ $name ] = landing_row( draw_settings( $tab ), $name );
}

WPCPM_Mentors_Dashboard::$url      = 'https://example.test/mentor-report-card/';
WPCPM_Students_Dashboard::$url     = 'https://example.test/student-dashboard/';
WPCPM_Institutions_Dashboard::$url = 'https://example.test/institution-dashboard/';
WPCPM_Sponsors_Dashboard::$url     = 'https://example.test/sponsor-dashboard/';

ck( 'each audience\'s landing page is called its landing page, the sponsors\' too, and each row prints its page\'s address under the switch',
    $published,
    array(
        'mentor_home'      => array( 'Mentor landing page', 'https://example.test/mentor-report-card/', null ),
        'student_home'     => array( 'Student landing page', 'https://example.test/student-dashboard/', null ),
        'institution_home' => array( 'Institution landing page', 'https://example.test/institution-dashboard/', null ),
        'sponsor_home'     => array( 'Sponsor landing page', 'https://example.test/sponsor-dashboard/', null ),
    ) );

ck( 'and with its page missing, each says so in the same words',
    $missing,
    array_map(
        function ( $label ) {
            return array( $label, null, 'The page is missing: re-activate the plugin to recreate it.' );
        },
        array(
            'mentor_home'      => 'Mentor landing page',
            'student_home'     => 'Student landing page',
            'institution_home' => 'Institution landing page',
            'sponsor_home'     => 'Sponsor landing page',
        )
    ) );

// The same words because the same code: the four landing pages are drawn by one row, and each row that
// prints a page, the four and the four application forms (the students' since 1.123.54), prints its address, or the sentence saying
// it is missing, through one line of the rows class. The student interest form's row (1.123.64) prints
// its page's address through the same line, the fifth call the screen makes of it, and says a sentence
// of its own with no page, since an editor places that form and no activation makes it a page.
preg_match_all( "/WPCPM_Settings_Rows::landing_row\(\s*'([a-z_]+)'/", $screen_source, $landing_drawn );

ck( 'the four landing pages are drawn by the one landing row, and the sentence saying a page is missing is written once, in the rows\' page line',
    array( $landing_drawn[1], substr_count( $screen_source . $rows_file_source, 'The page is missing: re-activate the plugin to recreate it.' ), substr_count( $screen_source, 'WPCPM_Settings_Rows::page_line( ' ) ),
    array( array( 'mentor_home', 'student_home', 'institution_home', 'sponsor_home' ), 1, 5 ) );

// The student's page is the Student Report Card, as the toolbar names it for the student; the name
// it had before, My Program, is one the page no longer carries.
$student_row = null;

foreach ( rows_of( draw_settings( 'people' ) ) as $row ) {
	if ( 'Student landing page' === $row['label'] ) {
		$student_row = $row;
	}
}

// The switch's words, then its help: the row's first line of help, the page's address after it.
ck( 'the Student landing page names the Student Report Card, as the Mentor landing page names the Mentor Report Card',
    null === $student_row ? null : array(
        preg_match( '#name="student_home" value="1"[^>]*> ([^<]*)</label>#', $student_row['cell'], $switch ) ? html_entity_decode( $switch[1], ENT_QUOTES ) : null,
        help_of( draw_settings( 'people' ), 'Student landing page' )[0][0],
        false !== strpos( $student_row['cell'], 'My Program' ),
    ),
    array(
        'Use the Student Report Card page as the student dashboard',
        'Students go there when they log in and in place of the wp-admin Dashboard; their "Student Report Card" toolbar link is there either way.',
        false,
    ) );

// Since 1.123.24 the three application forms link the WordPress.org privacy policy (the site's
// owner, 22 October 2026), so a missing privacy page keeps no form from the public, and no switch's
// row warns of one; each says in its fold, last, which policy its form links, the row's help staying
// its one sentence. This screen is drawn with no privacy page at all, since this file defines no
// get_privacy_policy_url(), which is where the warning showed.
$policy_note      = 'The form\'s consent box links to the WordPress.org privacy policy, not to this site\'s own privacy page.';
$application_rows = array();

foreach ( array( 'people' => 'Applications from mentors', 'institutions' => 'Applications from institutions', 'sponsors' => 'Applications from sponsors' ) as $tab => $label ) {
	$drawn_tab = draw_settings( $tab );
	$said      = help_of( $drawn_tab, $label );

	$application_rows[ $label ] = array( null === $said ? null : $said[0], null === $said ? null : end( $said[1] ), strpos( $drawn_tab, 'No privacy policy page is set' ) );
}

ck( 'each application form\'s switch says, last in its fold, that its form links the WordPress.org privacy policy, its help the one line saying anybody can post to it, and none warns of a missing privacy page',
    $application_rows,
    array_fill_keys( array( 'Applications from mentors', 'Applications from institutions', 'Applications from sponsors' ), array( array( 'A public page anybody can post to.' ), $policy_note, false ) ) );

/**
 * A leaving rule's answers as drawn, in their order: each one's value, its words, and whether it is
 * ticked; null when the rule's radios are not the one fieldset of the row.
 *
 * @param string $html The tab.
 * @param string $name The rule's name.
 * @return array[]|null
 */
function answers_of( $html, $name ) {
	$quoted = preg_quote( $name, '#' );

	if ( ! preg_match( '#<fieldset>(?:<legend class="screen-reader-text"><span>[^<]*</span></legend>)?((?:<label><input type="radio" name="' . $quoted . '"[^>]*> [^<]*</label>(?:<br>|<br />)?)+)</fieldset>#', $html, $fieldset ) ) {
		return null;
	}

	preg_match_all( '#<input type="radio" name="' . $quoted . '" value="([^"]*)"([^>]*)> ([^<]*)</label>#', $fieldset[1], $radios, PREG_SET_ORDER );

	$answers = array();

	foreach ( $radios as $radio ) {
		$answers[] = array( $radio[1], html_entity_decode( $radio[3], ENT_QUOTES ), false !== strpos( $radio[2], 'checked' ) );
	}

	return $answers;
}

/**
 * What a screen reader names a leaving rule's group of answers by: the legend of its fieldset.
 *
 * @param string $html The tab.
 * @param string $name The rule's name.
 * @return string|null Null when the fieldset has no legend.
 */
function legend_of( $html, $name ) {
	return preg_match( '#<fieldset><legend class="screen-reader-text"><span>([^<]*)</span></legend><label><input type="radio" name="' . preg_quote( $name, '#' ) . '"#', $html, $legend ) ? html_entity_decode( $legend[1], ENT_QUOTES ) : null;
}

$rules = array(
	'on_inactive'             => 'people',
	'student_on_inactive'     => 'people',
	'institution_on_inactive' => 'institutions',
	'sponsor_on_inactive'     => 'sponsors',
);

// The two answers each rule offers, the one that takes the role or the access away first, then the
// one that leaves it: value and words.
$remove_then_leave = array(
	'on_inactive'             => array( array( 'revoke', 'Remove the Mentor role' ), array( 'keep', 'Leave the role in place' ) ),
	'student_on_inactive'     => array( array( 'revoke', 'Remove the Student role, so they lose access to Student-level content' ), array( 'keep', 'Leave the role in place' ) ),
	// Task 25, fix round 2: the sentence says what a school with no settled agreement shows its people now.
	'institution_on_inactive' => array( array( 'revoke', 'Remove its people, so they lose access to its students' ), array( 'keep', 'Leave its people in place, its representatives seeing only the Overview and the Agreement' ) ),
	'sponsor_on_inactive'     => array( array( 'revoke', 'Remove its accounts from the sponsor, so they lose access to its Sponsor Dashboard' ), array( 'keep', 'Leave their access in place' ) ),
);

/**
 * The answers each rule should draw with a given answer stored for every rule: the two answers in
 * their order, the stored one ticked.
 *
 * @param array $answers Rule => its two answers, each its value and its words.
 * @param array $stored  Rule => the answer stored.
 * @return array
 */
function rules_ticked( array $answers, array $stored ) {
	$want = array();

	foreach ( $answers as $name => $pair ) {
		foreach ( $pair as $answer ) {
			$want[ $name ][] = array( $answer[0], $answer[1], $stored[ $name ] === $answer[0] );
		}
	}

	return $want;
}

/**
 * Every rule's answers as its tab draws them.
 *
 * @param array $rules Rule => the tab that draws it.
 * @return array
 */
function rules_drawn( array $rules ) {
	$drawn = array();

	foreach ( $rules as $name => $tab ) {
		$drawn[ $name ] = answers_of( draw_settings( $tab ), $name );
	}

	return $drawn;
}

store_settings( $defaults );

$defaults_drawn = rules_drawn( $rules );
$rule_defaults  = array_intersect_key( WPCPM_Settings::defaults(), $rules );

ck( 'each of the four leaving rules is one fieldset of two answers, the one that removes the role or the access first and the one that leaves it second, the default ticked',
    array( $defaults_drawn, $rule_defaults ),
    array(
        rules_ticked( $remove_then_leave, $rule_defaults ),
        array(
            'on_inactive'             => 'revoke',
            'student_on_inactive'     => 'revoke',
            'institution_on_inactive' => 'revoke',
            'sponsor_on_inactive'     => 'keep',
        ),
    ) );

$first_words = array();

foreach ( $defaults_drawn as $name => $answers ) {
	foreach ( (array) $answers as $answer ) {
		$first_words[ $name ][] = strtok( $answer[1], ' ' );
	}
}

// Decision of 13 November 2026: the words say what happens, and an empty stage has not left.
$inst_html = html_entity_decode( draw_settings( 'institutions' ), ENT_QUOTES );
$adv_html  = html_entity_decode( draw_settings( 'advanced' ), ENT_QUOTES );

ck( 'the Its people row\'s help says either choice stops the agreement counting, in one short sentence',
    array(
        // Task 25, fix round 2: the sentence says what a school with no settled agreement shows its people now.
        false !== strpos( $inst_html, '<p class="description">Either way its agreement stops counting as recorded, and until it is back at an active stage its representatives see only the Overview and the Agreement.</p>' ),
        strlen( 'Either way its agreement stops counting as recorded, and until it is back at an active stage its representatives see only the Overview and the Agreement.' ) <= 160,
    ),
    array( true, true ) );
ck( 'and its Details fold says an institution with no stage has not left',
    false !== strpos( $inst_html, 'An institution leaves the pipeline when Airtable moves it to a stage outside the ones the program treats as active, which the Advanced tab lists. An institution with no stage at all has not left: the sync leaves it and its people alone. The accounts themselves are never deleted, and the agreement and the roster are kept.' ),
    true );
// G8: once the site keeps the record, a school leaves the pipeline when its stage is moved on its Partnership card.
$g8_saved = WPCPM_Settings::get();
WPCPM_Settings::patch( array( 'institutions_on_site' => true ) );
$g8_site = html_entity_decode( draw_settings( 'institutions' ), ENT_QUOTES );
WPCPM_Settings::patch( array( 'institutions_on_site' => ! empty( $g8_saved['institutions_on_site'] ) ) );
ck( 'G8: in site mode the Its people fold\'s first sentence names the Partnership card and its second the Institutions check, the rest word for word; off it reads as before', array(
	false !== strpos( $g8_site, 'An institution leaves the pipeline when its stage is moved, on its Partnership card, to one outside the ones the program treats as active, which the Advanced tab lists. An institution with no stage at all has not left: the Institutions check leaves it and its people alone. The accounts themselves are never deleted, and the agreement and the roster are kept.' ),
	false !== strpos( $g8_site, 'when Airtable moves it' ),
	false !== strpos( html_entity_decode( draw_settings( 'institutions' ), ENT_QUOTES ), 'An institution leaves the pipeline when Airtable moves it to a stage outside' ),
), array( true, false, true ) );
ck( 'and the Advanced tab\'s stages row keeps its help to one short sentence and says in its Details fold that one with no stage at all is left alone',
    array(
        false !== strpos( $adv_html, '<p class="description">An institution at any of these stages is in the pipeline, and one moved to a stage outside the list has left it, so the list cannot be left empty.</p>' ),
        false !== strpos( $adv_html, 'An institution with no stage at all is left alone: the sync does not close its agreement or take its people off it.' ),
    ),
    array( true, true ) );

ck( 'and the four rules\' answers begin with the same words, Remove and then Leave',
    $first_words,
    array_fill_keys( array_keys( $rules ), array( 'Remove', 'Leave' ) ) );

// A screen reader entering a rule's answers hears the group's name first, the question the rule
// answers, as core's forms name a group of radios: "Its people" and "Its accounts" name what two of
// them decide, and the heading above says when, which the group then says itself.
$legends = array();

foreach ( $rules as $name => $tab ) {
	$legends[ $name ] = legend_of( draw_settings( $tab ), $name );
}

ck( 'and each rule\'s answers are a group named for a screen reader by the question it answers',
    $legends,
    array(
        'on_inactive'             => 'When a mentor is no longer active',
        'student_on_inactive'     => 'When a student leaves the program',
        'institution_on_inactive' => 'When an institution leaves the pipeline',
        'sponsor_on_inactive'     => 'When a sponsor is no longer Approved',
    ) );

$rules_other = array(
	'on_inactive'             => 'keep',
	'student_on_inactive'     => 'keep',
	'institution_on_inactive' => 'keep',
	'sponsor_on_inactive'     => 'revoke',
);

store_settings( array_merge( $defaults, $rules_other ) );

$other_drawn = rules_drawn( $rules );

// What each tab's form posts for its rules, as a browser sends it: the ticked answer's value.
$posted = array();

foreach ( $rules as $name => $tab ) {
	foreach ( (array) $other_drawn[ $name ] as $answer ) {
		if ( $answer[2] ) {
			$posted[ $tab ][ $name ] = $answer[0];
		}
	}
}

$saved_back = array();

foreach ( $posted as $tab => $fields ) {
	store_settings( array_merge( $defaults, $rules_other ) );
	press_tab( $tab, $fields );

	$saved_back = array_merge( $saved_back, array_intersect_key( WPCPM_Settings::get(), $fields ) );
}

ck( 'and with each rule stored at its other answer, that answer is the one ticked, and the tab\'s Save posts it back as stored',
    array( $other_drawn, $saved_back ),
    array( rules_ticked( $remove_then_leave, $rules_other ), $rules_other ) );

$GLOBALS['umeta'] = array();

echo "\n=== Each tool keeps its settings on its own screen ===\n";

// The Settings design of 28 September 2026: a tool with settings draws them in a Settings section at
// the top of its own screen, after its title, its lede and its notices and before the rest of it, and
// the screen's links that sent a manager to the Settings screen for them open that section instead.
// The Student Duplicate Finder's screen is drawn whole in bin/test-duplicate-finder.php.

/**
 * Where each of these first occurs on a screen, in the order given.
 *
 * @param string   $html    The screen.
 * @param string[] $needles What to find.
 * @return array<string, int|null> Each needle => its offset, or null when it does not occur.
 */
function offsets_of( $html, array $needles ) {
	$found = array();

	foreach ( $needles as $needle ) {
		$at               = strpos( $html, $needle );
		$found[ $needle ] = false === $at ? null : $at;
	}

	return $found;
}

/**
 * Whether the needles occur, every one of them, in the order given.
 *
 * @param array $offsets `offsets_of()`'s answer.
 * @return bool
 */
function in_order( array $offsets ) {
	$last = -1;

	foreach ( $offsets as $at ) {
		if ( null === $at || $at <= $last ) {
			return false;
		}

		$last = $at;
	}

	return true;
}

/**
 * The ids a screen's Settings section gives its elements that another element of the screen also has.
 *
 * @param string $html The screen.
 * @return string[]
 */
function section_ids_shared( $html ) {
	$section = preg_match( '#<div class="wpcpm-card"><h2 id="settings">Settings</h2>.*?</form>\s*</div>#s', $html, $found ) ? $found[0] : '';

	preg_match_all( '#\sid="([^"]*)"#', $section, $own );
	preg_match_all( '#\sid="([^"]*)"#', $html, $all );

	$counts = array_count_values( $all[1] );
	$shared = array();

	foreach ( array_unique( $own[1] ) as $id ) {
		if ( $counts[ $id ] > 1 ) {
			$shared[] = $id;
		}
	}

	return $shared;
}

// Need help?, switched off and with no provider, as a manager finds it who has just turned it off.
store_settings( array_merge( $defaults, array( 'handbook_enabled' => false ) ) );
$GLOBALS['signed_in'] = 30;
$handbook_screen      = draw_tool_screen( 'handbook' );

ck( 'Need help?\'s screen opens on its Settings section: after its title, its lede and its notice, and before how answers are produced and the question box',
    in_order( offsets_of( $handbook_screen, array( '<h1>Need help?</h1>', '<p class="wpcpm-lede">', 'Need help? is switched off, so it is not answering anybody.', '<h2 id="settings">Settings</h2>', '<h2>How answers are produced</h2>', '<h2>Try a question</h2>' ) ) ),
    true );

// The provider is Settings > Connectors' since AI Mentor R1, so its row links there, not up to this section.
ck( 'and the link that sent a manager to the Settings section opens it on this screen, the provider row\'s going to Connectors and no link to the Settings screen at all',
    array(
        substr_count( $handbook_screen, '<a href="#settings">Turn it on in Settings</a>' ),
        substr_count( $handbook_screen, '<a href="https://example.test/wp-admin/options-connectors.php">Set one up in Settings &gt; Connectors</a>' ),
        preg_match_all( '#href="[^"]*page=wpcpm-settings\b#', $handbook_screen ),
        substr_count( $handbook_screen, 'id="settings"' ),
    ),
    array( 1, 1, 0, 1 ) );

// The Mentor Status Checker, with Airtable not connected yet.
store_settings( $defaults );
$GLOBALS['signed_in'] = 31;
$checker_screen       = draw_tool_screen( 'mentor-status-checker' );

ck( 'the Mentor Status Checker\'s screen opens on its Settings section: after its title, its notice and its lede, and before what a run writes, its buttons and its results',
    in_order( offsets_of( $checker_screen, array( '<h1>Mentor Status Checker</h1>', 'Airtable is not connected: the applications selected on this site are checked', '<p class="wpcpm-lede">', '<h2 id="settings">Settings</h2>', 'Promoting writes to the shared Airtable base', '<div class="wpcpm-checker-controls">', 'wpcpm-checker-results' ) ) ),
    true );

// The token is not one of the checker's settings: that link still opens the Settings screen, where
// the token is, and nothing else on the screen does.
ck( 'and its one link to the Settings screen is the token\'s, which is kept there',
    array( preg_match_all( '#href="[^"]*page=wpcpm-settings\b#', $checker_screen ), substr_count( $checker_screen, '<a href="https://example.test/wp-admin/admin.php?page=wpcpm-settings">Open settings</a>' ), substr_count( $checker_screen, 'id="settings"' ) ),
    array( 1, 1, 1 ) );

// Since 1.122.33 the applications selected on this site are checked without Airtable.
preg_match( '#<button type="button" class="button button-primary" id="wpcpm-checker-run-dry"[^>]*>#', $checker_screen, $run_dry_button );
preg_match( '#<button type="button" class="button" id="wpcpm-checker-run-apply"[^>]*>#', $checker_screen, $run_apply_button );
preg_match( '#<button type="button" class="button" id="wpcpm-checker-promote-all"[^>]*>#', $checker_screen, $promote_all_button );
ck( 'the Mentor Status Checker\'s screen with Airtable not connected says what is checked and what is not, and its run buttons are enabled; Promote all eligible waits for a row to promote',
    array(
        1 === substr_count( $checker_screen, 'Airtable is not connected: the applications selected on this site are checked, Airtable&#039;s mentors are not, and a mentor made from an application gets no Airtable row until it is. <a href="https://example.test/wp-admin/admin.php?page=wpcpm-settings">Open settings</a>' ),
        false === strpos( $run_dry_button[0], 'disabled' ),
        false === strpos( $run_apply_button[0], 'disabled' ),
        false !== strpos( $promote_all_button[0], 'disabled' ),
    ),
    array( true, true, true, true ) );
ck( 'what a run writes is said truly: promoting makes a mentor of an application and invites them, except an Administrator or an account not yet confirmed, and Report only writes nothing to Airtable and makes nobody a mentor, while it notes each look on the application',
    1 === substr_count( $checker_screen, 'Promoting writes to the shared Airtable base, so the token also needs the &quot;data.records:write&quot; scope, and, where Make mentors from applications is on, makes a mentor on this site of each application whose course shows and sends them the invitation with the welcome, unless the account is an Administrator&#039;s or is not yet confirmed as the person&#039;s. &quot;Report only&quot; writes nothing to Airtable and makes nobody a mentor: it notes on each application when it was checked and what was found.' ) && false === strpos( $checker_screen, 'never writes anything' ),
    true );
ck( 'its lede names both sources, and the box that stops Airtable\'s',
    false !== strpos( $checker_screen, '<p class="wpcpm-lede">' ) && false !== strpos( $checker_screen, 'Every application selected on this site, and, until Stop checking mentors in Airtable is ticked, every mentor whose Airtable status is <code>Vetted - positive</code>, is looked up on WordPress.org. Where the contribution history records completing <em>WordPress Credits Mentor&#039;s Course</em>, an application is made a mentor on this site, and an Airtable mentor&#039;s status is changed to <code>Active</code>.' ),
    true );
ck( 'the box that stops Airtable\'s mentors is drawn under Check mentors with status and above Promote them to, unticked, with the sentence saying when to tick it',
    array(
        in_order( offsets_of( $checker_screen, array( 'Check mentors with status', '<th scope="row">Mentors in Airtable</th>', '<input type="checkbox" name="checker_skip_airtable" value="1"> Stop checking mentors in Airtable', 'Promote them to' ) ) ),
        false !== strpos( $checker_screen, '<p class="description">Tick it once no mentor in Airtable holds the status above: until then the mentors selected in Airtable before applications moved to this site are checked too.</p>' ),
    ),
    array( true, true ) );
store_settings( array_merge( $defaults, array( 'checker_skip_airtable' => true ) ) );
ck( 'and ticked once a person has ticked it', false !== strpos( draw_tool_screen( 'mentor-status-checker' ), '<input type="checkbox" name="checker_skip_airtable" value="1" checked=\'checked\'> Stop checking mentors in Airtable' ), true );
WPCPM_Mentor_Checker_Runner::$last_run = array( 'started' => 5, 'rows' => array(), 'airtable_error' => 'Airtable is out of reach.' );
$left_out_screen                       = draw_tool_screen( 'mentor-status-checker' );
WPCPM_Mentor_Checker_Runner::$last_run = array( 'started' => 5, 'rows' => array() );
$no_left_out_screen                    = draw_tool_screen( 'mentor-status-checker' );
ck( 'a run that left Airtable\'s mentors out says so above the results, and one that did not leaves the line hidden',
    array(
        1 === substr_count( $left_out_screen, '<p class="wpcpm-warning wpcpm-checker-left-out" id="wpcpm-checker-left-out" role="status">Airtable could not be read, so its mentors were left out of this run: Airtable is out of reach.</p>' ),
        in_order( offsets_of( $left_out_screen, array( 'id="wpcpm-checker-left-out"', 'id="wpcpm-checker-progress"', 'wpcpm-checker-results' ) ) ),
        1 === substr_count( $no_left_out_screen, '<p class="wpcpm-warning wpcpm-checker-left-out" id="wpcpm-checker-left-out" role="status" hidden></p>' ),
    ),
    array( true, true, true ) );

// The owner's spacing rule (the trial of 17 October 2026): the status line keeps half a line, 6.5
// pixels at 13, above and below it, and the warning under it had a paragraph's whole line, 13, which
// opened a gap of 13 where the screen's rhythm is 6.5. Its own class takes half a line above it, and
// keeps the whole line it had below it, so no other gap moves; a class outranks wp-admin's `p` rule.
$left_out_css = array();

foreach ( css_rules( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/css/mentor-checker.css' ) ) as $rule ) {
	if ( false !== strpos( $rule[0], 'wpcpm-checker-left-out' ) || false !== strpos( $rule[0], 'wpcpm-checker-status' ) ) {
		$left_out_css[ $rule[0] ] = array( $rule[1]['margin'] ?? null, specificity( $rule[0] ) > specificity( 'p' ) );
	}
}

ck( 'the left-out warning sits half a line under the status line, as the status line\'s own margin does, and keeps its whole line below',
    $left_out_css,
    array(
        '.wpcpm-checker-status'   => array( '0.5em 0', true ),
        '.wpcpm-checker-left-out' => array( '0.5em 0 1em', true ),
    ) );
WPCPM_Mentor_Checker_Runner::$last_run = array();
store_settings( $defaults );

unset( $GLOBALS['signed_in'] );

// The Emails tool's contact address and the checker's webhook are refused through the same map as
// every other setting (1.123.58): the stored value stays, last_refused() names the setting with its
// sentence, the outcome is saved-except, and the two flashes that said so before are not set any more.
$webhook_typed = 'https://example.test/' . 'hook';
$webhook_said  = 'Give the address Slack showed when the incoming webhook was made, or type remove to clear it. The webhook saved before was kept.';
$contact_said  = 'Enter one email address, such as program@example.org, or leave the box empty to name none. The address saved before was kept.';

store_settings( array_merge( $defaults, array( 'mail_contact' => 'programs@example.test', 'checker_slack_webhook' => $hook ) ) );
$GLOBALS['signed_in'] = 63;

press_tab( 'tool:emails', array( 'mail_contact' => 'name@' ) );
$contact_refusal = array( WPCPM_Settings::get()['mail_contact'], WPCPM_Settings::last_refused(), $GLOBALS['umeta'][63][ WPCPM_Flash::META ]['settings'] ?? null );
press_tab( 'tool:mentor-status-checker', array( 'checker_slack_webhook' => $webhook_typed ) );
$webhook_refusal = array( WPCPM_Settings::get()['checker_slack_webhook'], WPCPM_Settings::last_refused(), $GLOBALS['umeta'][63][ WPCPM_Flash::META ]['settings'] ?? null );
$old_flashes     = array_intersect_key( $GLOBALS['umeta'][63][ WPCPM_Flash::META ] ?? array(), array( 'emails-contact-refused' => 1, 'checker-webhook-refused' => 1 ) );

ck( 'a contact address that is no address is refused through the map: the stored one stays, the sentence names it, the outcome is saved-except',
    $contact_refusal, array( 'programs@example.test', array( 'mail_contact' => $contact_said ), 'saved-except' ) );
ck( 'and a webhook that is not Slack\'s the same, and neither old flash is set any more',
    array( $webhook_refusal, $old_flashes ), array( array( $hook, array( 'checker_slack_webhook' => $webhook_said ), 'saved-except' ), array() ) );

$webhook_screen = next_request( static function () { return draw_tool_settings( 'mentor-status-checker' ); } );

ck( 'the checker\'s Settings section draws the webhook\'s sentence at its field, and not the typing: a secret is never drawn back',
    array(
        false !== strpos( $webhook_screen, '<p class="wpcpm-field__problem" id="wpcpm-checker_slack_webhook-problem">' . $webhook_said . '</p>' ),
        false !== strpos( $webhook_screen, $webhook_typed ),
        false !== strpos( $webhook_screen, 'aria-invalid="true" aria-describedby="wpcpm-checker_slack_webhook-problem"' ),
    ),
    array( true, false, true ) );

unset( $GLOBALS['signed_in'] );
store_settings( $defaults );

// A tool is called by its name, as the menu and the Overview call it, and its section by what it is.
ck( 'on each tool\'s screen the title is the tool\'s name, the section is called Settings, with no "Tool:" and no "Tool" pill, and none of the section\'s ids is another element\'s',
    array(
        array( substr_count( $handbook_screen, '<h1>Need help?</h1>' ), substr_count( $checker_screen, '<h1>Mentor Status Checker</h1>' ) ),
        array( substr_count( $handbook_screen . $checker_screen, 'Tool:' ), substr_count( $handbook_screen . $checker_screen, 'wpcpm-count' ) ),
        array( section_ids_shared( $handbook_screen ), section_ids_shared( $checker_screen ) ),
    ),
    array( array( 1, 1 ), array( 0, 0 ), array( array(), array() ) ) );

// With results on the screen, the checker draws both of its small forms, Clear cached profile results
// and Clear results: each carries its nonce under the name its handler reads, in a field with an id
// of its own, where core's field takes its id from its name and gave two elements of the screen one.
WPCPM_Mentor_Checker_Runner::$last_run = array(
	'started' => 1757000000,
	'rows'    => array( array( 'record_id' => 'recPROBE0000000001', 'name' => 'Probe Mentor', 'state' => 'not_completed' ) ),
);
$GLOBALS['signed_in']                  = 33;
$checker_with_rows                     = draw_tool_screen( 'mentor-status-checker' );
WPCPM_Mentor_Checker_Runner::$last_run = array();

unset( $GLOBALS['signed_in'] );

preg_match_all( '#\sid="([^"]*)"#', $checker_with_rows, $checker_ids );
preg_match_all( '#<input type="hidden" id="([^"]*)" name="_wpnonce" value="([^"]*)" />#', $checker_with_rows, $checker_nonces, PREG_SET_ORDER );

$checker_twice = array();

foreach ( array_count_values( $checker_ids[1] ) as $id => $times ) {
	if ( $times > 1 ) {
		$checker_twice[ $id ] = $times;
	}
}

$checker_nonce_fields = array();

foreach ( $checker_nonces as $nonce ) {
	$checker_nonce_fields[] = array( $nonce[1], $nonce[2] );
}

ck( 'the checker\'s two small forms each carry the nonce their handler checks, in a field with an id of its own, and no element of the screen shares an id',
    array( false !== strpos( $checker_with_rows, 'Probe Mentor' ), $checker_nonce_fields, $checker_twice ),
    array(
        true,
        array(
            array( 'wpcpm-checker-flush-nonce', 'nonce:wpcpm_checker_flush_cache' ),
            array( 'wpcpm-checker-clear-nonce', 'nonce:wpcpm_checker_clear_results' ),
        ),
        array(),
    ) );

// Every settings form opens the one way, through the screen's one opener: the form, the nonce under
// its own name, which is also how the save handler tells a settings form was posted, and the scope.
$tool_base_source = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-tool.php' );
$tool_render      = method_source( $tool_base_source, 'render_settings' );
$opener           = method_exists( 'WPCPM_Settings_Screen', 'open_settings_form' ) ? new ReflectionMethod( 'WPCPM_Settings_Screen', 'open_settings_form' ) : null;

ck( 'every settings form, a tab\'s and a tool\'s Settings section, opens through the screen\'s one public opener, and the tool base prints neither the nonce nor the scope itself',
    array(
        null === $opener ? null : array( $opener->isPublic(), $opener->isStatic() ),
        substr_count( $tool_render, 'WPCPM_Settings_Screen::open_settings_form( ' ),
        substr_count( $tool_render, 'SETTINGS_NONCE' ),
        substr_count( $tool_render, 'SETTINGS_TAB_FIELD' ),
    ),
    array( array( true, true ), 1, 0, 0 ) );

$GLOBALS['umeta'] = array();

echo "\n=== The Connection tab says where the tools' own settings are ===\n";

// A manager who remembers the three tools' settings on this screen opens it looking for them, and it
// opens on Connection: the tab's first line, under the tab bar and above Airtable, names the three
// and links each to the Settings section of its own screen. No other tab says it again.
$connection_lede = preg_match( '#</nav>\s*<form\b[^>]*>.*?<p class="wpcpm-lede">(.*?)</p>\s*<h2>Airtable</h2>#s', draw_settings( 'connection' ), $found ) ? $found[1] : '';

preg_match_all( '#<a href="([^"]*)">([^<]*)</a>#', $connection_lede, $lede_links, PREG_SET_ORDER );

$linked = array();

foreach ( $lede_links as $link ) {
	$linked[] = array( html_entity_decode( $link[2], ENT_QUOTES ), $link[1] );
}

$keeps = array();

foreach ( array_keys( $keeping ) as $id ) {
	$keeps[ $id ] = array() !== WPCPM_Tools::get( $id )->settings_keys();
}

$ledes_elsewhere = array();

foreach ( array_keys( $want_tabs ) as $slug ) {
	if ( 'connection' !== $slug && false !== strpos( draw_settings( $slug ), 'wpcpm-lede' ) ) {
		$ledes_elsewhere[] = $slug;
	}
}

ck( 'the Connection tab opens on one sentence naming the four tools that keep their settings on their own screens, each a link to its Settings section there, and no other tab says it',
    array( html_entity_decode( strip_tags( $connection_lede ), ENT_QUOTES ), $linked, $keeps, $ledes_elsewhere ),
    array(
        'The Mentor Status Checker, the Student Duplicate Finder, Need help? and Emails keep their settings on their own screens, under WPCredits Program > Tools.',
        array(
            array( 'Mentor Status Checker', $keeping['mentor-status-checker'] . '#settings' ),
            array( 'Student Duplicate Finder', $keeping['duplicate-finder'] . '#settings' ),
            array( 'Need help?', $keeping['handbook'] . '#settings' ),
            array( 'Emails', $keeping['emails'] . '#settings' ),
        ),
        array_fill_keys( array_keys( $keeping ), true ),
        array(),
    ) );

// A tool a site's filter took out of the registry has no screen to send anybody to, so the sentence,
// which names all three, is not drawn rather than drawn with a hole in it.
WPCPM_Tools::$removed = array( 'handbook' );
$without_one          = draw_settings( 'connection' );
WPCPM_Tools::$removed = array();

ck( 'and with one of the three taken out of the registry, the sentence is not drawn',
    false !== strpos( $without_one, 'wpcpm-lede' ), false );

echo "\n=== The guides say where each tool's settings are ===\n";

// Guide 31 is the Settings screen's: it has no Tools tab, and says where the tools' settings are.
// Guide 32 is the tools': each tool it describes that keeps settings has a Settings section there.
$guide_31 = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'docs/sections/31-admin-settings.md' );
$guide_32 = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'docs/sections/32-admin-tools.md' );

$tool_parts = array();

foreach ( array( 'Mentor Status Checker', 'Need help?', 'Emails' ) as $tool_name ) {
	$part                     = preg_match( '/^### ' . preg_quote( $tool_name, '/' ) . '\n(.*?)(?=^### |\z)/ms', $guide_32, $found ) ? $found[1] : '';
	$tool_parts[ $tool_name ] = 1 === preg_match( '/^#### Settings$/m', $part );
}

ck( 'guide 31 has no Tools tab and says the tools keep their settings on their own screens, and guide 32 gives each tool with settings a Settings section',
    array( 1 === preg_match( '/^### The Tools tab$/m', $guide_31 ), false !== strpos( $guide_31, 'eighth' ), false !== strpos( $guide_31, 'The tools keep their own settings on their screens' ), $tool_parts ),
    array( false, false, true, array_fill_keys( array( 'Mentor Status Checker', 'Need help?', 'Emails' ), true ) ) );

echo "\n=== The Sponsors tab keeps the tiers' switch and grace date, and saves them in its own scope ===\n";

// The switch that launches the sponsor tiers and the grace date the daily run waits for, drawn by the
// Sponsors tab in a section of their own, last, as its other rows are drawn: one sentence under each
// control and the rest in its Details fold, the switch's fold holding the list of everything it turns
// on. Each is saved by the Sponsors tab alone: a save of any other tab, or of a tool's Settings
// section, leaves both as they were, whatever its request holds.
store_settings( $defaults );
$tiers_tab = draw_settings( 'sponsors' );
$tiers_at  = strpos( $tiers_tab, '<h2>Tiers</h2>' );
$tiers_end = false === $tiers_at ? false : strpos( $tiers_tab, '</table>', $tiers_at );
$tiers_row = false === $tiers_end ? array() : array_column( rows_of( substr( $tiers_tab, $tiers_at, $tiers_end - $tiers_at ) ), 'label' );

ck( 'the Sponsors tab ends on the Tiers section: the switch, then the grace date',
    array( $tiers_row, false !== $tiers_end && false === strpos( substr( $tiers_tab, $tiers_end ), '<h2>' ) ),
    array( array( 'Sponsor tiers', 'Tier grace date' ), true ) );

ck( 'the switch is a box labeled as the launch it is, off by default, and the old label is gone',
    array(
        false !== strpos( $tiers_tab, '<tr><th scope="row">Sponsor tiers</th><td><label><input type="checkbox" name="sponsor_tiers_live" value="1"> Launch the sponsor tiers</label>' ),
        strpos( $screen_source, 'Show sponsors their tier' ),
    ),
    array( true, false ) );

// The box is the launch: ticking it publishes the Partners page, whose theme template prints the
// tiers and their amounts, and turns on every surface the tiers have. The one sentence says what it does to the page; the fold
// names each other surface, each sponsor's record among them, whose tiers no sponsor sees until then. The
// Sponsor Dashboard's cards are named by the titles they carry since 27 September 2026, Sponsorship
// and Badge without "Your", and the At a glance tiles the switch gates beside them: the tier's and
// the returned event's (Institutions release 3; the next event's and the reports' left the strip).
ck( 'and says in one sentence what turning it on and off does to the Partners page, its fold naming every other surface the switch gates, and where the tiers are set until then',
    help_of( $tiers_tab, 'Sponsor tiers' ),
    array(
        array( 'Turning this on is the launch: it publishes the Partners page, and turning it off returns the page to draft.' ),
        array(
            'It also turns on the Sponsors block and its strip on the landing page, the badge a sponsor puts on its own site, the application form\'s tier question, the handbook listing for Administrators, the partnership tiles a track\'s students see and the offers its partners keep for them, the description for the partner page, the caps a tier puts on posts, and the dormant state; on the Sponsor Dashboard, the At a glance tiles for the tier and for a returned event, the Sponsorship card, the Badge card and the badge in the Sponsor Dashboard\'s header, the Reports card and the reports a sponsor\'s members open there, and the Events card with its planner; and the events lists on the Student Report Card, the Mentor Report Card and the Institution Dashboard, with the Administrator Dashboard\'s Events card and the Overview\'s count of the events waiting, and the reminders the day before each approved event.',
            'Off until the program announces the tiers: while it is off, Administrators set tiers, terms and funded lines in each sponsor\'s record, and no sponsor sees them.',
        ),
    ) );

store_settings( array_merge( $defaults, array( 'sponsor_tiers_live' => true ) ) );
ck( 'and is drawn ticked while the switch is on',
    false !== strpos( draw_settings( 'sponsors' ), '<input type="checkbox" name="sponsor_tiers_live" value="1" checked=\'checked\'> Launch the sponsor tiers' ),
    true );
store_settings( $defaults );

// "Until this day, included" is not how US English says a day belongs to a period: "Through".
ck( 'the grace date is a date field holding the day stored, and says through which day nothing goes dormant, in US English, its fold what happens from the day after',
    array(
        false !== strpos( $tiers_tab, '<input type="date" id="wpcpm-sponsor_tier_grace_until" name="sponsor_tier_grace_until" value="2026-12-31" class="regular-text" autocomplete="off" />' ),
        help_of( $tiers_tab, 'Tier grace date' ),
        strpos( $screen_source, 'Until this day, included' ),
    ),
    array(
        true,
        array( array( 'Through this day, nothing a sponsor\'s tier does not cover goes dormant.' ), array( 'From the day after, the daily run applies the tiers as set.' ) ),
        false,
    ) );

// Every mail meant for a sponsor's program manager takes one road, the assigned manager, else the
// Interest mail's addresses, else every manager (WPCPM_Sponsor_Interests::mail_manager()); the
// row's fold names each mail on that road, the tiers run's term-end mail and the event planner's
// among them.
ck( 'the Interest mail\'s row says in its fold every mail meant for a sponsor\'s Administrator, the thirty-day mail of a term\'s end and the mails about the events it plans among them, and that a new application comes here too',
    help_of( $tiers_tab, 'Who is mailed' )[1],
    array( 'A sponsor\'s interests, a mentor it would like to sponsor, its signed agreement, a problem reported with one of its codes, a warning that its codes are running low, the mail thirty days before its term ends and the mails about the events it plans, changes or cancels go to its assigned Administrator, and to these addresses when it has none. Every new sponsor application comes here too, since a new application has no Administrator yet.' ) );

// Each key, through the real handler: the Sponsors tab's Save writes it, by its own rule, and the Save
// of every other tab and of each tool's Settings section leaves it as stored, though its request
// carries it. The switch is a box, so the Sponsors tab's Save with the box unticked turns it off.
$other_scopes = array_values( array_diff( array_keys( WPCPM_Settings::scopes() ), array( 'sponsors' ) ) );
$switch_kept  = array();
$grace_kept   = array();

foreach ( $other_scopes as $scope ) {
	store_settings( array_merge( $defaults, array( 'sponsor_tiers_live' => true ) ) );
	press_tab( $scope, array() );
	$left_on = WPCPM_Settings::get()['sponsor_tiers_live'];

	store_settings( $defaults );
	press_tab( $scope, array( 'sponsor_tiers_live' => '1', 'sponsor_tier_grace_until' => '2027-06-30' ) );

	$switch_kept[ $scope ] = array( $left_on, WPCPM_Settings::get()['sponsor_tiers_live'] );
	$grace_kept[ $scope ]  = WPCPM_Settings::get()['sponsor_tier_grace_until'];
}

store_settings( $defaults );
press_tab( 'sponsors', array( 'sponsor_tiers_live' => '1' ) );
$switched_on_here = WPCPM_Settings::get()['sponsor_tiers_live'];
press_tab( 'sponsors', array() );
$switched_off_here = WPCPM_Settings::get()['sponsor_tiers_live'];

ck( 'sponsor_tiers_live is written by the Sponsors tab\'s Save, on with the box ticked and off with it unticked, and left as stored by every other tab\'s and tool\'s Save',
    array( $switched_on_here, $switched_off_here, $switch_kept ),
    array( true, false, array_fill_keys( $other_scopes, array( true, false ) ) ) );

store_settings( $defaults );
press_tab( 'sponsors', array( 'sponsor_tier_grace_until' => '2027-06-30' ) );
$grace_here = WPCPM_Settings::get()['sponsor_tier_grace_until'];
press_tab( 'sponsors', array( 'sponsor_tier_grace_until' => '2027-02-30' ) );
$grace_refused = WPCPM_Settings::get()['sponsor_tier_grace_until'];

ck( 'sponsor_tier_grace_until is written by the Sponsors tab\'s Save, a day that is not real leaving the stored one, and left as stored by every other tab\'s and tool\'s Save',
    array( $grace_here, $grace_refused, $grace_kept ),
    array( '2027-06-30', '2027-06-30', array_fill_keys( $other_scopes, '2026-12-31' ) ) );

$GLOBALS['umeta'] = array();

echo "\n=== airtable_record_url() ===\n";
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = array_merge( WPCPM_Settings::defaults(), array( 'base_id' => 'appTEST', 'students_table' => 'tbl STU', 'reports_table' => '' ) );
ck( 'a Students row address from the settings, each part encoded', WPCPM_Settings::airtable_record_url( 'students_table', 'recABCDEFGHIJKLMN' ), 'https://airtable.com/appTEST/tbl%20STU/recABCDEFGHIJKLMN' );
ck( 'a table the settings do not name gives no address', WPCPM_Settings::airtable_record_url( 'reports_table', 'recABCDEFGHIJKLMN' ), '' );
ck( 'and so does an empty record', WPCPM_Settings::airtable_record_url( 'students_table', '' ), '' );

echo "\n=== Claude access (MCP) ===\n";

// Six settings behind one switch (design of 24 October 2026, decision 5, and the people ceiling of
// Phase B): the switch, the accounts that may connect, three ceilings per account (answers an hour,
// answers a day, lookups of people an hour), and how long the log of answers is kept. They are the
// Security tab's, and the later parts of the release read them with `WPCPM_Settings::get_value()`.
$mcp_keys = array( 'mcp_enabled', 'mcp_users', 'mcp_calls_per_hour', 'mcp_calls_per_day', 'mcp_people_per_hour', 'mcp_log_days' );
$fresh    = WPCPM_Settings::defaults();

ck( 'Claude access is off by default, with nobody on the list, 120 answers an hour and 600 a day per person, 40 lookups of people an hour per person, and the log kept 90 days',
    array_map( static function ( $key ) use ( $fresh ) { return array_key_exists( $key, $fresh ) ? $fresh[ $key ] : 'no such setting'; }, $mcp_keys ),
    array( false, array(), 120, 600, 40, 90 ) );

ck( 'all six are the Security tab\'s, after the roles that must use a second factor, and no other scope\'s',
    array( WPCPM_Settings::scope_keys( 'security' ), array_values( array_intersect( $mcp_keys, array_merge( ...array_values( array_diff_key( WPCPM_Settings::scopes(), array( 'security' => 1 ) ) ) ) ) ) ),
    array( array_merge( array( 'two_factor_roles' ), $mcp_keys ), array() ) );

// The list as a form posts it, or a command line hands it over: the accounts as whole numbers, lowest
// first, each once. An ID is a positive whole number, so anything else a request could carry is no
// account and goes, and nothing that is not an array of them is a list.
$ids = static function ( $raw ) {
	return method_exists( 'WPCPM_Settings', 'user_ids' ) ? WPCPM_Settings::user_ids( $raw ) : 'WPCPM_Settings::user_ids() is not there';
};

ck( 'user_ids() keeps the positive whole numbers as numbers, lowest first, and drops zero, a negative, a word and the empty value the form always posts',
    array( $ids( array( '3', 3, 0, -2, 'x', 12, '7' ) ), $ids( array( '', '12', '4' ) ) ),
    array( array( 3, 7, 12 ), array( 4, 12 ) ) );
ck( 'each ID once, however it is spelled, and nothing that is not a whole number or its digits: a fraction, a list, a truth, a null, a number too long to be an account',
    $ids( array( 12, 3, '3', ' 4 ', array( 4 ), true, 1.5, null, '9999999999999999999999', '07' ) ),
    array( 3, 4, 12 ) );
ck( 'and no list, the empty string or nothing, is the empty list',
    array( $ids( '' ), $ids( null ), $ids( array() ) ),
    array( array(), array(), array() ) );

// A patch writes what it holds and leaves the rest as stored.
store_settings( array_merge( $fresh, array( 'mcp_users' => array( 5, 9 ), 'mcp_calls_per_hour' => 50 ) ) );
$patched = WPCPM_Settings::patch( array( 'mcp_enabled' => true ) );

ck( 'a patch of the switch stores it on and leaves the list and the ceilings as stored',
    array( $patched['mcp_enabled'] ?? null, $patched['mcp_users'] ?? null, $patched['mcp_calls_per_hour'] ?? null ),
    array( true, array( 5, 9 ), 50 ) );

WPCPM_Settings::patch( array( 'mcp_log_days' => 30 ) );

ck( 'a patch without the switch leaves it as stored, and a patch of it off switches it off and leaves the list',
    array( WPCPM_Settings::get_value( 'mcp_enabled' ), WPCPM_Settings::patch( array( 'mcp_enabled' => false ) )['mcp_enabled'] ?? null, WPCPM_Settings::get_value( 'mcp_users' ), WPCPM_Settings::get_value( 'mcp_log_days' ) ),
    array( true, false, array( 5, 9 ), 30 ) );

ck( 'a patch of the list stores it as user_ids() reads it, and an empty list empties it',
    array( WPCPM_Settings::patch( array( 'mcp_users' => array( '12', 3, 'x', 3 ) ) )['mcp_users'] ?? null, WPCPM_Settings::patch( array( 'mcp_users' => array() ) )['mcp_users'] ?? null ),
    array( array( 3, 12 ), array() ) );

// The Security tab's Save, through the real handler. The switch is a box: unticked, it posts nothing,
// and the scope's save reads that as off. The list always posts an empty value first, so unticking
// every account posts a list of nothing and empties it, where a form that never drew the list posts
// no key at all and leaves it as stored.
store_settings( array_merge( $fresh, array( 'mcp_enabled' => true, 'mcp_users' => array( 5, 9 ) ) ) );
press_tab( 'security', array( 'mcp_users' => array( '', '12', '4' ) ) );
$unticked = array( WPCPM_Settings::get_value( 'mcp_enabled' ), WPCPM_Settings::get_value( 'mcp_users' ) );

press_tab( 'security', array( 'mcp_enabled' => '1', 'mcp_users' => array( '' ) ) );
$none_ticked = array( WPCPM_Settings::get_value( 'mcp_enabled' ), WPCPM_Settings::get_value( 'mcp_users' ) );

store_settings( array_merge( $fresh, array( 'mcp_users' => array( 5, 9 ) ) ) );
press_tab( 'security', array( 'mcp_enabled' => '1' ) );
$no_list = array( WPCPM_Settings::get_value( 'mcp_enabled' ), WPCPM_Settings::get_value( 'mcp_users' ) );

ck( 'a Security save that posts no switch stores it off and the list as ticked, one with every account unticked empties the list, and one that posts no list leaves it as stored',
    array( $unticked, $none_ticked, $no_list ),
    array( array( false, array( 4, 12 ) ), array( true, array() ), array( true, array( 5, 9 ) ) ) );

$other_kept = array();

foreach ( array_diff( array_keys( WPCPM_Settings::scopes() ), array( 'security' ) ) as $scope ) {
	store_settings( array_merge( $fresh, array( 'mcp_enabled' => true, 'mcp_users' => array( 5, 9 ), 'mcp_calls_per_hour' => 50 ) ) );
	press_tab( $scope, array( 'mcp_users' => array( '' ), 'mcp_calls_per_hour' => '900' ) );

	$other_kept[ $scope ] = array( WPCPM_Settings::get_value( 'mcp_enabled' ), WPCPM_Settings::get_value( 'mcp_users' ), WPCPM_Settings::get_value( 'mcp_calls_per_hour' ) );
}

ck( 'and no other tab\'s or tool\'s Save touches the switch, the list or a ceiling, though its request carries them',
    $other_kept,
    array_fill_keys( array_diff( array_keys( WPCPM_Settings::scopes() ), array( 'security' ) ), array( true, array( 5, 9 ), 50 ) ) );

// Each number is held to its range at both ends: a ceiling of nothing would refuse every answer and
// read as a broken site, and a week is the least a log is kept, so a typo cannot empty today's record
// tonight.
$mcp_ranges = array(
	'mcp_calls_per_hour' => array( 0 => 1, 1 => 1, 1000 => 1000, 5000 => 1000 ),
	'mcp_calls_per_day'  => array( 0 => 1, 1 => 1, 10000 => 10000, 99999 => 10000 ),
	// Lookups of people: one is the least that still answers, 200 the most an hour of them can be.
	'mcp_people_per_hour' => array( 0 => 1, 1 => 1, 200 => 200, 500 => 200 ),
	'mcp_log_days'       => array( 3 => 7, 7 => 7, 365 => 365, 999 => 365 ),
);

foreach ( $mcp_ranges as $key => $answers ) {
	$stored = array();

	foreach ( $answers as $posted => $unused ) {
		store_settings( $fresh );
		$stored[ $posted ] = WPCPM_Settings::save( array( $key => (string) $posted ), 'security' )[ $key ] ?? null;
	}

	ck( sprintf( '%s is held to its range: %s', $key, implode( ', ', array_map( static function ( $posted, $kept ) { return $posted . ' is kept as ' . $kept; }, array_keys( $answers ), $answers ) ) ),
	    $stored, $answers );
}

// The Security tab draws the section after the two-factor one. The accounts are the ones holding the
// program's capability, a name and a login each; an ID saved for an account that is no longer listed
// is not drawn, so the next Save takes it off the list.
$GLOBALS['pages'] = array();

$account = static function ( $id, $name, $login ) {
	$user               = new WP_User( $id );
	$user->display_name = $name;
	$user->user_login   = $login;

	return $user;
};

$GLOBALS['users'] = array(
	3  => $account( 3, 'First Administrator', 'admin-one' ),
	7  => $account( 7, 'Second <i>Administrator</i>', 'admin-two' ),
	12 => $account( 12, '', 'admin-three' ),
	14 => $account( 14, 'admin-four', 'admin-four' ),
);

WPCPM_Two_Factor::$available = true;
WPCPM_Two_Factor::$roles     = array();

store_settings( array_merge( $fresh, array( 'mcp_users' => array( 7, 40 ) ) ) );
$claude_tab = draw_settings( 'security' );

$claude_sections = sections_of( $claude_tab );

ck( 'the Security tab draws the Claude access (MCP) section after the two-factor one, introduced by one sentence',
    array( array_column( $claude_sections, 'heading' ), $claude_sections[1]['intro'] ?? null ),
    array( array( 'Two-factor authentication', 'Claude access (MCP)' ), 'Lets the Administrators ticked below ask Claude questions that the site answers from its own records, read-only, through the MCP Adapter plugin.' ) );

ck( 'with four rows after the roles\': Turn it on, Who may connect, Limits and Keep the log for',
    array_column( rows_of( $claude_tab ), 'label' ),
    array( 'Roles that must use it', 'Turn it on', 'Who may connect', 'Limits', 'Keep the log for' ) );

// Turn it on: the box, and under it what the site knows of the adapter.
preg_match( '#<label><input type="checkbox" name="mcp_enabled" value="1"( checked=\'checked\')?> ([^<]*)</label>#', $claude_tab, $switch_box );
store_settings( array_merge( $fresh, array( 'mcp_enabled' => true ) ) );
preg_match( '#<label><input type="checkbox" name="mcp_enabled" value="1"( checked=\'checked\')?> ([^<]*)</label>#', draw_settings( 'security' ), $switch_on );

ck( 'Turn it on is one box, "Let Claude read the program\'s figures", unticked while the switch is off and ticked while it is on',
    array( isset( $switch_box[2] ) ? html_entity_decode( $switch_box[2], ENT_QUOTES ) : null, ! empty( $switch_box[1] ), ! empty( $switch_on[1] ) ),
    array( 'Let Claude read the program\'s figures', false, true ) );
ck( 'and says under it, while the MCP Adapter plugin is not active, that nothing can connect whatever the box says, in one sentence and no fold',
    help_of( $claude_tab, 'Turn it on' ),
    array( array( 'The MCP Adapter plugin is not active, so nothing can connect whatever this says.' ), array() ) );

// Who may connect: an empty value first, so that unticking every account is still a post, then a box
// for each account holding the capability, by its name and its login.
store_settings( array_merge( $fresh, array( 'mcp_users' => array( 7, 40 ) ) ) );
$claude_tab = draw_settings( 'security' );
$who_row    = '';

foreach ( rows_of( $claude_tab ) as $row ) {
	if ( 'Who may connect' === $row['label'] ) {
		$who_row = $row['cell'];
	}
}

preg_match_all( '#<label><input type="checkbox" name="mcp_users\[\]" value="(\d+)"( checked=\'checked\')?> ([^<]*)</label>#', $who_row, $who_boxes, PREG_SET_ORDER );
$hidden_empty = strpos( $who_row, '<input type="hidden" name="mcp_users[]" value="" />' );
$first_box    = strpos( $who_row, '<input type="checkbox" name="mcp_users[]"' );

ck( 'Who may connect posts an empty value ahead of its boxes, then has a box for each account that holds the capability, "name (login)", or the login alone when there is no name or the name is the login, ticked while the account is on the list',
    array( false !== $hidden_empty && false !== $first_box && $hidden_empty < $first_box, substr_count( $who_row, 'name="mcp_users[]" value=""' ),
           array_map( static function ( $box ) { return array( (int) $box[1], ! empty( $box[2] ), html_entity_decode( $box[3], ENT_QUOTES ) ); }, $who_boxes ) ),
    array( true, 1, array(
        array( 3, false, 'First Administrator (admin-one)' ),
        array( 7, true, 'Second <i>Administrator</i> (admin-two)' ),
        array( 12, false, 'admin-three' ),
        array( 14, false, 'admin-four' ),
    ) ) );
ck( 'a name is escaped where it is drawn, and an ID saved for an account that is not listed is not drawn',
    array( false !== strpos( $who_row, 'Second &lt;i&gt;Administrator&lt;/i&gt; (admin-two)' ), false === strpos( $who_row, 'value="40"' ) ),
    array( true, true ) );
ck( 'and says under the boxes how each person makes the password, in one sentence, and in the fold what a password named otherwise and a password named so can do',
    help_of( $claude_tab, 'Who may connect' ),
    array(
        array( 'Each person creates their own application password on their profile, with a name that begins with Claude, for example "Claude laptop".' ),
        array( 'A password with any other name does not open this address, and a password named this way opens nothing else.' ),
    ) );

// Limits and Keep the log for: numbers, each held to its range in the field as well.
$number_fields = array();

foreach ( $mcp_keys as $key ) {
	if ( 'mcp_enabled' !== $key && 'mcp_users' !== $key ) {
		$number_fields[ $key ] = preg_match( '#<input type="number" id="wpcpm-' . $key . '" name="' . $key . '" value="(\d+)" min="(\d+)" max="(\d+)"#', $claude_tab, $field ) ? array_map( 'intval', array_slice( $field, 1 ) ) : null;
	}
}

ck( 'the ceilings and the log\'s days are number fields holding the stored value and the range the save holds them to',
    $number_fields,
    array( 'mcp_calls_per_hour' => array( 120, 1, 1000 ), 'mcp_calls_per_day' => array( 600, 1, 10000 ), 'mcp_people_per_hour' => array( 40, 1, 200 ), 'mcp_log_days' => array( 90, 7, 365 ) ) );

preg_match_all( '#<label for="wpcpm-(mcp_calls_per_hour|mcp_calls_per_day|mcp_people_per_hour)">([^<]*)</label>#', $claude_tab, $limit_labels, PREG_SET_ORDER );

$limits_cell = '';

foreach ( rows_of( $claude_tab ) as $row ) {
	if ( 'Limits' === $row['label'] ) {
		$limits_cell = $row['cell'];
	}
}

preg_match_all( '#<label for="wpcpm-(mcp_[a-z_]+)">#', $limits_cell, $in_limits );

ck( 'Limits labels them "Answers an hour, per person", "Answers a day, per person" and "Lookups of people an hour, per person", and Keep the log for follows its field with "days" and says in one sentence what the log holds',
    array( array_column( $limit_labels, 2, 1 ), 1 === preg_match( '#<input type="number"[^>]*name="mcp_log_days"[^>]*/> days#', $claude_tab ), help_of( $claude_tab, 'Keep the log for' ) ),
    array( array( 'mcp_calls_per_hour' => 'Answers an hour, per person', 'mcp_calls_per_day' => 'Answers a day, per person', 'mcp_people_per_hour' => 'Lookups of people an hour, per person' ), true, array( array( 'Every answer and every refusal of a signed-in account is logged and kept for this many days.' ), array() ) ) );
ck( 'and all three numbers sit in the one Limits row, the lookups of people last, and Keep the log for has its own',
    array( $in_limits[1], false === strpos( $limits_cell, 'mcp_log_days' ) ),
    array( array( 'mcp_calls_per_hour', 'mcp_calls_per_day', 'mcp_people_per_hour' ), true ) );
ck( 'the lookups of people limit says in one line, under its field, what it counts: only the questions about a student, a mentor or the mentor applications, on top of the other two',
    array( help_of( $claude_tab, 'Limits' ), 1 === preg_match( '#name="mcp_people_per_hour"[^>]*/></p><p class="description">Counts only the questions about a student, a mentor or the mentor applications, on top of the two limits above\.</p>#', $limits_cell ) ),
    array( array( array( 'Counts only the questions about a student, a mentor or the mentor applications, on top of the two limits above.' ), array() ), true ) );

// A Save of the form as it is drawn writes the same settings back: nothing in it is lost, the ticked
// accounts that are listed stay, and the one that is not listed goes.
store_settings( array_merge( $fresh, array( 'mcp_enabled' => true, 'mcp_users' => array( 7, 40 ), 'mcp_calls_per_hour' => 77, 'mcp_calls_per_day' => 555, 'mcp_people_per_hour' => 33, 'mcp_log_days' => 45 ) ) );
press_tab( 'security', array( 'mcp_enabled' => '1', 'mcp_users' => array( '', '7' ), 'mcp_calls_per_hour' => '77', 'mcp_calls_per_day' => '555', 'mcp_people_per_hour' => '33', 'mcp_log_days' => '45' ) );

ck( 'the Save of the tab as drawn keeps the switch, the numbers and the listed account, and the account that was not listed is off the list',
    array_map( 'WPCPM_Settings::get_value', $mcp_keys ),
    array( true, array( 7 ), 77, 555, 33, 45 ) );

// Latest calls: the section ends with the log's newest hundred rows, in a table, or a sentence when nothing
// has been asked, and then the command that lists more. The log is read, never written, by the screen.
$GLOBALS['users'][3]->display_name  = 'First Administrator';
$GLOBALS['users'][7]->display_name  = 'Second <i>Administrator</i>';
$GLOBALS['users'][12]->display_name = '';

/** A row of the audit log as `mcp_entries()` shapes it, the call's facts under `data`. */
function call_entry( $id, $time, $actor, array $data ) {
	return array(
		'id'          => $id,
		'kind'        => 'mcp_call',
		'institution' => '',
		'sponsor'     => '',
		'subject'     => '',
		'actor'       => $actor,
		'ground'      => 'manager',
		'evidence'    => 'index',
		'message'     => '',
		'data'        => array_merge( array( 'ability' => '', 'outcome' => 'answered', 'reason' => '', 'input' => array(), 'rows' => 0, 'records' => array(), 'ms' => 0, 'password' => '', 'password_id' => '' ), $data ),
		'time'        => $time,
	);
}

/**
 * The Latest calls the Security tab drew: the heading, whether the table sits in a scrolling region named
 * by it, the column titles, each row's cells as text and as markup, the sentence when there is no table,
 * and the paragraphs after the table.
 *
 * @param string $html The Security tab.
 * @return array
 */
function latest_calls_of( $html ) {
	if ( ! preg_match( '#<h3 id="([^"]*)">Latest calls</h3>(.*?)(<p class="submit">|</form>)#s', $html, $part ) ) {
		return array();
	}

	preg_match( '#<table class="widefat striped">(.*?)</table>#s', $part[2], $table );
	preg_match_all( '#<th scope="col">([^<]*)</th>#', isset( $table[1] ) ? $table[1] : '', $heads );
	preg_match_all( '#<tr>((?:<td>.*?</td>)+)</tr>#s', isset( $table[1] ) ? $table[1] : '', $trs );

	$rows = array();
	$raw  = array();

	foreach ( $trs[1] as $tr ) {
		preg_match_all( '#<td>(.*?)</td>#s', $tr, $cells );
		$raw[]  = $cells[1];
		$rows[] = array_map( static function ( $cell ) { return html_entity_decode( $cell, ENT_QUOTES ); }, $cells[1] );
	}

	$after = isset( $table[0] ) ? substr( $part[2], strpos( $part[2], '</table>' ) + 8 ) : $part[2];

	return array(
		'id'      => $part[1],
		'heads'   => array_map( static function ( $head ) { return html_entity_decode( $head, ENT_QUOTES ); }, $heads[1] ),
		'rows'    => $rows,
		'raw'     => $raw,
		'notes'   => array_map( static function ( $note ) { return html_entity_decode( strip_tags( $note[2] ), ENT_QUOTES ); }, notes_of( $after ) ),
		'has_box' => false !== strpos( $part[2], '<div class="wpcpm-settings__scroll" tabindex="0" role="region" aria-labelledby="' . $part[1] . '">' ),
		'table'   => isset( $table[0] ),
	);
}

WPCPM_Institution_Audit::$entries = array();
WPCPM_Institution_Audit::$asked   = array();
store_settings( $fresh );
$quiet_tab = draw_settings( 'security' );
$quiet     = latest_calls_of( $quiet_tab );

ck( 'the Security tab ends Claude access with Latest calls, after the last row and inside the form, before Save, and asks the log for 100',
    array( in_order( offsets_of( $quiet_tab, array( 'name="mcp_log_days"', '>Latest calls</h3>', '<p class="submit">', '</form>' ) ) ), WPCPM_Institution_Audit::$asked ),
    array( true, array( 100 ) ) );
ck( 'Latest calls is a heading under the section\'s, not a section of its own, and the tab still has its two sections',
    array( array_column( sections_of( $quiet_tab ), 'heading' ), substr_count( $quiet_tab, '<h3 ' ) ),
    array( array( 'Two-factor authentication', 'Claude access (MCP)' ), 1 ) );
ck( 'with nothing asked yet it says so in place of the table, then where to see more',
    array( $quiet['table'] ?? null, $quiet['notes'] ?? null ),
    array( false, array( 'Nothing has been asked yet.', 'See more with wp wpcredits mcp_log.' ) ) );

$old_calls = array(
	call_entry( 905, 1792272800, 3, array( 'ability' => 'wpcpm/program-counts', 'outcome' => 'answered', 'rows' => 0, 'ms' => 1234, 'password' => 'Claude - laptop' ) ),
	call_entry( 904, 1792186400, 7, array( 'ability' => 'wpcpm/institution-summary', 'outcome' => 'answered', 'rows' => 3, 'ms' => 42, 'password' => 'claude' ) ),
	call_entry( 903, 1792100800, 12, array( 'ability' => 'wpcpm/waiting-for-decision', 'outcome' => 'refused', 'reason' => 'hour_limit', 'ms' => 2, 'password' => 'Claude - desk' ) ),
	call_entry( 902, 1792100700, 3, array( 'ability' => '', 'outcome' => 'refused', 'reason' => 'wrong_password' ) ),
	call_entry( 901, 1792100600, 3, array( 'ability' => '', 'outcome' => 'refused', 'reason' => 'fenced', 'ms' => 1, 'password' => 'Claude - laptop', 'route' => '/wp/v2/users' ) ),
	call_entry( 900, 1792100500, 3, array( 'ability' => 'wpcpm/mentor-engagement-summary', 'outcome' => 'failed', 'reason' => 'error', 'ms' => 90, 'password' => 'Claude - laptop' ) ),
	call_entry( 899, 1792100400, 99, array( 'ability' => 'wpcpm/gone-<b>ability', 'outcome' => 'answered', 'ms' => 5, 'password' => '<script>alert(1)</script>' ) ),
);

WPCPM_Institution_Audit::$entries = $old_calls;
store_settings( array_merge( $fresh, array( 'mcp_enabled' => true, 'mcp_users' => array( 7 ), 'mcp_log_days' => 45 ) ) );
$calls_tab = draw_settings( 'security' );
$calls     = latest_calls_of( $calls_tab );

ck( 'with calls logged it draws a table with the columns When, Who, Password, Asked, Outcome, Rows and Time taken',
    array( $calls['table'] ?? null, $calls['heads'] ?? null ),
    array( true, array( 'When', 'Who', 'Password', 'Asked', 'Outcome', 'Rows', 'Time taken' ) ) );
ck( 'one row for each call, newest first as the log gives them: the time in the site\'s format, the account by its display name (its login when the name is empty), the password\'s name, what was asked by the ability\'s label, the outcome, the rows and the time taken',
    array_slice( $calls['rows'] ?? array(), 0, 3 ),
    array(
        array( 'October 17, 2026 9:33 pm', 'First Administrator', 'Claude - laptop', 'Program counts', 'answered', '0', '1234 ms' ),
        array( 'October 16, 2026 9:33 pm', 'Second <i>Administrator</i>', 'claude', 'One institution', 'answered', '3', '42 ms' ),
        array( 'October 15, 2026 9:46 pm', 'admin-three', 'Claude - desk', 'What waits for an Administrator', 'refused: hour_limit', '0', '2 ms' ),
    ) );
ck( 'a refusal at the door prints "Refused at the door", a refusal by the password fence "Refused: another address", a failure just failed, and a call whose ability is no longer defined prints its stored name',
    array_map( static function ( $row ) { return array( $row[3], $row[4] ); }, array_slice( $calls['rows'] ?? array(), 3 ) ),
    array(
        array( 'Refused at the door', 'refused: wrong_password' ),
        array( 'Refused: another address', 'refused: fenced' ),
        array( 'Mentor engagement', 'failed' ),
        array( 'wpcpm/gone-<b>ability', 'answered' ),
    ) );
ck( 'an account that is gone is "A removed account", and a call with no password prints an empty cell',
    array( $calls['rows'][6][1] ?? null, $calls['rows'][3][2] ?? null ),
    array( 'A removed account', '' ) );
ck( 'every cell is escaped: a name, a password\'s name and an ability\'s stored name with markup in them arrive as text',
    array(
        false !== strpos( $calls['raw'][1][1] ?? '', 'Second &lt;i&gt;Administrator&lt;/i&gt;' ),
        false !== strpos( $calls['raw'][6][2] ?? '', '&lt;script&gt;alert(1)&lt;/script&gt;' ),
        false !== strpos( $calls['raw'][6][3] ?? '', 'wpcpm/gone-&lt;b&gt;ability' ),
        1 === preg_match( '#<script|<b>|<i>#', implode( '', array_merge( ...( $calls['raw'] ?? array() ) ) ) ),
    ),
    array( true, true, true, false ) );
ck( 'the table sits alone in a scrolling box that is a tab stop and a region named by the heading, and no other table of the tab sits outside a box but the form tables',
    array( $calls['has_box'] ?? null, scroll_boxes( $calls_tab, 'wpcpm-settings__scroll' )['boxes'], scroll_boxes( $calls_tab, 'wpcpm-settings__scroll' )['loose'] ),
    array( true, array( array( 'box' => 'div.wpcpm-settings__scroll', 'tabindex' => '0', 'role' => 'region', 'alone' => true, 'name' => 'Latest calls' ) ), array( 'form-table', 'form-table' ) ) );
ck( 'and the sentence that says where to see more follows the table',
    $calls['notes'] ?? null,
    array( 'See more with wp wpcredits mcp_log.' ) );
ck( 'the heading\'s id is its own on the tab',
    array( $calls['id'] ?? null, substr_count( $calls_tab, 'id="wpcpm-mcp-log"' ) ),
    array( 'wpcpm-mcp-log', 1 ) );

// The log is capped at the newest hundred by the asking, and the screen prints what it is given.
WPCPM_Institution_Audit::$entries = array();

for ( $n = 0; $n < 130; $n++ ) {
	WPCPM_Institution_Audit::$entries[] = call_entry( 2000 - $n, 1792272800 - $n, 3, array( 'ability' => 'wpcpm/program-counts', 'password' => 'Claude - laptop' ) );
}

WPCPM_Institution_Audit::$asked = array();
$many = latest_calls_of( draw_settings( 'security' ) );

ck( 'with more than a hundred calls logged the screen asks for 100 and prints 100 rows',
    array( WPCPM_Institution_Audit::$asked, count( $many['rows'] ?? array() ) ),
    array( array( 100 ), 100 ) );

// The stylesheet: the box scrolls inside itself, never the page, and is no taller than a screen, so Save
// stays within reach; and it is a tab stop with the focus ring wp-admin gives a focused link.
$admin_css = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/css/admin.css' );
$box_rules = scroll_css_decls( $admin_css, '.wpcpm-settings__scroll' );

ck( 'admin.css lets the Latest calls box scroll in both directions and holds it to a screen\'s height',
    array( $box_rules['overflow'] ?? null, isset( $box_rules['max-height'] ) ),
    array( 'auto', true ) );
ck( 'and gives the box a focus ring when a keyboard reaches it',
    isset( scroll_css_decls( $admin_css, '.wpcpm-settings__scroll:focus-visible' )['box-shadow'] ),
    true );

// Reading the log changes nothing: the settings are as the tab was drawn with.
ck( 'drawing the tab with calls in the log leaves the Claude access settings as stored',
    array_map( 'WPCPM_Settings::get_value', $mcp_keys ),
    array( true, array( 7 ), 120, 600, 40, 45 ) );

// The adapter's version decides what the box says, and a constant stays defined once it is, so each version
// that is not the suite's own is drawn by a copy of this suite run to this point (bin/test-abilities.php
// does the same for the registration). The copy draws the Security tab on the live site's address, with the
// adapter at the version it is given, and prints what is under Turn it on as its last line.
if ( isset( $argv[1], $argv[2] ) && 'child-adapter' === $argv[1] ) {
	define( 'WP_MCP_VERSION', $argv[2] );
	store_settings( $fresh );
	$GLOBALS['rest_root'] = 'https://wordpresseducation.org/wp-json/';

	echo "\n" . json_encode( help_of( draw_settings( 'security' ), 'Turn it on' ) ) . "\n";
	exit( 0 );
}

/** What is under Turn it on while the adapter is at a version, as a copy of this suite draws it on the live address. */
function adapter_line_at( $version ) {
	$out = array();
	exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' child-adapter ' . escapeshellarg( $version ) . ' 2>&1', $out, $status );

	$last = (array) json_decode( (string) end( $out ), true );

	return array( 'status' => $status, 'help' => $last );
}

ck( 'the floor the Security tab names is the floor the abilities hold', WPCPM_Abilities::ADAPTER_MIN, '0.7.1' );

foreach ( array( '0.7.0', '0.6.9', '0.7.0-rc.1' ) as $older ) {
	$line = adapter_line_at( $older );
	$text = isset( $line['help'][0][0] ) ? $line['help'][0][0] : '';

	ck( "while the adapter is active at $older, which is older than Claude access works with, Turn it on says so in one sentence and no fold, and that nothing can connect",
	    array( $line['status'], $line['help'] ),
	    array( 0, array( array( "MCP Adapter $older is active, but Claude access needs 0.7.1 or later, so nothing can connect." ), array() ) ) );
	ck( "and that line, at $older, is one sentence in one paragraph of at most 160 characters, like every row's help",
	    array( sentences_in( $text ), strlen( $text ) <= 160, count( isset( $line['help'][0] ) ? $line['help'][0] : array() ) ),
	    array( 1, true, 1 ) );
}

foreach ( array( '0.7.1', '0.7.2', '0.8.0', '0.10.0' ) as $newer ) {
	$line = adapter_line_at( $newer );

	ck( "while the adapter is active at $newer, which Claude access works with, Turn it on says the version and where Claude connects",
	    array( $line['status'], $line['help'] ),
	    array( 0, array( array( "MCP Adapter $newer is active, and Claude connects at https://wordpresseducation.org/wp-json/mcp/wpcredits." ), array() ) ) );
}

// The address printed is built from the server's own route, not typed a second time.
$screen_source = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-settings-screen.php' );
ck( 'the address the tab prints is built from WPCPM_MCP::ROUTE_NAMESPACE and WPCPM_MCP::ROUTE, and the literal is nowhere in the screen',
    array( false !== strpos( $screen_source, "rest_url( WPCPM_MCP::ROUTE_NAMESPACE . '/' . WPCPM_MCP::ROUTE )" ), false !== strpos( $screen_source, "'mcp/wpcredits'" ) ),
    array( true, false ) );
ck( 'and WPCPM_MCP\'s two parts make the address the guide gives', '/wp-json/' . WPCPM_MCP::ROUTE_NAMESPACE . '/' . WPCPM_MCP::ROUTE, '/wp-json/mcp/wpcredits' );

// With the plugin active the box says where Claude connects. A constant stays defined, so this is the
// last thing the suite draws.
define( 'WP_MCP_VERSION', '0.7.1' );
store_settings( $fresh );

ck( 'while the MCP Adapter plugin is active, Turn it on says which version and where Claude connects',
    help_of( draw_settings( 'security' ), 'Turn it on' )[0],
    array( 'MCP Adapter 0.7.1 is active, and Claude connects at https://example.test/wp-json/mcp/wpcredits.' ) );

// The house rule on the draw the live site makes, where the adapter is active: one sentence of help
// under the box, in one paragraph, at most 160 characters, and no fold, with a realistic address
// (the site's own, which is longer than the suite's) and a version of the adapter's shape.
$GLOBALS['rest_root'] = 'https://wordpresseducation.org/wp-json/';
$live_row             = help_of( draw_settings( 'security' ), 'Turn it on' );
$live_line            = isset( $live_row[0][0] ) ? $live_row[0][0] : '';

ck( 'and with the site\'s own address that help is one sentence in one paragraph of at most 160 characters, with no fold, as every row\'s help outside a fold is',
    array( $live_line, sentences_in( $live_line ), strlen( $live_line ) <= 160, count( $live_row[0] ), $live_row[1] ),
    array( 'MCP Adapter 0.7.1 is active, and Claude connects at https://wordpresseducation.org/wp-json/mcp/wpcredits.', 1, true, 1, array() ) );

$GLOBALS['rest_root'] = 'https://example.test/wp-json/';

/* ---- Areas of responsibility (Institutions off Airtable, R1) ------------ */

echo "\n=== Areas of responsibility ===\n";

$GLOBALS['users'] = array(
	11 => (function () { $u = new WP_User( 11 ); $u->display_name = 'Ana Admin'; return $u; })(),
	12 => (function () { $u = new WP_User( 12 ); $u->display_name = 'Bo Boss'; return $u; })(),
	13 => (function () { $u = new WP_User( 13 ); $u->display_name = 'Cy Client'; return $u; })(),
);
$GLOBALS['manage'] = array( 11, 12 );
$POLAND = 'recPOLAND00000001';
$EGYPT  = 'recEGYPT00000001';

ck( 'the areas and the region overrides are settings, empty to start with',
    array( $defaults['institution_areas'], $defaults['institution_regions'] ),
    array( array( 'countries' => array(), 'regions' => array() ), array() ) );
ck( 'and in the Institutions scope alone',
    array_keys( array_filter( array_map( static function ( $scope ) { return in_array( 'institution_areas', WPCPM_Settings::scope_keys( $scope ), true ) && in_array( 'institution_regions', WPCPM_Settings::scope_keys( $scope ), true ); }, array_combine( array_keys( $scopes ), array_keys( $scopes ) ) ) ) ),
    array( 'institutions' ) );

$GLOBALS['opts'] = array();
$before = WPCPM_Settings::get();
$saved  = WPCPM_Settings::save(
	array(
		'institution_areas'   => array( 'regions' => array( 'europe' => '12', 'asia' => '' ), 'countries' => array( $POLAND => '11' ) ),
		'institution_regions' => array( 'move_country' => $EGYPT, 'move_region' => 'middle-east' ),
		'agreement_review_days' => '9',
		'mail_contact'        => 'someone@example.org',
	),
	'institutions'
);
ck( 'a save of the Institutions scope writes the areas and the moves',
    array( $saved['institution_areas'], $saved['institution_regions'] ),
    array( array( 'countries' => array( $POLAND => 11 ), 'regions' => array( 'europe' => 12 ) ), array( $EGYPT => 'middle-east' ) ) );
ck( 'and the scope\'s other settings, and no other scope\'s', array( $saved['agreement_review_days'], $saved['mail_contact'] ), array( 9, $before['mail_contact'] ) );

$GLOBALS['opts'] = array();
WPCPM_Settings::save( array( 'institution_areas' => array( 'regions' => array( 'europe' => '12' ) ) ), 'institutions' );
$other = WPCPM_Settings::save( array( 'institution_areas' => array( 'regions' => array( 'asia' => '11' ) ) ), 'people' );
ck( 'a save of another scope leaves the areas alone', $other['institution_areas'], array( 'countries' => array(), 'regions' => array( 'europe' => 12 ) ) );

$kept = WPCPM_Settings::save(
	array(
		'institution_areas'     => array( 'regions' => array( 'europe' => '13' ) ),
		'agreement_review_days' => '11',
	),
	'institutions'
);
ck( 'a refused areas post keeps the stored areas and saves the scope\'s other settings',
    array( $kept['institution_areas'], $kept['agreement_review_days'] ),
    array( array( 'countries' => array(), 'regions' => array( 'europe' => 12 ) ), 11 ) );
ck( 'and last_refused() names the sentence',
    WPCPM_Settings::last_refused(),
    array( 'institution_areas' => 'That account is not an Administrator, so the areas were not saved.' ) );

$twice = WPCPM_Settings::save( array( 'institution_areas' => array( 'countries' => array( $POLAND => '12' ), 'add_country' => $POLAND, 'add_user' => '11' ) ), 'institutions' );
ck( 'a country given twice is refused and the refusal names it',
    array( $twice['institution_areas']['countries'], WPCPM_Settings::last_refused() ),
    array( array(), array( 'institution_areas' => 'Poland is already given to Bo Boss. Change it in its own row, so the country has one Administrator.' ) ) );

$drawn = draw_settings( 'institutions' );
ck( 'the Institutions tab draws the Areas section after Applications and enrollment, before the Landing page',
    array( strpos( $drawn, 'Applications and enrollment' ) < strpos( $drawn, 'Areas of responsibility' ), strpos( $drawn, 'Areas of responsibility' ) < strpos( $drawn, 'Landing page' ) ),
    array( true, true ) );
ck( 'in the settings form, with the areas\' own fields', array( false !== strpos( $drawn, 'name="institution_areas[regions][europe]"' ), false !== strpos( $drawn, 'name="institution_regions[move_region]"' ) ), array( true, true ) );

echo "\n=== The whole-branch review: turning people_shadow off clears the fill's staging (item 160) ===\n";

// The fill and the students sync, stood in only from here, inside a condition, so no save above meets them: the fill
// records the groups whose staging it is asked to clear; the sync gives its state option's name.
if ( ! class_exists( 'WPCPM_People_Fill' ) ) {
	class WPCPM_People_Fill {
		public static $cleared = array();
		public static function clear_stage( $group = '' ): void { self::$cleared[] = (string) $group; }
	}
}
if ( ! class_exists( 'WPCPM_Students_Sync' ) ) {
	class WPCPM_Students_Sync {
		const OPT_STATE = 'wpcpm_students_state';
	}
}

/**
 * The groups whose staging a change of people_shadow clears, with the two syncs' states as given.
 *
 * @param bool        $from     The setting before.
 * @param bool        $to       The setting after.
 * @param string|null $students The students sync's phase, or null for no run.
 * @param string|null $mentors  The mentors sync's phase, or null for no run.
 * @param string      $how      'tab' (the Advanced tab's Save), 'scope' (a save of the scope) or 'patch'.
 * @return string[]
 */
function w1b_cleared( $from, $to, $students = null, $mentors = null, $how = 'tab' ) {
	WPCPM_Settings::patch( array( 'people_shadow' => $from ) );
	unset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ], $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ] );
	foreach ( array( WPCPM_Students_Sync::OPT_STATE => $students, WPCPM_Mentors_Sync::OPT_STATE => $mentors ) as $option => $phase ) {
		if ( null !== $phase ) {
			$GLOBALS['opts'][ $option ] = array( 'phase' => $phase, 'started' => time(), 'touched' => time() );
		}
	}
	WPCPM_People_Fill::$cleared = array();
	if ( 'patch' === $how ) {
		WPCPM_Settings::patch( array( 'people_shadow' => $to ) );
	} elseif ( 'scope' === $how ) {
		WPCPM_Settings::save( array( 'people_shadow' => $to ? '1' : '' ), 'advanced' );
	} else {
		press_tab( 'advanced', $to ? array( 'people_shadow' => '1' ) : array() );
	}
	$cleared = WPCPM_People_Fill::$cleared;
	unset( $GLOBALS['opts'][ WPCPM_Students_Sync::OPT_STATE ], $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ] );
	return $cleared;
}

ck( 'turned off by the Advanced tab\'s Save with no sync at its record phase: both groups\' staging is cleared', w1b_cleared( true, false ), array( 'students', 'mentors' ) );
ck( 'the same through a save of the scope and through a patch', array( w1b_cleared( true, false, null, null, 'scope' ), w1b_cleared( true, false, null, null, 'patch' ) ), array( array( 'students', 'mentors' ), array( 'students', 'mentors' ) ) );
ck( 'a sync at another phase is no reason to keep its staging', w1b_cleared( true, false, 'provision', 'assign' ), array( 'students', 'mentors' ) );
ck( 'the students sync at its record phase: its staging is left to that run, the mentors\' cleared', w1b_cleared( true, false, 'record' ), array( 'mentors' ) );
ck( 'the mentors sync at its record phase: its staging is left to that run, the students\' cleared', w1b_cleared( true, false, null, 'record' ), array( 'students' ) );
ck( 'both at their record phase: nothing is cleared', w1b_cleared( true, false, 'record', 'record' ), array() );
ck( 'already off, turned on, or left on: a save clears nothing', array( w1b_cleared( false, false ), w1b_cleared( false, true ), w1b_cleared( true, true ), w1b_cleared( false, false, null, null, 'patch' ) ), array( array(), array(), array(), array() ) );
WPCPM_Settings::patch( array( 'people_shadow' => false ) );

/* ---- the persona's last change, under its field (1.123.110) ---------------------------------------- */

echo "\n=== The AI Mentor persona's last change ===\n";

$persona_line = static function () {
	$method = new ReflectionMethod( 'WPCPM_Handbook', 'persona_last_change' );
	if ( PHP_VERSION_ID < 80100 ) { $method->setAccessible( true ); }
	return $method->invoke( null );
};
WPCPM_Institution_Audit::$persona_saves = array();
ck( 'with no save recorded, the persona field says nothing more', $persona_line(), '' );
$GLOBALS['users'][77] = new WP_User( 77 );
$GLOBALS['users'][77]->display_name = 'Persona Saver';
$GLOBALS['opts']['date_format'] = 'Y-m-d';
WPCPM_Institution_Audit::$persona_saves = array( array( 'time' => gmmktime( 9, 0, 0, 12, 3, 2026 ), 'actor' => 77 ), array( 'time' => 1, 'actor' => 1 ) );
ck( 'with saves recorded, the newest one is named: its day and the account that saved it', $persona_line(), ' Last changed on 2026-12-03 by Persona Saver.' );
WPCPM_Institution_Audit::$persona_saves = array( array( 'time' => gmmktime( 9, 0, 0, 12, 3, 2026 ), 'actor' => 999 ) );
ck( 'an account no longer on the site is said so, never left blank', $persona_line(), ' Last changed on 2026-12-03 by an account no longer on the site.' );
WPCPM_Institution_Audit::$persona_saves = array();
unset( $GLOBALS['users'][77] );

/* ---- the Mentor Status Checker's screen once the site keeps the record ----------------------------- */

echo "\n=== The Mentor Status Checker's screen once the site keeps the record ===\n";

/**
 * What a browser posts for the first form of a drawn section when nothing in it is touched: every field with its
 * value, a box or a radio only when it is ticked, a list by its selected options.
 *
 * @param string $html The section.
 * @return array The fields, by name.
 */
function posted_untouched( $html ) {
	$doc = new DOMDocument();
	libxml_use_internal_errors( true );
	$doc->loadHTML( '<?xml encoding="utf-8"?>' . $html );
	libxml_clear_errors();
	$form = $doc->getElementsByTagName( 'form' )->item( 0 );
	$sent = array();

	foreach ( ( new DOMXPath( $doc ) )->query( './/input[@name]|.//select[@name]|.//textarea[@name]', $form ) as $field ) {
		$type = $field->getAttribute( 'type' );

		if ( 'submit' === $type || ( in_array( $type, array( 'checkbox', 'radio' ), true ) && ! $field->hasAttribute( 'checked' ) ) ) {
			continue;
		}

		if ( 'select' === $field->nodeName ) {
			foreach ( $field->getElementsByTagName( 'option' ) as $option ) {
				if ( $option->hasAttribute( 'selected' ) ) {
					$sent[] = rawurlencode( $field->getAttribute( 'name' ) ) . '=' . rawurlencode( $option->getAttribute( 'value' ) );
				}
			}
			continue;
		}

		$sent[] = rawurlencode( $field->getAttribute( 'name' ) ) . '=' . rawurlencode( 'textarea' === $field->nodeName ? $field->textContent : $field->getAttribute( 'value' ) );
	}

	parse_str( implode( '&', $sent ), $post );

	return $post;
}

$GLOBALS['signed_in'] = 71;
$checker_kept         = array();

foreach ( array( 'ticked' => true, 'unticked' => false ) as $checker_case => $checker_skip ) {
	store_settings( array_merge( $defaults, array( 'people_on_site' => true, 'checker_skip_airtable' => $checker_skip, 'checker_source_status' => 'Vetted - probe', 'checker_target_status' => 'Active probe' ) ) );
	$checker_before = WPCPM_Settings::get();
	$checker_form   = draw_tool_settings( 'mentor-status-checker' );
	$checker_post   = posted_untouched( $checker_form );
	press_tab( null, $checker_post );
	$checker_untouched = settings_changed_since( $checker_before );
	press_tab( null, array_merge( posted_untouched( draw_tool_settings( 'mentor-status-checker' ) ), array( 'checker_course_title' => 'Another course' ) ) );
	$checker_kept[ $checker_case ] = array(
		'hidden'    => substr_count( $checker_form, '<input type="hidden" name="checker_skip_airtable" value="1" />' ),
		'drawn'     => array( substr_count( $checker_form, 'type="checkbox" name="checker_skip_airtable"' ), substr_count( $checker_form, 'name="checker_source_status"' ), substr_count( $checker_form, 'name="checker_target_status"' ), substr_count( $checker_form, 'Airtable' ) ),
		'untouched' => $checker_untouched,
		'title'     => settings_changed_since( $checker_before ),
		'stored'    => array( WPCPM_Settings::get()['checker_skip_airtable'], WPCPM_Settings::get()['checker_source_status'], WPCPM_Settings::get()['checker_target_status'] ),
	);
}

$checker_none = array( 0, 0, 0, 0 );
ck( 'in site mode the checker\'s Settings section draws none of its three rows about Airtable\'s mentors and no word of Airtable, and a Save, untouched or with another course typed, changes none of the three: a ticked box goes with the form unseen',
	$checker_kept,
	array(
		'ticked'   => array( 'hidden' => 1, 'drawn' => $checker_none, 'untouched' => array(), 'title' => array( 'checker_course_title' ), 'stored' => array( true, 'Vetted - probe', 'Active probe' ) ),
		'unticked' => array( 'hidden' => 0, 'drawn' => $checker_none, 'untouched' => array(), 'title' => array( 'checker_course_title' ), 'stored' => array( false, 'Vetted - probe', 'Active probe' ) ),
	) );

store_settings( array_merge( $defaults, array( 'people_on_site' => true ) ) );
$GLOBALS['signed_in']                  = 72;
WPCPM_Mentor_Checker_Runner::$last_run = array(
	'started'        => 1757000000,
	'airtable_error' => 'Airtable is out of reach.',
	'rows'           => array(),
);
$checker_site                          = draw_tool_screen( 'mentor-status-checker' );
WPCPM_Mentor_Checker_Runner::$last_run = array();
ck( 'in site mode the whole screen names no Airtable, connected or not: its lede, what promoting does and the empty list are about the applications, letter for letter',
	array(
		substr_count( $checker_site, 'Airtable' ),
		substr_count( $checker_site, 'Everyone whose mentor application is selected is looked up on WordPress.org. When their contribution history shows that they completed <em>' . esc_html( $defaults['checker_course_title'] ) . '</em>, they can be made a mentor on this site.' ),
		substr_count( $checker_site, 'Where Make mentors from applications is on, promoting makes a mentor on this site of each applicant whose course shows. It also sends them the invitation with the welcome, unless the account is an Administrator&#039;s or is not yet confirmed as the person&#039;s. &quot;Report only&quot; makes nobody a mentor: it notes on each application when it was checked and what was found.' ),
		substr_count( $checker_site, 'Both are off by default. With the second one on, the daily check can make mentors on this site while nobody is watching, so turn it on deliberately.' ),
		substr_count( $checker_site, 'No results yet. Run a check to see where each selected application stands.' ),
	),
	array( 0, 1, 1, 1, 1 ) );
store_settings( $defaults );
unset( $GLOBALS['signed_in'] );

/* ---- the Settings screen's words once the site keeps both records -------------------------------- */

echo "\n=== The Settings screen once the site keeps both records ===\n";

$GLOBALS['signed_in'] = 71;
$old_base_tabs        = array( 'connection', 'people', 'institutions', 'advanced' );
$old_base_said        = array();
$old_base_drawn       = array();

foreach ( array( 'before' => false, 'after' => true ) as $old_base_when => $old_base_on ) {
	foreach ( $old_base_tabs as $old_base_tab ) {
		store_settings( array_merge( $defaults, array( 'people_on_site' => $old_base_on, 'institutions_on_site' => $old_base_on ) ) );
		$old_base_drawn[ $old_base_when ][ $old_base_tab ] = draw_settings( $old_base_tab );
		$old_base_said[ $old_base_when ][ $old_base_tab ]  = substr_count( $old_base_drawn[ $old_base_when ][ $old_base_tab ], 'Airtable' ) > 0;
	}
}

ck( 'before the switch the four tabs say Airtable; once the site keeps both records only the Connection tab does',
	$old_base_said,
	array(
		'before' => array( 'connection' => true, 'people' => true, 'institutions' => true, 'advanced' => true ),
		'after'  => array( 'connection' => true, 'people' => false, 'institutions' => false, 'advanced' => false ),
	) );
ck( 'the connection section is named for the old connection and opens with one sentence: the site works from its own records, and nothing here needs changing; before the switch it is the Airtable section it was',
	array(
		substr_count( $old_base_drawn['after']['connection'], 'The old connection to Airtable</h' ),
		substr_count( $old_base_drawn['after']['connection'], 'The site works from its own records, and this connection to Airtable stays only until the old base is deleted, so nothing here needs changing.' ),
		substr_count( $old_base_drawn['before']['connection'], 'The old connection to Airtable' ),
		substr_count( $old_base_drawn['before']['connection'], 'How the plugin reaches the program&#039;s Airtable base: the token it reads and writes with, the token that creates columns, and the base.' ),
	),
	array( 1, 1, 0, 1 ) );
ck( 'the three controls that do nothing once the site keeps the record are drawn before the switch and not after it',
	array(
		array( substr_count( $old_base_drawn['before']['people'], 'type="checkbox" name="auto_sync"' ), substr_count( $old_base_drawn['before']['people'], 'name="mentor_status"' ), substr_count( $old_base_drawn['before']['advanced'], 'type="checkbox" name="people_shadow"' ) ),
		array( substr_count( $old_base_drawn['after']['people'], 'type="checkbox" name="auto_sync"' ), substr_count( $old_base_drawn['after']['people'], 'name="mentor_status"' ), substr_count( $old_base_drawn['after']['advanced'], 'type="checkbox" name="people_shadow"' ) ),
	),
	array( array( 1, 1, 1 ), array( 0, 0, 0 ) ) );
ck( 'the box that keeps the students\' and mentors\' record on the site is drawn ticked, and says to keep it ticked, what an untick does, and that this screen cannot tick it again',
	array(
		1 === preg_match( '#name="people_on_site" value="1" checked#', $old_base_drawn['after']['advanced'] ),
		substr_count( $old_base_drawn['after']['advanced'], $kept_line ),
		substr_count( $old_base_drawn['after']['advanced'], 'If you untick it and save, the students and mentors syncs read the old base again. Changes made on the site can disappear from its pages, and new changes have to be made in the old base.' ),
		substr_count( $old_base_drawn['after']['advanced'], 'It cannot be ticked again on this screen, so do not untick it to try it out.' ),
		substr_count( $old_base_drawn['before']['advanced'], 'Keep this ticked' ),
	),
	array( true, 1, 1, 1, 0 ) );
ck( 'the institutions\' record has no box then: the form carries it',
	array( substr_count( $old_base_drawn['after']['advanced'], 'type="checkbox" name="institutions_on_site"' ), substr_count( $old_base_drawn['after']['advanced'], '<input type="hidden" name="institutions_on_site" value="1" />' ) ),
	array( 0, 1 ) );

// A Save of each tab, nothing touched: no setting changes, the ones the tab does not draw included, on or off.
$old_base_kept = array();

foreach ( array( 'on' => true, 'off' => false ) as $old_base_case => $old_base_switch ) {
	foreach ( $old_base_tabs as $old_base_tab ) {
		store_settings( array_merge( $defaults, array( 'people_on_site' => true, 'institutions_on_site' => true, 'auto_sync' => $old_base_switch, 'people_shadow' => $old_base_switch, 'mentor_status' => 'Active probe' ) ) );
		$old_base_before = WPCPM_Settings::get();
		press_tab( $old_base_tab, posted_untouched( draw_settings( $old_base_tab ) ) );
		$old_base_kept[ $old_base_case ][ $old_base_tab ] = array_merge( settings_changed_since( $old_base_before ), array_keys( array_diff_key( $old_base_before, WPCPM_Settings::get() ) ) );
	}

	$old_base_kept[ $old_base_case ]['stored'] = array( WPCPM_Settings::get()['auto_sync'], WPCPM_Settings::get()['people_shadow'], WPCPM_Settings::get()['mentor_status'] );
}

$old_base_none = array( 'connection' => array(), 'people' => array(), 'institutions' => array(), 'advanced' => array() );
ck( 'once the site keeps both records, a Save of any of the four tabs with nothing touched changes no setting: the automatic sync and the filling, not drawn, stay on or off as stored, and the mentor status stays',
	$old_base_kept,
	array( 'on' => $old_base_none + array( 'stored' => array( true, true, 'Active probe' ) ), 'off' => $old_base_none + array( 'stored' => array( false, false, 'Active probe' ) ) ) );

// The same with a drawn field changed: that one alone moves.
store_settings( array_merge( $defaults, array( 'people_on_site' => true, 'institutions_on_site' => true, 'auto_sync' => true, 'people_shadow' => true, 'mentor_status' => 'Active probe' ) ) );
$old_base_before = WPCPM_Settings::get();
$old_base_post   = posted_untouched( draw_settings( 'people' ) );
$old_base_sent   = array_key_exists( 'mentor_home', $old_base_post );
unset( $old_base_post['mentor_home'] );
press_tab( 'people', $old_base_post );
press_tab( 'advanced', array_merge( posted_untouched( draw_settings( 'advanced' ) ), array( 'agreement_max_mb' => '23' ) ) );
ck( 'and with one box unticked on the Students and mentors tab and one number typed on the Advanced tab, those two alone change',
	array( $old_base_sent, settings_changed_since( $old_base_before ) ),
	array( true, array( 'agreement_max_mb', 'mentor_home' ) ) );

// The notice of a list put back to its default gives the reason that holds.
$old_base_notice = array();

foreach ( array( 'before' => false, 'after' => true ) as $old_base_when => $old_base_on ) {
	store_settings( array_merge( $defaults, array( 'people_on_site' => $old_base_on, 'institutions_on_site' => $old_base_on ) ) );
	WPCPM_Flash::set( 'settings-defaults', array( 'student_statuses', 'institution_new_stage' ) );
	ob_start();
	WPCPM_Settings::render_notices();
	$old_base_notice[ $old_base_when ] = (string) ob_get_clean();
}

ck( 'the notice of a blank list put back says what a blank one would do, with Airtable before the switch and without it after',
	array(
		substr_count( $old_base_notice['before'], 'With nothing to filter by, a sync would read every row of the Airtable table and treat each one as current.' ),
		substr_count( $old_base_notice['before'], 'is created in Airtable at the starting stage, so there has to be one.' ),
		substr_count( $old_base_notice['after'], 'With no status in the list, no student would count as current.' ),
		substr_count( $old_base_notice['after'], 'is created at the starting stage, so there has to be one.' ),
		substr_count( $old_base_notice['after'], 'Airtable' ),
	),
	array( 1, 1, 1, 1, 0 ) );

/* ---- the old connection goes out of sight once the site keeps both records ----------------------- */

echo "\n=== The Connection tab leaves the bar once the site keeps both records ===\n";

// Three states: neither record on the site, the students' and mentors' alone, and both. In each: the bar every tab
// draws, the tab an address that names none opens, the line on the tools' settings, and the way from the record's box
// to the old connection. Only the last state changes anything, and the line stops naming the Student Duplicate Finder
// as soon as the site keeps the students' and mentors' record.
$sight_states = array(
	'neither'     => array( 'people_on_site' => false, 'institutions_on_site' => false ),
	'people only' => array( 'people_on_site' => true, 'institutions_on_site' => false ),
	'both'        => array( 'people_on_site' => true, 'institutions_on_site' => true ),
);
$sight_bars   = array();
$sight_opens  = array();
$sight_ledes  = array();
$sight_links  = array();
$sight_back   = array();
$sight_first  = array();

foreach ( $sight_states as $sight_state => $sight_settings ) {
	store_settings( array_merge( $defaults, $sight_settings ) );

	foreach ( array_keys( $want_tabs ) as $sight_tab ) {
		$sight_html                               = draw_settings( $sight_tab );
		$sight_bars[ $sight_state ][ $sight_tab ] = tab_bar_of( $sight_html );
		$sight_lede                               = preg_match_all( '#<p class="wpcpm-lede">(.*?)</p>#s', $sight_html, $sight_found ) ? $sight_found[1] : array();

		if ( array() !== $sight_lede ) {
			$sight_ledes[ $sight_state ][ $sight_tab ] = array_map(
				static function ( $lede ) {
					return html_entity_decode( strip_tags( $lede ), ENT_QUOTES );
				},
				$sight_lede
			);

			preg_match_all( '#<a href="([^"]*)">([^<]*)</a>#', $sight_lede[0], $sight_found, PREG_SET_ORDER );
			$sight_links[ $sight_state ][ $sight_tab ] = array_column( $sight_found, 1 );

			// The line opens the tab: inside its form, above its first heading.
			$sight_first[ $sight_state ][ $sight_tab ] = 1 === preg_match( '#</nav>\s*<form\b[^>]*>(?:(?!<h2).)*<p class="wpcpm-lede">#s', $sight_html );
		}
	}

	foreach ( array( 'none' => null, 'unknown' => 'no-such-tab' ) as $sight_case => $sight_asked ) {
		$sight_html  = draw_settings( $sight_asked );
		$sight_shown = array();

		foreach ( (array) tab_bar_of( $sight_html ) as $sight_link ) {
			if ( $sight_link[2] ) {
				$sight_shown[] = $sight_link[1];
			}
		}

		$sight_opens[ $sight_state ][ $sight_case ] = array( $sight_shown, array_column( forms_of( $sight_html ), 'tab' ) );
	}

	$sight_fold                 = preg_match( '#<summary>Details<span class="screen-reader-text"> about Students&\#039; and mentors&\#039; record</span></summary>(.*?)</details>#s', draw_settings( 'advanced' ), $sight_found ) ? $sight_found[1] : '';
	$sight_back[ $sight_state ] = array(
		substr_count( $sight_fold, '<p>Going back needs the old connection&#039;s token and base ID. They are on <a href="' . $settings_home . '&tab=connection">the old connection screen</a>.</p>' ),
		substr_count( $sight_fold, 'Going back needs' ),
		substr_count( $sight_fold, '<p>' ),
	);
}

/**
 * The bar a tab is drawn under: the tabs given, in order, the one shown marked.
 *
 * @param array  $tabs  Slug => label.
 * @param string $shown The tab shown.
 * @return array[]
 */
function sight_bar( array $tabs, $shown ) {
	$bar = array();

	foreach ( $tabs as $slug => $label ) {
		$bar[] = array( 'https://example.test/wp-admin/admin.php?page=wpcpm-settings&tab=' . $slug, $label, $slug === $shown, $slug === $shown );
	}

	return $bar;
}

$sight_want_bars = array();

foreach ( array_keys( $sight_states ) as $sight_state ) {
	foreach ( array_keys( $want_tabs ) as $sight_tab ) {
		$sight_want_bars[ $sight_state ][ $sight_tab ] = sight_bar( 'both' === $sight_state && 'connection' !== $sight_tab ? array_diff_key( $want_tabs, array( 'connection' => 1 ) ) : $want_tabs, $sight_tab );
	}
}

ck( 'the bar lists Connection until the site keeps both records; then no tab lists it but Connection itself, opened by its address, which lists and marks it',
	$sight_bars,
	$sight_want_bars );
ck( 'an address that names no tab, or one the screen does not have, opens Connection until the site keeps both records, and Students and mentors then',
	$sight_opens,
	array(
		'neither'     => array_fill_keys( array( 'none', 'unknown' ), array( array( 'Connection' ), array( 'connection', null ) ) ),
		'people only' => array_fill_keys( array( 'none', 'unknown' ), array( array( 'Connection' ), array( 'connection', null ) ) ),
		'both'        => array_fill_keys( array( 'none', 'unknown' ), array( array( 'Students and mentors' ), array( 'people' ) ) ),
	) );

$sight_four  = 'The Mentor Status Checker, the Student Duplicate Finder, Need help? and Emails keep their settings on their own screens, under WPCredits Program > Tools.';
$sight_three = 'The Mentor Status Checker, Need help? and Emails keep their settings on their own screens, under WPCredits Program > Tools.';

ck( 'the line on the tools\' settings opens the first tab of the bar, once, and names the Student Duplicate Finder only while the site does not keep the students\' and mentors\' record',
	array( $sight_ledes, $sight_first ),
	array(
		array(
			'neither'     => array( 'connection' => array( $sight_four ) ),
			'people only' => array( 'connection' => array( $sight_three ) ),
			'both'        => array( 'connection' => array( $sight_three ), 'people' => array( $sight_three ) ),
		),
		array(
			'neither'     => array( 'connection' => true ),
			'people only' => array( 'connection' => true ),
			'both'        => array( 'connection' => true, 'people' => true ),
		),
	) );

$sight_three_links = array( $keeping['mentor-status-checker'] . '#settings', $keeping['handbook'] . '#settings', $keeping['emails'] . '#settings' );

ck( 'and each tool it names is a link to the Settings section of its screen, the Student Duplicate Finder\'s among them only while it is named',
	$sight_links,
	array(
		'neither'     => array( 'connection' => array( $keeping['mentor-status-checker'] . '#settings', $keeping['duplicate-finder'] . '#settings', $keeping['handbook'] . '#settings', $keeping['emails'] . '#settings' ) ),
		'people only' => array( 'connection' => $sight_three_links ),
		'both'        => array( 'connection' => $sight_three_links, 'people' => $sight_three_links ),
	) );
ck( 'once the site keeps both records, the Details of the students\' and mentors\' record end with where the old connection\'s token and base ID are, a link to the Connection tab; before, they say nothing of it',
	$sight_back,
	array( 'neither' => array( 0, 0, 2 ), 'people only' => array( 0, 0, 3 ), 'both' => array( 1, 1, 4 ) ) );

// The Student Duplicate Finder taken out of the registry, as a site's filter may: the line names it only while it is
// asked for, so its absence stops the line before the switch and not after it.
WPCPM_Tools::$removed = array( 'duplicate-finder' );
$sight_gone           = array();

foreach ( array( 'neither', 'both' ) as $sight_state ) {
	store_settings( array_merge( $defaults, $sight_states[ $sight_state ] ) );
	$sight_gone[ $sight_state ] = substr_count( draw_settings( null ), 'wpcpm-lede' );
}

WPCPM_Tools::$removed = array();

ck( 'with the Student Duplicate Finder out of the registry the line is not drawn while it would name it, and is drawn once it no longer does',
	$sight_gone,
	array( 'neither' => 0, 'both' => 1 ) );

// The guide describes the site that keeps its own records, and says nothing of the Connection tab. So once the site
// keeps both records the tab's two sections say their sentence and link no part of the guide, while every other
// section of the screen keeps its link; before, both link the part they always linked.
$GLOBALS['pages'] = array( 'administrator-guide' => guide_page( 'publish' ) );
$sight_guide      = array();

foreach ( $sight_states as $sight_state => $sight_settings ) {
	store_settings( array_merge( $defaults, $sight_settings ) );

	$sight_guide[ $sight_state ] = array(
		array_column( sections_of( draw_settings( 'connection' ) ), 'href' ),
		substr_count( draw_settings( 'connection' ), 'wpcpm-settings__intro' ),
		array_values( array_unique( array_column( sections_of( draw_settings( 'people' ) ), 'href' ) ) ),
		array_values( array_unique( array_column( sections_of( draw_settings( 'advanced' ) ), 'href' ) ) ),
	);
}

$GLOBALS['pages']  = array();
$sight_guide_links = array( array( 'https://example.test/administrator-guide/#the-connection-tab', 'https://example.test/administrator-guide/#the-connection-tab' ), 2, array( 'https://example.test/administrator-guide/#the-students-and-mentors-tab' ), array( 'https://example.test/administrator-guide/#the-advanced-tab' ) );

ck( 'the Connection tab\'s two sections link their part of the Administrator guide until the site keeps both records, and say their sentence with no link then; the other tabs\' sections link theirs in every state',
	$sight_guide,
	array(
		'neither'     => $sight_guide_links,
		'people only' => $sight_guide_links,
		'both'        => array( array( '', '' ), 2 ) + $sight_guide_links,
	) );

/* ---- a Save of the Student Duplicate Finder's setting while the finder has no page ----------- */

echo "\n=== A Save of a tool that is not listed goes back to the Tools screen ===\n";

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-admin.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-duplicate-finder-screen.php';

/**
 * The notices the Tools screen draws, as its next opening by the person signed in now would.
 *
 * @return string[] Each notice's whole markup.
 */
function tools_screen_notices() {
	ob_start();
	( new WPCPM_Admin() )->render_tools();
	preg_match_all( '#<div class="notice .*?</div>#s', (string) ob_get_clean(), $found );

	return $found[0];
}

/**
 * Save one tool's setting, then open the Tools screen twice: where the Save went back to, and what each opening said.
 *
 * @param bool   $on    Whether the site keeps the students' and mentors' record.
 * @param string $scope The scope saved.
 * @return array
 */
function save_then_tools( $on, $scope ) {
	static $person = 9500;

	store_settings( array_merge( WPCPM_Settings::defaults(), array( 'people_on_site' => $on ) ) );

	$reader               = isset( $GLOBALS['signed_in'] ) ? $GLOBALS['signed_in'] : null;
	$GLOBALS['signed_in'] = ++$person;
	$ended                = press_tab( $scope, 'tool:duplicate-finder' === $scope ? array( 'duplicate_delete_enabled' => '1' ) : array() );
	$to                   = $GLOBALS['redirected_to'];
	$said                 = array();

	// The second opening holds what the first left, as the next request of the same person does.
	next_request(
		static function () use ( &$said ) {
			$said[] = tools_screen_notices();
			$said[] = next_request( 'tools_screen_notices' );
		}
	);

	$GLOBALS['signed_in'] = $reader;

	return array( $ended, $to, $said, WPCPM_Settings::get()['duplicate_delete_enabled'] );
}

// The two tools whose cards read what this suite does not hold are taken out of the registry for these checks.
WPCPM_Tools::$removed = array( 'handbook', 'emails' );

$finder_saved = '<div class="notice notice-success is-dismissible"><p>Settings saved for the Student Duplicate Finder tool.</p></div>';

ck( 'the finder\'s Save, the setting on: back to the Tools screen, which says it was saved once and not a second time',
	save_then_tools( true, 'tool:duplicate-finder' ),
	array( 'redirect', 'https://example.test/wp-admin/admin.php?page=wpcpm-tools', array( array( $finder_saved ), array() ), true ) );
ck( 'the finder\'s Save, the setting off: back to the finder\'s own screen, and the Tools screen says nothing of it',
	save_then_tools( false, 'tool:duplicate-finder' ),
	array( 'redirect', $keeping['duplicate-finder'], array( array(), array() ), true ) );
ck( 'another tool\'s Save goes back to its own screen with the setting on too, and the Tools screen leaves its notice for it',
	save_then_tools( true, 'tool:mentor-status-checker' ),
	array( 'redirect', $keeping['mentor-status-checker'], array( array(), array() ), false ) );

WPCPM_Tools::$removed = array();

store_settings( $defaults );
/* ---- the Institutions check (words only): Settings names the institutions' run by its state's name --- */

echo "\n=== The Institutions check, in Settings' words ===\n";

// Five sentences on three tabs name the run that reads the institutions, and one notice does. Each says sync while
// Airtable keeps the institutions' record and the Institutions check once the site does, whoever keeps the students'.
$check_states = array(
	'neither'           => array( 'people_on_site' => false, 'institutions_on_site' => false ),
	'people only'       => array( 'people_on_site' => true, 'institutions_on_site' => false ),
	'institutions only' => array( 'people_on_site' => false, 'institutions_on_site' => true ),
	'both'              => array( 'people_on_site' => true, 'institutions_on_site' => true ),
);
$check_words  = array(
	'people'       => array(
		array( 'A new partner appears after the next institutions sync, every three hours.', 'A new partner appears after the next Institutions check, every three hours.' ),
	),
	'institutions' => array(
		array( 'enrollment lists, and accounts the sync creates.', 'enrollment lists, and accounts the Institutions check creates.' ),
		array( 'Let the sync create the first account for a Confirmed institution', 'Let the Institutions check create the first account for a Confirmed institution' ),
		array( 'An institution with no stage at all has not left: the sync leaves it and its people alone.', 'An institution with no stage at all has not left: the Institutions check leaves it and its people alone.' ),
	),
	'advanced'     => array(
		array( 'An institution with no stage at all is left alone: the sync does not close its agreement or take its people off it.', 'An institution with no stage at all is left alone: the Institutions check does not close its agreement or take its people off it.' ),
	),
);
$check_said   = array();
$check_left   = array();
$check_notice = array();

foreach ( $check_states as $check_state => $check_set ) {
	store_settings( array_merge( $defaults, $check_set ) );

	foreach ( $check_words as $check_tab => $check_pairs ) {
		$check_text = html_entity_decode( strip_tags( (string) preg_replace( '#<(script|style)\b.*?</\1>#s', '', draw_settings( $check_tab ) ) ), ENT_QUOTES );

		foreach ( $check_pairs as $check_pair ) {
			$check_said[ $check_state ][] = array( substr_count( $check_text, $check_pair[0] ), substr_count( $check_text, $check_pair[1] ) );
		}

		// Every sentence of the tab that still says sync, whole, so a new one is named here and not only counted.
		preg_match_all( '/[^.:>]*\bsyncs?\b[^.]*\./i', $check_text, $check_found );
		$check_left[ $check_state ][ $check_tab ] = array_map( 'trim', $check_found[0] );
	}

	// A reader who has been shown no notice in this run: a notice read once is remembered for its reader.
	$check_reader         = $GLOBALS['signed_in'];
	$GLOBALS['signed_in'] = 9400 + count( $check_notice );
	WPCPM_Flash::set( 'settings-defaults', array( 'institution_active_stages' ) );
	ob_start();
	WPCPM_Settings::render_notices();
	$check_drawn          = (string) ob_get_clean();
	$GLOBALS['signed_in'] = $check_reader;

	$check_notice[ $check_state ] = array(
		substr_count( $check_drawn, 'With no stage in the pipeline, the institutions sync would count every institution as having left it.' ),
		substr_count( $check_drawn, 'With no stage in the pipeline, the Institutions check would count every institution as having left it.' ),
	);
}

store_settings( $defaults );

$check_old = array_fill( 0, 5, array( 1, 0 ) );
$check_new = array_fill( 0, 5, array( 0, 1 ) );

ck( 'the five sentences that name the institutions\' run say sync while Airtable keeps the institutions\' record, and the Institutions check once the site does, whoever keeps the students\'',
	$check_said,
	array( 'neither' => $check_old, 'people only' => $check_old, 'institutions only' => $check_new, 'both' => $check_new ) );
ck( 'and so does the notice of the pipeline\'s stages put back to their default',
	$check_notice,
	array( 'neither' => array( 1, 0 ), 'people only' => array( 1, 0 ), 'institutions only' => array( 0, 1 ), 'both' => array( 0, 1 ) ) );
ck( 'with both records on the site the three tabs say sync in one sentence only, the way back, which is about the students\' and mentors\' syncs reading the old base again',
	$check_left['both'],
	array(
		'people'       => array(),
		'institutions' => array(),
		'advanced'     => array( 'If you untick it and save, the students and mentors syncs read the old base again.' ),
	) );
ck( 'and with neither there each of the three tabs says it, as it did',
	array_map( static function ( $found ) { return count( $found ) > 0; }, $check_left['neither'] ),
	array( 'people' => true, 'institutions' => true, 'advanced' => true ) );

unset( $GLOBALS['signed_in'] );

// The outside review of the first fixes (ruling 7): a token is typed text. Anything else posted under its name, a
// list for one, is no value: the stored token stays, and the Save does not stop on an error.
foreach ( array( 'api_token' => 'the token', 'schema_token' => 'the schema token' ) as $token_key => $token_name ) {
	$not_text = array();
	foreach ( array( 'a list' => array( 'patOTHER0000000000000' ), 'a list holding the word' => array( 'remove' ), 'a list in a list' => array( array( 'x' ) ), 'true' => true ) as $what => $posted ) {
		store_settings( array_merge( $defaults, array( $token_key => 'patKEEPME0000000000', 'people_on_site' => true, 'institutions_on_site' => true ) ) );
		try {
			$not_text[ $what ] = WPCPM_Settings::patch( array( $token_key => $posted ) )[ $token_key ];
		} catch ( Throwable $stopped ) {
			$not_text[ $what ] = get_class( $stopped );
		}
	}
	ck( "Ruling 7: a list or a yes posted as $token_name is no value: the stored one stays and nothing stops the Save",
		$not_text,
		array_fill_keys( array( 'a list', 'a list holding the word', 'a list in a list', 'true' ), 'patKEEPME0000000000' ) );

	store_settings( array_merge( $defaults, array( $token_key => 'patKEEPME0000000000' ) ) );
	ck( "Ruling 7: text and a number posted as $token_name are still values",
		array( WPCPM_Settings::patch( array( $token_key => ' patNEW00000000000000 ' ) )[ $token_key ], WPCPM_Settings::patch( array( $token_key => 1234567890 ) )[ $token_key ] ),
		array( 'patNEW00000000000000', '1234567890' ) );
}

echo "\n=== Backup model settings ===\n";
$backup_before = WPCPM_Settings::get();
store_settings( $defaults );
ck( 'backup setting defaults to Gemini Flash Lite', WPCPM_Settings::defaults()['handbook_backup_model'] ?? null, 'gemini-flash-lite-latest' );
ck( 'backup setting belongs only to Need help scope and its tool',
	array( array_keys( array_filter( WPCPM_Settings::scopes(), static function ( $keys ) { return in_array( 'handbook_backup_model', $keys, true ); } ) ), in_array( 'handbook_backup_model', WPCPM_Tools::get( 'handbook' )->settings_keys(), true ) ),
	array( array( 'tool:handbook' ), true ) );
$backup_saved = WPCPM_Settings::patch( array( 'handbook_model' => " <b>main</b>\n model ", 'handbook_backup_model' => " <b>lite</b>\n model " ) );
ck( 'backup setting sanitizes exactly like Model', array( $backup_saved['handbook_model'], $backup_saved['handbook_backup_model'] ?? null ), array( 'main model', 'lite model' ) );
$backup_saved = WPCPM_Settings::save( array( 'handbook_backup_model' => 'scope-backup' ), 'tool:handbook' );
ck( 'backup setting saves through Need help scope', $backup_saved['handbook_backup_model'] ?? null, 'scope-backup' );
WPCPM_Settings::save( array( 'handbook_backup_model' => 'wrong-scope' ), 'people' );
ck( 'another scope cannot change backup setting', WPCPM_Settings::get_value( 'handbook_backup_model' ), 'scope-backup' );
$backup_saved = WPCPM_Settings::patch( array( 'handbook_backup_model' => '' ) );
ck( 'backup setting accepts empty to disable it', $backup_saved['handbook_backup_model'] ?? null, '' );
foreach ( array( 'patch', 'save' ) as $write ) {
	set_transient( WPCPM_AI_Call::MODEL_CHECK, array( 'kept' => true ) );
	WPCPM_Settings::$write( array( 'handbook_backup_model' => 'changed-' . $write ) );
	ck( "backup setting change through $write forgets model check", get_transient( WPCPM_AI_Call::MODEL_CHECK ), false );
}
set_transient( WPCPM_AI_Call::MODEL_CHECK, array( 'kept' => true ) );
WPCPM_Settings::patch( array( 'handbook_backup_model' => 'changed-save' ) );
WPCPM_Settings::patch( array( 'handbook_backup_model' => 'dry-backup' ), true );
ck( 'unchanged and dry backup patches keep model check', array( WPCPM_Settings::get_value( 'handbook_backup_model' ), get_transient( WPCPM_AI_Call::MODEL_CHECK ) ), array( 'changed-save', array( 'kept' => true ) ) );
store_settings( $defaults );
$backup_html = draw_tool_settings( 'handbook' );
$backup_rows = rows_of( $backup_html );
$backup_labels = array_column( $backup_rows, 'label' );
$backup_index = array_search( 'Backup model', $backup_labels, true );
ck( 'Backup model label is drawn immediately after Model', false === $backup_index ? null : array_slice( $backup_labels, $backup_index - 1, 2 ), array( 'Model', 'Backup model' ) );
ck( 'Backup model uses the same text field kind as Model',
	array( false !== strpos( $backup_html, '<input type="text" id="wpcpm-handbook_backup_model" name="handbook_backup_model" value="gemini-flash-lite-latest" class="regular-text" autocomplete="off" />' ), false !== strpos( $forms_source, "WPCPM_Settings_Rows::select_row(\n\t\t\t'handbook_backup_model'" ) ), array( true, true ) );
$backup_help = 'If the model above is busy or does not answer in time, the AI Mentor and Need help? ask this one instead.';
ck( 'Backup model help is the specified text within 160 characters', array( help_of( $backup_html, 'Backup model' ), strlen( $backup_help ) <= 160 ), array( array( array( $backup_help ), array() ), true ) );
store_settings( array_merge( $defaults, array( 'handbook_backup_model' => '"><b>backup</b>' ) ) );
$backup_html = draw_tool_settings( 'handbook' );
ck( 'Backup model value is escaped', array( false !== strpos( $backup_html, 'value="&quot;&gt;&lt;b&gt;backup&lt;/b&gt;"' ), false !== strpos( $backup_html, 'value=""><b>backup</b>' ) ), array( true, false ) );
// models() currently lists only the main default. Exercise the list branch with a fixture
// of the real Handbook class, changing only that list source and the class's name.
$choice_source = file_get_contents( WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-handbook.php' );
$choice_source = str_replace( 'class WPCPM_Handbook extends', 'class WPCPM_Handbook_List_Fixture extends', $choice_source );
$choice_source = str_replace( 'WPCPM_Settings_Choices::models()', '$GLOBALS[\'backup_list_fixture\']', $choice_source );
eval( '?>' . $choice_source );
store_settings( $defaults );
foreach ( array(
	array( 'gemini-flash-latest' => 'Main', 'gemini-flash-lite-latest' => 'Lite', 'other' => 'Other' ),
	array( 'gemini-flash-lite-latest' => 'Lite', 'gemini-flash-latest' => 'Main' ),
) as $fixture_index => $listed ) {
	$GLOBALS['backup_list_fixture'] = $listed;
	$fixture = new WPCPM_Handbook_List_Fixture();
	$draw = new ReflectionMethod( $fixture, 'render_settings_rows' );
	$draw->setAccessible( true );
	ob_start();
	$draw->invoke( $fixture );
	$listed_html = ob_get_clean();
	$lists = array();
	foreach ( array( 'handbook_model', 'handbook_backup_model' ) as $name ) {
		preg_match( '#<select\b[^>]*name="' . $name . '"[^>]*>(.*?)</select>#s', $listed_html, $select );
		preg_match_all( '#<option\b[^>]*value="([^"]*)"[^>]*>(.*?)</option>#s', $select[1] ?? '', $options, PREG_SET_ORDER );
		foreach ( $options as $option ) {
			$lists[ $name ][ $option[1] ] = html_entity_decode( strip_tags( $option[2] ), ENT_QUOTES );
		}
	}
	ck( "N1 Backup model list marks only Lite as default (fixture $fixture_index)",
		array( $lists['handbook_backup_model']['gemini-flash-latest'] ?? null, $lists['handbook_backup_model']['gemini-flash-lite-latest'] ?? null, $lists['handbook_backup_model'][''] ?? null ), array( 'Main', 'Lite (default)', 'None' ) );
	ck( "N1 Model list retains its main default (fixture $fixture_index)",
		array( $lists['handbook_model']['gemini-flash-latest'] ?? null, $lists['handbook_model']['gemini-flash-lite-latest'] ?? null ), array( 'Main (default)', 'Lite' ) );
}
unset( $GLOBALS['backup_list_fixture'] );
store_settings( $backup_before );
delete_transient( WPCPM_AI_Call::MODEL_CHECK );

echo "\n" . ( $fail ? "$fail FAILURE(S)\n" : "ALL PASS\n" );

exit( $fail ? 1 : 0 );
