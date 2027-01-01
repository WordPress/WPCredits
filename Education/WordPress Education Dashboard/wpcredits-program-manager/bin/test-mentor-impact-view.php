<?php
/**
 * The Mentor impact view of the Administrator Dashboard: the totals of the mentoring, a row per mentor with what
 * the mentor's students came to, and every contribution area, for the people who manage the program.
 *
 * What is pinned here and why:
 *
 * - **The public face:** `render()`, `rows()`, `counts()` and `shown()`, a final class, no hook and no `init()`; the
 *   view's name and its two arguments.
 * - **Three pages (1.123.145):** Mentors, Figures and Areas, a row of links under the head, each at an address of its own
 *   (`wpcpm_page`). Mentors is shown first, for a page that is not there, and whenever the address holds one of the
 *   list's arguments, so a filter, a search, a sort or a page sent before the split still opens the list. The row names
 *   the list's own place, so an address with it and no page moves to the list. With no area there is no Areas.
 * - **The head and the figures:** the lede's two counts and the figures come from the report as it gave them,
 *   the median with one decimal when it is not whole and "None" when there is none.
 * - **The filter:** six choices, All the default, each with its count, which a search never narrows; a value that is
 *   none of them is All.
 * - **The rows:** in the order the report gives; the name the row's one link, to the mentor's card in the Mentors
 *   view; a record with no name is drawn as its key; calls, group sessions and notes from the engagement report by
 *   account, a blank cell where there is no account or no engagement row. The day a mentor started is not a column:
 *   with it the table needs more room than the dashboard's main area has at a 1200px window, and the Mentors view
 *   and the mentor's card show it.
 * - **No hyphen alone in a cell:** WordPress's texturizer draws one as a dash on the page, so no median is said in a
 *   word and a figure the record cannot have is a blank cell, which the stacked table leaves out.
 * - **Find:** a name, accents and letter case aside; never a key.
 * - **What a person typed is text:** a name, an area and the words asked for are escaped where they are drawn.
 * - **Read-only:** one form, which gets, and no button but Show. A viewer who does not manage the program gets
 *   nothing. Each report is read once a drawing, the engagement one for the list alone.
 * - **When there is nothing to draw:** not counted is the head and one line; the copies in charge is nothing; a
 *   record with nobody in it is the totals at zero and "No mentor matches."; a report of the wrong shape draws
 *   without a warning.
 * - **Wired in:** the loader and uninstall.php require the class, each right after the Mentors view's.
 * - **Layout:** seven cases the harness draws, on the `administrator/mentors` surface.
 *
 * The reader, the engagement report and the setting are stand-ins: this suite pins what the view draws from a
 * report, and bin/test-mentor-impact.php pins the report.
 *
 * Run from the plugin root:  php bin/test-mentor-impact-view.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/' );
define( 'WPCPM_VERSION', 'test' );
define( 'DAY_IN_SECONDS', 86400 );

// ------------------------------------------------------------------ what the view reads of WordPress and the parts
function __( $text, $domain = null ) { return $text; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_attr__( $s, $d = null ) { return esc_html( $s ); }
function esc_url( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function _n( $one, $many, $n, $d = null ) { return 1 === (int) $n ? $one : $many; }
function number_format_i18n( $n, $d = 0 ) { return number_format( (float) $n, (int) $d ); }
function sanitize_text_field( $s ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $s ) ) ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function wp_unslash( $s ) { return is_string( $s ) ? stripslashes( $s ) : $s; }
function is_admin() { return false; }
function get_current_user_id() { return (int) $GLOBALS['uid']; }
function get_user_meta( $id, $key = '', $single = false ) { return array(); }
function update_user_meta( $id, $key, $value ) { return true; }
function admin_url( $path = '' ) { return 'https://example.org/wp-admin/' . $path; }
function wp_create_nonce( $action = -1 ) { return 'nonce-' . $action; }
function wp_parse_url( $url, $part = -1 ) { return parse_url( (string) $url, $part ); }
function wp_parse_str( $input, &$result ) { parse_str( (string) $input, $result ); }
function add_query_arg( $args, $url_or_value = null, $url = null ) {
	if ( ! is_array( $args ) ) {
		$args = array( $args => $url_or_value );
	} else {
		$url = $url_or_value;
	}

	// As core's: what is added is written as given, so its caller encodes it.
	foreach ( $args as $name => $value ) { $url .= ( false === strpos( $url, '?' ) ? '?' : '&' ) . $name . '=' . $value; }

	return $url;
}
// The letters of the suite's names, taken off as core's own takes them.
function remove_accents( $text, $locale = '' ) {
	return strtr( (string) $text, array( 'ă' => 'a', 'Ă' => 'A', 'â' => 'a', 'Â' => 'A', 'î' => 'i', 'Î' => 'I', 'ș' => 's', 'Ș' => 'S', 'ț' => 't', 'Ț' => 'T' ) );
}

// Account 7 manages the program, account 31 does not (the capability stand-in reads the capability asked).
$GLOBALS['manage'] = array( 7 );
$GLOBALS['uid']    = 7;
require_once __DIR__ . '/stubs/caps.php';
require_once __DIR__ . '/stubs/plain-address.php';

/** The dashboard's address of a view, as the page prints it, and its argument for a mentor's card. */
class WPCPM_Administrators_Dashboard {
	const VIEW_ARG   = 'wpcpm_view';
	const ARG_MENTOR = 'wpcpm_mentor';

	public static function view_url( $view = 'overview' ) {
		return wpcpm_test_view_address( 'https://example.org/administrator-dashboard/?wpcpm_view=' . $view, (string) $view );
	}
}

/** The reader: what a check puts in `$GLOBALS['report']`, and how many times it was asked. */
class WPCPM_Mentor_Impact {
	const MANY = 5;

	public static function report() {
		$GLOBALS['report_calls'] = ( $GLOBALS['report_calls'] ?? 0 ) + 1;

		return $GLOBALS['report'];
	}
}

/** The engagement report: what a check puts in `$GLOBALS['engagement']`, and how many times it was asked. */
class WPCPM_Mentor_Engagement {
	public static function report() {
		$GLOBALS['engagement_calls'] = ( $GLOBALS['engagement_calls'] ?? 0 ) + 1;

		return $GLOBALS['engagement'];
	}
}

/** Whether the site keeps the record. */
class WPCPM_People {
	public static function on_site() {
		return ! empty( $GLOBALS['on_site'] );
	}
}

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-records.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-icons.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-form-errors.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ui.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-report-card-frame.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-list-state.php';

$view_file = WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-impact-view.php';

if ( file_exists( $view_file ) ) {
	require_once $view_file;
}

$fail  = 0;
$total = 0;

function ck( $label, $actual, $expected ) {
	global $fail, $total;
	++$total;
	$ok = $actual === $expected;
	if ( ! $ok ) {
		++$fail;
	}
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n";
	if ( ! $ok ) {
		echo '       expected: ' . var_export( $expected, true ) . "\n";
		echo '       actual:   ' . var_export( $actual, true ) . "\n";
	}
}

function has( $html, $needle ) {
	return false !== strpos( (string) $html, $needle );
}

/** The view as a viewer gets it, with the dashboard's frame. */
function draw( array $get = array(), $viewer = 7 ) {
	$GLOBALS['uid'] = $viewer;
	$_GET           = $get;

	ob_start();
	WPCPM_Mentor_Impact_View::render(
		array(
			'page_name' => 'Administrator Dashboard',
			'messages'  => static function () {
				echo '<div class="frame-messages">MESSAGES</div>';
			},
		)
	);

	return (string) ob_get_clean();
}

/** The cells of a table's body rows, as the words a reader reads. */
function table_rows( $html ) {
	$rows = array();

	if ( ! preg_match( '#<tbody[^>]*>(.*)</tbody>#s', $html, $body ) ) {
		return $rows;
	}

	preg_match_all( '#<tr role="row">(.*?)</tr>#s', $body[1], $trs );

	foreach ( $trs[1] as $tr ) {
		preg_match_all( '#<t[dh] [^>]*>(.*?)</t[dh]>#s', $tr, $tds );
		$rows[] = array_map(
			static function ( $cell ) {
				return trim( (string) preg_replace( '/\s+/', ' ', html_entity_decode( strip_tags( str_replace( '<wbr>', '', $cell ) ) ) ) );
			},
			$tds[1]
		);
	}

	return $rows;
}

/** The blocks of Figures: by title, the figure and what it is of, its words, then its lines: each words, number, address. */
function figures( $html ) {
	$out = array();

	foreach ( array_slice( explode( '<div class="wpcpm-figure">', (string) $html ), 1 ) as $part ) {
		preg_match( '#^<h3 [^>]*>([^<]*)</h3><p class="wpcpm-figure__value">([^<]*)(?:<small> / ([^<]*)</small>)?</p><p class="wpcpm-figure__label">(?:<a [^>]*>)?([^<]*)(?:</a>)?</p>#', $part, $h );
		preg_match_all( '#<div><dt>(?:<a href="([^"]*)">)?([^<]*)(?:</a>)?</dt><dd>([^<]*)</dd></div>#', $part, $m, PREG_SET_ORDER );
		$out[ $h[1] ?? '' ] = array( $h[2] ?? '', $h[3] ?? '', $h[4] ?? '', array_map( static function ( $row ) { return array_filter( array( $row[2], $row[3], html_entity_decode( $row[1] ) ), 'strlen' ); }, $m ) );
	}

	return $out;
}

/** What Figures says is to be put right in the records: its lines; the one sentence when there is nothing. */
function to_fix( $html ) {
	preg_match_all( '#<li[^>]*>([^<]*)</li>#', (string) strstr( (string) $html, '</section>' ), $m );

	return $m[1];
}

/** The row of pages: each its words, its count ('' for none), its address, whether it is the one shown and its places. */
function pages_row( $html ) {
	$out = array();

	if ( ! preg_match( '#<nav class="wpcpm-ui-pages" aria-label="([^"]*)"><ul role="list">(.*?)</ul></nav>#s', (string) $html, $nav ) ) {
		return $out;
	}

	preg_match_all( '#<li><a href="([^"]*)"( aria-current="page")?(?: data-wpcpm-anchors="([^"]*)")?>([^<]*?)(?: <span class="wpcpm-ui-count">([^<]*)</span>)?</a></li>#', $nav[2], $links, PREG_SET_ORDER );
	$out[] = $nav[1];

	foreach ( $links as $one ) {
		$out[] = array( $one[4], $one[5] ?? '', html_entity_decode( $one[1] ), '' !== $one[2], $one[3] );
	}

	return $out;
}

/** The label of the page shown. */
function page_shown( $html ) {
	return implode( ', ', array_column( array_filter( array_slice( pages_row( $html ), 1 ), static function ( $one ) { return $one[3]; } ), 0 ) );
}

function filter_counts( $html ) {
	$out = array();

	if ( preg_match_all( '#data-wpcpm-filter="([^"]*)"><span class="wpcpm-ui-filter__label">([^<]*)</span> <span class="wpcpm-ui-count">([^<]*)</span>#', $html, $m, PREG_SET_ORDER ) ) {
		foreach ( $m as $one ) {
			$out[ $one[1] ] = array( $one[2], $one[3] );
		}
	}

	return $out;
}

// ------------------------------------------------------------------ the public face
echo "--- the public face\n";
ck( 'the class is there', class_exists( 'WPCPM_Mentor_Impact_View' ), true );

if ( ! class_exists( 'WPCPM_Mentor_Impact_View' ) ) {
	echo "\n1 FAILED: the view's class is not there\n";
	exit( 1 );
}

$class  = new ReflectionClass( 'WPCPM_Mentor_Impact_View' );
$public = array_map(
	static function ( $method ) {
		return $method->getName();
	},
	$class->getMethods( ReflectionMethod::IS_PUBLIC )
);
sort( $public );
ck( 'a final class with its public methods, all static: the file\'s three beside the view\'s four', array( $class->isFinal(), $public ), array( true, array( 'counts', 'handle_csv', 'init', 'matrix', 'render', 'rows', 'shown' ) ) );
ck( 'the view\'s name and its arguments', array( WPCPM_Mentor_Impact_View::VIEW, WPCPM_Mentor_Impact_View::ARG_SHOW, WPCPM_Mentor_Impact_View::ARG_FIND, $class->getConstant( 'ARG_PAGE' ) ), array( 'mentor-impact', 'wpcpm_impact_show', 'wpcpm_impact_find', 'wpcpm_page' ) );
$source = (string) file_get_contents( $view_file );
ck( 'it hooks the file\'s handler alone, writes nothing and asks no network', array( substr_count( $source, 'add_action(' ), preg_match( '/add_filter\(|update_(option|post_meta|user_meta)\(|set_transient\(|wp_(insert|update|delete)_post\(|wp_remote_/', $source ) ), array( 1, 0 ) );

$after_mentors = static function ( $file ) {
	return 1 === preg_match( "#class-wpcpm-mentors-view\\.php';\\nrequire_once [^\\n]*'includes/modules/class-wpcpm-mentor-impact-view\\.php';\\n#", (string) file_get_contents( WPCPM_PLUGIN_DIR . $file ) );
};
ck( 'wired in: the loader and uninstall.php require the class, each right after the Mentors view\'s', array( $after_mentors( 'wpcredits-program-manager.php' ), $after_mentors( 'uninstall.php' ) ), array( true, true ) );

// ------------------------------------------------------------------ the view from a report
echo "--- the view from a report\n";
// Made-up mentors: one with accents and markup in the name, one with no account, one inactive, one with no name and
// one who is active with no student.
$row = static function ( $key, $name, $state, $now, $to_date, $graduated, $left, $user_id = 0 ) {
	return array( 'key' => $key, 'post_id' => 1, 'user_id' => $user_id, 'name' => $name, 'state' => $state, 'since' => 'mT' === $key ? 0 : gmmktime( 0, 0, 0, 9, 10, 2025 ), 'now' => $now, 'to_date' => $to_date, 'graduated' => $graduated, 'left' => $left, 'schools' => min( 1, $to_date ) );
};
$GLOBALS['report'] = array(
	'source'    => 'record',
	'built'     => 1798027200,
	'mentoring' => array( 'mentored' => 16, 'now' => 9, 'graduates' => 3 ),
	'totals'    => array( 'active' => 4, 'active_not_listed' => 1, 'inactive' => 1, 'with_students' => 2, 'without_students' => 2, 'over_five' => 1, 'largest' => 6, 'median' => 4.5, 'with_a_graduate' => 2, 'no_active_mentor' => 3, 'naming_none' => 1, 'naming_inactive' => 1, 'naming_no_record' => 1, 'not_started' => 3, 'of_no_record' => 2, 'graduates_of_no_record' => 1 ),
	'rows'      => array( $row( 'mP', 'Pădure <b>Înaltă</b>', 'active', 6, 6, 0, 0, 41 ), $row( 'mQ', 'Made-up Mentor', 'active', 3, 4, 1, 0, 42 ), $row( 'mR', 'Another Mentor', 'inactive', 1, 3, 1, 1 ), $row( 'mS', '', 'active', 0, 0, 0, 0 ), $row( 'mT', 'Quiet Mentor', 'active', 0, 0, 0, 0, 43 ) ),
	'areas'     => array( array( 'name' => 'Core & <i>more</i>', 'mentors' => 5, 'public' => true ), array( 'name' => 'Docs', 'mentors' => 2, 'public' => false ) ),
);
$GLOBALS['engagement'] = array( 'rows' => array( array( 'id' => 41, 'calls_held' => 6, 'sessions_held' => 2, 'notes' => 9 ), array( 'id' => 43, 'calls_held' => 0, 'sessions_held' => 0, 'notes' => 0 ) ), 'summary' => array() );
$GLOBALS['on_site']    = true;
$base_report           = $GLOBALS['report'];

$GLOBALS['report_calls']     = 0;
$GLOBALS['engagement_calls'] = 0;
$page                        = draw();
ck( 'each report is read once a drawing', array( $GLOBALS['report_calls'], $GLOBALS['engagement_calls'] ), array( 1, 1 ) );
$figures = draw( array( 'wpcpm_page' => 'figures' ) );
$areas   = draw( array( 'wpcpm_page' => 'areas' ) );
ck( 'the engagement report is read for the list alone', array( $GLOBALS['report_calls'], $GLOBALS['engagement_calls'] ), array( 3, 1 ) );
ck( 'the head: the page\'s name, the title and the lede, then the messages, then the row of pages, on each page', array_map( static function ( $html ) { return array( substr_count( $html, '<p class="wpcpm-head__title">Mentor impact</p>' ), substr_count( $html, '<p class="wpcpm-head__lede">4 active mentors; 9 students with a mentor now.</p>' ), has( $html, 'Administrator Dashboard' ), has( $html, 'MESSAGES</div><div><nav class="wpcpm-ui-pages"' ), strpos( $html, '</header>' ) < strpos( $html, 'MESSAGES' ) ); }, array( $page, $figures, $areas ) ), array_fill( 0, 3, array( 1, 1, true, true, true ) ) );

// ------------------------------------------------------------------ the three pages
echo "--- the three pages\n";
$at = 'https://example.org/administrator-dashboard/?wpcpm_view=mentor-impact';
$row_of = static function ( $current ) use ( $at ) {
	return array(
		'Mentor impact',
		array( 'Mentors', '5', $at . '&wpcpm_page=mentors', 'Mentors' === $current, 'wpcpm-mentor-impact-list' ),
		array( 'Figures', '', $at . '&wpcpm_page=figures', 'Figures' === $current, '' ),
		array( 'Areas', '2', $at . '&wpcpm_page=areas', 'Areas' === $current, '' ),
	);
};
ck( 'the row: each page its words and its address, a count on the two that hold a list, the page shown marked, the list\'s place named on Mentors', array( pages_row( $page ), pages_row( $figures ), pages_row( $areas ) ), array( $row_of( 'Mentors' ), $row_of( 'Figures' ), $row_of( 'Areas' ) ) );
ck( 'each page holds its own and nothing of the others', array_map( static function ( $html ) { return array( substr_count( $html, '<table' ), substr_count( $html, '<dl' ), substr_count( $html, '<form' ), has( $html, 'id="wpcpm-mentor-impact-list"' ), has( $html, 'Contribution areas' ) ); }, array( $page, $figures, $areas ) ), array( array( 1, 0, 2, true, false ), array( 0, 3, 0, false, false ), array( 1, 0, 0, false, true ) ) );
// The dashboard sets what it holds 28px apart, whatever a block's own margins: the row and its page are in one box, where
// the parts' margins hold, and the figures, which have none, are in a block (measured, 30 Dec 2026).
ck( 'the row and its page are in one box, the figures and the line over the bar in a block of their own', array(
	array_map( static function ( $html ) { return '</div>' === substr( $html, -6 ) && 1 === preg_match( '#<div><nav class="wpcpm-ui-pages".*</div>$#s', $html ); }, array( $page, $figures, $areas ) ),
	substr_count( $figures, '</nav><div class="wpcpm-ui-block"><section class="wpcpm-figures wpcpm-figures--3 wpcpm-figures--parts" aria-label="Mentor impact">' ),
	has( $page, '</nav><div class="wpcpm-ui-block"><p class="wpcpm-ui-intro wpcpm-ui-intro--muted">' ),
), array( array( true, true, true ), 1, true ) );
ck( 'a page named by its own address is that page; one that is not there, an empty one or a list of them is Mentors', array_map( static function ( $asked ) { return page_shown( draw( array( 'wpcpm_page' => $asked ) ) ); }, array( 'mentors', 'figures', 'areas', 'nonsense', '', array( 'figures' ) ) ), array( 'Mentors', 'Figures', 'Areas', 'Mentors', 'Mentors', 'Mentors' ) );
ck( 'any of the list\'s arguments opens Mentors, whatever page is named beside it', array_map( static function ( $arg ) { return array( page_shown( draw( array( $arg => '1' ) ) ), page_shown( draw( array( $arg => '1', 'wpcpm_page' => 'figures' ) ) ) ); }, array( 'wpcpm_impact_show', 'wpcpm_impact_find', 'wpcpm_impact_sort', 'wpcpm_impact_dir', 'wpcpm_impact_page', 'wpcpm_impact_rows' ) ), array_fill( 0, 6, array( 'Mentors', 'Mentors' ) ) );
ck( 'the list\'s own addresses are the ones they were: none names a page', preg_match( '#wpcpm_page=#', (string) preg_replace( '#<nav class="wpcpm-ui-pages".*?</nav>#s', '', $page ) ), 0 );
ck( 'the filter and its counts, All current', filter_counts( $page ), array( 'all' => array( 'All', '5' ), 'with' => array( 'With students', '2' ), 'without' => array( 'Without a student', '2' ), 'over' => array( 'More than five students', '1' ), 'graduate' => array( 'With a graduate', '2' ), 'inactive' => array( 'Inactive', '1' ) ) );
ck( 'counts(): the six by key', WPCPM_Mentor_Impact_View::counts( $GLOBALS['report']['rows'] ), array( 'all' => 5, 'with' => 2, 'without' => 2, 'over' => 1, 'graduate' => 2, 'inactive' => 1 ) );
ck( 'two tables, each on its page with its caption: the mentors and the areas', array( has( $page, '<caption class="screen-reader-text">Mentors</caption>' ), has( $areas, '<caption class="screen-reader-text">Contribution areas</caption>' ) ), array( true, true ) );
// The owner, 30 Dec 2026: "Mentor impact figures page design needs to be improved". Eighteen numbers of one size became
// three questions: does each student have a mentor, do the mentors have students, what has come of it. A number whose
// list is on Mentors links to it: both count the same people.
$list = $at . '&wpcpm_impact_show=';
ck( 'the figures: three blocks, each a number of a whole, then what else is counted of the same people', figures( $figures ), array(
	'Students' => array( '9', '12', 'students in the program have an active mentor', array( array( 'With no active mentor', '3' ), array( 'With a mentor, not started yet', '3' ) ) ),
	'Mentors'  => array( '2', '4', 'active mentors have students now', array(
		array( 'Without a student', '2', $list . 'without#wpcpm-mentor-impact-list' ),
		array( 'With more than five students', '1', $list . 'over#wpcpm-mentor-impact-list' ),
		array( 'Students on the longest list', '6' ),
		array( 'Students on a typical list, empty lists left out (median)', '4.5' ),
	) ),
	'To date'  => array( '3', '16', 'students who have or had a mentor have graduated', array(
		array( 'Mentors with a graduate', '2', $list . 'graduate#wpcpm-mentor-impact-list' ),
		array( 'Inactive mentors', '1', $list . 'inactive#wpcpm-mentor-impact-list' ),
	) ),
) );
$linked = array();
foreach ( figures( $figures ) as $block ) { foreach ( $block[3] as $line ) { if ( isset( $line[2] ) && preg_match( '#impact_show=([a-z]+)#', $line[2], $m ) ) { $linked[ $m[1] ] = $line[1]; } } }
ck( 'the active mentors who have students lead to them on Mentors, as many as the number says; the two numbers of students have no list of the same people', array( substr_count( $figures, '<p class="wpcpm-figure__label"><a href="' . esc_url( $list . 'with#wpcpm-mentor-impact-list' ) . '">active mentors have students now</a></p>' ), filter_counts( $page )['with'][1], substr_count( $figures, '<p class="wpcpm-figure__label"><a ' ) ), array( 1, '2', 1 ) );
ck( 'each linked number is the number its filter shows on Mentors', $linked, array_map( static function ( $one ) { return $one[1]; }, array_intersect_key( filter_counts( $page ), $linked ) ) );
ck( 'what is to be put right in the records, a sentence each', to_fix( $figures ), array( '1 student in the program names an inactive mentor.', '1 student in the program names a mentor with no record.', 'Of all students so far, 2 name a mentor with no record.', '1 active mentor is not on the Mentors page.' ) );
$GLOBALS['report'] = array( 'totals' => array_fill_keys( array( 'naming_inactive', 'naming_no_record', 'of_no_record', 'active_not_listed' ), 0 ) + $base_report['totals'] ) + $base_report;
$in_order          = draw( array( 'wpcpm_page' => 'figures' ) );
$GLOBALS['report'] = array( 'totals' => array( 'naming_inactive' => 2 ) + $base_report['totals'] ) + $base_report;
$some              = to_fix( draw( array( 'wpcpm_page' => 'figures' ) ) );
$GLOBALS['report'] = $base_report;
ck( 'with nothing to put right one muted sentence says so, and what was looked at; more than one is in the plural', array( to_fix( $in_order ), has( $in_order, 'To put right in the records' ), substr_count( $in_order, 'Nothing to put right in the records: no student in the program names an inactive mentor, every mentor a student names has a record, and every active mentor is on the Mentors page.' ), $some[0] ), array( array(), false, 1, '2 students in the program name an inactive mentor.' ) );
ck( 'the columns of the mentors, ten and no Since, and of the areas', array( has( $page, 'wpcpm-ui-sort__label">Mentor</span>' ), has( $page, 'wpcpm-ui-sort__label">State</span>' ), has( $page, 'wpcpm-ui-sort__label">In the program</span>' ), has( $page, 'wpcpm-ui-sort__label">To date</span>' ), has( $page, 'wpcpm-ui-sort__label">Graduated</span>' ), has( $page, 'wpcpm-ui-sort__label">Left</span>' ), has( $page, 'wpcpm-ui-sort__label">Schools</span>' ), has( $page, 'wpcpm-ui-sort__label">Calls</span>' ), has( $page, 'wpcpm-ui-sort__label">Group sessions</span>' ), has( $page, 'wpcpm-ui-sort__label">Notes</span>' ), has( $page, '>Since</th>' ), substr_count( (string) strstr( $page, '<table' ), '<th scope="col"' ), has( $areas, '>Area</th>' ), has( $areas, '>Mentors</th>' ), has( $areas, '>On the public page</th>' ) ), array( true, true, true, true, true, true, true, true, true, true, false, 10, true, true, true ) );
ck( 'the mentors, in the order the report gives, engagement beside the counts, a blank cell with no account or no row, a key for no name', table_rows( $page ), array(
	array( 'Pădure <b>Înaltă</b>', 'Active', '6', '6', '0', '0', '1', '6', '2', '9' ),
	array( 'Made-up Mentor', 'Active', '3', '4', '1', '0', '1', '', '', '' ),
	array( 'Another Mentor', 'Inactive', '1', '3', '1', '1', '1', '', '', '' ),
	array( 'mS', 'Active', '0', '0', '0', '0', '0', '', '', '' ),
	array( 'Quiet Mentor', 'Active', '0', '0', '0', '0', '0', '0', '0', '0' ),
) );
ck( 'no cell holds a hyphen alone, and a blank cell is marked blank for the stacked table', array( preg_match( '#>\s*-\s*<#', $page . $figures . $areas ), substr_count( $page, 'wpcpm-ui-cell--blank' ) ), array( 0, 9 ) );
// Counted in the table's rows alone: the row of pages, the bar's six choices and the paging line are links too.
ck( 'a name is text, and the row\'s one link, to the mentor\'s card in the Mentors view', array( false === strpos( $page, '<b>Înaltă' ), substr_count( (string) strstr( (string) strstr( $page, '<tbody' ), '</tbody>', true ), '<a ' ), 1 === substr_count( $page, 'href="https://example.org/administrator-dashboard/?wpcpm_view=mentors&amp;wpcpm_mentor=mP"' ) ), array( true, 5, true ) );
ck( 'the areas, the small one marked, a name as text', array( table_rows( $areas ), false === strpos( $areas, '<i>more' ) ), array( array( array( 'Core & <i>more</i>', '5', 'Yes' ), array( 'Docs', '2', 'No: fewer than five mentors' ) ), true ) );
ck( 'the muted line on who counts, and why the two lists can show other numbers, once, on Figures, last', array( substr_count( $figures, '<p class="wpcpm-ui-intro wpcpm-ui-intro--muted">A student counts once, from Enrolled on and from their start day, and test schools are left out. &quot;With no active mentor&quot; counts those who name no mentor, an inactive one, or one with no record. &quot;With a mentor, not started yet&quot; is counted apart. All students and All mentors also hold registered students and test schools, so their numbers can differ.</p></div>' ), has( $page . $areas, 'A student counts once' ) ), array( 1, false ) );
ck( 'the areas can add up to more than the mentors, and say why, over their table', substr_count( $areas, '</nav><p class="wpcpm-ui-intro wpcpm-ui-intro--muted">Counts the active mentors on the Mentors page, each in every area they name, so the numbers can add up to more than the mentors.</p><table' ), 1 );
// Design, section 14: To date counts a student whatever the start, and no column says how many are still to start.
// From the release review of 1.123.127: Left counts whatever the start as well, so the line names it.
// From the final review: a blank engagement cell is not a nought, and the page has to say what it means. The design
// asked for a mark in the cell; a hyphen alone would be drawn as a dash, so a muted line says it, above the table.
ck( 'the muted line on the list\'s columns, once, on Mentors, before the bar: the students To date holds who are still to start, then what a blank under Calls, Group sessions and Notes means', array( substr_count( $page, '<p class="wpcpm-ui-intro wpcpm-ui-intro--muted">To date also counts a mentor&#039;s students who have not started yet. Until their start day they are in no other column, except Left when they have already left. Calls, Group sessions and Notes are counted from the mentor&#039;s account, so they are blank for a record with no account.</p>' ), strpos( $page, 'To date also counts' ) < strpos( $page, '<form' ), has( $figures . $areas, 'To date also counts' ) ), array( 1, true, false ) );
ck( 'read-only: two forms, which get: the bar, which keeps the view, and the file; no button but Show and Download as CSV', array( substr_count( $page, '<form' ), substr_count( $page, 'method="get"' ), substr_count( $page, '<button' ), has( $page, '<input type="hidden" name="wpcpm_view" value="mentor-impact" />' ), has( $page, 'name="wpcpm_impact_show" value="all"' ), has( $page, '>Show<' ), ! has( $page, 'A name.' ), has( $page, 'Find a mentor by name' ) ), array( 2, 2, 2, true, true, true, true, true ) );
ck( 'the bar is the one div the filter sits in', array( substr_count( $page, '<div class="wpcpm-ui-bar">' ), strpos( $page, '<div class="wpcpm-ui-bar">' ) < strpos( $page, 'data-wpcpm-filter="all"' ) ), array( 1, true ) );

// ------------------------------------------------------------------ the filter and find
echo "--- the filter and find\n";
ck( 'each filter its rows', array_map( static function ( $show ) { return array_column( WPCPM_Mentor_Impact_View::rows( $GLOBALS['report']['rows'], $show, '' ), 'key' ); }, array( 'all', 'with', 'without', 'over', 'graduate', 'inactive', 'nonsense' ) ), array( array( 'mP', 'mQ', 'mR', 'mS', 'mT' ), array( 'mP', 'mQ' ), array( 'mS', 'mT' ), array( 'mP' ), array( 'mQ', 'mR' ), array( 'mR' ), array( 'mP', 'mQ', 'mR', 'mS', 'mT' ) ) );
ck( 'find: a name, accents and case aside; never a key', array( array_column( WPCPM_Mentor_Impact_View::rows( $GLOBALS['report']['rows'], 'all', 'padure <b>inalta' ), 'key' ), WPCPM_Mentor_Impact_View::rows( $GLOBALS['report']['rows'], 'all', 'mQ' ) ), array( array( 'mP' ), array() ) );
ck( 'find: part of a name, and with a filter', array( array_column( WPCPM_Mentor_Impact_View::rows( $GLOBALS['report']['rows'], 'all', 'MENTOR' ), 'key' ), array_column( WPCPM_Mentor_Impact_View::rows( $GLOBALS['report']['rows'], 'inactive', ' mentor ' ), 'key' ) ), array( array( 'mQ', 'mR', 'mT' ), array( 'mR' ) ) );
$shown = draw( array( 'wpcpm_impact_show' => 'graduate' ) );
ck( 'a filter asked for: its rows, the choice current and no other choice, the row of pages as it was', array( array_column( table_rows( $shown ), 0 ), array( substr_count( $shown, 'aria-current="page" data-wpcpm-filter=' ), has( $shown, 'aria-current="page" data-wpcpm-filter="graduate"' ), has( $page, 'aria-current="page" data-wpcpm-filter="all"' ) ), pages_row( $shown ) === pages_row( $page ) ), array( array( 'Made-up Mentor', 'Another Mentor' ), array( 1, true, true ), true ) );
ck( 'a filter that is none of the six is All', array( table_rows( draw( array( 'wpcpm_impact_show' => 'nonsense' ) ) ) === table_rows( $page ), has( draw( array( 'wpcpm_impact_show' => array( 'with' ) ) ), 'name="wpcpm_impact_show" value="all"' ) ), array( true, true ) );
$found = draw( array( 'wpcpm_impact_show' => 'with', 'wpcpm_impact_find' => 'made-up "<script>' ) );
ck( 'a search never narrows the filter\'s counts, keeps the filter, and is text in its field', array( filter_counts( $found ) === filter_counts( $page ), has( $found, 'No mentor matches.' ), false === strpos( $found, '"<script>' ), has( $found, 'name="wpcpm_impact_show" value="with"' ) ), array( true, true, true, true ) );
$kept = draw( array( 'wpcpm_impact_show' => 'with', 'wpcpm_impact_find' => 'made-up' ) );
ck( 'and says where it looked', has( draw( array( 'wpcpm_impact_show' => 'with', 'wpcpm_impact_find' => 'nobody' ) ), 'No mentor matches. Searched for &quot;nobody&quot; under With students. None under All either.' ), true );
ck( 'one that All holds: how many, with the way there and the words kept', 1 === preg_match( '#Searched for &quot;made-up&quot; under Inactive\. <a href="[^"]*wpcpm_impact_find=made-up[^"]*">Show 1 under All</a>#', draw( array( 'wpcpm_impact_show' => 'inactive', 'wpcpm_impact_find' => 'made-up' ) ) ), true );
ck( 'a name with an ampersand stays whole in every address the list writes', substr_count( draw( array( 'wpcpm_impact_find' => 'Smith & Co' ) ), 'wpcpm_impact_find=Smith%20%26%20Co' ) > 0, true );
ck( 'a find that matches: its row, the words kept in the field and in every choice\'s and heading\'s address, the row\'s counts as they were', array( array_column( table_rows( $kept ), 0 ), has( $kept, 'value="made-up"' ), substr_count( $kept, 'wpcpm_impact_find=made-up' ), pages_row( $kept ) === pages_row( $page ) ), array( array( 'Made-up Mentor' ), true, 16, true ) );

// ------------------------------------------------------------------ nothing to draw
echo "--- nothing to draw\n";
$GLOBALS['report'] = array( 'source' => 'unavailable' );
$down              = draw();
ck( 'not counted: the head, one line, no row of pages, no table, no form', array( pages_row( $down ), has( $down, '<p class="wpcpm-head__title">Mentor impact</p>' ), has( $down, 'The mentor impact figures could not be counted just now. PHP&#039;s error log says where.' ), substr_count( $down, '<table' ), substr_count( $down, '<form' ), has( $down, 'wpcpm-head__lede' ) ), array( array(), true, true, 0, 0, false ) );
$GLOBALS['report'] = array( 'source' => 'copies' );
ck( 'the copies in charge: the dashboard never draws the view, and asked directly it draws nothing', draw(), '' );
$GLOBALS['report'] = array( 'source' => 'record', 'built' => 1, 'mentoring' => array( 'mentored' => 0, 'now' => 0, 'graduates' => 0 ), 'totals' => array( 'median' => null ) + array_fill_keys( array( 'active', 'active_not_listed', 'inactive', 'with_students', 'without_students', 'over_five', 'largest', 'with_a_graduate', 'no_active_mentor', 'naming_none', 'naming_inactive', 'naming_no_record', 'not_started', 'of_no_record', 'graduates_of_no_record' ), 0 ), 'rows' => array(), 'areas' => array() );
$empty             = draw();
$empty_figures     = draw( array( 'wpcpm_page' => 'figures' ) );
ck( 'nobody in the record: zeros, None for the median, No mentor matches', array( has( $empty, '0 active mentors; 0 students with a mentor now.' ), has( $empty, 'No mentor matches.' ), substr_count( $empty, '<table' ), figures( $empty_figures )['Mentors'][0], figures( $empty_figures )['Mentors'][1], figures( $empty_figures )['Mentors'][3][3][1], filter_counts( $empty )['all'] ), array( true, true, 0, '0', '', 'None', array( 'All', '0' ) ) );
ck( 'with no area Areas is not in the row, and its address opens Mentors', array( array_column( array_slice( pages_row( $empty ), 1 ), 0 ), array_column( array_slice( pages_row( $empty ), 1 ), 1 ), page_shown( draw( array( 'wpcpm_page' => 'areas' ) ) ) ), array( array( 'Mentors', 'Figures' ), array( '0', '' ), 'Mentors' ) );
$GLOBALS['report'] = array( 'totals' => array( 'active' => 1 ) + $base_report['totals'], 'mentoring' => array( 'now' => 1 ) + $base_report['mentoring'] ) + $base_report;
ck( 'one active mentor: "1 active mentor; 1 students with a mentor now." takes the singular of the mentors', has( draw(), '<p class="wpcpm-head__lede">1 active mentor; 1 students with a mentor now.</p>' ), true );

// A report of the wrong shape, as a filter or a later change could hand one: nothing is printed as it came, no warning.
$warned = array();
set_error_handler(
	static function ( $no, $text, $file, $line ) use ( &$warned ) {
		$warned[] = $text . ' at ' . basename( $file ) . ':' . $line;

		return true;
	}
);
$GLOBALS['report']     = array(
	'source'    => 'record',
	'mentoring' => 'none',
	'totals'    => array( 'active' => '2', 'inactive' => '1<b>', 'median' => 'x', 'largest' => array() ),
	'rows'      => array( 'not a row', array( 'name' => 'No key' ), array( 'key' => 'mZ' ), array( 'key' => 'mY', 'name' => array( 'x' ), 'state' => 7, 'now' => '3', 'since' => 'soon', 'user_id' => '41' ) ),
	'areas'     => array( 'not an area', array( 'mentors' => 3 ), array( 'name' => 'Lone', 'mentors' => 'many' ) ),
);
$GLOBALS['engagement'] = array( 'rows' => array( 'not a row', array( 'calls_held' => 1 ), array( 'id' => 41, 'calls_held' => '4', 'notes' => array() ) ) );
$odd                   = draw();
$odd_figures           = figures( draw( array( 'wpcpm_page' => 'figures' ) ) );
$odd_areas             = draw( array( 'wpcpm_page' => 'areas' ) );
ck( 'a report of the wrong shape: a digit string is its number and anything else is zero, a row for each entry with a key, an area for each entry with a name, and no warning', array(
	$warned,
	has( $odd, '<b>' ),
	has( $odd, '2 active mentors; 0 students with a mentor now.' ),
	array( $odd_figures['To date'][3][1][1], $odd_figures['Mentors'][3][2][1], $odd_figures['Mentors'][3][3][1] ),
	array_column( array_slice( pages_row( $odd ), 1 ), 1 ),
	table_rows( $odd ),
	table_rows( $odd_areas ),
), array(
	array(),
	false,
	true,
	array( '0', '0', 'None' ),
	array( '2', '', '1' ),
	array(
		array( 'mZ', 'Inactive', '0', '0', '0', '0', '0', '', '', '' ),
		array( 'mY', 'Inactive', '3', '0', '0', '0', '0', '4', '0', '0' ),
	),
	array( array( 'Lone', '0', 'No: fewer than five mentors' ) ),
) );
$GLOBALS['report']     = array( 'source' => 'record' );
$GLOBALS['engagement'] = 'none';
$bare                  = draw();
$bare_figures          = figures( draw( array( 'wpcpm_page' => 'figures' ) ) );
ck( 'a report with its source alone: the figures at zero, no row, no areas, and no warning', array( $warned, substr_count( $bare, '<table' ), $bare_figures['To date'][0], array_column( array_slice( pages_row( $bare ), 1 ), 0 ), has( $bare, 'No mentor matches.' ), has( $bare, '0 active mentors; 0 students with a mentor now.' ) ), array( array(), 0, '0', array( 'Mentors', 'Figures' ), true, true ) );
restore_error_handler();
$GLOBALS['report']     = $base_report;
$GLOBALS['engagement'] = array( 'rows' => array( array( 'id' => 41, 'calls_held' => 6, 'sessions_held' => 2, 'notes' => 9 ), array( 'id' => 43, 'calls_held' => 0, 'sessions_held' => 0, 'notes' => 0 ) ), 'summary' => array() );

// ------------------------------------------------------------------ who sees it, and when
echo "--- who sees it, and when\n";
$GLOBALS['report_calls'] = 0;
ck( 'a viewer who does not manage the program gets nothing, and the report is not read for them', array( draw( array(), 31 ), $GLOBALS['report_calls'] ), array( '', 0 ) );
ck( 'shown() follows the record', array( WPCPM_Mentor_Impact_View::shown(), ( static function () { $GLOBALS['on_site'] = false; return WPCPM_Mentor_Impact_View::shown(); } )() ), array( true, false ) );
$GLOBALS['on_site'] = true;
$GLOBALS['uid'] = 7;
$_GET           = array();
ob_start();
WPCPM_Mentor_Impact_View::render();
$frameless = (string) ob_get_clean();
ck( 'with no frame: the same view with no page name and no messages', $frameless === str_replace( array( '<div class="frame-messages">MESSAGES</div>', WPCPM_UI::head_row( 'Administrator Dashboard' ) ), array( '', WPCPM_UI::head_row( '' ) ), $page ), true );

// ------------------------------------------------------------------ layout cases
echo "--- layout cases\n";
$cases = array(
	'All'                  => draw(),
	'Figures'              => draw( array( 'wpcpm_page' => 'figures' ) ),
	'Areas'                => draw( array( 'wpcpm_page' => 'areas' ) ),
	'With a graduate'      => draw( array( 'wpcpm_impact_show' => 'graduate' ) ),
	'a find with no match' => draw( array( 'wpcpm_impact_find' => 'nobody' ) ),
);
$GLOBALS['report']     = array( 'source' => 'unavailable' );
$cases['not counted']  = draw();
// A hundred made-up letters with no break: nobody's name.
$long                  = str_repeat( 'Abcdefghij', 10 );
$GLOBALS['report']     = array( 'rows' => array_merge( array( $row( 'mL', $long, 'active', 131, 140, 5, 4, 41 ) ), $base_report['rows'] ) ) + $base_report;
$cases['a long unbroken name'] = draw();
ck( 'seven cases, the long name broken at the parts\' break points and never cut', array( count( $cases ), 1 === preg_match( '#<wbr>#', $cases['a long unbroken name'] ), has( str_replace( '<wbr>', '', $cases['a long unbroken name'] ), $long ), strlen( $long ) ), array( 7, true, true, 100 ) );
$GLOBALS['report'] = $base_report;

echo "\n=== Sorted, on pages, as a file (1.123.137) ===\n";
$GLOBALS['engagement'] = array( 'rows' => array( array( 'id' => 901, 'calls_held' => 2, 'sessions_held' => 0, 'notes' => 7 ), array( 'id' => 903, 'calls_held' => 9, 'sessions_held' => 1, 'notes' => 0 ) ) );
$GLOBALS['report']     = array( 'rows' => array(
	$row( 'mC', 'Mentor Cee', 'active', 9, 12, 1, 0, 903 ),
	$row( 'mA', 'mentor Ada', 'inactive', 3, 30, 5, 1, 901 ),
	$row( 'mB', 'Mentor Bob', 'active', 0, 2, 0, 2, 0 ),
) ) + $base_report;
$mentors = static function ( $html ) { return table_rows( $html ); };
$order   = static function ( array $get ) use ( $mentors ) { return array_column( $mentors( draw( $get ) ), 0 ); };
ck( 'it opens as before, by students in the program, the most first', $order( array() ), array( 'Mentor Cee', 'mentor Ada', 'Mentor Bob' ) );
ck( 'by name both ways, whatever the case; by a number; by state', array( $order( array( 'wpcpm_impact_sort' => 'mentor' ) ), $order( array( 'wpcpm_impact_sort' => 'mentor', 'wpcpm_impact_dir' => 'desc' ) ), $order( array( 'wpcpm_impact_sort' => 'to_date', 'wpcpm_impact_dir' => 'desc' ) ), $order( array( 'wpcpm_impact_sort' => 'state' ) ) ), array( array( 'mentor Ada', 'Mentor Bob', 'Mentor Cee' ), array( 'Mentor Cee', 'Mentor Bob', 'mentor Ada' ), array( 'mentor Ada', 'Mentor Cee', 'Mentor Bob' ), array( 'Mentor Cee', 'Mentor Bob', 'mentor Ada' ) ) );
ck( 'by calls, a mentor whose figure is blank comes last both ways', array( $order( array( 'wpcpm_impact_sort' => 'calls' ) ), $order( array( 'wpcpm_impact_sort' => 'calls', 'wpcpm_impact_dir' => 'desc' ) ) ), array( array( 'mentor Ada', 'Mentor Cee', 'Mentor Bob' ), array( 'Mentor Cee', 'mentor Ada', 'Mentor Bob' ) ) );
$sorted = draw( array( 'wpcpm_impact_show' => 'with', 'wpcpm_impact_find' => 'mentor', 'wpcpm_impact_sort' => 'notes', 'wpcpm_impact_dir' => 'desc' ) );
ck( 'every heading sorts and keeps the filter and the words; the one sorted by says so; Sort by holds each column', array(
	substr_count( $sorted, 'class="wpcpm-ui-sort' ) >= 10,
	1 === preg_match( '#aria-sort="descending"[^>]*><a class="[^"]*" href="[^"]*wpcpm_impact_show=with[^"]*wpcpm_impact_find=mentor[^"]*wpcpm_impact_sort=notes#', $sorted ),
	has( $sorted, 'id="wpcpm-mentor-impact-sort"' ),
	1 === preg_match( '#wpcpm-ui-filter.*?href="[^"]*wpcpm_impact_sort=notes[^"]*wpcpm_impact_dir=desc#s', $sorted ),
), array( true, true, true, true ) );
$many = array();
foreach ( range( 1, 60 ) as $n ) { $many[] = $row( sprintf( 'm%03d', $n ), sprintf( 'Mentor %03d', $n ), 'active', 100 - $n, 100, 0, 0, 0 ); }
$GLOBALS['report'] = array( 'rows' => $many ) + $base_report;
$first = draw();
$two   = draw( array( 'wpcpm_impact_page' => '2', 'wpcpm_impact_rows' => '50' ) );
ck( 'twenty a page, fifty when asked, with the pages and the count', array( count( $mentors( $first ) ), count( $mentors( $two ) ), has( $first, '60 mentors' ), 1 === preg_match( '#href="[^"]*wpcpm_impact_page=2#', $first ) ), array( 20, 10, true, true ) );
ck( 'each of the list\'s addresses comes back to its place under the row of pages, as before the split: a heading, a choice, a page, a chosen word and the form', array(
	substr_count( $sorted, '<div id="wpcpm-mentor-impact-list">' ),
	preg_match_all( '~href="[^"]*wpcpm_impact_[^"]*"~', $sorted, $impact_hrefs ),
	array_filter( $impact_hrefs[0], static function ( $href ) { return '#wpcpm-mentor-impact-list"' !== substr( $href, -26 ); } ),
	1 === preg_match( '~<form method="get" action="[^"]*#wpcpm-mentor-impact-list" role="search">~', $sorted ),
	1 === preg_match( '~wpcpm_impact_page=2[^"]*#wpcpm-mentor-impact-list"~', $first ),
), array( 1, count( $impact_hrefs[0] ), array(), true, true ) );
ck( 'the search, Sort by and Show are one row of fields, as on the Mentors view, and the word chosen can be taken off', array(
	1 === preg_match( '~<div class="wpcpm-ui-narrow".*?name="wpcpm_impact_find".*?name="wpcpm_impact_sort".*?<div class="wpcpm-ui-narrow__send">.*?Show~s', $sorted ),
	has( $sorted, 'wpcpm-ui-chosen' ), has( $first, 'wpcpm-ui-chosen' ),
), array( true, true, false ) );
ck( 'the file is asked for with what the list holds: the filter, the words and the sort', 1 === preg_match( '#name="action" value="wpcpm_mentor_impact_csv".*name="wpcpm_impact_show" value="with".*name="wpcpm_impact_find" value="mentor".*name="wpcpm_impact_sort" value="notes".*name="wpcpm_impact_dir" value="desc".*Download as CSV#s', $sorted ), true );
$GLOBALS['report'] = array( 'rows' => array( $row( 'mA', 'mentor Ada', 'inactive', 3, 30, 5, 1, 901 ), $row( 'mB', '', 'active', 0, 2, 0, 2, 0 ) ) ) + $base_report;
$_GET = array();
ck( 'the file: the table\'s columns, figures as numbers, blanks kept blank, a mentor with no name by their key', WPCPM_Mentor_Impact_View::matrix(), array(
	array( 'Mentor', 'State', 'In the program', 'To date', 'Graduated', 'Left', 'Schools', 'Calls', 'Group sessions', 'Notes' ),
	array( 'mentor Ada', 'Inactive', '3', '30', '5', '1', '1', '2', '0', '7' ),
	array( 'mB', 'Active', '0', '2', '0', '2', '1', '', '', '' ),
) );
$GLOBALS['report'] = $base_report;
ck( 'on a site with plain addresses the search brings the dashboard\'s page, or it would open the site\'s home page', wpcpm_test_search_fields( wpcpm_test_on_plain_addresses( static function () { return draw(); } ) ), array( 'page_id' => '42', 'wpcpm_view' => 'mentor-impact', 'wpcpm_impact_show' => 'all' ) );

if ( function_exists( 'wpcpm_layout_keep' ) ) {
	foreach ( $cases as $name => $html ) {
		wpcpm_layout_keep( 'Mentor impact view: ' . $name, $html, 'administrator/mentors' );
	}
}

echo "\n" . ( 0 === $fail ? "ALL PASS ($total checks)" : "$fail FAILED ($total checks)" ) . "\n";
exit( 0 === $fail ? 0 : 1 );
