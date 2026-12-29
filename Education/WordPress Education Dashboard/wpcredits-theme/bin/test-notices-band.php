<?php
/**
 * Where a header notice of the WPCredits Program Manager stands (theme 1.32.35): one band under the
 * WordPress.org bar on every page, and never on the page the notice opens.
 *
 * Run from the theme root:  php bin/test-notices-band.php
 *
 * @package WPCredits_Theme
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require __DIR__ . '/stubs/hub-wp.php';

$fail  = 0;
$total = 0;

/**
 * One check.
 *
 * @param string $label    What is asked.
 * @param mixed  $actual   What happened.
 * @param mixed  $expected What should have happened.
 */
function ck( $label, $actual, $expected ) {
	global $fail, $total;
	++$total;
	$ok = $actual === $expected;
	if ( ! $ok ) {
		++$fail;
	}
	echo $ok ? 'ok   ' : 'FAIL ', $label, "\n";
	if ( ! $ok ) {
		echo '       got      ', json_encode( $actual ), "\n       expected ", json_encode( $expected ), "\n";
	}
}

/**
 * Core's url_to_postid(), near enough: the post a permalink or a short address of this site opens, the
 * front page for the site's own address, and 0 for anything else.
 *
 * @param string $url The address.
 * @return int
 */
function url_to_postid( $url ) {
	$host = parse_url( $url, PHP_URL_HOST );
	if ( ( is_string( $host ) && 'site.example' !== $host ) || preg_match( '/^(mailto|tel):/', $url ) ) {
		return 0;
	}
	if ( preg_match( '#[?&](p|page_id|attachment_id)=(\d+)#', $url, $short ) ) {
		return (int) $short[2];
	}
	$path = trim( (string) parse_url( $url, PHP_URL_PATH ), '/' );
	return '' === $path && is_string( $host ) ? 1 : (int) array_search( $path, $GLOBALS['addresses'], true );
}

/** The plugin's class, as the theme meets it: the notices for this reader, and the markup of those left. */
class WPCPM_Notices {
	/** @var array<string, string> */
	public static $for_reader = array();
	/** @var int */
	public static $asked = 0;
	/** The plugin's own place, in the page's content. */
	public static function prepend( $content ) { return self::markup() . $content; }
	/** @return string */
	public static function markup() {
		++self::$asked;
		$out = '';
		foreach ( apply_filters( 'wpcpm_current_notices', self::$for_reader ) as $slug => $body ) {
			$out .= '<div class="wpcpm-notices__item wpcpm-notices__item--' . $slug . '">' . $body . '</div>';
		}
		return '' === $out ? '' : '<div class="wpcpm-notices">' . $out . '</div>';
	}
}

$GLOBALS['addresses'] = array(
	7 => '2026/12/28/new-look',
	8 => 'student-guide',
);
$bar     = '<header class="has-display-contents wp-block-template-part">Bar</header>';
$part    = static function ( $slug ) { return array( 'blockName' => 'core/template-part', 'attrs' => array( 'slug' => $slug ) ); };
$student = '<p>A new look. <a href="https://site.example/2026/12/28/new-look/">See what is new</a>.</p>';

// The plugin hooks its own place before the theme loads.
add_filter( 'the_content', array( 'WPCPM_Notices', 'prepend' ), 5 );
require WPCREDITS_THEME_DIR . 'inc/notices.php';

/**
 * One request: the bar, then the site's header, then the page's content.
 *
 * @param array<string, string> $notices The reader's notices.
 * @param int                   $page    The page's ID; 0 for a page that is not one post or page.
 * @param string                $first   The first template part's slug.
 * @param bool                  $placed  Whether the plugin places the notices itself.
 * @return string[] What each of the three printed.
 */
$visit = static function ( array $notices, $page, $first = 'wporg-header', $placed = true ) use ( $bar, $part ) {
	WPCPM_Notices::$for_reader = $notices;
	WPCPM_Notices::$asked      = 0;
	$GLOBALS['request']['id']       = $page;
	$GLOBALS['request']['singular'] = $page > 0;
	$GLOBALS['hooks']['the_content'] = $placed ? array( array( array( 'WPCPM_Notices', 'prepend' ), 5, 1 ) ) : array();
	unset( $GLOBALS['hooks']['wpcpm_current_notices'] );
	return array(
		apply_filters( 'render_block_core/template-part', $bar, $part( $first ) ),
		apply_filters( 'render_block_core/template-part', '<div>Site header</div>', $part( 'header' ) ),
		apply_filters( 'the_content', '<p>Text.</p>' ),
	);
};
$band = static function ( $body, $slug = 'student' ) { return '<div class="wpcpm-notices"><div class="wpcpm-notices__item wpcpm-notices__item--' . $slug . '">' . $body . '</div></div>'; };

ck( 'on a page the band follows the WordPress.org bar, and the page\'s content holds none', $visit( array( 'student' => $student ), 8 ), array( $bar . $band( $student ), '<div>Site header</div>', '<p>Text.</p>' ) );
ck( 'and on a page that is not one post or page, such as the homepage\'s list', $visit( array( 'student' => $student ), 0 ), array( $bar . $band( $student ), '<div>Site header</div>', '<p>Text.</p>' ) );
ck( 'with no notice for the reader nothing is added', $visit( array(), 8 ), array( $bar, '<div>Site header</div>', '<p>Text.</p>' ) );
ck( 'on a page without the WordPress.org bar the notice keeps the plugin\'s own place', $visit( array( 'student' => $student ), 8, 'other' ), array( $bar, '<div>Site header</div>', $band( $student ) . '<p>Text.</p>' ) );
ck( 'on the page the notice opens it is not shown at all', $visit( array( 'student' => $student ), 7 ), array( $bar, '<div>Site header</div>', '<p>Text.</p>' ) );

$other = '<p>For mentors. <a href="https://site.example/2026/12/28/for-mentors/">See what is new</a>.</p>';
ck( 'another notice stays there', $visit( array( 'student' => $student, 'mentor' => $other ), 7 )[0], $bar . $band( $other, 'mentor' ) );
foreach ( array(
	'a card the address names'  => 'https://site.example/2026/12/28/new-look/?wpcpm_student_view=5',
	'a section'                 => 'https://site.example/2026/12/28/new-look/#what',
	'no slash at the end'       => 'https://site.example/2026/12/28/new-look',
	'an address from the root'  => '/2026/12/28/new-look/',
	'the short address'         => 'https://site.example/?p=7',
) as $case => $href ) {
	ck( "the page's own address is known with $case", $visit( array( 'student' => '<p><a href="' . $href . '">See</a></p>' ), 7 )[0], $bar );
}
foreach ( array(
	'no link'                     => '<p>The site is slow today.</p>',
	'a link elsewhere too'        => $student . '<p><a href="https://site.example/student-guide/">Student guide</a></p>',
	'the same path on another site' => '<p><a href="https://elsewhere.example/2026/12/28/new-look/">See</a></p>',
	'a link without an address'   => '<p><a name="x">See</a></p>',
	'a mail address'              => '<p><a href="mailto:program@example.org">Write to us</a></p>',
) as $case => $body ) {
	ck( "a notice with $case stays on the page", $visit( array( 'student' => $body ), 7 )[0], $bar . $band( $body ) );
}

$short = '<p><a href="https://site.example/?p=7">See</a></p>';
ck( 'on the homepage a notice with another post\'s short address stays', $visit( array( 'student' => $short ), 1 )[0], $bar . $band( $short ) );
ck( 'where another part of the site places the notices, nothing is added', $visit( array( 'student' => $student ), 8, 'wporg-header', false ), array( $bar, '<div>Site header</div>', '<p>Text.</p>' ) );
$visit( array( 'student' => $student ), 7, 'wporg-header', false );
ck( 'and that part gets every notice, on the page it opens too', WPCPM_Notices::markup(), $band( $student ) );

$css = (string) file_get_contents( WPCREDITS_THEME_DIR . 'style.css' );
ck( 'the band is dressed by the sheet every page loads, above the plugin\'s own sheet, whichever comes last', array( preg_match( '/^\.wpcpm-notices \.wpcpm-notices__item \{[^}]*background: var\( --wpc-amber-tint \);[^}]*border-left: 0;/ms', $css ), preg_match( '/^\.wpcpm-notices__item/m', $css ) ), array( 1, 0 ) );
ck( 'the band\'s words are centered in the window, as the band spans it, in even lines (the owner, 29 December 2026)', preg_match( '/^\.wpcpm-notices \.wpcpm-notices__item \{[^}]*text-align: center;[^}]*text-wrap: balance;/ms', $css ), 1 );
ck( 'and flush under the bar, without core\'s gap between two blocks of the page', preg_match( '/^\.wp-site-blocks > \.wpcpm-notices \{\s*margin-block-start: 0;/m', $css ), 1 );
$without = array();
foreach ( glob( WPCREDITS_THEME_DIR . 'templates/*.html' ) as $file ) {
	$text = (string) file_get_contents( $file );
	$at   = strpos( $text, '"slug":"wporg-header"' );
	if ( false === $at || 1 !== substr_count( $text, '"slug":"wporg-header"' ) || $at > ( strpos( $text, 'wp:post-content' ) ?: PHP_INT_MAX ) ) {
		$without[] = basename( $file );
	}
}
ck( 'every template has the bar once, before the page\'s content', $without, array() );
ck( 'functions.php loads the file', 1 === preg_match( "#get_theme_file_path\( 'inc/notices\.php' \)#", (string) file_get_contents( WPCREDITS_THEME_DIR . 'functions.php' ) ), true );

echo $fail ? "\n$fail of $total checks failed\n" : "\nALL PASS ($total checks)\n";
exit( $fail ? 1 : 0 );
