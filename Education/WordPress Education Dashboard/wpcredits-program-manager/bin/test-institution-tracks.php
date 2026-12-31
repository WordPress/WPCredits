<?php
/**
 * The tracks an institution offers (registration track question, task 1): the list kept on the
 * institution's record, what of it the site runs, whether the form asks, the text written for an
 * answer, and the one audited way to change the list.
 *
 * What is pinned here and why:
 *
 * - **Kept by status, shown by name, in the Track Builder's order.** `runnable()` is the stored
 *   statuses the site runs today, in `WPCPM_Program::labels()` order, not the order they were saved in.
 * - **What a save keeps is what is ticked on the page.** A track the site stopped running stays in the stored list, where
 *   `runnable()` leaves it out, until the school answers or an Administrator changes a tick: then it is off the list, and
 *   is not ticked when it is published again. An Administrator's save that changes no tick writes nothing.
 * - **A new student can join what Enroll students offers.** `joinable()` is `WPCPM_Institutions::offered_programs()`,
 *   the plugin's own, on a site that keeps the record and on one that does not.
 * - **Every school has tracks to choose from.** `choices()` is the institution's own list once the school itself has
 *   answered, one track included, and before that when two or more of its tracks can be joined; every track a new
 *   student can join otherwise. `own_lists()` says the first for many
 *   institutions from one read. A track for ticked schools only (`WPCPM_Track_Choice`) is shown where it is ticked, and
 *   nowhere else.
 * - **An answer is one of those, or "Not sure yet".** Anything else is null.
 * - **A change is audited once, and an unchanged save writes nothing.** A record the site cannot keep
 *   is an error and no row of history.
 * - **The school answers for itself** (1.123.165). A representative ticks at least one track; a list the school saves as
 *   it is counts as its answer too; and a list changed after the page was drawn is not overwritten, whoever saves it.
 *
 * Run from the plugin root:  php bin/test-institution-tracks.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/' );
define( 'WPCPM_VERSION', 'test' );

$GLOBALS['posts']        = array();
$GLOBALS['pmeta']        = array();
$GLOBALS['next_id']      = 100;
$GLOBALS['record_fails'] = '';
$GLOBALS['labels']       = array();
$GLOBALS['opts']         = array();
$GLOBALS['settings']     = array();

class WP_Error {
	public $code = '';
	public $message = '';
	public $data = null;
	public function __construct( $c = '', $m = '', $d = null ) { $this->code = $c; $this->message = $m; $this->data = $d; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
}

class WP_Post {
	public $ID = 0, $post_type = 'post', $post_status = 'draft', $post_title = '', $post_name = '', $post_author = 0, $post_content = '';
}

class WP_User {
	public $display_name = '', $user_login = '';
}

function is_wp_error( $t ) { return $t instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; }
function add_action( $h, $c, $p = 10, $a = 1 ) {}
function register_post_type( $t, $a = array() ) {}
function wp_date( $f, $t = null, $z = null ) { return gmdate( $f, null === $t ? 1788322400 : (int) $t ); }
function absint( $v ) { return abs( (int) $v ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function wp_slash( $v ) { return is_array( $v ) ? array_map( 'wp_slash', $v ) : ( is_string( $v ) ? addslashes( $v ) : $v ); }
function wp_unslash( $v ) { return is_array( $v ) ? array_map( 'wp_unslash', $v ) : ( is_string( $v ) ? stripslashes( $v ) : $v ); }
function apply_filters( $hook, $value ) { return 'wpcpm_program_labels' === $hook ? $GLOBALS['labels'] : $value; }

require_once __DIR__ . '/stubs/cleaners.php';
require_once __DIR__ . '/stubs/specialchars.php';

function wp_cache_delete( $key, $group = '' ) { return true; }
function get_option( $name, $default = false ) { return array_key_exists( $name, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $name ] : $default; }
function update_meta_cache( $type, $ids ) { return array(); }

function wp_insert_post( $postarr, $wp_error = false ) {
	$postarr = wp_unslash( $postarr );

	if ( 'post' === $GLOBALS['record_fails'] && 'wpcpm_inst_record' === ( isset( $postarr['post_type'] ) ? $postarr['post_type'] : '' ) ) {
		return new WP_Error( 'db_insert_error', 'Could not insert post into the database.' );
	}

	$id   = $GLOBALS['next_id']++;
	$post = new WP_Post();

	$post->ID           = $id;
	$post->post_type    = isset( $postarr['post_type'] ) ? $postarr['post_type'] : 'post';
	$post->post_status  = isset( $postarr['post_status'] ) ? $postarr['post_status'] : 'draft';
	$post->post_title   = isset( $postarr['post_title'] ) ? $postarr['post_title'] : '';
	$post->post_content = isset( $postarr['post_content'] ) ? $postarr['post_content'] : '';
	$post->post_author  = isset( $postarr['post_author'] ) ? (int) $postarr['post_author'] : 0;

	$GLOBALS['posts'][ $id ] = $post;

	return $id;
}
// As core's update: the fields given set on the post already there, unslashed as the insert unslashes them. Since
// eraser fix 7 a history row's words are written by one, after the key that lists the row.
function wp_update_post( $postarr, $wp_error = false ) {
	$postarr = wp_unslash( $postarr );

	foreach ( array( 'post_title', 'post_content', 'post_status' ) as $field ) {
		if ( isset( $GLOBALS['posts'][ (int) $postarr['ID'] ], $postarr[ $field ] ) ) {
			$GLOBALS['posts'][ (int) $postarr['ID'] ]->$field = $postarr[ $field ];
		}
	}

	return (int) $postarr['ID'];
}
function get_post_time( $format, $gmt, $post ) { return $GLOBALS['times'][ $post->ID ] ?? 1788322400; }
function get_userdata( $id ) {
	if ( ! isset( $GLOBALS['users'][ (int) $id ] ) ) { return false; }
	$user = new WP_User();
	$user->display_name = $GLOBALS['users'][ (int) $id ];
	return $user;
}
function get_post( $id ) { return isset( $GLOBALS['posts'][ (int) $id ] ) ? $GLOBALS['posts'][ (int) $id ] : null; }
function get_post_meta( $id, $key = '', $single = false ) { return isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $key ] : ''; }
function update_post_meta( $id, $key, $value ) {
	if ( '_wpcpm_inst_answers' === $key && 'meta' === $GLOBALS['record_fails'] ) {
		return false;
	}

	$GLOBALS['pmeta'][ (int) $id ][ $key ] = wp_unslash( $value );

	return true;
}
function get_posts( $args = array() ) {
	$out = array();

	// How often the history is asked for.
	if ( WPCPM_Institution_Audit::POST_TYPE === ( $args['post_type'] ?? '' ) ) { $GLOBALS['log_queries'] = ( $GLOBALS['log_queries'] ?? 0 ) + 1; }

	foreach ( $GLOBALS['posts'] as $post ) {
		if ( isset( $args['post_type'] ) && $post->post_type !== $args['post_type'] ) { continue; }
		if ( isset( $args['post_status'] ) && ! in_array( $post->post_status, (array) $args['post_status'], true ) ) { continue; }
		if ( isset( $args['meta_key'] ) && (string) get_post_meta( $post->ID, $args['meta_key'], true ) !== (string) $args['meta_value'] ) { continue; }
		$out[] = $post;
	}

	// The history asks newest first, a shared second broken by the ID.
	if ( isset( $args['orderby']['date'] ) ) {
		usort( $out, function ( $a, $b ) { return array( get_post_time( 'U', true, $b ), $b->ID ) <=> array( get_post_time( 'U', true, $a ), $a->ID ); } );
	}

	if ( isset( $args['numberposts'] ) && (int) $args['numberposts'] > 0 ) { $out = array_slice( $out, 0, (int) $args['numberposts'] ); }

	return 'ids' === ( isset( $args['fields'] ) ? $args['fields'] : '' ) ? array_map( function ( $p ) { return $p->ID; }, $out ) : $out;
}

class WPCPM_Mentors_Sync {
	public static function is_record_id( $value ) { return (bool) preg_match( '/^rec[A-Za-z0-9]{14}$/', trim( (string) $value ) ); }
}

class WPCPM_Airtable {
	public static function is_record_id( $value ) { return is_scalar( $value ) && 1 === preg_match( '/^rec[A-Za-z0-9]{14}$/', trim( (string) $value ) ); }
}

class WPCPM_Settings {
	public static function get_value( $key, $fallback = null ) { return $GLOBALS['settings'][ $key ] ?? $fallback; }
}

class WPCPM_Student_Registration_Form {
	const CONTACT = 'education@wordpressfoundation.org';
}

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-program.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-audit.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-policy.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-record.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-history.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tracks/class-wpcpm-track-choice.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-tracks.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-module.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sync-module.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/trait-wpcpm-accounts-screen.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions.php';

/** Who keeps the students' record: the site, unless a check says Airtable. */
final class WPCPM_People {
	public static function on_site(): bool { return empty( $GLOBALS['airtable_keeps'] ); }
}

/** The tracks the Track Builder keeps, on the site or off it, as a check sets them: post ID => definition. */
final class WPCPM_Track_Store {
	public static function all_ids() { return array_keys( $GLOBALS['kept_tracks'] ); }
	public static function get( $post_id ) { return $GLOBALS['kept_tracks'][ $post_id ] ?? null; }
}
/** The live tracks, status => row: each track of the site's list, its post one hundred and its place in it. */
final class WPCPM_Tracks {
	public static function live() {
		$rows = array();
		foreach ( array_keys( $GLOBALS['labels'] ) as $place => $status ) { $rows[ $status ] = array( 'key' => 'track-' . $place, 'post' => 100 + $place ); }
		return $rows;
	}
	public static function confirmed_automation_statuses() { return array(); }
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

const REC   = 'recINSTITUTION001';
const OTHER = 'recINSTITUTION002';

const FOUR = array(
	'In Sensei'       => 'WordPress Credits Program 150h',
	'In Sensei 50h'   => 'WordPress Credits Program 50h',
	'Designer Track'  => 'Designer Track',
	'Developer Track' => 'Developer Track',
);

function reset_world() {
	$GLOBALS['posts']        = array();
	$GLOBALS['pmeta']        = array();
	$GLOBALS['next_id']      = 100;
	$GLOBALS['record_fails'] = '';
	$GLOBALS['labels']       = FOUR;
	$GLOBALS['kept_tracks']  = array();
	foreach ( array_keys( FOUR ) as $place => $status ) { $GLOBALS['kept_tracks'][ 100 + $place ] = array( 'key' => 'track-' . $place, 'status' => $status, 'label' => FOUR[ $status ] ); }
	$GLOBALS['opts']         = array();
	$GLOBALS['times']        = array();
	$GLOBALS['users']        = array();
}

/** Say that some of the site's tracks are only for students at schools that have them ticked. */
function ticked_only( array $statuses ) {
	$posts = array_column( array_intersect_key( WPCPM_Tracks::live(), array_flip( $statuses ) ), 'post' );

	$GLOBALS['opts'][ WPCPM_Track_Choice::OPTION ] = $posts;
}

function audit_rows( $record = REC ) {
	$rows = array();

	foreach ( $GLOBALS['posts'] as $post ) {
		if ( 'wpcpm_audit_entry' === $post->post_type && $record === get_post_meta( $post->ID, '_wpcpm_log_institution', true ) ) {
			$rows[] = $post;
		}
	}

	return $rows;
}

echo "\n-- the constants -------------------------------------------------------\n";

ck( 'the key in the institution record', WPCPM_Institution_Tracks::RECORD_KEY, 'tracks_offered' );
ck( 'the audit kind', WPCPM_Institution_Tracks::LOG_SAVED, 'tracks_saved' );
ck( 'the posted value of Not sure yet', WPCPM_Institution_Tracks::NOT_SURE, 'not-sure' );
ck( 'the text written for it', WPCPM_Institution_Tracks::NOT_SURE_TEXT, 'Not sure yet' );

echo "\n-- reading --------------------------------------------------------------\n";

reset_world();

ck( 'no record: nothing stored', WPCPM_Institution_Tracks::stored( REC ), array() );
ck( 'a bad ID: nothing stored', WPCPM_Institution_Tracks::stored( 'nope' ), array() );
ck( 'a bad ID: nothing runnable', WPCPM_Institution_Tracks::runnable( 'nope' ), array() );
ck( 'a bad ID, or none picked yet: every track a new student can join', array( WPCPM_Institution_Tracks::choices( 'nope' ), WPCPM_Institution_Tracks::choices( '' ) ), array( FOUR, FOUR ) );
ck( 'a bad ID cannot be saved', WPCPM_Institution_Tracks::save( 'nope', array( 'In Sensei' ), 7 ), false );

echo "\n-- saving ---------------------------------------------------------------\n";

ck( 'a changed list is saved', WPCPM_Institution_Tracks::save( REC, array( 'Developer Track', 'In Sensei 50h' ), 7 ), true );
ck( 'the list is kept, in labels order', WPCPM_Institution_Tracks::stored( REC ), array( 'In Sensei 50h', 'Developer Track' ) );
ck(
	'runnable is the stored statuses by name, in labels order',
	WPCPM_Institution_Tracks::runnable( REC ),
	array( 'In Sensei 50h' => 'WordPress Credits Program 50h', 'Developer Track' => 'Developer Track' )
);
ck( 'two runnable tracks: its students choose among those, in labels order', WPCPM_Institution_Tracks::choices( REC ), array( 'In Sensei 50h' => 'WordPress Credits Program 50h', 'Developer Track' => 'Developer Track' ) );
ck( 'one audit row', count( audit_rows() ), 1 );

$row = audit_rows()[0];
ck(
	'the row: kind, institution, subject, actor, ground, evidence',
	array(
		get_post_meta( $row->ID, '_wpcpm_log_kind', true ),
		get_post_meta( $row->ID, '_wpcpm_log_institution', true ),
		get_post_meta( $row->ID, '_wpcpm_log_subject', true ),
		(int) get_post_meta( $row->ID, '_wpcpm_log_actor', true ),
		get_post_meta( $row->ID, '_wpcpm_log_ground', true ),
		get_post_meta( $row->ID, '_wpcpm_log_evidence', true ),
	),
	array( 'tracks_saved', REC, REC, 7, 'manager', 'index' )
);
ck( 'the row holds the new list', get_post_meta( $row->ID, '_wpcpm_log_data', true ), array( 'statuses' => array( 'In Sensei 50h', 'Developer Track' ) ) );
ck( 'the message names the tracks by name', $row->post_content, 'Tracks offered were set: WordPress Credits Program 50h, Developer Track.' );

ck( 'the same list again changes nothing', WPCPM_Institution_Tracks::save( REC, array( 'Developer Track', 'In Sensei 50h' ), 7 ), false );
ck( 'and writes no second row', count( audit_rows() ), 1 );

reset_world();
ck( 'a status the site does not run is dropped', WPCPM_Institution_Tracks::save( REC, array( 'In Sensei', 'Made Up' ), 7 ), true );
ck( 'only the run track is stored', WPCPM_Institution_Tracks::stored( REC ), array( 'In Sensei' ) );

reset_world();
WPCPM_Institution_Tracks::save( REC, array( 'Designer Track', 'Developer Track' ), 7 );
ck( 'the message in labels order', audit_rows()[0]->post_content, 'Tracks offered were set: Designer Track, Developer Track.' );
ck( 'an empty list clears the list', WPCPM_Institution_Tracks::save( REC, array(), 7 ), true );
ck( 'nothing stored after it', WPCPM_Institution_Tracks::stored( REC ), array() );
ck( 'the clear is audited in words', audit_rows()[1]->post_content, 'Tracks offered were cleared.' );
ck( 'an empty list again changes nothing', WPCPM_Institution_Tracks::save( REC, array(), 7 ), false );
ck( 'and writes no row', count( audit_rows() ), 2 );
ck( 'an institution with no record saving nothing makes no record post', count( array_filter( $GLOBALS['posts'], function ( $p ) { return 'wpcpm_inst_record' === $p->post_type; } ) ), 1 );

echo "\n-- a track the site stops running --------------------------------------\n";

reset_world();
WPCPM_Institution_Tracks::save( REC, array( 'Designer Track', 'Developer Track' ), 7 );
unset( $GLOBALS['labels']['Designer Track'] );

ck( 'unpublished: left out of runnable', WPCPM_Institution_Tracks::runnable( REC ), array( 'Developer Track' => 'Developer Track' ) );
ck( 'unpublished: still stored', WPCPM_Institution_Tracks::stored( REC ), array( 'Designer Track', 'Developer Track' ) );
ck( 'unpublished: fewer than two left, every track a new student can join, without the one unpublished', WPCPM_Institution_Tracks::choices( REC ), $GLOBALS['labels'] );

reset_world();
WPCPM_Institution_Tracks::save( REC, array( 'Designer Track' ), 7 );
unset( $GLOBALS['labels']['Designer Track'] );
ck( 'an Administrator changes a tick: what is ticked is kept, and nothing else', array( WPCPM_Institution_Tracks::save( REC, array( 'In Sensei' ), 7 ), WPCPM_Institution_Tracks::stored( REC ) ), array( true, array( 'In Sensei' ) ) );
$GLOBALS['labels'] = FOUR;
ck( 'published again, the other is not ticked', WPCPM_Institution_Tracks::runnable( REC ), array( 'In Sensei' => 'WordPress Credits Program 150h' ) );

// A kept track the site does not run stands where it was: the same tracks in another order are no change (review of 1.123.165).
reset_world();
WPCPM_Institution_Tracks::save( REC, array( 'Designer Track', 'Developer Track' ), 3, 'member' );
unset( $GLOBALS['labels']['Designer Track'] );
$drawn = WPCPM_Institution_Tracks::drawn( REC );
ck( 'a track goes off the site, and an Administrator saves the page as it is: nothing changes, in the list, its order, who set it or the history', array( WPCPM_Institution_Tracks::save( REC, array( 'Developer Track' ), 7, 'manager', $drawn ), WPCPM_Institution_Tracks::stored( REC ), WPCPM_Institution_Tracks::said( REC )['by'], count( audit_rows() ) ), array( false, array( 'Designer Track', 'Developer Track' ), 'school', 1 ) );
ck( 'so the page of a second person, opened before that save, is not refused', WPCPM_Institution_Tracks::save( REC, array( 'In Sensei', 'Developer Track' ), 4, 'member', $drawn ), true );
reset_world();
WPCPM_Institution_Tracks::save( REC, array( 'Designer Track', 'Developer Track' ), 3, 'member' );
unset( $GLOBALS['labels']['Designer Track'] );
$drawn = WPCPM_Institution_Tracks::drawn( REC );
ck( 'nor is it when the first was of the school, and took the track off the site off the list: the second page showed the same ticks', array( WPCPM_Institution_Tracks::save( REC, array( 'Developer Track' ), 3, 'member', $drawn ), WPCPM_Institution_Tracks::save( REC, array( 'In Sensei', 'Developer Track' ), 4, 'member', $drawn ), WPCPM_Institution_Tracks::stored( REC ) ), array( true, true, array( 'In Sensei', 'Developer Track' ) ) );
$GLOBALS['labels'] = FOUR;
$rows              = count( audit_rows() );
ck( 'published again, the page saved as it is changes nothing either', array( WPCPM_Institution_Tracks::save( REC, array( 'In Sensei', 'Developer Track' ), 7 ), count( audit_rows() ) - $rows ), array( false, 0 ) );

echo "\n-- what a student chooses from ------------------------------------------\n";

reset_world();
ck( 'no track ticked: every track a new student can join, in labels order', WPCPM_Institution_Tracks::choices( REC ), FOUR );
WPCPM_Institution_Tracks::save( REC, array( 'In Sensei' ), 7 );
ck( 'one track ticked: the same, since a school with one ticked may offer more', WPCPM_Institution_Tracks::choices( REC ), FOUR );

WPCPM_Institution_Tracks::save( OTHER, array( 'Developer Track', 'In Sensei 50h' ), 7 );
ck(
	'the institutions with a list of their own, of many: those with two or more, each with its tracks',
	WPCPM_Institution_Tracks::own_lists( array( REC, OTHER ) ),
	array( OTHER => array( 'In Sensei 50h' => 'WordPress Credits Program 50h', 'Developer Track' => 'Developer Track' ) )
);

// The list Enroll students offers a school (`WPCPM_Institutions::offered_programs()`), so the two agree in either mode.
$GLOBALS['labels']['New Track'] = 'New Track';
$on_site                        = array( WPCPM_Institution_Tracks::joinable(), WPCPM_Institutions::offered_programs() );
$GLOBALS['airtable_keeps']      = true;
$on_airtable                    = array( WPCPM_Institution_Tracks::joinable(), WPCPM_Institutions::offered_programs() );

ck( 'a new student can join every track the site runs, as Enroll students offers them', $on_site, array( FOUR + array( 'New Track' => 'New Track' ), FOUR + array( 'New Track' => 'New Track' ) ) );
ck( 'and while Airtable keeps the record, only the ones Enroll students offers then', $on_airtable, array( FOUR, FOUR ) );

WPCPM_Institution_Tracks::save( OTHER, array( 'Developer Track', 'New Track' ), 7 );
ck( 'a ticked track Enroll students does not offer is not one of the two', array( WPCPM_Institution_Tracks::choices( OTHER ), WPCPM_Institution_Tracks::own_lists( array( OTHER ) ) ), array( FOUR, array() ) );
unset( $GLOBALS['airtable_keeps'] );

reset_world();
$GLOBALS['labels'] = array();
ck( 'a site that runs no track has none to choose from', WPCPM_Institution_Tracks::choices( REC ), array() );

echo "\n-- a track for ticked schools only --------------------------------------\n";

// Designer Track is one. The third record is of an institution with nothing ticked.
const NONE   = 'recINSTITUTION003';
const OPEN_3 = array(
	'In Sensei'       => 'WordPress Credits Program 150h',
	'In Sensei 50h'   => 'WordPress Credits Program 50h',
	'Developer Track' => 'Developer Track',
);

reset_world();
ticked_only( array( 'Designer Track' ) );
WPCPM_Institution_Tracks::save( OTHER, array( 'Developer Track' ), 7 );
ck( 'nobody sees it at a school that has not ticked it, with none ticked, with another one, or before a school is picked', array( WPCPM_Institution_Tracks::choices( NONE ), WPCPM_Institution_Tracks::choices( OTHER ), WPCPM_Institution_Tracks::choices( '' ) ), array( OPEN_3, OPEN_3, OPEN_3 ) );
WPCPM_Institution_Tracks::save( REC, array( 'Designer Track' ), 7 );
ck( 'at a school whose one ticked track it is, students see it with every track that is for every school, in labels order', WPCPM_Institution_Tracks::choices( REC ), FOUR );
ck( 'which is a list of its own, and the only one', WPCPM_Institution_Tracks::own_lists( array( REC, OTHER, NONE ) ), array( REC => FOUR ) );
WPCPM_Institution_Tracks::save( REC, array( 'Designer Track', 'Developer Track' ), 7 );
WPCPM_Institution_Tracks::save( OTHER, array( 'In Sensei', 'Developer Track' ), 7 );
ck( 'a school with two or more ticked shows those, with it or without', array( WPCPM_Institution_Tracks::choices( REC ), array_keys( WPCPM_Institution_Tracks::choices( OTHER ) ), array_map( 'array_keys', WPCPM_Institution_Tracks::own_lists( array( REC, OTHER, NONE ) ) ) ), array( array( 'Designer Track' => 'Designer Track', 'Developer Track' => 'Developer Track' ), array( 'In Sensei', 'Developer Track' ), array( OTHER => array( 'In Sensei', 'Developer Track' ), REC => array( 'Designer Track', 'Developer Track' ) ) ) );
ck( 'an answer that names it is taken where it is ticked, and nowhere else', array( WPCPM_Institution_Tracks::answer_text( REC, 'Designer Track' ), WPCPM_Institution_Tracks::answer_text( OTHER, 'Designer Track' ), WPCPM_Institution_Tracks::answer_text( NONE, 'Designer Track' ), WPCPM_Institution_Tracks::answer_text( '', 'Designer Track' ) ), array( 'Designer Track', null, null, null ) );
ck( 'what Enroll students offers a school, and what an Administrator can tick, stay every track', array( WPCPM_Institution_Tracks::joinable(), WPCPM_Institutions::offered_programs(), WPCPM_Institution_Tracks::runnable( REC ) ), array( FOUR, FOUR, array( 'Designer Track' => 'Designer Track', 'Developer Track' => 'Developer Track' ) ) );

echo "\n-- once the school has answered, its list is complete --------------------\n";

reset_world();
ticked_only( array( 'Designer Track' ) );
WPCPM_Institution_Tracks::save( REC, array( 'In Sensei' ), 3, 'member' );
WPCPM_Institution_Tracks::save( OTHER, array( 'Designer Track' ), 3, 'member' );
ck( 'one track, said by the school: its students choose that one or Not sure yet', array( WPCPM_Institution_Tracks::choices( REC ), WPCPM_Institution_Tracks::answer_text( REC, 'In Sensei' ), WPCPM_Institution_Tracks::answer_text( REC, 'Developer Track' ), WPCPM_Institution_Tracks::answer_text( REC, 'not-sure' ) ), array( array( 'In Sensei' => 'WordPress Credits Program 150h' ), 'WordPress Credits Program 150h', null, 'Not sure yet' ) );
ck( 'one that is for ticked schools only: that one alone', WPCPM_Institution_Tracks::choices( OTHER ), array( 'Designer Track' => 'Designer Track' ) );
ck( 'both are lists of their own, from the one read, and a school that said nothing has none', WPCPM_Institution_Tracks::own_lists( array( REC, OTHER, NONE ) ), array( REC => array( 'In Sensei' => 'WordPress Credits Program 150h' ), OTHER => array( 'Designer Track' => 'Designer Track' ) ) );
WPCPM_Institution_Tracks::save( REC, array( 'In Sensei', 'Designer Track' ), 3, 'member' );
ck( 'two, said by the school: those two', array_keys( WPCPM_Institution_Tracks::choices( REC ) ), array( 'In Sensei', 'Designer Track' ) );
WPCPM_Institution_Tracks::save( REC, array( 'Developer Track' ), 7, 'manager' );
ck( 'an Administrator corrects the answered list to one track: it is still complete', WPCPM_Institution_Tracks::choices( REC ), array( 'Developer Track' => 'Developer Track' ) );
WPCPM_Institution_Tracks::save( REC, array(), 7, 'manager' );
ck( 'and clears it: there is no list to choose from, so every track that is for every school, and nobody is left with nothing', array( WPCPM_Institution_Tracks::choices( REC ), WPCPM_Institution_Tracks::own_lists( array( REC ) ) ), array( OPEN_3, array() ) );
WPCPM_Institution_Tracks::save( REC, array( 'In Sensei', 'Developer Track' ), 3, 'member' );
unset( $GLOBALS['labels']['Developer Track'] );
ck( 'one of its two is no longer run: the other alone, as the school said', WPCPM_Institution_Tracks::choices( REC ), array( 'In Sensei' => 'WordPress Credits Program 150h' ) );
$GLOBALS['labels'] = FOUR + array( 'New Track' => 'New Track' );
WPCPM_Institution_Tracks::save( REC, array( 'In Sensei', 'New Track' ), 3, 'member' );
WPCPM_Institution_Tracks::save( OTHER, array( 'New Track' ), 3, 'member' );
$GLOBALS['airtable_keeps'] = true;
ck( 'while Airtable keeps the record, a ticked track no new student can join then is left out, and a school with no other shows every track for every school', array( array_keys( WPCPM_Institution_Tracks::choices( REC ) ), array_keys( WPCPM_Institution_Tracks::choices( OTHER ) ) ), array( array( 'In Sensei' ), array_keys( OPEN_3 ) ) );
unset( $GLOBALS['airtable_keeps'] );
ck( 'every ticked track of an answered school is every track: the same as the rest only when none is for ticked schools only', array( ( static function () { WPCPM_Institution_Tracks::save( REC, array_keys( $GLOBALS['labels'] ), 3, 'member' ); return array_keys( WPCPM_Institution_Tracks::own_lists( array( REC ) ) ); } )(), ( static function () { ticked_only( array() ); return WPCPM_Institution_Tracks::own_lists( array( REC ) ); } )() ), array( array( REC ), array() ) );

echo "\n-- what is said of many schools, for the list of schools ----------------\n";

reset_world();
$standing = static function ( $record = REC ) { $all = WPCPM_Institution_Tracks::standings( array( REC, OTHER, NONE, 'lead-7' ) ); return isset( $all[ $record ] ) ? array( $all[ $record ]['says'], array_keys( $all[ $record ]['tracks'] ), $all[ $record ]['who'] ) : null; };
ck( 'every school asked for is answered, one with no record too, and nothing that is no school', array_keys( WPCPM_Institution_Tracks::standings( array( REC, OTHER, NONE, 'lead-7' ) ) ), array( REC, OTHER, NONE ) );
ck( 'nothing ticked and nobody ever set it', $standing(), array( 'none', array(), '' ) );
WPCPM_Institution_Record::set( REC, array( 'tracks_offered' => array( 'Designer Track', 'In Sensei' ) ) );
ck( 'a list from before the release: by an Administrator, the only one who could; the tracks in labels order', $standing(), array( 'administrator', array( 'In Sensei', 'Designer Track' ), 'An Administrator' ) );
WPCPM_Institution_Tracks::save( REC, array( 'In Sensei' ), 7, 'manager' );
ck( 'by an Administrator since', $standing(), array( 'administrator', array( 'In Sensei' ), 'An Administrator' ) );
WPCPM_Institution_Tracks::save( REC, array( 'In Sensei' ), 3, 'member' );
ck( 'the school has answered', $standing(), array( 'school', array( 'In Sensei' ), 'The school' ) );
WPCPM_Institution_Tracks::save( REC, array( 'Designer Track' ), 7, 'manager' );
ck( 'an Administrator corrected it after: the school has answered, and who set the list says both', $standing(), array( 'school', array( 'Designer Track' ), 'An Administrator, after the school answered' ) );
WPCPM_Institution_Tracks::save( REC, array(), 7, 'manager' );
ck( 'and cleared it: none is ticked', $standing(), array( 'none', array(), 'An Administrator, after the school answered' ) );
WPCPM_Institution_Record::set( OTHER, array( 'tracks_offered' => array( 'Retired Track' ) ) );
ck( 'a track that is no longer live is not one: none is ticked', $standing( OTHER ), array( 'none', array(), 'An Administrator' ) );
// An Administrator cleared the list before the release (review of 1.123.165): the record keeps no trace of it, the history
// does, and the file says what the school's own page says.
reset_world();
foreach ( array( REC, OTHER ) as $record ) {
	WPCPM_Institution_Tracks::save( $record, array( 'In Sensei' ), 7, 'manager' );
	WPCPM_Institution_Tracks::save( $record, array(), 7, 'manager' );
	from_before( $record );
}
ck( 'cleared before the release: by an Administrator, as on the page', array( $standing(), $standing( OTHER ), WPCPM_Institution_Tracks::set_by( REC )['by'] ), array( array( 'none', array(), 'An Administrator' ), array( 'none', array(), 'An Administrator' ), 'administrator' ) );
ck( 'a school beside them that nobody ever set one for says nobody', $standing( NONE ), array( 'none', array(), '' ) );
$GLOBALS['log_queries'] = 0;
$standing();
ck( 'the history is asked once, for all the schools', $GLOBALS['log_queries'], 1 );
foreach ( array( REC, OTHER, NONE ) as $record ) { WPCPM_Institution_Record::set( $record, array( 'tracks_offered' => array( 'In Sensei' ) ) ); }
$GLOBALS['log_queries'] = 0;
$standing();
ck( 'and not at all when each has a list', $GLOBALS['log_queries'], 0 );
reset_world();
WPCPM_Institution_Tracks::save( REC, array( 'In Sensei' ), 7, 'manager' );
WPCPM_Institution_Record::set( REC, array( 'tracks_offered' => array(), 'tracks_said' => array() ) );
ck( 'the newest row holds another list than the empty one: nobody is named, as on the page', array( $standing(), WPCPM_Institution_Tracks::set_by( REC )['by'] ), array( array( 'none', array(), '' ), '' ) );
ck( 'the three choices of the field, in words', WPCPM_Institution_Tracks::standing_words(), array( 'none' => 'None ticked', 'administrator' => 'Ticked by an Administrator', 'school' => 'The school has answered' ) );

echo "\n-- the answer's text ---------------------------------------------------\n";

reset_world();
WPCPM_Institution_Tracks::save( REC, array( 'Developer Track', 'In Sensei 50h' ), 7 );
WPCPM_Institution_Tracks::save( OTHER, array( 'Designer Track' ), 7 );

ck( 'a track of the institution: its name', WPCPM_Institution_Tracks::answer_text( REC, 'Developer Track' ), 'Developer Track' );
ck( 'a track with another name: that name', WPCPM_Institution_Tracks::answer_text( REC, 'In Sensei 50h' ), 'WordPress Credits Program 50h' );
ck( 'not sure: the untranslated text', WPCPM_Institution_Tracks::answer_text( REC, 'not-sure' ), 'Not sure yet' );
ck( 'a track of another institution: null', WPCPM_Institution_Tracks::answer_text( REC, 'Designer Track' ), null );
ck( 'empty: null', WPCPM_Institution_Tracks::answer_text( REC, '' ), null );
ck( 'made up: null', WPCPM_Institution_Tracks::answer_text( REC, 'Made Up' ), null );
ck( 'not a string: null', WPCPM_Institution_Tracks::answer_text( REC, array( 'Developer Track' ) ), null );
ck( 'at an institution with one track ticked, any track a new student can join: its name', WPCPM_Institution_Tracks::answer_text( OTHER, 'In Sensei' ), 'WordPress Credits Program 150h' );

echo "\n-- the school's own answer ------------------------------------------------\n";

/** The error's code, or the answer itself when there is none. */
function save_code( $saved ) { return $saved instanceof WP_Error ? $saved->get_error_code() : $saved; }

reset_world();
ck( 'nobody has said anything: the school has not answered', WPCPM_Institution_Tracks::said( REC ), array( 'by' => '', 'on' => '', 'answered' => false ) );
ck( 'a representative with no track ticked: refused, nothing is kept and nothing is written in the history', array( save_code( WPCPM_Institution_Tracks::save( REC, array(), 3, 'member' ) ), WPCPM_Institution_Record::get( REC ), count( audit_rows() ) ), array( 'wpcpm_tracks_none', array(), 0 ) );
ck( 'nor is a track the site does not run a tick', array( save_code( WPCPM_Institution_Tracks::save( REC, array( 'Made Up' ), 3, 'member' ) ), WPCPM_Institution_Record::get( REC ) ), array( 'wpcpm_tracks_none', array() ) );
ck( 'one ticked is enough: the list is kept, as the school\'s answer', array( save_code( WPCPM_Institution_Tracks::save( REC, array( 'Designer Track', 'Made Up' ), 3, 'member' ) ), WPCPM_Institution_Tracks::stored( REC ), WPCPM_Institution_Tracks::said( REC ) ), array( true, array( 'Designer Track' ), array( 'by' => 'school', 'on' => '2026-09-02', 'answered' => true ) ) );
ck( 'the same list again from the school is its answer already: nothing is written', array( save_code( WPCPM_Institution_Tracks::save( REC, array( 'Designer Track' ), 4, 'member' ) ), count( audit_rows() ) ), array( false, 1 ) );

reset_world();
WPCPM_Institution_Tracks::save( REC, array( 'In Sensei', 'Developer Track' ), 7 );
ck( 'a list an Administrator set is not the school\'s answer', WPCPM_Institution_Tracks::said( REC ), array( 'by' => 'administrator', 'on' => '2026-09-02', 'answered' => false ) );
ck( 'the school saves it as it is: the list has not changed, and it is the school\'s answer now, with its row in the history', array( save_code( WPCPM_Institution_Tracks::save( REC, array( 'Developer Track', 'In Sensei' ), 3, 'member' ) ), WPCPM_Institution_Tracks::stored( REC ), WPCPM_Institution_Tracks::said( REC )['by'], WPCPM_Institution_Tracks::said( REC )['answered'], count( audit_rows() ) ), array( false, array( 'In Sensei', 'Developer Track' ), 'school', true, 2 ) );
ck( 'an Administrator changes it after that: the list is the Administrator\'s, and the school has still answered', array( save_code( WPCPM_Institution_Tracks::save( REC, array( 'In Sensei' ), 7, 'manager' ) ), WPCPM_Institution_Tracks::said( REC )['by'], WPCPM_Institution_Tracks::said( REC )['answered'] ), array( true, 'administrator', true ) );
ck( 'an Administrator can clear it, and the school has still answered', array( save_code( WPCPM_Institution_Tracks::save( REC, array(), 7, 'manager' ) ), WPCPM_Institution_Tracks::stored( REC ), WPCPM_Institution_Tracks::said( REC )['answered'] ), array( true, array(), true ) );

// The list holds a track the site stopped running: it is no tick.
reset_world();
WPCPM_Institution_Tracks::save( REC, array( 'Designer Track' ), 7 );
unset( $GLOBALS['labels']['Designer Track'] );
ck( 'a representative whose only ticked track is no longer run has to tick another', array( save_code( WPCPM_Institution_Tracks::save( REC, array( 'Designer Track' ), 3, 'member' ) ), WPCPM_Institution_Tracks::said( REC )['answered'] ), array( 'wpcpm_tracks_none', false ) );
// Decided after the review of 1.123.165: the school's answer holds only the tracks it could see and tick, so what an
// Administrator had ticked and the site did not run then is no part of it, and is not ticked when it comes back.
ck( 'and the one it could not see, which an Administrator had ticked, is no part of its answer', array( save_code( WPCPM_Institution_Tracks::save( REC, array( 'In Sensei' ), 3, 'member' ) ), WPCPM_Institution_Tracks::stored( REC ), audit_rows()[1]->post_content ), array( true, array( 'In Sensei' ), 'Tracks offered were set: WordPress Credits Program 150h. Designer Track was off the site, so it is no longer on the list.' ) );
$GLOBALS['labels'] = FOUR;
ck( 'published again, it is not ticked, and its students are not offered it', array( array_keys( WPCPM_Institution_Tracks::runnable( REC ) ), array_keys( WPCPM_Institution_Tracks::choices( REC ) ) ), array( array( 'In Sensei' ), array( 'In Sensei' ) ) );

reset_world();
WPCPM_Institution_Tracks::save( REC, array( 'Designer Track', 'Developer Track' ), 7 );
unset( $GLOBALS['labels']['Designer Track'] );
ck( 'the same when the school saves the page as it is: the list has lost a track, so it has changed', array( save_code( WPCPM_Institution_Tracks::save( REC, array( 'Developer Track' ), 3, 'member' ) ), WPCPM_Institution_Tracks::stored( REC ), get_post_meta( audit_rows()[1]->ID, '_wpcpm_log_data', true ) ), array( true, array( 'Developer Track' ), array( 'statuses' => array( 'Developer Track' ) ) ) );

// One rule (second review of 1.123.165): what a save keeps is what is ticked on the page, whoever ticked the rest before.
$back = static function () { $GLOBALS['labels'] = FOUR; return array_keys( WPCPM_Institution_Tracks::choices( REC ) ); };
reset_world();
WPCPM_Institution_Tracks::save( REC, array( 'Designer Track' ), 3, 'member' );
unset( $GLOBALS['labels']['Designer Track'] );
ck( 'a school asked again ticks another track: that one is its answer, and the one it had ticked before is not ticked when it comes back', array( WPCPM_Institution_Tracks::save( REC, array( 'In Sensei' ), 4, 'member', WPCPM_Institution_Tracks::drawn( REC ) ), WPCPM_Institution_Tracks::stored( REC ), $back() ), array( true, array( 'In Sensei' ), array( 'In Sensei' ) ) );
reset_world();
WPCPM_Institution_Tracks::save( REC, array( 'Designer Track', 'Developer Track' ), 3, 'member' );
unset( $GLOBALS['labels']['Designer Track'] );
ck( 'the school saves the page as it is, with its own earlier track off the site: an answer of the day, without it, once', array( WPCPM_Institution_Tracks::save( REC, array( 'Developer Track' ), 4, 'member', WPCPM_Institution_Tracks::drawn( REC ) ), WPCPM_Institution_Tracks::save( REC, array( 'Developer Track' ), 4, 'member', WPCPM_Institution_Tracks::drawn( REC ) ), count( audit_rows() ), $back() ), array( true, false, 2, array( 'Developer Track' ) ) );
reset_world();
WPCPM_Institution_Tracks::save( REC, array( 'Designer Track', 'Developer Track' ), 3, 'member' );
unset( $GLOBALS['labels']['Designer Track'] );
ck( 'an Administrator unticks the last track on the page: the list is cleared, the page says cleared, and the school that has answered is not asked again', array( WPCPM_Institution_Tracks::save( REC, array(), 7, 'manager', WPCPM_Institution_Tracks::drawn( REC ) ), WPCPM_Institution_Tracks::stored( REC ), WPCPM_Institution_Tracks::set_by( REC )['by'], WPCPM_Institution_Tracks::waiting( REC, false ), WPCPM_Institution_Tracks::waiting( REC, true ), $back() ), array( true, array(), 'administrator', array(), array(), array_keys( FOUR ) ) );

// Unticked on a page that still had its box, by the time of the save off the site: the untick is not lost.
foreach ( array( 'member', 'manager' ) as $ground ) {
	reset_world();
	WPCPM_Institution_Tracks::save( REC, array( 'Designer Track', 'Developer Track' ), 3, 'member' );
	$drawn = WPCPM_Institution_Tracks::drawn( REC );
	unset( $GLOBALS['labels']['Designer Track'] );
	ck( 'a track unticked on a page from before it went off the site is off the list, on the ' . $ground . ' ground', array( WPCPM_Institution_Tracks::save( REC, array( 'Developer Track' ), 7, $ground, $drawn ), WPCPM_Institution_Tracks::stored( REC ), $back() ), array( true, array( 'Developer Track' ), array( 'Developer Track' ) ) );
}
reset_world();
WPCPM_Institution_Tracks::save( REC, array( 'Designer Track' ), 7 );
$drawn = WPCPM_Institution_Tracks::drawn( REC );
unset( $GLOBALS['labels']['Designer Track'] );
ck( 'and so is the only one', array( WPCPM_Institution_Tracks::save( REC, array(), 7, 'manager', $drawn ), WPCPM_Institution_Tracks::stored( REC ) ), array( true, array() ) );
reset_world();
WPCPM_Institution_Tracks::save( REC, array( 'Designer Track', 'Developer Track' ), 7 );
$drawn = WPCPM_Institution_Tracks::drawn( REC );
WPCPM_Institution_Tracks::save( REC, array( 'Designer Track', 'Developer Track' ), 3, 'member' );
unset( $GLOBALS['labels']['Designer Track'] );
$held = WPCPM_Institution_Record::get( REC );
ck( 'but not over the school\'s answer, given after the Administrator opened the page: that page is refused', array( save_code( WPCPM_Institution_Tracks::save( REC, array( 'Developer Track' ), 7, 'manager', $drawn ) ), WPCPM_Institution_Record::get( REC ) === $held ), array( 'wpcpm_tracks_changed', true ) );
reset_world();
WPCPM_Institution_Tracks::save( REC, array( 'Designer Track', 'In Sensei', 'Developer Track' ), 7 );
unset( $GLOBALS['labels']['Designer Track'] );
$drawn             = WPCPM_Institution_Tracks::drawn( REC );
$GLOBALS['labels'] = array_reverse( $GLOBALS['labels'], true );
ck( 'the tracks put in another order in the Track Builder while the page is open are no untick', array( WPCPM_Institution_Tracks::save( REC, array( 'In Sensei', 'Developer Track' ), 7, 'manager', $drawn ), count( WPCPM_Institution_Tracks::stored( REC ) ) ), array( false, 3 ) );

// What a save left out is said by the track's name, never by its stored key, in the history and to the person who saved,
// in one sentence that is true beside the one before it (second review of 1.123.165).
$off = static function ( array $list, array $gone, array $ticked, $ground ) {
	reset_world();
	WPCPM_Institution_Tracks::save( REC, $list, 7 );
	foreach ( $gone as $status ) { unset( $GLOBALS['labels'][ $status ] ); }
	$says = WPCPM_Institution_Tracks::left_out_sentence( WPCPM_Institution_Tracks::off_site( REC ) );
	WPCPM_Institution_Tracks::save( REC, $ticked, 3, $ground );
	$rows = audit_rows();
	return array( end( $rows )->post_content, $says );
};
$one = 'WordPress Credits Program 150h was off the site, so it is no longer on the list.';
$two = 'WordPress Credits Program 150h, Designer Track were off the site, so they are no longer on the list.';
ck( 'the school saves its page as it is, one track off the site: the list was set, and which one is off it', $off( array( 'In Sensei', 'Developer Track' ), array( 'In Sensei' ), array( 'Developer Track' ), 'member' ), array( 'Tracks offered were set: Developer Track. ' . $one, $one ) );
ck( 'an Administrator changes a tick, two off the site', $off( array( 'In Sensei', 'Designer Track', 'Developer Track' ), array( 'In Sensei', 'Designer Track' ), array( 'In Sensei 50h' ), 'manager' ), array( 'Tracks offered were set: WordPress Credits Program 50h. ' . $two, $two ) );
ck( 'an Administrator clears the list', $off( array( 'In Sensei', 'Developer Track' ), array( 'In Sensei' ), array(), 'manager' ), array( 'Tracks offered were cleared. ' . $one, $one ) );
ck( 'nothing off the site: nothing is said of it, and the school that changes nothing kept them', $off( array( 'In Sensei', 'Developer Track' ), array(), array( 'In Sensei', 'Developer Track' ), 'member' ), array( 'The institution kept the tracks offered as they were: WordPress Credits Program 150h, Developer Track.', '' ) );
reset_world();
WPCPM_Institution_Record::set( REC, array( 'tracks_offered' => array( 'In Sensei', 'Made Up Key' ) ) );
ck( 'a track the site has no name for is said without its key', WPCPM_Institution_Tracks::left_out_sentence( WPCPM_Institution_Tracks::off_site( REC ) ), 'A track with no name on record was off the site, so it is no longer on the list.' );

// The page the list was read on (`drawn()`), posted with it.
reset_world();
WPCPM_Institution_Tracks::save( REC, array( 'In Sensei' ), 7 );
$drawn = WPCPM_Institution_Tracks::drawn( REC );
WPCPM_Institution_Tracks::save( REC, array( 'In Sensei', 'Designer Track' ), 7 );
$held = WPCPM_Institution_Record::get( REC );
ck( 'the list changed after the page was drawn: nothing is saved, for the school and for an Administrator', array( save_code( WPCPM_Institution_Tracks::save( REC, array( 'Developer Track' ), 3, 'member', $drawn ) ), save_code( WPCPM_Institution_Tracks::save( REC, array( 'Developer Track' ), 8, 'manager', $drawn ) ), save_code( WPCPM_Institution_Tracks::save( REC, array(), 8, 'manager', '' ) ), WPCPM_Institution_Record::get( REC ) === $held, count( audit_rows() ) ), array( 'wpcpm_tracks_changed', 'wpcpm_tracks_changed', 'wpcpm_tracks_changed', true, 2 ) );
ck( 'with the list as it is on the page, the same post is saved', save_code( WPCPM_Institution_Tracks::save( REC, array( 'Developer Track' ), 3, 'member', WPCPM_Institution_Tracks::drawn( REC ) ) ), true );
$drawn = WPCPM_Institution_Tracks::drawn( REC );
WPCPM_Institution_Tracks::save( REC, array( 'In Sensei' ), 7 );
ck( 'a post of the very list that is kept now loses nobody\'s ticks, so it is not refused', array( save_code( WPCPM_Institution_Tracks::save( REC, array( 'In Sensei' ), 3, 'member', $drawn ) ), WPCPM_Institution_Tracks::said( REC )['by'] ), array( false, 'school' ) );
// A track is published again while the page is open: the page had no box for it, so a save would lose the tick.
reset_world();
WPCPM_Institution_Tracks::save( REC, array( 'In Sensei', 'Designer Track' ), 7 );
unset( $GLOBALS['labels']['Designer Track'] );
$drawn             = WPCPM_Institution_Tracks::drawn( REC );
$GLOBALS['labels'] = FOUR;
ck( 'a ticked track published again after the page was drawn is not lost by a page that had no box for it', array( save_code( WPCPM_Institution_Tracks::save( REC, array( 'In Sensei', 'Developer Track' ), 3, 'member', $drawn ) ), WPCPM_Institution_Tracks::stored( REC ) ), array( 'wpcpm_tracks_changed', array( 'In Sensei', 'Designer Track' ) ) );

// The school answers with the very list the page showed (review of 1.123.165): the rule the Administrator read over the
// boxes is no longer the one that holds, so a change from that page is not saved over the answer.
reset_world();
WPCPM_Institution_Tracks::save( REC, array( 'In Sensei', 'Designer Track' ), 7 );
$drawn = WPCPM_Institution_Tracks::drawn( REC );
WPCPM_Institution_Tracks::save( REC, array( 'In Sensei', 'Designer Track' ), 3, 'member', $drawn );
$held   = WPCPM_Institution_Record::get( REC );
$behind = WPCPM_Institution_Tracks::save( REC, array( 'In Sensei' ), 7, 'manager', $drawn );
ck( 'the school answered after the page was opened, with the same tracks: a change from that page is not saved, and its students keep the choice the school gave them', array( save_code( $behind ), WPCPM_Institution_Record::get( REC ) === $held, array_keys( WPCPM_Institution_Tracks::choices( REC ) ) ), array( 'wpcpm_tracks_changed', true, array( 'In Sensei', 'Designer Track' ) ) );
ck( 'the refusal is true of a list that was only confirmed too', $behind instanceof WP_Error ? $behind->get_error_message() : $behind, 'Nothing was saved, because this list was changed or confirmed, or the tracks on the site changed, after you opened the page. It is shown here as it is now. Check it and save again.' );
ck( 'the page saved as it is overwrites nothing, so it is not refused', WPCPM_Institution_Tracks::save( REC, array( 'In Sensei', 'Designer Track' ), 7, 'manager', $drawn ), false );
ck( 'from the page as it is now the same change is saved', WPCPM_Institution_Tracks::save( REC, array( 'In Sensei' ), 7, 'manager', WPCPM_Institution_Tracks::drawn( REC ) ), true );
$drawn = WPCPM_Institution_Tracks::drawn( REC );
WPCPM_Institution_Tracks::save( REC, array( 'In Sensei' ), 3, 'member' );
ck( 'nor is one saved over the school\'s word on a list an Administrator corrected, which it had answered before', save_code( WPCPM_Institution_Tracks::save( REC, array( 'Developer Track' ), 7, 'manager', $drawn ) ), 'wpcpm_tracks_changed' );

// A track goes off the site between the tick and the save (review of 1.123.165): the page says that, whether another one
// was ticked beside it or not, and keeps nothing, so nobody's answer is half of what they ticked.
reset_world();
WPCPM_Institution_Tracks::save( REC, array( 'In Sensei' ), 7 );
$drawn = WPCPM_Institution_Tracks::drawn( REC );
$held  = WPCPM_Institution_Record::get( REC );
unset( $GLOBALS['labels']['Designer Track'] );
$went = array();
foreach ( array( array( array( 'Designer Track' ), 'member' ), array( array( 'In Sensei', 'Designer Track' ), 'member' ), array( array( 'Developer Track', 'Designer Track' ), 'manager' ) ) as list( $ticked, $ground ) ) {
	$saved  = WPCPM_Institution_Tracks::save( REC, $ticked, 3, $ground, $drawn );
	$went[] = $saved instanceof WP_Error ? $saved->get_error_message() : $saved;
}
ck( 'a ticked track that is off the site by the time of the save: nothing is saved, and the page says so, to the school and to an Administrator', array( $went, WPCPM_Institution_Record::get( REC ) === $held, count( audit_rows() ) ), array( array_fill( 0, 3, 'Nothing was saved, because a track you ticked is no longer on the site. The tracks are shown here as they are now. Check them and save again.' ), true, 1 ) );

// The words of the two refusals: what happened, and what to do.
$GLOBALS['settings'] = array();
$none                = WPCPM_Institution_Tracks::save( REC, array(), 3, 'member' );
ck( 'nothing ticked: the page says what to do when the school does not know yet, with the program\'s contact address', $none instanceof WP_Error ? $none->get_error_message() : $none, 'Nothing was saved, because no track is ticked. Tick at least one. If you do not know yet which tracks your institution offers, write to education@wordpressfoundation.org.' );
$GLOBALS['settings'] = array( 'mail_contact' => ' help@example.org ' );
$none                = WPCPM_Institution_Tracks::save( REC, array(), 3, 'member' );
ck( 'the address is the setting while it holds one', $none instanceof WP_Error ? substr( $none->get_error_message(), -26 ) : $none, 'write to help@example.org.' );

// The record refuses the write of an answer that changes no track.
reset_world();
WPCPM_Institution_Tracks::save( REC, array( 'In Sensei' ), 7 );
$GLOBALS['record_fails'] = 'meta';
ck( 'the school\'s answer to an unchanged list, refused by the database: an error, and no row that says it was given', array( save_code( WPCPM_Institution_Tracks::save( REC, array( 'In Sensei' ), 3, 'member' ) ), count( audit_rows() ), WPCPM_Institution_Tracks::said( REC )['answered'] ), array( 'wpcpm_tracks_record', 1, false ) );

echo "\n-- the record refuses ---------------------------------------------------\n";

reset_world();
$GLOBALS['record_fails'] = 'meta';
$result                  = WPCPM_Institution_Tracks::save( REC, array( 'In Sensei' ), 7 );
ck( 'an error', $result instanceof WP_Error, true );
ck( 'its code', $result instanceof WP_Error ? $result->get_error_code() : '', 'wpcpm_tracks_record' );
ck( 'no audit row', count( audit_rows() ), 0 );

echo "\n-- who set the list, and when ---------------------------------------------\n";

/** Move an institution's newest row of history to a moment, as a row of an earlier day has it. */
function row_at( $time, $record = REC ) {
	$rows = audit_rows( $record );
	$GLOBALS['times'][ end( $rows )->ID ] = $time;
}
/** Take from the record what 1.123.165 began to keep beside the list, so the list is one from before it. */
function from_before( $record = REC ) {
	foreach ( $GLOBALS['posts'] as $id => $post ) {
		if ( 'wpcpm_inst_record' === $post->post_type && $record === $post->post_title ) {
			unset( $GLOBALS['pmeta'][ $id ]['_wpcpm_inst_answers'][ WPCPM_Institution_Tracks::SAID_KEY ] );
		}
	}
}

reset_world();
ck( 'no list was ever set: nobody set it', WPCPM_Institution_Tracks::set_by( REC ), array( 'by' => '', 'on' => '' ) );
WPCPM_Institution_Tracks::save( REC, array( 'In Sensei' ), 3, 'member' );
ck( 'the school set it, on the day of the save', WPCPM_Institution_Tracks::set_by( REC ), array( 'by' => 'school', 'on' => '2026-09-02' ) );
WPCPM_Institution_Tracks::save( REC, array( 'Designer Track' ), 7 );
ck( 'an Administrator after it', WPCPM_Institution_Tracks::set_by( REC ), array( 'by' => 'administrator', 'on' => '2026-09-02' ) );

reset_world();
WPCPM_Institution_Tracks::save( REC, array( 'In Sensei' ), 7 );
row_at( gmmktime( 12, 0, 0, 5, 3, 2026 ) );
WPCPM_Institution_Tracks::save( REC, array( 'In Sensei', 'Designer Track' ), 7 );
row_at( gmmktime( 12, 0, 0, 6, 14, 2026 ) );
from_before();
ck( 'a list from before this release was set by an Administrator, on the day its newest row in the history says', WPCPM_Institution_Tracks::set_by( REC ), array( 'by' => 'administrator', 'on' => '2026-06-14' ) );
ck( 'and the school has not answered with it', WPCPM_Institution_Tracks::said( REC ), array( 'by' => '', 'on' => '', 'answered' => false ) );
WPCPM_Institution_Record::set( REC, array( 'tracks_offered' => array( 'Developer Track' ) ) );
ck( 'a row that holds another list is no day of this one, so none is said', WPCPM_Institution_Tracks::set_by( REC ), array( 'by' => 'administrator', 'on' => '' ) );
reset_world();
WPCPM_Institution_Record::set( REC, array( 'tracks_offered' => array( 'Developer Track' ) ) );
ck( 'nor is there one without a row in the history', WPCPM_Institution_Tracks::set_by( REC ), array( 'by' => 'administrator', 'on' => '' ) );
reset_world();
WPCPM_Institution_Tracks::save( REC, array( 'In Sensei' ), 7 );
row_at( gmmktime( 12, 0, 0, 5, 3, 2026 ) );
WPCPM_Institution_Tracks::save( REC, array(), 7 );
row_at( gmmktime( 12, 0, 0, 7, 1, 2026 ) );
from_before();
ck( 'an empty list an Administrator cleared has its day too', WPCPM_Institution_Tracks::set_by( REC ), array( 'by' => 'administrator', 'on' => '2026-07-01' ) );
ck( 'a bad ID: nobody', WPCPM_Institution_Tracks::set_by( 'nope' ), array( 'by' => '', 'on' => '' ) );

echo "\n-- what the Overview says until the school has answered ------------------\n";

/** The words for the school, and for an Administrator. */
function waiting_both( $record = REC ) { return array( WPCPM_Institution_Tracks::waiting( $record, false ), WPCPM_Institution_Tracks::waiting( $record, true ) ); }
$not_said = array(
	array( 'title' => 'Your institution has not said which tracks it offers', 'why' => 'Until it does, students who register for it see every track that is open to all schools.', 'action' => 'Tick the tracks' ),
	array( 'title' => 'The school has not said which tracks it offers', 'why' => 'None is ticked, so students who register for it see every track that is open to all schools.', 'action' => 'Open the tracks' ),
);
reset_world();
ck( 'nothing ticked: the school has not said which tracks it offers', waiting_both(), $not_said );
WPCPM_Institution_Tracks::save( REC, array( 'In Sensei', 'Designer Track' ), 7 );
ck( 'ticked by an Administrator: the school should check them, and saving them as they are is enough', waiting_both(), array(
	array( 'title' => 'Check the tracks your institution offers', 'why' => 'An Administrator ticked them: WordPress Credits Program 150h, Designer Track. Correct the list if you need to, then save it.', 'action' => 'Check the tracks' ),
	array( 'title' => 'The school has not checked the tracks it offers', 'why' => 'An Administrator ticked them: WordPress Credits Program 150h, Designer Track.', 'action' => 'Open the tracks' ),
) );
WPCPM_Institution_Tracks::save( REC, array( 'In Sensei', 'Designer Track' ), 3, 'member' );
ck( 'the school saved them as they are: nothing is said any more', waiting_both(), array( array(), array() ) );
WPCPM_Institution_Tracks::save( REC, array(), 7 );
ck( 'and an Administrator who changes or clears the list after it does not bring it back', waiting_both(), array( array(), array() ) );
reset_world();
WPCPM_Institution_Record::set( REC, array( 'tracks_offered' => array( 'Retired Track' ) ) );
ck( 'a list whose only track is no longer live shows nothing on the page, so it is said as none ticked', waiting_both(), $not_said );
// The school's only track is taken off the site (review of 1.123.165): its answer names no track a student can choose, so
// it is asked again, until it has a track the site runs.
reset_world();
WPCPM_Institution_Tracks::save( REC, array( 'Designer Track' ), 3, 'member' );
unset( $GLOBALS['labels']['Designer Track'] );
$again = array(
	array( 'title' => 'Say again which tracks your institution offers', 'why' => 'No track on its list is on the site now. Until it has a new list, students who register for it see every track that is open to all schools.', 'action' => 'Tick the tracks' ),
	array( 'title' => 'The school has to say again which tracks it offers', 'why' => 'No track on its list is on the site now, so students who register for it see every track that is open to all schools.', 'action' => 'Open the tracks' ),
);
ck( 'an answered school with no track left that is on the site is asked again, and its students see every track open to all schools until then', array( waiting_both(), WPCPM_Institution_Tracks::choices( REC ) ), array( $again, $GLOBALS['labels'] ) );
WPCPM_Institution_Tracks::save( REC, array( 'In Sensei' ), 3, 'member' );
ck( 'it ticks another, and is asked no more', waiting_both(), array( array(), array() ) );
WPCPM_Institution_Tracks::save( REC, array( 'Developer Track' ), 7 );
unset( $GLOBALS['labels']['Developer Track'] );
ck( 'the same for a list an Administrator corrected after the answer', waiting_both(), $again );
$GLOBALS['labels'] = FOUR;
ck( 'the track published again, nothing is asked', waiting_both(), array( array(), array() ) );
$GLOBALS['labels'] = array();
ck( 'while the site runs no track there is nothing to answer', waiting_both(), array( array(), array() ) );
ck( 'nor for an ID that is no record', waiting_both( 'nope' ), array( array(), array() ) );

echo "\n-- the history's words --------------------------------------------------\n";

/** A school's rows as its history reads them, oldest first: the sentence, who, and the ground. */
function history_lines() {
	return array_map(
		static function ( $row ) {
			$entry = array( 'kind' => get_post_meta( $row->ID, '_wpcpm_log_kind', true ), 'message' => $row->post_content, 'actor' => (int) get_post_meta( $row->ID, '_wpcpm_log_actor', true ), 'ground' => get_post_meta( $row->ID, '_wpcpm_log_ground', true ), 'data' => array() );

			return array( WPCPM_Institution_History::sentence( $entry ), WPCPM_Institution_History::who( $entry ), $entry['ground'] );
		},
		audit_rows()
	);
}

reset_world();
$GLOBALS['users'] = array( 3 => 'Rosa Example', 7 => 'Ada Example' );
WPCPM_Institution_Tracks::save( REC, array( 'In Sensei' ), 7, 'manager' );
WPCPM_Institution_Tracks::save( REC, array( 'In Sensei' ), 3, 'member' );
WPCPM_Institution_Tracks::save( REC, array( 'In Sensei', 'Designer Track' ), 3, 'member' );
ck(
	'the history says who made each change, under the ground it was made on, and that the school kept the list as it was',
	history_lines(),
	array(
		array( 'Tracks offered were set: WordPress Credits Program 150h.', 'Ada Example', 'manager' ),
		array( 'The institution kept the tracks offered as they were: WordPress Credits Program 150h.', 'Rosa Example', 'member' ),
		array( 'Tracks offered were set: WordPress Credits Program 150h, Designer Track.', 'Rosa Example', 'member' ),
	)
);
ck( 'the record beside the list names no account, so there is nothing of a person in it to export or erase', array_keys( WPCPM_Institution_Record::get( REC )[ WPCPM_Institution_Tracks::SAID_KEY ] ), array( 'by', 'on', 'answered' ) );

ck(
	'the sentence for tracks_saved',
	WPCPM_Institution_History::sentence( array( 'kind' => 'tracks_saved', 'message' => '' ) ),
	'The tracks the institution offers were changed.'
);

ck(
	'a real tracks_saved row reads in the history as its stored message',
	array(
		WPCPM_Institution_History::sentence( array( 'kind' => 'tracks_saved', 'message' => 'Tracks offered were set: Designer Track, Developer Track.' ) ),
		WPCPM_Institution_History::sentence( array( 'kind' => 'tracks_saved', 'message' => 'Tracks offered were cleared.' ) ),
	),
	array( 'Tracks offered were set: Designer Track, Developer Track.', 'Tracks offered were cleared.' )
);

echo "\n" . ( $fail ? "FAILED: $fail\n" : "all ok\n" );
exit( $fail ? 1 : 0 );
