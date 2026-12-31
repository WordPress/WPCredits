<?php
/**
 * The list of graduates comes from the site (1.8.0): what a sync takes from the WPCredits Program
 * Manager's answer, what it refuses, how a run ends, and what an older version leaves behind.
 * No request leaves the site; bootstrap.php puts back what the suite touches.
 */
require __DIR__ . '/bootstrap.php';

// The lock lives in the table, past the options' cache: these two read and set it there.
function lock_now() { global $wpdb; return (string) $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'si_sync_lock'" ); }
function lock_is( $value ) { global $wpdb; $wpdb->delete( $wpdb->options, array( 'option_name' => 'si_sync_lock' ) ); if ( '' !== $value ) { $wpdb->insert( $wpdb->options, array( 'option_name' => 'si_sync_lock', 'option_value' => $value, 'autoload' => 'off' ) ); } }
// The queue of the sync: each step's argument ('next' for the next one) => how many seconds from now.
function queue_now() { $out = array(); foreach ( _get_cron_array() as $at => $hooks ) { foreach ( $hooks[ SI_CRON_RUN ] ?? array() as $event ) { $out[ $event['args'][0] ?? 'next' ] = $at - time(); } } return $out; }
// The next step as WordPress runs it: out of the queue first, then run. And the watch, a second late: queued again, then run.
function step() { wp_clear_scheduled_hook( SI_CRON_RUN ); SI_Sync::run_step(); }
function watch_due( $runs = true ) { $at = wp_next_scheduled( SI_CRON_RUN, array( 'si_watch' ) ); wp_unschedule_event( $at, SI_CRON_RUN, array( 'si_watch' ) ); wp_reschedule_event( time() - 1, 'si_watch', SI_CRON_RUN, array( 'si_watch' ) ); if ( $runs ) { do_action( SI_CRON_RUN, 'si_watch' ); } }

$ok = 0; $n = 0;
$check = function ( $label, $cond ) use ( &$ok, &$n ) { $n++; if ( $cond ) { $ok++; } echo ( $cond ? 'ok   ' : 'FAIL ' ) . $label . "\n"; };

// Every request is answered here and counted by host and by profile. $say holds what a profile answers.
$hosts = array(); $asked = array(); $say = array();
$tile  = static function ( $label, $n, $high, $medium, $score ) { return '<div class="impact-tile"><div class="win"><span>' . $label . '</span></div><div class="main"><span class="n">' . $n . '</span><span class="u">contributions</span></div><div class="break"><div class="kv"><span class="k">high</span><b>' . $high . '</b></div><div class="kv"><span class="k">medium</span><b>' . $medium . '</b></div><div class="kv" title="Weighted score"><span class="k">score</span><b>' . $score . '</b></div></div></div>'; };
$page  = static function ( $user, $inner ) { return '<html><head><link rel="canonical" href="https://profiles.wordpress.org/' . $user . '/" /></head><body>' . $inner . '</body></html>'; };
$panel = static function ( $year, $score, $recent = 0 ) use ( $tile ) { return '<section class="wp-p2-impact" aria-label="Recent impact"><h3>Recent impact</h3>' . $tile( 'Last 30 days', 0, 0, 0, 0 ) . $tile( 'Last 90 days', $recent, 0, $recent, $recent ) . $tile( 'Last 12 months', $year, 1, 1, $score ) . '</section>'; };
add_filter( 'pre_http_request', static function ( $pre, $args, $url ) use ( &$hosts, &$asked, &$say, $page, $panel ) {
	$host = (string) wp_parse_url( $url, PHP_URL_HOST );
	$hosts[ $host ] = ( $hosts[ $host ] ?? 0 ) + 1;
	$give = static function ( $code, $body ) { return array( 'response' => array( 'code' => $code ), 'body' => $body, 'headers' => array(), 'cookies' => array() ); };
	if ( 'profiles.wordpress.org' !== $host ) { return $give( 401, '{"error":{"message":"Authentication required"}}' ); }
	$user = trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );
	$asked[ $user ] = ( $asked[ $user ] ?? 0 ) + 1;
	$told = $say[ $user ] ?? array( 200, $page( $user, 'student-one' === $user ? $panel( '1,020', 40, 5 ) : $panel( 10, 10 ) ) );
	$told = is_callable( $told ) ? $told( $asked[ $user ] ) : $told;
	return is_wp_error( $told ) ? $told : $give( $told[0], $told[1] );
}, PHP_INT_MAX, 3 );

$answer = null;
$given  = static function () use ( &$answer ) { return $answer; };
add_filter( 'wpcpm_graduates', $given, PHP_INT_MAX );
// The site's whole list as the page would list it, had everybody agreed: the figures of the last sync, ranked.
$shows = static function () { return SI_Sync::ranked( si_site_graduates()['graduates'] ?? array() ); };
$list = static function ( $rows, $count = null, $source = 'record' ) { return array( 'count' => null === $count ? count( $rows ) : $count, 'source' => $source, 'graduates' => $rows ); };
$run  = static function () use ( &$asked ) {
	$asked = array(); lock_is( '' );
	delete_option( SI_OPT_TOTALS ); delete_option( SI_OPT_LASTERR ); delete_option( SI_OPT_STATE );
	wp_unschedule_hook( SI_CRON_RUN );
	SI_Sync::weekly();
	for ( $i = 0; $i < 9 && SI_Sync::is_running(); $i++ ) { step(); }
};
$_GET['doing_wp_cron'] = '1'; // WordPress then starts no cron request of its own.

// 1. A sync reads the site's list, and WordPress.org, and nothing else.
$answer = $list( array(
	array( 'name' => 'Student Example', 'username' => 'student-one', 'team' => 'Polyglots, Photos' ),
	array( 'name' => 'Other Example', 'username' => 'student-two', 'team' => 'Support' ),
), 3 );
$hosts = array(); $run();
$d = $shows(); $t = (array) get_option( SI_OPT_TOTALS );
$check( 'the site\'s graduates are listed, ranked', array( 'student-one', 'student-two' ) === wp_list_pluck( $d, 'username' ) );
$check( 'names as the site gives them', array( 'Student Example', 'Other Example' ) === wp_list_pluck( $d, 'name' ) );
$check( 'several teams in one answer: the first', array( 'Polyglots', 'Support' ) === wp_list_pluck( $d, 'team' ) );
$check( 'the count is the site\'s, graduates with no profile included', 3 === ( $t['students'] ?? null ) && 2 === ( $t['profiles'] ?? null ) );
$check( 'the figures are the panel\'s: a thousand with its comma, twelve months and ninety days', 1020 === ( $d[0]['contributions'] ?? null ) && 40 === ( $d[0]['score'] ?? null ) && 5 === ( $d[0]['recent90'] ?? null ) && 1030 === ( $t['contributions'] ?? null ) && 1 === ( $t['active'] ?? null ) );
$check( 'only WordPress.org is asked', array( 'profiles.wordpress.org' => 2 ) === $hosts );
$check( 'the run ends as done, no error, a time', 'done' === ( get_option( SI_OPT_STATE )['phase'] ?? '' ) && '' === (string) get_option( SI_OPT_LASTERR, '' ) && (int) get_option( SI_OPT_LASTSYNC ) > time() - 60 );

// 2. An answer that cannot be used is no data, never "no graduates": the page keeps what it shows.
$before = array( get_option( SI_OPT_PROFILES ), $t );
$refuse = static function ( $given_answer ) use ( &$answer, &$hosts, $before ) {
	update_option( SI_OPT_PROFILES, $before[0], false ); update_option( SI_OPT_TOTALS, $before[1] ); delete_option( SI_OPT_LASTERR ); delete_option( SI_OPT_STATE );
	wp_clear_scheduled_hook( SI_CRON_RUN );
	$answer = $given_answer; $hosts = array();
	SI_Sync::weekly();
	return $before[0] === get_option( SI_OPT_PROFILES ) && $before[1] === get_option( SI_OPT_TOTALS ) && 'error' === get_option( SI_OPT_STATE )['phase'] && '' !== (string) get_option( SI_OPT_LASTERR, '' ) && array() === $hosts;
};
$one = array( array( 'name' => 'Student Example', 'username' => 'student-one', 'team' => 'Polyglots' ) );
$check( 'no answer (the Program Manager is off): figures kept', $refuse( null ) );
$check( 'an answer from the copies: figures kept', $refuse( $list( $one, 1, 'copies' ) ) );
$check( 'an answer with no source: figures kept', $refuse( array( 'count' => 1, 'graduates' => $one ) ) );
$check( 'a list that is not a list: figures kept', $refuse( array( 'count' => 1, 'source' => 'record', 'graduates' => 'many' ) ) );
$check( 'an empty list: figures kept', $refuse( $list( array() ) ) );
$check( 'a list with no usable username: figures kept', $refuse( $list( array( array( 'name' => 'X', 'username' => '../admin', 'team' => '' ) ) ) ) );

// 3. A failed run ends. It used to leave a step queued that began the sync again, over and over.
$check( 'after a failed run no step is queued', false === wp_next_scheduled( SI_CRON_RUN ) );
$hosts = array(); $state = get_option( SI_OPT_STATE );
SI_Sync::run_step();
$check( 'a stray step after a failed run does nothing', $state === get_option( SI_OPT_STATE ) && false === wp_next_scheduled( SI_CRON_RUN ) );
$answer = $list( $one ); $run(); $stamp = 12345; update_option( SI_OPT_LASTSYNC, $stamp );
wp_clear_scheduled_hook( SI_CRON_RUN ); SI_Sync::run_step();
$check( 'a stray step after a finished run does nothing', $stamp === (int) get_option( SI_OPT_LASTSYNC ) && false === wp_next_scheduled( SI_CRON_RUN ) );

delete_option( SI_OPT_STATE ); $said = array();
set_error_handler( static function ( $no, $msg ) use ( &$said ) { $said[] = $msg; return true; } );
SI_Sync::run_step();
restore_error_handler();
$check( 'a stray step with no run on record does nothing, without a warning', array() === $said && false === get_option( SI_OPT_STATE ) );

// 3b. A profile that cannot be read is never a zero, and a profile's own words are never its figures.
$two   = $list( array( array( 'name' => 'Student Example', 'username' => 'student-one', 'team' => 'Polyglots' ), array( 'name' => 'Other Example', 'username' => 'student-two', 'team' => 'Support' ) ) );
$phase = static function () { return get_option( SI_OPT_STATE )['phase'] ?? ''; };
foreach ( array( 'an error of the site' => array( 503, '' ), 'too many requests' => array( 429, '' ), 'a notice of maintenance sent as a good answer' => array( 200, '<html><body>Briefly unavailable for scheduled maintenance.</body></html>' ), 'no answer at all' => new WP_Error( 'http_request_failed', 'Timed out' ), 'a panel in a new shape' => array( 200, $page( 'student-two', '<section class="wp-p2-impact">Contributions: 10</section>' ) ) ) as $what => $bad ) {
	$answer = $two; $say = array( 'student-two' => $bad );
	$run();
	$check( $what . ': read three times, then nothing is published', 'error' === $phase() && 3 === $asked['student-two'] && 1 === $asked['student-one'] && false === get_option( SI_OPT_TOTALS ) && false === wp_next_scheduled( SI_CRON_RUN ) );
}
$say = array( 'student-two' => static function ( $time ) use ( $page, $panel ) { return $time < 3 ? array( 503, '' ) : array( 200, $page( 'student-two', $panel( 7, 7 ) ) ); } );
$run(); $t = (array) get_option( SI_OPT_TOTALS );
$check( 'a profile that answers the third time is counted, once', 'done' === $phase() && 2 === $t['profiles'] && 1027 === $t['contributions'] );
$say = array( 'student-two' => array( 404, 'Not found' ) );
$run(); $t = (array) get_option( SI_OPT_TOTALS );
$check( 'a username with no profile is left out, and asked once', 'done' === $phase() && 1 === $t['profiles'] && 2 === $t['students'] && 1 === $asked['student-two'] );
$say = array( 'student-two' => array( 200, $page( 'student-two', '<div class="bio">No panel here</div>' ) ) );
$run(); $t = (array) get_option( SI_OPT_TOTALS );
$check( 'a profile with no panel has no contributions recorded', 'done' === $phase() && 2 === $t['profiles'] && 1020 === $t['contributions'] );
$words = 'Last 12 months 999999 contributions high 9 medium 9 score 999999 Last 90 days 999 contributions high 9 medium 9 score 999';
$say = array( 'student-two' => array( 200, $page( 'student-two', '<div class="bio">' . $words . '</div>' . $panel( 3, 3 ) ) ), 'student-one' => array( 200, $page( 'student-one', '<div class="bio">' . $words . '</div>' ) ) );
$run(); $t = (array) get_option( SI_OPT_TOTALS );
$check( 'the same words in a biography are not read', 'done' === $phase() && 3 === $t['contributions'] && 3 === $t['impact'] && 0 === $t['active'] );
$say = array();

// 3c. A step that is lost, two steps at once, and a newer run.
$answer = $two; lock_is( '' ); wp_unschedule_hook( SI_CRON_RUN ); SI_Sync::start();
$check( 'from its start a run has a next step and a watch that comes again and again, some minutes apart', array( 'next', 'si_watch' ) === array_keys( queue_now() ) && queue_now()['si_watch'] > 300 && 'si_watch' === wp_get_schedule( SI_CRON_RUN, array( 'si_watch' ) ) && 330 === wp_get_schedules()['si_watch']['interval'] );
$other = time() . ':other'; lock_is( $other ); $held = get_option( SI_OPT_STATE ); $asked = array(); wp_unschedule_hook( SI_CRON_RUN );
SI_Sync::run_step();
$check( 'while another step works, this one does nothing and leaves its lock', $held === get_option( SI_OPT_STATE ) && array() === $asked && $other === lock_now() );
lock_is( ( time() - 3600 ) . ':gone' ); SI_Sync::run_step();
$check( 'a lock whose step never came back is taken over, and let go of', array() !== $asked && '' === lock_now() && 'done' === $phase() );

SI_Sync::start(); lock_is( ( time() - 3600 ) . ':gone' ); $held = get_option( SI_OPT_STATE ); $asked = array(); $first = time() . ':first';
$race = static function ( $query ) use ( &$race, $first ) { if ( 0 === strpos( $query, 'UPDATE' ) && strpos( $query, 'si_sync_lock' ) ) { remove_filter( 'query', $race ); lock_is( $first ); } return $query; };
add_filter( 'query', $race ); SI_Sync::run_step(); remove_filter( 'query', $race );
$check( 'of two steps that take over the same lock, the second does nothing', $held === get_option( SI_OPT_STATE ) && array() === $asked && $first === lock_now() );
lock_is( '' ); delete_option( SI_OPT_TOTALS );

$queued = null; SI_Sync::start();
$say = array( 'student-one' => static function () use ( &$queued, $page, $panel ) { $queued = array( queue_now(), lock_now() ); return array( 200, $page( 'student-one', $panel( 5, 5 ) ) ); } );
SI_Sync::run_step();
$check( 'while a step works, the watch waits some minutes ahead', ( $queued[0]['si_watch'] ?? 0 ) > 300 && '' !== $queued[1] );
$check( 'at the end of a run nothing is queued', 'done' === $phase() && array() === queue_now() );

// A step whose process dies: the run goes on from the watch alone, and without the profiles it has.
$say = array( 'student-two' => static function ( $time ) use ( $page, $panel ) { return $time < 2 ? array( 503, '' ) : array( 200, $page( 'student-two', $panel( 7, 7 ) ) ); } );
$asked = array(); SI_Sync::start(); step(); $queued = queue_now(); $held = get_option( SI_OPT_STATE );
$check( 'between two steps both the next one and the watch are queued, the next after the pause', 2 === count( $queued ) && $queued['next'] > 30 && $queued['next'] <= 60 && $queued['si_watch'] > 300 );
watch_due();
$check( 'a watch that comes before the next step\'s time leaves the pause as it is', $held === get_option( SI_OPT_STATE ) && 1 === $asked['student-two'] && '' === lock_now() && isset( queue_now()['next'] ) );
wp_clear_scheduled_hook( SI_CRON_RUN ); watch_due( false );
$check( 'a watch killed before its first line comes again', array( 'si_watch' ) === array_keys( queue_now() ) && queue_now()['si_watch'] > 300 );
watch_due();
$check( 'the watch alone takes the run to its end, and ends with it', 'done' === $phase() && array( 'student-one' => 1, 'student-two' => 2 ) === $asked && array() === queue_now() );
$say = array();

// A process killed on the way: the watch is there before the run is on record, and leaves after its end is.
$first = null; $last = null; delete_option( SI_OPT_STATE );
$sees  = static function ( $value ) use ( &$first ) { $first = $first ?? array_keys( queue_now() ); return $value; };
$goes  = static function ( $pre ) use ( &$last, $phase ) { $last = $last ?? $phase(); return $pre; };
add_filter( 'pre_update_option_' . SI_OPT_STATE, $sees ); SI_Sync::start(); remove_filter( 'pre_update_option_' . SI_OPT_STATE, $sees );
$check( 'when a run is put on record its watch is queued already', array( 'si_watch' ) === $first );
$answer = null; add_filter( 'pre_unschedule_hook', $goes ); step(); remove_filter( 'pre_unschedule_hook', $goes ); $answer = $two;
$check( 'when a failed run leaves the queue its end is on record already', 'error' === $last );

// A queue that WordPress does not write: a run never goes on, or is said to go on, with nothing queued.
$refused = static function ( $pre, $event ) { return SI_CRON_RUN === $event->hook ? false : $pre; };
add_filter( 'pre_schedule_event', $refused, 10, 2 ); SI_Sync::start();
$check( 'a run that WordPress cannot queue ends at once and says why', 'error' === $phase() && false !== strpos( (string) get_option( SI_OPT_LASTERR ), 'could not plan' ) && array() === queue_now() );
remove_filter( 'pre_schedule_event', $refused ); SI_Sync::start(); wp_unschedule_hook( SI_CRON_RUN ); $asked = array();
add_filter( 'pre_schedule_event', $refused, 10, 2 ); SI_Sync::run_step(); remove_filter( 'pre_schedule_event', $refused );
$check( 'nor does a step work with no watch', 'error' === $phase() && array() === $asked && '' === lock_now() );
$next = static function ( $pre, $event ) { return SI_CRON_RUN === $event->hook && ! $event->args ? false : $pre; };
add_filter( 'pre_schedule_event', $next, 10, 2 ); SI_Sync::start(); remove_filter( 'pre_schedule_event', $next );
$check( 'a next step that WordPress refuses leaves the run to the watch', 'fetch' === $phase() && array( 'si_watch' ) === array_keys( queue_now() ) );
SI_Sync::start(); wp_unschedule_hook( SI_CRON_RUN ); $say = array( 'student-one' => static function () use ( &$queued, $page, $panel ) { $queued = queue_now(); return array( 200, $page( 'student-one', $panel( 5, 5 ) ) ); } ); SI_Sync::run_step();
$check( 'a step that finds no watch queues one before it works', ( $queued['si_watch'] ?? 0 ) > 300 && 'done' === $phase() );
wp_schedule_event( time() + 60, 'si_watch', SI_CRON_RUN, array( 'si_watch' ) ); watch_due();
$check( 'a watch with no run on record ends itself', 'done' === $phase() && array() === queue_now() );
$say = array();
SI_Sync::start(); $state = get_option( SI_OPT_STATE ); $state['lost'] = 3; update_option( SI_OPT_STATE, $state, false ); SI_Sync::run_step();
$check( 'a run whose steps are lost again and again ends', 'error' === $phase() && false === wp_next_scheduled( SI_CRON_RUN ) );
$say = array( 'student-one' => static function () { throw new Error( 'Example fault' ); } );
SI_Sync::start(); SI_Sync::run_step();
$check( 'a fatal fault in a step ends the run and lets go of the lock', 'error' === $phase() && 'Example fault' === get_option( SI_OPT_LASTERR ) && '' === lock_now() );

$newer = null; delete_option( SI_OPT_TOTALS ); SI_Sync::start();
$say   = array( 'student-one' => static function () use ( &$newer, $page, $panel ) { if ( null === $newer ) { SI_Sync::start(); $newer = get_option( SI_OPT_STATE ); } return array( 200, $page( 'student-one', $panel( 5, 5 ) ) ); } );
SI_Sync::run_step();
$check( 'an older run publishes nothing and leaves a newer one as it is', $newer === get_option( SI_OPT_STATE ) && false === get_option( SI_OPT_TOTALS ) && false !== wp_next_scheduled( SI_CRON_RUN ) );
SI_Sync::run_step();
$check( 'and the newer one goes on to its end', 'done' === $phase() && 2 === ( get_option( SI_OPT_TOTALS )['profiles'] ?? 0 ) );
$say = array();

// A newer run that begins between a step's reading of the state and its first save.
$newer = null; delete_option( SI_OPT_TOTALS ); SI_Sync::start(); $asked = array();
$cuts  = static function ( $pre, $hook, $args ) use ( &$cuts, &$newer ) { if ( SI_CRON_RUN === $hook && $args && null === $newer ) { $newer = false; remove_filter( 'pre_get_scheduled_event', $cuts ); SI_Sync::start(); $newer = get_option( SI_OPT_STATE ); } return $pre; };
add_filter( 'pre_get_scheduled_event', $cuts, 10, 3 ); SI_Sync::run_step();
$check( 'a newer run that begins before the first save is left as it is', $newer && $newer === get_option( SI_OPT_STATE ) && array() === $asked && isset( queue_now()['next'], queue_now()['si_watch'] ) && '' === lock_now() );

// A step that was away so long that another one took its place, in the same run.
delete_option( SI_OPT_TOTALS ); SI_Sync::start(); $other = time() . ':other'; $taken = null;
$say = array( 'student-one' => static function () use ( &$taken, $other, $page, $panel ) { lock_is( $other ); $taken = array( 'cursor' => 2 ) + get_option( SI_OPT_STATE ); update_option( SI_OPT_STATE, $taken, false ); return array( 200, $page( 'student-one', $panel( 5, 5 ) ) ); } );
SI_Sync::run_step();
$check( 'a step whose lock was taken over saves and publishes nothing, and leaves the lock to the other', $taken === get_option( SI_OPT_STATE ) && false === get_option( SI_OPT_TOTALS ) && $other === lock_now() );
$say['student-one'] = static function () use ( $other ) { lock_is( $other ); throw new Error( 'Late fault' ); };
lock_is( '' ); SI_Sync::start(); SI_Sync::run_step();
$check( 'nor does its fault end the run', 'fetch' === $phase() && false === get_option( SI_OPT_LASTERR ) && array() !== queue_now() );
lock_is( '' ); $say = array();

// 3d. The page itself: how its tags may be written, whose panel it is, and a page that comes in half.
$whole = $panel( 7, 7 ); $link = '<link rel="canonical" href="https://profiles.wordpress.org/student-two/" />';
$other = static function ( $head, $body, $end = '</body></html>' ) { return array( 200, '<!DOCTYPE html><html><head>' . $head . '</head><body>' . $body . $end ); };
$reads = static function ( $told ) use ( &$say, $run, $phase ) { $say = array( 'student-two' => $told ); $run(); return 'done' === $phase() ? get_option( SI_OPT_TOTALS )['contributions'] - 1020 : $phase(); };
foreach ( array(
	'the address first'                  => '<link href="https://profiles.wordpress.org/student-two/" rel="canonical">',
	'single quotes, spaces, capitals'    => "<LINK REL = 'Canonical' HREF = 'https://profiles.wordpress.org/student-two' >",
	'no quotes'                          => '<link rel=canonical href=https://profiles.wordpress.org/student-two/>',
	'one word of several'                => '<link rel="canonical me" href="https://profiles.wordpress.org/student-two/">',
	'after other links'                  => '<link rel="stylesheet" href="https://example.org/a.css">' . $link,
) as $what => $head ) { $check( 'a profile\'s own link, ' . $what . ': read', 7 === $reads( $other( $head, $whole ) ) ); }
foreach ( array(
	'in a template'                      => '<template>' . $link . '</template>',
	'of another site'                    => '<link rel="canonical" href="https://example.org/student-two/">',
	'of the first page'                  => '<link rel="canonical" href="https://profiles.wordpress.org/">',
	'in a comment'                       => '<!-- ' . $link . ' -->',
	'in another tag\'s words'            => '<meta name="note" content=\'' . $link . '\'>',
) as $what => $head ) { $check( 'a link ' . $what . ' makes no profile', 'error' === $reads( $other( $head, $whole ) ) ); }
$false = str_replace( 'class="wp-p2-impact"', 'CLASS', $panel( 999, 999 ) );
foreach ( array(
	'the word in another attribute'      => str_replace( 'CLASS', 'data-note="wp-p2-impact"', $false ) . $whole,
	'the word as part of another class'  => str_replace( 'CLASS', 'class="my-wp-p2-impact wp-p2-impact-old"', $false ) . $whole,
	'a panel in a template'              => '<template><template></template>' . $panel( 999, 999 ) . '</template>' . $whole,
	'a template inside the panel'        => str_replace( '<h3>', '<template><section>Last 12 months 999 contributions high 1 medium 1 score 999</template><h3>', $whole ),
	'a panel in a comment'               => '<!-- ' . $panel( 999, 999 ) . ' -->' . $whole,
	'a second panel'                     => $whole . $panel( 999, 999 ),
	'several classes on the panel'       => str_replace( '"wp-p2-impact"', "'card  wp-p2-impact wide'", $whole ),
	'a section inside the panel'         => str_replace( '<h3>Recent impact</h3>', '<section><h3>Recent impact</h3><section>Note</section></section>', $whole ),
	'a script inside the panel'          => str_replace( '<h3>', '<script>"Last 12 months 999 contributions high 1 medium 1 score 999"</script><style>b{}</style><h3>', $whole ),
	'words after the panel'              => $whole . '<p>' . $words . '</p>',
) as $what => $body ) { $check( $what . ': the panel\'s own figures', 7 === $reads( $other( $link, $body ) ) ); }
foreach ( array(
	'a page cut inside the panel'        => array( substr( $whole, 0, -10 ), '' ),
	'a page cut after the panel'         => array( $whole, '' ),
	'a page cut before the panel'        => array( '<p>Bio', '' ),
	'a page cut in the middle of a tag'  => array( substr( $whole, 0, 60 ), '' ),
	'a template that never closes'       => array( '<template>' . $whole, '</body></html>' ),
	'one that opens after the page\'s end' => array( '', '</body></html><template>' . $whole ),
	'a panel that never closes'          => array( substr( $whole, 0, -10 ), '</body></html>' ),
	'a panel with broken characters'     => array( str_replace( 'Recent impact</h3>', "Recent \xC3\x28</h3>", $whole ), '</body></html>' ),
	'an empty panel'                     => array( '<section class="wp-p2-impact"></section>', '</body></html>' ),
) as $what => $half ) { $check( $what . ' is no zero: read three times, nothing published', 'error' === $reads( $other( $link, $half[0], $half[1] ) ) && 3 === $asked['student-two'] ); }
$say = array();

// 3e. A profile that cannot be read keeps what the last sync read of it, for thirty days
// (WordPress/WPCredits#346). Fifty graduates, so that one failed read is within the limit.
$fifty = array();
for ( $i = 1; $i <= 50; $i++ ) { $fifty[] = array( 'name' => 'Student Example ' . $i, 'username' => 'student-' . $i, 'team' => 'Support' ); }
$face   = '<img src="https://secure.gravatar.com/avatar/0123abcd?s=96" alt="" />';
$good   = array( 200, $page( 'student-2', $face . $panel( 77, 33, 4 ) ) );
$store  = static function () { wp_cache_delete( 'si_profiles', 'options' ); $s = get_option( 'si_profiles' ); return is_array( $s ) ? $s : array(); };
$sums   = static function () { $t = (array) get_option( SI_OPT_TOTALS ); return array( $t['profiles'] ?? null, $t['contributions'] ?? null, $t['impact'] ?? null, $t['active'] ?? null ); };
$aged   = static function ( $days ) use ( $store ) { $s = $store(); $s['student-2']['read'] = time() - $days * DAY_IN_SECONDS; update_option( 'si_profiles', $s, false ); return $s['student-2']['read']; };
delete_option( 'si_profiles' );
$answer = $list( $fifty ); $say = array( 'student-2' => $good ); $run(); $s = $store();
$check( 'a sync stores what each profile said: fifty readings', 'done' === $phase() && array( 50, 567, 523, 1 ) === $sums() && 50 === count( $s ) );
$check( 'a reading: the figures, the picture, and when it was read', 77 === ( $s['student-2']['contributions'] ?? 0 ) && 33 === ( $s['student-2']['score'] ?? 0 ) && 4 === ( $s['student-2']['recent90'] ?? 0 ) && true === ( $s['student-2']['panel'] ?? null ) && false !== strpos( (string) ( $s['student-2']['avatar'] ?? '' ), '0123abcd' ) && ( $s['student-2']['read'] ?? 0 ) >= time() - 60 );
$check( 'the readings are not loaded with every page', ! isset( wp_load_alloptions( true )['si_profiles'] ) );

$when = $aged( 8 ); $fifty[1]['name'] = 'Renamed Example'; $fifty[1]['team'] = 'Polyglots, Photos';
$answer = $list( $fifty ); $say = array( 'student-2' => array( 503, '' ) ); $run(); $s = $store(); $d = $shows();
$check( 'a profile that does not answer keeps its last figures, after three tries', 'done' === $phase() && array( 50, 567, 523, 1 ) === $sums() && 3 === ( $asked['student-2'] ?? 0 ) );
$check( 'it is listed with them, under the name and team the site gives now', 'student-2' === ( $d[0]['username'] ?? '' ) && 'Renamed Example' === ( $d[0]['name'] ?? '' ) && 'Polyglots' === ( $d[0]['team'] ?? '' ) && 77 === ( $d[0]['contributions'] ?? 0 ) && false !== strpos( (string) ( $d[0]['avatar'] ?? '' ), '0123abcd' ) );
$check( 'the page\'s rows hold no time of reading', ! isset( $d[0]['read'] ) && ! isset( $d[0]['panel'] ) );
$check( 'its reading keeps the time it was read, the others have a new one', $when === ( $s['student-2']['read'] ?? 0 ) && ( $s['student-1']['read'] ?? 0 ) >= time() - 60 && 50 === count( $s ) );

$say = array( 'student-2' => array( 503, '' ), 'student-3' => static function ( $time ) use ( $page, $panel ) { return $time < 3 ? array( 503, '' ) : array( 200, $page( 'student-3', $panel( 21, 21 ) ) ); } );
$run(); $s = $store();
$check( 'of two that do not answer at first, the one that answers later is read anew and the other kept', 'done' === $phase() && array( 50, 578, 534, 1 ) === $sums() && 3 === ( $asked['student-2'] ?? 0 ) && 3 === ( $asked['student-3'] ?? 0 ) && $when === ( $s['student-2']['read'] ?? 0 ) && 21 === ( $s['student-3']['contributions'] ?? 0 ) && ( $s['student-3']['read'] ?? 0 ) >= time() - 60 );
$before = $store(); $say = array( 'student-2' => array( 503, '' ), 'student-3' => array( 404, 'Not found' ) ); $run();
$check( 'one unread of forty-nine is over the limit, kept reading or not: nothing published', 'error' === $phase() && false === get_option( SI_OPT_TOTALS ) && $before === $store() );

// A write that fails while the figures are published: the readings stay those of the figures.
$boom = static function () { throw new Exception( 'Example fault' ); };
$say  = array( 'student-4' => array( 200, $page( 'student-4', $panel( 99, 99 ) ) ) );
add_filter( 'pre_update_option_' . SI_OPT_TOTALS, $boom ); $run(); remove_filter( 'pre_update_option_' . SI_OPT_TOTALS, $boom );
$check( 'a publish that stops halfway leaves the readings as they were', 'error' === $phase() && $before === $store() );

// The time of a reading is when the profile was read, also when the run ends much later.
$say = array(); $asked = array(); lock_is( '' ); delete_option( SI_OPT_STATE ); wp_unschedule_hook( SI_CRON_RUN );
SI_Sync::weekly(); $held = get_option( SI_OPT_STATE );
$check( 'each profile read has its time in the saved run', 'scrape' === ( $held['phase'] ?? '' ) && 40 === count( $held['results'] ) && 'student-1' === $held['results'][0]['username'] && ( $held['results'][0]['read'] ?? 0 ) >= time() - 60 );
$hour = time() - HOUR_IN_SECONDS; $held['started'] = time() - 2 * HOUR_IN_SECONDS;
$held['results'][0]['read'] = $hour; unset( $held['results'][2]['read'] );
update_option( SI_OPT_STATE, $held, false );
for ( $i = 0; $i < 9 && SI_Sync::is_running(); $i++ ) { step(); }
$s = $store();
$check( 'a run that ends an hour later stores the hour the profile was read', 'done' === $phase() && $hour === ( $s['student-1']['read'] ?? 0 ) && ( $s['student-50']['read'] ?? 0 ) >= time() - 60 );
$check( 'a row saved by an older version, with no time, takes the start of the run', $held['started'] === ( $s['student-3']['read'] ?? 0 ) );
$aged( 8 );

$before = $store(); $say = array( 'student-2' => array( 503, '' ), 'student-3' => array( 503, '' ) ); $run();
$check( 'a sync that publishes nothing leaves the readings as they are', 'error' === $phase() && $before === $store() );

$aged( 31 ); $say = array( 'student-2' => array( 503, '' ) ); $run();
$check( 'a reading older than thirty days is not kept: the profile is left out, and its reading goes', 'done' === $phase() && array( 49, 490, 490, 0 ) === $sums() && 49 === count( $store() ) && ! isset( $store()['student-2'] ) );
$run();
$check( 'a profile that was never read is left out, as before', 'done' === $phase() && array( 49, 490, 490, 0 ) === $sums() );
$say = array( 'student-2' => $good ); $run();
$check( 'when it answers again it counts again, with a new reading', array( 50, 567, 523, 1 ) === $sums() && ( $store()['student-2']['read'] ?? 0 ) >= time() - 60 );

$say = array( 'student-2' => array( 404, 'Not found' ) ); $run();
$check( 'a username that has no profile any more keeps nothing', 'done' === $phase() && array( 49, 490, 490, 0 ) === $sums() && ! isset( $store()['student-2'] ) );
$say = array( 'student-2' => $good ); $run();
$answer = $list( array_slice( $fifty, 0, 49 ) ); $run();
$check( 'a graduate who left the list leaves the readings', 49 === count( $store() ) && ! isset( $store()['student-50'] ) && isset( $store()['student-2'] ) );
$say = array(); delete_option( 'si_profiles' );

// 4. Rows: only a plain username reaches an address; odd rows are left out, doubles counted once.
$answer = $list( array(
	'text', array( 'username' => array( 'x' ) ), array( 'name' => 'No username', 'username' => '', 'team' => 'Core' ),
	array( 'name' => 'Path', 'username' => 'a/b', 'team' => '' ), array( 'name' => 'Line', 'username' => "student-two\n", 'team' => '' ),
	array( 'username' => 'Student-One', 'team' => array( 'x' ) ), array( 'name' => 'Again', 'username' => 'student-one', 'team' => 'Core' ),
), '7' );
$run(); $d = $shows(); $t = (array) get_option( SI_OPT_TOTALS );
$check( 'one usable person of seven rows', array( 'student-one' ) === wp_list_pluck( $d, 'username' ) );
$check( 'no name: the username; no usable team: none', 'student-one' === ( $d[0]['name'] ?? null ) && '' === ( $d[0]['team'] ?? null ) );
$check( 'the count is a whole number', 7 === ( $t['students'] ?? null ) );
$answer = $list( $one, 'many' ); $run();
$check( 'a count that is no number: the people listed', 1 === ( get_option( SI_OPT_TOTALS )['students'] ?? null ) );

// 5. What an older version leaves behind goes once: its key, its tables, its error, its queue, its schedule.
delete_option( 'si_version' );
update_option( SI_OPT_SETTINGS, array( 'airtable_pat' => 'EXAMPLE-KEY', 'base_id' => 'appEXAMPLE', 'students_table' => 'a', 'reports_table' => 'b', 'teams_table' => 'c', 'status_value' => 'Graduate', 'count' => 24 ) );
update_option( SI_OPT_LASTERR, 'An old error' ); update_option( SI_OPT_STATE, array( 'phase' => 'error' ) );
wp_clear_scheduled_hook( SI_CRON_RUN ); wp_schedule_single_event( time() + 60, SI_CRON_RUN );
wp_clear_scheduled_hook( SI_CRON_SYNC ); wp_schedule_event( time() + 10 * YEAR_IN_SECONDS, 'weekly', SI_CRON_SYNC );
si_upgrade();
$check( 'only the number of people stays in the settings', array( 'count' => 24 ) === get_option( SI_OPT_SETTINGS ) );
$check( 'the old error and state are gone', false === get_option( SI_OPT_LASTERR ) && false === get_option( SI_OPT_STATE ) );
$check( 'no step queued, the weekly run on the next Monday', false === wp_next_scheduled( SI_CRON_RUN ) && si_next_monday_0630_utc() === wp_next_scheduled( SI_CRON_SYNC ) );
update_option( SI_OPT_LASTERR, 'A new error' ); si_upgrade();
$check( 'a second time it does nothing', 'A new error' === get_option( SI_OPT_LASTERR ) );
delete_option( 'si_version' ); update_option( SI_OPT_SETTINGS, array( 'count' => 24 ) ); si_upgrade();
$check( 'a clean-up that stopped halfway, its settings done, runs again', false === get_option( SI_OPT_LASTERR ) && SI_VERSION === get_option( 'si_version' ) );
update_option( SI_OPT_SETTINGS, array( 'airtable_pat' => 'EXAMPLE-KEY', 'count' => 24 ) );
$check( 'a leftover key is never read back', array( 'count' ) === array_keys( si_get_settings() ) );
$check( 'the settings form keeps one number, 1 to 50', array( 'count' => 50 ) === SI_Settings::instance()->sanitize( array( 'count' => '400', 'airtable_pat' => 'x' ) ) && array( 'count' => 50 ) === SI_Settings::instance()->sanitize( 'text' ) );

// 6. No word of Airtable in what ships, its change list apart.
$found = array();
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( SI_DIR, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
	$path = substr( $file->getPathname(), strlen( SI_DIR ) );
	if ( preg_match( '#^(\.|bin/|docs/)#', $path ) || ! preg_match( '/\.(php|js|json|css|txt)$/', $path ) ) { continue; }
	$text = (string) file_get_contents( $file->getPathname() );
	if ( 'readme.txt' === $path ) { $text = strstr( $text, '== Changelog ==', true ); }
	if ( false !== stripos( $text, 'airtable' ) ) { $found[] = $path; }
}
$check( 'nothing that ships names Airtable: ' . implode( ', ', $found ), array() === $found );

echo "$ok of $n passed\n";
