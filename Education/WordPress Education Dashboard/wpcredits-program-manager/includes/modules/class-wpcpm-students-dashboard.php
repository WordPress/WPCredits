<?php
/**
 * Students module - the student's own program page.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the page each student sees: their own program details, and the mentor
 * assigned to them with enough contact detail to actually reach them.
 *
 * One page for everyone, rendered against the logged-in user - the same shape as
 * the mentor page, and for the same reason: a per-student permalink would invite
 * reading somebody else's. Program managers can inspect any student's view via
 * `?wpcpm_student_view=<id>`.
 */
class WPCPM_Students_Dashboard {

	const SHORTCODE = 'wpcpm_student_dashboard';
	const BLOCK     = 'wpcpm/student-dashboard';
	const OPT_PAGE  = 'wpcpm_student_page_id';
	const STYLE     = 'wpcpm-student-dashboard';
	const SCRIPT    = 'wpcpm-student-feedback';

	/**
	 * Hooks.
	 */
	/**
	 * Option: which title revision has been applied to the page.
	 *
	 * A number, not a flag. It started as a flag, and that was wrong the first time the
	 * page was renamed twice: an install that had already run the migration was skipped
	 * for ever, so it kept a title two revisions old. Comparing a revision means each
	 * rename runs once and only once, however many there have been.
	 */
	const OPT_TITLE_FIXED = 'wpcpm_student_page_title_fixed';

	/**
	 * The user meta that held a student's own order of the modules (1.95.11 to the frame), which nothing reads now:
	 * kept for its name, which uninstall deletes.
	 */
	const META_MODULES = 'wpcpm_student_modules';

	/** The `wpcpm/cheer` Interactivity API store (`assets/js/cheer.js`): the climb's wapuu and confetti, and a graduate's. */
	const SCRIPT_CHEER = 'wpcpm/cheer';

	/** User meta: the record ID of the enrollment whose graduation the student has had their confetti for. */
	const META_CHEERED = 'wpcpm_graduation_cheered';

	/** The modules. The constants are the keys of the `wpcpm-module-<key>` anchors, so they never change. */
	const MODULE_START  = 'start';
	const MODULE_COURSE = 'course';
	const MODULE_FORMS  = 'forms';
	const MODULE_CALLS  = 'calls';
	const MODULE_TOOLS  = 'tools';
	const MODULE_TUTOR  = 'tutor';

	/** The views and the arguments their addresses carry. */
	const VIEW_ARG       = 'wpcpm_view';
	const VIEW_OVERVIEW  = 'overview';
	const VIEW_PROGRAM   = 'program';
	const VIEW_REPORT    = 'report';
	const VIEW_MENTOR    = 'mentor';
	const VIEW_AI_MENTOR = 'ai-mentor';
	const VIEW_EVENTS    = 'events';
	const VIEW_TOOLS     = 'tools';
	const VIEW_GUIDE     = 'guide';
	const VIEW_UPDATES   = 'updates';
	const FRAME_PAGE     = 'student';
	const STUDENT_ARG    = 'wpcpm_student_view';

	/** The page of the Report form view that holds the feedback forms, and the argument that names it; the report is the view's own address. */
	const PAGE_ARG      = 'wpcpm_page';
	const PAGE_FEEDBACK = 'feedback';

	/** The script that asks before typing that is not saved is left behind. */
	const SCRIPT_UNSAVED = 'wpcpm-unsaved';

	/** Card anchors, without `wpcpm-`, grouped by the view that draws them. */
	const VIEW_CARDS = array(
		'program'   => array( 'module-course' ),
		'report'    => array( 'report-form', 'module-forms', 'feedback' ),
		'mentor'    => array( 'calls', 'module-calls' ),
		'ai-mentor' => array( 'tutor', 'module-tutor' ),
		'events'    => array( 'sevents' ),
		'tools'     => array( 'tools', 'module-tools' ),
	);

	/**
	 * Answers kept for this request: the views, by student, viewer and management capability (view keys), and the
	 * list of students under `all-students` (WP_User objects).
	 *
	 * @var array<string, array<int, mixed>>
	 */
	private static $memo = array();

	/** The current title revision. Bump this whenever the page's title changes. */
	const TITLE_VERSION = 3;

	/**
	 * Page titles this plugin has shipped for the student page.
	 *
	 * Only a title the plugin itself created is ever replaced - anything a site has
	 * renamed by hand is theirs and is left alone. Every past title stays on this list,
	 * so a site on any earlier revision converges on the current one.
	 */
	const OLD_TITLES = array( 'My Programme', 'My Program', 'My Profile' );

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		// After `register`, and once only. `ensure_page()` sets a title when it *creates*
		// the page, so an install that predates a wording change keeps the old one for
		// ever - which is how "My Programme" survived the switch to American spelling.
		add_action( 'init', array( __CLASS__, 'maybe_rename_page' ), 20 );
		add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), 10, 3 );
		add_action( 'admin_init', array( __CLASS__, 'replace_admin_dashboard' ) );
	}

	/**
	 * Bring an existing page's title in line with the current wording.
	 *
	 * Runs at most once per site: the flag is written whatever the outcome, so a site
	 * that has deliberately renamed the page is not asked again on every request.
	 *
	 * The *slug* is deliberately untouched. It is `student-dashboard`, the theme matches
	 * its template on it, and renaming it would break that and every existing link.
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
				'post_title' => __( 'Student Report Card', 'wpcredits-program-manager' ),
			)
		);
	}

	/**
	 * Register the shortcode, block and stylesheet.
	 */
	public static function register() {
		// Depends on the mentor stylesheet on purpose. The two pages share a shell -
		// the identity header, the "view as" switcher, the detail tables, badges and
		// buttons - and defining that once means they cannot drift apart, and that a
		// theme styling one page has already styled the other.
		WPCPM_Mentors_Dashboard::register_assets();

		if ( ! wp_style_is( self::STYLE, 'registered' ) ) {
			wp_register_style(
				self::STYLE,
				WPCPM_PLUGIN_URL . 'assets/css/student.css',
				array( WPCPM_Mentors_Dashboard::STYLE ),
				WPCPM_VERSION
			);
		}

		// The surveys' only script. In the footer and with no dependencies: it reads rules out of
		// the markup and hides two questions, so nothing on the page waits for it.
		if ( ! wp_script_is( self::SCRIPT, 'registered' ) ) {
			wp_register_script(
				self::SCRIPT,
				WPCPM_PLUGIN_URL . 'assets/js/feedback.js',
				array(),
				WPCPM_VERSION,
				true
			);
		}

		// Beside the report and the feedback forms: a tab is a page of its own, so changing it would drop what was typed.
		if ( ! wp_script_is( self::SCRIPT_UNSAVED, 'registered' ) ) {
			wp_register_script( self::SCRIPT_UNSAVED, WPCPM_PLUGIN_URL . 'assets/js/unsaved.js', array(), WPCPM_VERSION, true );
		}

		// A script module on the Interactivity API, as the site's new front-end interactivity is built (owner, 6 Dec 2026).
		if ( function_exists( 'wp_register_script_module' ) ) {
			wp_register_script_module( self::SCRIPT_CHEER, WPCPM_PLUGIN_URL . 'assets/js/cheer.js', array( '@wordpress/interactivity' ), WPCPM_VERSION );
		}

		add_shortcode( self::SHORTCODE, array( __CLASS__, 'render' ) );

		$block_dir = WPCPM_PLUGIN_DIR . 'blocks/student-dashboard';

		if ( function_exists( 'register_block_type' ) && file_exists( $block_dir . '/block.json' ) ) {
			register_block_type( $block_dir, array( 'render_callback' => array( __CLASS__, 'render_block' ) ) );
		}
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
	 * Whether a user has program details of their own.
	 *
	 * Role or record link, for the same reason the mentor side does it: an account
	 * can be matched to an Airtable student record without holding the role.
	 *
	 * @param int|WP_User|null $user Optional user; defaults to the current user.
	 * @return bool
	 */
	public static function is_student( $user = null ) {
		$user = WPCPM_Roles::resolve_user( $user );

		if ( ! $user instanceof WP_User || ! $user->exists() ) {
			return false;
		}

		if ( WPCPM_Roles::user_has_role( $user, WPCPM_Roles::ROLE_STUDENT ) ) {
			return true;
		}

		return '' !== trim( (string) get_user_meta( $user->ID, WPCPM_Students_Sync::META_RECORD_ID, true ) );
	}

	/**
	 * Whether a user has a Student Report Card, as one place that asks says: the record's answer in site mode
	 * (`WPCPM_People_Gates`, the gate's row), `is_student()` otherwise. The guard is here once, so a suite that loads
	 * this dashboard alone goes on asking the old question.
	 *
	 * @param string           $gate A gate of `WPCPM_People_Gates`, `S1` to `S11`.
	 * @param int|WP_User|null $user Optional user; defaults to the current user.
	 * @return bool
	 */
	public static function card_gate( $gate, $user = null ): bool {
		return class_exists( 'WPCPM_People_Gates' ) && WPCPM_People_Gates::decides( $gate )
			? WPCPM_People_Gates::student( $gate, $user )
			: self::is_student( $user );
	}

	/**
	 * The view an address asks for, with old calendar addresses opening My mentor.
	 * An explicit but unknown view opens the Overview without inferring an old address.
	 *
	 * @return string A `VIEW_*` key.
	 */
	public static function asked_view(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view state.
		if ( isset( $_GET[ self::VIEW_ARG ] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- As above.
			$asked = is_scalar( $_GET[ self::VIEW_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::VIEW_ARG ] ) ) : '';

			return array_key_exists( $asked, self::VIEW_CARDS ) ? $asked : self::VIEW_OVERVIEW;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- As above.
		if ( isset( $_GET[ WPCPM_Call_Calendar::ARG_MONTH ] ) || isset( $_GET[ WPCPM_Call_Calendar::ARG_DAY ] ) ) {
			return self::VIEW_MENTOR;
		}

		return self::VIEW_OVERVIEW;
	}

	/**
	 * A view's address, with the Overview on the bare page. Arguments are encoded once,
	 * then the chosen student is added. Callers escape the result when printing it.
	 *
	 * @param string $view       A `VIEW_*` key.
	 * @param int    $student_id Student an Administrator is viewing, or 0 for the reader's own card.
	 * @param array  $args       Additional unencoded query arguments; empty or nonscalar values are omitted.
	 * @return string Unescaped address, or '' when the page is not published.
	 */
	public static function view_url( string $view = self::VIEW_OVERVIEW, int $student_id = 0, array $args = array() ): string {
		$url = self::page_url();

		if ( '' === $url ) {
			return '';
		}

		$query = array();

		if ( self::VIEW_OVERVIEW !== $view && array_key_exists( $view, self::VIEW_CARDS ) ) {
			$query[ self::VIEW_ARG ] = sanitize_key( $view );
		}

		foreach ( $args as $name => $value ) {
			// The view is the first argument's to name; an argument of the same name never replaces it.
			if ( self::VIEW_ARG !== (string) $name && is_scalar( $value ) && '' !== (string) $value ) {
				$query[ rawurlencode( (string) $name ) ] = rawurlencode( (string) $value );
			}
		}

		if ( $student_id > 0 ) {
			$query[ self::STUDENT_ARG ] = $student_id;
		}

		return array() === $query ? $url : (string) add_query_arg( $query, $url );
	}

	/**
	 * The view that draws a card, or the Overview for a card no view lists.
	 *
	 * @param string $card Card anchor without `wpcpm-`.
	 * @return string A `VIEW_*` key.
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
	 * A link to the view and anchor that hold a card, or an item inside it, on the page of the view it stands on.
	 *
	 * @param string $card       Card anchor without `wpcpm-`.
	 * @param int    $student_id Student an Administrator is viewing, or 0.
	 * @param string $item       An item id replacing the card anchor, or ''.
	 * @param array  $args       Query arguments as `view_url()` takes them.
	 * @return string Unescaped address, or '' when the page is not published.
	 */
	public static function view_card_url( string $card, int $student_id = 0, string $item = '', array $args = array() ): string {
		$item = (string) preg_replace( '/[^A-Za-z0-9_\-]/', '', $item );
		$page = 'feedback' === $card || 0 === strpos( $item, 'wpcpm-feedback' ) ? array( self::PAGE_ARG => self::PAGE_FEEDBACK ) : array();
		$url  = self::view_url( self::view_of( $card ), $student_id, $page + $args );

		if ( '' === $url ) {
			return '';
		}

		return $url . '#' . ( '' !== $item ? $item : 'wpcpm-' . sanitize_key( $card ) );
	}

	/**
	 * The student an Administrator's query names, validated through the card's own gate.
	 * Other readers never select somebody else's card.
	 *
	 * @return int Student account ID, or 0.
	 */
	public static function requested_student(): int {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			return 0;
		}

		$requested = WPCPM_Request::id( self::STUDENT_ARG );

		if ( ! $requested ) {
			return 0;
		}

		$student = get_user_by( 'id', $requested );

		return $student instanceof WP_User && self::card_gate( 'S4', $student ) ? (int) $student->ID : 0;
	}

	/**
	 * The student to carry on an Administrator's link, as the legacy return helper does.
	 *
	 * @param int $student_id The student whose card is being read.
	 * @return int Student ID for somebody else's card, or 0 for the reader's own.
	 */
	public static function managed_student( int $student_id ): int {
		return $student_id > 0 && get_current_user_id() !== $student_id && current_user_can( WPCPM_Roles::CAP_MANAGE ) ? $student_id : 0;
	}

	/**
	 * Views the reader may open, in menu order, without drawing their cards.
	 *
	 * @param WP_User $student    Whose card it is.
	 * @param WP_User $viewer     Who reads it.
	 * @param bool    $can_manage Whether the viewer may manage the program.
	 * @return string[] View keys.
	 */
	public static function views_for( WP_User $student, WP_User $viewer, bool $can_manage ): array {
		$key = 'views|' . (int) $student->ID . '|' . (int) $viewer->ID . '|' . ( $can_manage ? '1' : '0' );

		if ( isset( self::$memo[ $key ] ) ) {
			return self::$memo[ $key ];
		}

		$views = array( self::VIEW_OVERVIEW, self::VIEW_PROGRAM );

		if ( ! empty( WPCPM_Students_Sync::get_program( $student->ID ) ) ) {
			$views[] = self::VIEW_REPORT;
		}

		$views[] = self::VIEW_MENTOR;

		if ( WPCPM_Tutor::shows_card( $student, $viewer, $can_manage ) ) {
			$views[] = self::VIEW_AI_MENTOR;
		}

		if ( ( (int) $viewer->ID === (int) $student->ID && WPCPM_Sponsor_Event_List::shows( $viewer ) ) || self::shows_community( $student, $viewer, $can_manage ) ) {
			$views[] = self::VIEW_EVENTS;
		}

		// Tools and resources, at the address the sponsors' tools had, is everybody's, whether offers are open or not.
		$views[] = self::VIEW_TOOLS;

		self::$memo[ $key ] = $views;

		return $views;
	}

	/**
	 * Whether the reader sees the events of the WordPress community on this card. The guard is for the suites that load
	 * this dashboard alone.
	 *
	 * @param WP_User $student    Whose card it is.
	 * @param WP_User $viewer     Who reads it.
	 * @param bool    $can_manage Whether the viewer may manage the program.
	 * @return bool
	 */
	private static function shows_community( WP_User $student, WP_User $viewer, bool $can_manage ): bool {
		return class_exists( 'WPCPM_Community_Events_View' ) && WPCPM_Community_Events_View::shows( $student, $viewer, $can_manage );
	}

	/**
	 * The requested view while the reader may open it, otherwise the Overview.
	 *
	 * @param WP_User $student    Whose card it is.
	 * @param WP_User $viewer     Who reads it.
	 * @param bool    $can_manage Whether the viewer may manage the program.
	 * @return string A `VIEW_*` key.
	 */
	public static function view( WP_User $student, WP_User $viewer, bool $can_manage ): string {
		$asked = self::asked_view();

		return in_array( $asked, self::views_for( $student, $viewer, $can_manage ), true ) ? $asked : self::VIEW_OVERVIEW;
	}

	/**
	 * What the card says while no mentor is assigned, unescaped. It does not promise a mentor.
	 *
	 * @param bool $here Whether it stands on My mentor itself, which is then not named as another page.
	 * @return string
	 */
	public static function no_mentor_sentence( bool $here = false ): string {
		if ( $here ) {
			return sprintf(
				/* translators: %s: the program's email address. */
				__( 'No mentor is assigned to you yet. If an Administrator assigns you one, you see who it is here. To ask about a mentor, write to %s.', 'wpcredits-program-manager' ),
				WPCPM_Student_Registration_Form::CONTACT
			);
		}

		return sprintf(
			/* translators: %s: the program's email address. */
			__( 'No mentor is assigned to you yet. If an Administrator assigns you one, you see who it is under My mentor. To ask about a mentor, write to %s.', 'wpcredits-program-manager' ),
			WPCPM_Student_Registration_Form::CONTACT
		);
	}

	/**
	 * Whether a mentor's contact card names nobody.
	 *
	 * @param array $mentor The card, as `WPCPM_Students_Sync::get_mentor()` reads it.
	 * @return bool
	 */
	private static function names_nobody( array $mentor ): bool {
		return empty( $mentor['name'] ) && empty( $mentor['username'] );
	}

	/**
	 * What waits for the reader on the student's card, then what is good to know. On the student's own card a row that
	 * needs them is tagged "Waits" and counts; for anybody else it is neutral, tagged "With the student", and counts 0.
	 *
	 * @param WP_User $student    Whose card it is.
	 * @param WP_User $viewer     Who reads it.
	 * @param bool    $can_manage Whether the viewer may manage the program.
	 * @param int     $now        Unix time; 0 for the current time.
	 * @return array[] Each `key`, `card` (a card anchor without `wpcpm-`), `href`, `title`, `why`, `action`, `kind`, `tag`,
	 *                 `tone`, `count` and `markup`.
	 */
	public static function waiting_items( WP_User $student, WP_User $viewer, bool $can_manage, int $now = 0 ): array {
		$id      = (int) $student->ID;
		$now     = $now > 0 ? $now : time();
		$own     = (int) $viewer->ID === $id;
		$who     = $own ? 0 : $id;
		$program = WPCPM_Students_Sync::get_program( $id );
		$program = is_array( $program ) ? $program : array();
		$waits   = array();
		$known   = array();

		$wait = static function ( string $key, string $card, string $item, string $title, string $why, string $action ) use ( $own, $who ): array {
			return array(
				'key'    => $key,
				'card'   => $card,
				'href'   => self::view_card_url( $card, $who, $item ),
				'title'  => $title,
				'why'    => $why,
				'action' => $action,
				'kind'   => $own ? WPCPM_Report_Card_Frame::KIND_WAITS : WPCPM_Report_Card_Frame::KIND_NEUTRAL,
				'tag'    => $own ? __( 'Pending', 'wpcredits-program-manager' ) : __( 'With the student', 'wpcredits-program-manager' ),
				'tone'   => $own ? 'red' : '',
				'count'  => $own ? 1 : 0,
				'markup' => '',
			);
		};

		if ( WPCPM_Student_Checklist::applies( $student ) ) {
			$open = WPCPM_Student_Checklist::open_count( $student );

			if ( $open > 0 ) {
				$row          = $wait( 'checklist', 'checklist', 'wpcpm-checklist', __( 'Your first weeks', 'wpcredits-program-manager' ), WPCPM_Student_Checklist::summary( $student ), __( 'See the list', 'wpcredits-program-manager' ) );
				$row['count'] = $own ? $open : 0;
				$waits[]      = $row;
			}
		}

		foreach ( WPCPM_Student_Feedback::waiting_forms( $student, $program ) as $form ) {
			$waits[] = $wait( 'feedback-' . $form['key'], 'feedback', 'wpcpm-feedback-' . $form['key'], $form['title'], __( 'Unlocked and not sent yet.', 'wpcredits-program-manager' ), __( 'Open the form', 'wpcredits-program-manager' ) );
		}

		// These two ask for a beginning, so they are for a student who still has something ahead. One at Pending graduation
		// has no first call to book, but still needs the report form: the last feedback form moves a student there even while
		// nothing is saved in it, and without its answers they get no certificate code.
		$ahead  = empty( $program ) || ! self::over( $program );
		$report = $ahead || WPCPM_Program::STATUS_PENDING === trim( self::status_in( $program ) );

		if ( $report && ! empty( $program ) && ! WPCPM_Student_Checklist::report_started( $id ) ) {
			$waits[] = $wait( 'report-form', 'report-form', '', __( 'Start your report form', 'wpcredits-program-manager' ), __( 'Nothing is saved in it yet.', 'wpcredits-program-manager' ), __( 'Open the report form', 'wpcredits-program-manager' ) );
		}

		$mentor = WPCPM_Mentor_Calls::mentor_for_student( $id );

		if ( $ahead && $mentor instanceof WP_User && array() !== WPCPM_Mentor_Availability::slots( (int) $mentor->ID ) && array() === WPCPM_Mentor_Calls::for_student( $id, false ) ) {
			$waits[] = $wait( 'first-call', 'module-calls', '', __( 'Book your first call', 'wpcredits-program-manager' ), __( 'Your mentor has open times on the calendar.', 'wpcredits-program-manager' ), __( 'Book a call', 'wpcredits-program-manager' ) );
		}

		$plain = static function ( string $key, string $card, string $title, string $why, string $action ) use ( $who ): array {
			return array(
				'key'    => $key,
				'card'   => $card,
				'href'   => '' !== $action ? self::view_card_url( $card, $who ) : '',
				'title'  => $title,
				'why'    => $why,
				'action' => $action,
				'kind'   => WPCPM_Report_Card_Frame::KIND_NEUTRAL,
				'tag'    => '',
				'tone'   => '',
				'count'  => 0,
				'markup' => '',
			);
		};

		// The certificate code is there to read: the row says so and opens it in the report form, and never prints it.
		$code = WPCPM_Student_Report_Form::code_row( $id );

		if ( null !== $code ) {
			$known[] = array( 'href' => self::view_card_url( 'report-form', $who, $code['item'], $code['args'] ) ) + $plain( 'certificate-code', 'report-form', __( 'Your certificate code is ready', 'wpcredits-program-manager' ), '', __( 'See the code', 'wpcredits-program-manager' ) );
		}

		$zone   = WPCPM_Mentor_Availability::viewer_timezone( $id );
		$coming = array();

		foreach ( WPCPM_Mentor_Calls::for_student( $id, true ) as $call ) {
			$facts = WPCPM_Mentor_Calls::details( $call );

			if ( (int) $facts['start'] > $now && empty( $facts['is_group'] ) ) {
				$coming[] = $facts;
			}
		}

		usort(
			$coming,
			static function ( $a, $b ) {
				return (int) $a['start'] <=> (int) $b['start'];
			}
		);

		if ( array() !== $coming ) {
			$known[] = $plain( 'next-call', 'calls', __( 'Next call', 'wpcredits-program-manager' ), WPCPM_Mentor_Calls::format_range( (int) $coming[0]['start'], (int) $coming[0]['end'], $zone ), __( 'See the calls', 'wpcredits-program-manager' ) );
		}

		$sessions = array();
		$listed   = WPCPM_Group_Sessions::for_student( $id );

		foreach ( $listed as $session ) {
			if ( WPCPM_Group_Sessions::has_joined( $session->ID, $id ) ) {
				$facts = WPCPM_Mentor_Calls::details( $session );

				if ( (int) $facts['start'] > $now ) {
					$facts['id'] = (int) $session->ID;
					$sessions[]  = $facts;
				}
			}
		}

		usort(
			$sessions,
			static function ( $a, $b ) {
				return (int) $a['start'] <=> (int) $b['start'];
			}
		);

		foreach ( $sessions as $facts ) {
			$known[] = $plain( 'session-' . (int) $facts['id'], 'calls', __( 'Group session', 'wpcredits-program-manager' ), WPCPM_Mentor_Calls::format_range( (int) $facts['start'], (int) $facts['end'], $zone ), __( 'See the calls', 'wpcredits-program-manager' ) );
		}

		// Nobody is emailed about a new group session (1.123.160): each one the student could join is a row.
		foreach ( array() !== $listed ? WPCPM_Group_Sessions::to_join( $listed, $id ) : array() as $open ) {
			$when = WPCPM_Mentor_Calls::format_range( $open['start'], $open['end'], $zone );
			$row  = $plain(
				'join-' . $open['id'],
				'calls',
				'' !== $open['name']
					/* translators: %s: what the session is about, in the mentor's words. */
					? sprintf( __( 'Group session to join: %s', 'wpcredits-program-manager' ), $open['name'] )
					: __( 'Group session to join', 'wpcredits-program-manager' ),
				/* translators: %s: the day and time of the next session the student has not joined. */
				$open['series'] ? sprintf( __( 'A series. The next one you can join: %s.', 'wpcredits-program-manager' ), $when ) : $when,
				__( 'See the session', 'wpcredits-program-manager' )
			);

			$row['href'] = self::view_card_url( 'calls', $who, WPCPM_Group_Sessions::LIST_ID );
			$known[]     = $row;
		}

		if ( null === $mentor && empty( WPCPM_Students_Sync::get_mentor( $id ) ) ) {
			$known[] = $plain( 'no-mentor', 'module-calls', __( 'No mentor yet', 'wpcredits-program-manager' ), self::no_mentor_sentence(), '' );
		}

		if ( WPCPM_Student_Report_Form::hours_unlogged( $student, $program ) ) {
			$known[] = $plain( 'hours', 'module-course', __( 'No hours logged yet', 'wpcredits-program-manager' ), '', __( 'Log your hours', 'wpcredits-program-manager' ) );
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

			if ( class_exists( 'WPCPM_Sponsor_Tools' ) && WPCPM_Sponsor_Tools::enabled( WPCPM_Sponsor_Tools::AUDIENCE_STUDENTS ) ) {
				foreach ( WPCPM_Sponsor_Tools::offers_for( WPCPM_Sponsor_Tools::AUDIENCE_STUDENTS, $viewer ) as $offer ) {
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

		return array_merge( $waits, $known, $news );
	}

	/**
	 * How much waits in each view, for the menu's counts: the sum of `count` of the rows that wait, by the view that
	 * holds their card, and one more on the Overview while the quiet notice waits.
	 *
	 * @param WP_User $student    Whose card it is.
	 * @param WP_User $viewer     Who reads it.
	 * @param bool    $can_manage Whether the viewer may manage the program.
	 * @return array<string, int> View key to count.
	 */
	public static function waiting_by_view( WP_User $student, WP_User $viewer, bool $can_manage ): array {
		$counts = array();

		foreach ( self::waiting_items( $student, $viewer, $can_manage ) as $item ) {
			if ( WPCPM_Report_Card_Frame::KIND_WAITS !== $item['kind'] ) {
				continue;
			}

			$view            = self::view_of( (string) $item['card'] );
			$counts[ $view ] = ( isset( $counts[ $view ] ) ? $counts[ $view ] : 0 ) + (int) $item['count'];
		}

		if ( self::notice_lead( $student, $viewer )['waits'] ) {
			$counts[ self::VIEW_OVERVIEW ] = ( isset( $counts[ self::VIEW_OVERVIEW ] ) ? $counts[ self::VIEW_OVERVIEW ] : 0 ) + 1;
		}

		return $counts;
	}

	/**
	 * The quiet notice the calls module prints today, and whether it waits for this reader: the student, or somebody
	 * who may say the student has already talked with the program.
	 *
	 * @param WP_User $student Whose card it is.
	 * @param WP_User $viewer  Who reads it.
	 * @param int     $now     Unix time; 0 for the current time.
	 * @return array{markup:string,waits:bool} The markup is escaped by its builder.
	 */
	public static function notice_lead( WP_User $student, WP_User $viewer, int $now = 0 ): array {
		$markup = class_exists( 'WPCPM_Student_Flags' ) ? (string) WPCPM_Student_Flags::student_notice( $student, (int) $viewer->ID, $now ) : '';

		// Right after "We've already talked" the notice is its confirmation: shown, and waiting for nobody.
		$said  = '' !== $markup && WPCPM_Student_Flags::said_for( (int) $student->ID );
		$waits = '' !== $markup && ! $said && ( (int) $viewer->ID === (int) $student->ID || WPCPM_Student_Flags::may_say_talked( (int) $student->ID ) );

		return array(
			'markup' => $markup,
			'waits'  => $waits,
		);
	}

	/**
	 * Where the quiet notice is printed on the Overview, so its sentence is printed once: right after "We've already
	 * talked" the confirmation leads Waiting for you; while the notice waits for the reader it leads Waiting for you;
	 * for a reader who may not say it, it leads Good to know.
	 *
	 * @param WP_User $student Whose card it is.
	 * @param WP_User $viewer  Who reads it.
	 * @param int     $now     Unix time; 0 for the current time.
	 * @return array{waiting?:string,known?:string} Markup by group, escaped by its builder.
	 */
	private static function notice_leads( WP_User $student, WP_User $viewer, int $now = 0 ): array {
		$lead = self::notice_lead( $student, $viewer, $now );

		if ( '' === $lead['markup'] ) {
			return array();
		}

		if ( WPCPM_Student_Flags::said_for( (int) $student->ID ) ) {
			return array( 'waiting' => WPCPM_Student_Flags::said_line( (int) $viewer->ID === (int) $student->ID ) );
		}

		return array( ( $lead['waits'] ? 'waiting' : 'known' ) => $lead['markup'] );
	}

	/**
	 * The address of the student's course, the one `render_links()` opens: the course they are on, or for a student
	 * waiting to graduate the one they took.
	 *
	 * @param array   $program The student's cached program row.
	 * @param WP_User $student The student.
	 * @return string The address, or '' for a student with no course the site knows.
	 */
	private static function course_address( array $program, WP_User $student ): string {
		$status = ! empty( $program['status'] ) ? (string) $program['status'] : ( isset( $program['program'] ) ? (string) $program['program'] : '' );

		return (string) WPCPM_Program::course_url( WPCPM_Program::course_status( $status, $student->ID ) );
	}

	/** Forget this request's view answers between suite scenes. */
	public static function forget(): void {
		self::$memo = array();
	}

	/**
	 * The card's full name.
	 *
	 * @return string
	 */
	public static function title(): string {
		return __( 'Student Report Card', 'wpcredits-program-manager' );
	}

	/**
	 * Whether the reader is asked to choose a student rather than drawn one: the page's decision, and the menu's
	 * (`menu_args()`), so the two never differ. An Administrator whose address names nobody, who is not a student
	 * themselves, and with more than one student to choose from. With one, that one opens as before.
	 *
	 * @param WP_User $viewer     The person looking.
	 * @param bool    $can_manage Whether the viewer may manage the program.
	 * @return bool
	 */
	private static function choosing( WP_User $viewer, bool $can_manage ): bool {
		if ( ! $can_manage || 0 !== self::requested_student() || count( self::all_students() ) < 2 ) {
			return false;
		}

		// A manager who is no student of the program has no page of their own to open: `resolve_student()` would
		// fall to the first student on the list. Asking it, not the gate, keeps the one place that decides who is one.
		$own = self::resolve_student( $viewer, true );

		return ! ( $own instanceof WP_User && (int) $own->ID === (int) $viewer->ID );
	}

	/**
	 * The views a reader asked to choose a student is listed: the Overview alone, as on the Mentor Report Card, since
	 * every other view's address names nobody and would land on the same choice.
	 *
	 * @return string[] View keys.
	 */
	private static function choice_views(): array {
		return array( self::VIEW_OVERVIEW );
	}

	/**
	 * Each view's menu words and icon; Tools and resources has its own (`WPCPM_Resources::item()`).
	 *
	 * @return array<string, array{0:string,1:string}> View key to the words and the icon's key.
	 */
	private static function view_names(): array {
		return array(
			self::VIEW_OVERVIEW  => array( __( 'Overview', 'wpcredits-program-manager' ), 'home' ),
			self::VIEW_PROGRAM   => array( __( 'My programs', 'wpcredits-program-manager' ), 'profile' ),
			self::VIEW_REPORT    => array( __( 'Report form', 'wpcredits-program-manager' ), 'file' ),
			self::VIEW_MENTOR    => array( __( 'My mentor', 'wpcredits-program-manager' ), 'users' ),
			self::VIEW_AI_MENTOR => array( __( 'AI Mentor', 'wpcredits-program-manager' ), 'chat' ),
			self::VIEW_EVENTS    => array( __( 'Events', 'wpcredits-program-manager' ), 'calendar' ),
		);
	}

	/**
	 * The sentence under a view's title; the AI Mentor view has none, its card titles itself.
	 *
	 * @param string $view A `VIEW_*` key.
	 * @return string
	 */
	private static function view_lede( string $view ): string {
		switch ( $view ) {
			case self::VIEW_PROGRAM:
				return __( 'Your programs, past and current, then the course or the hours on record and your profile.', 'wpcredits-program-manager' );
			case self::VIEW_REPORT:
				return __( 'The report form and the feedback forms.', 'wpcredits-program-manager' );
			case self::VIEW_MENTOR:
				return __( 'The mentor, then the calendar to book a call.', 'wpcredits-program-manager' );
			case self::VIEW_EVENTS:
				return __( 'Events the program\'s sponsors host for students.', 'wpcredits-program-manager' );
			case self::VIEW_TOOLS:
				return WPCPM_Resources::lede();
		}

		return '';
	}

	/**
	 * The menu for a page of its own drawn in this page's frame: the Student guide and the program's updates for
	 * students. The same items and counts as the page's own for the same reader, with that page marked as where the
	 * reader is. A student's own page gets their own; an Administrator the student the address names, carried by the
	 * menu's links; an Administrator the page would ask to choose gets the views a student may have, without counts.
	 *
	 * @param string       $current The view being read, a `VIEW_*` key (`VIEW_GUIDE` or `VIEW_UPDATES` for the pages of their own).
	 * @param WP_User|null $student The student whose card it is, or null for the one the page would draw.
	 * @return array What `WPCPM_Dashboard_Frame::open()` takes.
	 */
	public static function menu_args( string $current, ?WP_User $student = null ): array {
		$viewer = wp_get_current_user();
		$manage = current_user_can( WPCPM_Roles::CAP_MANAGE );

		if ( ! $student instanceof WP_User ) {
			if ( self::choosing( $viewer, $manage ) ) {
				return self::frame_args( $current, null, self::choice_views(), array() );
			}

			$student = self::resolve_student( $viewer, $manage );
		}

		// A reader with no card is drawn the page's "nothing to show", so their menu has no view.
		if ( ! $student instanceof WP_User ) {
			return self::frame_args( $current, null, array(), array() );
		}

		return self::frame_args(
			$current,
			$student,
			self::views_for( $student, $viewer, $manage ),
			self::waiting_by_view( $student, $viewer, $manage )
		);
	}

	/**
	 * The menu: the reader's views in their order beside the count of what waits in each, in the frame's red tag, the
	 * Overview's the sum; then Program updates while students have one, and Tools and resources; under Help the Student guide, Start here
	 * while that page is published, and the program's Slack channel in the guide's own words with how to join it. The
	 * Ask box is the frame's. An Administrator's links keep the student they look at; a student's name none.
	 *
	 * @param string       $current    The view being read, a `VIEW_*` key, `VIEW_GUIDE` or `VIEW_UPDATES`.
	 * @param WP_User|null $student    Whose card it is, or null while none is chosen.
	 * @param string[]     $views      The reader's views.
	 * @param array        $counts     What waits in each view, `waiting_by_view()`.
	 * @return array What `WPCPM_Dashboard_Frame::open()` takes.
	 */
	private static function frame_args( string $current, ?WP_User $student, array $views, array $counts ): array {
		$managed = $student instanceof WP_User ? self::managed_student( (int) $student->ID ) : 0;
		$names   = self::view_names();
		$items   = array();

		foreach ( $views as $key ) {
			if ( ! isset( $names[ $key ] ) ) {
				continue;
			}

			// The Overview's count is everything that waits; a view's is what waits in it.
			$n = self::VIEW_OVERVIEW === $key ? (int) array_sum( $counts ) : ( isset( $counts[ $key ] ) ? (int) $counts[ $key ] : 0 );

			$items[] = WPCPM_Dashboard_Frame::item(
				$names[ $key ][0],
				self::view_url( $key, $managed ),
				$names[ $key ][1],
				array(
					'current' => $key === $current,
					'badge'   => WPCPM_Report_Card_Frame::badge( $n ),
					'tone'    => 'red',
				)
			);
		}

		// The program's updates for students, after the views: the newest one, with the student an Administrator is
		// looking at. Only while there is one.
		$newest = class_exists( 'WPCPM_Updates' ) ? WPCPM_Updates::posts( 1, 'student' ) : array();

		if ( ! empty( $newest ) ) {
			$items[] = WPCPM_Dashboard_Frame::item( __( 'Program updates', 'wpcredits-program-manager' ), self::keep_student( (string) get_permalink( $newest[0] ), $managed ), 'inbox', array( 'current' => self::VIEW_UPDATES === $current ) );
		}

		if ( in_array( self::VIEW_TOOLS, $views, true ) ) {
			$items[] = WPCPM_Resources::item( self::view_url( self::VIEW_TOOLS, $managed ), self::VIEW_TOOLS === $current );
		}

		$help = WPCPM_Resources::help(
			'student',
			array(
				'on_guide' => self::VIEW_GUIDE === $current,
				'keep'     => self::keeper( $managed ),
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
			'audience' => 'student',
		);
	}

	/**
	 * An address with the student an Administrator is looking at, or as it is for a student's own card.
	 *
	 * @param string $url     The address.
	 * @param int    $managed Student ID for somebody else's card, or 0.
	 * @return string Not escaped.
	 */
	private static function keep_student( string $url, int $managed ): string {
		return $managed > 0 ? (string) add_query_arg( self::STUDENT_ARG, $managed, $url ) : $url;
	}

	/**
	 * `keep_student()` for the rows of `WPCPM_Resources`.
	 *
	 * @param int $managed Student ID for somebody else's card, or 0.
	 * @return callable An address => the same with the student.
	 */
	private static function keeper( int $managed ): callable {
		return static function ( string $url ) use ( $managed ): string {
			return self::keep_student( $url, $managed );
		};
	}

	/**
	 * Render the page.
	 *
	 * @param array $atts Shortcode or block attributes.
	 * @return string
	 */
	public static function render( $atts = array() ) {
		$atts = shortcode_atts( array( 'title' => '' ), is_array( $atts ) ? $atts : array(), self::SHORTCODE );

		wp_enqueue_style( self::STYLE );
		wp_enqueue_script( self::SCRIPT );

		// A screenshot's Remove on the report form asks through forms.js, so the page loads it itself
		// and does not rely on the calendar for it. It registers the handle the way the calendar does:
		// whichever runs first wins and the handle stays one script. The enqueue sits above the early
		// returns, as it does on the other dashboards.
		if ( ! wp_script_is( 'wpcpm-forms', 'registered' ) ) {
			wp_register_script( 'wpcpm-forms', WPCPM_PLUGIN_URL . 'assets/js/forms.js', array(), WPCPM_VERSION, true );
		}

		wp_enqueue_script( 'wpcpm-forms' );

		if ( ! is_user_logged_in() ) {
			return self::notice(
				__( 'Log in to see your program details.', 'wpcredits-program-manager' ),
				wp_login_url( self::page_url() ? self::page_url() : home_url( '/' ) ),
				__( 'Log in', 'wpcredits-program-manager' )
			);
		}

		$viewer     = wp_get_current_user();
		$can_manage = current_user_can( WPCPM_Roles::CAP_MANAGE );

		// Asked to choose a student, or drawn one: `choosing()`, the one decision `menu_args()` asks too.
		$choosing = self::choosing( $viewer, $can_manage );
		$student  = $choosing ? null : self::resolve_student( $viewer, $can_manage );

		if ( ! $choosing && ! $student instanceof WP_User ) {
			return self::notice( self::no_card( $viewer, $can_manage ), '', '', false );
		}

		if ( $student instanceof WP_User ) {
			$view   = self::view( $student, $viewer, $can_manage );
			$views  = self::views_for( $student, $viewer, $can_manage );
			$counts = self::waiting_by_view( $student, $viewer, $can_manage );
		} else {
			// No student, so no card's counts: the views a student may have, the Overview current.
			$view   = self::VIEW_OVERVIEW;
			$views  = self::choice_views();
			$counts = array();
		}

		$menu = self::frame_args( $view, $student, $views, $counts );

		// The Report Cards enter their surface of the shared parts, which WPCPM_UI::LIVE turns on.
		WPCPM_UI::enter( 'report-cards' );

		try {
			ob_start();

			WPCPM_Dashboard_Frame::open( $menu );

			echo '<div class="wpcpm-dashboard wpcpm-student wpcpm-student--' . esc_attr( $view ) . esc_attr( WPCPM_UI::root_class() ) . '">';

			// The reader's own language, never the student's being looked at: in the frame's bar, or in the theme's header.
			// With neither it stands at the top of the page; never twice.
			if ( ! WPCPM_Dashboard_Frame::owns_page( self::FRAME_PAGE ) ) {
				WPCPM_Language::picker( $viewer );
			}

			// As on the Mentor Report Card: the setup screen is in wp-admin, and a student has no
			// reason to go there, so the invitation comes to them. The reader's own account, never
			// the student being viewed.
			WPCPM_Two_Factor::prompt( wp_get_current_user() );

			if ( ! empty( $atts['title'] ) ) {
				echo '<h2 class="wpcpm-student__title">' . esc_html( $atts['title'] ) . '</h2>';
			}

			if ( ! $student instanceof WP_User ) {
				// The choice is the whole main area: no view is drawn.
				self::render_choice();
			} else {
				$viewing = '';

				if ( $can_manage ) {
					$viewing = self::prepare_viewing( $student, $view );

					// Both stand in the head's first row. Without the switcher's row the link keeps its line over the head.
					if ( '' === $viewing ) {
						self::render_enrollment_link( $student );
					} else {
						$url     = self::enrollment_url( $student );
						$viewing = '' === $url ? $viewing : WPCPM_UI::head_row_tools( __( 'Open the enrollment card', 'wpcredits-program-manager' ), $url, $viewing );
					}
				}

				self::render_view( $view, $student, $viewer, $can_manage, $viewing );
			}

			echo '</div>';

			WPCPM_Dashboard_Frame::close();
		} finally {
			WPCPM_UI::leave();
		}

		return (string) ob_get_clean();
	}

	/**
	 * The choice an Administrator with no student chosen is drawn, in the frame `render()` opens over the views a
	 * student may have: the head, "Choose a student" and one sentence, then the switcher, which keeps the view asked
	 * for, so the student chosen opens on it. No card is drawn and nothing is read for a student.
	 */
	private static function render_choice(): void {
		ob_start();
		self::render_switcher( null, self::asked_view() );
		$switcher = (string) ob_get_clean();

		$markup = WPCPM_Report_Card_Frame::choice(
			self::FRAME_PAGE,
			self::title(),
			__( 'Choose a student', 'wpcredits-program-manager' ),
			__( 'Pick the student whose page you want to see. Only Administrators see this.', 'wpcredits-program-manager' ),
			$switcher
		);
		echo $markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the frame's own drawing.
	}

	/**
	 * Where an old anchor-only link goes on the Student Report Card: every card of `VIEW_CARDS` whose view the
	 * reader may open (including `wpcpm-module-calls`, sent by earlier reminders, to My mentor), plus each feedback
	 * form (`wpcpm-feedback-<key>`) of the student's forms to the Feedback page of Report form, keeping the student an
	 * Administrator is looking at.
	 *
	 * @param string[] $views   The reader's views, `views_for()`.
	 * @param int      $managed The student an Administrator is looking at, or 0 for the reader's own card.
	 * @param array    $program The student's cached program row.
	 * @return array<string, string> Anchor to view address, unescaped, in `VIEW_CARDS` order.
	 */
	private static function anchor_views( array $views, int $managed, array $program ): array {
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

			if ( self::VIEW_REPORT === $view ) {
				$feedback = self::view_url( $view, $managed, array( self::PAGE_ARG => self::PAGE_FEEDBACK ) );

				$map['wpcpm-feedback'] = $feedback;

				foreach ( WPCPM_Student_Feedback::forms_for( $program ) as $key ) {
					$map[ 'wpcpm-feedback-' . sanitize_key( (string) $key ) ] = $feedback;
				}
			}
		}

		return $map;
	}

	/**
	 * One view: its head, then its cards. Each module is drawn through `render_module()` with no arrows, so every
	 * `wpcpm-module-<key>` anchor stays on the view that holds it.
	 *
	 * @param string  $view       The view to draw, a `VIEW_*` key the reader may open.
	 * @param WP_User $student    The student whose card it is.
	 * @param WP_User $viewer     The reader.
	 * @param bool    $can_manage Whether the reader may manage the program.
	 * @param string  $viewing    The Administrator's compact Viewing as student control for the head's first row, or ''.
	 */
	private static function render_view( string $view, WP_User $student, WP_User $viewer, bool $can_manage, string $viewing = '' ): void {
		$program = WPCPM_Students_Sync::get_program( $student->ID );
		$frozen  = class_exists( 'WPCPM_People_Freeze' ) ? WPCPM_People_Freeze::card_line( $viewer ) : '';

		// On every view: it opens the card a link lands on, and the closed row that holds an answer the browser refuses.
		if ( class_exists( 'WPCPM_Dashboard_Card' ) ) {
			WPCPM_Dashboard_Card::enqueue_opener();
		}

		if ( self::VIEW_OVERVIEW === $view ) {
			// A refused save can return here when there is no report view for the student yet.
			if ( 'report-no-record' === WPCPM_Flash::peek( 'report' ) ) {
				$message = WPCPM_Student_Report_Form::message( WPCPM_Student_Report_Form::status() );
				echo WPCPM_Dashboard_Card::message( $message[0], $message[1], 'wpcpm-calls__message' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The shared message escapes its words.
			}

			$facts  = array();
			$data   = self::overview_data( $program, $student );
			$report = self::overview_report( $program, $student );
			$own    = (int) $student->ID === (int) $viewer->ID;
			$name   = trim( (string) $student->display_name );
			$name   = '' !== $name ? $name : (string) $student->user_login;
			$first  = trim( (string) get_user_meta( $student->ID, 'first_name', true ) );
			$first  = self::overview_name_words( '' !== $first ? $first : $name );
			$email  = ! empty( $program['email'] ) ? (string) $program['email'] : (string) $student->user_email;
			$photo  = WPCPM_Mentors_Dashboard::avatar_url( isset( $program['username'] ) ? $program['username'] : '', $email, 96 );

			if ( '' !== $frozen ) {
				$facts[] = $frozen;
			}

			// The head's one primary action opens the course, while the student has one.
			$actions = array();
			$course  = self::course_address( $program, $student );

			if ( '' !== $course ) {
				$actions[] = WPCPM_UI::button(
					array(
						'kind'   => 'primary',
						'href'   => $course,
						'label'  => $own ? __( 'Open your course', 'wpcredits-program-manager' ) : __( 'Open the course', 'wpcredits-program-manager' ),
						'target' => '_blank',
						'rel'    => 'noopener noreferrer',
						'side'   => 'front',
					)
				);
			}

			$hours_url = ! empty( $report['hours'] ) ? self::view_card_url( 'module-course', self::managed_student( $student->ID ), 'wpcpm-module-' . self::MODULE_COURSE ) : '';

			// No address while the card's page is not published: then no action, never a submit button outside a form.
			if ( '' !== $hours_url ) {
				$actions[] = WPCPM_UI::button(
					array(
						'kind'  => 'secondary',
						'href'  => $hours_url,
						'label' => __( 'Log hours', 'wpcredits-program-manager' ),
						'side'  => 'front',
					)
				);
			}

			$next   = self::overview_next( $report, $program, $student );
			$climb  = self::overview_climb( $report, $program, $next );
			$markup = WPCPM_Report_Card_Frame::head(
				array(
					'frame_page' => self::FRAME_PAGE,
					'page_title' => self::title(),
					'title_html' => WPCPM_UI::breakable( $name ),
					'photo'      => WPCPM_Report_Card_Frame::face( $name, $photo, 96 ),
					'lede'       => self::overview_lede( $data, $first, $own ),
					'facts'      => $facts,
					'actions'    => $actions,
					'climb'      => $climb,
					'viewing'    => $viewing,
				)
			);
			echo $markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the frame's own drawing.

			if ( '' !== $climb ) {
				self::enqueue_cheer();
			}

			if ( $own ) {
				echo self::graduation_cheer( $student, $program ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup.
			}

			$markup = self::overview_figures( $data, $report, $next, $student );
			echo $markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The shared figures escape their words.

			$items          = self::waiting_items( $student, $viewer, $can_manage );
			$leads          = self::notice_leads( $student, $viewer );
			$leads['known'] = ( $leads['known'] ?? '' ) . WPCPM_Report_Card_Frame::times_line( $items, (int) $student->ID, $own ? 'own' : 'student' );
			$markup         = WPCPM_Report_Card_Frame::groups( self::FRAME_PAGE, $items, $leads );
			echo $markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the frame's own drawing.

			// The first weeks' checklist, while it applies: the "See the list" row points at it on this page.
			self::render_modules( array( self::MODULE_START ), $program, $student, $viewer, $can_manage );

			// Last, under what a graduate came for. class_exists(): the suites that load this card alone do not load the form.
			if ( class_exists( 'WPCPM_Mentor_Application_Form' ) ) {
				echo WPCPM_Mentor_Application_Form::graduate_card( $student, $viewer ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built of the shared parts, which escape every value they print.
			}

			// An old link names only an anchor on the bare page, which is now this view: the map sends it on.
			$views = self::views_for( $student, $viewer, $can_manage );

			if ( class_exists( 'WPCPM_Institutions_Dashboard' ) ) {
				echo WPCPM_Institutions_Dashboard::anchor_views_script( $views, '', self::anchor_views( $views, self::managed_student( $student->ID ), $program ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON encoded with JSON_HEX_TAG and JSON_HEX_AMP by anchor_views_script().
			}

			return;
		}

		$names = self::view_names();
		$lede  = self::VIEW_MENTOR === $view && self::names_nobody( WPCPM_Students_Sync::get_mentor( $student->ID ) ) ? '' : self::view_lede( $view );
		// The tabs under the title say which events are there.
		$lede = self::VIEW_EVENTS === $view && self::shows_community( $student, $viewer, $can_manage ) ? '' : $lede;

		$keep   = self::keeper( self::managed_student( (int) $student->ID ) );
		$tools  = self::VIEW_TOOLS === $view ? (string) $keep( self::view_url( self::VIEW_TOOLS ) ) : '';
		$markup = self::VIEW_TOOLS === $view && '' !== WPCPM_Tools_Page::opened()
			? WPCPM_Tools_Page::head( WPCPM_Report_Card_Frame::page_name( self::FRAME_PAGE, self::title() ), $tools, $viewing )
			: WPCPM_Report_Card_Frame::head(
				array(
					'frame_page' => self::FRAME_PAGE,
					'page_title' => self::title(),
					'title_html' => esc_html( self::VIEW_TOOLS === $view ? WPCPM_Resources::title() : ( $names[ $view ][0] ?? '' ) ),
					'lede'       => $lede,
					'viewing'    => $viewing,
				)
			);
		echo $markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the frame's own drawing.

		// While the record is frozen for the move, one line says that everything can be read and until when saving
		// waits. It is a block of the card's own, so it takes the card's inset and its hairline at every width, with the
		// line in the card's note voice. The class is release 2's, and the files that load this card alone may not
		// load it.
		if ( '' !== $frozen ) {
			echo '<div class="wpcpm-student__section wpcpm-student__section--frozen"><p class="wpcpm-student__note">' . esc_html( $frozen ) . '</p></div>';
		}

		switch ( $view ) {
			case self::VIEW_PROGRAM:
				// Unconditional: the section owns the student's own identity card, so it has to render even when there is
				// no program data yet, or a student waiting on their first sync sees a page with nobody on it.
				// Programs, then the course or the hours of the current one, then the profile: what the student is in,
				// what they do in it, then the reference rows (owner, 15 Dec 2026). Two grids around the module, as the
				// module is never placed into one; only the first block after the head takes the frame's room under it.
				echo '<div class="wpcpm-student__grid">';
				self::render_programs( $program, $student );
				echo '</div>';
				self::render_modules( array( self::MODULE_COURSE ), $program, $student, $viewer, $can_manage );
				echo '<div class="wpcpm-student__grid">';
				self::render_program( $program, $student, $viewer );
				echo '</div>';
				break;

			case self::VIEW_REPORT:
				wp_enqueue_script( self::SCRIPT_UNSAVED );
				echo self::report_pages( $student ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::pages().
				self::render_modules( array( self::MODULE_FORMS ), $program, $student, $viewer, $can_manage );
				break;

			case self::VIEW_MENTOR:
				self::render_mentor( WPCPM_Students_Sync::get_mentor( $student->ID ), $student, $viewer );
				// The events list is the Events view's, so the calendar leaves it out here; the notice stays its lead.
				self::render_modules( array( self::MODULE_CALLS ), $program, $student, $viewer, $can_manage, false );
				break;

			case self::VIEW_AI_MENTOR:
				self::render_modules( array( self::MODULE_TUTOR ), $program, $student, $viewer, $can_manage );
				break;

			case self::VIEW_EVENTS:
				// With the events of the WordPress community on it, the page has a view for the program's own.
				if ( self::shows_community( $student, $viewer, $can_manage ) ) {
					echo WPCPM_Community_Events_View::page( $student, $viewer, $can_manage ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped as it is drawn.
				} elseif ( class_exists( 'WPCPM_Sponsor_Event_List' ) ) {
					WPCPM_Sponsor_Event_List::render( $student, WPCPM_Sponsor_Event_List::BACK_STUDENT );
				}
				break;

			case self::VIEW_TOOLS:
				// The sponsors' offers and the codes are the student's own, so on somebody else's card the module is empty.
				$offers = static function () use ( $program, $student, $viewer, $can_manage ): string {
					ob_start();
					self::render_modules( array( self::MODULE_TOOLS ), $program, $student, $viewer, $can_manage );

					return (string) ob_get_clean();
				};

				echo WPCPM_Resources::page( 'student', $viewer, (int) $viewer->ID === (int) $student->ID, $keep, $offers, '', $tools ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the class; the module escapes what it interpolates.
				break;
		}
	}

	/**
	 * The recorded facts used by the Overview's head and figures.
	 *
	 * @param array   $program The student's program row.
	 * @param WP_User $student The student whose record is read.
	 * @return array
	 */
	private static function overview_data( array $program, WP_User $student ): array {
		$status = ! empty( $program['status'] ) ? (string) $program['status'] : (string) ( $program['program'] ?? '' );
		$hours  = WPCPM_Mentors_Dashboard::logged_count( $program, $student );
		$start  = self::overview_date( (string) ( $program['start'] ?? '' ) );
		$end    = self::overview_date( (string) ( $program['end'] ?? '' ) );
		$days   = null !== $end ? (int) current_datetime()->setTime( 0, 0 )->diff( $end )->format( '%r%a' ) : null;

		// A program that is over has no days left, whatever its end date says: a student can graduate before it.
		if ( 'Graduate' === trim( $status ) || self::ended( $status ) ) {
			$days = null;
		}

		return array(
			'track'  => WPCPM_Program::is_track( $status ) ? WPCPM_Program::label( $status ) : '',
			'hours'  => is_numeric( $hours ) ? (int) $hours : null,
			'target' => WPCPM_Program::hours_target( $status ),
			'start'  => null !== $start ? self::overview_date_words( $start->getTimestamp() ) : '',
			'end'    => null !== $end ? self::overview_date_words( $end->getTimestamp() ) : '',
			'days'   => $days,
		);
	}

	/**
	 * Read a program date without turning a missing or invalid date into today.
	 *
	 * @param string $raw The ISO date from the program row.
	 * @return DateTimeImmutable|null
	 */
	private static function overview_date( string $raw ): ?DateTimeImmutable {
		$raw = substr( trim( $raw ), 0, 10 );

		if ( '' === $raw ) {
			return null;
		}

		$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $raw, wp_timezone() );

		return false !== $date && $date->format( 'Y-m-d' ) === $raw ? $date : null;
	}

	/**
	 * A whole date in the site's format and time zone, also safe in the head's plain text.
	 *
	 * @param int $time A timestamp.
	 * @return string
	 */
	private static function overview_date_words( int $time ): string {
		return str_replace( ' ', "\u{00a0}", wp_date( (string) get_option( 'date_format' ), $time, wp_timezone() ) );
	}

	/**
	 * Keep the shared name's break opportunities in a lede that accepts only plain text.
	 *
	 * @param string $name The person's name.
	 * @return string Plain text, escaped later by head().
	 */
	private static function overview_name_words( string $name ): string {
		return html_entity_decode( str_replace( '<wbr>', "\u{200b}", WPCPM_UI::breakable( $name ) ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * The head's sentence, with each clause supported by a recorded value.
	 *
	 * @param array  $data  The facts from overview_data().
	 * @param string $first The student's first name, or their display name.
	 * @param bool   $own   Whether the student is reading their own card.
	 * @return string
	 */
	private static function overview_lede( array $data, string $first, bool $own ): string {
		$line = '';

		if ( '' !== $data['track'] ) {
			$line = $own
				? sprintf(
					/* translators: %s: the track's name. */
					__( 'You are on the %s', 'wpcredits-program-manager' ),
					$data['track']
				)
				: sprintf(
					/* translators: 1: the student's first name, 2: the track's name. */
					__( '%1$s is on the %2$s', 'wpcredits-program-manager' ),
					$first,
					$data['track']
				);
		}

		if ( null !== $data['hours'] ) {
			$hours = $data['target'] > 0
				? sprintf(
					/* translators: 1: hours contributed, 2: the track's hours target. */
					_n( '%1$d of %2$d hour', '%1$d of %2$d hours', $data['target'], 'wpcredits-program-manager' ),
					$data['hours'],
					$data['target']
				)
				: sprintf(
					/* translators: %d: hours contributed. */
					_n( '%d hour contributed', '%d hours contributed', $data['hours'], 'wpcredits-program-manager' ),
					$data['hours']
				);

			if ( '' !== $line ) {
				/* translators: 1: the sentence naming the student's track, 2: their contributed hours. */
				$line = sprintf( __( '%1$s: %2$s', 'wpcredits-program-manager' ), $line, $hours );
			} else {
				$line = $own
					? sprintf(
						/* translators: %d: hours contributed. */
						_n( 'You have contributed %d hour', 'You have contributed %d hours', $data['hours'], 'wpcredits-program-manager' ),
						$data['hours']
					)
					: sprintf(
						/* translators: 1: the student's first name, 2: hours contributed. */
						_n( '%1$s has contributed %2$d hour', '%1$s has contributed %2$d hours', $data['hours'], 'wpcredits-program-manager' ),
						$first,
						$data['hours']
					);
			}
		}

		if ( null !== $data['days'] && $data['days'] >= 0 ) {
			$days = $own
				? sprintf(
					/* translators: 1: whole days remaining, 2: the internship's end date. */
					_n( '%1$d day before your internship ends on %2$s', '%1$d days before your internship ends on %2$s', $data['days'], 'wpcredits-program-manager' ),
					$data['days'],
					$data['end']
				)
				: sprintf(
					/* translators: 1: whole days remaining, 2: the internship's end date. */
					_n( '%1$d day before the internship ends on %2$s', '%1$d days before the internship ends on %2$s', $data['days'], 'wpcredits-program-manager' ),
					$data['days'],
					$data['end']
				);

			if ( '' === $line ) {
				return $own
					? sprintf(
						/* translators: %s: the days remaining and the internship's end date. */
						__( 'There are %s.', 'wpcredits-program-manager' ),
						$days
					)
					: sprintf(
						/* translators: 1: the student's first name, 2: the days remaining and end date. */
						__( '%1$s has %2$s.', 'wpcredits-program-manager' ),
						$first,
						$days
					);
			}

			if ( '' !== $data['track'] && null !== $data['hours'] ) {
				/* translators: 1: the student's track and contributed hours, 2: the days remaining and end date. */
				return sprintf( __( '%1$s, and %2$s.', 'wpcredits-program-manager' ), $line, $days );
			}

			/* translators: 1: the student's track or contributed hours, 2: the days remaining and end date. */
			return sprintf( __( '%1$s, with %2$s.', 'wpcredits-program-manager' ), $line, $days );
		}

		/* translators: %s: the student's track and/or contributed hours. */
		return '' !== $line ? sprintf( __( '%s.', 'wpcredits-program-manager' ), $line ) : '';
	}

	/**
	 * The figures whose data is on record, in the concepts' order.
	 *
	 * @param array   $data    The head's facts.
	 * @param array   $report  The report, as overview_report() reads it.
	 * @param array   $next    The row that comes next, as overview_next() names it.
	 * @param WP_User $student The student whose record is read.
	 * @return string Escaped markup.
	 */
	private static function overview_figures( array $data, array $report, array $next, WP_User $student ): string {
		$figures = array();

		if ( null !== $data['hours'] ) {
			$figure = array(
				'value' => $data['hours'],
				'label' => _n( 'hour contributed', 'hours contributed', $data['hours'], 'wpcredits-program-manager' ),
			);

			if ( $data['target'] > 0 ) {
				$figure['of']  = $data['target'];
				$figure['sub'] = sprintf(
					/* translators: 1: hours remaining, 2: the track's hours target. */
					__( '%1$d to go on this %2$d-hour track', 'wpcredits-program-manager' ),
					max( 0, $data['target'] - $data['hours'] ),
					$data['target']
				);
			} elseif ( '' !== $data['track'] ) {
				$figure['sub'] = __( 'no hours target on this track', 'wpcredits-program-manager' );
			}

			$figures[] = $figure;
		}

		if ( null !== $data['days'] ) {
			$figure = array(
				'value' => max( 0, $data['days'] ),
				'label' => _n( 'day left on the internship', 'days left on the internship', max( 0, $data['days'] ), 'wpcredits-program-manager' ),
			);

			if ( '' !== $data['start'] ) {
				/* translators: 1: the internship's start date, 2: its end date. */
				$figure['sub'] = sprintf( __( '%1$s to %2$s', 'wpcredits-program-manager' ), $data['start'], $data['end'] );
			}

			$figures[] = $figure;
		}

		$rows = self::overview_rows( $report, $next );

		if ( array() !== $rows ) {
			$figures[] = $rows;
		}

		if ( WPCPM_Mentor_Calls::mentor_for_student( $student->ID ) ) {
			$count = 0;
			$last  = 0;

			// for_student() reads live private bookings only, leaving canceled bookings in the trash out.
			foreach ( WPCPM_Mentor_Calls::for_student( $student->ID, false ) as $call ) {
				$facts = WPCPM_Mentor_Calls::details( $call );
				$start = (int) $facts['start'];

				if ( $start > 0 && $start < time() ) {
					++$count;
					$last = max( $last, $start );
				}
			}

			$figure = array(
				'value' => $count,
				'label' => _n( 'call with the mentor', 'calls with the mentor', $count, 'wpcredits-program-manager' ),
			);

			if ( $last ) {
				/* translators: %s: the most recent past call's date. */
				$figure['sub'] = sprintf( __( 'the last on %s', 'wpcredits-program-manager' ), self::overview_date_words( $last ) );
			}

			$figures[] = $figure;
		}

		if ( array() === $figures ) {
			return '';
		}

		/* translators: %s: today's date in the site's time zone. */
		$source = sprintf( __( 'As of %s.', 'wpcredits-program-manager' ), self::overview_date_words( current_datetime()->getTimestamp() ) );

		return WPCPM_Report_Card_Frame::figures( $figures, __( 'Student program figures', 'wpcredits-program-manager' ), $source );
	}

	/**
	 * Read the records, fields and values used by the form and its private hours_box() predicate.
	 *
	 * No form is rendered here: rendering can consume a pending save's message and kept input.
	 *
	 * @param array   $program The student's program row.
	 * @param WP_User $student The student whose answers are read.
	 * @return array The form's rows (`rows`, WPCPM_Student_Report_Form::rows()), none while the answers cannot be read;
	 *               whether the hours box is drawn (`hours`); and whether the report is an earlier enrollment's (`earlier`).
	 */
	private static function overview_report( array $program, WP_User $student ): array {
		$record       = WPCPM_Mentor_Calls::student_record( $student->ID );
		$hours_record = (string) ( $program['record_id'] ?? '' );
		$track        = WPCPM_Program::track( WPCPM_Program::course_status( (string) ( $program['program'] ?? '' ), $student->ID ) );
		$earlier      = false;

		if ( class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() ) {
			$record       = WPCPM_Student_Report_Form::shown_key( $student->ID );
			$hours_record = WPCPM_Student_Report_Form::enrollment_key( $student->ID );
			$earlier      = $hours_record !== $record;
			$enrollment   = '' !== $record ? WPCPM_People::enrollment( $record, WPCPM_People::SOURCE_RECORD ) : null;
			$track        = null !== $enrollment ? (string) $enrollment['track'] : '';
		}

		if ( '' === $record && '' === $hours_record ) {
			return array();
		}

		$fields = WPCPM_Student_Report_Form::fields( $track );

		if ( array() === $fields ) {
			return array();
		}

		$values       = '' !== $record ? WPCPM_Student_Report_Form::values( $record ) : null;
		$hours_values = null;

		if ( ! $earlier && '' !== $hours_record && isset( $fields['Hours'] ) ) {
			// The legacy hours box reads the program copy's key; the report can read a newer account key.
			$hours_values = $hours_record === $record ? $values : WPCPM_Student_Report_Form::values( $hours_record );
		}

		$rows = array();

		if ( is_array( $values ) ) {
			// As the form reads them: the files are the program row's count for the enrollment the card has chosen, and an
			// earlier one's own, whose hours stand in the form. Only while the site keeps no record are the pictures the
			// account's own map.
			$on_site = class_exists( 'WPCPM_People' ) && WPCPM_People::on_site();
			$files   = isset( $program['report_files'] ) && is_array( $program['report_files'] ) ? $program['report_files'] : array();
			$rows    = WPCPM_Student_Report_Form::rows(
				array_filter( $fields, 'is_array' ),
				$values,
				$on_site ? array() : WPCPM_Student_Report_Form::images( $student->ID ),
				$earlier ? WPCPM_Student_Report_Form::file_counts( $student->ID, $record ) : $files,
				$earlier
			);
		}

		return array(
			'rows'    => $rows,
			'hours'   => is_array( $hours_values ),
			'earlier' => $earlier,
		);
	}

	/**
	 * How many rows of the report form are done, counted as the form counts them over its rows.
	 *
	 * @param array $report The report, as overview_report() reads it.
	 * @param array $next   The row that comes next, as overview_next() names it.
	 * @return array One figure, or none when the form asks the student nothing or the answers cannot be read.
	 */
	private static function overview_rows( array $report, array $next ): array {
		$counted = array_filter(
			$report['rows'] ?? array(),
			static function ( $row ) {
				return $row['counted'];
			}
		);

		if ( array() === $counted ) {
			return array();
		}

		$done = count( array_keys( array_column( $counted, 'state' ), 'done', true ) );

		return array(
			'value'    => $done,
			'of'       => count( $counted ),
			'label'    => _n( 'row done in the report form', 'rows done in the report form', $done, 'wpcredits-program-manager' ),
			'sub'      => $next['words'],
			'sub_href' => $next['href'],
		);
	}

	/**
	 * The row of the report form that comes next, named as the form names it, and where it opens. None once the program is
	 * over for the student (over()), and none for an earlier enrollment opened on the card, which is there to read.
	 *
	 * @param array   $report  The report, as overview_report() reads it.
	 * @param array   $program The student's program row.
	 * @param WP_User $student The student.
	 * @return array `words` and `href`, both '' for none; `href` '' while the card's page is not published.
	 */
	private static function overview_next( array $report, array $program, WP_User $student ): array {
		$rows = $report['rows'] ?? array();
		$row  = array() === $rows || ! empty( $report['earlier'] ) || self::over( $program ) ? null : WPCPM_Student_Report_Form::next_row( $rows );

		return array(
			/* translators: %s: the heading of the next row the student has to do in the report form. */
			'words' => null !== $row ? sprintf( __( 'Next: %s', 'wpcredits-program-manager' ), $row['title'] ) : '',
			'href'  => null !== $row ? self::view_card_url( 'report-form', self::managed_student( $student->ID ), $row['id'] ) : '',
		);
	}

	/**
	 * Where the student stands in the program's steps, read from the rows of their report form.
	 *
	 * Each group with a row the student has to do is a step, in the form's order, and Graduate comes last. The current
	 * step is the one of the row that comes next (WPCPM_Student_Report_Form::next_row()); with none left, or once the
	 * student is Pending graduation or Graduated, it is Graduate. The rows are the ones both counts read, so they agree.
	 *
	 * @param array[] $rows     The form's rows, as WPCPM_Student_Report_Form::rows() answers them.
	 * @param bool    $finished Whether the student's status says the work is finished.
	 * @return array {
	 *     The steps, or an empty array when the form asks the student nothing in any group.
	 *
	 *     @type string[] $names   The steps' names, in order.
	 *     @type int      $current The current step, counted from 0.
	 *     @type string   $next    The heading of the next row to do, or ''.
	 * }
	 */
	public static function steps( array $rows, bool $finished = false ): array {
		$names = array();

		foreach ( $rows as $row ) {
			if ( $row['theirs'] && ! $row['optional'] && 'hours' !== $row['group'] ) {
				$names[ $row['group'] ] = (string) $row['section'];
			}
		}

		if ( array() === $names ) {
			return array();
		}

		$next = $finished ? null : WPCPM_Student_Report_Form::next_row( $rows );
		$at   = null !== $next ? array_search( $next['group'], array_keys( $names ), true ) : false;

		return array(
			'names'   => array_merge( array_values( $names ), array( __( 'Graduate', 'wpcredits-program-manager' ) ) ),
			'current' => false !== $at ? (int) $at : count( $names ),
			'next'    => false !== $at ? $next['title'] : '',
		);
	}

	/**
	 * Whether nothing comes next for a student, whatever their report form still holds: the work is finished, or the
	 * enrollment ended.
	 *
	 * @param array $program The student's program row.
	 * @return bool
	 */
	public static function over( array $program ): bool {
		$status = self::status_in( $program );

		return self::finished( $status ) || self::ended( $status );
	}

	/**
	 * The status a program row holds.
	 *
	 * @param array $program The student's program row.
	 * @return string
	 */
	private static function status_in( array $program ): string {
		return ! empty( $program['status'] ) ? (string) $program['status'] : (string) ( $program['program'] ?? '' );
	}

	/**
	 * Whether a status says the student's work is finished: Pending graduation or Graduated.
	 *
	 * @param string $status The student's status.
	 * @return bool
	 */
	public static function finished( string $status ): bool {
		return WPCPM_Program::STATUS_PENDING === trim( $status ) || 'Graduate' === trim( $status );
	}

	/**
	 * Whether the enrollment ended without graduating: no steps then, as the concepts of 10 Nov say ("A student who
	 * dropped out sees no climb: the card reads as a record"). The two statuses the cohort code treats as ended, and
	 * the one of a student who is not continuing, who has no next step either.
	 *
	 * @param string $status The student's status.
	 * @return bool
	 */
	public static function ended( string $status ): bool {
		return in_array( trim( $status ), array( 'Dropped out', 'Fail', 'Not moving forward' ), true );
	}

	/**
	 * One student's steps, for the mentor's table: the report read as the student's own Overview reads it.
	 *
	 * @param WP_User $student The student.
	 * @param string  $status  The student's status as the mentor's row has it.
	 * @return array The steps (steps()), or an empty array.
	 */
	public static function step_of( WP_User $student, string $status ): array {
		if ( self::ended( $status ) ) {
			return array();
		}

		$report = self::overview_report( WPCPM_Students_Sync::get_program( $student->ID ), $student );

		return self::steps( $report['rows'] ?? array(), self::finished( $status ) );
	}

	/**
	 * Load the `wpcpm/cheer` store, where WordPress has script modules (6.5 and later).
	 */
	private static function enqueue_cheer(): void {
		if ( function_exists( 'wp_enqueue_script_module' ) ) {
			wp_enqueue_script_module( self::SCRIPT_CHEER );
		}
	}

	/**
	 * The full-screen confetti a graduate gets the first time they open their own card after their status becomes
	 * Graduated (owner, 14 Dec 2026): the marker the `wpcpm/cheer` store sets off, printed once for each enrollment.
	 * The enrollment's record ID is kept, so the next look has none and another enrollment's graduation has its own.
	 * The caller draws it on the student's own card only, so an Administrator opening the card uses nothing up.
	 *
	 * @param WP_User $student The student, who is the reader.
	 * @param array   $program Their program row.
	 * @return string The marker, or ''.
	 */
	private static function graduation_cheer( WP_User $student, array $program ): string {
		$status = ! empty( $program['status'] ) ? (string) $program['status'] : (string) ( $program['program'] ?? '' );

		if ( 'Graduate' !== trim( $status ) ) {
			return '';
		}

		$key = ! empty( $program['record_id'] ) ? (string) $program['record_id'] : 'graduated';

		if ( (string) get_user_meta( $student->ID, self::META_CHEERED, true ) === $key ) {
			return '';
		}

		update_user_meta( $student->ID, self::META_CHEERED, $key );
		self::enqueue_cheer();

		return '<div class="wpcpm-cheer" data-wp-interactive="wpcpm/cheer" data-wp-init="callbacks.graduated" hidden></div>';
	}

	/**
	 * The climb beside the Overview's head: the steps, with the card's line saying what comes next.
	 *
	 * An earlier enrollment opened on the card has none: it is a record, and the steps are the current one's.
	 *
	 * @param array $report  The report, as overview_report() reads it.
	 * @param array $program The student's program row.
	 * @param array $next    The row that comes next, as overview_next() names it.
	 * @return string Markup, or ''.
	 */
	private static function overview_climb( array $report, array $program, array $next ): string {
		$status = self::status_in( $program );
		$steps  = self::ended( $status ) || ! empty( $report['earlier'] ) ? array() : self::steps( $report['rows'] ?? array(), self::finished( $status ) );

		if ( array() === $steps ) {
			return '';
		}

		if ( '' !== $next['words'] ) {
			$line = $next['words'];
		} elseif ( self::finished( $status ) ) {
			$line = WPCPM_Program::label( $status );
		} else {
			$line = __( 'Nothing is left to do in the report form.', 'wpcredits-program-manager' );
		}

		return WPCPM_Report_Card_Frame::climb( $steps['names'], $steps['current'], $line, $next['href'] );
	}

	/**
	 * Draw modules in their wrappers, with no arrows. A module with nothing to print is left out.
	 *
	 * @param string[] $keys       The modules, by key.
	 * @param array    $program    The student's cached program row.
	 * @param WP_User  $student    The student.
	 * @param WP_User  $viewer     The reader.
	 * @param bool     $can_manage Whether the reader is a program manager.
	 * @param bool     $events     Whether the calls module draws the sponsor events list.
	 */
	private static function render_modules( array $keys, array $program, WP_User $student, WP_User $viewer, bool $can_manage, bool $events = true ): void {
		foreach ( $keys as $key ) {
			ob_start();
			self::render_module_body( $key, $program, $student, $viewer, $can_manage, $events );
			$body = trim( (string) ob_get_clean() );

			if ( '' !== $body ) {
				self::render_module( $key, $body );
			}
		}
	}

	/**
	 * Whose details to show.
	 *
	 * @param WP_User $viewer     Logged-in user.
	 * @param bool    $can_manage Whether they may inspect others.
	 * @return WP_User|null
	 */
	private static function resolve_student( WP_User $viewer, $can_manage ) {
		// Only a manager may look at somebody else's page, so the argument is not even read
		// for anyone else.
		$requested = $can_manage ? self::requested_student() : 0;

		if ( $requested ) {
			$candidate = get_user_by( 'id', $requested );

			if ( $candidate instanceof WP_User ) {
				return $candidate;
			}
		}

		// Their own details first, so an administrator who is also a student is not
		// shown somebody else's.
		if ( self::card_gate( 'S4', $viewer ) ) {
			return $viewer;
		}

		if ( $can_manage ) {
			$students = self::all_students();

			return ! empty( $students[0] ) ? $students[0] : null;
		}

		return null;
	}

	/**
	 * Every account with program details.
	 *
	 * In site mode, the existing accounts that are the author of an enrollment of the list view at any state but
	 * Waiting for a decision and Spam, each once, by display name then ID: the accounts whose Student Report Card
	 * the page opens. Neither the Student role nor the stamp counts, and an enrollment held by an address alone has
	 * no account to list.
	 *
	 * @return WP_User[]
	 */
	private static function all_students() {
		// The choice, the student it resolves and the switcher each ask for this list in one request: read once.
		if ( ! isset( self::$memo['all-students'] ) ) {
			self::$memo['all-students'] = self::read_students();
		}

		return self::$memo['all-students'];
	}

	/**
	 * The list all_students() keeps for the request, read.
	 *
	 * @return WP_User[]
	 */
	private static function read_students() {
		if ( class_exists( 'WPCPM_People' ) && class_exists( 'WPCPM_People_Views' ) && WPCPM_People::on_site() ) {
			$list = WPCPM_People_Views::list_view();
			$ids  = array();

			foreach ( isset( $list['enrollments'] ) && is_array( $list['enrollments'] ) ? $list['enrollments'] : array() as $row ) {
				$state = is_array( $row ) && isset( $row['state'] ) && is_string( $row['state'] ) ? $row['state'] : '';
				$id    = is_array( $row ) && isset( $row['user_id'] ) ? (int) $row['user_id'] : 0;

				if ( $id > 0 && '' !== $state && ! in_array( $state, array( WPCPM_Enrollment_States::REGISTERED, WPCPM_Enrollment_States::SPAM ), true ) ) {
					$ids[ $id ] = $id;
				}
			}

			return self::accounts_in_order( array_values( $ids ) );
		}

		// Every account with a record, never a first page of them: the switcher offers this
		// list. Capped at 1000 until 1.117.3 (683 accounts carried a record on 28 Sep 2026),
		// the way the Students screen was capped at 500 until 1.117.1, where it hid 13 of 513
		// accounts with no trace.
		$users = get_users(
			array(
				'orderby'    => 'display_name',
				'order'      => 'ASC',
				'number'     => -1,
				'meta_query' => array(
					array(
						'key'     => WPCPM_Students_Sync::META_RECORD_ID,
						'compare' => 'EXISTS',
					),
				),
			)
		);

		return is_array( $users ) ? $users : array();
	}

	/**
	 * The existing accounts of some IDs, read into the cache at once, by display name then ID.
	 *
	 * @param int[] $ids Account IDs.
	 * @return WP_User[]
	 */
	private static function accounts_in_order( array $ids ) {
		if ( empty( $ids ) ) {
			return array();
		}

		cache_users( $ids );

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

	/**
	 * One module: its wrapper and the body `render()` has already built. A module whose body came out empty - a
	 * student whose program has not synced yet has no course to open - never reaches here, so nothing empty is drawn.
	 *
	 * @param string $key  Module key.
	 * @param string $body What the module's sections printed.
	 */
	private static function render_module( $key, $body ) {
		printf( '<div class="wpcpm-module wpcpm-module--%1$s" id="wpcpm-module-%1$s">', esc_attr( $key ) );

		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by the section renderers, each of which escapes what it prints.
		echo '</div>';
	}

	/**
	 * What each module holds.
	 *
	 * @param string  $key        Module key.
	 * @param array   $program    The student's cached program row.
	 * @param WP_User $student    The student.
	 * @param WP_User $viewer     The reader.
	 * @param bool    $can_manage Whether the reader is a program manager.
	 * @param bool    $events     Whether the calls module draws the sponsor events list.
	 */
	private static function render_module_body( $key, array $program, WP_User $student, WP_User $viewer, $can_manage, bool $events = true ): void {
		switch ( $key ) {
			case self::MODULE_START:
				// The first-week checklist: only for a new student while its switch is on, else nothing
				// is printed and the module is left out.
				if ( class_exists( 'WPCPM_Student_Checklist' ) ) {
					echo WPCPM_Student_Checklist::render( $student, $viewer ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by render(), which escapes every value it interpolates.
				}
				break;

			case self::MODULE_COURSE:
				// The course and the hours: what a student opens this page to reach. With no course
				// the module is the hours alone (TRACKS-3). A track's partners ride in whichever
				// section it draws, or in one of their own (1.114.0).
				if ( ! empty( $program ) ) {
					self::render_links( $program, $student );
				}
				break;

			case self::MODULE_FORMS:
				// The report form or the feedback forms, each on its page of the view.
				if ( ! empty( $program ) ) {
					self::render_report_form( $program, $student );
				}
				break;

			case self::MODULE_CALLS:
				// Spanning the card: a month calendar wants more width than half a card gives it,
				// and it splits into its own two columns, booked calls beside the picker. A student who
				// has gone quiet reads one paragraph first, with the button "We've already talked",
				// inside the section under its heading, where it has the section's inset and the
				// module's arrows are not over it (Release B, the trial's F1).
				WPCPM_Call_Calendar::render_student(
					$student,
					$can_manage,
					class_exists( 'WPCPM_Student_Flags' ) ? WPCPM_Student_Flags::student_notice( $student, (int) $viewer->ID ) : '',
					$events
				);
				break;

			case self::MODULE_TOOLS:
				// Tools from our sponsors (spec 6.5), at the end of Tools and resources: on the student's own card only, so
				// an Administrator on somebody else's card is never drawn an offer or a code. Guarded so this page
				// renders without the module - and then the module is not printed at all.
				if ( class_exists( 'WPCPM_Sponsor_Tools' ) && $viewer->ID === $student->ID ) {
					WPCPM_Sponsor_Tools::render( WPCPM_Sponsor_Tools::AUDIENCE_STUDENTS, $viewer );
				}
				break;

			case self::MODULE_TUTOR:
				// The AI Mentor (AI Mentor R3): the chat on the student's own card while they may chat; on a
				// manager's view of a student who is listed or has a message kept, one line with the count and
				// the link to the transcript, never the conversation; for anybody else, and while Need help? is
				// off, nothing, so the module is left out. Guarded as the sponsors' tools are. In the frame the view's
				// title names the module, so a manager's line stands under it as it is, with no heading of its own.
				if ( class_exists( 'WPCPM_Tutor' ) ) {
					echo WPCPM_Tutor::render_card( $student, $viewer, (bool) $can_manage ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by WPCPM_Tutor_Card, which escapes every value it prints.
				}
				break;
		}
	}

	/**
	 * A "view as" control for program managers.
	 *
	 * Drawn by `WPCPM_Dashboards`, the one form all four dashboards share: sorted A to Z, in one
	 * field that drops down, takes typing and narrows its list as the Administrator types. The form
	 * keeps the view being read, so an Administrator moving to another student stays on the same
	 * view. While no student is chosen `$current` is null and nothing is selected.
	 *
	 * @param WP_User|null $current Student being viewed, or null while none is chosen.
	 * @param string       $view    The view being read, a `VIEW_*` key.
	 */
	private static function render_switcher( ?WP_User $current, string $view = self::VIEW_OVERVIEW ) {
		$options = array();

		foreach ( self::all_students() as $student ) {
			$options[ (int) $student->ID ] = $student->display_name;
		}

		WPCPM_Dashboards::render_switcher(
			array(
				'id'      => 'wpcpm-student-switcher',
				'name'    => 'wpcpm_student_view',
				'options' => $options,
				'current' => $current instanceof WP_User ? (int) $current->ID : '',
				'label'   => __( 'Viewing as student', 'wpcredits-program-manager' ),
				'find'    => __( 'Find a student', 'wpcredits-program-manager' ),
				'none'    => __( 'No students match that search.', 'wpcredits-program-manager' ),
				'keep'    => self::VIEW_OVERVIEW !== $view ? array( self::VIEW_ARG => $view ) : array(),
				// The empty first option while no student is chosen.
				'blank'   => __( 'Choose a student', 'wpcredits-program-manager' ),
				'compact' => true,
			)
		);
	}

	/**
	 * Where the Administrators' link Open the enrollment card leads, once the site keeps the record: to the enrollment the
	 * card shows (`WPCPM_Student_Report_Form::shown_key()`), on the Administrator Dashboard's Students view. The link stands
	 * with the "Viewing as student" switcher, for Administrators alone. There is none until the Administrator Dashboard
	 * declares the Students view (`VIEW_STUDENTS`) and has an address of its own (`page_url()`), since until then the
	 * address would draw the dashboard's overview, or this card's own page; nor while the record is not the site's, or
	 * with no enrollment shown.
	 *
	 * @param WP_User $student The student whose card this is.
	 * @return string The address, or '' for no link.
	 */
	private static function enrollment_url( WP_User $student ): string {
		// Named as a string: the constant is declared by the task that builds the view, not yet.
		$view = WPCPM_Administrators_Dashboard::class . '::VIEW_STUDENTS';

		if ( ! class_exists( 'WPCPM_People' ) || ! WPCPM_People::on_site() || ! class_exists( 'WPCPM_Administrators_Dashboard' )
			|| ! defined( $view ) || '' === WPCPM_Administrators_Dashboard::page_url() ) {
			return '';
		}

		$key = WPCPM_Student_Report_Form::shown_key( $student->ID );

		if ( '' === $key ) {
			return '';
		}

		// The Students view's argument by its value, `wpcpm_enrollment`, which that task declares with the view.
		return (string) add_query_arg( 'wpcpm_enrollment', $key, WPCPM_Administrators_Dashboard::view_url( (string) constant( $view ) ) );
	}

	/**
	 * That link on a line of its own over the head, where the head has no row for it.
	 *
	 * @param WP_User $student The student whose card this is.
	 */
	private static function render_enrollment_link( WP_User $student ) {
		$url = self::enrollment_url( $student );

		if ( '' !== $url ) {
			printf( '<p class="wpcpm-student__note"><a href="%1$s">%2$s</a></p>', esc_url( $url ), esc_html__( 'Open the enrollment card', 'wpcredits-program-manager' ) );
		}
	}

	/**
	 * Draw or capture the Administrator's Viewing as student control for a student's card.
	 *
	 * While the Report Cards' surface is off (or another surface is drawing), it prints above the head and returns '';
	 * once `report-cards` is on and active, it returns the control's markup for the head's first row, where the
	 * enrollment link stands before it.
	 *
	 * @param WP_User $student The student whose card is open.
	 * @param string  $view    The view being read.
	 * @return string Markup for the head's first row, or ''.
	 */
	private static function prepare_viewing( WP_User $student, string $view ): string {
		if ( ! self::program_parts() ) {
			self::render_switcher( $student, $view );

			return '';
		}

		ob_start();
		self::render_switcher( $student, $view );

		return (string) ob_get_clean();
	}

	/**
	 * Whether the My program view draws on the shared parts.
	 *
	 * @return bool
	 */
	private static function program_parts(): bool {
		return class_exists( 'WPCPM_UI', false ) && WPCPM_UI::on() && 'report-cards' === WPCPM_UI::surface();
	}

	/**
	 * Open one block of the My program view, keeping the old section markup while the surface is off.
	 *
	 * @param string $title        Block heading.
	 * @param string $legacy_names Extra classes for the legacy section, with leading space.
	 * @param string $parts_names  Extra classes for the shared block, with leading space.
	 */
	private static function program_open( string $title, string $legacy_names = '', string $parts_names = '' ): void {
		if ( self::program_parts() ) {
			echo '<section class="wpcpm-ui-block wpcpm-student-program__block' . esc_attr( $parts_names ) . '">' . WPCPM_UI::heading( $title, 'h3' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared heading escapes its text.
		} else {
			echo '<section class="wpcpm-student__section' . esc_attr( $legacy_names ) . '">';
			echo '<h3 class="wpcpm-student__heading">' . esc_html( $title ) . '</h3>';
		}
	}

	/**
	 * Format an enrollment date range with each date wrapped in a non-breaking run so a range can break between dates.
	 *
	 * @param string $start Start date string.
	 * @param string $end   End date string.
	 * @param string $dates Formatted plain-text date range from format_dates().
	 * @return string Escaped markup, or '' when there are no dates.
	 */
	private static function program_dates_html( string $start, string $end, string $dates ): string {
		if ( '' === $dates ) {
			return '';
		}

		if ( function_exists( 'date_i18n' ) ) {
			$format = (string) get_option( 'date_format' );
			$from   = '' !== $start ? (string) date_i18n( $format, strtotime( $start ) ) : '';
			$to     = '' !== $end ? (string) date_i18n( $format, strtotime( $end ) ) : '';

			if ( '' !== $from && '' !== $to ) {
				/* translators: 1: start date, 2: end date. Joined by the word "to", not a hyphen: WordPress would texturize a spaced hyphen into an en dash once this renders on the page. */
				return sprintf( esc_html__( '%1$s to %2$s', 'wpcredits-program-manager' ), WPCPM_UI::whole( $from ), WPCPM_UI::whole( $to ) );
			}

			if ( '' !== $from ) {
				/* translators: %s: start date. */
				return sprintf( esc_html__( 'From %s', 'wpcredits-program-manager' ), WPCPM_UI::whole( $from ) );
			}

			if ( '' !== $to ) {
				/* translators: %s: end date. */
				return sprintf( esc_html__( 'Until %s', 'wpcredits-program-manager' ), WPCPM_UI::whole( $to ) );
			}
		}

		return WPCPM_UI::whole( $dates );
	}

	/**
	 * The programs list, the view's first block: every enrollment tracks_of() returns, in its order, including the
	 * drawn one. The shown enrollment, or the first row when none is shown, is the current item; every other one
	 * opens its Report form view while that view and its address are available. Names are plain text in every row:
	 * the course opens from My course, the block right under the list (owner, 15 Dec 2026), so a link on one name
	 * only repeated it. Without enrollments, the program array supplies one named row with its nonempty dates, and a
	 * pending tag when the shared Program field would badge its remembered course. No Open on that fallback row; no
	 * fallback list without a name, and no list without either source.
	 *
	 * @param array   $program Program details for the drawn enrollment, or the synced program off site mode.
	 * @param WP_User $student The student whose card this is.
	 */
	private static function render_programs( array $program, WP_User $student ) {
		$rows = class_exists( 'WPCPM_People' ) && WPCPM_People::on_site()
			? WPCPM_Student_Report_Form::tracks_of( $student->ID ) : array();
		$site = array() !== $rows;

		if ( ! $site && empty( $program ) ) {
			return;
		}

		$status = trim( ! empty( $program['status'] ) ? (string) $program['status'] : (string) ( $program['program'] ?? '' ) );
		$field  = WPCPM_Program::program_field( $status, $student->ID );
		$shown  = $site ? WPCPM_Student_Report_Form::shown_key( $student->ID ) : '';
		$names  = $site ? WPCPM_Program::labels() : array();
		$course = ! $site ? WPCPM_Program::course_status( $status, $student->ID ) : '';
		// The same decision as program_field(): a remembered course beside a different status needs its badge.
		$pending = ! $site && '' !== $course && $course !== $status;

		if ( ! $site ) {
			if ( '' === $field['value'] ) {
				return;
			}

			$rows = array( $program );
		}

		$first = true;
		$parts = self::program_parts();

		self::program_open( __( 'My programs', 'wpcredits-program-manager' ), '', ' wpcpm-student-program__list' );
		echo $parts ? WPCPM_UI::list_open( array( 'facts' => 'under' ) ) : '<ul class="wpcpm-student__programs">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static list opening markup.

		foreach ( $rows as $enrollment ) {
			$key    = isset( $enrollment['key'] ) && is_string( $enrollment['key'] ) ? $enrollment['key'] : '';
			$status = isset( $enrollment['status'] ) && is_scalar( $enrollment['status'] ) ? trim( (string) $enrollment['status'] ) : '';
			$name   = $site ? ( $names[ $status ] ?? $status ) : $field['value'];
			$state  = $site ? ( isset( $enrollment['state'] ) && is_string( $enrollment['state'] ) ? $enrollment['state'] : '' )
				: ( $pending ? WPCPM_Enrollment_States::PENDING : '' );
			$word   = $site || $pending ? WPCPM_Enrollment_States::words( $state ) : '';
			$start  = isset( $enrollment['start'] ) && is_scalar( $enrollment['start'] ) ? (string) $enrollment['start'] : '';
			$end    = isset( $enrollment['end'] ) && is_scalar( $enrollment['end'] ) ? (string) $enrollment['end'] : '';
			$dates  = WPCPM_Mentors_Dashboard::format_dates( $start, $end );
			$open   = $site && ( '' !== $shown ? $key === $shown : $first );
			$first  = false;
			$report = $site && ! $open && ! empty( $program )
				? self::view_url( self::VIEW_REPORT, self::managed_student( (int) $student->ID ), array( 'wpcpm_enrollment' => $key ) ) : '';

			if ( $parts ) {
				$dates_html = self::program_dates_html( $start, $end, $dates );
				$row        = WPCPM_UI::row(
					array(
						'name_html' => WPCPM_UI::breakable( $name ),
						'tag'       => '' !== $word ? array(
							'words' => $word,
							'tone'  => WPCPM_Enrollment_States::tone( $state ),
						) : null,
						'facts'     => '' !== $dates_html ? array( array( 'html' => $dates_html ) ) : array(),
						'actions'   => '' !== $report ? array(
							WPCPM_UI::button(
								array(
									'href'    => $report,
									'label'   => __( 'Open', 'wpcredits-program-manager' ),
									'context' => '' !== $dates ? $name . ', ' . $dates : $name,
									'kind'    => 'quiet',
									'side'    => 'front',
								)
							),
						) : array(),
					)
				);
				echo $open ? (string) preg_replace( '/^<li /', '<li aria-current="true" ', $row, 1 ) : $row; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared row escapes its values.
				continue;
			}

			echo '<li class="wpcpm-student__program"' . ( $open ? ' aria-current="true"' : '' ) . '>';
			echo '<span class="wpcpm-student__program-title"><span class="wpcpm-student__program-name">' . esc_html( $name ) . '</span>';

			if ( '' !== $word ) {
				echo ' ' . WPCPM_UI::tag( $word, WPCPM_Enrollment_States::tone( $state ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The shared tag escapes its text and tone.
			}

			echo '</span>';

			if ( '' !== $dates ) {
				echo '<span class="wpcpm-student__program-dates">' . esc_html( $dates ) . '</span>';
			}

			if ( '' !== $report ) {
				printf(
					'<a href="%1$s">%2$s<span class="screen-reader-text"> %3$s</span></a>',
					esc_url( $report ),
					esc_html__( 'Open', 'wpcredits-program-manager' ),
					esc_html( '' !== $dates ? $name . ', ' . $dates : $name )
				);
			}

			echo '</li>';
		}

		echo $parts ? WPCPM_UI::list_close() . '</section>' : '</ul></section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static list closing markup.
	}

	/**
	 * The student's own identity block.
	 *
	 * @param WP_User $student Student.
	 * @param array   $program Program details.
	 */
	private static function render_identity( WP_User $student, array $program ) {
		$username = isset( $program['username'] ) ? (string) $program['username'] : '';

		// The face beside the name, as the Report Card's other people are drawn: the first letter on the brand tint
		// with the photo over it. The photo is asked at twice the drawn size, from a fixed-size endpoint, so a
		// retina screen does not get a soft image.
		echo '<div class="wpcpm-student__card">';

		echo WPCPM_Report_Card_Frame::face( (string) $student->display_name, WPCPM_Mentors_Dashboard::avatar_url( $username, $student->user_email, 112 ), 56 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by the frame, which escapes every value it prints.

		echo '<div class="wpcpm-student__card-body">';
		// A paragraph, not a heading. It sits *inside* the section whose `<h3>` is directly
		// above it, and the `<h2>` it used to be would have nested a higher level inside a
		// lower one - which is a real outline error, not a styling preference.
		printf(
			'<p class="wpcpm-student__name">%s</p>',
			self::program_parts() ? WPCPM_UI::breakable( (string) $student->display_name ) : esc_html( $student->display_name ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WPCPM_UI::breakable() or esc_html().
		);
		echo '</div>';

		echo '</div>';
	}

	/**
	 * The student's profile: identity and personal details, with the empty notice until the program data arrives, and
	 * for a graduate the box that puts them on the Student Impact page.
	 *
	 * @param array        $program Program details.
	 * @param WP_User      $student The student whose page this is.
	 * @param WP_User|null $viewer  Who reads it; with none, no box.
	 */
	private static function render_program( array $program, WP_User $student, ?WP_User $viewer = null ) {
		$student_id = (int) $student->ID;
		$get        = static function ( $key ) use ( $program ) {
			return isset( $program[ $key ] ) ? (string) $program[ $key ] : '';
		};

		$username = $get( 'username' );
		$website  = $get( 'website' );
		$email    = '' !== $get( 'email' ) ? $get( 'email' ) : (string) $student->user_email;
		$team     = WPCPM_Mentors_Sync::resolve_stored( $get( 'team' ), 'teams' );
		$fields   = array(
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
				'value' => WPCPM_Mentors_Sync::resolve_stored( $get( 'institution' ), 'institutions' ),
			),
			array(
				'label' => __( 'WordPress.org', 'wpcredits-program-manager' ),
				'value' => '' !== $username ? '@' . $username : '',
				'url'   => '' !== $username ? 'https://profiles.wordpress.org/' . rawurlencode( $username ) . '/' : '',
				'icon'  => 'profile',
				// The student maintains this one, so the row carries its own editor.
			),
			array(
				'label'    => __( 'Email', 'wpcredits-program-manager' ),
				// Airtable's value when there is one, and the account's own otherwise -
				// about three in ten students have no email in the program records, and the
				// account they are reading this page from always has one.
				'value'    => '' !== $get( 'email' ) ? $get( 'email' ) : $student->user_email,
				'url'      => '' !== $email ? 'mailto:' . $email : '',
				// Not opened in a new tab: that leaves an empty one behind once the mail
				// client takes over.
				'external' => false,
				'icon'     => 'email',
				// No editor. A student's email is their account's, changed under their
				// WordPress profile, and writing it back to Airtable from here would put the
				// two out of step with no way to tell which is right.
			),
			array(
				'label' => __( 'Slack', 'wpcredits-program-manager' ),
				'value' => $get( 'slack' ),
				'url'   => $get( 'slack' ) ? WPCPM_Mentors_Dashboard::slack_url() : '',
				'icon'  => 'slack',
			),
			array(
				'label'     => __( 'Contribution teams', 'wpcredits-program-manager' ),
				'value'     => $team,
				'html'      => WPCPM_Contribution_Teams::links( $team ),
				'icon_html' => WPCPM_Contribution_Teams::label_icon( $team ),
			),
			array(
				'label' => __( 'Personal website', 'wpcredits-program-manager' ),
				'value' => '' !== $website ? preg_replace( '#^https?://#', '', untrailingslashit( $website ) ) : '',
				'url'   => WPCPM_Mentors_Dashboard::normalize_url( $website ),
				'icon'  => 'website',
			),
		);

		$parts = self::program_parts();

		self::program_open( __( 'My profile', 'wpcredits-program-manager' ), '', ' wpcpm-student-program__profile' );

		self::render_identity( $student, $program );

		// Nothing synced yet. The identity card above still stands, so the section is not
		// empty - and rendering the table here would draw eight rows of "Not set", which
		// looks like missing data rather than data that has not arrived.
		if ( empty( $program ) ) {
			$waiting = class_exists( 'WPCPM_People' ) && WPCPM_People::on_site()
				? __( 'Your program details are not here yet. They appear here once you are enrolled.', 'wpcredits-program-manager' )
				: __( 'Your program details have not been read from Airtable yet. They appear here after the next sync.', 'wpcredits-program-manager' );

			if ( $parts ) {
				echo WPCPM_UI::intro( $waiting, 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the component.
			} else {
				echo '<p class="wpcpm-dashboard__empty">' . esc_html( $waiting ) . '</p>';
			}
			self::render_impact( $student, $viewer );
			echo '</section>';

			return;
		}

		echo $parts ? WPCPM_UI::table_open( array(), array( 'keyvalue' => true ) ) : '<table class="wpcpm-student__table"><tbody>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static table opening markup.

		foreach ( $fields as $field ) {
			self::render_row( $field, $program, $student_id );
		}

		echo $parts ? WPCPM_UI::table_close() : '</tbody></table>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static table closing markup.
		self::render_impact( $student, $viewer );
		echo '</section>';
	}

	/**
	 * A graduate's own choice about the Student Impact page, the last thing in their profile.
	 *
	 * @param WP_User      $student The student whose page this is.
	 * @param WP_User|null $viewer  Who reads it.
	 */
	private static function render_impact( WP_User $student, ?WP_User $viewer ): void {
		// class_exists(): the suites that load this card alone do not load it.
		if ( null !== $viewer && class_exists( 'WPCPM_Impact_Consent' ) ) {
			WPCPM_Impact_Consent::render( $student, $viewer );
		}
	}

	/**
	 * The two places a student actually goes: their course, and their report form.
	 *
	 * Its own section, below the two columns rather than tucked under the program table.
	 * They are the only *actions* on this page - everything above is reference - and a
	 * button at the foot of one column reads as belonging to that column rather than to
	 * the page.
	 *
	 * Two sections, one per errand: **My course** and **Report form**. They were one section
	 * holding both buttons, which read as a single task with two links rather than as the two
	 * separate things a student does - the course is what they work through, the report form is
	 * what they file.
	 *
	 * Stacked, and each renders only if its own link exists, so a student with no report form
	 * gets one section rather than a heading over an empty row. Both are rendered outside
	 * `.wpcpm-student__grid`, so neither is placed into one of its two columns.
	 *
	 * **My course has two columns of its own** since 1.49.0: the button, and the hours box the
	 * report form used to open with. Hours is the one number a student updates without having
	 * anything else to report, and it was behind a disclosure with twenty other questions.
	 *
	 * **With no course, the hours box is a section of its own, My hours** (TRACKS-3). A Track
	 * Builder track need not name a Learn course, and while the box lived in My course alone its
	 * students had nowhere to log hours. A student on no track, Paused, finished, or Pending
	 * graduation with no course the site knows, gets the same section: `fields()` draws them the
	 * 150-hour track's form, its Hours question included (TRACKS-5), and the box saves through that
	 * form as it does for everybody else. A Pending graduation student whose course the site does
	 * know keeps My course, as on the track, and the partnership line of that course's track
	 * (`WPCPM_Program::course_status()`). The section is drawn only when the box is, so a form with
	 * no Hours question, or a record that cannot be read, leaves no empty heading.
	 *
	 * **A track's partners ride in the section drawn** (1.114.0). The partnership line
	 * `WPCPM_Track_Partners::render_line()` builds belongs in the course module (the sponsor tiers
	 * design, section 9), and on a track with no course that module is My hours, so the line follows
	 * the course columns in My course and the box in My hours. With neither drawn it is a section
	 * of its own, headed Partners of your track rather than with the line's own lead, so the heading
	 * and the lead do not say the same words. The line is empty while the tiers' switch is off or no
	 * partner of the track qualifies today, and then nothing of it is drawn, no heading either.
	 *
	 * @param array   $program The student's cached program array.
	 * @param WP_User $student The student the page is being drawn for.
	 * @return string The name of the section drawn, its heading; empty when nothing was drawn.
	 */
	private static function render_links( array $program, WP_User $student ) {
		// The hours' box keeps its rules in the report form's sheet.
		WPCPM_Student_Report_Form::enqueue_style();

		$status = ! empty( $program['status'] ) ? (string) $program['status'] : ( isset( $program['program'] ) ? (string) $program['program'] : '' );
		// The course they are on, or for a student waiting to graduate the one they took, so the
		// course stays one click away for as long as the programs list names it.
		$course = self::course_address( $program, $student );
		$report = isset( $program['link'] ) ? (string) $program['link'] : '';
		$name   = '';

		// Asked by the track's key, which the compiled tracks are read by: the live site never
		// reads a track post. A student waiting to graduate is asked by the course they took, as the
		// Tools section asks (`WPCPM_Sponsor_Tools`), so the two name the same partners; a student
		// on no track, Paused, finished, or waiting with no course the site knows, has none to show.
		$track    = WPCPM_Program::track( WPCPM_Program::course_status( $status, $student->ID ) );
		$partners = '' !== $track && class_exists( 'WPCPM_Track_Partners' ) ? WPCPM_Track_Partners::render_line( $track ) : '';

		$parts = self::program_parts();

		if ( '' !== $course ) {
			$name = __( 'My course', 'wpcredits-program-manager' );

			// Two columns: the button that opens the course, and the one number a student
			// updates without having anything else to report. Anything more would be the
			// report form, which is the section below.
			self::program_open( $name, ' wpcpm-student__links wpcpm-student__links--course', ' wpcpm-student-program__course' );
			echo '<div class="wpcpm-student__course-cols">';

			if ( $parts ) {
				$course_actions = WPCPM_UI::actions(
					array(
						WPCPM_UI::button(
							array(
								'label'  => __( 'Open your course', 'wpcredits-program-manager' ),
								'href'   => $course,
								'target' => '_blank',
								'rel'    => 'noopener noreferrer',
								'side'   => 'front',
							)
						),
					)
				);
				echo $course_actions; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared parts escape the link and label.
			} else {
				self::render_course_button( $course );
			}
			WPCPM_Student_Report_Form::render_hours( $student, $program );

			echo '</div>';
			echo $partners; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by WPCPM_Track_Partners::render_line(), which escapes every value it prints.
			echo '</section>';
		} else {
			ob_start();
			WPCPM_Student_Report_Form::render_hours( $student, $program );
			$hours = trim( (string) ob_get_clean() );

			if ( '' !== $hours ) {
				$name = __( 'My hours', 'wpcredits-program-manager' );

				self::program_open( $name, ' wpcpm-student__links wpcpm-student__links--hours', ' wpcpm-student-program__hours' );
				echo $hours; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Printed by render_hours(), which escapes every value it prints.
				echo $partners; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by WPCPM_Track_Partners::render_line(), which escapes every value it prints.
				echo '</section>';
			} elseif ( '' !== $partners ) {
				$name = __( 'Partners of your track', 'wpcredits-program-manager' );

				self::program_open( $name, ' wpcpm-student__links wpcpm-student__links--partners', ' wpcpm-student-program__partners' );
				echo $partners; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by WPCPM_Track_Partners::render_line(), which escapes every value it prints.
				echo '</section>';
			}
		}

		// The report form is a section of its own with the fields in it, rendered by the caller -
		// `render_links()` only owns the link sections.
		return $name;
	}

	/**
	 * The button that opens a Learn course, as My course draws it.
	 *
	 * Public because the Track Builder's preview draws the same button beside the same hours box,
	 * so the preview shows what the page shows (TRACKS-3).
	 *
	 * @param string $course The course's address.
	 */
	public static function render_course_button( $course ) {
		printf(
			'<p class="wpcpm-student__actions"><a class="wpcpm-button" href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a></p>',
			esc_url( $course ),
			esc_html__( 'Open your course', 'wpcredits-program-manager' )
		);
	}

	/**
	 * The page of the Report form view the address asks for.
	 *
	 * @return string `PAGE_FEEDBACK`, or '' for the report, the view's own address.
	 */
	private static function report_page(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A page to read, which changes nothing.
		$asked = isset( $_GET[ self::PAGE_ARG ] ) && is_scalar( $_GET[ self::PAGE_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::PAGE_ARG ] ) ) : '';

		return self::PAGE_FEEDBACK === $asked ? self::PAGE_FEEDBACK : '';
	}

	/**
	 * The row of the Report form view's two pages, the report and the feedback, as the other dashboards draw theirs. Each
	 * link keeps the student an Administrator is looking at and an earlier track opened on the card, and names the parts its
	 * page holds, so an address from before the two were apart is moved to the page its part is on (dashboard-open.js).
	 *
	 * @param WP_User $student The student whose card it is.
	 * @return string Escaped markup; '' while the card is drawn without the shared parts, which keeps the two together.
	 */
	private static function report_pages( WP_User $student ): string {
		if ( ! self::program_parts() ) {
			return '';
		}

		$managed  = self::managed_student( (int) $student->ID );
		$shown    = (string) WPCPM_Student_Report_Form::shown_key( $student->ID );
		$earlier  = WPCPM_Student_Report_Form::enrollment_key( $student->ID ) === $shown ? array() : array( 'wpcpm_enrollment' => $shown );
		$feedback = self::PAGE_FEEDBACK === self::report_page();
		$anchors  = array( 'wpcpm-feedback' );

		foreach ( array_keys( WPCPM_Student_Feedback::forms() ) as $key ) {
			$anchors[] = 'wpcpm-feedback-' . $key;
		}

		return WPCPM_UI::pages(
			array(
				'label' => __( 'Report form', 'wpcredits-program-manager' ),
				'items' => array(
					array(
						'label'   => __( 'Report', 'wpcredits-program-manager' ),
						'href'    => self::view_url( self::VIEW_REPORT, $managed, $earlier ),
						'current' => ! $feedback,
						'anchors' => array( 'wpcpm-report-form' ),
					),
					array(
						'label'   => __( 'Feedback', 'wpcredits-program-manager' ),
						'href'    => self::view_url( self::VIEW_REPORT, $managed, array( self::PAGE_ARG => self::PAGE_FEEDBACK ) + $earlier ),
						'current' => $feedback,
						'anchors' => $anchors,
					),
				),
			)
		);
	}

	/**
	 * The things a student is asked to fill in: the report, and on a page of its own the feedback. They are not the same
	 * record, and the note over the feedback forms says so: the report is what counts towards their credits, and the
	 * surveys are not marked, not seen by their institution, and can be left alone without consequence.
	 *
	 * The prefilled Airtable form is deliberately not linked from here: the fields below are the report, and a second
	 * route to the same record invited people to fill the same thing in twice.
	 *
	 * @param array   $program Program row.
	 * @param WP_User $student The student.
	 */
	private static function render_report_form( array $program, WP_User $student ) {
		// The form's own sheet, which dresses the feedback forms too.
		WPCPM_Student_Report_Form::enqueue_style();

		if ( self::program_parts() ) {
			if ( self::PAGE_FEEDBACK === self::report_page() ) {
				echo '<section class="wpcpm-ui-block" id="wpcpm-feedback">';
				WPCPM_Student_Feedback::render( $student, $program );
			} else {
				echo '<section class="wpcpm-ui-block" id="wpcpm-report-form">' . WPCPM_UI::heading( __( 'Report form', 'wpcredits-program-manager' ), 'h3' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared heading escapes the title.
				WPCPM_Student_Report_Form::render( $student, $program, '', true );
			}

			echo '</section>';

			return;
		}

		// The card without the shared parts keeps the two in one section, one under the other.
		echo '<section class="wpcpm-student__section wpcpm-student__links wpcpm-student__links--report" id="wpcpm-report-form">';
		echo '<h3 class="wpcpm-student__heading">' . esc_html__( 'Report form', 'wpcredits-program-manager' ) . '</h3>';

		WPCPM_Student_Report_Form::render( $student, $program, '', true );
		WPCPM_Student_Feedback::render( $student, $program );

		echo '</section>';
	}

	/**
	 * The mentor assigned to this student.
	 *
	 * @param array   $mentor  Mentor contact card.
	 * @param WP_User $student The student whose card it is.
	 * @param WP_User $viewer  The reader.
	 */
	private static function render_mentor( array $mentor, WP_User $student, WP_User $viewer ) {
		if ( self::program_parts() ) {
			echo '<section class="wpcpm-ui-block wpcpm-student-mentor">';
			echo WPCPM_UI::heading( __( 'My mentor', 'wpcredits-program-manager' ), 'h3' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared heading escapes its text.
		} else {
			echo '<section class="wpcpm-student-mentor">';
			echo '<h3 class="wpcpm-student-mentor__heading">' . esc_html__( 'My mentor', 'wpcredits-program-manager' ) . '</h3>';
		}

		if ( self::names_nobody( $mentor ) ) {
			$said = self::no_mentor_sentence( true );

			echo self::program_parts() ? WPCPM_Student_Registration_Form::link_contact( WPCPM_UI::list_empty( $said ) ) : '<p class="wpcpm-student-mentor__empty">' . esc_html( $said ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Both branches escape their text.
			echo '</section>';

			return;
		}

		$get = static function ( $key ) use ( $mentor ) {
			return isset( $mentor[ $key ] ) ? (string) $mentor[ $key ] : '';
		};

		$username  = trim( $get( 'username' ) );
		$name      = trim( $get( 'name' ) );
		$email     = trim( $get( 'email' ) );
		$face_name = '' !== $name ? $name : $username;
		$display   = '' !== $name ? $name : '@' . $username;
		$avatar    = '' !== trim( $get( 'avatar' ) )
			? trim( $get( 'avatar' ) )
			: WPCPM_Mentors_Dashboard::avatar_url( $username, $email, 112 );

		// 56px, the concept's size for a person inside a card (the head keeps its 96px face).
		echo '<div class="wpcpm-student-mentor__person">';
		echo WPCPM_Report_Card_Frame::face( $face_name, $avatar, 56 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WPCPM_Report_Card_Frame::face().

		echo '<div class="wpcpm-student-mentor__body">';
		echo '<p class="wpcpm-student-mentor__name">' . WPCPM_UI::breakable( $display ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WPCPM_UI::breakable().

		$jobline = trim( $get( 'jobline' ) );
		if ( '' !== $jobline ) {
			echo '<p class="wpcpm-student-mentor__jobline">' . WPCPM_UI::breakable( $jobline ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WPCPM_UI::breakable().
		}

		$location = trim( $get( 'location' ) );
		if ( '' !== $location ) {
			echo '<p class="wpcpm-student-mentor__location">' . WPCPM_UI::breakable( $location ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WPCPM_UI::breakable().
		}

		$teams     = ( isset( $mentor['teams'] ) && is_array( $mentor['teams'] ) ) ? $mentor['teams'] : array();
		$team_tags = array();

		foreach ( $teams as $team ) {
			$team = trim( (string) $team );

			if ( '' !== $team ) {
				$team_tags[] = WPCPM_UI::tag( $team );
			}
		}

		if ( array() !== $team_tags ) {
			echo '<div class="wpcpm-student-mentor__teams">' . implode( ' ', $team_tags ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WPCPM_UI::tag().
		}

		echo '</div>';
		echo '</div>';

		$mentor_user = WPCPM_Mentor_Calls::mentor_for_student( (int) $student->ID );
		$next_call   = null;

		if ( $mentor_user instanceof WP_User ) {
			$now    = time();
			$coming = array();

			foreach ( WPCPM_Mentor_Calls::for_student( (int) $student->ID, true ) as $call ) {
				if ( ! $call instanceof WP_Post ) {
					continue;
				}

				$facts = WPCPM_Mentor_Calls::details( $call );
				$start = isset( $facts['start'] ) ? (int) $facts['start'] : 0;
				$end   = isset( $facts['end'] ) ? (int) $facts['end'] : 0;

				if ( ! empty( $facts['is_group'] ) || (int) ( $facts['mentor_id'] ?? 0 ) !== (int) $mentor_user->ID ) {
					continue;
				}

				if ( $end > $start ? $end <= $now : $start <= $now ) {
					continue;
				}

				$coming[] = $facts;
			}

			usort(
				$coming,
				static function ( array $a, array $b ): int {
					return (int) $a['start'] <=> (int) $b['start'];
				}
			);

			if ( array() !== $coming ) {
				$next_call = $coming[0];
			}
		}

		if ( null !== $next_call && $mentor_user instanceof WP_User ) {
			// The student's zone, as the calendar under this card prints the same call; an Administrator reads it there too.
			$own         = (int) $viewer->ID === (int) $student->ID;
			$zone        = WPCPM_Mentor_Availability::viewer_timezone( (int) $student->ID );
			$next_start  = (int) $next_call['start'];
			$next_end    = (int) $next_call['end'];
			$date_format = trim( (string) get_option( 'date_format', 'F j, Y' ) );
			$time_format = trim( (string) get_option( 'time_format', 'H:i' ) );
			$date_format = '' !== $date_format ? $date_format : 'F j, Y';
			$time_format = '' !== $time_format ? $time_format : 'H:i';
			$when_html   = '<strong>'
				. WPCPM_UI::whole( (string) wp_date( $date_format, $next_start, $zone ) )
				. ' '
				. WPCPM_UI::whole( (string) wp_date( $time_format, $next_start, $zone ) )
				. '</strong>'
				. esc_html( WPCPM_Mentor_Availability::with_zone( '', $zone ) );
			$minutes     = $next_end > $next_start
				? max( 1, (int) round( ( $next_end - $next_start ) / 60 ) )
				: (int) WPCPM_Mentor_Availability::get( (int) $mentor_user->ID )['duration'];

			$callout = $own
				? sprintf(
					/* translators: 1: date and time of the call, 2: length of the call in minutes. */
					esc_html__( 'Your next call: %1$s, %2$d minutes.', 'wpcredits-program-manager' ),
					$when_html,
					$minutes
				)
				: sprintf(
					/* translators: 1: date and time of the call, 2: length of the call in minutes. */
					esc_html__( 'Next call: %1$s, %2$d minutes.', 'wpcredits-program-manager' ),
					$when_html,
					$minutes
				);

			$meeting = trim( (string) WPCPM_Mentor_Availability::meeting_place( (int) $mentor_user->ID ) );

			if ( '' !== $meeting ) {
				$callout .= sprintf(
					' <a class="wpcpm-student-mentor__meeting" href="%1$s" target="_blank" rel="noopener noreferrer"><span class="wpcpm-student-mentor__meeting-text">%2$s</span> <span class="wpcpm-student-mentor__newtab">%3$s</span></a>',
					esc_url( $meeting ),
					esc_html__( 'Open the meeting link', 'wpcredits-program-manager' ),
					esc_html__( '(opens in a new tab)', 'wpcredits-program-manager' )
				);
			}

			echo WPCPM_Report_Card_Frame::callout( $callout ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by WPCPM_Report_Card_Frame::callout() from escaped parts.
		}

		if ( $mentor_user instanceof WP_User && '' === WPCPM_Mentor_Calls::why_not_bookable( (int) $student->ID, $mentor_user ) ) {
			$anchor = '#' . ( defined( 'WPCPM_Call_Calendar::ANCHOR' ) ? WPCPM_Call_Calendar::ANCHOR : 'wpcpm-calls' );
			$button = WPCPM_UI::button(
				array(
					'kind'  => 'secondary',
					'href'  => $anchor,
					'label' => null !== $next_call
						? __( 'Book another call', 'wpcredits-program-manager' )
						: __( 'Book a call', 'wpcredits-program-manager' ),
					'side'  => 'front',
				)
			);

			echo '<div class="wpcpm-student-mentor__actions">';
			echo $button; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WPCPM_UI::button().
			echo '</div>';
		}

		$slack         = trim( $get( 'slack' ) );
		$website       = trim( $get( 'website' ) );
		$website_label = trim( $get( 'website_label' ) );
		$github        = trim( $get( 'github' ) );

		$contact_rows = array(
			array(
				'label'    => __( 'Email', 'wpcredits-program-manager' ),
				'value'    => $email,
				'url'      => '' !== $email ? 'mailto:' . $email : '',
				'external' => false,
			),
			array(
				'label'    => __( 'Slack', 'wpcredits-program-manager' ),
				'value'    => $slack,
				'url'      => '' !== $slack ? (string) WPCPM_Mentors_Dashboard::slack_url() : '',
				'external' => true,
			),
			array(
				'label'    => __( 'WordPress.org', 'wpcredits-program-manager' ),
				'value'    => '' !== $username ? '@' . $username : '',
				'url'      => WPCPM_Mentors_Dashboard::wporg_profile_url( $username, $get( 'profile' ) ),
				'external' => true,
			),
			array(
				'label'    => __( 'Website', 'wpcredits-program-manager' ),
				'value'    => '' !== $website_label ? $website_label : ( '' !== $website ? (string) preg_replace( '#^https?://#', '', untrailingslashit( $website ) ) : '' ),
				'url'      => $website,
				'external' => true,
			),
			array(
				'label'    => __( 'GitHub', 'wpcredits-program-manager' ),
				'value'    => '' !== $github ? (string) preg_replace( '#^https?://#', '', untrailingslashit( $github ) ) : '',
				'url'      => $github,
				'external' => true,
			),
		);

		$links = array();

		foreach ( $contact_rows as $row ) {
			if ( '' === $row['value'] ) {
				continue;
			}

			$value_html = WPCPM_UI::breakable( $row['value'] );
			$item_html  = '' !== $row['url']
				? sprintf(
					'<a href="%1$s"%2$s>%3$s</a>',
					esc_url( $row['url'] ),
					$row['external'] ? ' target="_blank" rel="noopener noreferrer"' : '',
					$value_html
				)
				: $value_html;

			$links[] = array( 'html' => esc_html( $row['label'] ) . ' ' . $item_html );
		}

		$links_html = WPCPM_UI::facts_line( $links, 'wpcpm-student-mentor__links' );

		if ( '' !== $links_html ) {
			echo $links_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by WPCPM_UI::facts_line() from escaped parts.
		}

		echo '</section>';
	}

	/**
	 * One labeled row.
	 *
	 * @param array $field      Field definition; see WPCPM_Mentors_Dashboard::render_row().
	 * @param array $program    The student's program details, for a row with an editor.
	 * @param int   $student_id Whose details these are; 0 to render no editor.
	 */
	private static function render_row( array $field, array $program = array(), $student_id = 0 ) {
		$label    = isset( $field['label'] ) ? (string) $field['label'] : '';
		$value    = isset( $field['value'] ) ? trim( (string) $field['value'] ) : '';
		$url      = isset( $field['url'] ) ? trim( (string) $field['url'] ) : '';
		$external = ! isset( $field['external'] ) || (bool) $field['external'];
		$empty    = ( '' === $value );

		// A cell the caller built itself, for a value that is several links rather than
		// one - see the note on the mentor table's own version.
		$html = isset( $field['html'] ) ? (string) $field['html'] : '';

		if ( self::program_parts() ) {
			if ( $empty ) {
				$shown = esc_html__( 'Not set', 'wpcredits-program-manager' );
			} elseif ( '' !== $html ) {
				$shown = wp_kses_post( $html );
			} elseif ( '' !== $url ) {
				$shown = sprintf(
					'<a href="%1$s"%2$s>%3$s</a>',
					esc_url( $url ),
					$external ? ' target="_blank" rel="noopener noreferrer"' : '',
					WPCPM_UI::breakable( $value )
				);
			} else {
				$shown = WPCPM_UI::breakable( $value );
			}

			// The shared key and value table prints words-only labels so every row header starts on one edge.
			$row_html = WPCPM_UI::row_open()
				. WPCPM_UI::cell( array( 'header' => true ), esc_html( $label ) )
				. WPCPM_UI::cell( array(), $shown, $empty ? 'empty' : '' )
				. WPCPM_UI::row_close();
			echo $row_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared row and cells receive escaped values.

			return;
		}

		// `icon_html` for a row whose icon depends on its value - the contribution team's
		// changes with the team, and is a question mark when none is chosen. `icon` is the
		// fixed case, a key into WPCPM_Icons.
		$icon = isset( $field['icon_html'] )
			? (string) $field['icon_html']
			: ( isset( $field['icon'] ) ? WPCPM_Icons::svg( $field['icon'] ) : '' );

		printf( '<tr class="wpcpm-student__row%s">', $empty ? ' is-empty' : '' );

		// The icon goes in the label, not the value: it identifies the *kind* of contact
		// detail, which is what the label says, and a row with no value still has one.
		printf(
			'<th scope="row"><span class="wpcpm-student__label">%1$s%2$s</span></th>',
			$icon, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG from WPCPM_Icons; kses would lowercase viewBox and break it.
			esc_html( $label )
		);

		// A wrapper inside the cell rather than making the `<td>` itself a flex container:
		// changing a cell's `display` takes it out of the table layout algorithm, and the
		// column widths go with it.
		echo '<td><div class="wpcpm-student__cell"><span class="wpcpm-student__value">';

		if ( $empty ) {
			printf( '<span class="wpcpm-student__missing">%s</span>', esc_html__( 'Not set', 'wpcredits-program-manager' ) );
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

		echo '</span>';

		echo '</div></td></tr>';
	}

	/**
	 * What an account with no Student Report Card reads: that its registration is in, since when and what comes next,
	 * while one waits for a decision; else whose page this is, the way into the program while registration is open, and
	 * whom to write to. An Administrator reads the shared sentence alone.
	 *
	 * @param WP_User $viewer     Who reads the page.
	 * @param bool    $can_manage Whether they manage the program.
	 * @return string HTML, escaped, with links alone.
	 */
	private static function no_card( WP_User $viewer, bool $can_manage ): string {
		$html = WPCPM_Dashboards::nothing_to_show( 'students', $can_manage );

		if ( $can_manage || ! class_exists( 'WPCPM_Student_Registration_Form' ) ) {
			return $html;
		}

		$contact = '<a href="mailto:' . esc_attr( WPCPM_Student_Registration_Form::CONTACT ) . '">' . esc_html( WPCPM_Student_Registration_Form::CONTACT ) . '</a>';
		$since   = WPCPM_Student_Registration::waits_since( $viewer );

		if ( null !== $since ) {
			$said = array( esc_html__( 'Your registration for the WordPress Credits Program is in.', 'wpcredits-program-manager' ) );

			if ( $since > 0 ) {
				/* translators: %s: a date, such as "28 December 2026". */
				$said[] = sprintf( esc_html__( 'We received it on %s.', 'wpcredits-program-manager' ), esc_html( self::overview_date_words( $since ) ) );
			}

			$said[] = esc_html__( 'An Administrator looks at it next, and after that you get an email.', 'wpcredits-program-manager' );
			/* translators: %s: the program's email address, as a link. */
			$said[] = sprintf( esc_html__( 'If you have a question, write to %s.', 'wpcredits-program-manager' ), $contact );

			return implode( ' ', $said );
		}

		$form = WPCPM_Student_Registration_Form::is_open() ? WPCPM_Student_Registration_Form::page_url() : '';

		if ( '' !== $form ) {
			$html .= ' ' . sprintf(
				/* translators: %s: a link to the registration form, reading "student registration form". */
				esc_html__( 'To join the program, fill in the %s.', 'wpcredits-program-manager' ),
				'<a href="' . esc_url( $form ) . '">' . esc_html__( 'student registration form', 'wpcredits-program-manager' ) . '</a>'
			);
		}

		/* translators: %s: the program's email address, as a link. */
		return $html . ' ' . sprintf( esc_html__( 'If you think this is wrong, write to %s.', 'wpcredits-program-manager' ), $contact );
	}

	/**
	 * A standalone notice.
	 *
	 * @param string $message     Message.
	 * @param string $action_url  Optional action URL.
	 * @param string $action_text Optional action label.
	 * @param bool   $escape      Whether to escape the message. Pass false only for
	 *                              markup this class built itself.
	 * @return string
	 */
	private static function notice( $message, $action_url = '', $action_text = '', $escape = true ) {
		$html = '<div class="wpcpm-dashboard wpcpm-student wpcpm-student--notice"><p>' . ( $escape ? esc_html( $message ) : wp_kses( $message, array( 'a' => array( 'href' => array() ) ) ) ) . '</p>';

		if ( $action_url && $action_text ) {
			$html .= '<p><a class="wpcpm-button" href="' . esc_url( $action_url ) . '">' . esc_html( $action_text ) . '</a></p>';
		}

		return WPCPM_Dashboard_Frame::notice( self::FRAME_PAGE, self::title(), $html . '</div>' );
	}

	/**
	 * Whether this user should be routed to their report card.
	 *
	 * Recognized the same way the toolbar link recognizes them, then narrowed twice: not a
	 * program manager, not anyone who can edit others' posts (an editor or an administrator).
	 * Those two exclusions are also what makes it safe to start from `card_gate()`, whose
	 * old answer, `is_student()`, counts somebody linked to an Airtable record without holding the role.
	 *
	 * @param int|WP_User|null $user Optional user.
	 * @return bool
	 */
	private static function should_route( $user = null ) {
		$user = WPCPM_Roles::resolve_user( $user );

		if ( ! $user instanceof WP_User || ! $user->exists() ) {
			return false;
		}

		// The same test the toolbar link uses - the role *or* an Airtable link - and not the
		// role alone. `card_gate()` (`is_student()` with the setting off) counts somebody matched to a record without holding the role,
		// which is how a student provisioned before the role existed, or one whose role was
		// removed and restored by hand, is still recognized. Testing the role here meant the
		// toolbar offered them their page while the redirects behaved as though they were not
		// a student at all: they logged in and stayed on the wp-admin dashboard.
		if ( ! self::card_gate( 'S6', $user ) ) {
			return false;
		}

		// ...but not somebody whose studenting has ended. Going inactive removes the role and sets
		// this flag to 0 while deliberately leaving the Airtable link in place, so
		// `card_gate()` still says yes - and the page it would send them to has nothing on it.
		// A held role outranks the flag: that is an explicit grant, and an account given the
		// role by hand has no flag at all.
		if ( ! WPCPM_Roles::user_has_role( $user, WPCPM_Roles::ROLE_STUDENT )
			&& '0' === (string) get_user_meta( $user->ID, WPCPM_Students_Sync::META_ACTIVE, true ) ) {
			return false;
		}

		// `edit_others_posts`, not `edit_posts`: the clause means "this account works in wp-admin",
		// and a participant who can write posts (a contributor, or a sponsor's representative)
		// still belongs on their dashboard (WordPress/WPCredits#295, 1.123.59).
		if ( user_can( $user->ID, WPCPM_Roles::CAP_MANAGE ) || user_can( $user->ID, 'edit_others_posts' ) ) {
			return false;
		}

		return (bool) WPCPM_Settings::get_value( 'student_home' );
	}

	/**
	 * Send students to their program page when they log in.
	 *
	 * @param string           $redirect_to           Intended destination.
	 * @param string           $requested_redirect_to Requested destination.
	 * @param WP_User|WP_Error $user                  The user.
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
	 * Use the program page in place of the wp-admin Dashboard.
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
	 * Create the student page if it is missing, gated to Student level.
	 *
	 * @return int Page ID, or 0.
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

		$existing = get_page_by_path( 'student-dashboard' );

		if ( $existing instanceof WP_Post ) {
			update_option( self::OPT_PAGE, $existing->ID, false );
			self::gate_page( $existing->ID );

			return $existing->ID;
		}

		$page_id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => __( 'Student Report Card', 'wpcredits-program-manager' ),
				'post_name'    => 'student-dashboard',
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
	 * Restrict the page to Student level.
	 *
	 * @param int $page_id Page ID.
	 */
	private static function gate_page( $page_id ) {
		// `metadata_exists()` and not the value: the access level is registered with a default
		// of `public`, which `get_post_meta()` returns for a page that has no row at all, so
		// asking the value would read a brand-new page as deliberately public and never gate it.
		// That is exactly how the Institution Dashboard first came up on the live site.
		if ( ! metadata_exists( 'post', $page_id, WPCPM_Content_Access::META_KEY ) ) {
			update_post_meta( $page_id, WPCPM_Content_Access::META_KEY, WPCPM_Roles::ROLE_STUDENT );
		}
	}

	/**
	 * The page's permalink, if it is published.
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
	 * Where a form posted from a student's card sends its reader back (1.123.99): the page, or the front page while it is
	 * not published, and for a reader who manages the program acting on somebody else's card the page with
	 * `wpcpm_student_view` for that student, so they land on the card they were on rather than on the first student A to Z
	 * the bare page would give them. A student saving their own form gets the page as before. No anchor: the caller adds
	 * its own.
	 *
	 * @param int $student_id The student whose card the form was on.
	 * @return string
	 */
	public static function card_url( $student_id ) {
		$student_id = (int) $student_id;
		$url        = self::page_url();
		$url        = '' !== $url ? $url : home_url( '/' );

		if ( 0 < $student_id && get_current_user_id() !== $student_id && current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			$url = add_query_arg( 'wpcpm_student_view', $student_id, $url );
		}

		return $url;
	}
}
