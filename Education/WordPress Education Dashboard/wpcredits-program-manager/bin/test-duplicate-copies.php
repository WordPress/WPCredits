<?php
/**
 * The copies of deleted rows, until the last one is erased.
 *
 * - A copy older than thirty days loses its sealed cells and stays as a log entry; a younger one keeps them.
 * - A copy nobody confirmed is erased at thirty days too, and its entry says so. One with no stored state or expiry
 *   goes by the day it was written.
 * - The daily event is booked while a copy still holds cells, and runs the erasing.
 * - The two events of the scan that is gone are cleared from a site that still has them booked; the daily one stays.
 * - The scan's report, which holds students' data, and the time of its last run are deleted on an update, once; no
 *   other option is touched.
 * - Deactivation takes the daily event off the clock and keeps the copies.
 *
 * Run from the plugin root:  php bin/test-duplicate-copies.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['posts']   = array();
$GLOBALS['meta']    = array();
$GLOBALS['cron']    = array();
$GLOBALS['cleared'] = array();
$GLOBALS['hooks']   = array();
$GLOBALS['types']   = array();
$GLOBALS['options'] = array();
$GLOBALS['deleted'] = array();

function __( $s, $d = null ) { return $s; }
function add_action( $hook, $cb, $priority = 10, $args = 1 ) { $GLOBALS['hooks'][ $hook ][ $priority ][] = array( $cb, $args ); }
function do_hook( $hook ) {
	$by = isset( $GLOBALS['hooks'][ $hook ] ) ? $GLOBALS['hooks'][ $hook ] : array();
	ksort( $by );
	foreach ( $by as $calls ) {
		foreach ( $calls as $call ) {
			call_user_func_array( $call[0], array_slice( array( '' ), 0, $call[1] ) );
		}
	}
}
function get_option( $name, $default = false ) { return array_key_exists( $name, $GLOBALS['options'] ) ? $GLOBALS['options'][ $name ] : $default; }
function delete_option( $name ) { $GLOBALS['deleted'][] = $name; unset( $GLOBALS['options'][ $name ] ); return true; }
function register_post_type( $type, $args ) { $GLOBALS['types'][ $type ] = $args; }
function get_post( $id ) { return isset( $GLOBALS['posts'][ (int) $id ] ) ? $GLOBALS['posts'][ (int) $id ] : null; }
function get_posts( $args ) {
	$ids = array();
	foreach ( $GLOBALS['posts'] as $id => $post ) {
		if ( $post->post_type === $args['post_type'] ) {
			$ids[] = $id;
		}
	}
	return $ids;
}
function get_post_meta( $id, $key, $single = false ) { return isset( $GLOBALS['meta'][ (int) $id ][ $key ] ) ? $GLOBALS['meta'][ (int) $id ][ $key ] : ''; }
function update_post_meta( $id, $key, $value ) { $GLOBALS['meta'][ (int) $id ][ $key ] = $value; return true; }
function wp_update_post( $args ) { $GLOBALS['posts'][ (int) $args['ID'] ]->post_content = $args['post_content']; return (int) $args['ID']; }
function wp_next_scheduled( $hook ) { return isset( $GLOBALS['cron'][ $hook ] ) ? $GLOBALS['cron'][ $hook ]['at'] : false; }
function wp_schedule_event( $at, $every, $hook ) { $GLOBALS['cron'][ $hook ] = array( 'at' => $at, 'every' => $every ); return true; }
function wp_clear_scheduled_hook( $hook ) {
	if ( isset( $GLOBALS['cron'][ $hook ] ) ) {
		$GLOBALS['cleared'][] = $hook;
		unset( $GLOBALS['cron'][ $hook ] );
	}
}

require_once __DIR__ . '/../includes/tools/class-wpcpm-duplicate-vault.php';

$failed = 0;
$passed = 0;

function ck( $what, $got, $want ) {
	global $failed, $passed;

	if ( $got === $want ) {
		++$passed;
		echo "ok    $what\n";
		return;
	}

	++$failed;
	echo "FAIL  $what\n      got:  " . var_export( $got, true ) . "\n      want: " . var_export( $want, true ) . "\n";
}

// A stored copy, as a site that ran the finder holds it: written `$days` ago, with the expiry thirty days after.
function copy_row( $id, $days, $state, $with_expiry = true ) {
	$written = time() - $days * DAY_IN_SECONDS;

	$GLOBALS['posts'][ $id ] = (object) array(
		'ID'            => $id,
		'post_type'     => 'wpcpm_dup_copy',
		'post_content'  => 'c2VhbGVk',
		'post_date_gmt' => gmdate( 'Y-m-d H:i:s', $written ),
	);
	$GLOBALS['meta'][ $id ]  = array( '_wpcpm_dup_record' => 'recEXAMPLE000' . $id );

	if ( '' !== $state ) {
		$GLOBALS['meta'][ $id ]['_wpcpm_dup_state'] = $state;
	}

	if ( $with_expiry ) {
		$GLOBALS['meta'][ $id ]['_wpcpm_dup_expires'] = $written + 30 * DAY_IN_SECONDS;
	}
}

function cells( $id ) {
	return $GLOBALS['posts'][ $id ]->post_content;
}

echo "=== Booting ===\n";

WPCPM_Duplicate_Vault::init();
$GLOBALS['cron'] = array(
	'wpcpm_duplicates_scan' => array( 'at' => 1, 'every' => 'wpcpm_three_hours' ),
	'wpcpm_duplicates_tick' => array( 'at' => 1, 'every' => false ),
);
$kept               = array(
	'wpcpm_settings'              => array( 'base_id' => 'appEXAMPLE' ),
);
$GLOBALS['options'] = $kept + array(
	'wpcpm_duplicates_report'    => array( 'rows' => array( 'student@example.test' ) ),
	'wpcpm_duplicates_last_scan' => 1,
	'wpcpm_duplicates_state'      => array( 'rows' => array( 'a student' ) ),
	'wpcpm_duplicates_last_error' => 'x',
);
do_hook( 'init' );

ck( 'the post type is registered, private and not on any screen', array( isset( $GLOBALS['types']['wpcpm_dup_copy'] ), $GLOBALS['types']['wpcpm_dup_copy']['public'] ?? null, $GLOBALS['types']['wpcpm_dup_copy']['show_ui'] ?? null ), array( true, false, false ) );
ck( 'the scan\'s two events a site still has booked are cleared, and the daily one is booked', array( $GLOBALS['cleared'], array_keys( $GLOBALS['cron'] ), $GLOBALS['cron']['wpcpm_duplicates_purge']['every'] ?? null ), array( array( 'wpcpm_duplicates_scan', 'wpcpm_duplicates_tick' ), array( 'wpcpm_duplicates_purge' ), 'daily' ) );

ck( 'no page view deletes anything', $GLOBALS['deleted'], array() );

$GLOBALS['deleted'] = array();
$booked             = $GLOBALS['cron'];
$GLOBALS['cleared'] = array();
do_hook( 'init' );
ck( 'a later request clears nothing, books nothing anew and deletes nothing', array( $GLOBALS['cleared'], $GLOBALS['cron'], $GLOBALS['deleted'] ), array( array(), $booked, array() ) );

echo "\n=== The daily event erases ===\n";

copy_row( 1, 31, 'deleted' );
copy_row( 2, 29, 'deleted' );
copy_row( 3, 31, 'pending' );
copy_row( 4, 29, 'pending' );
copy_row( 5, 31, '', false );
copy_row( 6, 29, '', false );

$GLOBALS['deleted'] = array();
do_hook( 'wpcpm_duplicates_purge' );

ck( 'all four options the scan kept are deleted, and no other', array( $GLOBALS['deleted'], $GLOBALS['options'] ), array( array( 'wpcpm_duplicates_report', 'wpcpm_duplicates_last_scan', 'wpcpm_duplicates_state', 'wpcpm_duplicates_last_error' ), $kept ) );

ck( 'a copy older than thirty days loses its cells and stays as the log entry', array( cells( 1 ), get_post_meta( 1, '_wpcpm_dup_state' ), get_post_meta( 1, '_wpcpm_dup_record' ), get_post_meta( 1, '_wpcpm_dup_unconfirmed' ) ), array( '', 'erased', 'recEXAMPLE0001', '' ) );
ck( 'a younger one keeps them', array( cells( 2 ), get_post_meta( 2, '_wpcpm_dup_state' ) ), array( 'c2VhbGVk', 'deleted' ) );
ck( 'a copy nobody confirmed is erased at thirty days too, and its entry says so', array( cells( 3 ), get_post_meta( 3, '_wpcpm_dup_state' ), get_post_meta( 3, '_wpcpm_dup_unconfirmed' ) ), array( '', 'erased', 1 ) );
ck( 'a younger unconfirmed one waits with its cells', array( cells( 4 ), get_post_meta( 4, '_wpcpm_dup_state' ) ), array( 'c2VhbGVk', 'pending' ) );
ck( 'a copy with no state or expiry goes by the day it was written', array( cells( 5 ), cells( 6 ) ), array( '', 'c2VhbGVk' ) );
ck( 'the daily event stays booked while copies still hold cells', isset( $GLOBALS['cron']['wpcpm_duplicates_purge'] ), true );
ck( 'a second run erases none', WPCPM_Duplicate_Vault::purge(), 0 );
ck( 'past the thirtieth day the younger ones go', WPCPM_Duplicate_Vault::purge( time() + 2 * DAY_IN_SECONDS ), 3 );
ck( 'and no copy holds cells', array( cells( 1 ), cells( 2 ), cells( 3 ), cells( 4 ), cells( 5 ), cells( 6 ) ), array( '', '', '', '', '', '' ) );

echo "\n=== Deactivation ===\n";

WPCPM_Duplicate_Vault::deactivate();
ck( 'the daily event leaves the clock and the copies stay', array( isset( $GLOBALS['cron']['wpcpm_duplicates_purge'] ), count( $GLOBALS['posts'] ) ), array( false, 6 ) );

$main = file_get_contents( __DIR__ . '/../wpcredits-program-manager.php' );
ck( 'the plugin boots the vault and deactivates it', array( substr_count( $main, 'WPCPM_Duplicate_Vault::init();' ), substr_count( $main, 'WPCPM_Duplicate_Vault::deactivate();' ) ), array( 1, 1 ) );

echo "\n" . ( $failed ? 'FAILED' : 'OK' ) . "  $passed passed, $failed failed\n";
exit( $failed ? 1 : 0 );
