<?php
/**
 * The invented students the suites of the Administrator Dashboard's Students view share: ten enrollments of nine people,
 * their accounts and invitations, the page as one request draws it, and a press. `here()` puts them back.
 *
 * @package WPCreditsProgramManager
 */

require __DIR__ . '/talks-world.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-list-state.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-states.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-export.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-talks-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-invites.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-list-invites.php';

/** The record, as far as the view asks. */
class WPCPM_People {
	const SOURCE_RECORD = 'record';
	public static function on_site() { return (bool) $GLOBALS['on_site']; }
	public static function enrollment( $key, $source = '' ) {
		foreach ( $GLOBALS['enrollments'] as $one ) {
			if ( $key === $one['key'] ) { return $one + array( 'mailed' => isset( $GLOBALS['mailed'][ $key ] ) ? $GLOBALS['mailed'][ $key ] : array(), 'closed_from' => 'enrolled' ); }
		}
		return null;
	}
	public static function enrollments( array $keys ) {
		$rows = array_column( $GLOBALS['enrollments'], null, 'key' );
		$out  = array();
		foreach ( $keys as $key ) { if ( isset( $rows[ $key ] ) ) { $out[ $key ] = $rows[ $key ] + array( 'mailed' => $GLOBALS['mailed'][ $key ] ?? array(), 'closed_from' => 'enrolled' ); } }
		return $out;
	}
}
class WPCPM_People_Views {
	public static function batch( callable $work ) { ++$GLOBALS['batches']; return $work(); }
	public static function list_view() { return array( 'enrollments' => $GLOBALS['enrollments'], 'mentors' => array( array( 'key' => 'mentor-one', 'name' => 'Mentor One' ) ) ); }
}
/** The one meta the list reads for a page of rows: which emails went. */
class Students_Wpdb {
	public $postmeta = 'wp_postmeta';
	public function prepare( $sql, $args ) { return $args; }
	public function get_results( $args, $output ) {
		$GLOBALS['meta_reads'][] = $args[0];
		$out = array();
		foreach ( $GLOBALS['enrollments'] as $one ) {
			if ( in_array( $one['post_id'], array_slice( $args, 1 ), true ) && isset( $GLOBALS['mailed'][ $one['key'] ] ) ) { $out[] = array( (string) $one['post_id'], serialize( $GLOBALS['mailed'][ $one['key'] ] ) ); }
		}
		return $out;
	}
}
$GLOBALS['wpdb'] = new Students_Wpdb();
if ( ! defined( 'ARRAY_N' ) ) { define( 'ARRAY_N', 'ARRAY_N' ); }
if ( ! function_exists( 'maybe_unserialize' ) ) { function maybe_unserialize( $v ) { return is_string( $v ) && preg_match( '/^[aOs]:/', $v ) ? unserialize( $v ) : $v; } }
class WPCPM_Enrollment_Emails { public static function welcome_state( array $record ) { return empty( $record['mailed']['welcome'] ) ? 'not_sent' : 'sent'; } }
/** A student's own page, as far as several at once ask of it: the real one is bin/test-enrollment-card.php's. */
class WPCPM_Enrollment_Card {
	const OFFERED = array(
		'registered' => array( 'enroll', 'not_continuing', 'spam' ),
		'enrolled'   => array( 'graduate', 'pause', 'pending', 'welcome', 'drop_out', 'not_continuing', 'failed' ),
		'paused'     => array( 'resume', 'drop_out', 'not_continuing' ),
		'pending'    => array( 'graduate', 'back' ),
	);
	public static function decision_words() {
		$out = array();
		foreach ( array( 'enroll' => 'Enroll', 'graduate' => 'Graduate', 'resume' => 'Resume', 'pause' => 'Pause', 'pending' => 'Mark as pending graduation', 'welcome' => 'Send the welcome email', 'back' => 'Back to the track', 'reopen' => 'Reopen' ) as $key => $words ) { $out[ $key ] = array( $words, 'enroll' === $key ? 'primary' : 'secondary' ); }
		foreach ( array( 'drop_out' => 'Drop out', 'not_continuing' => 'Not continuing', 'failed' => 'Did not complete', 'spam' => 'Mark as spam' ) as $key => $words ) { $out[ $key ] = array( $words, 'danger' ); }
		return $out;
	}
	public static function for_state( $state ) { return self::OFFERED[ $state ] ?? array( 'reopen' ); }
	public static function offers( array $record ) { return array_values( array_diff( self::for_state( $record['state'] ), empty( $record['mailed']['welcome'] ) ? array() : array( 'welcome' ) ) ); }
	public static function after( $action, array $record ) { return array( 'enroll' => 'enrolled', 'graduate' => 'graduated', 'pause' => 'paused', 'resume' => 'enrolled', 'back' => 'enrolled', 'pending' => 'pending', 'drop_out' => 'dropped_out', 'reopen' => $record['closed_from'] )[ $action ] ?? $record['state']; }
	public static function track_ready( array $record ) { return '' !== $record['track'] && ! in_array( $record['track'], $GLOBALS['tracks_off'] ?? array(), true ); }
	public static function track_gone( array $record ) { return '' !== $record['track'] && ! self::track_ready( $record ); }
	public static function takes_mentor( $key ) { return 'mentor-one' === $key; }
	public static function mentors() { return array( '' => 'No mentor', 'mentor-one' => 'Mentor One' ); }
	public static function reason_words() { return 'What the email says of the reason.'; }
	public static function reasons() { return array( 'Withdrew', 'No answer' ); }
	public static function email_words( $action, array $record ) { return in_array( $action, array( 'graduate', 'drop_out' ), true ) ? ( 'cid' === $record['key'] ? 'The student and their tutor are emailed.' : 'The student is emailed.' ) : 'Nobody is emailed.'; }
	public static function refusal_words( WP_Error $error ) { return $error->get_error_message(); }
	public static function perform( $action, array $record, array $typed, $actor, $from ) {
		$GLOBALS['performed'][] = array( $action, $record['key'], $typed, $actor, $from );
		$answer = array( 'fields' => array(), 'refused' => null, 'said' => array(), 'now' => null );
		if ( 'drop_out' === $action && '' === ( $typed['reason'] ?? '' ) ) { return array( 'fields' => array( 'reason' => 'Choose a reason.' ) ) + $answer; }
		if ( isset( $GLOBALS['answers'][ $record['key'] ] ) ) { return array( 'said' => $GLOBALS['answers'][ $record['key'] ], 'now' => $record ) + $answer; }
		if ( isset( $GLOBALS['refuse'][ $record['key'] ] ) ) { return array( 'refused' => new WP_Error( 'x', $GLOBALS['refuse'][ $record['key'] ] ) ) + $answer; }
		foreach ( $GLOBALS['enrollments'] as $i => $one ) {
			if ( $record['key'] === $one['key'] && ( 'graduate' !== $action || ( $typed['graduates_on'] ?? '' ) <= gmdate( 'Y-m-d' ) ) ) { $GLOBALS['enrollments'][ $i ]['state'] = self::after( $action, $record ); }
		}
		if ( 'Nobody is emailed.' !== self::email_words( $action, $record ) ) { $GLOBALS['mailed'][ $record['key'] ][ $action ] = array( 'at' => 1 ); }
		return array( 'said' => array( 'success', 'Done.' ), 'now' => WPCPM_People::enrollment( $record['key'] ) + array( 'graduates_on' => $typed['graduates_on'] ?? '' ) ) + $answer;
	}
}
/**
 * Whose choice a waiting student's track is, as the lists ask it: the school's, unless a check plants the sentences
 * (`$GLOBALS['said']`, by key: chose, asked). The real one is bin/test-institution-student-track.php's.
 */
class WPCPM_Institution_Student_Track {
	public static function with_history( array $records ) {
		$GLOBALS['history_reads'][] = array_keys( array_filter( $records, static function ( $one ) { return 'registered' === $one['state']; } ) );
		foreach ( $records as $key => $one ) { if ( 'registered' === $one['state'] ) { $records[ $key ]['history'] = array(); } }
		return $records;
	}
	public static function of_list( array $posts ) { return $posts ? self::with_history( WPCPM_People::enrollments( array_column( array_filter( $GLOBALS['enrollments'], static function ( $one ) use ( $posts ) { return in_array( $one['post_id'], $posts, true ); } ), 'key' ) ) ) : array(); }
	public static function said( array $record ) { return array( 'box' => $record['track'] ) + ( $GLOBALS['said'][ $record['key'] ] ?? array( 'chose' => 'The school chose: Developer.', 'asked' => '' ) ); }
	public static function line( array $record, $bare = false ) { $wish = '' === self::said( $record )['chose']; return ( $wish ? 'Asked for: ' : ( $bare ? '' : 'Track: ' ) ) . 'Developer'; }
}
/** No find here is a record's ID: bin/test-students-view.php holds that one. */
class WPCPM_Enrollments { const META_END = '_wpcpm_enr_end'; const FIELDS = array( 'mailed' => '_wpcpm_enr_mailed' ); public static function find_by_key( $key ) { return 0; } }
class WPCPM_Program {
	public static function labels() { return array( 'dev' => 'Developer' ); }
	public static function hours_text( $hours, $status = '' ) { return $hours . ' of 150'; }
}
class WPCPM_Tracks { public static function live() { return array( 'dev' => array( 'key' => 'track-dev', 'label' => 'Developer' ) ); } }
class WPCPM_Students_Sync {
	const META_PENDING = 'wpcpm_student_pending';
	public static function send_invite( $id ) { $GLOBALS['sent'][] = (int) $id; return $GLOBALS['send_answer'] ?? true; }
}
class WPCPM_Accounts_Table { public static function selected_sentence( array $detail ) { return 'Queued ' . $detail['queued'] . ', resend ' . (int) $detail['resend'] . '.'; } }
/** The mail's queue: it takes whom `queue_refuses` does not name; all of them refused reads as a busy moment. */
class WPCPM_Students_Table {
	public static function queue_ticked( array $ids, $resend ) {
		$took                    = array_values( array_diff( $ids, $GLOBALS['queue_refuses'] ?? array() ) );
		$GLOBALS['queued'][]     = array( $ids, $resend );
		$sent                    = array_intersect( $took, $GLOBALS['queue_sends'] ?? array() );
		$GLOBALS['invite_queue'] = array_merge( $GLOBALS['invite_queue'] ?? array(), array_diff( $took, $sent ) );
		foreach ( $sent as $id ) { $GLOBALS['umeta'][ $id ][ array_values( WPCPM_Mail::STAMPS )[0] ] = time(); }
		return $took ? array( 'invites-queued', array( 'queued' => count( $took ), 'resend' => $resend ) ) : array( 'invites-busy', array( 'resend' => $resend ) );
	}
}
function wpcpm_load_accounts_tables() {}
function metadata_exists( $type, $id, $key ) { return isset( $GLOBALS['umeta'][ (int) $id ][ $key ] ); }
function cache_users( $ids ) { $GLOBALS['cached'][] = count( $ids ); }
function get_users( $args = array() ) { return array_values( array_map( static function ( $u ) { return (int) $u->ID; }, array_filter( $GLOBALS['users'], static function ( $u ) use ( $args ) { return in_array( $args['role'], $u->roles, true ); } ) ) ); }
function wp_verify_nonce( $nonce, $action ) { return 'nonce-' . $action === $nonce; }
function wp_nonce_ays( $action ) { throw new Exception( 'ays:' . $action ); }
function nocache_headers() {}

require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-assigned.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-invites.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-bulk.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-bulk-screen.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-bulk.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-bulk-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-view.php';

class_alias( 'WPCPM_Student_Invites', 'Invites' );
class_alias( 'WPCPM_Students_View', 'View' );

const HERE = 'https://example.test/administrator-dashboard/?wpcpm_view=students';
$GLOBALS['views'] = array( 'students' );

/** An enrollment's row of the list view. */
function enrollment( $key, $user, $name, $state = 'enrolled', array $more = array() ) {
	return $more + array( 'key' => $key, 'post_id' => abs( crc32( $key ) ) % 100000 + 1, 'user_id' => $user, 'name' => $name, 'email' => $key . '@example.test', 'username' => $key, 'track' => 'track-dev', 'state' => $state, 'institution' => S, 'mentor' => 'mentor-one', 'start' => '2026-09-01', 'hours' => '10' );
}
/** A student's account. */
function student( $id, $name, $invited = '', array $roles = array( 'wpcpm_student' ) ) {
	$GLOBALS['users'][ $id ]        = new WP_User( $id, $name, 'user' . $id . '@example.test' );
	$GLOBALS['users'][ $id ]->roles = $roles;
	$GLOBALS['umeta'][ $id ]        = $invited ? array( 'wpcpm_student_invited' => strtotime( $invited . ' 10:00:00 UTC' ) ) : array();
}
/** Ada and Bob never invited, Bob with an older enrollment; Cid invited; Dan in the queue; Eve held; Fay has no account; Gus is no student any more; Hal, never invited, left. */
function here() {
	fresh();
	foreach ( array_keys( $GLOBALS['users'] ) as $id ) { if ( $id >= 200 ) { unset( $GLOBALS['users'][ $id ] ); } }
	student( 201, 'Example Ada' );
	student( 202, 'Example Bob' );
	student( 203, 'Example Cid', '2026-09-03' );
	student( 204, 'Example Dan' );
	student( 205, 'Example Eve' );
	student( 207, 'Example Gus', '', array( 'subscriber' ) );
	student( 208, 'Example Hal' );
	student( 209, 'Example Ida', '2026-09-10' );
	$GLOBALS['enrollments']  = array(
		enrollment( 'ada', 201, 'Example Ada' ),
		enrollment( 'bob', 202, 'Example Bob' ),
		enrollment( 'bob-old', 202, 'Example Bob', 'graduated', array( 'start' => '2025-09-01' ) ),
		enrollment( 'cid', 203, 'Example Cid' ),
		enrollment( 'dan', 204, 'Example Dan' ),
		enrollment( 'eve', 205, 'Example Eve' ),
		enrollment( 'fay', 0, 'Example Fay', 'registered' ),
		enrollment( 'gus', 207, 'Example Gus' ),
		enrollment( 'hal', 208, 'Example Hal', 'dropped_out' ),
		enrollment( 'ida', 209, 'Example Ida' ),
	);
	$GLOBALS['on_site']      = true;
	$GLOBALS['invite_queue'] = array( 204 );
	$GLOBALS['invite_held']  = array( 205 );
	$GLOBALS['sent']         = array();
	$GLOBALS['queued']       = array();
	$GLOBALS['mailed']       = array();
	$GLOBALS['performed']    = array();
	$GLOBALS['refuse']       = array();
	$GLOBALS['batches']      = 0;
	$GLOBALS['said']         = array();
	$GLOBALS['history_reads'] = array();
	unset( $GLOBALS['send_answer'], $GLOBALS['queue_answer'], $GLOBALS['invite_run'], $GLOBALS['invite_progress'] );
}
/** The view for one reader, as a request of its own. */
function page( array $get = array(), $uid = 7 ) {
	$GLOBALS['uid'] = (int) $uid;
	$_GET           = $get;
	View::forget();
	Invites::forget();
	WPCPM_UI::enter( 'administrator' );
	ob_start();
	View::render( array( 'page_name' => '<h1 class="wpcpm-head__eyebrow">Administrator Dashboard</h1>', 'messages' => static function () { echo '<!--messages-->'; } ) );
	$html = (string) ob_get_clean();
	WPCPM_UI::leave();
	$_GET = array();
	return $html;
}
/** The table's rows: the words of each cell, the box's label left out. */
function rows_in( $html ) {
	$out  = array();
	$body = (string) strstr( (string) strstr( $html . '</table>', '</table>', true ), '<tbody' );
	preg_match_all( '#<tr[^>]*>(.*?)</tr>#s', $body, $m );
	foreach ( $m[1] as $row ) {
		preg_match_all( '#<t[hd][^>]*>(.*?)</t[hd]>#s', $row, $cells );
		$out[] = array_map( static function ( $c ) { return plain( preg_replace( '#<label class="wpcpm-ui-pick">.*?</label>#s', '', $c ) ); }, $cells[1] );
	}
	return $out;
}
/** The headings: each is printed twice, its sorting link and the plain word a narrow screen keeps, so half of it is read. */
function heads_in( $html ) {
	preg_match_all( '#<th scope="col"[^>]*>(.*?)</th>#s', $html, $m );
	return array_map( static function ( $head ) { $words = plain( $head ); $half = trim( substr( $words, 0, (int) ( strlen( $words ) / 2 ) ) ); return $half . ' ' . $half === $words ? $half : $words; }, $m[1] );
}
/** The boxes, in the order drawn: value, then on, off or a blank. */
function boxes( $html ) {
	preg_match_all( '#<input type="checkbox" class="wpcpm-ui-pick__box" form="([^"]*)" name="([^"]*)" value="([^"]*)"( disabled| checked)?>#', $html, $m, PREG_SET_ORDER );
	return array_map( static function ( $one ) { return $one[3] . ' ' . trim( $one[4] ?? '' ); }, $m );
}
/** The fields of the posting form that holds some words, and the form as drawn. */
function form_with( $html, $words ) {
	foreach ( explode( '<form ', $html ) as $piece ) {
		$piece = (string) strstr( $piece . '</form>', '</form>', true );
		if ( has( plain( '<form ' . $piece ), $words ) && has( $piece, 'admin-post.php' ) && has( $piece, 'method="post"' ) ) { return array( as_drawn( '<form ' . $piece . '</form>' ), '<form ' . $piece ); }
	}
	return array( null, '' );
}
/** A press; `$yes` answers its question. */
function press( array $fields, $yes = true, $uid = 7 ) {
	$GLOBALS['uid'] = (int) $uid;
	View::forget();
	Invites::forget();
	$_POST = $fields + ( $yes ? array( WPCPM_Request::CONFIRMED => WPCPM_Request::CONFIRMED_VALUE ) : array() );
	try { Invites::handle(); } catch ( Exception $e ) { $_POST = array(); return $e->getMessage(); }
	$_POST = array();
	return 'came back';
}
/** The outcome the next page prints. */
function said() { return preg_match( '#<p class="wpcpm-dashboard__message[^>]*>(.*?)</p>#s', page(), $m ) ? plain( $m[1] ) : ''; }
