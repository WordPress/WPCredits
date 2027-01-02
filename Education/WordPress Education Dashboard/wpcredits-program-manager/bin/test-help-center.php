<?php
/**
 * The Help Center (design of 14 December 2026): what the panel holds for each account, when the block is printed,
 * its markup and style, its routes, and its store run in node.
 *
 *   php bin/test-help-center.php
 *
 * Loads the three Help Center classes and the real WPCPM_Guide_Text, with stand-ins for WordPress and for the
 * plugin's classes the Help Center asks: who may use the AI Mentor and ask Need help?, the guide index, the search,
 * the guides, the mentor card's helpers. Every stand-in records what it was asked, so a check can say what the
 * Help Center read as well as what it drew. The store's checks need node, and are skipped without it.
 *
 * @package WPCreditsProgramManager
 */

// phpcs:disable -- A test harness: stand-ins for WordPress and the plugin, defined in this file.

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/wp-content/plugins/wpcredits-program-manager/' );
define( 'WPCPM_VERSION', '9.9.9' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'ARRAY_A', 'ARRAY_A' );

$fails = 0;
$total = 0;

function ck( $label, $got, $want ) {
	global $fails, $total;
	++$total;

	if ( $got === $want ) {
		echo "ok   $label\n";

		return;
	}

	++$fails;
	echo "FAIL $label\n       exp: " . var_export( $want, true ) . "\n       got: " . var_export( $got, true ) . "\n";
}

function has( $haystack, $needle ) {
	return false !== strpos( (string) $haystack, (string) $needle );
}

/* ---- WordPress ---- */

class WP_User {
	public $ID;
	public $user_login;
	public $roles;

	public function __construct( $id = 0, $login = '', array $roles = array() ) {
		$this->ID         = (int) $id;
		$this->user_login = $login;
		$this->roles      = $roles;
	}

	public function exists() {
		return $this->ID > 0;
	}
}

class WP_Post {
	public $ID;
	public $post_status;
	public $post_password = '';

	public function __construct( $id, $status = 'publish', $password = '' ) {
		$this->ID            = $id;
		$this->post_status   = $status;
		$this->post_password = $password;
	}
}

class WP_Error {
	public $code;
	public $message;
	public $data;

	public function __construct( $code = '', $message = '', $data = null ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}

	public function get_error_code() {
		return $this->code;
	}

	public function get_error_message() {
		return $this->message;
	}

	public function get_error_data() {
		return $this->data;
	}
}

class WP_REST_Request {
	private $params;

	public function __construct( array $params = array() ) {
		$this->params = $params;
	}

	public function get_param( $key ) {
		return $this->params[ $key ] ?? null;
	}
}

class WP_Block_Type_Registry {
	public static function get_instance() {
		return new self();
	}

	public function is_registered( $name ) {
		return isset( $GLOBALS['blocks'][ $name ] );
	}
}

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

function __( $text, $domain = null ) {
	$GLOBALS['domains'][] = $domain;

	return $text;
}

function esc_html__( $text, $domain = null ) {
	return esc_html( __( $text, $domain ) );
}

function esc_attr__( $text, $domain = null ) {
	return esc_attr( __( $text, $domain ) );
}

function esc_html_e( $text, $domain = null ) {
	echo esc_html__( $text, $domain );
}

function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

function esc_attr( $text ) {
	return esc_html( $text );
}

function esc_url( $url ) {
	return 1 === preg_match( '#^https?://#', (string) $url ) ? str_replace( '&', '&#038;', esc_html( $url ) ) : '';
}

function esc_url_raw( $url ) {
	return 1 === preg_match( '#^https?://#', (string) $url ) ? (string) $url : '';
}

function sanitize_text_field( $text ) {
	return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $text ) ) );
}

function wp_strip_all_tags( $text ) {
	return trim( strip_tags( (string) $text ) );
}

function sanitize_key( $key ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}

function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['actions'][ $hook ][] = array( $callback, $priority );
}

function apply_filters( $hook, $value ) {
	return $value;
}

function is_user_logged_in() {
	return $GLOBALS['uid'] > 0;
}

function get_current_user_id() {
	return $GLOBALS['uid'];
}

function wp_get_current_user() {
	return $GLOBALS['users'][ $GLOBALS['uid'] ] ?? new WP_User( 0 );
}

function user_can( $user, $cap ) {
	$id = $user instanceof WP_User ? $user->ID : (int) $user;

	return WPCPM_Roles::CAP_MANAGE === $cap && in_array( $id, $GLOBALS['managers'], true );
}

function get_user_meta( $id, $key, $single = false ) {
	return $GLOBALS['umeta'][ (int) $id ][ $key ] ?? '';
}

function update_user_meta( $id, $key, $value ) {
	$GLOBALS['umeta'][ (int) $id ][ $key ] = $value;
	$GLOBALS['meta_writes'][]              = array( (int) $id, $key, $value );

	return true;
}

function is_admin() {
	return ! empty( $GLOBALS['flags']['admin'] );
}

function is_login() {
	return ! empty( $GLOBALS['flags']['login'] );
}

function is_feed() {
	return ! empty( $GLOBALS['flags']['feed'] );
}

function is_embed() {
	return ! empty( $GLOBALS['flags']['embed'] );
}

function wp_doing_ajax() {
	return ! empty( $GLOBALS['flags']['ajax'] );
}

function wp_is_serving_rest_request() {
	return ! empty( $GLOBALS['flags']['rest'] );
}

function is_customize_preview() {
	return ! empty( $GLOBALS['flags']['customize'] );
}

function wp_register_style( $handle, $src, $deps = array(), $ver = false ) {
	$GLOBALS['registered']['styles'][ $handle ] = array( $src, $deps, $ver );
}

function wp_enqueue_style( $handle ) {
	$GLOBALS['enqueued']['styles'][] = $handle;
}

function wp_register_script_module( $id, $src, $deps = array(), $ver = false ) {
	$GLOBALS['registered']['modules'][ $id ] = array( $src, $deps, $ver );
}

function wp_enqueue_script_module( $id ) {
	$GLOBALS['enqueued']['modules'][] = $id;
}

function register_block_type( $dir, $args = array() ) {
	$meta                              = json_decode( (string) file_get_contents( $dir . '/block.json' ), true );
	$GLOBALS['blocks'][ $meta['name'] ] = array( $meta, $args );
}

function do_blocks( $content ) {
	$GLOBALS['do_blocks'][] = $content;

	if ( preg_match( '#^<!-- wp:([a-z0-9/-]+) /-->$#', $content, $m ) && isset( $GLOBALS['blocks'][ $m[1] ] ) ) {
		return call_user_func( $GLOBALS['blocks'][ $m[1] ][1]['render_callback'], array(), '', null );
	}

	return $content;
}

function wp_interactivity_state( $namespace, $state ) {
	$GLOBALS['istate'][ $namespace ] = $state;
}

function rest_url( $path ) {
	return 'https://example.test/wp-json/' . ltrim( $path, '/' );
}

function wp_create_nonce( $action ) {
	return 'nonce-' . $action;
}

function register_rest_route( $namespace, $route, $args ) {
	$GLOBALS['routes'][ $namespace . $route ] = $args;
}

function rest_ensure_response( $data ) {
	return $data;
}

function get_page_by_path( $path ) {
	return $GLOBALS['pages'][ $path ] ?? null;
}

// An address on the site the suite is: `$GLOBALS['home']`, as WordPress makes every permalink from home_url().
function home_url( $path = '' ) {
	return rtrim( $GLOBALS['home'] ?? 'https://example.test', '/' ) . '/' . ltrim( (string) $path, '/' );
}

function wp_parse_url( $url, $component = -1 ) {
	return parse_url( $url, $component );
}

function get_permalink( $post ) {
	$id = $post instanceof WP_Post ? $post->ID : (int) $post;

	return $GLOBALS['permalinks'][ $id ] ?? home_url( '?p=' . $id );
}

// Any call to the outside world is recorded: the search must never make one.
function wp_remote_post( $url, $args = array() ) {
	$GLOBALS['http'][] = $url;

	return array();
}

function wp_remote_get( $url, $args = array() ) {
	$GLOBALS['http'][] = $url;

	return array();
}

function wp_remote_request( $url, $args = array() ) {
	$GLOBALS['http'][] = $url;

	return array();
}

function wp_safe_remote_post( $url, $args = array() ) {
	$GLOBALS['http'][] = $url;

	return array();
}

/* ---- The plugin's classes the Help Center asks ---- */

class WPCPM_Roles {
	const ROLE_STUDENT     = 'wpcpm_student';
	const ROLE_MENTOR      = 'wpcpm_mentor';
	const ROLE_INSTITUTION = 'wpcpm_institution';
	const ROLE_SPONSOR     = 'wpcpm_sponsor';
	const CAP_MANAGE       = 'wpcpm_manage_program';
}

/** Who a person is. Here an account's role says it; bin/test-resources.php holds the real answer and who differs. */
class WPCPM_Notices {
	public static function applies_to( $slug, $user = null ) {
		return in_array( 'wpcpm_' . $slug, (array) $user->roles, true );
	}
}

class WPCPM_Mentors_Dashboard {
	public static function is_active_mentor( $user = null ) {
		return WPCPM_Notices::applies_to( 'mentor', $user );
	}
}

class WPCPM_Institution_Members {
	public static function institution_of( $user = null ) {
		return 'recEXA00000000001';
	}
}

class WPCPM_Institution_Agreement {
	public static function is_settled( $record ) {
		return true;
	}
}

class WPCPM_Sponsor_Members {
	public static function is_member( $user = null ) {
		return in_array( WPCPM_Roles::ROLE_SPONSOR, (array) $user->roles, true );
	}
}

/**
 * The AI Mentor's gate: `$GLOBALS['chat']` lists the accounts it lets in; `$GLOBALS['tutor_on']` says Need help? started
 * it. The suite's provider check has lapsed: `may_chat()` asks the provider for its models then, as the real one does
 * (bin/test-tutor.php), and the ask is recorded in `$GLOBALS['looked_up']`; `may_offer()` reads only the kept check,
 * and asks nothing (bin/test-tutor.php and bin/test-ai-call.php prove both of the real ones).
 */
class WPCPM_Tutor {
	public static function is_on() {
		return ! empty( $GLOBALS['tutor_on'] );
	}

	public static function may_chat( $user = null ) {
		$id                     = $user instanceof WP_User ? $user->ID : (int) $user;
		$GLOBALS['looked_up'][] = $id;

		return in_array( $id, $GLOBALS['chat'], true ) ? true : new WP_Error( 'wpcpm_tutor_not_listed', 'Not open.' );
	}

	public static function may_offer( WP_User $user ) {
		$GLOBALS['offered'][] = $user->ID;

		return in_array( $user->ID, $GLOBALS['chat'], true );
	}
}

class WPCPM_Tutor_Card {
	public static function load() {
		$GLOBALS['tutor_loaded'][] = true;
	}

	public static function panel( WP_User $student, $administrator = false ) {
		$GLOBALS['panels'][] = array( $student->ID, $administrator );

		return '<section class="wpcpm-student__section wpcpm-tutor" id="wpcpm-tutor" data-wpcpm-tutor>card of ' . (int) $student->ID . '</section>';
	}
}

class WPCPM_Tutor_Memory {
	public static function switches_on() {
		return ! empty( $GLOBALS['memory_on'] );
	}

	public static function has_memory( $user_id ) {
		return in_array( (int) $user_id, $GLOBALS['remembered'], true );
	}
}

/** Need help?: `$GLOBALS['ask']` lists the accounts that may ask it. */
class WPCPM_Handbook_Assistant {
	public static function is_available() {
		return ! is_admin() && self::user_can_ask( wp_get_current_user() );
	}

	public static function user_can_ask( $user = null ) {
		$id = $user instanceof WP_User ? $user->ID : (int) $user;

		return in_array( $id, $GLOBALS['ask'], true );
	}

	// As the real one: each guide at its page on this site, the Administrators' entry the handbook.
	public static function guides() {
		return array(
			'student'       => array( 'label' => 'Student guide', 'url' => home_url( 'student-guide/' ), 'slack' => 'https://wordpress.slack.com/archives/C0959D2M3T8', 'chat' => 'Ask in the WordPress Credits Slack channel' ),
			'mentor'        => array( 'label' => 'Mentor guide', 'url' => home_url( 'mentor-guide/' ), 'slack' => 'https://wordpress.slack.com/archives/C09KYQLS7F1', 'chat' => 'Ask in the mentors Slack channel' ),
			'institution'   => array( 'label' => 'Institution guide', 'url' => home_url( 'institution-guide/' ), 'slack' => 'https://wordpress.slack.com/archives/C0959D2M3T8', 'chat' => 'Ask in the WordPress Credits Slack channel' ),
			'administrator' => array( 'label' => 'WordPress Credits handbook', 'url' => 'https://make.wordpress.org/community/handbook/education/credits/', 'slack' => 'https://wordpress.slack.com/archives/C0959D2M3T8', 'chat' => 'Ask in the WordPress Credits Slack channel' ),
			'sponsor'       => array( 'label' => 'Sponsor guide', 'url' => home_url( 'sponsor-guide/' ), 'slack' => 'https://wordpress.slack.com/archives/C0959D2M3T8', 'chat' => 'Ask in the WordPress Credits Slack channel' ),
		);
	}
}

/** What each account reads: `$GLOBALS['reads']` by account. */
class WPCPM_Guide_Sources {
	public static function audiences_for( $user = null ) {
		$id = $user instanceof WP_User ? $user->ID : (int) $user;

		return $GLOBALS['reads'][ $id ] ?? array( 'public' );
	}

	public static function excluded_for( $user = null ) {
		return array( 'page:2746' );
	}

	public static function home_for( $user = null, $asked = '' ) {
		$reads = self::audiences_for( $user );

		return in_array( 'student', $reads, true ) ? 'student' : '';
	}

	public static function pages() {
		return array(
			'student-guide'       => array( 'audience' => 'student', 'kind' => 'guide' ),
			'mentor-guide'        => array( 'audience' => 'mentor', 'kind' => 'guide' ),
			'institution-guide'   => array( 'audience' => 'institution', 'kind' => 'guide' ),
			'sponsor-guide'       => array( 'audience' => 'sponsor', 'kind' => 'guide' ),
			'administrator-guide' => array( 'audience' => 'administrator', 'kind' => 'guide' ),
			'faq'                 => array( 'audience' => 'public', 'kind' => 'faq' ),
		);
	}
}

class WPCPM_Content_Access {
	public static function can_view( $page, $user = null ) {
		return empty( $GLOBALS['faq_closed'] );
	}
}

/** The guide index's sections by audience: `$GLOBALS['sections']`. */
class WPCPM_Guide_Index {
	public static function sections( $audience, $limit = 250 ) {
		$GLOBALS['sections_asked'][] = $audience;

		return array_slice( $GLOBALS['sections'][ $audience ] ?? array(), 0, $limit );
	}
}

/** The search: records what it was asked, answers `$GLOBALS['ranked']`. */
class WPCPM_Guide_Search {
	public static function rank( array $words, array $audiences, $home = '', $limit = 5, array $exclude = array() ) {
		$GLOBALS['rank_asked'][] = array( $words, $audiences, $home, $limit, $exclude );

		return array_slice( $GLOBALS['ranked'], 0, $limit );
	}
}

/** The AI provider's door: any call to it is recorded, and the search must reach none. */
class WPCPM_Handbook_Answer {
	public static function __callStatic( $name, $args ) {
		$GLOBALS['ai_calls'][] = $name;

		return null;
	}
}

/** A stand-in Ceiling: one count per key, in a window that never turns. */
class WPCPM_Ceiling {
	public static function key( ...$parts ) {
		return implode( ':', array_map( 'sanitize_key', array_map( 'strval', $parts ) ) );
	}

	public static function claim( $key, $limit, $window, $amount = 1 ) {
		$GLOBALS['claims'][] = array( $key, $limit, $window );
		$now                 = $GLOBALS['ceiling'][ $key ] ?? 0;

		if ( $now + $amount > $limit ) {
			return false;
		}

		$GLOBALS['ceiling'][ $key ] = $now + $amount;

		return true;
	}
}

class WPCPM_Students_Sync {
	public static function get_mentor( $user_id ) {
		return $GLOBALS['mentors'][ (int) $user_id ] ?? array();
	}
}

class WPCPM_Students_Dashboard {
	const VIEW_MENTOR    = 'mentor';
	const VIEW_AI_MENTOR = 'ai-mentor';

	public static function view_url( $view = 'overview', $student_id = 0, array $args = array() ) {
		return empty( $GLOBALS['card_page'] ) ? '' : home_url( 'student-report-card/?wpcpm_view=' . $view );
	}
}

class WPCPM_Updates {
	public static function posts( $max = 5, $audience = '' ) {
		return isset( $GLOBALS['updates'][ $audience ] ) ? array( $GLOBALS['updates'][ $audience ] ) : array();
	}
}

require WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-guide-text.php';
require WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-resources.php';
require WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-tools-page.php';
require WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-playground-page.php';
require WPCPM_PLUGIN_DIR . 'includes/help-center/class-wpcpm-help-center-content.php';
require WPCPM_PLUGIN_DIR . 'includes/help-center/class-wpcpm-help-center-routes.php';
require WPCPM_PLUGIN_DIR . 'includes/help-center/class-wpcpm-help-center.php';

/* ---- The world ---- */

/**
 * A fresh site: a student with a mentor and the AI Mentor, a student without either, a mentor, an institution, a
 * sponsor, an Administrator, an account with no program role, and the guides' sections in the index.
 */
function world() {
	$GLOBALS['uid']            = 0;
	$GLOBALS['managers']       = array( 6 );
	$GLOBALS['users']          = array(
		1 => new WP_User( 1, 'student-a', array( 'wpcpm_student' ) ),
		2 => new WP_User( 2, 'student-b', array( 'wpcpm_student' ) ),
		3 => new WP_User( 3, 'mentor-a', array( 'wpcpm_mentor' ) ),
		4 => new WP_User( 4, 'school-a', array( 'wpcpm_institution' ) ),
		5 => new WP_User( 5, 'company-a', array( 'wpcpm_sponsor' ) ),
		6 => new WP_User( 6, 'admin-a', array( 'administrator' ) ),
		7 => new WP_User( 7, 'subscriber-a', array( 'subscriber' ) ),
	);
	$GLOBALS['reads']          = array(
		1 => array( 'public', 'student' ),
		2 => array( 'public', 'student' ),
		3 => array( 'public', 'mentor' ),
		4 => array( 'public', 'institution' ),
		5 => array( 'public', 'sponsor' ),
		6 => array( 'public', 'student', 'mentor', 'institution', 'sponsor', 'administrator' ),
		7 => array( 'public', 'mentor' ),
	);
	$GLOBALS['tutor_on']       = true;
	$GLOBALS['chat']           = array( 1, 6 );
	$GLOBALS['ask']            = array( 1, 2, 3, 6 );
	$GLOBALS['memory_on']      = true;
	$GLOBALS['remembered']     = array( 1 );
	$GLOBALS['mentors']        = array( 1 => array( 'name' => 'Rowan Example', 'username' => 'rowanexample' ), 2 => array() );
	$GLOBALS['card_page']      = true;
	$GLOBALS['updates']        = array( 'student' => new WP_Post( 901 ), 'mentor' => new WP_Post( 902 ) );
	$GLOBALS['home']           = 'https://example.test';
	$GLOBALS['pages']          = array( 'faq' => new WP_Post( 2746 ), 'student-guide' => new WP_Post( 801 ), 'mentor-guide' => new WP_Post( 802 ), 'administrator-guide' => new WP_Post( 805 ), 'institution-guide' => new WP_Post( 803 ) );
	$GLOBALS['permalinks']     = array( 801 => 'https://example.test/student-guide/', 802 => 'https://example.test/mentor-guide/', 805 => 'https://example.test/administrator-guide/', 803 => 'https://example.test/institution-guide/' );
	$GLOBALS['faq_closed']     = false;
	$GLOBALS['sections']       = array(
		// As the index keeps a guide's sections: a task's heading under the heading it stands under.
		'student'       => array(
			array( 'heading' => 'Start here', 'url' => 'https://example.test/student-guide/#start-here' ),
			array( 'heading' => 'Your tasks', 'url' => 'https://example.test/student-guide/#your-tasks' ),
			array( 'heading' => 'Your tasks > Record your hours', 'url' => 'https://example.test/student-guide/#record-your-hours' ),
			array( 'heading' => 'Your tasks > Correct your details', 'url' => 'https://example.test/student-guide/#correct-your-details' ),
			array( 'heading' => 'Your tasks > Take a place in a group session', 'url' => 'https://example.test/student-guide/#take-a-place-in-a-group-session' ),
			array( 'heading' => 'Your tasks > Book a call with your mentor', 'url' => 'https://example.test/student-guide/#book-a-call-with-your-mentor' ),
		),
		'mentor'        => array(
			array( 'heading' => 'Start here', 'url' => 'https://example.test/mentor-guide/#start-here' ),
			array( 'heading' => 'Your tasks', 'url' => 'https://example.test/mentor-guide/#your-tasks' ),
			array( 'heading' => 'Your tasks > Set your availability', 'url' => 'https://example.test/mentor-guide/#set-your-availability' ),
			array( 'heading' => 'Your tasks > Read a student\'s report', 'url' => 'https://example.test/mentor-guide/#read-a-student-s-report' ),
			array( 'heading' => 'Your tasks > Cancel or move a call', 'url' => 'https://example.test/mentor-guide/#cancel-or-move-a-call' ),
			array( 'heading' => 'Your tasks > Plan a group session', 'url' => 'https://example.test/mentor-guide/#plan-a-group-session' ),
			array( 'heading' => 'Tips for your calls > Plan a group session', 'url' => 'https://example.test/mentor-guide/#plan-a-group-session-2' ),
		),
		'institution'   => array(
			array( 'heading' => 'Start here', 'url' => 'https://example.test/institution-guide/#start-here' ),
			array( 'heading' => 'Your students > Enroll students', 'url' => 'https://example.test/institution-guide/#enroll-students' ),
			array( 'heading' => 'Your students > See how a student is doing', 'url' => 'https://example.test/institution-guide/#see-how-a-student-is-doing' ),
			array( 'heading' => 'Your students > Start here', 'url' => 'https://example.test/institution-guide/#start-here-2' ),
			array( 'heading' => 'Your students > Invite a student who has not signed in', 'url' => 'https://example.test/institution-guide/#invite-a-student-who-has-not-signed-in' ),
			array( 'heading' => 'Your students > Correct a student\'s details', 'url' => 'https://example.test/institution-guide/#correct-a-student-s-details' ),
			array( 'heading' => 'Your students > Record that a student has dropped out', 'url' => 'https://example.test/institution-guide/#record-that-a-student-has-dropped-out' ),
		),
		'administrator' => array(
			array( 'heading' => 'One', 'url' => 'https://example.test/administrator-guide/#one' ),
			array( 'heading' => 'One > Inside', 'url' => 'https://example.test/administrator-guide/#inside' ),
			array( 'heading' => 'Two', 'url' => 'https://example.test/administrator-guide/#two' ),
			array( 'heading' => 'Three', 'url' => 'https://example.test/administrator-guide/#three' ),
			array( 'heading' => 'Four', 'url' => 'https://example.test/administrator-guide/#four' ),
			array( 'heading' => 'Five', 'url' => 'https://example.test/administrator-guide/#five' ),
			array( 'heading' => 'Six', 'url' => 'https://example.test/administrator-guide/#six' ),
		),
	);
	$GLOBALS['umeta']          = array();
	$GLOBALS['meta_writes']    = array();
	$GLOBALS['flags']          = array();
	$GLOBALS['enqueued']       = array( 'styles' => array(), 'modules' => array() );
	$GLOBALS['tutor_loaded']   = array();
	$GLOBALS['istate']         = array();
	$GLOBALS['do_blocks']      = array();
	$GLOBALS['routes']         = array();
	$GLOBALS['ranked']         = array();
	$GLOBALS['rank_asked']     = array();
	$GLOBALS['claims']         = array();
	$GLOBALS['ceiling']        = array();
	$GLOBALS['http']           = array();
	$GLOBALS['ai_calls']       = array();
	$GLOBALS['panels']         = array();
	$GLOBALS['sections_asked'] = array();
	$GLOBALS['looked_up']      = array();
	$GLOBALS['offered']        = array();
	WPCPM_Help_Center::for_tests();
}

function holds( $id ) {
	return WPCPM_Help_Center_Content::for_user( $GLOBALS['users'][ $id ] );
}

function labels( array $links ) {
	return array_map(
		static function ( $link ) {
			return $link['label'];
		},
		$links
	);
}

$GLOBALS['blocks']     = array();
$GLOBALS['registered'] = array();
$GLOBALS['actions']    = array();
world();

echo "\n=== The account's own guide ===\n";

ck( 'an Administrator\'s is the Administrator guide, a student\'s the Student guide, a mentor\'s the Mentor guide, then Institution and Sponsor by role',
    array( holds( 6 )['guide'], holds( 1 )['guide'], holds( 3 )['guide'], holds( 4 )['guide'], holds( 5 )['guide'] ),
    array( 'administrator', 'student', 'mentor', 'institution', 'sponsor' ) );
ck( 'an account with no program role gets the first guide it may read, and none while it reads none',
    array( holds( 7 )['guide'], WPCPM_Help_Center_Content::own_guide( $GLOBALS['users'][7], array( 'public' ) ) ), array( 'mentor', '' ) );

$GLOBALS['reads'][2] = array( 'public' );
$GLOBALS['reads'][6] = array( 'public', 'student', 'mentor' );
$GLOBALS['reads'][3] = array( 'public', 'institution' );
$unread              = array( holds( 2 ), holds( 6 ), holds( 3 ) );
world();
ck( 'F5: the own guide is one the account may read, its role\'s first, then the first it may read: a student who cannot read the Student guide gets none, an Administrator who cannot read the Administrator guide the Student guide, a mentor who reads only the Institution guide that one',
    array_column( $unread, 'guide' ), array( '', 'student', 'institution' ) );
ck( 'and with none, no guide link: not in More resources, which keeps the student\'s other lines, not in More, not on the button',
    array( labels( $unread[0]['resources'] ), labels( $unread[0]['more'] ), $unread[0]['guide_url'] ?? 'no guide_url' ),
    array( array( 'Program updates', 'Frequently asked questions', 'Ask in the WordPress Credits Slack channel', 'Join the WordPress Slack' ), array(), '' ) );

echo "\n=== The AI Mentor, Need help? and the button's label ===\n";

ck( 'an account the AI Mentor lets in may use it and its label is Help and AI Mentor; another\'s is Help',
    array( holds( 1 )['ai_mentor'], holds( 1 )['label'], holds( 2 )['ai_mentor'], holds( 2 )['label'] ), array( true, 'Help and AI Mentor', false, 'Help' ) );
$GLOBALS['tutor_on'] = false;
ck( 'while Need help? has not started the AI Mentor, nobody may use it', array( holds( 1 )['ai_mentor'], holds( 1 )['label'] ), array( false, 'Help' ) );
$GLOBALS['tutor_on'] = true;
ck( 'Need help? is offered to an account that may ask it, on the front end', array( holds( 2 )['ask'], holds( 4 )['ask'] ), array( true, false ) );

echo "\n=== The card ===\n";

ck( 'a student with a mentor gets Book a call with your mentor, naming the mentor, to the My mentor view',
    holds( 1 )['card'],
    array(
        'title' => 'Book a call with your mentor',
        'text'  => 'Rowan Example publishes the hours they are free. Pick one, and add a note so they can prepare.',
        'link'  => 'Book a call',
        'url'   => 'https://example.test/student-report-card/?wpcpm_view=mentor',
    ) );
$GLOBALS['mentors'][1] = array( 'name' => '', 'username' => 'rowanexample' );
ck( 'a mentor with no name is named by their username', holds( 1 )['card']['text'], '@rowanexample publishes the hours they are free. Pick one, and add a note so they can prepare.' );
$GLOBALS['mentors'][1] = array( 'name' => 'Rowan Example', 'username' => 'rowanexample' );
ck( 'a student without a mentor, a mentor, an Administrator and the rest get no card',
    array( holds( 2 )['card'], holds( 3 )['card'], holds( 6 )['card'], holds( 7 )['card'] ), array( null, null, null, null ) );
$GLOBALS['card_page'] = false;
ck( 'and neither does a student while the Student Report Card is not published', holds( 1 )['card'], null );
$GLOBALS['card_page'] = true;

echo "\n=== Recommended guides ===\n";

ck( 'a student\'s are the five tasks of the Student guide, by each task\'s own words, in the list\'s order; one the index lacks is left out',
    array( labels( holds( 1 )['recommended'] ), array_column( holds( 1 )['recommended'], 'url' ) ),
    array(
        array( 'Start here', 'Book a call with your mentor', 'Take a place in a group session', 'Correct your details' ),
        array( 'https://example.test/student-guide/#start-here', 'https://example.test/student-guide/#book-a-call-with-your-mentor', 'https://example.test/student-guide/#take-a-place-in-a-group-session', 'https://example.test/student-guide/#correct-your-details' ),
    ) );
ck( 'a mentor\'s are the five of the Mentor guide, and a heading the guide repeats is linked where it first stands',
    array( labels( holds( 3 )['recommended'] ), holds( 3 )['recommended'][3]['url'] ?? null ),
    array( array( 'Start here', 'Set your availability', 'Cancel or move a call', 'Plan a group session', 'Read a student\'s report' ), 'https://example.test/mentor-guide/#plan-a-group-session' ) );

// The lists name headings of the guides. A guide that is rewritten takes its headings along, and the panel then
// recommends nothing without a word: so each name is checked against the guide as it is built.
foreach ( array( 'student' => 'students', 'mentor' => 'mentors', 'institution' => 'institutions', 'sponsor' => 'sponsors' ) as $rec_guide => $rec_file ) {
	preg_match_all( '#<h[23][^>]*>(.*?)</h[23]>#s', (string) file_get_contents( WPCPM_PLUGIN_DIR . 'docs/build/' . $rec_file . '.html' ), $rec_found );
	$rec_headings = array_map( static function ( $h ) { return html_entity_decode( trim( wp_strip_all_tags( $h ) ), ENT_QUOTES, 'UTF-8' ); }, $rec_found[1] );
	ck( "every recommended section of the {$rec_guide} guide is a heading of the guide as it is built", array_values( array_diff( WPCPM_Help_Center_Content::RECOMMENDED[ $rec_guide ] ?? array( 'no list' ), $rec_headings ) ), array() );
	ck( "and the {$rec_guide} guide has five", count( WPCPM_Help_Center_Content::RECOMMENDED[ $rec_guide ] ?? array() ), 5 );
}
ck( 'an Administrator\'s are the first five top-level sections of the Administrator guide, never one nested under another',
    labels( holds( 6 )['recommended'] ), array( 'One', 'Two', 'Three', 'Four', 'Five' ) );
ck( 'an institution\'s are the tasks of the Institution guide\'s own list, and never Signing in',
    array( labels( holds( 4 )['recommended'] ), holds( 4 )['recommended'][1]['url'] ?? null ),
    array( array( 'Start here', 'Enroll students', 'See how a student is doing' ), 'https://example.test/institution-guide/#enroll-students' ) );

// A guide with no list of its own, and few sections at the top, as a task guide keeps them.
$kept_sections                        = $GLOBALS['sections']['administrator'];
$GLOBALS['sections']['administrator'] = array(
	array( 'heading' => 'Start here', 'url' => 'https://example.test/administrator-guide/#start-here' ),
	array( 'heading' => 'Schools > Review a school\'s application', 'url' => 'https://example.test/administrator-guide/#review' ),
	array( 'heading' => 'Schools > Start here', 'url' => 'https://example.test/administrator-guide/#start-here-2' ),
	array( 'heading' => 'Schools', 'url' => 'https://example.test/administrator-guide/#schools' ),
	array( 'heading' => 'Schools > Give a school its first account', 'url' => 'https://example.test/administrator-guide/#first-account' ),
	array( 'heading' => 'Students > Enroll a student', 'url' => 'https://example.test/administrator-guide/#enroll' ),
	array( 'heading' => 'Students > Graduate a student', 'url' => 'https://example.test/administrator-guide/#graduate' ),
);
ck( 'a guide with fewer than five top-level sections fills up with its next sections, in the guide\'s order, by their own words, none twice',
    array( labels( holds( 6 )['recommended'] ), holds( 6 )['recommended'][2]['url'] ?? null ),
    array( array( 'Start here', 'Schools', 'Review a school\'s application', 'Give a school its first account', 'Enroll a student' ), 'https://example.test/administrator-guide/#review' ) );
$GLOBALS['sections']['administrator'] = $kept_sections;
ck( 'a guide the index does not hold gives none, and a guide the account may not read is not asked',
    array( array(), holds( 5 )['recommended'], ( function () { $GLOBALS['sections_asked'] = array(); $GLOBALS['reads'][3] = array( 'public' ); holds( 3 ); $asked = $GLOBALS['sections_asked']; $GLOBALS['reads'][3] = array( 'public', 'mentor' ); return $asked; } )() ),
    array( array(), array(), array() ) );

echo "\n=== More resources ===\n";

$resources = holds( 1 )['resources'];
ck( 'a student\'s: the Student guide, Program updates, Frequently asked questions, the Slack channel, which alone leaves the site, and under it how to join Slack',
    array( labels( $resources ), array_column( $resources, 'external' ), $resources[1]['url'], $resources[2]['url'] ),
    array( array( 'Student guide', 'Program updates', 'Frequently asked questions', 'Ask in the WordPress Credits Slack channel', 'Join the WordPress Slack' ), array( false, false, false, true, false ), 'https://example.test/?p=901', 'https://example.test/?p=2746' ) );
ck( 'a mentor\'s: their own guide, updates and channel',
    labels( holds( 3 )['resources'] ), array( 'Mentor guide', 'Program updates', 'Frequently asked questions', 'Ask in the mentors Slack channel', 'Join the WordPress Slack' ) );
ck( 'Program updates only for students and mentors',
    array( labels( holds( 4 )['resources'] ), labels( holds( 6 )['resources'] ) ),
    array( array( 'Institution guide', 'Frequently asked questions', 'Ask in the WordPress Credits Slack channel', 'Join the WordPress Slack' ), array( 'Administrator guide', 'WordPress Credits handbook', 'Frequently asked questions', 'Ask in the WordPress Credits Slack channel', 'Join the WordPress Slack' ) ) );
$admin = holds( 6 );
ck( 'H: an Administrator\'s own guide is this site\'s Administrator guide page, named Administrator guide, in More resources, the More menu and the button; the WordPress Credits handbook is one more line in More resources, and leaves the site',
    array( array_column( $admin['resources'], 'url' ), array_column( $admin['resources'], 'external' ), labels( $admin['more'] ), $admin['more'][0]['url'], $admin['guide_url'] ),
    array( array( 'https://example.test/administrator-guide/', 'https://make.wordpress.org/community/handbook/education/credits/', 'https://example.test/?p=2746', 'https://wordpress.slack.com/archives/C0959D2M3T8', 'https://example.test/?p=2746#join-slack' ), array( false, true, false, true, false ), array( 'Administrator guide' ), 'https://example.test/administrator-guide/', 'https://example.test/administrator-guide/' ) );
unset( $GLOBALS['updates']['student'] );
$GLOBALS['faq_closed'] = true;
ck( 'and only while there is one; the FAQ only while the account may read it',
    labels( holds( 1 )['resources'] ), array( 'Student guide', 'Ask in the WordPress Credits Slack channel', 'Join the WordPress Slack' ) );
$GLOBALS['faq_closed'] = false;
$GLOBALS['pages']['faq'] = new WP_Post( 2746, 'draft' );
ck( 'and while it is published', labels( holds( 1 )['resources'] ), array( 'Student guide', 'Ask in the WordPress Credits Slack channel', 'Join the WordPress Slack' ) );
world();

echo "\n=== How to join Slack ===\n";

/** The address of the joining steps, for an account or for the visitor. */
function join_url( ?WP_User $user = null ) {
	return WPCPM_Help_Center_Content::join_slack( $user )['url'];
}

$steps = 'https://example.test/?p=2746#join-slack';
$outer = 'https://make.wordpress.org/chat/';
$last  = holds( 1 )['resources'];
$last  = end( $last );
ck( 'the line leads to the steps on the FAQ page, which is this site\'s, so it stays in the tab',
    WPCPM_Help_Center_Content::join_slack( new WP_User( 1 ) ), array( 'label' => 'Join the WordPress Slack', 'url' => $steps, 'external' => false ) );
ck( 'the Help Center\'s line is the same one', $last, array( 'label' => 'Join the WordPress Slack', 'url' => $steps, 'external' => false ) );
$GLOBALS['uid'] = 0;
ck( 'a visitor who is not signed in gets the steps too', join_url(), $steps );
$GLOBALS['faq_closed'] = true;
$last                  = holds( 1 )['resources'];
$last                  = end( $last );
ck( 'with an FAQ page the reader may not open, the page of the WordPress community about its Slack, which leaves the site',
    array( join_url( new WP_User( 1 ) ), $last ), array( $outer, array( 'label' => 'Join the WordPress Slack', 'url' => $outer, 'external' => true ) ) );
$GLOBALS['faq_closed']   = false;
$GLOBALS['pages']['faq'] = new WP_Post( 2746, 'draft' );
ck( 'the same while the FAQ page is a draft', join_url( new WP_User( 1 ) ), $outer );
unset( $GLOBALS['pages']['faq'] );
ck( 'and while there is none', join_url( new WP_User( 1 ) ), $outer );
world();

echo "\n=== The More menu ===\n";

ck( 'a student who may use the AI Mentor: what it remembers, its page on the Student Report Card, and the Student guide',
    array( labels( holds( 1 )['more'] ), array_column( holds( 1 )['more'], 'action' ) ),
    array( array( 'What the AI Mentor remembers about you', 'Open the AI Mentor on your Student Report Card', 'Student guide' ), array( 'memory', '', '' ) ) );
$GLOBALS['memory_on'] = false;
ck( 'with the AI Mentor\'s memory off, no memory item', labels( holds( 1 )['more'] ), array( 'Open the AI Mentor on your Student Report Card', 'Student guide' ) );
$GLOBALS['memory_on']  = true;
$GLOBALS['remembered'] = array();
ck( 'nor while it remembers nothing about the student', labels( holds( 1 )['more'] ), array( 'Open the AI Mentor on your Student Report Card', 'Student guide' ) );
$GLOBALS['remembered'] = array( 1 );
ck( 'everybody else: their own guide alone', array( labels( holds( 2 )['more'] ), labels( holds( 6 )['more'] ) ), array( array( 'Student guide' ), array( 'Administrator guide' ) ) );

echo "\n=== Every guide link on this site, never the site the index was read on (G) ===\n";

/** The hosts a list's links go to, each once. */
function hosts( array $links ) {
	return array_values( array_unique( array_map( function ( $link ) { return parse_url( (string) $link['url'], PHP_URL_HOST ); }, $links ) ) );
}

// A copy of the site: home_url is another host, and the index keeps the addresses it was read at (world()'s
// sections and passages, all https://example.test).
world();
$GLOBALS['home']       = 'http://localhost:8900';
$GLOBALS['permalinks'] = array( 801 => 'http://localhost:8900/student-guide/', 802 => 'http://localhost:8900/mentor-guide/', 805 => 'http://localhost:8900/administrator-guide/' );
$copy_student          = holds( 1 );
$copy_admin            = holds( 6 );
ck( 'G: on a copy, every Recommended guides link is this site\'s guide page with the section\'s anchor',
    array( array_column( $copy_student['recommended'], 'url' ), hosts( $copy_admin['recommended'] ), hosts( holds( 3 )['recommended'] ) ),
    array( array( 'http://localhost:8900/student-guide/#start-here', 'http://localhost:8900/student-guide/#book-a-call-with-your-mentor', 'http://localhost:8900/student-guide/#take-a-place-in-a-group-session', 'http://localhost:8900/student-guide/#correct-your-details' ), array( 'localhost' ), array( 'localhost' ) ) );
ck( 'and in More resources, the More menu and the button every link on the site is this site\'s: only the Slack channel and the handbook leave it',
    array(
        hosts( array_filter( array_merge( $copy_student['resources'], $copy_admin['resources'] ), function ( $link ) { return ! $link['external']; } ) ),
        hosts( array_filter( array_merge( $copy_student['resources'], $copy_admin['resources'] ), function ( $link ) { return $link['external']; } ) ),
        hosts( array_filter( array_merge( $copy_student['more'], $copy_admin['more'] ), function ( $link ) { return '' !== $link['url']; } ) ),
        array( $copy_student['guide_url'], $copy_admin['guide_url'] ),
    ),
    array( array( 'localhost' ), array( 'wordpress.slack.com', 'make.wordpress.org' ), array( 'localhost' ), array( 'http://localhost:8900/student-guide/', 'http://localhost:8900/administrator-guide/' ) ) );
$GLOBALS['uid']    = 1;
$GLOBALS['ranked'] = array(
	passage( 1, 'Booking a call with your mentor', 'Book a call with your mentor.', 'Student guide', 'https://example.test/student-guide/#booking' ),
	passage( 2, 'Who can join', 'Any student of a school in the program.', 'Frequently asked questions', 'https://example.test/faq/#who', 'faq', 'public' ),
	passage( 3, 'WordPress Credits', 'The program\'s handbook.', 'WordPress Credits handbook', 'https://make.wordpress.org/community/handbook/education/credits/', 'handbook', 'public' ),
	passage( 4, 'Top', 'The whole page.', 'Student guide', 'https://example.test/student-guide/' ),
);
$GLOBALS['permalinks'][2746] = 'http://localhost:8900/faq/';
ck( 'G: the search route\'s links: a guide\'s or the FAQ\'s section is this site\'s page with its anchor; the handbook\'s stays the handbook\'s',
    array_column( search( 'book call program' )['results'], 'url' ),
    array( 'http://localhost:8900/student-guide/#booking', 'http://localhost:8900/faq/#who', 'https://make.wordpress.org/community/handbook/education/credits/', 'http://localhost:8900/student-guide/' ) );
unset( $GLOBALS['pages']['student-guide'] );
ck( 'and a section of a guide this site has no page for is left out, never linked to the address it was read at',
    array_column( search( 'book call program' )['results'], 'url' ),
    array( 'http://localhost:8900/faq/#who', 'https://make.wordpress.org/community/handbook/education/credits/' ) );
world();

echo "\n=== Registered and loaded ===\n";

WPCPM_Help_Center::init();
/** What the Help Center's footer hook prints, for the current request. */
function footer_of_help_center() {
	ob_start();
	WPCPM_Help_Center::print_footer();

	return (string) ob_get_clean();
}

WPCPM_Help_Center::register();
$block = $GLOBALS['blocks']['wpcpm/help-center'][0] ?? array();
ck( 'the hooks: register on init, enqueue on wp_enqueue_scripts, the footer at 5, before core prints the state and the modules at 10, and the routes',
    array( isset( $GLOBALS['actions']['init'] ), $GLOBALS['actions']['wp_enqueue_scripts'][0][0], $GLOBALS['actions']['wp_footer'][0], $GLOBALS['actions']['rest_api_init'][0][0] ),
    array( true, array( 'WPCPM_Help_Center', 'enqueue' ), array( array( 'WPCPM_Help_Center', 'print_footer' ), 5 ), array( 'WPCPM_Help_Center_Routes', 'register' ) ) );
ck( 'the module imports the Interactivity API, at the plugin\'s version, and the style is the Help Center\'s',
    array( $GLOBALS['registered']['modules']['wpcpm/help-center'] ?? null, $GLOBALS['registered']['styles']['wpcpm-help-center'][0] ?? null ),
    array( array( WPCPM_PLUGIN_URL . 'assets/js/help-center.js', array( '@wordpress/interactivity' ), '9.9.9' ), WPCPM_PLUGIN_URL . 'assets/css/help-center.css' ) );
ck( 'the block is an Interactivity API block, once a page, never in the inserter, with the module and the style',
    array( $block['name'] ?? null, $block['supports']['interactivity'] ?? null, $block['supports']['multiple'] ?? null, $block['supports']['inserter'] ?? null, $block['viewScriptModule'] ?? null, $block['style'] ?? null, $block['textdomain'] ?? null ),
    array( 'wpcpm/help-center', true, false, false, 'wpcpm/help-center', 'wpcpm-help-center', 'wpcredits-program-manager' ) );

$GLOBALS['uid'] = 1;
WPCPM_Help_Center::enqueue();
ck( 'a signed-in page loads the style and the module, and for an account that may use the AI Mentor the card\'s script',
    array( $GLOBALS['enqueued'], count( $GLOBALS['tutor_loaded'] ) ), array( array( 'styles' => array( 'wpcpm-help-center' ), 'modules' => array( 'wpcpm/help-center' ) ), 1 ) );
world();
$GLOBALS['uid'] = 2;
WPCPM_Help_Center::enqueue();
ck( 'for one that may not, no card script', array( count( $GLOBALS['enqueued']['modules'] ), count( $GLOBALS['tutor_loaded'] ) ), array( 1, 0 ) );
world();
WPCPM_Help_Center::enqueue();
ck( 'and nothing for a visitor', $GLOBALS['enqueued'], array( 'styles' => array(), 'modules' => array() ) );
// A block theme draws its template before wp_head, so a template that places the block has printed it by the time
// the scripts are loaded: the panel is there and still needs its style, its module and the card's script.
world();
$GLOBALS['uid'] = 1;
$placed_first   = WPCPM_Help_Center::render_block();
WPCPM_Help_Center::enqueue();
ck( 'a template that placed the block before the scripts are loaded still gets the style, the module and the card\'s script',
    array( '' !== $placed_first, $GLOBALS['enqueued'], count( $GLOBALS['tutor_loaded'] ) ), array( true, array( 'styles' => array( 'wpcpm-help-center' ), 'modules' => array( 'wpcpm/help-center' ) ), 1 ) );
ck( 'and the footer does not print it a second time', footer_of_help_center(), '' );

echo "\n=== A page asks the AI provider nothing (F1) ===\n";

world();
$GLOBALS['uid'] = 1;
WPCPM_Help_Center::enqueue();
ob_start();
WPCPM_Help_Center::print_footer();
$asked_page = (string) ob_get_clean();
ck( 'F1: with the provider check lapsed, a page that prints the Help Center makes no HTTP request and no model lookup; the label, the footer and the card script read the kept check alone',
    array( $GLOBALS['http'], $GLOBALS['looked_up'], $GLOBALS['ai_calls'], array() !== $GLOBALS['offered'], has( $asked_page, '>Help and AI Mentor</span>' ), has( $asked_page, 'data-wp-on--click="actions.openMentor"' ), count( $GLOBALS['tutor_loaded'] ) ),
    array( array(), array(), array(), true, true, true, 1 ) );
world();
$GLOBALS['uid'] = 1;
WPCPM_Help_Center_Routes::ai_mentor_permission();
ck( 'the lookup stays with the card\'s route, which asks the AI Mentor\'s full gate', $GLOBALS['looked_up'], array( 1 ) );

echo "\n=== Printed once on every front-end page for a signed-in account, and nowhere else ===\n";

/** What the footer prints, for the current request. */
function footer() {
	return footer_of_help_center();
}

world();
$GLOBALS['uid'] = 1;
$page           = footer();
ck( 'a signed-in account gets the Help Center, through the block, once', array( substr_count( $page, 'id="wpcpm-hc-panel"' ), $GLOBALS['do_blocks'], footer() ), array( 1, array( '<!-- wp:wpcpm/help-center /-->' ), '' ) );
ck( 'with the store\'s state: closed, the routes and the REST nonce',
    array( $GLOBALS['istate']['wpcpm/help-center']['open'], $GLOBALS['istate']['wpcpm/help-center']['seen'], $GLOBALS['istate']['wpcpm/help-center']['endpoints'], $GLOBALS['istate']['wpcpm/help-center']['nonce'] ),
    array( false, false, array( 'search' => 'https://example.test/wp-json/wpcpm/v1/help/search', 'seen' => 'https://example.test/wp-json/wpcpm/v1/help/seen', 'mentor' => 'https://example.test/wp-json/wpcpm/v1/help/ai-mentor' ), 'nonce-wp_rest' ) );

$nowhere = array();

foreach ( array(
	'signed out'                 => array( 'uid' => 0 ),
	'wp-admin'                   => array( 'flag' => 'admin' ),
	'the login page'             => array( 'flag' => 'login' ),
	'a feed'                     => array( 'flag' => 'feed' ),
	'an embed'                   => array( 'flag' => 'embed' ),
	'a REST request'             => array( 'flag' => 'rest' ),
	'an AJAX request'            => array( 'flag' => 'ajax' ),
	'the Customizer preview'     => array( 'flag' => 'customize' ),
) as $where => $how ) {
	world();
	$GLOBALS['uid'] = $how['uid'] ?? 1;

	if ( isset( $how['flag'] ) ) {
		$GLOBALS['flags'][ $how['flag'] ] = true;
	}

	WPCPM_Help_Center::enqueue();
	$nowhere[ $where ] = array( footer(), WPCPM_Help_Center::render_block(), $GLOBALS['enqueued']['modules'] );
}

ck( 'none signed out, in wp-admin, on the login page, in a feed or an embed, for a REST or an AJAX request, or in the Customizer preview',
    $nowhere,
    array_fill_keys( array_keys( $nowhere ), array( '', '', array() ) ) );

world();
$GLOBALS['uid'] = 1;
$placed         = WPCPM_Help_Center::render_block();
ck( 'a page that placed the block gets it there, and the footer prints no second one',
    array( substr_count( $placed, 'id="wpcpm-hc-panel"' ), footer() ), array( 1, '' ) );

echo "\n=== The button ===\n";

world();
$GLOBALS['uid'] = 1;
$page           = WPCPM_Help_Center::render_block();
ck( 'named Help Center, saying whether the panel is open and which panel it opens, with the label beside it',
    array(
        has( $page, '<button type="button" class="wpcpm-hc__button" id="wpcpm-hc-button" aria-label="Help Center" aria-describedby="wpcpm-hc-label" aria-expanded="false" aria-controls="wpcpm-hc-panel" hidden data-wp-bind--hidden="!state.started" data-wp-bind--aria-expanded="state.open" data-wp-on--click="actions.toggle">' ),
        has( $page, '<span class="wpcpm-hc__label" id="wpcpm-hc-label" aria-hidden="true">Help and AI Mentor</span>' ),
        has( $page, 'id="wpcpm-hc-panel" role="dialog" aria-labelledby="wpcpm-hc-title" hidden data-wp-bind--hidden="!state.open"' ),
    ),
    array( true, true, true ) );
ck( 'F7: until the store starts, the button is a plain link to the account\'s own guide, with the same look and the name Help Center, and the toggle is hidden; the store\'s init callback starts it',
    array(
        has( $page, '<a class="wpcpm-hc__button wpcpm-hc__button--link" href="https://example.test/student-guide/" aria-label="Help Center" data-wp-bind--hidden="state.started">' ),
        1 === preg_match( '/<a class="wpcpm-hc__button[^>]*aria-(expanded|controls)/', $page ),
        strpos( $page, 'wpcpm-hc__button--link' ) < strpos( $page, 'id="wpcpm-hc-button"' ) && strpos( $page, 'id="wpcpm-hc-button"' ) < strpos( $page, 'id="wpcpm-hc-label"' ),
        has( $page, ' data-wp-init="callbacks.start"' ),
        has( $page, ' data-wp-class--is-started="state.started"' ),
        $GLOBALS['istate']['wpcpm/help-center']['started'] ?? 'no started',
    ),
    array( true, false, true, true, true, false ) );
ck( 'F8: a click anywhere outside the More menu and focus leaving it reach the store',
    array( has( $page, ' data-wp-on-document--click="actions.onDocumentClick"' ), has( $page, '<div class="wpcpm-hc__more" data-wp-on--focusout="actions.moreFocusOut">' ) ),
    array( true, true ) );
ck( 'the question mark while closed and the chevron down while open, both hidden from screen readers',
    array( substr_count( $page, 'wpcpm-hc__glyph--question" viewBox' ), substr_count( $page, 'wpcpm-hc__glyph--close" viewBox' ), has( $page, 'd="m7 10 5 5 5-5"' ), 0 === substr_count( $page, '<svg' ) - substr_count( $page, 'aria-hidden="true" focusable="false"' ) ),
    array( 2, 1, true, true ) );
world();
$GLOBALS['uid']      = 2;
$GLOBALS['reads'][2] = array( 'public' );
ck( 'F7: with no guide the account may read there is no link, so nothing shows until the store starts and no dead control ever does',
    array( has( WPCPM_Help_Center::render_block(), 'wpcpm-hc__button--link' ) ), array( false ) );
world();
$GLOBALS['uid'] = 1;
$page           = WPCPM_Help_Center::render_block();
ck( 'it is new, with its label, until the account opens the panel once',
    array( has( $page, '<div class="wpcpm-hc is-new" data-wp-interactive="wpcpm/help-center"' ), has( $page, 'data-wp-class--is-new="!state.seen"' ) ), array( true, true ) );
world();
$GLOBALS['uid']            = 1;
$GLOBALS['umeta'][1]['wpcpm_help_seen'] = 1;
$seen_page                 = WPCPM_Help_Center::render_block();
ck( 'and after that it is still', array( has( $seen_page, '<div class="wpcpm-hc" data-wp-interactive' ), $GLOBALS['istate']['wpcpm/help-center']['seen'] ), array( true, true ) );
world();
$GLOBALS['uid'] = 2;
ck( 'for an account that may not use the AI Mentor the label is Help', has( WPCPM_Help_Center::render_block(), 'aria-hidden="true">Help</span>' ), true );

echo "\n=== The panel ===\n";

ck( 'the title bar: the title, which takes focus, the More menu with its items, and Close; Back only in the AI Mentor view',
    array(
        has( $page, '<h2 class="wpcpm-hc__title" id="wpcpm-hc-title" tabindex="-1"><span data-wp-bind--hidden="state.inMentor">Help Center</span><span hidden data-wp-bind--hidden="!state.inMentor">AI Mentor</span></h2>' ),
        has( $page, 'aria-label="More" aria-expanded="false" aria-controls="wpcpm-hc-more"' ),
        has( $page, '<button type="button" class="wpcpm-hc__menu-item" data-wp-on--click="actions.memory">What the AI Mentor remembers about you</button>' ),
        has( $page, '<a class="wpcpm-hc__menu-item" href="https://example.test/student-report-card/?wpcpm_view=ai-mentor">Open the AI Mentor on your Student Report Card</a>' ),
        has( $page, 'aria-label="Close" data-wp-on--click="actions.close"' ),
        has( $page, 'aria-label="Back to the Help Center" hidden data-wp-bind--hidden="!state.inMentor"' ),
    ),
    array( true, true, true, true, true, true ) );
ck( 'then the card, the Recommended guides and the More resources, in that order',
    array(
        strpos( $page, 'wpcpm-hc__head' ) < strpos( $page, 'wpcpm-hc__card' ),
        strpos( $page, 'wpcpm-hc__card' ) < strpos( $page, 'Recommended guides' ),
        strpos( $page, 'Recommended guides' ) < strpos( $page, 'More resources' ),
        has( $page, '<a class="wpcpm-hc__card-link" href="https://example.test/student-report-card/?wpcpm_view=mentor">Book a call' ),
        has( $page, '<li><a class="wpcpm-hc__link" href="https://example.test/student-guide/#start-here"><span class="wpcpm-hc__link-text">Start here</span>' ),
        has( $page, '<a class="wpcpm-hc__link" href="https://wordpress.slack.com/archives/C0959D2M3T8" rel="noopener" target="_blank"><span class="wpcpm-hc__link-text">Ask in the WordPress Credits Slack channel</span><span class="screen-reader-text">(opens in a new tab)</span>' ),
        has( $page, '<a class="wpcpm-hc__link" href="https://example.test/?p=2746#join-slack"><span class="wpcpm-hc__link-text">Join the WordPress Slack</span>' ),
    ),
    array( true, true, true, true, true, true, true ) );
world();
$GLOBALS['uid'] = 2;
$plain          = WPCPM_Help_Center::render_block();
ck( 'no card for a student without a mentor, and Ask about the program, Need help?\'s, in the footer of an account that may ask it',
    array( has( $plain, 'wpcpm-hc__card' ), has( $plain, '<button type="button" class="wpcpm-hc__primary" data-wpcpm-handbook-open data-wpcpm-handbook-for="student">' ), has( $plain, 'Ask about the program</button>' ) ),
    array( false, true, true ) );
world();
$GLOBALS['uid']                     = 4;
$GLOBALS['sections']['institution'] = array();
$school                             = WPCPM_Help_Center::render_block();
ck( 'no footer for an account that may neither use the AI Mentor nor ask, and no Recommended guides group without sections',
    array( has( $school, 'wpcpm-hc__foot' ), has( $school, 'Recommended guides' ), has( $school, 'More resources' ) ), array( false, false, true ) );
world();
$GLOBALS['uid']        = 2;
$GLOBALS['mentors'][2] = array( 'name' => '<b>Ro</b> & "Example"' );
ck( 'what the panel prints of the site\'s data is escaped', has( WPCPM_Help_Center::render_block(), '&lt;b&gt;Ro&lt;/b&gt; &amp; &quot;Example&quot; publishes' ), true );
ck( 'and every string is the plugin\'s to translate', array_values( array_unique( array_filter( $GLOBALS['domains'], static function ( $d ) { return null !== $d; } ) ) ), array( 'wpcredits-program-manager' ) );

echo "\n=== The search box and its results ===\n";

world();
$GLOBALS['uid'] = 1;
$page           = WPCPM_Help_Center::render_block();
ck( 'a labelled search box that searches as the account types, with Clear the search while it holds words',
    array(
        has( $page, '<label class="screen-reader-text" for="wpcpm-hc-search">Search the guides</label>' ),
        has( $page, '<input type="search" class="wpcpm-hc__input" id="wpcpm-hc-search" placeholder="Search the guides" autocomplete="off" maxlength="200" data-wp-bind--value="state.query" data-wp-on--input="actions.search">' ),
        has( $page, 'aria-label="Clear the search" hidden data-wp-bind--hidden="!state.query" data-wp-on--click="actions.clear"' ),
        strpos( $page, 'wpcpm-hc__card' ) < strpos( $page, 'id="wpcpm-hc-search"' ),
        strpos( $page, 'id="wpcpm-hc-search"' ) < strpos( $page, 'Recommended guides' ),
    ),
    array( true, true, true, true, true ) );
ck( 'the results replace the lists while a search shows, announced as they arrive',
    array(
        has( $page, '<div class="wpcpm-hc__lists" data-wp-bind--hidden="state.searched">' ),
        has( $page, '<div class="wpcpm-hc__results" hidden data-wp-bind--hidden="!state.searched"><div role="status" aria-live="polite">' ),
        has( $page, '<h3 class="wpcpm-hc__eyebrow" data-wp-bind--hidden="!state.hasResults" data-wp-text="state.resultsLine"></h3>' ),
        has( $page, '<p class="wpcpm-hc__message" data-wp-bind--hidden="!state.message" data-wp-text="state.message"></p>' ),
        has( $page, '<template data-wp-each--result="state.results" data-wp-each-key="context.result.key">' ),
        has( $page, '<a class="wpcpm-hc__result" data-wp-bind--href="context.result.url"><span class="wpcpm-hc__result-title" data-wp-text="context.result.heading"></span><span class="wpcpm-hc__result-guide" data-wp-text="context.result.guide"></span><span class="wpcpm-hc__snippet" data-wp-watch="callbacks.snippet"></span></a>' ),
    ),
    array( true, true, true, true, true, true ) );
ck( 'with the ask row under them: the AI Mentor for an account that may use it',
    has( $page, '<button type="button" class="wpcpm-hc__ask" hidden data-wp-bind--hidden="!state.askLine" data-wp-on--click="actions.askAbout">' ), true );
world();
$GLOBALS['uid'] = 2;
ck( 'Need help? for one that may ask it instead, with the words',
    has( WPCPM_Help_Center::render_block(), '<button type="button" class="wpcpm-hc__ask" hidden data-wp-bind--hidden="!state.askLine" data-wpcpm-handbook-open data-wpcpm-handbook-for="student" data-wp-on--click="actions.askProgram">' ), true );
world();
$GLOBALS['uid'] = 4;
ck( 'and none for one that may do neither', has( WPCPM_Help_Center::render_block(), 'class="wpcpm-hc__ask"' ), false );
$state = WPCPM_Help_Center::state( holds( 1 ), false );
ck( 'the store learns the shortest search, and the words it writes: the count, nothing found, the limit, a failure, the two ask rows',
    array( $state['minChars'], $state['hasResults'], $state['message'], $state['strings'] ),
    array( 2, false, '', array(
        'resultsOne'  => '%d result in the guides',
        'resultsMany' => '%d results in the guides',
        'resultsNone' => 'Nothing in the guides matches those words.',
        'busy'        => 'That is a lot of searches at once. Wait a minute, then try again.',
        'failed'      => 'The search did not work. Try again in a moment.',
        'askMentor'   => 'Ask the AI Mentor about "%s"',
        'askProgram'  => 'Ask about the program: "%s"',
    ) ) );

echo "\n=== The AI Mentor inside the panel ===\n";

world();
$GLOBALS['uid'] = 1;
$page           = WPCPM_Help_Center::render_block();
ck( 'an account that may use it gets Ask the AI Mentor in the footer, and the AI Mentor view, empty until it opens',
    array(
        has( $page, '<div class="wpcpm-hc__foot" data-wp-bind--hidden="state.inMentor"><button type="button" class="wpcpm-hc__primary" data-wp-on--click="actions.openMentor">' ),
        has( $page, 'Ask the AI Mentor</button></div>' ),
        has( $page, '<div class="wpcpm-hc__mentor" hidden data-wp-bind--hidden="!state.inMentor">' ),
        has( $page, '<p class="wpcpm-hc__message" data-wp-bind--hidden="!state.mentorLoading">Opening the AI Mentor...</p>' ),
        has( $page, '<p class="wpcpm-hc__message" role="alert" data-wp-bind--hidden="!state.mentorFailed">The AI Mentor did not open. Try again in a moment.</p>' ),
        has( $page, '<div class="wpcpm-hc__mentor-card" id="wpcpm-hc-mentor"></div>' ),
        $GLOBALS['panels'],
    ),
    array( true, true, true, true, true, true, array() ) );
world();
$GLOBALS['uid'] = 2;
$other          = WPCPM_Help_Center::render_block();
ck( 'one that may not gets neither', array( has( $other, 'actions.openMentor' ), has( $other, 'wpcpm-hc__mentor' ) ), array( false, false ) );

world();
WPCPM_Help_Center_Routes::register();
$route = $GLOBALS['routes']['wpcpm/v1/help/ai-mentor'] ?? array();
ck( 'GET wpcpm/v1/help/ai-mentor, for an account that may use the AI Mentor',
    array( $route['methods'] ?? null, $route['permission_callback'] ?? null ), array( 'GET', array( 'WPCPM_Help_Center_Routes', 'ai_mentor_permission' ) ) );
$refused = array();
foreach ( array( 0, 2, 3, 4 ) as $id ) {
	$GLOBALS['uid'] = $id;
	$no             = WPCPM_Help_Center_Routes::ai_mentor_permission();
	$refused[ $id ] = is_wp_error( $no ) ? array( $no->get_error_code(), $no->get_error_data(), $no->get_error_message() ) : $no;
}
ck( 'signed out it is refused, and an account the AI Mentor does not let in is told it is not available, with 403',
    $refused,
    array(
        0 => false,
        2 => array( 'wpcpm_help_no_ai_mentor', array( 'status' => 403 ), 'The AI Mentor is not available to you.' ),
        3 => array( 'wpcpm_help_no_ai_mentor', array( 'status' => 403 ), 'The AI Mentor is not available to you.' ),
        4 => array( 'wpcpm_help_no_ai_mentor', array( 'status' => 403 ), 'The AI Mentor is not available to you.' ),
    ) );
$GLOBALS['uid']      = 1;
$GLOBALS['tutor_on'] = false;
ck( 'nor while Need help? is off', is_wp_error( WPCPM_Help_Center_Routes::ai_mentor_permission() ), true );
$GLOBALS['tutor_on'] = true;
$card                = WPCPM_Help_Center_Routes::ai_mentor();
ck( 'it answers the account\'s own AI Mentor card, as the Student Report Card draws it for a student',
    array( WPCPM_Help_Center_Routes::ai_mentor_permission(), $card, $GLOBALS['panels'] ),
    array( true, array( 'html' => '<section class="wpcpm-student__section wpcpm-tutor" id="wpcpm-tutor" data-wpcpm-tutor>card of 1</section>' ), array( array( 1, false ) ) ) );
$GLOBALS['uid'] = 6;
WPCPM_Help_Center_Routes::ai_mentor();
ck( 'and an Administrator\'s own, as themselves', $GLOBALS['panels'][1], array( 6, false ) );

echo "\n=== The style ===\n";

$css = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/css/help-center.css' );
/** The declarations of one rule, by its exact selector. */
function rule( $css, $selector ) {
	return preg_match( '/(?:^|\}|\*\/)\s*' . preg_quote( $selector, '/' ) . '\s*\{([^}]*)\}/', $css, $m ) ? $m[1] : '';
}
$button = rule( $css, '.wpcpm-hc__button' );
ck( 'the button: a 68px Blueberry circle with no border or ring (border: 0, so the browser\'s own button border never shows as a grey rim), the floating shadow, 20px from the bottom right',
    array( has( $button, 'width: 68px;' ), has( $button, 'height: 68px;' ), has( $button, 'border-radius: 50%;' ), has( $button, 'background: var(--wpcpm-hc-primary);' ), has( $css, '--wpcpm-hc-primary: #3858e9;' ), 0 === preg_match( '/(^|[\s;])(border(?!-radius)|outline|box-shadow:[^;]*#fff)[^;]*;/', preg_replace( array( '/box-shadow: 0 4px 14px rgba\(0, 0, 0, 0.07\);/', '/(^|[\s;])border: 0;/' ), '', $button ) ), has( $button, 'box-shadow: 0 4px 14px rgba(0, 0, 0, 0.07);' ), has( $button, 'bottom: 20px;' ), has( $button, 'right: 20px;' ), has( rule( $css, '.wpcpm-hc__glyph' ), 'width: 36px;' ), has( $button, 'border: 0;' ) ),
    array_fill( 0, 11, true ) );
$pulse = rule( $css, '.wpcpm-hc.is-started:not(.is-open) .wpcpm-hc__button::before' );
ck( 'it pulses on a loop while the panel is closed, with the Student Report Card climb dot\'s timing: Blueberry halo, behind the glyph, never catching a click',
    array( has( $pulse, 'animation: wpcpm-hc-pulse 2.4s cubic-bezier(0.2, 0.6, 0.4, 1) infinite;' ), has( $pulse, 'background: var(--wpcpm-hc-primary);' ), has( $pulse, 'border-radius: 50%;' ), has( $pulse, 'inset: 0;' ), has( $pulse, 'z-index: -1;' ), has( $pulse, 'pointer-events: none;' ), has( $pulse, 'opacity: 0;' ), has( $pulse, 'border' ) && ! has( $pulse, 'border-radius' ) ),
    array( true, true, true, true, true, true, true, false ) );
ck( 'the pulse keyframes run from opacity .35 at scale 1 to opacity 0 at scale 2.6, like the climb dot',
    array( 1 === preg_match( '/@keyframes wpcpm-hc-pulse \{\s*0% \{\s*opacity: 0\.35;\s*transform: scale\(1\);\s*\}\s*70%,\s*100% \{\s*opacity: 0;\s*transform: scale\(2\.6\);/', $css ) ),
    array( true ) );
ck( 'no pulse while the panel is open, none under prefers-reduced-motion, none on the plain link, and the old three-pulse rule is gone',
    array( 1 === preg_match( '/@media \(prefers-reduced-motion: reduce\) \{\s*\.wpcpm-hc\.is-started:not\(\.is-open\) \.wpcpm-hc__button::before \{\s*animation: none;/', $css ), has( $css, '.wpcpm-hc__button--link::before' ), has( $css, 'ease-out 3;' ), has( $css, '.wpcpm-hc.is-new.is-started .wpcpm-hc__button::before' ) ),
    array( true, false, false, false ) );
ck( 'F7: nothing pulses and no label shows before the store starts: no pulse or label rule without is-started',
    array( preg_match( '/\.wpcpm-hc\.is-new (\.wpcpm-hc__button::before|\.wpcpm-hc__label)/', $css ) ), array( 0 ) );
ck( 'the label shows until the first open, then on hover and focus only',
    array( has( $css, ".wpcpm-hc.is-new.is-started .wpcpm-hc__label,\n.wpcpm-hc__button:hover + .wpcpm-hc__label,\n.wpcpm-hc__button:focus-visible + .wpcpm-hc__label {\n\topacity: 1;" ), has( rule( $css, '.wpcpm-hc__label' ), 'opacity: 0;' ) ),
    array( true, true ) );
$panel = rule( $css, '.wpcpm-hc__panel' );
ck( 'the panel: 400px wide above the button, 4px corners, the floating shadow',
    array( has( $panel, 'width: 400px;' ), has( $panel, 'bottom: 104px;' ), has( $panel, 'border-radius: 4px;' ), has( $panel, 'box-shadow: 0 4px 14px rgba(0, 0, 0, 0.07);' ) ),
    array_fill( 0, 4, true ) );
ck( 'F9: as tall as the window less the button, in dvh, with the vh line first for a browser without dvh',
    array( has( $panel, "height: calc(100vh - 124px - var(--wpcpm-hc-top));\n\theight: calc(100dvh - 124px - var(--wpcpm-hc-top));" ) ),
    array( true ) );
ck( 'E: the panel keeps one height across its views: a height, never a most the AI Mentor view shrinks it under',
    array( has( $panel, 'max-height' ), has( rule( $css, '.wpcpm-hc__mentor' ), 'flex: 1 1 auto;' ), has( rule( $css, '.wpcpm-hc__body' ), 'flex: 1 1 auto;' ) ),
    array( false, true, true ) );
ck( 'I: in the AI Mentor view the conversation scrolls and the notices, the reply box, Send, its count line and the note under it stay in view at the bottom: the view, the card and its section are columns that may shrink, the log takes what is left with no height of its own',
    array(
        has( rule( $css, '.wpcpm-hc__mentor' ), 'min-height: 0;' ),
        has( rule( $css, '.wpcpm-hc__mentor-card' ), "display: flex;\n\tflex: 1 1 auto;\n\tflex-direction: column;\n\tmin-height: 0;" ),
        has( rule( $css, '.wpcpm-hc__mentor-card .wpcpm-tutor' ), "display: flex;\n\tflex: 1 1 auto;\n\tflex-direction: column;" ) && has( rule( $css, '.wpcpm-hc__mentor-card .wpcpm-tutor' ), 'min-height: 0;' ),
        has( rule( $css, '.wpcpm-hc__mentor-card .wpcpm-tutor > *' ), 'flex: none;' ),
        has( rule( $css, '.wpcpm-hc__mentor-card .wpcpm-tutor__log' ), "flex: 1 1 auto;\n\tmax-height: none;\n\tmin-height: 80px;" ),
        strpos( $css, '.wpcpm-hc__mentor-card .wpcpm-tutor > * {' ) < strpos( $css, '.wpcpm-hc__mentor-card .wpcpm-tutor__log {' ),
        has( rule( $css, '.wpcpm-hc__mentor-card .wpcpm-tutor__memory-body' ), 'overflow-y: auto;' ),
    ),
    array_fill( 0, 7, true ) );
ck( 'A: with the WordPress toolbar on the page, the panel keeps clear of it: its top is the toolbar\'s height, 0 without it',
    array( has( rule( $css, '.wpcpm-hc' ), '--wpcpm-hc-top: 0px;' ), has( rule( $css, 'body.admin-bar .wpcpm-hc' ), '--wpcpm-hc-top: var(--wp-admin--admin-bar--height, 0px);' ) ),
    array( true, true ) );
$flat_selector = '.wpcpm-hc .wpcpm-hc__mentor-card .wpcpm-tutor.wpcpm-student__section';
$flat          = rule( $css, $flat_selector );
$flat_classes  = substr_count( $flat_selector, '.' );
ck( 'B: inside the panel the AI Mentor card is laid flat on every page: the rule outranks the theme\'s .wpc-dashboard-page .wpcpm-student__section:first-of-type (three classes) and sets padding, border, background, radius, margin and shadow to nothing',
    array( $flat_classes > 3, has( $flat, 'padding: 0;' ), has( $flat, 'border: 0;' ), has( $flat, 'background: none;' ), has( $flat, 'border-radius: 0;' ), has( $flat, 'margin: 0;' ), has( $flat, 'box-shadow: none;' ), has( $flat, 'display: flex;' ), has( $flat, 'flex-direction: column;' ), has( $flat, 'min-height: 0;' ) ),
    array_fill( 0, 10, true ) );
$send_selector = '.wpcpm-hc .wpcpm-hc__mentor-card .wpcpm-button';
$send          = rule( $css, $send_selector );
ck( 'B: the AI Mentor\'s Send button keeps the panel\'s 2px corners on every page: its rule outranks the theme\'s .wpc-dashboard-page .wpcpm-button (8px, two classes) and sets its own radius, font, padding and height',
    array( substr_count( $send_selector, '.' ) > 2, has( $send, 'border-radius: 2px;' ), has( $send, 'font-size: 14px;' ), has( $send, 'font-weight: 600;' ), has( $send, 'line-height: 20px;' ), has( $send, 'padding: 8px 16px;' ), has( $send, 'min-height: 36px;' ), '' !== rule( $css, '.wpcpm-hc .wpcpm-hc__mentor-card .wpcpm-button:hover' ) ),
    array_fill( 0, 8, true ) );
$phone = preg_match( '/@media \(max-width: 599px\) \{(.*?)\n\}/s', $css, $m ) ? $m[1] : '';
world();
$GLOBALS['uid'] = 1;
$page_b         = WPCPM_Help_Center::render_block();
ck( 'under 600px it fills the screen and the button hides while it is open',
    array( 1 === preg_match( '/\.wpcpm-hc__panel \{[^}]*left: 0;[^}]*right: 0;[^}]*width: auto;/s', $phone ), 1 === preg_match( '/\.wpcpm-hc\.is-open \.wpcpm-hc__button \{\s*display: none;/', $phone ) ),
    array( true, true ) );
ck( 'A: on a phone the panel starts below the WordPress toolbar, so Back, the title, More and Close show, and is as tall as the window less it, dvh with a vh fallback',
    array( 1 === preg_match( '/\.wpcpm-hc__panel \{[^}]*bottom: auto;[^}]*height: calc\(100vh - var\(--wpcpm-hc-top\)\);\s*height: calc\(100dvh - var\(--wpcpm-hc-top\)\);[^}]*top: var\(--wpcpm-hc-top\);/s', $phone ), 1 === preg_match( '/\.wpcpm-hc__panel \{[^}]*top: 0;/s', $phone ) ),
    array( true, false ) );
ck( 'F9: on a phone the Help Center keeps no empty strip of its own under the footer: the room at the page\'s end is measured (bin/js/help-center.js)',
    array( has( $phone, 'height: 108px;' ), has( rule( $css, '.wpcpm-hc' ), 'height: 0;' ) ), array( false, true ) );
ck( 'B: the room is measured when the store starts, as the page loads and as the window changes size',
    array( has( $page_b, ' data-wp-on-window--load="callbacks.makeRoom"' ), has( $page_b, ' data-wp-on-window--resize="callbacks.makeRoom"' ) ), array( true, true ) );
ck( 'F10: the Help Center is not printed',
    1 === preg_match( '/@media print \{\s*\.wpcpm-hc \{\s*display: none !important;\s*\}\s*\}/', $css ), true );
ck( 'focus is the 2px Blueberry ring with a 2px offset; the one shadow is DESIGN.md\'s floating shadow',
    array( has( $css, "outline: 2px solid var(--wpcpm-hc-primary);\n\toutline-offset: 2px;" ), array_values( array_diff( array_unique( preg_match_all( '/box-shadow: ([^;]+);/', $css, $all ) ? $all[1] : array() ), array( 'none' ) ) ) ),
    array( true, array( '0 4px 14px rgba(0, 0, 0, 0.07)' ) ) );

echo "\n=== The first open, noted ===\n";

world();
WPCPM_Help_Center_Routes::register();
$route = $GLOBALS['routes']['wpcpm/v1/help/seen'] ?? array();
ck( 'POST wpcpm/v1/help/seen, for a signed-in account, taking no account',
    array( $route['methods'] ?? null, $route['permission_callback'] ?? null, $route['args'] ?? null, WPCPM_Help_Center_Routes::signed_in() ),
    array( 'POST', array( 'WPCPM_Help_Center_Routes', 'signed_in' ), array(), false ) );
$GLOBALS['uid'] = 3;
ck( 'it writes wpcpm_help_seen on the account that calls it, whatever the request names, and nothing else',
    array( WPCPM_Help_Center_Routes::signed_in(), WPCPM_Help_Center_Routes::seen( new WP_REST_Request( array( 'user' => 1, 'id' => 1 ) ) ), $GLOBALS['meta_writes'] ),
    array( true, array( 'seen' => true ), array( array( 3, 'wpcpm_help_seen', 1 ) ) ) );

echo "\n=== The search: what it asks the guide index ===\n";

/** A passage as WPCPM_Guide_Search::rank() returns one. */
function passage( $n, $heading, $body, $title = 'Student guide', $url = '', $kind = 'guide', $audience = 'student' ) {
	return array( 'id' => $n, 'source' => 'page:10', 'kind' => $kind, 'audience' => $audience, 'title' => $title, 'heading' => $heading, 'url' => '' !== $url ? $url : 'https://example.test/student-guide/#p' . $n, 'body' => $body, 'score' => 10 - $n );
}

/** Search as the current account. */
function search( $q ) {
	return WPCPM_Help_Center_Routes::search( new WP_REST_Request( array( 'q' => $q ) ) );
}

world();
WPCPM_Help_Center_Routes::register();
$route = $GLOBALS['routes']['wpcpm/v1/help/search'] ?? array();
ck( 'GET wpcpm/v1/help/search, for a signed-in account, taking the words as q',
    array( $route['methods'] ?? null, $route['permission_callback'] ?? null, array_keys( $route['args'] ?? array() ), $route['args']['q']['type'] ?? null ),
    array( 'GET', array( 'WPCPM_Help_Center_Routes', 'signed_in' ), array( 'q' ), 'string' ) );
ck( 'two characters at least, six results at most, a snippet of about 160 characters, 120 searches a minute an account',
    array( WPCPM_Help_Center_Routes::MIN_CHARS, WPCPM_Help_Center_Routes::RESULTS, WPCPM_Help_Center_Routes::SNIPPET, WPCPM_Help_Center_Routes::SEARCHES ), array( 2, 6, 160, 120 ) );

$GLOBALS['uid']    = 1;
$GLOBALS['ranked'] = array();
for ( $i = 1; $i <= 8; $i++ ) {
	$GLOBALS['ranked'][] = passage( $i, 'Booking a call with your mentor > Step ' . $i, 'Pick an hour your mentor is free and book it.' );
}
$found = search( '  Booking a call  ' );
ck( 'it ranks the words over the account\'s own audiences, its own guide first, without the pages it may not read, eighteen asked so the six shown can put the sections named for the words first (D)',
    $GLOBALS['rank_asked'], array( array( array( 'Booking a call' ), array( 'public', 'student' ), 'student', 18, array( 'page:2746' ) ) ) );
ck( 'and answers six results, each with its section, its guide, its link and its snippet',
    array( count( $found['results'] ), $found['results'][0]['heading'], $found['results'][0]['guide'], $found['results'][0]['url'], $found['results'][0]['key'], $found['query'] ),
    array( 6, 'Step 1', 'Student guide', 'https://example.test/student-guide/#p1', 'r1', 'Booking a call' ) );
world();
$GLOBALS['uid']    = 3;
$GLOBALS['ranked'] = array( passage( 1, 'When a student books', 'A student books an hour.', 'Mentor guide' ) );
search( 'books' );
ck( 'a mentor\'s search reads the public pages and the Mentor guide, never the Student guide', $GLOBALS['rank_asked'][0][1], array( 'public', 'mentor' ) );
$GLOBALS['ranked'] = array( passage( 1, '', 'Text.', 'Frequently asked questions' ), passage( 2, 'Top', 'Text.', 'Mentor guide', 'javascript:alert(1)' ) );
$odd               = search( 'text' );
ck( 'a passage with no heading is named by its page; a link that is not http is dropped with its result',
    array( count( $odd['results'] ), $odd['results'][0]['heading'], $odd['results'][0]['guide'] ), array( 1, 'Frequently asked questions', 'Frequently asked questions' ) );

world();
$GLOBALS['uid'] = 1;
$short          = array( search( 'b' ), search( '  ' ), search( '' ) );
ck( 'under two characters it answers no results and asks nothing, not even the limit',
    array( array_column( $short, 'results' ), $GLOBALS['rank_asked'], $GLOBALS['claims'] ), array( array( array(), array(), array() ), array(), array() ) );
$long = search( str_repeat( 'word ', 100 ) );
ck( 'long words are cut to 200 characters before they are searched', strlen( $GLOBALS['rank_asked'][0][0][0] ), 199 );

echo "\n=== The search: 120 a minute an account ===\n";

world();
$GLOBALS['uid'] = 1;
for ( $i = 1; $i <= 120; $i++ ) {
	$last = search( 'booking' );
}
$busy = search( 'booking' );
ck( 'the 120th search in a minute is answered, the 121st is refused with 429 and a sentence that says to wait',
    array( isset( $last['results'] ), $busy instanceof WP_Error, is_wp_error( $busy ) ? $busy->get_error_code() : null, is_wp_error( $busy ) ? $busy->get_error_data() : null, is_wp_error( $busy ) ? $busy->get_error_message() : null, count( $GLOBALS['rank_asked'] ) ),
    array( true, true, 'wpcpm_help_busy', array( 'status' => 429 ), 'That is a lot of searches at once. Wait a minute, then try again.', 120 ) );
ck( 'counted by the account, in a window of a minute', array_values( array_unique( array_map( static function ( $c ) { return $c[0] . '/' . $c[1] . '/' . $c[2]; }, $GLOBALS['claims'] ) ) ), array( 'help_search:1/120/60' ) );
$GLOBALS['uid'] = 3;
ck( 'another account still searches', isset( search( 'booking' )['results'] ), true );

echo "\n=== The search never reaches the AI provider ===\n";

world();
$GLOBALS['uid']    = 1;
$GLOBALS['ranked'] = array( passage( 1, 'Booking', 'Book a call.' ) );
search( 'how do I book a call with my mentor' );
search( 'booking' );
$routes_src = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/help-center/class-wpcpm-help-center-routes.php' );
ck( 'two searches made no call to the outside world and none to the AI Mentor\'s or Need help?\'s answer code, and the route\'s code names neither',
    array( $GLOBALS['http'], $GLOBALS['ai_calls'], preg_match_all( '/wp_remote_|wp_safe_remote|Handbook_Answer|Tutor_Provider|Tutor_Chat|curl_|file_get_contents|fsockopen/', $routes_src ) ),
    array( array(), array(), 0 ) );

echo "\n=== Sections named for the words first (D) ===\n";

world();
$GLOBALS['uid']    = 1;
$GLOBALS['ranked'] = array(
	passage( 1, 'If the program has not seen you for a while', 'Book a call with your mentor to pick up again.' ),
	passage( 2, 'Group sessions', 'A call with the whole group, booked by your mentor.' ),
	passage( 3, 'Booking a call with your mentor', 'Pick an hour your mentor is free.' ),
	passage( 4, 'Calls > Booking one', 'Open My mentor.' ),
	passage( 5, 'Booking a group session', 'Ask your mentor.' ),
);
ck( 'D: "book a call" puts the sections whose heading holds its words first, then the rest in the search\'s order',
    array_column( search( 'book a call' )['results'], 'heading' ),
    array( 'Booking a call with your mentor', 'Booking one', 'If the program has not seen you for a while', 'Group sessions', 'Booking a group session' ) );
ck( 'and words that are all stop words or one letter leave the search\'s order as it is',
    array_column( search( 'a to the' )['results'], 'heading' ),
    array( 'If the program has not seen you for a while', 'Group sessions', 'Booking a call with your mentor', 'Booking one', 'Booking a group session' ) );
$GLOBALS['ranked'] = array();
for ( $i = 1; $i <= 18; $i++ ) {
	$GLOBALS['ranked'][] = passage( $i, 18 === $i ? 'Booking a call' : 'Section ' . $i, 'Text about a call.' );
}
$pool = array_column( search( 'book a call' )['results'], 'heading' );
ck( 'a section named for the words is brought up from the eighteen, and six are shown', array( count( $pool ), $pool[0], $pool[1] ), array( 6, 'Booking a call', 'Section 1' ) );

echo "\n=== The snippet ===\n";

$body = 'Your mentor sets the hours they are free in the Mentor Report Card. ' . str_repeat( 'Some words about something else entirely here. ', 6 ) . 'To book a call, pick one of those hours and add a note so they can prepare for the call. ' . str_repeat( 'More text that follows on and on. ', 5 );
$snip = WPCPM_Help_Center_Routes::snippet( $body, 'booking calls' );
$text = implode( '', array_column( $snip, 'text' ) );
$marks = array_values( array_map( static function ( $p ) { return $p['text']; }, array_filter( $snip, static function ( $p ) { return $p['mark']; } ) ) );
ck( 'it starts a little before the first word found, cut at whole words, with three dots each side it was cut',
    array( substr( $text, 0, 3 ), substr( $text, -3 ), has( $text, 'To book a call' ), mb_strlen( $text ) <= 166, mb_strlen( $text ) >= 120 ),
    array( '...', '...', true, true, true ) );
ck( 'and marks every word that matches one searched, by its stem', $marks, array( 'book', 'call', 'call' ) );
/** The words a snippet marks. */
function marked( array $parts ) {
	return array_values( array_column( array_filter( $parts, static function ( $p ) { return $p['mark']; } ), 'text' ) );
}
ck( 'C: "book a call" marks Book and call, never the word a',
    marked( WPCPM_Help_Center_Routes::snippet( 'Book a call with your mentor, and pick a time.', 'book a call' ) ), array( 'Book', 'call' ) );
ck( 'C: no stop word and no word under three letters is marked, typed or found: "on the card in" marks card alone',
    marked( WPCPM_Help_Center_Routes::snippet( 'It is on the card in the hub, on top.', 'on the card in' ) ), array( 'card' ) );
ck( 'C: a word typed in part never marks a stop word it starts',
    marked( WPCPM_Help_Center_Routes::snippet( 'Where and when to wheel it.', 'whe' ) ), array( 'wheel' ) );
ck( 'a short body is whole, with no dots', WPCPM_Help_Center_Routes::snippet( 'Pick an hour.', 'hour' ), array( array( 'text' => 'Pick an ', 'mark' => false ), array( 'text' => 'hour', 'mark' => true ), array( 'text' => '.', 'mark' => false ) ) );
ck( 'a body with no word searched starts at its start', WPCPM_Help_Center_Routes::snippet( 'Nothing here matches.', 'booking' ), array( array( 'text' => 'Nothing here matches.', 'mark' => false ) ) );
ck( 'a word typed in part marks the words it starts, from three letters', array_column( array_filter( WPCPM_Help_Center_Routes::snippet( 'Availability and the available hours.', 'avail' ), static function ( $p ) { return $p['mark']; } ), 'text' ), array( 'Availability', 'available' ) );
ck( 'markup and spaces in the body come out as plain text on one line', WPCPM_Help_Center_Routes::snippet( "<b>Bold</b>\n\n  hours", 'hours' ), array( array( 'text' => 'Bold ', 'mark' => false ), array( 'text' => 'hours', 'mark' => true ) ) );

echo "\n=== Loaded by the plugin, and forgotten at uninstall ===\n";

$main      = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'wpcredits-program-manager.php' );
$uninstall = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'uninstall.php' );
ck( 'the plugin loads the three classes and boots the Help Center whether or not Need help? is on',
    array( has( $main, "require_once WPCPM_PLUGIN_DIR . 'includes/help-center/class-wpcpm-help-center-content.php';" ), has( $main, "require_once WPCPM_PLUGIN_DIR . 'includes/help-center/class-wpcpm-help-center-routes.php';" ), has( $main, "require_once WPCPM_PLUGIN_DIR . 'includes/help-center/class-wpcpm-help-center.php';" ), has( $main, "\tWPCPM_Help_Center::init();" ), has( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-handbook.php' ), 'WPCPM_Help_Center' ) ),
    array( true, true, true, true, false ) );
ck( 'uninstall deletes every account\'s wpcpm_help_seen', array( has( $uninstall, "delete_metadata( 'user', 0, WPCPM_Help_Center_Routes::META_SEEN, '', true );" ), WPCPM_Help_Center_Routes::META_SEEN ), array( true, 'wpcpm_help_seen' ) );

echo "\n=== The store, run by node ===\n";

$store = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/js/help-center.js' );
ck( 'the store is a module that imports the Interactivity API, builds no markup from a string and loads nothing else',
    array( 1 === preg_match( "#^import \\{ [a-zA-Z, ]+ \\} from '@wordpress/interactivity';$#m", $store ), substr_count( $store, 'import ' ), preg_match( '/innerHTML|outerHTML|insertAdjacentHTML|document\\.write|eval\\(/', $store ) ),
    array( true, 1, 0 ) );

world();
$GLOBALS['uid'] = 1;
$node           = trim( (string) shell_exec( 'command -v node 2>/dev/null' ) );

if ( '' === $node ) {
	echo "skip the store was not run: node is not on the path\n";
} else {
	$process = proc_open(
		escapeshellarg( $node ) . ' ' . escapeshellarg( WPCPM_PLUGIN_DIR . 'bin/js/help-center.js' ) . ' ' . escapeshellarg( WPCPM_PLUGIN_DIR . 'assets/js/help-center.js' ) . ' 2>&1',
		array( 0 => array( 'pipe', 'r' ), 1 => array( 'pipe', 'w' ) ),
		$pipes
	);

	fwrite( $pipes[0], (string) json_encode( array( 'state' => WPCPM_Help_Center::state( holds( 1 ), false ) ) ) );
	fclose( $pipes[0] );

	$out = explode( "\n", rtrim( (string) stream_get_contents( $pipes[1] ) ) );

	fclose( $pipes[1] );

	$status  = proc_close( $process );
	$ran     = 0;
	$differ  = 0;
	$summary = null;

	foreach ( $out as $line ) {
		if ( 0 === strpos( $line, 'ok   ' ) ) {
			++$ran;
			++$total;
			echo $line . "\n";
		} elseif ( 0 === strpos( $line, 'FAIL ' ) ) {
			++$ran;
			++$total;
			++$differ;
			++$fails;
			echo $line . "\n";
		} elseif ( 0 === strpos( $line, '       ' ) ) {
			echo $line . "\n";
		} elseif ( '' !== trim( $line ) ) {
			if ( preg_match( '/^(\d+) scenarios, (\d+) differ$/', trim( $line ), $counts ) ) {
				$summary = array( (int) $counts[1], (int) $counts[2] );
			}

			echo '     ' . $line . "\n";
		}
	}

	ck( 'the store ran scenarios', $ran > 0, true );
	ck( 'and its own summary counts the scenarios and the failures shown above', $summary, array( $ran, $differ ) );
	ck( 'and node ended with a status of 0, or of 1 when a scenario differed', $status, $differ ? 1 : 0 );
}

echo "\n" . ( $fails ? "$fails FAILURE(S)" : 'ALL PASS' ) . " ($total checks)\n";

exit( $fails ? 1 : 0 );
