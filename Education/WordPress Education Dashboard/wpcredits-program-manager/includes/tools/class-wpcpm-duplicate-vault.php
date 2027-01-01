<?php
/**
 * The sealed copies of rows deleted as duplicates, until the last one is erased.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One private post per row that was deleted as a duplicate: a sealed copy of the row for thirty days,
 * then the log entry that says it went.
 *
 * Nothing writes a copy or opens one. What is left is the promise made when each was kept: after
 * thirty days the daily job erases the cells, which are a student's name, address, grades and
 * answers, and keeps the post, which holds the table, the record ID, the created date, the status,
 * who deleted the row and when. A copy whose delete was never confirmed is erased at thirty days
 * too, and its entry says so.
 */
final class WPCPM_Duplicate_Vault {

	/** Fourteen characters: WordPress silently refuses a post type name longer than twenty. */
	const POST_TYPE = 'wpcpm_dup_copy';

	/** The daily job that erases old copies. */
	const CRON_PURGE = 'wpcpm_duplicates_purge';

	/** How long a copy's cells are kept. */
	const KEEP_DAYS = 30;

	const META_STATE   = '_wpcpm_dup_state';
	const META_EXPIRES = '_wpcpm_dup_expires';

	/** Set on a copy erased while still pending: its delete was never confirmed. */
	const META_UNCONFIRMED = '_wpcpm_dup_unconfirmed';

	const STATE_PENDING = 'pending';
	const STATE_ERASED  = 'erased';

	/**
	 * Hooks. The job is put on the clock here and not only at activation, because sites update by
	 * dropping in files and never re-activate.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'init', array( __CLASS__, 'clear_leftovers' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ), 20 );
		add_action( self::CRON_PURGE, array( __CLASS__, 'purge' ), 10, 0 );
	}

	/**
	 * Register the post type: private, on no screen, and reachable by this class alone.
	 */
	public static function register() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Deleted duplicate rows', 'wpcredits-program-manager' ),
					'singular_name' => __( 'Deleted duplicate row', 'wpcredits-program-manager' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'show_ui'             => false,
				'show_in_menu'        => false,
				'show_in_rest'        => false,
				'exclude_from_search' => true,
				'rewrite'             => false,
				'query_var'           => false,
				// Ignored below WordPress 6.8, where the oEmbed filter refuses the type instead,
				// and honored from it (SURFACES-2).
				'embeddable'          => false,
				'can_export'          => false,
				'capability_type'     => self::POST_TYPE,
				'map_meta_cap'        => false,
				'supports'            => array( 'author' ),
			)
		);
	}

	/**
	 * Clear the two events an update leaves behind, which nothing listens to.
	 */
	public static function clear_leftovers() {
		wp_clear_scheduled_hook( 'wpcpm_duplicates_scan' );
		wp_clear_scheduled_hook( 'wpcpm_duplicates_tick' );
	}

	/**
	 * Delete what the scan kept: its report and its state, which hold students' data, and the time and error of its last run.
	 * The daily job does it, so no page view asks the database for them.
	 */
	private static function forget_scan() {
		foreach ( array( 'wpcpm_duplicates_report', 'wpcpm_duplicates_last_scan', 'wpcpm_duplicates_state', 'wpcpm_duplicates_last_error' ) as $option ) {
			if ( false !== get_option( $option ) ) {
				delete_option( $option );
			}
		}
	}

	/**
	 * The daily job: erase the cells of every copy past its thirty days, and keep the post; and what the scan kept.
	 *
	 * @param int|null $now Unix time, for the suite.
	 * @return int How many copies were erased.
	 */
	public static function purge( $now = null ) {
		$now    = null === $now ? time() : (int) $now;
		$erased = 0;

		self::forget_scan();

		foreach ( self::all_ids() as $copy_id ) {
			$post = get_post( $copy_id );

			if ( ! $post || '' === (string) $post->post_content ) {
				continue;
			}

			$expires = (int) get_post_meta( $copy_id, self::META_EXPIRES, true );

			// A copy cut short while it was being written has no expiry: it goes by the day it was written.
			if ( $expires <= 0 ) {
				$expires = (int) strtotime( (string) $post->post_date_gmt . ' UTC' ) + self::KEEP_DAYS * DAY_IN_SECONDS;
			}

			if ( $expires > $now ) {
				continue;
			}

			if ( self::STATE_PENDING === get_post_meta( $copy_id, self::META_STATE, true ) ) {
				update_post_meta( $copy_id, self::META_UNCONFIRMED, 1 );
			}

			wp_update_post(
				array(
					'ID'           => $copy_id,
					'post_content' => '',
				)
			);
			update_post_meta( $copy_id, self::META_STATE, self::STATE_ERASED );
			++$erased;
		}

		return $erased;
	}

	/**
	 * Put the daily job on the clock whenever it is missing, as the other retention runs do.
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::CRON_PURGE ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_PURGE );
		}
	}

	/**
	 * Deactivation: the job off the clock. The copies stay, sealed.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_PURGE );
	}

	/**
	 * Every copy's post ID.
	 *
	 * @return int[]
	 */
	private static function all_ids() {
		return array_map(
			'intval',
			(array) get_posts(
				array(
					'post_type'        => self::POST_TYPE,
					'post_status'      => 'any',
					'numberposts'      => -1,
					'fields'           => 'ids',
					'suppress_filters' => true,
				)
			)
		);
	}
}
