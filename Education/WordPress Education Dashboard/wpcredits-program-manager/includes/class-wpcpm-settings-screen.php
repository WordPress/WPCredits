<?php
/**
 * The Settings screen.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Settings screen under the WPCredits Program menu, and the handler every settings form posts to: its
 * tabs in WordPress's own tab bar, Security, Mail and Advanced; the program's settings, which are cards on the
 * Administrator Dashboard (`WPCPM_Settings_View`) and on this screen only while the dashboard has no page; and the
 * Settings section each tool that keeps settings draws on its own screen (`WPCPM_Tool::render_settings()`).
 *
 * A class of its own rather than more of `WPCPM_Admin`, which registers the menu and draws the
 * Tools screen, so the screen that holds the settings and the handler that saves them read as one
 * thing. The rows each form is drawn with are `WPCPM_Settings_Rows`'s.
 */
class WPCPM_Settings_Screen {

	/**
	 * The screen's page slug, which its address names.
	 */
	const SETTINGS_SLUG = 'wpcpm-settings';

	/**
	 * The nonce every settings form carries, a tab's or a tool's Settings section, under its own name,
	 * which is also how the save handler tells that a settings form was posted.
	 */
	const SETTINGS_NONCE = 'wpcpm_save_settings';

	/**
	 * The hidden field a settings form names its scope in: a key of `WPCPM_Settings::scopes()`.
	 */
	const SETTINGS_TAB_FIELD = 'wpcpm_tab';

	/**
	 * The tab that draws the program's settings in wp-admin.
	 */
	const PROGRAM_TAB = 'program';

	/**
	 * The tabs whose scope has another name than the tab: tab => scope (`tab_scope()`).
	 */
	const TAB_SCOPES = array( 'advanced' => 'advanced-tab' );

	/** The field of the question about students' AI Mentor notes that says whose notes it asked about. */
	const NOTES_AGREED = 'wpcpm_notes_agreed';

	/**
	 * The scope of the students' and mentors' record's switch, a form of its own under the Advanced tab's
	 * (`render_people_record()`): one slip there would send the site back to the old base, so no other Save carries it.
	 */
	const RECORD_SCOPE = 'people-record';

	/**
	 * The tabs, and the tools' sets, whose settings became cards, and the page of Settings that holds them now
	 * (`WPCPM_Settings_Cards::GROUPS`): an address that names one opens that page, and a form of one, on a page
	 * opened before the move, writes nothing and is sent there with why (`answer_moved_form()`). And the sets of
	 * tools' screens that became cards, which are no tabs: Need help? with the AI Mentor, and the Mentor Status
	 * Checker. A tool that moves with settings adds its set here.
	 */
	const MOVED_TABS = array(
		'people'                     => 'students',
		'institutions'               => 'institutions',
		'sponsors'                   => 'sponsors',
		'tool:emails'                => 'emails',
		'tool:handbook'              => 'help',
		'tool:mentor-status-checker' => 'mentors',
	);

	/**
	 * The `admin-post.php` action, and its nonce's, of the button on the Connection tab that reads the
	 * Airtable lists again (`handle_refresh_lists()`).
	 */
	const REFRESH_ACTION = 'wpcpm_refresh_lists';

	/**
	 * The `admin-post.php` action, and its nonce's, of the press on the Public forms card that takes an added language off
	 * the list of every form (`handle_language_off()`).
	 */
	const LANGUAGE_ACTION = 'wpcpm_language_off';

	/**
	 * The path of the page the site publishes the Administrator guide at, whose content is the
	 * guide bin/build-docs.php builds: the page each section of the settings screen links its part
	 * of (`settings_guide()`).
	 *
	 * Renamed once, from `GUIDE_OLD_PATH`, on the owner's decision of 25 October 2026, so the
	 * address says what the page's title says. The release script writes the page by its ID, so only
	 * the slug moves. A rename breaks every link anybody has been sent, which is why the old address
	 * still answers, through `redirect_old_guide_address()`, and why `maybe_move_guide_page()` moves
	 * the page an existing site already has rather than leaving it where the plugin no longer looks.
	 */
	const GUIDE_PAGE_PATH = 'administrator-guide';

	/** The guide's path before 1.123.41, which `redirect_old_guide_address()` still answers. */
	const GUIDE_OLD_PATH = 'program-manager-guide';

	/**
	 * Option: which revision of the one-time move of the guide's page `maybe_move_guide_page()` has applied.
	 *
	 * A number, as the application form's page keeps its own, so a later move runs once as well.
	 */
	const OPT_GUIDE_MOVED = 'wpcpm_guide_page_moved';

	/** The current revision of the move. */
	const GUIDE_MOVE_VERSION = 1;

	/** How many of Claude access's latest calls the Security tab lists; `wp wpcredits mcp_log` lists more. */
	const MCP_LOG_ROWS = 100;

	/**
	 * The one tool that keeps settings in the Settings section of its own screen, which the first line of the tab the
	 * screen opens on names (`render_tools_lede()`). bin/test-admin-menu.php holds it to the registry's tools.
	 */
	const TOOL_WITH_SETTINGS = 'duplicate-finder';

	/**
	 * Boolean settings that no settings form draws yet, neither a tab of this screen nor a tool's
	 * Settings section.
	 *
	 * The save handler reads every other switch of the scope it saves unconditionally, because
	 * an unticked box posts nothing and absent has to mean off. For a switch with no box on the
	 * form absent means nothing, so the handler carries these as stored and the save leaves them
	 * as they were. The form that holds a switch, a tab or a tool's Settings section, takes it off
	 * this list when it draws its box.
	 *
	 * **Empty since 1.85.1, and worth keeping rather than deleting.** It held
	 * `import_enabled` for as long as the import had no screen, and that was right at the
	 * time and wrong the moment the screen shipped: the setting existed, defaulted to off,
	 * and had nowhere to be turned on, so the feature was unreachable and the settings page
	 * gave no hint that it was there. The next switch that ships ahead of its surface goes
	 * here and comes out the same way.
	 */
	const UNRENDERED_SWITCHES = array();

	/**
	 * What a record's box is named with, after its own name, when it asks a second time before the site goes back to the
	 * old base (`back_box()`).
	 */
	const BACK_SUFFIX = '_back';

	/**
	 * The box that makes the Partners page public, on that page's own card. It is no setting, so it is stored nowhere;
	 * what became of the page is kept for the cards under the same name.
	 */
	const PUBLISH_PARTNERS = 'wpcpm_publish_partners';

	/**
	 * Hooks: the save every settings form posts, the button that reads the Airtable lists again, the press
	 * that takes an added language off, and the guide's move to its new address with the old address's redirect.
	 *
	 * The screen is built on every request (`WPCPM_Admin`), not only in wp-admin, which the last two
	 * need: the move runs on whichever request comes first after the update, and the redirect answers
	 * a visitor.
	 */
	public function __construct() {
		add_action( 'admin_init', array( $this, 'handle_settings_save' ) );
		add_action( 'admin_post_' . self::SETTINGS_NONCE, array( $this, 'handle_card_save' ) );
		add_action( 'admin_post_' . self::REFRESH_ACTION, array( $this, 'handle_refresh_lists' ) );
		add_action( 'admin_post_' . self::LANGUAGE_ACTION, array( $this, 'handle_language_off' ) );
		// After the post types are registered, and once only, as the application form's page moves.
		add_action( 'init', array( __CLASS__, 'maybe_move_guide_page' ), 20 );
		// At 9, before core's `redirect_canonical()` and `wp_old_slug_redirect()`, both at 10.
		add_action( 'template_redirect', array( __CLASS__, 'redirect_old_guide_address' ), 9 );
	}

	/**
	 * Move the guide's page, if the site has one, to the new address, once.
	 *
	 * The release script writes the guide by the page's ID, and the plugin stores none, so the page is
	 * found by the old path. Only the slug moves, while it is still the old one, and it is written alone,
	 * straight to the posts table: the title, the content, the status and the modified date are left as
	 * they are, and no save hook runs (see the write, below).
	 *
	 * The slug is left as well when another page, post or attachment already holds the new one: core
	 * would give this page `administrator-guide-2`, or, for a post, hide it behind the page, since page
	 * addresses are matched first. The page then stays at the old address, a real page, so
	 * `redirect_old_guide_address()` has no 404 to answer there. A page that is only a child of another
	 * page, an attachment, or a slug an Administrator changed is not at the old path and is not touched.
	 *
	 * The flag is written before the work, whatever the outcome, as the application form's move writes
	 * its own: a move that failed halfway must not be tried again on every request, and a slug put back
	 * by hand afterwards is the Administrator's.
	 */
	public static function maybe_move_guide_page() {
		if ( (int) get_option( self::OPT_GUIDE_MOVED ) >= self::GUIDE_MOVE_VERSION ) {
			return;
		}

		update_option( self::OPT_GUIDE_MOVED, self::GUIDE_MOVE_VERSION, false );

		$page = get_page_by_path( self::GUIDE_OLD_PATH );

		if ( ! $page instanceof WP_Post || 'page' !== $page->post_type || self::GUIDE_OLD_PATH !== $page->post_name ) {
			return;
		}

		if ( get_page_by_path( self::GUIDE_PAGE_PATH, OBJECT, array( 'page', 'post', 'attachment' ) ) ) {
			return;
		}

		// The slug is written straight to the posts table, and nothing else is, rather than through
		// `wp_update_post()`, which would run the guide through everything a save runs. `save_post` would
		// fire for it on whichever request comes first after the update, and a handler that reads the
		// request would take that request's form for the guide's: an Administrator saving another post
		// posts the access level's box, and `WPCPM_Content_Access` would write that post's level onto the
		// guide, which could turn it public. The stored content would go through kses again on a request
		// without `unfiltered_html`, a visitor's or WP-CLI's, which rewrites the markup the release script
		// compares with its build, and the modified date would move. The WHERE names the old slug as well
		// as the ID, so a request that passed the checks above after another had already renamed the page
		// changes no row, and the cache is cleared only when a row changed.
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The slug alone, with no save hook, no kses and no modified date; the cache is cleared below.
		$changed = $wpdb->update(
			$wpdb->posts,
			array( 'post_name' => self::GUIDE_PAGE_PATH ),
			array(
				'ID'        => $page->ID,
				'post_name' => self::GUIDE_OLD_PATH,
			)
		);

		if ( $changed ) {
			clean_post_cache( $page->ID );
		}
	}

	/**
	 * Send a visitor who asks for /program-manager-guide/, the guide's address before 1.123.41, to the guide.
	 *
	 * WordPress keeps no old slug for a page: `wp_check_for_changed_slugs()` records one only for a post
	 * type that is not hierarchical, and `wp_old_slug_redirect()` reads only the `name` query variable. So
	 * every bookmark, and every link in a mail or a post that named the address, would land on a 404 without
	 * this.
	 *
	 * It answers only a 404, so a page really published at the old address wins (the move leaves the slug
	 * where another page holds the new one), and only when the path WordPress matched is exactly the old
	 * path, in any case (page addresses are matched without regard to case), and the request names it as a
	 * page or a post (`pagename`, or `name` where a missing page falls through to the post rule under
	 * /%postname%/ links). The path is asked as well because by `template_redirect` WP_Query has cut a
	 * missing page's path to its last part and copied it into `name`, and a post type's address sets `name`
	 * too, so the query variables alone would also answer /about/program-manager-guide/ and
	 * /<type>/program-manager-guide/. The request's query string goes with the visitor.
	 *
	 * A 301, because the owner decided the address and search engines should learn it. At 9, before core's
	 * `redirect_canonical()`, whose guess at a post whose slug starts with the old path could otherwise
	 * send the visitor somewhere else, and before `wp_old_slug_redirect()`. With no published guide at the
	 * new path there is nowhere to send anybody, and the 404 stands.
	 */
	public static function redirect_old_guide_address() {
		global $wp;

		if ( ! is_404() ) {
			return;
		}

		$path = isset( $wp->request ) ? (string) $wp->request : '';

		if ( ! self::is_old_guide_path( $path ) ) {
			return;
		}

		if ( ! self::is_old_guide_path( get_query_var( 'pagename' ) ) && ! self::is_old_guide_path( get_query_var( 'name' ) ) ) {
			return;
		}

		$page = self::guide_page();

		if ( null === $page || 'publish' !== $page->post_status ) {
			return;
		}

		$url = (string) get_permalink( $page );

		if ( '' === $url ) {
			return;
		}

		// Not `empty()`, which is true for "0": a query string of 0 is one, and goes with the visitor.
		if ( isset( $_SERVER['QUERY_STRING'] ) && '' !== wp_unslash( $_SERVER['QUERY_STRING'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only compared with the empty string here; esc_url_raw() cleans it below.
			$url = esc_url_raw( $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . wp_unslash( $_SERVER['QUERY_STRING'] ) );
		}

		wp_safe_redirect( $url, 301 );

		exit;
	}

	/**
	 * Whether a path or a query variable is the guide's old path, whatever case the visitor typed it in.
	 *
	 * Only the case is ignored: a deeper path, a longer slug or anything that is not a string is still
	 * not it.
	 *
	 * @param mixed $value A request path or a query variable.
	 * @return bool
	 */
	private static function is_old_guide_path( $value ) {
		return is_string( $value ) && self::GUIDE_OLD_PATH === strtolower( $value );
	}

	/**
	 * The page at `GUIDE_PAGE_PATH`, in any status, or null when there is none.
	 *
	 * @return WP_Post|null
	 */
	private static function guide_page() {
		$page = get_page_by_path( self::GUIDE_PAGE_PATH );

		return $page instanceof WP_Post ? $page : null;
	}

	/**
	 * The settings screen's URL, at one of its tabs.
	 *
	 * @param string $tab A key of `settings_tabs()`, or '' for the screen's own address, which
	 *                    shows its first tab.
	 * @return string
	 */
	public static function settings_url( $tab = '' ) {
		$url = admin_url( 'admin.php?page=' . self::SETTINGS_SLUG );

		return '' === (string) $tab ? $url : add_query_arg( 'tab', rawurlencode( (string) $tab ), $url );
	}

	/**
	 * The settings screen's tabs, in the order its bar draws them.
	 *
	 * Connection, Security and Advanced are each one form posting one scope (`tab_scope()`), so its Save
	 * writes its own settings and leaves every other tab's as they are. The program's settings are a
	 * form a card (`WPCPM_Settings_Cards`), each card its own scope. Mail saves nothing: each of its
	 * controls is a form of its own, posting to its own handler. No tab holds a tool's settings: a tool
	 * that keeps some draws them on its own screen, in a form posting the tool's own scope to the same
	 * handler (`WPCPM_Tool::render_settings()`).
	 *
	 * @return array<string, string> Slug => label.
	 */
	public static function settings_tabs() {
		$tabs = array(
			'connection'      => __( 'Connection', 'wpcredits-program-manager' ),
			self::PROGRAM_TAB => __( 'Program', 'wpcredits-program-manager' ),
			'security'        => __( 'Security', 'wpcredits-program-manager' ),
			'mail'            => __( 'Mail', 'wpcredits-program-manager' ),
			'advanced'        => __( 'Advanced', 'wpcredits-program-manager' ),
		);

		// The program's settings are on the Administrator Dashboard, and here only while it has no page.
		if ( WPCPM_Settings_View::on_dashboard() ) {
			unset( $tabs[ self::PROGRAM_TAB ] );
		}

		return $tabs;
	}

	/**
	 * The scope a tab's form posts: the tab's slug, but for Advanced, whose set changed in 1.123.144 and took a new
	 * name with it, since a scope's name is never used again for another set (`WPCPM_Settings::scopes()`).
	 *
	 * @param string $tab A key of `settings_tabs()`.
	 * @return string A key of `WPCPM_Settings::scopes()`.
	 */
	public static function tab_scope( $tab ) {
		return isset( self::TAB_SCOPES[ $tab ] ) ? self::TAB_SCOPES[ $tab ] : (string) $tab;
	}

	/**
	 * The tab a scope's form is drawn on, which is the scope's own name but for the ones `tab_scope()` renames and for
	 * the record's switch, on Advanced.
	 *
	 * @param string $scope A key of `WPCPM_Settings::scopes()`.
	 * @return string
	 */
	private static function scope_tab( $scope ) {
		if ( self::RECORD_SCOPE === (string) $scope ) {
			return 'advanced';
		}

		$tab = array_search( (string) $scope, self::TAB_SCOPES, true );

		return false === $tab ? (string) $scope : (string) $tab;
	}

	/**
	 * The tabs the bar lists under the tab shown: every tab, less Connection once the site keeps both
	 * records, when that tab holds nothing anybody needs. Its address still opens it, for the way back
	 * and for the links that lead to it, and the bar then lists it, so the screen has a tab marked as
	 * the one shown.
	 *
	 * @param string $shown The tab shown, or '' for the bar an address that names no tab is given.
	 * @return array<string, string> Slug => label.
	 */
	private static function bar_tabs( $shown = '' ) {
		$tabs = self::settings_tabs();

		if ( 'connection' !== $shown && self::site_keeps_all( WPCPM_Settings::get() ) ) {
			unset( $tabs['connection'] );
		}

		return $tabs;
	}

	/**
	 * The tab the settings screen shows: the one its address names, or the first tab of the bar when
	 * the address names none or one the screen does not have. That is Connection, and Security once the bar no
	 * longer lists Connection (`bar_tabs()`); or the program's cards then, while the dashboard has no page.
	 *
	 * @return string A key of `settings_tabs()`.
	 */
	private static function current_tab() {
		$tab = WPCPM_Request::key( 'tab' );
		$tab = isset( self::MOVED_TABS[ $tab ] ) ? self::PROGRAM_TAB : $tab;

		return isset( self::settings_tabs()[ $tab ] ) ? $tab : (string) array_key_first( self::bar_tabs() );
	}

	/**
	 * Answer a settings form posted to a screen that is no page any more. WordPress refuses such an address before
	 * `admin_init`, where `handle_settings_save()` is, so `WPCPM_Admin_Redirects` calls this before it sends anybody on:
	 * otherwise what was typed would be dropped without a word. The caller has checked the right.
	 */
	public static function answer_moved_form(): void {
		if ( ! isset( $_POST[ self::SETTINGS_NONCE ] ) ) {
			return;
		}

		check_admin_referer( self::SETTINGS_NONCE, self::SETTINGS_NONCE );
		self::refuse_moved( WPCPM_Request::posted_text( self::SETTINGS_TAB_FIELD ) );
	}

	/**
	 * Refuse a form of a tab or a tool whose settings became cards, on a page opened before they moved. Its set is no
	 * scope any more, so nothing is written, and the person is taken to the page that holds the settings now, which says so.
	 *
	 * @param string $scope The set the form names; any other than a moved one is left to the caller.
	 */
	private static function refuse_moved( string $scope ): void {
		if ( ! isset( self::MOVED_TABS[ $scope ] ) ) {
			return;
		}

		self::flash_outcome( 'moved', $scope );

		wp_safe_redirect( WPCPM_Settings_View::group_url( self::MOVED_TABS[ $scope ] ) );
		exit;
	}

	/**
	 * Persist a settings form: the settings of the scope it names and no other, whether the form is a
	 * tab of this screen or the Settings section a tool draws on its own screen. A form that names no
	 * scope, or one this version does not have, is refused and writes nothing.
	 *
	 * Hooked on every admin request, so it first asks whether a settings form was posted at all, by
	 * the nonce's field; then the nonce, then the right, the order the screen's other handlers keep.
	 */
	public function handle_settings_save() {
		if ( ! isset( $_POST[ self::SETTINGS_NONCE ] ) ) {
			return;
		}

		check_admin_referer( self::SETTINGS_NONCE, self::SETTINGS_NONCE );

		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		// The scope the form names is the one set of settings this save may write, so Save on one
		// tab cannot reset what another tab holds, and one this version does not have is refused
		// rather than guessed at. Every form of the screen names its own, so a form that names none
		// is a page drawn before the screen had tabs: read as every scope, as that page's single
		// form once was, its Save would switch off every box and reset every leaving rule of every
		// tab it did not draw, so it is refused the same way.
		$scope = WPCPM_Request::posted_text( self::SETTINGS_TAB_FIELD );
		$keys  = WPCPM_Settings::scope_keys( $scope );

		self::refuse_moved( $scope );

		if ( '' === $scope || null === $keys ) {
			self::flash_outcome( 'refused' );

			// A form of Advanced from before its set changed goes back to that tab, whose address is as it was.
			wp_safe_redirect( self::settings_url( isset( self::TAB_SCOPES[ $scope ] ) ? $scope : '' ) );
			exit;
		}

		// Asked before anything of the save happens, so going back leaves the site as it was.
		if ( 'ai-mentor' === $scope ) {
			self::ask_about_notes();
		}

		// What an earlier Save left for a page that was never drawn is gone before this one leaves its own:
		// a refusal kept for this scope, and a warning about settings kept as stored, would otherwise
		// surface on the page this Save lands on, beside a notice that says it saved (1.123.58).
		WPCPM_Flash::forget( self::kept_form( $scope ) );
		WPCPM_Flash::take( self::kept_channel( $scope ) );

		// Derived from the defaults, through the scope's list, rather than hand-listed. The
		// hand-written list was a standing invitation to add a field to the form, add its sanitizer
		// to `WPCPM_Settings::save()`, and forget the third place - at which point the field
		// renders, accepts input, posts it, and is silently discarded. Twenty-one fields were in
		// that state, including the whole mentor-checker card and the AI provider.
		//
		// Safe to iterate every setting of the scope because of the `isset()`: a key this form does
		// not render is simply absent from the request and is left alone. The one shape that cannot
		// work that way is a checkbox, which posts nothing at all when unticked - so those are read
		// unconditionally below, which is only correct for the ones this form renders. The switches
		// it does not render yet are listed in UNRENDERED_SWITCHES and carried as stored: read
		// unconditionally, the first save of this screen would have switched every one of them off,
		// and left out, a save of their scope would. bin/test-settings.php checks the list against
		// the form.
		$input    = array();
		$defaults = WPCPM_Settings::defaults();
		$current  = WPCPM_Settings::get();

		foreach ( $keys as $key ) {
			if ( is_bool( $defaults[ $key ] ) ) {
				continue;
			}

			if ( isset( $_POST[ $key ] ) ) {
				$input[ $key ] = wp_unslash( $_POST[ $key ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in WPCPM_Settings::save().
			}
		}

		foreach ( $keys as $key ) {
			if ( is_bool( $defaults[ $key ] ) ) {
				$input[ $key ] = in_array( $key, static::UNRENDERED_SWITCHES, true ) ? ! empty( $current[ $key ] ) : ! empty( $_POST[ $key ] );
			}
		}

		// "Currently mentoring" as this page drew it, which is not a setting and so is not among the
		// defaults read above: with it, a textarea nobody changed leaves the stored list alone, and a
		// page drawn before a track was published cannot write that track's status out of the list
		// (the deep check of 1.109.1, BUILDER-3).
		if ( isset( $_POST[ WPCPM_Settings::FIELD_DRAWN_STATUSES ] ) ) {
			$input[ WPCPM_Settings::FIELD_DRAWN_STATUSES ] = wp_unslash( $_POST[ WPCPM_Settings::FIELD_DRAWN_STATUSES ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in WPCPM_Settings::student_statuses_from().
		}

		// The box above each Who is mailed list of the scope, which is no setting either (1.123.58).
		foreach ( array_intersect( WPCPM_Settings::NOTIFY_LISTS, $keys ) as $list ) {
			if ( ! empty( $_POST[ $list . WPCPM_Settings::EVERYONE_SUFFIX ] ) ) {
				$input[ $list . WPCPM_Settings::EVERYONE_SUFFIX ] = true;
			}
		}

		// What the page was drawn with, a fingerprint a setting (1.123.58): the save writes only the
		// settings the person changed, and keeps one that changed elsewhere since.
		if ( isset( $_POST[ WPCPM_Settings::FIELD_DRAWN ] ) ) {
			$input[ WPCPM_Settings::FIELD_DRAWN ] = WPCPM_Settings::drawn_from( wp_unslash( $_POST[ WPCPM_Settings::FIELD_DRAWN ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each key checked against the defaults and each value against a fingerprint's shape in drawn_from().
		}

		// A change to the list that would take the status of a track the site runs from its
		// definition out of it is not made: the next students sync would take the Student role from
		// everybody on the track, and the status leaves once the track is off the live site (the
		// design's 7.5, BUILDER-3). Everything else posted is saved as ever and the list stays as
		// stored, with a notice naming the track, rather than the whole save refused and everything
		// typed on the page lost with it (the ruling of BUILDER-3's fix round, 23 September 2026).
		$dropped = WPCPM_Settings::tracks_dropped_by( $input );

		if ( array() !== $dropped ) {
			unset( $input['student_statuses'], $input[ WPCPM_Settings::FIELD_DRAWN_STATUSES ] );

			WPCPM_Flash::set( 'settings-refused', $dropped );
		}

		// The same rule for "Past students": a past status is refused to every track, so the compile
		// below would take a live track holding one off the site with nothing standing in for it,
		// the program's four original tracks included (`WPCPM_Settings::tracks_ended_by()`).
		$ended = WPCPM_Settings::tracks_ended_by( $input );

		if ( array() !== $ended ) {
			unset( $input['past_statuses'] );

			WPCPM_Flash::set( 'settings-past-refused', $ended );
		}

		// A record goes back to the old base only when the Save says so twice: the box unticked, and the second box ticked,
		// which the row draws once a first Save was turned down here. Unticked alone, the box stays on, the rest of the tab
		// is saved, and the row says how to go on. The command line asks no second time.
		$unconfirmed = array();

		foreach ( array( 'people_on_site' ) as $key ) {
			if ( in_array( $key, $keys, true ) && false === self::record_switch( $input, $current, $key ) && empty( $_POST[ $key . self::BACK_SUFFIX ] ) ) {
				$input[ $key ]       = true;
				$unconfirmed[ $key ] = self::unconfirmed_sentence();
			}
		}

		// The switch of the institutions' record, changed through the module's one way of changing it, which the command
		// line takes too (`WPCPM_Institutions_Switch::change()`): turned from off to on it asks the guard first, and
		// refused it stays off with the guard's sentence while the rest of the tab is saved, as a setting its rule
		// refuses, and the index changes owed are emptied first; from on to off it is always refused, the same way.
		// Left as it is, nothing is asked.
		$not_moved = '';
		$saved     = null;
		$save_tab  = static function () use ( &$input, &$saved, &$not_moved, $scope, $current ) {
			$switch_to = self::record_switch( $input, $current );

			if ( null === $switch_to ) {
				$saved = WPCPM_Settings::save( $input, $scope );

				return;
			}

			$switched = WPCPM_Institutions_Switch::change(
				$switch_to,
				static function ( $allowed ) use ( &$input, &$saved, $scope, $current ) {
					if ( ! $allowed ) {
						$input['institutions_on_site'] = ! empty( $current['institutions_on_site'] );
					}

					$saved = WPCPM_Settings::save( $input, $scope );

					return ! empty( $saved['institutions_on_site'] );
				}
			);

			if ( $switched['refusal'] instanceof WP_Error ) {
				$not_moved = $switched['refusal']->get_error_message();
			}
		};

		// The switch of the students' and mentors' record, changed through its one way (`WPCPM_People_Switch::change()`),
		// which the command line takes too: a box ticked to turn it on is refused with the command's sentence, since the
		// switch's command turns it on, and the rest of the tab is saved as a setting its rule refuses; unticked to turn it
		// off, the way back runs first, and refused it stays on with its sentence. Left as it is, nothing is asked, and
		// the tab is saved as before. A box that comes back unticked as the page drew it, while the record is on now, is
		// a tab drawn before the switch turned it on: the save leaves it on, as it leaves every setting posted as drawn,
		// and the tab it goes back to says so in the setting's own words (`draw_marked()`). Unticked while the record is
		// off and a way back was cut short, or the setting was turned off outside the switch, the save finishes that way
		// back, as the setting's command does. What a way back said after its counts, and why it stopped before its end or
		// why a Save finishing it was refused, are kept for the tab the save goes back to, which draws them at the
		// record's row.
		$people_not_moved = '';
		$people_to        = self::record_switch( $input, $current, 'people_on_site' );
		$finishing        = null === $people_to && self::finishes_way_back( $input, $current, 'people_on_site' );
		$people_to        = $finishing ? false : $people_to;
		$people_left_on   = null === $people_to && self::left_on( $input, $current, 'people_on_site' );

		$was_public = 'sponsor-tiers' === $scope && class_exists( 'WPCPM_Sponsors_Page' ) && 'publish' === WPCPM_Sponsors_Page::status();

		if ( null === $people_to ) {
			$save_tab();
		} else {
			$people = WPCPM_People_Switch::change(
				$people_to,
				static function ( $allowed ) use ( &$input, &$saved, $save_tab, $current ) {
					if ( ! $allowed ) {
						$input['people_on_site'] = ! empty( $current['people_on_site'] );
					}

					$save_tab();

					return ! empty( $saved['people_on_site'] );
				}
			);

			// A way back that stopped before its end is read the same way, in a Save's words: saved again with the box
			// unticked, it is finished, as the command finishes it. The lock taken over, a registration changed
			// elsewhere (its count is the error's data), the lift's row refused (the one history refusal a way back
			// that turned the setting off stops with); anything else in its own words.
			$stopped = '';
			$routed  = false;

			if ( $people['refusal'] instanceof WP_Error ) {
				// The switch's lock held by another process: here the refusal is read by a person who pressed Save, at
				// the setting's row, so it ends with saving again and names no command.
				$refusal = 'wpcpm_people_switch_running' === $people['refusal']->get_error_code()
					? WPCPM_People_Switch::running_sentence( true )
					: $people['refusal']->get_error_message();

				// A Save finishing a way back owed (the setting already off) was asked no answer to change: the way back
				// is still owed, so the refusal is its stop, drawn under the stop's own heading. Any other refusal is
				// the box's, under the answers' heading.
				if ( $finishing ) {
					$stopped = $refusal;
					$routed  = true;
				} else {
					$people_not_moved = $refusal;
				}
			}

			if ( $people['stopped'] instanceof WP_Error ) {
				$code = $people['stopped']->get_error_code();
				$data = $people['stopped']->get_error_data();

				if ( 'wpcpm_people_switch_running' === $code ) {
					$stopped = WPCPM_People_Switch::running_sentence( true );
				} elseif ( 'wpcpm_people_switch_busy' === $code && is_array( $data ) && isset( $data['count'] ) ) {
					$stopped = WPCPM_People_Switch::busy_sentence( (int) $data['count'], true );
				} elseif ( 'wpcpm_people_history' === $code ) {
					$stopped = WPCPM_People_Switch::lift_refused_sentence( true );
				} else {
					$stopped = $people['stopped']->get_error_message();
				}
			}

			if ( array() !== $people['lines'] || '' !== $stopped ) {
				WPCPM_Flash::set(
					self::way_back_channel( $scope ),
					array(
						'lines'   => array_values( array_filter( $people['lines'], 'is_string' ) ),
						'stopped' => $stopped,
						'refused' => $routed,
					)
				);
			}
		}

		// The Partners page, which has a card of its own: the box there publishes it, and no other Save does, whatever its
		// request holds. The tiers' switch never publishes it, and turned off takes a public one back. What became of the
		// page is kept for the card whose Save did it to say.
		if ( 'partners-page' === $scope && class_exists( 'WPCPM_Sponsors_Page' ) ) {
			$became = 'not-ticked';

			if ( ! empty( $_POST[ self::PUBLISH_PARTNERS ] ) ) {
				$why    = WPCPM_Sponsors_Page::is_limited() ? 'limited' : 'failed';
				$became = WPCPM_Sponsors_Page::publish() ? 'published' : ( empty( $saved['sponsor_tiers_live'] ) ? 'tiers-off' : $why );
			}

			WPCPM_Flash::set( self::PUBLISH_PARTNERS, $became );
		} elseif ( $was_public && 'publish' !== WPCPM_Sponsors_Page::status() ) {
			WPCPM_Flash::set( self::PUBLISH_PARTNERS, 'withdrawn' );
		}

		// The AI Mentor's persona is long text in its own option, drawn on the AI Mentor card and saved by its form,
		// after the nonce and the capability above. A save that does not carry the box leaves it. It is no setting, so
		// `WPCPM_Settings::save()` does not see its mark: the persona's own save reads it, by the settings' rule.
		$persona_kept = false;

		if ( 'ai-mentor' === $scope && class_exists( 'WPCPM_Tutor' ) && isset( $_POST[ WPCPM_Tutor::FIELD_PERSONA ] ) ) {
			$mark         = isset( $_POST[ WPCPM_Settings::FIELD_DRAWN ][ WPCPM_Tutor::FIELD_PERSONA ] ) ? sanitize_text_field( wp_unslash( $_POST[ WPCPM_Settings::FIELD_DRAWN ][ WPCPM_Tutor::FIELD_PERSONA ] ) ) : '';
			$persona_kept = ! WPCPM_Tutor::save_persona( wp_unslash( $_POST[ WPCPM_Tutor::FIELD_PERSONA ] ), $mark ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in WPCPM_Tutor::save_persona().
		}

		// What the save did not write, for the page it goes back to (1.123.58): each refused setting's
		// typing and its sentence, drawn again in its row and summarized at the top of the tab
		// (`WPCPM_Form_Errors`), and the settings kept as stored because they changed elsewhere since
		// the page was drawn, named in a warning.
		$refused = WPCPM_Settings::last_refused();

		if ( '' !== $not_moved ) {
			$refused['institutions_on_site'] = $not_moved;
		}

		if ( '' !== $people_not_moved ) {
			$refused['people_on_site'] = $people_not_moved;
		}

		$refused = array_merge( $refused, $unconfirmed );

		if ( array() !== $refused ) {
			// A secret refused is never kept to be drawn again: the row shows its mask, as always.
			$secrets = array( 'api_token', 'schema_token', 'checker_slack_webhook' );

			WPCPM_Flash::keep( self::kept_form( $scope ), array_diff_key( array_intersect_key( $input, $refused ), array_flip( $secrets ) ), $refused );
		}

		$kept_as_stored = WPCPM_Settings::last_kept();

		if ( $people_left_on ) {
			$kept_as_stored[] = 'people_on_site';
		}

		if ( $persona_kept ) {
			$kept_as_stored[] = WPCPM_Tutor::FIELD_PERSONA;
		}

		if ( array() !== $kept_as_stored ) {
			WPCPM_Flash::set( self::kept_channel( $scope ), $kept_as_stored );
		}

		// "Currently mentoring" and the past statuses are rules every published track was compiled
		// against, so a save that changes them would otherwise leave the live tracks, and the list
		// of what the last compile left out, answering for the settings as they were (decision 14).
		// A save that left both as they were, as every tab's save but one always does, has nothing
		// to compile.
		//
		// It hangs on this handler, `WPCPM_Settings::save()`'s one caller, rather than on `save()`,
		// whose callers once included the handbook's model migration on `init` priority 5, before
		// the track post type is registered at 10, where a compile was wasted work on an unrelated
		// path (the T2b whole-branch review). That migration writes through
		// `WPCPM_Settings::patch()` now, which asks this same question for itself.
		if ( class_exists( 'WPCPM_Track_Live' ) && WPCPM_Settings::changed( $current, $saved, array( 'student_statuses', 'past_statuses' ) ) ) {
			WPCPM_Track_Live::rebuild();
		}

		// The Connection tab holds the token and the base every Airtable list is read with, so its
		// Save reads them all again rather than leaving lists read with another token or base, kept
		// for up to a day, or a read that failed with them remembered for five minutes.
		if ( 'connection' === $scope ) {
			WPCPM_Settings_Choices::read_again();
		}

		// Back to where the form was drawn, a tab or a tool's own screen, with a notice naming what
		// was saved, or, when a setting was refused, a warning that says the rest was.
		self::flash_outcome( array() === $refused ? 'saved' : 'saved-except', $scope );

		wp_safe_redirect( self::return_url( $scope ) );
		exit;
	}

	/**
	 * Ask before a Save of the AI Mentor's card that would cost students their AI Mentor notes: the nightly run deletes
	 * the notes of whoever the AI Mentor is no longer open to. What was typed is kept for the card, for whoever goes back.
	 */
	private static function ask_about_notes(): void {
		if ( ! class_exists( 'WPCPM_Tutor' ) || ! class_exists( 'WPCPM_Tutor_Memory' ) ) {
			return;
		}

		$typed = array();

		foreach ( array( 'tutor_open', 'tutor_accounts', 'tutor_turns', 'tutor_site_turns' ) as $key ) {
			if ( isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked by handle_settings_save(), the one caller.
				$typed[ $key ] = sanitize_textarea_field( wp_unslash( $_POST[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- As above.
			}
		}

		$accounts = WPCPM_Tutor_Memory::losing( WPCPM_Settings::patch( array_intersect_key( $typed, array_flip( array( 'tutor_open', 'tutor_accounts' ) ) ), true ) );
		$losing   = count( $accounts );

		if ( 0 === $losing ) {
			return;
		}

		// A yes counts for the students it was given for: somebody may have got notes while the question was open.
		$whose = wp_hash( implode( ',', $accounts ) );

		if ( WPCPM_Request::confirmed() && WPCPM_Request::posted_text( self::NOTES_AGREED ) !== $whose ) {
			unset( $_POST[ WPCPM_Request::CONFIRMED ] );
		}

		$_POST[ self::NOTES_AGREED ] = $whose;

		WPCPM_Request::ask_first(
			array(
				'question'     => ( 1 === $losing
					? __( 'One student with AI Mentor notes could no longer use the AI Mentor.', 'wpcredits-program-manager' )
					/* translators: %s: a number of students, two or more. */
					: sprintf( __( '%s students with AI Mentor notes could no longer use the AI Mentor.', 'wpcredits-program-manager' ), number_format_i18n( $losing ) ) )
					. ' ' . __( 'The next nightly run would delete those notes, and nothing brings them back. To keep them, go back and switch the AI Mentor off instead.', 'wpcredits-program-manager' ),
				'button'       => __( 'Save and delete the notes', 'wpcredits-program-manager' ),
				'nonce_action' => self::SETTINGS_NONCE,
				'nonce_name'   => self::SETTINGS_NONCE,
				'back'         => WPCPM_Settings_View::card_url( 'ai-mentor' ),
				'keep'         => static function () use ( $typed ) {
					WPCPM_Flash::keep( self::kept_form( 'ai-mentor' ), $typed, array( 'tutor_open' => __( 'Not saved yet: students would lose their AI Mentor notes.', 'wpcredits-program-manager' ) ) );
				},
			)
		);
	}

	/**
	 * The Save of a card, which posts to admin-post.php. `handle_settings_save()` answers it on `admin_init`, before this
	 * runs, and ends the request; a post that comes this far carried no nonce field, so it is refused with a page to
	 * go back to rather than the empty one admin-post.php would leave.
	 *
	 * Anybody with an account reaches admin-post.php, by a link too, so the right and the method are asked first: nobody
	 * but an Administrator who pressed Save is left a message.
	 */
	public function handle_card_save() {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';

		if ( 'POST' !== $method ) {
			wp_die( esc_html__( 'Press Save on the card, on the Settings page of the Administrator Dashboard.', 'wpcredits-program-manager' ), 405 );
		}

		$this->handle_settings_save();

		self::flash_outcome( 'refused' );

		wp_safe_redirect( self::settings_url() );
		exit;
	}

	/**
	 * What a save will make of the switch of a record, the institutions' (`institutions_on_site`) or the students' and
	 * mentors' (`people_on_site`): the new value when it changes it, or null when it leaves it as stored. A box posted
	 * as the page drew it is no change, since the save then keeps the stored value (`WPCPM_Settings::save()`,
	 * 1.123.58), whatever another tab or the command line made it since.
	 *
	 * @param array  $input   The save's input, the fingerprints of the drawn page included.
	 * @param array  $current The settings as stored.
	 * @param string $key     The switch: `institutions_on_site` or `people_on_site`.
	 * @return bool|null
	 */
	private static function record_switch( array $input, array $current, $key = 'institutions_on_site' ) {
		if ( ! array_key_exists( $key, $input ) ) {
			return null;
		}

		$mine = ! empty( $input[ $key ] );

		if ( ! empty( $current[ $key ] ) === $mine ) {
			return null;
		}

		$drawn = isset( $input[ WPCPM_Settings::FIELD_DRAWN ][ $key ] ) ? (string) $input[ WPCPM_Settings::FIELD_DRAWN ][ $key ] : '';

		return '' !== $drawn && WPCPM_Settings::fingerprint( $mine ) === $drawn ? null : $mine;
	}

	/**
	 * What a Save that unticked a record's box without the second box says at the row, which then draws that box
	 * (`back_box()`).
	 *
	 * @return string
	 */
	private static function unconfirmed_sentence() {
		return sprintf(
			/* translators: %s: the words of the second box, "Yes, go back to the old base". */
			__( 'Nothing changed: this box is still ticked. To send the site back to the old base, untick it, tick "%s" and save again.', 'wpcredits-program-manager' ),
			self::back_words()
		);
	}

	/**
	 * The words of the second box a way back needs.
	 *
	 * @return string
	 */
	private static function back_words() {
		return __( 'Yes, go back to the old base', 'wpcredits-program-manager' );
	}

	/**
	 * The second box, under a record's own: drawn only while the record is on and its last Save was turned down for
	 * want of it, so a tab nobody unticked, or one drawn before the record was turned on, holds no way to go back by one
	 * slip.
	 *
	 * @param string $key     The switch: `institutions_on_site` or `people_on_site`.
	 * @param bool   $on      Whether the record is on, as stored.
	 * @param string $problem The row's sentence from the last Save, as `control_notes()` draws it; '' for none.
	 */
	private static function back_box( $key, $on, $problem ) {
		if ( ! $on || false === strpos( (string) $problem, esc_html( self::unconfirmed_sentence() ) ) ) {
			return;
		}

		printf(
			'<p><label><input type="checkbox" name="%1$s" value="1"> %2$s</label></p>',
			esc_attr( $key . self::BACK_SUFFIX ),
			esc_html( self::back_words() )
		);
	}

	/**
	 * Whether a save that `record_switch()` says changes nothing leaves a record's switch on though its box was posted
	 * unticked: the form carries the box, unticked, and the stored value is on. `record_switch()` answers null for that
	 * pair only when the box came back as the page drew it, so the page was drawn before the record was turned on.
	 *
	 * @param array  $input   The save's input.
	 * @param array  $current The settings as stored.
	 * @param string $key     The switch.
	 * @return bool
	 */
	private static function left_on( array $input, array $current, $key ) {
		return array_key_exists( $key, $input ) && empty( $input[ $key ] ) && ! empty( $current[ $key ] );
	}

	/**
	 * Whether a save that `record_switch()` says changes nothing is to finish a way back: the form carries the box
	 * unticked, the stored value is off, and the switch says a way back that turned it off was cut short, or the setting
	 * was turned off outside it once it had turned it on. Asked only then, so a save with no way back owed is as it was.
	 *
	 * @param array  $input   The save's input.
	 * @param array  $current The settings as stored.
	 * @param string $key     The switch.
	 * @return bool
	 */
	private static function finishes_way_back( array $input, array $current, $key ) {
		return array_key_exists( $key, $input ) && empty( $input[ $key ] ) && empty( $current[ $key ] ) && self::way_back_owed();
	}

	/**
	 * Whether a way back is owed: one was cut short, or the setting was turned off outside the switch once it had turned
	 * it on. false where the switch is not loaded.
	 *
	 * @return bool
	 */
	private static function way_back_owed() {
		return class_exists( 'WPCPM_People_Switch' ) && ( WPCPM_People_Switch::cut_short() || WPCPM_People_Switch::turned_off_outside() );
	}

	/**
	 * The flash channel a Save's way back leaves what it said on, keyed by the scope it saved: the lines it said after
	 * its two counts, and why it stopped before its end ('' when it did not). Set by that Save, taken by the tab it goes
	 * back to, at the record's row.
	 *
	 * @param string $scope A key of `WPCPM_Settings::scopes()`.
	 * @return string
	 */
	public static function way_back_channel( $scope ) {
		return 'settings-way-back:' . (string) $scope;
	}

	/**
	 * What the last Save's way back left for a scope's tab (`way_back_channel()`): taken once a request, so the row's
	 * warning and its list read the same. `refused` says the stop is a Save's refusal routed there (a failed read, or
	 * the switch's lock held), whose sentence says only why the Save did nothing, not how to finish the way back.
	 *
	 * @param string $scope A key of `WPCPM_Settings::scopes()`.
	 * @return array{lines: string[], stopped: string, refused: bool}
	 */
	private static function way_back_said( $scope ) {
		$said = WPCPM_Flash::take( self::way_back_channel( $scope ) );
		$said = is_array( $said ) ? $said : array();

		return array(
			'lines'   => isset( $said['lines'] ) && is_array( $said['lines'] ) ? array_values( array_filter( $said['lines'], 'is_string' ) ) : array(),
			'stopped' => isset( $said['stopped'] ) && is_string( $said['stopped'] ) ? $said['stopped'] : '',
			'refused' => ! empty( $said['refused'] ),
		);
	}

	/**
	 * Why the last Save's way back stopped before its end, or why a Save finishing a way back owed was refused, while
	 * that way back is still owed: drawn as the record's warning at its box and in a summary of its own at the top of
	 * the tab. '' when it did not stop, or when the way back is finished since (by the command, or another Save), when
	 * the sentence would no longer be so. The switch is asked only when a stop was kept.
	 *
	 * @param string $scope A key of `WPCPM_Settings::scopes()`.
	 * @return string
	 */
	private static function way_back_stop( $scope ) {
		$stopped = self::way_back_said( $scope )['stopped'];

		return '' !== $stopped && self::way_back_owed() ? $stopped : '';
	}

	/**
	 * The name a settings form's refused typing is kept under (`WPCPM_Flash::keep()`): one per scope,
	 * so a tab's refusal comes back on that tab and a tool's on that tool's screen (1.123.58).
	 *
	 * @param string $scope A key of `WPCPM_Settings::scopes()`.
	 * @return string
	 */
	public static function kept_form( $scope ) {
		return 'settings:' . (string) $scope;
	}

	/**
	 * The flash channel a Save's warning about settings kept as stored waits on, keyed by the scope
	 * it saved (the fix wave of 1.123.58): set and taken by that tab, or that tool's Settings section,
	 * alone, so a warning is never printed on a page whose fields it does not name, and a Save of one
	 * scope leaves another's warning waiting.
	 *
	 * @param string $scope A key of `WPCPM_Settings::scopes()`.
	 * @return string
	 */
	public static function kept_channel( $scope ) {
		return 'settings-kept:' . (string) $scope;
	}

	/**
	 * The button on the Connection tab that reads the Airtable lists again: the bases, the statuses and
	 * the stages are kept a day and the tables and the columns fifteen minutes, so a status or a stage
	 * somebody has just added in Airtable could not be chosen until its list was read again, since the
	 * screen no longer takes it typed; and a read that failed is not asked again for five minutes,
	 * which the button asks again at once.
	 *
	 * The nonce first, then the right: the button is drawn only for somebody who may manage the
	 * program, on a screen that already asked.
	 */
	public function handle_refresh_lists() {
		check_admin_referer( self::REFRESH_ACTION );

		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		WPCPM_Settings_Choices::read_again();

		self::flash_outcome( 'lists-read' );

		wp_safe_redirect( self::settings_url( 'connection' ) );
		exit;
	}

	/**
	 * Take a language an Administrator added off the list of every form. No record changes. The nonce first, then the
	 * right, as above; the Public forms card says what came of it.
	 */
	public function handle_language_off() {
		check_admin_referer( self::LANGUAGE_ACTION );

		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		$name = (string) WPCPM_Request::posted_text( WPCPM_Spoken_Languages::FIELD );

		WPCPM_Flash::set( self::LANGUAGE_ACTION, array( WPCPM_Spoken_Languages::remove( $name ), $name ) );
		wp_safe_redirect( WPCPM_Settings_View::card_url( 'public-forms' ) );
		exit;
	}

	/**
	 * Where the Save of a scope goes back to: the card or the tab its form is drawn on, or, for a tool's
	 * settings, the tool's own screen, whose Settings section is the form.
	 *
	 * A tool's scope names no tab: the address's `tab` is read through `sanitize_key()`, which would
	 * take the colon out of `tool:duplicate-finder`, and the screen has no tab for a tool. The scope of a tool
	 * that is not registered or not listed, and so has no page, goes back to this screen.
	 *
	 * @param string $scope A key of `WPCPM_Settings::scopes()`.
	 * @return string
	 */
	private static function return_url( $scope ) {
		$tool = self::tool_of( $scope );

		if ( null !== $tool && $tool->listed() ) {
			return $tool->settings_url();
		}

		if ( WPCPM_Settings_Cards::is_card( $scope ) ) {
			return WPCPM_Settings_View::card_url( $scope );
		}

		return 0 === strpos( (string) $scope, 'tool:' ) ? self::settings_url() : self::settings_url( self::scope_tab( $scope ) );
	}

	/**
	 * The registered tool a scope names.
	 *
	 * @param string $scope A key of `WPCPM_Settings::scopes()`.
	 * @return WPCPM_Tool|null Null for a tab's scope, and for a tool that is not registered.
	 */
	private static function tool_of( $scope ) {
		$scope = (string) $scope;

		if ( 0 !== strpos( $scope, 'tool:' ) || ! class_exists( 'WPCPM_Tools' ) ) {
			return null;
		}

		$tool = WPCPM_Tools::get( substr( $scope, strlen( 'tool:' ) ) );

		return $tool instanceof WPCPM_Tool ? $tool : null;
	}

	/**
	 * Why the last Save left "Currently mentoring" or "Past students" as it was, by the setting, for the card that holds
	 * both. The change would have taken a live track's status out of the first (`WPCPM_Settings::tracks_dropped_by()`),
	 * or put one into the second (`WPCPM_Settings::tracks_ended_by()`); everything else was saved, and each sentence
	 * says so. Read once, as every flash is.
	 *
	 * @return array<string, string> Setting => sentence.
	 */
	public static function status_refusals() {
		$dropped = self::tracks_said( WPCPM_Flash::take( 'settings-refused' ) );
		$ended   = self::tracks_said( WPCPM_Flash::take( 'settings-past-refused' ) );
		$said    = array();

		if ( '' !== $dropped ) {
			$said['student_statuses'] = sprintf(
				self::site_keeps_people()
					/* translators: %s: the tracks, each with its status, separated by semicolons. */
					? __( 'Everything else was saved. "Currently mentoring" was left as it was, because %s: taking a status out while its track is live would stop everybody on the track from counting as current. Take the track off the live site in the Track Builder first, then remove its status here.', 'wpcredits-program-manager' )
					/* translators: %s: the tracks, each with its Airtable status, separated by semicolons. */
					: __( 'Everything else was saved. "Currently mentoring" was left as it was, because %s: taking a status out while its track is live would make the next students sync treat everybody on the track as having left the program. Take the track off the live site in the Track Builder first, then remove its status here.', 'wpcredits-program-manager' ),
				$dropped
			);
		}

		if ( '' !== $ended ) {
			$said['past_statuses'] = sprintf(
				/* translators: %s: the tracks, each with its status, separated by semicolons. */
				__( 'Everything else was saved. "Past students" was left as it was, because %s: no track runs on a past status, so saving the list would have taken the track off the live site, and its students would have lost its form. Take the track off the live site in the Track Builder first, then add its status here. The program\'s four original tracks always run, so their statuses are never past statuses.', 'wpcredits-program-manager' ),
				$ended
			);
		}

		return $said;
	}

	/**
	 * The tracks a refused list of statuses names, each with its status, in one line.
	 *
	 * @param mixed $refused What the Save left: status => track.
	 * @return string '' for none.
	 */
	private static function tracks_said( $refused ) {
		$tracks = array();

		foreach ( is_array( $refused ) ? $refused : array() as $status => $label ) {
			/* translators: 1: a track's name, 2: its status. */
			$tracks[] = sprintf( __( '%1$s runs on "%2$s"', 'wpcredits-program-manager' ), (string) $label, (string) $status );
		}

		return implode( '; ', $tracks );
	}

	/**
	 * What a setting kept as stored says, because it changed elsewhere since the page was drawn.
	 *
	 * @return string
	 */
	public static function changed_elsewhere() {
		return __( 'Changed elsewhere after this page was opened, so the value saved then is shown and yours was not saved. Check it, and save again if yours should win.', 'wpcredits-program-manager' );
	}

	/**
	 * Queue the outcome a notice of this screen says, and the scope it names, always together: every
	 * writer of the `settings` channel queues through here, this screen's handlers alone.
	 *
	 * The scope is set on every outcome, to nothing for an outcome that names none, a refusal or the
	 * lists read again: a scope still queued from a notice that was never drawn would otherwise name
	 * the next save.
	 *
	 * @param string $outcome A key of `settings_messages()`.
	 * @param string $scope   The scope saved: a key of `WPCPM_Settings::scopes()`, or ''.
	 */
	public static function flash_outcome( $outcome, $scope = '' ) {
		WPCPM_Flash::set( 'settings', $outcome );
		WPCPM_Flash::set( 'settings-scope', $scope );
	}

	/**
	 * The words for each outcome the `settings` flash carries: a notice type, then the sentence.
	 *
	 * A save names what it saved, the tab or the tool, because Save on one tab leaves every other
	 * tab as it was, and a bare "Settings saved." would read as though the whole screen had been.
	 * A tab reads "Security settings saved.", a tool "Settings saved for the Student Duplicate Finder tool.". With no scope the sentence names nothing.
	 *
	 * @param string $scope The scope the save posted: a key of `WPCPM_Settings::scopes()`, or ''.
	 * @return array<string, string[]> Outcome => array( notice type, sentence ).
	 */
	public static function settings_messages( $scope = '' ) {
		$scope = (string) $scope;
		$label = self::scope_label( $scope );
		$saved = __( 'Settings saved.', 'wpcredits-program-manager' );

		$except    = __( 'The settings marked below were not saved. Everything else was saved.', 'wpcredits-program-manager' );
		$elsewhere = $except;

		if ( WPCPM_Settings_Cards::is_card( $scope ) ) {
			/* translators: %s: the name of a card of the Settings page, such as Public forms. */
			$saved = sprintf( __( '"%s" is saved. It counts from now on.', 'wpcredits-program-manager' ), $label );
			/* translators: %s: the name of a card of the Settings page, such as Public forms. */
			$except = sprintf( __( 'Some of "%s" was not saved. Correct what is named here and save again. The rest is saved.', 'wpcredits-program-manager' ), $label );
			/* translators: %s: the name of a card of the Settings page, such as Public forms. */
			$elsewhere = sprintf( __( 'Some of "%s" was not saved, because it was changed elsewhere meanwhile. It is named here. The rest is saved.', 'wpcredits-program-manager' ), $label );
		} elseif ( '' !== $label && 0 === strpos( $scope, 'tool:' ) ) {
			/* translators: %s: a tool's name, such as Student Duplicate Finder. */
			$saved = sprintf( __( 'Settings saved for the %s tool.', 'wpcredits-program-manager' ), $label );
		} elseif ( self::RECORD_SCOPE === $scope ) {
			$saved     = __( 'The switch of the students\' and mentors\' record is saved.', 'wpcredits-program-manager' );
			$except    = __( 'Nothing was saved. The box marked below says why.', 'wpcredits-program-manager' );
			$elsewhere = $except;
		} elseif ( '' !== $label ) {
			/* translators: %s: the name of a Settings tab, such as Sponsors. */
			$saved = sprintf( __( '%s settings saved.', 'wpcredits-program-manager' ), $label );
		}

		return array(
			'saved'        => array( 'success', $saved ),
			'saved-except' => array( 'warning', $except ),
			// Nothing to correct: what was typed is good, and somebody else's answer stayed.
			'saved-beside' => array( 'warning', $elsewhere ),
			'moved'        => array( 'error', __( 'Nothing was saved: that page was opened before its settings moved here. Make your change in the card below and press its Save.', 'wpcredits-program-manager' ) ),
			'refused'      => array( 'error', __( 'Nothing was saved: the form asked to save settings this screen does not have. Reload the page and save again.', 'wpcredits-program-manager' ) ),
			'log-cleared'  => array( 'success', __( 'The mail log is empty.', 'wpcredits-program-manager' ) ),
			'lists-read'   => array( 'success', __( 'The lists were read again.', 'wpcredits-program-manager' ) ),
		);
	}

	/**
	 * What a scope is called on screen: its card's name, its tab's, or its tool's.
	 *
	 * @param string $scope A key of `WPCPM_Settings::scopes()`.
	 * @return string The name, or '' for no scope and for a scope with no name on screen.
	 */
	private static function scope_label( $scope ) {
		$names = WPCPM_Settings_Cards::titles() + self::settings_tabs();
		$name  = self::scope_tab( $scope );

		if ( isset( $names[ $name ] ) ) {
			return $names[ $name ];
		}

		$tool = self::tool_of( $scope );

		return null === $tool ? '' : $tool->label();
	}

	/**
	 * The notice a settings save left for the screen it went back to, naming what it saved: this
	 * screen, or a tool's own, whose Settings section saves through the same handler
	 * (`WPCPM_Tool::render_settings()`); or the notice another outcome of this screen left, a
	 * refusal or the lists read again. Read once, as every flash is.
	 */
	public static function render_outcome_notice() {
		$scope = WPCPM_Flash::peek( 'settings-scope' );

		// A card says itself what its Save did, beside its own Save button, and a group what was refused for it.
		if ( is_string( $scope ) && ( WPCPM_Settings_Cards::is_card( $scope ) || isset( self::MOVED_TABS[ $scope ] ) ) ) {
			return;
		}

		$status   = (string) WPCPM_Flash::take( 'settings' );
		$scope    = WPCPM_Flash::take( 'settings-scope' );
		$messages = self::settings_messages( is_string( $scope ) ? $scope : '' );

		if ( isset( $messages[ $status ] ) ) {
			printf(
				'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
				esc_attr( $messages[ $status ][0] ),
				esc_html( $messages[ $status ][1] )
			);
		}
	}

	/**
	 * What is wrong with the whole site, on every tab, as this is the screen the plugin's menu opens: the Administrator
	 * Dashboard has no page, and Airtable is not connected while the site still works from it.
	 *
	 * @param string $tab      The tab shown.
	 * @param array  $settings Current settings.
	 */
	private static function render_standing_notices( $tab, array $settings ) {
		$said = array();

		if ( ! WPCPM_Settings_View::on_dashboard() && class_exists( 'WPCPM_Administrators_Dashboard' ) ) {
			$said[] = esc_html( WPCPM_Administrators_Dashboard::page_missing() );
		}

		if ( ! self::site_keeps_all( $settings ) && ! WPCPM_Settings::is_connected() ) {
			$said[] = esc_html__( 'Airtable is not connected yet.', 'wpcredits-program-manager' ) . ( 'connection' === $tab ? '' : sprintf(
				' <a href="%1$s">%2$s</a>',
				esc_url( self::settings_url( 'connection' ) ),
				esc_html__( 'Add a Personal Access Token', 'wpcredits-program-manager' )
			) );
		}

		foreach ( $said as $words ) {
			echo '<div class="notice notice-warning inline"><p>' . $words . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Each sentence and link is escaped above.
		}
	}

	/**
	 * The settings screen: its notices, the tab bar, and the tab being shown.
	 *
	 * One tab at a time, each tab that saves one form posting its own name, so a save writes that
	 * tab's settings and no other's (`WPCPM_Settings::save()`), and a box another tab draws cannot
	 * be switched off by a form that never drew it.
	 */
	public function render_settings() {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		$settings = WPCPM_Settings::get();
		$tab      = self::current_tab();

		// Titled as the menu titles the page, under the plugin's own entry.
		echo '<div class="wrap wpcpm-wrap">';
		echo '<h1>' . esc_html__( 'Settings', 'wpcredits-program-manager' ) . '</h1>';

		self::render_outcome_notice();
		self::render_standing_notices( $tab, $settings );

		$this->render_tab_bar( $tab );

		if ( self::PROGRAM_TAB === $tab ) {
			$this->render_first_lines( $tab );
			WPCPM_Settings_Cards::render_page( WPCPM_Settings_View::shown() );
		} elseif ( 'mail' === $tab ) {
			// No form around it: each of its controls is a form posting to its own handler, and a
			// form cannot hold another.
			$this->render_mail_card();
		} else {
			$this->render_tab_form( $tab, $settings );
		}

		echo '</div>';
	}

	/**
	 * The Connection tab's button that reads the Airtable lists again, a form of its own after the
	 * tab's, since a form cannot hold another (`handle_refresh_lists()`).
	 */
	private function render_refresh_lists() {
		printf( '<form method="post" action="%s">', esc_url( admin_url( 'admin-post.php' ) ) );
		printf( '<input type="hidden" name="action" value="%s" />', esc_attr( self::REFRESH_ACTION ) );
		wp_nonce_field( self::REFRESH_ACTION );
		printf(
			'<p class="description">%s</p>',
			esc_html__( 'The bases, statuses and stages are read once a day, the tables and columns every fifteen minutes, and all of them again after a Save of this tab.', 'wpcredits-program-manager' )
		);
		submit_button( __( 'Read the lists from Airtable again', 'wpcredits-program-manager' ), 'secondary', 'submit', true, array( 'id' => 'wpcpm-refresh-lists' ) );
		echo '</form>';
	}

	/**
	 * The slugs of the tabs that are one form of sections: every tab of `settings_tabs()` but Mail, which saves nothing,
	 * and the program's settings, which are a form a card. `draw_tab_sections()` draws each of them.
	 *
	 * @return string[] The slugs.
	 */
	private static function tab_section_slugs() {
		return array( 'connection', 'security', 'advanced' );
	}

	/**
	 * Draw one tab's sections, by the tab's slug, from the methods named here so each is called where
	 * it can be found. The first tab of the bar opens with the line that says where the Student
	 * Duplicate Finder keeps its settings (`render_tools_lede()`).
	 *
	 * @param string $tab      A slug of `tab_section_slugs()`.
	 * @param array  $settings Current settings.
	 */
	private function draw_tab_sections( $tab, array $settings ) {
		$this->render_first_lines( $tab );

		switch ( $tab ) {
			case 'connection':
				$this->render_tab_connection( $settings );
				break;
			case 'security':
				$this->render_tab_security( $settings );
				break;
			case 'advanced':
				$this->render_tab_advanced( $settings );
				break;
		}
	}

	/**
	 * What the tab the screen opens on, the first of the bar, says before anything else: where the program's other
	 * settings are, once they are on the Administrator Dashboard, and where the tools keep theirs.
	 *
	 * @param string $tab The tab shown.
	 */
	private function render_first_lines( $tab ) {
		if ( array_key_first( self::bar_tabs( $tab ) ) !== $tab ) {
			return;
		}

		if ( WPCPM_Settings_View::on_dashboard() ) {
			printf(
				'<p class="wpcpm-lede">%1$s <a href="%2$s">%3$s</a>.</p>',
				esc_html__( 'The other settings of the program are on the Administrator Dashboard: public forms, who is emailed, students, mentors, institutions, sponsors, Need help? and the AI Mentor.', 'wpcredits-program-manager' ),
				esc_url( WPCPM_Settings_View::url() ),
				esc_html__( 'Open those settings', 'wpcredits-program-manager' )
			);
		}

		$this->render_tools_lede();
	}

	/**
	 * A tab that saves: its form, its sections and its Save, and after the Connection tab's form the
	 * button that reads the Airtable lists again.
	 *
	 * A tab with no sections to draw, which only a tab added to `settings_tabs()` and to
	 * `WPCPM_Settings::scopes()` without its sections here could be, draws no form and says so: a form
	 * holding nothing but a Save would post the tab's scope with none of its switches, and the save
	 * reads a switch it does not receive as off; and another tab's sections drawn in its place would
	 * post that tab's settings under the wrong scope.
	 *
	 * @param string $tab      A key of `settings_tabs()` whose scope (`tab_scope()`) is one of `WPCPM_Settings::scopes()`.
	 * @param array  $settings Current settings.
	 */
	private function render_tab_form( $tab, array $settings ) {
		if ( ! in_array( $tab, self::tab_section_slugs(), true ) ) {
			printf(
				'<div class="notice notice-error inline"><p>%s</p></div>',
				esc_html__( 'This tab has nothing to show yet, so it has nothing to save.', 'wpcredits-program-manager' )
			);

			return;
		}

		self::open_settings_form( self::tab_scope( $tab ) );
		self::draw_marked( self::tab_scope( $tab ), array( $this, 'draw_tab_sections' ), array( $tab, $settings ) );
		$this->close_settings_form();

		if ( 'advanced' === $tab ) {
			self::open_settings_form( self::RECORD_SCOPE );
			self::draw_marked( self::RECORD_SCOPE, array( $this, 'render_people_record' ), array( $settings ) );
			$this->close_settings_form( __( 'Save this switch', 'wpcredits-program-manager' ) );
		}

		// No list is read from Airtable once the site keeps both records, so there is none to read again.
		if ( 'connection' === $tab && ! self::site_keeps_all( $settings ) ) {
			$this->render_refresh_lists();
		}
	}

	/**
	 * The tab bar, in WordPress's own markup, with the tab shown marked for the eye and for a screen
	 * reader.
	 *
	 * Core's newer bars' markup: a navigation region named for a screen reader, holding plain links,
	 * where the older bars wrapped the links in a heading, which made the seven tabs one heading to
	 * anybody moving through the screen by its headings. The class is the one core styles.
	 *
	 * @param string $current The tab shown: a key of `settings_tabs()`.
	 */
	private function render_tab_bar( $current ) {
		printf( '<nav class="nav-tab-wrapper wp-clearfix" aria-label="%s">', esc_attr__( 'Secondary menu', 'wpcredits-program-manager' ) );

		foreach ( self::bar_tabs( $current ) as $slug => $label ) {
			printf(
				'<a href="%1$s" class="nav-tab%2$s"%3$s>%4$s</a>',
				esc_url( self::settings_url( $slug ) ),
				$slug === $current ? ' nav-tab-active' : '',
				$slug === $current ? ' aria-current="page"' : '',
				esc_html( $label )
			);
		}

		echo '</nav>';
	}

	/**
	 * Open a settings form: the nonce, under its own name, which is also how the save handler tells
	 * that a settings form was posted, and the scope the form posts. Every settings form opens here,
	 * a tab's and the Settings section a tool draws on its own screen (`WPCPM_Tool::render_settings()`),
	 * so what the handler needs from a form is written once.
	 *
	 * A card of the Settings page posts to admin-post.php, since the page it stands on answers no post of its own, and
	 * locks at the first press. Its nonce field has no id: several of them stand on one page.
	 *
	 * @param string $scope A key of `WPCPM_Settings::scopes()`: a card's, a tab's or a tool's.
	 * @param bool   $card  Whether the form is a card's.
	 */
	public static function open_settings_form( $scope, $card = false ) {
		if ( $card ) {
			printf(
				'<form class="wpcpm-settings__fields" method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s"><input type="hidden" name="action" value="%3$s">',
				esc_url( admin_url( 'admin-post.php' ) ),
				esc_attr__( 'Saving', 'wpcredits-program-manager' ),
				esc_attr( self::SETTINGS_NONCE )
			);
			echo WPCPM_UI::nonce( self::SETTINGS_NONCE, self::SETTINGS_NONCE ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::nonce().
		} else {
			echo '<form method="post" action="">';

			// The record's form stands under another, whose nonce field has the id already.
			if ( self::RECORD_SCOPE === $scope ) {
				echo WPCPM_UI::nonce( self::SETTINGS_NONCE, self::SETTINGS_NONCE ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::nonce().
			} else {
				wp_nonce_field( self::SETTINGS_NONCE, self::SETTINGS_NONCE );
			}
		}

		printf(
			'<input type="hidden" name="%1$s" value="%2$s" />',
			esc_attr( self::SETTINGS_TAB_FIELD ),
			esc_attr( $scope )
		);

		// The fingerprint of every value the form is drawn with, so its Save writes only what the
		// person changed (`WPCPM_Settings::save()`, 1.123.58).
		echo WPCPM_Settings::drawn_fields( $scope ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Hidden inputs, every attribute escaped in drawn_fields().
	}

	/**
	 * Draw the sections of a settings form with what its last Save did not write marked on them
	 * (1.123.58): the refused settings, drawn again from what was typed with their sentence at the
	 * field, and the settings kept as stored because they changed elsewhere since the page was drawn,
	 * with theirs, the students' and mentors' record with its own. The summaries go first, inside the
	 * form (`WPCPM_Form_Errors::summary()`), the refusals as an error and the kept settings as a
	 * warning, and the sections after them.
	 *
	 * @param string   $scope     A key of `WPCPM_Settings::scopes()`.
	 * @param callable $draw      Prints the form's sections.
	 * @param array    $draw_args What it is handed.
	 */
	public static function draw_marked( $scope, $draw, array $draw_args = array() ) {
		$kept     = WPCPM_Flash::kept( self::kept_form( $scope ) );
		$changed  = WPCPM_Flash::take( self::kept_channel( $scope ) );
		$changed  = is_array( $changed ) ? array_values( array_filter( $changed, 'is_string' ) ) : array();
		$warnings = array_fill_keys( $changed, self::changed_elsewhere() );

		// The students' and mentors' record is kept as stored for one reason, which has words of its own: its box was
		// drawn before the switch turned it on, and came back unticked.
		if ( isset( $warnings['people_on_site'] ) ) {
			$warnings['people_on_site'] = __( 'The students\' and mentors\' record was turned on after this page was drawn, so it was left on.', 'wpcredits-program-manager' );
		}

		// A way back the last Save ran that stopped before its end, while it is still owed (`way_back_stop()`): why, as
		// the record's warning at its box, and in an error summary of its own whose link leads to that box, headed in
		// the stops' own words. The box is already unticked, so the summary of answers that need a change does not
		// count it; the record was saved off, so it is no setting kept as stored, and the summary of those does not
		// either.
		$stopped = self::way_back_stop( $scope );
		$stop    = '' !== $stopped ? array( 'people_on_site' => $stopped ) : array();

		WPCPM_Settings_Rows::reset_marks();
		WPCPM_Settings_Rows::mark( $kept['problems'], $kept['values'] );
		WPCPM_Settings_Rows::mark( $warnings, array() );

		if ( array() !== $stop ) {
			WPCPM_Settings_Rows::mark( $stop, array() );
		}

		ob_start();
		call_user_func_array( $draw, $draw_args );
		$sections = ob_get_clean();

		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Form_Errors::summary().
		echo WPCPM_Form_Errors::summary( $kept['problems'], WPCPM_Settings_Rows::drawn_labels(), array( 'class' => WPCPM_Form_Errors::ADMIN_CLASS ) );
		echo WPCPM_Form_Errors::summary(
			$stop,
			WPCPM_Settings_Rows::drawn_labels(),
			array(
				'class'   => WPCPM_Form_Errors::ADMIN_CLASS,
				'heading' => __( 'The way back is not finished', 'wpcredits-program-manager' ),
			)
		);
		echo WPCPM_Form_Errors::summary(
			$warnings,
			WPCPM_Settings_Rows::drawn_labels(),
			array(
				// Kept where it is printed, as the error summary is (`WPCPM_Form_Errors::ADMIN_CLASS`).
				'class'   => 'notice notice-warning inline',
				'heading' => sprintf(
					/* translators: %s: how many settings, spelled out under ten, such as Two. */
					_n( '%s setting changed since you opened this page', '%s settings changed since you opened this page', count( $warnings ), 'wpcredits-program-manager' ),
					WPCPM_Form_Errors::count_words( count( $warnings ) )
				),
			)
		);
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The sections escape their own output.
		echo $sections;

		WPCPM_Settings_Rows::reset_marks();
	}

	/**
	 * Close a form of the screen under its Save button.
	 *
	 * @param string $label The button's words, or '' for the tab's own.
	 */
	private function close_settings_form( $label = '' ) {
		// The tab's own button keeps WordPress's id; a second one on the page has none of its own to give.
		submit_button( '' !== $label ? $label : __( 'Save settings', 'wpcredits-program-manager' ), 'primary', 'submit', true, '' !== $label ? array( 'id' => 'wpcpm-save-' . self::RECORD_SCOPE ) : null );
		echo '</form>';
	}

	/**
	 * Open one section of a tab: its heading, its intro, and the table its rows go in.
	 *
	 * @param string $title  The heading.
	 * @param string $intro  One sentence saying what the section is for.
	 * @param string $anchor The section's part of the program manager guide (`section_heading()`).
	 */
	private function open_section( $title, $intro, $anchor ) {
		self::section_heading( $title, $intro, $anchor );
		echo '<table class="form-table" role="presentation"><tbody>';
	}

	/**
	 * Close a section opened by `open_section()`.
	 */
	private function close_section() {
		echo '</tbody></table>';
	}

	/**
	 * A section's heading and its intro: one sentence, then a link to the section's part of the
	 * Administrator guide, where what the sentence leaves out is written down, or the sentence
	 * alone when the site publishes no guide to link (`settings_guide()`) or the guide has no part on
	 * the section (no anchor). The link says
	 * Administrator guide, and to a screen reader which section it opens the guide at, and that it
	 * opens a new tab.
	 *
	 * @param string $title  The heading.
	 * @param string $intro  One sentence saying what the section is for.
	 * @param string $anchor The ID bin/build-docs.php gives the section's heading in
	 *                       docs/sections/31-admin-settings.md: bin/test-settings.php holds each to its
	 *                       section's ID in that part of the built guide. '' for a section the guide
	 *                       has no part on.
	 */
	public static function section_heading( $title, $intro, $anchor ) {
		printf( '<h2>%s</h2>', esc_html( $title ) );

		$guide = self::settings_guide();

		if ( null === $guide || '' === (string) $anchor ) {
			printf( '<p class="description wpcpm-settings__intro">%s</p>', esc_html( $intro ) );

			return;
		}

		printf(
			'<p class="description wpcpm-settings__intro">%1$s <a href="%2$s" target="_blank" rel="noopener noreferrer">%3$s%4$s</a></p>',
			esc_html( $intro ),
			esc_url( $guide['url'] . '#' . $anchor ),
			esc_html( $guide['label'] ),
			WPCPM_Settings_Rows::screen_reader_about( $title, __( '(opens in a new tab)', 'wpcredits-program-manager' ) ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in screen_reader_about().
		);
	}

	/**
	 * The Administrator guide as this site publishes it: the page at `GUIDE_PAGE_PATH`, which holds
	 * the guide bin/build-docs.php builds, with an ID on every heading, so each section's intro opens
	 * the guide at its own part. Until `maybe_move_guide_page()` has run on a site that had the guide at
	 * the old path, the page is not found there and the intros say their sentence alone.
	 *
	 * Not the address the Resources section links the program manager guide at
	 * (`WPCPM_Handbook_Assistant::guides()`): that is the program's handbook page, which has none of
	 * these parts, and changing it would move the Administrator Dashboard's Resources button too.
	 * Published, not merely there, as the dashboards' own pages are: a draft or a trashed page is not
	 * the guide. A site that publishes the guide at another address says which through the
	 * `wpcpm_settings_guide_url` filter.
	 *
	 * Public since 1.123.84 for `WPCPM_Guide_Jobs`, whose help links on the dashboards find the guide the
	 * way the intros do.
	 *
	 * @return array|null The guide's `url`, without a fragment, and its `label`; null when there is no
	 *                    guide to link, and each intro says its sentence alone.
	 */
	public static function settings_guide() {
		$page = self::guide_page();
		$url  = null !== $page && 'publish' === $page->post_status ? (string) get_permalink( $page ) : '';

		/**
		 * Filter the address the settings screen's section intros link the program manager guide at.
		 *
		 * Each intro adds its section's anchor, an ID bin/build-docs.php gives a heading of
		 * docs/sections/31-admin-settings.md, so the address has to hold that guide as built. A
		 * fragment on it is dropped for the section's own.
		 *
		 * @param string       $url  The address of the page published at the path
		 *                           `administrator-guide`, or '' when there is none, which leaves
		 *                           the intros without a link.
		 * @param WP_Post|null $page The page at that path, published or not, or null.
		 */
		$url = preg_replace( '/#.*$/', '', (string) apply_filters( 'wpcpm_settings_guide_url', $url, $page ) );

		if ( '' === $url ) {
			return null;
		}

		return array(
			'url'   => $url,
			'label' => __( 'Administrator guide', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * Whether the site keeps the record of students and mentors (`WPCPM_People::on_site()`).
	 *
	 * @return bool
	 */
	private static function site_keeps_people() {
		return class_exists( 'WPCPM_People' ) && WPCPM_People::on_site();
	}

	/**
	 * Whether the site keeps the record of institutions (`WPCPM_Institutions_Index::on_site()`).
	 *
	 * @return bool
	 */
	private static function site_keeps_institutions() {
		return class_exists( 'WPCPM_Institutions_Index' ) && WPCPM_Institutions_Index::on_site();
	}

	/**
	 * Whether the site keeps both records, so that no list on this screen is read from Airtable
	 * (`WPCPM_Settings_Choices::from_site()`).
	 *
	 * @param array $settings Current settings.
	 * @return bool
	 */
	private static function site_keeps_all( array $settings ) {
		return self::site_keeps_people() && ! empty( $settings['institutions_on_site'] );
	}

	/**
	 * Carry a checkbox setting this page does not draw, as it is stored: a Save reads a box it does not receive as
	 * unticked, so one that is on goes with the form in a hidden field, and one that is off needs nothing.
	 *
	 * @param string $key      The setting.
	 * @param array  $settings Current settings.
	 */
	private static function carry_switch( $key, array $settings ) {
		if ( ! empty( $settings[ $key ] ) ) {
			printf( '<input type="hidden" name="%s" value="1" />', esc_attr( $key ) );
		}
	}

	/**
	 * The Connection tab: how the plugin reaches Airtable, and which table of the base holds what.
	 *
	 * The tutors, feedback and countries tables and the countries name column are drawn here for the
	 * first time: they had no control, and a change to the base meant a change to code.
	 *
	 * @param array $settings Current settings.
	 */
	private function render_tab_connection( array $settings ) {
		// Once the site keeps both records, this section is the one place that names Airtable, and it opens with why it
		// is still here. The base and its tables are then drawn as they are stored, with no control to change them.
		$fixed = self::site_keeps_all( $settings );

		// The Administrator guide describes the site that keeps its own records and has no part on this tab, so its
		// two sections link none then (`section_heading()`).
		$guide_part = $fixed ? '' : 'the-connection-tab';

		$this->open_section(
			$fixed ? __( 'The old connection to Airtable', 'wpcredits-program-manager' ) : __( 'Airtable', 'wpcredits-program-manager' ),
			$fixed
				? __( 'The site works from its own records, and this connection to Airtable stays only until the old base is deleted, so nothing here needs changing.', 'wpcredits-program-manager' )
				: __( 'How the plugin reaches the program\'s Airtable base: the token it reads and writes with, the token that creates columns, and the base.', 'wpcredits-program-manager' ),
			$guide_part
		);

		WPCPM_Settings_Rows::text_row(
			'api_token',
			__( 'Personal Access Token', 'wpcredits-program-manager' ),
			WPCPM_Settings::masked_token(),
			$fixed
				? __( 'Nothing on the site uses this token. Leave blank to keep it, or type remove to take it away.', 'wpcredits-program-manager' )
				: __( 'Stored in the database and never sent to the browser; leave blank to keep the current token.', 'wpcredits-program-manager' ),
			'password'
		);

		WPCPM_Settings_Rows::text_row(
			'schema_token',
			__( 'Schema token', 'wpcredits-program-manager' ),
			WPCPM_Settings::masked_schema_token(),
			$fixed
				? __( 'Nothing uses this token: a track\'s answers are kept on the site, so publishing a track creates no columns.', 'wpcredits-program-manager' )
				: __( 'Optional, and used by the Track Builder alone: the token that creates a track\'s columns when it is published.', 'wpcredits-program-manager' ),
			'password',
			'',
			'',
			$fixed
				? __( 'Leave blank to keep the current one, or type remove to take it away.', 'wpcredits-program-manager' )
				: __( 'It needs the "schema.bases:write" scope and must belong to somebody with the base creator role on the base. Leave blank to keep the current one, or type remove to take it away. Without it, publishing lists the columns for somebody to create by hand.', 'wpcredits-program-manager' )
		);

		$this->render_scopes_row( $fixed );

		WPCPM_Settings_Rows::select_row( 'base_id', __( 'Base ID', 'wpcredits-program-manager' ), $settings['base_id'], $fixed ? array() : WPCPM_Settings_Choices::named_ids( WPCPM_Settings_Choices::bases() ), '', $fixed ? array( 'fixed' => true ) : WPCPM_Settings_Rows::typed( 'id', WPCPM_Settings_Choices::why_empty( 'bases' ) ) );

		$this->close_section();

		$this->open_section(
			__( 'Tables', 'wpcredits-program-manager' ),
			$fixed
				? __( 'The tables of the old base, shown as they are set; nothing here needs changing.', 'wpcredits-program-manager' )
				: __( 'Which table of the base holds each part of the program, by its ID, and which column holds the names of a linked table\'s rows.', 'wpcredits-program-manager' ),
			$guide_part
		);

		// Each table is chosen from the base's own, its ID beside its name, and each name column from
		// its own table's columns: the values posted are the IDs and names that were typed here before.
		$tables = $fixed ? array() : WPCPM_Settings_Choices::named_ids( WPCPM_Settings_Choices::tables() );
		$by_id  = $fixed ? array( 'fixed' => true ) : WPCPM_Settings_Rows::typed( 'id', WPCPM_Settings_Choices::why_empty( 'tables' ) );

		// What each table is used for is said while it is used: once the site keeps both records none is.
		$help = static function ( $before ) use ( $fixed ) {
			return $fixed ? '' : $before;
		};

		WPCPM_Settings_Rows::select_row( 'mentors_table', __( 'Mentors table', 'wpcredits-program-manager' ), $settings['mentors_table'], $tables, '', $by_id );

		// Only the mentors sync picks mentors by a status of the base. Once the site keeps the record a mentor is active or
		// inactive on their own record, so the row is not drawn, and a Save that does not post it keeps it as stored.
		if ( ! self::site_keeps_people() ) {
			WPCPM_Settings_Rows::select_row( 'mentor_status', __( 'Mentor status to sync', 'wpcredits-program-manager' ), $settings['mentor_status'], WPCPM_Settings_Choices::mentor_statuses( $settings ), __( 'Only mentors holding this Airtable status get an account.', 'wpcredits-program-manager' ), WPCPM_Settings_Rows::typed( 'status', WPCPM_Settings_Choices::why_empty( 'mentor_statuses', $settings ) ) );
		}

		WPCPM_Settings_Rows::select_row( 'reports_table', __( 'Students Reports table', 'wpcredits-program-manager' ), $settings['reports_table'], $tables, $help( __( 'Holds the internship dates, links and contribution team shown on the mentor page.', 'wpcredits-program-manager' ) ), $by_id );
		WPCPM_Settings_Rows::select_row( 'students_table', __( 'Students table', 'wpcredits-program-manager' ), $settings['students_table'], $tables, $help( __( 'The students and mentors syncs read it, and an institution\'s student edits are written to it.', 'wpcredits-program-manager' ) ), $by_id );
		WPCPM_Settings_Rows::select_row( 'institutions_table', __( 'Institutions table', 'wpcredits-program-manager' ), $settings['institutions_table'], $tables, '', $by_id );
		WPCPM_Settings_Rows::select_row(
			'institutions_name_field',
			__( 'Institutions name column', 'wpcredits-program-manager' ),
			$settings['institutions_name_field'],
			$fixed ? array() : self::name_columns( $settings['institutions_table'] ),
			$help( __( 'The institutions sync reads each institution\'s name from it; the mentors sync uses it only when the token lacks <code>schema.bases:read</code>.', 'wpcredits-program-manager' ) ),
			$fixed ? array( 'fixed' => true ) : WPCPM_Settings_Rows::typed( 'column', WPCPM_Settings_Choices::why_empty( 'columns', $settings['institutions_table'] ) )
		);
		WPCPM_Settings_Rows::select_row( 'teams_table', __( 'Contribution areas table', 'wpcredits-program-manager' ), $settings['teams_table'], $tables, '', $by_id );
		WPCPM_Settings_Rows::select_row( 'teams_name_field', __( 'Contribution areas name column', 'wpcredits-program-manager' ), $settings['teams_name_field'], $fixed ? array() : WPCPM_Settings_Choices::columns( $settings['teams_table'] ), '', $fixed ? array( 'fixed' => true ) : WPCPM_Settings_Rows::typed( 'column', WPCPM_Settings_Choices::why_empty( 'columns', $settings['teams_table'] ) ) );
		WPCPM_Settings_Rows::select_row( 'tutors_table', __( 'Tutors table', 'wpcredits-program-manager' ), $settings['tutors_table'], $tables, $help( __( 'Read only by the seed command, which copies each school\'s tutors to this site; schools keep their tutors here.', 'wpcredits-program-manager' ) ), $by_id );
		WPCPM_Settings_Rows::select_row( 'feedback_table', __( 'Feedback table', 'wpcredits-program-manager' ), $settings['feedback_table'], $tables, $help( __( 'Where the students\' survey answers are written: one row per student, with a column per question.', 'wpcredits-program-manager' ) ), $by_id );
		WPCPM_Settings_Rows::select_row( 'countries_table', __( 'Countries table', 'wpcredits-program-manager' ), $settings['countries_table'], $tables, $help( __( 'Read for the name of each institution\'s country, and for its contact until any area is set under Areas of responsibility.', 'wpcredits-program-manager' ) ), $by_id );
		WPCPM_Settings_Rows::select_row( 'countries_name_field', __( 'Countries name column', 'wpcredits-program-manager' ), $settings['countries_name_field'], $fixed ? array() : self::name_columns( $settings['countries_table'] ), __( 'The column of the Countries table that holds each country\'s name.', 'wpcredits-program-manager' ), $fixed ? array( 'fixed' => true ) : WPCPM_Settings_Rows::typed( 'column', WPCPM_Settings_Choices::why_empty( 'columns', $settings['countries_table'] ) ) );

		$this->close_section();
	}

	/**
	 * The choices of a name column whose table is chosen from the base's list, which stores the
	 * table's ID: None first, which saves the setting blank, then the table's columns. A blank is read
	 * as a column of the reader's own, the institutions sync's Name and the countries' Name, and the
	 * mentors sync, which reads the Institutions table's names too, reads the table's primary column,
	 * which it knows by the table's ID.
	 *
	 * A table stored by its name, as a typed one could be before the tables were chosen from a list,
	 * has no primary column the mentors sync can find: it asks for the name column itself, and a
	 * blank one would ask Airtable for a column with no name. So such a table's name column is the
	 * text input it was, as it is when no columns can be read, where a blank is typed as it always was.
	 *
	 * @param string $table The table setting's value: the table's ID or its name.
	 * @return array<string, string> The value it saves => what the option says; none, for the text
	 *                               input, when the table is not stored by one of the base's table IDs
	 *                               or its columns cannot be read.
	 */
	private static function name_columns( $table ) {
		$columns = WPCPM_Settings_Choices::columns( $table );

		if ( array() === $columns || ! isset( WPCPM_Settings_Choices::tables()[ (string) $table ] ) ) {
			return array();
		}

		return array( '' => __( 'None (the built-in column)', 'wpcredits-program-manager' ) ) + $columns;
	}

	/**
	 * The first line of the tab the screen opens on: where the Student Duplicate Finder keeps its settings, with a link,
	 * for an Administrator who looks for them here.
	 *
	 * Nothing once the site keeps the students' and mentors' record, when the finder has no screen in the menu
	 * (`WPCPM_Duplicate_Finder::listed()`), or where a site's `wpcpm_tools` filter took it away.
	 */
	private function render_tools_lede() {
		$tool = self::site_keeps_people() ? null : self::tool_of( 'tool:' . self::TOOL_WITH_SETTINGS );

		if ( null === $tool ) {
			return;
		}

		printf(
			'<p class="wpcpm-lede">%s</p>',
			sprintf(
				/* translators: %s: Student Duplicate Finder, the tool's name as a link to the Settings section of its screen. */
				esc_html__( 'The %s keeps its settings on its own screen, under WPCredits Program > Tools.', 'wpcredits-program-manager' ),
				sprintf( '<a href="%1$s">%2$s</a>', esc_url( $tool->settings_url() . '#settings' ), esc_html( $tool->label() ) )
			)
		);
	}

	/**
	 * The Security tab: its two sections, one form and one Save, so the second factor's roles and
	 * Claude's access are saved together as the one scope they are (`WPCPM_Settings::scopes()`).
	 *
	 * @param array $settings Current settings.
	 */
	private function render_tab_security( array $settings ) {
		$this->render_two_factor_settings();
		$this->render_mcp_settings( $settings );
	}

	/**
	 * The Security tab's first section: which roles must present a second factor, and how far along
	 * each one is.
	 *
	 * Rendered even when the Two Factor plugin is not installed, because a policy that silently
	 * does nothing is worse than one that says why: the row then names the plugin before its boxes.
	 *
	 * The list posts as checkboxes with an empty hidden field in front of them, so that clearing
	 * every box still sends the key. Without it an all-unticked save would look like "the form
	 * did not render this" and `WPCPM_Settings::save()` would leave the old policy in place,
	 * which is the one shape a security setting must not have.
	 */
	private function render_two_factor_settings() {
		$status   = WPCPM_Two_Factor::status();
		$required = WPCPM_Two_Factor::required_roles();

		$this->open_section(
			__( 'Two-factor authentication', 'wpcredits-program-manager' ),
			__( 'Which roles must give a code as well as their password when they sign in.', 'wpcredits-program-manager' ),
			'the-security-tab'
		);

		$roles_label = __( 'Roles that must use it', 'wpcredits-program-manager' );

		echo '<tr><th scope="row">' . esc_html( $roles_label ) . '</th><td>';

		// Before the boxes, which it points at: the policy below does nothing until the plugin is on.
		if ( ! $status['available'] ) {
			printf(
				'<p class="description">%s</p>',
				esc_html__( 'Nobody is asked for a second factor, because the Two Factor plugin is not active on this site.', 'wpcredits-program-manager' )
			);
		}

		// Always sent, so that unticking every box clears the policy rather than being read as
		// a form that did not render the field. Empty values are dropped by the sanitizer.
		echo '<input type="hidden" name="two_factor_roles[]" value="" />';

		// Administrator first and by name, because it is the role this matters most for and the
		// one WordPress owns rather than this plugin, under the one name every screen gives the
		// people who manage the program.
		$choices = array( WPCPM_Roles::ROLE_ADMIN => __( 'Administrators', 'wpcredits-program-manager' ) );

		foreach ( WPCPM_Roles::custom_roles() as $slug => $role ) {
			$choices[ $slug ] = $role['label'];
		}

		foreach ( $choices as $slug => $label ) {
			printf(
				'<label><input type="checkbox" name="two_factor_roles[]" value="%1$s"%2$s> %3$s</label><br>',
				esc_attr( $slug ),
				in_array( $slug, $required, true ) ? ' checked' : '',
				esc_html( $label )
			);
		}

		// One sentence under the boxes, true of the site as it is: what a ticked role is asked while
		// the plugin is active, and what turning it on does while it is not.
		printf(
			'<p class="description">%s</p>',
			$status['available']
				? esc_html__( 'An account in a ticked role is asked for a code as well as its password from its next sign-in, with nothing to set up first: the code is emailed.', 'wpcredits-program-manager' )
				: esc_html__( 'Install and activate the Two Factor plugin, and the roles ticked here are asked for a code as well as a password at their next sign-in.', 'wpcredits-program-manager' )
		);

		$students = __( 'Students are left off by default: a student account holds that student\'s own work, there are hundreds of them, and there is nobody to unlock the ones who change phone. They can still turn it on for themselves.', 'wpcredits-program-manager' );

		WPCPM_Settings_Rows::close_row(
			$roles_label,
			$status['available']
				? array( __( 'Each person can then set up an authenticator app on their own profile screen, which is quicker and does not depend on their email. Untick everything to ask nobody.', 'wpcredits-program-manager' ), $students )
				: $students
		);

		if ( $status['available'] && ! empty( $status['roles'] ) ) {
			$standing = __( 'Where it stands', 'wpcredits-program-manager' );

			echo '<tr><th scope="row">' . esc_html( $standing ) . '</th><td>';

			foreach ( $status['roles'] as $row ) {
				printf(
					'<p>%s</p>',
					esc_html(
						sprintf(
							/* translators: 1: role name, 2: accounts covered, 3: accounts in the role, 4: accounts using an app. */
							__( '%1$s: %2$d of %3$d covered, %4$d using an authenticator app.', 'wpcredits-program-manager' ),
							$row['label'],
							$row['covered'],
							$row['total'],
							$row['app']
						)
					)
				);
			}

			printf(
				'<p class="description">%s</p>',
				esc_html__( 'Counted now, on this screen; an account that is covered but has no app is using emailed codes.', 'wpcredits-program-manager' )
			);

			WPCPM_Settings_Rows::close_row( $standing );
		}

		$this->close_section();
	}

	/**
	 * The Security tab's second section: whether Claude may ask the site questions through the MCP
	 * Adapter plugin, which Administrators may, how many questions each may ask (and how many of them may
	 * look people up), and how long the log of them is kept (design of 24 October 2026, decision 5).
	 *
	 * The tab saves every field of it, so the switch is changed one way at a time: a tab opened before a
	 * change made another way and saved afterward writes the old value back. The list posts an empty
	 * value ahead of its boxes, as the roles above do, so that unticking every account empties the list
	 * instead of looking like a form that never drew it, which would leave the old list in place, the one
	 * shape a list of who may connect must not have.
	 *
	 * The log's latest rows are drawn after this section's rows, inside the same form
	 * (`render_mcp_log()`).
	 *
	 * @param array $settings Current settings.
	 */
	private function render_mcp_settings( array $settings ) {
		$this->open_section(
			__( 'Claude access (MCP)', 'wpcredits-program-manager' ),
			__( 'Lets the Administrators ticked below ask Claude questions that the site answers from its own records, read-only, through the MCP Adapter plugin.', 'wpcredits-program-manager' ),
			'the-security-tab'
		);

		// The box, and under it what the site knows of the adapter, which is where nothing connects
		// whatever the box says: the adapter is another plugin, installed by somebody else's yes, and an
		// adapter older than the floor the door was written against registers nothing here.
		$turn_on = __( 'Turn it on', 'wpcredits-program-manager' );

		if ( ! defined( 'WP_MCP_VERSION' ) ) {
			$adapter_line = __( 'The MCP Adapter plugin is not active, so nothing can connect whatever this says.', 'wpcredits-program-manager' );
		} elseif ( ! WPCPM_Abilities::adapter_ready() ) {
			$adapter_line = sprintf(
				/* translators: %1$s: the MCP Adapter plugin's version. */
				__( 'MCP Adapter %1$s is active, but Claude access needs 0.7.1 or later, so nothing can connect.', 'wpcredits-program-manager' ),
				(string) constant( 'WP_MCP_VERSION' )
			);
		} else {
			$adapter_line = sprintf(
				/* translators: 1: the MCP Adapter plugin's version, 2: the address Claude connects at. */
				__( 'MCP Adapter %1$s is active, and Claude connects at %2$s.', 'wpcredits-program-manager' ),
				(string) constant( 'WP_MCP_VERSION' ),
				rest_url( WPCPM_MCP::ROUTE_NAMESPACE . '/' . WPCPM_MCP::ROUTE )
			);
		}

		printf(
			'<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="mcp_enabled" value="1"%2$s> %3$s</label><p class="description">%4$s</p>',
			esc_html( $turn_on ),
			checked( ! empty( $settings['mcp_enabled'] ), true, false ),
			esc_html__( 'Let Claude read the program\'s figures', 'wpcredits-program-manager' ),
			esc_html( $adapter_line )
		);
		WPCPM_Settings_Rows::close_row( $turn_on );

		// A box for each account that holds the program's capability, by its ID. An ID saved for an
		// account that is not drawn here, one deleted or no longer an Administrator, is not carried:
		// the next Save takes it off the list, which is the safe way for a list of who may connect to
		// lose an entry.
		$who     = __( 'Who may connect', 'wpcredits-program-manager' );
		$on_list = WPCPM_Settings::user_ids( isset( $settings['mcp_users'] ) ? $settings['mcp_users'] : array() );

		echo '<tr><th scope="row">' . esc_html( $who ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html( $who ) . '</legend>';
		echo '<input type="hidden" name="mcp_users[]" value="" />';

		foreach ( self::accounts_that_manage() as $user ) {
			$login = (string) $user->user_login;
			$name  = trim( (string) $user->display_name );

			// An account with no name of its own, or whose name is its login, as WordPress names a new
			// one, is its login once rather than "admin (admin)".
			$label = '' === $name || $login === $name ? $login : sprintf(
				/* translators: 1: an account's display name, 2: its login. */
				__( '%1$s (%2$s)', 'wpcredits-program-manager' ),
				$name,
				$login
			);

			printf(
				'<label><input type="checkbox" name="mcp_users[]" value="%1$d"%2$s> %3$s</label><br>',
				(int) $user->ID,
				checked( in_array( (int) $user->ID, $on_list, true ), true, false ),
				esc_html( $label )
			);
		}

		echo '</fieldset>';
		printf(
			'<p class="description">%s</p>',
			esc_html__( 'Each person creates their own application password on their profile, with a name that begins with Claude, for example "Claude laptop".', 'wpcredits-program-manager' )
		);
		WPCPM_Settings_Rows::close_row( $who, __( 'A password with any other name does not open this address, and a password named this way opens nothing else.', 'wpcredits-program-manager' ) );

		// Three ceilings in one row: the first two are one limit asked two ways, and the third, over the
		// answers that look people up, is counted on top of them.
		$limits = __( 'Limits', 'wpcredits-program-manager' );

		echo '<tr><th scope="row">' . esc_html( $limits ) . '</th><td>';

		foreach ( array(
			'mcp_calls_per_hour'  => array( __( 'Answers an hour, per person', 'wpcredits-program-manager' ), 1, 1000, '' ),
			'mcp_calls_per_day'   => array( __( 'Answers a day, per person', 'wpcredits-program-manager' ), 1, 10000, '' ),
			'mcp_people_per_hour' => array( __( 'Lookups of people an hour, per person', 'wpcredits-program-manager' ), 1, 200, __( 'Counts only the questions about a student, a mentor or the mentor applications, on top of the two limits above.', 'wpcredits-program-manager' ) ),
		) as $setting => $field ) {
			printf(
				'<p><label for="wpcpm-%1$s">%2$s</label> <input type="number" id="wpcpm-%1$s" name="%1$s" value="%3$d" min="%4$d" max="%5$d" step="1" class="small-text" /></p>',
				esc_attr( $setting ),
				esc_html( $field[0] ),
				(int) $settings[ $setting ],
				(int) $field[1],
				(int) $field[2]
			);

			if ( '' !== $field[3] ) {
				printf( '<p class="description">%s</p>', esc_html( $field[3] ) );
			}
		}

		WPCPM_Settings_Rows::close_row( $limits );

		$keep = __( 'Keep the log for', 'wpcredits-program-manager' );

		printf(
			'<tr><th scope="row"><label for="wpcpm-mcp_log_days">%1$s</label></th><td><input type="number" id="wpcpm-mcp_log_days" name="mcp_log_days" value="%2$d" min="7" max="365" step="1" class="small-text" /> %3$s<p class="description">%4$s</p>',
			esc_html( $keep ),
			(int) $settings['mcp_log_days'],
			esc_html__( 'days', 'wpcredits-program-manager' ),
			esc_html__( 'Every answer and every refusal of a signed-in account is logged and kept for this many days.', 'wpcredits-program-manager' )
		);
		WPCPM_Settings_Rows::close_row( $keep );

		$this->close_section();
		$this->render_mcp_log();
	}

	/**
	 * The Security tab's Latest calls: the newest rows of Claude access's log, ending the section.
	 *
	 * A heading under the section's, not a section of its own: it saves nothing, and the tab's two
	 * sections stay two. The table is read-only and is drawn inside the tab's form, ahead of Save, so it
	 * sits in a box no taller than a screen that scrolls inside itself, sideways as well on a narrow one,
	 * and Save stays within reach. The box is a tab stop and a region named by the heading, as the
	 * Administrator Dashboard's tables are.
	 *
	 * Every cell is plain text and escaped: the password's name was typed by a person. All cells are
	 * data cells, since the first of a row is a time, not a name for the row.
	 */
	private function render_mcp_log() {
		$calls = WPCPM_Institution_Audit::mcp_entries( self::MCP_LOG_ROWS );
		$title = 'wpcpm-mcp-log';

		printf( '<h3 id="%1$s">%2$s</h3>', esc_attr( $title ), esc_html__( 'Latest calls', 'wpcredits-program-manager' ) );

		if ( empty( $calls ) ) {
			echo '<p>' . esc_html__( 'Nothing has been asked yet.', 'wpcredits-program-manager' ) . '</p>';
		} else {
			$labels = array();

			foreach ( WPCPM_Abilities::definitions() as $name => $definition ) {
				$labels[ $name ] = (string) $definition['label'];
			}

			// The parts' script fades the edge while there is more to the right.
			WPCPM_UI::enqueue_script();
			printf( '<div class="wpcpm-settings__scroll" tabindex="0" role="region" aria-labelledby="%s"><table class="widefat striped"><thead><tr>', esc_attr( $title ) );

			foreach ( array(
				__( 'When', 'wpcredits-program-manager' ),
				__( 'Who', 'wpcredits-program-manager' ),
				__( 'Password', 'wpcredits-program-manager' ),
				__( 'Asked', 'wpcredits-program-manager' ),
				__( 'Outcome', 'wpcredits-program-manager' ),
				__( 'Rows', 'wpcredits-program-manager' ),
				__( 'Time taken', 'wpcredits-program-manager' ),
			) as $column ) {
				printf( '<th scope="col">%s</th>', esc_html( $column ) );
			}

			echo '</tr></thead><tbody>';

			foreach ( $calls as $call ) {
				$data    = isset( $call['data'] ) && is_array( $call['data'] ) ? $call['data'] : array();
				$user    = get_userdata( (int) $call['actor'] );
				$name    = $user ? trim( (string) $user->display_name ) : '';
				$outcome = isset( $data['outcome'] ) ? (string) $data['outcome'] : '';
				$reason  = isset( $data['reason'] ) ? (string) $data['reason'] : '';

				printf(
					'<tr><td>%1$s</td><td>%2$s</td><td>%3$s</td><td>%4$s</td><td>%5$s</td><td>%6$s</td><td>%7$s</td></tr>',
					esc_html( WPCPM_Dates::moment( $call['time'] ) ),
					esc_html( $user ? ( '' !== $name ? $name : (string) $user->user_login ) : __( 'A removed account', 'wpcredits-program-manager' ) ),
					esc_html( isset( $data['password'] ) ? (string) $data['password'] : '' ),
					esc_html( self::mcp_asked( $data, $labels ) ),
					// A refusal says on which ground; an answer and a failure are one word.
					esc_html( 'refused' === $outcome && '' !== $reason ? $outcome . ': ' . $reason : $outcome ),
					esc_html( number_format_i18n( isset( $data['rows'] ) ? (int) $data['rows'] : 0 ) ),
					esc_html(
						sprintf(
							/* translators: %s: a number of milliseconds. */
							__( '%s ms', 'wpcredits-program-manager' ),
							number_format_i18n( isset( $data['ms'] ) ? (int) $data['ms'] : 0 )
						)
					)
				);
			}

			echo '</tbody></table></div>';
		}

		printf( '<p class="description">%s</p>', esc_html__( 'See more with wp wpcredits mcp_log.', 'wpcredits-program-manager' ) );
	}

	/**
	 * What a logged call asked, in the words of the Latest calls' Asked column.
	 *
	 * The ability's label when the ability is still defined; else "Refused: another address" for a call the
	 * password fence turned away; else "Refused at the door" for any other call with no ability, which is a
	 * refusal before an ability was named; else the stored name itself, for an ability a later version of the
	 * plugin no longer defines.
	 *
	 * @param array    $data   The call's facts.
	 * @param string[] $labels Ability name => label.
	 * @return string Plain text, not escaped.
	 */
	private static function mcp_asked( array $data, array $labels ) {
		$ability = isset( $data['ability'] ) ? (string) $data['ability'] : '';

		if ( isset( $labels[ $ability ] ) ) {
			return $labels[ $ability ];
		}

		if ( isset( $data['reason'] ) && 'fenced' === $data['reason'] ) {
			return __( 'Refused: another address', 'wpcredits-program-manager' );
		}

		return '' === $ability ? __( 'Refused at the door', 'wpcredits-program-manager' ) : $ability;
	}

	/**
	 * The accounts the Security tab offers to let connect: every one that holds the management
	 * capability, by display name. Claude access compares a name it is given with theirs
	 * (`WPCPM_Ability_Answers::assigned()`).
	 *
	 * The query narrows by capability, and `user_can()` then decides per account, as
	 * `WPCPM_Institutions::managers()` does, so a capability another plugin took from a role or gave to
	 * one account is answered by the same test the screens use. Not that method: it leaves out an account
	 * with no address, and the list of who may connect is not a list of who can be written to.
	 *
	 * @return WP_User[]
	 */
	public static function accounts_that_manage() {
		$users    = get_users(
			array(
				'capability' => WPCPM_Roles::CAP_MANAGE,
				'orderby'    => 'display_name',
				'order'      => 'ASC',
				'number'     => -1,
			)
		);
		$accounts = array();

		foreach ( (array) $users as $user ) {
			if ( $user instanceof WP_User && user_can( $user, WPCPM_Roles::CAP_MANAGE ) ) {
				$accounts[] = $user;
			}
		}

		return $accounts;
	}

	/**
	 * The Mail tab: what is waiting to be sent, where the emails' wording is, and what has gone out.
	 *
	 * No Save: nothing here is a setting. The words and the log are the Emails pages' (`WPCPM_Emails_View`).
	 */
	private function render_mail_card() {
		self::section_heading(
			__( 'Invitations', 'wpcredits-program-manager' ),
			__( 'Open the email texts to read or change what an invitation says, and to send yourself a test of it.', 'wpcredits-program-manager' ),
			'the-mail-tab'
		);

		$queued = WPCPM_Mail::queued();

		if ( $queued ) {
			printf(
				'<p class="description">%s</p>',
				esc_html(
					sprintf(
						/* translators: %s: number of invitations. */
						_n(
							'%s invitation is waiting to be sent. They go out a few at a time in the background.',
							'%s invitations are waiting to be sent. They go out a few at a time in the background.',
							$queued,
							'wpcredits-program-manager'
						),
						number_format_i18n( $queued )
					)
				)
			);
		}

		printf(
			'<p><a class="button" href="%1$s">%2$s</a></p>',
			esc_url( WPCPM_Emails_View::url() ),
			esc_html__( 'Open the email texts', 'wpcredits-program-manager' )
		);

		$this->render_mail_log();
	}

	/**
	 * The Mail tab's second section: the way to the email log, with how many of its emails failed, when any did.
	 */
	private function render_mail_log() {
		self::section_heading(
			__( 'Recent mail', 'wpcredits-program-manager' ),
			__( 'Every email the site sends is kept for 30 days in the email log, where you can search and filter it.', 'wpcredits-program-manager' ),
			'the-mail-tab'
		);

		$failed = WPCPM_Mail_Log::failures_since( gmdate( 'Y-m-d H:i:s', time() - WPCPM_Mail_Log::KEEP_DAYS * DAY_IN_SECONDS ) );

		if ( $failed ) {
			printf(
				'<p class="wpcpm-warning">%1$s <a href="%2$s">%3$s</a></p>',
				esc_html(
					sprintf(
						/* translators: %s: number of failures. */
						_n( '%s email failed in the last 30 days.', '%s emails failed in the last 30 days.', $failed, 'wpcredits-program-manager' ),
						number_format_i18n( $failed )
					)
				),
				esc_url( WPCPM_Email_Log_View::address( array( 'status' => WPCPM_Mail_Log::STATUS_FAILED ) ) ),
				esc_html__( 'Show the failed emails', 'wpcredits-program-manager' )
			);
		}

		printf( '<p><a class="button" href="%1$s">%2$s</a></p>', esc_url( WPCPM_Email_Log_View::address() ), esc_html__( 'Open the email log', 'wpcredits-program-manager' ) );
	}

	/**
	 * The scopes the token needs, and what each one is for, in the row's Details fold under its one
	 * sentence.
	 *
	 * Spelled out on the connection screen rather than only in the readme: a token
	 * created with read access alone looks perfectly configured here, and the first
	 * sign of the missing write scope would otherwise be a 403 halfway through
	 * promoting a mentor.
	 *
	 * Once the site keeps both records nothing uses the token, so the fold says that each scope is asked for only by a
	 * way back.
	 *
	 * @param bool $fixed Whether the site keeps both records (`site_keeps_all()`).
	 */
	private function render_scopes_row( $fixed ) {
		$scopes = $fixed ? array(
			array(
				'scope'    => 'data.records:read',
				'required' => __( 'Used only to go back', 'wpcredits-program-manager' ),
				'note'     => __( 'Reading the records of the old base, if the site were ever set to work from it again.', 'wpcredits-program-manager' ),
			),
			array(
				'scope'    => 'schema.bases:read',
				'required' => __( 'Used only to go back', 'wpcredits-program-manager' ),
				'note'     => __( 'Reading the names of its tables and columns, in the same case.', 'wpcredits-program-manager' ),
			),
			array(
				'scope'    => 'data.records:write',
				'required' => __( 'Used only to go back', 'wpcredits-program-manager' ),
				'note'     => __( 'Writing to its records, in the same case.', 'wpcredits-program-manager' ),
			),
		) : array(
			array(
				'scope'    => 'data.records:read',
				'required' => __( 'Required', 'wpcredits-program-manager' ),
				'note'     => __( 'Reading mentors, students and tutors.', 'wpcredits-program-manager' ),
			),
			array(
				'scope'    => 'data.records:write',
				'required' => __( 'Required for anything the site writes to Airtable', 'wpcredits-program-manager' ),
				'note'     => __( 'Everything the site writes to Airtable needs it, student registrations among them. Making a mentor of somebody the Mentor Status Checker found in Airtable: without it a check still reads the profiles, but nobody\'s status changes there. It also writes the Mentors row a mentor made from an application gets, a new row or the Status of the row that already holds the person: without it that mentor is made and invited all the same, and Airtable\'s refusal waits on the application. The launch\'s check row, which WP-CLI writes and deletes, needs it too.', 'wpcredits-program-manager' ),
			),
			array(
				'scope'    => 'schema.bases:read',
				'required' => __( 'Required for student registrations, optional otherwise', 'wpcredits-program-manager' ),
				'note'     => __( 'Student registrations are written to Airtable only with it: without it they wait on this site. Listing the bases, tables, columns, statuses and stages Settings offers, and reading each column\'s description from Airtable. Without it each of those settings is typed, and the built-in descriptions are shown instead. It also lets the Mentors row a mentor made from an application gets carry the applicant\'s answers: without it the row holds the name, profile, email and Status alone, and the site never updates it later.', 'wpcredits-program-manager' ),
			),
		);

		$label = __( 'Token scopes', 'wpcredits-program-manager' );

		printf( '<tr><th scope="row">%s</th><td>', esc_html( $label ) );
		printf(
			'<p class="description">%s</p>',
			esc_html(
				sprintf(
					/* translators: %s: the word the fold under the sentence shows, Details, which holds the list of scopes. */
					$fixed ? __( 'What the token is allowed to do is set on the token itself at airtable.com/create/tokens, and is listed under %s.', 'wpcredits-program-manager' ) : __( 'Set the scopes listed under %s on the token itself at airtable.com/create/tokens, and give it access to the WPCredits base.', 'wpcredits-program-manager' ),
					WPCPM_Settings_Rows::details_word()
				)
			)
		);

		WPCPM_Settings_Rows::open_details( $label );

		echo '<ul class="wpcpm-scopes">';

		foreach ( $scopes as $scope ) {
			printf(
				'<li><code>%1$s</code> <strong>%2$s</strong><br /><span class="description">%3$s</span></li>',
				esc_html( $scope['scope'] ),
				esc_html( $scope['required'] ),
				esc_html( $scope['note'] )
			);
		}

		echo '</ul>';
		printf(
			'<p>%s</p>',
			esc_html__( 'Scopes cannot be checked from here without writing to the base, so this list is the reference.', 'wpcredits-program-manager' )
		);
		WPCPM_Settings_Rows::close_details();
		WPCPM_Settings_Rows::close_row( $label );
	}

	/**
	 * What the record's row says of the way back: that one was cut short and how to finish it (a Save with the box
	 * unticked, or the setting's command), the record on or off, since one killed before its setting's write leaves it
	 * on; nothing while the last Save's stop proper is drawn at the row, which says how to finish it (a Save's refusal
	 * drawn there says only why it did nothing, so the line follows it). While the record is off,
	 * else, that the setting was turned off outside the switch and how to finish the way back it is owed; else, after a
	 * completed one, when the record went back to Airtable and how many accounts it kept, read from the newest sitting
	 * it set aside, in the move card's UTC form. '' when there is nothing to say, or where the switch or that card is
	 * not loaded.
	 *
	 * @param bool $on      Whether the record is on.
	 * @param bool $stopped Whether the last Save's stop proper is drawn at the row (`way_back_stop()`), whose sentence
	 *                      says how to finish the way back; false for a Save's refusal routed there.
	 * @return string
	 */
	private static function way_back_line( $on, $stopped = false ) {
		if ( ! class_exists( 'WPCPM_People_Switch' ) ) {
			return '';
		}

		if ( WPCPM_People_Switch::cut_short() ) {
			return $stopped ? '' : __( 'A way back was cut short. Save with the box unticked, or run wp wpcredits setting set people_on_site off, to finish it.', 'wpcredits-program-manager' );
		}

		if ( $on ) {
			return '';
		}

		if ( WPCPM_People_Switch::turned_off_outside() ) {
			return __( 'The setting was turned off outside the switch, so the way back is not finished. Save with the box unticked, or run wp wpcredits setting set people_on_site off, to finish it.', 'wpcredits-program-manager' );
		}

		$earlier = WPCPM_People_Switch::earlier();
		$newest  = array() === $earlier ? array() : end( $earlier );
		$at      = isset( $newest['back']['at'] ) ? (int) $newest['back']['at'] : 0;
		$kept    = isset( $newest['back']['kept'] ) ? (int) $newest['back']['kept'] : 0;

		if ( $at <= 0 || ! class_exists( 'WPCPM_People_Move_Card' ) ) {
			return '';
		}

		return sprintf(
			/* translators: 1: when the record went back to Airtable, as "Monday 28 December, 02:30 UTC", 2: how many accounts the way back kept. */
			_n( 'The record went back to Airtable on %1$s. Account kept: %2$d.', 'The record went back to Airtable on %1$s. Accounts kept: %2$d.', $kept, 'wpcredits-program-manager' ),
			WPCPM_People_Move_Card::utc( $at ),
			$kept
		);
	}

	/**
	 * Which side keeps the record of students and mentors (Students and mentors off Airtable, release 2): the box, in a
	 * form of its own under the tab's (`RECORD_SCOPE`), with what a way back did or is owed.
	 *
	 * @param array $settings Current settings.
	 */
	public function render_people_record( array $settings ) {
		$site = self::site_keeps_people();

		$this->open_section(
			__( 'Records of students and mentors', 'wpcredits-program-manager' ),
			__( 'This box decides whether the site works from its own records of students and mentors, or from the old base the program used before.', 'wpcredits-program-manager' ),
			'the-advanced-tab'
		);

		// Drawn as the rows of the tab are. It is turned on by the switch's command on the day of the move and never by
		// this box, so a Save that ticks it is refused with the command's sentence; unticked, it is the way back. A sentence the last
		// Save kept for it (that refusal, or that it was left on) is drawn at the box, which then carries the id the
		// summary leads to; with none, there is only the row. While the site keeps the record, the time the switch
		// turned it on, once the switch has stamped it, in the move card's UTC form, or "the switch" where that card is
		// not loaded. Then what a way back did or is owed (`way_back_line()`), when there is anything to say, and what
		// the last Save's way back said after its counts, as a short list.
		$people = __( 'Students\' and mentors\' record', 'wpcredits-program-manager' );
		$notes  = WPCPM_Settings_Rows::control_notes( 'people_on_site', $people );

		printf(
			'<tr><th scope="row">%1$s</th><td><label><input type="checkbox"%5$s name="people_on_site" value="1"%2$s> %3$s</label>%6$s<p class="description">%4$s</p>',
			esc_html( $people ),
			checked( ! empty( $settings['people_on_site'] ), true, false ),
			esc_html__( 'The site keeps the record', 'wpcredits-program-manager' ),
			$site
				? esc_html__( 'Keep this ticked: unticked and saved, the site goes back to the old base at once and rewrites what it shows from it.', 'wpcredits-program-manager' )
				: esc_html__( 'Turned on with wp wpcredits people_switch on the day of the move.', 'wpcredits-program-manager' ),
			$notes['marked'] ? ' id="wpcpm-people_on_site"' . $notes['attrs'] : '', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Form_Errors::attrs().
			$notes['problem'] // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Form_Errors::problem().
		);
		self::back_box( 'people_on_site', ! empty( $settings['people_on_site'] ), $notes['problem'] );

		// The mode is asked of its one reader, which a suite that loads this screen alone does not load.
		$since = class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() ? WPCPM_People_Switch::switched_at() : 0;

		if ( $since > 0 ) {
			printf(
				'<p class="description">%s</p>',
				esc_html(
					sprintf(
						/* translators: %s: the time the record was turned on, as "Monday 28 December, 02:05 UTC", or "the switch". */
						__( 'On since %s.', 'wpcredits-program-manager' ),
						class_exists( 'WPCPM_People_Move_Card' ) ? WPCPM_People_Move_Card::utc( $since ) : __( 'the switch', 'wpcredits-program-manager' )
					)
				)
			);
		}

		// A stop proper says how to finish the way back, so the cut-short line would say it again; a Save's refusal routed
		// to the stop says only why that Save did nothing, so the line follows it.
		$stop_says_how = '' !== self::way_back_stop( self::RECORD_SCOPE ) && ! self::way_back_said( self::RECORD_SCOPE )['refused'];
		$went_back     = class_exists( 'WPCPM_People' ) ? self::way_back_line( WPCPM_People::on_site(), $stop_says_how ) : '';

		if ( '' !== $went_back ) {
			printf( '<p class="description">%s</p>', esc_html( $went_back ) );
		}

		$way_back = self::way_back_said( self::RECORD_SCOPE );

		if ( array() !== $way_back['lines'] ) {
			echo '<ul class="description">';

			foreach ( $way_back['lines'] as $line ) {
				printf( '<li>%s</li>', esc_html( $line ) );
			}

			echo '</ul>';
		}

		$details = $site ? array(
			__( 'While this is ticked, every change to a student or a mentor is saved in the site\'s records, and the site sends their emails.', 'wpcredits-program-manager' ),
			__( 'If you untick it and save, the students and mentors syncs read the old base again. Changes made on the site can disappear from its pages, and new changes have to be made in the old base.', 'wpcredits-program-manager' ),
			__( 'It cannot be ticked again on this screen, so do not untick it to try it out.', 'wpcredits-program-manager' ),
		) : array(
			__( 'From then both syncs stop reading Airtable, every change is made on the site, and the site sends the students\' and mentors\' emails.', 'wpcredits-program-manager' ),
			__( 'Off, the syncs read Airtable again and rewrite the site\'s copies.', 'wpcredits-program-manager' ),
		);

		// Once the site keeps both records the bar no longer lists the Connection tab (`bar_tabs()`), and the way back is
		// the one task that still needs it, so the fold ends with where it is. The fold is drawn by hand then, as the
		// token scopes' is, since the rows' own fold keeps no link.
		if ( self::site_keeps_all( $settings ) ) {
			WPCPM_Settings_Rows::open_details( $people );

			foreach ( $details as $paragraph ) {
				printf( '<p>%s</p>', esc_html( $paragraph ) );
			}

			$going_back = sprintf(
				/* translators: %s: the words "the old connection screen", a link to the Connection tab of the Settings screen. */
				esc_html__( 'Going back needs the old connection\'s token and base ID. They are on %s.', 'wpcredits-program-manager' ),
				sprintf( '<a href="%1$s">%2$s</a>', esc_url( self::settings_url( 'connection' ) ), esc_html__( 'the old connection screen', 'wpcredits-program-manager' ) )
			);

			printf( '<p>%s</p>', $going_back ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The sentence escaped above, and the link built from escaped parts.

			WPCPM_Settings_Rows::close_details();
			WPCPM_Settings_Rows::close_row( $people );
		} else {
			WPCPM_Settings_Rows::close_row( $people, $details );
		}

		$this->close_section();
	}

	/**
	 * The Advanced tab: the settings that had no control on any screen, which change rarely and
	 * whose defaults suit almost every site.
	 *
	 * Each is held by `WPCPM_Settings::save()` to the rule it always had, and each number field
	 * gives the same limits, so the browser refuses what the save would clamp without a word
	 * (bin/test-settings.php holds the two together).
	 *
	 * @param array $settings Current settings.
	 */
	private function render_tab_advanced( array $settings ) {
		$site    = self::site_keeps_people();
		$schools = self::site_keeps_institutions();

		// Filling the site's record has no row once the site keeps it, and a Save of this tab reads a box it does not
		// receive as unticked, so the stored answer is carried as it stands.
		if ( $site ) {
			self::carry_switch( 'people_shadow', $settings );
		}

		$this->open_section(
			__( 'Pipeline stages', 'wpcredits-program-manager' ),
			$schools
				? __( 'The stages of an institution\'s pipeline: the one an approved application starts at, and the ones that count as being in it.', 'wpcredits-program-manager' )
				: __( 'The Airtable stages of an institution\'s pipeline: the one an approved application starts at, and the ones that count as being in it.', 'wpcredits-program-manager' ),
			'the-advanced-tab'
		);

		// Which side keeps the record of institutions (Institutions off Airtable, release 2): one switch, drawn by hand
		// as the other checkboxes are, since the rows have no checkbox row. Once on it stays on
		// (`WPCPM_Institutions_Switch::change()`), so it has no row then and is carried as it is stored.
		if ( ! empty( $settings['institutions_on_site'] ) ) {
			self::carry_switch( 'institutions_on_site', $settings );
		} else {
			$record       = __( 'Institutions\' record', 'wpcredits-program-manager' );
			$record_notes = WPCPM_Settings_Rows::control_notes( 'institutions_on_site', $record );

			printf(
				'<tr><th scope="row">%1$s</th><td><label><input type="checkbox"%4$s name="institutions_on_site" value="1"> %2$s</label>%5$s<p class="description">%3$s</p>',
				esc_html( $record ),
				esc_html__( 'The site keeps the record', 'wpcredits-program-manager' ),
				esc_html__( 'On from the switch: the sync stops reading the Institutions and Countries tables, and no change is sent to Airtable.', 'wpcredits-program-manager' ),
				$record_notes['marked'] ? ' id="wpcpm-institutions_on_site"' . $record_notes['attrs'] : '', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Form_Errors::attrs().
				$record_notes['problem'] // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Form_Errors::problem().
			);
			WPCPM_Settings_Rows::close_row( $record, __( 'Off, the sync reads Airtable and rewrites the site\'s list. Once on, it stays on.', 'wpcredits-program-manager' ) );
		}

		// Whether each students and mentors sync also fills the site's own record of students and mentors (Students and
		// mentors off Airtable, release 1), drawn as the row above is: the description's first sentence is the row's help,
		// and its second goes in the row's Details fold before the off hint, as every row's help past its first sentence
		// does. The record's own switch has a form of its own (`render_people_record()`).
		if ( ! $site ) {
			$filling = __( 'Students\' and mentors\' record, filling', 'wpcredits-program-manager' );

			printf(
				'<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="people_shadow" value="1"%2$s> %3$s</label><p class="description">%4$s</p>',
				esc_html( $filling ),
				checked( ! empty( $settings['people_shadow'] ), true, false ),
				esc_html__( 'Fill the site\'s record from Airtable at each sync', 'wpcredits-program-manager' ),
				esc_html__( 'Each students and mentors sync also copies what Airtable holds into the site\'s own record of students and mentors, and compares the two.', 'wpcredits-program-manager' )
			);
			WPCPM_Settings_Rows::close_row(
				$filling,
				array(
					__( 'No page reads that record until the move; Students and mentors move, in Settings on Site checks, shows what each fill found.', 'wpcredits-program-manager' ),
					__( 'Off, the syncs read Airtable as they do now and fill nothing.', 'wpcredits-program-manager' ),
				)
			);
		}

		$this->render_auto_sync( $settings );

		$stages = WPCPM_Settings_Choices::institution_stages( $settings );
		$why    = WPCPM_Settings_Choices::why_empty( 'institution_stages', $settings );

		WPCPM_Settings_Rows::select_row( 'institution_new_stage', __( 'Institution starting stage', 'wpcredits-program-manager' ), $settings['institution_new_stage'], $stages, $schools ? __( 'The stage an institution starts at when its application is approved; the stage cannot be left blank.', 'wpcredits-program-manager' ) : __( 'The Current Stage an institution is created at in Airtable when its application is approved; the stage cannot be left blank.', 'wpcredits-program-manager' ), WPCPM_Settings_Rows::typed( 'stage', $why ) );

		WPCPM_Settings_Rows::checklist_row(
			'institution_active_stages',
			__( 'Institution pipeline stages', 'wpcredits-program-manager' ),
			WPCPM_Settings::clean_list( (array) $settings['institution_active_stages'] ),
			$stages,
			__( 'An institution at any of these stages is in the pipeline, and one moved to a stage outside the list has left it, so the list cannot be left empty.', 'wpcredits-program-manager' ),
			WPCPM_Settings_Rows::typed( 'stages', $why ),
			self::site_keeps_institutions()
				? __( 'An institution with no stage at all is left alone: the Institutions check does not close its agreement or take its people off it.', 'wpcredits-program-manager' )
				: __( 'An institution with no stage at all is left alone: the sync does not close its agreement or take its people off it.', 'wpcredits-program-manager' )
		);

		$this->close_section();

		$this->open_section(
			__( 'Applications', 'wpcredits-program-manager' ),
			__( 'How long a decided application or student registration is kept, and the one proxy the forms believe about a sender\'s address.', 'wpcredits-program-manager' ),
			'the-advanced-tab'
		);

		WPCPM_Settings_Rows::number_row( 'application_spam_days', __( 'Spam kept for (days)', 'wpcredits-program-manager' ), $settings['application_spam_days'], 1, 365, __( 'An application marked as spam is deleted this many days after it was marked.', 'wpcredits-program-manager' ) );
		WPCPM_Settings_Rows::number_row( 'application_rejected_days', __( 'Rejected kept for (days)', 'wpcredits-program-manager' ), $settings['application_rejected_days'], 30, 3650, __( 'A rejected, declined or closed application is deleted this many days after the decision, and one the checks held, after the last thing that happened to it.', 'wpcredits-program-manager' ) );
		WPCPM_Settings_Rows::number_row( 'application_approved_days', __( 'Approved kept for (days)', 'wpcredits-program-manager' ), $settings['application_approved_days'], 0, 3650, __( '0 keeps approved applications, and the mentor applications of those who became mentors, forever: they are the record of who was let in.', 'wpcredits-program-manager' ) );
		// One address, not a range: the save keeps one valid address or none, and the forms compare it
		// with the connecting address as one string (`WPCPM_Form_Guard::client_ip()`).
		WPCPM_Settings_Rows::text_row(
			'application_trusted_proxy',
			__( 'Trusted proxy', 'wpcredits-program-manager' ),
			$settings['application_trusted_proxy'],
			__( 'The one IP address, not a range, of the proxy whose forwarded header the application forms believe for a sender\'s address.', 'wpcredits-program-manager' ),
			'text',
			'',
			'',
			__( 'The forms\' limits count by the sender\'s address, so leave it empty unless the site sits behind a proxy: anybody can send that header. Anything but one address, a range included, is refused, and the address saved before is kept.', 'wpcredits-program-manager' )
		);

		$this->close_section();

		$this->open_section(
			__( 'Agreements', 'wpcredits-program-manager' ),
			__( 'The limits on uploading and generating Collaboration Agreements, and how long a withdrawn or returned file is kept.', 'wpcredits-program-manager' ),
			'the-advanced-tab'
		);

		WPCPM_Settings_Rows::number_row( 'agreement_max_mb', __( 'Largest upload (MB)', 'wpcredits-program-manager' ), $settings['agreement_max_mb'], 1, 50, __( 'The largest signed agreement an institution or a sponsor can upload, and the largest PDF of a sponsor report.', 'wpcredits-program-manager' ) );
		WPCPM_Settings_Rows::number_row( 'agreement_uploads_per_day', __( 'Uploads per day', 'wpcredits-program-manager' ), $settings['agreement_uploads_per_day'], 1, 50, __( 'How many files one institution or one sponsor can upload in a day.', 'wpcredits-program-manager' ) );
		WPCPM_Settings_Rows::number_row( 'agreement_generations_per_day', __( 'Generations per day', 'wpcredits-program-manager' ), $settings['agreement_generations_per_day'], 1, 100, __( 'How many times one institution can generate its agreement from the template in a day.', 'wpcredits-program-manager' ) );
		WPCPM_Settings_Rows::number_row( 'agreement_discard_days', __( 'Discarded files kept for (days)', 'wpcredits-program-manager' ), $settings['agreement_discard_days'], 7, 365, __( 'A withdrawn or returned file is deleted this many days after it was set aside; an accepted agreement never is.', 'wpcredits-program-manager' ) );

		$this->close_section();

		$this->open_section(
			__( 'Invitations', 'wpcredits-program-manager' ),
			__( 'How long an invitation to join an institution\'s account is kept once it was accepted, canceled or ran out.', 'wpcredits-program-manager' ),
			'the-advanced-tab'
		);

		WPCPM_Settings_Rows::number_row( 'invite_retention_days', __( 'Settled invitations kept for (days)', 'wpcredits-program-manager' ), $settings['invite_retention_days'], 7, 365, __( 'A settled invitation stays listed this many days, so an Administrator can still see who was invited and never came.', 'wpcredits-program-manager' ) );

		$this->close_section();
	}

	/**
	 * The switch of the scheduled runs. Once the site keeps the students' and mentors' record only the institutions' run
	 * is left to switch, so the row then speaks of it alone.
	 *
	 * @param array $settings Current settings.
	 */
	private function render_auto_sync( array $settings ) {
		$check = self::site_keeps_people();
		$label = $check ? __( 'Institutions check', 'wpcredits-program-manager' ) : __( 'Automatic sync', 'wpcredits-program-manager' );

		printf(
			'<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="auto_sync" value="1"%2$s> %3$s</label><p class="description">%4$s</p>',
			esc_html( $label ),
			checked( ! empty( $settings['auto_sync'] ), true, false ),
			$check ? esc_html__( 'Check the institutions every three hours', 'wpcredits-program-manager' ) : esc_html__( 'Read Airtable on a schedule', 'wpcredits-program-manager' ),
			$check
				? esc_html__( 'The check gives a new institution its Administrator, makes first accounts while that is on, and closes the agreement of an institution that has left.', 'wpcredits-program-manager' )
				: esc_html__( 'Runs the students, mentors and institutions syncs every three hours, the mentors half an hour after the students.', 'wpcredits-program-manager' )
		);
		WPCPM_Settings_Rows::close_row(
			$label,
			$check
				? __( 'While this is off, none of it happens until somebody runs the check, under Scheduled tasks and health on the Administrator Dashboard.', 'wpcredits-program-manager' )
				: __( 'The student rows carry what people are shown on their cards, and the students run is the expensive one, reading a WordPress.org profile per mentor, cached for twelve hours; the mentors run reads the Mentors, Students Reports and Students tables and the names in the tables they link to, and no WordPress.org profile. A run already in progress is left to finish rather than restarted. The students and mentors runs can also be run by hand from the Students and Mentors screens.', 'wpcredits-program-manager' )
		);
	}
}
