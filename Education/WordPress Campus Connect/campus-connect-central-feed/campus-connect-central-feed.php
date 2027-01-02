<?php
/**
 * Plugin Name:       Campus Connect Central Feed
 * Plugin URI:        https://github.com/gomp/campus-connect-central-feed
 * Description:       Reads the Campus Connect Details report from WordCamp Central once a day and stores it on this site, where the dashboard reads it.
 * Version:           2.0.3
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Maciej Pilarski
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       campus-connect-central-feed
 *
 * @package Campus_Connect_Central_Feed
 */

defined( 'ABSPATH' ) || exit;

define( 'WCAC_VERSION', '2.0.3' );
define( 'WCAC_FILE', __FILE__ );
define( 'WCAC_DIR', plugin_dir_path( __FILE__ ) );
define( 'WCAC_URL', plugin_dir_url( __FILE__ ) );

/**
 * The daily cron hook that reads Campus Connect.
 *
 * One hook, one read. The three hooks this replaces (wcac_run_queue,
 * wcac_continue_queue, wcac_enqueue_daily) existed to fill and drain a job
 * queue for collections that are no longer synced; deactivation clears them by
 * name so an upgrade leaves nothing scheduled behind.
 */
define( 'WCAC_CRON_HOOK', 'wcac_daily_read' );

/**
 * The hooks this plugin used to schedule, cleared on deactivation.
 */
define( 'WCAC_RETIRED_HOOKS', 'wcac_run_queue,wcac_continue_queue,wcac_enqueue_daily' );

/*
 * State keys no surviving path writes, left in the stored option by older
 * versions. Dropping them from state()'s defaults stopped the code using them
 * but could not remove them: state() runs the stored array through
 * wp_parse_args, which carries unknown stored keys straight through, and
 * set_state() writes that result back, so without this they would sit in
 * wp_options for ever on any site that ran an older version.
 */
define( 'WCAC_RETIRED_STATE', 'mode,started,last_run,finished,last_sync,cc_last_created,cc_last_written,cc_partial' );

require_once WCAC_DIR . 'includes/class-wcac-settings.php';
require_once WCAC_DIR . 'includes/class-wcac-logger.php';
require_once WCAC_DIR . 'includes/class-wcac-source.php';
require_once WCAC_DIR . 'includes/class-wcac-mapper.php';
require_once WCAC_DIR . 'includes/class-wcac-campus-snapshot.php';
require_once WCAC_DIR . 'includes/class-wcac-sync.php';
require_once WCAC_DIR . 'includes/class-wcac-admin.php';

/*
 * Offer the Campus Connect snapshot to any reader on this site. Registered
 * here, at load, rather than inside the sync: a dashboard plugin may ask for
 * the snapshot on any request, not only on a sync run.
 */
WCAC_Campus_Snapshot::boot();

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once WCAC_DIR . 'includes/class-wcac-cli.php';
	WP_CLI::add_command( 'wcac', 'WCAC_CLI' );
}

/**
 * Read Campus Connect. Fired by WP-Cron.
 *
 * Safe to run unattended: run_daily() holds the running lock for the read, and
 * the failure latch is deliberately not re-armed here. Re-arming it once a
 * cycle is what made the escalation in cc_fail() unreachable.
 *
 * @return void
 */
function wcac_cron_read() {
	( new WCAC_Sync() )->run_daily();
}
add_action( WCAC_CRON_HOOK, 'wcac_cron_read' );

/**
 * Release the Campus Connect failure latch whenever the Central credential
 * actually changes.
 *
 * WCAC_Settings fires this from save(), set_secret() and forget_central(),
 * and only when the stored credential's fingerprint differs. It is
 * deliberately not fired on every settings save: a form saved for an
 * unrelated reason must not re-arm a job that is failing to authenticate.
 */
add_action(
	'wcac_central_credential_changed',
	function () {
		( new WCAC_Sync() )->clear_campus_block();
	}
);

/**
 * Schedule the recurring queue runner if it is missing.
 *
 * Called on activation and defensively on every admin load, so that a cron
 * table wiped by a migration repairs itself.
 *
 * @return void
 */
function wcac_maybe_schedule() {
	if ( ! wp_next_scheduled( WCAC_CRON_HOOK ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', WCAC_CRON_HOOK );
	}

}
add_action( 'admin_init', 'wcac_maybe_schedule' );

/**
 * Rewrite stored settings that a newer version stores differently.
 *
 * Runs on the same defensive admin load as the cron repair above, and, since
 * 1.1.3, on WP-CLI and cron requests too, for the same reason: nothing else
 * ever rewrites the row. A source site saved by 1.0.x can carry a "user:pass@"
 * authority, which 1.1.1 strips on read but which would otherwise sit in
 * wp_options and travel in every backup.
 *
 * @return void
 */
function wcac_maybe_upgrade() {
	WCAC_Settings::maybe_upgrade();

	/*
	 * Clear the queue-era cron events once per version. Deactivation clears
	 * them too, and the documented swap on the one known install deactivates
	 * the old folder first, so that path is covered. This is for the paths that
	 * are not: a folder overwritten in place rather than deactivated, and the
	 * vendored copy, which is upgraded. There the five-minute wcac_run_queue
	 * event survives with its stored 300s interval and keeps firing for ever
	 * against no listener -- wp_reschedule_event() uses the stored interval, so
	 * losing the wcac_five_minutes registration does not stop it.
	 *
	 * Deliberately not clearing WCAC_CRON_HOOK: that is this version's own
	 * daily event, and wcac_maybe_schedule() would put it back, but only after
	 * a gap nobody asked for.
	 */
	if ( WCAC_VERSION === get_option( 'wcac_cron_version' ) ) {
		return;
	}

	foreach ( explode( ',', WCAC_RETIRED_HOOKS ) as $wcac_retired ) {
		wp_clear_scheduled_hook( trim( $wcac_retired ) );
	}

	$wcac_state = get_option( 'wcac_state' );

	if ( is_array( $wcac_state ) ) {
		$wcac_pruned = array_diff_key( $wcac_state, array_flip( array_map( 'trim', explode( ',', WCAC_RETIRED_STATE ) ) ) );

		if ( count( $wcac_pruned ) !== count( $wcac_state ) ) {
			update_option( 'wcac_state', $wcac_pruned, false );
		}
	}

	update_option( 'wcac_cron_version', WCAC_VERSION, false );
}
add_action( 'admin_init', 'wcac_maybe_upgrade' );

// admin_init fires on a wp-admin request and nowhere else, so the repair above
// never reaches a site driven entirely by WP-CLI and cron -- which is the route
// the Campus Connect instructions themselves describe, and so the profile most
// likely to be carrying a legacy "user:pass@" source site. Both of those
// contexts load WordPress far enough to fire init. maybe_upgrade() reads one
// autoloaded option and returns unless the stored root really carries such an
// authority, so on a healthy site this costs a read and nothing else.
if ( ( defined( 'WP_CLI' ) && WP_CLI ) || wp_doing_cron() ) {
	add_action( 'init', 'wcac_maybe_upgrade' );

	/*
	 * And repair the schedule from the same requests, for a sharper reason
	 * than the settings rewrite has. A missing event is repaired on an admin
	 * load, which assumes somebody opens wp-admin. This plugin's own site is a
	 * private P2 that can go a fortnight without one, and the event being
	 * repaired is the read itself, so waiting on a human visit to
	 * restore unattended syncing is circular.
	 */
	add_action( 'init', 'wcac_maybe_schedule' );
}

register_activation_hook(
	__FILE__,
	function () {
		wcac_maybe_schedule();
		wcac_maybe_upgrade();
		WCAC_Logger::log( 'info', 'Plugin activated.' );
	}
);

register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( WCAC_CRON_HOOK );

		foreach ( explode( ',', WCAC_RETIRED_HOOKS ) as $retired ) {
			wp_clear_scheduled_hook( $retired );
		}
	}
);

add_action(
	'plugins_loaded',
	function () {
		if ( is_admin() ) {
			new WCAC_Admin();
		}
	}
);
