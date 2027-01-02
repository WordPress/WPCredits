<?php
/**
 * The plugin's sheets print in one order on every page, whichever part of the page asked for its own first.
 *
 * Where two rules weigh the same, the one read later wins: a page whose sheets came in another order would look
 * different for no reason anybody could see. `WPCPM_UI::SHEETS` is the order and `WPCPM_UI::order_styles()` declares
 * it, a dependency at a time. Held here:
 *
 * - every sheet of the front end has its place in the list, and the list names no other;
 * - what a sheet is registered on comes before it in the list, or WordPress would go round in circles;
 * - asked for in any order, a page's sheets print in the list's;
 * - a sheet WordPress cannot print takes no other down with it, nor one that another plugin takes away late;
 * - the rules that moved to another sheet are there, and the report form's sheet stands on the one it builds on;
 * - the layout harness draws the dashboards' sheets in the same order.
 *
 * Run from the repository root:  php bin/test-sheet-order.php
 *
 * @package WPCredits_Program_Manager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );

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

/** WordPress's list of sheets, as far as the order goes: what is registered, what was asked for, and the printing. */
class Sheets {
	public $registered = array();
	public $queue      = array();

	public function add( $handle, array $deps ) {
		$this->registered[ $handle ] = (object) array( 'deps' => $deps );
	}

	/** Asked for by name, or stood on by one that was. */
	public function query( $handle, $status = 'registered' ) {
		if ( 'registered' === $status ) {
			return $this->registered[ $handle ] ?? false;
		}
		$on = $this->queue;
		for ( $i = 0; $i < count( $on ); $i++ ) { // phpcs:ignore Generic.CodeAnalysis.ForLoopWithTestFunctionCall.NotAllowed, Squiz.PHP.DisallowSizeFunctionsInLoops.Found -- It grows.
			$on = array_merge( $on, array_diff( $this->registered[ $on[ $i ] ]->deps ?? array(), $on ) );
		}

		return in_array( $handle, $on, true );
	}

	/** The order they print in: each after what it stands on, and none that stands on a sheet nobody registered. */
	public function printed() {
		$out = array();
		foreach ( $this->queue as $handle ) {
			$this->print_one( $handle, $out, array() );
		}

		return $out;
	}

	private function print_one( $handle, array &$out, array $within ) {
		if ( in_array( $handle, $out, true ) ) {
			return true;
		}
		if ( in_array( $handle, $within, true ) ) {
			throw new RuntimeException( 'Round in circles: ' . implode( ' > ', $within ) . ' > ' . $handle );
		}
		if ( ! isset( $this->registered[ $handle ] ) || array_diff( $this->registered[ $handle ]->deps, array_keys( $this->registered ) ) ) {
			return false;
		}
		foreach ( $this->registered[ $handle ]->deps as $needed ) {
			if ( ! $this->print_one( $needed, $out, array_merge( $within, array( $handle ) ) ) ) {
				return false;
			}
		}
		$out[] = $handle;

		return true;
	}
}

$sheets = new Sheets();
function wp_styles() { return $GLOBALS['sheets']; }

require $root . 'includes/class-wpcpm-ui.php';

echo "=== Every sheet of the front end has its place ===\n";

// The classes' constants, so that a handle or a file named by one can be read.
$code  = array();
$names = array();
foreach ( array_merge( (array) glob( $root . 'includes/*.php' ), (array) glob( $root . 'includes/*/*.php' ) ) as $path ) {
	$text = (string) file_get_contents( $path );
	if ( preg_match( '/^(?:final |abstract )?class (WPCPM_\w+)/m', $text, $class ) ) {
		$code[ $class[1] ] = $text;
		preg_match_all( '/^\tconst (\w+)\s*=\s*\'([^\']*)\';/m', $text, $all, PREG_SET_ORDER );
		foreach ( $all as $one ) {
			$names[ $class[1] . '::' . $one[1] ] = $one[2];
		}
	}
}
$says = static function ( $written, $class ) use ( $names ) {
	$written = trim( $written );

	return "'" === ( $written[0] ?? '' ) ? trim( $written, "'" ) : ( $names[ str_replace( 'self::', $class . '::', $written ) ] ?? '?' . $written );
};

// Each sheet as its class registers it: its handle, its file and what it stands on.
$found = array();
foreach ( $code as $class => $text ) {
	preg_match_all( '/wp_(?:register|enqueue)_style\(\s*([\w:\'-]+),\s*WPCPM_PLUGIN_URL \. ([^,]+),\s*(array\([^)]*\)|[^,]+(?:\(\))?),/', $text, $all, PREG_SET_ORDER );
	foreach ( $all as $one ) {
		$deps = array();
		if ( 0 === strpos( $one[3], 'array(' ) ) {
			$list = $one[3];
		} elseif ( '$deps' === $one[3] ) {
			// Two classes gather what they stand on first, each from the classes that are loaded.
			preg_match_all( '/\$deps(?:\[\])? *= ([^;]+);/', $text, $given );
			$list = implode( ' ', $given[1] );
		} else {
			$list = 'WPCPM_Waiting::register()' === $one[3] ? 'WPCPM_Waiting::HANDLE' : $one[3];
		}
		preg_match_all( '/(?:WPCPM_\w+|self)::[A-Z_]+|\'wpcpm-[\w-]+\'/', $list, $stands_on );
		foreach ( $stands_on[0] as $name ) {
			$deps[] = $says( $name, $class );
		}
		$handle = $says( $one[1], $class );
		$file   = basename( $says( $one[2], $class ), '.css' );

		$found[ $handle ] = array( 'file' => $file, 'deps' => array_values( array_unique( array_merge( $found[ $handle ]['deps'] ?? array(), $deps ) ) ) );
	}
}

// The sheets of wp-admin and the block editor, and the one that is written into a printed agreement: no page has them.
$not_here = array( 'admin', 'track-builder', 'editor', 'agreement-print' );
$files    = array_map( static function ( $path ) { return basename( $path, '.css' ); }, (array) glob( $root . 'assets/css/*.css' ) );
$front    = array_filter( $found, static function ( $sheet ) use ( $not_here ) { return ! in_array( $sheet['file'], $not_here, true ); } );

ck( 'every handle and every file could be read', array_filter( array_merge( array_keys( $found ), array_column( $found, 'file' ), array_merge( ...array_values( array_column( $found, 'deps' ) ) ) ), static function ( $name ) { return '?' === ( $name[0] ?? '?' ); } ), array() );
ck( 'every sheet of the folder is registered by a class, or is one no page has', array_values( array_diff( $files, array_column( $front, 'file' ), $not_here ) ), array() );
ck( 'every sheet of the front end is in the list', array_values( array_diff( array_keys( $front ), WPCPM_UI::SHEETS ) ), array() );
ck( 'and the list names no sheet there is not, and none twice', array( array_values( array_diff( WPCPM_UI::SHEETS, array_keys( $front ) ) ), count( WPCPM_UI::SHEETS ) ), array( array(), count( array_unique( WPCPM_UI::SHEETS ) ) ) );

$place = array_flip( WPCPM_UI::SHEETS );
$late  = array();
foreach ( $front as $handle => $sheet ) {
	foreach ( $sheet['deps'] as $needed ) {
		if ( ! isset( $place[ $needed ], $place[ $handle ] ) || $place[ $needed ] >= $place[ $handle ] ) {
			$late[] = $handle . ' stands on ' . $needed;
		}
	}
}
ck( 'what a sheet is registered on comes before it', $late, array() );

echo "\n=== Asked for in any order, they print in this one ===\n";

/** What a page prints that asked for these, in this order. */
function page( array $asked, array $front, array $missing = array() ) {
	$GLOBALS['sheets'] = new Sheets();
	$GLOBALS['sheets']->add( 'core', array() );
	foreach ( $front as $handle => $sheet ) {
		if ( ! in_array( $handle, $missing, true ) ) {
			$GLOBALS['sheets']->add( $handle, $sheet['deps'] );
		}
	}
	$GLOBALS['sheets']->queue = $asked;
	WPCPM_UI::order_styles();

	return $GLOBALS['sheets']->printed();
}

mt_srand( 54 );
$pages = array(
	'a student\'s report'               => array( 'wpcpm-language', 'wpcpm-student-dashboard', 'wpcpm-dashboard-frame', 'wpcpm-report-form', 'wpcpm-waiting', 'wpcpm-tutor', 'wpcpm-help-center' ),
	'a student\'s events'               => array( 'wpcpm-language', 'wpcpm-student-dashboard', 'wpcpm-dashboard-frame', 'wpcpm-community-events', 'wpcpm-waiting', 'wpcpm-tutor', 'wpcpm-help-center' ),
	'a mentor\'s students'              => array( 'wpcpm-language', 'wpcpm-mentor-dashboard', 'wpcpm-dashboard-frame', 'wpcpm-triage', 'wpcpm-report-form', 'wpcpm-handbook', 'wpcpm-help-center' ),
	'a mentor\'s calls'                 => array( 'wpcpm-language', 'wpcpm-mentor-dashboard', 'wpcpm-dashboard-frame', 'wpcpm-call-calendar', 'wpcpm-handbook', 'wpcpm-help-center' ),
	'a school\'s reports'               => array( 'wpcpm-language', 'wpcpm-institution-dashboard', 'wpcpm-dashboard-frame', 'wpcpm-report-print', 'wpcpm-report-form', 'wpcpm-help-center' ),
	'a sponsor\'s page'                 => array( 'wpcpm-language', 'wpcpm-sponsor-dashboard', 'wpcpm-dashboard-frame', 'wpcpm-help-center' ),
	'the cohorts'                       => array( 'wpcpm-language', 'wpcpm-administrator-dashboard', 'wpcpm-dashboard-frame', 'wpcpm-cohort-timeline', 'wpcpm-help-center' ),
	'a track\'s preview'                => array( 'wpcpm-administrator-dashboard', 'wpcpm-dashboard-frame', 'wpcpm-tracks', 'wpcpm-student-dashboard', 'wpcpm-report-form', 'wpcpm-help-center' ),
	'a public form'                     => array( 'wpcpm-language', 'wpcpm-mentor-application', 'wpcpm-help-center' ),
	'all of them, which no page has'    => WPCPM_UI::SHEETS,
);
foreach ( $pages as $whose => $asked ) {
	$orders = array();
	for ( $i = 0; $i < 40; $i++ ) {
		$mixed = $asked;
		for ( $k = count( $mixed ) - 1; $k > 0; $k-- ) {
			$with                         = mt_rand( 0, $k );
			list( $mixed[ $k ], $mixed[ $with ] ) = array( $mixed[ $with ], $mixed[ $k ] );
		}
		$orders[ implode( ' ', page( $mixed, $front ) ) ] = true;
	}
	$one = explode( ' ', (string) key( $orders ) );
	ck( $whose . ': one order out of forty, the list\'s, with all it asked for', array( count( $orders ), $one === array_values( array_intersect( WPCPM_UI::SHEETS, $one ) ), array_diff( $asked, $one ) ), array( 1, true, array() ) );
}
ck( 'a sheet nobody asked for is not brought along', page( array( 'wpcpm-help-center', 'wpcpm-language' ), $front ), array( 'wpcpm-language', 'wpcpm-help-center' ) );
ck( 'what is not the plugin\'s is left where it is', page( array( 'wpcpm-parts', 'core', 'wpcpm-help-center' ), $front ), array( 'wpcpm-parts', 'core', 'wpcpm-help-center' ) );
ck( 'a sheet nobody registered is not named as the one before: the others print without it', page( array( 'wpcpm-language', 'wpcpm-waiting', 'wpcpm-help-center' ), $front, array( 'wpcpm-waiting' ) ), array( 'wpcpm-language', 'wpcpm-help-center' ) );
ck( 'nor one that stands on it', page( array( 'wpcpm-language', 'wpcpm-tutor', 'wpcpm-help-center' ), $front, array( 'wpcpm-waiting' ) ), array( 'wpcpm-language', 'wpcpm-help-center' ) );
page( WPCPM_UI::SHEETS, $front );
$once = $sheets->registered['wpcpm-help-center']->deps;
WPCPM_UI::order_styles();
ck( 'asked twice, it says the same', $sheets->registered['wpcpm-help-center']->deps, $once );
ck( 'it runs just before the sheets print and after everybody else, so that it names no sheet another plugin takes away at the last moment', substr_count( (string) file_get_contents( $root . 'wpcredits-program-manager.php' ), "add_action( 'wp_print_styles', array( 'WPCPM_UI', 'order_styles' ), PHP_INT_MAX );" ), 1 );

echo "\n=== The rules that moved are in their new sheets ===\n";

/** What a sheet says of one selector, on one line; '' for nothing. */
$rule = static function ( $file, $selector ) use ( $root ) {
	$css = (string) preg_replace( '~/\*.*?\*/~s', '', (string) file_get_contents( $root . 'assets/css/' . $file . '.css' ) );

	return 1 === preg_match( '~^' . preg_quote( $selector, '~' ) . ' \{([^}]*)\}~m', $css, $m ) ? (string) preg_replace( '/\s+/', ' ', $m[1] ) : '';
};
ck( 'the space under a block on the Sponsor Dashboard\'s Tools and resources', strpos( $rule( 'sponsor', '.wpcpm-frame .wpcpm-sponsor--tools > .wpcpm-ui-block' ), ' margin-bottom: 0;' ), 0 );
ck( 'the team\'s icon in an answer of the report form', array_map( static function ( $line ) use ( $rule ) { return false !== strpos( $rule( 'report-form', '.wpcpm-report__check .wpcpm-team__icon' ), $line ); }, array( ' display: inline-flex;', ' font-size: 24px;', ' width: 24px;' ) ), array( true, true, true ) );
ck( 'the box for the hours on My program', array_map( static function ( $line ) use ( $rule ) { return false !== strpos( $rule( 'report-form', '.wpcpm-hours' ), $line ); }, array( ' display: grid;', ' gap: 0.25em;' ) ), array( true, true ) );
ck( 'the report form\'s sheet stands on dashboard.css, which has the colors it uses', array_map( static function ( $handle ) use ( $found ) { return $found[ $handle ]['file'] ?? '?'; }, $found['wpcpm-report-form']['deps'] ?? array() ), array( 'dashboard' ) );

echo "\n=== The layout harness draws them in the same order ===\n";

$by_file = array();
foreach ( $front as $handle => $sheet ) {
	$by_file[ $sheet['file'] ] = $place[ $handle ] ?? -1;
}
preg_match_all( '/label: \'([^\']+)\'[^\n]*\n\s*sheets: \[\.\.\.plugin\(([^)]*)\)/', (string) file_get_contents( $root . 'bin/ui/layout/page.mjs' ), $drawn, PREG_SET_ORDER );
ck( 'its five dashboards were read', count( $drawn ), 5 );
foreach ( $drawn as $one ) {
	preg_match_all( '/\'([^\']+)\'/', $one[2], $named );
	$as_drawn = array_map( static function ( $name ) use ( $by_file ) { return $by_file[ $name ] ?? -1; }, $named[1] );
	$sorted   = $as_drawn;
	sort( $sorted );
	ck( $one[1], array( $as_drawn, in_array( -1, $as_drawn, true ) ), array( $sorted, false ) );
}

printf( "\n%s (%d checks)\n", $fail ? sprintf( '%d FAILED', $fail ) : 'ALL PASS', $total );
exit( $fail ? 1 : 0 );
