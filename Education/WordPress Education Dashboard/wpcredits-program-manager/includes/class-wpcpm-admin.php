<?php
/**
 * Admin menu and the Tools screen.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the top-level "WPCredits Program" menu, which opens Settings (`WPCPM_Settings_Screen`), its one entry once every
 * screen is on the Administrator Dashboard. A screen per audience, and the Tools screen with a screen per tool, are listed
 * above it only until each has moved. Every screen is titled with its own name.
 */
class WPCPM_Admin {

	const MENU_SLUG  = 'wpcpm';
	const TOOLS_SLUG = 'wpcpm-tools';

	/**
	 * The Settings screen, which the menu's last entry opens.
	 *
	 * @var WPCPM_Settings_Screen
	 */
	private $settings;

	/**
	 * Hooks, and the Settings screen, which hooks its own handlers.
	 */
	public function __construct() {
		$this->settings = new WPCPM_Settings_Screen();

		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Register the menu: a page per audience, the Tools screen and a page per tool, each only until it has moved to the
	 * Administrator Dashboard, then Settings.
	 */
	public function register_menu() {
		$program = add_menu_page(
			__( 'WPCredits Program', 'wpcredits-program-manager' ),
			__( 'WPCredits Program', 'wpcredits-program-manager' ),
			WPCPM_Roles::CAP_MANAGE,
			self::MENU_SLUG,
			// Never drawn: the address leads on as the page loads (`WPCPM_Admin_Redirects::handle_program_page()`).
			array( $this->settings, 'render_settings' ),
			'dashicons-groups',
			30
		);

		foreach ( WPCPM_Modules::all() as $module ) {
			if ( ! $module->in_menu() ) {
				continue;
			}

			add_submenu_page(
				self::MENU_SLUG,
				$module->label(),
				// The menu title, not the page title: a module may hang a pending-count bubble on
				// it, and the plain label stays the `<h1>`.
				$module->menu_label(),
				WPCPM_Roles::CAP_MANAGE,
				$module->page_slug(),
				array( $module, 'render_admin_page' )
			);
		}

		// The tools in sight: one that is not listed has no entry and no page (`WPCPM_Tool::listed()`), and with none there is
		// no Tools screen.
		$tools = WPCPM_Tools::listed();

		// Listed after the audience screens. The slug is the one it always had, so a bookmark still opens it.
		if ( array() !== $tools ) {
			add_submenu_page(
				self::MENU_SLUG,
				__( 'Tools', 'wpcredits-program-manager' ),
				__( 'Tools', 'wpcredits-program-manager' ),
				WPCPM_Roles::CAP_MANAGE,
				self::TOOLS_SLUG,
				array( $this, 'render_tools' )
			);
		}

		foreach ( $tools as $tool ) {
			add_submenu_page(
				self::MENU_SLUG,
				$tool->label(),
				// Indented so the submenu reads as a tool belonging to Tools rather
				// than as another audience. The hyphen is followed by a thin space, not an
				// ordinary one: core passes a menu title through wptexturize(), which turns
				// a hyphen into an en dash when each side of it is an edge or one of the
				// spaces it looks for (an ordinary space, a tab, a line break, a
				// non-breaking space); a thin space is not among them. The title stays
				// plain text, with no reference for a reader of the menu to decode.
				"-\u{2009}" . $tool->label(),
				WPCPM_Roles::CAP_MANAGE,
				$tool->page_slug(),
				array( $tool, 'render_admin_page' )
			);
		}

		$settings = add_submenu_page(
			self::MENU_SLUG,
			__( 'Settings', 'wpcredits-program-manager' ),
			__( 'Settings', 'wpcredits-program-manager' ),
			WPCPM_Roles::CAP_MANAGE,
			WPCPM_Settings_Screen::SETTINGS_SLUG,
			array( $this->settings, 'render_settings' )
		);

		// The address of a tab whose settings moved to the Administrator Dashboard leads there, before anything is printed.
		add_action( 'load-' . $settings, array( 'WPCPM_Admin_Redirects', 'handle_settings_page' ) );

		// WordPress lists the plugin's own page first under it, and the plugin's line opens the first page listed. Without it
		// the line opens the first screen there is, Settings once the others have moved. The page itself still answers its
		// address, which held the old Overview, and leads on.
		remove_submenu_page( self::MENU_SLUG, self::MENU_SLUG );
		add_action( 'load-' . $program, array( 'WPCPM_Admin_Redirects', 'handle_program_page' ) );
	}

	/**
	 * The Tools screen: one card per tool.
	 */
	public function render_tools() {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		echo '<div class="wrap wpcpm-wrap">';
		echo '<h1>' . esc_html__( 'Tools', 'wpcredits-program-manager' ) . '</h1>';

		echo '<p class="wpcpm-lede">' . esc_html__( 'Parts of the program that can be switched on, run and configured on their own.', 'wpcredits-program-manager' ) . '</p>';

		echo '<div class="wpcpm-modules">';

		foreach ( WPCPM_Tools::listed() as $tool ) {
			echo '<div class="wpcpm-module-card">';
			printf(
				'<h2><a href="%1$s">%2$s</a></h2>',
				esc_url( $tool->admin_url() ),
				esc_html( $tool->label() )
			);
			echo '<p>' . esc_html( $tool->description() ) . '</p>';

			// The card's status line, with its rule above it, when the tool has something to say: for a tool that cannot run
			// it is a warning, since the reason is the tool's to give.
			$status = $tool->status_line();

			if ( '' !== $status ) {
				printf( '<p class="wpcpm-tool-status">%s</p>', $tool->is_ready() ? esc_html( $status ) : '<span class="wpcpm-warning">' . esc_html( $status ) . '</span>' );
			}

			printf(
				'<p><a class="button" href="%1$s">%2$s</a></p>',
				esc_url( $tool->admin_url() ),
				esc_html__( 'Open tool', 'wpcredits-program-manager' )
			);

			echo '</div>';
		}

		echo '</div>';
		echo '</div>';
	}

	/**
	 * Load CSS and JS on this plugin's screens only: the admin stylesheet and script every
	 * screen carries, the dashboards' double-press guard (`wpcpm-forms`, which the call calendar
	 * registers on `init`), and the Copy button's script beside them, registered once and enqueued
	 * on every screen since nothing here says in advance which one holds a Copy button - the
	 * Sponsors screen's handbook box is the one that does today.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( false === strpos( $hook_suffix, self::MENU_SLUG ) ) {
			return;
		}

		WPCPM_UI::register_assets();

		wp_enqueue_style(
			'wpcpm-admin',
			WPCPM_PLUGIN_URL . 'assets/css/admin.css',
			array( WPCPM_UI::STYLE ),
			WPCPM_VERSION
		);

		wp_enqueue_script(
			'wpcpm-admin',
			WPCPM_PLUGIN_URL . 'assets/js/admin.js',
			// WordPress's live region, which the invitations and sync pollers speak through (1.123.58).
			array( 'wp-a11y' ),
			WPCPM_VERSION,
			true
		);

		// Registered once, as the Sponsor Dashboard's own copy of this guard is: a screen that
		// somehow loads both this and the dashboard's assets would not register it twice.
		if ( ! wp_script_is( 'wpcpm-copy', 'registered' ) ) {
			wp_register_script( 'wpcpm-copy', WPCPM_PLUGIN_URL . 'assets/js/copy.js', array(), WPCPM_VERSION, true );
		}

		wp_enqueue_script( 'wpcpm-copy' );

		// The double-press guard, the dashboards' own script: it locks a form that carries
		// `data-wpcpm-once` at its first submit and shows the form's busy word, and leaves every
		// other form alone, so the list tables, their search and Screen Options work as before.
		// The call calendar registers the handle on `init`, which runs in wp-admin too.
		wp_enqueue_script( 'wpcpm-forms' );
	}
}
