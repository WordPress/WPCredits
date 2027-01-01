<?php
/**
 * The mentor application as the site keeps it (1.122.31): `WPCPM_Mentor_Application`.
 *
 * What this pins, and why:
 *
 * - **A private row nobody reaches but the Mentors screen.** The post type is fourteen characters,
 *   inside WordPress's twenty, and is public nowhere: not queried, not searched, not in the REST
 *   API, not in a menu, with a capability type no role holds.
 * - **The nine states of the design, and the four the queue lists** (section 3, decision 2).
 * - **A submission is stored whole.** The answers as typed, a backslash included; the reference
 *   `MAPP-<year>-<id>`, the year on the site's clock; the consent evidence; the checks' signals once
 *   each; the address only as a hash, lowercased; a row in the history; nobody as the author.
 * - **Every decision is a state and a dated row with who took it**, in one call, and the history
 *   reads oldest first, leaving out a row stored in another shape.
 * - **A decision's time is its own.** A row filed as spam or declined was decided when it was marked
 *   or declined, or, for a row the form's checks filed, when it arrived: never when the newest thing
 *   happened to it, so an address confirmed afterwards moves nothing. That time is kept as an index
 *   on the row while it is one of the two, and the decisions are read newest first, a tie of a
 *   second by ID newest first, bounded. A signal is added to a row once.
 * - **The confirming link is signed and bound to the address**: it carries the application and a
 *   signature, and the signature changes with the address's hash. Confirming stamps once.
 * - **The lists are oldest first, by ID within one second**, and a state that is not one reads no
 *   rows rather than every row.
 * - **The daily run** lapses a row selected longer ago than the days set (two weeks at least), with
 *   a dated note by the site, then deletes what retention says to: spam after its days, declined,
 *   lapsed and held rows after the rejected days, never a new, info, second, selected or active row
 *   while approved ones are kept for ever (the sponsor application's three settings, reused). The
 *   days of a spam, declined or lapsed row run from its decision, which an address confirmed
 *   afterwards does not move. Since 1.122.33 the clock takes each row's lock before it lapses it, so
 *   an activation in hand is left alone; the run settles the activations between the clock and
 *   retention; and an active row whose Airtable row is not written is kept whatever the approved
 *   days say.
 * - **What an activation keeps on the row** (1.122.33): its lock's name, and readers that answer a
 *   whole shape or none.
 * - **History survives retention**: what a row counted for the feed, by month on the site's clock,
 *   is kept when the row is deleted, and a spam row counts for nothing.
 * - **An application counts once per figure in a month** (1.122.33): selected twice in a month is one
 *   selection, a withdrawal and a lapse in a month are one lapse, selected again in a later month it
 *   counts there too, and an event that is no decision (an applicant filed as already a mentor, the
 *   Airtable row written, refused or settled, an acknowledgement) is never counted (ruling R2).
 *
 * Run from the plugin root:  php bin/test-mentor-application.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/mentor-applications.php';
// The lapse clock takes an application's lock (1.122.33): the real lock, over the options table.
require_once __DIR__ . '/stubs/options-lock-wpdb.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-lock.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-application.php';
// The import's own key and the one test of the mode, the plugin's own; the switch's time is stood in only while
// the class is missing.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-move.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people.php';

if ( ! class_exists( 'WPCPM_People_Switch' ) ) {
	/** The time the switch turned the setting on, as a check sets it. */
	final class WPCPM_People_Switch {
		public static function switched_at(): int {
			return isset( $GLOBALS['switched_at'] ) ? (int) $GLOBALS['switched_at'] : 0;
		}
	}
}

$fails = 0;
$total = 0;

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

/** A clean site. */
function fresh() {
	$GLOBALS['opts']         = array();
	$GLOBALS['posts']        = array();
	$GLOBALS['pmeta']        = array();
	$GLOBALS['hooks']        = array();
	$GLOBALS['post_types']   = array();
	$GLOBALS['insert_fails'] = false;
	$GLOBALS['next_id']      = 500;
	$GLOBALS['now']          = gmmktime( 10, 0, 0, 10, 16, 2026 );
}

/** The answers a good application carries. */
function answers( array $more = array() ) {
	return array_merge(
		array(
			'name'    => 'Ada Example',
			'profile' => 'ada-example',
			'email'   => 'Ada@Example.test',
		),
		$more
	);
}

echo "=== The post type ===\n";

fresh();
WPCPM_Mentor_Application::init();
ck( 'init hooks the post type, and the daily run\'s place on the clock, on init', isset( $GLOBALS['hooks']['init'] ) ? $GLOBALS['hooks']['init'] : null, array( array( 'WPCPM_Mentor_Application', 'register_post_type' ), array( 'WPCPM_Mentor_Application', 'schedule' ) ) );

WPCPM_Mentor_Application::register_post_type();
$type = isset( $GLOBALS['post_types']['wpcpm_ment_app'] ) ? $GLOBALS['post_types']['wpcpm_ment_app'] : array();
ck( 'the post type is wpcpm_ment_app, inside the twenty characters register_post_type() allows', array( WPCPM_Mentor_Application::POST_TYPE, strlen( WPCPM_Mentor_Application::POST_TYPE ) <= 20 ), array( 'wpcpm_ment_app', true ) );
ck(
	'and public nowhere: not queried, not searched, no screen, no menu, no REST, no archive, no address, with a capability type no role holds',
	array( $type['public'], $type['publicly_queryable'], $type['exclude_from_search'], $type['show_ui'], $type['show_in_menu'], $type['show_in_rest'], $type['has_archive'], $type['rewrite'], $type['query_var'], $type['capability_type'] ),
	array( false, false, true, false, false, false, false, false, false, array( 'wpcpm_ment_app', 'wpcpm_ment_apps' ) )
);

echo "\n=== The states ===\n";

ck( 'nine states, in the design\'s order', WPCPM_Mentor_Application::states(), array( 'new', 'held', 'spam', 'info', 'second', 'selected', 'active', 'declined', 'lapsed' ) );
ck( 'and the queue lists four of them', WPCPM_Mentor_Application::open_states(), array( 'new', 'held', 'info', 'second' ) );

echo "\n=== Storing a submission ===\n";

fresh();
$evidence = array(
	'sentence' => 'I confirm.',
	'at'       => 1,
);
$id       = WPCPM_Mentor_Application::store( answers( array( 'anything' => 'C:\\path & "quotes" <b>' ) ), 'new', array( 'links', 'links', 'duplicate' ), $evidence );
$post     = get_post( $id );

ck( 'a submission is a private row of the type, authored by nobody, titled with the name', array( $id, $post->post_type, $post->post_status, $post->post_author, $post->post_title ), array( 500, 'wpcpm_ment_app', 'private', 0, 'Ada Example' ) );
ck( 'the answers are kept as typed, a backslash and a quote among them', WPCPM_Mentor_Application::fields_of( $post ), answers( array( 'anything' => 'C:\\path & "quotes" <b>' ) ) );
ck( 'its state, its reference on the site\'s clock, its consent and its signals once each', array( WPCPM_Mentor_Application::state_of( $post ), WPCPM_Mentor_Application::reference_of( $post ), get_post_meta( $id, WPCPM_Mentor_Application::META_CONSENT, true ), WPCPM_Mentor_Application::signals_of( $post ) ), array( 'new', 'MAPP-2026-0500', $evidence, array( 'links', 'duplicate' ) ) );
ck( 'the address only as a hash of it lowercased', get_post_meta( $id, WPCPM_Mentor_Application::META_EMAIL, true ), wp_hash( 'ada@example.test' ) );
ck( 'and one row in its history: submitted, by nobody', array_map( function ( $row ) { return array( $row['event'], $row['actor'], $row['note'] ); }, WPCPM_Mentor_Application::events( $id ) ), array( array( 'submitted', 0, '' ) ) );

$GLOBALS['now'] = gmmktime( 23, 30, 0, 12, 31, 2026 );
$late           = WPCPM_Mentor_Application::store( answers(), 'held', array(), array() );
ck( 'the reference takes the year of the site\'s clock, already 2027 at 23:30 UTC on December 31', WPCPM_Mentor_Application::reference_of( get_post( $late ) ), 'MAPP-2027-0501' );

$odd = WPCPM_Mentor_Application::store( answers( array( 'name' => '' ) ), 'selected', array(), array() );
ck( 'a state the form does not file in is held, and a row with no name is titled so', array( WPCPM_Mentor_Application::state_of( get_post( $odd ) ), get_post( $odd )->post_title ), array( 'held', 'Application with no name' ) );

$GLOBALS['insert_fails'] = true;
ck( 'when WordPress refuses the row, nothing is stored and the answer is 0', array( WPCPM_Mentor_Application::store( answers(), 'new', array(), array() ), count( $GLOBALS['posts'] ) ), array( 0, 3 ) );

echo "\n=== Decisions and their history ===\n";

fresh();
$id = WPCPM_Mentor_Application::store( answers(), 'new', array(), array() );
ck( 'a decision moves the state and writes its row, with who and what they wrote', array( WPCPM_Mentor_Application::decide( $id, 'second', 'second opinion', 7, "Ask Ben.\nHe knows Polyglots.", 1000 ), WPCPM_Mentor_Application::state_of( get_post( $id ) ), array_slice( WPCPM_Mentor_Application::events( $id ), 0, 1 ) ), array( true, 'second', array( array( 'event' => 'second opinion', 'at' => 1000, 'actor' => 7, 'note' => "Ask Ben.\nHe knows Polyglots." ) ) ) );
ck( 'a state that is not one is refused and changes nothing', array( WPCPM_Mentor_Application::decide( $id, 'approved', 'approved', 7 ), WPCPM_Mentor_Application::state_of( get_post( $id ) ) ), array( false, 'second' ) );

add_post_meta( $id, WPCPM_Mentor_Application::META_EVENT, 'not a row' );
add_post_meta( $id, WPCPM_Mentor_Application::META_EVENT, array( 'event' => 'no time' ) );
ck( 'the history reads oldest first and leaves out a row stored in another shape', array_column( WPCPM_Mentor_Application::events( $id ), 'event' ), array( 'second opinion', 'submitted' ) );
WPCPM_Mentor_Application::add_event( $id, 'withdrawn', 7, '', 1000 );
ck( 'and rows of one second in the order they were written', array_column( WPCPM_Mentor_Application::events( $id ), 'event' ), array( 'second opinion', 'withdrawn', 'submitted' ) );
WPCPM_Mentor_Application::add_event( $id, 'selected', 7, '', 2000 );
WPCPM_Mentor_Application::add_event( $id, 'selected', 7, '', 3000 );
ck( 'the last time of an event, of any event, and of one that never happened', array( WPCPM_Mentor_Application::last_at( $id, 'selected' ), WPCPM_Mentor_Application::last_at( $id ) >= 3000, WPCPM_Mentor_Application::last_at( $id, 'declined' ) ), array( 3000, true, 0 ) );

echo "\n=== When a row was decided, and the decisions listed ===\n";

fresh();
$day  = DAY_IN_SECONDS;
$base = time();

// Marked as spam by mistake five days ago, and its applicant then followed the acknowledgement's link.
$mistake = WPCPM_Mentor_Application::store( answers(), 'new', array(), array() );
WPCPM_Mentor_Application::decide( $mistake, 'spam', 'marked as spam', 7, '', $base - 5 * $day );
WPCPM_Mentor_Application::confirm( $mistake );
ck( 'a spam row was decided when it was marked as spam, and an address confirmed afterwards moves nothing', array( WPCPM_Mentor_Application::decided_at( get_post( $mistake ) ), WPCPM_Mentor_Application::last_at( $mistake ) > $base - 5 * $day ), array( $base - 5 * $day, true ) );

// Filed as spam by the checks: never marked, so decided when it arrived, whatever came after.
$filed   = WPCPM_Mentor_Application::store( answers(), 'spam', array( 'honeypot' ), array() );
$arrived = WPCPM_Mentor_Application::events( $filed )[0]['at'];
WPCPM_Mentor_Application::add_event( $filed, 'address confirmed', 0, '', $arrived + 1000 );
ck( 'a row the checks filed as spam was decided when it arrived, whatever happened to it after', WPCPM_Mentor_Application::decided_at( get_post( $filed ) ), $arrived );

// Marked, put back, marked again: the later marking.
$twice = WPCPM_Mentor_Application::store( answers(), 'new', array(), array() );
WPCPM_Mentor_Application::decide( $twice, 'spam', 'marked as spam', 7, '', $base - 10 * $day );
WPCPM_Mentor_Application::decide( $twice, 'new', 'put back in the queue', 7, '', $base - 9 * $day );
WPCPM_Mentor_Application::decide( $twice, 'spam', 'marked as spam', 7, '', $base - 8 * $day );
ck( 'marked as spam again after it was put back, the decision is the later marking', WPCPM_Mentor_Application::decided_at( get_post( $twice ) ), $base - 8 * $day );

$no = WPCPM_Mentor_Application::store( answers(), 'new', array(), array() );
WPCPM_Mentor_Application::decide( $no, 'declined', 'declined', 7, '', $base - 3 * $day );
$gone = WPCPM_Mentor_Application::store( answers(), 'new', array(), array() );
WPCPM_Mentor_Application::decide( $gone, 'selected', 'selected', 7, '', $base - 9 * $day );
WPCPM_Mentor_Application::decide( $gone, 'lapsed', 'withdrawn', 7, '', $base - 4 * $day );
WPCPM_Mentor_Application::decide( $gone, 'selected', 'selected', 7, '', $base - 3 * $day );
WPCPM_Mentor_Application::decide( $gone, 'lapsed', 'lapsed', 0, '', $base - 2 * $day );
$open = WPCPM_Mentor_Application::store( answers(), 'new', array(), array() );
ck( 'a declined row was decided when it was declined, a lapsed one at its newest lapse or withdrawal, and a row still open has no decision', array( WPCPM_Mentor_Application::decided_at( get_post( $no ) ), WPCPM_Mentor_Application::decided_at( get_post( $gone ) ), WPCPM_Mentor_Application::decided_at( get_post( $open ) ) ), array( $base - 3 * $day, $base - 2 * $day, 0 ) );

ck( 'spam and declined are the two states decided', WPCPM_Mentor_Application::decided_states(), array( 'spam', 'declined' ) );
ck(
	'the decision time is kept on the row while it is spam or declined: at arrival for a row the checks filed, at each marking and decline, and on none still open',
	array( (int) get_post_meta( $filed, WPCPM_Mentor_Application::META_DECIDED, true ), (int) get_post_meta( $mistake, WPCPM_Mentor_Application::META_DECIDED, true ), (int) get_post_meta( $twice, WPCPM_Mentor_Application::META_DECIDED, true ), (int) get_post_meta( $no, WPCPM_Mentor_Application::META_DECIDED, true ), isset( $GLOBALS['pmeta'][ $open ][ WPCPM_Mentor_Application::META_DECIDED ] ), isset( $GLOBALS['pmeta'][ $gone ][ WPCPM_Mentor_Application::META_DECIDED ] ) ),
	array( $arrived, $base - 5 * $day, $base - 8 * $day, $base - 3 * $day, false, false )
);
WPCPM_Mentor_Application::decide( $mistake, 'new', 'put back in the queue', 7 );
WPCPM_Mentor_Application::decide( $no, 'selected', 'selected', 7, 'They appealed.' );
ck( 'and it goes when the row is put back in the queue or selected again', array( isset( $GLOBALS['pmeta'][ $mistake ][ WPCPM_Mentor_Application::META_DECIDED ] ), isset( $GLOBALS['pmeta'][ $no ][ WPCPM_Mentor_Application::META_DECIDED ] ) ), array( false, false ) );
WPCPM_Mentor_Application::decide( $no, 'declined', 'declined', 7, '', $base - 1 * $day );
ck( 'and comes back with the next decision', (int) get_post_meta( $no, WPCPM_Mentor_Application::META_DECIDED, true ), $base - 1 * $day );

fresh();
$base = time();
$ids  = function ( array $posts ) {
	return array_map( function ( $p ) { return $p->ID; }, $posts );
};
$a    = WPCPM_Mentor_Application::store( answers(), 'new', array(), array() );
$b    = WPCPM_Mentor_Application::store( answers(), 'new', array(), array() );
$c    = WPCPM_Mentor_Application::store( answers(), 'new', array(), array() );
$d    = WPCPM_Mentor_Application::store( answers(), 'new', array(), array() );
$wait = WPCPM_Mentor_Application::store( answers(), 'new', array(), array() );
$pick = WPCPM_Mentor_Application::store( answers(), 'new', array(), array() );
WPCPM_Mentor_Application::decide( $a, 'spam', 'marked as spam', 7, '', $base - 3 * $day );
WPCPM_Mentor_Application::decide( $b, 'declined', 'declined', 7, '', $base - 1 * $day );
WPCPM_Mentor_Application::decide( $c, 'spam', 'marked as spam', 7, '', $base - 2 * $day );
WPCPM_Mentor_Application::decide( $d, 'declined', 'declined', 7, '', $base - 1 * $day );
WPCPM_Mentor_Application::decide( $pick, 'selected', 'selected', 7 );
$e    = WPCPM_Mentor_Application::store( answers(), 'spam', array( 'dwell' ), array() );
ck( 'the decisions come newest first, the tie of a second by ID newest first, and the open and selected rows not at all', $ids( WPCPM_Mentor_Application::decided_posts( 10 ) ), array( $e, $d, $b, $c, $a ) );
ck( 'bounded: the limit counts from the newest decision, and a limit below one still reads one row', array( $ids( WPCPM_Mentor_Application::decided_posts( 2 ) ), $ids( WPCPM_Mentor_Application::decided_posts( 0 ) ) ), array( array( $e, $d ), array( $e ) ) );
ck( 'a row without the index is not found, as a meta key is an inner join in core too', array( $ids( WPCPM_Mentor_Application::decided_posts( 10 ) ) === array( $e, $d, $b, $c, $a ), isset( $GLOBALS['pmeta'][ $wait ][ WPCPM_Mentor_Application::META_DECIDED ] ) ), array( true, false ) );

echo "\n=== A signal is added once ===\n";

fresh();
$id   = WPCPM_Mentor_Application::store( answers(), 'new', array( 'links' ), array() );
$meta = $GLOBALS['pmeta'][ $id ];
ck( 'a signal is added to the signals the checks raised, once', array( WPCPM_Mentor_Application::add_signal( $id, 'mail-failed' ), WPCPM_Mentor_Application::add_signal( $id, 'mail-failed' ), WPCPM_Mentor_Application::signals_of( get_post( $id ) ) ), array( true, false, array( 'links', 'mail-failed' ) ) );
$after = $GLOBALS['pmeta'][ $id ];
unset( $meta[ WPCPM_Mentor_Application::META_SIGNALS ], $after[ WPCPM_Mentor_Application::META_SIGNALS ] );
ck( 'and writes nothing else of the row', $after, $meta );
$page                 = new WP_Post();
$page->ID             = 42;
$page->post_type      = 'page';
$GLOBALS['posts'][42] = $page;
ck( 'an empty signal, and a post that is no application, add nothing', array( WPCPM_Mentor_Application::add_signal( $id, '  ' ), WPCPM_Mentor_Application::add_signal( 42, 'mail-failed' ), isset( $GLOBALS['pmeta'][42] ), WPCPM_Mentor_Application::signals_of( get_post( $id ) ) ), array( false, false, false, array( 'links', 'mail-failed' ) ) );

echo "\n=== Reading one application ===\n";

$page              = new WP_Post();
$page->ID          = 42;
$page->post_type   = 'page';
$GLOBALS['posts'][42] = $page;
ck( 'an ID that is a page is no application', array( WPCPM_Mentor_Application::application( 42 ), WPCPM_Mentor_Application::application( 999 ), WPCPM_Mentor_Application::application( $id ) instanceof WP_Post ), array( null, null, true ) );

$post = get_post( $id );
ck( 'the name, the address and the handle as stored, and the profile built from the handle', array( WPCPM_Mentor_Application::name_of( $post ), WPCPM_Mentor_Application::email_of( $post ), WPCPM_Mentor_Application::handle_of( $post ), WPCPM_Mentor_Application::profile_url( 'ada-example' ), WPCPM_Mentor_Application::profile_url( '' ) ), array( 'Ada Example', 'Ada@Example.test', 'ada-example', 'https://profiles.wordpress.org/ada-example/', '' ) );

$bad = WPCPM_Mentor_Application::store( answers( array( 'email' => 'not an address' ) ), 'new', array(), array() );
ck( 'an address that is not one reads as none', WPCPM_Mentor_Application::email_of( get_post( $bad ) ), '' );

echo "\n=== The address, confirmed by its link ===\n";

$link = WPCPM_Mentor_Application::verify_url( $id );
ck( 'the link goes to the confirming handler with the application and a signature', $link, 'https://example.test/wp-admin/admin-post.php?action=wpcpm_mentor_apply_verify&app=' . $id . '&t=' . WPCPM_Mentor_Application::verify_signature( $id ) );
$signed = WPCPM_Mentor_Application::verify_signature( $id );
update_post_meta( $id, WPCPM_Mentor_Application::META_EMAIL, WPCPM_Mentor_Application::email_hash( 'other@example.test' ) );
ck( 'and the signature is bound to the address: another address, another signature', $signed !== WPCPM_Mentor_Application::verify_signature( $id ), true );

ck( 'an address is not confirmed until the link is followed', WPCPM_Mentor_Application::is_confirmed( $id ), false );
ck( 'confirming stamps it once, with a row in the history', array( WPCPM_Mentor_Application::confirm( $id ), WPCPM_Mentor_Application::is_confirmed( $id ), WPCPM_Mentor_Application::confirm( $id ), count( array_keys( array_column( WPCPM_Mentor_Application::events( $id ), 'event' ), 'address confirmed', true ) ) ), array( true, true, false, 1 ) );

echo "\n=== The lists ===\n";

fresh();
$first  = WPCPM_Mentor_Application::store( answers(), 'new', array(), array() );
$second = WPCPM_Mentor_Application::store( answers(), 'held', array(), array() );
$GLOBALS['now'] -= DAY_IN_SECONDS;
$older  = WPCPM_Mentor_Application::store( answers(), 'new', array(), array() );
$GLOBALS['now'] += DAY_IN_SECONDS;
$picked = WPCPM_Mentor_Application::store( answers(), 'new', array(), array() );
WPCPM_Mentor_Application::decide( $picked, 'selected', 'selected', 7 );
$spam = WPCPM_Mentor_Application::store( answers(), 'spam', array(), array() );

ck( 'the open ones, oldest first and by ID within one second', array_map( function ( $p ) { return $p->ID; }, WPCPM_Mentor_Application::applications( WPCPM_Mentor_Application::open_states() ) ), array( $older, $first, $second ) );
ck( 'with a ceiling', array_map( function ( $p ) { return $p->ID; }, WPCPM_Mentor_Application::applications( WPCPM_Mentor_Application::open_states(), 2 ) ), array( $older, $first ) );
ck( 'counted by state, and waiting means the four open states', array( WPCPM_Mentor_Application::count_in( array( 'selected' ) ), WPCPM_Mentor_Application::count_in( array( 'spam', 'selected' ) ), WPCPM_Mentor_Application::waiting_count() ), array( 1, 2, 3 ) );
ck( 'and a state that is not one reads no rows, never every row', array( WPCPM_Mentor_Application::applications( array( 'approved' ) ), WPCPM_Mentor_Application::count_in( array() ) ), array( array(), 0 ) );

echo "\n=== The daily run: the lapse clock, then retention ===\n";

$GLOBALS['settings'] = array();

/** The settings the daily run reads, as a check sets them. */
class WPCPM_Settings {
	public static function get_value( $key, $fallback = null ) {
		return array_key_exists( $key, $GLOBALS['settings'] ) ? $GLOBALS['settings'][ $key ] : $fallback;
	}
}

/** What the daily check found of an application, and when: now, unless the call says so. */
function looked( $id, $state = 'not_completed', $at = 0 ) {
	update_post_meta( $id, WPCPM_Mentor_Application::META_CHECKED, array( 'at' => $at > 0 ? $at : $GLOBALS['now'], 'state' => $state, 'message' => '' ) );
}

/** One application in a state, its last event that many days before the clock. */
function aged( $state, $days_ago, $event = '' ) {
	$id = WPCPM_Mentor_Application::store( answers(), 'new', array(), array() );
	$GLOBALS['pmeta'][ $id ][ WPCPM_Mentor_Application::META_EVENT ][0]['at'] = $GLOBALS['now'] - ( $days_ago + 1 ) * DAY_IN_SECONDS;

	if ( 'new' !== $state ) {
		WPCPM_Mentor_Application::decide( $id, $state, '' !== $event ? $event : $state, 7, '', $GLOBALS['now'] - $days_ago * DAY_IN_SECONDS );
	}

	return $id;
}

fresh();
$GLOBALS['hooks'] = array();
$GLOBALS['cron']  = array();
WPCPM_Mentor_Application::init();
WPCPM_Mentor_Application::schedule();
ck( 'the daily run is hooked and put on the clock once a day, on every load where it is missing', array( isset( $GLOBALS['hooks']['wpcpm_mentor_applications_daily'] ), $GLOBALS['cron']['wpcpm_mentor_applications_daily']['every'] ?? null, in_array( array( 'WPCPM_Mentor_Application', 'schedule' ), $GLOBALS['hooks']['init'], true ) ), array( true, 'daily', true ) );

fresh();
$GLOBALS['settings'] = array( 'mentor_lapse_days' => 90 );
$young               = aged( 'selected', 89, 'selected' );
$old                 = aged( 'selected', 91, 'selected' );
$open                = aged( 'info', 400, 'information requested' );
looked( $young );
looked( $old );
ck( 'the clock lapses a row selected longer ago than the days set, and only that one', array( WPCPM_Mentor_Application::lapse( $GLOBALS['now'] ), WPCPM_Mentor_Application::state_of( get_post( $young ) ), WPCPM_Mentor_Application::state_of( get_post( $old ) ), WPCPM_Mentor_Application::state_of( get_post( $open ) ) ), array( 1, 'selected', 'lapsed', 'info' ) );
$lapsed_row = WPCPM_Mentor_Application::events( $old );
$lapsed_row = end( $lapsed_row );
ck( 'with a dated note in the history, written by the site', array( $lapsed_row['event'], $lapsed_row['actor'], $lapsed_row['note'] ), array( 'lapsed', 0, 'Approved on ' . wp_date( 'Y-m-d', $GLOBALS['now'] - 91 * DAY_IN_SECONDS ) . ', and the mentors\' course had not shown by ' . wp_date( 'Y-m-d', $GLOBALS['now'] ) . '.' ) );
WPCPM_Mentor_Application::decide( $old, 'selected', 'selected', 7, '', $GLOBALS['now'] );
ck( 'a row selected again starts its days again', array( WPCPM_Mentor_Application::lapse( $GLOBALS['now'] ), WPCPM_Mentor_Application::state_of( get_post( $old ) ) ), array( 0, 'selected' ) );
$GLOBALS['pmeta'][ $old ][ WPCPM_Mentor_Application::META_EVENT ][ count( $GLOBALS['pmeta'][ $old ][ WPCPM_Mentor_Application::META_EVENT ] ) - 1 ]['at'] = $GLOBALS['now'] - 91 * DAY_IN_SECONDS;
$GLOBALS['opts'][ WPCPM_Mentor_Application::lock_name( $old ) ] = (string) ( time() + 600 );
ck( 'a row whose lock another request holds, an activation in hand, is left tonight, and the lock with it', array( WPCPM_Mentor_Application::lapse( $GLOBALS['now'] ), WPCPM_Mentor_Application::state_of( get_post( $old ) ), $GLOBALS['opts'][ WPCPM_Mentor_Application::lock_name( $old ) ] ), array( 0, 'selected', (string) ( time() + 600 ) ) );
unset( $GLOBALS['opts'][ WPCPM_Mentor_Application::lock_name( $old ) ] );
ck( 'and lapsed once it is free, the lock let go after', array( WPCPM_Mentor_Application::lapse( $GLOBALS['now'] ), WPCPM_Mentor_Application::state_of( get_post( $old ) ), isset( $GLOBALS['opts'][ WPCPM_Mentor_Application::lock_name( $old ) ] ) ), array( 1, 'lapsed', false ) );
fresh();
$GLOBALS['settings'] = array( 'mentor_lapse_days' => 3 );
$recent              = aged( 'selected', 10, 'selected' );
ck( 'and a setting below two weeks is read as two weeks: a row selected ten days ago stays', array( WPCPM_Mentor_Application::lapse( $GLOBALS['now'] ), WPCPM_Mentor_Application::state_of( get_post( $recent ) ) ), array( 0, 'selected' ) );

fresh();
$GLOBALS['settings'] = array(
	'application_spam_days'     => 30,
	'application_rejected_days' => 365,
	'application_approved_days' => 0,
);
$kept    = array(
	'new'      => aged( 'new', 4000 ),
	'info'     => aged( 'info', 4000, 'information requested' ),
	'second'   => aged( 'second', 4000, 'second opinion' ),
	'selected' => aged( 'selected', 80, 'selected' ),
	'active'   => aged( 'active', 4000, 'activated' ),
	'spam'     => aged( 'spam', 29, 'marked as spam' ),
	'declined' => aged( 'declined', 364, 'declined' ),
);
$gone    = array(
	'spam'     => aged( 'spam', 31, 'marked as spam' ),
	'declined' => aged( 'declined', 366, 'declined' ),
	'lapsed'   => aged( 'lapsed', 366, 'lapsed' ),
	'held'     => aged( 'held', 366, 'submitted' ),
);
ck( 'retention deletes spam after its days, and declined, lapsed and held rows after the rejected days', WPCPM_Mentor_Application::purge( $GLOBALS['now'] ), 4 );
ck( 'and keeps every new, info and second row, a selected one, an active one while approved ones are kept for ever, and the rest inside their days', array( array_map( function ( $id ) { return null !== get_post( $id ); }, $kept ), array_map( function ( $id ) { return null !== get_post( $id ); }, $gone ) ), array( array_fill_keys( array_keys( $kept ), true ), array_fill_keys( array_keys( $gone ), false ) ) );
$log = WPCPM_Mentor_Application::deletion_log();
ck( 'each deletion leaves a reference, a state, the days and a time, and nothing a person wrote', array( count( $log ), array_keys( $log[0] ), $log[0]['state'], $log[0]['days'] ), array( 4, array( 'at', 'id', 'reference', 'state', 'days', 'actor' ), 'spam', 30 ) );

fresh();
$GLOBALS['settings'] = array( 'application_approved_days' => 30 );
$unwritten           = aged( 'active', 40, 'activated' );
$written             = aged( 'active', 40, 'activated' );
update_post_meta( $unwritten, WPCPM_Mentor_Application::META_AIRTABLE, array( 'state' => 'refused' ) );
update_post_meta( $written, WPCPM_Mentor_Application::META_AIRTABLE, array( 'state' => 'created' ) );
ck( 'retention keeps an active application whose Airtable row is not written, whatever the approved days say', array( WPCPM_Mentor_Application::purge( $GLOBALS['now'] ), null !== get_post( $unwritten ), null !== get_post( $written ) ), array( 1, true, false ) );

// What the daily run does, in order, read from its body: the activation's class is not loaded here.
preg_match( '/public static function daily\(\) \{(.*?)\n\t\}/s', (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-application.php' ), $daily_body );
$daily_body = isset( $daily_body[1] ) ? $daily_body[1] : '';
$daily_at   = array( strpos( $daily_body, 'self::lapse(' ), strpos( $daily_body, 'WPCPM_Mentor_Activation::settle_all(' ), strpos( $daily_body, 'self::purge(' ) );
ck( 'the daily run lapses, then settles, then purges', array( ! in_array( false, $daily_at, true ), $daily_at[0] < $daily_at[1] && $daily_at[1] < $daily_at[2], false !== strpos( $daily_body, "class_exists( 'WPCPM_Mentor_Activation' )" ) ), array( true, true, true ) );
ck( 'and reminds of the course last, so one that closed tonight gets no reminder', array( $daily_at[2] < (int) strpos( $daily_body, 'WPCPM_Mentor_Reminders::run(' ), false !== strpos( $daily_body, "class_exists( 'WPCPM_Mentor_Reminders' )" ) ), array( true, true ) );

fresh();
$GLOBALS['settings'] = array( 'application_spam_days' => 30 );
$confirmed           = aged( 'spam', 31, 'marked as spam' );
WPCPM_Mentor_Application::add_event( $confirmed, WPCPM_Mentor_Application::EVENT_CONFIRMED, 0, '', $GLOBALS['now'] - 2 * DAY_IN_SECONDS );
ck( 'a spam row is deleted when its days have passed since it was filed, though its address was confirmed since: confirming does not restart them', array( WPCPM_Mentor_Application::last_at( $confirmed ) > $GLOBALS['now'] - 30 * DAY_IN_SECONDS, WPCPM_Mentor_Application::purge( $GLOBALS['now'] ), null === get_post( $confirmed ) ), array( true, 1, true ) );

echo "\n=== History survives retention ===\n";

fresh();
$GLOBALS['site_offset'] = 2 * HOUR_IN_SECONDS;
$GLOBALS['now']         = gmmktime( 9, 0, 0, 1, 10, 2027 );
$row                    = WPCPM_Mentor_Application::store( answers(), 'new', array(), array() );
WPCPM_Mentor_Application::add_event( $row, 'selected', 7, '', gmmktime( 23, 30, 0, 1, 31, 2027 ) );
WPCPM_Mentor_Application::add_event( $row, 'withdrawn', 7, '', gmmktime( 10, 0, 0, 3, 2, 2027 ) );
WPCPM_Mentor_Application::decide( $row, 'lapsed', 'lapsed', 0, '', gmmktime( 10, 0, 0, 4, 2, 2027 ) );
$spam = WPCPM_Mentor_Application::store( answers(), 'spam', array(), array() );
$counts = WPCPM_Mentor_Application::month_counts_of( get_post( $row ) );
ck(
	'a row counts once where it arrived, and each selection, decline, withdrawal and lapse in its month on the site\'s clock: 23:30 UTC on January 31 is February there',
	$counts,
	array(
		'2027-01' => array( 'received' => 1, 'selected' => 0, 'activated' => 0, 'declined' => 0, 'lapsed' => 0 ),
		'2027-02' => array( 'received' => 0, 'selected' => 1, 'activated' => 0, 'declined' => 0, 'lapsed' => 0 ),
		'2027-03' => array( 'received' => 0, 'selected' => 0, 'activated' => 0, 'declined' => 0, 'lapsed' => 1 ),
		'2027-04' => array( 'received' => 0, 'selected' => 0, 'activated' => 0, 'declined' => 0, 'lapsed' => 1 ),
	)
);
ck( 'and a spam row counts for nothing', WPCPM_Mentor_Application::month_counts_of( get_post( $spam ) ), array() );
WPCPM_Mentor_Application::forget( get_post( $row ), 365, 0 );
WPCPM_Mentor_Application::forget( get_post( $spam ), 30, 0 );
ck( 'deleting a row keeps what it counted, by month, and a spam row adds nothing', WPCPM_Mentor_Application::kept_counts(), $counts );
$again = WPCPM_Mentor_Application::store( answers(), 'new', array(), array() );
$GLOBALS['now'] = gmmktime( 9, 0, 0, 2, 10, 2027 );
$later = WPCPM_Mentor_Application::store( answers(), 'new', array(), array() );
WPCPM_Mentor_Application::forget( get_post( $again ), 365, 0 );
WPCPM_Mentor_Application::forget( get_post( $later ), 365, 0 );
ck( 'and a second deletion adds to the same months', array( WPCPM_Mentor_Application::kept_counts()['2027-01']['received'], WPCPM_Mentor_Application::kept_counts()['2027-02']['received'], WPCPM_Mentor_Application::kept_counts()['2027-02']['selected'] ), array( 2, 1, 1 ) );

// Each application counts at most once per figure in a month (1.122.33): the feed answers how many
// applications reached a step that month, not how many events there were.
fresh();
$GLOBALS['site_offset'] = 2 * HOUR_IN_SECONDS;
$GLOBALS['now']         = gmmktime( 9, 0, 0, 1, 10, 2027 );
$twice                  = WPCPM_Mentor_Application::store( answers(), 'new', array(), array() );
WPCPM_Mentor_Application::add_event( $twice, 'selected', 7, '', gmmktime( 10, 0, 0, 2, 2, 2027 ) );
WPCPM_Mentor_Application::add_event( $twice, 'withdrawn', 7, '', gmmktime( 10, 0, 0, 2, 9, 2027 ) );
WPCPM_Mentor_Application::add_event( $twice, 'selected', 7, '', gmmktime( 10, 0, 0, 2, 16, 2027 ) );
WPCPM_Mentor_Application::decide( $twice, 'lapsed', 'lapsed', 0, '', gmmktime( 10, 0, 0, 2, 23, 2027 ) );
WPCPM_Mentor_Application::add_event( $twice, 'selected', 7, '', gmmktime( 10, 0, 0, 4, 2, 2027 ) );
ck(
	'an application selected twice in a month counts once there, and a withdrawal and a lapse in one month count one lapse; selected again in a later month, it counts there too',
	WPCPM_Mentor_Application::month_counts_of( get_post( $twice ) ),
	array(
		'2027-01' => array( 'received' => 1, 'selected' => 0, 'activated' => 0, 'declined' => 0, 'lapsed' => 0 ),
		'2027-02' => array( 'received' => 0, 'selected' => 1, 'activated' => 0, 'declined' => 0, 'lapsed' => 1 ),
		'2027-04' => array( 'received' => 0, 'selected' => 1, 'activated' => 0, 'declined' => 0, 'lapsed' => 0 ),
	)
);
$mentor_already = WPCPM_Mentor_Application::store( answers(), 'new', array(), array() );
WPCPM_Mentor_Application::decide( $mentor_already, 'active', WPCPM_Mentor_Application::EVENT_ALREADY_MENTOR, 7, '', gmmktime( 10, 0, 0, 1, 20, 2027 ) );
ck( 'and an application filed as already a mentor is no activation', WPCPM_Mentor_Application::month_counts_of( get_post( $mentor_already ) )['2027-01']['activated'], 0 );

// Ruling R2: an event that is no decision is never counted, however many a month holds. The list is
// every event the record names but the five a figure reads (selected, activated, declined, lapsed,
// withdrawn) and the spam filing, which a spam row's state already leaves out.
$not_decisions = array(
	WPCPM_Mentor_Application::EVENT_SUBMITTED,
	WPCPM_Mentor_Application::EVENT_CONFIRMED,
	WPCPM_Mentor_Application::EVENT_INFO,
	WPCPM_Mentor_Application::EVENT_SECOND,
	WPCPM_Mentor_Application::EVENT_REOPENED,
	WPCPM_Mentor_Application::EVENT_REOPENED_ACKNOWLEDGED,
	WPCPM_Mentor_Application::EVENT_ACKNOWLEDGED,
	WPCPM_Mentor_Application::EVENT_LINK_RESENT,
	WPCPM_Mentor_Application::EVENT_AIRTABLE_WRITTEN,
	WPCPM_Mentor_Application::EVENT_AIRTABLE_REFUSED,
	WPCPM_Mentor_Application::EVENT_ALREADY_MENTOR,
	WPCPM_Mentor_Application::EVENT_AIRTABLE_SETTLED,
	WPCPM_Mentor_Application::EVENT_INVITE_UNQUEUED,
);
$quiet         = WPCPM_Mentor_Application::store( answers(), 'new', array(), array() );
foreach ( $not_decisions as $at => $event ) {
	WPCPM_Mentor_Application::add_event( $quiet, $event, 7, '', gmmktime( 10, 0, 0, 1, 11 + $at, 2027 ) );
}
ck( 'an event that is no decision, the Airtable row settled and written and refused and the acknowledgement among them, counts for nothing but the row\'s arrival',
	WPCPM_Mentor_Application::month_counts_of( get_post( $quiet ) ),
	array( '2027-01' => array( 'received' => 1, 'selected' => 0, 'activated' => 0, 'declined' => 0, 'lapsed' => 0 ) ) );
$activated = WPCPM_Mentor_Application::store( answers(), 'new', array(), array() );
WPCPM_Mentor_Application::decide( $activated, 'active', WPCPM_Mentor_Application::EVENT_ACTIVATED, 7, '', gmmktime( 10, 0, 0, 1, 20, 2027 ) );
WPCPM_Mentor_Application::add_event( $activated, WPCPM_Mentor_Application::EVENT_AIRTABLE_REFUSED, 0, '', gmmktime( 10, 0, 1, 1, 20, 2027 ) );
WPCPM_Mentor_Application::add_event( $activated, WPCPM_Mentor_Application::EVENT_AIRTABLE_WRITTEN, 7, '', gmmktime( 10, 0, 0, 1, 21, 2027 ) );
WPCPM_Mentor_Application::add_event( $activated, WPCPM_Mentor_Application::EVENT_AIRTABLE_SETTLED, 7, '', gmmktime( 10, 0, 0, 1, 22, 2027 ) );
WPCPM_Mentor_Application::add_event( $activated, WPCPM_Mentor_Application::EVENT_ACTIVATED, 7, '', gmmktime( 10, 0, 0, 1, 23, 2027 ) );
ck( 'an activation counts once in its month, with its Airtable row refused, written and settled around it and a second activation entry the same month',
	WPCPM_Mentor_Application::month_counts_of( get_post( $activated ) ),
	array( '2027-01' => array( 'received' => 1, 'selected' => 0, 'activated' => 1, 'declined' => 0, 'lapsed' => 0 ) ) );

echo "\n=== What an activation keeps on the row (1.122.33) ===\n";

fresh();
$kept_row = WPCPM_Mentor_Application::store( answers(), 'new', array(), array() );
ck( 'one lock per application, under a prefix of its own, held ten minutes at most', array( WPCPM_Mentor_Application::lock_name( $kept_row ), WPCPM_Mentor_Application::LOCK_TTL ), array( 'wpcpm_mapp_lock_' . $kept_row, 600 ) );
ck( 'a row never made a mentor has no account, no Airtable row, no problem and was found by nothing',
	array( WPCPM_Mentor_Application::user_of( get_post( $kept_row ) ), WPCPM_Mentor_Application::airtable_of( get_post( $kept_row ) ), WPCPM_Mentor_Application::problem_of( get_post( $kept_row ) ), WPCPM_Mentor_Application::linked_by_of( get_post( $kept_row ) ) ),
	array( 0, array(), array(), '' ) );
update_post_meta( $kept_row, WPCPM_Mentor_Application::META_USER, '1001' );
update_post_meta( $kept_row, WPCPM_Mentor_Application::META_AIRTABLE, array( 'state' => 'refused', 'error' => 'No.' ) );
update_post_meta( $kept_row, WPCPM_Mentor_Application::META_PROBLEM, array( 'message' => 'Could not.' ) );
update_post_meta( $kept_row, WPCPM_Mentor_Application::META_LINKED_BY, 'login' );
ck( 'and the readers answer whole shapes from what is stored, a missing key filled in',
	array( WPCPM_Mentor_Application::user_of( get_post( $kept_row ) ), WPCPM_Mentor_Application::airtable_of( get_post( $kept_row ) ), WPCPM_Mentor_Application::problem_of( get_post( $kept_row ) ), WPCPM_Mentor_Application::linked_by_of( get_post( $kept_row ) ) ),
	array( 1001, array( 'state' => 'refused', 'how' => '', 'record' => '', 'error' => 'No.', 'left_out' => array(), 'at' => 0 ), array( 'at' => 0, 'message' => 'Could not.' ), 'login' ) );
update_post_meta( $kept_row, WPCPM_Mentor_Application::META_AIRTABLE, 'not a row' );
update_post_meta( $kept_row, WPCPM_Mentor_Application::META_PROBLEM, array( 'at' => 5 ) );
ck( 'while a value stored in another shape reads as none', array( WPCPM_Mentor_Application::airtable_of( get_post( $kept_row ) ), WPCPM_Mentor_Application::problem_of( get_post( $kept_row ) ) ), array( array(), array() ) );

echo "\n=== What the Mentor Status Checker notes on the row (1.122.33) ===\n";

// The real note_check() and last_check() as a pair: the checker's own suite stands both in, so it could
// not tell if what one writes the other reads (ruling P7).
fresh();
$checked_row = WPCPM_Mentor_Application::store( answers(), 'new', array(), array() );
ck( 'a row the checker never looked up has no check, and the meta it keeps one under is named for the record',
	array( WPCPM_Mentor_Application::META_CHECKED, WPCPM_Mentor_Application::last_check( get_post( $checked_row ) ) ),
	array( '_wpcpm_mapp_checked', array() ) );
$noted_after = time();
WPCPM_Mentor_Application::note_check( $checked_row, 'not_completed', 'The course does not show yet.' );
$noted_before = time();
$noted        = WPCPM_Mentor_Application::last_check( get_post( $checked_row ) );
ck( 'what note_check() writes last_check() reads: the moment of the check, its state and its message, in that order',
	array( array_keys( $noted ), $noted['at'] >= $noted_after && $noted['at'] <= $noted_before, $noted['state'], $noted['message'] ),
	array( array( 'at', 'state', 'message' ), true, 'not_completed', 'The course does not show yet.' ) );
ck( 'and it is stored whole under the meta, as the three keys',
	array_keys( (array) get_post_meta( $checked_row, WPCPM_Mentor_Application::META_CHECKED, true ) ), array( 'at', 'state', 'message' ) );
WPCPM_Mentor_Application::note_check( $checked_row, 'error', 'Could not reach C:\\path "profiles".' );
$again = WPCPM_Mentor_Application::last_check( get_post( $checked_row ) );
ck( 'a later check replaces the earlier one, and a message keeps its backslash and its quotes', array( $again['state'], $again['message'] ), array( 'error', 'Could not reach C:\\path "profiles".' ) );
WPCPM_Mentor_Application::note_check( $checked_row, 'completed', '' );
ck( 'a check that has nothing to say is kept with an empty message', array( WPCPM_Mentor_Application::last_check( get_post( $checked_row ) )['state'], WPCPM_Mentor_Application::last_check( get_post( $checked_row ) )['message'] ), array( 'completed', '' ) );
update_post_meta( $checked_row, WPCPM_Mentor_Application::META_CHECKED, 'not a check' );
$odd_shape = WPCPM_Mentor_Application::last_check( get_post( $checked_row ) );
update_post_meta( $checked_row, WPCPM_Mentor_Application::META_CHECKED, array( 'at' => 5, 'message' => 'No state.' ) );
ck( 'while a value stored in another shape, or with no state, reads as never', array( $odd_shape, WPCPM_Mentor_Application::last_check( get_post( $checked_row ) ) ), array( array(), array() ) );

echo "\n=== Applications the import brought wait for the switch ===\n";

/** What a call answers, or the error it raised, so a missing method fails one check and not the run. */
function answer_of( callable $call ) {
	try {
		return $call();
	} catch ( Throwable $thrown ) {
		return 'ERROR ' . get_class( $thrown ) . ': ' . $thrown->getMessage();
	}
}

/** The IDs of posts, in the order given. */
function ids_of( $posts ) {
	return is_array( $posts ) ? array_map( function ( $p ) { return $p->ID; }, $posts ) : $posts;
}

/**
 * The fixture: 801 made by the site and selected on 1 December 2026; 802 and 803 brought by the import, selected
 * by it in March and April 2025, 803 with a key padded with spaces; the clock on Thursday 17 December 2026, 10:00 UTC.
 */
function imported_world( $site = false ) {
	fresh();
	$GLOBALS['settings']    = array( 'mentor_lapse_days' => 90 );
	$GLOBALS['switched_at'] = 0;
	$GLOBALS['site_offset'] = 0;
	$GLOBALS['now']         = gmmktime( 10, 0, 0, 12, 17, 2026 );
	$GLOBALS['next_id']     = 801;

	if ( $site ) {
		$GLOBALS['settings']['people_on_site'] = true;
	}

	$made = WPCPM_Mentor_Application::store( answers( array( 'name' => 'Źdźbło Łąkowe', 'email' => 'zdzblo@example.org' ) ), 'new', array(), array() );
	WPCPM_Mentor_Application::decide( $made, 'selected', 'selected', 0, '', gmmktime( 10, 0, 0, 12, 1, 2026 ) );

	$one = WPCPM_Mentor_Application::store( answers( array( 'name' => 'Pădure Înaltă', 'email' => 'padure@example.org' ) ), 'new', array(), array() );
	WPCPM_Mentor_Application::decide( $one, 'selected', 'selected', 0, '', gmmktime( 10, 0, 0, 3, 1, 2025 ) );
	update_post_meta( $one, WPCPM_People_Move::META_IMPORTED, 'recMNT00000000002' );

	$two = WPCPM_Mentor_Application::store( answers( array( 'name' => 'Câmp Larg', 'email' => 'camp@example.org' ) ), 'new', array(), array() );
	WPCPM_Mentor_Application::decide( $two, 'selected', 'selected', 0, '', gmmktime( 10, 0, 0, 4, 1, 2025 ) );
	update_post_meta( $two, WPCPM_People_Move::META_IMPORTED, ' recMNT00000000003 ' );

	return array( $made, $one, $two );
}

/** The months an application counts, as the feed adds them. */
function counted_months( $id ) {
	return WPCPM_Mentor_Application::month_counts_of( get_post( $id ) );
}

list( $made, $one, $two ) = imported_world();
ck( 'the fixture is three selected applications, 801 made by the site and the two the import brought', array( $made, $one, $two, WPCPM_Mentor_Application::count_in( array( 'selected' ) ) ), array( 801, 802, 803, 3 ) );

echo "\n--- With the setting off ---\n";

ck( 'listed() lists the application the site made and neither of the two the import brought, a key padded with spaces included', answer_of( function () { return ids_of( WPCPM_Mentor_Application::listed( array( 'selected' ) ) ); } ), array( 801 ) );
ck( 'count_listed() counts the same one', answer_of( function () { return WPCPM_Mentor_Application::count_listed( array( 'selected' ) ); } ), 1 );
ck( 'applications() and count_in() are unchanged: all three', array( ids_of( WPCPM_Mentor_Application::applications( array( 'selected' ) ) ), WPCPM_Mentor_Application::count_in( array( 'selected' ) ) ), array( array( 801, 802, 803 ), 3 ) );
ck( 'a ceiling counts the listed ones: one row is read where three are selected', answer_of( function () { return ids_of( WPCPM_Mentor_Application::listed( array( 'selected' ), 1 ) ); } ), array( 801 ) );
ck( 'a state that is not one reads no rows, never every row', answer_of( function () { return array( WPCPM_Mentor_Application::listed( array( 'approved' ) ), WPCPM_Mentor_Application::count_listed( array() ) ); } ), array( array(), 0 ) );

list( $made, $one, $two ) = imported_world();
$blank = WPCPM_Mentor_Application::store( answers(), 'new', array(), array() );
WPCPM_Mentor_Application::decide( $blank, 'selected', 'selected', 0, '', gmmktime( 10, 0, 0, 12, 2, 2026 ) );
update_post_meta( $blank, WPCPM_People_Move::META_IMPORTED, '' );
ck( 'an application with an empty import key is not dormant: it is listed', answer_of( function () { return ids_of( WPCPM_Mentor_Application::listed( array( 'selected' ) ) ); } ), array( 801, $blank ) );

list( $made, $one, $two ) = imported_world();
ck( 'the lapse run leaves 802 and 803 selected, whatever their age: they are 1,000 days past 90', answer_of( function () use ( $one, $two ) { return array( WPCPM_Mentor_Application::lapse( $GLOBALS['now'] ), WPCPM_Mentor_Application::state_of( get_post( $one ) ), WPCPM_Mentor_Application::state_of( get_post( $two ) ) ); } ), array( 0, 'selected', 'selected' ) );
ck( 'and acts on 801 as it always did: selected on 1 December, it closes from 1 March, here with the run of the 2nd', answer_of( function () use ( $made, $one, $two ) { looked( $made, 'not_completed', gmmktime( 6, 0, 0, 3, 2, 2027 ) ); return array( WPCPM_Mentor_Application::lapse( gmmktime( 10, 0, 0, 3, 2, 2027 ) ), WPCPM_Mentor_Application::state_of( get_post( $made ) ), WPCPM_Mentor_Application::state_of( get_post( $one ) ), WPCPM_Mentor_Application::state_of( get_post( $two ) ) ); } ), array( 1, 'lapsed', 'selected', 'selected' ) );

// Retention reads the same list: a declined application the import brought is kept, one the site made is deleted.
list( $made, $one, $two ) = imported_world();
$GLOBALS['settings']['application_rejected_days'] = 365;
$old_site     = aged( 'declined', 400, 'declined' );
$old_imported = aged( 'declined', 400, 'declined' );
update_post_meta( $old_imported, WPCPM_People_Move::META_IMPORTED, 'recMNT00000000004' );
ck( 'retention deletes a declined application the site made, and keeps one the import brought', answer_of( function () use ( $old_site, $old_imported ) { return array( WPCPM_Mentor_Application::purge( $GLOBALS['now'] ), null === get_post( $old_site ), null !== get_post( $old_imported ) ); } ), array( 1, true, true ) );

list( $made, $one, $two ) = imported_world();
ck( 'an imported application counts nothing for the feed while the setting is off', answer_of( function () use ( $one, $two ) { return array( counted_months( $one ), counted_months( $two ) ); } ), array( array(), array() ) );
ck( 'and 801 counts as it did: received and selected in December', counted_months( $made ), array( '2026-12' => array( 'received' => 1, 'selected' => 1, 'activated' => 0, 'declined' => 0, 'lapsed' => 0 ) ) );
ck( 'is_dormant() is true for the two and false for 801, for an ID that is no application and for a page', answer_of( function () use ( $made, $one, $two ) { return array( WPCPM_People_Move::is_dormant( $one ), WPCPM_People_Move::is_dormant( $two ), WPCPM_People_Move::is_dormant( $made ), WPCPM_People_Move::is_dormant( 999 ) ); } ), array( true, true, false, false ) );

echo "\n--- Once the site keeps the record ---\n";

list( $made, $one, $two ) = imported_world( true );
$GLOBALS['switched_at'] = gmmktime( 0, 0, 0, 12, 28, 2026 );
ck( 'in site mode listed() and count_listed() are applications() and count_in(): all three', answer_of( function () { return array( ids_of( WPCPM_Mentor_Application::listed( array( 'selected' ) ) ), WPCPM_Mentor_Application::count_listed( array( 'selected' ) ) ); } ), array( array( 801, 802, 803 ), 3 ) );
ck( 'and nothing is dormant: is_dormant() is false for all three', answer_of( function () use ( $made, $one, $two ) { return array( WPCPM_People_Move::is_dormant( $made ), WPCPM_People_Move::is_dormant( $one ), WPCPM_People_Move::is_dormant( $two ) ); } ), array( false, false, false ) );

// The first night after the switch: about 67 past selections would lapse if the lapse counted from the selection.
foreach ( array( 90, 14 ) as $days ) {
	list( $made, $one, $two ) = imported_world( true );
	$GLOBALS['switched_at']              = gmmktime( 0, 0, 0, 12, 28, 2026 );
	$GLOBALS['settings']['mentor_lapse_days'] = $days;
	ck( "the first night, with {$days} days set, lapses neither 802 nor 803 and answers 0 for them", answer_of( function () use ( $made, $one, $two ) { foreach ( array( $made, $one, $two ) as $id ) { looked( $id, 'not_completed', gmmktime( 0, 10, 0, 12, 29, 2026 ) ); } $lapsed = WPCPM_Mentor_Application::lapse( gmmktime( 0, 15, 0, 12, 29, 2026 ) ); return array( $lapsed, WPCPM_Mentor_Application::state_of( get_post( $one ) ), WPCPM_Mentor_Application::state_of( get_post( $two ) ), WPCPM_Mentor_Application::state_of( get_post( $made ) ) ); } ), array( 14 === $days ? 1 : 0, 'selected', 'selected', 14 === $days ? 'lapsed' : 'selected' ) );
}

list( $made, $one, $two ) = imported_world( true );
$GLOBALS['switched_at'] = gmmktime( 0, 0, 0, 12, 28, 2026 );
ck( 'the first night the feed holds nothing of either: no received month, and no month of 2025', answer_of( function () use ( $one, $two ) { return array( counted_months( $one ), counted_months( $two ) ); } ), array( array(), array() ) );
ck( 'while 801 counts as it did', counted_months( $made ), array( '2026-12' => array( 'received' => 1, 'selected' => 1, 'activated' => 0, 'declined' => 0, 'lapsed' => 0 ) ) );

list( $made, $one, $two ) = imported_world( true );
$GLOBALS['switched_at'] = gmmktime( 0, 0, 0, 12, 28, 2026 );
$before = answer_of( function () use ( $one ) { return WPCPM_Mentor_Application::lapse( gmmktime( 10, 0, 0, 3, 27, 2027 ) ) . '/' . WPCPM_Mentor_Application::state_of( get_post( $one ) ); } );
ck( 'on 27 March 2027, 89 days and ten hours after the switch, 802 is not due', $before, '1/selected' );
$after = answer_of( function () use ( $one, $two ) { looked( $one, 'not_completed', gmmktime( 6, 0, 0, 3, 29, 2027 ) ); looked( $two, 'not_completed', gmmktime( 6, 0, 0, 3, 29, 2027 ) ); return array( WPCPM_Mentor_Application::lapse( gmmktime( 10, 0, 0, 3, 29, 2027 ) ), WPCPM_Mentor_Application::state_of( get_post( $one ) ), WPCPM_Mentor_Application::state_of( get_post( $two ) ) ); } );
ck( 'and on 29 March it lapses, and so does 803', $after, array( 2, 'lapsed', 'lapsed' ) );
// Found by its event: the application was received on the real day, which may be later than the lapse above.
$note = array_column( WPCPM_Mentor_Application::events( $one ), 'note', 'event' );
ck( 'the note names the day the applicant was selected, never the day of the switch', $note[ WPCPM_Mentor_Application::EVENT_LAPSED ] ?? null, 'Approved on 2025-03-01, and the mentors\' course had not shown by 2027-03-29.' );
ck( 'the feed then holds only what happened since the switch: the lapse, in March 2027, and no month before December 2026', answer_of( function () use ( $one ) { return counted_months( $one ); } ), array( '2027-03' => array( 'received' => 0, 'selected' => 0, 'activated' => 0, 'declined' => 0, 'lapsed' => 1 ) ) );

list( $made, $one, $two ) = imported_world( true );
$GLOBALS['switched_at'] = gmmktime( 0, 0, 0, 12, 28, 2026 );
answer_of( function () { WPCPM_Mentor_Application::lapse( gmmktime( 10, 0, 0, 3, 31, 2027 ) ); } );
WPCPM_Mentor_Application::decide( $one, 'selected', 'selected', 0, '', gmmktime( 10, 0, 0, 4, 2, 2027 ) );
$before_due = answer_of( function () use ( $one ) { return array( WPCPM_Mentor_Application::lapse( gmmktime( 10, 0, 0, 6, 30, 2027 ) ), WPCPM_Mentor_Application::state_of( get_post( $one ) ) ); } );
$on_due     = answer_of( function () use ( $one ) { looked( $one, 'not_completed', gmmktime( 6, 0, 0, 7, 1, 2027 ) ); return array( WPCPM_Mentor_Application::lapse( gmmktime( 10, 0, 0, 7, 1, 2027 ) ), WPCPM_Mentor_Application::state_of( get_post( $one ) ) ); } );
ck( 'an imported application that lapsed after the switch and was selected again on 2 April 2027 is not due on 30 June, and lapses on 1 July', array( $before_due, $on_due ), array( array( 0, 'selected' ), array( 1, 'lapsed' ) ) );

list( $made, $one, $two ) = imported_world( true );
$GLOBALS['switched_at'] = gmmktime( 0, 0, 0, 12, 28, 2026 );
update_post_meta( $one, WPCPM_People_Move::META_IMPORTED, '   ' );
ck( 'a key of spaces alone is no import key: that application lapses on the first night, as one the site made does', answer_of( function () use ( $one, $two ) { return array( WPCPM_Mentor_Application::lapse( gmmktime( 0, 15, 0, 12, 29, 2026 ) ), WPCPM_Mentor_Application::state_of( get_post( $one ) ), WPCPM_Mentor_Application::state_of( get_post( $two ) ) ); } ), array( 1, 'lapsed', 'selected' ) );

list( $made, $one, $two ) = imported_world( true );
$GLOBALS['switched_at'] = gmmktime( 0, 0, 0, 12, 28, 2026 );
update_post_meta( $one, WPCPM_People_Move::META_IMPORTED, '  recMNT00000000002  ' );
ck( 'while a key padded with spaces around a record ID still counts as the import\'s: its clock runs from the switch', answer_of( function () use ( $one ) { return array( WPCPM_Mentor_Application::lapse( gmmktime( 0, 15, 0, 12, 29, 2026 ) ), WPCPM_Mentor_Application::state_of( get_post( $one ) ) ); } ), array( 0, 'selected' ) );

list( $made, $one, $two ) = imported_world( true );
$GLOBALS['switched_at'] = 0;
ck( 'with the setting on and no stamp, 802 is not due on any day', answer_of( function () use ( $one, $two ) { return array( WPCPM_Mentor_Application::lapse( gmmktime( 10, 0, 0, 1, 1, 2030 ) ), WPCPM_Mentor_Application::state_of( get_post( $one ) ), WPCPM_Mentor_Application::state_of( get_post( $two ) ) ); } ), array( 1, 'selected', 'selected' ) );
ck( 'and counts nothing for the feed', answer_of( function () use ( $one ) { return counted_months( $one ); } ), array() );

list( $made, $one, $two ) = imported_world( true );
$GLOBALS['switched_at'] = gmmktime( 0, 0, 0, 12, 28, 2026 );
WPCPM_Mentor_Application::add_event( $one, 'selected', 7, '', gmmktime( 10, 0, 0, 1, 5, 2027 ) );
WPCPM_Mentor_Application::forget( get_post( $one ), 0, 7 );
ck( 'retention keeps the same rule: a deleted imported application leaves in the kept counts only what it counted since the switch', answer_of( function () { return WPCPM_Mentor_Application::kept_counts(); } ), array( '2027-01' => array( 'received' => 0, 'selected' => 1, 'activated' => 0, 'declined' => 0, 'lapsed' => 0 ) ) );

echo "\n=== The day an application closes is the day it is told to close ===\n";

/** Whether an application selected at a moment is closed by a run at another, right after a look; the site's clock is two hours ahead. */
function closed_by( $selected, $run ) {
	fresh();
	$GLOBALS['settings']    = array( 'mentor_lapse_days' => 90 );
	$GLOBALS['site_offset'] = 2 * HOUR_IN_SECONDS;
	$id                     = WPCPM_Mentor_Application::store( answers(), 'new', array(), array() );
	WPCPM_Mentor_Application::decide( $id, 'selected', 'selected', 7, '', strtotime( $selected . ' UTC' ) );
	$closes = WPCPM_Mentor_Application::closes_at( get_post( $id ) );
	looked( $id, 'not_completed', strtotime( $run . ' UTC' ) );

	return array( wp_date( 'Y-m-d', $closes ), WPCPM_Mentor_Application::lapse( strtotime( $run . ' UTC' ) ) );
}

ck( 'selected on 3 December late in the evening, it closes on 3 March, with the run of that morning', array( closed_by( '2026-12-03 20:30:00', '2027-03-02 21:59:00' ), closed_by( '2026-12-03 20:30:00', '2027-03-03 06:00:00' ) ), array( array( '2027-03-03', 0 ), array( '2027-03-03', 1 ) ) );
ck( 'the day is the site\'s: selected at 23:30 UTC on 2 December, which is 3 December there, it is open until the site\'s 3 March begins', array( closed_by( '2026-12-02 23:30:00', '2027-03-02 21:59:00' ), closed_by( '2026-12-02 23:30:00', '2027-03-02 22:00:00' ) ), array( array( '2027-03-03', 0 ), array( '2027-03-03', 1 ) ) );

/**
 * The days around the closing of an application selected on 3 December 2026, which closes on 3 March 2027; the site's clock
 * is two hours ahead of UTC.
 *
 * @param array $steps Each a moment in the site's time and what came then: `run` for the closing, else what a look found.
 * @return array The moment of the run that closed it and the note it left, or none.
 */
function closed_in( array $steps ) {
	fresh();
	$GLOBALS['settings']    = array( 'mentor_lapse_days' => 90 );
	$GLOBALS['site_offset'] = 2 * HOUR_IN_SECONDS;
	$id                     = WPCPM_Mentor_Application::store( answers(), 'new', array(), array() );
	WPCPM_Mentor_Application::decide( $id, 'selected', 'selected', 7, '', strtotime( '2026-12-03 10:00:00 UTC' ) );

	foreach ( $steps as list( $when, $what ) ) {
		$at = strtotime( $when . ':00 UTC' ) - 2 * HOUR_IN_SECONDS;

		if ( 'run' !== $what ) {
			looked( $id, $what, $at );
		} elseif ( WPCPM_Mentor_Application::lapse( $at ) > 0 ) {
			$events = WPCPM_Mentor_Application::events( $id );

			return array( $when, end( $events )['note'] );
		}
	}

	return array();
}

$not_shown = static function ( $day ) { return 'Approved on 2026-12-03, and the mentors\' course had not shown by ' . $day . '.'; };
$not_read  = 'Approved on 2026-12-03. It was to close on 2027-03-03, and the profile was not read on that day or since.';
ck( 'the run of its closing day leaves it while the last look is of the day before, and the look of that day lets it close', array(
	closed_in( array( array( '2027-03-02 06:00', 'not_completed' ), array( '2027-03-03 00:30', 'run' ) ) ),
	closed_in( array( array( '2027-03-02 06:00', 'not_completed' ), array( '2027-03-03 00:30', 'run' ), array( '2027-03-03 06:00', 'not_completed' ), array( '2027-03-03 06:05', 'run' ) ) ),
), array( array(), array( '2027-03-03 06:05', $not_shown( '2027-03-03' ) ) ) );
ck( 'the day begins at midnight on the site\'s clock: a look at 23:59 is of the day before, one at 00:01 is not', array(
	closed_in( array( array( '2027-03-02 23:59', 'not_completed' ), array( '2027-03-03 00:30', 'run' ) ) ),
	closed_in( array( array( '2027-03-03 00:01', 'not_completed' ), array( '2027-03-03 00:30', 'run' ) ) ),
), array( array(), array( '2027-03-03 00:30', $not_shown( '2027-03-03' ) ) ) );
$runs = array( array( '2027-03-02 22:00', 'run' ), array( '2027-03-03 22:00', 'run' ), array( '2027-03-04 22:00', 'run' ), array( '2027-03-05 00:05', 'run' ) );
ck( 'with no look since the day began, it closes two days later, and the note says that the profile could not be read: never looked at, last looked at before, or no profile to read', array(
	closed_in( $runs ),
	closed_in( array_merge( array( array( '2027-02-20 06:00', 'not_completed' ) ), $runs ) ),
	closed_in( array_merge( array( array( '2027-02-20 06:00', 'no_username' ) ), $runs ) ),
), array_fill( 0, 3, array( '2027-03-05 00:05', $not_read ) ) );
ck( 'looks that could not read it count for none, and the first one that could lets it close', array(
	closed_in( array( array( '2027-03-03 06:00', 'error' ), $runs[1], array( '2027-03-04 06:00', 'not_found' ), $runs[2], $runs[3] ) ),
	closed_in( array( array( '2027-03-03 06:00', 'error' ), $runs[1], array( '2027-03-04 06:00', 'not_completed' ), $runs[2], $runs[3] ) ),
), array( array( '2027-03-05 00:05', $not_read ), array( '2027-03-04 22:00', $not_shown( '2027-03-04' ) ) ) );

ck( 'one whose last look found the course never closes by itself, on no day, and closes when a later look does not find it any more', array(
	closed_in( array_merge( array( array( '2027-02-20 06:00', 'completed' ) ), $runs, array( array( '2027-06-01 00:30', 'run' ) ) ) ),
	closed_in( array( array( '2027-03-03 06:00', 'completed' ), array( '2027-03-03 06:05', 'run' ), array( '2027-09-01 00:30', 'run' ) ) ),
	closed_in( array( array( '2027-02-20 06:00', 'completed' ), $runs[3], array( '2027-03-06 06:00', 'not_completed' ), array( '2027-03-06 06:05', 'run' ) ) ),
), array( array(), array(), array( '2027-03-06 06:05', $not_shown( '2027-03-06' ) ) ) );
fresh();
$shows = aged( 'selected', 100, 'selected' );
WPCPM_Mentor_Application::note_check( $shows, 'completed', '' );
$no_day = WPCPM_Mentor_Application::closes_at( get_post( $shows ) );
$kept   = array();
foreach ( array( 'error', 'not_found', 'no_username', 'not_completed', 'error' ) as $found ) {
	WPCPM_Mentor_Application::note_check( $shows, $found, 'A message.' );
	$kept[] = WPCPM_Mentor_Application::last_check( get_post( $shows ) )['state'];
}
ck( 'it has no day it closes, and a later look that could not read the profile does not take back that the course showed, while one that read it does', array( $no_day, $kept ), array( 0, array( 'completed', 'completed', 'completed', 'not_completed', 'error' ) ) );

/** The same days with every look noted as the check notes it, each in place of the one before. */
function closed_on_looks( array $steps ) {
	fresh();
	$GLOBALS['settings']    = array( 'mentor_lapse_days' => 90 );
	$GLOBALS['site_offset'] = 2 * HOUR_IN_SECONDS;
	$id                     = WPCPM_Mentor_Application::store( answers(), 'new', array(), array() );
	WPCPM_Mentor_Application::decide( $id, 'selected', 'selected', 7, '', strtotime( '2026-12-03 10:00:00 UTC' ) );

	foreach ( $steps as list( $when, $found ) ) {
		WPCPM_Mentor_Application::note_check( $id, $found, '', strtotime( $when . ':00 UTC' ) - 2 * HOUR_IN_SECONDS );
	}

	$closed = WPCPM_Mentor_Application::lapse( strtotime( '2027-03-05 00:05:00 UTC' ) - 2 * HOUR_IN_SECONDS );
	$events = WPCPM_Mentor_Application::events( $id );

	return array( $closed, $closed > 0 ? end( $events )['note'] : '', WPCPM_Mentor_Application::last_check( get_post( $id ) )['state'] );
}
ck( 'a look that could read the profile since the day began counts also when later ones could not, and the note then does not say that none could', array(
	closed_on_looks( array( array( '2027-03-03 06:00', 'not_completed' ), array( '2027-03-04 06:00', 'error' ), array( '2027-03-04 09:00', 'not_found' ) ) ),
	closed_on_looks( array( array( '2027-03-02 06:00', 'not_completed' ), array( '2027-03-03 06:00', 'error' ), array( '2027-03-04 06:00', 'error' ) ) ),
	closed_on_looks( array( array( '2027-03-03 06:00', 'error' ), array( '2027-03-04 06:00', 'completed' ), array( '2027-03-04 09:00', 'error' ) ) ),
), array( array( 1, $not_shown( '2027-03-03' ), 'not_found' ), array( 1, $not_read, 'error' ), array( 0, '', 'completed' ) ) );

// The last day it closes on, where the clocks change between it and the closing day: in Warsaw on 28 March and 31 October 2027.
$the_clock            = $GLOBALS['now'];
$last_days            = array();
$GLOBALS['site_zone'] = 'Europe/Warsaw';
foreach ( array( '2026-12-27 00:20 +01:00', '2026-12-27 23:40 +01:00', '2027-08-01 00:20 +02:00', '2027-08-01 23:40 +02:00' ) as $chosen ) {
	fresh();
	$GLOBALS['settings'] = array( 'mentor_lapse_days' => 90 );
	$id                  = WPCPM_Mentor_Application::store( answers(), 'new', array(), array() );
	WPCPM_Mentor_Application::decide( $id, 'selected', 'selected', 7, '', strtotime( $chosen ) );
	$end                  = WPCPM_Mentor_Application::closes_at( get_post( $id ) );
	$GLOBALS['now']       = $end + DAY_IN_SECONDS;
	$last_days[ $chosen ] = array( wp_date( 'Y-m-d', $end ), wp_date( 'Y-m-d', WPCPM_Mentor_Application::closes_by( get_post( $id ) ) ) );
}
unset( $GLOBALS['site_zone'] );
$GLOBALS['now'] = $the_clock;
ck( 'the last day it closes on is two days after its closing day, at the hours beside midnight when the clocks change too', $last_days, array(
	'2026-12-27 00:20 +01:00' => array( '2027-03-27', '2027-03-29' ),
	'2026-12-27 23:40 +01:00' => array( '2027-03-27', '2027-03-29' ),
	'2027-08-01 00:20 +02:00' => array( '2027-10-30', '2027-11-01' ),
	'2027-08-01 23:40 +02:00' => array( '2027-10-30', '2027-11-01' ),
) );

list( $made, $one ) = imported_world( true );
$GLOBALS['switched_at'] = 0;
ck( 'an application whose days have not started has no day it closes', array( WPCPM_Mentor_Application::closes_at( get_post( $one ) ), wp_date( 'Y-m-d', WPCPM_Mentor_Application::closes_at( get_post( $made ) ) ) ), array( 0, '2027-03-01' ) );

echo "\n=== Uninstall ===\n";

fresh();
$GLOBALS['cron'] = array( 'wpcpm_mentor_applications_daily' => array( 'at' => 1, 'every' => 'daily' ) );
WPCPM_Mentor_Application::store( answers(), 'new', array(), array() );
update_option( WPCPM_Mentor_Application::OPT_LOG, array( array( 'id' => 1 ) ) );
update_option( WPCPM_Mentor_Application::OPT_KEPT, array( '2027-01' => array() ) );
WPCPM_Mentor_Application::delete_all();
ck( 'deleting everything removes every row, the log, the kept counts and the daily run', array( count( $GLOBALS['posts'] ), get_option( WPCPM_Mentor_Application::OPT_LOG ), get_option( WPCPM_Mentor_Application::OPT_KEPT ), isset( $GLOBALS['cron']['wpcpm_mentor_applications_daily'] ) ), array( 0, false, false, false ) );

ck( 'nothing was asked of WordPress that the stand-ins do not model', array( isset( $GLOBALS['unmodeled'] ) ? $GLOBALS['unmodeled'] : array(), $GLOBALS['wpdb']->unmodeled ), array( array(), array() ) );

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILURE(S)', $fails ) : 'ALL PASS', $total );

exit( $fails ? 1 : 0 );
