<?php
/**
 * The pictures of the Events page (`WPCPM_Community_Events_Art`).
 *
 * What is pinned here and why:
 *
 * - **A screen reader passes them**: whatever they show, the words beside them say.
 * - **Every word in them can be translated**, and its box is as wide as the word: a German one is longer than the English.
 * - **A city of more than 18 characters is left out**: its box would leave the picture.
 * - **The two characters are files**, so that a new drawing replaces one of them; the files are there, and Wapuu's has its
 *   credit.
 * - **A ticket's small drawing never promises more than the title says**: pizza only for a title with pizza.
 *
 * Run from the plugin root:  php bin/test-community-events-art.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_VERSION', '0.0.0' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/plugin/' );

/** What a translation says in place of a word; a word without one stays. */
$GLOBALS['words'] = array();
function __( $text, $domain = '' ) { return $GLOBALS['words'][ $text ] ?? $text; }
function _x( $text, $context, $domain = '' ) { return $GLOBALS['words'][ $text ] ?? $text; }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function esc_url( $url ) { return str_replace( '&', '&#038;', (string) $url ); }

$fail = 0;
$pass = 0;
function ck( $label, $actual, $expected = true ) {
	global $fail, $pass;
	if ( $actual === $expected ) { ++$pass; echo "ok   $label\n"; return; }
	++$fail;
	echo "FAIL $label\n       expected: " . var_export( $expected, true ) . "\n       actual:   " . var_export( $actual, true ) . "\n";
}

$file = WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-community-events-art.php';
if ( ! is_file( $file ) ) {
	echo "FAIL the class WPCPM_Community_Events_Art is not there\n1 FAILURE(S)\n";
	exit( 1 );
}
require_once $file;

/** A picture, checked to be markup that closes what it opens. */
function scene( string $name, array $labels = array() ): string {
	$svg = WPCPM_Community_Events_Art::scene( $name, $labels );
	$dom = new DOMDocument();
	libxml_use_internal_errors( true );
	$GLOBALS['whole'][ $name ] = $dom->loadXML( str_replace( '<svg ', '<svg xmlns="http://www.w3.org/2000/svg" ', $svg ) );
	libxml_clear_errors();
	return $svg;
}
/** The words on the labels of a picture, without the pattern behind them. */
function labels( string $svg ): array {
	$svg = preg_replace( '~<g id="wpcpm-scene-(words|tiny)".*?</g>~s', '', $svg );
	preg_match_all( '~<text[^>]*>(.*?)</text>~s', $svg, $m );
	return array_map( static function ( $t ) { return html_entity_decode( $t, ENT_QUOTES ); }, $m[1] );
}

$all = array(
	'hands'  => array(),
	'city'   => array( 'to' => 'Example City' ),
	'land'   => array( 'from' => 'Riverside', 'to' => 'Meadowton' ),
	'globe'  => array( 'from' => 'You', 'to' => 'Penang' ),
	'laptop' => array( 'from' => 'You' ),
	'stage'  => array(),
	'hill'   => array(),
);

echo "=== The seven pictures ===\n";

$drawn = array();
foreach ( $all as $name => $labels ) {
	$drawn[ $name ] = scene( $name, $labels );
}
ck( 'each is a whole drawing', $GLOBALS['whole'], array_fill_keys( array_keys( $all ), true ) );
ck( 'each is hidden from a screen reader and out of the keyboard\'s way', array_map( static function ( $svg ) { return 1 === preg_match( '/^<svg class="wpcpm-scene"[^>]* aria-hidden="true" focusable="false">/', $svg ); }, $drawn ), array_fill_keys( array_keys( $all ), true ) );
ck( 'the words on them', array_map( 'labels', $drawn ), array(
	'hands'  => array( 'Education', 'Community' ),
	'city'   => array( 'Example City' ),
	'land'   => array( 'Riverside', 'Meadowton' ),
	'globe'  => array( 'You', 'Penang' ),
	'laptop' => array( 'The Owl', 'You', 'No shoes needed' ),
	'stage'  => array(),
	'hill'   => array( 'Not here', 'Nor here' ),
) );
ck( 'an unknown one is no picture', WPCPM_Community_Events_Art::scene( 'nope', array() ), '' );

preg_match_all( '~href="https://example\.test/plugin/(assets/images/[a-z-]+\.svg)\?ver=0\.0\.0"~', implode( '', $drawn ), $files );
$files = array_values( array_unique( $files[1] ) );
sort( $files );
ck( 'the characters are files, and every file is there', array( $files, array_filter( $files, static function ( $f ) { return ! is_file( WPCPM_PLUGIN_DIR . $f ); } ) ), array( array( 'assets/images/laptop.svg', 'assets/images/owl-arriving.svg', 'assets/images/owl-head.svg', 'assets/images/owl-high-five.svg', 'assets/images/owl-knocking.svg', 'assets/images/owl.svg', 'assets/images/wapuu-high-five.svg' ), array() ) );
$read = static function ( string $f ): string { return (string) @file_get_contents( WPCPM_PLUGIN_DIR . 'assets/images/' . $f ); };
ck( 'Wapuu\'s file names who drew it and its license', 1 === preg_match( '/<!--[^>]*Kazuko Kaneuchi, GPL v2 or later/', $read( 'wapuu-high-five.svg' ) ) );
ck( 'the arriving owl\'s wings come to rest, and do not move for whoever asked for less motion', array( false === strpos( $read( 'owl-arriving.svg' ), 'infinite' ), substr_count( $read( 'owl-arriving.svg' ), 'animation:' ), false !== strpos( $read( 'owl-arriving.svg' ), 'prefers-reduced-motion: no-preference' ) ), array( true, 3, true ) );

// Online: The Owl knocks on the glass, her window shakes and the cup steams. What moves is in the page itself, so one clock
// (assets/css/events.css) has all of it; bin/test-community-events-view.php reads the movements.
$call = scene( 'laptop', array( 'from' => 'You' ) );
ck( 'her window and her name on it shake together, and nobody else\'s', 1 === preg_match( '~<g class="wpcpm-scene__shakes"><g clip-path="url\(#wpcpm-scene-a\)">.*?</svg></g><rect [^>]*><text [^>]*>The Owl</text></g><g clip-path="url\(#wpcpm-scene-b\)">~s', $call ) );
ck( 'her wing is there twice, behind the body for the knock and before it at rest, and once in no file', array( substr_count( $call, '<g class="wpcpm-scene__lift"><g class="wpcpm-scene__tap">' ), strpos( $call, 'wpcpm-scene__behind' ) < strpos( $call, 'owl-knocking.svg' ), strpos( $call, 'owl-knocking.svg' ) < strpos( $call, 'wpcpm-scene__before' ), strpos( $read( 'owl-knocking.svg' ), 'M48 35c5' ) ), array( 2, true, true, false ) );
ck( 'her head is a drawing of its own, over the body and the wing at rest, so that it can go round', array( strpos( $call, 'wpcpm-scene__before' ) < strpos( $call, '<g class="wpcpm-scene__head"><image href="https://example.test/plugin/assets/images/owl-head.svg' ), substr_count( $read( 'owl-head.svg' ), 'M14 6l8 4.5' ), substr_count( $read( 'owl-knocking.svg' ), 'M14 6l8 4.5' ) ), array( true, 2, 0 ) );
ck( '  nothing cuts her ears off on the way round, and the shoulders under the head are closed', array( 1 === preg_match( '/<svg [^>]*viewBox="0 0 64 64" overflow="visible"><g class="wpcpm-scene__behind">/', $call ), substr_count( $call, '5-16c.3-2.4 1.8-3 3.5-2' ), substr_count( $read( 'owl-knocking.svg' ), '5-16c-.3-2.4-1.8-3-3.5-2' ) ), array( true, 4, 2 ) );
ck( 'the steam is in the page, and no file of this picture moves by itself', array( substr_count( $call, '<path class="wpcpm-scene__steam" d="' ), strpos( $read( 'laptop.svg' ) . $read( 'owl-knocking.svg' ) . $read( 'owl-head.svg' ), 'animation' ) ), array( 3, false ) );

echo "=== Words as a translation has them ===\n";

$GLOBALS['words'] = array( 'Community' => 'Gemeinschaftsbund', 'Not here' => 'Hier leider nicht', 'Talks' => 'Gespräche & <mehr>', 'The Owl' => 'Die Eule' );
/** The box of the label that says something: where it starts and where it ends. */
$box = static function ( string $svg, string $words ): array {
	return 1 === preg_match( '~<rect x="([\d.]+)" y="[\d.]+" width="([\d.]+)"[^>]*/><text[^>]*>' . preg_quote( $words, '~' ) . '</text>~', $svg, $m ) ? array( (float) $m[1], $m[1] + $m[2] ) : array( 0.0, 0.0 );
};
$hands = scene( 'hands' );
list( $from, $to ) = $box( $hands, 'Gemeinschaftsbund' );
ck( 'the box grows with the word and stays in the picture', array( $to - $from, $to <= 556 ), array( round( 7.3 * 17 + 20 ), true ) );
ck( 'the pattern is made of the translated words, escaped', array( false !== strpos( $hands, 'Gespräche &amp; &lt;mehr&gt;' ), $GLOBALS['whole']['hands'] ), array( true, true ) );
$hill = scene( 'hill' );
ck( 'a sign as well', array( in_array( 'Hier leider nicht', labels( $hill ), true ), 1 === preg_match( '~M([\d.]+) 126h([\d.]+)l12 13~', $hill, $m ) && $m[1] + $m[2] + 12 <= 560 && $m[2] >= 7.3 * 17 ), array( true, true ) );
list( $from, $to ) = $box( scene( 'laptop', array( 'from' => 'Du' ) ), 'Die Eule' );
ck( 'and the name on the laptop', $to - $from, round( 6.1 * 8 + 12 ) );
$GLOBALS['words'] = array();

echo "=== Cities ===\n";

ck( 'of 18 characters it is there, of 19 it is not, and the rest of the picture is', array( labels( scene( 'city', array( 'to' => str_repeat( 'a', 18 ) ) ) ), labels( scene( 'city', array( 'to' => str_repeat( 'a', 19 ) ) ) ), false !== strpos( scene( 'city', array( 'to' => str_repeat( 'a', 19 ) ) ), 'owl-arriving.svg' ) ), array( array( str_repeat( 'a', 18 ) ), array(), true ) );
ck( 'characters are counted, not bytes, and a wide one counts twice for the box', array( labels( scene( 'city', array( 'to' => 'Kraków-Łagiewniki' ) ) ), $box( scene( 'city', array( 'to' => '東京' ) ), '東京' )[1] - $box( scene( 'city', array( 'to' => '東京' ) ), '東京' )[0] ), array( array( 'Kraków-Łagiewniki' ), round( 7.3 * 4 + 20 ) ) );
ck( 'without a name a picture has none', array( labels( scene( 'city' ) ), labels( scene( 'land', array( 'to' => 'Meadowton' ) ) ), labels( scene( 'globe', array( 'from' => 'You' ) ) ) ), array( array(), array( 'Meadowton' ), array( 'You' ) ) );
list( $from, $to ) = $box( scene( 'land', array( 'to' => str_repeat( 'a', 18 ) ) ), str_repeat( 'a', 18 ) );
ck( 'the longest one stays in the picture', $to <= 556 );
ck( 'and it is printed as text', array( labels( scene( 'city', array( 'to' => '<b>&"' ) ) ), false === strpos( scene( 'city', array( 'to' => '<b>&"' ) ), '<b>' ) ), array( array( '<b>&"' ), true ) );

echo "=== The small drawing on a ticket ===\n";

$icon = static function ( string $kind, string $title ): string {
	$svg = WPCPM_Community_Events_Art::icon( $kind, $title );
	foreach ( WPCPM_Community_Events_Art::ICONS as $name => $path ) {
		if ( false !== strpos( $svg, $path ) ) {
			return $name;
		}
	}
	return '';
};
ck( 'by the kind of event', array( $icon( 'meet', 'An evening with the group' ), $icon( 'online', 'An evening with the group' ), $icon( 'camp', 'WordCamp Example 2027' ) ), array( 'talk', 'laptop', 'badge' ) );
ck( 'by a clear word of the title', array( $icon( 'meet', 'Pizza, plugins and questions' ), $icon( 'meet', 'WordPress & Coffee' ), $icon( 'online', 'Ask me anything about plugins' ), $icon( 'online', 'Translate WordPress together' ), $icon( 'meet', 'Write your first page' ), $icon( 'meet', 'Writing patches' ) ), array( 'pizza', 'cup', 'plug', 'talk', 'pen', 'pen' ) );
ck( 'a part of another word is no such word, and a WordCamp keeps its badge', array( $icon( 'meet', 'Coffeescript and pizzazz' ), $icon( 'meet', 'Rewrite rules' ), $icon( 'camp', 'WordCamp with pizza' ) ), array( 'talk', 'talk', 'badge' ) );
ck( 'hidden from a screen reader', 1 === preg_match( '/^<svg class="wpcpm-ticket__icon"[^>]* aria-hidden="true" focusable="false">/', WPCPM_Community_Events_Art::icon( 'meet', 'x' ) ) );

echo 0 === $fail ? "\nALL PASS ($pass checks)\n" : "\n$fail FAILURE(S)\n";
exit( 0 === $fail ? 0 : 1 );
