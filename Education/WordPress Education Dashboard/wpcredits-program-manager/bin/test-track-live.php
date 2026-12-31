<?php
/**
 * One lock for everything that changes what is live (`WPCPM_Track_Live`): Publish, taking a track off, the seeding and every
 * rebuild take it before they read the tracks; a track's own turn comes first and this lock second, everywhere, so that two
 * can never wait for each other; a press that does not get it says so and changes nothing; and a rebuild that does not get it
 * is tried again until it is done (bin/stubs/tracks-world.php).
 *
 * Run from the plugin root:  php bin/test-track-live.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/temp-dir.php';
require_once __DIR__ . '/stubs/tracks-world.php';

const LOCK = 'wpcpm_tracks_live_lock';
const YES  = array( 'wpcpm_confirmed' => '1' );

function publish_page( $id ) { return DASH . '?wpcpm_view=tracks&wpcpm_track=' . $id . '&wpcpm_track_page=publish'; }
function publish_form( $id, $action = WPCPM_Track_Builder::ACTION_PUBLISH ) { return YES + form_of( open( publish_page( $id ) ), $action ); }
/** The keys of the tracks that are live, as the site reads them. */
function live_keys() { $keys = array_column( $GLOBALS['opts'][ WPCPM_Tracks::OPT_TRACKS ], 'key' ); sort( $keys ); return $keys; }
/** The names of the locks some work asked for, in order: a track's turn as "turn", the common one as "live". */
function locks_of( callable $work ) {
	$from = count( $GLOBALS['wpdb']->statements );
	$work();
	$names = array();
	foreach ( array_slice( $GLOBALS['wpdb']->statements, $from ) as $sql ) {
		if ( 1 === preg_match( "/^INSERT IGNORE .*'(wpcpm_track_turn_\d+|wpcpm_tracks_live_lock)'/", $sql, $found ) ) { $names[] = LOCK === $found[1] ? 'live' : 'turn'; }
		if ( 1 === preg_match( "/^DELETE .*'wpcpm_tracks_live_lock'/", $sql ) ) { $names[] = 'live let go'; }
		if ( 1 === preg_match( "/^DELETE .*'wpcpm_track_turn_/", $sql ) ) { $names[] = 'turn let go'; }
	}
	return $names;
}
/** Somebody else holds the common lock from now on. */
function somebody_holds() { $GLOBALS['opts'][ LOCK ] = (string) ( time() + 600 ); }
function nobody_holds() { unset( $GLOBALS['opts'][ LOCK ] ); }
/** A track of the site's own, ready to publish. */
function ready( $label, $key ) {
	return a_draft( $label, $label, $key, array( 'hue' => 'blue', 'questions' => array( 'A question of ' . $key => array( 'type' => 'text', 'label' => 'A question', 'group' => 'project' ) ) ) );
}
/** Everything the live site runs on. */
function what_is_live() { return array_filter( $GLOBALS['opts'], static function ( $name ) { return WPCPM_Tracks::OPT_TRACKS === $name || 0 === strpos( $name, WPCPM_Tracks::OPT_FIELDS_PREFIX ) || WPCPM_Track_Store::OPT_SKIPPED === $name; }, ARRAY_FILTER_USE_KEY ); }

echo "\n=== The order: a track's turn first, the common lock second ===\n";

fresh_site();
$one = ready( 'Example one', 'example-one' );
$form = publish_form( $one );
$seen = array( 'Publish' => locks_of( static function () use ( $form ) { press( $form ); } ) );
$form = publish_form( $one, WPCPM_Track_Builder::ACTION_UNPUBLISH );
$seen['Take it off']           = locks_of( static function () use ( $form ) { press( $form ); } );
$seen['a rebuild']             = locks_of( static function () { WPCPM_Track_Live::rebuild(); } );
$seen['the seeding command']   = locks_of( static function () { WPCPM_Track_Store::seed(); } );
$seen['the first visit']       = locks_of( static function () { fresh_site(); } );
$seen['a visit after it']      = locks_of( static function () { WPCPM_Track_Store::maybe_seed(); } );
$GLOBALS['opts'][ WPCPM_Track_Store::OPT_SEEDED ] = 1;
$seen['the visit after an update'] = locks_of( static function () { WPCPM_Track_Store::maybe_seed(); } );
$seen['a tick of the automation'] = locks_of( static function () { WPCPM_Track_Publish::untick( track( 'dev' ), 'automation', 5 ); } );
$press = array( 'turn', 'live', 'live let go', 'turn let go' );
$alone = array( 'live', 'live let go' );
ck( 'each press takes the turn, then the lock, and gives them back the other way round; what is no press on one track takes the lock alone, once', $seen, array(
	'Publish' => $press, 'Take it off' => $press, 'a rebuild' => $alone, 'the seeding command' => $alone, 'the first visit' => $alone, 'a visit after it' => array(), 'the visit after an update' => $alone, 'a tick of the automation' => $alone,
) );
fresh_site();
WPCPM_Track_Live::take();
$from  = microtime( true );
$turn  = WPCPM_Track_Turn::take( track( 'dev' ) );
$taken = microtime( true ) - $from;
WPCPM_Track_Live::let_go();
ck( 'who holds the common lock is refused a turn at once, so it never waits for anybody, and two can never wait for each other', array( $turn, $taken < 0.04, turns() ), array( false, true, array() ) );
WPCPM_Track_Turn::take( track( 'dev' ) );
WPCPM_Track_Live::take();
$again = WPCPM_Track_Turn::take( track( 'dev' ) );
WPCPM_Track_Live::let_go();
WPCPM_Track_Turn::end();
ck( 'a turn it held before is still its own', array( $again, turns(), isset( $GLOBALS['opts'][ LOCK ] ) ), array( true, array(), false ) );

$callers = array();
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WPCPM_PLUGIN_DIR . 'includes', FilesystemIterator::SKIP_DOTS ) ) as $file ) {
	if ( 'php' !== $file->getExtension() ) { continue; }
	foreach ( token_get_all( (string) file_get_contents( $file->getPathname() ) ) as $token ) {
		if ( is_array( $token ) && T_STRING === $token[0] && 'WPCPM_Track_Store' === $token[1] ) { $callers[ $file->getFilename() ] = true; }
	}
}
$direct = array();
foreach ( array_keys( $callers ) as $name ) {
	foreach ( array( 'includes/', 'includes/tracks/', 'includes/tools/', 'includes/modules/' ) as $folder ) {
		$code = is_file( WPCPM_PLUGIN_DIR . $folder . $name ) ? php_strip_whitespace( WPCPM_PLUGIN_DIR . $folder . $name ) : '';
		if ( false !== strpos( $code, 'WPCPM_Track_Store::compile()' ) ) { $direct[] = $name; }
	}
}
ck( 'outside the store nobody compiles but the lock\'s own rebuild', $direct, array( 'class-wpcpm-track-live.php' ) );

echo "\n=== While somebody else changes what is live ===\n";

fresh_site();
$one  = ready( 'Example one', 'example-one' );
$two  = ready( 'Example two', 'example-two' );
press( publish_form( $two ) );
$forms = array( 'Publish' => publish_form( $one ), 'Take it off' => publish_form( $two, WPCPM_Track_Builder::ACTION_UNPUBLISH ) );
$before = array( what_is_live(), kept( $one ), kept( $two ), WPCPM_Track_Store::state( $one ), WPCPM_Track_Store::state( $two ) );
somebody_holds();
$said = array();
foreach ( $forms as $name => $form ) { $said[ $name ] = has( plain( open( press( $form ) ) ), 'Nothing was changed: the tracks on the live site are being changed by somebody else right now. Try again in a moment.' ); }
$tick   = WPCPM_Track_Publish::untick( track( 'dev' ), 'automation', 5 );
$seeded = WPCPM_Track_Store::seed();
ck( 'Publish and Take it off say so and change nothing, and give the track\'s turn back', array( $said, array( what_is_live(), kept( $one ), kept( $two ), WPCPM_Track_Store::state( $one ), WPCPM_Track_Store::state( $two ) ) === $before, turns() ), array( array( 'Publish' => true, 'Take it off' => true ), true, array() ) );
ck( 'so do a tick and the seeding command, each track with its reason', array( $tick instanceof WP_Error ? $tick->get_error_code() : $tick, array_map( static function ( $a ) { return $a instanceof WP_Error ? $a->get_error_code() : $a; }, $seeded ), ! empty( $GLOBALS['pmeta'][ track( 'dev' ) ][ WPCPM_Track_Publish::META_CHECKLIST ]['automation'] ) ), array( WPCPM_Track_Live::BUSY, array_fill_keys( array( '150h', '50h', 'dev', 'design' ), WPCPM_Track_Live::BUSY ), true ) );

fresh_site( false );
somebody_holds();
$from = microtime( true );
WPCPM_Track_Store::maybe_seed();
$quick = microtime( true ) - $from < 0.04;
$first = array( WPCPM_Track_Store::all_ids(), array_key_exists( WPCPM_Track_Store::OPT_SEEDED, $GLOBALS['opts'] ), $quick );
nobody_holds();
WPCPM_Track_Store::maybe_seed();
ck( 'the first visit of a site does not wait and claims nothing, and the next one seeds', array( $first, live_keys() ), array( array( array(), false, true ), array( '150h', '50h', 'design', 'dev' ) ) );
$GLOBALS['opts'][ WPCPM_Track_Store::OPT_SEEDED ] = 2;
somebody_holds();
WPCPM_Track_Store::maybe_seed();
$held = array( $GLOBALS['opts'][ WPCPM_Track_Store::OPT_SEEDED ], array_key_exists( WPCPM_Track_Store::OPT_UPGRADE_LOCK, $GLOBALS['opts'] ) );
nobody_holds();
WPCPM_Track_Store::maybe_seed();
ck( 'and the visit after an update leaves the upgrade to the next one', array( $held, $GLOBALS['opts'][ WPCPM_Track_Store::OPT_SEEDED ] ), array( array( 2, false ), WPCPM_Track_Store::SEED_VERSION ) );

echo "\n=== Two at one moment ===\n";

fresh_site();
$one  = ready( 'Example one', 'example-one' );
$two  = ready( 'Example two', 'example-two' );
$form = publish_form( $one );
$GLOBALS['meanwhile_live'] = static function () use ( $two ) { WPCPM_Track_Store::publish( $two, 6 ); };
$GLOBALS['forgot'] = array();
press( $form );
ck( 'a track somebody publishes in the moment before another is live with it', live_keys(), array( '150h', '50h', 'design', 'dev', 'example-one', 'example-two' ) );
$fresh = array_map( static function ( $what ) { return isset( $GLOBALS['forgot'][ $what ] ); }, array( 'the loaded options' => 'options:alloptions', 'the settings' => 'options:wpcpm_settings', 'what is live' => 'options:' . WPCPM_Tracks::OPT_TRACKS, 'a form' => 'options:' . WPCPM_Tracks::OPT_FIELDS_PREFIX . 'example-two', 'the lists of posts' => 'posts:last_changed', 'the other track' => 'posts:' . $two, 'its copy' => 'post_meta:' . $two ) );
ck( 'who gets the lock reads everything anew, past what its request read before', $fresh, array_fill_keys( array_keys( $fresh ), true ) );

echo "\n=== A rebuild that does not get the lock ===\n";

fresh_site();
$dev = track( 'dev' );
/** Something the tracks are judged against changes: a status of a live track becomes a past one, so the next compile leaves it out. */
$GLOBALS['settings']['past_statuses'] = array( 'Developer Track' );
somebody_holds();
$done = WPCPM_Track_Live::rebuild();
ck( 'it is not done, says that it waits, and the site runs as before', array( $done, WPCPM_Track_Live::waits(), in_array( 'dev', live_keys(), true ), $GLOBALS['events_booked'] ), array( false, true, true, array() ) );
WPCPM_Track_Live::rebuild();
ck( 'one more try is booked for the end of the request, however often it was asked for', count( $GLOBALS['hooks']['shutdown'] ?? array() ), 1 );
do_action( 'shutdown' );
$booked = $GLOBALS['events_booked'][ WPCPM_Track_Live::REBUILD ] ?? 0;
ck( 'refused there too, an event is booked a minute later', array( abs( $booked - time() - 60 ) <= 3, WPCPM_Track_Live::waits() ), array( true, false ) );
WPCPM_Track_Live::init();
$GLOBALS['events_booked'] = array();
do_action( WPCPM_Track_Live::REBUILD );
ck( 'the event books the next one while the lock is somebody else\'s', array( isset( $GLOBALS['events_booked'][ WPCPM_Track_Live::REBUILD ] ), in_array( 'dev', live_keys(), true ) ), array( true, true ) );
nobody_holds();
$GLOBALS['events_booked'] = array();
do_action( WPCPM_Track_Live::REBUILD );
ck( 'and does the rebuild once it is free', array( in_array( 'dev', live_keys(), true ), $GLOBALS['events_booked'], isset( $GLOBALS['opts'][ LOCK ] ) ), array( false, array(), false ) );
fresh_site();
$GLOBALS['settings']['past_statuses'] = array( 'Developer Track' );
somebody_holds();
WPCPM_Track_Live::rebuild();
nobody_holds();
do_action( 'shutdown' );
ck( 'when the lock is free at the end of the request, it is done there and no event is booked', array( in_array( 'dev', live_keys(), true ), $GLOBALS['events_booked'] ), array( false, array() ) );

echo "\n=== Who outlasts its time ===\n";

fresh_site();
$one = ready( 'Example one', 'example-one' );
WPCPM_Track_Live::take();
$GLOBALS['opts'][ LOCK ] = (string) ( time() + 900 );
$late = WPCPM_Track_Store::publish( $one, 5 );
WPCPM_Track_Live::let_go();
ck( 'whoever lost the lock to somebody else publishes nothing and lets go of nothing of theirs', array( $late instanceof WP_Error ? $late->get_error_code() : $late, WPCPM_Track_Store::state( $one ), isset( $GLOBALS['opts'][ LOCK ] ) ), array( WPCPM_Track_Live::BUSY, 'draft', true ) );
nobody_holds();
ck( 'nothing sent here is a statement the stand-in does not know', $GLOBALS['wpdb']->unmodeled, array() );

printf( "\n%s (%d checks)\n", 0 === $fails ? 'ALL PASS' : $fails . ' FAILED', $total );
exit( 0 === $fails ? 0 : 1 );
