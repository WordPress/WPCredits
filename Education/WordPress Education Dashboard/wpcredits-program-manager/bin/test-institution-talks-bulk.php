<?php
/**
 * Changing several schools of Partnerships at once: the draft, the save, the 30 days of Undo.
 *
 * Run: php bin/test-institution-talks-bulk.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require __DIR__ . '/stubs/talks-world.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-talks-bulk.php';

/** A lead of the invented world, assigned to 7. */
function lead( $name = 'Example Lead College' ) { return WPCPM_Institution_Leads::add( array( 'name' => $name, 'country' => PL, 'assigned' => 7, 'source' => 'test' ), 7, false ); }
/** What the save posts for one school: these fields over the values stored now. */
function asked( $key, array $fields ) { return $fields + array( 'drawn' => WPCPM_Institution_Talks::drawn_for( WPCPM_Institution_Talks::facts( $key ) ) ); }
function assigned( $key ) { return (int) WPCPM_Institution_Talks::facts( $key )['assigned']; }
function follow_up( $key ) { return (string) WPCPM_Institution_Talks::facts( $key )['follow_up']; }

echo "=== A save that sends no email ===\n";

fresh();
$lead = lead();
$GLOBALS['mails'] = array();
$quiet = WPCPM_Institution_Talks::save( S, asked( S, array( 'assigned' => '12', 'follow_up' => '2026-12-15' ) ), 7, false );
ck( 'a school is saved whole, with its history row, and nobody is emailed', array( $quiet['changed'] ?? $quiet, $quiet['mailed'] ?? null, assigned( S ), follow_up( S ), count( rows_of( S, 'assignment_changed' ) ), count( $GLOBALS['mails'] ) ), array( array( 'follow_up', 'assigned' ), false, 12, '2026-12-15', 1, 0 ) );
$quiet = WPCPM_Institution_Talks::save( $lead, asked( $lead, array( 'assigned' => '12' ) ), 7, false );
ck( 'a lead too', array( $quiet['changed'] ?? $quiet, assigned( $lead ), count( $GLOBALS['mails'] ) ), array( array( 'assigned' ), 12, 0 ) );
WPCPM_Institution_Talks::save( LONG, asked( LONG, array( 'assigned' => '12' ) ), 7 );
WPCPM_Institution_Talks::save( $lead, asked( $lead, array( 'assigned' => '11' ) ), 7 );
ck( 'and a save that does not ask for silence emails the new one, as the card does', array_column( $GLOBALS['mails'], 0 ), array( 12, 11 ) );

echo "\n=== The draft: what a review page shows, nothing saved ===\n";

class_alias( 'WPCPM_Institution_Talks_Bulk', 'Bulk' );
/** A draft and its press, for the schools named: the outcome. */
function change( array $keys, array $to, $actor = 7 ) { $draft = Bulk::draft( $keys, $to, $actor ); return is_wp_error( $draft ) ? $draft : Bulk::apply( $draft['id'], $actor ); }
function code_of( $answer ) { return is_wp_error( $answer ) ? $answer->get_error_code() : 'no refusal'; }
function newest() { return Bulk::changes( 1 )[0] ?? null; }

fresh();
$lead   = lead();
$before = array( $GLOBALS['posts'], $GLOBALS['pmeta'], $GLOBALS['opts'] );
$draft  = Bulk::draft( array( S, LONG, $lead, S, 'recNOTHERE0000001', 'nope' ), array( 'assigned' => '11', 'follow_up' => '' ), 7 );
ck( 'each school once, the ones the site keeps, with what it has now; an empty date is no choice', array( array_keys( $draft['rows'] ), $draft['to'], array_column( $draft['rows'], 'from' ) ), array( array( S, LONG, $lead ), array( 'assigned' => 11 ), array( array( 'assigned' => 11 ), array( 'assigned' => 0 ), array( 'assigned' => 7 ) ) ) );
ck( 'a school that has the new value already is known as unchanged', array_column( $draft['rows'], 'same' ), array( true, false, false ) );
ck( 'and nothing is saved', array( $GLOBALS['posts'], $GLOBALS['pmeta'], $GLOBALS['opts'] ) === $before, true );
ck( 'the draft is its maker\'s, by its id', array( Bulk::drafted( $draft['id'], 7 ) === $draft, Bulk::drafted( $draft['id'], 11 ), Bulk::drafted( 'other', 7 ) ), array( true, null, null ) );
ck( 'refused: no school, no choice, an account that is no Administrator, a day that is none', array( code_of( Bulk::draft( array(), array( 'assigned' => '11' ), 7 ) ), code_of( Bulk::draft( array( S ), array( 'assigned' => '', 'follow_up' => '' ), 7 ) ), code_of( Bulk::draft( array( S ), array( 'assigned' => '40' ), 7 ) ), code_of( Bulk::draft( array( S ), array( 'follow_up' => '2026-02-31' ), 7 ) ) ), array( 'wpcpm_bulk_none', 'wpcpm_bulk_nothing', 'wpcpm_bulk_assigned', 'wpcpm_bulk_date' ) );
ck( 'a refusal leaves the draft before it alone', Bulk::drafted( $draft['id'], 7 ) === $draft, true );
WPCPM_Institution_Leads::close( $lead, 7 );
ck( 'a closed lead is left out, as the lists leave it out', array_keys( Bulk::draft( array( S, $lead ), array( 'assigned' => '12' ), 7 )['rows'] ), array( S ) );

echo "\n=== The whole list at once, up to 500 ===\n";

fresh();
$many = array();
for ( $i = 1; $i <= 501; $i++ ) { $many[] = lead( sprintf( 'Example College %03d', $i ) ); }
$GLOBALS['mails'] = array();
$first = Bulk::draft( array( S ), array( 'assigned' => '12' ), 7 );
$over  = Bulk::draft( $many, array( 'assigned' => '12' ), 7 );
ck( 'past 500 none is taken: it says what to do, and the draft before it stands', array( code_of( $over ), is_wp_error( $over ) ? $over->get_error_message() : '', Bulk::drafted( $first['id'], 7 ) === $first ), array( 'wpcpm_bulk_many', 'You selected more than 500 schools, the most one change takes. Select fewer, for example one country at a time.', true ) );
$draft = Bulk::draft( array_slice( $many, 0, 134 ), array( 'assigned' => '12' ), 7 );
ck( 'a list as long as the site\'s is taken whole, in the order given', array_keys( $draft['rows'] ) === array_slice( $many, 0, 134 ), true );
$done = Bulk::apply( $draft['id'], 7 );
ck( 'and changed whole, nobody emailed', array( count( $done['changed'] ), assigned( $many[133] ), assigned( $many[134] ), count( $GLOBALS['mails'] ), $done['to_do'] ?? null ), array( 134, 12, 7, 0, 0 ) );

echo "\n=== A press that runs out of time ===\n";

fresh();
$lead = lead();
$all  = array( S, LONG, DONE, $lead );
WPCPM_Institution_Talks::save( LONG, asked( LONG, array( 'assigned' => '12' ) ), 7, false );
$draft = Bulk::draft( $all, array( 'assigned' => '12' ), 7 );
$done  = Bulk::apply( $draft['id'], 7, 0.000001 );
$rest  = Bulk::drafted( $done['next'] ?? '', 7 );
ck( 'it changes one at the least, says how many are still to do, and keeps those, and no other, as a draft of their own', array( $done['changed'], $done['to_do'] ?? null, $rest ? array_keys( $rest['rows'] ) : null, $rest['to'] ?? null, assigned( DONE ) ), array( array( S ), 2, array( DONE, $lead ), array( 'assigned' => 12 ), 0 ) );
ck( 'the page it was pressed on, open in another tab, does nothing any more', array( code_of( Bulk::apply( $draft['id'], 7 ) ), assigned( DONE ), assigned( $lead ) ), array( 'wpcpm_bulk_gone', 0, 7 ) );
$last = Bulk::apply( $done['next'] ?? '', 7 );
ck( 'the next press does the rest; each press is a line with its own Undo', array( $last['changed'] ?? $last, $last['to_do'] ?? null, $last['next'] ?? null, array_column( Bulk::changes( 1 ), 'count' ) ), array( array( DONE, $lead ), 0, '', array( 2, 1 ) ) );
$undone = Bulk::undo( newest()['id'], 7, 0.000001 );
ck( 'an Undo that runs out of time says how many still have the new values, and can be pressed again', array( $undone['undone'], $undone['to_do'] ?? null, newest()['undone'], assigned( $lead ) ), array( array( DONE ), 1, null, 12 ) );
$undone = Bulk::undo( newest()['id'], 7 );
ck( 'and then it is done, and counts them all', array( $undone['undone'], $undone['to_do'] ?? null, newest()['undone']['count'] ?? null, assigned( $lead ) ), array( array( $lead ), 0, 2, 7 ) );

fresh();
$draft = Bulk::draft( array( S, DONE ), array( 'follow_up' => '2026-12-15' ), 7 );
$tab   = array();
$GLOBALS['on_meta'] = static function ( $id, $key ) use ( &$tab, $draft ) { if ( Bulk::META_CHANGE === $key ) { $tab[] = code_of( Bulk::apply( $draft['id'], 7 ) ); } };
$done  = Bulk::apply( $draft['id'], 7 );
unset( $GLOBALS['on_meta'] );
ck( 'the same press from a second tab while the first runs finds nothing to do', array( array_unique( $tab ), $done['changed'], Bulk::count(), count( rows_of( S, 'talks_saved' ) ) ), array( array( 'wpcpm_bulk_gone' ), array( S, DONE ), 1, 1 ) );

echo "\n=== The press ===\n";

fresh();
$lead  = lead();
$draft = Bulk::draft( array( S, LONG, DONE, $lead ), array( 'assigned' => '11', 'follow_up' => '2026-12-15' ), 7 );
WPCPM_Institution_Talks::save( LONG, asked( LONG, array( 'next_step' => 'Call them' ) ), 12 );
$GLOBALS['mails'] = array();
$done = Bulk::apply( $draft['id'], 7 );
ck( 'a school changed after the review is skipped and named; the rest are saved', array( $done['changed'], $done['skipped'], $done['same'], $done['refused'] ), array( array( S, DONE, $lead ), array( LONG => 'changed' ), array(), array() ) );
ck( 'each has the new values; the skipped one keeps its own', array( assigned( S ), follow_up( S ), assigned( DONE ), follow_up( DONE ), assigned( $lead ), follow_up( $lead ), assigned( LONG ), follow_up( LONG ) ), array( 11, '2026-12-15', 11, '2026-12-15', 11, '2026-12-15', 0, '' ) );
ck( 'each school\'s own History has its line, by who pressed', array( count( rows_of( DONE, 'assignment_changed' ) ), rows_of( DONE, 'talks_saved' )[0]['actor'] ?? null, count( rows_of( LONG, 'assignment_changed' ) ) ), array( 1, 7, 0 ) );
ck( 'nobody is emailed', $GLOBALS['mails'], array() );
ck( 'a second press finds no draft and changes nothing', array( code_of( Bulk::apply( $draft['id'], 7 ) ), Bulk::count() ), array( 'wpcpm_bulk_gone', 1 ) );

fresh();
$draft = Bulk::draft( array( S, DONE ), array( 'assigned' => '12' ), 7 );
$GLOBALS['manage'] = array( 7, 11 );
$held = $GLOBALS['pmeta'];
ck( 'the person chosen is no Administrator any more: said once, nothing saved, no line in the list', array( code_of( Bulk::apply( $draft['id'], 7 ) ), $GLOBALS['pmeta'] === $held, Bulk::count() ), array( 'wpcpm_bulk_assigned', true, 0 ) );

fresh();
$draft = Bulk::draft( array( S ), array( 'assigned' => '11' ), 7 );
$done  = Bulk::apply( $draft['id'], 7 );
ck( 'only unchanged schools: nothing is saved, and no line is written', array( $done['changed'], $done['same'], Bulk::count(), count( rows_of( S, 'assignment_changed' ) ) ), array( array(), array( S ), 0, 0 ) );

echo "\n=== Undo ===\n";

fresh();
$lead = lead();
change( array( S, LONG, $lead ), array( 'assigned' => '12', 'follow_up' => '2026-12-15' ) );
$entry = newest();
ck( 'the list has who, when, what and how many', array( $entry['by'], $entry['to'], $entry['count'], $entry['undone'], abs( time() - $entry['at'] ) < 60 ), array( 7, array( 'assigned' => 12, 'follow_up' => '2026-12-15' ), 3, null, true ) );
WPCPM_Institution_Talks::save( LONG, asked( LONG, array( 'follow_up' => '2026-12-20' ) ), 12 );
WPCPM_Institution_Talks::save( $lead, asked( $lead, array( 'assigned' => '11', 'follow_up' => '2026-12-21' ) ), 12 );
$GLOBALS['mails'] = array();
$undone = Bulk::undo( $entry['id'], 11 );
ck( 'every school that still has the value goes back; one changed since in both is left alone and named', array( $undone['undone'], $undone['left'], $undone['refused'] ), array( array( S, LONG ), array( $lead ), array() ) );
ck( 'each field alone: the one changed since keeps its new value', array( assigned( S ), follow_up( S ), assigned( LONG ), follow_up( LONG ), assigned( $lead ), follow_up( $lead ) ), array( 11, '2026-11-01', 0, '2026-12-20', 11, '2026-12-21' ) );
ck( 'nobody is emailed, and the line says who undid it', array( $GLOBALS['mails'], newest()['undone']['by'] ?? null, newest()['undone']['count'] ?? null ), array( array(), 11, 2 ) );
ck( 'a change is undone once', code_of( Bulk::undo( $entry['id'], 7 ) ), 'wpcpm_bulk_undone' );

fresh();
WPCPM_Institution_Talks::save( DONE, asked( DONE, array( 'assigned' => '12', 'follow_up' => '2026-11-11' ) ), 7, false );
change( array( DONE ), array( 'assigned' => '11', 'follow_up' => '2026-12-15' ) );
$GLOBALS['manage'] = array( 7, 11 );
$undone = Bulk::undo( newest()['id'], 7 );
ck( 'the one it had is no Administrator any more: the date goes back, and why the rest did not is said', array( $undone['undone'], $undone['refused'], assigned( DONE ), follow_up( DONE ) ), array( array( DONE ), array( DONE => 'Only an Administrator can be assigned a school.' ), 11, '2026-11-11' ) );
ck( 'a line that is none of these is refused', array( code_of( Bulk::undo( 1, 7 ) ), code_of( Bulk::undo( 0, 7 ) ) ), array( 'wpcpm_bulk_old', 'wpcpm_bulk_old' ) );

echo "\n=== Two at once, and a request cut off (the outside review, 30 December 2026) ===\n";

/** What `$do` answers, or 'cut' when the request ended inside it. */
function until_cut( callable $do ) { try { return $do(); } catch ( RuntimeException $e ) { return 'cut'; } finally { unset( $GLOBALS['on_meta'] ); } }

fresh();
$early = array();
$GLOBALS['on_meta'] = static function ( $id, $key ) use ( &$early ) { if ( Bulk::META_CHANGE === $key ) { $early[] = code_of( Bulk::undo( $id, 11 ) ); } };
$done  = until_cut( static function () { return change( array( S, DONE ), array( 'follow_up' => '2026-12-15' ) ); } );
ck( 'the change is in no list before its first school is saved, and its Undo waits until the last one is', array( $early, $done['changed'], follow_up( S ), follow_up( DONE ), newest()['undone'] ), array( array( 'wpcpm_bulk_old', 'wpcpm_bulk_old', 'wpcpm_bulk_busy' ), array( S, DONE ), '2026-12-15', '2026-12-15', null ) );
ck( 'and can be made then', Bulk::undo( newest()['id'], 11 )['undone'], array( S, DONE ) );

$kept = array();
foreach ( array( 1, 2, 3 ) as $nth ) {
	fresh();
	$draft = Bulk::draft( array( S, LONG ), array( 'follow_up' => '2026-12-15' ), 7 );
	WPCPM_Institution_Talks::save( LONG, asked( LONG, array( 'follow_up' => '2026-12-15' ) ), 12 );
	$writes = 0;
	$GLOBALS['on_meta'] = static function ( $id, $key ) use ( &$writes, $nth ) { if ( Bulk::META_CHANGE === $key && ++$writes === $nth ) { throw new RuntimeException( 'cut' ); } };
	until_cut( static function () use ( $draft ) { return Bulk::apply( $draft['id'], 7 ); } );
	foreach ( $GLOBALS['posts'] as $id => $post ) { if ( Bulk::POST_TYPE === $post->post_type ) { Bulk::undo( $id, 7 ); } }
	$kept[] = follow_up( LONG );
}
ck( 'a save cut off anywhere: its Undo never touches a school the change did not save, not even one a colleague gave the same value', $kept, array( '2026-12-15', '2026-12-15', '2026-12-15' ) );

fresh();
change( array( S, DONE ), array( 'follow_up' => '2026-12-15' ) );
$other  = WPCPM_Institution_Request::school_lock_name( S );
$token  = WPCPM_Lock::take( $other, 60 );
$undone = Bulk::undo( newest()['id'], 7 );
ck( 'a school somebody is saving at that moment waits, and the change can be undone again', array( $undone['undone'], $undone['busy'] ?? null, $undone['left'], newest()['undone'] ), array( array( DONE ), array( S ), array(), null ) );
WPCPM_Lock::release( $other, $token );
$undone = Bulk::undo( newest()['id'], 7 );
ck( 'the second press puts back the one that waited, and the line counts both', array( $undone['undone'], $undone['left'], follow_up( S ), newest()['undone']['count'] ?? null ), array( array( S ), array(), '2026-11-01', 2 ) );

fresh();
$draft = Bulk::draft( array( S ), array( 'follow_up' => '2026-12-15' ), 7 );
$own   = WPCPM_Institution_Request::LOCK_PREFIX . Bulk::LOCK_DRAFT . '7';
$token = WPCPM_Lock::take( $own, 60 );
ck( 'one account\'s draft is replaced or saved, never both at once', array( code_of( Bulk::draft( array( DONE ), array( 'follow_up' => '2026-12-16' ), 7 ) ), code_of( Bulk::apply( $draft['id'], 7 ) ), Bulk::drafted( $draft['id'], 7 ) === $draft, follow_up( S ) ), array( 'wpcpm_bulk_busy', 'wpcpm_bulk_busy', true, '2026-11-01' ) );
WPCPM_Lock::release( $own, $token );
$GLOBALS['cache_dropped'] = array();
ck( 'and it is read again before it is taken', array( code_of( Bulk::apply( $draft['id'], 7 ) ), in_array( array( 7, 'user_meta' ), $GLOBALS['cache_dropped'], true ), follow_up( S ) ), array( 'no refusal', true, '2026-12-15' ) );

fresh();
$draft = Bulk::draft( array( S ), array( 'follow_up' => '2026-12-15' ), 7 );
$its   = WPCPM_Institution_Request::LOCK_PREFIX . Bulk::LOCK . $GLOBALS['next'];
$token = WPCPM_Lock::take( $its, 60 );
$said  = code_of( Bulk::apply( $draft['id'], 7 ) );
ck( 'a change whose Undo could not be held back saves nothing, leaves no line, and can be pressed again', array( $said, follow_up( S ), Bulk::count(), Bulk::drafted( $draft['id'], 7 ) === $draft ), array( 'wpcpm_bulk_busy', '2026-11-01', 0, true ) );
WPCPM_Lock::release( $its, $token );

fresh();
$draft  = Bulk::draft( array( S, DONE ), array( 'follow_up' => '2026-12-15' ), 7 );
$writes = 0;
$GLOBALS['on_meta'] = static function ( $id, $key ) use ( &$writes ) { if ( Bulk::META_CHANGE === $key && 3 === ++$writes ) { $GLOBALS['meta_fails'] = Bulk::META_CHANGE; } };
$out = Bulk::apply( $draft['id'], 7 );
unset( $GLOBALS['on_meta'], $GLOBALS['meta_fails'] );
ck( 'a school that was saved but could not be kept in the change: the message says that its Undo is not here', array( $out['changed'], $out['refused'], array_keys( newest()['rows'] ) ), array( array( S, DONE ), array( DONE => 'It was changed, but the site could not keep it for Undo. To take the change back, open the school.' ), array( S ) ) );

fresh();
change( array( S, DONE ), array( 'follow_up' => '2026-12-15' ) );
$other = WPCPM_Institution_Request::school_lock_name( DONE );
$token = WPCPM_Lock::take( $other, 60 );
$GLOBALS['meta_fails'] = Bulk::META_CHANGE;
Bulk::undo( newest()['id'], 7 );
unset( $GLOBALS['meta_fails'] );
WPCPM_Lock::release( $other, $token );
$undone = Bulk::undo( newest()['id'], 7 );
ck( 'a school that has its old value back already is not said to be changed by somebody else, and is counted', array( $undone['undone'], $undone['left'], newest()['undone']['count'] ?? null ), array( array( S, DONE ), array(), 2 ) );

fresh();
change( array( S ), array( 'follow_up' => '2026-12-15' ) );
$GLOBALS['posts'][ newest()['id'] ]->post_author = 12;
ck( 'an account that is deleted and its content given to another: the change stays its maker\'s', newest()['by'], 7 );

echo "\n=== The changes of the last 30 days, every one ===\n";

$GLOBALS['dates_in_words'] = false;
Bulk::count();
Bulk::forget_old();
ck( 'the 30 days are asked for in UTC, whatever the site\'s time zone and its clock changes', $GLOBALS['dates_in_words'], false );

fresh();
for ( $i = 1; $i <= 21; $i++ ) { change( array( S ), array( 'follow_up' => sprintf( '2026-12-%02d', $i ) ) ); }
$one = Bulk::changes( 1 );
$two = Bulk::changes( 2 );
ck( '21 changes are all listed, 20 to a page, newest first, none dropped', array( Bulk::count(), count( $one ), count( $two ), $one[0]['to']['follow_up'], $two[0]['to']['follow_up'] ), array( 21, 20, 1, '2026-12-21', '2026-12-01' ) );
/** Move a line back in time, as the days do. */
function aged( $id, $seconds ) { $GLOBALS['posts'][ $id ]->post_date_gmt = gmdate( 'Y-m-d H:i:s', time() - $seconds ); }
aged( $two[0]['id'], 30 * DAY_IN_SECONDS - 60 );
aged( $one[19]['id'], 30 * DAY_IN_SECONDS + 60 );
ck( 'a line stays until its 30 days are over, and then leaves', array( Bulk::count(), Bulk::changes( 1 )[19]['id'] ), array( 20, $two[0]['id'] ) );
ck( 'its Undo with it', code_of( Bulk::undo( $one[19]['id'], 7 ) ), 'wpcpm_bulk_old' );
aged( $one[0]['id'], 30 * DAY_IN_SECONDS - 60 );
change( array( S ), array( 'follow_up' => '2026-12-21' ) );
ck( 'Undo works on the last day too', code_of( Bulk::undo( $one[0]['id'], 7 ) ), 'no refusal' );
$notes = count( rows_of( S, 'talks_saved' ) );
Bulk::forget_old();
ck( 'the daily run deletes what is older, and no other line nor any History', array( isset( $GLOBALS['posts'][ $one[19]['id'] ] ), isset( $GLOBALS['posts'][ $two[0]['id'] ] ), count( rows_of( S, 'talks_saved' ) ) ), array( false, true, $notes ) );

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );
exit( $fails ? 1 : 0 );
