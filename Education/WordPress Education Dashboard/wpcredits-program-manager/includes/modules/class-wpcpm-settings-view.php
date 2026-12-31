<?php
/**
 * The Settings page of the Administrator Dashboard.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Where an Administrator changes the program's settings: a view of the Administrator Dashboard's frame, at
 * `?wpcpm_view=settings` (1.123.144). Its cards are `WPCPM_Settings_Cards`'.
 *
 * **Each group of cards is a page of its own**, named by an argument of the address and listed in the row of links under the
 * title, so no page is long and every one can be linked to.
 *
 * Every link to a setting asks `card_url()`, so a card has one address in the code whatever page it stands on. While the
 * dashboard has no page of its own the address is wp-admin's, where the same cards are, so nobody is locked out.
 */
final class WPCPM_Settings_View {

	/** The view's name in the dashboard's address. */
	const VIEW = 'settings';

	/** The argument that names the group shown: a key of `WPCPM_Settings_Cards::GROUPS`. The first group has none. */
	const ARG_PAGE = 'wpcpm_settings';

	/**
	 * The page that holds no setting: what the site found out about itself, as whether its scheduled tasks run. It is on
	 * the dashboard alone, whose cards it draws.
	 */
	const PAGE_CHECKS = 'checks';

	/**
	 * Draw the view.
	 *
	 * @param array $frame What the dashboard gives the view: `page_name` (the page's H1, escaped markup, or '') and
	 *                     `messages` (a callable that prints the page's outcomes, after the head), and `checks` (a
	 *                     callable that prints the cards of Site checks).
	 */
	public static function render( array $frame = array() ) {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			return;
		}

		$checks = self::is_checks() && isset( $frame['checks'] ) && is_callable( $frame['checks'] );

		printf(
			'<header class="wpcpm-head"><div class="wpcpm-head__copy">%1$s<p class="wpcpm-head__title">%2$s</p><p class="wpcpm-head__lede">%3$s</p></div></header>',
			isset( $frame['page_name'] ) ? $frame['page_name'] : '', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the dashboard.
			esc_html__( 'Settings', 'wpcredits-program-manager' ),
			$checks
				? esc_html__( 'What the site checks about itself. Overview says when something here needs a look.', 'wpcredits-program-manager' )
				: esc_html__( 'Each card has its own Save, which changes what is on that card and nothing else.', 'wpcredits-program-manager' )
		);

		if ( isset( $frame['messages'] ) && is_callable( $frame['messages'] ) ) {
			call_user_func( $frame['messages'] );
		}

		if ( $checks ) {
			WPCPM_Settings_Cards::render_checks( $frame['checks'] );

			return;
		}

		WPCPM_Settings_Cards::render_page( self::shown() );
	}

	/**
	 * Whether the address asks for the page Site checks, and the dashboard is there to draw it.
	 *
	 * @return bool
	 */
	public static function is_checks(): bool {
		return self::PAGE_CHECKS === WPCPM_Request::key( self::ARG_PAGE ) && self::on_dashboard();
	}

	/**
	 * The address of the page Site checks.
	 *
	 * @return string Not escaped; '' while the dashboard has no page.
	 */
	public static function checks_url(): string {
		return self::on_dashboard() ? (string) add_query_arg( array( self::ARG_PAGE => self::PAGE_CHECKS ), self::url() ) : '';
	}

	/**
	 * The group the address names, or the first one when it names none or one there is not.
	 *
	 * @return string A key of `WPCPM_Settings_Cards::GROUPS`.
	 */
	public static function shown() {
		$group = WPCPM_Request::key( self::ARG_PAGE );

		return isset( WPCPM_Settings_Cards::GROUPS[ $group ] ) ? $group : (string) array_key_first( WPCPM_Settings_Cards::GROUPS );
	}

	/**
	 * The address of a card: its group's page, at the card.
	 *
	 * @param string $set A card: a key of `WPCPM_Settings_Cards::titles()`. Anything else gives the first page's address.
	 * @return string
	 */
	public static function card_url( $set ) {
		return WPCPM_Settings_Cards::is_card( $set ) ? self::group_url( WPCPM_Settings_Cards::group_of( $set ) ) . '#' . WPCPM_Settings_Cards::anchor( $set ) : self::url();
	}

	/**
	 * A link to a card, for the page whose settings the card holds and for a text that says a setting is off.
	 *
	 * @param string $set   A card.
	 * @param string $label What the reader can change there.
	 * @return string Escaped markup.
	 */
	public static function link( $set, $label ) {
		return sprintf( '<a href="%1$s">%2$s</a>', esc_url( self::card_url( $set ) ), esc_html( $label ) );
	}

	/**
	 * The address of a group's page.
	 *
	 * @param string $group A key of `WPCPM_Settings_Cards::GROUPS`. The first one, and anything else, gives the address
	 *                      with no argument.
	 * @return string
	 */
	public static function group_url( $group ) {
		if ( 'help' === $group && ! self::on_dashboard() ) {
			// In wp-admin the cards of Need help? and the AI Mentor stand on the tool's own screen.
			return admin_url( 'admin.php?page=' . WPCPM_Admin_Redirects::PAGE_HELP );
		}

		$named = isset( WPCPM_Settings_Cards::GROUPS[ $group ] ) && array_key_first( WPCPM_Settings_Cards::GROUPS ) !== $group;

		return $named ? (string) add_query_arg( array( self::ARG_PAGE => $group ), self::url() ) : self::url();
	}

	/**
	 * The address of Settings, which is its first page's.
	 *
	 * @return string
	 */
	public static function url() {
		return self::on_dashboard() ? (string) WPCPM_Administrators_Dashboard::view_url( self::VIEW ) : WPCPM_Settings_Screen::settings_url( WPCPM_Settings_Screen::PROGRAM_TAB );
	}

	/**
	 * Whether the cards are on the dashboard: its page is there and published. Asked for each address, as the page can
	 * come and go.
	 *
	 * @return bool
	 */
	public static function on_dashboard() {
		return class_exists( 'WPCPM_Administrators_Dashboard' ) && '' !== (string) WPCPM_Administrators_Dashboard::page_url();
	}
}
