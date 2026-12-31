<?php
/**
 * Loads the plugin under test when the site does not run it itself, so a suite can run from a
 * worktree: wp --skip-plugins=student-impact eval-file bin/test-site.php
 *
 * What the site has stored for the plugin, and its scheduled runs, are read before the plugin
 * starts (its own clean-up runs at the start) and put back at the end, also when a suite stops
 * halfway.
 */
$si_stored = array();
foreach ( array( 'si_settings', 'si_data', 'si_totals', 'si_profiles', 'si_state', 'si_last_sync', 'si_last_error', 'si_version' ) as $si_name ) {
	$si_stored[ $si_name ] = get_option( $si_name, null );
}
// The lock is written past the options' cache, so it is read in the table too.
$si_lock   = $GLOBALS['wpdb']->get_var( "SELECT option_value FROM {$GLOBALS['wpdb']->options} WHERE option_name = 'si_sync_lock'" );
$si_events = array();
foreach ( _get_cron_array() as $si_at => $si_hooks ) {
	$si_events[ $si_at ] = array_intersect_key( $si_hooks, array( 'si_run_sync' => 1, 'si_cron_daily' => 1 ) );
}
register_shutdown_function(
	static function () use ( $si_stored, $si_lock, $si_events ) {
		global $wpdb;
		foreach ( $si_stored as $name => $value ) {
			delete_option( $name );
			if ( null !== $value ) {
				add_option( $name, $value, '', in_array( $name, array( 'si_state', 'si_profiles' ), true ) ? false : null );
			}
		}
		$wpdb->delete( $wpdb->options, array( 'option_name' => 'si_sync_lock' ) );
		if ( null !== $si_lock ) {
			$wpdb->insert( $wpdb->options, array( 'option_name' => 'si_sync_lock', 'option_value' => $si_lock, 'autoload' => 'off' ) );
		}
		// The queue's own rows go back as they were, in one write: queued as new events, some would be refused or change.
		$cron = array();
		foreach ( _get_cron_array() as $at => $hooks ) {
			$cron[ $at ] = array_diff_key( $hooks, array( 'si_run_sync' => 1, 'si_cron_daily' => 1 ) );
		}
		foreach ( $si_events as $at => $hooks ) {
			$cron[ $at ] = $hooks + ( $cron[ $at ] ?? array() );
		}
		$cron = array_filter( $cron );
		ksort( $cron );
		_set_cron_array( $cron );
		if ( _get_cron_array() !== $cron ) {
			echo "FAIL the queue is not back as it was: look at the events si_run_sync and si_cron_daily\n";
		}
	}
);

if ( ! defined( 'SI_VERSION' ) ) {
	require dirname( __DIR__ ) . '/student-impact.php';
	si_init();
}
