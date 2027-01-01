<?php
/**
 * Base class for the plugin's tools.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A tool: a job a program manager runs against program data, on a screen of its own.
 *
 * Tools are deliberately not audiences. An audience owns a role and the content the people holding
 * it see; a tool owns an operation. Keeping them apart means the audiences stay a stable
 * description of the program while tools come and go as the program needs them.
 */
abstract class WPCPM_Tool {

	/**
	 * Tool identifier, used in the admin page slug.
	 *
	 * @return string
	 */
	abstract public function id();

	/**
	 * Human-readable tool name.
	 *
	 * @return string
	 */
	abstract public function label();

	/**
	 * One-line description shown on the Tools screen.
	 *
	 * @return string
	 */
	abstract public function description();

	/**
	 * Register hooks. Called on `plugins_loaded`.
	 */
	public function boot() {}

	/**
	 * One-time setup on plugin activation.
	 */
	public function activate() {}

	/**
	 * Tear down scheduled work on plugin deactivation.
	 */
	public function deactivate() {}

	/**
	 * Data removal on uninstall.
	 */
	public function uninstall() {}

	/**
	 * Whether the tool is in sight: an entry in the menu and a card on the Tools screen
	 * (`WPCPM_Tools::listed()`). A tool that answers no has no page at its address either,
	 * and is booted, activated and uninstalled with the rest, so its hooks and schedules stay.
	 *
	 * @return bool
	 */
	public function listed() {
		return true;
	}

	/**
	 * Whether the tool has everything it needs to run: the Airtable connection, or nothing at all once
	 * the site keeps the record of students and mentors (`WPCPM_People::on_site()`), when no tool reads
	 * Airtable.
	 *
	 * @return bool
	 */
	public function is_ready() {
		return ( class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() ) || WPCPM_Settings::is_connected();
	}

	/**
	 * A short status line for the Tools screen; for a tool that cannot run, why not, which the screen
	 * prints as a warning.
	 *
	 * The reason here goes with the readiness here, the Airtable connection. A tool that is ready by
	 * another test says, in its own status line, what that test found missing.
	 *
	 * @return string '' for a ready tool with nothing to report.
	 */
	public function status_line() {
		return $this->is_ready() ? '' : __( 'Airtable is not connected yet, so this tool cannot run.', 'wpcredits-program-manager' );
	}

	/**
	 * Admin page slug.
	 *
	 * @return string
	 */
	public function page_slug() {
		return 'wpcpm-tool-' . $this->id();
	}

	/**
	 * Admin page URL.
	 *
	 * @return string
	 */
	public function admin_url() {
		return admin_url( 'admin.php?page=' . $this->page_slug() );
	}

	/**
	 * Render the tool's admin screen.
	 */
	abstract public function render_admin_page();
}
