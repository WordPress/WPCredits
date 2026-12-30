<?php
/**
 * The world of what students send through a form, as the Administrator Dashboard shows it (1.123.140): the settings, the
 * plugin's own classes the drawing needs, the dashboard's addresses, and a request drawn and a press made on it.
 *
 * Used by bin/test-student-registrations-view.php and bin/test-student-interests-card.php, which load the class they
 * check after it.
 *
 * @package WPCreditsProgramManager
 */

require_once __DIR__ . '/mentor-applications.php';
require_once __DIR__ . '/plain-address.php';

$GLOBALS['settings'] = array();

function is_admin() { return false; }
function wp_get_referer() { return 'https://example.test/administrator-dashboard/'; }
function wp_referer_field( $echo = true ) { return '<input type="hidden" name="_wp_http_referer" value="/administrator-dashboard/" />'; }
function _x( $text, $context, $domain = null ) { return $text; }
function wp_nonce_ays( $action ) { throw new Exception( 'ays:' . $action ); }

/** The settings the registration reads. */
class WPCPM_Settings {
	public static function get() { return $GLOBALS['settings']; }
	public static function get_value( $key, $fallback = null ) { return array_key_exists( $key, $GLOBALS['settings'] ) ? $GLOBALS['settings'][ $key ] : $fallback; }
	public static function is_connected() { return false; }
	public static function airtable_record_url( $table_key, $record_id ) { return 'https://airtable.com/never'; }
}

foreach ( array(
	'modules/class-wpcpm-mentors-sync.php',
	'modules/class-wpcpm-institution-student-form.php',
	'modules/class-wpcpm-student-registration.php',
	'class-wpcpm-typed-text.php',
	'class-wpcpm-airtable.php',
	'modules/class-wpcpm-institutions-index.php',
	'modules/class-wpcpm-student-airtable-row.php',
	'class-wpcpm-ceiling.php',
	'class-wpcpm-lock.php',
	'class-wpcpm-form-guard.php',
	'modules/class-wpcpm-student-registration-process.php',
	'class-wpcpm-roles.php',
	'class-wpcpm-request.php',
	'class-wpcpm-field-value.php',
	'class-wpcpm-form-stash.php',
	'class-wpcpm-dashboards.php',
	'modules/class-wpcpm-sponsors-index.php',
	'modules/class-wpcpm-test-institutions.php',
	'modules/class-wpcpm-start-pages.php',
	'modules/class-wpcpm-student-registration-form.php',
	'class-wpcpm-program.php',
	'modules/class-wpcpm-enrollment-states.php',
	'class-wpcpm-flash.php',
	'class-wpcpm-dates.php',
	'class-wpcpm-icons.php',
	'class-wpcpm-dates.php',
	'class-wpcpm-ui.php',
	'class-wpcpm-dashboard-card.php',
	'class-wpcpm-list-state.php',
	'class-wpcpm-admin-redirects.php',
	'class-wpcpm-return.php',
) as $file ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/' . $file;
}
require_once __DIR__ . '/guide-jobs.php';
require_once __DIR__ . '/caps.php';
require_once __DIR__ . '/options-lock-wpdb.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-registrations-tab.php';

$fails = 0;
$total = 0;

/** One check. */
function ck( $what, $got, $want ) {
	global $fails, $total;
	++$total;
	if ( $got === $want ) {
		echo "  ok   $what\n";
		return;
	}
	++$fails;
	echo "  FAIL $what\n       got  " . json_encode( $got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n       want " . json_encode( $want, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n";
}

/** The record, as far as the drawing asks. */
class WPCPM_People { public static function on_site(): bool { return ! empty( $GLOBALS['settings']['people_on_site'] ); } }
class WPCPM_People_Views { public static function list_view() { return array( 'enrollments' => $GLOBALS['enrollments'] ); } }
/** The dashboard's addresses. */
class WPCPM_Administrators_Cards { const SHELL = array( 'prefix' => 'wpcpm-', 'section_class' => 'wpcpm-administrator__card', 'details_class' => 'wpcpm-administrator__disclosure', 'id_on' => 'section', 'title_id' => true ); }
class WPCPM_Administrators_Dashboard {
	const VIEW_ARG       = 'wpcpm_view';
	const VIEW_STUDENTS  = 'students';
	const ARG_ENROLLMENT = 'wpcpm_enrollment';
	public static function page_url() { return 'https://example.test/administrator-dashboard/'; }
	const ARG_CARD       = 'wpcpm_card';
	public static function is_view( $view ) { return in_array( $view, array( 'students', 'student-registrations' ), true ); }
	public static function view_url( $view ) { return wpcpm_test_view_address( self::page_url() . '?wpcpm_view=' . $view, (string) $view ); }
	public static function show_arg( $view ) { return 'student-registrations' === $view ? 'wpcpm_registrations_show' : ''; }
	public static function card_url( $card ) { return self::page_url() . '?wpcpm_card=' . $card; }
	public static function asked_card_url( $card, array $args = array(), $item = '' ) { return add_query_arg( array( 'wpcpm_card' => $card ) + $args, self::page_url() ) . '#' . ( '' !== $item ? $item : 'wpcpm-' . $card ); }
}

/** What a drawing prints, as a request of its own: what the last one took from the outcomes is not remembered. */
function drawn( callable $draw, array $get = array() ) {
	$_POST    = array();
	$_GET     = $get;
	$_REQUEST = $get;
	$taken    = new ReflectionProperty( 'WPCPM_Flash', 'taken' );
	if ( PHP_VERSION_ID < 80100 ) { $taken->setAccessible( true ); }
	$taken->setValue( null, array() );
	WPCPM_Dashboard_Card::forget();
	WPCPM_UI::enter( 'administrator' );
	ob_start();
	$draw();
	$html = (string) ob_get_clean();
	WPCPM_UI::leave();
	$_GET = array();
	return $html;
}
/** The words of some markup. */
function plain( $html ) {
	return trim( (string) preg_replace( '/\s+/', ' ', html_entity_decode( strip_tags( preg_replace( '#</(p|div|td|th|span|li|dt|dd)>#', ' ', (string) $html ) ), ENT_QUOTES ) ) );
}
/** Whether some words are on the page. */
function says( $html, $words ) { return false !== strpos( plain( $html ), $words ); }
/**
 * A press made on what was drawn, with every hidden field its form carries: the outcome it leaves and where it goes.
 */
function pressed( $html, $action, $field, $id, callable $handler, array $more = array() ) {
	$form = '';
	foreach ( explode( '<form', $html ) as $piece ) {
		if ( false !== strpos( $piece, 'value="' . $action . '"' ) && false !== strpos( $piece, 'name="' . $field . '" value="' . $id . '"' ) ) {
			$form = (string) strstr( $piece . '</form>', '</form>', true );
			break;
		}
	}
	if ( '' === $form ) {
		return 'no such form';
	}
	preg_match_all( '#<input type="hidden"[^>]*name="([^"]+)" value="([^"]*)"#', $form, $m, PREG_SET_ORDER );
	$query = array();
	foreach ( $m as $one ) { $query[] = rawurlencode( html_entity_decode( $one[1], ENT_QUOTES ) ) . '=' . rawurlencode( html_entity_decode( $one[2], ENT_QUOTES ) ); }
	parse_str( implode( '&', $query ), $post );
	$_POST    = array_merge( $post, $more );
	$_REQUEST = $_POST;
	$_GET     = array();
	$stop     = run( $handler )['stop'];
	$_POST    = array();
	$flash    = get_user_meta( 9, 'wpcpm_flash', true );
	return array( is_array( $flash ) && isset( $flash['students_admin'] ) ? $flash['students_admin'] : null, $stop );
}
