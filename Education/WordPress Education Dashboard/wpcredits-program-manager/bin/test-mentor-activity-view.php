<?php
/**
 * The Mentor activity view of the Administrator Dashboard: a mentor a row, with how they use the site and the hours they
 * gave in the period chosen.
 *
 * What is pinned here and why:
 *
 * - **Who:** the people who manage the program, and only while the site keeps the record; anybody else gets nothing, of
 *   the page and of the file.
 * - **A row for every mentor on record:** one with no account and one with no name among them, by name first. The hours
 *   sort nothing: nobody is ranked by them, and no figure of the page is a score.
 * - **The period:** a month, a quarter or a semester, the month just ended when none or none that there is is asked. The
 *   calls, the group sessions, the notes and the hours are that period's, in the site's time zone at a year's end.
 * - **"Not answered":** where a mentor was asked and gave no answer, never "0 hours", which is an answer; "Not asked" where
 *   nobody asked them, on the page, in the file and among the choices: before the first month asked about, while the
 *   question was off, before they started, with no account, inactive then, or erased.
 * - **The fields:** in view with one button, each kept by the next; the filter's counts are changed by none of them.
 * - **20 rows a page,** and as many reads of the database for thirty mentors as for three.
 * - **Hours by area:** the period's hours over every mentor, whatever the fields say: how many answered of how many were
 *   asked, the areas and "No area given", which add up to the total, and an area with fewer than five mentors marked. Where
 *   nobody answered, or nobody was asked, it says so and gives no figure.
 * - **The file:** every page of the choice in its order, with what the rows leave out and no address.
 * - **The figures about everybody:** in the last card, at the anchor of the card Mentor engagement.
 * - **Layout:** the cases the harness draws, on the `administrator/mentors` surface.
 *
 * The records, the answers, the engagement report's rules and the parts are the plugin's own. The current students are a
 * stand-in, which bin/test-mentors-view.php pins, and so is what the engagement report reads (bin/test-mentor-engagement.php).
 *
 * Run from the plugin root:  php bin/test-mentor-activity-view.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require __DIR__ . '/stubs/mentor-hours-world.php';

/** The dashboard's addresses. */
class WPCPM_Administrators_Dashboard {
	const VIEW_ARG   = 'wpcpm_view';
	const ARG_MENTOR = 'wpcpm_mentor';
	public static function view_url( $view = 'overview' ) { return 'https://example.test/administrator-dashboard/?wpcpm_view=' . $view; }
}
/** The current students of each mentor, by the mentor's key, and how a state is drawn. */
class WPCPM_Mentors_View {
	public static function current(): array { ++$GLOBALS['asked']; return $GLOBALS['students']; }
	public static function state_tag( string $state ): string { return WPCPM_UI::tag( 'active' === $state ? 'Active' : 'Inactive', 'active' === $state ? 'green' : '' ); }
}

/** The address of a setting's card, as a link. */
class WPCPM_Settings_View {
	public static function link( $set, $label ) { return '<a href="https://example.test/settings/#' . esc_attr( $set ) . '">' . esc_html( $label ) . '</a>'; }
}

foreach ( array( 'includes/class-wpcpm-dates', 'includes/class-wpcpm-list-state', 'includes/class-wpcpm-report-card-frame', 'includes/class-wpcpm-sign-ins', 'includes/modules/class-wpcpm-mentor-engagement', 'includes/modules/class-wpcpm-institution-export', 'includes/modules/class-wpcpm-administrators-cards', 'includes/modules/class-wpcpm-mentor-hours' ) as $file ) {
	require_once WPCPM_PLUGIN_DIR . $file . '.php';
}

$view_file = WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-activity-view.php';
require_once $view_file;

class_alias( 'WPCPM_Mentor_Activity_View', 'View' );
WPCPM_Mentor_Hours::$clock = 'now';

/** A mentor on record, with what the engagement report reads of their account; `account` false for one who has none. */
function person( $user, $name, array $more = array() ) {
	$of   = $more['of'] ?? array();
	$post = mentor( $user, $name, array_diff_key( $more, array( 'of' => 1, 'given' => 1, 'students' => 1 ) ) + array( 'email' => 'mentor' . $user . '@example.org' ) );
	if ( isset( $more['given'] ) ) {
		$GLOBALS['pmeta'][ $post ]['_wpcpm_mrec_given'] = array( array_map( static function ( $a ) { return array( 'hours' => $a[0], 'areas' => $a[1], 'at' => 1 ); }, $more['given'] ) );
	}
	if ( isset( $more['students'] ) ) { $GLOBALS['students'][ get_post_meta( $post, '_wpcpm_mrec_key', true ) ] = $more['students']; }
	if ( $user > 0 ) {
		$GLOBALS['engaged']['accounts'][] = $of + array( 'id' => $user, 'name' => $name, 'login' => 'person' . $user, 'email' => 'mentor' . $user . '@example.org', 'roles' => array( 'wpcpm_mentor' ), 'active' => 'inactive' !== ( $more['state'] ?? 'active' ), 'students_now' => (int) ( $more['students'] ?? 0 ), 'students_past' => 0, 'last_sign_in' => 0, 'last_visit' => 0, 'schedule_saved' => false, 'weekly_hours' => false, 'meeting_link' => false );
	} else {
		$GLOBALS['engaged']['no_account'] = 1 + ( $GLOBALS['engaged']['no_account'] ?? 0 );
	}
	return $post;
}
/** A held or a coming call of a mentor, with a note about its student or none; a session with a capacity. */
function met( $user, $when, $noted = false, $group = false, $status = 'private' ) {
	$n = count( $GLOBALS['engaged']['calls'] ) + 1;
	$GLOBALS['engaged']['calls'][] = array( 'id' => $n, 'author' => 0, 'mentor' => $user, 'start' => at( $when ), 'cancelled_by' => 0, 'status' => $status, 'group' => $group, 'records' => array( 'recEXAMPLESTUD' . $n ) );
	if ( $noted ) { $GLOBALS['engaged']['notes'][] = array( 'id' => 500 + $n, 'author' => $user, 'created' => at( $when ) + 60, 'records' => array( 'recEXAMPLESTUD' . $n ), 'session' => 0, 'source' => '' ); }
}
/** The page as one person draws it at an address. */
function view( array $get = array(), $uid = 7, array $frame = array() ) {
	request( $uid, $get );
	WPCPM_Mentor_Engagement::for_tests( $GLOBALS['engaged'] );
	$GLOBALS['asked'] = 0;
	ob_start();
	View::render( $frame );
	return (string) ob_get_clean();
}
/** The card Hours by area. */
function area_card( $html ) { return preg_match( '#<section[^>]* id="wpcpm-hours-by-area".*?</section>#s', $html, $m ) ? $m[0] : ''; }
/** The page without that card. */
function without_areas( $html ) { return str_replace( area_card( $html ), '', $html ); }
/** The rows drawn, each its cells as words: the list's, or the card's when the card is given. */
function rows( $html ) {
	$html = 0 === strpos( $html, '<section' ) ? $html : without_areas( $html );
	preg_match_all( '#<tr[^>]*>(.*?)</tr>#s', (string) strstr( $html, '<tbody' ), $m );
	return array_map( static function ( $row ) { preg_match_all( '#<t([hd])[^>]*>(.*?)</t\1>#s', $row, $c ); return array_map( 'plain', $c[2] ); }, $m[1] );
}
/** One column of the rows; the names with no second line. */
function col( $html, $n = 0 ) { return str_replace( ' Administrator', '', array_column( rows( $html ), $n ) ); }
/** The filter's choices with their counts, the current one with a star. */
function filters( $html ) {
	preg_match_all( '#<a class="wpcpm-ui-filter__item[^"]*"([^>]*)>(.*?)</a>#s', $html, $m );
	return array_map( static function ( $attrs, $words ) { return plain( $words ) . ( false !== strpos( $attrs, 'aria-current' ) ? '*' : '' ); }, $m[1], $m[2] );
}
/** The file's cells for an address. */
function cells( array $get = array() ) { request( 7, $get ); WPCPM_Mentor_Engagement::for_tests( $GLOBALS['engaged'] ); return View::matrix(); }

/** Seven mentors on 4 January 2027, one of each kind. */
function seven() {
	fresh();
	$GLOBALS['opts']['date_format'] = 'j F Y';
	asking( '2026-01' );
	$GLOBALS['engaged']  = array( 'accounts' => array(), 'notes' => array(), 'calls' => array(), 'no_account' => 0 );
	$GLOBALS['students'] = array();
	$GLOBALS['users'][7] = new WP_User( 7, 'Ivy Example', array( 'administrator' ) );
	person( 31, 'Ben Example', array( 'students' => 3, 'given' => array( '2026-12' => array( 12.5, array( 'Core', 'Polyglots' ) ), '2026-11' => array( 4, array( 'Core' ) ), '2026-07' => array( 1, array() ) ), 'of' => array( 'last_visit' => at( '2027-01-02 09:00' ), 'last_sign_in' => at( '2026-12-30 09:00' ), 'students_past' => 6, 'schedule_saved' => true, 'weekly_hours' => true, 'meeting_link' => true ) ) );
	person( 32, 'Élise Example', array( 'students' => 1, 'given' => array( '2026-11' => array( 6, array( 'Training' ) ) ), 'of' => array( 'last_sign_in' => at( '2026-10-20 09:00' ) ) ) );
	person( 33, 'Dan Example', array( 'given' => array( '2026-12' => array( 0, array() ) ) ) );
	person( 34, 'Fay Example', array( 'state' => 'inactive', 'given' => array( '2026-12' => array( 3, array( 'Community' ) ) ) ) );
	person( 0, 'Cleo Example' );
	person( 12, 'Gil Example', array( 'given' => array( '2026-12' => array( 0.5, array( 'Core' ) ) ), 'of' => array( 'roles' => array( 'administrator', 'wpcpm_mentor' ), 'last_visit' => at( '2027-01-04 09:00' ) ) ) );
	person( 35, '' );
	met( 31, '2026-12-31 23:30', true );
	met( 31, '2027-01-01 00:30', true );
	met( 31, '2026-12-10 10:00' );
	met( 31, '2026-12-11 10:00', false, false, 'trash' );
	met( 31, '2026-12-12 10:00', false, true );
	met( 31, '2027-02-01 10:00' );
	met( 31, '2027-02-02 10:00', false, true );
	met( 32, '2026-10-05 10:00', false, true );
}

// ------------------------------------------------------------------ the class
$class  = new ReflectionClass( 'View' );
$public = array_map( static function ( $m ) { return $m->getName(); }, $class->getMethods( ReflectionMethod::IS_PUBLIC ) );
sort( $public );
$source = (string) file_get_contents( $view_file );
ck( 'a final class with its public methods, and its name in the address', array( $class->isFinal(), $public, View::VIEW ), array( true, array( 'handle_csv', 'init', 'matrix', 'render', 'shown' ), 'mentor-activity' ) );
ck( 'it hooks the file\'s handler alone, writes nothing and asks no network', array( substr_count( $source, 'add_action(' ), preg_match( '/add_filter\(|update_(option|post_meta|user_meta)\(|set_transient\(|wp_(insert|update|delete)_post\(|wp_remote_/', $source ) ), array( 1, 0 ) );
$loaded = static function ( $file ) { return 1 === preg_match( "#class-wpcpm-mentor-impact-view\\.php';\\nrequire_once [^\\n]*'includes/modules/class-wpcpm-mentor-activity-view\\.php';\\n#", (string) file_get_contents( WPCPM_PLUGIN_DIR . $file ) ); };
ck( 'wired in: the loader and uninstall.php require it, and the plugin starts it', array( $loaded( 'wpcredits-program-manager.php' ), $loaded( 'uninstall.php' ), substr_count( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'wpcredits-program-manager.php' ), "\tWPCPM_Mentor_Activity_View::init();\n" ) ), array( true, true, 1 ) );
ck( 'no word of a score, a rank or a top mentor', preg_match( '/__\( \'[^\']*\b(score|rank|ranking|top mentors?|best|most active)\b/i', $source ), 0 );

// ------------------------------------------------------------------ who
seven();
ck( 'an account that is no Administrator gets nothing', array( view( array(), 31 ), view( array(), 0 ) ), array( '', '' ) );
$GLOBALS['settings']['people_on_site'] = 0;
ck( 'and nobody does while the site does not keep the record', array( View::shown(), view() ), array( false, '' ) );
seven();

// ------------------------------------------------------------------ the head and the rows
$page = view( array(), 7, array( 'page_name' => '<h1>Administrator Dashboard</h1>', 'messages' => static function () { echo '<p>saved</p>'; } ) );
ck( 'the head: the page\'s name, Mentor activity, and the active mentors with how many were seen lately, then the outcomes', false !== strpos( plain( $page ), 'Administrator Dashboard Mentor activity 6 active mentors, 2 seen in the last 30 days. saved' ), true );
ck( 'an active mentor a row, by name, one with no name by their key and one with no account too', col( $page ), array( 'Ben Example', 'Cleo Example', 'Dan Example', 'Élise Example', 'Gil Example', 'recEXAMPLEMENT007' ) );
ck( 'a row: students now, last visit, the period\'s calls, sessions and notes, the hours, the state', rows( $page )[0], array( 'Ben Example', '3', '2 January 2027', '2', '1', '1', '12.5 hours', 'Active' ) );
ck( 'no answer reads "Not answered", and an answer of none is "0 hours"', array( rows( $page )[3], rows( $page )[2] ), array( array( 'Élise Example', '1', '20 October 2026 last sign-in', '0', '0', '0', 'Not answered', 'Active' ), array( 'Dan Example', '0', 'Not on record', '0', '0', '0', '0 hours', 'Active' ) ) );
ck( 'a mentor with no account has no visit, no call and no note to count, which their row says and not with zeros', rows( $page )[1], array( 'Cleo Example', '0', 'No account', '', '', '', 'Not asked', 'Active' ) );
ck( 'an Administrator who mentors is named as one', array( rows( $page )[4][0], substr_count( implode( '', array_column( rows( $page ), 0 ) ), 'Administrator' ) ), array( 'Gil Example Administrator', 1 ) );
ck( 'the name opens the mentor\'s card in All mentors, the row\'s one link', array( substr_count( $page, 'wpcpm_view=mentors&amp;wpcpm_mentor=recEXAMPLEMENT001"' ), substr_count( strstr( strstr( without_areas( $page ), '<tbody' ), '</tr>', true ), '<a ' ) ), array( 1, 1 ) );
ck( 'over the list, how many mentors and what the period\'s columns count', false !== strpos( plain( $page ), '6 mentors' ) && false !== strpos( plain( $page ), 'Calls, group sessions, notes and hours: December 2026.' ), true );
ck( 'each report is read once a drawing', array( $GLOBALS['asked'], count( array_keys( $GLOBALS['queries'], 'wpcpm_mentor_rec', true ) ) >= 1 ), array( 1, true ) );

// ------------------------------------------------------------------ the period
ck( 'the choices of the period: the months that ended, the quarters and the semesters, the month just ended chosen', array( preg_match( '#<select[^>]* name="wpcpm_activity_period"[^>]*>(.*?)</select>#s', $page, $m ), substr_count( $m[1], '<option' ), preg_match_all( '#<optgroup label="([^"]*)"#', $m[1], $g ), $g[1], preg_match( '#<option value="([^"]*)" selected#', $m[1], $o ), $o[1] ), array( 1, 12 + 4 + 4, 3, array( 'Months', 'Quarters', 'Semesters' ), 1, '2026-12' ) );
$quarter = view( array( 'wpcpm_activity_period' => '2026-Q4' ) );
ck( 'a quarter adds up its months, and says how many of them were answered', array( rows( $quarter )[0], rows( $quarter )[3] ), array( array( 'Ben Example', '3', '2 January 2027', '2', '1', '1', '16.5 hours 2 of 3 months', 'Active' ), array( 'Élise Example', '1', '20 October 2026 last sign-in', '0', '1', '0', '6 hours 1 of 3 months', 'Active' ) ) );
$half = view( array( 'wpcpm_activity_period' => '2026-H2' ) );
ck( 'a semester too', rows( $half )[0][6], '17.5 hours 3 of 6 months' );
ck( 'a period that is none, one to come and one long past are the month just ended', array_map( static function ( $asked ) { return rows( view( array( 'wpcpm_activity_period' => $asked ) ) )[0][6]; }, array( 'x', '2027-02', '2020-01', array( '2026-11' ) ) ), array_fill( 0, 4, '12.5 hours' ) );
$GLOBALS['now'] = at( '2027-02-10 10:00' );
$so_far         = view( array( 'wpcpm_activity_period' => '2027-Q1' ) );
ck( 'a call at 23:30 on 31 December is of December and one at 00:30 on 1 January of January, site time; a quarter not over is counted so far', array( rows( view( array( 'wpcpm_activity_period' => '2026-12' ) ) )[0][3], rows( view( array( 'wpcpm_activity_period' => '2027-01' ) ) )[0][3], false !== strpos( plain( $so_far ), 'notes and hours: January to March 2027, so far.' ), rows( $so_far )[0][3], rows( $so_far )[0][6] ), array( '2', '1', true, '1', 'Not answered' ) );
seven();

// ------------------------------------------------------------------ the filter and the fields
ck( 'the filter counts every mentor of each choice, Active first', filters( $page ), array( 'Active 6*', 'Inactive 1', 'Administrators 1', 'All 7' ) );
ck( 'each choice', array_map( static function ( $show ) { return count( rows( view( array( 'wpcpm_activity_show' => $show ) ) ) ); }, array( 'active', 'inactive', 'administrators', 'all', 'nope' ) ), array( 6, 1, 1, 7, 6 ) );
ck( 'an inactive mentor\'s row', rows( view( array( 'wpcpm_activity_show' => 'inactive' ) ) )[0], array( 'Fay Example', '0', 'Not on record', '0', '0', '0', '3 hours', 'Inactive' ) );
$names = static function ( array $get ) { return col( view( $get ) ); };
ck( 'found by a name without its accent, an address, a username and a record\'s key', array( $names( array( 'wpcpm_activity_find' => 'elise' ) ), $names( array( 'wpcpm_activity_find' => 'mentor33@example.org' ) ), $names( array( 'wpcpm_activity_find' => 'person31' ) ), $names( array( 'wpcpm_activity_find' => 'recEXAMPLEMENT005' ) ), $names( array( 'wpcpm_activity_find' => 'RECEXAMPLEMENT005' ) ) ), array( array( 'Élise Example' ), array( 'Dan Example' ), array( 'Ben Example' ), array( 'Cleo Example' ), array() ) );
ck( 'those with and with no current student', array( $names( array( 'wpcpm_activity_students' => 'with' ) ), count( $names( array( 'wpcpm_activity_students' => 'without' ) ) ) ), array( array( 'Ben Example', 'Élise Example' ), 4 ) );
ck( 'those who answered for the period, those who were asked and did not, and those nobody asked', array( $names( array( 'wpcpm_activity_hours' => 'yes' ) ), $names( array( 'wpcpm_activity_hours' => 'no' ) ), $names( array( 'wpcpm_activity_hours' => 'no', 'wpcpm_activity_period' => '2026-Q4' ) ), $names( array( 'wpcpm_activity_hours' => 'unasked' ) ) ), array( array( 'Ben Example', 'Dan Example', 'Gil Example' ), array( 'Élise Example', 'recEXAMPLEMENT007' ), array( 'recEXAMPLEMENT007' ), array( 'Cleo Example' ) ) );
ck( 'the three choices in words', 1 === preg_match( '#<select[^>]* name="wpcpm_activity_hours"[^>]*>(.*?)</select>#s', $page, $m ) ? plain( $m[1] ) : '', 'All Answered Not answered Not asked' );
ck( 'what there is to follow up, by the engagement\'s own rules', array( $names( array( 'wpcpm_activity_follow' => 'quiet' ) ), $names( array( 'wpcpm_activity_follow' => 'never' ) ), $names( array( 'wpcpm_activity_follow' => 'no-hours' ) ), count( $names( array( 'wpcpm_activity_follow' => 'nope' ) ) ) ), array( array( 'Élise Example' ), array( 'Dan Example', 'recEXAMPLEMENT007' ), array( 'Élise Example' ), 6 ) );
$narrow = view( array( 'wpcpm_activity_find' => 'Example', 'wpcpm_activity_students' => 'with', 'wpcpm_activity_period' => '2026-11', 'wpcpm_activity_sort' => 'now', 'wpcpm_activity_dir' => 'desc' ) );
ck( 'five fields in view in one form that gets, with one button, each holding what was asked', array( substr_count( $narrow, '<form method="get" role="search">' ), preg_match_all( '#<(?:select|input type="search")[^>]* name="(wpcpm_activity_[a-z]+)"#', $narrow, $m ), $m[1], substr_count( $narrow, '<option value="with" selected' ), substr_count( $narrow, '<option value="2026-11" selected' ) ), array( 1, 6, array( 'wpcpm_activity_find', 'wpcpm_activity_period', 'wpcpm_activity_students', 'wpcpm_activity_hours', 'wpcpm_activity_follow', 'wpcpm_activity_sort' ), 1, 1 ) );
ck( 'the filter\'s counts are changed by no field, and its links keep the fields and the sort', array( filters( $narrow ), preg_match( '#href="([^"]*wpcpm_activity_show=inactive[^"]*)"#', $narrow, $m ), false !== strpos( $m[1], 'wpcpm_activity_find=Example' ) && false !== strpos( $m[1], 'wpcpm_activity_period=2026-11' ) && false !== strpos( $m[1], 'wpcpm_activity_students=with' ) && false !== strpos( $m[1], 'wpcpm_activity_sort=now' ) ), array( array( 'Active 6*', 'Inactive 1', 'Administrators 1', 'All 7' ), 1, true ) );
ck( 'what narrows the list is named with a way to take it off; the period, which there always is, is not', array( false !== strpos( plain( $narrow ), 'With current students' ), substr_count( $narrow, 'wpcpm-ui-chosen__' ) > 0, 1 === preg_match( '#wpcpm-ui-chosen.*November 2026.*wpcpm-ui-list-head#s', without_areas( $narrow ) ) ), array( true, true, false ) );
ck( 'a search that finds nobody says so, with no table and no file', array( false !== strpos( plain( view( array( 'wpcpm_activity_find' => 'nobody' ) ) ), 'No mentor matches.' ), strpos( without_areas( view( array( 'wpcpm_activity_find' => 'nobody' ) ) ), '<table' ), strpos( view( array( 'wpcpm_activity_find' => 'nobody' ) ), 'wpcpm_mentor_activity_csv' ) ), array( true, false, false ) );
ck( 'and it says where it looked, with the way to All when All holds one', array( false !== strpos( plain( view( array( 'wpcpm_activity_find' => 'nobody' ) ) ), 'No mentor matches. Searched for "nobody" under Active. None under All either.' ), 1 === preg_match( '#Searched for "Example" under Administrators, with Students: With current students\. Show \d+ under All#', plain( view( array( 'wpcpm_activity_show' => 'administrators', 'wpcpm_activity_find' => 'Example', 'wpcpm_activity_students' => 'with' ) ) ) ) ), array( true, true ) );
ck( 'what was typed is text', strpos( view( array( 'wpcpm_activity_find' => '"><script>x' ) ), '<script' ), false );

// ------------------------------------------------------------------ the order
$sorted = static function ( $by, $dir ) { return col( view( array( 'wpcpm_activity_sort' => $by, 'wpcpm_activity_dir' => $dir ) ) ); };
ck( 'by name both ways', array( $sorted( 'mentor', 'asc' )[0], $sorted( 'mentor', 'desc' )[0] ), array( 'Ben Example', 'recEXAMPLEMENT007' ) );
ck( 'by the current students, and by the last visit, those with none on record last both ways', array( $sorted( 'now', 'desc' ), $sorted( 'visit', 'desc' ), array_slice( $sorted( 'visit', 'asc' ), 0, 3 ) ), array( array( 'Ben Example', 'Élise Example', 'Cleo Example', 'Dan Example', 'Gil Example', 'recEXAMPLEMENT007' ), array( 'Gil Example', 'Ben Example', 'Élise Example', 'Cleo Example', 'Dan Example', 'recEXAMPLEMENT007' ), array( 'Élise Example', 'Ben Example', 'Gil Example' ) ) );
ck( 'nothing sorts by the hours: no heading links it, and an address that asks it gets the names', array( $sorted( 'hours', 'desc' ), strpos( $page, 'wpcpm_activity_sort=hours' ), preg_match( '#name="wpcpm_activity_sort".*?</select>#s', $page, $m ), strpos( $m[0], 'ours' ) ), array( $sorted( 'mentor', 'desc' ), false, 1, false ) );

// ------------------------------------------------------------------ many mentors
/** A list of as many mentors, and what drawing it asked of the database. */
function many( $n, array $get = array() ) {
	seven();
	for ( $i = 1; $i <= $n; ++$i ) { person( 100 + $i, sprintf( 'Mentor %02d Example', $i ), array( 'given' => array( '2026-12' => array( 1, array( 'Core' ) ) ) ) ); }
	$GLOBALS['queries'] = $GLOBALS['primed'] = array();
	$html = view( $get );
	return array( $html, count( $GLOBALS['queries'] ), count( $GLOBALS['primed'] ) );
}
$few  = many( 3 );
$lots = many( 30 );
ck( 'thirty more mentors ask the database nothing more than three', array_slice( $lots, 1 ), array_slice( $few, 1 ) );
ck( 'twenty rows a page, and the rest on the next', array( count( rows( $lots[0] ) ), false !== strpos( plain( $lots[0] ), '36 mentors' ), count( rows( many( 30, array( 'wpcpm_activity_page' => '2' ) )[0] ) ) ), array( 20, true, 16 ) );
ck( 'the paging keeps the choices', 1 === preg_match( '#href="[^"]*wpcpm_activity_period=2026-Q4[^"]*wpcpm_activity_page=2#', many( 30, array( 'wpcpm_activity_period' => '2026-Q4' ) )[0] ), true );

// ------------------------------------------------------------------ the figures and the file
seven();
$figures = (string) strstr( $page, 'id="wpcpm-mentor-engagement"' );
ck( 'the figures about everybody are the page\'s last card, folded, by the old card\'s name and at its anchor: six tiles and the Administrators apart', array( false !== strpos( $figures, '>Mentor engagement</h3>' ), substr_count( $figures, 'class="wpcpm-programs__tile"' ), strpos( $figures, '<details' ) !== false, strpos( $figures, '<details open' ), false !== strpos( plain( $figures ), 'Administrators who also mentor are counted apart: 1.' ), strpos( $figures, '<table' ) ), array( true, 6, true, false, true, false ) );
$file = cells( array( 'wpcpm_activity_show' => 'all', 'wpcpm_activity_period' => '2026-Q4' ) );
ck( 'the file\'s headings', $file[0], array( 'Mentor', 'State', 'Administrator', 'Period', 'Hours given', 'Areas of the hours given', 'Calls', 'Calls with a note', 'Group sessions', 'Notes', 'Current students', 'Students before', 'Last visit', 'Last sign-in', 'Schedule', 'Calls to come', 'Group sessions to come', 'Last note' ) );
ck( 'a row of the file says what the list leaves out', $file[1], array( 'Ben Example', 'Active', 'No', 'October to December 2026', '16.5', 'Core, Polyglots', '2', '1', '1', '1', '3', '6', '2027-01-02', '2026-12-30', 'Weekly hours, meeting link', '1', '1', '2027-01-01' ) );
ck( 'the line under the list names what the file adds, the areas as the file\'s own column does', false !== strpos( plain( $page ), 'The file also holds the areas of the hours given, and each mentor\'s schedule, last sign-in, students before, last note, calls with a note, and the calls and group sessions to come.' ), true );
ck( 'one with no account leaves empty what is not known, and says "Not asked"', $file[2], array( 'Cleo Example', 'Active', '', 'October to December 2026', 'Not asked', '', '', '', '', '', '0', '', '', '', '', '', '', '' ) );
ck( 'every mentor of the choice, and no address', array( count( $file ), strpos( wp_json_encode( $file ), '@' ) ), array( 8, false ) );
many( 30 );
ck( 'every page of it, in its order', array( count( cells() ), cells( array( 'wpcpm_activity_sort' => 'mentor', 'wpcpm_activity_dir' => 'desc' ) )[1][0] ), array( 37, 'recEXAMPLEMENT007' ) );
$fetch = static function ( $uid, $nonce ) {
	request( $uid );
	$_REQUEST['_wpnonce'] = 'mine' === $nonce ? wp_create_nonce( 'wpcpm_mentor_activity_csv' ) : $nonce;
	try { View::handle_csv(); } catch ( Died $died ) { return $died->getCode() . ' ' . $died->getMessage(); }
	return 'sent';
};
ck( 'the file is refused with a wrong nonce, and to an account that is no Administrator', array( $fetch( 7, 'nope' ), $fetch( 31, 'mine' ) ), array( '403 The link has expired.', '403 You do not have permission to manage the program.' ) );
ck( 'its form holds the choices and a nonce', array( preg_match( '#<form method="get" action="https://example.test/wp-admin/admin-post.php">(.*?)</form>#s', $narrow, $m ), false !== strpos( $m[1], 'name="action" value="wpcpm_mentor_activity_csv"' ), false !== strpos( $m[1], 'name="wpcpm_activity_period" value="2026-11"' ), false !== strpos( $m[1], 'name="wpcpm_activity_students" value="with"' ), false !== strpos( $m[1], 'name="_wpnonce"' ) ), array( 1, true, true, true, true ) );

// ------------------------------------------------------------------ not asked
/** Each name with its hours, on the page and in the file, which say the same. */
function said( $period, array $get = array() ) {
	$get  += array( 'wpcpm_activity_period' => $period, 'wpcpm_activity_show' => 'all' );
	$page  = view( $get );
	$file  = array_slice( cells( $get ), 1 );
	$words = array_combine( col( $page ), col( $page, 6 ) );
	$same  = array_map( static function ( $cell ) { return is_numeric( $cell ) ? $cell . ( 1 === (int) $cell ? ' hour' : ' hours' ) : $cell; }, array_column( $file, 4, 0 ) );
	return array_map( static function ( $on_page, $in_file ) { return 0 === strpos( $on_page, $in_file ) ? $on_page : $on_page . ' / ' . $in_file; }, $words, $same ) === array_values( $words ) ? $words : array( 'page' => $words, 'file' => $same );
}
/** Four mentors: one who answered, one who did not, one who started in January and one with no account. */
function four( $asks = 1 ) {
	fresh();
	$GLOBALS['settings']['mentor_hours_ask'] = $asks;
	$GLOBALS['engaged']  = array( 'accounts' => array(), 'notes' => array(), 'calls' => array(), 'no_account' => 0 );
	$GLOBALS['students'] = array();
	$GLOBALS['users'][7] = new WP_User( 7, 'Ivy Example', array( 'administrator' ) );
	return array( person( 31, 'Ada Example', $asks ? array( 'given' => array( '2026-12' => array( 3, array( 'Core' ) ) ) ) : array() ), person( 32, 'Ben Example' ), person( 33, 'Cam Example', array( 'since' => at( '2027-01-02 09:00' ) ) ), person( 0, 'Dee Example' ) );
}
four( 0 );
ck( 'on a site that never asked, nobody was asked, and nobody is listed as not answering', array( said( '2026-12' ), count( rows( view( array( 'wpcpm_activity_hours' => 'no' ) ) ) ) ), array( array_fill_keys( array( 'Ada Example', 'Ben Example', 'Cam Example', 'Dee Example' ), 'Not asked' ), 0 ) );
four();
ck( 'asked are the mentors with an account who had started, as many as the card says', array( said( '2026-12' ), substr( areas()[0], 0, 59 ) ), array( array( 'Ada Example' => '3 hours', 'Ben Example' => 'Not answered', 'Cam Example' => 'Not asked', 'Dee Example' => 'Not asked' ), 'Hours by area December 2026: 3 hours, from 1 of 2 mentors' ) );
ck( 'nobody was asked about a month before the first; and of a quarter the month asked about is the one that counts', array( array_unique( array_values( said( '2026-11' ) ) ), said( '2026-Q4' )['Ada Example'], said( '2026-Q4' )['Ben Example'] ), array( array( 'Not asked' ), '3 hours', 'Not answered' ) );
list( $ada, $ben, $cam ) = four();
asking( '2026-10' );
update_post_meta( $cam, '_wpcpm_mrec_since', (string) at( '2026-12-10 09:00' ) );
$GLOBALS['pmeta'][ $cam ]['_wpcpm_mrec_given'] = $GLOBALS['pmeta'][ $ada ]['_wpcpm_mrec_given'];
ck( 'one who started in the last month of a quarter and answered it answered all they were asked', array( said( '2026-Q4' )['Cam Example'], said( '2026-Q4' )['Ada Example'] ), array( '3 hours', '3 hours 1 of 3 months' ) );
$GLOBALS['now'] = at( '2027-02-01 00:20' );
WPCPM_Mentor_Hours::follow();
update_post_meta( $ben, '_wpcpm_mrec_state', 'inactive' );
ck( 'one who left after the month was asked about still did not answer it, and is not asked about the next', array( said( '2026-12' )['Ben Example'], said( '2027-01' )['Ben Example'] ), array( 'Not answered', 'Not asked' ) );
erase( $ada );
ck( 'one whose record is erased since is not said to have kept silent', said( '2026-12' )['Erased'], 'Not asked' );

/** The same four, asked about December in January, and then January's question over it. */
function asked_in_january() {
	$posts = four();
	ask( true, '2027-01-04 10:00' );
	ask( true, '2027-02-01 00:20' );
	return $posts;
}
/** Of December, how many answered and how many were asked: as the card says it, and as the list's rows add up. */
function both_counts() {
	$card = areas( array( 'wpcpm_activity_period' => '2026-12' ) );
	$none = preg_match( '/None of (\d+) mentor/', $card[1][0] ?? '', $m ) ? array( 0, (int) $m[1] ) : array();
	$some = preg_match( '/from (\d+) of (\d+) mentor/', $card[0], $m ) ? array( (int) $m[1], (int) $m[2] ) : array();
	$said = said( '2026-12' );
	return array( 'card' => $none + $some, 'list' => array( count( array_diff( $said, array( 'Not asked', 'Not answered' ) ) ), count( array_diff( $said, array( 'Not asked' ) ) ) ) );
}
list( $ada, $ben ) = asked_in_january();
ck( 'the card and the list count the same people', both_counts(), array( 'card' => array( 1, 2 ), 'list' => array( 1, 2 ) ) );
wp_update_post( array( 'ID' => $ben, 'post_status' => WPCPM_People_Keys::STATUS_REMOVED ) );
ck( 'also when one\'s record is removed since', both_counts(), array( 'card' => array( 1, 1 ), 'list' => array( 1, 1 ) ) );
list( $ada, $ben ) = asked_in_january();
erase( $ada );
ck( 'also when one\'s is erased', both_counts(), array( 'card' => array( 0, 1 ), 'list' => array( 0, 1 ) ) );

// ------------------------------------------------------------------ nobody
fresh();
$GLOBALS['engaged']  = array( 'accounts' => array(), 'notes' => array(), 'calls' => array(), 'no_account' => 0 );
$GLOBALS['students'] = array();
$GLOBALS['users'][7] = new WP_User( 7, 'Ivy Example', array( 'administrator' ) );
ck( 'a record with nobody on it draws the page and says so', array( false !== strpos( plain( view() ), '0 active mentors, 0 seen in the last 30 days.' ), false !== strpos( plain( view() ), 'No mentor matches.' ) ), array( true, true ) );

// ------------------------------------------------------------------ hours by area
/** The card as its head's words, its sentences and its rows. */
function areas( array $get = array() ) {
	$card = area_card( view( $get ) );
	preg_match_all( '#<p[^>]*>(.*?)</p>#s', $card, $p );
	return array( preg_match( '#<summary.*?</summary>#s', $card, $m ) ? plain( $m[0] ) : '', array_map( 'plain', $p[1] ), rows( $card ) );
}
seven();
$shared = 'Of every mentor, whatever is chosen above but the period. Hours that name two or three areas are shared equally between them.';
$few    = ' Fewer than five mentors: too small to publish';
ck( 'its head says the period, the hours, and how many answered of how many were asked; a small area is marked', areas(), array( 'Hours by area December 2026: 16 hours, from 4 of 6 mentors', array( $shared ), array( array( 'Core' . $few, '6.8', '2' ), array( 'Polyglots' . $few, '6.2', '1' ), array( 'Community' . $few, '3', '1' ) ) ) );
ck( 'the fields and the filter change the list and not the card', areas( array( 'wpcpm_activity_show' => 'inactive', 'wpcpm_activity_find' => 'nobody', 'wpcpm_activity_hours' => 'no' ) ), areas() );
ck( 'over a semester, hours with no area stand last, under "No area given"', areas( array( 'wpcpm_activity_period' => '2026-H2' ) ), array( 'Hours by area July to December 2026: 27 hours, from 5 of 6 mentors', array( $shared ), array( array( 'Core' . $few, '10.8', '2' ), array( 'Polyglots' . $few, '6.2', '1' ), array( 'Training' . $few, '6', '1' ), array( 'Community' . $few, '3', '1' ), array( 'No area given' . $few, '1', '1' ) ) ) );
ck( 'a period nobody answered says so, with no figure and no table', areas( array( 'wpcpm_activity_period' => '2026-10' ) ), array( 'Hours by area October 2026: nobody has answered', array( 'None of 5 mentors gave their hours for October 2026.' ), array() ) );
unset( $GLOBALS['opts']['wpcpm_mentor_hours_asked'] );
asking( '2026-11' );
ck( 'a period with a month nobody was asked about names the months that count', array_slice( areas( array( 'wpcpm_activity_period' => '2026-Q4' ) ), 0, 2 ), array( 'Hours by area October to December 2026: 26 hours, from 5 of 6 mentors', array( 'Months mentors were asked about: November 2026, December 2026.', $shared ) ) );
ck( 'a period before the first month asked about says that nobody was asked, and which month is the first', array( areas( array( 'wpcpm_activity_period' => '2026-10' ) ), areas( array( 'wpcpm_activity_period' => '2026-Q2' ) ) ), array( array( 'Hours by area October 2026: nobody was asked', array( 'Mentors were not asked for their hours for October 2026. The first month asked about is November 2026.' ), array() ), array( 'Hours by area April to June 2026: nobody was asked', array( 'Mentors were not asked for their hours for April to June 2026. The first month asked about is November 2026.' ), array() ) ) );
$GLOBALS['opts']['wpcpm_mentor_hours_asked']['on'] = array( array( '2026-01', '2026-09' ), array( '2026-11', '' ) );
ck( 'so does a month the question was off for', areas( array( 'wpcpm_activity_period' => '2026-10' ) ), array( 'Hours by area October 2026: nobody was asked', array( 'Mentors were not asked for their hours for October 2026.' ), array() ) );
$GLOBALS['opts']['wpcpm_mentor_hours_asked']['on'] = array( array( '2026-01', '2026-10' ) );
$GLOBALS['settings']['mentor_hours_ask']           = 0;
ck( 'a month that was asked about and that nobody answered still says so when the question is off now', areas( array( 'wpcpm_activity_period' => '2026-10' ) ), array( 'Hours by area October 2026: nobody has answered', array( 'None of 5 mentors gave their hours for October 2026.', 'Mentors are not asked for their hours now. Open Mentors on the program' ), array() ) );
fresh();
$GLOBALS['engaged']  = array( 'accounts' => array(), 'notes' => array(), 'calls' => array(), 'no_account' => 0 );
$GLOBALS['students'] = array();
$GLOBALS['users'][7] = new WP_User( 7, 'Ivy Example', array( 'administrator' ) );
person( 41, 'Ann Example', array( 'given' => array( '2026-12' => array( 0, array( 'Core' ) ) ) ) );
ck( 'an answer of no hours is an answer: 0 hours, and no area', areas(), array( 'Hours by area December 2026: 0 hours, from 1 of 1 mentor', array( 'Whoever answered gave no hours in December 2026.' ), array() ) );
for ( $i = 42; $i < 47; ++$i ) { person( $i, 'Mentor' . $i . ' Example', array( 'given' => array( '2026-12' => array( 2, array( 'Core' ) ) ) ) ); }
ck( 'an area of five mentors is not marked', areas()[2], array( array( 'Core', '10', '5' ) ) );
$GLOBALS['settings']['mentor_hours_ask'] = 0;
ck( 'while mentors are not asked it says so, with the way to the setting; what they gave stays', array( areas()[0], areas()[1], areas( array( 'wpcpm_activity_period' => '2026-10' ) ), false !== strpos( area_card( view() ), '<a href="https://example.test/settings/#mentors-on-program">' ) ), array( 'Hours by area December 2026: 10 hours, from 6 of 6 mentors', array( $shared, 'Mentors are not asked for their hours now. Open Mentors on the program' ), array( 'Hours by area Mentors are not asked for their hours', array( 'Mentors are not asked for their hours now. Open Mentors on the program' ), array() ), true ) );
// Core: one mentor in November, five in December. Training: five in November. No area: one in October, five in December.
fresh();
asking( '2026-10' );
$GLOBALS['engaged']  = array( 'accounts' => array(), 'notes' => array(), 'calls' => array(), 'no_account' => 0 );
$GLOBALS['students'] = array();
$GLOBALS['users'][7] = new WP_User( 7, 'Ivy Example', array( 'administrator' ) );
person( 41, 'Ann Example', array( 'given' => array( '2026-11' => array( 17.5, array( 'Core' ) ), '2026-10' => array( 4, array() ) ) ) );
for ( $i = 42; $i < 47; ++$i ) { person( $i, 'Mentor' . $i . ' Example', array( 'given' => array( '2026-12' => array( 2, array( 'Core' ) ), '2026-11' => array( 1, array( 'Training' ) ) ) ) ); }
for ( $i = 47; $i < 52; ++$i ) { person( $i, 'Mentor' . $i . ' Example', array( 'given' => array( '2026-12' => array( 1, array() ) ) ) ); }
$month = ' Fewer than five mentors in one of the months: too small to publish';
ck( 'over a quarter, an area or the hours with none that had fewer than five mentors in one of its months are marked, as the other months would give that one away', areas( array( 'wpcpm_activity_period' => '2026-Q4' ) )[2], array( array( 'Core' . $month, '27.5', '6' ), array( 'Training', '5', '5' ), array( 'No area given' . $month, '9', '6' ) ) );
ck( 'that month by itself has fewer than five, and December has not', array( areas( array( 'wpcpm_activity_period' => '2026-11' ) )[2], areas()[2] ), array( array( array( 'Core' . $few, '17.5', '1' ), array( 'Training', '5', '5' ) ), array( array( 'Core', '10', '5' ), array( 'No area given', '5', '5' ) ) ) );
$marked = view( array( 'wpcpm_activity_period' => '2026-Q4' ) );

// ------------------------------------------------------------------ layout cases
seven();
person( 41, 'Maximiliana Extraordinarily-Longlastname Example', array( 'students' => 12, 'given' => array( '2026-12' => array( 200, array( 'Core' ) ), '2026-10' => array( 199.5, array( 'Core' ) ) ), 'of' => array( 'last_visit' => at( '2026-09-28 09:00' ) ) ) );
$layout = array(
	'the month just ended, every mentor' => view( array( 'wpcpm_activity_show' => 'all' ) ),
	'a quarter, narrowed'                => view( array( 'wpcpm_activity_period' => '2026-Q4', 'wpcpm_activity_students' => 'with', 'wpcpm_activity_find' => 'Example' ) ),
	'a quarter with a small month'       => $marked,
	'nobody answered'                    => view( array( 'wpcpm_activity_period' => '2026-10' ) ),
	'nobody matches'                     => view( array( 'wpcpm_activity_find' => 'nobody' ) ),
	'two pages'                          => many( 30 )[0],
);
ck( 'every id once in each', array_map( static function ( $html ) { preg_match_all( '# id="([^"]*)"#', $html, $m ); return array_values( array_diff_assoc( $m[1], array_unique( $m[1] ) ) ); }, array_values( $layout ) ), array_fill( 0, count( $layout ), array() ) );
if ( function_exists( 'wpcpm_layout_keep' ) ) {
	foreach ( $layout as $name => $html ) {
		wpcpm_layout_keep( 'Mentor activity view: ' . $name, str_replace( '<details class="wpcpm-ui-fold', '<details open class="wpcpm-ui-fold', $html ), 'administrator/mentors' );
	}
}

foreach ( array( 'includes/modules/class-wpcpm-mentor-activity-view.php', 'bin/test-mentor-activity-view.php' ) as $file ) {
	ck( 'no em or en dash in ' . $file, preg_match( '/\x{2013}|\x{2014}/u', (string) file_get_contents( WPCPM_PLUGIN_DIR . $file ) ), 0 );
}

finish();
