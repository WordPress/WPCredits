<?php
/**
 * Students module - the public form a student registers through (1.123.54).
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Loaded here as well as by the plugin's loader, as the mentor form loads it: the suites require
// this class with a handful of others, and `require_once` is idempotent by real path.
require_once dirname( __DIR__ ) . '/class-wpcpm-form-stash.php';
require_once dirname( __DIR__ ) . '/class-wpcpm-form-errors.php';

/**
 * The form at /student-registration/, and everything that guards it (design of 5 November 2026,
 * sections 3, 3.1, 3.2, 3.3 and 7).
 *
 * The mentor application form's shape with the student's questions, which are the program's Airtable
 * form's fourteen, in its order and with its words (section 3). The order the checks run in is the
 * mentor form's, through `WPCPM_Form_Guard`, under this form's own keys: the per-actor ceiling (thirty
 * an hour, the product owner's call, since a whole class registers from one campus network), the
 * nonce, the switch and what the form needs to be drawn, the honeypot, the dwell token, the
 * answers, requiredness, consent (in the same pass since 1.123.58), the two site-wide limits (past 200 a day a registration is held for an
 * Administrator, past 40 it waits for the hourly job), then the registration, which is handed to
 * `WPCPM_Student_Registration_Process` once the answer has gone (`process_after_answer()`).
 *
 * **The page answers first** (the product owner, 5 November 2026). The steps after the guard take a
 * different time for each kind of address, so the redirect never waits for them: the process runs
 * on `shutdown`, after the server has let the answer go, or, where it cannot, in the hourly job.
 *
 * **Every path ends on one page.** Whatever became of the registration (written, an account found, an
 * address held already, Airtable down, a held lock, caught as spam), the student is sent back to the
 * same bare `sent` answer and reads the same sentence: the page never says whether an address belongs
 * to a student. The email to the address is where the difference is told.
 *
 * **Once the site keeps the students' record, and while it is frozen for the move**
 * (`WPCPM_Student_Registration_Process::confirms()`), a registration counts only once its address is confirmed:
 * the form stores it unconfirmed, sends the address one link once the answer has gone, and answers every sender,
 * spam included, with the one sentence that says to look for it (`check-email`). The link comes back to this
 * page, where the server reads it (`read_link()`) and answers with a sentence of its own; no script is involved.
 *
 * **Nothing here reads Airtable.** The page is drawn from the site's copies: the institutions the
 * institutions sync holds, at the stages the setting names (never a test institution, by the site's
 * rule, `WPCPM_Test_Institutions::is_test()`, except to an Administrator), and the Languages table's
 * copy. The process that runs once a submission's answer has gone is the one place a public request reaches Airtable.
 *
 * The page is deliberately **not gated**, as the other forms' are not: see `ensure_page()`. Its
 * introduction and its thank-you are the owner's to word on the page: the page starts with the Airtable
 * form's introduction, and the block's `thanks` takes the thank-you's place.
 */
final class WPCPM_Student_Registration_Form {

	const SHORTCODE = 'wpcpm_student_registration';
	const BLOCK     = 'wpcpm/student-registration';
	const OPT_PAGE  = 'wpcpm_student_registration_page_id';

	/** The page's slug. Chosen once and never renamed: a rename breaks every link anybody was sent. */
	const SLUG = 'student-registration';

	/** The `admin_post_` action the form posts to, registered for logged-out visitors too. */
	const ACTION_SUBMIT = 'wpcpm_student_register';

	/** The press on the page a link opens, which confirms the address (`handle_confirm()`). */
	const ACTION_CONFIRM = 'wpcpm_student_register_confirm';

	/** The press's field naming the registration whose answers its page showed. */
	const FIELD_SHOWN = 'wpcpm_sreg_shown';

	/** The dwell token's scope: a token minted for another form is a forgery here. */
	const DWELL_SCOPE = 'wpcpm-student-registration-dwell';

	/** The per-actor ceiling's key prefix. */
	const ACTOR_PREFIX = 'student-register';

	/** The site-wide ceiling's key: the guard's forty a day. */
	const SITE_KEY = 'student-register-site';

	/**
	 * The second daily limit (the product owner, 5 November 2026): past this many registrations in a
	 * day, one is still stored and thanked, but held for an Administrator, who writes it with Write it
	 * now on the Registrations tab.
	 */
	const HOLD_PER_DAY = 200;

	/** The second daily limit's key. */
	const SITE_HOLD_KEY = 'student-register-hold';

	/** How long a stashed failure survives the redirect, in minutes. */
	const TRANSIENT_MINUTES = 30;

	/** Prefix for those stashes. */
	const TRANSIENT_PREFIX = 'wpcpm_sreg_';

	/**
	 * The posts one network address may send in an hour: thirty, where the other forms take five, since
	 * a whole class registers from one campus network (the product owner, 5 November 2026).
	 */
	const PER_HOUR = 30;

	/** The redirect's argument when there is a stash: its id. Nothing typed is ever in the address. */
	const QUERY_STASH = 'wpcpm_sreg';

	/** The redirect's argument when there is no stash: the outcome, as itself. */
	const QUERY_OUTCOME = 'wpcpm_sreg_said';

	/**
	 * The link that confirms a registration's address carries its token under this argument, and the registration's
	 * ID under `QUERY_STASH`: a stash's id never comes with a token, so a request that carries one is a link. The
	 * press on the link's page posts the two under the same names.
	 */
	const QUERY_TOKEN = 'wpcpm_sreg_token';

	/** The posted array holding the answers, keyed by question key. */
	const FIELD_ANSWERS = 'wpcpm_student_registration';

	/**
	 * The honeypot's field name. Not a word a browser autofills for a person: a genuine registration
	 * filed as spam would be a student lost.
	 */
	const HONEYPOT = 'wpcpm_confirm_campus';

	/** The dwell token's field name. */
	const TOKEN_FIELD = 'wpcpm_student_registration_token';

	/** The program's public address, which the page's introduction gives. */
	const CONTACT = 'education@wordpressfoundation.org';


	/** Longest free-text answer kept, in characters. */
	const MAX_TEXT = 2000;

	/**
	 * What lets the answer go before the work after it, in place of PHP-FPM's
	 * `fastcgi_finish_request()`: a callable, false for a server with none, or null for PHP's own
	 * (`for_tests()`).
	 *
	 * @var callable|false|null
	 */
	private static $finisher = null;

	/**
	 * Replace what lets the answer go before the work after it. Test-only.
	 *
	 * The suites run under the CLI, which has no `fastcgi_finish_request()`. Nothing in the plugin
	 * calls this; bin/test-student-registration.php does, with a callable that keeps the moment the
	 * answer would have gone, or false to play a server that cannot finish an answer early.
	 *
	 * @param callable|false|null $finisher Called in place of `fastcgi_finish_request()`, false for
	 *                                      none, or null for the real thing.
	 */
	public static function for_tests( $finisher = null ) {
		self::$finisher = $finisher;
	}

	/**
	 * The key of the dwell token this request claimed, while its press has stored no registration:
	 * every bounce forgets the token's record (`WPCPM_Form_Guard::bounced()`) and the stored
	 * registration takes its place (`landed()`), so a second press of the token knows what to answer
	 * (1.123.58).
	 *
	 * @var string
	 */
	private static $dwell = '';

	/**
	 * Whether this request ticked the consent box. A bounce that draws the form again keeps the
	 * tick with the other answers (1.123.58, trial T2): the person ticked it, and a box drawn empty
	 * again is refused by the browser itself on the next Send. It is never one of the values a row
	 * stores; `bounce()` adds it to the stash alone.
	 *
	 * @var bool
	 */
	private static $ticked = false;

	/**
	 * Hooks. The submit is registered for logged-out visitors as well, which is the whole point: a
	 * student has no account.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'admin_post_' . self::ACTION_SUBMIT, array( __CLASS__, 'handle_submit' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION_SUBMIT, array( __CLASS__, 'handle_submit' ) );
		add_action( 'admin_post_' . self::ACTION_CONFIRM, array( __CLASS__, 'handle_confirm' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION_CONFIRM, array( __CLASS__, 'handle_confirm' ) );
		add_action( 'template_redirect', array( __CLASS__, 'no_cache' ) );
		add_action( 'template_redirect', array( __CLASS__, 'read_link' ) );
	}

	/**
	 * Register the shortcode, the block and the stylesheet (the mentor form's, under its handle).
	 */
	public static function register() {
		if ( ! wp_style_is( WPCPM_Mentor_Application_Form::STYLE, 'registered' ) ) {
			wp_register_style( WPCPM_Mentor_Application_Form::STYLE, WPCPM_PLUGIN_URL . 'assets/css/application.css', array(), WPCPM_VERSION );
		}

		if ( ! wp_script_is( 'wpcpm-forms', 'registered' ) ) {
			wp_register_script( 'wpcpm-forms', WPCPM_PLUGIN_URL . 'assets/js/forms.js', array(), WPCPM_VERSION, true );
		}

		add_shortcode( self::SHORTCODE, array( __CLASS__, 'render' ) );

		$block_dir = WPCPM_PLUGIN_DIR . 'blocks/student-registration';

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
	 * Create the form's page if it is missing, or adopt one at the slug, as it stands.
	 *
	 * A page this makes starts with the Airtable form's introduction, three paragraphs the owner edits
	 * on the page, then the form's block.
	 *
	 * **Left ungated on purpose**, as the other forms' pages are: an absent access level means
	 * public, and the people this page is for have no account.
	 *
	 * @return int Page ID, or 0 on failure.
	 */
	public static function ensure_page() {
		$page_id = (int) get_option( self::OPT_PAGE );

		if ( $page_id ) {
			$existing = get_post( $page_id );

			if ( $existing instanceof WP_Post && 'trash' !== $existing->post_status ) {
				return $page_id;
			}
		}

		$existing = get_page_by_path( self::SLUG );

		if ( $existing instanceof WP_Post ) {
			update_option( self::OPT_PAGE, (int) $existing->ID, false );

			return (int) $existing->ID;
		}

		$page_id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => __( 'Student registration', 'wpcredits-program-manager' ),
				'post_name'    => self::SLUG,
				'post_content' => self::starting_content(),
			),
			true
		);

		if ( is_wp_error( $page_id ) || ! $page_id ) {
			return 0;
		}

		update_option( self::OPT_PAGE, (int) $page_id, false );

		return (int) $page_id;
	}

	/**
	 * What a page this plugin makes starts with: the Airtable form's introduction, in three paragraph
	 * blocks, then the form's block.
	 *
	 * @return string Block markup.
	 */
	public static function starting_content() {
		$paragraphs = array(
			esc_html__( 'Welcome!', 'wpcredits-program-manager' ),
			esc_html__( 'Fill out this short form to express your interest in joining the program. It only takes a few minutes and helps us better understand your background and availability.', 'wpcredits-program-manager' ),
			sprintf(
				/* translators: %s: the program's email address, as a link. */
				esc_html__( 'If you have any questions before submitting your interest, feel free to contact us at %s', 'wpcredits-program-manager' ),
				'<a href="mailto:' . esc_attr( self::CONTACT ) . '">' . esc_html( self::CONTACT ) . '</a>'
			),
		);
		$blocks     = array();

		foreach ( $paragraphs as $paragraph ) {
			$blocks[] = "<!-- wp:paragraph {\"className\":\"wpcpm-application-intro\"} -->\n<p class=\"wpcpm-application-intro\">" . $paragraph . "</p>\n<!-- /wp:paragraph -->";
		}

		$blocks[] = '<!-- wp:' . self::BLOCK . ' /-->';

		return implode( "\n\n", $blocks );
	}

	/**
	 * The program's public address as a link that starts an email, for the pages that say whom to write to.
	 *
	 * @return string HTML, escaped.
	 */
	public static function contact_link(): string {
		return '<a href="mailto:' . esc_attr( self::CONTACT ) . '">' . esc_html( self::CONTACT ) . '</a>';
	}

	/**
	 * Markup whose words hold the public address, with the address made a link.
	 *
	 * @param string $html Escaped markup.
	 * @return string
	 */
	public static function link_contact( string $html ): string {
		return str_replace( esc_html( self::CONTACT ), self::contact_link(), $html );
	}

	/**
	 * The form's page address, while it is published.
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
	 * The link that confirms a registration's address: the form's own page, with the registration's ID and the token.
	 * Where the page is not published, the site's front page, as every answer of the form goes there: `read_link()`
	 * answers a link that does not work there as on the form's page, and a link that works opens its page wherever the
	 * form is drawn.
	 *
	 * @param int    $post_id The registration.
	 * @param string $token   The token.
	 * @return string
	 */
	public static function confirm_url( $post_id, $token ) {
		$page = self::page_url();

		return add_query_arg(
			array(
				self::QUERY_STASH => (int) $post_id,
				self::QUERY_TOKEN => (string) $token,
			),
			'' !== $page ? $page : home_url( '/' )
		);
	}

	/**
	 * Read the link that confirms a registration's address, by the server, before the page is drawn: a request that
	 * carries a token (`QUERY_TOKEN`) and the registration's ID (`QUERY_STASH`). Nothing of it is cached. Opening the
	 * link changes nothing and takes no lock, since a mail scanner opens every link of an email: a link that works is
	 * left to the page, which shows the answers of the registration it would confirm and one button
	 * (`render_link_page()`), and only the press confirms (`handle_confirm()`). A link used already, until its end, is
	 * answered as its press was, `confirmed` (`WPCPM_Student_Registration::link_used()`); a link that does not work,
	 * whatever the reason, and a token that is not 64 lowercase hexadecimal characters as sent, `link-ended`; each
	 * through a redirect to the form's page with the outcome bare, so the token leaves the address bar. A request with
	 * no token is left as it was.
	 */
	public static function read_link() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The token is the link's own proof, checked against its hash; nothing is written here.
		$token = self::token_in( $_GET );

		if ( null === $token ) {
			return;
		}

		self::send_no_cache();

		$id = WPCPM_Request::id( self::QUERY_STASH );

		if ( null === WPCPM_Student_Registration::link_registration( $id, $token ) ) {
			self::bounce( WPCPM_Student_Registration::link_used( $id, $token ) ? 'confirmed' : 'link-ended' );
		}
	}

	/**
	 * The press on the link's page: the registration the page showed is confirmed
	 * (`WPCPM_Student_Registration::confirm()`), and the page answered with one sentence through a redirect to the form's
	 * page with the outcome bare, so a reload says it again without pressing twice: `confirmed`, for a link used already
	 * too (a second press, a double click), `link-busy` when another request held the address past the press's wait,
	 * and `link-ended` for any link that does not work, a token not as sent among them. Where another registration of the address arrived after the page was drawn, the press confirms nothing
	 * and goes back to the link, whose page shows the newer answers. Nothing of it is cached.
	 */
	public static function handle_confirm() {
		self::send_no_cache();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The token is the press's own proof, checked against its hash before anything is written.
		$token = self::token_in( $_POST );
		$id    = WPCPM_Request::posted_id( self::QUERY_STASH );

		if ( null === $token || '' === $token ) {
			self::bounce( 'link-ended' );
		}

		$answer = WPCPM_Student_Registration::confirm( $id, $token, 0, WPCPM_Request::posted_id( self::FIELD_SHOWN ) );

		if ( true === $answer ) {
			self::bounce( 'confirmed' );
		}

		$code = is_wp_error( $answer ) ? $answer->get_error_code() : '';

		if ( 'wpcpm_sreg_newer' === $code ) {
			wp_safe_redirect( self::confirm_url( $id, $token ) );
			exit;
		}

		self::bounce( 'wpcpm_sreg_busy' === $code ? 'link-busy' : 'link-ended' );
	}

	/**
	 * The token a request carries under `QUERY_TOKEN`, read as it was sent: no case folded and nothing stripped.
	 *
	 * @param array $source `$_GET` or `$_POST`.
	 * @return string|null Null when there is none; '' when it is anything but 64 lowercase hexadecimal characters; else
	 *                     the token.
	 */
	private static function token_in( array $source ) {
		if ( ! array_key_exists( self::QUERY_TOKEN, $source ) ) {
			return null;
		}

		$raw = is_string( $source[ self::QUERY_TOKEN ] ) ? wp_unslash( $source[ self::QUERY_TOKEN ] ) : '';

		return WPCPM_Student_Registration::is_token( $raw ) ? $raw : '';
	}

	/**
	 * The link the address bar carries, once it works: the link's registration, the one its page shows, and the token;
	 * null with no token, or one that does not work.
	 *
	 * @return array{0: int, 1: WP_Post, 2: string}|null
	 */
	private static function link_shown() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read only: the token is the link's own proof.
		$token = self::token_in( $_GET );

		if ( null === $token || '' === $token ) {
			return null;
		}

		$id    = WPCPM_Request::id( self::QUERY_STASH );
		$shown = WPCPM_Student_Registration::link_registration( $id, $token );

		return null === $shown ? null : array( $id, $shown, $token );
	}

	/**
	 * The page a link that works opens, in the form's place: the answers of the registration it would confirm, under
	 * the form's own labels (the privacy tick no answer; a question left blank, and the track where none was asked,
	 * not listed); the one line that says what to do if something is wrong; and one button, in a form that posts the
	 * link and the registration shown. No script: the page works as it is drawn.
	 *
	 * @param int     $link_id The link's registration.
	 * @param WP_Post $shown   The registration shown.
	 * @param string  $token   The token.
	 * @return string
	 */
	private static function render_link_page( $link_id, WP_Post $shown, $token ) {
		$fields = WPCPM_Student_Registration::fields_of( $shown );
		$rows   = '';

		foreach ( self::fields() as $key => $spec ) {
			$answer = isset( $fields[ $key ] ) ? $fields[ $key ] : '';

			if ( 'consent' === $spec['type'] ) {
				continue;
			} elseif ( 'statement' === $spec['type'] ) {
				$text = true === $answer ? __( 'Agreed', 'wpcredits-program-manager' ) : '';
			} elseif ( 'institution' === $spec['type'] ) {
				$text = self::institution_shown( $fields );
			} elseif ( 'track' === $spec['type'] ) {
				// The track's name as the student saw it, never the posted key (a status).
				$text = isset( $fields['track_name'] ) && is_scalar( $fields['track_name'] ) ? (string) $fields['track_name'] : '';
			} elseif ( is_array( $answer ) ) {
				$text = implode( ', ', array_map( 'strval', array_filter( $answer, 'is_scalar' ) ) );
			} else {
				$text = is_scalar( $answer ) ? (string) $answer : '';
			}

			if ( '' === trim( $text ) ) {
				continue;
			}

			$rows .= sprintf( '<tr><th scope="row">%1$s</th><td>%2$s</td></tr>', esc_html( $spec['label'] ), nl2br( esc_html( $text ) ) );
		}

		$out  = '<div class="wpcpm-application">';
		$out .= '<table class="wpcpm-application__answers"><tbody>' . $rows . '</tbody></table>';
		$out .= '<p>' . esc_html__( 'If something here is wrong, send the form again with the right answers, then open this link again.', 'wpcredits-program-manager' ) . '</p>';
		$out .= sprintf( '<form class="wpcpm-application__form" method="post" action="%s">', esc_url( admin_url( 'admin-post.php' ) ) );
		$out .= sprintf( '<input type="hidden" name="action" value="%s" />', esc_attr( self::ACTION_CONFIRM ) );
		$out .= sprintf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::QUERY_STASH ), esc_attr( (string) (int) $link_id ) );
		$out .= sprintf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::FIELD_SHOWN ), esc_attr( (string) (int) $shown->ID ) );
		$out .= sprintf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::QUERY_TOKEN ), esc_attr( $token ) );
		$out .= sprintf( '<p class="wpcpm-application__send"><button type="submit" class="wpcpm-button">%s</button></p>', esc_html__( 'Confirm my registration', 'wpcredits-program-manager' ) );

		return $out . '</form></div>';
	}

	/**
	 * The school of a registration as the student picked it: the name kept beside it, or the name the index holds for
	 * it, or what is stored.
	 *
	 * @param array $fields The answers.
	 * @return string
	 */
	private static function institution_shown( array $fields ) {
		$kept = isset( $fields['institution_name'] ) && is_scalar( $fields['institution_name'] ) ? trim( (string) $fields['institution_name'] ) : '';

		if ( '' !== $kept ) {
			return $kept;
		}

		$value = isset( $fields['institution'] ) && is_scalar( $fields['institution'] ) ? trim( (string) $fields['institution'] ) : '';
		$names = '' !== $value && class_exists( 'WPCPM_Student_Airtable_Row' ) ? WPCPM_Student_Airtable_Row::institution_links() : array();

		return isset( $names[ $value ] ) && '' !== (string) $names[ $value ] ? (string) $names[ $value ] : $value;
	}

	/**
	 * Keep this one page out of every cache: it carries a nonce and a single-use dwell token, and a
	 * cached copy would hand one token to everybody.
	 */
	public static function no_cache() {
		$page_id = (int) get_option( self::OPT_PAGE );

		if ( ! $page_id || ! is_page( $page_id ) ) {
			return;
		}

		self::send_no_cache();
	}

	/**
	 * Keep the response that draws this form out of every cache: the headers that say so, and the
	 * constant every page cache reads. Sent from `no_cache()` on the form's own page and from every
	 * draw of the form, the block's and the shortcode's on any page (1.123.58), since a cached copy
	 * would hand one visitor another's token, answers or confirmation. `nocache_headers()` sends
	 * nothing once the headers have gone, so a draw late in a page costs nothing.
	 */
	private static function send_no_cache() {
		nocache_headers();

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- The name every page cache reads.
			define( 'DONOTCACHEPAGE', true );
		}
	}

	/*
	 * The questions
	 * --------------------------------------------------------------------
	 */

	/**
	 * The institutions the form offers: the ones the site holds from the institutions sync whose
	 * current stage is one of the stages the setting names, by Airtable record ID to name, trimmed, A to
	 * Z. A test institution (`WPCPM_Test_Institutions::is_test()`: its name starts with the word TEST in
	 * capitals, no letter or digit after it) is never offered to the public, whatever its stage.
	 *
	 * An Administrator is offered, in the same list, every test institution the institutions index
	 * holds, whatever its stage and whatever the setting says, its name followed by "(Test)": the first
	 * live test of the form uses the shared test institution. The submit checks a posted institution
	 * against this same list, so a test institution's record ID posted by anybody else is refused as an
	 * institution the form does not offer. The page is not cached for anybody, so an Administrator's
	 * list never reaches a visitor.
	 *
	 * @return array<string, string>
	 */
	public static function institutions() {
		return self::offered( current_user_can( WPCPM_Roles::CAP_MANAGE ) );
	}

	/**
	 * The institutions the form offers, with the test institutions of an Administrator's list or without
	 * them (`institutions()`).
	 *
	 * @param bool $with_tests Whether every test institution the index holds is added, marked.
	 * @return array<string, string>
	 */
	private static function offered( $with_tests ) {
		$stages = WPCPM_Settings::get_value( 'student_registration_stages', array( 'Confirmed' ) );

		// The rule itself is the index's, shared with the mentor application form since 1.123.67
		// (WordPress/WPCredits#302); this method keeps the setting that says which stages count here.
		return WPCPM_Institutions_Index::offered_to_forms( is_array( $stages ) ? $stages : array(), $with_tests );
	}

	/**
	 * At how many of the schools a visitor is offered a track is ticked under Tracks offered, from one read of
	 * their records. The track's page asks it for a track that only ticked schools' students can choose, so a
	 * test institution is not counted, whoever asks.
	 *
	 * @param string $status The track's Airtable status.
	 * @return int
	 */
	public static function ticked_at( $status ) {
		$count = 0;

		foreach ( WPCPM_Institution_Tracks::runnable_among( array_map( 'strval', array_keys( self::offered( false ) ) ) ) as $tracks ) {
			$count += isset( $tracks[ $status ] ) ? 1 : 0;
		}

		return $count;
	}

	/**
	 * The languages the form offers: the names of the copy of Airtable's Languages table, A to Z, each
	 * once. The name is what is stored; the row's link is found by it.
	 *
	 * @return string[]
	 */
	public static function languages() {
		return array_values( array_unique( array_map( 'strval', WPCPM_Student_Airtable_Row::languages() ) ) );
	}


	/**
	 * The line under the institution field, for a student whose institution is not on the list. Since
	 * 1.123.64 it leads to the student interest form while that form is open and on a published page
	 * (`WPCPM_Student_Interest_Form::hint_url()`), which a student can fill in for themselves.
	 * Otherwise it leads to the institution application on this site while that page is published,
	 * and says to get in touch with neither. Since 1.123.63 it no longer leads to a form kept on
	 * Airtable.
	 *
	 * @param string $application The institution application page's address, or '' with none published.
	 * @param string $interest    The student interest form's address, or '' while it is closed or on
	 *                            no published page.
	 * @return string The sentence, its link built here and its words translated.
	 */
	public static function institution_note( $application, $interest = '' ) {
		if ( '' !== (string) $interest ) {
			return sprintf(
				/* translators: 1: an opening link tag to the student interest form's page, 2: its closing tag. */
				__( 'Is your institution not on the list? Fill in the %1$sstudent interest form%2$s and we will get in touch with your institution.', 'wpcredits-program-manager' ),
				'<a href="' . esc_url( $interest ) . '">',
				'</a>'
			);
		}

		if ( '' === (string) $application ) {
			return __( 'Is your institution not on the list? Ask a faculty member or your administration office to contact us.', 'wpcredits-program-manager' );
		}

		return sprintf(
			/* translators: 1: an opening link tag to the institution application page, 2: its closing tag. */
			__( 'Is your institution not on the list? Ask a faculty member or your administration office to fill in the %1$sinstitution application%2$s.', 'wpcredits-program-manager' ),
			'<a href="' . esc_url( $application ) . '">',
			'</a>'
		);
	}
	/**
	 * The groups the questions are drawn in, each a fieldset under its heading, in the form's order,
	 * as the mentor, institution and sponsor applications and the student interest form draw theirs
	 * (1.123.66). The questions keep the order they had.
	 *
	 * @return array<string, string> Key => heading.
	 */
	public static function groups() {
		return array(
			'about'       => __( 'About you', 'wpcredits-program-manager' ),
			'institution' => __( 'Your institution', 'wpcredits-program-manager' ),
			'time'        => __( 'Dates and hours', 'wpcredits-program-manager' ),
			'languages'   => __( 'Languages and access', 'wpcredits-program-manager' ),
			'last'        => __( 'Before you send this', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * The questions, keyed by the site field each answer is kept under: the Airtable form's fourteen and the
	 * track question (#304), in its order and with its labels and help, as the design gives them (section 3).
	 *
	 * The two boxes to tick carry a heading (`label`) and the words beside the box (`box`): the
	 * compliance declaration's and the privacy policy's are the Airtable form's sentences, the policy's
	 * linked by its address.
	 *
	 * Each question names the group it is drawn in (`group`, a key of `groups()`), since 1.123.66.
	 *
	 * @return array<string, array> Key => spec: `label`, `type`, `required`, `group`, and per type
	 *                              `maxlength`, `auto`, `help`, `note`, `min`, `max`, `box`.
	 */
	public static function fields() {
		$policy = WPCPM_Form_Guard::policy_url();

		return array(
			'name'        => array(
				'group'    => 'about',
				'label'     => __( 'Full Name', 'wpcredits-program-manager' ),
				'type'      => 'text',
				'required'  => true,
				'maxlength' => 200,
				'auto'      => 'name',
			),
			'email'       => array(
				'group'    => 'about',
				'label'     => __( 'Email', 'wpcredits-program-manager' ),
				'type'      => 'email',
				'required'  => true,
				'maxlength' => 254,
				'auto'      => 'email',
			),
			'institution' => array(
				'group'    => 'institution',
				'label'    => __( 'Educational Institution', 'wpcredits-program-manager' ),
				'type'     => 'institution',
				'required' => true,
				'note'     => self::institution_note(
					class_exists( 'WPCPM_Institution_Application' ) ? WPCPM_Institution_Application::page_url() : '',
					class_exists( 'WPCPM_Student_Interest_Form' ) ? WPCPM_Student_Interest_Form::hint_url() : ''
				),
			),
			'study'       => array(
				'group'    => 'institution',
				'label'    => __( 'Department / Area of Study', 'wpcredits-program-manager' ),
				'type'     => 'study',
				'required' => true,
			),
			// Asked at every institution (1.123.162; #304 asked only where two or more were offered). The
			// requiredness is `clean_all()`'s, since a site that runs no track asks nothing, so the spec says no.
			'track'       => array(
				'group'    => 'institution',
				'label'    => __( 'Which track would you like to join?', 'wpcredits-program-manager' ),
				'type'     => 'track',
				'required' => false,
				'help'     => __( 'Your choice is a wish: an Administrator decides. Not sure yet is a fine answer.', 'wpcredits-program-manager' ),
			),
			'tutor'       => array(
				'group'    => 'institution',
				'label'     => __( 'Tutor Name: the professor or main contact person at your educational institution', 'wpcredits-program-manager' ),
				'type'      => 'text',
				// A whole row of the form (1.123.64): its label is two lines long in half of one, which
				// would set its box lower than the one beside it. The tutor's address follows it so.
				'wide'      => true,
				'required'  => false,
				'maxlength' => 120,
				'help'      => __( 'If your educational institution doesn\'t require you to indicate a tutor, you can skip this question.', 'wpcredits-program-manager' ),
			),
			'tutor_email' => array(
				'group'    => 'institution',
				'label'     => __( 'Your tutor\'s email address', 'wpcredits-program-manager' ),
				'type'      => 'email',
				'wide'      => true,
				'required'  => false,
				'maxlength' => 254,
			),
			'start'       => array(
				'group'    => 'time',
				'label'    => __( 'Preferred Start Date', 'wpcredits-program-manager' ),
				'type'     => 'date',
				'required' => true,
			),
			'end'         => array(
				'group'    => 'time',
				'label'    => __( 'Estimated End Date', 'wpcredits-program-manager' ),
				'type'     => 'date',
				'required' => true,
			),
			'hours'       => array(
				'group'    => 'time',
				'label'    => __( 'Total Expected Hours (Approximate)', 'wpcredits-program-manager' ),
				'type'     => 'number',
				'required' => true,
				'min'      => 1,
				'max'      => 2000,
				'help'     => __( 'Format: Decimal', 'wpcredits-program-manager' ),
			),
			'languages'   => array(
				'group'    => 'languages',
				'label'    => __( 'Languages You Speak', 'wpcredits-program-manager' ),
				'type'     => 'languages',
				'required' => true,
				'help'     => __( 'Select as many as you speak.', 'wpcredits-program-manager' ),
			),
			'preferred'   => array(
				'group'    => 'languages',
				'label'    => __( 'Preferred Language', 'wpcredits-program-manager' ),
				'type'     => 'preferred',
				'required' => true,
				'help'     => __( 'Select only one.', 'wpcredits-program-manager' ),
			),
			'access'      => array(
				'group'    => 'languages',
				'label'    => __( 'Do you have any accessibility needs we should be aware of?', 'wpcredits-program-manager' ),
				'type'     => 'textarea',
				'required' => false,
				'help'     => __( 'Optional. Leave blank if none.', 'wpcredits-program-manager' ),
			),
			'english'     => array(
				'group'    => 'last',
				'label'    => __( 'Compliance declaration', 'wpcredits-program-manager' ),
				'type'     => 'statement',
				'required' => true,
				'box'      => __( 'I understand that the course is conducted in English, requires written communication, and involves proactive, independent remote work.', 'wpcredits-program-manager' ),
			),
			'consent'     => array(
				'group'    => 'last',
				'label'    => __( 'Privacy Policy Compliance', 'wpcredits-program-manager' ),
				'type'     => 'consent',
				'required' => true,
				'box'      => sprintf(
					/* translators: %s: the WordPress.org privacy policy's address, as a link. */
					__( 'By clicking this checkbox, you understand that your information will be used in accordance with our Privacy Policy (%s).', 'wpcredits-program-manager' ),
					'<a href="' . esc_url( $policy ) . '">' . esc_html( $policy ) . '</a>'
				),
			),
		);
	}

	/**
	 * Clean one posted answer, or refuse it with a reason.
	 *
	 * An empty answer is accepted as empty and left for requiredness (`add_required()`), as the mentor
	 * form leaves it. The name and the tutor are cleaned as `WPCPM_Institution_Import::clean_row()`
	 * cleans an imported student's: a control character is refused on the raw cell, before the cleaner
	 * removes it, and so is a spreadsheet formula.
	 *
	 * @param string $key The question's key.
	 * @param mixed  $raw The posted value.
	 * @return array{ok:bool,value:mixed,problem:string}
	 */
	public static function clean( $key, $raw ) {
		$fields = self::fields();

		if ( ! isset( $fields[ $key ] ) ) {
			return self::refuse( 'unknown_field' );
		}

		$spec = $fields[ $key ];
		$type = $spec['type'];

		if ( in_array( $type, array( 'consent', 'statement' ), true ) ) {
			// A tick the strict way: "yes" is not one, and neither is an array.
			return self::accept( WPCPM_Form_Guard::consented( $raw ) );
		}

		if ( 'languages' === $type ) {
			return self::accept( self::picked( $raw, self::languages() ) );
		}

		// The posted key as it came: whether it is one the institution offers is `clean_all()`'s to
		// say, once the institution is known. A crafted array is no key.
		if ( 'track' === $type ) {
			return self::accept( is_scalar( $raw ) ? trim( (string) $raw ) : '' );
		}

		if ( in_array( $type, array( 'institution', 'preferred' ), true ) ) {
			$value = is_scalar( $raw ) ? trim( (string) $raw ) : '';

			if ( '' === $value ) {
				return self::accept( '' );
			}

			$offered = 'institution' === $type ? array_keys( self::institutions() ) : self::languages();

			return in_array( $value, array_map( 'strval', $offered ), true ) ? self::accept( $value ) : self::refuse( 'bad_choice' );
		}

		if ( 'study' === $type ) {
			return self::blank_for_null(
				WPCPM_Field_Value::clean(
					$raw,
					array(
						'type'    => 'select',
						'choices' => WPCPM_Institution_Student_Form::choices( 'field_of_study' ),
					)
				)
			);
		}

		if ( 'date' === $type ) {
			return self::blank_for_null( WPCPM_Field_Value::clean( $raw, array( 'type' => 'date' ) ) );
		}

		if ( 'email' === $type ) {
			return WPCPM_Field_Value::clean( $raw, array( 'type' => 'email' ) );
		}

		if ( 'number' === $type ) {
			return self::clean_hours( $raw, $spec );
		}

		if ( 'text' === $type ) {
			return self::clean_line( $raw, $spec, $key );
		}

		// The free text keeps what was typed or says why it cannot: the cleaner would take a run from
		// a "<" to a ">" out of it, as a tag, and a student writing about code would lose words.
		if ( WPCPM_Typed_Text::cleaner_loses( $raw, 'lines' ) ) {
			return self::refuse( 'markup' );
		}

		return WPCPM_Field_Value::clean(
			$raw,
			array(
				'type'     => 'textarea',
				'max_text' => self::MAX_TEXT,
			)
		);
	}

	/**
	 * A line of text the way the import cleans a student's name and tutor: the control characters
	 * refused on the raw cell, the cleaner's collapsing of white space applied, a spreadsheet formula
	 * refused, and the length held.
	 *
	 * @param mixed  $raw  The posted value.
	 * @param array  $spec The question's spec.
	 * @param string $key  The question's key.
	 * @return array{ok:bool,value:mixed,problem:string}
	 */
	private static function clean_line( $raw, array $spec, $key ) {
		if ( ! is_scalar( $raw ) ) {
			return self::refuse( 'not_scalar' );
		}

		$raw  = (string) $raw;
		$text = WPCPM_Institution_Import::text( $raw );

		if ( '' === $text ) {
			return self::accept( '' );
		}

		if ( WPCPM_Institution_Import::has_control( $raw ) ) {
			return self::refuse( 'control' );
		}

		if ( WPCPM_Institution_Import::is_formula( $text ) ) {
			return self::refuse( 'formula' );
		}

		$length = mb_strlen( $text );

		if ( 'name' === $key && ( $length < 2 || $length > (int) $spec['maxlength'] ) ) {
			return self::refuse( 'name_length' );
		}

		if ( 'name' !== $key && $length > (int) $spec['maxlength'] ) {
			return self::refuse( 'too_long' );
		}

		return self::accept( $text );
	}

	/**
	 * The hours: a decimal, a comma read as the point, held to one place and kept as the number it
	 * then reads, `2.5` or `150.6` or `3`.
	 *
	 * @param mixed $raw  The posted value.
	 * @param array $spec The question's spec.
	 * @return array{ok:bool,value:mixed,problem:string}
	 */
	private static function clean_hours( $raw, array $spec ) {
		if ( ! is_scalar( $raw ) ) {
			return self::refuse( 'not_scalar' );
		}

		$typed = str_replace( ',', '.', trim( (string) $raw ) );

		if ( '' === $typed ) {
			return self::accept( '' );
		}

		if ( ! is_numeric( $typed ) ) {
			return self::refuse( 'not_a_number' );
		}

		$hours = round( (float) $typed, 1 );

		if ( $hours < $spec['min'] ) {
			return self::refuse( 'below_min' );
		}

		if ( $hours > $spec['max'] ) {
			return self::refuse( 'above_max' );
		}

		return self::accept( rtrim( rtrim( number_format( $hours, 1, '.', '' ), '0' ), '.' ) );
	}

	/**
	 * The choices ticked, each once, in the list's own order; one the list does not offer is dropped
	 * rather than refusing the answer, since only a hand-made request can post one.
	 *
	 * @param mixed    $raw     The posted value: an array of choices, or one.
	 * @param string[] $choices The list.
	 * @return string[]
	 */
	private static function picked( $raw, array $choices ) {
		$posted = array();

		foreach ( (array) $raw as $one ) {
			if ( is_scalar( $one ) ) {
				$posted[] = trim( (string) $one );
			}
		}

		return array_values( array_intersect( $choices, $posted ) );
	}

	/**
	 * A cleaned value of `WPCPM_Field_Value` with its empty answer, which it gives as null, kept as
	 * an empty text.
	 *
	 * @param array $cleaned What the cleaner answered.
	 * @return array{ok:bool,value:mixed,problem:string}
	 */
	private static function blank_for_null( array $cleaned ) {
		return $cleaned['ok'] && null === $cleaned['value'] ? self::accept( '' ) : $cleaned;
	}

	/**
	 * A cleaned value.
	 *
	 * @param mixed $value The value.
	 * @return array{ok:bool,value:mixed,problem:string}
	 */
	private static function accept( $value ) {
		return array(
			'ok'      => true,
			'value'   => $value,
			'problem' => '',
		);
	}

	/**
	 * A refused value, and why.
	 *
	 * @param string $problem Short key, in `WPCPM_Field_Value`'s vocabulary or this form's own.
	 * @return array{ok:bool,value:mixed,problem:string}
	 */
	private static function refuse( $problem ) {
		return array(
			'ok'      => false,
			'value'   => null,
			'problem' => (string) $problem,
		);
	}

	/**
	 * Clean every answer the form asks, walked from `fields()` and never from the request, so a key
	 * nobody asked about cannot become a stored answer. Consent is never one of the values: a
	 * bounce keeps the student's own tick in the stash alone (`bounce()`, 1.123.58, trial T2), and
	 * nothing ticks a box the student did not tick.
	 *
	 * The institution's name is kept beside its ID (`institution_name`), as the row's receiving email
	 * names it. The track is checked after the institution is known (#304), against what a student there
	 * chooses from (`WPCPM_Institution_Tracks::choices()`; with no institution picked, every track that is
	 * for every school): one of them or Not sure yet is required and kept as `track` (the posted key)
	 * beside `track_name` (its words). The list is read again here, so a track unpublished since the page
	 * was drawn is refused at the question, and so is one the institution does not offer, which a student
	 * without a script can pick on the first page. Two problems belong to a pair of answers and are found
	 * once both are cleaned: an end date before the start date, and a preferred language the student did
	 * not tick among the ones they speak. Each leaves its answer in the box.
	 *
	 * A free text, a name or a tutor that is refused has no cleaned value to hand back, so what was
	 * typed comes back beside the values as `typed`, cut to the length of its box, for the form to draw
	 * in the box it was typed in and for nothing else. It is never one of the values, since a row filed
	 * as spam stores those.
	 *
	 * @param array $posted The posted answers, unslashed, keyed by question key.
	 * @return array{values:array,problems:array,typed:array}
	 */
	private static function clean_all( array $posted ) {
		$values      = array();
		$problems    = array();
		$typed       = array();
		$institution = self::institutions();

		foreach ( self::fields() as $key => $spec ) {
			// Asked below, once the institution is known.
			if ( 'track' === $spec['type'] ) {
				continue;
			}

			$raw   = isset( $posted[ $key ] ) ? $posted[ $key ] : '';
			$clean = self::clean( $key, $raw );

			if ( empty( $clean['ok'] ) ) {
				$problems[ $key ] = $clean['problem'];

				// An array only a crafted post sends, and text that is not valid UTF-8, are no typing
				// worth handing back.
				if ( self::hands_back_typing( $spec ) && is_scalar( $raw ) && mb_check_encoding( (string) $raw, 'UTF-8' ) ) {
					$kept = mb_substr( (string) $raw, 0, isset( $spec['maxlength'] ) ? (int) $spec['maxlength'] : self::MAX_TEXT );

					if ( '' !== $kept ) {
						$typed[ $key ] = $kept;
					}
				}

				continue;
			}

			$values[ $key ] = $clean['value'];

			if ( 'institution' === $key && '' !== $clean['value'] && isset( $institution[ $clean['value'] ] ) ) {
				// The name the index holds, not the list's text: a test institution's reads "(Test)" there.
				$row                        = WPCPM_Institutions_Index::row( $clean['value'] );
				$values['institution_name'] = null === $row ? $institution[ $clean['value'] ] : trim( (string) $row['name'] );
			}
		}

		unset( $values['consent'] );

		$chosen   = isset( $values['institution'] ) ? (string) $values['institution'] : '';
		$joinable = WPCPM_Institution_Tracks::joinable();

		if ( ! empty( $joinable ) ) {
			$asked = self::clean( 'track', isset( $posted['track'] ) ? $posted['track'] : '' )['value'];
			$text  = WPCPM_Institution_Tracks::answer_text( $chosen, $asked );

			if ( null !== $text ) {
				$values['track']      = $asked;
				$values['track_name'] = $text;
			} elseif ( '' === $asked ) {
				$problems['track'] = 'track_needed';
			} elseif ( ! isset( $joinable[ $asked ] ) ) {
				$problems['track'] = 'track_closed';
			} else {
				$problems['track'] = '' !== $chosen ? 'track_not_offered' : 'track_before_school';
			}
		}

		if ( ! isset( $problems['start'], $problems['end'] ) && ! empty( $values['start'] ) && ! empty( $values['end'] ) && (string) $values['end'] < (string) $values['start'] ) {
			$problems['end'] = 'end_before_start';
		}

		if ( ! isset( $problems['preferred'] ) && ! empty( $values['preferred'] ) && ! empty( $values['languages'] ) && ! in_array( $values['preferred'], (array) $values['languages'], true ) ) {
			$problems['preferred'] = 'preferred_not_spoken';
		}

		return array(
			'values'   => $values,
			'problems' => $problems,
			'typed'    => $typed,
		);
	}

	/**
	 * Whether a question's refused answer is handed back as it was typed: every one a person types
	 * into, the name, the tutor, the two addresses and the accessibility needs (1.123.58, FORM-11),
	 * so an address the browser takes and the form does not ("name@campus") comes back to be
	 * corrected.
	 *
	 * @param array $spec The question's spec.
	 * @return bool
	 */
	private static function hands_back_typing( array $spec ) {
		return in_array( $spec['type'], array( 'text', 'textarea', 'email' ), true );
	}

	/**
	 * Everything typed into the boxes a person types in, as posted: what the per-connection
	 * ceiling's refusal keeps beside the cleaned values (1.123.58), measured whole by
	 * `WPCPM_Form_Stash::fits()`, so a post too long to keep is not cut to fit and kept.
	 *
	 * @param array $posted The posted answers, unslashed.
	 * @return array Question key => what was typed.
	 */
	private static function typing( array $posted ) {
		$typed = array();

		foreach ( self::fields() as $key => $spec ) {
			if ( self::hands_back_typing( $spec ) && isset( $posted[ $key ] ) && is_string( $posted[ $key ] ) && '' !== $posted[ $key ] && mb_check_encoding( $posted[ $key ], 'UTF-8' ) ) {
				$typed[ $key ] = $posted[ $key ];
			}
		}

		return $typed;
	}

	/**
	 * Add the requiredness problems, once, after everything is cleaned: a required question left
	 * blank, and a required statement left unticked.
	 *
	 * @param array $values   Cleaned values.
	 * @param array $problems Problems so far.
	 * @return array
	 */
	private static function add_required( array $values, array $problems ) {
		foreach ( self::fields() as $key => $spec ) {
			if ( 'consent' === $spec['type'] || isset( $problems[ $key ] ) || empty( $spec['required'] ) ) {
				continue;
			}

			$value = isset( $values[ $key ] ) ? $values[ $key ] : null;

			if ( 'statement' === $spec['type'] ) {
				if ( true !== $value ) {
					$problems[ $key ] = 'unticked';
				}

				continue;
			}

			if ( self::is_blank( $value ) ) {
				$problems[ $key ] = 'required';
			}
		}

		return $problems;
	}

	/**
	 * Whether a cleaned value counts as no answer.
	 *
	 * @param mixed $value The value.
	 * @return bool
	 */
	private static function is_blank( $value ) {
		if ( null === $value || false === $value ) {
			return true;
		}

		if ( is_array( $value ) ) {
			return empty( $value );
		}

		return '' === trim( (string) $value );
	}

	/*
	 * Drawing the page
	 * --------------------------------------------------------------------
	 */

	/**
	 * Whether the program is taking student registrations on this site right now: a setting, because
	 * "on" means accepting writes from anybody on the internet.
	 *
	 * @return bool
	 */
	public static function is_open() {
		return (bool) WPCPM_Settings::get_value( 'student_registrations_enabled', false );
	}

	/**
	 * Why the form cannot be drawn, or '' when it can: the switch is off, Airtable is not connected (so
	 * no registration could be written), no institution is at a stage the setting offers, or the
	 * languages have not been read yet. Each is the site's state alone; none reads Airtable. Once the site
	 * keeps the record a registration is saved here, so the connection is not asked for.
	 *
	 * @return string
	 */
	private static function closed_reason() {
		if ( ! self::is_open() ) {
			return __( 'The student registration form is switched off. When the program is ready to take registrations, tick "Student registration is open" in Settings on the Administrator Dashboard, under Public forms.', 'wpcredits-program-manager' );
		}

		$site = class_exists( 'WPCPM_People' ) && WPCPM_People::on_site();

		if ( ! $site && ! WPCPM_Settings::is_connected() ) {
			return __( 'This form is not shown yet: Airtable is not connected, so no registration could be written. Connect it on the Connection tab of WPCredits Program > Settings.', 'wpcredits-program-manager' );
		}

		// The public's list: a test institution offered to an Administrator does not open the form.
		if ( empty( self::offered( false ) ) ) {
			// The run by the name it has on the Institutions screen in each state.
			return WPCPM_Institutions_Index::on_site()
				? __( 'This form is not shown yet: no institution the site holds is at a stage ticked under "Institutions a student can choose", in Settings on the Administrator Dashboard, under Public forms. New partners arrive with the Institutions check, every three hours.', 'wpcredits-program-manager' )
				: __( 'This form is not shown yet: no institution the site holds is at a stage ticked under "Institutions a student can choose", in Settings on the Administrator Dashboard, under Public forms. New partners arrive with the institutions sync, every three hours.', 'wpcredits-program-manager' );
		}

		if ( empty( self::languages() ) ) {
			if ( $site ) {
				return __( 'This form is not shown yet: the site\'s list of languages is empty. Tell the person who maintains the site.', 'wpcredits-program-manager' );
			}

			return __( 'This form is not shown yet: the languages have not been read from Airtable yet. They are read within the hour.', 'wpcredits-program-manager' );
		}

		return '';
	}

	/**
	 * Whether the reason of `closed_reason()` is one the Public forms card puts right: the switch, or the stages ticked
	 * there. Asked in the order that method asks.
	 *
	 * @return bool
	 */
	private static function closed_by_setting() {
		if ( ! self::is_open() ) {
			return true;
		}

		$kept = ( class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() ) || WPCPM_Settings::is_connected();

		return $kept && empty( self::offered( false ) );
	}

	/**
	 * Render the answer this request carries, the form, the thank-you, or nothing.
	 *
	 * The form is drawn for nobody while it cannot be (`closed_reason()`); every visitor reads the
	 * `closed` sentence in its place, once, and an Administrator is told why in one sentence more. Not
	 * where no form would be drawn anyway, after a sent registration. The editor's preview is a static
	 * summary, because a live one would mint a nonce and a single-use token on every keystroke.
	 *
	 * @param array $atts Shortcode or block attributes.
	 * @return string
	 */
	public static function render( $atts = array() ) {
		$atts = shortcode_atts(
			array(
				'title'  => '',
				'thanks' => '',
			),
			is_array( $atts ) ? $atts : array(),
			self::SHORTCODE
		);

		wp_enqueue_style( WPCPM_Mentor_Application_Form::STYLE );

		// A link that works opens its page in the form's place, open or closed: no form, no script, never cached.
		$link = defined( 'REST_REQUEST' ) && REST_REQUEST ? null : self::link_shown();

		if ( null !== $link ) {
			self::send_no_cache();

			return self::render_link_page( $link[0], $link[1], $link[2] );
		}

		wp_enqueue_script( 'wpcpm-forms' );

		$closed = self::closed_reason();

		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return '' !== $closed ? self::sentence( $closed ) : self::preview();
		}

		// The draw is the page's, wherever the block or the shortcode stands: never cached.
		self::send_no_cache();

		$stash   = self::read_stash();
		$outcome = isset( $stash['outcome'] ) ? (string) $stash['outcome'] : '';

		ob_start();

		$done = self::done_sentences();

		if ( 'sent' === $outcome ) {
			self::render_confirmation( (string) $atts['thanks'] );
		} elseif ( isset( $done[ $outcome ] ) ) {
			self::render_done( $done[ $outcome ], 'confirmed' === $outcome, 'check-email' === $outcome );
		} else {
			self::render_message( $outcome );
		}

		$draws = ! in_array( $outcome, array( 'sent', 'busy', 'busy-unkept', 'check-email', 'confirmed', 'link-busy' ), true );

		if ( '' !== $closed ) {
			if ( $draws && 'closed' !== $outcome ) {
				self::render_message( 'closed' );
			}

			if ( current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
				echo WPCPM_Form_Guard::closed_note( $closed, self::closed_by_setting() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in closed_note().
			}
		} elseif ( $draws ) {
			self::render_form(
				self::values_to_draw( $stash ),
				isset( $stash['problems'] ) && is_array( $stash['problems'] ) ? $stash['problems'] : array()
			);
		}

		$body = (string) ob_get_clean();

		if ( '' === $body ) {
			return '';
		}

		$title = '' !== $atts['title'] ? '<h2 class="wpcpm-application__title">' . esc_html( $atts['title'] ) . '</h2>' : '';

		// Once the form is sent the page's instructions for filling it in are put away (application.css).
		$sent = in_array( $outcome, array( 'sent', 'check-email', 'confirmed' ), true ) ? ' is-sent' : '';

		return '<div class="wpcpm-application' . $sent . '">' . $title . $body . '</div>';
	}

	/**
	 * The answers a redrawn form shows: the cleaned ones, and, for a name, a tutor or a free text that
	 * was refused and so has none, what was typed, which the draw escapes as it escapes every value.
	 *
	 * @param array $stash What the handler left behind.
	 * @return array Answers keyed by question key.
	 */
	private static function values_to_draw( array $stash ) {
		$values = isset( $stash['values'] ) && is_array( $stash['values'] ) ? $stash['values'] : array();
		$fields = self::fields();

		if ( isset( $stash['typed'] ) && is_array( $stash['typed'] ) ) {
			foreach ( $stash['typed'] as $key => $typed ) {
				if ( isset( $fields[ $key ] ) && self::hands_back_typing( $fields[ $key ] ) && ! isset( $values[ $key ] ) && is_string( $typed ) ) {
					$values[ $key ] = $typed;
				}
			}
		}

		return $values;
	}

	/**
	 * One sentence in the page's wrapper.
	 *
	 * @param string $text What to say.
	 * @return string
	 */
	private static function sentence( $text ) {
		return '<div class="wpcpm-application"><p class="wpcpm-application__notice">' . esc_html( $text ) . '</p></div>';
	}

	/**
	 * The editor's static preview: what the form asks, without asking it.
	 *
	 * @return string
	 */
	private static function preview() {
		$out  = '<div class="wpcpm-application wpcpm-application--preview">';
		$out .= '<p class="wpcpm-application__notice">' . esc_html__( 'The public student registration form is drawn here on the front end. This is a summary, not the form: the live form carries a single-use token that the editor would spend.', 'wpcredits-program-manager' ) . '</p>';
		$out .= '<ul class="wpcpm-application__groups">';

		foreach ( self::fields() as $spec ) {
			$out .= '<li>' . esc_html( $spec['label'] ) . '</li>';
		}

		return $out . '</ul></div>';
	}

	/**
	 * The thank-you: the owner's sentence when the block or the shortcode gives one (`thanks`), the
	 * plugin's otherwise. The same for every student, whatever became of the registration.
	 *
	 * @param string $thanks The owner's thank-you sentence, or '' for the plugin's.
	 */
	private static function render_confirmation( $thanks = '' ) {
		$thanks = trim( (string) $thanks );

		self::render_done( '' !== $thanks ? $thanks : __( 'Thank you. We have received your registration and will email you at the address you gave.', 'wpcredits-program-manager' ) );
	}

	/**
	 * The two sentences drawn where the thank-you is while an address is confirmed: what every sender reads once the
	 * form is sent, and what the link's page says once the address is confirmed. The first is one text for everybody:
	 * an address holding a link that works is sent no other, so it never says that an email was sent, and it never says
	 * whether an address has registered before.
	 *
	 * @return array<string, string> Outcome slug => sentence.
	 */
	private static function done_sentences() {
		return array(
			'check-email' => __( 'Check your email. A link to confirm your registration goes to the address you gave, and it works for three days.', 'wpcredits-program-manager' ),
			'confirmed'   => __( 'Your address is confirmed. Your registration is sent, and you will hear from us by email.', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * One sentence in the thank-you's place, in one heading, and the Team Matcher's line under it when its page is
	 * published. Once the address is confirmed the student has nothing left to do here, so a last line leads to the
	 * steps for joining Slack; before that the one next step is the email, and the line would only stand in its way.
	 * Whom to write to is said every time.
	 *
	 * @param string $sentence What to say.
	 * @param bool   $join     Whether to say how to join Slack.
	 * @param bool   $check    Whether to say what to do when no email comes.
	 */
	private static function render_done( $sentence, $join = false, $check = false ) {
		echo '<div class="wpcpm-application__done">';
		echo '<h3>' . esc_html( $sentence ) . '</h3>';

		if ( $check ) {
			echo '<p>' . esc_html__( 'Did you register in the last three days, and not use the link yet? Then no second email comes: the link in the first one still works.', 'wpcredits-program-manager' ) . '</p>';
			echo '<p>' . sprintf(
				/* translators: %s: the program's email address, as a link. */
				esc_html__( 'No email? Look in your spam folder. If nothing is there, write to %s.', 'wpcredits-program-manager' ),
				self::contact_link() // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in contact_link().
			) . '</p>';
		}

		// While you wait: the Team Matcher page, when it is published.
		$matcher = WPCPM_Start_Pages::matcher_url();

		if ( '' !== $matcher ) {
			echo '<p>' . sprintf(
				/* translators: %s: a link to the Team Matcher page, reading "Team Matcher". */
				esc_html__( 'While you wait, try the %s to find the contribution team that fits you.', 'wpcredits-program-manager' ),
				'<a href="' . esc_url( $matcher ) . '">' . esc_html__( 'Team Matcher', 'wpcredits-program-manager' ) . '</a>'
			) . '</p>';
		}

		if ( $join && class_exists( 'WPCPM_Help_Center_Content' ) ) {
			$slack = WPCPM_Help_Center_Content::join_slack();

			echo '<p>' . sprintf(
				/* translators: %s: a link to the steps for joining Slack, reading "how to join us on Slack". */
				esc_html__( 'To ask questions and meet the community, see %s. You need a free WordPress.org account first.', 'wpcredits-program-manager' ),
				'<a href="' . esc_url( $slack['url'] ) . '">' . esc_html__( 'how to join us on Slack', 'wpcredits-program-manager' ) . '</a>'
			) . '</p>';
		}

		if ( ! $check ) {
			echo '<p>' . sprintf(
				/* translators: %s: the program's email address, as a link. */
				esc_html__( 'If you have a question about your registration, write to %s.', 'wpcredits-program-manager' ),
				self::contact_link() // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in contact_link().
			) . '</p>';
		}

		echo '</div>';
	}

	/**
	 * The outcomes a redirect can carry, and what each says. One map, so every slug the handlers
	 * stash has a sentence. `sent` is the page's thank-you, drawn by `render_confirmation()`. A
	 * refused send says no sentence of its own since 1.123.58: the form opens with the summary of its
	 * problems (`WPCPM_Form_Errors::summary()`), the unticked privacy box among them, where `again`
	 * and `consent` each said one. The per-connection ceiling's three and `stash-gone` are every
	 * public form's (`WPCPM_Form_Stash::outcomes()`).
	 *
	 * @return array<string, array> Slug => `array( level, sentence )`.
	 */
	public static function outcomes() {
		return array_merge(
			WPCPM_Form_Stash::outcomes(),
			array(
				'stale'      => array( 'error', __( 'This form had been open for a long time, so it was not sent. Your answers are still here: please send it again.', 'wpcredits-program-manager' ) ),
				'expired'    => array( 'error', __( 'This form had been open for a while and could not be sent. Your answers are still here: please send it again.', 'wpcredits-program-manager' ) ),
				'lost'       => array( 'error', __( 'Something went wrong at our end and the registration was not saved. Try once more.', 'wpcredits-program-manager' ) ),
				'closed'     => array( 'info', __( 'Student registrations through this form are closed for now.', 'wpcredits-program-manager' ) ),
				// The link that confirms an address, read on this page: one that does not work draws the form under it.
				'link-ended' => array( 'error', __( 'This link does not work any more. Register again and use the new link within three days.', 'wpcredits-program-manager' ) ),
				'link-busy'  => array( 'info', __( 'This link could not be used at this moment. Open it again in a minute.', 'wpcredits-program-manager' ) ),
			)
		);
	}

	/**
	 * Draw the sentence for an outcome, if it has one.
	 *
	 * @param string $outcome Outcome slug.
	 */
	private static function render_message( $outcome ) {
		$outcomes = self::outcomes();

		if ( '' === $outcome || ! isset( $outcomes[ $outcome ] ) ) {
			return;
		}

		printf(
			'<p class="wpcpm-application__message is-%1$s" role="status">%2$s</p>',
			esc_attr( $outcomes[ $outcome ][0] ),
			esc_html( $outcomes[ $outcome ][1] )
		);
	}

	/**
	 * Draw the form.
	 *
	 * @param array $values   Cleaned values from a failed attempt, keyed by question key.
	 * @param array $problems Problem slugs from that attempt, keyed by question key.
	 */
	private static function render_form( array $values, array $problems ) {
		// The tracks the question offers, and the institutions whose students choose among others, for the
		// script to draw as an institution is picked (`assets/js/forms.js`): the lists the check reads. One
		// read of every offered institution's record, not one for each.
		$joinable = WPCPM_Institution_Tracks::joinable();
		$rest     = WPCPM_Institution_Tracks::choices( '' );
		$own      = WPCPM_Institution_Tracks::own_lists( array_map( 'strval', array_keys( self::institutions() ) ) );

		printf(
			'<form class="wpcpm-application__form" method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s" data-wpcpm-status="%3$s"%4$s>',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Sending...', 'wpcredits-program-manager' ),
			esc_attr__( 'Sending your registration.', 'wpcredits-program-manager' ),
			empty( $own ) ? '' : ' data-wpcpm-tracks="' . esc_attr( self::tracks_json( $joinable, $rest, $own ) ) . '"'
		);

		// The summary of a refused send, the form's first child: a heading counting the problems and
		// a link to each field, which assets/js/forms.js moves the focus to (1.123.58, FORM-02).
		echo self::summary( $problems ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WPCPM_Form_Errors::summary() escapes every value it prints.

		printf( '<input type="hidden" name="action" value="%s" />', esc_attr( self::ACTION_SUBMIT ) );
		// Written out rather than printed by `wp_nonce_field()`: the dwell token is signed with it.
		printf( '<input type="hidden" name="_wpnonce" value="%s" />', esc_attr( wp_create_nonce( self::ACTION_SUBMIT ) ) );
		printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::TOKEN_FIELD ), esc_attr( WPCPM_Form_Guard::token( self::DWELL_SCOPE, self::ACTION_SUBMIT ) ) );

		WPCPM_Form_Guard::render_honeypot( self::HONEYPOT );

		// A fieldset for each group, and inside it a box that sets the short answers two to a row
		// where there is room (application.css, 1.123.64), as the other forms of the site are drawn
		// (1.123.66). A question that names no group, or one that is not a group, joins the last.
		$fields = self::fields();
		$groups = self::groups();
		$last   = (string) array_key_last( $groups );

		foreach ( $groups as $group => $heading ) {
			printf( '<fieldset class="wpcpm-application__group"><legend>%s</legend><div class="wpcpm-application__columns">', esc_html( $heading ) );

			foreach ( $fields as $key => $spec ) {
				$in = isset( $spec['group'], $groups[ $spec['group'] ] ) ? (string) $spec['group'] : $last;

				if ( $in === $group && 'track' === $spec['type'] ) {
					// A site that runs no track has nothing to ask.
					if ( ! empty( $joinable ) ) {
						$chosen = isset( $values['institution'] ) && is_scalar( $values['institution'] ) ? (string) $values['institution'] : '';

						self::render_track( $spec, $values, isset( $problems[ $key ] ) ? (string) $problems[ $key ] : '', isset( $own[ $chosen ] ) ? $own[ $chosen ] : $rest );
					}
				} elseif ( $in === $group ) {
					self::render_field( $key, $spec, isset( $values[ $key ] ) ? $values[ $key ] : null, isset( $problems[ $key ] ) ? (string) $problems[ $key ] : '' );
				}
			}

			echo '</div></fieldset>';
		}

		printf(
			'<p class="wpcpm-application__send"><button type="submit" class="wpcpm-button">%s</button><span class="wpcpm-application__busy" data-wpcpm-busy-status role="status"></span></p>',
			esc_html__( 'Send this registration', 'wpcredits-program-manager' )
		);

		echo '</form>';
	}

	/**
	 * What the script draws the track question from: every track once, by status and name, and the
	 * statuses alone for each institution with a list of its own, so that no track's name is on the page
	 * once for each institution. A track for ticked schools only that none of them has ticked is left out.
	 *
	 * @param array                                $joinable `WPCPM_Institution_Tracks::joinable()`.
	 * @param array                                $rest     What an institution without a list of its own offers.
	 * @param array<string, array<string, string>> $own      `WPCPM_Institution_Tracks::own_lists()`.
	 * @return string JSON: `all`, a list of `[status, name]`, `only`, the statuses among them that are not in
	 *                `$rest`, and `own`, record ID to a list of statuses.
	 */
	private static function tracks_json( array $joinable, array $rest, array $own ) {
		$all      = array();
		$statuses = array();
		$shown    = $rest;

		foreach ( $own as $record_id => $tracks ) {
			$statuses[ $record_id ] = array_map( 'strval', array_keys( $tracks ) );
			$shown                 += $tracks;
		}

		foreach ( array_intersect_key( $joinable, $shown ) as $status => $name ) {
			$all[] = array( (string) $status, (string) $name );
		}

		return (string) wp_json_encode(
			array(
				'all'  => $all,
				'only' => array_map( 'strval', array_keys( array_diff_key( array_intersect_key( $joinable, $shown ), $rest ) ) ),
				'own'  => $statuses,
			)
		);
	}

	/**
	 * The track question: a group of radios under its legend, the tracks to choose from and Not sure yet.
	 *
	 * Always open, so that a student without a script answers it on the first page: with no institution
	 * picked it offers every track that is for every school, and the check after the send says when the
	 * institution does not offer the one picked. A form drawn again offers what that institution's
	 * students choose from, the posted track checked. The script redraws the radios as an institution
	 * with a list of its own is picked or left (`forms.js`); the wrapper names the institution's select by
	 * its `name`, which the script follows.
	 *
	 * @param array                 $spec    The question's spec.
	 * @param array                 $values  The answers of a failed attempt, keyed by question key.
	 * @param string                $problem The problem slug from that attempt, or ''.
	 * @param array<string, string> $choices The tracks to choose from, status => name.
	 */
	private static function render_track( array $spec, array $values, $problem, array $choices ) {
		$id     = self::field_id( 'track' );
		$name   = self::FIELD_ANSWERS . '[track]';
		$picked = isset( $values['track'] ) && is_scalar( $values['track'] ) ? (string) $values['track'] : '';
		$says   = array( $id . '-help' );

		if ( '' !== $problem ) {
			$says[] = $id . '-problem';
		}

		$choices[ WPCPM_Institution_Tracks::NOT_SURE ] = __( 'Not sure yet', 'wpcredits-program-manager' );

		printf(
			'<fieldset class="wpcpm-field wpcpm-field--track%1$s" id="%2$s" data-wpcpm-tracks-for="%3$s" data-wpcpm-tracks-not-sure="%4$s" data-wpcpm-tracks-name="%5$s" aria-describedby="%6$s">',
			'' !== $problem ? ' has-problem' : '',
			esc_attr( $id ),
			esc_attr( self::FIELD_ANSWERS . '[institution]' ),
			esc_attr__( 'Not sure yet', 'wpcredits-program-manager' ),
			esc_attr( $name ),
			esc_attr( implode( ' ', $says ) )
		);
		printf(
			'<legend>%1$s <span class="wpcpm-field__required">%2$s</span></legend>',
			esc_html( $spec['label'] ),
			esc_html__( 'Required', 'wpcredits-program-manager' )
		);
		echo '<span class="wpcpm-field__choices" data-wpcpm-tracks-choices>';

		foreach ( $choices as $status => $label ) {
			printf(
				'<label class="wpcpm-field__check"><input type="radio" name="%1$s" value="%2$s"%3$s required="required" /> <span>%4$s</span></label>',
				esc_attr( $name ),
				esc_attr( (string) $status ),
				checked( $picked === (string) $status, true, false ),
				esc_html( $label )
			);
		}

		echo '</span>';
		printf( '<span class="wpcpm-field__hint" id="%1$s-help">%2$s</span>', esc_attr( $id ), esc_html( $spec['help'] ) );

		if ( '' !== $problem ) {
			printf( '<span class="wpcpm-field__problem" id="%1$s-problem">%2$s</span>', esc_attr( $id ), esc_html( self::problem_text( $problem ) ) );
		}

		echo '</fieldset>';
	}

	/**
	 * The summary a refused send opens with: each problem linked to its question by the question's
	 * label, in the form's order, or '' when nothing was refused.
	 *
	 * @param array $problems Problem slugs, keyed by question key.
	 * @return string
	 */
	private static function summary( array $problems ) {
		$fields    = array();
		$sentences = array();

		foreach ( self::fields() as $key => $spec ) {
			$fields[ $key ] = array(
				'id'    => self::field_id( $key ),
				'label' => (string) $spec['label'],
			);

			if ( isset( $problems[ $key ] ) ) {
				$sentences[ $key ] = self::problem_text( (string) $problems[ $key ] );
			}
		}

		return WPCPM_Form_Errors::summary( $sentences, $fields );
	}

	/**
	 * The id a question's control is drawn with, which its problem's id and the summary's link are
	 * made from.
	 *
	 * @param string $key The question's key.
	 * @return string
	 */
	private static function field_id( $key ) {
		return 'wpcpm-student-registration-' . $key;
	}

	/**
	 * One question.
	 *
	 * @param string $key     The question's key.
	 * @param array  $spec    Its spec.
	 * @param mixed  $value   Its value from a failed attempt, or null.
	 * @param string $problem The problem slug from that attempt, or ''.
	 */
	private static function render_field( $key, array $spec, $value, $problem ) {
		$id       = self::field_id( $key );
		$name     = self::FIELD_ANSWERS . '[' . $key . ']';
		$type     = $spec['type'];
		$mark     = ! empty( $spec['required'] ) ? esc_html__( 'Required', 'wpcredits-program-manager' ) : '';
		$says     = array();
		$combo    = in_array( $type, array( 'institution', 'preferred' ), true );
		$multiple = 'languages' === $type;

		if ( ! empty( $spec['help'] ) ) {
			$says[] = $id . '-help';
		}

		if ( ! empty( $spec['note'] ) ) {
			$says[] = $id . '-note';
		}

		if ( '' !== $problem ) {
			$says[] = $id . '-problem';
		}

		// A required attribute only where one control is the whole answer: a list of boxes has none
		// that means "at least one", and a combo's list is hidden behind its field once the script runs,
		// where a browser would refuse the form for a control nobody can see.
		$required    = ! empty( $spec['required'] ) && ! $multiple && ! $combo ? ' required="required"' : '';
		$required_at = '' !== $mark ? ' <span class="wpcpm-field__required">' . $mark . '</span>' : '';
		$invalid     = '' !== $problem ? ' aria-invalid="true"' : '';
		$describedby = empty( $says ) ? '' : ' aria-describedby="' . esc_attr( implode( ' ', $says ) ) . '"';
		$wrapper     = $multiple || $combo ? 'div' : 'p';

		printf( '<%1$s class="wpcpm-field wpcpm-field--%2$s%3$s%4$s">', esc_attr( $wrapper ), esc_attr( $type ), ! empty( $spec['wide'] ) ? ' wpcpm-field--wide' : '', '' !== $problem ? ' has-problem' : '' );

		if ( in_array( $type, array( 'consent', 'statement' ), true ) ) {
			// The heading, then the box with its words: the policy's link is the only markup those
			// words may carry.
			printf( '<span class="wpcpm-field__label" id="%1$s-label">%2$s%3$s</span>', esc_attr( $id ), esc_html( $spec['label'] ), $required_at ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from a literal and esc_html__() above.
			printf(
				'<span class="wpcpm-field__consent"><input type="checkbox" id="%1$s" name="%2$s" value="1"%3$s%4$s%5$s /><label for="%1$s">%6$s</label></span>',
				esc_attr( $id ),
				esc_attr( $name ),
				checked( true === $value, true, false ),
				$required, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A literal above.
				$invalid . $describedby, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A literal and the escaped id above.
				wp_kses(
					(string) $spec['box'],
					array(
						'a' => array(
							'href' => array(),
						),
					)
				)
			);
		} elseif ( $multiple ) {
			printf( '<span class="wpcpm-field__label" id="%1$s-label">%2$s%3$s</span>', esc_attr( $id ), esc_html( $spec['label'] ), $required_at ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from a literal and esc_html__() above.

			$picked = array_map( 'strval', (array) $value );

			// The group carries the question's id, so the summary's link to it lands on its boxes.
			printf( '<span class="wpcpm-field__choices" id="%1$s" role="group" aria-labelledby="%1$s-label"%2$s>', esc_attr( $id ), $describedby ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from the escaped id above.

			foreach ( self::languages() as $choice ) {
				printf(
					'<label class="wpcpm-field__check"><input type="checkbox" name="%1$s" value="%2$s"%3$s /> <span>%4$s</span></label>',
					esc_attr( $name . '[]' ),
					esc_attr( $choice ),
					checked( in_array( $choice, $picked, true ), true, false ),
					esc_html( $choice )
				);
			}

			echo '</span>';
		} elseif ( $combo ) {
			$institution = 'institution' === $type;
			$options     = $institution ? self::institutions() : array_combine( self::languages(), self::languages() );

			WPCPM_Dashboards::render_combo(
				array(
					'id'          => $id,
					'name'        => $name,
					'options'     => array( '' => $institution ? __( 'Choose your institution', 'wpcredits-program-manager' ) : __( 'Choose a language', 'wpcredits-program-manager' ) ) + $options,
					'current'     => is_scalar( $value ) ? (string) $value : '',
					'label'       => $spec['label'],
					'mark'        => $mark,
					'describedby' => implode( ' ', $says ),
					// A refused post marks the field a person types into, and the select behind it.
					'invalid'     => '' !== $problem,
					'find'        => $institution ? __( 'Type to find your institution', 'wpcredits-program-manager' ) : __( 'Type to find your language', 'wpcredits-program-manager' ),
					'none'        => $institution ? __( 'No institution has that name.', 'wpcredits-program-manager' ) : __( 'No language has that name.', 'wpcredits-program-manager' ),
					'count'       => $institution
						/* translators: %s: how many institutions the list shows, as a number. */
						? __( 'Institutions in the list: %s', 'wpcredits-program-manager' )
						/* translators: %s: how many languages the list shows, as a number. */
						: __( 'Languages in the list: %s', 'wpcredits-program-manager' ),
				)
			);
		} else {
			printf( '<label for="%1$s">%2$s%3$s</label>', esc_attr( $id ), esc_html( $spec['label'] ), $required_at ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from a literal and esc_html__() above.

			if ( 'textarea' === $type ) {
				printf(
					'<textarea id="%1$s" name="%2$s" rows="4" maxlength="%3$d"%4$s%5$s>%6$s</textarea>',
					esc_attr( $id ),
					esc_attr( $name ),
					(int) self::MAX_TEXT,
					$invalid, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A literal above.
					$describedby, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from the escaped id above.
					esc_textarea( is_scalar( $value ) ? (string) $value : '' )
				);
			} elseif ( 'study' === $type ) {
				printf( '<select id="%1$s" name="%2$s"%3$s%4$s%5$s>', esc_attr( $id ), esc_attr( $name ), $required, $invalid, $describedby ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Literals and the escaped id above.
				printf( '<option value="">%s</option>', esc_html__( 'Choose an area of study', 'wpcredits-program-manager' ) );

				foreach ( WPCPM_Institution_Student_Form::choices( 'field_of_study' ) as $choice ) {
					printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $choice ), selected( is_scalar( $value ) ? (string) $value : '', $choice, false ), esc_html( $choice ) );
				}

				echo '</select>';
			} elseif ( 'date' === $type ) {
				// The browser's own date field, which shows the date in the reader's own format and
				// posts it as YYYY-MM-DD.
				printf(
					'<input type="date" id="%1$s" name="%2$s" value="%3$s"%4$s%5$s%6$s />',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( is_scalar( $value ) ? (string) $value : '' ),
					$required, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A literal above.
					$invalid, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A literal above.
					$describedby // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from the escaped id above.
				);
			} elseif ( 'number' === $type ) {
				printf(
					'<input type="number" id="%1$s" name="%2$s" value="%3$s" min="%4$d" max="%5$d" step="0.1" inputmode="decimal"%6$s%7$s%8$s />',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( is_scalar( $value ) ? (string) $value : '' ),
					(int) $spec['min'],
					(int) $spec['max'],
					$required, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A literal above.
					$invalid, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A literal above.
					$describedby // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from the escaped id above.
				);
			} else {
				printf(
					'<input type="%1$s" id="%2$s" name="%3$s" value="%4$s" maxlength="%5$d"%6$s%7$s%8$s />',
					'email' === $type ? 'email' : 'text',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( is_scalar( $value ) ? (string) $value : '' ),
					(int) $spec['maxlength'],
					isset( $spec['auto'] ) ? ' autocomplete="' . esc_attr( $spec['auto'] ) . '"' : '',
					$required, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A literal above.
					$invalid . $describedby // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Literals and the escaped id above.
				);
			}
		}

		if ( ! empty( $spec['note'] ) ) {
			printf(
				'<span class="wpcpm-field__hint" id="%1$s-note">%2$s</span>',
				esc_attr( $id ),
				wp_kses(
					(string) $spec['note'],
					array(
						'a' => array(
							'href' => array(),
						),
					)
				)
			);
		}

		if ( ! empty( $spec['help'] ) ) {
			printf( '<span class="wpcpm-field__hint" id="%1$s-help">%2$s</span>', esc_attr( $id ), esc_html( $spec['help'] ) );
		}

		if ( '' !== $problem ) {
			printf( '<span class="wpcpm-field__problem" id="%1$s-problem">%2$s</span>', esc_attr( $id ), esc_html( self::problem_text( $problem ) ) );
		}

		printf( '</%s>', esc_attr( $wrapper ) );
	}

	/**
	 * What to say about one refused answer.
	 *
	 * @param string $problem Problem slug.
	 * @return string
	 */
	private static function problem_text( $problem ) {
		// The free text is refused for anything the cleaner would take out of it, a "<" that opens a
		// tag and a "%" followed by two hexadecimal digits alike, and the plugin's one sentence for
		// that names both and says how to type them (`WPCPM_Typed_Text::loss_message()`).
		if ( 'markup' === $problem ) {
			$fields = self::fields();

			return WPCPM_Typed_Text::loss_message( $fields['access']['label'], 'send' );
		}

		$said = array(
			'required'             => __( 'Fill this in.', 'wpcredits-program-manager' ),
			'formula'              => __( 'This cannot start with an equals sign, a plus sign, a hyphen or an at sign.', 'wpcredits-program-manager' ),
			'control'              => __( 'This cannot hold a tab, a line break or a "|".', 'wpcredits-program-manager' ),
			'name_length'          => __( 'Give your full name, from 2 to 200 characters.', 'wpcredits-program-manager' ),
			'too_long'             => __( 'Keep this to 120 characters.', 'wpcredits-program-manager' ),
			'bad_email'            => __( 'That does not look like an email address.', 'wpcredits-program-manager' ),
			'bad_choice'           => __( 'Choose one of the options offered.', 'wpcredits-program-manager' ),
			'bad_date'             => __( 'Give a date.', 'wpcredits-program-manager' ),
			'end_before_start'     => __( 'The end date has to be on or after the start date.', 'wpcredits-program-manager' ),
			'not_a_number'         => __( 'Give a number of hours.', 'wpcredits-program-manager' ),
			'below_min'            => __( 'Give at least one hour.', 'wpcredits-program-manager' ),
			'above_max'            => __( 'Give at most 2,000 hours.', 'wpcredits-program-manager' ),
			'preferred_not_spoken' => __( 'Your preferred language has to be one of the languages you ticked above.', 'wpcredits-program-manager' ),
			'unticked'             => __( 'The program can only take students who can say this, so please tick it.', 'wpcredits-program-manager' ),
			'consent'              => __( 'Tick this box to send the form.', 'wpcredits-program-manager' ),
			'track_needed'         => __( 'Choose a track, or Not sure yet.', 'wpcredits-program-manager' ),
			'track_not_offered'    => __( 'Your institution does not offer that track. Choose one of the tracks listed, or Not sure yet.', 'wpcredits-program-manager' ),
			'track_before_school'  => __( 'Pick your institution first, then choose a track, or Not sure yet.', 'wpcredits-program-manager' ),
			'track_closed'         => __( 'New students cannot join that track now. Choose one of the tracks listed, or Not sure yet.', 'wpcredits-program-manager' ),
		);

		return isset( $said[ $problem ] ) ? $said[ $problem ] : __( 'That answer could not be read. Write it again.', 'wpcredits-program-manager' );
	}

	/*
	 * The submit path
	 * --------------------------------------------------------------------
	 */

	/**
	 * Take one submission, in the mentor form's order of checks, each numbered below.
	 *
	 * `wp_verify_nonce()` and never `check_admin_referer()`: an expired nonce is one more failure the
	 * form comes back from with the answers in it, not a 403 screen.
	 */
	public static function handle_submit() {
		$nonce  = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		$posted = array();

		if ( isset( $_POST[ self::FIELD_ANSWERS ] ) && is_array( $_POST[ self::FIELD_ANSWERS ] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The nonce is verified two steps down, after the ceiling that must count a wrong one; every value is cleaned by its type in `clean()`.
			$posted = wp_unslash( $_POST[ self::FIELD_ANSWERS ] );
		}

		// The consent tick, which every bounce that draws the form again keeps (`bounce()`).
		self::$ticked = self::ticked( $posted );

		self::$dwell = '';

		// 1. The per-actor ceiling, before anything writes: the one layer that counts a sender with
		// no account. Its refusal keeps the answers only for a post whose nonce holds, and only when
		// they fit: a flood with no nonce, or with a body of any size, stays as cheap as the ceiling
		// makes it, and writes nothing (1.123.58, FORM-01).
		if ( ! WPCPM_Form_Guard::claim_actor( WPCPM_Form_Guard::actor_key( self::ACTOR_PREFIX ), self::PER_HOUR ) ) {
			if ( ! wp_verify_nonce( $nonce, self::ACTION_SUBMIT ) ) {
				self::bounce( 'busy' );
			}

			$kept = array(
				'values' => self::clean_all( $posted )['values'],
				'typed'  => self::typing( $posted ),
			);

			if ( ! WPCPM_Form_Stash::fits( $kept ) ) {
				self::bounce( 'busy-unkept' );
			}

			self::bounce( 'busy-kept', $kept );
		}

		// 2. The nonce.
		if ( ! wp_verify_nonce( $nonce, self::ACTION_SUBMIT ) ) {
			$cleaned = self::clean_all( $posted );

			self::bounce(
				'expired',
				array(
					'values' => $cleaned['values'],
					'typed'  => $cleaned['typed'],
				)
			);
		}

		// 3. The switch and what the form needs to be drawn, none of which a form this site drew can
		// post past.
		if ( '' !== self::closed_reason() ) {
			self::bounce( 'closed' );
		}

		$signals = array();
		$spam    = false;

		// 4. The honeypot: stored as spam, and the sender sees the ordinary thank-you.
		if ( WPCPM_Form_Guard::honeypot_filled( self::HONEYPOT ) ) {
			$spam      = true;
			$signals[] = 'honeypot';
		}

		// 5. The dwell token: stale bounces, fast is marked, used waits for the first press's
		// registration, and anything else that is not ok is spam.
		$token = WPCPM_Request::posted_text( self::TOKEN_FIELD );
		$dwell = WPCPM_Form_Guard::check_token( self::DWELL_SCOPE, $token );

		if ( WPCPM_Form_Guard::TOKEN_STALE === $dwell ) {
			$cleaned = self::clean_all( $posted );

			self::bounce(
				'stale',
				array(
					'values' => $cleaned['values'],
					'typed'  => $cleaned['typed'],
				)
			);
		}

		if ( WPCPM_Form_Guard::TOKEN_USED === $dwell ) {
			self::answer_second_press( WPCPM_Form_Guard::token_key( self::DWELL_SCOPE, $token ), $posted );
		}

		if ( WPCPM_Form_Guard::TOKEN_OK === $dwell || WPCPM_Form_Guard::TOKEN_FAST === $dwell ) {
			// This press claimed the token: from here every bounce forgets its record, and the
			// registration replaces it.
			self::$dwell = WPCPM_Form_Guard::token_key( self::DWELL_SCOPE, $token );
		}

		if ( WPCPM_Form_Guard::TOKEN_FAST === $dwell ) {
			$signals[] = 'dwell-fast';
		} elseif ( WPCPM_Form_Guard::TOKEN_OK !== $dwell ) {
			$spam      = true;
			$signals[] = 'dwell';
		}

		// 6. The answers, walked from the questions and never from the request.
		$cleaned  = self::clean_all( $posted );
		$values   = $cleaned['values'];
		$problems = $cleaned['problems'];

		// 7. Requiredness, once, after cleaning, skipped for a registration headed for the spam pile:
		// telling a bot which answer it missed is free tuition. A spam registration is stored with
		// what cleaned.
		$problems = $spam ? array() : self::add_required( $values, $problems );

		// 8. Consent, a precondition, in the same pass as the answers since 1.123.58 (FORM-12): one
		// bounce marks the box with the other answers. Nothing is stored without it, not even as spam.
		$agreed = self::clean( 'consent', isset( $posted['consent'] ) ? $posted['consent'] : '' );

		if ( true !== $agreed['value'] ) {
			$problems['consent'] = 'consent';
		}

		if ( ! empty( $problems ) ) {
			self::bounce(
				'again',
				array(
					'values'   => $values,
					'problems' => $problems,
					// What every refused answer was typed as, for its box: in the stash alone, since
					// `$values` is what a registration stores.
					'typed'    => $cleaned['typed'],
				)
			);
		}

		// 9. The two site-wide limits degrade rather than refusing, so a busy day loses no student: the
		// registration is kept, marked and thanked. Past the day's 200, which spam does not count
		// toward, it is held for an Administrator, who writes it with Write it now; past the day's 40,
		// the hourly run writes it.
		$held = ! $spam && ! WPCPM_Form_Guard::claim_site( self::SITE_HOLD_KEY, self::HOLD_PER_DAY );

		if ( $held ) {
			$signals[] = WPCPM_Student_Registration_Process::SIGNAL_HELD;
		}

		$over = ! WPCPM_Form_Guard::claim_site( self::SITE_KEY, WPCPM_Form_Guard::PER_DAY );

		if ( $over ) {
			$signals[] = WPCPM_Student_Registration_Process::SIGNAL_SITE_CEILING;
		}

		// 10. Storage. The privacy tick is the consent's evidence and no answer. While an address is confirmed
		// (the site keeps the students' record, or the record is frozen for the move, as this request reads each), a
		// registration that is not spam is stored unconfirmed: nobody's, until its address follows the link it is sent.
		$fields      = self::fields();
		$unconfirmed = ! $spam && WPCPM_Student_Registration_Process::confirms();
		$state       = $spam ? WPCPM_Student_Registration::STATE_SPAM : ( $unconfirmed ? WPCPM_Student_Registration::STATE_UNCONFIRMED : WPCPM_Student_Registration::STATE_WAITING );
		$post_id     = WPCPM_Student_Registration::store( $values, $state, $signals, WPCPM_Form_Guard::consent_evidence( wp_strip_all_tags( (string) $fields['consent']['box'] ) ) );

		if ( ! $post_id ) {
			self::bounce( 'lost', array( 'values' => $values ) );
		}

		// The token's record is the registration now, for a second press of it to answer with.
		WPCPM_Form_Guard::landed( self::$dwell, (int) $post_id );

		self::$dwell = '';

		// 11. The page answers first: the process is hung on `shutdown`, which core runs as the request
		// exits after the redirect, so the answer never waits for Airtable and takes the same time for
		// every address. No lock is held here: the process takes the address's own, and only a real
		// concurrent one comes back busy, to be settled by the hourly run. Not for spam, which goes
		// nowhere, nor past either limit, which waits. An unconfirmed registration is sent its link the same way,
		// past either limit too: the link writes nothing of the record, and the site's mail ceiling bounds it.
		if ( ! $spam && ( $unconfirmed || ( ! $over && ! $held ) ) ) {
			add_action(
				'shutdown',
				static function () use ( $post_id ) {
					self::process_after_answer( $post_id );
				}
			);
		}

		self::bounce( self::sent_outcome() );
	}

	/**
	 * What every sender of a stored registration is told, spam included and whatever the address holds: the thank-you,
	 * or, while an address is confirmed, the sentence that says to look for the link (`check-email`).
	 *
	 * @return string The outcome's slug.
	 */
	private static function sent_outcome() {
		return WPCPM_Student_Registration_Process::confirms() ? 'check-email' : 'sent';
	}

	/**
	 * Settle the registration a submission stored, once its answer has gone: hung on `shutdown` by
	 * `handle_submit()` (design, section 4, "The page answers first").
	 *
	 * Where the server can let the answer go before the work after it (PHP-FPM's
	 * `fastcgi_finish_request()`), the student's browser is let go first and the process runs after.
	 * Where it cannot, nothing runs here and the registration waits for the hourly job, so the time an
	 * answer takes never depends on the address.
	 *
	 * @param int $post_id The registration.
	 */
	public static function process_after_answer( $post_id ) {
		$finish = self::finisher();

		if ( false === $finish ) {
			return;
		}

		// The browser may close its end once it has the answer: the work goes on all the same.
		ignore_user_abort( true );
		call_user_func( $finish );

		// An unconfirmed registration is sent the link that confirms its address; nothing else is done with it.
		$post = WPCPM_Student_Registration::registration( (int) $post_id );

		if ( null !== $post && WPCPM_Student_Registration::STATE_UNCONFIRMED === WPCPM_Student_Registration::state_of( $post ) ) {
			WPCPM_Student_Registration_Process::send_confirmation( (int) $post_id );

			return;
		}

		WPCPM_Student_Registration_Process::process( (int) $post_id );
	}

	/**
	 * What lets the answer go before the work after it, or false where nothing can.
	 *
	 * @return callable|false
	 */
	private static function finisher() {
		if ( null === self::$finisher ) {
			return function_exists( 'fastcgi_finish_request' ) ? 'fastcgi_finish_request' : false;
		}

		return is_callable( self::$finisher ) ? self::$finisher : false;
	}

	/*
	 * The stash
	 * --------------------------------------------------------------------
	 */

	/**
	 * The form as `WPCPM_Form_Stash` needs it described. `sent` travels bare, as an outcome of its own:
	 * the thank-you holds nothing a student typed; so do the two sentences of an address confirmed.
	 *
	 * @return array
	 */
	private static function stash_form() {
		return array(
			'url'           => self::page_url(),
			'outcomes'      => array_merge( array_keys( self::outcomes() ), array( 'sent' ), array_keys( self::done_sentences() ) ),
			'query_outcome' => self::QUERY_OUTCOME,
			'query_stash'   => self::QUERY_STASH,
			'prefix'        => self::TRANSIENT_PREFIX,
			'minutes'       => self::TRANSIENT_MINUTES,
			'one_shot'      => array(),
		);
	}

	/**
	 * Whether the posted answers tick the consent box, read the strict way `clean()` reads it.
	 *
	 * @param array $posted The posted answers, unslashed.
	 * @return bool
	 */
	private static function ticked( array $posted ) {
		$raw = isset( $posted['consent'] ) ? $posted['consent'] : '';

		return true === self::clean( 'consent', $raw )['value'];
	}

	/**
	 * Redirect back with the outcome, anything typed behind a transient.
	 *
	 * @param string $outcome One of `outcomes()`, or `sent`.
	 * @param array  $stash   What the page needs to draw.
	 */
	private static function bounce( $outcome, array $stash = array() ) {
		// A press that claimed its token and stored nothing forgets the token's record, so a second
		// press of it answers `stale` with its own answers rather than waiting for a registration.
		if ( '' !== self::$dwell ) {
			WPCPM_Form_Guard::bounced( self::$dwell );

			self::$dwell = '';
		}

		// A form drawn again keeps the consent tick its sender gave, with the other answers
		// (1.123.58, trial T2). Only a stash carrying answers draws the form.
		if ( self::$ticked && array_key_exists( 'values', $stash ) && is_array( $stash['values'] ) ) {
			$stash['values']['consent'] = true;
		}

		WPCPM_Form_Stash::bounce(
			self::stash_form(),
			$outcome,
			$stash,
			static function ( $value ) {
				return self::is_blank( $value );
			}
		);
	}

	/**
	 * Answer the second press of a token (1.123.58, FORM-04): wait for the registration the first
	 * press stores and answer as the first press was answered, the one bare `sent` every
	 * registration ends on; with none, the first press bounced, and this one is `stale`, with its
	 * answers. Nothing is stored for it.
	 *
	 * @param string $key    The token's key.
	 * @param array  $posted The posted answers, unslashed.
	 */
	private static function answer_second_press( $key, array $posted ) {
		$row  = WPCPM_Form_Guard::wait_for_row( $key );
		$post = $row ? get_post( $row ) : null;

		if ( $post instanceof WP_Post && WPCPM_Student_Registration::POST_TYPE === $post->post_type ) {
			self::bounce( self::sent_outcome() );
		}

		$cleaned = self::clean_all( $posted );

		self::bounce(
			'stale',
			array(
				'values' => $cleaned['values'],
				'typed'  => $cleaned['typed'],
			)
		);
	}

	/**
	 * Read the stash this request carries.
	 *
	 * @return array
	 */
	private static function read_stash() {
		return WPCPM_Form_Stash::read( self::stash_form() );
	}
}
