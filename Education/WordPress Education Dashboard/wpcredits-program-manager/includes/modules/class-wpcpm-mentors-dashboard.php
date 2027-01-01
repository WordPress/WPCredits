<?php
/**
 * Mentors module - the mentor's own students page.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the page each mentor sees: the students assigned to them in Airtable.
 *
 * There is one page, not one page per mentor. The page renders against the
 * logged-in user, so every mentor gets their own view of it and no mentor can
 * reach another's list by guessing a URL - which a per-mentor permalink would
 * invite. Program managers can inspect any mentor's view via `?wpcpm_mentor=<id>`.
 */
class WPCPM_Mentors_Dashboard {

	const SHORTCODE = 'wpcpm_mentor_dashboard';
	const BLOCK     = 'wpcpm/mentor-dashboard';
	const OPT_PAGE  = 'wpcpm_mentor_page_id';
	const STYLE     = 'wpcpm-mentor-dashboard';
	const SCRIPT    = 'wpcpm-mentor-dashboard';

	/** The triage, search and counts laid over the rendered list. */
	const TRIAGE_STYLE  = 'wpcpm-triage';
	const TRIAGE_SCRIPT = 'wpcpm-triage';

	const VIEW_ARG          = 'wpcpm_view';
	const VIEW_OVERVIEW     = 'overview';
	const VIEW_STUDENTS     = 'students';
	const VIEW_CALLS        = 'calls';
	const VIEW_AVAILABILITY = 'availability';
	const VIEW_EVENTS       = 'events';
	const VIEW_TOOLS        = 'tools';
	const VIEW_GUIDE        = 'guide';
	const VIEW_UPDATES      = 'updates';
	const FRAME_PAGE        = 'mentor';
	const MENTOR_ARG        = 'wpcpm_mentor';

	/** The cards each view draws, by their anchors without `wpcpm-`: what view_card_url() routes by. */
	const VIEW_CARDS = array(
		'students'     => array( 'student', 'mentees' ),
		'calls'        => array( 'calls' ),
		'availability' => array( 'availability' ),
		'events'       => array( 'sevents' ),
		'tools'        => array( 'tools' ),
	);

	/**
	 * Views worked out for each mentor and reader, as WPCPM_Institutions_Dashboard::$memo keeps them.
	 *
	 * @var array<string, string[]>
	 */
	private static $memo = array();

	/**
	 * What waits in each view, worked out for each mentor and reader, until forget().
	 *
	 * @var array<string, array<string, int>>
	 */
	private static $waits_memo = array();

	/**
	 * Records which title revision this site has been brought up to.
	 *
	 * A counter rather than a flag, for the reason the student page found out the hard
	 * way: a boolean records only *that* a rename happened, so a site renamed once is
	 * skipped for ever and keeps a title a revision old.
	 */
	const OPT_TITLE_FIXED = 'wpcpm_mentor_page_title_fixed';

	/** The current title revision. Bump this whenever the page's title changes. */
	const TITLE_VERSION = 1;

	/**
	 * Page titles this plugin has shipped for the mentor page.
	 *
	 * Only a title the plugin itself created is ever replaced - anything a site has
	 * renamed by hand is theirs and is left alone.
	 */
	const OLD_TITLES = array( 'My Students' );

	/**
	 * Where a student's Slack handle links to.
	 *
	 * The program's channel, not the person: Slack has no public per-user URL, so
	 * every handle points at the place a mentor would go to use it. The same target
	 * for every student, by design.
	 */
	const SLACK_URL = WPCPM_Handbook_Assistant::SLACK_PROGRAM;

	/**
	 * Hook up the shortcode, block and styles.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		// After `register`, and once only. `ensure_page()` sets a title when it *creates*
		// the page, so an install that predates a wording change keeps the old one for ever.
		add_action( 'init', array( __CLASS__, 'maybe_rename_page' ), 20 );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue_editor_style' ) );

		// Make the page reachable. Without these a mentor has an account, a page
		// gated to their level, and no route to it: logging in drops them on a
		// wp-admin screen that shows them nothing.
		add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), 10, 3 );
		add_action( 'admin_init', array( __CLASS__, 'replace_admin_dashboard' ) );
	}

	/**
	 * Bring an existing page's title in line with the current wording.
	 *
	 * Runs at most once per site: the flag is written whatever the outcome, so a site that
	 * has deliberately renamed the page is not asked again on every request.
	 *
	 * The *slug* is deliberately untouched. It is `mentor-dashboard`, the theme matches its
	 * template on it, and renaming it would break that and every existing link.
	 */
	public static function maybe_rename_page() {
		if ( (int) get_option( self::OPT_TITLE_FIXED ) >= self::TITLE_VERSION ) {
			return;
		}

		update_option( self::OPT_TITLE_FIXED, self::TITLE_VERSION, false );

		$page_id = (int) get_option( self::OPT_PAGE );
		$page    = $page_id ? get_post( $page_id ) : null;

		if ( ! $page instanceof WP_Post || ! in_array( $page->post_title, self::OLD_TITLES, true ) ) {
			return;
		}

		wp_update_post(
			array(
				'ID'         => $page->ID,
				'post_title' => __( 'Mentor Report Card', 'wpcredits-program-manager' ),
			)
		);
	}

	/**
	 * Whether this user should be treated as a mentor for routing purposes.
	 *
	 * Recognized the same way the toolbar link recognizes them, then narrowed twice.
	 *
	 * Program managers are excluded - they need wp-admin. So is anyone who can write posts:
	 * an account that happens to hold the Mentor role *and* an editor or author role has a
	 * legitimate reason to be in the admin, and bouncing them out of it would be worse than
	 * the problem being solved. Those two exclusions are also what makes it safe to start
	 * from `is_mentor()`, which counts an administrator linked to a record.
	 *
	 * @param int|WP_User|null $user Optional user; defaults to the current user.
	 * @return bool
	 */
	private static function should_route( $user = null ) {
		$user = WPCPM_Roles::resolve_user( $user );

		if ( ! $user instanceof WP_User || ! $user->exists() ) {
			return false;
		}

		// The same test the toolbar link uses - the role *or* an Airtable link - and not the
		// role alone, narrowed to a mentor whose mentoring has not ended: see is_active_mentor().
		// Testing the role here meant the toolbar offered them their page while the redirects
		// behaved as though they were not a mentor at all: they logged in and stayed on the
		// wp-admin dashboard. And the page a mentor who has left would be sent to has nothing on it.
		if ( ! self::is_active_mentor( $user ) ) {
			return false;
		}

		// `edit_others_posts`, not `edit_posts`. The clause means "this account works in
		// wp-admin", and `edit_posts` stopped answering that when Phase S3 granted `edit_posts`,
		// `delete_posts` and `upload_files` to every member of every sponsor whose posting flag
		// is on, which is the default. `WPCPM_Sponsor_Members::attach()` allows a mentor on
		// purpose, so a mentor working for a sponsor held `edit_posts` - and the Sponsor
		// Dashboard's own routing excludes mentors by design, so that account was routed by
		// neither page and landed on the wp-admin dashboard at login (the whole-branch review of
		// 1.99.0, the mentor-side twin of FSPON-3). An editor or an administrator holds
		// `edit_others_posts`; a representative writing the sponsor's own posts does not.
		if ( user_can( $user->ID, WPCPM_Roles::CAP_MANAGE ) || user_can( $user->ID, 'edit_others_posts' ) ) {
			return false;
		}

		return (bool) WPCPM_Settings::get_value( 'mentor_home' );
	}

	/**
	 * Send mentors to their students page when they log in.
	 *
	 * @param string           $redirect_to           Where WordPress intends to send them.
	 * @param string           $requested_redirect_to Where the request asked to go.
	 * @param WP_User|WP_Error $user                  The user, or an error.
	 * @return string
	 */
	public static function login_redirect( $redirect_to, $requested_redirect_to, $user ) {
		if ( ! $user instanceof WP_User || ! self::should_route( $user ) ) {
			return $redirect_to;
		}

		$page = self::page_url();

		if ( '' === $page ) {
			return $redirect_to;
		}

		// A specific destination was asked for - typically because they followed a link to
		// gated content and were bounced through the login form. Honor it; overriding would
		// take them somewhere they did not ask to go.
		//
		// Asked through `is_explicit_redirect()` rather than by testing for a non-empty
		// string, which is what this used to do and which was never true of an ordinary
		// login: core's form carries a hidden `redirect_to` defaulting to `admin_url()`, so
		// the guard fired every single time and this filter never redirected anybody. What
		// actually delivered them was the `admin_init` fallback below, one hop later.
		if ( WPCPM_Request::is_explicit_redirect( $requested_redirect_to ) ) {
			return $redirect_to;
		}

		return $page;
	}

	/**
	 * Use the students page in place of the wp-admin Dashboard.
	 *
	 * Only the Dashboard itself is redirected. `profile.php` is deliberately left
	 * alone so a mentor can still change their own password and name.
	 */
	public static function replace_admin_dashboard() {
		if ( wp_doing_ajax() || ! self::should_route() ) {
			return;
		}

		global $pagenow;

		if ( 'index.php' !== $pagenow ) {
			return;
		}

		$page = self::page_url();

		if ( '' === $page ) {
			return;
		}

		wp_safe_redirect( $page );
		exit;
	}

	/**
	 * Add a persistent link to the mentor page in the admin bar.
	 *
	 * The redirects cover arriving; this covers getting back, from anywhere on the
	 * site. Shown to program managers too, since they can inspect the page.
	 *
	 * @param WP_Admin_Bar $admin_bar Admin bar instance.
	 */
	public static function admin_bar_link( $admin_bar ) {
		if ( ! $admin_bar instanceof WP_Admin_Bar ) {
			return;
		}

		// Anyone with a list of their own gets the link, including an
		// administrator who also mentors; a manager who mentors nobody is only ever
		// looking at someone else's.
		$is_mentor  = self::mentor_gate( 'M7' );
		$can_manage = current_user_can( WPCPM_Roles::CAP_MANAGE );

		if ( ! $is_mentor && ! $can_manage ) {
			return;
		}

		$page = self::page_url();

		if ( '' === $page ) {
			return;
		}

		$admin_bar->add_node(
			array(
				'id'    => 'wpcpm-my-students',
				// Named for the page it opens, the way the student side's link is. A mentor
				// following "My Students" and landing on "Mentor Report Card" has to work
				// out for themselves that they are in the right place.
				'title' => __( 'Mentor Report Card', 'wpcredits-program-manager' ),
				'href'  => $page,
				'meta'  => array(
					'title' => $is_mentor
						? __( 'The students assigned to you', 'wpcredits-program-manager' )
						: __( 'Inspect any mentor\'s students', 'wpcredits-program-manager' ),
				),
			)
		);
	}

	/**
	 * Register the shortcode, the block and the stylesheet.
	 */
	public static function register() {
		self::register_assets();

		add_shortcode( self::SHORTCODE, array( __CLASS__, 'render' ) );

		$block_dir = WPCPM_PLUGIN_DIR . 'blocks/mentor-dashboard';

		if ( function_exists( 'register_block_type' ) && file_exists( $block_dir . '/block.json' ) ) {
			register_block_type(
				$block_dir,
				array( 'render_callback' => array( __CLASS__, 'render_block' ) )
			);
		}
	}

	/**
	 * Register (but do not enqueue) the stylesheet.
	 */
	public static function register_assets() {
		WPCPM_UI::register_assets();

		// Guarded per asset, not with one early return: this runs both on `init`
		// and again for the editor, and a single guard on the stylesheet would skip
		// registering the script on the second call.
		if ( ! wp_style_is( self::STYLE, 'registered' ) ) {
			wp_register_style(
				self::STYLE,
				WPCPM_PLUGIN_URL . 'assets/css/dashboard.css',
				// Core registers `dashicons` on the front end too. Declared here rather
				// than enqueued at each render site, so it cannot be forgotten at one.
				array( 'dashicons', WPCPM_UI::STYLE ),
				WPCPM_VERSION
			);
		}

		if ( ! wp_script_is( self::SCRIPT, 'registered' ) ) {
			wp_register_script(
				self::SCRIPT,
				WPCPM_PLUGIN_URL . 'assets/js/dashboard.js',
				array(),
				WPCPM_VERSION,
				true
			);
		}

		if ( ! wp_style_is( self::TRIAGE_STYLE, 'registered' ) ) {
			wp_register_style(
				self::TRIAGE_STYLE,
				WPCPM_PLUGIN_URL . 'assets/css/triage.css',
				array( self::STYLE ),
				WPCPM_VERSION
			);
		}

		if ( ! wp_script_is( self::TRIAGE_SCRIPT, 'registered' ) ) {
			wp_register_script(
				self::TRIAGE_SCRIPT,
				WPCPM_PLUGIN_URL . 'assets/js/triage.js',
				array(),
				WPCPM_VERSION,
				true
			);
		}
	}

	/**
	 * What the triage script needs to group, count and search the rendered list.
	 *
	 * Everything here is already on the page or already in this plugin - the script fetches
	 * nothing and writes nothing, and no student appears who was not rendered. It is handed over
	 * as data rather than scraped out of the markup so that changing a column's wording does not
	 * quietly change which pile a student lands in.
	 *
	 * Which mentor's list this is comes from `current_mentor()`, the same answer the render
	 * uses. The theme used to work it out for itself and the two disagreed for an administrator
	 * who also mentors - the rows are joined on Airtable record ID, so nothing matched and every
	 * row lost its end date and note count. There is only one answer now, by construction.
	 *
	 * @param int $mentor_id Mentor whose list is on screen.
	 * @return array
	 */
	public static function triage_data( $mentor_id ) {
		$students = array();
		$format   = (string) get_option( 'date_format' );
		$today    = (string) wp_date( 'Y-m-d' );

		foreach ( self::get_mentees( (int) $mentor_id ) as $mentee ) {
			if ( ! is_array( $mentee ) ) {
				continue;
			}

			$record = isset( $mentee['record_id'] ) ? (string) $mentee['record_id'] : '';

			// Without a record ID the card carries no anchor, so there is nothing to match this
			// row to. Such a student is left ungrouped rather than guessed at.
			if ( '' === $record ) {
				continue;
			}

			$end   = isset( $mentee['end'] ) ? (string) $mentee['end'] : '';
			$stamp = ( '' !== $end ) ? strtotime( $end ) : false;

			$institution = WPCPM_Mentors_Sync::resolve_stored(
				isset( $mentee['institution'] ) ? (string) $mentee['institution'] : '',
				'institutions'
			);
			$team        = WPCPM_Mentors_Sync::resolve_stored(
				isset( $mentee['team'] ) ? (string) $mentee['team'] : '',
				'teams'
			);

			$facts = self::triage_facts( $mentee, $today );

			$students[ $record ] = array(
				'name'         => isset( $mentee['name'] ) ? (string) $mentee['name'] : '',
				'institution'  => $institution,
				'team'         => $team,
				'status'       => isset( $mentee['status'] ) ? (string) $mentee['status'] : '',
				'isPast'       => ! empty( $mentee['is_past'] ),
				'end'          => $stamp ? gmdate( 'Y-m-d', $stamp ) : '',
				'endLabel'     => $stamp ? date_i18n( $format, $stamp ) : '',
				'notes'        => $facts['notes'],
				// The server's own answer to which pile this student is in, and the age of the newest
				// note it was worked out from: the script files a student under `group` and keeps its
				// own rule only for a payload that has none.
				'lastNoteDays' => $facts['lastNoteDays'],
				'group'        => $facts['group'],
				// Everything a mentor might type into the box, built here so the script never
				// has to read it back out of the rendered row.
				'search'       => self::search_haystack( $mentee, $institution, $team ),
			);
		}

		return array(
			'students' => $students,
			// The site's today, not the browser's: a mentor traveling should see the same
			// grouping as the program manager looking at the same list.
			'today'    => $today,
			'windows'  => array(
				'endingSoon' => self::ending_soon_days(),
				'staleNote'  => self::stale_note_days(),
			),
			'groups'   => self::mentee_groups(),
			'i18n'     => array(
				'searchHint'    => __( 'Search students, institutions or teams', 'wpcredits-program-manager' ),
				/* translators: 1: matching students, 2: total students. */
				'matchCount'    => __( '%1$s of %2$s students match', 'wpcredits-program-manager' ),
				'noMatches'     => __( 'No students match that search.', 'wpcredits-program-manager' ),
				/* translators: %s: number of matches within one group. */
				'groupMatches'  => __( '%s match', 'wpcredits-program-manager' ),
				'collapsedHint' => __( 'Some browsers do not search inside collapsed sections with Ctrl+F. Use Expand all first if you are looking for something specific.', 'wpcredits-program-manager' ),
			),
			'icons'    => array(
				'search' => WPCPM_Icons::ui( 'search', 16 ),
				'close'  => WPCPM_Icons::ui( 'close', 15 ),
				'people' => WPCPM_Icons::ui( 'people', 20 ),
			),
		);
	}

	/**
	 * How near the end of an internship counts as ending soon, in days: one place for the filter, read by the
	 * script's payload and by the rule the server files students by.
	 *
	 * @return int At least 1.
	 */
	private static function ending_soon_days(): int {
		/**
		 * Filter how near the end of an internship counts as ending soon.
		 *
		 * @param int $days Default 60.
		 */
		return max( 1, (int) apply_filters( 'wpcpm_ending_soon_days', 60 ) );
	}

	/**
	 * How long a student can go without a note before they are grouped as with no recent note, in days: one place for the filter.
	 *
	 * Matches the wording on the card - "no note in the last 30 days" - so the grouping and the notice cannot
	 * contradict each other.
	 *
	 * @return int At least 1.
	 */
	private static function stale_note_days(): int {
		/**
		 * Filter how long a student can go without a note before they are grouped as with no recent note.
		 *
		 * @param int $days Default 30.
		 */
		return max( 1, (int) apply_filters( 'wpcpm_stale_note_days', 30 ) );
	}

	/**
	 * Which pile a current student belongs in, by the rule `assets/js/triage.js` holds, so the Overview and the
	 * list of students answer alike. First match wins: a student who is past is on track; with no notes at all
	 * they have no recent note (`call`); notes whose dates are unknown are not stale; more than the stale window
	 * since the last note is no recent note either; a known end within the ending window (a negative count too, for
	 * an end already passed) is ending soon; anything else is on track.
	 *
	 * @param bool     $is_past        Whether mentoring has finished.
	 * @param int      $notes          How many notes the student has.
	 * @param int|null $last_note_days Days since the newest note, or null when no note's date can be read.
	 * @param int|null $days_left      Days until the end date, or null when there is none.
	 * @return string `call`, `ending` or `ok`.
	 */
	public static function triage_group( bool $is_past, int $notes, ?int $last_note_days, ?int $days_left ): string {
		if ( $is_past ) {
			return 'ok';
		}

		if ( 0 === $notes ) {
			return 'call';
		}

		if ( null !== $last_note_days && $last_note_days > self::stale_note_days() ) {
			return 'call';
		}

		if ( null !== $days_left && $days_left <= self::ending_soon_days() ) {
			return 'ending';
		}

		return 'ok';
	}

	/**
	 * The four facts the rule reads for one student, and its answer: the script's own sums, worked out here.
	 *
	 * The newest note's age is whole days from that note to midnight UTC of the site's today, rounded as the script
	 * rounds and never negative; the days left are whole days from midnight UTC of today to the end date, negative
	 * once it has passed. Where PHP's and the script's rounding differ is a half day, and only the age can be half
	 * a day and negative, which the clamp makes the same.
	 *
	 * @param array  $mentee One row of the mentor's list.
	 * @param string $today  The site's today, `Y-m-d`.
	 * @return array{notes:int,lastNoteDays:?int,daysLeft:?int,group:string}
	 */
	public static function triage_facts( array $mentee, string $today ): array {
		$record = isset( $mentee['record_id'] ) ? (string) $mentee['record_id'] : '';
		// One read of the notes gives both their count and the newest date (count_notes() counts this same list).
		$list   = '' !== $record ? (array) WPCPM_Mentor_Notes::get_notes( $record, WPCPM_Mentor_Notes::AUDIENCE_MENTOR ) : array();
		$notes  = count( $list );
		$origin = strtotime( $today . ' 00:00:00 UTC' );
		$last   = null;

		if ( $notes > 0 && false !== $origin ) {
			$newest = self::newest_note_time( $list );

			if ( null !== $newest ) {
				$last = max( 0, (int) round( ( $origin - $newest ) / DAY_IN_SECONDS ) );
			}
		}

		$end  = isset( $mentee['end'] ) ? (string) $mentee['end'] : '';
		$when = '' !== $end ? strtotime( $end ) : false;
		$left = null;

		if ( $when && false !== $origin ) {
			$left = (int) round( ( strtotime( gmdate( 'Y-m-d', $when ) . ' 00:00:00 UTC' ) - $origin ) / DAY_IN_SECONDS );
		}

		return array(
			'notes'        => $notes,
			'lastNoteDays' => $last,
			'daysLeft'     => $left,
			'group'        => self::triage_group( ! empty( $mentee['is_past'] ), $notes, $last, $left ),
		);
	}

	/**
	 * When a student's newest note was written.
	 *
	 * @param object[] $notes The student's notes, as WPCPM_Mentor_Notes::get_notes() lists them.
	 * @return int|null A Unix timestamp, or null when no note carries a date that can be read.
	 */
	private static function newest_note_time( array $notes ): ?int {
		$newest = null;

		foreach ( $notes as $note ) {
			$date = (string) $note->post_date_gmt;
			$time = '' !== $date ? strtotime( $date . ' UTC' ) : false;

			if ( false === $time || $time <= 0 ) {
				continue;
			}

			if ( null === $newest || $time > $newest ) {
				$newest = (int) $time;
			}
		}

		return $newest;
	}

	/**
	 * The searchable text for one student.
	 *
	 * Lowercased once here so the script can compare without doing it per keystroke.
	 *
	 * @param array  $mentee      Student row.
	 * @param string $institution Resolved institution name.
	 * @param string $team        Resolved team name.
	 * @return string
	 */
	private static function search_haystack( array $mentee, $institution, $team ) {
		$parts = array(
			isset( $mentee['name'] ) ? $mentee['name'] : '',
			$institution,
			$team,
			isset( $mentee['status'] ) ? $mentee['status'] : '',
			isset( $mentee['username'] ) ? $mentee['username'] : '',
			isset( $mentee['email'] ) ? $mentee['email'] : '',
			isset( $mentee['slack'] ) ? $mentee['slack'] : '',
			isset( $mentee['tutor'] ) ? $mentee['tutor'] : '',
		);

		// `strlen` as the filter, not the default: a student whose only searchable value is "0"
		// is a real row, and the default callback would drop it.
		$parts = array_filter( array_map( 'trim', array_map( 'strval', $parts ) ), 'strlen' );

		// Names in this program are not all ASCII, so a byte-wise lowercase would miss matches.
		return function_exists( 'mb_strtolower' )
			? mb_strtolower( implode( ' ', $parts ) )
			: strtolower( implode( ' ', $parts ) );
	}

	/**
	 * Load the stylesheet in the editor so the server-rendered preview matches
	 * the front end.
	 */
	public static function enqueue_editor_style() {
		self::register_assets();
		wp_enqueue_style( self::STYLE );
	}

	/**
	 * Block render callback.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function render_block( $attributes ) {
		return self::render( is_array( $attributes ) ? $attributes : array() );
	}

	/**
	 * The view the address asks for, with old student and calendar links inferred when no view is named.
	 * The Institution's twin is WPCPM_Institutions_Dashboard::asked_view(). Never gated.
	 *
	 * @return string A view key, or the Overview for an unknown explicit view.
	 */
	public static function asked_view(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view state.
		if ( isset( $_GET[ self::VIEW_ARG ] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- As above.
			$asked = is_scalar( $_GET[ self::VIEW_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::VIEW_ARG ] ) ) : '';

			return array_key_exists( $asked, self::VIEW_CARDS ) ? $asked : self::VIEW_OVERVIEW;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- As above.
		if ( ! empty( $_GET['wpcpm_student'] ) ) {
			return self::VIEW_STUDENTS;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- As above.
		if ( isset( $_GET[ WPCPM_Call_Calendar::ARG_MONTH ] ) || isset( $_GET[ WPCPM_Call_Calendar::ARG_DAY ] ) ) {
			return self::VIEW_CALLS;
		}

		return self::VIEW_OVERVIEW;
	}

	/**
	 * A view's address, keeping the mentor an Administrator selected. The Institution's twin is
	 * WPCPM_Institutions_Dashboard::view_url(). Callers escape the address when printing it.
	 *
	 * @param string $view      A view key.
	 * @param int    $mentor_id The selected mentor, or 0 for the reader's own card.
	 * @param array  $args      Extra query arguments, unencoded; empty and non-scalar values are omitted.
	 * @return string The address, or '' while the page has none.
	 */
	public static function view_url( string $view = self::VIEW_OVERVIEW, int $mentor_id = 0, array $args = array() ): string {
		$url = self::page_url();

		if ( '' === $url ) {
			return '';
		}

		$query = array();

		if ( array_key_exists( $view, self::VIEW_CARDS ) ) {
			$query[ self::VIEW_ARG ] = $view;
		}

		foreach ( $args as $name => $value ) {
			// The view is the first argument's to name; an argument of the same name never replaces it.
			if ( self::VIEW_ARG !== (string) $name && is_scalar( $value ) && '' !== (string) $value ) {
				$query[ rawurlencode( (string) $name ) ] = rawurlencode( (string) $value );
			}
		}

		if ( $mentor_id > 0 ) {
			$query[ self::MENTOR_ARG ] = $mentor_id;
		}

		return array() === $query ? $url : (string) add_query_arg( $query, $url );
	}

	/**
	 * The view that holds a card. The Institution's twin is WPCPM_Institutions_Dashboard::view_of().
	 *
	 * @param string $card The card's anchor without `wpcpm-`.
	 * @return string A view key, or the Overview for an unknown card.
	 */
	public static function view_of( string $card ): string {
		foreach ( self::VIEW_CARDS as $view => $cards ) {
			if ( in_array( $card, $cards, true ) ) {
				return $view;
			}
		}

		return self::VIEW_OVERVIEW;
	}

	/**
	 * A card's address on the view that holds it. The Institution's twin is
	 * WPCPM_Institutions_Dashboard::card_url(). Callers escape the address when printing it.
	 *
	 * @param string $card      The card's anchor without `wpcpm-`.
	 * @param int    $mentor_id The selected mentor, or 0 for the reader's own card.
	 * @param string $item      An anchor inside the card, or '' for the card's own anchor.
	 * @param array  $args      Extra query arguments, unencoded.
	 * @return string The address, or '' while the page has none.
	 */
	public static function view_card_url( string $card, int $mentor_id = 0, string $item = '', array $args = array() ): string {
		$url = self::view_url( self::view_of( $card ), $mentor_id, $args );

		$item = (string) preg_replace( '/[^A-Za-z0-9_\-]/', '', $item );

		return '' === $url ? '' : $url . '#' . ( '' !== $item ? $item : 'wpcpm-' . sanitize_key( $card ) );
	}

	/**
	 * The mentor an Administrator's address selects, checked by the page's existing gate.
	 * The Institution's twin is WPCPM_Institutions_Dashboard::requested_record().
	 *
	 * @return int The mentor's account ID, or 0 for no permitted selection.
	 */
	public static function requested_mentor(): int {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			return 0;
		}

		$requested = WPCPM_Request::id( self::MENTOR_ARG );

		if ( $requested ) {
			$candidate = get_user_by( 'id', $requested );

			if ( $candidate instanceof WP_User && self::mentor_gate( 'M8', $candidate ) ) {
				return $requested;
			}
		}

		return 0;
	}

	/**
	 * Keep a mentor selection only for an Administrator reading somebody else's card.
	 * The Institution's twin is the selection kept by WPCPM_Institutions_Dashboard::frame_args().
	 *
	 * @param int $mentor_id The card's mentor.
	 * @return int The mentor ID to keep in an address, or 0 for the reader's own card.
	 */
	public static function managed_mentor( int $mentor_id ): int {
		return current_user_can( WPCPM_Roles::CAP_MANAGE ) && get_current_user_id() !== $mentor_id ? $mentor_id : 0;
	}

	/**
	 * What keeps the mentor an Administrator is looking at in the address of a page of its own that draws in this page's
	 * frame: the Mentor guide and the program's updates. The Student Report Card's twin is its `keeper()`.
	 *
	 * @param int $who Mentor ID for somebody else's card, or 0.
	 * @return callable An address => the same with the mentor. Not escaped.
	 */
	private static function keeper( int $who ): callable {
		return static function ( string $url ) use ( $who ): string {
			return $who > 0 ? (string) add_query_arg( self::MENTOR_ARG, $who, $url ) : $url;
		};
	}

	/**
	 * The reader's views in menu order, memoized for the mentor and viewer until forget().
	 * The Institution's twin is WPCPM_Institutions_Dashboard::views_for().
	 *
	 * @param WP_User $mentor     The mentor whose card is open.
	 * @param WP_User $viewer     The person reading it.
	 * @param bool    $can_manage Whether the viewer may manage the program.
	 * @return string[] The view keys.
	 */
	public static function views_for( WP_User $mentor, WP_User $viewer, bool $can_manage ): array {
		$key = (int) $mentor->ID . '|' . (int) $viewer->ID . '|' . ( $can_manage ? '1' : '0' );

		if ( ! isset( self::$memo[ $key ] ) ) {
			$views = array( self::VIEW_OVERVIEW, self::VIEW_STUDENTS, self::VIEW_CALLS, self::VIEW_AVAILABILITY );

			if ( (int) $mentor->ID === (int) $viewer->ID && class_exists( 'WPCPM_Sponsor_Event_List' ) && WPCPM_Sponsor_Event_List::shows( $viewer ) ) {
				$views[] = self::VIEW_EVENTS;
			}

			// Tools and resources, at the address the sponsors' tools had, is everybody's, whether offers are open or not.
			$views[] = self::VIEW_TOOLS;

			self::$memo[ $key ] = $views;
		}

		return self::$memo[ $key ];
	}

	/**
	 * Open the requested view when the reader may see it, otherwise the Overview.
	 * The Institution's twin is WPCPM_Institutions_Dashboard::view().
	 *
	 * @param WP_User $mentor     The mentor whose card is open.
	 * @param WP_User $viewer     The person reading it.
	 * @param bool    $can_manage Whether the viewer may manage the program.
	 * @return string A view key.
	 */
	public static function view( WP_User $mentor, WP_User $viewer, bool $can_manage ): string {
		$asked = self::asked_view();

		return in_array( $asked, self::views_for( $mentor, $viewer, $can_manage ), true ) ? $asked : self::VIEW_OVERVIEW;
	}

	/**
	 * Clear the views memo between suite scenes. The Institution's twin is WPCPM_Institutions_Dashboard::forget().
	 */
	public static function forget(): void {
		self::$memo       = array();
		self::$waits_memo = array();
	}

	/**
	 * What waits for the reader on a mentor's card, and what is good to know: the Overview's rows, and through
	 * `waiting_by_view()` the menu's counts. Current students only; the Institution's twin is
	 * WPCPM_Institutions_Dashboard::waiting_items().
	 *
	 * Waiting for you, in this order: each student whose question waits for an answer, each student who needs a
	 * call, each quiet student (left out right after a press that named them), and availability not published
	 * while the mentor has current students or has had none yet. On the mentor's own card every one of those waits. On anybody else's card a row waits only when it holds a button
	 * the reader may press (the quiet student's); the others are with the mentor and count nowhere.
	 *
	 * Good to know, none of it waiting: the calls and the group sessions of the next 7 days, then each student
	 * whose internship ends soon.
	 *
	 * @param WP_User $mentor     The mentor whose card is open.
	 * @param WP_User $viewer     The person reading it: the current user, whose permissions the quiet row's
	 *                            button is read with (WPCPM_Student_Flags::may_say_talked() reads the current user).
	 * @param bool    $can_manage Whether the viewer may manage the program.
	 * @param int     $now        Unix time; 0 for the current time.
	 * @return array[] Each `key`, `href`, `card`, `item`, `args`, `title`, `why`, `action`, `kind` (a
	 *                 `WPCPM_Report_Card_Frame::KIND_` constant), `tag`, `count` and `markup` (a finished control,
	 *                 escaped, or '').
	 */
	public static function waiting_items( WP_User $mentor, WP_User $viewer, bool $can_manage, int $now = 0 ): array {
		$now     = $now > 0 ? $now : time();
		$today   = (string) wp_date( 'Y-m-d', $now );
		$own     = (int) $mentor->ID === (int) $viewer->ID;
		$who     = self::managed_mentor( (int) $mentor->ID );
		$waits   = __( 'Pending', 'wpcredits-program-manager' );
		$aside   = __( 'With the mentor', 'wpcredits-program-manager' );
		$flags   = class_exists( 'WPCPM_Student_Flags' );
		$said    = $flags ? WPCPM_Student_Flags::said() : null;
		$listed  = self::get_mentees( (int) $mentor->ID );
		$mentees = array();

		foreach ( $listed as $mentee ) {
			if ( is_array( $mentee ) && empty( $mentee['is_past'] ) ) {
				$mentees[] = $mentee;
			}
		}

		// One row; `$waits_for_reader` says whether the reader can finish it, which the caller works out.
		$row  = static function ( string $key, string $card, string $item, array $args, string $title, string $why, string $action, bool $waits_for_reader, string $tag, string $markup = '' ) use ( $who ): array {
			return array(
				'key'    => $key,
				'href'   => self::view_card_url( $card, $who, $item, $args ),
				'card'   => $card,
				'item'   => $item,
				'args'   => $args,
				'title'  => $title,
				'why'    => $why,
				'action' => $action,
				'kind'   => $waits_for_reader ? WPCPM_Report_Card_Frame::KIND_WAITS : WPCPM_Report_Card_Frame::KIND_NEUTRAL,
				'tag'    => $tag,
				'count'  => $waits_for_reader ? 1 : 0,
				'markup' => $markup,
			);
		};
		$name = static function ( array $mentee ): string {
			return ! empty( $mentee['name'] ) ? (string) $mentee['name'] : __( 'Unnamed student', 'wpcredits-program-manager' );
		};

		$items  = array();
		$ending = array();

		foreach ( class_exists( 'WPCPM_Student_Questions' ) ? $mentees : array() as $mentee ) {
			$record = isset( $mentee['record_id'] ) ? (string) $mentee['record_id'] : '';
			$asked  = '' !== $record ? WPCPM_Student_Questions::waiting_count( $record ) : 0;

			if ( $asked < 1 ) {
				continue;
			}

			$items[] = $row(
				'question-' . $record,
				'student',
				WPCPM_Mentor_Notes::anchor( $record ),
				array( 'wpcpm_student' => $record ),
				$name( $mentee ),
				sprintf(
					/* translators: %s: a number of questions a student sent to their mentor. */
					_n( '%s question waits for an answer.', '%s questions wait for an answer.', $asked, 'wpcredits-program-manager' ),
					number_format_i18n( $asked )
				),
				__( 'Open the card', 'wpcredits-program-manager' ),
				$own,
				$own ? $waits : $aside
			);
		}

		foreach ( $mentees as $mentee ) {
			$record = isset( $mentee['record_id'] ) ? (string) $mentee['record_id'] : '';

			if ( '' === $record ) {
				continue;
			}

			$facts  = self::triage_facts( $mentee, $today );
			$anchor = WPCPM_Mentor_Notes::anchor( $record );
			$args   = array( 'wpcpm_student' => $record );

			if ( 'call' === $facts['group'] ) {
				$newest = $facts['notes'] > 0 ? self::newest_note_time( (array) WPCPM_Mentor_Notes::get_notes( $record, WPCPM_Mentor_Notes::AUDIENCE_MENTOR ) ) : null;
				$why    = null !== $newest
					? sprintf(
						/* translators: %s: how long ago, e.g. "40 days". */
						__( 'Last note %s ago.', 'wpcredits-program-manager' ),
						human_time_diff( $newest, $now )
					)
					: __( 'No notes', 'wpcredits-program-manager' );

				$items[] = $row( 'call-' . $record, 'student', $anchor, $args, $name( $mentee ), $why, __( 'Add a note', 'wpcredits-program-manager' ), $own, $own ? $waits : $aside );
			} elseif ( 'ending' === $facts['group'] ) {
				$stamp    = strtotime( (string) $mentee['end'] );
				$ending[] = $row(
					'ending-' . $record,
					'student',
					$anchor,
					$args,
					$name( $mentee ),
					sprintf(
						/* translators: %s: a date. */
						__( 'Ends on %s.', 'wpcredits-program-manager' ),
						date_i18n( (string) get_option( 'date_format' ), (int) $stamp )
					),
					__( 'Open the card', 'wpcredits-program-manager' ),
					false,
					''
				);
			}
		}

		if ( $flags ) {
			$may_all = WPCPM_Student_Flags::may_say_talked_as_mentor( (int) $mentor->ID );

			foreach ( $mentees as $mentee ) {
				$record  = isset( $mentee['record_id'] ) ? (string) $mentee['record_id'] : '';
				$account = '' !== $record ? WPCPM_Students_Sync::user_for_record( $record ) : null;

				if ( ! $account instanceof WP_User ) {
					continue;
				}

				$student_id = (int) $account->ID;
				$quiet      = WPCPM_Student_Flags::notice_row( $student_id, false, $now );

				if ( null === $quiet || ( null !== $said && (int) $said['student'] === $student_id ) ) {
					continue;
				}

				$may    = $own ? $may_all : WPCPM_Student_Flags::may_say_talked( $student_id );
				$markup = $may ? WPCPM_Student_Flags::talked_form( $student_id ) : '';

				$items[] = $row(
					'quiet-' . $record,
					'student',
					WPCPM_Mentor_Notes::anchor( $record ),
					array( 'wpcpm_student' => $record ),
					$name( $mentee ),
					WPCPM_Student_Flags::quiet_line( (int) $quiet['days'] ),
					// With the button the row is finished in place; without it the reader still has a way to the card.
					'' !== $markup ? '' : __( 'Open the card', 'wpcredits-program-manager' ),
					$own || '' !== $markup,
					$own || '' !== $markup ? $waits : $aside,
					$markup
				);
			}
		}

		// A new mentor, with no student yet, is told too. One whose students have all finished is not.
		if ( ( array() !== $mentees || array() === $listed ) && ! WPCPM_Mentor_Availability::is_published( (int) $mentor->ID ) ) {
			$items[] = $row(
				'availability',
				'availability',
				'',
				array(),
				__( 'Your availability is not published', 'wpcredits-program-manager' ),
				html_entity_decode( (string) WPCPM_Mentor_Availability::summary( (int) $mentor->ID ), ENT_QUOTES, 'UTF-8' ),
				__( 'Set your availability', 'wpcredits-program-manager' ),
				$own,
				$own ? $waits : $aside
			);
		}

		$zone   = WPCPM_Mentor_Availability::viewer_timezone( (int) $mentor->ID );
		$until  = $now + 7 * DAY_IN_SECONDS;
		$calls  = array();
		$visits = array();
		$diary  = static function ( array $details ) use ( $now, $until ): bool {
			return $details['start'] >= $now && $details['start'] <= $until;
		};

		foreach ( WPCPM_Mentor_Calls::for_mentor( (int) $mentor->ID, true ) as $call ) {
			$details = WPCPM_Mentor_Calls::details( $call );

			if ( empty( $details['is_group'] ) && $diary( $details ) ) {
				$calls[] = $details;
			}
		}

		foreach ( WPCPM_Group_Sessions::for_mentor( (int) $mentor->ID ) as $session ) {
			$details = WPCPM_Mentor_Calls::details( $session );

			if ( $diary( $details ) ) {
				$visits[] = $details;
			}
		}

		$by_start = static function ( array $a, array $b ): int {
			return $a['start'] <=> $b['start'];
		};

		usort( $calls, $by_start );
		usort( $visits, $by_start );

		$known = array();

		foreach ( $calls as $details ) {
			$known[] = $row(
				'call-' . (int) $details['id'],
				'calls',
				'',
				array(),
				'' !== (string) $details['name'] ? (string) $details['name'] : __( 'Unnamed student', 'wpcredits-program-manager' ),
				WPCPM_Mentor_Calls::format_range( $details['start'], $details['end'], $zone ),
				__( 'See the calls', 'wpcredits-program-manager' ),
				false,
				''
			);
		}

		foreach ( $visits as $details ) {
			$known[] = $row(
				'session-' . (int) $details['id'],
				'calls',
				'',
				array(),
				__( 'Group session', 'wpcredits-program-manager' ),
				WPCPM_Mentor_Calls::format_range( $details['start'], $details['end'], $zone ),
				__( 'See the calls', 'wpcredits-program-manager' ),
				false,
				''
			);
		}

		$news = array();

		if ( $own ) {
			$recent   = static function ( $post, int $approved = 0 ) use ( $now ): bool {
				if ( ! $post instanceof WP_Post ) {
					return false;
				}

				// An event reaches the list when it is approved, so it is new from then; a post's date counts only
				// when it carries no approval time, and an empty date is no date (strtotime() reads it as now).
				if ( $approved > 0 ) {
					$published = $approved;
				} else {
					$date      = trim( (string) $post->post_date_gmt );
					$published = '' === $date ? false : strtotime( $date . ' UTC' );
				}

				return false !== $published && $published <= $now && $published >= $now - 30 * DAY_IN_SECONDS;
			};
			$news_row = static function ( string $key, string $card, string $title, string $why, string $action ): array {
				return array(
					'key'    => $key,
					'card'   => $card,
					'href'   => self::view_card_url( $card ),
					'title'  => $title,
					'why'    => $why,
					'action' => $action,
					'kind'   => WPCPM_Report_Card_Frame::KIND_NEWS,
					'tag'    => __( 'New', 'wpcredits-program-manager' ),
					'count'  => 0,
					'markup' => '',
				);
			};

			if ( class_exists( 'WPCPM_Sponsor_Event_List' ) && WPCPM_Sponsor_Event_List::shows( $viewer ) ) {
				foreach ( WPCPM_Sponsor_Event::open_for( $viewer ) as $event ) {
					$facts = $event instanceof WP_Post ? WPCPM_Sponsor_Event::facts( $event ) : array();
					if ( $recent( $event, (int) ( $facts['decision']['at'] ?? 0 ) ) ) {
						$news[] = $news_row(
							'event-' . (int) $event->ID,
							'sevents',
							/* translators: %s: an event's title. */
							sprintf( __( 'New event: %s', 'wpcredits-program-manager' ), $event->post_title ),
							WPCPM_Mentor_Calls::format_range( $facts['start'], $facts['end'], $zone ),
							__( 'See the events', 'wpcredits-program-manager' )
						);
					}
				}
			}

			if ( class_exists( 'WPCPM_Sponsor_Tools' ) && WPCPM_Sponsor_Tools::enabled( WPCPM_Sponsor_Tools::AUDIENCE_MENTORS ) ) {
				foreach ( WPCPM_Sponsor_Tools::offers_for( WPCPM_Sponsor_Tools::AUDIENCE_MENTORS, $viewer ) as $offer ) {
					if ( $recent( get_post( (int) $offer['id'] ) ) ) {
						$news[] = $news_row(
							'offer-' . (int) $offer['id'],
							'tools',
							/* translators: %s: a tool's name. */
							sprintf( __( 'New offer: %s', 'wpcredits-program-manager' ), $offer['title'] ),
							'',
							__( 'See the offers', 'wpcredits-program-manager' )
						);
					}
				}
			}
		}

		return array_merge( $items, $known, $ending, $news );
	}

	/**
	 * How much waits in each view, for the menu's counts: the sum of `count` of the rows that wait, by the view
	 * that holds their card, and `overview` the sum of all. Memoized for the mentor and viewer until forget().
	 *
	 * @param WP_User $mentor     The mentor whose card is open.
	 * @param WP_User $viewer     The person reading it.
	 * @param bool    $can_manage Whether the viewer may manage the program.
	 * @return array<string, int> View key to count, with `overview` last.
	 */
	public static function waiting_by_view( WP_User $mentor, WP_User $viewer, bool $can_manage ): array {
		$key = (int) $mentor->ID . '|' . (int) $viewer->ID . '|' . ( $can_manage ? '1' : '0' );

		if ( ! isset( self::$waits_memo[ $key ] ) ) {
			$counts = array();
			$all    = 0;

			foreach ( self::waiting_items( $mentor, $viewer, $can_manage ) as $item ) {
				if ( WPCPM_Report_Card_Frame::KIND_WAITS !== $item['kind'] ) {
					continue;
				}

				$view            = self::view_of( (string) $item['card'] );
				$counts[ $view ] = ( isset( $counts[ $view ] ) ? $counts[ $view ] : 0 ) + (int) $item['count'];
				$all            += (int) $item['count'];
			}

			$counts['overview']       = $all;
			self::$waits_memo[ $key ] = $counts;
		}

		return self::$waits_memo[ $key ];
	}

	/**
	 * The page title, written once. The Institution's twin is `WPCPM_Institutions_Dashboard::title()`.
	 *
	 * @return string
	 */
	public static function title(): string {
		return __( 'Mentor Report Card', 'wpcredits-program-manager' );
	}

	/**
	 * Render the dashboard: the frame, the menu and one view of the mentor's card.
	 *
	 * @param array $atts Shortcode or block attributes.
	 * @return string
	 */
	public static function render( $atts = array() ) {
		$atts = shortcode_atts(
			array(
				'title' => '',
			),
			is_array( $atts ) ? $atts : array(),
			self::SHORTCODE
		);

		wp_enqueue_style( self::STYLE );
		wp_enqueue_script( self::SCRIPT );

		// A note's Delete asks through forms.js, so the page loads it itself and does not rely on the calendar for it.
		if ( ! wp_script_is( 'wpcpm-forms', 'registered' ) ) {
			wp_register_script( 'wpcpm-forms', WPCPM_PLUGIN_URL . 'assets/js/forms.js', array(), WPCPM_VERSION, true );
		}

		wp_enqueue_script( 'wpcpm-forms' );

		// Where the report bodies come from, and the one message the script has to say for
		// itself. Localized here rather than printed in the markup so the strings stay
		// translatable and the endpoint is built by WordPress.
		wp_localize_script(
			self::SCRIPT,
			'wpcpmDashboard',
			array(
				'reportEndpoint' => esc_url_raw( rest_url( 'wpcpm/v1/report/' ) ),
				'nonce'          => wp_create_nonce( 'wp_rest' ),
				'strings'        => array(
					'failed' => __( 'That report could not be loaded just now. Close this and open it again to retry.', 'wpcredits-program-manager' ),
				),
			)
		);

		if ( ! is_user_logged_in() ) {
			return self::notice(
				__( 'Log in to see the students assigned to you.', 'wpcredits-program-manager' ),
				wp_login_url( self::current_url() ),
				__( 'Log in', 'wpcredits-program-manager' )
			);
		}

		$viewer     = wp_get_current_user();
		$can_manage = current_user_can( WPCPM_Roles::CAP_MANAGE );
		$choosing   = self::choosing( $viewer, $can_manage );
		$mentor     = $choosing ? null : self::resolve_mentor( $viewer, $can_manage );

		if ( ! $choosing && ! $mentor instanceof WP_User ) {
			$message = ! $can_manage && self::is_former_mentor( $viewer ) ? self::not_active_line() : WPCPM_Dashboards::nothing_to_show( 'mentors', $can_manage );

			return self::notice( $message, '', '', false );
		}

		$owned = WPCPM_Dashboard_Frame::owns_page( self::FRAME_PAGE );

		// The Report Cards enter their surface of the shared parts, which WPCPM_UI::LIVE turns on.
		WPCPM_UI::enter( 'report-cards' );

		try {
			ob_start();

			if ( $choosing ) {
				$view = self::VIEW_OVERVIEW;

				WPCPM_Dashboard_Frame::open( self::menu_args( $view ) );
			} else {
				$view = self::view( $mentor, $viewer, $can_manage );

				WPCPM_Dashboard_Frame::open( self::menu_args( $view, $mentor ) );
			}

			printf( '<div class="wpcpm-dashboard wpcpm-mentor wpcpm-mentor--%1$s%2$s">', esc_attr( $view ), esc_attr( WPCPM_UI::root_class() ) );

			// The reader's own language, never the mentor's being looked at: in the frame's bar, or in the theme's header.
			// With neither it stands at the top of the page; never twice.
			if ( ! $owned && ! $choosing ) {
				WPCPM_Language::picker( $viewer );
			}

			// Where a mentor actually is, which is the only place a prompt to protect the account
			// will be seen: the plugin's own controls live on the wp-admin profile screen, and
			// mentors are routed away from wp-admin the moment they sign in. The reader's own
			// account, never the one being looked at: an administrator inspecting a mentor's list is
			// being told about their own sign-in, not about somebody else's.
			WPCPM_Two_Factor::prompt( $viewer );

			if ( ! empty( $atts['title'] ) ) {
				echo '<h2 class="wpcpm-dashboard__title">' . esc_html( $atts['title'] ) . '</h2>';
			}

			if ( $choosing ) {
				ob_start();
				self::render_mentor_switcher( null, self::asked_view() );
				$switcher = (string) ob_get_clean();

				$choice = WPCPM_Report_Card_Frame::choice(
					self::FRAME_PAGE,
					self::title(),
					__( 'Choose a mentor', 'wpcredits-program-manager' ),
					__( 'Pick the mentor whose page you want to see. Only Administrators see this.', 'wpcredits-program-manager' ),
					$switcher
				);

				echo $choice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by the frame, which escapes what it interpolates; the switcher escapes its own.
			} else {
				$viewing = $can_manage ? self::prepare_mentor_viewing( $mentor, $view ) : '';

				// On every view: it opens the card a link lands on, and the closed row that holds an answer the browser refuses.
				if ( class_exists( 'WPCPM_Dashboard_Card' ) ) {
					WPCPM_Dashboard_Card::enqueue_opener();
				}

				if ( self::VIEW_OVERVIEW === $view ) {
					self::render_overview( $mentor, $viewer, $can_manage, $viewing );
				} else {
					self::render_view( $view, $mentor, $viewer, $can_manage, self::get_mentees( $mentor->ID ), $viewing );
				}
			}

			echo '</div>';

			WPCPM_Dashboard_Frame::close();
		} finally {
			WPCPM_UI::leave();
		}

		return (string) ob_get_clean();
	}

	/**
	 * Whether the reader is asked to choose a mentor rather than drawn one: the page's decision and the menu's
	 * (`menu_args()`), so the two never differ. An Administrator whose address names no mentor, who is not a mentor
	 * themselves, and who may open more than one. Whether the Administrator is a mentor is what `resolve_mentor()`
	 * already answers (their own page comes first, by the gate it asks), so the page asks that and the gate is asked
	 * in one place. The Institution's twin is `WPCPM_Institutions_Dashboard::choosing()`.
	 *
	 * @param WP_User $viewer     The person looking.
	 * @param bool    $can_manage Whether the viewer can manage the program.
	 * @return bool
	 */
	private static function choosing( WP_User $viewer, bool $can_manage ): bool {
		if ( ! $can_manage || 0 !== self::requested_mentor() || count( self::openable_mentors() ) < 2 ) {
			return false;
		}

		$resolved = self::resolve_mentor( $viewer, $can_manage );

		return ! $resolved instanceof WP_User || (int) $resolved->ID !== (int) $viewer->ID;
	}

	/**
	 * The menu for a view of this page, or for a page of its own drawn in this page's frame: the Mentor guide and
	 * the program's updates for mentors. The Institution's twin is `WPCPM_Institutions_Dashboard::menu_args()`.
	 *
	 * @param string       $current A view key, `VIEW_GUIDE` or `VIEW_UPDATES`.
	 * @param WP_User|null $mentor  The mentor whose card is open; null for the one the address names, or the reader.
	 * @return array What `WPCPM_Dashboard_Frame::open()` takes.
	 */
	public static function menu_args( string $current, ?WP_User $mentor = null ): array {
		$viewer     = wp_get_current_user();
		$can_manage = current_user_can( WPCPM_Roles::CAP_MANAGE );

		if ( null === $mentor && ! self::choosing( $viewer, $can_manage ) ) {
			$found  = self::resolve_mentor( $viewer, $can_manage );
			$mentor = $found instanceof WP_User ? $found : null;
		}

		$who    = $mentor instanceof WP_User ? self::managed_mentor( (int) $mentor->ID ) : 0;
		$views  = $mentor instanceof WP_User ? self::views_for( $mentor, $viewer, $can_manage ) : array( self::VIEW_OVERVIEW );
		$counts = $mentor instanceof WP_User ? self::waiting_by_view( $mentor, $viewer, $can_manage ) : array();
		$names  = array(
			self::VIEW_OVERVIEW     => array( __( 'Overview', 'wpcredits-program-manager' ), 'home' ),
			self::VIEW_STUDENTS     => array( __( 'My students', 'wpcredits-program-manager' ), 'users' ),
			self::VIEW_CALLS        => array( __( 'Calls', 'wpcredits-program-manager' ), 'chat' ),
			self::VIEW_AVAILABILITY => array( __( 'Availability', 'wpcredits-program-manager' ), 'timeline' ),
			self::VIEW_EVENTS       => array( __( 'Events', 'wpcredits-program-manager' ), 'calendar' ),
		);
		$items  = array();

		foreach ( $views as $key ) {
			if ( ! isset( $names[ $key ] ) ) {
				continue;
			}

			$n = isset( $counts[ $key ] ) ? (int) $counts[ $key ] : 0;

			$items[] = WPCPM_Dashboard_Frame::item(
				$names[ $key ][0],
				self::view_url( $key, $who ),
				$names[ $key ][1],
				array(
					'current' => $key === $current,
					'badge'   => WPCPM_Report_Card_Frame::badge( $n ),
					'tone'    => 'red',
				)
			);
		}

		// The program's updates for mentors, after the views: the newest one, with the mentor an Administrator is
		// looking at. Only while there is one.
		$newest = class_exists( 'WPCPM_Updates' ) ? WPCPM_Updates::posts( 1, 'mentor' ) : array();

		if ( ! empty( $newest ) ) {
			$items[] = WPCPM_Dashboard_Frame::item( __( 'Program updates', 'wpcredits-program-manager' ), self::keeper( $who )( (string) get_permalink( $newest[0] ) ), 'inbox', array( 'current' => self::VIEW_UPDATES === $current ) );
		}

		if ( in_array( self::VIEW_TOOLS, $views, true ) ) {
			$items[] = WPCPM_Resources::item( self::view_url( self::VIEW_TOOLS, $who ), self::VIEW_TOOLS === $current );
		}

		$help = WPCPM_Resources::help(
			'mentor',
			array(
				'on_guide' => self::VIEW_GUIDE === $current,
				'keep'     => self::keeper( $who ),
			)
		);

		$pages = array(
			self::VIEW_GUIDE   => self::FRAME_PAGE . '-guide',
			self::VIEW_UPDATES => self::FRAME_PAGE . '-updates',
		);

		return array(
			'page'     => isset( $pages[ $current ] ) ? $pages[ $current ] : self::FRAME_PAGE,
			'label'    => self::title(),
			'groups'   => array(
				array(
					'heading' => '',
					'items'   => $items,
				),
			),
			'help'     => $help,
			// Whose guide the frame's Ask box has a question answered from first.
			'audience' => 'mentor',
		);
	}

	/**
	 * Days ahead counted by the Overview's "internship ends within 30 days" figure: a constant of its own, separate
	 * from the triage ending-soon window.
	 */
	private const OVERVIEW_ENDING_DAYS = 30;

	/**
	 * The Overview: the head with the mentor's face photo and lede, the four figures, then what waits for the reader
	 * and what is good to know.
	 *
	 * @param WP_User $mentor     The mentor whose card is open.
	 * @param WP_User $viewer     The person reading it.
	 * @param bool    $can_manage Whether the viewer may manage the program.
	 * @param string  $viewing    The Administrator's compact Viewing as mentor control for the head's first row, or ''.
	 */
	private static function render_overview( WP_User $mentor, WP_User $viewer, bool $can_manage, string $viewing = '' ): void {
		$now     = time();
		$today   = (string) wp_date( 'Y-m-d', $now );
		$photo   = WPCPM_Report_Card_Frame::face(
			(string) $mentor->display_name,
			self::avatar_url( self::mentor_username( $mentor ), $mentor->user_email, 192 ),
			96
		);
		$who     = self::managed_mentor( (int) $mentor->ID );
		$own     = (int) $mentor->ID === (int) $viewer->ID;
		$current = array();

		foreach ( self::get_mentees( (int) $mentor->ID ) as $mentee ) {
			if ( is_array( $mentee ) && empty( $mentee['is_past'] ) ) {
				$current[] = $mentee;
			}
		}

		$summary = self::overview_student_counts( $current, $today );
		$count   = $summary['total'];
		$lede    = self::overview_lede( $mentor, $viewer, $own, $count, $summary['need_call'], $now );
		$frozen  = class_exists( 'WPCPM_People_Freeze' ) ? WPCPM_People_Freeze::card_line( $viewer ) : '';
		$facts   = '' !== $frozen ? array( $frozen ) : array();
		$actions = array();

		if ( $count > 0 ) {
			// One current student: straight to their card; more: to the list.
			$record = 1 === $count && isset( $current[0]['record_id'] ) ? (string) $current[0]['record_id'] : '';
			$href   = '' !== $record
				? self::view_card_url( 'student', $who, WPCPM_Mentor_Notes::anchor( $record ), array( 'wpcpm_student' => $record ) )
				: self::view_url( self::VIEW_STUDENTS, $who );

			// No button while the page has no address: an empty href would print a submit button that goes nowhere.
			if ( '' !== $href ) {
				$actions[] = WPCPM_UI::button(
					array(
						'kind'  => 'primary',
						'href'  => $href,
						'label' => __( 'Add a note', 'wpcredits-program-manager' ),
						'side'  => 'front',
					)
				);
			}
		}

		$head = WPCPM_Report_Card_Frame::head(
			array(
				'frame_page' => self::FRAME_PAGE,
				'page_title' => self::title(),
				'title_html' => WPCPM_UI::breakable( (string) $mentor->display_name ),
				'photo'      => $photo,
				'lede'       => $lede,
				'facts'      => $facts,
				'actions'    => $actions,
				'viewing'    => $viewing,
			)
		);

		echo $head; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by the frame, which escapes what it interpolates.

		$band_data = self::overview_figures( $mentor, $own, $summary, $now );
		$band      = WPCPM_Report_Card_Frame::figures(
			$band_data['figures'],
			__( 'Students by what they need', 'wpcredits-program-manager' ),
			$band_data['source']
		);

		echo $band; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by the frame, which escapes what it interpolates.

		// A press of "We've already talked" is told first under Waiting for you, as the student's own card told it.
		$said   = class_exists( 'WPCPM_Student_Flags' ) ? WPCPM_Student_Flags::said_line( false ) : '';
		$items  = self::waiting_items( $mentor, $viewer, $can_manage );
		$groups = WPCPM_Report_Card_Frame::groups(
			self::FRAME_PAGE,
			$items,
			array(
				'waiting' => $said,
				'known'   => WPCPM_Report_Card_Frame::times_line( $items, (int) $mentor->ID, $own ? 'own' : 'mentor' ),
			)
		);

		echo $groups; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by the frame, which escapes what it interpolates.

		if ( class_exists( 'WPCPM_Mentor_Hours_Card' ) ) {
			echo WPCPM_Mentor_Hours_Card::render( $mentor, $viewer ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Mentor_Hours_Card::render().
		}

		// An old link names only an anchor on the bare page, which is now this view: the map sends it on.
		$views = self::views_for( $mentor, $viewer, $can_manage );

		if ( class_exists( 'WPCPM_Institutions_Dashboard' ) ) {
			echo WPCPM_Institutions_Dashboard::anchor_views_script( $views, '', self::anchor_views( $views, $who, $mentor ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON encoded with JSON_HEX_TAG and JSON_HEX_AMP by anchor_views_script().
		}
	}

	/**
	 * Where an old anchor-only link goes on the Mentor Report Card: every card of `VIEW_CARDS` whose view the
	 * reader may open, plus each of the mentor's students (`wpcpm-student-<record>`) to My students with the
	 * student named, keeping the mentor an Administrator is looking at.
	 *
	 * @param string[] $views   The reader's views, `views_for()`.
	 * @param int      $managed The mentor an Administrator is looking at, or 0 for the reader's own card.
	 * @param WP_User  $mentor  The mentor whose card is open.
	 * @return array<string, string> Anchor to view address, unescaped, in `VIEW_CARDS` order.
	 */
	private static function anchor_views( array $views, int $managed, WP_User $mentor ): array {
		$map = array();

		foreach ( self::VIEW_CARDS as $view => $cards ) {
			if ( ! in_array( $view, $views, true ) ) {
				continue;
			}

			$url = self::view_url( $view, $managed );

			if ( '' === $url ) {
				continue;
			}

			foreach ( $cards as $card ) {
				$map[ 'wpcpm-' . $card ] = $url;
			}

			if ( self::VIEW_STUDENTS === $view ) {
				foreach ( self::get_mentees( (int) $mentor->ID ) as $mentee ) {
					if ( ! is_array( $mentee ) ) {
						continue;
					}

					$record = isset( $mentee['record_id'] ) ? (string) $mentee['record_id'] : '';

					if ( '' === $record ) {
						continue;
					}

					$student_url = self::view_url( self::VIEW_STUDENTS, $managed, array( 'wpcpm_student' => $record ) );

					if ( '' !== $student_url ) {
						$map[ WPCPM_Mentor_Notes::anchor( $record ) ] = $student_url;
					}
				}
			}
		}

		return $map;
	}

	/**
	 * Counts and ending-soon students drawn from the mentor's current student list for the Overview head and figures.
	 *
	 * @param array[] $current Current student rows.
	 * @param string  $today   Site's today, `Y-m-d`.
	 * @return array{total:int,need_call:int,on_track:int,pending:int,ending:array<int,array{name:string,stamp:int}>}
	 */
	private static function overview_student_counts( array $current, string $today ): array {
		$need_call = 0;
		$on_track  = 0;
		$pending   = 0;
		$ending    = array();
		$origin    = strtotime( $today . ' 00:00:00 UTC' );

		foreach ( $current as $mentee ) {
			$status     = isset( $mentee['status'] ) ? trim( (string) $mentee['status'] ) : '';
			$is_pending = WPCPM_Program::STATUS_PENDING === $status;
			$facts      = self::triage_facts( $mentee, $today );

			if ( 'call' === $facts['group'] ) {
				++$need_call;
			}

			if ( $is_pending ) {
				++$pending;
			} elseif ( 'ok' === $facts['group'] ) {
				++$on_track;
			}

			$end   = isset( $mentee['end'] ) ? trim( (string) $mentee['end'] ) : '';
			$stamp = '' !== $end ? strtotime( $end ) : false;

			if ( false !== $stamp && false !== $origin ) {
				$left = (int) round( ( strtotime( gmdate( 'Y-m-d', $stamp ) . ' 00:00:00 UTC' ) - $origin ) / DAY_IN_SECONDS );

				if ( $left >= 0 && $left <= self::OVERVIEW_ENDING_DAYS ) {
					$ending[] = array(
						'name'  => isset( $mentee['name'] ) ? trim( (string) $mentee['name'] ) : '',
						'stamp' => (int) $stamp,
					);
				}
			}
		}

		usort(
			$ending,
			static function ( array $a, array $b ): int {
				$by_date = $a['stamp'] <=> $b['stamp'];

				return 0 !== $by_date ? $by_date : strcasecmp( $a['name'], $b['name'] );
			}
		);

		return array(
			'total'     => count( $current ),
			'need_call' => $need_call,
			'on_track'  => $on_track,
			'pending'   => $pending,
			'ending'    => $ending,
		);
	}

	/**
	 * The Overview head's lede sentence: how many current students have no recent note, in the rule's own words, since a
	 * student with a call booked can be one of them; then the earliest upcoming call or group session when one is booked.
	 *
	 * @param WP_User $mentor    The mentor whose card is open.
	 * @param WP_User $viewer    The person reading it.
	 * @param bool    $own       Whether the reader is the mentor.
	 * @param int     $count     Current students assigned.
	 * @param int     $need_call Current students with no recent note, the rule's group `call`.
	 * @param int     $now       Current Unix timestamp.
	 * @return string
	 */
	private static function overview_lede( WP_User $mentor, WP_User $viewer, bool $own, int $count, int $need_call, int $now ): string {
		$days = self::stale_note_days();

		if ( 0 === $count ) {
			$lead = $own
				? __( 'No students are assigned to you right now.', 'wpcredits-program-manager' )
				: __( 'No students are assigned right now.', 'wpcredits-program-manager' );
		} elseif ( 0 === $need_call ) {
			$lead = $own
				? sprintf(
					/* translators: 1: number of current students assigned to the mentor, 2: number of days. */
					_n( 'Your %1$d student has a note from the last %2$d days.', 'Each of your %1$d students has a note from the last %2$d days.', $count, 'wpcredits-program-manager' ),
					$count,
					$days
				)
				: sprintf(
					/* translators: 1: number of current students assigned to the mentor, 2: number of days. */
					_n( '%1$d student has a note from the last %2$d days.', 'Each of the %1$d students has a note from the last %2$d days.', $count, 'wpcredits-program-manager' ),
					$count,
					$days
				);
		} elseif ( 1 === $count ) {
			$lead = $own
				/* translators: %d: number of days. */
				? sprintf( __( 'Your 1 student has no note in the last %d days.', 'wpcredits-program-manager' ), $days )
				/* translators: %d: number of days. */
				: sprintf( __( '1 student has no note in the last %d days.', 'wpcredits-program-manager' ), $days );
		} else {
			$lead = $own
				? sprintf(
					/* translators: 1: number of students with no note in those days, 2: total current students assigned to the mentor, 3: number of days. */
					_n( '%1$d of your %2$d students has no note in the last %3$d days.', '%1$d of your %2$d students have no note in the last %3$d days.', $need_call, 'wpcredits-program-manager' ),
					$need_call,
					$count,
					$days
				)
				: sprintf(
					/* translators: 1: number of students with no note in those days, 2: total current students assigned to the mentor, 3: number of days. */
					_n( '%1$d of %2$d students has no note in the last %3$d days.', '%1$d of %2$d students have no note in the last %3$d days.', $need_call, 'wpcredits-program-manager' ),
					$need_call,
					$count,
					$days
				);
		}

		$next = self::overview_next_call( $mentor, $now );

		if ( null === $next ) {
			return $lead;
		}

		// The mentor's zone, as the Calls view prints the same call; an Administrator reads the card's times as it does.
		$zone        = WPCPM_Mentor_Availability::viewer_timezone( (int) $mentor->ID );
		$date_format = (string) get_option( 'date_format' );
		$time_format = (string) get_option( 'time_format' );
		$format      = trim( $date_format . ' ' . $time_format );
		$when        = WPCPM_Mentor_Availability::with_zone( (string) wp_date( '' !== $format ? $format : 'M j, Y H:i', $next['start'], $zone ), $zone );

		if ( $next['is_group'] ) {
			$title       = '' !== $next['topic'] ? $next['topic'] : __( 'Group session', 'wpcredits-program-manager' );
			$next_phrase = $own
				? sprintf(
					/* translators: 1: date and time of the group session in the reader's time zone, 2: group session title. */
					__( 'Your next call is on %1$s: %2$s.', 'wpcredits-program-manager' ),
					$when,
					$title
				)
				: sprintf(
					/* translators: 1: date and time of the group session in the reader's time zone, 2: group session title. */
					__( 'The next call is on %1$s: %2$s.', 'wpcredits-program-manager' ),
					$when,
					$title
				);
		} else {
			$student_name = '' !== $next['name'] ? $next['name'] : __( 'Unnamed student', 'wpcredits-program-manager' );
			$next_phrase  = $own
				? sprintf(
					/* translators: 1: date and time of the call in the reader's time zone, 2: student's name. */
					__( 'Your next call is on %1$s, with %2$s.', 'wpcredits-program-manager' ),
					$when,
					$student_name
				)
				: sprintf(
					/* translators: 1: date and time of the call in the reader's time zone, 2: student's name. */
					__( 'The next call is on %1$s, with %2$s.', 'wpcredits-program-manager' ),
					$when,
					$student_name
				);
		}

		return $lead . ' ' . $next_phrase;
	}

	/**
	 * The earliest upcoming one-to-one call or group session for a mentor.
	 *
	 * @param WP_User $mentor The mentor.
	 * @param int     $now    Current Unix timestamp.
	 * @return array{start:int,is_group:bool,name:string,topic:string}|null
	 */
	private static function overview_next_call( WP_User $mentor, int $now ): ?array {
		$earliest = null;

		foreach ( (array) WPCPM_Mentor_Calls::for_mentor( (int) $mentor->ID, true ) as $call ) {
			if ( $call instanceof WP_Post && 'trash' === $call->post_status ) {
				continue;
			}

			$details = WPCPM_Mentor_Calls::details( $call );
			$start   = isset( $details['start'] ) ? (int) $details['start'] : 0;

			if ( $start < $now ) {
				continue;
			}

			if ( null === $earliest || $start < $earliest['start'] ) {
				$raw_topic = isset( $details['topic'] ) ? (string) $details['topic'] : '';
				$earliest  = array(
					'start'    => $start,
					'is_group' => ! empty( $details['is_group'] ),
					'name'     => isset( $details['name'] ) ? trim( (string) $details['name'] ) : '',
					'topic'    => trim( (string) preg_replace( '/\s+/', ' ', $raw_topic ) ),
				);
			}
		}

		return $earliest;
	}

	/**
	 * Booked calls and group sessions of a mentor within the site's current month, each group session counted once.
	 *
	 * @param WP_User $mentor The mentor.
	 * @param int     $now    Current Unix timestamp.
	 * @return array{total:int,one_to_one:int,group:int}
	 */
	private static function overview_calls_this_month( WP_User $mentor, int $now ): array {
		$month      = (string) wp_date( 'Y-m', $now );
		$seen       = array();
		$one_to_one = 0;
		$group      = 0;

		foreach ( (array) WPCPM_Mentor_Calls::for_mentor( (int) $mentor->ID, false ) as $call ) {
			if ( $call instanceof WP_Post && 'trash' === $call->post_status ) {
				continue;
			}

			$details = WPCPM_Mentor_Calls::details( $call );
			$id      = isset( $details['id'] ) ? (int) $details['id'] : 0;

			if ( $id > 0 ) {
				if ( isset( $seen[ $id ] ) ) {
					continue;
				}
				$seen[ $id ] = true;
			}

			$start = isset( $details['start'] ) ? (int) $details['start'] : 0;

			if ( $start <= 0 || (string) wp_date( 'Y-m', $start ) !== $month ) {
				continue;
			}

			if ( ! empty( $details['is_group'] ) ) {
				++$group;
			} else {
				++$one_to_one;
			}
		}

		return array(
			'total'      => $one_to_one + $group,
			'one_to_one' => $one_to_one,
			'group'      => $group,
		);
	}

	/**
	 * The four figures and the source line under the band for the mentor's Overview.
	 *
	 * @param WP_User $mentor  The mentor whose card is open.
	 * @param bool    $own     Whether the reader is the mentor.
	 * @param array   $summary From overview_student_counts().
	 * @param int     $now     Current Unix timestamp.
	 * @return array{figures:array<int,array{value:int,label:string,sub:string}>,source:string}
	 */
	private static function overview_figures( WP_User $mentor, bool $own, array $summary, int $now ): array {
		$count      = (int) $summary['total'];
		$need_call  = (int) $summary['need_call'];
		$stale_days = self::stale_note_days();
		$calls      = self::overview_calls_this_month( $mentor, $now );
		$ending     = (array) $summary['ending'];
		$end_count  = count( $ending );
		$end_sub    = '';
		$date_fmt   = (string) get_option( 'date_format' );

		if ( $end_count > 0 ) {
			$first      = $ending[0];
			$first_name = '' !== $first['name'] ? $first['name'] : __( 'Unnamed student', 'wpcredits-program-manager' );
			$first_date = (string) date_i18n( '' !== $date_fmt ? $date_fmt : 'M j, Y', (int) $first['stamp'] );

			if ( 1 === $end_count ) {
				$end_sub = sprintf(
					/* translators: 1: student's name, 2: internship end date. */
					__( '%1$s, %2$s', 'wpcredits-program-manager' ),
					$first_name,
					$first_date
				);
			} else {
				$end_sub = sprintf(
					/* translators: 1: student's name, 2: internship end date, 3: number of additional students whose internships end within 30 days. */
					__( '%1$s, %2$s, and %3$d more', 'wpcredits-program-manager' ),
					$first_name,
					$first_date,
					$end_count - 1
				);
			}
		}

		$figures = array(
			array(
				'value' => $count,
				'label' => $own
					? _n( 'student assigned to you', 'students assigned to you', $count, 'wpcredits-program-manager' )
					: _n( 'student assigned', 'students assigned', $count, 'wpcredits-program-manager' ),
				'sub'   => sprintf(
					/* translators: 1: number of current students on track, 2: number of current students pending graduation. */
					__( '%1$d on track, %2$d pending graduation', 'wpcredits-program-manager' ),
					(int) $summary['on_track'],
					(int) $summary['pending']
				),
			),
			array(
				'value' => $need_call,
				'label' => _n( 'has no recent note', 'have no recent note', $need_call, 'wpcredits-program-manager' ),
				'sub'   => sprintf(
					/* translators: %d: number of days without a note. */
					_n( 'no note in the last %d day', 'no note in the last %d days', $stale_days, 'wpcredits-program-manager' ),
					$stale_days
				),
			),
			array(
				'value' => $calls['total'],
				'label' => _n( 'call this month', 'calls this month', $calls['total'], 'wpcredits-program-manager' ),
				'sub'   => sprintf(
					/* translators: 1: number of one-to-one calls this month, 2: number of group sessions this month. */
					_n( '%1$d one-to-one, %2$d group session', '%1$d one-to-one, %2$d group sessions', $calls['group'], 'wpcredits-program-manager' ),
					$calls['one_to_one'],
					$calls['group']
				),
			),
			array(
				'value' => $end_count,
				'label' => sprintf(
					/* translators: %d: number of days in the window. */
					_n( 'internship ends within %d days', 'internships end within %d days', $end_count, 'wpcredits-program-manager' ),
					self::OVERVIEW_ENDING_DAYS
				),
				'sub'   => $end_sub,
			),
		);

		$as_of  = (string) wp_date( '' !== $date_fmt ? $date_fmt : 'M j, Y', $now );
		$source = sprintf(
			/* translators: %s: today's date. */
			__( 'As of %s, from the calls booked on this site and the program records.', 'wpcredits-program-manager' ),
			$as_of
		);

		return array(
			'figures' => $figures,
			'source'  => $source,
		);
	}

	/**
	 * One view other than the Overview: its head, then its cards.
	 *
	 * @param string  $view       A view key.
	 * @param WP_User $mentor     The mentor whose card is open.
	 * @param WP_User $viewer     The person reading it.
	 * @param bool    $can_manage Whether the viewer may manage the program.
	 * @param array   $mentees    The mentor's students.
	 * @param string  $viewing    The Administrator's compact Viewing as mentor control for the head's first row, or ''.
	 */
	private static function render_view( string $view, WP_User $mentor, WP_User $viewer, bool $can_manage, array $mentees, string $viewing = '' ): void {
		if ( (int) $viewer->ID !== (int) $mentor->ID ) {
			$hours = __( 'The hours students can pick for a call, and the mentor\'s days away.', 'wpcredits-program-manager' );
		} elseif ( self::VIEW_AVAILABILITY === $view && class_exists( 'WPCPM_Mentor_Places' ) && WPCPM_Mentor_Places::shown( $mentor ) ) {
			$hours = __( 'The hours students can pick for a call, your days away, and how many students you can take.', 'wpcredits-program-manager' );
		} else {
			$hours = __( 'The hours students can pick for a call, and your days away.', 'wpcredits-program-manager' );
		}

		$heads = array(
			self::VIEW_STUDENTS     => array( __( 'My students', 'wpcredits-program-manager' ), __( 'Current and past students, with the notes on each.', 'wpcredits-program-manager' ) ),
			self::VIEW_CALLS        => array( __( 'Calls', 'wpcredits-program-manager' ), __( 'Upcoming calls and group sessions, and the planner for new sessions.', 'wpcredits-program-manager' ) ),
			self::VIEW_AVAILABILITY => array( __( 'Availability', 'wpcredits-program-manager' ), $hours ),
			self::VIEW_EVENTS       => array( __( 'Events', 'wpcredits-program-manager' ), __( 'Events the program\'s sponsors host for mentors.', 'wpcredits-program-manager' ) ),
			self::VIEW_TOOLS        => array( WPCPM_Resources::title(), WPCPM_Resources::lede() ),
		);

		if ( isset( $heads[ $view ] ) ) {
			$head = WPCPM_Report_Card_Frame::head(
				array(
					'frame_page' => self::FRAME_PAGE,
					'page_title' => self::title(),
					'title_html' => esc_html( $heads[ $view ][0] ),
					'lede'       => $heads[ $view ][1],
					'viewing'    => $viewing,
				)
			);

			echo $head; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by the frame, which escapes what it interpolates.
		}

		ob_start();

		switch ( $view ) {
			case self::VIEW_STUDENTS:
				self::render_students( $mentor, $mentees );
				break;

			case self::VIEW_CALLS:
				WPCPM_Call_Calendar::render_mentor_calls( $mentor );
				break;

			case self::VIEW_AVAILABILITY:
				WPCPM_Call_Calendar::render_mentor_availability( $mentor );
				break;

			case self::VIEW_EVENTS:
				if ( class_exists( 'WPCPM_Sponsor_Event_List' ) ) {
					WPCPM_Sponsor_Event_List::render( $mentor, WPCPM_Sponsor_Event_List::BACK_MENTOR );
				}
				break;

			case self::VIEW_TOOLS:
				// The sponsors' offers and the codes are the mentor's own: never drawn on a manager's view (spec 6.5).
				$offers = static function ( string $level ) use ( $viewer, $mentor ): string {
					ob_start();

					if ( class_exists( 'WPCPM_Sponsor_Tools' ) && $viewer->ID === $mentor->ID ) {
						WPCPM_Sponsor_Tools::render( WPCPM_Sponsor_Tools::AUDIENCE_MENTORS, $viewer, $level );
					}

					return (string) ob_get_clean();
				};

				echo WPCPM_Resources::page( 'mentor', $viewer, (int) $viewer->ID === (int) $mentor->ID, self::keeper( self::managed_mentor( (int) $mentor->ID ) ), $offers ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the class, and by the offers' own drawing.
				break;
		}

		$body = (string) ob_get_clean();

		if ( '' === trim( $body ) ) {
			printf( '<p class="wpcpm-overview__quiet">%s</p>', esc_html__( 'Nothing to show here yet.', 'wpcredits-program-manager' ) );

			return;
		}

		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by the cards, which escape what they interpolate.
	}

	/** Whether this roster uses the shared parts. */
	private static function roster_parts(): bool {
		return WPCPM_UI::on() && 'report-cards' === WPCPM_UI::surface();
	}

	/**
	 * Draw or capture the Administrator's Viewing as mentor control for a mentor's card.
	 *
	 * While the Report Cards' surface is off (or another surface is drawing), it prints above the head and returns '';
	 * once `report-cards` is on and active, it returns the control's markup for the head's first row.
	 *
	 * @param WP_User $mentor The mentor whose card is open.
	 * @param string  $view   The view being read.
	 * @return string Markup for the head's first row, or ''.
	 */
	private static function prepare_mentor_viewing( WP_User $mentor, string $view ): string {
		if ( ! self::roster_parts() ) {
			self::render_mentor_switcher( $mentor, $view );

			return '';
		}

		ob_start();
		self::render_mentor_switcher( $mentor, $view );

		return (string) ob_get_clean();
	}

	/**
	 * The My students view: the triage and the search laid over the list, then Currently mentoring and Past students.
	 *
	 * The triage style, script and data load here and nowhere else (the script groups the rendered list, and an
	 * Overview has none).
	 *
	 * @param WP_User $mentor  The mentor whose list this is.
	 * @param array   $mentees The mentor's students.
	 */
	private static function render_students( WP_User $mentor, array $mentees ): void {
		wp_enqueue_style( self::TRIAGE_STYLE );
		// A student's report opens inside their row, and its rules stand in the calendar's sheet.
		wp_enqueue_style( WPCPM_Call_Calendar::STYLE );
		wp_enqueue_script( self::TRIAGE_SCRIPT );
		wp_localize_script( self::TRIAGE_SCRIPT, 'wpcpmTriage', self::triage_data( $mentor->ID ) );

		// Split by the flag the sync sets from the student's Airtable status, not by
		// date: a student can be past their end date and still be mentored, or have
		// graduated early.
		$current = array();
		$past    = array();

		foreach ( $mentees as $mentee ) {
			if ( ! empty( $mentee['is_past'] ) ) {
				$past[] = $mentee;
			} else {
				$current[] = $mentee;
			}
		}

		// Whether the reader may press "We've already talked" on this page's quiet lines: one
		// answer for the page, which lists this mentor's own students, rather than a lookup of each
		// quiet student's mentor (Release B).
		$may_say = class_exists( 'WPCPM_Student_Flags' ) && WPCPM_Student_Flags::may_say_talked_as_mentor( (int) $mentor->ID );

		// Current students.
		echo '<section class="wpcpm-group">';
		printf(
			'<h3 class="wpcpm-group__title">%1$s <span class="wpcpm-group__count">%2$s</span></h3>',
			esc_html__( 'Currently mentoring', 'wpcredits-program-manager' ),
			esc_html( number_format_i18n( count( $current ) ) )
		);

		echo '<p class="wpcpm-roster__lede">' . esc_html(
			get_current_user_id() === (int) $mentor->ID
				? __( 'Grouped by what they need from you, soonest internship end first.', 'wpcredits-program-manager' )
				: __( 'Grouped by what they need, soonest internship end first.', 'wpcredits-program-manager' )
		) . '</p>';

		self::render_mentee_controls( $current );
		// Hidden until scripted: without JavaScript each student still opens on
		// its own, so buttons that could not work should not be offered.
		if ( count( $mentees ) > 1 && self::roster_parts() ) {
			echo '<div class="wpcpm-dashboard__bulk" data-wpcpm-roster-bulk hidden><button type="button" class="wpcpm-button" data-wpcpm-roster-toggle data-expand="' . esc_attr__( 'Expand all', 'wpcredits-program-manager' ) . '" data-collapse="' . esc_attr__( 'Collapse all', 'wpcredits-program-manager' ) . '">' . esc_html__( 'Expand all', 'wpcredits-program-manager' ) . '</button></div>';
		} elseif ( count( $mentees ) > 1 ) {
			printf(
				'<div class="wpcpm-dashboard__bulk" data-wpcpm-bulk hidden><button type="button" class="wpcpm-button" data-wpcpm-expand>%1$s</button> <button type="button" class="wpcpm-button" data-wpcpm-collapse>%2$s</button></div>',
				esc_html__( 'Expand all', 'wpcredits-program-manager' ),
				esc_html__( 'Collapse all', 'wpcredits-program-manager' )
			);
		}

		if ( empty( $current ) ) {
			$empty = get_current_user_id() !== (int) $mentor->ID
				? __( 'No students are assigned to this mentor at the moment.', 'wpcredits-program-manager' )
				: ( empty( $mentees )
					? __( 'No students are assigned to you right now. This page updates automatically when the program data changes.', 'wpcredits-program-manager' )
					: __( 'No students are assigned to you at the moment.', 'wpcredits-program-manager' ) );
			echo '<p class="wpcpm-dashboard__empty">' . esc_html( $empty ) . '</p>';
		} else {
			self::render_mentee_list( $current, $mentor->ID, $may_say );
		}
		echo '</section>';

		// Finished students, behind their own disclosure: useful to keep, but not
		// what a mentor came to the page for.
		if ( ! empty( $past ) ) {
			$open = self::group_contains_focus( $past );

			echo '<section class="wpcpm-group wpcpm-group--past">';
			if ( self::roster_parts() ) {
				$title = '<span class="wpcpm-group__title">' . esc_html__( 'Past students', 'wpcredits-program-manager' ) . ' <span class="wpcpm-group__count">' . esc_html( number_format_i18n( count( $past ) ) ) . '</span></span>';
				$fold  = WPCPM_UI::inner_open(
					array(
						'title_html' => $title,
						'open'       => $open,
					)
				);
				echo str_replace( '<details class="', '<details class="wpcpm-group__disclosure ', $fold ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The shared fold receives escaped markup.
			} else {
				printf(
					'<details class="wpcpm-group__disclosure"%s>',
					$open ? ' open' : ''
				);
				printf(
					'<summary class="wpcpm-group__summary"><h3 class="wpcpm-group__title">%1$s <span class="wpcpm-group__count">%2$s</span></h3><span class="wpcpm-mentee__toggle" aria-hidden="true"></span></summary>',
					esc_html__( 'Past students', 'wpcredits-program-manager' ),
					esc_html( number_format_i18n( count( $past ) ) )
				);
			}
			echo '<div class="wpcpm-group__body">';
			printf(
				'<p class="wpcpm-dashboard__empty">%s</p>',
				esc_html__( 'Mentoring for these students has finished. Their details and your notes are kept for reference.', 'wpcredits-program-manager' )
			);
			self::render_mentee_list( $past, $mentor->ID, $may_say, false );
			echo '</div>';
			echo self::roster_parts() ? WPCPM_UI::inner_close() : '</details>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static closing markup.
			echo '</section>';
		}
	}

	/**
	 * Which mentor's list to show, for the current request.
	 *
	 * Public API, and the only supported answer to the question. A theme dressing this
	 * page has to be handed data for the same mentor the page is rendering, and while
	 * this was private the theme reimplemented it - with a role-only mentor test, which
	 * silently disagreed for an administrator who also mentors. The sync never gives an
	 * administrator the Mentor role, so the plugin resolved them to themselves and the
	 * copy resolved them to whichever mentor sorted first.
	 *
	 * @return WP_User|null
	 */
	public static function current_mentor() {
		if ( ! is_user_logged_in() ) {
			return null;
		}

		return self::resolve_mentor( wp_get_current_user(), current_user_can( WPCPM_Roles::CAP_MANAGE ) );
	}

	/**
	 * Which mentor's list to show.
	 *
	 * @param WP_User $viewer     Logged-in user.
	 * @param bool    $can_manage Whether the viewer may inspect other mentors.
	 * @return WP_User|null
	 */
	private static function resolve_mentor( WP_User $viewer, $can_manage ) {
		// Only a manager may inspect somebody else's list, so the argument is not even read
		// for anyone else.
		$requested = $can_manage ? self::requested_mentor() : 0;

		if ( $requested ) {
			return get_user_by( 'id', $requested );
		}

		// Their own list first, always. An administrator who is also an Active
		// mentor in Airtable never receives the Mentor *role* - the sync refuses to
		// touch an administrator's roles - so a role check alone dropped them
		// through to the branch below and showed them somebody else's students.
		if ( self::mentor_gate( 'M8', $viewer ) ) {
			return $viewer;
		}

		// A program manager who mentors nobody sees the first mentor, so the page is
		// inspectable without hand-building a query string.
		if ( $can_manage ) {
			$mentors = self::openable_mentors();

			return ! empty( $mentors[0] ) ? $mentors[0] : null;
		}

		return null;
	}

	/**
	 * The mentors a program manager may open: every mentor, and in site mode the ones whose page `mentor_gate()` opens
	 * for the Mentor Report Card, so the fallback and the switcher offer nobody the page refuses.
	 *
	 * @return WP_User[]
	 */
	private static function openable_mentors() {
		$mentors = self::all_mentors();

		if ( ! class_exists( 'WPCPM_People_Gates' ) || ! WPCPM_People_Gates::decides( 'M8' ) ) {
			return $mentors;
		}

		return array_values(
			array_filter(
				$mentors,
				static function ( $mentor ) {
					return self::mentor_gate( 'M8', $mentor );
				}
			)
		);
	}

	/**
	 * Where a student's Slack handle links to.
	 *
	 * @return string
	 */
	public static function slack_url() {
		/**
		 * Filter the Slack link target.
		 *
		 * @param string $url Defaults to the program's Making WordPress channel.
		 */
		return (string) apply_filters( 'wpcpm_slack_url', self::SLACK_URL );
	}

	/**
	 * Whether a user has a student list of their own.
	 *
	 * True for anyone holding the Mentor role, and for anyone the sync matched to
	 * an Airtable mentor record whatever their role - which is how administrators
	 * who also mentor are recognized.
	 *
	 * @param int|WP_User|null $user Optional user; defaults to the current user.
	 * @return bool
	 */
	public static function is_mentor( $user = null ) {
		$user = WPCPM_Roles::resolve_user( $user );

		if ( ! $user instanceof WP_User || ! $user->exists() ) {
			return false;
		}

		if ( WPCPM_Roles::user_has_role( $user, WPCPM_Roles::ROLE_MENTOR ) ) {
			return true;
		}

		return '' !== trim( (string) get_user_meta( $user->ID, WPCPM_Mentors_Sync::META_RECORD_ID, true ) );
	}

	/**
	 * Whether a user is a mentor, as one place that asks says: the record's answer in site mode
	 * (`WPCPM_People_Gates`, the gate's row), `is_mentor()` otherwise. The guard is here once, so a suite that loads
	 * this dashboard alone goes on asking the old question.
	 *
	 * @param string           $gate A gate of `WPCPM_People_Gates`, `M1` to `M10`.
	 * @param int|WP_User|null $user Optional user; defaults to the current user.
	 * @return bool
	 */
	public static function mentor_gate( $gate, $user = null ): bool {
		return class_exists( 'WPCPM_People_Gates' ) && WPCPM_People_Gates::decides( $gate )
			? WPCPM_People_Gates::mentor( $gate, $user )
			: self::is_mentor( $user );
	}

	/**
	 * Whether a user is a mentor whose mentoring has not ended.
	 *
	 * `is_mentor()`, narrowed once. It counts somebody matched to a record without holding the role,
	 * which is how a mentor provisioned before the role existed, or one whose role was removed and
	 * restored by hand, is still recognized. Going inactive removes the role and sets the sync's
	 * Active flag to 0 while deliberately leaving the Airtable link in place, so `is_mentor()` still
	 * says yes for somebody who no longer mentors. A held role outranks the flag: that is an explicit
	 * grant, and an account given the role by hand has no flag at all.
	 *
	 * One reader for both of its askers: the login routing, and the sponsor events' audiences
	 * (1.117.0), so the two cannot come to disagree about who is still a mentor.
	 *
	 * In site mode the record's answer is the whole answer (an active mentor record, `mentor_gate()`'s row for this
	 * gate), so neither the role nor the flag narrows it; the narrowing above is the copies' and stays for them.
	 *
	 * @param int|WP_User|null $user Optional user; defaults to the current user.
	 * @return bool
	 */
	public static function is_active_mentor( $user = null ) {
		$user = WPCPM_Roles::resolve_user( $user );

		// Resolved once and checked here: handed on unresolved, a user ID that names nobody would
		// reach is_mentor() as null and be read as the current user.
		if ( ! $user instanceof WP_User || ! $user->exists() ) {
			return false;
		}

		if ( class_exists( 'WPCPM_People_Gates' ) && WPCPM_People_Gates::decides( 'M9' ) ) {
			return WPCPM_People_Gates::mentor( 'M9', $user );
		}

		if ( ! self::is_mentor( $user ) ) {
			return false;
		}

		return WPCPM_Roles::user_has_role( $user, WPCPM_Roles::ROLE_MENTOR )
			|| '0' !== (string) get_user_meta( $user->ID, WPCPM_Mentors_Sync::META_ACTIVE, true );
	}

	/**
	 * Whether an account's mentoring has ended: from the record, the account's own mentor record is inactive; from
	 * the copies, a mentor record ID with the Active flag at 0 and no Mentor role.
	 *
	 * @param int|WP_User|null $user Optional user; defaults to the current user.
	 * @return bool
	 */
	public static function is_former_mentor( $user = null ): bool {
		$user = WPCPM_Roles::resolve_user( $user );

		if ( ! $user instanceof WP_User || ! $user->exists() ) {
			return false;
		}

		if ( class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() ) {
			$record = WPCPM_Mentor_Records::get( WPCPM_Mentor_Records::for_user( $user->ID ) );

			return null !== $record && ! $record['removed'] && WPCPM_Mentor_Records::INACTIVE === $record['state'];
		}

		return ! WPCPM_Roles::user_has_role( $user, WPCPM_Roles::ROLE_MENTOR )
			&& '' !== trim( (string) get_user_meta( $user->ID, WPCPM_Mentors_Sync::META_RECORD_ID, true ) )
			&& '0' === (string) get_user_meta( $user->ID, WPCPM_Mentors_Sync::META_ACTIVE, true );
	}

	/**
	 * What a former mentor reads in place of a mentors' page, and whom to write to.
	 *
	 * @return string HTML, escaped, with one link.
	 */
	public static function not_active_line(): string {
		return esc_html__( 'Your mentor account is not active.', 'wpcredits-program-manager' ) . ' ' . sprintf(
			/* translators: %s: the program's email address, as a link. */
			esc_html__( 'If you think this is wrong, write to %s.', 'wpcredits-program-manager' ),
			WPCPM_Student_Registration_Form::contact_link()
		);
	}

	/**
	 * A "view as" control for program managers.
	 *
	 * Drawn by `WPCPM_Dashboards`, the one form all four dashboards share: sorted A to Z, in one
	 * field that drops down, takes typing and narrows its list as the Administrator types.
	 *
	 * @param WP_User|null $current Mentor currently being viewed, or null while none is chosen.
	 * @param string       $view    The view being read, which the choice keeps.
	 */
	private static function render_mentor_switcher( ?WP_User $current, string $view = self::VIEW_OVERVIEW ) {
		$options = array();

		foreach ( self::openable_mentors() as $mentor ) {
			$options[ (int) $mentor->ID ] = $mentor->display_name;
		}

		WPCPM_Dashboards::render_switcher(
			array(
				'id'      => 'wpcpm-mentor-switcher',
				'name'    => 'wpcpm_mentor',
				'options' => $options,
				'current' => $current instanceof WP_User ? (int) $current->ID : '',
				'label'   => __( 'Viewing as mentor', 'wpcredits-program-manager' ),
				'find'    => __( 'Find a mentor', 'wpcredits-program-manager' ),
				'none'    => __( 'No mentors match that search.', 'wpcredits-program-manager' ),
				'keep'    => self::VIEW_OVERVIEW !== $view ? array( self::VIEW_ARG => $view ) : array(),
				// The compact control's empty first option while no mentor is chosen; today's switcher prints none.
				'blank'   => __( 'Choose a mentor', 'wpcredits-program-manager' ),
				'compact' => true,
			)
		);
	}

	/**
	 * Every account holding the Mentor role.
	 *
	 * Public because the call calendar needs it: finding a student's mentor from the
	 * mentor's side is the fallback for when the student's own mentor card has not been
	 * rebuilt since their mentor's account was created.
	 *
	 * In site mode, the existing accounts of every live mentor record (active and inactive) that has an account,
	 * each once, by display name then ID. Neither the Mentor role nor the stamp counts: an account given the role
	 * by hand with no record is no mentor. `WPCPM_People::mentors()` asks this function only for the copies, and in
	 * site mode only the report of differences does, which the fill that builds it refuses to build, so this branch
	 * never answers a reader of the copies.
	 *
	 * @return WP_User[]
	 */
	public static function all_mentors() {
		if ( class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() ) {
			$ids = array();

			foreach ( WPCPM_People::mentors() as $row ) {
				$id = (int) $row['user_id'];

				if ( $id > 0 ) {
					$ids[ $id ] = $id;
				}
			}

			if ( empty( $ids ) ) {
				return array();
			}

			cache_users( array_values( $ids ) );

			$users = array();

			foreach ( $ids as $id ) {
				$user = get_userdata( $id );

				if ( $user instanceof WP_User ) {
					$users[] = $user;
				}
			}

			usort(
				$users,
				static function ( $a, $b ) {
					$by_name = strcasecmp( (string) $a->display_name, (string) $b->display_name );

					return 0 !== $by_name ? $by_name : $a->ID <=> $b->ID;
				}
			);

			return $users;
		}

		// Every account, never a first page of either query: the switcher offers this list and
		// the call calendar searches it. Both capped at 500 until 1.117.3, the way the Students
		// screen was capped until 1.117.1, where it hid 13 of 513 accounts with no trace.
		$mentors = get_users(
			array(
				'role'    => WPCPM_Roles::ROLE_MENTOR,
				'orderby' => 'display_name',
				'order'   => 'ASC',
				'number'  => -1,
			)
		);

		// Anyone linked to an Airtable mentor record but without the role -
		// administrators, whose roles the sync leaves alone. Without this they were
		// missing from the switcher and could not select their own list.
		$linked = get_users(
			array(
				'orderby'    => 'display_name',
				'order'      => 'ASC',
				'number'     => -1,
				'meta_query' => array(
					array(
						'key'     => WPCPM_Mentors_Sync::META_RECORD_ID,
						'compare' => 'EXISTS',
					),
				),
			)
		);

		$seen = array();
		$all  = array();

		foreach ( array_merge( $mentors, $linked ) as $mentor ) {
			if ( ! $mentor instanceof WP_User || isset( $seen[ $mentor->ID ] ) ) {
				continue;
			}

			$seen[ $mentor->ID ] = true;
			$all[]               = $mentor;
		}

		usort(
			$all,
			static function ( $a, $b ) {
				return strcasecmp( $a->display_name, $b->display_name );
			}
		);

		return $all;
	}

	/**
	 * Render one group of students.
	 *
	 * @param array[] $mentees   Student rows.
	 * @param int     $mentor_id Mentor whose page is being viewed.
	 * @param bool    $may_say   Whether the reader may press "We've already talked" here.
	 * @param bool    $grouped   Whether these are current students to group by need.
	 */
	private static function render_mentee_list( array $mentees, $mentor_id, $may_say = false, $grouped = true ) {
		$steps = self::shows_steps();
		echo '<div class="wpcpm-roster__head' . ( $steps ? ' wpcpm-roster__head--steps' : '' ) . '" aria-hidden="true"><span>' . esc_html__( 'Student', 'wpcredits-program-manager' ) . '</span><span>' . esc_html__( 'Team', 'wpcredits-program-manager' ) . '</span>' . ( $steps ? '<span>' . esc_html__( 'Step', 'wpcredits-program-manager' ) . '</span>' : '' ) . '<span>' . esc_html__( 'Hours', 'wpcredits-program-manager' ) . '</span><span>' . esc_html__( 'Calls', 'wpcredits-program-manager' ) . '</span><span>' . esc_html__( 'Ends', 'wpcredits-program-manager' ) . '</span><span></span></div>';
		echo '<div class="wpcpm-mentees">';

		$today = (string) wp_date( 'Y-m-d' );
		$piles = array();
		foreach ( $mentees as $mentee ) {
			$key             = $grouped ? self::triage_facts( $mentee, $today )['group'] : 'past';
			$piles[ $key ][] = $mentee;
		}
		$groups = $grouped ? self::mentee_groups() : array( array( 'key' => 'past' ) );
		foreach ( $groups as $group ) {
			$members = $piles[ $group['key'] ] ?? array();
			if ( empty( $members ) ) {
				continue;
			}
			if ( $grouped ) {
				usort(
					$members,
					static function ( array $a, array $b ): int {
						$end_a = ! empty( $a['end'] ) ? strtotime( $a['end'] ) : false;
						$end_b = ! empty( $b['end'] ) ? strtotime( $b['end'] ) : false;
						$order = ( false === $end_a ? PHP_INT_MAX : $end_a ) <=> ( false === $end_b ? PHP_INT_MAX : $end_b );
						return 0 !== $order ? $order : strnatcasecmp( (string) ( $a['name'] ?? '' ), (string) ( $b['name'] ?? '' ) );
					}
				);
				printf(
					'<div class="wpcpm-roster__group" id="wpcpm-roster-%1$s" data-wpc-group="%1$s"><span class="wpcpm-roster__group-name">%2$s <span class="wpc-group__count">%3$s</span></span><span class="wpcpm-roster__rule">%4$s</span></div>',
					esc_attr( $group['key'] ),
					esc_html( $group['label'] ),
					esc_html( number_format_i18n( count( $members ) ) ),
					esc_html( $group['why'] )
				);
			}
			foreach ( $members as $mentee ) {
				self::render_mentee( $mentee, count( $mentees ), $mentor_id, $may_say );
			}
		}

		echo '</div>';
	}

	/**
	 * The roster's group names and the server rule's windows, shared with the script's payload.
	 *
	 * @return array[] Groups in priority order.
	 */
	private static function mentee_groups(): array {
		return array(
			array(
				'key'   => 'call',
				'label' => __( 'No recent note', 'wpcredits-program-manager' ),
				/* translators: %d: number of days since the last note. */
				'why'   => sprintf( __( 'No note in the last %d days, or no note yet.', 'wpcredits-program-manager' ), self::stale_note_days() ),
			),
			array(
				'key'   => 'ending',
				'label' => __( 'Ending soon', 'wpcredits-program-manager' ),
				/* translators: %d: number of days before the internship ends. */
				'why'   => sprintf( __( 'Internship ends within %d days.', 'wpcredits-program-manager' ), self::ending_soon_days() ),
			),
			array(
				'key'   => 'ok',
				'label' => __( 'On track', 'wpcredits-program-manager' ),
				'why'   => __( 'Notes are up to date.', 'wpcredits-program-manager' ),
			),
		);
	}

	/**
	 * The roster's filter and search, rendered before enhancement.
	 *
	 * @param array[] $mentees Current students.
	 */
	private static function render_mentee_controls( array $mentees ): void {
		$counts = array();
		$today  = (string) wp_date( 'Y-m-d' );
		foreach ( $mentees as $mentee ) {
			$key            = self::triage_facts( $mentee, $today )['group'];
			$counts[ $key ] = ( $counts[ $key ] ?? 0 ) + 1;
		}
		$items = array(
			array(
				'key'     => 'all',
				'label'   => __( 'All', 'wpcredits-program-manager' ),
				'count'   => count( $mentees ),
				'href'    => '#wpcpm-roster',
				'current' => true,
			),
		);
		foreach ( self::mentee_groups() as $group ) {
			if ( ! empty( $counts[ $group['key'] ] ) ) {
				$items[] = array(
					'key'   => $group['key'],
					'label' => $group['label'],
					'count' => $counts[ $group['key'] ],
					'href'  => '#wpcpm-roster-' . $group['key'],
				);
			}
		}
		echo '<div class="wpcpm-ui-bar" id="wpcpm-roster" role="search">';
		echo WPCPM_UI::filter( array( 'items' => $items ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The shared part escapes its values.
		$search = WPCPM_UI::search(
			array(
				'id'    => 'wpc-student-search',
				'label' => __( 'Search students', 'wpcredits-program-manager' ),
			)
		);
		echo $search; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The shared part escapes its values.
		echo '<button type="button" class="wpcpm-roster__clear" hidden>' . esc_html__( 'Clear the search', 'wpcredits-program-manager' ) . '</button><p class="wpc-dash__count" role="status"></p><p class="wpc-dash__hint" hidden></p></div>';
	}

	/**
	 * Whether a group holds the student the request is focused on.
	 *
	 * Keeps the Past students section open when a note was just saved against
	 * someone inside it, which would otherwise be hidden twice over.
	 *
	 * @param array[] $mentees Student rows.
	 * @return bool
	 */
	private static function group_contains_focus( array $mentees ) {
		$focus = WPCPM_Mentor_Notes::focused_student();

		if ( '' === $focus ) {
			return false;
		}

		foreach ( $mentees as $mentee ) {
			if ( isset( $mentee['record_id'] ) && (string) $mentee['record_id'] === $focus ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * A mentor's WordPress.org username.
	 *
	 * Derived from the profile URL stored at sync time rather than from
	 * `user_login`, because an account that already existed and was *linked* to a
	 * mentor record can have a login that is not their WordPress.org handle.
	 *
	 * @param WP_User $mentor Mentor.
	 * @return string
	 */
	private static function mentor_username( WP_User $mentor ) {
		$profile   = (string) get_user_meta( $mentor->ID, WPCPM_Mentors_Sync::META_PROFILE, true );
		$from_meta = WPCPM_Mentors_Sync::wporg_username( $profile );

		return '' !== $from_meta ? $from_meta : $mentor->user_login;
	}

	/**
	 * The account a mentor is asked for by, in the three forms `wp wpcredits mentor` takes.
	 *
	 * A WordPress login first; then, when it is an email address, the account with that address; then a
	 * WordPress.org profile address or handle, read as the username in it, which is the account's login, but
	 * only when what was typed is a username or a profile address whole (`WPCPM_Mentors_Sync::typed_username()`):
	 * a name with a letter a username cannot hold is not tried as the username without it. The
	 * one lookup of the command and of the abilities, so what the command prints for a mentor and what Claude
	 * is told cannot be about two accounts. It finds any account, not only a mentor's: whether the account is
	 * a mentor's is for the caller to ask (`is_mentor()`, or the Engagement tab's list of mentors).
	 *
	 * @param mixed $needle A login, an email address, or a WordPress.org profile address or handle.
	 * @return WP_User|null The account, or null when none matches (or the needle is no text).
	 */
	public static function find_mentor( $needle ) {
		$needle = is_scalar( $needle ) ? (string) $needle : '';

		$user = get_user_by( 'login', $needle );

		if ( ! $user && is_email( $needle ) ) {
			$user = get_user_by( 'email', $needle );
		}

		if ( ! $user ) {
			$login = WPCPM_Mentors_Sync::typed_username( $needle );
			$user  = $login ? get_user_by( 'login', $login ) : false;
		}

		return $user instanceof WP_User ? $user : null;
	}

	/**
	 * The students assigned to a mentor.
	 *
	 * A door to the one reader (`WPCPM_People::mentees_of()`) when it is loaded; the copy reader
	 * `mentees_copy()` otherwise, for the suites that load this file on its own.
	 *
	 * @param int $user_id Mentor user ID.
	 * @return array[]
	 */
	public static function get_mentees( $user_id ) {
		return class_exists( 'WPCPM_People' ) ? WPCPM_People::mentees_of( $user_id ) : self::mentees_copy( $user_id );
	}

	/**
	 * The students assigned to a mentor, as the copies hold them: the list the mentors sync wrote on the
	 * mentor's account. `get_mentees()`'s body as it was before the door, unchanged.
	 *
	 * @param int $user_id Mentor user ID.
	 * @return array[]
	 */
	public static function mentees_copy( $user_id ) {
		$mentees = get_user_meta( (int) $user_id, WPCPM_Mentors_Sync::META_MENTEES, true );

		return is_array( $mentees ) ? $mentees : array();
	}

	/**
	 * How many students a mentor has, without loading the full list.
	 *
	 * @param int $user_id Mentor user ID.
	 * @return int
	 */
	public static function get_mentee_count( $user_id ) {
		return (int) get_user_meta( (int) $user_id, WPCPM_Mentors_Sync::META_COUNT, true );
	}

	/**
	 * Render one student card.
	 *
	 * @param array $mentee    Student row.
	 * @param int   $total     How many students are being listed, so a single one
	 *                         can be shown already open.
	 * @param int   $mentor_id Whose page this is, so a note saved by a program
	 *                         manager returns to the mentor they were inspecting.
	 * @param bool  $may_say   The page's one answer to whether the reader may press "We've
	 *                         already talked" on a quiet student's line.
	 */
	private static function render_mentee( array $mentee, $total = 0, $mentor_id = 0, $may_say = false ) {
		$get = static function ( $key ) use ( $mentee ) {
			return isset( $mentee[ $key ] ) ? (string) $mentee[ $key ] : '';
		};

		$name        = $get( 'name' );
		$status      = $get( 'status' );
		$institution = WPCPM_Mentors_Sync::resolve_stored( $get( 'institution' ), 'institutions' );
		$team        = WPCPM_Mentors_Sync::resolve_stored( $get( 'team' ), 'teams' );

		$record  = $get( 'record_id' );
		$focused = ( '' !== $record && WPCPM_Mentor_Notes::focused_student() === $record );

		// The account behind this row, when the students sync has made one: the Hours row reads
		// its copy of the count first, and the report form further down opens only for a student
		// who has one. Resolved from the row's own record ID, so it is always a student on this
		// mentor's list.
		$student = ( '' !== $record ) ? WPCPM_Students_Sync::user_for_record( $record ) : null;

		// The anchor is omitted without a record ID - an empty `id` would repeat on
		// every such card, and nothing can link to it anyway.
		if ( self::roster_parts() ) {
			echo WPCPM_UI::item_open( 'wpcpm-mentee', '' !== $record ? WPCPM_Mentor_Notes::anchor( $record ) : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The shared part escapes its arguments.
		} else {
			printf(
				'<article class="wpcpm-mentee"%s>',
				( '' !== $record ) ? ' id="' . esc_attr( WPCPM_Mentor_Notes::anchor( $record ) ) . '"' : ''
			);
		}

		// A student who has gone quiet: a line, and the button "We've already talked"; right after a
		// press for them, the line saying it was noted.
		$quiet = '';
		$said  = false;

		if ( class_exists( 'WPCPM_Student_Flags' ) && $student instanceof WP_User ) {
			$quiet = WPCPM_Student_Flags::mentee_line( (int) $student->ID, (bool) $may_say );
			$said  = WPCPM_Student_Flags::said_for( (int) $student->ID );
		}

		// The student's step, read once: for the row, and for the opened card, where a phone shows it.
		$step = self::shows_steps() && $student instanceof WP_User ? self::step_html( $student, $status ) : '';

		$action = self::note_action( $record, (int) $mentor_id, $name );

		// A native <details> rather than a scripted toggle: it collapses without
		// JavaScript, is keyboard operable and screen-reader announced for free, and
		// a mentor with sixty students gets a list they can actually scan. Opened by
		// default only when there is a single student, where collapsing helps nobody,
		// when a note was just saved against this one - a fragment never reaches
		// the server, so returning to a closed card would hide the result - or when
		// "We've already talked" was just pressed for them, for the same reason.
		if ( self::roster_parts() ) {
			ob_start();
			self::render_mentee_summary( $mentee, $student, $action, $step, true );
			$facts = (string) ob_get_clean();
			$fold  = WPCPM_UI::inner_open(
				array(
					'title_html'  => WPCPM_UI::breakable( '' !== $name ? $name : __( 'Unnamed student', 'wpcredits-program-manager' ) ),
					'second_html' => $facts,
					'portrait'    => WPCPM_Report_Card_Frame::face( $name, self::avatar_url( $get( 'username' ), $get( 'email' ), 40 ), 40 ),
					'open'        => 1 === (int) $total || $focused || $said,
				)
			);
			echo str_replace( array( '<details class="', '<summary class="' ), array( '<details class="wpcpm-mentee__disclosure ', '<summary class="wpcpm-mentee__summary ' ), $fold ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The shared fold and the summary escape their values.
		} else {
			printf( '<details class="wpcpm-mentee__disclosure"%s>', ( 1 === (int) $total || $focused || $said ) ? ' open' : '' );
			echo '<summary class="wpcpm-mentee__summary' . ( self::shows_steps() ? ' wpcpm-mentee__summary--steps' : '' ) . '">';
			self::render_mentee_summary( $mentee, $student, $action, $step );
			echo '</summary>';
		}

		// The quiet line in a band of its own at the top of the card, above the details: inside the
		// body it was a cell of the body's two-column grid, and at desktop widths it fell under the
		// details table (Release B, the trial's F2). The band wears the body's class, for the body's
		// insets wherever a stylesheet sets them, and its own, which stands the grid down.
		if ( '' !== $quiet ) {
			echo '<div class="wpcpm-mentee__body wpcpm-mentee__quiet">' . $quiet . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by mentee_line(), which escapes every value it prints.
		}

		echo '<div class="wpcpm-mentee__body">';

		// The track the Program row names: the status's, or for a student waiting to graduate the
		// one they took, which the Hours row's question and target follow too.
		$course = WPCPM_Program::course_status( $status, $student instanceof WP_User ? $student->ID : 0 );
		$named  = '' !== $course ? $course : $status;
		$asked  = isset( WPCPM_Student_Report_Form::fields( WPCPM_Program::track( $named ) )['Hours'] );

		$access = class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() ? WPCPM_People::access_of( $record ) : $get( 'accessibility' );

		// Blank is an answer, not a gap: the student has none. But a mentor whose account is also a school's member is
		// shown no disclosure, and is told so: "None" would say that a student who wrote one has no needs.
		$no_access = __( 'None', 'wpcredits-program-manager' );

		if ( class_exists( 'WPCPM_Institution_Members' ) && '' !== trim( (string) get_user_meta( get_current_user_id(), WPCPM_Institution_Members::META_RECORD_ID, true ) ) ) {
			$access    = '';
			$no_access = __( 'Not shown to school members', 'wpcredits-program-manager' );
		}

		// Declared as data so each field is one line to read. Rows are rendered even
		// when empty - silently dropping a blank value is indistinguishable from the
		// page forgetting the field, which is exactly how a missing institution
		// reads as a bug. The one exception is Hours, below.
		$fields = array(
			// The program as people say it, linked to the course it runs on. The Airtable status
			// stays the storage value and is never shown.
			WPCPM_Program::program_field( $status, $student instanceof WP_User ? $student->ID : 0 ),
			// On a phone the closed row holds the name, the call and Add a note, and its other facts are in this table. The
			// two it did not hold, the step and the hours of a track that asks none, are rows that only a phone draws.
			self::roster_parts() && '' !== $step ? array(
				'label' => __( 'Step', 'wpcredits-program-manager' ),
				'value' => $step,
				'html'  => $step,
				'class' => 'wpcpm-mentee__fact',
			) : null,
			// Drawn only when the form of the track the Program row names asks an Hours question,
			// the test the student's own hours box makes: on a track that asks none, nobody can log
			// hours for the student, and "Not set" there would be a gap nobody could ever fill.
			$asked || ( self::roster_parts() && '' !== self::logged_count( $mentee, $student ) ) ? array(
				'label' => __( 'Hours', 'wpcredits-program-manager' ),
				// What the student has logged, against their track's target where it has one, in
				// the words the Institution Dashboard prints. Blank is a gap like any other here,
				// never a zero: nobody has logged for this student yet.
				'value' => self::logged_hours( $mentee, $student, $named ),
				'class' => $asked ? '' : 'wpcpm-mentee__fact',
			) : null,
			array(
				'label' => __( 'Internship duration', 'wpcredits-program-manager' ),
				'value' => self::format_dates( $get( 'start' ), $get( 'end' ) ),
				'html'  => self::roster_parts() ? self::format_dates( $get( 'start' ), $get( 'end' ), true ) : '',
				'icon'  => 'calendar',
			),
			array(
				'label' => __( 'Field of study', 'wpcredits-program-manager' ),
				'value' => $get( 'field_of_study' ),
			),
			array(
				'label' => __( 'Tutor', 'wpcredits-program-manager' ),
				'value' => $get( 'tutor' ),
			),
			array(
				'label' => __( 'Educational institution', 'wpcredits-program-manager' ),
				// Resolved above as well as at sync time: rows cached before
				// linked-record resolution existed still hold raw record IDs.
				'value' => $institution,
			),
			array(
				'label' => __( 'WordPress.org', 'wpcredits-program-manager' ),
				'value' => $get( 'username' ) ? '@' . $get( 'username' ) : '',
				'url'   => self::wporg_profile_url( $get( 'username' ), $get( 'profile' ) ),
				'icon'  => 'profile',
			),
			array(
				'label'    => __( 'Email', 'wpcredits-program-manager' ),
				'value'    => $get( 'email' ),
				// A mailto: link, so the obvious next action is one click away. Not
				// opened in a new tab - that leaves an empty one behind once the mail
				// client takes over.
				'url'      => $get( 'email' ) ? 'mailto:' . $get( 'email' ) : '',
				'external' => false,
				'icon'     => 'email',
			),
			array(
				'label' => __( 'Slack', 'wpcredits-program-manager' ),
				'value' => $get( 'slack' ),
				// Only linked when there is a handle to link; an empty row renders
				// "Not set" and drops the URL anyway.
				'url'   => $get( 'slack' ) ? self::slack_url() : '',
				'icon'  => 'slack',
			),
			array(
				'label'     => __( 'Contribution teams', 'wpcredits-program-manager' ),
				'value'     => $team,
				// Each team name links to its own site on make.wordpress.org, so the
				// cell is built as HTML rather than as one value with one URL.
				'html'      => WPCPM_Contribution_Teams::links( $team ),
				// The team's own icon labels the row, and a question mark labels it when
				// no team has been chosen.
				'icon_html' => WPCPM_Contribution_Teams::label_icon( $team ),
			),
			array(
				'label' => __( 'Personal website', 'wpcredits-program-manager' ),
				'value' => self::pretty_url( $get( 'website' ) ),
				'url'   => self::normalize_url( $get( 'website' ) ),
				'icon'  => 'website',
			),
			// Last, and only on the mentor's side: it is the one field here a mentor may
			// need to act on before a call, and it is the student's own disclosure.
			array(
				'label' => __( 'Accessibility needs', 'wpcredits-program-manager' ),
				'value' => $access,
				'blank' => $no_access,
			),
		);

		// No <thead>: with two columns of label-and-value, "Field / Value" headings
		// only repeat what every row already says. The caption keeps the table
		// identifiable to a screen reader without printing anything.
		if ( self::roster_parts() ) {
			/* translators: %s: student name. */
			$caption = sprintf( __( 'Program details for %s', 'wpcredits-program-manager' ), $name ? $name : __( 'this student', 'wpcredits-program-manager' ) );
			// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- The shared part escapes its arguments.
			echo '<div class="wpcpm-mentee__table">' . WPCPM_UI::table_open(
				array(),
				array(
					'keyvalue' => true,
					'caption'  => $caption,
				)
			);
			// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
		} else {
			printf(
				'<table class="wpcpm-mentee__table"><caption class="screen-reader-text">%s</caption><tbody>',
				esc_html(
					sprintf(
					/* translators: %s: student name. */
						__( 'Program details for %s', 'wpcredits-program-manager' ),
						$name ? $name : __( 'this student', 'wpcredits-program-manager' )
					)
				)
			);
		}

		foreach ( array_filter( $fields ) as $field ) {
			self::render_row( $field );
		}

		echo '</tbody></table>' . ( self::roster_parts() ? '</div>' : '' );

		// The mentor's own notes on this student, beside the table. Rendered before the report so
		// that the source order matches what the grid draws - table and notes side by side, the
		// report underneath both - and so the single-column layout on a phone reads the same way.
		// The questions sent from Need help? are drawn first inside the notes block: the theme's grid
		// places the table, the notes block and the report, and nothing else.
		$questions = ( '' !== $record ) ? WPCPM_Student_Questions::render_for( $record, $mentor_id ) : '';

		WPCPM_Mentor_Notes::render( $record, $name, $mentor_id, $questions );

		// The student's own report form, **read only**, in a disclosure of its own. The route it is
		// fetched from renders it as a record rather than as something to change, whoever is
		// looking: a mentor cannot edit it, and neither can a program manager reading a mentor's
		// page, because this is the mentor's view of it. Managers edit a report from the student's
		// own card, where the form belongs to the student it is about.
		//
		// **The body arrives when it is opened.** Reading a report costs an Airtable request, and a
		// mentor with sixty students would pay for sixty of them to look at one - so the card
		// ships the disclosure and the script fetches the one that gets opened.
		//
		// This is the one control on the page that needs JavaScript, and it says so rather than
		// spinning: everything else here - the disclosures, the notes form, printing - works
		// without it, so a silent "Loading…" would be the only dead thing on the page.
		if ( $student instanceof WP_User && self::roster_parts() ) {
			// On the shared parts the fold is the parts' inner fold, the fetch hook on it and on its body, as the
			// Institution student view draws it (Task 16; Gate B, 17 Dec: the old summary was a 20px head).
			$fold = WPCPM_UI::inner_open(
				array(
					'title' => __( 'Report form', 'wpcredits-program-manager' ),
					'data'  => array( 'wpcpm-report' => $record ),
				)
			)
				. sprintf(
					'<div class="wpcpm-report__body" data-wpcpm-report-body><p class="wpcpm-student__note">%1$s</p><noscript><p class="wpcpm-student__note">%2$s</p></noscript></div>',
					esc_html__( 'Loading…', 'wpcredits-program-manager' ),
					esc_html__( 'This one needs JavaScript: the report is fetched when you open it, so that a page listing sixty students does not read sixty reports nobody asked for.', 'wpcredits-program-manager' )
				)
				. WPCPM_UI::inner_close();

			echo $fold; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::inner_open(), esc_html__() and inner_close().
		} elseif ( $student instanceof WP_User ) {
			printf(
				'<details class="wpcpm-report__disclosure wpcpm-mentee__report" data-wpcpm-report="%1$s">'
					. '<summary class="wpcpm-report__toggle">%2$s</summary>'
					. '<div class="wpcpm-report__body" data-wpcpm-report-body>'
					. '<p class="wpcpm-student__note">%3$s</p>'
					. '<noscript><p class="wpcpm-student__note">%4$s</p></noscript>'
					. '</div>'
					. '</details>',
				esc_attr( $record ),
				esc_html__( 'Report form', 'wpcredits-program-manager' ),
				esc_html__( 'Loading…', 'wpcredits-program-manager' ),
				esc_html__( 'This one needs JavaScript: the report is fetched when you open it, so that a page listing sixty students does not read sixty reports nobody asked for.', 'wpcredits-program-manager' )
			);
		}
		echo '</div>'; // .wpcpm-mentee__body
		echo self::roster_parts() ? WPCPM_UI::inner_close() : '</details>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static closing markup.

		// The row's action stands beside the fold: its head is a button itself, and a screen reader may never say a link
		// that stands in one. The sheet lays it where the facts end.
		if ( self::roster_parts() && '' !== $action ) {
			echo '<span class="wpcpm-roster__action">' . $action . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::button().
		}

		echo '</article>';
	}

	/**
	 * A row's Add a note, which opens the row and puts the cursor in its note's field; without the script, a link to it.
	 *
	 * @param string $record    The student's record ID.
	 * @param int    $mentor_id Mentor whose list is open.
	 * @param string $name      The student's name.
	 * @return string Escaped markup, or '' for a reader who may not add one.
	 */
	private static function note_action( string $record, int $mentor_id, string $name ): string {
		if ( '' === $record || ! WPCPM_Mentor_Notes::can_add_note( $record, $mentor_id ) ) {
			return '';
		}

		// On the parts the row's action is the quiet button, as in every list row (the parts' design 2.1, the row
		// action rule; Gate B, 18 December): the 40px box of every button there, its words in line with the row's.
		return WPCPM_UI::button(
			array(
				'side'       => 'front',
				'kind'       => self::roster_parts() ? 'quiet' : 'secondary',
				'href'       => '#wpcpm-note-' . sanitize_html_class( $record ),
				'label'      => __( 'Add a note', 'wpcredits-program-manager' ),
				/* translators: %s: student's name. */
				'aria_label' => sprintf( __( 'Add a note for %s', 'wpcredits-program-manager' ), $name ),
				'data'       => array( 'wpcpm-note-link' => true ),
			)
		);
	}

	/**
	 * One closed student row, with its own labels for a screen reader and the narrow layout.
	 *
	 * @param array        $mentee   Stored student row.
	 * @param WP_User|null $student  Linked account, when one exists.
	 * @param string       $action    The row's Add a note, escaped markup, '' for none.
	 * @param string       $step      The student's step, escaped markup, '' for none.
	 * @param bool         $facts_only Omit the identity already printed by the fold.
	 */
	private static function render_mentee_summary( array $mentee, $student, string $action, string $step, bool $facts_only = false ): void {
		$name   = (string) ( $mentee['name'] ?? '' );
		$status = (string) ( $mentee['status'] ?? '' );
		$record = (string) ( $mentee['record_id'] ?? '' );
		$school = WPCPM_Mentors_Sync::resolve_stored( (string) ( $mentee['institution'] ?? '' ), 'institutions' );
		$team   = WPCPM_Mentors_Sync::resolve_stored( (string) ( $mentee['team'] ?? '' ), 'teams' );
		$face   = WPCPM_Report_Card_Frame::face( $name, self::avatar_url( (string) ( $mentee['username'] ?? '' ), (string) ( $mentee['email'] ?? '' ), 40 ), 40 );
		if ( ! $facts_only ) {
			echo '<span class="wpcpm-roster__student">' . $face . '<span class="wpcpm-mentee__identity">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The face helper escapes its values.
			echo '<h3 class="wpcpm-mentee__name">' . WPCPM_UI::breakable( '' !== $name ? $name : __( 'Unnamed student', 'wpcredits-program-manager' ) ) . '</h3>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The shared part escapes the name.
			if ( '' !== $school ) {
				echo '<span class="wpcpm-roster__school">' . WPCPM_UI::breakable( $school ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The shared part escapes the school.
			}
			if ( '' !== $record && WPCPM_Student_Questions::waiting_count( $record ) > 0 ) {
				echo '<span class="wpcpm-question-tag">' . esc_html__( 'Question waiting', 'wpcredits-program-manager' ) . '</span>';
			}
			echo '</span></span>';
		}

		if ( $facts_only ) {
			if ( '' !== $school ) {
				echo '<span class="wpcpm-roster__school">' . WPCPM_UI::breakable( $school ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The shared part escapes the school.
			}
			if ( '' !== $record && WPCPM_Student_Questions::waiting_count( $record ) > 0 ) {
				echo '<span class="wpcpm-question-tag">' . esc_html__( 'Question waiting', 'wpcredits-program-manager' ) . '</span>';
			}
		}

		$tags = '';
		foreach ( explode( ',', $team ) as $part ) {
			if ( '' !== trim( $part ) ) {
				$tags .= WPCPM_UI::tag( trim( $part ) );
			}
		}
		if ( 'pending' === WPCPM_Program::badge( $status ) ) {
			$tags .= WPCPM_UI::tag( WPCPM_Program::label( $status ) );
		}
		self::render_mentee_cell( __( 'Team', 'wpcredits-program-manager' ), $tags );

		if ( self::shows_steps() ) {
			self::render_mentee_cell( __( 'Step', 'wpcredits-program-manager' ), $step );
		}

		$hours  = self::logged_count( $mentee, $student );
		$course = WPCPM_Program::course_status( $status, $student instanceof WP_User ? $student->ID : 0 );
		$target = WPCPM_Program::hours_target( '' !== $course ? $course : $status );
		$bar    = '';
		if ( '' !== $hours && is_numeric( $hours ) ) {
			$bar = WPCPM_Report_Card_Frame::bar( (int) $hours, $target );
			// The shared bar takes whole numbers; keep a saved fractional count in its number.
			if ( floor( (float) $hours ) !== (float) $hours ) {
				$bar = str_replace( '<span class="wpcpm-bar__num">' . esc_html( number_format_i18n( (int) $hours ) ), '<span class="wpcpm-bar__num">' . esc_html( number_format_i18n( (float) $hours, strlen( rtrim( substr( $hours, strpos( $hours, '.' ) + 1 ), '0' ) ) ) ), $bar );
			}
			if ( $target <= 0 ) {
				/* translators: %d: hours contributed, including any saved fraction. */
				$bar = '<span class="wpcpm-roster__muted">' . str_replace( array( '%d', '%1$d' ), $bar, esc_html__( '%d h, no target', 'wpcredits-program-manager' ) ) . '</span>';
			}
		}
		self::render_mentee_cell( __( 'Hours', 'wpcredits-program-manager' ), $bar );
		self::render_mentee_calls( $record );
		$end = ! empty( $mentee['end'] ) ? strtotime( $mentee['end'] ) : false;
		self::render_mentee_cell( __( 'Ends', 'wpcredits-program-manager' ), false !== $end ? WPCPM_UI::whole( date_i18n( 'j M Y', $end ) ) : '' );

		if ( $facts_only ) {
			// The link stands beside the fold (render_mentee()); its words, drawn unseen by the sheet, keep its room here.
			echo '<span class="wpcpm-roster__room"' . ( '' !== $action ? ' data-words="' . esc_attr__( 'Add a note', 'wpcredits-program-manager' ) . '"' : '' ) . '></span>';
			return;
		}

		echo '<span class="wpcpm-roster__action">' . $action . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::button().
	}

	/**
	 * Whether the table draws the concepts' Step column: once the site keeps the record, where each row's report is a
	 * read of the site's own. Before the switch the report is in Airtable, and the column would cost a request a
	 * student on every page; it waits, as the Student Report Card's own climb does not need to (one read it makes
	 * already).
	 *
	 * @return bool
	 */
	private static function shows_steps(): bool {
		return class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() && class_exists( 'WPCPM_Students_Dashboard' );
	}

	/**
	 * A student's step as the row's dots and its name, '' for a student who has none.
	 *
	 * @param WP_User $student The student's account.
	 * @param string  $status  Status of the student's program row.
	 * @return string Escaped markup.
	 */
	private static function step_html( WP_User $student, string $status ): string {
		$steps = WPCPM_Students_Dashboard::step_of( $student, $status );

		return array() !== $steps ? WPCPM_Report_Card_Frame::steps( $steps['names'], (int) $steps['current'] ) : '';
	}

	/**
	 * A labeled value in the closed student row.
	 *
	 * @param string $label Label, plain text.
	 * @param string $html  Escaped value markup.
	 * @param bool   $call  Whether it is a call, the one fact the row keeps on a phone.
	 */
	private static function render_mentee_cell( string $label, string $html, bool $call = false ): void {
		echo '<span class="wpcpm-roster__cell' . ( $call && self::roster_parts() ? ' wpcpm-roster__cell--call' : '' ) . '"' . ( '' === $html ? ' data-wpcpm-empty' : '' ) . '><span class="wpcpm-roster__label">' . esc_html( $label ) . '</span><span class="wpcpm-roster__value">' . $html . '</span></span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every caller supplies escaped markup from the shared parts.
	}

	/**
	 * The student's calls, each under its own name (1.123.160): Next call when one is booked, Last call for the newest
	 * that has begun, both when there are both. A student with neither has the one line saying so, under Last call.
	 *
	 * In the table the two share one cell of the Calls column, or every column after it would move.
	 *
	 * @param string $record Student record key.
	 */
	private static function render_mentee_calls( string $record ): void {
		$now  = time();
		$next = null;
		$last = null;
		foreach ( WPCPM_Mentor_Calls::for_record( $record, false ) as $call ) {
			$facts = WPCPM_Mentor_Calls::details( $call );
			$start = (int) ( $facts['start'] ?? 0 );
			if ( $start <= 0 ) {
				continue;
			}
			if ( $start > $now ) {
				$next = null === $next ? $start : min( $next, $start );
			} else {
				$last = null === $last ? $start : max( $last, $start );
			}
		}

		$shared = null !== $next && null !== $last && ! self::roster_parts();

		if ( $shared ) {
			echo '<span class="wpcpm-roster__calls">';
		}

		if ( null !== $next ) {
			$when = WPCPM_UI::whole( wp_date( 'D j M Y', $next, WPCPM_Mentor_Availability::viewer_timezone( get_current_user_id() ) ) );

			// The table shows no label beside a value, so there the date says that it is a booked one.
			if ( ! self::roster_parts() ) {
				/* translators: %s: the booked call's date. */
				$when = sprintf( esc_html__( 'Booked %s', 'wpcredits-program-manager' ), $when );
			}

			self::render_mentee_cell( __( 'Next call', 'wpcredits-program-manager' ), $when, true );
		}

		if ( null !== $last || null === $next ) {
			self::render_mentee_cell( __( 'Last call', 'wpcredits-program-manager' ), self::last_call_words( $last, $now ), true );
		}

		if ( $shared ) {
			echo '</span>';
		}
	}

	/**
	 * How long ago the last call was.
	 *
	 * @param int|null $last When it began, or null when there has been none.
	 * @param int      $now  Unix time.
	 * @return string Escaped.
	 */
	private static function last_call_words( ?int $last, int $now ): string {
		if ( null === $last ) {
			return esc_html__( 'No call yet', 'wpcredits-program-manager' );
		}

		// By the reader's calendar, as the next call's day is written: a call late yesterday is not "Today" after midnight.
		$zone = WPCPM_Mentor_Availability::viewer_timezone( get_current_user_id() );
		$day  = static function ( int $at ) use ( $zone ): int {
			return (int) strtotime( wp_date( 'Y-m-d', $at, $zone ) . ' UTC' );
		};
		$ago  = (int) round( ( $day( $now ) - $day( $last ) ) / DAY_IN_SECONDS );

		if ( $ago < 1 ) {
			return esc_html__( 'Today', 'wpcredits-program-manager' );
		}

		/* translators: %d: number of days since the last call. */
		return esc_html( sprintf( _n( '%d day ago', '%d days ago', $ago, 'wpcredits-program-manager' ), $ago ) );
	}

	/**
	 * The Hours row's text: what one student has logged, against their track's target where it has one.
	 *
	 * Read the way the Institution Dashboard's roster reads it, so the two pages print one count
	 * for one student. The count is the Hours cell of the student's Students Reports record, the
	 * one their own box on the Student Report Card shows and saves, and this site holds two synced
	 * copies of it: the student's program row, which the students sync writes on their account,
	 * and their row on this mentor's list, which the mentors sync writes. **The account's copy
	 * first, the list's second**, the roster's order: it is the fresher of the two when a student
	 * saves their hours between runs. Compared against '' rather than tested for truth, because
	 * "0" is a real count, and falling through it would print an older one.
	 *
	 * **The target is the track the card prints**, the one its Program row names, and not the
	 * account's program row's. The two syncs run at different times, so for a few hours the
	 * account's copy can name another track than this list does, and a target read from it would
	 * put "of 150" beside a track the card says has no target. `WPCPM_Program::hours_text()` writes the words, so a
	 * track with no target prints the hours alone and nothing asks for a target it does not have.
	 *
	 * Reading a synced copy costs no Airtable request, which reading the record live for every
	 * student on a sixty-student list would.
	 *
	 * @param array        $mentee  The student's row on this mentor's list.
	 * @param WP_User|null $student The account behind that row's record, if there is one.
	 * @param string       $status  The status of the track the card's Program row names.
	 * @return string Plain text, or '' when nothing is recorded.
	 */
	private static function logged_hours( array $mentee, $student, $status ) {
		$hours = self::logged_count( $mentee, $student );

		return WPCPM_Program::hours_text( $hours, $status );
	}

	/**
	 * The count of hours the card shows for a student on a mentor's list, as the base sends it.
	 *
	 * `logged_hours()`'s choice, moved out so that the abilities give the number the card prints and
	 * not the list's own copy of it: the account's copy first, the list's second, compared against ''
	 * so that a "0" there wins. The program row is read for this one cell and nothing else of it
	 * leaves: what comes back is the number, as text, or '' when neither copy holds one.
	 *
	 * @param array             $mentee  The student's row on this mentor's list.
	 * @param WP_User|null|bool $student The account behind that row's record when the caller has found it
	 *                                   already (null for none); false to find it from the row's record ID.
	 * @return string The count, or ''.
	 */
	public static function logged_count( array $mentee, $student = false ) {
		if ( false === $student ) {
			$record  = isset( $mentee['record_id'] ) && is_scalar( $mentee['record_id'] ) ? trim( (string) $mentee['record_id'] ) : '';
			$student = '' !== $record ? WPCPM_Students_Sync::user_for_record( $record ) : null;
		}

		$program = $student instanceof WP_User ? get_user_meta( $student->ID, WPCPM_Students_Sync::META_PROGRAM, true ) : array();
		$read    = static function ( $block, $key ) {
			return ( is_array( $block ) && isset( $block[ $key ] ) && is_scalar( $block[ $key ] ) ) ? trim( (string) $block[ $key ] ) : '';
		};

		return '' !== $read( $program, 'hours' ) ? $read( $program, 'hours' ) : $read( $mentee, 'hours' );
	}

	/**
	 * Render a profile photo from the person's WordPress.org profile.
	 *
	 * WordPress.org serves profile photos from Gravatar keyed on the hash of the
	 * *wordpress.org* account email, which this plugin never sees - so the hash
	 * cannot be derived locally. `grav-redirect.php` is wordpress.org's own
	 * username → avatar redirect, which avoids both scraping the profile page and
	 * storing a hash that would go stale when someone changes their photo. It
	 * returns a placeholder image rather than an error for an unknown user.
	 *
	 * Falls back to the program email's Gravatar for the students who have no
	 * WordPress.org profile recorded yet.
	 *
	 * Shared with the Institution Dashboard's roster, so both pages draw one avatar.
	 * That page passes an empty email on purpose: it withholds student addresses, and a
	 * Gravatar URL carries a hash of the address, so its rows draw the profile photo or
	 * nothing (consistency pass, 1.94.7).
	 *
	 * @param string $username WordPress.org username.
	 * @param string $email    Email address, used only as a fallback.
	 * @param string $name     Person's name, for the alt text.
	 * @param int    $size     Requested pixel size.
	 */
	public static function render_avatar( $username, $email, $name, $size = 64 ) {
		$size = max( 24, (int) $size );
		$url  = self::avatar_url( $username, $email, $size );

		if ( '' === $url ) {
			return;
		}

		printf(
			'<img class="wpcpm-avatar" src="%1$s" srcset="%2$s 2x" width="%3$d" height="%3$d" alt="%4$s" title="%5$s" loading="lazy" decoding="async" />',
			esc_url( $url ),
			esc_url( self::avatar_url( $username, $email, $size * 2 ) ),
			(int) $size,
			esc_attr(
				$name
					/* translators: %s: person's name. */
					? sprintf( __( 'Profile photo of %s', 'wpcredits-program-manager' ), $name )
					: __( 'Profile photo', 'wpcredits-program-manager' )
			),
			esc_attr(
				$username
					? __( 'Photo from their WordPress.org profile', 'wpcredits-program-manager' )
					: __( 'Photo from Gravatar: no WordPress.org profile recorded', 'wpcredits-program-manager' )
			)
		);
	}

	/**
	 * Build an avatar URL for a WordPress.org username, or an email fallback.
	 *
	 * @param string $username WordPress.org username.
	 * @param string $email    Email address.
	 * @param int    $size     Pixel size.
	 * @return string Empty string when neither is available.
	 */
	public static function avatar_url( $username, $email, $size = 64 ) {
		$username = trim( (string) $username );
		$size     = max( 24, (int) $size );

		if ( '' !== $username ) {
			return add_query_arg(
				array(
					'user' => $username,
					's'    => $size,
					'd'    => 'mm',
				),
				'https://wordpress.org/grav-redirect.php'
			);
		}

		$email = trim( (string) $email );

		if ( is_email( $email ) ) {
			return (string) get_avatar_url(
				$email,
				array(
					'size'    => $size,
					'default' => 'mm',
				)
			);
		}

		return '';
	}

	/**
	 * The canonical profile URL for a username, falling back to the raw value.
	 *
	 * Rebuilt from the handle because the Airtable column holds a few malformed
	 * hosts that would otherwise produce a dead link. The Student Report Card
	 * links a mentor's name with it too, so both cards lead to the same page.
	 *
	 * @param string $username Parsed username.
	 * @param string $raw      Raw profile value.
	 * @return string
	 */
	public static function wporg_profile_url( $username, $raw ) {
		if ( '' !== trim( (string) $username ) ) {
			return 'https://profiles.wordpress.org/' . rawurlencode( $username ) . '/';
		}

		return trim( (string) $raw );
	}

	/**
	 * Ensure a URL has a scheme.
	 *
	 * Airtable's URL fields happily hold scheme-less values such as
	 * `personalweb729.wordpress.com`. Left alone that becomes a relative link to a
	 * path on this site; `esc_url()` would rescue it by prepending `http://`, but
	 * https is the better default in 2026.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function normalize_url( $url ) {
		$url = trim( (string) $url );

		if ( '' === $url ) {
			return '';
		}

		if ( ! preg_match( '#^[a-z][a-z0-9+.\-]*://#i', $url ) ) {
			$url = 'https://' . ltrim( $url, '/' );
		}

		return $url;
	}

	/**
	 * Strip the scheme from a URL for display.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private static function pretty_url( $url ) {
		$url = trim( (string) $url );

		if ( '' === $url ) {
			return '';
		}

		return (string) preg_replace( '#^https?://#', '', untrailingslashit( $url ) );
	}

	/**
	 * Format the internship date range for display.
	 *
	 * Joined with the word "to" rather than a hyphen, because the dashboards render this
	 * string inside block content, where WordPress's texturizer turns a spaced hyphen into an
	 * en dash, and the plugin's style rule forbids that character in user-facing text.
	 *
	 * @param string $start Start date, `Y-m-d`.
	 * @param string $end   End date, `Y-m-d`.
	 * @param bool   $whole Keep each date whole in escaped markup.
	 * @return string Empty string when neither date is set.
	 */
	public static function format_dates( $start, $end, $whole = false ) {
		$format = get_option( 'date_format' );
		$from   = $start ? date_i18n( $format, strtotime( $start ) ) : '';
		$to     = $end ? date_i18n( $format, strtotime( $end ) ) : '';

		if ( $whole ) {
			$from = '' !== $from ? WPCPM_UI::whole( $from ) : '';
			$to   = '' !== $to ? WPCPM_UI::whole( $to ) : '';
		}

		if ( '' === $from && '' === $to ) {
			return '';
		}

		if ( '' !== $from && '' !== $to ) {
			/* translators: 1: start date, 2: end date. Joined by the word "to", not a hyphen: WordPress would texturize a spaced hyphen into an en dash once this renders on the page. */
			return sprintf( __( '%1$s to %2$s', 'wpcredits-program-manager' ), $from, $to );
		}

		if ( '' !== $from ) {
			/* translators: %s: start date. */
			return sprintf( __( 'From %s', 'wpcredits-program-manager' ), $from );
		}

		/* translators: %s: end date. */
		return sprintf( __( 'Until %s', 'wpcredits-program-manager' ), $to );
	}

	/**
	 * Render one row of a student's details table.
	 *
	 * Three columns: the field, its value, and its description. The description
	 * is whatever Airtable holds for that column, falling back to the plugin's
	 * own wording until someone writes one in Airtable.
	 *
	 * An empty value renders as a muted placeholder rather than being skipped, so
	 * a gap in Airtable is visibly a gap in Airtable rather than a row that looks
	 * like the page forgot it.
	 *
	 * @param array $field {
	 *     The row to draw.
	 *
	 *     @type string $label     Visible label.
	 *     @type string $value     Display value; may be empty. Also decides whether the row
	 *                             counts as empty, even when `html` supplies the cell.
	 *     @type string $url       Optional URL to wrap the value in.
	 *     @type bool   $external  Whether the link opens in a new tab. Default true.
	 *     @type string $html      Pre-built, already-escaped cell markup, for a value that is
	 *                             several links rather than one. Takes precedence over `url`.
	 *     @type string $icon      Key into WPCPM_Icons for a fixed row icon.
	 *     @type string $icon_html Pre-built icon markup, for a row whose icon depends on its
	 *                             value. Takes precedence over `icon`.
	 *     @type string $blank     What an empty value *means*, when it means something. Shown as
	 *                             an ordinary value, and the row is not flagged as missing.
	 * }
	 */
	private static function render_row( array $field ) {
		$label    = isset( $field['label'] ) ? (string) $field['label'] : '';
		$value    = isset( $field['value'] ) ? trim( (string) $field['value'] ) : '';
		$url      = isset( $field['url'] ) ? trim( (string) $field['url'] ) : '';
		$external = ! isset( $field['external'] ) || (bool) $field['external'];
		$blank    = isset( $field['blank'] ) ? trim( (string) $field['blank'] ) : '';

		// **An empty value is not always missing data.** Most blanks on this card are something to
		// chase - an unset institution is a gap in the records - and the amber row says so. But a
		// student who wrote nothing under *Accessibility needs* has answered: they do not have any.
		// Showing that as "Not set" in amber asks a mentor to go and get an answer that is already
		// in, and quietly suggests the student left a form half-finished.
		//
		// So a field may declare what its blank means. It reads as an ordinary value and the row
		// keeps normal styling.
		if ( '' === $value && '' !== $blank ) {
			$value = $blank;
		}

		$empty = ( '' === $value );

		// `html` is for a value that is several links rather than one - a student can be
		// on more than one contribution team, so the whole cell is built by the caller
		// and already escaped. `value` still has to be set: it is what decides whether
		// the row counts as empty, and it is what a plain-text context would show.
		$html = isset( $field['html'] ) ? (string) $field['html'] : '';

		if ( self::roster_parts() ) {
			if ( $empty ) {
				$html = esc_html__( 'Not set', 'wpcredits-program-manager' );
			} elseif ( '' !== $html ) {
				$html = wp_kses_post( $html );
			} elseif ( '' !== $url ) {
				$html = '<a href="' . esc_url( $url ) . '"' . ( $external ? ' target="_blank" rel="noopener noreferrer"' : '' ) . '>' . WPCPM_UI::breakable( $value ) . '</a>';
			} else {
				$html = WPCPM_UI::breakable( $value );
			}
			echo WPCPM_UI::row_open( array( 'class' => (string) ( $field['class'] ?? '' ) ) ) . WPCPM_UI::cell( array( 'header' => true ), esc_html( $label ) ) . WPCPM_UI::cell( array( 'label' => $label ), $html, $empty ? 'empty' : '' ) . WPCPM_UI::row_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The shared parts escape labels; values are escaped above.
			return;
		}

		printf( '<tr class="wpcpm-mentee__row%s">', $empty ? ' is-empty' : '' );

		// `icon_html` for a row whose icon depends on its value - the contribution team's
		// changes with the team, and is a question mark when none is chosen. `icon` is the
		// fixed case, a key into WPCPM_Icons.
		$icon = isset( $field['icon_html'] )
			? (string) $field['icon_html']
			: ( isset( $field['icon'] ) ? WPCPM_Icons::svg( $field['icon'] ) : '' );

		printf(
			'<th scope="row" data-label="%1$s"><span class="wpcpm-mentee__label">%2$s%3$s</span></th>',
			esc_attr__( 'Field', 'wpcredits-program-manager' ),
			$icon, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG from WPCPM_Icons; kses would lowercase viewBox and break it.
			esc_html( $label )
		);

		printf( '<td class="wpcpm-mentee__value" data-label="%s">', esc_attr__( 'Value', 'wpcredits-program-manager' ) );

		if ( $empty ) {
			printf(
				'<span class="wpcpm-mentee__missing">%s</span>',
				esc_html__( 'Not set', 'wpcredits-program-manager' )
			);
		} elseif ( '' !== $html ) {
			echo wp_kses_post( $html );
		} elseif ( '' !== $url ) {
			printf(
				'<a href="%1$s"%2$s>%3$s</a>',
				esc_url( $url ),
				$external ? ' target="_blank" rel="noopener noreferrer"' : '',
				esc_html( $value )
			);
		} else {
			echo esc_html( $value );
		}

		echo '</td>';
		echo '</tr>';
	}

	/**
	 * A standalone notice, optionally with an action link.
	 *
	 * @param string $message     Message text.
	 * @param string $action_url  Optional action URL.
	 * @param string $action_text Optional action label.
	 * @param bool   $escape      Whether to escape the message. Pass false only for
	 *                              markup this class built itself.
	 * @return string
	 */
	private static function notice( $message, $action_url = '', $action_text = '', $escape = true ) {
		$html = '<div class="wpcpm-dashboard wpcpm-dashboard--notice"><p>' . ( $escape ? esc_html( $message ) : wp_kses( $message, array( 'a' => array( 'href' => array() ) ) ) ) . '</p>';

		if ( $action_url && $action_text ) {
			$html .= '<p><a class="wpcpm-button" href="' . esc_url( $action_url ) . '">' . esc_html( $action_text ) . '</a></p>';
		}

		return WPCPM_Dashboard_Frame::notice( self::FRAME_PAGE, self::title(), $html . '</div>' );
	}

	/**
	 * The current front-end URL, for login redirects.
	 *
	 * @return string
	 */
	private static function current_url() {
		$page_id = (int) get_option( self::OPT_PAGE );

		if ( $page_id && get_post_status( $page_id ) ) {
			return (string) get_permalink( $page_id );
		}

		return home_url( '/' );
	}

	/**
	 * Create the mentor page if it is missing, and gate it to Mentor level.
	 *
	 * @return int Page ID, or 0 on failure.
	 */
	public static function ensure_page() {
		$page_id = (int) get_option( self::OPT_PAGE );

		if ( $page_id ) {
			$existing = get_post( $page_id );
			if ( $existing instanceof WP_Post && 'trash' !== $existing->post_status ) {
				self::gate_page( $page_id );

				return $page_id;
			}
		}

		$existing = get_page_by_path( 'mentor-dashboard' );

		if ( $existing instanceof WP_Post ) {
			update_option( self::OPT_PAGE, $existing->ID, false );
			self::gate_page( $existing->ID );

			return $existing->ID;
		}

		$page_id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => __( 'Mentor Report Card', 'wpcredits-program-manager' ),
				'post_name'    => 'mentor-dashboard',
				'post_content' => '<!-- wp:' . self::BLOCK . ' /-->',
			),
			true
		);

		if ( is_wp_error( $page_id ) || ! $page_id ) {
			return 0;
		}

		update_option( self::OPT_PAGE, (int) $page_id, false );
		self::gate_page( (int) $page_id );

		return (int) $page_id;
	}

	/**
	 * Restrict the mentor page to Mentor level.
	 *
	 * @param int $page_id Page ID.
	 */
	private static function gate_page( $page_id ) {
		// `metadata_exists()` and not the value: the access level is registered with a default
		// of `public`, which `get_post_meta()` returns for a page that has no row at all, so
		// asking the value would read a brand-new page as deliberately public and never gate it.
		// That is exactly how the Institution Dashboard first came up on the live site.
		if ( ! metadata_exists( 'post', $page_id, WPCPM_Content_Access::META_KEY ) ) {
			update_post_meta( $page_id, WPCPM_Content_Access::META_KEY, WPCPM_Roles::ROLE_MENTOR );
		}
	}

	/**
	 * The mentor page's permalink, if it exists.
	 *
	 * @return string
	 */
	public static function page_url() {
		$page_id = (int) get_option( self::OPT_PAGE );

		// Must be published, not merely existing: `get_post_status()` returns
		// 'trash' for a trashed page, which is truthy - and now that logins redirect
		// here, that would land every mentor on a 404.
		if ( ! $page_id || 'publish' !== get_post_status( $page_id ) ) {
			return '';
		}

		return (string) get_permalink( $page_id );
	}
}
