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
 * The old addresses, in one table (1.123.139), the Students screen's (1.123.140) and the Mentors screen's (1.123.141)
 * among them.
 *
 * Emails sent before a screen moved, bookmarks and the program's own notes hold its old address, so each
 * form of it has one new place on the Administrator Dashboard. `target()` only answers where that is, and
 * `handle_denied_page()` takes an Administrator there. `institutions()`, `students()`, `mentors()` and `sponsors()` are the addresses the
 * plugin itself writes, in its emails, links and ways back: no other file builds one, so a part of a screen has one address.
 *
 * The Institutions screen has moved once the site keeps both records and the dashboard's page is published
 * (`institutions_moved()`), the Students and Mentors screens once the site keeps the students' and mentors' record
 * (`students_moved()`, `mentors_moved()`), the Track Builder with them (`tracks_moved()`), the Sponsors screen once the sponsors' move is complete (`sponsors_moved()`), and the Mentor Status Checker and the Emails tool once the dashboard has its page (`checker_moved()`, `emails_moved()`). Until then each is in wp-admin's menu, whole, and every link leads to it.
 *
 * Nothing in the address is carried as it came: a school's record is checked as a record, an application's ID
 * is read as a number, a search is cleaned as text, and every address is made by the dashboard itself.
 */
final class WPCPM_Admin_Redirects {
	/** The plugin's own page, which held the old Overview: its address still opens, and leads on. */
	const PAGE_PROGRAM = 'wpcpm';
	/** The old list of the Administrators' accounts. */
	const PAGE_ADMINISTRATORS = 'wpcpm-administrators';
	/** The Tools screen, in the menu only while a tool is listed. */
	const PAGE_TOOLS = 'wpcpm-tools';
	/** The Institutions screen, the first to move. */
	const PAGE_INSTITUTIONS = 'wpcpm-institutions';
	/** The Students screen. */
	const PAGE_STUDENTS = 'wpcpm-students';
	/** The Mentors screen. */
	const PAGE_MENTORS = 'wpcpm-mentors';
	/** The Sponsors screen's page, in the menu only until it has moved. */
	const PAGE_SPONSORS = 'wpcpm-sponsors';
	/** The Track Builder's screen, a tool's. */
	const PAGE_TRACKS = 'wpcpm-tool-track-builder';
	/** The screen of the tool Need help?, in the menu only while the dashboard has no page. */
	const PAGE_HELP = 'wpcpm-tool-handbook';
	/** The Mentor Status Checker's screen. */
	const PAGE_CHECKER = 'wpcpm-tool-mentor-status-checker';
	/** The Header notices tool's screen. An address may name one audience by its editor's id, which its row in the list has now. */
	const PAGE_NOTICES = 'wpcpm-tool-header-notices';
	/** The Emails tool's screen. Its Log's filters are the fields of the Email log, each key of `WPCPM_Email_Log_View::ARGS` => its old argument. */
	const PAGE_EMAILS = 'wpcpm-tool-emails';
	const EMAIL_LOG   = array(
		'email'  => 'email',
		'status' => 'status',
		'area'   => 'module',
		'type'   => 'type',
		'when'   => 'when',
	);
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
	/** The arguments that narrowed the Students screen's Accounts tab: an institution by its name, a status, a view. */
	const ARG_SCHOOL_NAME = 'wpcpm_institution';
	const ARG_STATUS      = 'wpcpm_student_status';
	const ARG_LIST        = 'wpcpm_view';
	/** That tab's two views, each with the choice of the Students view's Invitation field it became. */
	const INVITED_LISTS = array(
		'never-invited' => 'never',
		'invited'       => 'sent',
	);
	/** The Registrations tab's lists, each with the set of the Registrations view it became; any other was all of them. */
	const REGISTRATION_LISTS = array(
		'waiting'     => 'waiting',
		'failed'      => 'needs',
		'unconfirmed' => 'unconfirmed',
		'spam'        => 'spam',
	);
	/** The old list's statuses that are a list of the Students view; a track's is the current students on that track. */
	const STATUS_LISTS = array(
		'Paused'      => 'paused',
		'Graduate'    => 'graduated',
		'Dropped out' => 'left',
	);
	/** The arguments of the Mentors screen's applications: the view, and the reference of one. */
	const ARG_MENTOR_FORMS = 'mapp_view';
	const ARG_REFERENCE    = 'mapp_ref';
	/** That tab's views, each with the set of the Mentor applications view it became; any other was the ones to decide. */
	const MENTOR_FORMS = array(
		'info'     => 'info',
		'second'   => 'second',
		'selected' => 'course',
		'active'   => 'made',
		'lapsed'   => 'lapsed',
	);
	/** The Accounts tab's one view of its own: the mentors with no current student. */
	const MENTORS_FREE = 'no-students';
	/** The argument that narrowed the Engagement tab, and its views, each with the choices of Mentor activity it became. */
	const ARG_ENGAGEMENT   = 'engagement_view';
	const ENGAGEMENT_LISTS = array(
		'all'      => array( 'wpcpm_activity_show' => 'all' ),
		'staff'    => array( 'wpcpm_activity_show' => 'administrators' ),
		'students' => array( 'wpcpm_activity_students' => 'with' ),
		'never'    => array( 'wpcpm_activity_follow' => 'never' ),
		'quiet'    => array( 'wpcpm_activity_follow' => 'quiet' ),
		'idle'     => array( 'wpcpm_activity_follow' => 'idle' ),
		'no-hours' => array( 'wpcpm_activity_follow' => 'no-hours' ),
	);
	/** The arguments of the Sponsors screen: the company in its form, an application, and a report. */
	const ARG_EDIT          = 'edit';
	const ARG_SPONSOR_FORM  = 'wpcpm_sapp_id';
	const ARG_SPONSOR_PAPER = 'wpcpm_sreport';
	/** The page of one company its record or its accounts are on, `WPCPM_Sponsor_Record_View::ARG_PAGE`. */
	const ARG_SPONSOR_PAGE = 'wpcpm_sponsor_page';
	/**
	 * One offer, `WPCPM_Sponsor_Offers_View::ARG_ONE`. The old screen's Offers and codes tab never read it: an email about a
	 * code carries it, so one sent before the screen moved opens the offer after it has.
	 */
	const ARG_ONE_OFFER = 'wpcpm_sponsor_offers_one';
	/** The page of that offer where a code is dealt with, who claimed (`WPCPM_Sponsor_Offers_View::PART_CLAIMS`). */
	const OFFER_CLAIMS = array( 'wpcpm_sponsor_offers_part' => 'claims' );
	/** The Accounts tab's views, each with the choice of the Sponsors view it became. Never invited and invited held accounts of every company. */
	const SPONSOR_LISTS = array(
		'no-account'    => array( 'wpcpm_sponsors_account' => 'none' ),
		'never-invited' => array(
			'wpcpm_sponsors_show'    => 'all',
			'wpcpm_sponsors_account' => 'never',
		),
		'invited'       => array(
			'wpcpm_sponsors_show'    => 'all',
			'wpcpm_sponsors_account' => 'sent',
		),
	);
	/** The Interests tab's lists that are the fold of the answered ones on the card. */
	const ANSWERED_INTERESTS = array( 'contacted', 'closed', 'spam' );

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
	 * Whether the Students screen has moved to the Administrator Dashboard: the site keeps the students' and mentors'
	 * record, so the dashboard's students, registrations and interests are all there, and its page is published.
	 *
	 * @return bool
	 */
	public static function students_moved(): bool {
		return class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() && class_exists( 'WPCPM_Administrators_Dashboard' ) && '' !== (string) WPCPM_Administrators_Dashboard::page_url();
	}

	/**
	 * Whether the Mentors screen has moved to the Administrator Dashboard: as `students_moved()`, since one record holds
	 * both, and the mentors and their applications are views of the dashboard once the site keeps it.
	 *
	 * @return bool
	 */
	public static function mentors_moved(): bool {
		return self::students_moved();
	}

	/**
	 * Whether the Track Builder has moved: once the site keeps the students' and mentors' record and the dashboard's page is
	 * published. Until then the old screen is the tool's, with every handler it has.
	 *
	 * @return bool
	 */
	public static function tracks_moved(): bool {
		return self::students_moved();
	}

	/**
	 * Whether the program's settings have moved to the Administrator Dashboard: its page is there to hold them. The
	 * Settings screen itself stays in wp-admin's menu, for Security, Mail and Advanced (1.123.144).
	 *
	 * @return bool
	 */
	public static function settings_moved(): bool {
		return class_exists( 'WPCPM_Settings_View' ) && WPCPM_Settings_View::on_dashboard();
	}

	/**
	 * Whether the Header notices tool has moved to the Administrator Dashboard, to Notices under Program updates: its page
	 * is there to hold them.
	 *
	 * @return bool
	 */
	public static function notices_moved(): bool {
		return class_exists( 'WPCPM_Notices_View' ) && WPCPM_Notices_View::on_dashboard();
	}

	/**
	 * The new place of a tab of the Settings screen: the page of Settings that holds its settings now.
	 *
	 * The server never sees the anchor of an old address, and a browser keeps it: the page's script opens the card it names
	 * when that card is on another page (`WPCPM_Settings_Cards::elsewhere()`).
	 *
	 * @param string $tab The tab, as the address names it.
	 * @return string '' for a tab that stays, and while nothing has moved.
	 */
	public static function settings( string $tab ): string {
		if ( ! self::settings_moved() ) {
			return '';
		}

		if ( isset( WPCPM_Settings_Screen::MOVED_TABS[ $tab ] ) ) {
			return (string) WPCPM_Settings_View::group_url( WPCPM_Settings_Screen::MOVED_TABS[ $tab ] );
		}

		// Its pages have the same names in wp-admin, where the cards are while the dashboard has no page.
		return WPCPM_Settings_Screen::PROGRAM_TAB === $tab ? (string) WPCPM_Settings_View::group_url( WPCPM_Settings_View::shown() ) : '';
	}

	/**
	 * As the Settings screen loads: an address of a tab that became cards leads to them. The screen is in the menu, so
	 * WordPress never refuses its address and `handle_denied_page()` is not asked.
	 */
	public static function handle_settings_page(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- An address is read, to answer it with another; nothing is written.
		$place = current_user_can( WPCPM_Roles::CAP_MANAGE ) ? self::settings( self::word( wp_unslash( $_GET ), 'tab' ) ) : '';

		if ( '' === $place ) {
			return;
		}

		wp_safe_redirect( $place );
		exit;
	}

	/**
	 * As the plugin's own page loads, which held the old Overview: on to the Administrator Dashboard. The menu's line opens
	 * Settings, so only an address kept from before arrives here.
	 */
	public static function handle_program_page(): void {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			return;
		}

		wp_safe_redirect( self::home() );
		exit;
	}

	/**
	 * Where an Administrator starts: the Administrator Dashboard, or Settings while it has no page, which says so.
	 *
	 * @return string Not escaped.
	 */
	public static function home(): string {
		$page = (string) WPCPM_Administrators_Dashboard::page_url();

		return '' !== $page ? $page : WPCPM_Settings_Screen::settings_url();
	}

	/**
	 * Whether the Sponsors screen has moved to the Administrator Dashboard: the move of the sponsors' own record to the
	 * site is complete, so the dashboard's list holds every company, and its page is published. The students' and the
	 * institutions' records have no part in it.
	 *
	 * @return bool
	 */
	public static function sponsors_moved(): bool {
		return class_exists( 'WPCPM_Sponsors_Migration' ) && ! empty( WPCPM_Sponsors_Migration::report()['complete'] )
			&& class_exists( 'WPCPM_Administrators_Dashboard' ) && '' !== (string) WPCPM_Administrators_Dashboard::page_url();
	}

	/**
	 * Whether Need help? with the AI Mentor's settings has moved to the Settings page of the Administrator Dashboard.
	 *
	 * @return bool
	 */
	public static function help_moved(): bool {
		return self::settings_moved() && class_exists( 'WPCPM_Help_Settings' );
	}

	/**
	 * Whether the Mentor Status Checker has moved to the Administrator Dashboard: once the dashboard has a page, whoever
	 * keeps the record. Until then wp-admin lists the tool and draws the same page.
	 *
	 * @return bool
	 */
	public static function checker_moved(): bool {
		return class_exists( 'WPCPM_Mentor_Checker_View' ) && class_exists( 'WPCPM_Administrators_Dashboard' ) && '' !== (string) WPCPM_Administrators_Dashboard::page_url();
	}

	/**
	 * Whether the Emails tool has moved to the Administrator Dashboard: once the dashboard has a page. Until then wp-admin
	 * lists the tool and draws the same pages.
	 *
	 * @return bool
	 */
	public static function emails_moved(): bool {
		return class_exists( 'WPCPM_Emails_View' ) && class_exists( 'WPCPM_Administrators_Dashboard' ) && '' !== (string) WPCPM_Administrators_Dashboard::page_url();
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

		return self::old( $query, $anchor );
	}

	/**
	 * The address of a part of the Students screen: its new place once the screen has moved, else its own.
	 *
	 * @param string $tab    The screen's tab, or '' for the screen as it opened.
	 * @param array  $args   More arguments of the screen's address, unencoded.
	 * @param string $anchor The anchor on the old screen, which the new place has none of.
	 * @return string Not escaped.
	 */
	public static function students( string $tab = '', array $args = array(), string $anchor = '' ): string {
		$query = array( 'page' => self::PAGE_STUDENTS ) + ( '' !== $tab ? array( 'tab' => $tab ) : array() ) + $args;
		$place = self::students_moved() ? self::target( $query ) : '';

		return '' !== $place ? $place : self::old( $query, $anchor );
	}

	/**
	 * The address of a part of the Mentors screen: its new place once the screen has moved, else its own.
	 *
	 * @param string $tab    The screen's tab, or '' for the screen as it opened.
	 * @param array  $args   More arguments of the screen's address, unencoded.
	 * @param string $anchor The anchor on the old screen, which the new place has none of.
	 * @return string Not escaped.
	 */
	public static function mentors( string $tab = '', array $args = array(), string $anchor = '' ): string {
		$query = array( 'page' => self::PAGE_MENTORS ) + ( '' !== $tab ? array( 'tab' => $tab ) : array() ) + $args;
		$place = self::mentors_moved() ? self::target( $query ) : '';

		return '' !== $place ? $place : self::old( $query, $anchor );
	}

	/**
	 * The address of a part of the Sponsors screen: its new place once the screen has moved, else its own.
	 *
	 * @param string $tab    The screen's tab, or '' for the screen as it opened.
	 * @param array  $args   More arguments of the screen's address, unencoded.
	 * @param string $card   The dashboard's card that holds the part, where the tab alone does not say; it is then drawn
	 *                       even while nothing waits in it.
	 * @param string $anchor The anchor on the old screen, which the new place has none of.
	 * @return string Not escaped.
	 */
	public static function sponsors( string $tab = '', array $args = array(), string $card = '', string $anchor = '' ): string {
		$query = array( 'page' => self::PAGE_SPONSORS ) + ( '' !== $tab ? array( 'tab' => $tab ) : array() ) + $args;

		if ( self::sponsors_moved() ) {
			$place = '' !== $card ? (string) WPCPM_Administrators_Dashboard::asked_card_url( $card ) : self::target( $query );

			if ( '' !== $place ) {
				return $place;
			}
		}

		return self::old( $query, $anchor );
	}

	/**
	 * A screen's own address in wp-admin.
	 *
	 * @param array  $query  Its arguments, unencoded, the page first.
	 * @param string $anchor The anchor on it, or ''.
	 * @return string Not escaped.
	 */
	private static function old( array $query, string $anchor ): string {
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
	 *
	 * A settings form that was open before its tool moved posts to the old address too. It is answered first, so that
	 * the person reads that nothing was saved, whichever tool it was.
	 */
	public static function handle_denied_page(): void {
		$asked = isset( $GLOBALS['plugin_page'] ) && is_string( $GLOBALS['plugin_page'] ) ? $GLOBALS['plugin_page'] : '';

		$moved = ( self::PAGE_INSTITUTIONS === $asked && self::institutions_moved() )
			|| ( self::PAGE_STUDENTS === $asked && self::students_moved() )
			|| ( self::PAGE_MENTORS === $asked && self::mentors_moved() )
			|| ( self::PAGE_SPONSORS === $asked && self::sponsors_moved() )
			|| ( self::PAGE_TRACKS === $asked && self::tracks_moved() )
			|| ( self::PAGE_HELP === $asked && self::help_moved() )
			|| ( self::PAGE_CHECKER === $asked && self::checker_moved() )
			|| ( self::PAGE_NOTICES === $asked && self::notices_moved() )
			|| ( self::PAGE_EMAILS === $asked && self::emails_moved() )
			// In no menu now, or with no tool to list: WordPress refuses each only then.
			|| in_array( $asked, array( self::PAGE_ADMINISTRATORS, self::PAGE_TOOLS ), true );

		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			return;
		}

		if ( '' !== (string) WPCPM_Administrators_Dashboard::page_url() ) {
			WPCPM_Settings_Screen::answer_moved_form();
		}

		if ( ! $moved ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- An address is read, and nothing is changed.
		$query = wp_unslash( $_GET );
		$place = self::word( $query, 'page' ) === $asked ? self::target( $query ) : '';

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
		$page = self::word( $query, 'page' );

		// The Administrators are WordPress's own accounts, listed there whether or not the dashboard has a page, for whoever
		// may open that list. Somebody who manages the program and may not would only meet a refusal.
		if ( self::PAGE_ADMINISTRATORS === $page ) {
			if ( ! current_user_can( 'list_users' ) ) {
				return self::home();
			}

			$search = self::text( $query, self::ARG_SEARCH );

			return (string) add_query_arg( array( 'role' => WPCPM_Roles::ROLE_ADMIN ) + ( '' === $search ? array() : array( 's' => rawurlencode( $search ) ) ), admin_url( 'users.php' ) );
		}

		if ( '' === (string) WPCPM_Administrators_Dashboard::page_url() ) {
			return '';
		}

		switch ( $page ) {
			case self::PAGE_TOOLS:
				return self::home();
			case self::PAGE_INSTITUTIONS:
				return self::institutions_target( $query );
			case self::PAGE_STUDENTS:
				return self::students_target( $query );
			case self::PAGE_MENTORS:
				return 'queue' === self::word( $query, 'tab' ) ? self::mentor_forms_target( $query ) : self::mentors_target( $query );
			case self::PAGE_SPONSORS:
				return self::sponsors_target( $query );
			case self::PAGE_TRACKS:
				return self::tracks_moved() && WPCPM_Administrators_Dashboard::is_view( WPCPM_Tracks_View::VIEW ) ? WPCPM_Tracks_View::url( WPCPM_Tracks_View::asked( $query ) ) : '';
			case self::PAGE_HELP:
				// A question in the address opens the box to type it in. It is not carried over, and nothing is asked.
				return (string) WPCPM_Help_Settings::url( '' !== self::text( $query, WPCPM_Handbook_Assistant::ARG ) ? WPCPM_Help_Settings::FOLD_TRY : '' );
			case self::PAGE_CHECKER:
				return self::checker_moved() ? (string) WPCPM_Administrators_Dashboard::view_url( 'mentor-status-checker' ) : '';
			case self::PAGE_NOTICES:
				return self::notices_moved() ? WPCPM_Notices_View::url() : '';
			case self::PAGE_EMAILS:
				return self::emails_moved() && WPCPM_Emails_View::shown() ? self::emails_target( $query ) : '';
		}

		return '';
	}

	/**
	 * The new address of one of the Emails tool's: an email's own page, the signature and footer, or the log with what it
	 * was narrowed to. Anything else was the list of the emails.
	 *
	 * @param array $query The old address's arguments, unslashed.
	 * @return string
	 */
	private static function emails_target( array $query ): string {
		$tab = self::word( $query, 'tab' );

		if ( 'footer' === $tab ) {
			return WPCPM_Emails_View::url( WPCPM_Emails_View::PAGE_FOOTER );
		}

		if ( 'log' !== $tab ) {
			$id = self::word( $query, self::ARG_EDIT );

			return WPCPM_Emails_View::url( '', null === WPCPM_Mail_Templates::get( $id ) ? '' : $id );
		}

		$asked = array( 'find' => self::text( $query, self::ARG_SEARCH ) );

		foreach ( self::EMAIL_LOG as $field => $name ) {
			$asked[ $field ] = self::word( $query, $name );
		}

		// The old log read its two dates only while nothing else was chosen in When; the new one always does.
		if ( in_array( $asked['when'], array( '', WPCPM_Email_Log_View::WHEN_RANGE ), true ) ) {
			$asked['from'] = self::text( $query, 'from' );
			$asked['to']   = self::text( $query, 'to' );
		}

		return WPCPM_Email_Log_View::address( $asked );
	}

	/**
	 * The new address of one of the Sponsors screen's: its companies, their accounts and their agreements are one view, in
	 * which a company has a page of its own; the offers are another; what waits, the interests and the reports are cards.
	 *
	 * The queue's address gets no anchor: the old screen's anchors are the ids of the Overview's cards, the server never
	 * sees one, and a browser carries it over only to an address that has none.
	 *
	 * @param array $query The old address's arguments, unslashed.
	 * @return string '' for a view the site does not draw.
	 */
	private static function sponsors_target( array $query ): string {
		$tab         = self::word( $query, 'tab' );
		$application = absint( self::word( $query, self::ARG_SPONSOR_FORM ) );
		$report      = absint( self::word( $query, self::ARG_SPONSOR_PAPER ) );
		$edited      = self::sponsor_key( $query, self::ARG_EDIT );
		$company     = '' !== $edited ? $edited : self::sponsor_key( $query, WPCPM_Administrators_Dashboard::ARG_SPONSOR );
		$lists       = in_array( $tab, array( 'sponsors', 'accounts', 'agreements', 'listing' ), true );

		if ( $application > 0 ) {
			return (string) WPCPM_Administrators_Dashboard::sponsor_application_url( $application );
		}

		if ( 'offers' === $tab ) {
			$offer = absint( self::word( $query, self::ARG_ONE_OFFER ) );
			$url   = WPCPM_Administrators_Dashboard::is_view( 'sponsor-offers' ) ? (string) WPCPM_Administrators_Dashboard::view_url( 'sponsor-offers' ) : '';

			return $offer > 0 && '' !== $url ? (string) add_query_arg( array( self::ARG_ONE_OFFER => $offer ) + self::OFFER_CLAIMS, $url ) : $url;
		}

		if ( 'interests' === $tab ) {
			return (string) WPCPM_Administrators_Dashboard::card_url( 'interests' );
		}

		if ( ! $lists && '' === $company && 0 === $report ) {
			return 'reports' === $tab ? (string) WPCPM_Administrators_Dashboard::asked_card_url( 'sponsor-reports' ) : (string) WPCPM_Administrators_Dashboard::page_url();
		}

		if ( ! WPCPM_Administrators_Dashboard::is_view( 'sponsors' ) ) {
			return '';
		}

		$url = (string) WPCPM_Administrators_Dashboard::view_url( 'sponsors' );

		if ( $report > 0 ) {
			return (string) add_query_arg( array( self::ARG_SPONSOR_PAPER => $report ), $url ) . '#wpcpm-sreport-editor';
		}

		if ( '' !== $company ) {
			return (string) add_query_arg(
				array(
					WPCPM_Administrators_Dashboard::ARG_SPONSOR => rawurlencode( $company ),
					self::ARG_SPONSOR_PAGE => '' !== $edited ? 'record' : 'accounts',
				),
				$url
			) . ( '' !== $edited ? '#wpcpm-sponsor-record' : '#wpcpm-sponsor-people' );
		}

		if ( 'accounts' !== $tab ) {
			return $url . ( 'listing' === $tab ? '#wpcpm-sponsors-listing' : '' );
		}

		$find   = self::text( $query, self::ARG_SEARCH );
		$narrow = self::SPONSOR_LISTS[ self::word( $query, self::ARG_LIST ) ] ?? array();

		// The tab's search was over every account, whatever its company's state.
		if ( '' !== $find ) {
			$narrow = array( 'wpcpm_sponsors_show' => 'all' ) + $narrow + array( 'wpcpm_sponsors_find' => rawurlencode( $find ) );
		}

		return array() === $narrow ? $url : (string) add_query_arg( $narrow, $url );
	}

	/**
	 * A company's key from an address, as it came: its letters keep their case, so it is never read as a word.
	 *
	 * @param array  $query The arguments.
	 * @param string $name  The argument's name.
	 * @return string '' for a value that is no key.
	 */
	private static function sponsor_key( array $query, string $name ): string {
		$key = isset( $query[ $name ] ) && is_string( $query[ $name ] ) ? trim( $query[ $name ] ) : '';

		return class_exists( 'WPCPM_Sponsors_Index' ) && WPCPM_Sponsors_Index::is_key( $key ) ? $key : '';
	}

	/**
	 * The new address of the Mentors screen and of its two lists of people: the accounts are the Mentors view, the
	 * engagement is Mentor activity. The Sync tab ran nothing any more, so it is the mentors too.
	 *
	 * @param array $query The old address's arguments, unslashed.
	 * @return string '' for a view the site does not draw.
	 */
	private static function mentors_target( array $query ): string {
		$engaged = 'engagement' === self::word( $query, 'tab' );
		$view    = $engaged ? 'mentor-activity' : 'mentors';

		if ( ! WPCPM_Administrators_Dashboard::is_view( $view ) ) {
			return '';
		}

		$url  = (string) WPCPM_Administrators_Dashboard::view_url( $view );
		$find = array_diff( array( ( $engaged ? 'wpcpm_activity_find' : 'wpcpm_mentors_find' ) => rawurlencode( self::text( $query, self::ARG_SEARCH ) ) ), array( '' ) );

		if ( $engaged ) {
			$choice = self::ENGAGEMENT_LISTS[ self::word( $query, self::ARG_ENGAGEMENT ) ] ?? array();

			// That tab's views held the active mentors, and its search looked in all of them.
			return (string) add_query_arg( $choice + ( array() !== $find && array() === $choice ? array( 'wpcpm_activity_show' => 'all' ) : array() ) + $find, $url );
		}

		$list   = self::word( $query, self::ARG_LIST );
		$narrow = array_diff(
			array(
				'wpcpm_mentors_invite'   => self::INVITED_LISTS[ $list ] ?? '',
				'wpcpm_mentors_students' => self::MENTORS_FREE === $list ? 'without' : '',
			),
			array( '' )
		) + $find;

		// The tab listed every account, whatever its mentor's state, so one narrowed by anything opens the list of them all.
		return array() === $narrow ? $url : (string) add_query_arg( array( 'wpcpm_mentors_show' => 'all' ) + $narrow, $url );
	}

	/**
	 * The new address of the Mentors screen's applications: a view of their own, and one looked up by its reference on its
	 * own page. A reference that nobody has, or that is of an application taken for spam, is a search in that view, which
	 * finds neither.
	 *
	 * @param array $query The old address's arguments, unslashed.
	 * @return string '' for a view the site does not draw.
	 */
	private static function mentor_forms_target( array $query ): string {
		if ( ! WPCPM_Administrators_Dashboard::is_view( 'mentor-applications' ) ) {
			return '';
		}

		$url       = (string) WPCPM_Administrators_Dashboard::view_url( 'mentor-applications' );
		$reference = self::text( $query, self::ARG_REFERENCE );

		if ( '' !== $reference ) {
			$found = class_exists( 'WPCPM_Mentor_Application' ) ? WPCPM_Mentor_Application::by_reference( $reference ) : null;

			if ( $found instanceof WP_Post && WPCPM_Mentor_Application::STATE_SPAM !== WPCPM_Mentor_Application::state_of( $found ) ) {
				return (string) add_query_arg( array( 'wpcpm_mentor_applications_one' => (int) $found->ID ), $url );
			}

			return (string) add_query_arg(
				array(
					'wpcpm_mentor_applications_show' => 'all',
					'wpcpm_mentor_applications_find' => rawurlencode( $reference ),
				),
				$url
			);
		}

		$set = self::MENTOR_FORMS[ self::word( $query, self::ARG_MENTOR_FORMS ) ] ?? '';

		return '' === $set ? $url : (string) add_query_arg( array( 'wpcpm_mentor_applications_show' => $set ), $url );
	}

	/**
	 * The new address of one of the Students screen's: its accounts are the Students view, its registrations a view of
	 * their own, and its interests a card of the Overview. The Sync tab ran nothing any more, so it is the students too.
	 *
	 * @param array $query The old address's arguments, unslashed.
	 * @return string '' for a view the site does not draw.
	 */
	private static function students_target( array $query ): string {
		$tab = self::word( $query, 'tab' );

		if ( 'interests' === $tab ) {
			return in_array( self::word( $query, 'sint_view' ), self::ANSWERED_INTERESTS, true )
				? WPCPM_Administrators_Dashboard::asked_card_url( 'student-interests', array( 'wpcpm_student_interests_page' => '1' ), 'wpcpm-student-interests-answered' )
				: WPCPM_Administrators_Dashboard::asked_card_url( 'student-interests' );
		}

		$view = 'registrations' === $tab ? 'student-registrations' : 'students';

		if ( ! WPCPM_Administrators_Dashboard::is_view( $view ) ) {
			return '';
		}

		$url = (string) WPCPM_Administrators_Dashboard::view_url( $view );

		if ( 'registrations' === $tab ) {
			$set = self::REGISTRATION_LISTS[ self::word( $query, 'sreg_view' ) ] ?? '';

			return '' === $set ? $url : (string) add_query_arg( array( 'wpcpm_registrations_show' => $set ), $url );
		}

		$status = self::text( $query, self::ARG_STATUS );
		$school = self::text( $query, self::ARG_SCHOOL_NAME );
		$track  = '' !== $status ? (string) WPCPM_Program::track( $status ) : '';
		$show   = self::STATUS_LISTS[ $status ] ?? ( WPCPM_Program::STATUS_PENDING === $status ? 'pending' : ( '' !== $track ? 'current' : 'all' ) );

		$narrow = array_filter(
			array(
				'wpcpm_students_invite'      => self::INVITED_LISTS[ self::word( $query, self::ARG_LIST ) ] ?? '',
				'wpcpm_students_track'       => $track,
				'wpcpm_students_institution' => '' !== $school ? self::school_of( $school ) : '',
				'wpcpm_students_find'        => self::text( $query, self::ARG_SEARCH ),
			),
			static function ( $value ) {
				return '' !== (string) $value;
			}
		);

		if ( array() === $narrow && '' === $status . $school ) {
			return $url;
		}

		// The tab listed every account, whatever their state, so one narrowed by anything else opens the list of them all.
		return (string) add_query_arg(
			array( 'wpcpm_students_show' => $show ) + array_map( 'rawurlencode', $narrow ),
			$url
		);
	}

	/**
	 * The record of an institution by its name: the old list was narrowed by the name, the new one by the record.
	 *
	 * @param string $name The name in the address, cleaned.
	 * @return string The name itself for one no institution has now: a filter that finds nobody and says for whom, never
	 *                every student in place of one school's.
	 */
	private static function school_of( string $name ): string {
		foreach ( WPCPM_Institutions_Index::rows() as $record => $row ) {
			if ( is_array( $row ) && sanitize_text_field( (string) ( $row['name'] ?? '' ) ) === $name ) {
				return (string) $record;
			}
		}

		return $name;
	}

	/**
	 * The new address of one of the Institutions screen's.
	 *
	 * @param array $query The old address's arguments, unslashed.
	 * @return string '' for a view the site does not draw.
	 */
	private static function institutions_target( array $query ): string {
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
		$find = 'accounts' === $tab ? self::text( $query, self::ARG_SEARCH ) : '';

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
	 * One argument as text a person typed or a name, cleaned; '' for one that is missing or is a list.
	 *
	 * @param array  $query The arguments.
	 * @param string $name  The argument's name.
	 * @return string
	 */
	private static function text( array $query, string $name ): string {
		return isset( $query[ $name ] ) && is_string( $query[ $name ] ) ? sanitize_text_field( $query[ $name ] ) : '';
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
