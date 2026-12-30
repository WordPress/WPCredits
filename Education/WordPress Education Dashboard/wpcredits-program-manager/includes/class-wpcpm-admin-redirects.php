<?php
/**
 * Where an address of a retired wp-admin screen leads now.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The old addresses, in one table (1.123.139).
 *
 * Emails sent before a screen moved, bookmarks and the program's own notes hold its old address, so each
 * form of it has one new place on the Administrator Dashboard. `target()` only answers where that is, and
 * `handle_denied_page()` takes an Administrator there. `institutions()` is the address the plugin itself writes,
 * in its emails, links and ways back: no other file builds it, so a part of the screen has one address.
 *
 * The Institutions screen has moved once the site keeps both records and the dashboard's page is published
 * (`institutions_moved()`). Until then it is in wp-admin's menu, whole, and every link leads to it.
 *
 * Nothing in the address is carried as it came: a school's record is checked as a record, an application's ID
 * is read as a number, and every address is made by the dashboard itself.
 */
final class WPCPM_Admin_Redirects {
	/** The Institutions screen, the first to move. */
	const PAGE_INSTITUTIONS = 'wpcpm-institutions';
	/** The argument that opened one application, `WPCPM_Institution_Application::QUERY_QUEUE`. */
	const ARG_APPLICATION = 'wpcpm_app_id';
	/** The argument that searched the Accounts tab. */
	const ARG_SEARCH = 's';
	/** The argument that narrowed the Pipeline tab, and its one value: the schools with no agreement recorded. */
	const ARG_FILTER = 'wpcpm_filter';
	const FILTER_GAP = 'agreement_gap';
	/** The tab that ran the check and the storage test, now rows of the dashboard's health card. */
	const TAB_CHECKS = 'sync';
	/** The Accounts view's list, the one that holds every account, and its search (`WPCPM_Institution_Accounts_View`). */
	const ARG_ACCOUNTS_SHOW = 'wpcpm_accounts_show';
	const ACCOUNTS_ALL      = 'all';
	const ARG_ACCOUNTS_FIND = 'wpcpm_accounts_find';
	/** The Institutions screen's tabs, each with the dashboard's view it became; any other tab was the queue. */
	const INSTITUTION_VIEWS = array(
		'pipeline'   => 'talks',
		'accounts'   => 'institution-accounts',
		'reports'    => 'institution-reports',
		'agreements' => 'institution-agreements',
	);

	/**
	 * Hook the way from an old address to its new place.
	 */
	public static function boot(): void {
		// WordPress refuses an address its menu has no page at, and says so on a hook first: since 7.2 that the page does
		// not exist, before it that access is denied.
		add_action( 'wp_admin_page_not_found', array( __CLASS__, 'handle_denied_page' ) );
		add_action( 'admin_page_access_denied', array( __CLASS__, 'handle_denied_page' ) );
	}

	/**
	 * Whether the Institutions screen has moved to the Administrator Dashboard: the site keeps both records, so the
	 * dashboard draws every part of it, and its page is there to hold them. So is the schools' own page: a school's
	 * people and its signed agreement are added there, and nowhere on the Administrator Dashboard.
	 *
	 * @return bool
	 */
	public static function institutions_moved(): bool {
		return class_exists( 'WPCPM_Administrators_Cards' ) && WPCPM_Administrators_Cards::site_keeps_all() && '' !== (string) WPCPM_Administrators_Dashboard::page_url()
			&& class_exists( 'WPCPM_Institutions_Dashboard' ) && '' !== (string) WPCPM_Institutions_Dashboard::page_url();
	}

	/**
	 * The address of a part of the Institutions screen: its new place once the screen has moved, else its own.
	 *
	 * @param string $tab    The screen's tab, or '' for the screen as it opened.
	 * @param array  $args   More arguments of the screen's address, unencoded.
	 * @param string $card   The dashboard's card that holds the part, where the tab alone does not say.
	 * @param string $anchor The anchor on the old screen, which the new place has none of.
	 * @return string Not escaped.
	 */
	public static function institutions( string $tab = '', array $args = array(), string $card = '', string $anchor = '' ): string {
		$query = array( 'page' => self::PAGE_INSTITUTIONS ) + ( '' !== $tab ? array( 'tab' => $tab ) : array() ) + $args;

		if ( self::institutions_moved() ) {
			$place = '' !== $card ? (string) WPCPM_Administrators_Dashboard::card_url( $card ) : self::target( $query );

			if ( '' !== $place ) {
				return $place;
			}
		}

		$old = 'admin.php';

		foreach ( $query as $name => $value ) {
			$old .= ( 'admin.php' === $old ? '?' : '&' ) . $name . '=' . rawurlencode( (string) $value );
		}

		return admin_url( $old ) . ( '' !== $anchor ? '#' . $anchor : '' );
	}

	/**
	 * An old address, opened: to its new place, in place of WordPress's refusal, for an Administrator. Anybody else, a
	 * screen that has not moved and any other page keep WordPress's own answer.
	 *
	 * The page is the one WordPress itself named in `$plugin_page`, letter for letter, as
	 * `WPCPM_Duplicate_Finder::handle_denied_page()` reads it.
	 */
	public static function handle_denied_page(): void {
		$asked = isset( $GLOBALS['plugin_page'] ) && is_string( $GLOBALS['plugin_page'] ) ? $GLOBALS['plugin_page'] : '';

		if ( self::PAGE_INSTITUTIONS !== $asked || ! self::institutions_moved() || ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- An address is read, and nothing is changed.
		$place = self::target( wp_unslash( $_GET ) );

		if ( '' !== $place ) {
			wp_safe_redirect( $place );
			exit;
		}
	}

	/**
	 * The new address of an old one.
	 *
	 * @param array $query The old address's arguments, unslashed.
	 * @return string '' for an address of no retired screen, while the dashboard's page is missing, and for a view
	 *                the site does not draw: the caller then leaves the reader where they are.
	 */
	public static function target( array $query ): string {
		if ( self::PAGE_INSTITUTIONS !== self::word( $query, 'page' ) || '' === (string) WPCPM_Administrators_Dashboard::page_url() ) {
			return '';
		}

		$tab = self::word( $query, 'tab' );

		if ( self::TAB_CHECKS === $tab ) {
			return (string) WPCPM_Administrators_Dashboard::card_url( 'health' );
		}

		if ( ! isset( self::INSTITUTION_VIEWS[ $tab ] ) ) {
			$application = absint( self::word( $query, self::ARG_APPLICATION ) );

			return $application > 0 ? (string) WPCPM_Administrators_Dashboard::application_url( $application ) : (string) WPCPM_Administrators_Dashboard::card_url( 'applications' );
		}

		$view = self::INSTITUTION_VIEWS[ $tab ];

		// The schools with no agreement recorded are the first list of the Agreements view.
		if ( 'pipeline' === $tab && self::FILTER_GAP === self::word( $query, self::ARG_FILTER ) ) {
			$view = self::INSTITUTION_VIEWS['agreements'];
		}

		if ( ! WPCPM_Administrators_Dashboard::is_view( $view ) ) {
			return '';
		}

		$name   = WPCPM_Administrators_Dashboard::ARG_INSTITUTION;
		$record = isset( $query[ $name ] ) && is_string( $query[ $name ] ) ? trim( $query[ $name ] ) : '';
		$people = '';

		// One school's people are on its own page. A record's letters keep their case, so it is checked as it came
		// and never read as a key.
		if ( 'accounts' === $tab && WPCPM_Mentors_Sync::is_record_id( $record ) ) {
			$people = (string) WPCPM_Institutions_Dashboard::card_url( 'people', $record );
		}

		if ( '' !== $people ) {
			return $people;
		}

		$url  = (string) WPCPM_Administrators_Dashboard::view_url( $view );
		$find = 'accounts' === $tab && isset( $query[ self::ARG_SEARCH ] ) && is_string( $query[ self::ARG_SEARCH ] ) ? sanitize_text_field( $query[ self::ARG_SEARCH ] ) : '';

		// A search was over every account, so it opens the list that holds them all.
		return '' === $find ? $url : (string) add_query_arg(
			array(
				self::ARG_ACCOUNTS_SHOW => self::ACCOUNTS_ALL,
				self::ARG_ACCOUNTS_FIND => rawurlencode( $find ),
			),
			$url
		);
	}

	/**
	 * One argument as a plain word; '' for one that is missing or is a list.
	 *
	 * @param array  $query The arguments.
	 * @param string $name  The argument's name.
	 * @return string
	 */
	private static function word( array $query, string $name ): string {
		return isset( $query[ $name ] ) && is_scalar( $query[ $name ] ) ? sanitize_key( (string) $query[ $name ] ) : '';
	}
}
