<?php
/**
 * Tools and resources (1.123.149): the rows each role gets, in order, with everything there and with everything gone;
 * the three places that take them, the page, the Help Center's More resources and the menu's Help; and what an
 * Administrator hides or adds.
 *
 *   php bin/test-resources.php
 *
 * Loads the real WPCPM_Resources, its store, the Help Center's content, WPCPM_Notices (who a person is), the frame, the
 * icons and the shared parts, with stand-ins for WordPress and for the classes that know the guides, the start pages, the
 * updates, the people's record and the schools' agreements.
 *
 * @package WPCreditsProgramManager
 */

// phpcs:disable -- A test harness: stand-ins for WordPress and the plugin, defined in this file.

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.org/wp-content/plugins/wpcredits-program-manager/' );
define( 'WPCPM_VERSION', '9.9.9' );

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
	public $roles;

	public function __construct( $id = 0, array $roles = array() ) {
		$this->ID    = (int) $id;
		$this->roles = $roles;
	}

	public function exists() {
		return $this->ID > 0;
	}
}

class WP_Post {
	public $ID;
	public $post_status;
	public $post_password = '';

	public function __construct( $id, $status = 'publish' ) {
		$this->ID          = $id;
		$this->post_status = $status;
	}
}

function __( $text, $domain = null ) { $GLOBALS['domains'][] = $domain; return $text; }
function esc_html__( $text, $domain = null ) { return esc_html( __( $text, $domain ) ); }
function esc_attr__( $text, $domain = null ) { return esc_attr( __( $text, $domain ) ); }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function esc_url( $url ) { return str_replace( '&', '&#038;', (string) $url ); }
function esc_url_raw( $url ) { return (string) $url; }
function sanitize_text_field( $text ) { return trim( preg_replace( '/\s+/', ' ', strip_tags( (string) $text ) ) ); }
function sanitize_key( $key ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) ); }
function apply_filters( $hook, $value ) { return $value; }
function add_action( $hook, $callback, $priority = 10, $args = 1 ) { $GLOBALS['actions'][ $hook ] = $callback; }
function is_admin() { return false; }
function get_current_user_id() { return (int) $GLOBALS['uid']; }
function wp_get_current_user() { return $GLOBALS['users'][ $GLOBALS['uid'] ] ?? new WP_User(); }
function user_can( $user, $cap ) { return in_array( $user instanceof WP_User ? $user->ID : (int) $user, $GLOBALS['managers'], true ); }
function current_user_can( $cap ) { return user_can( get_current_user_id(), $cap ); }
function wp_style_is( $handle, $list = 'enqueued' ) { return in_array( $handle, $GLOBALS['styles'] ?? array(), true ); }
function wp_register_style( $handle, $src = '', $deps = array(), $ver = false ) { $GLOBALS['styles'][] = $handle; $GLOBALS['sheets'][ $handle ] = $src; }
function wp_enqueue_style( $handle ) { $GLOBALS['queued'][ $handle ] = true; }
function get_page_by_path( $path ) { return $GLOBALS['pages'][ $path ] ?? null; }
function home_url( $path = '' ) { return 'https://example.org/' . ltrim( (string) $path, '/' ); }
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
function get_permalink( $post ) { return $GLOBALS['permalinks'][ $post instanceof WP_Post ? $post->ID : (int) $post ] ?? home_url( '?p=' . ( $post instanceof WP_Post ? $post->ID : (int) $post ) ); }
function get_option( $name, $fallback = false ) { return $GLOBALS['opts'][ $name ] ?? $fallback; }
function add_query_arg( $args, $url ) {
	list( $base, $hash ) = array_pad( explode( '#', $url, 2 ), 2, '' );
	foreach ( $args as $name => $value ) {
		$base .= ( false === strpos( $base, '?' ) ? '?' : '&' ) . $name . '=' . $value;
	}
	return $base . ( '' !== $hash ? '#' . $hash : '' );
}

/* ---- The plugin's classes the rows ask ---- */

class WPCPM_Request {
	public static function key( $name ) {
		return sanitize_key( $GLOBALS['asked'][ $name ] ?? '' );
	}
}

class WPCPM_Roles {
	const ROLE_STUDENT     = 'wpcpm_student';
	const ROLE_MENTOR      = 'wpcpm_mentor';
	const ROLE_INSTITUTION = 'wpcpm_institution';
	const ROLE_SPONSOR     = 'wpcpm_sponsor';
	const CAP_MANAGE       = 'wpcpm_manage_program';

	public static function resolve_user( $user = null ) {
		return $user instanceof WP_User ? $user : wp_get_current_user();
	}

	public static function user_has_role( $user, $role ) {
		return in_array( $role, (array) $user->roles, true );
	}
}

/* Who a person is, as the program's own record says: the classes WPCPM_Notices::applies_to() and the links ask. */

class WPCPM_Sponsor_Members {
	public static function is_member( $user = null ) {
		return in_array( $user->ID, $GLOBALS['sponsoring'], true );
	}
}

class WPCPM_Students_Dashboard {
	public static function card_gate( $gate, $user = null ) {
		return in_array( $user->ID, $GLOBALS['cards'], true );
	}
}

/** A mentor whose mentoring ended keeps the mark that names the record: `mentor_gate()` alone may still say yes. */
class WPCPM_Mentors_Dashboard {
	public static function mentor_gate( $gate, $user = null ) {
		return self::is_active_mentor( $user ) || in_array( $user->ID, $GLOBALS['ended'], true );
	}

	public static function is_active_mentor( $user = null ) {
		return in_array( $user->ID, $GLOBALS['mentoring'], true );
	}
}

class WPCPM_Institution_Members {
	public static function institution_of( $user = null ) {
		return $GLOBALS['schools'][ $user->ID ] ?? '';
	}

	public static function is_member( $user = null ) {
		return '' !== self::institution_of( $user );
	}
}

class WPCPM_Institution_Agreement {
	public static function is_settled( $record ) {
		return in_array( $record, $GLOBALS['accepted'], true );
	}
}

/** The guides as the real class hands them: at this site's page while it is published, at the handbook's until then. */
class WPCPM_Handbook_Assistant {
	const PROGRAM = 'https://wordpress.slack.com/archives/C0PROGRAM';
	const MENTORS = 'https://wordpress.slack.com/archives/C0MENTORS';

	public static function user_can_ask( $user = null ) {
		return false;
	}

	public static function guides() {
		$chat = 'Ask in the WordPress Credits Slack channel';
		$url  = static function ( $path, $handbook ) {
			$page = get_page_by_path( $path );

			return $page instanceof WP_Post && 'publish' === $page->post_status ? get_permalink( $page ) : 'https://make.wordpress.org/community/handbook/education/credits/' . $handbook;
		};

		if ( ! empty( $GLOBALS['no_guides'] ) ) {
			return array();
		}

		return array(
			'student'       => array( 'label' => 'Student guide', 'url' => $url( 'student-guide', 'student-guide/' ), 'slack' => self::PROGRAM, 'chat' => $chat ),
			'mentor'        => array( 'label' => 'Mentor guide', 'url' => $url( 'mentor-guide', 'mentor-guide/' ), 'slack' => self::MENTORS, 'chat' => 'Ask in the mentors Slack channel' ),
			'institution'   => array( 'label' => 'Institution guide', 'url' => $url( 'institution-guide', 'institutions/' ), 'slack' => self::PROGRAM, 'chat' => $chat ),
			'administrator' => array( 'label' => 'WordPress Credits handbook', 'url' => 'https://make.wordpress.org/community/handbook/education/credits/', 'slack' => self::PROGRAM, 'chat' => $chat ),
			'sponsor'       => array( 'label' => 'Sponsor guide', 'url' => $url( 'sponsor-guide', 'sponsor-guide/' ), 'slack' => self::PROGRAM, 'chat' => $chat ),
		);
	}
}

class WPCPM_Guide_Sources {
	public static function audiences_for( $user = null ) {
		return $GLOBALS['reads'][ $user->ID ] ?? array( 'public' );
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

class WPCPM_Updates {
	public static function posts( $max = 5, $audience = '' ) {
		$GLOBALS['updates_asked'][] = $audience;

		return isset( $GLOBALS['updates'][ $audience ] ) ? array( $GLOBALS['updates'][ $audience ] ) : array();
	}
}

class WPCPM_Start_Pages {
	public static function start_url() {
		return $GLOBALS['start_url'];
	}

	public static function matcher_url() {
		return $GLOBALS['matcher_url'];
	}
}

require WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-icons.php';
require WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ui.php';
require WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboard-frame.php';
require WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-notices.php';
require WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-resources-store.php';
require WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-resources.php';
require WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-tools-page.php';
require WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-playground-page.php';
require WPCPM_PLUGIN_DIR . 'includes/help-center/class-wpcpm-help-center-content.php';

/* ---- The world ---- */

/** Everything there is: every guide's page, the FAQ, Start here, the Team Matcher and an update for each role. */
function world() {
	$GLOBALS['opts']          = array();
	$GLOBALS['uid']           = 0;
	$GLOBALS['managers']      = array( 6, 9 );
	$GLOBALS['users']         = array(
		1 => new WP_User( 1, array( 'wpcpm_student' ) ),
		3 => new WP_User( 3, array( 'wpcpm_mentor' ) ),
		4 => new WP_User( 4, array( 'wpcpm_institution' ) ),
		5 => new WP_User( 5, array( 'wpcpm_sponsor' ) ),
		6 => new WP_User( 6, array( 'administrator' ) ),
		7 => new WP_User( 7, array( 'subscriber' ) ),
		8 => new WP_User( 8, array( 'wpcpm_mentor', 'wpcpm_student' ) ),
		// An Administrator who mentors holds no Mentor role: the program never gives an Administrator one.
		9 => new WP_User( 9, array( 'administrator' ) ),
		// Their mentoring ended and the role was left on the account.
		10 => new WP_User( 10, array( 'wpcpm_mentor' ) ),
		// The Representative and a tutor of a school whose agreement is not accepted yet, and a tutor of one whose is.
		11 => new WP_User( 11, array( 'wpcpm_institution' ) ),
		12 => new WP_User( 12, array( 'wpcpm_institution' ) ),
		13 => new WP_User( 13, array( 'wpcpm_institution' ) ),
		// A mentor who is the Representative of that first school too.
		14 => new WP_User( 14, array( 'wpcpm_mentor', 'wpcpm_institution' ) ),
		// Acted for a school once; the role was left on the account.
		15 => new WP_User( 15, array( 'wpcpm_institution' ) ),
		// No role in the program, and yet the Student guide opens for them.
		16 => new WP_User( 16, array( 'subscriber' ) ),
		// Acted for a sponsor once, with the role left on the account; and somebody who acts for one without the role.
		17 => new WP_User( 17, array( 'wpcpm_sponsor' ) ),
		18 => new WP_User( 18, array( 'subscriber' ) ),
	);
	$GLOBALS['sponsoring']    = array( 5, 18 );
	$GLOBALS['cards']         = array( 1, 8 );
	$GLOBALS['mentoring']     = array( 3, 8, 9, 14 );
	$GLOBALS['ended']         = array( 10 );
	$GLOBALS['schools']       = array( 4 => 'recAccepted', 13 => 'recAccepted', 11 => 'recNotYet', 12 => 'recNotYet', 14 => 'recNotYet' );
	$GLOBALS['accepted']      = array( 'recAccepted' );
	$GLOBALS['reads']         = array(
		1 => array( 'public', 'student' ),
		3 => array( 'public', 'mentor' ),
		4 => array( 'public', 'institution' ),
		5 => array( 'public', 'sponsor' ),
		6 => array( 'public', 'student', 'mentor', 'institution', 'sponsor', 'administrator' ),
		8 => array( 'public', 'student', 'mentor' ),
		9 => array( 'public', 'student', 'mentor', 'institution', 'sponsor', 'administrator' ),
		10 => array( 'public', 'mentor' ),
		11 => array( 'public', 'institution' ),
		12 => array( 'public', 'institution' ),
		13 => array( 'public', 'institution' ),
		14 => array( 'public', 'mentor', 'institution' ),
		15 => array( 'public', 'institution' ),
		16 => array( 'public', 'student' ),
		17 => array( 'public', 'sponsor' ),
		18 => array( 'public', 'sponsor' ),
	);
	$GLOBALS['pages']         = array(
		'student-guide'       => new WP_Post( 801 ),
		'mentor-guide'        => new WP_Post( 802 ),
		'institution-guide'   => new WP_Post( 803 ),
		'sponsor-guide'       => new WP_Post( 804 ),
		'administrator-guide' => new WP_Post( 805 ),
		'faq'                 => new WP_Post( 806 ),
	);
	$GLOBALS['permalinks']    = array(
		801 => 'https://example.org/student-guide/',
		802 => 'https://example.org/mentor-guide/',
		803 => 'https://example.org/institution-guide/',
		804 => 'https://example.org/sponsor-guide/',
		805 => 'https://example.org/administrator-guide/',
		806 => 'https://example.org/faq/',
		901 => 'https://example.org/news-for-students/',
		902 => 'https://example.org/news-for-mentors/',
		903 => 'https://example.org/news-for-institutions/',
		904 => 'https://example.org/news-for-sponsors/',
		905 => 'https://example.org/news-for-administrators/',
	);
	$GLOBALS['updates']       = array(
		'student'       => new WP_Post( 901 ),
		'mentor'        => new WP_Post( 902 ),
		'institution'   => new WP_Post( 903 ),
		'sponsor'       => new WP_Post( 904 ),
		'administrator' => new WP_Post( 905 ),
	);
	$GLOBALS['start_url']     = 'https://example.org/start-here/';
	$GLOBALS['matcher_url']   = 'https://example.org/team-matcher/';
	$GLOBALS['no_guides']     = false;
	$GLOBALS['faq_closed']    = false;
	$GLOBALS['updates_asked'] = array();
}

/** Nothing there but the program itself: no page published, no update, no Start here and no Team Matcher. */
function bare() {
	world();
	$GLOBALS['pages']       = array();
	$GLOBALS['updates']     = array();
	$GLOBALS['start_url']   = '';
	$GLOBALS['matcher_url'] = '';
}

/** The tools every role has, in their order. */
const TOOLS = array(
	'tools: WordPress Playground > https://playground.wordpress.net/ (out)',
	'tools: Block Pattern Directory > https://wordpress.org/patterns/ (out)',
	'tools: WordPress Photo Directory > https://wordpress.org/photos/ (out)',
	'tools: Openverse > https://openverse.org/ (out)',
	'tools: Translate WordPress > https://translate.wordpress.org/ (out)',
	'tools: Create Block Theme > https://wordpress.org/plugins/create-block-theme/ (out)',
	'tools: Plugin Check > https://wordpress.org/plugins/plugin-check/ (out)',
);

/** The page's rows without the tools every role has, which the lists below would only repeat. */
function page_rows( $role, $id, $own = true, $keep = null, $school = null ) {
	return array_values( array_diff( all_rows( $role, $id, $own, $keep, $school ), TOOLS ) );
}

/** The page's rows as "group: name > address", an arrow out of the site marked with (out). */
function all_rows( $role, $id, $own = true, $keep = null, $school = null ) {
	$out = array();

	foreach ( WPCPM_Resources::groups( $role, $GLOBALS['users'][ $id ], $own, $keep, $school ?? ( $GLOBALS['schools'][ $id ] ?? '' ) ) as $group => $rows ) {
		foreach ( $rows as $row ) {
			$out[] = $group . ': ' . $row['label'] . ' > ' . $row['url'] . ( $row['external'] ? ' (out)' : '' );
		}
	}

	return $out;
}

$program  = WPCPM_Handbook_Assistant::PROGRAM;
$mentors  = WPCPM_Handbook_Assistant::MENTORS;
$handbook = 'https://make.wordpress.org/community/handbook/education/credits/';
$join_in  = 'slack: Join the WordPress Slack > https://example.org/faq/#join-slack';
$join_out = 'slack: Join the WordPress Slack > https://make.wordpress.org/chat/ (out)';
$channel  = 'slack: Ask in the WordPress Credits Slack channel > ' . $program . ' (out)';
$faq      = 'guides: Frequently asked questions > https://example.org/faq/';

world();

echo "\n=== The rows of each role, everything there ===\n";

ck( 'a student: how to join, the channel; the Student guide, Start here, the FAQ, Program updates; the Team Matcher', page_rows( 'student', 1 ), array(
	$join_in,
	$channel,
	'guides: Student guide > https://example.org/student-guide/',
	'guides: Start here > https://example.org/start-here/',
	$faq,
	'guides: Program updates > https://example.org/news-for-students/',
	'tools: Team Matcher > https://example.org/team-matcher/',
) );
ck( 'a mentor: how to join, the mentors\' channel; the Mentor guide, the FAQ, Program updates; no tool of their own', page_rows( 'mentor', 3 ), array(
	$join_in,
	'slack: Ask in the mentors Slack channel > ' . $mentors . ' (out)',
	'guides: Mentor guide > https://example.org/mentor-guide/',
	$faq,
	'guides: Program updates > https://example.org/news-for-mentors/',
) );
ck( 'an institution: how to join, the program\'s channel; the Institution guide, the FAQ, Program updates', page_rows( 'institution', 4 ), array(
	$join_in,
	$channel,
	'guides: Institution guide > https://example.org/institution-guide/',
	$faq,
	'guides: Program updates > https://example.org/news-for-institutions/',
) );
ck( 'a sponsor: how to join, the program\'s channel; the Sponsor guide, the FAQ, Program updates', page_rows( 'sponsor', 5 ), array(
	$join_in,
	$channel,
	'guides: Sponsor guide > https://example.org/sponsor-guide/',
	$faq,
	'guides: Program updates > https://example.org/news-for-sponsors/',
) );
ck( 'an Administrator: how to join, the program\'s channel; the Administrator guide, the handbook, the FAQ, Program updates', page_rows( 'administrator', 6 ), array(
	$join_in,
	$channel,
	'guides: Administrator guide > https://example.org/administrator-guide/',
	'guides: WordPress Credits handbook > ' . $handbook . ' (out)',
	$faq,
	'guides: Program updates > https://example.org/news-for-administrators/',
) );

ck( 'every role has the same seven tools, WordPress Playground first, and a student\'s Team Matcher stands after them', array_map( function ( $role, $id ) { return array_values( preg_grep( '/^tools: /', all_rows( $role, $id ) ) ); }, array( 'student', 'mentor', 'institution', 'sponsor', 'administrator' ), array( 1, 3, 4, 5, 6 ) ), array( array_merge( TOOLS, array( 'tools: Team Matcher > https://example.org/team-matcher/' ) ), TOOLS, TOOLS, TOOLS, TOOLS ) );
ck( 'a school without an accepted agreement has them too', array_values( preg_grep( '/^tools: /', all_rows( 'institution', 11 ) ) ), TOOLS );

echo "\n=== And with nothing of it there ===\n";

bare();
ck( 'a student: joining on the community\'s own page, the channel, and the handbook\'s Student guide', page_rows( 'student', 1 ), array( $join_out, $channel, 'guides: Student guide > ' . $handbook . 'student-guide/ (out)' ) );
ck( 'a mentor', page_rows( 'mentor', 3 ), array( $join_out, 'slack: Ask in the mentors Slack channel > ' . $mentors . ' (out)', 'guides: Mentor guide > ' . $handbook . 'mentor-guide/ (out)' ) );
ck( 'an institution', page_rows( 'institution', 4 ), array( $join_out, $channel, 'guides: Institution guide > ' . $handbook . 'institutions/ (out)' ) );
ck( 'a sponsor', page_rows( 'sponsor', 5 ), array( $join_out, $channel, 'guides: Sponsor guide > ' . $handbook . 'sponsor-guide/ (out)' ) );
ck( 'an Administrator: the handbook alone, as no Administrator guide is published', page_rows( 'administrator', 6 ), array( $join_out, $channel, 'guides: WordPress Credits handbook > ' . $handbook . ' (out)' ) );
$GLOBALS['no_guides'] = true;
ck( 'with no guides and no channel, a role gets no row, so no way to join either', array( page_rows( 'student', 1 ), page_rows( 'administrator', 6 ) ), array( array(), array() ) );
world();

echo "\n=== One condition at a time ===\n";

/** The names of the rows that go when one thing goes. */
function gone( $role, $id, callable $change ) {
	world();
	$before = array_column( array_merge( ...array_values( WPCPM_Resources::groups( $role, $GLOBALS['users'][ $id ], true ) ) ), 'label' );
	$change();
	$groups = WPCPM_Resources::groups( $role, $GLOBALS['users'][ $id ], true );
	$after  = array() === $groups ? array() : array_column( array_merge( ...array_values( $groups ) ), 'label' );
	world();

	return array_values( array_diff( $before, $after ) );
}

ck( 'Start here only while its page is there', gone( 'student', 1, function () { $GLOBALS['start_url'] = ''; } ), array( 'Start here' ) );
ck( 'the Team Matcher only while its page is there', gone( 'student', 1, function () { $GLOBALS['matcher_url'] = ''; } ), array( 'Team Matcher' ) );
ck( 'Program updates only while the role has one', array( gone( 'student', 1, function () { unset( $GLOBALS['updates']['student'] ); } ), gone( 'student', 1, function () { unset( $GLOBALS['updates']['mentor'] ); } ) ), array( array( 'Program updates' ), array() ) );
ck( 'the FAQ only while the reader may open it', gone( 'sponsor', 5, function () { $GLOBALS['faq_closed'] = true; } ), array( 'Frequently asked questions' ) );
ck( 'and only while it is published', gone( 'mentor', 3, function () { $GLOBALS['pages']['faq'] = new WP_Post( 806, 'draft' ); } ), array( 'Frequently asked questions' ) );
ck( 'the Administrator guide only while it is published', gone( 'administrator', 6, function () { $GLOBALS['pages']['administrator-guide'] = new WP_Post( 805, 'draft' ); } ), array( 'Administrator guide' ) );

$GLOBALS['matcher_url'] = '';
ck( 'a group without a row is not there', array( array_keys( WPCPM_Resources::groups( 'student', $GLOBALS['users'][1], true ) ), ( static function () { changed( array( 'faq', 'guide-sponsor', 'updates' ) ); return array_keys( WPCPM_Resources::groups( 'sponsor', $GLOBALS['users'][5], true ) ); } )() ), array( array( 'slack', 'guides', 'tools' ), array( 'slack', 'tools' ) ) );
world();

echo "\n=== Every row says what it is for ===\n";

$sentences = array();
foreach ( array( 'student' => 1, 'mentor' => 3, 'institution' => 4, 'sponsor' => 5, 'administrator' => 6 ) as $role => $id ) {
	foreach ( WPCPM_Resources::groups( $role, $GLOBALS['users'][ $id ], true ) as $rows ) {
		foreach ( $rows as $key => $row ) {
			$sentences[ $key ] = $row['about'];
		}
	}
}
ck( 'a row for each thing, by a name of its own', array_keys( $sentences ), array( 'join-slack', 'channel', 'guide-student', 'start-here', 'faq', 'updates', 'playground', 'patterns', 'photos', 'openverse', 'translate', 'create-block-theme', 'plugin-check', 'team-matcher', 'channel-mentors', 'guide-mentor', 'guide-institution', 'guide-sponsor', 'guide-administrator', 'handbook' ) );
ck( 'each with a sentence that ends as one, in plain hyphens', array_filter( $sentences, function ( $s ) { return '' === $s || '.' !== substr( $s, -1 ) || preg_match( '/[\x{2013}\x{2014}]/u', $s ); } ), array() );

ck( 'Program updates says what is there and not where it stands, since on a phone nothing stands beside it', $sentences['updates'], 'The latest news from the program, and the earlier posts.' );

echo "\n=== More roles than one, and somebody else's dashboard ===\n";

ck( 'a mentor who is a student too, on the Mentor Report Card: the mentor\'s rows first, then the student\'s, and none twice', page_rows( 'mentor', 8 ), array(
	$join_in,
	'slack: Ask in the mentors Slack channel > ' . $mentors . ' (out)',
	$channel,
	'guides: Mentor guide > https://example.org/mentor-guide/',
	$faq,
	'guides: Program updates > https://example.org/news-for-mentors/',
	'guides: Student guide > https://example.org/student-guide/',
	'guides: Start here > https://example.org/start-here/',
	'tools: Team Matcher > https://example.org/team-matcher/',
) );
ck( 'and on the Student Report Card the student\'s rows first, with the student\'s update', array_slice( page_rows( 'student', 8 ), 2, 6 ), array(
	'slack: Ask in the mentors Slack channel > ' . $mentors . ' (out)',
	'guides: Student guide > https://example.org/student-guide/',
	'guides: Start here > https://example.org/start-here/',
	$faq,
	'guides: Program updates > https://example.org/news-for-students/',
	'guides: Mentor guide > https://example.org/mentor-guide/',
) );
ck( 'an Administrator who mentors: the Administrator\'s rows, then the mentor\'s', array_column( array_merge( ...array_values( WPCPM_Resources::groups( 'administrator', $GLOBALS['users'][9], true ) ) ), 'label' ), array( 'Join the WordPress Slack', 'Ask in the WordPress Credits Slack channel', 'Ask in the mentors Slack channel', 'Administrator guide', 'WordPress Credits handbook', 'Frequently asked questions', 'Program updates', 'Mentor guide', 'WordPress Playground', 'Block Pattern Directory', 'WordPress Photo Directory', 'Openverse', 'Translate WordPress', 'Create Block Theme', 'Plugin Check' ) );
ck( 'an Administrator on somebody else\'s dashboard gets that dashboard\'s rows alone', array( page_rows( 'student', 9, false ), page_rows( 'mentor', 9, false ) ), array( page_rows( 'student', 1 ), page_rows( 'mentor', 3 ) ) );

$keep = static function ( $url ) { return add_query_arg( array( 'wpcpm_student' => 12 ), $url ); };
ck( 'and this site\'s guide and the updates, which draw in that dashboard\'s frame, keep whose it is; no other link does', array_values( array_filter( page_rows( 'student', 6, false, $keep ), function ( $row ) { return has( $row, 'wpcpm_student' ); } ) ), array( 'guides: Student guide > https://example.org/student-guide/?wpcpm_student=12', 'guides: Program updates > https://example.org/news-for-students/?wpcpm_student=12' ) );
bare();
ck( 'the handbook\'s page, on another site, is linked as it is', array_filter( page_rows( 'student', 6, false, $keep ), function ( $row ) { return has( $row, 'wpcpm_student' ); } ), array() );
world();

echo "\n=== The Help Center's More resources, word for word what it was (1.123.148) ===\n";

/** More resources as "name > address", a line that leaves the site marked with (out). */
function more_resources( $id ) {
	return array_map(
		function ( $link ) { return $link['label'] . ' > ' . $link['url'] . ( $link['external'] ? ' (out)' : '' ); },
		WPCPM_Help_Center_Content::for_user( $GLOBALS['users'][ $id ] )['resources']
	);
}

$m_faq     = 'Frequently asked questions > https://example.org/faq/';
$m_join    = 'Join the WordPress Slack > https://example.org/faq/#join-slack';
$m_out     = 'Join the WordPress Slack > https://make.wordpress.org/chat/ (out)';
$m_channel = 'Ask in the WordPress Credits Slack channel > ' . $program . ' (out)';
$m_mentors = 'Ask in the mentors Slack channel > ' . $mentors . ' (out)';
$m_book    = 'WordPress Credits handbook > ' . $handbook . ' (out)';

ck( 'a student\'s', more_resources( 1 ), array( 'Student guide > https://example.org/student-guide/', 'Program updates > https://example.org/news-for-students/', $m_faq, $m_channel, $m_join ) );
ck( 'a mentor\'s', more_resources( 3 ), array( 'Mentor guide > https://example.org/mentor-guide/', 'Program updates > https://example.org/news-for-mentors/', $m_faq, $m_mentors, $m_join ) );
ck( 'an institution\'s', more_resources( 4 ), array( 'Institution guide > https://example.org/institution-guide/', $m_faq, $m_channel, $m_join ) );
ck( 'a sponsor\'s', more_resources( 5 ), array( 'Sponsor guide > https://example.org/sponsor-guide/', $m_faq, $m_channel, $m_join ) );
ck( 'an Administrator\'s', more_resources( 6 ), array( 'Administrator guide > https://example.org/administrator-guide/', $m_book, $m_faq, $m_channel, $m_join ) );
ck( 'an account\'s with no role in the program: the FAQ', more_resources( 7 ), array( $m_faq ) );
ck( 'a person\'s with two roles: the lines of the one guide the Help Center opens for them', more_resources( 8 ), more_resources( 1 ) );
$GLOBALS['reads'][6] = array( 'public', 'student' );
ck( 'an Administrator\'s who can read only the Student guide: that guide, the lines of an Administrator, and no students\' update', more_resources( 6 ), array( 'Student guide > https://example.org/student-guide/', $m_book, $m_faq, $m_channel, $m_join ) );
world();
$GLOBALS['reads'][3] = array( 'public' );
$GLOBALS['reads'][9] = array( 'public', 'student' );
ck( 'a mentor whose guide is not there to read: the mentors\' other lines all the same', more_resources( 3 ), array( 'Program updates > https://example.org/news-for-mentors/', $m_faq, $m_mentors, $m_join ) );
ck( 'and an Administrator who mentors keeps an Administrator\'s lines under any guide', more_resources( 9 ), array( 'Student guide > https://example.org/student-guide/', $m_book, $m_faq, $m_channel, $m_join ) );
bare();
ck( 'with nothing published: the handbook\'s guide, the channel and the community\'s own page', array( more_resources( 1 ), more_resources( 5 ), more_resources( 6 ) ), array(
	array( 'Student guide > ' . $handbook . 'student-guide/', $m_channel, $m_out ),
	array( 'Sponsor guide > ' . $handbook . 'sponsor-guide/', $m_channel, $m_out ),
	array( $m_book, $m_channel, $m_out ),
) );
world();

echo "\n=== The menu's Help, word for word what it was (1.123.148) ===\n";

/** A menu's Help lines as "icon: name > address", the page being read marked with (here). */
function help_lines( $role, array $args = array() ) {
	return array_map(
		function ( $item ) { return $item['icon'] . ': ' . $item['label'] . ' > ' . $item['url'] . ( $item['current'] ? ' (here)' : '' ) . ( $item['external'] ? ' (out)' : '' ); },
		WPCPM_Resources::help( $role, $args )
	);
}

$h_join = 'book: Join the WordPress Slack > https://example.org/faq/#join-slack';
$h_out  = 'book: Join the WordPress Slack > https://make.wordpress.org/chat/';
$h_chat = 'slack: Ask in the WordPress Credits Slack channel > ' . $program;
$h_book = 'file: WordPress Credits handbook > ' . $handbook;
$short  = array( 'channel' => '#wpcredits on Slack' );
$h_num  = 'slack: #wpcredits on Slack > ' . $program;

$GLOBALS['uid'] = 1;
ck( 'the Student Report Card\'s: the Student guide, Start here, the channel, how to join', help_lines( 'student' ), array( 'book: Student guide > https://example.org/student-guide/', 'route: Start here > https://example.org/start-here/', $h_chat, $h_join ) );
ck( 'the Mentor Report Card\'s', help_lines( 'mentor' ), array( 'book: Mentor guide > https://example.org/mentor-guide/', 'slack: Ask in the mentors Slack channel > ' . $mentors, $h_join ) );
ck( 'the Institution Dashboard\'s, which calls the channel by its name', help_lines( 'institution', $short ), array( 'book: Institution guide > https://example.org/institution-guide/', $h_num, $h_join ) );
ck( 'the Sponsor Dashboard\'s', help_lines( 'sponsor' ), array( 'book: Sponsor guide > https://example.org/sponsor-guide/', $h_chat, $h_join ) );
ck( 'the Administrator Dashboard\'s', help_lines( 'administrator', $short ), array( 'book: Administrator guide > https://example.org/administrator-guide/', $h_book, $h_num, $h_join ) );
ck( 'the guide is marked while it is what is read, and keeps whose dashboard it is', help_lines( 'student', array( 'on_guide' => true, 'keep' => $keep ) )[0], 'book: Student guide > https://example.org/student-guide/?wpcpm_student=12 (here)' );
$GLOBALS['updates_asked'] = array();
help_lines( 'student' );
ck( 'and drawing a menu asks for no update, which is a line of the menu\'s own', $GLOBALS['updates_asked'], array() );
bare();
$GLOBALS['uid'] = 1;
ck( 'with nothing published: the handbook\'s guides, except the sponsors\', whose line waits for the page of this site', array( help_lines( 'student' ), help_lines( 'mentor' ), help_lines( 'institution', $short ), help_lines( 'sponsor' ), help_lines( 'administrator', $short ) ), array(
	array( 'book: Student guide > ' . $handbook . 'student-guide/', $h_chat, $h_out ),
	array( 'book: Mentor guide > ' . $handbook . 'mentor-guide/', 'slack: Ask in the mentors Slack channel > ' . $mentors, $h_out ),
	array( 'book: Institution guide > ' . $handbook . 'institutions/', $h_num, $h_out ),
	array( $h_chat, $h_out ),
	array( $h_book, $h_num, $h_out ),
) );
world();

echo "\n=== One list in three places: a built-in row hidden, a row added ===\n";

/** What Administrators hid and added, as the store keeps it. */
function changed( array $hidden, array $rows = array() ) {
	$GLOBALS['opts'][ WPCPM_Resources_Store::OPTION ] = array( 'hidden' => $hidden, 'rows' => $rows, 'by' => 6, 'at' => 1767139200 );
}

/** An added row. */
function added( $name, $group, array $roles, $url = '', $shown = true ) {
	return array( 'name' => $name, 'about' => "What $name is for.", 'url' => '' !== $url ? $url : 'https://example.net/' . strtolower( str_replace( ' ', '-', $name ) ) . '/', 'group' => $group, 'roles' => $roles, 'shown' => $shown );
}

/** The addresses of a person's own page, of their More resources and of their menu's Help. */
function places( $role, $id ) {
	$GLOBALS['uid'] = $id;
	$groups         = WPCPM_Resources::groups( $role, $GLOBALS['users'][ $id ], true, null, $GLOBALS['schools'][ $id ] ?? '' );

	return array(
		array() === $groups ? array() : array_values( array_column( array_merge( ...array_values( $groups ) ), 'url' ) ),
		array_column( WPCPM_Help_Center_Content::for_user( $GLOBALS['users'][ $id ] )['resources'], 'url' ),
		array_column( WPCPM_Resources::help( $role ), 'url' ),
	);
}

$people = array( 'student' => 1, 'mentor' => 3, 'institution' => 4, 'sponsor' => 5, 'administrator' => 6 );
$wrong  = array();
$held   = 0;

foreach ( $people as $role => $id ) {
	world();
	$was  = places( $role, $id );
	$rows = array_merge( ...array_values( WPCPM_Resources::groups( $role, $GLOBALS['users'][ $id ], true ) ) );

	if ( array_diff( $was[1], $was[0] ) || array_diff( $was[2], $was[0] ) ) {
		$wrong[] = "$role: a line of More resources or of the menu is not on the page";
	}

	foreach ( $rows as $name => $row ) {
		changed( array( $name ) );
		++$held;

		foreach ( places( $role, $id ) as $place => $urls ) {
			if ( $urls !== array_values( array_diff( $was[ $place ], array( $row['url'] ) ) ) ) {
				$wrong[] = "$role: $name hidden, place $place";
			}
		}
	}
}

ck( 'every built-in row of every role, hidden, is gone from all three places and takes nothing with it', array( $held, $wrong ), array( 63, array() ) );

$wrong = array();
foreach ( $people as $role => $id ) {
	world();
	$was = places( $role, $id );
	changed( array(), array( 'row-00000001' => added( 'Example tool', 'tools', array( $role ) ), 'row-00000002' => added( 'Example channel', 'slack', array( $role ) ), 'row-00000003' => added( 'Not theirs', 'slack', array_values( array_diff( array_keys( $people ), array( $role ) ) ) ), 'row-00000004' => added( 'Hidden example', 'slack', array( $role ), '', false ) ) );
	$is  = places( $role, $id );

	if ( array( array(), array() ) !== array( array_diff( $was[0], $is[0] ), array_diff( $was[1], $is[1] ) ) || array( 'https://example.net/example-channel/', 'https://example.net/example-tool/' ) !== array_values( array_diff( $is[0], $was[0] ) ) || array_values( array_diff( $is[1], $was[1] ) ) !== array_values( array_diff( $is[0], $was[0] ) ) || $is[2] !== $was[2] ) {
		$wrong[] = $role;
	}
}
ck( 'rows added for a role are on its page and in its More resources, and not in the menu; one hidden, or for others, is nowhere', $wrong, array() );

world();
changed( array( 'faq' ), array( 'row-00000001' => added( 'First example', 'guides', array( 'student' ) ), 'row-00000002' => added( 'Example channel', 'slack', array( 'student', 'mentor' ), 'https://example.org/chat/' ), 'row-00000003' => added( 'Second example', 'guides', array( 'mentor', 'student' ) ) ) );
ck( 'in a group the built-in rows come first, then the added ones in their order', page_rows( 'student', 1 ), array(
	$join_in,
	$channel,
	'slack: Example channel > https://example.org/chat/',
	'guides: Student guide > https://example.org/student-guide/',
	'guides: Start here > https://example.org/start-here/',
	'guides: Program updates > https://example.org/news-for-students/',
	'guides: First example > https://example.net/first-example/ (out)',
	'guides: Second example > https://example.net/second-example/ (out)',
	'tools: Team Matcher > https://example.org/team-matcher/',
) );
ck( 'More resources: its own lines as they were, then the added rows by group', array_slice( more_resources( 1 ), 2 ), array( $m_channel, $m_join, 'Example channel > https://example.org/chat/', 'First example > https://example.net/first-example/ (out)', 'Second example > https://example.net/second-example/ (out)' ) );
ck( 'a person with two roles gets a row for both once', array_count_values( page_rows( 'mentor', 8 ) )['guides: Second example > https://example.net/second-example/ (out)'], 1 );
changed( array( 'start-here' ), array( 'row-00000001' => added( 'For the team', 'tools', array( 'administrator' ) ), 'row-00000002' => added( 'For students', 'tools', array( 'student' ) ) ) );
ck( 'on somebody else\'s dashboard an Administrator sees what it has, and no row for Administrators', array( page_rows( 'student', 6, false ) === page_rows( 'student', 1 ), has( implode( "\n", page_rows( 'student', 1 ) ), 'For students' ), has( implode( "\n", page_rows( 'student', 1 ) ), 'Start here' ) ), array( true, true, false ) );
ck( 'their own page has both roles\' rows', array_slice( page_rows( 'administrator', 6 ), -1 ), array( 'tools: For the team > https://example.net/for-the-team/ (out)' ) );
$GLOBALS['opts'][ WPCPM_Resources_Store::OPTION ] = 'broken';
ck( 'an option that cannot be read leaves the built-in rows, on the page, in More resources and in the menu', array( page_rows( 'student', 1 ), places( 'student', 1 ) ), array( ( static function () { world(); return page_rows( 'student', 1 ); } )(), places( 'student', 1 ) ) );
world();
changed( array(), array( 'row-00000001' => array( 'name' => 'Notes & "tips"' ) + added( 'x', 'tools', array( 'sponsor' ), 'https://example.net/?a=1&b=2' ) ) );
ck( 'the rows an Administrator can hide are read without what is hidden', array( ( static function () { changed( array( 'faq', 'channel' ) ); return array_keys( WPCPM_Resources::known( 'sponsor', $GLOBALS['users'][5] ) ); } )(), array_keys( WPCPM_Resources::built_in( 'sponsor', $GLOBALS['users'][5] ) ) ), array( array( 'join-slack', 'channel', 'guide-sponsor', 'faq', 'updates', 'playground', 'patterns', 'photos', 'openverse', 'translate', 'create-block-theme', 'plugin-check' ), array( 'join-slack', 'guide-sponsor', 'updates', 'playground', 'patterns', 'photos', 'openverse', 'translate', 'create-block-theme', 'plugin-check' ) ) );
ck( 'the store and the list name the same groups, roles and built-in rows', array( WPCPM_Resources_Store::GROUPS, WPCPM_Resources_Store::ROLES, count( WPCPM_Resources_Store::BUILT_IN ), array_diff( array_keys( $sentences ), WPCPM_Resources_Store::BUILT_IN ) ), array( array_keys( WPCPM_Resources::group_names() ), WPCPM_Resources::ROLES, count( $sentences ), array() ) );
world();

echo "\n=== Who a person is goes by the program's record, not by the account's role ===\n";

/** One link added for each role, one for everybody. */
function for_each_role() {
	$rows = array( 'row-00000009' => added( 'For everybody', 'tools', WPCPM_Resources::ROLES ) );
	foreach ( WPCPM_Resources::ROLES as $n => $role ) {
		$rows[ 'row-0000000' . $n ] = added( 'For ' . $role, 'tools', array( $role ) );
	}
	changed( array(), $rows );
}

/** Which of them a list of rows has. */
function added_in( array $rows ) {
	preg_match_all( '#For (?:everybody|student|mentor|institution|sponsor|administrator)(?= >)#', implode( "\n", $rows ), $found );
	sort( $found[0] );

	return $found[0];
}

world();
for_each_role();

ck( 'a student: the students\' links and everybody\'s, on the page and in the Help Center', array( added_in( page_rows( 'student', 1 ) ), added_in( more_resources( 1 ) ) ), array_fill( 0, 2, array( 'For everybody', 'For student' ) ) );
ck( 'a mentor: the mentors\' and everybody\'s', array( added_in( page_rows( 'mentor', 3 ) ), added_in( more_resources( 3 ) ) ), array_fill( 0, 2, array( 'For everybody', 'For mentor' ) ) );
ck( 'a Representative whose school\'s agreement is accepted: the institutions\' and everybody\'s', array( added_in( page_rows( 'institution', 4 ) ), added_in( more_resources( 4 ) ) ), array_fill( 0, 2, array( 'For everybody', 'For institution' ) ) );
ck( 'a tutor of that school: the same', array( added_in( page_rows( 'institution', 13 ) ), added_in( more_resources( 13 ) ) ), array_fill( 0, 2, array( 'For everybody', 'For institution' ) ) );
ck( 'a Representative before the agreement is accepted: no added link, in neither place', array( added_in( page_rows( 'institution', 11 ) ), added_in( more_resources( 11 ) ) ), array( array(), array() ) );
ck( 'a tutor before it is: none either', added_in( more_resources( 12 ) ), array() );
ck( 'and every built-in link stays for both', array( page_rows( 'institution', 11 ), more_resources( 11 ), more_resources( 12 ) ), ( static function () { world(); return array( page_rows( 'institution', 4 ), more_resources( 4 ), more_resources( 4 ) ); } )() );
for_each_role();
ck( 'an Administrator who looks at that school sees what it has: no added link; at the other, the institutions\' and everybody\'s', array( added_in( page_rows( 'institution', 6, false, null, 'recNotYet' ) ), added_in( page_rows( 'institution', 6, false, null, 'recAccepted' ) ) ), array( array(), array( 'For everybody', 'For institution' ) ) );
ck( 'an Institution Dashboard that names no school gets no added link', added_in( page_rows( 'institution', 4, false, null, '' ) ), array() );
ck( 'the same school once the agreement is accepted: the added links are there', ( static function () { $GLOBALS['accepted'][] = 'recNotYet'; return array( added_in( page_rows( 'institution', 11 ) ), added_in( more_resources( 12 ) ) ); } )(), array_fill( 0, 2, array( 'For everybody', 'For institution' ) ) );
world();
for_each_role();
ck( 'a mentor who is that school\'s Representative: the mentors\' and everybody\'s, and nothing added for Institutions', array( added_in( page_rows( 'mentor', 14 ) ), added_in( more_resources( 14 ) ) ), array_fill( 0, 2, array( 'For everybody', 'For mentor' ) ) );
ck( 'with the Institution guide among the links of their page, as it is built in', count( preg_grep( '#Institution guide#', page_rows( 'mentor', 14 ) ) ), 1 );
ck( 'and on the Institution Dashboard, whose own added links wait, the mentors\' are there as on their other page', added_in( page_rows( 'institution', 14 ) ), array( 'For everybody', 'For mentor' ) );
ck( 'a sponsor: the sponsors\' and everybody\'s', array( added_in( page_rows( 'sponsor', 5 ) ), added_in( more_resources( 5 ) ) ), array_fill( 0, 2, array( 'For everybody', 'For sponsor' ) ) );
ck( 'an Administrator: the Administrators\' and everybody\'s', array( added_in( page_rows( 'administrator', 6 ) ), added_in( more_resources( 6 ) ) ), array_fill( 0, 2, array( 'For administrator', 'For everybody' ) ) );
ck( 'an Administrator who mentors, without the Mentor role: the mentors\' too', array( added_in( page_rows( 'administrator', 9 ) ), added_in( more_resources( 9 ) ) ), array_fill( 0, 2, array( 'For administrator', 'For everybody', 'For mentor' ) ) );
ck( 'somebody whose mentoring ended, with the role left on the account: no added link', added_in( more_resources( 10 ) ), array() );
ck( 'somebody who acted for a school once, with the role left on the account: none', added_in( more_resources( 15 ) ), array() );
ck( 'somebody who acted for a sponsor once, with the role left on the account: none; somebody who acts for one without the role: the sponsors\' and everybody\'s', array( added_in( more_resources( 17 ) ), added_in( more_resources( 18 ) ) ), array( array(), array( 'For everybody', 'For sponsor' ) ) );
ck( 'an account with no role in the program: none', array( added_in( more_resources( 7 ) ), added_in( more_resources( 16 ) ) ), array( array(), array() ) );
ck( 'the roles of each, an Administrator\'s first', array_map( function ( $id ) { return implode( ' ', WPCPM_Resources::roles_of( $GLOBALS['users'][ $id ] ) ); }, array( 1, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 14, 15, 16, 17, 18 ) ), array( 'student', 'mentor', 'institution', 'sponsor', 'administrator', '', 'student mentor', 'administrator mentor', '', 'institution', 'institution', 'mentor institution', '', '', '', 'sponsor' ) );
ck( 'and a visitor has none', WPCPM_Resources::roles_of( new WP_User() ), array() );

world();
ck( 'the Help Center\'s guide of a role the person does not have, there because they can read it, brings the FAQ and no other link: not the channel, how to join or the updates', array( more_resources( 10 ), more_resources( 15 ), more_resources( 16 ) ), array(
	array( 'Mentor guide > https://example.org/mentor-guide/', $m_faq ),
	array( 'Institution guide > https://example.org/institution-guide/', $m_faq ),
	array( 'Student guide > https://example.org/student-guide/', $m_faq ),
) );

echo "\n=== The page: a store of tools, then Slack and the guides ===\n";

const HERE = 'https://example.org/card/?wpcpm_view=tools&wpcpm_student=12';

/** The page's parts in order: headings, each tool of a shelf with where its button leads, each link, and the offers. */
function outline( $html ) {
	preg_match_all( '#<(h3|h4) class="(?:wpcpm-ui-h|wpcpm-star__name)"[^>]*>(.*?)</\1>|<li class="wpcpm-shelf__tool[^"]*">.*?</li>|<li class="wpcpm-ui-list__row">.*?</li>|\[offers\]|<p class="wpcpm-overview__quiet">.*?</p>#s', $html, $found, PREG_SET_ORDER );

	return array_map(
		function ( $part ) {
			if ( ! empty( $part[1] ) ) {
				return $part[1] . ': ' . html_entity_decode( strip_tags( $part[2] ), ENT_QUOTES );
			}
			if ( preg_match( '#<span class="wpcpm-shelf__name">(.*?)</span>.*<a class="wpcpm-btn wpcpm-btn--secondary" href="([^"]*)"#s', $part[0], $tool ) ) {
				return html_entity_decode( $tool[1], ENT_QUOTES ) . ' > ' . str_replace( '&#038;', '&', $tool[2] );
			}
			if ( preg_match( '#<span class="wpcpm-ui-list__name"><a href="([^"]*)"#', $part[0], $link ) && preg_match( '#<a [^>]*>([^<]*)#', $part[0], $name ) ) {
				return html_entity_decode( $name[1], ENT_QUOTES ) . ' > ' . str_replace( '&#038;', '&', $link[1] );
			}
			return strip_tags( $part[0] );
		},
		$found
	);
}

/** One person's page. The offers' drawing is asked once, and says what it is given. */
function drawn( $role, $id, $offers = '', $here = HERE, $own = true ) {
	$GLOBALS['drawings'] = 0;

	return WPCPM_Resources::page( $role, $GLOBALS['users'][ $id ], $own, null, static function () use ( $offers ) {
		++$GLOBALS['drawings'];

		return $offers;
	}, $GLOBALS['schools'][ $id ] ?? '', $here );
}

ck( 'the title and the sentence under it', array( WPCPM_Resources::title(), WPCPM_Resources::lede() ), array( 'Tools and resources', 'Pick a tool and start making something.' ) );

$page  = drawn( 'student', 1, '[offers]' );
$shelf = array(
	'h3: WordPress Playground',
	'h3: Free tools from WordPress.org',
	'Block Pattern Directory > https://wordpress.org/patterns/',
	'WordPress Photo Directory > https://wordpress.org/photos/',
	'Openverse > https://openverse.org/',
	'Translate WordPress > https://translate.wordpress.org/',
	'Create Block Theme > https://wordpress.org/plugins/create-block-theme/',
	'Plugin Check > https://wordpress.org/plugins/plugin-check/',
);
ck( 'a student\'s: WordPress Playground, the free tools, the program\'s own, the sponsors\' offers, then Slack and the guides', outline( $page ), array_merge( $shelf, array(
	'h3: From the program',
	'Team Matcher > https://example.org/team-matcher/',
	'h3: From our sponsors',
	'[offers]',
	'h3: Slack',
	'Join the WordPress Slack > https://example.org/faq/#join-slack',
	'Ask in the WordPress Credits Slack channel > ' . $program,
	'h3: Guides and answers',
	'Student guide > https://example.org/student-guide/',
	'Start here > https://example.org/start-here/',
	'Frequently asked questions > https://example.org/faq/',
	'Program updates > https://example.org/news-for-students/',
) ) );
ck( 'the offers are drawn once, under a heading that has their address, #wpcpm-tools, once', array( $GLOBALS['drawings'], substr_count( $page, 'id="wpcpm-tools"' ), has( $page, '<h3 class="wpcpm-ui-h" id="wpcpm-tools">From our sponsors</h3>' ) ), array( 1, 1, true ) );
ck( 'with no offer, and with one that draws nothing, that heading and its address are not there', array( has( drawn( 'mentor', 3 ), 'wpcpm-tools"' ), has( drawn( 'mentor', 3, " \n" ), 'From our sponsors' ), has( WPCPM_Resources::page( 'mentor', $GLOBALS['users'][3], true ), 'From our sponsors' ) ), array( false, false, false ) );
ck( 'a role without a tool of the program\'s own has no such shelf', array_slice( outline( drawn( 'mentor', 3 ) ), 0, 9 ), array_merge( $shelf, array( 'h3: Slack' ) ) );
ck( 'the sheet is the page\'s own, asked for where it is drawn', array( $GLOBALS['sheets']['wpcpm-tools-page'] ?? '', isset( $GLOBALS['queued']['wpcpm-tools-page'] ) ), array( WPCPM_PLUGIN_URL . 'assets/css/tools.css', true ) );

preg_match( '#<section class="wpcpm-star".*?</section>#s', $page, $star );
ck( 'the featured tool: its name leads to its page, one filled button opens it, the other leads to its Blueprints', array(
	has( $star[0], '<a href="https://example.org/card/?wpcpm_view=tools&#038;wpcpm_student=12&#038;wpcpm_tool=playground">WordPress Playground</a>' ),
	preg_match_all( '#<a class="wpcpm-btn" href="https://playground\.wordpress\.net/"[^>]*>Open Playground<span class="screen-reader-text"> \(opens in a new tab\)</span></a>#', $star[0] ),
	has( $star[0], '<a class="wpcpm-btn wpcpm-btn--secondary" href="https://example.org/card/?wpcpm_view=tools&#038;wpcpm_student=12&#038;wpcpm_tool=playground#wpcpm-blueprints">Start from a Blueprint</a>' ),
	substr_count( $page, 'class="wpcpm-btn"' ),
), array( true, 1, true, 1 ) );
ck( 'its pictures are for the eye alone, and every one is a file of the plugin', array( has( $star[0], '<div class="wpcpm-star__show" aria-hidden="true">' ), preg_match_all( '#<img [^>]*src="' . preg_quote( WPCPM_PLUGIN_URL, '#' ) . '(assets/images/tools/[a-z-]+\.(?:jpg|png|svg))\?ver=9\.9\.9"[^>]* alt=""#', $page, $files ), substr_count( $page, '<img ' ), array_filter( $files[1], function ( $file ) { return ! is_file( WPCPM_PLUGIN_DIR . $file ); } ) ), array( true, 6, 6, array() ) );
preg_match( '#<li class="wpcpm-shelf__tool[^"]*">(?:(?!</li>).)*Openverse.*?</li>#s', $page, $tool );
ck( 'a tool\'s button says which tool it opens and that it leaves the site', array( has( $tool[0], ' rel="noopener" target="_blank">Open<span class="screen-reader-text"> Openverse (opens in a new tab)</span></a>' ), has( $tool[0], '<p class="wpcpm-shelf__about">A search engine for openly licensed media.</p>' ), 1 === preg_match( '#<span class="wpcpm-shelf__media wpcpm-shelf__media--icon"><svg [^>]*aria-hidden="true"#', $tool[0] ) ), array( true, true, true ) );
preg_match( '#<li class="wpcpm-shelf__tool[^"]*">(?:(?!</li>).)*Team Matcher.*?</li>#s', $page, $own_tool );
ck( 'one of this site opens in its place', array( has( $own_tool[0], 'target=' ), has( $own_tool[0], '>Open<span class="screen-reader-text"> Team Matcher</span></a>' ) ), array( false, true ) );
ck( 'without an address of the page the featured tool has its name and the button that opens it', array( has( drawn( 'student', 1, '', '' ), 'wpcpm_tool' ), has( drawn( 'student', 1, '', '' ), '>Open Playground<' ), has( drawn( 'student', 1, '', '' ), 'Start from a Blueprint' ) ), array( false, true, false ) );

changed( array( 'playground', 'openverse' ) );
ck( 'a tool an Administrator hid is not there, the featured one too', array( has( drawn( 'student', 1 ), 'Playground' ), has( drawn( 'student', 1 ), 'Openverse' ), has( drawn( 'student', 1 ), 'Plugin Check' ) ), array( false, false, true ) );
changed( array( 'playground', 'patterns', 'photos', 'openverse', 'translate', 'create-block-theme', 'plugin-check' ) );
ck( 'with all of them hidden the page begins with what is left', outline( drawn( 'mentor', 3 ) )[0], 'h3: Slack' );
world();
changed( array(), array( 'row-00000001' => array( 'name' => 'Notes & "tips"' ) + added( 'x', 'tools', array( 'sponsor' ), 'https://example.net/?a=1&b=2' ) ) );
$page = drawn( 'sponsor', 5 );
ck( 'a tool an Administrator added stands on the program\'s shelf, its name and sentence escaped', array( array_slice( outline( $page ), 8, 2 ), has( $page, '<span class="wpcpm-shelf__name">Notes &amp; &quot;tips&quot;</span>' ), has( $page, 'What x is for.' ) ), array( array( 'h3: From the program', 'Notes & "tips" > https://example.net/?a=1&b=2' ), true, true ) );
world();

$page = drawn( 'student', 1 );
ck( 'Slack and the guides: the shared list with the sentence under the name, side by side', array( substr_count( $page, '<div class="wpcpm-shelf-two"><section class="wpcpm-ui-block">' ), substr_count( $page, '<ul class="wpcpm-ui-list wpcpm-ui-list--under">' ), substr_count( $page, '<span class="wpcpm-ui-list__facts"><span class="wpcpm-ui-item__fact">How to do each of your tasks on this site.</span></span>' ) ), array( 1, 2, 1 ) );
preg_match( '#<li class="wpcpm-ui-list__row">(?:(?!</li>).)*Slack channel.*?</li>#s', $page, $out_row );
preg_match( '#<li class="wpcpm-ui-list__row">(?:(?!</li>).)*Student guide.*?</li>#s', $page, $in_row );
ck( 'a link that leaves the site says so to everybody: the mark, the words for a screen reader, a tab of its own', array( has( $out_row[0], ' target="_blank" rel="noopener"' ), has( $out_row[0], '<span class="screen-reader-text"> (opens in a new tab)</span></a>' ), has( $out_row[0], 'wpcpm-icon--external' ) ), array( true, true, true ) );
ck( 'and one of this site carries none of it', array( has( $in_row[0], 'target=' ), has( $in_row[0], 'opens in a new tab' ), has( $in_row[0], '<svg' ) ), array( false, false, false ) );
changed( array( 'playground', 'patterns', 'photos', 'openverse', 'translate', 'create-block-theme', 'plugin-check' ) );
$GLOBALS['no_guides']  = true;
$GLOBALS['faq_closed'] = true;
$GLOBALS['updates']    = array();
ck( 'with nothing at all to show, one line says so', outline( drawn( 'sponsor', 5 ) ), array( 'Nothing to show here yet.' ) );
world();

echo "\n=== The page of WordPress Playground ===\n";

ck( 'no tool is open until one is asked', WPCPM_Tools_Page::opened(), '' );
$GLOBALS['asked'] = array( 'wpcpm_tool' => 'somethingelse' );
ck( 'a tool without a page of its own opens none', WPCPM_Tools_Page::opened(), '' );
$GLOBALS['asked'] = array( 'wpcpm_tool' => 'playground' );
ck( 'WordPress Playground has one', WPCPM_Tools_Page::opened(), 'playground' );
changed( array( 'playground' ) );
ck( 'and not while an Administrator hides it: the store is shown', array( WPCPM_Tools_Page::opened(), outline( drawn( 'student', 1 ) )[0] ), array( '', 'h3: Free tools from WordPress.org' ) );
world();

$page = drawn( 'mentor', 3, '[offers]' );
ck( 'asked, it stands in place of the store: no shelf, no offer, no Slack', array( outline( $page ), $GLOBALS['drawings'], has( $page, 'wpcpm-star"' ), has( $page, 'Slack' ) ), array( array(
	'h3: Start from a Blueprint',
	'h3: Or start with one thing',
	'Write a post > https://playground.wordpress.net/?url=%2Fwp-admin%2Fpost-new.php',
	'Change a whole site > https://playground.wordpress.net/?url=%2Fwp-admin%2Fsite-editor.php',
	'Try a theme > https://playground.wordpress.net/?url=%2Fwp-admin%2Ftheme-install.php%3Fbrowse%3Dpopular',
	'Try a plugin > https://playground.wordpress.net/?url=%2Fwp-admin%2Fplugin-install.php',
	'Use WordPress in your language > https://playground.wordpress.net/?language=browser&url=%2Fwp-admin%2F',
	'Test a change before its release > https://playground.wordpress.net/gutenberg.html',
	'h3: Keep your work',
	'h3: Make your own Blueprint',
	'Playground Builder > https://playground.wordpress.net/?blueprint-url=https%3A%2F%2Fraw.githubusercontent.com%2FWordPress%2Fblueprints%2Ftrunk%2Fblueprints%2Fplayground-builder%2Fblueprint.json',
	'Getting started with Blueprints > https://developer.wordpress.org/playground/blueprints/getting-started/',
), 0, false, false ) );
preg_match_all( '#<li class="wpcpm-play__blueprint"><a href="([^"]*)" target="_blank" rel="noopener"><img src="([^"]*)" alt="" width="900" height="472" loading="lazy" decoding="async" /><span class="wpcpm-play__name">([^<]*)</span><span class="screen-reader-text"> \(opens in a new tab\)</span><svg [^>]*>.*?</svg></a><p>([^<]*)</p></li>#s', $page, $prints, PREG_SET_ORDER );
ck( 'six Blueprints, each a link with its picture and a sentence', array_map( function ( $b ) { return $b[3] . ' > ' . preg_replace( '#^.*%2Fblueprints%2F([a-z-]+)%2Fblueprint\.json$#', '$1', $b[1] ); }, $prints ), array( 'Student CV > student-cv-swiss', 'Personal Blog > personal-substrata', 'Photography Portfolio > portfolio-grammer', 'Slide Deck Studio > slide-deck', 'Session Planner for WordCamps > session-planner-for-wordcamps', 'Learn WordPress > learn-app' ) );
ck( 'every picture is there, and nothing is loaded from another site', array( array_filter( $prints, function ( $b ) { return ! is_file( WPCPM_PLUGIN_DIR . strtok( substr( $b[2], strlen( WPCPM_PLUGIN_URL ) ), '?' ) ); } ), preg_match( '#<(?:img|iframe|script|link)[^>]+(?:src|href)="(?!' . preg_quote( WPCPM_PLUGIN_URL, '#' ) . ')#', $page ) ), array( array(), 0 ) );
ck( 'the heading of the Blueprints has the address the store leads to, and all of them are one press away', array( substr_count( $page, 'id="wpcpm-blueprints"' ), has( $page, '<a href="https://wordpress.github.io/blueprints/" target="_blank" rel="noopener">All Blueprints<span class="screen-reader-text"> (opens in a new tab)</span><svg' ) ), array( 1, true ) );
ck( 'Keep your work names Playground\'s own buttons', array_map( function ( $w ) use ( $page ) { return has( $page, '<strong>' . $w . '</strong>' ); }, array( 'Autosaved', 'Save', 'Export', 'Download as .zip', 'New', 'Import .zip' ) ), array_fill( 0, 6, true ) );

$head = WPCPM_Tools_Page::head( '<h1 class="wpcpm-head__eyebrow">Example page</h1>', HERE );
ck( 'its head: the page\'s name, the way back to the store, its icon, name and sentence, and the one filled button', array(
	has( $head, '<h1 class="wpcpm-head__eyebrow">Example page</h1><p class="wpcpm-ui-back"><a href="https://example.org/card/?wpcpm_view=tools&#038;wpcpm_student=12" aria-label="Back to Tools and resources">' ),
	has( $head, '<h2 class="wpcpm-head__title">WordPress Playground</h2><p class="wpcpm-head__lede">' ),
	substr_count( $head, 'class="wpcpm-btn"' ),
	has( $head, 'assets/images/tools/playground.png' ),
	array_map( 'html_entity_decode', preg_match_all( '#<dt>([^<]*)</dt><dd>([^<]*)</dd>#', $head, $facts ) ? array_map( function ( $a, $b ) { return "$a: $b"; }, $facts[1], $facts[2] ) : array() ),
), array( true, true, 1, true, array( 'Price: Free', 'Account: None needed', 'To install: Nothing', 'Ready in: About 10 seconds', 'Made by: WordPress.org' ) ) );
ck( 'an Administrator\'s Viewing as control stands beside the way back', has( WPCPM_Tools_Page::head( '', HERE, '<form>viewing</form>' ), '<div class="wpcpm-ui-head-row"><p class="wpcpm-ui-back">' ) && has( WPCPM_Tools_Page::head( '', HERE, '<form>viewing</form>' ), '</p><form>viewing</form></div>' ), true );
unset( $GLOBALS['asked'] );

/** The item of the menu, as WPCPM_Dashboard_Frame draws it. */
$item = WPCPM_Resources::item( 'https://example.org/card/?wpcpm_view=tools', true );
ck( 'the menu\'s item: the name, its address, marked while the page is read', array( $item['label'], $item['url'], $item['current'], WPCPM_Resources::item( '#', false )['current'], '' !== WPCPM_Icons::svg( $item['icon'] ) ), array( 'Tools and resources', 'https://example.org/card/?wpcpm_view=tools', true, false, true ) );
// Every row of the five menus names its icon in the plugin's own files, so a name found in no other file is on no other row.
ck( 'its icon is a bookmark, which no other row of the five menus has: no other file of the plugin names it', array(
	$item['icon'],
	array_values( array_filter( array_map( static function ( $file ) {
		return false !== strpos( (string) file_get_contents( $file ), "'bookmark'" ) ? basename( $file ) : '';
	}, array_merge( glob( __DIR__ . '/../includes/*.php' ), glob( __DIR__ . '/../includes/modules/*.php' ), glob( __DIR__ . '/../includes/tracks/*.php' ) ) ) ) ),
), array( 'bookmark', array( 'class-wpcpm-icons.php', 'class-wpcpm-resources.php' ) ) );
ck( 'and it is a line drawing like its neighbours: 24 by 24, stroked in the text\'s color, not filled', preg_match( '#^<svg class="wpcpm-icon wpcpm-icon--bookmark" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1\.6" [^>]*aria-hidden="true" focusable="false"><path d="[^"]+"/></svg>$#', WPCPM_Icons::svg( 'bookmark', 20 ) ), 1 );

echo $fails ? "\n$fails FAILED ($total checks)\n" : "\nall $total checks passed\n";
exit( $fails ? 1 : 0 );
