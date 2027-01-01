<?php
/**
 * The outcome a dashboard handler leaves is printed inside the card it goes back to (SDB-01, SDB-02,
 * 1.123.58).
 *
 * A handler names the card (`WPCPM_Dashboard_Card::target()`), the page holds the outcome for it
 * (`hold()`), the card prints it at the top of its body and is drawn open (`open()`), and the slot
 * where the page's outcome used to go is filled only when no card printed it (`settle()`): a flash
 * naming a card the page does not draw is still said, at the top. Every outcome carries its tone, the
 * role its tone is heard with, and the mark assets/js/forms.js focuses.
 *
 * Run from the plugin root:  php bin/test-card-message.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['umeta'] = array();
$GLOBALS['uid']   = 7;

function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function esc_url( $url ) { return (string) $url; }
function sanitize_html_class( $class ) { return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $class ); }
function number_format_i18n( $number, $decimals = 0 ) { return number_format( (float) $number, (int) $decimals ); }
function wp_slash( $value ) { return is_array( $value ) ? array_map( 'wp_slash', $value ) : ( is_string( $value ) ? addslashes( $value ) : $value ); }
function wp_unslash( $value ) { return is_array( $value ) ? array_map( 'wp_unslash', $value ) : ( is_string( $value ) ? stripslashes( $value ) : $value ); }
function get_current_user_id() { return $GLOBALS['uid']; }
function get_user_meta( $id, $k, $single = false ) { return $GLOBALS['umeta'][ (int) $id ][ $k ] ?? ''; }
function update_user_meta( $id, $k, $v ) { $GLOBALS['umeta'][ (int) $id ][ $k ] = wp_unslash( $v ); return true; }
function delete_user_meta( $id, $k ) { unset( $GLOBALS['umeta'][ (int) $id ][ $k ] ); return true; }

require_once dirname( __DIR__ ) . '/includes/class-wpcpm-flash.php';
require_once dirname( __DIR__ ) . '/includes/class-wpcpm-dashboard-card.php';

$fail = 0;
function ck( $l, $a, $e ) {
	global $fail; $ok = $a === $e; if ( ! $ok ) { $fail++; }
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $l . "\n";
	if ( ! $ok ) { echo '       exp: ' . var_export( $e, true ) . '  got: ' . var_export( $a, true ) . "\n"; }
}

/**
 * A page as the two dashboards draw one: the slot, then each card, then settle().
 *
 * @param string[] $keys The cards drawn, by key.
 * @param string   $prefix The anchors' prefix.
 * @return string
 */
function page_of( array $keys, $prefix = 'wpcpm-sponsor-' ) {
	ob_start();
	echo '<div class="page">' . WPCPM_Dashboard_Card::SLOT;

	foreach ( $keys as $key ) {
		WPCPM_Dashboard_Card::open( array( 'key' => $key, 'title' => ucfirst( $key ), 'prefix' => $prefix ) );
		echo '<p>body of ' . $key . '</p>';
		WPCPM_Dashboard_Card::close();
	}

	echo '</div>';

	return WPCPM_Dashboard_Card::settle( (string) ob_get_clean() );
}

ck( 'a success is heard as a status, focusable, marked for the script, in the message classes with its tone',
	WPCPM_Dashboard_Card::message( 'success', 'Your profile was saved.' ),
	'<p class="wpcpm-dashboard__message wpcpm-dashboard__message--success is-success" role="status" tabindex="-1" data-wpcpm-card-message>Your profile was saved.</p>' );
ck( 'an error is heard as an alert', false !== strpos( WPCPM_Dashboard_Card::message( 'error', 'The offer could not be saved.' ), 'role="alert"' ), true );
ck( 'an unknown tone is info, heard as a status', false !== strpos( WPCPM_Dashboard_Card::message( 'loud', 'x' ), 'wpcpm-dashboard__message--info is-info" role="status"' ), true );
ck( 'the sentence is escaped', false !== strpos( WPCPM_Dashboard_Card::message( 'info', 'A <b>"bold"</b> & claim' ), '>A &lt;b&gt;&quot;bold&quot;&lt;/b&gt; &amp; claim</p>' ), true );
ck( 'another part\'s own message class takes the same markup', WPCPM_Dashboard_Card::message( 'error', 'That file is not a PDF.', 'wpcpm-agreement-panel__message' ), '<p class="wpcpm-agreement-panel__message wpcpm-agreement-panel__message--error is-error" role="alert" tabindex="-1" data-wpcpm-card-message>That file is not a PDF.</p>' );

// One look for every outcome, on every dashboard (1.123.177): the tint and the border of its tone all around, a sign, ink
// words. No colored edge (DESIGN.md), and no frame around it when forms.js moves the focus there, since nothing on it is pressed.
$sheets = array();
foreach ( glob( dirname( __DIR__ ) . '/assets/css/*.css' ) as $file ) { $sheets[ basename( $file ) ] = (string) preg_replace( '#/\*.*?\*/#s', '', (string) file_get_contents( $file ) ); }
$mark = '\[data-wpcpm-card-message\]\[class\]\[role\]\[tabindex\]';
$tone = static function ( $name, $color ) use ( $sheets, $mark ) { return preg_match( '#^' . $mark . '\.is-' . $name . ' \{[^}]*--wpcpm-said: var\( --wpcpm-f-' . $color . ' \);[^}]*background: var\( --wpcpm-f-' . $color . '-tint \);\s*border-color: var\( --wpcpm-f-' . $color . '-border \);\s*\}#m', $sheets['parts.css'] ); };
ck( 'an outcome is a tinted box with a thin border all around and a sign before its words', array( preg_match( '#^' . $mark . ' \{[^}]*border: 1px solid var\( --wpcpm-f-brand-border \);\s*border-radius: 2px;\s*color: var\( --wpcpm-f-ink \);#m', $sheets['parts.css'] ), preg_match( '#^' . $mark . '::before \{[^}]*mask: var\( --wpcpm-said-sign \)#m', $sheets['parts.css'] ) ), array( 1, 1 ) );
ck( 'green when it is done, amber when something is left to do, red when it is refused', array( $tone( 'success', 'green' ), $tone( 'warning', 'amber' ), $tone( 'error', 'red' ) ), array( 1, 1, 1 ) );
$edged = array();
foreach ( $sheets as $name => $css ) {
	preg_match_all( '#([^{}]+)\{([^{}]*)\}#', $css, $rules, PREG_SET_ORDER );
	foreach ( $rules as $rule ) {
		if ( preg_match( '#card-message|__message\b|wpcpm-errors|__notice\b#', $rule[1] ) && preg_match( '#border-(left|inline-start)(-width|-color)?:|outline: [1-9]#', $rule[2] ) ) { $edged[] = $name . ': ' . trim( $rule[1] ); }
	}
}
ck( 'no message, no refused form\'s summary and no notice of a form has a colored edge or a focus frame', $edged, array() );

// The same look for what is no press's outcome (`data-wpcpm-said`): a warning that stands on a page from its start, and a script's refusal.
// The focus goes to an outcome, never to these.
$root  = dirname( __DIR__ );
$alike = array_map( static function ( $part ) use ( $sheets ) { return substr_count( $sheets['parts.css'], "[data-wpcpm-said][class][class][class]$part,\n[data-wpcpm-card-message][class][role][tabindex]$part {" ); }, array( '', '::before', '.is-success', '.is-warning', '.is-error' ) );
ck( 'a standing warning and a script\'s refusal have the look of an outcome, rule by rule', $alike, array( 1, 1, 1, 1, 1 ) );
ck( 'the Mentor Status Checker\'s warnings and the Track Builder\'s refused move carry its mark and their tone', array( substr_count( (string) file_get_contents( $root . '/includes/modules/class-wpcpm-mentor-checker-view.php' ), 'wpcpm-dashboard__message--warning is-warning" data-wpcpm-said>' ), substr_count( (string) file_get_contents( $root . '/assets/js/track-editor.js' ), "notice.setAttribute( 'data-wpcpm-said', '' );" ), substr_count( (string) file_get_contents( $root . '/includes/modules/class-wpcpm-track-questions-view.php' ), "const REFUSAL = 'wpcpm-dashboard__message wpcpm-dashboard__message--error is-error';" ), substr_count( (string) file_get_contents( $root . '/assets/js/forms.js' ), 'data-wpcpm-said' ) ), array( 1, 1, 1, 0 ) );
ck( 'on the public forms a message and a refused form\'s summary have the sign too, and an older browser draws it as well', array( substr_count( $sheets['application.css'], ".wpcpm-application__message::before,\n.wpcpm-errors::before {" ), substr_count( $sheets['application.css'], '-webkit-mask: var( --wpcpm-said-sign' ), substr_count( $sheets['parts.css'], '-webkit-mask: var( --wpcpm-said-sign' ), preg_match( '#\.wpcpm-application__message\.is-error \{[^}]*font-weight#', $sheets['application.css'] ) ), array( 1, 1, 1, 0 ) );

ck( 'and so has the summary of a form refused on a dashboard', array_map( static function ( $name ) use ( $sheets ) { return substr_count( $sheets[ $name . '.css' ], '.wpcpm-errors::before {' ); }, array( 'dashboard', 'institution', 'sponsor' ) ), array( 1, 1, 1 ) );

// No message of a page in use is printed without the mark. What is left by hand: the Help Center's own three lines, a class added to an outcome
// that has the mark (the hours), and the old drawing of three parts, which the shared parts replace.
$by_hand = array();
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/includes', FilesystemIterator::SKIP_DOTS ) ) as $file ) {
	if ( 'php' === $file->getExtension() && preg_match_all( '#<p class="(wpcpm-[a-z]+)__message[^>]*>#', (string) file_get_contents( $file->getPathname() ), $printed, PREG_SET_ORDER ) ) {
		foreach ( $printed as $one ) { if ( false === strpos( $one[0], 'data-wpcpm-' ) && ! in_array( $one[1], array( 'wpcpm-application', 'wpcpm-tutor' ), true ) ) { $by_hand[ $one[1] ] = ( $by_hand[ $one[1] ] ?? 0 ) + 1; } }
	}
}
ksort( $by_hand );
ck( 'nothing else prints a message of its own', $by_hand, array( 'wpcpm-hc' => 3, 'wpcpm-hours' => 1, 'wpcpm-notes' => 1, 'wpcpm-people' => 3, 'wpcpm-sevent' => 1 ) );

WPCPM_Dashboard_Card::target( 'wpcpm-sponsor-offers' );
ck( 'a handler names the card it goes back to, taken once', array( WPCPM_Dashboard_Card::targeted(), WPCPM_Flash::take( WPCPM_Dashboard_Card::TARGET ) ), array( 'wpcpm-sponsor-offers', 'wpcpm-sponsor-offers' ) );

WPCPM_Dashboard_Card::hold( 'wpcpm-sponsor-offers', 'success', 'Paused: Cloud credits is hidden until you resume it.' );
$page = page_of( array( 'profile', 'offers', 'tools' ) );
ck( 'the outcome is printed at the top of the card it names, and only there',
	array( substr_count( $page, 'data-wpcpm-card-message' ), strpos( $page, 'data-wpcpm-card-message' ) > strpos( $page, 'id="wpcpm-sponsor-offers"' ), strpos( $page, 'data-wpcpm-card-message' ) < strpos( $page, 'body of offers' ), strpos( $page, 'data-wpcpm-card-message' ) > strpos( $page, 'body of profile' ) ),
	array( 1, true, true, true ) );
ck( 'that card is drawn open, the others as they asked', array( 1 === preg_match( '#<details id="wpcpm-sponsor-offers" class="[^"]*" open>#', $page ), 1 === preg_match( '#<details id="wpcpm-sponsor-profile" class="[^"]*">#', $page ) ), array( true, true ) );
ck( 'and the slot at the top is cleared', strpos( $page, WPCPM_Dashboard_Card::SLOT ), false );

WPCPM_Dashboard_Card::hold( 'wpcpm-reports', 'error', 'That report was published since you opened the page.' );
$admin = page_of( array( 'reports' ), 'wpcpm-' );
ck( 'the Administrator Dashboard\'s anchors are held to the same rule', array( substr_count( $admin, 'role="alert"' ), strpos( $admin, 'role="alert"' ) > strpos( $admin, 'id="wpcpm-reports"' ) ), array( 1, true ) );

WPCPM_Dashboard_Card::hold( 'wpcpm-sponsor-retired', 'error', 'The offer could not be saved.' );
$missing = page_of( array( 'profile', 'offers' ) );
ck( 'a flash naming a card the page does not draw is said at the top, where the slot was, and no card is opened for it',
	array( strpos( $missing, '<div class="page"><p class="wpcpm-dashboard__message wpcpm-dashboard__message--error is-error" role="alert" tabindex="-1" data-wpcpm-card-message>The offer could not be saved.</p>' ), substr_count( $missing, ' open>' ) ),
	array( 0, 0 ) );

WPCPM_Dashboard_Card::hold( '', 'info', 'Sync started.' );
ck( 'an outcome with no card is said at the top', 0 === strpos( page_of( array( 'profile' ) ), '<div class="page"><p class="wpcpm-dashboard__message wpcpm-dashboard__message--info' ), true );

ck( 'with nothing held, the slot is cleared and nothing is said', array( substr_count( page_of( array( 'profile' ) ), 'data-wpcpm-card-message' ), strpos( page_of( array( 'profile' ) ), '<!--' ) ), array( 0, false ) );

WPCPM_Dashboard_Card::hold( 'wpcpm-sponsor-profile', 'success', '   ' );
ck( 'a blank sentence holds nothing', substr_count( page_of( array( 'profile' ) ), 'data-wpcpm-card-message' ), 0 );

WPCPM_Dashboard_Card::hold( 'wpcpm-sponsor-profile', 'success', 'Saved.' );
page_of( array( 'profile' ) );
ck( 'an outcome is said once: a second render in the same request says nothing', substr_count( page_of( array( 'profile' ) ), 'data-wpcpm-card-message' ), 0 );

// The one item a press was made on (1.123.145): its line is drawn open, on its own card, on the next page alone.
$names  = static function ( $anchor, $item ) { return method_exists( 'WPCPM_Dashboard_Card', 'names' ) ? WPCPM_Dashboard_Card::names( $anchor, $item ) : '(not built)'; };
$fresh  = static function () {
	$taken = new ReflectionProperty( 'WPCPM_Flash', 'taken' );

	if ( PHP_VERSION_ID < 80100 ) {
		$taken->setAccessible( true );
	}

	$taken->setValue( null, array() );
	WPCPM_Dashboard_Card::forget();
};
$before = $names( 'wpcpm-requests', 41 );
$fresh();
WPCPM_Dashboard_Card::target( 'wpcpm-requests', 41 );
$anchor = WPCPM_Dashboard_Card::targeted();
ck( 'a press names the card and its item; the item is named on that card and on no other', array( $before, $anchor, $names( 'wpcpm-requests', 41 ), $names( 'wpcpm-requests', 42 ), $names( 'wpcpm-agreements', 41 ), $names( 'wpcpm-requests', 0 ) ), array( false, 'wpcpm-requests', true, false, false, false ) );
$fresh();
WPCPM_Dashboard_Card::targeted();
ck( 'on that page alone: the next one names none', array( $names( 'wpcpm-requests', 41 ), get_user_meta( 7, 'wpcpm_flash' ) ), array( false, '' ) );
WPCPM_Dashboard_Card::target( 'wpcpm-requests', 41 );
$fresh();
WPCPM_Dashboard_Card::target( 'wpcpm-requests' );
$fresh();
WPCPM_Dashboard_Card::targeted();
ck( 'a later press that names no item takes back the one whose page never came', $names( 'wpcpm-requests', 41 ), false );
$fresh();

ck( 'a page with no slot is handed back as it was', WPCPM_Dashboard_Card::settle( '<p>no slot</p>' ), '<p>no slot</p>' );

echo $fail ? "\n$fail FAILED\n" : "\nALL PASS\n";
exit( $fail ? 1 : 0 );
