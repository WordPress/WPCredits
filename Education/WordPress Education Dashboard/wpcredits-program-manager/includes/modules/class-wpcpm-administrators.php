<?php
/**
 * Administrators module.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Module 4 - Administrators.
 *
 * Program managers use the built-in Administrator role rather than a custom one, so this module adds no role: the
 * program's capabilities are granted to Administrator on activation (`WPCPM_Roles`).
 *
 * Its front end is the Administrator Dashboard. It has no screen in wp-admin: the accounts are WordPress's own, listed on
 * its Users screen, and never invited or synced by the plugin. An Administrator who cannot manage the program is named
 * under Scheduled tasks and health. The old screen's address leads to that list (`WPCPM_Admin_Redirects`).
 */
class WPCPM_Administrators extends WPCPM_Module {

	/** The user option the removed screen's rows-per-page choice was kept in, deleted with the plugin. */
	const PER_PAGE_OPTION = 'wpcpm_administrators_per_page';

	/**
	 * Module ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'administrators';
	}

	/**
	 * Module label.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'Administrators', 'wpcredits-program-manager' );
	}

	/**
	 * Managed role.
	 *
	 * @return string
	 */
	public function role() {
		return WPCPM_Roles::ROLE_ADMIN;
	}

	/**
	 * Module description, which every module answers. No screen draws this one.
	 *
	 * @return string
	 */
	public function description() {
		return __( 'Administrators use the built-in WordPress Administrator role.', 'wpcredits-program-manager' );
	}

	/**
	 * Boot the module's front end, the Administrator Dashboard with the guide and the updates in its frame.
	 */
	public function boot() {
		WPCPM_Administrators_Dashboard::init();
		WPCPM_Administrator_Guide_View::init();
		WPCPM_Administrator_Updates_View::init();
	}

	/**
	 * Activation: the page exists and is gated before anybody can reach it.
	 */
	public function activate() {
		WPCPM_Administrators_Dashboard::ensure_page();
	}

	/**
	 * Uninstall: the page's two options, and every manager's rows-per-page choice for the list that was here, which core
	 * kept as user meta. The page itself is content and stays, as the other dashboards' pages do.
	 */
	public function uninstall() {
		delete_option( WPCPM_Administrators_Dashboard::OPT_PAGE );
		delete_option( WPCPM_Administrators_Dashboard::OPT_TITLE_FIXED );
		delete_metadata( 'user', 0, self::PER_PAGE_OPTION, '', true );
	}

	/**
	 * No screen in wp-admin's menu, and none to draw.
	 *
	 * @return bool
	 */
	public function in_menu(): bool {
		return false;
	}

	/**
	 * The flash channel every module names. Nothing is left on this one.
	 *
	 * @return string
	 */
	protected function flash_key() {
		return 'administrators_admin';
	}

	/**
	 * Every module answers for a screen; this one has none.
	 */
	public function render_admin_page() {}
}
