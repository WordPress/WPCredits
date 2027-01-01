<?php
/**
 * What a student, a mentor and an Administrator get from the Help Center, Need help? and the AI Mentor is the
 * same, byte for byte, as before their settings moved from wp-admin to the Settings page of the Administrator
 * Dashboard.
 *
 * The real classes draw every part for each of the three, over stand-ins of WordPress, the SQLite database and the
 * AI Client; no network. Each drawing's md5 is compared with the one recorded at 447a37c6, the commit the move was
 * cut from, but for an Administrator's Resources, recorded again when they stopped leading to wp-admin's Overview and
 * Tools, and for Need help? and its panel, recorded again when the line on where a question goes moved above the box.
 * To see what differs, name a folder and compare it with the same run at that commit:
 *
 *   WPCPM_BYTES_DIR=/a/folder php bin/test-help-same-bytes.php
 *
 * Run from the plugin root:  php bin/test-help-same-bytes.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WEEK_IN_SECONDS', 604800 );
define( 'MONTH_IN_SECONDS', 2592000 );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'OBJECT', 'OBJECT' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/wp-content/plugins/wpcredits-program-manager/' );
define( 'WPCPM_VERSION', 'test' );

require_once __DIR__ . '/stubs/help-site.php';

$GLOBALS['wpdb'] = new WPCPM_Test_Wpdb();
$GLOBALS['wpdb']->create_guide_tables();
$GLOBALS['wpdb']->create_tutor_turns();
$GLOBALS['wpdb']->create_tutor_memory();
$GLOBALS['http'] = array();

/* ---- The neighbors the three parts ask, as small as they can be ---- */

class WPCPM_Students_Sync {
	const META_RECORD_ID = 'wpcpm_student_record', META_PROGRAM = 'wpcpm_student_program', META_INSTITUTION = 'wpcpm_student_institution';
	public static function get_mentor( $id ) { return 1 === (int) $id ? array( 'name' => 'Rowan Example', 'username' => 'rowanexample' ) : array(); }
	public static function row( ...$args ) { return array(); }
}
class WPCPM_Mentors_Sync {
	public static function __callStatic( $name, $args ) { return array(); }
}
class WPCPM_Students_Dashboard {
	const VIEW_MENTOR = 'mentor', VIEW_AI_MENTOR = 'ai-mentor', ARG_STUDENT = 'wpcpm_student';
	public static function view_url( $view = 'overview', $student = 0, array $args = array() ) { return home_url( 'student-report-card/?wpcpm_view=' . $view . ( $student ? '&wpcpm_student=' . (int) $student : '' ) ); }
	public static function card_gate( $gate, $user ) { return in_array( 'wpcpm_student', (array) $user->roles, true ); }
	public static function page_url( ...$args ) { return home_url( 'student-report-card/' ); }
	public static function get_page_url( ...$args ) { return home_url( 'student-report-card/' ); }
}
class WPCPM_Mentors_Dashboard {
	public static function mentor_gate( $gate, $user ) { return in_array( 'wpcpm_mentor', (array) $user->roles, true ); }
	public static function is_active_mentor( $user ) { return self::mentor_gate( 'M1', $user ); }
}
// Whom the links are for: none of the three drawn acts for a school or a sponsor.
class WPCPM_Institution_Members {
	public static function is_member( $user = null ) { return false; }
}
class WPCPM_Sponsor_Members {
	public static function is_member( $user = null ) { return false; }
}
class WPCPM_Mentor_Calls {
	public static function student_record( $id ) { return 1 === (int) $id ? 'rec0000000000000A' : ''; }
	public static function __callStatic( $name, $args ) { return ''; }
}
class WPCPM_People { public static function on_site() { return true; } }
class WPCPM_Enrollments {
	public static function find_by_key( $key, $removed = false ) { return 'rec0000000000000A' === $key ? 7 : 0; }
	public static function by_person( $id, $fresh = false ) { return 1 === (int) $id ? array( 7 ) : array(); }
}
class WPCPM_Student_Questions {
	const NOTE_MAX = 600, ERROR_SHORT = 'short', ERROR_NO_RECORD = 'no_record', ERROR_NO_MENTOR = 'no_mentor', ERROR_MENTOR_GONE = 'gone', ERROR_PAST = 'past';
	public static function switched_on() { return (bool) WPCPM_Settings::get_value( 'handbook_to_mentors', false ); }
	public static function mentor_of( $id ) { return self::switched_on() && 1 === (int) $id ? array( 'student' => get_userdata( $id ) ) : new WP_Error( self::switched_on() ? self::ERROR_NO_MENTOR : 'wpcpm_send_off' ); }
	public static function clean_question( $q ) { return trim( (string) $q ); }
}
class WPCPM_Updates { public static function posts( $max = 5, $audience = '' ) { return array(); } public static function render_column( ...$args ) { return ''; } }
class WPCPM_Content_Access {
	// Each guide is read by its own people, and every guide by the Administrator, as the levels of the pages say.
	public static function can_view( $page, $user = null ) {
		$id = $user instanceof WP_User ? $user->ID : (int) ( null === $user ? $GLOBALS['uid'] : $user );
		return 3 === $id || 806 === $page->ID || array( 1 => 801, 2 => 802 )[ $id ] === $page->ID;
	}
	public static function __callStatic( $name, $args ) { return array(); }
}
class WPCPM_Administrators_Dashboard { public static function view_url( $view = 'overview' ) { return home_url( 'administrator-dashboard/' . ( 'overview' === $view ? '' : '?wpcpm_view=' . $view ) ); } public static function __callStatic( $name, $args ) { return ''; } }
class WPCPM_Settings_View {
	const VIEW = 'settings';
	public static function url() { return home_url( 'administrator-dashboard/?wpcpm_view=settings' ); }
	public static function on_dashboard() { return true; }
}
class WPCPM_Institution_Audit { public static function __callStatic( $name, $args ) { return array(); } }
class WPCPM_Mail_Log { public static function __callStatic( $name, $args ) { return null; } }
class WPCPM_Admin { const MENU_SLUG = 'wpcpm', PAGE_TOOLS = 'wpcpm-tools', TOOLS_SLUG = 'wpcpm-tools', PAGE_SETTINGS = 'wpcpm-settings', SETTINGS_SLUG = 'wpcpm-settings'; public static function __callStatic( $name, $args ) { return admin_url( 'admin.php?page=wpcpm' ); } }

foreach ( array(
	'class-wpcpm-roles', 'class-wpcpm-settings', 'class-wpcpm-resources', 'class-wpcpm-notices', 'class-wpcpm-request', 'class-wpcpm-flash', 'class-wpcpm-lock', 'class-wpcpm-icons', 'class-wpcpm-ui', 'class-wpcpm-ceiling',
	'tools/class-wpcpm-guide-text', 'tools/class-wpcpm-guide-index', 'tools/class-wpcpm-guide-search', 'tools/class-wpcpm-guide-sources', 'tools/class-wpcpm-ai-call',
	'tools/class-wpcpm-answer-links', 'tools/class-wpcpm-handbook-answer', 'tools/class-wpcpm-waiting', 'tools/class-wpcpm-handbook-assistant', 'modules/class-wpcpm-tutor-store', 'modules/class-wpcpm-tutor', 'modules/class-wpcpm-tutor-memory',
	'modules/class-wpcpm-tutor-card', 'tools/class-wpcpm-tool', 'tools/class-wpcpm-handbook', 'modules/class-wpcpm-help-settings', 'help-center/class-wpcpm-help-center-content', 'help-center/class-wpcpm-help-center-routes',
	'help-center/class-wpcpm-help-center',
) as $file ) {
	require WPCPM_PLUGIN_DIR . 'includes/' . $file . '.php';
}

WPCPM_Ceiling::for_tests( static function () { return 1795000000; } );

/* ---- The site: three people, the guides indexed, a provider that answers ---- */

$GLOBALS['users'] = array(
	1 => new WP_User( 1, 'student', array( 'wpcpm_student' ) ),
	2 => new WP_User( 2, 'mentor', array( 'wpcpm_mentor' ) ),
	3 => new WP_User( 3, 'administrator', array( 'administrator' ) ),
);
$GLOBALS['umeta'][1]['wpcpm_student_record'] = 'rec0000000000000A';

foreach ( array( 'student-guide' => 801, 'mentor-guide' => 802, 'administrator-guide' => 805, 'institution-guide' => 803, 'sponsor-guide' => 804, 'faq' => 806 ) as $path => $id ) {
	$GLOBALS['pages'][ $path ] = new WP_Post( $id );
}

foreach ( array( 'student' => 801, 'mentor' => 802, 'administrator' => 805 ) as $audience => $id ) {
	WPCPM_Guide_Index::write(
		'page:' . $id,
		array( 'kind' => 'guide', 'audience' => $audience, 'post_id' => $id, 'title' => ucfirst( $audience ) . ' guide', 'url' => home_url( $audience . '-guide/' ), 'modified' => '2026-11-19 00:00:00' ),
		array(
			array( 'heading' => 'Weekly report', 'anchor' => 'weekly-report', 'body' => 'Send the weekly report every Friday, the ' . $audience . ' way.' ),
			array( 'heading' => 'Calls', 'anchor' => 'calls', 'body' => 'Book a call once a week.' ),
		)
	);
}

$GLOBALS['ai_providers'] = array( 'google' => array( 'models' => array( 'gemini-helium', 'gemini-pro-latest' ) ) );
$GLOBALS['connectors']   = array( 'google' => array( 'name' => 'Google', 'type' => 'ai_provider', 'authentication' => array( 'method' => 'api_key', 'setting_name' => 'connectors_ai_google_api_key' ) ) );
$GLOBALS['opts']['connectors_ai_google_api_key'] = 'example-key-never-drawn';

$fail = 0;
function ck( $label, $actual, $expected ) {
	global $fail;
	if ( $actual === $expected ) { echo "ok   $label\n"; return; }
	++$fail;
	echo "FAIL $label\n       expected: " . var_export( $expected, true ) . "\n       actual:   " . var_export( $actual, true ) . "\n";
}

/** What a callback returns or prints, with everything it enqueued, as one text. */
function drawn( callable $draw ) {
	$GLOBALS['assets'] = array();
	$GLOBALS['istate'] = array();
	$GLOBALS['sent']   = array();
	ob_start();
	$value = $draw();
	$echo  = (string) ob_get_clean();

	return var_export( array( $value instanceof WP_REST_Response ? $value->get_data() : $value, $echo, $GLOBALS['assets'], $GLOBALS['istate'], $GLOBALS['sent'] ), true );
}

/** Every part one person gets, by name. */
function parts( $id ) {
	$user            = $GLOBALS['users'][ $id ];
	$GLOBALS['uid']  = $id;
	$words           = json_encode( array( 'language' => 'English', 'words' => array( 'weekly', 'report' ) ) );
	$answer          = json_encode( array( 'answer' => 'Send it on **Friday**.', 'cited' => array( 1 ), 'found' => true ) );
	$out             = array();
	$_GET            = array();
	$_REQUEST        = array();

	WPCPM_Help_Center::for_tests();
	WPCPM_AI_Call::check();

	$out['help center']   = drawn( static function () { return WPCPM_Help_Center::render_block(); } );
	$out['what it holds'] = drawn( static function () use ( $user ) { return WPCPM_Help_Center_Content::for_user( $user ); } );
	$out['its assets']    = drawn( static function () { WPCPM_Help_Center::for_tests(); WPCPM_Help_Center::enqueue(); } );
	$out['its footer']    = drawn( static function () { WPCPM_Help_Center::print_footer(); } );
	$out['need help']     = drawn( static function () { return WPCPM_Handbook_Assistant::render(); } );
	$out['the panel']     = drawn( static function () { WPCPM_Handbook_Assistant::render_panel(); WPCPM_Handbook_Assistant::enqueue(); } );

	foreach ( array( 'student', 'mentor', 'administrator' ) as $audience ) {
		$out[ 'resources ' . $audience ] = drawn( static function () use ( $audience ) { return WPCPM_Handbook_Assistant::render_resources( $audience ); } );
	}

	$GLOBALS['replies'] = array( $words, $answer );
	$out['an answer']   = drawn( static function () { return WPCPM_Handbook_Assistant::rest_ask( new WP_REST_Request( array( 'question' => 'When is the weekly report due?' ) ) ); } );
	$GLOBALS['replies'] = array();

	$out['a message to the ai mentor'] = drawn( static function () {
		$may = WPCPM_Tutor::rest_permission();

		return true === $may ? WPCPM_Tutor::rest_turn( new WP_REST_Request( array( 'message' => 'When is the weekly report due?' ) ) ) : array( $may->get_error_code(), $may->get_error_message() );
	} );

	foreach ( array( 'own card' => $user, 'student card' => $GLOBALS['users'][1] ) as $name => $student ) {
		$out[ 'ai mentor, ' . $name ] = drawn( static function () use ( $student, $user, $id ) { return WPCPM_Tutor::render_card( $student, $user, 3 === $id ); } );
	}

	$out['may use'] = var_export(
		array(
			WPCPM_Handbook_Assistant::user_can_ask( $user ),
			WPCPM_Handbook_Assistant::is_available(),
			WPCPM_Tutor::may_offer( $user ),
			is_wp_error( WPCPM_Tutor::may_chat( $user ) ) ? WPCPM_Tutor::may_chat( $user )->get_error_code() : true,
			WPCPM_Tutor::turns_a_day(),
			WPCPM_Tutor::persona(),
		),
		true
	);

	return $out;
}

/* ---- The settings as the live site has them, and three other states ---- */

$states = array(
	'on for the program' => array( 'handbook_enabled' => true, 'handbook_access' => 'program', 'handbook_to_mentors' => true, 'tutor_open' => 'students', 'tutor_memory' => true ),
	'the first settings' => array( 'handbook_enabled' => true ),
	'a list of accounts' => array( 'handbook_enabled' => true, 'handbook_access' => 'any', 'handbook_limit' => 5, 'tutor_open' => 'listed', 'tutor_accounts' => 'student', 'tutor_turns' => 7, 'tutor_memory' => false ),
	'switched off'       => array( 'handbook_enabled' => false, 'handbook_access' => 'program' ),
);

$got    = array();
$booted = new ReflectionProperty( 'WPCPM_Tutor', 'booted' );

if ( PHP_VERSION_ID < 80100 ) {
	$booted->setAccessible( true );
}

foreach ( $states as $state => $changes ) {
	update_option( WPCPM_Settings::OPT_NAME, array_merge( WPCPM_Settings::defaults(), $changes ) );

	// A new request: the tool starts what its settings switch on, the AI Mentor among it.
	$booted->setValue( null, false );
	( new WPCPM_Handbook() )->boot();

	foreach ( array( 1 => 'a student', 2 => 'a mentor', 3 => 'an Administrator' ) as $id => $who ) {
		foreach ( parts( $id ) as $part => $text ) {
			$got[ $state ][ $who ][ $part ] = $text;
		}
	}
}

$dir = (string) getenv( 'WPCPM_BYTES_DIR' );

if ( '' !== $dir && is_dir( $dir ) ) {
	foreach ( $got as $state => $people ) {
		foreach ( $people as $who => $parts ) {
			foreach ( $parts as $part => $text ) {
				file_put_contents( $dir . '/' . sanitize_key( str_replace( ' ', '-', $state . '--' . $who . '--' . $part ) ) . '.txt', $text );
			}
		}
	}
}

/* ---- Before and after ---- */

$now = array();

foreach ( $got as $state => $people ) {
	foreach ( $people as $who => $parts ) {
		$now[ $state ][ $who ] = array_map( 'md5', $parts );
	}
}

$file = __DIR__ . '/fixtures/help-same-bytes.json';

// Written once, at the commit the move was cut from; a later change of what people get records it again on purpose.
if ( in_array( '--record', $argv, true ) ) {
	file_put_contents( $file, json_encode( $now, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n" );
	echo "recorded\n";
	exit( 0 );
}

$before = json_decode( (string) file_get_contents( $file ), true );

echo "=== The same bytes for a student, a mentor and an Administrator ===\n";

foreach ( $now as $state => $people ) {
	foreach ( $people as $who => $parts ) {
		$recorded = (array) ( $before[ $state ][ $who ] ?? array() );

		ck( "$state: $who gets the " . count( $parts ) . ' parts as before', array( array_keys( $parts ), array_keys( array_diff_assoc( $parts, $recorded ) ) ), array( array_keys( $recorded ), array() ) );
	}
}

// The comparison has something to compare: each person's parts differ from the others', the AI Mentor and an answer are
// drawn, switched off draws neither, and no key is in any of them.
$on  = $got['on for the program'];
$off = $got['switched off'];

ck( 'the three get different Help Centers', count( array_unique( array( $now['on for the program']['a student']['help center'], $now['on for the program']['a mentor']['help center'], $now['on for the program']['an Administrator']['help center'] ) ) ), 3 );
ck( 'a student and an Administrator get the AI Mentor, a mentor does not',
    array( strpos( $on['a student']['ai mentor, own card'], 'data-wpcpm-tutor-form' ) > 0, strpos( $on['an Administrator']['ai mentor, student card'], 'data-wpcpm-tutor-form' ) > 0, strpos( $on['a mentor']['ai mentor, own card'], 'data-wpcpm-tutor-form' ) > 0 ),
    array( true, true, false ) );
ck( 'a question is answered and a message replied to',
    array( strpos( $on['a student']['an answer'], '<strong>Friday</strong>' ) > 0, strpos( $on['a student']['a message to the ai mentor'], "'text' => 'Send it on Friday.'" ) > 0 ), array( true, true ) );
ck( 'switched off, nobody gets the panel or the AI Mentor',
    array( strpos( $off['a student']['the panel'], 'wpcpm-hb-panel' ), strpos( $off['an Administrator']['ai mentor, own card'], 'data-wpcpm-tutor-form' ) ), array( false, false ) );
ck( 'the provider\'s key is in none of them, and the suite reached no network', array( strpos( serialize( $got ), 'example-key-never-drawn' ), $GLOBALS['http'] ), array( false, array() ) );

echo 0 === $fail ? "\nALL PASS\n" : "\n$fail FAILURE(S)\n";
exit( 0 === $fail ? 0 : 1 );
