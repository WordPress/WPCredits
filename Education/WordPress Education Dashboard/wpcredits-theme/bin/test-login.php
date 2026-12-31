<?php
/**
 * The login screen's owl (theme 1.32.46): the owl that reads a book over the card, as the one in Need help? does
 * while the site writes an answer, drawn larger.
 *
 * Checked: what `login_message` prints, on the login form and on the password screens (one owl, before the card,
 * hidden from screen readers, with nothing a keyboard reaches); and the stylesheet's promises, read from login.css.
 * The owl moves by itself for five seconds at most, which is how long a page may move something beside a form
 * with no button to stop it (WCAG 2.2.2), and only for a reader who has not asked for less movement. It hides its
 * eyes while a password field is in use, on every screen that has one. The small login window that opens over
 * wp-admin has no owl.
 *
 * Run from the theme root:  php bin/test-login.php
 *
 * @package WPCredits_Theme
 */

// phpcs:ignoreFile -- a command-line check, not theme code.

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/hub-wp.php';

function wp_unslash( $value ) { return $value; }

require_once WPCREDITS_THEME_DIR . 'inc/template-tags.php';
require_once WPCREDITS_THEME_DIR . 'inc/login-owl.php';
require_once WPCREDITS_THEME_DIR . 'inc/login.php';

$fail  = 0;
$total = 0;

function ck( $label, $actual, $expected ) {
	global $fail, $total;

	++$total;

	if ( $actual === $expected ) {
		echo "ok   $label\n";

		return;
	}

	++$fail;
	echo "FAIL $label\n     got:  " . var_export( $actual, true ) . "\n     want: " . var_export( $expected, true ) . "\n";
}

/**
 * The declarations of every rule of a sheet, each with its selector and the media queries around it.
 *
 * @param string $css The sheet.
 * @return array[] `at` (the rules around it), `selector` and `body`.
 */
function wpcredits_test_rules( $css ) {
	$css   = preg_replace( '~/\*.*?\*/~s', '', $css );
	$rules = array();
	$open  = array();
	$text  = '';

	foreach ( str_split( $css ) as $char ) {
		if ( '{' === $char ) {
			$open[] = trim( preg_replace( '/\s+/', ' ', $text ) );
			$text   = '';
		} elseif ( '}' === $char ) {
			$selector = array_pop( $open );

			if ( '' !== trim( $text ) ) {
				$rules[] = array( 'at' => $open, 'selector' => $selector, 'body' => trim( preg_replace( '/\s+/', ' ', $text ) ) );
			}

			$text = '';
		} else {
			$text .= $char;
		}
	}

	return $rules;
}

$GLOBALS['opts']['blogname'] = 'Example Directory';

echo "=== What the page prints ===\n";

foreach ( array( 'the login form' => null, 'the lost password screen' => 'lostpassword', 'the new password screen' => 'rp' ) as $screen => $action ) {
	$_REQUEST = null === $action ? array() : array( 'action' => $action );
	$html     = wpcredits_login_message( '<p class="message">A message</p>' );

	ck( "$screen: one owl, and it comes before the card", array( substr_count( $html, 'class="wpc-login__owl"' ), strpos( $html, 'wpc-login__owl' ) < strpos( $html, 'wpc-login__brand' ) ), array( 1, true ) );
	ck( "$screen: the message WordPress has to say is still there", substr_count( $html, 'A message' ), 1 );
}

$_REQUEST = array();
$html     = wpcredits_login_message( '' );
$owl      = substr( $html, 0, (int) strpos( $html, '<div class="wpc-login__brand">' ) );
$document = new DOMDocument();

ck( 'the drawing is well formed', $document->loadXML( $owl ), true );
ck( 'screen readers pass it by', $document->documentElement->getAttribute( 'aria-hidden' ), 'true' );
ck( 'nothing in it can be reached with the keyboard, and it holds no words', array( preg_match( '/<(a|button|input|title|text)\b|tabindex/', $owl ), trim( $document->documentElement->textContent ) ), array( 0, '' ) );
ck( 'the drawing is no tab stop in an old browser either', substr_count( $owl, 'focusable="false"' ), 1 );

echo "\n=== What the stylesheet promises ===\n";

$rules = wpcredits_test_rules( file_get_contents( WPCREDITS_THEME_DIR . 'assets/css/login.css' ) );
$moves = array_values( array_filter( $rules, function ( $rule ) { return preg_match( '/(^|[ ;])(animation|transition)\s*:/', $rule['body'] ); } ) );
$quiet = '@media ( prefers-reduced-motion: no-preference )';

ck( 'the owl moves', count( $moves ) > 3, true );
ck( 'and only for a reader who has not asked for less movement', array_values( array_filter( $moves, function ( $rule ) use ( $quiet ) { return ! in_array( $quiet, $rule['at'], true ); } ) ), array() );

$long = array();

foreach ( $moves as $rule ) {
	if ( ! preg_match( '/animation\s*:\s*([^;]+)/', $rule['body'], $found ) || preg_match( '/:(hover|has|focus)/', $rule['selector'] ) ) {
		continue;
	}

	preg_match_all( '/(?<![\w.])([\d.]+)s\b/', $found[1], $times );
	$count   = preg_match( '/(?<![\w.,(])(\d+)(?![\w.])/', preg_replace( '/[\d.]+s\b|\([^)]*\)/', '', $found[1] ), $often ) ? (int) $often[1] : 1;
	$seconds = false !== strpos( $found[1], 'infinite' ) ? INF : (float) $times[1][0] * $count + (float) ( $times[1][1] ?? 0 );

	if ( $seconds > 5 ) {
		$long[ $rule['selector'] ] = $seconds;
	}
}

ck( 'what moves by itself has stopped after five seconds', $long, array() );

$hides = array_values( array_filter( $rules, function ( $rule ) { return false !== strpos( $rule['selector'], ':has(' ) && false !== strpos( $rule['selector'], 'owl-book' ); } ) );
$one   = $hides ? $hides[0]['selector'] : '';

ck( 'the book goes over its eyes while a password field is in use: the login form\'s and the new password screen\'s', array( false !== strpos( $one, '#user_pass:focus' ), false !== strpos( $one, '#pass1:focus' ) ), array( true, true ) );
$up = $hides && preg_match( '/transform: translateY\( -([\d.]+)px \)/', $hides[0]['body'], $lift ) ? (float) $lift[1] : 0;

// The eyes are 15 to 31 of the drawing's 64 units from its top, and the book's middle is at 56.
ck( 'and it goes as high as the eyes', $up > 56 - 31 && $up < 56 - 15, true );
ck( 'and also for a reader who asked for less movement, at once', $hides ? $hides[0]['at'] : null, array() );

$small = array_values( array_filter( $rules, function ( $rule ) { return false !== strpos( $rule['selector'], '.interim-login' ) && false !== strpos( $rule['selector'], 'wpc-login__owl' ); } ) );

ck( 'the small login window over wp-admin has none', $small ? $small[0]['body'] : '', 'display: none;' );

// WordPress prints the link to the Privacy Notice inside the card, between the two links and the note.
$notice = array_values( array_filter( $rules, function ( $rule ) { return '#login .privacy-policy-page-link' === $rule['selector'] && ! $rule['at']; } ) );
$body   = $notice ? $notice[0]['body'] : '';

ck( 'the Privacy Notice link carries the card\'s two sides and leaves no gap in it', array( false !== strpos( $body, 'border-left: 1px solid var( --wpc-line );' ), false !== strpos( $body, 'border-right: 1px solid var( --wpc-line );' ), false !== strpos( $body, 'margin: 0;' ) ), array( true, true, true ) );

preg_match_all( '/class="([^"]+)"/', $owl, $classes );
$sheet  = implode( ' ', array_column( $rules, 'selector' ) );
$unused = array();

foreach ( array_unique( explode( ' ', implode( ' ', $classes[1] ) ) ) as $class ) {
	if ( ! preg_match( '/\.' . preg_quote( $class, '/' ) . '(?![\w-])/', $sheet ) ) {
		$unused[] = $class;
	}
}

ck( 'every class of the drawing has its rule', $unused, array() );

// The small window that opens over a page when a session ends has no "Lost your password?" link to point at.
$foot = static function ( $small ) {
	$GLOBALS['interim_login'] = $small;
	ob_start();
	wpcredits_login_footer();
	return false !== strpos( ob_get_clean(), 'wpc-login__note' );
};
ck( 'the note on a first password is on the login screen, and not in the small window, which has no such link', array( $foot( false ), $foot( true ) ), array( true, false ) );

echo "\n" . ( $fail ? "$fail of $total checks failed" : "ALL PASS ($total checks)" ) . "\n";
exit( $fail ? 1 : 0 );
