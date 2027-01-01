<?php
/**
 * The Agreements view of the Administrator Dashboard (1.123.139): what the wp-admin Institutions screen's Agreements tab
 * held. Four lists of schools, one school's agreement with the press that revokes or reinstates it, the template, the file.
 *
 * - **Which school is in which list** is the old tab's rule: Confirmed with no agreement in force; in force; revoked with
 *   nothing newer accepted or waiting; the two sides that disagree. A figure never counts a test school; a list shows it.
 * - **Each row names what to do next**, and its link leads to the one place where it is done.
 * - **A press** posts the handler's own fields, as before, and the way back to the school it was made on.
 * - **The read** is one for all the schools, whatever their number.
 *
 * Run: php bin/test-institution-agreements-view.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require __DIR__ . '/stubs/talks-world.php';
require_once __DIR__ . '/stubs/presence.php';
require_once __DIR__ . '/stubs/settings-link.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-admin-redirects.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-list-state.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-return.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-agreement-template.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-export.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-panel.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-talks-view.php';

if ( ! file_exists( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-agreements-view.php' ) ) {
	ck( 'the view is built', false, true );
	printf( "\n%d FAILED (%d checks)\n", $fails, $total );
	exit( 1 );
}

require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-agreements-view.php';

class_alias( 'WPCPM_Institution_Agreements_View', 'View' );
class_alias( 'WPCPM_Institution_Agreement', 'Agreement' );

/** The options table, as far as the agreements ask it for the names of their own rows. */
class Agreements_Wpdb {
	public $options = 'wp_options';
	public $asked   = 0;
	public function esc_like( $s ) { return $s; }
	public function prepare( $sql, ...$args ) { return $args[0]; }
	public function get_col( $like ) { ++$this->asked; $prefix = rtrim( (string) $like, '%' ); return array_values( array_filter( array_keys( $GLOBALS['opts'] ), static function ( $k ) use ( $prefix ) { return 0 === strpos( (string) $k, $prefix ); } ) ); }
}
class WPCPM_Institutions { const FLASH = 'institutions'; }
$GLOBALS['wpdb']  = new Agreements_Wpdb();
$GLOBALS['views'] = array( 'institution-agreements' );

const PUPIL = 'recEXA00000000009'; // Student, on file.
const GONE  = 'recEXA00000000010'; // Not Moving Forward, revoked.
const BACK  = 'recEXA00000000011'; // Confirmed, revoked: it can come back.
const WAIT  = 'recEXA00000000012'; // Confirmed, a signed copy waiting for review.
const TRY_  = 'recEXA00000000013'; // Confirmed, a test school.
const HALF  = 'recEXA00000000014'; // Confirmed, accepted on the site, and the list says nothing.
const NOTE  = 'The signatory was not allowed to sign for the school, as it told us itself.';

/** One agreement document. */
function document( $school, $state, $kind, $day, array $more = array() ) {
	$id = wp_insert_post( array( 'post_type' => Agreement::POST_TYPE, 'post_status' => Agreement::POST_STATUS, 'post_date' => $day . ' 09:00:00' ) );
	foreach ( array_merge( array( Agreement::META_INSTITUTION => $school, Agreement::META_STATE => $state, Agreement::META_KIND => $kind, Agreement::META_DECIDED_AT => $day ), $more ) as $key => $value ) {
		update_post_meta( $id, $key, $value );
	}
	return $id;
}

/** The world with a school in each state; the documents' IDs by school. */
function here() {
	fresh();
	$rows  = &$GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ]['rows'];
	$empty = WPCPM_Institutions_Index::empty_row()['agreement'];
	$pl    = array( 'country' => PL, 'country_name' => 'Polska' );
	$ro    = array( 'country' => RO, 'country_name' => 'România' );
	$rows[ PUPIL ] = row( PUPIL, 'Szkoła Studencka', 'Student', $pl + array( 'agreement' => array( 'status' => 'On file' ) + $empty ) );
	$rows[ GONE ]  = row( GONE, 'Example Gone College', 'Not Moving Forward', $ro );
	$rows[ BACK ]  = row( BACK, 'Example Back College', 'Confirmed', $ro );
	$rows[ WAIT ]  = row( WAIT, 'Example Waiting College', 'Confirmed', $pl );
	$rows[ TRY_ ]  = row( TRY_, 'Example Test College', 'Confirmed', $pl );
	$rows[ HALF ]  = row( HALF, 'Example Half College', 'Confirmed', $ro );
	unset( $rows );
	WPCPM_Institutions_Index::forget_cached();
	$GLOBALS['tests'] = array( TRY_ => 'Example Test College' );
	$ids = array( S => (int) array_key_first( $GLOBALS['posts'] ) );
	foreach ( $GLOBALS['posts'] as $id => $post ) { if ( S === get_post_meta( $id, Agreement::META_INSTITUTION, true ) ) { $ids[ S ] = $id; } }
	update_post_meta( $ids[ S ], Agreement::META_TEMPLATE_VERSION, '2025-11-04' );
	$ids[ PUPIL ] = document( PUPIL, Agreement::STATE_ACCEPTED, Agreement::KIND_LEGACY, '2026-02-03' );
	$ids[ GONE ]  = document( GONE, Agreement::STATE_REVOKED, Agreement::KIND_TEMPLATE, '2026-11-05', array( Agreement::META_NOTE => 'The school closed its course.' ) );
	$ids[ BACK ]  = document( BACK, Agreement::STATE_REVOKED, Agreement::KIND_TEMPLATE, '2026-12-01', array( Agreement::META_NOTE => NOTE ) );
	$ids[ WAIT ]  = document( WAIT, Agreement::STATE_SUBMITTED, Agreement::KIND_OWN, '2026-12-20' );
	$ids[ HALF ]  = document( HALF, Agreement::STATE_ACCEPTED, Agreement::KIND_OWN, '2026-12-10' );
	foreach ( array( PUPIL, GONE, BACK, WAIT, HALF ) as $school ) {
		Agreement::rebuild( $school, WPCPM_Institutions_Index::rebuild_block( WPCPM_Institutions_Index::row( $school ), Agreement::record_document( $school ) ) );
	}
	return $ids;
}
/** The view for one reader, as a request of its own. */
function page( array $get = array(), $uid = 7 ) {
	$GLOBALS['uid'] = (int) $uid;
	$_GET           = $get;
	WPCPM_Institution_Talks_View::forget();
	View::forget();
	WPCPM_UI::enter( 'administrator' );
	ob_start();
	View::render( array( 'page_name' => '<h1 class="wpcpm-head__eyebrow">Administrator Dashboard</h1>', 'messages' => static function () { echo '<!--messages-->'; } ) );
	$html = (string) ob_get_clean();
	WPCPM_UI::leave();
	$_GET = array();
	return $html;
}
/** The table's rows: the words of each cell, the row's name first. */
function rows_in( $html ) {
	$table = strstr( $html, '<caption' );
	$table = false !== $table ? (string) strstr( $table, '</table>', true ) : '';
	$out   = array();
	preg_match_all( '#<tr[^>]*>(.*?)</tr>#s', (string) strstr( $table, '<tbody' ), $m );
	foreach ( $m[1] as $row ) {
		preg_match_all( '#<t[hd][^>]*>(.*?)</t[hd]>#s', $row, $cells );
		$out[] = array_map( 'plain', $cells[1] );
	}
	return $out;
}
/** The list's rows as they are printed. */
function rows_in_html( $html ) { return implode( '', array_slice( explode( '<tbody', $html ), 1 ) ); }
function names_in( $html ) { return array_column( rows_in( $html ), 0 ); }
/** The filter's items: label => count. */
function chips( $html ) {
	$out = array();
	foreach ( array( 'None in force', 'In force', 'Revoked', 'Do not match' ) as $label ) {
		if ( preg_match( '#>\s*' . $label . '\s*(?:<[^>]*>\s*)*(\d+)#', $html, $m ) ) { $out[ $label ] = (int) $m[1]; }
	}
	return $out;
}
/** Where the row's own link leads, by its words. */
function link_of( $html, $name, $words ) {
	foreach ( explode( '<tr', $html ) as $row ) {
		if ( has( plain( '<tr' . $row ), $name ) && preg_match( '#<a [^>]*href="([^"]*)"[^>]*>(?:(?!</a>).)*' . preg_quote( $words, '#' ) . '#s', $row, $m ) ) { return html_entity_decode( $m[1], ENT_QUOTES ); }
	}
	return '';
}
/** Press the one form of a school's page that carries an action. */
function press( $html, $action, $method, array $edits = array(), $uid = 7 ) {
	$GLOBALS['uid'] = (int) $uid;
	foreach ( explode( '<form ', $html ) as $piece ) {
		if ( ! has( $piece, 'value="' . $action . '"' ) ) { continue; }
		$_POST = array_merge( as_drawn( '<form ' . strstr( $piece, '</form>', true ) . '</form>' ), $edits );
		try { call_user_func( array( 'WPCPM_Institution_Agreement', $method ) ); } catch ( Exception $e ) { $_POST = array(); return $e->getMessage(); }
	}
	$_POST = array();
	return 'no such form';
}

echo "=== The four lists ===\n";

here();
$html = page();
ck( 'it opens with the Confirmed schools that have no agreement in force, a test one marked, by name', names_in( $html ), array( 'Example Back College', 'Example Test College Test', 'Example Waiting College', 'جامعة الواحة الخضراء المتخيلة' ) );
ck( 'the filter counts the program\'s schools, never a test one', chips( $html ), array( 'None in force' => 3, 'In force' => 3, 'Revoked' => 2, 'Do not match' => 1 ) );
ck( 'the head says both in one line', has( plain( $html ), '3 agreements are in force. 3 Confirmed schools have none in force.' ), true );
ck( 'the line over the list says the test school apart, and what the list is for', array( has( plain( $html ), '3 schools and 1 test school' ), has( plain( $html ), 'None of these has an agreement in force. The button beside each school says what to do.' ) ), array( true, true ) );
ck( 'the outcome of a press has its place under the head', strpos( $html, '<!--messages-->' ) > strpos( $html, '</header>' ), true );
ck( 'each row: the school, its country, who looks after it, where its agreement stands and what to do', rows_in( $html ), array(
	array( 'Example Back College', 'România', 'Not assigned', 'Revoked', 'Record or reinstate Example Back College' ),
	array( 'Example Test College Test', 'Polska', 'Not assigned', 'Not started', 'Record the agreement Example Test College' ),
	array( 'Example Waiting College', 'Polska', 'Not assigned', 'Awaiting review', 'Review Example Waiting College' ),
	array( 'جامعة الواحة الخضراء المتخيلة', '日本', 'Not assigned', 'Not started', 'Record the agreement جامعة الواحة الخضراء المتخيلة' ),
) );
$tag_in = static function ( $page, $name ) { foreach ( explode( '<tr', $page ) as $row ) { if ( has( plain( '<tr' . $row ), $name ) && preg_match( '#<span class="wpcpm-status([^"]*)">([^<]*)</span>#', $row, $m ) ) { return array( trim( $m[1] ), $m[2] ); } } return null; };
ck( 'where it stands is a tag: amber waits for the program, red was refused or ended, grey has not begun', array( $tag_in( $html, 'Example Waiting College' ), $tag_in( $html, 'Example Back College' ), $tag_in( $html, 'Example Test College' ) ), array( array( 'wpcpm-status--amber', 'Awaiting review' ), array( 'wpcpm-status--red', 'Revoked' ), array( '', 'Not started' ) ) );
$tone_of = new ReflectionMethod( 'WPCPM_Institution_Agreements_View', 'state_tag' );
$tone_of->setAccessible( true );
ck( 'a returned one is red, a template that was only generated grey', array( $tone_of->invoke( null, array( 'summary' => array( 'state' => Agreement::SUMMARY_RETURNED ) ) ), $tone_of->invoke( null, array( 'summary' => array( 'state' => Agreement::SUMMARY_GENERATED ) ) ) ), array( '<span class="wpcpm-status wpcpm-status--red">Returned</span>', '<span class="wpcpm-status">Template generated</span>' ) );
ck( 'in the list of agreements in force the column says how each came to be, in plain words: every one of them is in force', preg_match( '#wpcpm-status#', rows_in_html( page( array( 'wpcpm_agreements_show' => 'force' ) ) ) ), 0 );
ck( 'what to do leads to the one place it is done: the school\'s own Agreement page, the Overview\'s review, its page here', array(
	link_of( $html, 'Example Test College', 'Record the agreement' ),
	link_of( $html, 'Example Waiting College', 'Review' ),
	link_of( $html, 'Example Back College', 'Record or reinstate' ),
), array(
	WPCPM_Institutions_Dashboard::card_url( 'agreement', TRY_, WPCPM_Institution_Panel::RECORD_ANCHOR ),
	'https://example.test/administrator-dashboard/#wpcpm-agreements',
	'https://example.test/administrator-dashboard/?wpcpm_view=institution-agreements&wpcpm_institution=' . BACK,
) );

ck( 'the column of links has no heading, as in every table of the dashboard', has( $html, 'What to do' ), false );

$force = page( array( 'wpcpm_agreements_show' => 'force' ) );
ck( 'in force: accepted on the site and recorded on file alike, whatever the stage', rows_in( $force ), array(
	array( 'Example Half College', 'România', '10 December 2026', 'Accepted on the site', 'Not recorded', 'Revoke Example Half College' ),
	array( 'Szkoła Studencka', 'Polska', '3 February 2026', 'Recorded on file', 'Not recorded', 'Revoke Szkoła Studencka' ),
	array( 'Wyższa Szkoła Górnołąćka', 'Polska', '1 October 2026', 'Accepted on the site', '2025-11-04', 'Revoke Wyższa Szkoła Górnołąćka' ),
) );
$gone = page( array( 'wpcpm_agreements_show' => 'revoked' ) );
ck( 'revoked: the day, the note, and Reinstate only where the school\'s stage allows it, else why not', rows_in( $gone ), array(
	array( 'Example Back College', 'România', '1 December 2026', NOTE, 'Record or reinstate Example Back College' ),
	array( 'Example Gone College', 'România', '5 November 2026', 'The school closed its course. At the stage "Not Moving Forward". Reinstate after it moves to an active stage on its Partnership card.', '' ),
) );
$differ = page( array( 'wpcpm_agreements_show' => 'differ' ) );
ck( 'do not match: both sides, in words', rows_in( $differ ), array( array( 'Example Half College', 'România', 'Accepted', '(empty)' ) ) );
ck( 'and that the school is locked until they agree', has( plain( $differ ), 'locked until' ), true );
$kept = $GLOBALS['opts'][ Agreement::option_name( HALF ) ];
unset( $GLOBALS['opts'][ Agreement::option_name( HALF ) ], $GLOBALS['opts'][ Agreement::option_name( PUPIL ) ] );
$lost = page( array( 'wpcpm_agreements_show' => 'differ' ) );
ck( 'a Confirmed school whose accepted agreement the site\'s list never took is locked, so it is in this list and still in force; at another stage nobody waits', array( rows_in( $lost ), chips( $lost ) ), array( array( array( 'Example Half College', 'România', 'Accepted', '(empty)' ) ), array( 'None in force' => 3, 'In force' => 3, 'Revoked' => 2, 'Do not match' => 1 ) ) );
$GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ]['rows'][ HALF ]['agreement']['status'] = 'Accepted';
WPCPM_Institutions_Index::forget_cached();
$lost = page( array( 'wpcpm_agreements_show' => 'differ' ) );
ck( 'when the list has the agreement and only the school\'s access is missing, both sides say Accepted, and what opens it is named', rows_in( $lost ), array( array( 'Example Half College', 'România', 'Accepted', 'Accepted The school\'s access is missing. Run the Institutions check in Settings, on Site checks.' ) ) );
$lost = plain( page( array( 'wpcpm_institution' => HALF ) ) );
ck( 'and on the school\'s page', array( has( $lost, 'Accepted The school\'s access is missing. Run the Institutions check in Settings, on Site checks.' ), has( $lost, 'something else' ) ), array( true, false ) );
$stages = WPCPM_Settings::$values['institution_active_stages'];
WPCPM_Settings::$values['institution_active_stages'] = array_values( array_diff( $stages, array( 'Confirmed' ) ) );
ck( 'while Confirmed is no active stage the site closes every school at it on purpose, so none is listed', has( plain( page( array( 'wpcpm_agreements_show' => 'differ' ) ) ), 'No agreement is in this list.' ), true );
WPCPM_Settings::$values['institution_active_stages'] = $stages;
$GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ]['rows'][ HALF ]['agreement']['status'] = '';
WPCPM_Institutions_Index::forget_cached();
$GLOBALS['opts'][ Agreement::option_name( HALF ) ] = $kept;
Agreement::rebuild( HALF, array( 'status' => 'Accepted' ) );
ck( 'with none that disagree that list is not offered, and its address says so', array( chips( page() ), has( plain( page( array( 'wpcpm_agreements_show' => 'differ' ) ) ), 'No agreement is in this list.' ) ), array( array( 'None in force' => 3, 'In force' => 3, 'Revoked' => 2 ), true ) );
ck( 'an unknown list is the first', names_in( page( array( 'wpcpm_agreements_show' => 'x' ) ) ), names_in( page() ) );

echo "\n=== Finding, narrowing, sorting, pages ===\n";

here();
ck( 'a name, without regard to case or accents', names_in( page( array( 'wpcpm_agreements_show' => 'force', 'wpcpm_agreements_find' => 'GORNOŁĄĆKA' ) ) ), array( 'Wyższa Szkoła Górnołąćka' ) );
ck( 'an Administrator\'s schools, nobody\'s, and one country\'s', array(
	names_in( page( array( 'wpcpm_agreements_show' => 'force', 'wpcpm_agreements_admin' => '11' ) ) ),
	names_in( page( array( 'wpcpm_agreements_show' => 'force', 'wpcpm_agreements_admin' => 'none' ) ) ),
	names_in( page( array( 'wpcpm_agreements_country' => 'România' ) ) ),
), array( array( 'Wyższa Szkoła Górnołąćka' ), array( 'Example Half College', 'Szkoła Studencka' ), array( 'Example Back College' ) ) );
ck( 'a template version, offered in the list in force alone', array(
	names_in( page( array( 'wpcpm_agreements_show' => 'force', 'wpcpm_agreements_version' => '2025-11-04' ) ) ),
	names_in( page( array( 'wpcpm_agreements_show' => 'force', 'wpcpm_agreements_version' => 'none' ) ) ),
	has( $force, 'name="wpcpm_agreements_version"' ),
	has( $html, 'name="wpcpm_agreements_version"' ),
	count( names_in( page( array( 'wpcpm_agreements_version' => '2025-11-04' ) ) ) ),
), array( array( 'Wyższa Szkoła Górnołąćka' ), array( 'Example Half College', 'Szkoła Studencka' ), true, false, 4 ) );
ck( 'the filter\'s counts stay the whole program\'s', chips( page( array( 'wpcpm_agreements_country' => 'România' ) ) ), array( 'None in force' => 3, 'In force' => 3, 'Revoked' => 2, 'Do not match' => 1 ) );
ck( 'the day sorts the list in force, newest first when asked', names_in( page( array( 'wpcpm_agreements_show' => 'force', 'wpcpm_agreements_sort' => 'day', 'wpcpm_agreements_dir' => 'desc' ) ) ), array( 'Example Half College', 'Wyższa Szkoła Górnołąćka', 'Szkoła Studencka' ) );
ck( 'a sort another list has is the name\'s here', names_in( page( array( 'wpcpm_agreements_sort' => 'day' ) ) ), names_in( $html ) );
ck( 'another list opens at its first page, in its own order, with the choices kept', has( page( array( 'wpcpm_agreements_sort' => 'country', 'wpcpm_agreements_page' => '2', 'wpcpm_agreements_country' => 'Polska' ) ), 'href="' . esc_url( 'https://example.test/administrator-dashboard/?wpcpm_view=institution-agreements&wpcpm_agreements_show=revoked&wpcpm_agreements_country=Polska' ) . '"' ), true );
ck( 'a search with no result says where it looked', has( plain( page( array( 'wpcpm_agreements_find' => 'zzz' ) ) ), 'No school matches. Searched for "zzz" under ' ), true );
ck( 'a choice that leaves nothing says so and offers to clear it', array( has( plain( page( array( 'wpcpm_agreements_find' => 'zzz' ) ) ), 'No school matches.' ), has( plain( page( array( 'wpcpm_agreements_find' => 'zzz' ) ) ), 'Clear all' ) ), array( true, true ) );
foreach ( range( 1, 60 ) as $i ) {
	$id = sprintf( 'recMANY%010d', $i );
	$GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ]['rows'][ $id ] = row( $id, sprintf( 'Zeta Example %02d', $i ), 'Confirmed' );
}
WPCPM_Institutions_Index::forget_cached();
$many = page( array( 'wpcpm_agreements_page' => '4' ) );
ck( 'twenty a page, and the line under it', array( count( names_in( $many ) ), has( plain( $many ), '61 to 64 of 64' ) ), array( 4, true ) );
ck( 'a country not recorded says so', rows_in( $many )[0][1], 'Not recorded' );

echo "\n=== The read ===\n";

here();
$GLOBALS['wpdb']->asked = 0;
$reads                  = 0;
$GLOBALS['primed']      = array();
page( array( 'wpcpm_agreements_show' => 'force' ) );
ck( 'the schools\' stored rows are primed together', count( $GLOBALS['primed'][0] ?? array() ) >= 9, true );
ck( 'one summary for all says what each school\'s own says', ( static function () {
	$ids = array_keys( WPCPM_Institutions_Index::read()['rows'] );
	$all = Agreement::summaries( $ids );
	foreach ( $ids as $id ) { if ( array_intersect_key( $all[ $id ], Agreement::summary( $id ) ) !== Agreement::summary( $id ) || $all[ $id ]['revoked_id'] !== Agreement::latest_revoked_id( $id ) ) { return $id; } }
	return count( $all );
} )(), 9 );
ck( 'something that is no record is not asked for', Agreement::summaries( array( 'x', '' ) ), array() );

echo "\n=== One school ===\n";

$ids  = here();
$one  = page( array( 'wpcpm_institution' => S ) );
$text = plain( $one );
ck( 'its name is the title, under the way back to the list it is in', has( $one, '<p class="wpcpm-ui-back"><a href="' . esc_url( 'https://example.test/administrator-dashboard/?wpcpm_view=institution-agreements&wpcpm_agreements_show=force' ) . '" aria-label="Back to Agreements">' ) && has( $one, 'Agreements</a></p><h2 class="wpcpm-head__title">' . WPCPM_UI::breakable( 'Wyższa Szkoła Górnołąćka' ) . '</h2>' ), true );
ck( 'what stands', array( has( $text, 'Accepted on the site' ), has( $text, '1 October 2026' ), has( $text, '2025-11-04' ), has( $text, 'Confirmed' ) ), array( true, true, true, true ) );
ck( 'and its own Agreement page', has( $one, esc_url( WPCPM_Institutions_Dashboard::card_url( 'agreement', S, WPCPM_Institution_Panel::ANCHOR ) ) ), true );
$list = page( array( 'wpcpm_agreements_show' => 'revoked' ) );
$back = page( array( 'wpcpm_institution' => BACK, 'wpcpm_agreements_show' => 'revoked' ) );
$lost = page( array( 'wpcpm_institution' => BACK, 'wpcpm_agreements_show' => 'force', 'wpcpm_agreements_find' => 'a & b' ) );
$kept = page( array( 'wpcpm_institution' => BACK, 'wpcpm_agreements_show' => 'revoked', 'wpcpm_agreements_find' => 'a & b', 'wpcpm_agreements_page' => '2' ) );
$way  = static function ( $html ) { return preg_match( '#<p class="wpcpm-ui-back"><a href="([^"]*)"#', $html, $m ) ? html_entity_decode( $m[1], ENT_QUOTES ) : ''; };
$at   = 'https://example.test/administrator-dashboard/?wpcpm_view=institution-agreements';
ck( 'opened from a list, it leads back to that list; one it is not in is not offered', array(
	has( $list, esc_url( 'https://example.test/administrator-dashboard/?wpcpm_view=institution-agreements&wpcpm_agreements_show=revoked&wpcpm_institution=' . BACK ) ),
	$way( $back ),
	$way( $lost ),
	$way( $kept ),
), array( true, $at . '&wpcpm_agreements_show=revoked', $at, $at . '&wpcpm_agreements_show=revoked&wpcpm_agreements_find=a%20%26%20b&wpcpm_agreements_page=2' ) );
$own = '<a href="' . esc_url( WPCPM_Institutions_Dashboard::card_url( 'agreement', BACK, WPCPM_Institution_Panel::RECORD_ANCHOR ) ) . '">';
ck( 'a school with a revoked one can be given a new one: its page here says where, beside Reinstate; one in force has its documents there', array( has( plain( $back ), 'A new agreement Record it on its Agreement page' ), has( $back, $own ), has( plain( $back ), 'Reinstate this agreement' ), has( $text, 'A new agreement' ), has( $text, 'Documents Open its Agreement page' ) ), array( true, true, true, false, true ) );
$form = as_drawn( strstr( $one, '<form ' ) );
ck( 'Revoke posts the handler\'s own fields and the way back here', $form, array(
	'_wpnonce'             => 'nonce-' . Agreement::ACTION_REVOKE . '_' . $ids[ S ],
	'_wp_http_referer'     => '/institution-dashboard/',
	'action'               => Agreement::ACTION_REVOKE,
	'wpcpm_agreement_post' => (string) $ids[ S ],
	'wpcpm_return'         => 'dashboard',
	'wpcpm_return_view'    => 'institution-agreements',
	'wpcpm_return_record'  => S,
) );
ck( 'its facts may stand on two columns', substr_count( $one, 'wpcpm-ui-table--two' ), 1 );
ck( 'the note is required, named as its refusal names it, and says who gets it', array( 1 === preg_match( '#<textarea[^>]*name="wpcpm_agreement_note"[^>]* required#', $one ), has( $text, WPCPM_Institution_Panel::revoke_label() ), has( $text, 'Every member of this institution receives this note by email.' ) ), array( true, true, true ) );
ck( 'the button asks first, in the words it asked before', has( $one, 'Revoke the agreement with Wyższa Szkoła Górnołąćka? Its members keep their accounts' ), true );
$here = 'redirect:https://example.test/administrator-dashboard/?wpcpm_view=institution-agreements&wpcpm_institution=' . S;
ck( 'a note too short comes back to the school', press( $one, Agreement::ACTION_REVOKE, 'handle_revoke', array( 'wpcpm_agreement_note' => 'Short.' ) ), $here );
$again = page( array( 'wpcpm_institution' => S ) );
ck( 'with the box open and the note in it, once', array( as_drawn_text( $again, 'wpcpm_agreement_note' ), has( $again, 'data-wpcpm-open' ), as_drawn_text( page( array( 'wpcpm_institution' => S ) ), 'wpcpm_agreement_note' ) ), array( 'Short.', true, '' ) );
ck( 'a member\'s press is refused', 0 === strpos( press( $one, Agreement::ACTION_REVOKE, 'handle_revoke', array( 'wpcpm_agreement_note' => NOTE ), 40 ), 'wp_die:' ), true );
ck( 'a note that says why revokes it, and comes back to the school', array( press( $one, Agreement::ACTION_REVOKE, 'handle_revoke', array( 'wpcpm_agreement_note' => NOTE ) ), Agreement::summary( S )['state'] ), array( $here, 'revoked' ) );
$after = page( array( 'wpcpm_institution' => S ) );
ck( 'which now says so, with the note, and offers to undo it', array( has( $after, '<span class="wpcpm-status wpcpm-status--red">Revoked</span>' ), has( plain( $after ), NOTE ), has( $after, 'value="' . Agreement::ACTION_REINSTATE . '"' ), has( $after, 'value="' . Agreement::ACTION_REVOKE . '"' ), has( $after, 'Reinstate the agreement with Wyższa Szkoła Górnołąćka?' ) ), array( true, true, true, false, true ) );
ck( 'and says over the button who is emailed', has( $after, '<p class="wpcpm-ui-intro">This puts the agreement back in force at once and emails everybody with an account at the institution.</p><div class="wpcpm-ui-actions">' ), true );
ck( 'Reinstate puts it back in force', array( press( $after, Agreement::ACTION_REINSTATE, 'handle_reinstate' ), Agreement::summary( S )['state'] ), array( $here, 'accepted' ) );
$left = page( array( 'wpcpm_institution' => GONE ) );
ck( 'at a stage the handler refuses there is no press, and why', array( has( $left, '<form' ), has( plain( $left ), 'Reinstate after it moves to an active stage on its Partnership card.' ) ), array( false, true ) );
$none = page( array( 'wpcpm_institution' => LONG ) );
ck( 'a school with none: said, in the tag the list gives it, no press, the way to its own page', array( has( $none, '<span class="wpcpm-status">Not started</span>' ), has( $none, '<form' ), has( $none, esc_url( WPCPM_Institutions_Dashboard::card_url( 'agreement', LONG, WPCPM_Institution_Panel::RECORD_ANCHOR ) ) ) ), array( true, false, true ) );
$half = plain( page( array( 'wpcpm_institution' => HALF ) ) );
ck( 'one whose two sides disagree says what the list holds', array( has( $half, 'In the site\'s list' ), has( $half, 'locked until' ) ), array( true, true ) );
ck( 'one the site does not have, and something that is no record: said, with the way back', array( has( plain( page( array( 'wpcpm_institution' => 'recNONE0000000001' ) ) ), 'This school is not in the site\'s list of institutions.' ), has( plain( page( array( 'wpcpm_institution' => 'x"y' ) ) ), 'This school is not in the site\'s list of institutions.' ) ), array( true, true ) );

echo "\n=== The template ===\n";

here();
$html = page();
$fold = plain( (string) strstr( $html, 'id="wpcpm-agreements-template"' ) );
$held = WPCPM_Agreement_Template::load( 'en' );
ck( 'folded, under the list: the version, the day it was copied and what it was signed against', array( strpos( $html, 'id="wpcpm-agreements-template"' ) > strpos( $html, '</table>' ), has( $fold, 'Agreement template' ), has( $fold, WPCPM_Agreement_Template::version( $held ) ), has( $fold, WPCPM_Dates::day( (string) $held['read'] ) ) ), array( true, true, true, true ) );
ck( 'one language needs no row for it', array( WPCPM_Agreement_Template::languages(), has( $fold, 'Language' ) ), array( array( 'en' ), false ) );
ck( 'each version with how many schools signed it, a link to those schools', array( has( $html, esc_url( 'https://example.test/administrator-dashboard/?wpcpm_view=institution-agreements&wpcpm_agreements_show=force&wpcpm_agreements_version=2025-11-04' ) ), has( $fold, '1 school' ), has( $fold, 'No version recorded' ), has( $fold, '2 schools' ) ), array( true, true, true, true ) );
WPCPM_Settings::$values['agreement_doc_url'] = 'https://docs.example.test/agreement';
ck( 'the Doc is linked once its address is set', array( has( $html, 'https://docs.example.test/agreement' ), has( page(), 'https://docs.example.test/agreement' ) ), array( false, true ) );

echo "\n=== Who may, and the file ===\n";

here();
ck( 'a member is shown nothing', page( array(), 40 ), '' );
ck( 'the view is there only once the site keeps the record', array( View::shown(), ( static function () { $GLOBALS['on_site'] = false; $shown = View::shown(); $GLOBALS['on_site'] = true; return $shown; } )() ), array( true, false ) );
$file = ( static function () { $m = new ReflectionMethod( 'WPCPM_Institution_Agreements_View', 'matrix' ); $m->setAccessible( true ); $p = new ReflectionMethod( 'WPCPM_Institution_Agreements_View', 'picked' ); $p->setAccessible( true ); return static function ( $show ) use ( $m, $p ) { WPCPM_Institution_Talks_View::forget(); View::forget(); return $m->invoke( null, $p->invoke( null, $show, '', array() ), $show ); }; } )();
ck( 'the file: seven columns, a row a school, a test one named so', array( $file( 'force' )[0], $file( 'force' )[2], $file( 'missing' )[2][0] ), array(
	array( 'School', 'Country', 'Administrator', 'Stage', 'Agreement', 'Since', 'Template version' ),
	array( 'Szkoła Studencka', 'Polska', '', 'Student', 'Recorded on file', '2026-02-03', '' ),
	'Example Test College (Test)',
) );
$ask = static function ( $uid, $nonce ) { $GLOBALS['uid'] = $uid; $_REQUEST = array( '_wpnonce' => $nonce ); $_POST = $_REQUEST; $_GET = $_REQUEST; try { View::handle_csv(); } catch ( Exception $e ) { $_GET = array(); $_POST = array(); return $e->getMessage(); } return 'sent'; };
ck( 'without its nonce, for a member, and outside site mode it is refused', array( $ask( 7, 'x' ), 0 === strpos( $ask( 40, 'nonce-' . View::ACTION_CSV ), 'wp_die:' ), ( static function () use ( $ask ) { $GLOBALS['on_site'] = false; $end = $ask( 7, 'nonce-' . View::ACTION_CSV ); $GLOBALS['on_site'] = true; return 0 === strpos( $end, 'wp_die:' ); } )() ), array( 'nonce:' . View::ACTION_CSV, true, true ) );
ck( 'on a site with plain addresses the search brings the dashboard\'s page, or it would open the site\'s home page', wpcpm_test_search_fields( wpcpm_test_on_plain_addresses( static function () { return page( array( 'wpcpm_agreements_show' => 'missing' ) ); } ) ), array( 'page_id' => '42', 'wpcpm_view' => 'institution-agreements', 'wpcpm_agreements_show' => 'missing' ) );
ck( 'who else has this school open is asked for, once, and stands under the page\'s messages and above the item', wpcpm_test_presence( static function () { return page( array( 'wpcpm_institution' => HALF ) ); }, '<!--messages-->', '<article' ), array( array( 'school:' . HALF ), 1, true ) );
ck( 'and not for a school that is not in the list, nor on the list of schools', array( wpcpm_test_presence( static function () { return page( array( 'wpcpm_institution' => 'recNOBODY00000000' ) ); } )[0], wpcpm_test_presence( static function () { return page(); } )[0] ), array( array(), array() ) );
ck( 'nothing left the site', $GLOBALS['remote'], array() );

ck( 'the head ends in the way to the setting it names', substr_count( page(), ' ' . WPCPM_Settings_View::link( 'who-is-emailed', 'Change when a reminder goes out' ) . '</p>' ), 1 );

printf( "\n%s (%d checks)\n", $fails ? $fails . ' FAILED' : 'ALL PASS', $total );
exit( $fails ? 1 : 0 );
