<?php
/**
 * Removes the plugin's own options on uninstall.
 *
 * Central is left untouched. This only clears the local settings, snapshot,
 * state and log.
 *
 * Nothing new needs adding here for the Campus Connect read, and that is by
 * design. The stored secret (the Central application password) lives inside
 * the wcac_settings row, and every Campus Connect state key (cc_block,
 * cc_fails, cc_last_ok and the rest) lives inside wcac_state. Deleting those
 * two rows removes all of them. Giving the secret an option row of its own
 * would risk leaving a credential behind after an uninstall, so if you add a
 * setting, put it in one of the existing arrays rather than in a new option.
 *
 * What this file must not touch: a credential the site owner placed in
 * wp-config.php as WCAC_CENTRAL_USER or WCAC_CENTRAL_APP_PASSWORD. Those
 * constants are the owner's file, not the plugin's data, and are removed by
 * editing wp-config.php.
 *
 * Uninstalling revokes nothing at the far end either. Delete the application
 * password on central.wordcamp.org (Users > Profile > Application Passwords)
 * yourself.
 *
 * @package Campus_Connect_Central_Feed
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// wcac_campus_snapshot is the one piece of stored data with a row of its own,
// because readers on this site fetch it on any request and it must not be
// wrapped in the settings. wcac_queue and wcac_camps belong to the retired job
// queue and are still deleted by name, so an upgraded install does not keep
// them for ever.
foreach (
	array(
		'wcac_settings',
		'wcac_state',
		'wcac_log',
		'wcac_campus_snapshot',
		// Queue-era rows. An install upgraded from before 2.0.0 still carries
		// them; nothing reads any of the three.
		'wcac_queue',
		'wcac_camps',
		'wcac_refusing',
		// The stamp the cron cleanup uses to run once per version.
		'wcac_cron_version',
	) as $option
) {
	delete_option( $option );
}

delete_transient( 'wcac_cc_running' );

// The slice lock the retired job queue held.
delete_transient( 'wcac_lock' );

wp_clear_scheduled_hook( 'wcac_daily_read' );

// The hooks this plugin used to schedule. Still cleared by name: an install
// upgraded from a queue-era version has them in cron, and nothing else would
// ever take them out.
wp_clear_scheduled_hook( 'wcac_run_queue' );
wp_clear_scheduled_hook( 'wcac_enqueue_daily' );
wp_clear_scheduled_hook( 'wcac_continue_queue' );
