<?php
/**
 * The Administrator Dashboard: every queue on one page, for program managers.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The page program managers work from.
 *
 * Built exactly like the Institution Dashboard (design of 4 September 2026, decision 1):
 * one page the module creates and adopts by slug, gated to the administrator level with
 * `metadata_exists()`, a block and a shortcode that both reach `render()`, and one
 * `render()` that draws one sentence under the title, the attention strip, the cards in their
 * three groups and, last, the Tools section and the resources. The groups and the order of the
 * cards in each are `groups()`'s.
 */
final class WPCPM_Administrators_Dashboard {
	/** The shortcode, for a page the plugin did not create. */
	const SHORTCODE = 'wpcpm_administrator_dashboard';
	/** The block. */
	const BLOCK = 'wpcpm/administrator-dashboard';
	/** The page the plugin created, by ID. */
	const OPT_PAGE = 'wpcpm_administrator_page_id';
	/** The stylesheet handle; the theme's skin depends on it when it is registered. */
	const STYLE = 'wpcpm-administrator-dashboard';
	/** The slug, which is also the theme template's name: `page-administrator-dashboard.html`. */
	const SLUG = 'administrator-dashboard';
	/** Whether the title rename for TITLE_VERSION has run. */
	const OPT_TITLE_FIXED = 'wpcpm_administrator_page_title_fixed';
	/** Bumped when the product renames the page; `maybe_rename_page()` follows once. */
	const TITLE_VERSION = 1;
	/** Titles a previous version gave the page. None yet. */
	const OLD_TITLES = array();
	/** The module id `WPCPM_Dashboards::nothing_to_show()` knows. */
	const MODULE = 'administrators';
	/** The query argument a view is asked for by, which the cohort timeline asks by too. */
	const VIEW_ARG = 'wpcpm_view';
	/**
	 * The view of the program's numbers and the Tools from our sponsors (1.123.69), called The program on
	 * the page since 1.123.71 (the owner, 11 November 2026, asking what "Reference" meant). Its address
	 * keeps `?wpcpm_view=reference`, so a link saved before still opens it.
	 */
	const VIEW_REFERENCE = 'reference';
	/**
	 * The Partnerships view (Institutions off Airtable, release 2, Task 16): every school's talks, at `?wpcpm_view=talks`
	 * (`WPCPM_Institution_Talks_View::shown()`).
	 */
	const VIEW_TALKS = 'talks';
	/**
	 * The AI Mentor transcripts view (AI Mentor R3): what the AI Mentor said to each account, at `?wpcpm_view=ai-mentor`, which
	 * the Student Report Card's manager line links to with the student's record.
	 */
	const VIEW_AI_MENTOR = 'ai-mentor';
	/**
	 * The Students view (People release 2): every enrollment from the site's record, at `?wpcpm_view=students`, read only
	 * until the site keeps the record. Drawn by `WPCPM_Students_View`.
	 */
	const VIEW_STUDENTS = 'students';
	/**
	 * The Mentors view (People release 2), at `?wpcpm_view=mentors`, drawn by `WPCPM_Mentors_View` once that class is loaded.
	 */
	const VIEW_MENTORS = 'mentors';
	/**
	 * The Mentor impact view, at `?wpcpm_view=mentor-impact`, drawn by `WPCPM_Mentor_Impact_View`: only while the site
	 * keeps the record, since its figures are counted from it (`mentor_impact_shown()`).
	 */
	const VIEW_MENTOR_IMPACT = 'mentor-impact';
	/**
	 * The Mentor activity view, at `?wpcpm_view=mentor-activity`, drawn by `WPCPM_Mentor_Activity_View`: how the mentors use
	 * the site and the hours they gave, only while the site keeps the record. Until then the card Mentor engagement on The
	 * program says the first.
	 */
	const VIEW_MENTOR_ACTIVITY = 'mentor-activity';
	/**
	 * The Agreements view, at `?wpcpm_view=institution-agreements`, drawn by `WPCPM_Institution_Agreements_View`: every
	 * school's Collaboration Agreement, only while the site keeps the record of institutions.
	 */
	const VIEW_AGREEMENTS = 'institution-agreements';
	/**
	 * The Semester reports view, at `?wpcpm_view=institution-reports`, drawn by `WPCPM_Institution_Reports_View`: the
	 * drafts to review, the semesters due and the approved reports, only while the site keeps the record of institutions.
	 */
	const VIEW_REPORTS = 'institution-reports';
	/**
	 * The Accounts view, at `?wpcpm_view=institution-accounts`, drawn by `WPCPM_Institution_Accounts_View`: the schools
	 * with no account and the people to invite, only while the site keeps the record of institutions.
	 */
	const VIEW_ACCOUNTS = 'institution-accounts';

	/**
	 * The Registrations view, at `?wpcpm_view=student-registrations`, drawn by `WPCPM_Student_Registrations_View`: what
	 * students sent through the registration form, and what each one needs, once the site keeps the record (1.123.140).
	 */
	const VIEW_REGISTRATIONS = 'student-registrations';
	/**
	 * The Settings page, at `?wpcpm_view=settings`, drawn by `WPCPM_Settings_View`: the program's settings, a card for each
	 * thing they are about, whether the site keeps the record or not (1.123.144).
	 */
	const VIEW_SETTINGS = 'settings';
	/** The emails the site sends, their texts, their log and the footer they end with. */
	const VIEW_EMAILS = 'emails';
	/** Tools and resources, `WPCPM_Resources`: at the same address on all five dashboards. */
	const VIEW_TOOLS = 'tools';
	/**
	 * The Mentor applications view, at `?wpcpm_view=mentor-applications`, drawn by `WPCPM_Mentor_Applications_View`: what
	 * people who want to mentor wrote, and the decision on each, once the site keeps the record (1.123.141).
	 */
	const VIEW_MENTOR_APPLICATIONS = 'mentor-applications';
	/**
	 * The Sponsors view, at `?wpcpm_view=sponsors`, drawn by `WPCPM_Sponsors_View`: every company with its account and its
	 * agreement, and one company's own page at `ARG_SPONSOR`, once the sponsors' move to the site is complete (1.123.143).
	 * The card on The program has the same key, so a link to that one is `card_url()`'s and never `view_url()`'s.
	 */
	const VIEW_SPONSORS = 'sponsors';
	/**
	 * The Offers and codes view, at `?wpcpm_view=sponsor-offers`, drawn by `WPCPM_Sponsor_Offers_View`: every offer, and who
	 * claimed a code (1.123.143).
	 */
	const VIEW_SPONSOR_OFFERS = 'sponsor-offers';
	/**
	 * The Students gone quiet view, at `?wpcpm_view=students-quiet`, drawn by `WPCPM_Quiet_Students_View`: the students
	 * nobody has heard from, only while the site looks for them (1.123.148).
	 */
	const VIEW_STUDENTS_QUIET = 'students-quiet';
	/** The Track Builder, at `?wpcpm_view=tracks`, drawn by `WPCPM_Tracks_View` once the site keeps the record. */
	const VIEW_TRACKS = 'tracks';
	/**
	 * The Mentor Status Checker, at `?wpcpm_view=mentor-status-checker`, drawn by `WPCPM_Mentor_Checker_View`: who has
	 * completed the mentor course, and the press that makes them mentors.
	 */
	const VIEW_CHECKER = 'mentor-status-checker';
	/** The argument that opens an enrollment's card inside the Students view. */
	const ARG_ENROLLMENT = 'wpcpm_enrollment';
	/** A queue's card asked for by its key, so it is drawn while nothing waits in it (`asked_queue()`). */
	const ARG_CARD = 'wpcpm_card';
	/** The argument that opens a mentor's card inside the Mentors view. */
	const ARG_MENTOR = 'wpcpm_mentor';
	/** The argument that opens one school's page inside a view of the Institutions group, by its record. */
	const ARG_INSTITUTION = 'wpcpm_institution';
	/** The argument that opens one company's page inside the Sponsors view, by its key; the old screen's name for it. */
	const ARG_SPONSOR = 'wpcpm_sponsor';
	/**
	 * What each view but the Overview holds, by its anchor's key: a link to a card goes to the view that draws it
	 * (`card_url()`), and every other card is the Overview's. The students gone quiet, the cohort timeline and the offers
	 * are a page each, with the anchor on its head; the cards of Settings are on its page Site checks. A card that two
	 * views name is the first one's that is drawn now: Mentor engagement moved from The program to Mentor activity.
	 */
	const VIEW_CARDS = array(
		'mentor-activity' => array( 'mentor-engagement' ),
		'reference'       => array( 'sponsors', 'programs', 'mentor-engagement', 'mentor-impact' ),
		'talks'           => array( 'add-lead' ),
		'students-quiet'  => array( 'quiet-students' ),
		'cohort-timeline' => array( 'cohort-timeline' ),
		'sponsor-offers'  => array( 'offers-low' ),
		'sponsors'        => array( 'interests', 'tiers-ending' ),
		'settings'        => array( 'health', 'emails-codes', 'people-move' ),
	);
	/** What the menu marks as current on the Administrator guide (1.123.70), which is a page of its own, not a view. */
	const VIEW_GUIDE = 'guide';
	/** Program updates: what the menu marks as current on an update (1.123.71), a post of its own, and the view that holds Notices (`WPCPM_Notices_View`). */
	const VIEW_UPDATES = 'updates';
	/**
	 * What this page's groups ask of the dashboards' group printer, `WPCPM_Dashboard_Card::group()`,
	 * besides their own id, heading, sentence and cards: the page's classes, which the theme's
	 * rules for this page key on.
	 */
	const GROUP = array(
		'group_class' => 'wpcpm-administrator__group',
		'title_class' => 'wpcpm-administrator__group-title',
		'lead_class'  => 'wpcpm-administrator__group-lead',
	);

	/**
	 * Hooks. Called from `WPCPM_Administrators::boot()`.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'init', array( __CLASS__, 'maybe_rename_page' ), 20 );
	}

	/**
	 * The stylesheet, the shortcode and the block.
	 */
	public static function register() {
		self::register_assets();

		add_shortcode( self::SHORTCODE, array( __CLASS__, 'render' ) );

		$block_dir = WPCPM_PLUGIN_DIR . 'blocks/administrator-dashboard';

		if ( function_exists( 'register_block_type' ) && file_exists( $block_dir . '/block.json' ) ) {
			register_block_type( $block_dir, array( 'render_callback' => array( __CLASS__, 'render_block' ) ) );
		}
	}

	/**
	 * Register (but do not enqueue) the stylesheet.
	 *
	 * Public because the Sponsor Dashboard's sheet and the cohort timeline's depend on this one: the cards'
	 * rows of the Sponsor Dashboard are dressed here, so it asks this class for the sheet, the way both
	 * pages ask the mentors' class for theirs.
	 */
	public static function register_assets() {
		// The Tools section's whole base look lives in the mentors' stylesheet, as it does for
		// the other three dashboards; without this dependency it drew as a plain bulleted list
		// with full-size logos (final review of Phase S2, finding 3).
		WPCPM_Mentors_Dashboard::register_assets();

		if ( ! wp_style_is( self::STYLE, 'registered' ) ) {
			wp_register_style(
				self::STYLE,
				WPCPM_PLUGIN_URL . 'assets/css/administrator.css',
				array( WPCPM_Mentors_Dashboard::STYLE ),
				WPCPM_VERSION
			);
		}

		// The frame of the version 3 concepts: the top bar, the menu and the main area (1.123.69).
		WPCPM_Dashboard_Frame::register_assets();

		// The Upcoming cohorts card and the cohort timeline view it opens (1.123.68).
		if ( class_exists( 'WPCPM_Cohort_Timeline_View' ) ) {
			WPCPM_Cohort_Timeline_View::register_assets();
		}

		// The AI Mentor transcripts view (AI Mentor R3).
		if ( class_exists( 'WPCPM_Tutor_Transcripts_View' ) ) {
			WPCPM_Tutor_Transcripts_View::register_assets();
		}
	}

	/**
	 * The block's render callback.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function render_block( $attributes ) {
		return self::render( is_array( $attributes ) ? $attributes : array() );
	}

	/**
	 * The page title, written once.
	 *
	 * @return string
	 */
	public static function title() {
		return __( 'Administrator Dashboard', 'wpcredits-program-manager' );
	}

	/**
	 * Rename the page once per TITLE_VERSION, only when it still carries an old title.
	 */
	public static function maybe_rename_page() {
		if ( (int) get_option( self::OPT_TITLE_FIXED ) >= self::TITLE_VERSION ) {
			return;
		}

		// Written first, whatever happens next: a rename that fails should not be retried
		// on every request of every visitor.
		update_option( self::OPT_TITLE_FIXED, self::TITLE_VERSION, false );

		$page_id = (int) get_option( self::OPT_PAGE );
		$page    = $page_id ? get_post( $page_id ) : null;

		if ( $page instanceof WP_Post && in_array( (string) $page->post_title, self::OLD_TITLES, true ) ) {
			wp_update_post(
				array(
					'ID'         => $page_id,
					'post_title' => self::title(),
				)
			);
		}
	}

	/**
	 * The page: the stored one, else the one at the slug, else a new one. Gated either way.
	 *
	 * A site that has the page but not the option (restored from a backup, or migrated)
	 * adopts it rather than creating a second one at `administrator-dashboard-2`.
	 *
	 * @return int The page ID, or 0.
	 */
	public static function ensure_page() {
		$page_id = (int) get_option( self::OPT_PAGE );

		if ( $page_id ) {
			$page = get_post( $page_id );

			if ( $page instanceof WP_Post && 'trash' !== $page->post_status ) {
				self::gate_page( $page_id );

				return $page_id;
			}
		}

		$existing = get_page_by_path( self::SLUG );

		if ( $existing instanceof WP_Post && 'trash' !== $existing->post_status ) {
			update_option( self::OPT_PAGE, (int) $existing->ID, false );
			self::gate_page( (int) $existing->ID );

			return (int) $existing->ID;
		}

		// The second argument is what makes a failure a WP_Error rather than 0: without it,
		// is_wp_error( $page_id ) below can never be true, the same way WPCPM_Institutions_
		// Dashboard::ensure_page() asks.
		$page_id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => self::title(),
				'post_name'    => self::SLUG,
				'post_content' => '<!-- wp:' . self::BLOCK . ' /-->',
			),
			true
		);

		if ( ! $page_id || is_wp_error( $page_id ) ) {
			return 0;
		}

		update_option( self::OPT_PAGE, (int) $page_id, false );
		self::gate_page( (int) $page_id );

		return (int) $page_id;
	}

	/**
	 * Gate the page to the administrator level, once.
	 *
	 * `metadata_exists()` and not the value: the level is registered with a default of
	 * `public`, so `get_post_meta()` reads a brand-new page as deliberately public and never
	 * gates it, which is how the Institution Dashboard first came up on the live site.
	 *
	 * @param int $page_id The page.
	 */
	private static function gate_page( $page_id ) {
		if ( ! metadata_exists( 'post', (int) $page_id, WPCPM_Content_Access::META_KEY ) ) {
			update_post_meta( (int) $page_id, WPCPM_Content_Access::META_KEY, WPCPM_Roles::ROLE_ADMIN );
		}
	}

	/**
	 * The page's address, or '' while there is no published page.
	 *
	 * @return string
	 */
	public static function page_url() {
		$page_id = (int) get_option( self::OPT_PAGE );

		if ( ! $page_id || 'publish' !== get_post_status( $page_id ) ) {
			return '';
		}

		return (string) get_permalink( $page_id );
	}

	/**
	 * What a screen says in place of the page's address while `page_url()` has none.
	 *
	 * Here, beside the page it is about, because several screens print it, Settings and the Institutions and Sponsors screens
	 * in wp-admin, where a link to the page would stand, and a sentence written out on each would be
	 * several sentences the day one of them is reworded.
	 *
	 * @return string The sentence, translated and not escaped.
	 */
	public static function page_missing() {
		return __( 'The Administrator Dashboard page is missing. Re-activate the plugin to recreate it.', 'wpcredits-program-manager' );
	}

	/**
	 * The page. The block and the shortcode both land here.
	 *
	 * The capability is checked here as well as by the page's level, because a page can be
	 * reached through the shortcode in some other post.
	 *
	 * @param array $attributes `title`.
	 * @return string
	 */
	public static function render( $attributes = array() ) {
		$atts = shortcode_atts( array( 'title' => '' ), is_array( $attributes ) ? $attributes : array(), self::SHORTCODE );

		wp_enqueue_style( self::STYLE );

		// Every form on this page prints `data-wpcpm-once`; the guard is inert without the
		// script, and the Institution Dashboard shipped once that way.
		if ( ! wp_script_is( 'wpcpm-forms', 'registered' ) ) {
			wp_register_script( 'wpcpm-forms', WPCPM_PLUGIN_URL . 'assets/js/forms.js', array(), WPCPM_VERSION, true );
		}

		wp_enqueue_script( 'wpcpm-forms' );

		// A tile, a link in a mail or a decision's way back lands on a card's anchor, and a browser
		// that follows a link to a closed card leaves it closed: the dashboards' opener, the one the
		// Sponsor Dashboard's cards use, opens it.
		WPCPM_Dashboard_Card::enqueue_opener();

		if ( ! is_user_logged_in() ) {
			// Same shape as WPCPM_Institutions_Dashboard::render() for a logged-out visitor: a
			// sentence and a way back in, not a dead end nobody without an account can do
			// anything with.
			return self::notice(
				__( 'Log in to see the Administrator Dashboard.', 'wpcredits-program-manager' ),
				wp_login_url( get_permalink() ),
				__( 'Log in', 'wpcredits-program-manager' )
			);
		}

		$viewer = wp_get_current_user();

		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			return self::notice( WPCPM_Dashboards::nothing_to_show( self::MODULE, false ) );
		}

		$view   = self::view();
		$data   = WPCPM_Administrators_Cards::collect( self::parts_of( $view ) );
		$counts = WPCPM_Administrators_Cards::counts( $data );

		WPCPM_Dashboard_Card::forget();

		$wait = self::waiting( $data, $counts );

		// The page names itself to the switch of the shared parts while it draws (design 3.5): the shared renderers it
		// calls, which other pages draw too, print the parts here; its own cards are on the parts alone.
		WPCPM_UI::enter( 'administrator' );

		try {
			ob_start();

			// The frame of the version 3 concepts (1.123.69): the top bar, the menu and the main area. The
			// page's own wrapper and classes stay inside the main area, so every rule the cards were dressed
			// by still reaches them. Every view here is the dashboard's own page, so the frame has its name: an update's
			// post and the guide, which are pages of their own, open the frame themselves with theirs.
			WPCPM_Dashboard_Frame::open( array( 'page' => 'administrator' ) + self::frame_args( $view, $wait, $counts ) );

			printf( '<div class="wpcpm-dashboard wpcpm-administrator wpcpm-administrator--%1$s%2$s">', esc_attr( $view ), esc_attr( WPCPM_UI::root_class() ) );

			WPCPM_Two_Factor::prompt( $viewer );

			if ( '' !== trim( (string) $atts['title'] ) ) {
				printf( '<h2 class="wpcpm-dashboard__title">%s</h2>', esc_html( $atts['title'] ) );
			}

			if ( 'cohort-timeline' === $view ) {
				WPCPM_Cohort_Timeline_View::render_view( ! empty( $data['cohort_timeline'] ) ? (array) $data['cohort_timeline'] : WPCPM_Cohort_Timeline::report(), self::page_name() );
			} elseif ( self::VIEW_AI_MENTOR === $view ) {
				WPCPM_Tutor_Transcripts_View::render_view( self::page_name() );
			} elseif ( self::VIEW_REFERENCE === $view ) {
				self::render_reference( $data, $viewer );
			} elseif ( self::VIEW_TALKS === $view ) {
				self::render_talks( $viewer );
			} elseif ( self::VIEW_STUDENTS === $view ) {
				WPCPM_Students_View::render( self::people_frame() );
			} elseif ( self::VIEW_MENTORS === $view && class_exists( 'WPCPM_Mentors_View' ) ) {
				call_user_func( array( 'WPCPM_Mentors_View', 'render' ), self::people_frame() );
			} elseif ( self::VIEW_MENTOR_IMPACT === $view && self::mentor_impact_shown() ) {
				WPCPM_Mentor_Impact_View::render( self::people_frame() );
			} elseif ( self::VIEW_MENTOR_ACTIVITY === $view && self::is_view( $view ) ) {
				WPCPM_Mentor_Activity_View::render( self::people_frame() );
			} elseif ( self::VIEW_AGREEMENTS === $view ) {
				WPCPM_Institution_Agreements_View::render( self::people_frame() );
			} elseif ( self::VIEW_ACCOUNTS === $view ) {
				WPCPM_Institution_Accounts_View::render( self::people_frame() );
			} elseif ( self::VIEW_REPORTS === $view ) {
				WPCPM_Institution_Reports_View::render( self::people_frame() );
			} elseif ( self::VIEW_REGISTRATIONS === $view ) {
				WPCPM_Student_Registrations_View::render( self::people_frame() );
			} elseif ( self::VIEW_STUDENTS_QUIET === $view ) {
				WPCPM_Quiet_Students_View::render( self::people_frame() + array( 'quiet_students' => $data['quiet_students'] ) );
			} elseif ( self::VIEW_SETTINGS === $view ) {
				WPCPM_Settings_View::render(
					self::people_frame() + array(
						// Read only when the settings draw that page: it asks after every scheduled task.
						'checks' => static function () {
							self::render_checks( WPCPM_Administrators_Cards::health(), WPCPM_Institution_Roster::locked_today() );
						},
					)
				);
			} elseif ( self::VIEW_UPDATES === $view ) {
				WPCPM_Notices_View::render( self::people_frame() );
			} elseif ( self::VIEW_TOOLS === $view ) {
				WPCPM_Resources_View::render( self::people_frame() );
			} elseif ( self::VIEW_MENTOR_APPLICATIONS === $view ) {
				WPCPM_Mentor_Applications_View::render( self::people_frame() );
			} elseif ( self::VIEW_CHECKER === $view ) {
				WPCPM_Mentor_Checker_View::render( self::people_frame() );
			} elseif ( self::VIEW_SPONSORS === $view ) {
				WPCPM_Sponsors_View::render(
					self::people_frame() + array(
						'interests'    => $data['interests'],
						'tiers_ending' => $data['tiers_ending'],
					)
				);
			} elseif ( self::VIEW_SPONSOR_OFFERS === $view ) {
				WPCPM_Sponsor_Offers_View::render( self::people_frame() );
			} elseif ( self::VIEW_TRACKS === $view ) {
				WPCPM_Tracks_View::render( self::people_frame() );
			} elseif ( self::VIEW_EMAILS === $view ) {
				WPCPM_Emails_View::render( self::people_frame() );
			} else {
				self::render_overview( $data, $wait );
			}

			echo '</div>';

			WPCPM_Dashboard_Frame::close();
		} finally {
			WPCPM_UI::leave();
		}

		return WPCPM_Dashboard_Card::settle( (string) ob_get_clean() );
	}

	/**
	 * What a view draws of `WPCPM_Administrators_Cards::collect()` beside what waits, which the menu counts on every view.
	 *
	 * @param string $view One of the page's views.
	 * @return string[]|null Names of `WPCPM_Administrators_Cards::PARTS`; null, every one, for the Overview.
	 */
	private static function parts_of( $view ) {
		switch ( (string) $view ) {
			case 'overview':
				return null;
			case 'cohort-timeline':
				return array( 'cohort_timeline' );
			case self::VIEW_REFERENCE:
				return array( 'sponsors', 'programs', 'mentor_engagement', 'mentor_impact' );
			case self::VIEW_STUDENTS_QUIET:
				return array( 'quiet_students' );
			case self::VIEW_SPONSORS:
				return array( 'interests', 'tiers_ending' );
		}

		return array();
	}

	/**
	 * Whether the page has the Mentor impact view: its class is loaded and the site keeps the record its figures are
	 * counted from. Until then the view's address draws the Overview and the menu has no row for it.
	 *
	 * @return bool
	 */
	private static function mentor_impact_shown() {
		return class_exists( 'WPCPM_Mentor_Impact_View' ) && WPCPM_Mentor_Impact_View::shown();
	}

	/**
	 * Which of the page's views this request asks for: the Overview, the cohort timeline (1.123.68) or the
	 * Reference view (1.123.69), each at the page's own address with `?wpcpm_view=`.
	 *
	 * @return string `overview`, `cohort-timeline`, `ai-mentor`, `reference`, `students`, `mentors` or `mentor-impact`; the
	 *                Students view is always answered, the Mentors view only while its class is loaded, and the Mentor
	 *                impact view only while the site keeps the record.
	 */
	private static function view() {
		if ( class_exists( 'WPCPM_Cohort_Timeline_View' ) && WPCPM_Cohort_Timeline_View::is_requested() ) {
			return 'cohort-timeline';
		}

		if ( class_exists( 'WPCPM_Tutor_Transcripts_View' ) && WPCPM_Tutor_Transcripts_View::is_requested() ) {
			return self::VIEW_AI_MENTOR;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A view to read, which changes nothing.
		$asked = isset( $_GET[ self::VIEW_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::VIEW_ARG ] ) ) : '';

		return self::is_view( $asked ) ? $asked : 'overview';
	}

	/**
	 * The argument that names which of a view's lists is shown, for a press that comes back to the list it was made on.
	 *
	 * @param string $view One of the dashboard's views.
	 * @return string '' for a view whose list has nothing to come back to.
	 */
	public static function show_arg( $view ): string {
		$views = array(
			self::VIEW_AGREEMENTS          => 'WPCPM_Institution_Agreements_View',
			self::VIEW_REPORTS             => 'WPCPM_Institution_Reports_View',
			self::VIEW_ACCOUNTS            => 'WPCPM_Institution_Accounts_View',
			self::VIEW_REGISTRATIONS       => 'WPCPM_Student_Registrations_View',
			self::VIEW_STUDENTS_QUIET      => 'WPCPM_Quiet_Students_View',
			self::VIEW_MENTOR_APPLICATIONS => 'WPCPM_Mentor_Applications_View',
			self::VIEW_CHECKER             => 'WPCPM_Mentor_Checker_View',
			self::VIEW_SPONSORS            => 'WPCPM_Sponsors_View',
			self::VIEW_SPONSOR_OFFERS      => 'WPCPM_Sponsor_Offers_View',
			self::VIEW_EMAILS              => 'WPCPM_Emails_View',
			self::VIEW_TOOLS               => 'WPCPM_Resources_View',
		);
		$class = $views[ (string) $view ] ?? '';

		return '' !== $class && class_exists( $class ) ? (string) constant( $class . '::ARG_SHOW' ) : '';
	}

	/**
	 * Whether the page draws a view now, asked for by its name in `?wpcpm_view=`: what `view()` answers with, what a
	 * press may go back to (`WPCPM_Return`) and what an old address may lead to (`WPCPM_Admin_Redirects`). The AI Mentor
	 * transcripts, which read their own request, are not asked here. A name that is no view, as `watch` is since 1.123.148,
	 * draws the Overview.
	 *
	 * @param string $view The view's name.
	 * @return bool
	 */
	public static function is_view( $view ) {
		switch ( (string) $view ) {
			case self::VIEW_REFERENCE:
			case self::VIEW_STUDENTS:
			case self::VIEW_TOOLS:
				return true;
			case 'cohort-timeline':
				return class_exists( 'WPCPM_Cohort_Timeline_View' );
			case self::VIEW_SETTINGS:
				return class_exists( 'WPCPM_Settings_View' );
			case self::VIEW_UPDATES:
				return class_exists( 'WPCPM_Notices_View' );
			case self::VIEW_TALKS:
				return self::talks_shown();
			case self::VIEW_MENTORS:
				return class_exists( 'WPCPM_Mentors_View' );
			case self::VIEW_MENTOR_IMPACT:
				return self::mentor_impact_shown();
			case self::VIEW_MENTOR_ACTIVITY:
				return class_exists( 'WPCPM_Mentor_Activity_View' ) && WPCPM_Mentor_Activity_View::shown();
			case self::VIEW_AGREEMENTS:
				return class_exists( 'WPCPM_Institution_Agreements_View' ) && WPCPM_Institution_Agreements_View::shown();
			case self::VIEW_ACCOUNTS:
				return class_exists( 'WPCPM_Institution_Accounts_View' ) && WPCPM_Institution_Accounts_View::shown();
			case self::VIEW_REPORTS:
				return class_exists( 'WPCPM_Institution_Reports_View' ) && WPCPM_Institution_Reports_View::shown();
			case self::VIEW_REGISTRATIONS:
				return class_exists( 'WPCPM_Student_Registrations_View' ) && WPCPM_Student_Registrations_View::shown();
			case self::VIEW_STUDENTS_QUIET:
				return class_exists( 'WPCPM_Quiet_Students_View' ) && WPCPM_Quiet_Students_View::shown();
			case self::VIEW_MENTOR_APPLICATIONS:
				return class_exists( 'WPCPM_Mentor_Applications_View' ) && WPCPM_Mentor_Applications_View::shown();
			case self::VIEW_CHECKER:
				return class_exists( 'WPCPM_Mentor_Checker_View' );
			case self::VIEW_SPONSORS:
				return class_exists( 'WPCPM_Sponsors_View' );
			case self::VIEW_SPONSOR_OFFERS:
				return class_exists( 'WPCPM_Sponsor_Offers_View' );
			case self::VIEW_TRACKS:
				return class_exists( 'WPCPM_Tracks_View' ) && WPCPM_Tracks_View::shown();
			case self::VIEW_EMAILS:
				return class_exists( 'WPCPM_Emails_View' ) && WPCPM_Emails_View::shown();
		}

		return false;
	}

	/**
	 * Whether the Partnerships view is the page's (Task 16).
	 *
	 * @return bool
	 */
	private static function talks_shown() {
		return class_exists( 'WPCPM_Institution_Talks_View' ) && WPCPM_Institution_Talks_View::shown();
	}

	/**
	 * A view's address: the page's own, with `?wpcpm_view=` for any view but the Overview. Each argument's name
	 * and value is encoded here, because `add_query_arg()` puts new ones in as given. The returned address is
	 * not escaped: a caller uses `esc_url()` in markup and `wp_safe_redirect()` for a redirect.
	 *
	 * @param string $view `overview`, `cohort-timeline`, `ai-mentor`, `reference`, `students` or `mentors`.
	 * @return string '' while the page has no address.
	 */
	public static function view_url( $view = 'overview' ) {
		$page = self::page_url();

		if ( '' === $page ) {
			$page = (string) get_permalink();
		}

		if ( '' === $page || 'overview' === $view ) {
			return $page;
		}

		return (string) add_query_arg( rawurlencode( self::VIEW_ARG ), rawurlencode( sanitize_key( (string) $view ) ), $page );
	}

	/**
	 * The view that draws a card (`VIEW_CARDS`): every other card is the Overview's, and so is one whose view is not
	 * drawn now.
	 *
	 * @param string $card The card's anchor key, as in `wpcpm-<key>`.
	 * @return string A view's name.
	 */
	public static function view_of( $card ) {
		foreach ( self::VIEW_CARDS as $view => $cards ) {
			if ( in_array( (string) $card, $cards, true ) && self::is_view( $view ) ) {
				return $view;
			}
		}

		return 'overview';
	}

	/**
	 * The address of the page a card is on: its view's, and for a card of Settings its page Site checks. While that view is
	 * not there the address draws the Overview, whose line says what the card would.
	 *
	 * @param string $card The card's anchor key.
	 * @return string Not escaped.
	 */
	private static function card_page( string $card ): string {
		$view = self::view_of( $card );

		return self::VIEW_SETTINGS === $view && self::is_view( $view ) ? WPCPM_Settings_View::checks_url() : (string) self::view_url( $view );
	}

	/**
	 * A link to a card, at the view that draws it (1.123.71): the mails, the wp-admin screens, the assistant's
	 * answers and every decision's way back land there. `$item` is an anchor id: only its letters, digits,
	 * hyphens and underscores are kept, and an item left with none is the card's own anchor. The returned
	 * address is not escaped: a caller uses `esc_url()` in markup and `wp_safe_redirect()` for a redirect.
	 *
	 * @param string $card The card's anchor key.
	 * @param string $item An anchor inside the card in place of the card's own, or ''.
	 * @return string '' while the page has no address.
	 */
	public static function card_url( $card, $item = '' ) {
		if ( '' === self::page_url() ) {
			return '';
		}

		$item = is_scalar( $item ) ? (string) preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $item ) : '';

		return self::card_page( (string) $card ) . '#' . ( '' !== $item ? $item : 'wpcpm-' . sanitize_key( (string) $card ) );
	}

	/**
	 * One institution's application at its own place in its card, whatever its state: the address names it, so the
	 * card draws it even past the ones it lists, and a decided one with its page and in a list drawn open
	 * (`WPCPM_Application_Lists`). The returned address is not escaped.
	 *
	 * @param int $application_id The application's post ID.
	 * @return string '' while the page has no address.
	 */
	public static function application_url( $application_id ) {
		$page = self::page_url();

		if ( '' === $page ) {
			return '';
		}

		return (string) add_query_arg( WPCPM_Institution_Application::QUERY_QUEUE, (int) $application_id, $page ) . '#wpcpm-application-' . (int) $application_id;
	}

	/**
	 * One sponsor's application at its own place in its card, whatever its state, as `application_url()` is an
	 * institution's. The returned address is not escaped.
	 *
	 * @param int $application_id The application's post ID.
	 * @return string '' while the page has no address.
	 */
	public static function sponsor_application_url( $application_id ) {
		$page = self::page_url();

		if ( '' === $page ) {
			return '';
		}

		return (string) add_query_arg( WPCPM_Sponsor_Application::QUERY_QUEUE, (int) $application_id, $page ) . '#wpcpm-sponsor-application-' . (int) $application_id;
	}

	/**
	 * Where an institutions queue is listed: the Institutions screen's queue tab until that screen has moved. Then the
	 * agreements have a view of their own, and the applications and the requests are listed by their cards on this page
	 * alone, which the address asks for so the card is drawn while nothing waits in it.
	 *
	 * @param string $card `applications`, `agreements` or `requests`.
	 * @return string Not escaped.
	 */
	private static function institution_queue( string $card ): string {
		if ( ! WPCPM_Admin_Redirects::institutions_moved() ) {
			return WPCPM_Admin_Redirects::institutions( 'queue' );
		}

		return 'agreements' === $card
			? WPCPM_Admin_Redirects::institutions( 'agreements' )
			: self::asked_card_url( $card );
	}

	/**
	 * A card of the Overview by its own address, which asks for it, so it is drawn even while nothing waits in it
	 * (`asked_queue()`). A card of another view, which is always drawn, is at that view. The returned address is not escaped.
	 *
	 * @param string $card The card's key.
	 * @param array  $args More arguments of the card's own list, encoded.
	 * @param string $item An anchor inside the card in place of the card's own, or ''.
	 * @return string '' while the page has no address.
	 */
	public static function asked_card_url( string $card, array $args = array(), string $item = '' ): string {
		$page = '' === (string) self::page_url() ? '' : self::card_page( $card );

		return '' === $page ? '' : (string) add_query_arg( array( self::ARG_CARD => $card ) + $args, $page ) . '#' . ( '' !== $item ? $item : 'wpcpm-' . $card );
	}

	/**
	 * Whether the address asks for a queue's card, which is then drawn even while nothing waits in it: by the card's
	 * key (`institution_queue()`), or, for the institutions' and the sponsors' applications, by one application or a page
	 * of the decided ones, and for the interest from students by a page of the ones answered.
	 *
	 * @param string $key  The queue's key.
	 * @param array  $data What `WPCPM_Administrators_Cards::collect()` returned.
	 * @param string $card The key of the queue's card, which a sponsors' queue writes another way than its own.
	 * @return bool
	 */
	private static function asked_queue( string $key, array $data, string $card ): bool {
		if ( in_array( WPCPM_Request::key( self::ARG_CARD ), array( $key, $card ), true ) ) {
			return true;
		}

		if ( 'student-interests' === $key ) {
			return ! empty( $data['student_interests']['answered_open'] );
		}

		if ( 'applications' === $key ) {
			$lists = (array) ( $data['applications'] ?? array() );
			$asked = WPCPM_Request::id( WPCPM_Institution_Application::QUERY_QUEUE );
		} elseif ( 'sponsor_applications' === $key && ! empty( $data['sponsor_app_lists'] ) ) {
			$lists = (array) $data['sponsor_app_lists'];
			$asked = WPCPM_Request::id( WPCPM_Sponsor_Application::QUERY_QUEUE );
		} else {
			return false;
		}

		$open = array_map( 'intval', array_column( (array) ( $lists['open'] ?? array() ), 'ID' ) );

		return ! empty( $lists['closed_open'] ) || ( $asked > 0 && in_array( $asked, $open, true ) );
	}

	/**
	 * The queues that wait for an Administrator's decision, in the order the page reads them: each with its
	 * card's title, the screen it is decided on in wp-admin, the strip's tile key and what draws its card.
	 * The mentor applications are decided on the Mentors screen and have no card here (design of 16 October
	 * 2026, decision 9); the Events card is a queue only while Sponsor tiers is switched on.
	 *
	 * @param array $data What `WPCPM_Administrators_Cards::collect()` returned.
	 * @return array<string, array> Keyed by the strip's tile key.
	 */
	private static function queues( array $data ) {
		$site     = WPCPM_Administrators_Cards::site_keeps_record();
		$students = $site ? (string) self::view_url( self::VIEW_STUDENTS ) : '';
		// The Students view at one of its filters; '' where the dashboard has no page of its own.
		$show = static function ( $filter ) use ( $students ) {
			return '' === $students ? '' : add_query_arg( 'wpcpm_students_show', $filter, $students );
		};

		$queues = array(
			'applications'         => array(
				'card'   => 'applications',
				'title'  => __( 'Institution applications', 'wpcredits-program-manager' ),
				'screen' => self::institution_queue( 'applications' ),
				'rows'   => isset( $data['applications']['open'] ) ? (array) $data['applications']['open'] : array(),
				'draw'   => static function () use ( $data ) {
					WPCPM_Administrators_Cards::render_applications( $data['applications'] );
				},
			),
			'agreements'           => array(
				'card'   => 'agreements',
				'title'  => __( 'Collaboration Agreements', 'wpcredits-program-manager' ),
				'screen' => self::institution_queue( 'agreements' ),
				'rows'   => isset( $data['agreements']['awaiting'] ) ? (array) $data['agreements']['awaiting'] : array(),
				'draw'   => static function () use ( $data ) {
					WPCPM_Administrators_Cards::render_agreements( $data['agreements'] );
				},
			),
			'reports'              => array(
				'card'   => 'reports',
				'title'  => __( 'Semester reports', 'wpcredits-program-manager' ),
				'screen' => WPCPM_Admin_Redirects::institutions( 'reports' ),
				'rows'   => isset( $data['reports']['queue'] ) ? (array) $data['reports']['queue'] : array(),
				'draw'   => static function () use ( $data ) {
					WPCPM_Administrators_Cards::render_reports( $data['reports'] );
				},
			),
			'requests'             => array(
				'card'   => 'requests',
				'title'  => __( 'Requests from institutions', 'wpcredits-program-manager' ),
				'screen' => self::institution_queue( 'requests' ),
				'rows'   => isset( $data['requests']['open'] ) ? (array) $data['requests']['open'] : array(),
				'draw'   => static function () use ( $data ) {
					WPCPM_Administrators_Cards::render_requests( $data['requests'] );
				},
			),
			// The students waiting to graduate (1.123.93): people first, the program's own students, before the mentor
			// applications. Their status is recorded in the program's records, so the screen is the Students screen
			// filtered by it; once the site keeps the record, the Students view at its Pending graduation filter.
			'graduation'           => array(
				'card'   => 'graduation',
				'title'  => __( 'Students waiting to graduate', 'wpcredits-program-manager' ),
				'screen' => $site ? $show( 'pending' ) : WPCPM_Admin_Redirects::students( '', array( 'wpcpm_student_status' => WPCPM_Program::STATUS_PENDING ) ),
				'rows'   => isset( $data['graduation'] ) ? (array) $data['graduation'] : array(),
				'draw'   => static function () use ( $data ) {
					WPCPM_Administrators_Cards::render_graduation( isset( $data['graduation'] ) ? (array) $data['graduation'] : array() );
				},
			),
			'mentor_applications'  => array(
				'card'   => 'mentor-applications',
				'title'  => __( 'Mentor applications', 'wpcredits-program-manager' ),
				'screen' => WPCPM_Admin_Redirects::mentors( 'queue' ),
				// Read only while some wait, as posts, so the oldest counts among the queues' oldest.
				'rows'   => class_exists( 'WPCPM_Mentor_Application' ) && ! empty( $data['mentor_applications'] ) ? WPCPM_Mentor_Application::applications( WPCPM_Mentor_Application::open_states() ) : array(),
				'draw'   => null,
			),
			'sponsor_applications' => array(
				'card'   => 'sponsor-applications',
				'title'  => __( 'Sponsor applications', 'wpcredits-program-manager' ),
				'screen' => WPCPM_Admin_Redirects::sponsors( 'queue', array(), 'sponsor-applications', 'wpcpm-sponsor-applications' ),
				'rows'   => isset( $data['sponsor_applications'] ) ? (array) $data['sponsor_applications'] : array(),
				'draw'   => static function () use ( $data ) {
					WPCPM_Administrators_Cards::render_sponsor_applications( isset( $data['sponsor_applications'] ) ? (array) $data['sponsor_applications'] : array(), $data['sponsor_totals']['applications'], isset( $data['sponsor_app_lists'] ) ? (array) $data['sponsor_app_lists'] : array() );
				},
			),
			'sponsor_posts'        => array(
				'card'   => 'sponsor-posts',
				'title'  => __( 'Sponsor posts to review', 'wpcredits-program-manager' ),
				'screen' => WPCPM_Admin_Redirects::sponsors( 'queue', array(), 'sponsor-posts', 'wpcpm-sponsor-posts' ),
				'rows'   => isset( $data['sponsor_posts'] ) ? (array) $data['sponsor_posts'] : array(),
				'draw'   => static function () use ( $data ) {
					WPCPM_Administrators_Cards::render_sponsor_posts( isset( $data['sponsor_posts'] ) ? (array) $data['sponsor_posts'] : array(), $data['sponsor_totals']['posts'] );
				},
			),
			'sponsor_offers'       => array(
				'card'   => 'sponsor-offers-review',
				'title'  => __( 'Sponsor offers to review', 'wpcredits-program-manager' ),
				'screen' => WPCPM_Admin_Redirects::sponsors( 'queue', array(), 'sponsor-offers-review', 'wpcpm-sponsor-offers-review' ),
				'rows'   => isset( $data['sponsor_offers'] ) ? (array) $data['sponsor_offers'] : array(),
				'draw'   => static function () use ( $data ) {
					WPCPM_Administrators_Cards::render_sponsor_offers( isset( $data['sponsor_offers'] ) ? (array) $data['sponsor_offers'] : array(), isset( $data['sponsor_totals']['offers'] ) ? $data['sponsor_totals']['offers'] : null );
				},
			),
			'sponsor_events'       => array(
				'card'   => 'sponsor-events',
				'title'  => __( 'Events', 'wpcredits-program-manager' ),
				// The card is the one place that holds the plan of the program's own events, so its name opens it here.
				'screen' => self::asked_card_url( 'sponsor-events' ),
				'rows'   => isset( $data['sponsor_events']['waiting'] ) ? (array) $data['sponsor_events']['waiting'] : array(),
				'coming' => ! empty( $data['sponsor_events']['upcoming'] ),
				'draw'   => static function () use ( $data ) {
					WPCPM_Administrators_Cards::render_sponsor_events( isset( $data['sponsor_events'] ) ? (array) $data['sponsor_events'] : array() );
				},
			),
			'sponsor_agreements'   => array(
				'card'   => 'sponsor-agreements',
				'title'  => __( 'Sponsor Collaboration Agreements', 'wpcredits-program-manager' ),
				'screen' => WPCPM_Admin_Redirects::sponsors( 'queue', array(), 'sponsor-agreements', 'wpcpm-sponsor-agreements' ),
				'rows'   => isset( $data['sponsor_agreements']['review'] ) ? (array) $data['sponsor_agreements']['review'] : array(),
				'draw'   => static function () use ( $data ) {
					WPCPM_Administrators_Cards::render_sponsor_agreements( isset( $data['sponsor_agreements'] ) ? (array) $data['sponsor_agreements'] : array(), $data['sponsor_totals']['agreements'] );
				},
			),
			'sponsor_reports'      => array(
				'card'   => 'sponsor-reports',
				'title'  => __( 'Sponsor reports', 'wpcredits-program-manager' ),
				'screen' => WPCPM_Admin_Redirects::sponsors( 'reports', array(), 'sponsor-reports' ),
				// A draft to finish and a term with no report wait from the day the term ended.
				'rows'   => array_merge( isset( $data['sponsor_reports']['queue'] ) ? (array) $data['sponsor_reports']['queue'] : array(), isset( $data['sponsor_reports']['due'] ) ? (array) $data['sponsor_reports']['due'] : array() ),
				'draw'   => static function () use ( $data ) {
					WPCPM_Administrators_Cards::render_sponsor_reports( isset( $data['sponsor_reports'] ) ? (array) $data['sponsor_reports'] : array() );
				},
			),
		);

		// Once the site keeps the record, the students waiting for a decision are a queue of their own, right after the
		// institutions' requests: decided on the enrollment's card, so the screen is the Students view at its filter.
		// Before them, the registrations that need somebody (1.123.140): those students are on no list until one of these is
		// settled. That is rare, so with none it is no queue at all, and Overview does not name it as one with nothing in it.
		if ( $site ) {
			$first = array();

			if ( ! empty( $data['registrations'] ) ) {
				$first['registrations'] = array(
					'card'   => WPCPM_Student_Registrations_View::CARD,
					'title'  => __( 'Registrations to check', 'wpcredits-program-manager' ),
					'screen' => self::view_url( self::VIEW_REGISTRATIONS ),
					'rows'   => (array) $data['registrations'],
					'draw'   => static function () use ( $data ) {
						WPCPM_Student_Registrations_View::render_card( (array) $data['registrations'] );
					},
				);
			}

			$queues = array_slice( $queues, 0, (int) array_search( 'graduation', array_keys( $queues ), true ), true ) + $first + array(
				'enrollments' => array(
					'card'   => 'enrollments',
					'title'  => __( 'Students waiting for a decision', 'wpcredits-program-manager' ),
					'screen' => $show( 'registered' ),
					'rows'   => isset( $data['enrollment_queue'] ) ? (array) $data['enrollment_queue'] : array(),
					'draw'   => static function () use ( $data ) {
						WPCPM_Administrators_Cards::render_enrollment_queue( isset( $data['enrollment_queue'] ) ? (array) $data['enrollment_queue'] : array() );
					},
				),
			) + array_slice( $queues, (int) array_search( 'graduation', array_keys( $queues ), true ), null, true );
		}

		// The students whose institution is not in the program yet (1.123.140), last of the queues about students. The card
		// is their only place, so its name leads to it while nobody waits, as the institution applications' does.
		if ( ! empty( $data['student_interests'] ) ) {
			$at     = 1 + (int) array_search( 'graduation', array_keys( $queues ), true );
			$queues = array_slice( $queues, 0, $at, true ) + array(
				'student-interests' => array(
					'card'   => WPCPM_Student_Interests_Card::CARD,
					'title'  => __( 'Interest from students', 'wpcredits-program-manager' ),
					'screen' => self::asked_card_url( WPCPM_Student_Interests_Card::CARD ),
					'rows'   => (array) $data['student_interests']['open'],
					'draw'   => static function () use ( $data ) {
						WPCPM_Student_Interests_Card::render( $data['student_interests'] );
					},
				),
			) + array_slice( $queues, $at, null, true );
		}

		// The Events card draws nothing while Sponsor tiers is switched off, so the queue is not one; its data
		// still holds two empty lists then, so the switch is asked itself.
		if ( empty( $data['sponsor_events'] ) || ( class_exists( 'WPCPM_Sponsor_Event_Queue' ) && ! WPCPM_Sponsor_Event_Queue::shown() ) ) {
			unset( $queues['sponsor_events'] );
		}

		if ( ! class_exists( 'WPCPM_Mentor_Application' ) ) {
			unset( $queues['mentor_applications'] );
		} elseif ( self::is_view( self::VIEW_MENTOR_APPLICATIONS ) ) {
			// Decided on this page once the site keeps the record (1.123.141): a card that names who waits, each with the way
			// to their own page, and the view behind it. Before that, the row that opens the Mentors screen.
			$waiting = $queues['mentor_applications']['rows'];

			$queues['mentor_applications']['screen'] = self::view_url( self::VIEW_MENTOR_APPLICATIONS );
			$queues['mentor_applications']['draw']   = static function () use ( $waiting ) {
				WPCPM_Mentor_Applications_View::render_card( $waiting );
			};
		}

		return $queues;
	}

	/**
	 * What waits, read once for the head, the menu and the Waiting group: the queues with something in
	 * them, how many decisions wait in all, and how long the oldest of each has waited.
	 *
	 * @param array      $data   What `WPCPM_Administrators_Cards::collect()` returned.
	 * @param array      $counts What `WPCPM_Administrators_Cards::counts()` returned.
	 * @param array|null $only   The queues to read, by their keys; null for every one.
	 * @return array `total`, `queues` (every queue, each with `n`, `anchor` and `since`, 0 for unknown) and `oldest`,
	 *               the queue key whose item has waited longest, or ''.
	 */
	private static function waiting( array $data, array $counts, $only = null ) {
		$queues = self::queues( $data );

		if ( is_array( $only ) ) {
			$queues = array_intersect_key( $queues, array_flip( $only ) );
		}

		$tests  = class_exists( 'WPCPM_Test_Institutions' ) ? array_fill_keys( WPCPM_Test_Institutions::test_ids(), true ) : array();
		$total  = 0;
		$oldest = '';
		$first  = 0;

		foreach ( $queues as $key => $queue ) {
			$tile = isset( $counts[ $key ] ) && is_array( $counts[ $key ] ) ? $counts[ $key ] : array();
			$n    = isset( $tile['n'] ) ? max( 0, (int) $tile['n'] ) : 0;

			$queues[ $key ]['n']      = $n;
			$queues[ $key ]['asked']  = self::asked_queue( (string) $key, $data, (string) $queue['card'] );
			$queues[ $key ]['anchor'] = 'wpcpm-' . sanitize_key( isset( $tile['card'] ) && '' !== (string) $tile['card'] ? (string) $tile['card'] : (string) $queue['card'] );
			$queues[ $key ]['since']  = $n > 0 ? self::since( $queues[ $key ]['rows'], $tests ) : 0;

			$total += $n;

			if ( $queues[ $key ]['since'] > 0 && ( 0 === $first || $queues[ $key ]['since'] < $first ) ) {
				$first  = $queues[ $key ]['since'];
				$oldest = $key;
			}
		}

		return array(
			'total'  => $total,
			'queues' => $queues,
			'oldest' => $oldest,
		);
	}

	/**
	 * How many decisions wait in some of the queues.
	 *
	 * @param array    $wait What `waiting()` returned.
	 * @param string[] $keys The queues' keys.
	 * @return int
	 */
	private static function total_of( array $wait, array $keys ) {
		return (int) array_sum( array_column( array_intersect_key( $wait['queues'], array_flip( $keys ) ), 'n' ) );
	}

	/**
	 * When the oldest of a queue's rows came in, from whichever date the row carries: a post's date, or
	 * `at`, `planned_at`, `generated`, `uploaded_at` or `until` (the day a sponsor's term ended), a time or a
	 * date, or `age_days`; a time still ahead is not one. A test
	 * institution's rows are left out, as they are of every count.
	 *
	 * @param array $rows  The queue's rows.
	 * @param array $tests Test institutions' record IDs, as keys.
	 * @return int A Unix time, or 0 when no row says.
	 */
	private static function since( array $rows, array $tests ) {
		$oldest = 0;

		foreach ( $rows as $row ) {
			$time = 0;

			if ( $row instanceof WP_Post ) {
				$time = (int) get_post_time( 'U', true, $row );
			} elseif ( is_array( $row ) ) {
				foreach ( array( 'record', 'institution' ) as $field ) {
					if ( isset( $row[ $field ] ) && is_string( $row[ $field ] ) && isset( $tests[ trim( $row[ $field ] ) ] ) ) {
						continue 2;
					}
				}

				foreach ( array( 'at', 'planned_at', 'generated', 'uploaded_at', 'until' ) as $field ) {
					if ( ! empty( $row[ $field ] ) ) {
						$time = is_numeric( $row[ $field ] ) ? (int) $row[ $field ] : (int) strtotime( (string) $row[ $field ] );
						break;
					}
				}

				if ( 0 >= $time && isset( $row['age_days'] ) ) {
					$time = time() - max( 0, (int) $row['age_days'] ) * DAY_IN_SECONDS;
				}
			}

			// A time still ahead, a term that has not ended, has not started to wait.
			if ( $time > 0 && $time <= time() && ( 0 === $oldest || $time < $oldest ) ) {
				$oldest = $time;
			}
		}

		return $oldest;
	}

	/**
	 * How many whole days ago a time was.
	 *
	 * @param int $time A Unix time.
	 * @return int
	 */
	private static function days_since( $time ) {
		return max( 0, (int) floor( ( time() - (int) $time ) / DAY_IN_SECONDS ) );
	}

	/**
	 * The screens still in wp-admin, each until it has moved to the menu above them: Institutions (1.123.139), Students
	 * (1.123.140), Mentors (1.123.141), Sponsors (1.123.143), the Track Builder; and Tools, while a tool is listed there.
	 *
	 * @param array $counts What `WPCPM_Administrators_Cards::counts()` returned.
	 * @return array[] Items, none once every one has moved.
	 */
	private static function wp_admin_items( array $counts ): array {
		$mentors = isset( $counts['mentor_applications']['n'] ) ? (int) $counts['mentor_applications']['n'] : 0;
		$items   = array();

		if ( ! WPCPM_Admin_Redirects::students_moved() ) {
			$items[] = WPCPM_Dashboard_Frame::item( __( 'Students', 'wpcredits-program-manager' ), WPCPM_Admin_Redirects::students(), 'users', array( 'external' => true ) );
		}

		if ( ! WPCPM_Admin_Redirects::mentors_moved() ) {
			$items[] = WPCPM_Dashboard_Frame::item(
				__( 'Mentors', 'wpcredits-program-manager' ),
				WPCPM_Admin_Redirects::mentors(),
				'profile',
				array(
					'external' => true,
					'badge'    => $mentors > 0 ? number_format_i18n( $mentors ) : '',
				)
			);
		}

		if ( ! WPCPM_Admin_Redirects::institutions_moved() ) {
			$items[] = WPCPM_Dashboard_Frame::item( __( 'Institutions', 'wpcredits-program-manager' ), WPCPM_Admin_Redirects::institutions(), 'building', array( 'external' => true ) );
		}

		if ( ! WPCPM_Admin_Redirects::sponsors_moved() ) {
			$items[] = WPCPM_Dashboard_Frame::item( __( 'Sponsors and offers', 'wpcredits-program-manager' ), WPCPM_Admin_Redirects::sponsors(), 'tag', array( 'external' => true ) );
		}

		if ( ! WPCPM_Admin_Redirects::tracks_moved() ) {
			$items[] = WPCPM_Dashboard_Frame::item( __( 'Tracks', 'wpcredits-program-manager' ), admin_url( 'admin.php?page=' . WPCPM_Admin_Redirects::PAGE_TRACKS ), 'route', array( 'external' => true ) );
		}

		if ( array() !== WPCPM_Tools::listed() ) {
			$items[] = WPCPM_Dashboard_Frame::item( __( 'Tools', 'wpcredits-program-manager' ), admin_url( 'admin.php?page=' . WPCPM_Admin_Redirects::PAGE_TOOLS ), 'file', array( 'external' => true ) );
		}

		return $items;
	}

	/**
	 * The menu: the Overview with the decisions that wait; a section each for the pages about students, mentors and
	 * institutions (1.123.141), and about sponsors (1.123.143); The program and the dashboard's other pages, Settings the last;
	 * what is in wp-admin, a section of its own while more than the security, mail and advanced settings are there; and the
	 * help for Administrators.
	 *
	 * @param string $view   The view drawn, or `VIEW_GUIDE` on the Administrator guide.
	 * @param array  $wait   What `waiting()` returned.
	 * @param array  $counts What `WPCPM_Administrators_Cards::counts()` returned.
	 * @return array What `WPCPM_Dashboard_Frame::open()` takes.
	 */
	private static function frame_args( $view, array $wait, array $counts ) {
		$overview = self::view_url( 'overview' );
		$items    = array(
			WPCPM_Dashboard_Frame::item(
				__( 'Overview', 'wpcredits-program-manager' ),
				$overview,
				'home',
				array(
					'current' => 'overview' === $view,
					/* translators: %s: how many things the reader has to act on, 1 or more. The same words stand for every number. */
					'badge'   => $wait['total'] > 0 ? sprintf( __( '%s pending', 'wpcredits-program-manager' ), number_format_i18n( $wait['total'] ) ) : '',
					'tone'    => 'red',
				)
			),
		);

		$items[] = WPCPM_Dashboard_Frame::section( 'students', __( 'Students', 'wpcredits-program-manager' ), 'people', self::student_items( (string) $view ) );
		$items[] = WPCPM_Dashboard_Frame::section( 'mentors', __( 'Mentors', 'wpcredits-program-manager' ), 'award', self::mentor_items( (string) $view, isset( $counts['mentor_applications']['n'] ) ? (int) $counts['mentor_applications']['n'] : 0 ) );
		$items[] = WPCPM_Dashboard_Frame::section( 'institutions', __( 'Institutions', 'wpcredits-program-manager' ), 'building', self::institution_items( (string) $view ) );
		$items[] = WPCPM_Dashboard_Frame::section( 'sponsors', __( 'Sponsors', 'wpcredits-program-manager' ), 'tag', self::sponsor_items( (string) $view ) );
		$items[] = WPCPM_Dashboard_Frame::item( __( 'The program', 'wpcredits-program-manager' ), self::view_url( self::VIEW_REFERENCE ), 'chart', array( 'current' => self::VIEW_REFERENCE === $view ) );

		if ( self::is_view( self::VIEW_TRACKS ) ) {
			$items[] = WPCPM_Dashboard_Frame::item( __( 'Track Builder', 'wpcredits-program-manager' ), self::view_url( self::VIEW_TRACKS ), 'route', array( 'current' => self::VIEW_TRACKS === $view ) );
		}

		// The program's updates (1.123.71), after The program: the newest an Administrator may read, which opens in the frame
		// with the others listed beside it (the owner, 11 November 2026: "Move to sidebar, posts should open
		// like the Administrator guide").
		// With none yet it opens the view, whose second page is Notices. The view is the dashboard's page: while there is no such
		// page, the menu on the Administrator guide would lead to the guide itself, so it has no row.
		$newest = class_exists( 'WPCPM_Updates' ) ? WPCPM_Updates::posts( 1, 'administrator' ) : array();

		if ( ! empty( $newest ) || ( self::is_view( self::VIEW_UPDATES ) && ( self::VIEW_UPDATES === $view || '' !== self::page_url() ) ) ) {
			$items[] = WPCPM_Dashboard_Frame::item( __( 'Program updates', 'wpcredits-program-manager' ), ! empty( $newest ) ? (string) get_permalink( $newest[0] ) : self::view_url( self::VIEW_UPDATES ), 'inbox', array( 'current' => self::VIEW_UPDATES === $view ) );
		}

		// Not on the guide or an update while the dashboard has no page: the page being read would be the address then.
		if ( '' !== self::page_url() || ! in_array( $view, array( self::VIEW_GUIDE, self::VIEW_UPDATES ), true ) ) {
			$items[] = WPCPM_Resources::item( self::view_url( self::VIEW_TOOLS ), self::VIEW_TOOLS === $view );
		}

		if ( self::is_view( self::VIEW_EMAILS ) ) {
			$items[] = WPCPM_Dashboard_Frame::item( __( 'Emails', 'wpcredits-program-manager' ), self::view_url( self::VIEW_EMAILS ), 'email', array( 'current' => self::VIEW_EMAILS === $view ) );
		}

		// Settings, the last of the dashboard's own pages (1.123.144). What stays in wp-admin is then named by its three tabs,
		// so that no two rows are called Settings.
		$settings = self::is_view( self::VIEW_SETTINGS );

		if ( $settings ) {
			$items[] = WPCPM_Dashboard_Frame::item( __( 'Settings', 'wpcredits-program-manager' ), self::view_url( self::VIEW_SETTINGS ), 'sliders', array( 'current' => self::VIEW_SETTINGS === $view ) );
		}

		$advanced = WPCPM_Dashboard_Frame::item( $settings ? __( 'Security, mail, advanced', 'wpcredits-program-manager' ) : __( 'Settings', 'wpcredits-program-manager' ), admin_url( 'admin.php?page=wpcpm-settings' ), 'sliders', array( 'external' => true ) );
		$admin    = self::wp_admin_items( $counts );

		// Nothing else is left in wp-admin: its one row stands under Settings, not alone in a section.
		$items[] = array() === $admin ? $advanced : WPCPM_Dashboard_Frame::section( 'wp-admin', __( 'In wp-admin', 'wpcredits-program-manager' ), 'website', array_merge( $admin, array( $advanced ) ) );

		// What the page is for, at length, is in the Administrator guide, which bin/build-docs.php builds from
		// docs/sections/ and which is published as the site's own /administrator-guide/ page: the menu's help
		// links it while it is published.
		$help = WPCPM_Resources::help(
			'administrator',
			array(
				'on_guide' => self::VIEW_GUIDE === $view,
				'channel'  => __( '#wpcredits on Slack', 'wpcredits-program-manager' ),
			)
		);

		// No `context`: it named the page again above the menu, under the page's own H1 (the owner, 11
		// November 2026: "Duplicated"). The menu's label still names it for a screen reader.
		$pages = array(
			self::VIEW_GUIDE   => 'administrator-guide',
			self::VIEW_UPDATES => 'administrator-updates',
		);

		return array(
			'page'     => isset( $pages[ $view ] ) ? $pages[ $view ] : 'administrator',
			'label'    => self::title(),
			'groups'   => array(
				array(
					'heading' => '',
					'items'   => $items,
				),
			),
			'help'     => $help,
			// Whose guide the frame's Ask box has a question answered from first.
			'audience' => 'administrator',
		);
	}

	/**
	 * The menu's Students section (1.123.141): the list, Registrations and Students gone quiet while their views are drawn,
	 * and the AI Mentor's transcripts while the setting lists a login or a conversation is kept. No counts: what needs
	 * somebody is a card on Overview, and what to keep an eye on is a line there.
	 *
	 * @param string $view The view drawn.
	 * @return array[] Menu items.
	 */
	private static function student_items( string $view ): array {
		$items = array( WPCPM_Dashboard_Frame::item( __( 'All students', 'wpcredits-program-manager' ), self::view_url( self::VIEW_STUDENTS ), 'profile', array( 'current' => self::VIEW_STUDENTS === $view ) ) );

		if ( self::is_view( self::VIEW_REGISTRATIONS ) ) {
			$items[] = WPCPM_Dashboard_Frame::item( __( 'Registrations', 'wpcredits-program-manager' ), self::view_url( self::VIEW_REGISTRATIONS ), 'inbox', array( 'current' => self::VIEW_REGISTRATIONS === $view ) );
		}

		if ( self::is_view( self::VIEW_STUDENTS_QUIET ) ) {
			$items[] = WPCPM_Dashboard_Frame::item( __( 'Students gone quiet', 'wpcredits-program-manager' ), self::view_url( self::VIEW_STUDENTS_QUIET ), 'eye', array( 'current' => self::VIEW_STUDENTS_QUIET === $view ) );
		}

		if ( class_exists( 'WPCPM_Tutor_Transcripts_View' ) && WPCPM_Tutor_Transcripts_View::shown() ) {
			$items[] = WPCPM_Dashboard_Frame::item( __( 'AI Mentor transcripts', 'wpcredits-program-manager' ), self::view_url( self::VIEW_AI_MENTOR ), 'chat', array( 'current' => self::VIEW_AI_MENTOR === $view ) );
		}

		return $items;
	}

	/**
	 * The menu's Mentors section (1.123.141): the list, Mentor applications, the Mentor Status Checker, Mentor activity,
	 * Mentor impact and Cohort timeline, each only while its view is drawn. The applications to decide are counted in red, as they were beside the wp-admin screen.
	 *
	 * @param string $view    The view drawn.
	 * @param int    $waiting How many applications wait for a decision.
	 * @return array[] Menu items.
	 */
	private static function mentor_items( string $view, int $waiting ): array {
		$items = array();

		if ( class_exists( 'WPCPM_Mentors_View' ) ) {
			$items[] = WPCPM_Dashboard_Frame::item( __( 'All mentors', 'wpcredits-program-manager' ), self::view_url( self::VIEW_MENTORS ), 'profile', array( 'current' => self::VIEW_MENTORS === $view ) );
		}

		if ( self::is_view( self::VIEW_MENTOR_APPLICATIONS ) ) {
			$items[] = WPCPM_Dashboard_Frame::item(
				__( 'Mentor applications', 'wpcredits-program-manager' ),
				self::view_url( self::VIEW_MENTOR_APPLICATIONS ),
				'inbox',
				array(
					'current' => self::VIEW_MENTOR_APPLICATIONS === $view,
					'badge'   => $waiting > 0 ? number_format_i18n( $waiting ) : '',
					'tone'    => 'red',
				)
			);
		}

		if ( self::is_view( self::VIEW_CHECKER ) ) {
			$items[] = WPCPM_Dashboard_Frame::item( __( 'Mentor Status Checker', 'wpcredits-program-manager' ), self::view_url( self::VIEW_CHECKER ), 'search', array( 'current' => self::VIEW_CHECKER === $view ) );
		}

		if ( self::is_view( self::VIEW_MENTOR_ACTIVITY ) ) {
			$items[] = WPCPM_Dashboard_Frame::item( __( 'Mentor activity', 'wpcredits-program-manager' ), self::view_url( self::VIEW_MENTOR_ACTIVITY ), 'timeline', array( 'current' => self::VIEW_MENTOR_ACTIVITY === $view ) );
		}

		if ( self::mentor_impact_shown() ) {
			$items[] = WPCPM_Dashboard_Frame::item( __( 'Mentor impact', 'wpcredits-program-manager' ), self::view_url( self::VIEW_MENTOR_IMPACT ), 'chart', array( 'current' => self::VIEW_MENTOR_IMPACT === $view ) );
		}

		if ( class_exists( 'WPCPM_Cohort_Timeline_View' ) ) {
			$items[] = WPCPM_Dashboard_Frame::item( __( 'Cohort timeline', 'wpcredits-program-manager' ), self::view_url( 'cohort-timeline' ), 'calendar', array( 'current' => 'cohort-timeline' === $view ) );
		}

		return $items;
	}

	/**
	 * The menu's Institutions section (1.123.139): Partnerships, with the viewer's own follow-ups due beside it in amber
	 * and nothing when none is, then Accounts, Semester reports and Agreements. Each only while its view is drawn.
	 *
	 * @param string $view The view drawn.
	 * @return array[] Menu items; none while the site does not keep the institutions' record.
	 */
	private static function institution_items( string $view ): array {
		$items = array();

		if ( self::talks_shown() ) {
			$due     = WPCPM_Institution_Talks_View::due_count( get_current_user_id() );
			$items[] = WPCPM_Dashboard_Frame::item(
				__( 'Partnerships', 'wpcredits-program-manager' ),
				self::view_url( self::VIEW_TALKS ),
				'chat',
				array(
					'current' => self::VIEW_TALKS === $view,
					'badge'   => $due > 0 ? number_format_i18n( $due ) : '',
					'tone'    => 'amber',
				)
			);
		}

		foreach ( array(
			self::VIEW_ACCOUNTS   => array( __( 'Accounts', 'wpcredits-program-manager' ), 'users' ),
			self::VIEW_REPORTS    => array( __( 'Semester reports', 'wpcredits-program-manager' ), 'calendar' ),
			self::VIEW_AGREEMENTS => array( __( 'Agreements', 'wpcredits-program-manager' ), 'file' ),
		) as $key => $shown ) {
			if ( self::is_view( $key ) ) {
				$items[] = WPCPM_Dashboard_Frame::item( $shown[0], self::view_url( $key ), $shown[1], array( 'current' => $key === $view ) );
			}
		}

		return $items;
	}

	/**
	 * The menu's Sponsors section (1.123.143): every company, and the offers with their codes, each only while its view is
	 * drawn. No counts: what waits for a decision is a card on Overview.
	 *
	 * @param string $view The view drawn.
	 * @return array[] Menu items; none until the sponsors' move to the site is complete.
	 */
	private static function sponsor_items( string $view ): array {
		$items = array();

		foreach ( array(
			self::VIEW_SPONSORS       => array( __( 'All sponsors', 'wpcredits-program-manager' ), 'building' ),
			self::VIEW_SPONSOR_OFFERS => array( __( 'Offers and codes', 'wpcredits-program-manager' ), 'file' ),
		) as $key => $shown ) {
			if ( self::is_view( $key ) ) {
				$items[] = WPCPM_Dashboard_Frame::item( $shown[0], self::view_url( $key ), $shown[1], array( 'current' => $key === $view ) );
			}
		}

		return $items;
	}

	/**
	 * The menu as a page of its own draws it in the frame: the Administrator guide (1.123.70) and each
	 * program update (1.123.71). The same items and the same counts as the page's own, read the same way,
	 * with the page marked as where the reader is.
	 *
	 * @param string $view `VIEW_GUIDE` or `VIEW_UPDATES`.
	 * @return array What `WPCPM_Dashboard_Frame::open()` takes.
	 */
	public static function menu_args( $view ) {
		$data   = WPCPM_Administrators_Cards::collect( array() );
		$counts = WPCPM_Administrators_Cards::counts( $data );

		return self::frame_args( in_array( $view, array( self::VIEW_GUIDE, self::VIEW_UPDATES ), true ) ? $view : self::VIEW_GUIDE, self::waiting( $data, $counts ), $counts );
	}

	/**
	 * The page's name, the page's one H1, when the theme leaves the page to the frame; the theme's own
	 * template prints it otherwise. It is the one place the page names itself (1.123.70): the menu no
	 * longer opens with the name too, nor the cohort timeline with a link back to it.
	 *
	 * @return string Markup, escaped, or ''.
	 */
	private static function page_name() {
		if ( ! WPCPM_Dashboard_Frame::owns_page( 'administrator' ) ) {
			return '';
		}

		return sprintf( '<h1 class="wpcpm-head__eyebrow">%s</h1>', esc_html( self::title() ) );
	}

	/**
	 * The Overview: the head, the program's figures, what waits for a decision, then what to keep an eye on: a line for
	 * each thing that needs a look, with a link to the page that holds the list (`WPCPM_Overview_Lines`). The lists
	 * themselves are on no part of this page, so it stays short enough to read each morning.
	 *
	 * @param array $data What `WPCPM_Administrators_Cards::collect()` returned.
	 * @param array $wait What `waiting()` returned.
	 */
	private static function render_overview( array $data, array $wait ) {
		$narrows = class_exists( 'WPCPM_Work_Filter' ) && WPCPM_Work_Filter::shown();
		$asked   = $narrows ? WPCPM_Work_Filter::asked() : array();
		$all     = (int) $wait['total'];
		$chosen  = $narrows && WPCPM_Work_Filter::chosen( $asked );
		// The kept count of the emails and codes, with a choice made too: the sentence about the lines it hides counts them.
		$data['emails_codes'] = WPCPM_Emails_Codes_Card::counts();
		$data['frozen']       = class_exists( 'WPCPM_People_Move_Card' ) ? WPCPM_People_Move_Card::frozen_line() : '';
		$lines                = WPCPM_Overview_Lines::lines( $data );

		if ( $chosen ) {
			$other = $all - self::total_of( $wait, WPCPM_Work_Filter::QUEUES );
			$shown = WPCPM_Work_Filter::narrow( $data, $asked );
			$wait  = self::waiting( $shown, WPCPM_Administrators_Cards::counts( $shown ), WPCPM_Work_Filter::QUEUES );
			$apart = WPCPM_Overview_Lines::elsewhere( $lines );
			$lines = WPCPM_Overview_Lines::lines( $shown, $asked );
		}

		self::render_head( $wait, $chosen ? $all : null );
		self::render_figures( $data );

		if ( $narrows ) {
			echo WPCPM_Work_Filter::fields( $asked, self::view_url( 'overview' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in fields().
		}

		if ( $chosen ) {
			self::render_elsewhere( $other, $apart );
		}

		// The outcome of a decision is held for the card it came from, which prints it at the top of its
		// body; the slot says it here, where it was, only when no card did (SDB-02, 1.123.58).
		self::render_messages();
		echo WPCPM_Dashboard_Card::SLOT; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A fixed comment.

		echo '<div class="wpcpm-overview wpcpm-overview--wait">';

		WPCPM_Dashboard_Card::group(
			array_merge(
				self::GROUP,
				array(
					'id'    => 'waiting',
					'title' => __( 'Waiting for you', 'wpcredits-program-manager' ),
					'lead'  => __( 'What needs an Administrator\'s decision, oldest first in each.', 'wpcredits-program-manager' ),
					'cards' => static function () use ( $wait ) {
						self::render_waiting( $wait );
					},
				)
			)
		);

		WPCPM_Dashboard_Card::group(
			array_merge(
				self::GROUP,
				array(
					'id'    => 'eye',
					'title' => __( 'Keep an eye on', 'wpcredits-program-manager' ),
					'lead'  => __( 'Nothing here waits for a decision.', 'wpcredits-program-manager' ),
					'cards' => static function () use ( $lines ) {
						echo WPCPM_Overview_Lines::render( $lines ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
					},
				)
			)
		);

		echo '</div>';
	}

	/**
	 * What an Administrator or a country chosen leaves out, since it has neither: how many decisions, and how many of the
	 * lines to keep an eye on. Nothing while it leaves out nothing.
	 *
	 * @param int $decisions How many decisions wait on the cards that are not shown.
	 * @param int $lines     How many lines are not shown.
	 */
	private static function render_elsewhere( int $decisions, int $lines ) {
		$words = array();

		if ( $decisions > 0 ) {
			$words[] = sprintf(
				/* translators: %s: how many decisions wait on the cards that are not shown. */
				_n( 'Mentor applications and sponsors have no Administrator or country, so %s more decision is not shown here.', 'Mentor applications and sponsors have no Administrator or country, so %s more decisions are not shown here.', $decisions, 'wpcredits-program-manager' ),
				number_format_i18n( $decisions )
			);
		}

		if ( $lines > 0 && array() === $words ) {
			/* translators: %s: how many lines of the group Keep an eye on are not shown. */
			$words[] = sprintf( _n( '%s line under Keep an eye on is about the whole program, so it is not shown here.', '%s lines under Keep an eye on are about the whole program, so they are not shown here.', $lines, 'wpcredits-program-manager' ), number_format_i18n( $lines ) );
		} elseif ( $lines > 0 ) {
			/* translators: %s: how many lines of the group Keep an eye on are not shown. The sentence before it says how many decisions are not shown. */
			$words[] = sprintf( _n( '%s line under Keep an eye on is about the whole program, so it is not shown either.', '%s lines under Keep an eye on are about the whole program, so they are not shown either.', $lines, 'wpcredits-program-manager' ), number_format_i18n( $lines ) );
		}

		if ( array() !== $words ) {
			echo WPCPM_UI::intro( implode( ' ', $words ), 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
		}
	}

	/**
	 * The cards of the page Site checks of Settings: the scheduled tasks with what else the site checks about itself, then
	 * the emails and the codes to go through by hand, while there are any. Until the site keeps the record of students and
	 * mentors, the move to it and the duplicated students stand after them.
	 *
	 * @param array $health What `WPCPM_Administrators_Cards::health()` returned.
	 * @param array $locked The institution accounts locked for the rest of today.
	 */
	private static function render_checks( array $health, array $locked ) {
		WPCPM_Administrators_Cards::render_health( $health, $locked );

		WPCPM_Emails_Codes_Card::render( WPCPM_Emails_Codes_Card::read(), WPCPM_Settings_View::checks_url() );

		if ( class_exists( 'WPCPM_People_Move_Card' ) ) {
			// The report of differences (plan task A19), as the last fill left it; drawn as before any fill while its class is not loaded.
			WPCPM_People_Move_Card::render( class_exists( 'WPCPM_People_Parity' ) ? WPCPM_People_Parity::read() : array() );
		}
	}

	/**
	 * The Partnerships view (Task 16), drawn by its own class in this page's frame: the page's name for its head, and this page's
	 * outcomes and card slot after the head, as the other views print them.
	 *
	 * @param WP_User $viewer The Administrator reading it.
	 */
	private static function render_talks( WP_User $viewer ) {
		WPCPM_Institution_Talks_View::render(
			$viewer,
			array(
				'page_name' => self::page_name(),
				'messages'  => static function () {
					self::render_messages();
					echo WPCPM_Dashboard_Card::SLOT; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A fixed comment.
				},
			)
		);
	}

	/**
	 * What the Students and Mentors views are given: the page's name for their head, and a callable that prints this page's
	 * outcomes and card slot after the head, as the Partnerships view's does.
	 *
	 * @return array `page_name` and `messages`.
	 */
	private static function people_frame() {
		return array(
			'page_name' => self::page_name(),
			'messages'  => static function () {
				self::render_messages();
				echo WPCPM_Dashboard_Card::SLOT; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A fixed comment.
			},
		);
	}

	/**
	 * The head: the page's name, how many decisions wait in the serif, the oldest in words, and the one
	 * action that opens it.
	 *
	 * @param array    $wait What `waiting()` returned: what the page shows.
	 * @param int|null $all  How many wait in all, while the page shows one Administrator's or country's; else null.
	 */
	private static function render_head( array $wait, $all = null ) {
		$total  = (int) $wait['total'];
		$oldest = '' !== $wait['oldest'] && isset( $wait['queues'][ $wait['oldest'] ] ) ? $wait['queues'][ $wait['oldest'] ] : array();

		echo '<header class="wpcpm-head"><div class="wpcpm-head__copy">';

		echo self::page_name(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in page_name().

		if ( 0 === $total && null !== $all && $all > 0 ) {
			printf( '<p class="wpcpm-head__title">%s</p>', esc_html__( 'Nothing waits in what you chose', 'wpcredits-program-manager' ) );
			printf(
				'<p class="wpcpm-head__lede">%s</p>',
				esc_html(
					sprintf(
						/* translators: %s: how many decisions wait. */
						_n( '%s decision waits in all. Press Clear all to see it.', '%s decisions wait in all. Press Clear all to see them.', $all, 'wpcredits-program-manager' ),
						number_format_i18n( $all )
					)
				)
			);
			echo '</div></header>';

			return;
		}

		if ( 0 === $total ) {
			printf( '<p class="wpcpm-head__title">%s</p>', esc_html__( 'Nothing waits for you today', 'wpcredits-program-manager' ) );
			printf( '<p class="wpcpm-head__lede">%s</p>', esc_html__( 'No queue needs a decision.', 'wpcredits-program-manager' ) );
			echo '</div></header>';

			return;
		}

		printf(
			'<p class="wpcpm-head__title">%s</p>',
			esc_html(
				null === $all
					? sprintf(
						/* translators: %s: how many decisions wait. */
						_n( '%s decision waits for you', '%s decisions wait for you', $total, 'wpcredits-program-manager' ),
						number_format_i18n( $total )
					)
					: sprintf(
						/* translators: 1: how many of the decisions that wait are shown, 2: how many wait in all. */
						_n( '%1$s of %2$s decision shown', '%1$s of %2$s decisions shown', $all, 'wpcredits-program-manager' ),
						number_format_i18n( $total ),
						number_format_i18n( $all )
					)
			)
		);

		if ( ! empty( $oldest ) ) {
			$days = self::days_since( (int) $oldest['since'] );

			printf(
				'<p class="wpcpm-head__lede">%s</p>',
				esc_html(
					0 === $days
						/* translators: %s: a queue's name, such as "Semester reports". */
						? sprintf( __( 'The oldest came in today, in %s.', 'wpcredits-program-manager' ), $oldest['title'] )
						/* translators: 1: a number of days, 2: a queue's name, such as "Semester reports". */
						: sprintf( _n( 'The oldest has waited %1$s day, in %2$s.', 'The oldest has waited %1$s days, in %2$s.', $days, 'wpcredits-program-manager' ), number_format_i18n( $days ), $oldest['title'] )
				)
			);

			$href = empty( $oldest['draw'] ) ? (string) $oldest['screen'] : '#' . (string) $oldest['anchor'];

			printf(
				'<div class="wpcpm-head__actions"><a class="wpcpm-btn" href="%1$s">%2$s</a></div>',
				esc_url( $href ),
				esc_html__( 'Review the oldest', 'wpcredits-program-manager' )
			);
		}

		echo '</div></header>';
	}

	/**
	 * The program's figures, as the homepage draws them: the two shares with their base, the active
	 * mentors and the programs running, and one line that says when each was read.
	 *
	 * @param array $data What `WPCPM_Administrators_Cards::collect()` returned.
	 */
	private static function render_figures( array $data ) {
		$cells     = array();
		$published = class_exists( 'WPCPM_Outcome_Figures' ) ? WPCPM_Outcome_Figures::published() : array();
		$figures   = isset( $published['figures'] ) ? (array) $published['figures'] : array();

		if ( isset( $figures['graduation'] ) ) {
			$cells[] = array(
				/* translators: %s: a share, a whole number from 0 to 100. */
				'value' => sprintf( _x( '%s%%', 'a share, as a percentage', 'wpcredits-program-manager' ), number_format_i18n( (int) $figures['graduation']['share'] ) ),
				'label' => __( 'of WordPress Credits students graduate rather than drop out', 'wpcredits-program-manager' ),
				/* translators: 1: students who graduated, 2: students who graduated or dropped out. */
				'base'  => sprintf( _n( '%1$s of %2$s student who graduated or dropped out', '%1$s of %2$s students who graduated or dropped out', (int) $figures['graduation']['n'], 'wpcredits-program-manager' ), number_format_i18n( (int) $figures['graduation']['count'] ), number_format_i18n( (int) $figures['graduation']['n'] ) ),
			);
		}

		if ( isset( $figures['recommend'] ) ) {
			$cells[] = array(
				/* translators: %s: a share, a whole number from 0 to 100. */
				'value' => sprintf( _x( '%s%%', 'a share, as a percentage', 'wpcredits-program-manager' ), number_format_i18n( (int) $figures['recommend']['share'] ) ),
				'label' => __( 'of graduates would recommend the program', 'wpcredits-program-manager' ),
				/* translators: %s: how many answered the question on the final survey. */
				'base'  => sprintf( _n( '%s answer to the final survey', '%s answers to the final survey', (int) $figures['recommend']['n'], 'wpcredits-program-manager' ), number_format_i18n( (int) $figures['recommend']['n'] ) ),
			);
		}

		$mentors = isset( $data['mentor_engagement'] ) ? (array) $data['mentor_engagement'] : array();

		if ( isset( $mentors['active'] ) ) {
			// As the list of mentors counts them, so the two pages say one number.
			$mentors = WPCPM_Mentor_Engagement::everyone( $mentors );
			$cells[] = array(
				'value' => number_format_i18n( $mentors['active'] ),
				'label' => _n( 'active mentor', 'active mentors', $mentors['active'], 'wpcredits-program-manager' ),
				/* translators: %s: a number of mentors. */
				'base'  => sprintf( _n( '%s seen in the last 30 days', '%s seen in the last 30 days', $mentors['seen_30'], 'wpcredits-program-manager' ), number_format_i18n( $mentors['seen_30'] ) ),
			);
		}

		$programs = isset( $data['programs'] ) ? (array) $data['programs'] : array();

		if ( isset( $programs['tracks'] ) ) {
			$running = 0;

			foreach ( (array) $programs['tracks'] as $track ) {
				if ( is_array( $track ) && ! empty( $track['in_progress'] ) ) {
					++$running;
				}
			}

			$institutions = class_exists( 'WPCPM_Test_Institutions' ) && isset( $programs['rows'] ) ? WPCPM_Test_Institutions::count_real_rows( (array) $programs['rows'], 'record' ) : 0;

			$cells[] = array(
				'value' => number_format_i18n( $running ),
				'label' => _n( 'program running', 'programs running', $running, 'wpcredits-program-manager' ),
				/* translators: %s: a number of institutions. */
				'base'  => sprintf( _n( 'at %s institution', 'at %s institutions', $institutions, 'wpcredits-program-manager' ), number_format_i18n( $institutions ) ),
			);
		}

		if ( empty( $cells ) ) {
			return;
		}

		printf( '<section class="wpcpm-figures wpcpm-figures--%1$d" aria-label="%2$s">', count( $cells ), esc_attr__( 'The program\'s numbers', 'wpcredits-program-manager' ) );

		foreach ( $cells as $cell ) {
			printf(
				'<div class="wpcpm-figure"><p class="wpcpm-figure__value">%1$s</p><p class="wpcpm-figure__label">%2$s</p><p class="wpcpm-figure__base">%3$s</p></div>',
				esc_html( $cell['value'] ),
				esc_html( $cell['label'] ),
				esc_html( $cell['base'] )
			);
		}

		if ( ! empty( $published['read'] ) ) {
			$source = sprintf(
				/* translators: %s: the date the shares were read. */
				__( 'Shares as of %s, counted by this site from the program\'s records with the homepage\'s definitions; mentors and programs as of today.', 'wpcredits-program-manager' ),
				wp_date( (string) get_option( 'date_format' ), (int) $published['read'] )
			);
		} else {
			$source = __( 'Mentors and programs as of today, from the program\'s records.', 'wpcredits-program-manager' );
		}

		printf( '<p class="wpcpm-figures__source">%s</p>', esc_html( $source ) );
		echo '</section>';
	}

	/**
	 * The Waiting group's body: a card for each queue with something in it, its row saying how long the
	 * oldest has waited; the mentor applications as a row that opens their screen; and one sentence that
	 * names every empty queue, each name a link to its screen, so nothing seems to have gone. A card whose
	 * queue is empty is drawn after all while it holds the outcome of the decision just taken, and the Events
	 * card also while an event is coming up.
	 *
	 * @param array $wait What `waiting()` returned.
	 */
	private static function render_waiting( array $wait ) {
		// The card the outcome of the decision just taken is held for: `render_messages()` took the flash that
		// names it, so it is read from what it held.
		$target = (string) WPCPM_Dashboard_Card::held_anchor();
		$empty  = array();

		// Every card with work is a row, folded, that opens in place on Review (the concepts' inbox).
		WPCPM_Dashboard_Card::fold( true, __( 'Review', 'wpcredits-program-manager' ) );

		foreach ( $wait['queues'] as $key => $queue ) {
			$held = '' !== $target && $target === $queue['anchor'];

			// The Events card stays while an event is coming up, at its place, with the cue Open: nothing on it waits for a
			// decision, and it counts nothing more, since `waiting()` counted only what waits. With none coming up it is
			// named with the empty queues, and its name opens it, for the plan of the program's own events.
			$stays = ! empty( $queue['coming'] ) && $queue['n'] <= 0;

			// So does a card the address asks for: an email's link to a decided application, a page of the decided ones,
			// and the name of an empty queue whose card is the one place that lists it (1.123.139).
			$stays = $stays || ( ! empty( $queue['asked'] ) && $queue['n'] <= 0 );

			if ( $queue['n'] <= 0 && ! $held && ! $stays ) {
				// The name alone where there is no address: the Events card is on this page, which may have none of its own.
				$empty[ $key ] = '' === (string) $queue['screen'] ? esc_html( (string) $queue['title'] ) : sprintf( '<a href="%1$s">%2$s</a>', esc_url( (string) $queue['screen'] ), esc_html( (string) $queue['title'] ) );
				continue;
			}

			if ( $stays ) {
				WPCPM_Dashboard_Card::fold( true, __( 'Open', 'wpcredits-program-manager' ) );
				call_user_func( $queue['draw'] );
				WPCPM_Dashboard_Card::fold( true, __( 'Review', 'wpcredits-program-manager' ) );
				continue;
			}

			$age = '';

			if ( $queue['since'] > 0 ) {
				$age = WPCPM_Dashboard_Card::waited( (int) $queue['since'] );

				WPCPM_Dashboard_Card::age( $queue['anchor'], $age );
			}

			if ( is_callable( $queue['draw'] ) ) {
				call_user_func( $queue['draw'] );
				continue;
			}

			// The mentor applications while the site does not keep the record: decided on the Mentors screen, a row that opens it.
			self::render_mentor_row( $queue, $age );
		}

		WPCPM_Dashboard_Card::fold( false );

		if ( empty( $empty ) ) {
			return;
		}

		$count = count( $empty );

		// The sentence is the group's note, 22px under the last row (parts.css); its words and links are today's. Once the
		// site keeps the record two of the screens are views of this page, and the Events card is on it before that, so the
		// sentence does not say wp-admin.
		$site = WPCPM_Administrators_Cards::site_keeps_record() || isset( $empty['sponsor_events'] );

		printf(
			'<p class="wpcpm-ui-group__note">%s</p>',
			wp_kses(
				sprintf(
					count( $wait['queues'] ) === $count
						? ( $site
							/* translators: 1: a number of queues, 2: their names, each a link, as a list. */
							? _n( 'Nothing waits in the %1$s queue: %2$s. Its name opens its screen.', 'Nothing waits in any of the %1$s queues: %2$s. Each name opens its screen.', $count, 'wpcredits-program-manager' )
							/* translators: 1: a number of queues, 2: their names, each a link, as a list. */
							: _n( 'Nothing waits in the %1$s queue: %2$s. Its name opens its screen in wp-admin.', 'Nothing waits in any of the %1$s queues: %2$s. Each name opens its screen in wp-admin.', $count, 'wpcredits-program-manager' ) )
						: ( $site
							/* translators: 1: a number of queues, 2: their names, each a link, as a list. */
							? _n( 'Nothing waits in the %1$s other queue: %2$s. Its name opens its screen.', 'Nothing waits in the %1$s other queues: %2$s. Each name opens its screen.', $count, 'wpcredits-program-manager' )
							/* translators: 1: a number of queues, 2: their names, each a link, as a list. */
							: _n( 'Nothing waits in the %1$s other queue: %2$s. Its name opens its screen in wp-admin.', 'Nothing waits in the %1$s other queues: %2$s. Each name opens its screen in wp-admin.', $count, 'wpcredits-program-manager' ) ),
					number_format_i18n( $count ),
					wp_sprintf( '%l', array_values( $empty ) )
				),
				array( 'a' => array( 'href' => array() ) )
			)
		);
	}

	/**
	 * The Mentor applications row on the shared parts (design 2.3, 4.1, M3): the card fold's box and head, which
	 * does not open, since the applications are decided on the Mentors screen. Its head holds the title, how many
	 * wait, how long the oldest has waited, the help slot and the external-link icon in the chevron's place, then
	 * the Review link to the Mentors screen's queue as the secondary button; the help link to the guide's job is
	 * printed after the row and laid into the slot by the section's grid, as a card's is.
	 *
	 * @param array  $queue The queue, as `waiting()` returned it.
	 * @param string $age   How long the oldest has waited, in words; '' when no row says.
	 */
	private static function render_mentor_row( array $queue, $age ) {
		$n = (int) $queue['n'];

		$head   = WPCPM_UI::fold_head(
			array(
				'size'      => 'card',
				'title'     => (string) $queue['title'],
				/* translators: %s: how many applications wait. */
				'phrase'    => sprintf( _n( '%s waiting', '%s waiting', $n, 'wpcredits-program-manager' ), number_format_i18n( $n ) ),
				'tag'       => '' !== (string) $age ? array(
					'words' => (string) $age,
					'tone'  => 'red',
				) : null,
				'help_slot' => true,
				'leaves'    => true,
			)
		);
		$review = WPCPM_UI::button(
			array(
				'label'   => __( 'Review', 'wpcredits-program-manager' ),
				'kind'    => 'secondary',
				'href'    => (string) $queue['screen'],
				'context' => __( 'on the Mentors screen', 'wpcredits-program-manager' ),
				'side'    => 'front',
			)
		);
		$help   = WPCPM_Guide_Jobs::link( 'mentor-application', (string) $queue['title'] );

		printf(
			'<section class="wpcpm-administrator__card wpcpm-ui-fold-card" id="%1$s"><div class="wpcpm-ui-fold wpcpm-ui-fold--row"><div class="wpcpm-ui-fold__head">%2$s%3$s</div></div>%4$s</section>',
			esc_attr( (string) $queue['anchor'] ),
			$head, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::fold_head().
			$review, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::button().
			'' !== $help ? '<p class="wpcpm-ui-fold__help">' . WPCPM_UI::help_link( $help ) . '</p>' : '' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Guide_Jobs::link().
		);
	}

	/**
	 * The Reference view: the sponsors, the programs running and the mentors' use of the site, then the
	 * Tools from our sponsors and the resources, all of which the Overview leaves out.
	 *
	 * @param array   $data   What `WPCPM_Administrators_Cards::collect()` returned.
	 * @param WP_User $viewer The Administrator.
	 */
	private static function render_reference( array $data, $viewer ) {
		echo '<header class="wpcpm-head"><div class="wpcpm-head__copy">';
		echo self::page_name(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in page_name().
		printf( '<p class="wpcpm-head__title">%s</p>', esc_html__( 'The program', 'wpcredits-program-manager' ) );
		$moved = self::is_view( self::VIEW_MENTOR_ACTIVITY );
		printf( '<p class="wpcpm-head__lede">%s</p>', $moved ? esc_html__( 'The sponsors, the programs running and what the mentoring adds up to, then the tools from our sponsors.', 'wpcredits-program-manager' ) : esc_html__( 'The sponsors, the programs running and how the mentors use the site, then the tools from our sponsors.', 'wpcredits-program-manager' ) );
		echo '</div></header>';

		self::render_messages();
		echo WPCPM_Dashboard_Card::SLOT; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A fixed comment.

		echo '<div class="wpcpm-reference">';

		WPCPM_Dashboard_Card::group(
			array_merge(
				self::GROUP,
				array(
					'id'    => 'reference',
					'title' => __( 'The program\'s numbers', 'wpcredits-program-manager' ),
					'lead'  => class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() ? __( 'Read from the site\'s records.', 'wpcredits-program-manager' ) : __( 'Read from the site and Airtable.', 'wpcredits-program-manager' ),
					'cards' => static function () use ( $data, $moved ) {
						WPCPM_Administrators_Cards::render_sponsors_strip( isset( $data['sponsors'] ) ? (array) $data['sponsors'] : array() );
						WPCPM_Administrators_Cards::render_programs( $data['programs'] );
						WPCPM_Administrators_Cards::render_mentor_engagement( ! $moved && isset( $data['mentor_engagement'] ) ? (array) $data['mentor_engagement'] : array() );
						WPCPM_Administrators_Cards::render_mentor_impact( isset( $data['mentor_impact'] ) ? (array) $data['mentor_impact'] : array() );
					},
				)
			)
		);

		if ( $moved ) {
			/* translators: %s: a link, "Mentor activity". */
			$line = sprintf( esc_html__( 'How the mentors use the site is on %s.', 'wpcredits-program-manager' ), '<a href="' . esc_url( self::view_url( self::VIEW_MENTOR_ACTIVITY ) ) . '">' . esc_html__( 'Mentor activity', 'wpcredits-program-manager' ) . '</a>' );
			// At the anchor the card Mentor engagement had here: an address with a fragment cannot be sent on by the server.
			echo WPCPM_UI::intro( '', 'muted', 'wpcpm-mentor-engagement', $line ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above and in WPCPM_UI::intro().
		}

		echo '</div>';

		// The group's heading is an h2, so the Tools section's h3 would read as the group's in an outline: an
		// h2 over it, for a screen reader alone, printed only over something. The Resources column that stood
		// beside it is gone (1.123.71): its Slack, handbook and Need help? are the menu's Help, its way into
		// wp-admin the menu's own, and its updates the menu's Program updates (the owner, 11 November 2026:
		// "Not needed, duplicated").
		ob_start();

		// Every live offer with its audience, for the program (spec 6.5). No switch for managers.
		if ( class_exists( 'WPCPM_Sponsor_Tools' ) ) {
			WPCPM_Sponsor_Tools::render( WPCPM_Sponsor_Tools::AUDIENCE_MANAGERS, $viewer );
		}

		$after = (string) ob_get_clean();

		if ( '' === trim( $after ) ) {
			return;
		}

		// On the shared parts the section is a group of the view, its title the group title part in today's words, as
		// "The program's numbers" wears over its cards, with no inset of its own (task V1, ruling 5).
		if ( class_exists( 'WPCPM_UI', false ) && WPCPM_UI::on() ) {
			WPCPM_Dashboard_Card::group(
				array_merge(
					self::GROUP,
					array(
						'id'    => 'tools',
						'title' => __( 'Tools from our sponsors', 'wpcredits-program-manager' ),
						'cards' => static function () use ( $after ) {
							echo $after; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The Tools section's own markup, which escapes what it prints.
						},
					)
				)
			);

			return;
		}

		printf( '<h2 class="screen-reader-text">%s</h2>', esc_html__( 'From our sponsors', 'wpcredits-program-manager' ) );
		echo $after; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The Tools section's own markup, which escapes what it prints, held until the page knew it had any.
	}

	/**
	 * What the last decision left to say, in the words the wp-admin queue would use.
	 *
	 * Every handler this page posts to flashes on the Institutions screen's channel, so the
	 * message maps of those handlers are merged here, the sponsor agreement's under its own prefix,
	 * since its keys are the institution agreement's. Taken once, so it shows
	 * once, here or there. Draft now (WPCPM_Semester_Report_Screen::ACTION_DRAFT) is the one
	 * decision this page posts that flashes somewhere else, on its own screen's channel, so it
	 * is read separately below rather than merged into this map (since 1.92.0, decision 2 of
	 * the final review: a successful draft never flashes here at all, because it leaves this
	 * page for the editor; only a refusal does). The Sponsor reports card's Draft now (1.115.0)
	 * is not that one: its handler flashes a refusal on this channel when the press came from
	 * this page, so the Sponsors screen's report words are merged into this map, and a draft
	 * that is made leaves for its editor, as the semester report's does. The Events
	 * card's three decisions (1.117.0) are posted from this page alone and flash on this
	 * channel whatever they decide, so their words are merged too; a stale nonce or a missing
	 * capability stops on WordPress's own screen before any decision, and flashes nothing.
	 */
	private static function render_messages() {
		$status = sanitize_key( (string) WPCPM_Flash::take( WPCPM_Institutions::FLASH ) );
		$card   = WPCPM_Dashboard_Card::targeted();
		$held   = false;

		if ( '' !== $status ) {
			$messages = array();

			if ( method_exists( 'WPCPM_Institutions', 'queue_messages' ) ) {
				$messages = array_merge( $messages, (array) WPCPM_Institutions::queue_messages() );
			}

			if ( class_exists( 'WPCPM_Institution_Panel' ) && method_exists( 'WPCPM_Institution_Panel', 'messages' ) ) {
				$messages = array_merge( $messages, (array) WPCPM_Institution_Panel::messages() );
			}

			if ( class_exists( 'WPCPM_Institution_Request' ) && method_exists( 'WPCPM_Institution_Request', 'messages' ) ) {
				$messages = array_merge( $messages, (array) WPCPM_Institution_Request::messages() );
			}

			if ( class_exists( 'WPCPM_Sponsor_Posts' ) && method_exists( 'WPCPM_Sponsor_Posts', 'messages' ) ) {
				$messages = array_merge( $messages, (array) WPCPM_Sponsor_Posts::messages() );
			}

			if ( class_exists( 'WPCPM_Sponsor_Offer_Review' ) && method_exists( 'WPCPM_Sponsor_Offer_Review', 'messages' ) ) {
				$messages = array_merge( $messages, (array) WPCPM_Sponsor_Offer_Review::messages() );
			}

			// The sponsor agreement's keys are the institution agreement's too, each worded for its
			// own audience, so its outcomes come back here under its prefix and its sentences are
			// read under it: neither audience is told the other's words.
			if ( class_exists( 'WPCPM_Sponsor_Agreement' ) && method_exists( 'WPCPM_Sponsor_Agreement', 'manager_messages' ) ) {
				foreach ( (array) WPCPM_Sponsor_Agreement::manager_messages() as $key => $message ) {
					$messages[ WPCPM_Sponsor_Agreement::DASHBOARD_PREFIX . $key ] = $message;
				}
			}

			if ( class_exists( 'WPCPM_Sponsor_Application' ) && method_exists( 'WPCPM_Sponsor_Application', 'manager_messages' ) ) {
				$messages = array_merge( $messages, (array) WPCPM_Sponsor_Application::manager_messages() );
			}

			if ( class_exists( 'WPCPM_Sponsor_Report_Screen' ) && method_exists( 'WPCPM_Sponsor_Report_Screen', 'messages' ) ) {
				$messages = array_merge( $messages, (array) WPCPM_Sponsor_Report_Screen::messages() );
			}

			if ( class_exists( 'WPCPM_Sponsor_Event_Queue' ) && method_exists( 'WPCPM_Sponsor_Event_Queue', 'messages' ) ) {
				$messages = array_merge( $messages, (array) WPCPM_Sponsor_Event_Queue::messages() );
			}

			if ( class_exists( 'WPCPM_Sync_Module' ) && method_exists( 'WPCPM_Sync_Module', 'sync_messages' ) ) {
				$messages = array_merge( $messages, (array) WPCPM_Sync_Module::sync_messages() );
			}

			// The channel read here is the Institutions screen's, so a run's outcome found on it is that screen's run,
			// said in the Institutions check's words.
			$messages = array_merge( $messages, WPCPM_Institutions::check_messages() );

			if ( isset( $messages[ $status ] ) && is_array( $messages[ $status ] ) ) {
				$sentence = (string) $messages[ $status ][1];

				// The sponsor application queue's `sapp-account` sentence names what the site
				// said when the account step failed, and that detail is one-shot: it is read
				// here, on the one status being printed, and never inside the map, which
				// anything that wants a sentence builds.
				if ( class_exists( 'WPCPM_Sponsor_Application' ) && method_exists( 'WPCPM_Sponsor_Application', 'sentence_for' ) ) {
					$sentence = (string) WPCPM_Sponsor_Application::sentence_for( $status, $sentence );
				}

				// So does a press on a school's list of add requests that closed only some of them: how many, of how many
				// (`WPCPM_Institution_Request::sentence_for()`).
				if ( is_callable( array( 'WPCPM_Institution_Request', 'sentence_for' ) ) ) {
					$sentence = (string) WPCPM_Institution_Request::sentence_for( $status, $sentence );
				}

				WPCPM_Dashboard_Card::hold( $card, (string) $messages[ $status ][0], $sentence );

				$held = '' !== trim( $sentence );
			}
		}

		self::render_student_message( $card );
		self::render_event_message( $card );
		self::render_report_message( $card, $held );
	}

	/**
	 * What a press on a card about students did (1.123.140), read on the students' own channel and in its own words. Only
	 * for a press that came back to such a card: made on the Registrations view, that view says it.
	 *
	 * @param string $card The card the handler named, or ''.
	 */
	private static function render_student_message( $card ) {
		if ( class_exists( 'WPCPM_Student_Registrations_View' ) && 'wpcpm-' . WPCPM_Student_Registrations_View::CARD === $card ) {
			$messages = array( 'WPCPM_Student_Registrations_Tab', 'messages' );
		} elseif ( class_exists( 'WPCPM_Student_Interests_Card' ) && 'wpcpm-' . WPCPM_Student_Interests_Card::CARD === $card ) {
			$messages = array( 'WPCPM_Student_Interests_Tab', 'messages' );
		} else {
			return;
		}

		// One channel for both: the students' own. Beside it, whose form or interest it was.
		$status   = sanitize_key( (string) WPCPM_Flash::take( 'students_admin' ) );
		$who      = WPCPM_Flash::take( 'students_admin_who' );
		$messages = call_user_func( $messages, is_string( $who ) ? $who : '' );

		if ( isset( $messages[ $status ] ) ) {
			WPCPM_Dashboard_Card::hold( $card, (string) $messages[ $status ][0], (string) $messages[ $status ][1] );
		}
	}

	/**
	 * What the manager's own Join or Leave did (1.123.145), read on the channel of the list the four dashboards share and
	 * in its words. Held for the Events card the press was made on, so the card comes back open with the sentence on top
	 * in the page the server sends; before, only the page's script opened it.
	 *
	 * @param string $card The card the handler named, or ''.
	 */
	private static function render_event_message( $card ) {
		if ( ! class_exists( 'WPCPM_Sponsor_Event_List' ) || WPCPM_Sponsor_Event_List::ADMIN_ANCHOR !== $card ) {
			return;
		}

		$said = WPCPM_Sponsor_Event_List::outcome();

		if ( is_array( $said ) ) {
			WPCPM_Dashboard_Card::also( $card, (string) $said[0], (string) $said[1] );
		}
	}

	/**
	 * What a refused Draft now left to say, read on the semester report screen's own flash
	 * channel and in its own words: `message_for()` is the one place that decides what a
	 * status there means, and this page must not spell the same refusal differently.
	 *
	 * @param string $card The card the handler named, or ''.
	 * @param bool   $held Whether a status of the dashboard's own channel is held already, which the
	 *                     refusal is said after.
	 */
	private static function render_report_message( $card, $held ) {
		if ( ! class_exists( 'WPCPM_Semester_Report_Screen' ) || ! method_exists( 'WPCPM_Semester_Report_Screen', 'message_for' ) ) {
			return;
		}

		$flash = WPCPM_Flash::take( WPCPM_Semester_Report_Screen::FLASH );

		if ( ! is_array( $flash ) || empty( $flash['status'] ) ) {
			return;
		}

		list( , $text ) = WPCPM_Semester_Report_Screen::message_for( $flash );

		if ( '' === $text ) {
			return;
		}

		// Only bounce() honors the return field, so every report message that lands here is a
		// refusal: a successful Draft now opens the new draft in the editor instead. It is held as an
		// error, for the card it came from, or said after the status of the page's own channel held
		// already, as both were printed before the outcomes moved into the cards (the fix wave of
		// 1.123.58).
		if ( $held ) {
			WPCPM_Dashboard_Card::also( $card, 'error', $text );
		} else {
			WPCPM_Dashboard_Card::hold( $card, 'error', $text );
		}
	}

	/**
	 * One sentence in the dashboard's shell, for the viewer who gets no page, with an optional
	 * button - the shape WPCPM_Institutions_Dashboard::notice() also draws for its own
	 * logged-out visitor.
	 *
	 * @param string $message     Escaped text, or text with the one link `nothing_to_show()` adds.
	 * @param string $action_url  Optional action URL.
	 * @param string $action_text Optional action label.
	 * @return string
	 */
	private static function notice( $message, $action_url = '', $action_text = '' ) {
		$html = '<div class="wpcpm-dashboard wpcpm-dashboard--notice"><p>' . wp_kses( (string) $message, array( 'a' => array( 'href' => array() ) ) ) . '</p>';

		if ( $action_url && $action_text ) {
			$html .= '<p><a class="wpcpm-button" href="' . esc_url( $action_url ) . '">' . esc_html( $action_text ) . '</a></p>';
		}

		return WPCPM_Dashboard_Frame::notice( 'administrator', self::title(), $html . '</div>' );
	}
}
