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
 * The Settings screen under the WPCredits Program menu, and the handler every settings form posts
 * to: its seven tabs in WordPress's own tab bar, and the Settings section each tool that keeps
 * settings draws on its own screen (`WPCPM_Tool::render_settings()`).
 *
 * A class of its own rather than more of `WPCPM_Admin`, which registers the menu and draws the
 * Tools screen, so the screen that holds the settings and the handler that saves them read as one
 * thing; the Overview is a class of its own too (`WPCPM_Overview`). The rows each form is drawn
 * with are `WPCPM_Settings_Rows`'s.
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
	 * The `admin-post.php` action, and its nonce's, of the button on the Connection tab that reads the
	 * Airtable lists again (`handle_refresh_lists()`).
	 */
	const REFRESH_ACTION = 'wpcpm_refresh_lists';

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
	 * The four tools that keep settings of their own, in the order the first line of the tab the screen
	 * opens on names them (`render_tools_lede()`): each keeps them in the Settings section of its own screen.
	 * bin/test-admin-menu.php holds the list to the registry's tools that keep settings.
	 */
	const TOOLS_WITH_SETTINGS = array( 'mentor-status-checker', 'duplicate-finder', 'handbook', 'emails' );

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
	 * Hooks: the save every settings form posts, the button that reads the Airtable lists again, and
	 * the guide's move to its new address with the old address's redirect.
	 *
	 * The screen is built on every request (`WPCPM_Admin`), not only in wp-admin, which the last two
	 * need: the move runs on whichever request comes first after the update, and the redirect answers
	 * a visitor.
	 */
	public function __construct() {
		add_action( 'admin_init', array( $this, 'handle_settings_save' ) );
		add_action( 'admin_post_' . self::REFRESH_ACTION, array( $this, 'handle_refresh_lists' ) );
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
	 * Each tab but one is one form whose slug is the scope it posts (`WPCPM_Settings::scopes()`), so
	 * its Save writes its own settings and leaves every other tab's as they are. Mail saves nothing:
	 * each of its controls is a form of its own, posting to its own handler. No tab holds a tool's
	 * settings: a tool that keeps some draws them on its own screen, in a form posting the tool's own
	 * scope to the same handler (`WPCPM_Tool::render_settings()`).
	 *
	 * @return array<string, string> Slug => label.
	 */
	public static function settings_tabs() {
		return array(
			'connection'   => __( 'Connection', 'wpcredits-program-manager' ),
			'people'       => __( 'Students and mentors', 'wpcredits-program-manager' ),
			'institutions' => __( 'Institutions', 'wpcredits-program-manager' ),
			'sponsors'     => __( 'Sponsors', 'wpcredits-program-manager' ),
			'security'     => __( 'Security', 'wpcredits-program-manager' ),
			'mail'         => __( 'Mail', 'wpcredits-program-manager' ),
			'advanced'     => __( 'Advanced', 'wpcredits-program-manager' ),
		);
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
	 * the address names none or one the screen does not have. That is Connection, and Students and
	 * mentors once the bar no longer lists Connection (`bar_tabs()`).
	 *
	 * @return string A key of `settings_tabs()`.
	 */
	private static function current_tab() {
		$tab = WPCPM_Request::key( 'tab' );

		return isset( self::settings_tabs()[ $tab ] ) ? $tab : (string) array_key_first( self::bar_tabs() );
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

		if ( '' === $scope || null === $keys ) {
			self::flash_outcome( 'refused' );

			wp_safe_redirect( self::settings_url() );
			exit;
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

		// The AI Mentor's persona is long text in its own option, drawn on the Need help? screen and saved by
		// its form, after the nonce and the capability above. A save that does not carry the box leaves it.
		if ( 'tool:handbook' === $scope && isset( $_POST['tutor_persona'] ) && class_exists( 'WPCPM_Tutor' ) ) {
			WPCPM_Tutor::save_persona( wp_unslash( $_POST['tutor_persona'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in WPCPM_Tutor::save_persona().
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
		if ( class_exists( 'WPCPM_Track_Store' ) && WPCPM_Settings::changed( $current, $saved, array( 'student_statuses', 'past_statuses' ) ) ) {
			WPCPM_Track_Store::compile();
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
	 * Where the Save of a scope goes back to: the tab its form is drawn on, or, for a tool's settings,
	 * the tool's own screen, whose Settings section is the form.
	 *
	 * A tool's scope names no tab: the address's `tab` is read through `sanitize_key()`, which would
	 * take the colon out of `tool:handbook`, and the screen has no tab for a tool. The scope of a tool
	 * that is not registered, whose screen is therefore not there, goes back to this screen, and the
	 * scope of one that is registered and not listed, which has no page either, to the Tools screen,
	 * which draws its notice (`WPCPM_Tool::render_unlisted_notice()`).
	 *
	 * @param string $scope A key of `WPCPM_Settings::scopes()`.
	 * @return string
	 */
	private static function return_url( $scope ) {
		$tool = self::tool_of( $scope );

		if ( null !== $tool ) {
			return $tool->listed() ? $tool->settings_url() : WPCPM_Admin::tools_url();
		}

		return 0 === strpos( (string) $scope, 'tool:' ) ? self::settings_url() : self::settings_url( $scope );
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
	 * Why the last save left "Currently mentoring" as it was: the change would have taken live
	 * tracks' statuses out of it, and these are the tracks; everything else was saved (BUILDER-3 and
	 * the ruling in its fix round).
	 */
	private function render_refused_notice() {
		$refused = WPCPM_Flash::take( 'settings-refused' );

		if ( ! is_array( $refused ) || array() === $refused ) {
			return;
		}

		$tracks = array();

		foreach ( $refused as $status => $label ) {
			$tracks[] = sprintf(
				/* translators: 1: a track's name, 2: its Airtable status. */
				__( '%1$s runs on "%2$s"', 'wpcredits-program-manager' ),
				(string) $label,
				(string) $status
			);
		}

		printf(
			'<div class="notice notice-warning is-dismissible"><p>%s</p></div>',
			esc_html(
				sprintf(
					self::site_keeps_people()
						/* translators: %s: the tracks, each with its status, separated by semicolons. */
						? __( 'Everything else was saved. "Currently mentoring" was left as it was, because %s: taking a status out while its track is live would stop everybody on the track from counting as current. Take the track off the live site in the Track Builder first, then remove its status here.', 'wpcredits-program-manager' )
						/* translators: %s: the tracks, each with its Airtable status, separated by semicolons. */
						: __( 'Everything else was saved. "Currently mentoring" was left as it was, because %s: taking a status out while its track is live would make the next students sync treat everybody on the track as having left the program. Take the track off the live site in the Track Builder first, then remove its status here.', 'wpcredits-program-manager' ),
					implode( '; ', $tracks )
				)
			)
		);
	}

	/**
	 * Why the last save left "Past students" as it was: the change would have put live tracks'
	 * statuses among the past statuses, which no track runs on, and these are the tracks; everything
	 * else was saved (`WPCPM_Settings::tracks_ended_by()`).
	 */
	private function render_past_refused_notice() {
		$refused = WPCPM_Flash::take( 'settings-past-refused' );

		if ( ! is_array( $refused ) || array() === $refused ) {
			return;
		}

		$tracks = array();

		foreach ( $refused as $status => $label ) {
			$tracks[] = sprintf(
				/* translators: 1: a track's name, 2: its Airtable status. */
				__( '%1$s runs on "%2$s"', 'wpcredits-program-manager' ),
				(string) $label,
				(string) $status
			);
		}

		printf(
			'<div class="notice notice-warning is-dismissible"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: %s: the tracks, each with its Airtable status, separated by semicolons. */
					__( 'Everything else was saved. "Past students" was left as it was, because %s: no track runs on a past status, so saving the list would have taken the track off the live site, and its students would have lost its form. Take the track off the live site in the Track Builder first, then add its status here. The program\'s four original tracks always run, so their statuses are never past statuses.', 'wpcredits-program-manager' ),
					implode( '; ', $tracks )
				)
			)
		);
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
	 * A tab reads "Sponsors settings saved.", a tool "Settings saved for the Need help? tool.",
	 * since a tool's name can end in a question mark. With no scope the sentence names nothing.
	 *
	 * @param string $scope The scope the save posted: a key of `WPCPM_Settings::scopes()`, or ''.
	 * @return array<string, string[]> Outcome => array( notice type, sentence ).
	 */
	public static function settings_messages( $scope = '' ) {
		$scope = (string) $scope;
		$label = self::scope_label( $scope );
		$saved = __( 'Settings saved.', 'wpcredits-program-manager' );

		if ( '' !== $label && 0 === strpos( $scope, 'tool:' ) ) {
			/* translators: %s: a tool's name, such as Mentor Status Checker. */
			$saved = sprintf( __( 'Settings saved for the %s tool.', 'wpcredits-program-manager' ), $label );
		} elseif ( '' !== $label ) {
			/* translators: %s: the name of a Settings tab, such as Sponsors. */
			$saved = sprintf( __( '%s settings saved.', 'wpcredits-program-manager' ), $label );
		}

		return array(
			'saved'        => array( 'success', $saved ),
			'saved-except' => array( 'warning', __( 'The settings marked below were not saved. Everything else was saved.', 'wpcredits-program-manager' ) ),
			'refused'      => array( 'error', __( 'Nothing was saved: the form asked to save settings this screen does not have. Reload the page and save again.', 'wpcredits-program-manager' ) ),
			'log-cleared'  => array( 'success', __( 'The mail log is empty.', 'wpcredits-program-manager' ) ),
			'lists-read'   => array( 'success', __( 'The lists were read again.', 'wpcredits-program-manager' ) ),
		);
	}

	/**
	 * What a scope is called on screen: its tab's name, or its tool's.
	 *
	 * @param string $scope A key of `WPCPM_Settings::scopes()`.
	 * @return string The name, or '' for no scope and for a scope with no name on screen.
	 */
	private static function scope_label( $scope ) {
		$tabs = self::settings_tabs();

		if ( isset( $tabs[ $scope ] ) ) {
			return $tabs[ $scope ];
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
		$this->render_refused_notice();
		$this->render_past_refused_notice();

		$this->render_tab_bar( $tab );

		if ( 'mail' === $tab ) {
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
	 * The slugs of the tabs that have sections to draw: every tab of `settings_tabs()` but Mail, which
	 * saves nothing and is drawn on its own. `draw_tab_sections()` draws each of them.
	 *
	 * @return string[] The slugs.
	 */
	private static function tab_section_slugs() {
		return array( 'connection', 'people', 'institutions', 'sponsors', 'security', 'advanced' );
	}

	/**
	 * Draw one tab's sections, by the tab's slug, from the methods named here so each is called where
	 * it can be found. The first tab of the bar opens with the line that says where the tools keep
	 * their settings (`render_tools_lede()`).
	 *
	 * @param string $tab      A slug of `tab_section_slugs()`.
	 * @param array  $settings Current settings.
	 */
	private function draw_tab_sections( $tab, array $settings ) {
		// Where the tools keep their settings is said on the tab the screen opens on, the first of the bar.
		if ( array_key_first( self::bar_tabs( $tab ) ) === $tab ) {
			$this->render_tools_lede();
		}

		switch ( $tab ) {
			case 'connection':
				$this->render_tab_connection( $settings );
				break;
			case 'people':
				$this->render_tab_people( $settings );
				break;
			case 'institutions':
				$this->render_institution_settings( $settings );
				break;
			case 'sponsors':
				$this->render_sponsor_settings( $settings );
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
	 * A tab that saves: its form, its sections and its Save, and after the Connection tab's form the
	 * button that reads the Airtable lists again.
	 *
	 * A tab with no sections to draw, which only a tab added to `settings_tabs()` and to
	 * `WPCPM_Settings::scopes()` without its sections here could be, draws no form and says so: a form
	 * holding nothing but a Save would post the tab's scope with none of its switches, and the save
	 * reads a switch it does not receive as off; and another tab's sections drawn in its place would
	 * post that tab's settings under the wrong scope.
	 *
	 * @param string $tab      A key of `settings_tabs()` that is also a scope of `WPCPM_Settings::scopes()`.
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

		self::open_settings_form( $tab );
		self::draw_marked( $tab, array( $this, 'draw_tab_sections' ), array( $tab, $settings ) );
		$this->close_settings_form();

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
	 * @param string $scope A key of `WPCPM_Settings::scopes()`: a tab's slug, or a tool's scope.
	 */
	public static function open_settings_form( $scope ) {
		echo '<form method="post" action="">';
		wp_nonce_field( self::SETTINGS_NONCE, self::SETTINGS_NONCE );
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
		$sentence = __( 'Changed elsewhere after this page was opened, so the value saved then is shown and yours was not saved. Check it, and save again if yours should win.', 'wpcredits-program-manager' );
		$warnings = array_fill_keys( $changed, $sentence );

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
	 * Close a tab's form under its Save button.
	 */
	private function close_settings_form() {
		submit_button( __( 'Save settings', 'wpcredits-program-manager' ) );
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
	 * The first line of the tab the screen opens on: the four tools that keep settings of their own
	 * keep them on their own screens, each named with a link to its Settings section there, for the
	 * manager who remembers them on this screen and opens it looking for them.
	 *
	 * Once the site keeps the students' and mentors' record, the Student Duplicate Finder has no
	 * screen in the menu (`WPCPM_Duplicate_Finder::listed()`), so the line names the other three.
	 *
	 * Drawn only while the registry holds every tool it names: a tool a site's `wpcpm_tools` filter
	 * took away has no screen to send anybody to, and the sentence names them all.
	 */
	private function render_tools_lede() {
		$retired = self::site_keeps_people();
		$links   = array();

		foreach ( self::TOOLS_WITH_SETTINGS as $id ) {
			if ( $retired && 'duplicate-finder' === $id ) {
				continue;
			}

			$tool = self::tool_of( 'tool:' . $id );

			if ( null === $tool ) {
				return;
			}

			$links[] = sprintf( '<a href="%1$s">%2$s</a>', esc_url( $tool->settings_url() . '#settings' ), esc_html( $tool->label() ) );
		}

		if ( $retired ) {
			$sentence = sprintf(
				/* translators: 1: Mentor Status Checker, 2: Need help?, 3: Emails, each a tool's name as a link to the Settings section of its screen. */
				esc_html__( 'The %1$s, %2$s and %3$s keep their settings on their own screens, under WPCredits Program > Tools.', 'wpcredits-program-manager' ),
				$links[0],
				$links[1],
				$links[2]
			);
		} else {
			$sentence = sprintf(
				/* translators: 1: Mentor Status Checker, 2: Student Duplicate Finder, 3: Need help?, 4: Emails, each a tool's name as a link to the Settings section of its screen. */
				esc_html__( 'The %1$s, the %2$s, %3$s and %4$s keep their settings on their own screens, under WPCredits Program > Tools.', 'wpcredits-program-manager' ),
				$links[0],
				$links[1],
				$links[2],
				$links[3]
			);
		}

		printf( '<p class="wpcpm-lede">%s</p>', $sentence ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The sentence escaped above, and each link built from escaped parts.
	}

	/**
	 * The Students and mentors tab: who is on the program, what happens when somebody leaves it,
	 * the accounts, and where each lands after logging in.
	 *
	 * The status lists are shared by both audiences: a current student is anyone a mentor is
	 * currently mentoring, so the same two lists decide who is a current student and who has
	 * finished.
	 *
	 * @param array $settings Current settings.
	 */
	private function render_tab_people( array $settings ) {
		$site = self::site_keeps_people();

		// Automatic sync has no row once the site keeps the record, and a Save of this tab reads a box it does not receive
		// as unticked, so the stored answer is carried as it stands.
		if ( $site ) {
			self::carry_switch( 'auto_sync', $settings );
		}

		// Both lists in the form they are kept in, which is the form the boxes post, so a status the
		// list keeps sanitized is found again among the boxes.
		$current = WPCPM_Settings::clean_list( (array) $settings['student_statuses'] );
		$past    = WPCPM_Settings::clean_list( (array) $settings['past_statuses'] );
		$choices = WPCPM_Settings_Choices::status_lists( $settings );

		// The list as this page draws it, one hidden field a status, so the save can tell a list
		// somebody changed from one the page only carried back, and keeps whatever the stored list
		// gains meanwhile, a published track's status above all (BUILDER-3). On the form, not in the
		// row, which is a textarea or a checkbox list depending on whether Airtable answers.
		foreach ( (array) $settings['student_statuses'] as $drawn ) {
			printf(
				'<input type="hidden" name="%1$s[]" value="%2$s" />',
				esc_attr( WPCPM_Settings::FIELD_DRAWN_STATUSES ),
				esc_attr( (string) $drawn )
			);
		}

		// A box is locked where the save would refuse its change, judged as each refusal judges it: a
		// live track's status Currently mentoring holds cannot leave it, the status taken in the form
		// the list keeps it in (`WPCPM_Settings::tracks_dropped_by()`), and one Past students lacks
		// cannot join it, folded as the track rules fold it (`WPCPM_Settings::tracks_ended_by()`).
		// Both refusals still hold the save. A Currently mentoring box names the track it is kept
		// for; in Past students every live track's box is locked for the one reason, which its group
		// says once, under its name, rather than each box beside itself. A Past students box the list
		// holds ticked is never locked: taking a status out of it is refused nothing, and the fold
		// cannot see every spelling (a "<" the list keeps as `&lt;` is not the track's "<"), so a
		// track can stay live beside its status ticked there, which must still come out.
		$current_locked = array();
		$past_locked    = array();

		foreach ( WPCPM_Settings_Choices::tracks_statuses() as $status => $track ) {
			$listed = WPCPM_Settings::clean_list( array( $status ) );

			if ( array() === $listed ) {
				continue;
			}

			$listed = $listed[0];
			$ended  = class_exists( 'WPCPM_Track_Definition' ) ? WPCPM_Track_Definition::is_refused_status( (string) $status, $past ) : in_array( $listed, $past, true );

			if ( in_array( $listed, $current, true ) ) {
				/* translators: %s: a track's name. */
				$current_locked[ $listed ] = sprintf( __( 'Kept while %s is live in the Track Builder.', 'wpcredits-program-manager' ), $track );
			}

			if ( ! $ended && ! in_array( $listed, $past, true ) ) {
				$past_locked[ $listed ] = '';
			}
		}

		// The note goes with the group the locked boxes are drawn in, whatever the group is called.
		$past_notes = array();

		foreach ( $choices as $group => $options ) {
			if ( is_array( $options ) && array() !== array_intersect_key( $options, $past_locked ) ) {
				$past_notes[ $group ] = __( 'A live track\'s status cannot be a past status.', 'wpcredits-program-manager' );
			}
		}

		$statuses_why = WPCPM_Settings_Rows::typed( 'statuses', WPCPM_Settings_Choices::why_empty( 'report_statuses', $settings ) );

		$this->open_section(
			__( 'Who is on the program', 'wpcredits-program-manager' ),
			$site
				? __( 'The statuses that make a student current or past.', 'wpcredits-program-manager' )
				: __( 'The Airtable statuses that make a student current or past, and the one that gives a mentor an account.', 'wpcredits-program-manager' ),
			'the-students-and-mentors-tab'
		);

		WPCPM_Settings_Rows::checklist_row(
			'student_statuses',
			__( 'Currently mentoring', 'wpcredits-program-manager' ),
			$current,
			$choices,
			__( 'Students holding any of these appear under "Currently mentoring" on their mentor\'s page.', 'wpcredits-program-manager' ),
			$current_locked,
			$statuses_why
		);

		WPCPM_Settings_Rows::checklist_row(
			'past_statuses',
			__( 'Past students', 'wpcredits-program-manager' ),
			$past,
			$choices,
			__( 'Statuses that mean mentoring has finished: these students appear in a separate, collapsed section.', 'wpcredits-program-manager' ),
			$past_locked,
			$statuses_why,
			array(),
			__( 'With none, only current students are shown. A status in both lists counts as current.', 'wpcredits-program-manager' ),
			$past_notes
		);

		// Only the mentors sync picks mentors by a status of the base. Once the site keeps the record a mentor is active or
		// inactive on their own record, so the row is not drawn, and a Save that does not post it keeps it as stored.
		if ( ! $site ) {
			WPCPM_Settings_Rows::select_row( 'mentor_status', __( 'Mentor status to sync', 'wpcredits-program-manager' ), $settings['mentor_status'], WPCPM_Settings_Choices::mentor_statuses( $settings ), __( 'Only mentors holding this Airtable status get an account.', 'wpcredits-program-manager' ), WPCPM_Settings_Rows::typed( 'status', WPCPM_Settings_Choices::why_empty( 'mentor_statuses', $settings ) ) );
		}

		$this->close_section();

		$this->open_section(
			__( 'When someone leaves', 'wpcredits-program-manager' ),
			$site
				? __( 'What happens to the account of a mentor or a student who leaves the program.', 'wpcredits-program-manager' )
				: __( 'What the sync does with the account of a mentor or a student who is no longer on the program.', 'wpcredits-program-manager' ),
			'the-students-and-mentors-tab'
		);

		// Each rule's answers are a group a screen reader names by the question it answers, as core's
		// forms name a group of radios: here the row's own label.
		printf(
			'<tr><th scope="row">%1$s</th><td><fieldset><legend class="screen-reader-text"><span>%1$s</span></legend><label><input type="radio" name="on_inactive" value="revoke"%2$s> %3$s</label><br><label><input type="radio" name="on_inactive" value="keep"%4$s> %5$s</label></fieldset><p class="description">%6$s</p></td></tr>',
			esc_html__( 'When a mentor is no longer active', 'wpcredits-program-manager' ),
			checked( $settings['on_inactive'], 'revoke', false ),
			esc_html__( 'Remove the Mentor role', 'wpcredits-program-manager' ),
			checked( $settings['on_inactive'], 'keep', false ),
			esc_html__( 'Leave the role in place', 'wpcredits-program-manager' ),
			esc_html__( 'Their student list is cleared either way, and the account itself is never deleted.', 'wpcredits-program-manager' )
		);

		printf(
			'<tr><th scope="row">%1$s</th><td><fieldset><legend class="screen-reader-text"><span>%1$s</span></legend><label><input type="radio" name="student_on_inactive" value="revoke"%2$s> %3$s</label><br><label><input type="radio" name="student_on_inactive" value="keep"%4$s> %5$s</label></fieldset><p class="description">%6$s</p></td></tr>',
			esc_html__( 'When a student leaves the program', 'wpcredits-program-manager' ),
			checked( $settings['student_on_inactive'], 'revoke', false ),
			esc_html__( 'Remove the Student role, so they lose access to Student-level content', 'wpcredits-program-manager' ),
			checked( $settings['student_on_inactive'], 'keep', false ),
			esc_html__( 'Leave the role in place', 'wpcredits-program-manager' ),
			esc_html__( 'A graduate keeps the role and the Student Report Card either way, the account is never deleted, and program details are kept.', 'wpcredits-program-manager' )
		);

		$this->close_section();

		$this->open_section(
			__( 'Accounts', 'wpcredits-program-manager' ),
			$site
				? __( 'Whether a new account is emailed its invitation, and whether a mentor is emailed about students assigned to them.', 'wpcredits-program-manager' )
				: __( 'Whether a new account is emailed its invitation, whether a mentor is emailed about students assigned to them, and whether Airtable is read on a schedule.', 'wpcredits-program-manager' ),
			'the-students-and-mentors-tab'
		);

		$invitations = __( 'Invitation emails', 'wpcredits-program-manager' );

		printf(
			'<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="send_welcome_email" value="1"%2$s> %3$s</label><p class="description">%4$s</p>',
			esc_html( $invitations ),
			checked( ! empty( $settings['send_welcome_email'] ), true, false ),
			$site
				? esc_html__( 'Email each new student a password-reset link as their account is created', 'wpcredits-program-manager' )
				: esc_html__( 'Email each new mentor and student a password-reset link as their account is created, and each mentor whose account already existed when the sync makes them an active mentor', 'wpcredits-program-manager' ),
			$site
				? esc_html__( 'Off by default; while it is off, invite people yourself: students under Students and mentors under Mentors, both on the Administrator Dashboard.', 'wpcredits-program-manager' )
				: esc_html__( 'Off by default: a first sync creates around ninety accounts at once, so leave this off unless you mean to email all of them.', 'wpcredits-program-manager' )
		);
		WPCPM_Settings_Rows::close_row(
			$invitations,
			array(
				$site
					? __( 'Invitations are queued and sent a few at a time, so a mail limit cannot swallow half of them unnoticed. You can also invite people yourself, one or several at once: students under Students, mentors under Mentors and institutions\' people under Accounts, all on the Administrator Dashboard.', 'wpcredits-program-manager' )
					: __( 'Invitations are queued and sent a few at a time rather than all inside the sync, so a mail limit cannot swallow half of them unnoticed. You can also invite people one at a time on the Accounts tab of the Mentors, Institutions and Students screens, or tick several in the Students or Mentors screen\'s list and invite them together.', 'wpcredits-program-manager' ),
				// Sponsors move by themselves, whoever keeps the students' record, so their sentence has a switch of its own.
				WPCPM_Admin_Redirects::sponsors_moved()
					? __( 'Sponsors\' people are invited under All sponsors on the Administrator Dashboard, one or several companies at once.', 'wpcredits-program-manager' )
					: __( 'Sponsors\' people are invited one at a time, from the Accounts tab of the Sponsors screen.', 'wpcredits-program-manager' ),
				$site
					? ''
					: __( 'A mentor whose account already existed gets the same email, once each time they become active. An Administrator is never sent it, and an account matched by username alone is not linked until Confirm is pressed under Needs confirming on the Mentors screen. A run that would send it to more than five such mentors at once sends none, and those accounts wait in the Accounts tab too.', 'wpcredits-program-manager' ),
				__( 'A mentor made from an application is sent theirs whatever this says, since it carries the welcome, except an Administrator, and a mentor whose account is not yet confirmed as the person\'s.', 'wpcredits-program-manager' ),
			)
		);

		// The mentor's email about students assigned to them: on unless switched off, and the same
		// sentence of help as the other rows, the rest in its fold.
		$assigned = __( 'Students assigned to a mentor', 'wpcredits-program-manager' );

		printf(
			'<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="mentor_assigned_email" value="1"%2$s> %3$s</label><p class="description">%4$s</p>',
			esc_html( $assigned ),
			checked( ! empty( $settings['mentor_assigned_email'] ), true, false ),
			esc_html__( 'Email a mentor when a student is assigned to them', 'wpcredits-program-manager' ),
			$site
				? esc_html__( 'One email to a mentor lists every student just assigned to them, and nobody is emailed about students already on their list.', 'wpcredits-program-manager' )
				: esc_html__( 'One email per mentor per sync lists every student just assigned to them, and nobody is emailed about students already on their list.', 'wpcredits-program-manager' )
		);
		WPCPM_Settings_Rows::close_row(
			$assigned,
			$site
				? __( 'The email goes out a few minutes after the student is assigned. A student moved over from another mentor counts as assigned, and the former mentor is not told. Past students and students of a test institution are left out. The text is "Student assigned, to the mentor" on the Emails screen.', 'wpcredits-program-manager' )
				: __( 'A student moved over from another mentor counts as assigned, and the former mentor is not told. Past students and students of a test institution are left out. Until the welcome emails Airtable sends are switched off, the mentor is also copied on the student\'s welcome email. The text is "Student assigned, to the mentor" on the Emails screen.', 'wpcredits-program-manager' )
		);

		// Read by a person on the settings screen, so it says the cadence outright and had to move
		// with it: the mentors run left the daily clock in 1.98.2 and joined the students run's, half
		// an hour behind it. It names the syncs the switch governs, since a manager cannot tell which
		// from the label; since 1.111.0, when the sponsor record moved onto the site, they are every
		// sync the plugin runs.
		//
		// The WordPress.org profile reads are the *students* run's, phase 2, where a mentor's card is
		// built (`WPCPM_Students_Sync`); the mentors run makes no WordPress.org request at all, it
		// reads Airtable tables only. The fold says which run is the expensive one and why.
		//
		// Not drawn once the site keeps the record: the students and mentors runs then read nothing, and the institutions
		// run goes over the site's own list every three hours while the stored answer, carried above, is on.
		if ( ! $site ) {
			$auto_sync = __( 'Automatic sync', 'wpcredits-program-manager' );

			printf(
				'<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="auto_sync" value="1"%2$s> %3$s</label><p class="description">%4$s</p>',
				esc_html( $auto_sync ),
				checked( ! empty( $settings['auto_sync'] ), true, false ),
				esc_html__( 'Read Airtable on a schedule', 'wpcredits-program-manager' ),
				esc_html__( 'Runs the students, mentors and institutions syncs every three hours, the mentors half an hour after the students.', 'wpcredits-program-manager' )
			);
			WPCPM_Settings_Rows::close_row( $auto_sync, __( 'The student rows carry what people are shown on their cards, and the students run is the expensive one, reading a WordPress.org profile per mentor, cached for twelve hours; the mentors run reads the Mentors, Students Reports and Students tables and the names in the tables they link to, and no WordPress.org profile. A run already in progress is left to finish rather than restarted. The students and mentors runs can also be run by hand from the Students and Mentors screens.', 'wpcredits-program-manager' ) );
		}

		$this->close_section();

		$this->open_section(
			__( 'Landing pages', 'wpcredits-program-manager' ),
			__( 'Where mentors and students go when they log in.', 'wpcredits-program-manager' ),
			'the-students-and-mentors-tab'
		);

		WPCPM_Settings_Rows::landing_row(
			'mentor_home',
			__( 'Mentor landing page', 'wpcredits-program-manager' ),
			! empty( $settings['mentor_home'] ),
			__( 'Use the Mentor Report Card page as the mentor dashboard', 'wpcredits-program-manager' ),
			__( 'Mentors go there when they log in and in place of the wp-admin Dashboard; their "Mentor Report Card" toolbar link is there either way.', 'wpcredits-program-manager' ),
			(string) WPCPM_Mentors_Dashboard::page_url(),
			__( 'They keep access to their own profile screen, and a mentor who followed a link to somewhere specific still lands there instead. Administrators are unaffected.', 'wpcredits-program-manager' )
		);

		WPCPM_Settings_Rows::landing_row(
			'student_home',
			__( 'Student landing page', 'wpcredits-program-manager' ),
			! empty( $settings['student_home'] ),
			__( 'Use the Student Report Card page as the student dashboard', 'wpcredits-program-manager' ),
			__( 'Students go there when they log in and in place of the wp-admin Dashboard; their "Student Report Card" toolbar link is there either way.', 'wpcredits-program-manager' ),
			(string) WPCPM_Students_Dashboard::page_url(),
			__( 'Same exceptions as for mentors: a requested destination wins, their own profile screen stays reachable, and anyone who can edit others\' posts is left alone.', 'wpcredits-program-manager' )
		);

		$this->close_section();

		$this->render_student_registration_settings( $settings );
		$this->render_student_interest_settings( $settings );
		$this->render_quiet_students_settings( $settings );
		$this->render_new_students_settings( $settings );
		$this->render_cohort_planning_settings( $settings );
		$this->render_mentor_application_settings( $settings );
	}

	/**
	 * What each application form's switch says in its fold of the privacy policy its form links:
	 * since 1.123.24, the WordPress.org privacy policy (`WPCPM_Form_Guard::POLICY_URL`), not the page
	 * the site sets under Settings > Privacy. Until then each row warned under its switch while the
	 * site had no such page, since the form showed the public nothing without one; it no longer waits
	 * on one, so the row's fold says instead which policy an applicant agrees to, the same words on
	 * the three rows.
	 *
	 * @return string
	 */
	private static function policy_note() {
		return __( 'The form\'s consent box links to the WordPress.org privacy policy, not to this site\'s own privacy page.', 'wpcredits-program-manager' );
	}

	/**
	 * The Students and mentors tab's student registration section (1.123.54): whether students can
	 * register through the form on this site, and the institutions the form offers.
	 *
	 * Drawn as the mentor application form's switch is: off by default, the page's address under it
	 * (read only once the form exists), and the privacy policy the consent box links named in the
	 * row's fold (`policy_note()`). The institutions are chosen by their Current Stage, from the
	 * stages Airtable lists, as the pipeline stages are, with the same typed fallback.
	 *
	 * @param array $settings Current settings.
	 */
	private function render_student_registration_settings( array $settings ) {
		$this->open_section(
			__( 'Student registrations', 'wpcredits-program-manager' ),
			__( 'Whether students can register through the form on this site, and which institutions the form offers.', 'wpcredits-program-manager' ),
			'the-students-and-mentors-tab'
		);

		$register_url  = class_exists( 'WPCPM_Student_Registration_Form' ) ? (string) WPCPM_Student_Registration_Form::page_url() : '';
		$registrations = __( 'Registrations from students', 'wpcredits-program-manager' );

		printf(
			'<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="student_registrations_enabled" value="1"%2$s> %3$s</label><p class="description">%4$s</p>',
			esc_html( $registrations ),
			checked( ! empty( $settings['student_registrations_enabled'] ), true, false ),
			esc_html__( 'Take student registrations through the form on this site', 'wpcredits-program-manager' ),
			esc_html__( 'A public page anybody can post to.', 'wpcredits-program-manager' )
		);
		WPCPM_Settings_Rows::page_line( $register_url );
		WPCPM_Settings_Rows::close_row( $registrations, array( self::site_keeps_people() ? __( 'Each registration becomes a student waiting for a decision under Students on the Administrator Dashboard, unless the address is registered already; Registrations, in the same menu, lists every one. While this is off the page shows one sentence saying registrations are closed, and an Administrator a second saying why.', 'wpcredits-program-manager' ) : __( 'Each registration is written to the Airtable Students table with an empty Status, as the Airtable form writes it, unless the address belongs to an account on this site or is registered already; the Registrations tab of the Students screen lists every one. While this is off the page shows one sentence saying registrations are closed, and an Administrator a second saying why.', 'wpcredits-program-manager' ), self::policy_note() ) );

		$stages = WPCPM_Settings_Choices::institution_stages( $settings );
		$why    = WPCPM_Settings_Choices::why_empty( 'institution_stages', $settings );

		WPCPM_Settings_Rows::checklist_row(
			'student_registration_stages',
			__( 'Institutions offered', 'wpcredits-program-manager' ),
			WPCPM_Settings::clean_list( isset( $settings['student_registration_stages'] ) ? (array) $settings['student_registration_stages'] : array() ),
			$stages,
			__( 'The Current Stage of the institutions the form lists; an institution at another stage is not offered.', 'wpcredits-program-manager' ),
			array(),
			WPCPM_Settings_Rows::typed( 'stages', $why ),
			array(),
			// The run that brings a new partner is the Institutions check once the site keeps the institutions' record.
			self::site_keeps_institutions()
				? __( 'With none ticked, or no institution at a ticked stage, the form says registrations are closed. A new partner appears after the next Institutions check, every three hours.', 'wpcredits-program-manager' )
				: __( 'With none ticked, or no institution at a ticked stage, the form says registrations are closed. A new partner appears after the next institutions sync, every three hours.', 'wpcredits-program-manager' )
		);

		$this->close_section();
	}

	/**
	 * The Students and mentors tab's section for interest from students (1.123.64): whether the
	 * student interest form takes anything, and who is told of a new interest.
	 *
	 * The switch is drawn as the student registration form's is, with the address of the page an
	 * editor placed the form on under it, and is on unless an Administrator switches it off. The
	 * list is drawn as the mentor applications' Who is mailed list is, under a label of its own, since
	 * a tab's two rows of one name would read alike to a screen reader.
	 *
	 * @param array $settings Current settings.
	 */
	private function render_student_interest_settings( array $settings ) {
		$this->open_section(
			__( 'Interest from students', 'wpcredits-program-manager' ),
			__( 'Whether a student whose institution is not in the program yet can say so through the form on this site, and who is told.', 'wpcredits-program-manager' ),
			'the-students-and-mentors-tab'
		);

		$interest_url = class_exists( 'WPCPM_Student_Interest_Form' ) ? (string) WPCPM_Student_Interest_Form::page_url() : '';
		$interests    = __( 'Student interest form', 'wpcredits-program-manager' );

		printf(
			'<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="student_interest_open" value="1"%2$s> %3$s</label><p class="description">%4$s</p>',
			esc_html( $interests ),
			checked( ! empty( $settings['student_interest_open'] ), true, false ),
			esc_html__( 'Take interest from students through the form on this site', 'wpcredits-program-manager' ),
			esc_html__( 'A public page anybody can post to.', 'wpcredits-program-manager' )
		);

		// The page is an editor's to make, so with none the line says how, where the other forms'
		// say to re-activate the plugin (`WPCPM_Settings_Rows::page_line()`).
		if ( '' !== $interest_url ) {
			WPCPM_Settings_Rows::page_line( $interest_url );
		} else {
			printf( '<p class="description wpcpm-warning">%s</p>', esc_html__( 'The form is on no published page yet: add the Student Interest Form block to a page and publish it.', 'wpcredits-program-manager' ) );
		}

		WPCPM_Settings_Rows::close_row( $interests, array( self::site_keeps_people() ? __( 'The form is the Student Interest Form block, or the [wpcpm_student_interest] shortcode, on a page of your choosing; the plugin makes no page for it. Every interest is stored for an Administrator to follow up in Interest from students, a card on the Overview of the Administrator Dashboard. While this is off the form shows one sentence saying it is closed, and an Administrator a second saying why.', 'wpcredits-program-manager' ) : __( 'The form is the Student Interest Form block, or the [wpcpm_student_interest] shortcode, on a page of your choosing; the plugin makes no page for it. Every interest is stored for an Administrator to follow up on the Interests tab of the Students screen, and the form writes nothing to Airtable. While this is off the form shows one sentence saying it is closed, and an Administrator a second saying why.', 'wpcredits-program-manager' ), self::policy_note() ) );

		WPCPM_Settings_Rows::reviewers_row(
			'student_interest_notify',
			__( 'Who hears of a new interest', 'wpcredits-program-manager' ),
			isset( $settings['student_interest_notify'] ) ? (string) $settings['student_interest_notify'] : '',
			__( 'Addresses told of each new interest from a student; with none here, every Administrator is written to.', 'wpcredits-program-manager' ),
			__( 'The email names the institution and its country and links the interest. It carries none of the student\'s answers, which are read on the site. The representative a student names is never emailed by the site.', 'wpcredits-program-manager' ),
			'',
			true
		);

		$this->close_section();
	}

	/**
	 * The Students and mentors tab's quiet students section: the switch for the daily list of
	 * students with no activity for a while, and how many days of quiet put a student on it.
	 *
	 * Off by default; Preview shows Administrators the list on the dashboard and mails nobody, so a
	 * person can see who the line would reach before it reaches anyone.
	 *
	 * @param array $settings Current settings.
	 */
	private function render_quiet_students_settings( array $settings ) {
		$this->open_section(
			__( 'Quiet students', 'wpcredits-program-manager' ),
			__( 'Whether the site keeps a daily list of students who have gone quiet, and after how many days.', 'wpcredits-program-manager' ),
			'the-students-and-mentors-tab'
		);

		WPCPM_Settings_Rows::select_row(
			'student_flags_mode',
			__( 'Daily list', 'wpcredits-program-manager' ),
			isset( $settings['student_flags_mode'] ) ? (string) $settings['student_flags_mode'] : 'off',
			array(
				'off'     => __( 'Off', 'wpcredits-program-manager' ),
				'preview' => __( 'Preview: Administrators see the card, nothing is mailed', 'wpcredits-program-manager' ),
				'on'      => __( 'On', 'wpcredits-program-manager' ),
			),
			__( 'Off keeps no list; Preview keeps it for Administrators and mails nobody.', 'wpcredits-program-manager' ),
			'off'
		);

		WPCPM_Settings_Rows::number_row(
			'student_quiet_days',
			__( 'Days of quiet', 'wpcredits-program-manager' ),
			isset( $settings['student_quiet_days'] ) ? (int) $settings['student_quiet_days'] : 14,
			7,
			60,
			__( 'A student is quiet after this many days, from 7 to 60, with no sign-in, visit, call or report, no press of "We\'ve already talked" and nothing booked ahead.', 'wpcredits-program-manager' )
		);

		$this->close_section();
	}

	/**
	 * The Students and mentors tab's cohort planning section: how many students one mentor takes, which
	 * the cohort timeline on the Administrator Dashboard multiplies the active mentors by (1.123.68).
	 *
	 * @param array $settings Current settings.
	 */
	private function render_cohort_planning_settings( array $settings ) {
		$this->open_section(
			__( 'Cohort planning', 'wpcredits-program-manager' ),
			__( 'How many students one mentor takes, for the mentor places on the cohort timeline.', 'wpcredits-program-manager' ),
			'the-students-and-mentors-tab'
		);

		WPCPM_Settings_Rows::number_row(
			'students_per_mentor',
			__( 'Students per mentor', 'wpcredits-program-manager' ),
			isset( $settings['students_per_mentor'] ) ? (int) $settings['students_per_mentor'] : 3,
			1,
			20,
			__( 'The cohort timeline counts this many places for each active mentor, from 1 to 20.', 'wpcredits-program-manager' )
		);

		$this->close_section();
	}

	/**
	 * The Students and mentors tab's new students section: the switch for the first-week checklist
	 * card on the Student Report Card. Off by default; the time it first goes on decides who is new.
	 *
	 * @param array $settings Current settings.
	 */
	private function render_new_students_settings( array $settings ) {
		$this->open_section(
			__( 'New students', 'wpcredits-program-manager' ),
			__( 'Whether new students see a first-week checklist on their Student Report Card.', 'wpcredits-program-manager' ),
			'the-students-and-mentors-tab'
		);

		$label = __( 'First-week checklist', 'wpcredits-program-manager' );

		printf(
			'<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="student_checklist_enabled" value="1"%2$s> %3$s</label><p class="description">%4$s</p>',
			esc_html( $label ),
			checked( ! empty( $settings['student_checklist_enabled'] ), true, false ),
			esc_html__( 'Show new students the "Your first weeks" card', 'wpcredits-program-manager' ),
			esc_html__( 'A card of the first things to do, shown only to new students.', 'wpcredits-program-manager' )
		);
		WPCPM_Settings_Rows::close_row( $label, array( __( 'Students whose track began in the four weeks before this was first turned on, and everyone who joins after, see it. It gates nothing.', 'wpcredits-program-manager' ) ) );

		$this->close_section();
	}

	/**
	 * The Students and mentors tab's last section, the mentor application form (1.122.31): whether
	 * it takes applications, whether a selected applicant is made a mentor on the site (1.122.33),
	 * who is told of each application, the link the selection email gives, and when a selected
	 * application lapses.
	 *
	 * Drawn as the Sponsors tab draws its form's switch: off by default, the privacy policy the form
	 * links named in the row's fold (`policy_note()`), and the page's address under it.
	 *
	 * @param array $settings Current settings.
	 */
	private function render_mentor_application_settings( array $settings ) {
		$this->open_section(
			__( 'Mentor applications', 'wpcredits-program-manager' ),
			__( 'Whether people can apply to mentor through the form on this site, who is told when they do, and what a selected applicant is sent.', 'wpcredits-program-manager' ),
			'the-students-and-mentors-tab'
		);

		$apply_url    = class_exists( 'WPCPM_Mentor_Application_Form' ) ? (string) WPCPM_Mentor_Application_Form::page_url() : '';
		$applications = __( 'Applications from mentors', 'wpcredits-program-manager' );

		printf(
			'<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="mentor_applications_enabled" value="1"%2$s> %3$s</label><p class="description">%4$s</p>',
			esc_html( $applications ),
			checked( ! empty( $settings['mentor_applications_enabled'] ), true, false ),
			esc_html__( 'Take mentor applications through the form on this site', 'wpcredits-program-manager' ),
			esc_html__( 'A public page anybody can post to.', 'wpcredits-program-manager' )
		);
		WPCPM_Settings_Rows::page_line( $apply_url );
		WPCPM_Settings_Rows::close_row( $applications, array( self::site_keeps_people() ? __( 'Every application is stored for an Administrator to decide under Mentor applications on the Administrator Dashboard. While this is off the page shows one sentence saying applications are closed, and an Administrator a second saying why.', 'wpcredits-program-manager' ) : __( 'Every application is stored for an Administrator to decide on the Mentors screen\'s Waiting for review tab, and the form writes nothing to Airtable. While this is off the page shows one sentence saying applications are closed, and an Administrator a second saying why.', 'wpcredits-program-manager' ), self::policy_note() ) );

		// Make mentors from applications (1.122.33): off until the launch (owner item 1), the one switch
		// `WPCPM_Mentor_Activation::enabled()` reads before it makes anybody a mentor.
		$activation = __( 'Make mentors from applications', 'wpcredits-program-manager' );

		printf(
			'<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="mentor_activation_enabled" value="1"%2$s> %3$s</label><p class="description">%4$s</p>',
			esc_html( $activation ),
			checked( ! empty( $settings['mentor_activation_enabled'] ), true, false ),
			esc_html__( 'Make a mentor of each selected applicant whose course shows, or for whom The course is completed is pressed', 'wpcredits-program-manager' ),
			esc_html__( 'Off by default.', 'wpcredits-program-manager' )
		);
		WPCPM_Settings_Rows::close_row( $activation, __( 'While it is off, an applicant whose course shows waits under Course pending.', 'wpcredits-program-manager' ) );

		WPCPM_Settings_Rows::reviewers_row(
			'mentor_notify',
			__( 'Who is mailed', 'wpcredits-program-manager' ),
			isset( $settings['mentor_notify'] ) ? (string) $settings['mentor_notify'] : '',
			__( 'Addresses told of each new mentor application; with none here, every Administrator is written to.', 'wpcredits-program-manager' ),
			__( 'The email names the applicant and their WordPress.org profile and links the application. It carries none of their other answers, which are read on the site.', 'wpcredits-program-manager' ),
			'',
			true
		);

		WPCPM_Settings_Rows::text_row(
			'mentor_course_link',
			__( 'Mentors\' course invitation link', 'wpcredits-program-manager' ),
			isset( $settings['mentor_course_link'] ) ? (string) $settings['mentor_course_link'] : '',
			__( 'The link the selection email gives a selected applicant to join the mentors\' course.', 'wpcredits-program-manager' ),
			'url',
			'',
			'',
			__( 'Select is refused while this is empty, since the selection email would have no link to give. Only an https link is kept.', 'wpcredits-program-manager' )
		);

		WPCPM_Settings_Rows::number_row(
			'mentor_lapse_days',
			__( 'Selected applications lapse after (days)', 'wpcredits-program-manager' ),
			isset( $settings['mentor_lapse_days'] ) ? (int) $settings['mentor_lapse_days'] : 90,
			14,
			365,
			__( 'A selected applicant whose course has not shown after this many days is moved to Lapsed with a dated note, and Select is offered on the row again.', 'wpcredits-program-manager' )
		);

		$this->close_section();
	}

	/**
	 * The Institutions tab.
	 *
	 * A tab of its own, and not rows under Students. The application form was once the one
	 * institution setting with a control, drawn at the foot of the Students card, and it read as a
	 * student setting: the heading above it said Students module, and a program manager scanning for
	 * what institutions can do had no reason to look under it.
	 *
	 * Four more had existed since Phase 0 with no control at all, which meant the only way to change
	 * any of them was code. They are here for the same reason: a setting nobody can find is a setting
	 * nobody can use.
	 *
	 * @param array $settings Current settings.
	 */
	private function render_institution_settings( array $settings ) {
		$this->open_section(
			__( 'Applications and enrollment', 'wpcredits-program-manager' ),
			// Once the site keeps the institutions' record the run syncs with nothing: this tab names it the Institutions
			// check, as its own screen does, in each sentence that speaks of it.
			self::site_keeps_institutions()
				? __( 'How schools join the program and put their students on it: the public application form, enrollment lists, and accounts the Institutions check creates.', 'wpcredits-program-manager' )
				: __( 'How schools join the program and put their students on it: the public application form, enrollment lists, and accounts the sync creates.', 'wpcredits-program-manager' ),
			'the-institutions-tab'
		);

		// The public application form. Off by default and switched on here, because turning it
		// on publishes a page that strangers can post to, which is not a thing to inherit from
		// an update. The privacy policy the form links is named in the row's fold rather than in a
		// document nobody will read at the moment they need it (`policy_note()`).
		$apply_url = class_exists( 'WPCPM_Institution_Application' ) ? (string) WPCPM_Institution_Application::page_url() : '';

		$applications = __( 'Applications from institutions', 'wpcredits-program-manager' );

		printf(
			'<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="applications_enabled" value="1"%2$s> %3$s</label><p class="description">%4$s</p>',
			esc_html( $applications ),
			checked( ! empty( $settings['applications_enabled'] ), true, false ),
			esc_html__( 'Take applications through the form on this site', 'wpcredits-program-manager' ),
			esc_html__( 'A public page anybody can post to.', 'wpcredits-program-manager' )
		);
		WPCPM_Settings_Rows::page_line( $apply_url );
		WPCPM_Settings_Rows::close_row( $applications, array( __( 'Every submission is stored for an Administrator to read on the Administrator Dashboard, and nothing is created until somebody approves it. While this is off the page shows one sentence saying applications are closed.', 'wpcredits-program-manager' ), self::policy_note() ) );

		// Beside the applications switch, because the two are the same kind of decision: both
		// open a route by which people outside the program put names into it, and a site that
		// wants one may well not want the other.
		$enrollment = __( 'Enrollment lists from institutions', 'wpcredits-program-manager' );

		printf(
			'<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="import_enabled" value="1"%2$s> %3$s</label><p class="description">%4$s</p>',
			esc_html( $enrollment ),
			checked( ! empty( $settings['import_enabled'] ), true, false ),
			esc_html__( 'Let an institution send a list of students to enroll', 'wpcredits-program-manager' ),
			esc_html__( 'Adds an "Enroll students" section to the Institution Dashboard, where a school chooses the program and the term and then adds one student or sends a CSV.', 'wpcredits-program-manager' )
		);
		WPCPM_Settings_Rows::close_row(
			$enrollment,
			array(
				__( 'The list is read and checked against the program records, and the school sees what was understood before anything is created. While this is off the section does not appear at all.', 'wpcredits-program-manager' ),
				sprintf(
					/* translators: 1: checks per hour, 2: rows per day. */
					__( 'Ceilings per institution: %1$s checks an hour and %2$s students a day. Files are read and never stored.', 'wpcredits-program-manager' ),
					class_exists( 'WPCPM_Institution_Import' ) ? number_format_i18n( WPCPM_Institution_Import::CHECKS_PER_HOUR ) : '',
					class_exists( 'WPCPM_Institution_Import' ) ? number_format_i18n( WPCPM_Institution_Import::ROWS_PER_DAY ) : ''
				),
			)
		);

		$provision = __( 'Create accounts automatically', 'wpcredits-program-manager' );

		printf(
			'<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="institution_provision" value="1"%2$s> %3$s</label><p class="description">%4$s</p>',
			esc_html( $provision ),
			checked( ! empty( $settings['institution_provision'] ), true, false ),
			self::site_keeps_institutions()
				? esc_html__( 'Let the Institutions check create the first account for a Confirmed institution', 'wpcredits-program-manager' )
				: esc_html__( 'Let the sync create the first account for a Confirmed institution', 'wpcredits-program-manager' ),
			// Once the site keeps the record, the address is the institution's own on the site (1.123.104, G10).
			class_exists( 'WPCPM_Institutions_Index' ) && WPCPM_Institutions_Index::on_site()
				? esc_html__( 'From the institution\'s contact email on the site, and only for a Confirmed institution whose agreement is recorded and that has never had a member.', 'wpcredits-program-manager' )
				: esc_html__( 'From the Contact Email Airtable holds, and only for a Confirmed institution whose agreement is recorded and that has never had a member.', 'wpcredits-program-manager' )
		);
		WPCPM_Settings_Rows::close_row( $provision, __( 'An address that already belongs to an account is left alone, and the institution is listed with the reason under No account, in Accounts. With this off, accounts are created only when somebody presses Create account there.', 'wpcredits-program-manager' ) );

		$this->close_section();

		// Which Administrator a new institution goes to: its section, with the heading every section has,
		// is drawn by the class that cleans what it posts.
		WPCPM_Institution_Areas::render_settings( $settings );

		$this->open_section(
			__( 'Landing page', 'wpcredits-program-manager' ),
			__( 'Where institution accounts go when they log in.', 'wpcredits-program-manager' ),
			'the-institutions-tab'
		);

		WPCPM_Settings_Rows::landing_row(
			'institution_home',
			__( 'Institution landing page', 'wpcredits-program-manager' ),
			! empty( $settings['institution_home'] ),
			__( 'Use the Institution Dashboard page as the institution dashboard', 'wpcredits-program-manager' ),
			__( 'Institution accounts go there when they log in and in place of the wp-admin Dashboard; their "Institution Dashboard" toolbar link is there either way.', 'wpcredits-program-manager' ),
			class_exists( 'WPCPM_Institutions_Dashboard' ) ? (string) WPCPM_Institutions_Dashboard::page_url() : '',
			__( 'Same exceptions as for mentors and students.', 'wpcredits-program-manager' )
		);

		$this->close_section();

		$this->open_section(
			__( 'When an institution leaves the pipeline', 'wpcredits-program-manager' ),
			self::site_keeps_institutions()
				? __( 'What happens to the people of an institution whose stage is moved out of the pipeline.', 'wpcredits-program-manager' )
				: __( 'What the sync does with the people of an institution that Airtable moves out of the pipeline.', 'wpcredits-program-manager' ),
			'the-institutions-tab'
		);

		// The section's heading says when; the row is what it decides, so the two do not repeat. The
		// answers are a group a screen reader names by the question the section asks, which gives
		// "Its people" its referent there, where the heading above is out of hearing.
		$its_people = __( 'Its people', 'wpcredits-program-manager' );

		printf(
			'<tr><th scope="row">%1$s</th><td><fieldset><legend class="screen-reader-text"><span>%2$s</span></legend><label><input type="radio" name="institution_on_inactive" value="revoke"%3$s> %4$s</label><br><label><input type="radio" name="institution_on_inactive" value="keep"%5$s> %6$s</label></fieldset><p class="description">%7$s</p>',
			esc_html( $its_people ),
			esc_html__( 'When an institution leaves the pipeline', 'wpcredits-program-manager' ),
			checked( $settings['institution_on_inactive'], 'revoke', false ),
			esc_html__( 'Remove its people, so they lose access to its students', 'wpcredits-program-manager' ),
			checked( $settings['institution_on_inactive'], 'keep', false ),
			esc_html__( 'Leave its people in place, its representatives seeing only the Overview and the Agreement', 'wpcredits-program-manager' ),
			esc_html__( 'Either way its agreement stops counting as recorded, and until it is back at an active stage its representatives see only the Overview and the Agreement.', 'wpcredits-program-manager' )
		);
		// Once the site keeps the record (release 2), a school's stage is moved on its Partnership card.
		WPCPM_Settings_Rows::close_row(
			$its_people,
			class_exists( 'WPCPM_Institutions_Index' ) && WPCPM_Institutions_Index::on_site()
				? __( 'An institution leaves the pipeline when its stage is moved, on its Partnership card, to one outside the ones the program treats as active, which the Advanced tab lists. An institution with no stage at all has not left: the Institutions check leaves it and its people alone. The accounts themselves are never deleted, and the agreement and the roster are kept.', 'wpcredits-program-manager' )
				: __( 'An institution leaves the pipeline when Airtable moves it to a stage outside the ones the program treats as active, which the Advanced tab lists. An institution with no stage at all has not left: the sync leaves it and its people alone. The accounts themselves are never deleted, and the agreement and the roster are kept.', 'wpcredits-program-manager' )
		);

		$this->close_section();

		$this->open_section(
			__( 'Collaboration Agreements', 'wpcredits-program-manager' ),
			__( 'How long a signed agreement or an application may wait for review, who is emailed about institutions, and where the agreement\'s wording lives.', 'wpcredits-program-manager' ),
			'the-institutions-tab'
		);

		printf(
			'<tr><th scope="row">%1$s</th><td><input type="number" class="small-text" name="agreement_review_days" min="1" max="60" value="%2$s"> %3$s<p class="description">%4$s</p></td></tr>',
			esc_html__( 'Agreement review', 'wpcredits-program-manager' ),
			esc_attr( (string) $settings['agreement_review_days'] ),
			esc_html__( 'days', 'wpcredits-program-manager' ),
			esc_html__( 'How long a signed agreement or an institution\'s application may wait before the queue marks it overdue, and an agreement before the nightly reminder names it.', 'wpcredits-program-manager' )
		);

		// One setting, honestly named (1.123.26): `agreement_notify` is the key
		// `WPCPM_Institutions::notify_managers()` writes to unless it is told another, so it is who
		// gets every email about institutions an Administrator is sent, not the agreements' alone. The
		// key and its value are kept; the label, the sentence and the notice say what it is.
		WPCPM_Settings_Rows::reviewers_row(
			'agreement_notify',
			__( 'Who is emailed about institutions', 'wpcredits-program-manager' ),
			(string) $settings['agreement_notify'],
			// A row's help is one sentence of 160 characters at most, so the items are named short
			// here and in full in the fold below.
			__( 'Unassigned applications, agreements, reminders, template problems, details changes and a last member leaving; with nobody named, all Administrators get them.', 'wpcredits-program-manager' ),
			array(
				__( 'They are: a new application from an institution that no area gives to an Administrator with an address, a signed agreement uploaded for review, the nightly reminder of agreements waiting past the review days, the notice that the agreement template cannot be used, an institution\'s details corrected, a request to correct them and its withdrawal, and an institution\'s last member leaving.', 'wpcredits-program-manager' ),
				__( 'Every Administrator account means every account with the WordPress Administrator role, technical ones too, so name somebody.', 'wpcredits-program-manager' ),
			),
			__( 'Nobody is named, so every Administrator account gets these emails.', 'wpcredits-program-manager' ),
			true
		);

		$wording = __( 'The agreement wording', 'wpcredits-program-manager' );
		$notes   = WPCPM_Settings_Rows::control_notes( 'agreement_doc_url', $wording );

		printf(
			'<tr><th scope="row">%1$s</th><td><input type="url" class="regular-text" id="wpcpm-agreement_doc_url" name="agreement_doc_url" value="%2$s" placeholder="%3$s"%5$s>%6$s<p class="description">%4$s</p>',
			esc_html( $wording ),
			esc_attr( (string) $settings['agreement_doc_url'] ),
			esc_attr__( 'https://docs.google.com/document/d/...', 'wpcredits-program-manager' ),
			esc_html__( 'The Google Doc the plugin\'s copy of the Collaboration Agreement came from, linked from the template in Agreements; Google addresses only.', 'wpcredits-program-manager' ),
			$notes['attrs'], // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Form_Errors::attrs().
			$notes['problem'] // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Form_Errors::problem().
		);
		WPCPM_Settings_Rows::close_row( $wording, __( 'Held on this site rather than in the code, because the document is editable by anyone holding its link and the plugin\'s source is public.', 'wpcredits-program-manager' ) );

		$this->close_section();

		$this->open_section(
			__( 'Semester reports', 'wpcredits-program-manager' ),
			__( 'When each institution\'s semester report is drafted, and who is told when it is.', 'wpcredits-program-manager' ),
			'the-institutions-tab'
		);

		printf(
			'<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="report_autodraft" value="1"%2$s> %3$s</label><p class="description">%4$s</p></td></tr>',
			esc_html__( 'Drafting', 'wpcredits-program-manager' ),
			checked( ! empty( $settings['report_autodraft'] ), true, false ),
			esc_html__( 'Draft each institution\'s semester report when the semester ends', 'wpcredits-program-manager' ),
			esc_html__( 'A daily job drafts a report for every finished semester and tells the Administrators; off, drafts are written only when an Administrator presses Draft now.', 'wpcredits-program-manager' )
		);

		printf(
			'<tr><th scope="row">%1$s</th><td><input type="number" class="small-text" name="report_autodraft_grace_days" min="7" max="365" value="%2$s"> %3$s<p class="description">%4$s</p></td></tr>',
			esc_html__( 'Drafting grace', 'wpcredits-program-manager' ),
			esc_attr( (string) $settings['report_autodraft_grace_days'] ),
			esc_html__( 'days', 'wpcredits-program-manager' ),
			esc_html__( 'How long after a semester ends the job waits for students still in progress before drafting anyway; the draft says how many were.', 'wpcredits-program-manager' )
		);

		WPCPM_Settings_Rows::reviewers_row(
			'report_notify',
			__( 'Who reviews reports', 'wpcredits-program-manager' ),
			(string) $settings['report_notify'],
			__( 'Addresses told when the job drafts a report; with none, every Administrator is written to.', 'wpcredits-program-manager' ),
			'',
			'',
			true
		);

		$this->close_section();
	}

	/**
	 * The Sponsors tab.
	 *
	 * @param array $settings Current settings.
	 */
	private function render_sponsor_settings( array $settings ) {
		$this->open_section(
			__( 'Applications', 'wpcredits-program-manager' ),
			__( 'Whether companies can apply to sponsor the program through the public form on this site.', 'wpcredits-program-manager' ),
			'the-sponsors-tab'
		);

		// The public application form, first on the tab because a sponsor's life on the site begins
		// with it. Off by default and switched on here, because turning it on publishes a page that
		// strangers can post to. The privacy policy the form links is named in the row's fold
		// (`policy_note()`).
		$apply_url = class_exists( 'WPCPM_Sponsor_Application' ) ? (string) WPCPM_Sponsor_Application::page_url() : '';

		$applications = __( 'Applications from sponsors', 'wpcredits-program-manager' );

		printf(
			'<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="sponsor_applications_enabled" value="1"%2$s> %3$s</label><p class="description">%4$s</p>',
			esc_html( $applications ),
			checked( ! empty( $settings['sponsor_applications_enabled'] ), true, false ),
			esc_html__( 'Take sponsor applications through the form on this site', 'wpcredits-program-manager' ),
			esc_html__( 'A public page anybody can post to.', 'wpcredits-program-manager' )
		);
		WPCPM_Settings_Rows::page_line( $apply_url );
		WPCPM_Settings_Rows::close_row( $applications, array( __( 'Every submission is stored for an Administrator to decide in Sponsor applications, a card on the Overview of the Administrator Dashboard, and nothing becomes a sponsor until somebody approves it. While this is off the page shows one sentence saying applications are closed.', 'wpcredits-program-manager' ), self::policy_note() ) );

		$this->close_section();

		$this->open_section(
			__( 'Landing page', 'wpcredits-program-manager' ),
			__( 'Where sponsor accounts go when they log in.', 'wpcredits-program-manager' ),
			'the-sponsors-tab'
		);

		// Named and drawn as the other three audiences' landing pages are, by the same row: the page's
		// address under the switch, or the sentence saying it is missing.
		WPCPM_Settings_Rows::landing_row(
			'sponsor_home',
			__( 'Sponsor landing page', 'wpcredits-program-manager' ),
			! empty( $settings['sponsor_home'] ),
			__( 'Send sponsor accounts to the Sponsor Dashboard when they log in', 'wpcredits-program-manager' ),
			__( 'Instead of the wp-admin Dashboard; mentors and accounts that can edit others\' posts or manage the program are left where WordPress sends them.', 'wpcredits-program-manager' ),
			class_exists( 'WPCPM_Sponsors_Dashboard' ) ? (string) WPCPM_Sponsors_Dashboard::page_url() : ''
		);

		$this->close_section();

		$this->open_section(
			__( 'When a sponsor is no longer Approved', 'wpcredits-program-manager' ),
			__( 'What happens to a sponsor\'s accounts when its status is no longer Approved.', 'wpcredits-program-manager' ),
			'the-sponsors-tab'
		);

		$on_inactive = isset( $settings['sponsor_on_inactive'] ) && 'revoke' === $settings['sponsor_on_inactive'] ? 'revoke' : 'keep';

		// The section's heading says when; the row is what it decides, so the two do not repeat. The
		// answers in the order and the words the other three leaving rules use, the one that removes
		// first; the default stays the second, Leave, since a pause is often short. They are a group a
		// screen reader names by the question the section asks, which gives "Its accounts" its
		// referent there.
		$its_accounts = __( 'Its accounts', 'wpcredits-program-manager' );

		printf(
			'<tr><th scope="row">%1$s</th><td><fieldset><legend class="screen-reader-text"><span>%2$s</span></legend><label><input type="radio" name="sponsor_on_inactive" value="revoke"%3$s> %4$s</label><br><label><input type="radio" name="sponsor_on_inactive" value="keep"%5$s> %6$s</label></fieldset><p class="description">%7$s</p>',
			esc_html( $its_accounts ),
			esc_html__( 'When a sponsor is no longer Approved', 'wpcredits-program-manager' ),
			checked( 'revoke', $on_inactive, false ),
			esc_html__( 'Remove its accounts from the sponsor, so they lose access to its Sponsor Dashboard', 'wpcredits-program-manager' ),
			checked( 'keep', $on_inactive, false ),
			esc_html__( 'Leave their access in place', 'wpcredits-program-manager' ),
			esc_html__( 'Nothing is ever deleted, and Paused and Not Moving Forward sponsors keep their accounts by default, because a pause is often short.', 'wpcredits-program-manager' )
		);
		WPCPM_Settings_Rows::close_row( $its_accounts, __( 'The status is the record: choose the other answer to have a change of status remove the accounts of a sponsor that is no longer Approved.', 'wpcredits-program-manager' ) );

		$this->close_section();

		// Named for the mail, not "Mail", which is a tab of its own, and not as its row is named,
		// which says who the mail goes to.
		$this->open_section(
			__( 'Interest mail', 'wpcredits-program-manager' ),
			__( 'Where a sponsor\'s interest, and its other mail for an Administrator, goes when no Administrator is assigned to the sponsor.', 'wpcredits-program-manager' ),
			'the-sponsors-tab'
		);

		// Every mail meant for a sponsor's program manager takes one road, the assigned manager, else
		// these addresses, else every manager (`WPCPM_Sponsor_Interests::mail_manager()`), and a new
		// application, which has no manager yet, comes here first (`WPCPM_Sponsor_Application`).
		WPCPM_Settings_Rows::reviewers_row(
			'sponsor_notify',
			__( 'Who is mailed', 'wpcredits-program-manager' ),
			isset( $settings['sponsor_notify'] ) ? (string) $settings['sponsor_notify'] : '',
			__( 'Addresses mailed in place of a sponsor\'s Administrator when it has none; with none here, every Administrator is written to.', 'wpcredits-program-manager' ),
			__( 'A sponsor\'s interests, a mentor it would like to sponsor, its signed agreement, a problem reported with one of its codes, a warning that its codes are running low, the mail thirty days before its term ends and the mails about the events it plans, changes or cancels go to its assigned Administrator, and to these addresses when it has none. Every new sponsor application comes here too, since a new application has no Administrator yet.', 'wpcredits-program-manager' ),
			'',
			true
		);

		$this->close_section();

		$this->open_section(
			__( 'Offers', 'wpcredits-program-manager' ),
			__( 'The sponsors\' logos and offers: how large a logo may be, where students and mentors see the offers, and when a pool of codes is running low.', 'wpcredits-program-manager' ),
			'the-sponsors-tab'
		);

		// The sponsors' own uploads and the logos sent with an application both go through
		// `WPCPM_Image_Upload`, which holds each to this size.
		printf(
			'<tr><th scope="row"><label for="logo_max_kb">%1$s</label></th><td><input type="number" min="100" max="8192" step="1" id="logo_max_kb" name="logo_max_kb" value="%2$d" /> %3$s<p class="description">%4$s</p></td></tr>',
			esc_html__( 'Largest logo', 'wpcredits-program-manager' ),
			isset( $settings['logo_max_kb'] ) ? (int) $settings['logo_max_kb'] : 1024,
			esc_html__( 'KB', 'wpcredits-program-manager' ),
			esc_html__( 'Applies to the logos sponsors upload and the ones sent with an application: PNG, JPEG and WebP only, never SVG.', 'wpcredits-program-manager' )
		);

		$sponsor_tools = __( 'Tools from our sponsors', 'wpcredits-program-manager' );

		printf(
			'<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="tools_students" value="1"%2$s> %3$s</label><br /><label><input type="checkbox" name="tools_mentors" value="1"%4$s> %5$s</label><p class="description">%6$s</p>',
			esc_html( $sponsor_tools ),
			checked( ! empty( $settings['tools_students'] ), true, false ),
			esc_html__( 'Show the section on the Student Report Card', 'wpcredits-program-manager' ),
			checked( ! empty( $settings['tools_mentors'] ), true, false ),
			esc_html__( 'Show the section on the Mentor Report Card', 'wpcredits-program-manager' ),
			esc_html__( 'The section lists the live offers, each with its claim button.', 'wpcredits-program-manager' )
		);
		WPCPM_Settings_Rows::close_row( $sponsor_tools, __( 'With the first box ticked, a student sees the offers open to students; with the second, a mentor sees the offers whose sponsor opened them to mentors. The Administrator Dashboard shows every live offer whatever these say.', 'wpcredits-program-manager' ) );

		$low_stock = __( 'Low-stock warning', 'wpcredits-program-manager' );

		printf(
			'<tr><th scope="row"><label for="offer_low_stock">%1$s</label></th><td><input type="number" min="1" max="1000" step="1" id="offer_low_stock" name="offer_low_stock" value="%2$d" /> %3$s<p class="description">%4$s</p>',
			esc_html( $low_stock ),
			isset( $settings['offer_low_stock'] ) ? (int) $settings['offer_low_stock'] : 10,
			esc_html__( 'codes left', 'wpcredits-program-manager' ),
			esc_html__( 'When a pool of one-time codes falls below this many, the sponsor and its Administrator are mailed once.', 'wpcredits-program-manager' )
		);
		WPCPM_Settings_Rows::close_row( $low_stock, __( 'This is the default for new offers; each offer can set its own.', 'wpcredits-program-manager' ) );

		$this->close_section();

		$this->render_tier_settings( $settings );
	}

	/**
	 * The Sponsors tab's last section: the switch that launches the sponsor tiers
	 * (`WPCPM_Sponsor_Tiers::live()`), and the grace date the daily run waits for (`grace_until()`).
	 *
	 * The switch keeps the name every sentence that points a manager at it uses ("while Sponsor tiers
	 * is switched on in Settings"), so the section is headed Tiers rather than repeat it. Its one
	 * sentence says what turning it on and off does to the Partners page; the list of everything else
	 * it turns on is long, and waits in its fold.
	 *
	 * @param array $settings Current settings.
	 */
	private function render_tier_settings( array $settings ) {
		$this->open_section(
			__( 'Tiers', 'wpcredits-program-manager' ),
			__( 'The switch that launches the sponsor tiers, and the day through which nothing a sponsor\'s tier does not cover goes dormant.', 'wpcredits-program-manager' ),
			'the-sponsors-tab'
		);

		$tiers = __( 'Sponsor tiers', 'wpcredits-program-manager' );

		printf(
			'<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="sponsor_tiers_live" value="1"%2$s> %3$s</label><p class="description">%4$s</p>',
			esc_html( $tiers ),
			checked( ! empty( $settings['sponsor_tiers_live'] ), true, false ),
			esc_html__( 'Launch the sponsor tiers', 'wpcredits-program-manager' ),
			esc_html__( 'Turning this on is the launch: it publishes the Partners page, and turning it off returns the page to draft.', 'wpcredits-program-manager' )
		);
		WPCPM_Settings_Rows::close_row(
			$tiers,
			array(
				__( 'It also turns on the Sponsors block and its strip on the landing page, the badge a sponsor puts on its own site, the application form\'s tier question, the handbook listing for Administrators, the partnership tiles a track\'s students see and the offers its partners keep for them, the description for the partner page, the caps a tier puts on posts, and the dormant state; on the Sponsor Dashboard, the At a glance tiles for the tier and for a returned event, the Sponsorship card, the Badge card and the badge in the Sponsor Dashboard\'s header, the Reports card and the reports a sponsor\'s members open there, and the Events card with its planner; and the events lists on the Student Report Card, the Mentor Report Card and the Institution Dashboard, with the Administrator Dashboard\'s Events card and the Overview\'s count of the events waiting, and the reminders the day before each approved event.', 'wpcredits-program-manager' ),
				__( 'Off until the program announces the tiers: while it is off, Administrators set tiers, terms and funded lines in each sponsor\'s record, and no sponsor sees them.', 'wpcredits-program-manager' ),
			)
		);

		WPCPM_Settings_Rows::text_row(
			'sponsor_tier_grace_until',
			__( 'Tier grace date', 'wpcredits-program-manager' ),
			$settings['sponsor_tier_grace_until'],
			__( 'Through this day, nothing a sponsor\'s tier does not cover goes dormant.', 'wpcredits-program-manager' ),
			'date',
			'',
			'',
			__( 'From the day after, the daily run applies the tiers as set.', 'wpcredits-program-manager' )
		);

		$this->close_section();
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
	 * Administrator Dashboard's and the Emails tool's tables are.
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
	 * capability, by display name.
	 *
	 * The query narrows by capability, and `user_can()` then decides per account, as
	 * `WPCPM_Institutions::managers()` does, so a capability another plugin took from a role or gave to
	 * one account is answered by the same test the screens use. Not that method: it leaves out an account
	 * with no address, and the list of who may connect is not a list of who can be written to.
	 *
	 * @return WP_User[]
	 */
	private static function accounts_that_manage() {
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
	 * No Save: nothing here is a setting. What each invitation says, and a test of it sent to
	 * yourself, are in the Emails tool, on its Templates tab, since 1.122.19; the tab's sample
	 * buttons went with that.
	 */
	private function render_mail_card() {
		self::section_heading(
			__( 'Invitations', 'wpcredits-program-manager' ),
			__( 'What each invitation says, and a test of it sent to your own address, are in WPCredits Program > Tools > Emails, on its Templates tab.', 'wpcredits-program-manager' ),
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

		// The Templates tab, whichever way the tool is reached, as Recent mail finds the Log.
		$tool = WPCPM_Tools::get( 'emails' );

		printf(
			'<p><a class="button" href="%1$s">%2$s</a></p>',
			esc_url( add_query_arg( 'tab', 'templates', $tool ? $tool->admin_url() : admin_url( 'admin.php?page=wpcpm-tool-emails' ) ) ),
			esc_html__( 'Open the email templates', 'wpcredits-program-manager' )
		);

		$this->render_mail_log();
	}

	/**
	 * The Mail tab's second section: where the record of sent email is.
	 *
	 * Until 1.122.18 this drew the plugin's last hundred emails from an option. The Emails tool's Log
	 * keeps every email the site sends for 30 days, so the section points there, with how many of
	 * them failed, when any did.
	 */
	private function render_mail_log() {
		self::section_heading(
			__( 'Recent mail', 'wpcredits-program-manager' ),
			__( 'Every email the site sends is kept for 30 days in WPCredits Program > Tools > Emails, where it can be searched and filtered.', 'wpcredits-program-manager' ),
			'the-mail-tab'
		);

		// The Log tab, whichever way the tool is reached: through the registry, or, with the tool
		// filtered out of it, at the address it would have.
		$tool = WPCPM_Tools::get( 'emails' );
		$log  = add_query_arg( 'tab', 'log', $tool ? $tool->admin_url() : admin_url( 'admin.php?page=wpcpm-tool-emails' ) );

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
				esc_url( add_query_arg( 'status', WPCPM_Mail_Log::STATUS_FAILED, $log ) ),
				esc_html__( 'Show the failed emails', 'wpcredits-program-manager' )
			);
		}

		printf( '<p><a class="button" href="%1$s">%2$s</a></p>', esc_url( $log ), esc_html__( 'Open the email log', 'wpcredits-program-manager' ) );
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
				'note'     => __( 'Everything the site writes to Airtable needs it, student registrations among them. Changing a mentor\'s status when you promote them: without it the Mentor Status Checker can still run in report-only mode, but promoting fails. It also writes the Mentors row a mentor made from an application gets, a new row or the Status of the row that already holds the person: without it that mentor is made and invited all the same, and Airtable\'s refusal waits on the application. The launch\'s check row, which WP-CLI writes and deletes, needs it too.', 'wpcredits-program-manager' ),
			),
			array(
				'scope'    => 'schema.bases:read',
				'required' => __( 'Required for student registrations, optional otherwise', 'wpcredits-program-manager' ),
				'note'     => __( 'Student registrations are written to Airtable only with it: without it they wait on this site. Listing the bases, tables, columns, statuses and stages the Settings tabs and the Mentor Status Checker\'s screen offer, and reading each column\'s description from Airtable. Without it each of those settings is typed, and the built-in descriptions are shown instead. It also lets the Mentors row a mentor made from an application gets carry the applicant\'s answers: without it the row holds the name, profile, email and Status alone, and the site never updates it later.', 'wpcredits-program-manager' ),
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
	 * it set aside, in the Watch card's UTC form. '' when there is nothing to say, or where the switch or that card is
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
		// does. Release 2 puts the record's own switch beside it.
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
					__( 'No page reads that record until the move; the Watch view\'s card Students and mentors move shows what each fill found.', 'wpcredits-program-manager' ),
					__( 'Off, the syncs read Airtable as they do now and fill nothing.', 'wpcredits-program-manager' ),
				)
			);
		}

		// Which side keeps the record of students and mentors (Students and mentors off Airtable, release 2), drawn as the
		// two rows above are. It is turned on by the switch's command on the day of the move and never by this box, so a
		// Save that ticks it is refused with the command's sentence; unticked, it is the way back. A sentence the last
		// Save kept for it (that refusal, or that it was left on) is drawn at the box, which then carries the id the
		// summary leads to; with none, the row is as it always was. While the site keeps the record, the time the switch
		// turned it on, once the switch has stamped it, in the Watch card's UTC form, or "the switch" where that card is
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
		$stop_says_how = '' !== self::way_back_stop( 'advanced' ) && ! self::way_back_said( 'advanced' )['refused'];
		$went_back     = class_exists( 'WPCPM_People' ) ? self::way_back_line( WPCPM_People::on_site(), $stop_says_how ) : '';

		if ( '' !== $went_back ) {
			printf( '<p class="description">%s</p>', esc_html( $went_back ) );
		}

		$way_back = self::way_back_said( 'advanced' );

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

		$stages = WPCPM_Settings_Choices::institution_stages( $settings );
		$why    = WPCPM_Settings_Choices::why_empty( 'institution_stages', $settings );

		WPCPM_Settings_Rows::select_row( 'institution_new_stage', __( 'Institution starting stage', 'wpcredits-program-manager' ), $settings['institution_new_stage'], $stages, $schools ? __( 'The stage an institution starts at when its application is approved; the stage cannot be left blank.', 'wpcredits-program-manager' ) : __( 'The Current Stage an institution is created at in Airtable when its application is approved; the stage cannot be left blank.', 'wpcredits-program-manager' ), WPCPM_Settings_Rows::typed( 'stage', $why ) );

		WPCPM_Settings_Rows::checklist_row(
			'institution_active_stages',
			__( 'Institution pipeline stages', 'wpcredits-program-manager' ),
			WPCPM_Settings::clean_list( (array) $settings['institution_active_stages'] ),
			$stages,
			__( 'An institution at any of these stages is in the pipeline, and one moved to a stage outside the list has left it, so the list cannot be left empty.', 'wpcredits-program-manager' ),
			array(),
			WPCPM_Settings_Rows::typed( 'stages', $why ),
			array(),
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
		WPCPM_Settings_Rows::number_row( 'application_rejected_days', __( 'Rejected kept for (days)', 'wpcredits-program-manager' ), $settings['application_rejected_days'], 30, 3650, __( 'A rejected, declined or lapsed application is deleted this many days after the decision, and one the checks held, after the last thing that happened to it.', 'wpcredits-program-manager' ) );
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
}
