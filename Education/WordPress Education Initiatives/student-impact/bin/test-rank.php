<?php
require __DIR__ . '/bootstrap.php';
$m = new ReflectionMethod( 'SI_Sync', 'phase_totals' );
if ( PHP_VERSION_ID < 80100 ) { $m->setAccessible( true ); }
$row = function ( $u, $s, $c, $panel = true ) { return array( 'name' => $u, 'username' => $u, 'team' => 'Test', 'panel' => $panel, 'score' => $s, 'contributions' => $c, 'high' => 1, 'recent90' => $c ? 1 : 0, 'avatar' => '' ); };
$ok = 0; $n = 0;
$check = function ( $label, $cond ) use ( &$ok, &$n ) { $n++; if ( $cond ) { $ok++; } echo ( $cond ? 'ok   ' : 'FAIL ' ) . $label . "\n"; };
$rank = static function ( array $results, $failed = 0, $started = null ) use ( $m ) {
	try {
		return $m->invoke( null, array( 'results' => $results, 'grad_count' => 5, 'failed' => is_array( $failed ) ? $failed : array_fill( 0, $failed, array() ) ) + ( null === $started ? array() : array( 'started' => $started ) ) );
	} catch ( Exception $e ) {
		return $e->getMessage();
	}
};

// The figures as a sync stores them, and people as the site gives them, listed as the page lists them.
$listed = static function ( $got, array $names ) {
	$was = get_option( 'si_profiles' );
	update_option( 'si_profiles', $got['profiles'], false );
	$rows = SI_Sync::ranked( array_map( static function ( $u ) { return array( 'name' => 'Name of ' . $u, 'username' => $u, 'team' => 'Test' ); }, $names ) );
	update_option( 'si_profiles', $was, false );
	return $rows;
};

// 1. Half impact, half contributions; no hours anywhere.
$got = $rank( array( $row( 'a', 100, 10 ), $row( 'b', 50, 100 ), $row( 'c', 100, 100 ), $row( 'd', 0, 0 ) ) );
$d = $listed( $got, array( 'a', 'b', 'c', 'd' ) ); $t = $got['totals'];
$check( 'order c, b, a, d', array( 'c', 'b', 'a', 'd' ) === wp_list_pluck( $d, 'username' ) );
$check( 'composites 100, 75, 55, 0', array( 100.0, 75.0, 55.0, 0.0 ) === array_map( 'floatval', wp_list_pluck( $d, 'composite' ) ) );
$check( 'no hours key in data or totals', ! isset( $d[0]['hours'] ) && ! isset( $t['hours'] ) );
$check( 'totals: 5 graduates, 4 profiles, 210 contributions, 250 impact, 3 active', 5 === $t['students'] && 4 === $t['profiles'] && 210 === $t['contributions'] && 250 === $t['impact'] && 3 === $t['active'] );

// 2. Too many failed reads give no figures; a few are left out, never counted as zero.
$check( 'failed reads: no figures, and how many', is_string( $rank( array( $row( 'x', 9, 9 ) ), 2 ) ) && false !== strpos( $rank( array( $row( 'x', 9, 9 ) ), 2 ), '2 of 3' ) );
$many = array(); for ( $i = 0; $i < 98; $i++ ) { $many[] = $row( 'u' . $i, 1, 1 ); }
$check( 'two of a hundred: the figures, of the 98 that were read', 98 === ( $rank( $many, 2 )['totals']['profiles'] ?? 0 ) );
$check( 'three of a hundred and one: no figures', is_string( $rank( $many, 3 ) ) );

// 2b. A profile that could not be read keeps what the last sync read of it, for thirty days
// (WordPress/WPCredits#346). One that was never read, or not for longer, is left out as before.
$fail = static function ( array $names ) { return array_map( static function ( $u ) { return array( 'name' => 'Name of ' . $u, 'username' => $u, 'team' => 'Test' ); }, $names ); };
$read = static function ( $s, $c, $days = 7, $panel = true ) { return array( 'panel' => $panel, 'score' => $s, 'contributions' => $c, 'high' => 2, 'recent90' => 3, 'avatar' => 'https://secure.gravatar.com/avatar/abc?s=224&d=mm&r=g', 'read' => time() - $days * DAY_IN_SECONDS ); };
$last = array( 'kept' => $read( 500, 400 ), 'old' => $read( 9, 9, 31 ), 'gone' => $read( 1, 1 ) );
update_option( 'si_profiles', $last, false );
$got = $rank( $many, $fail( array( 'kept', 'new' ) ) );
$t   = is_array( $got ) ? $got['totals'] : array();
$check( 'a profile read last week and not today: its last figures count', 99 === ( $t['profiles'] ?? 0 ) && 498 === ( $t['contributions'] ?? 0 ) && 598 === ( $t['impact'] ?? 0 ) && 100 === ( $t['high'] ?? 0 ) && 99 === ( $t['active'] ?? 0 ) );
$top = is_array( $got ) ? $listed( $got, array( 'u0', 'kept' ) )[0] : array();
$check( 'it is ranked with the others, under the name the site gives now, with its picture', 'kept' === ( $top['username'] ?? '' ) && 'Name of kept' === ( $top['name'] ?? '' ) && 100.0 === (float) ( $top['composite'] ?? 0 ) && $last['kept']['avatar'] === ( $top['avatar'] ?? '' ) );
$check( 'the day of a reading is not part of what the page shows', is_array( $got ) && ! isset( $top['read'] ) && ! isset( $top['panel'] ) );
$next = is_array( $got ) ? ( $got['profiles'] ?? array() ) : array();
$check( 'the readings for the next sync: the 98 of today and the one kept', 99 === count( $next ) && isset( $next['u0'], $next['kept'] ) && ! isset( $next['new'] ) && ! isset( $next['gone'] ) && ! isset( $next['old'] ) );
$check( 'a reading of today has today\'s time, a kept one the time it was read', ( $next['u0']['read'] ?? 0 ) >= time() - 5 && $last['kept']['read'] === ( $next['kept']['read'] ?? 0 ) );
$check( 'a reading holds the figures, the picture and its time, and nothing else', array( 'panel', 'score', 'contributions', 'high', 'recent90', 'avatar', 'read' ) === array_keys( $next['u0'] ?? array() ) && array( 'panel', 'score', 'contributions', 'high', 'recent90', 'avatar', 'read' ) === array_keys( $next['kept'] ?? array() ) );
$check( 'a reading older than thirty days is not kept', 98 === ( $rank( $many, $fail( array( 'old', 'new' ) ) )['totals']['profiles'] ?? 0 ) );
$check( 'kept readings do not lift the limit: three of a hundred and one give no figures', is_string( $rank( $many, $fail( array( 'kept', 'new', 'old' ) ) ) ) );
$bare = array(); for ( $i = 0; $i < 98; $i++ ) { $bare[] = $row( 'n' . $i, 0, 0, false ); }
$check( 'a kept reading is no proof that the page still has its panel', false !== strpos( (string) $rank( $bare, $fail( array( 'kept' ) ) ), 'Recent impact' ) );
update_option( 'si_profiles', array( 'kept' => (object) array( 'read' => time(), 'score' => 5 ), 'new' => array( 'score' => 5 ) ), false );
$check( 'a reading that is no reading, or has no time, keeps nothing', 98 === ( $rank( $many, $fail( array( 'kept', 'new' ) ) )['totals']['profiles'] ?? 0 ) );
update_option( 'si_profiles', (object) array( 'kept' => $read( 500, 400 ) ), false );
$check( 'a stored value that is no list keeps nothing', 98 === ( $rank( $many, $fail( array( 'kept', 'new' ) ) )['totals']['profiles'] ?? 0 ) );
delete_option( 'si_profiles' );
$check( 'the first sync on this version has nothing to keep', 98 === ( $rank( $many, $fail( array( 'kept', 'new' ) ) )['totals']['profiles'] ?? 0 ) );
$check( 'failed reads without a name, as an older run left them, are passed over', 98 === ( $rank( $many, 2 )['totals']['profiles'] ?? 0 ) );

// A reading's time is when the profile was read. A row an older version saved has none: the
// run's start is the earliest it can have been read, so it is never kept longer than meant.
$early = $many; $early[0]['read'] = time() - HOUR_IN_SECONDS; $began = time() - 2 * HOUR_IN_SECONDS;
$next  = $rank( $early, 0, $began )['profiles'] ?? array();
$check( 'a row with its own time keeps it; one without takes the start of the run', $early[0]['read'] === ( $next['u0']['read'] ?? 0 ) && $began === ( $next['u1']['read'] ?? 0 ) );

// A stored reading is used only when it is whole: every figure there and of its kind, none
// below zero, and a time that is a number, not ahead of now.
$whole = $read( 500, 400 );
foreach ( array(
	'a time ahead of now'       => array( 'read' => time() + DAY_IN_SECONDS ) + $whole,
	'a time written as text'    => array( 'read' => (string) $whole['read'] ) + $whole,
	'a time that is an object'  => array( 'read' => new stdClass() ) + $whole,
	'only a time, no figures'   => array( 'read' => $whole['read'] ),
	'one figure missing'        => array_diff_key( $whole, array( 'high' => 1 ) ),
	'a figure written as text'  => array( 'score' => '500' ) + $whole,
	'a figure below zero'       => array( 'contributions' => -5 ) + $whole,
	'a picture that is a list'  => array( 'avatar' => array( 'x' ) ) + $whole,
	'a picture that is an object' => array( 'avatar' => new stdClass() ) + $whole,
	'a panel that is a number'  => array( 'panel' => 1 ) + $whole,
) as $what => $entry ) {
	update_option( 'si_profiles', array( 'kept' => $entry ), false );
	$said = array();
	set_error_handler( static function ( $no, $msg ) use ( &$said ) { $said[] = $msg; return true; } );
	$got = $rank( $many, $fail( array( 'kept', 'new' ) ) );
	restore_error_handler();
	$check( $what . ' is no reading: left out, without a warning', 98 === ( $got['totals']['profiles'] ?? 0 ) && array() === $said );
}
update_option( 'si_profiles', array( 'kept' => $whole ), false );
$check( 'the same reading, whole, counts', 99 === ( $rank( $many, $fail( array( 'kept', 'new' ) ) )['totals']['profiles'] ?? 0 ) );
$check( 'a failed read whose username is no text is passed over', 99 === ( $rank( $many, array( array( 'name' => 'x', 'username' => array( 'kept' ), 'team' => 't' ), array( 'name' => 'kept', 'username' => 'kept', 'team' => 't' ) ) )['totals']['profiles'] ?? 0 ) );
update_option( 'si_profiles', array( 'kept' => $whole, '' => $whole ), false );
$odd  = array( new stdClass(), 'text', array( 'name' => 'x', 'team' => 't' ), array( 'name' => 'x', 'username' => '', 'team' => 't' ), array( 'name' => 'kept', 'username' => 'kept', 'team' => 't' ) );
$said = array();
set_error_handler( static function ( $no, $msg ) use ( &$said ) { $said[] = $msg; return true; } );
$got = $rank( array_merge( $many, $many, $many ), $odd );
restore_error_handler();
$check( 'failed reads that are no rows, or have no username, are passed over, also with a reading stored under no name', 295 === ( $got['totals']['profiles'] ?? 0 ) && 99 === count( $got['profiles'] ?? array() ) && ! isset( $got['profiles'][''] ) && array() === $said );
delete_option( 'si_profiles' );

// 3. No impact panel on any profile gives no figures; panels that all say zero are figures.
$check( 'no panel anywhere: no figures, and why', false !== strpos( (string) $rank( array( $row( 'x', 0, 0, false ), $row( 'y', 0, 0, false ) ) ), 'Recent impact' ) );
$zero = $rank( array( $row( 'x', 0, 0 ), $row( 'y', 0, 0, false ) ) );
$check( 'panels that say zero: zero', is_array( $zero ) && 0 === $zero['totals']['contributions'] && 2 === $zero['totals']['profiles'] );
$check( 'nobody read: no figures', is_string( $rank( array() ) ) );

// 4. The program's figures come from the site and from nowhere else. A stand-in for the option
// WPCredits-Tracker used to store stays in place through every check and counts its reads.
$stored_reads = 0;
$stand_in     = static function () use ( &$stored_reads ) { $stored_reads++; return array( 'global' => array( 'graduates' => 1, 'firstContributions' => 1, 'teamDistribution' => array( 'a' => 1 ) ), 'feedback' => array( 'keep' => array( 'pct' => 1 ) ) ); };
add_filter( 'pre_option_wpct_data', $stand_in, PHP_INT_MAX );

add_filter( 'wpcpm_program_stats', '__return_null', PHP_INT_MAX );
$check( 'no answer from the site: no shared figures', array() === si_tracker_figures() );
$html = SI_Render::render_stats( array() );
$check( 'no answer from the site: 3 tiles, own graduate count', 3 === substr_count( $html, 'class="si-bigstat ' ) );
remove_filter( 'wpcpm_program_stats', '__return_null', PHP_INT_MAX );

$site = static function () { return array( 'source' => 'record', 'produce' => array( 'first_contributions' => 750, 'sites' => 809, 'teams' => 20 ), 'outcomes' => array( 'graduates' => 444, 'keep_pct' => 82 ) ); };
add_filter( 'wpcpm_program_stats', $site, PHP_INT_MAX );
$check( 'the site answers: its figures', array( 'graduates' => 444, 'first_contributions' => 750, 'teams' => 20, 'keep_pct' => 82 ) === si_tracker_figures() );
remove_filter( 'wpcpm_program_stats', $site, PHP_INT_MAX );

$totals = static function () { return array( 'students' => 7, 'profiles' => 6, 'contributions' => 5, 'impact' => 4, 'high' => 3, 'active' => 2 ); };
add_filter( 'pre_option_si_totals', $totals, PHP_INT_MAX );
add_filter( 'wpcpm_program_stats', $site, PHP_INT_MAX );
preg_match( '#<div class="si-bigstat si-bigstat--students">.*?</div>#s', SI_Render::render_stats( array() ), $tile );
$check( 'the site answers: Graduate Stats prints its graduate count', isset( $tile[0] ) && false !== strpos( $tile[0], '<dd class="si-bigstat__value">444</dd>' ) && false === strpos( $tile[0], '<dd class="si-bigstat__value">7</dd>' ) );
remove_filter( 'wpcpm_program_stats', $site, PHP_INT_MAX );
remove_filter( 'pre_option_si_totals', $totals, PHP_INT_MAX );

$copies = static function () { return array( 'source' => 'copies' ); };
add_filter( 'wpcpm_program_stats', $copies, PHP_INT_MAX );
$check( 'the site still on the copies: no shared figures', array() === si_tracker_figures() );
remove_filter( 'wpcpm_program_stats', $copies, PHP_INT_MAX );

$unread = static function () { return array( 'source' => 'unavailable' ); };
add_filter( 'wpcpm_program_stats', $unread, PHP_INT_MAX );
$check( 'the site could not read its record: no shared figures', array() === si_tracker_figures() );
remove_filter( 'wpcpm_program_stats', $unread, PHP_INT_MAX );

$unmarked = static function () { return array( 'produce' => array( 'first_contributions' => 750 ), 'outcomes' => array( 'graduates' => 444 ) ); };
add_filter( 'wpcpm_program_stats', $unmarked, PHP_INT_MAX );
$check( 'an answer with no source: no shared figures', array() === si_tracker_figures() );
remove_filter( 'wpcpm_program_stats', $unmarked, PHP_INT_MAX );

$partial = static function () { return array( 'source' => 'record', 'produce' => array( 'first_contributions' => 0, 'teams' => 'many' ), 'outcomes' => array( 'graduates' => 444, 'keep_pct' => null ) ); };
add_filter( 'wpcpm_program_stats', $partial, PHP_INT_MAX );
$check( 'a figure the site cannot give is left out', array( 'graduates' => 444 ) === si_tracker_figures() );
remove_filter( 'wpcpm_program_stats', $partial, PHP_INT_MAX );

$text = static function () { return 'record'; };
add_filter( 'wpcpm_program_stats', $text, PHP_INT_MAX );
$check( 'an answer that is not an array: no shared figures', array() === si_tracker_figures() );
remove_filter( 'wpcpm_program_stats', $text, PHP_INT_MAX );

$zero = static function () { return array( 'source' => 'record', 'produce' => new stdClass(), 'outcomes' => array( 'graduates' => '12', 'keep_pct' => 0 ) ); };
add_filter( 'wpcpm_program_stats', $zero, PHP_INT_MAX );
$check( 'a share of zero is a figure, and parts that are not arrays give none', array( 'graduates' => 12, 'keep_pct' => 0 ) === si_tracker_figures() );
remove_filter( 'wpcpm_program_stats', $zero, PHP_INT_MAX );

foreach ( $si_stored as $o => $v ) { if ( null === $v ) { delete_option( $o ); } else { update_option( $o, $v ); } }
add_filter( 'wpcpm_program_stats', $site, PHP_INT_MAX );
// The next two checks render what the site has stored (si_totals; activation seeds it), with the
// program figures stood in.
$html = SI_Render::render_stats( array() ) . SI_Render::render( array() );
$check( 'rendered page has no "hour"', false === stripos( $html, 'hour' ) );
$check( 'with the site\'s figures: 6 tiles', 6 === substr_count( $html, 'class="si-bigstat ' ) );
remove_filter( 'wpcpm_program_stats', $site, PHP_INT_MAX );
remove_filter( 'pre_option_wpct_data', $stand_in, PHP_INT_MAX );
$check( 'what WPCredits-Tracker stored is never read', 0 === $stored_reads );
echo "$ok of $n passed\n";
