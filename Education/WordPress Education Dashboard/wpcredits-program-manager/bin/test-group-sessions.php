<?php
/**
 * Group sessions: capacity, attendees, and the note that lands on all of them.
 *
 * The interesting property is that **a session is the same post type as a one-to-one call**, with a
 * capacity and repeated attendee rows. That is what made the feature small - the diary, the reminder
 * sweep and the slot blocking all needed no changes - and it is also what could break the calls that
 * came before it. So the first thing asserted here is that an unmarked call still reads as a
 * one-to-one call with one attendee.
 *
 * Run from the plugin root:  php bin/test-group-sessions.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['pmeta'] = array();
$GLOBALS['posts'] = array();
$GLOBALS['umeta'] = array();
$GLOBALS['caps']  = array();
$GLOBALS['uid']   = 0;

class WP_Error {
	private $code, $message;
	public function __construct( $c = '', $m = '' ) { $this->code = $c; $this->message = $m; }
	public function get_error_message() { return $this->message; }
	public function get_error_code() { return $this->code; }
}
class WP_User {
	public $ID = 0, $display_name = '', $user_email = '', $roles = array();
	public function __construct( $id = 0, $name = '' ) { $this->ID = $id; $this->display_name = $name; }
	public function exists() { return $this->ID > 0; }
}
class WP_Post {
	public $ID = 0, $post_title = '', $post_content = '', $post_type = 'wpcpm_mentor_call', $post_status = 'publish', $post_author = 0, $post_date_gmt = '';
}

function is_wp_error( $t ) { return $t instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; }
function _x( $s, $c, $d = null ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_attr__( $s, $d = null ) { return esc_html( $s ); }
function esc_url( $s ) { return $s; }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_textarea_field( $s ) { return trim( (string) $s ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); }
function absint( $v ) { return abs( (int) $v ); }
// A site may switch the emails of a call off with this filter: the sessions in `call_mail_off` send none.
function apply_filters( $t, $v, ...$rest ) { return 'wpcpm_send_call_mail' === $t && in_array( (int) $rest[0]->ID, $GLOBALS['call_mail_off'] ?? array(), true ) ? false : $v; }
function add_action() {} function add_filter() {} function register_post_type() {}
function wp_json_encode( $v ) { return json_encode( $v ); }
function number_format_i18n( $n, $d = 0 ) { return (string) round( $n, $d ); }
function human_time_diff( $a, $b = 0 ) { return '2 hours'; }
function wp_date( $f, $t = null ) { return gmdate( $f, null === $t ? time() : $t ); }
function trailingslashit( $s ) { return rtrim( (string) $s, '/\\' ) . '/'; }
function home_url( $p = '' ) { return 'https://example.test' . $p; }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function get_option( $k, $d = false ) { return $GLOBALS['opts'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ] ); return true; }
function add_option( $k, $v, $x = '', $a = 'yes' ) {
	if ( isset( $GLOBALS['opts'][ $k ] ) ) { return false; }
	$GLOBALS['opts'][ $k ] = $v;
	return true;
}
function get_current_user_id() { return $GLOBALS['uid']; }
// The viewer's roles come from `$GLOBALS['roles']`, so a mentor who is not a program manager can be
// the one writing a note (the deep check of 1.109.1, SESSIONS-7).
function wp_get_current_user() { $user = new WP_User( $GLOBALS['uid'], 'Viewer' ); $user->roles = $GLOBALS['roles'][ $GLOBALS['uid'] ] ?? array(); return $user; }
/**
 * Users by exact meta match, as `WPCPM_Mentor_Calls::mentor_for_student()` asks for a mentor by the
 * record the student's card names, answering IDs.
 *
 * @param array $args Query arguments.
 * @return int[]
 */
function get_users( $args = array() ) {
	$out = array();

	foreach ( $GLOBALS['umeta'] as $id => $meta ) {
		if ( isset( $args['meta_key'] ) && ( $meta[ $args['meta_key'] ] ?? null ) !== ( $args['meta_value'] ?? null ) ) {
			continue;
		}

		$out[] = (int) $id;
	}

	return $out;
}
function is_user_logged_in() { return $GLOBALS['uid'] > 0; }
require_once __DIR__ . '/stubs/caps.php';
function get_user_by( $f, $v ) { return new WP_User( (int) $v, 'User ' . (int) $v ); }
function get_user_meta( $id, $k, $single = false ) { return $GLOBALS['umeta'][ (int) $id ][ $k ] ?? ''; }
function update_user_meta( $id, $k, $v ) { $GLOBALS['umeta'][ (int) $id ][ $k ] = stripslashes_deep( $v ); return true; }
// Core's own, beside meta and post stand-ins that unslash what they are handed as core's do: the
// flash and every write of words hand them a slashed copy, and it reads back as it was given.
function wp_slash( $v ) { if ( is_array( $v ) ) { return array_map( 'wp_slash', $v ); } return is_string( $v ) ? addslashes( $v ) : $v; }
function stripslashes_deep( $v ) { return is_array( $v ) ? array_map( 'stripslashes_deep', $v ) : ( is_string( $v ) ? stripslashes( $v ) : $v ); }
function delete_user_meta( $id, $k ) { unset( $GLOBALS['umeta'][ (int) $id ][ $k ] ); return true; }
function get_post( $id = null ) { return $GLOBALS['posts'][ (int) $id ] ?? null; }
// A post's own time where the store wrote one, as core's reads `post_date_gmt`; a day ago for a post
// built by hand with none.
function get_post_time( $f, $gmt = false, $post = null, $translate = false ) {
	$at = ( $post instanceof WP_Post && '' !== $post->post_date_gmt ) ? strtotime( $post->post_date_gmt . ' UTC' ) : time() - DAY_IN_SECONDS;

	return 'U' === $f ? $at : gmdate( $f, $at );
}
function get_post_status( $p = null ) { $post = get_post( is_object( $p ) ? $p->ID : $p ); return $post ? $post->post_status : false; }
function wp_delete_post( $id, $force = false ) { unset( $GLOBALS['posts'][ (int) $id ], $GLOBALS['pmeta'][ (int) $id ] ); return true; }
/**
 * Posts as WordPress would query them, for the shapes the calls module asks: a post type, a status,
 * an exclusion, meta clauses that are equal, at least or between, and an order by a numeric meta.
 * Faithful because the series readers are queries, and a stub that answered nothing would prove
 * nothing about them. A clause holds when any of the post's rows for its key satisfies it, as the
 * join WordPress writes does: a session's attendees are one row each, and a student who joined
 * second is found by the same query as the first (the deep check of 1.109.1, SESSIONS-7).
 */
function get_posts( $a = array() ) {
	$out = array();

	foreach ( $GLOBALS['posts'] as $post ) {
		if ( isset( $a['post_type'] ) && $post->post_type !== $a['post_type'] ) { continue; }
		if ( isset( $a['post_status'] ) && $post->post_status !== $a['post_status'] ) { continue; }
		if ( isset( $a['exclude'] ) && in_array( $post->ID, array_map( 'intval', (array) $a['exclude'] ), true ) ) { continue; }

		$ok = true;

		foreach ( isset( $a['meta_query'] ) ? $a['meta_query'] : array() as $k => $clause ) {
			if ( 'relation' === $k ) { continue; }
			$compare = isset( $clause['compare'] ) ? $clause['compare'] : '=';
			$ok      = false;
			foreach ( get_post_meta( $post->ID, $clause['key'], false ) as $value ) {
				if ( 'BETWEEN' === $compare ) { $ok = (int) $value >= (int) $clause['value'][0] && (int) $value <= (int) $clause['value'][1]; }
				elseif ( '>=' === $compare ) { $ok = (int) $value >= (int) $clause['value']; }
				else { $ok = (string) $value === (string) $clause['value']; }
				if ( $ok ) { break; }
			}
			if ( ! $ok ) { break; }
		}

		if ( $ok ) { $out[] = $post; }
	}

	if ( isset( $a['meta_key'] ) ) {
		$key  = $a['meta_key'];
		$desc = isset( $a['order'] ) && 'DESC' === $a['order'];
		usort( $out, function ( $x, $y ) use ( $key, $desc ) {
			$d = (int) get_post_meta( $x->ID, $key, true ) - (int) get_post_meta( $y->ID, $key, true );
			return $desc ? -$d : $d;
		} );
	}

	if ( isset( $a['fields'] ) && 'ids' === $a['fields'] ) { return array_map( function ( $p ) { return $p->ID; }, $out ); }

	return $out;
}
function wp_insert_post( $a, $error = false ) {
	static $next = 500;
	$post               = new WP_Post();
	$post->ID           = ++$next;
	// The words unslashed, as core's insert unslashes them.
	$post->post_title   = stripslashes( (string) ( $a['post_title'] ?? '' ) );
	$post->post_content = stripslashes( (string) ( $a['post_content'] ?? '' ) );

	// Core's kses on the insert, for somebody without `unfiltered_html`, as far as a note shows it:
	// an ampersand and a closing angle bracket are stored as their entities.
	if ( ! empty( $GLOBALS['kses_insert'] ) ) {
		$post->post_content = str_replace( array( '&', '>' ), array( '&amp;', '&gt;' ), $post->post_content );
	}
	$post->post_type    = $a['post_type'] ?? 'post';
	$post->post_status  = $a['post_status'] ?? 'publish';
	$post->post_author  = (int) ( $a['post_author'] ?? 0 );
	// When it was written, as core stamps every post it inserts.
	$post->post_date_gmt = gmdate( 'Y-m-d H:i:s' );
	$GLOBALS['posts'][ $post->ID ] = $post;
	return $post->ID;
}

// As core's update: the fields given, unslashed, on the post already there, the words through the same kses as the
// insert's; its ID, or 0 for none. A check can see it asked for before it lands (`$GLOBALS['post_updating']`), or have
// it refused once, nothing written (`$GLOBALS['update_refuse']`).
function wp_update_post( $a, $error = false ) {
	$id = (int) ( $a['ID'] ?? 0 );
	if ( isset( $GLOBALS['post_updating'] ) && is_callable( $GLOBALS['post_updating'] ) ) { call_user_func( $GLOBALS['post_updating'], $id ); }
	if ( ! empty( $GLOBALS['update_refuse'] ) ) { $GLOBALS['update_refuse'] = false; return $error ? new WP_Error( 'db_update_error', 'refused' ) : 0; }
	if ( ! isset( $GLOBALS['posts'][ $id ] ) ) { return $error ? new WP_Error( 'invalid_post', 'no post' ) : 0; }
	foreach ( array( 'post_title', 'post_content', 'post_status' ) as $field ) {
		if ( isset( $a[ $field ] ) ) { $GLOBALS['posts'][ $id ]->$field = stripslashes( (string) $a[ $field ] ); }
	}
	if ( isset( $a['post_content'] ) && ! empty( $GLOBALS['kses_insert'] ) ) {
		$GLOBALS['posts'][ $id ]->post_content = str_replace( array( '&', '>' ), array( '&amp;', '&gt;' ), $GLOBALS['posts'][ $id ]->post_content );
	}
	return $id;
}

/**
 * Post meta that behaves like WordPress's: repeated rows, and `true` returns the first.
 *
 * The whole attendee model rests on this distinction, so faking it faithfully is the point of the
 * harness. A stub that stored one value per key would make every assertion below meaningless.
 */
function get_post_meta( $id, $key = '', $single = false ) {
	$rows = $GLOBALS['pmeta'][ (int) $id ][ $key ] ?? array();

	if ( $single ) {
		return $rows ? $rows[0] : '';
	}

	return $rows;
}
// As core's: what is written is unslashed first, at any depth.
function add_post_meta( $id, $key, $value, $unique = false ) {
	$GLOBALS['pmeta'][ (int) $id ][ $key ][] = stripslashes_deep( $value );
	if ( isset( $GLOBALS['meta_written'] ) && is_callable( $GLOBALS['meta_written'] ) ) { call_user_func( $GLOBALS['meta_written'], (int) $id, $key ); }
	return true;
}
// A write the database refuses, once (`$GLOBALS['meta_refuse']`, the key): false, nothing written.
function update_post_meta( $id, $key, $value ) {
	if ( isset( $GLOBALS['meta_written'] ) && is_callable( $GLOBALS['meta_written'] ) ) { call_user_func( $GLOBALS['meta_written'], (int) $id, $key ); }
	if ( isset( $GLOBALS['meta_refuse'] ) && $GLOBALS['meta_refuse'] === $key ) { $GLOBALS['meta_refuse'] = null; return false; }
	$GLOBALS['pmeta'][ (int) $id ][ $key ] = array( stripslashes_deep( $value ) );
	return true;
}
function delete_post_meta( $id, $key, $value = '' ) {
	if ( '' === $value ) {
		unset( $GLOBALS['pmeta'][ (int) $id ][ $key ] );
		return true;
	}

	$rows = $GLOBALS['pmeta'][ (int) $id ][ $key ] ?? array();

	foreach ( $rows as $i => $row ) {
		// Loose, like WordPress: meta comes back from the database as strings.
		if ( (string) $row === (string) $value ) {
			unset( $rows[ $i ] );
		}
	}

	$GLOBALS['pmeta'][ (int) $id ][ $key ] = array_values( $rows );

	return true;
}

$GLOBALS['opts'] = array();

require_once __DIR__ . '/../includes/class-wpcpm-roles.php';
require_once __DIR__ . '/../includes/class-wpcpm-settings.php';
require_once __DIR__ . '/../includes/class-wpcpm-flash.php';
require_once __DIR__ . '/../includes/class-wpcpm-airtable.php';
require_once __DIR__ . '/../includes/class-wpcpm-wporg-profile.php';
require_once __DIR__ . '/../includes/class-wpcpm-program.php';
require_once __DIR__ . '/../includes/class-wpcpm-mail.php';
// `user_can_access()` validates a record ID through the mentors sync, so the real one is loaded
// rather than stubbed - a stub would decide the access question this suite is asking about.
require_once __DIR__ . '/../includes/modules/class-wpcpm-mentors-sync.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-people-keys.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-mentor-notes.php';
// Real, for the same reason as the mentors sync: whose student somebody is decides what their list
// holds and whose notes may name them, and a stub would answer that question itself (SESSIONS-7).
require_once __DIR__ . '/../includes/modules/class-wpcpm-students-sync.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-mentors-dashboard.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-mentor-calls.php';
// Loaded for its MIN_MINUTES / MAX_MINUTES, which are what the length field's grid is built from.
require_once __DIR__ . '/../includes/modules/class-wpcpm-group-sessions.php';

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
 * A call, one-to-one or group.
 *
 * @param int $capacity 1 for a one-to-one call, more for a session.
 * @return int Post ID.
 */
function make_call( $capacity = 1 ) {
	$id = wp_insert_post( array( 'post_type' => WPCPM_Mentor_Calls::POST_TYPE, 'post_status' => 'private', 'post_title' => 'Call' ) );

	update_post_meta( $id, WPCPM_Mentor_Calls::META_START, time() + DAY_IN_SECONDS );
	update_post_meta( $id, WPCPM_Mentor_Calls::META_END, time() + DAY_IN_SECONDS + 1800 );
	update_post_meta( $id, WPCPM_Mentor_Calls::META_MENTOR, 20 );

	if ( $capacity > 1 ) {
		update_post_meta( $id, WPCPM_Mentor_Calls::META_CAPACITY, $capacity );
	}

	return $id;
}

echo "=== A call from before group sessions is unchanged ===\n";

$one = make_call();
update_post_meta( $one, WPCPM_Mentor_Calls::META_STUDENT, 31 );
update_post_meta( $one, WPCPM_Mentor_Calls::META_RECORD, 'recSTUDENT1234567' );

ck( 'an unmarked call has a capacity of one', WPCPM_Mentor_Calls::capacity( $one ), 1 );
ck( 'its one student reads as one attendee', WPCPM_Mentor_Calls::attendees( $one ), array( 31 ) );
ck( 'and it is not a group', WPCPM_Mentor_Calls::details( get_post( $one ) )['is_group'], false );
ck( 'the single-value read still returns that student',
    (int) get_post_meta( $one, WPCPM_Mentor_Calls::META_STUDENT, true ), 31 );
ck( 'a full one-to-one call has no room', WPCPM_Mentor_Calls::has_room( $one ), false );

echo "\n=== Capacity and joining ===\n";

$group = make_call( 3 );

ck( 'an empty session has room', WPCPM_Mentor_Calls::has_room( $group ), true );
ck( 'and reports its places', WPCPM_Mentor_Calls::details( get_post( $group ) )['places'], 3 );

WPCPM_Mentor_Calls::add_attendee( $group, 31, 'recSTUDENT0000001' );
WPCPM_Mentor_Calls::add_attendee( $group, 32, 'recSTUDENT0000002' );

ck( 'attendees accumulate rather than replacing each other',
    WPCPM_Mentor_Calls::attendees( $group ), array( 31, 32 ) );
ck( 'their records accumulate too',
    WPCPM_Mentor_Calls::attendee_records( $group ),
    array( 'recSTUDENT0000001', 'recSTUDENT0000002' ) );
ck( 'places left counts down', WPCPM_Mentor_Calls::details( get_post( $group ) )['places'], 1 );

ck( 'joining twice is refused rather than double-counted',
    array( WPCPM_Mentor_Calls::add_attendee( $group, 31, 'recSTUDENT0000001' ), count( WPCPM_Mentor_Calls::attendees( $group ) ) ),
    array( false, 2 ) );

WPCPM_Mentor_Calls::add_attendee( $group, 33, 'recSTUDENT0000003' );

ck( 'a full session has no room', WPCPM_Mentor_Calls::has_room( $group ), false );
ck( 'and reports no places', WPCPM_Mentor_Calls::details( get_post( $group ) )['places'], 0 );

echo "\n=== Leaving frees exactly one place ===\n";

WPCPM_Mentor_Calls::remove_attendee( $group, 32, 'recSTUDENT0000002' );

ck( 'the one who left is gone and the others stay',
    WPCPM_Mentor_Calls::attendees( $group ), array( 31, 33 ) );
ck( 'their record went with them',
    WPCPM_Mentor_Calls::attendee_records( $group ),
    array( 'recSTUDENT0000001', 'recSTUDENT0000003' ) );
ck( 'and there is room again', WPCPM_Mentor_Calls::has_room( $group ), true );

// `details()` keeps `student_id` for every caller written before sessions existed.
ck( 'student_id is the first attendee, for older callers',
    WPCPM_Mentor_Calls::details( get_post( $group ) )['student_id'], 31 );

echo "\n=== One note, on every attendee ===\n";

$GLOBALS['uid']  = 20;
$GLOBALS['caps'] = true; // A program manager, so access to every record is granted.

$note = WPCPM_Mentor_Notes::add_for_records(
	$group,
	'We went through the release cycle.',
	WPCPM_Mentor_Calls::attendee_records( $group )
);

ck( 'the note saved', is_wp_error( $note ), false );

// The property the whole design rests on: one post, one meta row per attendee, which is what makes
// it show on every card and count in every triage.
ck( 'it is one post carrying one record row per attendee',
    get_post_meta( (int) $note, WPCPM_Mentor_Notes::META_STUDENT, false ),
    array( 'recSTUDENT0000001', 'recSTUDENT0000003' ) );

ck( 'and it remembers which session it came from',
    (int) get_post_meta( (int) $note, WPCPM_Mentor_Notes::META_SESSION, true ), $group );

// `wp_insert_post()` unslashes what it is handed, as core's does, and the note reaches it
// unslashed: it keeps a backslash only when the post is written as a slashed copy.
$typed_note = 'We went through C:\drafts\release, two \\\\ in a row, and the "freeze"';
$typed_id   = WPCPM_Mentor_Notes::add_for_records( $group, $typed_note, WPCPM_Mentor_Calls::attendee_records( $group ) );
ck( 'a session note is kept exactly as typed', is_wp_error( $typed_id ) ? $typed_id->get_error_code() : get_post( (int) $typed_id )->post_content, $typed_note );

$empty = WPCPM_Mentor_Notes::add_for_records( $group, '   ', array( 'recSTUDENT0000001' ) );
ck( 'an empty note is refused', is_wp_error( $empty ) ? $empty->get_error_code() : '', 'wpcpm_note_empty' );

$nobody = WPCPM_Mentor_Notes::add_for_records( $group, 'Nobody came.', array() );
ck( 'a note with no attendees is refused',
    is_wp_error( $nobody ) ? $nobody->get_error_code() : '', 'wpcpm_note_nobody' );

// Partial permission is not something one shared note can honor, so it is refused outright.
$GLOBALS['caps'] = false;
$denied          = WPCPM_Mentor_Notes::add_for_records( $group, 'Not mine.', array( 'recSTUDENT0000009' ) );

ck( 'a writer without access to everybody is refused',
    is_wp_error( $denied ) ? $denied->get_error_code() : '', 'wpcpm_note_denied' );

// ---------------------------------------------------------------------------------------------
// The length field's grid.
//
// A number input's `step` counts from its `min`, not from zero. With `min="1" step="5"` the valid
// lengths were 1, 6, 11 … 56, 61 - so a browser refused **60**, which was the field's own default
// value, while 61 and 56 went through. Reported by a mentor in prerelease testing
// (WordPress/WPCredits#166). Asserting the grid rather than the attributes, because the property
// that matters is which numbers a mentor can actually type.

/**
 * Would a browser accept this length, given the field's min/max/step?
 *
 * @param int $minutes Length a mentor typed.
 * @return bool
 */
function grid_accepts( $minutes ) {
	if ( $minutes < WPCPM_Group_Sessions::MIN_MINUTES || $minutes > WPCPM_Group_Sessions::MAX_MINUTES ) {
		return false;
	}

	// `step` is the floor here, which is what puts every multiple of it on the grid.
	return 0 === ( $minutes - WPCPM_Group_Sessions::MIN_MINUTES ) % WPCPM_Group_Sessions::MIN_MINUTES;
}

foreach ( array( 15, 30, 45, 60, 90, 120 ) as $length ) {
	ck( sprintf( 'a %d-minute session is on the grid', $length ), grid_accepts( $length ), true );
}

ck( 'the shortest allowed length is on the grid', grid_accepts( WPCPM_Group_Sessions::MIN_MINUTES ), true );
ck( 'so is the longest', grid_accepts( WPCPM_Group_Sessions::MAX_MINUTES ), true );
ck( 'a length off the grid is refused', grid_accepts( 61 ), false );
ck( 'nothing shorter than the floor', grid_accepts( 1 ), false );
ck( 'nothing past the ceiling', grid_accepts( WPCPM_Group_Sessions::MAX_MINUTES + 5 ), false );

// The form's default has to be a length the form itself accepts - that was the whole of the bug.
ck( 'the default length the form offers is one it accepts', grid_accepts( 60 ), true );

// The checks above only hold while the field's `min` and `step` are the *same* number, so that is
// asserted on the markup itself - the grid maths cannot see a template edited back to two literals.
$field = '';

if ( preg_match( '/<input type="number" id="wpcpm-session-minutes"[^>]*>/', file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-group-sessions.php' ), $m ) ) {
	$field = $m[0];
}

preg_match( '/ min="([^"]+)"/', $field, $min );
preg_match( '/ step="([^"]+)"/', $field, $step );

ck( 'the length field takes its floor and its step from one value',
    isset( $min[1], $step[1] ) && $min[1] === $step[1], true );

/* ---- changing a session that has already been announced ------------------ */

echo "\n=== Editing a session ===\n";

// Source-level, because the handler reads $_POST and redirects and this suite has no harness for
// that. Each of these stands for a rule that is invisible from outside until it is wrong.
$edit = file_get_contents( dirname( __DIR__ ) . '/includes/modules/class-wpcpm-group-sessions.php' );
$body = substr( $edit, strpos( $edit, 'public static function handle_edit()' ) );
$body = substr( $body, 0, strpos( $body, "\n\t}\n" ) );

ck( 'the nonce is keyed to the session, not shared by every session on the page',
    false !== strpos( $body, 'check_admin_referer( self::ACTION_EDIT . \'_\' . $call_id )' ), true );
ck( 'the mentor is read from the session rather than from the form',
    false !== strpos( $body, 'get_post_meta( $call->ID, WPCPM_Mentor_Calls::META_MENTOR, true )' ), true );
ck( 'and the same gate as creating one decides who may',
    false !== strpos( $body, 'WPCPM_Mentor_Availability::user_can_edit( $mentor_id )' ), true );
ck( 'the places cannot fall below the students already on it',
    false !== strpos( $body, '$capacity < $taken' ) && false !== strpos( $body, "bounce( 'session-shrink' )" ), true );
ck( 'the clash test is told which session is being moved, or it would clash with itself',
    false !== strpos( $body, 'self::clashes_with_another( $mentor_id, $start_ts, $end_ts, $call->ID )' ), true );
ck( 'a start in the past is refused, as it is when creating one',
    false !== strpos( $body, "bounce( 'session-past' )" ), true );
ck( 'the revision climbs only when the time actually moved',
    false !== strpos( $body, '$start_ts !== $was_start || $end_ts !== $was_end' ), true );
ck( 'and that is the only path that emails everybody on it',
    substr_count( $body, 'notify_session_moved' ), 1 );

// The query behind the clash test has to leave this session out of its own answer: the clash test
// hands the session to the diary read, whose query excludes it (SESSIONS-4 moved the query there;
// the read itself is proved against the post model below).
$clash = substr( $edit, strpos( $edit, 'private static function clashes_with_another' ) );
$clash = substr( $clash, 0, strpos( $clash, "\n\t}\n" ) );
$calls_src = file_get_contents( dirname( __DIR__ ) . '/includes/modules/class-wpcpm-mentor-calls.php' );
$spans     = substr( $calls_src, strpos( $calls_src, 'public static function taken_spans' ) );
$spans = substr( $spans, 0, strpos( $spans, "\n\t}\n" ) );
ck( 'the exclusion is in the query rather than filtered afterwards',
    false !== strpos( $clash, 'taken_spans( $mentor_id, $start_ts, $end_ts, (int) $except )' ) && false !== strpos( $spans, "'exclude'" ) && false !== strpos( $spans, '(int) $except' ), true );

// The form the mentor sees.
$form = substr( $edit, strpos( $edit, 'private static function render_edit_form' ) );
$form = substr( $form, 0, strpos( $form, "\n\t}\n" ) );
// Single-quoted: in double quotes PHP read `$session->ID` as this suite's own variable and
// looked for a needle ending in the empty string, which passed for the wrong reason.
ck( 'the form posts the edit action with the session it belongs to',
    false !== strpos( $form, 'self::ACTION_EDIT . \'_\' . $session->ID' ) && false !== strpos( $form, 'name="session"' ), true );
ck( 'the places field will not let the mentor drag below what is taken',
    false !== strpos( $form, 'max( (int) self::MIN_CAPACITY, $taken )' ), true );
ck( 'the length field keeps the same grid the create form uses',
    false !== strpos( $form, 'self::MIN_MINUTES' ) && false !== strpos( $form, 'step=' ), true );
ck( 'the topic is escaped for a textarea rather than for an attribute',
    false !== strpos( $form, 'esc_textarea(' ), true );
ck( 'and a session with students on it says the email will go out',
    false !== strpos( $form, 'emailed a new invitation' ), true );

// Both new outcomes have something to say to the mentor.
$calls = file_get_contents( dirname( __DIR__ ) . '/includes/modules/class-wpcpm-mentor-calls.php' );
foreach ( array( 'session-updated', 'session-shrink' ) as $wpcpm_status ) {
	ck( sprintf( 'the %s outcome has a message', $wpcpm_status ), false !== strpos( $calls, "'" . $wpcpm_status . "'" ), true );
}
ck( 'the moved notice sends a REQUEST carrying the revision, not a cancellation',
    false !== strpos( $calls, 'WPCPM_ICS::METHOD_REQUEST, $mentor, $student, $recipient, $revision' ), true );
ck( 'and skips whoever moved it, who already knows',
    false !== strpos( $calls, '(int) $student->ID === (int) $actor' ), true );

echo "\n=== Join, Leave and Join all are hooked for a lapsed login too (1.116.1) ===\n";

// Source-level: `add_action()` is a no-op in this harness, so registering for a hook cannot be
// observed by calling init() and pressing a button - only by reading what init() itself wires.
// Without the nopriv arm, admin-post.php dies with its own blank wp_die( '', 400 ) before any of
// this class runs, for a request whose login lapsed while the page sat open: the empty page a
// student saw instead of "Please log in" (1.116.1).
$hooks = file_get_contents( dirname( __DIR__ ) . '/includes/modules/class-wpcpm-group-sessions.php' );
$hooks = substr( $hooks, strpos( $hooks, 'public static function init()' ) );
$hooks = substr( $hooks, 0, strpos( $hooks, "\n\t}\n" ) );

foreach ( array( 'ACTION_JOIN', 'ACTION_LEAVE', 'ACTION_JOIN_SERIES' ) as $wpcpm_action ) {
    ck( "$wpcpm_action is also hooked to admin_post_nopriv_, or a lapsed login meets core's blank page instead of the sentence",
        false !== strpos( $hooks, "admin_post_nopriv_' . self::" . $wpcpm_action ), true );
}

ck( 'and Create, Note and Edit stay members-only: no nopriv arm for the three handlers with no login sentence',
    substr_count( $hooks, 'admin_post_nopriv_' ), 3 );

echo "\n=== A series is a tag on ordinary sessions (1.108.0) ===\n";

// Three sessions planned together, a week apart, and a lone one between them.
$first  = make_call( 4 );
$second = make_call( 4 );
$third  = make_call( 4 );
$alone  = make_call( 4 );
update_post_meta( $second, WPCPM_Mentor_Calls::META_START, time() + 8 * DAY_IN_SECONDS );
update_post_meta( $third, WPCPM_Mentor_Calls::META_START, time() + 15 * DAY_IN_SECONDS );
update_post_meta( $alone, WPCPM_Mentor_Calls::META_START, time() + 3 * DAY_IN_SECONDS );
foreach ( array( $first, $second, $third ) as $member ) {
	update_post_meta( $member, WPCPM_Group_Sessions::META_SERIES, $first );
}

ck( 'a member names its series by the first session, and a lone session names none',
    array( WPCPM_Group_Sessions::series_of( $first ), WPCPM_Group_Sessions::series_of( $third ), WPCPM_Group_Sessions::series_of( $alone ) ),
    array( $first, $first, 0 ) );

ck( 'the members of a series come soonest first, the lone session left out',
    array_map( function ( $p ) { return $p->ID; }, WPCPM_Group_Sessions::series_members( $first ) ),
    array( $first, $second, $third ) );

ck( 'a series that is not one answers nothing',
    array( WPCPM_Group_Sessions::series_members( 0 ), WPCPM_Group_Sessions::series_members( 424242 ) ),
    array( array(), array() ) );

// Canceling a session trashes the post rather than deleting it, and every reader asks for the
// private ones, so this is the drop-out that actually happens (the final review of 1.108.0).
$GLOBALS['posts'][ $second ]->post_status = 'trash';

ck( 'a canceled member drops out by itself, since a trashed call is no longer a private one',
    array_map( function ( $p ) { return $p->ID; }, WPCPM_Group_Sessions::series_members( $first ) ),
    array( $first, $third ) );

// A one-to-one call carrying the tag is not a member: nothing writes one, and a series is sessions
// (the deep check of 1.109.1, SESSIONS-13: dropping the capacity test passed every suite).
$single = make_call();
update_post_meta( $single, WPCPM_Group_Sessions::META_SERIES, $first );
update_post_meta( $single, WPCPM_Mentor_Calls::META_START, time() + 9 * DAY_IN_SECONDS );

ck( 'a call of one place carrying the series tag is left out of the series',
    array_map( function ( $p ) { return $p->ID; }, WPCPM_Group_Sessions::series_members( $first ) ),
    array( $first, $third ) );

wp_delete_post( $single, true );
wp_delete_post( $second, true );

ck( 'and one deleted outright drops out too, since it is no longer a call post at all',
    array_map( function ( $p ) { return $p->ID; }, WPCPM_Group_Sessions::series_members( $first ) ),
    array( $first, $third ) );

$mentor_sessions = WPCPM_Group_Sessions::for_mentor( 20 );
$groups          = WPCPM_Group_Sessions::grouped( $mentor_sessions );

ck( 'the lists group a series under its first upcoming session, in date order, a lone session on its own',
    array_map( function ( $g ) { return array( $g['series'], array_map( function ( $p ) { return $p->ID; }, $g['sessions'] ) ); }, $groups ),
    array( array( 0, array( $group ) ), array( $first, array( $first, $third ) ), array( 0, array( $alone ) ) ) );

echo "\n=== An outcome that carries its detail (1.108.0) ===\n";

$GLOBALS['uid'] = 31;
WPCPM_Flash::set( 'call', array( 'series-past', '2026-10-06' ) );

ck( 'the flag and its detail are read apart, and the sentence names the detail',
    array( WPCPM_Mentor_Calls::status(), WPCPM_Mentor_Calls::args(), WPCPM_Mentor_Calls::message( 'series-past', array( '2026-10-06' ) ) ),
    array( 'series-past', array( '2026-10-06' ), array( 'error', 'One of the dates has passed: 2026-10-06.' ) ) );

ck( 'a flag with no detail reads as it always did',
    array( WPCPM_Mentor_Calls::message( 'session-full' ), WPCPM_Mentor_Calls::message( 'series-joined-some', array( 5, 6, 1 ) ), WPCPM_Mentor_Calls::message( 'nonsense' ) ),
    array( array( 'error', 'That session filled up while you were reading it.' ), array( 'success', 'You are on 5 of the 6 sessions; 1 had no place left.' ), array() ) );

// A flash is user meta, and one holding fewer arguments than its sentence takes is a malformed
// flash rather than an impossible one. On PHP 8 `vsprintf()` throws where 7.4 warned, so this
// used to take the whole dashboard down with it.
$short = WPCPM_Mentor_Calls::message( 'series-joined-some', array( 1 ) );

ck( 'a flag whose arguments are short of its placeholders still answers a sentence',
    array( $short[0], false !== strpos( $short[1], 'You are on' ) ),
    array( 'success', true ) );

// The sentence it answers is the one as written, its placeholders unfilled, and asking raises
// nothing: on PHP 7.4 `vsprintf()` warned before it answered false, so the same words went out
// with a warning in the log.
$raised = array();
set_error_handler(
	static function ( $level, $text ) use ( &$raised ) {
		$raised[] = $text;
		return true;
	}
);
$short = WPCPM_Mentor_Calls::message( 'series-joined-some', array( 1 ) );
restore_error_handler();

ck( 'and that sentence is the one as written, its placeholders unfilled, with no warning raised',
    array( $short, $raised ),
    array( array( 'success', 'You are on %1$d of the %2$d sessions; %3$d had no place left.' ), array() ) );

echo "\n=== Planning a series: the dates, all or nothing (1.108.0) ===\n";

$riga = new DateTimeZone( 'Europe/Riga' );
$now  = strtotime( '2026-10-01 12:00:00 UTC' );

$three = WPCPM_Group_Sessions::plan_dates( array( '2026-10-13', '2026-10-06', '2026-10-20' ), '18:00', $riga, $now );

ck( 'three dates at one time become three starts, soonest first, on the mentor\'s clock',
    array( $three['refused'], array_map( function ( $ts ) { return gmdate( 'Y-m-d H:i', $ts ); }, $three['starts'] ) ),
    array( '', array( '2026-10-06 15:00', '2026-10-13 15:00', '2026-10-20 15:00' ) ) );

$across = WPCPM_Group_Sessions::plan_dates( array( '2026-10-24', '2026-10-31' ), '10:00', $riga, $now );

ck( 'a series keeps its clock time across the change from summer time, so a week apart is 169 hours, not 168',
    array( $across['refused'], ( $across['starts'][1] - $across['starts'][0] ) / HOUR_IN_SECONDS ),
    array( '', 169 ) );

// Riga jumps from 03:00 to 04:00 on 28 March 2027, so 03:30 is an hour that does not happen there
// that day. Silently rolled forward, the session would start at 04:30 and nobody would be told.
ck( 'a time the clocks jump over on one of the dates refuses the whole list, naming that date',
    WPCPM_Group_Sessions::plan_dates( array( '2027-03-28' ), '03:30', $riga, $now ),
    array( 'starts' => array(), 'refused' => 'when', 'date' => '2027-03-28' ) );

ck( 'and the hour after the jump, which does happen, is planned',
    array(
        WPCPM_Group_Sessions::plan_dates( array( '2027-03-28' ), '05:30', $riga, $now )['refused'],
        gmdate( 'Y-m-d H:i', WPCPM_Group_Sessions::plan_dates( array( '2027-03-28' ), '05:30', $riga, $now )['starts'][0] ),
    ),
    array( '', '2027-03-28 02:30' ) );

ck( 'one date is one start, as a lone session',
    array( WPCPM_Group_Sessions::plan_dates( array( '2026-10-06' ), '18:00', $riga, $now )['refused'], count( WPCPM_Group_Sessions::plan_dates( array( '2026-10-06' ), '18:00', $riga, $now )['starts'] ) ),
    array( '', 1 ) );

ck( 'a date that is not a date, a date that has passed and a date given twice each refuse the whole list, naming the date',
    array(
        WPCPM_Group_Sessions::plan_dates( array( '2026-10-06', 'not-a-date' ), '18:00', $riga, $now ),
        WPCPM_Group_Sessions::plan_dates( array( '2026-10-06', '2026-09-29' ), '18:00', $riga, $now ),
        WPCPM_Group_Sessions::plan_dates( array( '2026-10-06', '2026-10-13', '2026-10-06' ), '18:00', $riga, $now ),
    ),
    array(
        array( 'starts' => array(), 'refused' => 'when', 'date' => 'not-a-date' ),
        array( 'starts' => array(), 'refused' => 'past', 'date' => '2026-09-29' ),
        array( 'starts' => array(), 'refused' => 'twice', 'date' => '2026-10-06' ),
    ) );

$seventeen = array();
for ( $i = 1; $i <= 17; ++$i ) {
	$seventeen[] = sprintf( '2026-11-%02d', $i );
}

ck( 'seventeen dates are refused before any is read, and sixteen are planned: a series holds sixteen (the design\'s decision 8)',
    array(
        WPCPM_Group_Sessions::plan_dates( $seventeen, '18:00', $riga, $now ),
        count( WPCPM_Group_Sessions::plan_dates( array_slice( $seventeen, 0, 16 ), '18:00', $riga, $now )['starts'] ),
        false !== strpos( WPCPM_Mentor_Calls::message( 'series-many', array( WPCPM_Group_Sessions::MAX_SERIES ) )[1], '16 sessions at most' ),
        false !== strpos( WPCPM_Mentor_Calls::message( 'series-count', array( WPCPM_Group_Sessions::MAX_SERIES ) )[1], 'from 2 to 16.' ),
    ),
    array( array( 'starts' => array(), 'refused' => 'many', 'date' => '' ), 16, true, true ) );

echo "\n=== A repeat rule fills the dates after the first (1.109.0) ===\n";

ck( 'every week, every two weeks and every four weeks step by days from the first date, which is not repeated',
    array(
        WPCPM_Group_Sessions::repeat_dates( '2026-10-06', 'week', 4, $riga ),
        WPCPM_Group_Sessions::repeat_dates( '2026-10-06', '2weeks', 3, $riga ),
        WPCPM_Group_Sessions::repeat_dates( '2026-10-06', '4weeks', 2, $riga ),
    ),
    array(
        array( '2026-10-13', '2026-10-20', '2026-10-27' ),
        array( '2026-10-20', '2026-11-03' ),
        array( '2026-11-03' ),
    ) );

ck( 'every month keeps the weekday and its place in the month across a year end: the second Tuesday stays the second Tuesday',
    WPCPM_Group_Sessions::repeat_dates( '2026-10-13', 'month', 5, $riga ),
    array( '2026-11-10', '2026-12-08', '2027-01-12', '2027-02-09' ) );

ck( 'a first date in a fifth week takes the last such weekday of a month that has no fifth',
    WPCPM_Group_Sessions::repeat_dates( '2026-10-30', 'month', 4, $riga ),
    array( '2026-11-27', '2026-12-25', '2027-01-29' ) );

$sixteen_weeks = WPCPM_Group_Sessions::repeat_dates( '2026-10-06', 'week', 16, $riga );

ck( 'sixteen in all is fifteen more, two is one more; an unknown rule, a count of one and a first date that is not a date make nothing',
    array(
        count( $sixteen_weeks ),
        end( $sixteen_weeks ),
        WPCPM_Group_Sessions::repeat_dates( '2026-10-06', 'week', 2, $riga ),
        WPCPM_Group_Sessions::repeat_dates( '2026-10-06', 'daily', 3, $riga ),
        WPCPM_Group_Sessions::repeat_dates( '2026-10-06', 'week', 1, $riga ),
        WPCPM_Group_Sessions::repeat_dates( 'not-a-date', 'week', 3, $riga ),
    ),
    array( 15, '2027-01-19', array( '2026-10-13' ), array(), array(), array() ) );

$weekly = WPCPM_Group_Sessions::plan_dates( array_merge( array( '2026-10-06' ), $sixteen_weeks ), '18:00', $riga, $now );

ck( 'the dates a rule makes go through plan_dates() like any list: sixteen starts, none refused',
    array( $weekly['refused'], count( $weekly['starts'] ) ),
    array( '', 16 ) );

// A session clashes with whatever it overlaps, not only with what starts where it starts (the deep
// check of 1.109.1, SESSIONS-4): a call from half past to the hour inside the second session is the
// clash, and one that starts as the first session ends is none.
ck( 'the first start whose session would overlap something the mentor holds is the clash; a span that only touches it, and none at all, are no clash',
    array(
        WPCPM_Group_Sessions::first_clash( $three['starts'], HOUR_IN_SECONDS, array( array( 'start' => $three['starts'][1] + 1800, 'end' => $three['starts'][1] + 3600 ), array( 'start' => 12345, 'end' => 12346 ) ) ),
        WPCPM_Group_Sessions::first_clash( $three['starts'], HOUR_IN_SECONDS, array( array( 'start' => $three['starts'][0] + HOUR_IN_SECONDS, 'end' => $three['starts'][0] + 2 * HOUR_IN_SECONDS ) ) ),
        WPCPM_Group_Sessions::first_clash( $three['starts'], HOUR_IN_SECONDS, array() ),
    ),
    array( $three['starts'][1], 0, 0 ) );

$before  = count( $GLOBALS['posts'] );
$planned = WPCPM_Group_Sessions::create_sessions( 20, $three['starts'], 60, 5, 'Release cycle', $riga );

ck( 'three sessions are created in date order, each as a session is created alone',
    array(
        count( $planned ),
        count( $GLOBALS['posts'] ) - $before,
        array_map( function ( $id ) { return (int) get_post_meta( $id, WPCPM_Mentor_Calls::META_START, true ); }, $planned ),
        array_map( function ( $id ) { return (int) get_post_meta( $id, WPCPM_Mentor_Calls::META_END, true ) - (int) get_post_meta( $id, WPCPM_Mentor_Calls::META_START, true ); }, $planned ),
        array_unique( array_map( function ( $id ) { return array( (int) get_post_meta( $id, WPCPM_Mentor_Calls::META_MENTOR, true ), WPCPM_Mentor_Calls::capacity( $id ), get_post_meta( $id, WPCPM_Mentor_Calls::META_ZONE, true ), get_post( $id )->post_content, get_post( $id )->post_status ); }, $planned ), SORT_REGULAR ),
    ),
    array( 3, 3, $three['starts'], array( 3600, 3600, 3600 ), array( array( 20, 5, 'Europe/Riga', 'Release cycle', 'private' ) ) ) );

ck( 'and every one of them carries the first as its series',
    array_map( function ( $id ) { return WPCPM_Group_Sessions::series_of( $id ); }, $planned ),
    array( $planned[0], $planned[0], $planned[0] ) );

$lone = WPCPM_Group_Sessions::create_sessions( 20, array( $three['starts'][0] + 100 ), 60, 5, '', $riga );

ck( 'a session created alone carries no series',
    array( count( $lone ), WPCPM_Group_Sessions::series_of( $lone[0] ) ), array( 1, 0 ) );

echo "\n=== The diary read as spans (SESSIONS-4) ===\n";

// What the slot generator, planning and a change are tested against: the mentor's calls that run
// into a window, each with its start and its end, read as WordPress would query them.
$window = time() + 30 * DAY_IN_SECONDS;
$made   = array();

foreach ( array(
	'running into it' => array( 20, $window - 2 * HOUR_IN_SECONDS, $window + 1800, 'private' ),
	'ended before it' => array( 20, $window - 3 * HOUR_IN_SECONDS, $window - HOUR_IN_SECONDS, 'private' ),
	'inside it'       => array( 20, $window + HOUR_IN_SECONDS, $window + 2 * HOUR_IN_SECONDS, 'private' ),
	'after it'        => array( 20, $window + 5 * HOUR_IN_SECONDS, $window + 6 * HOUR_IN_SECONDS, 'private' ),
	'another mentor'  => array( 21, $window + HOUR_IN_SECONDS, $window + 2 * HOUR_IN_SECONDS, 'private' ),
	'canceled'        => array( 20, $window + HOUR_IN_SECONDS, $window + 2 * HOUR_IN_SECONDS, 'trash' ),
	'being moved'     => array( 20, $window + 3 * HOUR_IN_SECONDS, $window + 4 * HOUR_IN_SECONDS, 'private' ),
) as $which => $shape ) {
	$made[ $which ] = make_call();
	update_post_meta( $made[ $which ], WPCPM_Mentor_Calls::META_MENTOR, $shape[0] );
	update_post_meta( $made[ $which ], WPCPM_Mentor_Calls::META_START, $shape[1] );
	update_post_meta( $made[ $which ], WPCPM_Mentor_Calls::META_END, $shape[2] );
	$GLOBALS['posts'][ $made[ $which ] ]->post_status = $shape[3];
}

ck( 'the diary read answers the mentor\'s live calls that run into the window, one that started before it included, the one being moved left out',
    WPCPM_Mentor_Calls::taken_spans( 20, $window, $window + 4 * HOUR_IN_SECONDS, $made['being moved'] ),
    array(
        array( 'start' => $window - 2 * HOUR_IN_SECONDS, 'end' => $window + 1800 ),
        array( 'start' => $window + HOUR_IN_SECONDS, 'end' => $window + 2 * HOUR_IN_SECONDS ),
    ) );

ck( 'two stretches overlap when each starts before the other ends, and one that starts as the other ends does not',
    array(
        WPCPM_Mentor_Calls::overlaps( $window, $window + 1800, array( array( 'start' => $window - 600, 'end' => $window + 600 ) ) ),
        WPCPM_Mentor_Calls::overlaps( $window, $window + 1800, array( array( 'start' => $window + 1800, 'end' => $window + 3600 ) ) ),
        WPCPM_Mentor_Calls::overlaps( $window, $window + 1800, array( array( 'start' => $window - 1800, 'end' => $window ) ) ),
    ),
    array( true, false, false ) );

foreach ( $made as $call_id ) {
	wp_delete_post( $call_id, true );
}

echo "\n=== A series' heading (1.108.0) ===\n";

$utc = new DateTimeZone( 'UTC' );

ck( 'the heading counts the sessions and spans the first and last date on the viewer\'s clock',
    array(
        WPCPM_Group_Sessions::series_heading( array_map( 'get_post', $planned ), $utc ),
        WPCPM_Group_Sessions::series_heading( array( get_post( $planned[2] ) ), $utc ),
    ),
    array( '3 sessions, October 6, 2026 to October 20, 2026', '1 session, on October 20, 2026' ) );

echo "\n=== Join all: what a student may still take (1.108.0) ===\n";

$open = make_call( 2 );
$on   = make_call( 2 );
$fill = make_call( 2 );
WPCPM_Mentor_Calls::add_attendee( $on, 31, 'recSTUDENT0000001' );
WPCPM_Mentor_Calls::add_attendee( $fill, 32, 'recSTUDENT0000002' );
WPCPM_Mentor_Calls::add_attendee( $fill, 33, 'recSTUDENT0000003' );

$plan = WPCPM_Group_Sessions::joinable( array_map( 'get_post', array( $open, $on, $fill ) ), 31 );

ck( 'a session the student is on and a full one are passed over, counted apart; the open one is taken',
    array( array_map( function ( $p ) { return $p->ID; }, $plan['take'] ), $plan['on'], $plan['full'] ),
    array( array( $open ), 1, 1 ) );

ck( 'with nothing left to take, the plan says so',
    WPCPM_Group_Sessions::joinable( array_map( 'get_post', array( $on, $fill ) ), 31 ),
    array( 'take' => array(), 'full' => 1, 'on' => 1 ) );

// The upcoming query keeps a session for an hour after it starts, so one under way is still in
// the series a student presses Join all on. The single Join refuses it; so must this.
$started = make_call( 2 );
update_post_meta( $started, WPCPM_Mentor_Calls::META_START, time() - 600 );

$under_way = WPCPM_Group_Sessions::joinable( array_map( 'get_post', array( $open, $started ) ), 31 );

ck( 'a session that has already started is a place nobody can take, counted with the full ones',
    array( array_map( function ( $p ) { return $p->ID; }, $under_way['take'] ), $under_way['full'], $under_way['on'] ),
    array( array( $open ), 1, 0 ) );

// Join all reads its list before the lock and this under it, so a session canceled in between is
// still in the list it is handed (the deep check of 1.109.1, SESSIONS-5).
$canceled = make_call( 2 );
$GLOBALS['posts'][ $canceled ]->post_status = 'trash';

ck( 'a session canceled since the list was read is neither taken nor counted as full',
    WPCPM_Group_Sessions::joinable( array_map( 'get_post', array( $open, $canceled ) ), 31 ),
    array( 'take' => array( get_post( $open ) ), 'full' => 0, 'on' => 0 ) );

echo "\n=== A student moved to another mentor (SESSIONS-7) ===\n";

// The deep check of 1.109.1, SESSIONS-7: a student re-paired with another mentor stayed on the old
// mentor's sessions with no way off them, since their list held their new mentor's sessions alone,
// and the old mentor's note on any of those sessions was refused for everybody on it. Mia (20) and
// Noa (21) are mentors; Lee (34) was Mia's and is now Noa's, on both sides of the pairing.
$GLOBALS['umeta'][20][ WPCPM_Mentors_Sync::META_RECORD_ID ] = 'recMENTORMIAONEXX';
$GLOBALS['umeta'][21][ WPCPM_Mentors_Sync::META_RECORD_ID ] = 'recMENTORNOAONEXX';
$GLOBALS['umeta'][20][ WPCPM_Mentors_Sync::META_MENTEES ]   = array( array( 'record_id' => 'recSTUDENT0000001', 'name' => 'User 31' ) );
$GLOBALS['umeta'][21][ WPCPM_Mentors_Sync::META_MENTEES ]   = array( array( 'record_id' => 'recSTUDENT3400000', 'name' => 'User 34' ) );
$GLOBALS['umeta'][34][ WPCPM_Students_Sync::META_RECORD_ID ] = 'recSTUDENT3400000';
$GLOBALS['umeta'][34][ WPCPM_Students_Sync::META_MENTOR ]    = array( 'record_id' => 'recMENTORNOAONEXX', 'name' => 'User 21' );
$GLOBALS['roles'][20]                                        = array( WPCPM_Roles::ROLE_MENTOR );

$on_old    = make_call( 4 ); // Mia's, with Lee on it.
$not_on    = make_call( 4 ); // Mia's, without Lee.
$new_one   = make_call( 4 ); // Noa's.
$old_past  = make_call( 4 ); // Mia's, with Lee on it, two days ago.
update_post_meta( $new_one, WPCPM_Mentor_Calls::META_MENTOR, 21 );
update_post_meta( $new_one, WPCPM_Mentor_Calls::META_START, time() + 2 * DAY_IN_SECONDS );
update_post_meta( $old_past, WPCPM_Mentor_Calls::META_START, time() - 2 * DAY_IN_SECONDS );
WPCPM_Mentor_Calls::add_attendee( $on_old, 31, 'recSTUDENT0000001' );
WPCPM_Mentor_Calls::add_attendee( $on_old, 34, 'recSTUDENT3400000' );
WPCPM_Mentor_Calls::add_attendee( $old_past, 34, 'recSTUDENT3400000' );

ck( 'the re-paired student\'s list holds their new mentor\'s sessions and the old mentor\'s upcoming one they are on, and no other of the old mentor\'s',
    array_map( function ( $p ) { return $p->ID; }, WPCPM_Group_Sessions::for_student( 34 ) ),
    array( $on_old, $new_one ) );

// Mia writes the note after the session: Lee was on it, though he is no longer hers.
$GLOBALS['uid']  = 20;
$GLOBALS['caps'] = false;
$old_note        = WPCPM_Mentor_Notes::add_for_records( $on_old, 'Walked through the release.', WPCPM_Mentor_Calls::attendee_records( $on_old ) );

ck( 'the old mentor\'s note on her own session lands on everybody who was on it, the re-paired student included',
    array( is_wp_error( $old_note ) ? $old_note->get_error_code() : 'saved', is_wp_error( $old_note ) ? array() : get_post_meta( (int) $old_note, WPCPM_Mentor_Notes::META_STUDENT, false ) ),
    array( 'saved', array( 'recSTUDENT0000001', 'recSTUDENT3400000' ) ) );

// Attendance is what grants it, and only on the writer's own session.
$GLOBALS['uid']   = 21;
$GLOBALS['roles'][21] = array( WPCPM_Roles::ROLE_MENTOR );
$not_hers         = WPCPM_Mentor_Notes::add_for_records( $on_old, 'Not my session.', WPCPM_Mentor_Calls::attendee_records( $on_old ) );
$GLOBALS['uid']   = 20;
$stranger         = WPCPM_Mentor_Notes::add_for_records( $on_old, 'Somebody else.', array( 'recSTUDENT0000009' ) );

ck( 'another mentor may not note a session that is not theirs, nor the session\'s mentor a student who was not on it',
    array( is_wp_error( $not_hers ) ? $not_hers->get_error_code() : 'saved', is_wp_error( $stranger ) ? $stranger->get_error_code() : 'saved' ),
    array( 'wpcpm_note_denied', 'wpcpm_note_denied' ) );

echo "\n=== A refused plan, a refused booking and a note pressed twice (1.123.58) ===\n";

/*
 * The handlers themselves, run to their redirect: it throws here, so the request ends where it
 * would. The page is drawn on the next request as a fresh account holding the user meta the person
 * held, because the flash memoizes per request (bin/test-settings.php's `next_request()`).
 */
class WPCPM_Test_Sessions_Left extends Exception {}

function check_admin_referer( $a = -1, $q = '_wpnonce' ) { return true; }
function wp_die( $m = '', $c = 0 ) { throw new WPCPM_Test_Sessions_Left( 'died: ' . ( is_string( $m ) ? $m : '' ) ); }
function wp_safe_redirect( $url ) { throw new WPCPM_Test_Sessions_Left( (string) $url ); }
function wp_get_referer() { return ''; }
function wp_parse_url( $u, $c = -1 ) { return -1 === $c ? parse_url( (string) $u ) : parse_url( (string) $u, $c ); }
function wp_parse_str( $q, &$out ) { parse_str( (string) $q, $out ); }
function wp_unslash( $v ) { return is_array( $v ) ? array_map( 'wp_unslash', $v ) : stripslashes( (string) $v ); }
function add_query_arg( $k, $v = null, $url = '' ) {
	$pairs = is_array( $k ) ? $k : array( $k => $v );
	$url   = is_array( $k ) ? (string) $v : (string) $url;

	return array() === $pairs ? $url : $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $pairs );
}
function wp_timezone_string() { return 'UTC'; }
function wp_timezone() { return new DateTimeZone( 'UTC' ); }
function sanitize_html_class( $c ) { return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $c ); }
function esc_textarea( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function get_userdata( $id ) { return new WP_User( (int) $id, 'User ' . (int) $id ); }
function wpautop( $s ) { return '<p>' . $s . '</p>'; }
function wp_kses_post( $s ) { return $s; }
function wp_nonce_field( $a = -1, $n = '_wpnonce', $r = true, $echo = true ) {
	$field = sprintf( '<input type="hidden" name="%s" value="nonce" />', $n );

	if ( $echo ) {
		echo $field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Test double.
	}

	return $field;
}
function wp_enqueue_script() {} function wp_enqueue_style() {}

if ( ! class_exists( 'WPCPM_Students_Dashboard' ) ) {
	/** Where the bounce looks for the student's page: none here, so the mentor's is used. */
	class WPCPM_Students_Dashboard {
		const MODULE_COURSE = 'course';
		public static function page_url() { return ''; }
		public static function is_student( $user = null ) { return false; }
		public static function card_gate( $gate, $user = null ) { return self::is_student( $user ); }
	}
}

require_once __DIR__ . '/../includes/class-wpcpm-form-errors.php';
require_once __DIR__ . '/../includes/class-wpcpm-request.php';
require_once __DIR__ . '/../includes/class-wpcpm-typed-text.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-mentor-availability.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-mentor-days-away.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-call-calendar.php';

$GLOBALS['opts']['date_format'] = 'F j, Y';
$GLOBALS['opts']['time_format'] = 'H:i';

/**
 * Run a handler as somebody, with a post.
 *
 * @param int      $user    Who is signed in.
 * @param bool     $manager Whether they hold the manage capability.
 * @param array    $post    The posted fields, slashed as WordPress hands them over.
 * @param callable $handler The handler.
 * @return string Where it sent them.
 */
function press( $user, $manager, array $post, $handler ) {
	$GLOBALS['uid']  = $user;
	$GLOBALS['caps'] = $manager;
	$_POST           = $post;

	try {
		call_user_func( $handler );
	} catch ( WPCPM_Test_Sessions_Left $left ) {
		return $left->getMessage();
	}

	return '';
}

/**
 * The next request, as a fresh account holding what `$from` held.
 *
 * @param int      $from    Whose meta the request carries.
 * @param bool     $manager Whether the account holds the manage capability.
 * @param callable $run     What the request does.
 * @return mixed
 */
function next_page( $from, $manager, $run ) {
	static $next = 900;

	++$next;

	$GLOBALS['umeta'][ $next ] = isset( $GLOBALS['umeta'][ $from ] ) ? $GLOBALS['umeta'][ $from ] : array();
	$GLOBALS['uid']            = $next;
	$GLOBALS['caps']           = $manager;

	ob_start();
	$run();

	return (string) ob_get_clean();
}

// The planner. A mentor on UTC plans sixteen sessions: eight by the weekly rule, seven in the boxes
// and one more in the last box that lands on a call already in the diary.
$GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ] = array( 'timezone' => 'UTC' );

$first  = ( new DateTimeImmutable( 'today', new DateTimeZone( 'UTC' ) ) )->modify( '+10 days' );
$dates  = array();
$extras = array();

for ( $week = 8; $week < 16; ++$week ) {
	$extras[] = $first->modify( '+' . $week . ' weeks' )->format( 'Y-m-d' );
}

$clash_day = end( $extras );
$held_call = wp_insert_post( array( 'post_type' => WPCPM_Mentor_Calls::POST_TYPE, 'post_status' => 'private', 'post_title' => 'Held' ) );

update_post_meta( $held_call, WPCPM_Mentor_Calls::META_START, strtotime( $clash_day . ' 18:30:00 UTC' ) );
update_post_meta( $held_call, WPCPM_Mentor_Calls::META_END, strtotime( $clash_day . ' 19:00:00 UTC' ) );
update_post_meta( $held_call, WPCPM_Mentor_Calls::META_MENTOR, 20 );

$plan = array(
	'mentor'       => '20',
	'date'         => $first->format( 'Y-m-d' ),
	'repeat'       => 'week',
	'repeat_count' => '8',
	'more_dates'   => $extras,
	'time'         => '18:00',
	'minutes'      => '60',
	'capacity'     => '7',
	'topic'        => 'Release cycle, \\"the freeze\\" and C:\\\\notes',
);

$GLOBALS['roles'][20] = array( WPCPM_Roles::ROLE_MENTOR );

$before = count( $GLOBALS['posts'] );
$went   = press( 20, false, $plan, array( 'WPCPM_Group_Sessions', 'handle_create' ) );
$page   = next_page( 20, true, static function () { WPCPM_Group_Sessions::render_mentor_planner( new WP_User( 20, 'Mia' ) ); } );
$named  = wp_date( 'F j, Y', strtotime( $clash_day . ' 12:00:00 UTC' ) );

$every_extra = array();

foreach ( $extras as $i => $extra ) {
	$every_extra[] = 1 === preg_match( '/<input type="date" id="wpcpm-session-more-' . ( $i + 2 ) . '" name="more_dates\[\]" value="' . $extra . '"/', $page );
}

ck( 'a clash on one of sixteen dates keeps the planner open with every field and every extra date, and marks the date that clashed',
	array(
		count( $GLOBALS['posts'] ) - $before,
		1 === preg_match( '/<details class="wpcpm-sessions__new" open>/', $page ),
		false !== strpos( $page, 'name="date" value="' . $first->format( 'Y-m-d' ) . '"' ),
		false !== strpos( $page, '<option value="week" selected="selected">' ),
		false !== strpos( $page, 'name="repeat_count" min="2" max="16" step="1" aria-describedby="wpcpm-sessions-repeat-hint" data-wpcpm-needs="repeat" value="8"' ),
		array_values( array_unique( $every_extra ) ),
		false !== strpos( $page, 'name="time" value="18:00"' ),
		false !== strpos( $page, 'name="minutes" value="60"' ),
		false !== strpos( $page, 'name="capacity" value="7"' ),
		false !== strpos( $page, '>Release cycle, &quot;the freeze&quot; and C:\\notes</textarea>' ),
		1 === preg_match( '/<input type="date" id="wpcpm-session-more-9" name="more_dates\[\]" value="' . $clash_day . '"[^>]* aria-invalid="true" aria-describedby="wpcpm-session-more-9-problem/', $page ),
		false !== strpos( $page, '<p class="wpcpm-field__problem" id="wpcpm-session-more-9-problem">' . $named . ' clashes with a session you already have. Choose another date or time.</p>' ),
	),
	array( 0, true, true, true, true, array( true ), true, true, true, true, true, true ) );

// A date in the past, alone: the first box carries it.
$past     = ( new DateTimeImmutable( 'today', new DateTimeZone( 'UTC' ) ) )->modify( '-3 days' )->format( 'Y-m-d' );
$went     = press( 20, false, array( 'mentor' => '20', 'date' => $past, 'time' => '09:00', 'minutes' => '45', 'capacity' => '4', 'topic' => 'Old' ), array( 'WPCPM_Group_Sessions', 'handle_create' ) );
$page     = next_page( 20, true, static function () { WPCPM_Group_Sessions::render_mentor_planner( new WP_User( 20, 'Mia' ) ); } );
$past_day = wp_date( 'F j, Y', strtotime( $past . ' 12:00:00 UTC' ) );

ck( 'a date in the past is the first box\'s own problem, named, and the rest of the form is as typed',
	array(
		1 === preg_match( '/<input type="date" id="wpcpm-session-date" name="date" value="' . $past . '"[^>]* aria-invalid="true"/', $page ),
		false !== strpos( $page, $past_day . ' is in the past. Choose a date from today on.' ),
		false !== strpos( $page, 'name="minutes" value="45"' ),
		false !== strpos( $page, '>Old</textarea>' ),
	),
	array( true, true, true, true ) );

// An extra box holding something that is not a date.
$went = press( 20, false, array( 'mentor' => '20', 'date' => $first->format( 'Y-m-d' ), 'more_dates' => array( '', 'next Tuesday' ), 'time' => '09:00', 'minutes' => '45', 'capacity' => '4', 'topic' => '' ), array( 'WPCPM_Group_Sessions', 'handle_create' ) );
$page = next_page( 20, true, static function () { WPCPM_Group_Sessions::render_mentor_planner( new WP_User( 20, 'Mia' ) ); } );

ck( 'an extra date that cannot be read is named as typed, at its own box',
	array(
		1 === preg_match( '/<input type="date" id="wpcpm-session-more-3" name="more_dates\[\]" value="next Tuesday"[^>]* aria-invalid="true"/', $page ),
		false !== strpos( $page, 'next Tuesday is not a date. Write it as YYYY-MM-DD.' ),
	),
	array( true, true ) );

unset( $GLOBALS['umeta'][20][ WPCPM_Flash::META ] );
$page = next_page( 20, true, static function () { WPCPM_Group_Sessions::render_mentor_planner( new WP_User( 20, 'Mia' ) ); } );

ck( 'and a planner drawn with nothing refused is closed and empty, as before',
	array( 1 === preg_match( '/<details class="wpcpm-sessions__new">/', $page ), strpos( $page, 'aria-invalid' ), strpos( $page, 'name="date" value=' ) ),
	array( true, false, false ) );

// A booking whose slot went while the student was typing. Student 50 has mentor 60, who keeps
// hours on Mondays; the start pressed is one the calendar no longer offers.
$GLOBALS['umeta'][50][ WPCPM_Students_Sync::META_RECORD_ID ] = 'recSTUDENT5000000';
$GLOBALS['umeta'][50][ WPCPM_Students_Sync::META_MENTOR ]    = array( 'record_id' => 'recMENTOR6000000A' );
$GLOBALS['umeta'][60][ WPCPM_Mentors_Sync::META_RECORD_ID ]  = 'recMENTOR6000000A';
$GLOBALS['umeta'][60][ WPCPM_Mentor_Availability::META ]     = array( 'timezone' => 'UTC', 'weekly' => array( 1 => array( array( 'start' => '09:00', 'end' => '12:00' ) ) ) );

$gone_start = strtotime( $first->format( 'Y-m-d' ) . ' 03:17:00 UTC' );
$went       = press( 50, false, array( 'start' => (string) $gone_start, 'topic' => 'My plugin\\\'s review, and \\"why\\"' ), array( 'WPCPM_Mentor_Calls', 'handle_book' ) );

$render_day = new ReflectionMethod( 'WPCPM_Call_Calendar', 'render_day' );

if ( PHP_VERSION_ID < 80100 ) {
	$render_day->setAccessible( true );
}

$day  = $first->format( 'Y-m-d' );
$page = next_page(
	50,
	false,
	static function () use ( $render_day, $day ) {
		$render_day->invoke( null, array( $day => array( array( 'start' => strtotime( $day . ' 09:00:00 UTC' ), 'end' => strtotime( $day . ' 09:30:00 UTC' ) ) ) ), $day, new DateTimeZone( 'UTC' ), new WP_User( 50, 'Sam' ), false );
	}
);

ck( 'a booking refused as taken keeps the topic',
	array(
		$GLOBALS['umeta'][50][ WPCPM_Flash::META ]['call'] ?? '',
		false !== strpos( $page, 'name="topic" rows="2" maxlength="' . WPCPM_Mentor_Calls::MAX_TOPIC . '" placeholder="Anything you would like your mentor to prepare.">My plugin&#039;s review, and &quot;why&quot;</textarea>' ),
	),
	array( 'taken', true ) );

// The note form and its delete form.
$GLOBALS['uid']  = 20;
$GLOBALS['caps'] = true;

$render_form = new ReflectionMethod( 'WPCPM_Mentor_Notes', 'render_form' );
$render_note = new ReflectionMethod( 'WPCPM_Mentor_Notes', 'render_note' );

if ( PHP_VERSION_ID < 80100 ) {
	$render_form->setAccessible( true );
	$render_note->setAccessible( true );
}

ob_start();
$render_form->invoke( null, 'recSTUDENT0000001', 'Ana', 20 );
$note_form = (string) ob_get_clean();
ob_start();
$render_note->invoke( null, get_post( (int) $note ), 20 );
$note_row = (string) ob_get_clean();

ck( 'the note form and its delete form are guarded with their busy words',
	array(
		1 === preg_match( '/<form class="wpcpm-notes__form" [^>]*data-wpcpm-once data-wpcpm-busy="Saving the note">/', $note_form ),
		1 === preg_match( '/<form class="wpcpm-note__delete" [^>]*data-wpcpm-once data-wpcpm-busy="Deleting the note">/', $note_row ),
	),
	array( true, true ) );

/** How many notes there are on a student. */
function notes_on( $record ) {
	return count(
		array_filter(
			$GLOBALS['posts'],
			static function ( $post ) use ( $record ) {
				return WPCPM_Mentor_Notes::POST_TYPE === $post->post_type && in_array( $record, (array) get_post_meta( $post->ID, WPCPM_Mentor_Notes::META_STUDENT, false ), true );
			}
		)
	);
}

$note_post = array( 'student' => 'recSTUDENT0000077', 'student_name' => 'Ana', 'mentor' => '20', 'note' => 'We talked about the \\"release\\".' );
$one_went  = press( 20, true, $note_post, array( 'WPCPM_Mentor_Notes', 'handle_add' ) );
$one_said  = $GLOBALS['umeta'][20][ WPCPM_Flash::META ]['note'] ?? '';
$two_went  = press( 20, true, $note_post, array( 'WPCPM_Mentor_Notes', 'handle_add' ) );
$two_said  = $GLOBALS['umeta'][20][ WPCPM_Flash::META ]['note'] ?? '';

ck( 'the same note by the same mentor for the same student within a minute is filed once',
	array( notes_on( 'recSTUDENT0000077' ), $one_said, $two_said, $one_went === $two_went ),
	array( 1, 'saved', 'saved', true ) );

foreach ( $GLOBALS['posts'] as $post ) {
	if ( WPCPM_Mentor_Notes::POST_TYPE === $post->post_type && in_array( 'recSTUDENT0000077', (array) get_post_meta( $post->ID, WPCPM_Mentor_Notes::META_STUDENT, false ), true ) ) {
		$post->post_date_gmt = gmdate( 'Y-m-d H:i:s', time() - WPCPM_Mentor_Notes::DUPLICATE_WINDOW - 1 );
	}
}

press( 20, true, $note_post, array( 'WPCPM_Mentor_Notes', 'handle_add' ) );

ck( 'and a minute and a second later it is filed again', notes_on( 'recSTUDENT0000077' ), 2 );

press( 20, true, array( 'note' => 'Different words.' ) + $note_post, array( 'WPCPM_Mentor_Notes', 'handle_add' ) );

ck( 'while other words a moment later are a note of their own', notes_on( 'recSTUDENT0000077' ), 3 );

// A mentor has no `unfiltered_html`, so core stores "Q&A" as "Q&amp;A": the second press is still
// the same note, and a text area's CR LF reads as the LF it was stored with.
$GLOBALS['kses_insert'] = true;
$kses_post              = array( 'student' => 'recSTUDENT0000078', 'student_name' => 'Ana', 'mentor' => '20', 'note' => "Q&A went well -> next week.\r\nThen the docs." );

press( 20, true, $kses_post, array( 'WPCPM_Mentor_Notes', 'handle_add' ) );
$kses_stored = '';

foreach ( $GLOBALS['posts'] as $post ) {
	if ( WPCPM_Mentor_Notes::POST_TYPE === $post->post_type && in_array( 'recSTUDENT0000078', (array) get_post_meta( $post->ID, WPCPM_Mentor_Notes::META_STUDENT, false ), true ) ) {
		$kses_stored = $post->post_content;
	}
}

unset( $GLOBALS['umeta'][20][ WPCPM_Flash::META ] );
press( 20, true, $kses_post, array( 'WPCPM_Mentor_Notes', 'handle_add' ) );
$GLOBALS['kses_insert'] = false;

ck( 'a note core stored through kses is still the same note on the second press: one filed, and the second answers saved',
	array( false !== strpos( $kses_stored, 'Q&amp;A' ), notes_on( 'recSTUDENT0000078' ), $GLOBALS['umeta'][20][ WPCPM_Flash::META ]['note'] ?? '' ),
	array( true, 1, 'saved' ) );

// 1.123.99 (WordPress/WPCredits issue 309: a mentor looked for the place to add a group session's meeting link). The
// planning form says where the link comes from, in one line over its first field, across the form's whole width: with a
// link set, that it is the one in Where we meet; with none, that none is set and where to add it. The topic stays the
// form's second-to-last child, which is what gives it the whole width.
if ( ! function_exists( 'esc_url_raw' ) ) {
	/** The suite set no meeting link before this: core's cleaner, standing in. */
	function esc_url_raw( $url, $protocols = null ) { return 1 === preg_match( '#^https?://#', (string) $url ) ? (string) $url : ''; }
}

$link_kept = $GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ] ?? null;
$GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ] = array_merge( WPCPM_Mentor_Availability::get( 20 ), array( 'meeting_url' => 'https://meet.example.org/mia' ) );
$link_set  = next_page( 20, true, static function () { WPCPM_Group_Sessions::render_mentor_planner( new WP_User( 20, 'Mia' ) ); } );
$GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ] = array_merge( WPCPM_Mentor_Availability::get( 20 ), array( 'meeting_url' => '' ) );
$link_none = next_page( 20, true, static function () { WPCPM_Group_Sessions::render_mentor_planner( new WP_User( 20, 'Mia' ) ); } );

if ( null === $link_kept ) {
	unset( $GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ] );
} else {
	$GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ] = $link_kept;
}

$link_line = static function ( $html ) {
	return 1 === preg_match( '#<p class="wpcpm-field__hint wpcpm-sessions__link">([^<]*)</p><p class="wpcpm-field"><label for="wpcpm-session-date">#', $html, $m ) ? html_entity_decode( $m[1], ENT_QUOTES ) : null;
};

ck( 'the planning form says where the call\'s link comes from, over its first field: with a link set, and with none',
	array( $link_line( $link_set ), $link_line( $link_none ) ),
	array(
		'The link to the call is the one in Where we meet, under Your availability for calls. A session has no link of its own.',
		'You have not set a meeting link yet. Add one in Where we meet, under Your availability for calls, so the students who join get it. A session has no link of its own.',
	) );
ck( 'the link itself is not printed in the form, and the topic is still the form\'s second-to-last child',
	array( false !== strpos( $link_set, 'meet.example.org' ), 1 === preg_match( '#<span class="wpcpm-field__hint">[^<]*</span></p><p class="wpcpm-sessions__submit">#', $link_set ) ),
	array( false, true ) );
$link_css = (string) file_get_contents( dirname( __DIR__ ) . '/assets/css/calendar.css' );
ck( 'the line takes the form\'s whole width and no margin of its own', preg_match( '/\.wpcpm-sessions__form \.wpcpm-sessions__link\s*\{\s*grid-column:\s*1 \/ -1;\s*margin:\s*0;\s*\}/', $link_css ), 1 );

// A hint is quieter by its ink, never by `opacity`: opacity fades everything inside the hint, and that put the link
// in a hint of the public forms at 3.28:1 on white where WCAG 1.4.3 asks 4.5:1 (application.css, 1.123.113). No
// hint this sheet dresses holds a link, and the rule is the forms' all the same, so one that gains a link is not
// faded with it. The ink is dashboard.css's `--wpcpm-ink-muted`: this sheet loads after that one, and the pages it
// dresses draw their forms inside the dashboard root, which declares the token and its fallback.
$ink_css = (string) file_get_contents( dirname( __DIR__ ) . '/assets/css/dashboard.css' );
ck( 'a hint is muted by its ink, as on the public forms, and no rule of the sheet fades one', array(
	1 === preg_match( '#\n\.wpcpm-field__hint \{[^}]*\n\tcolor: var\( --wpcpm-ink-muted \);#', $link_css ),
	preg_match( '#\.wpcpm-field__hint[^{}]*\{[^}]*opacity#', $link_css ),
	1 === preg_match( '#\n\.wpcpm-dashboard \{[^}]*\n\t--wpcpm-ink-muted: color-mix\( in srgb, currentColor 65%, transparent \);#', $ink_css ),
	1 === preg_match( '#@supports not [^{]*\{\s*\.wpcpm-dashboard \{[^}]*\n\t\t--wpcpm-ink-muted: inherit;#', $ink_css ),
), array( true, 0, true, true ) );

echo "\n=== An enrollment made on the site ===\n";

// A student enrolled on the site holds a key of the site's own, `enr` and 14, where an Airtable student holds a
// Students record ID; a mentor's key, `mnt` and 14, is no student's. Kai (70) is on Ola's (71) list by such a key,
// and Ivy (72) by a record ID.
$GLOBALS['umeta'][70][ WPCPM_Students_Sync::META_RECORD_ID ] = 'enrSITE0000000001';
$GLOBALS['umeta'][73][ WPCPM_Students_Sync::META_RECORD_ID ] = '  recSTU00000000010  ';
$GLOBALS['umeta'][74][ WPCPM_Students_Sync::META_RECORD_ID ] = 'mntSITE0000000001';

ck( 'the student record of an account stamped with an enrollment key is that key', WPCPM_Mentor_Calls::student_record( 70 ), 'enrSITE0000000001' );
ck( 'of one stamped with a padded record ID, the record ID unpadded, as before', WPCPM_Mentor_Calls::student_record( 73 ), 'recSTU00000000010' );
ck( 'of one stamped with a mentor key, nothing', WPCPM_Mentor_Calls::student_record( 74 ), '' );

$site_call = make_call( 3 );
$mnt_call  = make_call( 3 );
WPCPM_Mentor_Calls::add_attendee( $site_call, 70, 'enrSITE0000000001' );
add_post_meta( $mnt_call, WPCPM_Mentor_Calls::META_RECORD, 'mntSITE0000000001' );

ck( 'a student joins a session by an enrollment key as by a record ID', WPCPM_Mentor_Calls::attendee_records( $site_call ), array( 'enrSITE0000000001' ) );
ck( 'the calls about an enrollment key are found by it', array_map( function ( $p ) { return $p->ID; }, WPCPM_Mentor_Calls::for_record( 'enrSITE0000000001' ) ), array( $site_call ) );
ck( 'and none are asked for under a mentor key', WPCPM_Mentor_Calls::for_record( 'mntSITE0000000001' ), array() );

// The settled pairing holds no key test of its own: a student on their mentor's list by an enrollment key is
// settled with that mentor as one by a record ID is.
$GLOBALS['umeta'][71][ WPCPM_Mentors_Sync::META_RECORD_ID ] = 'recMENTOROLA0000A';
$GLOBALS['umeta'][71][ WPCPM_Mentors_Sync::META_MENTEES ]   = array(
	array( 'record_id' => 'enrSITE0000000001', 'name' => 'User 70' ),
	array( 'record_id' => 'recSTUDENT7200000', 'name' => 'User 72' ),
);
$GLOBALS['umeta'][70][ WPCPM_Students_Sync::META_MENTOR ]    = array( 'record_id' => 'recMENTOROLA0000A', 'name' => 'User 71' );
$GLOBALS['umeta'][72][ WPCPM_Students_Sync::META_RECORD_ID ] = 'recSTUDENT7200000';
$GLOBALS['umeta'][72][ WPCPM_Students_Sync::META_MENTOR ]    = array( 'record_id' => 'recMENTOROLA0000A', 'name' => 'User 71' );

$settled = new ReflectionMethod( 'WPCPM_Group_Sessions', 'settled_mentor' );

if ( PHP_VERSION_ID < 80100 ) {
	$settled->setAccessible( true );
}

ck( 'a student on an enrollment key and one on a record ID are both settled with their mentor',
	array( $settled->invoke( null, 70, WPCPM_Mentor_Calls::student_record( 70 ) ), $settled->invoke( null, 72, WPCPM_Mentor_Calls::student_record( 72 ) ) ),
	array( 71, 71 ) );

echo "\n=== A booking and a join under the student's record's lock (fix 6) ===\n";

// The enrollments' store as far as the calls' writers ask it: `with_key()` runs the writes under the record's lock, or
// refuses them as the store does, for a record being erased, one erased, or one whose lock another request holds.
// This suite loads no store, so the double stands in for it from here on; the store's own refusals and its lock are
// checked in bin/test-people-privacy.php.
if ( ! class_exists( 'WPCPM_Enrollments', false ) ) {
	class WPCPM_Enrollments {
		/** @var array Record key => 'erasing', 'erased' or 'held'; a key not here is a record that carries no mark. */
		public static $state = array();

		/** @var bool Whether the work is running under the record's lock. */
		public static $held = false;

		/** @var string[] The keys the writers asked for, in order. */
		public static $asked = array();

		public static function with_key( $key, callable $work ) {
			self::$asked[] = $key;
			$state         = isset( self::$state[ $key ] ) ? self::$state[ $key ] : '';

			if ( 'held' === $state ) {
				return new WP_Error( 'wpcpm_person_locked', 'Somebody else is changing this person right now. Try again in a moment.' );
			}

			if ( 'erasing' === $state ) {
				return new WP_Error( 'wpcpm_enr_erasing', 'This record is being erased. Run the erasure again in Tools > Erase Personal Data to finish it.' );
			}

			if ( 'erased' === $state ) {
				return new WP_Error( 'wpcpm_enr_erased', 'This enrollment was erased at the person\'s request: what was erased is not written again.' );
			}

			self::$held = true;

			try {
				return $work( null );
			} finally {
				self::$held = false;
			}
		}

		public static function find_by_key( $key, $with_removed = false ) {
			return 0;
		}
	}
}

if ( ! function_exists( 'wp_cache_delete' ) ) {
	/** The join reads a session again under the booking lock, past the object cache: this suite keeps none. */
	function wp_cache_delete( $key, $group = '' ) {
		return true;
	}
}

// Each write of a student's record to a call, and whether the record's lock was held for it.
$GLOBALS['fix6_record_writes'] = array();
$GLOBALS['meta_written']       = static function ( $id, $key ) {
	if ( WPCPM_Mentor_Calls::META_RECORD === $key || WPCPM_Mentor_Calls::META_STUDENT === $key ) {
		$GLOBALS['fix6_record_writes'][] = WPCPM_Enrollments::$held;
	}

	if ( isset( $GLOBALS['fix6_after_add'] ) && is_callable( $GLOBALS['fix6_after_add'] ) ) {
		call_user_func( $GLOBALS['fix6_after_add'], $id, $key );
	}
};

$fix6_erasing = 'This record is being erased. Run the erasure again in Tools > Erase Personal Data to finish it.';
$fix6_record  = WPCPM_Mentor_Calls::student_record( 50 );
$fix6_slots   = WPCPM_Mentor_Availability::slots( 60 );
$fix6_flash   = static function () {
	$flash = $GLOBALS['umeta'][50][ WPCPM_Flash::META ]['call'] ?? '';
	unset( $GLOBALS['umeta'][50][ WPCPM_Flash::META ] );

	return $flash;
};
$fix6_calls   = static function () {
	$ids = array();

	foreach ( $GLOBALS['posts'] as $id => $post ) {
		if ( WPCPM_Mentor_Calls::POST_TYPE === $post->post_type && (int) get_post_meta( $id, WPCPM_Mentor_Calls::META_MENTOR, true ) === 60 ) {
			$ids[] = (int) $id;
		}
	}

	return $ids;
};

ck( 'the fixture: mentor 60 offers a slot, and student 50 has a record', array( array() !== $fix6_slots, $fix6_record ), array( true, 'recSTUDENT5000000' ) );

foreach ( array( 'erasing', 'erased', 'held', '' ) as $fix6_case ) {
	WPCPM_Enrollments::$state = array( $fix6_record => $fix6_case );
	WPCPM_Enrollments::$asked     = array();
	$GLOBALS['fix6_record_writes'] = array();
	$fix6_before                   = $fix6_calls();
	$went                     = press( 50, false, array( 'start' => (string) $fix6_slots[0]['start'], 'topic' => 'Fix six topic' ), array( 'WPCPM_Mentor_Calls', 'handle_book' ) );
	$fix6_made                = array_values( array_diff( $fix6_calls(), $fix6_before ) );
	$fix6_kept                = false !== strpos( wp_json_encode( $GLOBALS['umeta'][50] ?? array() ), 'Fix six topic' );
	$fix6_said                = $fix6_flash();
	$fix6_lock                = get_option( 'wpcpm_call_lock_60', false );

	if ( 'erasing' === $fix6_case ) {
		ck( 'handle_book(), a record being erased: no call is written, the student is told with the one sentence, and the booking lock is let go',
			array( $fix6_said, WPCPM_Mentor_Calls::message( $fix6_said ), $fix6_made, $fix6_lock, WPCPM_Enrollments::$asked ),
			array( 'erasing', array( 'error', $fix6_erasing ), array(), false, array( $fix6_record ) ) );
	} elseif ( 'erased' === $fix6_case ) {
		ck( 'handle_book(), an erased record: no call is written, refused as a student who cannot book ("blocked"), the booking lock let go',
			array( $fix6_said, $fix6_made, $fix6_lock ),
			array( 'blocked', array(), false ) );
	} elseif ( 'held' === $fix6_case ) {
		ck( 'handle_book(), the record\'s lock held by another request: no call is written, told "busy", the topic kept, the booking lock let go',
			array( $fix6_said, $fix6_made, $fix6_lock, $fix6_kept ),
			array( 'busy', array(), false, true ) );
	} else {
		ck( 'handle_book(), a record that carries no mark: the call is booked, its rows written while the record\'s lock is held',
			array( $fix6_said, count( $fix6_made ), get_post_meta( $fix6_made[0] ?? 0, WPCPM_Mentor_Calls::META_RECORD, true ), array_values( array_unique( $GLOBALS['fix6_record_writes'] ) ), $fix6_lock ),
			array( 'booked', 1, $fix6_record, array( true ), false ) );
	}
}

foreach ( $fix6_calls() as $fix6_id ) {
	wp_delete_post( $fix6_id, true );
}

echo "\n=== A booking is found before it holds anything (eraser fix 7b) ===\n";

// The call is made with no topic and a title that names nobody, and the rows an erasure finds a call by, the student's
// record and account, are written next, each checked; only then the topic and the title, then the rest. A request
// stopped at any write leaves a call that holds no topic and no name, or one an erasure finds; a row or the words
// refused is a call not saved, the post deleted.
class WPCPM_Test_Fix7_Stop extends Exception {}

$fix7_all   = static function () {
	return array_keys( array_filter( $GLOBALS['posts'], static function ( $post ) { return WPCPM_Mentor_Calls::POST_TYPE === $post->post_type; } ) );
};
$fix7_seen  = 0;
$fix7_at    = 0;
$fix7_count = static function () use ( &$fix7_seen, &$fix7_at ) {
	if ( ++$fix7_seen === $fix7_at ) {
		throw new WPCPM_Test_Fix7_Stop( 'The request stopped.' );
	}
};
$GLOBALS['fix6_after_add'] = $fix7_count;
$GLOBALS['post_updating']  = $fix7_count;
WPCPM_Enrollments::$state  = array();
$fix7_cuts                 = array();
$fix7_first                = null;

for ( $fix7_n = 1; $fix7_n <= 8; $fix7_n++ ) {
	$fix7_before = $fix7_all();
	$fix7_seen   = 0;
	$fix7_at     = $fix7_n;

	try {
		press( 50, false, array( 'start' => (string) $fix6_slots[0]['start'], 'topic' => 'Fix seven topic' ), array( 'WPCPM_Mentor_Calls', 'handle_book' ) );
	} catch ( WPCPM_Test_Fix7_Stop $e ) {
		// As the lock's time running out would, for a request stopped while it held the booking lock.
		delete_option( 'wpcpm_call_lock_60' );
	}

	$fix7_at = 0;
	$fix6_flash();

	foreach ( array_diff( $fix7_all(), $fix7_before ) as $fix7_id ) {
		$fix7_post = $GLOBALS['posts'][ $fix7_id ];
		$fix7_holds = '' !== $fix7_post->post_content || '' !== $fix7_post->post_title;
		$fix7_found = $fix6_record === get_post_meta( $fix7_id, WPCPM_Mentor_Calls::META_RECORD, true ) && 50 === (int) get_post_meta( $fix7_id, WPCPM_Mentor_Calls::META_STUDENT, true );

		if ( 1 === $fix7_n ) {
			$fix7_first = array( $fix7_post->post_content, $fix7_post->post_title, $GLOBALS['pmeta'][ $fix7_id ] ?? array() );
		}

		$fix7_cuts[ $fix7_n ] = ! $fix7_holds || $fix7_found;
		wp_delete_post( $fix7_id, true );
	}
}

$GLOBALS['fix6_after_add'] = null;
$GLOBALS['post_updating']  = null;

ck( 'handle_book(), stopped right after the call is made: the post holds no topic and no title, and no row yet',
	$fix7_first, array( '', '', array() ) );
ck( 'handle_book(), stopped at each of its writes in turn: what is left holds no topic and no name, or an erasure finds it by the student\'s record and account',
	$fix7_cuts, array_fill( 1, 8, true ) );

$fix7_refused = array();

foreach ( array( 'the record\'s row' => WPCPM_Mentor_Calls::META_RECORD, 'the account\'s row' => WPCPM_Mentor_Calls::META_STUDENT, 'the topic and the title' => '' ) as $fix7_what => $fix7_meta ) {
	$fix7_before = $fix7_all();

	if ( '' === $fix7_meta ) {
		$GLOBALS['update_refuse'] = true;
	} else {
		$GLOBALS['meta_refuse'] = $fix7_meta;
	}

	press( 50, false, array( 'start' => (string) $fix6_slots[0]['start'], 'topic' => 'Fix seven topic' ), array( 'WPCPM_Mentor_Calls', 'handle_book' ) );
	$fix7_left = array_values( array_diff( $fix7_all(), $fix7_before ) );
	$fix7_said = $fix6_flash();
	$fix7_refused[ $fix7_what ] = array( $fix7_said, WPCPM_Mentor_Calls::message( $fix7_said ), $fix7_left, get_option( 'wpcpm_call_lock_60', false ), empty( $GLOBALS['update_refuse'] ) && ! isset( $GLOBALS['meta_refuse'] ) );
	$GLOBALS['update_refuse']   = false;
	$GLOBALS['meta_refuse']     = null;

	foreach ( $fix7_left as $fix7_id ) {
		wp_delete_post( $fix7_id, true );
	}
}

$fix7_not_saved = array( 'error', array( 'error', 'That call could not be saved.' ), array(), false, true );
ck( 'handle_book(), the record\'s row, the account\'s row or the topic and the title refused: the call is not saved, the student is told so, no call is left, the booking lock let go',
	$fix7_refused, array( 'the record\'s row' => $fix7_not_saved, 'the account\'s row' => $fix7_not_saved, 'the topic and the title' => $fix7_not_saved ) );

$fix7_before = $fix7_all();
press( 50, false, array( 'start' => (string) $fix6_slots[0]['start'], 'topic' => 'Fix seven topic' ), array( 'WPCPM_Mentor_Calls', 'handle_book' ) );
$fix7_made = array_values( array_diff( $fix7_all(), $fix7_before ) );
$fix7_call = isset( $fix7_made[0] ) ? $GLOBALS['posts'][ $fix7_made[0] ] : null;
ck( 'handle_book(), nothing refused: booked, the topic and the "Call with" title written on the call that holds the record, the account, the time and the mentor',
	array( $fix6_flash(), count( $fix7_made ), $fix7_call ? $fix7_call->post_content : null, $fix7_call ? 0 === strpos( $fix7_call->post_title, 'Call with ' ) : null, $fix7_call ? array( get_post_meta( $fix7_call->ID, WPCPM_Mentor_Calls::META_RECORD, true ), (int) get_post_meta( $fix7_call->ID, WPCPM_Mentor_Calls::META_STUDENT, true ), (int) get_post_meta( $fix7_call->ID, WPCPM_Mentor_Calls::META_START, true ), (int) get_post_meta( $fix7_call->ID, WPCPM_Mentor_Calls::META_MENTOR, true ) ) : null ),
	array( 'booked', 1, 'Fix seven topic', true, array( $fix6_record, 50, (int) $fix6_slots[0]['start'], 60 ) ) );

foreach ( $fix7_made as $fix7_id ) {
	wp_delete_post( $fix7_id, true );
}

// A session of mentor 60, and a series of three of them.
$fix6_session = function ( $days, $series = 0 ) {
	$id = wp_insert_post( array( 'post_type' => WPCPM_Mentor_Calls::POST_TYPE, 'post_status' => 'private', 'post_title' => 'Fix six session' ) );

	update_post_meta( $id, WPCPM_Mentor_Calls::META_START, time() + $days * DAY_IN_SECONDS );
	update_post_meta( $id, WPCPM_Mentor_Calls::META_END, time() + $days * DAY_IN_SECONDS + 3600 );
	update_post_meta( $id, WPCPM_Mentor_Calls::META_MENTOR, 60 );
	update_post_meta( $id, WPCPM_Mentor_Calls::META_CAPACITY, 5 );

	if ( $series > 0 ) {
		update_post_meta( $id, WPCPM_Group_Sessions::META_SERIES, $series );
	}

	return $id;
};

foreach ( array( 'erasing', 'erased', 'held', '' ) as $fix6_case ) {
	WPCPM_Enrollments::$state = array( $fix6_record => $fix6_case );
	$fix6_join                = $fix6_session( 4 );
	$GLOBALS['fix6_record_writes'] = array();
	$went                     = press( 50, false, array( 'session' => (string) $fix6_join ), array( 'WPCPM_Group_Sessions', 'handle_join' ) );
	$fix6_said                = $fix6_flash();
	$fix6_on                  = array( WPCPM_Mentor_Calls::attendees( $fix6_join ), WPCPM_Mentor_Calls::attendee_records( $fix6_join ) );
	$fix6_lock                = get_option( 'wpcpm_call_lock_60', false );

	if ( 'erasing' === $fix6_case ) {
		ck( 'handle_join(), a record being erased: not put on the session, told with the one sentence, no attendance row, the booking lock let go',
			array( $fix6_said, $fix6_on, $fix6_lock ), array( 'erasing', array( array(), array() ), false ) );
	} elseif ( 'erased' === $fix6_case ) {
		ck( 'handle_join(), an erased record: not put on the session, told "blocked", as the join tells a student who cannot book',
			array( $fix6_said, $fix6_on, $fix6_lock ), array( 'blocked', array( array(), array() ), false ) );
	} elseif ( 'held' === $fix6_case ) {
		ck( 'handle_join(), the record\'s lock held by another request: not put on the session, told "busy"',
			array( $fix6_said, $fix6_on, $fix6_lock ), array( 'busy', array( array(), array() ), false ) );
	} else {
		ck( 'handle_join(), a record that carries no mark: put on the session as before, its rows written while the record\'s lock is held',
			array( $fix6_said, $fix6_on, array_values( array_unique( $GLOBALS['fix6_record_writes'] ) ), $fix6_lock ), array( 'session-joined', array( array( 50 ), array( $fix6_record ) ), array( true ), false ) );
	}
}

// A series of three: the record is marked once the first session is taken. The first stands, the press stops there,
// and the student is told why.
$fix6_s1 = $fix6_session( 30 );
update_post_meta( $fix6_s1, WPCPM_Group_Sessions::META_SERIES, $fix6_s1 );
$fix6_s2 = $fix6_session( 37, $fix6_s1 );
$fix6_s3 = $fix6_session( 44, $fix6_s1 );
WPCPM_Enrollments::$state = array();
$fix6_sweep_on            = static function ( $id, $key ) use ( $fix6_s1, $fix6_record ) {
	if ( (int) $id === $fix6_s1 && WPCPM_Mentor_Calls::META_RECORD === $key ) {
		WPCPM_Enrollments::$state = array( $fix6_record => 'erasing' );
	}
};
$GLOBALS['fix6_after_add'] = $fix6_sweep_on;
$went                      = press( 50, false, array( 'series' => (string) $fix6_s1 ), array( 'WPCPM_Group_Sessions', 'handle_join_series' ) );
$GLOBALS['fix6_after_add'] = null;
ck( 'handle_join_series(), the record marked once the first session is taken: the first stands, the second and third are not taken, the student is told with the one sentence, the booking lock let go',
	array( $fix6_flash(), WPCPM_Mentor_Calls::attendees( $fix6_s1 ), WPCPM_Mentor_Calls::attendees( $fix6_s2 ), WPCPM_Mentor_Calls::attendees( $fix6_s3 ), get_option( 'wpcpm_call_lock_60', false ) ),
	array( 'erasing', array( 50 ), array(), array(), false ) );

WPCPM_Enrollments::$state = array( $fix6_record => 'erased' );
$fix6_t1                  = $fix6_session( 60 );
update_post_meta( $fix6_t1, WPCPM_Group_Sessions::META_SERIES, $fix6_t1 );
$fix6_t2                  = $fix6_session( 67, $fix6_t1 );
$went                     = press( 50, false, array( 'series' => (string) $fix6_t1 ), array( 'WPCPM_Group_Sessions', 'handle_join_series' ) );
ck( 'handle_join_series(), an erased record: no session is taken, told "blocked"',
	array( $fix6_flash(), WPCPM_Mentor_Calls::attendees( $fix6_t1 ), WPCPM_Mentor_Calls::attendees( $fix6_t2 ), get_option( 'wpcpm_call_lock_60', false ) ),
	array( 'blocked', array(), array(), false ) );

WPCPM_Enrollments::$state = array();
$GLOBALS['meta_written']  = null;

echo "\n=== Mentor planner and panel on the shared parts ===\n";

if ( ! defined( 'WPCPM_PLUGIN_URL' ) ) {
	define( 'WPCPM_PLUGIN_URL', 'https://example.test/wp-content/plugins/wpcredits-program-manager/' );
}
if ( ! defined( 'WPCPM_VERSION' ) ) {
	define( 'WPCPM_VERSION', '1.0.0' );
}
if ( ! function_exists( 'is_admin' ) ) {
	function is_admin() { return false; }
}
if ( ! function_exists( 'wp_create_nonce' ) ) {
	function wp_create_nonce( $action = -1 ) { return 'nonce_' . (string) $action; }
}
if ( ! function_exists( 'wp_referer_field' ) ) {
	function wp_referer_field( $echo = true ) {
		$field = '<input type="hidden" name="_wp_http_referer" value="/mentor-report-card/" />';
		if ( $echo ) { echo $field; }
		return $field;
	}
}
if ( ! function_exists( 'wp_style_is' ) ) {
	function wp_style_is( $handle, $list = 'enqueued' ) { return false; }
}
if ( ! function_exists( 'wp_script_is' ) ) {
	function wp_script_is( $handle, $list = 'enqueued' ) { return false; }
}
if ( ! function_exists( 'wp_register_style' ) ) {
	function wp_register_style( $handle, $src = '', $deps = array(), $ver = false ) {}
}
if ( ! function_exists( 'wp_register_script' ) ) {
	function wp_register_script( $handle, $src = '', $deps = array(), $ver = false, $in_footer = false ) {}
}
if ( ! function_exists( '_doing_it_wrong' ) ) {
	function _doing_it_wrong( $fn, $message, $version ) {}
}

require_once __DIR__ . '/../includes/class-wpcpm-icons.php';
require_once __DIR__ . '/../includes/class-wpcpm-ui.php';

$parts_mentor = new WP_User( 20, 'Examplementorwithaveryveryverylongnamexy' );
$GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ] = array( 'timezone' => 'UTC' );
unset( $GLOBALS['umeta'][20][ WPCPM_Flash::META ] );

$saved_posts     = $GLOBALS['posts'];
$saved_pmeta     = $GLOBALS['pmeta'];
$GLOBALS['posts'] = array();
$GLOBALS['pmeta'] = array();

$pin_planner_clean = next_page( 20, true, static function () use ( $parts_mentor ) { WPCPM_Group_Sessions::render_mentor_planner( $parts_mentor ); } );
$GLOBALS['uid'] = 20;
WPCPM_Flash::keep(
	'planner:20',
	array(
		'date'         => '2030-05-06',
		'repeat'       => 'week',
		'repeat_count' => '4',
		'more_dates'   => array( '2030-05-13', '', '', '', '', '', '', '2030-06-03' ),
		'time'         => '14:00',
		'minutes'      => '60',
		'capacity'     => '6',
		'topic'        => 'Example series',
	),
	array(
		'wpcpm-session-more-9' => 'June 3, 2030 clashes with a session you already have. Choose another date or time.',
	)
);
$pin_planner_refused = next_page( 20, true, static function () use ( $parts_mentor ) { WPCPM_Group_Sessions::render_mentor_planner( $parts_mentor ); } );
unset( $GLOBALS['umeta'][20][ WPCPM_Flash::META ] );
$pin_panel_empty   = next_page( 20, true, static function () use ( $parts_mentor ) { WPCPM_Group_Sessions::render_mentor_panel( $parts_mentor ); } );

$pin_post               = new WP_Post();
$pin_post->ID           = 9101;
$pin_post->post_type    = WPCPM_Mentor_Calls::POST_TYPE;
$pin_post->post_status  = 'private';
$pin_post->post_title   = 'Group session';
$pin_post->post_content = 'Example office hour';
$GLOBALS['posts'][9101] = $pin_post;
update_post_meta( 9101, WPCPM_Mentor_Calls::META_START, strtotime( '2030-05-06 14:00:00 UTC' ) );
update_post_meta( 9101, WPCPM_Mentor_Calls::META_END, strtotime( '2030-05-06 15:00:00 UTC' ) );
update_post_meta( 9101, WPCPM_Mentor_Calls::META_MENTOR, 20 );
update_post_meta( 9101, WPCPM_Mentor_Calls::META_CAPACITY, 5 );
WPCPM_Mentor_Calls::add_attendee( 9101, 31, 'recSTUDENT0000001' );

$pin_panel_one = next_page( 20, true, static function () use ( $parts_mentor ) { WPCPM_Group_Sessions::render_mentor_panel( $parts_mentor ); } );

ck( 'the mentor planner on the old branch stays byte for byte', md5( $pin_planner_clean ), '5858048756dfc78703714395a5e64100' );
ck( 'the refused mentor planner on the old branch stays byte for byte', md5( $pin_planner_refused ), '41a1bfeaa18338c1db9b026f6558b07b' );
ck( 'the empty mentor panel on the old branch stays byte for byte', md5( $pin_panel_empty ), '1f42f5d53d260e93fb04c9052ec4c8b7' );
ck( 'the mentor panel with one session on the old branch stays byte for byte', md5( $pin_panel_one ), 'b24cf77ae201df3484c718adb2aee2fa' );

// Entering report-cards while off, or entering another live surface, still keeps the old branch byte for byte.
WPCPM_UI::set_live( array( 'administrator', 'institution' ) );
WPCPM_UI::enter( 'report-cards' );
ck( 'entering report-cards while off keeps the planner byte for byte', md5( next_page( 20, true, static function () use ( $parts_mentor ) { WPCPM_Group_Sessions::render_mentor_planner( $parts_mentor ); } ) ), '5858048756dfc78703714395a5e64100' );
ck( 'entering report-cards while off keeps the panel byte for byte', md5( next_page( 20, true, static function () use ( $parts_mentor ) { WPCPM_Group_Sessions::render_mentor_panel( $parts_mentor ); } ) ), 'b24cf77ae201df3484c718adb2aee2fa' );
WPCPM_UI::leave();

WPCPM_UI::enter( 'institution' );
ck( 'another live surface still keeps the planner byte for byte', md5( next_page( 20, true, static function () use ( $parts_mentor ) { WPCPM_Group_Sessions::render_mentor_planner( $parts_mentor ); } ) ), '5858048756dfc78703714395a5e64100' );
ck( 'another live surface still keeps the panel byte for byte', md5( next_page( 20, true, static function () use ( $parts_mentor ) { WPCPM_Group_Sessions::render_mentor_panel( $parts_mentor ); } ) ), 'b24cf77ae201df3484c718adb2aee2fa' );
WPCPM_UI::leave();

// Turn report-cards on and enter it.
WPCPM_UI::set_live( array( 'report-cards' ) );
WPCPM_UI::enter( 'report-cards' );

$parts_planner_clean = next_page( 20, true, static function () use ( $parts_mentor ) { WPCPM_Group_Sessions::render_mentor_planner( $parts_mentor ); } );
$parts_form_contracts = static function ( $html ) {
	preg_match_all( '/<form\b[^>]*>.*?<\/form>/s', $html, $forms );
	$out = array();
	foreach ( $forms[0] as $form ) {
		$hidden = array();
		if ( preg_match_all( '/<input\b[^>]*>/i', $form, $inputs ) ) {
			foreach ( $inputs[0] as $input ) {
				if ( preg_match( '/\bname="([^"]+)"/', $input, $nm ) && preg_match( '/\bvalue="([^"]*)"/', $input, $vm ) ) {
					$hidden[ $nm[1] ] = $vm[1];
				}
			}
		}
		$row = array(
			'action'   => $hidden['action'] ?? '',
			'_wpnonce' => $hidden['_wpnonce'] ?? '',
		);
		foreach ( array( 'call', 'session', 'mentor' ) as $id_key ) {
			if ( isset( $hidden[ $id_key ] ) ) {
				$row[ $id_key ] = $hidden[ $id_key ];
			}
		}
		$out[] = $row;
	}
	return $out;
};
ck( 'parts planner draws a closed card fold with shared fields, repeat control, eight extra dates and no duplicate nonce id',
	array(
		false !== strpos( $parts_planner_clean, '<details class="wpcpm-ui-fold wpcpm-sessions__new">' ),
		false !== strpos( $parts_planner_clean, '<h3 class="wpcpm-ui-fold__title">Plan a group session</h3>' ),
		false !== strpos( $parts_planner_clean, 'data-wpcpm-needs="repeat"' ),
		substr_count( $parts_planner_clean, 'name="more_dates[]"' ),
		substr_count( $parts_planner_clean, 'aria-describedby="wpcpm-sessions-more-hint"' ),
		false !== strpos( $parts_planner_clean, 'id="wpcpm-session-repeat-count-hint"' ),
		false !== strpos( $parts_planner_clean, 'wpcpm-btn">Create the sessions</button>' ),
		substr_count( $parts_planner_clean, 'id="_wpnonce"' ),
		false !== strpos( $parts_planner_clean, 'value="nonce_' ),
	),
	array( true, true, true, 8, 8, true, true, 0, true ) );
ck( 'parts planner draws the repeat count through the shared field part with label above, hint, bounds and data-wpcpm-needs',
	array(
		false !== strpos( $parts_planner_clean, '<div class="wpcpm-ui-field"><label class="wpcpm-ui-field__label" for="wpcpm-session-repeat-count">Sessions</label><input type="number" class="wpcpm-ui-field__control wpcpm-ui-field__control--number" id="wpcpm-session-repeat-count" name="repeat_count" data-wpcpm-needs="repeat" min="2" max="16" step="1" aria-describedby="wpcpm-session-repeat-count-hint" value="">' ),
		false !== strpos( $parts_planner_clean, '<p class="wpcpm-ui-field__hint" id="wpcpm-session-repeat-count-hint">Counting the first date. Up to 16. The box opens once a rule is picked.</p></div>' ),
		false === strpos( $parts_planner_clean, 'wpcpm-sessions__repeat' ),
		false === strpos( $parts_planner_clean, 'wpcpm-sessions-repeat-hint' ),
	),
	array( true, true, true, true ) );
$parts_more_boxes_ok = array();
for ( $b = 2; $b <= 9; ++$b ) {
	$parts_more_boxes_ok[] = false !== strpos(
		$parts_planner_clean,
		'<div class="wpcpm-sessions__more-item"><input type="date" class="wpcpm-ui-field__control wpcpm-ui-field__control--date" id="wpcpm-session-more-' . $b . '" name="more_dates[]" value="" aria-label="Date ' . $b . '" aria-describedby="wpcpm-sessions-more-hint" /></div>'
	);
}
ck( 'parts planner draws More dates as one shared-parts group with legend, eight date boxes and one hint tied to every box',
	array(
		false !== strpos( $parts_planner_clean, '<fieldset class="wpcpm-ui-field wpcpm-sessions__more"><legend class="wpcpm-ui-choices__legend">More dates</legend><div class="wpcpm-sessions__more-boxes">' ),
		substr_count( $parts_planner_clean, '<div class="wpcpm-sessions__more-item">' ),
		array_values( array_unique( $parts_more_boxes_ok ) ),
		false !== strpos( $parts_planner_clean, '</div><p class="wpcpm-ui-field__hint" id="wpcpm-sessions-more-hint">Leave the ones you do not need empty. The same time, length, places and topic apply to every date.</p></fieldset>' ),
	),
	array( true, 8, array( true ), true ) );
$GLOBALS['uid'] = 20;
WPCPM_Flash::keep(
	'planner:20',
	array(
		'repeat'       => 'week',
		'repeat_count' => '8',
	),
	array(
		'wpcpm-session-repeat-count' => 'Example count refusal.',
	)
);
$parts_count_refused = next_page( 20, true, static function () use ( $parts_mentor ) { WPCPM_Group_Sessions::render_mentor_planner( $parts_mentor ); } );
unset( $GLOBALS['umeta'][20][ WPCPM_Flash::META ] );
ck( 'parts planner repeat count keeps its value and prints its refusal through the shared field part',
	array(
		false !== strpos( $parts_count_refused, 'id="wpcpm-session-repeat-count" name="repeat_count" data-wpcpm-needs="repeat" min="2" max="16" step="1" aria-invalid="true" aria-describedby="wpcpm-session-repeat-count-problem wpcpm-session-repeat-count-hint" value="8"' ),
		false !== strpos( $parts_count_refused, '<p class="wpcpm-field__problem" id="wpcpm-session-repeat-count-problem">Example count refusal.</p></div>' ),
	),
	array( true, true ) );
ck( 'parts planner form keeps the hidden action, mentor id and nonce action',
	$parts_form_contracts( $parts_planner_clean ),
	array(
		array( 'action' => WPCPM_Group_Sessions::ACTION_CREATE, '_wpnonce' => 'nonce_' . WPCPM_Group_Sessions::ACTION_CREATE, 'mentor' => '20' ),
	) );
$planner_order = array(
	strpos( $parts_planner_clean, 'id="wpcpm-session-date"' ),
	strpos( $parts_planner_clean, 'id="wpcpm-session-repeat"' ),
	strpos( $parts_planner_clean, 'id="wpcpm-session-repeat-count"' ),
	strpos( $parts_planner_clean, '<legend class="wpcpm-ui-choices__legend">More dates</legend>' ),
	strpos( $parts_planner_clean, 'id="wpcpm-session-time"' ),
	strpos( $parts_planner_clean, 'id="wpcpm-session-minutes"' ),
	strpos( $parts_planner_clean, 'id="wpcpm-session-capacity"' ),
	strpos( $parts_planner_clean, 'id="wpcpm-session-topic"' ),
);
ck( 'parts planner keeps the field order: Date, Repeat, Sessions, More dates, Start time, Length, Places, What it is about',
	array(
		! in_array( false, $planner_order, true ),
		$planner_order[0] < $planner_order[1],
		$planner_order[1] < $planner_order[2],
		$planner_order[2] < $planner_order[3],
		$planner_order[3] < $planner_order[4],
		$planner_order[4] < $planner_order[5],
		$planner_order[5] < $planner_order[6],
		$planner_order[6] < $planner_order[7],
	),
	array( true, true, true, true, true, true, true, true ) );
ck( 'parts planner marks What it is about Optional with no required attribute',
	array(
		false !== strpos( $parts_planner_clean, 'for="wpcpm-session-topic">What it is about <span class="wpcpm-ui-field__need">Optional</span></label>' ),
		1 === preg_match( '/<textarea[^>]*id="wpcpm-session-topic"[^>]*\brequired\b/', $parts_planner_clean ),
	),
	array( true, false ) );

// Meeting link sentence on parts planner, with and without link set, never printing the URL itself.
$GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ] = array( 'timezone' => 'UTC', 'meeting_url' => 'https://meet.example.org/example-room' );
$parts_link_set  = next_page( 20, true, static function () use ( $parts_mentor ) { WPCPM_Group_Sessions::render_mentor_planner( $parts_mentor ); } );
$GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ] = array( 'timezone' => 'UTC', 'meeting_url' => '' );
$parts_link_none = next_page( 20, true, static function () use ( $parts_mentor ) { WPCPM_Group_Sessions::render_mentor_planner( $parts_mentor ); } );
ck( 'parts planner names where the meeting link comes from in a shared muted intro and never prints the link itself',
	array(
		false !== strpos( $parts_link_set, '<p class="wpcpm-ui-intro wpcpm-ui-intro--muted">The link to the call is the one in Where we meet, under Your availability for calls. A session has no link of its own.</p>' ),
		false !== strpos( $parts_link_none, '<p class="wpcpm-ui-intro wpcpm-ui-intro--muted">You have not set a meeting link yet. Add one in Where we meet, under Your availability for calls, so the students who join get it. A session has no link of its own.</p>' ),
		false !== strpos( $parts_link_set, 'meet.example.org' ),
	),
	array( true, true, false ) );

// Refused plan on parts planner: opens the fold, prints summary, keeps typed values and marks the refused box.
$GLOBALS['posts'] = $saved_posts;
$GLOBALS['pmeta'] = $saved_pmeta;
press( 20, false, $plan, array( 'WPCPM_Group_Sessions', 'handle_create' ) );
$parts_refused = next_page( 20, true, static function () use ( $parts_mentor ) { WPCPM_Group_Sessions::render_mentor_planner( $parts_mentor ); } );
ck( 'parts planner opens on a refused plan with error summary, kept typing and the clashing box marked',
	array(
		false !== strpos( $parts_refused, '<details class="wpcpm-ui-fold wpcpm-sessions__new" open>' ),
		false !== strpos( $parts_refused, 'wpcpm-errors' ),
		false !== strpos( $parts_refused, 'id="wpcpm-session-date" name="date" required value="' . $first->format( 'Y-m-d' ) . '"' ),
		false !== strpos( $parts_refused, '<option value="week" selected>' ),
		1 === preg_match( '/<input type="date"[^>]*id="wpcpm-session-more-9"[^>]*name="more_dates\[\]"[^>]*value="' . $clash_day . '"[^>]*aria-invalid="true"/', $parts_refused ),
		false !== strpos( $parts_refused, '<p class="wpcpm-field__problem" id="wpcpm-session-more-9-problem">' . $named . ' clashes with a session you already have. Choose another date or time.</p>' ),
	),
	array( true, true, true, true, true, true ) );
$parts_refused_extras_ok = array();
foreach ( $extras as $idx => $extra_date ) {
	$num = $idx + 2;
	if ( 9 === $num ) {
		$parts_refused_extras_ok[] = false !== strpos(
			$parts_refused,
			'<div class="wpcpm-sessions__more-item"><input type="date" class="wpcpm-ui-field__control wpcpm-ui-field__control--date" id="wpcpm-session-more-9" name="more_dates[]" value="' . $clash_day . '" aria-label="Date 9" aria-invalid="true" aria-describedby="wpcpm-session-more-9-problem wpcpm-sessions-more-hint" /><p class="wpcpm-field__problem" id="wpcpm-session-more-9-problem">' . $named . ' clashes with a session you already have. Choose another date or time.</p></div>'
		);
	} else {
		$parts_refused_extras_ok[] = false !== strpos(
			$parts_refused,
			'<div class="wpcpm-sessions__more-item"><input type="date" class="wpcpm-ui-field__control wpcpm-ui-field__control--date" id="wpcpm-session-more-' . $num . '" name="more_dates[]" value="' . $extra_date . '" aria-label="Date ' . $num . '" aria-describedby="wpcpm-sessions-more-hint" /></div>'
		);
	}
}
ck( 'parts planner More dates keeps every typed date and places the refused box\'s error inside its own item wrapper',
	array(
		false !== strpos( $parts_refused, 'id="wpcpm-session-repeat-count" name="repeat_count" data-wpcpm-needs="repeat" min="2" max="16" step="1" aria-describedby="wpcpm-session-repeat-count-hint" value="8"' ),
		array_values( array_unique( $parts_refused_extras_ok ) ),
	),
	array( true, array( true ) ) );
$planner_css      = (string) file_get_contents( dirname( __DIR__ ) . '/assets/css/calendar.css' );
$planner_css_rule = static function ( $selector ) use ( $planner_css ) {
	$at = strpos( $planner_css, $selector . ' {' );
	return false === $at ? '' : substr( $planner_css, $at, strpos( $planner_css, '}', $at ) - $at );
};
ck( 'parts planner stylesheet styles More dates under .wpcpm-sessions--parts with legend look, wrapping 200px date boxes 14px apart and 6px legend gap',
	array(
		$planner_css_rule( '.wpcpm-sessions--parts .wpcpm-sessions__more' ),
		$planner_css_rule( '.wpcpm-sessions--parts .wpcpm-sessions__more > .wpcpm-ui-choices__legend' ),
		$planner_css_rule( '.wpcpm-sessions--parts .wpcpm-sessions__more-boxes' ),
		$planner_css_rule( '.wpcpm-sessions--parts .wpcpm-sessions__more-item' ),
	),
	array(
		".wpcpm-sessions--parts .wpcpm-sessions__more {\n\tborder: 0;\n\tdisplay: block;\n\tmin-width: 0;\n\tpadding: 0;\n",
		".wpcpm-sessions--parts .wpcpm-sessions__more > .wpcpm-ui-choices__legend {\n\tcolor: var( --wpcpm-f-ink );\n\tfont: 600 14px/20px var( --wpcpm-f-sans );\n\tmargin: 0 0 var( --wpcpm-f-tie );\n\tpadding: 0;\n",
		".wpcpm-sessions--parts .wpcpm-sessions__more-boxes {\n\talign-items: flex-start;\n\tdisplay: flex;\n\tflex-wrap: wrap;\n\tgap: var( --wpcpm-f-field );\n\tmin-width: 0;\n",
		".wpcpm-sessions--parts .wpcpm-sessions__more-item {\n\tdisplay: flex;\n\tflex-direction: column;\n\tmax-width: 100%;\n\tmin-width: 0;\n\twidth: 200px;\n",
	) );
if ( function_exists( 'wpcpm_layout_keep' ) ) {
	wpcpm_layout_keep( 'Group sessions: parts, planner with refused date', $parts_refused, 'mentor/calls' );
}
unset( $GLOBALS['umeta'][20][ WPCPM_Flash::META ] );

// Mentor panel on parts: empty, then lone session + series.
$GLOBALS['posts'] = array();
$GLOBALS['pmeta'] = array();
$parts_panel_empty = next_page( 20, true, static function () use ( $parts_mentor ) { WPCPM_Group_Sessions::render_mentor_panel( $parts_mentor ); } );
ck( 'parts mentor panel empty draws shared heading and empty line',
	array(
		false !== strpos( $parts_panel_empty, '<h3 class="wpcpm-ui-h">Group sessions</h3>' ),
		false !== strpos( $parts_panel_empty, '<p class="wpcpm-ui-list__empty">No sessions planned.</p>' ),
	),
	array( true, true ) );

$GLOBALS['posts'][9101] = $pin_post;
update_post_meta( 9101, WPCPM_Mentor_Calls::META_START, strtotime( '2030-05-06 14:00:00 UTC' ) );
update_post_meta( 9101, WPCPM_Mentor_Calls::META_END, strtotime( '2030-05-06 15:00:00 UTC' ) );
update_post_meta( 9101, WPCPM_Mentor_Calls::META_MENTOR, 20 );
update_post_meta( 9101, WPCPM_Mentor_Calls::META_CAPACITY, 5 );
WPCPM_Mentor_Calls::add_attendee( 9101, 31, 'recSTUDENT0000001' );

foreach ( array( 9102 => '2030-05-13', 9103 => '2030-05-20' ) as $sid => $sdate ) {
	$sp               = new WP_Post();
	$sp->ID           = $sid;
	$sp->post_type    = WPCPM_Mentor_Calls::POST_TYPE;
	$sp->post_status  = 'private';
	$sp->post_title   = 'Group session';
	$sp->post_content = 'Example weekly series';
	$GLOBALS['posts'][ $sid ] = $sp;
	update_post_meta( $sid, WPCPM_Mentor_Calls::META_START, strtotime( $sdate . ' 14:00:00 UTC' ) );
	update_post_meta( $sid, WPCPM_Mentor_Calls::META_END, strtotime( $sdate . ' 15:00:00 UTC' ) );
	update_post_meta( $sid, WPCPM_Mentor_Calls::META_MENTOR, 20 );
	update_post_meta( $sid, WPCPM_Mentor_Calls::META_CAPACITY, 4 );
	update_post_meta( $sid, WPCPM_Group_Sessions::META_SERIES, 9102 );
}

$parts_panel_full = next_page( 20, true, static function () use ( $parts_mentor ) { WPCPM_Group_Sessions::render_mentor_panel( $parts_mentor ); } );
ck( 'parts mentor panel draws lone sessions and series using shared list, rows, inner folds and quiet-danger cancel',
	array(
		false !== strpos( $parts_panel_full, 'wpcpm-ui-list wpcpm-ui-list--under' ),
		false !== strpos( $parts_panel_full, 'wpcpm-ui-list__row' ),
		false !== strpos( $parts_panel_full, 'Example office hour' ),
		false !== strpos( $parts_panel_full, 'Example weekly series' ),
		false !== strpos( $parts_panel_full, '2 sessions, May 13, 2030 to May 20, 2030' ),
		substr_count( $parts_panel_full, 'Add a note for everybody on this session' ),
		substr_count( $parts_panel_full, '-hint">' . esc_html( WPCPM_Mentor_Notes::readers_line() ) . '</p>' ),
		substr_count( $parts_panel_full, 'Change this session' ),
		substr_count( $parts_panel_full, 'Cancel the session' ),
		substr_count( $parts_panel_full, 'wpcpm-btn--quiet wpcpm-btn--danger' ),
		substr_count( $parts_panel_full, 'id="_wpnonce"' ),
		false !== strpos( $parts_panel_full, 'value="nonce_' ),
	),
	array( true, true, true, true, true, 1, 1, 3, 3, 3, 0, true ) );
ck( 'parts mentor panel preserves the session count, places and whole dates', array( false !== strpos( $parts_panel_full, '>3</span>' ), substr_count( $parts_panel_full, 'places taken' ), false !== strpos( $parts_panel_full, 'wpcpm-ui-whole' ) ), array( true, 3, true ) );
ck( 'parts mentor panel preserves relative times beside whole moments', array( substr_count( $parts_panel_full, 'wpcpm-ui-whole' ), false !== strpos( $parts_panel_full, 'in 2 hours' ) ), array( 6, true ) );
ck( 'parts session cancellation preserves its busy words', array( false !== strpos( $parts_panel_full, 'data-wpcpm-busy="Canceling…"' ), false !== strpos( $parts_panel_full, 'wpcpm-btn--quiet wpcpm-btn--danger' ) ), array( true, true ) );
ck( 'parts mentor panel forms keep the hidden action, id and nonce action on note, edit and cancel',
	$parts_form_contracts( $parts_panel_full ),
	array(
		array( 'action' => WPCPM_Group_Sessions::ACTION_NOTE, '_wpnonce' => 'nonce_' . WPCPM_Group_Sessions::ACTION_NOTE . '_9101', 'session' => '9101' ),
		array( 'action' => WPCPM_Group_Sessions::ACTION_EDIT, '_wpnonce' => 'nonce_' . WPCPM_Group_Sessions::ACTION_EDIT . '_9101', 'session' => '9101' ),
		array( 'action' => WPCPM_Mentor_Calls::ACTION_CANCEL, '_wpnonce' => 'nonce_' . WPCPM_Mentor_Calls::ACTION_CANCEL . '_9101', 'call' => '9101' ),
		array( 'action' => WPCPM_Group_Sessions::ACTION_EDIT, '_wpnonce' => 'nonce_' . WPCPM_Group_Sessions::ACTION_EDIT . '_9102', 'session' => '9102' ),
		array( 'action' => WPCPM_Mentor_Calls::ACTION_CANCEL, '_wpnonce' => 'nonce_' . WPCPM_Mentor_Calls::ACTION_CANCEL . '_9102', 'call' => '9102' ),
		array( 'action' => WPCPM_Group_Sessions::ACTION_EDIT, '_wpnonce' => 'nonce_' . WPCPM_Group_Sessions::ACTION_EDIT . '_9103', 'session' => '9103' ),
		array( 'action' => WPCPM_Mentor_Calls::ACTION_CANCEL, '_wpnonce' => 'nonce_' . WPCPM_Mentor_Calls::ACTION_CANCEL . '_9103', 'call' => '9103' ),
	) );
ck( 'parts edit form marks What it is about Optional with no required attribute',
	array(
		false !== strpos( $parts_panel_full, 'for="wpcpm-session-9101-topic">What it is about <span class="wpcpm-ui-field__need">Optional</span></label>' ),
		1 === preg_match( '/<textarea[^>]*id="wpcpm-session-9101-topic"[^>]*\brequired\b/', $parts_panel_full ),
	),
	array( true, false ) );
ck( 'parts mentor panel gives every session a row with a whole-date name, facts and no empty id',
	array(
		substr_count( $parts_panel_full, 'class="wpcpm-ui-list__row' ),
		false === strpos( $parts_panel_full, '<span class="wpcpm-ui-list__name"></span>' ),
		false === strpos( $parts_panel_full, '<span class="wpcpm-ui-list__facts"></span>' ),
		false === strpos( $parts_panel_full, 'id=""' ),
		substr_count( $parts_panel_full, 'class="wpcpm-ui-list__more"' ),
	),
	array( 3, true, true, true, 3 ) );
ck( 'parts mentor panel prints a series topic once rather than per session',
	array(
		substr_count( $parts_panel_full, '<p class="wpcpm-ui-note">Example weekly series</p>' ),
		substr_count( $parts_panel_full, '<p class="wpcpm-ui-list__note">Example weekly series</p>' ),
		substr_count( $parts_panel_full, '<p class="wpcpm-ui-list__note">Example office hour</p>' ),
	),
	array( 1, 0, 1 ) );

// A session with no topic prints no topic note, and three attendees raise the edit form's places floor to 3.
$no_topic               = new WP_Post();
$no_topic->ID           = 9104;
$no_topic->post_type    = WPCPM_Mentor_Calls::POST_TYPE;
$no_topic->post_status  = 'private';
$no_topic->post_title   = 'Group session';
$no_topic->post_content = '';
$GLOBALS['posts']       = array( 9104 => $no_topic );
$GLOBALS['pmeta']       = array();
update_post_meta( 9104, WPCPM_Mentor_Calls::META_START, strtotime( '2030-05-27 14:00:00 UTC' ) );
update_post_meta( 9104, WPCPM_Mentor_Calls::META_END, strtotime( '2030-05-27 15:00:00 UTC' ) );
update_post_meta( 9104, WPCPM_Mentor_Calls::META_MENTOR, 20 );
update_post_meta( 9104, WPCPM_Mentor_Calls::META_CAPACITY, 5 );
WPCPM_Mentor_Calls::add_attendee( 9104, 31, 'recSTUDENT0000001' );
WPCPM_Mentor_Calls::add_attendee( 9104, 32, 'recSTUDENT0000002' );
WPCPM_Mentor_Calls::add_attendee( 9104, 33, 'recSTUDENT0000003' );
$parts_panel_no_topic = next_page( 20, true, static function () use ( $parts_mentor ) { WPCPM_Group_Sessions::render_mentor_panel( $parts_mentor ); } );
ck( 'parts mentor panel prints no topic note when the session has no topic',
	array(
		false === strpos( $parts_panel_no_topic, 'wpcpm-ui-note' ),
		false === strpos( $parts_panel_no_topic, 'wpcpm-ui-list__note' ),
	),
	array( true, true ) );
ck( 'parts edit form holds the places floor at the number of attendees already on the session',
	1 === preg_match( '/<input[^>]*id="wpcpm-session-9104-capacity"[^>]*\bmin="3"/', $parts_panel_no_topic ),
	true );
if ( function_exists( 'wpcpm_layout_keep' ) ) {
	wpcpm_layout_keep( 'Group sessions: parts, mentor panel with series and lone session', $parts_panel_full, 'mentor/calls' );
}

WPCPM_UI::leave();
WPCPM_UI::set_live( array( 'administrator', 'institution' ) );
// A fixed student session, including the manager's leave control.
$student_parts = new WP_User( 31, 'Examplestudentwithaveryveryverylongnamex' );
$GLOBALS['users'][31] = $student_parts;
$GLOBALS['umeta'][31][ WPCPM_Students_Sync::META_MENTOR ] = 'Example Mentor';
$student_draw = static function ( $own = true, $manage = false ) use ( $student_parts ) {
	ob_start();
	WPCPM_Group_Sessions::render_student_list( $student_parts, $own, $manage );
	return (string) ob_get_clean();
};
$student_old = $student_draw();
ck( 'student sessions legacy md5', md5( $student_old ), '8665ec4601de18a2fcee6cf20e17779a' );
WPCPM_UI::enter( 'report-cards' );
ck( 'disabled student sessions keep bytes', $student_draw(), $student_old );
WPCPM_UI::leave();
WPCPM_UI::enter( 'institution' );
ck( 'another live surface keeps student sessions bytes', $student_draw(), $student_old );
WPCPM_UI::leave();
WPCPM_UI::set_live( array( 'report-cards' ) );
WPCPM_UI::enter( 'report-cards' );
$student_new = $student_draw();
ck( 'student sessions use shared rows and whole dates', array( strpos( $student_new, 'wpcpm-ui-list__row' ) !== false, strpos( $student_new, 'wpcpm-ui-whole' ) !== false ), array( true, true ) );
ck( 'student sessions use shared leave button', strpos( $student_new, 'wpcpm-btn' ) !== false, true );
// Buttons to leave, lines on who gets an email, lines directly above a button, buttons tied to a line by its id.
$leave_counts = static function ( $html ) {
	return array(
		substr_count( $html, 'Leave the session</button>' ),
		substr_count( $html, 'when you leave.' ),
		preg_match_all( '#<p class="wpcpm-ui-intro">[^<]* when you leave\.</p>\s*<button[^>]*>Leave the session</button>#', $html ),
		preg_match_all( '#<button[^>]* aria-describedby="wpcpm-sessions-told"[^>]*>Leave the session</button>#', $html ),
	);
};
ck( 'one session to leave: who gets an email is said once, directly above its button', $leave_counts( $student_new ), array( 1, 1, 1, 0 ) );
ck( 'student session forms preserve contracts', $parts_form_contracts( $student_new ), array_map( static function ( $row ) { $row['_wpnonce'] = 'nonce_' . $row['action']; return $row; }, $parts_form_contracts( $student_old ) ) );
$student_admin = $student_draw( false, true );
ck( 'student session manager can leave without canceling everybody', array( strpos( $student_admin, 'Take them off the session' ) !== false, strpos( $student_admin, WPCPM_Mentor_Calls::ACTION_CANCEL ) === false ), array( true, true ) );
// The same four counts of the Administrator's button: buttons, lines, lines directly above a button, buttons tied to a line.
$off_counts = static function ( $html ) {
	return array(
		substr_count( $html, 'Take them off the session</button>' ),
		substr_count( $html, 'when you take them off.' ),
		preg_match_all( '#<p class="wpcpm-ui-intro">[^<]* when you take them off\.</p>\s*<button[^>]*>Take them off the session</button>#', $html ),
		preg_match_all( '#<button[^>]* aria-describedby="wpcpm-sessions-told"[^>]*>Take them off the session</button>#', $html ),
	);
};
ck( 'and reads directly above the button who gets an email: the student alone', array( $off_counts( $student_admin ), substr_count( $student_admin, '<p class="wpcpm-ui-intro">Only the student gets an email when you take them off.</p>' ), substr_count( $student_admin, 'when you leave.' ) ), array( array( 1, 1, 1, 0 ), 1, 0 ) );
if ( function_exists( 'wpcpm_layout_keep' ) ) { wpcpm_layout_keep( 'My mentor: parts student sessions, read by an Administrator', $student_admin, 'student/mentor' ); }
if ( function_exists( 'wpcpm_layout_keep' ) ) { wpcpm_layout_keep( 'My mentor: parts student sessions', $student_new, 'student/mentor' ); }
// A series offers Join all once, while full and started sessions retain their restrictions.
$student_parts->ID = 9231;
$GLOBALS['users'][9231] = $student_parts;
$GLOBALS['umeta'][9231] = $GLOBALS['umeta'][31];
WPCPM_Mentor_Calls::add_attendee( 9104, 9231, 'recEXAMPLE009231' );
$GLOBALS['umeta'][20][ WPCPM_Mentors_Sync::META_RECORD_ID ] = 'recEXAMPLE000020';
$GLOBALS['umeta'][9231][ WPCPM_Students_Sync::META_MENTOR ] = array( 'record_id' => 'recEXAMPLE000020' );
foreach ( array( 9105, 9106 ) as $id ) {
	$next_session = clone $no_topic;
	$next_session->ID = $id;
	$next_session->post_content = 'Example series topic';
	$GLOBALS['posts'][$id] = $next_session;
	$GLOBALS['pmeta'][$id] = $GLOBALS['pmeta'][9104];
	delete_post_meta( $id, WPCPM_Mentor_Calls::META_STUDENT );
	update_post_meta( $id, WPCPM_Group_Sessions::META_SERIES, 9105 );
	update_post_meta( $id, WPCPM_Mentor_Calls::META_START, strtotime( '2030-06-' . ( 9105 === $id ? '03' : '10' ) . ' 14:00 UTC' ) );
	update_post_meta( $id, WPCPM_Mentor_Calls::META_END, strtotime( '2030-06-' . ( 9105 === $id ? '03' : '10' ) . ' 15:00 UTC' ) );
}
$student_series = $student_draw();
ck( 'student series has shared rows and one Join all form', array( substr_count( $student_series, 'class="wpcpm-ui-list__row' ), substr_count( $student_series, '>Join all</button>' ), substr_count( $student_series, 'Example series topic' ) ), array( 3, 1, 1 ) );
ck( 'student series keeps both summary dates whole', substr_count( $student_series, 'wpcpm-ui-whole' ), 5 );
ck( 'student series forms carry the student and series ids', array( strpos( $student_series, 'name="series" value="9105"' ) !== false, strpos( $student_series, 'name="student" value="9231"' ) !== false ), array( true, true ) );
if ( function_exists( 'wpcpm_layout_keep' ) ) { wpcpm_layout_keep( 'My mentor: parts student session series', $student_series, 'student/mentor' ); }
// Join all is the student's own: nobody reading for them is offered it, an Administrator managing included.
$series_manager = $student_draw( false, true );
$series_reader  = $student_draw( false, false );
ck( 'a series drawn for a reader who is not the student prints no Join all', array( substr_count( $series_manager, '>Join all</button>' ), substr_count( $series_reader, '>Join all</button>' ), false !== strpos( $series_manager, 'Example series topic' ) ), array( 0, 0, true ) );
// A started session offers a manager no Leave, whatever it offers for the sessions still to come.
$leaves_before = substr_count( $series_manager, 'Take them off the session' );
$started_session = clone $no_topic;
$started_session->ID = 9107;
$GLOBALS['posts'][9107] = $started_session;
$GLOBALS['pmeta'][9107] = $GLOBALS['pmeta'][9104];
update_post_meta( 9107, WPCPM_Mentor_Calls::META_START, time() - 600 );
update_post_meta( 9107, WPCPM_Mentor_Calls::META_END, time() + 3000 );
WPCPM_Mentor_Calls::add_attendee( 9107, 9231, 'recEXAMPLE009231' );
$started_manager = $student_draw( false, true );
ck( 'a started session drawn for a manager is listed and prints no Take them off the session button', array( substr_count( $started_manager, 'class="wpcpm-ui-list__row' ) - substr_count( $series_manager, 'class="wpcpm-ui-list__row' ), substr_count( $started_manager, 'Take them off the session' ), substr_count( $started_manager, 'name="session" value="9107"' ) ), array( 1, $leaves_before, 0 ) );
$started_student = $student_draw();
ck( 'a started session drawn for the student says so through the shared muted intro', array( false !== strpos( $started_student, WPCPM_UI::intro( 'This session has started.', 'muted' ) ), false === strpos( $started_student, 'wpcpm-sessions__state' ) ), array( true, true ) );
$actions_method = new ReflectionMethod( 'WPCPM_Group_Sessions', 'render_student_actions' );
if ( PHP_VERSION_ID < 80100 ) { $actions_method->setAccessible( true ); }
foreach ( array( 'full', 'started', 'other mentor' ) as $state ) {
	ob_start();
	$actions_method->invoke( null, $no_topic, array( 'places' => 'full' === $state ? 0 : 1 ), $student_parts, false, 'started' === $state, 'other mentor' !== $state );
	$state_html = (string) ob_get_clean();
	ck( $state . ': student cannot join', strpos( $state_html, '<form' ), false );
	if ( 'other mentor' !== $state ) {
		ck( $state . ': the state line prints through the shared muted intro', $state_html, WPCPM_UI::intro( 'full' === $state ? 'This session is full.' : 'This session has started.', 'muted' ) );
	}
}
// On both dates of the series and on the lone session: three buttons, and one line above them all.
foreach ( array( 9105, 9106 ) as $id ) {
	WPCPM_Mentor_Calls::add_attendee( $id, 9231, 'recEXAMPLE009231' );
}
$leave_many = $student_draw();
ck( 'several sessions to leave, a series among them: who gets an email is said once, and each button is tied to it', $leave_counts( $leave_many ), array( 3, 1, 0, 3 ) );
ck( 'and the line stands above every list, with the id the buttons name',
	array( substr_count( $leave_many, '<p class="wpcpm-ui-intro" id="wpcpm-sessions-told">Only you get an email when you leave.</p>' ), strpos( $leave_many, 'when you leave.' ) < strpos( $leave_many, 'wpcpm-ui-list__row' ) ), array( 1, true ) );
$GLOBALS['call_mail_off'] = array( 9104, 9105, 9106 );
$leave_none = $student_draw();
ck( 'with the calls\' emails switched off: nobody gets one, said once the same way', array( $leave_counts( $leave_none ), substr_count( $leave_none, 'Nobody gets an email when you leave.' ) ), array( array( 3, 1, 0, 3 ), 1 ) );
$off_none = $student_draw( false, true );
$GLOBALS['call_mail_off'] = array( 9106 );
$leave_mixed = $student_draw();
$off_mixed   = $student_draw( false, true );
ck( 'with them off for one session of the three: no line is true of all, so each button keeps its own', array( $leave_counts( $leave_mixed ), substr_count( $leave_mixed, 'Nobody gets an email when you leave.' ) ), array( array( 3, 3, 3, 0 ), 1 ) );
unset( $GLOBALS['call_mail_off'] );
$off_many = $student_draw( false, true );
ck( 'an Administrator reading the same page gets their own line, said once above every list, and each button is tied to it', array( $off_counts( $off_many ), substr_count( $off_many, '<p class="wpcpm-ui-intro" id="wpcpm-sessions-told">Only the student gets an email when you take them off.</p>' ), substr_count( $off_many, 'when you leave.' ), strpos( $off_many, 'when you take them off.' ) < strpos( $off_many, 'wpcpm-ui-list__row' ) ), array( array( 3, 1, 0, 3 ), 1, 0, true ) );
ck( 'with the calls\' emails switched off: nobody gets one, and with them off for one session of the three each button keeps its own line', array( $off_counts( $off_none ), substr_count( $off_none, 'Nobody gets an email when you take them off.' ), $off_counts( $off_mixed ), substr_count( $off_mixed, 'Nobody gets an email when you take them off.' ) ), array( array( 3, 1, 0, 3 ), 1, array( 3, 3, 3, 0 ), 1 ) );
$off_reader = $student_draw( false, false );
ck( 'a reader who can take nobody off reads neither', array( substr_count( $off_reader, 'gets an email' ), substr_count( $off_reader, 'wpcpm-sessions-told' ) ), array( 0, 0 ) );
// Kept for the layout without the started session, whose dates are the clock's: they run over midnight at some hours.
unset( $GLOBALS['posts'][9107] );
if ( function_exists( 'wpcpm_layout_keep' ) ) { wpcpm_layout_keep( 'My mentor: parts student sessions, several to leave', $student_draw(), 'student/mentor' ); }
WPCPM_UI::leave();
WPCPM_UI::set_live( array( 'administrator', 'institution' ) );
foreach ( array( 'full', 'started' ) as $state ) {
	ob_start();
	$actions_method->invoke( null, $no_topic, array( 'places' => 'full' === $state ? 0 : 1 ), $student_parts, false, 'started' === $state, true );
	ck( $state . ': the old branch keeps its state paragraph', (string) ob_get_clean(), '<p class="wpcpm-sessions__state">' . ( 'full' === $state ? 'This session is full.' : 'This session has started.' ) . '</p>' );
}
WPCPM_UI::set_live( array( 'report-cards' ) );
WPCPM_UI::enter( 'report-cards' );
WPCPM_UI::leave();
WPCPM_UI::set_live( array( 'administrator', 'institution' ) );

echo "\n=== Somebody hears of a new session (1.123.160) ===\n";

$plan_mentor = new WP_User( 9300, 'Example Mentor' );
$plan_hours  = array( 'timezone' => 'UTC', 'weekly' => array( 1 => array( array( 'start' => '09:00', 'end' => '12:00' ) ) ) );

$GLOBALS['umeta'][9300] = array(
	WPCPM_Mentor_Availability::META     => $plan_hours,
	WPCPM_Mentors_Sync::META_RECORD_ID => 'recEXAMPLE0009300',
);

/**
 * The places each drawing of the planner offers a mentor with so many students, before anything is typed.
 *
 * @param int $current Current students.
 * @param int $past    Students whose time has finished.
 * @return string[] The old drawing's, then the shared parts'.
 */
$places_for = static function ( $current, $past = 0 ) use ( $plan_mentor ) {
	$rows = array();
	for ( $i = 0; $i < $current + $past; ++$i ) {
		$rows[] = array( 'record_id' => sprintf( 'recEXAMPLE%07d', $i ), 'name' => 'Example Student', 'is_past' => $i >= $current );
	}
	$GLOBALS['umeta'][9300][ WPCPM_Mentors_Sync::META_MENTEES ] = $rows;
	$out = array();
	foreach ( array( false, true ) as $parts ) {
		if ( $parts ) {
			WPCPM_UI::set_live( array( 'report-cards' ) );
			WPCPM_UI::enter( 'report-cards' );
		}
		$html = next_page( 9300, true, static function () use ( $plan_mentor ) { WPCPM_Group_Sessions::render_mentor_planner( $plan_mentor ); } );
		if ( $parts ) {
			WPCPM_UI::leave();
			WPCPM_UI::set_live( array( 'administrator', 'institution' ) );
		}
		$out[] = 1 === preg_match( '/<input[^>]*id="wpcpm-session-capacity"[^>]*>/', $html, $box ) && 1 === preg_match( '/value="([^"]*)"/', $box[0], $held ) ? $held[1] : 'no box';
	}
	return $out;
};

ck( 'Places starts at the number of current students: nine for nine', $places_for( 9 ), array( '9', '9' ) );
ck( 'students whose time has finished are not counted', $places_for( 9, 4 ), array( '9', '9' ) );
ck( 'one student still gives the two places a session needs', $places_for( 1 ), array( '2', '2' ) );
ck( 'more students than the box allows give the most it allows', $places_for( 61 ), array( '50', '50' ) );
ck( 'a mentor with no current students keeps six', array( $places_for( 0 ), $places_for( 0, 3 ) ), array( array( '6', '6' ), array( '6', '6' ) ) );

$places_for( 9 );
$GLOBALS['uid'] = 9300;
WPCPM_Flash::keep( 'planner:9300', array( 'capacity' => '4' ), array( 'wpcpm-session-date' => 'Example refusal.' ) );
ck( 'a refused plan keeps the places that were typed', $places_for( 9 ), array( '4', '4' ) );
unset( $GLOBALS['umeta'][9300][ WPCPM_Flash::META ] );

$tell       = 'The site does not email your students. Tell them.';
$told_old   = next_page( 9300, true, static function () use ( $plan_mentor ) { WPCPM_Group_Sessions::render_mentor_planner( $plan_mentor ); } );
WPCPM_UI::set_live( array( 'report-cards' ) );
WPCPM_UI::enter( 'report-cards' );
$told_parts = next_page( 9300, true, static function () use ( $plan_mentor ) { WPCPM_Group_Sessions::render_mentor_planner( $plan_mentor ); } );
WPCPM_UI::leave();
WPCPM_UI::set_live( array( 'administrator', 'institution' ) );

ck( 'both drawings say beside Create the sessions that nobody is emailed',
	array(
		1 === preg_match( '#>Create the sessions</button><span class="wpcpm-field__hint">' . preg_quote( $tell, '#' ) . '</span></p>#', $told_old ),
		substr_count( $told_parts, WPCPM_UI::intro( $tell, 'muted' ) ),
		strpos( $told_parts, $tell ) > strpos( $told_parts, 'id="wpcpm-session-topic"' ),
	),
	array( true, 1, true ) );
ck( 'and so does the message after it, for one session and for a series',
	array( WPCPM_Mentor_Calls::message( 'session-created' ), WPCPM_Mentor_Calls::message( 'series-planned', array( 8 ) ) ),
	array(
		array( 'success', 'Your group session is created. Your students can see it and join. ' . $tell ),
		array( 'success', 'Your 8 sessions are planned. Your students can see the series and join it. ' . $tell ),
	) );

// What a student could still join: their own mentor's, ahead, not joined, with a place.
$GLOBALS['posts'] = array();
$GLOBALS['pmeta'] = array();
$GLOBALS['umeta'][9301] = array(
	WPCPM_Students_Sync::META_RECORD_ID => 'recEXAMPLE0009301',
	WPCPM_Students_Sync::META_MENTOR    => array( 'record_id' => 'recEXAMPLE0009300' ),
);
$GLOBALS['umeta'][9300][ WPCPM_Mentors_Sync::META_MENTEES ] = array( array( 'record_id' => 'recEXAMPLE0009301', 'name' => 'Example Student', 'is_past' => false ) );

/**
 * A session of a mentor's.
 *
 * @param int    $id     Its ID.
 * @param int    $start  When it starts.
 * @param string $topic  What it is about.
 * @param int    $series The series it belongs to, or 0.
 * @param int    $mentor Whose it is.
 */
$plan_one = static function ( $id, $start, $topic = '', $series = 0, $mentor = 9300 ) {
	$post               = new WP_Post();
	$post->ID           = $id;
	$post->post_type    = WPCPM_Mentor_Calls::POST_TYPE;
	$post->post_status  = 'private';
	$post->post_title   = 'Group session';
	$post->post_content = $topic;
	$GLOBALS['posts'][ $id ] = $post;
	update_post_meta( $id, WPCPM_Mentor_Calls::META_START, $start );
	update_post_meta( $id, WPCPM_Mentor_Calls::META_END, $start + 3600 );
	update_post_meta( $id, WPCPM_Mentor_Calls::META_MENTOR, $mentor );
	update_post_meta( $id, WPCPM_Mentor_Calls::META_CAPACITY, 2 );
	if ( $series > 0 ) { update_post_meta( $id, WPCPM_Group_Sessions::META_SERIES, $series ); }
};
$open_for = static function ( $student = 9301 ) {
	return method_exists( 'WPCPM_Group_Sessions', 'to_join' ) ? WPCPM_Group_Sessions::to_join( WPCPM_Group_Sessions::for_student( $student ), $student ) : 'no reader';
};
$soon = time() + 2 * DAY_IN_SECONDS;

$plan_one( 9401, $soon, "Example release cycle\nBring a question." );
$one_open = array( array( 'id' => 9401, 'name' => 'Example release cycle', 'start' => $soon, 'end' => $soon + 3600, 'series' => false ) );
ck( 'a new session of the student\'s own mentor is there to join, by the first line of what it is about', $open_for(), $one_open );
WPCPM_Mentor_Calls::add_attendee( 9401, 9301, 'recEXAMPLE0009301' );
ck( 'it goes once they join', $open_for(), array() );
delete_post_meta( 9401, WPCPM_Mentor_Calls::META_STUDENT );
delete_post_meta( 9401, WPCPM_Mentor_Calls::META_RECORD );
ck( 'it is back when they leave', $open_for(), $one_open );
WPCPM_Mentor_Calls::add_attendee( 9401, 9302, 'recEXAMPLE0009302' );
WPCPM_Mentor_Calls::add_attendee( 9401, 9303, 'recEXAMPLE0009303' );
ck( 'it goes once the session is full', $open_for(), array() );
delete_post_meta( 9401, WPCPM_Mentor_Calls::META_STUDENT );
delete_post_meta( 9401, WPCPM_Mentor_Calls::META_RECORD );
update_post_meta( 9401, WPCPM_Mentor_Calls::META_START, time() - 60 );
ck( 'and once it has begun', $open_for(), array() );
unset( $GLOBALS['posts'][9401], $GLOBALS['pmeta'][9401] );

// A session has its own time, so a mentor who offers no private calls may still have students on it: Join was drawn for
// them and refused the press, in the words of a calendar with no hours.
$the_mentor = WPCPM_Mentor_Calls::mentor_for_student( 9301 );
$their_own  = $GLOBALS['umeta'][ $the_mentor->ID ][ WPCPM_Mentor_Availability::META ] ?? null;
$GLOBALS['umeta'][ $the_mentor->ID ][ WPCPM_Mentor_Availability::META ] = array( 'timezone' => 'UTC', 'weekly' => array() );
$plan_one( 9402, $soon, 'Example with no private hours' );
ck( 'a mentor with no private hours: the session is there to join, and nothing refuses it, while a private call still says that no hours are set',
    array( count( (array) $open_for() ), WPCPM_Mentor_Availability::is_published( $the_mentor->ID ), WPCPM_Mentor_Calls::why_not_bookable( 9301, $the_mentor, false ), WPCPM_Mentor_Calls::why_not_bookable( 9301, $the_mentor ) ),
    array( 1, false, '', 'Your mentor has not set their availability yet. This calendar fills in as soon as they do.' ) );
if ( null === $their_own ) { unset( $GLOBALS['umeta'][ $the_mentor->ID ][ WPCPM_Mentor_Availability::META ] ); } else { $GLOBALS['umeta'][ $the_mentor->ID ][ WPCPM_Mentor_Availability::META ] = $their_own; }
unset( $GLOBALS['posts'][9402], $GLOBALS['pmeta'][9402] );

// A series is one entry, its next session with a place.
foreach ( array( 9411, 9412, 9413 ) as $at => $id ) { $plan_one( $id, $soon + $at * 7 * DAY_IN_SECONDS, 'Example office hour', 9411 ); }
$series_open = static function ( $id, $at ) use ( $soon ) {
	return array( array( 'id' => $id, 'name' => 'Example office hour', 'start' => $soon + $at * 7 * DAY_IN_SECONDS, 'end' => $soon + $at * 7 * DAY_IN_SECONDS + 3600, 'series' => true ) );
};
ck( 'a series is one entry, with its next session', $open_for(), $series_open( 9411, 0 ) );
WPCPM_Mentor_Calls::add_attendee( 9411, 9302, 'recEXAMPLE0009302' );
WPCPM_Mentor_Calls::add_attendee( 9411, 9303, 'recEXAMPLE0009303' );
ck( 'when the next session is full, the one after it is the next', $open_for(), $series_open( 9412, 1 ) );
foreach ( array( 9412, 9413 ) as $id ) { WPCPM_Mentor_Calls::add_attendee( $id, 9301, 'recEXAMPLE0009301' ); }
ck( 'a series the student is on wherever there is a place is not there to join', $open_for(), array() );
foreach ( array( 9411, 9412, 9413 ) as $id ) { unset( $GLOBALS['posts'][ $id ], $GLOBALS['pmeta'][ $id ] ); }

// What Join would refuse is not offered: another mentor's, and a student whose time has finished.
$plan_one( 9421, $soon, 'Example of another mentor', 0, 20 );
WPCPM_Mentor_Calls::add_attendee( 9421, 9301, 'recEXAMPLE0009301' );
ck( 'another mentor\'s session they are on is not there to join', $open_for(), array() );
delete_post_meta( 9421, WPCPM_Mentor_Calls::META_STUDENT );
ck( 'nor one of another mentor\'s, whoever hands it over', method_exists( 'WPCPM_Group_Sessions', 'to_join' ) ? WPCPM_Group_Sessions::to_join( array( get_post( 9421 ) ), 9301 ) : 'no reader', array() );
unset( $GLOBALS['posts'][9421], $GLOBALS['pmeta'][9421] );
$plan_one( 9431, $soon );
ck( 'a session with nothing written about it has no name', $open_for(), array( array( 'id' => 9431, 'name' => '', 'start' => $soon, 'end' => $soon + 3600, 'series' => false ) ) );
$GLOBALS['posts'][9431]->post_content = str_repeat( 'Example ', 40 );
ck( 'a long description is cut to a name, and says so', array( mb_strlen( $open_for()[0]['name'] ?? '' ) <= 81, "\u{2026}" === mb_substr( $open_for()[0]['name'] ?? '', -1 ) ), array( true, true ) );
$GLOBALS['umeta'][9300][ WPCPM_Mentors_Sync::META_MENTEES ][0]['is_past'] = true;
ck( 'a student whose time on the program has finished is offered none, as Join refuses them', $open_for(), array() );
$GLOBALS['umeta'][9300][ WPCPM_Mentors_Sync::META_MENTEES ][0]['is_past'] = false;

// The list the row leads to carries the id the link names, in both drawings.
$list_ids = array();
foreach ( array( false, true ) as $parts ) {
	if ( $parts ) {
		WPCPM_UI::set_live( array( 'report-cards' ) );
		WPCPM_UI::enter( 'report-cards' );
	}
	ob_start();
	WPCPM_Group_Sessions::render_student_list( new WP_User( 9301, 'Example Student' ), true );
	$list_ids[] = substr_count( (string) ob_get_clean(), ' id="wpcpm-sessions"' );
	if ( $parts ) {
		WPCPM_UI::leave();
		WPCPM_UI::set_live( array( 'administrator', 'institution' ) );
	}
}
ck( 'the student\'s list of sessions can be linked to', $list_ids, array( 1, 1 ) );

$GLOBALS['posts'] = $saved_posts;
$GLOBALS['pmeta'] = $saved_pmeta;

$GLOBALS['uid'] = 0;

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );

exit( $fails ? 1 : 0 );
