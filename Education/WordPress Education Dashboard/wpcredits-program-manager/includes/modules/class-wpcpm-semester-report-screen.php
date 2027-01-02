<?php
/**
 * The semester report's screen, its handlers, and the document they print.
 *
 * Kept apart from `WPCPM_Semester_Report`, which generates and stores and never learns who
 * is asking, exactly as `WPCPM_Institution_Import_Form` is kept apart from
 * `WPCPM_Institution_Import`. This file is the half that touches the request: it reads
 * `$_POST` and the query string, resolves who the reader is, asks the policy, and hands
 * everything else to that module.
 *
 * The split matters more here than it does for the import, because this module's whole
 * subject is consent. Which students may be named, whose words may be quoted and what is
 * withheld are decided in the other file against the students' own answers; nothing in
 * here can widen any of it. The handler that saves cannot touch a quote's text, the
 * handler that prints cannot see a student the live consent check has dropped, and the
 * only thing a form on this screen adds to the document is the institution's own prose.
 *
 * @package WPCreditsProgramManager
 */

defined( 'ABSPATH' ) || exit;

/**
 * Draw the semester report, edit it, and print it.
 *
 * One `render_document()` draws both surfaces. A report that read one way on the dashboard
 * and another on paper would make the screen a preview of something else, and the thing a
 * school checks before sending a report to its rector is the screen.
 */
final class WPCPM_Semester_Report_Screen {

	/**
	 * The cohort the address asks to edit: `?wpcpm_report=2026-H1` on the dashboard page.
	 *
	 * A cohort key and never a post ID. The report a reader may open is the one their own
	 * institution has for that semester, and `find()` looks it up from the institution the
	 * page has already resolved, so there is no post ID in the address to walk.
	 */
	const ARG = 'wpcpm_report';

	/** The `admin_post_` action that generates a report for one cohort. */
	const ACTION_GENERATE = 'wpcpm_report_generate';

	/** The `admin_post_` action the editing form posts to. */
	const ACTION_SAVE = 'wpcpm_semester_report_save';

	/** The `admin_post_` action that re-reads the students' consent. */
	const ACTION_REFRESH_CONSENT = 'wpcpm_report_refresh_consent';

	/** The `admin_post_` action that approves a draft, which is when the institution first sees it. */
	const ACTION_APPROVE = 'wpcpm_report_approve';

	/**
	 * The editor form's field for the approve nonce (Scan release 2, INS-03): Approve is a button of the editor's own
	 * form, whose `_wpnonce` is the save's, so the approve nonce travels beside it under a name of its own.
	 */
	const FIELD_APPROVE_NONCE = 'wpcpm_approve_nonce';

	/** Which save of the report Approve on As it prints was pressed over: the moment it was last saved, as the page showed it (1.123.145). */
	const FIELD_READ = 'read';
	/** The `admin_post_` action a program manager presses to draft one institution's cohort now. */
	const ACTION_DRAFT = 'wpcpm_report_draft';
	/** The daily job that drafts every cohort that is due. Scheduled by `WPCPM_Institutions::schedule_cron()`. */
	const CRON_AUTODRAFT = 'wpcpm_report_autodraft';
	/**
	 * Drafts one run of the job writes; the rest wait for tomorrow.
	 *
	 * Each draft is a full set of Airtable reads, and a day on which twelve cohorts end at
	 * once is a day the base should not be read twelve times in one request.
	 *
	 * @var int
	 */
	const AUTODRAFT_PER_RUN = 10;
	/** Draft now presses one account may make in a day, for the same reason. */
	const DRAFTS_PER_DAY = 20;

	/** The `admin_post_` action that opens an approved report for editing again. */
	const ACTION_REOPEN = 'wpcpm_report_reopen';

	/** The `admin_post_` action that puts one revision back. */
	const ACTION_RESTORE = 'wpcpm_report_restore';

	/** The `admin_post_` action that asks students the two permission questions. */
	const ACTION_ASK = 'wpcpm_report_ask';

	/**
	 * The class of a line on the parts that is a control's hint (the stash sentence, the sentence about asking): the
	 * print sheet leaves it off the paper, as it leaves today's controls (`report-print.css`).
	 */
	const HINT = 'wpcpm-report-hint';

	/** The `admin_post_` **GET** action that prints the standalone document. */
	const ACTION_PRINT = 'wpcpm_report_print';

	/** The outcome of a save a colleague's save overtook: the save form's own refusal (Gate B round 2, F2). */
	const STALE = 'stale';

	/** Where a message about a report is left for the reader. */
	const FLASH = 'institution_report';

	/** The stylesheet handle, registered so the screen and the document share one URL. */
	const STYLE = 'wpcpm-report-print';

	/** The stylesheet, inlined into the printed document and enqueued on the screen. */
	const STYLE_FILE = 'assets/css/report-print.css';

	/** The print script's handle. */
	const SCRIPT = 'wpcpm-report-print';

	/** The print script. */
	const SCRIPT_FILE = 'assets/js/report-print.js';

	/**
	 * The script of Write, the page a draft is written on: it asks before the page is left with unsaved words, and keeps a
	 * closed section's line as its box is (1.123.145).
	 */
	const EDITOR_SCRIPT = 'wpcpm-report-editor';

	/** Its file. */
	const EDITOR_SCRIPT_FILE = 'assets/js/report-editor.js';

	/** Letters of a section's words its closed line shows at most; assets/js/report-editor.js has the same number. */
	const FIRST_WORDS = 80;

	/** Prefix of the `add_option()` row that holds one institution-and-cohort generation. */
	const LOCK_PREFIX = 'wpcpm_report_gen_';

	/** The mark on the list of drafts to tell of, while the email about them is sent (`tell_of_drafts()`). */
	private const TELLING = 'telling';

	/** Longer than a generation can take, after which a lock belonged to a dead request. */
	const LOCK_TIMEOUT = 300;

	/** How long one save of a report keeps the others waiting, in seconds: a save that died is not in the way after it. */
	const SAVE_LOCK = 30;

	/** The form a report is written in, for the button that approves it from its own step (1.123.145). */
	const WRITE_FORM = 'wpcpm-report-write';

	/** Prefix of the option holding the students an `ACTION_ASK` press could not reach yet. */
	const QUEUE_PREFIX = 'wpcpm_report_ask_';

	/** The cron hook that sends the rest of an `ACTION_ASK` press. */
	const CRON_ASK = 'wpcpm_report_ask_queue';

	/** How many consent mails one press, or one drain of the queue, sends. */
	const ASK_PER_RUN = 25;

	/** Never a second consent mail to the same student inside this. */
	const ASK_AGAIN_AFTER = 30 * DAY_IN_SECONDS;

	/** User meta stamping when a student was last asked. Design spec section 9. */
	const META_ASKED = 'wpcpm_report_consent_asked';

	/** User meta holding one editor's refused save, so a race cannot eat their paragraph. */
	const META_STASH = 'wpcpm_report_stash';

	/** What the asking's lock puts before the cohort in its name, so it is never the generation's lock (Scan release 2). */
	const ASK_LOCK = 'ask|';

	/**
	 * How long, in seconds, typing kept for the question page's link back is offered (Scan release 2): ten minutes,
	 * as long as the plugin keeps a refused form's typing (`WPCPM_Typed_Text::KEPT_FOR`).
	 */
	const ASKED_FOR = 600;

	/** The mail log's labels: the consent request, a draft landing, an approval. */
	const MAIL_CONTEXT  = 'report-consent';
	const MAIL_DRAFTED  = 'report-drafted';
	const MAIL_DRAFTS   = 'reports-drafted';
	const MAIL_APPROVED = 'report-approved';

	/**
	 * Hooks.
	 *
	 * The style and the script are registered on `init` rather than on an enqueue hook for
	 * the reason `WPCPM_Agreement_Generate` records: the printed document is echoed from
	 * `admin-post.php`, where no enqueue pass runs, and the registration exists so that the
	 * URL the document prints and the URL the site would enqueue are one string in one place.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_assets' ) );

		add_action( 'admin_post_' . self::ACTION_GENERATE, array( __CLASS__, 'handle_generate' ) );
		add_action( 'admin_post_' . self::ACTION_SAVE, array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_' . self::ACTION_REFRESH_CONSENT, array( __CLASS__, 'handle_refresh_consent' ) );
		add_action( 'admin_post_' . self::ACTION_APPROVE, array( __CLASS__, 'handle_approve' ) );
		add_action( 'admin_post_' . self::ACTION_DRAFT, array( __CLASS__, 'handle_draft' ) );
		add_action( 'admin_post_' . self::ACTION_REOPEN, array( __CLASS__, 'handle_reopen' ) );
		add_action( 'admin_post_' . self::ACTION_RESTORE, array( __CLASS__, 'handle_restore' ) );
		add_action( 'admin_post_' . self::ACTION_ASK, array( __CLASS__, 'handle_ask' ) );
		add_action( 'admin_post_' . self::ACTION_PRINT, array( __CLASS__, 'handle_print' ) );

		add_action( self::CRON_ASK, array( __CLASS__, 'drain_ask' ) );
		add_action( self::CRON_AUTODRAFT, array( __CLASS__, 'autodraft_tick' ) );
	}

	/**
	 * Register (but do not enqueue) the report's stylesheet and print script.
	 *
	 * The stylesheet depends on the institution dashboard's, which is where the tokens, the
	 * card rhythm and the disclosure component come from. One file dresses both surfaces:
	 * on the dashboard it inherits those tokens, and in the printed document, which has no
	 * theme and no other stylesheet, it falls back to its own values. Two files would be two
	 * chances for the screen and the paper to disagree about what the report looks like,
	 * which is exactly what a school checks before it sends one out.
	 */
	public static function register_assets() {
		if ( ! wp_style_is( self::STYLE, 'registered' ) ) {
			$deps = array();

			if ( class_exists( 'WPCPM_Institutions_Dashboard' ) ) {
				WPCPM_Institutions_Dashboard::register_assets();
				$deps[] = WPCPM_Institutions_Dashboard::STYLE;
			}

			wp_register_style( self::STYLE, WPCPM_PLUGIN_URL . self::STYLE_FILE, $deps, WPCPM_VERSION );
		}

		if ( ! wp_script_is( self::SCRIPT, 'registered' ) ) {
			wp_register_script( self::SCRIPT, WPCPM_PLUGIN_URL . self::SCRIPT_FILE, array(), WPCPM_VERSION, true );
		}
	}

	/**
	 * The URL the printed document loads its script from.
	 *
	 * Built rather than read back out of the registry, for the reason
	 * `WPCPM_Agreement_Generate::script_url()` records: the document is echoed from a request
	 * that may not have reached `init` in the ordinary way, and a URL that is sometimes there
	 * and sometimes empty is worse than one that is always the same.
	 *
	 * @return string
	 */
	public static function script_url() {
		return WPCPM_PLUGIN_URL . self::SCRIPT_FILE . '?ver=' . rawurlencode( WPCPM_VERSION );
	}

	/*
	 * The screen
	 * --------------------------------------------------------------------
	 */

	/**
	 * Draw the semester report card on the institution dashboard.
	 *
	 * **Nothing is drawn at all when the data half is absent.** Phase 6 lands as two files
	 * and a checkout may hold one of them, so a missing `WPCPM_Semester_Report` leaves a gap
	 * on the page rather than a fatal on the page a partner institution was invited to. That
	 * is the same promise `WPCPM_Institutions_Dashboard::card()` makes about this class.
	 *
	 * Of `$context` only `module_titled` is read: every card on this page's dashboard is called
	 * with the same array, and with that key the view's head has said which report is open
	 * (`head()`), so the card does not. Who may manage is decided from the policy, not from
	 * `can_manage`.
	 *
	 * @param string $record  Airtable Institutions record ID, already resolved by the page.
	 * @param array  $context The dashboard's context.
	 */
	public static function render( $record, array $context = array() ) {
		$shown = self::shown( $record );

		if ( array() === $shown ) {
			return;
		}

		$record  = trim( (string) $record );
		$manager = $shown['manager'];
		$cohort  = $shown['cohort'];
		$report  = $shown['report'];

		wp_enqueue_style( self::STYLE );

		// **Read once, here**, at the top of the card, and printed first: `WPCPM_Flash::take()`
		// empties the channel, so the message is taken before anything else is drawn.
		$flash = WPCPM_Flash::take( self::FLASH );
		$flash = is_array( $flash ) ? $flash : array();

		// The card is the Semester reports view's block on the shared parts (design 6.3): the view's head names it, so it
		// prints no head of its own (M22) and keeps its anchor. Who is drawn what is decided in `shown()`.
		echo '<section class="wpcpm-ui-block" id="wpcpm-report">';

		// A refused save is said at the save form, after the report's header and the form's own intro and directly over
		// it (Gate B round 2, F2); every other outcome at the block's top.
		$at_form = $report instanceof WP_Post && $manager && isset( $flash['status'] ) && self::STALE === (string) $flash['status'];

		if ( ! $at_form ) {
			self::render_message( $flash );
		}

		if ( $report instanceof WP_Post ) {
			if ( empty( $context['module_titled'] ) ) {
				self::render_header( $report );
			}

			if ( $manager ) {
				self::render_editor( $report, $record, $at_form ? $flash : array() );
			} else {
				self::render_reading( $report );
			}
		} elseif ( $manager ) {
			self::render_index( $record, $cohort, true );
		} else {
			self::render_member_index( $record );
		}

		echo '</section>';
	}

	/**
	 * Which report is open, for the head of the view the card stands on: the semester as the list names it, the state's
	 * tag and the facts. Asked of the fence as `render()` asks it, so a draft is named to nobody it is not shown to.
	 *
	 * @param string $record Airtable Institutions record ID, already resolved by the page.
	 * @return array{name: string, tag: array, facts: array}|array{} Empty while the list is shown.
	 */
	public static function head( $record ) {
		$shown = self::shown( $record );

		return isset( $shown['report'] ) && $shown['report'] instanceof WP_Post ? self::header( $shown['report'] ) : array();
	}

	/**
	 * What the card shows this reader: whether they are a manager, the semester asked for and its report, if it is one
	 * they are shown; or nothing at all.
	 *
	 * @param string $record Airtable Institutions record ID.
	 * @return array{manager: bool, cohort: string, report: WP_Post|null}|array{} Empty when the card draws nothing.
	 */
	private static function shown( $record ) {
		if ( ! class_exists( 'WPCPM_Semester_Report' ) || ! WPCPM_Mentors_Sync::is_record_id( $record ) ) {
			return array();
		}

		$record = trim( (string) $record );

		// The render-from-cache pattern of design spec 5.4. The dashboard has already asked
		// whether this reader may be here at all; this asks the narrower question, because a
		// school that may read its roster is not automatically a school that may read a
		// document quoting its students.
		$decision = WPCPM_Institution_Policy::decide(
			WPCPM_Institution_Policy::ACT_VIEW_SEMESTER_REPORT,
			WPCPM_Institution_Policy::subject_institution( $record )
		);

		if ( empty( $decision['allowed'] ) ) {
			return array();
		}

		// The ground decides which page this is. A manager gets the editor and the index;
		// an institution gets its approved reports and a sentence about the rest (design
		// of 4 September 2026, decision 1).
		$manager = isset( $decision['ground'] ) && WPCPM_Institution_Policy::GROUND_MANAGER === $decision['ground'];
		$cohort  = self::cohort_from_request();
		$report  = '' === $cohort ? null : WPCPM_Semester_Report::find( $record, $cohort );

		// **A draft does not exist for the institution.** An address naming its cohort lands
		// on the list, which says the report is being prepared; the editor, the forms and the
		// document are a manager's until approval.
		if ( ! $manager && $report instanceof WP_Post && WPCPM_Semester_Report::STATE_APPROVED !== WPCPM_Semester_Report::state( $report ) ) {
			$report = null;
			$cohort = '';
		}

		return array(
			'manager' => $manager,
			'cohort'  => $cohort,
			'report'  => $report instanceof WP_Post ? $report : null,
		);
	}

	/**
	 * A form's hidden fields: its nonce, then each field in the order given. Today's markup prints the nonce through
	 * `wp_nonce_field()`; the parts' through `WPCPM_UI::nonce()`, the same name, value and referer with no id, so two
	 * forms on one page repeat none. One rule for both, so a form posts what it posts on either.
	 *
	 * @param string $nonce_action The nonce's action.
	 * @param array  $fields       Name to value; an int is printed as one.
	 * @param bool   $parts        Whether the form is drawn on the shared parts.
	 * @return string Escaped markup.
	 */
	private static function hidden_fields( $nonce_action, array $fields, $parts ) {
		$out = $parts ? WPCPM_UI::nonce( (string) $nonce_action ) : (string) wp_nonce_field( $nonce_action, '_wpnonce', true, false );

		foreach ( $fields as $name => $value ) {
			$out .= is_int( $value )
				? sprintf( '<input type="hidden" name="%1$s" value="%2$d" />', esc_attr( (string) $name ), $value )
				: sprintf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( (string) $name ), esc_attr( (string) $value ) );
		}

		return $out;
	}

	/**
	 * The tone of a report's state tag on the parts: Approved green, Draft and every other state neutral (design 6.3).
	 *
	 * @param string $state `draft` or `approved`.
	 * @return string
	 */
	private static function state_tone( $state ) {
		return WPCPM_Semester_Report::STATE_APPROVED === $state ? 'green' : '';
	}

	/**
	 * The cohort the address asks for, or an empty string when it asks for nothing usable.
	 *
	 * Public for the reason `WPCPM_Institution_Roster_View::cohort_from_request()` is: two
	 * readers of one argument are two chances to disagree about which semester is on screen.
	 *
	 * @return string A cohort key, or ''.
	 */
	public static function cohort_from_request() {
		$asked = WPCPM_Request::text( self::ARG );

		return WPCPM_Cohort::is_key( $asked ) ? $asked : '';
	}

	/**
	 * The address of one cohort's report on the dashboard page: the Semester reports view, which draws the card
	 * (`card_url()`), at the card. Not escaped: `esc_url()` where it is printed.
	 *
	 * @param string $cohort A cohort key.
	 * @return string
	 */
	public static function report_url( $cohort ) {
		if ( ! class_exists( 'WPCPM_Institutions_Dashboard' ) || ! WPCPM_Cohort::is_key( $cohort ) ) {
			return '';
		}

		return WPCPM_Institutions_Dashboard::card_url( 'report', '', '', array( self::ARG => (string) $cohort ) );
	}

	/**
	 * The address the report's mails link, as it always was: the page with the semester, at the card. The page
	 * opens the Semester reports view for it (`WPCPM_Institutions_Dashboard::asked_view()`), so the mails already
	 * sent and the ones sent now read alike. Public for the mails' example values
	 * (`includes/mail/templates/reports.php`), so a test send links what the mail links.
	 *
	 * @param string $cohort A cohort key.
	 * @return string
	 */
	public static function mail_url( $cohort ) {
		$page = class_exists( 'WPCPM_Institutions_Dashboard' ) ? WPCPM_Institutions_Dashboard::page_url() : '';

		if ( '' === $page || ! WPCPM_Cohort::is_key( $cohort ) ) {
			return '';
		}

		return add_query_arg( self::ARG, (string) $cohort, $page ) . '#wpcpm-report';
	}

	/**
	 * Every semester this institution has students in, or still has a report about, and what
	 * it has written for each.
	 *
	 * `cohorts_with_reports()` is the union of the roster's own cohorts and every cohort a
	 * report still exists for: a report is a document the institution was already mailed a
	 * link to, and a later sync re-dating or removing the roster rows it was drafted from
	 * must not take that link off the card.
	 *
	 * @param string $record     Institutions record ID.
	 * @param string $asked      The cohort the address named, when no report exists for it.
	 * @param bool   $can_manage Whether the viewer holds CAP_MANAGE.
	 */
	private static function render_index( $record, $asked, $can_manage ) {
		$may_edit = self::may_edit( $record );
		// Kept whole under the view's head on the parts: each of its clauses is a fact the head does not say (what a
		// report holds, and that it names a student only with their word).
		$lede = __( 'A semester report is a snapshot of one term: how many students took part, what they worked on, and what they said about it. It names a student only if that student said it may.', 'wpcredits-program-manager' );

		echo WPCPM_UI::intro( $lede ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().

		if ( '' !== $asked ) {
			$none = sprintf(
				/* translators: %s: a semester, e.g. "January to June 2026". */
				__( 'There is no report for %s yet.', 'wpcredits-program-manager' ),
				WPCPM_Cohort::label( $asked )
			);

			echo WPCPM_UI::intro( $none ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
		}

		$rows = self::index_rows( $record, $may_edit );

		if ( empty( $rows ) ) {
			$empty = __( 'There are no students on this roster yet, so there is no semester to report on.', 'wpcredits-program-manager' );

			echo WPCPM_UI::list_empty( $empty ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::list_empty().

			return;
		}

		self::render_index_parts( $rows, $record, $can_manage );
	}

	/**
	 * An Administrator's index, one row per semester: the semester, and either its report (its state and the address
	 * that opens it) or, with no report, the first draft to write (`generate`) when the reader may edit, else a line
	 * saying none is written (`none`).
	 *
	 * @param string $record   Institutions record ID.
	 * @param bool   $may_edit Whether the reader may write the school's reports.
	 * @return array[] Each: cohort, kind (report, generate, none), and for a report its post, state and url.
	 */
	private static function index_rows( $record, $may_edit ) {
		$rows = array();

		foreach ( self::cohorts_with_reports( $record ) as $cohort ) {
			$post = WPCPM_Semester_Report::find( $record, $cohort );

			if ( $post instanceof WP_Post ) {
				$rows[] = array(
					'cohort' => $cohort,
					'kind'   => 'report',
					'post'   => $post,
					'url'    => self::keep_view( self::report_url( $cohort ), $record ),
					'state'  => WPCPM_Semester_Report::state( $post ),
				);
			} else {
				$rows[] = array(
					'cohort' => $cohort,
					'kind'   => $may_edit ? 'generate' : 'none',
				);
			}
		}

		return $rows;
	}

	/**
	 * The word of an index row's link to a report.
	 *
	 * @return string
	 */
	private static function open_word() {
		return __( 'Open', 'wpcredits-program-manager' );
	}

	/**
	 * The state of a semester with no report, for a reader who may not write one.
	 *
	 * @return string
	 */
	private static function unwritten_word() {
		return __( 'Not written yet', 'wpcredits-program-manager' );
	}

	/**
	 * An Administrator's index on the shared parts (design 2.8, 6.3): a list, each semester a row named whole, its
	 * report's state a tag (Approved green, Draft neutral) and Open its quiet action; a semester with no report offers
	 * Write the first draft, its form the row's action; one nobody may write says so in a neutral tag.
	 *
	 * @param array[] $rows       From index_rows().
	 * @param string  $record     Institutions record ID.
	 * @param bool    $can_manage Whether the viewer holds CAP_MANAGE.
	 */
	private static function render_index_parts( array $rows, $record, $can_manage ) {
		$out = WPCPM_UI::list_open();

		foreach ( $rows as $row ) {
			$label = WPCPM_Cohort::label( $row['cohort'] );
			$args  = array( 'name_html' => WPCPM_UI::whole( $label ) );

			if ( 'report' === $row['kind'] ) {
				$args['tag'] = array(
					'words' => WPCPM_Semester_Report::state_label( $row['state'] ),
					'tone'  => self::state_tone( $row['state'] ),
				);

				if ( '' !== $row['url'] ) {
					$args['actions'] = array(
						WPCPM_UI::button(
							array(
								'label'   => self::open_word(),
								'kind'    => 'quiet',
								'href'    => $row['url'],
								'context' => $label,
								'side'    => 'front',
							)
						),
					);
				}
			} elseif ( 'generate' === $row['kind'] ) {
				$args['actions'] = array( self::generate_form( $record, $row['cohort'], $can_manage ) );
			} else {
				$args['tag'] = array(
					'words' => self::unwritten_word(),
					'tone'  => '',
				);
			}

			$out .= WPCPM_UI::row( $args );
		}

		echo $out . WPCPM_UI::list_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts; the form escaped in generate_form().
	}

	/**
	 * The address every form on a report posts to.
	 *
	 * For an administrator it names the institution the page is showing, because a press that
	 * acts on nothing, such as Save on a report removed in another tab, has no report to read
	 * its institution from, and a post to `admin-post.php` carries the form's fields and none
	 * of the query string of the page it was on. Without it that press lands on the first
	 * institution with a member. A member's form posts to the bare address: their own membership
	 * places them. A press that acts on something still takes its institution from the report and
	 * never from this address, unless what it acted on names no institution; `leave()` says so.
	 *
	 * @param string $record Institutions record ID the page is showing.
	 * @return string
	 */
	private static function post_url( $record ) {
		$url    = admin_url( 'admin-post.php' );
		$record = trim( (string) $record );

		if ( '' !== $record && current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			$url = add_query_arg( WPCPM_Institution_Roster::ARG_VIEW, $record, $url );
		}

		return $url;
	}

	/**
	 * A link to the Institution Dashboard that keeps the institution the page is showing.
	 *
	 * For an administrator it names that institution, because a link they follow reaches
	 * `resolve_institution()`, which reads the switcher on that branch alone: without it the page
	 * shows the first institution with a member, so Open on one school's semester lands on another
	 * school's card. A member's link is the address it
	 * always was, since their own membership already places them. This is the rule `post_url()`
	 * writes for the forms, written once more for the links that are not forms, with one check
	 * more: the record must read as a record ID, so nothing else is ever written into an address.
	 *
	 * `mail_url()` stays the bare address and does not call this: the mails are built from it,
	 * the mail to an institution's accounts goes to members, who need no switcher, and the mail to
	 * the Administrators adds the institution it was drafted for itself (`drafted_message()`).
	 *
	 * @param string $url    The address, or '' when the dashboard page is not published.
	 * @param string $record Institutions record ID the page is showing.
	 * @return string
	 */
	private static function keep_view( $url, $record ) {
		$record = trim( (string) $record );

		if ( '' !== $url && WPCPM_Mentors_Sync::is_record_id( $record ) && current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			$url = add_query_arg( WPCPM_Institution_Roster::ARG_VIEW, $record, $url );
		}

		return $url;
	}

	/**
	 * The Write the first draft form: its address, lock, busy words and hidden fields, and its one button the row's
	 * quiet action, naming the semester for a screen reader, since every such row's button says the same words.
	 *
	 * @param string $record     Institutions record ID.
	 * @param string $cohort     The cohort to generate.
	 * @param bool   $can_manage Whether the viewer holds CAP_MANAGE.
	 * @return string Escaped markup.
	 */
	private static function generate_form( $record, $cohort, $can_manage ) {
		$url = admin_url( 'admin-post.php' );

		if ( $can_manage ) {
			$url = add_query_arg( array( WPCPM_Institution_Roster::ARG_VIEW => $record ), $url );
		}

		$label = __( 'Write the first draft', 'wpcredits-program-manager' );
		$out   = sprintf(
			'<form method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s">',
			esc_url( $url ),
			esc_attr__( 'Reading the program records', 'wpcredits-program-manager' )
		);

		$out .= self::hidden_fields(
			self::ACTION_GENERATE . '_' . $record,
			array(
				'action' => self::ACTION_GENERATE,
				'cohort' => (string) $cohort,
			),
			true
		);

		$out .= WPCPM_UI::button(
			array(
				'label'   => $label,
				'kind'    => 'quiet',
				'context' => WPCPM_Cohort::label( $cohort ),
				'side'    => 'front',
			)
		);

		return $out . '</form>';
	}

	/**
	 * The institution's card: approved reports to read and print, and a sentence per draft.
	 *
	 * No `<form>` is drawn here: no nonce, no post ID, no submit path in markup nobody may
	 * submit, the rule the Student Report Card follows for a viewer who may not save.
	 *
	 * @param string $record Institutions record ID.
	 */
	private static function render_member_index( $record ) {
		$approved = array();
		$drafts   = array();

		// Read off the reports themselves, not a per-cohort find() over the roster's list: a
		// report a sync's re-dated rows would drop from cohorts_of() still belongs on this
		// institution's own card, since it is a document the institution was already mailed
		// a link to.
		foreach ( WPCPM_Semester_Report::reports_of( $record ) as $cohort => $post ) {
			if ( WPCPM_Semester_Report::STATE_APPROVED === WPCPM_Semester_Report::state( $post ) ) {
				$approved[ $cohort ] = $post;
			} else {
				$drafts[] = $cohort;
			}
		}

		// An empty half under a heading reads as something that failed to load; the Updates
		// column learned that, and so does this card.
		if ( empty( $approved ) && empty( $drafts ) ) {
			$empty = __( 'No semester report has been published for your institution yet.', 'wpcredits-program-manager' );

			echo WPCPM_UI::list_empty( $empty ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::list_empty().

			return;
		}

		self::render_member_index_parts( $approved, $drafts );
	}

	/**
	 * A school's index on the shared parts (design 2.8, 6.3): one list, each approved report a row named whole, its
	 * state the green tag, "Approved on" and the day whole its fact (none where no day is stamped), View and Download
	 * PDF its quiet actions; then each semester being prepared, a row named by its semester, today's sentence its fact,
	 * and no action.
	 *
	 * @param WP_Post[] $approved The approved reports, by cohort.
	 * @param string[]  $drafts   The cohorts whose reports are being prepared.
	 */
	private static function render_member_index_parts( array $approved, array $drafts ) {
		$out = WPCPM_UI::list_open();

		foreach ( $approved as $cohort => $post ) {
			$label   = WPCPM_Cohort::label( $cohort );
			$day     = self::approved_day( $post );
			$url     = self::report_url( $cohort );
			$actions = array();

			if ( '' !== $url ) {
				$actions[] = WPCPM_UI::button(
					array(
						'label'   => self::view_word(),
						'kind'    => 'quiet',
						'href'    => $url,
						'context' => $label,
						'side'    => 'front',
					)
				);
			}

			$actions[] = WPCPM_UI::button(
				array(
					'label'   => self::pdf_word(),
					'kind'    => 'quiet',
					'href'    => self::print_url( $post->ID ),
					'context' => $label,
					'side'    => 'front',
				)
			);

			$out .= WPCPM_UI::row(
				array(
					'name_html' => WPCPM_UI::whole( $label ),
					'tag'       => array(
						'words' => WPCPM_Semester_Report::state_label( WPCPM_Semester_Report::STATE_APPROVED ),
						'tone'  => self::state_tone( WPCPM_Semester_Report::STATE_APPROVED ),
					),
					'facts'     => '' === $day ? array() : array( array( 'html' => sprintf( esc_html( self::approved_on_format() ), WPCPM_UI::whole( $day ) ) ) ),
					'actions'   => $actions,
				)
			);
		}

		// A semester being prepared is named by its semester, as every row is; today's sentence is its muted fact, with no
		// tag and no action.
		foreach ( $drafts as $cohort ) {
			$label = WPCPM_Cohort::label( $cohort );
			$out  .= WPCPM_UI::row(
				array(
					'name_html' => WPCPM_UI::whole( $label ),
					'facts'     => array( sprintf( self::preparing_format(), $label ) ),
				)
			);
		}

		echo $out . WPCPM_UI::list_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts and here.
	}

	/**
	 * The day an approved report was approved, as the site writes a day, or '' when no approval is stamped.
	 *
	 * @param WP_Post $post The report.
	 * @return string
	 */
	private static function approved_day( WP_Post $post ) {
		$stamp = WPCPM_Semester_Report::approved_at( $post );

		return empty( $stamp['at'] ) ? '' : (string) wp_date( get_option( 'date_format' ), (int) $stamp['at'] );
	}

	/**
	 * "Approved on" and a day, as a format.
	 *
	 * @return string
	 */
	private static function approved_on_format() {
		/* translators: %s: a date. */
		return __( 'Approved on %s', 'wpcredits-program-manager' );
	}

	/**
	 * A semester being prepared, as a format.
	 *
	 * @return string
	 */
	private static function preparing_format() {
		/* translators: %s: a semester, e.g. "January to June 2026". */
		return __( 'Your semester report for %s is being prepared by the program team.', 'wpcredits-program-manager' );
	}

	/**
	 * The word of a school's link to read a report.
	 *
	 * @return string
	 */
	private static function view_word() {
		return __( 'View', 'wpcredits-program-manager' );
	}

	/**
	 * The word of a link to a report's PDF.
	 *
	 * @return string
	 */
	private static function pdf_word() {
		return __( 'Download PDF', 'wpcredits-program-manager' );
	}

	/**
	 * One approved report, for the institution to read: the PDF button, the document.
	 *
	 * The manager's ground is tried first, so a reader who holds `CAP_MANAGE` is drawn the editor
	 * and never this view. The way back to the list stands in the view's head.
	 *
	 * @param WP_Post $post The report.
	 */
	private static function render_reading( WP_Post $post ) {
		$pdf = WPCPM_UI::button(
			array(
				'label' => self::pdf_word(),
				'kind'  => 'secondary',
				'href'  => self::print_url( $post->ID ),
				'side'  => 'front',
			)
		);

		echo WPCPM_UI::actions( array( $pdf ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render_document() escapes every value it interpolates; escaping it again would print its own markup.
		echo self::document_parts( $post );
	}

	/**
	 * The document as the screen draws it, on the shared parts: today's document, its title an h2 (the view's H1 is the
	 * page's one name; the title's look is its class's), in a block of its own that lets a word longer than the area
	 * break (a school's name in its title, a student's in a quote).
	 *
	 * @param WP_Post $post The report.
	 * @return string HTML; render_document() escapes every value it interpolates.
	 */
	private static function document_parts( WP_Post $post ) {
		return '<div class="wpcpm-ui-doc">' . self::render_document( $post, false, 'h2' ) . '</div>';
	}

	/**
	 * The Draft now form, for the manager screens to draw beside a cohort that is due.
	 *
	 * Here rather than in `WPCPM_Institutions` so the action name and the nonce it is keyed
	 * to are written once, beside the handler that checks them. The nonce is not keyed to the
	 * record: the capability is the gate, and one form per due row is what the Administrator
	 * Dashboard draws.
	 *
	 * @param string        $record   Institutions record ID.
	 * @param string        $cohort   Cohort key.
	 * @param string        $label    The button; "Draft now" when empty.
	 * @param string        $return   WPCPM_Return::DASHBOARD when drawn on the Administrator Dashboard,
	 *                                else ''.
	 * @param callable|null $way_back Prints the fields a refusal comes back by; null for that page's
	 *                                Semester reports card.
	 */
	public static function render_draft_form( $record, $cohort, $label = '', $return = '', $way_back = null ) {
		// The form drawn for the Administrator Dashboard, on the shared parts while that page's switch is on: the
		// Semester reports card's row action. Every other form, the Institutions screen's among them, is today's.
		if ( WPCPM_Return::DASHBOARD === (string) $return && class_exists( 'WPCPM_UI', false ) && WPCPM_UI::on() ) {
			self::render_draft_form_parts( (string) $record, (string) $cohort, (string) $label, $way_back );

			return;
		}

		printf(
			'<form class="wpcpm-report-card__generate" method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s">',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Reading the program records', 'wpcredits-program-manager' )
		);

		wp_nonce_field( self::ACTION_DRAFT );

		printf( '<input type="hidden" name="action" value="%s" />', esc_attr( self::ACTION_DRAFT ) );
		printf( '<input type="hidden" name="institution" value="%s" />', esc_attr( $record ) );
		printf( '<input type="hidden" name="cohort" value="%s" />', esc_attr( $cohort ) );

		if ( '' !== $return && class_exists( 'WPCPM_Return' ) ) {
			WPCPM_Return::field( (string) $return, 'reports' );
		}

		printf( '<button type="submit" class="button">%s</button>', esc_html( '' !== $label ? $label : __( 'Draft now', 'wpcredits-program-manager' ) ) );

		echo '</form>';
	}

	/**
	 * Draft now on the shared parts (design 2.1, 2.7): the same form, posting the same fields to the same address,
	 * with no class of today's, the nonce through `WPCPM_UI::nonce()` (no id, so two due rows on the card repeat
	 * none) and its one button the quiet row action, naming the institution and the semester for a screen reader,
	 * since every due row's button says the same words.
	 *
	 * @param string        $record   Institutions record ID.
	 * @param string        $cohort   Cohort key.
	 * @param string        $label    The button; "Draft now" when empty.
	 * @param callable|null $way_back As render_draft_form()'s.
	 */
	private static function render_draft_form_parts( $record, $cohort, $label, $way_back ) {
		$row  = class_exists( 'WPCPM_Institutions_Index' ) ? WPCPM_Institutions_Index::row( $record ) : null;
		$name = is_array( $row ) && isset( $row['name'] ) && '' !== trim( (string) $row['name'] ) ? trim( (string) $row['name'] ) : $record;

		printf(
			'<form method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s">',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Reading the program records', 'wpcredits-program-manager' )
		);
		echo WPCPM_UI::nonce( self::ACTION_DRAFT ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::nonce().
		printf( '<input type="hidden" name="action" value="%s" />', esc_attr( self::ACTION_DRAFT ) );
		printf( '<input type="hidden" name="institution" value="%s" />', esc_attr( $record ) );
		printf( '<input type="hidden" name="cohort" value="%s" />', esc_attr( $cohort ) );

		if ( is_callable( $way_back ) ) {
			call_user_func( $way_back );
		} else {
			WPCPM_Return::field( WPCPM_Return::DASHBOARD, 'reports' );
		}

		$button = WPCPM_UI::button(
			array(
				'label'   => '' !== $label ? $label : __( 'Draft now', 'wpcredits-program-manager' ),
				'kind'    => 'quiet',
				'context' => $name . ', ' . WPCPM_Cohort::label( $cohort ),
				// Drawn on the Administrator Dashboard alone, which is never wp-admin.
				'side'    => 'front',
			)
		);

		echo $button; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::button().
		echo '</form>';
	}

	/**
	 * What may be drafted by hand: every active institution with students on its roster, and the semesters those
	 * students started in, with the current and the previous one offered whether or not anybody did.
	 *
	 * @return array{institutions: array<string, string>, cohorts: array<string, string>} Record ID => name, a test
	 *               institution's naming it one, by name; and cohort key => label, newest first.
	 */
	public static function draft_choices() {
		$active  = (array) WPCPM_Settings::get_value( 'institution_active_stages', array() );
		$options = array();
		$cohorts = array();

		foreach ( WPCPM_Institutions_Index::rows() as $row ) {
			if ( ! is_array( $row ) || empty( $row['record_id'] ) ) {
				continue;
			}

			$stage = isset( $row['stage'] ) ? trim( (string) $row['stage'] ) : '';

			if ( ! in_array( $stage, $active, true ) ) {
				continue;
			}

			$record = (string) $row['record_id'];
			$roster = WPCPM_Roster_Index::rows( $record );

			if ( empty( $roster ) ) {
				continue;
			}

			$name               = trim( (string) ( isset( $row['name'] ) ? $row['name'] : '' ) );
			$options[ $record ] = WPCPM_Test_Institutions::label( $name, $name );

			foreach ( $roster as $student ) {
				$key = WPCPM_Cohort::key( isset( $student['start'] ) ? $student['start'] : '' );

				if ( WPCPM_Cohort::NONE !== $key ) {
					$cohorts[ $key ] = true;
				}
			}
		}

		// Offered whether or not either is due today: the current and the previous semester
		// are the two a partner most often asks about.
		$cohorts[ WPCPM_Cohort::current() ]                           = true;
		$cohorts[ WPCPM_Cohort::previous( WPCPM_Cohort::current() ) ] = true;

		uasort( $options, 'strcasecmp' );

		$cohort_keys = array_keys( $cohorts );

		usort(
			$cohort_keys,
			static function ( $a, $b ) {
				return WPCPM_Cohort::compare( $b, $a );
			}
		);

		return array(
			'institutions' => $options,
			'cohorts'      => array_combine( $cohort_keys, array_map( array( 'WPCPM_Cohort', 'label' ), $cohort_keys ) ),
		);
	}

	/**
	 * The Draft now picker: every institution with students on its roster, any semester.
	 *
	 * Beside the due list of section 5.1, because a manager sometimes wants a semester
	 * `due()` would not offer yet (nothing has closed), or one it offered weeks ago that
	 * nobody pressed. The two selects are independent lists, not a cascade a script keeps in
	 * step, because **the handler, not this picker, decides whether the pair it is handed can
	 * actually be drafted** - a report may already exist for it, or the semester may hold none
	 * of that institution's rows - and a decision drawn twice in two places is a decision that
	 * can disagree with itself.
	 *
	 * The institution is the one field for a long list (`WPCPM_Dashboards::render_combo()`, 1.123.29),
	 * as on the Pipeline tab: it drops down, takes typing and narrows, and without the script the
	 * plain select it stands for is what the form sends. Its rules are wp-admin's (admin.css, under
	 * `.wpcpm-admin-combo`), since the picker is drawn on the Institutions screen alone.
	 */
	public static function render_draft_picker() {
		$choices = self::draft_choices();
		$options = $choices['institutions'];

		if ( empty( $options ) ) {
			printf(
				'<p class="description">%s</p>',
				esc_html__( 'No institution has students on its roster yet.', 'wpcredits-program-manager' )
			);

			return;
		}

		printf(
			'<form class="wpcpm-report-card__generate wpcpm-admin-picker" method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s">',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Reading the program records', 'wpcredits-program-manager' )
		);

		wp_nonce_field( self::ACTION_DRAFT );

		printf( '<input type="hidden" name="action" value="%s" />', esc_attr( self::ACTION_DRAFT ) );

		echo '<div class="wpcpm-admin-combo">';
		WPCPM_Dashboards::render_combo(
			array(
				'id'      => 'wpcpm-draft-institution',
				'name'    => 'institution',
				'options' => $options,
				'label'   => __( 'Institution', 'wpcredits-program-manager' ),
				'find'    => __( 'Find an institution', 'wpcredits-program-manager' ),
				'none'    => __( 'No institutions match that search.', 'wpcredits-program-manager' ),
			)
		);
		echo '</div>';

		// Bound to its label (Scan release 2, INS-04): the institution's field beside it has one from render_combo().
		// In the same wrapper as that field, so the label sits above its select as Institution sits above its box;
		// a flex item of its own in the picker's row, it hung beside the select at the row's bottom (the trial).
		echo '<div class="wpcpm-admin-combo">';
		printf( '<label for="wpcpm-draft-cohort">%s</label> ', esc_html__( 'Semester', 'wpcredits-program-manager' ) );
		echo '<select id="wpcpm-draft-cohort" name="cohort">';

		foreach ( $choices['cohorts'] as $key => $words ) {
			printf( '<option value="%1$s">%2$s</option>', esc_attr( $key ), esc_html( $words ) );
		}

		echo '</select></div>';

		printf( '<button type="submit" class="button">%s</button>', esc_html__( 'Draft now', 'wpcredits-program-manager' ) );

		echo '</form>';
	}

	/**
	 * One report, open to an Administrator. A draft they may change is two pages with a row of links under the report's
	 * name (short pages, 1.123.145): Write, with the students' answers, the boxes and the earlier versions, and As it
	 * prints, with the document as it was last saved. An address that names neither shows Write, so every way back from a
	 * press does. An approved report, which has no boxes, is one page with the document on it, as is any report on a site
	 * without the page the links lead to.
	 *
	 * The manager flag the other cards take is not among the arguments: every form here names
	 * a report and each handler resolves the institution from that report's own meta, and the
	 * forms put the institution the page is showing on their action address only for the way
	 * back from a press that finds the report gone (see `post_url()`).
	 *
	 * @param WP_Post $post    The report.
	 * @param string  $record  Institutions record ID.
	 * @param array   $refusal The flash of a refused save, said over the form, or none.
	 */
	private static function render_editor( WP_Post $post, $record, array $refusal = array() ) {
		$state    = WPCPM_Semester_Report::state( $post );
		$snapshot = WPCPM_Semester_Report::snapshot( $post );
		$may_edit = self::may_edit( $record ) && WPCPM_Semester_Report::STATE_APPROVED !== $state;

		$pages = $may_edit && class_exists( 'WPCPM_Institutions_Dashboard' )
			? array(
				WPCPM_Institutions_Dashboard::PAGE_WRITE  => array( 'label' => __( 'Write', 'wpcredits-program-manager' ) ),
				WPCPM_Institutions_Dashboard::PAGE_PRINTS => array( 'label' => __( 'As it prints', 'wpcredits-program-manager' ) ),
			)
			: array();
		$shown = array() === $pages ? '' : WPCPM_Institutions_Dashboard::page_shown( WPCPM_Institutions_Dashboard::VIEW_REPORTS, $pages );

		if ( array() !== $pages ) {
			$cohort = self::cohort_of( $post );

			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::pages().
			echo WPCPM_Institutions_Dashboard::pages_row( WPCPM_Institutions_Dashboard::VIEW_REPORTS, WPCPM_Cohort::label( $cohort ), $pages, $shown, $record, array( self::ARG => $cohort ) );
		}

		// As it prints reads no kept typing: the words a refused save holds wait on Write, and the ones handed back once
		// (`stash_for()`) are not spent on a page with no boxes.
		if ( array() !== $pages && WPCPM_Institutions_Dashboard::PAGE_PRINTS === $shown ) {
			self::render_message( $refusal );

			$saved = __( 'This is the report as it was last saved. What you type on Write and have not saved is not in it.', 'wpcredits-program-manager' );

			echo WPCPM_UI::intro( $saved, '', '', '', self::HINT ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
			self::render_actions( $post, $state, $record, true );
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render_document() escapes every value it interpolates; escaping it again would print its own markup.
			echo self::document_parts( $post );

			return;
		}

		// **The stash is printed before the form, and its values go into the boxes.** A
		// refused save is the one moment somebody has words on this page that the site does
		// not hold, and telling them so after the boxes had already been repainted from the
		// stored copy would be telling them their paragraph is gone.
		//
		// Read only where the boxes are drawn: on a report that cannot be edited (approved since, by a colleague)
		// the sentence would stand over nothing, and typing kept for the question page's link back would be spent
		// on a page that cannot show it.
		$stash = $may_edit ? self::stash_for( $post ) : array();
		$kept  = '';

		if ( ! empty( $stash ) ) {
			$kept = __( 'The words below are the ones you last sent, which were not saved because a colleague had saved this report in the meantime. Read what they wrote on As it prints, then save again to keep yours.', 'wpcredits-program-manager' );

			// Kept for the question page's link back (Scan release 2): nobody saved in the meantime, they are simply not saved yet.
			if ( isset( $stash['why'] ) && 'asked' === $stash['why'] ) {
				$kept = __( 'The words below are the ones you typed before you were asked about approving. They are not saved yet: save the report, or approve it, to keep them.', 'wpcredits-program-manager' );
			}

			// A control's hint, which the print sheet leaves off the paper (`wpcpm-report-hint`), as today's print does.
			$kept = WPCPM_UI::intro( $kept, '', '', '', self::HINT );
		}

		if ( $may_edit ) {
			ob_start();
			self::render_message( $refusal );
			self::render_form( $post, $snapshot, $stash, $record );

			$form = (string) ob_get_clean();
			$each = __( 'Each line says what the report will hold there. Open one to write in it.', 'wpcredits-program-manager' );

			// In the order they are due (1.123.145), all three open: nothing has to be done before the next can be, and an
			// Administrator comes back to any of them. So none is marked as the one to do now, and none as done.
			$steps = array(
				array(
					'title' => __( 'The students\' answers', 'wpcredits-program-manager' ),
					'body'  => self::answers_step( $post, $record ),
					'fold'  => false,
				),
				array(
					'title' => __( 'Write the report', 'wpcredits-program-manager' ),
					'body'  => WPCPM_UI::intro( $each, 'muted' ) . $kept . $form,
					'fold'  => false,
				),
				array(
					'title' => __( 'Approve the report', 'wpcredits-program-manager' ),
					'body'  => self::approve_step( $post, $record, isset( $pages[ WPCPM_Institutions_Dashboard::PAGE_PRINTS ] ) ),
					'fold'  => false,
				),
			);

			echo WPCPM_UI::steps( $steps ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts and in the functions that drew the bodies.
		} else {
			self::render_message( $refusal );

			$note = WPCPM_Semester_Report::STATE_APPROVED === $state
				? __( 'This report is approved and the institution can read it. Reopen it to change anything.', 'wpcredits-program-manager' )
				: __( 'You can read this report here. Changing it is something an Administrator does.', 'wpcredits-program-manager' );

			echo WPCPM_UI::intro( $note ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
		}

		if ( array() !== $pages ) {
			self::render_revisions( $post, $record );

			return;
		}

		self::render_actions( $post, $state, $record );
		self::render_revisions( $post, $record );

		$preview = __( 'The report as it prints', 'wpcredits-program-manager' );

		// The document keeps its own markup and its own sheet (design 6): an in-card heading above it.
		echo WPCPM_UI::heading( $preview, 'h3' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::heading().
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render_document() escapes every value it interpolates; escaping it again would print its own markup.
		echo self::document_parts( $post );
	}

	/**
	 * What the report is: the semester, the state as a tag (Approved green, Draft neutral), and when it was generated and
	 * last edited as facts, each date whole and an Administrator's name as it is.
	 *
	 * @param WP_Post $post The report.
	 * @return array{name: string, tag: array, facts: array}
	 */
	private static function header( WP_Post $post ) {
		$state    = WPCPM_Semester_Report::state( $post );
		$snapshot = WPCPM_Semester_Report::snapshot( $post );
		$cohort   = isset( $snapshot['cohort'] ) ? (string) $snapshot['cohort'] : (string) get_post_meta( $post->ID, WPCPM_Semester_Report::META_COHORT, true );
		$facts    = self::header_facts( $post, $snapshot );

		$lines = array();

		foreach ( $facts as $fact ) {
			$pieces = array();

			foreach ( $fact['args'] as $arg ) {
				$pieces[] = 'name' === $arg['kind'] ? esc_html( $arg['text'] ) : WPCPM_UI::whole( $arg['text'] );
			}

			$lines[] = array( 'html' => vsprintf( esc_html( $fact['format'] ), $pieces ) );
		}

		return array(
			'name'  => WPCPM_Cohort::label( $cohort ),
			'tag'   => array(
				'words' => WPCPM_Semester_Report::state_label( $state ),
				'tone'  => self::state_tone( $state ),
			),
			'facts' => $lines,
		);
	}

	/**
	 * What the report is, over the report, where no page's head says it. On the parts, the item header (design 2.10): the
	 * semester whole as an h2.
	 *
	 * @param WP_Post $post The report.
	 */
	private static function render_header( WP_Post $post ) {
		$what = self::header( $post );
		$head = WPCPM_UI::item_header(
			array(
				'name_html' => WPCPM_UI::whole( $what['name'] ),
				'level'     => 'h2',
				'tag'       => $what['tag'],
				'facts'     => $what['facts'],
			)
		);

		echo $head; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::item_header(); the facts escaped here.
	}

	/**
	 * The facts of a report's header, in their order: when it was read from the program records, who
	 * drafted it, when and by whom it was approved, when it was last edited.
	 *
	 * @param WP_Post $post     The report.
	 * @param array   $snapshot The stored snapshot.
	 * @return array[] Each: format (a sentence with its placeholders), args (each: text, kind date or name).
	 */
	private static function header_facts( WP_Post $post, array $snapshot ) {
		$generated = isset( $snapshot['generated'] ) ? (int) $snapshot['generated'] : (int) get_post_meta( $post->ID, WPCPM_Semester_Report::META_GENERATED, true );
		$format    = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$facts     = array();

		if ( $generated > 0 ) {
			$facts[] = array(
				/* translators: %s: date and time. */
				'format' => __( 'Read from the program records on %s.', 'wpcredits-program-manager' ),
				'args'   => array( self::fact_arg( wp_date( $format, $generated ), 'date' ) ),
			);
		}

		$facts[] = array(
			'format' => WPCPM_Semester_Report::ORIGIN_AUTO === WPCPM_Semester_Report::origin_of( $post )
				? __( 'Drafted automatically when the semester ended.', 'wpcredits-program-manager' )
				: __( 'Drafted by an Administrator.', 'wpcredits-program-manager' ),
			'args'   => array(),
		);

		$approved = WPCPM_Semester_Report::approved_at( $post );

		if ( ! empty( $approved['at'] ) ) {
			$by = ! empty( $approved['by'] ) ? get_user_by( 'id', (int) $approved['by'] ) : false;

			$facts[] = $by instanceof WP_User
				? array(
					/* translators: 1: date and time, 2: an Administrator's name. */
					'format' => __( 'Approved on %1$s by %2$s.', 'wpcredits-program-manager' ),
					'args'   => array( self::fact_arg( wp_date( $format, (int) $approved['at'] ), 'date' ), self::fact_arg( $by->display_name, 'name' ) ),
				)
				: array(
					/* translators: %s: date and time. */
					'format' => __( 'Approved on %s.', 'wpcredits-program-manager' ),
					'args'   => array( self::fact_arg( wp_date( $format, (int) $approved['at'] ), 'date' ) ),
				);
		}

		$edited = get_post_modified_time( 'U', true, $post );

		if ( $edited ) {
			$facts[] = array(
				/* translators: %s: date and time. */
				'format' => __( 'Last edited on %s.', 'wpcredits-program-manager' ),
				'args'   => array( self::fact_arg( wp_date( $format, (int) $edited ), 'date' ) ),
			);
		}

		return $facts;
	}

	/**
	 * One value a header fact holds.
	 *
	 * @param mixed  $text The value.
	 * @param string $kind `date` (kept whole on the parts) or `name` (as it is on the parts).
	 * @return array{text: string, kind: string}
	 */
	private static function fact_arg( $text, $kind ) {
		return array(
			'text' => (string) $text,
			'kind' => (string) $kind,
		);
	}

	/**
	 * The editing form: a fold per section, and one for the quotes after Student Feedback. Each is closed when the page is
	 * drawn, with its first words on the closed line, and opens on its own (1.123.145); one that holds words or a choice
	 * a refused save or the question page handed back, and the site does not hold, is open.
	 *
	 * **The generated part is printed above the box and is not in it.** What the program
	 * records say is not the institution's to retype, and a textarea holding a merged copy
	 * of both would make every regeneration a merge conflict somebody has to resolve by
	 * hand. The box holds the institution's own words and nothing else.
	 *
	 * @param WP_Post $post     The report.
	 * @param array   $snapshot The stored snapshot.
	 * @param array   $stash    A refused save's values, or an empty array.
	 * @param string  $record   Institutions record ID the page is showing.
	 */
	private static function render_form( WP_Post $post, array $snapshot, array $stash, $record ) {
		$sections = WPCPM_Semester_Report::sections();
		$stored   = self::stored_sections( $post );
		$choices  = self::stored_choices( $post );
		$live     = self::live_consent( $post );
		$read     = ! empty( $live['ok'] );
		$saved    = array( $stored, $choices );

		if ( ! empty( $stash['sections'] ) && is_array( $stash['sections'] ) ) {
			$stored = array_merge( $stored, $stash['sections'] );
		}

		if ( ! empty( $stash['choices'] ) && is_array( $stash['choices'] ) ) {
			$choices = array_merge( $choices, $stash['choices'] );
		}

		self::enqueue_editor_script();

		// Typing the question page handed back is held by this page alone, so leaving it asks at once. Words a refused save
		// holds wait for the reader until they are saved, and are asked about once something more is typed.
		$asked = isset( $stash['why'] ) && 'asked' === $stash['why'];
		$leave = array( 'id' => self::WRITE_FORM ) + array( 'data-wpcpm-leave' => __( 'You have words here that are not saved. Leave without saving them?', 'wpcredits-program-manager' ) )
			+ ( $asked ? array( 'data-wpcpm-unsaved-now' => '1' ) : array() );

		self::form_start( self::ACTION_SAVE, self::ACTION_SAVE . '_' . $post->ID, __( 'Saving', 'wpcredits-program-manager' ), $post->ID, $record, $leave );

		// **The stale-save fence, and the whole reason this field exists.** Decision 13 puts
		// several equal people on one institution, so two of them can be writing the same
		// paragraph at once. The value is what the post said when this page was drawn; the
		// handler compares it and refuses rather than overwriting a colleague's save.
		//
		// Typing handed back after the question page (Scan release 2) was made on a page drawn earlier: the form
		// says that page's moment, not this one's, so a colleague's save in between still refuses a save from here.
		$drawn = (string) $post->post_modified_gmt;

		if ( isset( $stash['why'], $stash['modified'] ) && 'asked' === $stash['why'] && '' !== (string) $stash['modified'] ) {
			$drawn = (string) $stash['modified'];
		}

		printf(
			'<input type="hidden" name="modified" value="%s" />',
			esc_attr( $drawn )
		);

		foreach ( $sections as $key => $section ) {
			$body = $read ? self::section_body( $key, $section, $snapshot, $live['students'], $live['quotes'], $choices ) : '';

			// Which of them the records fill cannot be told while the students' answers cannot be read: none is called empty.
			$filled = $read ? '' !== $body : ! empty( $section['generated'] );

			self::render_section_field( $key, $section, $stored, $body, $filled, self::section_values( $key, $section, $stored ) !== self::section_values( $key, $section, $saved[0] ), $read );

			if ( 'feedback' === $key ) {
				self::render_quote_picker( $live, $choices, $saved[1] );
			}
		}

		$save = __( 'Save the report', 'wpcredits-program-manager' );

		$button = WPCPM_UI::button(
			array(
				'label' => $save,
				'side'  => 'front',
			)
		);

		// The nonce of **Approve this report**, which is a button of this form in a step of its own (`approve_step()`). It
		// travels under a name of its own, the form's `_wpnonce` being the save's.
		printf(
			'<input type="hidden" name="%1$s" value="%2$s" />',
			esc_attr( self::FIELD_APPROVE_NONCE ),
			esc_attr( wp_create_nonce( self::ACTION_APPROVE . '_' . (int) $post->ID ) )
		);

		echo WPCPM_UI::actions( array( $button ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.

		echo '</form>';
	}

	/**
	 * What one section's box and its hide toggle hold: the stored words, or the ones the box opens with.
	 *
	 * @param string $key     Section key.
	 * @param array  $section Its definition from `WPCPM_Semester_Report::sections()`.
	 * @param array  $stored  Section values.
	 * @return array{0: string, 1: bool} The words, each line ending one character, and whether the section is left out.
	 */
	private static function section_values( $key, array $section, array $stored ) {
		$text = isset( $stored[ $key ]['text'] ) ? (string) $stored[ $key ]['text'] : self::default_text( $section );

		return array( str_replace( "\r\n", "\n", $text ), ! empty( $stored[ $key ]['hidden'] ) );
	}

	/**
	 * What the reader chose about one quote: whether it prints, whether its author's name does, and its translation. A
	 * quote nobody chose about prints, with the name when its author allowed it.
	 *
	 * @param array $quote   One of `live_consent()`'s quotes.
	 * @param array $choices Choices, by the quote's id.
	 * @return array{include: bool, show_name: bool, translation: string}
	 */
	private static function quote_values( array $quote, array $choices ) {
		$id     = isset( $quote['id'] ) ? (string) $quote['id'] : '';
		$choice = isset( $choices[ $id ] ) && is_array( $choices[ $id ] ) ? $choices[ $id ] : array();

		return array(
			'include'     => ! array_key_exists( 'include', $choice ) || ! empty( $choice['include'] ),
			'show_name'   => ! empty( $quote['named'] ) && ( ! array_key_exists( 'show_name', $choice ) || ! empty( $choice['show_name'] ) ),
			'translation' => isset( $choice['translation'] ) ? str_replace( "\r\n", "\n", (string) $choice['translation'] ) : '',
		);
	}

	/**
	 * The first words of a text, for the closed line of its fold: on one line, cut between two words at `FIRST_WORDS`
	 * letters at most, and inside a word only when the first one is longer than that. `assets/js/report-editor.js` cuts
	 * the same way while somebody types.
	 *
	 * @param string $text The text.
	 * @return string '' for a text of nothing but spaces.
	 */
	private static function first_words( $text ) {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', (string) $text ) );

		if ( mb_strlen( $text ) <= self::FIRST_WORDS ) {
			return $text;
		}

		// WordPress stands in for `mb_substr()` where the server has none, and for no other: a space is one byte in UTF-8,
		// so the byte it is at is a safe place to cut.
		$cut   = mb_substr( $text, 0, self::FIRST_WORDS + 1 );
		$space = strrpos( $cut, ' ' );

		// A stop or a comma at the cut goes: the mark stands for it.
		return rtrim( $space ? substr( $cut, 0, $space ) : mb_substr( $text, 0, self::FIRST_WORDS ), '.,:;' ) . '…';
	}

	/**
	 * Load the script of the page a draft is written on.
	 */
	private static function enqueue_editor_script() {
		if ( ! wp_script_is( self::EDITOR_SCRIPT, 'registered' ) ) {
			wp_register_script( self::EDITOR_SCRIPT, WPCPM_PLUGIN_URL . self::EDITOR_SCRIPT_FILE, array(), WPCPM_VERSION, true );
		}

		wp_enqueue_script( self::EDITOR_SCRIPT );
	}

	/**
	 * One section: its box, its hide toggle, and what the program records add under them.
	 *
	 * On the parts (design 6.3): a fold at the section's anchor (1.123.145). Its closed line says what the report will hold:
	 * the first words of what is written, or that the records fill it, or that it is empty and stays out, with a tag on a
	 * section left out. Opened, the box is a text area of the parts with its label, id, name and limit, the hide toggle a
	 * checkbox alone, and then the records' part as the report prints it, under the words, so nobody has to open another
	 * page to know what they are writing about.
	 *
	 * @param string $key      Section key.
	 * @param array  $section  Its definition from `WPCPM_Semester_Report::sections()`.
	 * @param array  $stored   Stored section values.
	 * @param string $body     What the records add to it (`section_body()`), escaped markup, or ''.
	 * @param bool   $filled   Whether the records add anything, or may.
	 * @param bool   $open     Whether the fold is drawn open.
	 * @param bool   $picks    Whether the students' quotes can be ticked on this page (the answers could be read).
	 */
	private static function render_section_field( $key, array $section, array $stored, $body, $filled, $open = false, $picks = false ) {
		$title   = isset( $section['title'] ) ? (string) $section['title'] : (string) $key;
		$id      = 'wpcpm-report-text-' . sanitize_html_class( $key );
		$records = __( 'Filled from the program records. You can add to it', 'wpcredits-program-manager' );
		$empty   = __( 'Empty, so it stays out of the report', 'wpcredits-program-manager' );
		$nothing = $filled ? $records : $empty;
		$data    = array( 'wpcpm-nothing' => $nothing );

		// The quotes are ticked in a fold of their own, so the script says here what the last one ticked or left out changes.
		if ( 'feedback' === $key && $picks ) {
			$data = array(
				'wpcpm-nothing' => $empty,
				'wpcpm-quoted'  => $records,
			);
		}

		list( $value, $hidden ) = self::section_values( $key, $section, $stored );

		$words = self::first_words( $value );
		$label = __( 'What you want to say here', 'wpcredits-program-manager' );
		$leave = __( 'Leave this section out of the report', 'wpcredits-program-manager' );

		// Both always printed, so the script has the words of the other state to change to.
		$out = WPCPM_UI::inner_open(
			array(
				'id'     => 'wpcpm-report-field-' . sanitize_html_class( $key ),
				'title'  => $title,
				'second' => '' !== $words ? $words : $nothing,
				'tag'    => '<span class="wpcpm-report-left-out"' . ( $hidden ? '' : ' hidden' ) . '>' . WPCPM_UI::tag( __( 'Left out', 'wpcredits-program-manager' ) ) . '</span>',
				'open'   => (bool) $open,
				'data'   => $data,
			)
		);

		$out .= WPCPM_UI::field(
			array(
				'id'    => $id,
				'name'  => self::text_field( $key ),
				'type'  => 'textarea',
				'label' => $label,
				'value' => $value,
				'rows'  => 5,
				'attrs' => array( 'maxlength' => (int) WPCPM_Semester_Report::MAX_TEXT ),
			)
		);
		$out .= WPCPM_UI::choices(
			array(
				'id'      => 'wpcpm-report-hide-' . sanitize_html_class( $key ),
				'name'    => self::hidden_field( $key ),
				'options' => array( '1' => $leave ),
				'checked' => $hidden ? '1' : array(),
			)
		);

		// The quotes have a fold of their own after this one, where each is chosen and translated.
		if ( 'feedback' === $key ) {
			$out .= WPCPM_UI::intro( __( 'The quotes you keep in the next section are printed under your words.', 'wpcredits-program-manager' ), 'muted' );
		} elseif ( '' !== $body ) {
			$out .= '<div class="wpcpm-report-part">' . WPCPM_UI::intro( __( 'From the program records. The report prints this under your words.', 'wpcredits-program-manager' ), 'muted' ) . $body . '</div>';
		}

		echo $out . WPCPM_UI::inner_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts and in section_body().
	}

	/**
	 * The quote picker: include, translate, and name the author when the author allowed it.
	 *
	 * **The quote's own text is printed and is never in a box.** A school translating a
	 * student's words is adding to them; a school able to edit them is speaking for the
	 * student under the student's name. `handle_save()` reads no field that could carry the
	 * original, so there is no field here that could hold one.
	 *
	 * **Show-name is offered only when the student answered "Yes, with my name".** For every
	 * other released quote the control is absent rather than disabled, because a disabled
	 * control is a thing somebody looks for a way around.
	 *
	 * On the parts (design 6.3): a fold with how many quotes there are on its closed line (1.123.145), open when the
	 * answers could not be read, so that sentence is in view, and when a kept choice is not the saved one; each quote an
	 * item (its words a note, its author's name as it is), its two questions checkboxes of the parts, the translation a
	 * text area with today's hint. The two questions post under two names, so each is a checkbox alone rather than one
	 * group, which posts one name.
	 *
	 * @param array $live    What `live_consent()` read.
	 * @param array $choices The choices drawn: the stored ones, with a refused save's over them.
	 * @param array $saved   The stored ones.
	 */
	private static function render_quote_picker( array $live, array $choices, array $saved ) {
		$quotes = $live['quotes'];
		$read   = ! empty( $live['ok'] );
		$open   = ! $read;
		$second = '';

		if ( $read ) {
			/* translators: %s: a number of quotes. */
			$second = empty( $quotes ) ? __( 'None yet', 'wpcredits-program-manager' ) : sprintf( _n( '%s quote', '%s quotes', count( $quotes ), 'wpcredits-program-manager' ), number_format_i18n( count( $quotes ) ) );
		}

		foreach ( $quotes as $quote ) {
			$open = $open || self::quote_values( $quote, $choices ) !== self::quote_values( $quote, $saved );
		}

		$fold = array(
			'id'     => 'wpcpm-report-quotes',
			'title'  => __( 'The quotes your students released', 'wpcredits-program-manager' ),
			'second' => $second,
			'open'   => $open,
		);

		echo WPCPM_UI::inner_open( $fold ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::inner_open().

		// **"Not read" is not "nobody said anything".** A school looking at an empty picker
		// after an unreachable read would conclude its students had released nothing, and
		// would go and ask them again.
		if ( ! $read || empty( $quotes ) ) {
			$none = ! $read
				? __( 'The students\' answers could not be read just now, so nothing is shown here. Nothing has been changed. Try again shortly.', 'wpcredits-program-manager' )
				: __( 'No student has released a quote for this semester. Nothing they wrote is shown here until they do.', 'wpcredits-program-manager' );

			echo WPCPM_UI::intro( $none ) . WPCPM_UI::inner_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().

			return;
		}

		$print_it = __( 'Print this quote in the report', 'wpcredits-program-manager' );
		$name_it  = __( 'Print their name with it, as they agreed', 'wpcredits-program-manager' );
		$english  = __( 'English translation, if the quote is in another language', 'wpcredits-program-manager' );
		$yourself = __( 'The original is always printed first. Translate it yourself; nothing here is machine translated.', 'wpcredits-program-manager' );

		foreach ( $quotes as $quote ) {
			$id = isset( $quote['id'] ) ? (string) $quote['id'] : '';

			if ( '' === $id ) {
				continue;
			}

			$choice   = self::quote_values( $quote, $choices );
			$named    = ! empty( $quote['named'] );
			$field_id = 'wpcpm-report-translation-' . sanitize_html_class( $id );
			$text     = isset( $quote['text'] ) ? (string) $quote['text'] : '';
			$name     = isset( $quote['name'] ) ? trim( (string) $quote['name'] ) : '';

			// The marker `submitted_values()` reads before it believes an unticked box. A
			// checkbox that is not ticked and a checkbox that was never drawn post the same
			// nothing, and only the form knows which it was.
			$offered = sprintf( '<input type="hidden" name="%s" value="1" />', esc_attr( self::offered_field( $id ) ) );

			// The student's words stay a quotation, as today's card marks them, in the note's look.
			$out = WPCPM_UI::item_open( '' ) . $offered . WPCPM_UI::note( $text, 'blockquote' );

			if ( $named && '' !== $name ) {
				$out .= WPCPM_UI::intro( $name, 'muted' );
			}

			$out .= WPCPM_UI::choices(
				array(
					'id'      => 'wpcpm-report-include-' . sanitize_html_class( $id ),
					'name'    => self::include_field( $id ),
					'options' => array( '1' => $print_it ),
					'checked' => $choice['include'] ? '1' : array(),
				)
			);

			if ( $named ) {
				$out .= WPCPM_UI::choices(
					array(
						'id'      => 'wpcpm-report-name-' . sanitize_html_class( $id ),
						'name'    => self::name_field( $id ),
						'options' => array( '1' => $name_it ),
						'checked' => $choice['show_name'] ? '1' : array(),
					)
				);
			}

			$out .= WPCPM_UI::field(
				array(
					'id'    => $field_id,
					'name'  => self::translation_field( $id ),
					'type'  => 'textarea',
					'label' => $english,
					'value' => $choice['translation'],
					'rows'  => 3,
					'hint'  => $yourself,
					'attrs' => array( 'maxlength' => (int) WPCPM_Semester_Report::MAX_TEXT ),
				)
			);

			echo $out . '</article>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts and here.
		}

		echo WPCPM_UI::inner_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Two closing tags.
	}

	/**
	 * The first step, since 1.123.139 before a draft's boxes: the students are asked, and their answers read, before anybody
	 * writes round the quotes or approves.
	 *
	 * @param WP_Post $post   The report.
	 * @param string  $record Institutions record ID.
	 * @return string Escaped markup.
	 */
	private static function answers_step( WP_Post $post, $record ) {
		$left = WPCPM_Semester_Report::consent_left( $post );

		// With nobody left to ask the check is still due: approving prints what the draft holds, and an answer given since
		// it was made comes in with the check alone.
		$words = is_array( $left ) && empty( $left['ask'] )
			? __( 'Check the answers again before you approve the report. An answer given after the draft was made comes in only then.', 'wpcredits-program-manager' )
			: self::asking_words() . ' ' . __( 'Do both before you approve the report.', 'wpcredits-program-manager' );

		return self::waiting_line( $left ) . WPCPM_UI::intro( $words, '', '', '', self::HINT ) . WPCPM_UI::actions( self::answer_buttons( $post, $record, $left ) );
	}

	/**
	 * The last step: what approving does, its button, and the way to the page the report is read on first.
	 *
	 * **Approve is a button of the form the report is written in** (Scan release 2, INS-03), which it names from here
	 * (1.123.145). As a form of its own beside the editor it posted the report's ID and nothing else, so every word typed
	 * since the last Save was dropped without a word. Named `action` and printed after the form's hidden `action`, its value
	 * is the one admin-post.php reads, so the press posts every field of the editor to `handle_approve()`, scripts or not,
	 * which saves them by the save's own rules and then approves.
	 *
	 * @param WP_Post $post   The report.
	 * @param string  $record Institutions record ID.
	 * @param bool    $prints Whether the report has a page it is read on as it prints.
	 * @return string Escaped markup.
	 */
	private static function approve_step( WP_Post $post, $record, $prints ) {
		$words = __( 'Approving saves what you wrote. The institution can then read and download the report.', 'wpcredits-program-manager' ) . ' ' . self::emailed_words( $record );

		$row = array(
			WPCPM_UI::button(
				array(
					'label'   => __( 'Approve this report', 'wpcredits-program-manager' ),
					'kind'    => 'secondary',
					'name'    => 'action',
					'value'   => self::ACTION_APPROVE,
					'form'    => self::WRITE_FORM,
					'confirm' => self::approve_question( $post, $record ),
					'side'    => 'front',
				)
			),
		);

		if ( $prints ) {
			$page = array(
				WPCPM_Institutions_Dashboard::PAGE_ARG => WPCPM_Institutions_Dashboard::PAGE_PRINTS,
				self::ARG                              => self::cohort_of( $post ),
			);

			$row[] = WPCPM_UI::button(
				array(
					'label' => __( 'Read it as it prints', 'wpcredits-program-manager' ),
					'kind'  => 'quiet',
					'href'  => WPCPM_Institutions_Dashboard::view_url( WPCPM_Institutions_Dashboard::VIEW_REPORTS, $record, $page ),
					'side'  => 'front',
				)
			);
		}

		return WPCPM_UI::waits( WPCPM_UI::intro( $words, '', '', '', self::HINT ) . WPCPM_UI::actions( $row ) );
	}

	/**
	 * How many students still have to answer, and how many of them were asked lately. Nothing when their answers cannot be
	 * read: the picker of quotes says so.
	 *
	 * @param array|WP_Error $left `WPCPM_Semester_Report::consent_left()`.
	 * @return string Escaped markup.
	 */
	private static function waiting_line( $left ) {
		if ( is_wp_error( $left ) ) {
			return '';
		}

		$waiting = count( $left['ask'] );
		$partly  = $left['silent'] - $waiting;

		if ( $waiting < 1 ) {
			$words = __( 'There is nobody to ask: every student who wrote feedback has answered.', 'wpcredits-program-manager' );
		} else {
			$asked = count( array_filter( $left['ask'], array( __CLASS__, 'asked_recently' ) ) );
			/* translators: %s: a number of students. */
			$words = sprintf( _n( '%s student who wrote feedback has not answered yet.', '%s students who wrote feedback have not answered yet.', $waiting, 'wpcredits-program-manager' ), number_format_i18n( $waiting ) );

			if ( $asked > 0 ) {
				/* translators: %s: a number of students, of those who have not answered. */
				$words .= ' ' . sprintf( _n( '%s was asked in the last thirty days.', '%s were asked in the last thirty days.', $asked, 'wpcredits-program-manager' ), number_format_i18n( $asked ) );
			} else {
				$words .= ' ' . __( 'Nobody was asked in the last thirty days.', 'wpcredits-program-manager' );
			}
		}

		if ( $partly > 0 ) {
			/* translators: %s: a number of students. */
			$words .= ' ' . sprintf( _n( '%s student answered without saying whether the report may quote them, so what they wrote is left out.', '%s students answered without saying whether the report may quote them, so what they wrote is left out.', $partly, 'wpcredits-program-manager' ), number_format_i18n( $partly ) );
		}

		return WPCPM_UI::intro( $words, '', '', '', self::HINT );
	}

	/**
	 * What Ask the students does, and what to press once they have answered.
	 *
	 * @return string
	 */
	private static function asking_words() {
		return __( 'Ask the students sends one email to each student who wrote feedback and has not said whether the report may use it. Nobody is asked twice in thirty days. Once they have answered, check the students\' answers again to bring the new ones in.', 'wpcredits-program-manager' );
	}

	/**
	 * Ask the students, for an Administrator, and Check the students' answers again: each a form of its own.
	 *
	 * It was kept off this page while a school edited its own report: the school is the party that benefits from a yes
	 * and must not be the party that asks for it. Only an Administrator opens this editor now, and `handle_ask()` asks for
	 * the capability whatever is drawn. With nobody left to ask the press would send nothing, so it is not offered.
	 *
	 * @param WP_Post        $post   The report.
	 * @param string         $record Institutions record ID.
	 * @param array|WP_Error $left   `WPCPM_Semester_Report::consent_left()`.
	 * @return string[] Escaped markup.
	 */
	private static function answer_buttons( WP_Post $post, $record, $left ) {
		$row = array();

		if ( current_user_can( WPCPM_Roles::CAP_MANAGE ) && ( is_wp_error( $left ) || ! empty( $left['ask'] ) ) ) {
			$row[] = self::button_form_parts( self::ACTION_ASK, $post->ID, __( 'Sending', 'wpcredits-program-manager' ), __( 'Ask the students', 'wpcredits-program-manager' ), $record );
		}

		$row[] = self::button_form_parts( self::ACTION_REFRESH_CONSENT, $post->ID, __( 'Checking with the program records', 'wpcredits-program-manager' ), __( 'Check the students\' answers again', 'wpcredits-program-manager' ), $record );

		return $row;
	}

	/**
	 * The buttons over the document: print, and on an approved report the students' answers and reopening it. A draft's stand
	 * on As it prints, an approved report's on its one page.
	 *
	 * On the parts (design 6.3): today's sentence about asking, one row of Print this report and Check the students'
	 * answers again (secondary), then, on an approved report, the Decide row with Reopen for editing (secondary), acting at
	 * once. A draft has no Decide row since Scan release 2: Approve this report is a button of the editor's own form,
	 * which saves what the editor holds first and then asks (`approve_step()`, `handle_approve()`). On As it prints it is a
	 * form of its own (1.123.145): there is no typing there to lose, and whoever has just read the report approves it
	 * where they read it. It says which save it read, so one a colleague changed since is read again first.
	 *
	 * @param WP_Post $post    The report.
	 * @param string  $state   `draft` or `approved`.
	 * @param string  $record  Institutions record ID.
	 * @param bool    $approve Whether a draft is approved from here.
	 */
	private static function render_actions( WP_Post $post, $state, $record, $approve = false ) {
		$may_edit = self::may_edit( $record );
		$print    = __( 'Print this report', 'wpcredits-program-manager' );

		$decide = self::decision_for( $state );

		$row = array(
			WPCPM_UI::button(
				array(
					'label' => $print,
					'kind'  => 'secondary',
					'href'  => self::print_url( $post->ID ),
					'side'  => 'front',
				)
			),
		);

		// On Write a draft's Approve is the editor's own button and the students' answers stand before its boxes: only an
		// approved report has more than Print, and Approve on As it prints, here.
		if ( ! $may_edit || WPCPM_Semester_Report::STATE_APPROVED !== $state ) {
			if ( $may_edit && $approve ) {
				$press = self::button_form_parts( $decide[0], $post->ID, $decide[1], $decide[2], $record, array( self::FIELD_READ => (string) $post->post_modified_gmt ), self::approve_question( $post, $record ) );
				$does  = WPCPM_UI::intro( __( 'Approving lets the institution read and download the report.', 'wpcredits-program-manager' ) . ' ' . self::emailed_words( $record ), '', '', '', self::HINT );

				echo WPCPM_UI::waits( $does . WPCPM_UI::actions( array( $press ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
			}

			echo WPCPM_UI::actions( $row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.

			return;
		}

		// **Allowed on an approved report, deliberately.** A student who withdraws their
		// consent has to be able to reach a document that has already been approved, or
		// approval would be a way of freezing an answer somebody has since changed.
		$left = WPCPM_Semester_Report::consent_left( $post );
		$row  = array_merge( $row, self::answer_buttons( $post, $record, $left ) );

		$post_id = (int) $post->ID;
		$hidden  = self::hidden_fields( $decide[0] . '_' . $post_id, self::report_fields( $decide[0], $post_id ), true );

		$decision = WPCPM_UI::decide(
			array(
				'id'        => 'wpcpm-decide-report-' . $post_id,
				'level'     => 'h3',
				'side'      => 'front',
				'says'      => __( 'Reopening takes the report from the institution until you approve it again. Nobody is emailed.', 'wpcredits-program-manager' ),
				'decisions' => array(
					array(
						'key'        => $decide[0],
						'label'      => $decide[2],
						'kind'       => 'secondary',
						'form_attrs' => array(
							'method'          => 'post',
							'action'          => self::post_url( $record ),
							'data-wpcpm-once' => true,
							'data-wpcpm-busy' => $decide[1],
						),
						'hidden'     => static function () use ( $hidden ) {
							echo $hidden; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in hidden_fields().
						},
					),
				),
			)
		);

		$words = is_array( $left ) && empty( $left['ask'] )
			? __( 'Check the students\' answers again brings in what they changed since, in this report and in its PDF.', 'wpcredits-program-manager' )
			: self::asking_words();

		echo WPCPM_UI::intro( $words, '', '', '', self::HINT ) . WPCPM_UI::actions( $row ) . $decision; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts and in hidden_fields().
	}

	/**
	 * What the report's state lets an Administrator decide: reopen an approved report, approve a draft.
	 *
	 * @param string $state `draft` or `approved`.
	 * @return string[] The action, its busy words, its button.
	 */
	private static function decision_for( $state ) {
		return WPCPM_Semester_Report::STATE_APPROVED === $state
			? array( self::ACTION_REOPEN, __( 'Reopening', 'wpcredits-program-manager' ), __( 'Reopen for editing', 'wpcredits-program-manager' ) )
			: array( self::ACTION_APPROVE, __( 'Approving', 'wpcredits-program-manager' ), __( 'Approve this report', 'wpcredits-program-manager' ) );
	}

	/**
	 * Approve's question, for the browser and the server's page alike (Scan release 2, INS-16): the institution, the
	 * semester, how many of its accounts are emailed, and how many students' words are left out.
	 *
	 * @param WP_Post $post   The report.
	 * @param string  $record Its institution.
	 * @return string
	 */
	private static function approve_question( WP_Post $post, $record ) {
		$accounts = self::accounts_of( $record );
		$name     = self::institution_name( $record );
		$semester = WPCPM_Cohort::label( self::cohort_of( $post ) );
		$consent  = WPCPM_Semester_Report::consent_left( $post );
		$waiting  = is_wp_error( $consent ) ? 0 : $consent['silent'];
		/* translators: %s: a number of students. */
		$left = $waiting > 0 ? ' ' . sprintf( _n( '%s student has not said whether the report may quote them: what they wrote is left out.', '%s students have not said whether the report may quote them: what they wrote is left out.', $waiting, 'wpcredits-program-manager' ), number_format_i18n( $waiting ) ) : '';

		if ( $accounts < 1 ) {
			return sprintf(
				/* translators: 1: the institution's name, 2: the semester, such as January to June 2026. */
				__( 'Approve the report for %1$s, %2$s? The institution can then read and download it. It has no account to email, so send the PDF by hand.', 'wpcredits-program-manager' ),
				$name,
				$semester
			) . $left;
		}

		return sprintf(
			/* translators: 1: the institution's name, 2: the semester, such as January to June 2026, 3: a number of accounts. */
			_n( 'Approve the report for %1$s, %2$s? The institution can then read and download it, and %3$s of its accounts is emailed.', 'Approve the report for %1$s, %2$s? The institution can then read and download it, and %3$s of its accounts are emailed.', $accounts, 'wpcredits-program-manager' ),
			$name,
			$semester,
			number_format_i18n( $accounts )
		) . $left;
	}

	/**
	 * Who an approval emails, in a sentence for the words beside the button.
	 *
	 * @param string $record Institutions record ID.
	 * @return string
	 */
	private static function emailed_words( $record ) {
		$accounts = self::accounts_of( $record );

		return $accounts > 0
			/* translators: %s: a number of accounts. */
			? sprintf( _n( 'Its %s account is emailed.', 'Its %s accounts are emailed.', $accounts, 'wpcredits-program-manager' ), number_format_i18n( $accounts ) )
			: __( 'It has no account to email, so send the PDF by hand.', 'wpcredits-program-manager' );
	}

	/**
	 * How many accounts an institution has: the people an approval emails.
	 *
	 * @param string $record Institutions record ID.
	 * @return int
	 */
	private static function accounts_of( $record ) {
		return count(
			array_filter(
				(array) WPCPM_Institution_Members::members_of( $record ),
				static function ( $member ) {
					return $member instanceof WP_User;
				}
			)
		);
	}

	/**
	 * An institution's name as the index holds it, or its record ID when the index has none.
	 *
	 * @param string $record Institutions record ID.
	 * @return string
	 */
	private static function institution_name( $record ) {
		$row  = class_exists( 'WPCPM_Institutions_Index' ) ? WPCPM_Institutions_Index::row( $record ) : null;
		$name = is_array( $row ) && isset( $row['name'] ) ? trim( (string) $row['name'] ) : '';

		return '' !== $name ? $name : (string) $record;
	}

	/**
	 * A one-button form posting to `admin-post.php` with a nonce keyed to the report.
	 *
	 * @param string $action  The `admin_post_` action.
	 * @param int    $post_id The report.
	 * @param string $busy    What the pressed control says while the request is in flight.
	 * @param string $label   The button.
	 * @param string $record  Institutions record ID the page is showing.
	 */
	private static function render_button_form( $action, $post_id, $busy, $label, $record ) {
		printf(
			'<form class="wpcpm-report-card__action" method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s">',
			esc_url( self::post_url( $record ) ),
			esc_attr( $busy )
		);

		echo self::hidden_fields( $action . '_' . (int) $post_id, self::report_fields( $action, $post_id ), false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in hidden_fields().

		// Core's button: this form is drawn on the Institutions screen in wp-admin alone (`render_ask_form()`), where
		// the front end's class has no rule (Scan release 2, BRW-03, INS-18).
		printf( '<button type="submit" class="button">%s</button>', esc_html( $label ) );

		echo '</form>';
	}

	/**
	 * The same one-button form on the shared parts: the same address, lock, busy words and fields, no class of today's,
	 * its button secondary.
	 *
	 * @param string $action  The `admin_post_` action.
	 * @param int    $post_id The report.
	 * @param string $busy    What the pressed control says while the request is in flight.
	 * @param string $label   The button.
	 * @param string $record  Institutions record ID the page is showing.
	 * @param array  $more    More hidden fields, name to value.
	 * @param string $confirm The question asked first, or ''.
	 * @return string Escaped markup.
	 */
	private static function button_form_parts( $action, $post_id, $busy, $label, $record, array $more = array(), $confirm = '' ) {
		return sprintf(
			'<form method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s">',
			esc_url( self::post_url( $record ) ),
			esc_attr( $busy )
		) . self::hidden_fields( $action . '_' . (int) $post_id, self::report_fields( $action, $post_id ) + $more, true )
			. WPCPM_UI::button(
				array(
					'label'   => $label,
					'kind'    => 'secondary',
					'confirm' => (string) $confirm,
					'side'    => 'front',
				)
			) . '</form>';
	}

	/**
	 * The consent-request button, for the manager screen to draw.
	 *
	 * The one control on a report that lives outside the dashboard. It is here rather than in
	 * `WPCPM_Institutions` so that the action name and the nonce it is keyed to are written
	 * once, beside the handler that checks them: a button whose nonce string drifts from its
	 * handler's fails as a refusal a reader cannot explain.
	 *
	 * Drawing it is not the permission check. `handle_ask()` requires the management
	 * capability whatever this does, and the manager screen is behind that capability already.
	 *
	 * @param int $post_id The report.
	 */
	public static function render_ask_form( $post_id ) {
		// The manager screens list every institution's reports together, so the institution the
		// row is about is the report's own.
		$post = class_exists( 'WPCPM_Semester_Report' ) ? get_post( (int) $post_id ) : null;

		self::render_button_form(
			self::ACTION_ASK,
			$post_id,
			__( 'Sending', 'wpcredits-program-manager' ),
			__( 'Ask the students', 'wpcredits-program-manager' ),
			$post instanceof WP_Post ? WPCPM_Semester_Report::institution_of( $post ) : ''
		);
	}

	/**
	 * The saved versions of this report, each with a way back to it.
	 *
	 * Kept folded: it is a list nobody reads until something has gone wrong, and it is the
	 * longest thing on an already long section. On the parts (design 6.3) an inner fold: each
	 * version a row, its day whole and its author's name as it is, Put this version back its
	 * quiet action in today's form.
	 *
	 * @param WP_Post $post   The report.
	 * @param string  $record Institutions record ID the page is showing.
	 */
	private static function render_revisions( WP_Post $post, $record ) {
		$revisions = wp_get_post_revisions( $post->ID, array( 'posts_per_page' => 20 ) );

		if ( empty( $revisions ) ) {
			return;
		}

		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$title  = __( 'Earlier versions of this report', 'wpcredits-program-manager' );
		$back   = __( 'Put this version back', 'wpcredits-program-manager' );
		$busy   = __( 'Putting it back', 'wpcredits-program-manager' );
		/* translators: 1: date and time, 2: the person who saved it. */
		$by = __( '%1$s by %2$s', 'wpcredits-program-manager' );

		$out = WPCPM_UI::inner_open( array( 'title' => $title ) ) . WPCPM_UI::list_open();

		foreach ( $revisions as $revision ) {
			$author = get_userdata( (int) $revision->post_author );
			$when   = wp_date( $format, (int) get_post_time( 'U', true, $revision ) );
			$who    = $author instanceof WP_User ? $author->display_name : __( 'somebody who has left', 'wpcredits-program-manager' );
			$form   = sprintf(
				'<form method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s">',
				esc_url( self::post_url( $record ) ),
				esc_attr( $busy )
			) . self::hidden_fields(
				self::ACTION_RESTORE . '_' . (int) $revision->ID,
				array(
					'action'   => self::ACTION_RESTORE,
					'revision' => (int) $revision->ID,
				),
				true
			);

			$out .= WPCPM_UI::row(
				array(
					'name_html' => sprintf( esc_html( $by ), WPCPM_UI::whole( (string) $when ), esc_html( (string) $who ) ),
					'actions'   => array(
						$form . WPCPM_UI::button(
							array(
								'label'   => $back,
								'kind'    => 'quiet',
								'context' => (string) $when,
								'side'    => 'front',
							)
						) . '</form>',
					),
				)
			);
		}

		echo $out . WPCPM_UI::list_close() . WPCPM_UI::inner_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts and here.
	}

	/**
	 * Open a form posting to `admin-post.php`, with its nonce and its action.
	 *
	 * @param string $action       The `admin_post_` action name.
	 * @param string $nonce_action The nonce action, keyed to the report.
	 * @param string $busy         What the pressed control says while the request is in flight.
	 * @param int    $post_id      The report the form acts on.
	 * @param string $record       Institutions record ID the page is showing.
	 * @param array  $data         More data attributes of the form, name to value.
	 */
	private static function form_start( $action, $nonce_action, $busy, $post_id, $record, array $data = array() ) {
		// **The switcher on the action address is for the way back and for nothing else.** Every
		// handler these post to resolves the institution from the report post they name, which
		// is the rule for every post-keyed route in this module, so the address does not choose
		// what the press acts on: `leave()` ignores it whenever the press found a report, unless
		// what it acted on names no institution. It is there for the press that finds the report
		// gone, which has no post to read an institution from.
		$more = '';

		foreach ( $data as $name => $value ) {
			$more .= sprintf( ' %1$s="%2$s"', esc_attr( (string) $name ), esc_attr( (string) $value ) );
		}

		printf(
			'<form method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s"%3$s>',
			esc_url( self::post_url( $record ) ),
			esc_attr( $busy ),
			$more // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
		);

		echo self::hidden_fields( $nonce_action, self::report_fields( $action, $post_id ), true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in hidden_fields().
	}

	/**
	 * The two hidden fields of a form that acts on a report: its action and the report.
	 *
	 * @param string $action  The `admin_post_` action.
	 * @param int    $post_id The report.
	 * @return array
	 */
	private static function report_fields( $action, $post_id ) {
		return array(
			'action' => (string) $action,
			'report' => (int) $post_id,
		);
	}

	/*
	 * The document, screen and paper alike
	 * --------------------------------------------------------------------
	 */

	/**
	 * The report itself. One function, two surfaces.
	 *
	 * **Consent is re-read here, on every single render.** The snapshot says who agreed on
	 * the day it was generated; `consent_check()` says who agrees now. A student who changes
	 * their answer to No disappears from this drawing and from the next print without
	 * anybody regenerating anything, which is the promise the Student guide makes on
	 * the site's behalf. The snapshot is still what supplies the numbers, the teams and the
	 * events, because those are facts about a term rather than statements about a person.
	 *
	 * **Every link prints its URL as visible text.** A printed report is read on paper by
	 * somebody who cannot click, and a report whose links say "here" is a report whose links
	 * are gone the moment it leaves the screen.
	 *
	 * @param WP_Post $post      The report.
	 * @param bool    $for_print Whether this is the standalone printed document.
	 * @param string  $title_tag The title's heading: `h1`, today's, for the print route, the PDF and every caller
	 *                           that names none; `h2` on the Institution Dashboard on the parts, where the view's
	 *                           H1 is the page's one name (its look is the title's class's, not the tag's).
	 * @return string HTML. Every interpolated value is escaped.
	 */
	public static function render_document( WP_Post $post, $for_print, $title_tag = 'h1' ) {
		$title_tag = 'h2' === $title_tag ? 'h2' : 'h1';

		$snapshot = WPCPM_Semester_Report::snapshot( $post );
		$live     = self::live_consent( $post );
		$sections = WPCPM_Semester_Report::sections();
		$stored   = self::stored_sections( $post );
		$choices  = self::stored_choices( $post );

		$students = $live['students'];
		$quotes   = $live['quotes'];
		$dropped  = $live['dropped'];

		$out  = '<article class="wpcpm-report-doc">';
		$out .= sprintf( '<%1$s class="wpcpm-report-doc__title">%2$s</%1$s>', $title_tag, esc_html( WPCPM_Semester_Report::title( $post ) ) );

		$cohort = isset( $snapshot['cohort'] ) ? (string) $snapshot['cohort'] : '';

		// Under the title only when the title does not say it (a report titled by hand, or before the title held it).
		if ( '' !== $cohort && false === strpos( WPCPM_Semester_Report::title( $post ), WPCPM_Cohort::label( $cohort ) ) ) {
			$out .= sprintf( '<p class="wpcpm-report-doc__cohort">%s</p>', esc_html( WPCPM_Cohort::label( $cohort ) ) );
		}

		// **A consent read that failed stops the whole document**, for the reason a failed
		// read stops a whole generation: a report showing Participation and Contribution
		// Teams with an empty Student Projects and no quotes under Student Feedback looks
		// finished, and a school would print it. Nothing about the term is worth more than
		// the risk of a sheet that quietly leaves out every student who said yes.
		if ( empty( $live['ok'] ) ) {
			$out .= sprintf(
				'<p class="wpcpm-report-doc__unreadable">%s</p>',
				esc_html__( 'The students\' answers could not be read just now, and this report is not shown without them. Nothing has been changed. Try again shortly.', 'wpcredits-program-manager' )
			);

			return $out . '</article>';
		}

		// **The withdrawal line is on the screen and not on the paper.** It is a message to
		// the person editing, telling them why a quote they remember is missing. On a sheet
		// handed to a rector it would say something about a student that the student's
		// withdrawal was meant to stop this document saying.
		if ( ! $for_print && $dropped > 0 ) {
			$out .= sprintf(
				'<p class="wpcpm-report-doc__withdrawn">%s</p>',
				esc_html(
					sprintf(
						/* translators: %s: a number of quotes. */
						_n(
							'%s quote has been withdrawn by its author since this draft was generated, and is not shown.',
							'%s quotes have been withdrawn by their authors since this draft was generated, and are not shown.',
							$dropped,
							'wpcredits-program-manager'
						),
						number_format_i18n( $dropped )
					)
				)
			);
		}

		foreach ( $sections as $key => $section ) {
			if ( ! empty( $stored[ $key ]['hidden'] ) ) {
				continue;
			}

			$body = self::section_body( $key, $section, $snapshot, $students, $quotes, $choices );
			$text = isset( $stored[ $key ]['text'] ) ? (string) $stored[ $key ]['text'] : self::default_text( $section );
			$text = self::paragraphs( $text );

			if ( '' === $body && '' === $text ) {
				continue;
			}

			$out .= sprintf(
				'<section class="wpcpm-report-doc__section wpcpm-report-doc__section--beside wpcpm-report-doc__section--%s">',
				esc_attr( sanitize_html_class( $key ) )
			);

			$out .= sprintf(
				'<h2 class="wpcpm-report-doc__heading">%s</h2>',
				esc_html( isset( $section['title'] ) ? (string) $section['title'] : (string) $key )
			);

			$out .= '<div class="wpcpm-report-doc__body">' . $text . $body . '</div></section>';
		}

		$out .= '</article>';

		return $out;
	}

	/**
	 * What the students say **now**, normalized, with a flag saying whether it was read.
	 *
	 * `consent_check()` reads the live Feedback rows, so it is the one call on this screen
	 * that can fail for a reason that has nothing to do with the reader. Its answer is
	 * shaped here, once, so that every surface tells the two failures apart: "nobody has
	 * released anything" and "the answers could not be read" look identical in an empty
	 * array and mean opposite things to the person looking at the page.
	 *
	 * @param WP_Post $post The report.
	 * @return array{ok: bool, students: array, quotes: array, dropped: int}
	 */
	private static function live_consent( WP_Post $post ) {
		$live = WPCPM_Semester_Report::consent_check( $post );
		$ok   = is_array( $live ) && isset( $live['students'] ) && is_array( $live['students'] ) && isset( $live['quotes'] ) && is_array( $live['quotes'] );

		return array(
			'ok'       => $ok,
			'students' => $ok ? $live['students'] : array(),
			'quotes'   => $ok ? $live['quotes'] : array(),
			'dropped'  => ( $ok && isset( $live['dropped'] ) ) ? (int) $live['dropped'] : 0,
		);
	}

	/**
	 * The generated half of one section, or an empty string for a section that has none.
	 *
	 * @param string $key      Section key.
	 * @param array  $section  Its definition.
	 * @param array  $snapshot The stored snapshot.
	 * @param array  $students The live consenting students.
	 * @param array  $quotes   The live released quotes.
	 * @param array  $choices  Stored per-quote choices.
	 * @return string
	 */
	private static function section_body( $key, array $section, array $snapshot, array $students, array $quotes, array $choices ) {
		if ( empty( $section['generated'] ) ) {
			return '';
		}

		if ( 'participation' === $key ) {
			return self::participation_body( $snapshot );
		}

		if ( 'teams' === $key ) {
			return self::teams_body( $snapshot );
		}

		if ( 'projects' === $key ) {
			return self::projects_body( $students, $snapshot );
		}

		if ( 'recognition' === $key ) {
			return self::events_body( $students );
		}

		if ( 'feedback' === $key ) {
			return self::quotes_body( $quotes, $choices );
		}

		return '';
	}

	/**
	 * How many students there were, then what became of them, each a number and its share of them all drawn as a bar, and the
	 * semester before it.
	 *
	 * The previous cohort contributes two numbers and only two, because that is what the
	 * index can answer for a semester nobody has generated a report for. `has_rows` false
	 * says the site holds nothing for it, which is a different sentence from two zeroes.
	 *
	 * @param array $snapshot The stored snapshot.
	 * @return string
	 */
	private static function participation_body( array $snapshot ) {
		$counts = ( isset( $snapshot['participation'] ) && is_array( $snapshot['participation'] ) ) ? $snapshot['participation'] : array();

		if ( empty( $counts ) ) {
			return '';
		}

		$labels = array(
			'active'      => __( 'Taking part now', 'wpcredits-program-manager' ),
			'graduated'   => __( 'Graduated', 'wpcredits-program-manager' ),
			'pending'     => __( 'Waiting to graduate', 'wpcredits-program-manager' ),
			'withdrawn'   => __( 'Withdrew', 'wpcredits-program-manager' ),
			// The bucket counts `Not moving forward` alone, which the roster prints the same way.
			'not_started' => __( 'Not continuing', 'wpcredits-program-manager' ),
			'other'       => __( 'Other', 'wpcredits-program-manager' ),
		);

		$all = isset( $counts['signed_up'] ) ? (int) $counts['signed_up'] : 0;
		$out = sprintf(
			'<p class="wpcpm-report-doc__total"><span class="wpcpm-report-doc__total-number">%1$s</span> %2$s</p>',
			esc_html( number_format_i18n( $all ) ),
			esc_html__( 'Students on the program', 'wpcredits-program-manager' )
		) . '<table class="wpcpm-report-doc__table wpcpm-report-doc__table--shares"><tbody>';

		foreach ( $labels as $name => $label ) {
			// `other` exists so a status the base grows shows up as a number rather than
			// vanishing; printing a row of zero for it on every report would be noise.
			if ( 'other' === $name && empty( $counts[ $name ] ) ) {
				continue;
			}

			$count = isset( $counts[ $name ] ) ? (int) $counts[ $name ] : 0;
			$out  .= self::share_row( $label, number_format_i18n( $count ), $count, $all );
		}

		$out .= '</tbody></table>';

		$previous = ( isset( $snapshot['previous'] ) && is_array( $snapshot['previous'] ) ) ? $snapshot['previous'] : array();
		$key      = isset( $previous['key'] ) ? (string) $previous['key'] : '';

		if ( '' !== $key ) {
			$out .= sprintf(
				'<p class="wpcpm-report-doc__note">%s</p>',
				esc_html(
					empty( $previous['has_rows'] )
						? sprintf(
							/* translators: %s: a semester, e.g. "July to December 2025". */
							__( 'There are no records here for %s, so there is nothing to compare this term against.', 'wpcredits-program-manager' ),
							WPCPM_Cohort::label( $key )
						)
						: sprintf(
							/* translators: 1: a semester, 2: students who signed up then, 3: students who graduated then. */
							__( 'In %1$s, %2$s students took part and %3$s graduated.', 'wpcredits-program-manager' ),
							WPCPM_Cohort::label( $key ),
							number_format_i18n( isset( $previous['signed_up'] ) ? (int) $previous['signed_up'] : 0 ),
							number_format_i18n( isset( $previous['graduated'] ) ? (int) $previous['graduated'] : 0 )
						)
				)
			);
		}

		$out .= self::read_line( $snapshot );

		return $out;
	}

	/**
	 * The contribution teams and how many students worked on each.
	 *
	 * @param array $snapshot The stored snapshot.
	 * @return string
	 */
	private static function teams_body( array $snapshot ) {
		$teams = ( isset( $snapshot['teams'] ) && is_array( $snapshot['teams'] ) ) ? $snapshot['teams'] : array();

		if ( empty( $teams ) ) {
			return '';
		}

		$all = isset( $snapshot['participation']['signed_up'] ) ? (int) $snapshot['participation']['signed_up'] : 0;
		$out = '<table class="wpcpm-report-doc__table wpcpm-report-doc__table--shares"><tbody>';

		foreach ( $teams as $team ) {
			$count = isset( $team['count'] ) ? (int) $team['count'] : 0;
			/* translators: %s: a number of students. */
			$words = sprintf( _n( '%s student', '%s students', $count, 'wpcredits-program-manager' ), number_format_i18n( $count ) );
			$out  .= self::share_row( isset( $team['team'] ) ? (string) $team['team'] : '', $words, $count, $all );
		}

		return $out . '</tbody></table>';
	}

	/**
	 * One line of the report's tables: what is counted, how many, and their share of all the students as a bar. The number
	 * says it in words; the bar only draws it, so a screen reader is not read a bar.
	 *
	 * @param string $label What is counted.
	 * @param string $words The count, as it is printed.
	 * @param int    $count The count.
	 * @param int    $all   The students of the semester; the bar stays empty with none.
	 * @return string
	 */
	private static function share_row( $label, $words, $count, $all ) {
		return sprintf(
			'<tr><th scope="row">%1$s</th><td><span class="wpcpm-report-doc__number">%2$s</span><span class="wpcpm-report-doc__bar" aria-hidden="true"><span style="width: %3$d%%"></span></span></td></tr>',
			esc_html( $label ),
			esc_html( $words ),
			$all > 0 ? min( 100, (int) round( 100 * $count / $all ) ) : 0
		);
	}

	/**
	 * One row per consenting student: the name or the blog host they chose, and their links.
	 *
	 * `display` is already whichever of the two that student's own answer asked for, so
	 * nothing here decides between them: this file has no business knowing which it is.
	 *
	 * @param array $students The live consenting students.
	 * @param array $snapshot The stored snapshot, for the withheld line.
	 * @return string
	 */
	private static function projects_body( array $students, array $snapshot ) {
		$out = '';

		if ( ! empty( $students ) ) {
			$out .= '<ul class="wpcpm-report-doc__students">';

			foreach ( $students as $student ) {
				$out .= '<li class="wpcpm-report-doc__student">';
				$out .= sprintf(
					'<p class="wpcpm-report-doc__student-name">%s</p>',
					esc_html( isset( $student['display'] ) ? (string) $student['display'] : '' )
				);

				$website = isset( $student['website'] ) ? (string) $student['website'] : '';

				if ( '' !== $website ) {
					$out .= self::link_line( __( 'Website', 'wpcredits-program-manager' ), $website );
				}

				$links = ( isset( $student['links'] ) && is_array( $student['links'] ) ) ? $student['links'] : array();

				foreach ( $links as $link ) {
					$url = isset( $link['url'] ) ? (string) $link['url'] : '';

					if ( '' === $url ) {
						continue;
					}

					$out .= self::link_line( isset( $link['label'] ) ? (string) $link['label'] : '', $url );
				}

				$out .= '</li>';
			}

			$out .= '</ul>';
		}

		$out .= self::withheld_line( $snapshot );

		return $out;
	}

	/**
	 * The events students took part in, identical addresses grouped with their count.
	 *
	 * **Regrouped from the students who consent now, not read off the snapshot.** Section 5
	 * is "per consenting student" in the same sense section 4 is, and the stored `events`
	 * list is a set of totals: a student who has since withdrawn cannot be subtracted from a
	 * number, only left out of the sum. Each snapshot student carries their own URLs for
	 * exactly this, so the grouping is done again over whoever `consent_check()` returned.
	 * Without it a withdrawal would drop somebody's name from Student Projects and go on
	 * counting them here, which is the withdrawal not being honored.
	 *
	 * @param array $students The live consenting students.
	 * @return string
	 */
	private static function events_body( array $students ) {
		$events = WPCPM_Semester_Report::group_events( $students );

		if ( empty( $events ) ) {
			return '';
		}

		$out = '<ul class="wpcpm-report-doc__events">';

		foreach ( $events as $event ) {
			$url = isset( $event['url'] ) ? (string) $event['url'] : '';

			if ( '' === $url ) {
				continue;
			}

			$count = isset( $event['count'] ) ? (int) $event['count'] : 0;

			$out .= '<li class="wpcpm-report-doc__event">';
			$out .= sprintf( '<a href="%1$s">%2$s</a>', esc_url( $url ), esc_html( $url ) );

			if ( $count > 1 ) {
				$out .= sprintf(
					' <span class="wpcpm-report-doc__count">%s</span>',
					esc_html(
						sprintf(
							/* translators: %s: a number of students. */
							_n( '%s student', '%s students', $count, 'wpcredits-program-manager' ),
							number_format_i18n( $count )
						)
					)
				);
			}

			$out .= '</li>';
		}

		$out .= '</ul>';

		return $out;
	}

	/**
	 * The released quotes, the original first and the institution's translation under it.
	 *
	 * A missing choice counts as included and, for a student who said "Yes, with my name",
	 * as named: both are the answer the student gave, and a freshly generated report that
	 * silently dropped every quote until somebody ticked eight boxes would read as a report
	 * whose students said nothing.
	 *
	 * @param array $quotes  The live released quotes.
	 * @param array $choices Stored per-quote choices.
	 * @return string
	 */
	private static function quotes_body( array $quotes, array $choices ) {
		$out = '';

		foreach ( $quotes as $quote ) {
			$id = isset( $quote['id'] ) ? (string) $quote['id'] : '';

			if ( '' === $id ) {
				continue;
			}

			$choice = isset( $choices[ $id ] ) && is_array( $choices[ $id ] ) ? $choices[ $id ] : array();

			if ( array_key_exists( 'include', $choice ) && empty( $choice['include'] ) ) {
				continue;
			}

			$out .= '<figure class="wpcpm-report-doc__quote">';
			$out .= sprintf(
				'<blockquote class="wpcpm-report-doc__quote-text">%s</blockquote>',
				esc_html( isset( $quote['text'] ) ? (string) $quote['text'] : '' )
			);

			$translation = isset( $choice['translation'] ) ? trim( (string) $choice['translation'] ) : '';

			if ( '' !== $translation ) {
				$out .= sprintf(
					'<p class="wpcpm-report-doc__translation"><span class="wpcpm-report-doc__translation-label">%1$s</span> %2$s</p>',
					esc_html__( 'English:', 'wpcredits-program-manager' ),
					esc_html( $translation )
				);
			}

			// The name is printed only when the student said "Yes, with my name" **and** the
			// institution left that choice alone. Two conditions, and the student's is first:
			// a stored `show_name` on a quote whose author has since changed their answer
			// cannot put the name back, because `named` is read live.
			$named = ! empty( $quote['named'] ) && ( ! array_key_exists( 'show_name', $choice ) || ! empty( $choice['show_name'] ) );
			$name  = isset( $quote['name'] ) ? trim( (string) $quote['name'] ) : '';

			if ( $named && '' !== $name ) {
				$out .= sprintf( '<figcaption class="wpcpm-report-doc__quote-name">%s</figcaption>', esc_html( $name ) );
			}

			$out .= '</figure>';
		}

		return $out;
	}

	/**
	 * One labeled link whose visible text is its own address.
	 *
	 * @param string $label What the link is.
	 * @param string $url   Where it goes.
	 * @return string
	 */
	private static function link_line( $label, $url ) {
		$label = trim( (string) $label );

		return sprintf(
			'<p class="wpcpm-report-doc__link">%1$s<a href="%2$s">%3$s</a></p>',
			'' === $label ? '' : sprintf( '<span class="wpcpm-report-doc__link-label">%s</span> ', esc_html( $label ) ),
			esc_url( $url ),
			esc_html( $url )
		);
	}

	/**
	 * The line that says how many students are not on the list, and why.
	 *
	 * Three counts and no names. A school reading "two students have not answered" can go
	 * and ask them; a school reading nothing would think the term had eleven students in it.
	 *
	 * @param array $snapshot The stored snapshot.
	 * @return string
	 */
	private static function withheld_line( array $snapshot ) {
		$withheld = ( isset( $snapshot['withheld'] ) && is_array( $snapshot['withheld'] ) ) ? $snapshot['withheld'] : array();

		$no_answer = isset( $withheld['no_answer'] ) ? (int) $withheld['no_answer'] : 0;
		$declined  = isset( $withheld['declined'] ) ? (int) $withheld['declined'] : 0;
		$ambiguous = isset( $withheld['ambiguous'] ) ? (int) $withheld['ambiguous'] : 0;

		if ( $no_answer + $declined + $ambiguous < 1 ) {
			return '';
		}

		$parts = array();
		$lines = array();

		if ( $no_answer > 0 ) {
			$parts[] = sprintf(
				/* translators: %s: a number of students. */
				_n( '%s has not answered yet', '%s have not answered yet', $no_answer, 'wpcredits-program-manager' ),
				number_format_i18n( $no_answer )
			);
		}

		if ( $declined > 0 ) {
			$parts[] = sprintf(
				/* translators: %s: a number of students. */
				_n( '%s asked not to be listed', '%s asked not to be listed', $declined, 'wpcredits-program-manager' ),
				number_format_i18n( $declined )
			);
		}

		if ( ! empty( $parts ) ) {
			$lines[] = sprintf(
				/* translators: %s: a list of reasons, e.g. "2 have not answered yet, 1 asked not to be listed". */
				__( 'Students not listed above: %s.', 'wpcredits-program-manager' ),
				implode( __( ', ', 'wpcredits-program-manager' ), $parts )
			);
		}

		// Its own sentence, not a third item in the list above. An unmatched record is about a
		// student's project links, not about their being listed: a student who released their
		// name is printed above with no links, so folding this number into "not listed above"
		// named somebody in two places at once and made the numbers overrun the cohort.
		if ( $ambiguous > 0 ) {
			$lines[] = sprintf(
				/* translators: %s: a number of students. */
				_n(
					'The program records of %s student could not be matched to a single row, so no project links are shown for them.',
					'The program records of %s students could not be matched to a single row, so no project links are shown for them.',
					$ambiguous,
					'wpcredits-program-manager'
				),
				number_format_i18n( $ambiguous )
			);
		}

		return sprintf(
			'<p class="wpcpm-report-doc__withheld">%s</p>',
			esc_html( implode( ' ', $lines ) )
		);
	}

	/**
	 * When the program records this report was built from were read.
	 *
	 * The index's read time and never the generation's: the whole point of a per-institution
	 * index is that every surface says how old the rows on it are, and a report generated at
	 * noon from an index read at dawn was built on dawn's numbers.
	 *
	 * @param array $snapshot The stored snapshot.
	 * @return string
	 */
	private static function read_line( array $snapshot ) {
		$read = isset( $snapshot['read'] ) ? (int) $snapshot['read'] : 0;

		if ( $read <= 0 ) {
			return '';
		}

		return sprintf(
			'<p class="wpcpm-report-doc__read">%s</p>',
			esc_html(
				sprintf(
					/* translators: %s: a date. */
					__( 'These numbers were read from the program records on %s.', 'wpcredits-program-manager' ),
					wp_date( get_option( 'date_format' ), $read )
				)
			)
		);
	}

	/**
	 * An institution's own prose, as paragraphs.
	 *
	 * `wpautop()` would be the obvious call and is the wrong one: it accepts markup, and this
	 * text arrives from a textarea a school types into. Splitting on blank lines and escaping
	 * each paragraph means the worst a paste of HTML can do is print itself.
	 *
	 * @param string $text What the institution wrote.
	 * @return string
	 */
	private static function paragraphs( $text ) {
		$text = trim( (string) $text );

		if ( '' === $text ) {
			return '';
		}

		$out = '';

		foreach ( preg_split( '/\R{2,}/', $text ) as $chunk ) {
			$chunk = trim( (string) $chunk );

			if ( '' === $chunk ) {
				continue;
			}

			$out .= sprintf( '<p class="wpcpm-report-doc__p">%s</p>', nl2br( esc_html( $chunk ) ) );
		}

		return $out;
	}

	/*
	 * The handlers
	 * --------------------------------------------------------------------
	 */

	/**
	 * Read one semester out of the program records and write the first draft.
	 *
	 * **The order is the module's rule.** The institution is resolved from the reader's own
	 * stamp or from a manager's switcher and never from the form; the cheap decision refuses
	 * before anything else happens; the nonce is checked before a single request reaches
	 * Airtable; and the lock is taken before the reads begin. A cross-site post therefore
	 * costs this site nothing at all.
	 *
	 * The lock is keyed to the institution **and the cohort**, so two people generating two
	 * different semesters do not queue behind one another, while two presses of the same
	 * button produce one document.
	 */
	public static function handle_generate() {
		if ( ! class_exists( 'WPCPM_Semester_Report' ) ) {
			self::bounce( 'unavailable' );
		}

		$institution = WPCPM_Institution_Roster::resolve_institution(
			wp_get_current_user(),
			current_user_can( WPCPM_Roles::CAP_MANAGE )
		);

		if ( '' === $institution ) {
			self::bounce( 'refused' );
		}

		$decision = WPCPM_Institution_Policy::decide(
			WPCPM_Institution_Policy::ACT_EDIT_SEMESTER_REPORT,
			WPCPM_Institution_Policy::subject_institution( $institution )
		);

		if ( empty( $decision['allowed'] ) ) {
			self::bounce( 'refused' );
		}

		check_admin_referer( self::ACTION_GENERATE . '_' . $institution );

		// From here every way out comes back to `$institution`: the one the page resolved and the
		// nonce above is keyed to, which is what this press acted on whatever else was posted.
		$cohort = WPCPM_Request::posted_text( 'cohort' );

		// `is_key()` admits NONE, and NONE is not a semester: it is the students whose start
		// date the base does not hold. A report about them would be a report nobody can name,
		// so the picker never offers it and the handler refuses it as well.
		if ( ! WPCPM_Cohort::is_key( $cohort ) || WPCPM_Cohort::NONE === $cohort ) {
			self::bounce( 'bad-cohort', array(), '', $institution );
		}

		if ( WPCPM_Semester_Report::find( $institution, $cohort ) instanceof WP_Post ) {
			self::bounce( 'already-generated', array(), $cohort, $institution );
		}

		// The dashboard's button is a manager's second drafting route since decision 1, and the
		// log below and this ceiling count a press here exactly as a Draft now press would.
		if ( ! WPCPM_Ceiling::claim( 'report-draft:' . get_current_user_id(), self::DRAFTS_PER_DAY, DAY_IN_SECONDS ) ) {
			self::bounce( 'draft-refused', array(), $cohort, $institution );
		}

		if ( ! self::lock( $institution, $cohort ) ) {
			self::bounce( 'locked', array(), $cohort, $institution );
		}

		$generated = WPCPM_Semester_Report::generate( $institution, $cohort );

		self::unlock( $institution, $cohort );

		// **The message goes back verbatim.** A generation that could not read the Projects
		// table is not a report with an empty Projects section: it is no report at all, and
		// the reader has to be told which half of the world was unreachable so they know
		// whether to try again or to ask somebody.
		if ( is_wp_error( $generated ) ) {
			self::bounce( 'generate-failed', array( 'why' => self::why_for_viewer( $generated ) ), $cohort, $institution );
		}

		WPCPM_Semester_Report::log( WPCPM_Semester_Report::LOG_DRAFTED, $institution, $cohort, get_current_user_id() );

		self::leave( 'generated', array(), $cohort, $institution );
	}

	/**
	 * Save the institution's own words, its hide toggles and its quote choices.
	 *
	 * **The order is the module's rule.** The report is read first because everything else
	 * is derived from it: the institution comes off the post's own meta and never off the
	 * form, so a member of one school posting another school's report ID is decided against
	 * the school that report belongs to and gets the one refusal. The decision is cheap and
	 * is made before the nonce, and the nonce is keyed to the report.
	 *
	 * **Only what is in the snapshot is read.** The section keys come from
	 * `WPCPM_Semester_Report::sections()` and the quote ids from the stored snapshot, so the
	 * field names this handler looks for are the site's own. There is no field name that
	 * could carry a quote's text, which is what makes "the original is never editable here"
	 * a property of the code rather than a promise about the form.
	 */
	public static function handle_save() {
		$post = self::posted_report();

		// The same word for a report that is not here and one that is not this reader's: the
		// difference between the two is exactly the fact the fence keeps, and post IDs count
		// upwards, so a handler that said "no longer here" for a stranger's guess and "not
		// something you can do" for a real one would let any member count every other
		// school's reports. `handle_print()` makes the same choice with `unknown()`.
		if ( ! $post instanceof WP_Post ) {
			self::bounce( 'refused' );
		}

		$decision = self::decide_edit( $post );

		if ( empty( $decision['allowed'] ) ) {
			self::bounce( 'refused' );
		}

		check_admin_referer( self::ACTION_SAVE . '_' . $post->ID );

		// The report's own institution is where every way out from here goes back to.
		$record = WPCPM_Semester_Report::institution_of( $post );

		if ( WPCPM_Semester_Report::STATE_APPROVED === WPCPM_Semester_Report::state( $post ) ) {
			self::bounce( 'is-approved', array(), self::cohort_of( $post ), $record );
		}

		$token = self::hold( $post );

		self::write_values( $post, $record, $token );
		self::release( $post, $token );
		self::leave( 'saved', array(), self::cohort_of( $post ), $record );
	}

	/**
	 * Write what the editor posted, by the save's rules: refused with the typing kept when a colleague saved since
	 * the page was drawn. Shared by Save and by Approve, which saves the editor's fields first (Scan release 2, INS-03).
	 *
	 * @param WP_Post $post   The report, its nonce and its state checked by the caller.
	 * @param string  $record Its institution.
	 * @param string  $token  What `hold()` answered. The caller lets go after a write; a refusal lets go here.
	 */
	private static function write_values( WP_Post $post, $record, $token ) {
		$values = self::submitted_values( $post );

		// **One save of a report at a time** (1.123.145). Two that arrive together both read the same last save, so the
		// comparison below let both through and the second wrote over the first with no word about it. Whoever does not
		// hold the report is refused as a colleague's save refuses them, which is what is happening.
		$now = '' !== $token ? get_post( $post->ID ) : null;

		// Approved by a colleague since this request's first look: an approved report is not written, and the words wait.
		if ( $now instanceof WP_Post && WPCPM_Semester_Report::STATE_APPROVED === WPCPM_Semester_Report::state( $now ) ) {
			self::release( $post, $token );
			self::stash( $post, $values );
			self::bounce( 'is-approved', array(), self::cohort_of( $post ), $record );
		}

		// **The stale-save fence.** Decision 13 puts several equal people on one institution.
		// The submitted text is stashed before the refusal, because losing a colleague's
		// paragraph to a race is the failure this whole comparison exists to prevent: the
		// reader gets their own words back in the boxes on Write, and As it prints has the version that won.
		if ( ! $now instanceof WP_Post || WPCPM_Request::posted_text( 'modified' ) !== (string) $now->post_modified_gmt ) {
			self::release( $post, $token );
			self::stash( $post, $values );
			self::bounce( 'stale', array(), self::cohort_of( $post ), $record );
		}

		// **The meta is written before the post, and the order is load-bearing.** WordPress
		// takes the revision from inside `wp_update_post()`, copying the post and the meta
		// registered with `revisions_enabled` as they stand at that moment. Written the other
		// way round, every revision would hold the previous save's sections and choices, and
		// a restore would put back a version nobody ever saw.
		//
		// Both writes, and the post's below, hand core a slashed copy (`wp_slash()`): core
		// unslashes what it is given and the words read from the form are unslashed already,
		// as the stash's docblock says, so a backslash typed in them would otherwise be gone.
		update_post_meta( $post->ID, WPCPM_Semester_Report::META_SECTIONS, wp_slash( $values['sections'] ) );
		update_post_meta( $post->ID, WPCPM_Semester_Report::META_CHOICES, wp_slash( $values['choices'] ) );

		// `post_content` holds a plain-text rendering of the narrative, for one reason: it is
		// what the revision diff screen compares. Meta registered with `revisions_enabled` is
		// restored with a revision but is not shown in the diff, so a report whose content
		// never changed would offer a list of versions that all looked identical.
		wp_update_post(
			wp_slash(
				array(
					'ID'           => $post->ID,
					'post_content' => self::narrative_text( $values['sections'] ),
				)
			)
		);

		self::clear_stash();
	}

	/**
	 * Hold a report while it is saved or approved, and make the next read of it a fresh one: a colleague may have saved or
	 * approved it between this request's first look and now.
	 *
	 * @param WP_Post $post The report as this request first read it.
	 * @return string The token `release()` takes, or '' while somebody else holds the report.
	 */
	private static function hold( WP_Post $post ) {
		$token = WPCPM_Lock::take( self::lock_name( 'save', (string) $post->ID ), self::SAVE_LOCK );

		if ( '' !== $token ) {
			clean_post_cache( $post->ID );
		}

		return $token;
	}

	/**
	 * Let go of a report `hold()` held. A hold that ran out and is somebody else's by now is left alone.
	 *
	 * @param WP_Post $post  The report.
	 * @param string  $token What `hold()` answered.
	 */
	private static function release( WP_Post $post, $token ) {
		WPCPM_Lock::release( self::lock_name( 'save', (string) $post->ID ), $token );
	}

	/**
	 * Re-read the students' answers into a stored report.
	 *
	 * **Allowed on an approved report.** Every other write is refused once a report is
	 * approved, and this one is not, because a student withdrawing their consent must be
	 * able to reach a document that has already been approved. Approval is the institution
	 * saying it has stopped writing, not the students losing the ability to change their
	 * minds.
	 */
	public static function handle_refresh_consent() {
		$post = self::posted_report();

		// The same word for a report that is not here and one that is not this reader's: the
		// difference between the two is exactly the fact the fence keeps, and post IDs count
		// upwards, so a handler that said "no longer here" for a stranger's guess and "not
		// something you can do" for a real one would let any member count every other
		// school's reports. `handle_print()` makes the same choice with `unknown()`.
		if ( ! $post instanceof WP_Post ) {
			self::bounce( 'refused' );
		}

		$decision = self::decide_edit( $post );

		if ( empty( $decision['allowed'] ) ) {
			self::bounce( 'refused' );
		}

		check_admin_referer( self::ACTION_REFRESH_CONSENT . '_' . $post->ID );

		$record    = WPCPM_Semester_Report::institution_of( $post );
		$refreshed = WPCPM_Semester_Report::refresh_consent( $post );

		if ( is_wp_error( $refreshed ) ) {
			self::bounce( 'consent-failed', array( 'why' => self::why_for_viewer( $refreshed ) ), self::cohort_of( $post ), $record );
		}

		self::leave( 'consent-refreshed', array(), self::cohort_of( $post ), $record );
	}

	/**
	 * Draft one institution's cohort now, from the manager screens.
	 *
	 * The capability first, before anything posted is read: whether this account may press
	 * the button must not depend on what it posted. Then whether the index holds the record,
	 * before the policy is asked: an ID the site never read is not a subject at all. Then the
	 * policy on the institution the form names, then the nonce, then the shape of the cohort,
	 * then whether a report already exists and whether the roster has a row in that semester,
	 * then the day's ceiling and the lock. A member reaching this by hand gets the one refusal
	 * and the policy is never asked.
	 */
	public static function handle_draft() {
		if ( ! class_exists( 'WPCPM_Semester_Report' ) ) {
			self::bounce( 'unavailable' );
		}

		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			self::bounce( 'refused' );
		}

		$institution = WPCPM_Request::posted_text( 'institution' );

		if ( ! WPCPM_Mentors_Sync::is_record_id( $institution ) ) {
			self::bounce( 'refused' );
		}

		// An ID the index never held is not a subject at all: asking the policy about it would
		// be asking a question about nobody, and the one refusal below answers it just as well
		// without a subject array built for a record that does not exist.
		if ( ! WPCPM_Institutions_Index::has( $institution ) ) {
			self::bounce( 'refused' );
		}

		$decision = WPCPM_Institution_Policy::decide(
			WPCPM_Institution_Policy::ACT_EDIT_SEMESTER_REPORT,
			WPCPM_Institution_Policy::subject_institution( $institution )
		);

		if ( empty( $decision['allowed'] ) ) {
			self::bounce( 'refused' );
		}

		check_admin_referer( self::ACTION_DRAFT );

		$cohort = WPCPM_Request::posted_text( 'cohort' );

		if ( ! WPCPM_Cohort::is_key( $cohort ) || WPCPM_Cohort::NONE === $cohort ) {
			self::bounce( 'bad-cohort', array(), '', $institution );
		}

		// The existing report opens, wherever the press was made: the redirect names the cohort, and the message says
		// why, "It is open below", which is true on the report's own page alone.
		if ( WPCPM_Semester_Report::find( $institution, $cohort ) instanceof WP_Post ) {
			self::leave( 'draft-exists', array(), $cohort, $institution );
		}

		// A semester with none of this institution's rows in it is not a report waiting to be
		// written, it is nothing to write about, and generate() would only produce a document
		// with every section empty for a "semester" the roster never had.
		$in_cohort = 0;

		foreach ( WPCPM_Roster_Index::rows( $institution ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			if ( WPCPM_Cohort::key( isset( $row['start'] ) ? $row['start'] : '' ) === $cohort ) {
				++$in_cohort;
			}
		}

		if ( 0 === $in_cohort ) {
			self::bounce( 'no-rows', array(), '', $institution );
		}

		if ( ! WPCPM_Ceiling::claim( 'report-draft:' . get_current_user_id(), self::DRAFTS_PER_DAY, DAY_IN_SECONDS ) ) {
			self::bounce( 'draft-refused', array(), '', $institution );
		}

		if ( ! self::lock( $institution, $cohort ) ) {
			self::bounce( 'locked', array(), $cohort, $institution );
		}

		$generated = WPCPM_Semester_Report::generate( $institution, $cohort, WPCPM_Semester_Report::ORIGIN_MANAGER );

		self::unlock( $institution, $cohort );

		if ( is_wp_error( $generated ) ) {
			WPCPM_Semester_Report::log( WPCPM_Semester_Report::LOG_DRAFT_FAILED, $institution, $cohort, get_current_user_id(), array( 'why' => $generated->get_error_message() ) );
			self::bounce( 'generate-failed', array( 'why' => self::why_for_viewer( $generated ) ), '', $institution );
		}

		// No mail: the manager who pressed the button is the audience of that mail.
		WPCPM_Semester_Report::log( WPCPM_Semester_Report::LOG_DRAFTED, $institution, $cohort, get_current_user_id() );

		self::leave( 'drafted', array(), $cohort, $institution );
	}

	/**
	 * The daily job: draft every cohort that is due, up to the cap, and tell the managers, in one email for the run.
	 *
	 * One failure is one log line and the next pair still runs; a pair somebody is generating
	 * by hand this minute is left to them and is due again tomorrow if they gave up. Nothing
	 * here is mailed to an institution: a draft is invisible to it until approval.
	 *
	 * @return int How many drafts were written.
	 */
	public static function autodraft_tick() {
		if ( ! class_exists( 'WPCPM_Semester_Report' ) || ! WPCPM_Settings::get_value( 'report_autodraft', true ) ) {
			return 0;
		}

		// First what an earlier run did not get to tell, so a server that cuts every run short keeps nobody waiting. But a
		// run after one that stopped in that email drafts first, so an email that stops every run does not stop the drafting.
		if ( ! self::stopped_telling() ) {
			self::tell_of_drafts();
		}

		$drafted   = 0;
		$attempted = 0;

		foreach ( WPCPM_Semester_Report::due( wp_date( 'Y-m-d' ) ) as $pair ) {
			// The cap counts attempts, because an attempt is what reads the base; a pair
			// somebody else holds the lock on costs nothing and takes no slot.
			if ( $attempted >= self::AUTODRAFT_PER_RUN ) {
				break;
			}

			$institution = (string) $pair['institution'];
			$cohort      = (string) $pair['cohort'];

			if ( ! self::lock( $institution, $cohort ) ) {
				continue;
			}

			++$attempted;

			$generated = WPCPM_Semester_Report::generate( $institution, $cohort, WPCPM_Semester_Report::ORIGIN_AUTO );

			self::unlock( $institution, $cohort );

			if ( is_wp_error( $generated ) ) {
				WPCPM_Semester_Report::log( WPCPM_Semester_Report::LOG_DRAFT_FAILED, $institution, $cohort, 0, array( 'why' => $generated->get_error_message() ) );
				continue;
			}

			update_post_meta( (int) $generated, WPCPM_Semester_Report::META_IN_PROGRESS, (int) $pair['in_progress'] );
			WPCPM_Semester_Report::log( WPCPM_Semester_Report::LOG_DRAFTED, $institution, $cohort, 0, array( 'in_progress' => (int) $pair['in_progress'] ) );

			$untold   = (array) get_option( WPCPM_Semester_Report::OPT_DRAFTS_UNTOLD, array() );
			$untold[] = array(
				'institution' => $institution,
				'cohort'      => $cohort,
				'in_progress' => (int) $pair['in_progress'],
			);
			update_option( WPCPM_Semester_Report::OPT_DRAFTS_UNTOLD, $untold, false );

			++$drafted;
		}

		self::tell_of_drafts();

		return $drafted;
	}

	/**
	 * Tell the managers of the drafts nobody was told of yet: one by its own email, with its own address, and two or more
	 * in one email that lists them. A report that was approved or deleted in the meantime is not told of. The list is
	 * emptied after the email, so a run that is cut short while it sends, or whose every email is refused, leaves it for the
	 * next one: somebody may be told twice, and while no email goes out at all, nobody is told. While the email is sent the
	 * list carries a mark, which `stopped_telling()` reads.
	 */
	private static function tell_of_drafts(): void {
		$untold = (array) get_option( WPCPM_Semester_Report::OPT_DRAFTS_UNTOLD, array() );

		if ( empty( $untold ) || ! class_exists( 'WPCPM_Institutions' ) ) {
			return;
		}

		$drafts = array();

		foreach ( $untold as $one ) {
			if ( ! is_array( $one ) || ! isset( $one['institution'], $one['cohort'], $one['in_progress'] ) ) {
				continue;
			}

			$post = WPCPM_Semester_Report::find( (string) $one['institution'], (string) $one['cohort'] );

			if ( $post instanceof WP_Post && WPCPM_Semester_Report::STATE_DRAFT === WPCPM_Semester_Report::state( $post ) ) {
				$drafts[ $post->ID ] = $one;
			}
		}

		$drafts = array_values( $drafts );
		$sent   = 0;

		if ( $drafts ) {
			update_option( WPCPM_Semester_Report::OPT_DRAFTS_UNTOLD, $untold + array( self::TELLING => 1 ), false );
		}

		if ( 1 === count( $drafts ) ) {
			$sent = WPCPM_Institutions::notify_managers( self::MAIL_DRAFTED, self::drafted_message( (string) $drafts[0]['institution'], (string) $drafts[0]['cohort'], (int) $drafts[0]['in_progress'] ), 'report_notify' );
		} elseif ( $drafts ) {
			$sent = WPCPM_Institutions::notify_managers( self::MAIL_DRAFTS, self::drafts_message( $drafts ), 'report_notify' );
		}

		// Another run can have added drafts while the email was sent: only what was told of comes off the list.
		wp_cache_delete( WPCPM_Semester_Report::OPT_DRAFTS_UNTOLD, 'options' );
		$left = (array) get_option( WPCPM_Semester_Report::OPT_DRAFTS_UNTOLD, array() );
		unset( $left[ self::TELLING ] );

		if ( $sent > 0 || ! $drafts ) {
			$left = array_udiff(
				$left,
				$untold,
				static function ( $a, $b ): int {
					return strcmp( (string) wp_json_encode( $a ), (string) wp_json_encode( $b ) );
				}
			);
		}

		if ( $left ) {
			update_option( WPCPM_Semester_Report::OPT_DRAFTS_UNTOLD, array_values( $left ), false );
		} else {
			delete_option( WPCPM_Semester_Report::OPT_DRAFTS_UNTOLD );
		}
	}

	/**
	 * Whether the run before this one stopped in the middle of its email: the list still carries the mark of it. The mark
	 * is taken off, so that the run after this one tells first again.
	 *
	 * @return bool
	 */
	private static function stopped_telling(): bool {
		$untold = (array) get_option( WPCPM_Semester_Report::OPT_DRAFTS_UNTOLD, array() );

		if ( empty( $untold[ self::TELLING ] ) ) {
			return false;
		}

		unset( $untold[ self::TELLING ] );
		update_option( WPCPM_Semester_Report::OPT_DRAFTS_UNTOLD, $untold, false );

		return true;
	}

	/**
	 * Approve a draft. From here the institution reads it and prints it.
	 *
	 * A report whose consent read fails at this moment is not approved: that read is the half
	 * of the document that decides who is named in it, and a report that cannot be drawn in
	 * full must not be published on the strength of a draft that could.
	 */
	public static function handle_approve() {
		// Pressed in the editor (Scan release 2, INS-03), the press carries the editor's fields: the stale-save fence's
		// `modified` among them, and the approve nonce under its own name beside the save's.
		$editor = '' !== WPCPM_Request::posted_text( 'modified' );
		$post   = self::state_target( self::ACTION_APPROVE, $editor ? self::FIELD_APPROVE_NONCE : '_wpnonce' );
		$cohort = self::cohort_of( $post );
		$record = WPCPM_Semester_Report::institution_of( $post );

		if ( WPCPM_Semester_Report::STATE_APPROVED === WPCPM_Semester_Report::state( $post ) ) {
			self::bounce( 'is-approved', array(), $cohort, $record );
		}

		if ( $editor ) {
			check_admin_referer( self::ACTION_SAVE . '_' . $post->ID );
		}

		// Pressed on As it prints (1.123.145), it approves what was read there. Saved by a colleague since, the report is
		// another one, and nobody has read it: it goes to the institution's accounts by email, so it is read again first.
		$read = $editor ? '' : WPCPM_Request::posted_text( self::FIELD_READ );

		if ( ! $editor && $read !== (string) $post->post_modified_gmt ) {
			self::bounce( 'read-again', array(), $cohort, $record );
		}

		// INS-16: approving mails the institution's accounts, so it asks first; with scripts off on a page of its own.
		WPCPM_Request::ask_first(
			array(
				'question'     => self::approve_question( $post, $record ),
				'button'       => __( 'Approve this report', 'wpcredits-program-manager' ),
				'nonce_action' => self::ACTION_APPROVE . '_' . $post->ID,
				'nonce_name'   => $editor ? self::FIELD_APPROVE_NONCE : '_wpnonce',
				'to'           => self::post_url( $record ),
				// The page's link back is a fresh load of the editor: what was typed is kept first, as a refused save's is.
				'keep'         => $editor ? static function () use ( $post ) {
					self::stash( $post, self::submitted_values( $post ), 'asked' );
				} : null,
			)
		);

		// Held from here to the approval, so what is approved and emailed is what was read, or what this press saved, and it
		// is approved once: no save and no other approval comes in between.
		$token = self::hold( $post );

		// What the editor held at the press is saved first, by the save's own rules: a colleague's save since the
		// page was drawn refuses it with the typing kept, and nothing is approved.
		if ( $editor ) {
			self::write_values( $post, $record, $token );
		}

		$now = '' !== $token ? get_post( $post->ID ) : null;

		if ( $now instanceof WP_Post && WPCPM_Semester_Report::STATE_APPROVED === WPCPM_Semester_Report::state( $now ) ) {
			self::release( $post, $token );
			self::bounce( 'is-approved', array(), $cohort, $record );
		}

		if ( ! $now instanceof WP_Post || ( ! $editor && $read !== (string) $now->post_modified_gmt ) ) {
			self::release( $post, $token );
			self::bounce( 'read-again', array(), $cohort, $record );
		}

		$consent = WPCPM_Semester_Report::consent_check( $now );

		if ( is_wp_error( $consent ) ) {
			self::release( $post, $token );
			self::bounce( $editor ? 'saved-not-approved' : 'approve-failed', array( 'why' => self::why_for_viewer( $consent ) ), $cohort, $record );
		}

		// A look at the answers slower than the hold: the report is somebody else's by now, and may be another one.
		$token = WPCPM_Lock::extend( self::lock_name( 'save', (string) $post->ID ), $token, self::SAVE_LOCK );

		if ( '' === $token ) {
			self::bounce( 'read-again', array(), $cohort, $record );
		}

		WPCPM_Semester_Report::approve( $now, get_current_user_id() );
		self::release( $post, $token );

		WPCPM_Semester_Report::log( WPCPM_Semester_Report::LOG_APPROVED, $record, $cohort, get_current_user_id() );

		// Accounts, never the contact address in Airtable: the site does not write to people
		// who have never signed in to it. Forty of forty-two institutions have no account
		// today, and the flash says so, so the manager sends the PDF by hand.
		$notified = 0;

		foreach ( WPCPM_Institution_Members::members_of( $record ) as $member ) {
			if ( $member instanceof WP_User && WPCPM_Mail::send( $member, self::MAIL_APPROVED, self::approved_message( $cohort ) ) ) {
				++$notified;
			}
		}

		self::leave( 'approved', array( 'detail' => array( 'notified' => $notified ) ), $cohort, $record );
	}

	/**
	 * Make an approved report a draft again. The institution's card drops it on its next load;
	 * a copy already downloaded is theirs, which is why nothing here pretends to recall it.
	 */
	public static function handle_reopen() {
		$post   = self::state_target( self::ACTION_REOPEN );
		$cohort = self::cohort_of( $post );
		$record = WPCPM_Semester_Report::institution_of( $post );

		// Only an approved report can be reopened, the way `handle_approve()` refuses a second
		// approval. `set_state()` refuses a value that is neither draft nor approved and this
		// one is the literal draft, so on a draft `reopen()` deleted nothing, returned true and
		// wrote a second `reopened` line into a log capped at LOG_MAX that is the only record
		// of who did what to a report. The button is drawn only on an approved report, so what
		// reaches here is a stale page or a double submit - and a nonce is good for its whole
		// lifetime, so a stale page's press verifies (deep check FADMN-4).
		if ( WPCPM_Semester_Report::STATE_APPROVED !== WPCPM_Semester_Report::state( $post ) ) {
			self::bounce( 'not-approved', array(), $cohort, $record );
		}

		WPCPM_Semester_Report::reopen( $post );
		WPCPM_Semester_Report::log( WPCPM_Semester_Report::LOG_REOPENED, $record, $cohort, get_current_user_id() );

		self::leave( 'reopened', array(), $cohort, $record );
	}

	/**
	 * The checks the two state buttons share, in the order that has to be identical.
	 *
	 * The report first, because everything else is derived from it: the institution comes
	 * off the post's own meta and never off the form, so another school's report ID is decided
	 * against that school and gets the one refusal. The decision is cheap and is made before
	 * the nonce, and the nonce is keyed to the report.
	 *
	 * @param string $action     The `admin_post_` action, for the nonce.
	 * @param string $nonce_name The field the nonce is posted in: `_wpnonce`, or the approve nonce's own field when
	 *                           Approve is pressed in the editor (Scan release 2).
	 * @return WP_Post The report; a refusal never returns.
	 */
	private static function state_target( $action, $nonce_name = '_wpnonce' ) {
		$post = self::posted_report();

		if ( ! $post instanceof WP_Post ) {
			self::bounce( 'refused' );
		}

		$decision = self::decide_edit( $post );

		if ( empty( $decision['allowed'] ) ) {
			self::bounce( 'refused' );
		}

		check_admin_referer( $action . '_' . $post->ID, $nonce_name );

		return $post;
	}

	/**
	 * The message to the Administrators when a run of the job drafts two reports or more: the template registry's
	 * `reports-drafted`, filled with the site's name, how many, and a line for each.
	 *
	 * @param array[] $drafts Each draft's `institution`, `cohort` and `in_progress`.
	 * @return callable A builder for `WPCPM_Mail::send()`.
	 */
	private static function drafts_message( array $drafts ) {
		$site = WPCPM_Mail::site_name();

		return function () use ( $site, $drafts ) {
			$lines = array();

			foreach ( $drafts as $one ) {
				$left  = (int) $one['in_progress'];
				$parts = array( trim( (string) preg_replace( '/\s+/', ' ', self::institution_name( (string) $one['institution'] ) ) ), WPCPM_Cohort::label( (string) $one['cohort'] ) );

				if ( $left > 0 ) {
					$parts[] = sprintf(
						/* translators: %s: a number of students. Part of a line in an email's list, after an institution's name and a semester. */
						_n( '%s student still in progress', '%s students still in progress', $left, 'wpcredits-program-manager' ),
						number_format_i18n( $left )
					);
				}

				$url     = self::draft_url( (string) $one['institution'], (string) $one['cohort'] );
				$lines[] = implode( ', ', $parts ) . ( '' !== $url ? ': ' . $url : '' );
			}

			return self::rendered(
				self::MAIL_DRAFTS,
				array(
					'site_name'    => $site,
					'count'        => number_format_i18n( count( $drafts ) ),
					'reports_list' => implode( "\n", $lines ),
				)
			);
		};
	}

	/**
	 * A draft's address in the emails about it: the Institution Dashboard, as the institution it was drafted for.
	 *
	 * @param string $institution Institutions record ID.
	 * @param string $cohort      Cohort key.
	 * @return string '' while that page is not published.
	 */
	private static function draft_url( $institution, $cohort ) {
		$url = self::mail_url( $cohort );

		return '' !== $url ? add_query_arg( WPCPM_Institution_Roster::ARG_VIEW, $institution, $url ) : '';
	}

	/**
	 * The message to the Administrators when the job drafts one report: the template registry's
	 * `report-drafted`, filled with the site's name, the institution, the semester, how many of its
	 * students were still in progress, and the draft's address.
	 *
	 * @param string $institution Institutions record ID.
	 * @param string $cohort      Cohort key.
	 * @param int    $in_progress Rows still in progress when it was drafted.
	 * @return callable A builder for `WPCPM_Mail::send()`.
	 */
	private static function drafted_message( $institution, $cohort, $in_progress ) {
		$site = WPCPM_Mail::site_name();

		return function () use ( $site, $institution, $cohort, $in_progress ) {
			return self::rendered(
				self::MAIL_DRAFTED,
				array(
					'site_name'            => $site,
					'institution_name'     => self::institution_name( $institution ),
					'semester'             => WPCPM_Cohort::label( $cohort ),
					// Counted here with the verb that goes with the number, so the template never
					// needs a plural rule; none in progress leaves the sentence out.
					'students_in_progress' => $in_progress > 0
						? sprintf(
							/* translators: %s: a number of students. */
							_n( '%s student in this semester was', '%s students in this semester were', $in_progress, 'wpcredits-program-manager' ),
							number_format_i18n( $in_progress )
						)
						: '',
					'review_link'          => self::draft_url( $institution, $cohort ),
				)
			);
		};
	}

	/**
	 * The message to an institution's accounts when a report is approved: the template registry's
	 * `report-approved`, filled with the site's name, the semester and the report's address.
	 *
	 * @param string $cohort Cohort key.
	 * @return callable A builder for `WPCPM_Mail::send()`.
	 */
	private static function approved_message( $cohort ) {
		$site = WPCPM_Mail::site_name();

		return function () use ( $site, $cohort ) {
			return self::rendered(
				self::MAIL_APPROVED,
				array(
					'site_name'   => $site,
					'semester'    => WPCPM_Cohort::label( $cohort ),
					'report_link' => self::mail_url( $cohort ),
				)
			);
		};
	}

	/**
	 * One of the screen's emails, as the mail layer takes it: the template registry's subject and
	 * body, filled with the values given.
	 *
	 * @param string $id     The template's id.
	 * @param array  $values Each placeholder's value, by name.
	 * @return array{subject:string,body:string} With no such template, no subject, so nothing is sent.
	 */
	private static function rendered( $id, array $values ) {
		$mail = WPCPM_Mail_Templates::render( $id, $values );

		if ( null === $mail ) {
			return array(
				'subject' => '',
				'body'    => '',
			);
		}

		return $mail;
	}

	/**
	 * Put one earlier version of a report back.
	 *
	 * **The revision's `post_parent` is read first, before anything else.** A revision is a
	 * post of its own, and the only thing that ties it to an institution is the post it is a
	 * revision of. Deciding against the revision, or against a report ID the form also
	 * carried, would let somebody restore one institution's version into another's document
	 * by posting two IDs that do not belong together. There is one ID in this form and the
	 * parent is derived from it.
	 */
	public static function handle_restore() {
		$revision_id = self::posted_revision();
		$revision    = $revision_id > 0 ? wp_get_post_revision( $revision_id ) : null;

		// `refused` for a missing revision, a revision of something else and a stranger's
		// report alike, for the reason the other handlers give: revision IDs count upwards too.
		if ( ! $revision instanceof WP_Post ) {
			self::bounce( 'refused' );
		}

		// **The parent first, and taken from the revision, never from the form.** The report
		// this restores is whichever one the revision belongs to; a posted report ID beside a
		// posted revision ID would be two things that need not belong together, and checking
		// the policy against the posted one would let a member of A roll back B's report by
		// naming B's revision and A's report.
		$post = get_post( (int) $revision->post_parent );

		if ( ! class_exists( 'WPCPM_Semester_Report' ) || ! $post instanceof WP_Post || WPCPM_Semester_Report::POST_TYPE !== $post->post_type ) {
			self::bounce( 'refused' );
		}

		$decision = self::decide_edit( $post );

		if ( empty( $decision['allowed'] ) ) {
			self::bounce( 'refused' );
		}

		check_admin_referer( self::ACTION_RESTORE . '_' . $revision->ID );

		// The report's institution, read off the parent the revision belongs to, as the decision was.
		$record = WPCPM_Semester_Report::institution_of( $post );

		if ( WPCPM_Semester_Report::STATE_APPROVED === WPCPM_Semester_Report::state( $post ) ) {
			self::bounce( 'is-approved', array(), self::cohort_of( $post ), $record );
		}

		$restored = wp_restore_post_revision( $revision->ID );

		self::leave( $restored ? 'restored' : 'not-restored', array(), self::cohort_of( $post ), $record );
	}

	/**
	 * Ask the students who have written something and not said whether it may be used.
	 *
	 * **Program managers only** (design spec section 14, open question 2, decided 3 September
	 * 2026), and the capability is required here on top of whatever the policy says. This
	 * button writes to real students asking them to say yes to being named in a document, and
	 * the institution is the party that benefits from the yes: it must not be the party that
	 * sends the reminder. The addresses belong to the program rather than to the school, so
	 * the send belongs to the program too. A member reaching this action by hand is refused
	 * with the same message as anybody else, and nothing is sent and nothing stamped.
	 *
	 * Three further rules, each about not being a nuisance to somebody who is not being paid
	 * to read this site's mail:
	 *
	 * - **never twice inside thirty days**, stamped on the student's own account, so two
	 *   managers pressing this on the same afternoon send one message between them and a
	 *   term's worth of presses send at most one a month;
	 * - **at most `ASK_PER_RUN` a press**, so nothing here can put four hundred messages
	 *   into a queue in one request;
	 * - **the rest are queued** rather than dropped, and go out on cron under the same rules,
	 *   re-asking about the account that pressed before each batch.
	 */
	public static function handle_ask() {
		// Before the post is even looked up, and before the policy: the policy would allow a
		// member of this institution, and this is the one action on the report that a member
		// may not take however well placed they otherwise are. Checked ahead of the lookup so
		// the answer a non-manager gets does not depend on whether the ID they posted names a
		// report, which would be a way to count them.
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			self::bounce( 'ask-refused' );
		}

		$post = self::posted_report();

		if ( ! $post instanceof WP_Post ) {
			self::bounce( 'refused' );
		}

		$decision = self::decide_edit( $post );

		if ( empty( $decision['allowed'] ) ) {
			self::bounce( 'refused' );
		}

		check_admin_referer( self::ACTION_ASK . '_' . $post->ID );

		$record = WPCPM_Semester_Report::institution_of( $post );
		$cohort = self::cohort_of( $post );

		// **One asking at a time for a report.** The yes can be pressed twice (the question page shows nothing while
		// the first press reads the records and writes to the students), and two requests would each build their
		// list before either had stamped a student, and each write to all of them: `asked_recently()` reads a
		// request's own copy of the stamps. So the press that sends takes a lock before the list is read, and a
		// second one is told the students are being asked. The first press, which only counts for the question,
		// takes none. The lock is the generation lock's kind, under a name of its own.
		$sending = WPCPM_Request::confirmed();

		if ( $sending && ! self::lock( $record, self::ASK_LOCK . $cohort ) ) {
			self::bounce( 'ask-busy', array(), $cohort, $record );
		}

		$candidates = self::ask_list( $post );

		if ( is_wp_error( $candidates ) ) {
			self::ask_done( $sending, $record, $cohort );
			self::bounce( 'ask-unread', array( 'why' => self::why_for_viewer( $candidates ) ), $cohort, $record );
		}

		if ( empty( $candidates ) ) {
			self::ask_done( $sending, $record, $cohort );
			self::bounce( 'ask-nobody', array(), $cohort, $record );
		}

		// INS-16: asking mails every student counted here, so it asks first, with the count only this read knows.
		// Always on the server's page: the button carries no browser question, since drawing the count on every row
		// of the Semester reports tab would read every report's answers for a question few presses ask.
		WPCPM_Request::ask_first(
			array(
				'question'     => sprintf(
					/* translators: 1: a number of students, 2: the institution's name, 3: the semester, such as January to June 2026. */
					_n( 'Ask %1$s student of %2$s to answer for the %3$s report? Each is sent one email, and nobody is asked again for 30 days.', 'Ask %1$s students of %2$s to answer for the %3$s report? Each is sent one email, and nobody is asked again for 30 days.', count( $candidates ), 'wpcredits-program-manager' ),
					number_format_i18n( count( $candidates ) ),
					self::institution_name( $record ),
					WPCPM_Cohort::label( $cohort )
				),
				'button'       => __( 'Ask the students', 'wpcredits-program-manager' ),
				'nonce_action' => self::ACTION_ASK . '_' . $post->ID,
				'to'           => self::post_url( $record ),
			)
		);

		$now  = array_slice( $candidates, 0, self::ASK_PER_RUN );
		$rest = array_slice( $candidates, self::ASK_PER_RUN );
		$sent = self::ask_send( $now, $post );

		self::queue_ask( $post, $rest, get_current_user_id() );
		self::ask_done( $sending, $record, $cohort );

		// Back to this institution's own report screen, carrying the switcher argument. A
		// manager presses this from the manager screen, where every institution's reports are
		// listed together; without the argument the redirect would land them on whichever
		// institution is their fallback, reading another school's withheld count as the
		// answer to what they just did.
		self::leave(
			'asked',
			array(
				'detail' => array(
					'sent'   => $sent,
					'queued' => count( $rest ),
				),
			),
			$cohort,
			$record
		);
	}

	/**
	 * Print one report as a standalone document, and stop.
	 *
	 * A `GET` handler, so the order is the one design spec 7.9 sets: the capability and the
	 * membership through `decide()`, and **then** the nonce. Both come before anything else,
	 * and they have to: drawing the document re-reads the students' consent, which is a live
	 * read. A cross-site link therefore causes none.
	 *
	 * **A post ID that is not this reader's gets the unknown-report message, byte for byte
	 * the same as one that does not exist.** Anything else is a membership oracle: a refusal
	 * that says "not yours" for a real ID and "no such report" for a made-up one lets
	 * somebody walk the ID space and learn which institutions have written reports and how
	 * many.
	 */
	public static function handle_print() {
		$post_id = self::requested_report();
		$post    = $post_id > 0 ? get_post( $post_id ) : null;

		if ( ! class_exists( 'WPCPM_Semester_Report' ) || ! $post instanceof WP_Post || WPCPM_Semester_Report::POST_TYPE !== $post->post_type ) {
			self::unknown();
		}

		$decision = WPCPM_Institution_Policy::decide(
			WPCPM_Institution_Policy::ACT_VIEW_SEMESTER_REPORT,
			WPCPM_Institution_Policy::subject_post( $post, WPCPM_Semester_Report::META_INSTITUTION )
		);

		if ( empty( $decision['allowed'] ) ) {
			self::unknown();
		}

		// A member reads approved reports and nothing else, and a draft's print route answers
		// exactly as a nonexistent post's does. The card says a draft is being prepared, in
		// words, on the institution's own page; a route that confirmed it would confirm it to
		// anyone holding a guessed ID.
		if ( ( ! isset( $decision['ground'] ) || WPCPM_Institution_Policy::GROUND_MANAGER !== $decision['ground'] )
			&& WPCPM_Semester_Report::STATE_APPROVED !== WPCPM_Semester_Report::state( $post ) ) {
			self::unknown();
		}

		check_admin_referer( self::ACTION_PRINT . '_' . $post->ID );

		self::send( self::document( $post ) );
	}

	/**
	 * Send the rest of an `ACTION_ASK` press.
	 *
	 * **Both gates are asked again, about the account that pressed**, and in the same order
	 * the handler asks them: the management capability first, then the policy. A manager whose
	 * capability has since been taken away must not have a queue still writing to students in
	 * their name, and neither must one whose institution has since been revoked. This is the
	 * rule `WPCPM_Institution_Create` applies to every slice of an import that runs after the
	 * request that started it has ended, with the extra gate open question 2 added.
	 *
	 * @param int $post_id The report the queue belongs to.
	 */
	public static function drain_ask( $post_id ) {
		$post_id = (int) $post_id;
		$name    = self::QUEUE_PREFIX . $post_id;
		$queued  = get_option( $name );

		if ( ! is_array( $queued ) || empty( $queued['ids'] ) ) {
			delete_option( $name );

			return;
		}

		$post = get_post( $post_id );

		if ( ! $post instanceof WP_Post || ! class_exists( 'WPCPM_Semester_Report' ) || WPCPM_Semester_Report::POST_TYPE !== $post->post_type ) {
			delete_option( $name );

			return;
		}

		$actor = isset( $queued['actor'] ) ? (int) $queued['actor'] : 0;

		if ( $actor < 1 || ! user_can( $actor, WPCPM_Roles::CAP_MANAGE ) ) {
			delete_option( $name );

			return;
		}

		$decision = WPCPM_Institution_Policy::decide(
			WPCPM_Institution_Policy::ACT_EDIT_SEMESTER_REPORT,
			WPCPM_Institution_Policy::subject_post( $post, WPCPM_Semester_Report::META_INSTITUTION ),
			$actor
		);

		if ( empty( $decision['allowed'] ) ) {
			delete_option( $name );

			return;
		}

		$ids  = array_values( array_filter( array_map( 'intval', (array) $queued['ids'] ) ) );
		$now  = array_slice( $ids, 0, self::ASK_PER_RUN );
		$rest = array_slice( $ids, self::ASK_PER_RUN );

		self::ask_send( $now, $post );

		// `queue_ask()` deletes the row when nothing is left, so the queue clears itself and
		// there is one place that writes it.
		self::queue_ask( $post, $rest, $actor );
	}

	/*
	 * What the handlers read and write
	 * --------------------------------------------------------------------
	 */

	/**
	 * The report a posted form names, or null.
	 *
	 * Its own method rather than a line inside each handler, for the reason
	 * `bin/check-references.php` enforces about the other direction: a reader that goes
	 * looking in the wrong superglobal fails silently, and one named method is one place to
	 * check which one it reads.
	 *
	 * @return WP_Post|null
	 */
	private static function posted_report() {
		if ( ! class_exists( 'WPCPM_Semester_Report' ) ) {
			return null;
		}

		$post = get_post( WPCPM_Request::posted_id( 'report' ) );

		return ( $post instanceof WP_Post && WPCPM_Semester_Report::POST_TYPE === $post->post_type ) ? $post : null;
	}

	/**
	 * The revision a posted form names.
	 *
	 * @return int
	 */
	private static function posted_revision() {
		return WPCPM_Request::posted_id( 'revision' );
	}

	/**
	 * The report the print link names.
	 *
	 * Read from the query string, which is where a `wp_nonce_url()` link puts it, and kept
	 * out of the handler for the reason `bin/check-references.php` records.
	 *
	 * @return int
	 */
	private static function requested_report() {
		return WPCPM_Request::id( 'report' );
	}

	/**
	 * The decision every write on this screen is made under.
	 *
	 * The institution comes off the post's own meta, so a report ID from another school is
	 * decided against that school and gets the one refusal.
	 *
	 * @param WP_Post $post The report.
	 * @return array What `decide()` returned.
	 */
	private static function decide_edit( WP_Post $post ) {
		return WPCPM_Institution_Policy::decide(
			WPCPM_Institution_Policy::ACT_EDIT_SEMESTER_REPORT,
			WPCPM_Institution_Policy::subject_post( $post, WPCPM_Semester_Report::META_INSTITUTION )
		);
	}

	/**
	 * Whether this reader may edit this institution's reports.
	 *
	 * The same question the handlers ask, asked again before a control is drawn, so nobody
	 * is shown a button that leads to a refusal.
	 *
	 * @param string $record Institutions record ID.
	 * @return bool
	 */
	private static function may_edit( $record ) {
		$decision = WPCPM_Institution_Policy::decide(
			WPCPM_Institution_Policy::ACT_EDIT_SEMESTER_REPORT,
			WPCPM_Institution_Policy::subject_institution( $record )
		);

		return ! empty( $decision['allowed'] );
	}

	/**
	 * Everything the editing form submitted, cleaned to what the site itself knows about.
	 *
	 * The section keys are the server's and the quote ids come out of the stored snapshot,
	 * so a posted field naming anything else is not read at all rather than being read and
	 * then rejected. That is the difference between a handler that ignores an unknown quote
	 * id and one that could be talked into storing a choice about a quote nobody released.
	 *
	 * @param WP_Post $post The report.
	 * @return array{sections: array, choices: array}
	 */
	private static function submitted_values( WP_Post $post ) {
		$sections = array();

		foreach ( WPCPM_Semester_Report::sections() as $key => $section ) {
			$text = WPCPM_Request::posted_lines( self::text_field( $key ) );

			$sections[ $key ] = array(
				'text'   => mb_substr( $text, 0, (int) WPCPM_Semester_Report::MAX_TEXT ),
				'hidden' => '' !== WPCPM_Request::posted_text( self::hidden_field( $key ) ),
			);
		}

		$snapshot = WPCPM_Semester_Report::snapshot( $post );
		$quotes   = ( isset( $snapshot['quotes'] ) && is_array( $snapshot['quotes'] ) ) ? $snapshot['quotes'] : array();

		// **Start from what is stored, and let the form overwrite only what it drew.** The
		// picker draws the live quotes, and the live list can be shorter than the snapshot's:
		// the consent read failed and it drew nothing, or a colleague pressed "check the
		// students' answers again" between this reader opening the form and pressing Save (the
		// refresh deliberately does not move `post_modified_gmt`, so the stale fence does not
		// fire). An unticked box and a box that was never drawn post the same nothing, and
		// reading both as "unticked" un-included every released quote and deleted every
		// translation on an ordinary Save that then said "Saved." Each drawn quote carries a
		// marker, and a quote without one keeps whatever the school last chose for it. Ids
		// outside the snapshot are still ignored: the marker widens nothing, it only says
		// which of the snapshot's quotes this form was in a position to speak for.
		$stored  = WPCPM_Semester_Report::choices( $post );
		$choices = array();

		foreach ( $quotes as $quote ) {
			$id = isset( $quote['id'] ) ? (string) $quote['id'] : '';

			if ( '' === $id ) {
				continue;
			}

			if ( '' === WPCPM_Request::posted_text( self::offered_field( $id ) ) ) {
				if ( isset( $stored[ $id ] ) && is_array( $stored[ $id ] ) ) {
					$choices[ $id ] = $stored[ $id ];
				}

				continue;
			}

			$translation = WPCPM_Request::posted_lines( self::translation_field( $id ) );

			$choices[ $id ] = array(
				'include'     => '' !== WPCPM_Request::posted_text( self::include_field( $id ) ),
				'translation' => mb_substr( $translation, 0, (int) WPCPM_Semester_Report::MAX_TEXT ),
				// Stored whatever the student said, and read back beside the live `named`
				// flag: a student who withdraws their name is not shown one, and a student
				// who gives it back does not need the school to tick the box again.
				'show_name'   => '' !== WPCPM_Request::posted_text( self::name_field( $id ) ),
			);
		}

		return array(
			'sections' => $sections,
			'choices'  => $choices,
		);
	}

	/**
	 * The narrative as plain text, for the revision diff.
	 *
	 * @param array $sections The submitted sections.
	 * @return string
	 */
	private static function narrative_text( array $sections ) {
		$defined = WPCPM_Semester_Report::sections();
		$lines   = array();

		foreach ( $sections as $key => $section ) {
			$text = isset( $section['text'] ) ? trim( (string) $section['text'] ) : '';

			if ( '' === $text ) {
				continue;
			}

			$title   = isset( $defined[ $key ]['title'] ) ? (string) $defined[ $key ]['title'] : (string) $key;
			$lines[] = $title . "\n" . $text;
		}

		return implode( "\n\n", $lines );
	}

	/*
	 * The stash
	 * --------------------------------------------------------------------
	 */

	/**
	 * Keep a refused save's words, so a race cannot eat somebody's paragraph.
	 *
	 * One stash per account, keyed to the report it was written for. Not a list: the failure
	 * this answers is one person's save landing a second after a colleague's, and a person
	 * who has just been told their words were not saved is looking at the page that offers
	 * them back rather than opening a second report.
	 *
	 * Written as a slashed copy (`wp_slash()`): core's metadata API unslashes every value it
	 * writes and the words read from the form are unslashed already, so a backslash typed in
	 * them would otherwise be gone from the words the page hands back.
	 *
	 * @param WP_Post $post   The report.
	 * @param array   $values What `submitted_values()` read.
	 * @param string  $why    `asked` when the words are kept for the question page's link back (Scan release 2);
	 *                        '' for a save refused as stale.
	 */
	private static function stash( WP_Post $post, array $values, $why = '' ) {
		$user_id = get_current_user_id();

		if ( ! $user_id ) {
			return;
		}

		// **Words a refused save is holding stay the refused save's.** Asked about approving from the page that
		// shows them, they are not turned into typing that is handed back once: they wait until they are saved,
		// under the sentence that says a colleague saved in the meantime.
		if ( 'asked' === $why ) {
			$held = get_user_meta( $user_id, self::META_STASH, true );

			if ( is_array( $held ) && isset( $held['report'] ) && (int) $held['report'] === (int) $post->ID && ( ! isset( $held['why'] ) || '' === (string) $held['why'] ) ) {
				$why = '';
			}
		}

		update_user_meta(
			$user_id,
			self::META_STASH,
			wp_slash(
				array(
					'report'   => (int) $post->ID,
					'at'       => time(),
					'why'      => (string) $why,
					// For typing kept for the link back: the moment the page it was typed on was drawn, as that
					// page's form said it. The editor that hands the typing back says the same moment, so a save
					// from it meets the stale-save fence when a colleague saved since.
					'modified' => 'asked' === $why ? WPCPM_Request::posted_text( 'modified' ) : '',
					'sections' => isset( $values['sections'] ) ? (array) $values['sections'] : array(),
					'choices'  => isset( $values['choices'] ) ? (array) $values['choices'] : array(),
				)
			)
		);
	}

	/**
	 * The stash waiting for one report, or an empty array.
	 *
	 * @param WP_Post $post The report.
	 * @return array
	 */
	private static function stash_for( WP_Post $post ) {
		$stash = get_user_meta( get_current_user_id(), self::META_STASH, true );

		// Which report it was written for, or 0 for no stash at all. Read as one value so that
		// "there is nothing stashed" and "what is stashed belongs to another report" give the
		// same answer, which is what the caller wants: neither is this report's words, and
		// putting one report's paragraphs into another's boxes would be the worse of the two
		// failures this whole mechanism exists to avoid.
		$written_for = ( is_array( $stash ) && isset( $stash['report'] ) ) ? (int) $stash['report'] : 0;

		if ( $written_for <= 0 || $written_for !== (int) $post->ID ) {
			return array();
		}

		// **Typing kept for the question page's link back is handed back once, and not for long** (Scan release 2).
		// It was never refused: the person was asked, and went back. Left to wait as a refused save's words do, it
		// would fill the editor on a later visit, over what a colleague saved since, and a Save from that page
		// would replace theirs with no word about it. So the page the link leads to takes it, and a question left
		// open past `ASKED_FOR` gives nothing back.
		if ( isset( $stash['why'] ) && 'asked' === $stash['why'] ) {
			self::clear_stash();

			if ( ! isset( $stash['at'] ) || time() - (int) $stash['at'] > self::ASKED_FOR ) {
				return array();
			}
		}

		return (array) $stash;
	}

	/**
	 * Throw the stash away, once a save has landed.
	 */
	private static function clear_stash() {
		$user_id = get_current_user_id();

		if ( $user_id ) {
			delete_user_meta( $user_id, self::META_STASH );
		}
	}

	/*
	 * Asking for consent
	 * --------------------------------------------------------------------
	 */

	/**
	 * Let the asking's lock go, when this press took it.
	 *
	 * @param bool   $sending Whether this press took the lock: the one that sends, never the one that only asks.
	 * @param string $record  Institutions record ID.
	 * @param string $cohort  Cohort key.
	 */
	private static function ask_done( $sending, $record, $cohort ) {
		if ( $sending ) {
			self::unlock( $record, self::ASK_LOCK . $cohort );
		}
	}

	/**
	 * The students this press would write to, in roster order.
	 *
	 * **The data half decides who they are.** It is the half that reads the Feedback rows and
	 * therefore the only one that can tell a student who has written something and not said
	 * whether it may be used from one who has written nothing at all. The distinction is the
	 * whole point of the message: the spec's set is "a candidate answer and no permission
	 * answer", and a list built here from the site's own stamps would be that set plus every
	 * student who never filled the form in, which is a mailing to people with nothing to
	 * release. An empty answer means nobody, not everybody.
	 *
	 * Nobody who was asked inside `ASK_AGAIN_AFTER` is in the list. A failed read is returned
	 * as the error rather than as an empty list, because "nobody is waiting to be asked" and
	 * "we could not find out who is" are the same empty array and opposite answers.
	 *
	 * @param WP_Post $post The report.
	 * @return int[]|WP_Error User IDs.
	 */
	private static function ask_list( WP_Post $post ) {
		$ids = WPCPM_Semester_Report::consent_candidates( $post );

		if ( is_wp_error( $ids ) ) {
			return $ids;
		}

		$ready = array();

		foreach ( array_unique( array_filter( array_map( 'intval', $ids ) ) ) as $user_id ) {
			if ( self::asked_recently( $user_id ) ) {
				continue;
			}

			$ready[] = $user_id;
		}

		return $ready;
	}

	/**
	 * Whether this student has had one of these inside `ASK_AGAIN_AFTER`.
	 *
	 * @param int $user_id The student.
	 * @return bool
	 */
	private static function asked_recently( $user_id ) {
		$last = (int) get_user_meta( (int) $user_id, self::META_ASKED, true );

		return $last > 0 && ( time() - $last ) < self::ASK_AGAIN_AFTER;
	}

	/**
	 * Write to each of them, and stamp the ones that went.
	 *
	 * The stamp is written **before** the send rather than after it. A message the mail
	 * server accepted and then bounced is one message; a message this loop retried on the
	 * next press because the stamp had not been written is a second one to somebody who
	 * already had the first. Erring towards not writing again is the right way round for a
	 * message nobody asked to receive.
	 *
	 * @param int[]   $user_ids The students.
	 * @param WP_Post $post     The report.
	 * @return int How many were written to.
	 */
	private static function ask_send( array $user_ids, WP_Post $post ) {
		$sent   = 0;
		$cohort = self::cohort_of( $post );

		foreach ( $user_ids as $user_id ) {
			$user_id = (int) $user_id;

			// Re-asked here as well as in `ask_list()`, because a queue drained days later
			// is a different moment: a student asked by a colleague in the meantime must not
			// get a second copy out of a list that was built before that happened.
			if ( $user_id < 1 || self::asked_recently( $user_id ) ) {
				continue;
			}

			update_user_meta( $user_id, self::META_ASKED, time() );

			if ( WPCPM_Mail::send( $user_id, self::MAIL_CONTEXT, self::ask_message( $cohort ) ) ) {
				++$sent;
			}
		}

		return $sent;
	}

	/**
	 * The consent message: the template registry's `report-consent`, filled with the site's name, the
	 * semester and the student's dashboard, where the two questions are.
	 *
	 * **It names no institution and quotes nothing.** The student knows which school they
	 * are at, and a message repeating a sentence they wrote about their term back at them,
	 * in mail, to prompt them to release it, would be the site using their words to ask
	 * permission to use their words.
	 *
	 * @param string $cohort The cohort key, for the semester the report covers.
	 * @return callable A builder for `WPCPM_Mail::send()`. It is handed the recipient and
	 *                  takes no argument: the message says nothing about the person it is
	 *                  written to beyond what their own locale does to the wording.
	 */
	private static function ask_message( $cohort ) {
		$site = WPCPM_Mail::site_name();

		return function () use ( $site, $cohort ) {
			return self::rendered(
				self::MAIL_CONTEXT,
				array(
					'site_name'      => $site,
					'semester'       => WPCPM_Cohort::label( $cohort ),
					'dashboard_link' => class_exists( 'WPCPM_Students_Dashboard' ) ? WPCPM_Students_Dashboard::page_url() : '',
				)
			);
		};
	}

	/**
	 * Keep the students one press could not reach, and arrange for them to be written to.
	 *
	 * @param WP_Post $post  The report.
	 * @param int[]   $rest  Who is left.
	 * @param int     $actor The account whose authority the queue runs under.
	 */
	private static function queue_ask( WP_Post $post, array $rest, $actor ) {
		$name = self::QUEUE_PREFIX . (int) $post->ID;

		if ( empty( $rest ) ) {
			delete_option( $name );

			return;
		}

		update_option(
			$name,
			array(
				'actor' => (int) $actor,
				'ids'   => array_values( array_filter( array_map( 'intval', $rest ) ) ),
			),
			false
		);

		$args = array( (int) $post->ID );

		if ( ! wp_next_scheduled( self::CRON_ASK, $args ) ) {
			wp_schedule_single_event( time() + 300, self::CRON_ASK, $args );
		}
	}

	/**
	 * Every generate lock and ask queue this screen has left behind.
	 *
	 * Both are keyed to a report's post ID, so neither has a name that can be written down
	 * here; `uninstall.php` calls this rather than carrying a list it could not keep. A lock
	 * is an option rather than a transient on purpose - it has to outlive a request that
	 * died halfway through a generation - and an option nobody deletes is an option forever.
	 *
	 * @return int How many rows went.
	 */
	public static function delete_all() {
		global $wpdb;

		$names = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( self::LOCK_PREFIX ) . '%',
				$wpdb->esc_like( self::QUEUE_PREFIX ) . '%'
			)
		);

		$gone = 0;

		foreach ( (array) $names as $name ) {
			$gone += delete_option( (string) $name ) ? 1 : 0;
		}

		return $gone;
	}

	/*
	 * The printed document
	 * --------------------------------------------------------------------
	 */

	/**
	 * The report as a standalone HTML document.
	 *
	 * No theme part, no `wp_head()`, no enqueue pass: this is echoed from `admin-post.php`
	 * and the stylesheet is inlined, the way the generated agreement is. A theme's header on
	 * a document a school prints and sends to its ministry would put this site's navigation
	 * on the first page of it.
	 *
	 * @param WP_Post $post The report.
	 * @return string A complete HTML document.
	 */
	private static function document( WP_Post $post ) {
		$html  = '<!DOCTYPE html>' . "\n";
		$html .= '<html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '">' . "\n";
		$html .= '<head>' . "\n";
		$html .= '<meta charset="utf-8" />' . "\n";
		$html .= '<meta name="viewport" content="width=device-width, initial-scale=1" />' . "\n";

		// The document names one institution's students and is served to one reader. Nothing
		// about it belongs in an index.
		$html .= '<meta name="robots" content="noindex, nofollow" />' . "\n";

		// The browser proposes the title as the PDF's filename, which is why the report's own
		// title is the whole of it.
		$html .= '<title>' . esc_html( WPCPM_Semester_Report::title( $post ) ) . '</title>' . "\n";
		$html .= '<style>' . "\n" . self::stylesheet() . "\n" . '</style>' . "\n";
		$html .= '</head>' . "\n";
		$html .= '<body class="wpcpm-report-print">' . "\n";
		$html .= self::render_document( $post, true ) . "\n";
		// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- Echoed from admin-post.php with no theme, no `wp_head()` and no `wp_footer()`: there is no enqueue pass to print a handle. The handle is registered all the same, and `script_url()` is the URL it was registered under.
		$html .= '<script src="' . esc_url( self::script_url() ) . '"></script>' . "\n";
		$html .= '</body>' . "\n";
		$html .= '</html>' . "\n";

		return $html;
	}

	/**
	 * The stylesheet, ready to inline.
	 *
	 * Read off disk rather than held as a string so it can be edited as CSS and so the
	 * screen and the paper are dressed by one file. Dropped whole if it ever carries the two
	 * characters that end a tag, in that order, which would close the style element early
	 * and print the remainder of the file as text: an unstyled report is still the whole
	 * report, and a document that broke halfway down is not.
	 *
	 * @return string
	 */
	private static function stylesheet() {
		$path = WPCPM_PLUGIN_DIR . self::STYLE_FILE;

		if ( ! is_readable( $path ) ) {
			return '';
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- The plugin's own stylesheet, read by an absolute path inside its own directory; WP_Filesystem would ask for credentials on a request that has none to give.
		$css = (string) file_get_contents( $path );

		if ( false !== strpos( $css, '</' ) ) {
			return '';
		}

		return trim( $css );
	}

	/**
	 * Send one document and stop.
	 *
	 * Never cached. The page carries one institution's students by name and is built for one
	 * reader; a shared cache holding it would serve one school's report to the next.
	 *
	 * @param string $document A complete HTML document.
	 */
	private static function send( $document ) {
		nocache_headers();

		if ( ! headers_sent() ) {
			header( 'Content-Type: text/html; charset=utf-8' );
			header( 'X-Content-Type-Options: nosniff' );
		}

		echo $document; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A whole HTML document built by document(), which escapes every value it interpolates; escaping it again would print its own markup.
		exit;
	}

	/**
	 * The one message a request for a report this reader may not have gets.
	 *
	 * Byte for byte the same whether the post belongs to another institution, is some other
	 * kind of post, or does not exist. Anything else answers a question the reader is not
	 * entitled to ask.
	 */
	private static function unknown() {
		wp_die( esc_html__( 'That report is not on this site.', 'wpcredits-program-manager' ), 404 );
	}

	/**
	 * The nonced address of one report's printed document.
	 *
	 * No switcher travels on it: the handler resolves the institution from the report post
	 * itself, which is the rule for every post-keyed route in this module.
	 *
	 * @param int $post_id The report.
	 * @return string
	 */
	public static function print_url( $post_id ) {
		$post_id = (int) $post_id;

		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::ACTION_PRINT,
					'report' => $post_id,
				),
				admin_url( 'admin-post.php' )
			),
			self::ACTION_PRINT . '_' . $post_id
		);
	}

	/*
	 * Small readers, the lock, and the words
	 * --------------------------------------------------------------------
	 */

	/**
	 * Take the generation lock for one institution and cohort. The lock a save of a report holds is `hold()`'s.
	 *
	 * `add_option()` is the test-and-set: one INSERT that reports failure when the row
	 * already exists, so two presses arriving together cannot both read the base. A lock
	 * older than `LOCK_TIMEOUT` belonged to a request that died between taking it and
	 * releasing it, and is cleared, since otherwise that one semester could never be
	 * generated again.
	 *
	 * @param string $institution Institutions record ID.
	 * @param string $cohort      Cohort key.
	 * @return bool Whether the lock was taken.
	 */
	private static function lock( $institution, $cohort ) {
		$name = self::lock_name( $institution, $cohort );

		if ( add_option( $name, time(), '', false ) ) {
			return true;
		}

		$held = (int) get_option( $name );

		if ( $held && ( time() - $held ) < self::LOCK_TIMEOUT ) {
			return false;
		}

		update_option( $name, time(), false );

		return true;
	}

	/**
	 * Release the generation lock.
	 *
	 * @param string $institution Institutions record ID.
	 * @param string $cohort      Cohort key.
	 */
	private static function unlock( $institution, $cohort ) {
		delete_option( self::lock_name( $institution, $cohort ) );
	}

	/**
	 * The lock's option name.
	 *
	 * Hashed, because an option name is 191 characters and a record ID plus a cohort key
	 * plus the prefix is close enough to that to be worth not thinking about again.
	 *
	 * @param string $institution Institutions record ID.
	 * @param string $cohort      Cohort key.
	 * @return string
	 */
	private static function lock_name( $institution, $cohort ) {
		return self::LOCK_PREFIX . md5( trim( (string) $institution ) . '|' . trim( (string) $cohort ) );
	}

	/**
	 * The semesters this institution has students in, newest first.
	 *
	 * @param string $record Institutions record ID.
	 * @return string[] Cohort keys.
	 */
	private static function cohorts_of( $record ) {
		$keys = array();

		foreach ( WPCPM_Roster_Index::rows( $record ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$key = WPCPM_Cohort::key( isset( $row['start'] ) ? $row['start'] : '' );

			// A report about "no start date" is a report about nothing anybody can name, and
			// the cohort picker on the roster treats it the same way.
			if ( WPCPM_Cohort::NONE !== $key ) {
				$keys[ $key ] = true;
			}
		}

		$keys = array_keys( $keys );

		// The arguments are reversed, exactly as the roster's own cohort picker reverses
		// them: a school opening this section is nearly always writing about the term that
		// has just ended, and the oldest semester at the top would make the newest the one
		// they have to scroll for. NONE is already out of the list, so nothing has to be
		// held at one end.
		usort(
			$keys,
			static function ( $a, $b ) {
				return WPCPM_Cohort::compare( $b, $a );
			}
		);

		return $keys;
	}

	/**
	 * Every semester `cohorts_of()` would list, plus every semester a report still exists for,
	 * newest first.
	 *
	 * A sync that re-dates or removes a roster row takes the cohort out of `cohorts_of()`, but
	 * the report itself does not stop existing and the institution was already mailed a link
	 * to it: this union is what keeps that link live and the report on the manager's index.
	 *
	 * @param string $record Institutions record ID.
	 * @return string[] Cohort keys.
	 */
	private static function cohorts_with_reports( $record ) {
		$keys = array();

		foreach ( self::cohorts_of( $record ) as $key ) {
			$keys[ $key ] = true;
		}

		foreach ( array_keys( WPCPM_Semester_Report::reports_of( $record ) ) as $key ) {
			$keys[ $key ] = true;
		}

		$keys = array_keys( $keys );

		usort(
			$keys,
			static function ( $a, $b ) {
				return WPCPM_Cohort::compare( $b, $a );
			}
		);

		return $keys;
	}

	/**
	 * Which semester a report is about.
	 *
	 * @param WP_Post $post The report.
	 * @return string
	 */
	private static function cohort_of( WP_Post $post ) {
		return (string) get_post_meta( $post->ID, WPCPM_Semester_Report::META_COHORT, true );
	}

	/**
	 * The stored per-section values.
	 *
	 * @param WP_Post $post The report.
	 * @return array
	 */
	private static function stored_sections( WP_Post $post ) {
		$stored = get_post_meta( $post->ID, WPCPM_Semester_Report::META_SECTIONS, true );

		return is_array( $stored ) ? $stored : array();
	}

	/**
	 * The stored per-quote choices.
	 *
	 * @param WP_Post $post The report.
	 * @return array
	 */
	private static function stored_choices( WP_Post $post ) {
		$stored = get_post_meta( $post->ID, WPCPM_Semester_Report::META_CHOICES, true );

		return is_array( $stored ) ? $stored : array();
	}

	/**
	 * A section's supplied wording, for the four that have one.
	 *
	 * @param array $section A section definition.
	 * @return string
	 */
	private static function default_text( array $section ) {
		return isset( $section['default'] ) ? (string) $section['default'] : '';
	}

	/**
	 * The form field holding one section's prose.
	 *
	 * @param string $key Section key.
	 * @return string
	 */
	private static function text_field( $key ) {
		return 'section_text_' . sanitize_key( $key );
	}

	/**
	 * The form field holding one section's hide toggle.
	 *
	 * @param string $key Section key.
	 * @return string
	 */
	private static function hidden_field( $key ) {
		return 'section_hidden_' . sanitize_key( $key );
	}

	/**
	 * The form field holding one quote's include flag.
	 *
	 * @param string $id Quote id.
	 * @return string
	 */
	private static function include_field( $id ) {
		return 'quote_include_' . sanitize_key( $id );
	}

	/**
	 * The form field holding one quote's show-name flag.
	 *
	 * @param string $id Quote id.
	 * @return string
	 */
	private static function name_field( $id ) {
		return 'quote_name_' . sanitize_key( $id );
	}

	/**
	 * The form field holding one quote's translation.
	 *
	 * @param string $id Quote id.
	 * @return string
	 */
	private static function translation_field( $id ) {
		return 'quote_translation_' . sanitize_key( $id );
	}

	/**
	 * The hidden marker a drawn quote carries, so an absent checkbox can be told from an
	 * absent quote.
	 *
	 * @param string $id Quote id.
	 * @return string
	 */
	private static function offered_field( $id ) {
		return 'quote_offered_' . sanitize_key( $id );
	}

	/**
	 * Leave a message and go back to the report.
	 *
	 * `$record` is the institution the press acted on: the report's own, or the one the
	 * handler resolved, and never the switcher the form happened to carry. It is added to the
	 * address for a viewer who holds `CAP_MANAGE` and for nobody else, because
	 * `resolve_institution()` reads the argument on that branch alone: an administrator comes
	 * back to the institution they were viewing instead of to the first one with a member, and
	 * a member's address is what it always was, since their own membership already places them.
	 * Every handler passes the record it has, so the rule is written here and in no handler. A
	 * press that acted on nothing, such as one on a report that is gone, has none to pass, and
	 * `return_record()` says where an administrator goes.
	 *
	 * @param string $status What happened.
	 * @param array  $extra  Anything the message needs.
	 * @param string $cohort The semester to reopen, when there is one.
	 * @param string $record Institutions record ID the press acted on, or ''.
	 */
	private static function leave( $status, array $extra = array(), $cohort = '', $record = '' ) {
		self::set_flash( $status, $extra );

		$view = current_user_can( WPCPM_Roles::CAP_MANAGE ) ? self::return_record( $record ) : '';

		// The Semester reports view, which draws the card (`card_url()`), with the semester to reopen and, for an
		// Administrator, the school.
		$url = class_exists( 'WPCPM_Institutions_Dashboard' )
			? WPCPM_Institutions_Dashboard::card_url( 'report', $view, '', WPCPM_Cohort::is_key( $cohort ) ? array( self::ARG => (string) $cohort ) : array() )
			: '';

		if ( '' === $url ) {
			$url = home_url( '/' ) . '#wpcpm-report';
			$url = '' !== $view ? add_query_arg( WPCPM_Institution_Roster::ARG_VIEW, $view, $url ) : $url;
		}

		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * The institution an administrator's way back names, or ''.
	 *
	 * What the press acted on, when the handler named it, and then only if it is a record ID: a
	 * press that acted on something goes back to the thing it acted on, and the switcher the
	 * form carried is not asked. A press that acted on nothing, such as one on a report that has
	 * been removed or one refused before the report is known, has no institution of its own, so
	 * its way back is navigation and takes the institution the request says the administrator
	 * was viewing, read where `resolve_institution()` reads it. It is used only if it is a
	 * record ID the pipeline index holds, and the next page load checks it again, so a value
	 * that is stale or made up lands nobody anywhere they could not already open.
	 *
	 * @param string $record Institutions record ID the press acted on, or ''.
	 * @return string
	 */
	private static function return_record( $record ) {
		$record = trim( (string) $record );

		if ( '' !== $record ) {
			return WPCPM_Mentors_Sync::is_record_id( $record ) ? $record : '';
		}

		$asked = trim( WPCPM_Request::text( WPCPM_Institution_Roster::ARG_VIEW ) );

		if ( '' === $asked ) {
			$asked = trim( WPCPM_Request::posted_text( WPCPM_Institution_Roster::ARG_VIEW ) );
		}

		return ( WPCPM_Mentors_Sync::is_record_id( $asked ) && WPCPM_Institutions_Index::has( $asked ) ) ? $asked : '';
	}

	/**
	 * Queue this screen's flash, the one step `leave()` and `bounce()`'s dashboard branch
	 * both need before they redirect.
	 *
	 * @param string $status What happened.
	 * @param array  $extra  Anything the message needs.
	 */
	private static function set_flash( $status, array $extra = array() ) {
		WPCPM_Flash::set(
			self::FLASH,
			array_merge( array( 'status' => (string) $status ), $extra )
		);
	}

	/**
	 * Leave a refusal and go back.
	 *
	 * A successful draft never reaches this method - handle_draft() calls `leave()` directly
	 * on success - so the branch below is refusals only, and a Draft now that actually wrote a
	 * report keeps opening the editor exactly as it did before 1.92.0 (decision 2 of the final
	 * review: success always opens the new draft where the manager reads it).
	 *
	 * @param string $status Why.
	 * @param array  $detail Anything the sentence needs.
	 * @param string $cohort The semester to reopen, when there is one.
	 * @param string $record Institutions record ID the press acted on, or ''; see `leave()`.
	 */
	private static function bounce( $status, array $detail = array(), $cohort = '', $record = '' ) {
		$extra = empty( $detail ) ? array() : array( 'detail' => $detail );

		// A refusal posted from the Administrator Dashboard comes back to it, with its message,
		// rather than to this screen's own wp-admin default: WPCPM_Return::url( '' ) is '' both
		// when the form said nothing about a dashboard and when the page does not exist, and
		// either way the fall-through below is exactly what this method always did.
		if ( class_exists( 'WPCPM_Return' ) ) {
			$url = WPCPM_Return::url( '' );

			if ( '' !== $url ) {
				self::set_flash( $status, $extra );
				wp_safe_redirect( $url );
				exit;
			}
		}

		self::leave( $status, $extra, $cohort, $record );
	}

	/**
	 * Print whatever the last press left to say.
	 *
	 * @param array $flash The flash `render()` read.
	 */
	private static function render_message( array $flash ) {
		if ( empty( $flash['status'] ) ) {
			return;
		}

		// Toned, heard and focused as every card's outcome is (1.123.58, IDB-09). The class
		// modifier is the tone now; the status's own stays in `message_for()` for its other reader.
		$text = self::message_for( $flash )[1];

		echo WPCPM_Dashboard_Card::message( self::tone_for( (string) $flash['status'] ), $text, 'wpcpm-report-card__message' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WPCPM_Dashboard_Card::message() escapes what it prints.
	}

	/**
	 * The tone an outcome is printed in: a thing done is a success, a thing already so or with
	 * nothing to do is news, and every refusal or failure is an error.
	 *
	 * @param string $key The status.
	 * @return string `success`, `info` or `error`.
	 */
	public static function tone_for( $key ) {
		$success = array( 'generated', 'saved', 'drafted', 'approved', 'reopened', 'restored', 'consent-refreshed', 'asked' );
		$info    = array( 'already-generated', 'locked', 'draft-exists', 'not-approved', 'ask-nobody', 'ask-busy' );

		if ( in_array( (string) $key, $success, true ) ) {
			return 'success';
		}

		return in_array( (string) $key, $info, true ) ? 'info' : 'error';
	}

	/**
	 * The `[ css_class, text ]` pair `render_message()` prints, for a caller that draws this
	 * screen's messages somewhere else - the Administrator Dashboard, since 1.92.0, reads a
	 * refused Draft now on its own flash channel and has to say the same thing this screen
	 * would (final review, Important 2). One map, read by both, so a refusal is never spelled
	 * two ways in two files.
	 *
	 * @param array $flash A flash this screen or `WPCPM_Flash::take( self::FLASH )` read.
	 * @return array{0: string, 1: string} The class modifier and the sentence, both '' for an
	 *                                     empty flash.
	 */
	public static function message_for( array $flash ) {
		$key = ! empty( $flash['status'] ) ? (string) $flash['status'] : '';

		if ( '' === $key ) {
			return array( '', '' );
		}

		$said   = self::messages();
		$text   = isset( $said[ $key ] ) ? $said[ $key ] : $said['unknown'];
		$detail = ( isset( $flash['detail'] ) && is_array( $flash['detail'] ) ) ? $flash['detail'] : array();
		$sums   = self::summary_sentence( $key, $detail );

		if ( '' !== $sums ) {
			$text = $sums;
		}

		return array( sanitize_html_class( $key ), $text );
	}

	/**
	 * The sentences that have to carry a number or a reason, or ''.
	 *
	 * @param string $key    The status.
	 * @param array  $detail What the handler counted.
	 * @return string
	 */
	private static function summary_sentence( $key, array $detail ) {
		if ( 'asked' === $key ) {
			$sent   = isset( $detail['sent'] ) ? (int) $detail['sent'] : 0;
			$queued = isset( $detail['queued'] ) ? (int) $detail['queued'] : 0;

			if ( $queued > 0 ) {
				return sprintf(
					/* translators: 1: messages sent now, 2: messages still to go. */
					__( '%1$s students have been asked. %2$s more are queued and will be written to shortly.', 'wpcredits-program-manager' ),
					number_format_i18n( $sent ),
					number_format_i18n( $queued )
				);
			}

			return sprintf(
				/* translators: %s: a number of students. */
				_n( '%s student has been asked.', '%s students have been asked.', $sent, 'wpcredits-program-manager' ),
				number_format_i18n( $sent )
			);
		}

		if ( 'approved' === $key && array_key_exists( 'notified', $detail ) ) {
			$notified = (int) $detail['notified'];

			if ( $notified < 1 ) {
				return __( 'Approved. No institution account to notify; send the PDF by hand.', 'wpcredits-program-manager' );
			}

			return sprintf(
				/* translators: %s: a number of accounts. */
				_n( 'Approved. The institution can now read and download it; %s of its accounts was told.', 'Approved. The institution can now read and download it; %s of its accounts were told.', $notified, 'wpcredits-program-manager' ),
				number_format_i18n( $notified )
			);
		}

		// Saved, then not approved (Scan release 2): the typing was kept, so the sentence still says so, and the
		// read's reason follows it once, with the advice it gives. "That did not work" would tell somebody their
		// words were lost.
		if ( 'saved-not-approved' === $key && ! empty( $detail['why'] ) ) {
			return sprintf(
				/* translators: %s: the reason, from the program records. */
				__( 'Your changes were saved, but the report was not approved: %s', 'wpcredits-program-manager' ),
				(string) $detail['why']
			);
		}

		// **The generation's own words, verbatim.** `WPCPM_Airtable` says which read failed
		// and why, and a school looking at "the report could not be written" with no reason
		// has nothing to tell the person they are about to ask for help.
		if ( ( 'generate-failed' === $key || 'consent-failed' === $key || 'ask-unread' === $key || 'approve-failed' === $key ) && ! empty( $detail['why'] ) ) {
			return sprintf(
				/* translators: %s: the reason, from the program records. */
				__( 'That did not work: %s', 'wpcredits-program-manager' ),
				(string) $detail['why']
			);
		}

		return '';
	}

	/**
	 * The "why" a reader may be shown beside a failed read: Airtable's own words for a
	 * manager, a fixed sentence for anybody else.
	 *
	 * The client's messages quote the HTTP status and, on a 401 or 403, Airtable's hint
	 * about the token's scopes. A program manager can act on that; an institution member
	 * cannot, and the export module already refuses to print it to them for the reason that
	 * a partner's screen is not the place for the program's credentials to be described. The
	 * generic sentence the status key already carries says the records could not be read;
	 * this adds only what a member can use, which is whether waiting a minute will help.
	 *
	 * @param WP_Error $error The failed read.
	 * @return string What to print after the status sentence, or '' for nothing more.
	 */
	private static function why_for_viewer( WP_Error $error ) {
		if ( current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			return $error->get_error_message();
		}

		if ( 'wpcpm_airtable_rate_limited' === $error->get_error_code() ) {
			return __( 'The program records are busy at the moment. Try again in a minute.', 'wpcredits-program-manager' );
		}

		return '';
	}

	/**
	 * Every sentence this screen can say about what just happened.
	 *
	 * In one map so a refusal cannot be written twice in two wordings, and so the ones an
	 * outsider can trigger can be read together and checked for saying too much.
	 *
	 * @return array<string, string>
	 */
	public static function messages() {
		return array(
			'generated'          => __( 'The first draft is ready. Nothing in it has been sent anywhere.', 'wpcredits-program-manager' ),
			'generate-failed'    => __( 'The report could not be written, because the program records could not be read. Nothing was saved. Try again shortly.', 'wpcredits-program-manager' ),
			'already-generated'  => __( 'There is already a report for that semester.', 'wpcredits-program-manager' ),
			'locked'             => __( 'That report is being written right now. Give it a moment and look again.', 'wpcredits-program-manager' ),
			'saved'              => __( 'Saved.', 'wpcredits-program-manager' ),
			// The one refusal that is not about permission, and the only one worth spelling
			// out: the reader has words on screen that the site does not hold, and the next
			// sentence they read has to be about getting them back.
			'stale'              => __( 'Someone else saved this report after you opened it. Nothing you sent was lost: your words are in the boxes on Write, and the version that was saved is on As it prints.', 'wpcredits-program-manager' ),
			'drafted'            => __( 'The draft is ready for review. Nothing in it has been sent anywhere, and the institution cannot see it until it is approved.', 'wpcredits-program-manager' ),
			'draft-exists'       => __( 'There is already a report for that semester. It is open below.', 'wpcredits-program-manager' ),
			'no-rows'            => __( 'That institution has no students in that semester, so there is nothing to report on.', 'wpcredits-program-manager' ),
			'draft-refused'      => __( 'That is enough drafts for one day. Try again tomorrow.', 'wpcredits-program-manager' ),
			'is-approved'        => __( 'That report is approved. Reopen it before changing anything.', 'wpcredits-program-manager' ),
			'approved'           => __( 'Approved. The institution can now read and download it.', 'wpcredits-program-manager' ),
			'approve-failed'     => __( 'The report was not approved, because the students\' answers could not be read just now. Nothing changed. Try again shortly.', 'wpcredits-program-manager' ),
			// Approve pressed in the editor saves first (Scan release 2): the typing is kept even when approving fails.
			'saved-not-approved' => __( 'Your changes were saved, but the report was not approved, because the students\' answers could not be read just now. Try again shortly.', 'wpcredits-program-manager' ),
			'read-again'         => __( 'The report was not approved: it changed after you opened it. Read it again, then approve it.', 'wpcredits-program-manager' ),
			'not-approved'       => __( 'That report is a draft already, so there was nothing to reopen.', 'wpcredits-program-manager' ),
			'reopened'           => __( 'This report is a draft again. The institution no longer sees it until it is approved once more.', 'wpcredits-program-manager' ),
			'restored'           => __( 'That version is back.', 'wpcredits-program-manager' ),
			'not-restored'       => __( 'That version could not be put back.', 'wpcredits-program-manager' ),
			'consent-refreshed'  => __( 'The students\' answers have been read again, and the report shows what they say now.', 'wpcredits-program-manager' ),
			'consent-failed'     => __( 'The students\' answers could not be read just now. The report is unchanged. Try again shortly.', 'wpcredits-program-manager' ),
			'asked'              => __( 'The students have been asked.', 'wpcredits-program-manager' ),
			// A second yes while the first is still writing to them (Scan release 2).
			'ask-busy'           => __( 'These students are being asked right now. Nothing more was sent.', 'wpcredits-program-manager' ),
			'ask-nobody'         => __( 'There is nobody to ask: everybody in this semester who has written something has either answered or been asked in the last thirty days.', 'wpcredits-program-manager' ),
			// Said in the same words to a member as to a stranger. Naming the capability
			// would tell whoever tried exactly which one to go looking for.
			'ask-refused'        => __( 'Only an Administrator can send that request. The students who have not answered are counted below; ask an Administrator to write to them.', 'wpcredits-program-manager' ),
			'ask-unread'         => __( 'Nobody was written to, because the program records could not be read and there is no way to tell who has already answered. Try again shortly.', 'wpcredits-program-manager' ),
			'bad-cohort'         => __( 'Choose the semester the report is about.', 'wpcredits-program-manager' ),
			'refused'            => __( 'That is not something you can do here.', 'wpcredits-program-manager' ),
			'unavailable'        => __( 'Semester reports are not available on this site yet.', 'wpcredits-program-manager' ),
			'unknown'            => __( 'Something about that report could not be read.', 'wpcredits-program-manager' ),
		);
	}
}
