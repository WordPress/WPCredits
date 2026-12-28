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
	 * The student's own order of the movable modules under the reference columns (1.95.11, per
	 * student since 1.95.12): user meta on the student, a list of module keys, which
	 * `module_order()` repairs.
	 */
	const META_MODULES = 'wpcpm_student_modules';

	/** The script that moves a module in place and saves the order in the background. */
	const SCRIPT_MODULES = 'wpcpm-modules';

	/** Somebody moving a module one place up or down. */
	const ACTION_MOVE = 'wpcpm_student_module_move';

	/** The posted fields the mover sends. */
	const FIELD_MODULE    = 'wpcpm_module';
	const FIELD_DIRECTION = 'wpcpm_direction';
	const FIELD_STUDENT   = 'wpcpm_student';
	const FIELD_ASYNC     = 'wpcpm_async';

	/** The modules. The constants are the keys the order is saved by, so they never change. */
	const MODULE_START   = 'start';
	const MODULE_UPDATES = 'updates';
	const MODULE_COURSE  = 'course';
	const MODULE_FORMS   = 'forms';
	const MODULE_CALLS   = 'calls';
	const MODULE_TOOLS   = 'tools';
	const MODULE_TUTOR   = 'tutor';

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
		add_action( 'admin_post_' . self::ACTION_MOVE, array( __CLASS__, 'handle_move' ) );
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

		if ( ! wp_script_is( self::SCRIPT_MODULES, 'registered' ) ) {
			wp_register_script(
				self::SCRIPT_MODULES,
				WPCPM_PLUGIN_URL . 'assets/js/modules.js',
				array(),
				WPCPM_VERSION,
				true
			);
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
	 * @param string           $gate A gate of `WPCPM_People_Gates`, `S1` to `S10`.
	 * @param int|WP_User|null $user Optional user; defaults to the current user.
	 * @return bool
	 */
	public static function card_gate( $gate, $user = null ): bool {
		return class_exists( 'WPCPM_People_Gates' ) && WPCPM_People_Gates::decides( $gate )
			? WPCPM_People_Gates::student( $gate, $user )
			: self::is_student( $user );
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
		$student    = self::resolve_student( $viewer, $can_manage );

		if ( ! $student instanceof WP_User ) {
			return self::notice( WPCPM_Dashboards::nothing_to_show( 'students', $can_manage ), '', '', false );
		}

		$program = WPCPM_Students_Sync::get_program( $student->ID );
		$mentor  = WPCPM_Students_Sync::get_mentor( $student->ID );
		$updated = (int) get_user_meta( $student->ID, WPCPM_Students_Sync::META_UPDATED, true );

		// The Report Cards name themselves to the switch of the shared parts (design 3.5): off for this whole build.
		WPCPM_UI::enter( 'report-cards' );

		try {
			ob_start();

			echo '<div class="wpcpm-dashboard wpcpm-student' . esc_attr( WPCPM_UI::root_class() ) . '">';

			// The reader's own language, a small switcher at the top of the page (1.123.73): theirs,
			// never the student's being looked at.
			WPCPM_Language::picker( $viewer );

			// As on the Mentor Report Card: the setup screen is in wp-admin, and a student has no
			// reason to go there, so the invitation comes to them. The reader's own account, never
			// the student being viewed.
			WPCPM_Two_Factor::prompt( wp_get_current_user() );

			if ( ! empty( $atts['title'] ) ) {
				echo '<h2 class="wpcpm-student__title">' . esc_html( $atts['title'] ) . '</h2>';
			}

			if ( $can_manage ) {
				self::render_switcher( $student );
				self::render_enrollment_link( $student );
			}

			// While the record is frozen for the move, one line says that everything can be read and until when saving
			// waits, on the reader's own clock where they chose one. It is a block of the card's own, so it takes the
			// card's inset and its hairline at every width, with the line in the card's note voice. The class is
			// release 2's, and the files that load this card alone may not load it.
			$frozen = class_exists( 'WPCPM_People_Freeze' ) ? WPCPM_People_Freeze::card_line( $viewer ) : '';

			if ( '' !== $frozen ) {
				echo '<div class="wpcpm-student__section wpcpm-student__section--frozen"><p class="wpcpm-student__note">' . esc_html( $frozen ) . '</p></div>';
			}

			echo '<div class="wpcpm-student__grid">';

			// Unconditional now. The section owns the student's own identity card, so it has to
			// render even when there is no program data yet - otherwise a student waiting on
			// their first sync sees a page with nobody on it.
			self::render_program( $program, $student );

			self::render_mentor( $mentor );

			echo '</div>';

			// Under the reference columns the page is modules - the updates with the resources
			// first until somebody moves them, then the course, the forms, the mentor call and the
			// sponsors' tools - in the order this student keeps. The student arranges their own
			// page, and a program manager arranges it for them, the way the block editor moves
			// blocks; the arrangement is the student's and nobody else's.
			$order    = self::module_order( $student->ID );
			$can_move = $can_manage || $viewer->ID === $student->ID;

			if ( $can_move ) {
				wp_enqueue_script( self::SCRIPT_MODULES );
			}

			// The bodies first, the page after. A module with nothing to print is left out, and the
			// arrows have to belong to the page that is drawn rather than to the saved order: given
			// the whole order's index and count, the first module on the page still offered Move up
			// when something above it had been dropped, and the last one's Move down stayed enabled
			// when something below it had - a student whose program has not synced yet has neither
			// course nor forms, and most students' Tools module prints nothing while the offers pool
			// is empty (deep check FADMN-5). The saved order is untouched, and the handler moves
			// among the modules the page drew (`moved_among()`): what changes is which arrows the page
			// offers, and the arrows say which modules those are.
			$rendered = array();
			$names    = array();

			foreach ( $order as $key ) {
				ob_start();
				$name = self::render_module_body( $key, $program, $student, $viewer, $can_manage );
				$body = trim( (string) ob_get_clean() );

				if ( '' !== $body ) {
					$rendered[ $key ] = $body;
					$names[ $key ]    = $name;
				}
			}

			$index = 0;
			$count = count( $rendered );
			$drawn = array_keys( $rendered );

			foreach ( $rendered as $key => $body ) {
				self::render_module( $key, $body, $index, $count, $student, $can_move, $names[ $key ], $drawn );
				++$index;
			}

			if ( $updated ) {
				printf(
					'<p class="wpcpm-dashboard__updated">%s</p>',
					esc_html(
						sprintf(
							/* translators: %s: human-readable time difference. */
							__( 'Last updated %s ago.', 'wpcredits-program-manager' ),
							human_time_diff( $updated, time() )
						)
					)
				);
			}

			echo '</div>';
		} finally {
			WPCPM_UI::leave();
		}

		return (string) ob_get_clean();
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
		$requested = $can_manage ? WPCPM_Request::id( 'wpcpm_student_view' ) : 0;

		if ( $requested ) {
			$candidate = get_user_by( 'id', $requested );

			if ( $candidate instanceof WP_User && self::card_gate( 'S4', $candidate ) ) {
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
	 * The modules under the reference columns, in their default order, each with the name the
	 * mover's labels use.
	 *
	 * @return array<string, string>
	 */
	public static function modules() {
		return array(
			self::MODULE_START   => __( 'Your first weeks', 'wpcredits-program-manager' ),
			self::MODULE_UPDATES => __( 'Program updates and resources', 'wpcredits-program-manager' ),
			self::MODULE_COURSE  => __( 'My course', 'wpcredits-program-manager' ),
			self::MODULE_FORMS   => __( 'Report form and feedback forms', 'wpcredits-program-manager' ),
			self::MODULE_CALLS   => __( 'My mentor call', 'wpcredits-program-manager' ),
			self::MODULE_TOOLS   => __( 'Tools from our sponsors', 'wpcredits-program-manager' ),
			self::MODULE_TUTOR   => __( 'AI Mentor', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * One student's order, repaired: unknown keys are dropped, a module the saved order does
	 * not know joins at the end in the default order, and nothing appears twice. A student who
	 * has never moved anything gets the default: the updates first.
	 *
	 * @param int $student_id The student whose page it is.
	 * @return string[]
	 */
	public static function module_order( $student_id ) {
		$saved = $student_id ? get_user_meta( (int) $student_id, self::META_MODULES, true ) : array();

		return WPCPM_Module_Order::repair( $saved, array_keys( self::modules() ) );
	}

	/**
	 * One module moved one place. At the edge, or for a key the order does not hold, the order
	 * comes back unchanged.
	 *
	 * @param string[] $order     The order to move within.
	 * @param string   $key       Module key.
	 * @param string   $direction `up` or `down`.
	 * @return string[]
	 */
	public static function moved( array $order, $key, $direction ) {
		return WPCPM_Module_Order::moved( $order, $key, $direction );
	}

	/**
	 * One module moved one place among the modules the page draws: it swaps with the nearest one
	 * the page draws in that direction, and the modules left out keep their places. With no list
	 * of what was drawn the answer is `moved()`'s.
	 *
	 * @param string[] $order     The order to move within.
	 * @param string   $key       Module key.
	 * @param string   $direction `up` or `down`.
	 * @param string[] $drawn     The keys of the modules the page drew.
	 * @return string[]
	 */
	public static function moved_among( array $order, $key, $direction, array $drawn ) {
		return WPCPM_Module_Order::moved_among( $order, $key, $direction, $drawn );
	}

	/**
	 * Somebody pressed one of the arrows: save the student's new order. The script that moved
	 * the module in place asks for the order back as JSON; without it, the form comes back to
	 * the module that moved, on the same student's page.
	 *
	 * Whose order: a program manager arranges the student named by the form; anybody else
	 * arranges their own page and nobody's else, whatever the form says.
	 */
	public static function handle_move() {
		check_admin_referer( self::ACTION_MOVE );

		$viewer     = wp_get_current_user();
		$can_manage = current_user_can( WPCPM_Roles::CAP_MANAGE );
		$asked      = WPCPM_Request::posted_id( self::FIELD_STUDENT );
		$student    = null;

		if ( $can_manage && $asked ) {
			$candidate = get_user_by( 'id', $asked );
			$student   = $candidate instanceof WP_User && self::card_gate( 'S5', $candidate ) ? $candidate : null;
		}

		if ( ! $student instanceof WP_User && self::card_gate( 'S5', $viewer ) ) {
			$student = $viewer;
		}

		if ( ! $student instanceof WP_User ) {
			wp_die( esc_html__( 'Only a student, or an Administrator on their behalf, can arrange a Student Report Card.', 'wpcredits-program-manager' ), '', array( 'response' => 403 ) );
		}

		$key       = WPCPM_Request::posted_key( self::FIELD_MODULE );
		$direction = WPCPM_Request::posted_key( self::FIELD_DIRECTION );
		$known     = array_key_exists( $key, self::modules() );

		if ( $known && in_array( $direction, array( 'up', 'down' ), true ) ) {
			update_user_meta( $student->ID, self::META_MODULES, self::moved_among( self::module_order( $student->ID ), $key, $direction, WPCPM_Module_Order::posted_drawn( array_keys( self::modules() ) ) ) );
		}

		if ( '1' === WPCPM_Request::posted_key( self::FIELD_ASYNC ) ) {
			wp_send_json_success( array( 'order' => self::module_order( $student->ID ) ) );
		}

		$url = self::card_url( $student->ID );

		if ( $known ) {
			$url .= '#wpcpm-module-' . $key;
		}

		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * One module: its wrapper, the mover when the reader may arrange the page, and the body
	 * `render()` has already built. A module whose body came out empty - a student whose
	 * program has not synced yet has no course to open - never reaches here, so nothing empty
	 * is offered to move; the index, the count and the list of keys are the drawn page's, for the
	 * same reason.
	 *
	 * @param string   $key      Module key.
	 * @param string   $body     What the module's sections printed.
	 * @param int      $index    Its place among the modules the page draws, from 0.
	 * @param int      $count    How many modules the page draws.
	 * @param WP_User  $student  The student whose page this is.
	 * @param bool     $can_move Whether the reader may arrange this page.
	 * @param string   $name     What the module drew, when that is not the name `modules()` gives
	 *                           it; empty for that name.
	 * @param string[] $drawn    The keys of the modules the page draws, which the arrows post so a
	 *                           move can pass a module the page leaves out.
	 */
	private static function render_module( $key, $body, $index, $count, WP_User $student, $can_move, $name, array $drawn ) {
		printf( '<div class="wpcpm-module wpcpm-module--%1$s" id="wpcpm-module-%1$s">', esc_attr( $key ) );

		if ( $can_move ) {
			self::render_mover( $key, (int) $index, (int) $count, $student, $name, $drawn );
		}

		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by the section renderers, each of which escapes what it prints.
		echo '</div>';
	}

	/**
	 * A manager's one line on somebody else's card (the AI Mentor's count, the sponsors' tools count) in the
	 * section and under the heading every other module has, so the line keeps the card's inset and the
	 * module's arrows stand beside the heading instead of under the line (13 December 2026).
	 *
	 * @param string $key  The module's key.
	 * @param string $line The line's markup, already escaped; '' when there is none.
	 * @return string The section, or '' when there is no line, so the module is left out.
	 */
	private static function manager_line( $key, $line ) {
		if ( '' === trim( (string) $line ) ) {
			return '';
		}

		$names = self::modules();

		return sprintf(
			'<section class="wpcpm-student__section"><h3 class="wpcpm-student__heading">%1$s</h3>%2$s</section>',
			esc_html( isset( $names[ $key ] ) ? $names[ $key ] : '' ),
			$line
		);
	}

	/**
	 * What each module holds.
	 *
	 * @param string  $key        Module key.
	 * @param array   $program    The student's cached program row.
	 * @param WP_User $student    The student.
	 * @param WP_User $viewer     The reader.
	 * @param bool    $can_manage Whether the reader is a program manager.
	 * @return string The name of the section the module drew, for its mover; empty when the name
	 *                `modules()` gives it is the one.
	 */
	private static function render_module_body( $key, array $program, WP_User $student, WP_User $viewer, $can_manage ) {
		$name = '';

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
				// the module is the hours alone, and its mover says so (TRACKS-3). A track's partners
				// ride in whichever section it draws, or in one of their own (1.114.0).
				if ( ! empty( $program ) ) {
					$name = self::render_links( $program, $student );
				}
				break;

			case self::MODULE_FORMS:
				// The report form, with the feedback forms under it in the same section.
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
					class_exists( 'WPCPM_Student_Flags' ) ? WPCPM_Student_Flags::student_notice( $student, (int) $viewer->ID ) : ''
				);
				break;

			case self::MODULE_UPDATES:
				// Always rendered: the section holds the Student guide, which is a plain link and
				// has nothing to do with whether an AI provider is configured. Whether the "Need help?"
				// button appears beside it is decided inside, from the audience setting - asked of the
				// audience rather than of the viewer, so a manager inspecting a student does not see it
				// on the student's own page while the student never would.
				// Not through `wp_kses_post()`: it strips `<svg>` outright, which would silently
				// remove the Slack mark. This is the plugin's own markup, escaped as it is built.
				// The Start here page's link rides under the buttons while that page is published.
				$start_url = WPCPM_Start_Pages::start_url();
				$extra     = '' !== $start_url
					? '<p class="wpcpm-student__note"><a href="' . esc_url( $start_url ) . '">' . esc_html__( 'New here? Start here for your first week.', 'wpcredits-program-manager' ) . '</a></p>'
					: '';

				echo WPCPM_Handbook_Assistant::render_resources( 'student', $extra ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by render_resources(), which escapes every value it interpolates; the extra is escaped above.
				break;

			case self::MODULE_TOOLS:
				// Tools from our sponsors (spec 6.5): on the student's own card only. On a manager's
				// view of somebody else's card one muted line says how many they claimed, because
				// support needs the count and nobody needs the codes. Guarded so this page renders
				// without the module - and then the module is not printed at all.
				if ( class_exists( 'WPCPM_Sponsor_Tools' ) ) {
					if ( $viewer->ID === $student->ID ) {
						WPCPM_Sponsor_Tools::render( WPCPM_Sponsor_Tools::AUDIENCE_STUDENTS, $viewer );
					} elseif ( $can_manage ) {
						ob_start();
						WPCPM_Sponsor_Tools::render_count_line( $student );
						echo self::manager_line( self::MODULE_TOOLS, (string) ob_get_clean() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render_count_line() escapes its line; manager_line() escapes the heading.
					}
				}
				break;

			case self::MODULE_TUTOR:
				// The AI Mentor (AI Mentor R3): the chat on the student's own card while they may chat; on a
				// manager's view of a student who is listed or has a message kept, one line with the count and
				// the link to the transcript, never the conversation; for anybody else, and while Need help? is
				// off, nothing, so the module is left out. Guarded as the sponsors' tools are. The chat is its own
				// section; a manager's line is put in one.
				if ( class_exists( 'WPCPM_Tutor' ) ) {
					$tutor = WPCPM_Tutor::render_card( $student, $viewer, (bool) $can_manage );
					echo $viewer->ID === $student->ID ? $tutor : self::manager_line( self::MODULE_TUTOR, $tutor ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by WPCPM_Tutor_Card, which escapes every value it prints; manager_line() escapes the heading.
				}
				break;
		}

		return $name;
	}

	/**
	 * The two arrows at a module's top right: one form, two submit buttons, the outer one
	 * disabled at the edge, as the block editor's mover does it. The student whose page it is
	 * travels with the form, so a manager's move lands on the right student and a student's
	 * move is checked against themselves.
	 *
	 * @param string   $key     Module key.
	 * @param int      $index   Its place in the order, from 0.
	 * @param int      $count   How many modules the page has.
	 * @param WP_User  $student The student whose page this is.
	 * @param string   $name    The name of the section the module drew; empty for the name
	 *                          `modules()` gives it.
	 * @param string[] $drawn   The keys of the modules the page draws, which the arrows post so a
	 *                          move can pass a module the page leaves out.
	 */
	private static function render_mover( $key, $index, $count, WP_User $student, $name, array $drawn ) {
		$labels = self::modules();

		// The section the module drew names it: the arrows' labels, their tooltips and what the
		// script announces all say it, and over My hours a mover saying My course named a section
		// the page does not have (TRACKS-3).
		if ( '' === (string) $name ) {
			$name = isset( $labels[ $key ] ) ? $labels[ $key ] : $key;
		}

		WPCPM_Module_Order::render_mover(
			self::ACTION_MOVE,
			$key,
			$index,
			$count,
			array(
				self::FIELD_STUDENT             => (int) $student->ID,
				WPCPM_Module_Order::FIELD_DRAWN => implode( ',', $drawn ),
			),
			$name
		);
	}

	/**
	 * A "view as" control for program managers.
	 *
	 * Drawn by `WPCPM_Dashboards`, the one form all four dashboards share: sorted A to Z, in one
	 * field that drops down, takes typing and narrows its list as the Administrator types.
	 *
	 * @param WP_User $current Student being viewed.
	 */
	private static function render_switcher( WP_User $current ) {
		$options = array();

		foreach ( self::all_students() as $student ) {
			$options[ (int) $student->ID ] = $student->display_name;
		}

		WPCPM_Dashboards::render_switcher(
			array(
				'id'      => 'wpcpm-student-switcher',
				'name'    => 'wpcpm_student_view',
				'options' => $options,
				'current' => (int) $current->ID,
				'label'   => __( 'Viewing as student', 'wpcredits-program-manager' ),
				'find'    => __( 'Find a student', 'wpcredits-program-manager' ),
				'none'    => __( 'No students match that search.', 'wpcredits-program-manager' ),
			)
		);
	}

	/**
	 * Once the site keeps the record, the Administrators' link from the card to the enrollment card of the enrollment
	 * the card shows (`WPCPM_Student_Report_Form::shown_key()`), on the Administrator Dashboard's Students view; drawn
	 * after the "Viewing as student" switcher, the card's one line for Administrators alone, as the card draws its
	 * small links. It waits for the view it names: nothing is drawn until the Administrator Dashboard declares the
	 * Students view (`VIEW_STUDENTS`, the constant the task that builds the view adds with it, so the link appears by
	 * itself when that lands) and has an address of its own (`page_url()`), since until then the address would draw
	 * the dashboard's overview, or this card's own page. Nothing either while the record is not the site's, or with
	 * no enrollment shown.
	 *
	 * @param WP_User $student The student whose card this is.
	 */
	private static function render_enrollment_link( WP_User $student ) {
		// Named as a string: the constant is declared by the task that builds the view, not yet.
		$view = WPCPM_Administrators_Dashboard::class . '::VIEW_STUDENTS';

		if ( ! class_exists( 'WPCPM_People' ) || ! WPCPM_People::on_site() || ! class_exists( 'WPCPM_Administrators_Dashboard' )
			|| ! defined( $view ) || '' === WPCPM_Administrators_Dashboard::page_url() ) {
			return;
		}

		$key = WPCPM_Student_Report_Form::shown_key( $student->ID );

		if ( '' === $key ) {
			return;
		}

		// The Students view's argument by its value, `wpcpm_enrollment`, which that task declares with the view.
		$url = add_query_arg( 'wpcpm_enrollment', $key, WPCPM_Administrators_Dashboard::view_url( (string) constant( $view ) ) );

		printf(
			'<p class="wpcpm-student__note"><a href="%1$s">%2$s</a></p>',
			esc_url( $url ),
			esc_html__( 'Open the enrollment card', 'wpcredits-program-manager' )
		);
	}

	/**
	 * Once the site keeps the record, the inner fold "Earlier tracks" under the identity block: the tracks the student
	 * was on (`WPCPM_Student_Report_Form::tracks_of()`, in its order: the current one first, then the newest start
	 * first) but the one the card draws (`enrollment_key()`), each a row of its track's name, its state's word as a tag
	 * in its tone (none for a state with no word), its dates as the Internship duration row writes them, and the link
	 * "Open", which draws that enrollment on this card, read-only, and names the track and its dates for a screen
	 * reader. The row of the track opened now is the current item and has no "Open". No row, no fold.
	 *
	 * @param WP_User $student The student whose card this is.
	 */
	private static function render_earlier( WP_User $student ) {
		if ( ! class_exists( 'WPCPM_People' ) || ! WPCPM_People::on_site() ) {
			return;
		}

		$drawn = WPCPM_Student_Report_Form::enrollment_key( $student->ID );
		$rows  = array();

		foreach ( WPCPM_Student_Report_Form::tracks_of( $student->ID ) as $enrollment ) {
			$key = isset( $enrollment['key'] ) && is_string( $enrollment['key'] ) ? $enrollment['key'] : '';

			if ( '' !== $key && $key !== $drawn ) {
				$rows[] = $enrollment;
			}
		}

		if ( array() === $rows ) {
			return;
		}

		$shown  = WPCPM_Student_Report_Form::shown_key( $student->ID );
		$names  = WPCPM_Program::labels();
		$card   = self::card_url( $student->ID );
		$listed = '';

		foreach ( $rows as $enrollment ) {
			$key    = $enrollment['key'];
			$status = isset( $enrollment['status'] ) && is_scalar( $enrollment['status'] ) ? trim( (string) $enrollment['status'] ) : '';
			$name   = isset( $names[ $status ] ) ? (string) $names[ $status ] : $status;
			$state  = isset( $enrollment['state'] ) && is_string( $enrollment['state'] ) ? $enrollment['state'] : '';
			$word   = WPCPM_Enrollment_States::words( $state );
			$dates  = WPCPM_Mentors_Dashboard::format_dates(
				isset( $enrollment['start'] ) && is_scalar( $enrollment['start'] ) ? (string) $enrollment['start'] : '',
				isset( $enrollment['end'] ) && is_scalar( $enrollment['end'] ) ? (string) $enrollment['end'] : ''
			);
			$open   = $key === $shown;
			$item   = WPCPM_UI::inner_item();

			$listed .= ( $open ? (string) preg_replace( '/^(<li [^>]*)>/', '$1 aria-current="true">', $item, 1 ) : $item )
				. '<p class="wpcpm-student__earlier"><span class="wpcpm-student__earlier-name">' . esc_html( $name ) . '</span>'
				. ( '' !== $word ? ' ' . WPCPM_UI::tag( $word, WPCPM_Enrollment_States::tone( $state ) ) : '' )
				. ( '' !== $dates ? ' <span class="wpcpm-student__earlier-dates">' . esc_html( $dates ) . '</span>' : '' )
				. ( $open ? '' : sprintf(
					' <a href="%1$s">%2$s<span class="screen-reader-text"> %3$s</span></a>',
					esc_url( add_query_arg( 'wpcpm_enrollment', $key, $card ) . '#wpcpm-report-form' ),
					esc_html__( 'Open', 'wpcredits-program-manager' ),
					esc_html( '' !== $dates ? $name . ', ' . $dates : $name )
				) )
				. '</p>' . WPCPM_UI::inner_item_close();
		}

		$fold = WPCPM_UI::inner_open( array( 'title' => __( 'Earlier tracks', 'wpcredits-program-manager' ) ) )
			. WPCPM_UI::inner_list() . $listed . WPCPM_UI::inner_list_close() . WPCPM_UI::inner_close();

		echo $fold; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by WPCPM_UI, which escapes every value it prints, and rows that escape their own text.
	}

	/**
	 * The student's own identity block.
	 *
	 * @param WP_User $student Student.
	 * @param array   $program Program details.
	 */
	private static function render_identity( WP_User $student, array $program ) {
		$username = isset( $program['username'] ) ? (string) $program['username'] : '';

		// The same three-element shape as the mentor card - portrait, body, name - and the
		// same classes on the portrait, so the two columns are built the same way rather
		// than merely looking similar. It used to be a full-width `<header>` above both
		// columns, which is why it was sized like a page header.
		echo '<div class="wpcpm-student__card">';

		printf(
			'<img class="wpcpm-avatar wpcpm-avatar--lg" src="%1$s" width="88" height="88" alt="%2$s" loading="lazy" decoding="async" />',
			// Requested at twice the rendered size: these come from a fixed-size endpoint,
			// and asking for 88 gives a soft image on any retina screen.
			esc_url( WPCPM_Mentors_Dashboard::avatar_url( $username, $student->user_email, 176 ) ),
			esc_attr(
				sprintf(
					/* translators: %s: student name. */
					__( 'Profile photo of %s', 'wpcredits-program-manager' ),
					$student->display_name
				)
			)
		);

		echo '<div class="wpcpm-student__card-body">';
		// A paragraph, not a heading. It sits *inside* the section whose `<h3>` is directly
		// above it, and the `<h2>` it used to be would have nested a higher level inside a
		// lower one - which is a real outline error, not a styling preference.
		printf( '<p class="wpcpm-student__name">%s</p>', esc_html( $student->display_name ) );
		echo '</div>';

		echo '</div>';
	}

	/**
	 * The student's program details.
	 *
	 * @param array   $program Program details.
	 * @param WP_User $student The student whose page this is.
	 */
	private static function render_program( array $program, WP_User $student ) {
		$student_id = (int) $student->ID;
		$get        = static function ( $key ) use ( $program ) {
			return isset( $program[ $key ] ) ? (string) $program[ $key ] : '';
		};

		$username = $get( 'username' );
		$website  = $get( 'website' );
		$email    = '' !== $get( 'email' ) ? $get( 'email' ) : (string) $student->user_email;
		$team     = WPCPM_Mentors_Sync::resolve_stored( $get( 'team' ), 'teams' );
		// `program` is the display name the sync stored; `status` is the raw Airtable
		// value the label and the course link are both keyed on.
		$status = '' !== $get( 'status' ) ? $get( 'status' ) : $get( 'program' );

		$fields = array(
			// The Learn WordPress course for their track, so the syllabus is one click from the page
			// that says which track they are on. The cards' shared row: for a student waiting to
			// graduate it names the course they took, with the Pending graduation badge beside it.
			WPCPM_Program::program_field( $status, $student_id ),
			array(
				'label' => __( 'Internship duration', 'wpcredits-program-manager' ),
				'value' => WPCPM_Mentors_Dashboard::format_dates( $get( 'start' ), $get( 'end' ) ),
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

		echo '<section class="wpcpm-student__section">';
		echo '<h3 class="wpcpm-student__heading">' . esc_html__( 'My profile', 'wpcredits-program-manager' ) . '</h3>';

		self::render_identity( $student, $program );

		// Once the site keeps the record, a student's other enrollments, each to open read-only.
		self::render_earlier( $student );

		// Nothing synced yet. The identity card above still stands, so the section is not
		// empty - and rendering the table here would draw ten rows of "Not set", which
		// looks like missing data rather than data that has not arrived.
		if ( empty( $program ) ) {
			echo '<p class="wpcpm-dashboard__empty">' . (
				class_exists( 'WPCPM_People' ) && WPCPM_People::on_site()
					? esc_html__( 'Your program details are not here yet. They appear here once you are enrolled.', 'wpcredits-program-manager' )
					: esc_html__( 'Your program details have not been read from Airtable yet. They appear here after the next sync.', 'wpcredits-program-manager' )
			) . '</p>';
			echo '</section>';

			return;
		}

		echo '<table class="wpcpm-student__table"><tbody>';

		foreach ( $fields as $field ) {
			self::render_row( $field, $program, $student_id );
		}

		echo '</tbody></table>';
		echo '</section>';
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
	 * The section's heading is also what its module's mover calls it, so the arrows over My hours
	 * say My hours (TRACKS-3).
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
		$status = ! empty( $program['status'] ) ? (string) $program['status'] : ( isset( $program['program'] ) ? (string) $program['program'] : '' );
		// The course they are on, or for a student waiting to graduate the one they took, so the
		// course stays one click away for as long as the Program row names it.
		$course = WPCPM_Program::course_url( WPCPM_Program::course_status( $status, $student->ID ) );
		$report = isset( $program['link'] ) ? (string) $program['link'] : '';
		$name   = '';

		// Asked by the track's key, which the compiled tracks are read by: the live site never
		// reads a track post. A student waiting to graduate is asked by the course they took, as the
		// Tools section asks (`WPCPM_Sponsor_Tools`), so the two name the same partners; a student
		// on no track, Paused, finished, or waiting with no course the site knows, has none to show.
		$track    = WPCPM_Program::track( WPCPM_Program::course_status( $status, $student->ID ) );
		$partners = '' !== $track && class_exists( 'WPCPM_Track_Partners' ) ? WPCPM_Track_Partners::render_line( $track ) : '';

		if ( '' !== $course ) {
			$name = __( 'My course', 'wpcredits-program-manager' );

			// Two columns: the button that opens the course, and the one number a student
			// updates without having anything else to report. Anything more would be the
			// report form, which is the section below.
			echo '<section class="wpcpm-student__section wpcpm-student__links wpcpm-student__links--course">';
			echo '<h3 class="wpcpm-student__heading">' . esc_html( $name ) . '</h3>';
			echo '<div class="wpcpm-student__course-cols">';

			self::render_course_button( $course );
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

				echo '<section class="wpcpm-student__section wpcpm-student__links wpcpm-student__links--hours">';
				echo '<h3 class="wpcpm-student__heading">' . esc_html( $name ) . '</h3>';
				echo $hours; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Printed by render_hours(), which escapes every value it prints.
				echo $partners; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by WPCPM_Track_Partners::render_line(), which escapes every value it prints.
				echo '</section>';
			} elseif ( '' !== $partners ) {
				$name = __( 'Partners of your track', 'wpcredits-program-manager' );

				echo '<section class="wpcpm-student__section wpcpm-student__links wpcpm-student__links--partners">';
				echo '<h3 class="wpcpm-student__heading">' . esc_html( $name ) . '</h3>';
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
	 * The Report form section: the fields, and the prefilled form as a second route.
	 *
	 * @param array   $program The student's cached program row.
	 * @param WP_User $student The student.
	 */
	private static function render_report_form( array $program, WP_User $student ) {
		// The prefilled Airtable form is deliberately *not* linked from here any more. The fields
		// below are the report now, and offering a second route to the same record invited two
		// people - or one person twice - to fill the same thing in two ways.
		echo '<section class="wpcpm-student__section wpcpm-student__links wpcpm-student__links--report" id="wpcpm-report-form">';
		echo '<h3 class="wpcpm-student__heading">' . esc_html__( 'Report form', 'wpcredits-program-manager' ) . '</h3>';

		WPCPM_Student_Report_Form::render( $student, $program );

		// Under the report, in the same section and in disclosures of the same kind - because to a
		// student they are the same errand: the things this page asks them to fill in. They are not
		// the same record, though, and the note below the first one says so: the report is what
		// counts towards their credits, and the surveys are not marked, not seen by their
		// institution, and can be left alone without consequence.
		WPCPM_Student_Feedback::render( $student, $program );

		echo '</section>';
	}

	/**
	 * The mentor assigned to this student.
	 *
	 * @param array $mentor Mentor contact card.
	 */
	private static function render_mentor( array $mentor ) {
		echo '<section class="wpcpm-student__section wpcpm-student__section--mentor">';
		echo '<h3 class="wpcpm-student__heading">' . esc_html__( 'My mentor', 'wpcredits-program-manager' ) . '</h3>';

		// Parenthesized deliberately. PHP binds `&&` tighter than `||`, so this already
		// meant "no mentor at all, or one with neither a name nor a handle" - but a reader
		// has to know the precedence table to be sure, and a later edit that adds a third
		// clause would change the meaning silently.
		if ( empty( $mentor ) || ( empty( $mentor['name'] ) && empty( $mentor['username'] ) ) ) {
			echo '<p class="wpcpm-dashboard__empty">' . esc_html__( 'No mentor is assigned to you yet. An Administrator will introduce you to one.', 'wpcredits-program-manager' ) . '</p>';
			echo '</section>';

			return;
		}

		$get = static function ( $key ) use ( $mentor ) {
			return isset( $mentor[ $key ] ) ? (string) $mentor[ $key ] : '';
		};

		$username = $get( 'username' );
		$name     = $get( 'name' );

		echo '<div class="wpcpm-mentor-card">';

		printf(
			'<img class="wpcpm-avatar wpcpm-avatar--lg" src="%1$s" width="88" height="88" alt="%2$s" loading="lazy" decoding="async" />',
			esc_url( '' !== $get( 'avatar' ) ? $get( 'avatar' ) : WPCPM_Mentors_Dashboard::avatar_url( $username, $get( 'email' ), 176 ) ),
			esc_attr(
				sprintf(
					/* translators: %s: mentor name. */
					__( 'Profile photo of %s', 'wpcredits-program-manager' ),
					$name ? $name : $username
				)
			)
		);

		echo '<div class="wpcpm-mentor-card__body">';
		printf( '<p class="wpcpm-mentor-card__name">%s</p>', esc_html( $name ? $name : '@' . $username ) );

		if ( '' !== $get( 'jobline' ) ) {
			printf( '<p class="wpcpm-mentor-card__jobline">%s</p>', esc_html( $get( 'jobline' ) ) );
		}

		if ( '' !== $get( 'location' ) ) {
			printf( '<p class="wpcpm-mentor-card__location">%s</p>', esc_html( $get( 'location' ) ) );
		}

		$teams = ( isset( $mentor['teams'] ) && is_array( $mentor['teams'] ) ) ? $mentor['teams'] : array();

		if ( ! empty( $teams ) ) {
			echo '<p class="wpcpm-mentor-card__teams">';
			printf( '<span class="wpcpm-mentor-card__teams-label">%s</span> ', esc_html__( 'Teams', 'wpcredits-program-manager' ) );
			foreach ( $teams as $team ) {
				// Linked for the same reason the student's team is: a team name is only
				// useful next to the place you would go to join it. `links()` escapes.
				printf( '<span class="wpcpm-badge">%s</span> ', wp_kses_post( WPCPM_Contribution_Teams::links( $team ) ) );
			}
			echo '</p>';
		}

		echo '</div>';
		echo '</div>';

		echo '<table class="wpcpm-student__table"><tbody>';

		self::render_row(
			array(
				'label'    => __( 'Email', 'wpcredits-program-manager' ),
				'value'    => $get( 'email' ),
				'url'      => $get( 'email' ) ? 'mailto:' . $get( 'email' ) : '',
				'external' => false,
				'icon'     => 'email',
			)
		);
		self::render_row(
			array(
				'label' => __( 'Slack', 'wpcredits-program-manager' ),
				'value' => $get( 'slack' ),
				'url'   => $get( 'slack' ) ? WPCPM_Mentors_Dashboard::slack_url() : '',
				'icon'  => 'slack',
			)
		);
		self::render_row(
			array(
				'label' => __( 'WordPress.org', 'wpcredits-program-manager' ),
				'value' => '' !== $username ? '@' . $username : '',
				'url'   => $get( 'profile' ),
				'icon'  => 'profile',
			)
		);
		self::render_row(
			array(
				'label' => __( 'Website', 'wpcredits-program-manager' ),
				'value' => $get( 'website_label' ),
				'url'   => $get( 'website' ),
				'icon'  => 'website',
			)
		);
		self::render_row(
			array(
				'label' => __( 'GitHub', 'wpcredits-program-manager' ),
				'value' => '' !== $get( 'github' ) ? preg_replace( '#^https?://#', '', untrailingslashit( $get( 'github' ) ) ) : '',
				'url'   => $get( 'github' ),
				'icon'  => 'code',
			)
		);

		echo '</tbody></table>';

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

		return $html . '</div>';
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
	 * Add a toolbar link.
	 *
	 * @param WP_Admin_Bar $admin_bar Admin bar.
	 */
	public static function admin_bar_link( $admin_bar ) {
		if ( ! $admin_bar instanceof WP_Admin_Bar ) {
			return;
		}

		$is_student = self::card_gate( 'S7' );

		if ( ! $is_student && ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			return;
		}

		$page = self::page_url();

		if ( '' === $page ) {
			return;
		}

		$admin_bar->add_node(
			array(
				'id'    => 'wpcpm-my-program',
				'title' => __( 'Student Report Card', 'wpcredits-program-manager' ),
				'href'  => $page,
			)
		);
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
