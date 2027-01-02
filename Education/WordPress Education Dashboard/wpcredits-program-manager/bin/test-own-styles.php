<?php
/**
 * Each dashboard loads its own stylesheets and the shared ones, and they stay within a limit (1.123.180).
 *
 * Until 1.123.180 the theme loaded every dashboard's sheet on every dashboard, so a page could wear a rule that stood in
 * another dashboard's sheet and nobody saw it. Now it can't, and two things are held here:
 *
 * - what shared code prints is dressed in a sheet every dashboard loads;
 * - the report form has a sheet of its own, asked for where the form is drawn and nowhere else, and the Sponsor
 *   Dashboard does not load the Administrator Dashboard's;
 * - what a page downloads in styles has a limit, as sent (compressed). A change that needs more raises the number here,
 *   on purpose and in sight. When a sheet shrinks for good, lower it.
 *
 * Run from the repository root:  php bin/test-own-styles.php
 *
 * @package WPCredits_Program_Manager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$root  = dirname( __DIR__ ) . '/';
$fail  = 0;
$total = 0;

function ck( $label, $got, $want ) {
	global $fail, $total;
	++$total;
	$ok    = $got === $want;
	$fail += $ok ? 0 : 1;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n" . ( $ok ? '' : '       got:  ' . var_export( $got, true ) . "\n       want: " . var_export( $want, true ) . "\n" );
}

/** A sheet without its comments. */
function sheet( $name ) {
	static $read = array();
	if ( ! isset( $read[ $name ] ) ) {
		$read[ $name ] = (string) preg_replace( '#/\*.*?\*/#s', '', (string) file_get_contents( $GLOBALS['root'] . 'assets/css/' . $name . '.css' ) );
	}

	return $read[ $name ];
}

/** The classes a sheet dresses by themselves, with no other class in the selector: `.a`, `.a:hover`, `.a::before`. */
function plain( $name ) {
	preg_match_all( '/([^{}]+)\{/', sheet( $name ), $rules );
	$out = array();
	foreach ( $rules[1] as $list ) {
		foreach ( explode( ',', $list ) as $selector ) {
			if ( preg_match( '/^\.(wpcpm-[\w-]+)(?:::?[a-z-]+(?:\([^)]*\))?)*$/', trim( $selector ), $m ) ) {
				$out[ $m[1] ] = true;
			}
		}
	}

	return array_keys( $out );
}

// The sheets every dashboard loads, and each dashboard's own on top of them.
$shared = array( 'parts', 'dashboard', 'dashboard-frame' );
$pages  = array(
	'the Administrator Dashboard'              => array( array( 'administrator' ), 72 ),
	'the Institution Dashboard'                => array( array( 'institution' ), 74 ),
	'the Sponsor Dashboard'                    => array( array( 'sponsor' ), 74 ),
	'the Mentor Report Card, My students'      => array( array( 'triage', 'report-form' ), 76 ),
	'the Mentor Report Card, Calls'            => array( array( 'calendar' ), 73 ),
	'the Student Report Card, the Report form' => array( array( 'student', 'report-form' ), 81 ),
	'the Student Report Card, My mentor'       => array( array( 'student', 'calendar' ), 82 ),
);

echo "=== What shared code prints is dressed where every dashboard finds it ===\n";

$everywhere = array();
foreach ( $shared as $name ) {
	$everywhere = array_merge( $everywhere, plain( $name ) );
}
$only = array();
foreach ( array( 'student', 'institution', 'administrator', 'sponsor', 'triage', 'calendar', 'report-form' ) as $name ) {
	foreach ( array_diff( plain( $name ), $everywhere ) as $class ) {
		$only[ $class ][] = $name . '.css';
	}
}
// A card's own class, which shared code prints for the one dashboard it is named after.
$named  = array( 'wpcpm-administrator__card', 'wpcpm-sponsor__card', 'wpcpm-sponsor__row-action' );
$astray = array();
foreach ( array( 'class-wpcpm-dashboard-card', 'class-wpcpm-dashboards', 'class-wpcpm-form-errors', 'class-wpcpm-ui', 'class-wpcpm-resources', 'class-wpcpm-dashboard-frame', 'class-wpcpm-report-card-frame', 'class-wpcpm-notices' ) as $file ) {
	$path = $root . 'includes/' . $file . '.php';
	ck( $file . ' is there', is_file( $path ), true );
	$code = is_file( $path ) ? (string) file_get_contents( $path ) : '';
	foreach ( $only as $class => $sheets ) {
		if ( ! in_array( $class, $named, true ) && preg_match( '/(?<![\w-])' . preg_quote( $class, '/' ) . '(?![\w-])/', $code ) ) {
			$astray[] = $class . ', printed by ' . $file . ', stands only in ' . implode( ' and ', $sheets );
		}
	}
}
ck( 'no class of the shared parts, the cards, the frame, the notices or a refused form waits for one dashboard\'s sheet', $astray, array() );
ck( 'what several dashboards print stands in dashboard.css', array_values( array_diff( array( 'wpcpm-student__note', 'wpcpm-student__heading', 'wpcpm-button--secondary', 'wpcpm-overview__quiet', 'wpcpm-sponsor__state', 'wpcpm-updates', 'wpcpm-updates__item', 'wpcpm-updates__link', 'wpcpm-updates__date' ), plain( 'dashboard' ) ) ), array() );

echo "\n=== One sheet per thing ===\n";

// The report form, the feedback forms and the hours' box, which one sheet dresses. The three rules of a plain field
// stand in both: the calendar's pages have fields too.
$form  = '/^wpcpm-(?:report|hours|proofs|rating|richtext|repeat|feedback)(?:_|-|$)/';
$named_in = static function ( $name ) use ( $form ) {
	preg_match_all( '/\.(wpcpm-[\w-]+)/', (string) preg_replace( '/\{[^{}]*\}/', '{}', sheet( $name ) ), $found );
	return array_values( array_unique( array_filter( $found[1], static function ( $class ) use ( $form ) { return 1 === preg_match( $form, $class ); } ) ) );
};
ck( 'the calendar\'s sheet dresses nothing of the report form', $named_in( 'calendar' ), array() );
ck( 'the form\'s own does', array_values( array_intersect( array( 'wpcpm-report__group', 'wpcpm-report__teams', 'wpcpm-hours' ), $named_in( 'report-form' ) ) ), array( 'wpcpm-report__group', 'wpcpm-report__teams', 'wpcpm-hours' ) );

$asks = array();
foreach ( array_merge( (array) glob( $root . 'includes/*.php' ), (array) glob( $root . 'includes/*/*.php' ) ) as $path ) {
	$times = substr_count( (string) file_get_contents( $path ), 'WPCPM_Student_Report_Form::enqueue_style();' );
	if ( $times ) {
		$asks[ basename( $path, '.php' ) ] = $times;
	}
}
ksort( $asks );
ck(
	'it is asked for where the form, its feedback or its hours are drawn, and nowhere else',
	$asks,
	array(
		'class-wpcpm-institution-student-view' => 1,
		'class-wpcpm-mentors-dashboard'        => 1,
		'class-wpcpm-students-dashboard'       => 2,
		'class-wpcpm-track-builder'            => 1,
		'class-wpcpm-track-publish-view'       => 1,
	)
);

$sponsors = (string) file_get_contents( $root . 'includes/modules/class-wpcpm-sponsors-dashboard.php' );
preg_match( '#assets/css/sponsor\.css\',\s*array\(([^)]*)\)#', $sponsors, $stands_on );
ck( 'the Sponsor Dashboard\'s sheet stands on the shared one alone', trim( $stands_on[1] ?? '' ), 'WPCPM_Mentors_Dashboard::STYLE' );
ck( 'and the page asks for no sheet of the Administrator Dashboard', substr_count( $sponsors, 'WPCPM_Administrators_Dashboard::STYLE' ), 0 );

echo "\n=== What the shared scripts put on ===\n";

/** Whether a sheet names a class in any selector. */
function names_it( $name, $class ) {
	return 1 === preg_match( '/\.' . preg_quote( $class, '/' ) . '(?![\w-])[^{}]*\{/', sheet( $name ) );
}

/** The classes a script puts on, in the three ways a script does it. */
function put_on( $code ) {
	preg_match_all( '/(?:classList\.(?:add|toggle)\(|className\s*\+?=|setAttribute\(\s*\'class\',)\s*\'([^\']+)\'/', $code, $put );

	return array_values( array_unique( array_filter( explode( ' ', implode( ' ', $put[1] ) ) ) ) );
}

/** What a sheet says of one selector: every rule that lists it, joined. */
function says( $name, $selector ) {
	preg_match_all( '/([^{}]+)\{([^{}]*)\}/', sheet( $name ), $rules, PREG_SET_ORDER );
	$out = '';
	foreach ( $rules as $rule ) {
		$out .= in_array( $selector, array_map( 'trim', explode( ',', $rule[1] ) ), true ) ? $rule[2] : '';
	}

	return trim( (string) preg_replace( '/\s+/', ' ', $out ) );
}

// The scripts every dashboard loads, and the classes they put on by themselves: no page's code names those.
$late = array();
$puts = array();
foreach ( array( 'forms', 'parts', 'dashboard-open', 'dashboard-frame', 'copy', 'switcher', 'presence' ) as $script ) {
	$path = $root . 'assets/js/' . $script . '.js';
	ck( $script . '.js is there', is_file( $path ), true );
	$puts[ $script ] = put_on( is_file( $path ) ? (string) file_get_contents( $path ) : '' );
	foreach ( $puts[ $script ] as $class ) {
		$at = array_filter( array( 'student', 'institution', 'administrator', 'sponsor', 'triage', 'calendar', 'report-form' ), static function ( $name ) use ( $class ) { return names_it( $name, $class ); } );
		if ( $at && ! array_filter( $shared, static function ( $name ) use ( $class ) { return names_it( $name, $class ); } ) ) {
			$late[] = $class . ', put on by ' . $script . '.js, stands only in ' . implode( ' and ', $at );
		}
	}
}
ck( 'every one that has a look has it in a sheet every dashboard loads', $late, array() );
ck( 'a class set with setAttribute() is read too: the lines of the switcher\'s list', array_values( array_intersect( array( 'wpcpm-dashboard__switcher-option', 'wpcpm-dashboard__switcher-add', 'wpcpm-dashboard__switcher-empty' ), $puts['switcher'] ) ), array( 'wpcpm-dashboard__switcher-option', 'wpcpm-dashboard__switcher-add', 'wpcpm-dashboard__switcher-empty' ) );
ck( 'a form that is being sent is one of them', array( names_it( 'dashboard', 'is-sending' ), names_it( 'calendar', 'is-sending' ), names_it( 'report-form', 'is-sending' ) ), array( true, false, false ) );
ck(
	'its other buttons fade, the one that was pressed does not, and the pointer waits',
	array( says( 'dashboard', '.is-sending' ), says( 'dashboard', '.is-sending button[disabled]' ), says( 'dashboard', '.is-sending input[disabled]' ), says( 'dashboard', '.is-sending button[data-wpcpm-label]' ) ),
	array( 'cursor: progress;', 'cursor: progress; opacity: 0.5;', 'cursor: progress; opacity: 0.5;', 'opacity: 1;' )
);

echo "\n=== Two rules of one weight do not wait for the order of the sheets ===\n";

/** How heavy a selector of classes, attributes and pseudo-classes is. */
function weight( $selector ) {
	return preg_match_all( '/\.[\w-]+|\[[^\]]+\]|(?<!:):(?!:)[a-z-]+/', $selector );
}

// forms.js moves the focus to a page's message; the frame draws a ring around what has the focus.
preg_match( '/([^{}]*:focus-visible)\s*\{[^}]*outline: 2px solid/', sheet( 'dashboard-frame' ), $ring );
foreach ( array( '.wpcpm-errors', '[data-wpcpm-card-message]' ) as $what ) {
	$off = 0;
	preg_match_all( '/([^{}]+)\{\s*outline: none;\s*\}/', sheet( 'dashboard' ), $rules );
	foreach ( explode( ',', implode( ',', $rules[1] ) ) as $selector ) {
		$off = false !== strpos( $selector, $what ) && false !== strpos( $selector, ':focus' ) ? max( $off, weight( $selector ) ) : $off;
	}
	ck( 'a message that got the focus has no ring, whichever sheet comes last: ' . $what, array( weight( $ring[1] ?? '' ), $off > weight( $ring[1] ?? '' ) ), array( 2, true ) );
}

echo "\n=== No names without their rule ===\n";

// A rule taken out with its last name leaves the names before it to the next rule, and a comment hides it.
$cut = array();
foreach ( (array) glob( $root . 'assets/css/*.css' ) as $path ) {
	preg_match_all( '#,\s*/\*.*?\*/\s*[^\s/{}][^{}]*\{#s', (string) file_get_contents( $path ), $found, PREG_OFFSET_CAPTURE );
	foreach ( $found[0] as $one ) {
		$before = (string) strrchr( '}' . substr( (string) file_get_contents( $path ), 0, $one[1] ), '}' );
		if ( false === strpos( $before, '{' ) ) {
			$cut[] = basename( $path ) . ': ' . trim( (string) preg_replace( '/\s+/', ' ', substr( $before, 1, 80 ) ) );
		}
	}
}
ck( 'no comment stands inside a list of selectors', $cut, array() );
ck( 'the lines a school reads over and instead of its students are gray', 1 === preg_match( '/\.wpcpm-roster__read,\s*\.wpcpm-roster__empty\s*\{\s*color: inherit;\s*opacity: 0\.72;/', sheet( 'institution' ) ), true );

echo "\n=== A page's styles stay within their limit, as sent ===\n";

foreach ( $pages as $page => list( $own, $limit ) ) {
	$size = 0;
	foreach ( array_merge( $shared, $own ) as $name ) {
		$size += strlen( (string) gzencode( (string) file_get_contents( $root . 'assets/css/' . $name . '.css' ), 6 ) );
	}
	$size = round( $size / 1024, 1 );
	ck( sprintf( '%s: %.1f KB of at most %d', $page, $size, $limit ), $size <= $limit, true );
}

printf( "\n%s (%d checks)\n", $fail ? sprintf( '%d FAILED', $fail ) : 'ALL PASS', $total );
exit( $fail ? 1 : 0 );
