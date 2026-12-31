<?php
/**
 * Plugin Name:       Student Impact
 * Plugin URI:        https://wordpresseducation.org/
 * Description:       Showcases the graduates of the WordPress Credits program who agreed to be shown, ranked by their recent impact and contributions on WordPress.org. The list of graduates comes from the WPCredits Program Manager on the same site, their figures from profiles.wordpress.org. Provides "Student Stories" (showcase) and "Graduate Stats" (totals) blocks with matching shortcodes.
 * Version:           1.8.4
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Maciej (Matt) Pilarski
 * Author URI:        https://profiles.wordpress.org/gomp/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       student-impact
 *
 * @package Student_Impact
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SI_VERSION', '1.8.4' );
define( 'SI_FILE', __FILE__ );
define( 'SI_DIR', plugin_dir_path( __FILE__ ) );
define( 'SI_URL', plugin_dir_url( __FILE__ ) );

// Option / hook names.
define( 'SI_OPT_SETTINGS', 'si_settings' );  // How many people the showcase lists.
define( 'SI_OPT_TOTALS', 'si_totals' );      // Aggregate stats across ALL graduates.
define( 'SI_OPT_PROFILES', 'si_profiles' );  // What each profile said at the last sync that read it, by username.
define( 'SI_OPT_STATE', 'si_state' );        // Resumable sync state.
define( 'SI_OPT_LASTSYNC', 'si_last_sync' ); // Timestamp of last successful sync.
define( 'SI_OPT_VERSION', 'si_version' );    // The version whose clean-up has run.
define( 'SI_OPT_LASTERR', 'si_last_error' ); // Last sync error message.
define( 'SI_CRON_SYNC', 'si_cron_daily' );   // Recurring scheduled sync, weekly since 1.7.4 (the hook keeps its first name).
define( 'SI_CRON_RUN', 'si_run_sync' );      // Single-event sync step (resumable).

require_once SI_DIR . 'includes/shared.php';
require_once SI_DIR . 'includes/class-si-sync.php';
require_once SI_DIR . 'includes/class-si-render.php';
require_once SI_DIR . 'includes/class-si-settings.php';
require_once SI_DIR . 'includes/class-si-block.php';

/**
 * Default settings.
 *
 * @return array
 */
function si_default_settings() {
	return array(
		'count' => 50,
	);
}

/**
 * Get merged settings: the ones this version knows, and no other.
 *
 * @return array
 */
function si_get_settings() {
	$saved = get_option( SI_OPT_SETTINGS, array() );
	$known = si_default_settings();
	return array_intersect_key( wp_parse_args( is_array( $saved ) ? $saved : array(), $known ), $known );
}

/**
 * Clear what an older version left behind.
 *
 * Before 1.8.0: its saved key and table names, its last error, the sync step its failed run kept
 * queued, and its weekly schedule, which starts anew.
 *
 * Before 1.8.4: the graduates' names, whether they agreed to be shown or not. They stood in the ready
 * showcase and in what the last sync worked on. A sync that is running then ends with it, so no step
 * of the older version can write them again; the figures stay, and the weekly run reads them anew.
 * A site that went back to an older version for a while has them again under a version that is not
 * older, so the ready showcase itself is looked for each time.
 */
function si_upgrade() {
	$had = (string) get_option( SI_OPT_VERSION, '0' );
	if ( version_compare( $had, '1.8.4', '>=' ) && false === get_option( 'si_data' ) ) {
		return;
	}
	if ( version_compare( $had, '1.8.0', '<' ) ) {
		update_option( SI_OPT_SETTINGS, si_get_settings() );
		delete_option( SI_OPT_LASTERR );
		si_schedule_sync();
	}
	delete_option( SI_OPT_STATE );
	wp_unschedule_hook( SI_CRON_RUN );
	delete_option( 'si_data' );

	// Last, so that a clean-up that stopped halfway runs again.
	update_option( SI_OPT_VERSION, SI_VERSION );
}

/**
 * Boot the plugin.
 */
function si_init() {
	si_upgrade();

	SI_Settings::instance();
	SI_Block::instance();

	// Cron handlers.
	add_filter( 'cron_schedules', array( 'SI_Sync', 'add_schedule' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- Only while a sync runs.
	add_action( SI_CRON_SYNC, array( 'SI_Sync', 'weekly' ) );

	// A site that scheduled the sync daily (before 1.7.4) moves to the weekly slot.
	if ( 'weekly' !== wp_get_schedule( SI_CRON_SYNC ) ) {
		si_schedule_sync();
	}
	add_action( SI_CRON_RUN, array( 'SI_Sync', 'run_step' ) );

	// The WPCredits Program Manager says when a person of the program was erased.
	add_action( 'wpcpm_username_erased', array( 'SI_Sync', 'forget' ) );

	// Shortcodes.
	add_shortcode( 'student_impact', array( 'SI_Render', 'shortcode' ) );
	add_shortcode( 'student_impact_stats', array( 'SI_Render', 'stats_shortcode' ) );

	// Backward-compatible aliases for shortcodes shipped under earlier plugin names,
	// so pages built with a previous version keep rendering after the rename.
	$si_legacy_showcase = array( 'education_student_stories', 'ei_student_stories' );
	$si_legacy_stats    = array( 'education_graduate_stats' );
	foreach ( $si_legacy_showcase as $si_tag ) {
		if ( ! shortcode_exists( $si_tag ) ) {
			add_shortcode( $si_tag, array( 'SI_Render', 'shortcode' ) );
		}
	}
	foreach ( $si_legacy_stats as $si_tag ) {
		if ( ! shortcode_exists( $si_tag ) ) {
			add_shortcode( $si_tag, array( 'SI_Render', 'stats_shortcode' ) );
		}
	}

	add_filter( 'do_shortcode_tag', array( 'SI_Block', 'in_shortcode' ), 999, 2 );

	// Register the shared assets so the block.json handle + shortcode can enqueue them.
	si_register_styles();
}
add_action( 'init', 'si_init' );

/**
 * Register (but do not force-enqueue) the shared stylesheet + filter script.
 * The block (via block.json) and the shortcode enqueue them on demand when they render.
 */
function si_register_styles() {
	if ( ! wp_style_is( 'student-impact', 'registered' ) ) {
		wp_register_style(
			'student-impact',
			SI_URL . 'assets/css/student-impact.css',
			array(),
			SI_VERSION
		);
	}
	if ( ! wp_script_is( 'student-impact', 'registered' ) ) {
		wp_register_script(
			'student-impact',
			SI_URL . 'assets/js/student-impact.js',
			array(),
			SI_VERSION,
			true
		);
	}
}

/**
 * The next Monday 06:30 UTC as a Unix timestamp.
 *
 * @param int|null $now Current time (for tests); defaults to time().
 * @return int
 */
function si_next_monday_0630_utc( $now = null ) {
	$now  = null === $now ? time() : (int) $now;
	$next = strtotime( 'monday 06:30 UTC', $now );
	if ( false === $next || $next <= $now ) {
		$next = strtotime( 'next monday 06:30 UTC', $now );
	}
	return (int) $next;
}

/**
 * Schedule the weekly sync, replacing any other schedule of the same hook.
 */
function si_schedule_sync() {
	wp_clear_scheduled_hook( SI_CRON_SYNC );
	wp_schedule_event( si_next_monday_0630_utc(), 'weekly', SI_CRON_SYNC );
}

/**
 * Activation: seed the anonymous totals and schedule the weekly sync.
 */
function si_activate() {
	// Ensure default settings exist.
	if ( false === get_option( SI_OPT_SETTINGS, false ) ) {
		update_option( SI_OPT_SETTINGS, si_default_settings() );
	}

	// The showcase ships no snapshot: it names people, and only the ones who agreed. Only the
	// anonymous totals below are seeded.

	// Seed the aggregate totals from the bundled snapshot if we have none yet.
	$existing_totals = get_option( SI_OPT_TOTALS, false );
	if ( empty( $existing_totals ) || ! is_array( $existing_totals ) ) {
		$totals_file = SI_DIR . 'data/seed-totals.json';
		if ( is_readable( $totals_file ) ) {
			$totals = json_decode( file_get_contents( $totals_file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( is_array( $totals ) ) {
				update_option( SI_OPT_TOTALS, $totals );
			}
		}
	}

	si_schedule_sync();
}
register_activation_hook( __FILE__, 'si_activate' );

/**
 * Deactivation: clear scheduled events.
 */
function si_deactivate() {
	wp_clear_scheduled_hook( SI_CRON_SYNC );
	wp_unschedule_hook( SI_CRON_RUN );
}
register_deactivation_hook( __FILE__, 'si_deactivate' );
