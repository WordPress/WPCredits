<?php
/**
 * The one field for a long list, drawn on its own (`WPCPM_Dashboards::render_combo()`).
 *
 * The Viewing as switcher draws it inside its form (bin/test-dashboard-switcher.php holds that
 * markup, byte for byte, and runs assets/js/switcher.js on it); the Emails tool's Log draws it as its
 * Email filter, in a form of its own. What each block pins, and why:
 *
 * - **The label is the field's.** switcher.js finds its parts through their ARIA: the field names
 *   its list, the list names the label, the label names the select. A form that drew its own label
 *   without the `-label` id would leave the list naming nothing, and the script would leave the
 *   select where it is. So the label's id is the list's `aria-labelledby`, its `for` the select's
 *   id, and the field's `aria-controls` the list's id.
 * - **The options are drawn as given.** The caller sorts them: the switcher A to Z, the Log A to Z
 *   after its "Every email". The chosen one is selected, and only it.
 * - **The count's sentence is the caller's**, with the switcher's "Names in the list: %s" when none
 *   is given.
 * - **A refused answer marks both controls.** A form that bounced a post passes `invalid`, and the
 *   select and the field a person types into both carry `aria-invalid="true"`, ahead of what describes
 *   them; with no refusal neither does.
 * - **No form, no Show and no note**: those are the switcher's. The script is registered and
 *   enqueued by the field, so a page that draws one loads it.
 *
 * Run from the plugin root:  php bin/test-combo-field.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/wp-content/plugins/wpcredits-program-manager/' );
define( 'WPCPM_VERSION', 'test' );

$GLOBALS['opts']       = array();
$GLOBALS['registered'] = array();
$GLOBALS['enqueued']   = array();

function __( $s, $d = null ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function esc_attr( $s ) { return esc_html( $s ); }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
// Core's, as `selected()` writes it: a string comparison, so 7 and '7' are one value.
function selected( $a, $b, $echo = true ) {
	$out = ( (string) $a === (string) $b ) ? " selected='selected'" : '';
	if ( $echo ) { echo $out; }
	return $out;
}
function wp_register_script( $h, $src, $deps = array(), $ver = false, $footer = false ) {
	$GLOBALS['registered'][ $h ] = array( 'src' => $src, 'deps' => $deps, 'ver' => $ver, 'footer' => $footer );
}
function wp_script_is( $h, $list = 'enqueued' ) {
	return 'registered' === $list ? isset( $GLOBALS['registered'][ $h ] ) : in_array( $h, $GLOBALS['enqueued'], true );
}
function wp_enqueue_script( $h ) { $GLOBALS['enqueued'][] = $h; }
function remove_accents( $text, $locale = '' ) { return (string) $text; }

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboards.php';

$fails = 0;
$total = 0;

function ck( $label, $got, $want ) {
	global $fails, $total;

	++$total;

	if ( $got === $want ) {
		printf( "ok   %s\n", $label );
		return;
	}

	++$fails;
	printf( "FAIL %s\n     got:  %s\n     want: %s\n", $label, var_export( $got, true ), var_export( $want, true ) );
}

/**
 * Draw one field and hand back its markup.
 *
 * @param array $more Arguments to add, or to put in place of the ones below.
 * @return string
 */
function combo( array $more = array() ) {
	ob_start();

	WPCPM_Dashboards::render_combo(
		array_merge(
			array(
				'id'      => 'wpcpm-test-email',
				'name'    => 'email',
				'options' => array( '' => 'Every email', 'call-booked' => 'Call booked', 'call-cancelled' => 'Call canceled', 'other' => 'Other email' ),
				'current' => 'call-booked',
				'label'   => 'Email',
				'find'    => 'Type to find an email',
				'none'    => 'No email has that name.',
				'count'   => 'Emails in the list: %s',
			),
			$more
		)
	);

	return (string) ob_get_clean();
}

ck( 'WPCPM_Dashboards draws the field on its own', method_exists( 'WPCPM_Dashboards', 'render_combo' ), true );

$html = combo();

preg_match( '#<label for="([^"]*)" id="([^"]*)">([^<]*)</label>#', $html, $label );
preg_match( '#<select name="([^"]*)" id="([^"]*)" autocomplete="off">#', $html, $select );
preg_match( '#<input type="text" id="([^"]*)"[^>]*aria-controls="([^"]*)"#', $html, $field );
preg_match( '#<ul id="([^"]*)" class="wpcpm-dashboard__switcher-list" role="listbox" aria-labelledby="([^"]*)" hidden></ul>#', $html, $list );

ck( 'the field draws its label, with the id its list is labeled by', array( $label[1] ?? null, $label[2] ?? null, $label[3] ?? null ), array( 'wpcpm-test-email', 'wpcpm-test-email-label', 'Email' ) );
ck( 'the three links switcher.js follows hold: the field names its list, the list names the label, the label names the select', array( ( $field[2] ?? 'a' ) === ( $list[1] ?? 'b' ), ( $list[2] ?? 'a' ) === ( $label[2] ?? 'b' ), ( $label[1] ?? 'a' ) === ( $select[2] ?? 'b' ) ), array( true, true, true ) );
ck( 'the select posts the name given', $select[1] ?? null, 'email' );

preg_match_all( '#<option value="([^"]*)"( selected=\'selected\')?>([^<]*)</option>#', $html, $options, PREG_SET_ORDER );
ck( 'the options are drawn in the order given, and the chosen one alone is selected', array_map( function ( $o ) { return $o[1] . ( '' !== $o[2] ? '*' : '' ) . '=' . $o[3]; }, $options ), array( '=Every email', 'call-booked*=Call booked', 'call-cancelled=Call canceled', 'other=Other email' ) );
ck( 'the field and its parts are drawn hidden, after the select', array( false !== strpos( $html, '<div class="wpcpm-dashboard__switcher-combo" hidden>' ), strpos( $html, '</select>' ) < strpos( $html, 'wpcpm-dashboard__switcher-combo' ) ), array( true, true ) );
ck( 'the status line carries the caller\'s count and no-match sentences', false !== strpos( $html, '<span class="wpcpm-dashboard__switcher-status" role="status" data-wpcpm-count="Emails in the list: %s" data-wpcpm-none="No email has that name."></span>' ), true );
ck( 'and with no count given, the switcher\'s', false !== strpos( combo( array( 'count' => '' ) ), 'data-wpcpm-count="Names in the list: %s"' ), true );
ck( 'no form, no Show and no note: those are the switcher\'s', array( strpos( $html, '<form' ), strpos( $html, '<button' ), strpos( $html, 'switcher-note' ) ), array( false, false, false ) );
ck( 'the field loads the script that works it, registered once in the footer', array( $GLOBALS['enqueued'][0] ?? null, $GLOBALS['registered'][ WPCPM_Dashboards::SWITCHER_SCRIPT ]['src'] ?? null, $GLOBALS['registered'][ WPCPM_Dashboards::SWITCHER_SCRIPT ]['footer'] ?? null ), array( WPCPM_Dashboards::SWITCHER_SCRIPT, WPCPM_PLUGIN_URL . 'assets/js/switcher.js', true ) );

// A form's field (the mentor application's country, 1.122.31): the label carries the form's Required
// mark, and the select and the field are both described by the question's hint and problem, so what
// a screen reader hears does not change when the script swaps one for the other.
$marked = combo(
	array(
		'mark'        => 'Required',
		'describedby' => 'wpcpm-test-email-help wpcpm-test-email-problem',
	)
);
ck(
	'a form can mark its label and describe its select and its field',
	array( false !== strpos( $marked, '<label for="wpcpm-test-email" id="wpcpm-test-email-label">Email <span class="wpcpm-field__required">Required</span></label>' ), false !== strpos( $marked, '<select name="email" id="wpcpm-test-email" autocomplete="off" aria-describedby="wpcpm-test-email-help wpcpm-test-email-problem">' ), 1 === preg_match( '#<input type="text" id="wpcpm-test-email-input"[^>]* aria-describedby="wpcpm-test-email-help wpcpm-test-email-problem" />#', $marked ) ),
	array( true, true, true )
);
ck( 'and a field asked for neither draws neither', array( strpos( $html, 'wpcpm-field__required' ), strpos( $html, 'aria-describedby' ) ), array( false, false ) );

// A form that refused the answer marks the field a person types into, and the select behind it, as
// invalid: the sentence under the question is the words, and this is the same news for a screen reader.
// The attribute comes before `aria-describedby`, as the forms' other fields write the pair.
$refused = combo(
	array(
		'invalid'     => true,
		'describedby' => 'wpcpm-test-email-problem',
	)
);
ck(
	'a field the form refused marks the select and the field it stands for as invalid, ahead of what describes them',
	array( false !== strpos( $refused, '<select name="email" id="wpcpm-test-email" autocomplete="off" aria-invalid="true" aria-describedby="wpcpm-test-email-problem">' ), 1 === preg_match( '#<input type="text" id="wpcpm-test-email-input"[^>]* placeholder="Type to find an email" aria-invalid="true" aria-describedby="wpcpm-test-email-problem" />#', $refused ), substr_count( $refused, 'aria-invalid' ) ),
	array( true, true, 2 )
);
ck( 'invalid on its own marks both and describes neither', array( substr_count( combo( array( 'invalid' => true ) ), 'aria-invalid="true"' ), strpos( combo( array( 'invalid' => true ) ), 'aria-describedby' ) ), array( 2, false ) );
ck( 'a field not refused carries neither, by default and when asked for false', array( strpos( $html, 'aria-invalid' ), strpos( combo( array( 'invalid' => false ) ), 'aria-invalid' ) ), array( false, false ) );

// A field that takes a name that is not on its list (the Partnership card's Part of): the select carries the words of the
// extra row for the script, and a browser without the script is given a box for the name, after the select.
$adds = combo(
	array(
		'add'       => 'New email: %s',
		'add_name'  => 'email_new',
		'add_label' => 'Or the name of an email that is not on the list',
	)
);
ck( 'a field that takes a new name carries the extra row\'s words on its select', false !== strpos( $adds, '<select name="email" id="wpcpm-test-email" autocomplete="off" data-wpcpm-add="New email: %s">' ), true );
ck(
	'and, for a browser without the script, a labeled box for the name, after the select',
	1 === preg_match( '#</select> <noscript><span class="wpcpm-dashboard__switcher-new"><label for="wpcpm-test-email-new">Or the name of an email that is not on the list</label> <input type="text" id="wpcpm-test-email-new" name="email_new" value="" autocomplete="off"></span></noscript> <div class="wpcpm-dashboard__switcher-combo" hidden>#', $adds ),
	true
);
$boxed = combo( array( 'add' => 'New email: %s', 'add_name' => 'email_new', 'add_label' => 'Or a new one', 'box_class' => 'box box--select', 'add_class' => 'box' ) );
ck( 'the box takes its own class, never the select\'s: a text box is not drawn as a list', array( false !== strpos( $boxed, '<input type="text" id="wpcpm-test-email-new" class="box" name="email_new" value="" autocomplete="off">' ), false !== strpos( $boxed, '<select class="box box--select" name="email"' ) ), array( true, true ) );
ck( 'with no class of its own the box has none, whatever the select\'s', false !== strpos( combo( array( 'add' => 'New email: %s', 'add_name' => 'email_new', 'add_label' => 'Or a new one', 'box_class' => 'box box--select' ) ), '<input type="text" id="wpcpm-test-email-new" name="email_new" value="" autocomplete="off">' ), true );
ck( 'the words alone print no box', array( false !== strpos( combo( array( 'add' => 'New email: %s' ) ), 'data-wpcpm-add="New email: %s"' ), strpos( combo( array( 'add' => 'New email: %s' ) ), '<noscript>' ) ), array( true, false ) );
ck( 'a box is printed only with the words', array( strpos( combo( array( 'add_name' => 'email_new', 'add_label' => 'Or a new one' ) ), 'data-wpcpm-add' ), strpos( combo( array( 'add_name' => 'email_new', 'add_label' => 'Or a new one' ) ), '<noscript>' ) ), array( false, false ) );
ck( 'the words are escaped as an attribute', false !== strpos( combo( array( 'add' => 'New "email": %s' ) ), 'data-wpcpm-add="New &quot;email&quot;: %s"' ), true );
ck( 'a field that takes no new name prints neither, as before', array( strpos( $html, 'data-wpcpm-add' ), strpos( $html, '<noscript>' ) ), array( false, false ) );

// The switcher draws its fields through this one, so the two cannot drift apart.
$source = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboards.php' );
$body   = preg_match( '/function render_switcher\(.*?\n\t}\n/s', $source, $found ) ? $found[0] : '';
ck( 'render_switcher() draws its label, list and field through render_combo(), and prints none of them itself', array( false !== strpos( $body, 'self::render_combo(' ), strpos( $body, '<select' ), strpos( $body, '<label' ), strpos( $body, 'role="combobox"' ) ), array( true, false, false, false ) );

// Gate B, 18 Dec (Codex rvgb3 finding 4): WPCPM_UI::field()'s `data` is for the boxes it draws itself; a combo is the
// shared combobox's, which takes no hooks of the caller's, so a combo with `data` prints exactly as one without.
foreach ( array( 'includes/class-wpcpm-form-errors.php', 'includes/class-wpcpm-ui.php' ) as $part_file ) {
	require_once WPCPM_PLUGIN_DIR . $part_file;
}
$combo_args = array( 'id' => 'wpcpm-test-pick', 'name' => 'pick', 'label' => 'Pick', 'type' => 'combo', 'options' => array( 'a' => 'Alpha' ), 'find' => 'Find', 'none' => 'None', 'count' => 'Count' );
$combo_with = WPCPM_UI::field( $combo_args + array( 'data' => array( 'wpcpm-zone' => 'x' ) ) );
ck( 'a combo field with data prints exactly as one without, and carries none', array( $combo_with === WPCPM_UI::field( $combo_args ), false !== strpos( $combo_with, 'data-wpcpm-zone' ), false !== strpos( $combo_with, 'id="wpcpm-test-pick' ) ), array( true, false, true ) );

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILURE(S)', $fails ) : 'ALL PASS', $total );

exit( $fails ? 1 : 0 );
