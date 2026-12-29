<?php
/**
 * The call calendar shows one time zone (Scan release 2, CARD-06).
 *
 * The student's "Show times in" select is drawn with the zone the slots below are drawn in, and stays
 * so: assets/js/calendar.js no longer switches it to the device's zone, which left the select saying one
 * zone over times in another. For a student with no saved zone, PHP prints a hidden hint with one button
 * that posts the zone form with the device's zone (`name="timezone"`, after the select, so it is the value
 * the handler reads); the script fills it in and opens it. With scripts off the hint stays hidden and the
 * form is what it was.
 *
 * The PHP half draws the zone form; the node half (bin/js/calendar-zone.js) runs the script, once on the
 * markup drawn here. A machine without node gets one `skip` line for that half.
 *
 * Run from the plugin root:  php bin/test-call-zone.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );

function __( $text, $domain = null ) {
	return $text;
}
function esc_html__( $text, $domain = null ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}
function esc_attr__( $text, $domain = null ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}
function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}
function esc_attr( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}
function esc_url( $url ) {
	return (string) $url;
}
function admin_url( $path = '' ) {
	return 'https://example.test/wp-admin/' . $path;
}
function wp_nonce_field( $action = -1 ) {
	echo '<input type="hidden" name="_wpnonce" value="nonce-' . esc_attr( $action ) . '" />';
}
function selected( $a, $b, $echo = true ) {
	return (string) $a === (string) $b ? " selected='selected'" : '';
}
function is_admin() {
	return false;
}
function esc_textarea( $text ) {
	return esc_html( $text );
}
function sanitize_html_class( $class ) {
	return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $class );
}
function wp_create_nonce( $action = -1 ) {
	return 'nonce-' . (string) $action;
}
function wp_referer_field( $echo = true ) {
	$field = '<input type="hidden" name="_wp_http_referer" value="/student-report-card/" />';
	if ( $echo ) {
		echo $field;
	}
	return $field;
}

function number_format_i18n( $number ) {
	return (string) $number;
}
function get_option( $name ) {
	return 'date_format' === $name ? 'F j, Y' : 'H:i';
}
function wp_date( $format, $timestamp, $zone = null ) {
	return ( new DateTimeImmutable( '@' . $timestamp ) )->setTimezone( $zone ?? new DateTimeZone( 'UTC' ) )->format( $format );
}
class WP_User {
	public $ID = 7;
}

/** Stand-ins for the two classes the form reads (both held by another release, so not loaded here). */
class WPCPM_Mentor_Calls {
	const ACTION_ZONE = 'wpcpm_set_timezone';
	const ACTION_BOOK = 'wpcpm_book_call';
	const MAX_TOPIC   = 500;
	public static function kept_topic( $student_id ) {
		return '';
	}
}
class WPCPM_Mentor_Availability {
	public static $chosen = false;
	public static function has_timezone( $user_id ) {
		return self::$chosen;
	}
	public static function zone_label( $name ) {
		return str_replace( array( '_', '/' ), array( ' ', ' / ' ), (string) $name );
	}
}

require_once dirname( __DIR__ ) . '/includes/class-wpcpm-form-errors.php';
require_once dirname( __DIR__ ) . '/includes/class-wpcpm-ui.php';
require_once dirname( __DIR__ ) . '/includes/modules/class-wpcpm-call-calendar.php';

$fail = 0;
function ck( $l, $a, $e ) {
	global $fail; $ok = $a === $e; if ( ! $ok ) { $fail++; }
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $l . "\n";
	if ( ! $ok ) { echo '       exp: ' . var_export( $e, true ) . '  got: ' . var_export( $a, true ) . "\n"; }
}

/** The zone form as the student's calendar draws it. */
function zone_form( $chosen, $zone ) {
	WPCPM_Mentor_Availability::$chosen = $chosen;
	$draw = new ReflectionMethod( 'WPCPM_Call_Calendar', 'render_timezone_form' );
	if ( PHP_VERSION_ID < 80100 ) {
		$draw->setAccessible( true );
	}
	ob_start();
	$draw->invoke( null, 7, new DateTimeZone( $zone ) );
	return (string) ob_get_clean();
}

$fresh = zone_form( false, 'UTC' );

ck( 'the select is drawn with the zone the slots are in, and only that one is selected', array( 1 === substr_count( $fresh, "selected='selected'" ), false !== strpos( $fresh, "<option value=\"UTC\" selected='selected'>UTC</option>" ) ), array( true, true ) );
ck( 'a student with no saved zone gets the hint, hidden until the script opens it', 1 === preg_match( '/<span class="wpcpm-calls__zone-hint" data-wpcpm-zone-hint hidden>/', $fresh ), true );
ck( 'the hint holds the words the script fills in, with both zones', false !== strpos( $fresh, '<span data-wpcpm-zone-text data-wpcpm-words="Your device is set to %1$s, and the times here are in %2$s."></span>' ), true );
// The trial (Scan release 2): the form's own button is its one primary button, so the hint's is the secondary one.
ck( 'and one button, a secondary one, that posts the zone form with the device\'s zone as the timezone', 1 === preg_match( '#<button type="submit" class="wpcpm-button wpcpm-button--secondary" name="timezone" value="" data-wpcpm-zone-save data-wpcpm-words="Show times in %s">Use my device&\#039;s timezone</button>#', $fresh ), true );
ck( 'so the zone form holds one primary button, its own', preg_match_all( '#<button type="submit" class="wpcpm-button"[ >]#', $fresh ), 1 );
// The trial: the sentence, then the press it offers under it at the sentence's left edge, never hanging after its last
// word; and a rule of its own for the hidden state, since an author `display` beats the browser's `[hidden]`.
require_once __DIR__ . '/stubs/scroll-regions.php';
$calendar_css = (string) file_get_contents( dirname( __DIR__ ) . '/assets/css/calendar.css' );
$hint_rule    = scroll_css_decls( $calendar_css, '.wpcpm-calls__zone-hint' );
ck( 'the hint stacks its sentence and its button, each from the left, a small gap between them', array_intersect_key( $hint_rule, array_flip( array( 'display', 'flex-direction', 'align-items', 'gap', 'flex-basis' ) ) ), array( 'align-items' => 'flex-start', 'display' => 'flex', 'flex-basis' => '100%', 'flex-direction' => 'column', 'gap' => '0.5em' ) );
ck( 'and stays hidden until the script opens it', scroll_css_decls( $calendar_css, '.wpcpm-calls__zone-hint[hidden]' ), array( 'display' => 'none' ) );
// The review's fix pass: `data-wpcpm-label` is the forms script's, which writes it back over a button after a Back.
ck( 'and its words sit in an attribute of the calendar\'s own, never in the one the forms script keeps a pressed button\'s label in', false === strpos( $fresh, 'data-wpcpm-label' ), true );
ck( 'after the select, so its value is the one the zone handler reads', strpos( $fresh, 'data-wpcpm-zone-save' ) > strpos( $fresh, '</select>' ), true );
ck( 'inside the zone form, whose own button still saves the select', array( strpos( $fresh, 'data-wpcpm-zone-save' ) < strpos( $fresh, '</form>' ), false !== strpos( $fresh, '<button type="submit" class="wpcpm-button">Use this timezone</button>' ) ), array( true, true ) );

// Fix round, F3: a site whose zone is a raw offset, which PHP's list of zones does not hold. The select prints it as its
// one selected option, and says which zone it shows, and its label, where the script reads them.
$offset = zone_form( false, '+05:45' );
ck( 'a raw UTC offset the list does not hold is printed as the select\'s one selected option, and the select names it and its label', array(
	substr_count( $offset, "selected='selected'" ),
	false !== strpos( $offset, "<option value=\"+05:45\" selected='selected'>+05:45</option>" ),
	false !== strpos( $offset, '<select id="wpcpm-call-zone" name="timezone" data-wpcpm-zone="+05:45" data-wpcpm-zone-label="+05:45">' ),
), array( 1, true, true ) );

$chose = zone_form( true, 'America/Chicago' );
ck( 'a student who chose a zone gets no hint and no second button', array( strpos( $chose, 'data-wpcpm-zone-hint' ), strpos( $chose, 'data-wpcpm-zone-save' ) ), array( false, false ) );

/**
 * The markup without the zones nobody chose. The list is PHP's own and changes with its releases (Coyhaique came in
 * 2025), so a pin on every byte would fail on another PHP with nothing changed in the plugin.
 */
function without_zone_list( $html ) {
	return (string) preg_replace( '#<option value="[A-Za-z_]+/[^"]*">[^<]*</option>\s*#', '', (string) $html );
}

// Pin the off-the-parts output byte for byte before changing anything.
ck( 'off the parts the zone form stays byte for byte', array( md5( without_zone_list( $fresh ) ), md5( without_zone_list( $offset ) ), md5( without_zone_list( $chose ) ) ), array( '4197ffe4ccdd61b51c43a1f6e3c2b10b', 'a619e1a8eaa13b35b6d7cb644cbee1b6', 'b305d501d14a67e1ab532cac919222c7' ) );
WPCPM_UI::set_live( array( 'administrator', 'institution' ) );
WPCPM_UI::enter( 'report-cards' );
ck( 'entering report-cards while it is off keeps the zone form byte for byte', zone_form( false, 'UTC' ), $fresh );
WPCPM_UI::leave();
WPCPM_UI::enter( 'institution' );
ck( 'another live surface keeps the zone form byte for byte', zone_form( false, 'UTC' ), $fresh );
WPCPM_UI::leave();

// Gate B: on the parts branch, the select is a long shared field with its label above it, Use this timezone
// stays quiet in the action row, and the device hint uses the parts' muted intro and secondary button.
WPCPM_UI::set_live( array( 'report-cards' ) );
WPCPM_UI::enter( 'report-cards' );
$parts_fresh  = zone_form( false, 'UTC' );
$parts_offset = zone_form( false, '+05:45' );
$parts_chose  = zone_form( true, 'America/Chicago' );
WPCPM_UI::leave();
WPCPM_UI::set_live( null );

ck( 'on the parts the zone form carries the parts marker, shared nonce and hidden action', array(
	false !== strpos( $parts_fresh, '<form class="wpcpm-calls__zone wpcpm-calls__zone--parts" method="post" action="https://example.test/wp-admin/admin-post.php" data-wpcpm-once data-wpcpm-busy="Saving…">' ),
	0 === substr_count( $parts_fresh, 'id="_wpnonce"' ),
	false !== strpos( $parts_fresh, '<input type="hidden" name="action" value="wpcpm_set_timezone" />' ),
), array( true, true, true ) );
ck( 'on the parts the timezone select is a long shared field with Show times in above it and both script hooks', array(
	false !== strpos( $parts_fresh, '<div class="wpcpm-ui-field"><label class="wpcpm-ui-field__label" for="wpcpm-call-zone">Show times in</label><select class="wpcpm-ui-field__control wpcpm-ui-field__control--select wpcpm-ui-field__control--long" id="wpcpm-call-zone" name="timezone" data-wpcpm-zone="UTC" data-wpcpm-zone-label="UTC">' ),
	1 === substr_count( $parts_fresh, '<option value="UTC" selected>UTC</option>' ),
	1 === preg_match_all( '/<option value="[^"]*" selected>/', $parts_fresh ),
), array( true, true, true ) );
ck( 'on the parts Use this timezone stays the quiet button in the action row', false !== strpos( $parts_fresh, '<div class="wpcpm-ui-actions"><button type="submit" class="wpcpm-btn wpcpm-btn--quiet">Use this timezone</button></div>' ), true );
ck( 'on the parts a student with no saved zone gets the hint with muted intro and secondary submit button', array(
	false !== strpos( $parts_fresh, '<div class="wpcpm-calls__zone-hint" data-wpcpm-zone-hint hidden>' ),
	false !== strpos( $parts_fresh, '<p class="wpcpm-ui-intro wpcpm-ui-intro--muted"><span data-wpcpm-zone-text data-wpcpm-words="Your device is set to %1$s, and the times here are in %2$s."></span></p>' ),
	false !== strpos( $parts_fresh, '<button type="submit" class="wpcpm-btn wpcpm-btn--secondary" name="timezone" data-wpcpm-zone-save data-wpcpm-words="Show times in %s">Use my device&#039;s timezone</button></div>' ),
	false === strpos( $parts_fresh, 'wpcpm-button--secondary' ),
	false === strpos( $parts_fresh, 'data-wpcpm-label' ),
	strpos( $parts_fresh, 'data-wpcpm-zone-save' ) > strpos( $parts_fresh, '</select>' ),
	strpos( $parts_fresh, 'data-wpcpm-zone-save' ) < strpos( $parts_fresh, '</form>' ),
), array( true, true, true, true, true, true, true ) );
ck( 'on the parts a raw UTC offset prints first as the one selected option with both script hooks', array(
	false !== strpos( $parts_offset, 'id="wpcpm-call-zone" name="timezone" data-wpcpm-zone="+05:45" data-wpcpm-zone-label="+05:45"><option value="+05:45" selected>+05:45</option>' ),
	1 === preg_match_all( '/<option value="[^"]*" selected>/', $parts_offset ),
), array( true, true ) );
ck( 'on the parts a student who chose a zone gets no hint and no second button', array( strpos( $parts_chose, 'data-wpcpm-zone-hint' ), strpos( $parts_chose, 'data-wpcpm-zone-save' ) ), array( false, false ) );

$parts_zone_rule = scroll_css_decls( $calendar_css, '.wpcpm-calls__zone--parts' );
$parts_long_rule = scroll_css_decls( $calendar_css, '.wpcpm-calls__zone--parts .wpcpm-ui-field .wpcpm-ui-field__control--long' );
$parts_hint_rule = scroll_css_decls( $calendar_css, '.wpcpm-calls__zone--parts .wpcpm-calls__zone-hint' );
ck( 'on the parts the zone and its button stand on one line, the button level with the box, the long select is held to its card, and the hint takes the line under them, 8px to its button', array(
	$parts_zone_rule,
	$parts_long_rule,
	array_intersect_key( $parts_hint_rule, array_flip( array( 'align-items', 'display', 'flex-direction', 'font-size', 'gap', 'margin-top', 'opacity' ) ) ),
	scroll_css_decls( $calendar_css, '.wpcpm-calls__zone--parts .wpcpm-calls__zone-hint[hidden]' ),
	scroll_css_decls( $calendar_css, '.wpcpm-calls__zone--parts .wpcpm-calls__zone-hint > .wpcpm-ui-intro--muted' ),
), array(
	array( 'align-items' => 'flex-end', 'display' => 'flex', 'flex-wrap' => 'wrap', 'gap' => '12px', 'margin' => '0 0 16px' ),
	array( 'max-width' => 'min( 100%, 640px )', 'min-width' => 'min( 200px, 100% )' ),
	array( 'align-items' => 'flex-start', 'display' => 'flex', 'flex-direction' => 'column', 'font-size' => 'inherit', 'gap' => '8px', 'margin-top' => '4px', 'opacity' => '1' ),
	array( 'display' => 'none' ),
	array( 'margin' => '0' ),
) );

/** One day's slots as a student reads them, or as a manager booking for one does. */
function day_slots( $chosen, $on_behalf ) {
	WPCPM_Mentor_Availability::$chosen = $chosen;
	$draw = new ReflectionMethod( 'WPCPM_Call_Calendar', 'render_day' );
	if ( PHP_VERSION_ID < 80100 ) {
		$draw->setAccessible( true );
	}
	$start = gmmktime( 9, 0, 0, 7, 15, 2036 );
	ob_start();
	$draw->invoke( null, array( '2036-07-15' => array( array( 'start' => $start, 'end' => $start + 1800 ) ) ), '2036-07-15', new DateTimeZone( 'Europe/Warsaw' ), new WP_User(), $on_behalf );
	return (string) ob_get_clean();
}

// The second half of WordPress/WPCredits#311: the zone stands out above the slots, and a student who has saved none is told.
$unsaved = day_slots( false, false );
ck( 'the zone the slots are in is named above them, set apart from the sentence', false !== strpos( $unsaved, '<p class="wpcpm-slots__zone">Times in <strong>Europe / Warsaw</strong>.</p>' ), true );
ck( 'a student who has saved no zone is told so', 1 === substr_count( $unsaved, '<p class="wpcpm-slots__unsaved">' ), true );
ck( 'before the first slot', strpos( $unsaved, 'wpcpm-slots__unsaved' ) < strpos( $unsaved, 'wpcpm-slots__button' ), true );
ck( 'and not once a zone is saved', strpos( day_slots( true, false ), 'wpcpm-slots__unsaved' ), false );
ck( 'nor to a manager booking for them, who cannot save it', strpos( day_slots( false, true ), 'wpcpm-slots__unsaved' ), false );

$node = trim( (string) shell_exec( 'command -v node 2>/dev/null' ) );

if ( '' === $node ) {
	echo "skip calendar.js was not run: node is not on the path\n";
} else {
	$out    = array();
	$status = 0;
	exec( escapeshellarg( $node ) . ' ' . escapeshellarg( __DIR__ . '/js/calendar-zone.js' ) . ' ' . escapeshellarg( dirname( __DIR__ ) . '/assets/js/calendar.js' ) . ' ' . escapeshellarg( $fresh ) . ' ' . escapeshellarg( $offset ) . ' 2>&1', $out, $status );

	$ran = 0;
	$bad = 0;
	foreach ( $out as $line ) {
		if ( 0 === strpos( $line, 'ok   ' ) || 0 === strpos( $line, 'FAIL ' ) ) {
			++$ran;
			$bad += 0 === strpos( $line, 'FAIL ' ) ? 1 : 0;
		}
		if ( '' !== trim( $line ) ) {
			echo $line . "\n";
		}
	}
	$fail += $bad;
	ck( 'calendar.js ran its scenarios, the drawn forms among them, and node agreed with what it printed', array( $ran >= 7, $status ), array( true, $bad ? 1 : 0 ) );

	$parts_out    = array();
	$parts_status = 0;
	exec( escapeshellarg( $node ) . ' ' . escapeshellarg( __DIR__ . '/js/calendar-zone.js' ) . ' ' . escapeshellarg( dirname( __DIR__ ) . '/assets/js/calendar.js' ) . ' ' . escapeshellarg( $parts_fresh ) . ' ' . escapeshellarg( $parts_offset ) . ' 2>&1', $parts_out, $parts_status );

	$parts_ran = 0;
	$parts_bad = 0;
	foreach ( $parts_out as $line ) {
		if ( 0 === strpos( $line, 'ok   ' ) || 0 === strpos( $line, 'FAIL ' ) ) {
			++$parts_ran;
			$parts_bad += 0 === strpos( $line, 'FAIL ' ) ? 1 : 0;
		}
		if ( '' !== trim( $line ) ) {
			echo $line . "\n";
		}
	}
	$fail += $parts_bad;
	ck( 'calendar.js ran its scenarios on the parts zone forms too, and node agreed with what it printed', array( $parts_ran >= 7, $parts_status ), array( true, $parts_bad ? 1 : 0 ) );
}

echo $fail ? "\n$fail FAILED\n" : "\nALL PASS\n";
exit( $fail ? 1 : 0 );
