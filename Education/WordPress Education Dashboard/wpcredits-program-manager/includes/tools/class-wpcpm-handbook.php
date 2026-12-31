<?php
/**
 * Tool - Handbook assistant.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Education Handbook assistant: sync it, search it, answer from it.
 *
 * **A tool rather than a fifth module.** A module in this plugin is an audience - it owns a
 * role and the content the people holding it see. The assistant owns no audience: students,
 * mentors, institutions and program managers all use the same one. Registering it as a module
 * would mean inventing a role for it that describes nobody.
 *
 * Its settings, its counts, how its answers are made and a question to try are on the Administrator Dashboard, under
 * **Settings**, **Need help? and AI Mentor** (`WPCPM_Help_Settings`). Its screen in wp-admin draws the same cards, only
 * while the dashboard has no page, so nobody is locked out.
 */
class WPCPM_Handbook extends WPCPM_Tool {

	/** Admin-post action of the Rebuild the index button. */
	const ACTION_REBUILD = 'wpcpm_guide_rebuild';

	/** The channel the rebuild's outcome is flashed on, for the fold it goes back to (`WPCPM_Help_Folds::render_answers()`). */
	const FLASH = 'wpcpm-handbook-rebuild';

	/**
	 * Tool ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'handbook';
	}

	/**
	 * Tool name.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'Need help?', 'wpcredits-program-manager' );
	}

	/**
	 * One-line description for the Tools screen.
	 *
	 * @return string
	 */
	public function description() {
		return __( 'Answers questions from this site\'s guides and the WordPress Credits handbook, for the logged-in people its Who can ask setting names.', 'wpcredits-program-manager' );
	}

	/**
	 * In the menu and on the Tools screen only while the Administrator Dashboard has no page: its place is there. Its old
	 * address leads there too (`WPCPM_Admin_Redirects::handle_denied_page()`).
	 *
	 * @return bool
	 */
	public function listed() {
		return ! WPCPM_Admin_Redirects::help_moved();
	}

	/**
	 * Hooks.
	 */
	public function boot() {
		// Rebuild the index and Try a question are pressed on the page whether Need help? is on or off.
		add_action( 'admin_post_' . self::ACTION_REBUILD, array( $this, 'handle_rebuild' ) );
		WPCPM_Help_Settings::init();

		// A key pasted, changed or removed in Settings > Connectors forgets which provider offers the
		// model, on or off: after Connectors registers its connectors at `init` 15.
		add_action( 'init', array( 'WPCPM_Handbook_Answer', 'watch_keys' ), 20 );

		if ( ! self::is_enabled() ) {
			// Whatever switched it off, the next request also clears the schedules the
			// version that kept a local copy left behind.
			self::clear_legacy_schedules();

			add_action( 'init', array( 'WPCPM_Handbook_Assistant', 'apply_visibility' ), 20 );

			return;
		}

		add_action( 'init', array( 'WPCPM_Handbook_Assistant', 'apply_visibility' ), 20 );

		WPCPM_Handbook_Assistant::init();

		// The AI Mentor, the tutor chat on the Student Report Card (AI Mentor R3): only with Need help? on.
		WPCPM_Tutor::init();
	}

	/**
	 * Whether the assistant is switched on.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		return (bool) WPCPM_Settings::get_value( 'handbook_enabled', true );
	}

	/**
	 * Ready once there is anything to answer from: it is switched on and the index holds a passage. A
	 * site with no AI provider is ready all the same, since its answers are the passages themselves.
	 *
	 * @return bool
	 */
	public function is_ready() {
		return self::is_enabled() && WPCPM_Handbook_Answer::ready();
	}

	/**
	 * A short status line for the Tools screen: why nobody gets an answer, while nobody does, which is
	 * the switch or an index with nothing in it, and otherwise who writes the answers: the provider set
	 * up in Settings > Connectors, or the passages alone.
	 *
	 * @return string
	 */
	public function status_line() {
		if ( ! self::is_enabled() ) {
			return __( 'Switched off.', 'wpcredits-program-manager' );
		}

		if ( ! WPCPM_Handbook_Answer::ready() ) {
			return __( 'No index yet: the guides have not been read.', 'wpcredits-program-manager' );
		}

		switch ( WPCPM_Handbook_Answer::provider_state() ) {
			case 'ready':
				return sprintf(
					/* translators: 1: the AI provider's name, 2: the model's name. */
					__( 'Answering through %1$s with %2$s.', 'wpcredits-program-manager' ),
					WPCPM_Handbook_Answer::provider_label(),
					WPCPM_Handbook_Answer::model()
				);

			case 'not_offered':
				return sprintf(
					/* translators: %s: the model's name. */
					__( 'Answering with passages only: the AI provider does not offer the model %s.', 'wpcredits-program-manager' ),
					WPCPM_Handbook_Answer::model()
				);

			case 'refused':
				return __( 'Answering with passages only: the AI provider refused the request. Check the key in Settings > Connectors.', 'wpcredits-program-manager' );

			case 'unreachable':
				return __( 'Answering with passages only: the AI provider is not answering right now.', 'wpcredits-program-manager' );
		}

		return __( 'Answering with passages only: no AI provider is set up in Settings > Connectors.', 'wpcredits-program-manager' );
	}

	/**
	 * Activation: nothing to build.
	 *
	 * There is no table, no schedule and no page. That is the whole point of the arrangement
	 * - and it is why this method is empty rather than missing.
	 */
	public function activate() {}

	/**
	 * Deactivation: clear what an older version scheduled.
	 */
	public function deactivate() {
		self::clear_legacy_schedules();
	}

	/**
	 * Clear the schedules the local-copy version created.
	 *
	 * Named as literals because the classes that owned them no longer exist. A site upgrading
	 * from that version still has both, and a scheduled hook with no callback fails silently
	 * for ever.
	 */
	private static function clear_legacy_schedules() {
		foreach ( array( 'wpcpm_handbook_sync_daily', 'wpcpm_handbook_sync_tick' ) as $hook ) {
			if ( wp_next_scheduled( $hook ) ) {
				wp_clear_scheduled_hook( $hook );
			}
		}
	}

	/**
	 * Uninstall: remove everything this module ever created, including by earlier versions.
	 */
	public function uninstall() {
		global $wpdb;

		WPCPM_Handbook_Answer::clear_limits();

		// The page, but only if nobody has made it their own. It was created by this module
		// and should go with it; a page somebody has written on is theirs, and deleting that
		// because a plugin was removed would be the worse mistake.
		$page_id = (int) get_option( WPCPM_Handbook_Assistant::OPT_PAGE );
		$page    = $page_id ? get_post( $page_id ) : null;

		if ( $page instanceof WP_Post && '<!-- wp:' . WPCPM_Handbook_Assistant::BLOCK . ' /-->' === trim( $page->post_content ) ) {
			wp_delete_post( $page_id, true );
		}

		delete_option( WPCPM_Handbook_Assistant::OPT_PAGE );
		delete_option( WPCPM_Handbook_Assistant::OPT_APPLIED );

		// Per-person rate counters, and the answers kept ten minutes for a reload. They expire, but
		// "expires eventually" is not the same as removed, and there is a row per person who asked.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Transients are addressable only by exact name; there are as many as there are users.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_' . WPCPM_Handbook_Answer::RATE_PREFIX ) . '%',
				$wpdb->esc_like( '_transient_timeout_' . WPCPM_Handbook_Answer::RATE_PREFIX ) . '%',
				$wpdb->esc_like( '_transient_' . WPCPM_Handbook_Answer::KEPT_PREFIX ) . '%',
				$wpdb->esc_like( '_transient_timeout_' . WPCPM_Handbook_Answer::KEPT_PREFIX ) . '%'
			)
		);

		// Everything the versions that kept a local copy created. None of these classes
		// exists now, so every name here is a literal - and every one of them is still on a
		// site that upgraded through those versions.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.NotPrepared -- Our own table, on uninstall; the name is built from the site prefix.
		$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'wpcpm_handbook' );

		foreach ( array(
			'wpcpm_handbook_schema',
			'wpcpm_handbook_state',
			'wpcpm_handbook_report',
			'wpcpm_handbook_last',
			'wpcpm_handbook_error',
			'wpcpm_handbook_sources',
			// The marker of the retired-model move this tool made until the settings' version 4.
			'wpcpm_handbook_model_fixed',
		) as $option ) {
			delete_option( $option );
		}

		// An even earlier version kept each page as a post. That post type is not registered
		// any more, so `get_posts()` cannot find them.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The post type is unregistered, so WP_Query has no type object; uninstall only.
		$orphans = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", 'wpcpm_handbook' ) );

		foreach ( $orphans as $orphan ) {
			wp_delete_post( (int) $orphan, true );
		}

		foreach ( array( '_wpcpm_hb_source', '_wpcpm_hb_link', '_wpcpm_hb_modified', '_wpcpm_hb_passages' ) as $meta_key ) {
			delete_metadata( 'post', 0, $meta_key, '', true );
		}
	}

	/**
	 * Render the tool's screen, while the dashboard has no page: the same cards as there.
	 */
	public function render_admin_page() {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		echo '<div class="wrap wpcpm-wrap">';
		echo '<h1>' . esc_html( $this->label() ) . '</h1>';
		echo '<p class="wpcpm-lede">' . esc_html( $this->description() ) . '</p>';
		WPCPM_Settings_Cards::render_page( WPCPM_Help_Settings::GROUP );
		echo '</div>';
	}

	/**
	 * The Rebuild the index button: read every guide, the FAQ and the handbook again, and say how many
	 * passages the index holds, or what could not be read or written (`rebuild_said()`).
	 *
	 * The capability first, then the method, then the nonce, then the rebuild. The button posts: a link
	 * to admin-post.php with the action, followed or prefetched, is refused with a 405 before its nonce
	 * is looked at, so no request but the button's ever starts a rebuild.
	 */
	public function handle_rebuild() {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';

		if ( 'POST' !== $method ) {
			wp_die( esc_html__( 'Rebuild the index from its button under How answers are made, on the Settings page of the Administrator Dashboard.', 'wpcredits-program-manager' ), 405 );
		}

		check_admin_referer( self::ACTION_REBUILD );

		WPCPM_Flash::set( self::FLASH, self::rebuild_said( WPCPM_Guide_Sources::rebuild() ) );

		wp_safe_redirect( WPCPM_Help_Settings::answers_url() );
		exit;
	}

	/**
	 * What a rebuild says to the person who pressed the button: green only when all of it was read and written.
	 *
	 * @param array $result `WPCPM_Guide_Sources::rebuild()`'s answer.
	 * @return array{tone: string, message: string} The tone is `success`, `warning` or `error`.
	 */
	private static function rebuild_said( array $result ) {
		$problems = isset( $result['problems'] ) ? $result['problems'] : array();

		if ( ! empty( $result['busy'] ) ) {
			$tone    = 'warning';
			$message = __( 'A rebuild is already running.', 'wpcredits-program-manager' );
		} elseif ( ! empty( $result['lost'] ) ) {
			$tone    = 'warning';
			$message = sprintf(
				/* translators: %d: a number of minutes. */
				__( 'The rebuild stopped halfway: it took longer than %d minutes, and another one took its place. Open this page again in a few minutes.', 'wpcredits-program-manager' ),
				(int) ( WPCPM_Guide_Sources::LOCK_TTL / MINUTE_IN_SECONDS )
			);
		} elseif ( ! empty( $problems['pages'] ) || ! empty( $problems['refused'] ) ) {
			$tone    = 'error';
			$message = __( 'The index is not complete.', 'wpcredits-program-manager' );

			if ( ! empty( $problems['pages'] ) ) {
				/* translators: %s: the titles of one or more guides, separated by commas. */
				$message .= ' ' . sprintf( __( 'These could not be written to it: %s. Until they are, a question about them may find no answer. Press Rebuild the index again.', 'wpcredits-program-manager' ), implode( ', ', $problems['pages'] ) );
			}

			if ( '' !== $problems['handbook'] ) {
				$message .= ' ' . $problems['handbook'];
			}
		} elseif ( ! empty( $problems['handbook'] ) ) {
			$tone = 'warning';
			/* translators: %s: why, as a sentence: "The handbook could not be reached." */
			$message = sprintf( __( 'The guides and the FAQ were read again, but not the handbook. %s The index keeps what it held of the handbook.', 'wpcredits-program-manager' ), $problems['handbook'] );
		} else {
			$tone = 'success';
			/* translators: %d: the number of passages the index holds. */
			$message = sprintf( __( 'The index was rebuilt: %d passages.', 'wpcredits-program-manager' ), WPCPM_Guide_Index::count() );
		}

		return array(
			'tone'    => $tone,
			'message' => $message,
		);
	}
}
