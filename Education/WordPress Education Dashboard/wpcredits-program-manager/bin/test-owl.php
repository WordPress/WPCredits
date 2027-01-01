<?php
/**
 * The owl of the two chats, as its files have it: it sits beside the first line of the AI Mentor and of Need help?,
 * does one short act when a chat opens, and is never on show twice while it reads for an answer.
 *
 * Run: php bin/test-owl.php
 *
 * @package WPCredits_Program_Manager
 */

$root   = dirname( __DIR__ );
$passed = 0;
$failed = 0;

/**
 * Compare, and say so.
 *
 * @param string $name What is checked.
 * @param mixed  $got  What it is.
 * @param mixed  $want What it should be.
 */
function ck( $name, $got, $want ) {
	global $passed, $failed;
	if ( $got === $want ) {
		++$passed;
		echo "ok   $name\n";
		return;
	}
	++$failed;
	echo "FAIL $name\n     got:  " . json_encode( $got ) . "\n     want: " . json_encode( $want ) . "\n";
}

$css = (string) preg_replace( '#/\*.*?\*/#s', '', (string) file_get_contents( $root . '/assets/css/waiting.css' ) );
$svg = is_file( $root . '/assets/images/owl.svg' ) ? (string) file_get_contents( $root . '/assets/images/owl.svg' ) : '';

/**
 * The declarations of the first rule with exactly this selector, in a piece of the sheet.
 *
 * @param string $sheet    The sheet, or a block of it.
 * @param string $selector The selector as written, its parts parted by ", ".
 * @return string
 */
function rule( $sheet, $selector ) {
	return 1 === preg_match( '/(?:^|[}{])\s*' . str_replace( ', ', ',\s*', preg_quote( $selector, '/' ) ) . '\s*\{([^}]*)\}/', $sheet, $found ) ? $found[1] : '';
}

// The AI Mentor's first line as its card prints it, and the line Need help? draws in an opened panel.
$seat  = '.wpcpm-tutor__intro::before, .wpcpm-greeting::before';
$still = (string) preg_replace( '/@media[^{]*\{(?:[^{}]*\{[^{}]*\})*[^{}]*\}/', '', $css );
preg_match_all( '/@media \( prefers-reduced-motion: no-preference \) \{((?:[^{}]*\{[^{}]*\})*)/', $css, $moving );
$moving = implode( '', $moving[1] );

ck( 'the owl is drawn before the line, by the sheet, so a screen reader meets the words alone',
	array( 1 === preg_match( '/content:\s*"";/', rule( $still, $seat ) ), false !== strpos( rule( $still, $seat ), 'url( "../images/owl.svg" )' ) ),
	array( true, true ) );

ck( 'the picture is there, two owls wide, and holds no motion, script or address of its own',
	array( false !== strpos( $svg, 'viewBox="0 0 128 64"' ), preg_match( '/<style|<script|<animate|@keyframes|href="http/', $svg ) ),
	array( true, 0 ) );

$act = 1 === preg_match( '/animation:\s*([^;]+);/', rule( $moving, $seat ), $found ) ? $found[1] : '';

/**
 * When each part of the act is over, in seconds after the chat opens: its delay, and its length as often as it runs.
 *
 * @param string $act The animation as the sheet declares it.
 * @return array<string, float> Name => seconds; INF for one that never ends.
 */
function ends( $act ) {
	$ends = array();
	foreach ( array_filter( array_map( 'trim', explode( ',', $act ) ) ) as $one ) {
		preg_match_all( '/(?<![\w.-])(\d+(?:\.\d+)?)s(?![\w-])/', $one, $seconds );
		$runs          = preg_match( '/(?<![\w.-])(\d+(?:\.\d+)?)(?![\w.-])/', $one, $times ) ? (float) $times[1] : 1.0;
		$name          = strtok( $one, ' ' );
		$ends[ $name ] = false !== strpos( $one, 'infinite' ) ? INF : (float) ( $seconds[1][0] ?? 0 ) * $runs + (float) ( $seconds[1][1] ?? 0 );
	}
	return $ends;
}

ck( 'the sum is right: a delay is added, a second run counts, an endless one never ends',
	ends( 'a 4s ease 0.4s 1, b 4s step-end 2, c 2s linear 4s, d 1s infinite' ), array( 'a' => 4.4, 'b' => 8.0, 'c' => 6.0, 'd' => INF ) );

$ends  = ends( $act );
$drawn = array();
foreach ( array_keys( $ends ) as $name ) {
	$drawn[ $name ] = false !== strpos( $css, "@keyframes $name {" );
}

ck( 'it moves only for a reader who did not ask for less movement: a blink and a tilt, each drawn in the sheet',
	array( $drawn, false !== strpos( rule( $still, $seat ), 'animation' ) ), array( array( 'wpcpm-owl-blink' => true, 'wpcpm-owl-tilt' => true ), false ) );
ck( 'its act is over within five seconds of the chat opening: what keeps moving beside a text needs a way to stop it',
	array() !== $ends && max( $ends ) <= 5.0, true );
ck( 'the blink shows the half of the picture with the eyes shut, which is there',
	array( substr_count( $css, 'background-position: 100% 0;' ), substr_count( $svg, '<use href="#owl"' ), substr_count( $svg, '<use href="#owl" x="64"/>' ), 1 === preg_match( '/<path d="M84 [^"]*M102 [^"]*" fill="none"/', $svg ) ),
	array( 1, 2, 1, true ) );

$line = rule( $still, '.wpcpm-tutor__intro, .wpcpm-greeting' );
ck( 'the owl and the line stand side by side, the owl never squeezed, and a long word at large text stays in the line\'s box',
	array( false !== strpos( $line, 'display: flex;' ), false !== strpos( $line, 'overflow-wrap: anywhere;' ), 1 === preg_match( '/flex: 0 0 auto;.*width: 44px;/s', rule( $still, $seat ) ) ),
	array( true, true, true ) );
ck( 'while it reads for an answer its seat beside the first line is empty, and the line stays where it is',
	trim( rule( $still, '.wpcpm-owl-away .wpcpm-tutor__intro::before, .wpcpm-tutor:has( .wpcpm-waiting ) .wpcpm-tutor__intro::before' ) ), 'visibility: hidden;' );

// The flight down to the answer and back (1.123.177): the picture, and the script run in node.
$flying = (string) file_get_contents( dirname( __DIR__ ) . '/assets/images/owl-flying.svg' );
ck( 'on the wing it is as large as in its seat: the picture is half as wide again, and the sheet gives it as much more room, half on each side',
	array( false !== strpos( $flying, 'viewBox="-16 0 96 64"' ), 1 === preg_match( '/height: 44px;\s*margin: 0 -11px;.*position: absolute;\s*width: 66px;/s', rule( $still, '.wpcpm-owl-flight' ) ) ),
	array( true, true ) );
ck( 'nobody presses it by mistake, and its wings are still for a reader who asked for less movement',
	array( false !== strpos( rule( $still, '.wpcpm-owl-flight' ), 'pointer-events: none;' ), 1 === preg_match( '/@media \( prefers-reduced-motion: no-preference \) \{(?:[^{}]*\{[^{}]*\})*[^{}]*\}\s*@keyframes left/', $flying ), substr_count( $flying, 'animation:' ) ),
	array( true, true, 3 ) );
ck( 'the line\'s owl waits out of sight until the one on the wing has landed', trim( rule( $still, '.wpcpm-waiting.is-coming .wpcpm-waiting__owl' ) ), 'visibility: hidden;' );

$node = trim( (string) shell_exec( 'command -v node 2>/dev/null' ) );

if ( '' === $node ) {
	echo "skip the flight's script was not run: node is not on the path\n";
} else {
	$lines = array();
	$ended = 0;
	exec( escapeshellarg( $node ) . ' ' . escapeshellarg( __DIR__ . '/js/owl-flight.js' ) . ' ' . escapeshellarg( dirname( __DIR__ ) . '/assets/js/waiting.js' ) . ' 2>&1', $lines, $ended );
	echo implode( "\n", $lines ) . "\n";
	ck( 'the flight\'s script ran its eight scenarios, and none differs', array( $ended, count( preg_grep( '/^ok   /', $lines ) ) ), array( 0, 8 ) );
}

echo "\n" . ( $passed + $failed ) . " checks, $failed failed\n";
exit( $failed > 0 ? 1 : 0 );
