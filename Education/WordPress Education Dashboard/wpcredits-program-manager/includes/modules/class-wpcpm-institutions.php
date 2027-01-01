<?php
/**
 * Institutions module.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Module 3 - Institutions.
 *
 * The program's side of the partnership with a school: the pipeline of institution records
 * read from Airtable, the roster index the students sync builds per institution, the state
 * of each Collaboration Agreement, and the reconciliation between the two Airtable tables
 * that describe the same students.
 *
 * The screen is six tabs by the job a manager comes to do (`TABS`), the queue first because it
 * is the tab the screen opens on: Waiting for review, the applications, the signed agreements
 * and the requests from institutions, read here and decided on the Administrator Dashboard, each
 * row linking to its place there, with an application opened from it drawn in the list's place,
 * where one past the window the Administrator Dashboard's card lists is decided; Pipeline, every
 * record by stage, and the consent report; Accounts, the accounts locked for
 * the day, the invitations and the institution accounts list, whose No account view lists the
 * Confirmed institutions with no account yet and creates the missing ones, with one institution's
 * members, its Manage members view, drawn in the list's place; Semester reports;
 * Agreements, the agreements to record on file, the discrepancies and the template; and Sync and
 * storage, the sync, the reconciliation and the storage probe. Each tab reads what it draws and
 * nothing else, and a press comes back to the tab it was made on.
 *
 * The Accounts tab is the accounts screen every audience's module shares
 * (`WPCPM_Accounts_Screen`): its load hook, its list's form and the presses made in it, a row's
 * invitation and the rows-per-page choice. What is the institutions' own is here: the words, the
 * table, the invitations card, the six tabs around the list, and the accounts provisioning creates.
 *
 * The screen is an Administrator's. It reads the pipeline index, the roster counts, the
 * countries map and the per-institution agreement options, and Airtable itself only for the
 * search an opened application asks for: a render that paged the base would take the rate
 * limit away from the syncs, and a number read live cannot say when it was true. Every card
 * prints the read time its numbers came from instead.
 */
class WPCPM_Institutions extends WPCPM_Sync_Module {

	// The screen's load hook is this class's own (`load_screen()`), which leaves the list unbuilt
	// where the Accounts tab draws one institution's members in its place, and runs the shared one,
	// kept under another name, for every other request of the tab.
	use WPCPM_Accounts_Screen {
		load_screen as private load_accounts_list;
	}

	/**
	 * The decisions `render_decision_form()` hands on instead of printing, while one Decide area is being
	 * built (`render_decide_area()`); null the rest of the time, when every decision prints its own form.
	 *
	 * @var array[]|null
	 */
	private $decide_into = null;

	const ACTION_SYNC   = 'wpcpm_institutions_sync';
	const ACTION_CANCEL = 'wpcpm_institutions_cancel';
	const ACTION_PROBE  = 'wpcpm_institutions_probe';
	const ACTION_TICK   = 'wpcpm_institutions_tick';

	/**
	 * The screen's tabs, slug => label, in the bar's order: by the job a manager opens the screen
	 * for, the queue first, which is the tab the screen opens on. English, as a constant has to hold
	 * them; `tab_labels()` translates them.
	 *
	 * Two slugs are fixed from outside the screen: `accounts`, the one every audience's accounts list
	 * links its own pages to, and `sync`, the one the health rows link every audience's sync at.
	 */
	const TABS = array(
		'queue'            => 'Waiting for review',
		'pipeline'         => 'Pipeline',
		self::TAB_ACCOUNTS => 'Accounts',
		'reports'          => 'Semester reports',
		'agreements'       => 'Agreements',
		self::TAB_SYNC     => 'Sync and storage',
	);

	/** The screen's tab the accounts are on, which every link and form of the list returns to. */
	const TAB_ACCOUNTS = 'accounts';

	/** The screen's tab the Airtable sync is on, which the sync's forms return to. */
	const TAB_SYNC = 'sync';

	/**
	 * The user option the rows-per-page choice is kept in: the institution accounts table's own name,
	 * here too, because the save is hooked at boot, long before that class is loaded.
	 */
	const PER_PAGE_OPTION = 'wpcpm_institutions_per_page';

	/** The flash channel that carries what a press on the ticked rows adds, beside the outcome. */
	const FLASH_DETAIL = 'institutions_admin_detail';

	/** Admin-post action for one row's invitation, sent at once. */
	const ACTION_INVITE = 'wpcpm_institutions_invite';

	/** Admin-post action for inviting every institution account that has never been invited. */
	const ACTION_BULK = 'wpcpm_institutions_bulk_invite';

	/**
	 * Provisioning one institution: a ready row's Create account on the Accounts tab's No account
	 * view. The ticked ones are the view's bulk action, which the list's form carries.
	 */
	const ACTION_PROVISION_ONE = 'wpcpm_institutions_provision_one';

	/**
	 * The query argument that names one institution by its record ID: on the Accounts tab, the
	 * institution whose Manage members view is drawn; on a row's Create account, the institution
	 * the account is created for; and in the reconciliation card's Link control, the institution a
	 * Students row is linked to, which the form posts under it and the handler reads by it.
	 */
	const ARG_INSTITUTION = 'wpcpm_institution';

	/**
	 * How many accounts one Create account on the ticked institutions creates.
	 *
	 * A ceiling and not a page size: forty-two Confirmed institutions is the whole of day
	 * one, and a request that inserts every one of them plus its stamp and its audit row is
	 * the request that times out on a slow host. Whatever is left is still listed on the No
	 * account view afterwards, so pressing it again is the way through.
	 */
	const PROVISION_LIMIT = 25;

	/** How many institutions a Create account that left some out names before "and N more". */
	const PROVISION_NAMES = 5;

	/** Flash channel for this screen's outcomes. */
	const FLASH = 'institutions';

	/**
	 * Flash channel for the sync's `finished` notice and its count (1.123.58), which only the Sync and
	 * storage tab reads. Not `FLASH`: the Administrator Dashboard and the institution panel read that
	 * channel for a word, and the notice is an array.
	 */
	const FLASH_SYNC_FINISHED = 'institutions_sync_finished';

	/**
	 * The one filter the Pipeline tab offers, the Confirmed institutions with no agreement
	 * recorded, as the `wpcpm_filter` query argument.
	 */
	const FILTER_GAP = 'agreement_gap';

	/** The stage of a record the program has set aside as spam, as the index stores it. */
	const STAGE_SPAM = 'SPAM';

	/**
	 * The stages the Pipeline tab leaves out of its counts (1.123.29): the records the program has set
	 * aside, and the ones with no stage at all. Every count on the tab is over the other records
	 * (`counted_rows()`), and these four are listed under the counted ones, folded, each with its own
	 * count. A stage is read trimmed, so "SPAM " is SPAM; a stage this list does not know is counted.
	 *
	 * A fixed list and not a setting: the setting "Institution pipeline stages" says which stages
	 * other screens treat as active, and an Administrator may change it, but what the Pipeline counts
	 * is what a manager compares from one week to the next.
	 */
	const UNCOUNTED_STAGES = array( self::STAGE_SPAM, 'Not Moving Forward', 'Revisit Later', '' );

	/**
	 * Linking one unlinked Students row to an institution, from the reconciliation card.
	 *
	 * A program manager's act and never an institution's. An import preview that answered
	 * "this address is an adoptable Students row" would be a membership oracle a school could
	 * walk address by address, so the import collapses every outside hit to one neutral
	 * refusal and adoption happens here instead.
	 */
	const ACTION_LINK = 'wpcpm_institutions_link';

	/** Flash channel for the link control, read by the card that draws the control. */
	const FLASH_LINK = 'institutions_link';

	/** Where the link control's redirect lands, so the outcome is on screen next to it. */
	const ANCHOR_UNLINKED = 'wpcpm-unlinked';

	/**
	 * The statuses `Add students to Students Reports and Feedback` (`wflXg1xFuiCSG0pXZ`) watches.
	 *
	 * That automation is deployed, and it creates a Students Reports row and a Feedback row as
	 * soon as a Students row holds a name, an address, an institution link and a mentor at one
	 * of these five statuses. A row that already has the other three is one write away from
	 * firing it, and that write is the link this control makes: it is the traced source of the
	 * duplicate reports rows in the base, 18 addresses of them on the reports side.
	 *
	 * Pinned here rather than taken from `student_statuses`: that setting says which statuses
	 * this program tracks and a manager may change it, while this list says what somebody
	 * else's automation does, which no setting on this site can alter. So it goes stale in
	 * silence: `Designer Track` shipped in 1.98.2 and was missing here until 1.99.3, when the
	 * automation's Status condition was read again (10 September 2026). Read it again whenever
	 * a track is added.
	 *
	 * Written out rather than built from the `WPCPM_Program` constants: PHP resolves those on
	 * the first `new` of this class, and the suites that load this class do not load that one.
	 *
	 * Ask `automation_statuses()` rather than this list: it adds every Track Builder track whose
	 * reports automation item is ticked (1.100.0), by a person or by the site when it published one
	 * of the four original tracks, and the Link control's guard reads it.
	 */
	const AUTOMATION_STATUSES = array( 'In Sensei', 'In Sensei Self-onboarding', 'In Sensei 50h', 'Developer Track', 'Designer Track' );

	/**
	 * Why a row may not be linked, and how a press of Link ended.
	 *
	 * One vocabulary for both sides: the card prints the same sentence beside a row it will
	 * not offer a control for that the handler flashes when it refuses the write, so a manager
	 * cannot be told two different things about the same row.
	 */
	const LINK_AUTOMATION     = 'automation';
	const LINK_REPORTS        = 'reports-row';
	const LINK_NO_EMAIL       = 'no-address';
	const LINK_ALREADY        = 'already-linked';
	const LINK_DONE           = 'linked';
	const LINK_BAD_RECORD     = 'bad-record';
	const LINK_NO_INSTITUTION = 'unknown-institution';
	const LINK_NO_CHOICE      = 'link-no-institution';
	const LINK_READ_FAILED    = 'read-failed';
	const LINK_WRITE_FAILED   = 'write-failed';
	const LINK_FROZEN         = 'frozen';

	/** The audit kind a link writes, in the shape `WPCPM_Institution_Agreement::LOG_ON_FILE` uses. */
	const LOG_LINKED = 'student_linked';

	/**
	 * The day the consent checkbox was added to the Airtable application form.
	 *
	 * Every consent-ticked record was created on or after this date and none before it, so a
	 * record created earlier with no tick was collected before the question existed. The
	 * consent card counts those and says so; it never says consent went missing, because it
	 * was not asked.
	 */
	const CONSENT_QUESTION_ADDED = '2026-07-20';

	/**
	 * How many semester reports the card lists.
	 *
	 * A hundred and five institutions and two semesters a year, so the whole set is a page of
	 * its own before long. Newest edit first, because the question this card answers is what
	 * the schools have been doing rather than what they have ever done.
	 */
	const REPORTS_SHOWN = 60;

	/**
	 * The five decisions a manager takes on an application, the confirmation link sent again
	 * (1.123.26), a language the applicant typed added to the list of every form, and the deletion behind them.
	 *
	 * One action apiece rather than one handler reading a posted verb: the nonce is keyed to
	 * the action and the application together, so a nonce harvested from the Reject form of
	 * one application cannot approve another.
	 */
	const ACTION_APPROVE     = 'wpcpm_app_approve';
	const ACTION_INFO        = 'wpcpm_app_info';
	const ACTION_REJECT      = 'wpcpm_app_reject';
	const ACTION_SPAM        = 'wpcpm_app_spam';
	const ACTION_REOPEN      = 'wpcpm_app_reopen';
	const ACTION_RESEND_LINK = 'wpcpm_app_resend_link';
	const ACTION_LANGUAGE    = 'wpcpm_app_language';
	const ACTION_PURGE       = 'wpcpm_app_purge';

	/** The daily retention run, which deletes what the three retention settings say to. */
	const CRON_PURGE = 'wpcpm_purge_applications';

	/**
	 * What each deletion left behind.
	 *
	 * A reference, a state and a date, and never an address or a word of what anybody wrote:
	 * a log that survives the thing it describes must not become the copy of it that the
	 * retention rule was there to remove.
	 */
	const OPT_APP_LOG = 'wpcpm_application_log';

	/** How many rows that log keeps. */
	const APP_LOG_MAX = 200;

	/**
	 * How many rows the queue card draws.
	 *
	 * A ceiling and not a page size, the way `PROVISION_LIMIT` is. The form at
	 * `/institution-application/` (`/apply/` redirects to it) is open to strangers, so how many
	 * rows are waiting is somebody else's decision: a card that drew one per submission would
	 * answer a bad afternoon on the form with a screen nobody can open, which is the screen the
	 * applications need a manager to be able to open. The oldest fifty are the ones whose turn
	 * it is, and the card says when there are more.
	 */
	const QUEUE_MAX = 50;

	/**
	 * Where the menu bubble stops counting.
	 *
	 * The same reason and a harder one: the bubble is drawn on every admin page load, not
	 * only on this screen. Two hundred to match the ceiling `WPCPM_Institution_Agreement::awaiting_review()`
	 * already reads under, and because past it the exact number changes nothing a manager
	 * does next.
	 */
	const COUNT_MAX = 200;

	/** The query argument that opens one application on this screen. */
	// The same spelling `WPCPM_Institution_Application::QUERY_QUEUE` puts in the managers'
	// mail, and deliberately not `wpcpm_application`, which is already the name of the posted
	// answers array on the public form: one word meaning two things is how a deep link ends
	// up opening nothing at all.
	const ARG_APPLICATION = 'wpcpm_app_id';

	/** The form field naming the application every decision is posted for. */
	const FIELD_APPLICATION = 'wpcpm_application';

	/**
	 * A manager's question or reason: long enough to be a sentence, short enough to read.
	 *
	 * The question is the whole of what an applicant is told, so an empty one is refused;
	 * the reason on a rejection is never sent anywhere, so it is optional and only the
	 * ceiling applies to it. Both are counted as typed (`WPCPM_Typed_Text::box_length()`).
	 */
	const MIN_NOTE = 10;
	const MAX_NOTE = 2000;

	/**
	 * What a refused question and a refused Reject keep their typing under, before the application
	 * they are about (`WPCPM_Typed_Text::box_form()`), so what was typed for one applicant comes
	 * back in that application's box of that form and in no other.
	 */
	const TYPED_QUESTION = 'app-question';
	const TYPED_REASON   = 'app-reason';

	/**
	 * The outcomes that refuse the question box, and the Reject box, for its own words (length and
	 * cleaning), in the words `queue_messages()` gives them; a question that could not be sent needs
	 * no change in the box, and only the notice speaks: the box they come back to is marked invalid and carries the sentence beside it
	 * (1.123.58).
	 */
	const QUESTION_REFUSALS = array( 'app-question', 'app-question-loss', 'app-question-long' );
	const REASON_REFUSALS   = array( 'app-reason-loss', 'app-reason-long' );

	/** The two messages this queue sends, named for the mail log. */
	const MAIL_INFO     = 'institution-information';
	const MAIL_DECLINED = 'institution-declined';

	/** What the application's own history calls each decision. */
	const EVENT_INFO     = 'information requested';
	const EVENT_REJECTED = 'rejected';
	const EVENT_SPAM     = 'marked as spam';
	const EVENT_REOPENED = 'reopened';

	/**
	 * A language the applicant typed, added to the list of every form, with its name as the note. It is no decision, so no
	 * day is counted from it (`decided_at()`). An application to mentor has the same words for it.
	 */
	const EVENT_LANGUAGE = 'language added to the forms';

	/*
	 * The two that send the acknowledgement after the form did, or in its place (1.123.26), are
	 * `WPCPM_Institution_Acknowledgement::EVENT_LINK_SENT` and `EVENT_REOPENED_ACKNOWLEDGED`, kept with
	 * the one answer that reads them.
	 */

	/** The form's own word for "this one looks like another one", on `META_SIGNALS`. */
	const SIGNAL_DUPLICATE = 'duplicate';

	/**
	 * The membership stamps `WPCPM_Institution_Members` writes on accounts.
	 *
	 * Named through the class that owns them rather than as literals: `WPCPM_Institution_Members`
	 * is the only writer, `bin/test-institution-members.php` proves it by scanning for the strings,
	 * and a key renamed there would otherwise leave this uninstall list quietly deleting nothing.
	 *
	 * @return string[]
	 */
	public static function member_meta() {
		return array(
			WPCPM_Institution_Members::META_RECORD_ID,
			WPCPM_Institution_Members::META_ACTIVE,
			WPCPM_Institution_Members::META_RECORD_ID_WAS,
			WPCPM_Institution_Members::META_MEMBERSHIP,
			// A member's level, Representative or Tutor (1.123.84).
			WPCPM_Institution_Members::META_LEVEL,
			WPCPM_Institution_Members::META_LEVEL_WAS,
			WPCPM_Institution_Members::META_INVITED,
			WPCPM_Institution_Members::META_PROFILE,
		);
	}

	/**
	 * Module ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'institutions';
	}

	/**
	 * Module label.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'Institutions', 'wpcredits-program-manager' );
	}

	/**
	 * The menu title, carrying the queue's pending count as a bubble.
	 *
	 * The number is what a manager opens this screen for: applications and requests from
	 * institutions waiting to be decided and signed agreements waiting to be read, added together,
	 * every row the queue lists, in the markup WordPress already styles for comments awaiting
	 * moderation.
	 * `label()` stays plain, because it is also the `<h1>` and a bubble in a heading is not a
	 * heading.
	 *
	 * Three reads on every admin page load, which is what a bubble costs. The alternative is a
	 * cached number that says three when there are four, and a queue whose count nobody
	 * trusts is a queue nobody works.
	 *
	 * Bounded at `COUNT_MAX`, and it says "and more" there rather than pretending the ceiling
	 * is the number: a form open to strangers can be flooded, and a bubble that counted every
	 * row of a flood would put that cost on every admin page in the site.
	 *
	 * @return string
	 */
	public function menu_label() {
		$pending = self::queue_count();

		if ( $pending < 1 ) {
			return $this->label();
		}

		$shown = $pending < self::COUNT_MAX
			? number_format_i18n( $pending )
			: sprintf(
				/* translators: %s: the largest number the menu bubble counts to. */
				__( '%s+', 'wpcredits-program-manager' ),
				number_format_i18n( self::COUNT_MAX )
			);

		return sprintf(
			'%1$s <span class="awaiting-mod count-%2$d"><span class="pending-count">%3$s</span></span>',
			$this->label(),
			$pending,
			$shown
		);
	}

	/**
	 * In wp-admin's menu until the screen has moved to the Administrator Dashboard.
	 *
	 * @return bool
	 */
	public function in_menu(): bool {
		return ! WPCPM_Admin_Redirects::institutions_moved();
	}

	/**
	 * Managed role.
	 *
	 * @return string
	 */
	public function role() {
		return WPCPM_Roles::ROLE_INSTITUTION;
	}

	/**
	 * Module description.
	 *
	 * @return string
	 */
	public function description() {
		// Once the site keeps the record (release 2), the records are the site's own (1.123.102).
		if ( class_exists( 'WPCPM_Institutions_Index' ) && WPCPM_Institutions_Index::on_site() ) {
			return __( 'Educational institutions, the students each one has in the program, and the state of every Collaboration Agreement. The site keeps their records: a school\'s stage, next step and notes are on its Partnership card. Each institution has an Institution Dashboard, its own people and its students; their accounts are created and invited on the Accounts tab.', 'wpcredits-program-manager' );
		}

		return __( 'Educational institution records from Airtable, the students each one has in the program, and the state of every Collaboration Agreement. Each institution has an Institution Dashboard, its own people and its students; their accounts are created and invited on the Accounts tab.', 'wpcredits-program-manager' );
	}

	/**
	 * Hooks.
	 */
	public function boot() {
		// The private post types this module keeps, registered on `init` the way the Students
		// module boots its helpers: the agreements, the audit log and, since 1.123.29, the
		// institutions' own records, and, since Institutions release 2, the notes of the talks and the leads.
		WPCPM_Institution_Agreement::init();
		WPCPM_Institution_Audit::init();
		WPCPM_Institution_Record::init();
		WPCPM_Institution_Talk_Notes::init();
		WPCPM_Institution_Leads::init();
		WPCPM_Institution_Talks::init();

		// The daily jobs, put back on the clock whenever they are missing: see the method.
		add_action( 'init', array( __CLASS__, 'schedule_cron' ), 20 );

		// The institution's own page, and the three membership handlers behind the People card
		// and this screen's backstop.
		WPCPM_Ceiling::init();
		WPCPM_Institution_Application::init();
		WPCPM_Agreement_Generate::init();
		WPCPM_Institutions_Dashboard::init();
		WPCPM_Institution_People::init();
		WPCPM_Institution_Student_Form::init();
		WPCPM_Institution_Student_Track::init();
		WPCPM_Institution_Invite::init();
		WPCPM_Institution_Request::init();
		WPCPM_Institution_Details_Card::init();
		WPCPM_Institution_Students::init();
		WPCPM_Institution_Resend::init();
		WPCPM_Institution_Export::init();
		WPCPM_Institution_Import::init();
		WPCPM_Institution_Import_Form::init();
		WPCPM_Institution_Create::init();

		// The semester report, in the module's two halves: the data half registers the post
		// type and its meta, the request-touching half the nine handlers and the print assets.
		// Both are booted here rather than from the dashboard, because the print document is an
		// `admin_post_` route and a handler registered only when a page renders is a handler
		// that is not there when the form posts to it.
		WPCPM_Semester_Report::init();
		WPCPM_Semester_Report_Screen::init();

		WPCPM_Institutions_Sync::register_cron();

		// Once the site keeps the record (release 2), the Monday email of follow-ups due.
		WPCPM_Institution_Talks_Weekly::init();

		add_action( 'init', array( __CLASS__, 'drop_airtable_copy' ) );

		add_action( 'admin_post_' . self::ACTION_SYNC, array( $this, 'handle_sync' ) );
		add_action( 'admin_post_' . self::ACTION_CANCEL, array( $this, 'handle_cancel' ) );
		add_action( 'admin_post_' . self::ACTION_PROBE, array( $this, 'handle_probe' ) );
		add_action( 'admin_post_' . self::ACTION_PROVISION_ONE, array( $this, 'handle_provision_one' ) );
		add_action( 'admin_post_' . self::ACTION_INVITE, array( $this, 'handle_invite' ) );
		add_action( 'admin_post_' . self::ACTION_BULK, array( $this, 'handle_bulk_invite' ) );
		add_action( 'admin_post_' . self::ACTION_LINK, array( $this, 'handle_link' ) );
		add_action( 'wp_ajax_' . self::ACTION_TICK, array( $this, 'handle_tick' ) );

		// The review queue's six decisions. `admin_post_` and never `nopriv`: every one of
		// them needs the management capability, and a logged-out request has no business
		// reaching a handler that mails an applicant.
		add_action( 'admin_post_' . self::ACTION_APPROVE, array( $this, 'handle_approve' ) );
		add_action( 'admin_post_' . self::ACTION_INFO, array( $this, 'handle_info' ) );
		add_action( 'admin_post_' . self::ACTION_REJECT, array( $this, 'handle_reject' ) );
		add_action( 'admin_post_' . self::ACTION_SPAM, array( $this, 'handle_spam' ) );
		add_action( 'admin_post_' . self::ACTION_REOPEN, array( $this, 'handle_reopen' ) );
		add_action( 'admin_post_' . self::ACTION_RESEND_LINK, array( $this, 'handle_resend_link' ) );
		add_action( 'admin_post_' . self::ACTION_LANGUAGE, array( $this, 'handle_language' ) );
		add_action( 'admin_post_' . self::ACTION_PURGE, array( $this, 'handle_purge' ) );

		add_action( self::CRON_PURGE, array( __CLASS__, 'purge_applications' ) );

		// The Accounts tab's own load hook, once the menu exists, and its rows-per-page save.
		$this->boot_screen();
	}

	/**
	 * Activation: the private directory and its probe, the countries map, the sync schedule.
	 *
	 * The countries refresh is best effort. It needs a connected base, and activation must
	 * finish whether or not one is configured yet; the sync's own `countries` phase reads the
	 * table again on its first run anyway. Once the site keeps the record of institutions
	 * (`WPCPM_Institutions_Index::on_site()`, release 2), the table is not read: the map stays as
	 * last read.
	 */
	public function activate() {
		WPCPM_Private_Files::ensure();
		WPCPM_Private_Files::probe();

		if ( WPCPM_Settings::is_connected() && ! WPCPM_Institutions_Index::on_site() ) {
			WPCPM_Countries::refresh();
		}

		WPCPM_Institutions_Sync::activate();
		WPCPM_Institutions_Dashboard::ensure_page();

		// The application form's page, and deliberately not gated: see `ensure_page()`.
		WPCPM_Institution_Application::ensure_page();

		self::schedule_cron();
	}

	/**
	 * Put the module's six daily jobs on the clock, if they are not there already.
	 *
	 * **Called from `boot()` on every load, not only from `activate()`.** The activation hook
	 * fires on an explicit activation and on nothing else: not on the files being replaced,
	 * and not on the upgrader's silent reactivation, which is how this site is deployed
	 * (`wp plugin install --force`). Until this method existed the five jobs were scheduled
	 * only in `activate()`, so a site whose schedule had gone, or was installed through the
	 * upgrader, would never purge an application or expire an invitation again and nothing
	 * on any screen would say so. The three syncs already self-heal this way on every boot;
	 * this is the same rule for the rest. `wp_next_scheduled()` makes it cheap and
	 * idempotent: six cache reads on a normal load, one write when a job is missing.
	 *
	 * The jobs are `daily_jobs()`, the list `deactivate()` takes off the clock again, each an
	 * hour after the one before it, the first an hour after the load that schedules it.
	 *
	 * **The drafting job takes its day with it.** Nothing whose semester ended before the day
	 * in `WPCPM_Semester_Report::OPT_AUTODRAFT_SINCE` is drafted by the job, so a site whose
	 * first run found no day would draft every semester its rosters hold. The day is stored in
	 * the branch that puts the drafting job on the clock, a new site's first load or the one
	 * after a reactivation, and never on an ordinary load, which asks no option at all; as an
	 * `add_option()` it keeps a day already stored, so a reactivation never moves it.
	 */
	public static function schedule_cron() {
		foreach ( self::daily_jobs() as $offset => $hook ) {
			if ( wp_next_scheduled( $hook ) ) {
				continue;
			}

			if ( WPCPM_Semester_Report_Screen::CRON_AUTODRAFT === $hook ) {
				add_option( WPCPM_Semester_Report::OPT_AUTODRAFT_SINCE, wp_date( 'Y-m-d' ), '', false );
			}

			wp_schedule_event( time() + ( ( 1 + $offset ) * HOUR_IN_SECONDS ), 'daily', $hook );
		}
	}

	/**
	 * The module's six daily jobs, in the order `schedule_cron()` puts them on the clock.
	 *
	 * One list, read by `schedule_cron()` and `deactivate()` alike, so a job one of them knows is
	 * a job the other knows. The ceiling's sweep is the ceiling's own housekeeping: its rows are
	 * hash-named claims that nothing reads after their window, so a sweep is the only thing that
	 * ever removes them. The five after it are retention on applications, retention on agreement
	 * files, the reviewer's digest, invitation expiry and the semester report drafting. All daily
	 * because the settings behind them are in days, and none on the sync's cadence: a base that
	 * is down must not stop a file being forgotten on time.
	 *
	 * @return string[] Cron hooks.
	 */
	private static function daily_jobs() {
		return array(
			WPCPM_Ceiling::CRON_SWEEP,
			self::CRON_PURGE,
			WPCPM_Institution_Agreement::CRON_DISCARD,
			WPCPM_Institution_Agreement::CRON_REMINDERS,
			WPCPM_Institution_Invite::CRON_EXPIRE,
			// The semester report job (design of 4 September 2026), one hour after the last
			// of the others like every job in this list, so a slow night never has two of
			// them reading the base at once.
			WPCPM_Semester_Report_Screen::CRON_AUTODRAFT,
		);
	}

	/**
	 * Deactivation: the sync's schedule, what the old copy to Airtable left and the Monday email's daily event
	 * (release 2), and the six daily jobs `schedule_cron()` puts on the clock.
	 *
	 * Off the clock with the plugin, as the Sponsors module takes its own: a daily event with no
	 * listener is what deactivation would otherwise leave behind. The single events, a semester
	 * report's ask queue and an import's next slice, are left: WordPress drops a due event that
	 * has no listener, and a reactivation inside their minutes picks them up. A reactivation's
	 * first load puts the six back, since `boot()` hooks `schedule_cron()` on `init`.
	 */
	public function deactivate() {
		WPCPM_Institutions_Sync::deactivate();
		wp_clear_scheduled_hook( 'wpcpm_institution_copy_hourly' );
		WPCPM_Institution_Talks_Weekly::unschedule();

		foreach ( self::daily_jobs() as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}
	}

	/**
	 * Drop what the copy of institutions to Airtable left on an updated site: its hourly event, the list of copies
	 * owed and its lock. The site sends Airtable nothing about institutions.
	 *
	 * While the event or the list is still there, and not once by the event alone: an earlier version deactivated had
	 * cleared the event and kept the list, and a delete the database refused has to be tried again on the next page.
	 * A site with neither does nothing here: the list's name is then among the options WordPress knows are absent.
	 */
	public static function drop_airtable_copy() {
		$event = wp_next_scheduled( 'wpcpm_institution_copy_hourly' );

		if ( ! $event && false === get_option( 'wpcpm_institution_copy_pending' ) ) {
			return;
		}

		if ( $event ) {
			wp_clear_scheduled_hook( 'wpcpm_institution_copy_hourly' );
		}

		delete_option( 'wpcpm_institution_copy_pending' );
		delete_option( 'wpcpm_institution_copy_lock' );
	}

	/**
	 * Uninstall: drop the indexes, the agreement state, the audit log and the stamps.
	 *
	 * Accounts are left alone, they are people. The signed agreement files under uploads are
	 * left alone too, on purpose: the design spec's risk register names them as data the next
	 * site owner must be told about, and a plugin removal is not the moment to shred a signed
	 * document nobody has another copy of.
	 */
	public function uninstall() {
		delete_option( WPCPM_Institutions_Sync::OPT_STATE );
		delete_option( WPCPM_Institutions_Sync::OPT_REPORT );
		delete_option( WPCPM_Institutions_Sync::OPT_LAST );
		delete_option( WPCPM_Institutions_Sync::OPT_ERROR );
		delete_option( WPCPM_Institutions_Sync::OPT_LOCK );

		delete_option( WPCPM_Institutions_Index::OPT_NAME );
		delete_option( WPCPM_Institutions_Index::OPT_LOCK );
		// What the copy of institutions to Airtable left, on a site that never ran after the update that dropped it.
		delete_option( 'wpcpm_institution_copy_pending' );
		wp_clear_scheduled_hook( 'wpcpm_institution_copy_hourly' );
		// The Monday email's week, the lock a run that died left, and its daily event (release 2).
		delete_option( WPCPM_Institution_Talks_Weekly::OPT_WEEK );
		delete_option( WPCPM_Institution_Talks_Weekly::LOCK );
		WPCPM_Institution_Talks_Weekly::unschedule();
		delete_option( WPCPM_Test_Institutions::OPTION );
		delete_option( WPCPM_Countries::OPT_NAME );
		delete_option( WPCPM_Private_Files::OPT_PROBE );
		delete_option( WPCPM_Institutions_Dashboard::OPT_PAGE );
		delete_option( WPCPM_Institutions_Dashboard::OPT_TITLE_FIXED );

		foreach ( self::daily_jobs() as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}

		// A semester report's ask queue and an import's next slice are scheduled with the
		// report's or the batch's ID, and a clear that names no arguments clears none of them:
		// every event of each hook goes, whatever it carries.
		wp_unschedule_hook( WPCPM_Semester_Report_Screen::CRON_ASK );
		wp_unschedule_hook( WPCPM_Institution_Import::CRON_TICK );

		delete_option( WPCPM_Institution_Application::OPT_PAGE );
		delete_option( WPCPM_Institution_Application::OPT_MOVED );
		delete_option( self::OPT_APP_LOG );
		// Where the check against the agreement Doc, which nothing called, kept its answer. Named
		// here since its code went: the agreement's own sweep of its prefix finds the row as well,
		// and this does not rest on that sweep staying as wide.
		delete_option( 'wpcpm_agreement_drift' );

		WPCPM_Ceiling::delete_all();
		WPCPM_Institution_Application::delete_all();
		WPCPM_Institution_Approval::delete_all();
		WPCPM_Roster_Index::delete_all();
		// The signed files and their key stay (spec 7.11: they are legal records); the posts
		// that named them go, so the inventory is mailed first, while the names still exist.
		WPCPM_Institution_Agreement::manifest_kept_files();
		WPCPM_Institution_Agreement::delete_all();
		WPCPM_Institution_Audit::delete_all();
		// Both documented as "called on uninstall" for two releases without a caller: the
		// invitations carry the invitee's address and the token hash, the requests a student's
		// record ID, and both outlived the plugin.
		WPCPM_Institution_Invite::delete_all();
		WPCPM_Institution_Request::delete_all();
		// The institutions' own records (1.123.29) outlive the applications' purge on purpose, so
		// this is the one thing that removes the answers an application told us.
		WPCPM_Institution_Record::delete_all();
		// And the partnership notes (Institutions release 2), which nothing else ever removes.
		WPCPM_Institution_Talk_Notes::delete_all();
		// And the leads, which name a contact person and an address, and are never anywhere else.
		WPCPM_Institution_Leads::delete_all();
		// And the changes to several schools, which name each school and who changed it.
		WPCPM_Institution_Talks_Bulk::delete_all();
		// The batch posts hold a school's list of names and addresses, so they go with the
		// rest rather than outliving the plugin that made them.
		WPCPM_Institution_Import::delete_all();
		// The semester reports go for the same reason and one more: each one holds students'
		// own words, released to one university for one document. The consent that put them
		// there was consent to that document, not to a post that outlives the plugin.
		WPCPM_Semester_Report::delete_all();

		foreach ( self::member_meta() as $meta_key ) {
			delete_metadata( 'user', 0, $meta_key, '', true );
		}

		// A manager's rows-per-page choice for the institution accounts, which core keeps as user meta.
		delete_metadata( 'user', 0, self::PER_PAGE_OPTION, '', true );

		// The report's three user meta keys, each named through the class that writes it. The
		// permissions stamp is a copy of an answer that lives in Airtable, the asked stamp is
		// a reminder clock, and the stash is an unsent draft somebody's colleague overwrote;
		// none of the three is the answer itself, and none of them means anything once the
		// screens that read them are gone.
		delete_metadata( 'user', 0, WPCPM_Student_Feedback::META_REPORT_PERMISSIONS, '', true );
		delete_metadata( 'user', 0, WPCPM_Semester_Report_Screen::META_ASKED, '', true );
		delete_metadata( 'user', 0, WPCPM_Semester_Report_Screen::META_STASH, '', true );

		// The generate lock and the ask queue are per report, so they have no single name to
		// delete. They are transient by intent rather than by storage (a lock has to survive a
		// crashed request, which is why it is an option), and left behind they are rows in
		// `wp_options` naming post IDs that no longer exist.
		WPCPM_Semester_Report_Screen::delete_all();
	}

	/*
	 * Handlers
	 * --------------------------------------------------------------------
	 */

	/**
	 * The sync this module owns.
	 *
	 * @return string
	 */
	protected function sync_class() {
		return 'WPCPM_Institutions_Sync';
	}

	/**
	 * The flash channel this screen reads its outcomes from.
	 *
	 * @return string
	 */
	protected function flash_key() {
		return self::FLASH;
	}

	/**
	 * What the `finished` notice counts for the Institutions sync (1.123.58): the accounts its
	 * provision step made. It links and updates no account, so its sentence names no refreshed count.
	 *
	 * @param array $stats The report's statistics.
	 * @return array{created: int}
	 */
	protected function finished_counts( array $stats ) {
		return array(
			'created' => isset( $stats['provisioned'] ) ? (int) $stats['provisioned'] : 0,
		);
	}

	/**
	 * The `finished` notice travels on a channel of its own (`FLASH_SYNC_FINISHED`, 1.123.58).
	 *
	 * @return string
	 */
	protected function finished_channel() {
		return self::FLASH_SYNC_FINISHED;
	}

	/**
	 * The outcome the last press left, or on the Sync and storage tab, when the press left none, the
	 * sync's `finished` notice (1.123.58), which no other tab takes.
	 *
	 * @return string
	 */
	protected function taken_status() {
		$status = parent::taken_status();

		if ( '' === $status && self::TAB_SYNC === self::tab() ) {
			$status = $this->take_finished( WPCPM_Flash::take( self::FLASH_SYNC_FINISHED ) );
		}

		return $status;
	}

	/**
	 * The Institutions sync calls its slice `tick()`.
	 *
	 * @param int $budget Seconds.
	 */
	protected function run_sync_tick( $budget ) {
		WPCPM_Institutions_Sync::tick( $budget );
	}

	/**
	 * The institution accounts table: the list the Accounts tab draws, whose role and stamp the
	 * invitations read, and whose rule the rows-per-page save keeps.
	 *
	 * @return string
	 */
	protected static function table_class() {
		return 'WPCPM_Institutions_Table';
	}

	/**
	 * The words the screen prints for institution accounts, in the places every accounts screen
	 * prints its audience's: the keys `WPCPM_Accounts_Screen::screen_words()` lists. The warning
	 * while Airtable is not connected is printed by this screen's frame, above every tab
	 * (`render_admin_page()`), in these words; it has none once the site keeps the record, when
	 * nothing here needs the connection.
	 *
	 * @return array<string, string>
	 */
	protected function screen_words() {
		$on_site = WPCPM_Institutions_Index::on_site();

		return array(
			'heading_views'      => __( 'Filter institution accounts list', 'wpcredits-program-manager' ),
			'heading_pagination' => __( 'Institution accounts list navigation', 'wpcredits-program-manager' ),
			'heading_list'       => __( 'Institution accounts list', 'wpcredits-program-manager' ),
			'not_connected'      => $on_site ? '' : __( 'Airtable is not connected yet, so no institutions can be synced.', 'wpcredits-program-manager' ),
			'list_heading'       => __( 'Institution accounts', 'wpcredits-program-manager' ),
			'page_label'         => __( 'Institution Dashboard:', 'wpcredits-program-manager' ),
			'page_missing'       => __( 'The Institution Dashboard page is missing. Re-activate the plugin to recreate it.', 'wpcredits-program-manager' ),
			'search'             => __( 'Search institutions', 'wpcredits-program-manager' ),
			'list_note'          => __( 'Accounts are created with a random password. "Send invite" emails the account a password-set link so its holder can set their own, and "Resend invite" sends a fresh one, which replaces the link in any earlier invitation.', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * The Institution Dashboard's address, which the list card names, or '' while the page is missing.
	 *
	 * @return string
	 */
	protected function dashboard_url() {
		return WPCPM_Institutions_Dashboard::page_url();
	}

	/**
	 * Before the screen draws its Accounts tab: the list, built and read as the accounts screen every
	 * audience shares builds it (`WPCPM_Accounts_Screen::load_screen()`), unless the address names an
	 * institution, whose Manage members view is drawn in the list's place.
	 *
	 * That view draws no list, so none is built for it: no account or institution is read for a list
	 * nobody sees, and Screen Options offers no rows-per-page choice or columns for it.
	 */
	public function load_screen() {
		if ( '' !== self::members_record() ) {
			return;
		}

		$this->load_accounts_list();
	}

	/**
	 * The institution whose Manage members view the request asks for: the record the Accounts tab's
	 * address names, with its case, or '' when the tab shown is another or the address names none.
	 *
	 * Read with `WPCPM_Request::text()` and never a `key()`: `sanitize_key()` lowercases, and an
	 * Airtable record ID is case-sensitive. Whether it names a record the site holds is the view's to
	 * ask (`render_members()`).
	 *
	 * @return string
	 */
	private static function members_record() {
		if ( self::TAB_ACCOUNTS !== self::tab() ) {
			return '';
		}

		return WPCPM_Request::text( self::ARG_INSTITUTION );
	}

	/**
	 * Ask the host what it does with the private directory.
	 */
	public function handle_probe() {
		$this->verify( self::ACTION_PROBE );

		$result = WPCPM_Private_Files::probe();

		$this->redirect_back( '' !== $result['error'] ? 'probe-failed' : 'probed' );
	}

	/**
	 * Create the account for one institution, from its row's Create account on the Accounts tab's No
	 * account view.
	 *
	 * The row's action is a link, so the record ID is read from the address with
	 * `WPCPM_Request::text()` and never a `key()`: `sanitize_key()` lowercases, and an Airtable record
	 * ID is case-sensitive. It is read before the capability is decided only because the nonce is
	 * keyed to it; nothing is done with it until both checks have passed (`verify()`).
	 *
	 * Whether this institution may be provisioned is `provision_block()`'s answer, asked
	 * inside `provision()`, so a stale page that offers the link after somebody else has
	 * recorded a revocation is refused rather than obeyed.
	 *
	 * The one account created, and what was said about a creation that failed, which the view cannot
	 * know, are worded by the Institutions table (`WPCPM_Institutions_Table::action_sentence()`), as a
	 * Create account on the ticked institutions words them. That the institution already has its
	 * account, the second press of a double click or a page left open meeting one made a moment ago,
	 * is a status of its own (`provision-already`), left with nothing beside it, so the screen's map
	 * words it: "That institution already has an account." Any other refusal is the view's to
	 * explain, beside the row.
	 *
	 * The press comes back to the list as the link says it stood, its view, search, sort and page
	 * (`list_url()`), the way a row's invitation comes back: `redirect_back()` reads the tab a posted
	 * form names, and a link posts nothing.
	 */
	public function handle_provision_one() {
		$record_id = WPCPM_Request::text( self::ARG_INSTITUTION );

		$this->verify( self::ACTION_PROVISION_ONE . '_' . $record_id );

		$this->leave( $this->list_url(), ...self::provision_one( $record_id ) );
	}

	/**
	 * Create one institution's account, and say what came of it as `provision_ticked()` does. The agreements other
	 * institutions lack do not stop it: the record's own is asked for (`WPCPM_Institutions_Sync::provision()`).
	 *
	 * It checks neither the capability nor a nonce: the handler that calls it does, before.
	 *
	 * @param string $record_id Institutions record ID.
	 * @return array{0: string, 1: array} The outcome and its detail.
	 */
	public static function provision_one( $record_id ) {
		$record_id = (string) $record_id;
		$result    = WPCPM_Institutions_Sync::provision( $record_id, get_current_user_id() );

		if ( ! is_wp_error( $result ) ) {
			return array( 'provisioned', array( 'created' => 1 ) );
		}

		if ( WPCPM_Institutions_Sync::PROVISION_ERROR !== $result->get_error_code() ) {
			return array( 'provision-failed', self::named( array( self::failure_named( self::institution_name( $record_id ), $result ) ), 'failed', 'failed_more' ) );
		}

		return array( WPCPM_Institutions_Sync::BLOCK_HAS_MEMBER === self::refusal_reason( $result ) ? 'provision-already' : 'provision-refused', array() );
	}

	/**
	 * Queue an invitation for every institution account that has never had one, then back to the
	 * Accounts tab, as every other press on the tab comes back to it.
	 *
	 * Queued rather than sent here: `send_invite()` sends immediately, which is right for one row
	 * and would time out somewhere in the middle of a hundred. The queue is drained by cron a batch
	 * at a time, which is what it was built for.
	 *
	 * The count a press on the ticked rows carries is that press's alone, and this button leaves the
	 * same outcomes with none: `leave()` empties that channel, so a count never printed is not shown
	 * under these.
	 */
	public function handle_bulk_invite() {
		$this->verify( self::ACTION_BULK );

		$pending = self::never_invited();

		if ( empty( $pending ) ) {
			$this->leave( $this->accounts_url(), 'invites-none' );
		}

		$this->leave( $this->accounts_url(), self::queue_bulk( $pending ) );
	}

	/**
	 * Link one unlinked Students row to an institution.
	 *
	 * **The write this handler makes is what fires an automation, so the row is read again
	 * before it is made.** Setting `Educational Institutions` on a Students row that already
	 * carries a mentor at one of `automation_statuses()` completes the condition
	 * `Add students to Students Reports and Feedback` watches, and it creates a second
	 * Students Reports row for a student who has one. The same is true one step removed when
	 * a reports row already exists for the address. Both are refused, and refused against a
	 * live read: `wpcpm_roster_unlinked` is as old as the last sync, and a mentor assigned in
	 * the base an hour ago is exactly the case that turns a safe row into an unsafe one.
	 *
	 * The order is the module's: the capability and the nonce through `verify()`, then
	 * `decide()`, then anything that reaches the network. The nonce is keyed to the Students
	 * row, so a token harvested from the control of a row the site is willing to link is not
	 * a token for the row beside it, which is the row these refusals are about.
	 *
	 * Nothing else on the row is written. Every other cell is somebody else's writing, and a
	 * PATCH carrying a copy read a moment earlier is this site overwriting the base with it.
	 */
	public function handle_link() {
		$students_record = WPCPM_Request::posted_text( 'wpcpm_student' );

		$this->verify( self::ACTION_LINK . '_' . $students_record );

		// While the record is frozen for the move nothing is read or written, and the manager is told until when
		// (`WPCPM_People_Freeze::card_line()`). The control posts a pick and no typing, so there is nothing to keep.
		if ( class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds() ) {
			$this->finish_link( self::LINK_FROZEN, '' );
		}

		$institution = WPCPM_Request::posted_text( self::ARG_INSTITUTION );

		// Shape, then the policy, then the state of the record, in the order
		// `WPCPM_Institution_People::handle_add_account()` explains: a value that is not a
		// record ID at all is a forged or a broken form, and deciding after it keeps the
		// decision the log reads about a well-formed institution. Once the site keeps the record,
		// the shape is an enrollment key's, a key the site made and an Airtable ID alike.
		if ( ! self::is_link_key( $students_record ) ) {
			$this->finish_link( self::LINK_BAD_RECORD, '' );
		}

		// Pressed with "Choose an institution" still chosen: refused at the field before anything is
		// read or written, and the detail names the row, so the sentence is drawn at that row's field.
		if ( '' === $institution ) {
			$this->finish_link( self::LINK_NO_CHOICE, $students_record );
		}

		if ( ! WPCPM_Mentors_Sync::is_record_id( $institution ) ) {
			$this->finish_link( self::LINK_BAD_RECORD, '' );
		}

		$decision = WPCPM_Institution_Policy::decide(
			WPCPM_Institution_Policy::ACT_ADD_STUDENT,
			WPCPM_Institution_Policy::subject_institution( $institution )
		);

		if ( empty( $decision['allowed'] ) ) {
			wp_die( esc_html( WPCPM_Institution_Policy::refusal()->get_error_message() ), 403 );
		}

		// An institution the site has never read cannot be given a student: the record ID
		// would go into Airtable unchecked, and a mistyped one links the student to nothing.
		if ( ! WPCPM_Institutions_Index::has( $institution ) ) {
			$this->finish_link( self::LINK_NO_INSTITUTION, '' );
		}

		// Once the site keeps the record, the school is the enrollment's to hold (`link_on_site()`), and nothing below is
		// asked.
		if ( self::on_site() ) {
			$this->link_on_site( $students_record, $institution, $decision );
		}

		$settings = WPCPM_Settings::get();
		$fields   = WPCPM_Mentors_Sync::fields();
		$airtable = new WPCPM_Airtable( $settings );
		$record   = $airtable->get_record( isset( $settings['students_table'] ) ? (string) $settings['students_table'] : '', $students_record );

		if ( is_wp_error( $record ) ) {
			$this->finish_link( self::LINK_READ_FAILED, $record->get_error_message() );
		}

		$row    = self::link_row( isset( $record['fields'] ) ? (array) $record['fields'] : array(), $fields );
		$reason = self::link_block( $row );

		// The cheap refusals first, because the reports lookup is a second request and a row
		// the automation already covers is refused whatever that lookup would have said.
		if ( '' !== $reason ) {
			$this->finish_link( $reason, '' );
		}

		$reports = self::reports_by_email( $airtable, $settings, $fields, $row['email_key'] );

		// Fail closed. "Airtable did not answer" is not "there is no reports row", and the
		// whole point of this control is that it does not guess about the second row.
		if ( is_wp_error( $reports ) ) {
			$this->finish_link( self::LINK_READ_FAILED, $reports->get_error_message() );
		}

		$row['reports'] = $reports;
		$reason         = self::link_block( $row );

		if ( '' !== $reason ) {
			$this->finish_link( $reason, '' );
		}

		$written = $airtable->update_records(
			isset( $settings['students_table'] ) ? (string) $settings['students_table'] : '',
			array(
				array(
					'id'     => $students_record,
					'fields' => array( $fields['student_institution'] => array( $institution ) ),
				),
			)
		);

		if ( is_wp_error( $written ) ) {
			$this->finish_link( self::LINK_WRITE_FAILED, $written->get_error_message() );
		}

		$row['record_id']   = $students_record;
		$row['institution'] = $institution;

		// On the roster now rather than after the next sync run, for the reason the import path
		// inserts its rows: a manager who has just linked a student and is told to come back
		// later to see it has no way to tell a slow index from a write that did not land.
		WPCPM_Roster_Index::insert( $institution, $row );

		WPCPM_Institution_Audit::record(
			array(
				'kind'        => self::LOG_LINKED,
				'institution' => $institution,
				'subject'     => $students_record,
				'actor'       => get_current_user_id(),
				// The ground the fence answered on, not an assumption about who pressed:
				// decision 2 says a manager passes every action as `manager`, and the log is
				// where that is read back.
				'ground'      => isset( $decision['ground'] ) ? (string) $decision['ground'] : WPCPM_Institution_Audit::GROUND_MANAGER,
				'evidence'    => WPCPM_Institution_Audit::EVIDENCE_LIVE,
				'message'     => '',
				'data'        => array(
					'to'     => $institution,
					'status' => $row['status'],
				),
			)
		);

		$this->finish_link( self::LINK_DONE, self::institution_name( $institution ) );
	}

	/**
	 * The link once the site keeps the record: the enrollment's school written through the store.
	 *
	 * The enrollment is the one the key names, read from the record as the school's claim reads it
	 * (`WPCPM_Institution_Roster::enrollment_for()`): a Students ID answered by its current enrollment, and a key no live
	 * enrollment holds refused as a control that named nothing this site can act on. One that names a school already is
	 * refused, so a link never writes a school over another. Otherwise one patch of `institution`, by the account that
	 * pressed Link, on the ground the decision was allowed on: the store takes the person's lock, writes the field and its
	 * history row, or refuses and writes nothing. One refusal leaves the school written all the same: the history row
	 * refused and the school not put back (`wpcpm_enr_write`, its data's `changes` holding `institution`). The student is
	 * then at that school, so the link is done, and says so. Then the institution's row, as with the setting off, about the
	 * enrollment's key. No request is made, so no Airtable automation can follow from it and no Students Reports row can be
	 * made twice: `link_block()` has nothing to ask. The views rewrite the school's roster and the list of students with no
	 * school from the record, so nothing is inserted here.
	 *
	 * **This does not return.**
	 *
	 * @param string $students_record The key, as posted.
	 * @param string $institution     The institution chosen, checked against the index.
	 * @param array  $decision        The decision that allowed the link.
	 */
	private function link_on_site( $students_record, $institution, array $decision ) {
		$enrollment = WPCPM_Institution_Roster::enrollment_for( $students_record, WPCPM_Institution_Roster::TYPE_STUDENT );

		if ( null === $enrollment ) {
			$this->finish_link( self::LINK_BAD_RECORD, '' );
		}

		if ( '' !== ( is_scalar( $enrollment['institution'] ) ? trim( (string) $enrollment['institution'] ) : '' ) ) {
			$this->finish_link( self::LINK_ALREADY, '' );
		}

		$ground  = isset( $decision['ground'] ) ? (string) $decision['ground'] : WPCPM_Institution_Audit::GROUND_MANAGER;
		$written = WPCPM_Enrollments::patch( (int) $enrollment['post_id'], array( 'institution' => $institution ), get_current_user_id(), $ground );

		if ( is_wp_error( $written ) ) {
			$stayed = $written->get_error_data();

			if ( 'wpcpm_enr_write' !== $written->get_error_code() || ! is_array( $stayed ) || ! isset( $stayed['changes'] ) || ! is_array( $stayed['changes'] ) || ! array_key_exists( 'institution', $stayed['changes'] ) ) {
				$this->finish_link( self::LINK_WRITE_FAILED, '' );
			}
		}

		WPCPM_Institution_Audit::record(
			array(
				'kind'        => self::LOG_LINKED,
				'institution' => $institution,
				'subject'     => (string) $enrollment['key'],
				'actor'       => get_current_user_id(),
				'ground'      => $ground,
				'evidence'    => WPCPM_Institution_Audit::EVIDENCE_LIVE,
				'message'     => '',
				'data'        => array(
					'to'     => $institution,
					'status' => is_scalar( $enrollment['status'] ) ? (string) $enrollment['status'] : '',
				),
			)
		);

		$this->finish_link( self::LINK_DONE, '' );
	}

	/**
	 * Whether the site keeps the students' and mentors' record: the one test of the mode, asked behind `class_exists()`,
	 * since many suites load this class without the reader.
	 *
	 * @return bool
	 */
	private static function on_site() {
		return class_exists( 'WPCPM_People' ) && WPCPM_People::on_site();
	}

	/**
	 * Whether a value has the shape of what Link names a student by: a Students record ID, and once the site keeps the
	 * record an enrollment's key, one the site made and an Airtable ID alike. The handler and the list both ask this, so a
	 * student the handler can link is one the list offers a control for.
	 *
	 * @param string $key The value.
	 * @return bool
	 */
	private static function is_link_key( $key ) {
		return self::on_site()
			? class_exists( 'WPCPM_People_Keys' ) && WPCPM_People_Keys::is_enrollment_key( $key )
			: WPCPM_Mentors_Sync::is_record_id( $key );
	}

	/**
	 * Say how the link ended and go back to the card that asked.
	 *
	 * Its own channel rather than the screen's, so the sentence is drawn inside the
	 * reconciliation card beside the row it is about instead of above the tab's bar, a card
	 * away from it. Back to the Sync and storage tab, which holds that card: the screen opens on
	 * its queue, so an address naming no tab would land a tab away from the sentence.
	 *
	 * @param string $status One of the `LINK_` constants.
	 * @param string $detail What the sentence adds: an institution name, or an Airtable error.
	 */
	private function finish_link( $status, $detail ) {
		WPCPM_Flash::set(
			self::FLASH_LINK,
			array(
				'status' => (string) $status,
				'detail' => (string) $detail,
			)
		);

		wp_safe_redirect( $this->tab_url( 'sync' ) . '#' . self::ANCHOR_UNLINKED );
		exit;
	}

	/**
	 * One live Students record in the shape the roster index and `link_block()` use.
	 *
	 * Built from the record that was just read rather than from the index, because it is the
	 * live row the write lands on. `reports` is left empty here and filled by the lookup: the
	 * Students table's own `Students Reports` column is empty on all 800 rows, so the only
	 * join between the two tables is the address.
	 *
	 * @param array $cells  The record's `fields`.
	 * @param array $fields `WPCPM_Mentors_Sync::fields()`.
	 * @return array A row in the roster index's shape.
	 */
	private static function link_row( array $cells, array $fields ) {
		$read = static function ( $column ) use ( $cells, $fields ) {
			return isset( $fields[ $column ], $cells[ $fields[ $column ] ] )
				? trim( (string) WPCPM_Airtable::flatten( $cells[ $fields[ $column ] ] ) )
				: '';
		};

		$links = WPCPM_Airtable::link_ids( isset( $cells[ $fields['student_institution'] ] ) ? $cells[ $fields['student_institution'] ] : array() );
		$email = $read( 'student_email' );

		return array(
			'record_id'      => '',
			'name'           => $read( 'student_record_name' ),
			'email'          => $email,
			'email_key'      => strtolower( $email ),
			'status'         => $read( 'student_status' ),
			'institution'    => ( ! empty( $links ) && WPCPM_Mentors_Sync::is_record_id( $links[0] ) ) ? trim( (string) $links[0] ) : '',
			'start'          => $read( 'student_start' ),
			'end'            => $read( 'student_end' ),
			'has_mentor'     => ! empty( WPCPM_Airtable::link_ids( isset( $cells[ $fields['student_mentor'] ] ) ? $cells[ $fields['student_mentor'] ] : array() ) ),
			'username'       => WPCPM_Mentors_Sync::wporg_username( $read( 'student_profile' ) ),
			'field_of_study' => $read( 'student_study' ),
			'tutor'          => $read( 'student_tutor' ),
			'import_key'     => $read( 'student_import_key' ),
			'reports'        => array(),
			'user_id'        => 0,
		);
	}

	/**
	 * The statuses the reports automation is known to watch: the pinned list, and every Track
	 * Builder track whose publish checklist says it was added to the automation's condition, ticked
	 * by a person or by the site when it published one of the four original tracks, which the
	 * pinned list names already.
	 *
	 * The site cannot read an automation (no token scope reaches one), so for a track made on the
	 * site the only source is the person who changed the automation and ticked the item.
	 * `class_exists()` because the suites that load this class do not all load the tracks.
	 *
	 * @return string[]
	 */
	public static function automation_statuses() {
		$statuses = self::AUTOMATION_STATUSES;

		if ( class_exists( 'WPCPM_Tracks' ) ) {
			$statuses = array_merge( $statuses, WPCPM_Tracks::confirmed_automation_statuses() );
		}

		return array_values( array_unique( $statuses ) );
	}

	/**
	 * The programs an institution may be given, as status to label.
	 *
	 * `WPCPM_Program::labels()` names every live track; this names the ones a student can safely
	 * be put on. A Track Builder track reaches these two flows only once somebody has ticked its
	 * reports automation item, because a student put on it before the automation names its status
	 * never gets a report row and their Student Report Card stays empty (the design's decision 10,
	 * and 2.4 for the automation itself). The four original tracks' statuses are in the pinned
	 * list, so they are unaffected.
	 *
	 * Once the site keeps the students' and mentors' record it makes a student's record itself, so the reason is
	 * gone and every live track is offered; the automation's list and its ticks are kept for the way back and for
	 * `link_block()`.
	 *
	 * @return array<string,string> Status to label, in the order `labels()` gives them.
	 */
	public static function offered_programs() {
		if ( class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() ) {
			$out = array();

			foreach ( WPCPM_Program::labels() as $status => $label ) {
				$out[ (string) $status ] = (string) $label;
			}

			return $out;
		}

		$offered = self::automation_statuses();
		$out     = array();

		foreach ( WPCPM_Program::labels() as $status => $label ) {
			if ( in_array( (string) $status, $offered, true ) ) {
				$out[ (string) $status ] = (string) $label;
			}
		}

		return $out;
	}

	/**
	 * Why this row may not be linked, or '' when it may.
	 *
	 * **One rule, asked twice.** The card asks it of the index row so it does not offer a
	 * control that would be refused, and the handler asks it of the live record because the
	 * index is as old as the last sync and the write is what fires the automation. Written
	 * once so the two cannot drift into telling a manager different things about one row.
	 *
	 * The order is deliberate: a row that already names an institution is not this list's
	 * business at all, the automation refusal costs nothing to check, and the reports refusal
	 * is last because on the live path it is the one that costs a request.
	 *
	 * @param array $row A row in the roster index's shape.
	 * @return string A `LINK_` reason, or '' when the row may be linked.
	 */
	private static function link_block( array $row ) {
		if ( '' !== trim( (string) ( isset( $row['institution'] ) ? $row['institution'] : '' ) ) ) {
			return self::LINK_ALREADY;
		}

		// The rest is about Airtable's automation and its second table, which a link on the site's own record touches
		// neither of (`link_on_site()`).
		if ( self::on_site() ) {
			return '';
		}

		$status = trim( (string) ( isset( $row['status'] ) ? $row['status'] : '' ) );

		if ( ! empty( $row['has_mentor'] ) && in_array( $status, self::automation_statuses(), true ) ) {
			return self::LINK_AUTOMATION;
		}

		// No address is not "no duplicate": it is the site being unable to run the check at
		// all, because the two tables are joined by nothing else. Three Students rows carry
		// no email; a manager fixes the address in the base and the row becomes linkable.
		if ( '' === trim( (string) ( isset( $row['email_key'] ) ? $row['email_key'] : '' ) ) ) {
			return self::LINK_NO_EMAIL;
		}

		if ( ! empty( $row['reports'] ) ) {
			return self::LINK_REPORTS;
		}

		return '';
	}

	/**
	 * The Students Reports record IDs held for one address.
	 *
	 * `formula_in()`'s third argument wraps the column in `LOWER()`, which is what makes this
	 * a comparison of mailboxes rather than of spellings: the base holds addresses as they
	 * were typed and one pair in the Students table differs only by case.
	 *
	 * One page and never every page: the question is whether any row exists at all, and a
	 * second page can only add more of them. What comes back is counted and **not** re-checked against the
	 * address in PHP, because Airtable answers a `fields` list naming an unknown column with
	 * records carrying no fields at all, and a re-check would then read those as misses and
	 * hand back the empty answer this control must never invent.
	 *
	 * @param WPCPM_Airtable $airtable A configured client.
	 * @param array          $settings Plugin settings.
	 * @param array          $fields   `WPCPM_Mentors_Sync::fields()`.
	 * @param string         $email    The address, lowercased.
	 * @return array|WP_Error Record IDs, or why the base could not be asked.
	 */
	private static function reports_by_email( $airtable, array $settings, array $fields, $email ) {
		$page = $airtable->fetch_page(
			isset( $settings['reports_table'] ) ? (string) $settings['reports_table'] : '',
			array(
				'formula' => $airtable->formula_in( $fields['report_email'], array( (string) $email ), true ),
				'fields'  => array( $fields['report_email'] ),
			)
		);

		if ( is_wp_error( $page ) ) {
			return $page;
		}

		$found = array();

		foreach ( $page['records'] as $record ) {
			if ( ! empty( $record['id'] ) ) {
				$found[] = (string) $record['id'];
			}
		}

		return $found;
	}

	/**
	 * Approve one application: the Airtable record, the index row and the account.
	 *
	 * Capability, then the nonce keyed to the application, then the state, and only then the
	 * work, which lives in `WPCPM_Institution_Approval` because it is ten ordered steps with
	 * a lock around them and half of them talk to Airtable. A half-done application, one
	 * whose record landed and whose account did not, is finished by pressing this again: the
	 * approval skips whichever half is already stamped, and there is no second path that
	 * could finish it differently.
	 */
	public function handle_approve() {
		$application_id = WPCPM_Request::posted_id( self::FIELD_APPLICATION );

		$this->verify( self::ACTION_APPROVE . '_' . $application_id );

		$post = self::application( $application_id );

		if ( null === $post ) {
			$this->redirect_back( 'app-unknown' );
		}

		if ( ! in_array( self::application_state( $post ), self::open_states(), true ) ) {
			$this->redirect_back( 'app-state' );
		}

		$result = WPCPM_Institution_Approval::approve( (int) $post->ID, get_current_user_id() );

		if ( is_wp_error( $result ) ) {
			$this->redirect_back( self::approval_outcome( $result->get_error_code() ) );
		}

		$this->redirect_back( ! empty( $result['adopted'] ) ? 'app-adopted' : 'app-approved' );
	}

	/**
	 * Ask the applicant a question and park the application until they answer.
	 *
	 * The question is mailed with the asking manager's address to reply to, because the
	 * answer is a conversation and the site is not part of it. Nothing else changes: the
	 * application stays in the queue under `info`, so a question nobody answers is still
	 * something a manager can see and decide.
	 *
	 * The state moves only if the message left. `info` is this queue's word for "asked, and
	 * waiting on them", so writing it after a send that failed would put an application in
	 * front of the next manager as one somebody is already waiting on - and the applicant,
	 * who was never asked anything, waits for a question that is sitting in nobody's inbox.
	 *
	 * A question refused for its own words, one the cleaner would take words from, one too short
	 * or one too long, is refused before anything is sent or written, and comes back to its form as
	 * it was typed (`WPCPM_Typed_Text::keep_box()`): the press lands on the application it was made
	 * for, opened on this screen, or on the Administrator Dashboard's card when it came from there.
	 * So does one that could not be sent, for an application with no usable address or a mail host
	 * that refused it (1.123.58): the notice says the question is still the Administrator's to ask,
	 * and the box holds it.
	 */
	public function handle_info() {
		$application_id = WPCPM_Request::posted_id( self::FIELD_APPLICATION );

		$this->verify( self::ACTION_INFO . '_' . $application_id );

		$post = self::application( $application_id );

		if ( null === $post ) {
			$this->redirect_back( 'app-unknown' );
		}

		$form = WPCPM_Typed_Text::box_form( self::TYPED_QUESTION, $post->ID );

		// What an earlier refusal of this form kept is stale once the form is posted again.
		WPCPM_Typed_Text::forget( $form );

		if ( ! in_array( self::application_state( $post ), self::open_states(), true ) ) {
			$this->redirect_back( 'app-state' );
		}

		$typed    = WPCPM_Request::posted_raw( 'wpcpm_question' );
		$question = self::posted_note( 'wpcpm_question' );

		// A question the cleaner would take words from is refused before anything is sent or
		// written: it would reach the applicant missing them without a word said.
		if ( WPCPM_Typed_Text::cleaner_loses( $typed, 'lines' ) ) {
			WPCPM_Typed_Text::keep_box( $form, 'question', $typed, self::MAX_NOTE );
			$this->back_to_application( 'app-question-loss', $post );
		}

		// Counted on what the manager typed, as the box counts it (`WPCPM_Typed_Text::box_length()`):
		// past the loss check, the typing and what the cleaner keeps hold the same words, and only the
		// typing tells an entity typed out from one the cleaner wrote. Refused rather than cut on both
		// sides, because the question is the whole of what the applicant is told.
		$length = WPCPM_Typed_Text::box_length( $typed );

		if ( $length < self::MIN_NOTE ) {
			WPCPM_Typed_Text::keep_box( $form, 'question', $typed, self::MAX_NOTE );
			$this->back_to_application( 'app-question', $post );
		}

		if ( $length > self::MAX_NOTE ) {
			WPCPM_Typed_Text::keep_box( $form, 'question', $typed, self::MAX_NOTE );
			$this->back_to_application( 'app-question-long', $post );
		}

		$email = self::application_email( $post );

		// Refused for the address, not the words, and the words are kept all the same: the question was
		// typed for this application, and the box comes back holding it, at the opened application.
		if ( ! is_email( $email ) ) {
			WPCPM_Typed_Text::keep_box( $form, 'question', $typed, self::MAX_NOTE );
			$this->back_to_application( 'app-no-email', $post );
		}

		$manager   = wp_get_current_user();
		$site      = WPCPM_Mail::site_name();
		$reference = self::application_reference( $post );
		// A mail is plain text, so the question is read back to what was typed: the applicant reads
		// "<" and "&", never `&lt;` and `&amp;`. It is handed over as stored, and read back once, as
		// every value is (`WPCPM_Mail_Templates::fill()`). The history keeps it as stored. The
		// subject carries no typed text.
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

		// A question the mail host would not take is as much the Administrator's as one the cleaner
		// refused: the notice says it is still theirs to ask, so the box holds it.
		if ( ! WPCPM_Mail::send_to( $email, self::MAIL_INFO, $build ) ) {
			WPCPM_Typed_Text::keep_box( $form, 'question', $typed, self::MAX_NOTE );
			$this->back_to_application( 'app-not-sent', $post );
		}

		update_post_meta( (int) $post->ID, WPCPM_Institution_Application::META_STATE, WPCPM_Institution_Application::STATE_INFO );
		self::record_event( (int) $post->ID, self::EVENT_INFO, $question );

		$this->redirect_back( 'app-info' );
	}

	/**
	 * Reject one application, and tell the applicant nothing but that it was decided.
	 *
	 * Design decision 16: the acknowledgement carries no reason. A reason written for a
	 * colleague reads differently to the person it is about, a reason is what an argument
	 * starts from, and the program has no obligation to give one. The manager's reason is
	 * kept on the application's own history, where the next manager reading the queue can
	 * see it and the applicant cannot.
	 *
	 * The reason is optional and never sent anywhere, and it is measured as the question is: a
	 * reason the cleaner would take words from, or one over `MAX_NOTE` as typed, is refused before
	 * anything is sent or written, rather than kept short, and the form gets back what was typed.
	 *
	 * A half-done approval is refused (`half_done()`), as the sponsor applications' Reject refuses
	 * one: rejecting it would send the applicant the decline while an Airtable record, and maybe an
	 * account, already stood for the institution. Until 1.123.26 nothing asked, and it went.
	 */
	public function handle_reject() {
		$application_id = WPCPM_Request::posted_id( self::FIELD_APPLICATION );

		$this->verify( self::ACTION_REJECT . '_' . $application_id );

		$post = self::application( $application_id );

		if ( null === $post ) {
			$this->redirect_back( 'app-unknown' );
		}

		$form = WPCPM_Typed_Text::box_form( self::TYPED_REASON, $post->ID );

		// What an earlier refusal of this form kept is stale once the form is posted again.
		WPCPM_Typed_Text::forget( $form );

		if ( ! in_array( self::application_state( $post ), self::open_states(), true ) ) {
			$this->redirect_back( 'app-state' );
		}

		if ( self::half_done( (int) $post->ID ) ) {
			// The notice names the button the page draws: Undo the approval when that is all that can be pressed.
			$this->redirect_back( self::only_undo( (int) $post->ID ) ? 'app-half-done-undo' : 'app-half-done' );
		}

		$typed  = WPCPM_Request::posted_raw( 'wpcpm_reason' );
		$reason = self::posted_note( 'wpcpm_reason' );

		// Kept on the history for the next Administrator: one the cleaner would take words from
		// would be kept missing them without a word said.
		if ( WPCPM_Typed_Text::cleaner_loses( $typed, 'lines' ) ) {
			WPCPM_Typed_Text::keep_box( $form, 'reason', $typed, self::MAX_NOTE );
			$this->back_to_application( 'app-reason-loss', $post );
		}

		// Counted on what was typed, as the question is, and refused rather than cut: a reason cut
		// short reaches the next Administrator missing its end.
		if ( WPCPM_Typed_Text::box_length( $typed ) > self::MAX_NOTE ) {
			WPCPM_Typed_Text::keep_box( $form, 'reason', $typed, self::MAX_NOTE );
			$this->back_to_application( 'app-reason-long', $post );
		}

		$email = self::application_email( $post );
		$site  = WPCPM_Mail::site_name();

		// The reason is deliberately not captured by this closure. Keeping it out of the
		// builder's scope is what stops a later edit reaching for it "just for the subject".
		$build = static function () use ( $site ) {
			return WPCPM_Mail_Templates::mail( self::MAIL_DECLINED, array( 'site_name' => $site ) );
		};

		// What the send did is told: an Administrator who reads "the applicant has an acknowledgement"
		// may tell a school it was written to, and an application with no usable address, or a mail
		// host that refused, wrote to nobody.
		$sent = is_email( $email ) && WPCPM_Mail::send_to( $email, self::MAIL_DECLINED, $build );

		update_post_meta( (int) $post->ID, WPCPM_Institution_Application::META_STATE, WPCPM_Institution_Application::STATE_REJECTED );
		self::record_event( (int) $post->ID, self::EVENT_REJECTED, $reason );

		$this->redirect_back( $sent ? 'app-rejected' : 'app-rejected-unsent' );
	}

	/**
	 * Mark one application as spam, and send nothing at all.
	 *
	 * Not a quieter rejection: the address on a spam submission is forged or is somebody
	 * else's, so an acknowledgement is either wasted or is mail this site sent to a stranger
	 * on a spammer's instruction. The row stays until the retention cron removes it, so the
	 * decision can be undone by a manager who disagrees.
	 *
	 * A half-done approval is refused, as it is in `handle_reject()`: the record that already
	 * stands for the institution is not something a spam mark takes back.
	 */
	public function handle_spam() {
		$application_id = WPCPM_Request::posted_id( self::FIELD_APPLICATION );

		$this->verify( self::ACTION_SPAM . '_' . $application_id );

		$post = self::application( $application_id );

		if ( null === $post ) {
			$this->redirect_back( 'app-unknown' );
		}

		if ( ! in_array( self::application_state( $post ), self::open_states(), true ) ) {
			$this->redirect_back( 'app-state' );
		}

		if ( self::half_done( (int) $post->ID ) ) {
			// The notice names the button the page draws: Undo the approval when that is all that can be pressed.
			$this->redirect_back( self::only_undo( (int) $post->ID ) ? 'app-half-done-undo' : 'app-half-done' );
		}

		update_post_meta( (int) $post->ID, WPCPM_Institution_Application::META_STATE, WPCPM_Institution_Application::STATE_SPAM );
		self::record_event( (int) $post->ID, self::EVENT_SPAM, '' );

		$this->redirect_back( 'app-spam' );
	}

	/**
	 * Put a decided application back in the queue.
	 *
	 * The abort that makes the other four safe to press: a rejection or a spam mark taken in
	 * haste, or a question that turned out to be unnecessary, goes back to `new`. An approved
	 * application is not on this list, because approval created a record and an account and
	 * reopening it would offer Approve on a row that has already had it.
	 *
	 * A spam-filed application that never had the acknowledgement, one the form's checks filed
	 * as spam or one that came past the day's limit on acknowledgements, is sent it now
	 * (`WPCPM_Institution_Application::acknowledge_again()`), as the mentor applications' Put
	 * back in the queue sends theirs: without its link the address can never be confirmed, and
	 * Approve refuses an unconfirmed one. It goes once, since the history then says it went. One
	 * acknowledged before, marked as spam by an Administrator, is sent nothing, and so is one with
	 * no address; a rejected one too, whose applicant has already been told the decision: once it
	 * is open, Send the confirmation link again sends the link. The send counts against the
	 * Administrators' own day of resends, not the form's, and a send that limit or the mail server
	 * refuses leaves the row as it was, with the notice saying which.
	 *
	 * A half-done approval is refused, as the sponsor applications' Put back in the queue refuses
	 * one. It can only be one that was held or waiting on the applicant when Approve was pressed,
	 * since `is_half_done()` answers for an undecided row alone; putting it "back" would say the
	 * row is untouched when the Airtable record already stands.
	 */
	public function handle_reopen() {
		$application_id = WPCPM_Request::posted_id( self::FIELD_APPLICATION );

		$this->verify( self::ACTION_REOPEN . '_' . $application_id );

		$post = self::application( $application_id );

		if ( null === $post ) {
			$this->redirect_back( 'app-unknown' );
		}

		$state = self::application_state( $post );

		if ( ! in_array( $state, self::reopen_states(), true ) ) {
			$this->redirect_back( 'app-state' );
		}

		if ( self::half_done( (int) $post->ID ) ) {
			// The notice names the button the page draws: Undo the approval when that is all that can be pressed.
			$this->redirect_back( self::only_undo( (int) $post->ID ) ? 'app-half-done-undo' : 'app-half-done' );
		}

		$send = self::owed_acknowledgement( $post, $state );

		if ( $send ) {
			$sent = WPCPM_Institution_Application::acknowledge_again( (int) $post->ID );

			if ( 'sent' !== $sent ) {
				$this->redirect_back( 'ceiling' === $sent ? 'app-resend-ceiling' : 'app-ack-not-sent' );
			}
		}

		update_post_meta( (int) $post->ID, WPCPM_Institution_Application::META_STATE, WPCPM_Institution_Application::STATE_NEW );
		self::record_event( (int) $post->ID, $send ? WPCPM_Institution_Acknowledgement::EVENT_REOPENED_ACKNOWLEDGED : self::EVENT_REOPENED, '' );

		$this->redirect_back( $send ? 'app-reopened-sent' : 'app-reopened' );
	}

	/**
	 * Send the confirmation link again: the acknowledgement, with the link that confirms the
	 * address, to an open application whose address is not confirmed yet.
	 *
	 * Approve refuses until the address is confirmed, and only that link confirms it. Until
	 * 1.123.26 nothing sent it a second time, so a row past the day's limit on acknowledgements,
	 * a spam-filed row put back and an applicant who could not find the email were stuck for good. The
	 * email is the form's own, through its own sender, and carries the same link as the first:
	 * see `WPCPM_Institution_Application::acknowledge_again()` for why the first keeps working.
	 *
	 * Capability and the nonce keyed to the application first, then the state: an open
	 * application only, since a decided one is not waiting on its applicant, and an unconfirmed
	 * address only, since a confirmed one has nothing left to follow. The send counts against
	 * the Administrators' own day of resends, not the form's, and is refused past it with the
	 * notice saying so. The application stays where it is; its history records the send and who
	 * pressed.
	 */
	public function handle_resend_link() {
		$application_id = WPCPM_Request::posted_id( self::FIELD_APPLICATION );

		$this->verify( self::ACTION_RESEND_LINK . '_' . $application_id );

		$post = self::application( $application_id );

		if ( null === $post ) {
			$this->redirect_back( 'app-unknown' );
		}

		if ( ! in_array( self::application_state( $post ), self::open_states(), true ) ) {
			$this->redirect_back( 'app-state' );
		}

		if ( self::address_confirmed( $post ) ) {
			$this->redirect_back( 'app-link-confirmed' );
		}

		if ( ! is_email( self::application_email( $post ) ) ) {
			$this->redirect_back( 'app-link-no-email' );
		}

		$sent = WPCPM_Institution_Application::acknowledge_again( (int) $post->ID );

		if ( 'sent' !== $sent ) {
			$this->redirect_back( 'ceiling' === $sent ? 'app-resend-ceiling' : 'app-ack-not-sent' );
		}

		self::record_event( (int) $post->ID, WPCPM_Institution_Acknowledgement::EVENT_LINK_SENT, '' );

		$this->redirect_back( 'app-link-sent' );
	}

	/**
	 * Add a language the applicant typed to the list of every form, whatever state the application is in. The application
	 * and its state stay as they are; its history says who added which.
	 */
	public function handle_language() {
		$application_id = WPCPM_Request::posted_id( self::FIELD_APPLICATION );

		$this->verify( self::ACTION_LANGUAGE . '_' . $application_id );

		$post = self::application( $application_id );

		if ( null === $post ) {
			$this->redirect_back( 'app-unknown' );
		}

		$answers                = WPCPM_Institution_Application::site_answers( (int) $post->ID );
		list( $outcome, $name ) = WPCPM_Spoken_Languages::add_from( isset( $answers['student_languages'] ) ? $answers['student_languages'] : array() );
		$said                   = array(
			'added'   => 'app-language-added',
			'listed'  => 'app-language-listed',
			'refused' => 'app-language-refused',
			'failed'  => 'app-language-failed',
			'unknown' => 'app-language-unknown',
		);

		if ( 'added' === $outcome ) {
			self::record_event( (int) $post->ID, self::EVENT_LANGUAGE, $name );
		}

		$this->back_to_application( $said[ $outcome ], $post );
	}

	/**
	 * Delete one decided application for good, and log that it happened.
	 *
	 * `wp_delete_post( $id, true )`: no trash, because a retention rule that leaves the row
	 * in the trash has not deleted anything. Only a decided application can be purged, so a
	 * queue row cannot be made to disappear by a mis-click; the log row that replaces it
	 * carries the reference and the date and nothing a person wrote.
	 */
	public function handle_purge() {
		$application_id = WPCPM_Request::posted_id( self::FIELD_APPLICATION );

		$this->verify( self::ACTION_PURGE . '_' . $application_id );

		$post = self::application( $application_id );

		if ( null === $post ) {
			$this->redirect_back( 'app-unknown' );
		}

		$state = self::application_state( $post );

		if ( ! in_array( $state, self::purgeable_states(), true ) ) {
			$this->redirect_back( 'app-state' );
		}

		$reference = self::application_reference( $post );
		$post_id   = (int) $post->ID;

		if ( ! wp_delete_post( $post_id, true ) ) {
			$this->redirect_back( 'app-failed' );
		}

		self::log_purge( $post_id, $reference, $state, 0, get_current_user_id() );

		$this->redirect_back( 'app-purged' );
	}


	/*
	 * Notifications
	 * --------------------------------------------------------------------
	 */

	/**
	 * Tell the program managers something.
	 *
	 * The one mechanism for every queue event: recipients are the setting named by
	 * `$setting_key` (`agreement_notify`, labeled Who is emailed about institutions since
	 * 1.123.26, for every institution email that names no other: a new application, an upload,
	 * the reminder, the template notice and a last member leaving; `report_notify` for the
	 * semester report job) when it names anybody, otherwise every account holding the
	 * management capability that has an address. Program managers here are WordPress
	 * administrators, so the default reaches the technical ones too; the setting narrows it
	 * and should be set before the first real upload. Every send goes through `WPCPM_Mail`,
	 * so it is logged and filtered like any other message: `send()` for an address that
	 * belongs to an account, so the message is built in that person's language, and
	 * `send_to()` for a bare address.
	 *
	 * The assigned Administrator is named in a body when a message is about their institution, never
	 * added here as a recipient: routing is information, not a mailing list.
	 *
	 * @param string   $context     Short label for the mail log, e.g. `agreement-landed`.
	 * @param callable $build       Builder in `WPCPM_Mail::send()`'s shape. It receives a
	 *                              `WP_User` for an account and the address string for a bare
	 *                              address, and returns `subject`, `body` and optionally
	 *                              `headers`.
	 * @param string   $setting_key The settings key naming the recipients.
	 * @return int How many messages were handed off.
	 */
	public static function notify_managers( $context, $build, $setting_key = 'agreement_notify' ) {
		if ( ! is_callable( $build ) ) {
			return 0;
		}

		$sent = 0;

		foreach ( self::recipients( $setting_key ) as $one ) {
			$handed = $one instanceof WP_User ? WPCPM_Mail::send( $one, $context, $build ) : WPCPM_Mail::send_to( $one, $context, $build );
			$sent  += $handed ? 1 : 0;
		}

		return $sent;
	}

	/**
	 * Who `notify_managers()` writes to: the addresses a setting names, each as its account where it is one's, or every
	 * account that manages the program when it names none. The one reading of it, which the Monday email of
	 * applications (`WPCPM_Applications_Weekly`) asks too, so a reminder goes to the people its first email went to.
	 *
	 * @param string $setting_key The settings key naming the recipients.
	 * @return array<int,WP_User|string> Accounts, and bare addresses as they were typed.
	 */
	public static function recipients( $setting_key = 'agreement_notify' ) {
		$setting = trim( (string) WPCPM_Settings::get_value( (string) $setting_key, '' ) );

		if ( '' === $setting ) {
			return self::managers();
		}

		$found = array();

		foreach ( array_unique( array_filter( array_map( 'trim', explode( ',', $setting ) ) ) ) as $address ) {
			$user    = get_user_by( 'email', $address );
			$found[] = $user instanceof WP_User && $user->exists() ? $user : $address;
		}

		return $found;
	}

	/**
	 * Every account holding the management capability that has an address.
	 *
	 * The query narrows by capability, which WordPress resolves to the roles that grant it;
	 * `user_can()` then decides per account, so a capability removed from a role by another
	 * plugin, or granted to one account by hand, is answered by the same test the screens use.
	 *
	 * @return WP_User[]
	 */
	public static function managers() {
		// Every account with the capability, never a first page of them: a notification must
		// reach every manager and the reviewer choices must offer every one. Capped at 200
		// until 1.117.3, the way the Students screen was capped at 500 until 1.117.1.
		$users = get_users(
			array(
				'capability' => WPCPM_Roles::CAP_MANAGE,
				'orderby'    => 'ID',
				'order'      => 'ASC',
				'number'     => -1,
			)
		);

		$managers = array();

		foreach ( (array) $users as $user ) {
			if ( ! $user instanceof WP_User || '' === trim( (string) $user->user_email ) ) {
				continue;
			}

			if ( user_can( $user, WPCPM_Roles::CAP_MANAGE ) ) {
				$managers[] = $user;
			}
		}

		return $managers;
	}

	/*
	 * The application queue
	 * --------------------------------------------------------------------
	 */

	/**
	 * The application a handler was posted for, or null when it is not one of ours.
	 *
	 * The post type is checked and not only the ID: `admin-post.php` takes whatever number
	 * is posted, and a handler that trusted it would set an application state on a page.
	 *
	 * @param int $application_id Post ID.
	 * @return WP_Post|null
	 */
	private static function application( $application_id ) {
		$post = get_post( (int) $application_id );

		if ( ! $post instanceof WP_Post || WPCPM_Institution_Application::POST_TYPE !== $post->post_type ) {
			return null;
		}

		return $post;
	}

	/**
	 * One application's state.
	 *
	 * Public since 1.92.0 for the Administrator Dashboard, which draws the same queue.
	 *
	 * @param WP_Post $post The application.
	 * @return string One of `WPCPM_Institution_Application`'s `STATE_` values, or ''.
	 */
	public static function application_state( WP_Post $post ) {
		return (string) get_post_meta( (int) $post->ID, WPCPM_Institution_Application::META_STATE, true );
	}

	/**
	 * One application's reference, e.g. `APP-2026-0007`.
	 *
	 * Public since 1.92.0 for the Administrator Dashboard, which draws the same queue.
	 *
	 * @param WP_Post $post The application.
	 * @return string
	 */
	public static function application_reference( WP_Post $post ) {
		$stored = (string) get_post_meta( (int) $post->ID, WPCPM_Institution_Application::META_REFERENCE, true );

		// The stored one first, because it is what the acknowledgement quoted; the computed
		// one behind it, so a row whose stamp went missing still has something to be called.
		return '' !== $stored ? $stored : WPCPM_Institution_Application::reference( (int) $post->ID );
	}

	/**
	 * The answers as they were stored, keyed by Airtable column name.
	 *
	 * Public since 1.92.0 for the Administrator Dashboard, which draws the same queue.
	 *
	 * @param WP_Post $post The application.
	 * @return array
	 */
	public static function application_fields( WP_Post $post ) {
		$fields = get_post_meta( (int) $post->ID, WPCPM_Institution_Application::META_FIELDS, true );

		return is_array( $fields ) ? $fields : array();
	}

	/**
	 * The address the applicant gave, or '' when there is not a usable one.
	 *
	 * The column is named through the sync's map rather than as a literal, so the base's
	 * spelling of it is asserted in one place and against one fixture.
	 *
	 * Public since 1.92.0 for the Administrator Dashboard, which draws the same queue.
	 *
	 * @param WP_Post $post The application.
	 * @return string
	 */
	public static function application_email( WP_Post $post ) {
		$columns = WPCPM_Institutions_Sync::fields();
		$key     = isset( $columns['contact_email'] ) ? $columns['contact_email'] : 'Contact Email';
		$fields  = self::application_fields( $post );

		return isset( $fields[ $key ] ) ? sanitize_email( (string) $fields[ $key ] ) : '';
	}

	/**
	 * The three states that put an application in the queue.
	 *
	 * `held` is in the list on purpose: a submission the anti-spam checks degraded is one
	 * nobody was told about, so if it is not in front of a manager nobody ever sees it.
	 *
	 * Public since 1.92.0 for the Administrator Dashboard, which draws the same queue.
	 *
	 * @return string[]
	 */
	public static function open_states() {
		return array(
			WPCPM_Institution_Application::STATE_NEW,
			WPCPM_Institution_Application::STATE_HELD,
			WPCPM_Institution_Application::STATE_INFO,
		);
	}

	/**
	 * The states a manager may put back to `new`.
	 *
	 * Public since 1.92.0 for the Administrator Dashboard, which draws the same queue.
	 *
	 * @return string[]
	 */
	public static function reopen_states() {
		return array(
			WPCPM_Institution_Application::STATE_HELD,
			WPCPM_Institution_Application::STATE_INFO,
			WPCPM_Institution_Application::STATE_SPAM,
			WPCPM_Institution_Application::STATE_REJECTED,
		);
	}

	/**
	 * The states that may be deleted, by hand or by the retention cron.
	 *
	 * The same three the retention settings name, and never an open one: an application
	 * waiting for a decision is somebody's unanswered letter.
	 *
	 * Public since 1.92.0 for the Administrator Dashboard, which draws the same queue.
	 *
	 * @return string[]
	 */
	public static function purgeable_states() {
		return array(
			WPCPM_Institution_Application::STATE_SPAM,
			WPCPM_Institution_Application::STATE_REJECTED,
			WPCPM_Institution_Application::STATE_APPROVED,
		);
	}

	/**
	 * A state in the words the screen uses for it.
	 *
	 * Public since 1.123.27 for the Administrator Dashboard, whose applications card prints a
	 * state in these words, so the card and this screen name one state the same way.
	 *
	 * @param string $state An application state.
	 * @return string
	 */
	public static function application_state_label( $state ) {
		$labels = array(
			WPCPM_Institution_Application::STATE_NEW      => __( 'new', 'wpcredits-program-manager' ),
			WPCPM_Institution_Application::STATE_HELD     => __( 'held by the anti-spam checks', 'wpcredits-program-manager' ),
			WPCPM_Institution_Application::STATE_INFO     => __( 'waiting on the applicant', 'wpcredits-program-manager' ),
			WPCPM_Institution_Application::STATE_SPAM     => __( 'marked as spam', 'wpcredits-program-manager' ),
			WPCPM_Institution_Application::STATE_REJECTED => __( 'rejected', 'wpcredits-program-manager' ),
			WPCPM_Institution_Application::STATE_APPROVED => __( 'approved', 'wpcredits-program-manager' ),
		);

		return isset( $labels[ $state ] ) ? $labels[ $state ] : $state;
	}

	/**
	 * Which outcome message a refused approval gets.
	 *
	 * Mapped rather than passed through: an approval's `WP_Error` message is written for the
	 * caller, and what a manager needs is the sentence that says what to do next. Each code a
	 * person can act on gets its own; a code nobody can act on, an Airtable request that never
	 * came back or a capability that went away mid-request, falls through to "it did not land".
	 *
	 * @param string $code The `WP_Error` code from `WPCPM_Institution_Approval::approve()`.
	 * @return string Outcome slug for the flash.
	 */
	private static function approval_outcome( $code ) {
		$outcomes = array(
			'wpcpm_app_unknown'       => 'app-unknown',
			'wpcpm_app_state'         => 'app-state',
			'wpcpm_app_unverified'    => 'app-unverified',
			'wpcpm_app_email'         => 'app-email',
			'wpcpm_app_country'       => 'app-country',
			'wpcpm_app_busy'          => 'app-busy',
			'wpcpm_app_fields'        => 'app-incomplete',
			'wpcpm_app_no_email'      => 'app-incomplete',
			'wpcpm_app_name'          => 'app-incomplete',

			// A school already working on the site, which an application does not join: no number of presses
			// changes that, so neither is `app-failed`.
			'wpcpm_app_has_member'    => 'app-has-member',
			'wpcpm_app_name_only'     => 'app-name-only',

			// The membership refusals. Named separately from `app-failed` because that
			// sentence ends with "pressing Approve again completes the rest", which is true
			// of a write that failed halfway and false of these: the account they name is
			// already somebody else's, and no number of presses changes that.
			'wpcpm_member_elsewhere'  => 'app-member-elsewhere',
			'wpcpm_member_is_admin'   => 'app-member-taken',
			'wpcpm_member_is_student' => 'app-member-taken',
		);

		// A resumed approval that can no longer join its school, undone: the application is open again.
		$outcomes += array(
			'wpcpm_app_undone_member'            => 'app-undone-member',
			'wpcpm_app_undone_member_account'    => 'app-undone-member-account',
			'wpcpm_app_undone_name_only'         => 'app-undone-name-only',
			'wpcpm_app_undone_name_only_account' => 'app-undone-name-only-account',
		);

		return isset( $outcomes[ (string) $code ] ) ? $outcomes[ (string) $code ] : 'app-failed';
	}

	/**
	 * A posted note, cleaned and trimmed. Each caller measures what was typed
	 * (`WPCPM_Typed_Text::box_length()`) and refuses it over `MAX_NOTE`: the question and the
	 * rejection's reason alike, neither of them cut.
	 *
	 * `sanitize_textarea_field()` and not `WPCPM_Request::posted_text()`: a question to an
	 * applicant has paragraphs in it, and `sanitize_text_field()` would fold them into one
	 * line. Only ever called from a handler that has already checked the capability and the
	 * nonce, exactly as the rest of the `posted_` family is.
	 *
	 * @param string $name Field name.
	 * @return string
	 */
	private static function posted_note( $name ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verify() has checked the nonce before any handler reaches here.
		if ( ! isset( $_POST[ $name ] ) || ! is_scalar( $_POST[ $name ] ) ) {
			return '';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- As above.
		return trim( sanitize_textarea_field( wp_unslash( $_POST[ $name ] ) ) );
	}

	/**
	 * The question's box by its name, the first words of its label, so the form and the sentences
	 * that refuse a question name it alike. The label's second sentence says how it is sent, and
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
	 * Back to the application a question or a Reject was refused for, or a language was added from, with
	 * the outcome flashed for the person who pressed, and stop.
	 *
	 * The refusal is of the box's own words, and the box gets back what was typed, so the press
	 * lands where that box is drawn: the application opened on this screen, or, for a press from
	 * the Administrator Dashboard, its applications card there (`WPCPM_Return::url()`).
	 *
	 * @param string  $status An outcome key `queue_messages()` words.
	 * @param WP_Post $post   The application.
	 */
	private function back_to_application( $status, WP_Post $post ) {
		WPCPM_Flash::set( $this->flash_key(), $status );

		$opened = add_query_arg( self::ARG_APPLICATION, (int) $post->ID, $this->admin_url() );

		wp_safe_redirect( class_exists( 'WPCPM_Return' ) ? WPCPM_Return::url( $opened ) : $opened );
		exit;
	}

	/**
	 * Add one row to an application's own history.
	 *
	 * Through the form's own writer, so the shape of a history row is decided in one place
	 * and the sanitizing with it. This is where a rejection's reason lives, and the only
	 * place it lives.
	 *
	 * @param int    $post_id Application post ID.
	 * @param string $event   What happened.
	 * @param string $note    What the manager wrote, or ''.
	 */
	private static function record_event( $post_id, $event, $note ) {
		WPCPM_Institution_Application::add_event( (int) $post_id, $event, get_current_user_id(), $note );
	}

	/**
	 * Whether an approval was begun on this application and left unfinished.
	 *
	 * One guarded call to `WPCPM_Institution_Approval::is_half_done()`, which owns the stamp and
	 * the test, so the three handlers that refuse and the two places that mark it read the one
	 * answer, as the sponsor applications' `half_done()` reads theirs. Guarded because the queue
	 * is drawn on the Administrator Dashboard as well, and a card must not fatal because a class
	 * it only reports on is not loaded.
	 *
	 * @param int $application_id The application.
	 * @return bool
	 */
	private static function half_done( $application_id ) {
		return class_exists( 'WPCPM_Institution_Approval' ) && method_exists( 'WPCPM_Institution_Approval', 'is_half_done' ) && WPCPM_Institution_Approval::is_half_done( (int) $application_id );
	}

	/**
	 * The mark a half-done approval carries, wherever the application's decisions are drawn: on the
	 * Administrator Dashboard's card and on this screen's opened application, and on its row in this
	 * screen's queue, as the sponsor applications' rows carry theirs. Nothing for one whose approval
	 * was not begun.
	 *
	 * In each page's own form, as the sponsor applications draw theirs: on the card, the note the
	 * Sponsor applications card prints (`WPCPM_Administrators_Cards`), the one note that says a
	 * decision below it will be refused; here, the queue's amber mark with its sentence
	 * (`WPCPM_Sponsor_Application::render_half_done_mark()`). Both in the institution's words: what
	 * the first press left standing is the Airtable record, and maybe the account.
	 *
	 * @param int    $application_id The application.
	 * @param string $where          WPCPM_Return::DASHBOARD when drawn on the Administrator Dashboard,
	 *                               else ''.
	 */
	private static function render_half_done_mark( $application_id, $where ) {
		if ( ! self::half_done( (int) $application_id ) ) {
			return;
		}

		// A half-done adoption the press can no longer finish (the setting on, the preview refusing it): the mark says
		// why, and that Undo the approval, drawn in the place of Approve, opens the application again.
		$undo = self::undo_sentence( (int) $application_id );

		if ( '' !== $undo ) {
			if ( class_exists( 'WPCPM_Return' ) && WPCPM_Return::DASHBOARD === (string) $where ) {
				echo WPCPM_UI::note( $undo ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::note().

				return;
			}

			printf(
				'<p><span class="wpcpm-inst-mark wpcpm-inst-mark--half-done" title="%1$s">%2$s</span> %3$s</p>',
				esc_attr__( 'An earlier press of Approve stopped partway, so a record for the institution, and maybe the account, already exist.', 'wpcredits-program-manager' ),
				esc_html__( 'approval stopped partway', 'wpcredits-program-manager' ),
				esc_html( $undo )
			);

			return;
		}

		if ( class_exists( 'WPCPM_Return' ) && WPCPM_Return::DASHBOARD === (string) $where ) {
			// On the Administrator Dashboard, the note part (Task 17b, ruling 1).
			$stopped = WPCPM_Institutions_Index::on_site()
				? __( 'An earlier press of Approve stopped partway, so a record for the institution, and maybe the account, already exist. Press Approve again to finish. Reject, Reject as spam and Put back in the queue are refused until it is.', 'wpcredits-program-manager' )
				: __( 'Approving this application stopped partway: the institution\'s Airtable record, and maybe its account, already exist. Press Approve again to finish. Reject, Reject as spam and Put back in the queue are refused until it is.', 'wpcredits-program-manager' );

			echo WPCPM_UI::note( $stopped ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::note().

			return;
		}

		printf(
			'<p><span class="wpcpm-inst-mark wpcpm-inst-mark--half-done" title="%1$s">%2$s</span> %3$s</p>',
			esc_attr(
				WPCPM_Institutions_Index::on_site()
					? __( 'An earlier press of Approve stopped partway, so a record for the institution, and maybe the account, already exist.', 'wpcredits-program-manager' )
					: __( 'An earlier press of Approve created the institution\'s Airtable record and then stopped, so the record, and maybe the account, already exist.', 'wpcredits-program-manager' )
			),
			esc_html__( 'approval stopped partway', 'wpcredits-program-manager' ),
			esc_html__( 'Press Approve again to finish. Reject, Reject as spam and Put back in the queue are refused until it is.', 'wpcredits-program-manager' )
		);
	}

	/**
	 * Whether a half-done application can only be undone, so the page draws Undo the approval in Approve's place
	 * (`undo_sentence()`), and a press refused on it names that button.
	 *
	 * @param int $application_id The application post.
	 * @return bool
	 */
	private static function only_undo( $application_id ) {
		return '' !== self::undo_sentence( $application_id );
	}

	/**
	 * For a half-done application whose resume the press would refuse (the setting on, `join_preview()` refusing a
	 * stamped adoption), the half-done mark's sentence: why it cannot be finished and that Undo the approval opens it
	 * again; '' for any other application, whose mark is as it was.
	 *
	 * @param int $application_id The application post.
	 * @return string
	 */
	private static function undo_sentence( $application_id ) {
		$join = WPCPM_Institutions_Index::on_site() ? WPCPM_Institution_Approval::join_preview( (int) $application_id ) : null;

		if ( ! is_array( $join ) || '' === (string) $join['refusal'] ) {
			return '';
		}

		if ( 'wpcpm_app_has_member' === (string) $join['refusal'] ) {
			return __( 'This approval was started earlier and cannot be finished: this school already has members on the site, so an application cannot join it. Press Undo the approval to open the application again.', 'wpcredits-program-manager' );
		}

		return __( 'This approval was started earlier and cannot be finished: a school of this name is already a partner on the site, and this address is not its contact email. Press Undo the approval to open the application again.', 'wpcredits-program-manager' );
	}

	/**
	 * Whether the applicant has confirmed the address, which Approve asks before anything else.
	 *
	 * @param WP_Post $post The application.
	 * @return bool
	 */
	private static function address_confirmed( WP_Post $post ) {
		return '' !== trim( (string) get_post_meta( (int) $post->ID, WPCPM_Institution_Application::META_VERIFIED, true ) );
	}

	/**
	 * Whether the applicant was sent the acknowledgement, with the link that confirms the address.
	 *
	 * The one answer (`WPCPM_Institution_Acknowledgement::given()`), which a second press of the form
	 * reads too, so the queue and the form never disagree about it.
	 *
	 * @param WP_Post $post The application.
	 * @return bool
	 */
	private static function acknowledged( WP_Post $post ) {
		return WPCPM_Institution_Acknowledgement::given( $post );
	}

	/**
	 * How many things are waiting for a manager: applications, signed agreements and requests from
	 * institutions together, the three kinds the queue lists, so the bubble counts what the queue
	 * shows.
	 *
	 * Stops at `COUNT_MAX`, because the caller is a bubble on every admin page load: what a
	 * manager does about a queue is the same at two hundred as at two thousand, and the
	 * difference between those two numbers is a cost the whole of wp-admin would carry.
	 *
	 * A test institution's items are listed in the queue and left out of this number: each of the
	 * three readers is read with its own bound first, and the test items are dropped after that
	 * bounded read, so the question stays the same size however many test items there are.
	 *
	 * @return int Between 0 and `COUNT_MAX`.
	 */
	private static function queue_count() {
		// One more than the bubble can show, from each of the three, and no further: this runs
		// on every wp-admin page load, so the question it asks has to stay the same size whatever
		// the queue does. `COUNT_MAX + 1` is enough to tell "199" from "200 or more".
		$limit   = self::COUNT_MAX + 1;
		$waiting = count( WPCPM_Test_Institutions::real_application_ids( WPCPM_Institution_Application::pending_ids( $limit ) ) )
			+ count( WPCPM_Test_Institutions::real_post_ids( (array) WPCPM_Institution_Agreement::awaiting_review( $limit ), WPCPM_Institution_Agreement::META_INSTITUTION ) )
			+ count( WPCPM_Test_Institutions::real_post_ids( (array) WPCPM_Institution_Request::open_requests( $limit ), WPCPM_Institution_Request::META_INSTITUTION ) );

		return min( self::COUNT_MAX, $waiting );
	}

	/**
	 * The name of the Administrator an institution is assigned to, for a queue row's "for information".
	 *
	 * @param string $record The institution's record ID.
	 * @return string The name, '' for nobody.
	 */
	private static function assigned_name( $record ) {
		$record = trim( (string) $record );

		return '' === $record ? '' : WPCPM_Institution_Assignment::label( WPCPM_Institution_Assignment::stored_of( $record ) );
	}

	/**
	 * The queue, as one list, oldest first.
	 *
	 * Three kinds of row and one list, because they are one queue: a person works it from the
	 * top, and an application that has waited a week does not become less urgent by being
	 * filed under a different heading than a signed agreement or a request from an institution
	 * that has waited a day.
	 *
	 * Nothing here reads Airtable. All three come from posts this site holds, the country
	 * names from the countries map and the institution names from the pipeline index, so the
	 * cost of the card is bounded by the window and never by how many submissions arrived.
	 *
	 * Bounded because the applications half is written by strangers. All three lists arrive
	 * oldest first, so the oldest `$limit` of each is every row that can reach the top of a list
	 * sorted by age, and only those are built: a request's facts are read for the oldest `$limit`
	 * and no more. The applications half asks the database for that window and asks
	 * for its total apart, as IDs: reading the rows to count them built a `WP_Post` for every
	 * open application and primed the meta cache with each applicant's whole submitted form, to
	 * throw all but the window away (deep check FADMN-2, whose Administrator Dashboard half
	 * shipped with it). `waiting` is the whole number so the card can say it is showing part
	 * of it - the agreements and the requests in it are as many as their own readers return,
	 * each under a ceiling of its own, and the applications are counted in full because that
	 * is the half that can be flooded.
	 *
	 * A request from an institution is overdue by its own rule, the mark
	 * `WPCPM_Institution_Request::facts()` answers with (`OVERDUE_DAYS`), and not by
	 * `agreement_review_days`: that setting measures a manager reading something on their own
	 * desk, and a request measures a school waiting on the program.
	 *
	 * A request row is labeled by the request's kind: "Mentor request" for `mentor`, raised from a
	 * student's card, "Details to correct" for `details`, a school's request to correct its name,
	 * website, city, country or contact's email, and "Request" for any other kind the store holds,
	 * with the kind's own words printed under it: `add`, which the import raises for a student it
	 * created, is one of those, so no other kind is ever called a mentor request.
	 *
	 * @param int $limit How many rows to build, at most.
	 * @return array{rows: array[], waiting: int} `waiting` is the real total, a test institution's
	 *               items left out. Rows: `test` (bool), `kind` (`application`, `agreement` or
	 *               `request`), `kind_label`, `id`, `at`, `overdue`, `name`, `country_name`,
	 *               `contact`, `state`, `signals`, `duplicate`, `record`, and on a request
	 *               row `request_kind`, `request_label`, `student`, `student_name`,
	 *               `actor_name` and `note`.
	 */
	private static function queue_rows( $limit ) {
		$limit = max( 1, (int) $limit );
		$now   = time();
		$rows  = array();
		// An application and an agreement each have their own number of days.
		$late_application = max( 1, (int) WPCPM_Settings::get_value( 'application_remind_days', 7 ) ) * DAY_IN_SECONDS;
		$late_agreement   = max( 1, (int) WPCPM_Settings::get_value( 'agreement_review_days', 3 ) ) * DAY_IN_SECONDS;

		$open_states  = self::open_states();
		$applications = WPCPM_Institution_Application::applications( $open_states, $limit );
		$documents    = array_map( 'intval', (array) WPCPM_Institution_Agreement::awaiting_review() );
		$requests     = array_map( 'intval', (array) WPCPM_Institution_Request::open_requests( WPCPM_Institution_Request::QUEUE_MAX ) );
		// The real total: a test institution's items are listed below and left out of this number.
		$waiting = count( WPCPM_Test_Institutions::real_application_ids( WPCPM_Institution_Application::application_ids( $open_states ) ) )
			+ count( WPCPM_Test_Institutions::real_post_ids( $documents, WPCPM_Institution_Agreement::META_INSTITUTION ) )
			+ count( WPCPM_Test_Institutions::real_post_ids( $requests, WPCPM_Institution_Request::META_INSTITUTION ) );
		$tests   = array_fill_keys( WPCPM_Test_Institutions::test_ids(), true );

		$documents  = array_slice( $documents, 0, $limit );
		$requests   = array_slice( $requests, 0, $limit );
		$duplicates = self::duplicates( $applications );

		foreach ( $applications as $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}

			$country = (string) get_post_meta( (int) $post->ID, WPCPM_Institution_Application::META_COUNTRY, true );
			$at      = (int) get_post_time( 'U', true, $post );
			$name    = trim( (string) $post->post_title );

			$rows[] = array(
				'kind'         => 'application',
				'kind_label'   => __( 'Application', 'wpcredits-program-manager' ),
				'id'           => (int) $post->ID,
				'at'           => $at,
				'overdue'      => ( $now - $at ) > $late_application,
				'name'         => '' !== $name ? $name : __( '(no name)', 'wpcredits-program-manager' ),
				'country_name' => self::country_name( $country, (string) get_post_meta( (int) $post->ID, WPCPM_Institution_Application::META_COUNTRY_NAME, true ) ),
				'contact'      => WPCPM_Institution_Assignment::application_label( (int) $post->ID ),
				'state'        => self::application_state( $post ),
				// Carried on the row rather than counted again when it is drawn: a held row
				// has to say on the list that it was held, and how many checks held it.
				'signals'      => self::signals( $post ),
				'duplicate'    => in_array( (int) $post->ID, $duplicates, true ),
				'record'       => '',
				'test'         => WPCPM_Sponsors_Index::is_test_name( $name ),
			);
		}

		foreach ( $documents as $post_id ) {
			$post = get_post( (int) $post_id );

			if ( ! $post instanceof WP_Post ) {
				continue;
			}

			$record = (string) get_post_meta( (int) $post->ID, WPCPM_Institution_Agreement::META_INSTITUTION, true );
			$index  = WPCPM_Institutions_Index::row( $record );
			$index  = is_array( $index ) ? $index : array();

			$country = isset( $index['country'] ) ? (string) $index['country'] : '';
			$at      = (int) get_post_time( 'U', true, $post );
			$name    = self::institution_name( $record );

			$rows[] = array(
				'kind'         => 'agreement',
				'kind_label'   => __( 'Signed agreement', 'wpcredits-program-manager' ),
				'id'           => (int) $post->ID,
				'at'           => $at,
				'overdue'      => ( $now - $at ) > $late_agreement,
				'name'         => $name,
				'country_name' => self::country_name( $country, isset( $index['country_name'] ) ? (string) $index['country_name'] : '' ),
				'contact'      => self::assigned_name( $record ),
				'state'        => '',
				'signals'      => array(),
				'duplicate'    => false,
				'record'       => $record,
				'test'         => isset( $tests[ trim( $record ) ] ) || WPCPM_Sponsors_Index::is_test_name( $name ),
			);
		}

		foreach ( $requests as $request_id ) {
			$facts = (array) WPCPM_Institution_Request::facts( $request_id );

			if ( empty( $facts ) ) {
				continue;
			}

			$country = isset( $facts['country'] ) ? (string) $facts['country'] : '';

			$rows[] = array(
				'kind'          => 'request',
				'kind_label'    => self::request_row_label( (string) $facts['kind'] ),
				'id'            => (int) $facts['id'],
				'at'            => (int) $facts['at'],
				'overdue'       => ! empty( $facts['overdue'] ),
				'name'          => (string) $facts['institution_name'],
				'country_name'  => self::country_name( $country, isset( $facts['country_name'] ) ? (string) $facts['country_name'] : '' ),
				'contact'       => self::assigned_name( (string) $facts['institution'] ),
				'state'         => '',
				'signals'       => array(),
				'duplicate'     => false,
				'record'        => (string) $facts['institution'],
				'test'          => isset( $tests[ trim( (string) $facts['institution'] ) ] ) || WPCPM_Sponsors_Index::is_test_name( (string) $facts['institution_name'] ),
				'request_kind'  => (string) $facts['kind'],
				'request_label' => (string) $facts['kind_label'],
				'student'       => (string) $facts['student'],
				'student_name'  => (string) $facts['student_name'],
				'actor_name'    => (string) $facts['actor_name'],
				'note'          => (string) $facts['note'],
			);
		}

		usort(
			$rows,
			static function ( $a, $b ) {
				return $a['at'] === $b['at'] ? $a['id'] - $b['id'] : $a['at'] - $b['at'];
			}
		);

		return array(
			// Sliced after the sort, so the window is the oldest of the three kinds together
			// rather than the oldest of each with the newer kinds pushed off the end.
			'rows'    => array_slice( $rows, 0, $limit ),
			'waiting' => $waiting,
		);
	}

	/**
	 * What a request row is called in the queue, by the request's kind.
	 *
	 * A mentor request, raised from a student's card; the details to correct a school asked for; and a
	 * request for any other kind the store holds, whose own words the row prints under it.
	 *
	 * @param string $kind The request's kind.
	 * @return string
	 */
	private static function request_row_label( $kind ) {
		switch ( $kind ) {
			case WPCPM_Institution_Request::KIND_MENTOR:
				return __( 'Mentor request', 'wpcredits-program-manager' );

			case WPCPM_Institution_Request::KIND_DETAILS:
				return __( 'Details to correct', 'wpcredits-program-manager' );
		}

		return __( 'Request', 'wpcredits-program-manager' );
	}

	/**
	 * What the form's checks recorded against one application.
	 *
	 * Public since 1.92.0 for the Administrator Dashboard, which draws the same queue.
	 *
	 * @param WP_Post $post The application.
	 * @return string[] Signal slugs, in the order they were raised.
	 */
	public static function signals( WP_Post $post ) {
		$stored = get_post_meta( (int) $post->ID, WPCPM_Institution_Application::META_SIGNALS, true );

		if ( ! is_array( $stored ) ) {
			return array();
		}

		return array_values( array_unique( array_filter( array_map( 'strval', $stored ), 'strlen' ) ) );
	}

	/**
	 * Which applications are like each other, by the address the form stored, hashed, or by the name, trimmed and in
	 * small letters: the pairs a person has to see before deciding either.
	 *
	 * @param WP_Post[] $posts The applications to compare.
	 * @return array<int, int[]> An application's ID => the IDs of the others like it; one like none is not in it.
	 */
	public static function look_alikes( array $posts ) {
		$groups = array();
		$alike  = array();

		foreach ( $posts as $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}

			$email = trim( (string) get_post_meta( (int) $post->ID, WPCPM_Institution_Application::META_EMAIL, true ) );
			$name  = self::lower( $post->post_title );

			if ( '' !== $email ) {
				$groups[ 'email ' . $email ][] = (int) $post->ID;
			}

			if ( '' !== $name ) {
				$groups[ 'name ' . $name ][] = (int) $post->ID;
			}
		}

		foreach ( $groups as $ids ) {
			foreach ( $ids as $id ) {
				$others = array_values( array_diff( $ids, array( $id ) ) );

				if ( array() !== $others ) {
					$alike[ $id ] = array_values( array_unique( array_merge( $alike[ $id ] ?? array(), $others ) ) );
				}
			}
		}

		foreach ( $alike as $id => $others ) {
			sort( $others );
			$alike[ $id ] = $others;
		}

		ksort( $alike );

		return $alike;
	}

	/**
	 * Which of the open applications look like each other.
	 *
	 * Nothing is merged, ever: a stranger submitting first with a target's published address
	 * must never be able to edit or suppress the genuine submission. So the queue flags and
	 * a manager decides, on the hashed address the form stored and on the trimmed, lowered
	 * name, which is the same pair the live search asks Airtable about.
	 *
	 * The form's own signal is honored too, whichever way round it stores it, so a duplicate
	 * of something already decided is still flagged after the twin has left the queue, and the
	 * later of a pair the queue's window has split still carries its flag when it is drawn.
	 * The older one of such a pair does not, which is one of the things the card is saying
	 * when it says it is showing part of a longer list.
	 *
	 * @param array $posts Open applications; the queue passes the window it is drawing.
	 * @return int[] Post IDs to flag.
	 */
	private static function duplicates( array $posts ) {
		$by_email = array();
		$by_name  = array();
		$flagged  = array();

		foreach ( $posts as $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}

			$email = trim( (string) get_post_meta( (int) $post->ID, WPCPM_Institution_Application::META_EMAIL, true ) );
			$name  = self::lower( $post->post_title );

			if ( '' !== $email ) {
				$by_email[ $email ][] = (int) $post->ID;
			}

			if ( '' !== $name ) {
				$by_name[ $name ][] = (int) $post->ID;
			}

			$signals = get_post_meta( (int) $post->ID, WPCPM_Institution_Application::META_SIGNALS, true );

			if ( is_array( $signals ) && in_array( self::SIGNAL_DUPLICATE, $signals, true ) ) {
				$flagged[] = (int) $post->ID;
			}
		}

		foreach ( array_merge( array_values( $by_email ), array_values( $by_name ) ) as $group ) {
			if ( count( $group ) > 1 ) {
				$flagged = array_merge( $flagged, $group );
			}
		}

		return array_values( array_unique( $flagged ) );
	}

	/**
	 * A value lowered for comparison, with mbstring where there is any.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	private static function lower( $value ) {
		$value = trim( (string) $value );

		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $value ) : strtolower( $value );
	}

	/**
	 * A country's name from the map, falling back to whatever was stored beside the ID.
	 *
	 * The stamp is the fallback and not the source: a country renamed in the base should
	 * print its new name on a row submitted before the rename.
	 *
	 * Public since 1.92.0 for the Administrator Dashboard, which draws the same queue.
	 *
	 * @param string $country_id Countries record ID.
	 * @param string $stored     The name stored alongside it.
	 * @return string
	 */
	public static function country_name( $country_id, $stored ) {
		$name = WPCPM_Countries::name_of( $country_id );

		return '' !== $name ? $name : trim( (string) $stored );
	}

	/*
	 * Retention
	 * --------------------------------------------------------------------
	 */

	/**
	 * Delete the applications the retention settings say have been kept long enough.
	 *
	 * The daily `CRON_PURGE` run. Three settings, each in days, and **0 means never**: an
	 * approved application is the paper trail behind an account and a record, and the default
	 * keeps it forever on purpose. The clock runs from the decision and not from the
	 * submission, so lengthening a setting gives every row the longer life rather than
	 * deleting a batch that was already past the old one.
	 *
	 * **A held row is kept as long as a rejected one and then goes the same way** (FANON-3).
	 * Held is an open state and nothing removed one: an application the checks held is still
	 * sitting in front of a manager for no reason once it is old enough that a rejected one
	 * would be gone. It shares the rejection's setting rather than owning a fourth, because it
	 * is the same question ("how long is an application nobody let in kept?") and a manager
	 * who reads a held row can still decide it, which starts its clock again. This form keeps
	 * no attachments, so there is no file to carry with it, and a row with no history of its
	 * own falls back to its arrival time (`decided_at()`), which is exactly the case a held
	 * row that was never reopened is in.
	 *
	 * @return int How many were deleted.
	 */
	public static function purge_applications() {
		$retention = array(
			WPCPM_Institution_Application::STATE_SPAM     => 'application_spam_days',
			WPCPM_Institution_Application::STATE_REJECTED => 'application_rejected_days',
			WPCPM_Institution_Application::STATE_HELD     => 'application_rejected_days',
			WPCPM_Institution_Application::STATE_APPROVED => 'application_approved_days',
		);

		$purged = 0;

		foreach ( $retention as $state => $setting ) {
			$days = (int) WPCPM_Settings::get_value( $setting, 0 );

			if ( $days < 1 ) {
				continue;
			}

			$cutoff = time() - ( $days * DAY_IN_SECONDS );

			foreach ( WPCPM_Institution_Application::applications( array( $state ) ) as $post ) {
				if ( ! $post instanceof WP_Post || self::decided_at( $post ) > $cutoff ) {
					continue;
				}

				$reference = self::application_reference( $post );
				$post_id   = (int) $post->ID;

				if ( ! wp_delete_post( $post_id, true ) ) {
					continue;
				}

				self::log_purge( $post_id, $reference, $state, $days, 0 );
				++$purged;
			}
		}

		return $purged;
	}

	/**
	 * When an application was last decided.
	 *
	 * The newest row of its own history, because that is when the state it is being kept
	 * under began; a language added from it is none of that. An application with no history at all
	 * falls back to when it arrived, which is the only other date it has.
	 *
	 * @param WP_Post $post The application.
	 * @return int Unix time, UTC.
	 */
	public static function decided_at( WP_Post $post ) {
		$latest = 0;

		foreach ( (array) get_post_meta( (int) $post->ID, WPCPM_Institution_Application::META_EVENT, false ) as $event ) {
			if ( is_array( $event ) && isset( $event['at'] ) && (int) $event['at'] > $latest && ( ! isset( $event['event'] ) || self::EVENT_LANGUAGE !== $event['event'] ) ) {
				$latest = (int) $event['at'];
			}
		}

		return $latest > 0 ? $latest : (int) get_post_time( 'U', true, $post );
	}

	/**
	 * Record that an application was deleted.
	 *
	 * The reference, the state it was in, the rule that removed it and who pressed it: enough
	 * to answer "what happened to APP-2026-0007" months later, and nothing that would make
	 * this option a copy of the thing the retention rule deleted. No address, and not a word
	 * of what anybody wrote.
	 *
	 * @param int    $post_id   The application that was deleted.
	 * @param string $reference Its reference.
	 * @param string $state     The state it was in.
	 * @param int    $days      The retention setting that removed it, or 0 for a manager.
	 * @param int    $actor     Who pressed it, 0 for the cron.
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

		if ( count( $log ) > self::APP_LOG_MAX ) {
			$log = array_slice( $log, -self::APP_LOG_MAX );
		}

		update_option( self::OPT_APP_LOG, $log, false );
	}

	/**
	 * Every purge this site has recorded, oldest first.
	 *
	 * @return array[]
	 */
	public static function application_log() {
		$log = get_option( self::OPT_APP_LOG, array() );

		return is_array( $log ) ? array_values( $log ) : array();
	}

	/**
	 * Every outcome the queue's handlers can flash, in the words the reader gets.
	 *
	 * Kept beside the handlers that flash them, the way `WPCPM_Institution_Panel::messages()`
	 * keeps the agreement route's. Every refusal opens by saying that nothing happened, since
	 * the reader has just pressed a button and cannot see the server.
	 *
	 * Public since 1.92.0 for the Administrator Dashboard, which draws the same queue.
	 *
	 * @return array<string, array>
	 */
	public static function queue_messages() {
		// Once the site keeps the record (release 2) the record is the site's; an approval still creates Airtable's first, so
		// a refused write is said alike in both modes (1.123.102).
		$on_site = WPCPM_Institutions_Index::on_site();

		// A resumed approval that can no longer join its school is undone; when its earlier press made an account, one
		// more sentence says what is left of it.
		$undone_member = __( 'This approval was started earlier and cannot be finished: the school now has members on the site, so an application cannot join it. The application is open again. Ask the applicant a question or reject it; a member of the school, or an Administrator, can invite this person.', 'wpcredits-program-manager' );
		$undone_name   = __( 'This approval was started earlier and cannot be finished: a school of this name is already a partner on the site, and this address is not its contact email. The application is open again. Ask the applicant a question or reject it; a member of the school, or an Administrator, can invite this person.', 'wpcredits-program-manager' );
		$undone_acct   = __( 'An account was made for the applicant earlier and belongs to no school; remove it on the Users screen if it is not needed.', 'wpcredits-program-manager' );

		$undone = array(
			'app-undone-member'            => array( 'error', $undone_member ),
			'app-undone-member-account'    => array( 'error', $undone_member . ' ' . $undone_acct ),
			'app-undone-name-only'         => array( 'error', $undone_name ),
			'app-undone-name-only-account' => array( 'error', $undone_name . ' ' . $undone_acct ),
		);

		return $undone + array(
			'app-approved'         => array(
				'success',
				$on_site
					? __( 'The application is approved. The institution\'s record and its account are created, and the invitation is queued.', 'wpcredits-program-manager' )
					: __( 'The application is approved. The Airtable record, the pipeline row and the account are created, and the invitation is queued.', 'wpcredits-program-manager' ),
			),
			'app-adopted'          => array(
				'success',
				$on_site
					? __( 'The application is approved. The site already held a record for this institution, so it was adopted rather than created; the account is made and the invitation is queued.', 'wpcredits-program-manager' )
					: __( 'The application is approved. Airtable already held a record for this institution, so it was adopted rather than created; the account is made and the invitation is queued.', 'wpcredits-program-manager' ),
			),
			'app-unknown'          => array( 'error', __( 'Nothing happened. That application no longer exists.', 'wpcredits-program-manager' ) ),
			'app-state'            => array( 'error', __( 'Nothing happened. That application is not in a state this decision applies to; somebody may have decided it first. Reload the screen to see where it is.', 'wpcredits-program-manager' ) ),
			'app-unverified'       => array( 'error', __( 'Nothing was created. The address on that application has not been confirmed, and approving mails a password-set link: it must never go to an address nobody has claimed. Confirming it is the applicant\'s own act and no Administrator can take it for them; open the application, where the line under the heading says what that means for the state this one is in.', 'wpcredits-program-manager' ) ),
			'app-email'            => array( 'error', __( 'Nothing was created. An account on this site already holds that address. Find out whose it is first: an account found by address with no institution stamp is a conflict, not a match.', 'wpcredits-program-manager' ) ),
			// In site mode the countries map is never read again, so nothing on the site changes it.
			'app-country'          => array(
				'error',
				$on_site
					? __( 'Nothing was created. The country on the application is not in the site\'s list of countries.', 'wpcredits-program-manager' )
					: __( 'Nothing was created. The country on the application no longer resolves in the Countries table. Run a sync and try again.', 'wpcredits-program-manager' ),
			),
			// Once the site keeps the record the run this sentence names is the Institutions check (`check_messages()`).
			'app-busy'             => array(
				'error',
				$on_site
					? __( 'Nothing happened. This application was already being approved, from the Institutions check or from somebody else pressing the same button. Give it a minute and look at the row again.', 'wpcredits-program-manager' )
					: __( 'Nothing happened. This application was already being approved, from a sync or from somebody else pressing the same button. Give it a minute and look at the row again.', 'wpcredits-program-manager' ),
			),
			'app-incomplete'       => array( 'error', __( 'Nothing was created. This application does not carry the name, the address or the answers a record is made from. Ask the applicant for what is missing, or reject it.', 'wpcredits-program-manager' ) ),
			'app-failed'           => array(
				'error',
				$on_site
					? __( 'The approval is not finished, because this site did not save a change. What was done is kept. Press Approve again in a few minutes to finish it. If it keeps failing, tell the person who maintains the site.', 'wpcredits-program-manager' )
					: __( 'Nothing was finished. Airtable or this site refused a write; whatever half landed is stamped, and pressing Approve again completes the rest.', 'wpcredits-program-manager' ),
			),
			'app-member-elsewhere' => array( 'error', __( 'Nothing was finished. The account for that address already acts for a different institution, so pressing Approve again cannot help: decide who that account belongs to first, and remove it from the other institution if this application is the right one.', 'wpcredits-program-manager' ) ),
			'app-member-taken'     => array( 'error', __( 'Nothing was finished. The account for that address is not one this can adopt, so pressing Approve again cannot help: a person has to decide what that account is for before this institution can have one.', 'wpcredits-program-manager' ) ),
			'app-has-member'       => array( 'error', __( 'This school already has members on the site, so an application cannot join it. Nothing was done. Ask the applicant a question or reject the application; a member of the school, or an Administrator, can invite this person.', 'wpcredits-program-manager' ) ),
			'app-name-only'        => array( 'error', __( 'A school of this name is already a partner on the site, and this address is not its contact email. Nothing was done. Ask the applicant a question or reject the application; a member of the school, or an Administrator, can invite this person.', 'wpcredits-program-manager' ) ),
			'app-question'         => array(
				'error',
				sprintf(
					/* translators: %s: the shortest question allowed, in characters. */
					__( 'Nothing was sent. The question has to be at least %s characters: it is the whole of what the applicant is told.', 'wpcredits-program-manager' ),
					number_format_i18n( self::MIN_NOTE )
				),
			),
			'app-question-loss'    => array( 'error', WPCPM_Typed_Text::loss_message( self::question_label(), 'send' ) ),
			'app-question-long'    => array(
				'error',
				sprintf(
					/* translators: 1: the name of the box, such as Ask the applicant something, 2: the longest question allowed, in characters. */
					__( 'Nothing was sent. What you typed in "%1$s" is longer than %2$s characters: shorten it and send it again.', 'wpcredits-program-manager' ),
					self::question_label(),
					number_format_i18n( self::MAX_NOTE )
				),
			),
			'app-reason-loss'      => array( 'error', WPCPM_Typed_Text::loss_message( self::reason_label(), 'reject' ) ),
			'app-reason-long'      => array(
				'error',
				sprintf(
					/* translators: 1: the name of the box, such as Why, for the next Administrator who reads this, 2: the longest reason allowed, in characters. */
					__( 'Nothing was rejected. What you typed in "%1$s" is longer than %2$s characters: shorten it and reject the application again.', 'wpcredits-program-manager' ),
					self::reason_label(),
					number_format_i18n( self::MAX_NOTE )
				),
			),
			'app-no-email'         => array( 'error', __( 'Nothing was sent. This application carries no usable address, so there is nobody to ask.', 'wpcredits-program-manager' ) ),
			'app-not-sent'         => array( 'error', __( 'Nothing was sent and nothing moved. This site could not hand the question to its mail server, so the application is exactly where it was and the question is still yours to ask. Try again. If it keeps failing, the Email log, under Emails on the Administrator Dashboard, says why.', 'wpcredits-program-manager' ) ),
			'app-info'             => array( 'success', __( 'The question is on its way, with your address to reply to. The application waits in the queue for their answer.', 'wpcredits-program-manager' ) ),
			'app-rejected'         => array( 'success', __( 'The application is rejected and the applicant has a neutral acknowledgement with no reason in it. Your reason is on the application\'s own history, where the next Administrator can read it.', 'wpcredits-program-manager' ) ),
			'app-rejected-unsent'  => array( 'warning', __( 'The application is rejected. No acknowledgement could be sent: the application has no usable address, or the mail host refused the message.', 'wpcredits-program-manager' ) ),
			'app-spam'             => array( 'info', __( 'The application is marked as spam. Nothing was sent: the address is forged or is somebody else\'s, and either way a reply is wrong.', 'wpcredits-program-manager' ) ),
			'app-half-done'        => array(
				'error',
				$on_site
					? __( 'Nothing happened. Approving this application stopped partway: a record for the institution, and maybe its account, already exist. Press Approve again to finish.', 'wpcredits-program-manager' )
					: __( 'Nothing happened. Approving this application stopped partway: the institution\'s Airtable record, and maybe its account, already exist. Press Approve again to finish.', 'wpcredits-program-manager' ),
			),
			'app-half-done-undo'   => array( 'error', __( 'Nothing happened. This approval was started earlier and cannot be finished. Press Undo the approval first.', 'wpcredits-program-manager' ) ),
			'app-reopened'         => array( 'info', __( 'The application is open again and back in the queue.', 'wpcredits-program-manager' ) ),
			'app-reopened-sent'    => array( 'info', __( 'The application is open again and back in the queue. It was never acknowledged, so the applicant was sent the acknowledgement now, with the link that confirms the address.', 'wpcredits-program-manager' ) ),
			'app-link-sent'        => array( 'success', __( 'The confirmation link was sent again.', 'wpcredits-program-manager' ) ),
			'app-language-added'   => array( 'success', WPCPM_Spoken_Languages::said( 'added' ) ),
			'app-language-listed'  => array( 'warning', WPCPM_Spoken_Languages::said( 'listed' ) ),
			'app-language-refused' => array( 'error', WPCPM_Spoken_Languages::said( 'refused' ) ),
			'app-language-failed'  => array( 'error', WPCPM_Spoken_Languages::said( 'failed' ) ),
			'app-language-unknown' => array( 'error', WPCPM_Spoken_Languages::said( 'unknown' ) ),
			'app-link-confirmed'   => array( 'info', __( 'Nothing was sent. The applicant has already confirmed the address, so the application can be approved.', 'wpcredits-program-manager' ) ),
			'app-link-no-email'    => array( 'error', __( 'Nothing was sent. This application carries no usable address, so there is nowhere to send the link.', 'wpcredits-program-manager' ) ),
			'app-resend-ceiling'   => array(
				'error',
				sprintf(
					/* translators: %d: how many times a day Administrators, between them, can send the confirmation link again. */
					__( 'Nothing was sent and nothing moved. Administrators can send the confirmation link again %d times a day between them, and today\'s are used. Try again tomorrow.', 'wpcredits-program-manager' ),
					WPCPM_Institution_Application::RESEND_PER_DAY
				),
			),
			'app-ack-not-sent'     => array( 'error', __( 'Nothing was sent and nothing moved. This site could not hand the acknowledgement to its mail server, so the application is exactly where it was. Try again. If it keeps failing, the Email log, under Emails on the Administrator Dashboard, says why.', 'wpcredits-program-manager' ) ),
			'app-purged'           => array( 'success', __( 'The application is deleted. The log keeps its reference and the date, and nothing else.', 'wpcredits-program-manager' ) ),
		);
	}

	/*
	 * The screen
	 * --------------------------------------------------------------------
	 */

	/**
	 * The tabs as the bar prints them: TABS, each label translated.
	 *
	 * Each is written out here, because the translation tools collect a string only where it is
	 * written as one; a tab this does not name keeps the English of TABS. The screen's own, in place
	 * of the one the accounts screen every audience shares writes out (`WPCPM_Accounts_Screen`), which
	 * knows two tabs and calls the second Sync.
	 *
	 * The tab shown is the shared screen's reading (`tab()`): the one the address names, or the first
	 * of TABS, the queue, so the menu, which opens the screen at its own address, and every link that
	 * names no tab, the managers' mail among them, open the queue.
	 *
	 * @return array<string, string> Slug => label.
	 */
	private static function tab_labels() {
		$translated = array(
			'queue'      => __( 'Waiting for review', 'wpcredits-program-manager' ),
			'pipeline'   => __( 'Pipeline', 'wpcredits-program-manager' ),
			'accounts'   => __( 'Accounts', 'wpcredits-program-manager' ),
			'reports'    => __( 'Semester reports', 'wpcredits-program-manager' ),
			'agreements' => __( 'Agreements', 'wpcredits-program-manager' ),
			// Once the site keeps the record the run on this tab syncs with nothing (`check_messages()`).
			'sync'       => WPCPM_Institutions_Index::on_site() ? __( 'Checks and storage', 'wpcredits-program-manager' ) : __( 'Sync and storage', 'wpcredits-program-manager' ),
		);

		return array_merge( self::TABS, array_intersect_key( $translated, self::TABS ) );
	}

	/**
	 * Render the Institutions screen: the outcome of the last press, the warning while Airtable is
	 * not connected, the tab bar, then the tab shown.
	 *
	 * Six tabs by job, in TABS: Waiting for review holds the queue, or one application opened from
	 * it in the list's place; Pipeline the pipeline card and the consent report; Accounts the
	 * accounts locked for the day, the invitations card and the institution accounts list, or one
	 * institution's Manage members view in their place; Semester reports the reports; Agreements
	 * the agreements to record on file, the discrepancies and the template; and Sync and storage
	 * the last sync's error, the sync, the reconciliation and the storage probe. The screen's own,
	 * in place of the two-tab one the accounts screen every audience shares draws
	 * (`WPCPM_Accounts_Screen`).
	 *
	 * The outcome notice is the whole screen's: one map of every outcome a press here can flash,
	 * printed above the bar on whichever tab is shown, as the warning while Airtable is not
	 * connected is. A press comes back to the tab it was made on, so its sentence prints there. One
	 * whose way back names no tab lands on the screen's own address, which is the queue, and prints
	 * there: the decisions drawn on an opened application, and a decision on an application or a
	 * request from an institution posted without the Administrator Dashboard's return. A question or
	 * a Reject reason refused for its own words lands on the application it was typed for, opened in
	 * the queue's place, where its box gets back what was typed and the sentence prints above it.
	 * Each tab reads only what it draws: the membership counts, a query per institution, are asked
	 * by the two tabs that print them, and the provisioning reasons by the Accounts tab alone.
	 */
	public function render_admin_page() {
		$tab = self::tab();

		// The tab names itself to the switch of the shared parts while it draws (design 3.5): every tab is off until
		// a release turns it on, and that release puts the switch's class on the wrap.
		WPCPM_UI::enter( $this->page_slug() . '/' . $tab );

		try {
			echo '<div class="wrap wpcpm-wrap">';
			echo '<h1>' . esc_html( $this->label() ) . '</h1>';
			echo '<p class="wpcpm-lede">' . esc_html( $this->description() ) . '</p>';

			$this->render_status_notice( $this->outcome_messages( $tab ) );
			$this->render_not_connected();
			WPCPM_Institutions_Sync::render_behind_notice();

			WPCPM_Screen_Tabs::render( $this->page_slug(), self::tab_labels(), $tab );

			switch ( $tab ) {
				case 'pipeline':
					$this->render_tab_pipeline();
					break;
				case 'accounts':
					$this->render_tab_accounts();
					break;
				case 'reports':
					$this->render_tab_reports();
					break;
				case 'agreements':
					$this->render_tab_agreements();
					break;
				case 'sync':
					$this->render_tab_sync();
					break;
				default:
					$this->render_tab_queue();
			}

			echo '</div>';
		} finally {
			WPCPM_UI::leave();
		}
	}

	/**
	 * Every outcome a press on this screen can flash on its channel, in the words the reader gets:
	 * one map, printed on whichever tab the press comes back to.
	 *
	 * The invitations' outcomes are worded once for every audience's accounts screen
	 * (`accounts_messages()`), and they come back to the Accounts tab. Among them is `error`, which a
	 * failed start of the sync and a failed decision on the queue leave too: it is worded by the tab
	 * it comes back to. The sync's words, which point to the last sync's error printed below them, on
	 * the Sync and storage tab, the one that prints it; the invitation's on Accounts; and on the other
	 * four, which print no error below, a sentence that sends the reader to the screen again.
	 *
	 * @param string $tab The tab shown.
	 * @return array<string, array> Status => notice type and sentence.
	 */
	private function outcome_messages( $tab ) {
		// This screen's own outcomes; the three every sync screen shares come from the module.
		$messages = array(
			'probed'            => array( 'success', __( 'The probe ran. The storage card says what the host did.', 'wpcredits-program-manager' ) ),
			'probe-failed'      => array( 'error', __( 'The probe could not be completed. The storage card says why.', 'wpcredits-program-manager' ) ),
			'provisioned'       => array( 'success', __( 'The accounts were created, each with an invitation queued. The No account view says what is left.', 'wpcredits-program-manager' ) ),
			'provision-refused' => array( 'error', __( 'That institution cannot be given an account yet. The No account view says why.', 'wpcredits-program-manager' ) ),
			'provision-already' => array( 'info', __( 'That institution already has an account.', 'wpcredits-program-manager' ) ),
			'provision-failed'  => array( 'error', __( 'Not every account could be created. The No account view names what is left.', 'wpcredits-program-manager' ) ),
			'provision-none'    => array( 'info', __( 'There was nothing to create.', 'wpcredits-program-manager' ) ),
		);

		// The agreement routes' outcomes, named once in the class that draws their forms: the upload
		// and the withdrawal made from an institution's Manage members view land on this screen, and
		// an on-file press with no referer lands on its own address. Without this the outcome is
		// taken from the channel and dropped.
		if ( class_exists( 'WPCPM_Institution_Panel' ) && method_exists( 'WPCPM_Institution_Panel', 'messages' ) ) {
			$messages = array_merge( $messages, (array) WPCPM_Institution_Panel::messages() );
		}

		// The one upload made on this screen is a manager's, on the institution's behalf from its
		// Manage members view, and the panel's sentence is the institution's own ("a program manager
		// reviews it"), so this screen words it for the person who pressed.
		$messages['agreement-uploaded'] = array( 'success', __( 'The signed agreement is uploaded. It waits on the Waiting for review tab, and everybody at the institution has been emailed that it arrived.', 'wpcredits-program-manager' ) );

		// So is the one withdrawal, from the same view: the panel's sentence asks the institution to
		// upload another whenever it is ready, and here a manager uploads the copy the institution sends.
		$messages['agreement-withdrawn'] = array( 'success', __( 'The signed agreement is withdrawn and its file is deleted. Upload another from this view when the institution sends one.', 'wpcredits-program-manager' ) );

		// The queue's own outcomes, kept beside the handlers that flash them for the reason
		// the panel keeps the agreement route's: one list, in the words the reader gets.
		$messages = array_merge( $messages, self::queue_messages() );

		// The outcomes of a request from an institution, named in its class the same way: a decision
		// on a request posted without the Administrator Dashboard's return field comes back to this
		// screen's own address, and an outcome the map does not know is taken from the channel and
		// dropped.
		$messages = array_merge( $messages, WPCPM_Institution_Request::messages() );

		$invitations = $this->accounts_messages();

		if ( self::TAB_ACCOUNTS !== $tab ) {
			unset( $invitations['error'] );
		}

		// The sync's sentence for `error` points to the last sync's error, which the Sync and storage
		// tab alone prints below it, and Accounts words it for the invitation; the other four tabs
		// print no error below, so theirs points nowhere.
		if ( self::TAB_ACCOUNTS !== $tab && self::TAB_SYNC !== $tab ) {
			$messages['error'] = self::failed_message();
		}

		// The sync's report counts the accounts it made and none it refreshed (1.123.58).
		/* translators: %s: how many accounts the sync created. */
		$messages['finished'] = array( 'success', __( 'Sync finished. Accounts created: %s.', 'wpcredits-program-manager' ) );

		return array_merge( $messages, self::check_messages(), $invitations );
	}

	/**
	 * The outcomes of a run in the words they have once the site keeps the institutions' record; none while Airtable
	 * keeps it.
	 *
	 * The run reads the site's own list then and syncs with nothing, so it is the Institutions check, and every sentence
	 * a person reads about it says check where the shared words (`WPCPM_Sync_Module::sync_messages()`) say sync. Public
	 * since the Administrator Dashboard reads this screen's channel too, and words an outcome it finds there.
	 *
	 * @return array<string, array{0: string, 1: string}> Status => notice type and sentence.
	 */
	public static function check_messages() {
		if ( ! WPCPM_Institutions_Index::on_site() ) {
			return array();
		}

		return array(
			'started'      => array( 'success', __( 'The check has started. It goes on by itself for a few minutes. Reload the page to see how far it is.', 'wpcredits-program-manager' ) ),
			'running'      => array( 'info', __( 'The check is running already. Reload the page to see how far it is.', 'wpcredits-program-manager' ) ),
			/* translators: %s: how many accounts the check created. */
			'finished'     => array( 'success', __( 'Check finished. Accounts created: %s.', 'wpcredits-program-manager' ) ),
			'cancelled'    => array( 'info', __( 'The check was stopped.', 'wpcredits-program-manager' ) ),
			'probed'       => array( 'success', __( 'The storage test ran. Its row says what it found.', 'wpcredits-program-manager' ) ),
			'probe-failed' => array( 'error', __( 'The storage test could not finish. Its row says why.', 'wpcredits-program-manager' ) ),
		);
	}

	/**
	 * The Waiting for review tab: the queue, or one application opened from it.
	 */
	private function render_tab_queue() {
		$this->render_queue();
	}

	/**
	 * The Pipeline tab: every institution record by stage, with the agreement-gap filter, the
	 * institutions nobody can act for, the routing gaps and the field that finds a record, then the
	 * consent report.
	 *
	 * The membership counts are a user query per institution, so they are asked here and on Sync
	 * and storage, the two tabs that print one of them, and on no other. Here they are asked of the
	 * institutions the tab counts (`counted_rows()`), as every count on it is; Sync and storage's
	 * count is over every record that is not a test institution's.
	 */
	private function render_tab_pipeline() {
		$index = WPCPM_Institutions_Index::read();
		$gaps  = self::membership_gaps( self::counted_rows( isset( $index['rows'] ) && is_array( $index['rows'] ) ? $index['rows'] : array() ) );

		$this->render_pipeline( $index, WPCPM_Request::key( 'wpcpm_filter' ), $gaps );
		$this->render_consent( $index );
	}

	/**
	 * The Accounts tab: the institution accounts locked out of roster changes for the rest of the
	 * day, the invitations card, then the institution accounts list, whose No account view is the
	 * one place that asks why each Confirmed institution has no account, and creates the missing
	 * ones; or, when the address names an institution, its Manage members view in their place
	 * (`render_members()`).
	 *
	 * The screen's own, in place of the shared screen's: the notices of the presses made on the tab
	 * and the warning while Airtable is not connected are this screen's frame's, printed above the
	 * bar on every tab (`render_admin_page()`), so the tab prints neither again. The locked accounts
	 * are the list's own reading of them, which its Status cells read too, so one draw of the tab
	 * asks the ceiling once (`WPCPM_Institutions_Table::locked_accounts()`) and the notice goes with
	 * the list, not above one institution's members; the list is the one the screen's load hook
	 * built, or one built and read now (`table()`).
	 */
	private function render_tab_accounts() {
		$record = self::members_record();

		if ( '' !== $record ) {
			$this->render_members( $record );

			return;
		}

		$this->render_locked_accounts( $this->table()->locked_accounts() );
		$this->render_invitations();
		$this->render_accounts_list();
	}

	/**
	 * One institution's Manage members view, the Accounts tab with the institution in its address,
	 * drawn in place of the accounts locked today, the invitations card and the list: the
	 * institution's name, the way back to the list as it stood, its members, its former members and
	 * the form that adds an account (`WPCPM_Institution_People::render_manager()`), then the form a
	 * signed agreement that reached the program by email is uploaded with
	 * (`WPCPM_Institution_Panel::render_manager_upload()`).
	 *
	 * Reached from Manage members on a row of the list, and where every press made on it comes back
	 * to (`WPCPM_Institution_People::manager_url()`); the upload comes back by its referer, which is
	 * this address. The record is the address's, so it is looked up in the pipeline index, with its
	 * case, before anything is drawn for it, and a value the index does not hold, well formed or
	 * not, names no record and is never printed: the view says so and, with the setting
	 * `institutions_on_site` off, names the remedy, the institutions sync, on its tab (in site mode no
	 * sync can bring one, 1.123.102). A press can still land on such a view, when a sync dropped the
	 * record after the view was drawn, so its outcome is printed there on its own
	 * (`WPCPM_Institution_People::render_outcome()`) rather than left for a later block. The two
	 * blocks decide for themselves who sees them, by the capability and then the policy, so a viewer
	 * who may not manage the program is drawn the name and the way back and nothing else.
	 *
	 * The members' addresses are printed here, as the Institution Dashboard's People card prints
	 * them: a manager adds and removes accounts by address. The list and the Pipeline print none.
	 *
	 * @param string $record The record ID the address names, as given.
	 */
	private function render_members( $record ) {
		echo '<div class="wpcpm-card">';

		// `has()` asks whether the value is a record ID before it looks, so a value that is none costs
		// no lookup and is answered as one the index lacks.
		if ( ! WPCPM_Institutions_Index::has( $record ) ) {
			WPCPM_Institution_People::render_outcome( $record );

			// Once the site keeps the record no sync can bring one, so the sentence stands alone (1.123.102).
			if ( WPCPM_Institutions_Index::on_site() ) {
				echo '<p>' . esc_html__( 'No institution record has that ID.', 'wpcredits-program-manager' ) . '</p>';
				$this->render_back_to_accounts();
				echo '</div>';

				return;
			}

			printf(
				'<p>%1$s %2$s</p>',
				esc_html__( 'No institution record has that ID.', 'wpcredits-program-manager' ),
				sprintf(
					/* translators: 1: opening link tag to the Sync and storage tab, 2: closing link tag. */
					esc_html__( 'If it should be here, run the institutions sync on the %1$sSync and storage tab%2$s.', 'wpcredits-program-manager' ),
					'<a href="' . esc_url( $this->tab_url( self::TAB_SYNC ) ) . '">',
					'</a>'
				)
			);
			$this->render_back_to_accounts();
			echo '</div>';

			return;
		}

		printf(
			'<h2>%1$s%2$s</h2>',
			esc_html( self::institution_name( $record ) ),
			WPCPM_Test_Institutions::mark( $record ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mark() escapes its classes, title and word.
		);
		$this->render_back_to_accounts();

		WPCPM_Institution_People::render_manager( $record );
		WPCPM_Institution_Panel::render_manager_upload( $record );

		echo '</div>';
	}

	/**
	 * The way back from the Manage members view to the list as it stood when Manage members was
	 * followed: the link carried the list's view, search, sort and page (`list_state()`), so they
	 * are this request's, which `list_url()` reads. Until a press on the view: a Remove, a Re-add
	 * or an Add account lands on the view's own address (`WPCPM_Institution_People::manager_url()`),
	 * which carries no list, and from then on the way back is the Accounts tab's first page. The
	 * upload comes back by its referer, list and all.
	 */
	private function render_back_to_accounts() {
		printf(
			'<p><a href="%1$s">%2$s</a></p>',
			esc_url( $this->list_url() ),
			esc_html__( 'Back to the accounts', 'wpcredits-program-manager' )
		);
	}

	/**
	 * The invitations card, on the Accounts tab: every institution account never invited.
	 *
	 * Its button posts the tab, so the press comes back to it. Its Stop and Dismiss are the mail
	 * layer's own forms, which name no tab: they come back to the address they were pressed on, this
	 * tab, and Stop's outcome waits on the flash channel this screen reads, which the card names in
	 * its form, so "Sending stopped." prints here. Its button counts accounts, not people, in words
	 * of its own. An account that also mentors and whose invitation an activation held (1.122.33) is
	 * left out of the button, and the card says how many, since only the account's own row sends it.
	 *
	 * Where no account holds the Institution role the card says so, and does not say every account has
	 * been invited, which is untrue of a site with none. The accounts are counted from everybody
	 * holding the role (`everyone()`), invited or not, and only when nobody is left to invite and
	 * nobody is held back, so the card pays for that read only then.
	 */
	private function render_invitations() {
		$pending = self::never_invited();
		$held    = self::held_back();
		$nobody  = empty( $pending ) && empty( $held ) && array() === self::everyone();

		WPCPM_Mail::render_invite_card(
			array(
				'action'  => self::ACTION_BULK,
				'pending' => $pending,
				'held'    => count( $held ),
				'none'    => $nobody ? __( 'No institution has an account on the site yet.', 'wpcredits-program-manager' ) : '',
				'noun'    => __( 'institution accounts', 'wpcredits-program-manager' ),
				/* translators: %s: how many accounts. */
				'button'  => _n_noop( 'Invite %s institution account that has never been invited', 'Invite %s institution accounts that have never been invited', 'wpcredits-program-manager' ),
				'hidden'  => array( self::TAB_FIELD => self::TAB_ACCOUNTS ),
				'flash'   => $this->flash_key(),
			)
		);
	}

	/**
	 * The Semester reports tab: every report, the cohorts due for drafting and the report log.
	 */
	private function render_tab_reports() {
		$this->render_semester_reports();
	}

	/**
	 * The Agreements tab: the Confirmed institutions with no agreement recorded, each linked to where
	 * its one agreement is recorded, then the agreements in force, each with a folded form to revoke
	 * it, then the revoked agreements, each with a Reinstate button, then the agreements the
	 * site and Airtable disagree about, then the template and the versions signed against it.
	 * Recording an agreement has no press here since 1.123.26, when the form that recorded every
	 * Confirmed institution at once was retired; the presses the tab offers are the revoke (since
	 * 1.123.29) and Reinstate.
	 */
	private function render_tab_agreements() {
		$index = WPCPM_Institutions_Index::read();

		$this->render_agreements_on_file( $index );
		$this->render_agreements_in_force( $index );
		$this->render_agreements_revoked( $index );
		$this->render_discrepancies( $index );
		$this->render_template( $index );
	}

	/**
	 * The Sync and storage tab: the last sync's error, the Airtable sync, the reconciliation the
	 * students sync leaves, and the storage probe.
	 *
	 * The error is said on the tab that runs the sync, above the card that runs it, as the other
	 * audiences' Sync tabs say theirs: it is that card's to explain, and its button is the way out
	 * of it. The membership counts are asked here for the contacts who are not members, the one of
	 * them the reconciliation card prints.
	 *
	 * Once the site keeps the students' record the two tables the reconciliation compares are read by nothing, so that card
	 * is not drawn. What it held that is still true has a card of its own, each drawn only when there is something in it:
	 * the students with no institution, with their Link controls, and the contacts who are not members.
	 */
	private function render_tab_sync() {
		$progress = WPCPM_Institutions_Sync::progress();
		$index    = WPCPM_Institutions_Index::read();
		$gaps     = self::membership_gaps( WPCPM_Test_Institutions::real_keys( isset( $index['rows'] ) && is_array( $index['rows'] ) ? $index['rows'] : array() ) );

		if ( ! empty( $progress['error'] ) ) {
			printf(
				'<div class="notice notice-error"><p><strong>%1$s</strong> %2$s</p></div>',
				WPCPM_Institutions_Index::on_site() ? esc_html__( 'Last check error:', 'wpcredits-program-manager' ) : esc_html__( 'Last sync error:', 'wpcredits-program-manager' ),
				esc_html( (string) $progress['error'] )
			);
		}

		$this->render_sync_panel( $progress, (int) WPCPM_Institutions_Sync::last_read() );

		if ( self::on_site() ) {
			$this->render_unplaced( WPCPM_Roster_Index::unlinked() );
			$this->render_contact_gap( isset( $gaps['contact_not_member'] ) ? (int) $gaps['contact_not_member'] : 0 );
		} else {
			$this->render_reconciliation( WPCPM_Roster_Index::counts(), $index, $gaps );
		}

		$this->render_storage();
	}

	/**
	 * The institution accounts whose roster write path is locked for the rest of today.
	 *
	 * The fence meters refused claims per acting account and locks the account when the
	 * day's ceiling fills (design spec 5.3). The lock is recorded once in that institution's
	 * log; this is where a manager sees every locked account at a glance, read from the same
	 * ceiling buckets that enforce it (`WPCPM_Institution_Roster::locked_today()`), so the notice
	 * and the lock cannot disagree.
	 *
	 * @param WP_User[] $locked The accounts locked today, as the accounts list read them for its
	 *                          Status cells (`WPCPM_Institutions_Table::locked_accounts()`).
	 */
	private function render_locked_accounts( array $locked ) {
		if ( empty( $locked ) ) {
			return;
		}

		// Every locked account is named, the test ones labeled; the number counts the real ones only.
		$real  = WPCPM_Test_Institutions::count_real_accounts( $locked );
		$tests = array_fill_keys( WPCPM_Test_Institutions::test_ids(), true );
		$names = array();

		foreach ( $locked as $user ) {
			$name = sprintf( '%1$s (%2$s)', $user->display_name, $user->user_login );

			if ( isset( $tests[ WPCPM_Institution_Members::institution_of( (int) $user->ID ) ] ) ) {
				$name = WPCPM_Test_Institutions::labeled( $name );
			}

			$names[] = $name;
		}

		printf(
			'<div class="notice notice-warning"><p><strong>%1$s</strong> %2$s</p></div>',
			esc_html(
				sprintf(
					/* translators: %d: how many accounts. */
					_n( '%d institution account is locked out of roster changes for the rest of today.', '%d institution accounts are locked out of roster changes for the rest of today.', $real, 'wpcredits-program-manager' ),
					$real
				)
			),
			esc_html(
				sprintf(
					/* translators: %s: the accounts, as display name (username), comma-separated. */
					__( 'Each was refused more claims than the daily ceiling allows: %s. The institution\'s log has the row, and the lock lifts by itself tomorrow.', 'wpcredits-program-manager' ),
					implode( ', ', $names )
				)
			)
		);
	}

	/**
	 * Sync controls and live progress.
	 *
	 * @param array $progress Progress payload from `WPCPM_Institutions_Sync::progress()`.
	 * @param int   $last     Timestamp of the last completed run.
	 */
	private function render_sync_panel( array $progress, $last ) {
		// Once the site keeps the record a run reads the site's own list (1.123.102). It syncs with nothing then, so
		// the card is the Institutions check and each word below says check.
		$check = WPCPM_Institutions_Index::on_site();

		echo '<div class="wpcpm-card">';
		if ( $check ) {
			echo '<h2>' . esc_html__( 'Institutions check', 'wpcredits-program-manager' ) . '</h2>';

			echo '<p class="description">' . esc_html__( 'Reads the site\'s list of institutions and rebuilds each institution\'s agreement state and its access from it.', 'wpcredits-program-manager' ) . '</p>';
		} else {
			echo '<h2>' . esc_html__( 'Airtable sync', 'wpcredits-program-manager' ) . '</h2>';

			echo '<p class="description">' . esc_html__( 'Reads the Countries table, then each institution\'s name, stage, country, city, website and contact, and its eight agreement columns, and rebuilds the institution list and each institution\'s agreement state. The long written answers in the base are never read.', 'wpcredits-program-manager' ) . '</p>';
		}

		if ( ! empty( $progress['running'] ) ) {
			printf(
				'<div class="wpcpm-progress" data-wpcpm-progress data-action="%1$s" data-nonce="%2$s" data-poll="3" data-finished="%3$s">',
				esc_attr( self::ACTION_TICK ),
				esc_attr( wp_create_nonce( self::ACTION_TICK ) ),
				// Said by the poller as the run finishes, before it reloads the page (1.123.58).
				$check ? esc_attr__( 'The check has finished. The page will show its report.', 'wpcredits-program-manager' ) : esc_attr__( 'The sync has finished. The page will show its report.', 'wpcredits-program-manager' )
			);

			echo '<p class="wpcpm-progress__head"><span class="spinner is-active" aria-hidden="true"></span> ';
			printf( '<strong data-wpcpm-label>%s</strong>', esc_html( isset( $progress['label'] ) ? $progress['label'] : '' ) );
			printf( ' <span class="wpcpm-progress__step" data-wpcpm-step>%s</span>', esc_html( isset( $progress['step_label'] ) ? $progress['step_label'] : '' ) );
			echo '</p>';

			$percent = isset( $progress['percent'] ) ? (int) $progress['percent'] : 0;

			printf(
				'<progress class="wpcpm-bar" max="100" value="%1$d" aria-label="%2$s" data-wpcpm-bar></progress>',
				(int) $percent,
				$check ? esc_attr__( 'Check progress', 'wpcredits-program-manager' ) : esc_attr__( 'Sync progress', 'wpcredits-program-manager' )
			);

			echo '<p class="wpcpm-progress__meta">';
			printf( '<span data-wpcpm-percent>%d%%</span> - ', (int) $percent );
			printf( '<span data-wpcpm-detail>%s</span> - ', esc_html( isset( $progress['detail'] ) ? $progress['detail'] : '' ) );
			/* translators: %s: elapsed time as a clock value. */
			$elapsed_label = __( 'running for %s', 'wpcredits-program-manager' );
			printf(
				'<span data-wpcpm-elapsed data-label="%1$s">%2$s</span>',
				esc_attr( $elapsed_label ),
				esc_html( sprintf( $elapsed_label, WPCPM_Mentors::format_duration( isset( $progress['elapsed'] ) ? (int) $progress['elapsed'] : 0 ) ) )
			);
			echo '</p>';

			printf(
				'<p class="wpcpm-progress__stalled" data-wpcpm-stalled%1$s>%2$s</p>',
				! empty( $progress['stalled'] ) ? '' : ' hidden',
				esc_html__( 'No progress for over two minutes. The run may have been interrupted: cancel it and start again.', 'wpcredits-program-manager' )
			);

			echo '<noscript><meta http-equiv="refresh" content="15" /></noscript>';
			echo '</div>';

			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( self::ACTION_CANCEL );
			echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION_CANCEL ) . '" />';
			$this->tab_field( 'sync' );
			submit_button( $check ? __( 'Cancel the check', 'wpcredits-program-manager' ) : __( 'Cancel sync', 'wpcredits-program-manager' ), 'secondary', 'submit', false );
			echo '</form>';
		} else {
			if ( $last ) {
				printf(
					'<p>%s</p>',
					esc_html(
						sprintf(
							/* translators: 1: date and time, 2: human-readable time difference. */
							__( 'Last completed %1$s (%2$s ago).', 'wpcredits-program-manager' ),
							wp_date( 'Y-m-d H:i', $last ),
							human_time_diff( $last, time() )
						)
					)
				);
			} else {
				echo '<p>' . ( $check ? esc_html__( 'No check has run yet.', 'wpcredits-program-manager' ) : esc_html__( 'No sync has run yet.', 'wpcredits-program-manager' ) ) . '</p>';
			}

			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( self::ACTION_SYNC );
			echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION_SYNC ) . '" />';
			$this->tab_field( 'sync' );
			submit_button( $check ? __( 'Run the check now', 'wpcredits-program-manager' ) : __( 'Sync institutions now', 'wpcredits-program-manager' ), 'primary', 'submit', false );
			echo '</form>';
		}

		echo '</div>';
	}

	/**
	 * Everything waiting for a decision: applications, signed agreements and requests from
	 * institutions, oldest first.
	 *
	 * The Waiting for review tab's card, and that tab is the screen's first because this is the
	 * work: everything on the other tabs is the state of the program. An application opened from
	 * the list, by `ARG_APPLICATION` in the address, is a view of this tab, drawn in the list's
	 * place with the way back to the list on it.
	 *
	 * The list is read here and decided on the Administrator Dashboard, a decision's one home:
	 * every row links to the card there that decides it. While the dashboard's page is missing
	 * there is nowhere to link, so the sentence its class keeps for that prints once above the
	 * rows and no row prints a link.
	 */
	private function render_queue() {
		$open = self::application( WPCPM_Request::id( self::ARG_APPLICATION ) );

		if ( null !== $open ) {
			$this->render_application( $open );

			return;
		}

		$queue   = self::queue_rows( self::QUEUE_MAX );
		$rows    = $queue['rows'];
		$waiting = (int) $queue['waiting'];
		$remind  = max( 1, (int) WPCPM_Settings::get_value( 'application_remind_days', 7 ) );
		$days    = max( 1, (int) WPCPM_Settings::get_value( 'agreement_review_days', 3 ) );

		echo '<div class="wpcpm-card">';
		printf(
			'<h2 id="wpcpm-queue">%1$s <span class="wpcpm-count">%2$s</span></h2>',
			esc_html__( 'Waiting for review', 'wpcredits-program-manager' ),
			esc_html( number_format_i18n( $waiting ) )
		);

		// Each threshold in a sentence of its own, so each count takes its own plural: the setting
		// runs from one day.
		printf(
			'<p class="description">%1$s %2$s %3$s %4$s</p>',
			esc_html__( 'Applications from institutions, signed agreements and requests from institutions, in one list, oldest first: they are one queue and a person works it from the top. Each is decided on the Administrator Dashboard, and each row links to its place there.', 'wpcredits-program-manager' ),
			esc_html(
				sprintf(
					/* translators: %s: number of days an application waits before it is overdue. */
					_n( 'An application is marked overdue once it has waited longer than %s day.', 'An application is marked overdue once it has waited longer than %s days.', $remind, 'wpcredits-program-manager' ),
					number_format_i18n( $remind )
				)
			),
			esc_html(
				sprintf(
					/* translators: %s: number of days a signed agreement waits before it is overdue. */
					_n( 'A signed agreement is marked overdue once it has waited longer than %s day.', 'A signed agreement is marked overdue once it has waited longer than %s days.', $days, 'wpcredits-program-manager' ),
					number_format_i18n( $days )
				)
			),
			esc_html(
				sprintf(
					/* translators: %s: number of days a request from an institution waits before it is overdue. */
					_n( 'A request from an institution is marked overdue once it has waited longer than %s day.', 'A request from an institution is marked overdue once it has waited longer than %s days.', WPCPM_Institution_Request::OVERDUE_DAYS, 'wpcredits-program-manager' ),
					number_format_i18n( WPCPM_Institution_Request::OVERDUE_DAYS )
				)
			)
		);

		if ( empty( $rows ) ) {
			echo '<p>' . esc_html__( 'Nothing is waiting. New applications, uploaded agreements and requests from institutions appear here.', 'wpcredits-program-manager' ) . '</p>';
			echo '</div>';

			return;
		}

		// Said out loud whenever the list is shorter than the queue, so nobody reads the rows
		// on the screen as the whole of what is waiting for them.
		$drawn = 0;

		foreach ( $rows as $row ) {
			if ( empty( $row['test'] ) ) {
				++$drawn;
			}
		}

		// The drawn rows that count, a test institution's left out, against the real total.
		if ( $drawn < $waiting ) {
			printf(
				'<p class="description">%s</p>',
				esc_html(
					sprintf(
						/* translators: 1: how many rows are drawn, 2: how many are waiting in total. */
						__( 'Showing the oldest %1$s of %2$s. The list stops there so that a burst of applications cannot make this screen too slow to open; as these are decided on the Administrator Dashboard, the next of them take their place.', 'wpcredits-program-manager' ),
						number_format_i18n( $drawn ),
						number_format_i18n( $waiting )
					)
				)
			);
		}

		$dashboard = WPCPM_Administrators_Dashboard::page_url();

		if ( '' === $dashboard ) {
			// The dashboard class's sentence, which every screen that links there prints in the
			// address's place.
			echo '<p class="wpcpm-warning">' . esc_html( WPCPM_Administrators_Dashboard::page_missing() ) . '</p>';
		}

		echo '<ol class="wpcpm-queue">';

		foreach ( $rows as $row ) {
			$this->render_queue_row( $row );
		}

		echo '</ol>';
		echo '</div>';
	}

	/**
	 * One row of the queue, to be read: the decisions are the Administrator Dashboard's, and the
	 * row ends with the way to its place there, an application's own item on the card that decides
	 * it, a request's card, or nothing while the page is missing (`WPCPM_Return::render_dashboard_link()`).
	 *
	 * The age in words and the date in figures, because "4 days ago" is what a manager
	 * triages by and the date is what they quote in an email. The country's contact is
	 * printed for information and never mailed: routing says who knows this institution,
	 * not who else should hear about the row.
	 *
	 * A held row is marked as one. The list is what a manager triages from, and the
	 * dashboard's card does not print the checks, so a state that only the open application
	 * admitted to would let somebody reject a submission the site had quietly decided was
	 * suspect without ever being told that it had. The mark says which rows those are; the
	 * application says why.
	 *
	 * A request says what it asks for by its kind, then its note when one is stored
	 * (`render_request_facts()`).
	 *
	 * @param array $row One row from `queue_rows()`.
	 */
	private function render_queue_row( array $row ) {
		$overdue = ! empty( $row['overdue'] );

		printf( '<li class="wpcpm-queue-item%s">', $overdue ? ' is-overdue' : '' );

		printf(
			'<h3 class="wpcpm-queue-title"><span class="wpcpm-inst-name__text">%1$s</span>%2$s <span class="wpcpm-inst-muted">%3$s</span></h3>',
			esc_html( (string) $row['name'] ),
			// The name the row holds decides, which reads nothing.
			WPCPM_Test_Institutions::mark( (string) $row['name'] ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mark() escapes its classes, title and word.
			esc_html( (string) $row['kind_label'] )
		);

		printf(
			'<p class="wpcpm-queue-age">%1$s%2$s</p>',
			esc_html(
				sprintf(
					/* translators: 1: human-readable time difference, 2: date and time. */
					__( 'Waiting %1$s, since %2$s.', 'wpcredits-program-manager' ),
					human_time_diff( (int) $row['at'], time() ),
					wp_date( 'Y-m-d H:i', (int) $row['at'] )
				)
			),
			$overdue
				? ' <span class="wpcpm-inst-mark wpcpm-inst-mark--overdue">' . esc_html__( 'overdue', 'wpcredits-program-manager' ) . '</span>'
				: ''
		);

		if ( '' !== (string) $row['country_name'] ) {
			printf(
				'<p class="wpcpm-queue-country">%s</p>',
				esc_html(
					'' !== (string) $row['contact']
						? sprintf(
							/* translators: 1: country, 2: the Administrator the row is assigned to. */
							__( '%1$s. Assigned to %2$s, for information.', 'wpcredits-program-manager' ),
							(string) $row['country_name'],
							(string) $row['contact']
						)
						: sprintf(
							/* translators: %s: country. */
							__( '%s. Nobody is assigned to it, for information.', 'wpcredits-program-manager' ),
							(string) $row['country_name']
						)
				)
			);
		}

		if ( WPCPM_Institution_Application::STATE_HELD === (string) $row['state'] ) {
			// `mail-failed` and `mail-ceiling` say what became of the acknowledgement, written after the
			// form chose the state: neither held the row, so neither is counted as a check that did. The
			// opened application still lists them.
			$signals = isset( $row['signals'] ) ? array_values( array_diff( (array) $row['signals'], array( 'mail-failed', 'mail-ceiling' ) ) ) : array();

			printf(
				'<p><span class="wpcpm-inst-mark wpcpm-inst-mark--held" title="%1$s">%2$s</span> %3$s</p>',
				esc_attr__( 'The anti-spam checks held this submission. Nothing was announced about it, and none of the checks refused it.', 'wpcredits-program-manager' ),
				esc_html__( 'held', 'wpcredits-program-manager' ),
				esc_html(
					empty( $signals )
						? __( 'Held with no check recorded against it. Open it and read what is on it; it is decided on the Administrator Dashboard.', 'wpcredits-program-manager' )
						: sprintf(
							/* translators: %s: how many checks held the submission. */
							_n( '%s check held it; open the application to read it.', '%s checks held it; open the application to read them.', count( $signals ), 'wpcredits-program-manager' ),
							number_format_i18n( count( $signals ) )
						)
				)
			);
		}

		if ( ! empty( $row['duplicate'] ) ) {
			printf(
				'<p><span class="wpcpm-inst-mark wpcpm-inst-mark--duplicate" title="%1$s">%2$s</span> %3$s</p>',
				esc_attr__( 'Another application in the queue names the same institution or the same address.', 'wpcredits-program-manager' ),
				esc_html__( 'possible duplicate', 'wpcredits-program-manager' ),
				esc_html__( 'Open both and decide; nothing is ever merged.', 'wpcredits-program-manager' )
			);
		}

		if ( 'application' === $row['kind'] ) {
			// Before the way to open it: the list is where an Administrator meets it first.
			self::render_half_done_mark( (int) $row['id'], '' );

			printf(
				'<p><a class="button" href="%1$s">%2$s</a> <span class="wpcpm-inst-muted">%3$s</span></p>',
				esc_url( add_query_arg( self::ARG_APPLICATION, (int) $row['id'], $this->admin_url() ) ),
				esc_html__( 'Open this application', 'wpcredits-program-manager' ),
				esc_html( self::application_state_label( (string) $row['state'] ) )
			);

			// To its own item on the dashboard's applications card, which carries the application's
			// id. The rows are the oldest QUEUE_MAX of the three kinds and the card lists the oldest
			// WPCPM_Administrators_Cards::LIMIT open applications, in the same states and the same
			// order, so every application row here is one the card lists while QUEUE_MAX is not
			// above that LIMIT: the two are equal today.
			WPCPM_Return::render_dashboard_link( 'applications', 'wpcpm-application-' . (int) $row['id'] );
		} elseif ( 'request' === $row['kind'] ) {
			$this->render_request_facts( $row );
			WPCPM_Return::render_dashboard_link( 'requests' );
		} else {
			// The review block, to be read: the checklist, the flags and the download link,
			// drawn by the panel that owns every agreement control, so the queue and the
			// Administrator Dashboard cannot drift apart. In the place of the two decisions the
			// panel prints the way to this block on the dashboard, which makes them, or nothing
			// while that page is missing, which the list has said once above the rows.
			WPCPM_Institution_Panel::render_review( (int) $row['id'], false );
		}

		echo '</li>';
	}

	/**
	 * What a request row says under its age and its country, by the request's kind.
	 *
	 * A mentor request names the student the mentor is wanted for and who asked. A request of any
	 * other kind the store holds, the one the import raises for a student it created among them, is
	 * labeled only "Request" in its heading, so it says its kind first, in the request class's own
	 * words, then the student in the words the Administrator Dashboard's card uses when it is about
	 * one, and only who raised it when it is about none, as a change to the report is.
	 *
	 * Then the note, when one is stored. That is the closing note, which is empty while a request
	 * is open; it is printed, as the dashboard's card prints it, so the row stays right if raising
	 * a request ever stores one.
	 *
	 * @param array $row One request row from `queue_rows()`.
	 */
	private function render_request_facts( array $row ) {
		$actor = '' !== (string) $row['actor_name'] ? (string) $row['actor_name'] : __( 'somebody whose account is gone', 'wpcredits-program-manager' );

		if ( WPCPM_Institution_Request::KIND_MENTOR === (string) $row['request_kind'] ) {
			$said = sprintf(
				/* translators: 1: the student's name or Airtable record ID, 2: who raised the request. */
				__( 'A mentor is wanted for %1$s. Raised by %2$s.', 'wpcredits-program-manager' ),
				(string) $row['student_name'],
				$actor
			);
		} else {
			printf( '<p>%s</p>', esc_html( (string) $row['request_label'] ) );

			$said = '' !== (string) $row['student']
				? sprintf(
					/* translators: 1: the student's name or Airtable record ID, 2: who raised the request. */
					__( 'The student is %1$s. Raised by %2$s.', 'wpcredits-program-manager' ),
					(string) $row['student_name'],
					$actor
				)
				: sprintf(
					/* translators: %s: who raised the request. */
					__( 'Raised by %s.', 'wpcredits-program-manager' ),
					$actor
				);
		}

		printf( '<p>%s</p>', esc_html( $said ) );

		if ( '' !== (string) $row['note'] ) {
			printf( '<p>%s</p>', esc_html( (string) $row['note'] ) );
		}
	}

	/**
	 * One application, open: every answer, the consent, the verification, what Airtable already
	 * has, and where it is decided.
	 *
	 * @param WP_Post $post The application.
	 */
	private function render_application( WP_Post $post ) {
		$state = self::application_state( $post );
		$name  = trim( (string) $post->post_title );

		echo '<div class="wpcpm-card wpcpm-application" id="wpcpm-application">';

		printf(
			'<h2>%1$s%2$s <span class="wpcpm-inst-muted">%3$s</span></h2>',
			esc_html( '' !== $name ? $name : __( '(no name)', 'wpcredits-program-manager' ) ),
			WPCPM_Test_Institutions::mark( $name ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mark() escapes its classes, title and word.
			esc_html( self::application_reference( $post ) )
		);

		printf(
			'<p class="wpcpm-inst-read">%1$s <a href="%2$s">%3$s</a></p>',
			esc_html(
				sprintf(
					/* translators: 1: application state, 2: date and time it arrived. */
					__( 'State: %1$s. Arrived %2$s.', 'wpcredits-program-manager' ),
					self::application_state_label( $state ),
					wp_date( 'Y-m-d H:i', (int) get_post_time( 'U', true, $post ) )
				)
			),
			esc_url( $this->tab_url( 'queue' ) ),
			esc_html__( 'Back to the queue', 'wpcredits-program-manager' )
		);

		// Before the address line and before a single answer: what the site thinks of this
		// submission is the context every other thing on the card is read in.
		$this->render_signals( $post, $state );

		echo '<p>' . esc_html( self::verification_line( $post ) ) . '</p>';

		$this->render_application_answers( $post );
		$this->render_duplicate_search( $post );
		$this->render_application_actions( $post, $state );

		echo '</div>';
	}

	/**
	 * Every answer the applicant gave, in the order the form asked for them.
	 *
	 * The columns come from the form's own map, so a question added there appears here
	 * without a second list to keep in step, and the two the server holds rather than the
	 * applicant, the country and the consent, are answered from the meta the submission
	 * stamped. Every value is printed escaped: this is a stranger's prose on an admin screen.
	 *
	 * The question is printed as the applicant read it, with the Airtable column under it,
	 * because the manager deciding this is the person who will look the record up in the base.
	 * An answer kept on the site only (1.123.29) has no column, so it prints none, and it is read
	 * from `WPCPM_Institution_Application::site_answers()`; an application filed before those
	 * questions were asked has no such answers, and their rows say so as any unanswered one does.
	 *
	 * Public since 1.92.0 for the Administrator Dashboard, which draws the same queue.
	 *
	 * @param WP_Post $post  The application.
	 * @param string  $where Where a press on a language the list lacks comes back to: '', or WPCPM_Return::ADMIN, is this
	 *                       screen, as `WPCPM_Return::field()` reads it.
	 */
	public function render_application_answers( WP_Post $post, $where = '' ) {
		$language = static function () use ( $post, $where ) {
			wp_nonce_field( self::ACTION_LANGUAGE . '_' . (int) $post->ID );
			printf( '<input type="hidden" name="action" value="%s" />', esc_attr( self::ACTION_LANGUAGE ) );
			printf( '<input type="hidden" name="%1$s" value="%2$d" />', esc_attr( self::FIELD_APPLICATION ), (int) $post->ID );

			if ( class_exists( 'WPCPM_Return' ) ) {
				WPCPM_Return::field( (string) $where, 'applications', (int) $post->ID );
			}
		};

		$fields  = self::application_fields( $post );
		$site    = WPCPM_Institution_Application::site_answers( (int) $post->ID );
		$columns = WPCPM_Institutions_Sync::fields();
		$country = (string) get_post_meta( (int) $post->ID, WPCPM_Institution_Application::META_COUNTRY, true );
		// On the shared parts (the Administrator Dashboard while its switch is on), a key and value table with no
		// Airtable column name (design 2.7, 4.1, controller's ruling F); the wp-admin queue keeps today's table.
		$parts       = class_exists( 'WPCPM_UI', false ) && WPCPM_UI::on();
		$question_at = array(
			'key'    => 'question',
			'label'  => '',
			'kind'   => 'text',
			'header' => true,
		);
		$answer_at   = array(
			'key'   => 'answer',
			'label' => '',
			'kind'  => 'text',
		);

		if ( $parts ) {
			echo WPCPM_UI::table_open( array( $question_at, $answer_at ), array( 'keyvalue' => true ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::table_open().
		} else {
			echo '<table class="widefat striped wpcpm-list wpcpm-app-answers"><tbody>';
		}

		foreach ( WPCPM_Institution_Application::fields() as $column => $spec ) {
			$column  = (string) $column;
			$label   = is_array( $spec ) && ! empty( $spec['label'] ) ? (string) $spec['label'] : $column;
			$on_site = is_array( $spec ) && ! empty( $spec['site'] );
			$marked  = null;

			if ( $on_site ) {
				$answer = isset( $site[ $column ] ) ? $site[ $column ] : '';
				$value  = is_array( $answer ) ? implode( ', ', array_map( 'strval', $answer ) ) : (string) $answer;

				// Markup of its own where the list lacks one of them: the mark, and the press that adds it.
				if ( 'student_languages' === $column && is_array( $answer ) ) {
					$marked = WPCPM_Spoken_Languages::marked( $answer, $language );
				}
			} elseif ( isset( $columns['country'] ) && $columns['country'] === $column ) {
				$value = self::country_name( $country, (string) get_post_meta( (int) $post->ID, WPCPM_Institution_Application::META_COUNTRY_NAME, true ) );
			} elseif ( isset( $columns['consent'] ) && $columns['consent'] === $column ) {
				$consent = get_post_meta( (int) $post->ID, WPCPM_Institution_Application::META_CONSENT, true );
				$label   = self::consent_heading( $consent, $label );
				$value   = self::consent_line( $consent );
			} else {
				$answer = isset( $fields[ $column ] ) ? $fields[ $column ] : '';
				$value  = is_array( $answer ) ? implode( ', ', array_map( 'strval', $answer ) ) : (string) $answer;
			}

			if ( $parts ) {
				$empty = '' === trim( $value );
				$row   = WPCPM_UI::row_open() . WPCPM_UI::cell( $question_at, esc_html( $label ) )
					. WPCPM_UI::cell( $answer_at, $empty ? esc_html__( 'no answer', 'wpcredits-program-manager' ) : ( $marked ?? esc_html( $value ) ), $empty ? 'empty' : '' )
					. WPCPM_UI::row_close();

				echo $row; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped here and in WPCPM_UI.

				continue;
			}

			printf(
				'<tr><th scope="row">%1$s%2$s</th><td>%3$s</td></tr>',
				esc_html( $label ),
				$on_site ? '' : '<br /><code class="wpcpm-inst-record">' . esc_html( $column ) . '</code>',
				'' !== trim( $value )
					? ( $marked ?? esc_html( $value ) ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Spoken_Languages::marked().
					: '<span class="wpcpm-inst-muted">' . esc_html__( 'no answer', 'wpcredits-program-manager' ) . '</span>'
			);
		}

		echo $parts ? WPCPM_UI::table_close() : '</tbody></table>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup.
	}

	/**
	 * The consent row's heading: the sentence the applicant agreed to, as the record holds it, or the
	 * form's own words when it holds none.
	 *
	 * The answers are printed as the applicant read them, and the consent sentence changed in
	 * 1.123.24, when the form began linking the WordPress.org privacy policy: an application filed
	 * before is headed with the words its applicant agreed to, which named the site's own policy, and
	 * not with today's.
	 *
	 * @param mixed  $consent The stored consent record.
	 * @param string $label   The form's words for the question today.
	 * @return string
	 */
	private static function consent_heading( $consent, $label ) {
		return is_array( $consent ) && isset( $consent['sentence'] ) && is_string( $consent['sentence'] ) && '' !== trim( $consent['sentence'] ) ? $consent['sentence'] : (string) $label;
	}

	/**
	 * The consent record in one sentence.
	 *
	 * The sentence they were shown, when they agreed, the policy's address, and, for a record made
	 * before 1.123.24, when the site's own policy page was last changed, because "they agreed" is
	 * worthless if the policy moved afterwards and this is where a manager can see that it did. A
	 * record made since names the WordPress.org privacy policy with no modified time, which a page on
	 * another site does not give this one, so it ends with the address.
	 *
	 * @param mixed $consent The stored consent record.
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
	 * What the form's checks made of this submission, in plain words.
	 *
	 * This screen is the only place `_wpcpm_app_signals` is ever read back, and until it was
	 * printed a held row looked like any other: a manager pressing Reject or Send this
	 * question on one was acting on a submission the site had quietly decided was suspect,
	 * without being shown either that or why. Every decision here is somebody's judgment
	 * about an institution, and a judgment taken on a hidden opinion is not one.
	 *
	 * Printed for every application and not only for a held one. Two of the checks hold
	 * nothing by themselves, `duplicate` and the site-wide ceiling, so a row can be `new` and
	 * still have something on it worth reading; and "nothing was flagged" is evidence too,
	 * which is why an empty list is printed as an empty list rather than as no block at all.
	 *
	 * @param WP_Post $post  The application.
	 * @param string  $state Its state.
	 */
	private function render_signals( WP_Post $post, $state ) {
		$held    = WPCPM_Institution_Application::STATE_HELD === (string) $state;
		$signals = self::signals( $post );
		$labels  = self::signal_labels();

		// Once an Administrator has sent the link since, the check says what happened when the row
		// arrived and asks for nothing more, by the test the address line uses.
		if ( in_array( 'mail-ceiling', $signals, true ) && self::acknowledged( $post ) ) {
			$labels['mail-ceiling'] = __( 'No acknowledgement was sent when it arrived: the day\'s limit for this form or for this address was reached.', 'wpcredits-program-manager' );
		}

		if ( in_array( 'mail-failed', $signals, true ) && self::acknowledged( $post ) ) {
			$labels['mail-failed'] = __( 'No acknowledgement was sent when it arrived: the email could not be handed off.', 'wpcredits-program-manager' );
		}

		printf(
			'<h3>%s</h3>',
			esc_html(
				$held
					? __( 'Why this application is held', 'wpcredits-program-manager' )
					: __( 'What the checks made of it', 'wpcredits-program-manager' )
			)
		);

		if ( $held ) {
			// What holding actually does, which is narrower than it sounds and worth saying
			// plainly: it spares the managers a message, and nothing else. The applicant was
			// acknowledged like anybody else and holds the link that confirms their address,
			// so this row can be approved. Saying otherwise would steer the decision, which
			// is what the old wording here did.
			echo '<p>' . esc_html__( 'Holding spares the Administrators a message and nothing more. The applicant was acknowledged exactly as any other was, and holds the link that confirms their address, so this application can be approved once that link is used. None of these checks refused anything: each one holds a row for a person to look at, which is what this is.', 'wpcredits-program-manager' ) . '</p>';

			if ( in_array( 'mail-ceiling', $signals, true ) && ! self::acknowledged( $post ) ) {
				// The two exceptions, and the only cases where nobody wrote to them, until the link is sent again.
				echo '<p>' . esc_html__( 'Except this one: the day\'s limit on acknowledgements had been reached when it arrived, so no message was sent and the address is unconfirmed. Send the confirmation link again before approving.', 'wpcredits-program-manager' ) . '</p>';
			} elseif ( in_array( 'mail-failed', $signals, true ) && ! self::acknowledged( $post ) ) {
				echo '<p>' . esc_html__( 'Except this one: the acknowledgement could not be handed off when it arrived, so no message was sent and the address is unconfirmed. Send the confirmation link again before approving.', 'wpcredits-program-manager' ) . '</p>';
			}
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
			printf( '<li>%s</li>', esc_html( isset( $labels[ $signal ] ) ? $labels[ $signal ] : self::unnamed_signal( $signal ) ) );
		}

		echo '</ul>';
	}

	/**
	 * What an Administrator reads before deciding an application, on the shared parts: the applicant's address and whether
	 * they confirmed it, what the form's checks noticed, and, while it is open and the site keeps the record of institutions,
	 * the schools and the leads that carry its name or its address already. One line each, the reasons under them. A
	 * decided one says the first two alone, as its record.
	 *
	 * @param WP_Post $post  The application.
	 * @param string  $state Its state.
	 * @param array   $more  `joined`, the school an approval would join, by its record ID; `join`, what is said of it,
	 *                       escaped markup; `twins`, the IDs of the other open applications like it (`look_alikes()`).
	 */
	public function render_application_checks( WP_Post $post, $state, array $more = array() ) {
		$twins    = isset( $more['twins'] ) ? (array) $more['twins'] : array();
		$open     = in_array( (string) $state, self::open_states(), true );
		$address  = array_filter( array( WPCPM_UI::breakable( self::application_email( $post ) ), esc_html( self::address_words( $post, $open ) ) ) );
		$rows     = array( array( __( 'Email address', 'wpcredits-program-manager' ), $address ) );
		$rows[]   = array( __( 'Checks', 'wpcredits-program-manager' ), self::checks_html( $post, (string) $state, $twins ) );
		$existing = $open && WPCPM_Institutions_Index::on_site() ? self::existing_html( $post, (string) ( $more['joined'] ?? '' ), (string) ( $more['join'] ?? '' ) ) : array();

		if ( ! empty( $existing ) ) {
			$rows[] = array( __( 'Already on the site', 'wpcredits-program-manager' ), $existing );
		}

		$heading = 'wpcpm-app-checks-' . (int) $post->ID;
		$label   = array(
			'key'    => 'label',
			'label'  => '',
			'kind'   => 'text',
			'header' => true,
		);
		$value   = array(
			'key'   => 'value',
			'label' => '',
			'kind'  => 'text',
		);
		$out     = WPCPM_UI::heading( $open ? __( 'Before you decide', 'wpcredits-program-manager' ) : __( 'On record', 'wpcredits-program-manager' ), 'h5', $heading ) . WPCPM_UI::table_open(
			array( $label, $value ),
			array(
				'keyvalue'   => true,
				'labelledby' => $heading,
			)
		);

		foreach ( $rows as $row ) {
			$out .= WPCPM_UI::row_open() . WPCPM_UI::cell( $label, esc_html( $row[0] ) ) . WPCPM_UI::cell( $value, implode( '<br>', $row[1] ) ) . WPCPM_UI::row_close();
		}

		echo $out . WPCPM_UI::table_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above, line by line, and in the parts.
	}

	/**
	 * Whether the applicant confirmed the address, and what that means for Approve.
	 *
	 * @param WP_Post $post The application.
	 * @param bool    $open Whether it waits for a decision, so whether what comes before Approve is said.
	 * @return string
	 */
	private static function address_words( WP_Post $post, $open ) {
		$verified = trim( (string) get_post_meta( (int) $post->ID, WPCPM_Institution_Application::META_VERIFIED, true ) );

		if ( is_numeric( $verified ) ) {
			/* translators: %s: a date. */
			return sprintf( __( 'Confirmed on %s.', 'wpcredits-program-manager' ), WPCPM_Dates::day( wp_date( 'Y-m-d', (int) $verified ) ) );
		}

		if ( '' !== $verified ) {
			return __( 'Confirmed.', 'wpcredits-program-manager' );
		}

		if ( ! $open ) {
			return __( 'Not confirmed.', 'wpcredits-program-manager' );
		}

		return self::acknowledged( $post )
			? __( 'Not confirmed yet. You can approve once the applicant follows the link in the email we sent.', 'wpcredits-program-manager' )
			: __( 'Not confirmed, and the applicant has no link yet. Send the confirmation link first.', 'wpcredits-program-manager' );
	}

	/**
	 * What the form's checks noticed: that a held one waits for a person, then each reason in the checks' own words, and
	 * the other open applications like it, each a link. Those stand in place of the check that says there was one when
	 * it arrived, which names none and which the earlier of the two never gets.
	 *
	 * @param WP_Post $post  The application.
	 * @param string  $state Its state.
	 * @param int[]   $twins The other open applications like it.
	 * @return string[] Escaped lines.
	 */
	private static function checks_html( WP_Post $post, $state, array $twins ) {
		$labels = self::signal_labels();
		$out    = array();

		// The address line says whether the link was sent since, so these two say only what happened on arrival.
		$labels['mail-ceiling'] = __( 'No acknowledgement was sent when it arrived: the day\'s limit for this form or for this address was reached.', 'wpcredits-program-manager' );
		$labels['mail-failed']  = __( 'No acknowledgement was sent when it arrived: the email could not be handed off.', 'wpcredits-program-manager' );

		foreach ( self::signals( $post ) as $signal ) {
			if ( self::SIGNAL_DUPLICATE === $signal && array() !== $twins ) {
				continue;
			}

			$out[] = isset( $labels[ $signal ] ) ? $labels[ $signal ] : self::unnamed_signal( $signal );
		}

		$out = array_map( 'esc_html', $out );

		if ( array() !== $twins ) {
			$links = array();

			foreach ( $twins as $twin ) {
				$links[] = sprintf( '<a href="%1$s">%2$s</a>', esc_url( WPCPM_Administrators_Dashboard::application_url( (int) $twin ) ), esc_html( WPCPM_Institution_Application::reference( (int) $twin ) ) );
			}

			$out[] = sprintf(
				/* translators: %s: the references of the other applications, each a link to it, as a list. */
				esc_html( _n( 'Another open application has this name or this address: %s. Nothing is merged: read both and decide.', 'Other open applications have this name or this address: %s. Nothing is merged: read them all and decide.', count( $links ), 'wpcredits-program-manager' ) ),
				wp_sprintf_l( '%l', $links )
			);
		}

		if ( WPCPM_Institution_Application::STATE_HELD === $state ) {
			array_unshift( $out, array() === $out ? esc_html__( 'Held for a person to look at, and no check says why. Decide on what the application says.', 'wpcredits-program-manager' ) : esc_html__( 'Held for a person to look at. Nothing was refused.', 'wpcredits-program-manager' ) );
		}

		return array() !== $out ? $out : array( esc_html__( 'Nothing to report.', 'wpcredits-program-manager' ) );
	}

	/**
	 * What is said of a school that carries an application's name or its address: its stage, its members, how it matched.
	 *
	 * @param string $link    Its name, linked where it has a page: escaped markup.
	 * @param string $stage   Its stage, as stored.
	 * @param int    $members How many members it has.
	 * @param string $by      How it matched, as `WPCPM_Institution_Approval::matched_by()` answers; '' says nothing of it.
	 * @return string Escaped markup.
	 */
	public static function school_facts( $link, $stage, $members, $by ) {
		$stage   = esc_html( self::stage_label( (string) $stage ) );
		$members = esc_html( self::member_words( (int) $members ) );

		if ( '' === (string) $by ) {
			/* translators: 1: a school's name, linked, 2: its stage, 3: how many members it has, such as "no members". */
			return sprintf( esc_html__( '%1$s (%2$s, %3$s).', 'wpcredits-program-manager' ), $link, $stage, $members );
		}

		/* translators: 1: a school's name, linked, 2: its stage, 3: how many members it has, such as "no members", 4: how it matched, such as "its name". */
		return sprintf( esc_html__( '%1$s (%2$s, %3$s), matched by %4$s.', 'wpcredits-program-manager' ), $link, $stage, $members, esc_html( self::match_words( (string) $by ) ) );
	}

	/**
	 * The schools and the leads that carry an application's name or its address already, the one an approval joins first,
	 * in the words handed over; or that there is none, so that approving makes a new school.
	 *
	 * @param WP_Post $post   The application.
	 * @param string  $joined The school an approval joins, by its record ID, or ''.
	 * @param string  $join   What is said of it, escaped markup, or ''.
	 * @return string[] Escaped lines.
	 */
	private static function existing_html( WP_Post $post, $joined, $join ) {
		$name    = trim( (string) $post->post_title );
		$email   = self::application_email( $post );
		$matches = WPCPM_Institutions_Index::matching( $name, $email );
		$out     = '' !== $join ? array( $join ) : array();

		foreach ( $matches as $record_id => $row ) {
			if ( 0 === strcmp( trim( (string) $record_id ), trim( $joined ) ) ) {
				continue;
			}

			$held  = isset( $row['name'] ) ? trim( (string) $row['name'] ) : '';
			$url   = WPCPM_Institution_Talks::url( (string) $record_id );
			$words = esc_html( '' !== $held ? $held : __( '(no name)', 'wpcredits-program-manager' ) );
			$out[] = self::school_facts(
				'' !== $url ? '<a href="' . esc_url( $url ) . '">' . $words . '</a>' : $words,
				isset( $row['stage'] ) ? trim( (string) $row['stage'] ) : '',
				count( WPCPM_Institution_Members::members_of( (string) $record_id ) ),
				WPCPM_Institution_Approval::matched_by( $held, isset( $row['contact_email'] ) && is_scalar( $row['contact_email'] ) ? trim( (string) $row['contact_email'] ) : '', $name, $email )
			);
		}

		$leads = self::lead_matches_html( $name, $email, ! empty( $matches ) );

		if ( '' !== $leads ) {
			$out[] = (string) preg_replace( '#^<p>|</p>$#', '', $leads );
		}

		if ( array() === $out && empty( $matches ) ) {
			$out[] = esc_html__( 'No school or lead has this name or address. Approving makes a new school.', 'wpcredits-program-manager' );
		}

		return $out;
	}

	/**
	 * Every check the form can raise, in the words a manager reads.
	 *
	 * Kept here rather than beside the checks that raise them, for the reason
	 * `queue_messages()` keeps the outcomes here: what a slug means to the check is not what
	 * it has to mean to the person deciding. The numbers are read from the form's own
	 * constants, so a limit changed there cannot leave a sentence here quoting the old one.
	 *
	 * The slugs are the form's literals and there is nothing to name them through, so a check
	 * added there and not here prints as itself rather than disappearing: see
	 * `unnamed_signal()`, which is the whole reason this is a lookup and not a switch.
	 *
	 * @return array<string, string>
	 */
	private static function signal_labels() {
		return array(
			'mail-assignee'        => __( 'The email to the assigned Administrator could not be sent. Nobody else was emailed in its place, so open this application from the queue.', 'wpcredits-program-manager' ),
			'honeypot'             => __( 'A field no visitor can see was filled in, which is what an automated submission does and a person cannot.', 'wpcredits-program-manager' ),
			'dwell'                => sprintf(
				/* translators: %s: a number of seconds. */
				__( 'It came without the code the form gives a browser, or less than %s seconds after the page was opened.', 'wpcredits-program-manager' ),
				number_format_i18n( WPCPM_Institution_Application::MIN_SECONDS )
			),
			'dwell-fast'           => sprintf(
				/* translators: %s: a number of seconds. */
				__( 'It was sent again less than %s seconds after the form was redrawn, which is what somebody correcting one answer does rather than what a script does. Nothing about the application was refused.', 'wpcredits-program-manager' ),
				number_format_i18n( WPCPM_Institution_Application::MIN_SECONDS )
			),
			'disallowed'           => __( 'Something written on it matches this site\'s comment disallowed list.', 'wpcredits-program-manager' ),
			'links'                => sprintf(
				/* translators: %s: a number of links. */
				__( 'The answers hold %s links or more.', 'wpcredits-program-manager' ),
				number_format_i18n( WPCPM_Institution_Application::MAX_LINKS )
			),
			'identical'            => __( 'The same paragraph was given as the answer to more than one question.', 'wpcredits-program-manager' ),
			'short'                => sprintf(
				/* translators: %s: a number of characters. */
				__( 'The answer about why they are interested is shorter than %s characters.', 'wpcredits-program-manager' ),
				number_format_i18n( WPCPM_Institution_Application::MIN_REASON )
			),
			'no-mx'                => __( 'Nothing at the domain of the address they gave looks able to receive mail, so a reply may reach nobody.', 'wpcredits-program-manager' ),
			'name-is-contact'      => __( 'The institution and the contact person have the same name, as in much spam.', 'wpcredits-program-manager' ),
			'mail-ceiling'         => __( 'No acknowledgement was sent when it arrived: the day\'s limit for this form or for this address was reached. Send the confirmation link again.', 'wpcredits-program-manager' ),
			'mail-failed'          => __( 'No acknowledgement was sent when it arrived: the email could not be handed off. Send the confirmation link again.', 'wpcredits-program-manager' ),
			'site-ceiling'         => sprintf(
				/* translators: %s: how many applications a day the site accepts before it starts holding them. */
				__( 'The site had already taken %s applications that day, so this one was kept and held instead of being refused. It says nothing about the application itself.', 'wpcredits-program-manager' ),
				number_format_i18n( WPCPM_Institution_Application::PER_DAY )
			),
			self::SIGNAL_DUPLICATE => __( 'Another application already named this institution or this address. Nothing is ever merged: open both and decide.', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * A check this screen has no sentence for.
	 *
	 * Its own line rather than nothing at all: a check added to the form after this list was
	 * written is still a reason a submission is sitting in front of somebody, and a manager
	 * who can see the slug can go and ask what it means. A manager shown nothing cannot.
	 *
	 * @param string $signal The stored slug.
	 * @return string
	 */
	private static function unnamed_signal( $signal ) {
		return sprintf(
			/* translators: %s: the stored name of a check, e.g. no-mx. */
			__( 'A check this screen has no words for yet, recorded as "%s".', 'wpcredits-program-manager' ),
			$signal
		);
	}

	/**
	 * Whether the applicant has confirmed the address, in one sentence.
	 *
	 * Its own line above the answers rather than a column in them: approval refuses an
	 * unconfirmed address, so this is the first thing an Administrator needs to know and the reason
	 * the Approve button will not work if they do not read it.
	 *
	 * Whether the applicant holds the link is one question with one answer, `acknowledged()`: a held
	 * application was written to like any other, and one the form filed as spam was not, nor one past
	 * the day's limit or refused by the mail server, until an Administrator's press sent the link.
	 *
	 * @param WP_Post $post The application.
	 * @return string
	 */
	private static function verification_line( WP_Post $post ) {
		$verified = get_post_meta( (int) $post->ID, WPCPM_Institution_Application::META_VERIFIED, true );

		if ( '' === trim( (string) $verified ) ) {
			return self::acknowledged( $post )
				? __( 'The address has not been confirmed yet. The acknowledgement carried the link that confirms it, and approving mails a password-set link, so approval is refused until the applicant follows that link.', 'wpcredits-program-manager' )
				: __( 'No acknowledgement was sent, so the applicant has no link to confirm the address yet.', 'wpcredits-program-manager' );
		}

		if ( is_numeric( $verified ) ) {
			return sprintf(
				/* translators: %s: date and time. */
				__( 'The applicant confirmed their address on %s.', 'wpcredits-program-manager' ),
				wp_date( 'Y-m-d H:i', (int) $verified )
			);
		}

		return __( 'The applicant has confirmed their address.', 'wpcredits-program-manager' );
	}

	/**
	 * What is already held under this name or this address: Airtable's Institutions table, or, once the
	 * site keeps the record of institutions, the site's own list.
	 *
	 * With the setting off this is the one live read on this screen, and it happens only for an
	 * application somebody has opened: the queue itself never touches the base, so a screen full of
	 * rows costs no requests; with Airtable not connected no search is made, and that is said. In site
	 * mode the search reads the site's list alone and asks Airtable nothing, so whether Airtable is
	 * connected does not matter. Two tests either way, because the list is full of records promoted
	 * from outreach that have a name and no `Contact Email` at all, and matching only on the address
	 * would miss every one of them.
	 *
	 * A match is information and never an action: whether this is the same institution is a
	 * judgment, and the approval makes the same search again when it is pressed.
	 *
	 * @param WP_Post $post The application.
	 */
	private function render_duplicate_search( WP_Post $post ) {
		$on_site = WPCPM_Institutions_Index::on_site();

		echo '<h3>' . esc_html( $on_site ? __( 'What the site already has', 'wpcredits-program-manager' ) : __( 'What Airtable already has', 'wpcredits-program-manager' ) ) . '</h3>';

		if ( ! $on_site && ! WPCPM_Settings::is_connected() ) {
			echo '<p>' . esc_html__( 'Airtable is not connected, so no search was made.', 'wpcredits-program-manager' ) . '</p>';

			return;
		}

		$matches = self::duplicate_search( trim( (string) $post->post_title ), self::application_email( $post ) );
		// In site mode the leads of this name or this address are named after the institutions (the owner's wave, X2).
		$leads = $on_site ? self::lead_matches_html( trim( (string) $post->post_title ), self::application_email( $post ), ! is_wp_error( $matches ) && ! empty( $matches ) ) : '';

		if ( is_wp_error( $matches ) ) {
			printf(
				'<p class="wpcpm-warning">%1$s %2$s</p>',
				esc_html__( 'The search could not be made:', 'wpcredits-program-manager' ),
				esc_html( $matches->get_error_message() )
			);

			return;
		}

		if ( empty( $matches ) ) {
			echo '<p>' . esc_html(
				$on_site
					? __( 'No institution on the site carries this name or this address. Approving creates one.', 'wpcredits-program-manager' )
					: __( 'No Institutions record carries this name or this address. Approving creates one.', 'wpcredits-program-manager' )
			) . '</p>';

			echo $leads; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in lead_matches_html().

			return;
		}

		echo '<p>' . esc_html__( 'These records match on the name or on the address. An approval joins the first of them only when nobody works there yet, and, for a partner, only when this address is its contact email:', 'wpcredits-program-manager' ) . '</p>';
		echo '<ul class="wpcpm-app-matches">';

		$title = trim( (string) $post->post_title );
		$email = self::application_email( $post );

		foreach ( $matches as $match ) {
			$stage = '' !== $match['stage'] ? $match['stage'] : __( 'no stage', 'wpcredits-program-manager' );
			$by    = self::match_words( WPCPM_Institution_Approval::matched_by( $match['name'], $match['contact_email'], $title, $email ) );

			// How many members, for a school on the site's index alone: one that is not has none to count.
			if ( WPCPM_Institutions_Index::has( $match['record_id'] ) ) {
				/* translators: 1: the school's stage, 2: how it matched, such as "its name", 3: how many members it has, such as "no members". */
				$facts = sprintf( __( '%1$s, matched by %2$s, %3$s', 'wpcredits-program-manager' ), $stage, $by, self::member_words( count( WPCPM_Institution_Members::members_of( $match['record_id'] ) ) ) );
			} else {
				/* translators: 1: the school's stage, 2: how it matched, such as "its name". */
				$facts = sprintf( __( '%1$s, matched by %2$s', 'wpcredits-program-manager' ), $stage, $by );
			}

			printf(
				'<li><span class="wpcpm-inst-name__text">%1$s</span> <code class="wpcpm-inst-record">%2$s</code> %3$s</li>',
				esc_html( '' !== $match['name'] ? $match['name'] : __( '(no name)', 'wpcredits-program-manager' ) ),
				esc_html( $match['record_id'] ),
				esc_html( $facts )
			);
		}

		echo '</ul>';
		echo $leads; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in lead_matches_html().
	}

	/**
	 * The paragraph that names the leads of the talks an application's name or address matches (the owner's wave of
	 * release 2, X2), each a link to its page in the Partnerships view: an application approved under a lead's name would make an
	 * institution, the lead's move into the talks would then be refused as taken, and its notes would stay on the lead.
	 * Approving is not blocked: moved first, the lead is the institution the approval adopts.
	 *
	 * When an institution of that name or address already matched, a move of the lead would be refused as taken, so the
	 * paragraph says instead that the lead's notes are to be copied by hand (the owner's wave, round 2, I2).
	 *
	 * @param string $name    The institution's name, as applied under.
	 * @param string $email   The application's address.
	 * @param bool   $matched Whether an institution of the site matched.
	 * @return string Escaped markup, '' when no lead matches.
	 */
	private static function lead_matches_html( $name, $email, $matched = false ) {
		$leads = WPCPM_Institution_Leads::matching( (string) $name, (string) $email );

		if ( empty( $leads ) ) {
			return '';
		}

		$links = array();

		foreach ( $leads as $key => $lead ) {
			$named   = isset( $lead['name'] ) && '' !== trim( (string) $lead['name'] ) ? trim( (string) $lead['name'] ) : (string) $key;
			$links[] = '<a href="' . esc_url( WPCPM_Institution_Talks::url( (string) $key ) ) . '">' . esc_html( $named ) . '</a>';
		}

		if ( $matched ) {
			/* translators: %s: the names of the leads, each a link to its page, as a list. */
			$sentence = esc_html__( 'Also in Partnerships under this name or this address: %s. A lead\'s notes do not move by themselves: copy what matters to the institution\'s Partnership card.', 'wpcredits-program-manager' );
		} elseif ( count( $leads ) > 1 ) {
			/* translators: %s: the names of the leads, each a link to its page, as a list. */
			$sentence = esc_html__( 'Leads in Partnerships carry this name or this address: %s. Make the right one an institution before you approve, so its notes come with it. Approving then adopts that institution.', 'wpcredits-program-manager' );
		} elseif ( '' !== (string) ( reset( $leads )['closed'] ?? '' ) ) {
			/* translators: %s: the lead's name, a link to its page. */
			$sentence = esc_html__( 'A closed lead in Partnerships carries this name or this address: %s. Reopen it and make it an institution before you approve, so its notes come with it. Approving then adopts that institution.', 'wpcredits-program-manager' );
		} else {
			/* translators: %s: the lead's name, a link to its page. */
			$sentence = esc_html__( 'A lead in Partnerships carries this name or this address: %s. Make it an institution before you approve, so its notes come with it. Approving then adopts that institution.', 'wpcredits-program-manager' );
		}

		return '<p>' . sprintf( $sentence, wp_sprintf_l( '%l', $links ) ) . '</p>';
	}

	/**
	 * Ask the base what it holds under this name or this address.
	 *
	 * `TRIM(LOWER({Name}))` on the field side because ten names in the table end in a space
	 * and the base is the side this code does not hold; the needle is lowered here. The
	 * address half goes through `formula_in()` with its `LOWER()` flag, which is what that
	 * flag is for.
	 *
	 * Once the site keeps the record (`WPCPM_Institutions_Index::on_site()`, release 2), the base is not
	 * asked: the index is the record, and `WPCPM_Institutions_Index::matching()` holds the same rule.
	 *
	 * @param string $name  The institution name as applied under.
	 * @param string $email The address as applied under.
	 * @return array[]|WP_Error Matches: `record_id`, `name`, `stage`.
	 */
	private static function duplicate_search( $name, $email ) {
		if ( WPCPM_Institutions_Index::on_site() ) {
			$matches = array();

			foreach ( WPCPM_Institutions_Index::matching( (string) $name, (string) $email ) as $record_id => $row ) {
				$matches[] = array(
					'record_id'     => (string) $record_id,
					'name'          => isset( $row['name'] ) ? trim( (string) $row['name'] ) : '',
					'stage'         => isset( $row['stage'] ) ? trim( (string) $row['stage'] ) : '',
					'contact_email' => isset( $row['contact_email'] ) && is_scalar( $row['contact_email'] ) ? trim( (string) $row['contact_email'] ) : '',
				);
			}

			return $matches;
		}

		$airtable = new WPCPM_Airtable();
		$columns  = WPCPM_Institutions_Sync::fields();
		$settings = WPCPM_Settings::get();
		$tests    = array();

		if ( '' !== trim( (string) $name ) ) {
			$tests[] = sprintf(
				'TRIM(LOWER({%1$s})) = %2$s',
				str_replace( array( '\\', '}' ), array( '\\\\', '\\}' ), $columns['name'] ),
				self::formula_literal( self::lower( $name ) )
			);
		}

		$by_email = $airtable->formula_in( $columns['contact_email'], array( (string) $email ), true );

		if ( '' !== $by_email ) {
			$tests[] = $by_email;
		}

		if ( empty( $tests ) ) {
			return array();
		}

		$page = $airtable->fetch_page(
			isset( $settings['institutions_table'] ) ? (string) $settings['institutions_table'] : '',
			array(
				'formula' => 1 === count( $tests ) ? $tests[0] : 'OR(' . implode( ', ', $tests ) . ')',
				'fields'  => array( $columns['name'], $columns['contact_email'], $columns['stage'] ),
			)
		);

		if ( is_wp_error( $page ) ) {
			return $page;
		}

		$matches = array();

		foreach ( $page['records'] as $record ) {
			$record_id = isset( $record['id'] ) ? trim( (string) $record['id'] ) : '';

			if ( ! WPCPM_Mentors_Sync::is_record_id( $record_id ) ) {
				continue;
			}

			$cells = isset( $record['fields'] ) && is_array( $record['fields'] ) ? $record['fields'] : array();

			$matches[] = array(
				'record_id'     => $record_id,
				'name'          => trim( WPCPM_Airtable::flatten( isset( $cells[ $columns['name'] ] ) ? $cells[ $columns['name'] ] : '' ) ),
				'stage'         => trim( WPCPM_Airtable::flatten( isset( $cells[ $columns['stage'] ] ) ? $cells[ $columns['stage'] ] : '' ) ),
				'contact_email' => trim( WPCPM_Airtable::flatten( isset( $cells[ $columns['contact_email'] ] ) ? $cells[ $columns['contact_email'] ] : '' ) ),
			);
		}

		return $matches;
	}

	/**
	 * A string literal for an Airtable formula.
	 *
	 * `WPCPM_Airtable::formula_in()` builds its own and keeps its quoting private; this is
	 * the one formula in the plugin that is not a list of equalities, so it quotes its own
	 * needle the same way.
	 *
	 * @param string $value The value.
	 * @return string
	 */
	private static function formula_literal( $value ) {
		return "'" . str_replace( array( '\\', "'" ), array( '\\\\', "\\'" ), (string) $value ) . "'";
	}

	/**
	 * On the Administrator Dashboard, the decisions on an application; on this screen, what stays
	 * here and where the rest is decided.
	 *
	 * The decisions on an open application are the Administrator Dashboard's, a decision's one
	 * home, for every application its card lists: it passes its return and gets every form the
	 * state allows. Which forms appear is the state's answer and the handlers ask it again: a form
	 * nobody may post is a courtesy that saves a reader a refusal, never the check itself.
	 *
	 * The card lists the decided ones too, in pages, so the record-keeping on a closed one is there as well: Put back in
	 * the queue and Delete for good on a rejected or spam one, Delete for good on an approved one. This screen draws the
	 * same for one application opened by its address (`render_application_here()`), while it is still in wp-admin
	 * (`WPCPM_Admin_Redirects::institutions_moved()`).
	 *
	 * Public since 1.92.0 for the Administrator Dashboard, which draws the same queue.
	 *
	 * @param WP_Post $post   The application.
	 * @param string  $state  Its state.
	 * @param string  $return WPCPM_Return::DASHBOARD on the Administrator Dashboard, the one return
	 *                        that gets the decisions on every open application; anything else, '' or
	 *                        WPCPM_Return::ADMIN, is this screen, as `WPCPM_Return::field()` reads it.
	 */
	public function render_application_actions( WP_Post $post, $state, $return = '' ) {
		$name = trim( (string) $post->post_title );
		$name = '' !== $name ? $name : self::application_reference( $post );

		if ( WPCPM_Return::DASHBOARD !== (string) $return ) {
			$this->render_application_here( $post, (string) $state, $name );

			return;
		}

		// The Administrator Dashboard, on the shared parts: one Decide area holding every decision the state
		// allows (design 2.6, 4.1), under its own heading, "Decide".
		$this->render_decide_area( $post, (string) $state, $name, (string) $return );
	}

	/**
	 * Every decision the state allows on one application, as one Decide area (`WPCPM_UI::decide()`, design
	 * 2.6), drawn on the Administrator Dashboard.
	 *
	 * The decisions are the ones the forms below draw, in the same order and posting the same fields: each
	 * `render_decision_form()` hands its decision to the area instead of printing a form. A decision with no
	 * note acts from the row with the question it asks today; Ask a question and Reject open a panel, which
	 * is printed open when the last press left typing or a refusal for this application's box. The area's
	 * id and the boxes' ids carry the application's ID, so two applications on one card repeat none.
	 *
	 * @param WP_Post $post  The application.
	 * @param string  $state Its state.
	 * @param string  $name  Its name as the confirms print it.
	 * @param string  $where WPCPM_Return::DASHBOARD.
	 */
	private function render_decide_area( WP_Post $post, $state, $name, $where ) {
		self::render_half_done_mark( (int) $post->ID, $where );

		$this->decide_into = array();

		try {
			if ( in_array( $state, self::open_states(), true ) ) {
				$this->render_open_decisions( $post, $name, $where );
			}

			if ( in_array( $state, self::reopen_states(), true ) ) {
				$this->render_reopen_form( $post, $where );
			}

			if ( in_array( $state, self::purgeable_states(), true ) ) {
				$this->render_purge_form( $post, $name, $where );
			}

			$decisions = $this->decided();
		} finally {
			$this->decide_into = null;
		}

		if ( empty( $decisions ) ) {
			return;
		}

		// One panel opens on load, and a box the last press refused outranks one that only kept its typing:
		// the sentence beside it is what the reader came back to.
		$refusal = in_array( true, array_column( $decisions, 'refused' ), true );

		foreach ( $decisions as $i => $decision ) {
			if ( $refusal && empty( $decision['refused'] ) ) {
				$decisions[ $i ]['open'] = false;
			}
		}

		$area = WPCPM_UI::decide(
			array(
				'id'        => 'wpcpm-decide-app-' . (int) $post->ID,
				'level'     => 'h5',
				'says'      => self::decide_says( $post, (string) $state, array_column( $decisions, 'key' ) ),
				// One asked a question waits on the applicant, as its row says, unless its approval stopped halfway.
				'waits'     => in_array( $state, self::open_states(), true ) && ( WPCPM_Institution_Application::STATE_INFO !== $state || self::half_done( (int) $post->ID ) ),
				'decisions' => $decisions,
			)
		);

		echo $area; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::decide(); the hidden inputs in decision()'s callable.
	}

	/**
	 * Who gets an email from the buttons that act at once, printed over them. Ask a question and Reject open a panel,
	 * which says its own; Send the confirmation link again says it in its words.
	 *
	 * The sentences follow the handlers: Approve queues the link to set a password, once for one account
	 * (`WPCPM_Institution_Approval::account()`), and is refused until the address is confirmed; Undo the approval,
	 * Reject as spam and Delete for good send nothing; Put back in the queue sends the acknowledgement it is owed
	 * (`handle_reopen()`), and nothing otherwise.
	 *
	 * @param WP_Post  $post  The application.
	 * @param string   $state Its state.
	 * @param string[] $keys  The decisions drawn, by their keys in `decision()`.
	 * @return string
	 */
	private static function decide_says( WP_Post $post, $state, array $keys ) {
		if ( ! is_email( self::application_email( $post ) ) ) {
			return __( 'This application has no email address the site can write to, so nobody is emailed.', 'wpcredits-program-manager' );
		}

		if ( in_array( $state, self::open_states(), true ) ) {
			$reopen = in_array( 'reopen', $keys, true );
			$spam   = $reopen ? __( 'Reject as spam and Put back in the queue email nobody.', 'wpcredits-program-manager' ) : __( 'Reject as spam emails nobody.', 'wpcredits-program-manager' );

			if ( self::only_undo( (int) $post->ID ) ) {
				return __( 'Undo the approval emails nobody.', 'wpcredits-program-manager' );
			}

			if ( ! in_array( 'approve', $keys, true ) ) {
				return $spam;
			}

			if ( ! self::address_confirmed( $post ) ) {
				return __( 'Approve works once the applicant has confirmed their address, and then emails them a link to set a password.', 'wpcredits-program-manager' ) . ' ' . $spam;
			}

			if ( self::half_done( (int) $post->ID ) ) {
				return __( 'Approve emails the applicant a link to set a password, unless the earlier press already did.', 'wpcredits-program-manager' ) . ' ' . $spam;
			}

			return __( 'Approve emails the applicant a link to set a password.', 'wpcredits-program-manager' ) . ' ' . $spam;
		}

		$delete = __( 'Delete for good emails nobody.', 'wpcredits-program-manager' );

		if ( ! in_array( 'reopen', $keys, true ) ) {
			return $delete;
		}

		return self::owed_acknowledgement( $post, $state )
			? __( 'Put back in the queue emails the applicant the link that confirms their address.', 'wpcredits-program-manager' ) . ' ' . $delete
			: __( 'Put back in the queue and Delete for good email nobody.', 'wpcredits-program-manager' );
	}

	/**
	 * Whether Put back in the queue sends an application the acknowledgement with its link: one filed as spam that never
	 * had it, with an address to send it to (`handle_reopen()`).
	 *
	 * @param WP_Post $post  The application.
	 * @param string  $state Its state.
	 * @return bool
	 */
	private static function owed_acknowledgement( WP_Post $post, $state ) {
		return WPCPM_Institution_Application::STATE_SPAM === $state && ! self::acknowledged( $post ) && is_email( self::application_email( $post ) );
	}

	/**
	 * The decisions handed on since `render_decide_area()` began collecting them, taken: collecting stops.
	 *
	 * @return array[]
	 */
	private function decided() {
		$taken             = is_array( $this->decide_into ) ? $this->decide_into : array();
		$this->decide_into = null;

		return $taken;
	}

	/**
	 * One decision as `WPCPM_UI::decide()` takes it, from the arguments `render_decision_form()` draws its form
	 * with: the same hidden fields under the same nonce, the same box under the same name (its id the field's
	 * name and the application's ID), and the same question before it posts.
	 *
	 * @param WP_Post $post The application.
	 * @param array   $args `render_decision_form()`'s, merged with its defaults.
	 * @return array
	 */
	private function decision( WP_Post $post, array $args ) {
		$keys    = array(
			self::ACTION_RESEND_LINK => 'resend',
			self::ACTION_APPROVE     => 'approve',
			self::ACTION_INFO        => 'info',
			self::ACTION_REJECT      => 'reject',
			self::ACTION_SPAM        => 'spam',
			self::ACTION_REOPEN      => 'reopen',
			self::ACTION_PURGE       => 'purge',
		);
		$fields  = '';
		$open    = false;
		$refused = false;

		if ( '' !== $args['field'] ) {
			$problem = $this->box_problem( $post, $args['kept'], (array) $args['refused'] );

			// On the parts, a box holding typing is the refused one only when its form is the last one kept: another
			// application's box may hold typing an earlier press kept, which no page drew, and the outcome names no
			// application (`WPCPM_Typed_Text::is_last()`). Asked here, not in `box_problem()`, which today's forms
			// read too.
			if ( '' !== $problem && is_string( $args['kept'] ) && ! WPCPM_Typed_Text::is_last( (string) $args['form'] ) ) {
				$problem = '';
			}

			// Required or Optional in words alone: today's boxes carry no `required`, so the browser refuses nothing new.
			$fields = WPCPM_UI::field(
				array(
					'id'            => $args['field'] . '-' . (int) $post->ID,
					'name'          => $args['field'],
					'label'         => (string) $args['note_label'],
					'hint'          => (string) $args['note_hint'],
					'type'          => 'textarea',
					'rows'          => 4,
					'value'         => is_string( $args['kept'] ) ? $args['kept'] : '',
					'need'          => (string) $args['need'],
					'required_attr' => false,
					'attrs'         => array( 'maxlength' => self::MAX_NOTE ),
					'problem'       => $problem,
				)
			);
			// Opened on load where the box holds what the last press kept, or says why it was refused.
			$open    = is_string( $args['kept'] ) || '' !== $problem;
			$refused = '' !== $problem;

			// The card's message, the refusal sentence, leads to this box (follow-up round of Task 10).
			if ( $refused && class_exists( 'WPCPM_Dashboard_Card' ) ) {
				WPCPM_Dashboard_Card::lead_to( $args['field'] . '-' . (int) $post->ID );
			}
		}

		$opener = (string) $args['opener'];

		return array(
			'key'           => isset( $keys[ $args['action'] ] ) ? $keys[ $args['action'] ] : (string) $args['action'],
			'label'         => '' !== $opener ? $opener : (string) $args['label'],
			'confirm_label' => '' !== $opener ? (string) $args['label'] : (string) $args['confirm_label'],
			'kind'          => (string) $args['kind'],
			// No class: the old form's `wpcpm-app-action` is styled by the old screens, and the area's row lays
			// its forms out itself. The guard against a second press is the form's, as today.
			'form_attrs'    => array(
				'method'          => 'post',
				'action'          => admin_url( 'admin-post.php' ),
				'data-wpcpm-once' => true,
				'data-wpcpm-busy' => __( 'Working', 'wpcredits-program-manager' ),
			),
			'hidden'        => static function () use ( $post, $args ) {
				echo WPCPM_UI::nonce( $args['action'] . '_' . (int) $post->ID ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::nonce().
				printf( '<input type="hidden" name="action" value="%s" />', esc_attr( $args['action'] ) );
				printf( '<input type="hidden" name="%1$s" value="%2$d" />', esc_attr( self::FIELD_APPLICATION ), (int) $post->ID );

				if ( class_exists( 'WPCPM_Return' ) ) {
					WPCPM_Return::field( (string) $args['return'], 'applications', (int) $post->ID );
				}
			},
			// Who is emailed, before the button that does it.
			'fields'        => ( '' !== $args['says'] ? WPCPM_UI::intro( (string) $args['says'] ) : '' ) . $fields,
			'confirm'       => (string) $args['confirm'],
			'open'          => $open,
			// Read by render_decide_area() alone, which lets a refusal outrank kept typing; decide() ignores it.
			'refused'       => $refused,
		);
	}

	/**
	 * An opened application on this screen: under a heading, what is done here and where the rest
	 * is decided, by its state.
	 *
	 * A closed application's record-keeping is drawn here as on the Administrator Dashboard's list of decided ones: a
	 * rejected or spam one keeps Put back in the queue and Delete for good, an approved one Delete for good alone.
	 *
	 * An open application the dashboard's applications card lists is decided there, linked to its
	 * own item on the card, and the sentence says so. The card lists the oldest
	 * `WPCPM_Administrators_Cards::LIMIT` open applications, read from that class because it is the
	 * number the card cuts at, so one opened by its address while that many older ones wait is on no
	 * card at all: it is decided here, with the four decisions the card draws, under the sentence
	 * that says why, and each press comes back to the queue, which prints its outcome, but for a
	 * question or a Reject refused for its own words, which comes back to this opened application,
	 * where its box gives back what was typed (`back_to_application()`). None of that needs the
	 * dashboard's page, so it keeps them while the page is missing too, as a closed one keeps its
	 * record-keeping. Its place is one read of the open IDs, oldest first, which is cheap on a view
	 * of one application. An application in a state no decision writes is on no list, so it is told
	 * only where applications are decided, with the way there. While the dashboard's page is missing
	 * there is no card to speak of for the rest, and the sentence its class keeps for that stands in
	 * the link's place.
	 *
	 * @param WP_Post $post  The application.
	 * @param string  $state Its state.
	 * @param string  $name  Its name as the confirms print it.
	 */
	private function render_application_here( WP_Post $post, $state, $name ) {
		echo '<h3>' . esc_html__( 'Where it is decided', 'wpcredits-program-manager' ) . '</h3>';

		self::render_half_done_mark( (int) $post->ID, '' );

		if ( WPCPM_Institution_Application::STATE_APPROVED === $state ) {
			echo '<p>' . esc_html__( 'It is approved, so nothing is left to decide on it, and the Administrator Dashboard, where applications are decided, does not list it. Deleting it for good is record-keeping rather than a decision, so it is done here.', 'wpcredits-program-manager' ) . '</p>';

			$this->render_purge_form( $post, $name, '' );

			return;
		}

		if ( in_array( $state, array( WPCPM_Institution_Application::STATE_SPAM, WPCPM_Institution_Application::STATE_REJECTED ), true ) ) {
			printf(
				'<p>%s</p>',
				esc_html(
					sprintf(
						/* translators: %s: how many rejected or spam applications the Administrator Dashboard lists. */
						_n(
							'Putting it back in the queue and deleting it for good are done here: the Administrator Dashboard folds only the oldest %s rejected or spam application into its Institution applications card.',
							'Putting it back in the queue and deleting it for good are done here: the Administrator Dashboard folds only the oldest %s rejected or spam applications into its Institution applications card.',
							self::QUEUE_MAX,
							'wpcredits-program-manager'
						),
						number_format_i18n( self::QUEUE_MAX )
					)
				)
			);

			$this->render_reopen_form( $post, '' );
			$this->render_purge_form( $post, $name, '' );

			return;
		}

		$place  = array_search( (int) $post->ID, array_map( 'intval', (array) WPCPM_Institution_Application::application_ids( self::open_states() ) ), true );
		$window = (int) WPCPM_Administrators_Cards::LIMIT;

		if ( false !== $place && $place >= $window ) {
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

			$this->render_open_decisions( $post, $name, '' );

			return;
		}

		$said      = array( __( 'Applications are decided on the Administrator Dashboard.', 'wpcredits-program-manager' ) );
		$dashboard = WPCPM_Administrators_Dashboard::page_url();

		if ( '' === $dashboard ) {
			printf( '<p>%s</p>', esc_html( $said[0] ) );
			echo '<p class="wpcpm-warning">' . esc_html( WPCPM_Administrators_Dashboard::page_missing() ) . '</p>';

			return;
		}

		if ( false !== $place ) {
			$said[] = __( 'This one is listed in its Institution applications card, with every decision its state allows.', 'wpcredits-program-manager' );
		}

		printf( '<p>%s</p>', esc_html( implode( ' ', $said ) ) );

		// To its own item on the card, which carries the application's id, when the card lists it.
		WPCPM_Return::render_dashboard_link( 'applications', false !== $place ? 'wpcpm-application-' . (int) $post->ID : '' );
	}

	/**
	 * The four decisions on an open application, Approve, Send this question, Reject and Reject as
	 * spam, with Send the confirmation link again before them while the address is unconfirmed,
	 * drawn alike on both pages: on the Administrator Dashboard for every open application its
	 * applications card lists, and here for one past that card's window (`render_application_here()`).
	 *
	 * @param WP_Post $post  The application.
	 * @param string  $name  Its name as the confirms print it.
	 * @param string  $where WPCPM_Return::DASHBOARD when drawn on the Administrator Dashboard, else ''.
	 */
	private function render_open_decisions( WP_Post $post, $name, $where ) {
		$email     = self::application_email( $post );
		$confirmed = self::address_confirmed( $post );

		// With the setting on, a school the site already has: what the press would do with it
		// (`WPCPM_Institution_Approval::join_preview()`, the press's own verdict), alike on the Administrator
		// Dashboard's card and on this screen. A join it would refuse draws no Approve, the reason said in its place
		// (on the card by the line above the Decide area, here by a line of its own), and nothing of the row is its
		// primary; a join it would make says so in the question. With the setting off nothing is asked: neither page
		// makes a read of the base.
		$join    = WPCPM_Institutions_Index::on_site() ? WPCPM_Institution_Approval::join_preview( (int) $post->ID ) : null;
		$refused = is_array( $join ) && '' !== (string) $join['refusal'];

		// Approve waits on the link it carries, and is refused until the address is confirmed
		// (`app-unverified`): offered while the address is unconfirmed and there is an address to
		// send it to (1.123.26). Today's forms print it first. On the shared parts the Decide area
		// orders its row by kind, primary first, so the link is the row's primary while the address
		// is unconfirmed, and Approve a secondary until it is (controller's ruling, Task 16). On an application whose
		// join would be refused nothing is a step toward an approval, so the link, still the applicant's receipt, is a
		// secondary there, in the same place.
		if ( ! $confirmed && is_email( $email ) ) {
			$this->render_decision_form(
				$post,
				array(
					'return'  => (string) $where,
					'action'  => self::ACTION_RESEND_LINK,
					'label'   => __( 'Send the confirmation link again', 'wpcredits-program-manager' ),
					'kind'    => $refused ? 'secondary' : 'primary',
					'confirm' => sprintf(
						/* translators: %s: the contact email address on the application. */
						__( 'Email the acknowledgement to %s again, with the link that confirms the address?', 'wpcredits-program-manager' ),
						$email
					),
				)
			);
		}

		$address = '' !== $email ? $email : __( 'the address on the application', 'wpcredits-program-manager' );
		$confirm = sprintf(
			WPCPM_Institutions_Index::on_site()
				/* translators: 1: institution name, 2: contact email address. */
				? __( 'Create a record and a site account for %1$s, and email a password-set link to %2$s? The record cannot be removed afterward.', 'wpcredits-program-manager' )
				/* translators: 1: institution name, 2: contact email address. */
				: __( 'Create an Airtable record and a site account for %1$s, and email a password-set link to %2$s? The Airtable record cannot be removed from here.', 'wpcredits-program-manager' ),
			$name,
			$address
		);

		// For an approval begun earlier that cannot be finished, the mark says why and what to press; the advice to
		// ask or reject is for after the undoing.
		if ( $refused && WPCPM_Return::DASHBOARD !== (string) $where && empty( $join['begun'] ) ) {
			echo '<p>' . esc_html( (string) $join['reason'] ) . '</p>';
		}

		if ( is_array( $join ) && '' === (string) $join['refusal'] ) {
			$confirm = sprintf(
				/* translators: 1: the school's name as the applicant typed it, 2: the name of the school the site already has, 3: contact email address. */
				__( 'Join %1$s to the school the site already has, %2$s, and email a password-set link to %3$s?', 'wpcredits-program-manager' ),
				$name,
				'' !== (string) $join['name'] ? (string) $join['name'] : (string) $join['record'],
				$address
			);
		}

		// The one address the decisions print, and design spec 7.3 asks for it by name:
		// the next thing that happens is a password-set link being mailed, and "to the
		// address on the application" is not something a manager can check.
		// A half-done adoption the press can no longer finish: in the place of Approve, one secondary that posts the
		// same action, whose press undoes the join (`WPCPM_Institution_Approval::approve()`); the mark says why.
		if ( $refused && self::half_done( (int) $post->ID ) ) {
			$this->render_decision_form(
				$post,
				array(
					'return'  => (string) $where,
					'action'  => self::ACTION_APPROVE,
					'label'   => __( 'Undo the approval', 'wpcredits-program-manager' ),
					'kind'    => 'secondary',
					'confirm' => __( 'This approval was started earlier and can no longer be finished. Undo it and open the application again?', 'wpcredits-program-manager' ),
				)
			);
		}

		if ( ! $refused ) {
			$this->render_decision_form(
				$post,
				array(
					'return'  => (string) $where,
					'action'  => self::ACTION_APPROVE,
					'label'   => __( 'Approve', 'wpcredits-program-manager' ),
					'class'   => 'button button-primary',
					'kind'    => $confirmed ? 'primary' : 'secondary',
					'confirm' => $confirm,
				)
			);
		}

		// A refused question comes back as it was typed, in this application's box only.
		$this->render_decision_form(
			$post,
			array(
				'return'     => (string) $where,
				'action'     => self::ACTION_INFO,
				'label'      => __( 'Send this question', 'wpcredits-program-manager' ),
				'kind'       => 'secondary',
				'opener'     => __( 'Ask a question', 'wpcredits-program-manager' ),
				'field'      => 'wpcpm_question',
				'prompt'     => __( 'Ask the applicant something. It is sent as it is written, with your address to reply to.', 'wpcredits-program-manager' ),
				'note_label' => self::question_label(),
				'note_hint'  => __( 'It is sent as it is written, with your address to reply to.', 'wpcredits-program-manager' ),
				// Required in words on the parts: `handle_info()` refuses a question under MIN_NOTE characters, an
				// empty one included; the box stays without `required`, as today's (Task 18a).
				'need'       => 'required',
				'kept'       => WPCPM_Typed_Text::kept_box( WPCPM_Typed_Text::box_form( self::TYPED_QUESTION, $post->ID ), 'question' ),
				'form'       => WPCPM_Typed_Text::box_form( self::TYPED_QUESTION, $post->ID ),
				'refused'    => self::QUESTION_REFUSALS,
			)
		);

		// So does a refused reason.
		$this->render_decision_form(
			$post,
			array(
				'return'        => (string) $where,
				'action'        => self::ACTION_REJECT,
				'label'         => __( 'Reject', 'wpcredits-program-manager' ),
				'kind'          => 'danger',
				'confirm_label' => __( 'Reject the application', 'wpcredits-program-manager' ),
				// An application with no address is told of over the row (`decide_says()`).
				'says'          => is_email( $email ) ? __( 'The applicant gets a short email with no reason in it.', 'wpcredits-program-manager' ) : '',
				'field'         => 'wpcpm_reason',
				'prompt'        => __( 'Why, for the next Administrator who reads this. It is never sent to the applicant.', 'wpcredits-program-manager' ),
				'note_label'    => self::reason_label(),
				'note_hint'     => __( 'It is never sent to the applicant.', 'wpcredits-program-manager' ),
				// Optional in words on the parts: `handle_reject()` takes an empty reason (Task 18a).
				'need'          => 'optional',
				'kept'          => WPCPM_Typed_Text::kept_box( WPCPM_Typed_Text::box_form( self::TYPED_REASON, $post->ID ), 'reason' ),
				'form'          => WPCPM_Typed_Text::box_form( self::TYPED_REASON, $post->ID ),
				'refused'       => self::REASON_REFUSALS,
				'confirm'       => sprintf(
					/* translators: %s: institution name. */
					__( 'Reject the application from %s? They get a short acknowledgement with no reason in it, and your note stays on this site.', 'wpcredits-program-manager' ),
					$name
				),
			)
		);

		$this->render_decision_form(
			$post,
			array(
				'return'  => (string) $where,
				'action'  => self::ACTION_SPAM,
				'label'   => __( 'Reject as spam', 'wpcredits-program-manager' ),
				'kind'    => 'danger',
				'confirm' => sprintf(
					/* translators: %s: institution name. */
					__( 'Mark the application from %s as spam? Nothing at all is sent to the address on it.', 'wpcredits-program-manager' ),
					$name
				),
			)
		);
	}

	/**
	 * Put back in the queue, drawn alike on both pages: on the Administrator Dashboard for every
	 * state that may be reopened, and here for a rejected or spam application.
	 *
	 * @param WP_Post $post  The application.
	 * @param string  $where WPCPM_Return::DASHBOARD when drawn on the Administrator Dashboard, else ''.
	 */
	private function render_reopen_form( WP_Post $post, $where ) {
		$this->render_decision_form(
			$post,
			array(
				'return' => (string) $where,
				'action' => self::ACTION_REOPEN,
				'label'  => __( 'Put back in the queue', 'wpcredits-program-manager' ),
				'kind'   => 'secondary',
			)
		);
	}

	/**
	 * Delete for good, drawn alike on both pages, for a decided application of any kind.
	 *
	 * @param WP_Post $post  The application.
	 * @param string  $name  Its name as the confirm prints it.
	 * @param string  $where WPCPM_Return::DASHBOARD when drawn on the Administrator Dashboard, else ''.
	 */
	private function render_purge_form( WP_Post $post, $name, $where ) {
		$this->render_decision_form(
			$post,
			array(
				'return'  => (string) $where,
				'action'  => self::ACTION_PURGE,
				'label'   => __( 'Delete for good', 'wpcredits-program-manager' ),
				'kind'    => 'danger',
				'confirm' => sprintf(
					/* translators: %s: institution name. */
					__( 'Delete the application from %s for good? Every answer on it goes; only its reference and the date are kept. This cannot be undone.', 'wpcredits-program-manager' ),
					$name
				),
			)
		);
	}

	/**
	 * One decision's form.
	 *
	 * The nonce is keyed to the action and the application together, so a nonce harvested
	 * from one row's Reject cannot approve another's.
	 *
	 * Since 1.92.0, forms.js's double-submit guard yields to a canceled confirm: it checks
	 * `event.defaultPrevented` before anything else, so a manager who presses Cancel on one of
	 * these confirm-guarded forms is not left looking at a form stuck reading "Working".
	 *
	 * @param WP_Post $post The application.
	 * @param array   $args `return`, `action`, `label`, `class`, `confirm`, `field`, `prompt`, `need` (the
	 *                      parts' Required or Optional for the box, in words only; today's form prints none),
	 *                      `kept`: what a refusal of the form kept for its box, or null; `form`: the
	 *                      box's form, as `WPCPM_Typed_Text::box_form()` names it; and
	 *                      `refused`: the outcomes that refuse the box, which mark it when the last
	 *                      press left one for this application.
	 */
	private function render_decision_form( WP_Post $post, array $args ) {
		$args = array_merge(
			array(
				'return'  => '',
				'action'  => '',
				'label'   => '',
				'class'   => 'button',
				'confirm' => '',
				'field'   => '',
				'prompt'  => '',
				'kept'    => null,
				'form'    => '',
				'refused' => array(),
			),
			$args
		);

		// A Decide area is being built (the Administrator Dashboard on the shared parts): the decision goes to
		// it, with the words only the parts print, and this form is not drawn.
		if ( is_array( $this->decide_into ) ) {
			$this->decide_into[] = $this->decision(
				$post,
				array_merge(
					array(
						'kind'          => 'secondary',
						'opener'        => '',
						'confirm_label' => '',
						'says'          => '',
						'note_label'    => '',
						'note_hint'     => '',
						'need'          => '',
					),
					$args
				)
			);

			return;
		}

		$problem = '' !== $args['field'] ? $this->box_problem( $post, $args['kept'], (array) $args['refused'] ) : '';

		// The double-submit guard, forms.js, live on the Administrator Dashboard, which enqueues
		// it, and in wp-admin, where the admin class loads it on every plugin screen: two presses
		// of Approve made two accounts once, on another form that lacked it.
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
			WPCPM_Return::field( (string) $args['return'], 'applications', (int) $post->ID );
		}

		if ( '' !== $args['field'] ) {
			printf(
				'<p><label for="%1$s">%2$s</label><br /><textarea class="large-text" id="%1$s" name="%1$s" rows="4" maxlength="%3$d"%5$s>%4$s</textarea></p>',
				esc_attr( $args['field'] ),
				esc_html( $args['prompt'] ),
				(int) self::MAX_NOTE,
				// The parser drops one line feed right after the opening tag, so a kept typing that
				// begins with a line break keeps it.
				is_string( $args['kept'] ) ? "\n" . esc_textarea( $args['kept'] ) : '',
				WPCPM_Form_Errors::attrs( (string) $args['field'], $problem ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built with esc_attr() in WPCPM_Form_Errors.
			);

			echo WPCPM_Form_Errors::problem( (string) $args['field'], $problem ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Form_Errors.
		}

		printf(
			'<p><button type="submit" class="%1$s">%2$s</button></p>',
			esc_attr( $args['class'] ),
			esc_html( $args['label'] )
		);
		echo '</form>';
	}

	/**
	 * The sentence a refused box says beside itself, or '' when it was not refused (1.123.58).
	 *
	 * The press left its outcome on this screen's channel, and the box is the refused one when the
	 * outcome is one of its own refusals and the application is the one the press was made for: the
	 * application opened on this screen, or the one whose typing the box got back. Read from the
	 * channel's memo, which the notice above the tabs reads too, so the sentence is the one it prints.
	 *
	 * @param WP_Post     $post    The application.
	 * @param string|null $kept    What a refusal kept for the box, or null.
	 * @param string[]    $refused The outcomes that refuse this box.
	 * @return string
	 */
	private function box_problem( WP_Post $post, $kept, array $refused ) {
		$status = WPCPM_Flash::take( $this->flash_key() );

		if ( ! is_string( $status ) || ! in_array( $status, $refused, true ) ) {
			return '';
		}

		if ( ! is_string( $kept ) && WPCPM_Request::id( self::ARG_APPLICATION ) !== (int) $post->ID ) {
			return '';
		}

		$messages = self::queue_messages();

		return isset( $messages[ $status ][1] ) ? (string) $messages[ $status ][1] : '';
	}

	/**
	 * The pipeline: every institution record, grouped by stage, the four stages a record is set aside
	 * at folded under the others.
	 *
	 * Every count the card prints is over `counted_rows()`: its total, the counts above the line and
	 * the agreement gap, as the tab's member, routing and consent counts are. A manager reads the
	 * total as the partnerships in play, and the SPAM, Not Moving Forward and Revisit Later records
	 * in it said otherwise. The four `UNCOUNTED_STAGES` are still listed, after the line "Not counted
	 * above", each a closed fold with its own count, in the order the index groups them
	 * (`by_stage()`), and a stage stored with a space around it folds with the stage it names. A stage's
	 * count and a fold's leave test institutions out, while their tables list them, marked.
	 *
	 * Each name opens the institution's page, and the field above the groups finds any record
	 * whatever its stage (`render_pipeline_find()`). Both need the Institution Dashboard's page, read
	 * once here: without it the names print plain and the field is not drawn.
	 *
	 * @param array  $index  The pipeline index, from `WPCPM_Institutions_Index::read()`.
	 * @param string $filter The `wpcpm_filter` argument, already sanitized.
	 * @param array  $gaps   The membership counts, from `membership_gaps()` over the counted rows.
	 */
	private function render_pipeline( array $index, $filter, array $gaps ) {
		$rows      = isset( $index['rows'] ) && is_array( $index['rows'] ) ? $index['rows'] : array();
		$read      = isset( $index['read'] ) ? (int) $index['read'] : 0;
		$counted   = self::counted_rows( $rows );
		$page      = (string) $this->dashboard_url();
		$summaries = array();

		// The test institutions' record IDs as a set, read once: each stage's count and the agreement gap's
		// leave them out, and every list still draws them (marked, by `render_pipeline_row()`).
		$tests = array_fill_keys( WPCPM_Test_Institutions::test_ids(), true );

		foreach ( $rows as $record_id => $row ) {
			$summaries[ $record_id ] = WPCPM_Institution_Agreement::summary( $record_id );
		}

		// Listed: every Confirmed row at a counted stage, a test institution's too (Ruling G2); counted: the real ones.
		$gap       = self::agreement_gap( self::at_counted_stage( $rows ), $summaries );
		$gap_count = count( array_diff_key( $gap, $tests ) );

		echo '<div class="wpcpm-card">';
		printf(
			'<h2>%1$s <span class="wpcpm-count">%2$s</span></h2>',
			esc_html__( 'Pipeline', 'wpcredits-program-manager' ),
			esc_html( number_format_i18n( count( $counted ) ) )
		);

		$this->read_line( $read, __( 'Pipeline index', 'wpcredits-program-manager' ) );

		if ( empty( $rows ) ) {
			echo '<p>' . esc_html(
				WPCPM_Institutions_Index::on_site()
					? __( 'No institutions yet. One is added when an application is approved or a lead becomes an institution.', 'wpcredits-program-manager' )
					: __( 'No institution records yet. Run a sync to read them.', 'wpcredits-program-manager' )
			) . '</p>';
			echo '</div>';

			return;
		}

		if ( self::FILTER_GAP === $filter ) {
			printf(
				'<p class="wpcpm-inst-gap">%1$s <a href="%2$s">%3$s</a></p>',
				esc_html(
					sprintf(
						/* translators: %s: number of institutions. */
						_n(
							'Showing the %s Confirmed institution with no agreement recorded.',
							'Showing the %s Confirmed institutions with no agreement recorded.',
							$gap_count,
							'wpcredits-program-manager'
						),
						number_format_i18n( $gap_count )
					)
				),
				esc_url( $this->tab_url( 'pipeline' ) ),
				esc_html__( 'Show every stage', 'wpcredits-program-manager' )
			);
		} else {
			printf(
				'<p class="wpcpm-inst-gap"><a href="%1$s">%2$s <span class="wpcpm-count">%3$s</span></a></p>',
				esc_url( add_query_arg( 'wpcpm_filter', self::FILTER_GAP, $this->tab_url( 'pipeline' ) ) ),
				esc_html__( 'Confirmed with no agreement recorded', 'wpcredits-program-manager' ),
				esc_html( number_format_i18n( $gap_count ) )
			);
		}

		$this->render_member_gap( $gaps, $read );
		$this->render_routing_gaps( $counted );
		$this->render_pipeline_find( $rows, $page );

		$groups = array();
		$folded = array();

		if ( self::FILTER_GAP === $filter ) {
			$groups = array( 'Confirmed' => $gap );
		} else {
			foreach ( WPCPM_Institutions_Index::by_stage() as $stage => $group ) {
				$trimmed = trim( (string) $stage );

				if ( in_array( $trimmed, self::UNCOUNTED_STAGES, true ) ) {
					$folded[ $trimmed ] = ( isset( $folded[ $trimmed ] ) ? $folded[ $trimmed ] : array() ) + $group;
				} else {
					$groups[ $stage ] = $group;
				}
			}
		}

		foreach ( $groups as $stage => $group ) {
			if ( empty( $group ) ) {
				continue;
			}

			// A test institution is counted nowhere, and that holds for both figures on this
			// line: they are read over the stage's real institutions, while every institution
			// at the stage, test ones included, is still listed below it and marked.
			$real = array_diff_key( $group, $tests );

			// WPCredits#259: the stage's own line says how many of its institutions have
			// students on the program now, so the figure a manager reports monthly is read
			// from the screen rather than counted by hand.
			$running = 0;

			foreach ( $real as $one ) {
				$one_id = is_array( $one ) && isset( $one['record_id'] ) ? (string) $one['record_id'] : '';

				if ( '' !== trim( $one_id ) && WPCPM_Roster_Index::current_count( $one_id ) > 0 ) {
					++$running;
				}
			}

			printf(
				'<h3 class="wpcpm-inst-stage">%1$s <span class="wpcpm-count">%2$s</span>%3$s</h3>',
				esc_html( self::stage_label( $stage ) ),
				esc_html( number_format_i18n( count( $real ) ) ),
				$running > 0
					? sprintf(
						' <span class="wpcpm-inst-stage__students">%s</span>',
						esc_html(
							sprintf(
								/* translators: %s: a number of institutions. */
								_n( '%s with students now', '%s with students now', $running, 'wpcredits-program-manager' ),
								number_format_i18n( $running )
							)
						)
					)
					: ''
			);

			$this->render_pipeline_table( $group, $summaries, $page );
		}

		$folded = array_filter( $folded );

		if ( ! empty( $folded ) ) {
			printf( '<h3 class="wpcpm-inst-uncounted">%s</h3>', esc_html__( 'Not counted above', 'wpcredits-program-manager' ) );

			foreach ( $folded as $stage => $group ) {
				printf(
					'<details class="wpcpm-inst-folded"><summary>%1$s <span class="wpcpm-count">%2$s</span></summary>',
					esc_html( self::stage_label( $stage ) ),
					esc_html( number_format_i18n( count( array_diff_key( $group, $tests ) ) ) )
				);

				$this->render_pipeline_table( $group, $summaries, $page );

				echo '</details>';
			}
		}

		echo '</div>';
	}

	/**
	 * One stage's table in the pipeline, counted or folded: the same columns either way.
	 *
	 * @param array  $group     The stage's index rows.
	 * @param array  $summaries Agreement summaries keyed by record ID, read once for the card.
	 * @param string $page      The Institution Dashboard's address, or '' when it is not published.
	 */
	private function render_pipeline_table( array $group, array $summaries, $page ) {
		echo '<table class="widefat striped wpcpm-list wpcpm-inst-table"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Institution', 'wpcredits-program-manager' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Country', 'wpcredits-program-manager' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'City', 'wpcredits-program-manager' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Contact', 'wpcredits-program-manager' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Consent', 'wpcredits-program-manager' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Created', 'wpcredits-program-manager' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Agreement', 'wpcredits-program-manager' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $group as $row ) {
			$record_id = isset( $row['record_id'] ) ? (string) $row['record_id'] : '';
			$summary   = isset( $summaries[ $record_id ] ) ? $summaries[ $record_id ] : WPCPM_Institution_Agreement::summary( $record_id );

			$this->render_pipeline_row( $row, $summary, $page );
		}

		echo '</tbody></table>';
	}

	/**
	 * Find an institution: one field over every record the index holds, whatever its stage, that
	 * opens the institution's page, the address its name in the list links to.
	 *
	 * The one field for a long list (`WPCPM_Dashboards::render_combo()`), so it drops down, takes
	 * typing and narrows; without the script the plain select, sorted as the Viewing as lists are, and
	 * the button still work. Each entry reads "Name, City (Stage)", trimmed, the city or the stage left
	 * out where the record has none, because a hundred names include some alike and the city and stage
	 * tell them apart. A record with no name is listed by its record ID, as the Viewing as switcher
	 * lists it.
	 *
	 * A GET form drops the query of the address it is sent to, so an Institution Dashboard addressed
	 * by its query, as a site without pretty permalinks addresses it, gets each argument back in a
	 * hidden field. Not drawn when the page is not published: there would be nowhere to go.
	 *
	 * @param array  $rows Every index row.
	 * @param string $page The Institution Dashboard's address, or '' when it is not published.
	 */
	private function render_pipeline_find( array $rows, $page ) {
		if ( '' === (string) $page ) {
			return;
		}

		$options = array();

		foreach ( $rows as $key => $row ) {
			if ( ! is_array( $row ) || '' === trim( (string) $key ) ) {
				continue;
			}

			// The label is judged by the name the row holds, which reads nothing: a row with no name is no test.
			$record_id = trim( (string) $key );
			$name      = isset( $row['name'] ) ? trim( (string) $row['name'] ) : '';
			$name      = '' !== $name ? $name : $record_id;
			$city      = isset( $row['city'] ) ? trim( (string) $row['city'] ) : '';
			$stage     = isset( $row['stage'] ) ? trim( (string) $row['stage'] ) : '';
			$label     = WPCPM_Test_Institutions::label( $name, isset( $row['name'] ) ? trim( (string) $row['name'] ) : '' );
			$label     = '' !== $city ? sprintf( '%1$s, %2$s', $label, $city ) : $label;
			$label     = '' !== $stage ? sprintf( '%1$s (%2$s)', $label, $stage ) : $label;

			$options[ $record_id ] = $label;
		}

		// A to Z as the Viewing as switchers list names (`WPCPM_Dashboards::sort_switcher_options()`): by the
		// whole entry, "Name, City (Stage)", which is what a reader looks the record up by, and two entries
		// alike by their record IDs, so the list does not reshuffle between two reads.
		$options = WPCPM_Dashboards::sort_switcher_options( $options );

		printf( '<form method="get" action="%s" class="wpcpm-inst-find wpcpm-admin-picker">', esc_url( $page ) );

		$query = array();
		wp_parse_str( (string) wp_parse_url( $page, PHP_URL_QUERY ), $query );

		foreach ( $query as $key => $value ) {
			if ( is_scalar( $value ) && WPCPM_Institution_Roster::ARG_VIEW !== (string) $key ) {
				printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( (string) $key ), esc_attr( (string) $value ) );
			}
		}

		echo '<div class="wpcpm-admin-combo">';
		WPCPM_Dashboards::render_combo(
			array(
				'id'      => 'wpcpm-pipeline-find',
				// The roster's constant, as the Viewing as switcher's: it is what the page reads.
				'name'    => WPCPM_Institution_Roster::ARG_VIEW,
				// Opens on its placeholder, as the Reconciliation picker does: with a record first, the
				// script writes that record's name into the field and an untouched Open its page opens
				// it. An empty choice sends an empty `wpcpm_institution_view`, and the Institution
				// Dashboard shows its own default view.
				'options' => array( '' => __( 'Choose an institution', 'wpcredits-program-manager' ) ) + $options,
				'label'   => __( 'Find an institution', 'wpcredits-program-manager' ),
				'find'    => __( 'Find an institution', 'wpcredits-program-manager' ),
				'none'    => __( 'No institutions match that search.', 'wpcredits-program-manager' ),
			)
		);
		echo '</div>';

		printf( '<button type="submit" class="button">%s</button>', esc_html__( 'Open its page', 'wpcredits-program-manager' ) );
		echo '</form>';
	}

	/**
	 * An institution's name as the Institutions screen prints it: escaped, and linked to the
	 * institution's Institution Dashboard as an Administrator sees it (the page's address with
	 * `WPCPM_Institution_Roster::ARG_VIEW` set to the record ID), the address the Agreements tab's
	 * names open, without its panel anchor. Plain where the page is not published or the record has
	 * no ID, since there is nowhere to send the reader.
	 *
	 * @param string $name      The name as it is to read, unescaped.
	 * @param string $record_id Institutions record ID.
	 * @param string $page      The Institution Dashboard's address, from `dashboard_url()`, read once
	 *                          per draw, or '' when it is not published.
	 * @return string HTML.
	 */
	private static function institution_link( $name, $record_id, $page ) {
		if ( '' === (string) $page || '' === (string) $record_id ) {
			return esc_html( $name );
		}

		return sprintf(
			'<a href="%1$s">%2$s</a>',
			esc_url( add_query_arg( WPCPM_Institution_Roster::ARG_VIEW, (string) $record_id, (string) $page ) ),
			esc_html( $name )
		);
	}

	/**
	 * One institution's row in the pipeline.
	 *
	 * The name prints trimmed and the row says when the stored one was not: ten names in
	 * the base end in a space and two records have none, and a manager searching the grid
	 * for an institution by its printed name should know why the match is not exact. It opens
	 * the institution's page (`institution_link()`), "(no name)" included, since a record with no
	 * name has a page all the same.
	 *
	 * @param array  $row     An index row.
	 * @param array  $summary The institution's agreement summary.
	 * @param string $page    The Institution Dashboard's address, or '' when it is not published.
	 */
	private function render_pipeline_row( array $row, array $summary, $page ) {
		$name      = isset( $row['name'] ) ? (string) $row['name'] : '';
		$trimmed   = trim( $name );
		$record_id = isset( $row['record_id'] ) ? (string) $row['record_id'] : '';

		echo '<tr>';

		echo '<td class="wpcpm-inst-name">';

		if ( '' === $trimmed ) {
			printf(
				'<span class="wpcpm-inst-name__text wpcpm-inst-muted">%1$s</span> <span class="wpcpm-inst-mark wpcpm-inst-mark--empty" title="%2$s">%3$s</span>',
				self::institution_link( __( '(no name)', 'wpcredits-program-manager' ), $record_id, $page ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in institution_link(): the words, and the link around them.
				esc_attr( WPCPM_Institutions_Index::on_site() ? __( 'This institution has no name.', 'wpcredits-program-manager' ) : __( 'This record has no Name in Airtable.', 'wpcredits-program-manager' ) ),
				esc_html__( 'no name', 'wpcredits-program-manager' )
			);
		} else {
			printf(
				'<span class="wpcpm-inst-name__text">%s</span>',
				self::institution_link( $trimmed, $record_id, $page ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in institution_link(): the name, and the link around it.
			);

			// By the row's name, which reads nothing, for every row of a long list.
			echo WPCPM_Test_Institutions::mark( $trimmed ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mark() escapes its classes, title and word.

			if ( $name !== $trimmed ) {
				printf(
					' <span class="wpcpm-inst-mark wpcpm-inst-mark--space" title="%1$s">%2$s</span>',
					esc_attr( WPCPM_Institutions_Index::on_site() ? __( 'The name has whitespace around it; it prints trimmed here.', 'wpcredits-program-manager' ) : __( 'The Name in Airtable has whitespace around it; it prints trimmed here.', 'wpcredits-program-manager' ) ),
					esc_html__( 'whitespace', 'wpcredits-program-manager' )
				);
			}
		}

		// The derived status of WPCredits#259: an institution the program has confirmed and
		// that has students on the program now. Derived here and never stored, because the
		// site already knows both halves and a stage nobody maintains by hand is a stage that
		// goes stale. The count is the roster's own, so it reads as the school's dashboard
		// reads it.
		$students = '' !== trim( $record_id ) ? WPCPM_Roster_Index::current_count( $record_id ) : 0;

		if ( $students > 0 ) {
			printf(
				' <span class="wpcpm-inst-mark wpcpm-inst-mark--students" title="%1$s">%2$s</span>',
				esc_attr(
					sprintf(
						/* translators: %s: a number of students. */
						_n(
							'%s student is enrolled now, with or without a mentor assigned.',
							'%s students are enrolled now, with or without a mentor assigned.',
							$students,
							'wpcredits-program-manager'
						),
						number_format_i18n( $students )
					)
				),
				esc_html(
					sprintf(
						/* translators: %s: a number of students. */
						_n( '%s student now', '%s students now', $students, 'wpcredits-program-manager' ),
						number_format_i18n( $students )
					)
				)
			);
		}

		if ( ! empty( $row['record_id'] ) ) {
			printf( '<br /><code class="wpcpm-inst-record">%s</code>', esc_html( (string) $row['record_id'] ) );
		}

		echo '</td>';

		$country = isset( $row['country'] ) ? (string) $row['country'] : '';

		if ( '' === $country ) {
			printf( '<td><span class="wpcpm-inst-muted">%s</span></td>', esc_html__( 'no country', 'wpcredits-program-manager' ) );
		} else {
			$country_name = WPCPM_Countries::name_of( $country );

			if ( '' === $country_name ) {
				$country_name = isset( $row['country_name'] ) ? (string) $row['country_name'] : '';
			}

			echo '<td>';
			echo esc_html( '' !== $country_name ? $country_name : __( 'unknown country', 'wpcredits-program-manager' ) );

			if ( 0 === WPCPM_Institution_Areas::administrator_for( $country ) ) {
				printf(
					' <span class="wpcpm-inst-mark wpcpm-inst-mark--routing" title="%1$s">%2$s</span>',
					esc_attr__( 'No area of responsibility covers this country.', 'wpcredits-program-manager' ),
					esc_html__( 'no area', 'wpcredits-program-manager' )
				);
			}

			echo '</td>';
		}

		printf( '<td>%s</td>', esc_html( isset( $row['city'] ) ? (string) $row['city'] : '' ) );

		if ( ! empty( $row['contact_email'] ) ) {
			printf( '<td>%s</td>', esc_html__( 'email on record', 'wpcredits-program-manager' ) );
		} else {
			printf( '<td><span class="wpcpm-warning">%s</span></td>', esc_html__( 'no email', 'wpcredits-program-manager' ) );
		}

		printf(
			'<td>%s</td>',
			! empty( $row['consent'] ) ? esc_html__( 'yes', 'wpcredits-program-manager' ) : esc_html__( 'no', 'wpcredits-program-manager' )
		);

		printf( '<td>%s</td>', esc_html( isset( $row['created'] ) ? (string) $row['created'] : '' ) );

		printf(
			'<td class="wpcpm-inst-agreement%1$s">%2$s</td>',
			self::is_settled_summary( $summary ) ? ' wpcpm-inst-agreement--settled' : '',
			esc_html( self::describe_summary( $summary ) )
		);

		echo '</tr>';
	}

	/**
	 * Institutions nobody can act for, and the backstop count that is not shown yet.
	 *
	 * The design calls this "the one that pages a manager", so it prints inside the pipeline
	 * card where a manager looks first rather than among the reconciliation rows on the Sync
	 * and storage tab. An institution with no live member has nobody at the school who can see
	 * their own roster, upload their signed agreement, or answer for it.
	 *
	 * The third count the design asks for, invitations older than seven days, is a line and
	 * not a number: invitations expire on their own (WPCPM_Institution_Invite) and the pending
	 * ones are listed on the institution's own dashboard, so a count here would be a second
	 * place to watch the same thing.
	 *
	 * Under the count, where such an institution is given an account (`render_routes_in()`).
	 *
	 * @param array $gaps From `membership_gaps()`, over the institutions the tab counts
	 *                    (`counted_rows()`): a record set aside needs nobody to act for it.
	 * @param int   $read Unix time the pipeline index was read.
	 */
	private function render_member_gap( array $gaps, $read ) {
		printf(
			'<p class="wpcpm-inst-members">%1$s <span class="wpcpm-count">%2$s</span> <span class="wpcpm-inst-muted">%3$s</span></p>',
			esc_html__( 'Institutions with no live member', 'wpcredits-program-manager' ),
			esc_html( number_format_i18n( isset( $gaps['no_member'] ) ? (int) $gaps['no_member'] : 0 ) ),
			esc_html( self::membership_read_line( $read ) )
		);

		$this->render_routes_in(
			__( 'Nobody at an institution counted here can act for it on this site.', 'wpcredits-program-manager' ),
			__( 'Once one member is in, they can invite colleagues from their own dashboard.', 'wpcredits-program-manager' )
		);
		echo '<p class="description">' . esc_html__( 'Invitations older than seven days are not counted here: pending invitations are listed on the institution\'s own dashboard, where its members can resend or cancel them.', 'wpcredits-program-manager' ) . '</p>';
	}

	/**
	 * A description that names where an institution is given an account, the Accounts tab linked
	 * in it: printed under the two counts of who cannot act for an institution, the Pipeline's
	 * institutions with no live member and the reconciliation's contacts who are not members.
	 *
	 * One description in one place, since both cards send a manager to the same two controls: No
	 * account's Create account, for the Contact Email Airtable holds, and an institution's Manage
	 * members view, for anybody else. Both counts span every stage and the Accounts tab lists
	 * Confirmed institutions alone, so the words say which institutions those routes serve and how
	 * one at an earlier stage gets its first account: the approval of its application, or its
	 * reaching Confirmed.
	 *
	 * @param string $before What the card says before it, as text.
	 * @param string $after  What it says after it, as text, or '' for nothing.
	 */
	private function render_routes_in( $before, $after ) {
		printf(
			'<p class="description">%1$s %2$s%3$s</p>',
			esc_html( $before ),
			sprintf(
				/* translators: 1: opening link tag to the Accounts tab, 2: closing link tag. */
				esc_html__( 'For a Confirmed institution, give it an account on %1$sthe Accounts tab%2$s: create one for its Contact Email under No account, or add a person by name and address under Manage members. An institution at an earlier stage gets its first account when its application is approved, or, while "Make the first account of a Confirmed institution automatically" is ticked in Settings, once it is Confirmed with its agreement recorded.', 'wpcredits-program-manager' ),
				'<a href="' . esc_url( $this->tab_url( self::TAB_ACCOUNTS ) ) . '">',
				'</a>'
			),
			'' === $after ? '' : ' ' . esc_html( $after )
		);
	}

	/**
	 * Countries that institutions name and no area of responsibility gives an Administrator.
	 *
	 * A routing gap, never an error: an application from one of these countries is assigned to
	 * nobody, and every Administrator is told of it. Read
	 * from the index rows and the countries map, so the list is the countries institutions name
	 * and not the fifty-eight nobody has applied from. Since 1.123.29 the rows are the ones the
	 * Pipeline counts (`counted_rows()`): a country named only by a record set aside is no gap
	 * anybody has to close, and the row's own mark still says so in its fold.
	 *
	 * @param array $rows The counted index rows.
	 */
	private function render_routing_gaps( array $rows ) {
		$gaps      = array();
		$countries = WPCPM_Countries::read();
		$read      = isset( $countries['read'] ) ? (int) $countries['read'] : 0;
		$uncovered = WPCPM_Institution_Areas::gaps();

		foreach ( $rows as $row ) {
			$country = isset( $row['country'] ) ? (string) $row['country'] : '';
			$label   = '' === $country ? '' : WPCPM_Countries::name_of( $country );

			// A country the map holds is a gap when no area gives it an Administrator; one it does not hold
			// has none either, and is listed by the name the record carries.
			if ( '' === $country || ( '' !== $label && ! isset( $uncovered[ $country ] ) ) ) {
				continue;
			}

			if ( '' === $label ) {
				$label = isset( $row['country_name'] ) && '' !== (string) $row['country_name']
					? (string) $row['country_name']
					: $country;
			}

			$gaps[ $label ] = isset( $gaps[ $label ] ) ? $gaps[ $label ] + 1 : 1;
		}

		$this->read_line( $read, __( 'Countries map', 'wpcredits-program-manager' ) );

		if ( empty( $gaps ) ) {
			echo '<p>' . esc_html__( 'Every country an institution names has an Administrator.', 'wpcredits-program-manager' ) . '</p>';

			return;
		}

		ksort( $gaps );

		$parts = array();

		foreach ( $gaps as $label => $count ) {
			$parts[] = sprintf( '%1$s (%2$s)', $label, number_format_i18n( $count ) );
		}

		printf(
			'<p class="wpcpm-inst-routing">%1$s %2$s</p>',
			esc_html__( 'Countries named by institutions with no Administrator in the areas of responsibility:', 'wpcredits-program-manager' ),
			esc_html( implode( ', ', $parts ) )
		);
	}

	/**
	 * Agreements on file: the Confirmed institutions with no agreement recorded, each linked to the
	 * place its one agreement is recorded.
	 *
	 * Every Confirmed record whose agreement is not settled (`is_settled()`, the option the policy's
	 * gate reads). One option read per Confirmed record and no membership query: the No account
	 * view's reasons answer a narrower question, whether an account may be made, at up to two queries
	 * a record, and are asked on the Accounts tab alone. The stages are the index's, so the card says
	 * when the index was read, as every card that reads it does.
	 *
	 * **It records nothing itself.** Until 1.123.26 a form under the list marked every one of them
	 * signed in one press, with one Drive link and no date guard: the day-one migration's tool, from
	 * when every Confirmed institution had signed on paper before this site existed. That stopped
	 * being true the day the first application was approved here, and a press would have recorded as
	 * signed an institution that has signed nothing. Each name now opens that institution's
	 * Institution Dashboard at its Collaboration Agreement panel, where an Administrator records one
	 * agreement with the copy the program holds for it ("Record an agreement the program already
	 * holds", `WPCPM_Institution_Panel::on_file_form_parts()`). With the page missing there is
	 * nowhere to send the reader, and the names are printed plain.
	 *
	 * @param array $index The pipeline index, from `WPCPM_Institutions_Index::read()`.
	 */
	private function render_agreements_on_file( array $index ) {
		$rows    = isset( $index['rows'] ) && is_array( $index['rows'] ) ? $index['rows'] : array();
		$read    = isset( $index['read'] ) ? (int) $index['read'] : 0;
		$missing = array();

		foreach ( $rows as $record_id => $row ) {
			if ( ! isset( $row['stage'] ) || 'Confirmed' !== trim( (string) $row['stage'] ) || WPCPM_Institution_Agreement::is_settled( (string) $record_id ) ) {
				continue;
			}

			$missing[] = (string) $record_id;
		}

		echo '<div class="wpcpm-card">';
		echo '<h2>' . esc_html__( 'Agreements on file', 'wpcredits-program-manager' ) . '</h2>';

		$this->read_line( $read, __( 'Pipeline index', 'wpcredits-program-manager' ) );

		if ( empty( $missing ) ) {
			echo '<p>' . esc_html__( 'No Confirmed institution is waiting for its agreement to be recorded.', 'wpcredits-program-manager' ) . '</p>';
			echo '</div>';

			return;
		}

		// Every one is listed below, a test institution's marked; the sentence counts the real ones.
		$tests        = array_fill_keys( WPCPM_Test_Institutions::test_ids(), true );
		$real_missing = count( array_diff_key( array_flip( $missing ), $tests ) );

		printf(
			'<p>%s</p>',
			esc_html(
				sprintf(
					/* translators: %s: number of institutions. */
					_n( '%s Confirmed institution has no agreement recorded:', '%s Confirmed institutions have no agreement recorded:', $real_missing, 'wpcredits-program-manager' ),
					number_format_i18n( $real_missing )
				)
			)
		);

		$page = (string) $this->dashboard_url();

		echo '<ul class="wpcpm-notices wpcpm-inst-unrecorded">';

		foreach ( $missing as $record_id ) {
			$plain = self::institution_name( $record_id );
			$name  = esc_html( $plain );

			// The Agreement view, at the panel (`card_url()`), on the school's page.
			if ( '' !== $page ) {
				$name = sprintf(
					'<a href="%1$s">%2$s</a>',
					esc_url( WPCPM_Institutions_Dashboard::card_url( 'agreement', (string) $record_id, WPCPM_Institution_Panel::ANCHOR ) ),
					$name
				);
			}

			printf(
				'<li>%1$s%2$s <code class="wpcpm-inst-record">%3$s</code></li>',
				$name, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above: the name, and the link around it.
				WPCPM_Test_Institutions::mark( $plain ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mark() escapes its classes, title and word.
				esc_html( $record_id )
			);
		}

		echo '</ul>';

		echo '<p class="description">' . esc_html__( 'Record each one from its own page, with the signed copy the program holds.', 'wpcredits-program-manager' ) . '</p>';

		echo '</div>';
	}

	/**
	 * Agreements in force: every institution whose agreement stands, the one accepted on the site and
	 * the ones recorded on file alike, each with a folded form to revoke it.
	 *
	 * The rows are the institutions whose agreement summary is `accepted` or `on_file` (whatever the
	 * stage the base holds), by name without regard to case or accents. Until 1.123.29 the revoke
	 * handler (`WPCPM_Institution_Agreement::handle_revoke()`) had no button: this card is where an
	 * Administrator reaches it. The handler keeps its order of checks, and a press it refuses comes
	 * back to this tab with the fold open and the note as it was typed.
	 *
	 * On live every agreement on file is a document in state `accepted`, the same as one accepted on
	 * the site, so one form and one handler serve every row; the row says which it is.
	 *
	 * @param array $index The pipeline index, from `WPCPM_Institutions_Index::read()`.
	 */
	private function render_agreements_in_force( array $index ) {
		$rows = isset( $index['rows'] ) && is_array( $index['rows'] ) ? $index['rows'] : array();
		$read = isset( $index['read'] ) ? (int) $index['read'] : 0;
		$held = array();

		foreach ( $rows as $record_id => $row ) {
			$record_id = (string) $record_id;
			$summary   = WPCPM_Institution_Agreement::summary( $record_id );

			if ( ! self::is_settled_summary( $summary ) ) {
				continue;
			}

			$name = is_array( $row ) && isset( $row['name'] ) ? trim( (string) $row['name'] ) : '';

			$held[] = array(
				'id'      => $record_id,
				'name'    => '' !== $name ? $name : $record_id,
				'summary' => $summary,
			);
		}

		usort(
			$held,
			static function ( $a, $b ) {
				$order = strcasecmp( remove_accents( $a['name'] ), remove_accents( $b['name'] ) );

				return 0 !== $order ? $order : strcmp( $a['id'], $b['id'] );
			}
		);

		echo '<div class="wpcpm-card">';
		echo '<h2>' . esc_html__( 'Agreements in force', 'wpcredits-program-manager' ) . '</h2>';

		$this->read_line( $read, __( 'Pipeline index', 'wpcredits-program-manager' ) );

		if ( empty( $held ) ) {
			echo '<p>' . esc_html__( 'No institution has an agreement in force.', 'wpcredits-program-manager' ) . '</p>';
			echo '</div>';

			return;
		}

		$page = (string) $this->dashboard_url();

		echo '<ul class="wpcpm-inst-inforce">';

		foreach ( $held as $item ) {
			$summary = $item['summary'];
			$word    = WPCPM_Institution_Agreement::SUMMARY_ON_FILE === (string) $summary['state'] ? __( 'Recorded on file', 'wpcredits-program-manager' ) : __( 'Accepted on the site', 'wpcredits-program-manager' );
			$day     = WPCPM_Dates::day( (string) $summary['accepted_at'] );

			echo '<li class="wpcpm-inst-inforce__row">';

			printf(
				'<p class="wpcpm-inst-inforce__line"><span class="wpcpm-inst-name__text">%1$s</span>%2$s <span class="wpcpm-inst-muted">%3$s</span></p>',
				self::institution_link( $item['name'], $item['id'], $page ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in institution_link(): the name, and the link around it.
				WPCPM_Test_Institutions::mark( $item['name'] ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mark() escapes its classes, title and word.
				esc_html(
					'' === $day ? $word : sprintf(
						/* translators: 1: "Accepted on the site" or "Recorded on file", 2: the day it was accepted, in the site's date format. */
						__( '%1$s, %2$s', 'wpcredits-program-manager' ),
						$word,
						$day
					)
				)
			);

			// A summary in force always names its document; one that did not would have nothing to
			// revoke, and a form posting a zero would only be refused.
			if ( (int) $summary['agreement_id'] > 0 ) {
				$this->render_revoke_form( (int) $summary['agreement_id'], $item['name'] );
			}

			echo '</li>';
		}

		echo '</ul>';
		echo '</div>';
	}

	/**
	 * The Revoked agreements card: each institution whose agreement an Administrator revoked, with nothing
	 * newer accepted or waiting for review, and a Reinstate button on its row.
	 *
	 * A row is an institution in the index with a latest revoked document the handler accepts and
	 * nothing accepted, on file or waiting for review: the handler's own test, so a school that has
	 * since generated a new template, or had a newer submission returned, is listed too. One with no
	 * revoked document is left out, as a form posting a zero would only be refused. The form is the
	 * Administrator Dashboard's, without its Return field, so the handler's outcome comes back to
	 * this tab, where `WPCPM_Institution_Panel::messages()` words it. The button asks first, as the
	 * revoke does.
	 *
	 * A school whose stage is outside the active ones is listed without the form: reinstated, the
	 * next institutions sync would close it again. The test is the sync's own
	 * (`WPCPM_Institutions_Sync::is_in_pipeline()`), so a school with no stage keeps the button.
	 *
	 * @param array $index The pipeline index, from `WPCPM_Institutions_Index::read()`.
	 */
	private function render_agreements_revoked( array $index ) {
		$rows   = isset( $index['rows'] ) && is_array( $index['rows'] ) ? $index['rows'] : array();
		$read   = isset( $index['read'] ) ? (int) $index['read'] : 0;
		$active = (array) WPCPM_Settings::get_value( 'institution_active_stages', array() );
		$out    = array();

		foreach ( $rows as $record_id => $row ) {
			$record_id = (string) $record_id;
			$summary   = WPCPM_Institution_Agreement::summary( $record_id );

			if ( self::is_settled_summary( $summary ) || WPCPM_Institution_Agreement::SUMMARY_SUBMITTED === (string) $summary['state'] ) {
				continue;
			}

			$post_id = WPCPM_Institution_Agreement::latest_revoked_id( $record_id );

			if ( $post_id <= 0 ) {
				continue;
			}

			$name  = is_array( $row ) && isset( $row['name'] ) ? trim( (string) $row['name'] ) : '';
			$stage = is_array( $row ) && isset( $row['stage'] ) ? trim( (string) $row['stage'] ) : '';
			$facts = WPCPM_Institution_Agreement::revoked_facts( $post_id );

			$out[] = array(
				'id'      => $record_id,
				'name'    => '' !== $name ? $name : $record_id,
				'post_id' => $post_id,
				'at'      => (int) $facts['at'],
				'note'    => (string) $facts['note'],
				'stage'   => $stage,
				'left'    => ! WPCPM_Institutions_Sync::is_in_pipeline( $stage, $active ),
			);
		}

		usort(
			$out,
			static function ( $a, $b ) {
				$order = strcasecmp( remove_accents( $a['name'] ), remove_accents( $b['name'] ) );

				return 0 !== $order ? $order : strcmp( $a['id'], $b['id'] );
			}
		);

		echo '<div class="wpcpm-card">';
		echo '<h2>' . esc_html__( 'Revoked agreements', 'wpcredits-program-manager' ) . '</h2>';

		$this->read_line( $read, __( 'Pipeline index', 'wpcredits-program-manager' ) );

		echo '<p>' . esc_html__( 'Agreements an Administrator revoked, with nothing newer accepted or waiting for review. Reinstate puts one back in force and emails everybody at the institution.', 'wpcredits-program-manager' ) . '</p>';

		if ( empty( $out ) ) {
			echo '<p>' . esc_html__( 'No agreement is revoked.', 'wpcredits-program-manager' ) . '</p>';
			echo '</div>';

			return;
		}

		$page = (string) $this->dashboard_url();

		echo '<ul class="wpcpm-inst-inforce">';

		foreach ( $out as $item ) {
			$day = WPCPM_Dates::day( $item['at'] );

			echo '<li class="wpcpm-inst-inforce__row">';

			printf(
				'<p class="wpcpm-inst-inforce__line"><span class="wpcpm-inst-name__text">%1$s</span>%2$s <span class="wpcpm-inst-muted">%3$s</span></p>',
				self::institution_link( $item['name'], $item['id'], $page ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in institution_link(): the name, and the link around it.
				WPCPM_Test_Institutions::mark( $item['name'] ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mark() escapes its classes, title and word.
				esc_html(
					'' === $day ? __( 'Revoked', 'wpcredits-program-manager' ) : sprintf(
						/* translators: %s: the day the agreement was revoked, in the site's date format. */
						__( 'Revoked %s', 'wpcredits-program-manager' ),
						$day
					)
				)
			);

			if ( '' !== $item['note'] ) {
				printf( '<p class="description">%s</p>', esc_html( $item['note'] ) );
			}

			// Left the pipeline: reinstated now, the next institutions sync would close it again, so
			// the row says so and offers nothing to press.
			if ( $item['left'] ) {
				printf(
					'<p class="description">%s</p>',
					esc_html(
						sprintf(
							// Once the site keeps the record (release 2), the stage is moved on the school's Partnership card.
							WPCPM_Institutions_Index::on_site()
								/* translators: %s: the institution's stage. */
								? __( 'At the stage "%s", which is outside the pipeline. Move it to an active stage on its Partnership card first: reinstated now, the next Institutions check would close it again.', 'wpcredits-program-manager' )
								/* translators: %s: the institution's Current Stage in Airtable. */
								: __( 'At the stage "%s", which is outside the pipeline. Move it to an active stage in Airtable first: reinstated now, the next institutions sync would close it again.', 'wpcredits-program-manager' ),
							self::stage_label( $item['stage'] )
						)
					)
				);
				echo '</li>';

				continue;
			}

			printf(
				'<form method="post" action="%1$s" class="wpcpm-review__form" data-wpcpm-once data-wpcpm-busy="%2$s">',
				esc_url( admin_url( 'admin-post.php' ) ),
				esc_attr__( 'Reinstating', 'wpcredits-program-manager' )
			);
			wp_nonce_field( WPCPM_Institution_Agreement::ACTION_REINSTATE . '_' . $item['post_id'] );
			printf( '<input type="hidden" name="action" value="%s" />', esc_attr( WPCPM_Institution_Agreement::ACTION_REINSTATE ) );
			printf( '<input type="hidden" name="wpcpm_agreement_post" value="%d" />', (int) $item['post_id'] );
			printf(
				'<button type="submit" class="button" data-wpcpm-confirm="%1$s">%2$s</button>',
				esc_attr( WPCPM_Institution_Agreement::reinstate_question( $item['name'] ) ),
				esc_html__( 'Reinstate', 'wpcredits-program-manager' )
			);
			echo '</form>';

			echo '</li>';
		}

		echo '</ul>';
		echo '</div>';
	}

	/**
	 * One agreement's revoke form, folded: a required note, the line saying who receives it, and a
	 * button that asks first and submits once.
	 *
	 * It posts the handler's own fields (`WPCPM_Institution_Agreement::handle_revoke()`): the action,
	 * the nonce keyed to the document, the document's ID and the note. It names no way back, so the
	 * handler's outcome comes back to this tab, where `WPCPM_Institution_Panel::messages()` words it;
	 * a refusal that kept the note opens the fold with it in the box, with the leading line break the
	 * parser would drop kept (`kept_revoke_note()`). The label is the first words of the refusal's
	 * own name for the box (`WPCPM_Institution_Panel::revoke_label()`).
	 *
	 * @param int    $post_id The accepted document, from the agreement summary.
	 * @param string $name    The institution's name, for the question the button asks.
	 */
	private function render_revoke_form( $post_id, $name ) {
		$kept = WPCPM_Institution_Agreement::kept_revoke_note( $post_id );

		printf(
			'<details class="wpcpm-inst-folded"%1$s><summary>%2$s</summary>',
			is_string( $kept ) ? ' open' : '',
			esc_html__( 'Revoke this agreement', 'wpcredits-program-manager' )
		);

		printf(
			'<form method="post" action="%1$s" class="wpcpm-review__form" data-wpcpm-once data-wpcpm-busy="%2$s">',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Revoking', 'wpcredits-program-manager' )
		);
		wp_nonce_field( WPCPM_Institution_Agreement::ACTION_REVOKE . '_' . $post_id );
		printf( '<input type="hidden" name="action" value="%s" />', esc_attr( WPCPM_Institution_Agreement::ACTION_REVOKE ) );
		printf( '<input type="hidden" name="wpcpm_agreement_post" value="%d" />', (int) $post_id );

		printf(
			'<p class="wpcpm-review__note"><label for="%1$s">%2$s</label> <textarea id="%1$s" name="wpcpm_agreement_note" rows="4" minlength="%3$d" maxlength="%4$d" required>%5$s</textarea></p>',
			esc_attr( 'wpcpm-revoke-note-' . $post_id ),
			esc_html( WPCPM_Institution_Panel::revoke_label() ),
			(int) WPCPM_Institution_Agreement::MIN_NOTE,
			(int) WPCPM_Institution_Agreement::MAX_NOTE,
			// The parser drops one line feed right after the opening tag, so a kept note that
			// begins with a line break keeps it.
			is_string( $kept ) ? "\n" . esc_textarea( $kept ) : ''
		);

		printf( '<p class="description">%s</p>', esc_html__( 'Every member of this institution receives this note by email.', 'wpcredits-program-manager' ) );

		printf(
			'<button type="submit" class="button button-primary" data-wpcpm-confirm="%1$s">%2$s</button>',
			esc_attr(
				sprintf(
					/* translators: %s: the institution's name. */
					__( 'Revoke the agreement with %s? Its members keep their accounts, its representatives see only the Overview and the Agreement, its tutors see no page, pending invitations are canceled, and every member receives your note by email.', 'wpcredits-program-manager' ),
					$name
				)
			),
			esc_html__( 'Revoke this agreement', 'wpcredits-program-manager' )
		);

		echo '</form></details>';
	}

	/**
	 * The Confirmed institutions that have no account yet, as the Accounts tab's No account view
	 * lists them: the ready ones first, then by name.
	 *
	 * The rows `provision_reasons()` computes but for the institutions with a live member, which
	 * have their accounts, each with its record ID as `id`; its name from the index, trimmed, or the
	 * record ID where the index has none, as `name`; whether Airtable holds a Contact Email for it,
	 * in words and never the address, as `contact`; why it may not be provisioned, as
	 * `provision_block()` answers, '' when it may, as `reason`; and whether it may, as `ready`. In the
	 * order a worklist reads from the top: what can be done now first, then the rest by name, read
	 * as a reader expects names, without regard to case or accents, the record ID settling two of
	 * one name.
	 *
	 * Costs what `provision_reasons()` costs, up to two membership queries a Confirmed record, so the
	 * list reads it once a draw (`WPCPM_Institutions_Table`).
	 *
	 * @return array[] Rows: `id`, `name`, `contact`, `reason`, `ready`.
	 */
	public static function provision_worklist() {
		return self::provision_lists()[0];
	}

	/**
	 * The No account view's rows (`provision_worklist()`), and beside them the Confirmed
	 * institutions it leaves out because they have a live member, by name.
	 *
	 * One read of the reasons for both, so a Create account on the ticked institutions can tell an
	 * institution that has had its account since the page was drawn, the second press of a double
	 * click among them, from one that may not be given one, at no cost beyond the view's own.
	 *
	 * @return array{0: array[], 1: array<string, string>} The worklist's rows, and each institution
	 *                                                     with a live member as record ID => its name
	 *                                                     as the worklist would print it.
	 */
	private static function provision_lists() {
		$index      = WPCPM_Institutions_Index::rows();
		$rows       = array();
		$has_member = array();

		foreach ( self::provision_reasons( $index ) as $record_id => $reason ) {
			$record_id = (string) $record_id;
			$row       = ( isset( $index[ $record_id ] ) && is_array( $index[ $record_id ] ) ) ? $index[ $record_id ] : array();
			$name      = isset( $row['name'] ) ? trim( (string) $row['name'] ) : '';
			$email     = isset( $row['contact_email'] ) ? trim( (string) $row['contact_email'] ) : '';

			if ( WPCPM_Institutions_Sync::BLOCK_HAS_MEMBER === $reason ) {
				$has_member[ $record_id ] = '' !== $name ? $name : $record_id;

				continue;
			}

			$rows[] = array(
				'id'      => $record_id,
				'name'    => '' !== $name ? $name : $record_id,
				'contact' => '' === $email ? __( 'no email', 'wpcredits-program-manager' ) : __( 'email on record', 'wpcredits-program-manager' ),
				'reason'  => (string) $reason,
				'ready'   => '' === $reason,
			);
		}

		usort(
			$rows,
			static function ( $a, $b ) {
				if ( $a['ready'] !== $b['ready'] ) {
					return $a['ready'] ? -1 : 1;
				}

				$order = strcasecmp( remove_accents( $a['name'] ), remove_accents( $b['name'] ) );

				return 0 !== $order ? $order : strcmp( $a['id'], $b['id'] );
			}
		);

		return array( $rows, $has_member );
	}

	/**
	 * Create the accounts of the institutions ticked on the No account view, and say what came of
	 * it: the outcome and its detail, which the list carries back to the view.
	 *
	 * Each ticked institution on its own: one with no agreement recorded is refused and named, and holds no other one
	 * up (1.123.140; until then nothing was created while any Confirmed institution had none). Each the view
	 * lists as ready, at most `PROVISION_LIMIT` a press, through `WPCPM_Institutions_Sync::provision()`,
	 * as the manager who pressed; provisioning asks `provision_block()` again for each, so a row a
	 * stale page offered is refused rather than obeyed. Whatever is left past the limit stays listed
	 * on the view. A caller that gives the press a time to stop at has no limit by number: the
	 * Administrator Dashboard's Accounts view, where schools of every page are selected together, keeps
	 * the ones the time was too short for selected for the next press. One is tried whatever the time.
	 *
	 * Three things can keep a ticked institution from an account made by this press, and they are
	 * told apart, because each asks something different of the manager. One that has a live member
	 * already had its account, from a press between the page and this one or a second press of a
	 * double click: nothing is wrong, and it is named under `already`. One the view does not list as
	 * ready, or that provisioning refused, may not be given an account yet, and the view says why:
	 * it is named under `names`. One whose creation failed for any other reason, WordPress refusing
	 * the account or the membership not being written, is named under `failed` with what was said,
	 * which the view cannot know: after a refusal by WordPress it still lists the institution as
	 * ready, and after a membership that could not be written the account stands
	 * (`WPCPM_Institutions_Sync::provision()`), so it lists the institution with the conflict reason.
	 *
	 * The detail says what the press did, for the list's words (`WPCPM_Institutions_Table::action_sentence()`):
	 * how many accounts it created as `created`; how many ticked institutions ready for one it left
	 * for the next press as `held`, and which as `left`; and each of the three lists, the first `PROVISION_NAMES` names
	 * with how many more beside them (`already_more`, `more`, `failed_more`). `provision-failed` when
	 * any was refused or failed; one ticked institution refused alone is `provision-refused`, which
	 * the view's row explains. `provisioned` when every institution tried has its account,
	 * `provision-already` when nothing was created and every ticked institution already had one, and
	 * `provision-none`, with no detail, when nothing was ticked or created.
	 *
	 * Checks neither the capability nor a nonce: the accounts screen checks both before the table
	 * hands the ticked records over (`WPCPM_Accounts_Screen::handle_list_form()`), and the records
	 * are matched against the worklist the site holds.
	 *
	 * @param string[] $records The ticked institutions' record IDs.
	 * @param float    $seconds How long the press may take, in place of `PROVISION_LIMIT`; 0 for the limit.
	 * @return array{0: string, 1: array} The outcome and its detail.
	 */
	public static function provision_ticked( array $records, $seconds = 0 ) {
		list( $worklist, $has_member ) = self::provision_lists();

		$listed = array();

		foreach ( $worklist as $row ) {
			$listed[ $row['id'] ] = $row;
		}

		$records = array_values( array_unique( array_map( 'strval', $records ) ) );

		if ( empty( $records ) ) {
			return array( 'provision-none', array() );
		}

		$started = microtime( true );
		$created = 0;
		$tried   = 0;
		$left    = array();
		$already = array();
		$refused = array();
		$failed  = array();

		foreach ( $records as $record_id ) {
			if ( isset( $has_member[ $record_id ] ) ) {
				$already[] = $has_member[ $record_id ];
				continue;
			}

			if ( ! isset( $listed[ $record_id ] ) || ! $listed[ $record_id ]['ready'] ) {
				$refused[] = isset( $listed[ $record_id ] ) ? $listed[ $record_id ]['name'] : self::institution_name( $record_id );
				continue;
			}

			if ( $seconds > 0 ? $tried > 0 && microtime( true ) - $started >= $seconds : $tried >= self::PROVISION_LIMIT ) {
				$left[] = $record_id;
				continue;
			}

			++$tried;

			$result = WPCPM_Institutions_Sync::provision( $record_id, get_current_user_id() );

			if ( ! is_wp_error( $result ) ) {
				++$created;
				continue;
			}

			$name = $listed[ $record_id ]['name'];

			if ( WPCPM_Institutions_Sync::PROVISION_ERROR !== $result->get_error_code() ) {
				$failed[] = self::failure_named( $name, $result );
			} elseif ( WPCPM_Institutions_Sync::BLOCK_HAS_MEMBER === self::refusal_reason( $result ) ) {
				// Its account was made between the worklist's read and this one's.
				$already[] = $name;
			} else {
				$refused[] = $name;
			}
		}

		if ( 1 === count( $records ) && 1 === count( $refused ) ) {
			return array( 'provision-refused', array() );
		}

		$detail = array(
			'created' => $created,
			'held'    => count( $left ),
			'left'    => $left,
		) + self::named( $already, 'already', 'already_more' ) + self::named( $refused, 'names', 'more' ) + self::named( $failed, 'failed', 'failed_more' );

		if ( ! empty( $refused ) || ! empty( $failed ) ) {
			return array( 'provision-failed', $detail );
		}

		if ( $created > 0 ) {
			return array( 'provisioned', $detail );
		}

		return empty( $already ) ? array( 'provision-none', array() ) : array( 'provision-already', $detail );
	}

	/**
	 * One list of institutions for a press's detail: the first `PROVISION_NAMES` names, and how many
	 * more there are; nothing for an empty list, so the detail carries only what happened.
	 *
	 * @param string[] $names    The institutions, by name.
	 * @param string   $key      The detail's key for the names.
	 * @param string   $more_key The detail's key for how many more.
	 * @return array
	 */
	private static function named( array $names, $key, $more_key ) {
		if ( empty( $names ) ) {
			return array();
		}

		return array(
			$key      => array_slice( array_values( $names ), 0, self::PROVISION_NAMES ),
			$more_key => max( 0, count( $names ) - self::PROVISION_NAMES ),
		);
	}

	/**
	 * An institution whose account could not be created, by name, with what was said about it,
	 * which the No account view cannot know: after a refusal by WordPress it still lists the
	 * institution as ready, and after a membership that could not be written the account stands
	 * (`WPCPM_Institutions_Sync::provision()`), so it lists the institution with the conflict reason.
	 *
	 * The message is what WordPress or the membership said, never an address, and the notice prints
	 * it escaped.
	 *
	 * @param string   $name  The institution's name.
	 * @param WP_Error $error Why the account was not created.
	 * @return string
	 */
	private static function failure_named( $name, WP_Error $error ) {
		$why = rtrim( trim( (string) $error->get_error_message() ), '.' );

		if ( '' === $why ) {
			return (string) $name;
		}

		return sprintf(
			/* translators: 1: institution name, 2: why its account could not be created, as WordPress said it. */
			__( '%1$s (%2$s)', 'wpcredits-program-manager' ),
			(string) $name,
			$why
		);
	}

	/**
	 * Why provisioning refused, the `BLOCK_` constant its refusal carries, or ''.
	 *
	 * @param WP_Error $error A refusal from `WPCPM_Institutions_Sync::provision()`.
	 * @return string
	 */
	private static function refusal_reason( WP_Error $error ) {
		$data = $error->get_error_data();

		return ( is_array( $data ) && isset( $data['reason'] ) ) ? (string) $data['reason'] : '';
	}

	/**
	 * Why each Confirmed institution may not be provisioned, keyed as the index keys them.
	 *
	 * Only the Confirmed rows are asked about, and they are asked exactly once for the No account
	 * view and for a Create account on the ticked institutions: `provision_block()` costs an option
	 * read and, for a row that gets past the cheap facts, two membership queries, and asking the
	 * other hundred rows what their stage already says would put those queries on every render.
	 *
	 * @param array $rows Index rows.
	 * @return array<string, string> Record ID to a `BLOCK_` constant, or '' when it is ready.
	 */
	private static function provision_reasons( array $rows ) {
		$reasons = array();

		foreach ( $rows as $record_id => $row ) {
			if ( ! isset( $row['stage'] ) || 'Confirmed' !== trim( (string) $row['stage'] ) ) {
				continue;
			}

			$reasons[ $record_id ] = WPCPM_Institutions_Sync::provision_block( $record_id );
		}

		return $reasons;
	}

	/**
	 * The students whose record names no institution, once the site keeps the record: a card of their own, with a Link
	 * control each, and how the last press of Link ended above them.
	 *
	 * Nothing at all when every record names an institution and no press is waiting to be answered. After the press that
	 * linked the last of them the card is drawn once more, for its answer.
	 *
	 * @param array $rows Rows from `WPCPM_Roster_Index::unlinked()`, which the record writes.
	 */
	private function render_unplaced( array $rows ) {
		ob_start();
		$this->render_link_outcome();
		$outcome = (string) ob_get_clean();

		if ( empty( $rows ) && '' === $outcome ) {
			return;
		}

		echo '<div class="wpcpm-card">';
		printf(
			'<h2 id="%1$s">%2$s</h2>',
			esc_attr( self::ANCHOR_UNLINKED ),
			esc_html__( 'Students with no institution', 'wpcredits-program-manager' )
		);

		echo $outcome; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in render_link_outcome().

		if ( empty( $rows ) ) {
			echo '<p class="description">' . esc_html__( 'Every student\'s record names an institution.', 'wpcredits-program-manager' ) . '</p>';
		} else {
			echo '<p class="description">' . esc_html__( 'These students\' records name no institution, so they are on no institution\'s roster. Choose the institution and press Link.', 'wpcredits-program-manager' ) . '</p>';
			$this->render_unlinked( $rows );
		}

		echo '</div>';
	}

	/**
	 * The contacts who are not members, once the site keeps the students' record: the one count of the reconciliation that
	 * is about institutions alone. Nothing when there is none.
	 *
	 * @param int $count How many institutions, from `membership_gaps()`.
	 */
	private function render_contact_gap( $count ) {
		if ( $count < 1 ) {
			return;
		}

		echo '<div class="wpcpm-card">';
		echo '<h2>' . esc_html__( 'Contacts who are not members', 'wpcredits-program-manager' ) . '</h2>';

		$this->render_routes_in(
			sprintf(
				/* translators: %s: number of institutions. */
				_n(
					'%s institution has a contact email that belongs to none of its members, so the person at that address cannot act for it here.',
					'%s institutions have a contact email that belongs to none of their members, so the person at that address cannot act for them here.',
					$count,
					'wpcredits-program-manager'
				),
				number_format_i18n( $count )
			),
			WPCPM_Institutions_Index::on_site()
				? __( 'The Institutions check makes this account by itself only for an institution that has never had a member.', 'wpcredits-program-manager' )
				: __( 'The institutions sync makes this account by itself only for an institution that has never had a member.', 'wpcredits-program-manager' )
		);

		echo '</div>';
	}

	/**
	 * The reconciliation between the Students table and Students Reports, drawn until the site keeps the students' record.
	 *
	 * The numbers come from the students sync's last run; the two live counts are the tracked
	 * student accounts carrying no institution stamp, which should be zero and is a broken
	 * sync when it is not, and the institutions whose Contact Email belongs to no member.
	 *
	 * @param array $counts From `WPCPM_Roster_Index::counts()`.
	 * @param array $index  The pipeline index, for the contact addresses' read time.
	 * @param array $gaps   The membership counts, from `membership_gaps()`.
	 */
	private function render_reconciliation( array $counts, array $index, array $gaps ) {
		$read = isset( $counts['read'] ) ? (int) $counts['read'] : 0;
		$rec  = isset( $counts['reconciliation'] ) && is_array( $counts['reconciliation'] ) ? $counts['reconciliation'] : array();

		$without_reports  = isset( $rec['students_without_reports'] ) ? (array) $rec['students_without_reports'] : array();
		$without_students = isset( $rec['reports_without_students'] ) ? (array) $rec['reports_without_students'] : array();
		$disagreements    = isset( $rec['status_disagreements'] ) ? (int) $rec['status_disagreements'] : 0;
		$disagreeing      = isset( $rec['status_disagreement_rows'] ) && is_array( $rec['status_disagreement_rows'] ) ? $rec['status_disagreement_rows'] : null;
		$duplicates       = isset( $rec['duplicate_emails'] ) ? (array) $rec['duplicate_emails'] : array();
		$no_institution   = isset( $rec['no_institution'] ) ? (int) $rec['no_institution'] : 0;
		$no_start         = isset( $rec['no_start_date'] ) ? (array) $rec['no_start_date'] : array();
		$missed           = isset( $rec['mentored_without_reports'] ) && is_array( $rec['mentored_without_reports'] ) ? $rec['mentored_without_reports'] : array();
		$split            = isset( $rec['split_addresses'] ) && is_array( $rec['split_addresses'] ) ? $rec['split_addresses'] : null;
		$unstamped        = self::unstamped_students();

		echo '<div class="wpcpm-card">';
		echo '<h2>' . esc_html__( 'Reconciliation', 'wpcredits-program-manager' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'The Students table and Students Reports describe the same people and are joined by email. These are the rows where the two disagree or one side is missing, from the students sync\'s last run.', 'wpcredits-program-manager' ) . '</p>';

		$this->read_line( $read, __( 'Roster counts', 'wpcredits-program-manager' ) );

		echo '<table class="wpcpm-table wpcpm-inst-recon"><tbody>';

		$this->recon_row(
			__( 'Students rows with no reports row', 'wpcredits-program-manager' ),
			array_sum( array_map( 'intval', $without_reports ) ),
			self::breakdown( $without_reports )
		);
		$this->recon_row(
			__( 'Reports rows with no Students row', 'wpcredits-program-manager' ),
			array_sum( array_map( 'intval', $without_students ) ),
			self::breakdown( $without_students )
		);
		$this->recon_row( __( 'Status disagreements on joined rows', 'wpcredits-program-manager' ), $disagreements, '' );

		$duplicate_parts = array();

		foreach ( $duplicates as $record_id => $count ) {
			$duplicate_parts[] = sprintf( '%1$s (%2$s)', self::institution_name( (string) $record_id ), number_format_i18n( (int) $count ) );
		}

		$this->recon_row(
			__( 'Duplicate emails in the Students table', 'wpcredits-program-manager' ),
			array_sum( array_map( 'intval', $duplicates ) ),
			implode( ', ', $duplicate_parts )
		);
		$this->recon_row( __( 'Students rows with no institution', 'wpcredits-program-manager' ), $no_institution, '' );
		$this->recon_row(
			__( 'Students rows with no start date', 'wpcredits-program-manager' ),
			array_sum( array_map( 'intval', $no_start ) ),
			self::breakdown( $no_start )
		);
		$this->recon_row( __( 'Mentored students whose report record the address join missed', 'wpcredits-program-manager' ), WPCPM_Test_Institutions::count_real_rows( $missed, 'institution' ), '' );

		// A run from before the sync kept these addresses holds no list, and the card counts nothing for it.
		if ( null !== $split ) {
			$this->recon_row( __( 'Addresses whose two rows name different institutions', 'wpcredits-program-manager' ), WPCPM_Test_Institutions::count_real_rows( $split, 'institution' ), '' );
		}

		printf(
			'<tr><th scope="row">%1$s</th><td%2$s>%3$s <span class="wpcpm-inst-muted">%4$s</span></td></tr>',
			esc_html__( 'Tracked student accounts with no institution stamp', 'wpcredits-program-manager' ),
			$unstamped > 0 ? ' class="wpcpm-warning"' : '',
			esc_html( number_format_i18n( $unstamped ) ),
			$unstamped > 0
				? esc_html__( '(counted now; should be 0, anything else is a broken sync)', 'wpcredits-program-manager' )
				: esc_html__( '(counted now)', 'wpcredits-program-manager' )
		);

		printf(
			'<tr><th scope="row">%1$s</th><td>%2$s <span class="wpcpm-inst-muted">%3$s</span></td></tr>',
			esc_html__( 'Contacts who are not members', 'wpcredits-program-manager' ),
			esc_html( number_format_i18n( isset( $gaps['contact_not_member'] ) ? (int) $gaps['contact_not_member'] : 0 ) ),
			esc_html( self::membership_read_line( isset( $index['read'] ) ? (int) $index['read'] : 0 ) )
		);

		echo '</tbody></table>';

		$this->render_routes_in(
			WPCPM_Institutions_Index::on_site()
				? __( 'A contact email that belongs to no member is the institution\'s contact address and nobody who can act for it here.', 'wpcredits-program-manager' )
				: __( 'A Contact Email that belongs to no member is the address Airtable names for the institution and nobody who can act for it here.', 'wpcredits-program-manager' ),
			WPCPM_Institutions_Index::on_site()
				? __( 'The Institutions check provisions the address on its own only for an institution that has never had a member, so a removed contact is not re-created on every run.', 'wpcredits-program-manager' )
				: __( 'The sync provisions the address on its own only for an institution that has never had a member, so a removed contact is not re-created on every run.', 'wpcredits-program-manager' )
		);

		$this->render_disagreements( $disagreements, $disagreeing );

		if ( ! empty( $missed ) ) {
			$this->render_missed( $missed );
		}

		if ( ! empty( $split ) ) {
			$this->render_split( $split );
		}

		$unlinked = WPCPM_Roster_Index::unlinked();

		// Outside the list and not inside it: a sync that finished between the redirect and
		// this render empties the list, and an outcome nothing draws is one that sits in user
		// meta until some later page surprises somebody with it.
		$this->render_link_outcome();

		if ( ! empty( $unlinked ) ) {
			$this->render_unlinked( $unlinked );
		}

		echo '</div>';
	}

	/**
	 * The students whose Students row and Students Reports row carry different statuses, by name.
	 *
	 * The count in the table above says how many; a number does not say which student a mentor saw
	 * wrongly, so each is listed with the status each table holds and a link to each row. The names
	 * are the Administrators': the screen is behind the management capability already, and the list
	 * asks for it again where the names are printed.
	 *
	 * The sync keeps the first of them by name and stops at its cap (`WPCPM_Students_Sync::
	 * DISAGREEMENT_ROWS_MAX`), so the list says how many more the count holds than it shows. A run
	 * from before the names were kept holds the count alone (`$listed` is null), and the card says
	 * when they come.
	 *
	 * @param int        $total  How many students disagree, the sync's whole count.
	 * @param array|null $listed Entries from the sync's `status_disagreement_rows`, or null where the run kept none.
	 */
	private function render_disagreements( $total, $listed ) {
		// Drawn whenever it lists rows: a lone test disagreement is listed, though the count leaves it out.
		if ( ( $total < 1 && empty( $listed ) ) || ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			return;
		}

		echo '<h3>' . esc_html__( 'Status disagreements on joined rows', 'wpcredits-program-manager' ) . '</h3>';

		if ( null === $listed ) {
			echo '<p class="description">' . esc_html__( 'The names arrive with the next students sync.', 'wpcredits-program-manager' ) . '</p>';

			return;
		}

		echo '<p class="description">' . esc_html__( 'Each is a student whose Students row and Students Reports row, found by the same email address, carry different statuses. Check both rows and correct the one that is out of date.', 'wpcredits-program-manager' ) . '</p>';
		echo '<ul class="wpcpm-inst-missed">';

		// Only the real rows are counted off against the count, which leaves a test institution's out.
		$shown = 0;

		foreach ( $listed as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$get = static function ( $key ) use ( $row ) {
				return isset( $row[ $key ] ) ? trim( (string) $row[ $key ] ) : '';
			};

			$test   = ! empty( $row['test'] );
			$theirs = $get( 'students_status' );
			$ours   = $get( 'reports_status' );

			$sentence = sprintf(
				/* translators: 1: link "Students row", 2: its status, 3: link "Students Reports row", 4: its status. */
				__( 'The %1$s says %2$s; the %3$s says %4$s.', 'wpcredits-program-manager' ),
				self::airtable_link( 'students_table', $get( 'students_record' ), __( 'Students row', 'wpcredits-program-manager' ) ),
				esc_html( '' !== $theirs ? $theirs : __( '(no status)', 'wpcredits-program-manager' ) ),
				self::airtable_link( 'reports_table', $get( 'reports_record' ), __( 'Students Reports row', 'wpcredits-program-manager' ) ),
				esc_html( '' !== $ours ? $ours : __( '(no status)', 'wpcredits-program-manager' ) )
			);

			if ( ! $test ) {
				++$shown;
			}

			printf(
				'<li>%1$s%2$s<br>%3$s</li>',
				esc_html( '' !== $get( 'name' ) ? $get( 'name' ) : __( '(no name)', 'wpcredits-program-manager' ) ),
				$test ? WPCPM_Test_Institutions::badge() : '', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- badge() escapes its classes, title and word.
				$sentence // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above from escaped parts and airtable_link()'s own markup.
			);
		}

		$more = max( 0, (int) $total - $shown );

		if ( $more > 0 ) {
			printf(
				'<li class="wpcpm-inst-muted">%s</li>',
				esc_html(
					sprintf(
						/* translators: %s: how many more students disagree than the list shows. */
						_n( 'and %s more', 'and %s more', $more, 'wpcredits-program-manager' ),
						number_format_i18n( $more )
					)
				)
			);
		}

		echo '</ul>';
	}

	/**
	 * The mentored students whose report record the address join missed, with the row to fix.
	 *
	 * Each has a mentor on the Students row and no Students Reports row under the same
	 * address, so the roster calls them Current and shows no hours (1.117.4, #222). The sync
	 * pairs each with a report row of the same name; that pairing is a pointer for the
	 * person reading this card, never a join, so it is printed here in wp-admin and nowhere
	 * an institution reads. The addresses are printed because they are the fix.
	 *
	 * @param array $rows Entries from the sync's `mentored_without_reports`.
	 */
	private function render_missed( array $rows ) {
		echo '<h3>' . esc_html__( 'Mentored students whose report record the address join missed', 'wpcredits-program-manager' ) . '</h3>';
		echo '<p class="description">' . esc_html__( 'Each has a mentor on the Students row and no Students Reports row under the same address, so the roster shows them as Current with no hours. The pairing is by name and is a pointer for a person to check, never a join: the site does not read a report into a school\'s roster on a name.', 'wpcredits-program-manager' ) . '</p>';
		echo '<ul class="wpcpm-inst-missed">';

		// Read once: a test institution's student is listed, marked, and left out of the count above.
		$tests = array_fill_keys( WPCPM_Test_Institutions::test_ids(), true );

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$get = static function ( $key ) use ( $row ) {
				return isset( $row[ $key ] ) ? trim( (string) $row[ $key ] ) : '';
			};

			$students = self::airtable_link( 'students_table', $get( 'students_record' ), __( 'Students row', 'wpcredits-program-manager' ) );
			$reports  = self::airtable_link( 'reports_table', $get( 'reports_record' ), __( 'Students Reports row', 'wpcredits-program-manager' ) );

			switch ( $get( 'outcome' ) ) {
				case 'unmatched':
					$sentence = sprintf(
						/* translators: 1: link "Students row", 2: its address, 3: link "Students Reports row", 4: its address. */
						__( 'The %1$s carries %2$s; a %3$s with this name carries %4$s and matched no Students row. Make the two addresses identical and run the students sync.', 'wpcredits-program-manager' ),
						$students,
						esc_html( $get( 'email' ) ),
						$reports,
						esc_html( $get( 'reports_email' ) )
					);
					break;

				case 'elsewhere':
					$sentence = sprintf(
						/* translators: 1: link "Students row", 2: its address, 3: link "Students Reports row", 4: link "another Students row", 5: that row's institution. */
						__( 'The %1$s carries %2$s; a %3$s with this name carries the address of %4$s, filed under %5$s. One of the two Students rows is a duplicate.', 'wpcredits-program-manager' ),
						$students,
						esc_html( $get( 'email' ) ),
						$reports,
						self::airtable_link( 'students_table', $get( 'joined_to' ), __( 'another Students row', 'wpcredits-program-manager' ) ),
						esc_html( self::institution_name( $get( 'joined_to_institution' ) ) )
					);
					break;

				default:
					$sentence = sprintf(
						/* translators: 1: link "Students row", 2: its address. */
						__( 'The %1$s carries %2$s, and no Students Reports row with this name is among the rows the sync reads (the tracked statuses): either the automation has not created the record yet, or the record carries a status the sync does not read.', 'wpcredits-program-manager' ),
						$students,
						esc_html( $get( 'email' ) )
					);
			}

			$status = $get( 'status' );

			printf(
				'<li>%1$s <span class="wpcpm-inst-muted">%2$s · %3$s</span>%5$s<br>%4$s</li>',
				esc_html( '' !== $get( 'name' ) ? $get( 'name' ) : __( '(no name)', 'wpcredits-program-manager' ) ),
				esc_html( self::institution_name( $get( 'institution' ) ) ),
				esc_html( '' !== $status ? $status : __( '(no status)', 'wpcredits-program-manager' ) ),
				$sentence, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above from escaped parts and airtable_link()'s own markup.
				isset( $tests[ $get( 'institution' ) ] ) ? WPCPM_Test_Institutions::badge() : '' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- badge() escapes its classes, title and word.
			);
		}

		echo '</ul>';
	}

	/**
	 * The addresses whose Students row and Students Reports row name different institutions.
	 *
	 * The sync joins neither row and takes the institution off the account, so the student's school
	 * does not see the report until the two rows agree. Listed like the mentored rows above, a test
	 * institution's marked and left out of the count, and with no link: the fix is in the two rows.
	 *
	 * @param array $rows Entries from the sync's `split_addresses`.
	 */
	private function render_split( array $rows ) {
		echo '<h3>' . esc_html__( 'Addresses whose two rows name different institutions', 'wpcredits-program-manager' ) . '</h3>';
		echo '<p class="description">' . esc_html__( 'Each address has a Students row and a Students Reports row that name different institutions. The sync joins neither and takes the institution off the account until they agree, so the student\'s school does not see the report meanwhile.', 'wpcredits-program-manager' ) . '</p>';
		echo '<ul class="wpcpm-inst-missed">';

		$tests = array_fill_keys( WPCPM_Test_Institutions::test_ids(), true );

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$get = static function ( $key ) use ( $row ) {
				return isset( $row[ $key ] ) ? trim( (string) $row[ $key ] ) : '';
			};

			$status = $get( 'status' );

			printf(
				'<li>%1$s <span class="wpcpm-inst-muted">%2$s · %3$s · %6$s</span>%5$s<br>%4$s</li>',
				esc_html( '' !== $get( 'name' ) ? $get( 'name' ) : __( '(no name)', 'wpcredits-program-manager' ) ),
				esc_html(
					sprintf(
						/* translators: %s: the institution the student's Students row names. */
						__( 'its Students row names %s', 'wpcredits-program-manager' ),
						self::institution_name( $get( 'institution' ) )
					)
				),
				esc_html( '' !== $status ? $status : __( '(no status)', 'wpcredits-program-manager' ) ),
				esc_html__( 'Make the two rows agree.', 'wpcredits-program-manager' ),
				isset( $tests[ $get( 'institution' ) ] ) ? WPCPM_Test_Institutions::badge() : '', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- badge() escapes its classes, title and word.
				esc_html(
					sprintf(
						/* translators: %s: the institution the student's Students Reports row names. */
						__( 'its Students Reports row names %s', 'wpcredits-program-manager' ),
						self::institution_name( $get( 'reports_institution' ) )
					)
				)
			);
		}

		echo '</ul>';
	}

	/**
	 * A link to a row in Airtable, or the label alone when there is nothing to link to.
	 *
	 * @param string $table_key `students_table` or `reports_table`.
	 * @param string $record    Record ID.
	 * @param string $label     Link text.
	 * @return string Escaped markup.
	 */
	private static function airtable_link( $table_key, $record, $label ) {
		$url = WPCPM_Settings::airtable_record_url( $table_key, $record );

		if ( '' === $url ) {
			return esc_html( $label );
		}

		return sprintf( '<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>', esc_url( $url ), esc_html( $label ) );
	}

	/**
	 * The Students rows that name no institution, each with its Link control or its reason.
	 *
	 * Three rows today. A program manager links one from here and no institution ever does:
	 * the import's whole verdict design exists so that a school cannot learn which addresses
	 * outside its own roster the base knows about, and a self-service adopt control would
	 * hand it exactly that, one address at a time.
	 *
	 * A row is offered a control only when `link_block()` says the write is safe, and the
	 * reason is printed beside the row when it is not. The handler asks the same question
	 * again against a live read and refuses on its own: a disabled control is a courtesy to
	 * the person and not a check, and this list is only as fresh as the last sync.
	 *
	 * Once the site keeps the record the list is the record's (`render_unplaced()`, which prints its heading), and the link
	 * writes the enrollment: nothing of Airtable's stands in its way, so every student listed has a control.
	 *
	 * @param array $rows Rows from `WPCPM_Roster_Index::unlinked()`.
	 */
	private function render_unlinked( array $rows ) {
		$choices  = self::link_choices();
		$offered  = 0;
		$standing = 0;
		$site     = self::on_site();

		if ( ! $site ) {
			printf(
				'<h3 id="%1$s">%2$s</h3>',
				esc_attr( self::ANCHOR_UNLINKED ),
				esc_html__( 'Rows with no institution', 'wpcredits-program-manager' )
			);
		}

		echo '<ul class="wpcpm-notices wpcpm-inst-unlinked">';

		foreach ( $rows as $row ) {
			$row       = is_array( $row ) ? $row : array();
			$record_id = isset( $row['record_id'] ) ? trim( (string) $row['record_id'] ) : '';
			$status    = isset( $row['status'] ) ? trim( (string) $row['status'] ) : '';
			$name      = isset( $row['name'] ) ? trim( (string) $row['name'] ) : '';

			printf(
				'<li>%1$s <span class="wpcpm-inst-muted">%2$s</span>',
				esc_html( '' !== $name ? $name : __( '(no name)', 'wpcredits-program-manager' ) ),
				esc_html( '' !== $status ? $status : __( '(no status)', 'wpcredits-program-manager' ) )
			);

			// A stored option is not a guaranteed shape. `WPCPM_Roster_Index` drops a row whose
			// record ID is not well-formed on the way in, but that is a promise made on the
			// write side about the runs that have happened since it was made, and a row this
			// site cannot address in Airtable is a row no control here could ever act on.
			if ( ! self::is_link_key( $record_id ) ) {
				++$standing;
				echo '</li>';
				continue;
			}

			$reason = self::link_block( $row );

			if ( '' === $reason ) {
				++$offered;
				$this->render_link_form( $record_id, $name, $choices );
			} else {
				printf( ' <span class="wpcpm-warning">%s</span>', esc_html( self::link_message( $reason ) ) );
			}

			echo '</li>';
		}

		echo '</ul>';

		if ( $site ) {
			if ( $standing > 0 ) {
				echo '<p class="description">' . esc_html__( 'A student above with no Link button cannot be linked here. Tell the person who maintains the site.', 'wpcredits-program-manager' ) . '</p>';
			}

			return;
		}

		if ( $offered > 0 ) {
			echo '<p class="description">' . esc_html__( 'Linking writes Educational Institutions onto the Students row in Airtable and nothing else. Two rows are refused rather than linked: one carrying a mentor at a status the automation watches, and one whose address already has a Students Reports row. Either write would create a second Students Reports row, which is the duplicate this card exists to stop making more of. A linked row stays on this list until the next sync rebuilds it.', 'wpcredits-program-manager' ) . '</p>';
		}

		// The standing instruction, for a row this control cannot act on at all. It says the
		// same thing the three refusals above say in their own words: the link is made in the
		// base, by hand, and not from here.
		if ( $standing > 0 ) {
			echo '<p class="description">' . esc_html__( 'A row above carries no usable Airtable record ID, so nothing here can address it. Set Educational Institutions on that row in Airtable.', 'wpcredits-program-manager' ) . '</p>';
		}
	}

	/**
	 * The per-row control: link this Students row to one institution.
	 *
	 * The nonce is keyed to the Students row. Every one of these controls is on one page, and
	 * a nonce that covered the action rather than the row would let a token taken from a row
	 * the site is willing to link be posted for the row beside it, which is a row it refuses.
	 *
	 * The institution is chosen from the list and never typed as a free-text record ID: the base
	 * holds near-collisions and ten names ending in a space, and a mistyped record ID is a link to
	 * nothing that no later screen would show as wrong. Since 1.123.29 the list is the one field for
	 * a long list (`WPCPM_Dashboards::render_combo()`), which drops down, takes typing and narrows,
	 * the select it stands for still what the form sends without the script. Its ids are the row's,
	 * since every row's form is on one page. It opens on "Choose an institution", which sends
	 * nothing the handler would link. The select is `required` (1.123.58), so a browser without the
	 * script refuses an empty choice at the field; the script takes `required` off the select it
	 * hides, since a browser refuses a form whose hidden required field is empty without saying why,
	 * and the handler's own refusal (`LINK_NO_CHOICE`) says it at the field instead. The form is
	 * guarded against a second press.
	 *
	 * @param string $record_id Students record ID.
	 * @param string $name      The student's name, for the confirm.
	 * @param array  $choices   Institution record ID to name, from `link_choices()`.
	 */
	private function render_link_form( $record_id, $name, array $choices ) {
		$confirm = sprintf(
			self::on_site()
				/* translators: %s: the student's name. */
				? __( 'Link %s to the institution chosen here? This puts the student on that institution\'s roster.', 'wpcredits-program-manager' )
				/* translators: %s: the student's name as the Students table holds it. */
				: __( 'Link %s to the institution chosen here? This writes Educational Institutions onto the Students row in Airtable. The row is read again first and the write is refused if it would create a second Students Reports row.', 'wpcredits-program-manager' ),
			'' !== $name ? $name : $record_id
		);

		// Refused for nothing chosen: this row's field says so, beside itself (`render_link_outcome()`).
		$flash   = WPCPM_Flash::take( self::FLASH_LINK );
		$problem = is_array( $flash ) && isset( $flash['status'], $flash['detail'] ) && self::LINK_NO_CHOICE === $flash['status'] && 0 === strcmp( $record_id, (string) $flash['detail'] ) ? self::link_message( self::LINK_NO_CHOICE ) : '';
		$field   = 'wpcpm-link-' . $record_id;

		printf(
			' <form class="wpcpm-inst-link wpcpm-admin-picker" method="post" action="%1$s" data-wpcpm-confirm="%2$s" data-wpcpm-once data-wpcpm-busy="%3$s">',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr( $confirm ),
			esc_attr__( 'Linking', 'wpcredits-program-manager' )
		);
		wp_nonce_field( self::ACTION_LINK . '_' . $record_id );
		printf( '<input type="hidden" name="action" value="%s" />', esc_attr( self::ACTION_LINK ) );
		printf( '<input type="hidden" name="wpcpm_student" value="%s" />', esc_attr( $record_id ) );

		echo '<div class="wpcpm-admin-combo">';
		WPCPM_Dashboards::render_combo(
			array(
				'id'          => $field,
				'name'        => self::ARG_INSTITUTION,
				'options'     => array( '' => __( 'Choose an institution', 'wpcredits-program-manager' ) ) + $choices,
				'label'       => self::link_label(),
				'find'        => __( 'Find an institution', 'wpcredits-program-manager' ),
				'none'        => __( 'No institutions match that search.', 'wpcredits-program-manager' ),
				'required'    => true,
				'invalid'     => '' !== $problem,
				'describedby' => '' !== $problem ? WPCPM_Form_Errors::problem_id( $field ) : '',
			)
		);
		echo WPCPM_Form_Errors::problem( $field, $problem ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Form_Errors.
		echo '</div>';

		printf( ' <button type="submit" class="button">%s</button>', esc_html__( 'Link', 'wpcredits-program-manager' ) );
		echo '</form>';
	}

	/**
	 * How the last press of Link ended, drawn inside the card that made it.
	 *
	 * Taken and cleared here rather than above the tab's bar with the other outcomes, because
	 * it is a sentence about one row in a list under the sync card and the reconciliation table:
	 * a manager who has to scroll back up to read what happened cannot see the row it happened to.
	 * Both notices carry the class `inline` for the same reason: core's script moves every notice
	 * without it to just under the screen's first heading, which would take the sentence away from
	 * the card the press lands on.
	 */
	private function render_link_outcome() {
		$flash  = WPCPM_Flash::take( self::FLASH_LINK );
		$status = ( is_array( $flash ) && isset( $flash['status'] ) ) ? (string) $flash['status'] : '';
		$detail = ( is_array( $flash ) && isset( $flash['detail'] ) ) ? (string) $flash['detail'] : '';

		// A sentence worded by the freeze is empty once the freeze is lifted, and is then not printed at all.
		if ( '' === $status || ( self::LINK_FROZEN === $status && '' === self::link_message( $status ) ) ) {
			return;
		}

		if ( self::LINK_DONE === $status ) {
			printf(
				'<div class="notice notice-success inline is-dismissible"><p>%s</p></div>',
				esc_html(
					'' !== $detail
						? sprintf(
							/* translators: %s: institution name. */
							__( 'The row is linked to %s. It is on that institution\'s roster now, and it stays on this list until the next sync rebuilds it.', 'wpcredits-program-manager' ),
							$detail
						)
						: self::link_message( $status )
				)
			);

			return;
		}

		// Nothing chosen: the sentence is the field's, beside it, and the summary above the list links
		// to the field, as every refused form's does (`WPCPM_Form_Errors`).
		if ( self::LINK_NO_CHOICE === $status ) {
			$summary = WPCPM_Form_Errors::summary(
				array( 'institution' => self::link_message( $status ) ),
				array(
					'institution' => array(
						'id'    => 'wpcpm-link-' . $detail,
						'label' => self::link_label(),
					),
				),
				array(
					// Under the card's own heading once the site keeps the record, under the list's until then.
					'level' => self::on_site() ? 3 : 4,
					'class' => 'inline',
				)
			);

			echo $summary; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Form_Errors.

			return;
		}

		// "Nothing was written" first, in every refusal. What a manager needs to know before
		// the reason is whether the base changed, because the answer decides whether the next
		// thing they do is fix the row or nothing at all.
		printf(
			'<div class="notice notice-error inline is-dismissible"><p>%1$s %2$s%3$s</p></div>',
			esc_html__( 'Nothing was written.', 'wpcredits-program-manager' ),
			esc_html( self::link_message( $status ) ),
			'' !== $detail ? ' <code>' . esc_html( $detail ) . '</code>' : ''
		);
	}

	/**
	 * The Link picker's label, which its summary names the field by.
	 *
	 * @return string
	 */
	private static function link_label() {
		return self::on_site()
			? __( 'Institution to link this student to', 'wpcredits-program-manager' )
			: __( 'Institution to link this row to', 'wpcredits-program-manager' );
	}

	/**
	 * The sentence for one `LINK_` outcome.
	 *
	 * One map for the card's row notes and the handler's flashes both, so a row that says why
	 * it is not offered a control and the refusal that follows pressing Link anyway say it in
	 * the same words.
	 *
	 * Once the site keeps the record, five outcomes are the record's and say so in its words: no sync rebuilds the list,
	 * and nothing is written to Airtable. The ones about its automation, its second table and its answer are then nobody's:
	 * `link_on_site()` meets none of them.
	 *
	 * @param string $status A `LINK_` constant.
	 * @return string The sentence, or '' for a status this map does not know.
	 */
	private static function link_message( $status ) {
		if ( self::on_site() ) {
			$record = array(
				self::LINK_DONE           => __( 'The student is linked. They are on the roster of the institution you chose.', 'wpcredits-program-manager' ),
				self::LINK_ALREADY        => __( 'This student\'s record already names an institution.', 'wpcredits-program-manager' ),
				self::LINK_BAD_RECORD     => __( 'The site found no record of that student, or no such institution. Reload the page and try again.', 'wpcredits-program-manager' ),
				self::LINK_NO_INSTITUTION => __( 'That institution is not in the site\'s list of institutions. Reload the page and choose again.', 'wpcredits-program-manager' ),
				self::LINK_WRITE_FAILED   => __( 'The site could not save the change, so the student is where they were.', 'wpcredits-program-manager' ),
			);

			if ( isset( $record[ $status ] ) ) {
				return $record[ $status ];
			}
		}

		$messages = array(
			self::LINK_DONE           => __( 'The row is linked. It is on that institution\'s roster now, and it stays on this list until the next sync rebuilds it.', 'wpcredits-program-manager' ),
			self::LINK_AUTOMATION     => __( 'This row carries a mentor and a status the Airtable automation watches, so writing an institution onto it now would create a second Students Reports row. Deal with the mentor or the status in the base first.', 'wpcredits-program-manager' ),
			self::LINK_REPORTS        => __( 'A Students Reports row already exists for this row\'s address, so writing an institution onto it now would leave the program holding two records for one student.', 'wpcredits-program-manager' ),
			self::LINK_NO_EMAIL       => __( 'This row carries no address, and the address is the only join between the two tables, so the site cannot tell whether a Students Reports row already exists for it.', 'wpcredits-program-manager' ),
			self::LINK_ALREADY        => __( 'This row already names an institution. This list is as old as the last sync; run one to rebuild it.', 'wpcredits-program-manager' ),
			self::LINK_BAD_RECORD     => __( 'That control did not name a Students row and an institution this site can act on.', 'wpcredits-program-manager' ),
			// The run that fills the pipeline index is the Institutions check once the site keeps that record (`check_messages()`).
			self::LINK_NO_INSTITUTION => WPCPM_Institutions_Index::on_site()
				? __( 'That institution is not in the pipeline index. Run the Institutions check and try again.', 'wpcredits-program-manager' )
				: __( 'That institution is not in the pipeline index. Run a sync and try again.', 'wpcredits-program-manager' ),
			self::LINK_NO_CHOICE      => __( 'Choose an institution first. Nothing was written.', 'wpcredits-program-manager' ),
			self::LINK_READ_FAILED    => __( 'Airtable would not answer, so the checks that keep this control from creating a second Students Reports row could not be run.', 'wpcredits-program-manager' ),
			self::LINK_WRITE_FAILED   => __( 'Airtable refused the change, so the row is exactly where it was.', 'wpcredits-program-manager' ),
			// Filled when it is printed, in the reader's own time; empty once the freeze is lifted. Nothing was typed, so it
			// is the freeze's card line, not the sentence that promises the typing is kept.
			self::LINK_FROZEN         => class_exists( 'WPCPM_People_Freeze' ) ? WPCPM_People_Freeze::card_line() : '',
		);

		return isset( $messages[ $status ] ) ? $messages[ $status ] : '';
	}

	/**
	 * Every institution the site has read, as record ID to the name to print.
	 *
	 * The whole index and not only the Confirmed rows: a Students row with no institution is
	 * most often older than the partnership it belongs to, and a picker that hid everything
	 * short of Confirmed would refuse the exact case this control is for.
	 *
	 * Names are trimmed by `institution_name()`, which also answers a nameless record with its
	 * record ID: ten names in the base end in a space and two Confirmed records have no name
	 * at all, and neither is a row a manager should have to pick blind.
	 *
	 * The SPAM records are left out (1.123.29), their stage read trimmed as the Pipeline reads it:
	 * a SPAM record is no institution a student belongs to, and the list is long enough without
	 * them. A record not moving forward stays, since a student filed long ago may belong to it.
	 *
	 * @return array<string, string>
	 */
	private static function link_choices() {
		$choices = array();

		foreach ( WPCPM_Institutions_Index::rows() as $record_id => $row ) {
			if ( ! WPCPM_Mentors_Sync::is_record_id( $record_id ) ) {
				continue;
			}

			if ( is_array( $row ) && isset( $row['stage'] ) && self::STAGE_SPAM === trim( (string) $row['stage'] ) ) {
				continue;
			}

			$choices[ trim( (string) $record_id ) ] = WPCPM_Test_Institutions::label( self::institution_name( $record_id ), is_array( $row ) && isset( $row['name'] ) ? trim( (string) $row['name'] ) : '' );
		}

		asort( $choices, SORT_NATURAL | SORT_FLAG_CASE );

		return $choices;
	}

	/**
	 * One row of the reconciliation table.
	 *
	 * @param string $label     What is counted.
	 * @param int    $count     The count.
	 * @param string $breakdown The split by status, or an empty string.
	 */
	private function recon_row( $label, $count, $breakdown ) {
		printf(
			'<tr><th scope="row">%1$s</th><td>%2$s%3$s</td></tr>',
			esc_html( $label ),
			esc_html( number_format_i18n( (int) $count ) ),
			'' !== $breakdown ? ' <span class="wpcpm-inst-muted">(' . esc_html( $breakdown ) . ')</span>' : ''
		);
	}

	/**
	 * The consent report.
	 *
	 * The brief read 79 records with the required answer and 16 with the tick as consent
	 * dropped between form and record. It is a date boundary: the checkbox was added to the
	 * form on 20 July 2026. So the sentence here is the one the design spec fixes, computed
	 * from the index, and it never says anything went missing, because nothing was asked. Over the
	 * records the Pipeline counts (`counted_rows()`), as every count on its tab is.
	 *
	 * @param array $index The pipeline index.
	 */
	private function render_consent( array $index ) {
		$rows   = isset( $index['rows'] ) && is_array( $index['rows'] ) ? $index['rows'] : array();
		$read   = isset( $index['read'] ) ? (int) $index['read'] : 0;
		$counts = self::consent_counts( self::counted_rows( $rows ) );

		echo '<div class="wpcpm-card">';
		echo '<h2>' . esc_html__( 'Consent', 'wpcredits-program-manager' ) . '</h2>';

		$this->read_line( $read, __( 'Pipeline index', 'wpcredits-program-manager' ) );

		printf(
			'<p class="wpcpm-inst-consent">%s</p>',
			esc_html(
				sprintf(
					/* translators: 1: number of records, 2: number of those at the Confirmed stage. */
					__( '%1$s institution records were collected before the consent question was added on 20 July 2026, %2$s of them at Confirmed.', 'wpcredits-program-manager' ),
					number_format_i18n( $counts['before'] ),
					number_format_i18n( $counts['before_confirmed'] )
				)
			)
		);

		echo '<p class="description">' . esc_html__( 'None of them carries the Privacy Policy Compliance tick because the form did not ask. For the Confirmed ones the signed Collaboration Agreement is the basis, recorded per institution in the pipeline\'s agreement column.', 'wpcredits-program-manager' ) . '</p>';

		printf(
			'<p class="description">%s</p>',
			esc_html(
				sprintf(
					/* translators: %s: number of records. */
					_n(
						'Since then, %s record has been created without the tick, which is how a record entered by hand in the grid looks.',
						'Since then, %s records have been created without the tick, which is how records entered by hand in the grid look.',
						$counts['since_without'],
						'wpcredits-program-manager'
					),
					number_format_i18n( $counts['since_without'] )
				)
			)
		);

		echo '</div>';
	}

	/**
	 * Institutions whose site-side agreement state and Airtable's disagree.
	 *
	 * Each one is locked until the two agree, which is the point: a manager typing Revoked
	 * into the grid must lock, and a site-side revoke must survive the next rebuild.
	 *
	 * @param array $index The pipeline index, for the names.
	 */
	private function render_discrepancies( array $index ) {
		$discrepancies = WPCPM_Institution_Agreement::discrepancies();
		$read          = isset( $index['read'] ) ? (int) $index['read'] : 0;

		echo '<div class="wpcpm-card">';
		printf(
			'<h2>%1$s <span class="wpcpm-count">%2$s</span></h2>',
			esc_html__( 'Agreement discrepancies', 'wpcredits-program-manager' ),
			esc_html( number_format_i18n( count( WPCPM_Test_Institutions::real_keys( $discrepancies ) ) ) )
		);
		// Once the site keeps the record, the other side is the status the site's list of institutions holds (1.123.102).
		$on_site = WPCPM_Institutions_Index::on_site();

		echo '<p class="description">' . esc_html(
			$on_site
				? __( 'An institution is settled only when its agreement\'s own record and the agreement status in the site\'s list of institutions agree. These are the ones where they do not; each is locked until they do.', 'wpcredits-program-manager' )
				: __( 'An institution is settled only when the site\'s record and Airtable\'s Agreement Status agree. These are the ones where they do not; each is locked until they do.', 'wpcredits-program-manager' )
		) . '</p>';

		$this->read_line( $read, __( 'Pipeline index', 'wpcredits-program-manager' ) );

		if ( empty( $discrepancies ) ) {
			echo '<p>' . esc_html( $on_site ? __( 'The agreement records and the site\'s list of institutions agree on every agreement.', 'wpcredits-program-manager' ) : __( 'The site and Airtable agree on every agreement.', 'wpcredits-program-manager' ) ) . '</p>';
			echo '</div>';

			return;
		}

		echo '<table class="widefat striped wpcpm-list"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Institution', 'wpcredits-program-manager' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'On the site', 'wpcredits-program-manager' ) . '</th>';
		echo '<th scope="col">' . esc_html( $on_site ? __( 'In the site\'s list', 'wpcredits-program-manager' ) : __( 'In Airtable', 'wpcredits-program-manager' ) ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $discrepancies as $record_id => $sides ) {
			$site     = isset( $sides['site_state'] ) ? (string) $sides['site_state'] : '';
			$airtable = isset( $sides['airtable_status'] ) ? (string) $sides['airtable_status'] : '';
			$plain    = self::institution_name( (string) $record_id );

			printf(
				'<tr><td>%1$s%2$s<br /><code>%3$s</code></td><td>%4$s</td><td>%5$s</td></tr>',
				esc_html( $plain ),
				WPCPM_Test_Institutions::mark( $plain ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mark() escapes its classes, title and word.
				esc_html( (string) $record_id ),
				esc_html( '' !== $site ? $site : __( '(nothing recorded)', 'wpcredits-program-manager' ) ),
				esc_html( '' !== $airtable ? $airtable : __( '(empty)', 'wpcredits-program-manager' ) )
			);
		}

		echo '</tbody></table>';
		echo '</div>';
	}

	/**
	 * Every semester report on the site: whose it is, which semester, and how far along.
	 *
	 * A manager's one list of what the institutions are writing. The reports themselves are
	 * edited on the dashboard and nowhere else, so each row opens there through the switcher
	 * rather than in wp-admin: there is no wp-admin screen for the post type, on purpose, and a
	 * second place to edit a document several people share is a second place for them to
	 * overwrite each other.
	 *
	 * Both dates are shown because they answer different questions. *Drafted* is how old the
	 * numbers are; *last edited* is whether anybody has written anything since. A report
	 * generated in July and never edited is one nobody has picked up.
	 *
	 * The number beside the heading is the drafts waiting for review, the number the
	 * Administrator Dashboard's strip gives as "Semester reports to review" and its Semester
	 * reports card lists under "To review". That card's own number adds the semesters due for
	 * drafting, which this heading does not. The list under the heading holds every draft and
	 * the newest approved reports.
	 */
	private function render_semester_reports() {
		// `private` by name rather than `any`: it is the one status a report is ever written
		// with, and `any` would also bring back a report somebody had trashed by hand, which
		// is a document that has been withdrawn rather than one to list.
		//
		// `-1`: one report per institution per semester, so even every institution the program
		// has ever had, reporting every semester it has run, is a few hundred rows at most, and
		// a draft must never fall off the manager's queue for being older than the newest
		// sixty edits.
		$posts = get_posts(
			array(
				'post_type'        => WPCPM_Semester_Report::POST_TYPE,
				'post_status'      => 'private',
				'posts_per_page'   => -1,
				'orderby'          => 'modified',
				'order'            => 'DESC',
				'suppress_filters' => false,
			)
		);

		// Partitioned rather than sorted in place, because the two halves are kept to different
		// rules below: every draft, whatever its date, and only the newest REPORTS_SHOWN of the
		// approved ones. Each half is sorted on its own so neither reading relies on the other.
		$drafts   = array();
		$approved = array();

		foreach ( $posts as $post ) {
			if ( WPCPM_Semester_Report::STATE_APPROVED === WPCPM_Semester_Report::state( $post ) ) {
				$approved[] = $post;
			} else {
				$drafts[] = $post;
			}
		}

		$by_modified_desc = static function ( $a, $b ) {
			return strcmp( (string) $b->post_modified_gmt, (string) $a->post_modified_gmt );
		};

		usort( $drafts, $by_modified_desc );
		usort( $approved, $by_modified_desc );

		$approved_total = count( $approved );
		$approved       = array_slice( $approved, 0, self::REPORTS_SHOWN );

		// What is counted is the real institutions' reports: the test institutions' are drawn, marked, and
		// left out of the heading's number and of the window's sentence. The window's own condition below
		// stays on the reports drawn, test ones included, since it says whether the list was cut.
		$tests         = array_fill_keys( WPCPM_Test_Institutions::test_ids(), true );
		$is_real       = static function ( $post ) use ( $tests ) {
			return ! isset( $tests[ WPCPM_Semester_Report::institution_of( $post ) ] );
		};
		$real_drafts   = count( array_filter( $drafts, $is_real ) );
		$real_approved = count( array_filter( $approved, $is_real ) );

		// Drafts first, whatever their date: this card is the manager's queue since the
		// approval design, and the thing waiting for them belongs above the thing that is done.
		// Every draft is here; only the approved half above was capped.
		$posts = array_merge( $drafts, $approved );

		echo '<div class="wpcpm-card">';
		printf(
			'<h2>%1$s <span class="wpcpm-count">%2$s</span></h2>',
			esc_html__( 'Semester reports', 'wpcredits-program-manager' ),
			esc_html( number_format_i18n( $real_drafts ) )
		);
		echo '<p class="description">' . esc_html__( 'The site drafts a report when a semester ends; an Administrator reviews and approves it on the Institution Dashboard, and only then does the institution see it. Each report opens there as that institution.', 'wpcredits-program-manager' ) . '</p>';

		if ( empty( $posts ) ) {
			echo '<p>' . esc_html__( 'No report has been drafted yet.', 'wpcredits-program-manager' ) . '</p>';
		} else {
			if ( $approved_total > count( $approved ) ) {
				printf(
					'<p class="description">%s</p>',
					esc_html(
						sprintf(
							/* translators: %s: how many approved reports are listed. */
							__( 'Every draft is listed, and the %s most recently edited approved reports.', 'wpcredits-program-manager' ),
							number_format_i18n( $real_approved )
						)
					)
				);
			}

			// Design spec section 14, open question 2: the consent request is a program manager's
			// to send and nobody else's, so this is the only screen it is offered on.
			printf(
				'<p class="description">%s</p>',
				esc_html(
					sprintf(
						/* translators: %s: a number of messages. */
						__( 'Asking writes one short message to each student in that semester who wrote feedback and has not said whether it may be used. Nobody is asked twice in thirty days, and at most %s go out at a time; the rest follow shortly.', 'wpcredits-program-manager' ),
						number_format_i18n( WPCPM_Semester_Report_Screen::ASK_PER_RUN )
					)
				)
			);

			echo '<table class="widefat striped wpcpm-list"><thead><tr>';
			echo '<th scope="col">' . esc_html__( 'Institution', 'wpcredits-program-manager' ) . '</th>';
			echo '<th scope="col">' . esc_html__( 'Semester', 'wpcredits-program-manager' ) . '</th>';
			echo '<th scope="col">' . esc_html__( 'State', 'wpcredits-program-manager' ) . '</th>';
			echo '<th scope="col">' . esc_html__( 'Drafted', 'wpcredits-program-manager' ) . '</th>';
			echo '<th scope="col">' . esc_html__( 'Last edited', 'wpcredits-program-manager' ) . '</th>';
			echo '<th scope="col">' . esc_html__( 'Consent', 'wpcredits-program-manager' ) . '</th>';
			echo '</tr></thead><tbody>';

			foreach ( $posts as $post ) {
				$this->render_semester_report_row( $post );
			}

			echo '</tbody></table>';
		}

		$this->render_report_due();
		$this->render_report_log();

		echo '</div>';
	}

	/**
	 * One row of the semester reports card.
	 *
	 * @param WP_Post $post The report.
	 */
	private function render_semester_report_row( WP_Post $post ) {
		$record = WPCPM_Semester_Report::institution_of( $post );
		$cohort = WPCPM_Semester_Report::cohort_of( $post );
		$name   = '' !== $record ? self::institution_name( $record ) : '';
		// What decides the mark: the index's name, else the record ID (a remembered test record keeps its
		// mark after its row left the index), never the placeholder below.
		$judged = $name;
		$name   = '' !== $name ? $name : __( '(institution not in the index)', 'wpcredits-program-manager' );

		// The switcher argument, because `resolve_institution()` is what places a manager on
		// somebody else's dashboard and it reads that one argument and nothing else.
		$url = WPCPM_Semester_Report_Screen::report_url( $cohort );
		$url = ( '' !== $url && '' !== $record ) ? add_query_arg( array( WPCPM_Institution_Roster::ARG_VIEW => $record ), $url ) : '';

		$label     = '' !== $cohort ? WPCPM_Cohort::label( $cohort ) : __( '(no semester recorded)', 'wpcredits-program-manager' );
		$generated = WPCPM_Semester_Report::generated_at( $post );
		$edited    = (int) get_post_modified_time( 'U', true, $post );
		$state     = WPCPM_Semester_Report::state( $post );
		$format    = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$origin    = WPCPM_Semester_Report::ORIGIN_AUTO === WPCPM_Semester_Report::origin_of( $post )
			? __( 'by the site', 'wpcredits-program-manager' )
			: __( 'by an Administrator', 'wpcredits-program-manager' );

		printf(
			'<tr><td>%1$s%2$s<br /><code>%3$s</code></td><td>%4$s%5$s</td><td>%6$s</td><td>%7$s<br /><span class="description">%8$s</span></td><td>%9$s</td><td>',
			'' !== $url
				? sprintf( '<a href="%1$s">%2$s</a>', esc_url( $url ), esc_html( $name ) )
				: esc_html( $name ),
			WPCPM_Test_Institutions::mark( $judged ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mark() escapes its classes, title and word.
			esc_html( '' !== $record ? $record : '-' ),
			esc_html( $label ),
			'' !== $cohort ? sprintf( ' <code>%s</code>', esc_html( $cohort ) ) : '',
			esc_html( WPCPM_Semester_Report::state_label( $state ) ),
			esc_html( $generated ? wp_date( $format, $generated ) : __( 'not yet', 'wpcredits-program-manager' ) ),
			esc_html( $origin ),
			esc_html( $edited ? wp_date( $format, $edited ) : __( 'never', 'wpcredits-program-manager' ) )
		);

		// Offered whatever state the report is in, including approved, and deliberately: this
		// asks students a question, it changes no word of the document, and the answers reach
		// the document through the consent re-check every render makes.
		WPCPM_Semester_Report_Screen::render_ask_form( $post->ID );

		echo '</td></tr>';
	}

	/**
	 * The cohorts the job would draft tonight, each with a Draft now button.
	 */
	private function render_report_due() {
		$due = WPCPM_Semester_Report::due( wp_date( 'Y-m-d' ) );

		printf( '<h3>%s</h3>', esc_html__( 'Due for drafting', 'wpcredits-program-manager' ) );

		if ( empty( $due ) ) {
			echo '<p class="description">' . esc_html__( 'Nothing is waiting: every finished semester has a report, or is not finished yet.', 'wpcredits-program-manager' ) . '</p>';
		} else {
			echo '<table class="widefat striped wpcpm-list"><thead><tr>';
			echo '<th scope="col">' . esc_html__( 'Institution', 'wpcredits-program-manager' ) . '</th>';
			echo '<th scope="col">' . esc_html__( 'Semester', 'wpcredits-program-manager' ) . '</th>';
			echo '<th scope="col">' . esc_html__( 'Still in progress', 'wpcredits-program-manager' ) . '</th>';
			echo '<th scope="col"></th>';
			echo '</tr></thead><tbody>';

			foreach ( $due as $pair ) {
				$name = self::institution_name( $pair['institution'] );

				printf(
					'<tr><td>%1$s%2$s<br /><code>%3$s</code></td><td>%4$s</td><td>%5$s</td><td>',
					esc_html( '' !== $name ? $name : __( '(institution not in the index)', 'wpcredits-program-manager' ) ),
					WPCPM_Test_Institutions::mark( $name ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mark() escapes its classes, title and word.
					esc_html( $pair['institution'] ),
					esc_html( WPCPM_Cohort::label( $pair['cohort'] ) ),
					esc_html( number_format_i18n( (int) $pair['in_progress'] ) )
				);

				WPCPM_Semester_Report_Screen::render_draft_form( $pair['institution'], $pair['cohort'] );

				echo '</td></tr>';
			}

			echo '</tbody></table>';
		}

		// Offered here too, whatever due() says tonight: a manager who wants a semester due()
		// has not reached yet, or one it offered weeks ago that nobody pressed, should not have
		// to wait for the job.
		printf( '<h3>%s</h3>', esc_html__( 'Draft any semester', 'wpcredits-program-manager' ) );
		WPCPM_Semester_Report_Screen::render_draft_picker();
	}

	/**
	 * The last twenty things that happened to a report.
	 */
	private function render_report_log() {
		$entries = array_slice( WPCPM_Semester_Report::log_entries(), 0, 20 );
		$format  = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );

		printf( '<h3>%s</h3>', esc_html__( 'Report log', 'wpcredits-program-manager' ) );

		if ( empty( $entries ) ) {
			echo '<p class="description">' . esc_html__( 'Nothing yet.', 'wpcredits-program-manager' ) . '</p>';

			return;
		}

		echo '<ul class="wpcpm-log">';

		foreach ( $entries as $entry ) {
			$actor = ! empty( $entry['actor'] ) ? get_user_by( 'id', (int) $entry['actor'] ) : false;
			$name  = self::institution_name( isset( $entry['institution'] ) ? $entry['institution'] : '' );

			printf(
				'<li>%1$s: <strong>%2$s</strong>, %3$s, %4$s, %5$s%6$s</li>',
				esc_html( wp_date( $format, isset( $entry['at'] ) ? (int) $entry['at'] : 0 ) ),
				esc_html( isset( $entry['event'] ) ? str_replace( '_', ' ', (string) $entry['event'] ) : '' ),
				esc_html( '' !== $name ? $name : ( isset( $entry['institution'] ) ? $entry['institution'] : '' ) ),
				esc_html( isset( $entry['cohort'] ) ? WPCPM_Cohort::label( $entry['cohort'] ) : '' ),
				esc_html( $actor instanceof WP_User ? $actor->display_name : __( 'the site', 'wpcredits-program-manager' ) ),
				! empty( $entry['why'] ) ? esc_html( ': ' . $entry['why'] ) : ''
			);
		}

		echo '</ul>';
	}

	/**
	 * The plugin's copy of the Collaboration Agreement: version, read date, source, checksum.
	 *
	 * The Doc is linked from the `agreement_doc_url` setting and compared with nothing: anyone
	 * holding its link can edit it, so it is read beside the plugin's copy by a person, and what
	 * the copy says is pinned by the checksum the plugin's tests check.
	 *
	 * @param array $index The pipeline index, for the institutions listed per signed version.
	 */
	private function render_template( array $index ) {
		echo '<div class="wpcpm-card">';
		echo '<h2>' . esc_html__( 'Agreement template', 'wpcredits-program-manager' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'The program\'s Google Doc is the master for what the agreement says; the plugin\'s copy is the master for what the site generates. The version is the Doc\'s modified date when the copy was taken.', 'wpcredits-program-manager' ) . '</p>';

		$languages = WPCPM_Agreement_Template::languages();
		$generated = array();

		if ( empty( $languages ) ) {
			echo '<p class="wpcpm-warning">' . esc_html__( 'No agreement template file was found.', 'wpcredits-program-manager' ) . '</p>';
		}

		foreach ( $languages as $language ) {
			$template = WPCPM_Agreement_Template::load( $language );

			if ( is_wp_error( $template ) ) {
				printf(
					'<p class="wpcpm-warning"><code>%1$s</code>: %2$s</p>',
					esc_html( $language ),
					esc_html( $template->get_error_message() )
				);

				continue;
			}

			$generated[] = sprintf(
				/* translators: 1: template version, 2: language code. */
				__( '%1$s (%2$s)', 'wpcredits-program-manager' ),
				WPCPM_Agreement_Template::version( $template ),
				$language
			);

			echo '<table class="wpcpm-table"><tbody>';
			printf( '<tr><th scope="row">%1$s</th><td><code>%2$s</code></td></tr>', esc_html__( 'Language', 'wpcredits-program-manager' ), esc_html( $language ) );
			printf( '<tr><th scope="row">%1$s</th><td>%2$s</td></tr>', esc_html__( 'Version', 'wpcredits-program-manager' ), esc_html( WPCPM_Agreement_Template::version( $template ) ) );
			printf( '<tr><th scope="row">%1$s</th><td>%2$s</td></tr>', esc_html__( 'Copied from the Doc on', 'wpcredits-program-manager' ), esc_html( isset( $template['read'] ) ? (string) $template['read'] : '' ) );
			// The template names where it came from in words; the address itself is a setting,
			// because the document is editable by anyone holding its link and this plugin's source
			// is public. A site that has been given the link shows it, and one that has not says
			// so rather than rendering an empty anchor.
			$doc = (string) WPCPM_Settings::get_value( 'agreement_doc_url', '' );

			printf(
				'<tr><th scope="row">%1$s</th><td>%2$s%3$s</td></tr>',
				esc_html__( 'Source', 'wpcredits-program-manager' ),
				esc_html( isset( $template['source'] ) ? (string) $template['source'] : '' ),
				'' !== $doc
					? sprintf(
						' <a href="%1$s" target="_blank" rel="noopener">%2$s</a>',
						esc_url( $doc ),
						esc_html__( 'Open it', 'wpcredits-program-manager' )
					)
					: sprintf(
						' <span class="wpcpm-inst-muted">%s</span>',
						esc_html__( '(its address is a setting, not carried in the code)', 'wpcredits-program-manager' )
					)
			);
			printf(
				'<tr><th scope="row">%1$s</th><td><code>%2$s</code> <span class="wpcpm-inst-muted">%3$s</span></td></tr>',
				esc_html__( 'Checksum', 'wpcredits-program-manager' ),
				esc_html( substr( WPCPM_Agreement_Template::checksum( $template ), 0, 12 ) ),
				esc_html__( '(the start of the fingerprint the plugin\'s tests check, which changes only when a word of the agreement does)', 'wpcredits-program-manager' )
			);
			echo '</tbody></table>';
		}

		$this->render_template_versions(
			isset( $index['rows'] ) && is_array( $index['rows'] ) ? $index['rows'] : array(),
			isset( $index['read'] ) ? (int) $index['read'] : 0,
			$generated
		);

		echo '</div>';
	}

	/**
	 * The institutions behind each Agreement Template Version, newest version first.
	 *
	 * Step four of keeping the plugin's copy in step with the Doc: after a wording change,
	 * the institutions that signed the old one are a list a manager reads and decides about.
	 * The module reports the split and never asks anybody to re-sign, because whether a
	 * changed sentence is worth a second signature is a program decision, not a plugin's.
	 *
	 * Only rows whose agreement block says something are grouped. A record at First Contact
	 * Made carries an empty block, and counting it beside the bespoke and legacy copies would
	 * claim the program holds an agreement it has never asked for. Among the ones it does
	 * hold, an empty version is a bespoke or a legacy agreement: signed paper that did not
	 * come from this template, and named as such rather than as "unknown".
	 *
	 * @param array $rows      Index rows.
	 * @param int   $read      Unix time the pipeline index was read.
	 * @param array $generated The version the plugin generates today, one entry per language.
	 */
	private function render_template_versions( array $rows, $read, array $generated ) {
		$by_version = array();
		$real_count = array();

		foreach ( $rows as $row ) {
			$agreement = isset( $row['agreement'] ) && is_array( $row['agreement'] ) ? $row['agreement'] : array();

			if ( ! self::has_agreement( $agreement ) ) {
				continue;
			}

			$version = isset( $agreement['template_version'] ) ? trim( (string) $agreement['template_version'] ) : '';

			$record_id = isset( $row['record_id'] ) ? (string) $row['record_id'] : '';

			// Judged by the name the row holds, which reads nothing, for every institution with an agreement:
			// each is named, a test one labeled, and only the real ones are counted.
			$name = isset( $row['name'] ) ? (string) $row['name'] : '';

			$by_version[ $version ][] = WPCPM_Test_Institutions::label( self::institution_name( $record_id ), $name );

			if ( ! isset( $real_count[ $version ] ) ) {
				$real_count[ $version ] = 0;
			}

			if ( ! WPCPM_Test_Institutions::is_test( $name ) ) {
				++$real_count[ $version ];
			}
		}

		echo '<h3>' . esc_html__( 'Institutions per template version', 'wpcredits-program-manager' ) . '</h3>';

		if ( ! empty( $generated ) ) {
			printf(
				'<p class="description">%s</p>',
				esc_html(
					sprintf(
						/* translators: %s: version and language, e.g. "2025-11-04 (en)". */
						__( 'The site generates %s today, so anything listed below it was signed against wording the program has changed since.', 'wpcredits-program-manager' ),
						implode( ', ', $generated )
					)
				)
			);
		}

		$this->read_line( $read, __( 'Pipeline index', 'wpcredits-program-manager' ) );

		if ( empty( $by_version ) ) {
			echo '<p>' . esc_html__( 'No institution has an agreement recorded, so no template version has been signed yet.', 'wpcredits-program-manager' ) . '</p>';

			return;
		}

		// Descending as strings: a version is the Doc's modified date, so the newest sorts
		// first, and the empty key lands last on its own without a rule of its own.
		krsort( $by_version, SORT_STRING );

		echo '<table class="wpcpm-table wpcpm-inst-versions"><tbody>';

		foreach ( $by_version as $version => $names ) {
			$version = trim( (string) $version );

			printf(
				'<tr><th scope="row">%1$s</th><td>%2$s <span class="wpcpm-inst-muted">(%3$s)</span></td></tr>',
				'' !== $version
					? esc_html( $version )
					: esc_html__( 'No version recorded (the bespoke and legacy agreements)', 'wpcredits-program-manager' ),
				esc_html( number_format_i18n( isset( $real_count[ $version ] ) ? $real_count[ $version ] : 0 ) ),
				esc_html( implode( ', ', $names ) )
			);
		}

		echo '</tbody></table>';
	}

	/**
	 * The storage card: what the host does with a direct request to the private directory.
	 */
	private function render_storage() {
		$result = WPCPM_Private_Files::probe_result();
		$path   = WPCPM_Private_Files::url_path();

		echo '<div class="wpcpm-card">';
		echo '<h2>' . esc_html__( 'Storage', 'wpcredits-program-manager' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Signed agreements are stored under the uploads directory, in a folder whose name begins with a dot, and every file is encrypted before it is written. They are handed out only by the plugin, which checks who is asking. The probe writes a throwaway file, requests it the way a stranger would, and records the answer.', 'wpcredits-program-manager' ) . '</p>';

		// The encryption is the control that does not depend on the host, so it is stated first
		// and stated as a fact about this site rather than as a promise about the directory.
		if ( WPCPM_Private_Files::can_encrypt() ) {
			printf(
				'<p class="wpcpm-inst-status wpcpm-inst-status--ok">%s</p>',
				esc_html__( 'Stored files are encrypted with AES-256-GCM. The key is held on this site and never leaves it, so a copy of the file taken from disk is unreadable without it.', 'wpcredits-program-manager' )
			);
		} else {
			printf(
				'<p class="wpcpm-warning wpcpm-inst-status wpcpm-inst-status--warn">%s</p>',
				esc_html__( 'This site cannot encrypt stored files: PHP here has no OpenSSL support for AES-256-GCM. Uploads are refused rather than stored in the clear. Ask the host to enable it.', 'wpcredits-program-manager' )
			);
		}

		if ( null === $result ) {
			echo '<p>' . esc_html__( 'The probe has not run yet.', 'wpcredits-program-manager' ) . '</p>';
		} else {
			$verdict = WPCPM_Private_Files::verdict( $result );
			$when    = $result['time'] ? wp_date( 'Y-m-d H:i', $result['time'] ) : '';
			$control = isset( $result['control_status'] ) ? (int) $result['control_status'] : 0;

			if ( 'blocked' === $verdict ) {
				printf(
					'<p class="wpcpm-inst-status wpcpm-inst-status--ok">%s</p>',
					esc_html(
						sprintf(
							/* translators: 1: HTTP status code, 2: date and time. */
							__( 'The host refuses direct requests to the private directory (HTTP %1$d on %2$s).', 'wpcredits-program-manager' ),
							$result['status'],
							$when
						)
					)
				);

				// Without the control the refusal could be the host blocking all of uploads, and
				// the card would be crediting the directory name for something else entirely.
				if ( $control >= 200 && $control < 300 ) {
					printf(
						'<p class="description">%s</p>',
						esc_html(
							sprintf(
								/* translators: %d: HTTP status code. */
								__( 'The same file in a folder without the leading dot answers HTTP %d on this host, so the dot is what makes the difference. It is a host behavior rather than a promise, which is why the files are encrypted as well.', 'wpcredits-program-manager' ),
								$control
							)
						)
					);
				}
			} elseif ( 'served' === $verdict ) {
				printf(
					'<p class="wpcpm-warning wpcpm-inst-status wpcpm-inst-status--warn">%s</p>',
					esc_html(
						sprintf(
							/* translators: 1: HTTP status code, 2: date and time, 3: the directory path. */
							__( 'The host hands out files in the private directory to anyone who asks (HTTP %1$d on %2$s). What it hands over is encrypted, and the names are unguessable, so nothing readable is exposed. Even so, %3$s should not be reachable: tell the host, and do not store anything here that is not encrypted by this plugin.', 'wpcredits-program-manager' ),
							$result['status'],
							$when,
							$path
						)
					)
				);
			} else {
				printf(
					'<p class="wpcpm-inst-status wpcpm-inst-status--unknown">%s</p>',
					esc_html(
						'' !== $result['error']
							? sprintf(
								/* translators: 1: date and time, 2: error message. */
								__( 'The probe could not tell what the host does (on %1$s): %2$s', 'wpcredits-program-manager' ),
								$when,
								$result['error']
							)
							: sprintf(
								/* translators: 1: HTTP status code, 2: date and time. */
								__( 'The probe could not tell what the host does: it answered HTTP %1$d on %2$s, which is neither a refusal nor the file.', 'wpcredits-program-manager' ),
								$result['status'],
								$when
							)
					)
				);
			}
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION_PROBE );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION_PROBE ) . '" />';
		$this->tab_field( 'sync' );
		submit_button( __( 'Run probe', 'wpcredits-program-manager' ), 'secondary', 'submit', false );
		echo '</form>';

		echo '</div>';
	}

	/*
	 * Helpers
	 * --------------------------------------------------------------------
	 */

	/**
	 * Print when a set of numbers was read, so a stale count never looks fresh.
	 *
	 * @param int    $read Unix time the source was read, or 0 for never.
	 * @param string $what What was read, e.g. "Pipeline index".
	 */
	private function read_line( $read, $what ) {
		if ( ! $read ) {
			printf(
				'<p class="wpcpm-inst-read">%s</p>',
				esc_html(
					sprintf(
						/* translators: %s: what was read, e.g. "Pipeline index". */
						__( '%s: not read yet.', 'wpcredits-program-manager' ),
						$what
					)
				)
			);

			return;
		}

		printf(
			'<p class="wpcpm-inst-read">%s</p>',
			esc_html(
				sprintf(
					/* translators: 1: what was read, 2: date and time, 3: human-readable time difference. */
					__( '%1$s: read %2$s (%3$s ago).', 'wpcredits-program-manager' ),
					$what,
					wp_date( 'Y-m-d H:i', $read ),
					human_time_diff( $read, time() )
				)
			)
		);
	}

	/**
	 * The index rows the Pipeline tab counts: those whose stage, trimmed, is not one of
	 * `UNCOUNTED_STAGES` and that are not a test institution's, keyed as given.
	 *
	 * Trimmed because the base stores what was typed, and a stage with a space after it is the stage
	 * it names: "SPAM " is left out as "SPAM" is. A stage the list does not know is counted, so a
	 * stage the base grows later shows in the totals rather than vanishing from them. A test
	 * institution (a name that starts with the word TEST in capitals) is left out wherever its stage:
	 * it is listed and marked, and counted nowhere.
	 *
	 * @param array $rows Index rows, keyed by record ID.
	 * @return array The counted rows.
	 */
	public static function counted_rows( array $rows ) {
		return WPCPM_Test_Institutions::real_keys( self::at_counted_stage( $rows ) );
	}

	/**
	 * The index rows whose stage, trimmed, is not one of `UNCOUNTED_STAGES`, test institutions
	 * included, keyed as given: the rows a list at a counted stage draws, before the real ones are
	 * counted (`counted_rows()`).
	 *
	 * @param array $rows Index rows.
	 * @return array
	 */
	private static function at_counted_stage( array $rows ) {
		return array_filter(
			$rows,
			static function ( $row ) {
				$stage = is_array( $row ) && isset( $row['stage'] ) ? trim( (string) $row['stage'] ) : '';

				return ! in_array( $stage, self::UNCOUNTED_STAGES, true );
			}
		);
	}

	/**
	 * A stage's name as printed, with the empty stage named.
	 *
	 * Public for the Administrator Dashboard's card, which names a matching school's stage in this screen's words.
	 *
	 * @param string $stage The stage as stored.
	 * @return string
	 */
	public static function stage_label( $stage ) {
		$stage = trim( (string) $stage );

		return '' !== $stage ? $stage : __( 'No stage', 'wpcredits-program-manager' );
	}

	/**
	 * How a school matched an application, in words (`WPCPM_Institution_Approval::matched_by()`): its name, its
	 * contact email, or both. The words after "matched by", here and on the Administrator Dashboard's card.
	 *
	 * @param string $by `name`, `email` or `both`; anything else reads as the name.
	 * @return string
	 */
	public static function match_words( $by ) {
		if ( 'both' === $by ) {
			return __( 'its name and its contact email', 'wpcredits-program-manager' );
		}

		return 'email' === $by ? __( 'its contact email', 'wpcredits-program-manager' ) : __( 'its name', 'wpcredits-program-manager' );
	}

	/**
	 * How many members a school has, in words, here and on the Administrator Dashboard's card.
	 *
	 * @param int $count How many accounts act for it.
	 * @return string
	 */
	public static function member_words( $count ) {
		$count = max( 0, (int) $count );

		if ( 0 === $count ) {
			return __( 'no members', 'wpcredits-program-manager' );
		}

		/* translators: %d: how many members a school has. */
		return sprintf( _n( '%d member', '%d members', $count, 'wpcredits-program-manager' ), $count );
	}

	/**
	 * An institution's name from the index, trimmed, or its record ID when the index has none.
	 *
	 * @param string $record_id Institutions record ID.
	 * @return string
	 */
	private static function institution_name( $record_id ) {
		$row = WPCPM_Institutions_Index::row( $record_id );

		if ( is_array( $row ) && isset( $row['name'] ) && '' !== trim( (string) $row['name'] ) ) {
			return trim( (string) $row['name'] );
		}

		return $record_id;
	}

	/**
	 * Whether a summary is one of the two states that settle an institution.
	 *
	 * @param array $summary From `WPCPM_Institution_Agreement::summary()`.
	 * @return bool
	 */
	private static function is_settled_summary( array $summary ) {
		$state = isset( $summary['state'] ) ? (string) $summary['state'] : '';

		return in_array( $state, array( WPCPM_Institution_Agreement::SUMMARY_ACCEPTED, WPCPM_Institution_Agreement::SUMMARY_ON_FILE ), true );
	}

	/**
	 * The Confirmed rows whose agreement is not recorded, keyed as the index keys them.
	 *
	 * The filter link's count and the filtered view read the same list, so they cannot
	 * disagree. Forty-two rows on day one, every real Confirmed institution being legacy. The list
	 * holds a test institution's row if one is Confirmed with no agreement, so the view lists it,
	 * marked; the callers count the real ones (`render_pipeline()`).
	 *
	 * @param array $rows      Index rows.
	 * @param array $summaries Summaries keyed by record ID.
	 * @return array
	 */
	private static function agreement_gap( array $rows, array $summaries ) {
		$gap = array();

		foreach ( $rows as $record_id => $row ) {
			if ( ! isset( $row['stage'] ) || 'Confirmed' !== trim( (string) $row['stage'] ) ) {
				continue;
			}

			$summary = isset( $summaries[ $record_id ] ) && is_array( $summaries[ $record_id ] ) ? $summaries[ $record_id ] : array();

			if ( ! self::is_settled_summary( $summary ) ) {
				$gap[ $record_id ] = $row;
			}
		}

		return $gap;
	}

	/**
	 * Whether an index row's agreement block describes an agreement at all.
	 *
	 * Any one of the eight columns being filled is the base saying there is one; all of them
	 * empty is a record nobody has asked for an agreement from yet.
	 *
	 * @param array $agreement An index row's `agreement` block.
	 * @return bool
	 */
	private static function has_agreement( array $agreement ) {
		foreach ( $agreement as $value ) {
			if ( is_string( $value ) ? '' !== trim( $value ) : ! empty( $value ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The two membership counts the manager backstop is measured by.
	 *
	 * One pass and one `members_of()` call per institution, because both counts need the
	 * same answer and that call is a query each. `members_of()` returns the accounts whose
	 * stamp names this institution and whose flag is live, so an institution missing from it
	 * has nobody at all: the count the design says pages a manager.
	 *
	 * A contact who is not a member is Airtable naming an address for the institution that
	 * belongs to no account acting for it. Both sides are lowercased and trimmed before they
	 * are compared: the index row's address already is, an account's is whatever the person
	 * typed when they registered, and a case difference is not a different person.
	 *
	 * @param array $rows Index rows.
	 * @return array{no_member: int, contact_not_member: int}
	 */
	private static function membership_gaps( array $rows ) {
		$gaps = array(
			'no_member'          => 0,
			'contact_not_member' => 0,
		);

		foreach ( $rows as $row ) {
			$members = WPCPM_Institution_Members::members_of( isset( $row['record_id'] ) ? (string) $row['record_id'] : '' );

			if ( empty( $members ) ) {
				++$gaps['no_member'];
			}

			$contact = isset( $row['contact_email'] ) ? strtolower( trim( (string) $row['contact_email'] ) ) : '';

			if ( '' === $contact ) {
				continue;
			}

			$is_member = false;

			foreach ( $members as $member ) {
				if ( $member instanceof WP_User && strtolower( trim( (string) $member->user_email ) ) === $contact ) {
					$is_member = true;
					break;
				}
			}

			if ( ! $is_member ) {
				++$gaps['contact_not_member'];
			}
		}

		return $gaps;
	}

	/**
	 * Where a count that joins the index to the live stamps came from.
	 *
	 * Two sources in one number: the institutions and the addresses Airtable names for them
	 * are as the last sync read them, the memberships are as they are right now. Saying only
	 * one of the two would let the stale half look as fresh as the live one.
	 *
	 * Public, so the Accounts tab's No account view, which joins the two as well, says it in the same
	 * words (`WPCPM_Institutions_Table`).
	 *
	 * @param int $read Unix time the pipeline index was read, or 0 for never.
	 * @return string
	 */
	public static function membership_read_line( $read ) {
		if ( ! $read ) {
			return __( '(the pipeline index has not been read yet; memberships counted now)', 'wpcredits-program-manager' );
		}

		return sprintf(
			/* translators: %s: date and time the pipeline index was read. */
			__( '(from the pipeline index read %s; memberships counted now)', 'wpcredits-program-manager' ),
			wp_date( 'Y-m-d H:i', $read )
		);
	}

	/**
	 * The consent report's numbers, from the index.
	 *
	 * Dates compare as strings: both sides are `Y-m-d`, and a timestamp comparison would let
	 * the site's timezone move a record created near midnight across the boundary.
	 *
	 * @param array $rows Index rows.
	 * @return array{before: int, before_confirmed: int, since_without: int}
	 */
	private static function consent_counts( array $rows ) {
		$counts = array(
			'before'           => 0,
			'before_confirmed' => 0,
			'since_without'    => 0,
		);

		foreach ( $rows as $row ) {
			$created = isset( $row['created'] ) ? (string) $row['created'] : '';
			$consent = ! empty( $row['consent'] );

			if ( $consent || '' === $created ) {
				continue;
			}

			if ( strcmp( $created, self::CONSENT_QUESTION_ADDED ) < 0 ) {
				++$counts['before'];

				if ( isset( $row['stage'] ) && 'Confirmed' === trim( (string) $row['stage'] ) ) {
					++$counts['before_confirmed'];
				}
			} else {
				++$counts['since_without'];
			}
		}

		return $counts;
	}

	/**
	 * A per-status split as one line, e.g. "Not moving forward 15, (empty) 7, Graduate 6".
	 *
	 * @param array $by_status Status => count.
	 * @return string
	 */
	private static function breakdown( array $by_status ) {
		$parts = array();

		arsort( $by_status, SORT_NUMERIC );

		foreach ( $by_status as $status => $count ) {
			$status  = trim( (string) $status );
			$parts[] = sprintf(
				'%1$s %2$s',
				'' !== $status ? $status : __( '(empty)', 'wpcredits-program-manager' ),
				number_format_i18n( (int) $count )
			);
		}

		return implode( ', ', $parts );
	}

	/**
	 * How many accounts the program tracks carry no institution stamp.
	 *
	 * `NOT EXISTS` and not `= ''`: the stamp is deleted rather than written empty when a
	 * student has no institution, precisely so this query has one meaning.
	 *
	 * Tracked is the whole point of the number. Holding the Student role is not enough:
	 * `revoke_departed()` deletes the stamp of a student the last run did not see at all,
	 * sets the active flag to 0 and leaves the role alone whenever `student_on_inactive` is
	 * `keep`, so counting by role would report every departed student as a broken sync
	 * forever. The active flag is the sync's own word for "this account is in the synced set
	 * right now", so that is what is counted.
	 *
	 * **A missing stamp is not by itself a fault.** The sync deletes the stamp whenever it
	 * cannot name one institution: the Students row exists and names none, or the address is
	 * filed under two schools and nobody can say which. Both of those are already counted on
	 * this card, as rows with no institution and as duplicate emails, and reporting them a
	 * second time as a broken sync would send a manager looking for a fault in the code that
	 * is not there. What every one of those outcomes has in common is that the sync wrote
	 * `institution_source` on the program meta: that key is its word for "I looked at this
	 * account and this is what I found". So the number here counts the accounts where the key
	 * is absent altogether - tracked, live, and never described by any run - which is the only
	 * state that means the sync itself did not do its job.
	 *
	 * @return int
	 */
	private static function unstamped_students() {
		$query = new WP_User_Query(
			array(
				'role'        => WPCPM_Roles::ROLE_STUDENT,
				'number'      => -1,
				'count_total' => false,
				'fields'      => 'ID',
				'meta_query'  => array(
					'relation' => 'AND',
					array(
						'key'     => WPCPM_Students_Sync::META_INSTITUTION,
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'   => WPCPM_Students_Sync::META_ACTIVE,
						'value' => '1',
					),
				),
			)
		);

		$unstamped = 0;

		foreach ( (array) $query->get_results() as $entry ) {
			// Through `WPCPM_Roles::id_of()`: an `'ID'` query can answer `stdClass` rows, and cast to an
			// int every row reads account 1's meta, which describes no student.
			$program = get_user_meta( WPCPM_Roles::id_of( $entry ), WPCPM_Students_Sync::META_PROGRAM, true );

			if ( is_array( $program ) && array_key_exists( 'institution_source', $program ) ) {
				continue;
			}

			++$unstamped;
		}

		return $unstamped;
	}

	/**
	 * An agreement summary in words: state, kind, acceptance date, and which route recorded it.
	 *
	 * @param array $summary From `WPCPM_Institution_Agreement::summary()`.
	 * @return string
	 */
	private static function describe_summary( array $summary ) {
		$state = isset( $summary['state'] ) ? (string) $summary['state'] : WPCPM_Institution_Agreement::SUMMARY_NONE;
		$kind  = isset( $summary['kind'] ) ? (string) $summary['kind'] : '';
		$route = isset( $summary['route'] ) ? (string) $summary['route'] : '';

		$kinds = array(
			WPCPM_Institution_Agreement::KIND_TEMPLATE => __( 'program template', 'wpcredits-program-manager' ),
			WPCPM_Institution_Agreement::KIND_OWN      => __( 'institution-specific', 'wpcredits-program-manager' ),
			WPCPM_Institution_Agreement::KIND_LEGACY   => __( 'legacy', 'wpcredits-program-manager' ),
		);

		$parts = array( WPCPM_Institution_Agreement::summary_label( $state ) );

		if ( isset( $kinds[ $kind ] ) ) {
			$parts[] = $kinds[ $kind ];
		}

		if ( ! empty( $summary['accepted_at'] ) ) {
			$parts[] = sprintf(
				/* translators: %s: date. */
				__( 'accepted %s', 'wpcredits-program-manager' ),
				(string) $summary['accepted_at']
			);
		}

		if ( 'grid' === $route ) {
			$parts[] = WPCPM_Institutions_Index::on_site()
				? __( 'brought over from the old records', 'wpcredits-program-manager' )
				: __( 'recorded in the Airtable grid', 'wpcredits-program-manager' );
		} elseif ( 'site' === $route ) {
			$parts[] = __( 'recorded on the site', 'wpcredits-program-manager' );
		}

		return implode( ', ', $parts );
	}
}
