<?php
/**
 * The feedback surveys: the columns they write to, and what may reach Airtable.
 *
 * **The column names are pinned here against the base's own schema**, read from the Airtable
 * metadata endpoint on 6 August 2026. They are long, inconsistently spaced - Form 1's were created
 * without the space after `F1` - and one of them is 108 characters. A name that does not match its
 * column is not a visible failure: Airtable refuses the whole record, so one typo takes the other
 * eight answers down with it, and the student is told their feedback could not be sent with nothing
 * to say which question was to blame.
 *
 * The single-select choices are pinned for the same reason. `clean()` will not send a value that is
 * not on the list, so a list that has drifted from the base silently drops answers rather than
 * writing bad ones - which is safer, and completely invisible.
 *
 * **The permissions box is checked against the live client, not against a stand-in.** Two of its
 * questions decide whether a named student appears in a document their university sends out, and
 * the rule about them is a rule about *who is posting*: a program manager may fill in the rest of
 * the form on somebody's behalf and may not answer these. So the last three sections drive the real
 * `handle_save()` and the real `WPCPM_Airtable` over canned HTTP responses and read what would have
 * been sent to Airtable, because "the manager's answer was dropped" is only worth asserting on the
 * bytes that leave the site.
 *
 * Run from the plugin root:  php bin/test-feedback.php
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
	// What a refusal carries beside its sentence, as the site's record says what stayed written.
	public function get_error_data( $c = '' ) { return '' === $this->data ? null : $this->data; }
}
class WP_User {
	public $ID = 0, $display_name = '', $user_email = '';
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
function esc_url_raw( $s, $p = null ) { return $s; }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_textarea_field( $s ) { return trim( (string) $s ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); }
function absint( $v ) { return abs( (int) $v ); }
function add_action() {}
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
function get_user_meta( $id, $k, $single = false ) { return $GLOBALS['umeta'][ (int) $id ][ $k ] ?? ''; }
function update_user_meta( $id, $k, $v ) {
	if ( ! empty( $GLOBALS['meta_false'][ $k ] ) ) { return false; }
	// Each write, in order, while a check keeps `$GLOBALS['umeta_writes']` as a list.
	if ( isset( $GLOBALS['umeta_writes'] ) && is_array( $GLOBALS['umeta_writes'] ) ) { $GLOBALS['umeta_writes'][] = array( 'update', (int) $id, (string) $k, stripslashes_deep( $v ) ); }
	$GLOBALS['umeta'][ (int) $id ][ $k ] = stripslashes_deep( $v );
	return true;
}
// Core's own, beside a user meta stand-in that unslashes what it is handed as core's does: the
// flash and the permissions stamp hand it a slashed copy, and it reads back as it was given.
function wp_slash( $v ) { if ( is_array( $v ) ) { return array_map( 'wp_slash', $v ); } return is_string( $v ) ? addslashes( $v ) : $v; }
function stripslashes_deep( $v ) { return is_array( $v ) ? array_map( 'stripslashes_deep', $v ) : ( is_string( $v ) ? stripslashes( $v ) : $v ); }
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
function get_post( $id = null ) {
	// How often each post is read, while a check keeps `$GLOBALS['post_reads']` as a list.
	if ( ! is_object( $id ) && isset( $GLOBALS['post_reads'] ) && is_array( $GLOBALS['post_reads'] ) ) { $GLOBALS['post_reads'][] = (int) $id; }
	return is_object( $id ) ? $id : ( $GLOBALS['posts'][ (int) $id ] ?? null );
}
function get_post_meta( $id, $k = '', $single = false ) { if ( '' === $k ) { return wpcpm_test_all_meta( $id ); } $rows = $GLOBALS['pmeta'][ (int) $id ][ $k ] ?? array(); return $single ? ( array() === $rows ? '' : $rows[0] ) : $rows; }
/**
 * The query, as far as the record's readers ask it: by type, status, author or `author__in`, and one meta pair or a
 * meta key that exists, in post ID order, IDs when asked.
 */
function get_posts( $a = array() ) {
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
	if ( $echo ) { echo $field; } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Test double.
	return $field;
}
function checked( $a, $b = true, $echo = true ) {
	$r = ( (string) $a === (string) $b ) ? ' checked="checked"' : '';
	if ( $echo ) { echo $r; } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Literal.
	return $r;
}
function selected( $a, $b = true, $echo = true ) {
	$r = ( (string) $a === (string) $b ) ? ' selected="selected"' : '';
	if ( $echo ) { echo $r; } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Literal.
	return $r;
}
function wp_unslash( $v ) { return is_array( $v ) ? array_map( 'wp_unslash', $v ) : stripslashes( (string) $v ); }
function check_admin_referer( $a = -1, $q = '_wpnonce' ) { $GLOBALS['referer'][] = $a; return true; }
function wp_die( $m = '', $c = 0 ) { throw new Denied( is_string( $m ) ? $m : 'died' ); }
function wp_safe_redirect( $u ) { $GLOBALS['redirect'] = $u; }
function delete_user_meta( $id, $k ) {
	if ( isset( $GLOBALS['umeta_writes'] ) && is_array( $GLOBALS['umeta_writes'] ) ) { $GLOBALS['umeta_writes'][] = array( 'delete', (int) $id, (string) $k ); }
	unset( $GLOBALS['umeta'][ (int) $id ][ $k ] );
	return true;
}
function add_query_arg( $k, $v = null, $url = '' ) {
	if ( is_array( $k ) ) { $url = (string) $v; $pairs = $k; } else { $pairs = array( $k => $v ); }
	$join = false === strpos( $url, '?' ) ? '?' : '&';
	$bits = array();
	foreach ( $pairs as $key => $value ) { $bits[] = rawurlencode( (string) $key ) . '=' . rawurlencode( (string) $value ); }
	return $url . $join . implode( '&', $bits );
}

/*
 * The HTTP layer, so the real Airtable client can be driven end to end. Every request is recorded
 * and answered from a queue; an empty queue throws, because a canned answer invented on the spot is
 * an assertion passing on a request nobody meant to make.
 */
$GLOBALS['sent']  = array();
$GLOBALS['queue'] = array();

function wp_remote_request( $url, $args = array() ) {
	$GLOBALS['sent'][] = array( 'url' => $url, 'args' => $args );
	// Whether the student's consent stamp was already written when this request left (1.123.95).
	$GLOBALS['stamped_then'][] = defined( 'STUDENT' ) && isset( $GLOBALS['umeta'][ STUDENT ]['wpcpm_report_permissions'] );

	// A clock that moves on with every request, when a check sets a step: how long the status may make a save take.
	if ( ! empty( $GLOBALS['clock_step'] ) ) {
		$GLOBALS['clock_now'] += $GLOBALS['clock_step'];
	}

	// The site-mode checks: a request nobody queued is recorded and refused, so the check that expected none says so.
	if ( empty( $GLOBALS['queue'] ) && ! empty( $GLOBALS['refuse_unqueued'] ) ) {
		return array( 'response' => array( 'code' => 503 ), 'headers' => array(), 'body' => '{}' );
	}

	if ( empty( $GLOBALS['queue'] ) ) {
		throw new Exception( 'wp_remote_request() called with nothing queued: ' . $url );
	}

	$next = array_shift( $GLOBALS['queue'] );

	// A queued Throwable is a fault inside the call, which a check means to see thrown.
	if ( $next instanceof Throwable ) {
		throw $next;
	}

	return $next;
}
function wp_remote_retrieve_response_code( $r ) { return is_array( $r ) ? ( $r['response']['code'] ?? 200 ) : 0; }
function wp_remote_retrieve_body( $r ) { return is_array( $r ) ? ( $r['body'] ?? '' ) : ''; }
function wp_remote_retrieve_header( $r, $h ) { return ''; }

/** `wp_die()` ends the request; here it ends the call, so the runner can say what was refused. */
class Denied extends Exception {}

/** The handler ends in `exit`; the rewrite below turns that into something catchable. */
class Left extends Exception {}
function wpcpm_test_exit() { throw new Left( (string) $GLOBALS['redirect'] ); }

// Declares add_filter() and apply_filters(), which run what is hooked: the program map is made of filters.
require_once __DIR__ . '/stubs/compiled-seeds.php';
require_once __DIR__ . '/../includes/class-wpcpm-roles.php';
require_once __DIR__ . '/../includes/class-wpcpm-settings.php';
require_once __DIR__ . '/../includes/class-wpcpm-flash.php';
require_once __DIR__ . '/../includes/class-wpcpm-airtable.php';
require_once __DIR__ . '/../includes/class-wpcpm-program.php';
require_once __DIR__ . '/../includes/class-wpcpm-icons.php';
// The dashboards' one outcome printer, which Airtable's refusal is printed through (the fix wave of 1.123.58).
if ( ! function_exists( 'sanitize_html_class' ) ) {
	function sanitize_html_class( $c ) { return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $c ); }
}
require_once __DIR__ . '/../includes/class-wpcpm-dashboard-card.php';
require_once __DIR__ . '/../includes/class-wpcpm-contribution-teams.php';
require_once __DIR__ . '/../includes/class-wpcpm-wporg-profile.php';
require_once __DIR__ . '/../includes/class-wpcpm-mail.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-mentors-sync.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-students-sync.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-mentor-calls.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-students-dashboard.php';
require_once __DIR__ . '/../includes/class-wpcpm-field-value.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-student-report-form.php';

// The program map, which gates the surveys, is the compiled tracks' (bin/stubs/compiled-seeds.php).
WPCPM_Tracks::init();
wpcpm_seed_compiled_options( $GLOBALS['opts'] );

/*
 * The semester report, as far as this module can see it: one call, expiring what that institution's
 * report has cached, so a consent taken back is gone from the next render rather than up to five
 * minutes later. That call is the whole of the seam between the two classes. Defined here rather
 * than required, because the report is a much larger file with dependencies of its own that have
 * nothing to do with a survey; the check further down keeps this stand-in honest against it.
 */
$GLOBALS['forgotten'] = array();

class WPCPM_Semester_Report {
	public static function forget( $institution ) {
		$GLOBALS['forgotten'][] = (string) $institution;
	}
}

/*
 * The audit trail, as far as the status a finished Form 3 sets reaches it (1.123.95): one row about the program's
 * own work. Defined here for the reason the report's stand-in is, and held to the real class further down.
 */
$GLOBALS['logged'] = array();

class WPCPM_Institution_Audit {
	const GROUND_SYSTEM = 'system';
	const EVIDENCE_LIVE = 'live';
	// What the site's own record asks of the trail when a save writes an enrollment or moves one: the grounds a row
	// may carry, the two kinds, and one row about an enrollment, kept as it was handed over (`$GLOBALS['enr_rows']`)
	// or refused (`$GLOBALS['enr_row_refused']`). Held to the real class further down, as the rest is.
	const GROUND_MANAGER          = 'manager';
	const GROUND_MEMBER           = 'member';
	const GROUND_TUTOR            = 'tutor';
	const GROUND_STUDENT          = 'student';
	const KIND_ENROLLMENT_MOVED   = 'enrollment_moved';
	const KIND_ENROLLMENT_CHANGED = 'enrollment_changed';
	public static function grounds() {
		return array( self::GROUND_MANAGER, self::GROUND_MEMBER, self::GROUND_TUTOR, self::GROUND_SYSTEM, self::GROUND_STUDENT );
	}
	public static function record_enrollment( array $entry ) {
		if ( ! empty( $GLOBALS['enr_row_refused'] ) ) {
			return new WP_Error( 'wpcpm_audit_write', 'The audit trail refused the row.' );
		}
		$GLOBALS['enr_rows'][] = $entry;
		return count( $GLOBALS['enr_rows'] );
	}
	public static function record_program( array $entry ) {
		// A fault on the audit trail, after the status was written (round 4).
		if ( ! empty( $GLOBALS['audit_throw'] ) ) {
			throw new RuntimeException( 'The audit trail refused the row.' );
		}
		$GLOBALS['logged'][] = $entry;
		return 1;
	}
}

// The site sends no mail when a finished Form 3 sets the status (1.123.95): a mail would be one here.
$GLOBALS['mails'] = array();
function wp_mail() { $GLOBALS['mails'][] = func_get_args(); return true; }

// The roster index the Administrator Dashboard's card reads, and the status a finished Form 3 sets (1.123.95).
require_once __DIR__ . '/../includes/class-wpcpm-roster-index.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-student-graduation.php';

/*
 * The feedback class is loaded through a rewrite rather than required: `handle_save()` ends in
 * `exit`, and a test that cannot see past the exit cannot say what was written on the way there.
 */
$feedback_source = file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-student-feedback.php' );
$feedback_source = preg_replace( '/^\s*exit;\s*$/m', "\t\twpcpm_test_exit();", $feedback_source );
$feedback_source = preg_replace( '/^<\?php/', '', $feedback_source, 1 );
eval( $feedback_source );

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
		$method = new ReflectionMethod( 'WPCPM_Student_Feedback', 'clean_result' );

		// Needed on PHP 7.4, which this plugin still supports; a no-op since 8.1.
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}
	}

	$result = $method->invoke( null, $raw, $spec );

	return array( $result['ok'], $result['value'] );
}

/*
 * The Feedback table's columns, as the base holds them. Copied from the schema endpoint rather
 * than from the plugin, which is the whole point: if the two ever disagree, one of them is wrong
 * and this test says so instead of Airtable saying it to a student.
 */
$schema = array(
	'F1- Overall experience so far',
	'F1- How confident do you feel contributing?',
	"F1 - How well is your mentor's support helping you make progress?",
	'F1 - How easy was it to get started?',
	'F1 - How clear was choosing your contribution and project?',
	'F1* - What specifically slowed you down or was unclear?',
	'F1 - What helped you most in getting started?',
	'F1 - What was hardest or most confusing?',
	'F1 - Are the course materials available in a language you are comfortable working in?',
	'F1 - Mentor',
	'F2 - Overall experience so far',
	'F2 - How confident do you feel contributing?',
	"F2 - How well is your mentor's support helping you make progress?",
	'F2 - Do you feel part of the WordPress community?',
	'F2 - What is making you feel part of the community, or what is missing?',
	"F2 - What was most helpful about your mentor's support?",
	"F2 - What could your mentor's support do better?",
	'F2 - Do the required hours feel achievable?',
	'F2* - What is making the hours hard to reach?',
	'F2 - Mentor',
	'F3 - Overall experience so far',
	'F3 - How confident do you feel contributing?',
	"F3 - How well is your mentor's support helping you make progress?",
	'F3 - How impactful do you feel your contributions were?',
	'F3 - Do you feel part of the WordPress community?',
	'F3 - What made you feel part of the community, or what was missing?',
	'F3 - How likely are you to recommend WP Credits to another student?',
	'F3 - What would have made you more likely to recommend?',
	'F3 - How likely are you to keep contributing to WordPress?',
	'F3 - How much did your mentor influence your intention to keep contributing to WordPress after the program?',
	'F3 - What would make you keep contributing?',
	'F3 - One example of a contribution you are proud of',
	'F3 - New skills, knowledge or experiences you gained',
	'F3 - One main change that would improve the program',
	'F3 - May we share a quote about your experience publicly? If so, please share your thoughts below',
	'F3 - Yes, you can contact me about WordPress events, learning and skill building opportunities, and career opportunities.',
	// Created on 2 September 2026 for the Institutions module. The wording is the base's, down to
	// the colon after "Report", and it is what `bin/fixtures/feedback-table-fields.json` holds.
	'F3 - Report: my institution may list me in its semester report',
	'F3 - Report: my institution may quote my feedback in its semester report',
	'F3 - Mentor',
	'F4 - How far did you get?',
	'F4 - What stopped you?',
	'F4 - What could we have done differently?',
	'F4 - Would you consider coming back?',
	'Name',
	'Email',
	'Course',
);

/** The choices each single-select column offers, as the base holds them. */
$choices = array(
	'F1 - How clear was choosing your contribution and project?' => array( 'Very clear', 'Clear enough', 'Neutral', 'Somewhat unclear', 'Very unclear' ),
	'F1 - Are the course materials available in a language you are comfortable working in?' => array( 'Yes', 'Partly', 'No' ),
	'F2 - Do the required hours feel achievable?' => array( 'Yes', 'Unsure', 'No' ),
	'F3 - How likely are you to recommend WP Credits to another student?' => array( 'Unlikely', 'Neither likely nor unlikely', 'Likely' ),
	'F3 - How likely are you to keep contributing to WordPress?' => array( 'Unlikely', 'Neither likely nor unlikely', 'Likely' ),
	'F4 - How far did you get?' => array( 'Never started', 'Started the course', 'Chose a contribution', 'Started contributing' ),
	'F4 - What stopped you?' => array( 'Did not know where to start', 'No time', 'Not what I expected', 'Not enough support', 'Not relevant to my studies', 'Technical problems', 'Other' ),
	'F4 - Would you consider coming back?' => array( 'Yes', 'No', 'Maybe' ),
	'F3 - Report: my institution may list me in its semester report' => array( 'Yes, with my name', 'Yes, by my blog address only', 'No' ),
	'F3 - Report: my institution may quote my feedback in its semester report' => array( 'Yes, with my name', 'Yes, without my name', 'No' ),
);

$forms = WPCPM_Student_Feedback::forms();

echo "=== Every question writes to a column that exists ===\n";

$unknown = array();

foreach ( $forms as $key => $form ) {
	foreach ( array_keys( $form['fields'] ) as $name ) {
		if ( ! in_array( $name, $schema, true ) ) {
			$unknown[] = $key . ': ' . $name;
		}
	}

	if ( ! empty( $form['mentor'] ) && ! in_array( $form['mentor'], $schema, true ) ) {
		$unknown[] = $key . ' mentor: ' . $form['mentor'];
	}
}

ck( 'no question names a column the base does not have', $unknown, array() );
ck( 'all four forms are defined', array_keys( $forms ), array( 'f1', 'f2', 'f3', 'f4' ) );

// The counts the July 2026 proposal settled on. A question quietly added or dropped changes what
// the analysis can compare, so the number is asserted rather than left to drift.
ck( 'Form 1 asks nine questions', count( $forms['f1']['fields'] ), 9 );
ck( 'Form 2 asks nine questions', count( $forms['f2']['fields'] ), 9 );
ck( 'Form 3 asks eighteen, permissions included', count( $forms['f3']['fields'] ), 18 );
ck( 'Form 4 asks four', count( $forms['f4']['fields'] ), 4 );

echo "\n=== The retired questions stay retired ===\n";

// Each of these was dropped by the analysis for a stated reason - duplication, or the highest rate
// of empty answers. They still exist as columns, so nothing but this stops one being added back.
$retired = array(
	'How to make onboarding smoother',
	'Project/website progress satisfaction',
	'Additional resources, guidance, or support that would make you feel more effective',
	'Interaction with mentor pre-website',
	'Interaction with mentor post-website',
	'Why not likely recommend?',
	'Why not likely keep participating?',
	'Rate your mentor’s support',
);

$asked = array();

foreach ( $forms as $form ) {
	$asked = array_merge( $asked, array_keys( $form['fields'] ) );
}

ck( 'none of the eight retired questions is asked', array_values( array_intersect( $retired, $asked ) ), array() );

echo "\n=== The anchors really are the same question ===\n";

/*
 * The three anchors are the reason the surveys are split by stage at all: they repeat word for word
 * so a student's answers can be plotted over time. A label or a scale that differs between forms
 * makes the comparison meaningless, and nothing about the rendered page would look wrong.
 */
$anchor_specs = array();

foreach ( array( 'f1', 'f2', 'f3' ) as $key ) {
	$specs = array();

	foreach ( $forms[ $key ]['fields'] as $spec ) {
		if ( ! empty( $spec['anchor'] ) ) {
			$specs[] = array( $spec['label'], $spec['type'], $spec['max'], $spec['ends'] );
		}
	}

	$anchor_specs[ $key ] = $specs;
}

ck( 'three anchors in each of the three stage forms',
    array_map( 'count', $anchor_specs ), array( 'f1' => 3, 'f2' => 3, 'f3' => 3 ) );
ck( 'asked identically in Forms 1 and 2', $anchor_specs['f1'], $anchor_specs['f2'] );
ck( 'and identically in Form 3', $anchor_specs['f1'], $anchor_specs['f3'] );
ck( 'the exit survey has none - it asks a different thing entirely',
    count( array_filter( $forms['f4']['fields'], function ( $s ) { return ! empty( $s['anchor'] ); } ) ), 0 );

echo "\n=== The conditional follow-ups ===\n";

$conditionals = array();

foreach ( $forms as $key => $form ) {
	foreach ( $form['fields'] as $name => $spec ) {
		if ( empty( $spec['when'] ) ) {
			continue;
		}

		$conditionals[] = $name;

		foreach ( $spec['when'] as $rule ) {
			// A rule pointing at a question in another form - or at a column that was renamed -
			// never fires, so the follow-up would be hidden for everybody and nobody would notice.
			ck( sprintf( 'the rule on "%s" watches a question in the same form', $name ),
			    isset( $form['fields'][ $rule['field'] ] ), true );

			$trigger = $form['fields'][ $rule['field'] ] ?? array();

			if ( isset( $trigger['choices'] ) ) {
				ck( sprintf( '  and every value it waits for is a real choice (%s)', $rule['field'] ),
				    array_values( array_diff( $rule['values'], $trigger['choices'] ) ), array() );
			} elseif ( 'rating' === ( $trigger['type'] ?? '' ) ) {
				$max = (int) $trigger['max'];
				$bad = array_filter( $rule['values'], function ( $v ) use ( $max ) { return (int) $v < 1 || (int) $v > $max; } );

				ck( sprintf( '  and every value it waits for is on the scale (%s)', $rule['field'] ),
				    array_values( $bad ), array() );
			}
		}
	}
}

ck( 'exactly the two follow-ups the analysis asked for',
    $conditionals,
    array( 'F1* - What specifically slowed you down or was unclear?', 'F2* - What is making the hours hard to reach?' ) );

echo "\n=== Who is asked what ===\n";

ck( 'a student on the 150h track gets the three stage forms',
    WPCPM_Student_Feedback::forms_for( array( 'program' => 'In Sensei' ) ), array( 'f1', 'f2', 'f3' ) );
ck( 'so does one on the 50h track',
    WPCPM_Student_Feedback::forms_for( array( 'program' => 'In Sensei 50h' ) ), array( 'f1', 'f2', 'f3' ) );

// A graduate is asked the final form, not an exit survey: they did not leave, they finished.
ck( 'a graduate is not handed the exit survey',
    WPCPM_Student_Feedback::forms_for( array( 'program' => 'Graduate', 'is_past' => true ) ), array( 'f1', 'f2', 'f3' ) );
ck( 'somebody who dropped out is asked why, and only that',
    WPCPM_Student_Feedback::forms_for( array( 'program' => 'Dropped out', 'is_past' => true ) ), array( 'f4' ) );
ck( 'and so is anyone else who did not finish',
    WPCPM_Student_Feedback::forms_for( array( 'program' => 'Not moving forward', 'is_past' => true ) ), array( 'f4' ) );

echo "\n=== What may reach Airtable ===\n";

$rating = array( 'type' => 'rating', 'max' => 5 );

ck( 'a rating on the scale is kept', clean( '4', $rating ), array( true, 4 ) );
ck( 'the ends of the scale are on it', array( clean( '1', $rating ), clean( '5', $rating ) ), array( array( true, 1 ), array( true, 5 ) ) );
ck( 'nothing chosen clears it rather than failing', clean( '', $rating ), array( true, null ) );
ck( 'a six is refused', clean( '6', $rating ), array( false, null ) );
ck( 'a zero is refused', clean( '0', $rating ), array( false, null ) );
ck( 'and so is a word', clean( 'five', $rating ), array( false, null ) );

$select = array( 'type' => 'select', 'choices' => $choices['F2 - Do the required hours feel achievable?'] );

ck( 'a real choice is kept', clean( 'Unsure', $select ), array( true, 'Unsure' ) );
ck( 'no answer clears it', clean( '', $select ), array( true, null ) );

// The security-relevant one: a hand-edited form must not be able to add an option to the column,
// which is what Airtable does with `typecast` on and an unknown value.
ck( 'a value that is not on the list is refused', clean( 'Definitely not', $select ), array( false, null ) );
ck( 'and case matters, because Airtable\'s choices do', clean( 'unsure', $select ), array( false, null ) );

$checkbox = array( 'type' => 'checkbox' );

ck( 'a ticked consent box is true', clean( '1', $checkbox ), array( true, true ) );
// The half that matters: consent has to be withdrawable, and an unticked box posts nothing at all.
ck( 'an unticked one is false, not absent', clean( '', $checkbox ), array( true, false ) );

$text = array( 'type' => 'textarea' );

ck( 'an answer is kept', clean( '  Slack was slow  ', $text ), array( true, 'Slack was slow' ) );
ck( 'an emptied box clears it', clean( '', $text ), array( true, '' ) );
ck( 'a very long answer is cut rather than refused',
    strlen( clean( str_repeat( 'x', 6000 ), $text )[1] ), 5000 );
ck( 'an array where prose belongs is refused', clean( array( 'x' ), $text ), array( false, null ) );

echo "\n=== Form keys ===\n";

$keys = array();

foreach ( $forms as $form ) {
	foreach ( array_keys( $form['fields'] ) as $name ) {
		$keys[] = WPCPM_Student_Feedback::key( $name );
	}
}

ck( 'every question has a distinct key', count( array_unique( $keys ) ), count( $keys ) );
ck( 'keys are safe in a form name and an attribute selector', count( preg_grep( '/^[a-z0-9]+$/', $keys ) ), count( $keys ) );

// The two forms whose columns differ only by their `F1`/`F2` prefix would collide under a scheme
// that stripped it, and the answers would be written to the wrong stage.
ck( 'the anchors of two stages do not share a key',
    WPCPM_Student_Feedback::key( 'F1- Overall experience so far' ) === WPCPM_Student_Feedback::key( 'F2 - Overall experience so far' ),
    false );

echo "\n=== One stage at a time ===\n";

/*
 * A form appears once the one before it is finished. The surveys are meant to be answered *at* each
 * stage - three repeated questions only mean something if the answers are months apart - and a
 * student who opens all three on their last day gives three copies of one opinion.
 *
 * The rule is asserted through `unlocked()` rather than through the rendered page, because what is
 * being checked is which forms a student can reach, and that is a decision, not a layout.
 */

/**
 * Answers that finish a form, with the conditional included only when it applies.
 *
 * @param string $key   Form key.
 * @param array  $forms All forms.
 * @param array  $skip  Column names to leave blank.
 * @return array
 */
function fill( $key, array $forms, array $skip = array() ) {
	$out = array();

	foreach ( $forms[ $key ]['fields'] as $name => $spec ) {
		if ( in_array( $name, $skip, true ) ) {
			continue;
		}

		if ( isset( $spec['group'] ) && 'permissions' === $spec['group'] ) {
			continue;
		}

		// The follow-ups are only asked when the answer above them was poor. Left blank here, and
		// the ratings below are deliberately good, so they do not apply.
		if ( ! empty( $spec['when'] ) ) {
			continue;
		}

		$type = isset( $spec['type'] ) ? $spec['type'] : 'textarea';

		if ( 'rating' === $type ) {
			$out[ $name ] = 4;
		} elseif ( 'select' === $type ) {
			$out[ $name ] = $spec['choices'][0];
		} else {
			$out[ $name ] = 'an answer';
		}
	}

	return $out;
}

$stages = array( 'f1', 'f2', 'f3' );

ck( 'with nothing answered, only the first form is open',
    WPCPM_Student_Feedback::unlocked( $stages, $forms, array() ), array( 'f1' ) );

$part = fill( 'f1', $forms );
array_pop( $part );

ck( 'a part-finished first form does not open the second',
    WPCPM_Student_Feedback::unlocked( $stages, $forms, $part ), array( 'f1' ) );

$one = fill( 'f1', $forms );

ck( 'finishing the first opens the second, and only the second',
    WPCPM_Student_Feedback::unlocked( $stages, $forms, $one ), array( 'f1', 'f2' ) );

$two = $one + fill( 'f2', $forms );

ck( 'finishing the second opens the third',
    WPCPM_Student_Feedback::unlocked( $stages, $forms, $two ), array( 'f1', 'f2', 'f3' ) );

// The conditional is the case that would otherwise lock a student out for ever: it is not asked, so
// it cannot be answered, so a form that counted it would never be finished.
$low = fill( 'f1', $forms );
$low['F1 - How easy was it to get started?'] = 1;

ck( 'a poor answer asks the follow-up, and the form is unfinished until it is answered',
    WPCPM_Student_Feedback::unlocked( $stages, $forms, $low ), array( 'f1' ) );

$low['F1* - What specifically slowed you down or was unclear?'] = 'The Slack invite took a week.';

ck( 'answering the follow-up finishes it',
    WPCPM_Student_Feedback::unlocked( $stages, $forms, $low ), array( 'f1', 'f2' ) );

// Form 3's permissions say they are optional. A student who declines both has still finished.
$all = $two + fill( 'f3', $forms );

ck( 'the optional permissions are not required to finish the last form',
    WPCPM_Student_Feedback::is_complete( $forms['f3'], $all ), true );

// Never take away a form somebody has already written in.
$stranded = array( 'F2 - Overall experience so far' => 3 );

ck( 'a form already started stays open even with the one before it unfinished',
    WPCPM_Student_Feedback::unlocked( $stages, $forms, $stranded ), array( 'f1', 'f2' ) );

// The exit survey is on its own list and waits for nothing.
ck( 'the exit survey is never gated',
    WPCPM_Student_Feedback::unlocked( array( 'f4' ), $forms, array() ), array( 'f4' ) );

echo "\n=== The two questions the semester report reads ===\n";

$list_column  = 'F3 - Report: my institution may list me in its semester report';
$quote_column = 'F3 - Report: my institution may quote my feedback in its semester report';
$f3           = $forms['f3']['fields'];

ck( 'both are asked, in the last form', array( isset( $f3[ $list_column ] ), isset( $f3[ $quote_column ] ) ), array( true, true ) );
ck( 'and both are in the permissions box, which is what fences them off',
    array( $f3[ $list_column ]['group'], $f3[ $quote_column ]['group'] ), array( 'permissions', 'permissions' ) );

/*
 * The choices, against the fixture the base itself was read into. `update_records()` sends no
 * `typecast`, so a choice spelled any other way is a 422 for the whole record: the student is told
 * their answers could not be sent, and the eight real answers on the same form go down with the
 * permission they were trying to give.
 */
$fixture = json_decode( (string) file_get_contents( __DIR__ . '/fixtures/feedback-table-fields.json' ), true );
$pinned  = isset( $fixture['choices'] ) ? $fixture['choices'] : array();

ck( 'the listing choices are the base\'s, byte for byte',
    $f3[ $list_column ]['choices'], isset( $pinned[ $list_column ] ) ? $pinned[ $list_column ] : null );
ck( 'and so are the quoting choices',
    $f3[ $quote_column ]['choices'], isset( $pinned[ $quote_column ] ) ? $pinned[ $quote_column ] : null );

// The label is what the student actually reads, and the column name is written from the school's
// side ("my institution may list me"). Asked back in the second person it is a question about the
// person answering it, which is what a consent question has to be.
ck( 'each is asked as a question, of the person whose name it is',
    array_map(
        function ( $spec ) {
            return '?' === substr( $spec['label'], -1 ) && false !== strpos( $spec['label'], 'your institution' );
        },
        array( $f3[ $list_column ], $f3[ $quote_column ] )
    ),
    array( true, true ) );

// The report is a document, not a survey: a permission left blank must not read as an unfinished
// form, or the student is nagged for an answer they have deliberately not given.
ck( 'neither counts towards finishing the form', WPCPM_Student_Feedback::is_complete( $forms['f3'], $all ), true );

echo "\n=== Which of several rows for one address is this student's ===\n";

define( 'STUDENT', 7 );
define( 'MANAGER', 3 );
define( 'HERE', 'recUEK000000000AA' );
define( 'THERE', 'recAGH000000000BB' );

$GLOBALS['opts']['wpcpm_settings'] = array(
	'api_token'      => 'pat-test',
	'base_id'        => 'appTest',
	'feedback_table' => 'tblFeedback',
);

/** A canned HTTP API response, in the shape `wp_remote_request()` returns. */
function response( $code, array $body = array() ) {
	return array( 'response' => array( 'code' => $code ), 'headers' => array(), 'body' => json_encode( $body ) );
}

/** The student's cached program row: the address every one of these lookups is keyed on. */
function program_row() {
	return array( 'email' => 'ana@institution-3.example', 'name' => 'Ana Nowak', 'program' => 'In Sensei' );
}

/** One Feedback row as Airtable returns it, with or without an institution link. */
function row( $id, $institution = '' ) {
	$fields = array( 'Email' => 'ana@institution-3.example' );

	if ( '' !== $institution ) {
		$fields['Institution'] = array( $institution );
	}

	return array( 'id' => $id, 'fields' => $fields );
}

/**
 * Look the student's row up from scratch over canned responses.
 *
 * The remembered record ID is cleared first: it short-circuits the lookup, which is the whole
 * point of it, and would make every case here return the answer from the case before.
 *
 * @param string $institution What the site says the student's institution is, or ''.
 * @param array  $rows        What the address lookup returns.
 * @param bool   $create      Whether a row may be created.
 * @param array  $created     What the create call returns.
 * @return string|WP_Error
 */
function lookup( $institution, array $rows, $create = false, array $created = array() ) {
	$GLOBALS['umeta'][ STUDENT ] = array( 'wpcpm_student_program' => program_row() );

	if ( '' !== $institution ) {
		$GLOBALS['umeta'][ STUDENT ]['wpcpm_student_institution'] = $institution;
	}

	$GLOBALS['sent']  = array();
	$GLOBALS['queue'] = array( response( 200, array( 'records' => $rows ) ) );

	if ( $create ) {
		$GLOBALS['queue'][] = response( 200, array( 'records' => $created ) );
	}

	return WPCPM_Student_Feedback::record_for( new WP_User( STUDENT ), program_row(), $create );
}

/** The fields one of the recorded requests carried. */
function sent_fields( $i ) {
	$body = json_decode( $GLOBALS['sent'][ $i ]['args']['body'], true );

	return isset( $body['records'][0]['fields'] ) ? $body['records'][0]['fields'] : array();
}

ck( 'one row, and it is the answer', lookup( HERE, array( row( 'recFB0000000000AA', HERE ) ) ), 'recFB0000000000AA' );
ck( 'looked up in one request', count( $GLOBALS['sent'] ), 1 );

// The extra column rides along on the request that was being made anyway. A second read to find
// out which duplicate is which would be a second call to a base with a five-a-second ceiling, on a
// page a student is waiting on.
ck( 'which asked for Institution alongside Email',
    (bool) preg_match( '/fields%5B%5D=Email&fields%5B%5D=Institution/', $GLOBALS['sent'][0]['url'] ), true );

// The case this rule exists for. A consent written to a row linked to another school is never read
// by the report that wanted it, so the student is left out of a report they said yes to.
ck( 'among duplicates, the row linked to this student\'s own institution wins',
    lookup( HERE, array( row( 'recFB0000000000AA', THERE ), row( 'recFB0000000000BB', HERE ) ) ), 'recFB0000000000BB' );

// An unlinked row is kept by every institution's report, so it is the next best thing.
ck( 'failing that, a row with no link at all beats one linked elsewhere',
    lookup( HERE, array( row( 'recFB0000000000AA', THERE ), row( 'recFB0000000000BB' ) ) ), 'recFB0000000000BB' );

ck( 'with nothing to prefer, the first row is still the answer',
    lookup( HERE, array( row( 'recFB0000000000AA', THERE ), row( 'recFB0000000000BB', THERE ) ) ), 'recFB0000000000AA' );

ck( 'and a student the site cannot place keeps the old behaviour',
    lookup( '', array( row( 'recFB0000000000AA', THERE ), row( 'recFB0000000000BB' ) ) ), 'recFB0000000000AA' );

ck( 'the row it settled on is remembered, so this is one lookup per student ever',
    $GLOBALS['umeta'][ STUDENT ]['wpcpm_feedback_record'], 'recFB0000000000AA' );

echo "\n=== A new row is linked to the institution on the way in ===\n";

$made = lookup( HERE, array(), true, array( array( 'id' => 'recFB0000000000CC' ) ) );

ck( 'the row is created', $made, 'recFB0000000000CC' );
ck( 'with the institution linked, as a record ID in an array', sent_fields( 1 )['Institution'], array( HERE ) );
ck( 'and the rest of the row as before',
    array_diff_key( sent_fields( 1 ), array( 'Institution' => 1 ) ),
    array( 'Name' => 'Ana Nowak', 'Email' => 'ana@institution-3.example', 'Course' => 'In Sensei' ) );

// An unlinked row is read by every institution's report. That is the pre-existing state of 834
// rows and is not this module's to change, but a row it creates itself has no such excuse - so the
// only reason to leave the link out is not knowing where the student belongs.
$made = lookup( '', array(), true, array( array( 'id' => 'recFB0000000000DD' ) ) );

ck( 'a student with no institution on file creates a row with no link',
    array_key_exists( 'Institution', sent_fields( 1 ) ), false );

// A name in the link column would be refused for the whole record, taking the row with it.
$GLOBALS['umeta'][ STUDENT ]                                 = array( 'wpcpm_student_program' => program_row() );
$GLOBALS['umeta'][ STUDENT ]['wpcpm_student_institution']    = 'Uniwersytet Przykładowy';
$GLOBALS['sent']                                             = array();
$GLOBALS['queue']                                            = array(
	response( 200, array( 'records' => array() ) ),
	response( 200, array( 'records' => array( array( 'id' => 'recFB0000000000EE' ) ) ) ),
);

WPCPM_Student_Feedback::record_for( new WP_User( STUDENT ), program_row(), true );

ck( 'and so does one whose stamp is a name rather than a record ID',
    array_key_exists( 'Institution', sent_fields( 1 ) ), false );

echo "\n=== The remembered row is believed only when it was chosen with what the site knows now ===\n";

/*
 * Every student who opened the feedback section before `preferred()` existed carries a stamp
 * chosen by "the first row Airtable returned". For the fifty duplicated addresses that is a
 * coin toss, and a stamp read before `preferred()` runs means `preferred()` never runs for the
 * people it exists for: a withdrawal typed by the student landed on the other school's row while
 * their own school's report went on reading the row that said yes. So the stamp is re-resolved,
 * once, when the placement it was made with differs from the placement the site holds now.
 */

// An old stamp pointing at the other school's row, no record of what it was chosen with, and
// a student the site can now place: one lookup, this school's row wins, both stamps written.
$GLOBALS['umeta'][ STUDENT ] = array(
	'wpcpm_student_program'     => program_row(),
	'wpcpm_student_institution' => HERE,
	'wpcpm_feedback_record'     => 'recFB0000000000BB',
);
$GLOBALS['queue'] = array( response( 200, array( 'records' => array( row( 'recFB0000000000BB', THERE ), row( 'recFB0000000000AA', HERE ) ) ) ) );

$got = WPCPM_Student_Feedback::record_for( new WP_User( STUDENT ), program_row() );

ck( 'a stale stamp on a placed student is resolved again rather than believed', $got, 'recFB0000000000AA' );
ck( 'and the lookup was actually made', count( $GLOBALS['queue'] ), 0 );
ck( 'the new stamp names this school\'s row', $GLOBALS['umeta'][ STUDENT ]['wpcpm_feedback_record'], 'recFB0000000000AA' );
ck( 'and records the placement it was chosen with', $GLOBALS['umeta'][ STUDENT ]['wpcpm_feedback_record_for'], HERE );

// The same student again: the stamp matches the placement, so no read is spent.
$GLOBALS['queue'] = array();
ck( 'a stamp made with the current placement is believed without a lookup',
    WPCPM_Student_Feedback::record_for( new WP_User( STUDENT ), program_row() ), 'recFB0000000000AA' );

// A student the site cannot place keeps whatever stamp they have: there is nothing to prefer.
$GLOBALS['umeta'][ STUDENT ] = array(
	'wpcpm_student_program' => program_row(),
	'wpcpm_feedback_record' => 'recFB0000000000BB',
);
$GLOBALS['queue'] = array();
ck( 'an unplaced student\'s stamp stands, and costs no read',
    WPCPM_Student_Feedback::record_for( new WP_User( STUDENT ), program_row() ), 'recFB0000000000BB' );

// Placed somewhere else since: the stamp was chosen against THERE and the site now says HERE.
$GLOBALS['umeta'][ STUDENT ] = array(
	'wpcpm_student_program'     => program_row(),
	'wpcpm_student_institution' => HERE,
	'wpcpm_feedback_record'     => 'recFB0000000000BB',
	'wpcpm_feedback_record_for' => THERE,
);
$GLOBALS['queue'] = array( response( 200, array( 'records' => array( row( 'recFB0000000000BB', THERE ), row( 'recFB0000000000AA', HERE ) ) ) ) );
ck( 'a stamp chosen against a different placement is resolved again',
    WPCPM_Student_Feedback::record_for( new WP_User( STUDENT ), program_row() ), 'recFB0000000000AA' );

// The address has no row at all any more: the stamp is not evidence, and a reader gets "none".
$GLOBALS['umeta'][ STUDENT ] = array(
	'wpcpm_student_program'     => program_row(),
	'wpcpm_student_institution' => HERE,
	'wpcpm_feedback_record'     => 'recFB0000000000BB',
);
$GLOBALS['queue'] = array( response( 200, array( 'records' => array() ) ) );
$none = WPCPM_Student_Feedback::record_for( new WP_User( STUDENT ), program_row() );
ck( 'a stamp for a row that no longer exists is not returned as if it did', is_wp_error( $none ) && 'wpcpm_feedback_none' === $none->get_error_code(), true );

echo "\n=== A permission is the student's own to give ===\n";

/**
 * Post Form 3 as somebody, and report what reached Airtable.
 *
 * @param int   $actor   Who is logged in.
 * @param bool  $manage  Whether they hold the manage capability.
 * @param array $answers Column name => posted value.
 * @param bool  $expect  Whether a write is expected, so a response is queued for it.
 * @param string $form   Which form is being sent.
 * @return string The flash status the actor was left with.
 */
function post_form( $actor, $manage, array $answers, $expect = true, $form = 'f3' ) {
	$GLOBALS['uid']   = $actor;
	$GLOBALS['caps']  = $manage;
	$GLOBALS['sent']  = array();
	$GLOBALS['queue'] = $expect ? array( response( 200, array( 'records' => array( array( 'id' => 'recFB0000000000AA' ) ) ) ) ) : array();
	$GLOBALS['redirect'] = '';

	// The row is already known, so the save is one PATCH and nothing else: what is being checked
	// here is what that PATCH carries, not how the row was found. The stamp is left where a
	// previous case put it, because whether a save rewrites it is one of the things being checked.
	$stamp = isset( $GLOBALS['umeta'][ STUDENT ]['wpcpm_report_permissions'] )
		? $GLOBALS['umeta'][ STUDENT ]['wpcpm_report_permissions']
		: null;

	$GLOBALS['umeta'][ STUDENT ] = array(
		'wpcpm_student_program'     => program_row(),
		'wpcpm_student_institution' => HERE,
		'wpcpm_feedback_record'     => 'recFB0000000000AA',
		// Chosen with the placement above, so the stamp is believed and the save is one PATCH.
		'wpcpm_feedback_record_for' => HERE,
	);

	if ( null !== $stamp ) {
		$GLOBALS['umeta'][ STUDENT ]['wpcpm_report_permissions'] = $stamp;
	}

	// The row's answers before the save, from the record cache, so the save reads nothing first: Form 3's state before
	// it is what decides whether it was finished by it (1.123.95). Empty, as for a student who has answered nothing yet.
	$GLOBALS['opts'][ 'T_wpcpm_feedback_' . md5( 'recFB0000000000AA' ) ] = array();

	unset( $GLOBALS['umeta'][ MANAGER ] );

	$posted = array();

	foreach ( $answers as $column => $value ) {
		$posted[ WPCPM_Student_Feedback::key( $column ) ] = $value;
	}

	$_POST = array( 'student' => (string) STUDENT, 'form' => $form, 'feedback' => $posted );

	try {
		WPCPM_Student_Feedback::handle_save();
	} catch ( Left $e ) {
		// Where the handler meant to end.
	}

	$pending = isset( $GLOBALS['umeta'][ $actor ]['wpcpm_flash'] ) ? $GLOBALS['umeta'][ $actor ]['wpcpm_flash'] : array();

	return isset( $pending['feedback'] ) ? (string) $pending['feedback'] : '';
}

/** What the PATCH this save sent carried, or an empty array when it sent none. */
function written() {
	return empty( $GLOBALS['sent'] ) ? array() : sent_fields( 0 );
}

$proud   = 'F3 - One example of a contribution you are proud of';
$contact = 'F3 - Yes, you can contact me about WordPress events, learning and skill building opportunities, and career opportunities.';

// What a browser actually sends for Form 3: every select posts, whether or not it was touched, and
// the ticked checkbox posts a 1. The permissions box travels as a whole, which is why the stamp
// below can be replaced rather than merged.
$answers = array(
	$proud        => 'I fixed a broken link in the docs.',
	$list_column  => 'Yes, with my name',
	$quote_column => 'Yes, without my name',
	$contact      => '1',
);

$GLOBALS['forgotten'] = array();

ck( 'the student\'s own save goes through', post_form( STUDENT, false, $answers ), 'feedback-saved' );

$cells = written();

ck( 'and carries both permissions, spelled as the base spells them',
    array( $cells[ $list_column ], $cells[ $quote_column ] ),
    array( 'Yes, with my name', 'Yes, without my name' ) );
ck( 'along with the answer above them', $cells[ $proud ], 'I fixed a broken link in the docs.' );

// The stamp: what was said, the wording it was said to, and when. Airtable stays the authority on
// what may be printed; this is the site's record that the question was asked at all.
$stamp = $GLOBALS['umeta'][ STUDENT ]['wpcpm_report_permissions'];

ck( 'the answers are stamped on the student', $stamp['answers'][ $list_column ], 'Yes, with my name' );
ck( 'with the wording they were shown, not the column name',
    $stamp['wording'][ $list_column ], $forms['f3']['fields'][ $list_column ]['label'] );
ck( 'and a time', is_int( $stamp['time'] ) && $stamp['time'] > 0, true );

// The whole box, not only the two the report reads: they are asked together, and half a record of
// what somebody agreed to is worse than none.
ck( 'every permission the box carried is in it',
    array_keys( $stamp['answers'] ), array( $contact, $list_column, $quote_column ) );

// The withdrawal has to reach a report that was generated before it. The report caches what it read
// from Airtable for five minutes per institution, which is exactly long enough to print a name
// somebody has just taken back.
ck( 'and saving it expires that institution\'s cached report reads, and only that one\'s',
    $GLOBALS['forgotten'], array( HERE ) );

$GLOBALS['forgotten'] = array();

// Form 1 has no permissions box at all, so it stamps nothing and expires nothing. The stamp from
// the save above has to survive it: an earlier consent is not withdrawn by answering a later
// question about something else.
post_form( STUDENT, false, array( 'F1 - What helped you most in getting started?' => 'The Slack channel.' ), true, 'f1' );

ck( 'a form with no permissions box expires nothing', $GLOBALS['forgotten'], array() );
ck( 'and leaves the stamp where it was',
    $GLOBALS['umeta'][ STUDENT ]['wpcpm_report_permissions'], $stamp );

// The call this test stands in for is the report's, and the two halves were written in parallel: a
// method renamed on that side would leave a withdrawal sitting behind a cache nobody expires, with
// every test here still green.
$report_file = __DIR__ . '/../includes/modules/class-wpcpm-semester-report.php';

if ( file_exists( $report_file ) ) {
	ck( 'the report really does offer the forget() this module calls',
	    (bool) preg_match( '/public static function forget\(/', (string) file_get_contents( $report_file ) ), true );
}

echo "\n=== The negative: a manager may fill in the form, never the permissions ===\n";

// The student's own stamp is cleared first, so "nothing was stamped" means nothing at all rather
// than an answer from an earlier case still standing.
unset( $GLOBALS['umeta'][ STUDENT ]['wpcpm_report_permissions'] );

$status = post_form( MANAGER, true, $answers );
$cells  = written();

ck( 'the manager\'s save is accepted', $status, 'feedback-not-yours' );
ck( 'and it says which part was not', is_array( WPCPM_Student_Feedback::message( $status ) ), true );
ck( 'the answer they were entitled to type in is written', $cells[ $proud ], 'I fixed a broken link in the docs.' );
ck( 'the listing permission is not', array_key_exists( $list_column, $cells ), false );
ck( 'nor the quoting one', array_key_exists( $quote_column, $cells ), false );
ck( 'and nothing is stamped on the student',
    isset( $GLOBALS['umeta'][ STUDENT ]['wpcpm_report_permissions'] ), false );

// The checkbox is the trap: an absent one reads as "unticked" everywhere else in this handler, so
// a manager saving a form they were shown with the box disabled would withdraw a consent by
// touching nothing at all.
ck( 'a standing consent the manager was not shown is not withdrawn',
    array_key_exists( $contact, $cells ), false );

// A student's own save still reads the absent checkbox as false, which is what makes the consent
// withdrawable at all: unticking a box posts nothing, so silence from the person it belongs to has
// to mean no.
$unticked = $answers;
unset( $unticked[ $contact ] );

post_form( STUDENT, false, $unticked );

ck( 'while the student\'s own save can still withdraw it', written()[ $contact ], false );

$status = post_form( MANAGER, true, array( $list_column => 'Yes, with my name' ), false );

ck( 'a post carrying nothing but somebody else\'s permission writes nothing at all',
    array( $status, count( $GLOBALS['sent'] ) ), array( 'feedback-not-yours', 0 ) );

// The oldest field in the box is under the same rule, and it is the one that matters most: the
// semester report prints this text as the student's own words, in quotation marks, in a document
// their university sends out. Typed in by somebody else it would be words put in their mouth.
$quote_text = 'F3 - May we share a quote about your experience publicly? If so, please share your thoughts below';

post_form( MANAGER, true, array( $proud => 'Typed up from the paper form.', $quote_text => 'She said it was great.' ) );

ck( 'a quote typed in by a manager never reaches the row', array_key_exists( $quote_text, written() ), false );
ck( 'though the answer beside it does', written()[ $proud ], 'Typed up from the paper form.' );

// The named flash is not cried wolf: a manager saving the rest of the form gets the ordinary
// "saved", or they would learn to ignore the message that matters.
ck( 'a manager who touched no permission is simply told it saved',
    post_form( MANAGER, true, array( $proud => 'Typed up from the paper form.' ) ), 'feedback-saved' );

echo "\n=== And the form says so before they try ===\n";

/**
 * How one question is rendered: editable, disabled, or not there at all.
 *
 * @param string $html   The rendered page.
 * @param string $column Airtable column name.
 * @return string
 */
function control_for( $html, $column ) {
	$key = WPCPM_Student_Feedback::key( $column );

	if ( ! preg_match( '/<(select|textarea|input)[^>]*(name="feedback\[' . preg_quote( $key, '/' ) . '\]")([^>]*)>/', $html, $m ) ) {
		return 'missing';
	}

	return false !== strpos( $m[3], 'disabled' ) ? 'disabled' : 'editable';
}

/** Draw the Report Card's feedback section as somebody. */
function render_as( $actor, $manage, array $values ) {
	$GLOBALS['uid']              = $actor;
	$GLOBALS['caps']             = $manage;
	$GLOBALS['sent']             = array();
	$GLOBALS['queue']            = array();
	$GLOBALS['umeta'][ STUDENT ] = array(
		'wpcpm_student_program'     => program_row(),
		'wpcpm_student_institution' => HERE,
		'wpcpm_feedback_record'     => 'recFB0000000000AA',
		// Chosen with the placement above, so the stamp is believed and the save is one PATCH.
		'wpcpm_feedback_record_for' => HERE,
	);

	// Seeded straight into the record cache, so drawing the page makes no request at all.
	$GLOBALS['opts'][ 'T_wpcpm_feedback_' . md5( 'recFB0000000000AA' ) ] = $values;
	if ( $read_fails ) {
		unset( $GLOBALS['opts'][ 'T_wpcpm_feedback_' . md5( 'recFB0000000000AA' ) ] );
		$GLOBALS['queue'] = array_fill( 0, 4, response( 500, array( 'error' => 'EXAMPLE_READ_FAILED' ) ) );
	}

	ob_start();
	WPCPM_Student_Feedback::render( new WP_User( STUDENT ), program_row() );

	return (string) ob_get_clean();
}

$answered = $two + fill( 'f3', $forms );
$own      = render_as( STUDENT, false, $answered );
$theirs   = render_as( MANAGER, true, $answered );

// The whole form, as the student reads it in the Report form view and in the section that view draws it in, for the
// layout harness: its scales and dropdowns beside their questions while the frame's main area is wide, one column once
// it is narrow, whatever the window.
if ( function_exists( 'wpcpm_layout_keep' ) ) {
	wpcpm_layout_keep( 'Student Report Card, the feedback forms in the Report form view', '<div class="wpcpm-dashboard wpcpm-student wpcpm-student--report"><div class="wpcpm-module wpcpm-module--forms" id="wpcpm-module-forms"><section class="wpcpm-student__section wpcpm-student__links wpcpm-student__links--report" id="wpcpm-report-form"><h3 class="wpcpm-student__heading">Report form</h3>' . $own . '</section></div></div>', 'student' );
}

ck( 'the student may answer both', array( control_for( $own, $list_column ), control_for( $own, $quote_column ) ),
    array( 'editable', 'editable' ) );
ck( 'a manager may not', array( control_for( $theirs, $list_column ), control_for( $theirs, $quote_column ) ),
    array( 'disabled', 'disabled' ) );

// The rest of the form stays theirs to fill in: this is a fence around consent, not a read-only
// page. A manager typing up a paper survey is the reason the capability includes them.
ck( 'while the questions above stay editable for both',
    array( control_for( $own, $proud ), control_for( $theirs, $proud ) ), array( 'editable', 'editable' ) );

// Grayed-out boxes with no explanation read as a bug, and the next thing that happens is somebody
// asking the student to send their password.
ck( 'and the page says why, rather than leaving grey boxes to be puzzled over',
    array(
        false !== strpos( $theirs, 'Only the student can answer these' ),
        false !== strpos( $own, 'Only the student can answer these' ),
    ),
    array( true, false ) );

// The promise this section makes to the student is qualified in the same breath, because the
// permissions box is the one place an answer here reaches the institution.
ck( 'the intro names the exception to "your institution does not see them"',
    false !== strpos( $own, 'The one exception is the permissions box' ), true );

echo "\n=== The quote in the permissions box keeps its backslashes ===\n";

// User meta unslashes what it is handed, as core's does, and the box is read unslashed (WordPress
// hands it over slashed, as posted here): the stamp keeps a backslash only as a slashed copy.
$share = 'F3 - May we share a quote about your experience publicly? If so, please share your thoughts below';
$typed = 'I kept my notes in C:\drafts\wp, two \\\\ in a row, and called it "the patch".';

unset( $GLOBALS['umeta'][ STUDENT ]['wpcpm_report_permissions'] );
ck( 'a save with the quote goes through', post_form( STUDENT, false, array_merge( $answers, array( $share => wp_slash( $typed ) ) ) ), 'feedback-saved' );
ck( 'and the stamp keeps it exactly as typed', $GLOBALS['umeta'][ STUDENT ]['wpcpm_report_permissions']['answers'][ $share ] ?? null, $typed );

echo "\n=== A refused form keeps its answers, and a saved one says so inside itself (1.123.58) ===\n";

require_once __DIR__ . '/../includes/class-wpcpm-form-errors.php';

/**
 * Send a form as the student, Airtable answering the write with `$code`.
 *
 * @param array  $answers Column name => posted value.
 * @param string $form    Which form.
 * @param int    $code    What Airtable answers the write with.
 * @return string Where the handler sent the student.
 */
function feedback_post( array $answers, $form, $code ) {
	$GLOBALS['uid']      = STUDENT;
	$GLOBALS['caps']     = false;
	$GLOBALS['sent']     = array();
	$GLOBALS['redirect'] = '';
	$GLOBALS['queue']    = array( response( $code, 200 === $code ? array( 'records' => array( array( 'id' => 'recFB0000000000AA' ) ) ) : array( 'error' => array( 'type' => 'INVALID_VALUE_FOR_COLUMN', 'message' => 'Refused.' ) ) ) );

	$GLOBALS['umeta'][ STUDENT ] = array(
		'wpcpm_student_program'     => program_row(),
		'wpcpm_student_institution' => HERE,
		'wpcpm_feedback_record'     => 'recFB0000000000AA',
		'wpcpm_feedback_record_for' => HERE,
	);

	// As in post_form(): the answers before the save come from the record cache (1.123.95).
	$GLOBALS['opts'][ 'T_wpcpm_feedback_' . md5( 'recFB0000000000AA' ) ] = array();

	$posted = array();

	// Slashed, as WordPress hands a post over.
	foreach ( $answers as $column => $value ) {
		$posted[ WPCPM_Student_Feedback::key( $column ) ] = wp_slash( $value );
	}

	$_POST = array( 'student' => (string) STUDENT, 'form' => $form, 'feedback' => $posted );

	try {
		WPCPM_Student_Feedback::handle_save();
	} catch ( Left $e ) {
		return $e->getMessage();
	}

	return '';
}

/**
 * The section as the next request draws it, from `$stored` on the record: an Administrator's fresh
 * account holding the student's pending flash, since the flash memoizes per request.
 *
 * @param array $stored Column name => the answer on the record.
 * @return string
 */
function feedback_page( array $stored ) {
	static $next = 900;

	++$next;

	$flash                     = $GLOBALS['umeta'][ STUDENT ]['wpcpm_flash'] ?? null;
	$GLOBALS['umeta'][ $next ] = null === $flash ? array() : array( 'wpcpm_flash' => $flash );
	$page                      = render_as( $next, true, $stored );

	return $page;
}

/** One form's disclosure, opening tag to its close. */
function disclosure( $html, $key ) {
	$at = strpos( $html, 'id="wpcpm-feedback-' . $key . '"' );

	if ( false === $at ) {
		return '';
	}

	$start = strrpos( substr( $html, 0, $at ), '<details' );

	return substr( $html, $start, strpos( $html, '</details>', $at ) + 10 - $start );
}

$fifteen = array();
$n       = 0;

foreach ( $forms['f3']['fields'] as $column => $spec ) {
	$type = isset( $spec['type'] ) ? $spec['type'] : 'textarea';

	if ( 'checkbox' === $type || ( 'select' === $type && isset( $spec['group'] ) && 'permissions' === $spec['group'] ) ) {
		continue;
	}

	++$n;

	if ( 'rating' === $type ) {
		$fifteen[ $column ] = (string) ( 1 + $n % 5 );
	} elseif ( 'select' === $type ) {
		$fifteen[ $column ] = $spec['choices'][ count( $spec['choices'] ) - 1 ];
	} else {
		$fifteen[ $column ] = 'Typed answer ' . $n . ', with a "quote" and C:\path.';
	}
}

$went = feedback_post( $fifteen, 'f3', 422 );
$page = feedback_page( $two );
$f3   = disclosure( $page, 'f3' );

$held = array();

foreach ( $fifteen as $column => $value ) {
	$key  = WPCPM_Student_Feedback::key( $column );
	$type = isset( $forms['f3']['fields'][ $column ]['type'] ) ? $forms['f3']['fields'][ $column ]['type'] : 'textarea';

	if ( 'rating' === $type ) {
		$held[] = 1 === preg_match( '/name="feedback\[' . $key . '\]" value="' . preg_quote( $value, '/' ) . '" checked="checked"/', $f3 );
	} elseif ( 'select' === $type ) {
		$held[] = false !== strpos( substr( $f3, (int) strpos( $f3, 'name="feedback[' . $key . ']"' ) ), '<option value="' . esc_attr( $value ) . '" selected="selected">' );
	} else {
		$held[] = false !== strpos( $f3, 'name="feedback[' . $key . ']"' ) && false !== strpos( $f3, '>' . esc_textarea( $value ) . '</textarea>' );
	}
}

ck( 'a refused feedback form keeps its fifteen answers and comes back open with its status inside',
	array(
		count( $fifteen ),
		array_values( array_unique( $held ) ),
		substr( $went, -strlen( '#wpcpm-feedback-f3' ) ),
		1 === preg_match( '/^<details class="wpcpm-report__disclosure wpcpm-feedback" id="wpcpm-feedback-f3" open>/', $f3 ),
		false !== strpos( $f3, 'Airtable did not take your answers.' ),
	),
	array( 15, array( true ), '#wpcpm-feedback-f3', true, true ) );

ck( 'the Airtable refusal says the answers are still in the form',
	array(
		false !== strpos( $page, 'Airtable did not take your answers. They are still in the form below: send it again in a moment.' ),
		strpos( $page, 'Nothing has been lost' ),
		WPCPM_Student_Feedback::message( 'feedback-refused' )[1],
	),
	array( true, false, 'Airtable did not take your answers. They are still in the form below: send it again in a moment.' ) );
ck( 'and the refusal is an alert in the error tone, carrying data-wpcpm-card-message, so the page moves the focus to it, as the hours box does',
	array(
		false !== strpos( $page, '<p class="wpcpm-calls__message wpcpm-calls__message--error is-error" role="alert" tabindex="-1" data-wpcpm-card-message>Airtable did not take your answers. They are still in the form below: send it again in a moment.</p>' ),
		false !== strpos( $page, 'role="status">Airtable did not take your answers.' ),
	),
	array( true, false ) );

// Every other error-toned outcome is an alert focused on load too (1.123.58, trial T12): here the one
// a student whose program record cannot be matched is given. The flash as the handler leaves it.
$GLOBALS['umeta'][ STUDENT ]['wpcpm_flash'] = array( 'feedback' => 'feedback-failed', 'feedback-form' => 'f3' );
$failed_page = feedback_page( $two );
ck( 'an unmatched record\'s outcome is an alert in the error tone, carrying data-wpcpm-card-message, and no status',
	array(
		false !== strpos( $failed_page, '<p class="wpcpm-calls__message wpcpm-calls__message--error is-error" role="alert" tabindex="-1" data-wpcpm-card-message>Your feedback could not be matched to your program record, so nothing was sent.</p>' ),
		false !== strpos( $failed_page, 'role="status">Your feedback could not be matched' ),
	),
	array( true, false ) );

$overall = 'F3 - Overall experience so far';
$went    = feedback_post( array( $overall => '9', $proud => 'Kept, beside the refused rating.' ), 'f3', 200 );
$page    = feedback_page( $two );
$f3      = disclosure( $page, 'f3' );
$rating  = WPCPM_Student_Feedback::key( $overall );

ck( 'a rating off the scale is named at its field, the summary links it, and the rest of the form is drawn as sent',
	array(
		false !== strpos( $f3, '<h3 class="wpcpm-errors__title">One answer needs a change</h3>' ),
		false !== strpos( $f3, '<a href="#wpcpm-feedback-' . $rating . '">' ),
		1 === preg_match( '/<fieldset class="wpcpm-rating" id="wpcpm-feedback-' . $rating . '" role="radiogroup" data-wpcpm-field="' . $rating . '" aria-invalid="true" aria-describedby="wpcpm-feedback-' . $rating . '-problem">/', $f3 ),
		false !== strpos( $f3, 'Your other answers have been sent. The ones marked below need a change.' ),
		strpos( $f3, 'Thank you. Your answers have been sent.' ),
		false !== strpos( $f3, '<p class="wpcpm-field__problem" id="wpcpm-feedback-' . $rating . '-problem">Choose a rating from 1 to 5.</p>' ),
		false !== strpos( $f3, '>Kept, beside the refused rating.</textarea>' ),
	),
	array( true, true, true, true, false, true, true ) );

ck( 'a send with a refused answer is its own outcome, and a clean send keeps its own',
	array( WPCPM_Student_Feedback::message( 'feedback-partly' ), WPCPM_Student_Feedback::message( 'feedback-saved' )[0] ),
	array( array( 'success', 'Your other answers have been sent. The ones marked below need a change.' ), 'success' ) );

$went = feedback_post( fill( 'f2', $forms ), 'f2', 200 );
$page = feedback_page( $two );
$f2   = disclosure( $page, 'f2' );
$head = substr( $page, 0, (int) strpos( $page, 'wpcpm-feedback__title' ) );

ck( 'a saved form\'s disclosure is drawn open with its status inside it, not above the heading',
	array(
		substr( $went, -strlen( '#wpcpm-feedback-f2' ) ),
		1 === preg_match( '/^<details class="wpcpm-report__disclosure wpcpm-feedback" id="wpcpm-feedback-f2" open>/', $f2 ),
		false !== strpos( $f2, 'Thank you. Your answers have been sent.' ),
		strpos( $head, 'wpcpm-calls__message' ),
		1 === preg_match( '/<details class="wpcpm-report__disclosure wpcpm-feedback" id="wpcpm-feedback-f1">/', $page ),
	),
	array( '#wpcpm-feedback-f2', true, true, false, true ) );

/*
 * What a student reads in a single-select list (1.123.75). The value is the base's, and stays so;
 * the words beside it come from `choice_labels()`, where each is written out for the translation
 * template. A choice a form offers with no label there would be read in English on a translated
 * form, so every one is held to the list.
 */
$labels  = WPCPM_Student_Feedback::choice_labels();
$offered = array();

foreach ( WPCPM_Student_Feedback::forms() as $form ) {
	foreach ( $form['fields'] as $spec ) {
		if ( isset( $spec['choices'] ) ) {
			$offered = array_merge( $offered, $spec['choices'] );
		}
	}
}

$offered = array_values( array_unique( $offered ) );

ck( 'every choice a form offers has words for the reader', array_values( array_diff( $offered, array_keys( $labels ) ) ), array() );
ck( 'and the list holds no choice no form offers', array_values( array_diff( array_keys( $labels ), $offered ) ), array() );
ck( 'in English a choice reads as the base spells it', WPCPM_Student_Feedback::choice_label( 'Yes, by my blog address only' ), 'Yes, by my blog address only' );
ck( 'a choice with no words is read as it is stored', WPCPM_Student_Feedback::choice_label( 'A choice added later' ), 'A choice added later' );

echo "\n=== A Form 3 finished on the site sets Pending graduation (1.123.95) ===\n";

/*
 * A track ends with Form 3. Sent through the base's own form, its automation sets the student's Students row to
 * Pending graduation, and the Administrator Dashboard's card "Students waiting to graduate" lists them. Sent here, the
 * site does the same: the student's own Students row, found by the record ID the roster index holds for the account,
 * read again first, written only from a track. These drive the real handler and the real client over canned
 * responses, and read what left the site.
 */
define( 'STUDENTS_ROW', 'recSTUDENTROW0001' );
define( 'OLD_ROW', 'recSTUDENTROW0002' );

$GLOBALS['opts']['wpcpm_settings']['students_table'] = 'tblStudents';

$f3_all  = fill( 'f3', $forms );
$f3_last = 'F3 - One main change that would improve the program';

/**
 * Save Form 3 as somebody, over a world set up for it, and say what happened.
 *
 * @param int    $actor   Who is logged in.
 * @param bool   $manage  Whether they hold the manage capability.
 * @param array  $prior   Column name => the answers already on the Feedback row, in the record cache.
 * @param array  $answers Column name => posted value.
 * @param array  $queue   The responses after the Feedback write's own, in order.
 * @param array  $world   `status` (the program row's), `rows` (Students record ID => roster status), `pending` (the
 *                        account's waiting stamp, or none), `institution`.
 * @return array `flash`, `sent` (method and URL each), `bodies` (each request's decoded body), `meta` (the account's).
 */
function finish_f3( $actor, $manage, array $prior, array $answers, array $queue, array $world = array() ) {
	$world = array_merge(
		array(
			'status'      => 'In Sensei',
			'rows'        => array( STUDENTS_ROW => 'In Sensei' ),
			'institution' => HERE,
		),
		$world
	);

	$GLOBALS['uid']          = $actor;
	$GLOBALS['caps']         = $manage;
	$GLOBALS['sent']         = array();
	$GLOBALS['stamped_then'] = array();
	$GLOBALS['redirect']     = '';
	$GLOBALS['logged']       = array();
	$GLOBALS['mails']        = array();
	$GLOBALS['queue']        = array_merge( isset( $world['before'] ) ? $world['before'] : array(), array( response( 200, array( 'records' => array( array( 'id' => 'recFB0000000000AA' ) ) ) ) ), $queue );

	$GLOBALS['umeta'][ STUDENT ] = array(
		'wpcpm_student_program'     => array_merge( program_row(), array( 'program' => $world['status'], 'record_id' => isset( $world['report'] ) ? $world['report'] : 'recREPORTROW00001', 'email' => isset( $world['email'] ) ? $world['email'] : 'ana@institution-3.example' ) ),
		'wpcpm_student_institution' => $world['institution'],
		'wpcpm_feedback_record'     => 'recFB0000000000AA',
		'wpcpm_feedback_record_for' => $world['institution'],
	);
	unset( $GLOBALS['umeta'][ MANAGER ] );

	if ( isset( $world['pending'] ) ) {
		$GLOBALS['umeta'][ STUDENT ]['wpcpm_student_pending_since'] = $world['pending'];
	}

	if ( isset( $world['set'] ) ) {
		$GLOBALS['umeta'][ STUDENT ]['wpcpm_student_pending_set'] = $world['set'];
	}

	$rows = array();

	foreach ( $world['rows'] as $record => $status ) {
		$rows[ $record ] = array( 'record_id' => $record, 'name' => 'Ana Nowak', 'status' => $status, 'institution' => $world['institution'], 'user_id' => STUDENT, 'reports' => array(), 'touched' => 0 );
	}

	// Somebody else's rows on the same roster, joined to another account.
	foreach ( isset( $world['others'] ) ? $world['others'] : array() as $record => $status ) {
		$rows[ $record ] = array( 'record_id' => $record, 'name' => 'Ola Other', 'status' => $status, 'institution' => $world['institution'], 'user_id' => 8, 'reports' => array(), 'touched' => 0 );
	}

	$GLOBALS['opts']['wpcpm_roster_counts']          = array( 'v' => 4, 'read' => 1700000000, 'institutions' => array( HERE => array() ), 'reconciliation' => array() );
	$GLOBALS['opts'][ 'wpcpm_roster_' . HERE ]       = array( 'v' => 4, 'read' => 1700000000, 'rows' => $rows );
	$GLOBALS['opts']['wpcpm_roster_unlinked']        = array( 'v' => 4, 'read' => 1700000000, 'rows' => array() );
	$GLOBALS['opts'][ 'T_wpcpm_feedback_' . md5( 'recFB0000000000AA' ) ] = $prior;

	// The answers before the save not in the record cache: the save reads them, which is the first request.
	if ( ! empty( $world['uncached'] ) ) {
		unset( $GLOBALS['opts'][ 'T_wpcpm_feedback_' . md5( 'recFB0000000000AA' ) ] );
	}

	$posted = array();

	foreach ( $answers as $column => $value ) {
		$posted[ WPCPM_Student_Feedback::key( $column ) ] = $value;
	}

	$_POST = array( 'student' => (string) STUDENT, 'form' => 'f3', 'feedback' => $posted );
	$crash = '';

	try {
		WPCPM_Student_Feedback::handle_save();
	} catch ( Left $e ) {
		// Where the handler meant to end.
	} catch ( Throwable $e ) {
		// A request nobody queued, or a fault that got out: named by the checks, never a crash of the suite.
		$crash = $e->getMessage();
	}

	$pending = isset( $GLOBALS['umeta'][ $actor ]['wpcpm_flash'] ) ? $GLOBALS['umeta'][ $actor ]['wpcpm_flash'] : array();

	return array(
		'crash'  => $crash,
		'flash'  => isset( $pending['feedback'] ) ? (string) $pending['feedback'] : '',
		'sent'   => array_map( static function ( $s ) { return $s['args']['method'] . ' ' . $s['url']; }, $GLOBALS['sent'] ),
		'bodies' => array_map( static function ( $s ) { return isset( $s['args']['body'] ) ? json_decode( $s['args']['body'], true ) : null; }, $GLOBALS['sent'] ),
		'meta'   => $GLOBALS['umeta'][ STUDENT ],
		'left'   => count( $GLOBALS['queue'] ),
		'waits'  => array_map( static function ( $s ) { return isset( $s['args']['timeout'] ) ? $s['args']['timeout'] : null; }, $GLOBALS['sent'] ),
	);
}

/** The live read of a Students row, saying `$status`. */
function students_read( $record, $status ) {
	return response( 200, array( 'id' => $record, 'fields' => array( 'Status' => $status, 'Email' => 'ana@institution-3.example' ) ) );
}

/** Airtable's answer to the status write. */
function students_written( $record ) {
	return response( 200, array( 'records' => array( array( 'id' => $record, 'fields' => array( 'Status' => 'Pending graduation' ) ) ) ) );
}

$students_url = 'https://api.airtable.com/v0/appTest/tblStudents/';
$write_body   = array( 'records' => array( array( 'id' => STUDENTS_ROW, 'fields' => array( 'Status' => 'Pending graduation' ) ) ) );
$roster_of    = static function () { return $GLOBALS['opts'][ 'wpcpm_roster_' . HERE ]['rows']; };

$before = time();
$one    = finish_f3( STUDENT, false, array(), $f3_all, array( students_read( STUDENTS_ROW, 'In Sensei' ), students_written( STUDENTS_ROW ) ) );

ck( 'complete_on_this_save: a save that finishes Form 3 reads the student\'s Students row by its record ID, then writes Pending graduation to it alone', array(
	$one['flash'],
	array_slice( $one['sent'], 1 ),
	$one['bodies'][2] ?? null,
	$one['left'],
), array(
	'feedback-saved',
	array( 'GET ' . $students_url . STUDENTS_ROW, 'PATCH ' . 'https://api.airtable.com/v0/appTest/tblStudents' ),
	$write_body,
	0,
) );
ck( 'the answers are written first, as before: the Feedback row\'s PATCH is the first request', 0 === strpos( $one['sent'][0], 'PATCH https://api.airtable.com/v0/appTest/tblFeedback' ), true );
ck( 'record_by_id: no request looks the student up by an address', count( array_filter( $one['sent'], static function ( $s ) { return false !== stripos( $s, 'filterByFormula' ); } ) ), 0 );

$set = $one['meta']['wpcpm_student_pending_set'] ?? array();
ck( 'the account records when the site set the status, who saved the form, as whom, and on which rows', array(
	isset( $set['at'] ) && $set['at'] >= $before,
	$set['by'] ?? null,
	$set['as'] ?? null,
	$set['records'] ?? null,
	isset( $one['meta']['wpcpm_student_pending_owed'] ),
), array( true, STUDENT, 'student', array( STUDENTS_ROW ), false ) );
ck( 'card_at_once: the roster row the card reads says Pending graduation now, stamped as a write made here', array(
	$roster_of()[ STUDENTS_ROW ]['status'],
	$roster_of()[ STUDENTS_ROW ]['touched'] >= $before,
), array( 'Pending graduation', true ) );
ck( 'and the account is stamped waiting since now, as the students sync stamps a first sight', array(
	( $one['meta']['wpcpm_student_pending_since']['at'] ?? 0 ) >= $before,
	$one['meta']['wpcpm_student_pending_since']['before'] ?? null,
), array( true, false ) );
ck( 'course_kept: the account keeps the track the student finished, for the card\'s Track column', array(
	$one['meta']['wpcpm_student_course'] ?? null,
	WPCPM_Program::course_status( 'Pending graduation', STUDENT ),
), array( 'In Sensei', 'In Sensei' ) );
ck( 'the account\'s own program row is left as the base\'s reports row last said: the sync carries the status over', $one['meta']['wpcpm_student_program']['program'], 'In Sensei' );
ck( 'no_mail: nothing is mailed', $GLOBALS['mails'], array() );
ck( 'R6.1 own_write_form: the save path\'s own write keeps today\'s audit message', $GLOBALS['logged'][0]['message'] ?? null, 'Status: In Sensei to Pending graduation.' );
ck( 'the write is on the audit trail, as the program\'s own row: who, which row, from which status', array(
	count( $GLOBALS['logged'] ),
	$GLOBALS['logged'][0]['kind'] ?? null,
	$GLOBALS['logged'][0]['subject'] ?? null,
	$GLOBALS['logged'][0]['actor'] ?? null,
	$GLOBALS['logged'][0]['ground'] ?? null,
	$GLOBALS['logged'][0]['evidence'] ?? null,
	$GLOBALS['logged'][0]['data'] ?? null,
), array( 1, 'student_pending', STUDENTS_ROW, STUDENT, 'system', 'live', array( 'field' => 'Status', 'from' => 'In Sensei', 'to' => 'Pending graduation', 'students_record' => STUDENTS_ROW, 'as' => 'student' ) ) );

// The real audit class offers what the stand-in above stands in for.
$audit_file = __DIR__ . '/../includes/modules/class-wpcpm-institution-audit.php';
$audit_text = (string) file_get_contents( $audit_file );
ck( 'the real audit trail offers record_program() and the ground and evidence named', array(
	(bool) preg_match( '/public static function record_program\(/', $audit_text ),
	false !== strpos( $audit_text, "const GROUND_SYSTEM  = 'system';" ),
	false !== strpos( $audit_text, "const EVIDENCE_LIVE  = 'live';" ),
), array( true, true, true ) );

$partial = $f3_all;
unset( $partial[ $f3_last ] );

$sitting = finish_f3( STUDENT, false, $partial, array( $f3_last => 'Shorter calls.' ), array( students_read( STUDENTS_ROW, 'In Sensei' ), students_written( STUDENTS_ROW ) ) );
ck( 'second_sitting: a form sent in two sittings counts when the last required answer arrives', array( array_slice( $sitting['sent'], 1 ), $sitting['bodies'][2] ?? null ), array( array( 'GET ' . $students_url . STUDENTS_ROW, 'PATCH https://api.airtable.com/v0/appTest/tblStudents' ), $write_body ) );

$unfinished = finish_f3( STUDENT, false, array(), $partial, array() );
ck( 'not_complete: a save that leaves Form 3 unfinished writes nothing more and stamps nothing', array(
	$unfinished['flash'],
	count( $unfinished['sent'] ),
	isset( $unfinished['meta']['wpcpm_student_pending_set'] ),
	isset( $unfinished['meta']['wpcpm_student_pending_owed'] ),
	$roster_of()[ STUDENTS_ROW ]['status'],
), array( 'feedback-saved', 1, false, false, 'In Sensei' ) );

$again = finish_f3( STUDENT, false, $f3_all, array( $f3_last => 'A second thought.' ), array() );
ck( 'already_complete: a save that changes an already finished Form 3 does nothing more', array( count( $again['sent'] ), isset( $again['meta']['wpcpm_student_pending_set'] ) ), array( 1, false ) );

$earlier = array();

foreach ( array( 'f1', 'f2' ) as $earlier_form ) {
	post_form( STUDENT, false, fill( $earlier_form, $forms ), true, $earlier_form );
	$earlier[ $earlier_form ] = array( count( $GLOBALS['sent'] ), isset( $GLOBALS['umeta'][ STUDENT ]['wpcpm_student_pending_set'] ) );
}

ck( 'and finishing Form 1 or Form 2 never does', $earlier, array( 'f1' => array( 1, false ), 'f2' => array( 1, false ) ) );

foreach ( array( 'Graduate', 'Dropped out', 'Pending graduation', 'Paused', 'Not a status the site knows' ) as $not_track ) {
	$off = finish_f3( STUDENT, false, array(), $f3_all, array(), array( 'status' => $not_track ) );
	ck( 'not_track: a student whose status on the site is "' . $not_track . '" gets no read and no write', array( count( $off['sent'] ), isset( $off['meta']['wpcpm_student_pending_set'] ), isset( $off['meta']['wpcpm_student_pending_owed'] ), $off['flash'] ), array( 1, false, false, 'feedback-saved' ) );
}

$stale = finish_f3( STUDENT, false, array(), $f3_all, array( students_read( STUDENTS_ROW, 'Graduate' ) ) );
ck( 'stale_local: a track on the site but Graduate in the base, read live before the write, is not written over', array(
	array_slice( $stale['sent'], 1 ),
	isset( $stale['meta']['wpcpm_student_pending_set'] ),
	isset( $stale['meta']['wpcpm_student_pending_owed'] ),
	$roster_of()[ STUDENTS_ROW ]['status'],
	$stale['flash'],
), array( array( 'GET ' . $students_url . STUDENTS_ROW ), false, false, 'Graduate', 'feedback-saved' ) );

$already = finish_f3( STUDENT, false, array(), $f3_all, array( students_read( STUDENTS_ROW, 'Pending graduation' ) ) );
ck( 'and one the base already holds at Pending graduation is not written again; the card reads it so at once', array( count( $already['sent'] ), $roster_of()[ STUDENTS_ROW ]['status'], isset( $already['meta']['wpcpm_student_pending_owed'] ) ), array( 2, 'Pending graduation', false ) );

$two_rows = finish_f3( STUDENT, false, array(), $f3_all, array( students_read( STUDENTS_ROW, 'In Sensei' ), students_read( OLD_ROW, 'Graduate' ), students_written( STUDENTS_ROW ) ), array( 'rows' => array( STUDENTS_ROW => 'In Sensei', OLD_ROW => 'Graduate' ) ) );
ck( 'a student with two Students rows has only the one on a track written', array( array_slice( $two_rows['sent'], 1 ), $two_rows['bodies'][3] ?? null ), array( array( 'GET ' . $students_url . STUDENTS_ROW, 'GET ' . $students_url . OLD_ROW, 'PATCH https://api.airtable.com/v0/appTest/tblStudents' ), $write_body ) );

$no_row = finish_f3( STUDENT, false, array(), $f3_all, array(), array( 'rows' => array() ) );
ck( 'no_record: a student the site holds no Students row for gets no read and no write, and is stamped as owed', array(
	count( $no_row['sent'] ),
	$no_row['flash'],
	isset( $no_row['meta']['wpcpm_student_pending_set'] ),
	( $no_row['meta']['wpcpm_student_pending_owed']['at'] ?? 0 ) >= $before,
	$no_row['meta']['wpcpm_student_pending_owed']['reason'] ?? null,
), array( 1, 'feedback-saved', false, true, 'The site holds no Students row for this student.' ) );

$GLOBALS['umeta'][ MANAGER ] = array();
$typed = finish_f3( MANAGER, true, array(), $f3_all, array( students_read( STUDENTS_ROW, 'In Sensei' ), students_written( STUDENTS_ROW ) ) );
ck( 'by_administrator: an Administrator typing up a paper Form 3 has the same effect, recorded as theirs', array(
	$typed['flash'],
	$typed['bodies'][2] ?? null,
	$typed['meta']['wpcpm_student_pending_set']['by'] ?? null,
	$typed['meta']['wpcpm_student_pending_set']['as'] ?? null,
	$GLOBALS['logged'][0]['actor'] ?? null,
), array( 'feedback-saved', $write_body, MANAGER, 'administrator', MANAGER ) );

$refused = finish_f3( STUDENT, false, array(), $f3_all, array( students_read( STUDENTS_ROW, 'In Sensei' ), response( 422, array( 'error' => array( 'type' => 'INVALID_MULTIPLE_CHOICE_OPTIONS', 'message' => 'Insufficient permissions to create new select option.' ) ) ) ) );
$owed    = $refused['meta']['wpcpm_student_pending_owed'] ?? array();
ck( 'write_refused: the base refusing the status keeps the answers saved and the student\'s message as it was', array( $refused['flash'], 0 === strpos( $refused['sent'][0], 'PATCH https://api.airtable.com/v0/appTest/tblFeedback' ) ), array( 'feedback-saved', true ) );
ck( 'and stamps the account with what is owed: when, by whom, and the base\'s reason', array(
	( $owed['at'] ?? 0 ) >= $before,
	$owed['by'] ?? null,
	$owed['as'] ?? null,
	'' !== (string) ( $owed['reason'] ?? '' ),
	isset( $refused['meta']['wpcpm_student_pending_set'] ),
	isset( $refused['meta']['wpcpm_student_pending_since'] ),
	$roster_of()[ STUDENTS_ROW ]['status'],
	$GLOBALS['logged'],
), array( true, STUDENT, 'student', true, false, false, 'In Sensei', array() ) );

$errored = finish_f3( STUDENT, false, array(), $f3_all, array( students_read( STUDENTS_ROW, 'In Sensei' ), new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' ) ) );
ck( 'write_errored: a write the network lost is owed the same way, its reason kept', array( $errored['flash'], $errored['meta']['wpcpm_student_pending_owed']['reason'] ?? null, isset( $errored['meta']['wpcpm_student_pending_set'] ) ), array( 'feedback-saved', 'cURL error 28: Operation timed out', false ) );

$unread = finish_f3( STUDENT, false, array(), $f3_all, array( response( 404, array( 'error' => 'NOT_FOUND' ) ) ) );
ck( 'and so is one whose Students row could not be read (a row deleted in the base): nothing is written blind', array( count( $unread['sent'] ), $unread['flash'], isset( $unread['meta']['wpcpm_student_pending_owed'] ), isset( $unread['meta']['wpcpm_student_pending_set'] ) ), array( 2, 'feedback-saved', true, false ) );

$GLOBALS['opts']['wpcpm_roster_unlinked'] = array( 'v' => 4, 'read' => 1700000000, 'rows' => array() );
$unlinked_world = array( 'rows' => array(), 'institution' => '' );
$GLOBALS['uid'] = STUDENT;
finish_f3( STUDENT, false, array(), $f3_all, array(), $unlinked_world );
$GLOBALS['opts']['wpcpm_roster_unlinked']['rows'][ STUDENTS_ROW ] = array( 'record_id' => STUDENTS_ROW, 'name' => 'Ana Nowak', 'status' => 'In Sensei', 'institution' => '', 'user_id' => STUDENT, 'reports' => array(), 'touched' => 0 );
$GLOBALS['umeta'][ STUDENT ]['wpcpm_feedback_record_for'] = '';
$GLOBALS['umeta'][ STUDENT ]['wpcpm_student_institution'] = '';
unset( $GLOBALS['umeta'][ STUDENT ]['wpcpm_student_pending_owed'] );
$GLOBALS['sent']  = array();
$GLOBALS['queue'] = array( students_read( STUDENTS_ROW, 'In Sensei' ), students_written( STUDENTS_ROW ) );
$unlinked_out     = WPCPM_Student_Graduation::form_finished( STUDENT, STUDENT );
ck( 'a student whose Students row names no institution is found among the unlinked rows, written, and that row says so at once', array(
	$unlinked_out,
	$GLOBALS['opts']['wpcpm_roster_unlinked']['rows'][ STUDENTS_ROW ]['status'] ?? null,
), array( 'set', 'Pending graduation' ) );


echo "\n=== Fix round 1: the status never costs the student anything, and is set once (1.123.95) ===\n";

$f3_consent = array_merge( $f3_all, array( $list_column => 'Yes, with my name' ) );
$consent    = finish_f3( STUDENT, false, array(), $f3_consent, array( students_read( STUDENTS_ROW, 'In Sensei' ), students_written( STUDENTS_ROW ) ) );
ck( 'I1 consent_first: the student\'s consent stamp is written before the status is read or written', array(
	count( $consent['sent'] ),
	array_slice( $GLOBALS['stamped_then'], 1 ),
	$consent['flash'],
), array( 3, array( true, true ), 'feedback-saved' ) );

$fault = finish_f3( STUDENT, false, array(), $f3_consent, array( new RuntimeException( 'A fault inside the status write.' ) ) );
ck( 'I1 fault_owed: a fault inside the status write is a debt with its words; the student gets the normal message and keeps their consent stamp', array(
	$fault['crash'],
	$fault['flash'],
	$fault['meta']['wpcpm_student_pending_owed']['reason'] ?? null,
	isset( $fault['meta']['wpcpm_report_permissions'] ),
), array( '', 'feedback-saved', 'A fault inside the status write.', true ) );

$time_reason = 'The program\'s records were slow to answer, so the students sync sets the status instead.';
$has_clock   = property_exists( 'WPCPM_Student_Graduation', 'clock' );
if ( $has_clock ) {
	WPCPM_Student_Graduation::$clock = static function () { return (float) $GLOBALS['clock_now']; };
}
$GLOBALS['clock_now']  = 1000.0;
$GLOBALS['clock_step'] = 5;
$slow = finish_f3( STUDENT, false, array(), $f3_all, array( students_read( STUDENTS_ROW, 'In Sensei' ), students_read( OLD_ROW, 'In Sensei' ) ), array( 'rows' => array( STUDENTS_ROW => 'In Sensei', OLD_ROW => 'In Sensei' ) ) );
ck( 'I1 time_bound: each status request is given five seconds at most, and with no room left the write is not sent but owed to the sync', array(
	$has_clock,
	array_slice( $slow['sent'], 1 ),
	array_slice( $slow['waits'], 1 ),
	$slow['flash'],
	$slow['meta']['wpcpm_student_pending_owed']['reason'] ?? null,
), array( true, array( 'GET ' . $students_url . STUDENTS_ROW, 'GET ' . $students_url . OLD_ROW ), array( 5.0, 5.0 ), 'feedback-saved', $time_reason ) );

ck( 'and the answers\' own write keeps the client\'s usual twenty seconds: no other caller\'s timeout changes', $slow['waits'][0] ?? null, 20 );

$GLOBALS['clock_now'] = 1000.0;
$cold = finish_f3( STUDENT, false, array(), $f3_all, array( students_read( STUDENTS_ROW, 'In Sensei' ) ), array( 'uncached' => true, 'before' => array( response( 200, array( 'id' => 'recFB0000000000AA', 'fields' => array() ) ) ) ) );
ck( 'and the answers\' read before the save counts against the same ten seconds: five for it, five for the row, nothing more', array(
	$cold['sent'][0] ?? null,
	$cold['waits'][0] ?? null,
	array_slice( $cold['sent'], 2 ),
	array_slice( $cold['waits'], 2 ),
	$cold['meta']['wpcpm_student_pending_owed']['reason'] ?? null,
), array( 'GET https://api.airtable.com/v0/appTest/tblFeedback/recFB0000000000AA', 5.0, array( 'GET ' . $students_url . STUDENTS_ROW ), array( 5.0 ), $time_reason ) );
$GLOBALS['clock_step'] = 0;
if ( $has_clock ) {
	WPCPM_Student_Graduation::$clock = null;
}

$GLOBALS['opts']['wpcpm_settings']['students_table'] = '';
$no_table = finish_f3( STUDENT, false, array(), $f3_all, array() );
$GLOBALS['opts']['wpcpm_settings']['students_table'] = 'tblStudents';
ck( 'M1 settings_first: with no Students table set, nothing is read: the debt names the settings', array(
	count( $no_table['sent'] ),
	$no_table['crash'],
	$no_table['meta']['wpcpm_student_pending_owed']['reason'] ?? null,
), array( 1, '', 'The settings name no Students table or status column.' ) );

$other_mail = finish_f3( STUDENT, false, array(), $f3_all, array( response( 200, array( 'id' => STUDENTS_ROW, 'fields' => array( 'Status' => 'In Sensei', 'Email' => 'someone.else@institution-3.example' ) ) ) ) );
ck( 'M3 address_check: a row whose address read now is not the student\'s reports-row address is not written; the debt says so', array(
	array_slice( $other_mail['sent'], 1 ),
	$other_mail['meta']['wpcpm_student_pending_owed']['reason'] ?? null,
	isset( $other_mail['meta']['wpcpm_student_pending_set'] ),
), array( array( 'GET ' . $students_url . STUDENTS_ROW ), 'The Students row on a track holds an email address other than this student\'s, so it was not written.', false ) );

$set_before = array( 'at' => 1790000000, 'finished' => 1790000000, 'by' => STUDENT, 'as' => 'student', 'records' => array( STUDENTS_ROW ), 'via' => 'form' );
$once       = finish_f3( STUDENT, false, array(), $f3_all, array(), array( 'set' => $set_before ) );
ck( 'M5 set_once: once the site has set the status, a later save of Form 3 never runs the write again, whatever the earlier answers read', array(
	count( $once['sent'] ),
	$once['crash'],
	$once['meta']['wpcpm_student_pending_set'],
	isset( $once['meta']['wpcpm_student_pending_owed'] ),
), array( 1, '', $set_before, false ) );

$others = finish_f3( STUDENT, false, array(), $f3_all, array( students_read( STUDENTS_ROW, 'In Sensei' ), students_written( STUDENTS_ROW ) ), array( 'others' => array( 'recOTHERSROW00001' => 'In Sensei' ) ) );
ck( 'I4 others_row: another account\'s row on a track in the same roster is neither read nor written', array(
	array_slice( $others['sent'], 1 ),
	$others['bodies'][2] ?? null,
	$roster_of()['recOTHERSROW00001']['status'],
), array( array( 'GET ' . $students_url . STUDENTS_ROW, 'PATCH https://api.airtable.com/v0/appTest/tblStudents' ), $write_body, 'In Sensei' ) );

$t_save = time();
$dated  = finish_f3( STUDENT, false, array(), $f3_all, array( students_read( STUDENTS_ROW, 'In Sensei' ), students_written( STUDENTS_ROW ) ) );
ck( 'I6 finished_day: the save path records the day the form was finished, the save\'s own time, and "Waiting since" is that day', array(
	( $dated['meta']['wpcpm_student_pending_set']['finished'] ?? 0 ) >= $t_save,
	( $dated['meta']['wpcpm_student_pending_set']['finished'] ?? -1 ) === ( $dated['meta']['wpcpm_student_pending_since']['at'] ?? -2 ),
), array( true, true ) );

echo "\n=== Fix round 2: once per program, and an empty address is its own case (1.123.95) ===\n";

$set_of = static function ( $report, $track ) { return array( 'at' => 1790000000, 'finished' => 1790000000, 'by' => STUDENT, 'as' => 'student', 'records' => array( STUDENTS_ROW ), 'via' => 'form', 'report' => $report, 'track' => $track ); };
$full   = array( students_read( STUDENTS_ROW, 'In Sensei' ), students_written( STUDENTS_ROW ) );

$same = finish_f3( STUDENT, false, array(), $f3_all, array(), array( 'set' => $set_of( 'recREPORTROW00001', 'In Sensei' ) ) );
ck( 'N2 same_program: set once for this reports record and this track, a later save never sets it again', array( count( $same['sent'] ), $same['crash'] ), array( 1, '' ) );

$new_program = finish_f3( STUDENT, false, array(), $f3_all, $full, array( 'set' => $set_of( 'recREPORTROW00009', 'In Sensei' ) ) );
ck( 'N2 new_program: a student on a new program (a new reports record) who finishes Form 3 again is set again, and the set meta says what for', array(
	array_slice( $new_program['sent'], 1 ),
	$new_program['meta']['wpcpm_student_pending_set']['report'] ?? null,
	$new_program['meta']['wpcpm_student_pending_set']['track'] ?? null,
), array( array( 'GET ' . $students_url . STUDENTS_ROW, 'PATCH https://api.airtable.com/v0/appTest/tblStudents' ), 'recREPORTROW00001', 'In Sensei' ) );

$new_track = finish_f3( STUDENT, false, array(), $f3_all, $full, array( 'set' => $set_of( 'recREPORTROW00001', 'Developer Track' ) ) );
ck( 'N2 new_track: the same reports record on another track is set again', array_slice( $new_track['sent'], 1 ), array( 'GET ' . $students_url . STUDENTS_ROW, 'PATCH https://api.airtable.com/v0/appTest/tblStudents' ) );

$old_shape = finish_f3( STUDENT, false, array(), $f3_all, array(), array( 'set' => array( 'at' => 1790000000, 'by' => STUDENT, 'as' => 'student', 'records' => array( STUDENTS_ROW ), 'via' => 'form' ) ) );
ck( 'N2 old_shape: a set meta of round 1\'s shape, naming no program, blocks as it did', array( count( $old_shape['sent'] ), $old_shape['crash'] ), array( 1, '' ) );

$no_mail = finish_f3( STUDENT, false, array(), $f3_all, array( students_read( STUDENTS_ROW, 'In Sensei' ) ), array( 'email' => '' ) );
ck( 'N3 empty_address: a student with no address on their program row is not written, with its own reason and line', array(
	array_slice( $no_mail['sent'], 1 ),
	$no_mail['meta']['wpcpm_student_pending_owed']['reason'] ?? null,
	$no_mail['meta']['wpcpm_student_pending_owed']['kind'] ?? null,
), array( array( 'GET ' . $students_url . STUDENTS_ROW ), 'The site holds no email address for this student, so their Students row cannot be matched to them and was not written.', 'no-row' ) );
ck( 'N4 debt_kinds: the debt says which line the card draws: another address, no row, or one the sync pays itself', array(
	$other_mail['meta']['wpcpm_student_pending_owed']['kind'] ?? null,
	$no_row['meta']['wpcpm_student_pending_owed']['kind'] ?? null,
	$refused['meta']['wpcpm_student_pending_owed']['kind'] ?? null,
	$fault['meta']['wpcpm_student_pending_owed']['kind'] ?? null,
	$slow['meta']['wpcpm_student_pending_owed']['kind'] ?? null,
), array( 'other-email', 'no-row', 'retry', 'retry', 'retry' ) );

echo "\n=== Round 4: what a debt is for, and nothing after a write makes one (1.123.95) ===\n";

ck( 'R4.1 debt_for: a debt records the reports record and the track it was made for', array(
	$refused['meta']['wpcpm_student_pending_owed']['report'] ?? null,
	$refused['meta']['wpcpm_student_pending_owed']['track'] ?? null,
), array( 'recREPORTROW00001', 'In Sensei' ) );

$GLOBALS['audit_throw'] = true;
$audited = finish_f3( STUDENT, false, array(), $f3_all, $full );
unset( $GLOBALS['audit_throw'] );
ck( 'R4.3 audit_after_write: a fault on the audit trail after the write leaves the set meta and no debt; the student is told the answers were saved', array(
	isset( $audited['meta']['wpcpm_student_pending_set'] ),
	isset( $audited['meta']['wpcpm_student_pending_owed'] ),
	$audited['flash'],
	$audited['crash'],
), array( true, false, 'feedback-saved', '' ) );

$GLOBALS['meta_false']['wpcpm_student_pending_set'] = true;
$unmarked = finish_f3( STUDENT, false, array(), $f3_all, $full );
unset( $GLOBALS['meta_false'] );
ck( 'R4.5 marker_checked: when the set meta is not kept, the debt stays, saying the records were set and the site could not record it', array(
	isset( $unmarked['meta']['wpcpm_student_pending_set'] ),
	$unmarked['meta']['wpcpm_student_pending_owed']['reason'] ?? null,
	$unmarked['flash'],
), array( false, 'The status was set in the program\'s records, but the site could not record that it set it: the next students sync looks again.', 'feedback-saved' ) );

echo "\n=== The save's own checks are as they were ===\n";

$GLOBALS['referer'] = array();
finish_f3( STUDENT, false, array(), $partial, array() );
ck( 'the nonce is checked for this student and this form, before anything else', $GLOBALS['referer'], array( 'wpcpm_save_feedback_' . STUDENT . '_f3' ) );

$GLOBALS['uid']  = 99;
$GLOBALS['caps'] = false;
$GLOBALS['sent'] = array();
$_POST           = array( 'student' => (string) STUDENT, 'form' => 'f3', 'feedback' => array() );
$denied          = '';

try {
	WPCPM_Student_Feedback::handle_save();
} catch ( Denied $e ) {
	$denied = $e->getMessage();
} catch ( Left $e ) {
	$denied = 'left';
}

ck( 'somebody who may not fill in the form is refused before anything is read or written', array( $denied, count( $GLOBALS['sent'] ) ), array( 'You cannot fill in that feedback form.', 0 ) );

echo "\n=== F5 (1.123.99): an Administrator who saves a student's feedback form lands back on that card ===\n";

if ( ! function_exists( 'get_post_status' ) ) {
	function get_post_status( $id ) { return 77 === (int) $id ? 'publish' : false; }
}
if ( ! function_exists( 'get_permalink' ) ) {
	function get_permalink( $id ) { return 'https://example.test/student-report-card/'; }
}
$GLOBALS['opts'][ WPCPM_Students_Dashboard::OPT_PAGE ] = 77;
$f5_answer = array( 'F1 - What helped you most in getting started?' => 'The Slack channel.' );
post_form( MANAGER, true, $f5_answer, true, 'f1' );
$f5_admin = $GLOBALS['redirect'];
post_form( MANAGER, true, array(), false, 'nonsense' );
$f5_admin_unknown = $GLOBALS['redirect'];
post_form( STUDENT, false, $f5_answer, true, 'f1' );
$f5_own = $GLOBALS['redirect'];
ck( 'F5: an Administrator\'s feedback save, and one refused as an unknown form, carry the student they were viewing; the student\'s own as before', array( $f5_admin, $f5_admin_unknown, $f5_own ), array(
	'https://example.test/student-report-card/?wpcpm_view=report&wpcpm_page=feedback&wpcpm_student_view=' . STUDENT . '#wpcpm-feedback-f1',
	'https://example.test/student-report-card/?wpcpm_view=report&wpcpm_page=feedback&wpcpm_student_view=' . STUDENT . '#wpcpm-feedback-nonsense',
	'https://example.test/student-report-card/?wpcpm_view=report&wpcpm_page=feedback#wpcpm-feedback-f1',
) );

echo "\n=== While the record is frozen for the move, a send waits with what was typed (People R2) ===\n";

// Loaded here and not before: every check above ran with no freeze class, as the code ran before the freeze existed.
require_once __DIR__ . '/../includes/modules/class-wpcpm-people-move-card.php';
if ( file_exists( __DIR__ . '/../includes/modules/class-wpcpm-people-freeze.php' ) ) {
	require_once __DIR__ . '/../includes/modules/class-wpcpm-people-freeze.php';
}
ck( 'the freeze is loaded for the checks below', class_exists( 'WPCPM_People_Freeze' ), true );

$fz_answer = array( 'F1 - What helped you most in getting started?' => "P\u{0103}dure \u{00CE}nalt\u{0103} and the Slack channel." );
ck( 'not frozen, with the freeze loaded: a send of Form 1 is one PATCH and lands on feedback-saved, as before',
	array( post_form( STUDENT, false, $fz_answer, true, 'f1' ), count( $GLOBALS['sent'] ) ),
	array( 'feedback-saved', 1 ) );

// Frozen since Monday 28 December 2026, 00:05 UTC, until Monday 28 December 2037, 02:00 UTC.
// The year is far ahead on purpose: what a freeze keeps is let go a day after its end by the real clock,
// and 28 December 2037 is a Monday too, as the sentences below say.
$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => 1798416300, 'until' => 2145578400, 'by' => 3, 'moved' => 0 );
$fz_status = post_form( STUDENT, false, $fz_answer, false, 'f1' );
$fz_flash  = isset( $GLOBALS['umeta'][ STUDENT ]['wpcpm_flash'] ) ? $GLOBALS['umeta'][ STUDENT ]['wpcpm_flash'] : array();
$fz_kept   = isset( $fz_flash['kept:feedback:f1:user-' . STUDENT ]['values'] ) ? $fz_flash['kept:feedback:f1:user-' . STUDENT ]['values'] : null;
ck( 'frozen, a send of Form 1 asks Airtable nothing, lands on feedback-frozen at its form, and keeps its answer as typed, byte for byte, under the form\'s own keeping',
	array( $fz_status, $GLOBALS['sent'], substr( $GLOBALS['redirect'], -strlen( '#wpcpm-feedback-f1' ) ), $fz_kept ),
	array( 'feedback-frozen', array(), '#wpcpm-feedback-f1', array( WPCPM_Student_Feedback::key( 'F1 - What helped you most in getting started?' ) => "P\u{0103}dure \u{00CE}nalt\u{0103} and the Slack channel." ) ) );
$GLOBALS['uid'] = MANAGER;
ck( 'feedback-frozen is said in the error tone with the freeze\'s sentence',
	WPCPM_Student_Feedback::message( 'feedback-frozen' ),
	array( 'error', "The program's records are being moved to this site. Saving is paused until Monday 28 December, 02:00\u{00A0}UTC. What you typed is kept, so you can save it then." ) );

$fz_src  = (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-student-feedback.php' );
$fz_body = preg_match( '/public static function handle_save\(\) \{(.*?)\n\t\}/s', $fz_src, $fz_m ) ? $fz_m[1] : '';
ck( 'the freeze is asked behind class_exists(), so a suite that loads the surveys alone runs as before',
	false !== strpos( $fz_body, "class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds()" ), true );
unset( $GLOBALS['opts']['wpcpm_people_freeze'] );

echo "\n=== What was typed under the freeze is kept until it can be saved (People R2) ===\n";

/**
 * The student's feedback section, drawn by the student on a new request (what the flash read in the last one is
 * forgotten, as it is between two pages), the student's pending flash kept, nothing on the record.
 *
 * @return string Form 1's disclosure.
 */
function fz_f1_as_student() {
	$memo = new ReflectionProperty( 'WPCPM_Flash', 'taken' );
	if ( PHP_VERSION_ID < 80100 ) {
		$memo->setAccessible( true );
	}
	$memo->setValue( null, array() );

	$GLOBALS['uid']   = STUDENT;
	$GLOBALS['caps']  = false;
	$GLOBALS['queue'] = array();
	$flash            = $GLOBALS['umeta'][ STUDENT ]['wpcpm_flash'] ?? null;
	$GLOBALS['umeta'][ STUDENT ] = array(
		'wpcpm_student_program'     => program_row(),
		'wpcpm_student_institution' => HERE,
		'wpcpm_feedback_record'     => 'recFB0000000000AA',
		'wpcpm_feedback_record_for' => HERE,
	);
	if ( null !== $flash ) {
		$GLOBALS['umeta'][ STUDENT ]['wpcpm_flash'] = $flash;
	}
	$GLOBALS['opts'][ 'T_wpcpm_feedback_' . md5( 'recFB0000000000AA' ) ] = array();

	ob_start();
	WPCPM_Student_Feedback::render( new WP_User( STUDENT ), program_row() );

	return disclosure( (string) ob_get_clean(), 'f1' );
}

/** What Form 1's disclosure shows: the typing, the freeze's sentence, open. */
function fz_shows( $f1 ) {
	return array(
		false !== strpos( $f1, esc_html( "P\u{0103}dure \u{00CE}nalt\u{0103} and the Slack channel." ) ),
		false !== strpos( $f1, esc_html( "The program's records are being moved to this site. Saving is paused until Monday 28 December, 02:00\u{00A0}UTC. What you typed is kept, so you can save it then." ) ),
		1 === preg_match( '/^<details class="wpcpm-report__disclosure wpcpm-feedback" id="wpcpm-feedback-f1" open>/', $f1 ),
	);
}

$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => 1798416300, 'until' => 2145578400, 'by' => 3, 'moved' => 0 );
post_form( STUDENT, false, $fz_answer, false, 'f1' );
$fz_entry = $GLOBALS['umeta'][ STUDENT ]['wpcpm_flash']['kept:feedback:f1:user-' . STUDENT ] ?? null;
ck( 'frozen, Form 1\'s typing is kept until the freeze\'s until time and a day more, by the clock it was kept at',
	is_array( $fz_entry ) && isset( $fz_entry['at'], $fz_entry['for'] ) ? abs( ( (int) $fz_entry['at'] + (int) $fz_entry['for'] ) - ( 2145578400 + 86400 ) ) <= 1 : $fz_entry,
	true );
// Kept eleven minutes ago: past what a refusal is kept for today, well inside the freeze's.
$GLOBALS['umeta'][ STUDENT ]['wpcpm_flash']['kept:feedback:f1:user-' . STUDENT ]['at'] -= 660;
ck( 'frozen, the section drawn three times, the third eleven minutes after the send: Form 1 shows the typing, the freeze\'s sentence, and is open each time',
	array( fz_shows( fz_f1_as_student() ), fz_shows( fz_f1_as_student() ), fz_shows( fz_f1_as_student() ) ),
	array_fill( 0, 3, array( true, true, true ) ) );
unset( $GLOBALS['opts']['wpcpm_people_freeze'] );
ck( 'lifted: the first drawing shows the typing, Form 1 open, no freeze sentence; the second shows what is stored, the form shut',
	array( fz_shows( fz_f1_as_student() ), fz_shows( fz_f1_as_student() ) ),
	array( array( true, false, true ), array( false, false, false ) ) );

// A send refused for a plain reason while nothing is frozen keeps its answers the plain way, for one drawing. The
// freeze starts before the student opens the page again: the first drawing shows the answers and takes them, as after
// any refusal; the second shows what is stored.
feedback_post( $fz_answer, 'f1', 422 );
$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => 1798416300, 'until' => 2145578400, 'by' => 3, 'moved' => 0 );
$fz_plain_first                         = fz_shows( fz_f1_as_student() );
$fz_plain_left                          = $GLOBALS['umeta'][ STUDENT ]['wpcpm_flash']['kept:feedback:f1:user-' . STUDENT ] ?? null;
ck( 'a plain refusal, then the freeze: the first drawing shows Form 1\'s answers, open, and lets them go; the second shows what is stored',
	array( $fz_plain_first, $fz_plain_left, fz_shows( fz_f1_as_student() ) ),
	array( array( true, false, true ), null, array( false, false, false ) ) );
unset( $GLOBALS['opts']['wpcpm_people_freeze'] );

echo "\n=== Once the site keeps the record, the feedback forms read the enrollment the card draws (People R2) ===\n";

/** The requests recorded since the last reset: method and address, in order. */
function sr_requests() {
	$out = array();
	foreach ( $GLOBALS['sent'] as $request ) {
		$out[] = array( isset( $request['args']['method'] ) ? (string) $request['args']['method'] : '', (string) $request['url'] );
	}
	return $out;
}

/**
 * With the setting off: `record_for()` for a student with no stamp, `values()` with nothing cached, and a drawing of
 * the section from the cache, each with what it asked Airtable and what it left behind.
 *
 * @return array
 */
function sr_off_recording() {
	$out              = array();
	$GLOBALS['uid']   = STUDENT;
	$GLOBALS['caps']  = false;
	$GLOBALS['umeta'][ STUDENT ] = array(
		'wpcpm_student_program'     => program_row(),
		'wpcpm_student_institution' => HERE,
	);
	$GLOBALS['sent']  = array();
	$GLOBALS['queue'] = array( response( 200, array( 'records' => array( row( 'recFB0000000000AA', HERE ) ) ) ) );
	$found            = WPCPM_Student_Feedback::record_for( new WP_User( STUDENT ), program_row() );
	$out['record_for'] = array( $found, sr_requests(), $GLOBALS['umeta'][ STUDENT ]['wpcpm_feedback_record'] ?? null, $GLOBALS['umeta'][ STUDENT ]['wpcpm_feedback_record_for'] ?? null );

	delete_transient( 'wpcpm_feedback_' . md5( 'recFB0000000000AA' ) );
	$GLOBALS['sent']  = array();
	$GLOBALS['queue'] = array( response( 200, array( 'id' => 'recFB0000000000AA', 'fields' => array( 'F1- Overall experience so far' => 4 ) ) ) );
	$out['values']    = array( WPCPM_Student_Feedback::values( 'recFB0000000000AA' ), sr_requests(), get_transient( 'wpcpm_feedback_' . md5( 'recFB0000000000AA' ) ) );

	$out['page'] = render_as( STUDENT, false, array( 'F1- Overall experience so far' => 4 ) );
	$out['sent'] = sr_requests();

	// courses(): one batch, the students sync's one read, a student with a stamped row and one with none.
	$GLOBALS['sent']  = array();
	$GLOBALS['queue'] = array( response( 200, array( 'records' => array( array( 'id' => 'recFB0000000000AA', 'fields' => array( 'Email' => 'ana@institution-3.example', 'Institution' => array( HERE ), 'Course' => 'In Sensei' ) ) ) ) ) );
	$courses          = WPCPM_Student_Feedback::courses(
		array(
			'a' => array( 'email' => 'ana@institution-3.example', 'institution' => HERE, 'record' => 'recFB0000000000AA' ),
			'b' => array( 'email' => 'nobody.here@example.org', 'institution' => '', 'record' => '' ),
		),
		new WPCPM_Airtable( WPCPM_Settings::get() ),
		'tblFeedback'
	);
	$out['courses']   = array( $courses, sr_requests() );

	// prior_answers(): nothing cached, so one read on the short timeout.
	$prior = new ReflectionMethod( 'WPCPM_Student_Feedback', 'prior_answers' );
	if ( PHP_VERSION_ID < 80100 ) {
		$prior->setAccessible( true );
	}
	delete_transient( 'wpcpm_feedback_' . md5( 'recFB0000000000AA' ) );
	$GLOBALS['sent']  = array();
	$GLOBALS['queue'] = array( response( 200, array( 'id' => 'recFB0000000000AA', 'fields' => array( 'F3 - Overall experience so far' => 5 ) ) ) );
	$out['prior']     = array( $prior->invoke( null, 'recFB0000000000AA' ), sr_requests(), $GLOBALS['sent'][0]['args']['timeout'] ?? null, get_transient( 'wpcpm_feedback_' . md5( 'recFB0000000000AA' ) ) );

	// forms_for(): a student who left and one who did not, each by the status the row names.
	$GLOBALS['sent'] = array();
	$out['forms']    = array(
		WPCPM_Student_Feedback::forms_for( array( 'program' => 'Dropped out', 'is_past' => true, 'record_id' => 'recFB0000000000AA' ) ),
		WPCPM_Student_Feedback::forms_for( array( 'program' => 'In Sensei', 'record_id' => 'recFB0000000000AA' ) ),
		sr_requests(),
	);

	return $out;
}

$sr_before = sr_off_recording();

// The record's classes, real, on the post stand-ins above, as the Student Report Card's suite loads them; the audit
// trail stays this suite's stand-in, which keeps each row about an enrollment as the record hands it over.
function do_action( $hook, ...$args ) { $GLOBALS['fired'][] = array_merge( array( $hook ), $args ); }
/**
 * The writers of a post's meta, one row a key as the record keeps it: a value the row already holds is no write, as
 * core answers it; a key a check names (`$GLOBALS['pmeta_refuses']`, key => how many more writes are taken first) is
 * refused, as a database that will not take the write; each write is counted while `$GLOBALS['pmeta_writes']` is a list.
 */
function update_post_meta( $id, $key, $value ) {
	if ( isset( $GLOBALS['pmeta_writes'] ) && is_array( $GLOBALS['pmeta_writes'] ) ) {
		$GLOBALS['pmeta_writes'][] = array( (int) $id, (string) $key );
	}
	if ( isset( $GLOBALS['pmeta_refuses'][ $key ] ) ) {
		if ( $GLOBALS['pmeta_refuses'][ $key ] <= 0 ) {
			return false;
		}
		--$GLOBALS['pmeta_refuses'][ $key ];
	}
	$rows = $GLOBALS['pmeta'][ (int) $id ][ $key ] ?? array();
	$set  = array_fill( 0, max( 1, count( $rows ) ), sr_as_meta( stripslashes_deep( $value ) ) );
	if ( serialize( $rows ) === serialize( $set ) ) {
		return false;
	}
	$GLOBALS['pmeta'][ (int) $id ][ $key ] = $set;
	return true;
}
function add_post_meta( $id, $key, $value, $unique = false ) {
	if ( $unique && ! empty( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ) {
		return false;
	}
	$GLOBALS['pmeta'][ (int) $id ][ $key ][] = sr_as_meta( stripslashes_deep( $value ) );
	return true;
}
function delete_post_meta( $id, $key, $value = '' ) {
	if ( isset( $GLOBALS['pmeta_writes'] ) && is_array( $GLOBALS['pmeta_writes'] ) ) {
		$GLOBALS['pmeta_writes'][] = array( (int) $id, (string) $key );
	}
	$had = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] );
	unset( $GLOBALS['pmeta'][ (int) $id ][ $key ] );
	return $had;
}
function register_post_type( $type, $args = array() ) {}
function register_post_status( $status, $args = array() ) {}
function update_meta_cache( $type, $ids ) {}
function _prime_post_caches( $ids, $terms = true, $meta = true ) {}
function wp_cache_get_last_changed( $group ) { return '0.1'; }
function wp_cache_supports( $feature ) { return false; }
function wp_cache_flush_runtime() { return false; }
function add_option( $k, $v = '', $d = '', $a = 'yes' ) { if ( array_key_exists( $k, $GLOBALS['opts'] ) ) { return false; } $GLOBALS['opts'][ $k ] = $v; return true; }
function get_post_time( $format, $gmt = false, $post = null, $translate = false ) { return time(); }
function get_userdata( $id ) { return (int) $id > 0 ? new WP_User( (int) $id ) : false; }
require_once __DIR__ . '/stubs/options-lock-wpdb.php';
if ( ! isset( $GLOBALS['wpdb'] ) ) {
	$GLOBALS['wpdb'] = new WPCPM_Test_Options_Wpdb();
}
foreach ( array( 'includes/class-wpcpm-language.php', 'includes/class-wpcpm-lock.php', 'includes/class-wpcpm-cohort.php', 'includes/modules/class-wpcpm-people-keys.php', 'includes/modules/class-wpcpm-enrollment-states.php', 'includes/modules/class-wpcpm-enrollments.php', 'includes/modules/class-wpcpm-mentor-records.php', 'includes/modules/class-wpcpm-people-fill.php', 'includes/modules/class-wpcpm-people.php', 'includes/modules/class-wpcpm-mentor-directory.php', 'includes/modules/class-wpcpm-countries-added.php', 'includes/modules/class-wpcpm-countries.php', 'includes/tools/class-wpcpm-mentor-checker-profile.php', 'includes/modules/class-wpcpm-people-views.php' ) as $sr_file ) {
	require_once __DIR__ . '/../' . $sr_file;
}
ck( 'the record\'s classes are loaded for the checks below', array( class_exists( 'WPCPM_People' ), class_exists( 'WPCPM_People_Views' ), class_exists( 'WPCPM_Enrollments' ) ), array( true, true, true ) );

/** The setting that puts the site's record in charge, on or off. */
function sr_on_site( $on ) {
	$settings                   = $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] ?? array();
	$settings['people_on_site'] = (bool) $on;
	$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = $settings;
}

sr_on_site( false );
$sr_after = sr_off_recording();
ck( 'off, with the record loaded: record_for() asks Airtable once, by address, and stamps the row; values() asks once and caches it',
	array( count( $sr_after['record_for'][1] ), $sr_after['record_for'][1][0][0] ?? '', false !== strpos( rawurldecode( $sr_after['record_for'][1][0][1] ?? '' ), 'LOWER({Email})' ), $sr_after['record_for'][0], $sr_after['record_for'][2], count( $sr_after['values'][1] ), $sr_after['values'][1][0][0] ?? '', $sr_after['values'][2] ),
	array( 1, 'GET', true, 'recFB0000000000AA', 'recFB0000000000AA', 1, 'GET', array( 'F1- Overall experience so far' => 4 ) ) );
ck( 'off: the recordings of record_for(), values() and a drawing are the same with the record loaded as without it',
	sha1( serialize( $sr_after ) ), sha1( serialize( $sr_before ) ) );
// Taken on the surveys as they stood before they read the record, and pinned: request for request, and the drawing.
ck( 'off: the recording is the one taken before the surveys could read the record',
	array( sha1( serialize( array( $sr_after['record_for'], $sr_after['values'] ) ) ), sha1( $sr_after['page'] ), $sr_after['sent'] ),
	array( '142fe089f774d576ac435a43b09503ba25873fad', 'ae804f2fd04157b68959f9828e7fad7cb5e8bc9b', array() ) );
ck( 'off: courses() asks Airtable once for the batch and reads the course off the row; prior_answers() reads the row once, on the short timeout, and caches nothing; forms_for() reads the status',
	array( $sr_after['courses'][0], count( $sr_after['courses'][1] ), $sr_after['courses'][1][0][0] ?? '', $sr_after['prior'][0], count( $sr_after['prior'][1] ), (float) $sr_after['prior'][2] === (float) WPCPM_Student_Graduation::REQUEST_MAX, $sr_after['prior'][3], $sr_after['forms'] ),
	array( array( 'a' => 'In Sensei', 'b' => '' ), 1, 'GET', array( 'F3 - Overall experience so far' => 5 ), 1, true, false, array( array( 'f4' ), array( 'f1', 'f2', 'f3' ), array() ) ) );
ck( 'off: the recordings of courses(), prior_answers() and forms_for() are the ones taken on the class before',
	array( sha1( serialize( $sr_after['courses'] ) ), sha1( serialize( $sr_after['prior'] ) ), sha1( serialize( $sr_after['forms'] ) ) ),
	array( 'b1dd7a3ffc8e28c171d11bec0c62499550c1c9f8', '2cf6c86c34cac6d415b4a70831c2fa5f5ecbb161', '6bd6b05a3eabf369cbe7660916fcaeda1db84843' ) );

/** A scalar as post meta gives it back: a string, false and null empty; an array as it is. */
function sr_as_meta( $value ) {
	if ( is_array( $value ) ) {
		return $value;
	}
	if ( is_bool( $value ) ) {
		return $value ? '1' : '';
	}
	return null === $value ? '' : (string) $value;
}

/**
 * An enrollment as the fill leaves it: its fields by name.
 *
 * @param string $key    The key, also the post's title.
 * @param int    $author The account.
 * @param array  $fields Field names of `WPCPM_Enrollments::FIELDS`.
 * @return int The post ID.
 */
function sr_enrollment( $key, $author, array $fields ) {
	$GLOBALS['posts_next_id'] = ( $GLOBALS['posts_next_id'] ?? 500 ) + 1;
	$post                     = new WP_Post();
	$post->ID                 = $GLOBALS['posts_next_id'];
	$post->post_type          = WPCPM_Enrollments::POST_TYPE;
	$post->post_status        = 'private';
	$post->post_title         = $key;
	$post->post_author        = (string) (int) $author;
	$GLOBALS['posts'][ $post->ID ] = $post;
	foreach ( array_merge( array( 'key' => $key ), $fields ) as $field => $value ) {
		$GLOBALS['pmeta'][ $post->ID ][ WPCPM_Enrollments::FIELDS[ $field ] ] = array( sr_as_meta( $value ) );
	}
	return $post->ID;
}

// Account 61 holds two enrollments: the current one on the 150-hour track, whose Form 1 holds a rating, a free text
// answer and the mentor it was about, its Form 2 nothing; and one dropped out of the 50-hour track earlier, whose
// Form 1 holds another rating. The stamps of the Feedback row are left as a sync would have left them.
define( 'SR_SID', 61 );
$sr_cur      = 'enrABCDEFGHIJKLMN';
$sr_old      = 'enrOLDERDROP00061';
$sr_mentor   = 'mntSITE00000000M1';
$sr_rating   = 'F1- Overall experience so far';
$sr_helped   = 'F1 - What helped you most in getting started?';
$sr_free     = "\u{0627}\u{0644}\u{0648}\u{0627}\u{062D}\u{0629} \u{0627}\u{0644}\u{062E}\u{0636}\u{0631}\u{0627}\u{0621} \u{0643}\u{0627}\u{0646}\u{062A} \u{0645}\u{0641}\u{064A}\u{062F}\u{0629}";
$sr_name     = "P\u{0103}dure \u{00CE}nalt\u{0103}";
$sr_cur_post = sr_enrollment( $sr_cur, SR_SID, array( 'name' => $sr_name, 'email' => 'padure.inalta@example.org', 'track' => '150h', 'status' => WPCPM_Program::STATUS_150H, 'state' => 'enrolled', 'current' => '1', 'start' => '2026-09-01', 'mentor' => $sr_mentor, 'feedback' => array(
	'f1' => array( 'answers' => array( $sr_rating => '5', $sr_helped => $sr_free ), 'mentor' => $sr_mentor, 'time' => 1790000000 ),
	'f2' => array( 'answers' => array(), 'mentor' => '', 'time' => 0 ),
) ) );
$sr_old_post = sr_enrollment( $sr_old, SR_SID, array( 'name' => $sr_name, 'email' => 'padure.inalta@example.org', 'track' => '50h', 'status' => WPCPM_Program::STATUS_50H, 'state' => 'dropped_out', 'start' => '2026-02-01', 'end' => '2026-04-30', 'feedback' => array(
	'f1' => array( 'answers' => array( $sr_rating => '3' ), 'mentor' => '', 'time' => 1780000000 ),
	'f4' => array( 'answers' => array( 'F4 - What could we have done differently?' => 'Exams' ), 'mentor' => '', 'time' => 1781000000 ),
) ) );
$sr_stamps = array( 'wpcpm_feedback_record' => 'recFB0000000000ZZ', 'wpcpm_feedback_record_for' => HERE );

/** Account 61's meta as the checks below start it: the Feedback row's stamps a sync left, nothing else. */
function sr_reset() {
	global $sr_stamps;
	$GLOBALS['umeta'][ SR_SID ] = $sr_stamps;
	$GLOBALS['sent']            = array();
	$GLOBALS['queue']           = array();
	$_GET                       = array();
	$_POST                      = array();
}

/** The transients the surveys keep, by name. */
function sr_cached() {
	return array_values( array_filter( array_keys( $GLOBALS['opts'] ), static function ( $k ) { return 0 === strpos( (string) $k, 'T_wpcpm_feedback_' ); } ) );
}

sr_on_site( true );
$GLOBALS['refuse_unqueued'] = true;
sr_reset();
$sr_cached_before = sr_cached();
$sr_program       = WPCPM_Students_Sync::get_program( SR_SID );
ck( 'site mode: the card\'s enrollment is the current one, the server\'s own choice',
	array( $sr_program['record_id'] ?? null, WPCPM_Student_Report_Form::enrollment_key( SR_SID ) ), array( $sr_cur, $sr_cur ) );

$sr_found  = WPCPM_Student_Feedback::record_for( new WP_User( SR_SID ), $sr_program );
$sr_values = WPCPM_Student_Feedback::values( $sr_found );
ck( 'site mode: record_for() answers the enrollment\'s key; values() holds Form 1\'s two answers byte for byte and its mentor as a linked cell; nothing asked of Airtable, nothing cached',
	array( $sr_found, $sr_values, $GLOBALS['sent'], sr_cached() ),
	array( $sr_cur, array( $sr_rating => '5', $sr_helped => $sr_free, 'F1 - Mentor' => array( $sr_mentor ) ), array(), $sr_cached_before ) );
ck( 'site mode: the stamps of the Feedback row are left as they were', array_intersect_key( $GLOBALS['umeta'][ SR_SID ], $sr_stamps ), $sr_stamps );
ck( 'site mode: the current enrollment\'s values() holds nothing of the earlier one\'s Form 1 or Form 4',
	array( is_array( $sr_values ), is_array( $sr_values ) && in_array( '3', $sr_values, true ), is_array( $sr_values ) && array_key_exists( 'F4 - What could we have done differently?', $sr_values ) ), array( true, false, false ) );
ck( 'site mode: the earlier enrollment\'s values() is its own',
	WPCPM_Student_Feedback::values( $sr_old ), array( $sr_rating => '3', 'F4 - What could we have done differently?' => 'Exams' ) );
ck( 'site mode: values() of no key, a padded key, a mentor key or a key no enrollment holds',
	array( WPCPM_Student_Feedback::values( '' ), WPCPM_Student_Feedback::values( " {$sr_cur}\n" ) === $sr_values, WPCPM_Student_Feedback::values( $sr_mentor ), WPCPM_Student_Feedback::values( 'enrNOSUCHENROLL01' ), WPCPM_Student_Feedback::values( 'recFB0000000000AA' ), $GLOBALS['sent'] ),
	array( array(), true, array(), array(), array(), array() ) );

// The older forms' answers first, then each form's over them; a form's mentor only where the form names a column.
$sr_layer_post = sr_enrollment( 'enrLAYEREDFORMS01', 62, array( 'track' => '150h', 'status' => WPCPM_Program::STATUS_150H, 'state' => 'enrolled', 'current' => '1', 'feedback' => array(
	'f50h'  => array( 'answers' => array( 'F50H - How relevant was what you did to what you study?' => '4' ), 'mentor' => $sr_mentor, 'time' => 0 ),
	'f2'    => array( 'answers' => array( 'F2 - Overall experience so far' => '2' ), 'mentor' => $sr_mentor, 'time' => 0 ),
	'older' => array( 'answers' => array( 'How confident do you feel contributing' => '1', 'F2 - Overall experience so far' => '9' ), 'mentor' => '', 'time' => 0 ),
	'f1'    => array( 'answers' => array( $sr_rating => '4' ), 'mentor' => '', 'time' => 0 ),
) ) );
ck( 'site mode: the forms before the website first, then Form 1, 2, 3, 4 and the 50-hour form over them; a mentor only as its form\'s own column',
	WPCPM_Student_Feedback::values( 'enrLAYEREDFORMS01' ),
	array( 'How confident do you feel contributing' => '1', 'F2 - Overall experience so far' => '2', $sr_rating => '4', 'F2 - Mentor' => array( $sr_mentor ), 'F50H - How relevant was what you did to what you study?' => '4' ) );

// The other readers: no request, whatever they are asked.
$sr_courses = WPCPM_Student_Feedback::courses(
	array( 'a' => array( 'email' => 'padure.inalta@example.org', 'institution' => HERE, 'record' => 'recFB0000000000ZZ' ), 'b' => array( 'email' => '' ) ),
	new WPCPM_Airtable( WPCPM_Settings::get() ),
	'tblFeedback'
);
ck( 'site mode: courses() answers every key empty and asks nothing', array( $sr_courses, $GLOBALS['sent'] ), array( array( 'a' => '', 'b' => '' ), array() ) );

$sr_prior = new ReflectionMethod( 'WPCPM_Student_Feedback', 'prior_answers' );
if ( PHP_VERSION_ID < 80100 ) {
	$sr_prior->setAccessible( true );
}
ck( 'site mode: the answers before a save are values(), with no request', array( $sr_prior->invoke( null, $sr_cur ), $GLOBALS['sent'] ), array( $sr_values, array() ) );

$sr_states = array();
foreach ( array( 'enrolled', 'paused', 'pending', 'graduated', 'dropped_out', 'not_moving_forward', 'failed' ) as $sr_state ) {
	$GLOBALS['pmeta'][ $sr_layer_post ][ WPCPM_Enrollments::FIELDS['state'] ] = array( $sr_state );
	$sr_states[ $sr_state ] = WPCPM_Student_Feedback::forms_for( array( 'program' => WPCPM_Program::STATUS_150H ), 'enrLAYEREDFORMS01' );
}
ck( 'site mode: forms_for() reads the enrollment\'s state: Form 4 for one who left, the three stage forms for every other, a graduate included',
	$sr_states,
	array( 'enrolled' => array( 'f1', 'f2', 'f3' ), 'paused' => array( 'f1', 'f2', 'f3' ), 'pending' => array( 'f1', 'f2', 'f3' ), 'graduated' => array( 'f1', 'f2', 'f3' ), 'dropped_out' => array( 'f4' ), 'not_moving_forward' => array( 'f4' ), 'failed' => array( 'f4' ) ) );
ck( 'site mode: forms_for() with no key reads the program row\'s enrollment, not its status',
	array( WPCPM_Student_Feedback::forms_for( array( 'record_id' => $sr_old, 'program' => WPCPM_Program::STATUS_150H ) ), WPCPM_Student_Feedback::forms_for( array( 'record_id' => $sr_cur, 'program' => 'Dropped out', 'is_past' => true ) ) ),
	array( array( 'f4' ), array( 'f1', 'f2', 'f3' ) ) );

// No enrollment at all: the surveys' own "none", nothing made, nothing stamped.
sr_reset();
$GLOBALS['umeta'][77777] = $sr_stamps;
$sr_none = WPCPM_Student_Feedback::record_for( new WP_User( 77777 ), array( 'email' => 'no.enrollment@example.org', 'program' => WPCPM_Program::STATUS_150H ), true );
ck( 'site mode: record_for( ..., true ) for an account with no enrollment answers wpcpm_feedback_none, makes no Feedback row and leaves the stamps',
	array( is_wp_error( $sr_none ) ? $sr_none->get_error_code() : $sr_none, is_wp_error( $sr_none ) ? $sr_none->get_error_message() : '', $GLOBALS['sent'], $GLOBALS['umeta'][77777] ),
	array( 'wpcpm_feedback_none', 'You have no feedback record yet.', array(), $sr_stamps ) );

/**
 * Account 61's feedback section on a new request, drawn by the student or an Administrator, with a key asked in the
 * address or in the posted fields.
 *
 * @param string $asked The key asked, '' for none.
 * @param int    $as    Who draws it: the student when 0, else an Administrator's account.
 * @param string $where `get` or `post`.
 * @return string
 */
function sr_page( $asked = '', $as = 0, $where = 'get' ) {
	sr_reset();
	$memo = new ReflectionProperty( 'WPCPM_Flash', 'taken' );
	if ( PHP_VERSION_ID < 80100 ) {
		$memo->setAccessible( true );
	}
	$memo->setValue( null, array() );
	$GLOBALS['uid']  = $as ? $as : SR_SID;
	$GLOBALS['caps'] = (bool) $as;
	if ( '' !== $asked ) {
		if ( 'get' === $where ) {
			$_GET = array( 'wpcpm_enrollment' => $asked );
		} else {
			$_POST = array( 'wpcpm_enrollment' => $asked );
		}
	}
	ob_start();
	WPCPM_Student_Feedback::render( new WP_User( SR_SID ), WPCPM_Students_Sync::get_program( SR_SID ) );
	$html            = (string) ob_get_clean();
	$_GET            = array();
	$_POST           = array();
	$GLOBALS['uid']  = 0;
	$GLOBALS['caps'] = false;
	return $html;
}

$sr_cur_page = sr_page();
ck( 'site mode, the current enrollment drawn by the student: its answers in a form with Save, and no request',
	array( false !== strpos( $sr_cur_page, esc_textarea( $sr_free ) ), substr_count( $sr_cur_page, '<form' ) > 0, false !== strpos( $sr_cur_page, 'Save my answers' ), $GLOBALS['sent'] ),
	array( true, true, true, array() ) );
foreach ( array( 'the student' => 0, 'an Administrator' => MANAGER ) as $sr_who => $sr_as ) {
	$sr_old_page = sr_page( $sr_old, $sr_as );
	ck( "site mode, the earlier enrollment opened by {$sr_who}: its own Form 4 answer drawn, read-only, no form and no Save, nothing of the current one's, no request",
		array( false !== strpos( $sr_old_page, 'Exams' ), strpos( $sr_old_page, '<form' ), strpos( $sr_old_page, 'Save my answers' ), false !== strpos( $sr_old_page, 'wpcpm-report--readonly' ), strpos( $sr_old_page, esc_textarea( $sr_free ) ), $GLOBALS['sent'] ),
		array( true, false, false, true, false, array() ) );
}
ck( 'site mode, the earlier key in the posted fields alone: the current enrollment drawn, as a form',
	array( false !== strpos( sr_page( $sr_old, 0, 'post' ), esc_textarea( $sr_free ) ), substr_count( sr_page( $sr_old, 0, 'post' ), '<form' ) > 0 ),
	array( true, true ) );
$_GET = array( 'wpcpm_enrollment' => $sr_old );
ck( 'site mode, the earlier key asked in the address: record_for() still answers the current enrollment',
	array( WPCPM_Student_Report_Form::shown_key( SR_SID ), WPCPM_Student_Feedback::record_for( new WP_User( SR_SID ), WPCPM_Students_Sync::get_program( SR_SID ), true ), $GLOBALS['sent'] ),
	array( $sr_old, $sr_cur, array() ) );
$_GET = array();

/**
 * A save of Form 1 for account 61, by the student or an Administrator, the earlier enrollment's key in the address,
 * in the posted fields or in both: which enrollment it wrote. The current enrollment is put back as it was afterwards,
 * for the checks below.
 *
 * @param string $where `get`, `post` or `both`.
 * @param int    $as    Who posts it: the student when 0, else an Administrator's account.
 * @return array Whether the current enrollment's Form 1 holds the answer posted, whether the earlier enrollment is
 *               byte for byte what it was, the enrollments the history rows name, and the requests.
 */
function sr_save_with_earlier( $where, $as = 0 ) {
	global $sr_old, $sr_helped, $sr_cur_post, $sr_old_post;
	sr_reset();
	$memo = new ReflectionProperty( 'WPCPM_Flash', 'taken' );
	if ( PHP_VERSION_ID < 80100 ) {
		$memo->setAccessible( true );
	}
	$memo->setValue( null, array() );
	$GLOBALS['uid']      = $as ? $as : SR_SID;
	$GLOBALS['caps']     = (bool) $as;
	$GLOBALS['redirect'] = '';
	$GLOBALS['enr_rows'] = array();
	$cur_was             = $GLOBALS['pmeta'][ $sr_cur_post ];
	$old_was             = serialize( $GLOBALS['pmeta'][ $sr_old_post ] );
	$answer              = 'The mentor calls, ' . $where . ( $as ? ', typed up for the student.' : '.' );
	$_POST               = array( 'student' => (string) SR_SID, 'form' => 'f1', 'feedback' => array( WPCPM_Student_Feedback::key( $sr_helped ) => $answer ) );
	if ( 'post' !== $where ) {
		$_GET = array( 'wpcpm_enrollment' => $sr_old );
	}
	if ( 'get' !== $where ) {
		$_POST['wpcpm_enrollment'] = $sr_old;
	}
	try {
		WPCPM_Student_Feedback::handle_save();
	} catch ( Left $e ) {
		// Where the handler meant to end.
	}
	$feedback = $GLOBALS['pmeta'][ $sr_cur_post ][ WPCPM_Enrollments::FIELDS['feedback'] ][0] ?? array();
	$out      = array(
		( $feedback['f1']['answers'][ $sr_helped ] ?? null ) === $answer,
		serialize( $GLOBALS['pmeta'][ $sr_old_post ] ) === $old_was,
		array_values( array_unique( array_column( $GLOBALS['enr_rows'], 'enrollment' ) ) ),
		sr_requests(),
	);
	$GLOBALS['pmeta'][ $sr_cur_post ] = $cur_was;
	unset( $GLOBALS['umeta'][ $as ? $as : SR_SID ]['wpcpm_flash'] );
	$_GET            = array();
	$_POST           = array();
	$GLOBALS['uid']  = 0;
	$GLOBALS['caps'] = false;
	return $out;
}

ck( 'site mode, a save posted with the earlier key in the address or in the posted fields writes the current enrollment and leaves the earlier one byte for byte, with no request',
	array( sr_save_with_earlier( 'get' ), sr_save_with_earlier( 'post' ) ),
	array_fill( 0, 2, array( true, true, array( $sr_cur ), array() ) ) );
ck( 'site mode, an Administrator viewing the student saves with the earlier key in the address, in the posted fields or in both: the current enrollment is written, the earlier one is byte for byte what it was, and nothing is asked of Airtable',
	array( sr_save_with_earlier( 'get', MANAGER ), sr_save_with_earlier( 'post', MANAGER ), sr_save_with_earlier( 'both', MANAGER ) ),
	array_fill( 0, 3, array( true, true, array( $sr_cur ), array() ) ) );

// record_for() answers the card's own choice whatever program row it is handed.
sr_reset();
$sr_rows = array(
	'the earlier enrollment\'s'  => array( 'record_id' => $sr_old, 'program' => WPCPM_Program::STATUS_50H ),
	'another student\'s'         => array( 'record_id' => 'enrLAYEREDFORMS01', 'program' => WPCPM_Program::STATUS_150H ),
	'an empty one'               => array(),
	'one naming a mentor key'    => array( 'record_id' => $sr_mentor ),
);
$sr_got = array();
foreach ( $sr_rows as $sr_label => $sr_row ) {
	$sr_got[ $sr_label ] = WPCPM_Student_Feedback::record_for( new WP_User( SR_SID ), $sr_row, true );
}
ck( 'site mode: record_for() answers the card\'s own key whatever program row it is handed, and asks nothing',
	array( $sr_got, $GLOBALS['sent'] ), array( array_fill_keys( array_keys( $sr_rows ), $sr_cur ), array() ) );

// forms_for(): a registration waiting for a decision and a spam row ask the stage forms, since neither left a track
// it was on; a key no enrollment holds reads as no state; a padded key is trimmed. Nothing is asked of Airtable.
$GLOBALS['sent'] = array();
$sr_ff           = array();
foreach ( array( 'registered', 'spam' ) as $sr_state ) {
	$GLOBALS['pmeta'][ $sr_layer_post ][ WPCPM_Enrollments::FIELDS['state'] ] = array( $sr_state );
	$sr_ff[ $sr_state ] = WPCPM_Student_Feedback::forms_for( array( 'program' => 'Dropped out', 'is_past' => true ), 'enrLAYEREDFORMS01' );
}
$GLOBALS['pmeta'][ $sr_layer_post ][ WPCPM_Enrollments::FIELDS['state'] ] = array( 'enrolled' );
$sr_ff['no such key'] = WPCPM_Student_Feedback::forms_for( array( 'program' => 'Dropped out', 'is_past' => true ), 'enrNOSUCHENROLL01' );
$sr_ff['padded']      = WPCPM_Student_Feedback::forms_for( array( 'program' => WPCPM_Program::STATUS_150H ), " {$sr_old}\n" );
ck( 'site mode: forms_for() asks the stage forms of a registration waiting for a decision, a spam row and a key no enrollment holds, Form 4 of a padded key of one who left, and asks nothing',
	array( $sr_ff, $GLOBALS['sent'] ),
	array( array( 'registered' => array( 'f1', 'f2', 'f3' ), 'spam' => array( 'f1', 'f2', 'f3' ), 'no such key' => array( 'f1', 'f2', 'f3' ), 'padded' => array( 'f4' ) ), array() ) );

// values() answers text for every answer: a rating stored as a number, a tick stored as a boolean.
sr_enrollment( 'enrTYPEDANSWERS01', 63, array( 'track' => '150h', 'status' => WPCPM_Program::STATUS_150H, 'state' => 'enrolled', 'current' => '1', 'feedback' => array(
	'f3' => array( 'answers' => array( 'F3 - Overall experience so far' => 4, $contact => true ), 'mentor' => '', 'time' => 0 ),
) ) );
ck( 'site mode: values() answers text, a stored number and a stored boolean included',
	WPCPM_Student_Feedback::values( 'enrTYPEDANSWERS01' ), array( 'F3 - Overall experience so far' => '4', $contact => '1' ) );

// An outcome pending and typing kept for Form 4 when the earlier track is opened in another tab: the earlier track
// takes neither, and leaves both for the current card.
$sr_f4_key = WPCPM_Student_Feedback::key( 'F4 - What could we have done differently?' );
$sr_two_tabs = static function () use ( $sr_f4_key ) {
	$GLOBALS['uid'] = SR_SID;
	WPCPM_Flash::set( 'feedback', 'feedback-saved' );
	WPCPM_Flash::set( 'feedback-form', 'f4' );
	WPCPM_Flash::keep( 'feedback:f4:user-' . SR_SID, array( $sr_f4_key => 'Typed in the other tab.' ) );
};
sr_reset();
$sr_memo = new ReflectionProperty( 'WPCPM_Flash', 'taken' );
if ( PHP_VERSION_ID < 80100 ) {
	$sr_memo->setAccessible( true );
}
$sr_memo->setValue( null, array() );
$sr_two_tabs();
$sr_flash_before = $GLOBALS['umeta'][ SR_SID ]['wpcpm_flash'] ?? null;
$_GET            = array( 'wpcpm_enrollment' => $sr_old );
$GLOBALS['caps'] = false;
ob_start();
WPCPM_Student_Feedback::render( new WP_User( SR_SID ), WPCPM_Students_Sync::get_program( SR_SID ) );
$sr_tab_page     = (string) ob_get_clean();
$_GET            = array();
ck( 'site mode, the earlier track opened while a save\'s outcome and its typing wait: neither is drawn, no form is drawn open, and both are left for the current card',
	array( strpos( $sr_tab_page, 'Thank you. Your answers have been sent.' ), strpos( $sr_tab_page, 'Typed in the other tab.' ), strpos( $sr_tab_page, '" open>' ), $GLOBALS['umeta'][ SR_SID ]['wpcpm_flash'] ?? null ),
	array( false, false, false, $sr_flash_before ) );
$GLOBALS['uid'] = 0;

// The note about another person's feedback: never on an opened earlier track, still on the current track for a reader
// who may not edit it.
$sr_note      = esc_html( 'This is the student\'s own feedback, so it is shown here but not editable.' );
$sr_earlier_s = sr_page( $sr_old );
$sr_earlier_a = sr_page( $sr_old, MANAGER );
sr_reset();
$GLOBALS['uid']  = 99;
$GLOBALS['caps'] = false;
ob_start();
WPCPM_Student_Feedback::render( new WP_User( SR_SID ), WPCPM_Students_Sync::get_program( SR_SID ) );
$sr_reader_page  = (string) ob_get_clean();
$GLOBALS['uid']  = 0;
ck( 'site mode: an opened earlier track draws no note of its own, for the student or an Administrator; the current track still draws it, once a form, for a reader who may not edit',
	array( substr_count( $sr_earlier_s, $sr_note ), substr_count( $sr_earlier_a, $sr_note ), substr_count( $sr_reader_page, $sr_note ) > 0, strpos( $sr_reader_page, '<form' ) ),
	array( 0, 0, true, false ) );

// No enrollment of the card's own: two posts hold one key, the lower one another account's, so the account's program
// row names a key whose enrollment is not its own. Nothing can be changed there, and the section says there is no
// feedback record.
sr_enrollment( 'enrTWICEHELDKEY01', 70, array( 'name' => 'Student G', 'track' => '150h', 'status' => WPCPM_Program::STATUS_150H, 'state' => 'enrolled', 'current' => '1', 'start' => '2026-09-01' ) );
sr_enrollment( 'enrTWICEHELDKEY01', 71, array( 'name' => 'Student H', 'track' => '150h', 'status' => WPCPM_Program::STATUS_150H, 'state' => 'enrolled', 'current' => '1', 'start' => '2026-09-01', 'feedback' => array( 'f1' => array( 'answers' => array( $sr_helped => 'Student H wrote this.' ), 'mentor' => '', 'time' => 0 ) ) ) );
$sr_h_program = WPCPM_Students_Sync::get_program( 71 );
$GLOBALS['sent'] = array();
$GLOBALS['uid']  = 71;
$GLOBALS['caps'] = false;
$sr_memo->setValue( null, array() );
ob_start();
WPCPM_Student_Feedback::render( new WP_User( 71 ), $sr_h_program );
$sr_h_page       = (string) ob_get_clean();
$GLOBALS['uid']  = 0;
ck( 'site mode, a program row naming a key whose enrollment is another account\'s: the card has none of its own, so no form and no Save, and the section says "You have no feedback record yet."; no request',
	array( $sr_h_program['record_id'] ?? null, WPCPM_Student_Report_Form::enrollment_key( 71 ), strpos( $sr_h_page, '<form' ), strpos( $sr_h_page, 'Save my answers' ), false !== strpos( $sr_h_page, 'You have no feedback record yet.' ), $GLOBALS['sent'] ),
	array( 'enrTWICEHELDKEY01', '', false, false, true, array() ) );

sr_on_site( false );
$GLOBALS['refuse_unqueued'] = false;

echo "\n=== Once the site keeps the record, a feedback form's save writes the enrollment the card works on (People R2) ===\n";

/** A new request: what the flash read in the last one is forgotten, and every recording starts empty. */
function sw_new_request() {
	$memo = new ReflectionProperty( 'WPCPM_Flash', 'taken' );
	if ( PHP_VERSION_ID < 80100 ) {
		$memo->setAccessible( true );
	}
	$memo->setValue( null, array() );
	$GLOBALS['sent']         = array();
	$GLOBALS['queue']        = array();
	$GLOBALS['redirect']     = '';
	$GLOBALS['enr_rows']     = array();
	$GLOBALS['fired']        = array();
	$GLOBALS['pmeta_writes'] = array();
	$GLOBALS['post_reads']   = array();
	$_GET                    = array();
	$_POST                   = array();
}

/** A value with every time in it set to 0: the keys `time` and `at`, at any depth. */
function sw_untimed( $value ) {
	if ( ! is_array( $value ) ) {
		return $value;
	}
	foreach ( $value as $key => $inner ) {
		$value[ $key ] = in_array( $key, array( 'time', 'at' ), true ) && is_int( $inner ) ? 0 : sw_untimed( $inner );
	}
	return $value;
}

/**
 * A save of one form on a new request, by the student or by another account.
 *
 * @param int    $sid     The student whose card the form is on.
 * @param string $form    The form.
 * @param array  $answers Column name => the value posted.
 * @param int    $as      Who posts it: the student when 0, else an Administrator's account.
 * @param array  $extra   More posted fields beside the form's own.
 * @param array  $get     What the address asks.
 * @return array `flash` (the outcome its sender reads next), `went`, `rows` (the history rows handed to the trail),
 *               `sent` (the requests), `fired` (the actions), `writes` (the post meta writes) and `reads` (the posts read).
 */
function sw_save( $sid, $form, array $answers, $as = 0, array $extra = array(), array $get = array() ) {
	sw_new_request();
	$actor           = $as ? $as : $sid;
	$GLOBALS['uid']  = $actor;
	$GLOBALS['caps'] = (bool) $as;
	$posted          = array();
	// Slashed, as WordPress hands a post over.
	foreach ( $answers as $column => $value ) {
		$posted[ WPCPM_Student_Feedback::key( $column ) ] = wp_slash( $value );
	}
	$_GET  = $get;
	$_POST = array_merge( $extra, array( 'student' => (string) $sid, 'form' => $form, 'feedback' => $posted ) );
	$went  = '';
	try {
		WPCPM_Student_Feedback::handle_save();
	} catch ( Left $e ) {
		$went = $e->getMessage();
	} catch ( Denied $e ) {
		$went = 'denied: ' . $e->getMessage();
	}
	$flash = $GLOBALS['umeta'][ $actor ]['wpcpm_flash'] ?? array();
	$out   = array(
		'flash'  => isset( $flash['feedback'] ) ? (string) $flash['feedback'] : '',
		'went'   => $went,
		'rows'   => $GLOBALS['enr_rows'],
		'sent'   => sr_requests(),
		'fired'  => $GLOBALS['fired'],
		'writes' => $GLOBALS['pmeta_writes'],
		'reads'  => $GLOBALS['post_reads'],
	);
	$_GET                    = array();
	$_POST                   = array();
	$GLOBALS['uid']          = 0;
	$GLOBALS['caps']         = false;
	$GLOBALS['pmeta_writes'] = null;
	$GLOBALS['post_reads']   = null;
	return $out;
}

/** One field of an enrollment, as its meta row holds it; null for none. */
function sw_stored( $post_id, $field ) {
	return $GLOBALS['pmeta'][ $post_id ][ WPCPM_Enrollments::FIELDS[ $field ] ][0] ?? null;
}

/** History rows as a check compares them: kind, ground, actor, the enrollment, the sentence and the data. */
function sw_rows( array $rows ) {
	$out = array();
	foreach ( $rows as $row ) {
		$out[] = array( $row['kind'] ?? null, $row['ground'] ?? null, $row['actor'] ?? null, $row['enrollment'] ?? null, $row['message'] ?? null, $row['data'] ?? null );
	}
	return $out;
}

/** What a refused send kept for one form of a student, as the flash holds it: the channel's entry, or null. */
function sw_kept( $sid, $form ) {
	return $GLOBALS['umeta'][ $sid ]['wpcpm_flash'][ 'kept:feedback:' . $form . ':user-' . $sid ] ?? null;
}

/** A student's feedback section as their next request draws it. */
function sw_page( $sid ) {
	sw_new_request();
	$GLOBALS['uid']  = $sid;
	$GLOBALS['caps'] = false;
	ob_start();
	WPCPM_Student_Feedback::render( new WP_User( $sid ), WPCPM_Students_Sync::get_program( $sid ) );
	$html           = (string) ob_get_clean();
	$GLOBALS['uid'] = 0;
	return $html;
}

/**
 * With the setting off: a student's save of Form 1 (three answers, under the mentor of the copies' card) and of Form 3
 * (three answers and the consents), each with every request it sent, every account meta write it made (the times in
 * them set to 0), where it went, what it left cached and each action's name and argument count.
 *
 * @return array
 */
function sw_off_recording() {
	global $list_column, $quote_column, $contact, $proud;
	$saves = array(
		'f1' => array(
			'F1- Overall experience so far'                 => '5',
			'F1 - How clear was choosing your contribution and project?' => 'Very clear',
			'F1 - What helped you most in getting started?' => 'The mentor calls.',
		),
		'f3' => array(
			'F3 - Overall experience so far' => '4',
			$proud                           => 'I fixed a broken link in the docs.',
			'F3 - How likely are you to recommend WP Credits to another student?' => 'Likely',
			$list_column                     => 'Yes, with my name',
			$quote_column                    => 'No',
			$contact                         => '1',
		),
	);
	$out = array();
	foreach ( $saves as $form => $answers ) {
		sw_new_request();
		$GLOBALS['uid']              = STUDENT;
		$GLOBALS['caps']             = false;
		$GLOBALS['umeta'][ STUDENT ] = array(
			'wpcpm_student_program'     => program_row(),
			'wpcpm_student_institution' => HERE,
			'wpcpm_feedback_record'     => 'recFB0000000000AA',
			'wpcpm_feedback_record_for' => HERE,
			'wpcpm_student_mentor'      => array( 'record_id' => 'recMNT0000000001A', 'name' => 'Mentor A' ),
		);
		// The row's answers before the save, from the record cache, so the save reads nothing first.
		$GLOBALS['opts'][ 'T_wpcpm_feedback_' . md5( 'recFB0000000000AA' ) ] = array();
		$GLOBALS['queue']        = array( response( 200, array( 'records' => array( array( 'id' => 'recFB0000000000AA' ) ) ) ) );
		$GLOBALS['umeta_writes'] = array();
		$posted                  = array();
		foreach ( $answers as $column => $value ) {
			$posted[ WPCPM_Student_Feedback::key( $column ) ] = wp_slash( $value );
		}
		$_POST = array( 'student' => (string) STUDENT, 'form' => $form, 'feedback' => $posted );
		$went  = '';
		try {
			WPCPM_Student_Feedback::handle_save();
		} catch ( Left $e ) {
			$went = $e->getMessage();
		}
		$requests = array();
		foreach ( $GLOBALS['sent'] as $request ) {
			$requests[] = array( (string) ( $request['args']['method'] ?? '' ), (string) $request['url'], json_decode( (string) ( $request['args']['body'] ?? '' ), true ) );
		}
		$out[ $form ] = array(
			'requests' => $requests,
			'meta'     => sw_untimed( $GLOBALS['umeta_writes'] ),
			'went'     => $went,
			'cached'   => get_transient( 'wpcpm_feedback_' . md5( 'recFB0000000000AA' ) ),
			'actions'  => array_map( static function ( $action ) { return array( $action[0], count( $action ) - 1 ); }, $GLOBALS['fired'] ),
			'posts'    => count( $GLOBALS['posts'] ),
			'rows'     => $GLOBALS['enr_rows'],
		);
		$GLOBALS['umeta_writes'] = null;
		$_POST                   = array();
	}
	$GLOBALS['uid'] = 0;
	return $out;
}

$sw_off = sw_off_recording();
ck( 'off: a student\'s save of Form 1 is one PATCH of the Feedback row, its cells the three answers and the mentor of the copies\' card as a linked cell, and it lands on feedback-saved',
	array( count( $sw_off['f1']['requests'] ), $sw_off['f1']['requests'][0][0] ?? '', $sw_off['f1']['requests'][0][2]['records'][0] ?? null, $GLOBALS['umeta'][ STUDENT ]['wpcpm_flash']['feedback'] ?? null ),
	array( 1, 'PATCH', array( 'id' => 'recFB0000000000AA', 'fields' => array( 'F1- Overall experience so far' => 5, 'F1 - How clear was choosing your contribution and project?' => 'Very clear', 'F1 - What helped you most in getting started?' => 'The mentor calls.', 'F1 - Mentor' => array( 'recMNT0000000001A' ) ) ), 'feedback-saved' ) );
ck( 'off: a student\'s save of Form 3 with the consents is one PATCH carrying them and the mentor, then the consent stamp among its account meta writes, and it writes no post',
	array( count( $sw_off['f3']['requests'] ), $sw_off['f3']['requests'][0][2]['records'][0]['fields'][ $list_column ] ?? null, $sw_off['f3']['requests'][0][2]['records'][0]['fields'][ $contact ] ?? null, $sw_off['f3']['requests'][0][2]['records'][0]['fields']['F3 - Mentor'] ?? null, in_array( 'wpcpm_report_permissions', array_column( $sw_off['f3']['meta'], 2 ), true ), in_array( 'wpcpm_report_permissions', array_column( $sw_off['f1']['meta'], 2 ), true ), $sw_off['f3']['rows'], $sw_off['f1']['posts'] === $sw_off['f3']['posts'] ),
	array( 1, 'Yes, with my name', true, array( 'recMNT0000000001A' ), true, false, array(), true ) );
// Taken before the answer comparison changed: request for request, every account meta write in its order, where
// each save went, what it left cached and every action's name and argument count in order. Where it goes has a page of its
// own since ("Find it faster", 1 January 2027), which is checked at F5; it is taken out here.
$sw_page = static function ( $went ) { return str_replace( '&wpcpm_page=feedback', '', (string) $went ); };
ck( 'off: the requests, account meta writes and actions of both saves are the ones recorded on the class before',
	sha1( serialize( array( $sw_off['f1']['requests'], $sw_off['f1']['meta'], $sw_page( $sw_off['f1']['went'] ), $sw_off['f1']['cached'], $sw_off['f1']['actions'], $sw_off['f3']['requests'], $sw_off['f3']['meta'], $sw_page( $sw_off['f3']['went'] ), $sw_off['f3']['cached'], $sw_off['f3']['actions'] ) ) ),
	'590044a3f60e4816e07b75dea2c8093f9eded3b5' );
feedback_post( array( 'F1 - What helped you most in getting started?' => 'The mentor calls.' ), 'f1', 422 );
ck( 'off: a write Airtable refuses keeps its outcome and its sentence, letter for letter',
	array( $GLOBALS['umeta'][ STUDENT ]['wpcpm_flash']['feedback'] ?? null, WPCPM_Student_Feedback::message( 'feedback-refused' ) ),
	array( 'feedback-refused', array( 'error', 'Airtable did not take your answers. They are still in the form below: send it again in a moment.' ) ) );
unset( $GLOBALS['umeta'][ STUDENT ]['wpcpm_flash'] );

ck( 'the real audit trail offers what the stand-in stands in for the site\'s record: the grounds in their order, the two kinds and record_enrollment()',
	array(
		(bool) preg_match( '/public static function record_enrollment\(/', $audit_text ),
		false !== strpos( $audit_text, 'return array( self::GROUND_MANAGER, self::GROUND_MEMBER, self::GROUND_TUTOR, self::GROUND_SYSTEM, self::GROUND_MENTOR, self::GROUND_STUDENT );' ),
		false !== strpos( $audit_text, "const KIND_ENROLLMENT_MOVED = 'enrollment_moved';" ),
		false !== strpos( $audit_text, "const KIND_ENROLLMENT_CHANGED = 'enrollment_changed';" ),
		false !== strpos( $audit_text, "const GROUND_MANAGER = 'manager';" ),
		false !== strpos( $audit_text, "const GROUND_MEMBER  = 'member';" ),
		false !== strpos( $audit_text, "const GROUND_TUTOR   = 'tutor';" ),
		false !== strpos( $audit_text, "const GROUND_STUDENT = 'student';" ),
	),
	array_fill( 0, 8, true ) );

sr_on_site( true );
$GLOBALS['refuse_unqueued'] = true;

// Account 64 holds one enrollment made on the site, with a mentor, the answers of the forms before the website and of
// Form 2, and nothing of Form 1 yet.
define( 'SW_SID', 64 );
$sw_key    = 'enrSITE0000000064';
$sw_mentor = 'mntSITE0000000001';
$sw_clear  = 'F1 - How clear was choosing your contribution and project?';
$sw_older  = array( 'answers' => array( 'How confident do you feel contributing' => '2' ), 'mentor' => '', 'time' => 0 );
$sw_f2     = array( 'answers' => array( 'F2 - Overall experience so far' => '4', 'F2 - Do the required hours feel achievable?' => 'Unsure' ), 'mentor' => 'recMNT0000000001A', 'time' => 0 );
$sw_post   = sr_enrollment( $sw_key, SW_SID, array( 'name' => $sr_name, 'email' => 'padure.inalta.two@example.org', 'track' => '150h', 'status' => WPCPM_Program::STATUS_150H, 'state' => 'enrolled', 'current' => '1', 'start' => '2026-10-01', 'mentor' => $sw_mentor, 'feedback' => array( 'older' => $sw_older, 'f2' => $sw_f2 ) ) );
$sw_f1     = array( $sr_rating => '5', $sw_clear => 'Very clear', $sr_helped => $sr_free );

$sw_cached = sr_cached();
$sw_before = time();
$sw_first  = sw_save( SW_SID, 'f1', $sw_f1 );
$sw_after  = time();
$sw_fb     = sw_stored( $sw_post, 'feedback' );
ck( 'site mode, a student\'s save of Form 1: its entry holds the rating as its digits, the choice and the text as typed, the enrollment\'s mentor and the time; it lands on feedback-saved at its form',
	array( $sw_first['flash'], substr( $sw_first['went'], -strlen( '#wpcpm-feedback-f1' ) ), $sw_fb['f1']['answers'] ?? null, $sw_fb['f1']['mentor'] ?? null, is_int( $sw_fb['f1']['time'] ?? null ) && $sw_fb['f1']['time'] >= $sw_before && $sw_fb['f1']['time'] <= $sw_after, array_keys( (array) ( $sw_fb['f1'] ?? array() ) ) ),
	array( 'feedback-saved', '#wpcpm-feedback-f1', array( $sr_rating => '5', $sw_clear => 'Very clear', $sr_helped => $sr_free ), $sw_mentor, true, array( 'answers', 'mentor', 'time' ) ) );
ck( 'site mode: Form 2 and the forms before the website are byte for byte what they were, and no other form gained an entry',
	array( serialize( $sw_fb['f2'] ?? null ) === serialize( $sw_f2 ), serialize( $sw_fb['older'] ?? null ) === serialize( $sw_older ), array_keys( (array) $sw_fb ) ),
	array( true, true, array( 'older', 'f2', 'f1' ) ) );
ck( 'site mode: one history row, on the student ground, by the student, saying only that the feedback changed; no answer is in it',
	array( sw_rows( $sw_first['rows'] ), false !== strpos( serialize( $sw_first['rows'] ), $sr_free ), false !== strpos( serialize( $sw_first['rows'] ), 'Very clear' ) ),
	array( array( array( 'enrollment_changed', 'student', SW_SID, $sw_key, 'Feedback changed.', array( 'feedback' => array( 'changed' => true ) ) ) ), false, false ) );
ck( 'site mode: the save asks Airtable nothing, writes the enrollment once, its feedback and no other field, and announces the change once',
	array( $sw_first['sent'], $sw_first['writes'], array_column( $sw_first['fired'], 0 ), $sw_first['fired'][0][1] ?? null, array_keys( (array) ( $sw_first['fired'][0][2] ?? array() ) ), $sw_first['fired'][0][3] ?? null ),
	array( array(), array( array( $sw_post, WPCPM_Enrollments::META_FEEDBACK ) ), array( 'wpcpm_enrollment_changed' ), $sw_key, array( 'feedback' ), SW_SID ) );
ck( 'site mode: nothing of the save is cached or stamped as a Feedback row\'s would be',
	array( sr_cached() === $sw_cached, isset( $GLOBALS['umeta'][ SW_SID ]['wpcpm_feedback_record'] ), isset( $GLOBALS['umeta'][ SW_SID ]['wpcpm_report_permissions'] ) ),
	array( true, false, false ) );
// Counted on 6 December 2026: the program row read twice (the handler's, and the card's own choice of the enrollment),
// each listing the account's enrollments and reading this one; the card's choice checked; the writer's own read; and
// the store's two, before and under the person's lock.
ck( 'site mode: one save reads the enrollment\'s post eight times at most, and no other post',
	array( count( array_keys( $sw_first['reads'], $sw_post, true ) ) <= 8, array_values( array_unique( $sw_first['reads'] ) ) ),
	array( true, array( $sw_post ) ) );

// The same save again: only a real change is a change. The time the first save wrote is set back, to see it left.
$sw_set_back             = $sw_fb;
$sw_set_back['f1']['time'] = 1790000001;
$GLOBALS['pmeta'][ $sw_post ][ WPCPM_Enrollments::META_FEEDBACK ] = array( $sw_set_back );
$sw_again = sw_save( SW_SID, 'f1', $sw_f1 );
ck( 'site mode, the same save again: nothing is written, no row, no action, the entry and its time as they were, and it lands on feedback-saved',
	array( $sw_again['flash'], $sw_again['writes'], $sw_again['rows'], $sw_again['fired'], serialize( sw_stored( $sw_post, 'feedback' ) ) === serialize( $sw_set_back ), $sw_again['sent'] ),
	array( 'feedback-saved', array(), array(), array(), true, array() ) );

// Blank controls post empty strings; an unticked checkbox posts nothing.
$sw_empty_sid = 1100;
foreach ( WPCPM_Student_Feedback::forms() as $sw_empty_form => $sw_empty_spec ) {
	foreach ( array( 'with a mentor' => $sw_mentor, 'without a mentor' => '' ) as $sw_empty_label => $sw_empty_mentor ) {
		++$sw_empty_sid;
		$sw_empty_post = sr_enrollment( sprintf( 'enrSITE%010d', $sw_empty_sid ), $sw_empty_sid, array( 'name' => 'Student Blank', 'email' => 'blank' . $sw_empty_sid . '@example.org', 'track' => '150h', 'status' => WPCPM_Program::STATUS_150H, 'state' => 'enrolled', 'current' => '1', 'start' => '2026-10-01', 'mentor' => $sw_empty_mentor, 'feedback' => array( 'older' => $sw_older ) ) );
		$sw_empty_answers = array();
		foreach ( $sw_empty_spec['fields'] as $sw_empty_column => $sw_empty_field ) {
			if ( 'checkbox' !== ( $sw_empty_field['type'] ?? '' ) ) {
				$sw_empty_answers[ $sw_empty_column ] = '';
			}
		}
		$sw_empty_before = serialize( $GLOBALS['pmeta'][ $sw_empty_post ] );
		$sw_empty_save   = sw_save( $sw_empty_sid, $sw_empty_form, $sw_empty_answers );
		ck( 'site mode: a never-answered ' . $sw_empty_form . ' sent untouched ' . $sw_empty_label . ' leaves the enrollment alone, with no write, history, action or request, and the usual untouched outcome',
			array( serialize( $GLOBALS['pmeta'][ $sw_empty_post ] ) === $sw_empty_before, $sw_empty_save['writes'], $sw_empty_save['rows'], $sw_empty_save['fired'], $sw_empty_save['sent'], $sw_empty_save['flash'] ),
			array( true, array(), array(), array(), array(), $sw_again['flash'] ) );
	}
}

// Old answers stay with the mentor whose support they describe, even if the enrollment has since changed.
$sw_held_entry = array( 'answers' => array( $sr_rating => 4, $sr_helped => 'Mentor A helped.' ), 'mentor' => $sw_mentor, 'time' => 1790000002 );
$sw_held_post  = sr_enrollment( 'enrSITE0000001190', 1190, array( 'name' => 'Student Held', 'email' => 'held@example.org', 'track' => '150h', 'status' => WPCPM_Program::STATUS_150H, 'state' => 'enrolled', 'current' => '1', 'start' => '2026-10-01', 'mentor' => 'recMNT0000000002B', 'feedback' => array( 'f1' => $sw_held_entry, 'f2' => $sw_f2 ) ) );
$sw_held_before = serialize( $GLOBALS['pmeta'][ $sw_held_post ] );
$sw_held_same   = sw_save( 1190, 'f1', array( $sr_rating => '4', $sr_helped => 'Mentor A helped.' ) );
ck( 'site mode: a mentor difference alone writes nothing and keeps the answers, mentor, time and other forms byte for byte',
	array( $sw_held_same['flash'], $sw_held_same['writes'], $sw_held_same['rows'], $sw_held_same['fired'], serialize( $GLOBALS['pmeta'][ $sw_held_post ] ) === $sw_held_before ),
	array( 'feedback-saved', array(), array(), array(), true ) );
$sw_held_changed = sw_save( 1190, 'f1', array( $sr_rating => '5' ) );
$sw_held_feedback = sw_stored( $sw_held_post, 'feedback' );
ck( 'site mode: an answer changed after the mentor changed writes the enrollment mentor with the new answers once and keeps the other form',
	array( $sw_held_changed['flash'], $sw_held_feedback['f1']['answers'], $sw_held_feedback['f1']['mentor'], $sw_held_feedback['f1']['time'] > $sw_held_entry['time'], $sw_held_feedback['f2'], count( $sw_held_changed['writes'] ), count( $sw_held_changed['rows'] ), count( $sw_held_changed['fired'] ) ),
	array( 'feedback-saved', array( $sr_rating => '5', $sr_helped => 'Mentor A helped.' ), 'recMNT0000000002B', true, $sw_f2, 1, 1, 1 ) );

// What the fill wrote is left alone by a save that changes nothing: line breaks as a browser posts them, and an
// answer the cleaning would alter, are the stored answers still.
$sw_fill_post = sr_enrollment( 'enrSITE0000000072', 72, array( 'name' => 'Student J', 'email' => 'student.j@example.org', 'track' => '150h', 'status' => WPCPM_Program::STATUS_150H, 'state' => 'enrolled', 'current' => '1', 'start' => '2026-10-01', 'feedback' => array(
	'f1' => array( 'answers' => array( $sr_rating => 5, $sr_helped => "One line.\nAnother line.", 'F1 - What was hardest or most confusing?' => '  Kept with its spaces.  ' ), 'mentor' => '', 'time' => 0 ),
) ) );
$sw_fill_was  = serialize( $GLOBALS['pmeta'][ $sw_fill_post ] );
$sw_untouched = sw_save( 72, 'f1', array( $sr_rating => '5', $sr_helped => "One line.\r\nAnother line.", 'F1 - What was hardest or most confusing?' => '  Kept with its spaces.  ' ) );
ck( 'site mode, an untouched save of a form the fill wrote: a stored number, line breaks posted as a browser posts them and an answer the cleaning would trim are no change, so nothing is written',
	array( $sw_untouched['flash'], $sw_untouched['writes'], $sw_untouched['rows'], serialize( $GLOBALS['pmeta'][ $sw_fill_post ] ) === $sw_fill_was ),
	array( 'feedback-saved', array(), array(), true ) );
$sw_lines = sw_save( 72, 'f1', array( $sr_helped => "One line.\r\nA third line." ) );
ck( 'site mode: a changed text is kept with its line breaks as the record keeps them, and the answers it did not post stay as stored, the stored number among them',
	array( sw_stored( $sw_fill_post, 'feedback' )['f1']['answers'] ?? null, count( $sw_lines['rows'] ) ),
	array( array( $sr_rating => 5, $sr_helped => "One line.\nA third line.", 'F1 - What was hardest or most confusing?' => '  Kept with its spaces.  ' ), 1 ) );

// A text answer cleared, a rating changed, and a choice the question does not offer.
$sw_partly = sw_save( SW_SID, 'f1', array( $sr_rating => '4', $sr_helped => '', $sw_clear => 'Clear as mud' ) );
$sw_fb     = sw_stored( $sw_post, 'feedback' );
$sw_p_kept = sw_kept( SW_SID, 'f1' );
ck( 'site mode: a text answer cleared leaves the form\'s answers, a rating changed is stored, and a choice the question does not offer is named at its field, stored nowhere, and the save lands on feedback-partly',
	array( $sw_partly['flash'], $sw_fb['f1']['answers'] ?? null, array_keys( (array) ( $sw_p_kept['problems'] ?? array() ) ), false !== strpos( serialize( $GLOBALS['pmeta'] ), 'Clear as mud' ), false !== strpos( serialize( $sw_partly['rows'] ), 'Clear as mud' ), count( $sw_partly['rows'] ) ),
	array( 'feedback-partly', array( $sr_rating => '4', $sw_clear => 'Very clear' ), array( WPCPM_Student_Feedback::key( $sw_clear ) ), false, false, 1 ) );
$sw_cleared = sw_save( SW_SID, 'f1', array( $sr_rating => '', $sw_clear => '' ) );
ck( 'site mode: a rating and a choice cleared leave the form\'s answers too, and the entry stays, with its mentor',
	array( $sw_cleared['flash'], sw_stored( $sw_post, 'feedback' )['f1']['answers'] ?? null, sw_stored( $sw_post, 'feedback' )['f1']['mentor'] ?? null ),
	array( 'feedback-saved', array(), $sw_mentor ) );

// The consents: never an Administrator's to give, the student's own stamped as before.
$GLOBALS['umeta'][ SW_SID ]['wpcpm_report_permissions'] = array( 'v' => 1, 'time' => 5, 'answers' => array( $list_column => 'No' ), 'wording' => array() );
$sw_stamp_was = $GLOBALS['umeta'][ SW_SID ]['wpcpm_report_permissions'];
$sw_admin     = sw_save( SW_SID, 'f3', array( $proud => 'Typed up from the paper form.', $list_column => 'Yes, with my name', $quote_column => 'Yes, with my name', $contact => '1' ), MANAGER );
$sw_fb        = sw_stored( $sw_post, 'feedback' );
ck( 'site mode, an Administrator saves Form 3 for the student with the consents posted: the answer is written on the manager ground by the Administrator, the consents are dropped and not stored, the student\'s stamp is untouched, and it lands on feedback-not-yours',
	array( $sw_admin['flash'], $sw_fb['f3']['answers'] ?? null, sw_rows( $sw_admin['rows'] ), $GLOBALS['umeta'][ SW_SID ]['wpcpm_report_permissions'] === $sw_stamp_was, isset( $GLOBALS['umeta'][ MANAGER ]['wpcpm_report_permissions'] ), $sw_admin['sent'] ),
	array( 'feedback-not-yours', array( $proud => 'Typed up from the paper form.' ), array( array( 'enrollment_changed', 'manager', MANAGER, $sw_key, 'Feedback changed.', array( 'feedback' => array( 'changed' => true ) ) ) ), true, false, array() ) );
$sw_own   = sw_save( SW_SID, 'f3', array( $list_column => 'Yes, with my name', $quote_column => 'No', $contact => '1' ) );
$sw_fb    = sw_stored( $sw_post, 'feedback' );
$sw_stamp = $GLOBALS['umeta'][ SW_SID ]['wpcpm_report_permissions'] ?? array();
ck( 'site mode, the student saves Form 3\'s consents: they join the form\'s answers, a tick as 1, and the stamp is written as before: the version, a time, the answers and the wording shown',
	array( $sw_own['flash'], $sw_fb['f3']['answers'] ?? null, array_keys( $sw_stamp ), $sw_stamp['v'] ?? null, is_int( $sw_stamp['time'] ?? null ) && $sw_stamp['time'] >= $sw_before, $sw_stamp['answers'] ?? null, $sw_stamp['wording'][ $list_column ] ?? null, $sw_own['sent'] ),
	array( 'feedback-saved', array( $proud => 'Typed up from the paper form.', $contact => '1', $list_column => 'Yes, with my name', $quote_column => 'No' ), array( 'v', 'time', 'answers', 'wording' ), 1, true, array( $contact => true, $list_column => 'Yes, with my name', $quote_column => 'No' ), $forms['f3']['fields'][ $list_column ]['label'], array() ) );
$sw_withdrawn = sw_save( SW_SID, 'f3', array( $list_column => 'No', $quote_column => 'No' ) );
ck( 'site mode: a consent unticked leaves the form\'s answers and is stamped as taken back',
	array( sw_stored( $sw_post, 'feedback' )['f3']['answers'] ?? null, $GLOBALS['umeta'][ SW_SID ]['wpcpm_report_permissions']['answers'] ?? null ),
	array( array( $proud => 'Typed up from the paper form.', $list_column => 'No', $quote_column => 'No' ), array( $contact => false, $list_column => 'No', $quote_column => 'No' ) ) );

// A save the site does not take: the person's lock is held by another change.
$sw_typed    = array( $sr_rating => '3', $sr_helped => "P\u{0103}dure \u{00CE}nalt\u{0103} wrote this,\r\nand a second line." );
$sw_typed_as = array( WPCPM_Student_Feedback::key( $sr_rating ) => '3', WPCPM_Student_Feedback::key( $sr_helped ) => "P\u{0103}dure \u{00CE}nalt\u{0103} wrote this,\nand a second line." );
$sw_fb_was   = serialize( $GLOBALS['pmeta'][ $sw_post ] );
$sw_lock     = WPCPM_Enrollments::lock_name( SW_SID, '' );
$sw_token    = WPCPM_Lock::take( $sw_lock, 30 );
$sw_locked   = sw_save( SW_SID, 'f1', $sw_typed );
WPCPM_Lock::release( $sw_lock, $sw_token );
$sw_l_kept = sw_kept( SW_SID, 'f1' );
ck( 'site mode, the person\'s lock held: nothing is written, no row, no action, no request, what was typed is kept, and the save lands on feedback-site-refused at its form',
	array( '' !== $sw_token, $sw_locked['flash'], substr( $sw_locked['went'], -strlen( '#wpcpm-feedback-f1' ) ), serialize( $GLOBALS['pmeta'][ $sw_post ] ) === $sw_fb_was, $sw_locked['rows'], $sw_locked['fired'], $sw_locked['sent'], $sw_l_kept['values'] ?? null ),
	array( true, 'feedback-site-refused', '#wpcpm-feedback-f1', true, array(), array(), array(), $sw_typed_as ) );
ck( 'feedback-site-refused is said in the error tone, with its sentence letter for letter, which names no Airtable',
	WPCPM_Student_Feedback::message( 'feedback-site-refused' ),
	array( 'error', 'Your answers were not sent just now. They are still in the form below: send it again in a moment.' ) );
$sw_l_flash = $GLOBALS['umeta'][ SW_SID ]['wpcpm_flash'];
$sw_l_form  = disclosure( sw_page( SW_SID ), 'f1' );
// The same page with the outcome Airtable's refusal leaves, for the markup the site's refusal is drawn in.
$GLOBALS['umeta'][ SW_SID ]['wpcpm_flash'] = array_merge( $sw_l_flash, array( 'feedback' => 'feedback-refused' ) );
$sw_l_old = disclosure( sw_page( SW_SID ), 'f1' );
ck( 'site mode: the site\'s refusal is drawn in the markup Airtable\'s refusal is drawn in, sentence for sentence',
	array( '' !== $sw_l_form, str_replace( esc_html( 'Your answers were not sent just now. They are still in the form below: send it again in a moment.' ), esc_html( 'Airtable did not take your answers. They are still in the form below: send it again in a moment.' ), $sw_l_form ) === $sw_l_old ),
	array( true, true ) );
ck( 'site mode: the form the refused save came from is drawn open, with that sentence in it and what was typed in its boxes, and nothing of Airtable',
	array( 1 === preg_match( '/^<details class="wpcpm-report__disclosure wpcpm-feedback" id="wpcpm-feedback-f1" open>/', $sw_l_form ), false !== strpos( $sw_l_form, esc_html( 'Your answers were not sent just now. They are still in the form below: send it again in a moment.' ) ), false !== strpos( $sw_l_form, esc_textarea( "P\u{0103}dure \u{00CE}nalt\u{0103} wrote this,\nand a second line." ) ), false !== strpos( $sw_l_form, 'Airtable' ) ),
	array( true, true, true, false ) );

// The freeze first, then the mode: between the switch's last two steps the site keeps the record and it is still
// frozen. The same save then writes nothing and keeps the same typing under the same name, for the freeze's time.
$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => 1798416300, 'until' => 2145578400, 'by' => 3, 'moved' => 0 );
$sw_frozen = sw_save( SW_SID, 'f1', $sw_typed );
$sw_f_kept = sw_kept( SW_SID, 'f1' );
unset( $GLOBALS['opts']['wpcpm_people_freeze'] );
ck( 'site mode and frozen: the freeze refuses the save before the site\'s record is asked for anything: nothing written, no row, no request, feedback-frozen',
	array( $sw_frozen['flash'], serialize( $GLOBALS['pmeta'][ $sw_post ] ) === $sw_fb_was, $sw_frozen['rows'], $sw_frozen['writes'], $sw_frozen['sent'], count( array_keys( $sw_frozen['reads'], $sw_post, true ) ) ),
	array( 'feedback-frozen', true, array(), array(), array(), 0 ) );
ck( 'a save the site refused keeps the typing as one refused under the freeze keeps it: the same name, the same values, byte for byte; only the freeze keeps it for longer',
	array( $sw_l_kept['values'] ?? null, $sw_l_kept['problems'] ?? null, isset( $sw_l_kept['for'] ), isset( $sw_f_kept['for'] ) ),
	array( $sw_f_kept['values'] ?? array(), $sw_f_kept['problems'] ?? array(), false, true ) );
unset( $GLOBALS['umeta'][ SW_SID ]['wpcpm_flash'] );

// The history cannot hold the change: it did not happen, and the student sends again. Only when the database will not
// put the answers back either does the change stay, and then it is a save.
$GLOBALS['enr_row_refused'] = true;
$sw_no_row                  = sw_save( SW_SID, 'f3', array( $proud => 'A second thought.', $list_column => 'Yes, with my name', $quote_column => 'No' ) );
ck( 'site mode, the history row refused: the answers are put back, nothing is announced, the consent stamp is not written, what was typed is kept, and the save lands on feedback-site-refused',
	array( $sw_no_row['flash'], serialize( $GLOBALS['pmeta'][ $sw_post ] ) === $sw_fb_was, $sw_no_row['fired'], $GLOBALS['umeta'][ SW_SID ]['wpcpm_report_permissions']['answers'][ $list_column ] ?? null, sw_kept( SW_SID, 'f3' )['values'][ WPCPM_Student_Feedback::key( $proud ) ] ?? null ),
	array( 'feedback-site-refused', true, array(), 'No', 'A second thought.' ) );
$GLOBALS['pmeta_refuses'] = array( WPCPM_Enrollments::META_FEEDBACK => 1 );
$sw_stayed                = sw_save( SW_SID, 'f3', array( $proud => 'A second thought.', $list_column => 'Yes, with my name', $quote_column => 'No' ) );
unset( $GLOBALS['pmeta_refuses'] );
$GLOBALS['enr_row_refused'] = false;
ck( 'site mode, the history row refused and the answers not put back: they stayed written, so it is a save: announced, stamped, feedback-saved',
	array( $sw_stayed['flash'], sw_stored( $sw_post, 'feedback' )['f3']['answers'][ $proud ] ?? null, array_column( $sw_stayed['fired'], 0 ), $GLOBALS['umeta'][ SW_SID ]['wpcpm_report_permissions']['answers'][ $list_column ] ?? null ),
	array( 'feedback-saved', 'A second thought.', array( 'wpcpm_enrollment_changed' ), 'Yes, with my name' ) );

// Feedback form 3 finished: the enrollment moves to Pending graduation, once, after its answers are written.
define( 'SW_F3', 65 );
$sw_f3_key  = 'enrSITE0000000065';
$sw_f3_post = sr_enrollment( $sw_f3_key, SW_F3, array( 'name' => 'Student F', 'email' => 'student.f@example.org', 'track' => '150h', 'status' => WPCPM_Program::STATUS_150H, 'state' => 'enrolled', 'current' => '1', 'start' => '2026-10-01', 'mentor' => $sw_mentor ) );
$sw_f3_all  = array_map( 'strval', fill( 'f3', $forms ) );
$sw_f3_last = 'F3 - One main change that would improve the program';
$sw_f3_part = $sw_f3_all;
unset( $sw_f3_part[ $sw_f3_last ] );
$sw_f3_one = sw_save( SW_F3, 'f3', $sw_f3_part );
ck( 'site mode, Form 3 saved one answer short on an enrolled enrollment: the answers are written and nothing moves',
	array( array_key_exists( $sw_f3_last, $sw_f3_all ), $sw_f3_one['flash'], sw_stored( $sw_f3_post, 'state' ), array_column( sw_rows( $sw_f3_one['rows'] ), 0 ) ),
	array( true, 'feedback-saved', 'enrolled', array( 'enrollment_changed' ) ) );
$sw_f3_two = sw_save( SW_F3, 'f3', array( $sw_f3_last => 'Shorter calls.' ) );
ck( 'site mode, the save that finishes Form 3: its answers are written first, then the enrollment moves to Pending graduation on the student ground, announced after the change; nothing is asked of Airtable and no send is left waiting',
	array( $sw_f3_two['flash'], sw_stored( $sw_f3_post, 'state' ), array_map( static function ( $row ) { return array( $row[0], $row[1], $row[2], $row[3] ); }, sw_rows( $sw_f3_two['rows'] ) ), $sw_f3_two['rows'][1]['data'] ?? null, array_column( $sw_f3_two['fired'], 0 ), array_slice( $sw_f3_two['fired'][1] ?? array(), 1 ), $sw_f3_two['sent'], isset( $GLOBALS['umeta'][ SW_F3 ]['wpcpm_student_pending_sent'] ), isset( $GLOBALS['umeta'][ SW_F3 ]['wpcpm_student_pending_owed'] ) ),
	array( 'feedback-saved', 'pending', array( array( 'enrollment_changed', 'student', SW_F3, $sw_f3_key ), array( 'enrollment_moved', 'student', SW_F3, $sw_f3_key ) ), array( 'from' => 'enrolled', 'to' => 'pending', 'reason' => '' ), array( 'wpcpm_enrollment_changed', 'wpcpm_enrollment_moved' ), array( $sw_f3_key, 'enrolled', 'pending', SW_F3 ), array(), false, false ) );
// An Administrator puts the student back on the track; the student then changes an answer of the finished form.
$GLOBALS['pmeta'][ $sw_f3_post ][ WPCPM_Enrollments::FIELDS['state'] ]   = array( 'enrolled' );
$GLOBALS['pmeta'][ $sw_f3_post ][ WPCPM_Enrollments::FIELDS['current'] ] = array( '1' );
$sw_f3_three = sw_save( SW_F3, 'f3', array( $sw_f3_last => 'Shorter calls, and earlier.' ) );
ck( 'site mode, a finished Form 3 changed afterwards: the answer is written and the enrollment is not moved again',
	array( $sw_f3_three['flash'], sw_stored( $sw_f3_post, 'state' ), array_column( sw_rows( $sw_f3_three['rows'] ), 0 ), array_column( $sw_f3_three['fired'], 0 ) ),
	array( 'feedback-saved', 'enrolled', array( 'enrollment_changed' ), array( 'wpcpm_enrollment_changed' ) ) );
$sw_f3_adm_post = sr_enrollment( 'enrSITE0000000066', 66, array( 'name' => 'Student K', 'email' => 'student.k@example.org', 'track' => '150h', 'status' => WPCPM_Program::STATUS_150H, 'state' => 'enrolled', 'current' => '1', 'start' => '2026-10-01' ) );
$sw_f3_adm      = sw_save( 66, 'f3', $sw_f3_all, MANAGER );
ck( 'site mode, an Administrator finishes Form 3 for a student: the answers and the move are both on the manager ground, by the Administrator',
	array( $sw_f3_adm['flash'], sw_stored( $sw_f3_adm_post, 'state' ), array_map( static function ( $row ) { return array( $row[0], $row[1], $row[2] ); }, sw_rows( $sw_f3_adm['rows'] ) ) ),
	array( 'feedback-saved', 'pending', array( array( 'enrollment_changed', 'manager', MANAGER ), array( 'enrollment_moved', 'manager', MANAGER ) ) ) );
// Put back to Enrolled on the site after a pause: the raw status still says Paused, and the state decides.
$sw_f3_back_post = sr_enrollment( 'enrSITE0000000076', 76, array( 'name' => 'Student P', 'email' => 'student.p@example.org', 'track' => '150h', 'status' => 'Paused', 'state' => 'enrolled', 'current' => '1', 'start' => '2026-10-01' ) );
$sw_f3_back      = sw_save( 76, 'f3', $sw_f3_all );
ck( 'site mode, a student who was paused and is Enrolled again finishes Form 3: the enrollment moves to Pending graduation',
	array( $sw_f3_back['flash'], sw_stored( $sw_f3_back_post, 'state' ) ),
	array( 'feedback-saved', 'pending' ) );
$sw_f3_lock_post = sr_enrollment( 'enrSITE0000000073', 73, array( 'name' => 'Student L', 'email' => 'student.l@example.org', 'track' => '150h', 'status' => WPCPM_Program::STATUS_150H, 'state' => 'enrolled', 'current' => '1', 'start' => '2026-10-01' ) );
$sw_lock         = WPCPM_Enrollments::lock_name( 73, '' );
$sw_token        = WPCPM_Lock::take( $sw_lock, 30 );
$sw_f3_locked    = sw_save( 73, 'f3', $sw_f3_all );
WPCPM_Lock::release( $sw_lock, $sw_token );
ck( 'site mode, a finishing Form 3 the site refused: nothing is written, so nothing moves and no send is kept',
	array( $sw_f3_locked['flash'], sw_stored( $sw_f3_lock_post, 'state' ), sw_stored( $sw_f3_lock_post, 'feedback' ), $sw_f3_locked['rows'], isset( $GLOBALS['umeta'][73]['wpcpm_student_pending_sent'] ) ),
	array( 'feedback-site-refused', 'enrolled', null, array(), false ) );

// Whose mentor an entry names: the enrollment's own, trimmed, when it is a mentor's key; else the one the entry held.
$sw_m_rows = array(
	'none on the enrollment, one on the entry' => array( 67, array( 'feedback' => array( 'f1' => array( 'answers' => array( $sr_rating => '3' ), 'mentor' => $sw_mentor, 'time' => 0 ) ) ), $sw_mentor ),
	'a padded key on the enrollment'           => array( 68, array( 'mentor' => " {$sw_mentor} " ), $sw_mentor ),
	'no key on the enrollment, none on the entry' => array( 69, array( 'mentor' => 'Somebody Else' ), '' ),
	'another mentor since the entry was written'  => array( 74, array( 'mentor' => 'recMNT0000000002B', 'feedback' => array( 'f1' => array( 'answers' => array( $sr_rating => '4' ), 'mentor' => $sw_mentor, 'time' => 0 ) ) ), 'recMNT0000000002B' ),
);
$sw_m_got  = array();
$sw_m_want = array();
foreach ( $sw_m_rows as $sw_m_label => $sw_m_row ) {
	$sw_m_post = sr_enrollment( 'enrSITE00000000' . $sw_m_row[0], $sw_m_row[0], array_merge( array( 'name' => 'Student M', 'email' => 'student.m' . $sw_m_row[0] . '@example.org', 'track' => '150h', 'status' => WPCPM_Program::STATUS_150H, 'state' => 'enrolled', 'current' => '1', 'start' => '2026-10-01' ), $sw_m_row[1] ) );
	sw_save( $sw_m_row[0], 'f1', array( $sr_rating => '4', $sr_helped => 'The calls.' ) );
	$sw_m_got[ $sw_m_label ]  = sw_stored( $sw_m_post, 'feedback' )['f1']['mentor'] ?? null;
	$sw_m_want[ $sw_m_label ] = $sw_m_row[2];
}
ck( 'site mode: a form\'s entry names the enrollment\'s own mentor, trimmed, when it is a mentor\'s key, and otherwise the mentor the entry held, or none',
	$sw_m_got, $sw_m_want );
$sw_left_post = sr_enrollment( 'enrSITE0000000075', 75, array( 'name' => 'Student N', 'email' => 'student.n@example.org', 'track' => '50h', 'status' => WPCPM_Program::STATUS_50H, 'state' => 'dropped_out', 'start' => '2026-02-01', 'end' => '2026-04-30', 'mentor' => $sw_mentor ) );
$sw_left      = sw_save( 75, 'f4', array( 'F4 - What stopped you?' => 'No time', 'F4 - What could we have done differently?' => 'Evening sessions.' ) );
ck( 'site mode, Form 4 of a student who left: written on their closed enrollment, with no mentor, since the form names none, and nothing moves',
	array( $sw_left['flash'], sw_stored( $sw_left_post, 'feedback' )['f4']['answers'] ?? null, sw_stored( $sw_left_post, 'feedback' )['f4']['mentor'] ?? null, sw_stored( $sw_left_post, 'state' ), array_column( sw_rows( $sw_left['rows'] ), 0 ) ),
	array( 'feedback-saved', array( 'F4 - What stopped you?' => 'No time', 'F4 - What could we have done differently?' => 'Evening sessions.' ), '', 'dropped_out', array( 'enrollment_changed' ) ) );

// No enrollment of the card's own: nothing to write on, as before.
$sw_twice_was = serialize( $GLOBALS['pmeta'] );
$sw_not_own   = sw_save( 71, 'f1', array( $sr_helped => 'Student H typed this.' ) );
$sw_nobody    = sw_save( 77777, 'f1', array( $sr_helped => 'Typed by an account with no enrollment.' ) );
ck( 'site mode, an account whose program row names another account\'s enrollment, and one with no enrollment: nothing is written anywhere, no row, no request, what was typed is kept, and each lands on feedback-failed',
	array( $sw_not_own['flash'], $sw_nobody['flash'], serialize( $GLOBALS['pmeta'] ) === $sw_twice_was, $sw_not_own['rows'], $sw_nobody['rows'], $sw_not_own['sent'], $sw_nobody['sent'], sw_kept( 71, 'f1' )['values'][ WPCPM_Student_Feedback::key( $sr_helped ) ] ?? null ),
	array( 'feedback-failed', 'feedback-failed', true, array(), array(), array(), array(), 'Student H typed this.' ) );

// The enrollment is read again where it is written, and must be the student's own: another account's key handed
// straight to the writer writes nothing.
$sw_direct_got = array( 'the writer is not there' );
if ( method_exists( 'WPCPM_Student_Feedback', 'save_on_site' ) ) {
	$sw_direct = new ReflectionMethod( 'WPCPM_Student_Feedback', 'save_on_site' );
	if ( PHP_VERSION_ID < 80100 ) {
		$sw_direct->setAccessible( true );
	}
	sw_new_request();
	$GLOBALS['uid'] = SR_SID;
	$sw_direct_was  = serialize( $GLOBALS['pmeta'] );
	$sw_kept_calls  = 0;
	try {
		$sw_direct->invoke( null, SR_SID, 'f1', $forms['f1'], $sw_key, array( $sr_helped => 'Not mine to write.' ), array(), 0, static function () use ( &$sw_kept_calls ) { ++$sw_kept_calls; }, WPCPM_Students_Sync::get_program( SR_SID ) );
	} catch ( Left $e ) {
		// Where the writer meant to end.
	}
	$sw_direct_got  = array( $GLOBALS['umeta'][ SR_SID ]['wpcpm_flash']['feedback'] ?? null, serialize( $GLOBALS['pmeta'] ) === $sw_direct_was, $GLOBALS['enr_rows'], $sw_kept_calls );
	$GLOBALS['uid'] = 0;
	unset( $GLOBALS['umeta'][ SR_SID ]['wpcpm_flash'] );
}
ck( 'site mode: the writer handed the key of another account\'s enrollment writes nothing, keeps what was typed, and lands on feedback-failed',
	$sw_direct_got, array( 'feedback-failed', true, array(), 1 ) );

// Saves of one student at once, the fill and an erasure between them: each save writes its form's entry alone, under
// the person's lock, into the feedback as it is then. Another request is played in the moment a save takes the
// person's lock, after the save read the enrollment.
class WPCPM_Test_Feedback_Door_Wpdb extends WPCPM_Test_Options_Wpdb {
	public $at_person_lock = null;

	public function query( $sql ) {
		if ( is_callable( $this->at_person_lock ) && 0 === strpos( (string) $sql, 'INSERT IGNORE' ) && false !== strpos( (string) $sql, "VALUES ('wpcpm_person_" ) ) {
			$door                 = $this->at_person_lock;
			$this->at_person_lock = null;
			$door();
		}
		return parent::query( $sql );
	}
}

/**
 * Another request in the middle of a save: what it posts, reads, writes, sends and fires is its own, and the save's
 * request is given back after it as it was.
 *
 * @param callable $work The other request.
 * @return mixed What it answered.
 */
function sw_other_request( callable $work ) {
	$memo = new ReflectionProperty( 'WPCPM_Flash', 'taken' );
	if ( PHP_VERSION_ID < 80100 ) {
		$memo->setAccessible( true );
	}
	$kept = array( $_GET, $_POST, $memo->getValue() );
	$mine = array();
	foreach ( array( 'uid', 'caps', 'sent', 'queue', 'redirect', 'enr_rows', 'fired', 'pmeta_writes', 'post_reads' ) as $name ) {
		$mine[ $name ] = array_key_exists( $name, $GLOBALS ) ? $GLOBALS[ $name ] : null;
	}
	try {
		return $work();
	} finally {
		$_GET  = $kept[0];
		$_POST = $kept[1];
		$memo->setValue( null, $kept[2] );
		foreach ( $mine as $name => $value ) {
			$GLOBALS[ $name ] = $value;
		}
	}
}

$sw_wpdb_was     = $GLOBALS['wpdb'];
$GLOBALS['wpdb'] = new WPCPM_Test_Feedback_Door_Wpdb();
$sw_two_f2       = array( 'F2 - Overall experience so far' => '4', 'F2 - Do the required hours feel achievable?' => 'Unsure' );
$sw_two_f3       = array( 'answers' => array( 'F3 - Overall experience so far' => '5' ), 'mentor' => '', 'time' => 0 );
$sw_two_post     = sr_enrollment( 'enrSITE0000000081', 81, array( 'name' => 'Student T', 'email' => 'student.t@example.org', 'track' => '150h', 'status' => WPCPM_Program::STATUS_150H, 'state' => 'enrolled', 'current' => '1', 'start' => '2026-10-01', 'mentor' => $sw_mentor, 'feedback' => array( 'older' => $sw_older ) ) );
$GLOBALS['wpdb']->at_person_lock = static function () use ( $sw_two_post, $sw_two_f2, $sw_two_f3 ) {
	$GLOBALS['sw_two_other'] = sw_other_request(
		static function () use ( $sw_two_f2 ) {
			return sw_save( 81, 'f2', $sw_two_f2 );
		}
	);
	// The fill, a run still applying, writes a third form's entry into the feedback as it holds it.
	$feedback       = $GLOBALS['pmeta'][ $sw_two_post ][ WPCPM_Enrollments::META_FEEDBACK ][0];
	$feedback['f3'] = $sw_two_f3;
	$GLOBALS['pmeta'][ $sw_two_post ][ WPCPM_Enrollments::META_FEEDBACK ] = array( $feedback );
};
$sw_two    = sw_save( 81, 'f1', $sw_f1 );
$sw_two_fb = sw_stored( $sw_two_post, 'feedback' );
ck( 'site mode, two forms of one student saved at once, both read before either is written, and the fill writing a third between them: every entry stays, each save\'s answers as it sent them',
	array( $GLOBALS['sw_two_other']['flash'] ?? null, $sw_two['flash'], array_keys( (array) $sw_two_fb ), $sw_two_fb['f1']['answers'] ?? null, $sw_two_fb['f2']['answers'] ?? null, serialize( $sw_two_fb['f3'] ?? null ) === serialize( $sw_two_f3 ), serialize( $sw_two_fb['older'] ?? null ) === serialize( $sw_older ) ),
	array( 'feedback-saved', 'feedback-saved', array( 'older', 'f2', 'f3', 'f1' ), array( $sr_rating => '5', $sw_clear => 'Very clear', $sr_helped => $sr_free ), $sw_two_f2, true, true ) );
ck( 'and each save wrote its one row and its one action, on the student ground, saying only that the feedback changed',
	array( sw_rows( $GLOBALS['sw_two_other']['rows'] ?? array() ), sw_rows( $sw_two['rows'] ), array_column( $sw_two['fired'], 0 ) ),
	array( array( array( 'enrollment_changed', 'student', 81, 'enrSITE0000000081', 'Feedback changed.', array( 'feedback' => array( 'changed' => true ) ) ) ), array( array( 'enrollment_changed', 'student', 81, 'enrSITE0000000081', 'Feedback changed.', array( 'feedback' => array( 'changed' => true ) ) ) ), array( 'wpcpm_enrollment_changed' ) ) );

// The enrollment erased in the moment the save takes the person's lock: the save writes nothing, so the erased answers
// are not written back, and what was typed is kept for the sender.
// The store erases a record only under an erasure's mark, which the privacy tools read: the record is marked, erased
// and its mark taken off again, as the eraser does.
require_once __DIR__ . '/../includes/modules/class-wpcpm-people-privacy.php';
require_once __DIR__ . '/stubs/erasure-mark.php';
if ( ! function_exists( 'wp_cache_delete' ) ) {
	/** The suite keeps no object cache: the mark is read from its post meta as it stands. */
	function wp_cache_delete( $key, $group = '' ) {
		return true;
	}
}
$sw_gone_post = sr_enrollment( 'enrSITE0000000082', 82, array( 'name' => 'Student U', 'email' => 'student.u@example.org', 'track' => '150h', 'status' => WPCPM_Program::STATUS_150H, 'state' => 'enrolled', 'current' => '1', 'start' => '2026-10-01', 'feedback' => array( 'f1' => array( 'answers' => array( $sr_helped => 'Student U wrote this in Form 1.' ), 'mentor' => '', 'time' => 0 ) ) ) );
$GLOBALS['wpdb']->at_person_lock = static function () use ( $sw_gone_post ) {
	sw_other_request(
		static function () use ( $sw_gone_post ) {
			return wpcpm_test_erase_marked( 'WPCPM_Enrollments', $sw_gone_post, 0 );
		}
	);
};
$sw_gone = sw_save( 82, 'f2', $sw_two_f2 );
ck( 'site mode, the enrollment erased between the save\'s read and its write: nothing written, so the erased answers stay erased; no row, no action, what was typed kept, and the save lands on feedback-site-refused',
	array( $sw_gone['flash'], sw_stored( $sw_gone_post, 'feedback' ), sw_stored( $sw_gone_post, 'name' ), false !== strpos( serialize( $GLOBALS['pmeta'][ $sw_gone_post ] ), 'Student U wrote this' ), $sw_gone['rows'], $sw_gone['fired'], sw_kept( 82, 'f2' )['values'][ WPCPM_Student_Feedback::key( 'F2 - Do the required hours feel achievable?' ) ] ?? null ),
	array( 'feedback-site-refused', array(), 'Erased', false, array(), array(), 'Unsure' ) );
$GLOBALS['wpdb'] = $sw_wpdb_was;

// The order of the save's tests, and where its Airtable client is made, read in the source.
$sw_src  = (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-student-feedback.php' );
$sw_body = preg_match( '/public static function handle_save\(\) \{(.*?)\n\t\}/s', $sw_src, $sw_m ) ? $sw_m[1] : '';
$sw_site = preg_match( '/private static function save_on_site\(.*?\n\t\}/s', $sw_src, $sw_m ) ? $sw_m[0] : '';
$sw_at   = static function ( $needle ) use ( $sw_body ) {
	$at = strpos( $sw_body, $needle );
	return false === $at ? -1 : $at;
};
ck( 'the save asks the freeze first, then finds the enrollment, then asks the mode, and makes its Airtable client only after the site\'s branch has left',
	array( $sw_at( 'WPCPM_People_Freeze::holds()' ) > 0, $sw_at( 'WPCPM_People_Freeze::holds()' ) < $sw_at( 'self::record_for(' ), $sw_at( 'self::record_for(' ) < $sw_at( 'self::on_site()' ), $sw_at( 'self::on_site()' ) < $sw_at( 'self::save_on_site(' ), $sw_at( 'self::save_on_site(' ) < $sw_at( 'new WPCPM_Airtable(' ), substr_count( $sw_body, 'self::on_site()' ) ),
	array( true, true, true, true, true, 1 ) );
preg_match_all( '/\$_(POST|GET|REQUEST|COOKIE)\b(?:\[\s*\'([a-z_]+)\')?/', $sw_body, $sw_read );
$sw_asked = array_values( array_unique( $sw_read[2] ) );
sort( $sw_asked );
ck( 'the save reads the student, the form and its answers from the post and nothing else of the request; the site\'s writer reads no request, makes no Airtable client and reads no setting',
	array( array_values( array_unique( $sw_read[1] ) ), $sw_asked, '' !== $sw_site, false !== strpos( $sw_site, '$_' ), false !== strpos( $sw_site, 'new WPCPM_Airtable' ), false !== strpos( $sw_site, 'WPCPM_Settings' ), false !== strpos( $sw_src, 'people_on_site' ) ),
	array( array( 'POST' ), array( 'feedback', 'form', 'student' ), true, false, false, false, false ) );

sr_on_site( false );
$GLOBALS['refuse_unqueued'] = false;

echo "\n=== Feedback forms on the shared parts (old branch pinned, parts branch gated on report-cards) ===\n";

require_once __DIR__ . '/../includes/class-wpcpm-ui.php';

$parts_student               = new WP_User( STUDENT );
$parts_student->display_name = 'Examplestudentwithaveryveryverylongnamex';
$parts_student->user_email   = 'averyveryveryverylongmailboxname1234@example.org';

/**
 * Draw the feedback section on a fresh flash state for the parts and pin checks.
 *
 * @param int        $actor   Current user ID.
 * @param bool       $manage  Whether the viewer holds CAP_MANAGE.
 * @param array      $values  Cached feedback values.
 * @param array|null $program Program row, or null for the default long-fixture student.
 * @param array      $flash   Pending flash data for the viewer.
 * @param bool       $read_fails Whether the feedback read fails.
 * @return string
 */
function parts_draw( $actor, $manage, array $values, ?array $program = null, array $flash = array(), bool $read_fails = false ) {
	global $parts_student;

	$memo = new ReflectionProperty( 'WPCPM_Flash', 'taken' );
	if ( PHP_VERSION_ID < 80100 ) {
		$memo->setAccessible( true );
	}
	$memo->setValue( null, array() );

	$GLOBALS['uid']   = $actor;
	$GLOBALS['caps']  = $manage;
	$GLOBALS['sent']  = array();
	$GLOBALS['queue'] = array();

	$prog = null === $program
		? array(
			'email'   => 'averyveryveryverylongmailboxname1234@example.org',
			'name'    => 'Examplestudentwithaveryveryverylongnamex',
			'program' => 'In Sensei',
		)
		: $program;

	$GLOBALS['umeta'][ STUDENT ] = array(
		'wpcpm_student_program'     => $prog,
		'wpcpm_student_institution' => HERE,
		'wpcpm_feedback_record'     => 'recFB0000000000AA',
		'wpcpm_feedback_record_for' => HERE,
	);

	if ( array() !== $flash ) {
		$GLOBALS['umeta'][ $actor ]['wpcpm_flash'] = $flash;
	} else {
		unset( $GLOBALS['umeta'][ $actor ]['wpcpm_flash'] );
	}

	$GLOBALS['opts'][ 'T_wpcpm_feedback_' . md5( 'recFB0000000000AA' ) ] = $values;
	if ( $read_fails ) {
		unset( $GLOBALS['opts'][ 'T_wpcpm_feedback_' . md5( 'recFB0000000000AA' ) ] );
		$GLOBALS['queue'] = array_fill( 0, 4, response( 500, array( 'error' => 'EXAMPLE_READ_FAILED' ) ) );
	}

	ob_start();
	WPCPM_Student_Feedback::render( $parts_student, $prog );

	return (string) ob_get_clean();
}

/**
 * Draw the not-ready (no enrollment) feedback state in site mode.
 *
 * @return string
 */
function parts_draw_not_ready() {
	sr_on_site( true );
	$GLOBALS['uid']  = 71;
	$GLOBALS['caps'] = false;

	$memo = new ReflectionProperty( 'WPCPM_Flash', 'taken' );
	if ( PHP_VERSION_ID < 80100 ) {
		$memo->setAccessible( true );
	}
	$memo->setValue( null, array() );

	ob_start();
	WPCPM_Student_Feedback::render( new WP_User( 71 ), WPCPM_Students_Sync::get_program( 71 ) );
	$html = (string) ob_get_clean();

	sr_on_site( false );
	$GLOBALS['uid'] = 0;

	return $html;
}

/**
 * Run a drawing callback under a chosen WPCPM_UI surface and live list, then restore both.
 *
 * @param string|null $surface Surface to enter, or null for none.
 * @param array|null  $live    Live surfaces override, or null for default LIVE.
 * @param callable    $fn      Callback returning the rendered HTML.
 * @return string
 */
function parts_under( ?string $surface, ?array $live, callable $fn ) {
	WPCPM_UI::set_live( $live );
	if ( null !== $surface ) {
		WPCPM_UI::enter( $surface );
	}

	try {
		return (string) $fn();
	} finally {
		if ( null !== $surface ) {
			WPCPM_UI::leave();
		}
		WPCPM_UI::set_live( null );
	}
}

/**
 * Extract the posted form contract from rendered HTML: hidden fields, input/select/textarea names,
 * radio/checkbox values, select option values, disabled state, and data-wpcpm-when / data-wpcpm-field hooks.
 *
 * @param string $html Rendered feedback HTML.
 * @return array
 */
function parts_posted_contract( $html ) {
	$hidden = array();
	preg_match_all( '/<input\b[^>]*type="hidden"[^>]*>/', $html, $hm );
	foreach ( $hm[0] as $tag ) {
		$name  = preg_match( '/\bname="([^"]*)"/', $tag, $nm ) ? $nm[1] : '';
		$value = preg_match( '/\bvalue="([^"]*)"/', $tag, $vm ) ? $vm[1] : '';
		$hidden[] = array( $name, $value );
	}

	$controls = array();
	preg_match_all( '/<(input|select|textarea)\b([^>]*)>/', $html, $cm, PREG_SET_ORDER );
	foreach ( $cm as $m ) {
		$tag   = $m[1];
		$attrs = $m[2];
		if ( 'input' === $tag && false !== strpos( $attrs, 'type="hidden"' ) ) {
			continue;
		}
		$name     = preg_match( '/\bname="([^"]*)"/', $attrs, $nm ) ? $nm[1] : '';
		$type     = 'input' === $tag && preg_match( '/\btype="([^"]*)"/', $attrs, $tm ) ? $tm[1] : $tag;
		$value    = 'input' === $tag && preg_match( '/\bvalue="([^"]*)"/', $attrs, $vm ) ? $vm[1] : '';
		$disabled = 1 === preg_match( '/\bdisabled\b/', $attrs );
		$checked  = 1 === preg_match( '/\bchecked\b/', $attrs );
		$field_k  = preg_match( '/\bdata-wpcpm-field="([^"]*)"/', $attrs, $fm ) ? $fm[1] : '';
		$maxlen   = preg_match( '/\bmaxlength="([^"]*)"/', $attrs, $mm ) ? $mm[1] : '';
		$controls[] = array( $tag, $type, $name, $value, $disabled, $checked, $field_k, $maxlen );
	}

	$select_options = array();
	preg_match_all( '/<select\b([^>]*)>(.*?)<\/select>/s', $html, $sm, PREG_SET_ORDER );
	foreach ( $sm as $s ) {
		$name = preg_match( '/\bname="([^"]*)"/', $s[1], $nm ) ? $nm[1] : '';
		$opts = array();
		preg_match_all( '/<option\b([^>]*)>(.*?)<\/option>/s', $s[2], $om, PREG_SET_ORDER );
		foreach ( $om as $o ) {
			$val    = preg_match( '/\bvalue="([^"]*)"/', $o[1], $vm ) ? $vm[1] : '';
			$sel    = 1 === preg_match( '/\bselected\b/', $o[1] );
			$opts[] = array( $val, $sel, $o[2] );
		}
		$select_options[ $name ] = $opts;
	}

	preg_match_all( '/\bdata-wpcpm-when="([^"]*)"/', $html, $wm );

	return array(
		'hidden'   => $hidden,
		'controls' => $controls,
		'options'  => $select_options,
		'when'     => $wm[1],
	);
}

$parts_f1       = fill( 'f1', $forms );
$parts_f2       = fill( 'f2', $forms );
$parts_f3       = fill( 'f3', $forms );
$parts_all      = $parts_f1 + $parts_f2 + $parts_f3 + array(
	$list_column => 'Yes, with my name',
	$contact     => true,
);
$parts_left_prg = array(
	'email'   => 'averyveryveryverylongmailboxname1234@example.org',
	'name'    => 'Examplestudentwithaveryveryverylongnamex',
	'program' => 'Dropped out',
	'is_past' => true,
);
$parts_ref_key  = WPCPM_Student_Feedback::key( 'F3 - Overall experience so far' );
$parts_ref_fl   = array(
	'feedback'                           => 'feedback-partly',
	'feedback-form'                      => 'f3',
	'kept:feedback:f3:user-' . STUDENT => array(
		'at'       => time(),
		'values'   => array(
			$parts_ref_key                             => '9',
			WPCPM_Student_Feedback::key( $proud )      => 'Kept answer text.',
		),
		'problems' => array(
			$parts_ref_key => 'Choose a rating from 1 to 5.',
		),
	),
);

$parts_base_pins = array(
	'own_all_three'  => 'b5d5bd3d65441ba00906ff13f87a6efd',
	'own_first_only' => '6f4655020179bb421362bd9cc93cb2e7',
	'admin_viewing'  => 'be17424bf34d66861b2a46903feb7f95',
	'readonly'       => 'be97b737fc57c2a1bcfddf4d9932cfd8',
	'left_f4'        => '54d4bb4fa4a2d8148476812764b21256',
	'saved_f2'       => '9064d6bb58b39581c9ab7b34984e74b5',
	'refused_f3'     => 'dab413502786834a0b5eba46366d8b28',
	'not_ready'      => '69eb8262b3ee6613cd5eeb984c22436f',
);

$parts_off_drawings = array(
	'own_all_three'  => parts_under( null, null, static function () use ( $parts_all ) { return parts_draw( STUDENT, false, $parts_all ); } ),
	'own_first_only' => parts_under( null, null, static function () { return parts_draw( STUDENT, false, array( 'F1- Overall experience so far' => 4 ) ); } ),
	'admin_viewing'  => parts_under( null, null, static function () use ( $parts_all ) { return parts_draw( MANAGER, true, $parts_all ); } ),
	'readonly'       => parts_under( null, null, static function () use ( $parts_all ) { return parts_draw( 99, false, $parts_all ); } ),
	'left_f4'        => parts_under( null, null, static function () use ( $parts_left_prg ) { return parts_draw( STUDENT, false, array(), $parts_left_prg ); } ),
	'saved_f2'       => parts_under( null, null, static function () use ( $parts_all ) { return parts_draw( STUDENT, false, $parts_all, null, array( 'feedback' => 'feedback-saved', 'feedback-form' => 'f2' ) ); } ),
	'refused_f3'     => parts_under( null, null, static function () use ( $parts_f1, $parts_f2, $parts_ref_fl ) { return parts_draw( STUDENT, false, $parts_f1 + $parts_f2, null, $parts_ref_fl ); } ),
	'not_ready'      => parts_under( null, null, static function () { return parts_draw_not_ready(); } ),
);

/** The drawing with what a save came to as it was printed by hand before 1.123.177: every outcome goes through the one renderer now. */
function parts_said_before( $html ) {
	return preg_replace( '/<p class="(wpcpm-calls__message wpcpm-calls__message--[a-z]+) is-[a-z]+" role="status" tabindex="-1" data-wpcpm-card-message>/', '<p class="$1" role="status">', $html );
}

foreach ( $parts_base_pins as $pin_name => $pin_hash ) {
	ck( 'report-cards off: old branch matches base md5 pin (' . $pin_name . ')', md5( parts_said_before( $parts_off_drawings[ $pin_name ] ) ), $pin_hash );
}

$parts_rc_off = parts_under( 'report-cards', array( 'administrator', 'institution' ), static function () use ( $parts_all ) { return parts_draw( STUDENT, false, $parts_all ); } );
ck( 'report-cards entered while not in LIVE: old branch prints byte for byte as on base', md5( $parts_rc_off ), $parts_base_pins['own_all_three'] );

$parts_other_live = parts_under( 'institution', array( 'institution' ), static function () use ( $parts_all ) { return parts_draw( STUDENT, false, $parts_all ); } );
ck( 'another live surface (institution) still takes the old branch byte for byte', md5( $parts_other_live ), $parts_base_pins['own_all_three'] );

$parts_on = static function ( callable $fn ) {
	return parts_under( 'report-cards', array( 'report-cards' ), $fn );
};

$parts_own   = $parts_on( static function () use ( $parts_all ) { return parts_draw( STUDENT, false, $parts_all ); } );
$parts_first = $parts_on( static function () { return parts_draw( STUDENT, false, array( 'F1- Overall experience so far' => 4 ) ); } );
$parts_admin = $parts_on( static function () use ( $parts_all ) { return parts_draw( MANAGER, true, $parts_all ); } );
$parts_ro    = $parts_on( static function () use ( $parts_all ) { return parts_draw( 99, false, $parts_all ); } );
$parts_f4    = $parts_on( static function () use ( $parts_left_prg ) { return parts_draw( STUDENT, false, array(), $parts_left_prg ); } );
$parts_saved = $parts_on( static function () use ( $parts_all ) { return parts_draw( STUDENT, false, $parts_all, null, array( 'feedback' => 'feedback-saved', 'feedback-form' => 'f2' ) ); } );
$parts_ref   = $parts_on( static function () use ( $parts_f1, $parts_f2, $parts_ref_fl ) { return parts_draw( STUDENT, false, $parts_f1 + $parts_f2, null, $parts_ref_fl ); } );
$parts_nr    = $parts_on( static function () { return parts_draw_not_ready(); } );

ck( 'parts branch: section heading, intro, inner folds, fieldsets, and primary button use shared parts with no legacy shell classes',
	array(
		false !== strpos( $parts_own, '<h3 class="wpcpm-ui-h">Feedback forms</h3>' ),
		false !== strpos( $parts_own, '<p class="wpcpm-ui-intro">The forms below are feedback about the program itself.' ),
		false !== strpos( $parts_own, '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner" id="wpcpm-feedback-f1">' ),
		false !== strpos( $parts_own, '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner" id="wpcpm-feedback-f2">' ),
		false !== strpos( $parts_own, '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner" id="wpcpm-feedback-f3">' ),
		false !== strpos( $parts_own, '<span class="wpcpm-ui-fold__title">Getting started</span><span class="wpcpm-ui-fold__second">all answered</span>' ),
		false !== strpos( $parts_own, '<fieldset class="wpcpm-ui-choices"><legend class="wpcpm-ui-choices__legend">The same three, every time</legend>' ),
		false !== strpos( $parts_own, '<fieldset class="wpcpm-ui-choices"><legend class="wpcpm-ui-choices__legend">This stage</legend>' ),
		false !== strpos( $parts_own, '<fieldset class="wpcpm-ui-choices"><legend class="wpcpm-ui-choices__legend">Permissions</legend>' ),
		false !== strpos( $parts_own, '<div class="wpcpm-ui-actions"><button type="submit" class="wpcpm-btn">Save my answers</button></div>' ),
		false === strpos( $parts_own, 'wpcpm-report__disclosure' ) && false === strpos( $parts_own, 'wpcpm-report__group' ) && false === strpos( $parts_own, 'wpcpm-button' ),
	),
	array_fill( 0, 11, true ) );

ck( 'parts branch: every posted hidden field, control name, value, select option, disabled/checked state, and conditional hook matches the old branch (student)',
	array(
		$parts_own !== $parts_off_drawings['own_all_three'],
		parts_posted_contract( $parts_own ) === parts_posted_contract( $parts_off_drawings['own_all_three'] ),
	),
	array( true, true ) );

ck( 'parts branch: every posted field and disabled permission control matches the old branch (administrator)',
	array(
		$parts_admin !== $parts_off_drawings['admin_viewing'],
		parts_posted_contract( $parts_admin ) === parts_posted_contract( $parts_off_drawings['admin_viewing'] ),
	),
	array( true, true ) );

ck( 'parts branch: exit survey Form 4 posted fields match the old branch and omit anchors and permissions groups',
	array(
		$parts_f4 !== $parts_off_drawings['left_f4'],
		parts_posted_contract( $parts_f4 ) === parts_posted_contract( $parts_off_drawings['left_f4'] ),
		false !== strpos( $parts_f4, '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner" id="wpcpm-feedback-f4">' ),
		false === strpos( $parts_f4, 'The same three, every time' ),
		false === strpos( $parts_f4, '>Permissions</legend>' ),
	),
	array( true, true, true, true, true ) );

ck( 'parts branch: partial first form shows progress count in inner fold head and muted locked note below',
	array(
		false !== strpos( $parts_first, '<span class="wpcpm-ui-fold__title">Getting started</span><span class="wpcpm-ui-fold__second">1 of 8 answered</span>' ),
		false === strpos( $parts_first, 'id="wpcpm-feedback-f2"' ),
		false !== strpos( $parts_first, '<p class="wpcpm-ui-intro wpcpm-ui-intro--muted">The next form appears once you have answered everything in this one. There is no rush: they are asked at different points in the program.</p>' ),
	),
	array( true, true, true ) );

ck( 'parts branch: administrator viewing disables all four permissions controls and prints the permissions explanation inside Permissions',
	array(
		control_for( $parts_admin, $list_column ),
		control_for( $parts_admin, $quote_column ),
		control_for( $parts_admin, $contact ),
		control_for( $parts_admin, $quote_text ),
		control_for( $parts_admin, $proud ),
		false !== strpos( $parts_admin, '<p class="wpcpm-ui-intro">Only the student can answer these. Their answers are shown here so you can see what they said.</p>' ),
		false === strpos( $parts_own, 'Only the student can answer these.' ),
	),
	array( 'disabled', 'disabled', 'disabled', 'disabled', 'editable', true, true ) );

ck( 'parts branch: read-only viewer sees muted note, readonly wrapper, disabled controls, and no form or submit button',
	array(
		false === strpos( $parts_ro, '<form' ),
		false === strpos( $parts_ro, 'Save my answers' ),
		false !== strpos( $parts_ro, '<div class="wpcpm-feedback__form wpcpm-report--readonly">' ),
		false !== strpos( $parts_ro, '<p class="wpcpm-ui-intro wpcpm-ui-intro--muted">This is the student&#039;s own feedback, so it is shown here but not editable.</p>' ),
		parts_posted_contract( $parts_ro ) === parts_posted_contract( $parts_off_drawings['readonly'] ),
	),
	array( true, true, true, true, true ) );

$parts_saved_f2   = disclosure( $parts_saved, 'f2' );
$parts_saved_head = substr( $parts_saved, 0, (int) strpos( $parts_saved, '<h4 class="wpcpm-ui-h">Feedback forms</h4>' ) );
ck( 'parts branch: saved form opens its inner fold with shared status message inside and none above the heading',
	array(
		false !== strpos( $parts_saved_f2, '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner" open id="wpcpm-feedback-f2">' ),
		false !== strpos( $parts_saved_f2, 'wpcpm-calls__message--success is-success" role="status" tabindex="-1" data-wpcpm-card-message>Thank you. Your answers have been sent.' ),
		false === strpos( $parts_saved_head, 'wpcpm-calls__message' ),
		false !== strpos( $parts_saved, '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner" id="wpcpm-feedback-f1">' ),
	),
	array( true, true, true, true ) );

$parts_ref_f3 = disclosure( $parts_ref, 'f3' );
ck( 'parts branch: refused form opens with summary, error marking on the rating group, problem text, and kept textarea answer',
	array(
		false !== strpos( $parts_ref_f3, '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner" open id="wpcpm-feedback-f3">' ),
		false !== strpos( $parts_ref_f3, '<h3 class="wpcpm-errors__title">One answer needs a change</h3>' ),
		false !== strpos( $parts_ref_f3, '<a href="#wpcpm-feedback-' . $parts_ref_key . '">' ),
		1 === preg_match( '/<fieldset class="wpcpm-rating" id="wpcpm-feedback-' . $parts_ref_key . '" role="radiogroup" data-wpcpm-field="' . $parts_ref_key . '" aria-invalid="true" aria-describedby="wpcpm-feedback-' . $parts_ref_key . '-problem">/', $parts_ref_f3 ),
		false !== strpos( $parts_ref_f3, '<p class="wpcpm-field__problem" id="wpcpm-feedback-' . $parts_ref_key . '-problem">Choose a rating from 1 to 5.</p>' ),
		false !== strpos( $parts_ref_f3, "\nKept answer text.</textarea>" ),
	),
	array( true, true, true, true, true, true ) );

$parts_select_key = WPCPM_Student_Feedback::key( 'F1 - How clear was choosing your contribution and project?' );
$parts_select_ref = $parts_on(
	static function () use ( $parts_select_key ) {
		return parts_draw(
			STUDENT,
			false,
			array(),
			null,
			array(
				'feedback'                           => 'feedback-partly',
				'feedback-form'                      => 'f1',
				'kept:feedback:f1:user-' . STUDENT => array(
					'at'       => time(),
					'values'   => array(),
					'problems' => array(
						$parts_select_key => 'Pick one of the choices shown.',
					),
				),
			)
		);
	}
);
ck( 'parts branch: refused select uses WPCPM_UI::field() error marking and keeps data-wpcpm-field for conditional rules',
	array(
		false !== strpos( $parts_select_ref, 'wpcpm-ui-field__control--select' ),
		false !== strpos( $parts_select_ref, 'data-wpcpm-field="' . $parts_select_key . '"' ),
		false !== strpos( $parts_select_ref, 'id="wpcpm-feedback-' . $parts_select_key . '"' ),
		false !== strpos( $parts_select_ref, 'aria-invalid="true" aria-describedby="wpcpm-feedback-' . $parts_select_key . '-problem"' ),
		false !== strpos( $parts_select_ref, '<p class="wpcpm-field__problem" id="wpcpm-feedback-' . $parts_select_key . '-problem">Pick one of the choices shown.</p>' ),
	),
	array( true, true, true, true, true ) );

// Also check a refused checkbox in Permissions on the parts branch (WPCPM_UI::choices alone + problem).
$parts_cb_key = WPCPM_Student_Feedback::key( $contact );
$parts_cb_ref = $parts_on(
	static function () use ( $parts_f1, $parts_f2, $parts_cb_key ) {
		return parts_draw(
			STUDENT,
			false,
			$parts_f1 + $parts_f2,
			null,
			array(
				'feedback'                           => 'feedback-partly',
				'feedback-form'                      => 'f3',
				'kept:feedback:f3:user-' . STUDENT => array(
					'at'       => time(),
					'values'   => array(),
					'problems' => array(
						$parts_cb_key => 'Check this answer again.',
					),
				),
			)
		);
	}
);
ck( 'parts branch: refused checkbox uses WPCPM_UI::choices() error marking and keeps its id and posted name',
	array(
		false !== strpos( $parts_cb_ref, 'class="wpcpm-ui-choices wpcpm-ui-choices--alone wpcpm-ui-field"' ),
		false !== strpos( $parts_cb_ref, 'id="wpcpm-feedback-' . $parts_cb_key . '" name="feedback[' . $parts_cb_key . ']" value="1" aria-invalid="true" aria-describedby="wpcpm-feedback-' . $parts_cb_key . '-problem"' ),
		false !== strpos( $parts_cb_ref, '<p class="wpcpm-field__problem" id="wpcpm-feedback-' . $parts_cb_key . '-problem">Check this answer again.</p>' ),
	),
	array( true, true, true ) );

ck( 'parts branch: no-record state uses shared heading and muted intro with no form',
	array(
		false !== strpos( $parts_nr, '<h3 class="wpcpm-ui-h">Feedback forms</h3>' ),
		false !== strpos( $parts_nr, '<p class="wpcpm-ui-intro wpcpm-ui-intro--muted">You have no feedback record yet.</p>' ),
		false === strpos( $parts_nr, '<form' ),
		false === strpos( $parts_nr, '<details' ),
	),
	array( true, true, true, true ) );

// A failed read is information, with no focus or announcement hooks on either branch.
foreach ( array( false, true ) as $use_parts ) {
	$unread_html = parts_under( $use_parts ? 'report-cards' : null, $use_parts ? array( 'report-cards' ) : null, static function () {
		return parts_draw( STUDENT, false, array(), null, array(), true );
	} );
	$unread_sentence = 'Your earlier answers could not be loaded just now:  Anything you have already sent is safe. Try reloading the page before filling these in again.';
	preg_match( '/<p\b([^>]*)>' . preg_quote( $unread_sentence, '/' ) . '<\/p>/', $unread_html, $unread_p );
	ck( 'unread answers are printed once without alert or focus hooks (' . ( $use_parts ? 'parts' : 'old' ) . ')',
		array( count( $GLOBALS['sent'] ) > 0, substr_count( $unread_html, $unread_sentence ), isset( $unread_p[1] ), isset( $unread_p[1] ) && ! preg_match( '/role="alert"|tabindex|data-wpcpm-card-message/', $unread_p[1] ) ),
		array( true, 1, true, true ) );
}

$parts_ro_first = $parts_on( static function () { return parts_draw( 99, false, array( 'F1- Overall experience so far' => 4 ) ); } );
ck( 'the next form explanation prints only for an editing reader',
	array( substr_count( $parts_first, 'The next form appears once' ), substr_count( $parts_ro_first, 'The next form appears once' ) ),
	array( 1, 0 ) );

// Draw an earlier enrollment with an outcome waiting for a different form on the current card.
foreach ( array( false, true ) as $use_parts ) {
	$earlier_html = parts_under( $use_parts ? 'report-cards' : null, $use_parts ? array( 'report-cards' ) : null, static function () use ( $sr_old ) {
		sr_on_site( true );
		sr_reset();
		$memo = new ReflectionProperty( 'WPCPM_Flash', 'taken' );
		if ( PHP_VERSION_ID < 80100 ) {
			$memo->setAccessible( true );
		}
		$memo->setValue( null, array() );
		$GLOBALS['uid'] = SR_SID;
		$GLOBALS['caps'] = false;
		WPCPM_Flash::set( 'feedback', 'feedback-saved' );
		WPCPM_Flash::set( 'feedback-form', 'f2' );
		$_GET = array( 'wpcpm_enrollment' => $sr_old );
		ob_start();
		WPCPM_Student_Feedback::render( new WP_User( SR_SID ), WPCPM_Students_Sync::get_program( SR_SID ) );
		$html = (string) ob_get_clean();
		$_GET = array();
		sr_on_site( false );
		return $html;
	} );
	$earlier_head = substr( $earlier_html, 0, (int) strpos( $earlier_html, $use_parts ? '<h3' : '<h4' ) );
	ck( 'an earlier track has no outcome above the heading and no not-editable note (' . ( $use_parts ? 'parts' : 'old' ) . ')',
		array( false !== strpos( $earlier_html, 'Exams' ), false !== strpos( $earlier_html, $use_parts ? 'Feedback forms</h3>' : 'Feedback forms</h4>' ), strpos( $earlier_head, 'wpcpm-calls__message' ), strpos( $earlier_head, 'Thank you.' ), strpos( $earlier_html, 'not editable' ) ),
		array( true, true, false, false, false ) );
	// The feedback has a page of its own on the shared parts, so the line that says which track is open stands there too.
	ck( 'an earlier track is named over its feedback, with the way back to the current one, on the page of its own alone (' . ( $use_parts ? 'parts' : 'old' ) . ')',
		array( 1 === preg_match( '/<p class="wpcpm-student__note">This is the feedback for [^<(]+ \([^<)]+\)\. It is shown for reading and cannot be changed\. <a href="[^"]*wpcpm_page=feedback[^"]*#wpcpm-feedback">Close/', $earlier_html ), substr_count( $earlier_html, 'cannot be changed' ) ),
		$use_parts ? array( true, 1 ) : array( false, 0 ) );
}

// What bin/test-unsaved.php's script reads: each form somebody may send asks before its typing is left behind.
$parts_ask = ' data-wpcpm-leave="You have answers here that are not saved. Leave without saving them?"';
ck( 'each form carries the question the script asks, and only the one drawn from refused typing is unsaved as it stands',
	array( substr_count( $parts_own, '<form ' ), substr_count( $parts_own, $parts_ask . '>' ), substr_count( $parts_ref, $parts_ask . '>' ), substr_count( $parts_ref, $parts_ask . ' data-wpcpm-unsaved-now="1">' ), substr_count( $parts_ro, 'data-wpcpm-leave' ) ),
	array( 3, 3, 2, 1, 0 ) );

$rating_legends = array();
foreach ( array( 'f1', 'f2', 'f3' ) as $rating_form ) {
	foreach ( $forms[ $rating_form ]['fields'] as $rating_spec ) {
		if ( 'rating' === ( $rating_spec['type'] ?? '' ) ) {
			preg_match_all( '/<legend\b[^>]*>' . preg_quote( esc_html( $rating_spec['label'] ), '/' ) . '<\/legend>/', disclosure( $parts_own, $rating_form ), $legends );
			$rating_legends[] = count( $legends[0] );
		}
	}
}
ck( 'each parts rating question has one legend', $rating_legends, array_fill( 0, count( $rating_legends ), 1 ) );
ck( 'parts ratings keep their visible question', false !== strpos( $parts_own, '<legend class="wpcpm-ui-choices__legend">' . esc_html( $forms['f1']['fields']['F1- Overall experience so far']['label'] ) . '</legend>' ), true );

$rating_css = preg_replace( '~/\*.*?\*/~s', '', (string) file_get_contents( __DIR__ . '/../assets/css/student.css' ) );
preg_match( '/\.wpcpm-rating \.wpcpm-rating__step\s*\{([^}]+)\}/s', $rating_css, $step_rule );
$step_body = preg_replace( '~/\*.*?\*/~s', '', $step_rule[1] ?? '' );
preg_match_all( '/([a-z-]+)\s*:\s*([^;]+);/', $step_body, $step_values, PREG_SET_ORDER );
$step_actual = array();
foreach ( $step_values as $step_value ) {
	$step_actual[ $step_value[1] ] = trim( $step_value[2] );
}
ck( 'the rating-scoped step rule keeps the fixed box values', $step_actual,
	array( 'box-sizing' => 'border-box', 'display' => 'inline-flex', 'flex' => '0 0 var( --wpcpm-scale-step, 3rem )', 'justify-content' => 'center', 'padding-left' => '0', 'padding-right' => '0', 'text-align' => 'center' ) );

if ( function_exists( 'wpcpm_layout_keep' ) ) {
	$parts_wrap = static function ( $inner ) {
		return '<div class="wpcpm-dashboard wpcpm-student wpcpm-student--report wpcpm-ui-on"><div class="wpcpm-module wpcpm-module--forms" id="wpcpm-module-forms"><section class="wpcpm-student__section wpcpm-student__links wpcpm-student__links--report" id="wpcpm-report-form"><h3 class="wpcpm-student__heading">Report form</h3>' . $inner . '</section></div></div>';
	};
	wpcpm_layout_keep( 'Student Report Card, feedback forms on the shared parts (student)', $parts_wrap( $parts_own ), 'student' );
	wpcpm_layout_keep( 'Student Report Card, feedback forms on the shared parts (administrator)', $parts_wrap( $parts_admin ), 'student' );
	wpcpm_layout_keep( 'Student Report Card, feedback forms on the shared parts (refused)', $parts_wrap( $parts_ref ), 'student' );
}

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );

exit( $fails ? 1 : 0 );
