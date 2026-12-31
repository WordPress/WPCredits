<?php
/**
 * The Administrators module: the front end it starts, and no screen of its own in wp-admin.
 *
 * What this pins:
 *
 * - The module boots the Administrator Dashboard, the Administrator guide and the program updates, and hooks nothing
 *   else: the old list of accounts (its screen, its rows-per-page choice, its invitation action) is gone.
 * - It is in no menu and draws nothing. The accounts are WordPress's own and stand on its Users screen, where the old
 *   address leads (bin/test-admin-redirects.php), and an Administrator who cannot manage the program is named under
 *   Scheduled tasks and health (bin/test-administrators-dashboard.php).
 * - Activation makes the dashboard's page; uninstall deletes the page's two options and the rows-per-page choice the old
 *   list left on accounts, under the name it always had.
 *
 * Run from the plugin root:  php bin/test-administrators-module.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );

$GLOBALS['did'] = array();

function __( $text, $domain = null ) { return $text; }
function add_action( ...$args ) { $GLOBALS['did'][] = 'add_action ' . $args[0]; }
function add_filter( ...$args ) { $GLOBALS['did'][] = 'add_filter ' . $args[0]; }
function delete_option( $name ) { $GLOBALS['did'][] = 'delete_option ' . $name; }
function delete_metadata( $type, $id, $key, $value = '', $all = false ) { $GLOBALS['did'][] = 'delete_metadata ' . $type . ' ' . $key . ( $all ? ' of every account' : '' ); }

class WPCPM_Roles {
	const ROLE_ADMIN = 'administrator';
}
class WPCPM_Administrators_Dashboard {
	const OPT_PAGE        = 'example_page';
	const OPT_TITLE_FIXED = 'example_title_fixed';
	public static function init() { $GLOBALS['did'][] = 'the dashboard'; }
	public static function ensure_page() { $GLOBALS['did'][] = 'the page'; }
}
class WPCPM_Administrator_Guide_View {
	public static function init() { $GLOBALS['did'][] = 'the guide'; }
}
class WPCPM_Administrator_Updates_View {
	public static function init() { $GLOBALS['did'][] = 'the updates'; }
}

require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-module.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-administrators.php';

$fails = 0;
$total = 0;

function ck( $label, $actual, $expected ) {
	global $fails, $total;
	++$total;
	$ok = $actual === $expected;
	if ( ! $ok ) {
		++$fails;
	}
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n";
	if ( ! $ok ) {
		echo '     exp: ' . var_export( $expected, true ) . "\n     got: " . var_export( $actual, true ) . "\n";
	}
}

/**
 * What a step did, in order.
 *
 * @param callable $step The step.
 * @return string[]
 */
function did( callable $step ) {
	$GLOBALS['did'] = array();
	$step();
	return $GLOBALS['did'];
}

$module = new WPCPM_Administrators();

ck( 'it is the Administrators module, over WordPress\'s own role', array( $module->id(), $module->label(), $module->role() ), array( 'administrators', 'Administrators', 'administrator' ) );
ck( 'at boot it starts the dashboard, the guide and the updates, and hooks nothing of its own', did( array( $module, 'boot' ) ), array( 'the dashboard', 'the guide', 'the updates' ) );
ck( 'it has no entry in wp-admin\'s menu', $module->in_menu(), false );

ob_start();
$hooked = did( array( $module, 'render_admin_page' ) );
ck( 'and no screen: nothing is drawn, nothing is done', array( ob_get_clean(), $hooked ), array( '', array() ) );

ck( 'nothing of the shared accounts screen is on it', class_uses( 'WPCPM_Administrators' ), array() );
ck( 'activation makes the dashboard\'s page', did( array( $module, 'activate' ) ), array( 'the page' ) );
ck( 'uninstall deletes the page\'s two options, and the rows-per-page choice the old list left on accounts', did( array( $module, 'uninstall' ) ), array( 'delete_option example_page', 'delete_option example_title_fixed', 'delete_metadata user wpcpm_administrators_per_page of every account' ) );

ck( 'its description, which no screen draws, names the role alone', $module->description(), 'Administrators use the built-in WordPress Administrator role.' );

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );
exit( $fails ? 1 : 0 );
