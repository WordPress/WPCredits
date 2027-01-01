<?php
/**
 * The invented mentors the suites of the Administrator Dashboard's Mentors view share: nine mentors, their accounts, their
 * invitations and when they were last seen, the page as one request draws it, and a press. `here()` puts them back.
 *
 * @package WPCreditsProgramManager
 */

require __DIR__ . '/talks-world.php';
require __DIR__ . '/list-helpers.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-list-state.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-sign-ins.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-states.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-export.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-engagement.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-invites.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-list-invites.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-bulk.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-bulk-screen.php';

/** The record, as far as the view and the bar ask. */
class WPCPM_People {
	const SOURCE_RECORD = 'record';
	public static function on_site() { return (bool) $GLOBALS['on_site']; }
	public static function mentors( $state = '', $source = '' ) { return array_values( array_filter( $GLOBALS['mentors'], static function ( $one ) use ( $state ) { return '' === $state || $state === $one['state']; } ) ); }
}
class WPCPM_People_Views {
	public static function batch( callable $work ) { ++$GLOBALS['batches']; return $work(); }
	public static function list_view() { return array( 'mentors' => $GLOBALS['mentors'], 'enrollments' => $GLOBALS['enrollments'] ); }
}
/** The record, while it takes no change. */
class WPCPM_People_Freeze {
	public static function holds() { return ! empty( $GLOBALS['frozen'] ); }
	public static function card_line() { return 'The record is frozen.'; }
}
class WPCPM_Mentor_Records {
	const ACTIVE         = 'active';
	const INACTIVE       = 'inactive';
	const META_PROFILE   = '_wpcpm_mrec_profile';
	const META_LANGUAGES = '_wpcpm_mrec_languages';
	const META_HOURS     = '_wpcpm_mrec_hours';
}
class WPCPM_Person_Notes { const MAX_LENGTH = 40; }
/** The mentor's own page, as far as several at once ask of it: the real change is bin/test-mentor-card.php's. */
class WPCPM_Mentor_Card {
	public static function lines( $text ) { return str_replace( "\r\n", "\n", $text ); }
	public static function too_long( $note ) { return mb_strlen( trim( $note ), 'UTF-8' ) > WPCPM_Person_Notes::MAX_LENGTH; }
	public static function too_long_line() { return 'The note is too long.'; }
	public static function change_state( $key, $to, $note, $actor ) {
		$GLOBALS['changed'][] = array( $key, $to, $note, $actor );
		if ( isset( $GLOBALS['refuse'][ $key ] ) ) { return array( 'made' => false, 'said' => $GLOBALS['refuse'][ $key ] ); }
		foreach ( $GLOBALS['mentors'] as $i => $one ) { if ( $key === $one['key'] ) { $GLOBALS['mentors'][ $i ]['state'] = $to; } }
		return array( 'made' => true, 'said' => $GLOBALS['warn'][ $key ] ?? '' );
	}
	public static function render( $key, array $frame ) { echo '<!--card ' . $key . '-->'; }
}
/** The languages and the hours a week, the two metas the list reads for every record: `$GLOBALS['mentor_meta'][ key ][ post ]`. */
class Mentors_Wpdb {
	public $postmeta = 'wp_postmeta';
	public function prepare( $sql, $args ) { return $args; }
	public $asked = array();
	public function get_results( $args, $output ) {
		$this->asked[] = $args[0];
		$held          = array_intersect_key( $GLOBALS['mentor_meta'][ $args[0] ] ?? array(), array_flip( array_slice( $args, 1 ) ) );
		return array_map( static function ( $id, $value ) { return array( (string) $id, is_array( $value ) ? serialize( $value ) : (string) $value ); }, array_keys( $held ), $held );
	}
}
$GLOBALS['wpdb'] = new Mentors_Wpdb();
define( 'ARRAY_N', 'ARRAY_N' );
class WPCPM_Accounts_Table { public static function selected_sentence( array $detail ) { return 'Queued ' . $detail['queued'] . ', resend ' . (int) $detail['resend'] . '.'; } }
class WPCPM_Mentors_Table {
	public static function queue_ticked( array $ids, $resend ) {
		$took                    = array_values( array_diff( $ids, $GLOBALS['queue_refuses'] ?? array() ) );
		$GLOBALS['queued'][]     = array( $ids, $resend );
		$GLOBALS['invite_queue'] = array_merge( $GLOBALS['invite_queue'] ?? array(), $took );
		return $took ? array( 'invites-queued', array( 'queued' => count( $took ), 'resend' => $resend ) ) : array( 'invites-busy', array( 'resend' => $resend ) );
	}
}
function wpcpm_load_accounts_tables() {}
if ( ! function_exists( 'maybe_unserialize' ) ) { function maybe_unserialize( $v ) { return is_string( $v ) && 1 === preg_match( '/^a:\d+:\{/', $v ) ? unserialize( $v ) : $v; } }
function metadata_exists( $type, $id, $key ) { return isset( $GLOBALS['umeta'][ (int) $id ][ $key ] ); }
function cache_users( $ids ) { $GLOBALS['cached'][] = count( $ids ); }
function get_users( $args = array() ) { return array_values( array_map( static function ( $u ) { return (int) $u->ID; }, array_filter( $GLOBALS['users'], static function ( $u ) use ( $args ) { return in_array( $args['role'], $u->roles, true ); } ) ) ); }
function wp_verify_nonce( $nonce, $action ) { return 'nonce-' . $action === $nonce; }
function wp_nonce_ays( $action ) { throw new Exception( 'ays:' . $action ); }
function nocache_headers() {}

require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-invites.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-bulk.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-bulk-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-view.php';

class_alias( 'WPCPM_Mentor_Invites', 'Invites' );
class_alias( 'WPCPM_Mentors_View', 'View' );
class_alias( 'WPCPM_Mentors_Bulk_View', 'Bulk' );

const HERE = 'https://example.test/administrator-dashboard/?wpcpm_view=mentors';
$GLOBALS['views'] = array( 'mentors' );

/** A mentor's row of the list view, how many current students they have, and what the engagement figures read of them. */
function mentor( $key, $user, $name, $state = 'active', $students = 0, array $more = array() ) {
	$GLOBALS['mentors'][] = array( 'key' => $key, 'post_id' => abs( crc32( $key ) ) % 100000 + 1, 'user_id' => $user, 'name' => $name, 'email' => $key . '@example.test', 'state' => $state, 'country' => $more['country'] ?? '', 'since' => $more['since'] ?? 0 );
	foreach ( array( 'languages' => WPCPM_Mentor_Records::META_LANGUAGES, 'weekly' => WPCPM_Mentor_Records::META_HOURS ) as $what => $meta ) {
		if ( isset( $more[ $what ] ) ) { $GLOBALS['mentor_meta'][ $meta ][ abs( crc32( $key ) ) % 100000 + 1 ] = $more[ $what ]; }
	}
	for ( $i = 0; $i < $students; $i++ ) { $GLOBALS['enrollments'][] = array( 'key' => $key . $i, 'mentor' => $key, 'state' => 'enrolled' ); }
	if ( $user > 0 ) {
		$GLOBALS['engaged'][] = array( 'id' => $user, 'name' => $name, 'login' => $key, 'email' => '', 'roles' => $GLOBALS['users'][ $user ]->roles, 'active' => 'active' === $state, 'students_now' => $students, 'students_past' => 0, 'last_sign_in' => (int) ( $GLOBALS['umeta'][ $user ][ WPCPM_Sign_Ins::META_SIGN_IN ] ?? 0 ), 'last_visit' => (int) ( $GLOBALS['umeta'][ $user ][ WPCPM_Sign_Ins::META_VISIT ] ?? 0 ), 'schedule_saved' => ! empty( $more['hours'] ), 'weekly_hours' => ! empty( $more['hours'] ), 'meeting_link' => false );
	}
}
/** A mentor's account: when it was invited, and when it was last seen. */
function account( $id, $name, $invited = '', $seen = 0, array $roles = array( 'wpcpm_mentor' ) ) {
	$GLOBALS['users'][ $id ]        = new WP_User( $id, $name, 'user' . $id . '@example.test' );
	$GLOBALS['users'][ $id ]->roles = $roles;
	$GLOBALS['umeta'][ $id ]        = ( $invited ? array( 'wpcpm_mentor_invited' => strtotime( $invited . ' 10:00:00 UTC' ) ) : array() ) + ( $seen ? array( WPCPM_Sign_Ins::META_VISIT => $seen ) : array() );
}
/**
 * Ana and Ben never invited; Cora invited, with a student and no weekly hours, last seen long ago; Dag in the queue; Eli
 * held; Fen has no account; Gil is an Administrator without the Mentor role; Hana inactive, invited; Ivo's account has
 * another role.
 */
function here() {
	fresh();
	foreach ( array_keys( $GLOBALS['users'] ) as $id ) { if ( $id >= 300 ) { unset( $GLOBALS['users'][ $id ] ); } }
	account( 301, 'Example Ana', '', time() - 2 * DAY_IN_SECONDS );
	account( 302, 'Example Ben' );
	account( 303, 'Example Cora', '2026-09-03', time() - 40 * DAY_IN_SECONDS );
	account( 304, 'Example Dag' );
	account( 305, 'Example Eli' );
	account( 307, 'Example Gil', '', time() - DAY_IN_SECONDS, array( 'administrator' ) );
	account( 308, 'Example Hana', '2026-09-10', time() - 50 * DAY_IN_SECONDS );
	account( 309, 'Example Ivo', '', 0, array( 'subscriber' ) );
	$GLOBALS['mentors']     = array();
	$GLOBALS['enrollments'] = array();
	$GLOBALS['engaged']     = array();
	$GLOBALS['mentor_meta'] = array();
	mentor( 'ana', 301, 'Example Ana', 'active', 2, array( 'country' => 'Polska', 'hours' => true, 'weekly' => '5', 'languages' => array( 'Portuguese (Brazil)', 'Chinese (Taiwan)', 'English', 'Italian' ) ) );
	mentor( 'ben', 302, 'Example Ben' );
	mentor( 'cora', 303, 'Example Cora', 'active', 1, array( 'weekly' => '0', 'languages' => array( 'Polish', 'English' ) ) );
	mentor( 'dag', 304, 'Example Dag', 'active', 0, array( 'hours' => true, 'weekly' => '12' ) );
	mentor( 'eli', 305, 'Example Eli' );
	mentor( 'fen', 0, 'Example Fen', 'inactive' );
	mentor( 'gil', 307, 'Example Gil', 'active', 1, array( 'weekly' => '2.5' ) );
	mentor( 'hana', 308, 'Example Hana', 'inactive' );
	mentor( 'ivo', 309, 'Example Ivo', 'inactive' );
	WPCPM_Mentor_Engagement::for_tests( array( 'accounts' => $GLOBALS['engaged'], 'notes' => array(), 'calls' => array() ) );
	$GLOBALS['on_site']      = true;
	$GLOBALS['invite_queue'] = array( 304 );
	$GLOBALS['invite_held']  = array( 305 );
	$GLOBALS['queued']       = array();
	$GLOBALS['changed']      = array();
	$GLOBALS['refuse']       = array();
	$GLOBALS['warn']         = array();
	$GLOBALS['batches']      = 0;
	$GLOBALS['frozen']       = false;
	$GLOBALS['mentors_invited'] = array();
	unset( $GLOBALS['send_answer'], $GLOBALS['queue_refuses'], $GLOBALS['invite_run'], $GLOBALS['invite_progress'] );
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
/** One of the bar's two presses, as its form is drawn; `$over` over its fields. */
function bulk_press( $method, $html, $words, array $over, $uid = 7 ) {
	list( $fields ) = form_with( $html, $words );
	View::forget();
	Invites::forget();
	return posted( array( 'Bulk', $method ), $over + (array) $fields, $uid );
}
/** A press of the bar. */
function check( $action, array $keys, array $list = array( 'wpcpm_mentors_show' => 'all' ), $uid = 7 ) {
	return bulk_press( 'handle_check', page( $list, $uid ), 'several mentors at once', array( Bulk::name( 'do' ) => $action, Bulk::name( 'selected' ) => $keys ), $uid );
}
/** The page a press of the bar opens. */
function opened( $action, array $keys, array $list = array( 'wpcpm_mentors_show' => 'all' ) ) { return page( way( check( $action, $keys, $list ) ) ); }
