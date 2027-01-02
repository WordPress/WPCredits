<?php
/**
 * The report form: the two field sets, and what may be written to Airtable.
 *
 * **The field lists are pinned here on purpose.** Airtable exposes no way to read a view's visible
 * fields, so the forms are maintained by hand, in the tracks' definitions, and read here as the site
 * reads them: compiled, through `WPCPM_Student_Report_Form::fields()` (bin/stubs/compiled-seeds.php).
 * That makes them the kind of thing that drifts silently - a field renamed in the base, or one
 * dropped from a view, shows up as a box nobody fills in rather than as an error. Asserting the exact
 * names against what the program said the views hold turns that into a test failure.
 *
 * The other half is `clean()`. Every value goes to a live Airtable PATCH, and **one unusable value
 * fails the whole request** - so a mistyped grade must not be able to take the other twenty-one
 * answers down with it, and "cleared" must never be confused with "rejected".
 *
 * Run from the plugin root:  php bin/test-report-form.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/all-post-meta.php';

define( 'ABSPATH', __DIR__ . '/' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'MINUTE_IN_SECONDS', 60 );

$GLOBALS['opts']  = array();
$GLOBALS['umeta'] = array();

class WP_Error {
	private $code, $message, $data;
	public function __construct( $c = '', $m = '', $d = '' ) { $this->code = $c; $this->message = $m; $this->data = $d; }
	public function get_error_message() { return $this->message; }
	public function get_error_code() { return $this->code; }
	public function get_error_data( $c = '' ) { return $this->data; }
}
class WP_User {
	public $ID = 0, $display_name = '', $user_email = 'example@example.org';
	public function __construct( $id = 0 ) { $this->ID = $id; }
	public function exists() { return $this->ID > 0; }
}
class WP_Post {
	public $ID = 0, $post_type = '', $post_status = 'publish', $post_author = '0', $post_title = '', $post_name = '', $post_content = '';
}

function is_wp_error( $t ) { return $t instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; }
function _x( $s, $c, $d = null ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_attr__( $s, $d = null ) { return esc_html( $s ); }
function esc_textarea( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_url( $s ) { return $s; }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
// Close enough to WordPress's own for what is asserted here: strip what an address cannot contain,
// then answer whether what is left is one.
function sanitize_email( $s ) { return trim( preg_replace( '/[^a-zA-Z0-9.!#$%&\'*+\/=?^_`{|}~@\-]/', '', (string) $s ) ); }
function is_email( $s ) { return (bool) filter_var( (string) $s, FILTER_VALIDATE_EMAIL ); }
function sanitize_textarea_field( $s ) { return trim( (string) $s ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); }
function absint( $v ) { return abs( (int) $v ); }
// Kept, so the listeners a class hooks run when an action is fired (`do_action()`, below); nothing fires one but the
// enrollments' store, which the checks of the site's own record load.
function add_action( $hook = '', $callback = null, $priority = 10, $accepted = 1 ) { $GLOBALS['wp_hooks'][ (string) $hook ][] = array( $callback, (int) $accepted ); }
function trailingslashit( $s ) { return rtrim( (string) $s, '/\\' ) . '/'; }
function untrailingslashit( $s ) { return rtrim( (string) $s, '/' ); }
function home_url( $p = '' ) { return 'https://example.test' . $p; }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( (string) $u ); }
function number_format_i18n( $n, $d = 0 ) { return (string) round( $n, $d ); }
function human_time_diff( $a, $b = 0 ) { return '2 hours'; }
function wp_date( $f, $t = null ) { return gmdate( $f, null === $t ? time() : $t ); }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ] ); return true; }
function get_transient( $k ) { return $GLOBALS['opts'][ 'T_' . $k ] ?? false; }
function set_transient( $k, $v, $e = 0 ) { $GLOBALS['opts'][ 'T_' . $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['opts'][ 'T_' . $k ] ); return true; }
// Each key read is kept in `$GLOBALS['meta_reads']` while it is an array, so a check can say what a save read.
function get_user_meta( $id, $k, $single = false ) { if ( isset( $GLOBALS['meta_reads'] ) && is_array( $GLOBALS['meta_reads'] ) ) { $GLOBALS['meta_reads'][] = $k; } return $GLOBALS['umeta'][ (int) $id ][ $k ] ?? ''; }
// Each write is kept in `$GLOBALS['meta_log']` while it is an array, so a check can compare what a save wrote.
function update_user_meta( $id, $k, $v ) { if ( isset( $GLOBALS['meta_log'] ) && is_array( $GLOBALS['meta_log'] ) ) { $GLOBALS['meta_log'][] = array( (int) $id, $k, $v ); } $GLOBALS['umeta'][ (int) $id ][ $k ] = $v; return true; }
// The flash slashes what it writes for core's user meta, which unslashes it; this one keeps what it
// is handed, so the slash is the identity here (bin/test-flash.php holds the flash to core's).
function wp_slash( $v ) { return $v; }
defined( 'WPCPM_PLUGIN_URL' ) || define( 'WPCPM_PLUGIN_URL', 'https://example.test/wp-content/plugins/wpcredits-program-manager/' );
defined( 'WPCPM_VERSION' ) || define( 'WPCPM_VERSION', 'test' );
function wp_enqueue_style( $h ) { $GLOBALS['styles'][] = $h; }
function get_users( $a = array() ) { return array(); }
function get_user_by( $f, $v ) { return new WP_User( (int) $v ); }
function get_current_user_id() { return $GLOBALS['uid'] ?? 0; }
function is_user_logged_in() { return ! empty( $GLOBALS['uid'] ); }
require_once __DIR__ . '/stubs/caps.php';
function is_admin() { return false; }
// The posts and their meta, as the checks of the site's own record store them (`$GLOBALS['posts']`, and one row per
// value in `$GLOBALS['pmeta']`): empty until then, so every check before them reads no post, as it always did.
$GLOBALS['posts'] = array();
$GLOBALS['pmeta'] = array();
function get_post( $id = null ) { return is_object( $id ) ? $id : ( $GLOBALS['posts'][ (int) $id ] ?? null ); }
function get_post_meta( $id, $k = '', $single = false ) { if ( '' === $k ) { return wpcpm_test_all_meta( $id ); } $rows = $GLOBALS['pmeta'][ (int) $id ][ $k ] ?? array(); return $single ? ( array() === $rows ? '' : $rows[0] ) : $rows; }
/**
 * The query, as far as the record's readers ask it: by type, status, author or `author__in`, and one meta pair or a
 * meta key that exists, in post ID order, IDs when asked.
 */
function get_posts( $a = array() ) {
	$GLOBALS['get_posts_asked'][] = $a;
	$out = array();
	foreach ( $GLOBALS['posts'] as $post ) {
		if ( isset( $a['post_type'] ) && ! in_array( $post->post_type, (array) $a['post_type'], true ) ) {
			continue;
		}
		if ( isset( $a['post_status'] ) && 'any' !== $a['post_status'] && ! in_array( $post->post_status, (array) $a['post_status'], true ) ) {
			continue;
		}
		if ( isset( $a['author'] ) && (int) $post->post_author !== (int) $a['author'] ) {
			continue;
		}
		if ( isset( $a['author__in'] ) && ! in_array( (int) $post->post_author, array_map( 'intval', (array) $a['author__in'] ), true ) ) {
			continue;
		}
		if ( isset( $a['meta_key'] ) ) {
			$rows = $GLOBALS['pmeta'][ $post->ID ][ $a['meta_key'] ] ?? array();
			if ( array() === $rows || ( isset( $a['meta_value'] ) && ! in_array( strtolower( (string) $a['meta_value'] ), array_map( static function ( $r ) { return is_scalar( $r ) ? strtolower( (string) $r ) : ''; }, $rows ), true ) ) ) {
				continue;
			}
		}
		$out[] = $post;
	}
	usort( $out, static function ( $x, $y ) { return $x->ID - $y->ID; } );
	return 'ids' === ( $a['fields'] ?? '' ) ? array_map( static function ( $p ) { return $p->ID; }, $out ) : $out;
}
function wp_next_scheduled( $h ) { return false; }
function wp_schedule_single_event() {} function wp_clear_scheduled_hook() {}
function wp_json_encode( $v ) { return json_encode( $v ); }
function wp_create_nonce( $a = -1 ) { return 'nonce'; }
function wp_nonce_field( $a = -1, $n = '_wpnonce', $r = true, $echo = true ) {
	$field = sprintf( '<input type="hidden" name="%s" value="%s" />', $n, wp_create_nonce( $a ) );

	if ( $echo ) {
		echo $field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Test double.
	}

	return $field;
}

/**
 * Honors the protocol allow-list, so the URL assertions are not vacuous.
 *
 * A pass-through stub here once made a security assertion prove nothing, which is the reason this
 * is spelled out rather than returning its input.
 */
function esc_url_raw( $url, $protocols = null ) {
	$url    = trim( (string) $url );
	$scheme = strtolower( (string) parse_url( $url, PHP_URL_SCHEME ) );

	if ( null !== $protocols && ! in_array( $scheme, (array) $protocols, true ) ) {
		return '';
	}

	return $url;
}

// Needed once the Developer Track's checkbox field renders live, in `$edit` below (phase two of
// the type review, 1.94.6): the consent box still goes through the real `checked()` call.
function checked( $a, $b = true, $echo = true ) { $r = ( (string) $a === (string) $b ) ? ' checked="checked"' : ''; if ( $echo ) { echo $r; } return $r; }
// The Designer Track's select control, which the preview is the first render here to reach: core's
// selected() prints ` selected='selected'` when the two are equal, compared as strings.
function selected( $selected, $current = true, $echo = true ) { $out = (string) $selected === (string) $current ? " selected='selected'" : ''; if ( $echo ) { echo $out; } return $out; }
function wp_kses_post( $s ) { return $s; }

// Declares add_filter() and apply_filters(), which run what is hooked: the forms and the program map
// are the compiled tracks', reached through their filters.
require_once __DIR__ . '/stubs/compiled-seeds.php';
require_once __DIR__ . '/../includes/class-wpcpm-roles.php';
require_once __DIR__ . '/../includes/class-wpcpm-settings.php';
require_once __DIR__ . '/../includes/class-wpcpm-flash.php';
require_once __DIR__ . '/../includes/class-wpcpm-airtable.php';
require_once __DIR__ . '/../includes/class-wpcpm-program.php';
require_once __DIR__ . '/../includes/class-wpcpm-icons.php';
require_once __DIR__ . '/../includes/class-wpcpm-contribution-teams.php';
require_once __DIR__ . '/../includes/class-wpcpm-wporg-profile.php';
require_once __DIR__ . '/../includes/class-wpcpm-mail.php';
require_once __DIR__ . '/../includes/tools/class-wpcpm-handbook-assistant.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-mentors-sync.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-students-sync.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-people-keys.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-mentor-notes.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-mentor-calls.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-students-dashboard.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-enrollment-states.php';
// The mentee lists the report route reads to tell a mentor's own student from anybody else's.
require_once __DIR__ . '/../includes/modules/class-wpcpm-mentors-dashboard.php';
require_once __DIR__ . '/../includes/class-wpcpm-field-value.php';
// The refusal message for a screenshot quotes the shared image rules by name.
require_once __DIR__ . '/../includes/class-wpcpm-image-upload.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-student-activity.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-student-report-form.php';
// The face the student's identity block draws, and the part it asks for the first letter.
require_once __DIR__ . '/../includes/class-wpcpm-ui.php';
require_once __DIR__ . '/../includes/class-wpcpm-report-card-frame.php';

// The four original tracks as the site runs them, compiled from their seeds: every form below is
// the compiled one, reached as the site reaches it (bin/stubs/compiled-seeds.php).
WPCPM_Tracks::init();
wpcpm_seed_compiled_options( $GLOBALS['opts'] );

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
 * Run the private validator.
 *
 * @param mixed $raw  Posted value.
 * @param array $spec Field spec.
 * @return array{0:bool,1:mixed}
 */
function clean( $raw, array $spec ) {
	static $method = null;

	if ( null === $method ) {
		$method = new ReflectionMethod( 'WPCPM_Student_Report_Form', 'clean_result' );

		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}
	}

	$result = $method->invoke( null, $raw, $spec );

	return array( $result['ok'], $result['value'] );
}

echo "=== The two field sets, exactly as the program specified them ===\n";

// Written out rather than derived. A list generated from the implementation would agree with
// whatever the implementation happened to contain, which is the one thing this must not do.
$sensei_expected = array(
	'Hours',
	'WordPress Profile',
	'Slack Name',
	'Open source basics and WordPress - final grade',
	'How decisions are made in the WordPress project - final grade',
	'Community meeting etiquette - final grade',
	'Writing in the WordPress voice - final grade',
	'Basic principles of conflict resolution - final grade',
	'Beginner WordPress User - final grade',
	'Intermediate WordPress User - final grade',
	'Advance WordPress User - final grade',
	'Beginner WordPress Developer',
	'Intermediate Theme Developer',
	'Beginner WordPress Designer',
	'Main Contribution Team',
	'Contribution Project Summary',
	'Personal Website URL',
	'Post Reflection: Building Your Personal Website',
	'Slack/GitHub/Blog WordPress Community meetings/discussions',
	'Post Reflection: Choosing Your Team and Project',
	'Post Reflection: Your First Contribution',
	'Post Reflection: Halfway Check-In',
	'WP event participation URL',
	'Closing post URL',
);

$fifty_expected = array(
	'Hours',
	'WordPress Profile',
	'Slack Name',
	'Open source basics and WordPress - final grade',
	'How decisions are made in the WordPress project - final grade',
	'Basic principles of conflict resolution - final grade',
	'Main Contribution Team',
	'Contribution Project Summary',
	'Slack/GitHub/Blog WordPress Community meetings/discussions',
	'Final Contribution Project Report',
	'Personal Website URL',
);

$sensei = array_keys( WPCPM_Student_Report_Form::fields( '150h' ) );
$fifty  = array_keys( WPCPM_Student_Report_Form::fields( '50h' ) );

sort( $sensei );
sort( $fifty );

$want_sensei = $sensei_expected;
$want_fifty  = $fifty_expected;
sort( $want_sensei );
sort( $want_fifty );

ck( 'In Sensei holds exactly its 24 fields', $sensei, $want_sensei );
ck( 'In Sensei 50h holds exactly its 11 fields', $fifty, $want_fifty );

// The contribution team is asked for **here and nowhere else**. It was on the profile editor until
// 1.46.0; two controls writing one Airtable column invited two answers, so the assertion is not that
// it exists but that it exists once. `$profile_src` is read below.
ck( 'contribution teams are on the report form, on both tracks',
    array( in_array( 'Main Contribution Team', $sensei, true ), in_array( 'Main Contribution Team', $fifty, true ) ),
    array( true, true ) );

// It heads the Project section on both, which is where the Airtable form asks it.
$sensei_specs = WPCPM_Student_Report_Form::fields( '150h' );
$fifty_specs  = WPCPM_Student_Report_Form::fields( '50h' );

ck( 'and sits in the project group',
    array( $sensei_specs['Main Contribution Team']['group'], $fifty_specs['Main Contribution Team']['group'] ),
    array( 'project', 'project' ) );

// Above "What you contributed" - the order the fields are declared in is the order they render in.
$order = static function ( array $specs, $name ) {
	return array_search( $name, array_keys( $specs ), true );
};

ck( 'above the project description, on both tracks',
    array(
        $order( $sensei_specs, 'Main Contribution Team' ) < $order( $sensei_specs, 'Contribution Project Summary' ),
        $order( $fifty_specs, 'Main Contribution Team' ) < $order( $fifty_specs, 'Contribution Project Summary' ),
    ),
    array( true, true ) );

// The other half of "once": nothing else may offer it. The profile editor did, and was deleted
// when its last three fields moved here - so the assertion is that the file itself is gone, which
// is the only way "asked once" can be guaranteed rather than hoped for.
ck( 'and the profile editor that used to offer it is gone',
    file_exists( __DIR__ . '/../includes/modules/class-wpcpm-student-profile.php' ), false );

// Company waits for the Sponsors module, which will own it.

ck( 'the sponsor company is not on the report form',
    array( in_array( 'Company ', $sensei, true ), in_array( 'Company ', $fifty, true ) ),
    array( false, false ) );

// `Name` is the student's own and comes from the record; the form never asks it.
//
// `WordPress Profile` and `Slack Name` were on this list until 1.48.0, when the profile editor
// was removed and the form took its three questions over. What has to hold now is the same thing
// that holds for contribution teams: asked here, and nowhere else.
ck( '"Name" is on neither form',
    array( in_array( 'Name', $sensei, true ), in_array( 'Name', $fifty, true ) ),
    array( false, false ) );

ck( 'the contact lessons open Onboarding on both tracks',
    array(
        $sensei_specs['WordPress Profile']['group'],
        $sensei_specs['Slack Name']['group'],
        $order( $sensei_specs, 'WordPress Profile' ) < $order( $sensei_specs, 'Open source basics and WordPress - final grade' ),
        $fifty_specs['WordPress Profile']['group'],
    ),
    array( 'onboarding', 'onboarding', true, 'onboarding' ) );

// The profile editor is gone, so nothing else writes these three columns.
ck( 'the profile editor no longer exists',
    file_exists( __DIR__ . '/../includes/modules/class-wpcpm-student-profile.php' ), false );

// Deprecated columns, deliberately left out.
ck( 'nothing marked (DELETED) is offered',
    count( preg_grep( '/DELETED/', array_merge( $sensei, $fifty ) ) ), 0 );

// Computed columns cannot be written at all, so offering one would guarantee a failed save.
foreach ( array( 'Personal link', '50h personal link', "Mentor's email" ) as $computed ) {
	ck( sprintf( 'the computed "%s" is not offered', $computed ),
	    in_array( $computed, array_merge( $sensei, $fifty ), true ), false );
}

// It was 50h-only until 1.47.0, which was the 50-hour form having been built first rather than a
// difference between the courses. Both ask it.
ck( 'conflict resolution is asked on both tracks',
    array(
        in_array( 'Basic principles of conflict resolution - final grade', $fifty, true ),
        in_array( 'Basic principles of conflict resolution - final grade', $sensei, true ),
    ),
    array( true, true ) );

// Between the voice course and the three user levels, which is the order the long form uses.
ck( 'and sits between the voice course and the user levels',
    array(
        $order( $sensei_specs, 'Writing in the WordPress voice - final grade' )
            < $order( $sensei_specs, 'Basic principles of conflict resolution - final grade' ),
        $order( $sensei_specs, 'Basic principles of conflict resolution - final grade' )
            < $order( $sensei_specs, 'Beginner WordPress User - final grade' ),
    ),
    array( true, true ) );

// Onboarding is four runs, and each says what it is with a heading over its first field: a
// lesson sub-heading or the lead-in sentence (1.94.3; until then two of them were marked by a
// note under their last field, which read as an orphan). The assertion is that none of them is
// unmarked - a run with nothing over it reads as a continuation of the one above it, which is
// how the marks and the two contact questions ran together before 1.52.0.
ck( 'every run in Onboarding is marked by a heading over its first field',
    array(
        isset( $sensei_specs['Open source basics and WordPress - final grade']['subgroup'] ),
        isset( $sensei_specs['Beginner WordPress User - final grade']['lead'] ),
        isset( $sensei_specs['Beginner WordPress Developer']['lead'] ),
        isset( $sensei_specs['Personal Website URL']['subgroup'] ),
        isset( $sensei_specs['Advance WordPress User - final grade']['note'] ) || isset( $sensei_specs['Beginner WordPress Designer']['note'] ),
    ),
    array( true, true, true, true, false ) );

ck( 'the final project report belongs to the 50h track alone',
    array(
        in_array( 'Final Contribution Project Report', $fifty, true ),
        in_array( 'Final Contribution Project Report', $sensei, true ),
    ),
    array( true, false ) );

ck( 'the reflection posts belong to In Sensei alone',
    count( preg_grep( '/^Post Reflection/', $fifty ) ), 0 );

echo "\n=== Every field belongs to a group ===\n";

// The form renders group by group, so a field with an unknown group is a field that renders
// nowhere - invisible on the page and impossible to fill in, with nothing to show it went missing.
$groups = array_keys( WPCPM_Student_Report_Form::groups() );

foreach ( array( 'In Sensei' => '150h', 'In Sensei 50h' => '50h', 'Developer Track' => 'dev', 'Designer Track' => 'design' ) as $label => $track ) {
	$orphans = array();

	foreach ( WPCPM_Student_Report_Form::fields( $track ) as $name => $spec ) {
		if ( ! isset( $spec['group'] ) || ! in_array( $spec['group'], $groups, true ) ) {
			$orphans[] = $name;
		}
	}

	ck( sprintf( 'every %s field is in a declared group', $label ), $orphans, array() );
}

// A group with a legend but no fields would draw an empty box.
ck( 'the 50h form has no reflection posts group',
    count( array_filter( WPCPM_Student_Report_Form::fields( '50h' ), static function ( $spec ) { return 'posts' === $spec['group']; } ) ),
    0 );

echo "\n=== Numbers: cleared is not the same as rejected ===\n";

$grade = array( 'label' => 'A grade', 'type' => 'number', 'step' => '0.01', 'min' => 0, 'max' => 100 );
$hours = array( 'label' => 'Hours', 'type' => 'number', 'step' => '1', 'min' => 0, 'max' => 10000 );

ck( 'a grade with decimals is kept to two places', clean( '87.456', $grade ), array( true, 87.46 ) );
ck( 'a whole number stays whole', clean( '120', $hours ), array( true, 120 ) );
ck( 'hours are rounded, not truncated', clean( '119.7', $hours ), array( true, 120 ) );

// The distinction the first draft got wrong: an empty box clears the column, and Airtable clears a
// number with null. Returning "reject" here would have left a stale grade on the record for ever.
ck( 'an empty box clears the column', clean( '', $grade ), array( true, null ) );

ck( 'a comma decimal is understood', clean( '87,5', $grade ), array( true, 87.5 ) );
ck( 'words are refused, not sent as zero', clean( 'eighty-seven', $grade ), array( false, null ) );
ck( 'a grade above 100 is refused', clean( '101', $grade ), array( false, null ) );
ck( 'a negative grade is refused', clean( '-1', $grade ), array( false, null ) );
ck( 'an array where a number belongs is refused', clean( array( 5 ), $grade ), array( false, null ) );

echo "\n=== URLs ===\n";

$url = array( 'label' => 'A link', 'type' => 'url' );

ck( 'a scheme-less address gets https', clean( 'example.com/post', $url ), array( true, 'https://example.com/post' ) );
ck( 'a real URL is left alone', clean( 'http://example.com/x', $url ), array( true, 'http://example.com/x' ) );
ck( 'an empty box clears it', clean( '', $url ), array( true, '' ) );

// The reason `WPCPM_Field_Value::clean_url()` exists rather than trusting the browser: a javascript: URL must not
// survive, and prefixing it with https would be worse than dropping it.
ck( 'a javascript: URL does not survive: refused, not emptied on the quiet (1.123.59)', clean( 'javascript:alert(1)', $url ), array( false, null ) );
ck( 'words with a space, or a host with no dot, are not an address: refused, the typing kept for the student to fix (1.123.59)', array( clean( 'my site', $url ), clean( 'mysite', $url ) ), array( array( false, null ), array( false, null ) ) );
ck( 'and the field says what to give', WPCPM_Student_Report_Form::problem_text( 'bad_url', $url ), 'Enter a web address such as example.com.' );

// The first question of every track says "Your profile page, or just your username.", so a username is an answer to it,
// kept as the profile's address; to any other question of an address it still is not one.
$profile_of = static function ( $typed, $name = 'WordPress Profile' ) {
	$method = new ReflectionMethod( 'WPCPM_Student_Report_Form', 'clean_posted' );
	if ( PHP_VERSION_ID < 80100 ) { $method->setAccessible( true ); }
	$done = $method->invoke( null, array( $name => array( 'label' => 'A link', 'type' => 'url' ) ), array( WPCPM_Student_Report_Form::key( $name ) => $typed ), 'form' );
	return array_key_exists( $name, $done['cells'] ) ? $done['cells'][ $name ] : $done['problems'];
};
$profile_no = array( WPCPM_Student_Report_Form::key( 'WordPress Profile' ) => 'Enter the address of your WordPress.org profile page, or your username alone.' );
ck( 'the profile question takes a username, with or without an @, in any case', array( $profile_of( 'student-one' ), $profile_of( ' @Student-One ' ), $profile_of( 'mentor-two' ) ), array( 'https://profiles.wordpress.org/student-one/', 'https://profiles.wordpress.org/student-one/', 'https://profiles.wordpress.org/mentor-two/' ) );
ck( 'and a profile page as it was typed', array( $profile_of( 'https://profiles.wordpress.org/student-one/' ), $profile_of( 'profiles.wordpress.org/student-one' ), $profile_of( '' ) ), array( 'https://profiles.wordpress.org/student-one/', 'https://profiles.wordpress.org/student-one', '' ) );
ck( 'but not words, or no name at all', array( $profile_of( 'student one' ), $profile_of( '@' ), $profile_of( '...' ) ), array( $profile_no, $profile_no, $profile_no ) );
// 43 students pasted the address of the page where they edit their profile: it opens for nobody else.
ck( 'while the address of one of the profile\'s own pages becomes the profile\'s', array( $profile_of( 'https://profiles.wordpress.org/Student-One/profile/edit/group/1/' ), $profile_of( 'profiles.wordpress.org/student-one/profile/edit/group/3/?screen=home' ), $profile_of( ' https://profiles.wordpress.org/student-one/profile ' ), $profile_of( 'https://profiles.wordpress.org' . '/profile/edit/group/1/' ) ), array( 'https://profiles.wordpress.org/student-one/', 'https://profiles.wordpress.org/student-one/', 'https://profiles.wordpress.org/student-one/', 'https://profiles.wordpress.org' . '/profile/edit/group/1/' ) );
ck( 'and a host on its own is nobody\'s username', $profile_of( 'profiles.wordpress.org' ), 'https://profiles.wordpress.org' );
ck( 'a username is no answer to another question of an address', $profile_of( 'student-one', 'Closing post URL' ), array( WPCPM_Student_Report_Form::key( 'Closing post URL' ) => 'Enter a web address such as example.com.' ) );

echo "\n=== Form keys ===\n";

// Airtable names contain spaces, slashes and colons, and one ends in a space. The key has to be
// stable and survive a round trip through a form.
$keys = array();

foreach ( array_keys( WPCPM_Student_Report_Form::fields( 'design' ) + WPCPM_Student_Report_Form::fields( '150h' ) ) as $name ) {
	$keys[] = WPCPM_Student_Report_Form::key( $name );
}

ck( 'every field has a distinct key', count( array_unique( $keys ) ), count( $keys ) );
ck( 'keys are safe in a form name', count( preg_grep( '/^[a-z0-9]+$/', $keys ) ), count( $keys ) );
ck( '"Company " and "Company" would not collide',
    WPCPM_Student_Report_Form::key( 'Company ' ) === WPCPM_Student_Report_Form::key( 'Company' ), false );

echo "\n=== Read only ===\n";

/*
 * **This is the half that shipped wrong.** The form was gated on `user_can_edit()` alone, which is
 * true for a program manager - so a manager opening a report from a *mentor's* page got live boxes
 * and a Save button over somebody else's answers. The capability says who may ever edit; the view
 * says whether this place is one where editing happens, and on a mentee card it is not.
 *
 * Asserted on the markup rather than on the flag, because "disabled" that reaches one field type
 * and not another looks read only until somebody types in the box it missed.
 *
 * Since 1.94.6 a read-only field is a label-and-value row, not a disabled box: `$read` below has
 * no `<input>` or `<textarea>` left at all except the team tiles, which stay behind - disabled -
 * so the chosen teams still show as a group. `body()` renders the Developer Track on purpose: it
 * is the one track with a checkbox field. The one type it does not reach is the richtext field,
 * which only the 50h track has, so `body_50h()` renders that track read only as well; between
 * them the two cover every control type `render_read_only()` has a branch for.
 */
$record = 'recStudent0000001';
$sid    = 7;

$GLOBALS['umeta'][ $sid ][ WPCPM_Students_Sync::META_RECORD_ID ] = $record;

// Seeded through the cache `values()` reads first, so nothing here reaches Airtable. `Slack Name`
// and `Personal Website URL` are real Airtable columns - the other two keys here are not, and are
// never read by any field this form asks for - so those two are the fields below with a value to
// show rather than "Not filled in", which is what tells the two states apart in the read-only
// card. `Personal Website URL`'s value is schemeless, the way Airtable actually stores a url
// column, which is what the read-only card's link branch must add a scheme to before it links out.
set_transient(
	'wpcpm_report_' . md5( $record ),
	array(
		'Total hours'          => 42,
		'Personal Website URL' => 'example.org/me',
		'Contribution to'      => array( 'recTeam0000000001' ),
		'Slack Name'           => 'creditsstudent',

		// The 50h track's one richtext field, read by `body_50h()` below. Two lines, because
		// that column holds what a student typed into a textarea rather than markup: the
		// paragraphs are newlines, and a reader has to get them back.
		'Final Contribution Project Report' => "First paragraph.\nSecond paragraph.",
	)
);

// More teams than the read-only card could show by luck: the twenty-some teams Make WordPress
// actually has, so counting more than twenty tiles in the read-only view is a real assertion
// rather than one that would have passed with a single team.
$fake_teams = array();

foreach ( array(
	'Documentation', 'Design', 'Marketing', 'Meta', 'Mobile', 'Plugins', 'Polyglots', 'Security',
	'Support', 'Test', 'Theme Review', 'Themes', 'Training', 'TV', 'Accessibility', 'Community',
	'Core', 'Hosting', 'Openverse', 'Performance', 'Photos', 'Sustainability', 'CLI', 'Trademark',
) as $n => $name ) {
	$fake_teams[ sprintf( 'recTeam%010d', $n + 1 ) ] = $name;
}

update_option(
	WPCPM_Mentors_Sync::OPT_LOOKUPS,
	array( 'v' => WPCPM_Mentors_Sync::LOOKUPS_VERSION, 'teams' => $fake_teams )
);

/**
 * Render one report body.
 *
 * @param bool $read_only Whether the view forces a record rather than a form.
 * @param bool $manager   Whether the viewer holds the manage capability.
 * @return string
 */
function body( $read_only, $manager ) {
	global $sid;

	$GLOBALS['uid']  = 99;      // Somebody other than the student.
	$GLOBALS['caps'] = $manager;

	$method = new ReflectionMethod( 'WPCPM_Student_Report_Form', 'render_body' );

	if ( PHP_VERSION_ID < 80100 ) {
		$method->setAccessible( true );
	}

	ob_start();
	$method->invoke(
		null,
		new WP_User( $sid ),
		array( 'is_50h' => false, 'record_id' => $GLOBALS['rec'], 'program' => WPCPM_Program::STATUS_DEV ),
		$read_only
	);

	return (string) ob_get_clean();
}

/**
 * Render the 50h track's report body, read only.
 *
 * The track matters because `render_body()` picks its fields from the program row, and the
 * richtext field - the final project report - is on this track alone.
 *
 * @return string
 */
function body_50h() {
	global $sid;

	$GLOBALS['uid']  = 99;      // Somebody other than the student.
	$GLOBALS['caps'] = true;

	$method = new ReflectionMethod( 'WPCPM_Student_Report_Form', 'render_body' );

	if ( PHP_VERSION_ID < 80100 ) {
		$method->setAccessible( true );
	}

	ob_start();
	$method->invoke(
		null,
		new WP_User( $sid ),
		array( 'is_50h' => true, 'record_id' => $GLOBALS['rec'], 'program' => WPCPM_Program::STATUS_50H ),
		true
	);

	return (string) ob_get_clean();
}

$GLOBALS['rec'] = $record;

$read = body( true, true );   // A manager reading a mentor's page: the worst case.
$edit = body( false, true );  // The same manager on the student's own card.

require_once __DIR__ . '/../includes/class-wpcpm-form-errors.php';

// Keep the report's complete form contract across the surface switch.
function rf_report_contract( $html ) {
	$doc = new DOMDocument();
	@$doc->loadHTML( '<?xml encoding="UTF-8">' . $html );
	$out = array();
	foreach ( $doc->getElementsByTagName( '*' ) as $node ) {
		if ( ! in_array( $node->tagName, array( 'form', 'input', 'textarea', 'select', 'option', 'button' ), true ) ) {
			continue;
		}
		$row = array( 'tag' => $node->tagName );
		foreach ( array( 'name', 'id', 'type', 'value', 'method', 'action', 'enctype', 'form', 'min', 'max', 'step', 'maxlength', 'rows', 'inputmode', 'autocomplete', 'data-wpcpm-once', 'data-wpcpm-busy', 'data-wpcpm-confirm' ) as $attr ) {
			if ( $node->hasAttribute( $attr ) && ! ( 'id' === $attr && '[]' === substr( $node->getAttribute( 'name' ), -2 ) ) ) {
				$row[ $attr ] = $node->getAttribute( $attr );
			}
		}
		foreach ( array( 'checked', 'selected', 'disabled', 'required' ) as $attr ) {
			$row[ $attr ] = $node->hasAttribute( $attr );
		}
		if ( in_array( $node->tagName, array( 'textarea', 'option', 'button' ), true ) ) {
			$row['text'] = ltrim( $node->textContent, "\n" );
		}
		$out[] = $row;
	}
	return $out;
}
require_once __DIR__ . '/../includes/modules/class-wpcpm-student-feedback.php';
function wp_style_is() { return true; }
function wp_script_is() { return true; }
function wp_enqueue_script() {}
function wp_get_attachment_url() { return $GLOBALS['report_image_url'] ?? ''; }
function wp_get_attachment_image_url() { return wp_get_attachment_url(); }
$rf_view_draw = static function () use ( $sid ) {
	$GLOBALS['uid'] = 99;
	$GLOBALS['caps'] = true;
	$m = new ReflectionMethod( 'WPCPM_Students_Dashboard', 'render_report_form' );
	if ( PHP_VERSION_ID < 80100 ) { $m->setAccessible( true ); }
	ob_start();
	$m->invoke( null, array( 'program' => WPCPM_Program::STATUS_DEV ), new WP_User( $sid ) );
	return (string) ob_get_clean();
};
// The drawings below were recorded before a track could say that a question may stay empty (1.123.146): with the two
// properties that say it taken out of the form, each is the one it was.
$rf_unsaid = static function ( callable $draw ) {
	$at    = WPCPM_Tracks::OPT_FIELDS_PREFIX . 'dev';
	$saved = $GLOBALS['opts'][ $at ];
	foreach ( $GLOBALS['opts'][ $at ] as $name => $spec ) {
		unset( $GLOBALS['opts'][ $at ][ $name ]['optional'], $GLOBALS['opts'][ $at ][ $name ]['one_answer'] );
	}
	WPCPM_Tracks::flush();
	$html                    = $draw();
	$GLOBALS['opts'][ $at ] = $saved;
	WPCPM_Tracks::flush();
	return $html;
};
// Each row has an address of its own since "Find it faster" (1 January 2027); the drawings are otherwise the ones they were.
$rf_no_ids = static function ( string $html ): string { return (string) preg_replace( '/ id="wpcpm-report-row-[^"]+"/', '', $html ); };
$rf_view_legacy = $rf_view_draw();
ck( 'Report form view legacy bytes match base', md5( $rf_no_ids( $rf_unsaid( $rf_view_draw ) ) ), '313b31e748a0d39fc90a1e29c379a8ff' );
$rf_report_legacy = body( false, true );
ck( 'report form legacy bytes match base', md5( $rf_report_legacy ), 'b0408a864953f2e9fa978d16e76e359c' );
WPCPM_UI::set_live( array( 'administrator', 'institution' ) );
WPCPM_UI::enter( 'report-cards' );
ck( 'report form disabled surface preserves legacy bytes', body( false, true ), $rf_report_legacy );
ck( 'Report form view disabled surface preserves legacy bytes', $rf_view_draw(), $rf_view_legacy );
WPCPM_UI::leave();
WPCPM_UI::set_live( array( 'report-cards', 'administrator', 'institution' ) );
foreach ( array( '', 'administrator', 'institution' ) as $surface ) {
	WPCPM_UI::enter( $surface );
	ck( 'report form other surface preserves legacy bytes: ' . $surface, body( false, true ), $rf_report_legacy );
	ck( 'Report form view other surface preserves legacy bytes: ' . $surface, $rf_view_draw(), $rf_view_legacy );
	WPCPM_UI::leave();
}
WPCPM_UI::enter( 'report-cards' );
$rf_report_parts = body( false, true );
$rf_view_parts = $rf_view_draw();
ck( 'Report form view uses shared block and keeps its anchor', strpos( $rf_view_parts, '<section class="wpcpm-ui-block" id="wpcpm-report-form">' ) === 0, true );
ck( 'Report form view uses shared heading', strpos( $rf_view_parts, '<h3 class="wpcpm-ui-h">Report form</h3>' ) !== false, true );
ck( 'report contribution teams use shared choices', strpos( $rf_report_parts, 'wpcpm-ui-choices__legend' ) !== false, true );
ck( 'report form uses shared fields', strpos( $rf_report_parts, 'wpcpm-ui-field__control' ) !== false, true );
ck( 'report form uses shared save action', strpos( $rf_report_parts, '<button type="submit" class="wpcpm-btn"' ) !== false, true );
foreach ( rf_report_contract( $rf_report_legacy ) as $index => $control ) {
	ck( 'report form posted control unchanged: ' . $index . ' ' . ( $control['name'] ?? $control['tag'] ), rf_report_contract( $rf_report_parts )[ $index ] ?? null, $control );
}
ck( 'report form control count unchanged', count( rf_report_contract( $rf_report_parts ) ), count( rf_report_contract( $rf_report_legacy ) ) );
if ( function_exists( 'wpcpm_layout_keep' ) ) {
	wpcpm_layout_keep( 'Student Report form: editable questions', '<section class="wpcpm-ui-block">' . $rf_report_parts . '</section>', 'student' );
}
ob_start();
$rf_image_method = new ReflectionMethod( 'WPCPM_Student_Report_Form', 'render_field' );
if ( PHP_VERSION_ID < 80100 ) { $rf_image_method->setAccessible( true ); }
$rf_image_method->invoke( null, 'Example screenshot', array( 'type' => 'image', 'label' => 'Example screenshot' ), '', true );
$rf_image_parts = ob_get_clean();
ck( 'report screenshot uses shared file control', strpos( $rf_image_parts, 'wpcpm-ui-file__input' ) !== false, true );
ob_start();
$rf_image_method->invoke( null, 'Example screenshot', array( 'type' => 'image', 'label' => 'Example screenshot', 'required' => true ), '', true, array( 'problems' => array( WPCPM_Student_Report_Form::key( 'Example screenshot' ) => 'Example refusal' ) ) );
$rf_refused_image = ob_get_clean();
ck( 'required screenshot keeps its refusal and partial saves', strpos( $rf_refused_image, 'aria-invalid="true"' ) !== false && strpos( $rf_refused_image, '>Required<' ) !== false && preg_match( '/\srequired(?:[ >])/', $rf_refused_image ) === 0, true );
ob_start();
$rf_image_method->invoke( null, 'Example team', array( 'type' => 'team', 'label' => 'Example team' ), '', true, array( 'problems' => array( WPCPM_Student_Report_Form::key( 'Example team' ) => 'Example refusal' ) ) );
$rf_refused_team = ob_get_clean();
ck( 'team choices keep the refusal sentence', strpos( $rf_refused_team, 'Example refusal' ) !== false, true );
ob_start();
$rf_image_method->invoke( null, 'Example screenshot', array( 'type' => 'image', 'label' => 'Example screenshot' ), '', false, array( 'problems' => array( WPCPM_Student_Report_Form::key( 'Example screenshot' ) => 'Example refusal' ) ) );
ck( 'read-only screenshot keeps the refusal sentence', strpos( ob_get_clean(), 'Example refusal' ) !== false, true );
$rf_saved_lookups = get_option( WPCPM_Mentors_Sync::OPT_LOOKUPS );
delete_option( WPCPM_Mentors_Sync::OPT_LOOKUPS );
ob_start();
$rf_image_method->invoke( null, 'Example team', array( 'type' => 'team', 'label' => 'Example team' ), '', true, array( 'problems' => array( WPCPM_Student_Report_Form::key( 'Example team' ) => 'Example refusal' ) ) );
ck( 'unavailable team choices keep the refusal sentence', strpos( ob_get_clean(), 'Example refusal' ) !== false, true );
update_option( WPCPM_Mentors_Sync::OPT_LOOKUPS, $rf_saved_lookups );
$GLOBALS['report_image_url'] = 'https://example.org/example.png';
ob_start();
$rf_image_method->invoke( null, 'Example screenshot', array( 'type' => 'image', 'label' => 'Example screenshot' ), '', true, array( 'student' => $sid, 'images' => array( 'Example screenshot' => 1 ) ) );
$rf_stored_image = ob_get_clean();
unset( $GLOBALS['report_image_url'] );
ck( 'report screenshot removal uses shared button and keeps its form, field and value', strpos( $rf_stored_image, 'class="wpcpm-btn wpcpm-btn--quiet wpcpm-btn--danger"' ) !== false && strpos( $rf_stored_image, 'name="field" value="' . WPCPM_Student_Report_Form::key( 'Example screenshot' ) . '" form="wpcpm-report-remove-' . $sid . '"' ) !== false, true );

if ( function_exists( 'wpcpm_layout_keep' ) ) {
	wpcpm_layout_keep( 'Student Report form: view with feedback forms', str_replace( '<details ', '<details open ', $rf_view_parts ), 'student' );
	wpcpm_layout_keep( 'Student Report form: screenshot control', $rf_image_parts, 'student' );
}
WPCPM_UI::leave();
$rf_proof_draw = static function ( $read = false ) use ( $sid ) {
	$GLOBALS['uid'] = 99;
	$GLOBALS['caps'] = true;
	$m = new ReflectionMethod( 'WPCPM_Student_Report_Form', 'render_body' );
	if ( PHP_VERSION_ID < 80100 ) { $m->setAccessible( true ); }
	ob_start();
	$m->invoke( null, new WP_User( $sid ), array( 'program' => WPCPM_Program::STATUS_DEV ), $read, 'own', null, true );
	return (string) ob_get_clean();
};
WPCPM_UI::set_live( array( 'administrator', 'institution' ) );
$rf_proof_legacy = $rf_proof_draw();
ck( 'proof report legacy bytes match base', md5( $rf_no_ids( $rf_unsaid( $rf_proof_draw ) ) ), 'f44f7d41a3aaf9c9bd156fd3b621d8fd' );
ck( 'and what a track says about its questions changes the state of the optional courses\' row and the count, nothing else',
	(string) preg_replace( '/\d+ of \d+ done/', 'N of N done', $rf_unsaid( $rf_proof_draw ) ),
	(string) preg_replace( '/\d+ of \d+ done/', 'N of N done', str_replace( '</span> optional</span>', '</span> to do</span>', $rf_proof_legacy ) ) );
WPCPM_UI::set_live( array( 'report-cards' ) );
WPCPM_UI::enter( 'report-cards' );
$rf_proof_parts = $rf_proof_draw();
ck( 'proof report uses shared disclosures', strpos( $rf_proof_parts, 'wpcpm-ui-fold--inner' ) !== false, true );
ck( 'proof report keeps disclosure state count', substr_count( $rf_proof_parts, '<details' ), substr_count( $rf_proof_legacy, '<details' ) );
// Each row's state is a word, a color and an icon (the owner, 29 December 2026).
preg_match_all( '/<span class="(wpcpm-status[^"]*)">(<svg[^>]*>.*?<\/svg>)?(done|next|to do|optional)<\/span>/s', $rf_proof_parts, $rf_state_tags, PREG_SET_ORDER );
$rf_state_looks = array();
foreach ( $rf_state_tags as $rf_state_tag ) {
	$rf_state_looks[ $rf_state_tag[3] ][ $rf_state_tag[1] . ( false !== strpos( $rf_state_tag[2], '<path d="M4.3 7.2' ) ? ' +tick' : ( false !== strpos( $rf_state_tag[2], '<path d="M2.5 7h9' ) ? ' +arrow' : ( false !== strpos( $rf_state_tag[2], '<rect ' ) ? ' +box' : ' +nothing' ) ) ) ] = true;
}
ksort( $rf_state_looks );
ck( 'proof report: every row says its state, and each state has one look', array( count( $rf_state_tags ), array_map( 'array_keys', $rf_state_looks ) ), array( substr_count( $rf_proof_parts, '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner' ), array_intersect_key( array( 'done' => array( 'wpcpm-status wpcpm-status--green wpcpm-status--icon +tick' ), 'next' => array( 'wpcpm-status wpcpm-status--blue wpcpm-status--icon +arrow' ), 'optional' => array( 'wpcpm-status +nothing' ), 'to do' => array( 'wpcpm-status wpcpm-status--amber wpcpm-status--icon +box' ) ), $rf_state_looks ) ) );
ck( 'proof report: one row is the next one, and rows wait after it', array( isset( $rf_state_looks['next'] ), isset( $rf_state_looks['to do'] ) ), array( true, true ) );
// The owner, 29 December 2026: the alumni program's personal email is optional. A row of the alumni questions alone, as
// the 150h track asks them, says so while empty, is never the next one and never keeps the count short.
$rf_alumni_draw = static function ( array $answers ) use ( $sid ) {
	$fields = array(
		'Example closing post'                   => array( 'type' => 'url', 'label' => 'Example closing post', 'group' => 'wrapup' ),
		WPCPM_Student_Report_Form::ALUMNI_EMAIL => array( 'type' => 'email', 'label' => 'Example alumni email', 'group' => 'wrapup', 'subgroup' => 'Alumni Program' ),
		'Alumni program: mentoring opt-in'       => array( 'type' => 'checkbox', 'label' => 'Example opt-in', 'group' => 'wrapup' ),
	);
	$m = new ReflectionMethod( 'WPCPM_Student_Report_Form', 'render_proofs' );
	if ( PHP_VERSION_ID < 80100 ) { $m->setAccessible( true ); }
	ob_start();
	$m->invoke( null, $fields, $answers, true, array( 'student' => $sid ), false );
	return (string) ob_get_clean();
};
$rf_alumni_empty = $rf_alumni_draw( array( 'Example closing post' => 'https://example.org/post/' ) );
$rf_alumni_given = $rf_alumni_draw( array( 'Example closing post' => 'https://example.org/post/', WPCPM_Student_Report_Form::ALUMNI_EMAIL => 'alum@example.org' ) );
if ( getenv( 'RF_LOOK' ) ) { file_put_contents( getenv( 'RF_LOOK' ), $rf_alumni_empty . $rf_alumni_given . $rf_proof_parts ); }
ck( 'the alumni row left empty reads optional, is not the next one, and the count is full',
	array( strpos( $rf_alumni_empty, '<span class="wpcpm-status">optional</span>' ) !== false, strpos( $rf_alumni_empty, '>next<' ) !== false, strpos( $rf_alumni_empty, '1 of 1 done' ) !== false ), array( true, false, true ) );
ck( 'the alumni row with an email reads done and is counted',
	array( strpos( $rf_alumni_given, '>optional</span>' ) !== false, strpos( $rf_alumni_given, '2 of 2 done' ) !== false ), array( false, true ) );
ck( 'the alumni email\'s label says Optional, and only that one does',
	array( 1 === preg_match( '#Example alumni email\s*<span class="wpcpm-ui-field__need">Optional</span>#', $rf_alumni_empty ), substr_count( $rf_alumni_empty, '>Optional</span>' ) ), array( true, 1 ) );
ck( 'read-only report uses shared value blocks', strpos( $rf_proof_draw( true ), 'wpcpm-ui-intro' ) !== false, true );
$rf_field_method = new ReflectionMethod( 'WPCPM_Student_Report_Form', 'render_field' );
if ( PHP_VERSION_ID < 80100 ) { $rf_field_method->setAccessible( true ); }
$rf_refused_spec = array( 'label' => 'Example grade', 'type' => 'number', 'min' => 0, 'max' => 100, 'required' => true, 'help' => 'Example help' );
ob_start();
$rf_field_method->invoke( null, 'Example grade', $rf_refused_spec, 'invalid', true, array( 'problems' => array( WPCPM_Student_Report_Form::key( 'Example grade' ) => 'Example refusal' ) ) );
$rf_refused_field = ob_get_clean();
ck( 'refused report field uses shared control and keeps typed text', preg_match( '/class="wpcpm-ui-field__control"[^>]*value="invalid"/', $rf_refused_field ) === 1, true );
ck( 'refused report field names its problem first', strpos( $rf_refused_field, 'aria-invalid="true"' ) !== false, true );
ck( 'partial report save has no required browser validation', preg_match( '/\srequired(?:[ >])/', $rf_report_parts ), 0 );
ob_start();
foreach ( array( 'text', 'url', 'email', 'textarea', 'richtext', 'select', 'checkbox' ) as $rf_type ) {
	$rf_long = 'email' === $rf_type ? 'averyveryveryverylongmailboxname1234@example.org' : 'Examplestudentwithaveryveryverylongnamex';
	$rf_field_method->invoke( null, 'Example ' . $rf_type, array( 'label' => 'Example ' . $rf_type, 'type' => $rf_type, 'options' => array( $rf_long ), 'required' => true ), $rf_long, true );
}
$rf_long_fields = ob_get_clean();
ck( 'long report answers use shared text, select and checkbox controls', array( substr_count( $rf_long_fields, 'wpcpm-ui-field__control' ), strpos( $rf_long_fields, 'wpcpm-ui-choice__input' ) !== false ), array( 9, true ) );
$rf_noted_fields = array(
	'Closing post URL' => array(
		'group' => 'wrapup',
		'lead'  => 'Closing post',
		'label' => 'Your closing post',
		'type'  => 'url',
		'note'  => 'Share the published post address.',
	),
	'Event URL'        => array(
		'group' => 'wrapup',
		'label' => 'Event link',
		'type'  => 'url',
	),
);
$rf_groups_method = new ReflectionMethod( 'WPCPM_Student_Report_Form', 'render_groups' );
$rf_proofs_method = new ReflectionMethod( 'WPCPM_Student_Report_Form', 'render_proofs' );
if ( PHP_VERSION_ID < 80100 ) {
	$rf_groups_method->setAccessible( true );
	$rf_proofs_method->setAccessible( true );
}
ob_start();
$rf_groups_method->invoke( null, $rf_noted_fields, array(), true, array(), false );
$rf_noted_grouped = (string) ob_get_clean();
ob_start();
$rf_proofs_method->invoke( null, $rf_noted_fields, array(), true, array(), false );
$rf_noted_proofs = (string) ob_get_clean();
$rf_note_markup  = '<p class="wpcpm-ui-intro wpcpm-ui-intro--muted">Share the published post address.</p>';
$rf_closing_id   = 'id="wpcpm-report-' . WPCPM_Student_Report_Form::key( 'Closing post URL' ) . '"';
$rf_event_id     = 'id="wpcpm-report-' . WPCPM_Student_Report_Form::key( 'Event URL' ) . '"';
ck(
	'grouped report draw on shared parts prints a question note after its field',
	array(
		false !== strpos( $rf_noted_grouped, $rf_note_markup ),
		strpos( $rf_noted_grouped, $rf_closing_id ) < strpos( $rf_noted_grouped, $rf_note_markup ),
		strpos( $rf_noted_grouped, $rf_note_markup ) < strpos( $rf_noted_grouped, $rf_event_id ),
	),
	array( true, true, true )
);
ck(
	'proof-row report draw on shared parts prints a question note after its field',
	array(
		false !== strpos( $rf_noted_proofs, $rf_note_markup ),
		strpos( $rf_noted_proofs, $rf_closing_id ) < strpos( $rf_noted_proofs, $rf_note_markup ),
		strpos( $rf_noted_proofs, $rf_note_markup ) < strpos( $rf_noted_proofs, $rf_event_id ),
	),
	array( true, true, true )
);
$rf_has_browser_required = static function ( $html ) {
	return 1 === preg_match( '/<(?:input|select|textarea)\b[^>]*\srequired(?=[\s>\/])/', (string) $html );
};
$rf_required_controls = array();
foreach ( array( 'text', 'number', 'select', 'textarea' ) as $rf_req_type ) {
	ob_start();
	$rf_field_method->invoke(
		null,
		'Example ' . $rf_req_type,
		array(
			'label'    => 'Example ' . $rf_req_type,
			'type'     => $rf_req_type,
			'options'  => array( 'Example option' ),
			'required' => true,
		),
		'',
		true
	);
	$rf_req_html                         = (string) ob_get_clean();
	$rf_required_controls[ $rf_req_type ] = array(
		! $rf_has_browser_required( $rf_req_html ),
		false !== strpos( $rf_req_html, 'aria-required="true"' ),
		false !== strpos( $rf_req_html, '>Required<' ),
	);
}
ck(
	'required text, number, select and textarea controls omit browser required and carry aria-required',
	array( $rf_required_controls, ! $rf_has_browser_required( $rf_long_fields ) ),
	array(
		array(
			'text'     => array( true, true, true ),
			'number'   => array( true, true, true ),
			'select'   => array( true, true, true ),
			'textarea' => array( true, true, true ),
		),
		true,
	)
);
ob_start();
$rf_field_method->invoke( null, 'Example consent', array( 'label' => 'Example consent', 'type' => 'checkbox', 'required' => true ), '', true );
$rf_req_consent = (string) ob_get_clean();
ob_start();
$rf_field_method->invoke( null, 'Example screenshot', array( 'label' => 'Example screenshot', 'type' => 'image', 'required' => true ), '', true );
$rf_req_screenshot = (string) ob_get_clean();
ck(
	'required consent checkbox and screenshot box carry aria-required without browser required',
	array(
		! $rf_has_browser_required( $rf_req_consent ),
		1 === preg_match( '/<input\b[^>]*\btype="checkbox"[^>]*\baria-required="true"/', $rf_req_consent ),
		! $rf_has_browser_required( $rf_req_screenshot ),
		1 === preg_match( '/<input\b[^>]*\btype="file"[^>]*\baria-required="true"/', $rf_req_screenshot ),
	),
	array( true, true, true, true )
);
ob_start();
$rf_field_method->invoke( null, 'Example CSS', array( 'label' => 'Example CSS', 'type' => 'textarea', 'mono' => true ), '.example { gap: 16px; }', true );
$rf_code_textarea = (string) ob_get_clean();
ck(
	'code textarea on shared parts keeps monospace class and disables spellcheck',
	array(
		1 === preg_match( '/<textarea\b[^>]*\bclass="[^"]*\bwpcpm-report__code\b/', $rf_code_textarea ),
		1 === preg_match( '/<textarea\b[^>]*\bspellcheck="false"/', $rf_code_textarea ),
	),
	array( true, true )
);
$rf_typing_fields = array(
	'Slack Name'       => array(
		'group' => 'onboarding',
		'label' => 'Your Slack name',
		'type'  => 'text',
	),
	'Closing post URL' => array(
		'group' => 'wrapup',
		'label' => 'Your closing post',
		'type'  => 'url',
	),
);
ob_start();
$rf_proofs_method->invoke(
	null,
	$rf_typing_fields,
	array(
		'Slack Name'       => '',
		'Closing post URL' => 'https://example.org/kept-closing/',
	),
	true,
	array( 'saved' => array() ),
	false
);
$rf_typing_proofs = (string) ob_get_clean();
preg_match_all( '/<details class="wpcpm-ui-fold wpcpm-ui-fold--inner"[^>]*>/', $rf_typing_proofs, $rf_typing_rows );
ck(
	'proof row on shared parts opens when it holds kept typing',
	array(
		array_map(
			static function ( $tag ) {
				return false !== strpos( $tag, ' open ' );
			},
			$rf_typing_rows[0]
		),
		false !== strpos( $rf_typing_proofs, 'value="https://example.org/kept-closing/"' ),
	),
	array( array( false, true ), true )
);
ob_start();
$rf_field_method->invoke(
	null,
	'Main Contribution Team',
	array(
		'label' => 'Main contribution team',
		'type'  => 'team',
		'help'  => 'Example team help.',
	),
	array( 'recTeam0000000001' ),
	false
);
$rf_ro_team      = (string) ob_get_clean();
$rf_ro_team_key  = WPCPM_Student_Report_Form::key( 'Main Contribution Team' );
$rf_ro_proof_all = $rf_proof_draw( true );
preg_match_all( '/<input\b[^>]*>/', $rf_ro_team, $rf_ro_team_inputs );
ck(
	'read-only team question on shared parts prints shared heading then disabled fieldset',
	array(
		0 === strpos( $rf_ro_team, '<h4 class="wpcpm-ui-h">Main contribution team</h4><fieldset class="wpcpm-report__teams" aria-describedby="wpcpm-report-' . $rf_ro_team_key . '-hint"><legend class="screen-reader-text">Main contribution team</legend>' ),
		false === strpos( $rf_ro_team, 'wpcpm-field--team' ),
		false === strpos( $rf_ro_team, 'wpcpm-field__label' ),
		false === strpos( $rf_ro_team, 'type="hidden"' ),
		count( $rf_ro_team_inputs[0] ) > 0 && count( preg_grep( '/disabled="disabled"/', $rf_ro_team_inputs[0] ) ) === count( $rf_ro_team_inputs[0] ),
		false !== strpos( $rf_ro_team, 'value="recTeam0000000001" checked="checked" disabled="disabled"' ),
		false !== strpos( $rf_ro_team, '<p class="wpcpm-ui-intro" id="wpcpm-report-' . $rf_ro_team_key . '-hint">Example team help.</p>' ),
		false === strpos( $rf_ro_proof_all, 'wpcpm-field--team' ),
		false !== strpos( $rf_ro_proof_all, '<h4 class="wpcpm-ui-h">Main contribution team</h4><fieldset class="wpcpm-report__teams"' ),
	),
	array( true, true, true, true, true, true, true, true, true )
);
$rf_form_file = (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-student-report-form.php' );
$rf_old_comment = preg_match( '/\} else \{\n\t\t\t\t(\/\/ The old drawing\'s words[^\n]+)\n\t\t\t\tif \( \'done\' === \$state \|\| ! \$can \|\| ! \$theirs \) \{\n\t\t\t\t\t\$action_text\s*= __\( \'View\'/', $rf_form_file, $rf_old_m ) ? $rf_old_m[1] : '';
ck(
	'proof-row View and Answer words live in the old branch with its marker and do not print on shared parts',
	array(
		md5( $rf_old_comment ),
		false === strpos( $rf_proof_parts, 'wpcpm-proof__action' ),
	),
	array( '5475d73b63e6c8a5821713a8d886089a', true )
);
ob_start();
$rf_field_method->invoke( null, 'Example screenshot', array( 'type' => 'image', 'label' => 'Example screenshot' ), '', false );
$rf_ro_image_parts = (string) ob_get_clean();
WPCPM_UI::leave();
ob_start();
$rf_field_method->invoke( null, 'Example screenshot', array( 'type' => 'image', 'label' => 'Example screenshot' ), '', true );
$rf_legacy_image_field = (string) ob_get_clean();
WPCPM_UI::enter( 'report-cards' );
ck(
	'screenshot wrappers are div elements on shared parts with no div inside a span, and stay spans on legacy',
	array(
		0 === strpos( $rf_image_parts, '<div class="wpcpm-report__image">' ),
		false !== strpos( $rf_image_parts, '<div class="wpcpm-report__image-actions">' ),
		'</div></div>' === substr( $rf_image_parts, -12 ),
		0 === preg_match( '/<span\b[^>]*>(?:(?!<\/span>).)*<div\b/s', $rf_image_parts ),
		false !== strpos( $rf_ro_image_parts, '<div class="wpcpm-report__image">' ) && false === strpos( $rf_ro_image_parts, '<span class="wpcpm-report__image">' ),
		false !== strpos( $rf_legacy_image_field, '<span class="wpcpm-report__image">' ) && false !== strpos( $rf_legacy_image_field, '<span class="wpcpm-report__image-actions">' ),
	),
	array( true, true, true, true, true, true )
);
if ( function_exists( 'wpcpm_layout_keep' ) ) {
	wpcpm_layout_keep( 'Student Report form: proof rows open', str_replace( '<details ', '<details open ', $rf_proof_parts ), 'student' );
	wpcpm_layout_keep( 'Student Report form: read-only proof rows open', str_replace( '<details ', '<details open ', $rf_proof_draw( true ) ), 'student' );
	wpcpm_layout_keep( 'Student Report form: refused grade', $rf_refused_field, 'student' );
	wpcpm_layout_keep( 'Student Report form: long answers and address', '<section class="wpcpm-ui-block">' . $rf_long_fields . '</section>', 'student' );
}
WPCPM_UI::leave();
WPCPM_UI::set_live( array( 'administrator', 'institution' ) );

// A single-line answer asks for the plain keyboard. Every text box carried `inputmode="url"`,
// which belongs to the URL boxes alone (they are `type="text"` so that a scheme-less address is
// not refused), so a phone offered the web-address keyboard, with no space bar on iPhone, for a
// question like a Slack name (1.122.29). The boxes are found through their labels, since the
// field names are hashed keys.
$box_for = function ( $label ) use ( $edit ) {
	if ( ! preg_match( '/<label[^>]*for="([^"]+)"[^>]*>' . preg_quote( $label, '/' ) . '/', $edit, $m ) ) {
		return '';
	}
	preg_match( '/<input type="text"[^>]*id="' . preg_quote( $m[1], '/' ) . '"[^>]*>/', $edit, $box );
	return isset( $box[0] ) ? $box[0] : '';
};
$slack_box   = $box_for( 'Your Slack name' );
$profile_box = $box_for( 'Your WordPress.org profile' );
ck( 'a single-line text box carries no inputmode',
    array( '' !== $slack_box, '' !== $slack_box && false === strpos( $slack_box, 'inputmode=' ) ),
    array( true, true ) );
ck( 'a URL box keeps inputmode="url", the keyboard its answer needs',
    array( '' !== $profile_box, false !== strpos( $profile_box, 'inputmode="url"' ) ),
    array( true, true ) );

ck( 'a read-only report is not a form at all', false !== strpos( $read, '<form' ), false );
ck( 'no save button',                          false !== strpos( $read, 'Save my report' ), false );
ck( 'no nonce to post with',                   false !== strpos( $read, 'name="_wpnonce"' ), false );

// Counted rather than searched: one enabled box among twenty disabled ones is the failure worth
// catching, and "contains disabled" would pass with nineteen. Since 1.94.6 the count itself is
// smaller than it once was: a reader gets a row, not a disabled box, so the only `<input>` or
// `<textarea>` left in a read-only card belongs to the team tiles.
preg_match_all( '/<(input|textarea)\b[^>]*/', $read, $m );

$controls = $m[0];
$enabled  = array_values( array_filter( $controls, function ( $tag ) { return false === strpos( $tag, 'disabled' ); } ) );

ck( 'the fields render as read-only rows, not as disabled boxes',
    substr_count( $read, 'class="wpcpm-field wpcpm-field--read' ) > 10, true );
ck( 'and the only controls left are team checkboxes, every one disabled',
    array( count( preg_grep( '/type="checkbox"/', $controls ) ) === count( $controls ), $enabled ),
    array( true, array() ) );
ck( 'the team checkboxes are among them', count( preg_grep( '/type="checkbox"/', $controls ) ) > 0, true );
ck( 'it says why it cannot be edited',  false !== strpos( $read, 'not editable' ), true );

// A mentor or a manager reads the card; they do not fill it in. Disabled boxes made the card
// read as broken and dropped its contrast; text rows are what a reader needs.
ck( 'the read-only card has no text boxes', array( strpos( $read, '<textarea' ), strpos( $read, 'inputmode="url"' ), strpos( $read, 'type="number"' ) ), array( false, false, false ) );
ck( 'and prints the label and the value as a row', preg_match( '/<p class="wpcpm-field wpcpm-field--read wpcpm-field--text" id="[^"]+"><span class="wpcpm-field__label">Your Slack name<\/span><span class="wpcpm-field__value">/', $read ) === 1, true );
ck( 'an empty answer says so', false !== strpos( $read, '<span class="wpcpm-field__value wpcpm-field__value--empty">Not filled in</span>' ), true );
ck( 'the team tiles stay, disabled, so the chosen teams still show', substr_count( $read, 'class="wpcpm-report__check"' ) > 20 && false !== strpos( $read, 'disabled="disabled"' ), true );
ck( 'the consent answer is a word', preg_match( '/mentoring future WordPress Credits students\.<\/span><span class="wpcpm-field__value">(Yes|No)<\/span>/', $read ) === 1, true );

// The 50h track's final project report is the form's one richtext field, and it is stored as the
// student typed it: line breaks, not markup. `wp_kses_post()` alone kept the tags a rich value
// might carry and threw the breaks away, so a mentor read a multi-paragraph report as one block.
$read_50h = body_50h();

ck( 'the 50h card asks for the final project report', false !== strpos( $read_50h, 'Your final project report' ), true );
ck( 'and a two-paragraph report keeps its break when it is read',
    false !== strpos( $read_50h, "First paragraph.<br />\nSecond paragraph." ), true );

// The other half of the same rule: forcing read only must not have disabled the form for the
// people who are meant to fill it in.
ck( 'an editable report is still a form', false !== strpos( $edit, '<form' ), true );
ck( 'and still has its save button',      false !== strpos( $edit, 'Save my report' ), true );

preg_match_all( '/<(input|textarea)\b[^>]*/', $edit, $m2 );

ck( 'and nothing in it is disabled', count( preg_grep( '/disabled/', $m2[0] ) ), 0 );

echo "\n=== Every field name is a real Airtable column ===\n";

// **This is the check that was missing.** The form read and wrote
// `Contribution Project Description` for both tracks until 1.61.0; the base's column is
// `Contribution Project Summary`, so that answer neither loaded nor saved, silently, for as long
// as the field existed. Nothing in the code could notice: a field name is just a string until
// Airtable sees it.
//
// The fixture is the table's field list, read from the metadata API. It has to be refreshed when
// the table changes, which is the point - a rename in Airtable should break a test here rather
// than a student's report there.
$fixture         = json_decode( file_get_contents( __DIR__ . '/fixtures/reports-table-fields.json' ), true );
$real            = isset( $fixture['fields'] ) ? $fixture['fields'] : array();
$fixture_choices = isset( $fixture['choices'] ) ? $fixture['choices'] : array();

ck( 'the fixture loaded', count( $real ) > 40, true );

// Trailing spaces are real. `Company ` has one in the base, and trimming the fixture would hide
// exactly the class of bug it exists to catch.
ck( 'and keeps the trailing space on "Company "', in_array( 'Company ', $real, true ), true );

foreach ( array( '150h', '50h', 'dev', 'design' ) as $track ) {
	$unknown = array_values( array_diff( array_keys( WPCPM_Student_Report_Form::fields( $track ) ), $real ) );

	ck( sprintf( 'every %s field name exists in Airtable', $track ), $unknown, array() );
}

// The same check for the other half of this table's traffic. The form's own list is above;
// these are the columns the syncs ask Airtable for, and a wrong name fails the same silent
// way - the API answers with the field simply absent, so the column reads empty for every
// student and nothing anywhere reports a problem.
$sync_columns = array();

foreach ( WPCPM_Mentors_Sync::fields() as $key => $column ) {
	if ( 0 === strpos( $key, 'report_' ) ) {
		$sync_columns[] = $column;
	}
}

ck( 'the syncs read a dozen or more columns from this table', count( $sync_columns ) > 10, true );
ck( 'and every one of them exists in Airtable', array_values( array_diff( $sync_columns, $real ) ), array() );
// Named on its own because it is the newest and the one a roster column and an hours target
// both hang off: an empty Hours column would read as every student having logged nothing.
ck( 'Hours among them', in_array( 'Hours', $sync_columns, true ), true );

echo "\n=== Developer Track ===\n";

$dev = WPCPM_Student_Report_Form::fields( 'dev' );
$one = WPCPM_Student_Report_Form::fields( '150h' );

// Asserted as a set relation rather than a field list, so it keeps holding when either form
// changes. The base says the dev view is a superset of the 150-hour one; this says the code agrees.
ck( 'the dev form is a superset of the 150-hour form',
    array_values( array_diff( array_keys( $one ), array_keys( $dev ) ) ), array() );

$added = array_values( array_diff( array_keys( $dev ), array_keys( $one ) ) );
sort( $added );

$want = array(
	'Alumni program: mentoring opt-in',
	'Alumni program: personal email',
	'Contributing beyond WP Credits',
	'Developer Basics: modules completed',
	'Developer basics: Optional modules taken',
	'Optional: Additional Contribution Project Summary',
	'Patch Testing: Trac ticket comments',
);

ck( 'and adds exactly the seven developer fields', $added, $want );

// `Email` is the account's identity and the key both syncs join on. A student who could edit it
// would detach their own record from their account.
ck( 'the email column is not a form field', isset( $dev['Email'] ), false );

// `Post Reflection: Choosing Your Team and Project copy` was field 27 of the dev-track view and was
// left out of the form pending an answer about it. The program team confirmed on 28 August 2026
// that it was a duplicated field, and it has been deleted from the base - so there is no assertion
// here any more. Adding it to the form now fails "every dev field name exists in Airtable" above,
// which is the stronger check and the one that catches the whole class rather than this one
// instance.

$at = static function ( array $specs, $name ) {
	return array_search( $name, array_keys( $specs ), true );
};

// Order inside a group is the form's own order, which the Developer Track's seed gives each field as
// the Airtable view has it; the positions are asserted so a reordered seed is seen.
ck( 'the developer modules follow the user levels',
    $at( $dev, 'Developer Basics: modules completed' ) === $at( $dev, 'Advance WordPress User - final grade' ) + 1, true );

// Lesson 3, "Practical: Patch Testing", which the course puts in the project run rather than among
// the course grades. It was in Onboarding while the Airtable view was the only guide - the view
// lists columns in table order, the course is the order a student actually works through.
ck( 'patch testing is in the project section, not with the course grades',
    $dev['Patch Testing: Trac ticket comments']['group'], 'project' );

// It heads the section, under a heading of its own. A subgroup heading closes whatever row is
// open - `render_body()` has to, or the heading would print inside the pair's grid - so a field
// carrying one cannot also sit in the stacked column beside the team list.
ck( 'and heads the section, on a full-width row of its own',
    array(
        $at( $dev, 'Patch Testing: Trac ticket comments' ) < $at( $dev, 'Main Contribution Team' ),
        isset( $dev['Patch Testing: Trac ticket comments']['row'] ),
    ),
    array( true, false ) );

// The two headings the course names these runs by, without which a student has to guess which
// lesson a question belongs to.
ck( 'the two developer sections are named after their lessons',
    array(
        $dev['Patch Testing: Trac ticket comments']['subgroup'],
        $dev['Slack/GitHub/Blog WordPress Community meetings/discussions']['subgroup'],
    ),
    array( 'Practical', 'Alumni Program' ) );

// On this course the meetings and discussions are asked inside the Alumni Program lesson, so on
// this track the field heads that run instead of sitting in the column beside the team list.
ck( 'the discussions open the alumni run rather than the project column',
    array(
        isset( $dev['Slack/GitHub/Blog WordPress Community meetings/discussions']['row'] ),
        $dev['Slack/GitHub/Blog WordPress Community meetings/discussions']['group'],
    ),
    array( false, 'project' ) );

// **Moved on one track, not on all of them.** The other two courses ask it with the project
// questions, and the field is one Airtable column - a copy left behind would be two boxes writing
// to it, which is the bug the contribution teams had.
$one = WPCPM_Student_Report_Form::fields( '150h' );

ck( 'and the 150-hour form still asks it where it always did',
    array(
        isset( $one['Slack/GitHub/Blog WordPress Community meetings/discussions']['row'] ),
        isset( $one['Slack/GitHub/Blog WordPress Community meetings/discussions']['subgroup'] ),
    ),
    array( true, false ) );

// The divider mechanism itself is gone, but on this track the pair still follows the
// Practical lesson rather than sitting under the section legend, so it carries a `lead` of its
// own now, where a `divider` used to open it; the other tracks do not.
ck( 'the team pair is named on the developer track, where the divider used to open it',
    array(
        $dev['Main Contribution Team']['lead'],
        isset( $one['Main Contribution Team']['lead'] ),
    ),
    array( 'Your contribution team and project', false ) );

$lead_team = strpos( $edit, '<h4 class="wpcpm-report__sub">Your contribution team and project</h4>' );

// Printed in place, not merely present in the spec: the heading has to open between the practical
// lesson above it and the team list's own label, the same position the divider rule used to hold.
ck( 'and it prints between the practical lesson and the team list it names',
    false !== $lead_team && $lead_team > strpos( $edit, 'Patch testing' ) && $lead_team < strpos( $edit, 'Main contribution team' ),
    true );

ck( 'the second project summary follows the first',
    $at( $dev, 'Optional: Additional Contribution Project Summary' ) === $at( $dev, 'Contribution Project Summary' ) + 1, true );

// They read as end-of-program questions, which is why they were in Wrap-up at first. The base's
// dev-track view asks them in the middle of Project, between the first-contribution post and the
// halfway one, and that is the program's decision rather than something to infer from the wording.
ck( 'the alumni questions are in the project section',
    array( $dev['Alumni program: personal email']['group'], $dev['Alumni program: mentoring opt-in']['group'], $dev['Contributing beyond WP Credits']['group'] ),
    array( 'project', 'project', 'project' ) );

// The alumni program is lesson 7 and the first-contribution reflection is lesson 9, so the
// alumni questions come *before* it. They were after it while the Airtable view was the only
// guide. The three of them also close the pair: they carry no row, so the run of stacked questions
// beside the team list ends here, which is what puts them full width.
ck( 'the alumni questions follow the discussions and precede the first-contribution post',
    array_slice(
        array_keys( $dev ),
        $at( $dev, 'Slack/GitHub/Blog WordPress Community meetings/discussions' ),
        5
    ),
    array(
        'Slack/GitHub/Blog WordPress Community meetings/discussions',
        'Contributing beyond WP Credits',
        'Alumni program: personal email',
        'Alumni program: mentoring opt-in',
        'Post Reflection: Your First Contribution',
    ) );

// The consent label has to say what is being agreed to. "Alumni program: mentoring opt-in" is a
// column name, not a question a person can answer.
ck( 'the consent checkbox says what it is consenting to',
    false !== stripos( $dev['Alumni program: mentoring opt-in']['label'], 'mentoring' )
        && false !== stripos( $dev['Alumni program: mentoring opt-in']['label'], 'happy to be contacted' ), true );

echo "\n=== Designer Track ===\n";

/*
 * The fourth track, written out in the order a student meets it rather than derived from the
 * code: the design spec of 7 September 2026, section 4, is the authority, and a list generated
 * from `fields()` would agree with whatever `fields()` happened to hold.
 *
 * Three of the keys look like slips and are not: the base shortens the library lesson to
 * `Duplicate & Explore WP Design Library` and ends two of its columns in lower case, and
 * `Site’s` carries the typographic apostrophe (U+2019). A write has to name the column exactly,
 * so the keys are copied and the *labels* are what gets written for the student.
 */
$design_expected = array(
	'Hours',
	'WordPress Profile',
	'Slack Name',
	'Open source basics and WordPress - final grade',
	'How decisions are made in the WordPress project - final grade',
	'Community meeting etiquette - final grade',
	'Writing in the WordPress voice - final grade',
	'Basic principles of conflict resolution - final grade',
	'Beginner WordPress Designer',
	'Beginner WordPress User - final grade',
	'Intermediate WordPress User - final grade',
	'Advance WordPress User - final grade',
	'Beginner WordPress Developer',
	'Intermediate Theme Developer',
	'Personal Website URL',
	'Post Reflection: Building Your Personal Website',
	'Practical: Duplicate & Explore WP Design Library - Reflection',
	'Practical: Duplicate & Explore WP Design Library - link',
	'Practical: Duplicate & Explore WP Design Library - image',
	'Practical: Local WordPress Environment for Design Testing - Tool used',
	'Practical: Local WordPress Environment for Design Testing - Screenshot',
	"Practical: Change Your Site\xE2\x80\x99s Global Styles - Notes",
	"Practical: Change Your Site\xE2\x80\x99s Global Styles - Before Screenshot",
	"Practical: Change Your Site\xE2\x80\x99s Global Styles - After Screenshot",
	'Practical: Style Book - Notes',
	'Practical: Style Book - Screenshot',
	'Practical: Landing Page with Layout Blocks - Note',
	'Practical: Landing Page with Layout Blocks - Screenshot',
	'Practical: Apply Custom CSS in the Site Editor - Notes',
	'Practical: Apply Custom CSS in the Site Editor - CSS',
	'Practical: Apply Custom CSS in the Site Editor - Screenshot',
	'Practical: Submit a Custom Block Pattern - Link',
	'Practical: Submit a Custom Block Pattern - Screenshot',
	'Practical: Test Your Site for Accessibility - Part 1 - Note',
	'Practical: Test Your Site for Accessibility - Part 1 - Screenshot',
	'Practical: Test Your Site for Accessibility - Part 2 - Note',
	'Practical: Test Your Site for Accessibility - Part 2 - Screenshot',
	'Main Contribution Team',
	'Contribution Project Summary',
	'Optional: Additional Contribution Project Summary',
	'Post Reflection: Choosing Your Team and Project',
	'Post Reflection: Your First Contribution',
	'Post Reflection: Halfway Check-In',
	'Slack/GitHub/Blog WordPress Community meetings/discussions',
	'Contributing beyond WP Credits',
	'Alumni program: personal email',
	'Alumni program: mentoring opt-in',
	'WP event participation URL',
	'Closing post URL',
);

$design = WPCPM_Student_Report_Form::fields( 'design' );

// The order itself, not the set: the form follows the Learn course lesson by lesson, and a
// field that moved would put a question under the wrong lesson heading.
ck( 'the Designer Track holds exactly its 49 fields, in the course order', array_keys( $design ), $design_expected );

// The key with the typographic apostrophe, asserted byte for byte. A plain apostrophe here is a
// column Airtable does not have, and the whole record's PATCH is a 422 for it.
ck( 'the Global Styles keys carry the typographic apostrophe, not a plain one',
    array(
        isset( $design[ "Practical: Change Your Site\xE2\x80\x99s Global Styles - Notes" ] ),
        isset( $design[ "Practical: Change Your Site's Global Styles - Notes" ] ),
    ),
    array( true, false ) );

// The product owner asked on 8 September 2026 for every course grade the base holds on this
// track too: the three user levels under the long course's "Complete one of the following
// courses" heading right after the required designer course, then the two developer marks under
// "Optional courses" (the designer mark is not repeated there), then the portfolio pair.
ck( 'the user levels and the optional developer courses follow the designer course, in that order',
    array_slice( array_keys( $design ), array_search( 'Beginner WordPress Designer', array_keys( $design ), true ), 6 ),
    array(
        'Beginner WordPress Designer',
        'Beginner WordPress User - final grade',
        'Intermediate WordPress User - final grade',
        'Advance WordPress User - final grade',
        'Beginner WordPress Developer',
        'Intermediate Theme Developer',
    ) );
ck( 'the user levels and the developer marks keep their headings and the designer mark is not among the optional ones',
    array(
        $design['Beginner WordPress User - final grade']['lead'],
        $design['Beginner WordPress Developer']['lead'],
        isset( $design['Intermediate Theme Developer']['lead'] ),
        $design['Beginner WordPress Developer']['group'],
    ),
    array( 'Complete one of the following courses', 'Optional courses', false, 'onboarding' ) );

// The project lesson is one block: the team list, the project directly under it, the second
// project right after (the product owner, 8 September 2026). The block sits where the Learn
// course places the lesson, after the eight practical lessons and before the reflection posts
// (the product owner, later the same day), so the portfolio runs straight into the first
// practical lesson.
ck( 'the project summary and the second project follow the team list directly, and the reflection posts follow them',
    array_slice( array_keys( $design ), array_search( 'Main Contribution Team', array_keys( $design ), true ), 4 ),
    array(
        'Main Contribution Team',
        'Contribution Project Summary',
        'Optional: Additional Contribution Project Summary',
        'Post Reflection: Choosing Your Team and Project',
    ) );
ck( 'the project lesson follows the last practical lesson, and the first practical lesson follows the portfolio',
    array(
        array_keys( $design )[ array_search( 'Main Contribution Team', array_keys( $design ), true ) - 1 ],
        array_keys( $design )[ array_search( 'Post Reflection: Building Your Personal Website', array_keys( $design ), true ) + 1 ],
    ),
    array( 'Practical: Test Your Site for Accessibility - Part 2 - Screenshot', 'Practical: Duplicate & Explore WP Design Library - Reflection' ) );
ck( 'the second project is unpaired here and keeps the Developer Track words',
    array(
        isset( $design['Optional: Additional Contribution Project Summary']['row'] ),
        $design['Optional: Additional Contribution Project Summary']['label'],
        $design['Optional: Additional Contribution Project Summary']['group'],
    ),
    array( false, 'A second contribution project, if you had one', 'project' ) );

// The alumni program is its own section after the reflection posts, exactly as the Developer
// Track shows it (the product owner, 8 September 2026): the meetings question first, under the
// lesson's short heading, then how the student plans to keep contributing, the personal address
// and the mentoring opt-in. The event link opens its own heading, so the section reads as closed.
$design_alumni_keys = array( 'Contributing beyond WP Credits', 'Alumni program: personal email', 'Alumni program: mentoring opt-in' );

ck( 'the alumni section follows the meetings question and the event link follows it',
    array_slice( array_keys( $design ), array_search( 'Slack/GitHub/Blog WordPress Community meetings/discussions', array_keys( $design ), true ), 5 ),
    array_merge( array( 'Slack/GitHub/Blog WordPress Community meetings/discussions' ), $design_alumni_keys, array( 'WP event participation URL' ) ) );
ck( 'the section opens with the Developer Track\'s heading on the meetings question, which no longer sits in a row',
    array(
        isset( $design['Slack/GitHub/Blog WordPress Community meetings/discussions']['subgroup'] ) ? $design['Slack/GitHub/Blog WordPress Community meetings/discussions']['subgroup'] : null,
        isset( $design['Slack/GitHub/Blog WordPress Community meetings/discussions']['row'] ),
        isset( $design['Slack/GitHub/Blog WordPress Community meetings/discussions']['lead'] ),
        isset( $design['Alumni program: personal email']['lead'] ),
        $design['WP event participation URL']['lead'],
    ),
    array( 'Alumni Program', false, false, false, 'Participate at a WordPress Event (online or in person)' ) );
ck( 'the three alumni answers are the Developer Track\'s, word for word and control for control',
    array_intersect_key( $design, array_flip( $design_alumni_keys ) ),
    array_intersect_key( $dev, array_flip( $design_alumni_keys ) ) );

// The designer course is required on this track, so it is a mark of its own under its own
// lesson rather than one of the optional courses it sits among on the long course.
ck( 'the designer course is a required mark under its own lead, not under "Optional courses"',
    array(
        $design['Beginner WordPress Designer']['lead'],
        ! empty( $design['Beginner WordPress Designer']['required'] ),
        $design['Beginner WordPress Designer']['group'],
    ),
    array( 'Complete the Beginner WordPress Designer course', true, 'onboarding' ) );

// The long course keeps it optional and unmarked: one spec, two tracks, and the difference has
// to be the track's rather than a change to both.
ck( 'and the long course still lists it under "Optional courses", unmarked',
    array(
        isset( $sensei_specs['Beginner WordPress Designer']['required'] ),
        isset( $sensei_specs['Beginner WordPress Designer']['lead'] ),
    ),
    array( false, false ) );

// The lesson is "Create your portfolio", so the two questions it asks are about a portfolio.
// The column names stay what the base calls them.
ck( 'the portfolio pair is written for a designer',
    array(
        $design['Personal Website URL']['label'],
        $design['Personal Website URL']['subgroup'],
        $design['Post Reflection: Building Your Personal Website']['label'],
    ),
    array(
        'Your portfolio site URL',
        'Create your portfolio',
        'Link to the post "Reflection: Building Your Portfolio"',
    ) );

// Each practical lesson is named exactly as Learn names it, over the fields that lesson asks
// for. Learn writes a plain apostrophe in the lesson title even though the column carries the
// typographic one, so the two differ on purpose.
$design_leads = array();

foreach ( $design as $name => $spec ) {
	if ( ! empty( $spec['lead'] ) ) {
		$design_leads[ $name ] = $spec['lead'];
	}
}

ck( 'every practical lesson is a lead naming the Learn lesson, over the fields it asks for',
    $design_leads,
    array(
        'Beginner WordPress Designer'                  => 'Complete the Beginner WordPress Designer course',
        // The long course's two headings over the grades the product owner added to this track
        // on 8 September 2026.
        'Beginner WordPress User - final grade'        => 'Complete one of the following courses',
        'Beginner WordPress Developer'                 => 'Optional courses',
        'Practical: Duplicate & Explore WP Design Library - Reflection' => 'Practical: Duplicate and Explore the WordPress Design Library',
        'Practical: Local WordPress Environment for Design Testing - Tool used' => 'Practical: Set Up a Local WordPress Environment for Design Testing',
        "Practical: Change Your Site\xE2\x80\x99s Global Styles - Notes" => "Practical: Change Your Site's Global Styles",
        'Practical: Style Book - Notes'                => 'Practical: Customize with the Style Book',
        'Practical: Landing Page with Layout Blocks - Note' => 'Practical: Compose a Landing Page with Layout Blocks',
        'Practical: Apply Custom CSS in the Site Editor - Notes' => 'Practical: Apply Custom CSS in the Site Editor',
        'Practical: Submit a Custom Block Pattern - Link' => 'Practical: Create and Submit a Custom Block Pattern',
        'Practical: Test Your Site for Accessibility - Part 1 - Note' => 'Practical: Test Your Site for Accessibility',
        // The lesson's heading sits over the team list itself, so the team, the project and the
        // second project all read as that lesson's questions; the block follows the practical
        // lessons, as on Learn (the product owner, 8 September 2026, twice).
        'Main Contribution Team'                       => 'Define and begin developing your contribution project',
        'Post Reflection: Choosing Your Team and Project' => 'Your reflection posts',
        // The alumni section carries the Developer Track's subgroup heading, not a lead; the event
        // link opens its own lead, so the section is closed on both sides.
        'WP event participation URL'                   => 'Participate at a WordPress Event (online or in person)',
    ) );

// The controls the spec's table names, per lesson.
$design_types = array();

foreach ( $design as $name => $spec ) {
	$design_types[ $name ] = isset( $spec['type'] ) ? $spec['type'] : 'text';
}

ck( 'the practical lessons use the controls the spec names',
    array(
        $design_types['Practical: Duplicate & Explore WP Design Library - Reflection'],
        $design_types['Practical: Duplicate & Explore WP Design Library - link'],
        $design_types['Practical: Duplicate & Explore WP Design Library - image'],
        $design_types['Practical: Local WordPress Environment for Design Testing - Tool used'],
        $design_types['Practical: Local WordPress Environment for Design Testing - Screenshot'],
        $design_types['Practical: Apply Custom CSS in the Site Editor - CSS'],
        $design_types['Practical: Submit a Custom Block Pattern - Link'],
        $design_types['Practical: Test Your Site for Accessibility - Part 2 - Screenshot'],
    ),
    array( 'textarea', 'url', 'image', 'select', 'image', 'textarea', 'url', 'image' ) );

// The one single-select column in the base, and the three options it holds. A fourth option, or
// one spelled differently, is a 422 for the whole record: nothing sends `typecast`. Read from
// the fixture rather than typed out a second time, so a choice renamed in the base fails here
// in one place instead of two: this pin and bin/test-fixtures.php's own.
ck( 'the tool question offers exactly the base\'s three choices',
    $design['Practical: Local WordPress Environment for Design Testing - Tool used']['options'],
    isset( $fixture_choices['Practical: Local WordPress Environment for Design Testing - Tool used'] )
        ? $fixture_choices['Practical: Local WordPress Environment for Design Testing - Tool used']
        : array() );

// CSS is code, and a spell checker underlining every property is noise. Monospace, and the
// browser told not to check it.
ck( 'the CSS answer is a monospace box with spell checking off',
    ! empty( $design['Practical: Apply Custom CSS in the Site Editor - CSS']['mono'] ), true );

// Ten screenshots, one per the spec's table. `image_columns()` is what the students sync asks
// Airtable for, so it has to be the same ten.
$design_images = array_keys( array_filter( $design_types, static function ( $type ) { return 'image' === $type; } ) );

ck( 'ten of the questions take a screenshot', count( $design_images ), 10 );
ck( 'and the sync asks Airtable for exactly those columns', WPCPM_Student_Report_Form::image_columns(), $design_images );

// **A new track has to be one entry in the program map, which its published definition fills, and
// nothing else.** The students sync asks Airtable for `image_columns()` by name, so a track this list
// forgets is a track whose every card says "No screenshot yet" for ever, with nothing failing
// anywhere to say why. Pinned the way the tracks strip's tiles are: as a set relation against the
// program map. The source is read as well, because the derived list and a hand-written one agree
// today - only the source says which of them the sync is actually reading.
$image_columns_body = (string) file_get_contents( dirname( __DIR__ ) . '/includes/modules/class-wpcpm-student-report-form.php' );
$image_columns_body = substr( $image_columns_body, (int) strpos( $image_columns_body, 'public static function image_columns()' ) );
$image_columns_body = substr( $image_columns_body, 0, (int) strpos( $image_columns_body, "
	}
" ) );

$every_track_image = array();

foreach ( array_keys( WPCPM_Program::labels() ) as $status ) {
	$status_track = WPCPM_Program::track( $status );

	if ( '' === $status_track ) {
		continue;
	}

	foreach ( WPCPM_Student_Report_Form::fields( $status_track ) as $image_name => $image_spec ) {
		if ( isset( $image_spec['type'] ) && 'image' === $image_spec['type'] && ! in_array( $image_name, $every_track_image, true ) ) {
			$every_track_image[] = $image_name;
		}
	}
}

ck( 'every screenshot column of every track the program map answers is one the sync asks for, off the map itself',
    array(
        array_values( array_diff( $every_track_image, WPCPM_Student_Report_Form::image_columns() ) ),
        false !== strpos( $image_columns_body, 'WPCPM_Program::labels()' ),
    ),
    array( array(), true ) );

// Every practical lesson's label is written for the student rather than copied from the column
// name: `Practical: Style Book - Notes` is a column, "Your notes" is a question. The course
// marks are the exception on every track, and deliberately so - the label of a mark is the name
// of the course it is for, which is how a student knows which grade to copy across.
$copied = array();

foreach ( preg_grep( '/^Practical: /', array_keys( $design ) ) as $name ) {
	if ( $design[ $name ]['label'] === $name ) {
		$copied[] = $name;
	}
}

ck( 'no practical lesson label is a column name', $copied, array() );

// The groups are the course's three modules, and every field lands in one of them.
$design_groups = array();

foreach ( $design as $name => $spec ) {
	$design_groups[ $spec['group'] ][] = $name;
}

ck( 'the form is the course\'s three modules, plus the hours box',
    array_keys( $design_groups ), array( 'hours', 'onboarding', 'project', 'wrapup' ) );

ck( 'the eight practical lessons are all in Project',
    count( preg_grep( '/^Practical: /', $design_groups['project'] ) ), 21 );

ck( 'and the wrap-up asks for the closing post alone', $design_groups['wrapup'], array( 'Closing post URL' ) );

// No Fillout form for this track, and nothing on the card links one any more (spec 6.4).
ck( 'no Fillout link field is offered',
    count( preg_grep( '/personal link/i', array_keys( $design ) ) ), 0 );

echo "\n=== The select control ===\n";

$tool = array(
	'label'   => 'The tool you used',
	'type'    => 'select',
	'options' => array( 'WordPress Studio', 'MAAMP', 'DevKinsta' ),
);

ck( 'an option is kept as the base spells it', clean( 'DevKinsta', $tool ), array( true, 'DevKinsta' ) );
// Airtable clears a single select with null, the way it clears a number: an empty string in one
// is a 422 for the whole record.
ck( 'the empty first option clears the cell', clean( '', $tool ), array( true, null ) );
ck( 'a value outside the list is refused', clean( 'XAMPP', $tool ), array( false, null ) );
ck( 'and so is a near miss', clean( 'MAMP', $tool ), array( false, null ) );
ck( 'an array where a choice belongs is refused', clean( array( 'MAAMP' ), $tool ), array( false, null ) );

echo "\n=== The email and checkbox controls ===\n";

$email_spec = array( 'label' => 'An email', 'type' => 'email' );
$check_spec = array( 'label' => 'A tick', 'type' => 'checkbox' );

ck( 'a valid address is kept',   clean( 'someone@example.com', $email_spec ), array( true, 'someone@example.com' ) );
ck( 'whitespace around it goes', clean( '  someone@example.com  ', $email_spec ), array( true, 'someone@example.com' ) );
ck( 'an empty box clears it',    clean( '', $email_spec ), array( true, '' ) );
ck( 'a malformed address is rejected, not stored', clean( 'not-an-address', $email_spec ), array( false, null ) );

// Airtable takes a real boolean here, and both directions have to be answers: the hidden `0` the
// form posts beside the box is what makes unticking reach the base at all.
ck( 'a ticked box is true',   clean( '1', $check_spec ), array( true, true ) );
ck( 'an unticked box is false, not nothing', clean( '0', $check_spec ), array( true, false ) );

// TRACKS-6: the checkbox prints its own label after the box, and that label had no Required mark,
// so a consent box a Program Administrator marked Required read as optional to the student. The
// preview draws a control through the same render_field() the student's page runs.
$consent = function ( array $extra ) {
	ob_start();
	WPCPM_Student_Report_Form::render_preview( array( 'Consent' => array( 'label' => 'I agree to the terms', 'type' => 'checkbox', 'group' => 'project' ) + $extra ) );

	return ob_get_clean();
};

$consent_says = static function ( $html ) { return preg_match( '#I agree to the terms(?: <span class="wpcpm-field__required">([^<]*)</span>)?</label>#', $html, $m ) ? ( $m[1] ?? '' ) : null; };
ck( 'a checkbox marked Required says so in its label, after the words, as every other control does; one that is not, in a row of its own, says Optional there, as its row does on the student\'s page',
	array( $consent_says( $consent( array( 'required' => true ) ) ), $consent_says( $consent( array() ) ) ),
	array( 'Required', 'Optional' ) );

echo "\n=== Paired fields stay together ===\n";

// **This is the check that was missing, and the reason the Project section came out scattered.**
//
// `render_body()` opens a `.wpcpm-report__pair` at the first field carrying a `row` and closes it
// at the first field that does not. So a field inserted into the middle of a paired run ends the
// pair, and the fields after it open a *second* pair - which, at two columns, renders as a run of
// half-width boxes with an empty column beside them. Nothing errors; it just looks wrong, and only
// on the one track whose form has the extra field.
//
// The property is simple: every field sharing a `row` must be contiguous. Asserting it is what
// makes "you broke a pair" a failing test rather than something to spot in a screenshot.
foreach ( array( '150h', '50h', 'dev', 'design' ) as $track ) {
	$specs  = WPCPM_Student_Report_Form::fields( $track );
	$broken = array();
	$seen   = array();
	$last   = '';

	foreach ( $specs as $name => $spec ) {
		$row = isset( $spec['row'] ) ? $spec['row'] : '';

		// Coming back to a row after leaving it is the failure: the run was interrupted.
		if ( '' !== $row && $row !== $last && isset( $seen[ $row ] ) ) {
			$broken[] = $row . ' resumes at ' . $name;
		}

		if ( '' !== $row ) {
			$seen[ $row ] = true;
		}

		$last = $row;
	}

	ck( sprintf( 'no %s pair is interrupted', $track ), $broken, array() );
}

// The stacked column is one cell of the pair, opened at the first field marked `stack`. A field
// between the pair's start and its stack that carries neither would sit outside both.
$dev = WPCPM_Student_Report_Form::fields( 'dev' );

ck( 'the second project summary is in the stacked column, not loose in the group',
    array(
        isset( $dev['Optional: Additional Contribution Project Summary']['row'] ) ? $dev['Optional: Additional Contribution Project Summary']['row'] : '',
        ! empty( $dev['Optional: Additional Contribution Project Summary']['stack'] ),
    ),
    array( 'project', true ) );

// Everything the group lays out itself gets either the number treatment or a row to itself, which
// is the form's whole layout rule. A control type missing from that CSS list becomes a narrow cell
// with whatever fits beside it - how the alumni address first rendered.
//
// Fields inside a pair are exempt: the pair sets its own columns, which is why `Slack Name` keeps
// its half beside the profile link.
// `select` and `image` join the list with the Designer Track: a `<select>` is short, but the
// question above it is not, and a screenshot's thumbnail and its two buttons need the row.
// `text` joins it in 1.110.3. It was left out because the one built-in text question, `Slack Name`,
// sits in a pair on every track; the Track Builder can place a text question by itself, and there
// it sat in one 13em column, a short box under a full-sentence question, on the card and in the
// preview alike. `number` stays out on purpose, several marks to a row, and so would a `date`.
$full_width = array( 'text', 'textarea', 'richtext', 'url', 'email', 'checkbox', 'team', 'select', 'image' );
$css        = file_get_contents( __DIR__ . '/../assets/css/report-form.css' );
$missing    = array();

foreach ( array( '150h', '50h', 'dev', 'design' ) as $track ) {
	foreach ( WPCPM_Student_Report_Form::fields( $track ) as $name => $spec ) {
		$type = isset( $spec['type'] ) ? $spec['type'] : 'text';

		if ( ! empty( $spec['row'] ) || 'number' === $type || in_array( $type, $full_width, true ) ) {
			continue;
		}

		$missing[ $type ] = $name;
	}
}

ck( 'every control type is either a number or laid out full width', $missing, array() );

// The four forms are not the whole story. A Track Builder question can be any control the
// definition allows, placed by itself, so the list has to cover all of them, not only the ones
// the built-in forms happen to leave outside a pair.
require_once __DIR__ . '/../includes/tracks/class-wpcpm-track-definition.php';

ck( 'and so is every control a Track Builder question can be', array_values( array_diff( WPCPM_Track_Definition::TYPES, array( 'number' ), $full_width ) ), array() );

// Read from the rule that gives the row, not from anywhere in the sheet: the one rule whose
// selectors are all direct children of the group and whose body sets `grid-column: 1 / -1`.
$spanning = array();

preg_match_all( '/((?:\.wpcpm-report__group > \.wpcpm-field--[a-z]+\s*,\s*)*\.wpcpm-report__group > \.wpcpm-field--[a-z]+)\s*\{([^}]*)\}/', $css, $rules, PREG_SET_ORDER );

foreach ( $rules as $rule ) {
	if ( preg_match( '#grid-column:\s*1\s*/\s*-1\s*;#', $rule[2] ) ) {
		preg_match_all( '/\.wpcpm-field--([a-z]+)/', $rule[1], $named );
		$spanning[] = $named[1];
	}
}

ck( 'one rule gives a field the group places itself the whole row', count( $spanning ), 1 );

$spans = isset( $spanning[0] ) ? $spanning[0] : array();

foreach ( $full_width as $type ) {
	ck( sprintf( 'the %s control has its full-width rule', $type ), in_array( $type, $spans, true ), true );
}

ck( 'and no short control is in it: no number, no date', array_values( array_intersect( array( 'number', 'date' ), $spans ) ), array() );

echo "\n=== What an institution's copy of the card leaves out ===\n";

// The institution's student card fetches this body over REST, and it used to draw every field
// of the track: for a Developer Track student that included the personal alumni address and
// the post-program plans, on a card whose docblock promises the school sees no address.
$dev  = WPCPM_Student_Report_Form::fields( 'dev' );
$for  = WPCPM_Student_Report_Form::for_institution( $dev );
$gone = array_diff( array_keys( $dev ), array_keys( $for ) );
sort( $gone );
ck( 'the three alumni answers and every email field are left out', $gone, array( 'Alumni program: mentoring opt-in', 'Alumni program: personal email', 'Contributing beyond WP Credits' ) );
ck( 'and no email-typed field survives', array_filter( $for, function ( $spec ) { return isset( $spec['type'] ) && 'email' === $spec['type']; } ), array() );
ck( 'while the contribution links a school does see are kept', isset( $for['Personal Website URL'], $for['Closing post URL'] ), true );
ck( 'the In Sensei track has nothing to hide, and loses nothing', array_keys( WPCPM_Student_Report_Form::for_institution( WPCPM_Student_Report_Form::fields( '150h' ) ) ), array_keys( WPCPM_Student_Report_Form::fields( '150h' ) ) );
$route = (string) file_get_contents( dirname( __DIR__ ) . '/includes/modules/class-wpcpm-student-report-form.php' );
$rest  = substr( $route, strpos( $route, 'public static function rest_report(' ) );
$rest  = substr( $rest, 0, strpos( $rest, "return new WP_REST_Response( array( 'html'" ) );
ck( 'and the REST route draws the body for the audience it resolved', false !== strpos( $rest, 'self::render_body( $student, $program, true, self::audience_for( $record ) )' ), true );

// The type review of 5 September 2026 (1.94.3): the sentence over a run of marks is a heading
// printed before the run, not a note after it, and lesson sub-headings are headings.
$lead_a = strpos( $edit, '<h4 class="wpcpm-report__sub">Complete one of the following courses</h4>' );
$lead_b = strpos( $edit, '<h4 class="wpcpm-report__sub">Optional courses</h4>' );
ck( 'the condition on the user-level marks is a heading printed before the first of them', false !== $lead_a && $lead_a < strpos( $edit, 'Beginner WordPress User' ) && $lead_a > strpos( $edit, 'Basic principles of conflict resolution' ), true );
ck( 'and the optional courses are named before their first mark', false !== $lead_b && $lead_b < strpos( $edit, 'Beginner WordPress Developer' ) && $lead_b > $lead_a, true );
ck( 'no note trails a run any more', strpos( $edit, 'wpcpm-report__note' ), false );
ck( 'lesson sub-headings are headings', array( false !== strpos( $edit, '<h4 class="wpcpm-report__sub">Enter your final grade, 0 to 100</h4>' ), strpos( $edit, '<p class="wpcpm-report__sub"' ) ), array( true, false ) );
ck( 'the marks say their scale once, in the heading over them', false !== strpos( $edit, '<h4 class="wpcpm-report__sub">Enter your final grade, 0 to 100</h4>' ), true );
ck( 'the read-only card has the same headings', false !== strpos( $read, '<h4 class="wpcpm-report__sub">Optional courses</h4>' ), true );

// The last hairline becomes a heading: the one run that still opened with a bare rule
// now names itself, like every other run on the card.
ck( 'the reflection posts are named, and no hairline is left', array( false !== strpos( $edit, '<h4 class="wpcpm-report__sub">Your reflection posts</h4>' ), strpos( $edit, 'wpcpm-report__rule' ) ), array( true, false ) );

// One heading treatment for every run (the consistency pass of 6 September 2026): a run's
// opening sentence used to print a class of its own, so proving the new class is used above is
// not enough - the old one has to be gone as well, or the card would still be two kinds of run.
ck( 'no heading of a second kind is left', strpos( $edit, 'wpcpm-report__lead' ), false );

echo "\n=== Every hint is tied to its control ===\n";

// Phase two of the type review: a hint is a description of its control for a screen reader too.
preg_match_all( '/<span class="wpcpm-field__hint" id="([^"]+)-hint">/', $edit, $hint_ids );
preg_match_all( '/aria-describedby="([^"]+)-hint"/', $edit, $described );
$hint_list      = $hint_ids[1];
$described_list = $described[1];
sort( $hint_list );
sort( $described_list );

// `$edit` skips the `hours` group - `render_body()` leaves it to `render_hours()` - so of the
// fields with `help` on the Developer Track, several render here: WordPress Profile, Slack Name,
// Main Contribution Team, the meetings/discussions field and the developer-only fields with their
// own hints. The floor below is a sanity check against the regexes matching nothing, not an exact
// count another task is free to change.
ck( 'every hint has an id, and every id is a control the form describes', array( count( $hint_list ) > 3, $hint_list === $described_list ), array( true, true ) );

// `self::key( 'WordPress Profile' )` and `self::key( 'Main Contribution Team' )`: `key()` hashes
// the Airtable field name, so these are not readable slugs, and were confirmed by printing
// `array_keys( WPCPM_Student_Report_Form::fields( '150h' ) )` through `key()` once.
ck( 'the WordPress profile field points at its own hint', false !== strpos( $edit, 'id="wpcpm-report-f530f19efdee8" name="report[f530f19efdee8]"' ) && preg_match( '/id="wpcpm-report-f530f19efdee8"[^>]*aria-describedby="wpcpm-report-f530f19efdee8-hint"/', $edit ) === 1, true );
ck( 'the team list is described by its hint as a group', preg_match( '/<fieldset class="wpcpm-report__teams" aria-describedby="wpcpm-report-f6235011762aa-hint">/', $edit ) === 1, true );
ck( 'a team tile is at least thirteen and a half ems wide, room for a tick, an icon and the longest one-word names', preg_match( '/\.wpcpm-report__teams \{[^}]*minmax\( 13\.5em, 1fr \)/', (string) file_get_contents( dirname( __DIR__ ) . '/assets/css/report-form.css' ) ), 1 );

// "Open source basics and WordPress - final grade" carries no `help`: there is no Tutor field
// on this form, so this is the stand-in the brief asked for when that one is not present.
ck( 'a field without help has no describedby', preg_match( '/id="wpcpm-report-fde56a8201fd1"[^>]*aria-describedby/', $edit ) === 0, true );

echo "\n=== A read-only URL links out with a scheme ===\n";

// Airtable's url columns hold schemeless addresses ("example.org/me"), and `esc_url()` alone
// leaves such a value relative - a broken link that stays inside this site instead of leaving it.
// `Personal Website URL` above is seeded with exactly that shape, so this proves the read-only
// card's link branch runs it through `WPCPM_Field_Value::clean_url()` first.
ck( 'a schemeless address stored by Airtable links out with a scheme, and shows as it was typed', preg_match( '#<span class="wpcpm-field__value"><a href="https://example\.org/me" target="_blank" rel="noopener noreferrer">example\.org/me</a></span>#', $read ) === 1, true );

// A stored value that is not an address (1.123.59) links nothing: `clean_url()` answers '' for it, and
// an anchor with `href=""` would point at the page itself.
$seeded = get_transient( 'wpcpm_report_' . md5( $record ) );
set_transient( 'wpcpm_report_' . md5( $record ), array_merge( $seeded, array( 'Personal Website URL' => 'my site' ) ) );
$read_bad = body( true, true );
set_transient( 'wpcpm_report_' . md5( $record ), $seeded );
ck( 'a stored website that is not an address is drawn as text, never as a link to the page itself (1.123.59)', array(
    1 === preg_match( '#<span class="wpcpm-field__value">my site</span>#', $read_bad ),
    false !== strpos( $read_bad, 'href=""' ),
), array( true, false ) );

echo "\n=== The Track Builder's rules accept the four original tracks' forms (1.100.0) ===\n";

require_once __DIR__ . '/../includes/tracks/class-wpcpm-track-palette.php';
require_once __DIR__ . '/../includes/tracks/class-wpcpm-track-definition.php';
require_once __DIR__ . '/../includes/tracks/class-wpcpm-tracks.php';

ck( 'the definition\'s groups are the form\'s, in order', WPCPM_Track_Definition::GROUPS, array_keys( WPCPM_Student_Report_Form::groups() ) );

ck( 'the ten columns the syncs own are all reserved, so a renamed sync key cannot shrink the list unseen', WPCPM_Tracks::reserved_columns(), array( 'Name', 'Email', 'Status', 'Mentor', 'Educational institution', 'Internship Start Date', 'Internship End Date', 'Personal link', '50h personal link', 'Dev Track ONLY personal link' ) );

foreach ( array( '150h', '50h', 'dev', 'design' ) as $parity_key ) {
	$parity_questions  = WPCPM_Student_Report_Form::fields( $parity_key );
	$parity_definition = array(
		'schema_version' => WPCPM_Track_Definition::SCHEMA_VERSION,
		'status'         => 'Parity ' . $parity_key,
		'key'            => 'parity-' . $parity_key,
		'label'          => 'Parity ' . $parity_key,
		'hue'            => 'blue',
		'questions'      => $parity_questions,
	);

	ck( sprintf( 'every rule accepts the %s form, none of its columns a sync column', $parity_key ), WPCPM_Track_Definition::validate( $parity_definition, array( 'reserved_columns' => WPCPM_Tracks::reserved_columns() ) ), array() );
	ck( sprintf( 'and so does the hours rule check() asks: the %s form holds Hours alone in Total hours (TRACKS-3)', $parity_key ), WPCPM_Track_Definition::check_hours( $parity_definition ), array() );
	ck( sprintf( 'the %s form compiles back to itself', $parity_key ), WPCPM_Track_Definition::compile_fields( $parity_definition ), $parity_questions );
	ck( sprintf( 'and the %s form survives storage byte for byte', $parity_key ), WPCPM_Track_Definition::decode( WPCPM_Track_Definition::encode( $parity_definition ) ), $parity_definition );
}

foreach ( array( '150h', '50h', 'dev', 'design' ) as $move_key ) {
	ck( sprintf( 'fields() answers the %s track\'s compiled form: its seed\'s questions, the authoring notes aside', $move_key ), WPCPM_Student_Report_Form::fields( $move_key ), wpcpm_compiled_seeds()['fields'][ $move_key ] );

	$move_definition = array(
		'schema_version' => WPCPM_Track_Definition::SCHEMA_VERSION,
		'status'         => 'Parity ' . $move_key,
		'key'            => 'parity-' . $move_key,
		'label'          => 'Parity ' . $move_key,
		'hue'            => 'blue',
		'questions'      => wpcpm_compiled_seeds()['fields'][ $move_key ],
	);

	ck( sprintf( 'normalizing the %s form changes nothing, so its definition can be held to it byte for byte', $move_key ), WPCPM_Track_Definition::normalize( $move_definition )['questions'], $move_definition['questions'] );
}

// The promise that the Developer and Designer Tracks' three alumni answers never reach a school is
// kept by the flag on each compiled form alone, since the list of names is gone (the design's section
// 10). The three names are written out, so the check does not take them from the flag it checks.
$alumni_names = array( 'Alumni program: mentoring opt-in', 'Alumni program: personal email', 'Contributing beyond WP Credits' );

foreach ( array( 'dev', 'design' ) as $alumni_key ) {
	$alumni_form    = wpcpm_compiled_seeds()['fields'][ $alumni_key ];
	$alumni_flagged = array_keys( array_filter( $alumni_form, static function ( $spec ) { return ! empty( $spec['hide_from_institution'] ); } ) );
	$alumni_lost    = array_values( array_diff( array_keys( $alumni_form ), array_keys( WPCPM_Student_Report_Form::for_institution( $alumni_form ) ) ) );

	sort( $alumni_flagged );
	sort( $alumni_lost );

	ck( sprintf( 'the compiled %s form flags its three alumni answers to be kept off the institution\'s view, and no other question', $alumni_key ), $alumni_flagged, $alumni_names );
	ck( sprintf( 'and for_institution() takes exactly those three off the compiled %s form', $alumni_key ), $alumni_lost, $alumni_names );
}

ck(
	'for_institution() drops a question the flag keeps off the institution\'s view, and keeps the rest',
	array_keys( WPCPM_Student_Report_Form::for_institution( array( 'Flagged' => array( 'type' => 'text', 'hide_from_institution' => true ), 'Shown' => array( 'type' => 'text' ) ) ) ),
	array( 'Shown' )
);

// The flag is the whole rule now: no list of names stands behind it. The Developer Track's compiled
// form with the flag taken off its three alumni answers keeps the two that are not an email question
// on the institution's view, and the email one goes by its type, as every email question does.
$unflagged = wpcpm_compiled_seeds()['fields']['dev'];

foreach ( $alumni_names as $alumni_name ) {
	unset( $unflagged[ $alumni_name ]['hide_from_institution'] );
}

ck( 'for_institution() keeps a question nothing flags, whatever it is called, and drops an email question by its type',
	array_values( array_intersect( $alumni_names, array_keys( WPCPM_Student_Report_Form::for_institution( $unflagged ) ) ) ),
	array( 'Alumni program: mentoring opt-in', 'Contributing beyond WP Credits' ) );

echo "\n=== The hand-written forms are gone ===\n";

ck( 'builtin_fields(), the helper that placed the Developer Track\'s questions, and the list of alumni names are all removed',
	array( method_exists( 'WPCPM_Student_Report_Form', 'builtin_fields' ), method_exists( 'WPCPM_Student_Report_Form', 'insert_after' ), defined( 'WPCPM_Student_Report_Form::ALUMNI_FIELDS' ) ),
	array( false, false, false ) );

$still_named = array();

foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( dirname( __DIR__ ) . '/includes', FilesystemIterator::SKIP_DOTS ) ) as $shipped ) {
	if ( 'php' === $shipped->getExtension() && false !== strpos( (string) file_get_contents( $shipped->getPathname() ), 'builtin_fields(' ) ) {
		$still_named[] = substr( $shipped->getPathname(), strlen( dirname( __DIR__ ) ) + 1 );
	}
}

ck( 'and no shipped file calls builtin_fields() any more', $still_named, array() );

// What `fields()` answers for a key no live track holds, and for a student on no track: the 150-hour
// track's compiled form, the one it answered while the hand-written 150-hour set was the fallback.
ck( 'a key no live track holds, and a student on no track, read the 150-hour track\'s compiled form',
	array( WPCPM_Student_Report_Form::fields( 'nope' ) === wpcpm_compiled_seeds()['fields']['150h'], WPCPM_Student_Report_Form::fields( '' ) === wpcpm_compiled_seeds()['fields']['150h'] ),
	array( true, true ) );


echo "\n=== The preview: the same loop, empty values, no form (1.106.0) ===\n";

// The three renders above, byte for byte. In 1.106.0 the group loop and the hours field moved
// out of render_body() and render_hours() into render_groups() and render_hours_field(), and
// this pins that nothing a student sees moved with them. A markup change that is meant updates
// these three hashes knowingly (1.122.29: the text boxes lost `inputmode="url"`, so the
// editable hash moved and the two read-only renders did not).
ck( 'render_body() draws what it drew before the loop moved out, the form\'s own wpcpm_from apart (1.123.58)',
	array( md5( $read ), md5( str_replace( '<input type="hidden" name="wpcpm_from" value="form" />', '', $edit ) ), md5( body_50h() ) ),
	array( '9ac719628c91cf7302c39d246d191e31', '57ea1db38a98bc090acfef5b1d5db9c6', '8e7234816827737bb6e374d6737fa154' ) );

// A body drawn from a record with nothing in it, so its fieldsets can be held against the
// preview's, which has no record at all.
$GLOBALS['umeta'][ $sid ][ WPCPM_Students_Sync::META_RECORD_ID ] = 'recEmpty000000001';
set_transient( 'wpcpm_report_' . md5( 'recEmpty000000001' ), array() );
$GLOBALS['rec'] = 'recEmpty000000001';
$blank          = body( false, true );
$GLOBALS['rec'] = $record;
$GLOBALS['umeta'][ $sid ][ WPCPM_Students_Sync::META_RECORD_ID ] = $record;

ob_start();
// fields() takes the track's key, the way render_body() reaches it through WPCPM_Program::track().
WPCPM_Student_Report_Form::render_preview( WPCPM_Student_Report_Form::fields( WPCPM_Program::track( WPCPM_Program::STATUS_DEV ) ) );
$preview = ob_get_clean();

/** The fieldsets of a render, from the first `<fieldset` to the last `</fieldset>`. */
function fieldsets( $html ) {
	$from = strpos( $html, '<fieldset' );
	$to   = strrpos( $html, '</fieldset>' );

	return false === $from || false === $to ? '' : substr( $html, $from, $to + 11 - $from );
}

// Preview says Optional where the student's page on the shared parts does, on a row's state tag and at the personal email's
// label; this drawing of the report, from before those parts, has neither (bin/test-track-publish-view.php names them).
$said_optional = ' <span class="wpcpm-field__required">Optional</span>';
ck( 'the preview draws the same fieldsets as a report with nothing filled in, but for the word Optional at the row of optional courses and at the personal email',
	array( '' !== fieldsets( $preview ), str_replace( $said_optional, '', fieldsets( $preview ) ) === fieldsets( $blank ), substr_count( $preview, $said_optional ), substr_count( $blank, '>Optional</span>' ) ),
	array( true, true, 2, 0 ) );

ck( 'the hours box comes first, in the hours wrapper, without its Save button',
	array(
		strpos( $preview, 'class="wpcpm-hours"' ) < strpos( $preview, '<fieldset' ),
		substr_count( $preview, 'wpcpm-hours__label' ),
		substr_count( $preview, 'Save hours' ),
	),
	array( true, 1, 0 ) );

ck( 'and nothing in it is a form: no form, no nonce, no action, no Save button',
	array( substr_count( $preview, '<form' ), substr_count( $preview, '_wpnonce' ), substr_count( $preview, 'name="action"' ), substr_count( $preview, 'Save my report' ) ),
	array( 0, 0, 0, 0 ) );

ck( 'the controls are drawn enabled, as a student sees them, inside the report wrappers',
	array( substr_count( $preview, 'disabled="disabled"' ), substr_count( $preview, '<div class="wpcpm-report">' ), substr_count( $preview, 'wpcpm-report__body--preview' ) ),
	array( 0, 1, 1 ) );

ob_start();
WPCPM_Student_Report_Form::render_preview( WPCPM_Student_Report_Form::fields( WPCPM_Program::track( WPCPM_Program::STATUS_DESIGN ) ) );
$design = ob_get_clean();

ck( 'the Designer Track\'s ten screenshot questions show their upload boxes, no picture and no remove button',
	array( substr_count( $design, 'type="file"' ), substr_count( $design, '<img' ), substr_count( $design, 'wpcpm-report__image-remove' ) ),
	array( 10, 0, 0 ) );

ck( 'a field set with no hours question draws no hours box',
	substr_count( ( function () { ob_start(); WPCPM_Student_Report_Form::render_preview( array( 'Notes' => array( 'type' => 'textarea', 'label' => 'Notes', 'group' => 'project' ) ) ); return ob_get_clean(); } )(), 'wpcpm-hours' ),
	0 );

// TRACKS-3: the student's page draws the hours box beside the course button when the track has a
// course, and in a section of its own when it has none, so the preview takes the course and draws
// the same: the button is the one My course prints, pinned in bin/test-student-modules.php too.
$course_fields = array(
	'Hours' => WPCPM_Student_Report_Form::fields( '150h' )['Hours'],
	'Notes' => array( 'type' => 'textarea', 'label' => 'Notes', 'group' => 'project' ),
);
$course_button = '<p class="wpcpm-student__actions"><a class="wpcpm-button" href="https://learn.wordpress.org/course/wordpress-credits/" target="_blank" rel="noopener noreferrer">Open your course</a></p>';

ob_start();
WPCPM_Student_Report_Form::render_preview( $course_fields, 'https://learn.wordpress.org/course/wordpress-credits/' );
$with_course = ob_get_clean();
ob_start();
WPCPM_Student_Report_Form::render_preview( $course_fields, '' );
$no_course = ob_get_clean();

ck( 'with a course, the preview draws the button that opens it, then the hours box, in the columns My course draws them in',
	array(
		substr_count( $with_course, '<div class="wpcpm-student__course-cols">' . $course_button . '<div class="wpcpm-hours">' ),
		strpos( $with_course, 'class="wpcpm-hours"' ) < strpos( $with_course, '<fieldset' ),
	),
	array( 1, true ) );

ck( 'with none, the hours box alone, as the section of its own draws it, and no button',
	array( substr_count( $no_course, 'Open your course' ), substr_count( $no_course, 'wpcpm-student__course-cols' ), substr_count( $no_course, '<div class="wpcpm-report__body wpcpm-report__body--preview"><div class="wpcpm-hours">' ) ),
	array( 0, 0, 1 ) );

// A track's partnership line sits where the student's page puts it: after the course button and the
// hours box, after the box alone, or on its own, and before the report in every case. The line is
// the partners class's own HTML (bin/test-track-partners.php), handed over as it was built.
$partner_line = '<div class="wpcpm-student__partners"><p class="wpcpm-student__partners-lead">In partnership with</p><ul class="wpcpm-student__partners-list"><li class="wpcpm-student__partner"><span class="wpcpm-student__partner-name">Acme Tools</span></li></ul></div>';

ob_start();
WPCPM_Student_Report_Form::render_preview( $course_fields, 'https://learn.wordpress.org/course/wordpress-credits/', $partner_line );
$with_course_line = ob_get_clean();
ob_start();
WPCPM_Student_Report_Form::render_preview( $course_fields, '', $partner_line );
$no_course_line = ob_get_clean();
ob_start();
WPCPM_Student_Report_Form::render_preview( array( 'Notes' => array( 'type' => 'textarea', 'label' => 'Notes', 'group' => 'project' ) ), '', $partner_line );
$bare_line = ob_get_clean();
ob_start();
WPCPM_Student_Report_Form::render_preview( $course_fields, 'https://learn.wordpress.org/course/wordpress-credits/', '' );
$with_course_none = ob_get_clean();

ck( 'the partnership line follows the course columns, the hours box alone, or opens the preview, and comes before the report each time',
	array(
		substr_count( $with_course_line, '</div></div>' . $partner_line . '<div class="wpcpm-report">' ),
		strpos( $with_course_line, $course_button ) < strpos( $with_course_line, $partner_line ),
		substr_count( $no_course_line, '</div>' . $partner_line . '<div class="wpcpm-report">' ),
		strpos( $no_course_line, 'class="wpcpm-hours"' ) < strpos( $no_course_line, $partner_line ),
		substr_count( $bare_line, '<div class="wpcpm-report__body wpcpm-report__body--preview">' . $partner_line . '<div class="wpcpm-report">' ),
	),
	array( 1, true, 1, true, 1 ) );
ck( 'and with no line, the preview is what it was', $with_course_none, $with_course );

echo "\n=== The report a mentor opens shows the hours, read only ===\n";

/**
 * One student's report body, read only, as the route draws it for one audience.
 *
 * @param int    $student_id Student user ID.
 * @param string $status     Their Students Reports status, which picks the form.
 * @param string $audience   `mentor`, `manager` or `institution`, as `audience_for()` answers.
 * @return string
 */
function read_as( $student_id, $status, $audience ) {
	$method = new ReflectionMethod( 'WPCPM_Student_Report_Form', 'render_body' );

	if ( PHP_VERSION_ID < 80100 ) {
		$method->setAccessible( true );
	}

	ob_start();
	$method->invoke( null, new WP_User( $student_id ), array( 'program' => $status ), true, $audience );

	return (string) ob_get_clean();
}

/**
 * The Total hours group of a report body, from its fieldset to the fieldset's end, or ''.
 *
 * @param string $html A report body.
 * @return string
 */
function hours_group( $html ) {
	$from = strpos( $html, '<fieldset class="wpcpm-report__group wpcpm-report__group--hours">' );

	return false === $from ? '' : substr( $html, $from, strpos( $html, '</fieldset>', $from ) + 11 - $from );
}

// Two students and their two mentors. Mia (60) mentors the student on account 8, Max (61) the
// one on account 9; each mentor's synced list is the authority the route reads.
$GLOBALS['umeta'][8][ WPCPM_Students_Sync::META_RECORD_ID ]  = 'recStudent0000002';
$GLOBALS['umeta'][9][ WPCPM_Students_Sync::META_RECORD_ID ]  = 'recStudent0000003';
$GLOBALS['umeta'][60][ WPCPM_Mentors_Sync::META_MENTEES ] = array( array( 'record_id' => 'recStudent0000002' ) );
$GLOBALS['umeta'][61][ WPCPM_Mentors_Sync::META_MENTEES ] = array( array( 'record_id' => 'recStudent0000003' ) );

// Seeded through the cache `values()` reads first, the way Airtable sends a Number column.
set_transient( 'wpcpm_report_' . md5( 'recStudent0000002' ), array( 'Hours' => 42 ) );
set_transient( 'wpcpm_report_' . md5( 'recStudent0000003' ), array( 'Hours' => 99 ) );

$GLOBALS['uid']  = 60;
$GLOBALS['caps'] = false;

$mentor_read = read_as( 8, WPCPM_Program::STATUS_150H, WPCPM_Student_Report_Form::audience_for( 'recStudent0000002' ) );
$group       = hours_group( $mentor_read );

ck( 'the route reads Mia as her own student\'s mentor', WPCPM_Student_Report_Form::audience_for( 'recStudent0000002' ), 'mentor' );
ck( 'and the report she opens draws the Total hours group', false !== strpos( $group, '<legend>Total hours</legend>' ), true );
ck( 'with the hours as a read-only row, under the question the student answers',
	preg_match( '#<p class="wpcpm-field wpcpm-field--read wpcpm-field--number" id="wpcpm-report-[a-f0-9]+"><span class="wpcpm-field__label">Hours contributed</span><span class="wpcpm-field__value">42</span></p>#', $group ),
	1 );
ck( 'and no box to edit, no Save button, no form', array( strpos( $mentor_read, 'type="number"' ), strpos( $mentor_read, 'Save hours' ), strpos( $mentor_read, '<form' ) ), array( false, false, false ) );
ck( 'drawn once, first, before the other groups', array( substr_count( $mentor_read, 'Hours contributed' ), strpos( $mentor_read, '<fieldset' ) === strpos( $mentor_read, '<fieldset class="wpcpm-report__group wpcpm-report__group--hours">' ) ), array( 1, true ) );

// The figure is the one the student's own box shows: the same cell of the same record, read
// through the same cache, and printed as the base sent it.
$GLOBALS['uid'] = 8;
ob_start();
WPCPM_Student_Report_Form::render_hours( new WP_User( 8 ), array( 'record_id' => 'recStudent0000002', 'program' => WPCPM_Program::STATUS_150H ) );
$own_box        = (string) ob_get_clean();
$GLOBALS['uid'] = 60;

ck( 'the student\'s own box holds the same 42', preg_match( '#<input type="number" id="wpcpm-report-[a-f0-9]+" name="report\[[a-f0-9]+\]" value="42"#', $own_box ), 1 );
// My course as the Student Report Card prints it, for the layout harness: the course button and this real hours box
// with its Save hours button, inside the section render_links() draws (test-student-modules pins that wrapper).
if ( function_exists( 'wpcpm_layout_keep' ) ) {
	ob_start();
	WPCPM_Students_Dashboard::render_course_button( 'https://learn.example/course' );
	wpcpm_layout_keep( 'student my course, the button and the hours box', '<section class="wpcpm-student__section wpcpm-student__links wpcpm-student__links--course"><h3 class="wpcpm-student__heading">My course</h3><div class="wpcpm-student__course-cols">' . ob_get_clean() . $own_box . '</div></section>', 'student' );
}

// Zero is an answer: the student logged none, which is not "Not filled in".
set_transient( 'wpcpm_report_' . md5( 'recStudent0000002' ), array( 'Hours' => 0 ) );
$zero = hours_group( read_as( 8, WPCPM_Program::STATUS_150H, 'mentor' ) );

ck( 'zero hours reads as 0, not as an unanswered question', array( false !== strpos( $zero, '<span class="wpcpm-field__value">0</span>' ), strpos( $zero, 'Not filled in' ) ), array( true, false ) );

set_transient( 'wpcpm_report_' . md5( 'recStudent0000002' ), array() );
ck( 'and a count nobody has logged says so', false !== strpos( hours_group( read_as( 8, WPCPM_Program::STATUS_150H, 'mentor' ) ), 'Not filled in' ), true );

set_transient( 'wpcpm_report_' . md5( 'recStudent0000002' ), array( 'Hours' => 42 ) );

// A track with no hours target still has its Hours question, and the group is drawn the same:
// the count alone, with no target asked for.
ck( 'a track with no hours target draws the group the same way', false !== strpos( hours_group( read_as( 8, WPCPM_Program::STATUS_DEV, 'mentor' ) ), '<span class="wpcpm-field__value">42</span>' ), true );

// A program manager reading the same report from a mentor's page reads what the mentor reads.
$manager_group = hours_group( read_as( 8, WPCPM_Program::STATUS_150H, 'manager' ) );
ck( 'a program manager reading it from a mentor\'s page sees the same group', array( '' !== $manager_group, $manager_group === $group ), array( true, true ) );

// The school's copy is unchanged: its roster prints the hours in their own column.
ck( 'the copy an institution opens draws no hours group', hours_group( read_as( 8, WPCPM_Program::STATUS_150H, 'institution' ) ), '' );

echo "\n=== Never another mentor's student's hours ===\n";

// A request built by hand, for the record of a student on Max's list.
ck( 'the route refuses Mia the report of Max\'s student', WPCPM_Student_Report_Form::rest_permission( array( 'record' => 'recStudent0000003' ) ), false );
ck( 'while it lets her read her own', WPCPM_Student_Report_Form::rest_permission( array( 'record' => 'recStudent0000002' ) ), true );

// And behind the fence, the same list again: a record not on her list is never read as hers,
// so whatever else might let such a request through, the body it drew would carry no hours.
ck( 'a record not on her list is not read as hers', WPCPM_Student_Report_Form::audience_for( 'recStudent0000003' ), 'institution' );
ck( 'and the body drawn for that reading holds no hours', array( hours_group( read_as( 9, WPCPM_Program::STATUS_150H, WPCPM_Student_Report_Form::audience_for( 'recStudent0000003' ) ) ), strpos( read_as( 9, WPCPM_Program::STATUS_150H, 'institution' ), '<span class="wpcpm-field__value">99</span>' ) ), array( '', false ) );

$GLOBALS['uid'] = 0;

echo "\n=== The Student Report Card names a pending student's course ===\n";

// The card's own program table, drawn with the real shared row (`WPCPM_Program::program_field()`);
// bin/test-student-modules.php draws the page around it with a stand-in for that row.

if ( ! function_exists( 'add_query_arg' ) ) {
	/**
	 * Core's, in both of its forms, for the card's portrait: arguments appended to a URL.
	 *
	 * @param string|array $key   Query key, or an array of them with their values.
	 * @param mixed        $value Query value, or the URL when `$key` is an array.
	 * @param string       $url   The URL.
	 * @return string
	 */
	function add_query_arg( $key, $value = null, $url = null ) {
		$args = is_array( $key ) ? $key : array( $key => $value );
		$url  = is_array( $key ) ? (string) $value : (string) $url;

		return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args );
	}
}

/**
 * A student as the card is handed one, with the address the card prints. Each program row below
 * carries a WordPress.org username, so the portrait is the profile's and no Gravatar is asked for.
 */
class WPCPM_Test_Card_Student extends WP_User {
	public $user_email = 'administrator@example.test';
}

$program_table = static function ( array $program ) use ( $sid ) {
	if ( ! method_exists( 'WPCPM_Students_Dashboard', 'render_programs' ) ) {
		return '';
	}
	$method = new ReflectionMethod( 'WPCPM_Students_Dashboard', 'render_programs' );

	if ( PHP_VERSION_ID < 80100 ) {
		$method->setAccessible( true );
	}

	ob_start();
	$method->invoke( null, $program, new WPCPM_Test_Card_Student( $sid ) );

	return (string) ob_get_clean();
};
$program_cell = static function ( $html ) {
	return preg_match( '#<span class="wpcpm-student__program-name">(.*?)</span>#s', $html, $m ) ? $m[1] : null;
};

$GLOBALS['umeta'][ $sid ][ WPCPM_Students_Sync::META_COURSE ] = WPCPM_Program::STATUS_DEV;

// Names are plain text (owner, 15 Dec 2026): the course opens from My course, right under the list.
ck( 'My programs fallback names a pending student\'s course, as plain text',
    $program_cell( $program_table( array( 'program' => WPCPM_Program::STATUS_PENDING, 'record_id' => $record, 'username' => 'pendingstudent' ) ) ),
    esc_html( WPCPM_Program::label( WPCPM_Program::STATUS_DEV ) ) );

$GLOBALS['umeta'][ $sid ][ WPCPM_Students_Sync::META_COURSE ] = '';

ck( 'and with no course known it says Pending graduation alone, with no link',
    $program_cell( $program_table( array( 'program' => WPCPM_Program::STATUS_PENDING, 'record_id' => $record, 'username' => 'pendingstudent' ) ) ), 'Pending graduation' );

unset( $GLOBALS['umeta'][ $sid ][ WPCPM_Students_Sync::META_COURSE ] );

echo "\n=== The preview draws a question filled in by the program without a box (1.123.46) ===\n";

// The Track Builder's preview runs the student's own loop with empty answers, so a question flagged
// `read_only` comes out as it does on a card that has no value for it yet: the words and the help,
// and nothing to type into. bin/test-report-images.php saves one through the real handler.
$program_code = 'Certificate code (Foundations Track)';
$program_key  = WPCPM_Student_Report_Form::key( $program_code );

ob_start();
WPCPM_Student_Report_Form::render_preview(
	array(
		'Closing post URL' => array( 'label' => 'Your closing post', 'type' => 'url', 'group' => 'wrapup' ),
		$program_code      => array( 'label' => 'When visible, copy and paste this number in the course Final Lesson Quiz', 'type' => 'text', 'group' => 'wrapup', 'help' => 'Please, do not modify this field by yourself.', 'read_only' => true ),
	)
);
$program_preview = ob_get_clean();

ck( 'the preview draws the question\'s words and its help as a row, with no control and no name to post',
	array(
		false !== strpos( $program_preview, '<p class="wpcpm-field wpcpm-field--read wpcpm-field--by-program wpcpm-field--text" id="wpcpm-report-' . $program_key . '"><span class="wpcpm-field__label">When visible, copy and paste this number in the course Final Lesson Quiz</span><span class="wpcpm-field__hint">Please, do not modify this field by yourself.</span></p>' ),
		substr_count( $program_preview, 'report[' . $program_key . ']' ),
		1 === preg_match( '/<(input|textarea|select)[^>]*id="wpcpm-report-' . $program_key . '"/', $program_preview ),
	),
	array( true, 0, false ) );
ck( 'beside a question that is still a box', false !== strpos( $program_preview, 'name="report[' . WPCPM_Student_Report_Form::key( 'Closing post URL' ) . ']"' ), true );

echo "\n=== A refused save keeps what was typed, and names the answer at its field (1.123.58) ===\n";

/*
 * The real `handle_save()` over the real Airtable client, answered from a queue, and the page drawn
 * on the next request. The handler ends at its redirect, which throws here, so the request ends
 * where it would. The page is drawn by an Administrator holding the student's pending flash: the
 * flash memoizes per request, so the next request is a fresh account with the user meta copied
 * across (bin/test-settings.php's `next_request()`), and only a manager or the student may draw
 * the student's form.
 */
class WPCPM_Test_Report_Left extends Exception {}

function wp_safe_redirect( $url ) { throw new WPCPM_Test_Report_Left( (string) $url ); }
function check_admin_referer( $a = -1, $q = '_wpnonce' ) { return true; }
function wp_die( $m = '', $c = 0 ) { throw new WPCPM_Test_Report_Left( 'died: ' . ( is_string( $m ) ? $m : '' ) ); }
function wp_unslash( $v ) { return is_array( $v ) ? array_map( 'wp_unslash', $v ) : stripslashes( (string) $v ); }
function delete_user_meta( $id, $k ) { unset( $GLOBALS['umeta'][ (int) $id ][ $k ] ); return true; }
function wp_remote_request( $url, $args = array() ) {
	$GLOBALS['report_sent'][] = array( 'url' => $url, 'args' => $args );

	return array_shift( $GLOBALS['report_queue'] );
}
function wp_remote_retrieve_response_code( $r ) { return is_array( $r ) ? ( $r['response']['code'] ?? 200 ) : 0; }
function wp_remote_retrieve_body( $r ) { return is_array( $r ) ? ( $r['body'] ?? '' ) : ''; }
function wp_remote_retrieve_header( $r, $h ) { return ''; }
// Core's, for the class the card's outcome paragraph is given.
function sanitize_html_class( $class ) { return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $class ); }

// The question before a smaller total of hours is saved: every nonce here is the one `wp_create_nonce()` gives.
function wp_verify_nonce( $nonce, $action = -1 ) { return 'nonce' === (string) $nonce ? 1 : false; }
function wp_nonce_ays( $action ) { throw new WPCPM_Test_Report_Left( 'ays: ' . $action ); }
function wp_get_referer() { return false; }

require_once __DIR__ . '/../includes/class-wpcpm-form-errors.php';
require_once __DIR__ . '/../includes/class-wpcpm-dashboard-card.php';
require_once __DIR__ . '/../includes/class-wpcpm-request.php';

$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = array( 'api_token' => 'test-token', 'base_id' => 'appTest', 'reports_table' => 'tblReports' );

$rf_sid    = 40;
$rf_record = 'recSTUDENT0000001';
$rf_grade  = WPCPM_Student_Report_Form::key( 'Open source basics and WordPress - final grade' );
$rf_slack  = WPCPM_Student_Report_Form::key( 'Slack Name' );
$rf_summ   = WPCPM_Student_Report_Form::key( 'Contribution Project Summary' );
$rf_hours  = WPCPM_Student_Report_Form::key( 'Hours' );
$rf_prog   = array( 'program' => WPCPM_Program::STATUS_150H, 'record_id' => $rf_record );

/**
 * Post the report form as the student, Airtable answering with `$code`.
 *
 * @param array  $report The answers, form key => value.
 * @param string $from   The posted `wpcpm_from`, or '' for none.
 * @param int    $code   What Airtable answers the write with; 0 when no write is expected.
 * @return string Where the handler sent the student.
 */
function report_post( array $report, $from = '', $code = 200 ) {
	global $rf_sid, $rf_record, $rf_prog;

	// F5 (1.123.99): `rf_as` names an Administrator posting on the student's card instead of the student.
	$GLOBALS['uid']          = isset( $GLOBALS['rf_as'] ) ? (int) $GLOBALS['rf_as'] : $rf_sid;
	$GLOBALS['caps']         = isset( $GLOBALS['rf_as'] );
	$GLOBALS['report_sent']  = array();
	$GLOBALS['report_queue'] = $code ? array( array( 'response' => array( 'code' => $code ), 'headers' => array(), 'body' => json_encode( 200 === $code ? array( 'records' => array( array( 'id' => $rf_record, 'fields' => array() ) ) ) : array( 'error' => array( 'type' => 'INVALID_VALUE_FOR_COLUMN', 'message' => 'Refused.' ) ) ) ) ) : array();

	$GLOBALS['umeta'][ $rf_sid ][ WPCPM_Students_Sync::META_RECORD_ID ] = $rf_record;
	$GLOBALS['umeta'][ $rf_sid ][ WPCPM_Students_Sync::META_PROGRAM ]   = $rf_prog;
	unset( $GLOBALS['umeta'][ $rf_sid ][ WPCPM_Flash::META ] );

	set_transient( 'wpcpm_report_' . md5( $rf_record ), array( 'Slack Name' => 'stored-slack', 'Hours' => 5, 'Open source basics and WordPress - final grade' => 70 ) );

	$_POST  = array( '_wpnonce' => 'nonce', 'student' => (string) $rf_sid, 'report' => $report );
	$_FILES = array();

	if ( '' !== $from ) {
		$_POST['wpcpm_from'] = $from;
	}

	try {
		WPCPM_Student_Report_Form::handle_save();
	} catch ( WPCPM_Test_Report_Left $left ) {
		return $left->getMessage();
	}

	return '';
}

/**
 * The next request, as an Administrator holding what the student's last request left.
 *
 * @param callable $run What the next request does.
 * @return mixed What it returns.
 */
function report_next( $run ) {
	static $next = 900;

	global $rf_sid;

	++$next;

	$GLOBALS['umeta'][ $next ] = isset( $GLOBALS['umeta'][ $rf_sid ] ) ? $GLOBALS['umeta'][ $rf_sid ] : array();
	$GLOBALS['uid']            = $next;
	$GLOBALS['caps']           = true;
	$result                    = $run();
	$GLOBALS['uid']            = $rf_sid;
	$GLOBALS['caps']           = false;

	return $result;
}

/**
 * The student's page as the next request draws it: the hours box, then the report form. The record
 * is read from the cache, seeded as Airtable holds it, since a save that went through cleared it.
 */
function report_page() {
	global $rf_sid, $rf_prog, $rf_record;

	set_transient( 'wpcpm_report_' . md5( $rf_record ), array( 'Slack Name' => 'stored-slack', 'Hours' => 5, 'Open source basics and WordPress - final grade' => 70 ) );

	return report_next(
		static function () use ( $rf_sid, $rf_prog ) {
			ob_start();
			echo '<div id="hours-box">';
			WPCPM_Student_Report_Form::render_hours( new WP_User( $rf_sid ), $rf_prog );
			echo '</div>';
			WPCPM_Student_Report_Form::render( new WP_User( $rf_sid ), $rf_prog );

			return (string) ob_get_clean();
		}
	);
}

/** The opening tag of a control, found by its form key. */
function report_control( $html, $key ) {
	return preg_match( '/<(?:input|textarea|select)(?![^>]*type="hidden")[^>]*name="report\[' . preg_quote( $key, '/' ) . '\][^"]*"[^>]*>/', $html, $m ) ? $m[0] : '';
}

$typed = array(
	$rf_slack => 'typed-slack',
	$rf_summ  => "I fixed the docs.\nThen I fixed more.",
	$rf_grade => '91',
);

$went = report_post( $typed, '', 422 );
$page = report_page();

ck( 'an Airtable refusal keeps every answer typed and draws the form from them, open',
	array(
		substr( $went, -strlen( '#wpcpm-report-form' ) ),
		false !== strpos( report_control( $page, $rf_slack ), 'value="typed-slack"' ),
		false !== strpos( $page, '>I fixed the docs.' . "\n" . 'Then I fixed more.</textarea>' ),
		false !== strpos( report_control( $page, $rf_grade ), 'value="91"' ),
		1 === preg_match( '/<details class="wpcpm-report__disclosure" open>/', $page ),
		false !== strpos( $page, 'Airtable did not take your report. Your answers are still in the form below: save it again in a moment.' ),
		strpos( $page, 'stored-slack' ),
	),
	array( '#wpcpm-report-form', true, true, true, true, true, false ) );

ck( 'an Airtable refusal stamps no report save: nothing was written',
	isset( $GLOBALS['umeta'][ $rf_sid ][ WPCPM_Student_Activity::META_REPORT ] ), false );
ck( 'and the refusal is an alert in the error tone, carrying data-wpcpm-card-message, so the page moves the focus to it, as the hours box does',
	array(
		false !== strpos( $page, '<p class="wpcpm-calls__message wpcpm-calls__message--error is-error" role="alert" tabindex="-1" data-wpcpm-card-message>Airtable did not take your report. Your answers are still in the form below: save it again in a moment.</p>' ),
		false !== strpos( $page, 'role="status">Airtable did not take your report.' ),
	),
	array( true, false ) );

// Every other error-toned outcome is an alert focused on load too (1.123.58, trial T12): here the one
// a student whose record cannot be found is given. The flash as the handler leaves it.
$GLOBALS['umeta'][ $rf_sid ]['wpcpm_flash'] = array( 'report' => 'report-no-record', 'report-from' => WPCPM_Student_Report_Form::FROM_FORM );
$no_record_page = report_page();
ck( 'a record that cannot be found is said as an alert in the error tone, carrying data-wpcpm-card-message, and no status',
	array(
		false !== strpos( $no_record_page, '<p class="wpcpm-calls__message wpcpm-calls__message--error is-error" role="alert" tabindex="-1" data-wpcpm-card-message>Your record could not be found in the program data, so there is nothing to save to.</p>' ),
		false !== strpos( $no_record_page, 'role="status">Your record could not be found' ),
	),
	array( true, false ) );

report_post( array( $rf_grade => '85%', $rf_slack => 'typed-slack' ) );
$kept_entry = report_next( static function () use ( $rf_record ) { return WPCPM_Flash::kept( 'report-form:' . $rf_record ); } );

report_post( array( $rf_grade => '85%', $rf_slack => 'typed-slack' ) );
$page = report_page();

ck( 'a rejected grade is named at its field, aria-invalid, its sentence beside it, and the summary links it',
	array(
		$kept_entry['problems'],
		$kept_entry['values'][ $rf_grade ] ?? null,
		false !== strpos( report_control( $page, $rf_grade ), 'aria-invalid="true"' ),
		false !== strpos( report_control( $page, $rf_grade ), 'value="85%"' ),
		false !== strpos( $page, '<p class="wpcpm-field__problem" id="wpcpm-report-' . $rf_grade . '-problem">Write the number only, such as 85.</p>' ),
		false !== strpos( $page, '<h3 class="wpcpm-errors__title">One answer needs a change</h3>' ),
		false !== strpos( $page, '<a href="#wpcpm-report-' . $rf_grade . '">Open source basics and WordPress</a>' ),
	),
	array( array( $rf_grade => 'Write the number only, such as 85.' ), '85%', true, true, true, true, true ) );

$went = report_post( array( $rf_hours => '12' ), 'hours' );
$page = report_page();
$box  = substr( $page, 0, (int) strpos( $page, '<details' ) );

ck( 'the hours box saves back to My course with Hours saved inside it, and does not open the report form',
	array(
		substr( $went, -strlen( '#wpcpm-module-course' ) ),
		false !== strpos( $box, '<p class="wpcpm-hours__message wpcpm-hours__message--success is-success" role="status" tabindex="-1" data-wpcpm-card-message>Hours saved.</p>' ),
		1 === preg_match( '/<details class="wpcpm-report__disclosure">/', $page ),
		strpos( $page, 'Your report form is saved' ),
	),
	array( '#wpcpm-module-course', true, true, false ) );

ck( 'a save Airtable accepted stamps the report save as activity',
	isset( $GLOBALS['umeta'][ $rf_sid ][ WPCPM_Student_Activity::META_REPORT ] ) && (int) $GLOBALS['umeta'][ $rf_sid ][ WPCPM_Student_Activity::META_REPORT ] > 0, true );

$went = report_post( array( $rf_hours => 'twelve' ), 'hours', 0 );
$page = report_page();
$box  = substr( $page, 0, (int) strpos( $page, '<details' ) );

ck( 'a refused hours count keeps the typing and says so in the hours box',
	array(
		substr( $went, -strlen( '#wpcpm-module-course' ) ),
		false !== strpos( report_control( $box, $rf_hours ), 'value="twelve"' ),
		false !== strpos( report_control( $box, $rf_hours ), 'aria-invalid="true"' ),
		false !== strpos( $box, '<p id="wpcpm-hours-message" class="wpcpm-hours__message wpcpm-hours__message--error is-error" role="alert" tabindex="-1" data-wpcpm-card-message>The hours were not saved. Write the number of hours only, such as 12.</p>' ),
		false !== strpos( report_control( $box, $rf_hours ), 'aria-describedby="wpcpm-hours-message wpcpm-report-' . $rf_hours . '-hint"' ),
		1 === preg_match( '/<details class="wpcpm-report__disclosure">/', $page ),
		strpos( $page, 'wpcpm-errors' ),
	),
	array( '#wpcpm-module-course', true, true, true, true, true, false ) );

report_post( array( $rf_hours => '14' ), 'hours', 503 );
$page = report_page();
$box  = substr( $page, 0, (int) strpos( $page, '<details' ) );

ck( 'an Airtable refusal from the hours box says so in the box, with the count still in it, and leaves the form shut',
	array(
		false !== strpos( $box, 'role="alert" tabindex="-1" data-wpcpm-card-message>Airtable did not take your hours. They are still in the box: save them again in a moment.</p>' ),
		false !== strpos( report_control( $box, $rf_hours ), 'value="14"' ),
		strpos( $page, 'still in the form below' ),
		1 === preg_match( '/<details class="wpcpm-report__disclosure">/', $page ),
	),
	array( true, true, false, true ) );

ck( 'the two outcomes of a save with a refused answer point at the marked answers, in one sentence each',
	array( WPCPM_Student_Report_Form::message( 'report-partly' ), WPCPM_Student_Report_Form::message( 'report-rejected' ) ),
	array( array( 'error', 'The rest was saved. The answers marked below need a change.' ), array( 'error', 'Nothing was saved. The answers marked below need a change.' ) ) );

report_post( array( $rf_summ => str_repeat( 'a', WPCPM_Flash::KEPT_MAX + 1 ), $rf_slack => 'typed-slack' ), '', 422 );
$long_kept = report_next( static function () use ( $rf_record ) { return WPCPM_Flash::kept( 'report-form:' . $rf_record ); } );

ck( 'an answer longer than the store keeps is not kept at all, never kept cut, and the rest is',
	array( array_key_exists( $rf_summ, $long_kept['values'] ), $long_kept['values'][ $rf_slack ] ?? null ),
	array( false, 'typed-slack' ) );

report_post( array( $rf_slack => 'saved-slack' ) );
report_post( array( $rf_slack => 'second-slack' ) );
$page = report_page();

ck( 'a save that goes through draws the form from the record, with nothing kept from before',
	array( strpos( $page, 'wpcpm-errors' ), strpos( $page, 'aria-invalid' ) ),
	array( false, false ) );

echo "\n=== Who may fill in a student's report form (Institutions release 1) ===\n";

// A tutor of the student's school is an account that is neither the student nor an Administrator: the form's
// gate asks for one of those two, so neither the save nor the image's removal is theirs.
$GLOBALS['caps'] = false;
$GLOBALS['uid']  = 4242;
ck( 'a tutor of the student\'s school is neither the student nor an Administrator, so user_can_edit() refuses them the report form', array( WPCPM_Student_Report_Form::user_can_edit( 77 ), WPCPM_Student_Report_Form::user_can_edit( 4242 ) ), array( false, true ) );
$GLOBALS['uid'] = 0;

echo "\n=== F5 (1.123.99): an Administrator who saves on a student's card lands back on that card ===\n";

// The student page is published, so the address is the page's own; an Administrator (account 1) posts for student 40.
if ( ! function_exists( 'get_post_status' ) ) {
	function get_post_status( $id ) { return 77 === (int) $id ? 'publish' : false; }
}
if ( ! function_exists( 'get_permalink' ) ) {
	function get_permalink( $id ) { return 'https://example.test/student-report-card/'; }
}
$GLOBALS['opts'][ WPCPM_Students_Dashboard::OPT_PAGE ] = 77;
$f5_page = WPCPM_Students_Dashboard::page_url();
$f5_own  = array( report_post( array( $rf_hours => '12' ) ), report_post( array( $rf_hours => '12' ), 'hours' ) );
$GLOBALS['rf_as'] = 1;
$f5_admin = array( report_post( array( $rf_hours => '12' ) ), report_post( array( $rf_hours => '12' ), 'hours' ), report_post( array(), '', 0 ) );
$GLOBALS['uid']  = 1;
$GLOBALS['caps'] = true;
$_POST = array( 'student' => (string) $rf_sid, 'field' => 'nonsense' );
try {
	WPCPM_Student_Report_Form::handle_image_remove();
	$f5_admin[] = '';
} catch ( WPCPM_Test_Report_Left $left ) {
	$f5_admin[] = $left->getMessage();
}
unset( $GLOBALS['rf_as'] );
$f5_view = add_query_arg( 'wpcpm_student_view', $rf_sid, '' !== $f5_page ? $f5_page : home_url( '/' ) );
$f5_form = add_query_arg( 'wpcpm_student_view', $rf_sid, add_query_arg( 'wpcpm_view', 'report', '' !== $f5_page ? $f5_page : home_url( '/' ) ) );
$f5_hrs  = add_query_arg( 'wpcpm_student_view', $rf_sid, add_query_arg( 'wpcpm_view', 'program', '' !== $f5_page ? $f5_page : home_url( '/' ) ) );
ck( 'F5: an Administrator\'s report save, hours save, empty save and image removal carry the student they were viewing, each on the view that holds its card, anchors as they were', $f5_admin, array( $f5_form . '#wpcpm-report-form', $f5_hrs . '#wpcpm-module-course', $f5_form . '#wpcpm-report-form', $f5_form . '#wpcpm-report-form' ) );
ck( 'F5: the student saving their own form is sent to the view that holds its card, with no student in the address, anchors as they were', $f5_own, array( add_query_arg( 'wpcpm_view', 'report', '' !== $f5_page ? $f5_page : home_url( '/' ) ) . '#wpcpm-report-form', add_query_arg( 'wpcpm_view', 'program', '' !== $f5_page ? $f5_page : home_url( '/' ) ) . '#wpcpm-module-course' ) );
echo '     the page: ' . $f5_page . "\n";

echo "\n=== With no freeze, a refused save keeps its typing as before (People R2) ===\n";

/**
 * The writes of the flash's user meta a refused save made, each moment read as `T`, as a fingerprint.
 *
 * @param array $log The writes, as `$GLOBALS['meta_log']` keeps them.
 * @return string
 */
function flash_writes( array $log ) {
	$out = array();
	foreach ( $log as $write ) {
		if ( WPCPM_Flash::META !== $write[1] ) {
			continue;
		}
		$value = $write[2];
		foreach ( (array) $value as $channel => $entry ) {
			if ( is_array( $entry ) && isset( $entry['at'] ) ) {
				$value[ $channel ]['at'] = 'T';
			}
		}
		$out[] = array( $write[0], $value );
	}
	return sha1( serialize( $out ) ) . ' ' . count( $out );
}

// Pinned on the flash and the report form as they stood before the freeze kept typing longer: a save Airtable refused,
// as the student, writes the flash's meta the same way, value for value.
$GLOBALS['meta_log'] = array();
report_post( array( $rf_slack => 'refused-slack', $rf_summ => "Line one.\nLine two.", $rf_grade => '77' ), '', 422 );
$rf_refused_writes   = flash_writes( $GLOBALS['meta_log'] );
unset( $GLOBALS['meta_log'] );
ck( 'a save Airtable refused writes the flash\'s meta as before, value for value', $rf_refused_writes, 'b5b5268e0eddb9aac034fe5170be622e5bffc182 3' );

echo "\n=== While the record is frozen for the move, a save waits with what was typed (People R2) ===\n";

// Loaded here and not before: every check above ran with no freeze class, as the code ran before the freeze existed.
require_once __DIR__ . '/../includes/modules/class-wpcpm-people-move-card.php';
if ( file_exists( __DIR__ . '/../includes/modules/class-wpcpm-people-freeze.php' ) ) {
	require_once __DIR__ . '/../includes/modules/class-wpcpm-people-freeze.php';
}
ck( 'the freeze is loaded for the checks below', class_exists( 'WPCPM_People_Freeze' ), true );

$went = report_post( array( $rf_slack => 'loaded-slack' ) );
ck( 'not frozen, with the freeze loaded: a save is one PATCH and lands on report-saved, as before',
	array( substr( $went, -strlen( '#wpcpm-report-form' ) ), count( $GLOBALS['report_sent'] ), report_next( static function () { return WPCPM_Student_Report_Form::status(); } ) ),
	array( '#wpcpm-report-form', 1, 'report-saved' ) );

// Frozen since Monday 28 December 2026, 00:05 UTC, until Monday 28 December 2037, 02:00 UTC.
// The year is far ahead on purpose: what a freeze keeps is let go a day after its end by the real clock,
// and 28 December 2037 is a Monday too, as the sentences below say.
$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => 1798416300, 'until' => 2145578400, 'by' => 3, 'moved' => 0 );
$rf_frozen_sentence                     = "The program's records are being moved to this site. Saving is paused until Monday 28 December, 02:00\u{00A0}UTC. What you typed is kept, so you can save it then.";
$rf_frozen_typed                        = array(
	$rf_slack => "P\u{0103}dure \u{00CE}nalt\u{0103}",
	$rf_summ  => "I fixed the docs.\nThen I fixed more.",
	$rf_grade => '91',
);

$GLOBALS['meta_reads'] = array();
$went                  = report_post( $rf_frozen_typed, '', 0 );
$rf_frozen_reads       = $GLOBALS['meta_reads'];
unset( $GLOBALS['meta_reads'] );
$rf_frozen_status = report_next( static function () { return WPCPM_Student_Report_Form::status(); } );
$rf_frozen_kept   = report_next( static function () use ( $rf_record ) { return WPCPM_Flash::kept( 'report-form:' . $rf_record ); } );
ck( 'frozen, a save of three answers asks Airtable nothing, reads no program row, lands on the form with report-frozen and keeps the three answers as posted, byte for byte',
	array( substr( $went, -strlen( '#wpcpm-report-form' ) ), $GLOBALS['report_sent'], in_array( WPCPM_Students_Sync::META_PROGRAM, $rf_frozen_reads, true ), $rf_frozen_status, $rf_frozen_kept ),
	array( '#wpcpm-report-form', array(), false, 'report-frozen', array( 'values' => $rf_frozen_typed, 'problems' => array() ) ) );
ck( 'report-frozen is said in the error tone with the freeze\'s sentence', WPCPM_Student_Report_Form::message( 'report-frozen' ), array( 'error', $rf_frozen_sentence ) );

report_post( $rf_frozen_typed, '', 0 );
$page = report_page();
ck( 'the page drawn after it: the freeze\'s sentence as an alert over the form, open, drawn from the answers typed',
	array(
		false !== strpos( $page, '<p class="wpcpm-calls__message wpcpm-calls__message--error is-error" role="alert" tabindex="-1" data-wpcpm-card-message>' . esc_html( $rf_frozen_sentence ) . '</p>' ),
		false !== strpos( report_control( $page, $rf_slack ), 'value="' . esc_attr( "P\u{0103}dure \u{00CE}nalt\u{0103}" ) . '"' ),
		false !== strpos( $page, '>I fixed the docs.' . "\n" . 'Then I fixed more.</textarea>' ),
		false !== strpos( report_control( $page, $rf_grade ), 'value="91"' ),
		1 === preg_match( '/<details class="wpcpm-report__disclosure" open>/', $page ),
		strpos( $page, 'stored-slack' ),
	),
	array( true, true, true, true, true, false ) );
$GLOBALS['freeze_report_page'] = $page;

$went = report_post( array( $rf_hours => '14' ), 'hours', 0 );
$page = report_page();
$box  = substr( $page, 0, (int) strpos( $page, '<details' ) );
ck( 'frozen, a save from the hours box asks Airtable nothing and lands on the hours box, saying the freeze\'s sentence there with the count still in the box, the form left shut',
	array(
		substr( $went, -strlen( '#wpcpm-module-course' ) ),
		$GLOBALS['report_sent'],
		false !== strpos( $box, 'role="alert" tabindex="-1" data-wpcpm-card-message>' . esc_html( $rf_frozen_sentence ) . '</p>' ),
		false !== strpos( report_control( $box, $rf_hours ), 'value="14"' ),
		1 === preg_match( '/<details class="wpcpm-report__disclosure">/', $page ),
	),
	array( '#wpcpm-module-course', array(), true, true, true ) );
$GLOBALS['freeze_hours_page'] = $page;

// A student whose record cannot be found is told so first: nothing is kept under an empty record.
$GLOBALS['umeta'][ $rf_sid ][ WPCPM_Students_Sync::META_RECORD_ID ] = '';
$GLOBALS['uid']  = $rf_sid;
$GLOBALS['caps'] = false;
$_POST           = array( 'student' => (string) $rf_sid, 'report' => $rf_frozen_typed );
try {
	WPCPM_Student_Report_Form::handle_save();
} catch ( WPCPM_Test_Report_Left $left ) {
	unset( $left );
}
ck( 'frozen, a student with no record is still told report-no-record', report_next( static function () { return WPCPM_Student_Report_Form::status(); } ), 'report-no-record' );

$freeze_src  = (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-student-report-form.php' );
$freeze_body = preg_match( '/public static function handle_save\(\) \{(.*?)\n\t\}/s', $freeze_src, $freeze_m ) ? $freeze_m[1] : '';
ck( 'the freeze is asked behind class_exists(), so a suite that loads the form alone runs as before',
	false !== strpos( $freeze_body, "class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds()" ), true );
unset( $GLOBALS['opts']['wpcpm_people_freeze'] );

echo "\n=== What was typed under the freeze is kept until it can be saved (People R2) ===\n";

/**
 * A new request: what the flash read in the last one is forgotten, as it is between two pages.
 */
function rf_new_request() {
	$memo = new ReflectionProperty( 'WPCPM_Flash', 'taken' );
	if ( PHP_VERSION_ID < 80100 ) {
		$memo->setAccessible( true );
	}
	$memo->setValue( null, array() );
}

/**
 * The student's own page, drawn by the student on a new request: the hours box, then the report form. The record is
 * read from the cache, seeded as Airtable holds it.
 *
 * @param int $as Who draws it: the student unless another account is named.
 * @return string
 */
function rf_page_as( $as = 0 ) {
	global $rf_sid, $rf_prog, $rf_record;

	rf_new_request();
	set_transient( 'wpcpm_report_' . md5( $rf_record ), array( 'Slack Name' => 'stored-slack', 'Hours' => 5, 'Open source basics and WordPress - final grade' => 70 ) );
	$GLOBALS['uid']  = $as ? $as : $rf_sid;
	$GLOBALS['caps'] = (bool) $as;
	ob_start();
	echo '<div id="hours-box">';
	WPCPM_Student_Report_Form::render_hours( new WP_User( $rf_sid ), $rf_prog );
	echo '</div>';
	WPCPM_Student_Report_Form::render( new WP_User( $rf_sid ), $rf_prog );
	$html            = (string) ob_get_clean();
	$GLOBALS['uid']  = $rf_sid;
	$GLOBALS['caps'] = false;

	return $html;
}

/** The kept entry of the student's report form, as stored, or null. */
function rf_kept_entry() {
	global $rf_sid, $rf_record;
	$pending = isset( $GLOBALS['umeta'][ $rf_sid ][ WPCPM_Flash::META ] ) ? $GLOBALS['umeta'][ $rf_sid ][ WPCPM_Flash::META ] : array();
	return isset( $pending[ WPCPM_Flash::KEPT_CHANNEL . 'report-form:' . $rf_record ] ) ? $pending[ WPCPM_Flash::KEPT_CHANNEL . 'report-form:' . $rf_record ] : null;
}

/** What a drawing shows of the form: the typing in two boxes, the freeze's sentence, the form open, the stored value. */
function rf_shows( $page ) {
	global $rf_slack, $rf_grade, $rf_frozen_sentence;
	return array(
		false !== strpos( report_control( $page, $rf_slack ), 'value="' . esc_attr( "P\u{0103}dure \u{00CE}nalt\u{0103}" ) . '"' ),
		false !== strpos( report_control( $page, $rf_grade ), 'value="91"' ),
		false !== strpos( $page, esc_html( $rf_frozen_sentence ) ),
		1 === preg_match( '/<details class="wpcpm-report__disclosure" open>/', $page ),
		false !== strpos( report_control( $page, $rf_slack ), 'value="stored-slack"' ),
	);
}

$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => 1798416300, 'until' => 2145578400, 'by' => 3, 'moved' => 0 );
report_post( $rf_frozen_typed, '', 0 );
$rf_entry = rf_kept_entry();
ck( 'frozen, the typing is kept until the freeze\'s until time and a day more, by the clock it was kept at',
	is_array( $rf_entry ) && isset( $rf_entry['at'], $rf_entry['for'] ) ? abs( ( (int) $rf_entry['at'] + (int) $rf_entry['for'] ) - ( 2145578400 + 86400 ) ) <= 1 : $rf_entry,
	true );

// Kept eleven minutes ago: past what a refusal is kept for today, well inside the freeze's.
$GLOBALS['umeta'][ $rf_sid ][ WPCPM_Flash::META ][ WPCPM_Flash::KEPT_CHANNEL . 'report-form:' . $rf_record ]['at'] -= 660;
ck( 'frozen, the page drawn three times, the third eleven minutes after the save: each shows the typing, the freeze\'s sentence and the form open',
	array( rf_shows( rf_page_as() ), rf_shows( rf_page_as() ), rf_shows( rf_page_as() ) ),
	array_fill( 0, 3, array( true, true, true, true, false ) ) );
ck( 'and another account drawing the student\'s card reads none of it: the typing is the student\'s own',
	array_slice( rf_shows( rf_page_as( 905 ) ), 0, 2 ),
	array( false, false ) );

unset( $GLOBALS['opts']['wpcpm_people_freeze'] );
ck( 'lifted: the first drawing shows the typing in its boxes with the form open, and no freeze sentence; the second shows what is stored',
	array( rf_shows( rf_page_as() ), rf_shows( rf_page_as() ), rf_kept_entry() ),
	array( array( true, true, false, true, false ), array( false, false, false, false, true ), null ) );

$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => 1798416300, 'until' => 2145578400, 'by' => 3, 'moved' => 0 );
report_post( $rf_frozen_typed, '', 0 );
unset( $GLOBALS['opts']['wpcpm_people_freeze'] );
rf_page_as();
rf_new_request();
$went = report_post( $rf_frozen_typed, '', 200 );
$rf_sent_body = isset( $GLOBALS['report_sent'][0]['args']['body'] ) ? json_decode( $GLOBALS['report_sent'][0]['args']['body'], true ) : array();
ck( 'a save after the lift stores the typing, and nothing is left kept',
	array( report_next( static function () { return WPCPM_Student_Report_Form::status(); } ), $rf_sent_body['records'][0]['fields']['Slack Name'] ?? null, rf_kept_entry() ),
	array( 'report-saved', "P\u{0103}dure \u{00CE}nalt\u{0103}", null ) );

// The hours box: the count kept, drawn in the box at every drawing while frozen, the form left shut.
$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => 1798416300, 'until' => 2145578400, 'by' => 3, 'moved' => 0 );
rf_new_request();
report_post( array( $rf_hours => '14' ), 'hours', 0 );
$rf_box = static function ( $page ) use ( $rf_hours ) {
	global $rf_frozen_sentence;
	$box = substr( $page, 0, (int) strpos( $page, '<details' ) );
	return array(
		false !== strpos( report_control( $box, $rf_hours ), 'value="14"' ),
		false !== strpos( $box, esc_html( $rf_frozen_sentence ) ),
		1 === preg_match( '/<details class="wpcpm-report__disclosure">/', $page ),
	);
};
ck( 'frozen, the hours box drawn three times shows the count kept and the freeze\'s sentence each time, the form shut',
	array( $rf_box( rf_page_as() ), $rf_box( rf_page_as() ), $rf_box( rf_page_as() ) ),
	array_fill( 0, 3, array( true, true, true ) ) );
unset( $GLOBALS['opts']['wpcpm_people_freeze'] );
ck( 'lifted: the first drawing shows the count in the box, with no sentence; the second shows what is stored',
	array( $rf_box( rf_page_as() ), $rf_box( rf_page_as() ) ),
	array( array( true, false, true ), array( false, false, true ) ) );

// A save refused for a plain reason while nothing is frozen keeps its typing the plain way, for one drawing. The freeze
// starts before the student opens the page again: the first drawing shows the typing and takes it, as after any
// refusal; the second shows what is stored. Read and left under the freeze, it would come back at every drawing until
// the freeze ends, and be saved over a correction made in between.
rf_new_request();
report_post( $rf_frozen_typed, '', 422 );
$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => 1798416300, 'until' => 2145578400, 'by' => 3, 'moved' => 0 );
$rf_plain_first                         = rf_shows( rf_page_as() );
$rf_plain_left                          = rf_kept_entry();
ck( 'a plain refusal, then the freeze: the first drawing shows the typing, the form open, and lets it go; the second shows what is stored',
	array( $rf_plain_first, $rf_plain_left, rf_shows( rf_page_as() ) ),
	array( array( true, true, false, true, false ), null, array( false, false, false, false, true ) ) );
unset( $GLOBALS['opts']['wpcpm_people_freeze'] );

// The same for the hours box alone: a count refused as unreadable keeps the box's value, and only it, the plain way.
rf_new_request();
report_post( array( $rf_hours => 'twelve' ), 'hours', 0 );
$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => 1798416300, 'until' => 2145578400, 'by' => 3, 'moved' => 0 );
$rf_plain_box = static function ( $page ) use ( $rf_hours ) {
	$box = substr( $page, 0, (int) strpos( $page, '<details' ) );
	return array( false !== strpos( report_control( $box, $rf_hours ), 'value="twelve"' ), false !== strpos( report_control( $box, $rf_hours ), 'value="5"' ) );
};
$rf_plain_box_first = $rf_plain_box( rf_page_as() );
$rf_plain_box_left  = rf_kept_entry();
ck( 'a plain refusal of the hours box, then the freeze: the first drawing shows the count typed and lets it go; the second shows what is stored',
	array( $rf_plain_box_first, $rf_plain_box_left, $rf_plain_box( rf_page_as() ) ),
	array( array( true, false ), null, array( false, true ) ) );
unset( $GLOBALS['opts']['wpcpm_people_freeze'] );

echo "\n=== With the record's setting off, the form reads, saves and draws as before (People R2) ===\n";

/**
 * A value with every time of this run read as `T`, so two recordings of one run compare.
 *
 * @param mixed $value A value.
 * @return mixed
 */
function rf_timeless( $value ) {
	if ( is_array( $value ) ) {
		return array_map( 'rf_timeless', $value );
	}

	return is_int( $value ) && $value > 1700000000 && $value <= time() + 5 ? 'T' : $value;
}

/** Each request sent to Airtable: its method, its address and its body. */
function rf_requests() {
	$out = array();
	foreach ( $GLOBALS['report_sent'] as $sent ) {
		$out[] = array( $sent['args']['method'] ?? 'GET', $sent['url'], $sent['args']['body'] ?? '' );
	}
	return $out;
}

/**
 * What the form does with the setting off, as one recording: `values()` from the cache and from Airtable (the
 * request, the cache written), `handle_save()` of three answers and the hours (the requests, every meta write, the
 * redirect, the cache after), and the drawing of the hours box and the form for the student.
 *
 * @return array
 */
function rf_off_recording() {
	global $rf_sid, $rf_record, $rf_slack, $rf_summ, $rf_grade, $rf_hours;

	$out = array();

	rf_new_request();
	$GLOBALS['uid']          = $rf_sid;
	$GLOBALS['caps']         = false;
	$GLOBALS['report_sent']  = array();
	$GLOBALS['report_queue'] = array();
	set_transient( 'wpcpm_report_' . md5( $rf_record ), array( 'Slack Name' => 'cached-slack', 'Hours' => 5 ) );
	$out['values_cached'] = array( WPCPM_Student_Report_Form::values( ' ' . $rf_record . ' ' ), rf_requests() );

	delete_transient( 'wpcpm_report_' . md5( $rf_record ) );
	$GLOBALS['report_queue'] = array( array( 'response' => array( 'code' => 200 ), 'headers' => array(), 'body' => json_encode( array( 'id' => $rf_record, 'fields' => array( 'Slack Name' => 'read-slack', 'Hours' => 9 ) ) ) ) );
	$out['values_read']      = array( WPCPM_Student_Report_Form::values( $rf_record ), rf_requests(), get_transient( 'wpcpm_report_' . md5( $rf_record ) ) );

	$GLOBALS['meta_log'] = array();
	$went                = report_post( array( $rf_slack => 'off-slack', $rf_summ => "Off one.\nOff two.", $rf_grade => '88', $rf_hours => '21' ), '', 200 );
	$out['save']         = array( $went, rf_requests(), rf_timeless( $GLOBALS['meta_log'] ), get_transient( 'wpcpm_report_' . md5( $rf_record ) ) );
	unset( $GLOBALS['meta_log'] );

	unset( $GLOBALS['umeta'][ $rf_sid ][ WPCPM_Flash::META ] );
	$out['page'] = rf_page_as();

	return $out;
}

/** A drawing without the line 1.123.160 adds under the hours box, so the drawings pinned before it still pin the rest. */
function rf_without_total_line( $html ) {
	return str_replace( ' Type your new total, not only this week&#039;s hours.</span>', '</span>', $html );
}

$rf_off = rf_off_recording();
ck( 'off: values() reads the cache and asks nothing, or asks Airtable once and caches what it read',
	array( $rf_off['values_cached'], count( $rf_off['values_read'][1] ), $rf_off['values_read'][1][0][0] ?? '', $rf_off['values_read'][2] ),
	array( array( array( 'Slack Name' => 'cached-slack', 'Hours' => 5 ), array() ), 1, 'GET', array( 'Slack Name' => 'read-slack', 'Hours' => 9 ) ) );
ck( 'off: a save of three answers and the hours is one PATCH, the stamp and the program row, and lands on report-saved',
	array( count( $rf_off['save'][1] ), $rf_off['save'][1][0][0] ?? '', substr( $rf_off['save'][0], -strlen( '#wpcpm-report-form' ) ), array_column( $rf_off['save'][2], 1 ) ),
	array( 1, 'PATCH', '#wpcpm-report-form', array( 'wpcpm_last_report_save', 'wpcpm_student_program', 'wpcpm_flash', 'wpcpm_flash' ) ) );
// Taken on the form as it stood before the site kept the record, and pinned: the recording, request for request and
// write for write, and the student's page, byte for byte.
ck( 'off: the recording of values(), handle_save() and the drawing is the one taken before the record could be kept on the site',
	array( sha1( serialize( array( $rf_off['values_cached'], $rf_off['values_read'], $rf_off['save'] ) ) ), sha1( rf_without_total_line( $rf_off['page'] ) ) ),
	array( 'b15ce0da520d8150498edadd4c512babbeb949d7', 'bb1e00e0a1349bc0f307c59d007ae44e77866b58' ) );

echo "\n=== The site's own record: the stores, the reader and the views, loaded (People R2) ===\n";

/*
 * From here the enrollments' store, the keys, the reader, the history and the views are the real classes, on the
 * post stand-ins above and the writers below, the person's lock the real `WPCPM_Lock` on the options table. Airtable
 * is the real client over `wp_remote_request()`, which records every request: in site mode a check expects none.
 */

/** A scalar as post meta gives it back: a string, false and null empty; an array as it is. */
function rf_as_meta( $value ) {
	if ( is_array( $value ) ) {
		return $value;
	}
	if ( is_bool( $value ) ) {
		return $value ? '1' : '';
	}
	return null === $value ? '' : (string) $value;
}

/** Each write of a post or its meta, while `$GLOBALS['post_writes']` is an array. */
function rf_post_write( $what, $id, $key = '' ) {
	if ( isset( $GLOBALS['post_writes'] ) && is_array( $GLOBALS['post_writes'] ) ) {
		$GLOBALS['post_writes'][] = array( $what, (int) $id, (string) $key );
	}
}

function do_action( $hook, ...$args ) {
	$GLOBALS['fired'][] = array_merge( array( $hook ), $args );
	foreach ( $GLOBALS['wp_hooks'][ (string) $hook ] ?? array() as $hooked ) {
		call_user_func_array( $hooked[0], array_slice( $args, 0, $hooked[1] ) );
	}
}
function register_post_type( $type, $args = array() ) {}
function register_post_status( $status, $args = array() ) {}
function update_meta_cache( $type, $ids ) {}
function _prime_post_caches( $ids, $terms = true, $meta = true ) {}
function wp_cache_get_last_changed( $group ) { return '0.1'; }
function wp_cache_supports( $feature ) { return false; }
function wp_cache_flush_runtime() { return false; }
function add_option( $k, $v = '', $d = '', $a = 'yes' ) { if ( array_key_exists( $k, $GLOBALS['opts'] ) ) { return false; } $GLOBALS['opts'][ $k ] = $v; return true; }
function wp_insert_post( $postarr, $wp_error = false ) {
	if ( ! empty( $GLOBALS['audit_refuses'] ) && 'wpcpm_audit_entry' === ( $postarr['post_type'] ?? '' ) ) {
		return $wp_error ? new WP_Error( 'db_insert_error', 'refused' ) : 0;
	}
	$GLOBALS['posts_next_id'] = ( $GLOBALS['posts_next_id'] ?? 500 ) + 1;
	$post                     = new WP_Post();
	foreach ( array( 'post_type', 'post_status', 'post_title', 'post_name', 'post_content' ) as $field ) {
		if ( isset( $postarr[ $field ] ) ) {
			$post->$field = (string) $postarr[ $field ];
		}
	}
	$post->ID          = $GLOBALS['posts_next_id'];
	$post->post_author = (string) (int) ( $postarr['post_author'] ?? 0 );
	$GLOBALS['posts'][ $post->ID ] = $post;
	rf_post_write( 'insert ' . $post->post_type, $post->ID );
	return $post->ID;
}
function wp_update_post( $postarr, $wp_error = false ) {
	$id = (int) ( $postarr['ID'] ?? 0 );
	if ( ! isset( $GLOBALS['posts'][ $id ] ) ) {
		return $wp_error ? new WP_Error( 'invalid_post', 'no post' ) : 0;
	}
	foreach ( array( 'post_title', 'post_status', 'post_name', 'post_author' ) as $field ) {
		if ( isset( $postarr[ $field ] ) ) {
			$GLOBALS['posts'][ $id ]->$field = (string) $postarr[ $field ];
		}
	}
	rf_post_write( 'update', $id );
	return $id;
}
function update_post_meta( $id, $key, $value ) {
	rf_post_write( 'meta', $id, $key );
	if ( ( $GLOBALS['meta_refuses'] ?? '' ) === $key ) {
		return false;
	}
	$rows = $GLOBALS['pmeta'][ (int) $id ][ $key ] ?? array();
	$set  = array_fill( 0, max( 1, count( $rows ) ), rf_as_meta( $value ) );
	if ( serialize( $rows ) === serialize( $set ) ) {
		return false;
	}
	$GLOBALS['pmeta'][ (int) $id ][ $key ] = $set;
	return true;
}
function add_post_meta( $id, $key, $value, $unique = false ) {
	rf_post_write( 'meta', $id, $key );
	if ( $unique && ! empty( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ) {
		return false;
	}
	$GLOBALS['pmeta'][ (int) $id ][ $key ][] = rf_as_meta( $value );
	return true;
}
function delete_post_meta( $id, $key, $value = '' ) {
	rf_post_write( 'delete meta', $id, $key );
	$had = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] );
	unset( $GLOBALS['pmeta'][ (int) $id ][ $key ] );
	return $had;
}
function get_post_time( $format, $gmt = false, $post = null, $translate = false ) { return time(); }
function get_userdata( $id ) { return (int) $id > 0 ? new WP_User( (int) $id ) : false; }

require_once __DIR__ . '/stubs/options-lock-wpdb.php';
if ( ! isset( $GLOBALS['wpdb'] ) ) {
	$GLOBALS['wpdb'] = new WPCPM_Test_Options_Wpdb();
}
foreach ( array( 'includes/class-wpcpm-language.php', 'includes/class-wpcpm-lock.php', 'includes/class-wpcpm-cohort.php', 'includes/class-wpcpm-roster-index.php', 'includes/modules/class-wpcpm-people-keys.php', 'includes/modules/class-wpcpm-enrollment-states.php', 'includes/modules/class-wpcpm-enrollments.php', 'includes/modules/class-wpcpm-mentor-records.php', 'includes/modules/class-wpcpm-institution-audit.php', 'includes/modules/class-wpcpm-people-fill.php', 'includes/modules/class-wpcpm-people.php', 'includes/modules/class-wpcpm-mentor-directory.php', 'includes/modules/class-wpcpm-countries-added.php', 'includes/modules/class-wpcpm-countries.php', 'includes/tools/class-wpcpm-mentor-checker-profile.php', 'includes/modules/class-wpcpm-people-views.php' ) as $rf_file ) {
	require_once __DIR__ . '/../' . $rf_file;
}
WPCPM_People_Views::init();

/**
 * An enrollment as the fill leaves it: its fields by name, the Airtable rows it came from one meta row each.
 *
 * @param string $key      The key, also the post's title.
 * @param int    $author   The account, 0 for none.
 * @param array  $fields   Field names of `WPCPM_Enrollments::FIELDS`.
 * @param array  $airtable Table => record ID.
 * @return int The post ID.
 */
function rf_enrollment( $key, $author, array $fields, array $airtable = array() ) {
	$GLOBALS['posts_next_id'] = ( $GLOBALS['posts_next_id'] ?? 500 ) + 1;
	$post                     = new WP_Post();
	$post->ID                 = $GLOBALS['posts_next_id'];
	$post->post_type          = WPCPM_Enrollments::POST_TYPE;
	$post->post_status        = 'private';
	$post->post_title         = $key;
	$post->post_author        = (string) (int) $author;
	$GLOBALS['posts'][ $post->ID ] = $post;
	foreach ( array_merge( array( 'key' => $key ), $fields ) as $field => $value ) {
		$GLOBALS['pmeta'][ $post->ID ][ WPCPM_Enrollments::FIELDS[ $field ] ] = array( rf_as_meta( $value ) );
	}
	foreach ( $airtable as $table => $record ) {
		$GLOBALS['pmeta'][ $post->ID ][ WPCPM_Enrollments::META_AIRTABLE ][] = $table . ':' . $record;
	}
	return $post->ID;
}

/** The setting that puts the site's record in charge, on or off. */
function rf_on_site( $on ) {
	$settings                    = $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] ?? array();
	$settings['people_on_site']  = (bool) $on;
	$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = $settings;
}

/**
 * A new request posting the report form for a student, by the student or by another account.
 *
 * @param int    $sid    The student whose card the form is on.
 * @param array  $report The answers, form key => value.
 * @param string $from   The posted `wpcpm_from`, or '' for none.
 * @param array  $extra  More fields posted beside the form's own.
 * @param int    $as     Who posts it: the student when 0, else an Administrator's account.
 * @return string Where the handler sent them.
 */
function rf_site_post( $sid, array $report, $from = '', array $extra = array(), $as = 0 ) {
	rf_new_request();
	$GLOBALS['uid']          = $as ? $as : $sid;
	$GLOBALS['caps']         = (bool) $as;
	$GLOBALS['report_sent']  = array();
	$GLOBALS['report_queue'] = array();
	$GLOBALS['fired']        = array();
	$_POST                   = array_merge( $extra, array( 'student' => (string) $sid, 'report' => $report ) );
	$_FILES                  = array();
	if ( '' !== $from ) {
		$_POST['wpcpm_from'] = $from;
	}
	try {
		WPCPM_Student_Report_Form::handle_save();
		$went = '';
	} catch ( WPCPM_Test_Report_Left $left ) {
		$went = $left->getMessage();
	}
	$GLOBALS['uid']  = 0;
	$GLOBALS['caps'] = false;
	return $went;
}

/** The outcome a save left for the account that posted it, read on its next request. */
function rf_site_status( $as ) {
	rf_new_request();
	$GLOBALS['uid'] = $as;
	$status         = WPCPM_Student_Report_Form::status();
	$GLOBALS['uid'] = 0;
	return $status;
}

/**
 * A student's card as a new request draws it: the hours box, then the report form, from the program row the card
 * reads.
 *
 * @param int $sid The student.
 * @param int $as  Who draws it: the student when 0, else an Administrator's account.
 * @return string
 */
function rf_site_page( $sid, $as = 0 ) {
	rf_new_request();
	$GLOBALS['uid']          = $as ? $as : $sid;
	$GLOBALS['caps']         = (bool) $as;
	$GLOBALS['report_sent']  = array();
	$GLOBALS['report_queue'] = array();
	$program                 = WPCPM_Students_Sync::get_program( $sid );
	ob_start();
	echo '<div id="hours-box">';
	WPCPM_Student_Report_Form::render_hours( new WP_User( $sid ), $program );
	echo '</div>';
	WPCPM_Student_Report_Form::render( new WP_User( $sid ), $program );
	$html            = (string) ob_get_clean();
	$GLOBALS['uid']  = 0;
	$GLOBALS['caps'] = false;
	return $html;
}

/** The hours box of a drawn card. */
function rf_box_of( $page ) {
	return substr( $page, 0, (int) strpos( $page, '<details' ) );
}

/** The history rows about one enrollment: kind, ground, actor, data and message, oldest first. */
function rf_rows( $key ) {
	$rows = array();
	foreach ( $GLOBALS['posts'] as $post ) {
		$meta = $GLOBALS['pmeta'][ $post->ID ] ?? array();
		if ( WPCPM_Institution_Audit::POST_TYPE !== $post->post_type || ( $meta[ WPCPM_Institution_Audit::META_ENROLLMENT ][0] ?? '' ) !== $key ) {
			continue;
		}
		$rows[] = array(
			'kind'    => $meta[ WPCPM_Institution_Audit::META_KIND ][0] ?? '',
			'ground'  => $meta[ WPCPM_Institution_Audit::META_GROUND ][0] ?? '',
			'actor'   => (int) ( $meta[ WPCPM_Institution_Audit::META_ACTOR ][0] ?? -1 ),
			'data'    => $meta[ WPCPM_Institution_Audit::META_DATA ][0] ?? array(),
			'message' => $post->post_content,
		);
	}
	return $rows;
}

/**
 * Whether a text is anywhere but an enrollment's answers and a form's kept typing: a history row (its post and its
 * meta), an outcome's flash, the view rows, an account's meta, or an option.
 */
function rf_leaked( $text ) {
	$where = array();
	foreach ( $GLOBALS['posts'] as $post ) {
		if ( WPCPM_Institution_Audit::POST_TYPE === $post->post_type ) {
			$where[] = array( $post, $GLOBALS['pmeta'][ $post->ID ] ?? array() );
		}
	}
	foreach ( $GLOBALS['umeta'] as $meta ) {
		foreach ( $meta as $meta_key => $value ) {
			if ( WPCPM_Flash::META === $meta_key ) {
				foreach ( (array) $value as $channel => $entry ) {
					if ( 0 !== strpos( (string) $channel, WPCPM_Flash::KEPT_CHANNEL ) ) {
						$where[] = $entry;
					}
				}
				continue;
			}
			// The program row and the cards hold the four answers a card shows, as the copies did; none of them is the
			// answer a check writes here.
			$where[] = $value;
		}
	}
	$where[] = $GLOBALS['opts'];
	return false !== strpos( serialize( $where ), $text );
}

$rf_k_slack = WPCPM_Student_Report_Form::key( 'Slack Name' );
$rf_k_summ  = WPCPM_Student_Report_Form::key( 'Contribution Project Summary' );
$rf_k_hours = WPCPM_Student_Report_Form::key( 'Hours' );
$rf_k_team  = WPCPM_Student_Report_Form::key( 'Main Contribution Team' );
$rf_k_web   = WPCPM_Student_Report_Form::key( 'Personal Website URL' );
$rf_wrote   = "Am scris primul meu patch \u{0219}i \u{67B6}\u{7A7A} \u{82B1}\u{5B50} l-a revizuit.";
$rf_refused = 'Your report was not saved just now. Your answers are still in the form below: save it again in a moment.';
$rf_h_refus = 'Your hours were not saved just now. They are still in the box: save them again in a moment.';

// Student A of a school, on the 150-hour track, two answers and a third the track no longer asks, and hours of 12.
$rf_pa      = 61;
$rf_pa_key  = 'enrABCDEFGHIJKLMN';
$rf_pa_post = rf_enrollment( $rf_pa_key, $rf_pa, array( 'name' => "P\u{0103}dure \u{00CE}nalt\u{0103}", 'email' => 'padure.inalta@example.edu', 'track' => '150h', 'status' => 'In Sensei', 'state' => 'enrolled', 'current' => '1', 'start' => '2026-09-01', 'hours' => '12', 'answers' => array( 'Slack Name' => 'padure', 'Contribution Project Summary' => 'Started on the docs.', 'Legacy Question' => 'Kept from an older form.' ) ) );

rf_on_site( false );
ck( 'off: enrollment_key() is empty, whatever the record holds', WPCPM_Student_Report_Form::enrollment_key( $rf_pa ), '' );
$rf_off_again = rf_off_recording();
ck( 'off, with the record, the reader and the views loaded: the recording and the drawing are the same, byte for byte',
	array( sha1( serialize( array( $rf_off_again['values_cached'], $rf_off_again['values_read'], $rf_off_again['save'] ) ) ), sha1( rf_without_total_line( $rf_off_again['page'] ) ) ),
	array( 'b15ce0da520d8150498edadd4c512babbeb949d7', 'bb1e00e0a1349bc0f307c59d007ae44e77866b58' ) );

echo "\n=== In site mode the Student Report Card reads and saves the answers and hours on the enrollment (People R2) ===\n";

// Three teams of the program, as the mentors sync keeps their names.
update_option( WPCPM_Mentors_Sync::OPT_LOOKUPS, array( 'v' => WPCPM_Mentors_Sync::LOOKUPS_VERSION, 'teams' => array( 'recTEAMPOLYGLOTS1' => 'Polyglots', 'recTEAMTRAINING01' => 'Training', 'recTEAMDOCS000001' => 'Documentation' ) ) );

rf_on_site( true );
$rf_transients = array_filter( array_keys( $GLOBALS['opts'] ), static function ( $k ) { return 0 === strpos( (string) $k, 'T_' ); } );
ck( 'enrollment_key() is the key of the enrollment the card draws', WPCPM_Student_Report_Form::enrollment_key( $rf_pa ), $rf_pa_key );

$GLOBALS['report_sent']  = array();
$GLOBALS['report_queue'] = array();
ck( 'values() answers the enrollment\'s answers and its hours, padded key or not, asking Airtable nothing and caching nothing',
	array(
		WPCPM_Student_Report_Form::values( $rf_pa_key ),
		WPCPM_Student_Report_Form::values( ' ' . $rf_pa_key . "\n" ),
		$GLOBALS['report_sent'],
		array_values( array_filter( array_keys( $GLOBALS['opts'] ), static function ( $k ) { return 0 === strpos( (string) $k, 'T_' ); } ) ) === array_values( $rf_transients ),
	),
	array(
		array( 'Slack Name' => 'padure', 'Contribution Project Summary' => 'Started on the docs.', 'Legacy Question' => 'Kept from an older form.', 'Hours' => '12' ),
		array( 'Slack Name' => 'padure', 'Contribution Project Summary' => 'Started on the docs.', 'Legacy Question' => 'Kept from an older form.', 'Hours' => '12' ),
		array(),
		true,
	) );
$rf_none = array( WPCPM_Student_Report_Form::values( '' ), WPCPM_Student_Report_Form::values( 'recSTUDENT000000' ), WPCPM_Student_Report_Form::values( 'enrNOSUCHENROLL01' ) );
ck( 'values() of no key, of what is no key, or of a key no enrollment holds is today\'s wpcpm_no_record, and asks Airtable nothing',
	array( array_map( static function ( $e ) { return is_wp_error( $e ) ? $e->get_error_code() : $e; }, $rf_none ), $GLOBALS['report_sent'] ),
	array( array( 'wpcpm_no_record', 'wpcpm_no_record', 'wpcpm_no_record' ), array() ) );

$rf_page = rf_site_page( $rf_pa );
ck( 'the card draws the form and the hours box from the enrollment: the answers, the hours, the track\'s questions, and no request',
	array(
		false !== strpos( report_control( $rf_page, $rf_k_slack ), 'value="padure"' ),
		false !== strpos( $rf_page, '>Started on the docs.</textarea>' ),
		false !== strpos( report_control( rf_box_of( $rf_page ), $rf_k_hours ), 'value="12"' ),
		false !== strpos( report_control( $rf_page, $rf_k_web ), 'value=""' ),
		strpos( $rf_page, 'Kept from an older form.' ),
		$GLOBALS['report_sent'],
	),
	array( true, true, true, true, false, array() ) );

echo "\n=== A student's save writes the enrollment, with one history row and no Airtable request (People R2) ===\n";

$GLOBALS['meta_log']    = array();
$GLOBALS['post_writes'] = array();
$went                   = rf_site_post( $rf_pa, array( $rf_k_slack => 'padure', $rf_k_summ => $rf_wrote, $rf_k_web => '', $rf_k_hours => '14' ) );
$rf_save_meta           = $GLOBALS['meta_log'];
$rf_save_posts          = $GLOBALS['post_writes'];
$rf_save_fired          = $GLOBALS['fired'];
unset( $GLOBALS['meta_log'], $GLOBALS['post_writes'] );
$rf_after = WPCPM_Enrollments::get( $rf_pa_post );
$rf_rows  = rf_rows( $rf_pa_key );
ck( 'the save lands on the form with report-saved and asks Airtable nothing',
	array( substr( $went, -strlen( '#wpcpm-report-form' ) ), $GLOBALS['report_sent'], rf_site_status( $rf_pa ) ),
	array( '#wpcpm-report-form', array(), 'report-saved' ) );
ck( 'the changed answer replaced, the others kept, the one the track does not ask kept, the hours 14, and the time edited in Airtable\'s form',
	array( $rf_after['answers'], $rf_after['hours'], 1 === preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.000Z\z/', (string) $rf_after['edited'] ), abs( strtotime( (string) $rf_after['edited'] ) - time() ) <= 2 ),
	array( array( 'Slack Name' => 'padure', 'Contribution Project Summary' => $rf_wrote, 'Legacy Question' => 'Kept from an older form.' ), '14', true, true ) );
ck( 'one history row, enrollment_changed on the student ground by the student, naming the answers and the hours and holding no answer',
	array( count( $rf_rows ), $rf_rows[0]['kind'] ?? '', $rf_rows[0]['ground'] ?? '', $rf_rows[0]['actor'] ?? -1, array_keys( (array) ( $rf_rows[0]['data'] ?? array() ) ), $rf_rows[0]['data']['answers'] ?? null, $rf_rows[0]['data']['hours'] ?? null, rf_leaked( 'Am scris' ) ),
	array( 1, 'enrollment_changed', 'student', $rf_pa, array( 'hours', 'answers', 'edited' ), array( 'changed' => true ), array( 'from' => '12', 'to' => '14' ), false ) );
ck( 'the save stamps the report save and the edit on the account, and writes no copy of the answers to the program row itself',
	array( isset( $GLOBALS['umeta'][ $rf_pa ][ WPCPM_Student_Activity::META_REPORT ] ), abs( (int) ( $GLOBALS['umeta'][ $rf_pa ][ WPCPM_Student_Activity::META_EDITED ] ?? 0 ) - time() ) <= 2, count( array_filter( $rf_save_meta, static function ( $w ) { return WPCPM_Students_Sync::META_PROGRAM === $w[1]; } ) ) ),
	array( true, true, 1 ) );
ck( 'the store fires wpcpm_enrollment_changed once, with the key, the three fields and the student as actor',
	array( count( $rf_save_fired ), $rf_save_fired[0][0] ?? '', $rf_save_fired[0][1] ?? '', array_keys( (array) ( $rf_save_fired[0][2] ?? array() ) ), $rf_save_fired[0][3] ?? null ),
	array( 1, 'wpcpm_enrollment_changed', $rf_pa_key, array( 'hours', 'answers', 'edited' ), $rf_pa ) );
$rf_list = get_option( WPCPM_People_Views::OPT_LIST );
$rf_list_row = array();
foreach ( (array) ( $rf_list['enrollments'] ?? array() ) as $rf_row ) {
	if ( is_array( $rf_row ) && ( $rf_row['key'] ?? '' ) === $rf_pa_key ) {
		$rf_list_row = $rf_row;
	}
}
ck( 'the views\' listener, run by the store\'s action, rewrote the account\'s program row and the list view\'s row with the new hours',
	array( $GLOBALS['umeta'][ $rf_pa ][ WPCPM_Students_Sync::META_PROGRAM ]['hours'] ?? null, $GLOBALS['umeta'][ $rf_pa ][ WPCPM_Students_Sync::META_PROGRAM ]['record_id'] ?? null, $rf_list_row['hours'] ?? null, WPCPM_Students_Sync::get_program( $rf_pa )['hours'] ?? null ),
	array( '14', $rf_pa_key, '14', '14' ) );

$rf_rows_before = count( rf_rows( $rf_pa_key ) );
$rf_stamp_was   = $GLOBALS['umeta'][ $rf_pa ][ WPCPM_Student_Activity::META_REPORT ];
$GLOBALS['umeta'][ $rf_pa ][ WPCPM_Student_Activity::META_REPORT ] = 1;
$rf_edited_was  = $rf_after['edited'];
$went           = rf_site_post( $rf_pa, array( $rf_k_slack => 'padure', $rf_k_summ => $rf_wrote, $rf_k_web => '', $rf_k_hours => '14' ) );
ck( 'the same save again, in the same second: report-saved, no row, no stamp, no action, the edited time as it was',
	array( rf_site_status( $rf_pa ), count( rf_rows( $rf_pa_key ) ) - $rf_rows_before, $GLOBALS['umeta'][ $rf_pa ][ WPCPM_Student_Activity::META_REPORT ], $GLOBALS['fired'], WPCPM_Enrollments::get( $rf_pa_post )['edited'] ),
	array( 'report-saved', 0, 1, array(), $rf_edited_was ) );
// The same save on another day: what is stored is posted again, and the time edited stays the earlier one.
$GLOBALS['pmeta'][ $rf_pa_post ][ WPCPM_Enrollments::META_EDITED ] = array( '2026-12-01T10:00:00.000Z' );
$went = rf_site_post( $rf_pa, array( $rf_k_slack => 'padure', $rf_k_summ => $rf_wrote, $rf_k_web => '', $rf_k_hours => '14' ) );
ck( 'the same save on a later day: report-saved, no row, no stamp, no action, and the time edited left as it was',
	array( rf_site_status( $rf_pa ), count( rf_rows( $rf_pa_key ) ) - $rf_rows_before, $GLOBALS['umeta'][ $rf_pa ][ WPCPM_Student_Activity::META_REPORT ], $GLOBALS['fired'], WPCPM_Enrollments::get( $rf_pa_post )['edited'] ),
	array( 'report-saved', 0, 1, array(), '2026-12-01T10:00:00.000Z' ) );
$GLOBALS['umeta'][ $rf_pa ][ WPCPM_Student_Activity::META_REPORT ] = $rf_stamp_was;

$went = rf_site_post( $rf_pa, array( $rf_k_summ => '', $rf_k_hours => '14' ) );
ck( 'an answer cleared leaves answers, and the answer the track does not ask stays',
	WPCPM_Enrollments::get( $rf_pa_post )['answers'],
	array( 'Slack Name' => 'padure', 'Legacy Question' => 'Kept from an older form.' ) );

$went = rf_site_post( $rf_pa, array( WPCPM_Student_Report_Form::key( 'Legacy Question' ) => 'Written over by hand.', $rf_k_slack => 'padure-two' ) );
ck( 'a posted answer to a question the track does not ask is not written: only the track\'s posted columns are',
	WPCPM_Enrollments::get( $rf_pa_post )['answers'],
	array( 'Slack Name' => 'padure-two', 'Legacy Question' => 'Kept from an older form.' ) );

echo "\n=== An Administrator saving on the student's card (People R2) ===\n";

$went = rf_site_post( $rf_pa, array( $rf_k_slack => 'padure-three' ), '', array(), 7 );
$rf_rows = rf_rows( $rf_pa_key );
$rf_last = end( $rf_rows );
ck( 'an Administrator\'s save writes the student\'s enrollment, its row on the manager ground with the Administrator as actor, and lands on their card',
	array( WPCPM_Enrollments::get( $rf_pa_post )['answers']['Slack Name'], $rf_last['ground'], $rf_last['actor'], rf_site_status( 7 ), false !== strpos( $went, 'wpcpm_student_view=' . $rf_pa ) ),
	array( 'padure-three', 'manager', 7, 'report-saved', true ) );

echo "\n=== The WordPress.org profile and the alumni questions, read and saved where the record keeps them ===\n";

$rf_k_prof  = WPCPM_Student_Report_Form::key( 'WordPress Profile' );
$rf_k_perso = WPCPM_Student_Report_Form::key( 'Alumni program: personal email' );
$rf_k_optin = WPCPM_Student_Report_Form::key( 'Alumni program: mentoring opt-in' );
$rf_al      = 6161;
$rf_al_key  = 'enrALUMNIEXAMPLE1';
$rf_al_post = rf_enrollment( $rf_al_key, $rf_al, array( 'name' => 'Example Alum', 'email' => 'example.alum@example.edu', 'username' => 'student-seven', 'track' => 'dev', 'status' => 'Developer Track', 'state' => 'enrolled', 'current' => '1', 'start' => '2026-09-01', 'hours' => '12', 'answers' => array( 'WordPress Profile' => 'https://profiles.wordpress.org/Student-Seven/', 'Slack Name' => 'example' ), 'alumni' => array( 'Permanent contact email' => 'kept.example@example.org', 'Alumni program: personal email' => 'after.example@example.org', 'Alumni program: mentoring opt-in' => '1' ) ) );
$GLOBALS['umeta'][ $rf_al ][ WPCPM_Students_Sync::META_PROGRAM ] = array( 'record_id' => $rf_al_key, 'program' => 'Developer Track', 'username' => 'student-seven' );
$rf_al_now = static function () use ( $rf_al_post ) {
	$now = WPCPM_Enrollments::get( $rf_al_post );
	return array( $now['username'], $now['answers'], $now['alumni'] );
};
$rf_al_page = rf_site_page( $rf_al );
ck( 'the form shows the profile, the personal email and the ticked opt-in the record holds',
	array(
		false !== strpos( report_control( $rf_al_page, $rf_k_prof ), 'value="https://profiles.wordpress.org/Student-Seven/"' ),
		false !== strpos( report_control( $rf_al_page, $rf_k_perso ), 'value="after.example@example.org"' ),
		1 === preg_match( '/<input type="checkbox"[^>]*name="report\[' . $rf_k_optin . '\]"[^>]*checked/', $rf_al_page ),
	),
	array( true, true, true ) );
$rf_al_vals = WPCPM_Student_Report_Form::values( $rf_al_key );
ck( 'values() answers the two alumni questions beside the answers', array( $rf_al_vals['Alumni program: personal email'] ?? null, $rf_al_vals['Alumni program: mentoring opt-in'] ?? null, $rf_al_vals['Slack Name'] ?? null ), array( 'after.example@example.org', '1', 'example' ) );

$rf_al_rows = count( rf_rows( $rf_al_key ) );
rf_site_post( $rf_al, array( $rf_k_prof => 'https://profiles.wordpress.org/Student-Seven/', $rf_k_perso => 'after.example@example.org', $rf_k_optin => '1' ) );
ck( 'the three saved as they stand write nothing', array( $rf_al_now(), count( rf_rows( $rf_al_key ) ) - $rf_al_rows ), array( array( 'student-seven', array( 'WordPress Profile' => 'https://profiles.wordpress.org/Student-Seven/', 'Slack Name' => 'example' ), array( 'Permanent contact email' => 'kept.example@example.org', 'Alumni program: personal email' => 'after.example@example.org', 'Alumni program: mentoring opt-in' => '1' ) ), 0 ) );

rf_site_post( $rf_al, array( $rf_k_prof => 'https://profiles.wordpress.org/student-eight/' ) );
ck( 'a new profile is the answer as typed and the enrollment\'s username, and the student\'s card links it',
	array( $rf_al_now()[0], $rf_al_now()[1]['WordPress Profile'] ?? null, WPCPM_Students_Sync::get_program( $rf_al )['username'] ?? null ),
	array( 'student-eight', 'https://profiles.wordpress.org/student-eight/', 'student-eight' ) );

$rf_al_long = 'https://profiles.wordpress.org/student-eight/profile/edit/group/1/';
WPCPM_Enrollments::patch( $rf_al_post, array( 'answers' => array( 'WordPress Profile' => $rf_al_long ) + $rf_al_now()[1], 'username' => '1' ), 0, 'system' );
$rf_al_was = array( $rf_al_now()[0], $rf_al_now()[1]['WordPress Profile'] ?? null );
rf_site_post( $rf_al, array( $rf_k_prof => $rf_al_long ) );
ck( 'an address of the page where the profile is edited, kept before the form cut it, is cut at the next save, and the username follows', array( $rf_al_was, array( $rf_al_now()[0], $rf_al_now()[1]['WordPress Profile'] ?? null ) ), array( array( '1', $rf_al_long ), array( 'student-eight', 'https://profiles.wordpress.org/student-eight/' ) ) );

rf_site_post( $rf_al, array( $rf_k_perso => 'later.example@example.org' ) );
$rf_al_last = rf_rows( $rf_al_key );
$rf_al_last = end( $rf_al_last );
ck( 'a new personal email replaces the one kept for after the program, is no answer, and its history row holds no address',
	array( $rf_al_now()[2]['Alumni program: personal email'] ?? null, isset( $rf_al_now()[1]['Alumni program: personal email'] ), $rf_al_last['data']['alumni'] ?? null, rf_leaked( 'later.example' ) ),
	array( 'later.example@example.org', false, array( 'changed' => true ), false ) );

rf_site_post( $rf_al, array( $rf_k_perso => '', $rf_k_optin => '0' ) );
ck( 'the personal email cleared and the opt-in unticked leave nothing of either behind, and the contact email no form asks stays',
	array( $rf_al_now()[1], $rf_al_now()[2] ),
	array( array( 'WordPress Profile' => 'https://profiles.wordpress.org/student-eight/', 'Slack Name' => 'example' ), array( 'Permanent contact email' => 'kept.example@example.org' ) ) );

// A copy left among the answers by a save from before these questions had their one home.
$GLOBALS['pmeta'][ $rf_al_post ][ WPCPM_Enrollments::META_ANSWERS ][0]['Alumni program: personal email'] = 'stale.example@example.org';
rf_site_post( $rf_al, array( $rf_k_perso => '' ) );
ck( 'an older copy among the answers is gone too once the student clears the address, and the form shows none',
	array( isset( $rf_al_now()[1]['Alumni program: personal email'] ), isset( $rf_al_now()[2]['Alumni program: personal email'] ), strpos( rf_site_page( $rf_al ), 'stale.example' ) ),
	array( false, false, false ) );
rf_site_post( $rf_al, array( $rf_k_perso => 'by.admin.example@example.org' ), '', array(), 7 );
$rf_al_last = rf_rows( $rf_al_key );
$rf_al_last = end( $rf_al_last );
ck( 'an Administrator saving the address for the student writes the same place, on the manager ground',
	array( $rf_al_now()[2]['Alumni program: personal email'] ?? null, isset( $rf_al_now()[1]['Alumni program: personal email'] ), $rf_al_last['ground'], $rf_al_last['actor'] ),
	array( 'by.admin.example@example.org', false, 'manager', 7 ) );
rf_site_post( $rf_al, array( $rf_k_prof => '' ) );
ck( 'the profile cleared takes the username with it, as the save to Airtable does today', array( $rf_al_now()[0], isset( $rf_al_now()[1]['WordPress Profile'] ) ), array( '', false ) );

echo "\n=== The teams, kept as their names (People R2) ===\n";

$went = rf_site_post( $rf_pa, array( $rf_k_team => array( 'recTEAMTRAINING01', 'recTEAMPOLYGLOTS1', '' ) ) );
$rf_page = rf_site_page( $rf_pa );
$rf_team_box = static function ( $page, $id ) {
	return preg_match( '/<input type="checkbox" name="report\[[a-z0-9]+\]\[\]" value="' . $id . '"[^>]*>/', $page, $m ) ? false !== strpos( $m[0], 'checked' ) : null;
};
ck( 'two teams ticked are stored as their names, joined, and drawn ticked by name on the next read',
	array( WPCPM_Enrollments::get( $rf_pa_post )['answers']['Main Contribution Team'] ?? null, $rf_team_box( $rf_page, 'recTEAMPOLYGLOTS1' ), $rf_team_box( $rf_page, 'recTEAMTRAINING01' ), $rf_team_box( $rf_page, 'recTEAMDOCS000001' ) ),
	array( 'Polyglots, Training', true, true, false ) );
$GLOBALS['pmeta'][ $rf_pa_post ][ WPCPM_Enrollments::META_ANSWERS ][0]['Main Contribution Team'] = 'Polyglots, Retired Team';
$rf_page = rf_site_page( $rf_pa );
$rf_rows_before = count( rf_rows( $rf_pa_key ) );
$went    = rf_site_post( $rf_pa, array( $rf_k_team => array( 'recTEAMPOLYGLOTS1', 'Retired Team', '' ) ) );
ck( 'a team the list no longer holds is drawn as a ticked box under its stored name, and a save that leaves it ticked keeps it and writes nothing',
	array( $rf_team_box( $rf_page, 'recTEAMPOLYGLOTS1' ), $rf_team_box( $rf_page, 'Retired Team' ), WPCPM_Enrollments::get( $rf_pa_post )['answers']['Main Contribution Team'] ?? null, count( rf_rows( $rf_pa_key ) ) - $rf_rows_before ),
	array( true, true, 'Polyglots, Retired Team', 0 ) );
$went    = rf_site_post( $rf_pa, array( $rf_k_team => array( 'recTEAMPOLYGLOTS1', '' ) ) );
ck( 'unticked, it goes', WPCPM_Enrollments::get( $rf_pa_post )['answers']['Main Contribution Team'] ?? null, 'Polyglots' );
$went = rf_site_post( $rf_pa, array( $rf_k_team => array( '' ) ) );
ck( 'every team unticked takes the answer out', isset( WPCPM_Enrollments::get( $rf_pa_post )['answers']['Main Contribution Team'] ), false );

echo "\n=== What a student types, in any script and at any length, is stored as the form cleans it (People R2) ===\n";

$rf_long = str_repeat( "\u{0219}", 4990 ) . '0123456789';
$went    = rf_site_post( $rf_pa, array( $rf_k_summ => $rf_long ) );
ck( 'an answer of 5,000 characters is stored whole', WPCPM_Enrollments::get( $rf_pa_post )['answers']['Contribution Project Summary'] === $rf_long, true );
$went = rf_site_post( $rf_pa, array( $rf_k_summ => $rf_long . 'X' ) );
ck( 'and one longer is cut at 5,000, as the form cuts it today', WPCPM_Enrollments::get( $rf_pa_post )['answers']['Contribution Project Summary'] === $rf_long, true );
$went    = rf_site_post( $rf_pa, array( $rf_k_summ => 'I wrote <script>alert(1)</script> and <b>bold</b>.' ) );
$rf_page = rf_site_page( $rf_pa );
ck( 'an answer with markup is stored as the form cleans it and drawn escaped, never as markup',
	array( WPCPM_Enrollments::get( $rf_pa_post )['answers']['Contribution Project Summary'], strpos( $rf_page, '<script>alert(1)' ), false !== strpos( $rf_page, '&lt;script&gt;alert(1)&lt;/script&gt;' ) ),
	array( 'I wrote <script>alert(1)</script> and <b>bold</b>.', false, true ) );
foreach ( array( "P\u{0103}dure \u{00CE}nalt\u{0103}, \u{0219}i \u{021B}", "\u{67B6}\u{7A7A} \u{82B1}\u{5B50}", "\u{0645}\u{0631}\u{062D}\u{0628}\u{0627}", "\u{0417}\u{0434}\u{0440}\u{0430}\u{0432}\u{0441}\u{0442}\u{0432}\u{0443}\u{0439}" ) as $rf_script ) {
	rf_site_post( $rf_pa, array( $rf_k_summ => $rf_script, $rf_k_slack => $rf_script ) );
	$rf_page = rf_site_page( $rf_pa );
	ck( 'an answer in its own script comes back byte for byte, stored and drawn: ' . $rf_script,
		array( WPCPM_Enrollments::get( $rf_pa_post )['answers']['Contribution Project Summary'], false !== strpos( $rf_page, '>' . esc_html( $rf_script ) . '</textarea>' ) ),
		array( $rf_script, true ) );
}

echo "\n=== The hours, as a student types them (People R2) ===\n";

// Below what is typed next: a smaller total is asked about first (1.123.160).
$GLOBALS['pmeta'][ $rf_pa_post ][ WPCPM_Enrollments::FIELDS['hours'] ][0] = '12';
$went = rf_site_post( $rf_pa, array( $rf_k_hours => '12,5' ), 'hours' );
ck( 'hours typed "12,5" are read as the box reads them today, a whole number of hours, and land on the hours box',
	array( WPCPM_Enrollments::get( $rf_pa_post )['hours'], substr( $went, -strlen( '#wpcpm-module-course' ) ) ),
	array( '13', '#wpcpm-module-course' ) );
$rf_rows_before = count( rf_rows( $rf_pa_key ) );
foreach ( array( 'twelve', '-3' ) as $rf_typed ) {
	rf_site_post( $rf_pa, array( $rf_k_hours => $rf_typed ), 'hours' );
	$rf_box = rf_box_of( rf_site_page( $rf_pa ) );
	ck( 'hours typed "' . $rf_typed . '" are refused in the box with the count still in it, and nothing is written',
		array( WPCPM_Enrollments::get( $rf_pa_post )['hours'], count( rf_rows( $rf_pa_key ) ) - $rf_rows_before, false !== strpos( report_control( $rf_box, $rf_k_hours ), 'value="' . $rf_typed . '"' ), false !== strpos( $rf_box, 'The hours were not saved. Write the number of hours only, such as 12.' ) ),
		array( '13', 0, true, true ) );
}
rf_site_post( $rf_pa, array( $rf_k_hours => '' ), 'hours' );
ck( 'hours emptied are emptied, as the box empties them today', array( WPCPM_Enrollments::get( $rf_pa_post )['hours'], array_key_exists( 'Hours', (array) WPCPM_Student_Report_Form::values( $rf_pa_key ) ) ), array( '', false ) );
rf_site_post( $rf_pa, array( $rf_k_hours => '14' ), 'hours' );
$rf_box = rf_box_of( rf_site_page( $rf_pa ) );
ck( 'a count saved from the hours box says Hours saved in the box', false !== strpos( $rf_box, '>Hours saved.</p>' ), true );

echo "\n=== A total of hours smaller than the one saved waits for the student's yes (1.123.160) ===\n";

/** The form of the question page, as a browser sends it: its hidden fields, a list or a map under its name. */
function rf_answer_yes( $page ) {
	preg_match_all( '/<input type="hidden" name="([^"]*)" value="([^"]*)" \/>/', $page, $found, PREG_SET_ORDER );
	$query = array();
	foreach ( $found as $one ) {
		$query[] = rawurlencode( html_entity_decode( $one[1], ENT_QUOTES ) ) . '=' . rawurlencode( html_entity_decode( $one[2], ENT_QUOTES ) );
	}
	parse_str( implode( '&', $query ), $fields );
	return $fields;
}

/** Send the question page's fields, some of them changed. */
function rf_press_yes( $sid, $page, array $changed = array() ) {
	$fields = array_replace_recursive( rf_answer_yes( $page ), $changed );
	// WordPress hands a request over slashed.
	array_walk_recursive( $fields, static function ( &$value ) { $value = addslashes( $value ); } );
	$report = isset( $fields['report'] ) ? $fields['report'] : array();
	$from   = isset( $fields['wpcpm_from'] ) ? $fields['wpcpm_from'] : '';
	unset( $fields['report'], $fields['wpcpm_from'], $fields['student'] );
	return rf_site_post( $sid, $report, $from, $fields );
}

$rf_ho      = 120;
$rf_ho_key  = 'enrHOURSTOTAL0120';
$rf_ho_post = rf_enrollment( $rf_ho_key, $rf_ho, array( 'name' => 'Student Example', 'email' => 'student.example@example.org', 'track' => '150h', 'status' => 'In Sensei', 'state' => 'enrolled', 'current' => '1', 'start' => '2026-09-01', 'hours' => '62', 'answers' => array( 'Slack Name' => 'example-old' ) ) );
$rf_ho_now  = static function () use ( $rf_ho_post ) { return WPCPM_Enrollments::get( $rf_ho_post ); };
$rf_ho_form = array( '_wpnonce' => 'nonce', 'action' => WPCPM_Student_Report_Form::ACTION_SAVE );
$rf_ho_line = 'Type your new total, not only this week&#039;s hours.';

$rf_box = rf_box_of( rf_site_page( $rf_ho ) );
ck( 'under the box the student is told to type the new total, once, after the track\'s own help, and the box names the line as its description',
	array( substr_count( $rf_box, $rf_ho_line ), 1 === preg_match( '/id="wpcpm-report-' . $rf_k_hours . '-hint"[^>]*>The total you have logged so far\. ' . preg_quote( $rf_ho_line, '/' ) . '</', $rf_box ), false !== strpos( report_control( $rf_box, $rf_k_hours ), 'aria-describedby="wpcpm-report-' . $rf_k_hours . '-hint"' ) ),
	array( 1, true, true ) );

$rf_ho_rows = count( rf_rows( $rf_ho_key ) );
$rf_asked   = rf_site_post( $rf_ho, array( $rf_k_hours => '5' ), 'hours', $rf_ho_form );
ck( '62 hours saved and 5 typed: nothing is written, and a page asks, with the number on the button and a link back to the box',
	array( $rf_ho_now()['hours'], count( rf_rows( $rf_ho_key ) ) - $rf_ho_rows, false !== strpos( $rf_asked, '<p>You had 62 hours. Is 5 your new total? To add 5 hours, go back and type 67.</p>' ), 1 === preg_match( '/<button type="submit"[^>]*>Change my total to 5<\/button>/', $rf_asked ), 1 === preg_match( '/<a href="[^"]*#wpcpm-module-course">/', $rf_asked ) ),
	array( '62', 0, true, true, true ) );
$rf_box = rf_box_of( rf_site_page( $rf_ho ) );
ck( 'the way back: the box still holds 62, and says nothing was saved or refused',
	array( false !== strpos( report_control( $rf_box, $rf_k_hours ), 'value="62"' ), strpos( $rf_box, 'wpcpm-hours__message' ) ),
	array( true, false ) );

$rf_other = rf_press_yes( $rf_ho, $rf_asked, array( 'report' => array( $rf_k_hours => '4' ) ) );
ck( 'the yes to 5 is no yes to 4: it is asked about, and nothing is written',
	array( $rf_ho_now()['hours'], false !== strpos( $rf_other, '<p>You had 62 hours. Is 4 your new total? To add 4 hours, go back and type 66.</p>' ) ),
	array( '62', true ) );
$rf_other = rf_site_post( $rf_ho, array( $rf_k_hours => '5' ), 'hours', array_merge( $rf_ho_form, array( WPCPM_Request::CONFIRMED => '1' ) ) );
ck( 'the mark of a yes without its number is asked too', array( $rf_ho_now()['hours'], false !== strpos( $rf_other, 'Is 5 your new total?' ) ), array( '62', true ) );

// The question was asked of 62. Another tab saves 80 while it is open: the yes was not given to 80.
rf_site_post( $rf_ho, array( $rf_k_hours => '80' ), 'hours', $rf_ho_form );
$rf_other = rf_press_yes( $rf_ho, $rf_asked );
ck( 'a yes given before the total changed is no yes to the new total: it is asked again, and nothing is written',
	array( $rf_ho_now()['hours'], false !== strpos( $rf_other, '<p>You had 80 hours. Is 5 your new total? To add 5 hours, go back and type 85.</p>' ) ),
	array( '80', true ) );
$rf_other   = rf_press_yes( $rf_ho, rf_site_post( $rf_ho, array( $rf_k_hours => '62' ), 'hours', $rf_ho_form ) );
$rf_asked   = rf_site_post( $rf_ho, array( $rf_k_hours => '5' ), 'hours', $rf_ho_form );
$rf_ho_rows = count( rf_rows( $rf_ho_key ) );
$went       = rf_press_yes( $rf_ho, $rf_asked );
$rf_box     = rf_box_of( rf_site_page( $rf_ho ) );
ck( 'the button saves 5, back at the box, which says so',
	array( $rf_ho_now()['hours'], count( rf_rows( $rf_ho_key ) ) - $rf_ho_rows, substr( $went, -strlen( '#wpcpm-module-course' ) ), false !== strpos( $rf_box, '>Hours saved.</p>' ), false !== strpos( report_control( $rf_box, $rf_k_hours ), 'value="5"' ) ),
	array( '5', 1, '#wpcpm-module-course', true, true ) );
$rf_asked = rf_site_post( $rf_ho, array( $rf_k_hours => '3' ), 'hours', $rf_ho_form );
ck( 'and the next smaller number is asked about again', array( $rf_ho_now()['hours'], false !== strpos( $rf_asked, 'You had 5 hours. Is 3 your new total?' ) ), array( '5', true ) );

foreach ( array( '62', '62', '63' ) as $rf_typed ) {
	$went = rf_site_post( $rf_ho, array( $rf_k_hours => $rf_typed ), 'hours', $rf_ho_form );
	ck( 'a larger number, or the same one, is saved at once: ' . $rf_typed, array( $rf_ho_now()['hours'], substr( $went, -strlen( '#wpcpm-module-course' ) ) ), array( $rf_typed, '#wpcpm-module-course' ) );
}

$rf_asked = rf_site_post( $rf_ho, array( $rf_k_hours => '5', $rf_k_slack => "example \\\\ \"new\"", $rf_k_web => 'not a web address' ), '', $rf_ho_form );
$rf_kept  = $rf_ho_now();
$rf_page  = rf_site_page( $rf_ho );
ck( 'the other answers of the same press are saved, the refused one is marked with what was typed, and the hours wait',
	array( $rf_kept['hours'], $rf_kept['answers']['Slack Name'] ?? null, false !== strpos( $rf_asked, 'You had 63 hours. Is 5 your new total?' ), false !== strpos( $rf_page, 'The rest was saved. The answers marked below need a change.' ), false !== strpos( report_control( $rf_page, $rf_k_web ), 'value="not a web address"' ) ),
	array( '63', "example \\ \"new\"", true, true, true ) );
rf_press_yes( $rf_ho, $rf_asked );
$rf_kept = $rf_ho_now();
ck( 'and the yes saves the hours and leaves the others as they are',
	array( $rf_kept['hours'], $rf_kept['answers']['Slack Name'] ?? null, false !== strpos( report_control( rf_site_page( $rf_ho ), $rf_k_web ), 'value="not a web address"' ) ),
	array( '5', "example \\ \"new\"", true ) );

rf_on_site( false );
$went = report_post( array( $rf_hours => '2' ), 'hours', 0 );
ck( 'with the setting off the same question is asked, and Airtable is sent nothing', array( false !== strpos( $went, 'You had 5 hours. Is 2 your new total?' ), $GLOBALS['report_sent'] ), array( true, array() ) );
$rf_box = rf_box_of( report_page() );
ck( 'the way back there: the box holds what is stored, and says nothing', array( false !== strpos( report_control( $rf_box, $rf_hours ), 'value="5"' ), strpos( $rf_box, 'wpcpm-hours__message' ) ), array( true, false ) );
$went = report_post( array( $rf_hours => '2', $rf_slack => 'off-other' ), '', 200 );
ck( 'and the other answers go without the hours',
	array( false !== strpos( $went, 'Is 2 your new total?' ), array_column( json_decode( $GLOBALS['report_sent'][0]['args']['body'] ?? '[]', true )['records'] ?? array(), 'fields' ) ),
	array( true, array( array( 'Slack Name' => 'off-other' ) ) ) );
rf_on_site( true );

echo "\n=== A save the site does not take keeps what was typed and says so (People R2) ===\n";

$rf_lock  = WPCPM_Enrollments::lock_name( $rf_pa );
$rf_token = WPCPM_Lock::take( $rf_lock, 30 );
$rf_held  = serialize( $GLOBALS['pmeta'][ $rf_pa_post ] );
$rf_rows_before = count( rf_rows( $rf_pa_key ) );
$went     = rf_site_post( $rf_pa, array( $rf_k_slack => 'locked-slack', $rf_k_summ => $rf_wrote, $rf_k_hours => '15' ) );
$rf_page  = rf_site_page( $rf_pa );
ck( 'the person\'s lock held: nothing written, no row, no action, and the form drawn open from the typing with the site\'s sentence as an alert',
	array(
		serialize( $GLOBALS['pmeta'][ $rf_pa_post ] ) === $rf_held,
		count( rf_rows( $rf_pa_key ) ) - $rf_rows_before,
		false !== strpos( $rf_page, 'role="alert" tabindex="-1" data-wpcpm-card-message>' . $rf_refused . '</p>' ),
		false !== strpos( report_control( $rf_page, $rf_k_slack ), 'value="locked-slack"' ),
		false !== strpos( $rf_page, '>' . esc_html( $rf_wrote ) . '</textarea>' ),
		1 === preg_match( '/<details class="wpcpm-report__disclosure" open>/', $rf_page ),
		rf_leaked( 'Am scris' ),
	),
	array( true, 0, true, true, true, true, false ) );
ck( 'the site\'s two sentences are said letter for letter, and neither names Airtable',
	array( WPCPM_Student_Report_Form::message( 'report-site-refused' ), false !== strpos( $rf_refused . $rf_h_refus, 'Airtable' ) ),
	array( array( 'error', $rf_refused ), false ) );
rf_site_post( $rf_pa, array( $rf_k_hours => '15' ), 'hours' );
$rf_page = rf_site_page( $rf_pa );
ck( 'from the hours box: the box says the hours sentence with the count still in it, and the form stays shut',
	array( false !== strpos( rf_box_of( $rf_page ), 'data-wpcpm-card-message>' . $rf_h_refus . '</p>' ), false !== strpos( report_control( rf_box_of( $rf_page ), $rf_k_hours ), 'value="15"' ), 1 === preg_match( '/<details class="wpcpm-report__disclosure">/', $rf_page ), strpos( $rf_page, $rf_refused ) ),
	array( true, true, true, false ) );
rf_site_post( $rf_pa, array( $rf_k_slack => 'locked-slack', $rf_k_summ => $rf_wrote, $rf_k_hours => '15' ) );
WPCPM_Lock::release( $rf_lock, $rf_token );
$rf_page = rf_site_page( $rf_pa );
$went    = rf_site_post( $rf_pa, array( $rf_k_slack => 'locked-slack', $rf_k_summ => $rf_wrote, $rf_k_hours => '15' ) );
ck( 'the lock let go, the next press saves what was kept',
	array( rf_site_status( $rf_pa ), WPCPM_Enrollments::get( $rf_pa_post )['answers']['Slack Name'], WPCPM_Enrollments::get( $rf_pa_post )['hours'] ),
	array( 'report-saved', 'locked-slack', '15' ) );

$GLOBALS['audit_refuses'] = true;
$rf_held                  = serialize( $GLOBALS['pmeta'][ $rf_pa_post ] );
rf_site_post( $rf_pa, array( $rf_k_slack => 'unlogged-slack', $rf_k_hours => '16' ) );
unset( $GLOBALS['audit_refuses'] );
ck( 'a history row refused: the store puts the fields back, and the student is told the site\'s sentence with the typing kept',
	array( serialize( $GLOBALS['pmeta'][ $rf_pa_post ] ) === $rf_held, false !== strpos( report_control( rf_site_page( $rf_pa ), $rf_k_slack ), 'value="unlogged-slack"' ) ),
	array( true, true ) );

$GLOBALS['meta_refuses'] = WPCPM_Enrollments::META_ANSWERS;
$GLOBALS['umeta'][ $rf_pa ][ WPCPM_Student_Activity::META_EDITED ] = 1;
rf_site_post( $rf_pa, array( $rf_k_slack => 'half-slack', $rf_k_hours => '17' ) );
unset( $GLOBALS['meta_refuses'] );
$rf_half = WPCPM_Enrollments::get( $rf_pa_post );
$rf_page = rf_site_page( $rf_pa );
ck( 'a write refused part way: the hours that stayed written count as an edit, the answers are not written, and the student is told to save again with the typing kept',
	array( $rf_half['hours'], $rf_half['answers']['Slack Name'], (int) $GLOBALS['umeta'][ $rf_pa ][ WPCPM_Student_Activity::META_EDITED ] > 1, false !== strpos( $rf_page, $rf_refused ), false !== strpos( report_control( $rf_page, $rf_k_slack ), 'value="half-slack"' ) ),
	array( '17', 'locked-slack', true, true, true ) );
rf_site_post( $rf_pa, array( $rf_k_slack => 'half-slack', $rf_k_hours => '17' ) );
ck( 'and the next press saves the rest', WPCPM_Enrollments::get( $rf_pa_post )['answers']['Slack Name'], 'half-slack' );

echo "\n=== The enrollment the card draws, and no other (People R2) ===\n";

// Student B: an older enrollment that ended, and the current one.
$rf_pb      = 62;
$rf_pb_old  = rf_enrollment( 'enrOLDDROPPED0001', $rf_pb, array( 'name' => 'Student B', 'email' => 'student.b@example.edu', 'track' => '50h', 'status' => 'Dropped out', 'state' => 'dropped_out', 'closed_from' => 'enrolled', 'start' => '2025-09-01', 'hours' => '3', 'answers' => array( 'Slack Name' => 'b-old' ) ) );
$rf_pb_new  = rf_enrollment( 'enrNEWENROLLED001', $rf_pb, array( 'name' => 'Student B', 'email' => 'student.b@example.edu', 'track' => '150h', 'status' => 'In Sensei', 'state' => 'enrolled', 'current' => '1', 'start' => '2026-09-01', 'hours' => '5', 'answers' => array( 'Slack Name' => 'b-new' ) ) );
$rf_pb_was  = serialize( $GLOBALS['pmeta'][ $rf_pb_old ] );
$went       = rf_site_post( $rf_pb, array( $rf_k_slack => 'b-saved', $rf_k_hours => '6' ) );
ck( 'two enrollments, one ended: the key is the current one\'s, the save writes it, and the ended one is left byte for byte',
	array( WPCPM_Student_Report_Form::enrollment_key( $rf_pb ), WPCPM_Enrollments::get( $rf_pb_new )['answers']['Slack Name'], WPCPM_Enrollments::get( $rf_pb_new )['hours'], serialize( $GLOBALS['pmeta'][ $rf_pb_old ] ) === $rf_pb_was ),
	array( 'enrNEWENROLLED001', 'b-saved', '6', true ) );

// A key posted by hand beside the form's own fields, naming Student B's enrollment, from Student A.
$rf_pb_was = serialize( $GLOBALS['pmeta'][ $rf_pb_new ] );
$went      = rf_site_post( $rf_pa, array( $rf_k_slack => 'by-hand' ), '', array( 'record' => 'enrNEWENROLLED001', 'key' => 'enrNEWENROLLED001', 'enrollment' => 'enrNEWENROLLED001', 'record_id' => 'enrNEWENROLLED001' ) );
ck( 'a key posted by hand is not read: the save writes the card\'s own enrollment and leaves the named one byte for byte',
	array( WPCPM_Enrollments::get( $rf_pa_post )['answers']['Slack Name'], serialize( $GLOBALS['pmeta'][ $rf_pb_new ] ) === $rf_pb_was ),
	array( 'by-hand', true ) );
$went = rf_site_post( $rf_pb, array( $rf_k_slack => 'not-mine' ), '', array(), 0 );
$GLOBALS['uid'] = $rf_pa;
$_POST          = array( 'student' => (string) $rf_pb, 'report' => array( $rf_k_slack => 'not-mine' ) );
try {
	WPCPM_Student_Report_Form::handle_save();
	$rf_died = '';
} catch ( WPCPM_Test_Report_Left $left ) {
	$rf_died = $left->getMessage();
}
$GLOBALS['uid'] = 0;
ck( 'a student posting for another student\'s card is refused before anything is read', array( $rf_died, WPCPM_Enrollments::get( $rf_pb_new )['answers']['Slack Name'] ), array( 'died: You cannot fill in that report form.', 'not-mine' ) );

// Two posts of one key, as a doubled post would leave them: the reader finds the lower one first, and that one is
// another account's, so the program row of the account that holds the higher one names an enrollment of somebody else.
$rf_pc = 63;
$rf_pd = 64;
$rf_pd_post = rf_enrollment( 'enrDOUBLEDKEY0001', $rf_pd, array( 'name' => 'Student D', 'email' => 'student.d@example.edu', 'track' => '150h', 'status' => 'In Sensei', 'state' => 'enrolled', 'current' => '1', 'start' => '2026-09-01', 'hours' => '1', 'answers' => array( 'Slack Name' => 'd' ) ) );
$rf_pc_post = rf_enrollment( 'enrDOUBLEDKEY0001', $rf_pc, array( 'name' => 'Student C', 'email' => 'student.c@example.edu', 'track' => '150h', 'status' => 'In Sensei', 'state' => 'enrolled', 'current' => '1', 'start' => '2026-09-01', 'hours' => '2', 'answers' => array( 'Slack Name' => 'c' ) ) );
$rf_cd_was  = serialize( array( $GLOBALS['pmeta'][ $rf_pc_post ], $GLOBALS['pmeta'][ $rf_pd_post ] ) );
$went       = rf_site_post( $rf_pc, array( $rf_k_slack => 'c-typed' ) );
ck( 'a program row naming an enrollment that is another account\'s: no key, the form says there is no record, and the save writes neither',
	array( WPCPM_Students_Sync::get_program( $rf_pc )['record_id'] ?? '', WPCPM_Student_Report_Form::enrollment_key( $rf_pc ), rf_site_status( $rf_pc ), serialize( array( $GLOBALS['pmeta'][ $rf_pc_post ], $GLOBALS['pmeta'][ $rf_pd_post ] ) ) === $rf_cd_was, false !== strpos( rf_site_page( $rf_pc ), 'Your record could not be found in the program data.' ) ),
	array( 'enrDOUBLEDKEY0001', '', 'report-no-record', true, true ) );

echo "\n=== The track the enrollment names (People R2) ===\n";

$rf_pe      = 65;
$rf_pe_post = rf_enrollment( 'enrRETIREDTRACK01', $rf_pe, array( 'name' => 'Student E', 'email' => 'student.e@example.edu', 'track' => 'retired-track', 'status' => 'In Sensei', 'state' => 'enrolled', 'current' => '1', 'start' => '2026-09-01', 'hours' => '4', 'answers' => array( 'Slack Name' => 'e' ) ) );
$rf_page    = rf_site_page( $rf_pe );
$went       = rf_site_post( $rf_pe, array( $rf_k_slack => 'e-saved', $rf_k_hours => '5' ) );
ck( 'a track key that is no longer a live track reads the 150-hour track\'s form, and a save of it writes the enrollment',
	array( false !== strpos( report_control( $rf_page, $rf_k_slack ), 'value="e"' ), WPCPM_Enrollments::get( $rf_pe_post )['answers']['Slack Name'], WPCPM_Enrollments::get( $rf_pe_post )['hours'], WPCPM_Enrollments::get( $rf_pe_post )['track'] ),
	array( true, 'e-saved', '5', 'retired-track' ) );

// The 50-hour track's form, for an enrollment on it: a question only the 150-hour track asks is not written.
$rf_pf      = 66;
$rf_pf_post = rf_enrollment( 'enrFIFTYHOURS0001', $rf_pf, array( 'name' => 'Student F', 'email' => 'student.f@example.edu', 'track' => '50h', 'status' => 'In Sensei 50h', 'state' => 'enrolled', 'current' => '1', 'start' => '2026-09-01', 'hours' => '4', 'answers' => array() ) );
$rf_only150 = '';
foreach ( array_keys( WPCPM_Student_Report_Form::fields( '150h' ) ) as $rf_name ) {
	if ( ! isset( WPCPM_Student_Report_Form::fields( '50h' )[ $rf_name ] ) && 'image' !== ( WPCPM_Student_Report_Form::fields( '150h' )[ $rf_name ]['type'] ?? '' ) && empty( WPCPM_Student_Report_Form::fields( '150h' )[ $rf_name ]['read_only'] ) ) {
		$rf_only150 = $rf_name;
		break;
	}
}
rf_site_post( $rf_pf, array( WPCPM_Student_Report_Form::key( $rf_only150 ) => '7', $rf_k_slack => 'f' ) );
ck( 'the form is the enrollment\'s track\'s: an answer to a question only another track asks is not written',
	array( '' !== $rf_only150, WPCPM_Enrollments::get( $rf_pf_post )['answers'] ),
	array( true, array( 'Slack Name' => 'f' ) ) );

echo "\n=== A question the program fills in is never written from the form (People R2) ===\n";

$rf_code_name = 'Certificate code';
add_filter(
	'wpcpm_report_form_fields',
	static function ( $fields, $track ) use ( $rf_code_name ) {
		if ( '150h' === $track && ! empty( $GLOBALS['rf_with_code'] ) ) {
			$fields[ $rf_code_name ] = array( 'label' => 'Certificate code', 'type' => 'text', 'group' => 'wrapup', 'read_only' => true );
		}
		return $fields;
	},
	99,
	2
);
$GLOBALS['rf_with_code'] = true;
rf_site_post( $rf_pa, array( WPCPM_Student_Report_Form::key( $rf_code_name ) => 'TYPED-BY-HAND', $rf_k_slack => 'with-code' ) );
unset( $GLOBALS['rf_with_code'] );
ck( 'a hand-made post naming a read-only question writes nothing to it, and the rest is saved',
	array( array_key_exists( $rf_code_name, WPCPM_Enrollments::get( $rf_pa_post )['answers'] ), WPCPM_Enrollments::get( $rf_pa_post )['answers']['Slack Name'] ),
	array( false, 'with-code' ) );

echo "\n=== Frozen with the setting on, a save waits as it does with the setting off (People R2) ===\n";

$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => 1798416300, 'until' => 2145578400, 'by' => 3, 'moved' => 0 );
$rf_held = serialize( $GLOBALS['pmeta'][ $rf_pa_post ] );
$rf_rows_before = count( rf_rows( $rf_pa_key ) );
$went    = rf_site_post( $rf_pa, array( $rf_k_slack => 'frozen-slack', $rf_k_summ => $rf_wrote ) );
$rf_kept = $GLOBALS['umeta'][ $rf_pa ][ WPCPM_Flash::META ][ WPCPM_Flash::KEPT_CHANNEL . 'report-form:' . $rf_pa_key ] ?? array();
ck( 'frozen in site mode: nothing written, no row, no action, no request, report-frozen, and the typing kept for the freeze\'s length and a day',
	array( serialize( $GLOBALS['pmeta'][ $rf_pa_post ] ) === $rf_held, count( rf_rows( $rf_pa_key ) ) - $rf_rows_before, $GLOBALS['fired'], $GLOBALS['report_sent'], abs( ( (int) ( $rf_kept['at'] ?? 0 ) + (int) ( $rf_kept['for'] ?? 0 ) ) - ( 2145578400 + 86400 ) ) <= 1 ),
	array( true, 0, array(), array(), true ) );
$rf_frozen_pages = array( rf_site_page( $rf_pa ), rf_site_page( $rf_pa ) );
ck( 'and each drawing while frozen shows the typing and the freeze\'s sentence, the form open',
	array_map( static function ( $page ) use ( $rf_k_slack, $rf_frozen_sentence ) { return array( false !== strpos( report_control( $page, $rf_k_slack ), 'value="frozen-slack"' ), false !== strpos( $page, esc_html( $rf_frozen_sentence ) ), 1 === preg_match( '/<details class="wpcpm-report__disclosure" open>/', $page ) ); }, $rf_frozen_pages ),
	array_fill( 0, 2, array( true, true, true ) ) );
unset( $GLOBALS['opts']['wpcpm_people_freeze'] );
rf_site_page( $rf_pa );

echo "\n=== Typing kept under the freeze before the switch is found after it (People R2) ===\n";

/**
 * Typing kept under the freeze with the setting off, for a student whose copies name a report record; then the
 * setting on and the freeze lifted, as the switch leaves them.
 *
 * @param int    $sid     The student.
 * @param string $stamp   The Students Reports ID the copies name.
 * @param array  $report  What was typed.
 * @param string $from    The box it was typed in.
 */
function rf_keep_across_switch( $sid, $stamp, array $report, $from = '' ) {
	rf_on_site( false );
	$GLOBALS['umeta'][ $sid ][ WPCPM_Students_Sync::META_RECORD_ID ] = $stamp;
	$GLOBALS['umeta'][ $sid ][ WPCPM_Students_Sync::META_PROGRAM ]   = array( 'program' => WPCPM_Program::STATUS_150H, 'record_id' => $stamp );
	$GLOBALS['opts']['wpcpm_people_freeze']                          = array( 'since' => 1798416300, 'until' => 2145578400, 'by' => 3, 'moved' => 0 );
	rf_site_post( $sid, $report, $from );
	rf_on_site( true );
	unset( $GLOBALS['opts']['wpcpm_people_freeze'] );
}

// An imported enrollment whose key is its Students Reports ID: the channel the copies kept the typing under is the
// one the record's form reads.
$rf_pg      = 67;
$rf_pg_post = rf_enrollment( 'recREPORTSAME0001', $rf_pg, array( 'name' => 'Student G', 'email' => 'student.g@example.edu', 'track' => '150h', 'status' => 'In Sensei', 'state' => 'enrolled', 'current' => '1', 'start' => '2026-09-01', 'hours' => '8', 'answers' => array( 'Slack Name' => 'g-stored' ) ), array( 'students' => 'recSTUDENTSG00001', 'reports' => 'recREPORTSAME0001' ) );
rf_keep_across_switch( $rf_pg, 'recREPORTSAME0001', array( $rf_k_slack => 'g-typed', $rf_k_summ => $rf_wrote ) );
$rf_pages = array( rf_site_page( $rf_pg ), rf_site_page( $rf_pg ) );
ck( 'kept under the freeze with the setting off, the setting on, the freeze lifted: the first drawing shows the typing, the form open; the second what is stored',
	array(
		false !== strpos( report_control( $rf_pages[0], $rf_k_slack ), 'value="g-typed"' ),
		1 === preg_match( '/<details class="wpcpm-report__disclosure" open>/', $rf_pages[0] ),
		strpos( $rf_pages[0], esc_html( $rf_frozen_sentence ) ),
		false !== strpos( report_control( $rf_pages[1], $rf_k_slack ), 'value="g-stored"' ),
	),
	array( true, true, false, true ) );
rf_site_post( $rf_pg, array( $rf_k_slack => 'g-typed', $rf_k_summ => $rf_wrote ) );
ck( 'and the save then stores it on the enrollment', array( rf_site_status( $rf_pg ), WPCPM_Enrollments::get( $rf_pg_post )['answers'] ), array( 'report-saved', array( 'Slack Name' => 'g-typed', 'Contribution Project Summary' => $rf_wrote ) ) );

// An imported enrollment first filled from its Students row, so its key is the Students ID, its Students Reports row
// coming later: the copies kept the typing under the report record, which is not the key. The form reads that
// channel once.
$rf_ph      = 68;
$rf_ph_post = rf_enrollment( 'recSTUDENTSROW001', $rf_ph, array( 'name' => 'Student H', 'email' => 'student.h@example.edu', 'track' => '150h', 'status' => 'In Sensei', 'state' => 'enrolled', 'current' => '1', 'start' => '2026-09-01', 'hours' => '8', 'answers' => array( 'Slack Name' => 'h-stored' ) ), array( 'students' => 'recSTUDENTSROW001', 'reports' => 'recREPORTSROW0001' ) );
rf_keep_across_switch( $rf_ph, 'recREPORTSROW0001', array( $rf_k_slack => 'h-typed', $rf_k_summ => $rf_wrote ) );
$rf_pages = array( rf_site_page( $rf_ph ), rf_site_page( $rf_ph ) );
ck( 'the two keys differ (the enrollment\'s key is its Students ID): the form reads the old channel once, the second drawing shows what is stored',
	array( WPCPM_Student_Report_Form::enrollment_key( $rf_ph ), false !== strpos( report_control( $rf_pages[0], $rf_k_slack ), 'value="h-typed"' ), 1 === preg_match( '/<details class="wpcpm-report__disclosure" open>/', $rf_pages[0] ), false !== strpos( report_control( $rf_pages[1], $rf_k_slack ), 'value="h-stored"' ) ),
	array( 'recSTUDENTSROW001', true, true, true ) );
rf_site_post( $rf_ph, array( $rf_k_slack => 'h-typed', $rf_k_summ => $rf_wrote ) );
ck( 'and the save stores it on the enrollment', WPCPM_Enrollments::get( $rf_ph_post )['answers']['Slack Name'], 'h-typed' );

// The hours box alone, the same way.
rf_keep_across_switch( $rf_ph, 'recREPORTSROW0001', array( $rf_k_hours => '31' ), 'hours' );
$rf_pages = array( rf_site_page( $rf_ph ), rf_site_page( $rf_ph ) );
ck( 'the hours box alone: the first drawing shows the count kept in the box, the form shut; the second the stored count',
	array( false !== strpos( report_control( rf_box_of( $rf_pages[0] ), $rf_k_hours ), 'value="31"' ), 1 === preg_match( '/<details class="wpcpm-report__disclosure">/', $rf_pages[0] ), false !== strpos( report_control( rf_box_of( $rf_pages[1] ), $rf_k_hours ), 'value="8"' ) ),
	array( true, true, true ) );
rf_keep_across_switch( $rf_ph, 'recREPORTSROW0001', array( $rf_k_hours => '31' ), 'hours' );
rf_site_page( $rf_ph );
rf_site_post( $rf_ph, array( $rf_k_hours => '31' ), 'hours' );
ck( 'and a save of the box stores the count on the enrollment', WPCPM_Enrollments::get( $rf_ph_post )['hours'], '31' );

// Typing kept under both channels: a save refused under the freeze with the setting off, under the Students Reports
// ID; another with the setting on and the record still frozen, under the key. After the lift the newer is drawn once,
// then what is stored, never the older.
$rf_pi      = 69;
$rf_pi_post = rf_enrollment( 'recSTUDENTSROW002', $rf_pi, array( 'name' => 'Student I', 'email' => 'student.i@example.edu', 'track' => '150h', 'status' => 'In Sensei', 'state' => 'enrolled', 'current' => '1', 'start' => '2026-09-01', 'hours' => '8', 'answers' => array( 'Slack Name' => 'i-stored' ) ), array( 'students' => 'recSTUDENTSROW002', 'reports' => 'recREPORTSROW0002' ) );

/**
 * Typing kept under the freeze with the setting off, then more with the setting on and the record still frozen, then
 * the freeze lifted.
 *
 * @param int    $sid    The student.
 * @param string $stamp  The Students Reports ID the copies name.
 * @param array  $older  What was typed before the switch.
 * @param array  $newer  What was typed after it, still frozen.
 * @param string $from   The box the newer was typed in.
 */
function rf_keep_twice( $sid, $stamp, array $older, array $newer, $from = '' ) {
	rf_on_site( false );
	$GLOBALS['umeta'][ $sid ][ WPCPM_Students_Sync::META_RECORD_ID ] = $stamp;
	$GLOBALS['umeta'][ $sid ][ WPCPM_Students_Sync::META_PROGRAM ]   = array( 'program' => WPCPM_Program::STATUS_150H, 'record_id' => $stamp );
	$GLOBALS['opts']['wpcpm_people_freeze']                          = array( 'since' => 1798416300, 'until' => 2145578400, 'by' => 3, 'moved' => 0 );
	rf_site_post( $sid, $older );
	rf_on_site( true );
	rf_site_post( $sid, $newer, $from );
	unset( $GLOBALS['opts']['wpcpm_people_freeze'] );
}

rf_keep_twice( $rf_pi, 'recREPORTSROW0002', array( $rf_k_slack => 'i-older' ), array( $rf_k_slack => 'i-newer' ) );
$rf_pages = array( rf_site_page( $rf_pi ), rf_site_page( $rf_pi ), rf_site_page( $rf_pi ) );
ck( 'typing kept under both channels: the first drawing after the lift shows the newer, the next ones what is stored, never the older',
	array( false !== strpos( report_control( $rf_pages[0], $rf_k_slack ), 'value="i-newer"' ), false !== strpos( report_control( $rf_pages[1], $rf_k_slack ), 'value="i-stored"' ), false !== strpos( report_control( $rf_pages[2], $rf_k_slack ), 'value="i-stored"' ), strpos( $rf_pages[1] . $rf_pages[2], 'i-older' ) ),
	array( true, true, true, false ) );
rf_keep_twice( $rf_pi, 'recREPORTSROW0002', array( $rf_k_slack => 'i-older-two' ), array( $rf_k_hours => '41' ), 'hours' );
$rf_pages = array( rf_site_page( $rf_pi ), rf_site_page( $rf_pi ) );
ck( 'the same when the newer is the hours box\'s alone: the count once, then what is stored, never the older form',
	array( false !== strpos( report_control( rf_box_of( $rf_pages[0] ), $rf_k_hours ), 'value="41"' ), strpos( $rf_pages[0] . $rf_pages[1], 'i-older-two' ), false !== strpos( report_control( $rf_pages[1], $rf_k_slack ), 'value="i-stored"' ) ),
	array( true, false, true ) );

// The page drawn while frozen after the switch shows the typing kept under the old channel and leaves it; the freeze is
// lifted and the student presses Save on that open page: what they sent is stored, and the next drawing shows it.
$rf_pj      = 70;
$rf_pj_post = rf_enrollment( 'recSTUDENTSROW003', $rf_pj, array( 'name' => 'Student J', 'email' => 'student.j@example.edu', 'track' => '150h', 'status' => 'In Sensei', 'state' => 'enrolled', 'current' => '1', 'start' => '2026-09-01', 'hours' => '8', 'answers' => array( 'Slack Name' => 'j-stored' ) ), array( 'students' => 'recSTUDENTSROW003', 'reports' => 'recREPORTSROW0003' ) );
rf_on_site( false );
$GLOBALS['umeta'][ $rf_pj ][ WPCPM_Students_Sync::META_RECORD_ID ] = 'recREPORTSROW0003';
$GLOBALS['umeta'][ $rf_pj ][ WPCPM_Students_Sync::META_PROGRAM ]   = array( 'program' => WPCPM_Program::STATUS_150H, 'record_id' => 'recREPORTSROW0003' );
$GLOBALS['opts']['wpcpm_people_freeze']                            = array( 'since' => 1798416300, 'until' => 2145578400, 'by' => 3, 'moved' => 0 );
rf_site_post( $rf_pj, array( $rf_k_slack => 'j-frozen' ) );
rf_on_site( true );
$rf_frozen_page = rf_site_page( $rf_pj );
unset( $GLOBALS['opts']['wpcpm_people_freeze'] );
rf_site_post( $rf_pj, array( $rf_k_slack => 'j-sent' ) );
$rf_page = rf_site_page( $rf_pj );
ck( 'drawn while frozen, saved after the lift: what was sent is stored and drawn, and the typing of the freeze is gone',
	array( false !== strpos( report_control( $rf_frozen_page, $rf_k_slack ), 'value="j-frozen"' ), WPCPM_Enrollments::get( $rf_pj_post )['answers']['Slack Name'], false !== strpos( report_control( $rf_page, $rf_k_slack ), 'value="j-sent"' ), strpos( $rf_page, 'j-frozen' ) ),
	array( true, 'j-sent', true, false ) );

echo "\n=== Typing kept under the enrollment's key is found after a way back (People R2) ===\n";

// The switch's steps, which say whether a switch once turned the setting on, so a way back has been made.
require_once __DIR__ . '/../includes/modules/class-wpcpm-people-switch.php';

// With no switch ever, the form with the setting off is today's: the recording and the drawing as pinned above.
rf_on_site( false );
unset( $GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] );
$rf_off_again = rf_off_recording();
// The recording is the one pinned above; the drawing, whose team list the checks since have set, is pinned as taken
// here on the form as it stood before the copies' form could read the enrollment's channel.
ck( 'off with no switch ever, the switch\'s class loaded: the recording of values(), handle_save() and the drawing are today\'s',
	array( sha1( serialize( array( $rf_off_again['values_cached'], $rf_off_again['values_read'], $rf_off_again['save'] ) ) ), sha1( rf_without_total_line( $rf_off_again['page'] ) ) ),
	array( 'b15ce0da520d8150498edadd4c512babbeb949d7', '9e8005866a5744a5c868f85c1934d969cf0e2904' ) );

// An enrollment whose key is its Students ID, its Students Reports row the one the copies name.
$rf_pp        = 73;
$rf_pp_key    = 'recSTU0000000073B';
$rf_pp_report = 'recREP0000000073C';
$rf_pp_post   = rf_enrollment( $rf_pp_key, $rf_pp, array( 'name' => "P\u{0103}dure \u{00CE}nalt\u{0103}", 'email' => 'padure@example.org', 'track' => '150h', 'status' => 'In Sensei', 'state' => 'enrolled', 'current' => '1', 'start' => '2026-09-01', 'hours' => '8', 'answers' => array( 'Slack Name' => 'p-site-stored' ) ), array( 'students' => $rf_pp_key, 'reports' => $rf_pp_report ) );
$rf_pp_frozen = array( 'since' => 1798416300, 'until' => 2145578400, 'by' => 3, 'moved' => 0 );
$rf_pp_steps  = array( 7 => array( 'at' => 1798423500, 'by' => 3, 'facts' => array() ) );

/** The kept channels of the student's form, as stored: the enrollment's key's, then the Students Reports ID's. */
function rf_pp_channels() {
	global $rf_pp, $rf_pp_key, $rf_pp_report;
	$pending = $GLOBALS['umeta'][ $rf_pp ][ WPCPM_Flash::META ] ?? array();
	return array( isset( $pending[ WPCPM_Flash::KEPT_CHANNEL . 'report-form:' . $rf_pp_key ] ), isset( $pending[ WPCPM_Flash::KEPT_CHANNEL . 'report-form:' . $rf_pp_report ] ) );
}

/**
 * The setting on and the record frozen, a save refused and its typing kept under the enrollment's key; then the
 * setting off, the copies naming the Students Reports row, the record still frozen, and the switch's seventh step
 * stamped when `$switched`.
 *
 * @param bool  $switched Whether a switch once turned the setting on.
 * @param array $report   What was typed.
 */
function rf_pp_way_back( $switched, array $report ) {
	global $rf_pp, $rf_pp_report, $rf_pp_frozen, $rf_pp_steps;
	unset( $GLOBALS['umeta'][ $rf_pp ][ WPCPM_Flash::META ], $GLOBALS['umeta'][ $rf_pp ][ WPCPM_Students_Sync::META_RECORD_ID ], $GLOBALS['umeta'][ $rf_pp ][ WPCPM_Students_Sync::META_PROGRAM ] );
	rf_on_site( true );
	$GLOBALS['opts']['wpcpm_people_freeze']           = $rf_pp_frozen;
	$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] = $rf_pp_steps;
	rf_site_post( $rf_pp, $report );
	rf_on_site( false );
	if ( ! $switched ) {
		unset( $GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] );
	}
	$GLOBALS['umeta'][ $rf_pp ][ WPCPM_Students_Sync::META_RECORD_ID ] = $rf_pp_report;
	$GLOBALS['umeta'][ $rf_pp ][ WPCPM_Students_Sync::META_PROGRAM ]   = array( 'program' => WPCPM_Program::STATUS_150H, 'record_id' => $rf_pp_report );
	set_transient( 'wpcpm_report_' . md5( $rf_pp_report ), array( 'Slack Name' => 'p-stored' ) );
}

/** How many times the enrollments' store was queried since the last call. */
function rf_pp_queries() {
	$asked                      = array_filter( $GLOBALS['get_posts_asked'] ?? array(), static function ( $a ) { return WPCPM_Enrollments::POST_TYPE === ( $a['post_type'] ?? '' ); } );
	$GLOBALS['get_posts_asked'] = array();
	return count( $asked );
}

rf_pp_way_back( true, array( $rf_k_slack => 'p-typed', $rf_k_summ => $rf_wrote ) );
$rf_pp_kept = $GLOBALS['umeta'][ $rf_pp ][ WPCPM_Flash::META ][ WPCPM_Flash::KEPT_CHANNEL . 'report-form:' . $rf_pp_key ] ?? array();
ck( 'setting on and frozen: the save is refused and its typing kept under the enrollment\'s key, for the freeze\'s length and a day',
	array( rf_pp_channels(), abs( ( (int) ( $rf_pp_kept['at'] ?? 0 ) + (int) ( $rf_pp_kept['for'] ?? 0 ) ) - ( 2145578400 + 86400 ) ) <= 1 ),
	array( array( true, false ), true ) );
$rf_pages = array( rf_site_page( $rf_pp ), rf_site_page( $rf_pp ) );
ck( 'after a way back, the record still frozen: the copies\' form draws the typing in its boxes at each drawing, with the freeze\'s sentence, and keeps it',
	array_merge(
		array_map( static function ( $page ) use ( $rf_k_slack, $rf_frozen_sentence ) { return array( false !== strpos( report_control( $page, $rf_k_slack ), 'value="p-typed"' ), false !== strpos( $page, esc_html( $rf_frozen_sentence ) ) ); }, $rf_pages ),
		array( rf_pp_channels() )
	),
	array( array( true, true ), array( true, true ), array( true, false ) ) );
unset( $GLOBALS['opts']['wpcpm_people_freeze'] );
$rf_pages = array( rf_site_page( $rf_pp ), rf_site_page( $rf_pp ) );
ck( 'the freeze lifted: the first drawing draws the typing and lets it go, the second draws what is stored',
	array( false !== strpos( report_control( $rf_pages[0], $rf_k_slack ), 'value="p-typed"' ), false !== strpos( report_control( $rf_pages[1], $rf_k_slack ), 'value="p-stored"' ), strpos( $rf_pages[1], 'p-typed' ), rf_pp_channels() ),
	array( true, true, false, array( false, false ) ) );

// A save of the copies' form, with typing kept under both channels: both are let go.
rf_new_request();
$GLOBALS['uid'] = $rf_pp;
WPCPM_Flash::keep( 'report-form:' . $rf_pp_key, array( $rf_k_slack => 'p-older' ), array(), 86400 );
WPCPM_Flash::keep( 'report-form:' . $rf_pp_report, array( $rf_k_slack => 'p-own' ), array() );
$GLOBALS['uid'] = 0;
rf_new_request();
$GLOBALS['uid']          = $rf_pp;
$GLOBALS['caps']         = false;
$GLOBALS['report_sent']  = array();
$GLOBALS['report_queue'] = array( array( 'response' => array( 'code' => 200 ), 'headers' => array(), 'body' => json_encode( array( 'records' => array( array( 'id' => $rf_pp_report, 'fields' => array() ) ) ) ) ) );
$_POST                   = array( 'student' => (string) $rf_pp, 'report' => array( $rf_k_slack => 'p-saved' ) );
$_FILES                  = array();
try {
	WPCPM_Student_Report_Form::handle_save();
	$went = '';
} catch ( WPCPM_Test_Report_Left $left ) {
	$went = $left->getMessage();
}
$GLOBALS['uid'] = 0;
ck( 'a save of the copies\' form goes to Airtable and lets go of both channels', array( count( $GLOBALS['report_sent'] ), rf_site_status( $rf_pp ), rf_pp_channels() ), array( 1, 'report-saved', array( false, false ) ) );

// No switch ever stamped: the typing kept under the enrollment's key is not looked for, and the record not read.
rf_pp_way_back( false, array( $rf_k_slack => 'p-unswitched' ) );
rf_pp_queries();
$rf_page = rf_site_page( $rf_pp );
ck( 'with no switch ever stamped: nothing found, the stored answers drawn, and the enrollments\' store not queried',
	array( strpos( $rf_page, 'p-unswitched' ), false !== strpos( report_control( $rf_page, $rf_k_slack ), 'value="p-stored"' ), rf_pp_queries(), rf_pp_channels() ),
	array( false, true, 0, array( true, false ) ) );
unset( $GLOBALS['opts']['wpcpm_people_freeze'] );

// The form's own channel holding typing: its own is drawn, and the older under the enrollment's key let go.
rf_pp_way_back( true, array( $rf_k_slack => 'p-older' ) );
unset( $GLOBALS['opts']['wpcpm_people_freeze'] );
rf_new_request();
$GLOBALS['uid'] = $rf_pp;
WPCPM_Flash::keep( 'report-form:' . $rf_pp_report, array( $rf_k_slack => 'p-own' ), array() );
$GLOBALS['uid'] = 0;
$rf_pages       = array( rf_site_page( $rf_pp ), rf_site_page( $rf_pp ) );
ck( 'the form\'s own channel holding typing: its own drawn, the enrollment\'s let go, and the next drawing what is stored, never the older',
	array( false !== strpos( report_control( $rf_pages[0], $rf_k_slack ), 'value="p-own"' ), rf_pp_channels(), false !== strpos( report_control( $rf_pages[1], $rf_k_slack ), 'value="p-stored"' ), strpos( $rf_pages[0] . $rf_pages[1], 'p-older' ) ),
	array( true, array( false, false ), true, false ) );

// The enrollment's channel for a Students Reports ID read with spaces around it, and the store read once a request for
// one record however often the form asks, padded or not. A record no check above has asked for.
$rf_pr_key    = 'recSTU0000000076B';
$rf_pr_report = 'recREP0000000076C';
rf_enrollment( $rf_pr_key, 76, array( 'name' => 'Student R', 'email' => 'student.r@example.edu', 'track' => '150h', 'status' => 'In Sensei', 'state' => 'enrolled', 'current' => '1', 'start' => '2026-09-01', 'hours' => '2', 'answers' => array() ), array( 'students' => $rf_pr_key, 'reports' => $rf_pr_report ) );
$rf_channel_of = Closure::bind(
	static function ( $record ) {
		return self::enrollment_channel( $record );
	},
	null,
	'WPCPM_Student_Report_Form'
);
rf_on_site( false );
$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] = $rf_pp_steps;
rf_pp_queries();
$rf_pr_first  = $rf_channel_of( "  {$rf_pr_report} \t" );
$rf_pr_asked  = rf_pp_queries();
$rf_pr_again  = array( $rf_channel_of( $rf_pr_report ), $rf_channel_of( " {$rf_pr_report}" ), $rf_channel_of( $rf_pr_report ) );
ck( 'a record read with spaces around it finds the enrollment\'s channel; the store is read for it once, and not again however often the form asks, padded or not',
	array( $rf_pr_first, $rf_pr_asked > 0, $rf_pr_again, rf_pp_queries() ),
	array( WPCPM_Student_Report_Form::KEPT_FORM . $rf_pr_key, true, array_fill( 0, 3, WPCPM_Student_Report_Form::KEPT_FORM . $rf_pr_key ), 0 ) );
// A completed way back sets its sitting aside: no step reads stamped, the stamps kept under `earlier`.
$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] = array( 'earlier' => array( array( 'at' => 1798425005, 'by' => 3, 'back' => array( 'at' => 1798425000, 'by' => 3, 'kept' => 0 ), 'steps' => $rf_pp_steps ) ) );
ck( 'after a completed way back, its sitting set aside: the enrollment\'s channel is still found',
	array( WPCPM_People_Switch::switched_at(), $rf_channel_of( $rf_pr_report ) ),
	array( 0, WPCPM_Student_Report_Form::KEPT_FORM . $rf_pr_key ) );
unset( $GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] );

// In site mode the copies' channel is never read: a drawing queries the store as often with the switch stamped as
// with none. A student whose card nothing has drawn or saved yet, so nothing of theirs is read already.
$rf_pq = 74;
rf_enrollment( 'recSTU0000000074B', $rf_pq, array( 'name' => "\u{67B6}\u{7A7A} \u{82B1}\u{5B50}", 'email' => 'kakuu@example.org', 'track' => '150h', 'status' => 'In Sensei', 'state' => 'enrolled', 'current' => '1', 'start' => '2026-09-01', 'hours' => '3', 'answers' => array( 'Slack Name' => 'q-stored' ) ), array( 'students' => 'recSTU0000000074B', 'reports' => 'recREP0000000074C' ) );
rf_on_site( true );
unset( $GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] );
rf_site_page( $rf_pq );
rf_pp_queries();
// Drawn once already, so what a drawing reads once a request for good is read: the counts compare.
$rf_page_unstamped = rf_site_page( $rf_pq );
$rf_unstamped      = rf_pp_queries();
$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] = $rf_pp_steps;
$rf_page_stamped   = rf_site_page( $rf_pq );
ck( 'in site mode a drawing is the same, and queries the enrollments\' store as often, with the switch stamped as with none',
	array( $rf_page_stamped === $rf_page_unstamped, false !== strpos( report_control( $rf_page_stamped, $rf_k_slack ), 'value="q-stored"' ), rf_pp_queries() === $rf_unstamped ),
	array( true, true, true ) );
unset( $GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] );
// Site mode again, as the checks below take it.
rf_on_site( true );

echo "\n=== An untouched save of a form as the fill left it writes nothing (People R2) ===\n";

// A fourth team whose name holds a comma, as a team's name may.
update_option( WPCPM_Mentors_Sync::OPT_LOOKUPS, array( 'v' => WPCPM_Mentors_Sync::LOOKUPS_VERSION, 'teams' => array( 'recTEAMPOLYGLOTS1' => 'Polyglots', 'recTEAMTRAINING01' => 'Training', 'recTEAMDOCS000001' => 'Documentation', 'recTEAMCOMMA00001' => 'Docs, Handbook' ) ) );
$rf_k_grade  = WPCPM_Student_Report_Form::key( 'Open source basics and WordPress - final grade' );
$rf_pk       = 71;
$rf_pk_key   = 'enrFILLEDFORM0001';
$rf_pk_fill  = array( 'Personal Website URL' => 'example.com', 'Main Contribution Team' => 'Training, Docs, Handbook, Polyglots', 'Contribution Project Summary' => "Line one.\nLine two.", 'Open source basics and WordPress - final grade' => '0', 'Slack Name' => 'k' );
$rf_pk_post  = rf_enrollment( $rf_pk_key, $rf_pk, array( 'name' => 'Student K', 'email' => 'student.k@example.edu', 'track' => '150h', 'status' => 'In Sensei', 'state' => 'enrolled', 'current' => '1', 'start' => '2026-09-01', 'hours' => '12.5', 'answers' => $rf_pk_fill ) );
$rf_page     = rf_site_page( $rf_pk );
ck( 'the fill\'s teams in Airtable\'s order, one name holding a comma, are drawn ticked by name',
	array( $rf_team_box( $rf_page, 'recTEAMPOLYGLOTS1' ), $rf_team_box( $rf_page, 'recTEAMTRAINING01' ), $rf_team_box( $rf_page, 'recTEAMCOMMA00001' ), $rf_team_box( $rf_page, 'recTEAMDOCS000001' ), substr_count( $rf_page, 'type="checkbox" name="report[' . $rf_k_team . '][]"' ) ),
	array( true, true, true, false, 4 ) );
$rf_was = serialize( $GLOBALS['pmeta'][ $rf_pk_post ] );
$GLOBALS['umeta'][ $rf_pk ][ WPCPM_Student_Activity::META_REPORT ] = 1;
// As the browser posts the form drawn: the link as shown, the teams ticked, the text with the line break a browser
// sends, the grade of 0; and the hours from the box, as shown.
rf_site_post( $rf_pk, array( $rf_k_web => 'example.com', $rf_k_team => array( 'recTEAMPOLYGLOTS1', 'recTEAMTRAINING01', 'recTEAMCOMMA00001', '' ), $rf_k_summ => "Line one.\r\nLine two.", $rf_k_grade => '0', $rf_k_slack => 'k' ) );
rf_site_post( $rf_pk, array( $rf_k_hours => '12.5' ), 'hours' );
ck( 'an untouched save of the form and of the hours box: no row, no stamp, no action, and the enrollment byte for byte',
	array( count( rf_rows( $rf_pk_key ) ), $GLOBALS['umeta'][ $rf_pk ][ WPCPM_Student_Activity::META_REPORT ], $GLOBALS['fired'], serialize( $GLOBALS['pmeta'][ $rf_pk_post ] ) === $rf_was ),
	array( 0, 1, array(), true ) );
rf_site_post( $rf_pk, array( $rf_k_web => 'example.org', $rf_k_team => array( 'recTEAMPOLYGLOTS1', 'recTEAMTRAINING01', '' ) ) );
ck( 'a real change is written as the form cleans it, and the teams as the list orders them',
	array( WPCPM_Enrollments::get( $rf_pk_post )['answers']['Personal Website URL'], WPCPM_Enrollments::get( $rf_pk_post )['answers']['Main Contribution Team'], count( rf_rows( $rf_pk_key ) ) ),
	array( 'https://example.org', 'Polyglots, Training', 1 ) );

echo "\n=== A stored choice the list no longer has stays selected until the student picks another (People R2) ===\n";

// The Designer Track asks for a tool from a list kept by hand; the fill kept a choice the list no longer has.
$rf_tool     = 'Practical: Local WordPress Environment for Design Testing - Tool used';
$rf_k_tool   = WPCPM_Student_Report_Form::key( $rf_tool );
$rf_old_tool = 'Local by Flywheel (old name) & <co>';
$rf_pl       = 72;
$rf_pl_key   = 'enrDESIGNTRACK001';
$rf_pl_post  = rf_enrollment( $rf_pl_key, $rf_pl, array( 'name' => 'Student L', 'email' => 'student.l@example.edu', 'track' => 'design', 'status' => 'Designer Track', 'state' => 'enrolled', 'current' => '1', 'start' => '2026-09-01', 'hours' => '3', 'answers' => array( $rf_tool => $rf_old_tool ) ) );
$rf_page     = rf_site_page( $rf_pl );
ck( 'the stored choice is drawn as an option of its own, selected, under its stored text, escaped',
	array( false !== strpos( $rf_page, '<option value="' . esc_attr( $rf_old_tool ) . '" selected=\'selected\'>' . esc_html( $rf_old_tool ) . '</option>' ), strpos( $rf_page, '<co>' ) ),
	array( true, false ) );
$rf_was = serialize( $GLOBALS['pmeta'][ $rf_pl_post ] );
rf_site_post( $rf_pl, array( $rf_k_tool => $rf_old_tool ) );
ck( 'an untouched save keeps it: report-saved, no row, the enrollment byte for byte',
	array( rf_site_status( $rf_pl ), count( rf_rows( $rf_pl_key ) ), serialize( $GLOBALS['pmeta'][ $rf_pl_post ] ) === $rf_was ),
	array( 'report-saved', 0, true ) );
rf_site_post( $rf_pl, array( $rf_k_tool => 'Something typed by hand' ) );
ck( 'a value that is neither a choice of the list nor the stored text is refused, as today, and the answer stays',
	array( rf_site_status( $rf_pl ), WPCPM_Enrollments::get( $rf_pl_post )['answers'][ $rf_tool ] ?? null ),
	array( 'report-rejected', $rf_old_tool ) );
rf_site_post( $rf_pl, array( $rf_k_tool => 'DevKinsta' ) );
$rf_page = rf_site_page( $rf_pl );
ck( 'another choice picked replaces it, and the old choice is drawn no more',
	array( WPCPM_Enrollments::get( $rf_pl_post )['answers'][ $rf_tool ] ?? null, strpos( $rf_page, 'Local by Flywheel' ) ),
	array( 'DevKinsta', false ) );

echo "\n=== The form's refusal is drawn as the hours box's is, and the empty team list says nothing of Airtable (People R2) ===\n";

$rf_token = WPCPM_Lock::take( WPCPM_Enrollments::lock_name( $rf_pk ), 30 );
rf_site_post( $rf_pk, array( $rf_k_slack => 'k-locked' ) );
WPCPM_Lock::release( WPCPM_Enrollments::lock_name( $rf_pk ), $rf_token );
$rf_page = rf_site_page( $rf_pk );
ck( 'the site\'s refusal over the form carries the hours box\'s alert class, in the error tone, as an alert',
	false !== strpos( $rf_page, '<p class="wpcpm-hours__message wpcpm-calls__message wpcpm-calls__message--error is-error" role="alert" tabindex="-1" data-wpcpm-card-message>' . $rf_refused . '</p>' ),
	true );
$rf_teams_were = get_option( WPCPM_Mentors_Sync::OPT_LOOKUPS );
delete_option( WPCPM_Mentors_Sync::OPT_LOOKUPS );
$rf_page = rf_site_page( $rf_pk );
update_option( WPCPM_Mentors_Sync::OPT_LOOKUPS, $rf_teams_were );
ck( 'with no team list in site mode the team question says the list is not available yet, and names no Airtable',
	array( false !== strpos( $rf_page, '>The list of teams is not available yet.</span>' ), strpos( $rf_page, 'read from Airtable' ) ),
	array( true, false ) );

// A plain refusal kept for one drawing stays plain when the freeze starts before the page is opened again.
$rf_token = WPCPM_Lock::take( WPCPM_Enrollments::lock_name( $rf_ph ), 30 );
rf_site_post( $rf_ph, array( $rf_k_slack => 'h-plain' ) );
WPCPM_Lock::release( WPCPM_Enrollments::lock_name( $rf_ph ), $rf_token );
$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => 1798416300, 'until' => 2145578400, 'by' => 3, 'moved' => 0 );
$rf_pages = array( rf_site_page( $rf_ph ), rf_site_page( $rf_ph ) );
unset( $GLOBALS['opts']['wpcpm_people_freeze'] );
ck( 'a refusal of the site\'s, then the freeze: the first drawing shows the typing and lets it go; the second shows what is stored',
	array( false !== strpos( report_control( $rf_pages[0], $rf_k_slack ), 'value="h-plain"' ), false !== strpos( report_control( $rf_pages[1], $rf_k_slack ), 'value="h-typed"' ) ),
	array( true, true ) );

echo "\n=== The route draws the enrollment its key names, and the card opens an earlier track read-only (People R2) ===\n";

if ( ! class_exists( 'WP_REST_Response' ) ) {
	/** Core's answer of a route, as far as the report route builds one. */
	class WP_REST_Response {
		public $data;
		public $status;
		public function __construct( $data = null, $status = 200 ) {
			$this->data   = $data;
			$this->status = $status;
		}
		public function get_data() {
			return $this->data;
		}
	}
}
// The Institutions module's three classes as the route asks them, declared here and not above, so every check before
// this one ran with the module not loaded, as it did before: the claim passes or refuses as the suite says, and a
// member's school is the suite's map.
if ( ! class_exists( 'WPCPM_Institution_Policy' ) ) {
	class WPCPM_Institution_Policy {
		const ACT_VIEW_REPORT = 'view_report';
	}
}
if ( ! class_exists( 'WPCPM_Institution_Roster' ) ) {
	class WPCPM_Institution_Roster {
		public static function claim( $record, $action, $type = 'student', $user = null ) {
			$GLOBALS['rf_claims'][] = $record;
			return empty( $GLOBALS['rf_claim_passes'] ) ? new WP_Error( 'wpcpm_institution_refused', 'refused' ) : array( 'record' => array(), 'decision' => array() );
		}
	}
}
if ( ! class_exists( 'WPCPM_Institution_Members' ) ) {
	class WPCPM_Institution_Members {
		public static function institution_of( $user = null ) {
			$id = null === $user ? get_current_user_id() : ( $user instanceof WP_User ? $user->ID : (int) $user );
			return $GLOBALS['rf_member_of'][ (int) $id ] ?? '';
		}
	}
}
require_once __DIR__ . '/../includes/class-wpcpm-ui.php';
if ( ! function_exists( 'get_avatar_url' ) ) {
	// Core's, for the portrait of a student whose record names no WordPress.org username.
	function get_avatar_url( $id_or_email, $args = array() ) {
		return 'https://example.test/avatar.png';
	}
}
if ( ! function_exists( 'date_i18n' ) ) {
	// Core's, in English, for the dates in the programs list.
	function date_i18n( $format, $timestamp = false, $gmt = false ) {
		return gmdate( '' !== (string) $format ? (string) $format : 'F j, Y', false === $timestamp ? time() : (int) $timestamp );
	}
}

/** A mentor record as the fill leaves one: its key, its state, the account its author. */
function rf_mentor_record( $key, $author, $state ) {
	$GLOBALS['posts_next_id'] = ( $GLOBALS['posts_next_id'] ?? 500 ) + 1;
	$post                     = new WP_Post();
	$post->ID                 = $GLOBALS['posts_next_id'];
	$post->post_type          = WPCPM_Mentor_Records::POST_TYPE;
	$post->post_status        = 'private';
	$post->post_title         = $key;
	$post->post_author        = (string) (int) $author;
	$GLOBALS['posts'][ $post->ID ] = $post;
	$GLOBALS['pmeta'][ $post->ID ][ WPCPM_Mentor_Records::META_KEY ]   = array( $key );
	$GLOBALS['pmeta'][ $post->ID ][ WPCPM_Mentor_Records::META_STATE ] = array( $state );
	$GLOBALS['pmeta'][ $post->ID ][ WPCPM_Mentor_Records::META_NAME ]  = array( 'Mentor M' );
	return $post->ID;
}

/** The first question a track's form asks that a student types a line into, its column name. */
function rf_text_column( $track ) {
	foreach ( WPCPM_Student_Report_Form::fields( $track ) as $name => $spec ) {
		if ( 'text' === ( $spec['type'] ?? 'text' ) && empty( $spec['read_only'] ) && 'hours' !== ( $spec['group'] ?? '' ) ) {
			return $name;
		}
	}
	return '';
}

/** The card's profile or programs block, drawn for a student or an Administrator. */
function rf_profile_of( $sid, $as = 0, $block = 'render_program', $program = null ) {
	if ( ! method_exists( 'WPCPM_Students_Dashboard', $block ) ) {
		return '';
	}
	rf_new_request();
	$GLOBALS['uid']  = $as ? $as : $sid;
	$GLOBALS['caps'] = (bool) $as;
	$method          = new ReflectionMethod( 'WPCPM_Students_Dashboard', $block );
	if ( PHP_VERSION_ID < 80100 ) {
		$method->setAccessible( true );
	}
	ob_start();
	$method->invoke( null, null === $program ? WPCPM_Students_Sync::get_program( $sid ) : $program, new WPCPM_Test_Card_Student( $sid ) );
	$html            = (string) ob_get_clean();
	$GLOBALS['uid']  = 0;
	$GLOBALS['caps'] = false;
	return $html;
}

/** The list that leads My programs, using the same reader as the profile. */
function rf_programs_of( $sid, $as = 0, $program = null ) {
	return rf_profile_of( $sid, $as, 'render_programs', $program );
}

/** The route, as an account asks it: the permission, the audience and the body drawn. */
function rf_route( $record, $as, $manager = false ) {
	rf_new_request();
	$GLOBALS['uid']  = $as;
	$GLOBALS['caps'] = $manager;
	$allowed         = WPCPM_Student_Report_Form::rest_permission( array( 'record' => $record ) );
	$audience        = WPCPM_Student_Report_Form::audience_for( $record );
	$html            = '';
	if ( $allowed ) {
		$response = WPCPM_Student_Report_Form::rest_report( array( 'record' => $record ) );
		$html     = (string) ( $response->get_data()['html'] ?? '' );
	}
	$GLOBALS['uid']  = 0;
	$GLOBALS['caps'] = false;
	return array( 'allowed' => $allowed, 'audience' => $audience, 'html' => $html );
}

// Student E (account 81) holds three enrollments: the current one on the 150-hour track, one dropped out of the 50-hour
// track, and one graduated from the Developer Track, whose key is the Students Reports ID it was imported from and
// whose mentor was mentor M (account 85). Each holds its own answer to its own track's first line.
$rf_e       = 81;
$rf_e_cur   = 'enrEARLIERCUR0081';
$rf_e_drp   = 'enrEARLIERDRP0081';
$rf_e_grd   = 'recREPa000000000A';
$rf_mkey    = 'mntSITE00000000M1';
$rf_m       = 85;
$rf_e_name  = "\u{67B6}\u{7A7A} \u{82B1}\u{5B50}";
$rf_col_cur = rf_text_column( '150h' );
$rf_col_drp = rf_text_column( '50h' );
$rf_col_grd = rf_text_column( 'dev' );
$rf_e_cur_post = rf_enrollment( $rf_e_cur, $rf_e, array( 'name' => $rf_e_name, 'email' => 'kakuu.hanako@example.org', 'track' => '150h', 'status' => WPCPM_Program::STATUS_150H, 'state' => 'enrolled', 'current' => '1', 'start' => '2026-09-01', 'hours' => '5', 'answers' => array( $rf_col_cur => 'cur-answer' ) ) );
$rf_e_drp_post = rf_enrollment( $rf_e_drp, $rf_e, array( 'name' => $rf_e_name, 'email' => 'kakuu.hanako@example.org', 'track' => '50h', 'status' => WPCPM_Program::STATUS_50H, 'state' => 'dropped_out', 'start' => '2026-02-01', 'end' => '2026-04-30', 'hours' => '7', 'answers' => array( $rf_col_drp => 'drop-answer' ) ) );
$rf_e_grd_post = rf_enrollment( $rf_e_grd, $rf_e, array( 'name' => $rf_e_name, 'email' => 'kakuu.hanako@example.org', 'track' => 'dev', 'status' => WPCPM_Program::STATUS_DEV, 'state' => 'graduated', 'start' => '2025-09-01', 'end' => '2026-01-31', 'hours' => '40', 'mentor' => $rf_mkey, 'institution' => 'recINSTSCHOOLA001', 'answers' => array( $rf_col_grd => 'grad-answer' ) ), array( 'reports' => $rf_e_grd ) );
$rf_m_post     = rf_mentor_record( $rf_mkey, $rf_m, WPCPM_Mentor_Records::ACTIVE );

ck( 'the three tracks each ask a line of their own, and the Developer Track a question the 150-hour track does not',
	array( '' !== $rf_col_cur && '' !== $rf_col_drp && '' !== $rf_col_grd, array() !== array_diff_key( WPCPM_Student_Report_Form::fields( 'dev' ), WPCPM_Student_Report_Form::fields( '150h' ) ) ),
	array( true, true ) );
$rf_dev_only = (string) ( array_values( array_diff_key( WPCPM_Student_Report_Form::fields( 'dev' ), WPCPM_Student_Report_Form::fields( '150h' ) ) )[0]['label'] ?? '' );

// Off: the card's profile and the route as the copies have them, whatever the record holds. The copies name the
// graduated track's Students Reports row, as a sync wrote it.
$GLOBALS['umeta'][ $rf_e ][ WPCPM_Students_Sync::META_PROGRAM ] = array( 'record_id' => $rf_e_grd, 'program' => WPCPM_Program::STATUS_DEV, 'username' => 'kakuuhanako', 'start' => '2025-09-01', 'end' => '2026-01-31' );
rf_on_site( false );
$rf_off_profile = rf_profile_of( $rf_e );
ck( 'off, a student with three enrollments: no shown key, the personal profile has no Program or Internship duration rows and is the same for an Administrator',
	array( WPCPM_Student_Report_Form::shown_key( $rf_e ), substr_count( $rf_off_profile, '<th scope="row">' ), strpos( $rf_off_profile, 'Internship duration' ), strpos( $rf_off_profile, '<span class="wpcpm-student__label">Program</span>' ), rf_profile_of( $rf_e, 7 ) === $rf_off_profile ),
	array( '', 8, false, false, true ) );
$_GET = array( 'wpcpm_enrollment' => $rf_e_drp );
ck( 'off, with an earlier key in the address: shown_key stays empty and the personal profile is unchanged',
	array( WPCPM_Student_Report_Form::shown_key( $rf_e ), rf_profile_of( $rf_e ) === $rf_off_profile ), array( '', true ) );
$_GET = array();

rf_on_site( true );

echo "\n--- shown_key(): the key asked in the address, only when it is one of the student's own ---\n";

ck( 'with nothing asked, shown_key() is enrollment_key(), the current one',
	array( WPCPM_Student_Report_Form::enrollment_key( $rf_e ), WPCPM_Student_Report_Form::shown_key( $rf_e ) ),
	array( $rf_e_cur, $rf_e_cur ) );
$rf_shown = static function ( $asked, $where = 'get' ) use ( $rf_e ) {
	$_GET  = 'get' === $where ? array( 'wpcpm_enrollment' => $asked ) : array();
	$_POST = 'post' === $where ? array( 'wpcpm_enrollment' => $asked ) : array();
	$out   = array( WPCPM_Student_Report_Form::shown_key( $rf_e ), WPCPM_Student_Report_Form::enrollment_key( $rf_e ) );
	$_GET  = array();
	$_POST = array();
	return $out;
};
ck( 'an earlier enrollment of the student\'s own asked, padded or not: shown; enrollment_key() stays the server\'s choice',
	array( $rf_shown( $rf_e_drp ), $rf_shown( " {$rf_e_grd}\n" ) ),
	array( array( $rf_e_drp, $rf_e_cur ), array( $rf_e_grd, $rf_e_cur ) ) );
ck( 'another student\'s enrollment, a mentor key, no key at all or a key no enrollment holds: the drawn one',
	array( $rf_shown( $rf_pa_key )[0], $rf_shown( $rf_mkey )[0], $rf_shown( 'not a key' )[0], $rf_shown( 'enrNOSUCHENROLL01' )[0], $rf_shown( array( $rf_e_drp ) )[0] ),
	array_fill( 0, 5, $rf_e_cur ) );
ck( 'the key in the posted fields alone opens nothing', $rf_shown( $rf_e_drp, 'post' )[0], $rf_e_cur );

echo "\n--- The card draws an opened earlier enrollment read-only for everybody ---\n";

$rf_drawn_as = static function ( $asked, $as = 0, $where = 'get' ) use ( $rf_e ) {
	$_GET  = 'get' === $where && '' !== $asked ? array( 'wpcpm_enrollment' => $asked ) : array();
	$_POST = 'post' === $where ? array( 'wpcpm_enrollment' => $asked ) : array();
	$page  = rf_site_page( $rf_e, $as );
	$_GET  = array();
	$_POST = array();
	return $page;
};
$rf_cur_page = $rf_drawn_as( '' );
ck( 'the current enrollment, as before: the form, Save, the hours box, its own answer',
	array( substr_count( $rf_cur_page, '<form' ) >= 2, false !== strpos( $rf_cur_page, 'Save my report' ), false !== strpos( rf_box_of( $rf_cur_page ), 'Save hours' ), false !== strpos( $rf_cur_page, 'cur-answer' ) ),
	array( true, true, true, true ) );
foreach ( array( 'the student' => 0, 'an Administrator' => 7 ) as $rf_who => $rf_as ) {
	$rf_old_page = $rf_drawn_as( $rf_e_drp, $rf_as );
	ck( "the dropped one opened, by {$rf_who}: no form, no Save, no hours box, no file input; its own answer and its own hours, read-only, and the disclosure open",
		array( strpos( $rf_old_page, '<form' ), strpos( $rf_old_page, 'Save my report' ), rf_box_of( $rf_old_page ), strpos( $rf_old_page, 'type="file"' ), false !== strpos( $rf_old_page, 'drop-answer' ), strpos( $rf_old_page, 'cur-answer' ), false !== strpos( $rf_old_page, '<span class="wpcpm-field__value">7</span>' ), false !== strpos( $rf_old_page, '<details class="wpcpm-report__disclosure" open>' ) ),
		array( false, false, '<div id="hours-box"></div>', false, true, false, true, true ) );
}
$rf_grd_page = $rf_drawn_as( $rf_e_grd );
ck( 'the graduated one opened: its own track\'s questions, its own answer, no form',
	array( false !== strpos( $rf_grd_page, esc_html( $rf_dev_only ) ), false !== strpos( $rf_grd_page, 'grad-answer' ), strpos( $rf_grd_page, '<form' ) ),
	array( true, true, false ) );
ck( 'another student\'s key asked draws the student\'s own current enrollment, as a form',
	array( false !== strpos( $rf_drawn_as( $rf_pa_key ), 'cur-answer' ), false !== strpos( $rf_drawn_as( $rf_pa_key ), 'Save my report' ) ),
	array( true, true ) );
ck( 'an earlier key in the posted fields alone draws the current one, as a form',
	array( false !== strpos( $rf_drawn_as( $rf_e_drp, 0, 'post' ), 'cur-answer' ), false !== strpos( $rf_drawn_as( $rf_e_drp, 0, 'post' ), 'Save my report' ) ),
	array( true, true ) );

echo "\n--- No handler reads the asked key ---\n";

$rf_k_cur  = WPCPM_Student_Report_Form::key( $rf_col_cur );
$rf_before = array( serialize( $GLOBALS['pmeta'][ $rf_e_drp_post ] ), serialize( $GLOBALS['pmeta'][ $rf_e_grd_post ] ) );
$_GET      = array( 'wpcpm_enrollment' => $rf_e_drp );
$rf_went   = rf_site_post( $rf_e, array( $rf_k_cur => 'cur-saved' ), '', array( 'wpcpm_enrollment' => $rf_e_drp ) );
$rf_status = rf_site_status( $rf_e );
$_GET      = array( 'wpcpm_enrollment' => $rf_e_drp );
rf_site_post( $rf_e, array( $rf_k_hours => '9' ), 'hours', array( 'wpcpm_enrollment' => $rf_e_drp ) );
$_GET      = array();
ck( 'a save and an hours save as the student, the earlier key in the address and in the posted fields: each writes the current enrollment, and the earlier two are byte for byte as they were',
	array( $rf_status, WPCPM_Enrollments::get( $rf_e_cur_post )['answers'][ $rf_col_cur ] ?? null, WPCPM_Enrollments::get( $rf_e_cur_post )['hours'], array( serialize( $GLOBALS['pmeta'][ $rf_e_drp_post ] ), serialize( $GLOBALS['pmeta'][ $rf_e_grd_post ] ) ) === $rf_before ),
	array( 'report-saved', 'cur-saved', '9', true ) );

// A refused save's typing is drawn only on the enrollment it was typed for.
$rf_token = WPCPM_Lock::take( WPCPM_Enrollments::lock_name( $rf_e ), 30 );
rf_site_post( $rf_e, array( $rf_k_cur => 'cur-kept-typing' ) );
WPCPM_Lock::release( WPCPM_Enrollments::lock_name( $rf_e ), $rf_token );
$rf_kept_pages = array( $rf_drawn_as( $rf_e_drp ), $rf_drawn_as( '' ) );
ck( 'typing kept after a refused save: never drawn on an opened earlier enrollment, which leaves it for the current one\'s next drawing',
	array( strpos( $rf_kept_pages[0], 'cur-kept-typing' ), strpos( $rf_kept_pages[0], $rf_refused ), false !== strpos( report_control( $rf_kept_pages[1], $rf_k_cur ), 'value="cur-kept-typing"' ) ),
	array( false, false, true ) );

/**
 * A function's body in a class's source: from its declaration to the closing brace at its indent.
 *
 * @param string $source The file.
 * @param string $name   The function's name.
 * @return string '' when the file holds no such function.
 */
function rf_body_of( $source, $name ) {
	if ( ! preg_match( '/\n\t(?:public |private |protected )?(?:static )?function ' . preg_quote( $name, '/' ) . '\(/', $source, $m, PREG_OFFSET_CAPTURE ) ) {
		return '';
	}
	$from = $m[0][1];
	$to   = strpos( $source, "\n\t}\n", $from );
	return substr( $source, $from, false === $to ? null : $to - $from );
}
$rf_source  = (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-student-report-form.php' );
$rf_reached = array();
$rf_queue   = array( 'handle_save', 'handle_image_remove' );
while ( $rf_queue ) {
	$rf_fn = array_shift( $rf_queue );
	if ( isset( $rf_reached[ $rf_fn ] ) ) {
		continue;
	}
	$rf_reached[ $rf_fn ] = rf_body_of( $rf_source, $rf_fn );
	preg_match_all( '/self::([a-z_]+)\(/', $rf_reached[ $rf_fn ], $rf_calls );
	foreach ( $rf_calls[1] as $rf_call ) {
		$rf_queue[] = $rf_call;
	}
}
ck( 'the source: the two handlers and every function of the class they call name neither shown_key() nor the asked key',
	array(
		count( $rf_reached ) > 10,
		isset( $rf_reached['record_of'], $rf_reached['save_on_site'], $rf_reached['remove_on_site'], $rf_reached['track_of'] ),
		array_keys( array_filter( $rf_reached, static function ( $body ) { return false !== strpos( $body, 'shown_key(' ) || false !== strpos( $body, 'shown_of(' ) || false !== strpos( $body, 'wpcpm_enrollment' ) || false !== strpos( $body, 'ARG_ENROLLMENT' ); } ) ),
		false !== strpos( $rf_source, 'public static function shown_key(' ),
	),
	array( true, true, array(), true ) );

echo "\n--- My program and hours box on the shared parts, and legacy pins ---\n";

$rf_program_blocks = static function () use ( $rf_e ) {
	return rf_programs_of( $rf_e ) . rf_profile_of( $rf_e, 0, 'render_links' ) . rf_profile_of( $rf_e );
};
$rf_hours_only = static function () use ( $rf_e ) {
	$no_course = WPCPM_Students_Sync::get_program( $rf_e );
	$no_course['status']  = 'Paused';
	$no_course['program'] = 'Paused';
	return rf_profile_of( $rf_e, 0, 'render_links', $no_course );
};
$rf_hours_readonly = static function () use ( $rf_e ) {
	rf_new_request();
	$GLOBALS['uid']  = 999;
	$GLOBALS['caps'] = false;
	ob_start();
	WPCPM_Student_Report_Form::render_hours( new WPCPM_Test_Card_Student( $rf_e ), WPCPM_Students_Sync::get_program( $rf_e ) );
	$html = (string) ob_get_clean();
	$GLOBALS['uid']  = 0;
	$GLOBALS['caps'] = false;
	return $html;
};
$rf_hours_refused = static function () use ( $rf_e, $rf_k_hours ) {
	rf_site_post( $rf_e, array( $rf_k_hours => 'not-a-number' ), 'hours' );
	return rf_box_of( rf_site_page( $rf_e ) );
};
$rf_preview_html = static function () {
	ob_start();
	WPCPM_Student_Report_Form::render_preview( WPCPM_Student_Report_Form::fields( '150h' ), WPCPM_Program::course_url( WPCPM_Program::STATUS_150H ) );
	return (string) ob_get_clean();
};

WPCPM_UI::set_live( array( 'administrator', 'institution' ) );
$rf_legacy_program  = $rf_program_blocks();
$rf_legacy_hours    = $rf_hours_only();
$rf_legacy_readonly = $rf_hours_readonly();
$rf_legacy_refused  = $rf_hours_refused();
$rf_legacy_preview  = $rf_preview_html();

ck( 'My program blocks legacy bytes match base', md5( rf_without_total_line( $rf_legacy_program ) ), '4785a4e8453e73e83432dddbcd30356e' );
ck( 'My hours legacy bytes match base', md5( rf_without_total_line( $rf_legacy_hours ) ), '3a9c9bbf6c8e2fa4b18979d3f4b16ee0' );
ck( 'read-only hours legacy bytes match base', md5( $rf_legacy_readonly ), '161736e11ee8a767a5597a921fef8e68' );
ck( 'refused hours legacy bytes match base', md5( rf_without_total_line( $rf_legacy_refused ) ), 'a629df90d0d19e75a4eb95e9bef44882' );

WPCPM_UI::enter( 'report-cards' );
try {
	ck( 'My program report-cards surface off keeps legacy bytes', $rf_program_blocks(), $rf_legacy_program );
	ck( 'My hours report-cards surface off keeps legacy bytes', $rf_hours_only(), $rf_legacy_hours );
} finally {
	WPCPM_UI::leave();
}

WPCPM_UI::set_live( array( 'report-cards', 'institution', 'administrator' ) );
try {
	ck( 'My program with no surface named keeps legacy bytes', $rf_program_blocks(), $rf_legacy_program );
	ck( 'Track Builder preview with no surface named keeps legacy bytes', $rf_preview_html(), $rf_legacy_preview );

	foreach ( array( 'institution', 'administrator' ) as $rf_other_surface ) {
		WPCPM_UI::enter( $rf_other_surface );
		try {
			ck( 'My program on ' . $rf_other_surface . ' surface keeps legacy bytes', $rf_program_blocks(), $rf_legacy_program );
			ck( 'Track Builder preview on ' . $rf_other_surface . ' surface keeps legacy bytes', $rf_preview_html(), $rf_legacy_preview );
		} finally {
			WPCPM_UI::leave();
		}
	}

	WPCPM_UI::enter( 'report-cards' );
	try {
		$rf_parts_program = $rf_program_blocks();
		$rf_parts_list    = rf_programs_of( $rf_e );
		$rf_parts_course  = rf_profile_of( $rf_e, 0, 'render_links' );
		$rf_parts_profile = rf_profile_of( $rf_e );
		$rf_parts_hours   = $rf_hours_only();
		$rf_parts_ro      = $rf_hours_readonly();
		$rf_parts_refused = $rf_hours_refused();

		ck( 'My program parts branch: blocks use shared block wrapper and h3 headings, stay open, keep list course profile order, omit Earlier tracks',
			array(
				substr_count( $rf_parts_program, '<section class="wpcpm-ui-block' ),
				substr_count( $rf_parts_program, '<h3 class="wpcpm-ui-h">' ),
				false === strpos( $rf_parts_program, 'wpcpm-student__section' ),
				false === strpos( $rf_parts_program, 'wpcpm-student__heading' ),
				false === strpos( $rf_parts_program, '<details' ),
				strpos( $rf_parts_program, 'My programs' ) < strpos( $rf_parts_program, 'My course' ) && strpos( $rf_parts_program, 'My course' ) < strpos( $rf_parts_program, 'My profile' ),
				false === strpos( $rf_parts_program, 'Earlier tracks' ),
			),
			array( 3, 3, true, true, true, true, true ) );

		ck( 'My programs list parts branch: three shared rows in order, current without Open, quiet Open buttons, each date kept whole separately',
			array(
				false !== strpos( $rf_parts_list, '<ul class="wpcpm-ui-list wpcpm-ui-list--under">' ),
				substr_count( $rf_parts_list, 'wpcpm-ui-list__row' ),
				substr_count( $rf_parts_list, 'aria-current="true"' ),
				substr_count( $rf_parts_list, 'wpcpm-btn--quiet' ),
				false !== strpos( $rf_parts_list, '<span class="wpcpm-ui-whole">' . esc_html( date_i18n( get_option( 'date_format' ), strtotime( '2026-02-01' ) ) ) . '</span> to <span class="wpcpm-ui-whole">' . esc_html( date_i18n( get_option( 'date_format' ), strtotime( '2026-04-30' ) ) ) . '</span>' ),
				false === strpos( $rf_parts_list, 'wpcpm-student__programs' ),
			),
			array( true, 3, 1, 2, true, true ) );

		ck( 'My course parts branch: primary Open your course button and hours form with shared field and secondary Save hours button',
			array(
				false !== strpos( $rf_parts_course, '<h3 class="wpcpm-ui-h">My course</h3>' ),
				false !== strpos( $rf_parts_course, 'class="wpcpm-btn" href="' ),
				false !== strpos( $rf_parts_course, 'target="_blank">Open your course</a>' ),
				false !== strpos( $rf_parts_course, '<div class="wpcpm-ui-field">' ),
				false !== strpos( $rf_parts_course, 'wpcpm-ui-field__control wpcpm-ui-field__control--number' ),
				false !== strpos( $rf_parts_course, 'class="wpcpm-btn wpcpm-btn--secondary">Save hours</button>' ),
				false === strpos( $rf_parts_course, 'wpcpm-button' ),
				false !== strpos( $rf_parts_course, 'name="action"' ) && false !== strpos( $rf_parts_course, 'name="student"' ) && false !== strpos( $rf_parts_course, 'name="wpcpm_from" value="hours"' ),
			),
			array( true, true, true, true, true, true, true, true ) );

		ck( 'My hours parts branch: shared heading and hours form with no course button',
			array(
				false !== strpos( $rf_parts_hours, '<h3 class="wpcpm-ui-h">My hours</h3>' ),
				false !== strpos( $rf_parts_hours, '<div class="wpcpm-ui-field">' ),
				false === strpos( $rf_parts_hours, 'Open your course' ),
			),
			array( true, true, true ) );

		ck( 'read-only hours parts branch: disabled shared field and no Save hours button',
			array(
				false !== strpos( $rf_parts_ro, '<div class="wpcpm-ui-field">' ),
				false !== strpos( $rf_parts_ro, ' disabled' ),
				false === strpos( $rf_parts_ro, 'Save hours' ),
			),
			array( true, true, true ) );

		ck( 'refused hours parts branch: uses shared field and keeps alert message id, text input with typed value, aria-invalid and message first in aria-describedby',
			array(
				false !== strpos( $rf_parts_refused, '<div class="wpcpm-ui-field">' ),
				false !== strpos( $rf_parts_refused, 'wpcpm-ui-field__control' ),
				false !== strpos( $rf_parts_refused, 'id="wpcpm-hours-message"' ),
				false !== strpos( $rf_parts_refused, 'type="text"' ),
				false !== strpos( $rf_parts_refused, 'value="not-a-number"' ),
				false !== strpos( $rf_parts_refused, 'aria-invalid="true"' ),
				1 === preg_match( '/aria-describedby="wpcpm-hours-message(?:\s+wpcpm-report-[a-z0-9-]+-hint)?"/', $rf_parts_refused ),
			),
			array( true, true, true, true, true, true, true ) );

		// The hours box's own attributes, read off its tag: the phone keyboard, the browser's range and the
		// descriptions a screen reader hears must be the old box's on the shared parts too.
		$rf_input_attrs = static function ( $html ) {
			$found = array();
			if ( preg_match( '/<input\b[^>]*\bname="report\[[^"]+\]"[^>]*>/', (string) $html, $tag ) ) {
				foreach ( array( 'type', 'step', 'min', 'max', 'inputmode', 'aria-describedby', 'aria-invalid', 'value' ) as $attr ) {
					$found[ $attr ] = preg_match( '/\s' . preg_quote( $attr, '/' ) . '="([^"]*)"/', $tag[0], $one ) ? $one[1] : null;
				}
			}
			return $found;
		};
		ck( 'hours box parts branch: keeps the old box\'s type, step, range, keyboard and descriptions',
			array( $rf_input_attrs( $rf_parts_hours ), $rf_input_attrs( $rf_parts_course ) ),
			array( $rf_input_attrs( $rf_legacy_hours ), $rf_input_attrs( $rf_legacy_hours ) ) );
		ck( 'refused hours box parts branch: keeps the old box\'s attributes, the message read first and then the hint',
			$rf_input_attrs( $rf_parts_refused ),
			$rf_input_attrs( $rf_legacy_refused ) );
		$rf_old_refused = $rf_input_attrs( $rf_legacy_refused );
		ck( 'hours box parts branch: the old box\'s attributes were read, so the comparisons above compare something',
			array(
				$rf_input_attrs( $rf_legacy_hours )['inputmode'],
				$rf_input_attrs( $rf_legacy_hours )['step'],
				$rf_input_attrs( $rf_legacy_hours )['min'],
				$rf_input_attrs( $rf_legacy_hours )['max'],
				1 === preg_match( '/^wpcpm-hours-message wpcpm-report-[a-z0-9]+-hint$/', (string) $rf_old_refused['aria-describedby'] ),
			),
			array( 'numeric', '1', '0', '10000', true ) );

		preg_match_all( '#>Open<span class="screen-reader-text"> ([^<]*)</span>#', $rf_parts_list, $rf_open_context );
		ck( 'My programs list parts branch: each Open names its program and dates to a screen reader',
			$rf_open_context[1],
			array(
				'WordPress Credits Program 50h, ' . date_i18n( get_option( 'date_format' ), strtotime( '2026-02-01' ) ) . ' to ' . date_i18n( get_option( 'date_format' ), strtotime( '2026-04-30' ) ),
				'Developer Track, ' . date_i18n( get_option( 'date_format' ), strtotime( '2025-09-01' ) ) . ' to ' . date_i18n( get_option( 'date_format' ), strtotime( '2026-01-31' ) ),
			) );

		$rf_long_identity = new WPCPM_Test_Card_Student( $rf_e );
		$rf_long_identity->display_name = 'Examplestudentwithaveryveryverylongnamex';
		$rf_id_method = new ReflectionMethod( 'WPCPM_Students_Dashboard', 'render_identity' );
		if ( PHP_VERSION_ID < 80100 ) {
			$rf_id_method->setAccessible( true );
		}
		ob_start();
		$rf_id_method->invoke( null, $rf_long_identity, WPCPM_Students_Sync::get_program( $rf_e ) );
		$rf_parts_identity = (string) ob_get_clean();
		ck( 'My profile identity parts branch: face at 56 and breakable long student name',
			array(
				false !== strpos( $rf_parts_identity, 'wpcpm-face--56' ),
				false !== strpos( $rf_parts_identity, '<p class="wpcpm-student__name">Examplestu<wbr>dentwithav<wbr>eryveryver<wbr>ylongnamex</p>' ),
			),
			array( true, true ) );

		ck( 'My profile parts branch: face at 56, key and value table with eight row headers and no icons',
			array(
				false !== strpos( $rf_parts_profile, '<h3 class="wpcpm-ui-h">My profile</h3>' ),
				false !== strpos( $rf_parts_profile, 'wpcpm-face--56' ),
				false !== strpos( $rf_parts_profile, '<table class="wpcpm-ui-table wpcpm-ui-table--keyvalue" role="table">' ),
				substr_count( $rf_parts_profile, '<th scope="row" role="rowheader" class="wpcpm-ui-cell--text">' ),
				false === strpos( $rf_parts_profile, 'wpcpm-student__table' ),
				false === strpos( $rf_parts_profile, '<svg' ),
			),
			array( true, true, true, 8, true, true ) );

		$rf_parts_empty_profile = rf_profile_of( 999, 0, 'render_program', array() );
		ck( 'My profile empty program parts branch: uses shared muted intro',
			array(
				false !== strpos( $rf_parts_empty_profile, '<p class="wpcpm-ui-intro wpcpm-ui-intro--muted">Your program details are not here yet. They appear here once you are enrolled.</p>' ),
				false === strpos( $rf_parts_empty_profile, 'wpcpm-dashboard__empty' ),
			),
			array( true, true ) );

		ob_start();
		$rf_field_method->invoke(
			null,
			'Example theme choice',
			array(
				'label'   => 'Example theme choice',
				'type'    => 'select',
				'options' => array( 'Block theme', 'Classic theme' ),
			),
			'Example retired option',
			true
		);
		$rf_stale_select = (string) ob_get_clean();
		ck(
			'stored select value no longer in its list stays selected on shared parts',
			false !== strpos( $rf_stale_select, '<option value="Example retired option" selected>Example retired option</option>' ),
			true
		);

		ob_start();
		$rf_field_method->invoke(
			null,
			'Main Contribution Team',
			array(
				'label' => 'Main contribution team',
				'type'  => 'team',
			),
			'Polyglots, Example Retired Team',
			true
		);
		$rf_stale_teams = (string) ob_get_clean();
		ck(
			'stored team names no longer in the list stay checked on shared parts',
			array(
				1 === preg_match( '/<input\b[^>]*\bvalue="Example Retired Team"[^>]*\bchecked(?=[ >])/', $rf_stale_teams ),
				1 === preg_match( '/<input\b[^>]*\bvalue="recTEAMPOLYGLOTS1"[^>]*\bchecked(?=[ >])/', $rf_stale_teams ),
				0 === preg_match( '/<input\b[^>]*\bvalue="recTEAMTRAINING01"[^>]*\bchecked(?=[ >])/', $rf_stale_teams ),
			),
			array( true, true, true )
		);

		ob_start();
		$rf_field_method->invoke(
			null,
			'Main Contribution Team',
			array(
				'label' => 'Main contribution team',
				'type'  => 'team',
			),
			'C++ Example, C# Example',
			true
		);
		$rf_colliding_teams = (string) ob_get_clean();
		$rf_team_doc        = new DOMDocument();
		@$rf_team_doc->loadHTML( '<?xml encoding="UTF-8">' . $rf_colliding_teams );
		$rf_team_ids    = array();
		$rf_team_by_val = array();
		$rf_labels_for  = array();
		foreach ( $rf_team_doc->getElementsByTagName( '*' ) as $rf_node ) {
			if ( $rf_node->hasAttribute( 'id' ) ) {
				$rf_team_ids[] = $rf_node->getAttribute( 'id' );
			}
			if ( 'label' === $rf_node->tagName && $rf_node->hasAttribute( 'for' ) ) {
				$rf_labels_for[ trim( $rf_node->textContent ) ] = $rf_node->getAttribute( 'for' );
			}
			if ( 'input' === $rf_node->tagName && 'checkbox' === $rf_node->getAttribute( 'type' ) ) {
				$rf_team_by_val[ $rf_node->getAttribute( 'value' ) ] = array(
					'id'      => $rf_node->getAttribute( 'id' ),
					'name'    => $rf_node->getAttribute( 'name' ),
					'checked' => $rf_node->hasAttribute( 'checked' ),
				);
			}
		}
		$rf_expected_team_name = 'report[' . WPCPM_Student_Report_Form::key( 'Main Contribution Team' ) . '][]';
		ck(
			'two stale team names that clean to the same id get distinct ids and keep their posted name and stored value',
			array(
				WPCPM_UI::choice_id( 'x', 'C++ Example' ) === WPCPM_UI::choice_id( 'x', 'C# Example' ),
				count( $rf_team_ids ) === count( array_unique( $rf_team_ids ) ),
				isset( $rf_team_by_val['C++ Example'], $rf_team_by_val['C# Example'] ),
				( $rf_team_by_val['C++ Example']['id'] ?? '' ) !== '' && ( $rf_team_by_val['C# Example']['id'] ?? '' ) !== '' && ( $rf_team_by_val['C++ Example']['id'] ?? '' ) !== ( $rf_team_by_val['C# Example']['id'] ?? '' ),
				( $rf_labels_for['C++ Example'] ?? null ) === ( $rf_team_by_val['C++ Example']['id'] ?? '' ),
				( $rf_labels_for['C# Example'] ?? null ) === ( $rf_team_by_val['C# Example']['id'] ?? '' ),
				array( $rf_team_by_val['C++ Example']['name'] ?? '', $rf_team_by_val['C++ Example']['checked'] ?? false ),
				array( $rf_team_by_val['C# Example']['name'] ?? '', $rf_team_by_val['C# Example']['checked'] ?? false ),
			),
			array( true, true, true, true, true, true, array( $rf_expected_team_name, true ), array( $rf_expected_team_name, true ) )
		);

		// Long-fixture cases for the layout harness.
		if ( function_exists( 'wpcpm_layout_keep' ) ) {
			$rf_long_user               = new WPCPM_Test_Card_Student( $rf_e );
			$rf_long_user->display_name = 'Examplestudentwithaveryveryverylongnamex';
			$rf_long_user->user_email   = 'averyveryveryverylongmailboxname1234@example.org';
			$rf_long_program            = array_merge(
				WPCPM_Students_Sync::get_program( $rf_e ),
				array(
					'email'          => 'averyveryveryverylongmailboxname1234@example.org',
					'username'       => 'Examplestudentwithaveryveryverylongnamex-example',
					'field_of_study' => 'Computer Science and Distributed Web Engineering at Example University',
					'tutor'          => 'Examplementorwithaveryveryverylongnamexy',
					'website'        => 'https://averyveryveryverylongsubdomainname.example.org/portfolio/student-work',
					'slack'          => '@Examplestudentwithaveryveryverylongnamex-example',
				)
			);
			$rf_draw_long = static function ( $block, $prog ) use ( $rf_long_user, $rf_e ) {
				rf_new_request();
				$GLOBALS['uid']  = $rf_e;
				$GLOBALS['caps'] = false;
				$method          = new ReflectionMethod( 'WPCPM_Students_Dashboard', $block );
				if ( PHP_VERSION_ID < 80100 ) {
					$method->setAccessible( true );
				}
				ob_start();
				$method->invoke( null, $prog, $rf_long_user );
				$out             = (string) ob_get_clean();
				$GLOBALS['uid']  = 0;
				$GLOBALS['caps'] = false;
				return $out;
			};
			$rf_long_view = '<div class="wpcpm-student__grid">' . $rf_draw_long( 'render_programs', $rf_long_program ) . '</div>'
				. '<div class="wpcpm-module wpcpm-module--course" id="wpcpm-module-course">' . $rf_draw_long( 'render_links', $rf_long_program ) . '</div>'
				. '<div class="wpcpm-student__grid">' . $rf_draw_long( 'render_program', $rf_long_program ) . '</div>';
			$rf_long_no_course            = $rf_long_program;
			$rf_long_no_course['status']  = 'Paused';
			$rf_long_no_course['program'] = 'Paused';
			wpcpm_layout_keep( 'Student My program: list, course with hours, and profile (long)', $rf_long_view, 'student' );
			wpcpm_layout_keep( 'Student My program: hours only, editable (long)', '<div class="wpcpm-module wpcpm-module--course" id="wpcpm-module-course">' . $rf_draw_long( 'render_links', $rf_long_no_course ) . '</div>', 'student' );
			wpcpm_layout_keep( 'Student My program: hours refused (long)', '<section class="wpcpm-ui-block">' . $rf_parts_refused . '</section>', 'student' );
			wpcpm_layout_keep( 'Student My program: profile empty notice (long)', '<div class="wpcpm-student__grid">' . $rf_draw_long( 'render_program', array() ) . '</div>', 'student' );
		}
	} finally {
		WPCPM_UI::leave();
	}
} finally {
	WPCPM_UI::set_live( array( 'administrator', 'institution' ) );
}

echo "\n--- My profile: the identity block and the key and value list ---\n";

$rf_kv = rf_profile_of( $rf_e );
// My profile as the card prints it, inside the grid the My programs view opens, for the layout harness.
if ( function_exists( 'wpcpm_layout_keep' ) ) {
	wpcpm_layout_keep( 'student my profile, the identity block and the list', '<div class="wpcpm-student__grid">' . $rf_kv . '</div>', 'student' );
}
ck( 'the identity block draws the student\'s face at 56 beside the name, and no longer the 88px portrait',
	array(
		substr_count( $rf_kv, '<span class="wpcpm-face wpcpm-face--56" aria-hidden="true">' ),
		strpos( $rf_kv, 'wpcpm-face--56' ) < strpos( $rf_kv, '<p class="wpcpm-student__name">' ),
		substr_count( $rf_kv, 'wpcpm-avatar--lg' ),
		substr_count( $rf_kv, 'Profile photo of' ),
	),
	array( 1, true, 0, 0 ) );
ck( 'the list keeps its table, one row per field with the label as a row header, and every empty row says Not set',
	array(
		substr_count( $rf_kv, '<table class="wpcpm-student__table">' ),
		substr_count( $rf_kv, '<th scope="row">' ),
		substr_count( $rf_kv, '<tr class="wpcpm-student__row is-empty">' ) === substr_count( $rf_kv, '<span class="wpcpm-student__missing">Not set</span>' ),
	),
	array( 1, 8, true ) );

ck( 'My profile keeps identity and personal rows, with no Program, Internship duration or Earlier tracks',
	array( strpos( $rf_kv, '<th scope="row"><span class="wpcpm-student__label">Program' ), strpos( $rf_kv, 'Internship duration' ), strpos( $rf_kv, 'Earlier tracks' ), false !== strpos( $rf_kv, 'Field of study' ), false !== strpos( $rf_kv, 'WordPress.org' ) ),
	array( false, false, false, true, true ) );

echo "\n--- My programs, past and current ---\n";

// Student F (account 82) holds one enrollment.
$rf_f = 82;
rf_enrollment( 'enrONLYONETRACK82', $rf_f, array( 'name' => 'Student F', 'email' => 'student.f@example.org', 'track' => '150h', 'status' => WPCPM_Program::STATUS_150H, 'state' => 'enrolled', 'current' => '1', 'start' => '2026-09-01' ) );
$rf_one = rf_programs_of( $rf_f );
ck( 'My programs, one enrollment: one current row, no Open and no Earlier tracks',
	array( substr_count( $rf_one, '<li class="wpcpm-student__program"' ), substr_count( $rf_one, 'aria-current="true"' ), strpos( $rf_one, '>Open<' ), strpos( $rf_one . rf_profile_of( $rf_f ), 'Earlier tracks' ) ),
	array( 1, 1, false, false ) );

$rf_names = WPCPM_Program::labels();
$rf_list  = rf_programs_of( $rf_e );
$rf_open_of = static function ( $key, $as = 0 ) use ( $rf_e ) {
	return WPCPM_Students_Dashboard::view_url( WPCPM_Students_Dashboard::VIEW_REPORT, $as ? $rf_e : 0, array( 'wpcpm_enrollment' => $key ) );
};
$rf_open_link = static function ( $key, $name, $dates, $as = 0 ) use ( $rf_open_of ) {
	return '<a href="' . esc_url( $rf_open_of( $key, $as ) ) . '">Open<span class="screen-reader-text"> ' . esc_html( '' !== $dates ? $name . ', ' . $dates : $name ) . '</span></a>';
};
preg_match_all( '#<li class="wpcpm-student__program"[^>]*>.*?</li>#s', $rf_list, $rf_items );
ck( 'My programs, three enrollments: every track in tracks_of order, the shown row current with no Open',
	array(
		count( $rf_items[0] ),
		false !== strpos( $rf_items[0][0] ?? '', esc_html( $rf_names[ WPCPM_Program::STATUS_150H ] ) ),
		false !== strpos( $rf_items[0][1] ?? '', esc_html( $rf_names[ WPCPM_Program::STATUS_50H ] ) ),
		false !== strpos( $rf_items[0][2] ?? '', esc_html( $rf_names[ WPCPM_Program::STATUS_DEV ] ) ),
		substr_count( $rf_list, 'aria-current="true"' ),
		false !== strpos( $rf_items[0][0] ?? '', 'aria-current="true"' ),
		strpos( $rf_items[0][0] ?? '', '>Open<' ),
		strpos( $rf_list . rf_profile_of( $rf_e ), 'Earlier tracks' ),
	), array( 3, true, true, true, 1, true, false, false ) );
foreach ( WPCPM_Student_Report_Form::tracks_of( $rf_e ) as $rf_index => $rf_track ) {
	$rf_name = $rf_names[ $rf_track['status'] ] ?? $rf_track['status'];
	$rf_dates = WPCPM_Mentors_Dashboard::format_dates( $rf_track['start'], $rf_track['end'] );
	$rf_item = $rf_items[0][ $rf_index ] ?? '';
	ck( 'My programs row ' . $rf_index . ': name, state tag in its tone, dates, and Report form Open for every other row',
		array( false !== strpos( $rf_item, esc_html( $rf_name ) ), false !== strpos( $rf_item, WPCPM_UI::tag( WPCPM_Enrollment_States::words( $rf_track['state'] ), WPCPM_Enrollment_States::tone( $rf_track['state'] ) ) ), false !== strpos( $rf_item, esc_html( $rf_dates ) ), 0 === $rf_index || false !== strpos( $rf_item, $rf_open_link( $rf_track['key'], $rf_name, $rf_dates ) ) ),
		array( true, true, true, true ) );
}
$rf_field = WPCPM_Program::program_field( WPCPM_Program::STATUS_150H, $rf_e );
ck( 'My programs: no name is a link, the drawn track\'s course address appears nowhere in the list (My course opens it)',
	array( '' !== $rf_field['url'], strpos( implode( '', $rf_items[0] ?? array() ), 'href="' . esc_url( $rf_field['url'] ) . '"' ), 1 === preg_match( '#<span class="wpcpm-student__program-name">[^<]*<a #', implode( '', $rf_items[0] ?? array() ) ) ), array( true, false, false ) );
$rf_admin_list = rf_programs_of( $rf_e, 7 );
ck( 'My programs: an Administrator Open keeps wpcpm_student_view and selects the Report form enrollment',
	array( false !== strpos( $rf_admin_list, $rf_open_link( $rf_e_drp, $rf_names[ WPCPM_Program::STATUS_50H ], WPCPM_Mentors_Dashboard::format_dates( '2026-02-01', '2026-04-30' ), 7 ) ), false !== strpos( $rf_admin_list, 'wpcpm_student_view=' . $rf_e ), false !== strpos( $rf_admin_list, 'wpcpm_view=report' ) ),
	array( true, true, true ) );
foreach ( array( 0, 7 ) as $rf_as ) {
	preg_match( '#href="([^"]*wpcpm_enrollment=' . $rf_e_drp . '[^"]*)"#', rf_programs_of( $rf_e, $rf_as ), $rf_href );
	parse_str( (string) parse_url( html_entity_decode( $rf_href[1] ?? '' ), PHP_URL_QUERY ), $rf_query );
	$_GET = $rf_query;
	$rf_followed = rf_site_page( $rf_e, $rf_as );
	ck( 'My programs Open followed as ' . ( $rf_as ? 'Administrator' : 'student' ) . ': Report form selects the earlier enrollment read-only',
		array( $rf_query['wpcpm_view'] ?? '', WPCPM_Student_Report_Form::shown_key( $rf_e ), false !== strpos( $rf_followed, 'drop-answer' ), strpos( $rf_followed, 'Save my report' ), strpos( $rf_followed, '<form' ), $rf_query['wpcpm_student_view'] ?? '' ),
		array( 'report', $rf_e_drp, true, false, false, $rf_as ? (string) $rf_e : '' ) );
	$_GET = array();
}
$rf_fallback = array( 'status' => WPCPM_Program::STATUS_150H, 'start' => '2026-09-01', 'end' => '2026-12-01' );
rf_on_site( false );
$rf_off = rf_programs_of( $rf_e, 0, $rf_fallback );
ck( 'My programs off site mode: one program-array row with its plain name and dates, no link, tag or Open',
	array( substr_count( $rf_off, '<li class="wpcpm-student__program"' ), false !== strpos( $rf_off, esc_html( $rf_field['value'] ) ), false === strpos( $rf_off, esc_url( $rf_field['url'] ) ), false !== strpos( $rf_off, esc_html( WPCPM_Mentors_Dashboard::format_dates( $rf_fallback['start'], $rf_fallback['end'] ) ) ), strpos( $rf_off, 'wpcpm-status' ), strpos( $rf_off, '>Open<' ), rf_programs_of( $rf_e, 0, array() ) ),
	array( 1, true, true, true, false, false, '' ) );
rf_on_site( true );
ck( 'My programs in site mode without enrollments: one program-array row, no Open; no program data leaves the profile empty notice',
	array( substr_count( rf_programs_of( 999, 0, $rf_fallback ), '<li class="wpcpm-student__program"' ), strpos( rf_programs_of( 999, 0, $rf_fallback ), '>Open<' ), rf_programs_of( 999, 0, array() ), false !== strpos( rf_profile_of( 999, 0, 'render_program', array() ), 'Your program details are not here yet.' ) ),
	array( 1, false, '', true ) );

// The fallback follows the shared Program field's remembered-course decision, in either mode.
foreach ( array( false, true ) as $rf_site ) {
	rf_on_site( $rf_site );
	$GLOBALS['umeta'][999][ WPCPM_Students_Sync::META_COURSE ] = WPCPM_Program::STATUS_DEV;
	$rf_pending_program = array( 'status' => ' Pending graduation ' );
	$rf_pending_field = WPCPM_Program::program_field( WPCPM_Program::STATUS_PENDING, 999 );
	$rf_pending_list = rf_programs_of( 999, 0, $rf_pending_program );
	$rf_pending_tag = WPCPM_UI::tag( __( 'Pending graduation', 'wpcredits-program-manager' ), WPCPM_Enrollment_States::tone( WPCPM_Enrollment_States::PENDING ) );
	ck( 'My programs pending fallback ' . ( $rf_site ? 'site mode without enrollments' : 'off site mode' ) . ': the course named as plain text and the shared pending tag',
		array( false !== strpos( $rf_pending_list, '<span class="wpcpm-student__program-name">' . esc_html( $rf_pending_field['value'] ) . '</span>' ), strpos( $rf_pending_list, esc_url( $rf_pending_field['url'] ) ), substr_count( $rf_pending_list, $rf_pending_tag ), strpos( $rf_pending_list, 'wpcpm-badge' ) ), array( true, false, 1, false ) );
	unset( $GLOBALS['umeta'][999][ WPCPM_Students_Sync::META_COURSE ] );
	$rf_unknown_course = rf_programs_of( 999, 0, $rf_pending_program );
	ck( 'My programs pending fallback with no remembered course has the status alone',
		array( false !== strpos( $rf_unknown_course, '>Pending graduation</span>' ), strpos( $rf_unknown_course, 'wpcpm-status' ), strpos( $rf_unknown_course, '<a ' ) ), array( true, false, false ) );
}
rf_on_site( false );
ck( 'My programs empty dates: no dates element',
	strpos( rf_programs_of( 999, 0, array( 'status' => WPCPM_Program::STATUS_DEV ) ), 'wpcpm-student__program-dates' ), false );
ck( 'My programs blank fallback name: no list',
	rf_programs_of( 999, 0, array( 'status' => '', 'start' => '2026-09-01' ) ), '' );
rf_on_site( true );

if ( function_exists( 'wpcpm_layout_keep' ) ) {
	wpcpm_layout_keep( 'student my programs, three enrollments and profile', '<div class="wpcpm-student__grid">' . $rf_list . $rf_kv . '</div>', 'student' );
	wpcpm_layout_keep( 'student my programs, one enrollment', '<div class="wpcpm-student__grid">' . $rf_one . '</div>', 'student' );
	wpcpm_layout_keep( 'student my programs, off site mode', '<div class="wpcpm-student__grid">' . $rf_off . '</div>', 'student' );
}

echo "\n--- The route by key ---\n";

$GLOBALS['rf_claims']       = array();
$GLOBALS['rf_claim_passes'] = false;
$GLOBALS['rf_member_of']    = array();
$rf_list = static function () use ( $rf_m ) {
	$GLOBALS['uid'] = $rf_m;
	$keys           = array_column( WPCPM_Mentors_Dashboard::get_mentees( $rf_m ), 'record_id' );
	$GLOBALS['uid'] = 0;
	return $keys;
};
$rf_settings_were = $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ];
// The past statuses left out of the mentors' lists, so the graduated track is on no list and only the mentor record
// can open it.
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['past_statuses'] = array();
$rf_route_m = rf_route( $rf_e_grd, $rf_m );
ck( 'mentor M, active, of the graduated track and not on M\'s list: the route answers it, audience mentor, its own track\'s questions, no form',
	array( in_array( $rf_e_grd, $rf_list(), true ), $rf_route_m['allowed'], $rf_route_m['audience'], false !== strpos( $rf_route_m['html'], 'grad-answer' ), false !== strpos( $rf_route_m['html'], esc_html( $rf_dev_only ) ), strpos( $rf_route_m['html'], '<form' ) ),
	array( false, true, 'mentor', true, true, false ) );
ck( 'padded, the same', rf_route( " {$rf_e_grd}\t", $rf_m ), $rf_route_m );
ck( 'mentor M of the earlier track asking the current one, whose mentor M is not: false', rf_route( $rf_e_cur, $rf_m )['allowed'], false );
$GLOBALS['pmeta'][ $rf_m_post ][ WPCPM_Mentor_Records::META_STATE ] = array( WPCPM_Mentor_Records::INACTIVE );
ck( 'M\'s record inactive: false, and never read as a mentor', array( rf_route( $rf_e_grd, $rf_m )['allowed'], rf_route( $rf_e_grd, $rf_m )['audience'] ), array( false, 'institution' ) );
$GLOBALS['pmeta'][ $rf_m_post ][ WPCPM_Mentor_Records::META_STATE ] = array( WPCPM_Mentor_Records::ACTIVE );
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = $rf_settings_were;

$rf_route_mk = rf_route( $rf_mkey, $rf_m );
$rf_route_ak = rf_route( $rf_mkey, 7, true );
ck( 'M\'s own mentor key on the route: false for M; an Administrator is let in and the route draws no student',
	array( $rf_route_mk['allowed'], $rf_route_ak['allowed'], false !== strpos( $rf_route_ak['html'], 'That student has no account on this site yet, so there is no report to show.' ), strpos( $rf_route_ak['html'], 'grad-answer' ), strpos( $rf_route_ak['html'], 'wpcpm-report__body' ) ),
	array( false, true, true, false, false ) );

$rf_route_ad = rf_route( $rf_e_drp, 7, true );
ck( 'an Administrator reading the dropped one: read-only, its own track\'s questions and answer and hours, no form; padded the same',
	array( $rf_route_ad['allowed'], $rf_route_ad['audience'], false !== strpos( $rf_route_ad['html'], 'drop-answer' ), strpos( $rf_route_ad['html'], 'cur-answer' ), strpos( $rf_route_ad['html'], '<form' ), false !== strpos( $rf_route_ad['html'], '<span class="wpcpm-field__value">7</span>' ), rf_route( "  {$rf_e_drp} ", 7, true ) === $rf_route_ad ),
	array( true, 'manager', true, false, false, true, true ) );

// Student G (account 83) is at School B now; the old Students ID the claim is made on is the one their enrollment came
// from. A member of School A (account 86) and one of School B (account 87); the claim passes for both.
$rf_g       = 83;
$rf_g_stu   = 'recSTUb000000000B';
rf_enrollment( 'enrSCHOOLB0000083', $rf_g, array( 'name' => 'Student G', 'email' => 'student.g@example.edu', 'track' => '150h', 'status' => WPCPM_Program::STATUS_150H, 'state' => 'enrolled', 'current' => '1', 'start' => '2026-09-01', 'institution' => 'recINSTSCHOOLB001', 'answers' => array( $rf_col_cur => 'g-answer' ) ), array( 'students' => $rf_g_stu ) );
$GLOBALS['rf_member_of']    = array( 86 => 'recINSTSCHOOLA001', 87 => 'recINSTSCHOOLB001' );
$GLOBALS['rf_claim_passes'] = true;
$rf_route_a = rf_route( $rf_g_stu, 86 );
$rf_route_b = rf_route( $rf_g_stu, 87 );
ck( 'a member of School A with the old Students ID of a student now at School B: false, though the claim passes; a member of School B reads it, as an institution',
	array( $rf_route_a['allowed'], $rf_route_b['allowed'], $rf_route_b['audience'], false !== strpos( $rf_route_b['html'], 'g-answer' ) ),
	array( false, true, 'institution', true ) );
$GLOBALS['rf_member_of'][86] = '';
// A Developer Track student of the same school whose record keeps a personal email and the opt-in for after the program.
rf_enrollment( 'enrSCHOOLB0000084', 6184, array( 'name' => 'Example Later', 'email' => 'example.later@example.edu', 'track' => 'dev', 'status' => WPCPM_Program::STATUS_DEV, 'state' => 'enrolled', 'current' => '1', 'institution' => 'recINSTSCHOOLB001', 'answers' => array( rf_text_column( 'dev' ) => 'dev-answer' ), 'alumni' => array( 'Alumni program: personal email' => 'private.example@example.org', 'Alumni program: mentoring opt-in' => '1' ) ) );
$rf_route_school = rf_route( 'enrSCHOOLB0000084', 87 );
$rf_route_admin  = rf_route( 'enrSCHOOLB0000084', 7, true );
ck( 'the school reads its student\'s report without the personal email or either alumni question; an Administrator reads both',
	array( $rf_route_school['allowed'], $rf_route_school['audience'], false !== strpos( $rf_route_school['html'], 'dev-answer' ), strpos( $rf_route_school['html'], 'private.example' ), false !== strpos( $rf_route_admin['html'], 'private.example@example.org' ) ),
	array( true, 'institution', true, false, true ) );
ck( 'a member with no school: false', rf_route( $rf_g_stu, 86 )['allowed'], false );
$GLOBALS['rf_claim_passes'] = false;
ck( 'the claim refused: false for School B\'s member too', rf_route( $rf_g_stu, 87 )['allowed'], false );
$GLOBALS['rf_member_of'] = array();

echo "\n--- A mentor reads over the route only as the enrollment's own mentor, by an active record ---\n";

// Mentor N (account 88, active record mntSITE00000000N1) mentors students 101 and 102 now; student 101's earlier track
// was mentor M's; student 103's track is mentor M's and on nobody's list of N's.
$rf_n     = 88;
$rf_nkey  = 'mntSITE00000000N1';
$rf_n_post = rf_mentor_record( $rf_nkey, $rf_n, WPCPM_Mentor_Records::ACTIVE );
rf_enrollment( 'enrMENTEENOW00101', 101, array( 'name' => 'Student P', 'email' => 'student.p@example.org', 'track' => '150h', 'status' => WPCPM_Program::STATUS_150H, 'state' => 'enrolled', 'current' => '1', 'start' => '2026-09-01', 'mentor' => $rf_nkey, 'answers' => array( $rf_col_cur => 'p-now-answer' ) ) );
rf_enrollment( 'enrMENTEEOLD00101', 101, array( 'name' => 'Student P', 'email' => 'student.p@example.org', 'track' => '50h', 'status' => WPCPM_Program::STATUS_50H, 'state' => 'dropped_out', 'start' => '2026-02-01', 'end' => '2026-04-30', 'mentor' => $rf_mkey, 'answers' => array( $rf_col_drp => 'p-old-answer' ) ) );
rf_enrollment( 'enrMENTEENOW00102', 102, array( 'name' => 'Student Q', 'email' => 'student.q@example.org', 'track' => '150h', 'status' => WPCPM_Program::STATUS_150H, 'state' => 'enrolled', 'current' => '1', 'start' => '2026-09-01', 'mentor' => $rf_nkey ) );
rf_enrollment( 'enrNOTMENTEE00103', 103, array( 'name' => 'Student R', 'email' => 'student.r3@example.org', 'track' => '150h', 'status' => WPCPM_Program::STATUS_150H, 'state' => 'enrolled', 'current' => '1', 'start' => '2026-09-01', 'mentor' => $rf_mkey, 'answers' => array( $rf_col_cur => 'r-secret-answer' ) ) );
// The 150-hour track's status on the mentors' current list, so N's list holds the two.
$rf_settings_were = $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ];
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['student_statuses'] = array( WPCPM_Program::STATUS_150H );
// The views keep one scan of the record a request while nothing is written, and the post stand-ins above move no
// last-changed mark: the scan is let go here, as a write would let it go.
$rf_scans = new ReflectionProperty( 'WPCPM_People_Views', 'scans' );
if ( PHP_VERSION_ID < 80100 ) {
	$rf_scans->setAccessible( true );
}
$rf_scans->setValue( null, array() );
$GLOBALS['uid'] = $rf_n;
$rf_n_list      = array_column( WPCPM_Mentors_Dashboard::get_mentees( $rf_n ), 'record_id' );
$GLOBALS['uid'] = 0;
sort( $rf_n_list );
$rf_route_r = rf_route( 'enrNOTMENTEE00103', $rf_n );
ck( 'N with a list of two asks for a third student\'s enrollment: refused, and none of that student\'s answers comes back',
	array( $rf_n_list, $rf_route_r['allowed'], $rf_route_r['audience'], strpos( serialize( $rf_route_r ), 'r-secret-answer' ) ),
	array( array( 'enrMENTEENOW00101', 'enrMENTEENOW00102' ), false, 'institution', false ) );
ck( 'N asks for the earlier track of their own student 101, which M mentored: refused; 101\'s track N mentors: allowed, as mentor',
	array( rf_route( 'enrMENTEEOLD00101', $rf_n )['allowed'], rf_route( 'enrMENTEENOW00101', $rf_n )['allowed'], rf_route( 'enrMENTEENOW00101', $rf_n )['audience'], false !== strpos( rf_route( 'enrMENTEENOW00101', $rf_n )['html'], 'p-now-answer' ) ),
	array( false, true, 'mentor', true ) );
$GLOBALS['pmeta'][ $rf_n_post ][ WPCPM_Mentor_Records::META_STATE ] = array( WPCPM_Mentor_Records::INACTIVE );
ck( 'N\'s record inactive: N\'s own student\'s track is refused too', rf_route( 'enrMENTEENOW00101', $rf_n )['allowed'], false );
$GLOBALS['pmeta'][ $rf_n_post ][ WPCPM_Mentor_Records::META_STATE ] = array( WPCPM_Mentor_Records::ACTIVE );
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = $rf_settings_were;

echo "\n--- Typing a freeze kept is not taken by opening another track ---\n";

$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => 1798416300, 'until' => 2145578400, 'by' => 3, 'moved' => 0 );
rf_site_post( $rf_e, array( $rf_k_cur => 'freeze-kept-typing' ) );
unset( $GLOBALS['opts']['wpcpm_people_freeze'] );
$rf_after_freeze = array( $rf_drawn_as( $rf_e_drp ), $rf_drawn_as( '' ), $rf_drawn_as( '' ) );
ck( 'kept by a freeze, the freeze lifted: an earlier track opened and drawn shows none of it and takes none; the current card then draws it once',
	array( strpos( $rf_after_freeze[0], 'freeze-kept-typing' ), false !== strpos( report_control( $rf_after_freeze[1], $rf_k_cur ), 'value="freeze-kept-typing"' ), strpos( $rf_after_freeze[2], 'freeze-kept-typing' ) ),
	array( false, true, false ) );

echo "\n--- An opened track says what it is, and how to close it ---\n";

$rf_note      = 'This is the student&#039;s own report, so it is shown here but not editable.';
$rf_close_of  = static function ( $as ) use ( $rf_e ) {
	$GLOBALS['uid']  = $as ? $as : $rf_e;
	$GLOBALS['caps'] = (bool) $as;
	$url             = add_query_arg( 'wpcpm_view', 'report', WPCPM_Students_Dashboard::page_url() ) . ( $as ? '&wpcpm_student_view=' . $rf_e : '' ) . '#wpcpm-report-form';
	$GLOBALS['uid']  = 0;
	$GLOBALS['caps'] = false;
	return $url;
};
$rf_drp_name  = $rf_names[ WPCPM_Program::STATUS_50H ] ?? WPCPM_Program::STATUS_50H;
$rf_shown_line = static function ( $as ) use ( $rf_drp_name, $rf_close_of ) {
	return '<p class="wpcpm-student__note">' . esc_html( 'This is the report for ' . $rf_drp_name . ' (Dropped out). It is shown for reading and cannot be changed.' ) . ' <a href="' . $rf_close_of( $as ) . '">Close<span class="screen-reader-text"> ' . esc_html( $rf_drp_name ) . '</span></a></p>';
};
foreach ( array( 'the student' => 0, 'an Administrator' => 7 ) as $rf_who => $rf_as ) {
	$rf_opened = $rf_drawn_as( $rf_e_drp, $rf_as );
	ck( "the dropped one opened, by {$rf_who}: the line naming the track and its state, with Close to the card without the argument, at the form; the old note not drawn",
		array( substr_count( $rf_opened, $rf_shown_line( $rf_as ) ), strpos( $rf_opened, $rf_note ), strpos( $rf_shown_line( $rf_as ), 'wpcpm_enrollment' ), false !== strpos( $rf_shown_line( $rf_as ), '#wpcpm-report-form' ) ),
		array( 1, false, false, true ) );
}
ck( 'the line\'s words, letter for letter, for a track whose name is a label: "This is the report for <track> (Dropped out). It is shown for reading and cannot be changed."',
	false !== strpos( $rf_drawn_as( $rf_e_drp ), esc_html( 'This is the report for ' . $rf_drp_name . ' (Dropped out). It is shown for reading and cannot be changed.' ) ), true );
ck( 'the old note stays where it is drawn today: over the route for a mentor and for an Administrator reading the current report, and on no current card',
	array( false !== strpos( rf_route( 'enrMENTEENOW00101', $rf_n )['html'], $rf_note ), false !== strpos( rf_route( $rf_e_cur, 7, true )['html'], $rf_note ), strpos( rf_route( $rf_e_cur, 7, true )['html'], 'This is the report for' ), strpos( $rf_drawn_as( '' ), $rf_note ), strpos( $rf_drawn_as( '' ), 'This is the report for' ) ),
	array( true, true, false, false, false ) );

$_GET        = array( 'wpcpm_enrollment' => $rf_e_drp );
$rf_open_now = rf_programs_of( $rf_e );
$_GET        = array();
ck( 'My programs opened track: current row has no Open, every other row including the drawn track has Open',
	array(
		1 === preg_match( '#<li class="wpcpm-student__program" aria-current="true">(?:(?!</li>).)*<span class="wpcpm-student__program-name">' . preg_quote( esc_html( $rf_drp_name ), '#' ) . '</span>(?:(?!</li>).)*</li>#s', $rf_open_now, $rf_open_row ),
		false !== strpos( $rf_open_row[0] ?? '', '<a ' ),
		substr_count( $rf_open_now, 'aria-current' ),
		substr_count( $rf_open_now, '>Open<' ),
		false !== strpos( $rf_open_now, 'wpcpm_enrollment=' . $rf_e_cur ),
		false !== strpos( $rf_open_now, $rf_open_link( $rf_e_grd, $rf_names[ WPCPM_Program::STATUS_DEV ] ?? WPCPM_Program::STATUS_DEV, WPCPM_Mentors_Dashboard::format_dates( '2025-09-01', '2026-01-31' ) ) ),
	),
	array( true, false, 1, 2, true, true ) );

// Student W (account 104): enrolled now, a registration waiting for a decision, one marked Spam and one dropped out.
$rf_w = 104;
rf_enrollment( 'enrWAITINGCUR0104', $rf_w, array( 'name' => 'Student W', 'email' => 'student.w@example.org', 'track' => '150h', 'status' => WPCPM_Program::STATUS_150H, 'state' => 'enrolled', 'current' => '1', 'start' => '2026-09-01', 'answers' => array( $rf_col_cur => 'w-cur-answer' ) ) );
rf_enrollment( 'enrWAITINGREG0104', $rf_w, array( 'name' => 'Student W', 'email' => 'student.w@example.org', 'track' => '50h', 'status' => WPCPM_Program::STATUS_50H, 'state' => 'registered', 'current' => '', 'start' => '2026-08-01', 'answers' => array( $rf_col_drp => 'w-reg-answer' ) ) );
rf_enrollment( 'enrWAITINGSPM0104', $rf_w, array( 'name' => 'Student W', 'email' => 'student.w@example.org', 'track' => 'dev', 'status' => WPCPM_Program::STATUS_DEV, 'state' => 'spam', 'start' => '2026-07-01', 'answers' => array( $rf_col_grd => 'w-spam-answer' ) ) );
rf_enrollment( 'enrWAITINGDRP0104', $rf_w, array( 'name' => 'Student W', 'email' => 'student.w@example.org', 'track' => '50h', 'status' => WPCPM_Program::STATUS_50H, 'state' => 'dropped_out', 'start' => '2026-02-01', 'end' => '2026-04-30' ) );
$rf_w_list = rf_programs_of( $rf_w );
$rf_w_page = static function ( $asked ) use ( $rf_w ) {
	$_GET = array( 'wpcpm_enrollment' => $asked );
	$out  = array( WPCPM_Student_Report_Form::shown_key( $rf_w ), rf_site_page( $rf_w ) );
	$_GET = array();
	return $out;
};
ck( 'a registration waiting for a decision and a spam one: neither in My programs (the current and dropped ones are), and neither opened by its key, which draws the current card',
	array(
		WPCPM_Student_Report_Form::enrollment_key( $rf_w ),
		substr_count( $rf_w_list, '<li class="wpcpm-student__program"' ),
		strpos( $rf_w_list, 'enrWAITINGREG0104' ), strpos( $rf_w_list, 'enrWAITINGSPM0104' ), false !== strpos( $rf_w_list, 'enrWAITINGDRP0104' ),
		$rf_w_page( 'enrWAITINGREG0104' )[0], false !== strpos( $rf_w_page( 'enrWAITINGREG0104' )[1], 'Save my report' ), strpos( $rf_w_page( 'enrWAITINGREG0104' )[1], 'w-reg-answer' ),
		$rf_w_page( 'enrWAITINGSPM0104' )[0], strpos( $rf_w_page( 'enrWAITINGSPM0104' )[1], 'w-spam-answer' ),
		$rf_w_page( 'enrWAITINGDRP0104' )[0],
	),
	array( 'enrWAITINGCUR0104', 2, false, false, true, 'enrWAITINGCUR0104', true, false, 'enrWAITINGCUR0104', false, 'enrWAITINGDRP0104' ) );

// Student T (account 105): two earlier enrollments on one track, told apart by their dates.
$rf_t = 105;
rf_enrollment( 'enrSAMETRACKC0105', $rf_t, array( 'name' => 'Student T', 'email' => 'student.t@example.org', 'track' => '150h', 'status' => WPCPM_Program::STATUS_150H, 'state' => 'enrolled', 'current' => '1', 'start' => '2026-09-01' ) );
rf_enrollment( 'enrSAMETRACKA0105', $rf_t, array( 'name' => 'Student T', 'email' => 'student.t@example.org', 'track' => '50h', 'status' => WPCPM_Program::STATUS_50H, 'state' => 'dropped_out', 'start' => '2026-02-01', 'end' => '2026-04-30' ) );
rf_enrollment( 'enrSAMETRACKB0105', $rf_t, array( 'name' => 'Student T', 'email' => 'student.t@example.org', 'track' => '50h', 'status' => WPCPM_Program::STATUS_50H, 'state' => 'dropped_out', 'start' => '2025-02-01', 'end' => '2025-04-30' ) );
preg_match_all( '#>Open<span class="screen-reader-text">([^<]*)</span></a>#', rf_programs_of( $rf_t ), $rf_t_names );
ck( 'two enrollments on one track: each Open has its own accessible name, the track\'s name and its dates',
	array( count( $rf_t_names[1] ), count( array_unique( $rf_t_names[1] ) ), $rf_t_names[1][0] ?? '', $rf_t_names[1][1] ?? '' ),
	array( 2, 2, ' ' . esc_html( $rf_drp_name . ', ' . WPCPM_Mentors_Dashboard::format_dates( '2026-02-01', '2026-04-30' ) ), ' ' . esc_html( $rf_drp_name . ', ' . WPCPM_Mentors_Dashboard::format_dates( '2025-02-01', '2025-04-30' ) ) ) );

echo "\n--- A member with no school, an enrollment with none ---\n";

rf_enrollment( 'enrNOSCHOOL000106', 106, array( 'name' => 'Student U', 'email' => 'student.u@example.org', 'track' => '150h', 'status' => WPCPM_Program::STATUS_150H, 'state' => 'enrolled', 'current' => '1', 'start' => '2026-09-01', 'institution' => '' ) );
$GLOBALS['rf_member_of']    = array( 86 => '' );
$GLOBALS['rf_claim_passes'] = true;
ck( 'a member whose school is unknown never matches an enrollment that names no school, though the claim passes', rf_route( 'enrNOSCHOOL000106', 86 )['allowed'], false );
$GLOBALS['rf_claim_passes'] = false;
$GLOBALS['rf_member_of']    = array();

echo "\n--- Not continuing from the registration, and a state nobody knows ---\n";

// Student V (account 107): enrolled now; one Not continuing closed straight from Waiting for a decision (declined), one
// closed from Enrolled (a track begun), and one at a state the states class does not hold.
$rf_v = 107;
rf_enrollment( 'enrSTATESCUR00107', $rf_v, array( 'name' => 'Student V', 'email' => 'student.v@example.org', 'track' => '150h', 'status' => WPCPM_Program::STATUS_150H, 'state' => 'enrolled', 'current' => '1', 'start' => '2026-09-01', 'answers' => array( $rf_col_cur => 'v-cur-answer' ) ) );
rf_enrollment( 'enrDECLINEDNMF107', $rf_v, array( 'name' => 'Student V', 'email' => 'student.v@example.org', 'track' => '50h', 'status' => WPCPM_Program::STATUS_50H, 'state' => 'not_moving_forward', 'closed_from' => 'registered', 'start' => '2026-06-01', 'answers' => array( $rf_col_drp => 'v-declined-answer' ) ) );
rf_enrollment( 'enrBEGUNNMF000107', $rf_v, array( 'name' => 'Student V', 'email' => 'student.v@example.org', 'track' => '50h', 'status' => WPCPM_Program::STATUS_50H, 'state' => 'not_moving_forward', 'closed_from' => 'enrolled', 'start' => '2026-02-01', 'end' => '2026-04-30' ) );
rf_enrollment( 'enrMADEUPSTATE107', $rf_v, array( 'name' => 'Student V', 'email' => 'student.v@example.org', 'track' => 'dev', 'status' => WPCPM_Program::STATUS_DEV, 'state' => 'on_a_long_holiday', 'start' => '2025-09-01', 'answers' => array( $rf_col_grd => 'v-madeup-answer' ) ) );
$rf_v_list   = rf_programs_of( $rf_v );
$rf_v_shown  = static function ( $asked ) use ( $rf_v ) {
	$_GET = array( 'wpcpm_enrollment' => $asked );
	$out  = array( WPCPM_Student_Report_Form::shown_key( $rf_v ), rf_site_page( $rf_v ) );
	$_GET = array();
	return $out;
};
ck( 'Not continuing closed straight from Waiting for a decision: neither listed nor opened by its key (the current card is drawn); one closed from Enrolled beside it is listed and opened',
	array(
		strpos( $rf_v_list, 'enrDECLINEDNMF107' ), $rf_v_shown( 'enrDECLINEDNMF107' )[0], strpos( $rf_v_shown( 'enrDECLINEDNMF107' )[1], 'v-declined-answer' ),
		false !== strpos( $rf_v_list, 'enrBEGUNNMF000107' ), $rf_v_shown( 'enrBEGUNNMF000107' )[0],
	),
	array( false, 'enrSTATESCUR00107', false, true, 'enrBEGUNNMF000107' ) );
ck( 'a state the states class does not hold: not listed, and not opened by its key',
	array( strpos( $rf_v_list, 'enrMADEUPSTATE107' ), $rf_v_shown( 'enrMADEUPSTATE107' )[0], strpos( $rf_v_shown( 'enrMADEUPSTATE107' )[1], 'v-madeup-answer' ), substr_count( $rf_v_list, '<li class="wpcpm-student__program"' ) ),
	array( false, 'enrSTATESCUR00107', false, 2 ) );

echo "\n--- Over the route an earlier track keeps the old note ---\n";

$rf_route_note = rf_route( $rf_e_grd, $rf_m );
ck( 'mentor M reading the earlier track they mentored: the old note, and neither the opened track\'s line nor Close',
	array( $rf_route_note['allowed'], false !== strpos( $rf_route_note['html'], $rf_note ), strpos( $rf_route_note['html'], 'This is the report for' ), strpos( $rf_route_note['html'], '>Close<' ) ),
	array( true, true, false, false ) );

echo "\n--- The Administrators' link waits for the view it names ---\n";

require_once __DIR__ . '/../includes/modules/class-wpcpm-administrators-dashboard.php';
$rf_link_of = static function ( $sid ) {
	rf_new_request();
	$GLOBALS['uid']  = 7;
	$GLOBALS['caps'] = true;
	$method          = new ReflectionMethod( 'WPCPM_Students_Dashboard', 'render_enrollment_link' );
	if ( PHP_VERSION_ID < 80100 ) {
		$method->setAccessible( true );
	}
	// What the call throws is caught and answered as the check's value, so a failure is named by the check and the
	// suite runs on.
	ob_start();
	try {
		$method->invoke( null, new WP_User( $sid ) );
		$html = (string) ob_get_clean();
	} catch ( Throwable $thrown ) {
		ob_end_clean();
		$html = 'threw: ' . get_class( $thrown ) . ': ' . $thrown->getMessage();
	}
	$GLOBALS['uid']  = 0;
	$GLOBALS['caps'] = false;
	return $html;
};
// The Administrator Dashboard's page published (page 77, the one page the stand-ins above publish), so its address
// is not what holds the link back.
$GLOBALS['opts'][ WPCPM_Administrators_Dashboard::OPT_PAGE ] = 77;
// The Students view exists (People release 2): the card's link to the enrollment is drawn, at the view's address.
ck( 'the real Administrator Dashboard, with an address of its own and its Students view: the link to the enrollment card is drawn, at the view\'s address',
	array( '' !== WPCPM_Administrators_Dashboard::page_url(), defined( 'WPCPM_Administrators_Dashboard::VIEW_STUDENTS' ), $rf_link_of( $rf_e ) ),
	array( true, true, '<p class="wpcpm-student__note"><a href="https://example.test/student-report-card/?wpcpm_view=students&wpcpm_enrollment=enrEARLIERCUR0081">Open the enrollment card</a></p>' ) );
unset( $GLOBALS['opts'][ WPCPM_Administrators_Dashboard::OPT_PAGE ] );

if ( ! function_exists( 'get_avatar_url' ) ) {
	/** The Gravatar an account with no WordPress.org username is drawn with. */
	function get_avatar_url( $who, $args = array() ) {
		return 'https://example.test/avatar.png';
	}
}

// A student with no enrollment yet: the sentence of the sync before the switch, and after it one with no sync and no Airtable.
$no_program      = array();

foreach ( array( 'off' => false, 'on' => true ) as $no_program_when => $no_program_on ) {
	rf_on_site( $no_program_on );
	$no_program[ $no_program_when ] = rf_profile_of( 999, 0, 'render_program', array() );
}

rf_on_site( false );
ck( 'a student with no program details reads the sync\'s sentence before the switch, and after it that they appear once enrolled',
    array( substr_count( $no_program['off'], 'Your program details are not here yet. They appear here once you are enrolled.' ), $no_program['off'] !== $no_program['on'], substr_count( $no_program['on'], 'Your program details are not here yet. They appear here once you are enrolled.' ), substr_count( $no_program['on'], 'Airtable' ) ),
    array( 0, true, 1, 0 ) );

ck( 'after every save, refusal and kept typing above, the answer typed is in no history row, outcome, view or option', rf_leaked( 'Am scris' ), false );
rf_on_site( false );

echo "\n--- Which reports ask for the link of a WordPress event ---\n";

rf_on_site( false );
$rf_asks = array();
foreach ( array( WPCPM_Program::STATUS_150H, WPCPM_Program::STATUS_50H, WPCPM_Program::STATUS_DEV, WPCPM_Program::STATUS_DESIGN ) as $rf_status ) {
	$GLOBALS['umeta'][ $rf_e ][ WPCPM_Students_Sync::META_PROGRAM ] = array( 'record_id' => $rf_e_grd, 'program' => $rf_status );
	$rf_asks[ $rf_status ] = array( WPCPM_Student_Report_Form::asks_for_event( $rf_e ), array_key_exists( 'WP event participation URL', WPCPM_Student_Report_Form::fields( WPCPM_Program::track( $rf_status ) ) ) );
}
ck( 'the answer is the form\'s own, track by track, and both answers are there',
	$rf_asks,
	array( WPCPM_Program::STATUS_150H => array( true, true ), WPCPM_Program::STATUS_50H => array( false, false ), WPCPM_Program::STATUS_DEV => array( true, true ), WPCPM_Program::STATUS_DESIGN => array( true, true ) ) );
unset( $GLOBALS['umeta'][ $rf_e ][ WPCPM_Students_Sync::META_PROGRAM ] );
ck( 'a student with no program has no form to paste it in', WPCPM_Student_Report_Form::asks_for_event( $rf_e ), false );

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );


exit( $fails ? 1 : 0 );
