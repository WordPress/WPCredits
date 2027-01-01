<?php
/**
 * Sponsors module - the public application form.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Loaded here as well as by the plugin's loader, the way the institution form loads the guard.
// This class's suites require it with a handful of others and nothing else, so a shared class it
// reaches for has to arrive with the file rather than with a line in every suite. `require_once`
// is idempotent by real path, so on a booted site the loader's own line has done the work and
// this one costs a stat.
require_once dirname( __DIR__ ) . '/class-wpcpm-form-stash.php';
require_once dirname( __DIR__ ) . '/class-wpcpm-form-errors.php';

/**
 * The form a company fills in to ask to sponsor the program, and everything that guards it.
 *
 * The institution application's shape with the sponsor's questions (design spec of 4 September
 * 2026, section 9.2, and decision 8: the form on the site replaced the Airtable form in
 * 1.97.0): the Airtable form's eight less the support question, which the tiers cover and which
 * the form stopped asking in 1.123.12, and since 1.113.0 which tier the company is considering,
 * asked only once the program has announced the tiers and while the Partners page is public. The
 * order the checks run in is the design and is the institution form's: the per-actor ceiling, the nonce, the switch, the
 * honeypot, the dwell token, the fields, requiredness, consent and the two logo files in that one
 * pass (1.123.58), content
 * scoring and the site-wide degrade, the duplicate flags, then storage and the two mails. Every
 * check with a number lives in `WPCPM_Form_Guard`, so the two public forms cannot drift apart
 * on what "too many" means.
 *
 * **Two files, after the ceiling and before the row.** The logos are the one thing this form
 * takes that is not text. They are accepted through `WPCPM_Image_Upload` (PNG, JPEG or WebP by
 * content, at least 300 pixels wide, re-saved through the editor) only after the per-actor
 * ceiling has counted the request and requiredness has passed, and they are put in the Media
 * Library only after the application row exists, with author 0 and the title the logo card
 * gives, so that approval has only to change the author and record the IDs. One bad file
 * refuses the pair, and a spam row stores no file at all.
 *
 * **Duplicates are flagged twice and never merged.** Another open application with the same
 * address or name (the institution rule), and a sponsor the index already holds with the same
 * name or website host. Both flags stay on a `new` row: a stranger who submits first using a
 * company's published address must not be able to edit or suppress the genuine submission,
 * and a company already on the site is a fact for the manager, who rejects and creates its account
 * on the Sponsors screen's Accounts tab, from its No account view, instead of approving a second
 * record.
 *
 * **Consent is a precondition, not an answer.** Anything but `"1"` or `"true"` refuses the
 * whole submission and stores nothing. What is stored instead is the evidence, through the
 * guard: the sentence as rendered, the address of the policy agreed to, when, the truncated
 * address, the browser. The policy is WordPress.org's since 1.123.24
 * (`WPCPM_Form_Guard::POLICY_URL`); an application filed before names the site's own page, its
 * ID and its modified time.
 *
 * The page is deliberately **not gated**: see `ensure_page()`.
 */
class WPCPM_Sponsor_Application {

	/**
	 * The post type.
	 *
	 * Seventeen characters: `register_post_type()` refuses a name longer than twenty and
	 * returns a `WP_Error` nothing reads, which is how the institution type first shipped
	 * unregistered. `bin/test-roles.php` measures every post type this plugin declares.
	 */
	const POST_TYPE = 'wpcpm_sponsor_app';

	const SHORTCODE = 'wpcpm_sponsor_application';
	const BLOCK     = 'wpcpm/sponsor-application';
	const OPT_PAGE  = 'wpcpm_sponsor_application_page_id';
	const STYLE     = 'wpcpm-sponsor-application';

	/** The page's slug. Chosen once and never renamed: a rename breaks every link anybody has been sent. */
	const SLUG = 'sponsor-application';

	/** The `admin_post_` action the form posts to, registered for logged-out visitors too. */
	const ACTION_SUBMIT = 'wpcpm_sponsor_apply';

	/** The dwell token's scope: part of its signature, so a token minted for the institution form is a forgery here. */
	const DWELL_SCOPE = 'wpcpm-sponsor-application-dwell';

	/** The per-actor ceiling's key prefix. Its own, so this form has its own five an hour per source. */
	const ACTOR_PREFIX = 'sponsor-apply';

	/** The site-wide ceiling's key. Its own allowance of forty a day. */
	const SITE_KEY = 'sponsor-apply-site';

	/** The mail ceiling's key. */
	const MAIL_KEY = 'sponsor-apply-mail';

	/** Longest free-text answer kept, in characters. */
	const MAX_TEXT = 4000;

	/** How long a stashed failure or confirmation survives the redirect, in minutes. */
	const TRANSIENT_MINUTES = 30;

	/** Prefix for those stashes. The rest is a random id that travels in the redirect. */
	const TRANSIENT_PREFIX = 'wpcpm_sapp_';

	/** The redirect's argument when there is a stash: its id. Nothing about a submission is in the URL. */
	const QUERY_STASH = 'wpcpm_sapp';

	/** The redirect's argument when there is no stash: the outcome, as itself. */
	const QUERY_OUTCOME = 'wpcpm_sapp_said';

	/** The argument the manager's queue opens one application with. */
	const QUERY_QUEUE = 'wpcpm_sapp_id';

	/** The posted array holding the answers, keyed by `form_key()`. */
	const FIELD_ANSWERS = 'wpcpm_sponsor_application';

	/** The two file fields. */
	const FIELD_LOGO_COLOR = 'wpcpm_sapp_logo_color';
	const FIELD_LOGO_WHITE = 'wpcpm_sapp_logo_white';

	/**
	 * The honeypot's field name.
	 *
	 * Deliberately not `website`, `url` or `company`: a password manager or a browser
	 * autofilling one of those for a human would file a genuine application as spam, and this
	 * form has a real Website question of its own.
	 */
	const HONEYPOT = 'wpcpm_confirm_site';

	/** The dwell token's field name. */
	const TOKEN_FIELD = 'wpcpm_sponsor_application_token';

	/**
	 * The nine columns, spelled exactly as the answers are stored.
	 *
	 * The first eight are the Airtable form's, spelled as they have always been stored;
	 * `COL_TIER` joined them in 1.113.0 and holds a key of `tier_choices()`, never its label.
	 * `COL_OPTION` is the support question's, which the form no longer asks (1.123.12): it is
	 * kept for the applications filed before, which hold their answer under it, and which the
	 * answers table and the approval still read. `COL_ANYTHING` ends with a full stop and
	 * carries an ASCII apostrophe, unlike the institution table's U+2019. All nine are pinned word
	 * for word by `bin/test-sponsor-application.php`, because an application already on file has
	 * its answers keyed by these exact strings: renaming one here would silently orphan every
	 * answer stored under it.
	 */
	const COL_NAME     = 'Company Name';
	const COL_WEBSITE  = 'Website';
	const COL_PERSON   = 'Contact Person Full Name';
	const COL_EMAIL    = 'Contact Email';
	const COL_OPTION   = 'Sponsorship options';
	const COL_LOGO     = 'Logo';
	const COL_ANYTHING = "Anything else you'd like to share.";
	const COL_CONSENT  = 'Privacy Policy Compliance';
	const COL_TIER     = 'Tier considered';

	/**
	 * The three answers the support question offered (`COL_OPTION`), spelled as an application
	 * filed before 1.123.12 stores them and as the sponsor record keeps them; the Sponsors screen's
	 * Add and Edit forms offer the same three for the record (1.111.0), and the form offers them no
	 * more. Pinned by `bin/test-sponsor-application.php`: an answer already on file is stored under
	 * one of these exact spellings.
	 */
	const OPTION_CHOICES = array(
		'Sponsor one or multiple mentors',
		'Sponsor mentors + tools/services',
		'Other (please specify)',
	);

	const STATE_NEW      = 'new';
	const STATE_HELD     = 'held';
	const STATE_SPAM     = 'spam';
	const STATE_INFO     = 'info';
	const STATE_APPROVED = 'approved';
	const STATE_REJECTED = 'rejected';

	/** Post meta: the cleaned answers, keyed by column name (`COL_*`). Immutable after insert. */
	const META_FIELDS = '_wpcpm_sapp_fields';

	/** Post meta: one of the `STATE_*` values. */
	const META_STATE = '_wpcpm_sapp_state';

	/** Post meta: the human-readable reference, `SAPP-2026-0007`. */
	const META_REFERENCE = '_wpcpm_sapp_reference';

	/** Post meta: the consent evidence, as the guard records it. */
	const META_CONSENT = '_wpcpm_sapp_consent';

	/** Post meta: why the row was held or held as spam, as a list of slugs. */
	const META_SIGNALS = '_wpcpm_sapp_signals';

	/** Post meta: `wp_hash()` of the lowercased contact address, for duplicate flagging and nothing else. */
	const META_EMAIL = '_wpcpm_sapp_email';

	/** Post meta: `array( 'colour' => attachment ID or 0, 'white' => attachment ID or 0 )`. */
	const META_LOGOS = '_wpcpm_sapp_logos';

	/** Post meta: the sponsor's key, minted by approval. */
	const META_RECORD = '_wpcpm_sapp_record';

	/** Post meta: the account approval created. */
	const META_USER = '_wpcpm_sapp_user';

	/** Post meta, repeating: one row per event, `event`, `at`, `actor`, `note`. */
	const META_EVENT = '_wpcpm_sapp_event';

	/** Post meta: when the application was last decided, a Unix time; absent while it is open (1.98.1). */
	const META_DECIDED = '_wpcpm_sapp_decided';

	/** Option: the one-time backfill of `META_DECIDED` has run. */
	const OPT_BACKFILL = 'wpcpm_sapp_decided_backfilled';

	/** Another open application names this company or this address. */
	const SIGNAL_DUPLICATE = 'duplicate';

	/** The sponsors index already holds a company with this name or this website. */
	const SIGNAL_IN_BASE = 'in-base';

	/** The Media Library refused an accepted logo; the row stands without it. */
	const SIGNAL_LOGO_FAILED = 'logo-failed';

	/**
	 * The contact address already belongs to an account that is not this application's own.
	 *
	 * Computed fresh everywhere the queue reads it, never written to `META_SIGNALS`: an address
	 * free when the form was submitted may have an account by the time a manager looks, and the
	 * reverse holds too, once a half-done approval has stamped its own account here.
	 */
	const SIGNAL_ACCOUNT = 'account';

	/**
	 * An approval was begun on this application and stopped part-way.
	 *
	 * Computed the way `SIGNAL_ACCOUNT` is and never written to `META_SIGNALS`, because it is
	 * true only until somebody presses Approve again. Added by the S5 review, which found that
	 * an application whose sponsor record already exists looked like any other in the queue
	 * and could still be rejected: the applicant got the neutral decline while a record with
	 * Status Approved, an index row and possibly an account with a membership stood for them.
	 */
	const SIGNAL_HALF_DONE = 'half-done';

	/**
	 * The mails this form sends, named for the mail log: the acknowledgement, in its other words
	 * when the logo files were not kept, and the Administrators' notice.
	 */
	const MAIL_APPLIED         = 'sponsor-applied';
	const MAIL_APPLIED_NO_LOGO = 'sponsor-applied-no-logo';
	const MAIL_MANAGERS        = 'sponsor-application';

	/**
	 * The six decisions a manager takes, and the deletion behind them.
	 *
	 * One action apiece rather than one handler reading a posted verb: the nonce is keyed to
	 * the action and the application together, so a nonce harvested from the Reject form of one
	 * application cannot approve another. The same six the institution queue has (spec 9.2).
	 */
	const ACTION_APPROVE = 'wpcpm_sapp_approve';
	const ACTION_INFO    = 'wpcpm_sapp_info';
	const ACTION_REJECT  = 'wpcpm_sapp_reject';
	const ACTION_SPAM    = 'wpcpm_sapp_spam';
	const ACTION_REOPEN  = 'wpcpm_sapp_reopen';
	const ACTION_PURGE   = 'wpcpm_sapp_purge';

	/** The form field naming the application every decision is posted for. */
	const FIELD_APPLICATION = 'wpcpm_sapp';

	/**
	 * A manager's question or reason: long enough to be a sentence, short enough to read.
	 *
	 * The question is the whole of what an applicant is told, so an empty one is refused, and so is
	 * one over the ceiling, both counted as typed (`WPCPM_Typed_Text::box_length()`); the reason
	 * on a rejection is never sent anywhere, so it is optional and only the ceiling applies to it.
	 */
	const MIN_NOTE = 10;
	const MAX_NOTE = 2000;

	/**
	 * What a refused question and a refused Reject keep their typing under, before the application
	 * they are about (`WPCPM_Typed_Text::box_form()`), so what was typed for one applicant comes
	 * back in that application's box of that form and in no other.
	 */
	const TYPED_QUESTION = 'sapp-question';
	const TYPED_REASON   = 'sapp-reason';

	/** The two messages the decisions send, named for the mail log. */
	const MAIL_INFO     = 'sponsor-information';
	const MAIL_DECLINED = 'sponsor-declined';

	/** What the application's own history calls each decision. */
	const EVENT_APPROVED = 'approved';
	const EVENT_INFO     = 'information requested';
	const EVENT_REJECTED = 'rejected';
	const EVENT_SPAM     = 'marked as spam';
	const EVENT_REOPENED = 'reopened';

	/**
	 * What each deletion left behind.
	 *
	 * A reference, a state and a date, and never an address or a word of what anybody wrote: a
	 * log that survives the thing it describes must not become the copy of it that the
	 * retention rule was there to remove.
	 */
	const OPT_LOG = 'wpcpm_sponsor_application_log';

	/** How many rows that log keeps. */
	const LOG_MAX = 200;

	/** The Administrator Dashboard card a decision posted from there lands back on. */
	const RETURN_ANCHOR = 'sponsor-applications';

	/**
	 * The one-shot channel `leave()` carries a refusal's own detail on, tagged with the status
	 * it was flashed for.
	 *
	 * A channel of its own and not a shape change to `WPCPM_Sponsors::FLASH` or
	 * `WPCPM_Institutions::FLASH`: both are read elsewhere as a plain string and would show
	 * nothing at all for an array. Tagged with the status rather than trusted on its own, so a
	 * detail flashed for one outcome can never be read behind a later, unrelated one that
	 * carried none of its own.
	 */
	const FLASH_DETAIL = 'wpcpm_sapp_detail';

	/**
	 * How many rows the queue card draws.
	 *
	 * A ceiling and not a page size: the form is open to strangers, so how many rows are waiting
	 * is somebody else's decision, and a card that drew one per submission would answer a bad
	 * afternoon on the form with a screen nobody can open. The oldest fifty are the ones whose
	 * turn it is, and the card says when there are more.
	 */
	const QUEUE_MAX = 50;

	/**
	 * How far the queue card counts what is waiting (Scan release 2, SPA-06): past it the card says "more than", as the
	 * institution queue's count does, so a flood on the form is never counted row by row on every load.
	 */
	const COUNT_MAX = 200;

	/**
	 * The daily retention run, which deletes what the three application settings say to.
	 *
	 * The institution queue's three settings, reused (spec 9.2): `application_spam_days`,
	 * `application_rejected_days`, `application_approved_days`. Its own hook, so the two queues
	 * can be scheduled an hour apart and a slow night never has both walking the posts at once.
	 */
	const CRON_PURGE = 'wpcpm_purge_sponsor_applications';

	/**
	 * The key of the dwell token this request claimed, while its press has stored no row: every
	 * bounce forgets the token's record (`WPCPM_Form_Guard::bounced()`) and the stored row takes its
	 * place (`landed()`), so a second press of the token knows what to answer (1.123.58).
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
	 * The decisions `render_decision_form()` hands on instead of printing a form, while `render_decide_area()` builds
	 * a Decide area on the Administrator Dashboard's shared parts; null at every other time, which prints today's forms.
	 *
	 * @var array[]|null
	 */
	private static $decide_into = null;

	/**
	 * The outcome the last press left on the Administrator Dashboard's channel, read once by `render_decide_area()` for
	 * the area it builds, so the question's box and the reason's read the same one.
	 *
	 * @var string
	 */
	private static $decide_status = '';

	/**
	 * Hooks.
	 *
	 * The submit handler is registered for logged-out visitors as well, which is the whole
	 * point: a company applying has no account and will not have one until a program manager
	 * approves the application.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'admin_post_' . self::ACTION_SUBMIT, array( __CLASS__, 'handle_submit' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION_SUBMIT, array( __CLASS__, 'handle_submit' ) );
		add_action( 'template_redirect', array( __CLASS__, 'no_cache' ) );

		// The six decisions. `admin_post_` and never `nopriv`: every one of them needs the
		// management capability, and a logged-out request has no business reaching a handler
		// that mails an applicant.
		add_action( 'admin_post_' . self::ACTION_APPROVE, array( __CLASS__, 'handle_approve' ) );
		add_action( 'admin_post_' . self::ACTION_INFO, array( __CLASS__, 'handle_info' ) );
		add_action( 'admin_post_' . self::ACTION_REJECT, array( __CLASS__, 'handle_reject' ) );
		add_action( 'admin_post_' . self::ACTION_SPAM, array( __CLASS__, 'handle_spam' ) );
		add_action( 'admin_post_' . self::ACTION_REOPEN, array( __CLASS__, 'handle_reopen' ) );
		add_action( 'admin_post_' . self::ACTION_PURGE, array( __CLASS__, 'handle_purge' ) );

		add_action( self::CRON_PURGE, array( __CLASS__, 'purge' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_backfill_decided' ) );
	}

	/**
	 * Register the post type, the shortcode, the block and the stylesheet.
	 */
	public static function register() {
		self::register_post_type();
		self::register_assets();

		add_shortcode( self::SHORTCODE, array( __CLASS__, 'render' ) );

		$block_dir = WPCPM_PLUGIN_DIR . 'blocks/sponsor-application';

		if ( function_exists( 'register_block_type' ) && file_exists( $block_dir . '/block.json' ) ) {
			register_block_type(
				$block_dir,
				array( 'render_callback' => array( __CLASS__, 'render_block' ) )
			);
		}
	}

	/**
	 * Register the application post type.
	 *
	 * Invisible everywhere: these rows hold a company's contact details and a stranger's free
	 * text, and the only route to one is the manager's queue, which asks the capability first.
	 */
	public static function register_post_type() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Sponsor applications', 'wpcredits-program-manager' ),
					'singular_name' => __( 'Sponsor application', 'wpcredits-program-manager' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => false,
				'show_in_menu'        => false,
				'show_in_rest'        => false,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'supports'            => array( 'title', 'author' ),
				// A capability type nothing is granted, so no role reaches these through any
				// generic post screen even if one were ever exposed.
				'capability_type'     => array( 'wpcpm_sponsor_app', 'wpcpm_sponsor_apps' ),
				'map_meta_cap'        => true,
			)
		);
	}

	/**
	 * Register the form's stylesheet and the submit guard.
	 *
	 * The institution form's own file, under this form's handle: the two forms share every
	 * class, and a page is only ever one of them.
	 */
	public static function register_assets() {
		if ( ! wp_style_is( self::STYLE, 'registered' ) ) {
			wp_register_style(
				self::STYLE,
				WPCPM_PLUGIN_URL . 'assets/css/application.css',
				array(),
				WPCPM_VERSION
			);
		}

		if ( ! wp_script_is( 'wpcpm-forms', 'registered' ) ) {
			wp_register_script(
				'wpcpm-forms',
				WPCPM_PLUGIN_URL . 'assets/js/forms.js',
				array(),
				WPCPM_VERSION,
				true
			);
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
	 * Create the application page if it is missing.
	 *
	 * **The page is left ungated on purpose.** Every other page this plugin provisions stamps
	 * `WPCPM_Content_Access::META_KEY`; an absent level means public, so gating this one would
	 * fail silently and the only symptom would be that nobody outside the program can reach the
	 * form nobody outside the program has any other way of finding.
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

		// A site that has the page but not the option adopts it rather than creating a second
		// one at `sponsor-application-2`.
		$existing = get_page_by_path( self::SLUG );

		if ( $existing instanceof WP_Post ) {
			update_option( self::OPT_PAGE, $existing->ID, false );

			return (int) $existing->ID;
		}

		$page_id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => __( 'Sponsor the WordPress Credits Program', 'wpcredits-program-manager' ),
				'post_name'    => self::SLUG,
				'post_content' => '<!-- wp:' . self::BLOCK . ' /-->',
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
	 * The application page's permalink, if it is published.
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
	 * Keep this one page out of every cache.
	 *
	 * The form carries a nonce and a signed dwell token, and a cached copy serves both to
	 * everybody: one token handed to a thousand visitors is single-use for the first of them
	 * and refused for the rest. Only this page, because a site's caching is not this plugin's
	 * to turn off.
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
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- The name every page cache on the market reads; a prefixed one would mean nothing to any of them.
			define( 'DONOTCACHEPAGE', true );
		}
	}

	/*
	 * The form
	 * --------------------------------------------------------------------
	 */

	/**
	 * The eight questions, keyed by the exact column name, in the order the form asks them.
	 *
	 * The Airtable form's in the order the form has always asked them, less the support question
	 * and its note on tools, which the tiers cover and the form no longer asks (1.123.12;
	 * `retired()` keeps its words for the applications filed before, which hold an answer to
	 * it), and the tier question where the support one stood, which the form asks only
	 * while `is_asked()` says so. Keyed by column name because that is what the record is created
	 * from: an approval writes these keys through. The logo is two files and the consent is a
	 * precondition, and neither is ever in the stored fields; `server_held()` names them.
	 *
	 * A question's `label` is the words a company reads and its key is the column it is written
	 * under, so the two can differ: the company's name, the contact person and their address are
	 * asked in plain words over the base's own column names. Only the label may change. The key is
	 * what a record is created from and what the form's field name is hashed from (`form_key()`),
	 * so a key that moved would be a column the base does not have and a field name an open page
	 * does not post.
	 *
	 * @return array<string, array> Column name => spec.
	 */
	public static function fields() {
		return array(
			self::COL_NAME     => array(
				'group'     => 'company',
				'label'     => __( 'Name of your company', 'wpcredits-program-manager' ),
				'type'      => 'text',
				'required'  => true,
				'maxlength' => 200,
				'auto'      => 'organization',
			),
			self::COL_WEBSITE  => array(
				'group'    => 'company',
				'label'    => __( 'Website', 'wpcredits-program-manager' ),
				// `type="text"` with `inputmode="url"`, never `type="url"`: the browser refuses a
				// scheme-less address, and `example.com` is how most people write one.
				'type'     => 'url',
				'required' => true,
				'help'     => __( 'For example: example.com', 'wpcredits-program-manager' ),
			),
			self::COL_PERSON   => array(
				'group'     => 'contact',
				'label'     => __( 'Name of the person we should contact', 'wpcredits-program-manager' ),
				'type'      => 'text',
				'required'  => true,
				'maxlength' => 120,
				'auto'      => 'name',
			),
			self::COL_EMAIL    => array(
				'group'    => 'contact',
				'label'    => __( 'Their email address', 'wpcredits-program-manager' ),
				'type'     => 'email',
				'required' => true,
				'auto'     => 'email',
				'help'     => __( 'We send the acknowledgement here, and the account when the program says yes.', 'wpcredits-program-manager' ),
			),
			self::COL_TIER     => array(
				'group'    => 'support',
				// "Level", the Partners page's word, since 1.123.24 (the sponsor feedback of 22
				// October 2026); the column, and wp-admin's and the Sponsor Dashboard's own words,
				// keep "tier".
				'label'    => __( 'Which level are you considering?', 'wpcredits-program-manager' ),
				'type'     => 'tier',
				'required' => false,
				// The sentence the question's hint ends with. The question draws its hint itself
				// (`level_hint()`), naming the Partners page first while it has no levels to open.
				'help'     => __( 'Not sure yet is a fine answer.', 'wpcredits-program-manager' ),
				// Asked only while the tiers are announced and the Partners page is public: see is_asked() and clean().
				'live'     => true,
			),
			self::COL_LOGO     => array(
				'group'    => 'logo',
				'label'    => __( 'Company logo', 'wpcredits-program-manager' ),
				'type'     => 'logos',
				'required' => false,
				'help'     => __( 'Two versions if you have them, in color and in white for a dark background: a horizontal logo about twice as wide as it is tall, PNG, JPEG or WebP, transparent where possible, at least 300 pixels wide (600 or more looks sharper).', 'wpcredits-program-manager' ),
			),
			self::COL_ANYTHING => array(
				'group'    => 'more',
				'label'    => __( "Anything else you'd like to share.", 'wpcredits-program-manager' ),
				'type'     => 'textarea',
				'required' => false,
			),
			self::COL_CONSENT  => array(
				'group'    => 'consent',
				'label'    => __( 'I confirm I have read the WordPress.org privacy policy and that the company\'s details can be kept and shown under it.', 'wpcredits-program-manager' ),
				'type'     => 'consent',
				'required' => true,
			),
		);
	}

	/**
	 * The six groups the questions are asked in, in order.
	 *
	 * A group that asks nothing right now is neither drawn nor counted in the editor's summary
	 * (`count_in_group()`): since the support question went (1.123.12), the support group's one
	 * question is the tier question, so while the form does not ask it the group has none, and its heading
	 * must not stand over an empty box. With the tier question it reads right as it is.
	 *
	 * @return array<string, string> Group key => heading.
	 */
	public static function groups() {
		return array(
			'company' => __( 'About your company', 'wpcredits-program-manager' ),
			'contact' => __( 'Who we should contact', 'wpcredits-program-manager' ),
			'support' => __( 'How you would like to support the program', 'wpcredits-program-manager' ),
			'logo'    => __( 'Your logo', 'wpcredits-program-manager' ),
			'more'    => __( 'Tell us more', 'wpcredits-program-manager' ),
			'consent' => __( 'Before you send this', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * The form key one column posts under.
	 *
	 * Hashed rather than used raw because one column name ends with a full stop and carries an
	 * apostrophe, and a form field name is not the place for either.
	 *
	 * @param string $column Column name (`COL_*`).
	 * @return string
	 */
	public static function form_key( $column ) {
		return 'f' . substr( md5( (string) $column ), 0, 12 );
	}

	/**
	 * The questions the form no longer asks whose answers an older application still holds, keyed
	 * by the column it holds them under, each with the words the answers table labels it with.
	 *
	 * One so far: the support question, which the tiers cover and the form stopped asking in
	 * 1.123.12. Its label says plainly that it is an older answer, so an Administrator reading an
	 * application filed before does not take it for a question the applicant was asked today. Never
	 * cleaned, required or stored: `clean()` refuses a column `fields()` does not hold, and
	 * `clean_all()` reads only the ones it does, so a stale form that posts it is taken without it.
	 *
	 * @return array<string, string> Column name => label.
	 */
	public static function retired() {
		return array(
			self::COL_OPTION => __( 'How would you like to support WP Credits? (older answer, no longer asked)', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * The six choices the tier question offers: the ladder's five tiers, lowest first, keyed by
	 * tier and labeled as the ladder labels them, then the application's "not sure yet".
	 *
	 * The key is what a radio posts and the application stores, the label what the applicant
	 * reads. `+` keeps the ladder's order and appends the sixth, which is a value of
	 * `tier_requested` alone and never a tier.
	 *
	 * @return array<string, string> Key => label.
	 */
	public static function tier_choices() {
		return WPCPM_Sponsor_Tiers::labels() + array( WPCPM_Sponsor_Tiers::UNSURE => __( 'Not sure yet', 'wpcredits-program-manager' ) );
	}

	/**
	 * Whether the form asks a question at all right now.
	 *
	 * A question marked `live` is asked only once the program has announced the tiers and everybody
	 * can read the Partners page, because nothing about the levels, what they cost least of all,
	 * reaches the public before the page says it. The one reader of both for the form:
	 * `render_form()`, the editor's summary, `clean()` and `add_required()` all ask here, so a
	 * question the form does not draw is not counted, not stored and not required.
	 *
	 * @param array $spec The question's spec, from `fields()`.
	 * @return bool
	 */
	private static function is_asked( array $spec ) {
		return empty( $spec['live'] ) || ( WPCPM_Sponsor_Tiers::live() && class_exists( 'WPCPM_Sponsors_Page' ) && WPCPM_Sponsors_Page::is_public() );
	}

	/**
	 * The two logo halves and the file field each posts under.
	 *
	 * The keys are the index's own spelling (`'colour'`, `'white'`), so what this form records
	 * is what `WPCPM_Sponsors_Index::write_logo_record()` takes at approval.
	 *
	 * @return array<string, string>
	 */
	public static function logo_fields() {
		return array(
			'colour' => self::FIELD_LOGO_COLOR,
			'white'  => self::FIELD_LOGO_WHITE,
		);
	}

	/**
	 * Clean one posted answer into its stored shape, or refuse it with a reason.
	 *
	 * @param string $column Column name (`COL_*`).
	 * @param mixed  $raw    Posted value.
	 * @return array{ok:bool,value:mixed,problem:string}
	 */
	public static function clean( $column, $raw ) {
		$fields = self::fields();
		$spec   = isset( $fields[ $column ] ) ? $fields[ $column ] : null;

		// A key nobody asked about, and the logo, which is files and not an answer. Refused
		// rather than stored: the fields meta is what an approval reads to build the sponsor's row.
		if ( null === $spec || 'logos' === $spec['type'] ) {
			return self::refuse( 'unknown_field' );
		}

		// Dropped, not refused, while the question is not on the form (see is_asked()): a value
		// posted anyway, from a form opened before, must not fail the whole submission.
		if ( ! self::is_asked( $spec ) ) {
			return self::accept( '' );
		}

		$type = $spec['type'];

		if ( 'tier' === $type ) {
			$value = is_scalar( $raw ) ? trim( (string) $raw ) : '';

			if ( '' === $value ) {
				return self::accept( '' );
			}

			return array_key_exists( $value, self::tier_choices() ) ? self::accept( $value ) : self::refuse( 'bad_choice' );
		}

		if ( 'consent' === $type ) {
			// The one answer that is never stored as an answer. The guard reads a tick the
			// strict way: "yes" is not a tick, and neither is an array.
			return self::accept( WPCPM_Form_Guard::consented( $raw ) );
		}

		$rules = array( 'type' => 'text' === $type ? 'text' : $type );

		if ( isset( $spec['maxlength'] ) ) {
			$rules['maxlength'] = $spec['maxlength'];
		}

		if ( 'textarea' === $type ) {
			$rules['max_text'] = self::MAX_TEXT;
		}

		return WPCPM_Field_Value::clean( $raw, $rules );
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
	 * @param string $problem Short key, in `WPCPM_Field_Value`'s vocabulary.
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
	 * The two columns the server holds and the form never stores.
	 *
	 * @return string[]
	 */
	public static function server_held() {
		return array( self::COL_LOGO, self::COL_CONSENT );
	}

	/**
	 * Whether the program is taking sponsor applications on this site right now.
	 *
	 * A setting rather than the mere existence of the page, because "on" means accepting writes
	 * from anybody on the internet, and that is a decision somebody makes.
	 *
	 * @return bool
	 */
	public static function is_open() {
		return (bool) WPCPM_Settings::get_value( 'sponsor_applications_enabled', false );
	}

	/**
	 * The privacy policy the form links and asks the applicant to agree to: WordPress.org's since
	 * 1.123.24 (`WPCPM_Form_Guard::POLICY_URL`), never empty. The site's own privacy notice covers
	 * students, mentors and institutions, not sponsors.
	 *
	 * @return string
	 */
	public static function policy_url() {
		return WPCPM_Form_Guard::policy_url();
	}

	/**
	 * Render the answer this request carries, the form, the confirmation, or nothing.
	 *
	 * One thing stops the form being drawn, the form being switched off, and it answers a manager
	 * with one sentence and the public with the `closed` one, in the form's place, since 1.123.26:
	 * the guide promises that a switched-off form says applications are closed, and until then a
	 * visitor who followed a link to the page was shown an empty one. Not after a sent application,
	 * where no form would be drawn anyway, and once, when the post that brought them here was
	 * answered `closed` already. The site having no privacy page was a second until 1.123.24, when
	 * the form began linking the WordPress.org privacy policy instead. It does not stop a sentence,
	 * so a `closed` outcome can be read on the page it applies to.
	 * Nothing to say and nothing to draw returns the empty string, not an empty wrapper.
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
		wp_enqueue_script( 'wpcpm-forms' );

		$can_manage = current_user_can( WPCPM_Roles::CAP_MANAGE );
		$closed     = self::closed_reason();

		// The editor preview is static: a live preview would mint a nonce and a single-use
		// dwell token on every keystroke that reloads the block, and reading the stash consumes
		// it, and an editor is not the applicant.
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return '' !== $closed ? self::sentence( $closed ) : self::preview();
		}

		// The draw is the page's, wherever the block or the shortcode stands: never cached.
		self::send_no_cache();

		$stash   = self::read_stash();
		$outcome = isset( $stash['outcome'] ) ? (string) $stash['outcome'] : '';

		ob_start();

		if ( 'sent' === $outcome || 'sent-quiet' === $outcome ) {
			self::render_confirmation( $stash, 'sent' === $outcome );
		} else {
			self::render_message( $outcome );
		}

		$draws = ! in_array( $outcome, array( 'sent', 'sent-quiet', 'busy', 'busy-unkept' ), true );

		if ( '' !== $closed ) {
			// Every visitor reads the sentence in the form's place, once; the reason is a manager's.
			if ( $draws && 'closed' !== $outcome ) {
				self::render_message( 'closed' );
			}

			if ( $can_manage ) {
				echo WPCPM_Form_Guard::closed_note( $closed, ! self::is_open() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in closed_note().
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

		$title = '' !== $atts['title']
			? '<h2 class="wpcpm-application__title">' . esc_html( $atts['title'] ) . '</h2>'
			: '';

		// Once the form is sent the page's instructions for filling it in are put away (application.css).
		$sent = in_array( $outcome, array( 'sent', 'sent-quiet' ), true ) ? ' is-sent' : '';

		return '<div class="wpcpm-application' . $sent . '">' . $title . $body . '</div>';
	}

	/**
	 * The answers a redrawn form shows: the cleaned ones, and, for an answer typed into a box and
	 * refused, which so has none, what was typed (1.123.58, FORM-11), escaped where it is drawn as
	 * every value is.
	 *
	 * @param array $stash What the handler left behind.
	 * @return array Answers keyed by column name.
	 */
	private static function values_to_draw( array $stash ) {
		$values = isset( $stash['values'] ) && is_array( $stash['values'] ) ? $stash['values'] : array();
		$fields = self::fields();

		if ( isset( $stash['typed'] ) && is_array( $stash['typed'] ) ) {
			foreach ( $stash['typed'] as $column => $typed ) {
				if ( isset( $fields[ $column ] ) && self::hands_back_typing( $fields[ $column ] ) && ! isset( $values[ $column ] ) && is_string( $typed ) ) {
					$values[ $column ] = $typed;
				}
			}
		}

		return $values;
	}

	/**
	 * Whether a question's refused answer is handed back as it was typed: every one a person types
	 * into, a text, an address, a web address and a free text.
	 *
	 * @param array $spec The question's spec.
	 * @return bool
	 */
	private static function hands_back_typing( array $spec ) {
		return in_array( $spec['type'], array( 'text', 'email', 'url', 'textarea' ), true );
	}

	/**
	 * Everything typed into the boxes a person types in, as posted: what the per-connection
	 * ceiling's refusal keeps beside the cleaned values (1.123.58), measured whole by
	 * `WPCPM_Form_Stash::fits()`, so a post too long to keep is not cut to fit and kept.
	 *
	 * @param array $posted The posted answers, keyed by form key, unslashed.
	 * @return array Column name => what was typed.
	 */
	private static function typing( array $posted ) {
		$typed = array();

		foreach ( self::fields() as $column => $spec ) {
			$key = self::form_key( $column );

			if ( self::hands_back_typing( $spec ) && isset( $posted[ $key ] ) && is_string( $posted[ $key ] ) && '' !== $posted[ $key ] && mb_check_encoding( $posted[ $key ], 'UTF-8' ) ) {
				$typed[ $column ] = $posted[ $key ];
			}
		}

		return $typed;
	}

	/**
	 * Why the form itself cannot be drawn, or an empty string when it can.
	 *
	 * @return string
	 */
	private static function closed_reason() {
		if ( ! self::is_open() ) {
			return __( 'The sponsor application form is switched off. When the program is ready to take applications, tick "Sponsor application is open" in Settings on the Administrator Dashboard, under Public forms.', 'wpcredits-program-manager' );
		}

		return '';
	}

	/**
	 * One sentence in this page's wrapper, for a manager looking at a form nobody else can see.
	 *
	 * @param string $text What to say.
	 * @return string
	 */
	private static function sentence( $text ) {
		return '<div class="wpcpm-application"><p class="wpcpm-application__notice">' . esc_html( $text ) . '</p></div>';
	}

	/**
	 * The static editor preview: what the form asks, without asking it.
	 *
	 * @return string
	 */
	private static function preview() {
		$out = '<div class="wpcpm-application wpcpm-application--preview">';

		$out .= '<p class="wpcpm-application__notice">' . esc_html__( 'The public sponsor application form is drawn here on the front end. This is a summary, not the form: the live form carries a single-use token that would be spent by the editor.', 'wpcredits-program-manager' ) . '</p>';

		$out .= '<ul class="wpcpm-application__groups">';

		foreach ( self::groups() as $key => $heading ) {
			$count = self::count_in_group( $key );

			// A group the form does not draw is not one the summary names (see groups()).
			if ( $count < 1 ) {
				continue;
			}

			$out .= sprintf(
				'<li><strong>%1$s</strong> %2$s</li>',
				esc_html( $heading ),
				esc_html(
					sprintf(
						/* translators: %d: how many questions this group asks. */
						_n( '%d question', '%d questions', $count, 'wpcredits-program-manager' ),
						$count
					)
				)
			);
		}

		$out .= '</ul>';

		$out .= '<p>' . esc_html__( 'The logo question takes two files, in color and in white.', 'wpcredits-program-manager' ) . '</p>';

		return $out . '</div>';
	}

	/**
	 * How many questions one group asks.
	 *
	 * @param string $group Group key.
	 * @return int
	 */
	private static function count_in_group( $group ) {
		$count = 0;

		foreach ( self::fields() as $spec ) {
			if ( $spec['group'] === $group && self::is_asked( $spec ) ) {
				++$count;
			}
		}

		return $count;
	}

	/**
	 * The confirmation, drawn from a stash that has already been consumed.
	 *
	 * @param array $stash        What the handler left behind.
	 * @param bool  $acknowledged Whether the acknowledgement was actually sent. False when the
	 *                            day's mail ceiling was reached: the application is stored and
	 *                            queued exactly the same, and only the message is missing.
	 */
	private static function render_confirmation( array $stash, $acknowledged = true ) {
		$reference = isset( $stash['reference'] ) ? (string) $stash['reference'] : '';
		$email     = isset( $stash['email'] ) ? (string) $stash['email'] : '';

		echo '<div class="wpcpm-application__done">';
		echo '<h3>' . esc_html__( 'Thank you for offering to sponsor the WordPress Credits Program. Your application is with us.', 'wpcredits-program-manager' ) . '</h3>';

		if ( '' !== $reference ) {
			printf(
				'<p class="wpcpm-application__reference">%s</p>',
				sprintf(
					/* translators: 1: the application reference, e.g. SAPP-2026-0007, 2: the program's email address, as a link. */
					esc_html__( 'Your reference is %1$s. If you have a question about your application, write to %2$s and give this reference.', 'wpcredits-program-manager' ),
					esc_html( $reference ),
					WPCPM_Student_Registration_Form::contact_link() // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in contact_link().
				)
			);
		}

		if ( '' !== $email ) {
			printf(
				'<p>%s</p>',
				esc_html(
					$acknowledged
						? sprintf(
							/* translators: %s: the contact email address the applicant gave. */
							__( 'We have sent an acknowledgement to %s. An Administrator reads every application by hand and checks the company against the program\'s licensing and trademark rules, so a reply takes a few working days.', 'wpcredits-program-manager' ),
							$email
						)
						: sprintf(
							/* translators: %s: the contact email address the applicant gave. */
							__( 'We could not send the acknowledgement to %s today, so please keep the reference above. Your application is stored and an Administrator will read it by hand; a reply takes a few working days.', 'wpcredits-program-manager' ),
							$email
						)
				)
			);
		}

		echo '</div>';
	}

	/**
	 * The outcomes a redirect can carry, and what each one says.
	 *
	 * One map so that every slug the handler stashes has a sentence, which the suite asserts. A
	 * refused send says no sentence of its own since 1.123.58: the form opens with the summary of
	 * its problems (`WPCPM_Form_Errors::summary()`), the unticked privacy box among them, where
	 * `again` and `consent` each said one. The per-connection ceiling's three and `stash-gone` are
	 * every public form's (`WPCPM_Form_Stash::outcomes()`).
	 *
	 * @return array<string, array> Slug => `array( level, sentence )`.
	 */
	public static function outcomes() {
		return array_merge(
			WPCPM_Form_Stash::outcomes(),
			array(
				'stale'   => array( 'error', __( 'This form had been open for a long time, so it was not sent. Your answers are still here: please send it again.', 'wpcredits-program-manager' ) ),
				'expired' => array( 'error', __( 'This form had been open for a while and could not be sent. Your answers are still here: please send it again.', 'wpcredits-program-manager' ) ),
				'lost'    => array( 'error', __( 'Something went wrong at our end and the application was not saved. Nothing has been sent. Try once more.', 'wpcredits-program-manager' ) ),
				'closed'  => array( 'info', __( 'The program is not taking sponsor applications through this form at the moment.', 'wpcredits-program-manager' ) ),
			)
		);
	}

	/**
	 * Draw the message for an outcome, if it has one.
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
	 * Draw the form itself.
	 *
	 * Multipart, because of the two files; everything else is the institution form's.
	 *
	 * @param array $values   Cleaned values from a failed attempt, keyed by column name.
	 * @param array $problems Problem slugs from that attempt, keyed by column name.
	 */
	private static function render_form( array $values, array $problems ) {
		printf(
			'<form class="wpcpm-application__form" method="post" enctype="multipart/form-data" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s" data-wpcpm-status="%3$s">',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Sending...', 'wpcredits-program-manager' ),
			esc_attr__( 'Sending your application.', 'wpcredits-program-manager' )
		);

		// The summary of a refused send, the form's first child: a heading counting the problems and
		// a link to each field, which assets/js/forms.js moves the focus to (1.123.58, FORM-02).
		echo self::summary( $problems ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WPCPM_Form_Errors::summary() escapes every value it prints.

		printf( '<input type="hidden" name="action" value="%s" />', esc_attr( self::ACTION_SUBMIT ) );

		// The nonce is written out rather than printed by `wp_nonce_field()` because the dwell
		// token is signed with it, and both have to be the same string.
		printf( '<input type="hidden" name="_wpnonce" value="%s" />', esc_attr( wp_create_nonce( self::ACTION_SUBMIT ) ) );
		printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::TOKEN_FIELD ), esc_attr( self::token() ) );

		WPCPM_Form_Guard::render_honeypot( self::HONEYPOT );

		$fields = self::fields();

		foreach ( self::groups() as $group => $heading ) {
			// A group that asks nothing right now is not drawn, so no heading stands over an empty
			// box: the support group, while the level question is not asked (see groups()).
			if ( self::count_in_group( $group ) < 1 ) {
				continue;
			}

			printf(
				// With the box that sets a group's short answers two to a row where there is room
				// (application.css, 1.123.64).
				'<fieldset class="wpcpm-application__group"><legend>%s</legend><div class="wpcpm-application__columns">',
				esc_html( $heading )
			);

			foreach ( $fields as $column => $spec ) {
				if ( $spec['group'] !== $group ) {
					continue;
				}

				// Nothing about the levels reaches the public before the Partners page does: see is_asked().
				if ( ! self::is_asked( $spec ) ) {
					continue;
				}

				self::render_field(
					$column,
					$spec,
					isset( $values[ $column ] ) ? $values[ $column ] : null,
					isset( $problems[ $column ] ) ? (string) $problems[ $column ] : '',
					$problems
				);
			}

			echo '</div></fieldset>';
		}

		printf(
			'<p class="wpcpm-application__send"><button type="submit" class="wpcpm-button">%s</button><span class="wpcpm-application__busy" data-wpcpm-busy-status role="status"></span></p>',
			esc_html__( 'Send this application', 'wpcredits-program-manager' )
		);

		echo '</form>';
	}

	/**
	 * The summary a refused send opens with: each problem linked to its question by the question's
	 * label, in the form's order, the two logo files after the logo question, or '' when nothing was
	 * refused.
	 *
	 * @param array $problems Problem slugs, keyed by column name or logo file field.
	 * @return string
	 */
	private static function summary( array $problems ) {
		$fields    = array();
		$sentences = array();

		foreach ( self::fields() as $column => $spec ) {
			// A question that left the form since the answer was refused is nothing to go back to.
			if ( ! self::is_asked( $spec ) ) {
				continue;
			}

			$fields[ $column ] = array(
				'id'    => self::field_id( $column ),
				'label' => (string) $spec['label'],
			);

			if ( isset( $problems[ $column ] ) ) {
				$sentences[ $column ] = self::problem_text( (string) $problems[ $column ] );
			}

			if ( 'logos' !== $spec['type'] ) {
				continue;
			}

			foreach ( self::logo_inputs() as $field => $input ) {
				$fields[ $field ] = array(
					'id'    => $input['id'],
					'label' => $input['label'],
				);

				if ( isset( $problems[ $field ] ) ) {
					$sentences[ $field ] = self::problem_text( (string) $problems[ $field ] );
				}
			}
		}

		return WPCPM_Form_Errors::summary( $sentences, $fields );
	}

	/**
	 * The id a question's control is drawn with, which its problem's id and the summary's link are
	 * made from.
	 *
	 * @param string $column Column name (`COL_*`).
	 * @return string
	 */
	private static function field_id( $column ) {
		return 'wpcpm-sponsor-application-' . self::form_key( $column );
	}

	/**
	 * The two file controls, keyed by the field each posts under: its id and its label.
	 *
	 * @return array<string, array{id:string,label:string}>
	 */
	private static function logo_inputs() {
		return array(
			self::FIELD_LOGO_COLOR => array(
				'id'    => 'wpcpm-sponsor-application-logo-color',
				'label' => __( 'In color', 'wpcredits-program-manager' ),
			),
			self::FIELD_LOGO_WHITE => array(
				'id'    => 'wpcpm-sponsor-application-logo-white',
				'label' => __( 'In white, for a dark background', 'wpcredits-program-manager' ),
			),
		);
	}

	/**
	 * One question.
	 *
	 * @param string $column   Column name (`COL_*`).
	 * @param array  $spec     Its spec.
	 * @param mixed  $value    Its value from a failed attempt, or null.
	 * @param string $problem  The problem slug from that attempt, or ''.
	 * @param array  $problems Every problem of that attempt, for the two logo files' own.
	 */
	private static function render_field( $column, array $spec, $value, $problem, array $problems = array() ) {
		$key      = self::form_key( $column );
		$id       = self::field_id( $column );
		$name     = self::FIELD_ANSWERS . '[' . $key . ']';
		$type     = $spec['type'];
		$required = ! empty( $spec['required'] ) ? ' required="required"' : '';
		// The label's own mark, printed wherever $required is. A required radio group would get
		// it once beside its label, because each radio carries the attribute and the group is what
		// a person reads as one question; the form's one radio group, the tier question, is
		// optional, so it carries neither.
		$required_mark = '' !== $required ? ' <span class="wpcpm-field__required">' . esc_html__( 'Required', 'wpcredits-program-manager' ) . '</span>' : '';
		$invalid       = '' !== $problem ? ' aria-invalid="true"' : '';
		$says          = array();

		if ( ! empty( $spec['help'] ) ) {
			$says[] = $id . '-help';
		}

		if ( '' !== $problem ) {
			$says[] = $id . '-problem';
		}

		$describedby = empty( $says ) ? '' : ' aria-describedby="' . esc_attr( implode( ' ', $says ) ) . '"';

		// The radios and the two files carry their own wrappers; a `<p>` cannot hold a block.
		$wrapper = in_array( $type, array( 'tier', 'logos' ), true ) ? 'div' : 'p';

		printf(
			'<%1$s class="wpcpm-field wpcpm-field--%2$s%3$s">',
			esc_attr( $wrapper ),
			esc_attr( $type ),
			'' !== $problem ? ' has-problem' : ''
		);

		if ( 'consent' === $type ) {
			printf(
				'<span class="wpcpm-field__consent"><input type="checkbox" id="%1$s" name="%2$s" value="1"%3$s%4$s%5$s /><label for="%1$s">%6$s%7$s</label></span>',
				esc_attr( $id ),
				esc_attr( $name ),
				// Ticked again only by the sender's own tick, which a bounce keeps (1.123.58, trial T2).
				checked( true === $value, true, false ),
				$required, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A literal above.
				$invalid . $describedby, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A literal and the escaped id above.
				esc_html( $spec['label'] ),
				$required_mark // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from a literal and esc_html__() above.
			);

			self::render_policy_line();
		} elseif ( 'tier' === $type ) {
			// A radio group with the tiers for choices: each radio posts its key and shows its
			// label, so what is stored never depends on how a label is worded. Optional in its
			// spec, so no radio carries `required` and the label carries no mark.
			printf(
				'<span class="wpcpm-field__label" id="%1$s-label">%2$s%3$s</span>',
				esc_attr( $id ),
				esc_html( $spec['label'] ),
				$required_mark // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from a literal and esc_html__() above.
			);

			// One group the question names, with its hint and problem (Scan release 2, FORM-03); it carries the
			// question's id, so the summary's link to the question lands on it.
			printf(
				'<div role="radiogroup" id="%1$s" aria-labelledby="%1$s-label"%2$s>',
				esc_attr( $id ),
				$invalid . $describedby // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Literals and the escaped id above.
			);

			$picked = is_scalar( $value ) ? (string) $value : '';

			foreach ( self::tier_choices() as $choice => $label ) {
				printf(
					'<label class="wpcpm-field__check"><input type="radio" name="%1$s" value="%2$s"%3$s%4$s /> <span>%5$s</span></label>',
					esc_attr( $name ),
					esc_attr( $choice ),
					$required, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A literal above.
					checked( $picked === $choice, true, false ),
					esc_html( $label )
				);
			}

			echo '</div>';

			// What each level includes, after the radios and before the hint (1.123.24), and the
			// hint, which says less while the section says it.
			$levels   = self::partner_levels();
			$partners = self::partners_levels_url();

			if ( array() !== $levels ) {
				self::render_levels( $levels, $partners );
			}

			printf(
				'<span class="wpcpm-field__hint" id="%1$s-help">%2$s</span>',
				esc_attr( $id ),
				self::level_hint( array() !== $levels, $partners, (string) $spec['help'] ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Passed through wp_kses() in level_hint().
			);
		} elseif ( 'logos' === $type ) {
			// The heading carries the question's id, so the summary's link to the question lands on it.
			printf( '<span class="wpcpm-field__label" id="%1$s">%2$s</span>', esc_attr( $id ), esc_html( $spec['label'] ) );

			// The two file controls are named for the halves and not for the hashed column key:
			// the logo question posts nothing under its own key, so the key would be a hash in
			// an id that a support message has to be able to quote. The hint and the problem
			// keep the hashed id above, which is what `aria-describedby` points at. The two are one group the
			// question names (Scan release 2, FORM-14).
			printf( '<div role="group" aria-labelledby="%s">', esc_attr( $id ) );
			self::render_logo_inputs( $says, $problems );
			echo '</div>';
		} else {
			printf(
				'<label for="%1$s">%2$s%3$s</label>',
				esc_attr( $id ),
				esc_html( $spec['label'] ),
				$required_mark // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from a literal and esc_html__() above.
			);

			if ( 'textarea' === $type ) {
				printf(
					'<textarea id="%1$s" name="%2$s" rows="4" maxlength="%3$d"%4$s%5$s%6$s>%7$s</textarea>',
					esc_attr( $id ),
					esc_attr( $name ),
					(int) self::MAX_TEXT,
					$required, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A literal above.
					$invalid, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A literal above.
					$describedby, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from the escaped id above.
					esc_textarea( is_scalar( $value ) ? (string) $value : '' )
				);
			} else {
				printf(
					'<input type="%1$s" id="%2$s" name="%3$s" value="%4$s" maxlength="%5$d"%6$s%7$s%8$s%9$s%10$s />',
					'email' === $type ? 'email' : 'text',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( is_scalar( $value ) ? (string) $value : '' ),
					(int) ( isset( $spec['maxlength'] ) ? $spec['maxlength'] : 200 ),
					'url' === $type ? ' inputmode="url"' : '',
					'email' === $type ? ' inputmode="email"' : '',
					isset( $spec['auto'] ) ? ' autocomplete="' . esc_attr( $spec['auto'] ) . '"' : '',
					$required, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A literal above.
					$invalid . $describedby // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Literals and the escaped id above.
				);
			}
		}

		// The level question prints its own hint, above, after what each level includes.
		if ( ! empty( $spec['help'] ) && 'tier' !== $type ) {
			printf(
				'<span class="wpcpm-field__hint" id="%1$s-help">%2$s</span>',
				esc_attr( $id ),
				esc_html( $spec['help'] )
			);
		}

		if ( '' !== $problem ) {
			printf(
				'<span class="wpcpm-field__problem" id="%1$s-problem">%2$s</span>',
				esc_attr( $id ),
				esc_html( self::problem_text( $problem ) )
			);
		}

		printf( '</%s>', esc_attr( $wrapper ) );
	}

	/**
	 * The two file controls, one per version, each with its own label.
	 *
	 * A file control cannot be refilled from a stash, so a refused form says at each file that
	 * was chosen that it has to be chosen again (`WPCPM_Form_Errors::file_again()`, 1.123.58),
	 * the sentence in a line of its own under the control, which the control names first.
	 * `accept` narrows the picker; the bytes are what decide.
	 *
	 * @param string[] $says     The ids the question's hint and problem are printed under.
	 * @param array    $problems Every problem of the attempt, keyed by column name or file field.
	 */
	private static function render_logo_inputs( array $says, array $problems ) {
		foreach ( self::logo_inputs() as $field => $input ) {
			$problem = isset( $problems[ $field ] ) ? self::problem_text( (string) $problems[ $field ] ) : '';
			$named   = '' !== $problem ? array_merge( array( $input['id'] . '-problem' ), $says ) : $says;

			printf(
				'<p class="wpcpm-field__file"><label for="%1$s">%2$s</label><input type="file" id="%1$s" name="%3$s" accept="image/png,image/jpeg,image/webp"%4$s%5$s />%6$s</p>',
				esc_attr( $input['id'] ),
				esc_html( $input['label'] ),
				esc_attr( $field ),
				'' !== $problem ? ' aria-invalid="true"' : '',
				array() !== $named ? ' aria-describedby="' . esc_attr( implode( ' ', $named ) ) . '"' : '',
				'' !== $problem ? sprintf( '<span class="wpcpm-field__problem" id="%1$s-problem">%2$s</span>', esc_attr( $input['id'] ), esc_html( $problem ) ) : ''
			);
		}
	}

	/**
	 * The partnership levels the level question opens, as the site hands them over: the well-formed
	 * entries of `wpcpm_partner_levels`, in their order.
	 *
	 * The plugin writes no level's words. The Partners page's own list is the theme's (1.31.11 and
	 * later hooks the filter with it), so the form and the page can never say a level differently,
	 * and with nothing hooked, the theme not active or older, the list is empty and the question
	 * names the Partners page instead (`level_hint()`). An entry that is not a level is left out
	 * whole rather than drawn in part, since half a level would misstate what a company is offered.
	 *
	 * @return array<int, array{name:string,amount:string,lead:string,items:string[],tag:string}>
	 */
	public static function partner_levels() {
		/**
		 * Filters the partnership levels the sponsor application's level question opens, under
		 * "What each level includes", lowest first.
		 *
		 * Empty unless something hooks it; the WPCredits theme hooks it with the Partners page's own
		 * levels. Each level is an array with:
		 *
		 * - `name`   (string, required, not empty) the level's name, such as "Example level two";
		 * - `amount` (string, required) its amount as the page words it, such as "123 a year";
		 * - `lead`   (string, required) the line under the amount, such as "Everything in Example level one, plus:";
		 * - `items`  (string[], required) what it includes, in order, as a list of strings;
		 * - `tag`    (string, optional) a short note shown after the name, such as "Example tag".
		 *
		 * An entry that is not an array, whose name, amount or lead is missing or not a string, or
		 * whose items are missing or not a list of strings, is skipped. A tag that is not a string
		 * is not shown, and any other key is ignored. Every text is printed escaped, as text.
		 *
		 * @since 1.123.24
		 *
		 * @param array[] $levels The levels, lowest first. Default empty.
		 */
		$given = apply_filters( 'wpcpm_partner_levels', array() );

		if ( ! is_array( $given ) ) {
			return array();
		}

		$levels = array();

		foreach ( $given as $level ) {
			$well = self::well_formed_level( $level );

			if ( null !== $well ) {
				$levels[] = $well;
			}
		}

		return $levels;
	}

	/**
	 * One entry of `wpcpm_partner_levels` as the form draws it, or null when it is not a level.
	 *
	 * @param mixed $level One entry.
	 * @return array{name:string,amount:string,lead:string,items:string[],tag:string}|null
	 */
	private static function well_formed_level( $level ) {
		if ( ! is_array( $level ) ) {
			return null;
		}

		foreach ( array( 'name', 'amount', 'lead' ) as $key ) {
			if ( ! isset( $level[ $key ] ) || ! is_string( $level[ $key ] ) ) {
				return null;
			}
		}

		if ( '' === trim( $level['name'] ) || ! isset( $level['items'] ) || ! is_array( $level['items'] ) ) {
			return null;
		}

		foreach ( $level['items'] as $item ) {
			if ( ! is_string( $item ) ) {
				return null;
			}
		}

		return array(
			'name'   => $level['name'],
			'amount' => $level['amount'],
			'lead'   => $level['lead'],
			'items'  => array_values( $level['items'] ),
			'tag'    => isset( $level['tag'] ) && is_string( $level['tag'] ) ? $level['tag'] : '',
		);
	}

	/**
	 * The Partners page's levels section, `#levels` on its address, or '' while the page has no
	 * address, a draft or missing, when neither of the question's links is drawn.
	 *
	 * Behind class_exists(), as the listing and the tier card read the page.
	 *
	 * @return string
	 */
	private static function partners_levels_url() {
		$page = class_exists( 'WPCPM_Sponsors_Page' ) ? (string) WPCPM_Sponsors_Page::page_url() : '';

		return '' === $page ? '' : $page . '#levels';
	}

	/**
	 * The opening tag of a link to the Partners page's levels that opens in a new tab, as the
	 * plugin's links out of a page somebody is filling in do: the applicant's answers stay where
	 * they are. Passed into its sentence as an argument, as the policy line passes its tags, so the
	 * link's words stay in the sentence a translator reads.
	 *
	 * @param string $url The levels' address.
	 * @return string
	 */
	private static function new_tab_open( $url ) {
		return '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">';
	}

	/**
	 * The closing of that link: the new tab said to a screen reader, inside the link, then `</a>`.
	 *
	 * @return string
	 */
	private static function new_tab_close() {
		return '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'wpcredits-program-manager' ) . '</span></a>';
	}

	/**
	 * What each level includes: a closed section after the level question's radios, opened by its
	 * summary, holding each level's name in bold, its tag after the name, its amount, its lead line
	 * and its items as a list, then, while the Partners page has an address, a line linking the page's
	 * levels to compare them. The site's owner chose it over a tooltip or a link (22 October 2026).
	 *
	 * @param array  $levels   The levels, from `partner_levels()`.
	 * @param string $partners The Partners page's levels address, or ''.
	 */
	private static function render_levels( array $levels, $partners ) {
		// `role="list"`: the list is drawn with no bullets, and Safari with VoiceOver reads a list
		// styled so as no list at all.
		printf(
			'<details class="wpcpm-field__levels"><summary>%s</summary><ul class="wpcpm-field__levels-list" role="list">',
			esc_html__( 'What each level includes', 'wpcredits-program-manager' )
		);

		foreach ( $levels as $level ) {
			printf(
				'<li class="wpcpm-field__level"><p class="wpcpm-field__level-name"><strong>%1$s</strong>%2$s</p>',
				esc_html( $level['name'] ),
				'' !== trim( $level['tag'] ) ? ' <span class="wpcpm-field__level-tag">' . esc_html( $level['tag'] ) . '</span>' : ''
			);

			foreach ( array( 'amount', 'lead' ) as $line ) {
				if ( '' !== trim( $level[ $line ] ) ) {
					printf( '<p class="wpcpm-field__level-%1$s">%2$s</p>', esc_attr( $line ), esc_html( $level[ $line ] ) );
				}
			}

			$items = array_filter(
				$level['items'],
				static function ( $item ) {
					return '' !== trim( $item );
				}
			);

			if ( array() !== $items ) {
				echo '<ul class="wpcpm-field__level-items">';

				foreach ( $items as $item ) {
					printf( '<li>%s</li>', esc_html( $item ) );
				}

				echo '</ul>';
			}

			echo '</li>';
		}

		echo '</ul>';

		if ( '' !== $partners ) {
			printf(
				'<p class="wpcpm-field__levels-compare">%s</p>',
				wp_kses(
					sprintf(
						/* translators: %1$s: opening link tag to the Partners page's levels, which opens in a new tab, %2$s: closing link tag, after a note for screen readers that the link opens a new tab. */
						__( 'Compare %1$sthe levels on the Partners page%2$s.', 'wpcredits-program-manager' ),
						self::new_tab_open( $partners ),
						self::new_tab_close()
					),
					self::link_tags()
				)
			);
		}

		echo '</details>';
	}

	/**
	 * The level question's hint: its spec's help, "Not sure yet is a fine answer.", alone while the
	 * section says what each level includes, or while the Partners page has no address to name; with
	 * no level to open and the page published, the sentence naming the page's levels comes first, the
	 * page linked. The help is the spec's, handed in, so the hint and the spec cannot drift apart.
	 *
	 * @param bool   $levels   Whether the section is drawn.
	 * @param string $partners The Partners page's levels address, or ''.
	 * @param string $fine     The question's help, from `fields()`.
	 * @return string Markup, through wp_kses().
	 */
	private static function level_hint( $levels, $partners, $fine ) {
		if ( $levels || '' === $partners ) {
			return esc_html( $fine );
		}

		return wp_kses(
			sprintf(
				/* translators: %1$s: opening link tag to the Partners page's levels, which opens in a new tab, %2$s: closing link tag, after a note for screen readers that the link opens a new tab, %3$s: the sentence "Not sure yet is a fine answer." */
				__( 'What each level includes is on %1$sthe Partners page%2$s. %3$s', 'wpcredits-program-manager' ),
				self::new_tab_open( $partners ),
				self::new_tab_close(),
				esc_html( $fine )
			),
			self::link_tags()
		);
	}

	/**
	 * The markup a translated sentence holding the levels' link may carry: the link and its note
	 * for a screen reader, and nothing else.
	 *
	 * @return array
	 */
	private static function link_tags() {
		return array(
			'a'    => array(
				'href'   => array(),
				'target' => array(),
				'rel'    => array(),
			),
			'span' => array(
				'class' => array(),
			),
		);
	}

	/**
	 * The line under the consent box, linking the policy the applicant is agreeing to:
	 * WordPress.org's since 1.123.24, opening where the form is, as it always has.
	 */
	private static function render_policy_line() {
		printf(
			'<span class="wpcpm-field__hint">%s</span>',
			wp_kses(
				sprintf(
					/* translators: %1$s: opening link tag to the WordPress.org privacy policy, %2$s: closing link tag. */
					__( 'You can read the WordPress.org privacy policy %1$shere%2$s.', 'wpcredits-program-manager' ),
					'<a href="' . esc_url( self::policy_url() ) . '" rel="noopener">',
					'</a>'
				),
				array(
					'a' => array(
						'href' => array(),
						'rel'  => array(),
					),
				)
			)
		);
	}

	/**
	 * What to say about one refused answer.
	 *
	 * The image problems are the handler's own error codes with `wpcpm_` taken off, so a rule
	 * added to `WPCPM_Image_Upload` shows up here as "could not be read" until it is given a
	 * sentence, never as a blank.
	 *
	 * @param string $problem Problem slug.
	 * @return string
	 */
	private static function problem_text( $problem ) {
		if ( 'required' === $problem ) {
			return __( 'Fill this in.', 'wpcredits-program-manager' );
		}

		if ( 'bad_email' === $problem ) {
			return __( 'That does not look like an email address.', 'wpcredits-program-manager' );
		}

		if ( 'bad_choice' === $problem ) {
			return __( 'Choose one of the options offered.', 'wpcredits-program-manager' );
		}

		// A web address that is not one: another scheme, a space, a host with no dot (1.123.59).
		if ( 'bad_url' === $problem ) {
			return WPCPM_Field_Value::bad_url_text();
		}

		if ( 'consent' === $problem ) {
			return __( 'Tick this box to send the form.', 'wpcredits-program-manager' );
		}

		// A file that was chosen, said at its control: the one answer a refused form cannot keep.
		if ( 'file_again' === $problem ) {
			return WPCPM_Form_Errors::file_again();
		}

		$images = array(
			'image_size'       => __( 'The image is larger than the site allows.', 'wpcredits-program-manager' ),
			'image_type'       => __( 'The file is not a PNG, JPEG or WebP image.', 'wpcredits-program-manager' ),
			'image_name'       => __( 'The file\'s name says one kind of image and its bytes another.', 'wpcredits-program-manager' ),
			'image_dimensions' => sprintf(
				/* translators: 1: the least width, 2: the longest side. */
				__( 'The image must be at least %1$d pixels wide and no side may pass %2$d pixels.', 'wpcredits-program-manager' ),
				WPCPM_Image_Upload::LOGO_MIN_WIDTH,
				WPCPM_Image_Upload::MAX_SIDE
			),
			'image_editor'     => __( 'This site could not process the image right now.', 'wpcredits-program-manager' ),
			'image_missing'    => __( 'That file could not be read.', 'wpcredits-program-manager' ),
			'upload_too_large' => __( 'The file is larger than the server accepts.', 'wpcredits-program-manager' ),
			'upload_partial'   => __( 'The upload did not finish.', 'wpcredits-program-manager' ),
		);

		// The file itself is asked for again at each control that had one (`file_again`), so the
		// sentence here says what was wrong with it and nothing more (1.123.58, FORM-13).
		if ( isset( $images[ $problem ] ) || 0 === strpos( $problem, 'image_' ) ) {
			return isset( $images[ $problem ] ) ? $images[ $problem ] : $images['image_missing'];
		}

		return __( 'That answer could not be read. Write it again.', 'wpcredits-program-manager' );
	}

	/*
	 * Anti-spam, through the guard
	 * --------------------------------------------------------------------
	 */

	/**
	 * Mint a dwell token for the form being rendered.
	 *
	 * @return string
	 */
	public static function token() {
		return WPCPM_Form_Guard::token( self::DWELL_SCOPE, self::ACTION_SUBMIT );
	}

	/**
	 * Judge a posted dwell token.
	 *
	 * @param string $token The posted token.
	 * @return string `ok`, `spam` or `stale`.
	 */
	public static function check_token( $token ) {
		return WPCPM_Form_Guard::check_token( self::DWELL_SCOPE, $token );
	}

	/**
	 * The ceiling key for one source.
	 *
	 * @return string
	 */
	private static function actor_key() {
		return WPCPM_Form_Guard::actor_key( self::ACTOR_PREFIX );
	}

	/*
	 * The submit path
	 * --------------------------------------------------------------------
	 */

	/**
	 * Take one submission.
	 *
	 * `wp_verify_nonce()` and never `check_admin_referer()`: an expired nonce is one more
	 * failure like any other, the answers go into the stash and the form comes back with them in
	 * it, rather than a 403 screen and three paragraphs gone. The order of what follows is the
	 * design, is numbered below, and is asserted as an order by the suite.
	 */
	public static function handle_submit() {
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';

		$posted = array();

		if ( isset( $_POST[ self::FIELD_ANSWERS ] ) && is_array( $_POST[ self::FIELD_ANSWERS ] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The nonce is verified two steps down, after the one ceiling that must count a wrong one; every value is validated by type in `clean()`.
			$posted = wp_unslash( $_POST[ self::FIELD_ANSWERS ] );
		}

		// The consent tick, which every bounce that draws the form again keeps (`bounce()`).
		self::$ticked = self::ticked( $posted );

		// 1. The per-actor ceiling, first for a reason that has nothing to do with spam: it is
		// the only layer that counts a writer with no account, and the refusals below it hand
		// the sender's writing back through a transient, which is two rows in the options table.
		// Nothing above this line writes, and the logo bytes are read only after it.
		//
		// Its refusal keeps the answers only for a post whose nonce holds, and only when they fit
		// (1.123.58, FORM-01): a flood with no nonce, or with a body of any size, stays as cheap as
		// this line makes it and writes nothing more.
		self::$dwell = '';

		if ( ! WPCPM_Form_Guard::claim_actor( self::actor_key(), WPCPM_Form_Guard::PER_HOUR ) ) {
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

		// 3. The switch, which a form this site drew cannot post past. The site having no privacy
		// page was checked here too until 1.123.24, when the form began linking WordPress.org's.
		if ( ! self::is_open() ) {
			self::bounce( 'closed' );
		}

		$signals = array();
		$spam    = false;

		// 4. The honeypot. Stored and held as spam rather than refused, and the sender sees the
		// ordinary confirmation.
		if ( WPCPM_Form_Guard::honeypot_filled( self::HONEYPOT ) ) {
			$spam      = true;
			$signals[] = 'honeypot';
		}

		// 5. The dwell token, in its five answers. `stale` bounces; `fast` holds; `used` waits for
		// the first press's row and answers with its confirmation (1.123.58, FORM-04); anything
		// else that is not `ok` is spam.
		$token = WPCPM_Request::posted_text( self::TOKEN_FIELD );
		$dwell = self::check_token( $token );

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
			// This press claimed the token: from here every bounce forgets its record, and the row
			// replaces it.
			self::$dwell = WPCPM_Form_Guard::token_key( self::DWELL_SCOPE, $token );
		}

		if ( WPCPM_Form_Guard::TOKEN_FAST === $dwell ) {
			// A token this site signed, used once, and seconds old: the applicant fixed what a
			// bounce asked for and pressed Send while the redrawn page's token was young. Held
			// and not spam (FANON-1), so the row reaches the queue, the applicant is
			// acknowledged, and requiredness and the logo check below still run on it. As spam
			// it was a genuine application nobody was ever told about, behind the ordinary
			// confirmation, deleted after thirty days.
			$signals[] = 'dwell-fast';
		} elseif ( WPCPM_Form_Guard::TOKEN_OK !== $dwell ) {
			$spam      = true;
			$signals[] = 'dwell';
		}

		// 6. The answers, walked from `fields()` and never from the request: a key nobody asked
		// about cannot become a cell that way.
		$cleaned  = self::clean_all( $posted );
		$values   = $cleaned['values'];
		$problems = $cleaned['problems'];

		// 7. Requiredness, once, after cleaning. A row already headed for the spam pile skips
		// it: telling a bot which field it missed is free tuition. A spam row is stored with what
		// cleaned.
		$problems = $spam ? array() : self::add_required( $values, $problems );

		// 8. Consent, which is a precondition and not an answer, in the same pass as the answers
		// since 1.123.58 (FORM-12), so one bounce marks the box with the rest. Nothing is stored
		// without it, not even as spam.
		$consent_key = self::form_key( self::COL_CONSENT );
		$agreed      = self::clean( self::COL_CONSENT, isset( $posted[ $consent_key ] ) ? $posted[ $consent_key ] : '' );

		if ( empty( $agreed['ok'] ) || true !== $agreed['value'] ) {
			$problems[ self::COL_CONSENT ] = 'consent';
		}

		// A refused send's logo files are checked in the same pass, so a file the image handler
		// refuses is said with the missing answer rather than on the next send (FORM-13). Not for
		// a row headed for the spam pile, whose files are never read.
		if ( ! empty( $problems ) ) {
			if ( ! $spam && self::logo_arrived() ) {
				$checked = self::accept_logos();

				if ( is_string( $checked ) ) {
					$problems[ self::COL_LOGO ] = $checked;
				} else {
					self::clean_up( $checked );
				}
			}

			self::bounce(
				'again',
				array(
					'values'   => $values,
					'problems' => $problems,
					'typed'    => $cleaned['typed'],
				)
			);
		}

		// 9. The site-wide ceiling degrades rather than refusing: the row is kept and held, the
		// managers are not paged, the applicant still is.
		//
		// Before the files and not after them (FANON-3). Past the day's forty every further
		// submission is held, and each one still re-encoded two images and wrote two
		// attachments with their thumbnails: the degrade capped what could page a manager and
		// capped nothing at all about what an unauthenticated path could write to disk. The
		// price of asking here is that a bounce below this line (a file the image handler
		// refuses, or storage failing) has spent one of the day's places; the alternative is
		// reading a stranger's bytes before knowing whether the row is being held at all.
		$degraded = ! WPCPM_Form_Guard::claim_site( self::SITE_KEY, WPCPM_Form_Guard::PER_DAY );

		if ( $degraded ) {
			$signals[] = 'site-ceiling';
		}

		// 10. The two logo files, accepted here and stored only after the row exists. After the
		// ceilings and after requiredness, so no byte of a stranger's file is read for a
		// submission the day's degrade holds; a refused send's files were checked above, in its
		// one pass (1.123.58), so its sender hears of a bad file with the missing answer, and
		// that is bounded by the per-actor ceiling's five an hour. A spam row reads none at all, because a
		// bot's files are not Media Library material, and neither does a row the day's degrade
		// is holding. One bad file is a problem on the logo question and refuses the pair.
		$accepted = array();

		if ( ! $spam && $degraded && self::logo_arrived() ) {
			// Said on the row and in the acknowledgement, so that a company whose logo was not
			// kept is asked for it again rather than left wondering (FANON-3).
			$signals[] = 'files-skipped';
		}

		if ( ! $spam && ! $degraded ) {
			$accepted = self::accept_logos();

			if ( is_string( $accepted ) ) {
				self::bounce(
					'again',
					array(
						'values'   => $values,
						'problems' => array( self::COL_LOGO => $accepted ),
						'typed'    => $cleaned['typed'],
					)
				);
			}
		}

		// 11. Content scoring. Holds, never refuses.
		$signals = array_merge( $signals, self::score( $values ) );

		// 12. Duplicates are flagged and never merged: another open application, and a sponsor
		// the index already holds. Neither is a hold; both are for the manager.
		if ( self::has_open_duplicate( self::email_of( $values ), self::name_of( $values ) ) ) {
			$signals[] = self::SIGNAL_DUPLICATE;
		}

		if ( ! empty( self::index_matches( self::name_of( $values ), self::website_of( $values ) ) ) ) {
			$signals[] = self::SIGNAL_IN_BASE;
		}

		// 13. Storage. Everything above decided how the row is filed; this is where it lands.
		$post_id = self::store( $values, self::state_for( $spam, $signals ), $signals );

		if ( ! $post_id ) {
			self::clean_up( $accepted );
			self::bounce(
				'lost',
				array(
					'values' => $values,
				)
			);
		}

		// 14. The files, into the Media Library with author 0, now that there is a row to
		// record them on. A library that refuses does not lose the application: the row stands
		// and says so, and the company uploads the logo again after approval.
		if ( ! empty( $accepted ) ) {
			$logos = self::store_logos( $post_id, $accepted, self::name_of( $values ) );

			update_post_meta( $post_id, self::META_LOGOS, $logos['ids'] );

			if ( $logos['failed'] ) {
				self::add_signal( $post_id, self::SIGNAL_LOGO_FAILED );
			}
		}

		// 15. The two mails, gated differently on purpose. The applicant hears for any row that
		// is not spam, because holding is "a person should read this first" and never "this
		// application is over"; the managers hear about a `new` row, because sparing them is
		// what holding is for. A spam row is told nothing and sends nothing, and its sender is
		// still shown what everybody else is shown, or the confirmation page becomes an oracle.
		$state      = (string) get_post_meta( $post_id, self::META_STATE, true );
		$suppressed = false;

		if ( self::STATE_NEW === $state || self::STATE_HELD === $state ) {
			if ( WPCPM_Form_Guard::claim_mail( self::MAIL_KEY, WPCPM_Form_Guard::MAIL_PER_DAY, self::email_of( $values ) ) ) {
				// A hand-off the mail server refuses leaves the applicant with no message, as the day's
				// limit does: the row says why, and the page claims no acknowledgement was sent.
				if ( ! self::mail_applicant( $post_id ) ) {
					self::add_signal( $post_id, 'mail-failed' );

					$suppressed = true;
				}
			} else {
				self::add_signal( $post_id, 'mail-ceiling' );

				$suppressed = true;
			}
		}

		if ( self::STATE_NEW === $state ) {
			self::mail_managers( $post_id );
		}

		// The token's record is the row now, for a second press of it to answer with: after the mail
		// step, so the row already says whether its acknowledgement went (`sent` or `sent-quiet`).
		WPCPM_Form_Guard::landed( self::$dwell, (int) $post_id );

		self::$dwell = '';

		self::bounce(
			$suppressed ? 'sent-quiet' : 'sent',
			array(
				'reference' => self::reference( $post_id ),
				'email'     => self::email_of( $values ),
			)
		);
	}

	/**
	 * Add one signal to an application already stored.
	 *
	 * @param int    $post_id The application.
	 * @param string $signal  The signal to add.
	 */
	private static function add_signal( $post_id, $signal ) {
		$signals = get_post_meta( $post_id, self::META_SIGNALS, true );
		$signals = is_array( $signals ) ? $signals : array();

		$signals[] = (string) $signal;

		update_post_meta( $post_id, self::META_SIGNALS, array_values( array_unique( $signals ) ) );
	}

	/**
	 * Clean every answer.
	 *
	 * Pure: it reads, it decides, it writes nothing. **Consent is never a value**: it is dropped
	 * from the values here, and a bounce keeps the applicant's own tick in the stash alone
	 * (`bounce()`, 1.123.58, trial T2), so nothing ticks a box the applicant did not tick.
	 *
	 * A refused answer typed into a box comes back as typed (1.123.58, FORM-11): an address
	 * `is_email()` refuses has no cleaned value to hand back, so what was typed comes back beside
	 * the values as `typed`, cut to the length of its box, for the form to draw and for nothing
	 * else.
	 *
	 * @param array $posted The posted answers, keyed by form key.
	 * @return array{values:array,problems:array,typed:array} Each keyed by column name (`COL_*`).
	 */
	private static function clean_all( array $posted ) {
		$values   = array();
		$problems = array();
		$typed    = array();

		foreach ( self::fields() as $column => $spec ) {
			if ( 'logos' === $spec['type'] ) {
				continue;
			}

			$key   = self::form_key( $column );
			$raw   = isset( $posted[ $key ] ) ? $posted[ $key ] : '';
			$clean = self::clean( $column, $raw );

			if ( empty( $clean['ok'] ) ) {
				$problems[ $column ] = $clean['problem'];

				// An array only a crafted post sends, and text that is not valid UTF-8, are no typing
				// worth handing back.
				if ( self::hands_back_typing( $spec ) && is_scalar( $raw ) && mb_check_encoding( (string) $raw, 'UTF-8' ) ) {
					$kept = mb_substr( (string) $raw, 0, isset( $spec['maxlength'] ) ? (int) $spec['maxlength'] : self::MAX_TEXT );

					if ( '' !== $kept ) {
						$typed[ $column ] = $kept;
					}
				}

				continue;
			}

			$values[ $column ] = $clean['value'];
		}

		unset( $values[ self::COL_CONSENT ] );

		return array(
			'values'   => $values,
			'problems' => $problems,
			'typed'    => $typed,
		);
	}

	/**
	 * Add the requiredness problems, once, after everything has been cleaned.
	 *
	 * @param array $values   Cleaned values.
	 * @param array $problems Problems so far.
	 * @return array
	 */
	private static function add_required( array $values, array $problems ) {
		foreach ( self::fields() as $column => $spec ) {
			// A question the form does not ask right now cannot be required of anybody.
			if ( in_array( $spec['type'], array( 'consent', 'logos' ), true ) || isset( $problems[ $column ] ) || empty( $spec['required'] ) || ! self::is_asked( $spec ) ) {
				continue;
			}

			if ( self::is_blank( isset( $values[ $column ] ) ? $values[ $column ] : null ) ) {
				$problems[ $column ] = 'required';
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

	/**
	 * What the content of a submission says about it.
	 *
	 * Every one of these holds a row for a human. None refuses it, and the sender is never told
	 * which one fired: the signals are for the queue.
	 *
	 * @param array $values Cleaned values.
	 * @return string[] Signal slugs.
	 */
	private static function score( array $values ) {
		$signals = array();
		$name    = self::name_of( $values );
		$email   = self::email_of( $values );
		$prose   = self::prose( $values );

		if ( function_exists( 'wp_check_comment_disallowed_list' ) && wp_check_comment_disallowed_list( $name, $email, '', $prose, WPCPM_Form_Guard::client_ip(), WPCPM_Form_Guard::user_agent() ) ) {
			$signals[] = 'disallowed';
		}

		if ( WPCPM_Form_Guard::too_many_links( $prose, WPCPM_Form_Guard::MAX_LINKS ) ) {
			$signals[] = 'links';
		}

		// A company called the same thing as the person who contacts us is usually a form
		// filled in by a script that had one string to give.
		$person = isset( $values[ self::COL_PERSON ] ) ? trim( (string) $values[ self::COL_PERSON ] ) : '';

		if ( '' !== $name && strtolower( $name ) === strtolower( $person ) ) {
			$signals[] = 'name-is-contact';
		}

		return $signals;
	}

	/**
	 * Every free-text answer, joined, for the checks that read across all of them.
	 *
	 * @param array $values Cleaned values.
	 * @return string
	 */
	private static function prose( array $values ) {
		$parts = array();

		foreach ( self::fields() as $column => $spec ) {
			if ( 'textarea' !== $spec['type'] && 'text' !== $spec['type'] ) {
				continue;
			}

			if ( isset( $values[ $column ] ) && is_scalar( $values[ $column ] ) ) {
				$parts[] = (string) $values[ $column ];
			}
		}

		return implode( "\n", $parts );
	}

	/**
	 * The company's name from a set of cleaned values.
	 *
	 * @param array $values Cleaned values.
	 * @return string
	 */
	private static function name_of( array $values ) {
		return isset( $values[ self::COL_NAME ] ) ? trim( (string) $values[ self::COL_NAME ] ) : '';
	}

	/**
	 * The contact address from a set of cleaned values.
	 *
	 * @param array $values Cleaned values.
	 * @return string
	 */
	private static function email_of( array $values ) {
		return isset( $values[ self::COL_EMAIL ] ) ? trim( (string) $values[ self::COL_EMAIL ] ) : '';
	}

	/**
	 * The company's name as the applicant wrote it, for everything a person reads.
	 *
	 * `post_title` has been through kses: "Smith & Jones" is stored as
	 * "Smith &amp; Jones" on the post, and printing that through `esc_html()` shows the entity
	 * itself. The stored fields hold the name as it was typed; the title is only the fallback
	 * for a row whose fields are gone.
	 *
	 * @param WP_Post|null $post The application.
	 * @return string
	 */
	private static function stored_name( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return '';
		}

		$name = self::name_of( (array) get_post_meta( $post->ID, self::META_FIELDS, true ) );

		return '' !== $name ? $name : trim( (string) $post->post_title );
	}

	/**
	 * The website from a set of cleaned values.
	 *
	 * @param array $values Cleaned values.
	 * @return string
	 */
	private static function website_of( array $values ) {
		return isset( $values[ self::COL_WEBSITE ] ) ? trim( (string) $values[ self::COL_WEBSITE ] ) : '';
	}

	/**
	 * Which state a submission is filed under.
	 *
	 * The two duplicate flags are deliberately not a hold: they say a manager should look, and
	 * holding the second row would make a company whose address a stranger used first silently
	 * worse off than one nobody targeted. `render_queue_row()` excludes two more from its own
	 * "held by" line, and neither belongs here either: `files-skipped` only ever rides beside
	 * `site-ceiling`, which already holds the row on its own, and the account-conflict flag is
	 * not raised until a row is drawn, so this method never sees it.
	 *
	 * @param bool  $spam    Whether a spam layer fired.
	 * @param array $signals Every signal raised.
	 * @return string
	 */
	private static function state_for( $spam, array $signals ) {
		if ( $spam ) {
			return self::STATE_SPAM;
		}

		return empty( array_diff( $signals, array( self::SIGNAL_DUPLICATE, self::SIGNAL_IN_BASE ) ) ) ? self::STATE_NEW : self::STATE_HELD;
	}

	/*
	 * The two files
	 * --------------------------------------------------------------------
	 */

	/**
	 * One uploaded file, as PHP describes it, with every member cast on the way out.
	 *
	 * The files array is the one superglobal a form field cannot be read out of with
	 * `WPCPM_Request`, so it is read here, once, for both fields. What makes the bytes safe is
	 * `WPCPM_Image_Upload`, not a filter on this array.
	 *
	 * **Every member is checked with `is_scalar()` before it is cast** (FANON-7). A request
	 * that posts the field in the multi-file shape (`name[]`) delivers `name`, `tmp_name`,
	 * `error` and `size` as arrays: the casts below then wrote two "Array to string conversion"
	 * warnings to the host's log per request, and `(int)` on a non-empty array is 1, which is
	 * `UPLOAD_ERR_INI_SIZE`, so the applicant was told their file was too large. A member that
	 * is not a scalar is no file, which is what such a request actually sent this form.
	 *
	 * @param string $field The field name.
	 * @return array{error: int, size: int, tmp_name: string, name: string}
	 */
	private static function uploaded( $field ) {
		$empty = array(
			'error'    => UPLOAD_ERR_NO_FILE,
			'size'     => 0,
			'tmp_name' => '',
			'name'     => '',
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- `handle_submit()` verifies the nonce before any file is read; a refusal before it reads a file's name alone, to ask for the file again (`bounce()`).
		if ( ! isset( $_FILES[ $field ] ) || ! is_array( $_FILES[ $field ] ) ) {
			return $empty;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- As above for the nonce; every member is cast or sanitized on the lines below, which is the only sanitizing an upload admits.
		$raw = wp_unslash( $_FILES[ $field ] );

		return array(
			'error'    => isset( $raw['error'] ) && is_scalar( $raw['error'] ) ? (int) $raw['error'] : UPLOAD_ERR_NO_FILE,
			'size'     => isset( $raw['size'] ) && is_scalar( $raw['size'] ) ? (int) $raw['size'] : 0,
			'tmp_name' => isset( $raw['tmp_name'] ) && is_scalar( $raw['tmp_name'] ) ? (string) $raw['tmp_name'] : '',
			'name'     => isset( $raw['name'] ) && is_scalar( $raw['name'] ) ? substr( sanitize_file_name( (string) $raw['name'] ), 0, 200 ) : '',
		);
	}

	/**
	 * Whether either logo field arrived at all, by its description and never its bytes.
	 *
	 * What the site-wide degrade asks before it records that the files were skipped: a company
	 * that sent no logo must not be told one was dropped (FANON-3).
	 *
	 * @return bool
	 */
	private static function logo_arrived() {
		foreach ( self::logo_fields() as $field ) {
			$file = self::uploaded( $field );

			if ( UPLOAD_ERR_NO_FILE !== (int) $file['error'] ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether this path is a file PHP received on this request.
	 *
	 * `is_uploaded_file()` is what stops a posted string naming a file on disk from being read
	 * out of the filesystem and published as somebody's logo. It answers from PHP's own list,
	 * which is empty under CLI, where the suites run.
	 *
	 * @param string $path The temporary path the upload arrived at.
	 * @return bool
	 */
	private static function arrived_by_post( $path ) {
		if ( 'cli' === PHP_SAPI ) {
			return is_readable( $path );
		}

		return is_uploaded_file( $path );
	}

	/**
	 * Accept whichever of the two logo files arrived, or say which problem the pair has.
	 *
	 * Both files are accepted before either is stored, and one bad file refuses both: a company
	 * must not end up with its color logo filed and its white one silently dropped.
	 *
	 * @return array|string Accepted halves keyed by half, `'colour'` and `'white'` (possibly
	 *                      empty), or a problem slug for the logo question.
	 */
	private static function accept_logos() {
		$accepted = array();

		foreach ( self::logo_fields() as $half => $field ) {
			$file = self::uploaded( $field );

			if ( UPLOAD_ERR_NO_FILE === $file['error'] ) {
				continue;
			}

			// PHP's own verdict first: a file the server dropped for its size, or one that did
			// not finish, is not "nothing arrived", and the company would look for the wrong fault.
			if ( in_array( (int) $file['error'], array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) ) {
				self::clean_up( $accepted );

				return 'upload_too_large';
			}

			if ( UPLOAD_ERR_PARTIAL === (int) $file['error'] ) {
				self::clean_up( $accepted );

				return 'upload_partial';
			}

			if ( UPLOAD_ERR_OK !== $file['error'] || $file['size'] < 1 || '' === $file['tmp_name'] || ! self::arrived_by_post( $file['tmp_name'] ) ) {
				self::clean_up( $accepted );

				return 'image_missing';
			}

			// Held to the logo floor the question's help states.
			$one = WPCPM_Image_Upload::accept(
				$file['tmp_name'],
				array(
					'name'      => $file['name'],
					'min_width' => WPCPM_Image_Upload::LOGO_MIN_WIDTH,
				)
			);

			if ( is_wp_error( $one ) ) {
				self::clean_up( $accepted );

				return self::image_problem( $one->get_error_code() );
			}

			$accepted[ $half ] = $one;
		}

		return $accepted;
	}

	/**
	 * The handler's error code as a problem slug: `wpcpm_image_type` reads `image_type`.
	 *
	 * @param string $code The `WP_Error` code.
	 * @return string
	 */
	private static function image_problem( $code ) {
		$slug = sanitize_key( str_replace( 'wpcpm_', '', (string) $code ) );

		return 0 === strpos( $slug, 'image_' ) ? $slug : 'image_missing';
	}

	/**
	 * Delete the re-saved copies of files that were accepted before something else refused.
	 *
	 * @param mixed $accepted What `accept_logos()` returned, when it returned halves.
	 */
	private static function clean_up( $accepted ) {
		foreach ( (array) $accepted as $one ) {
			if ( is_array( $one ) && ! empty( $one['path'] ) ) {
				wp_delete_file( (string) $one['path'] );
			}
		}
	}

	/**
	 * Put the accepted halves in the Media Library, private, under a name nobody can guess.
	 *
	 * Author 0 until approval, when `WPCPM_Sponsor_Approval` moves the attachments to the
	 * account it creates and publishes them. The titles are the ones `WPCPM_Sponsor_Logo`
	 * gives, so the Media Library reads the same whichever way a logo arrived.
	 *
	 * **Private, and named `sapp-<24 characters>`.** These are files a stranger
	 * uploaded through a form on the open internet, and nobody has looked at them yet: as
	 * ordinary `inherit` attachments they were served from `/wp-content/uploads/` and listed by
	 * the unauthenticated `wp/v2/media` endpoint under the title the applicant chose. The
	 * status takes the record out of that listing; the generated name is what keeps the file
	 * itself from being guessed off the company's name, because a direct URL is served whatever
	 * the status says. The company's name stays on the title, which only a manager now sees.
	 *
	 * @param int    $post_id  The application row.
	 * @param array  $accepted Accepted halves keyed by half, `'colour'` and `'white'`.
	 * @param string $company  The company's name, for the title.
	 * @return array `ids` (the two attachment IDs keyed by half, 0 for a half not stored) and `failed`.
	 */
	private static function store_logos( $post_id, array $accepted, $company ) {
		$ids    = array(
			'colour' => 0,
			'white'  => 0,
		);
		$failed = false;
		$stem   = '' !== trim( (string) $company ) ? trim( (string) $company ) : (string) $post_id;

		foreach ( $accepted as $half => $one ) {
			$stored = WPCPM_Image_Upload::store(
				$one,
				// The whole of the file's name that a person chose: the rest is random.
				'sapp',
				0,
				'colour' === $half
					? sprintf(
						/* translators: %s: company name. */
						__( '%s logo (color)', 'wpcredits-program-manager' ),
						$stem
					)
					: sprintf(
						/* translators: %s: company name. */
						__( '%s logo (white)', 'wpcredits-program-manager' ),
						$stem
					),
				array(
					'private'        => true,
					'generated_name' => true,
				)
			);

			if ( is_wp_error( $stored ) ) {
				$failed = true;

				continue;
			}

			$ids[ $half ] = (int) $stored;
		}

		return array(
			'ids'    => $ids,
			'failed' => $failed,
		);
	}

	/**
	 * The two attachment IDs an application holds, 0 for a half it does not.
	 *
	 * @param int $post_id The application.
	 * @return array The two IDs keyed `'colour'` and `'white'`, 0 for a half it does not hold.
	 */
	public static function logos_of( $post_id ) {
		$stored = get_post_meta( (int) $post_id, self::META_LOGOS, true );
		$stored = is_array( $stored ) ? $stored : array();

		return array(
			'colour' => isset( $stored['colour'] ) ? (int) $stored['colour'] : 0,
			'white'  => isset( $stored['white'] ) ? (int) $stored['white'] : 0,
		);
	}

	/*
	 * Storage
	 * --------------------------------------------------------------------
	 */

	/**
	 * Store one submission and everything known about it.
	 *
	 * The words are written as slashed copies (`wp_slash()`): `wp_insert_post()` and post meta
	 * unslash what they are handed, and the answers and the browser's name were read unslashed,
	 * so a backslash in them would otherwise be gone.
	 *
	 * @param array  $values  Cleaned values, keyed by column name (`COL_*`).
	 * @param string $state   One of the `STATE_*` values.
	 * @param array  $signals Why it is in that state.
	 * @return int The post ID, or 0.
	 */
	private static function store( array $values, $state, array $signals ) {
		$name   = self::name_of( $values );
		$email  = self::email_of( $values );
		$fields = $values;

		foreach ( self::server_held() as $column ) {
			unset( $fields[ $column ] );
		}

		$post_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'   => self::POST_TYPE,
					'post_status' => 'private',
					// Nobody, always, and on purpose. The handler is on `admin_post_` as well as
					// `admin_post_nopriv_`, so a manager can post the form; core takes the author
					// it is given, and a row authored by a manager would read on every screen as
					// though they were the applicant. The applicant is the address on the row.
					// FANON-6 found this comment claiming the opposite of what the literal does.
					'post_author' => 0,
					'post_title'  => '' !== $name ? $name : __( 'Application with no name', 'wpcredits-program-manager' ),
				)
			),
			true
		);

		if ( is_wp_error( $post_id ) || ! $post_id ) {
			return 0;
		}

		$post_id = (int) $post_id;
		$specs   = self::fields();

		update_post_meta( $post_id, self::META_FIELDS, wp_slash( $fields ) );
		update_post_meta( $post_id, self::META_STATE, $state );
		update_post_meta( $post_id, self::META_REFERENCE, self::reference( $post_id ) );
		update_post_meta( $post_id, self::META_CONSENT, wp_slash( WPCPM_Form_Guard::consent_evidence( (string) $specs[ self::COL_CONSENT ]['label'] ) ) );
		update_post_meta( $post_id, self::META_SIGNALS, array_values( array_unique( $signals ) ) );
		update_post_meta( $post_id, self::META_EMAIL, '' !== $email ? wp_hash( mb_strtolower( $email ) ) : '' );
		update_post_meta(
			$post_id,
			self::META_LOGOS,
			array(
				'colour' => 0,
				'white'  => 0,
			)
		);

		self::add_event( $post_id, 'submitted', 0, '' );

		return $post_id;
	}

	/**
	 * Append one row to an application's event log.
	 *
	 * Repeating meta rather than one array, so two writes in the same second cannot lose each
	 * other's row. Written as a slashed copy, as `store()` writes, so a note keeps a backslash.
	 *
	 * @param int    $post_id Application post ID.
	 * @param string $event   What happened, as a short slug or phrase.
	 * @param int    $actor   Who did it; 0 for the applicant or the system.
	 * @param string $note    Free text, if the event carries any.
	 */
	public static function add_event( $post_id, $event, $actor = 0, $note = '' ) {
		add_post_meta(
			(int) $post_id,
			self::META_EVENT,
			wp_slash(
				array(
					'event' => sanitize_text_field( (string) $event ),
					'at'    => time(),
					'actor' => absint( $actor ),
					'note'  => sanitize_textarea_field( (string) $note ),
				)
			)
		);

		// The decision time is an index over the history (clean-up 1.98.1): Recently decided
		// sorts and bounds by it in one query instead of loading every decided row. The
		// history stays the record; the retention run keeps reading it.
		if ( in_array( (string) $event, array( self::EVENT_APPROVED, self::EVENT_REJECTED, self::EVENT_SPAM ), true ) ) {
			update_post_meta( (int) $post_id, self::META_DECIDED, time() );
		} elseif ( self::EVENT_REOPENED === (string) $event ) {
			delete_post_meta( (int) $post_id, self::META_DECIDED );
		}
	}

	/**
	 * Whether an open application already names this address or this company.
	 *
	 * Open means new, held or waiting for information. Compared on the hashed address and on
	 * the trimmed, lowercased name.
	 *
	 * The name comes from `META_FIELDS` and never from `post_title`. WordPress runs
	 * a title through kses on the way in for anybody without `unfiltered_html`, which every
	 * applicant is, so a company called "Smith & Jones" is stored as "Smith &amp; Jones" on the
	 * post and as the applicant wrote it in the meta: comparing titles would miss the duplicate
	 * of every company with an ampersand in its name.
	 *
	 * @param string $email The contact address.
	 * @param string $name  The company's name.
	 * @return bool
	 */
	private static function has_open_duplicate( $email, $name ) {
		$hash = '' !== $email ? wp_hash( mb_strtolower( $email ) ) : '';
		$key  = trim( mb_strtolower( $name ) );

		if ( '' === $hash && '' === $key ) {
			return false;
		}

		$open = array( self::STATE_NEW, self::STATE_HELD, self::STATE_INFO );

		// The address is asked of the database, one row at most, as a student's registration asks by its hash (Scan
		// release 2, FORM-21): a flood of open applications costs a sender nothing.
		if ( '' !== $hash && array() !== self::open_with_email( $open, $hash ) ) {
			return true;
		}

		// The name sits inside the stored answers, which no query can compare, so it is compared on the open
		// applications the queue card shows, the oldest QUEUE_MAX: the duplicate a manager can see beside it.
		if ( '' !== $key ) {
			foreach ( self::applications( $open, self::QUEUE_MAX ) as $application ) {
				if ( trim( mb_strtolower( self::name_of( self::fields_of( $application ) ) ) ) === $key ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * The index rows that already carry this company's name or website host.
	 *
	 * Against the store's own rows (spec 9.2): about thirty sponsors, which `rows()` reads in one
	 * query and holds for the rest of the request, so looking through all of them costs nothing
	 * a narrower search would save. The name is compared trimmed and lowercased on both sides:
	 * an applicant's spacing and capitals do not make a different company.
	 *
	 * @param string $name    The company's name.
	 * @param string $website The website, in any spelling.
	 * @return array Matching rows keyed by sponsor key, in the store's order.
	 */
	public static function index_matches( $name, $website ) {
		$key  = trim( mb_strtolower( (string) $name ) );
		$host = self::host_of( $website );
		$out  = array();

		if ( '' === $key && '' === $host ) {
			return $out;
		}

		foreach ( WPCPM_Sponsors_Index::rows() as $record => $row ) {
			$row_name = trim( mb_strtolower( (string) $row['name'] ) );
			$row_host = self::host_of( (string) $row['website'] );

			if ( ( '' !== $key && $row_name === $key ) || ( '' !== $host && $row_host === $host ) ) {
				$out[ $record ] = $row;
			}
		}

		return $out;
	}

	/**
	 * The host of a website, lowercased, with the scheme and a leading `www.` dropped.
	 *
	 * Many of the websites the migration carried over have no scheme, and people type them that
	 * way too, so a website is compared as the thing a person means by it rather than as the
	 * string they typed.
	 *
	 * @param string $url A website, in any spelling.
	 * @return string The host, or '' when there is none to be had.
	 */
	public static function host_of( $url ) {
		$url = trim( (string) $url );

		if ( '' === $url ) {
			return '';
		}

		if ( ! preg_match( '#^https?://#i', $url ) ) {
			$url = 'https://' . ltrim( $url, '/' );
		}

		$host = wp_parse_url( $url, PHP_URL_HOST );

		if ( ! is_string( $host ) || '' === $host ) {
			return '';
		}

		$host = strtolower( $host );

		return 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : $host;
	}

	/**
	 * The six states an application can be in.
	 *
	 * @return string[]
	 */
	public static function states() {
		return array(
			self::STATE_NEW,
			self::STATE_HELD,
			self::STATE_SPAM,
			self::STATE_INFO,
			self::STATE_APPROVED,
			self::STATE_REJECTED,
		);
	}

	/**
	 * The open application with this hashed address, as an ID, or none: one row at most.
	 *
	 * @param array  $states The open states.
	 * @param string $hash   `wp_hash()` of the lowercased address.
	 * @return int[]
	 */
	private static function open_with_email( array $states, $hash ) {
		return array_map(
			'intval',
			(array) get_posts(
				array(
					'post_type'   => self::POST_TYPE,
					'post_status' => 'private',
					'numberposts' => 1,
					'fields'      => 'ids',
					'meta_query'  => array(
						array(
							'key'     => self::META_STATE,
							'value'   => $states,
							'compare' => 'IN',
						),
						array(
							'key'     => self::META_EMAIL,
							'value'   => (string) $hash,
							'compare' => '=',
						),
					),
				)
			)
		);
	}

	/**
	 * The applications in one of the given states, oldest first, as many as the limit allows (Scan release 2, SPA-06),
	 * the institution queue's own reading.
	 *
	 * @param array $states States to include.
	 * @param int   $limit  Most rows to read, or 0 for every one of them.
	 * @return WP_Post[]
	 */
	public static function applications( $states, $limit = 0 ) {
		$found = array();

		foreach ( self::query( $states, 'all', (int) $limit ) as $post ) {
			if ( $post instanceof WP_Post ) {
				$found[] = $post;
			}
		}

		return $found;
	}

	/**
	 * The decided applications, newest decision first, bounded.
	 *
	 * @param int $limit Most rows to read.
	 * @return WP_Post[]
	 */
	public static function decided_posts( $limit ) {
		$found = array();

		foreach ( (array) get_posts(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'private',
				'numberposts' => max( 1, (int) $limit ),
				'meta_key'    => self::META_DECIDED,
				// The ID breaks the tie in the query as well as in the sort below, so the
				// window the bound cuts is the same one on every load: a sort can only arrange
				// the rows the query returned, and a tie straddling the bound was left to
				// whatever order MySQL felt like (the clean-up release parked this as P1).
				'orderby'     => array(
					'meta_value_num' => 'DESC',
					'ID'             => 'DESC',
				),
				'meta_query'  => array(
					array(
						'key'     => self::META_STATE,
						'value'   => self::decided_states(),
						'compare' => 'IN',
					),
				),
			)
		) as $post ) {
			if ( $post instanceof WP_Post ) {
				$found[] = $post;
			}
		}

		// Two decisions in one second tie on the meta, and MySQL promises nothing about the
		// order of a tie: the ID breaks it, newest first, as the list did before it was
		// bounded. The window fetched is small, so the sort costs nothing;
		// the one case it cannot settle is a tie straddling the bound itself, which needs
		// two decisions in the same second at the fifty-first row.
		usort(
			$found,
			static function ( WP_Post $a, WP_Post $b ) {
				$difference = (int) get_post_meta( (int) $b->ID, self::META_DECIDED, true ) - (int) get_post_meta( (int) $a->ID, self::META_DECIDED, true );

				return 0 !== $difference ? $difference : ( (int) $b->ID - (int) $a->ID );
			}
		);

		return $found;
	}

	/**
	 * Stamp the decision time on every decided row that predates the meta, once.
	 *
	 * Runs on the first admin page after the upgrade to 1.98.1 and never again; on the live
	 * site of that day no decided row existed, but the code does not know that.
	 */
	public static function maybe_backfill_decided() {
		if ( get_option( self::OPT_BACKFILL ) ) {
			return;
		}

		foreach ( self::applications( self::decided_states() ) as $post ) {
			if ( '' === (string) get_post_meta( (int) $post->ID, self::META_DECIDED, true ) ) {
				update_post_meta( (int) $post->ID, self::META_DECIDED, self::decided_at( $post ) );
			}
		}

		update_option( self::OPT_BACKFILL, 1, false );
	}

	/**
	 * How many applications are waiting for somebody, read as IDs. Under a limit it is the menu
	 * bubble's number; with none it is every one of them, the Administrator Dashboard's count of
	 * the queue, which agrees with the Sponsors screen's applications card.
	 *
	 * @param int $limit Most rows to count, or 0 for every one of them.
	 * @return int
	 */
	public static function pending_count( $limit = 0 ) {
		return count( self::query( array( self::STATE_NEW, self::STATE_HELD, self::STATE_INFO ), 'ids', $limit ) );
	}

	/**
	 * The IDs of the applications in some states, oldest first: no post and no meta is read.
	 *
	 * @param string[] $states States to include.
	 * @return int[]
	 */
	public static function application_ids( $states ) {
		return array_map( 'intval', self::query( $states, 'ids' ) );
	}

	/**
	 * The query behind both of the above.
	 *
	 * @param array  $states States to include; anything that is not a state is dropped.
	 * @param string $fields `all` for posts, `ids` for IDs.
	 * @param int    $limit  Most rows to read, or 0 for every one of them.
	 * @return array
	 */
	private static function query( $states, $fields, $limit = 0 ) {
		$wanted = array();

		foreach ( (array) $states as $state ) {
			$state = sanitize_key( $state );

			if ( in_array( $state, self::states(), true ) && ! in_array( $state, $wanted, true ) ) {
				$wanted[] = $state;
			}
		}

		// No states means no rows, and never every row.
		if ( empty( $wanted ) ) {
			return array();
		}

		// Oldest first, and by ID within one second, so every read of the open applications, the
		// queue's, the Administrator Dashboard card's and an opened application's place, comes back
		// in one order: a tie the order left open could put one application on both sides of the
		// card's window, or on neither.
		return (array) get_posts(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'private',
				'numberposts' => $limit > 0 ? (int) $limit : -1,
				'orderby'     => array(
					'date' => 'ASC',
					'ID'   => 'ASC',
				),
				'fields'      => 'ids' === $fields ? 'ids' : '',
				'meta_query'  => array(
					array(
						'key'     => self::META_STATE,
						'value'   => $wanted,
						'compare' => 'IN',
					),
				),
			)
		);
	}

	/**
	 * One application's reference, as it is quoted in mail and on the queue.
	 *
	 * Derived from the post ID rather than counted, because a counter needs a lock and this
	 * needs neither. Not a secret and not a key to anything.
	 *
	 * @param int $post_id Application post ID.
	 * @return string
	 */
	public static function reference( $post_id ) {
		$post = get_post( (int) $post_id );
		$date = $post instanceof WP_Post ? (string) $post->post_date : '';
		$year = '' !== $date ? substr( $date, 0, 4 ) : wp_date( 'Y' );

		return sprintf( 'SAPP-%1$s-%2$04d', $year, (int) $post_id );
	}

	/*
	 * The stash, and the redirect it travels in
	 * --------------------------------------------------------------------
	 */

	/**
	 * The form as `WPCPM_Form_Stash` needs it described (clean-up 1.98.1).
	 *
	 * @return array
	 */
	private static function stash_form() {
		return array(
			'url'           => self::page_url(),
			'outcomes'      => array_keys( self::outcomes() ),
			'query_outcome' => self::QUERY_OUTCOME,
			'query_stash'   => self::QUERY_STASH,
			'prefix'        => self::TRANSIENT_PREFIX,
			'minutes'       => self::TRANSIENT_MINUTES,
			// A confirmation is read, not taken (1.123.58, FORM-06): a reload or a return through
			// history within its minutes draws it again, reference included.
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
		$raw = isset( $posted[ self::form_key( self::COL_CONSENT ) ] ) ? $posted[ self::form_key( self::COL_CONSENT ) ] : '';

		return true === self::clean( self::COL_CONSENT, $raw )['value'];
	}

	/**
	 * Redirect back with the outcome, the stash behind a transient: `WPCPM_Form_Stash::bounce()`.
	 *
	 * @param string $outcome One of `outcomes()`, or `sent` / `sent-quiet`.
	 * @param array  $stash   What the page needs to draw: values, problems, a reference.
	 */
	private static function bounce( $outcome, array $stash = array() ) {
		// A press that claimed its token and stored nothing forgets the token's record, so a second
		// press of it answers `stale` with its own answers rather than waiting for a row.
		if ( '' !== self::$dwell ) {
			WPCPM_Form_Guard::bounced( self::$dwell );

			self::$dwell = '';
		}

		// A file chosen for a form that comes back is not kept by any browser, so each one chosen is
		// asked for again at its control, whatever the form came back for (1.123.58, FORM-13). Not
		// on a refusal that keeps nothing and draws no form, `busy` and `busy-unkept`.
		if ( in_array( (string) $outcome, array( 'again', 'expired', 'stale', 'busy-kept', 'lost' ), true ) ) {
			foreach ( self::logo_fields() as $field ) {
				if ( '' !== self::uploaded( $field )['name'] ) {
					$stash['problems'][ $field ] = 'file_again';
				}
			}
		}

		// A form drawn again keeps the consent tick its sender gave, with the other answers
		// (1.123.58, trial T2). Only a stash carrying answers draws the form.
		if ( self::$ticked && array_key_exists( 'values', $stash ) && is_array( $stash['values'] ) ) {
			$stash['values'][ self::COL_CONSENT ] = true;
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
	 * Answer the second press of a token (1.123.58, FORM-04): wait for the row the first press
	 * stores and bounce to its own confirmation, its reference included, as the first press was
	 * answered; with no row, the first press bounced, and this one is `stale`, with its answers.
	 * Nothing is stored for it, and no file of it is read.
	 *
	 * @param string $key    The token's key.
	 * @param array  $posted The posted answers, keyed by form key, unslashed.
	 */
	private static function answer_second_press( $key, array $posted ) {
		// Twelve reads, about six seconds, where the other forms wait six: the first press
		// re-encodes two images before its row exists.
		$row  = WPCPM_Form_Guard::wait_for_row( $key, 12 );
		$post = $row ? get_post( $row ) : null;

		if ( $post instanceof WP_Post && self::POST_TYPE === $post->post_type ) {
			$fields  = get_post_meta( $row, self::META_FIELDS, true );
			$signals = self::signals_of( $post );
			$quiet   = self::STATE_SPAM !== (string) get_post_meta( $row, self::META_STATE, true ) && array() !== array_intersect( array( 'mail-failed', 'mail-ceiling' ), $signals );

			self::bounce(
				$quiet ? 'sent-quiet' : 'sent',
				array(
					'reference' => self::reference_of( $post ),
					'email'     => self::email_of( is_array( $fields ) ? $fields : array() ),
				)
			);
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
	 * Read the stash this request carries: `WPCPM_Form_Stash::read()`.
	 *
	 * @return array
	 */
	private static function read_stash() {
		return WPCPM_Form_Stash::read( self::stash_form() );
	}

	/*
	 * Mail
	 * --------------------------------------------------------------------
	 */

	/**
	 * Where the manager's queue opens one application: the Sponsors screen's until that screen has moved, then the
	 * application's own place in its card on the Administrator Dashboard.
	 *
	 * @param int $post_id Application post ID.
	 * @return string
	 */
	public static function queue_url( $post_id ) {
		return WPCPM_Admin_Redirects::sponsors( '', array( self::QUERY_QUEUE => (int) $post_id ) );
	}

	/**
	 * Acknowledge the application to the applicant.
	 *
	 * Through `WPCPM_Mail::send_to()`, the single exit for all plugin mail. No link to confirm
	 * the address: the manager's compliance check is the human contact.
	 *
	 * @param int $post_id Application post ID.
	 * @return bool Whether the message was handed off.
	 */
	private static function mail_applicant( $post_id ) {
		$fields = get_post_meta( $post_id, self::META_FIELDS, true );
		$fields = is_array( $fields ) ? $fields : array();
		$email  = self::email_of( $fields );

		if ( ! is_email( $email ) ) {
			return false;
		}

		$post      = get_post( $post_id );
		$name      = self::stored_name( $post );
		$reference = (string) get_post_meta( $post_id, self::META_REFERENCE, true );
		$site      = WPCPM_Mail::site_name();

		// A row the day's degrade held read none of the logo files it came with (FANON-3), and
		// the company is the only one who can send them again: saying so here is the difference
		// between a logo that arrives after approval and one nobody ever asks for.
		$skipped = in_array( 'files-skipped', (array) get_post_meta( $post_id, self::META_SIGNALS, true ), true );
		$id      = $skipped ? self::MAIL_APPLIED_NO_LOGO : self::MAIL_APPLIED;

		$build = static function () use ( $id, $site, $name, $reference, $email ) {
			return WPCPM_Mail_Templates::mail(
				$id,
				array(
					'site_name'       => $site,
					'company_name'    => $name,
					'reference'       => $reference,
					'applicant_email' => $email,
				)
			);
		};

		return WPCPM_Mail::send_to( $email, $id, $build );
	}

	/**
	 * Tell the program managers there is something on the queue.
	 *
	 * Facts and a link, and none of the applicant's own writing. Through the sponsors module's
	 * own setting, `sponsor_notify`, with every manager as the fallback: a new application has no
	 * assigned manager yet.
	 *
	 * @param int $post_id Application post ID.
	 * @return int How many managers were told.
	 */
	private static function mail_managers( $post_id ) {
		$fields = get_post_meta( $post_id, self::META_FIELDS, true );
		$fields = is_array( $fields ) ? $fields : array();
		$post   = get_post( $post_id );

		$name    = self::stored_name( $post );
		$website = self::website_of( $fields );
		$person  = isset( $fields[ self::COL_PERSON ] ) ? (string) $fields[ self::COL_PERSON ] : '';
		$email   = self::email_of( $fields );
		$link    = self::queue_url( $post_id );
		$site    = WPCPM_Mail::site_name();

		$build = static function () use ( $site, $name, $website, $person, $email, $link ) {
			return WPCPM_Mail_Templates::mail(
				self::MAIL_MANAGERS,
				array(
					'site_name'     => $site,
					'company_name'  => $name,
					'website'       => $website,
					'contact_name'  => $person,
					'contact_email' => $email,
					'queue_link'    => $link,
				)
			);
		};

		return WPCPM_Institutions::notify_managers( self::MAIL_MANAGERS, $build, 'sponsor_notify' );
	}

	/*
	 * The queue: states, labels, messages
	 * --------------------------------------------------------------------
	 */

	/**
	 * The three states that put an application in front of a manager.
	 *
	 * `held` is in the list on purpose: a submission the checks degraded is one nobody was
	 * told about, so if it is not in front of a manager nobody ever sees it.
	 *
	 * @return string[]
	 */
	public static function open_states() {
		return array( self::STATE_NEW, self::STATE_HELD, self::STATE_INFO );
	}

	/**
	 * The three states somebody has decided: spam, rejected and approved.
	 *
	 * Derived from the other two lists rather than written out again, so a seventh state
	 * cannot be added to `states()` and quietly appear in neither the queue nor the list
	 * under it. The same three `purgeable_states()` names, which is not a coincidence and is
	 * not a reason to share one list: what may be deleted and what has been decided answer
	 * different questions and can part company.
	 *
	 * @return string[]
	 */
	public static function decided_states() {
		return array_values( array_diff( self::states(), self::open_states() ) );
	}

	/**
	 * The states a manager may put back to `new`.
	 *
	 * Never `approved`: approval created a record and an account, and reopening would offer
	 * Approve on a row that has already had it.
	 *
	 * @return string[]
	 */
	public static function reopen_states() {
		return array( self::STATE_HELD, self::STATE_INFO, self::STATE_SPAM, self::STATE_REJECTED );
	}

	/**
	 * The states a manager may delete by hand.
	 *
	 * The three decided ones, and never an open one: an application waiting for a decision is
	 * somebody's unanswered letter, and Delete for good next to it would be one misclick from
	 * losing it. The retention run reads its own list and keeps a held row for as long as a
	 * rejected one before removing it (`purge()`, FANON-3), which is a rule about age and not
	 * a button.
	 *
	 * @return string[]
	 */
	public static function purgeable_states() {
		return array( self::STATE_SPAM, self::STATE_REJECTED, self::STATE_APPROVED );
	}

	/**
	 * A state in the words the screens use for it.
	 *
	 * @param string $state An application state.
	 * @return string
	 */
	public static function state_label( $state ) {
		$labels = array(
			self::STATE_NEW      => __( 'new', 'wpcredits-program-manager' ),
			self::STATE_HELD     => __( 'held by the anti-spam checks', 'wpcredits-program-manager' ),
			self::STATE_INFO     => __( 'waiting on the applicant', 'wpcredits-program-manager' ),
			self::STATE_SPAM     => __( 'marked as spam', 'wpcredits-program-manager' ),
			self::STATE_REJECTED => __( 'rejected', 'wpcredits-program-manager' ),
			self::STATE_APPROVED => __( 'approved', 'wpcredits-program-manager' ),
		);

		return isset( $labels[ $state ] ) ? $labels[ $state ] : (string) $state;
	}

	/**
	 * The outcomes a decision can flash, in the manager's words.
	 *
	 * Merged into `WPCPM_Sponsors::messages()` for the Sponsors screen and into the
	 * Administrator Dashboard's own map, so one sentence serves both surfaces.
	 *
	 * Side-effect free, deliberately: this map is built by anything that wants any
	 * of its sentences, including `WPCPM_Sponsor_Approval::status_sentence()` in the middle of
	 * a POST, and reading the one-shot detail here meant the first of those callers took it and
	 * the manager read the sentence without it. `sentence_for()` resolves the detail instead,
	 * where one status is being printed.
	 *
	 * @return array<string, array{0: string, 1: string}> Status to notice class and sentence.
	 */
	public static function manager_messages() {
		return array(
			'sapp-approved'     => array( 'success', __( 'The application is approved. The sponsor record, the account, the category, the logo and the first offer are in place, and the welcome is queued.', 'wpcredits-program-manager' ) ),
			'sapp-info'         => array( 'success', __( 'The question was sent, with your address to reply to. The application waits on the applicant.', 'wpcredits-program-manager' ) ),
			'sapp-rejected'     => array( 'success', __( 'The application is rejected. The applicant got a short acknowledgement with no reason in it; your note stays on this site.', 'wpcredits-program-manager' ) ),
			'sapp-spam'         => array( 'success', __( 'The application is marked as spam. Nothing was sent to the address on it.', 'wpcredits-program-manager' ) ),
			'sapp-reject-quiet' => array( 'warning', __( 'The application is rejected. No acknowledgement could be sent: the application has no usable address, or the mail host refused the message.', 'wpcredits-program-manager' ) ),
			'sapp-reopened'     => array( 'success', __( 'The application is back in the queue.', 'wpcredits-program-manager' ) ),
			'sapp-purged'       => array( 'success', __( 'The application was deleted for good, and its logo files went with it. Only its reference and the date are kept.', 'wpcredits-program-manager' ) ),
			'sapp-purged-kept'  => array( 'success', __( 'The application was deleted for good. Its logo files stay in the Media Library as the sponsor\'s logo. Only its reference and the date are kept.', 'wpcredits-program-manager' ) ),
			'sapp-unknown'      => array( 'error', __( 'There is no sponsor application with that ID.', 'wpcredits-program-manager' ) ),
			'sapp-state'        => array( 'error', __( 'That application is not in a state this decision applies to. Reload the page to see where it got to.', 'wpcredits-program-manager' ) ),
			'sapp-half-done'    => array( 'error', __( 'This application\'s approval is half done: a sponsor record already exists for it. Press Approve again to finish, then decide what you like.', 'wpcredits-program-manager' ) ),
			'sapp-question'     => array( 'error', __( 'Nothing was sent. The question has to be at least 10 characters: it is the whole of what the applicant is told.', 'wpcredits-program-manager' ) ),
			/* translators: %s: the longest question allowed, in characters. */
			'sapp-too-long'     => array( 'error', sprintf( __( 'Nothing was sent. The question is longer than %s characters: shorten it and send it again.', 'wpcredits-program-manager' ), number_format_i18n( self::MAX_NOTE ) ) ),
			'sapp-loss'         => array( 'error', WPCPM_Typed_Text::loss_message( self::question_label(), 'send' ) ),
			'sapp-reason-loss'  => array( 'error', WPCPM_Typed_Text::loss_message( self::reason_label(), 'reject' ) ),
			/* translators: %s: the longest reason allowed, in characters. */
			'sapp-reason-long'  => array( 'error', sprintf( __( 'Nothing was rejected. The reason is longer than %s characters: shorten it and reject the application again.', 'wpcredits-program-manager' ), number_format_i18n( self::MAX_NOTE ) ) ),
			'sapp-no-email'     => array( 'error', __( 'That application holds no address WordPress can write to.', 'wpcredits-program-manager' ) ),
			'sapp-not-sent'     => array( 'error', __( 'The message could not be handed off, so the application was left as it was. The Email log, under Emails on the Administrator Dashboard, says why.', 'wpcredits-program-manager' ) ),
			'sapp-busy'         => array( 'error', __( 'That application is being approved right now. Give it a minute, then look at it again.', 'wpcredits-program-manager' ) ),
			'sapp-incomplete'   => array( 'error', __( 'That application holds no company name or no address, so there is nothing to create a record from.', 'wpcredits-program-manager' ) ),
			'sapp-record'       => array( 'error', __( 'The sponsor record could not be saved just now. Press Approve again in a moment.', 'wpcredits-program-manager' ) ),
			'sapp-account'      => array( 'error', __( 'The sponsor record was created, but the account could not be made. Press Approve again once the problem is fixed.', 'wpcredits-program-manager' ) ),
			'account-conflict'  => array( 'error', WPCPM_Admin_Redirects::sponsors_moved() ? __( 'Nothing was approved. The contact address already belongs to an account on this site, so approving would hand that person a sponsor\'s dashboard. Ask the company for another address. If the company is already a sponsor here, open it under All sponsors and use Add this person under Accounts.', 'wpcredits-program-manager' ) : __( 'Nothing was approved. The contact address already belongs to an account on this site, so approving would hand that person a sponsor\'s dashboard. Ask the company for another address, or, if the company is already a sponsor here, attach the existing account on purpose from Manage accounts on the Sponsors screen\'s Accounts tab.', 'wpcredits-program-manager' ) ),
			'category-failed'   => array( 'error', __( 'The record and the account are made, but the Sponsors category could not be. Press Approve again to finish: neither the record nor the account will be made a second time.', 'wpcredits-program-manager' ) ),
			'sapp-failed'       => array( 'error', __( 'The approval did not land. What did land is stamped on the application, and pressing Approve again completes the rest.', 'wpcredits-program-manager' ) ),
			'sapp-purge-failed' => array( 'error', __( 'The application could not be deleted.', 'wpcredits-program-manager' ) ),
		);
	}

	/**
	 * One status's sentence as the reader gets it, with whatever detail its refusal carried.
	 *
	 * Called where a notice is printed and nowhere else, because the detail is one-shot: the
	 * Sponsors screen through `WPCPM_Sponsors::notice_sentence()`, the Administrator Dashboard
	 * in `render_messages()`. Before the S5 review this lived in `manager_messages()`, so every
	 * caller of that map took the flash - `WPCPM_Sponsor_Approval::status_sentence()` reads the
	 * map mid-POST to name a provisioning refusal, and took the detail of the very refusal it
	 * was naming, leaving the manager the sentence without it.
	 *
	 * A status that carries no detail gets its own sentence back untouched.
	 *
	 * @param string $status   The status being printed.
	 * @param string $sentence Its sentence from `manager_messages()`.
	 * @return string
	 */
	public static function sentence_for( $status, $sentence ) {
		$detail = self::carried_detail( (string) $status );

		if ( '' === $detail || 'sapp-account' !== (string) $status ) {
			return (string) $sentence;
		}

		return sprintf(
			/* translators: %s: why the account step failed, from WordPress or the provisioning path. */
			__( 'The sponsor record was created, but the account could not be made. The site said: %s Press Approve again once that is fixed.', 'wpcredits-program-manager' ),
			$detail
		);
	}

	/**
	 * The detail a refusal carried, if it was carried for this exact status.
	 *
	 * One shot, and tagged: `leave()` flashes a status and a detail together on the one
	 * redirect that follows a decision, and this takes them together too, so a detail meant
	 * for one outcome can never surface behind a later, unrelated status that carried none of
	 * its own. Taken whichever status is being printed, and discarded when it is not the one
	 * the detail was tagged to: that detail belonged to a notice that has already been drawn or
	 * to a redirect nobody followed, and leaving it behind would surface it later.
	 *
	 * `sentence_for()` is its one caller, so it runs once, where a notice is printed.
	 *
	 * @param string $status The status this sentence is being built for.
	 * @return string
	 */
	private static function carried_detail( $status ) {
		$carried = WPCPM_Flash::take( self::FLASH_DETAIL );

		if ( ! is_array( $carried ) || ! isset( $carried['status'], $carried['detail'] ) || (string) $status !== (string) $carried['status'] ) {
			return '';
		}

		return trim( (string) $carried['detail'] );
	}

	/**
	 * Which outcome a refused approval gets.
	 *
	 * Mapped rather than passed through: an approval's `WP_Error` message is written for the
	 * caller, and what a manager needs is the sentence that says what to do next. A code nobody
	 * can act on falls through to "it did not land".
	 *
	 * @param string $code The `WP_Error` code from `WPCPM_Sponsor_Approval::approve()`.
	 * @return string A key of `manager_messages()`.
	 */
	public static function approval_outcome( $code ) {
		$outcomes = array(
			'wpcpm_sapp_unknown'  => 'sapp-unknown',
			'wpcpm_sapp_state'    => 'sapp-state',
			'wpcpm_sapp_busy'     => 'sapp-busy',
			'wpcpm_sapp_fields'   => 'sapp-incomplete',
			'wpcpm_sapp_no_email' => 'sapp-incomplete',
			'wpcpm_sapp_name'     => 'sapp-incomplete',
			'wpcpm_sapp_conflict' => 'account-conflict',
			'wpcpm_sapp_record'   => 'sapp-record',
			'wpcpm_sapp_account'  => 'sapp-account',
			'wpcpm_sapp_category' => 'category-failed',
		);

		return isset( $outcomes[ (string) $code ] ) ? $outcomes[ (string) $code ] : 'sapp-failed';
	}

	/*
	 * Reading one application
	 * --------------------------------------------------------------------
	 */

	/**
	 * The application a handler was posted for, or null when it is not one of ours.
	 *
	 * The post type is checked and not only the ID: `admin-post.php` takes whatever number is
	 * posted, and a handler that trusted it would set an application state on a page.
	 *
	 * @param int $application_id Post ID.
	 * @return WP_Post|null
	 */
	public static function application( $application_id ) {
		$post = get_post( (int) $application_id );

		if ( ! $post instanceof WP_Post || self::POST_TYPE !== $post->post_type ) {
			return null;
		}

		return $post;
	}

	/**
	 * One application's state.
	 *
	 * @param WP_Post $post The application.
	 * @return string
	 */
	public static function state_of( WP_Post $post ) {
		return (string) get_post_meta( (int) $post->ID, self::META_STATE, true );
	}

	/**
	 * The answers as they were stored, keyed by column name (`COL_*`).
	 *
	 * @param WP_Post $post The application.
	 * @return array
	 */
	public static function fields_of( WP_Post $post ) {
		$fields = get_post_meta( (int) $post->ID, self::META_FIELDS, true );

		return is_array( $fields ) ? $fields : array();
	}

	/**
	 * The company's name as the applicant wrote it (`stored_name()`): what the test box beside
	 * Approve and the public feed's counts read it by (1.123.23).
	 *
	 * @param WP_Post $post The application.
	 * @return string
	 */
	public static function name_of_post( WP_Post $post ) {
		return self::stored_name( $post );
	}

	/**
	 * The address the applicant gave, or '' when there is not a usable one.
	 *
	 * @param WP_Post $post The application.
	 * @return string
	 */
	public static function email_of_post( WP_Post $post ) {
		return sanitize_email( self::email_of( self::fields_of( $post ) ) );
	}

	/**
	 * One application's reference, the stored one first.
	 *
	 * @param WP_Post $post The application.
	 * @return string
	 */
	public static function reference_of( WP_Post $post ) {
		$stored = (string) get_post_meta( (int) $post->ID, self::META_REFERENCE, true );

		return '' !== $stored ? $stored : self::reference( (int) $post->ID );
	}

	/**
	 * The signals recorded against one application.
	 *
	 * @param WP_Post $post The application.
	 * @return string[]
	 */
	public static function signals_of( WP_Post $post ) {
		$stored = get_post_meta( (int) $post->ID, self::META_SIGNALS, true );

		if ( ! is_array( $stored ) ) {
			return array();
		}

		return array_values( array_unique( array_filter( array_map( 'strval', $stored ), 'strlen' ) ) );
	}

	/*
	 * The six decisions
	 * --------------------------------------------------------------------
	 */

	/**
	 * What every decision does first: the capability, the nonce keyed to the application, the post.
	 *
	 * In that order and never another. The capability before the nonce, so somebody without it
	 * meets a refusal rather than a nonce screen; the nonce before the post is read, so nothing
	 * is looked up on the strength of a number anybody can post.
	 *
	 * @param string $action The decision's action, which keys the nonce.
	 * @return WP_Post The application.
	 */
	private static function begin( $action ) {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		$application_id = WPCPM_Request::posted_id( self::FIELD_APPLICATION );

		check_admin_referer( $action . '_' . $application_id );

		$post = self::application( $application_id );

		if ( null === $post ) {
			self::leave( 'sapp-unknown' );
		}

		return $post;
	}

	/**
	 * Approve one application: the record, the account, the category, the logo, the offer.
	 *
	 * The work lives in `WPCPM_Sponsor_Approval`, because it is ordered steps with a lock
	 * around them and the first of them mints the record.
	 */
	public static function handle_approve() {
		$post = self::begin( self::ACTION_APPROVE );

		if ( ! in_array( self::state_of( $post ), self::open_states(), true ) ) {
			self::leave( 'sapp-state' );
		}

		// The box beside Approve (1.123.18): ticked, the record is a test sponsor, never listed publicly.
		$result = WPCPM_Sponsor_Approval::approve( (int) $post->ID, get_current_user_id(), '1' === WPCPM_Request::posted_text( 'wpcpm_test', '' ) );

		if ( is_wp_error( $result ) ) {
			// The detail travels with the status, tagged to it, so `sentence_for()` can print
			// what actually happened instead of a canned sentence that may no longer describe it.
			self::leave( self::approval_outcome( $result->get_error_code() ), $result->get_error_message() );
		}

		self::leave( 'sapp-approved' );
	}

	/**
	 * Ask the applicant a question and park the application until they answer.
	 *
	 * The state moves only if the message left: `info` is this queue's word for "asked, and
	 * waiting on them", and writing it after a send that failed would put an application in
	 * front of the next manager as one somebody is already waiting on.
	 *
	 * A question refused for its own words, one the cleaner would take words from, one too short
	 * or one too long, comes back to its form as it was typed (`WPCPM_Typed_Text::keep_box()`), and
	 * a press on the Sponsors screen lands on the opened application, where that form is.
	 */
	public static function handle_info() {
		$post = self::begin( self::ACTION_INFO );
		$form = WPCPM_Typed_Text::box_form( self::TYPED_QUESTION, $post->ID );

		// What an earlier refusal of this form kept is stale once the form is posted again.
		WPCPM_Typed_Text::forget( $form );

		if ( ! in_array( self::state_of( $post ), self::open_states(), true ) ) {
			self::leave( 'sapp-state' );
		}

		$typed    = WPCPM_Request::posted_raw( 'wpcpm_question' );
		$question = self::posted_note( 'wpcpm_question' );

		// A question the cleaner would take words from is refused before anything is sent or
		// written: it would reach the applicant missing them without a word said.
		if ( WPCPM_Typed_Text::cleaner_loses( $typed, 'lines' ) ) {
			WPCPM_Typed_Text::keep_box( $form, 'question', $typed, self::MAX_NOTE );
			self::leave( 'sapp-loss', '', (int) $post->ID );
		}

		// Counted on what the manager typed, as the box counts it (`WPCPM_Typed_Text::box_length()`):
		// past the loss check, the typing and what the cleaner keeps hold the same words, and only the
		// typing tells an entity typed out from one the cleaner wrote. Refused rather than cut on both
		// sides, because the question is the whole of what the applicant is told.
		$length = WPCPM_Typed_Text::box_length( $typed );

		if ( $length < self::MIN_NOTE ) {
			WPCPM_Typed_Text::keep_box( $form, 'question', $typed, self::MAX_NOTE );
			self::leave( 'sapp-question', '', (int) $post->ID );
		}

		if ( $length > self::MAX_NOTE ) {
			WPCPM_Typed_Text::keep_box( $form, 'question', $typed, self::MAX_NOTE );
			self::leave( 'sapp-too-long', '', (int) $post->ID );
		}

		$email = self::email_of_post( $post );

		if ( ! is_email( $email ) ) {
			self::leave( 'sapp-no-email' );
		}

		$manager   = wp_get_current_user();
		$site      = WPCPM_Mail::site_name();
		$reference = self::reference_of( $post );
		// A mail is plain text, so the question is read back to what was typed: the applicant
		// reads "<" and "&", never `&lt;` and `&amp;`. It is handed over as stored, and read back
		// once, as every value is (`WPCPM_Mail_Templates::fill()`). The history keeps it as stored.
		// The subject carries no typed text.
		$said = (string) $question;

		$build = static function () use ( $site, $reference, $said, $manager ) {
			return WPCPM_Mail_Templates::mail(
				self::MAIL_INFO,
				array(
					'site_name' => $site,
					'reference' => $reference,
					'question'  => $said,
				),
				array( 'headers' => WPCPM_Mail::reply_to( $manager ) )
			);
		};

		if ( ! WPCPM_Mail::send_to( $email, self::MAIL_INFO, $build ) ) {
			self::leave( 'sapp-not-sent' );
		}

		update_post_meta( (int) $post->ID, self::META_STATE, self::STATE_INFO );
		self::record_event( (int) $post->ID, self::EVENT_INFO, $question );

		self::leave( 'sapp-info' );
	}

	/**
	 * Reject one application, and tell the applicant nothing but that it was decided.
	 *
	 * The acknowledgement carries no reason: a reason written for a colleague
	 * reads differently to the person it is about, and the program has no obligation to give
	 * one. The manager's reason stays on the application's own history.
	 *
	 * A half-done approval is refused: rejecting one would send the applicant the
	 * neutral decline while a sponsor record with Status Approved, an index row and possibly
	 * an account with a membership already stood for them.
	 *
	 * The reason is optional and never sent anywhere, and it is measured as the question is: a
	 * reason the cleaner would take words from, or one over `MAX_NOTE` as typed, is refused before
	 * anything is sent or written, rather than kept short, and the form gets back what was typed.
	 */
	public static function handle_reject() {
		$post = self::begin( self::ACTION_REJECT );
		$form = WPCPM_Typed_Text::box_form( self::TYPED_REASON, $post->ID );

		// What an earlier refusal of this form kept is stale once the form is posted again.
		WPCPM_Typed_Text::forget( $form );

		if ( ! in_array( self::state_of( $post ), self::open_states(), true ) ) {
			self::leave( 'sapp-state' );
		}

		if ( self::half_done( (int) $post->ID ) ) {
			self::leave( 'sapp-half-done' );
		}

		$typed  = WPCPM_Request::posted_raw( 'wpcpm_reason' );
		$reason = self::posted_note( 'wpcpm_reason' );

		// Kept on the history for the next manager: one the cleaner would take words from would be
		// kept missing them without a word said.
		if ( WPCPM_Typed_Text::cleaner_loses( $typed, 'lines' ) ) {
			WPCPM_Typed_Text::keep_box( $form, 'reason', $typed, self::MAX_NOTE );
			self::leave( 'sapp-reason-loss', '', (int) $post->ID );
		}

		// Counted on what was typed, as the question is, and refused rather than cut: a reason cut
		// short reaches the next manager missing its end.
		if ( WPCPM_Typed_Text::box_length( $typed ) > self::MAX_NOTE ) {
			WPCPM_Typed_Text::keep_box( $form, 'reason', $typed, self::MAX_NOTE );
			self::leave( 'sapp-reason-long', '', (int) $post->ID );
		}

		$email = self::email_of_post( $post );
		$site  = WPCPM_Mail::site_name();

		// The reason is deliberately not captured by this closure. Keeping it out of the
		// builder's scope is what stops a later edit reaching for it "just for the subject".
		$build = static function () use ( $site ) {
			return WPCPM_Mail_Templates::mail( self::MAIL_DECLINED, array( 'site_name' => $site ) );
		};

		// What the send did is told, as on the Institutions screen: an application with no usable address, or a mail host
		// that refused, wrote to nobody.
		$sent = is_email( $email ) && WPCPM_Mail::send_to( $email, self::MAIL_DECLINED, $build );

		update_post_meta( (int) $post->ID, self::META_STATE, self::STATE_REJECTED );
		self::record_event( (int) $post->ID, self::EVENT_REJECTED, $reason );

		self::leave( $sent ? 'sapp-rejected' : 'sapp-reject-quiet' );
	}

	/**
	 * Mark one application as spam, and send nothing at all.
	 *
	 * Not a quieter rejection: the address on a spam submission is forged or is somebody
	 * else's. The row stays until the retention run removes it, so the decision can be undone
	 * by a manager who disagrees.
	 *
	 * A half-done approval is refused, as it is in `handle_reject()`: the record
	 * that already stands for the company is not something a spam mark takes back.
	 */
	public static function handle_spam() {
		$post = self::begin( self::ACTION_SPAM );

		if ( ! in_array( self::state_of( $post ), self::open_states(), true ) ) {
			self::leave( 'sapp-state' );
		}

		if ( self::half_done( (int) $post->ID ) ) {
			self::leave( 'sapp-half-done' );
		}

		update_post_meta( (int) $post->ID, self::META_STATE, self::STATE_SPAM );
		self::record_event( (int) $post->ID, self::EVENT_SPAM, '' );

		self::leave( 'sapp-spam' );
	}

	/**
	 * Put a decided application back in the queue.
	 *
	 * A half-done approval is refused. It can only be one that was held or waiting
	 * on the applicant when Approve was pressed, since `is_half_done()` answers for an
	 * undecided row alone; putting it "back" would say the row is untouched when a record with
	 * Status Approved already stands for the company.
	 */
	public static function handle_reopen() {
		$post = self::begin( self::ACTION_REOPEN );

		if ( ! in_array( self::state_of( $post ), self::reopen_states(), true ) ) {
			self::leave( 'sapp-state' );
		}

		if ( self::half_done( (int) $post->ID ) ) {
			self::leave( 'sapp-half-done' );
		}

		update_post_meta( (int) $post->ID, self::META_STATE, self::STATE_NEW );
		self::record_event( (int) $post->ID, self::EVENT_REOPENED, '' );

		self::leave( 'sapp-reopened' );
	}

	/**
	 * Delete for good's question, for its form and for the server's own page alike.
	 *
	 * Two sentences, chosen by the state: `forget()` deletes the logo files of an application nobody
	 * approved and leaves an approved one's, because those are the sponsor's logo in the Media Library.
	 *
	 * @param WP_Post $post  The application.
	 * @param string  $state Its state.
	 * @return string
	 */
	private static function purge_question( WP_Post $post, $state ) {
		$name = self::stored_name( $post );
		$name = '' !== $name ? $name : self::reference_of( $post );

		return self::STATE_APPROVED === $state
			? sprintf(
				/* translators: %s: company name. */
				__( 'Delete the application from %s for good? Every answer on it goes and only its reference and the date are kept; its logo files stay in the Media Library as the sponsor\'s logo. This cannot be undone.', 'wpcredits-program-manager' ),
				$name
			)
			: sprintf(
				/* translators: %s: company name. */
				__( 'Delete the application from %s for good? Every answer on it goes and its logo files go with it; only its reference and the date are kept. This cannot be undone.', 'wpcredits-program-manager' ),
				$name
			);
	}

	/**
	 * Delete one decided application for good, and log that it happened.
	 *
	 * No half-done guard, and none is possible: `is_half_done()` is true only for a row in one
	 * of the states Approve accepts, and this refuses everything but the three decided ones,
	 * so the two can never describe the same application.
	 */
	public static function handle_purge() {
		$post = self::begin( self::ACTION_PURGE );

		if ( ! in_array( self::state_of( $post ), self::purgeable_states(), true ) ) {
			self::leave( 'sapp-state' );
		}

		// Scan release 2 (SPA-26): the question forms.js asks, asked here when the press came
		// without the script's yes. The capability and the nonce `begin()` checked stay the guards.
		WPCPM_Request::ask_first(
			array(
				'question'     => self::purge_question( $post, self::state_of( $post ) ),
				'button'       => __( 'Delete for good', 'wpcredits-program-manager' ),
				'nonce_action' => self::ACTION_PURGE . '_' . (int) $post->ID,
			)
		);

		// Read before the row goes, because the sentence differs by it: an approved
		// application's attachments are the sponsor's logo and `forget()` leaves them where
		// they are, and a flash that said they went with it would be a lie.
		$approved = self::STATE_APPROVED === self::state_of( $post );

		if ( ! self::forget( $post, 0, get_current_user_id() ) ) {
			self::leave( 'sapp-purge-failed' );
		}

		if ( $approved ) {
			self::leave( 'sapp-purged-kept' );
		}

		self::leave( 'sapp-purged' );
	}

	/**
	 * Delete one application, its logo files when nobody approved it, and log the deletion.
	 *
	 * `wp_delete_post( $id, true )`: no trash, because a retention rule that leaves the row in
	 * the trash has not deleted anything. The two attachments go with a spam, held or rejected
	 * row; an approved application's attachments are
	 * the sponsor's logo in the Media Library and stay, as spec section 11 promises the logos
	 * survive.
	 *
	 * @param WP_Post $post  The application.
	 * @param int     $days  The retention setting that removed it, or 0 for a manager's hand.
	 * @param int     $actor Who pressed it, 0 for the retention run.
	 * @return bool Whether the row is gone.
	 */
	public static function forget( WP_Post $post, $days, $actor ) {
		$state     = self::state_of( $post );
		$reference = self::reference_of( $post );
		$post_id   = (int) $post->ID;

		if ( self::STATE_APPROVED !== $state ) {
			foreach ( self::logos_of( $post_id ) as $attachment_id ) {
				if ( $attachment_id > 0 ) {
					wp_delete_attachment( $attachment_id, true );
				}
			}
		}

		if ( ! wp_delete_post( $post_id, true ) ) {
			return false;
		}

		self::log_purge( $post_id, $reference, $state, (int) $days, (int) $actor );

		return true;
	}

	/**
	 * The deletions this queue has made, newest last.
	 *
	 * @return array[]
	 */
	public static function application_log() {
		$log = get_option( self::OPT_LOG, array() );

		return is_array( $log ) ? $log : array();
	}

	/**
	 * Record that an application was deleted.
	 *
	 * @param int    $post_id   The application that was deleted.
	 * @param string $reference Its reference.
	 * @param string $state     The state it was in.
	 * @param int    $days      The retention setting that removed it, or 0 for a manager.
	 * @param int    $actor     Who pressed it, 0 for the retention run.
	 */
	private static function log_purge( $post_id, $reference, $state, $days, $actor ) {
		$log = self::application_log();

		$log[] = array(
			'at'        => time(),
			'id'        => (int) $post_id,
			'reference' => sanitize_text_field( (string) $reference ),
			'state'     => sanitize_key( (string) $state ),
			'days'      => (int) $days,
			'actor'     => (int) $actor,
		);

		if ( count( $log ) > self::LOG_MAX ) {
			$log = array_slice( $log, -self::LOG_MAX );
		}

		update_option( self::OPT_LOG, $log, false );
	}

	/**
	 * A posted note, cleaned and trimmed. Each caller measures what was typed
	 * (`WPCPM_Typed_Text::box_length()`) and refuses it over `MAX_NOTE`: the question and the
	 * rejection's reason alike, neither of them cut.
	 *
	 * `sanitize_textarea_field()` and not `WPCPM_Request::posted_text()`: a question to an
	 * applicant has paragraphs in it, and `sanitize_text_field()` would fold them into one line.
	 *
	 * @param string $name The posted field.
	 * @return string
	 */
	private static function posted_note( $name ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- begin() has checked the nonce before any handler reaches here.
		if ( ! isset( $_POST[ $name ] ) || ! is_scalar( $_POST[ $name ] ) ) {
			return '';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- As above.
		return trim( sanitize_textarea_field( wp_unslash( $_POST[ $name ] ) ) );
	}

	/**
	 * The question's box by its name, the first words of its label, so the form and the sentence
	 * that refuses a question name it alike. The label's second sentence says how it is sent, and
	 * reads as no part of a name.
	 *
	 * @return string
	 */
	private static function question_label() {
		/* translators: The name of the box an Administrator types a question to an applicant in, the first words of its label. */
		return __( 'Ask the applicant something', 'wpcredits-program-manager' );
	}

	/**
	 * The Reject reason's box by its name, the first words of its label, so the form and the
	 * sentences that refuse a reason name it alike. The label's second sentence says it is never
	 * sent, and reads as no part of a name.
	 *
	 * @return string
	 */
	private static function reason_label() {
		/* translators: The name of the box an Administrator types why an application is rejected in, the first words of its label. */
		return __( 'Why, for the next Administrator who reads this', 'wpcredits-program-manager' );
	}

	/**
	 * Add one row to the application's history, in the manager's name.
	 *
	 * @param int    $post_id The application.
	 * @param string $event   One of the `EVENT_` constants.
	 * @param string $note    The question or the reason, or ''.
	 */
	private static function record_event( $post_id, $event, $note ) {
		self::add_event( (int) $post_id, $event, get_current_user_id(), $note );
	}

	/**
	 * Return from a decision with a one-shot outcome, and stop.
	 *
	 * A decision taken on the Administrator Dashboard goes back there, its sentence on that
	 * page's channel; every other press returns to the wp-admin Sponsors screen. The posted
	 * destination is never followed as a URL: `WPCPM_Return` maps it to one of two places.
	 *
	 * On the dashboard the way back names the application that was pressed, unless it is gone.
	 *
	 * A question or a Reject reason refused for its own words names its application, and on the
	 * Sponsors screen it lands on that application opened, where its form is drawn, rather than on
	 * the queue.
	 *
	 * @param string $status A key of `manager_messages()`.
	 * @param string $detail A sentence for `sentence_for()` to print behind $status's own,
	 *                       tagged to it; '' when the status needs none.
	 * @param int    $open   The application to land on, opened, on the Sponsors screen; 0 for the
	 *                       queue.
	 */
	private static function leave( $status, $detail = '', $open = 0 ) {
		if ( '' !== $detail ) {
			WPCPM_Flash::set(
				self::FLASH_DETAIL,
				array(
					'status' => (string) $status,
					'detail' => (string) $detail,
				)
			);
		}

		if ( class_exists( 'WPCPM_Return' ) && WPCPM_Return::DASHBOARD === WPCPM_Request::posted_key( WPCPM_Return::FIELD ) ) {
			$pressed = WPCPM_Request::posted_id( self::FIELD_APPLICATION );
			$back    = WPCPM_Return::url( home_url( '/' ) );

			WPCPM_Flash::set( WPCPM_Institutions::FLASH, $status );
			// The card then brings the application's page of its list, and opens the line of a decided one.
			wp_safe_redirect( null !== self::application( $pressed ) ? add_query_arg( self::QUERY_QUEUE, $pressed, $back ) : $back );
			exit;
		}

		WPCPM_Flash::set( WPCPM_Sponsors::FLASH, $status );
		wp_safe_redirect( (int) $open > 0 ? self::queue_url( (int) $open ) : WPCPM_Admin_Redirects::sponsors() );
		exit;
	}

	/*
	 * The decision forms
	 * --------------------------------------------------------------------
	 */

	/**
	 * The decisions one application offers, as forms.
	 *
	 * Drawn on the wp-admin Sponsors screen and on the Administrator Dashboard by the same
	 * method, so the two surfaces cannot offer different decisions for one row.
	 *
	 * The capability is asked here for the reason `render_decision()` asks it, and this is the
	 * method it asks on behalf of: what follows names the company and the contact address in
	 * its confirmations and mints the four decision nonces. The guarantee used to live in the
	 * call sites alone, so a caller that forgot inherited nothing.
	 *
	 * @param WP_Post $post    The application.
	 * @param string  $state   Its state.
	 * @param string  $return  `WPCPM_Return::DASHBOARD` when drawn on the Administrator Dashboard, else ''.
	 * @param bool    $heading Whether to print the heading over the forms: false where the caller
	 *                         prints its own (`render_here()`).
	 */
	public static function render_actions( WP_Post $post, $state, $return = '', $heading = true ) {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			return;
		}

		if ( $heading ) {
			echo '<h3>' . esc_html__( 'What happens next', 'wpcredits-program-manager' ) . '</h3>';
		}

		$name  = self::stored_name( $post );
		$name  = '' !== $name ? $name : self::reference_of( $post );
		$email = self::email_of_post( $post );

		if ( in_array( $state, self::open_states(), true ) ) {
			$confirm = sprintf(
				/* translators: 1: company name, 2: contact email address. */
				__( 'Create a sponsor record with Status Approved and a site account for %1$s, and email a password-set link to %2$s? The record can be edited afterward.', 'wpcredits-program-manager' ),
				$name,
				'' !== $email ? $email : __( 'the address on the application', 'wpcredits-program-manager' )
			);

			// What the test box beside Approve does when ticked (1.123.20), in the words of the box's
			// own description on the Sponsors screen. One sentence for either state of the box: the
			// question is fixed when the form is drawn, and forms.js reads it off the form as it is.
			$confirm .= ' ' . __( 'If Test sponsor is ticked, the sponsor is approved as a test sponsor: it is left out of the Partners page, the logo strip, the handbook listing and the public feed, its offers, posts and events are shown to no student or mentor, and its own accounts still see its Sponsor Dashboard.', 'wpcredits-program-manager' );

			// The in-base flag, said again where it matters most: approving a company the site
			// already holds creates a second record.
			if ( in_array( self::SIGNAL_IN_BASE, self::signals_of( $post ), true ) ) {
				$confirm = ( WPCPM_Admin_Redirects::sponsors_moved()
					? __( 'The site already holds a sponsor with this name or website, and approving creates a second one. If it is the same company, reject this application, then open the company under All sponsors and use Add this person under Accounts.', 'wpcredits-program-manager' )
					: __( 'The site already holds a sponsor with this name or website, and approving creates a second one. If it is the same company, reject this application and attach the person\'s account from Manage accounts on the Sponsors screen\'s Accounts tab, or use Create account on its No account view for an Approved sponsor with no account.', 'wpcredits-program-manager' ) ) . ' ' . $confirm;
			}

			// The test box beside Approve (1.123.18): ticked already for a company named by the
			// program's convention for a test, the word "TEST" first, and for one whose half-done
			// approval left a test sponsor's record, so a press that finishes it keeps the flag.
			$stamped = trim( (string) get_post_meta( $post->ID, self::META_RECORD, true ) );
			$test    = WPCPM_Sponsors_Index::is_test_name( self::stored_name( $post ) ) || ( WPCPM_Sponsors_Index::is_key( $stamped ) && WPCPM_Sponsors_Index::is_test( $stamped ) );

			self::render_decision_form(
				$post,
				array(
					'return'        => (string) $return,
					'action'        => self::ACTION_APPROVE,
					'label'         => __( 'Approve', 'wpcredits-program-manager' ),
					'class'         => 'button button-primary',
					'confirm'       => $confirm,
					'test'          => $test,
					// Read by the Decide area alone (`decision()`): the forms below print none of these.
					'kind'          => 'primary',
					'confirm_label' => __( 'Approve the application', 'wpcredits-program-manager' ),
					'says'          => __( 'This creates the company\'s record, its account and a first offer in draft. The contact gets an email with a link to set a password.', 'wpcredits-program-manager' ),
				)
			);

			// A refused question comes back as it was typed, in this application's box only.
			$kept = WPCPM_Typed_Text::kept_box( WPCPM_Typed_Text::box_form( self::TYPED_QUESTION, $post->ID ), 'question' );

			self::render_decision_form(
				$post,
				array(
					'return'     => (string) $return,
					'action'     => self::ACTION_INFO,
					'label'      => __( 'Send this question', 'wpcredits-program-manager' ),
					'field'      => 'wpcpm_question',
					'prompt'     => __( 'Ask the applicant something. It is sent as it is written, with your address to reply to.', 'wpcredits-program-manager' ),
					'required'   => true,
					'kept'       => $kept,
					'kind'       => 'secondary',
					'opener'     => __( 'Ask a question', 'wpcredits-program-manager' ),
					'note_label' => self::question_label(),
					'note_hint'  => __( 'It is sent as it is written, with your address to reply to.', 'wpcredits-program-manager' ),
					'form'       => WPCPM_Typed_Text::box_form( self::TYPED_QUESTION, $post->ID ),
					'refused'    => array( 'sapp-loss', 'sapp-question', 'sapp-too-long' ),
				)
			);

			// A refused reason comes back as it was typed, in this application's box only.
			$kept = WPCPM_Typed_Text::kept_box( WPCPM_Typed_Text::box_form( self::TYPED_REASON, $post->ID ), 'reason' );

			self::render_decision_form(
				$post,
				array(
					'return'        => (string) $return,
					'action'        => self::ACTION_REJECT,
					'label'         => __( 'Reject', 'wpcredits-program-manager' ),
					'field'         => 'wpcpm_reason',
					'prompt'        => __( 'Why, for the next Administrator who reads this. It is never sent to the applicant.', 'wpcredits-program-manager' ),
					'kept'          => $kept,
					'kind'          => 'danger',
					'confirm_label' => __( 'Reject the application', 'wpcredits-program-manager' ),
					'says'          => __( 'The applicant gets a short email with no reason in it.', 'wpcredits-program-manager' ),
					'note_label'    => self::reason_label(),
					'note_hint'     => __( 'It is never sent to the applicant.', 'wpcredits-program-manager' ),
					'form'          => WPCPM_Typed_Text::box_form( self::TYPED_REASON, $post->ID ),
					'refused'       => array( 'sapp-reason-loss', 'sapp-reason-long' ),
					'confirm'       => sprintf(
						/* translators: %s: company name. */
						__( 'Reject the application from %s? They get a short acknowledgement with no reason in it, and your note stays on this site.', 'wpcredits-program-manager' ),
						$name
					),
				)
			);

			self::render_decision_form(
				$post,
				array(
					'return'  => (string) $return,
					'action'  => self::ACTION_SPAM,
					'label'   => __( 'Reject as spam', 'wpcredits-program-manager' ),
					'kind'    => 'danger',
					'confirm' => sprintf(
						/* translators: %s: company name. */
						__( 'Mark the application from %s as spam? Nothing at all is sent to the address on it, and its logo files go with it when it is deleted.', 'wpcredits-program-manager' ),
						$name
					),
				)
			);
		}

		if ( in_array( $state, self::reopen_states(), true ) ) {
			self::render_decision_form(
				$post,
				array(
					'return' => (string) $return,
					'action' => self::ACTION_REOPEN,
					'label'  => __( 'Put back in the queue', 'wpcredits-program-manager' ),
					'kind'   => 'secondary',
				)
			);
		}

		if ( in_array( $state, self::purgeable_states(), true ) ) {
			self::render_decision_form(
				$post,
				array(
					'return'  => (string) $return,
					'action'  => self::ACTION_PURGE,
					'label'   => __( 'Delete for good', 'wpcredits-program-manager' ),
					'kind'    => 'danger',
					'confirm' => self::purge_question( $post, $state ),
				)
			);
		}
	}

	/**
	 * An opened application on the Sponsors screen: under one heading, what is done here and where
	 * the rest is decided, by its state.
	 *
	 * Decisions have one home, the Administrator Dashboard, whose Sponsor applications card lists
	 * the oldest `WPCPM_Administrators_Cards::LIMIT` open applications, each with every decision its
	 * state allows (`render_decision()`). What that card cannot reach stays here, drawn by
	 * `render_actions()` under this method's heading instead of its own: Delete for good on an
	 * approved application, which the card never lists; Put back in the queue and Delete for good on
	 * a rejected or spam one, since the card lists open applications only; and every decision on an
	 * open application past the card's window, which is on no card at all. The window is read from
	 * the cards class because it is the number the card cuts at. None of this needs the dashboard's
	 * page, so it stays while the page is missing, and a press here lands back on the queue
	 * (`leave()`), which prints its outcome.
	 *
	 * An open application the card lists is decided there: the sentence says so, with the way to its
	 * own item on the card. Its place is one read of the open IDs, oldest first, as the card reads
	 * them, which is cheap on a view of one application. An application in a state no decision writes
	 * is on no list, so it is told only where applications are decided, with the way to the card.
	 * While the dashboard's page is missing there is nowhere to link, and the sentence its class keeps
	 * for that stands in the link's place.
	 *
	 * @param WP_Post $post  The application.
	 * @param string  $state Its state.
	 */
	private static function render_here( WP_Post $post, $state ) {
		echo '<h3>' . esc_html__( 'Where it is decided', 'wpcredits-program-manager' ) . '</h3>';

		if ( self::STATE_APPROVED === $state ) {
			echo '<p>' . esc_html__( 'It is approved, so nothing is left to decide on it, and the Administrator Dashboard, where applications are decided, does not list it. Deleting it for good is record-keeping rather than a decision, so it is done here.', 'wpcredits-program-manager' ) . '</p>';

			self::render_actions( $post, $state, '', false );

			return;
		}

		if ( in_array( $state, array( self::STATE_SPAM, self::STATE_REJECTED ), true ) ) {
			echo '<p>' . esc_html__( 'Putting it back in the queue and deleting it for good are done here: the Administrator Dashboard lists open applications only.', 'wpcredits-program-manager' ) . '</p>';

			self::render_actions( $post, $state, '', false );

			return;
		}

		// Read off the card's own window, never every open id (Scan release 2, SPA-06): an open application outside the
		// oldest LIMIT is past it; one in a state no decision writes is in neither.
		$window = (int) WPCPM_Administrators_Cards::LIMIT;
		$place  = array_search( (int) $post->ID, array_map( 'intval', (array) self::query( self::open_states(), 'ids', $window ) ), true );

		if ( false === $place && in_array( $state, self::open_states(), true ) ) {
			printf(
				'<p>%s</p>',
				esc_html(
					sprintf(
						/* translators: %s: how many open applications the Administrator Dashboard's card lists. */
						__( 'The Administrator Dashboard\'s card lists the %s oldest open applications, and this one is past them, so it is decided here.', 'wpcredits-program-manager' ),
						number_format_i18n( $window )
					)
				)
			);

			self::render_actions( $post, $state, '', false );

			return;
		}

		$said = array( __( 'Applications are decided on the Administrator Dashboard.', 'wpcredits-program-manager' ) );

		if ( '' === WPCPM_Administrators_Dashboard::page_url() ) {
			printf( '<p>%s</p>', esc_html( $said[0] ) );
			echo '<p class="wpcpm-warning">' . esc_html( WPCPM_Administrators_Dashboard::page_missing() ) . '</p>';

			return;
		}

		if ( false !== $place ) {
			$said[] = __( 'This one is listed in its Sponsor applications card, with every decision its state allows.', 'wpcredits-program-manager' );
		}

		printf( '<p>%s</p>', esc_html( implode( ' ', $said ) ) );

		WPCPM_Return::render_dashboard_link( self::RETURN_ANCHOR, false !== $place ? 'wpcpm-sponsor-application-' . (int) $post->ID : '' );
	}

	/**
	 * One decision's form.
	 *
	 * The nonce is keyed to the action and the application together. The double-submit guard
	 * is forms.js, live on the Administrator Dashboard, which enqueues it, and in wp-admin,
	 * where the admin class loads it on every plugin screen; the guard yields to a canceled
	 * confirm.
	 *
	 * @param WP_Post $post The application.
	 * @param array   $args `return`, `action`, `label`, `class`, `confirm`, `field`, `prompt`, `required`,
	 *                      `kept`, what a refused press of this form typed into its box, or null, and
	 *                      `test`, for Approve alone, whether its test box is drawn ticked, or null for
	 *                      no box (1.123.18).
	 */
	private static function render_decision_form( WP_Post $post, array $args ) {
		$args = array_merge(
			array(
				'return'   => '',
				'action'   => '',
				'label'    => '',
				'class'    => 'button',
				'confirm'  => '',
				'field'    => '',
				'prompt'   => '',
				'required' => false,
				'kept'     => null,
				'test'     => null,
			),
			$args
		);

		// A Decide area is being built (the Administrator Dashboard on the shared parts, `render_decide_area()`): the
		// decision goes to it, with the words only the parts print, and this form is not drawn. Nothing else sets the
		// collector, so the wp-admin Sponsors screen, which draws these forms through `render_open()`, never comes here.
		if ( is_array( self::$decide_into ) ) {
			self::$decide_into[] = self::decision(
				$post,
				array_merge(
					array(
						'kind'          => 'secondary',
						'opener'        => '',
						'confirm_label' => '',
						'note_label'    => '',
						'note_hint'     => '',
						'says'          => '',
						'form'          => '',
						'refused'       => array(),
					),
					$args
				)
			);

			return;
		}

		printf(
			'<form class="wpcpm-app-action" method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%3$s"%2$s>',
			esc_url( admin_url( 'admin-post.php' ) ),
			'' !== $args['confirm'] ? ' data-wpcpm-confirm="' . esc_attr( $args['confirm'] ) . '"' : '',
			esc_attr__( 'Working', 'wpcredits-program-manager' )
		);
		wp_nonce_field( $args['action'] . '_' . (int) $post->ID );
		printf( '<input type="hidden" name="action" value="%s" />', esc_attr( $args['action'] ) );
		printf( '<input type="hidden" name="%1$s" value="%2$d" />', esc_attr( self::FIELD_APPLICATION ), (int) $post->ID );

		if ( class_exists( 'WPCPM_Return' ) ) {
			WPCPM_Return::field( (string) $args['return'], self::RETURN_ANCHOR );
		}

		if ( '' !== $args['field'] ) {
			$required_mark = $args['required'] ? ' <span class="wpcpm-field__required">' . esc_html__( 'Required', 'wpcredits-program-manager' ) . '</span>' : '';

			printf(
				'<p class="wpcpm-app-action__note"><label for="%1$s-%2$d">%3$s%4$s</label><br /><textarea id="%1$s-%2$d" name="%1$s" rows="3" maxlength="%5$d"%6$s>%7$s</textarea></p>',
				esc_attr( $args['field'] ),
				(int) $post->ID,
				esc_html( $args['prompt'] ),
				$required_mark, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from a literal and esc_html__() above.
				// Drawn empty, so there is nothing to read back and the room is the limit.
				(int) WPCPM_Typed_Text::drawn_limit( '', self::MAX_NOTE ),
				$args['required'] ? ' minlength="' . (int) self::MIN_NOTE . '" required="required"' : '',
				// The parser drops one line feed right after the opening tag, so a kept typing
				// that begins with a line break keeps it.
				is_string( $args['kept'] ) ? "\n" . esc_textarea( $args['kept'] ) : ''
			);
		}

		// Approve's own box (1.123.18): the record it makes is a test sponsor, never listed publicly.
		if ( is_bool( $args['test'] ) ) {
			printf(
				'<p class="wpcpm-app-action__test"><label><input type="checkbox" name="wpcpm_test" value="1"%1$s /> %2$s</label></p>',
				$args['test'] ? ' checked' : '',
				esc_html__( 'Test sponsor: not listed publicly', 'wpcredits-program-manager' )
			);
		}

		printf( '<button type="submit" class="%1$s">%2$s</button>', esc_attr( $args['class'] ), esc_html( $args['label'] ) );
		echo '</form>';
	}

	/*
	 * The queue, on the wp-admin Sponsors screen and the Administrator Dashboard
	 * --------------------------------------------------------------------
	 */

	/**
	 * Whether an application's contact address already belongs to an account that is not its
	 * own.
	 *
	 * Computed here rather than read from `META_SIGNALS`: unlike the duplicate flags, which are
	 * decided once at submission, an address free then may have an account by the time a manager
	 * reads the queue, and an application that has since had its own account attached must not
	 * flag as a conflict with itself. Guarded by `class_exists()` like the category step in
	 * `WPCPM_Sponsor_Approval::approve()`, which owns the stamp this reads.
	 *
	 * @param int    $application_id The application post.
	 * @param string $email          Its contact address, already resolved.
	 * @return bool
	 */
	private static function email_conflict( $application_id, $email ) {
		if ( '' === $email || ! is_email( $email ) ) {
			return false;
		}

		$found = get_user_by( 'email', $email );

		if ( ! $found ) {
			return false;
		}

		$ours = class_exists( 'WPCPM_Sponsor_Approval' ) ? WPCPM_Sponsor_Approval::stamped_user( $application_id ) : 0;

		return (int) $found->ID !== (int) $ours;
	}

	/**
	 * Whether an approval was begun on this application and left unfinished.
	 *
	 * One guarded call to `WPCPM_Sponsor_Approval::is_half_done()`, which owns the stamp and
	 * the test, so the three handlers that refuse and the two surfaces that mark all read the
	 * one answer. Guarded like `email_conflict()` above: the queue is drawn on the
	 * Administrator Dashboard as well, and a card must not fatal because a class it only
	 * reports on is not loaded.
	 *
	 * @param int $application_id The application post.
	 * @return bool
	 */
	private static function half_done( $application_id ) {
		return class_exists( 'WPCPM_Sponsor_Approval' ) && WPCPM_Sponsor_Approval::is_half_done( (int) $application_id );
	}

	/**
	 * The mark a half-done approval carries, on the queue row and on the open application.
	 *
	 * Added by the S5 review: the row looked like any other, and Reject, Reject as spam and
	 * Put back in the queue took it. They refuse it now, and this says why before anybody
	 * presses one of them.
	 */
	private static function render_half_done_mark() {
		printf(
			'<p><span class="wpcpm-inst-mark wpcpm-inst-mark--half-done" title="%1$s">%2$s</span> %3$s</p>',
			esc_attr__( 'An earlier press of Approve created the sponsor record for this application and then stopped, so a record with Status Approved already stands for the company.', 'wpcredits-program-manager' ),
			esc_html__( 'approval half done', 'wpcredits-program-manager' ),
			esc_html__( 'Press Approve again to finish. Reject, Reject as spam and Put back in the queue are refused until it is.', 'wpcredits-program-manager' )
		);
	}

	/**
	 * What an application answered to the tier question: the key and its label as the question
	 * offers them, or two empty strings for no answer.
	 *
	 * An answer the question does not offer reads as no answer, whatever the switch says: the
	 * stored fields are what a stranger posted, and only `tier_choices()` says what the question
	 * can have meant. The queue's facts, the queue row and the answers table all read it here, so
	 * the three agree on what the answer is; how each one words it is its own.
	 *
	 * @param array $fields The stored answers, keyed by column name.
	 * @return array{key:string,label:string}
	 */
	private static function tier_answer( array $fields ) {
		$key     = isset( $fields[ self::COL_TIER ] ) && is_scalar( $fields[ self::COL_TIER ] ) ? (string) $fields[ self::COL_TIER ] : '';
		$choices = self::tier_choices();

		if ( ! isset( $choices[ $key ] ) ) {
			return array(
				'key'   => '',
				'label' => '',
			);
		}

		return array(
			'key'   => $key,
			'label' => $choices[ $key ],
		);
	}

	/**
	 * The open applications as facts, for a card that must never hold the posts.
	 *
	 * @param int $limit Most rows to return.
	 * @return array[] `facts()` of each, oldest first.
	 */
	public static function queue_facts( $limit = self::QUEUE_MAX ) {
		return array_map( array( self::class, 'facts' ), self::applications( self::open_states(), max( 1, (int) $limit ) ) );
	}

	/**
	 * One application as facts.
	 *
	 * @param WP_Post $post The application.
	 * @return array `id`, `reference`, `company`, `website`, `person`, `email`, `at`, `state`, `state_label`, `decided` (when it
	 *               was, or 0 while it waits), `record` (the company an approval made, by its key, or ''), `signals`, the
	 *               marks `held`, `duplicate`, `in_base`, `account` and `half_done`, which only one that waits can have, and
	 *               `tier_requested` (the tier question's key, or '') with `tier_requested_label` (its label, or '').
	 */
	public static function facts( WP_Post $post ) {
		$fields  = self::fields_of( $post );
		$email   = self::email_of( $fields );
		$signals = self::signals_of( $post );
		$state   = self::state_of( $post );
		$name    = self::stored_name( $post );
		$tier    = self::tier_answer( $fields );
		$decided = in_array( $state, self::decided_states(), true );
		$record  = self::STATE_APPROVED === $state ? trim( (string) get_post_meta( (int) $post->ID, self::META_RECORD, true ) ) : '';

		if ( ! $decided && self::email_conflict( (int) $post->ID, $email ) ) {
			$signals[] = self::SIGNAL_ACCOUNT;
		}

		if ( ! $decided && self::half_done( (int) $post->ID ) ) {
			$signals[] = self::SIGNAL_HALF_DONE;
		}

		return array(
			'id'                   => (int) $post->ID,
			'reference'            => self::reference_of( $post ),
			'company'              => '' !== $name ? $name : __( '(no name)', 'wpcredits-program-manager' ),
			'website'              => self::website_of( $fields ),
			'person'               => isset( $fields[ self::COL_PERSON ] ) ? (string) $fields[ self::COL_PERSON ] : '',
			'email'                => $email,
			'at'                   => (int) get_post_time( 'U', true, $post ),
			'state'                => $state,
			'state_label'          => self::state_label( $state ),
			'decided'              => $decided ? self::decided_at( $post ) : 0,
			'record'               => WPCPM_Sponsors_Index::is_key( $record ) ? $record : '',
			'signals'              => $signals,
			'held'                 => self::STATE_HELD === $state,
			'duplicate'            => ! $decided && in_array( self::SIGNAL_DUPLICATE, $signals, true ),
			'in_base'              => ! $decided && in_array( self::SIGNAL_IN_BASE, $signals, true ),
			'account'              => in_array( self::SIGNAL_ACCOUNT, $signals, true ),
			'half_done'            => in_array( self::SIGNAL_HALF_DONE, $signals, true ),
			'tier_requested'       => $tier['key'],
			'tier_requested_label' => $tier['label'],
		);
	}

	/**
	 * The application the screen was asked to open, or null.
	 *
	 * A render, not a handler: it reads the query string, which is view state.
	 *
	 * @return WP_Post|null
	 */
	public static function open_from_request() {
		$id = WPCPM_Request::id( self::QUERY_QUEUE );

		return $id > 0 ? self::application( $id ) : null;
	}

	/**
	 * The queue card: every open application, oldest first, with the way to open each, and
	 * `render_decided()`'s list of the decided ones under it in the same card.
	 *
	 * @param string $screen_url The Sponsors screen's URL, which the Open links carry.
	 */
	public static function render_queue( $screen_url ) {
		// The rows drawn as posts, and the count as IDs that stop past COUNT_MAX (Scan release 2, SPA-06).
		$rows    = self::applications( self::open_states(), self::QUEUE_MAX );
		$waiting = self::pending_count( self::COUNT_MAX + 1 );
		$beyond  = $waiting > self::COUNT_MAX;

		echo '<div class="wpcpm-card" id="wpcpm-sponsor-applications">';
		printf(
			'<h2>%1$s <span class="wpcpm-count">%2$s</span></h2>',
			esc_html__( 'Sponsor applications', 'wpcredits-program-manager' ),
			/* translators: %s: the largest number the queue counts to. */
			esc_html( $beyond ? sprintf( __( '%s+', 'wpcredits-program-manager' ), number_format_i18n( self::COUNT_MAX ) ) : number_format_i18n( $waiting ) )
		);
		echo '<p class="description">' . esc_html__( 'Companies that applied through the form on the site, oldest first. Open one to read its answers, its logo files and what the site already holds. Applications are decided on the Administrator Dashboard, and one past the oldest it lists is decided here; approving creates the sponsor record, the account, the category, the logo record and the first offer in one press.', 'wpcredits-program-manager' ) . '</p>';

		if ( empty( $rows ) ) {
			echo '<p>' . esc_html__( 'Nothing is waiting. New applications appear here.', 'wpcredits-program-manager' ) . '</p>';
		} else {
			if ( $beyond ) {
				printf(
					'<p class="description">%s</p>',
					esc_html(
						sprintf(
							/* translators: 1: how many rows are drawn, 2: the largest number the queue counts to. */
							__( 'Showing the oldest %1$s of more than %2$s. The list stops there so that a burst of applications cannot make this screen too slow to open; as these are decided on the Administrator Dashboard, the next of them take their place.', 'wpcredits-program-manager' ),
							number_format_i18n( count( $rows ) ),
							number_format_i18n( self::COUNT_MAX )
						)
					)
				);
			} elseif ( count( $rows ) < $waiting ) {
				printf(
					'<p class="description">%s</p>',
					esc_html(
						sprintf(
							/* translators: 1: how many rows are drawn, 2: how many are waiting in total. */
							__( 'Showing the oldest %1$s of %2$s. The list stops there so that a burst of applications cannot make this screen too slow to open; as these are decided on the Administrator Dashboard, the next of them take their place.', 'wpcredits-program-manager' ),
							number_format_i18n( count( $rows ) ),
							number_format_i18n( $waiting )
						)
					)
				);
			}

			echo '<ol class="wpcpm-queue">';

			foreach ( $rows as $post ) {
				self::render_queue_row( $post, $screen_url );
			}

			echo '</ol>';
		}

		// The card that decides these, or nothing while the dashboard's page is missing, which the
		// queue tab says once above its cards.
		WPCPM_Return::render_dashboard_link( self::RETURN_ANCHOR );

		self::render_decided( $screen_url );

		echo '</div>';
	}

	/**
	 * The decided applications, under the queue and in the same card: newest decision first.
	 *
	 * Built for the S5 review, which found that two of the six decisions could not be reached
	 * by pressing anything. Nothing listed spam, rejected or approved rows, so "Put back in
	 * the queue" and "Delete for good" were offered only on an application opened by a
	 * hand-typed `?wpcpm_sapp_id=`: a genuine application the honeypot or the dwell check
	 * filed as spam was seen by nobody and deleted thirty days later, and a mis-pressed
	 * "Reject as spam" had no way back. The rows are drawn by the queue's own method, so a
	 * decided application reads the same as an open one and carries the same Open link.
	 *
	 * Only here, on the wp-admin Sponsors screen: the Administrator Dashboard keeps the
	 * compact open-queue card, and spec section 10 gives the full card to Phase S6.
	 *
	 * @param string $screen_url The Sponsors screen's URL, which the Open links carry.
	 */
	private static function render_decided( $screen_url ) {
		$rows = self::decided_posts( self::QUEUE_MAX + 1 );
		$more = count( $rows ) > self::QUEUE_MAX;
		$rows = array_slice( $rows, 0, self::QUEUE_MAX );

		echo '<section class="wpcpm-sapp-decided">';
		echo '<h3>' . esc_html__( 'Recently decided', 'wpcredits-program-manager' ) . '</h3>';

		if ( empty( $rows ) ) {
			echo '<p>' . esc_html__( 'No application has been decided yet.', 'wpcredits-program-manager' ) . '</p>';
			echo '</section>';

			return;
		}

		printf(
			'<p class="description">%s</p>',
			esc_html(
				$more
					? sprintf(
						/* translators: 1: how many rows are drawn. */
						__( 'The %1$s most recent decided applications. Open one to put it back in the queue or to delete it for good.', 'wpcredits-program-manager' ),
						number_format_i18n( count( $rows ) )
					)
					: __( 'Every application somebody has decided, newest first. Open one to put it back in the queue or to delete it for good.', 'wpcredits-program-manager' )
			)
		);

		echo '<ol class="wpcpm-queue">';

		foreach ( $rows as $post ) {
			self::render_queue_row( $post, $screen_url );
		}

		echo '</ol>';
		echo '</section>';
	}

	/**
	 * One row of the queue.
	 *
	 * @param WP_Post $post       The application.
	 * @param string  $screen_url The Sponsors screen's URL.
	 */
	private static function render_queue_row( WP_Post $post, $screen_url ) {
		$state   = self::state_of( $post );
		$signals = self::signals_of( $post );
		$fields  = self::fields_of( $post );
		$name    = self::stored_name( $post );

		if ( self::email_conflict( (int) $post->ID, self::email_of( $fields ) ) ) {
			$signals[] = self::SIGNAL_ACCOUNT;
		}

		// The three flags are not holds, and neither is `files-skipped`: that one says what the
		// day's degrade did to the logo files, and the `site-ceiling` beside it is the check
		// that held the row. Counting it would tell a manager two checks held a row one did.
		// Nor are `mail-failed` and `mail-ceiling`, which the form writes after it chose the state:
		// they say what became of the acknowledgement, and the opened application still lists them.
		$held_by = array_values( array_diff( $signals, array( self::SIGNAL_DUPLICATE, self::SIGNAL_IN_BASE, self::SIGNAL_ACCOUNT, 'files-skipped', 'mail-failed', 'mail-ceiling' ) ) );

		echo '<li class="wpcpm-queue-item">';

		printf(
			'<h3 class="wpcpm-queue-title"><span class="wpcpm-inst-name__text">%1$s</span> <span class="wpcpm-inst-muted">%2$s</span></h3>',
			esc_html( '' !== $name ? $name : __( '(no name)', 'wpcredits-program-manager' ) ),
			esc_html( self::reference_of( $post ) )
		);

		// The same row is drawn under "Recently decided", where "waiting since" would be a
		// lie: a decided row says when the decision was taken instead.
		$decided = in_array( $state, self::decided_states(), true );
		$when    = $decided ? self::decided_at( $post ) : (int) get_post_time( 'U', true, $post );

		printf(
			'<p class="wpcpm-queue-age">%s</p>',
			esc_html(
				$decided
					? sprintf(
						/* translators: 1: human-readable time difference, 2: date and time. */
						__( 'Decided %1$s ago, on %2$s.', 'wpcredits-program-manager' ),
						human_time_diff( $when, time() ),
						wp_date( 'Y-m-d H:i', $when )
					)
					: sprintf(
						/* translators: 1: human-readable time difference, 2: date and time. */
						__( 'Waiting %1$s, since %2$s.', 'wpcredits-program-manager' ),
						human_time_diff( $when, time() ),
						wp_date( 'Y-m-d H:i', $when )
					)
			)
		);

		printf(
			'<p class="wpcpm-queue-country">%s</p>',
			esc_html(
				sprintf(
					/* translators: 1: website, 2: contact person, 3: contact email address. */
					__( '%1$s. Contact: %2$s, %3$s.', 'wpcredits-program-manager' ),
					self::website_of( $fields ),
					isset( $fields[ self::COL_PERSON ] ) ? (string) $fields[ self::COL_PERSON ] : '',
					self::email_of( $fields )
				)
			)
		);

		// A manager's screen, so the answer is read whatever the switch says. Branched on the key,
		// never on the label a translation may reword: not sure yet is an answer and no tier, so
		// it reads as a sentence of its own rather than as something being considered.
		$tier = self::tier_answer( $fields );

		if ( WPCPM_Sponsor_Tiers::UNSURE === $tier['key'] ) {
			printf( '<p class="wpcpm-queue-tier">%s</p>', esc_html__( 'Tier: not sure yet', 'wpcredits-program-manager' ) );
		} elseif ( '' !== $tier['key'] ) {
			printf(
				'<p class="wpcpm-queue-tier">%s</p>',
				esc_html(
					sprintf(
						/* translators: %s: the tier the applicant is considering. */
						__( 'Considering: %s', 'wpcredits-program-manager' ),
						$tier['label']
					)
				)
			);
		}

		if ( self::STATE_HELD === $state ) {
			printf(
				'<p><span class="wpcpm-inst-mark wpcpm-inst-mark--held" title="%1$s">%2$s</span> %3$s</p>',
				esc_attr__( 'The anti-spam checks held this submission. Nothing was announced about it, and none of the checks refused it.', 'wpcredits-program-manager' ),
				esc_html__( 'held', 'wpcredits-program-manager' ),
				esc_html(
					empty( $held_by )
						? __( 'Held with no check recorded against it. Open it and decide it on what is on it.', 'wpcredits-program-manager' )
						: sprintf(
							/* translators: %s: how many checks held the submission. */
							_n( '%s check held it; open the application to read it.', '%s checks held it; open the application to read them.', count( $held_by ), 'wpcredits-program-manager' ),
							number_format_i18n( count( $held_by ) )
						)
				)
			);
		}

		if ( in_array( self::SIGNAL_DUPLICATE, $signals, true ) ) {
			printf(
				'<p><span class="wpcpm-inst-mark wpcpm-inst-mark--duplicate" title="%1$s">%2$s</span> %3$s</p>',
				esc_attr__( 'Another application in the queue names the same company or the same address.', 'wpcredits-program-manager' ),
				esc_html__( 'possible duplicate', 'wpcredits-program-manager' ),
				esc_html__( 'Open both and decide; nothing is ever merged.', 'wpcredits-program-manager' )
			);
		}

		if ( in_array( self::SIGNAL_IN_BASE, $signals, true ) ) {
			printf(
				'<p><span class="wpcpm-inst-mark wpcpm-inst-mark--duplicate" title="%1$s">%2$s</span> %3$s</p>',
				esc_attr__( 'The site already holds a company with this name or this website.', 'wpcredits-program-manager' ),
				esc_html__( 'already on the site', 'wpcredits-program-manager' ),
				esc_html__( 'Approving would create a second record; open it and read what the site has.', 'wpcredits-program-manager' )
			);
		}

		if ( in_array( self::SIGNAL_ACCOUNT, $signals, true ) ) {
			printf(
				'<p><span class="wpcpm-inst-mark wpcpm-inst-mark--account" title="%1$s">%2$s</span> %3$s</p>',
				esc_attr__( 'The contact address on this application already belongs to an account on this site.', 'wpcredits-program-manager' ),
				esc_html__( 'already an account', 'wpcredits-program-manager' ),
				esc_html__( 'Approve is refused while the address belongs to an account on this site: look at that account before deciding.', 'wpcredits-program-manager' )
			);
		}

		if ( self::half_done( (int) $post->ID ) ) {
			self::render_half_done_mark();
		}

		printf(
			'<p><a class="button" href="%1$s">%2$s</a> <span class="wpcpm-inst-muted">%3$s</span></p>',
			esc_url( add_query_arg( array( self::QUERY_QUEUE => (int) $post->ID ), $screen_url ) ),
			esc_html__( 'Open this application', 'wpcredits-program-manager' ),
			esc_html( self::state_label( $state ) )
		);

		// To its own item on the Administrator Dashboard's Sponsor applications card, which carries the
		// application's id. The open rows are the oldest QUEUE_MAX open applications and the card lists
		// the oldest WPCPM_Administrators_Cards::LIMIT, in the same states and the same order, so every
		// open row drawn here is one the card lists while QUEUE_MAX is not above that LIMIT: the two are
		// equal today. A decided row draws none, since the card lists open applications only.
		if ( in_array( $state, self::open_states(), true ) ) {
			WPCPM_Return::render_dashboard_link( self::RETURN_ANCHOR, 'wpcpm-sponsor-application-' . (int) $post->ID );
		}

		echo '</li>';
	}

	/**
	 * One application, open: the checks, every answer, the logos, the matches on the site, and where
	 * it is decided (`render_here()`).
	 *
	 * It prints the applicant's answers directly rather than through `render_details()`, which
	 * is why it asks the capability itself the way every renderer in this module now does: the
	 * one screen that calls it is a CAP_MANAGE screen, and that is the call site's guarantee
	 * rather than this method's.
	 *
	 * @param WP_Post $post       The application.
	 * @param string  $screen_url The Sponsors screen's URL, for the way back.
	 */
	public static function render_open( WP_Post $post, $screen_url ) {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			return;
		}

		$state = self::state_of( $post );
		$name  = self::stored_name( $post );

		echo '<div class="wpcpm-card wpcpm-application" id="wpcpm-sponsor-application">';

		printf(
			'<h2>%1$s <span class="wpcpm-inst-muted">%2$s</span></h2>',
			esc_html( '' !== $name ? $name : __( '(no name)', 'wpcredits-program-manager' ) ),
			esc_html( self::reference_of( $post ) )
		);

		printf(
			'<p class="wpcpm-inst-read">%1$s <a href="%2$s">%3$s</a></p>',
			esc_html(
				sprintf(
					/* translators: 1: application state, 2: date and time it arrived. */
					__( 'State: %1$s. Arrived %2$s.', 'wpcredits-program-manager' ),
					self::state_label( $state ),
					wp_date( 'Y-m-d H:i', (int) get_post_time( 'U', true, $post ) )
				)
			),
			esc_url( $screen_url . '#wpcpm-sponsor-applications' ),
			esc_html__( 'Back to the queue', 'wpcredits-program-manager' )
		);

		if ( self::half_done( (int) $post->ID ) ) {
			self::render_half_done_mark();
		}

		self::render_signals( $post, $state );
		self::render_answers( $post );
		self::render_logos( $post );
		self::render_base_matches( $post );
		self::render_here( $post, $state );

		echo '</div>';
	}

	/**
	 * The application in full for a card that is not the Sponsors screen: the answers, the
	 * logo files and what the site already holds, without the heading and without the
	 * decisions, which the card draws itself (spec 10, the Administrator Dashboard's card).
	 *
	 * The capability is asked here for the same reason `render_decision()` asks it: every
	 * answer a stranger typed, including their name and address, is printed below.
	 *
	 * @param WP_Post $post The application.
	 */
	public static function render_details( WP_Post $post ) {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			return;
		}

		// Drawn only on the Administrator Dashboard's card, on the shared parts: the answers are a key and value table
		// with no stored column name (design 2.7, 4.1, controller's ruling F, as the institution applications' answers
		// are), and the two headings in-card headings. The Sponsors screen's opened application draws the same three
		// through `render_open()`, as today.
		self::render_answers( $post, true );
		self::render_logos( $post, true );
		self::render_base_matches( $post, true );
	}

	/**
	 * Every answer the applicant gave, in the order the form asked for them.
	 *
	 * Each question is printed in the words the form asks it in today, with the column name under
	 * it, so the manager can match it against what is stored: an application keeps its answers, not
	 * the words it was asked in. So the tier question reads "Which level are you considering?" on
	 * every application, those filed before 1.123.24, when it said "tier", among them. The consent
	 * row alone is headed with the words its applicant read, the sentence its record holds
	 * (`consent_heading()`), since that sentence is what was agreed to. Every value is printed
	 * escaped: this is a stranger's prose on an admin screen. The tier question is printed whatever
	 * the switch says, as its answer's label and never the key, and as no answer on an application
	 * filed while the form did not ask it.
	 *
	 * A question the form no longer asks (`retired()`) is printed only for an application that
	 * holds an answer to it, under its older-answer label, where the form asked it: the support
	 * question stood just before the tier question. An application filed since it went has no row
	 * for it at all, rather than a "no answer" for a question nobody was asked.
	 *
	 * On the shared parts (`$parts`, the Administrator Dashboard's card, `render_details()`) the table is the table
	 * part's key and value table, and the column names are not printed.
	 *
	 * @param WP_Post $post  The application.
	 * @param bool    $parts Whether to draw on the shared parts.
	 */
	public static function render_answers( WP_Post $post, $parts = false ) {
		$fields = self::fields_of( $post );
		$logos  = self::logos_of( (int) $post->ID );

		if ( $parts ) {
			echo WPCPM_UI::table_open( self::answer_columns(), array( 'keyvalue' => true ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::table_open().
		} else {
			echo '<table class="widefat striped wpcpm-list wpcpm-app-answers"><tbody>';
		}

		foreach ( self::fields() as $column => $spec ) {
			$column = (string) $column;
			$label  = ! empty( $spec['label'] ) ? (string) $spec['label'] : $column;

			if ( self::COL_TIER === $column ) {
				self::render_older_answers( $fields, $parts );
			}

			if ( self::COL_CONSENT === $column ) {
				$label = self::consent_heading( get_post_meta( (int) $post->ID, self::META_CONSENT, true ), $label );
			}

			if ( self::COL_LOGO === $column ) {
				$count = ( $logos['colour'] > 0 ? 1 : 0 ) + ( $logos['white'] > 0 ? 1 : 0 );
				$value = $count > 0
					? sprintf(
						/* translators: %s: how many logo files. */
						_n( '%s file, shown below.', '%s files, shown below.', $count, 'wpcredits-program-manager' ),
						number_format_i18n( $count )
					)
					: '';
			} elseif ( self::COL_CONSENT === $column ) {
				$value = self::consent_line( get_post_meta( (int) $post->ID, self::META_CONSENT, true ) );
			} elseif ( self::COL_TIER === $column ) {
				$value = self::tier_answer( $fields )['label'];
			} else {
				$answer = isset( $fields[ $column ] ) ? $fields[ $column ] : '';
				$value  = is_array( $answer ) ? implode( ', ', array_map( 'strval', $answer ) ) : (string) $answer;
			}

			self::render_answer_row( $label, $column, $value, $parts );
		}

		echo $parts ? WPCPM_UI::table_close() : '</tbody></table>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup.
	}

	/**
	 * The answers table's two columns on the shared parts: the question, a row header, and the answer.
	 *
	 * @return array[]
	 */
	private static function answer_columns() {
		return array(
			array(
				'key'    => 'question',
				'label'  => '',
				'kind'   => 'text',
				'header' => true,
			),
			array(
				'key'   => 'answer',
				'label' => '',
				'kind'  => 'text',
			),
		);
	}

	/**
	 * The rows of the questions the form no longer asks, for an application that answered them.
	 *
	 * Only a scalar answer with something in it is printed: the support question was one radio
	 * group, so an older application holds one of its choices as a string, and a row for an empty
	 * one would say "no answer" to a question nobody is asked any more. Printed as stored, escaped,
	 * and never checked against `OPTION_CHOICES`: it is what the applicant was offered then.
	 *
	 * @param array $fields The stored answers, keyed by column name.
	 * @param bool  $parts  Whether to draw on the shared parts.
	 */
	private static function render_older_answers( array $fields, $parts = false ) {
		foreach ( self::retired() as $column => $label ) {
			$answer = isset( $fields[ $column ] ) && is_scalar( $fields[ $column ] ) ? trim( (string) $fields[ $column ] ) : '';

			if ( '' === $answer ) {
				continue;
			}

			self::render_answer_row( $label, (string) $column, $answer, $parts );
		}
	}

	/**
	 * One row of the answers table: the question as the applicant read it, the column under it,
	 * and the answer, or a quiet "no answer".
	 *
	 * @param string $label  The question's words.
	 * @param string $column The column the answer is stored under.
	 * @param string $value  The answer, as text.
	 * @param bool   $parts  Whether to draw on the shared parts: a row of the key and value table, with no column.
	 */
	private static function render_answer_row( $label, $column, $value, $parts = false ) {
		if ( $parts ) {
			list( $question, $answer ) = self::answer_columns();

			$empty = '' === trim( (string) $value );
			$row   = WPCPM_UI::row_open() . WPCPM_UI::cell( $question, esc_html( $label ) )
				. WPCPM_UI::cell( $answer, $empty ? esc_html__( 'no answer', 'wpcredits-program-manager' ) : esc_html( $value ), $empty ? 'empty' : '' )
				. WPCPM_UI::row_close();

			echo $row; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped here and in WPCPM_UI.

			return;
		}

		printf(
			'<tr><th scope="row">%1$s<br /><code class="wpcpm-inst-record">%2$s</code></th><td>%3$s</td></tr>',
			esc_html( $label ),
			esc_html( $column ),
			'' !== trim( (string) $value )
				? esc_html( $value )
				: '<span class="wpcpm-inst-muted">' . esc_html__( 'no answer', 'wpcredits-program-manager' ) . '</span>'
		);
	}

	/**
	 * The consent row's heading: the sentence the applicant agreed to, as the record holds it, or the
	 * form's own words when it holds none.
	 *
	 * The answers table prints each question as the applicant read it, and the consent sentence
	 * changed in 1.123.24, when the form began linking the WordPress.org privacy policy: an
	 * application filed before is headed with the words its applicant agreed to, which named the
	 * site's own policy, and not with today's.
	 *
	 * @param mixed  $consent The stored evidence.
	 * @param string $label   The form's words for the question today.
	 * @return string
	 */
	private static function consent_heading( $consent, $label ) {
		return is_array( $consent ) && isset( $consent['sentence'] ) && is_string( $consent['sentence'] ) && '' !== trim( $consent['sentence'] ) ? $consent['sentence'] : (string) $label;
	}

	/**
	 * The consent record in one sentence.
	 *
	 * Two shapes, both read here: a record made before 1.123.24 names the site's own privacy page
	 * and the time it was last changed, which the last sentence prints; one made since names the
	 * WordPress.org privacy policy with no modified time, which a page on another site does not
	 * give this one, so it ends with the address.
	 *
	 * @param mixed $consent The stored evidence.
	 * @return string
	 */
	private static function consent_line( $consent ) {
		if ( ! is_array( $consent ) || empty( $consent ) ) {
			return __( 'No consent record was stored with this application.', 'wpcredits-program-manager' );
		}

		$at    = isset( $consent['at'] ) ? (int) $consent['at'] : 0;
		$parts = array(
			$at > 0
				? sprintf(
					/* translators: %s: date and time. */
					__( 'Agreed %s.', 'wpcredits-program-manager' ),
					wp_date( 'Y-m-d H:i', $at )
				)
				: __( 'Agreed; no time was recorded.', 'wpcredits-program-manager' ),
		);

		if ( ! empty( $consent['sentence'] ) ) {
			$parts[] = (string) $consent['sentence'];
		}

		if ( ! empty( $consent['url'] ) ) {
			$parts[] = sprintf(
				/* translators: %s: privacy policy address. */
				__( 'Policy: %s', 'wpcredits-program-manager' ),
				(string) $consent['url']
			);
		}

		if ( ! empty( $consent['modified'] ) ) {
			$parts[] = sprintf(
				/* translators: %s: date the privacy policy was last changed. */
				__( 'The policy was last changed %s; anything later than the agreement above is not what they read.', 'wpcredits-program-manager' ),
				(string) $consent['modified']
			);
		}

		return implode( ' ', $parts );
	}

	/**
	 * The logo files, from the Media Library.
	 *
	 * @param WP_Post $post  The application.
	 * @param bool    $parts Whether to draw on the shared parts: the heading an in-card heading.
	 */
	private static function render_logos( WP_Post $post, $parts = false ) {
		$logos  = self::logos_of( (int) $post->ID );
		$labels = array(
			'colour' => __( 'In color', 'wpcredits-program-manager' ),
			'white'  => __( 'In white, for a dark background', 'wpcredits-program-manager' ),
		);

		echo $parts ? WPCPM_UI::heading( __( 'Logo', 'wpcredits-program-manager' ), 'h5' ) : '<h3>' . esc_html__( 'Logo', 'wpcredits-program-manager' ) . '</h3>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::heading() and here.

		if ( $logos['colour'] < 1 && $logos['white'] < 1 ) {
			// On the shared parts the parts' muted empty line, as the base matches' (Task 18f); today's paragraph elsewhere.
			echo $parts ? WPCPM_UI::list_empty( __( 'No logo file was sent. The company can upload one on the Sponsor Dashboard after approval.', 'wpcredits-program-manager' ) ) : '<p>' . esc_html__( 'No logo file was sent. The company can upload one on the Sponsor Dashboard after approval.', 'wpcredits-program-manager' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::list_empty() and here.

			return;
		}

		if ( $parts ) {
			self::render_logos_parts( $logos, $labels );

			return;
		}

		echo '<div class="wpcpm-sapp-logos">';

		foreach ( $labels as $half => $label ) {
			if ( $logos[ $half ] < 1 ) {
				continue;
			}

			// The half named on the figure, so the stylesheet can give the white version its dark
			// ground whether or not the color one came with it.
			printf(
				'<figure class="wpcpm-sapp-logo wpcpm-sapp-logo--%3$s">%1$s<figcaption>%2$s</figcaption></figure>',
				wp_get_attachment_image( (int) $logos[ $half ], 'medium' ),
				esc_html( $label ),
				esc_attr( sanitize_html_class( (string) $half ) )
			);
		}

		echo '</div>';
	}

	/**
	 * The logo files on the shared parts (`render_details()`, the Administrator Dashboard's card): the
	 * logos part, each figure framed, the white version on the ink ground, its caption muted under it.
	 *
	 * @param array    $logos  `logos_of()`'s two attachment IDs.
	 * @param string[] $labels Each half's caption.
	 */
	private static function render_logos_parts( array $logos, array $labels ) {
		echo '<div class="wpcpm-ui-logos">';

		foreach ( $labels as $half => $label ) {
			if ( $logos[ $half ] < 1 ) {
				continue;
			}

			printf(
				'<figure class="wpcpm-ui-logo%3$s">%1$s<figcaption class="wpcpm-ui-logo__caption">%2$s</figcaption></figure>',
				wp_get_attachment_image( (int) $logos[ $half ], 'medium', false, array( 'class' => 'wpcpm-ui-logo__img' ) ),
				esc_html( $label ),
				'white' === $half ? ' wpcpm-ui-logo--white' : ''
			);
		}

		echo '</div>';
	}

	/**
	 * What the sponsors index already holds under this company's name or website.
	 *
	 * The name is the one in `META_FIELDS`, as it is in `has_open_duplicate()` and for the same
	 * reason: `post_title` has been through kses, so "Smith & Jones" is stored
	 * there as "Smith &amp; Jones" and matches nothing in the index.
	 *
	 * @param WP_Post $post  The application.
	 * @param bool    $parts Whether to draw on the shared parts: the heading an in-card heading.
	 */
	private static function render_base_matches( WP_Post $post, $parts = false ) {
		$fields  = self::fields_of( $post );
		$matches = self::index_matches( self::name_of( $fields ), self::website_of( $fields ) );

		echo $parts ? WPCPM_UI::heading( __( 'What the site already has', 'wpcredits-program-manager' ), 'h5' ) : '<h3>' . esc_html__( 'What the site already has', 'wpcredits-program-manager' ) . '</h3>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::heading() and here.

		// On the shared parts the sentences are the parts' intro, and each match a list row: its name and status, never
		// its record key (design ruling F: a stored record's key is not printed on the parts).
		if ( $parts ) {
			self::render_base_matches_parts( $matches );

			return;
		}

		if ( empty( $matches ) ) {
			echo '<p>' . esc_html__( 'No sponsor on the site carries this name or this website. Approving creates one.', 'wpcredits-program-manager' ) . '</p>';

			return;
		}

		echo '<p>' . esc_html( self::matches_sentence() ) . '</p>';
		echo '<ul class="wpcpm-app-matches">';

		foreach ( $matches as $record => $row ) {
			printf(
				'<li><span class="wpcpm-inst-name__text">%1$s</span> <code class="wpcpm-inst-record">%2$s</code> %3$s</li>',
				esc_html( '' !== trim( (string) $row['name'] ) ? trim( (string) $row['name'] ) : __( '(no name)', 'wpcredits-program-manager' ) ),
				esc_html( (string) $record ),
				esc_html( '' !== (string) $row['status'] ? (string) $row['status'] : __( 'no status', 'wpcredits-program-manager' ) )
			);
		}

		echo '</ul>';
	}

	/**
	 * What to do when the site already holds a sponsor like this one, by where its accounts are made.
	 *
	 * @return string Translated and not escaped.
	 */
	private static function matches_sentence(): string {
		return WPCPM_Admin_Redirects::sponsors_moved()
			? __( 'These sponsors match on the name or on the website. Approving creates a second record. If one of them is this company, reject the application, then open the company under All sponsors and use Add this person under Accounts.', 'wpcredits-program-manager' )
			: __( 'These sponsors match on the name or on the website host. Approving creates a second record: if this is the same company, reject the application and attach the person\'s account from Manage accounts on the Sponsors screen\'s Accounts tab, or use Create account on its No account view for an Approved sponsor with no account.', 'wpcredits-program-manager' );
	}

	/**
	 * The matches on the shared parts: today's sentences as the parts' intro, each match a list row.
	 *
	 * @param array $matches `index_matches()`'s rows, by record key.
	 */
	private static function render_base_matches_parts( array $matches ) {
		if ( empty( $matches ) ) {
			// The parts' muted empty line, as the logo's (Task 18f).
			echo WPCPM_UI::list_empty( __( 'No sponsor on the site carries this name or this website. Approving creates one.', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::list_empty().

			return;
		}

		$out = WPCPM_UI::intro( self::matches_sentence() )
			// No row carries a tag, so each row's status sits under its name (Task 18c).
			. WPCPM_UI::list_open( array( 'facts' => 'under' ) );

		foreach ( $matches as $row ) {
			$out .= WPCPM_UI::row(
				array(
					'name'  => '' !== trim( (string) $row['name'] ) ? trim( (string) $row['name'] ) : __( '(no name)', 'wpcredits-program-manager' ),
					'facts' => array( '' !== (string) $row['status'] ? (string) $row['status'] : __( 'no status', 'wpcredits-program-manager' ) ),
				)
			);
		}

		echo $out . WPCPM_UI::list_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI.
	}

	/**
	 * What the form's checks made of this submission, in plain words.
	 *
	 * Printed for every application and not only for a held one: two of the checks hold
	 * nothing by themselves, and "nothing was flagged" is evidence too.
	 *
	 * @param WP_Post $post  The application.
	 * @param string  $state Its state.
	 */
	private static function render_signals( WP_Post $post, $state ) {
		$held    = self::STATE_HELD === (string) $state;
		$signals = self::signals_of( $post );
		$labels  = self::signal_labels();

		printf(
			'<h3>%s</h3>',
			esc_html(
				$held
					? __( 'Why this application is held', 'wpcredits-program-manager' )
					: __( 'What the checks made of it', 'wpcredits-program-manager' )
			)
		);

		if ( $held ) {
			// A row marked `mail-failed` or `mail-ceiling` was sent no acknowledgement, so its paragraph does
			// not say it was; every other held row keeps the paragraph it had.
			echo '<p>' . esc_html(
				array() !== array_intersect( array( 'mail-failed', 'mail-ceiling' ), $signals )
					? __( 'Holding spares the Administrators a message and nothing more. None of these checks refused anything: each one holds a row for a person to look at, which is what this is.', 'wpcredits-program-manager' )
					: __( 'Holding spares the Administrators a message and nothing more. The applicant was acknowledged exactly as any other was, and none of these checks refused anything: each one holds a row for a person to look at, which is what this is.', 'wpcredits-program-manager' )
			) . '</p>';
		}

		if ( empty( $signals ) ) {
			echo '<p>' . esc_html(
				$held
					? __( 'No check recorded anything against it. The state says held and nothing says why, so decide it on what is on it.', 'wpcredits-program-manager' )
					: __( 'Nothing. Every check the form makes passed.', 'wpcredits-program-manager' )
			) . '</p>';

			return;
		}

		echo '<ul class="wpcpm-app-signals">';

		foreach ( $signals as $signal ) {
			printf(
				'<li>%s</li>',
				esc_html(
					isset( $labels[ $signal ] )
						? $labels[ $signal ]
						: sprintf(
							/* translators: %s: the signal's slug. */
							__( 'A check this screen has no words for yet recorded "%s".', 'wpcredits-program-manager' ),
							$signal
						)
				)
			);
		}

		echo '</ul>';
	}

	/**
	 * What was noticed about an application, on the Administrator Dashboard's card, as plain sentences: that a held one
	 * waits for a person, then each reason in the checks' own words, and that Approve is refused where its address already
	 * has an account. Nothing is printed for one on which nothing was noticed. A decided one leaves out the two marks that
	 * only matter before a decision.
	 *
	 * @param WP_Post $post The application.
	 */
	public static function render_checks( WP_Post $post ) {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			return;
		}

		$state   = self::state_of( $post );
		$decided = in_array( $state, self::decided_states(), true );
		$labels  = self::signal_labels();
		$marks   = array( self::SIGNAL_DUPLICATE, self::SIGNAL_IN_BASE );
		$noted   = array_diff( self::signals_of( $post ), $decided ? $marks : array() );
		$lines   = array();

		foreach ( $noted as $signal ) {
			/* translators: %s: the signal's slug. */
			$lines[] = $labels[ $signal ] ?? sprintf( __( 'A check this screen has no words for yet recorded "%s".', 'wpcredits-program-manager' ), $signal );
		}

		if ( self::STATE_HELD === $state ) {
			// The two marks, and what became of the acknowledgement and of the logo files, hold nothing (`render_queue_row()`).
			$holds = array_diff( $noted, $marks, array( 'files-skipped', 'mail-failed', 'mail-ceiling' ) );

			array_unshift( $lines, array() === $holds ? __( 'Held for a person to look at, and no check says why. Decide on what the application says.', 'wpcredits-program-manager' ) : __( 'Held for a person to look at. Nothing was refused.', 'wpcredits-program-manager' ) );
		}

		if ( ! $decided && self::email_conflict( (int) $post->ID, self::email_of_post( $post ) ) ) {
			$lines[] = __( 'This email address already belongs to an account on this site, so Approve is refused. Ask the company for another address. If the company is a sponsor here already, reject this application.', 'wpcredits-program-manager' );
		}

		if ( array() !== $lines ) {
			echo WPCPM_UI::intro( implode( ' ', $lines ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
		}
	}

	/**
	 * Every signal the form can record, in the manager's words.
	 *
	 * @return array<string, string>
	 */
	public static function signal_labels() {
		return array(
			'honeypot'               => __( 'A field no visitor can see was filled in, which is what an automated submission does and a person cannot.', 'wpcredits-program-manager' ),
			'dwell'                  => sprintf(
				/* translators: %s: a number of seconds. */
				__( 'It came without the code the form gives a browser, or less than %s seconds after the page was opened.', 'wpcredits-program-manager' ),
				number_format_i18n( WPCPM_Form_Guard::MIN_SECONDS )
			),
			'dwell-fast'             => sprintf(
				/* translators: %s: a number of seconds. */
				__( 'It was sent again less than %s seconds after the form was redrawn, which is what somebody correcting one answer does rather than what a script does. Nothing about the application was refused.', 'wpcredits-program-manager' ),
				number_format_i18n( WPCPM_Form_Guard::MIN_SECONDS )
			),
			'disallowed'             => __( 'Something written on it matches this site\'s comment disallowed list.', 'wpcredits-program-manager' ),
			'links'                  => sprintf(
				/* translators: %s: a number of links. */
				__( 'The answers hold %s links or more.', 'wpcredits-program-manager' ),
				number_format_i18n( WPCPM_Form_Guard::MAX_LINKS )
			),
			'name-is-contact'        => __( 'The company and the contact person have the same name, as in much spam.', 'wpcredits-program-manager' ),
			'site-ceiling'           => sprintf(
				/* translators: %s: how many applications a day the site accepts before it starts holding them. */
				__( 'The site had already taken %s sponsor applications that day, so this one was kept and held instead of being refused. It says nothing about the application itself.', 'wpcredits-program-manager' ),
				number_format_i18n( WPCPM_Form_Guard::PER_DAY )
			),
			'files-skipped'          => __( 'The site had already taken the day\'s applications when this one arrived, so the logo files it came with were not read or kept. The company can send the logo after approval; nothing else about the application was affected.', 'wpcredits-program-manager' ),
			'mail-ceiling'           => __( 'The day\'s limit on acknowledgements had been reached when it arrived, so no message was sent to the applicant.', 'wpcredits-program-manager' ),
			'mail-failed'            => __( 'The acknowledgement could not be handed off when it arrived, so no message was sent to the applicant.', 'wpcredits-program-manager' ),
			self::SIGNAL_DUPLICATE   => __( 'Another open application already named this company or this address. Nothing is ever merged: open both and decide.', 'wpcredits-program-manager' ),
			self::SIGNAL_IN_BASE     => __( 'The site already holds a sponsor with this name or website. Approving creates a second record.', 'wpcredits-program-manager' ),
			self::SIGNAL_LOGO_FAILED => __( 'A logo file was accepted but the Media Library refused to store it. The company can upload it again after approval.', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * The decisions for one application, by ID, wherever a card has only the facts.
	 *
	 * The capability is asked here and not at the call site alone, the way both sibling
	 * `render_decision()` methods do it (`WPCPM_Sponsor_Agreement`, `WPCPM_Sponsor_Posts`).
	 * This prints an applicant's company, website, contact person and email address and mints
	 * the decision nonces, and the guarantee used to live entirely outside the method: the next
	 * caller would have inherited nothing.
	 *
	 * @param int    $post_id The application.
	 * @param string $return  `WPCPM_Return::DASHBOARD` when drawn on the Administrator Dashboard, else ''.
	 */
	public static function render_decision( $post_id, $return = '' ) {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			return;
		}

		$post = self::application( $post_id );

		if ( null === $post ) {
			return;
		}

		// Called only from the Administrator Dashboard, on the shared parts. The wp-admin Sponsors screen draws the same
		// forms through `render_open()`, which never comes here, so it keeps today's markup.
		self::render_decide_area( $post, self::state_of( $post ), (string) $return );
	}

	/**
	 * Every decision the state allows on one application, as one Decide area (`WPCPM_UI::decide()`, design 2.6), drawn
	 * on the Administrator Dashboard.
	 *
	 * The decisions are the ones `render_actions()` draws as forms, in the same order and posting the same fields: each
	 * `render_decision_form()` hands its decision to the area instead of printing a form (`decision()`). Approve opens a
	 * panel of its own, since its Test sponsor box is a field; Ask a question and Reject open a panel each, printed open
	 * when the last press left typing for this application's box or refused it; Reject as spam and Put back in the
	 * queue act from the row with the question they ask today. A box the last press refused outranks one that only kept
	 * its typing for which panel is printed open. The area's id and the boxes' ids carry the application's ID, so two
	 * applications on one card repeat none. The area has no heading; its buttons name the company to a screen reader.
	 *
	 * @param WP_Post $post  The application.
	 * @param string  $state Its state.
	 * @param string  $where `WPCPM_Return::DASHBOARD`.
	 */
	private static function render_decide_area( WP_Post $post, $state, $where ) {
		// What the press was refused for, read once from the outcome it left on the channel the dashboard's message
		// reads (`WPCPM_Flash::take()` memoizes, so it is the sentence the card prints).
		self::$decide_status = class_exists( 'WPCPM_Institutions' ) ? sanitize_key( (string) WPCPM_Flash::take( WPCPM_Institutions::FLASH ) ) : '';
		self::$decide_into   = array();

		try {
			self::render_actions( $post, $state, $where, false );

			$decisions = self::decided();
		} finally {
			self::$decide_into   = null;
			self::$decide_status = '';
		}

		if ( empty( $decisions ) ) {
			return;
		}

		$refusal = in_array( true, array_column( $decisions, 'refused' ), true );

		foreach ( $decisions as $i => $decision ) {
			if ( $refusal && empty( $decision['refused'] ) ) {
				$decisions[ $i ]['open'] = false;
			}
		}

		$area = WPCPM_UI::decide(
			array(
				'id'        => 'wpcpm-decide-sapp-' . (int) $post->ID,
				// No heading: it would stand alone over one row of buttons, so each button names the company instead.
				'title'     => '',
				'context'   => self::stored_name( $post ),
				// Drawn on the Administrator Dashboard alone, which is never wp-admin.
				'side'      => 'front',
				'says'      => self::decide_says( array_column( $decisions, 'key' ) ),
				// One asked a question waits on the applicant, as its row says, unless its approval stopped halfway.
				'waits'     => in_array( $state, self::open_states(), true ) && ( self::STATE_INFO !== $state || self::half_done( (int) $post->ID ) ),
				'decisions' => $decisions,
			)
		);

		echo $area; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::decide(); the hidden inputs in decision()'s callable, the Test sponsor box in decision().
	}

	/**
	 * Who gets an email from the buttons that act at once, printed over them: nobody, by each handler (`handle_spam()`,
	 * `handle_reopen()`, `handle_purge()`). Approve, Ask a question and Reject say their own in their panels.
	 *
	 * @param string[] $keys The decisions drawn, by their keys in `decision()`.
	 * @return string '' when none of them acts at once.
	 */
	private static function decide_says( array $keys ) {
		$reopen = in_array( 'reopen', $keys, true );

		if ( in_array( 'spam', $keys, true ) ) {
			return $reopen ? __( 'Reject as spam and Put back in the queue email nobody.', 'wpcredits-program-manager' ) : __( 'Reject as spam emails nobody.', 'wpcredits-program-manager' );
		}

		if ( in_array( 'purge', $keys, true ) ) {
			return $reopen ? __( 'Put back in the queue and Delete for good email nobody.', 'wpcredits-program-manager' ) : __( 'Delete for good emails nobody.', 'wpcredits-program-manager' );
		}

		return '';
	}

	/**
	 * The decisions handed on since `render_decide_area()` began collecting them.
	 *
	 * @return array[]
	 */
	private static function decided() {
		return is_array( self::$decide_into ) ? self::$decide_into : array();
	}

	/**
	 * One decision as `WPCPM_UI::decide()` takes it, from the arguments `render_decision_form()` draws its form with:
	 * the same hidden fields under the same nonce (printed with no id, `WPCPM_UI::nonce()`), the same box under the same
	 * name and bounds (its id the field's name and the application's ID, as today), Approve's Test sponsor box as
	 * today, and the same question before it posts.
	 *
	 * A box holding typing is tied to the refusal only when the outcome is one of its own form's refusals and its form
	 * is the one the last refusal kept (`WPCPM_Typed_Text::is_last()`): the outcome names no application, and another
	 * application's box may hold typing an earlier press kept, which no page drew. Asked here, in the dashboard's path
	 * alone; the forms the Sponsors screen draws read neither.
	 *
	 * @param WP_Post $post The application.
	 * @param array   $args `render_decision_form()`'s, merged with its defaults and the parts' own.
	 * @return array
	 */
	private static function decision( WP_Post $post, array $args ) {
		$keys    = array(
			self::ACTION_APPROVE => 'approve',
			self::ACTION_INFO    => 'info',
			self::ACTION_REJECT  => 'reject',
			self::ACTION_SPAM    => 'spam',
			self::ACTION_REOPEN  => 'reopen',
			self::ACTION_PURGE   => 'purge',
		);
		$post_id = (int) $post->ID;
		$fields  = '';
		$open    = false;
		$refused = false;

		if ( '' !== $args['field'] ) {
			$field_id = $args['field'] . '-' . $post_id;
			$kept     = is_string( $args['kept'] ) ? $args['kept'] : null;
			$problem  = '';
			$messages = self::manager_messages();

			if ( null !== $kept && in_array( self::$decide_status, (array) $args['refused'], true ) && isset( $messages[ self::$decide_status ][1] ) && WPCPM_Typed_Text::is_last( (string) $args['form'] ) ) {
				$problem = (string) $messages[ self::$decide_status ][1];
			}

			$attrs = array( 'maxlength' => (int) WPCPM_Typed_Text::drawn_limit( '', self::MAX_NOTE ) );

			if ( $args['required'] ) {
				$attrs['minlength'] = (int) self::MIN_NOTE;
			}

			$fields  = WPCPM_UI::field(
				array(
					'id'      => $field_id,
					'name'    => $args['field'],
					'label'   => (string) $args['note_label'],
					'hint'    => (string) $args['note_hint'],
					// Required where today's box is; Optional otherwise: `handle_reject()` takes an empty reason (Task 18a).
					'need'    => $args['required'] ? 'required' : 'optional',
					'type'    => 'textarea',
					'rows'    => 3,
					'value'   => null !== $kept ? $kept : '',
					'attrs'   => $attrs,
					'problem' => $problem,
				)
			);
			$open    = null !== $kept;
			$refused = '' !== $problem;

			// The card's message, the refusal sentence, leads to this box.
			if ( $refused && class_exists( 'WPCPM_Dashboard_Card' ) ) {
				WPCPM_Dashboard_Card::lead_to( $field_id );
			}
		} elseif ( is_bool( $args['test'] ) ) {
			// Approve's own box (1.123.18): one checkbox that is its own question, in today's words, under today's name
			// and value, ticked exactly when today's is.
			$fields = WPCPM_UI::choices(
				array(
					'id'      => 'wpcpm_test-' . $post_id,
					'name'    => 'wpcpm_test',
					'type'    => 'checkbox',
					'options' => array( '1' => __( 'Test sponsor: not listed publicly', 'wpcredits-program-manager' ) ),
					'checked' => $args['test'] ? '1' : '',
				)
			);
		}

		$opener = (string) $args['opener'];
		$return = (string) $args['return'];
		$action = (string) $args['action'];

		return array(
			'key'           => isset( $keys[ $action ] ) ? $keys[ $action ] : $action,
			'label'         => '' !== $opener ? $opener : (string) $args['label'],
			'confirm_label' => '' !== $opener ? (string) $args['label'] : (string) $args['confirm_label'],
			'kind'          => (string) $args['kind'],
			// No class: the old form's `wpcpm-app-action` is styled by the old screens, and the area's row lays its
			// forms out itself. The guard against a second press is the form's, as today.
			'form_attrs'    => array(
				'method'          => 'post',
				'action'          => admin_url( 'admin-post.php' ),
				'data-wpcpm-once' => true,
				'data-wpcpm-busy' => __( 'Working', 'wpcredits-program-manager' ),
			),
			'hidden'        => static function () use ( $post_id, $action, $return ) {
				echo WPCPM_UI::nonce( $action . '_' . $post_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::nonce().
				printf( '<input type="hidden" name="action" value="%s" />', esc_attr( $action ) );
				printf( '<input type="hidden" name="%1$s" value="%2$d" />', esc_attr( self::FIELD_APPLICATION ), (int) $post_id );

				if ( class_exists( 'WPCPM_Return' ) ) {
					WPCPM_Return::field( $return, self::RETURN_ANCHOR );
				}
			},
			// What the press does and who is emailed, before the button that does it.
			'fields'        => ( '' !== $args['says'] ? WPCPM_UI::intro( $args['says'] ) : '' ) . $fields,
			'confirm'       => (string) $args['confirm'],
			'open'          => $open,
			// Read by render_decide_area() alone, which lets a refusal outrank kept typing; decide() ignores it.
			'refused'       => $refused,
		);
	}

	/*
	 * Retention
	 * --------------------------------------------------------------------
	 */

	/**
	 * Delete the applications the retention settings say have been kept long enough.
	 *
	 * The daily `CRON_PURGE` run. Three settings, each in days, and **0 means never**: an
	 * approved application is the paper trail behind a record and an account, and the default
	 * keeps it forever on purpose. The clock runs from the last thing that happened to the row
	 * and not from the submission, so lengthening a setting gives every row the longer life.
	 * The files go with a spam, held or rejected row and stay with an approved one (`forget()`).
	 * The run never re-reads a state before deleting: it rests on every state change writing
	 * an event with its time (`add_event()`), so a reopen that lands during the run moves the
	 * row's last decision past the cutoff and the row is skipped.
	 *
	 * **A held row is kept as long as a rejected one and then goes the same way** (FANON-3).
	 * Held is an open state and nothing removed one: a flood past the day's degrade left one
	 * private row per submission, with its logo files, in the queue for ever. It shares the
	 * rejection's setting rather than owning a fourth, because it is the same question ("how
	 * long is an application nobody let in kept?") and a manager who reads a held row can still
	 * decide it, which starts its clock again.
	 *
	 * @return int How many were deleted.
	 */
	public static function purge() {
		$retention = array(
			self::STATE_SPAM     => 'application_spam_days',
			self::STATE_REJECTED => 'application_rejected_days',
			self::STATE_HELD     => 'application_rejected_days',
			self::STATE_APPROVED => 'application_approved_days',
		);

		$purged = 0;

		foreach ( $retention as $state => $setting ) {
			$days = (int) WPCPM_Settings::get_value( $setting, 0 );

			if ( $days < 1 ) {
				continue;
			}

			$cutoff = time() - ( $days * DAY_IN_SECONDS );

			foreach ( self::applications( array( $state ) ) as $post ) {
				if ( ! $post instanceof WP_Post || self::decided_at( $post ) > $cutoff ) {
					continue;
				}

				if ( self::forget( $post, $days, 0 ) ) {
					++$purged;
				}
			}
		}

		return $purged;
	}

	/**
	 * When an application was last decided: the newest row of its own history, or when it
	 * arrived for a row with no history at all.
	 *
	 * @param WP_Post $post The application.
	 * @return int Unix time, UTC.
	 */
	private static function decided_at( WP_Post $post ) {
		$latest = 0;

		foreach ( (array) get_post_meta( (int) $post->ID, self::META_EVENT, false ) as $event ) {
			if ( is_array( $event ) && isset( $event['at'] ) && (int) $event['at'] > $latest ) {
				$latest = (int) $event['at'];
			}
		}

		return $latest > 0 ? $latest : (int) get_post_time( 'U', true, $post );
	}

	/**
	 * Delete every application. Called on uninstall.
	 *
	 * The files of an application nobody approved go with it, as they do in `forget()`; an
	 * approved application's attachments are the sponsor's logo in the Media Library and stay,
	 * which spec section 11 promises. Post meta goes with the posts. The page itself stays,
	 * as every page the plugin creates does: a page is site content.
	 */
	public static function delete_all() {
		$applications = get_posts(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'any',
				'numberposts' => -1,
			)
		);

		foreach ( (array) $applications as $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}

			if ( self::STATE_APPROVED !== self::state_of( $post ) ) {
				foreach ( self::logos_of( (int) $post->ID ) as $attachment_id ) {
					if ( $attachment_id > 0 ) {
						wp_delete_attachment( $attachment_id, true );
					}
				}
			}

			wp_delete_post( (int) $post->ID, true );
		}

		delete_option( self::OPT_PAGE );
		delete_option( self::OPT_LOG );
		delete_option( self::OPT_BACKFILL );
	}
}
