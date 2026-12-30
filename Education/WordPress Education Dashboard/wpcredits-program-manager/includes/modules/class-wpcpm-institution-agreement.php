<?php
/**
 * Institutions module - the Collaboration Agreement record and the gate it opens.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether an institution's Collaboration Agreement is settled, and the record that says so.
 *
 * Every agreement document is a `wpcpm_agreement` post: a template the institution generated,
 * a signed copy it uploaded, or a legacy row standing for a copy that lives in the program's
 * Drive folder. The state of those posts is one half of the answer. The other half is the
 * `Agreement Status` column in the Airtable base, which the program treats as the system of
 * record. The gate opens only when both halves agree, and the predicate that decides it,
 * `is_settled()`, reads one non-autoloaded option per institution and nothing else, so it can
 * sit inside the policy's member ground on every request without a query or an HTTP call.
 *
 * **Why two sources, and why fail closed both ways.** A manager who types `Revoked` into the
 * grid expects the account to lock on the next sync; a manager who revokes on the site expects
 * the next sync not to undo it. Requiring agreement means either side can close the gate and
 * neither can open it alone. An absent option, a malformed one, one at the wrong version, or
 * one whose two sides disagree is therefore locked, and the manager screen lists the
 * disagreements naming both sides through `discrepancies()`.
 *
 * **Why the option is rebuilt rather than edited.** `rebuild()` is T12 in the design: given
 * the Airtable agreement block for a record and this site's posts for it, it computes the
 * option from scratch under a per-institution lock. The institutions sync's `records` phase
 * calls it for every row, and every later site-side transition will call it for its own row
 * after writing its post. One function producing the option from the two sources is
 * what makes "an accepted one stands" have a single meaning everywhere.
 *
 * **Why a legacy post is materialized.** Every real Confirmed institution signed years ago,
 * so the fastest route to a settled row is a manager typing `On file` and the Drive link into
 * the grid. The rebuild turns such a row into a legacy post (author 0, event `recorded in
 * Airtable`) so the site side agrees with the grid side, and so the upload, return and replace
 * paths of later phases can ask "does an accepted post stand?" without a special case for
 * agreements that were never uploaded here.
 *
 * Phase 1 shipped the predicate, the summary and the reconcile path; Phase 2 added the on-file
 * route, one institution at a time (its bulk form, the day-one migration's, was retired in
 * 1.123.26). Phase 3 added the transitions an institution and a reviewer make between them: upload
 * (T3, T10), download, withdraw (T4), accept (T5) and return (T6), with the daily discard
 * (T11) and the reminder digest. Phase 4 adds the two that take the account away and give it
 * back: revoke (T8), the one action on this page that removes access, and reinstate (T9),
 * which is what makes revoking a safe click. `STAGE_ORDER` and `TERMINAL_STAGES` are declared
 * here so the base's spelling is asserted once, in the fixture, and `handle_accept()` is the
 * one write that reads them: a revoke leaves the stage alone, because the plugin does not
 * guess `Not Moving Forward`.
 *
 * **Words are written as slashed copies (`wp_slash()`).** Post meta unslashes what it is
 * handed, and a note read from the form or a version read from the base is unslashed already,
 * so written as it stands a backslash in either would be gone.
 */
class WPCPM_Institution_Agreement {

	const POST_TYPE = 'wpcpm_agreement';

	/**
	 * The status every agreement post is stored under.
	 *
	 * The type is invisible everywhere, so the status carries no visibility of its own; it is
	 * pinned so that every query and every insert, in this phase and the next, agree on it.
	 */
	const POST_STATUS = 'private';

	/** Post meta: the Institutions record the document belongs to. The queryable key. */
	const META_INSTITUTION = '_wpcpm_agr_institution';

	/** Post meta: one of the `STATE_*` values. */
	const META_STATE = '_wpcpm_agr_state';

	/** Post meta: one of the `KIND_*` values. */
	const META_KIND = '_wpcpm_agr_kind';

	/** Post meta: the template language a generated document used. */
	const META_LANGUAGE = '_wpcpm_agr_language';

	/** Post meta: the template version a generated or accepted document carries. */
	const META_TEMPLATE_VERSION = '_wpcpm_agr_template_version';

	/** Post meta: the institution's name as it printed on the generated document. */
	const META_NAME_ON_DOCUMENT = '_wpcpm_agr_name_on_document';

	/** Post meta: `path`, `size`, `sha256` of the stored file; absent on generated and legacy rows. */
	const META_FILE = '_wpcpm_agr_file';

	/** Post meta: the uploaded file's original name, for display only and never for disk. */
	const META_ORIGINAL_NAME = '_wpcpm_agr_original_name';

	/** Post meta: what the courtesy scan noticed in an upload. */
	const META_FLAGS = '_wpcpm_agr_flags';

	/** Post meta: the Drive link a legacy row points at. */
	const META_DRIVE_URL = '_wpcpm_agr_drive_url';

	/** Post meta: the date the paper copy was signed, Y-m-d. */
	const META_SIGNED_ON = '_wpcpm_agr_signed_on';

	/** Post meta: a manager's note on a returned or revoked document. */
	const META_NOTE = '_wpcpm_agr_note';

	/** Post meta: the user who accepted, returned or revoked; 0 when the base did. */
	const META_DECIDED_BY = '_wpcpm_agr_decided_by';

	/** Post meta: the date of that decision, Y-m-d. */
	const META_DECIDED_AT = '_wpcpm_agr_decided_at';

	/** Post meta: set when an Airtable write failed and the sync should retry it. */
	const META_AIRTABLE_PENDING = '_wpcpm_agr_airtable_pending';

	/** Post meta, repeating: one row per event in the document's life. */
	const META_EVENT = '_wpcpm_agr_event';

	const STATE_GENERATED  = 'generated';
	const STATE_SUBMITTED  = 'submitted';
	const STATE_ACCEPTED   = 'accepted';
	const STATE_RETURNED   = 'returned';
	const STATE_WITHDRAWN  = 'withdrawn';
	const STATE_SUPERSEDED = 'superseded';
	const STATE_REVOKED    = 'revoked';

	const KIND_TEMPLATE = 'template';
	const KIND_OWN      = 'own';
	const KIND_LEGACY   = 'legacy';

	/** The summary states an institution's panel and a manager's row name. */
	const SUMMARY_NONE      = 'none';
	const SUMMARY_GENERATED = 'generated';
	const SUMMARY_SUBMITTED = 'submitted';
	const SUMMARY_RETURNED  = 'returned';
	const SUMMARY_REVOKED   = 'revoked';
	const SUMMARY_ACCEPTED  = 'accepted';
	const SUMMARY_ON_FILE   = 'on_file';

	/** The two summary states that can settle a row, and only when Airtable agrees. */
	const SETTLED_STATES = array( 'accepted', 'on_file' );

	/**
	 * The pipeline stages a stage write may move along, forward only and never off the end.
	 *
	 * `Student` is left alone by every write. Declared here rather than read from the base so
	 * the spelling is asserted once, against the fixture, and a renamed choice fails a test
	 * instead of a PATCH. The one stage write is the acceptance's: `handle_accept()` moves a
	 * record to `Confirmed` when `precedes_confirmed()` finds its live stage before it.
	 */
	const STAGE_ORDER = array(
		'First Contact Made',
		'Call Scheduled',
		'Info Sent',
		'Waiting on Reply',
		'Under Review',
		'Agreement Sent',
		'Confirmed',
		'Student',
	);

	/**
	 * The stages that refuse acceptance by name.
	 *
	 * Acceptance is the program saying yes, and it must not say yes to a record it has said no
	 * to: an Administrator changes the stage first. `handle_accept()` reads the
	 * record's live stage and refuses on any of these; declared here beside `STAGE_ORDER` so
	 * the two lists are read together.
	 */
	const TERMINAL_STAGES = array( 'Not Moving Forward', 'SPAM', 'Revisit Later' );

	/** The `Agreement Status` values under which the base considers the agreement in force. */
	const AIRTABLE_SETTLED = array( 'Accepted', 'On file' );

	/**
	 * The key of the institution's record on the site (`WPCPM_Institution_Record`) that keeps the Drive
	 * link of its agreement (Institutions off Airtable, release 2): the `Agreement Document` column's value,
	 * kept where the site's own record is, since the index holds only whether there is one. Read through
	 * `record_document()`, and by the institutions sync for every school at once in site mode.
	 */
	const RECORD_DOCUMENT = 'agreement_document';

	/**
	 * The index changes the agreement path owes, by record ID (Institutions off Airtable, release 2): what a
	 * transition could not write to its index row because the index's lock stayed held (`keep_index()`). Each
	 * is `block` (the agreement cells, in `rebuild()`'s words), `confirm` (the day of a move to Confirmed, or
	 * ''), and `ground` and `actor` (who made that move and on what ground, for its `talks_stage` row). Paid by
	 * the next agreement write for the school and by the sync before it reads the rows (`pay_index_debts()`).
	 * Every change to it is read and written under `INDEX_OWED_LOCK`, the cached copies dropped first
	 * (`with_debts()`), and every read of it is the table's (`index_debts()`). Shares the option prefix, so
	 * uninstall's `delete_all()` removes it and its lock, and its suffix is no record ID, so `stored_records()`
	 * never lists it.
	 */
	const OPT_INDEX_OWED = 'wpcpm_agreement_index_owed';

	/** The lock every change to `OPT_INDEX_OWED` is made under (`WPCPM_Lock`), and how long one holds it. */
	const INDEX_OWED_LOCK = 'wpcpm_agreement_index_owed_lock';
	const INDEX_OWED_TTL  = 5;

	/** How many times, and how far apart in microseconds, that lock is asked for before the change is logged as lost. */
	const INDEX_OWED_TRIES = 60;
	const INDEX_OWED_PAUSE = 100000;

	/** The `Agreement Status` value a grid-recorded legacy agreement carries. */
	const AIRTABLE_ON_FILE = 'On file';

	/** The event a materialized legacy post carries, and the only way one is told from a manager's. */
	const EVENT_RECORDED = 'recorded in Airtable';

	/** The hosts a Drive link may point at. Exact, lowercase, no `www.`. */
	const DRIVE_HOSTS = array( 'drive.google.com', 'docs.google.com' );

	/** The `admin_post_` action the manager's "agreement on file" form posts to (T7). */
	const ACTION_ON_FILE = 'wpcpm_agreement_on_file';

	/** The `Agreement Kind` choice a legacy row carries in the base, spelled as the fixture holds it. */
	const AIRTABLE_KIND_LEGACY = 'Legacy';

	/** The event a post recorded through this site's on-file form carries, so the route reads `site`. */
	const EVENT_ON_FILE = 'recorded on file';

	/** The audit kind a recording on file writes, in the shape `WPCPM_Institution_Roster::LOG_REFUSED` uses. */
	const LOG_ON_FILE = 'agreement_on_file';

	/** Longest location note the on-file form keeps, in characters. */
	const MAX_LOCATION = 200;

	const OPT_PREFIX = 'wpcpm_agreement_';
	const LOCK_PREFIX   = 'wpcpm_agreement_lock_';
	const VERSION       = 1;

	/** Seconds before a held rebuild lock is treated as abandoned. */
	const LOCK_TIMEOUT = 300;

	/** The signed copy arrives here: `admin_post_`, multipart, a member or a manager on behalf. */
	const ACTION_UPLOAD = 'wpcpm_agreement_upload';

	/** The only route to a stored file's bytes. Registered for logged-out too, to send them to log in. */
	const ACTION_DOWNLOAD = 'wpcpm_agreement_download';

	/** A manager accepts one submitted document (T5). */
	const ACTION_ACCEPT = 'wpcpm_agreement_accept';

	/** A manager sends one submitted document back with a note (T6). */
	const ACTION_RETURN = 'wpcpm_agreement_return';

	/** A member or a manager takes a submitted document back (T4). */
	const ACTION_WITHDRAW = 'wpcpm_agreement_withdraw';

	/** A manager takes an accepted agreement out of force, with a note (T8). */
	const ACTION_REVOKE = 'wpcpm_agreement_revoke';

	/** A manager puts the most recently revoked one back (T9). */
	const ACTION_REINSTATE = 'wpcpm_agreement_reinstate';

	/** Daily: forget the files of documents nobody is waiting on any more (T11). */
	const CRON_DISCARD = 'wpcpm_agreement_discard';

	/** How many documents one discard query reads, and how many such queries a run makes. */
	const DISCARD_BATCH = 200;
	const DISCARD_PAGES = 25;

	/** Daily: the review queue's reminder digest. */
	const CRON_REMINDERS = 'wpcpm_agreement_reminders';

	/** `Agreement Status` for a document waiting to be read. */
	const AIRTABLE_AWAITING = 'Awaiting review';

	/** `Agreement Status` for a document a manager sent back. */
	const AIRTABLE_RETURNED = 'Returned';

	/** `Agreement Status` for a document in force. */
	const AIRTABLE_ACCEPTED = 'Accepted';

	/** `Agreement Status` for an agreement the program has taken out of force (T8). */
	const AIRTABLE_REVOKED = 'Revoked';

	/** `Agreement Kind` for a signed copy of the program's own template. */
	const AIRTABLE_KIND_TEMPLATE = 'Program template';

	/** `Agreement Kind` for a document the institution wrote itself. */
	const AIRTABLE_KIND_OWN = 'Institution-specific';

	/** The one stage an acceptance may set, and only forward along `STAGE_ORDER`. */
	const STAGE_CONFIRMED = 'Confirmed';

	/** Mail contexts, so every send is in the log under a name a manager can search for. */
	const MAIL_RECEIVED           = 'agreement-received';
	const MAIL_ACCEPTED           = 'agreement-accepted';
	const MAIL_REINSTATED         = 'agreement-reinstated';
	const MAIL_RETURNED           = 'agreement-returned';
	const MAIL_LANDED             = 'agreement-landed';
	const MAIL_LANDED_FLAGGED     = 'agreement-landed-flagged';
	const MAIL_REMINDER           = 'agreement-reminder';
	const MAIL_REVOKED            = 'agreement-revoked';
	const MAIL_REVOKED_NO_CONTACT = 'agreement-revoked-no-contact';

	/**
	 * What the event rows on a document say, in the same voice as the two Phase 2 rows.
	 *
	 * Prose rather than slugs, because the panel and the manager's review block print them
	 * and the log is read by people, not matched on by code. `EVENT_RECORDED` is the one
	 * exception and it is matched on, which is why it is the only one with a predicate.
	 */
	const EVENT_UPLOADED   = 'signed copy uploaded';
	const EVENT_ACCEPTED   = 'accepted';
	const EVENT_RETURNED   = 'returned for changes';
	const EVENT_WITHDRAWN  = 'withdrawn';
	const EVENT_SUPERSEDED = 'superseded by a newer document';
	const EVENT_DISCARDED  = 'file discarded';
	const EVENT_REVOKED    = 'revoked, and the account closed';
	const EVENT_REINSTATED = 'reinstated, and the account opened again';

	/** Audit kinds, one per transition that changes state. */
	const LOG_UPLOAD    = 'agreement_upload';
	const LOG_ACCEPT    = 'agreement_accept';
	const LOG_RETURN    = 'agreement_return';
	const LOG_WITHDRAW  = 'agreement_withdraw';
	const LOG_REVOKE    = 'agreement_revoke';
	const LOG_REINSTATE = 'agreement_reinstate';

	/**
	 * A returned document's note, in characters as typed (`WPCPM_Typed_Text::box_length()`). Long
	 * enough to say why, short enough to read.
	 */
	const MIN_NOTE = 20;
	const MAX_NOTE = 2000;

	/**
	 * What a refused return keeps its note under, before the document it acts on
	 * (`WPCPM_Typed_Text::box_form()`), so a note typed for one document comes back in that
	 * document's box and in no other.
	 */
	const TYPED_RETURN = 'inst-agreement-return';

	/**
	 * The forms a refusal keeps their typing under for their one redraw (`WPCPM_Flash::keep()`), before the institution:
	 * the upload keeps the kind chosen, the on-file record its three boxes (Institution Dashboard, Task 21, fix round 1).
	 * Only the Institution Dashboard's parts read them back.
	 */
	const KEPT_UPLOAD  = 'agreement-upload:';
	const KEPT_ON_FILE = 'agreement-on-file:';

	/** How many characters of a posted date `date_or_empty()` reads, and a refused on-file record keeps (fix round 2). */
	const DATE_LENGTH = 10;

	/**
	 * What a refused revoke keeps its note under, the return's twin: the Institutions screen's
	 * Agreements tab draws a revoke form on every agreement in force, and a reason typed for one
	 * comes back in that document's box and in no other.
	 */
	const TYPED_REVOKE = 'inst-agreement-revoke';

	/** Longest original filename kept for display. It is never used on disk or in a header. */
	const MAX_FILENAME = 200;

	/**
	 * The scanner's names, kept here as aliases.
	 *
	 * The scan itself moved to `WPCPM_Pdf_Check` in 1.96.0, so the sponsor agreement runs the
	 * same one (design spec of 4 September 2026, section 3 decision 1). These six constants
	 * and the two methods below stay because they are this class's published surface: the
	 * suite reads them, and a rename would be a change to a contract for no gain.
	 */
	const PDF_MAGIC        = WPCPM_Pdf_Check::MAGIC;
	const SCAN_REFUSALS    = WPCPM_Pdf_Check::SCAN_REFUSALS;
	const SCAN_FLAGS       = WPCPM_Pdf_Check::SCAN_FLAGS;
	const SCAN_MAX_STREAMS = WPCPM_Pdf_Check::SCAN_MAX_STREAMS;
	const SCAN_MAX_STREAM  = WPCPM_Pdf_Check::SCAN_MAX_STREAM;
	const SCAN_MAX_TOTAL   = WPCPM_Pdf_Check::SCAN_MAX_TOTAL;

	/** Remembers the day the reminder digest went out, so it goes out once. */
	const OPT_REMINDED = 'wpcpm_agreement_reminded';

	/**
	 * Hooks.
	 *
	 * The on-file handler is registered here, beside the method it names, because that is
	 * the one arrangement `bin/test-institution-policy.php` can read: it resolves every
	 * `admin_post_` registration in the institution classes to a method body in the same
	 * file, and asserts that the body decides before it touches Airtable.
	 *
	 * Download is the one action with a `nopriv` arm, and it is not an exception to that
	 * rule: without one, a member following a link from an email that has signed them out
	 * meets `admin-post.php`'s bare `0` instead of a login form with a way back. The handler
	 * refuses a logged-out request in its first three lines; the arm exists so it can refuse
	 * it usefully. Every other action would tell a stranger something by existing.
	 *
	 * Both crons are hooked here and neither is scheduled here: scheduling belongs to the
	 * module's activation, where every other event of this plugin's is put on the calendar.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
		add_action( 'admin_post_' . self::ACTION_ON_FILE, array( __CLASS__, 'handle_on_file' ) );
		add_action( 'admin_post_' . self::ACTION_UPLOAD, array( __CLASS__, 'handle_upload' ) );
		add_action( 'admin_post_' . self::ACTION_DOWNLOAD, array( __CLASS__, 'handle_download' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION_DOWNLOAD, array( __CLASS__, 'handle_download' ) );
		add_action( 'admin_post_' . self::ACTION_ACCEPT, array( __CLASS__, 'handle_accept' ) );
		add_action( 'admin_post_' . self::ACTION_RETURN, array( __CLASS__, 'handle_return' ) );
		add_action( 'admin_post_' . self::ACTION_WITHDRAW, array( __CLASS__, 'handle_withdraw' ) );
		add_action( 'admin_post_' . self::ACTION_REVOKE, array( __CLASS__, 'handle_revoke' ) );
		add_action( 'admin_post_' . self::ACTION_REINSTATE, array( __CLASS__, 'handle_reinstate' ) );
		add_action( self::CRON_DISCARD, array( __CLASS__, 'discard' ) );
		add_action( self::CRON_REMINDERS, array( __CLASS__, 'remind' ) );
	}

	/**
	 * Register the agreement post type.
	 *
	 * Invisible everywhere by design: not public, not queryable, not in REST, not in search,
	 * no admin UI. These rows name institutions and point at signed documents, and the only
	 * routes to them are the institution panel and the manager screen, both of which ask the
	 * policy first.
	 */
	public static function register_post_type() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Collaboration Agreements', 'wpcredits-program-manager' ),
					'singular_name' => __( 'Collaboration Agreement', 'wpcredits-program-manager' ),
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
				// A capability type nothing is granted, so no role can reach these through
				// any generic post screen even if one were exposed.
				'capability_type'     => array( 'wpcpm_agreement', 'wpcpm_agreements' ),
				'map_meta_cap'        => true,
			)
		);
	}

	/**
	 * The option holding one institution's settled state.
	 *
	 * @param string $record_id Institutions record ID.
	 * @return string
	 */
	public static function option_name( $record_id ) {
		return self::OPT_PREFIX . trim( (string) $record_id );
	}

	/**
	 * The lock an option is rewritten under.
	 *
	 * @param string $record_id Institutions record ID.
	 * @return string
	 */
	public static function lock_name( $record_id ) {
		return self::LOCK_PREFIX . trim( (string) $record_id );
	}

	/**
	 * Take the school's agreement lock (`lock_name()`), the one acceptance, recording on file and every other
	 * agreement transition decide the school's stage under, for a caller outside this class that changes the stage:
	 * the Partnership card's save (Institutions off Airtable, release 2), so a stage cannot move between another path's
	 * check and its write. Non-blocking, as every taker of it is: a held lock answers false at once, and a lock
	 * older than `LOCK_TIMEOUT` is taken over. The caller lets it go with `release_lock()` on every path.
	 *
	 * @param string $record_id Institutions record ID.
	 * @return bool Whether it was taken; false for a malformed ID too.
	 */
	public static function take_lock( $record_id ) {
		$record_id = trim( (string) $record_id );

		return WPCPM_Mentors_Sync::is_record_id( $record_id ) && self::lock( $record_id );
	}

	/**
	 * Let go of the lock `take_lock()` took.
	 *
	 * @param string $record_id Institutions record ID.
	 */
	public static function release_lock( $record_id ) {
		$record_id = trim( (string) $record_id );

		if ( WPCPM_Mentors_Sync::is_record_id( $record_id ) ) {
			self::unlock( $record_id );
		}
	}

	/**
	 * One institution's stored row, or null when there is nothing the predicate may trust.
	 *
	 * Null covers an absent row, a row that is not an array, one at another version, one
	 * missing a field, and one whose `settled` flag contradicts its own two sides. The last
	 * matters because the flag is what `is_settled()` returns: a row that says "settled" while
	 * naming a `Revoked` grid status is exactly the corruption the two-source rule exists to
	 * catch, so it is treated as unreadable rather than believed.
	 *
	 * @param string $record_id Institutions record ID.
	 * @return array|null
	 */
	public static function option( $record_id ) {
		$record_id = trim( (string) $record_id );

		if ( ! WPCPM_Mentors_Sync::is_record_id( $record_id ) ) {
			return null;
		}

		return self::validate( get_option( self::option_name( $record_id ) ) );
	}

	/**
	 * The Drive link the institution's record on the site keeps (`RECORD_DOCUMENT`), trimmed, or ''.
	 *
	 * @param string $record_id Institutions record ID.
	 * @return string
	 */
	public static function record_document( $record_id ) {
		$kept = WPCPM_Institution_Record::get( $record_id );

		return isset( $kept[ self::RECORD_DOCUMENT ] ) && is_scalar( $kept[ self::RECORD_DOCUMENT ] ) ? trim( (string) $kept[ self::RECORD_DOCUMENT ] ) : '';
	}

	/**
	 * Keep the school's index row in step with an agreement write, once the site keeps the record
	 * (Institutions off Airtable, release 2).
	 *
	 * In site mode the index row is the record: the sync rebuilds every agreement option from the row's
	 * agreement block (`WPCPM_Institutions_Index::rebuild_block()`), so a transition that told only Airtable
	 * would be undone by the next run, an accepted school unsettled. Every path that writes the agreement
	 * cells calls this after its Airtable write: `$changed` is what it wrote, in `rebuild()`'s words
	 * (`status`, `kind`, `accepted_on`, `signed_on`, `accepted_by`, `submitted_on`, `template_version`, and
	 * `document`, which the row keeps as whether there is one). `$confirm` is the day, when the write moved
	 * the stage to Confirmed: the row's stage moves too, forward only, and its `confirmed_on` is stamped when
	 * it is empty, both decided on the row as the table holds it under the index's lock
	 * (`WPCPM_Institutions_Index::patch_by()`). The `talks_stage` row is written when the row's stage really
	 * moves, on `$ground` and for the account acting now (or, for a change owed, the one that made it).
	 *
	 * **A patch the lock refuses is a change owed**, kept in `OPT_INDEX_OWED` (merged, under its own lock, into
	 * what the table holds then) and paid by the next call for the school and by the sync before it reads the
	 * rows (`pay_index_debts()`); until then the sync leaves the school's option as this write left it
	 * (`owes_index()`). A change owed that changed while it was paid keeps only what differs from what was paid. A school
	 * the index does not hold owes nothing, unless the index reads as empty, which is a list lost. Outside site
	 * mode nothing is written: the next sync brings the change from the base.
	 *
	 * **The list's lock held past its wait** (`INDEX_OWED_TRIES` asks, `INDEX_OWED_PAUSE` apart, about six
	 * seconds): the change cannot be kept owed. It is said in the site's error log by record ID (`log()`), and
	 * the write that made it stands; the school's option is the one that write rebuilt, until a sync rebuilds it
	 * from the row.
	 *
	 * @param string $record  Institutions record ID.
	 * @param array  $changed The cells written, in `rebuild()`'s words.
	 * @param string $confirm `Y-m-d` when the stage moved to Confirmed, else ''.
	 * @param string $ground  The ground the act was allowed on, for the `talks_stage` row of a move.
	 * @return bool Whether the row was changed (true outside site mode, where there is nothing to change).
	 */
	public static function keep_index( $record, array $changed, $confirm = '', $ground = '' ) {
		$record = trim( (string) $record );

		if ( ! WPCPM_Institutions_Index::on_site() ) {
			return true;
		}

		if ( ! WPCPM_Mentors_Sync::is_record_id( $record ) ) {
			return false;
		}

		$actor = get_current_user_id();
		$owed  = self::index_debts();
		$given = isset( $owed[ $record ] ) && is_array( $owed[ $record ] ) ? $owed[ $record ] : array();
		$due   = self::merged_due( $given, $changed, $confirm, $ground, $actor );
		$from  = null;

		$patched = WPCPM_Institutions_Index::patch_by(
			$record,
			static function ( array $row ) use ( $due, &$from ) {
				$fields = self::index_fields( $row, $due );

				if ( isset( $fields['stage'] ) ) {
					$from = trim( (string) $row['stage'] );
				}

				return $fields;
			}
		);

		WPCPM_Institutions_Index::forget_cached();

		if ( $patched ) {
			// The change read is paid; one another request made owed meanwhile stays, to be paid in its turn.
			$taken_off = empty( $given ) ? true : self::with_debts(
				static function ( array $stored ) use ( $record, $given ) {
					if ( ! isset( $stored[ $record ] ) ) {
						return $stored;
					}

					if ( $stored[ $record ] === $given || ! is_array( $stored[ $record ] ) ) {
						unset( $stored[ $record ] );

						return $stored;
					}

					// Changed while it was paid: what is left owed is only what differs from the debt just paid, so a
					// later payment never writes the paid debt's old values over a newer change.
					$left = self::unpaid( $stored[ $record ], $given );

					if ( null === $left ) {
						unset( $stored[ $record ] );
					} else {
						$stored[ $record ] = $left;
					}

					return $stored;
				}
			);

			if ( ! $taken_off ) {
				self::log( $record, 'was written to its index row, and could not be taken off the list of changes owed' );
			}

			if ( null !== $from ) {
				self::record_stage_move( $record, $from, (string) $due['ground'], (int) $due['actor'] );
			}

			return true;
		}

		if ( ! WPCPM_Institutions_Index::has( $record ) ) {
			// No row to keep in step, so nothing is owed; but an index that reads as empty is a list lost, and keeps it.
			if ( ! empty( $given ) && array() !== WPCPM_Institutions_Index::rows() ) {
				self::with_debts(
					static function ( array $stored ) use ( $record ) {
						unset( $stored[ $record ] );

						return $stored;
					}
				);
			}

			return false;
		}

		// Read again under the list's lock, so a change another request made owed meanwhile is merged and not lost.
		$kept = self::with_debts(
			static function ( array $stored ) use ( $record, $changed, $confirm, $ground, $actor ) {
				$entry             = isset( $stored[ $record ] ) && is_array( $stored[ $record ] ) ? $stored[ $record ] : array();
				$stored[ $record ] = self::merged_due( $entry, $changed, $confirm, $ground, $actor );

				return $stored;
			}
		);

		if ( ! $kept ) {
			self::log( $record, 'could not be written to its index row nor kept as owed: the row lacks it until a write or a sync of the school' );
		}

		return false;
	}

	/**
	 * Write every index change the agreement path owes (`keep_index()`). The sync's records phase calls it
	 * in site mode before it reads the rows, so no option is rebuilt from a row that lacks one. An index that
	 * reads as empty pays and drops nothing: it is the state the sync's own empty-index guard stops on.
	 *
	 * Each school is paid under its agreement lock (`take_lock()`), as every agreement path calls `keep_index()`:
	 * the change owed is read only once the lock is held, so a payment can never write a change it read before a
	 * newer one over that newer one (the outside review of release 2, O2). One try: a lock held means its holder is
	 * writing the school's agreement and pays the change itself, so the school is passed over this time.
	 *
	 * @return int How many schools' rows were written.
	 */
	public static function pay_index_debts() {
		if ( ! WPCPM_Institutions_Index::on_site() ) {
			return 0;
		}

		WPCPM_Institutions_Index::forget_cached();

		if ( array() === WPCPM_Institutions_Index::rows() ) {
			return 0;
		}

		$paid = 0;

		foreach ( array_keys( self::index_debts() ) as $record ) {
			$record = (string) $record;

			if ( ! self::take_lock( $record ) ) {
				continue;
			}

			try {
				if ( self::keep_index( $record, array() ) ) {
					++$paid;
				}
			} finally {
				self::release_lock( $record );
			}
		}

		return $paid;
	}

	/**
	 * Whether the school's index row still lacks a change the agreement path made (`keep_index()`), read from
	 * the table and never from this request's copy. Asked again after a payment, so it reads state that changes.
	 *
	 * @phpstan-impure
	 *
	 * @param string $record Institutions record ID.
	 * @return bool
	 */
	public static function owes_index( $record ) {
		return array_key_exists( trim( (string) $record ), self::index_debts() );
	}

	/**
	 * The record IDs of every school whose index row still lacks a change the agreement path made, read once from the
	 * table (`owes_index()` for one school): for a reader that asks about many schools at once, as the Institutions
	 * screen's notice of the schools the site's list is behind on does (1.123.102).
	 *
	 * @phpstan-impure
	 *
	 * @return string[]
	 */
	public static function records_owing_index() {
		return array_values( array_map( 'strval', array_keys( self::index_debts() ) ) );
	}

	/**
	 * The agreement status a school still owes its index row (`keep_index()`), read fresh, or '' when it owes none or
	 * its change holds no status: what a reader that must write nothing (a page drawn) counts as the school's agreement
	 * until the change is paid (Institutions off Airtable, release 2, Task 15).
	 *
	 * @param string $record Institutions record ID.
	 * @return string
	 */
	public static function owed_status( $record ) {
		$owed  = self::index_debts();
		$entry = isset( $owed[ trim( (string) $record ) ] ) && is_array( $owed[ trim( (string) $record ) ] ) ? $owed[ trim( (string) $record ) ] : array();

		return isset( $entry['block']['status'] ) && is_scalar( $entry['block']['status'] ) ? (string) $entry['block']['status'] : '';
	}

	/**
	 * Empty the list of index changes owed (`OPT_INDEX_OWED`), under its own lock: what the settings screen's save
	 * does before it stores a change of the setting `institutions_on_site`, in either direction (the whole-branch
	 * wave of release 2, W2). Off, nothing adds to the list, and the sync writes every row from Airtable; a change
	 * owed from an earlier time in site mode, paid after the setting is on again, would write its old values over
	 * those rows.
	 *
	 * The lock held past its wait (`INDEX_OWED_TRIES` asks) does not keep the list: it is deleted all the same,
	 * since a list kept across the switch is the harm. The list is then read again from the table, and the site's
	 * error log says what is true of it: emptied without the lock, or still there and how many changes it holds.
	 * The log names no cause, because an answer of false does not tell a lock another request held from a write
	 * under the lock that the table did not keep.
	 *
	 * @return bool Whether the list was emptied under its lock.
	 */
	public static function forget_index_debts() {
		$locked = self::with_debts(
			static function () {
				return array();
			}
		);

		if ( ! $locked ) {
			delete_option( self::OPT_INDEX_OWED );

			$left = self::index_debts();

			if ( empty( $left ) ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- A list emptied without its lock has no other place to be said.
				error_log( 'WPCredits: the list of index changes owed was emptied without its lock at a change of the institutions\' record: it could not be emptied under the lock.' );
			} else {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- A list that could not be emptied has no other place to be said.
				error_log( sprintf( 'WPCredits: the list of index changes owed could not be emptied at a change of the institutions\' record, under its lock or without it. Changes still owed: %d.', count( $left ) ) );
			}
		}

		return $locked;
	}

	/**
	 * The changes owed, as the table holds them now (every cached copy dropped first), or an empty list.
	 *
	 * @return array
	 */
	private static function index_debts() {
		self::forget_debts();

		$owed = get_option( self::OPT_INDEX_OWED, array() );

		return is_array( $owed ) ? $owed : array();
	}

	/**
	 * One school's change owed, with a later write's merged into it: the cells by key, the later one winning,
	 * and the first move to Confirmed owed keeping its day, ground and actor (a later write is no second move).
	 *
	 * @param array  $entry   What is owed already, or an empty array.
	 * @param array  $changed The cells a write made.
	 * @param string $confirm Its day of a move to Confirmed, or ''.
	 * @param string $ground  Its ground.
	 * @param int    $actor   Its account.
	 * @return array
	 */
	private static function merged_due( array $entry, array $changed, $confirm, $ground, $actor ) {
		$first = ! empty( $entry['confirm'] );

		return array(
			'block'   => array_merge( isset( $entry['block'] ) ? (array) $entry['block'] : array(), $changed ),
			'confirm' => $first ? (string) $entry['confirm'] : (string) $confirm,
			'ground'  => $first ? (string) ( isset( $entry['ground'] ) ? $entry['ground'] : '' ) : ( '' !== (string) $confirm ? (string) $ground : '' ),
			'actor'   => $first ? (int) ( isset( $entry['actor'] ) ? $entry['actor'] : 0 ) : ( '' !== (string) $confirm ? (int) $actor : 0 ),
		);
	}

	/**
	 * What of a school's change owed is left once `$paid` was written: the cells whose value differs from the
	 * paid one (or that it did not hold), and the move to Confirmed with its ground and actor unless it is the
	 * paid one. Null when nothing is left.
	 *
	 * @param array $stored The change owed as the table holds it now.
	 * @param array $paid   The change owed that was just written.
	 * @return array|null
	 */
	private static function unpaid( array $stored, array $paid ) {
		$block      = isset( $stored['block'] ) ? (array) $stored['block'] : array();
		$paid_block = isset( $paid['block'] ) ? (array) $paid['block'] : array();
		$left       = array();

		foreach ( $block as $key => $value ) {
			if ( ! array_key_exists( $key, $paid_block ) || $paid_block[ $key ] !== $value ) {
				$left[ $key ] = $value;
			}
		}

		$confirm = isset( $stored['confirm'] ) ? (string) $stored['confirm'] : '';
		$settled = isset( $paid['confirm'] ) ? (string) $paid['confirm'] : '';
		$same    = $settled === $confirm;

		if ( empty( $left ) && ( '' === $confirm || $same ) ) {
			return null;
		}

		return array(
			'block'   => $left,
			'confirm' => $same ? '' : $confirm,
			'ground'  => $same ? '' : (string) ( isset( $stored['ground'] ) ? $stored['ground'] : '' ),
			'actor'   => $same ? 0 : (int) ( isset( $stored['actor'] ) ? $stored['actor'] : 0 ),
		);
	}

	/**
	 * Read the list of changes owed, change it and write it back, under `INDEX_OWED_LOCK`, as
	 * any list several requests write is changed.
	 *
	 * The lock is asked for past its lifetime (`INDEX_OWED_TRIES` asks, `INDEX_OWED_PAUSE` apart), so a request
	 * that died holding it does not keep a change from being owed. Once it is held, every copy of the option
	 * this request may have cached is dropped (`forget_debts()`), so the read is the table's.
	 *
	 * @param callable $change Takes the stored list and answers the list to store.
	 * @return bool Whether the lock was taken and the table holds the list as it was to be stored, read back after
	 *              the write: a write the database did not keep is a change not kept as owed, and is said so.
	 */
	private static function with_debts( callable $change ) {
		$token = '';

		for ( $tries = 0; $tries < self::INDEX_OWED_TRIES; ++$tries ) {
			$token = WPCPM_Lock::take( self::INDEX_OWED_LOCK, self::INDEX_OWED_TTL );

			if ( '' !== $token ) {
				break;
			}

			usleep( self::INDEX_OWED_PAUSE );
		}

		if ( '' === $token ) {
			return false;
		}

		$held = true;

		try {
			self::forget_debts();

			$stored = get_option( self::OPT_INDEX_OWED, array() );
			$stored = is_array( $stored ) ? $stored : array();
			$owed   = $change( $stored );

			if ( $owed !== $stored ) {
				if ( empty( $owed ) ) {
					delete_option( self::OPT_INDEX_OWED );
				} else {
					update_option( self::OPT_INDEX_OWED, $owed, false );
				}

				self::forget_debts();

				$now = get_option( self::OPT_INDEX_OWED, array() );

				// By value and by type: a refused change from one string to another that reads as the same number is a
				// change not kept. A healthy write always passes: the list handed in is the one just stored, the table
				// hands an array back with every type as it was, and an emptied list reads as the empty one it is.
				$held = self::same_stored( is_array( $now ) ? $now : array(), $owed );
			}
		} finally {
			WPCPM_Lock::release( self::INDEX_OWED_LOCK, $token );
		}

		return $held;
	}

	/**
	 * Whether two values are the same as stored: the same keys holding the same values of the same types, at every
	 * depth, in any order of keys.
	 *
	 * The type counts, because two strings that read as one number are two values here ("01" and "1" are two template
	 * versions) and a loose comparison takes them for one: a refused change from one to the other would read as kept.
	 * The order of keys does not count: it says nothing of what a list or a gate holds.
	 *
	 * @param mixed $one   A value.
	 * @param mixed $other Another.
	 * @return bool
	 */
	private static function same_stored( $one, $other ) {
		if ( ! is_array( $one ) || ! is_array( $other ) ) {
			return $one === $other;
		}

		if ( count( $one ) !== count( $other ) ) {
			return false;
		}

		foreach ( $one as $key => $value ) {
			if ( ! array_key_exists( $key, $other ) || ! self::same_stored( $value, $other[ $key ] ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Drop every copy of the list of changes owed this request may hold (`forget_option()`).
	 */
	private static function forget_debts() {
		self::forget_option( self::OPT_INDEX_OWED );
	}

	/**
	 * Drop every copy of one option this request may hold, so the next read of it is the table's: its own key, and
	 * each of WordPress's lists of options known absent (`notoptions`) and of autoloaded ones (`alloptions`) that names
	 * it.
	 *
	 * WordPress asks those two lists before the option's own copy, so a list another request published, from a read
	 * made while the option was not there or held an older value, would otherwise answer in the table's place. A list
	 * that names the option is dropped whole, and WordPress builds it from the table again on later reads. A list that
	 * does not name it is left alone.
	 *
	 * A list is never written back with the name taken out: another request may change another option between the read
	 * of the list and that write, and the write would put that option's older value, or its absence, back.
	 *
	 * @param string $name The option's name.
	 */
	private static function forget_option( $name ) {
		wp_cache_delete( $name, 'options' );

		foreach ( array( 'notoptions', 'alloptions' ) as $list ) {
			$cached = wp_cache_get( $list, 'options' );

			if ( is_array( $cached ) && array_key_exists( $name, $cached ) ) {
				wp_cache_delete( $list, 'options' );
			}
		}
	}

	/**
	 * Say in the site's error log what of a school's index change could not be kept, so a lost change is never
	 * silent. The school is named by its record ID alone.
	 *
	 * @param string $record Institutions record ID.
	 * @param string $what   What happened, after "The index change of <ID> ".
	 */
	private static function log( $record, $what ) {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- An index change that could not be kept owed has no other place to be said.
		error_log( sprintf( 'WPCredits: the index change of %1$s %2$s.', (string) $record, (string) $what ) );
	}

	/**
	 * The index row's keys an agreement write changes, worked out on the row as the table holds it.
	 *
	 * @param array $row The row.
	 * @param array $due `block` and `confirm`, as `keep_index()` builds them.
	 * @return array
	 */
	private static function index_fields( array $row, array $due ) {
		$block = isset( $row['agreement'] ) && is_array( $row['agreement'] ) ? $row['agreement'] : array();

		foreach ( (array) $due['block'] as $key => $value ) {
			if ( 'document' === $key ) {
				$block['has_document'] = '' !== trim( (string) $value );
			} elseif ( array_key_exists( $key, $block ) && 'has_document' !== $key ) {
				$block[ $key ] = (string) $value;
			}
		}

		$fields = array( 'agreement' => $block );

		// Forward only, as the write's own PATCH moved it, and asked of the row again: a stage moved since,
		// by another path, is not walked back by a change owed.
		if ( '' !== (string) $due['confirm'] && self::precedes_confirmed( isset( $row['stage'] ) ? $row['stage'] : '' ) ) {
			$fields['stage'] = self::STAGE_CONFIRMED;

			if ( '' === trim( (string) ( isset( $row['confirmed_on'] ) ? $row['confirmed_on'] : '' ) ) ) {
				$fields['confirmed_on'] = (string) $due['confirm'];
			}
		}

		return $fields;
	}

	/**
	 * The cells with `Current Stage` set to Confirmed when the stage before it precedes Confirmed: the one stage
	 * write of the plugin, for an acceptance and, in site mode, a recording on file (release 2).
	 *
	 * Forward only, and never off the end. An empty stage counts as preceding, because a record with no stage at
	 * all is one nothing has moved yet. A test institution keeps its stage, so the public pages that list
	 * Confirmed institutions never show it.
	 *
	 * @param array  $cells  The PATCH's cells.
	 * @param string $stage  The stage the record is at.
	 * @param string $record Institutions record ID.
	 * @return array
	 */
	private static function with_stage_cell( array $cells, $stage, $record ) {
		$fields = WPCPM_Institutions_Sync::fields();

		if ( self::precedes_confirmed( $stage ) && ! WPCPM_Test_Institutions::is_test( $record ) ) {
			$cells[ $fields['stage'] ] = self::STAGE_CONFIRMED;
		}

		return $cells;
	}

	/**
	 * The audit row of a stage move an acceptance or a recording on file made on the index row, in site mode.
	 *
	 * @param string $record Institutions record ID.
	 * @param string $from   The stage the row was at.
	 * @param string $ground The ground the act was allowed on.
	 * @param int    $actor  The account that made the move.
	 */
	private static function record_stage_move( $record, $from, $ground, $actor ) {
		$from = trim( (string) $from );

		WPCPM_Institution_Audit::record(
			array(
				'kind'        => WPCPM_Institution_Talks::LOG_STAGE,
				'institution' => $record,
				'subject'     => $record,
				'actor'       => (int) $actor,
				'ground'      => (string) $ground,
				'evidence'    => WPCPM_Institution_Audit::EVIDENCE_INDEX,
				'message'     => '' === $from
					? sprintf(
						/* translators: %s: the stage the talks moved to. */
						__( 'The stage of the partnership was set to %s.', 'wpcredits-program-manager' ),
						self::STAGE_CONFIRMED
					)
					: sprintf(
						/* translators: 1: the stage the talks were at, 2: the stage they moved to. */
						__( 'The stage of the partnership moved from %1$s to %2$s.', 'wpcredits-program-manager' ),
						$from,
						self::STAGE_CONFIRMED
					),
				'data'        => array(
					'from' => $from,
					'to'   => self::STAGE_CONFIRMED,
				),
			)
		);
	}

	/**
	 * Whether an agreement status as Airtable's cells hold it (and, in site mode, the index row's block) is one that
	 * settles an agreement (`AIRTABLE_SETTLED`), trimmed: the question the site-mode sync asks of a row behind its
	 * school's option (the outside review of release 2, round 2, R1), so the list is kept here alone.
	 *
	 * @param string $status An agreement status.
	 * @return bool
	 */
	public static function status_settles( $status ) {
		return is_scalar( $status ) && in_array( trim( (string) $status ), self::AIRTABLE_SETTLED, true );
	}

	/**
	 * Whether this institution's Collaboration Agreement is settled right now.
	 *
	 * Reads one non-autoloaded option, `wpcpm_agreement_<record>`, and nothing else: no HTTP,
	 * no post query, so it can sit inside the policy's member ground on every request. True
	 * only when BOTH sources agree: an accepted post stands on the site, and Airtable's
	 * `Agreement Status` as read by the last sync (or written by the last site transition) is
	 * `Accepted` or `On file`. Anything else, including a row this class cannot read, is
	 * locked. Never throws.
	 *
	 * @param string $record_id Institutions record ID.
	 * @return bool
	 */
	public static function is_settled( $record_id ) {
		$row = self::option( $record_id );

		return null !== $row && true === $row['settled'];
	}

	/**
	 * Every agreement post for an institution, newest first.
	 *
	 * @param string $record_id Institutions record ID.
	 * @return WP_Post[]
	 */
	public static function posts_for( $record_id ) {
		$record_id = trim( (string) $record_id );

		if ( ! WPCPM_Mentors_Sync::is_record_id( $record_id ) ) {
			return array();
		}

		return get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => self::POST_STATUS,
				'numberposts'      => 100,
				'orderby'          => array(
					'date' => 'DESC',
					'ID'   => 'DESC',
				),
				'suppress_filters' => false,
				'meta_query'       => array(
					array(
						'key'   => self::META_INSTITUTION,
						'value' => $record_id,
					),
				),
			)
		);
	}

	/**
	 * What the panel and the manager's row say about one institution.
	 *
	 * The site half is computed from the posts, not read back from the option, because the
	 * option is deleted by a revoke and may be absent or unreadable after a lost write, and a
	 * panel must still be able to say "revoked" or "returned" then. The Airtable half comes
	 * from the option, since the posts know nothing about the base. `route` says which side
	 * produced the accepted row: `grid` for a legacy post the rebuild materialized from an
	 * `On file` row, `site` for anything a person did here, empty when nothing is accepted.
	 *
	 * @param string $record_id Institutions record ID.
	 * @return array{state: string, kind: string, accepted_at: string, agreement_id: int, pending_id: int, generated_id: int, airtable_status: string, route: string}
	 */
	public static function summary( $record_id ) {
		$record_id = trim( (string) $record_id );

		return self::summary_of( $record_id, self::posts_for( $record_id ) );
	}

	/**
	 * What `summary()` says of each school, for a list of them: every document is read once, and every school's stored row
	 * with it, whatever the number of schools.
	 *
	 * @param string[] $record_ids Institutions record IDs; anything else is left out.
	 * @return array<string, array> Record ID => `summary()`, with `revoked_id` (`latest_revoked_id()`) and
	 *                              `template_version` (of the agreement in force, '' for none recorded).
	 */
	public static function summaries( array $record_ids ): array {
		$ids  = array_values( array_unique( array_filter( array_map( 'strval', $record_ids ), array( 'WPCPM_Mentors_Sync', 'is_record_id' ) ) ) );
		$held = array_fill_keys( $ids, array() );
		$out  = array();

		if ( array() === $ids ) {
			return $out;
		}

		wp_prime_option_caches( array_map( array( __CLASS__, 'option_name' ), $ids ) );

		// The order is `posts_for()`'s, so each school's documents come newest first as it gives them.
		$posts = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => self::POST_STATUS,
				'numberposts'      => -1,
				'orderby'          => array(
					'date' => 'DESC',
					'ID'   => 'DESC',
				),
				'suppress_filters' => false,
			)
		);

		foreach ( $posts as $post ) {
			$school = trim( (string) get_post_meta( $post->ID, self::META_INSTITUTION, true ) );

			if ( isset( $held[ $school ] ) ) {
				$held[ $school ][] = $post;
			}
		}

		foreach ( $held as $id => $documents ) {
			$summary = self::summary_of( (string) $id, $documents );

			$summary['revoked_id']       = self::first_revoked( $documents );
			$summary['template_version'] = $summary['agreement_id'] > 0 ? trim( (string) get_post_meta( $summary['agreement_id'], self::META_TEMPLATE_VERSION, true ) ) : '';

			$out[ (string) $id ] = $summary;
		}

		return $out;
	}

	/**
	 * `summary()` from a school's documents already read.
	 *
	 * @param string    $record_id Institutions record ID.
	 * @param WP_Post[] $posts     Its documents, newest first.
	 * @return array As `summary()`.
	 */
	private static function summary_of( $record_id, array $posts ) {
		$site   = self::site_summary( $posts );
		$option = self::option( $record_id );

		return array(
			'state'           => $site['site_state'],
			'kind'            => $site['kind'],
			'accepted_at'     => $site['accepted_at'],
			'agreement_id'    => $site['agreement_id'],
			'pending_id'      => $site['pending_id'],
			'generated_id'    => $site['generated_id'],
			'airtable_status' => null === $option ? '' : $option['airtable_status'],
			'route'           => $site['route'],
		);
	}

	/**
	 * A summary state in the words an Administrator reads for it.
	 *
	 * One map for every screen that prints `summary()`'s `state`: the Institutions screen's
	 * Pipeline row and the Administrator Dashboard's Programs running cell, so one state is never
	 * "on_file" in one and "On file" in the other. A state the map does not know comes back as it
	 * is, so a new one reads as itself until it has words.
	 *
	 * @param string $state One of the SUMMARY_* states.
	 * @return string
	 */
	public static function summary_label( $state ) {
		$state  = (string) $state;
		$labels = array(
			self::SUMMARY_NONE      => __( 'Not started', 'wpcredits-program-manager' ),
			self::SUMMARY_GENERATED => __( 'Template generated', 'wpcredits-program-manager' ),
			self::SUMMARY_SUBMITTED => __( 'Awaiting review', 'wpcredits-program-manager' ),
			self::SUMMARY_RETURNED  => __( 'Returned', 'wpcredits-program-manager' ),
			self::SUMMARY_REVOKED   => __( 'Revoked', 'wpcredits-program-manager' ),
			self::SUMMARY_ACCEPTED  => __( 'Accepted', 'wpcredits-program-manager' ),
			self::SUMMARY_ON_FILE   => __( 'On file', 'wpcredits-program-manager' ),
		);

		return isset( $labels[ $state ] ) ? $labels[ $state ] : $state;
	}

	/**
	 * Rebuild one institution's option from the base and the posts (T12).
	 *
	 * The Airtable block is what the sync read for the record: `status`, `kind`, `accepted_on`,
	 * `signed_on`, `accepted_by`, `document` (the Drive link or empty), `submitted_on` and
	 * `template_version`, every one a string. Missing keys read as empty, so a caller with a
	 * partial block gets a locked row rather than a warning.
	 *
	 * Order matters. The lock is taken first: a held lock means another rebuild or a site
	 * transition is mid-write, and the right move is to skip and let the next run catch up,
	 * never to wait or overwrite. The legacy post is materialized before the site half is
	 * computed, so an `On file` row with a Drive link settles in the same call that notices
	 * it. The option is written last and the lock released after it.
	 *
	 * @param string $record_id Institutions record ID.
	 * @param array  $airtable  The agreement block as read from the base.
	 * @return array The option written, or an empty array when nothing was (a bad ID or a held lock).
	 */
	public static function rebuild( $record_id, array $airtable ) {
		$record_id = trim( (string) $record_id );

		if ( ! WPCPM_Mentors_Sync::is_record_id( $record_id ) ) {
			return array();
		}

		$airtable = self::normalise( $airtable );

		if ( ! self::lock( $record_id ) ) {
			return array();
		}

		$site = self::site_summary( self::posts_for( $record_id ) );

		if ( self::AIRTABLE_ON_FILE === $airtable['status'] && ! $site['agreement_id'] && self::is_drive_link( $airtable['document'] ) ) {
			if ( self::materialise_legacy( $record_id, $airtable ) ) {
				$site = self::site_summary( self::posts_for( $record_id ) );
			}
		}

		$drive_url = $site['drive_url'];

		// The link is worth keeping even when no post stands yet: it is what the manager row
		// shows beside a row that says `On file` and did not settle.
		if ( '' === $drive_url && self::is_drive_link( $airtable['document'] ) ) {
			$drive_url = $airtable['document'];
		}

		$option = array(
			'v'               => self::VERSION,
			'settled'         => self::settles( $site['site_state'], $airtable['status'] ),
			'site_state'      => $site['site_state'],
			'airtable_status' => $airtable['status'],
			'kind'            => $site['kind'],
			'agreement_id'    => $site['agreement_id'],
			'pending_id'      => $site['pending_id'],
			'generated_id'    => $site['generated_id'],
			'accepted_at'     => $site['accepted_at'],
			'drive_url'       => $drive_url,
			'updated'         => time(),
		);

		update_option( self::option_name( $record_id ), $option, false );

		// Read back, not assumed: this answer is what tells an Administrator the institution's account is open, and
		// the write above answers false both for a refused write and for a value already there. A gate the table
		// does not hold is answered as a rebuild not made, which every caller already tells apart.
		//
		// Compared by value and by type, so a refused change from one string to another that reads as the same number
		// is a gate not saved. A healthy write always passes: the gate is built above, it is the value just stored,
		// and the table hands an array back with every type as it was.
		self::forget_option( self::option_name( $record_id ) );

		if ( ! self::same_stored( get_option( self::option_name( $record_id ) ), $option ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- A gate the site did not save is said where an operator reads it; only the record ID, never a name.
			error_log( 'WPCredits: the agreement gate of ' . $record_id . ' was not saved; the institutions sync rebuilds it.' );
			self::unlock( $record_id );

			return array();
		}

		// Once the site keeps the record (release 2), the link the option got is kept in the institution's record
		// too, which is where the sync reads it from: the index row says only whether there is one.
		if ( '' !== $drive_url && WPCPM_Institutions_Index::on_site() && self::record_document( $record_id ) !== $drive_url ) {
			WPCPM_Institution_Record::set( $record_id, array( self::RECORD_DOCUMENT => $drive_url ) );
		}

		self::unlock( $record_id );

		return $option;
	}

	/**
	 * Write an agreement's columns to Airtable, while Airtable keeps the record of institutions.
	 *
	 * Once the site keeps it (`WPCPM_Institutions_Index::on_site()`) nothing is sent and this answers true: the
	 * document, the index row (`keep_index()`) and the option (`rebuild()`) are the whole record, and an agreement
	 * never waits for Airtable.
	 *
	 * An empty answer is a refusal too: `update_records()` drops a record it cannot send and answers with the ones
	 * it did, so "nothing was updated" must not read as success where success opens or closes an account.
	 *
	 * @param string $record Institutions record ID.
	 * @param array  $cells  Column name => value.
	 * @return bool Whether the caller may go on.
	 */
	private static function write_base( $record, array $cells ) {
		if ( WPCPM_Institutions_Index::on_site() ) {
			return true;
		}

		$settings = WPCPM_Settings::get();
		$written  = ( new WPCPM_Airtable( $settings ) )->update_records(
			$settings['institutions_table'],
			array(
				array(
					'id'     => $record,
					'fields' => $cells,
				),
			)
		);

		return ! is_wp_error( $written ) && ! empty( $written );
	}

	/**
	 * Finish the Airtable writes an earlier request could not make. The institutions sync's step.
	 *
	 * `META_AIRTABLE_PENDING` is the mark T2 and T3 leave when the base was unreachable at
	 * the moment the site's own state changed. Neither transition fails the institution's
	 * action over it, which is only honest if something later finishes the write: this is
	 * that something, and from the day the module shipped until this method the mark was a
	 * promise nothing kept. The design's T2 row says it in as many words: "the sync retries".
	 *
	 * The cells come from the state the site holds now rather than from the write that
	 * failed. A mark can be hours old, and the document it was left by may have been
	 * accepted, returned or replaced since; the base wants what is true rather than what was
	 * true. No stage is ever written: T5's `Current Stage` move needs the record's live stage
	 * to stay forward-only, and T5 refuses outright on a failed PATCH, so no mark is ever
	 * owed one.
	 *
	 * Fifty at a time, because one PATCH is one HTTP call and a run that cannot reach the
	 * base at all should spend a bounded amount of a cron run finding that out.
	 *
	 * Each record is held under the rebuild lock from the read of its state to the PATCH,
	 * which is the window a transition running at the same moment would otherwise lose: its
	 * newer cells written first, then overwritten by cells this method derived a moment
	 * before them.
	 *
	 * @return int How many documents the base was told about in this run.
	 */
	public static function retry_airtable() {
		// Once the site keeps the record, a mark left from before is owed to nobody.
		if ( WPCPM_Institutions_Index::on_site() ) {
			delete_post_meta_by_key( self::META_AIRTABLE_PENDING );

			return 0;
		}

		$pending = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				// Any status rather than `private` alone, so a mark is found wherever the
				// document it sits on ended up. The cells are still derived from
				// `posts_for()`, which reads `POST_STATUS` alone, so a row somebody moved by
				// hand is answered by what stands rather than by itself. Core leaves the
				// trash out of `any`, so a trashed one keeps its mark and is not written,
				// which is the right way round.
				'post_status'      => 'any',
				'numberposts'      => 50,
				'fields'           => 'ids',
				'suppress_filters' => false,
				'meta_key'         => self::META_AIRTABLE_PENDING,
			)
		);

		$settings = WPCPM_Settings::get();
		$fields   = WPCPM_Institutions_Sync::fields();
		$airtable = new WPCPM_Airtable( $settings );
		$cleared  = 0;

		foreach ( (array) $pending as $post_id ) {
			$post_id = absint( $post_id );
			$record  = (string) get_post_meta( $post_id, self::META_INSTITUTION, true );

			if ( ! WPCPM_Mentors_Sync::is_record_id( $record ) ) {
				// There is no record to write to, so the mark is not a write that is owed. It
				// goes, or this row is read again on every run for as long as the site stands.
				delete_post_meta( $post_id, self::META_AIRTABLE_PENDING );
				continue;
			}

			// The record's own lock, held across the read of the site's state and the PATCH
			// that follows from it. Without it a manager accepting a document in those two
			// hundred milliseconds would have their own newer cells overwritten by the ones
			// derived a moment earlier. A lock somebody else holds means exactly that kind of
			// write is in flight, so the mark stays and the next run tries again.
			if ( ! self::lock( $record ) ) {
				continue;
			}

			$cells = self::airtable_cells_for( $record );

			if ( empty( $cells ) ) {
				// Every document this institution had was withdrawn or superseded, and no
				// transition writes a cell for that. Nothing is owed, so the mark goes rather
				// than being carried forever.
				self::unlock( $record );
				delete_post_meta( $post_id, self::META_AIRTABLE_PENDING );
				continue;
			}

			$written = $airtable->update_records(
				$settings['institutions_table'],
				array(
					array(
						'id'     => $record,
						'fields' => $cells,
					),
				)
			);

			// Released before `rebuild()`, which takes this same lock for itself and would
			// find it held and skip the record.
			self::unlock( $record );

			// An empty result is a refusal too: `update_records()` drops a record it cannot
			// send and answers with the ones it did, so "nothing was updated" must not read
			// as success and clear a mark that is still owed.
			if ( is_wp_error( $written ) || empty( $written ) ) {
				// Still unreachable. The mark stays and the next run tries again.
				continue;
			}

			delete_post_meta( $post_id, self::META_AIRTABLE_PENDING );

			// The option is rebuilt from what was just written, as every transition rebuilds
			// it, so an acceptance whose PATCH only landed in this run opens its gate in the
			// same run instead of waiting for the next records phase.
			//
			// A retry that wrote no status carries the status the base is known to hold, from
			// the same reader T2 withheld the write by. Belt and braces since 1.99.0:
			// `airtable_block()` defaults to `known_airtable_status()` itself (deep check
			// FADMN-1), so passing nothing here would no longer write `airtable_status`
			// empty. It did once, and empty counts as open - the very next generate would
			// send `Template generated` over the `Accepted` or `Revoked` the base is really
			// at, which is the one backwards move T2 exists to refuse. The pass stays because
			// this is the path that knows the status is missing and why, and a rule a reader
			// has to open another method to find is a rule that gets changed by accident.
			// Either way the option ends up saying what the base says, and it settles nothing
			// it should not: a generated document is not a settled site state.
			$changed = isset( $cells[ $fields['agr_status'] ] )
				? array( 'status' => $cells[ $fields['agr_status'] ] )
				: array( 'status' => self::known_airtable_status( $record ) );

			self::rebuild( $record, self::airtable_block( $record, $changed ) );
			++$cleared;
		}

		return $cleared;
	}

	/**
	 * Every stored row whose two sources disagree, naming both sides.
	 *
	 * A disagreement is one side settled and the other not: an `Accepted` grid row with no
	 * accepted post, an accepted post under a grid row that now reads `Revoked`. Two sides
	 * that agree on "not yet" are not listed; that is a queue, not a fault. A row this class
	 * cannot read is listed with whatever strings it holds, or empty ones, because the
	 * predicate treats it as locked and the manager should be told why.
	 *
	 * @return array Keyed by record ID: `site_state` and `airtable_status`.
	 */
	public static function discrepancies() {
		$out = array();

		foreach ( self::stored_records() as $record_id ) {
			$stored = get_option( self::option_name( $record_id ) );
			$row    = self::validate( $stored );

			if ( null === $row ) {
				$out[ $record_id ] = array(
					'site_state'      => is_array( $stored ) && isset( $stored['site_state'] ) ? (string) $stored['site_state'] : '',
					'airtable_status' => is_array( $stored ) && isset( $stored['airtable_status'] ) ? (string) $stored['airtable_status'] : '',
				);
				continue;
			}

			$site = in_array( $row['site_state'], self::SETTLED_STATES, true );
			$grid = in_array( $row['airtable_status'], self::AIRTABLE_SETTLED, true );

			if ( $site !== $grid ) {
				$out[ $record_id ] = array(
					'site_state'      => $row['site_state'],
					'airtable_status' => $row['airtable_status'],
				);
			}
		}

		return $out;
	}

	/**
	 * Whether a URL is a Drive link the on-file route accepts.
	 *
	 * `https` and one of two exact hosts. A Dropbox link, a `www.` prefix or a plain `http`
	 * are refused: the manager is asked to paste the Drive link to the folder or the file,
	 * and a grid row carrying anything else stays unsettled rather than pointing a reviewer
	 * somewhere the program does not keep documents.
	 *
	 * @param string $url The link to test.
	 * @return bool
	 */
	public static function is_drive_link( $url ) {
		$url = trim( (string) $url );

		if ( '' === $url ) {
			return false;
		}

		$parts = wp_parse_url( $url );

		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return false;
		}

		if ( 'https' !== strtolower( $parts['scheme'] ) ) {
			return false;
		}

		return in_array( strtolower( $parts['host'] ), self::DRIVE_HOSTS, true );
	}

	/**
	 * Record an agreement the program already holds, by hand, with a link (T7).
	 *
	 * The route every real pilot candidate needs. All 42 Confirmed institutions signed
	 * before this site existed, so the first thing the module has to be able to say is "the
	 * program already holds this one", and the account has to open without asking a partner
	 * of several years to sign again.
	 *
	 * The order is the whole point, and it is the same order acceptance will use in Phase 3:
	 *
	 * 1. capability, then nonce, then the policy. The capability is the cheap refusal, the
	 *    nonce is keyed to the institution so a form for one record cannot be replayed at
	 *    another, and `decide()` is the fence every write in this module goes through even
	 *    when the capability has already answered.
	 * 2. the Drive link, refused by name when it is not one. A recorded agreement with no
	 *    link is a claim nobody can check later.
	 * 3. **While Airtable keeps the record, Airtable first, and the whole thing refused when it fails**
	 *    (`write_base()`; once the site keeps it nothing is sent). The base is then the
	 *    program's record of this state. An institution opened on the site while the base
	 *    still says `Not started` is exactly the shape this design exists to prevent, and a
	 *    site that wrote its own record first would produce it on every failed PATCH.
	 * 4. then the post, then the option through `rebuild()`. If the process dies between
	 *    them, the next reconcile (T12) materializes the post from the `On file` row it now
	 *    finds and settles the institution: the same end state, one sync later.
	 *
	 * No mail. Nobody at the institution asked for this and nothing about it is news to
	 * them; what they notice is that the dashboard is there on the next page load.
	 */
	public static function handle_on_file() {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		// Read before the nonce is checked because the nonce is keyed to it; nothing is done
		// with it until `check_admin_referer()` below has passed and the index has been asked
		// whether it is a record at all.
		$record = WPCPM_Request::posted_text( 'wpcpm_agreement_record' );

		check_admin_referer( self::ACTION_ON_FILE . '_' . $record );

		$decision = WPCPM_Institution_Policy::decide(
			WPCPM_Institution_Policy::ACT_AGREEMENT,
			WPCPM_Institution_Policy::subject_institution( $record )
		);

		if ( empty( $decision['allowed'] ) ) {
			wp_die( esc_html( WPCPM_Institution_Policy::refusal()->get_error_message() ), 403 );
		}

		// What an earlier refusal kept is dropped, as every handler that keeps does first (`WPCPM_Flash::forget()`).
		WPCPM_Flash::forget( self::KEPT_ON_FILE . $record );

		// In site mode in words of its own (release 2): the index is the record, and no sync brings the school.
		if ( ! WPCPM_Institutions_Index::has( $record ) ) {
			self::keep_on_file( $record );
			self::bounce_on_file( WPCPM_Institutions_Index::on_site() ? 'agreement-on-file-unlisted' : 'agreement-unknown' );
		}

		// A link is a code, not prose: the one-line cleaner removes every `%XX`, which would rewrite a
		// Drive link with one in its query. Read as typed, and through esc_url_raw(), which keeps
		// them, so the base and the post hold the same link.
		$drive = esc_url_raw( WPCPM_Request::posted_verbatim( 'wpcpm_agreement_drive' ) );

		// Ahead of the lock, because this refusal needs nothing but the posted string: a
		// link that is not a Drive link must not make an option row at all, not even one
		// that is deleted on the next line.
		if ( ! self::is_drive_link( $drive ) ) {
			self::keep_on_file( $record );
			self::bounce_on_file( 'agreement-link' );
		}

		$signed = self::date_or_empty( WPCPM_Request::posted_text( 'wpcpm_agreement_signed_on' ) );
		$where  = trim( mb_substr( WPCPM_Request::posted_text( 'wpcpm_agreement_where' ), 0, self::MAX_LOCATION ) );
		$status = self::record_on_file( $record, $drive, $signed, $where, $decision );

		// Recorded, or recorded and waiting for the next sync: the form is gone with the gate. Anything else is a refusal.
		if ( ! in_array( $status, array( 'agreement-on-file', 'agreement-later' ), true ) ) {
			self::keep_on_file( $record );
		}

		self::bounce_on_file( $status );
	}

	/**
	 * Keep what a refused on-file record typed, as typed, for the form's one redraw (Task 21, fix round 1).
	 *
	 * @param string $record Institutions record ID the form posted.
	 */
	private static function keep_on_file( $record ) {
		WPCPM_Flash::keep(
			self::KEPT_ON_FILE . $record,
			array(
				// Each cut where the handler cuts it: the link is read whole, the date's first DATE_LENGTH characters, the
				// location's first MAX_LOCATION.
				'wpcpm_agreement_drive'     => WPCPM_Request::posted_raw( 'wpcpm_agreement_drive' ),
				'wpcpm_agreement_signed_on' => mb_substr( WPCPM_Request::posted_raw( 'wpcpm_agreement_signed_on' ), 0, self::DATE_LENGTH ),
				'wpcpm_agreement_where'     => mb_substr( WPCPM_Request::posted_raw( 'wpcpm_agreement_where' ), 0, self::MAX_LOCATION ),
			)
		);
	}

	/**
	 * Record one institution's agreement as on file, and open its account.
	 *
	 * The write behind the on-file form, which has already read and checked its form. Airtable
	 * first and refused outright on failure, then the legacy post, then the option: an
	 * institution opened on the site while the base still says otherwise is the shape this
	 * design exists to prevent. Answers with the outcome slug the caller flashes, and never
	 * redirects itself, so the reading and the writing stay two methods a test can read apart.
	 * Until 1.123.26 a bulk form looped this over every Confirmed institution with nothing
	 * recorded, with one link and no date guard; it was retired, because an institution
	 * confirmed after the migration has not signed by being Confirmed.
	 *
	 * @param string $record   Institutions record ID, already known to the index.
	 * @param string $drive    A Drive link, already validated.
	 * @param string $signed   Date signed, `Y-m-d` or ''.
	 * @param string $where    Where the paper is, in the manager's words, or ''.
	 * @param array  $decision The policy's decision that allowed this.
	 * @return string One of the outcome slugs `WPCPM_Institution_Panel::messages()` names.
	 */
	private static function record_on_file( $record, $drive, $signed, $where, array $decision ) {
		// The transition lock, taken here for the reason T5, T8 and T9 take theirs: the "no
		// accepted post" test below and the insert that acts on it are one decision, and two
		// managers pressing Record it in the same second would otherwise both find none and
		// both insert one, leaving an institution with two accepted agreements and the base
		// patched twice. `add_option()` is the test-and-set, and `lock()` clears one older
		// than LOCK_TIMEOUT so a request that died holding it cannot lock a record forever.
		// Every exit from here on releases it.
		if ( ! self::lock( $record ) ) {
			return 'agreement-busy';
		}

		// T7's "from" column: no accepted post. Replacing one is what upload and accept are
		// for, and a second legacy row beside an accepted one would make "an accepted one
		// stands" mean two different things to T3, T6 and T10.
		$summary = self::summary( $record );

		if ( ! empty( $summary['agreement_id'] ) ) {
			self::unlock( $record );
			return 'agreement-standing';
		}

		// In site mode a school the index does not hold is not one the program has, and one at a closed stage is
		// one the program has said no to, or not now: nothing is recorded for either, as nothing is accepted
		// (release 2). Recorded at a closed stage, the agreement would be taken away by the next sync's revoke
		// phase, and nothing could make the school Confirmed after it.
		$on_site = WPCPM_Institutions_Index::on_site();
		$row     = null;
		$stage   = '';

		if ( $on_site ) {
			WPCPM_Institutions_Index::forget_cached();

			$row     = WPCPM_Institutions_Index::row( $record );
			$stage   = is_array( $row ) ? trim( (string) $row['stage'] ) : '';
			$closed  = array(
				'Revisit Later'      => 'agreement-on-file-revisit',
				'Not Moving Forward' => 'agreement-on-file-not-moving',
				'SPAM'               => 'agreement-on-file-spam',
			);
			$refusal = null === $row ? 'agreement-on-file-unlisted' : '';

			if ( '' === $refusal && in_array( $stage, self::TERMINAL_STAGES, true ) ) {
				$refusal = $closed[ $stage ];
			}

			if ( '' !== $refusal ) {
				self::unlock( $record );
				return $refusal;
			}
		}

		$today    = wp_date( 'Y-m-d' );
		$actor    = wp_get_current_user();
		$fields = WPCPM_Institutions_Sync::fields();

		// Named through the sync's field map so the base's spelling is asserted in one place
		// and against one fixture. `update_records()` sends no `typecast`, so a choice spelled
		// any other way is a 422 for the whole record.
		$cells = array(
			$fields['agr_status']      => self::AIRTABLE_ON_FILE,
			$fields['agr_kind']        => self::AIRTABLE_KIND_LEGACY,
			$fields['agr_document']    => $drive,
			$fields['agr_accepted_on'] => $today,
			$fields['agr_accepted_by'] => $actor instanceof WP_User ? $actor->display_name : '',
		);

		if ( '' !== $signed ) {
			$cells[ $fields['agr_signed_on'] ] = $signed;
		}

		// Once the site keeps the record (release 2), recording an agreement on file is what confirms a school, as
		// an acceptance is: nobody moves the stage in the base by hand any more. The stage is the index row's, read
		// under this lock from the table, and it moves forward only, as an acceptance moves it; a test institution
		// keeps its stage. The closed stages were refused above, before anything was written.
		$moves = false;

		if ( $on_site ) {
			$cells = self::with_stage_cell( $cells, $stage, $record );
			$moves = isset( $cells[ $fields['stage'] ] );

			if ( $moves && '' === trim( (string) $row['confirmed_on'] ) ) {
				$cells[ $fields['confirmed_on'] ] = $today;
			}
		}

		$written = self::write_base( $record, $cells );

		if ( ! $written ) {
			self::unlock( $record );
			return 'agreement-airtable';
		}

		$post_id = wp_insert_post(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => self::POST_STATUS,
				'post_author' => get_current_user_id(),
				'post_title'  => sprintf(
					/* translators: %s: Airtable record ID of the institution. */
					__( 'Collaboration Agreement on file (%s)', 'wpcredits-program-manager' ),
					$record
				),
			),
			true
		);

		if ( is_wp_error( $post_id ) || ! $post_id ) {
			self::unlock( $record );
			return 'agreement-not-saved';
		}

		$post_id = (int) $post_id;

		update_post_meta( $post_id, self::META_INSTITUTION, $record );
		update_post_meta( $post_id, self::META_STATE, self::STATE_ACCEPTED );
		update_post_meta( $post_id, self::META_KIND, self::KIND_LEGACY );
		update_post_meta( $post_id, self::META_DRIVE_URL, esc_url_raw( $drive ) );
		update_post_meta( $post_id, self::META_SIGNED_ON, $signed );
		update_post_meta( $post_id, self::META_DECIDED_BY, get_current_user_id() );
		update_post_meta( $post_id, self::META_DECIDED_AT, $today );

		// Where the paper is, in the manager's own words. Section 9 keeps one note field per
		// document and this is the only note a legacy row can carry, so it goes there rather
		// than earning a meta key of its own; nothing an institution sees ever prints it.
		if ( '' !== $where ) {
			update_post_meta( $post_id, self::META_NOTE, wp_slash( $where ) );
		}

		add_post_meta(
			$post_id,
			self::META_EVENT,
			array(
				'event' => self::EVENT_ON_FILE,
				'at'    => time(),
				'actor' => get_current_user_id(),
			)
		);

		// Design spec 5.6: membership and agreement events are rows of the same type, and
		// every row carries the ground the act was allowed on. This was the one write on the
		// institution side that left none. `attach()`, `detach()` and the live claim all
		// write one, so an account could open here with nothing in the log saying who opened
		// it or on what basis, which is the one question a manager asks of an agreement
		// months later. The ground comes from the decision rather than from the capability
		// checked at the top, because the decision is what allowed it; the subject is the
		// document, so the row survives the option being rebuilt or deleted.
		WPCPM_Institution_Audit::record(
			array(
				'kind'        => self::LOG_ON_FILE,
				'institution' => $record,
				'subject'     => (string) $post_id,
				'actor'       => get_current_user_id(),
				'ground'      => isset( $decision['ground'] ) ? (string) $decision['ground'] : '',
				'evidence'    => WPCPM_Institution_Audit::EVIDENCE_INDEX,
				'message'     => __( 'A Collaboration Agreement the program already held was recorded as on file, and the account opened.', 'wpcredits-program-manager' ),
				'data'        => array(
					'kind'      => self::KIND_LEGACY,
					'drive'     => $drive,
					'signed_on' => $signed,
				),
			)
		);

		if ( $on_site ) {
			self::keep_index(
				$record,
				array(
					'status'      => self::AIRTABLE_ON_FILE,
					'kind'        => self::AIRTABLE_KIND_LEGACY,
					'accepted_on' => $today,
					'signed_on'   => $signed,
					'accepted_by' => $cells[ $fields['agr_accepted_by'] ],
					'document'    => $drive,
				),
				$moves ? $today : '',
				isset( $decision['ground'] ) ? (string) $decision['ground'] : ''
			);

			// The link goes in the record here and not only through the rebuild below, which skips when a sync
			// holds the lock: the record is where the next sync reads it from.
			WPCPM_Institution_Record::set( $record, array( self::RECORD_DOCUMENT => $drive ) );
		}

		// Released before the rebuild, which takes the same lock for its own critical
		// section: a handler still holding it would make every successful recording report
		// that the state was being rebuilt. Nothing is left unguarded by letting go here,
		// because the accepted post now exists and the next request to take the lock is
		// refused by the standing-agreement test rather than by the lock.
		self::unlock( $record );

		// The block as the base now holds it, minus the name in `Agreement Accepted By`: the
		// option is read on every request by the policy and holds no prose about people.
		$option = self::rebuild(
			$record,
			array(
				'status'           => self::AIRTABLE_ON_FILE,
				'kind'             => self::AIRTABLE_KIND_LEGACY,
				'accepted_on'      => $today,
				'signed_on'        => $signed,
				'accepted_by'      => '',
				'document'         => $drive,
				'submitted_on'     => '',
				'template_version' => '',
			)
		);

		// A held lock means a sync was rebuilding this very record; the two writes that
		// matter have landed and the next run finishes the job, which is what the manager is
		// told rather than "done" over a gate that is still closed.
		return empty( $option ) ? 'agreement-later' : 'agreement-on-file';
	}

	/**
	 * Take a signed agreement in (T3, T10).
	 *
	 * The plugin's first multipart handler, and the thirteen steps of design spec 7.4 are an
	 * order rather than a list. Two boundaries in it carry the whole design:
	 *
	 * - **The ceiling is claimed before the bytes are looked at.** A script posting files in a
	 *   loop should cost this site one option read each, not one read, one hash and one
	 *   decompression pass over ten megabytes each. Anything cheaper than the ceiling goes
	 *   above it; nothing else does.
	 * - **Nothing reaches the private directory that has not passed every check.** The
	 *   extension, the declared type, the magic bytes, `finfo` and the courtesy scan all run
	 *   against PHP's temporary copy, and `store()` is called after the last of them. A file
	 *   that fails any one of them was never in the store to have to be removed from it.
	 *
	 * Airtable comes after the post, not before, and a failure there does not fail the upload:
	 * an institution that has sent its signed agreement has done its part, and telling it
	 * otherwise because a third party was down would be the plugin's mistake presented as
	 * theirs. The record carries `_wpcpm_agr_airtable_pending` and the sync retries.
	 */
	public static function handle_upload() {
		if ( ! is_user_logged_in() ) {
			wp_die( esc_html__( 'You need to be signed in to upload an agreement.', 'wpcredits-program-manager' ), 403 );
		}

		$record = self::record_for_request();

		// An unresolved institution is refused outright rather than treated as "any
		// institution", the rule `resolve_institution()`'s docblock states and the generate
		// route already keeps. Without this a manager with no switcher value could file a
		// document under an empty record ID, where no roster and no card would ever show it.
		if ( ! WPCPM_Mentors_Sync::is_record_id( $record ) ) {
			wp_die( esc_html( WPCPM_Institution_Policy::refusal()->get_error_message() ), 403 );
		}

		check_admin_referer( self::ACTION_UPLOAD . '_' . $record );

		$decision = WPCPM_Institution_Policy::decide(
			WPCPM_Institution_Policy::ACT_AGREEMENT,
			WPCPM_Institution_Policy::subject_institution( $record )
		);

		if ( empty( $decision['allowed'] ) ) {
			wp_die( esc_html( WPCPM_Institution_Policy::refusal()->get_error_message() ), 403 );
		}

		// What an earlier refusal kept is dropped first; a refusal below keeps the kind chosen (`upload_refused()`).
		WPCPM_Flash::forget( self::KEPT_UPLOAD . $record );

		// Step 4, and it is above step 6 on purpose: see the docblock.
		if ( ! WPCPM_Ceiling::claim( 'agreement-upload:' . $record, self::upload_limit(), DAY_IN_SECONDS ) ) {
			self::upload_refused( $record, 'agreement-busy' );
		}

		// The declaration is a hidden `0` and a checkbox `1`, so an unticked box posts `0`
		// rather than nothing and "I forgot to tick it" and "my browser dropped the field"
		// read the same to the person, which is what they are.
		if ( '1' !== WPCPM_Request::posted_text( 'wpcpm_agreement_signed' ) ) {
			self::upload_refused( $record, 'agreement-declare' );
		}

		$kind = WPCPM_Request::posted_key( 'wpcpm_agreement_kind' );

		if ( ! in_array( $kind, array( self::KIND_TEMPLATE, self::KIND_OWN ), true ) ) {
			self::upload_refused( $record, 'agreement-kind' );
		}

		// One in review at a time. Two documents waiting would make "the submitted post" mean
		// two things to accept, return and withdraw, and a reviewer would have to guess which
		// of them the institution meant.
		// **One document in review at a time, held by a lock and not only by a read.** The
		// "in review" check below reads and the insert further down writes, and two presses of
		// Upload (the client guard was inert on this page until 1.90.0) ran both through that
		// gap: two submitted documents, two rounds of mail, and an orphan the institution could
		// not see or withdraw. The lock is the one the other agreement handlers take, released
		// on every exit below and left to its own timeout only if the request dies.
		if ( ! self::lock( $record ) ) {
			self::upload_refused( $record, 'agreement-busy' );
		}

		$summary = self::summary( $record );

		if ( ! empty( $summary['pending_id'] ) ) {
			self::unlock( $record );
			self::upload_refused( $record, 'agreement-in-review' );
		}

		$file    = self::uploaded_file();
		$maximum = self::upload_bytes();

		if ( UPLOAD_ERR_INI_SIZE === $file['error'] || UPLOAD_ERR_FORM_SIZE === $file['error'] || $file['size'] > $maximum ) {
			self::unlock( $record );
			self::upload_refused( $record, 'agreement-too-big' );
		}

		if ( UPLOAD_ERR_OK !== $file['error'] || $file['size'] < 1 || '' === $file['tmp_name'] || ! self::arrived_by_post( $file['tmp_name'] ) ) {
			self::unlock( $record );
			self::upload_refused( $record, 'agreement-no-file' );
		}

		// The size PHP reported and the size on disk are the same number on any request that
		// went as it should. The one on disk decides, because it is the one about to be read
		// into this process's memory a few lines below.
		if ( self::disk_size( $file['tmp_name'] ) > $maximum ) {
			self::unlock( $record );
			self::upload_refused( $record, 'agreement-too-big' );
		}

		// The extension and the declared type together, from WordPress's own map, then the
		// bytes. `WPCPM_Pdf_Check::named_pdf()` answers about the name; the two tests below
		// answer about the contents, which is what a renamed executable fails.
		if ( ! WPCPM_Pdf_Check::named_pdf( $file['tmp_name'], $file['name'] ) ) {
			self::unlock( $record );
			self::upload_refused( $record, 'agreement-not-pdf' );
		}

		$bytes = self::file_bytes( $file['tmp_name'] );
		$mime  = self::mime_of( $file['tmp_name'] );

		// An empty `$mime` is a host with no fileinfo extension, which `mime_agrees()` treats
		// as agreement. The magic bytes and the map above still run, so the refusal that
		// matters still happens; a host without fileinfo is not told it may never send an
		// agreement.
		if ( ! WPCPM_Pdf_Check::has_magic( $bytes ) || ! WPCPM_Pdf_Check::mime_agrees( $mime ) ) {
			self::unlock( $record );
			self::upload_refused( $record, 'agreement-not-pdf' );
		}

		$scan = self::inspect_pdf( $bytes );

		if ( empty( $scan['ok'] ) ) {
			self::unlock( $record );
			self::upload_refused( $record, $scan['reason'] );
		}

		$stored = WPCPM_Private_Files::store( $bytes, 'pdf' );

		if ( is_wp_error( $stored ) ) {
			self::unlock( $record );
			self::upload_refused( $record, 'agreement-file' );
		}

		$post_id = wp_insert_post(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => self::POST_STATUS,
				'post_author' => get_current_user_id(),
				'post_title'  => sprintf(
					/* translators: %s: Airtable record ID of the institution. */
					__( 'Signed Collaboration Agreement (%s)', 'wpcredits-program-manager' ),
					$record
				),
			),
			true
		);

		if ( is_wp_error( $post_id ) || ! $post_id ) {
			// The bytes are already in the store and nothing points at them, so they are
			// removed here rather than left as a file no route could ever reach again.
			WPCPM_Private_Files::forget( $stored['path'] );
			self::unlock( $record );
			self::upload_refused( $record, 'agreement-file' );
		}

		$post_id = (int) $post_id;
		$today   = wp_date( 'Y-m-d' );

		update_post_meta( $post_id, self::META_INSTITUTION, $record );
		update_post_meta( $post_id, self::META_STATE, self::STATE_SUBMITTED );
		update_post_meta( $post_id, self::META_KIND, $kind );
		update_post_meta( $post_id, self::META_FILE, $stored );
		update_post_meta( $post_id, self::META_ORIGINAL_NAME, $file['name'] );
		update_post_meta( $post_id, self::META_FLAGS, $scan['flags'] );

		self::add_event( $post_id, self::EVENT_UPLOADED );
		self::unlock( $record );

		// A template the institution generated and then signed is the same agreement, so the
		// generated row stops being an outstanding step and becomes history. So does one an
		// institution generated and then answered with its own lawyers' paper instead: the
		// step was answered either way, and a generated row left standing beside a document
		// in review would read as a second thing still to do.
		$printed = self::supersede_generated( $record, $post_id );
		$version = $printed['version'];

		// The version travels with the program's own template and nothing else. It is what
		// lets the reviewer's checklist say which template the copy in front of them was cut
		// from; on an institution's own paper there is no such footer to compare, and
		// `handle_accept()` would write it into `Agreement Template Version` beside
		// `Agreement Kind` = `Institution-specific`, which is a sentence the base cannot mean.
		if ( self::KIND_TEMPLATE === $kind && '' !== $version ) {
			update_post_meta( $post_id, self::META_TEMPLATE_VERSION, $version );
		}

		// The name the school typed on that same generated document goes the same way, so the
		// Administrator's review can say what it was.
		if ( self::KIND_TEMPLATE === $kind && '' !== $printed['name'] ) {
			update_post_meta( $post_id, self::META_NAME_ON_DOCUMENT, wp_slash( $printed['name'] ) );
		}

		$fields = WPCPM_Institutions_Sync::fields();
		$cells    = array( $fields['agr_submitted_on'] => $today );

		// T10: a replacement uploaded while an accepted agreement stands writes the date and
		// nothing else. The kind and the status describe the copy that is in force, and a
		// replacement that is never accepted must not have changed either of them.
		if ( empty( $summary['agreement_id'] ) ) {
			$cells[ $fields['agr_status'] ] = self::AIRTABLE_AWAITING;
			$cells[ $fields['agr_kind'] ]   = self::airtable_kind( $kind );
		}

		$written = self::write_base( $record, $cells );

		$landed = $written;

		if ( ! $landed ) {
			update_post_meta( $post_id, self::META_AIRTABLE_PENDING, 1 );
		}

		// In site mode the index row takes the same cells whether or not the base took them (release 2): the
		// site is the record, and the copy is what the mark above retries.
		self::keep_index(
			$record,
			empty( $summary['agreement_id'] )
				? array(
					'submitted_on' => $today,
					'status'       => self::AIRTABLE_AWAITING,
					'kind'         => self::airtable_kind( $kind ),
				)
				: array( 'submitted_on' => $today )
		);

		self::rebuild(
			$record,
			self::airtable_block( $record, ( $landed && empty( $summary['agreement_id'] ) ) ? array( 'status' => self::AIRTABLE_AWAITING ) : array() )
		);

		WPCPM_Institution_Audit::record(
			array(
				'kind'        => self::LOG_UPLOAD,
				'institution' => $record,
				'subject'     => (string) $post_id,
				'actor'       => get_current_user_id(),
				'ground'      => isset( $decision['ground'] ) ? (string) $decision['ground'] : '',
				'evidence'    => WPCPM_Institution_Audit::EVIDENCE_INDEX,
				'message'     => __( 'A signed Collaboration Agreement was uploaded and is waiting for an Administrator to read it.', 'wpcredits-program-manager' ),
				'data'        => array_merge(
					array(
						'kind'   => $kind,
						'size'   => (int) $stored['size'],
						'sha256' => (string) $stored['sha256'],
						'flags'  => $scan['flags'],
					),
					// Whether the base was told is said only while it keeps the record.
					WPCPM_Institutions_Index::on_site() ? array() : array( 'airtable' => $landed ? 'written' : 'pending' )
				),
			)
		);

		self::mail_received( $record, $post_id );
		self::mail_landed( $record, $post_id );

		self::bounce( 'agreement-uploaded' );
	}

	/**
	 * Refuse an upload: keep the kind chosen, when it is one a form may declare, for the form's one redraw, then say why
	 * and go back (Task 21, fix round 1). The signer's tick is not kept: a declaration is made again with each send, and
	 * no browser hands a chosen file back.
	 *
	 * @param string $record Institutions record ID.
	 * @param string $status Outcome slug.
	 */
	private static function upload_refused( $record, $status ) {
		$kind = WPCPM_Request::posted_key( 'wpcpm_agreement_kind' );

		if ( in_array( $kind, array( self::KIND_TEMPLATE, self::KIND_OWN ), true ) ) {
			WPCPM_Flash::keep( self::KEPT_UPLOAD . $record, array( 'wpcpm_agreement_kind' => $kind ) );
		}

		self::bounce( $status );
	}

	/**
	 * Hand one stored document to somebody entitled to it.
	 *
	 * Never inline, and the reason is the reviewer as much as anyone: a PDF has a scripting
	 * model, and a program manager's browser should pass the file to a viewer of their
	 * choosing rather than open it in the tab their session lives in. The filename is built
	 * from the institution and the date the site holds, never from the uploaded name, because
	 * that name is the one string on this path an outsider chose.
	 *
	 * A legacy row has no file: the answer is 404, the same as a post that does not exist, so
	 * that guessing IDs tells a stranger nothing about which ones are real.
	 */
	public static function handle_download() {
		if ( ! is_user_logged_in() ) {
			// The link is in an email and an email outlives a session. A bare refusal here
			// would read as "you may not have this" to somebody who may.
			wp_safe_redirect( wp_login_url( self::current_url() ) );
			exit;
		}

		$post_id = self::requested_document();

		check_admin_referer( self::ACTION_DOWNLOAD . '_' . $post_id );

		$post = get_post( $post_id );

		if ( ! $post instanceof WP_Post || self::POST_TYPE !== $post->post_type ) {
			wp_die( esc_html__( 'That document is not one this site holds.', 'wpcredits-program-manager' ), 404 );
		}

		$decision = WPCPM_Institution_Policy::decide(
			WPCPM_Institution_Policy::ACT_AGREEMENT,
			WPCPM_Institution_Policy::subject_post( $post, self::META_INSTITUTION )
		);

		if ( empty( $decision['allowed'] ) ) {
			wp_die( esc_html( WPCPM_Institution_Policy::refusal()->get_error_message() ), 403 );
		}

		$file = self::file_of( $post_id );

		if ( null === $file ) {
			wp_die( esc_html__( 'That document has no file on this site.', 'wpcredits-program-manager' ), 404 );
		}

		$bytes = WPCPM_Private_Files::read( $file['path'] );

		if ( is_wp_error( $bytes ) ) {
			wp_die( esc_html__( 'That file could not be read. Tell an Administrator.', 'wpcredits-program-manager' ), 500 );
		}

		nocache_headers();

		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="' . self::download_name( $post ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		header( "Content-Security-Policy: default-src 'none'; sandbox" );
		header( 'Cache-Control: private, no-store' );
		header( 'Content-Length: ' . strlen( $bytes ) );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The decrypted PDF itself, sent as the body of an attachment response under its own Content-Type; escaping it would corrupt the file.
		echo $bytes;
		exit;
	}

	/**
	 * Accept one submitted document, and open the institution's account (T5).
	 *
	 * The order is the on-file route's, with one addition: the record is read live before it
	 * is written. Acceptance is the program saying yes, and it must not say yes to a record
	 * it has said no to, so the stage is read from the base rather than from the index the
	 * last sync left behind. A read that fails refuses the whole thing, because an acceptance
	 * that cannot read the record must not write it.
	 *
	 * One PATCH, not two. The five agreement cells and, when the stage read precedes it,
	 * `Current Stage`. A second call would be a second chance to half-succeed.
	 *
	 * The outcome is the on-file route's as well: `agreement-accepted` when the gate is open
	 * by the end of the request, `agreement-later` when the rebuild found the lock held and
	 * the account opens on the next sync instead. A manager told the account is open does not
	 * run the institutions sync, and this is the one path where that leaves a whole institution
	 * locked out with an email in their inbox saying otherwise.
	 */
	public static function handle_accept() {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		$post_id = WPCPM_Request::posted_id( 'wpcpm_agreement_post' );

		check_admin_referer( self::ACTION_ACCEPT . '_' . $post_id );

		$post = self::submitted_post( $post_id );

		if ( ! $post instanceof WP_Post ) {
			self::bounce( 'agreement-gone' );
		}

		$decision = WPCPM_Institution_Policy::decide(
			WPCPM_Institution_Policy::ACT_AGREEMENT,
			WPCPM_Institution_Policy::subject_post( $post, self::META_INSTITUTION )
		);

		if ( empty( $decision['allowed'] ) ) {
			wp_die( esc_html( WPCPM_Institution_Policy::refusal()->get_error_message() ), 403 );
		}

		$record = (string) get_post_meta( $post_id, self::META_INSTITUTION, true );

		if ( ! self::lock( $record ) ) {
			self::bounce( 'agreement-busy' );
		}

		// Read again, now that nothing else can be writing. The state was checked before the
		// lock was taken, and a withdrawal from the institution's own panel in that gap would
		// otherwise be accepted over: a document whose file has already been deleted, recorded
		// as the agreement in force.
		if ( ! self::submitted_post( $post_id ) instanceof WP_Post ) {
			self::unlock( $record );
			self::bounce( 'agreement-gone' );
		}

		$settings     = WPCPM_Settings::get();
		$fields       = WPCPM_Institutions_Sync::fields();
		$airtable     = new WPCPM_Airtable( $settings );
		$on_site      = WPCPM_Institutions_Index::on_site();
		$confirmed_on = '';

		// Once the site keeps the record (release 2), the stage is the index row's, read under the lock
		// from the table and not this request's copy, and the base is not read. A school the index does
		// not hold is not one the program has, and nothing is accepted for it (`agreement-unlisted`).
		if ( $on_site ) {
			WPCPM_Institutions_Index::forget_cached();

			$row = WPCPM_Institutions_Index::row( $record );

			if ( null === $row ) {
				self::unlock( $record );
				self::bounce( 'agreement-unlisted' );
			}

			$stage        = trim( (string) $row['stage'] );
			$confirmed_on = trim( (string) $row['confirmed_on'] );
		} else {
			$live = $airtable->get_record( $settings['institutions_table'], $record );

			if ( is_wp_error( $live ) ) {
				self::unlock( $record );
				self::bounce( 'agreement-airtable' );
			}

			$stage = isset( $live['fields'][ $fields['stage'] ] ) ? trim( (string) $live['fields'][ $fields['stage'] ] ) : '';
		}

		if ( in_array( $stage, self::TERMINAL_STAGES, true ) ) {
			self::unlock( $record );
			self::bounce( 'agreement-stage' );
		}

		$today = wp_date( 'Y-m-d' );
		$actor = wp_get_current_user();
		$kind  = (string) get_post_meta( $post_id, self::META_KIND, true );

		// Only a signed copy of the program's own template has a template version. The cell is
		// written on both kinds all the same, because an empty value is what clears a version
		// the base is holding from an earlier upload: `Institution-specific` standing beside a
		// template version is a contradiction a manager reading the grid cannot resolve.
		$version = self::KIND_TEMPLATE === $kind ? (string) get_post_meta( $post_id, self::META_TEMPLATE_VERSION, true ) : '';

		$cells = array(
			$fields['agr_status']      => self::AIRTABLE_ACCEPTED,
			$fields['agr_kind']        => self::airtable_kind( $kind ),
			$fields['agr_accepted_on'] => $today,
			$fields['agr_accepted_by'] => $actor instanceof WP_User ? $actor->display_name : '',
			$fields['agr_template']    => $version,
		);

		// Forward only, never off the end, and never for a test institution (`with_stage_cell()`).
		$cells = self::with_stage_cell( $cells, $stage, $record );
		$moves = isset( $cells[ $fields['stage'] ] );

		// In site mode a move to Confirmed stamps the day the school was confirmed, in the same PATCH, unless it
		// was confirmed once already (release 2): the site keeps that date now, and the copy carries it.
		if ( $on_site && $moves && '' === $confirmed_on ) {
			$cells[ $fields['confirmed_on'] ] = $today;
		}

		$written = self::write_base( $record, $cells );

		if ( ! $written ) {
			self::unlock( $record );
			self::bounce( 'agreement-airtable' );
		}

		$previous = self::summary( $record );

		if ( ! empty( $previous['agreement_id'] ) ) {
			self::supersede( (int) $previous['agreement_id'] );
		}

		update_post_meta( $post_id, self::META_STATE, self::STATE_ACCEPTED );
		update_post_meta( $post_id, self::META_DECIDED_BY, get_current_user_id() );
		update_post_meta( $post_id, self::META_DECIDED_AT, $today );

		self::add_event( $post_id, self::EVENT_ACCEPTED );

		// The agreement is accepted from here on, so its one history row is written whatever happens next: a callback on
		// an option's update may throw in here, and a second press finds the agreement decided already.
		$option = array();

		try {
			// The site's record follows what the base was just told (release 2), under this lock still, so no other
			// agreement write for the school comes between.
			if ( $on_site ) {
				self::keep_index(
					$record,
					array(
						'status'           => self::AIRTABLE_ACCEPTED,
						'kind'             => self::airtable_kind( $kind ),
						'accepted_on'      => $today,
						'accepted_by'      => $cells[ $fields['agr_accepted_by'] ],
						'template_version' => $version,
					),
					$moves ? $today : '',
					isset( $decision['ground'] ) ? (string) $decision['ground'] : ''
				);
			}

			// Released before the rebuild, which takes the same lock for its own critical
			// section, exactly as `record_on_file()` does. Nothing is left unguarded: the post is
			// accepted now, so a second acceptance is refused by the state test rather than by
			// the lock.
			self::unlock( $record );

			$option = self::rebuild(
				$record,
				self::airtable_block(
					$record,
					array(
						'status'           => self::AIRTABLE_ACCEPTED,
						'kind'             => self::airtable_kind( $kind ),
						'accepted_on'      => $today,
						'template_version' => $version,
					)
				)
			);
		} finally {
			// Written once the rebuild has answered, so the row says the account opened only when the gate is kept. A
			// rebuild that answered nothing left the gate shut until the next Institutions check, and one that was never
			// reached or threw answered nothing either: the row then says only that the agreement was accepted. An
			// exception goes on to the caller after the row.
			WPCPM_Institution_Audit::record(
				array(
					'kind'        => self::LOG_ACCEPT,
					'institution' => $record,
					'subject'     => (string) $post_id,
					'actor'       => get_current_user_id(),
					'ground'      => isset( $decision['ground'] ) ? (string) $decision['ground'] : '',
					// The stage was read from the base, or in site mode from the index row (release 2).
					'evidence'    => WPCPM_Institutions_Index::on_site() ? WPCPM_Institution_Audit::EVIDENCE_INDEX : WPCPM_Institution_Audit::EVIDENCE_LIVE,
					'message'     => empty( $option )
						? __( 'A signed Collaboration Agreement was accepted.', 'wpcredits-program-manager' )
						: __( 'A signed Collaboration Agreement was accepted, and the institution\'s account opened.', 'wpcredits-program-manager' ),
					'data'        => array(
						'kind'     => $kind,
						'stage'    => $stage,
						'confirms' => $moves ? 1 : 0,
					),
				)
			);
		}

		self::mail_accepted( $record, $post_id );

		// An empty option means the rebuild found the lock held, by a sync working through
		// this very record, and skipped rather than raced it: both writes have landed and the
		// gate is still shut. The members are told either way, because the acceptance is real,
		// nothing sends that message a second time, and the next institutions sync opens the
		// account within the minute. What must not happen is the manager reading "the account
		// is open" over a gate that is not, so they are told what the on-file route tells them
		// in the same half-done state, which names the one thing left to do.
		if ( empty( $option ) ) {
			self::bounce( 'agreement-later' );
		}

		self::bounce( 'agreement-accepted' );
	}

	/**
	 * Send one submitted document back with a note (T6).
	 *
	 * The note is required and mailed verbatim, with reply-to the manager who wrote it: an
	 * institution told only that its agreement came back learns nothing, and the person who
	 * can answer the question it will ask is the one who sent it.
	 *
	 * A note the cleaner would take words from, or one too short or too long as typed, is refused
	 * before the lock and every write after it, and its box gets back what was typed
	 * (`WPCPM_Typed_Text::keep_box()`).
	 */
	public static function handle_return() {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		$post_id = WPCPM_Request::posted_id( 'wpcpm_agreement_post' );

		check_admin_referer( self::ACTION_RETURN . '_' . $post_id );

		$post = self::submitted_post( $post_id );

		if ( ! $post instanceof WP_Post ) {
			self::bounce( 'agreement-gone' );
		}

		$decision = WPCPM_Institution_Policy::decide(
			WPCPM_Institution_Policy::ACT_AGREEMENT,
			WPCPM_Institution_Policy::subject_post( $post, self::META_INSTITUTION )
		);

		if ( empty( $decision['allowed'] ) ) {
			wp_die( esc_html( WPCPM_Institution_Policy::refusal()->get_error_message() ), 403 );
		}

		$form = WPCPM_Typed_Text::box_form( self::TYPED_RETURN, $post_id );

		// What an earlier refusal of this form kept is stale once the form is posted again.
		WPCPM_Typed_Text::forget( $form );

		$typed = WPCPM_Request::posted_raw( 'wpcpm_agreement_note' );
		$note  = self::posted_note();

		// Both refusals ahead of the lock, because they need nothing but the posted string. A note
		// the cleaner would take words from would reach the institution missing them without a
		// word said.
		if ( WPCPM_Typed_Text::cleaner_loses( $typed, 'lines' ) ) {
			WPCPM_Typed_Text::keep_box( $form, 'note', $typed, self::MAX_NOTE );
			self::bounce( 'agreement-return-loss' );
		}

		// Counted on what the manager typed, as the box counts it (`WPCPM_Typed_Text::box_length()`):
		// past the loss check, the typing and what the cleaner keeps hold the same words, and only the
		// typing tells an entity typed out from one the cleaner wrote. So a note the box took is never
		// refused for what the cleaner made of it, and one it would not take is not let through.
		$length = WPCPM_Typed_Text::box_length( $typed );

		if ( $length < self::MIN_NOTE || $length > self::MAX_NOTE ) {
			WPCPM_Typed_Text::keep_box( $form, 'note', $typed, self::MAX_NOTE );
			self::bounce( 'agreement-note' );
		}

		$record = (string) get_post_meta( $post_id, self::META_INSTITUTION, true );

		if ( ! self::lock( $record ) ) {
			self::bounce( 'agreement-busy' );
		}

		// Read again under the lock, for the reason `handle_accept()` gives.
		if ( ! self::submitted_post( $post_id ) instanceof WP_Post ) {
			self::unlock( $record );
			self::bounce( 'agreement-gone' );
		}

		$summary = self::summary( $record );

		// T6: the status is `Returned` unless an accepted agreement stands. Sending a
		// replacement back must not tell the base that the copy in force was returned.
		if ( empty( $summary['agreement_id'] ) ) {
			$fields = WPCPM_Institutions_Sync::fields();
			$written = self::write_base( $record, array( $fields['agr_status'] => self::AIRTABLE_RETURNED ) );

			if ( ! $written ) {
				self::unlock( $record );
				self::bounce( 'agreement-airtable' );
			}
		}

		$today = wp_date( 'Y-m-d' );

		update_post_meta( $post_id, self::META_STATE, self::STATE_RETURNED );
		update_post_meta( $post_id, self::META_NOTE, wp_slash( $note ) );
		update_post_meta( $post_id, self::META_DECIDED_BY, get_current_user_id() );
		update_post_meta( $post_id, self::META_DECIDED_AT, $today );

		self::add_event( $post_id, self::EVENT_RETURNED );

		WPCPM_Institution_Audit::record(
			array(
				'kind'        => self::LOG_RETURN,
				'institution' => $record,
				'subject'     => (string) $post_id,
				'actor'       => get_current_user_id(),
				'ground'      => isset( $decision['ground'] ) ? (string) $decision['ground'] : '',
				'evidence'    => WPCPM_Institution_Audit::EVIDENCE_CACHE,
				'message'     => __( 'A signed Collaboration Agreement was returned to the institution with a note.', 'wpcredits-program-manager' ),
				'data'        => array( 'replacement' => empty( $summary['agreement_id'] ) ? 0 : 1 ),
			)
		);

		// In site mode the index row says Returned too (release 2), when the base was told so.
		if ( empty( $summary['agreement_id'] ) ) {
			self::keep_index( $record, array( 'status' => self::AIRTABLE_RETURNED ) );
		}

		self::unlock( $record );

		self::rebuild(
			$record,
			self::airtable_block( $record, empty( $summary['agreement_id'] ) ? array( 'status' => self::AIRTABLE_RETURNED ) : array() )
		);

		self::mail_returned( $record, $post_id, $note );

		self::bounce( 'agreement-returned' );
	}

	/**
	 * Take an accepted agreement out of force, and close the account with it (T8).
	 *
	 * The one action on this page that takes access away, and three things about it are
	 * different from every other transition here because of that.
	 *
	 * **While Airtable keeps the record, Airtable first, and the whole thing refused when it fails**
	 * (`write_base()`; once the site keeps it nothing is sent). Acceptance's rule read
	 * the other way round, for the same reason: the base is the program's record of this
	 * state, and an institution locked out on the site while the base still says `Accepted`
	 * is a partner whose access was removed by a system nobody at the program can see it in.
	 * If the PATCH lands and this request dies before the post changes, the two sides
	 * disagree, which the predicate reads as locked and the manager screen lists by name;
	 * pressing Revoke again writes the same cell and completes.
	 *
	 * **The stage is not touched.** `Not Moving Forward` is the program saying the
	 * partnership is over, and a revoked agreement is not that: it is one document out of
	 * force, which is as often the prelude to a new one as to an ending. The dialog says so
	 * and asks the manager to change the stage themselves if the partnership has ended.
	 *
	 * **The option is deleted rather than rewritten.** Deleting is what closes the gate on
	 * this request: `option()` finds nothing, `is_settled()` is false on the next line, and
	 * the member's next page load is the agreement panel. A rewritten row would say the same
	 * thing right up until the write is lost, and a lost write has to leave an institution
	 * locked rather than open, which is the direction every failure in this class falls.
	 *
	 * The note is required and mailed verbatim. "Your access has been removed" with no reason
	 * is what makes somebody ring a program manager, and there is nowhere else the
	 * institution can read why.
	 *
	 * **A refused press gives the note back.** The form is drawn for every agreement in force on
	 * the Institutions screen's Agreements tab, and a refusal there returns to it: a note the
	 * cleaner would take words from, one too short or too long as typed, a base that would not
	 * take the status and a lock another request holds each keep what was typed for that
	 * document's box (`kept_revoke_note()`), as the return's refusals do. A press the state check
	 * turns away, a second tab's, keeps nothing: there is no box left to give it back to. The
	 * note also goes into the audit row's data, so the institution's history can show why.
	 */
	public static function handle_revoke() {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		$post_id = WPCPM_Request::posted_id( 'wpcpm_agreement_post' );

		check_admin_referer( self::ACTION_REVOKE . '_' . $post_id );

		$post = self::document_in_state( $post_id, self::STATE_ACCEPTED );

		if ( ! $post instanceof WP_Post ) {
			self::bounce( 'agreement-not-accepted' );
		}

		$decision = WPCPM_Institution_Policy::decide(
			WPCPM_Institution_Policy::ACT_AGREEMENT,
			WPCPM_Institution_Policy::subject_post( $post, self::META_INSTITUTION )
		);

		if ( empty( $decision['allowed'] ) ) {
			wp_die( esc_html( WPCPM_Institution_Policy::refusal()->get_error_message() ), 403 );
		}

		$form = WPCPM_Typed_Text::box_form( self::TYPED_REVOKE, $post_id );

		// What an earlier refusal of this form kept is stale once the form is posted again.
		WPCPM_Typed_Text::forget( $form );

		$typed = WPCPM_Request::posted_raw( 'wpcpm_agreement_note' );
		$note  = self::posted_note();

		// Both refusals ahead of the lock, because they need nothing but the posted string, and a
		// manager who pressed the button with an empty box must not find the institution's
		// record locked for five minutes by their typo. A note the cleaner would take words from
		// would reach every member missing them without a word said.
		if ( WPCPM_Typed_Text::cleaner_loses( $typed, 'lines' ) ) {
			WPCPM_Typed_Text::keep_box( $form, 'note', $typed, self::MAX_NOTE );
			self::bounce( 'agreement-revoke-loss' );
		}

		// Counted on what the manager typed, as the box counts it (`WPCPM_Typed_Text::box_length()`),
		// for the reason `handle_return()` gives: a note the box took is never refused for what the
		// cleaner made of it, and one it would not take is not let through.
		$length = WPCPM_Typed_Text::box_length( $typed );

		if ( $length < self::MIN_NOTE || $length > self::MAX_NOTE ) {
			WPCPM_Typed_Text::keep_box( $form, 'note', $typed, self::MAX_NOTE );
			self::bounce( 'agreement-revoke-note' );
		}

		// Read from the document's own meta and never from the form. The nonce is keyed to
		// the document, and a posted record would be this form's claim about what it is
		// acting on rather than the state the site is holding.
		$record = (string) get_post_meta( $post_id, self::META_INSTITUTION, true );

		if ( ! self::lock( $record ) ) {
			WPCPM_Typed_Text::keep_box( $form, 'note', $typed, self::MAX_NOTE );
			self::bounce( 'agreement-busy' );
		}

		// Read again under the lock, for the reason `handle_accept()` gives. Two managers
		// pressing the same button, or a replacement accepted in the gap, would otherwise
		// each revoke a document the other has already moved.
		if ( ! self::document_in_state( $post_id, self::STATE_ACCEPTED ) instanceof WP_Post ) {
			self::unlock( $record );
			self::bounce( 'agreement-not-accepted' );
		}

		$fields = WPCPM_Institutions_Sync::fields();
		// T8: the status, and nothing else. Not the stage, not `Agreement Accepted On`, not
		// the kind. The document is still the one the program accepted and still says what it
		// said; what changed is that it is no longer in force.
		$written = self::write_base( $record, array( $fields['agr_status'] => self::AIRTABLE_REVOKED ) );

		if ( ! $written ) {
			WPCPM_Typed_Text::keep_box( $form, 'note', $typed, self::MAX_NOTE );
			self::unlock( $record );
			self::bounce( 'agreement-airtable' );
		}

		$today = wp_date( 'Y-m-d' );

		update_post_meta( $post_id, self::META_STATE, self::STATE_REVOKED );
		update_post_meta( $post_id, self::META_DECIDED_BY, get_current_user_id() );
		update_post_meta( $post_id, self::META_DECIDED_AT, $today );

		// The note replaces whatever this document carried, which for a legacy row is the
		// manager's own "second folder, the 2025 copy". That is the right way round: section
		// 9 keeps one note per document, the panel prints it to the institution, and a note
		// written for a colleague is not one an institution should be reading.
		update_post_meta( $post_id, self::META_NOTE, wp_slash( $note ) );

		// The line that closes the gate, and it is here rather than after the log or the mail
		// for the same reason it is a delete and not a rewrite: nothing between this request
		// and the member's next page load may leave the account open.
		delete_option( self::option_name( $record ) );

		// Every invitation still outstanding goes with the access it would have granted. The
		// accept path asks the gate for itself as well, because a link already in somebody's
		// mailbox is not recalled by a database write; this is so a manager is not shown a
		// queue of pending invitations to an institution that cannot admit anybody.
		if ( class_exists( 'WPCPM_Institution_Invite' ) && method_exists( 'WPCPM_Institution_Invite', 'cancel_for_institution' ) ) {
			WPCPM_Institution_Invite::cancel_for_institution( $record );
		}

		self::add_event( $post_id, self::EVENT_REVOKED );

		WPCPM_Institution_Audit::record(
			array(
				'kind'        => self::LOG_REVOKE,
				'institution' => $record,
				'subject'     => (string) $post_id,
				'actor'       => get_current_user_id(),
				'ground'      => isset( $decision['ground'] ) ? (string) $decision['ground'] : '',
				'evidence'    => WPCPM_Institution_Audit::EVIDENCE_CACHE,
				'message'     => __( 'An accepted Collaboration Agreement was revoked, and the institution\'s account closed.', 'wpcredits-program-manager' ),
				// The note as the document stores it, for the institution's history to show why
				// (the audit folds a string to one line; the document keeps the lines).
				'data'        => array(
					'kind'    => (string) get_post_meta( $post_id, self::META_KIND, true ),
					'members' => count( WPCPM_Institution_Members::members_of( $record ) ),
					'note'    => $note,
				),
			)
		);

		// In site mode the next sync writes the option from the index row, so the row says Revoked too
		// (release 2), and the school stays revoked.
		self::keep_index( $record, array( 'status' => self::AIRTABLE_REVOKED ) );

		// No rebuild, so the lock is released with nothing left to do under it: an option
		// this handler deleted is one the next sync writes from the base, which now says
		// `Revoked`, and rebuilding here would put a row back for the sake of putting one
		// back.
		self::unlock( $record );

		self::mail_revoked( $record, $post_id, $note );

		self::bounce( 'agreement-revoked' );
	}

	/**
	 * Why a revoked agreement may not be reinstated for a school, if it may not: reinstated, the next institutions sync
	 * would close it again. One rule for the handler that refuses it and the Administrator Dashboard's card that does not
	 * offer it (1.123.102). `unlisted` when the site's list of institutions does not hold the school (the sync's revoke
	 * phase closes that one); `left` when its stage is outside the active stages, by the sync's own test
	 * (`WPCPM_Institutions_Sync::is_in_pipeline()`) against `institution_active_stages` read as the Institutions screen's
	 * Agreements tab reads it, so a listed school with no stage is inside.
	 *
	 * @param string $record Institutions record ID.
	 * @return array{reason: string, stage: string} `reason` '' (it may be), `left` or `unlisted`; `stage` the school's,
	 *                                              trimmed, '' when it has none or is not listed.
	 */
	public static function reinstate_block( $record ) {
		$row = WPCPM_Institutions_Index::row( trim( (string) $record ) );

		if ( ! is_array( $row ) ) {
			return array(
				'reason' => 'unlisted',
				'stage'  => '',
			);
		}

		$stage  = isset( $row['stage'] ) && is_scalar( $row['stage'] ) ? trim( (string) $row['stage'] ) : '';
		$active = (array) WPCPM_Settings::get_value( 'institution_active_stages', array() );

		return array(
			'reason' => WPCPM_Institutions_Sync::is_in_pipeline( $stage, $active ) ? '' : 'left',
			'stage'  => $stage,
		);
	}

	/**
	 * What is said in place of Reinstate (1.123.102): for a school not in the site's list, that it is not; for one outside
	 * the active stages, its stage and where the stage is moved, Airtable or, once the site keeps the record, the
	 * school's Partnership card.
	 *
	 * @param array $block `reinstate_block()`'s answer, with a reason.
	 * @return string Plain text.
	 */
	public static function reinstate_blocked_line( array $block ) {
		if ( 'unlisted' === $block['reason'] ) {
			return __( 'Not in the site\'s list of institutions any more, so its agreement cannot be reinstated.', 'wpcredits-program-manager' );
		}

		return sprintf(
			class_exists( 'WPCPM_Institutions_Index' ) && WPCPM_Institutions_Index::on_site()
				/* translators: %s: the institution's stage. */
				? __( 'At the stage "%s". Reinstate after it moves to an active stage on its Partnership card.', 'wpcredits-program-manager' )
				/* translators: %s: the institution's Current Stage in Airtable. */
				: __( 'At the stage "%s". Reinstate after it moves to an active stage in Airtable.', 'wpcredits-program-manager' ),
			(string) $block['stage']
		);
	}

	/**
	 * Put the most recently revoked agreement back in force (T9).
	 *
	 * The abort that makes revoking a safe click. A manager who revokes the wrong institution,
	 * or revokes the right one and is then told the paperwork was in hand all along, has one
	 * button that undoes it rather than an upload the institution has to be asked for again.
	 *
	 * While Airtable keeps the record, Airtable first, exactly as T8: the status goes back to what the document is, `On file`
	 * for a legacy row and `Accepted` for anything this site accepted, and a failed PATCH
	 * leaves both sides where they were. Then the post, then the option through `rebuild()`,
	 * which is what opens the gate on this request.
	 *
	 * Two things have to be true, and both are read from stored state rather than from the
	 * form: this is the institution's most recently revoked document, and no accepted one
	 * stands. The second is what keeps "an accepted one stands" meaning one document, which
	 * T3, T6 and T10 all rely on; the first is what stops a manager reinstating last year's
	 * agreement from a page drawn before this year's was revoked.
	 *
	 * A third, since 1.123.102: the site's list holds the school and its stage is inside the active
	 * ones (`reinstate_block()`), asked after the other two and before anything is written.
	 */
	public static function handle_reinstate() {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		$post_id = WPCPM_Request::posted_id( 'wpcpm_agreement_post' );

		check_admin_referer( self::ACTION_REINSTATE . '_' . $post_id );

		$post = self::document_in_state( $post_id, self::STATE_REVOKED );

		if ( ! $post instanceof WP_Post ) {
			self::bounce( 'agreement-not-revoked' );
		}

		$decision = WPCPM_Institution_Policy::decide(
			WPCPM_Institution_Policy::ACT_AGREEMENT,
			WPCPM_Institution_Policy::subject_post( $post, self::META_INSTITUTION )
		);

		if ( empty( $decision['allowed'] ) ) {
			wp_die( esc_html( WPCPM_Institution_Policy::refusal()->get_error_message() ), 403 );
		}

		$record = (string) get_post_meta( $post_id, self::META_INSTITUTION, true );

		if ( ! self::lock( $record ) ) {
			self::bounce( 'agreement-busy' );
		}

		// Read again under the lock, for the reason `handle_accept()` gives.
		if ( ! self::document_in_state( $post_id, self::STATE_REVOKED ) instanceof WP_Post ) {
			self::unlock( $record );
			self::bounce( 'agreement-not-revoked' );
		}

		// T9's "from" column, both halves of it, and both under the lock: the test and the
		// write that acts on it are one decision.
		if ( ! empty( self::summary( $record )['agreement_id'] ) ) {
			self::unlock( $record );
			self::bounce( 'agreement-reinstate-standing' );
		}

		if ( self::latest_revoked( $record ) !== (int) $post_id ) {
			self::unlock( $record );
			self::bounce( 'agreement-not-revoked' );
		}

		// A school the site's list no longer holds, or one outside the active stages, is not reinstated, from any form
		// (1.123.102): reinstated now, the next institutions sync would close it again. Asked under the lock, from the list
		// as it is now, before anything is written or sent.
		WPCPM_Institutions_Index::forget_cached();

		$block = self::reinstate_block( $record );

		if ( '' !== $block['reason'] ) {
			self::unlock( $record );
			self::bounce( 'unlisted' === $block['reason'] ? 'agreement-reinstate-unlisted' : 'agreement-reinstate-left' );
		}

		$kind   = (string) get_post_meta( $post_id, self::META_KIND, true );
		$status = self::KIND_LEGACY === $kind ? self::AIRTABLE_ON_FILE : self::AIRTABLE_ACCEPTED;

		$fields = WPCPM_Institutions_Sync::fields();
		$written = self::write_base( $record, array( $fields['agr_status'] => $status ) );

		if ( ! $written ) {
			self::unlock( $record );
			self::bounce( 'agreement-airtable' );
		}

		$today = wp_date( 'Y-m-d' );

		update_post_meta( $post_id, self::META_STATE, self::STATE_ACCEPTED );
		update_post_meta( $post_id, self::META_DECIDED_BY, get_current_user_id() );

		// Today, not the day it was first accepted. The revocation already overwrote that
		// date with its own, because a document carries one decision's note and date at a
		// time, and the honest answer to "in force since when" for a document that spent a
		// fortnight out of force is the day it came back. The event rows keep every step.
		update_post_meta( $post_id, self::META_DECIDED_AT, $today );

		self::add_event( $post_id, self::EVENT_REINSTATED );

		WPCPM_Institution_Audit::record(
			array(
				'kind'        => self::LOG_REINSTATE,
				'institution' => $record,
				'subject'     => (string) $post_id,
				'actor'       => get_current_user_id(),
				'ground'      => isset( $decision['ground'] ) ? (string) $decision['ground'] : '',
				'evidence'    => WPCPM_Institution_Audit::EVIDENCE_CACHE,
				'message'     => __( 'A revoked Collaboration Agreement was reinstated, and the institution\'s account opened again.', 'wpcredits-program-manager' ),
				'data'        => array(
					'kind'   => $kind,
					'status' => $status,
				),
			)
		);

		// In site mode the index row says the status the base was told (release 2).
		self::keep_index( $record, array( 'status' => $status ) );

		// Released before the rebuild, which takes the same lock for its own critical
		// section, exactly as `handle_accept()` does. Nothing is left unguarded: the post is
		// accepted now, so a second reinstatement is refused by the state test.
		self::unlock( $record );

		$option = self::rebuild( $record, self::airtable_block( $record, array( 'status' => $status ) ) );

		self::mail_reinstated( $record, $post_id );

		// A held lock means a sync was rebuilding this very record and skipped rather than
		// raced it. Both writes have landed and the gate is still shut, which is what the
		// manager is told rather than "the account is open", for the reason `handle_accept()`
		// gives at the same line.
		if ( empty( $option ) ) {
			self::bounce( 'agreement-later' );
		}

		self::bounce( 'agreement-reinstated' );
	}

	/**
	 * Take a submitted document back before anybody has read it (T4).
	 *
	 * A member's control, and a manager's on their behalf. The file goes at once rather than
	 * on the discard cron's schedule: withdrawing is what somebody does when they realize
	 * they attached the wrong document, and "it will be deleted within thirty days" is not
	 * the answer that person wants. Nothing is mailed, because nothing happened that anyone
	 * else needs to be told about, and the base was never told the document arrived in a way
	 * a withdrawal has to undo.
	 */
	public static function handle_withdraw() {
		if ( ! is_user_logged_in() ) {
			wp_die( esc_html__( 'You need to be signed in to withdraw an agreement.', 'wpcredits-program-manager' ), 403 );
		}

		$post_id = WPCPM_Request::posted_id( 'wpcpm_agreement_post' );

		check_admin_referer( self::ACTION_WITHDRAW . '_' . $post_id );

		$post = self::submitted_post( $post_id );

		if ( ! $post instanceof WP_Post ) {
			self::bounce( 'agreement-gone' );
		}

		// The subject is the document's own institution stamp, never a posted record: the one
		// refusal this handler has to make is a member of B withdrawing A's document, and a
		// posted field is exactly what such a request would carry.
		$decision = WPCPM_Institution_Policy::decide(
			WPCPM_Institution_Policy::ACT_AGREEMENT,
			WPCPM_Institution_Policy::subject_post( $post, self::META_INSTITUTION )
		);

		if ( empty( $decision['allowed'] ) ) {
			wp_die( esc_html( WPCPM_Institution_Policy::refusal()->get_error_message() ), 403 );
		}

		$record = (string) get_post_meta( $post_id, self::META_INSTITUTION, true );

		// The file goes at once and cannot be had back, so the press asks first (Scan release 2, IDB-03): the
		// button's own question, on a page of its own when the script did not ask it.
		$words = WPCPM_Institution_Panel::withdraw_words( $post_id, $decision );

		WPCPM_Request::ask_first(
			array(
				'question'     => $words['question'],
				'button'       => $words['button'],
				'nonce_action' => self::ACTION_WITHDRAW . '_' . $post_id,
			)
		);

		// The same lock accept and return take, for the same reason and from the other side:
		// a member pressing Withdraw in the second a manager presses Accept must lose or win
		// outright, never delete the file out from under an acceptance that is mid-flight.
		if ( ! self::lock( $record ) ) {
			self::bounce( 'agreement-busy' );
		}

		if ( ! self::submitted_post( $post_id ) instanceof WP_Post ) {
			self::unlock( $record );
			self::bounce( 'agreement-gone' );
		}

		update_post_meta( $post_id, self::META_STATE, self::STATE_WITHDRAWN );
		update_post_meta( $post_id, self::META_DECIDED_BY, get_current_user_id() );
		update_post_meta( $post_id, self::META_DECIDED_AT, wp_date( 'Y-m-d' ) );

		self::forget_file( $post_id );
		self::add_event( $post_id, self::EVENT_WITHDRAWN );

		WPCPM_Institution_Audit::record(
			array(
				'kind'        => self::LOG_WITHDRAW,
				'institution' => $record,
				'subject'     => (string) $post_id,
				'actor'       => get_current_user_id(),
				'ground'      => isset( $decision['ground'] ) ? (string) $decision['ground'] : '',
				'evidence'    => WPCPM_Institution_Audit::EVIDENCE_CACHE,
				'message'     => __( 'A submitted Collaboration Agreement was withdrawn and its file deleted.', 'wpcredits-program-manager' ),
				'data'        => array(),
			)
		);

		self::unlock( $record );
		self::rebuild( $record, self::airtable_block( $record, array() ) );

		self::bounce( 'agreement-withdrawn' );
	}

	/**
	 * Every document waiting to be read, across every institution, oldest first.
	 *
	 * Oldest first because it is a queue somebody works through, and the institution that has
	 * waited longest is the one whose turn it is. The manager's screen reads this; nothing
	 * else does.
	 *
	 * @param int $limit Most rows to read. The queue card wants them all up to its own cap;
	 *                   the menu bubble wants only enough to know whether to print a number.
	 * @return int[] Post IDs.
	 */
	public static function awaiting_review( $limit = 200 ) {
		$posts = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => self::POST_STATUS,
				'numberposts'      => (int) $limit > 0 ? (int) $limit : 200,
				'fields'           => 'ids',
				'orderby'          => array(
					'date' => 'ASC',
					'ID'   => 'ASC',
				),
				'suppress_filters' => false,
				'meta_query'       => array(
					array(
						'key'   => self::META_STATE,
						'value' => self::STATE_SUBMITTED,
					),
				),
			)
		);

		return array_map( 'intval', (array) $posts );
	}

	/**
	 * Every document in one state, newest edit first, capped.
	 *
	 * `awaiting_review()` is this for `submitted`, oldest first, because a queue is worked
	 * in order; the Administrator Dashboard's returned and revoked lists want the most
	 * recent on top, which is the only difference. A state this class does not know
	 * answers empty rather than everything.
	 *
	 * @param string $state One of the STATE_* values.
	 * @param int    $limit Most rows to read.
	 * @return int[] Post IDs.
	 */
	public static function in_state( $state, $limit = 50 ) {
		$known = array( self::STATE_GENERATED, self::STATE_SUBMITTED, self::STATE_ACCEPTED, self::STATE_RETURNED, self::STATE_WITHDRAWN, self::STATE_SUPERSEDED, self::STATE_REVOKED );

		if ( ! in_array( (string) $state, $known, true ) ) {
			return array();
		}

		$posts = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => self::POST_STATUS,
				'numberposts'      => (int) $limit > 0 ? (int) $limit : 50,
				'fields'           => 'ids',
				'orderby'          => array(
					'modified' => 'DESC',
					'ID'       => 'DESC',
				),
				'suppress_filters' => false,
				'meta_query'       => array(
					array(
						'key'   => self::META_STATE,
						'value' => (string) $state,
					),
				),
			)
		);

		return array_map( 'intval', (array) $posts );
	}

	/**
	 * What the reviewer's checklist needs to know about one document.
	 *
	 * Facts only, in the shape the review block prints them: nothing here decides anything
	 * and nothing here is a URL. An unknown post answers with an empty array rather than a
	 * half-filled one, so a caller that forgot to check gets nothing to print.
	 *
	 * @param int $post_id Agreement post ID.
	 * @return array
	 */
	public static function review_facts( $post_id ) {
		$post_id = absint( $post_id );
		$post    = get_post( $post_id );

		if ( ! $post instanceof WP_Post || self::POST_TYPE !== $post->post_type ) {
			return array();
		}

		$record = (string) get_post_meta( $post_id, self::META_INSTITUTION, true );
		$row    = WPCPM_Institutions_Index::row( $record );
		$file   = self::file_of( $post_id );
		$author = $post->post_author ? get_userdata( (int) $post->post_author ) : false;
		$flags  = get_post_meta( $post_id, self::META_FLAGS, true );

		return array(
			'post_id'          => $post_id,
			'state'            => (string) get_post_meta( $post_id, self::META_STATE, true ),
			'kind'             => (string) get_post_meta( $post_id, self::META_KIND, true ),
			'name_on_document' => (string) get_post_meta( $post_id, self::META_NAME_ON_DOCUMENT, true ),
			'template_version' => (string) get_post_meta( $post_id, self::META_TEMPLATE_VERSION, true ),
			'institution'      => $record,
			'institution_name' => ( is_array( $row ) && '' !== trim( (string) $row['name'] ) ) ? trim( (string) $row['name'] ) : $record,
			'uploaded_by'      => $author instanceof WP_User ? $author->display_name : '',
			'uploaded_at'      => substr( (string) $post->post_date, 0, 10 ),
			'original_name'    => (string) get_post_meta( $post_id, self::META_ORIGINAL_NAME, true ),
			'flags'            => is_array( $flags ) ? array_values( $flags ) : array(),
			'size'             => null === $file ? 0 : (int) $file['size'],
			'members'          => count( WPCPM_Institution_Members::members_of( $record ) ),
		);
	}

	/**
	 * Forget the files of documents nobody is waiting on any more (T11). The daily cron body.
	 *
	 * Withdrawn and returned only. An accepted document is the agreement and is kept; a
	 * superseded one is the copy that was in force before it and is the answer to "what did
	 * we agree to last year"; a generated one has no file at all. What is left is the two
	 * states that mean "this file was a mistake or is being replaced", and holding somebody's
	 * signed paperwork for longer than there is a reason to is the thing being avoided.
	 *
	 * The post is kept in every case: the history of an institution's agreement is what the
	 * next manager reads, and a deleted row would make a return look like it never happened.
	 *
	 * Oldest first, documents that still have a file only, and paged until the query runs
	 * dry. All three are what make a run catch up rather than circle. A batch of the newest
	 * withdrawn and returned rows hands every run the same recent documents and leaves the
	 * oldest file on disk for ever, which is a retention rule that has quietly stopped
	 * retaining; asking only for rows that still have a file is what stops the front of an
	 * oldest-first queue filling with the ones this cron dealt with months ago; and paging is
	 * what carries a run past a page of documents it has to keep, so a busy month cannot hide
	 * the one file that is a year overdue behind it.
	 *
	 * The cursor counts the rows left in place rather than the rows read, because forgetting
	 * a file takes that document out of the query's own answer: counting reads would step
	 * over as many documents as were just dealt with. `DISCARD_PAGES` is the end of it: five
	 * thousand documents a night, which for a program with forty-two institutions is every
	 * one of them a hundred times over, and a cron that cannot say when it will end is worse
	 * than one that leaves the rest for tomorrow.
	 *
	 * @return int How many files were forgotten.
	 */
	public static function discard() {
		$days   = (int) WPCPM_Settings::get_value( 'agreement_discard_days', 30 );
		$cut    = time() - ( max( 1, $days ) * DAY_IN_SECONDS );
		$gone   = 0;
		$offset = 0;

		for ( $page = 0; $page < self::DISCARD_PAGES; $page++ ) {
			$posts = (array) get_posts(
				array(
					'post_type'        => self::POST_TYPE,
					'post_status'      => self::POST_STATUS,
					'numberposts'      => self::DISCARD_BATCH,
					'offset'           => $offset,
					'orderby'          => array(
						'date' => 'ASC',
						'ID'   => 'ASC',
					),
					'suppress_filters' => false,
					'meta_query'       => array(
						array(
							'key'     => self::META_STATE,
							'value'   => array( self::STATE_WITHDRAWN, self::STATE_RETURNED ),
							'compare' => 'IN',
						),
						array(
							'key'     => self::META_FILE,
							'compare' => 'EXISTS',
						),
					),
				)
			);

			foreach ( $posts as $post ) {
				if ( ! $post instanceof WP_Post ) {
					++$offset;
					continue;
				}

				// A state this pass did not ask for means the query answered more broadly than
				// it was asked to, and an accepted agreement must never lose its file to a cron.
				$state = (string) get_post_meta( $post->ID, self::META_STATE, true );
				$when  = self::decided_at_of( $post );

				// Fail closed: a document with no decided-at date and no readable post_date
				// reads as zero, or as some other value that is never "recent enough to keep",
				// and a cron that deletes files must treat "I don't know when this was decided"
				// as a reason to leave the file alone, not as permission to remove it.
				if ( ! in_array( $state, array( self::STATE_WITHDRAWN, self::STATE_RETURNED ), true ) || $when <= 0 || $when > $cut ) {
					++$offset;
					continue;
				}

				// A row whose file meta is there but says nothing readable: there is nothing to
				// delete and it stays in the answer, so the cursor steps over it like any other
				// document this pass leaves where it is.
				if ( ! self::forget_file( $post->ID ) ) {
					++$offset;
					continue;
				}

				self::add_event( $post->ID, self::EVENT_DISCARDED, 0 );

				++$gone;
			}

			if ( count( $posts ) < self::DISCARD_BATCH ) {
				break;
			}
		}

		return $gone;
	}

	/**
	 * Tell the managers what has been waiting too long. The daily digest.
	 *
	 * Sent only when something is actually overdue, and at most once a day. A queue that is
	 * somebody's job needs the reminder more than the notice each upload sends, and a digest
	 * that arrives every morning saying nothing is one nobody opens on the morning it says
	 * something. The day is stamped only when a message goes out, so an item that becomes
	 * overdue at noon is not held until tomorrow by a silent run at dawn.
	 *
	 * Only the overdue agreements of a real institution are counted, in the subject and the first line;
	 * a test institution's is still listed in the body, with "(Test)" after its name, and a digest whose
	 * only overdue agreement is a test one is still sent, saying 0.
	 *
	 * @return int How many messages went out.
	 */
	public static function remind() {
		$today = wp_date( 'Y-m-d' );

		if ( (string) get_option( self::OPT_REMINDED, '' ) === $today ) {
			return 0;
		}

		$days    = max( 1, (int) WPCPM_Settings::get_value( 'agreement_review_days', 3 ) );
		$cut     = time() - ( $days * DAY_IN_SECONDS );
		$overdue = array();
		$real    = 0;
		// Read once for the whole loop, never once per agreement.
		$tests = array_fill_keys( WPCPM_Test_Institutions::test_ids(), true );

		foreach ( self::awaiting_review() as $post_id ) {
			$post = get_post( $post_id );

			if ( ! $post instanceof WP_Post || self::post_time( $post ) > $cut ) {
				continue;
			}

			$facts = self::review_facts( $post_id );

			if ( ! empty( $facts ) ) {
				if ( isset( $tests[ trim( (string) $facts['institution'] ) ] ) || WPCPM_Sponsors_Index::is_test_name( (string) $facts['institution_name'] ) ) {
					// Listed in the digest, with its mark, and left out of the count.
					$facts['institution_name'] = WPCPM_Test_Institutions::label( (string) $facts['institution_name'], (string) $facts['institution_name'] );
				} else {
					++$real;
				}

				$overdue[] = $facts;
			}
		}

		if ( empty( $overdue ) ) {
			return 0;
		}

		$site  = WPCPM_Mail::site_name();
		$queue = WPCPM_Admin_Redirects::institutions( '', array(), 'agreements' );

		$build = static function () use ( $site, $overdue, $real, $queue, $days ) {
			// The count with its verb, in the subject's words and the first line's, and the days
			// as "the 3-day review window", so a translator has one rule to follow rather than two
			// counts crossing in one sentence. The list is one value, an agreement to a paragraph.
			$items = array();

			foreach ( $overdue as $facts ) {
				$items[] = sprintf(
					/* translators: 1: institution name, 2: date the agreement was uploaded. */
					__( '%1$s, uploaded %2$s', 'wpcredits-program-manager' ),
					$facts['institution_name'],
					$facts['uploaded_at']
				);
			}

			return WPCPM_Mail_Templates::mail(
				self::MAIL_REMINDER,
				array(
					'site_name'          => $site,
					'agreements_waiting' => sprintf(
						/* translators: %s: a number of signed agreements. */
						_n( '%s signed agreement is', '%s signed agreements are', $real, 'wpcredits-program-manager' ),
						number_format_i18n( $real )
					),
					'agreements_overdue' => sprintf(
						/* translators: %s: a number of signed agreements. */
						_n( '%s signed agreement has been', '%s signed agreements have been', $real, 'wpcredits-program-manager' ),
						number_format_i18n( $real )
					),
					'review_days'        => number_format_i18n( $days ),
					'overdue_list'       => implode( "\r\n\r\n", $items ),
					'queue_link'         => $queue,
				)
			);
		};

		$sent = (int) WPCPM_Institutions::notify_managers( self::MAIL_REMINDER, $build );

		update_option( self::OPT_REMINDED, $today, false );

		return $sent;
	}

	/**
	 * The courtesy scan, and it is presented as a courtesy everywhere it is shown.
	 *
	 * A bounded look for seven names, two of which refuse the file and five of which are
	 * recorded for the reviewer. What makes it worth writing at all is the two steps before
	 * the looking: a PDF may write `/Launch` as `/L#61unch`, and it may hide the whole
	 * object in a `FlateDecode` stream, so a scan that searched the raw bytes would pass a
	 * file any text editor could show you was hostile. Both escapes are undone first.
	 *
	 * What it is not is evidence. A token can be hidden in ways a bounded scan will not
	 * find - an object stream inside an object stream, a filter chain this does not
	 * implement, a name split across an indirect reference - and the reviewer's actual
	 * protection is download-never-inline plus their own viewer. The panel, the checklist and
	 * the tests all say so, in those words, because a "scanned: clean" badge would move
	 * somebody from "I will open this carefully" to "the site checked it".
	 *
	 * The scan itself is `WPCPM_Pdf_Check::inspect()` since 1.96.0, so the sponsor agreement
	 * runs the same one and there is a single set of bounds to keep in step.
	 *
	 * @param string $bytes The file's contents.
	 * @return array{ok: bool, reason: string, flags: string[]}
	 */
	public static function inspect_pdf( $bytes ) {
		return WPCPM_Pdf_Check::inspect( $bytes );
	}

	/**
	 * Mail the site owner an inventory of the signed files an uninstall leaves behind.
	 *
	 * Design spec 7.11: uninstall keeps the encrypted signed agreements and the key that
	 * opens them, because they are the program's legal records and a plugin being removed
	 * is no reason to lose a signature; what it must not do is leave them behind unlisted,
	 * with the posts that named them gone. So, before the posts go, every document with a
	 * file is written out as one line (institution, record ID, state, the date it was
	 * decided, the path under the private directory, the sha256 of the plaintext) and the
	 * list is mailed to the site's admin address. It is also written beside the files, but
	 * only when the last probe found the directory blocked from the web: an inventory of
	 * legal documents is not something to leave on a directory the host serves.
	 *
	 * No longer institution-only: the manifest also carries every sponsor company's kept files,
	 * appended below this method's own rows under the same `party` column, so a site owner
	 * removing the plugin gets one list rather than one per module (design spec section 8.2).
	 *
	 * Called from `WPCPM_Institutions::uninstall()`, before `delete_all()`. A site with no
	 * files sends nothing.
	 *
	 * @return array{files:int,mailed:bool,written:string} What was done.
	 */
	public static function manifest_kept_files() {
		$lines = array();

		$posts = get_posts(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);

		foreach ( $posts as $post_id ) {
			$file = get_post_meta( (int) $post_id, self::META_FILE, true );

			if ( ! is_array( $file ) || empty( $file['path'] ) ) {
				continue;
			}

			$record = (string) get_post_meta( (int) $post_id, self::META_INSTITUTION, true );
			$row    = WPCPM_Institutions_Index::row( $record );

			$lines[] = implode(
				"\t",
				array(
					is_array( $row ) && ! empty( $row['name'] ) ? (string) $row['name'] : '',
					$record,
					(string) get_post_meta( (int) $post_id, self::META_STATE, true ),
					(string) get_post_meta( (int) $post_id, self::META_DECIDED_AT, true ),
					(string) $file['path'],
					isset( $file['sha256'] ) ? (string) $file['sha256'] : '',
				)
			);
		}

		// One inventory for both modules (Sponsors design spec, section 8.2). The sponsor rows
		// carry the same six columns in the same order, and `WPCPM_Modules::uninstall()` runs
		// Institutions before Sponsors, so those posts still name their files when this runs.
		if ( class_exists( 'WPCPM_Sponsor_Agreement' ) ) {
			foreach ( WPCPM_Sponsor_Agreement::kept_rows() as $row ) {
				$lines[] = implode( "\t", array_map( 'strval', (array) $row ) );
			}
		}

		if ( empty( $lines ) ) {
			return array(
				'files'   => 0,
				'mailed'  => false,
				'written' => '',
			);
		}

		$text = implode( "\n", array_merge( array( implode( "\t", array( 'party', 'record', 'state', 'decided', 'path', 'sha256' ) ) ), $lines ) ) . "\n";

		$body = sprintf(
			/* translators: 1: number of files, 2: the private directory's path, 3: the option holding the key. */
			__( 'The WPCredits Program Manager plugin has been uninstalled. It has left %1$d signed Collaboration Agreement file(s) in place under %2$s, encrypted with the key in the option %3$s. Both were kept on purpose: they are the program\'s legal records. Below, one line per file: the institution or company, the record ID, the state, the date it was decided, the file, and the sha256 of the document.', 'wpcredits-program-manager' ),
			count( $lines ),
			WPCPM_Private_Files::base(),
			WPCPM_Private_Files::OPT_KEY
		) . "\n\n" . $text;

		$mailed = (bool) wp_mail(
			(string) get_option( 'admin_email' ),
			__( '[WPCredits] Signed agreements kept after uninstall', 'wpcredits-program-manager' ),
			$body
		);

		$written = '';
		$probe   = WPCPM_Private_Files::probe_result();

		if ( is_array( $probe ) && 'blocked' === WPCPM_Private_Files::verdict( $probe ) ) {
			$note = WPCPM_Private_Files::write_note( 'kept-agreements-' . gmdate( 'Y-m-d' ) . '.txt', $text );

			if ( ! is_wp_error( $note ) ) {
				$written = (string) $note;
			}
		}

		return array(
			'files'   => count( $lines ),
			'mailed'  => $mailed,
			'written' => $written,
		);
	}

	/**
	 * Delete every option, every lock and every post. Called on uninstall.
	 */
	public static function delete_all() {
		global $wpdb;

		// Locks share the option prefix, so one pattern removes both.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Options are addressable only by exact name; there is one per institution. Uninstall only.
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::OPT_PREFIX ) . '%' ) );

		foreach ( (array) $names as $name ) {
			delete_option( (string) $name );
		}

		$posts = get_posts(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);

		foreach ( $posts as $post_id ) {
			wp_delete_post( $post_id, true );
		}
	}

	/**
	 * The record IDs that have a stored option.
	 *
	 * The prefix is shared with the lock rows, the reminder's `wpcpm_agreement_reminded` and
	 * any `wpcpm_agreement_drift` an older version left, so the suffix is checked for the
	 * record-ID shape: that is what keeps a lock from being listed as an institution with an
	 * unreadable row.
	 *
	 * Public because the sync's revoke phase closes the gate on every institution that has
	 * left the active stages, and it needs the list of institutions that have a gate at all.
	 *
	 * @return string[]
	 */
	public static function stored_records() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Options are addressable only by exact name; there is one per institution and the screen reads them once.
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::OPT_PREFIX ) . '%' ) );

		$records = array();

		foreach ( (array) $names as $name ) {
			$suffix = substr( (string) $name, strlen( self::OPT_PREFIX ) );

			if ( WPCPM_Mentors_Sync::is_record_id( $suffix ) ) {
				$records[] = $suffix;
			}
		}

		return $records;
	}

	/**
	 * Check a stored value against the option's shape.
	 *
	 * @param mixed $stored Whatever `get_option()` returned.
	 * @return array|null The row with every field present and typed, or null.
	 */
	private static function validate( $stored ) {
		if ( ! is_array( $stored ) ) {
			return null;
		}

		if ( (int) ( isset( $stored['v'] ) ? $stored['v'] : 0 ) !== self::VERSION ) {
			return null;
		}

		if ( ! isset( $stored['settled'], $stored['site_state'], $stored['airtable_status'] ) ) {
			return null;
		}

		if ( ! is_bool( $stored['settled'] ) || ! is_string( $stored['site_state'] ) || ! is_string( $stored['airtable_status'] ) ) {
			return null;
		}

		$states = array(
			self::SUMMARY_NONE,
			self::SUMMARY_GENERATED,
			self::SUMMARY_SUBMITTED,
			self::SUMMARY_RETURNED,
			self::SUMMARY_REVOKED,
			self::SUMMARY_ACCEPTED,
			self::SUMMARY_ON_FILE,
		);

		if ( ! in_array( $stored['site_state'], $states, true ) ) {
			return null;
		}

		// A flag that disagrees with its own two sides is corruption, not a decision.
		if ( self::settles( $stored['site_state'], $stored['airtable_status'] ) !== $stored['settled'] ) {
			return null;
		}

		return array(
			'v'               => self::VERSION,
			'settled'         => $stored['settled'],
			'site_state'      => $stored['site_state'],
			'airtable_status' => $stored['airtable_status'],
			'kind'            => isset( $stored['kind'] ) ? (string) $stored['kind'] : '',
			'agreement_id'    => isset( $stored['agreement_id'] ) ? (int) $stored['agreement_id'] : 0,
			'pending_id'      => isset( $stored['pending_id'] ) ? (int) $stored['pending_id'] : 0,
			'generated_id'    => isset( $stored['generated_id'] ) ? (int) $stored['generated_id'] : 0,
			'accepted_at'     => isset( $stored['accepted_at'] ) ? (string) $stored['accepted_at'] : '',
			'drive_url'       => isset( $stored['drive_url'] ) ? (string) $stored['drive_url'] : '',
			'updated'         => isset( $stored['updated'] ) ? (int) $stored['updated'] : 0,
		);
	}

	/**
	 * The one rule: both sides settled, or not settled.
	 *
	 * @param string $site_state      A `SUMMARY_*` value.
	 * @param string $airtable_status An `Agreement Status` value.
	 * @return bool
	 */
	private static function settles( $site_state, $airtable_status ) {
		return in_array( (string) $site_state, self::SETTLED_STATES, true )
			&& in_array( (string) $airtable_status, self::AIRTABLE_SETTLED, true );
	}

	/**
	 * Every field of an Airtable block as a trimmed string, missing ones empty.
	 *
	 * @param array $airtable The block as passed in.
	 * @return array
	 */
	private static function normalise( array $airtable ) {
		$out = array();

		foreach ( array( 'status', 'kind', 'accepted_on', 'signed_on', 'accepted_by', 'document', 'submitted_on', 'template_version' ) as $key ) {
			$out[ $key ] = isset( $airtable[ $key ] ) && is_scalar( $airtable[ $key ] ) ? trim( (string) $airtable[ $key ] ) : '';
		}

		return $out;
	}

	/**
	 * The site half of the answer, from the posts.
	 *
	 * An accepted post wins whatever else exists, since a replacement upload sits beside it
	 * without unseating it. Otherwise a submitted post means "in review". Otherwise the most
	 * recent returned, revoked or generated post names the state; withdrawn and superseded
	 * posts are history and say nothing on their own.
	 *
	 * @param WP_Post[] $posts The institution's posts, newest first.
	 * @return array{site_state: string, kind: string, agreement_id: int, pending_id: int, generated_id: int, accepted_at: string, drive_url: string, route: string}
	 */
	private static function site_summary( array $posts ) {
		$accepted  = null;
		$pending   = 0;
		$generated = 0;
		$latest    = '';

		foreach ( $posts as $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}

			$state = (string) get_post_meta( $post->ID, self::META_STATE, true );

			if ( self::STATE_ACCEPTED === $state && null === $accepted ) {
				$accepted = $post;
			} elseif ( self::STATE_SUBMITTED === $state && ! $pending ) {
				$pending = (int) $post->ID;
			} elseif ( self::STATE_GENERATED === $state && ! $generated ) {
				$generated = (int) $post->ID;
			}

			if ( '' === $latest && in_array( $state, array( self::STATE_RETURNED, self::STATE_REVOKED, self::STATE_GENERATED ), true ) ) {
				$latest = $state;
			}
		}

		$out = array(
			'site_state'   => self::SUMMARY_NONE,
			'kind'         => '',
			'agreement_id' => 0,
			'pending_id'   => $pending,
			'generated_id' => $generated,
			'accepted_at'  => '',
			'drive_url'    => '',
			'route'        => '',
		);

		if ( $accepted instanceof WP_Post ) {
			$kind  = (string) get_post_meta( $accepted->ID, self::META_KIND, true );
			$drive = (string) get_post_meta( $accepted->ID, self::META_DRIVE_URL, true );

			$out['site_state']   = self::KIND_LEGACY === $kind ? self::SUMMARY_ON_FILE : self::SUMMARY_ACCEPTED;
			$out['kind']         = $kind;
			$out['agreement_id'] = (int) $accepted->ID;
			$out['accepted_at']  = self::accepted_at_of( $accepted );
			$out['drive_url']    = self::is_drive_link( $drive ) ? $drive : '';
			$out['route']        = self::was_recorded_in_airtable( $accepted->ID ) ? 'grid' : 'site';

			return $out;
		}

		if ( $pending ) {
			$out['site_state'] = self::SUMMARY_SUBMITTED;
		} elseif ( '' !== $latest ) {
			// The three states spell the same as their summaries.
			$out['site_state'] = $latest;
		}

		return $out;
	}

	/**
	 * The date an accepted post was accepted, Y-m-d.
	 *
	 * The decision date when the post records one, the post's own date otherwise.
	 *
	 * @param WP_Post $post An accepted post.
	 * @return string
	 */
	private static function accepted_at_of( WP_Post $post ) {
		$decided = self::date_or_empty( get_post_meta( $post->ID, self::META_DECIDED_AT, true ) );

		if ( '' !== $decided ) {
			return $decided;
		}

		return self::date_or_empty( substr( (string) $post->post_date, 0, 10 ) );
	}

	/**
	 * Whether a post is one the rebuild materialized from the grid.
	 *
	 * Read from the event rows rather than `post_author` or the kind. An Administrator recording
	 * an agreement on file by hand, on its institution's page, also makes a legacy post, so the
	 * kind cannot tell the two apart, and an author of 0 is incidental where the event row is
	 * the one thing written for exactly this purpose.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	private static function was_recorded_in_airtable( $post_id ) {
		foreach ( (array) get_post_meta( (int) $post_id, self::META_EVENT, false ) as $event ) {
			if ( is_array( $event ) && isset( $event['event'] ) && self::EVENT_RECORDED === $event['event'] ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Stand a legacy post up for a grid-recorded `On file` row.
	 *
	 * Author 0 and one `recorded in Airtable` event: the site did not accept anything, it
	 * noted that the program already had. The signed date comes from the base when it holds
	 * one; the decision date is the base's `Agreement Accepted On`, or today when the manager
	 * did not fill it, so the panel's "accepted on" line never reads blank.
	 *
	 * @param string $record_id Institutions record ID.
	 * @param array  $airtable  The normalized block.
	 * @return int The new post's ID, or 0.
	 */
	private static function materialise_legacy( $record_id, array $airtable ) {
		$post_id = wp_insert_post(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => self::POST_STATUS,
				'post_author' => 0,
				'post_title'  => sprintf(
					/* translators: %s: Airtable record ID of the institution. */
					__( 'Collaboration Agreement on file (%s)', 'wpcredits-program-manager' ),
					$record_id
				),
			),
			true
		);

		if ( is_wp_error( $post_id ) || ! $post_id ) {
			return 0;
		}

		$post_id  = (int) $post_id;
		$accepted = self::date_or_empty( $airtable['accepted_on'] );

		update_post_meta( $post_id, self::META_INSTITUTION, $record_id );
		update_post_meta( $post_id, self::META_STATE, self::STATE_ACCEPTED );
		update_post_meta( $post_id, self::META_KIND, self::KIND_LEGACY );
		update_post_meta( $post_id, self::META_DRIVE_URL, esc_url_raw( $airtable['document'] ) );
		update_post_meta( $post_id, self::META_SIGNED_ON, self::date_or_empty( $airtable['signed_on'] ) );
		update_post_meta( $post_id, self::META_DECIDED_BY, 0 );
		update_post_meta( $post_id, self::META_DECIDED_AT, '' !== $accepted ? $accepted : wp_date( 'Y-m-d' ) );

		if ( '' !== $airtable['template_version'] ) {
			update_post_meta( $post_id, self::META_TEMPLATE_VERSION, wp_slash( sanitize_text_field( $airtable['template_version'] ) ) );
		}

		add_post_meta(
			$post_id,
			self::META_EVENT,
			array(
				'event' => self::EVENT_RECORDED,
				'at'    => time(),
				'actor' => 0,
			)
		);

		return $post_id;
	}

	/**
	 * A value as a Y-m-d date, or empty when it is not one.
	 *
	 * Airtable date fields arrive as `YYYY-MM-DD`; anything else, including a datetime, is
	 * cut to its first ten characters and must still be a real date.
	 *
	 * @param mixed $value The value to test.
	 * @return string
	 */
	private static function date_or_empty( $value ) {
		$value = substr( trim( (string) $value ), 0, self::DATE_LENGTH );

		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) ) {
			return '';
		}

		return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? $value : '';
	}

	/**
	 * Take the rebuild lock for an institution.
	 *
	 * `add_option()` is the test-and-set: it returns false when the row already exists, and
	 * it is one INSERT, so a sync tick and a manager's own write racing for the same record
	 * cannot both write. A lock older than `LOCK_TIMEOUT` belonged to a request that died
	 * between taking and releasing it, and is cleared, since otherwise that one institution
	 * could never be rebuilt again.
	 *
	 * @param string $record_id Institutions record ID.
	 * @return bool Whether the lock was taken.
	 */
	private static function lock( $record_id ) {
		$key  = self::lock_name( $record_id );
		$held = get_option( $key );

		if ( false !== $held && ( time() - (int) $held ) > self::LOCK_TIMEOUT ) {
			delete_option( $key );
		}

		return (bool) add_option( $key, time(), '', false );
	}

	/**
	 * Release the rebuild lock.
	 *
	 * @param string $record_id Institutions record ID.
	 */
	private static function unlock( $record_id ) {
		delete_option( self::lock_name( $record_id ) );
	}

	/**
	 * Return from the on-file handler with a one-shot outcome, and stop.
	 *
	 * The on-file form is drawn on the Institution Dashboard's agreement panel, for an
	 * Administrator viewing the institution, so the destination is where the request came from
	 * rather than one fixed screen; `wp_safe_redirect()` keeps that to this site, and a request
	 * with no referer lands on the Institutions screen's own address. The words for each outcome
	 * live in `WPCPM_Institution_Panel::messages()`, once, which the Institutions screen prints
	 * too, for the upload and the withdrawal made from its Manage members view.
	 *
	 * @param string $status Outcome slug.
	 */
	private static function bounce_on_file( $status ) {
		WPCPM_Flash::set( WPCPM_Institutions::FLASH, $status );

		$back = wp_get_referer();

		wp_safe_redirect( $back ? $back : WPCPM_Admin_Redirects::institutions( '', array(), 'agreements' ) );
		exit;
	}

	/**
	 * Which institution this request acts for.
	 *
	 * A member's own stamp wins, always. The posted record is the manager's on-behalf form
	 * saying which row it was drawn on, and honoring it for a member would make a hidden
	 * input the fence rather than the membership. A manager with neither a posted record nor
	 * a membership falls through to the switcher, which is where `resolve_institution()`
	 * keeps that logic for every other screen in the module.
	 *
	 * The answer is what the nonce is keyed to, so a form drawn for one institution cannot be
	 * replayed at another whatever the posted field says.
	 *
	 * @return string Institutions record ID, or ''.
	 */
	private static function record_for_request() {
		$viewer = wp_get_current_user();
		$own    = WPCPM_Institution_Members::institution_of( $viewer );

		if ( '' !== $own ) {
			return $own;
		}

		$can_manage = current_user_can( WPCPM_Roles::CAP_MANAGE );

		if ( $can_manage ) {
			$asked = WPCPM_Request::posted_text( 'wpcpm_agreement_record' );

			if ( WPCPM_Institutions_Index::has( $asked ) ) {
				return trim( $asked );
			}
		}

		return WPCPM_Institution_Roster::resolve_institution( $viewer, $can_manage );
	}

	/**
	 * How many uploads one institution gets a day.
	 *
	 * @return int
	 */
	private static function upload_limit() {
		return max( 1, (int) WPCPM_Settings::get_value( 'agreement_uploads_per_day', 5 ) );
	}

	/**
	 * The largest file this site accepts, in bytes.
	 *
	 * @return int
	 */
	private static function upload_bytes() {
		return max( 1, (int) WPCPM_Settings::get_value( 'agreement_max_mb', 10 ) ) * MB_IN_BYTES;
	}

	/**
	 * The posted file, every member typed, nothing trusted.
	 *
	 * `$_FILES` is the one superglobal a form field cannot be read out of with
	 * `WPCPM_Request`, so it is read here, once, and each member is cast on the way out. The
	 * name is sanitized and capped because it is kept for display beside the reviewer's
	 * checklist; it is never used on disk and never put in a header.
	 *
	 * @return array{error: int, size: int, tmp_name: string, name: string}
	 */
	private static function uploaded_file() {
		$empty = array(
			'error'    => UPLOAD_ERR_NO_FILE,
			'size'     => 0,
			'tmp_name' => '',
			'name'     => '',
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- `handle_upload()` verifies the nonce before it calls this.
		if ( ! isset( $_FILES['wpcpm_agreement_file'] ) || ! is_array( $_FILES['wpcpm_agreement_file'] ) ) {
			return $empty;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- As above for the nonce; every member is cast or sanitized on the lines below, which is the only sanitizing an upload admits. What makes the bytes safe is the six checks `handle_upload()` runs over them, not a filter on this array.
		$raw = wp_unslash( $_FILES['wpcpm_agreement_file'] );

		return array(
			'error'    => isset( $raw['error'] ) ? (int) $raw['error'] : UPLOAD_ERR_NO_FILE,
			'size'     => isset( $raw['size'] ) ? (int) $raw['size'] : 0,
			'tmp_name' => isset( $raw['tmp_name'] ) ? (string) $raw['tmp_name'] : '',
			'name'     => isset( $raw['name'] ) ? substr( sanitize_file_name( (string) $raw['name'] ), 0, self::MAX_FILENAME ) : '',
		);
	}

	/**
	 * Whether this path is a file PHP received on this request.
	 *
	 * `is_uploaded_file()` is what stops a posted string naming `wp-config.php` from being
	 * read out of the filesystem and stored as somebody's agreement, and it is the check
	 * being made here. It answers from PHP's own list of the files this request received,
	 * which is empty under CLI, where the test suite runs and where no `admin_post_` action
	 * can fire at all: `admin-post.php` is a web endpoint, so the branch below is unreachable
	 * from any request that could reach this handler.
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
	 * How many bytes a temporary file actually holds.
	 *
	 * @param string $path Temporary path.
	 * @return int
	 */
	private static function disk_size( $path ) {
		$size = filesize( $path );

		return false === $size ? 0 : (int) $size;
	}

	/**
	 * Read an uploaded temporary file into memory.
	 *
	 * Bounded by the size check the caller has already made, and read once: the magic bytes,
	 * the courtesy scan and `store()` all work on this one copy rather than opening the file
	 * three times and risking three different answers.
	 *
	 * @param string $path Temporary path.
	 * @return string The bytes, or '' when they could not be read.
	 */
	private static function file_bytes( $path ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- PHP's own temporary copy of the upload, by the absolute path PHP gave us; `WP_Filesystem` would ask for credentials this request has none to give.
		$bytes = file_get_contents( $path );

		return is_string( $bytes ) ? $bytes : '';
	}

	/**
	 * What the fileinfo extension says a file is, or '' when the host has none.
	 *
	 * @param string $path Path to inspect.
	 * @return string A MIME type, or ''.
	 */
	private static function mime_of( $path ) {
		return WPCPM_Pdf_Check::mime_of( $path );
	}

	/**
	 * An agreement post that is ours, private and waiting for review, or null.
	 *
	 * The one shape accept, return and withdraw all act on, so "is this still in review" is
	 * asked in one place and a second click on any of the three answers the same way.
	 *
	 * @param int $post_id Post ID.
	 * @return WP_Post|null
	 */
	private static function submitted_post( $post_id ) {
		$post = get_post( absint( $post_id ) );

		if ( ! $post instanceof WP_Post || self::POST_TYPE !== $post->post_type ) {
			return null;
		}

		if ( self::STATE_SUBMITTED !== (string) get_post_meta( $post->ID, self::META_STATE, true ) ) {
			return null;
		}

		if ( ! WPCPM_Mentors_Sync::is_record_id( get_post_meta( $post->ID, self::META_INSTITUTION, true ) ) ) {
			return null;
		}

		return $post;
	}

	/**
	 * One of this class's documents in the state a handler expects to find it, or null.
	 *
	 * `submitted_post()`'s sibling for the two states Phase 4 acts on: an accepted document
	 * to revoke, a revoked one to put back. The three questions are the same three, and each
	 * has to be asked again here. Another post type is somebody else's row; a state that has
	 * moved since the page was drawn is a second manager having pressed the button first; and
	 * an institution meta that is not a record ID is a document this handler must not carry
	 * into a PATCH, because that string is what names the row Airtable would write.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $state   The `STATE_*` value the caller requires.
	 * @return WP_Post|null
	 */
	private static function document_in_state( $post_id, $state ) {
		$post = get_post( absint( $post_id ) );

		if ( ! $post instanceof WP_Post || self::POST_TYPE !== $post->post_type ) {
			return null;
		}

		$stored = (string) get_post_meta( $post->ID, self::META_STATE, true );

		if ( (string) $state !== $stored ) {
			return null;
		}

		if ( ! WPCPM_Mentors_Sync::is_record_id( get_post_meta( $post->ID, self::META_INSTITUTION, true ) ) ) {
			return null;
		}

		return $post;
	}

	/**
	 * The institution's most recently revoked document, or 0.
	 *
	 * `posts_for()` is newest first, so the first revoked row it hands back is the one the
	 * manager's Reinstate button is drawn against. Reinstating any other would put an older
	 * agreement back in force under a newer one's revocation, which is a state no screen in
	 * this module knows how to describe.
	 *
	 * @param string $record Institutions record ID.
	 * @return int
	 */
	private static function latest_revoked( $record ) {
		return self::first_revoked( self::posts_for( $record ) );
	}

	/**
	 * The first revoked document of some.
	 *
	 * @param WP_Post[] $posts Documents, newest first.
	 * @return int Its post ID, or 0.
	 */
	private static function first_revoked( array $posts ) {
		foreach ( $posts as $post ) {
			if ( self::STATE_REVOKED === (string) get_post_meta( $post->ID, self::META_STATE, true ) ) {
				return (int) $post->ID;
			}
		}

		return 0;
	}

	/**
	 * The latest revoked document of one institution, for a screen that offers Reinstate.
	 *
	 * Reads what the handler reads (`latest_revoked()`), so a press for the ID it returns is the one
	 * the handler accepts.
	 *
	 * @param string $record Institutions record ID.
	 * @return int The document's post ID, or 0 when none is revoked.
	 */
	public static function latest_revoked_id( $record ) {
		return self::latest_revoked( trim( (string) $record ) );
	}

	/**
	 * When a document was revoked and the Administrator's note: the day the revocation recorded
	 * (`META_DECIDED_AT`), as noon of that day on the site's clock in seconds since the epoch, and
	 * the stored note, trimmed. Revoking writes meta alone, so the document's last edit is an earlier
	 * day (the trial of 1.123.89 showed the upload's date as the day revoked); it is the fallback
	 * only for a document with no decided day. Empty (`at` 0, `note` '') for anything that is not an
	 * agreement document in state revoked: an accepted one, a post of another type, an unknown ID.
	 *
	 * @param int $post_id The revoked document.
	 * @return array{at: int, note: string}
	 */
	public static function revoked_facts( $post_id ) {
		$post = get_post( (int) $post_id );

		if ( ! $post instanceof WP_Post || self::POST_TYPE !== $post->post_type || self::STATE_REVOKED !== (string) get_post_meta( $post->ID, self::META_STATE, true ) ) {
			return array(
				'at'   => 0,
				'note' => '',
			);
		}

		$decided = self::date_or_empty( get_post_meta( $post->ID, self::META_DECIDED_AT, true ) );
		$at      = 0;

		if ( '' !== $decided ) {
			// Noon on the site's clock, so the day reads the same whatever the site's zone is.
			$zone  = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
			$stamp = date_create_immutable( $decided . ' 12:00:00', $zone );
			$at    = $stamp instanceof DateTimeImmutable ? (int) $stamp->getTimestamp() : 0;
		}

		return array(
			'at'   => $at > 0 ? $at : (int) get_post_modified_time( 'U', true, $post ),
			'note' => trim( (string) get_post_meta( (int) $post->ID, self::META_NOTE, true ) ),
		);
	}

	/**
	 * What Reinstate asks on the Institutions screen's Agreements tab, before it emails everybody at
	 * the institution.
	 *
	 * @param string $name The institution's name.
	 * @return string The question, translated and not escaped.
	 */
	public static function reinstate_question( $name ) {
		return sprintf(
			/* translators: %s: the institution's name. */
			__( 'Reinstate the agreement with %s? It is back in force at once, and everybody at the institution is emailed.', 'wpcredits-program-manager' ),
			(string) $name
		);
	}

	/**
	 * The stored file a document points at, or null when it has none.
	 *
	 * A generated post and a legacy row both have none, and both are legitimate; the caller
	 * decides whether that is a 404 or a fact for the checklist.
	 *
	 * @param int $post_id Post ID.
	 * @return array{path: string, size: int, sha256: string}|null
	 */
	private static function file_of( $post_id ) {
		$file = get_post_meta( absint( $post_id ), self::META_FILE, true );

		if ( ! is_array( $file ) || empty( $file['path'] ) ) {
			return null;
		}

		return array(
			'path'   => (string) $file['path'],
			'size'   => isset( $file['size'] ) ? (int) $file['size'] : 0,
			'sha256' => isset( $file['sha256'] ) ? (string) $file['sha256'] : '',
		);
	}

	/**
	 * Delete a document's file and the meta that pointed at it.
	 *
	 * Both, in that order, and the meta whether or not the delete reported success: a row
	 * pointing at bytes that are not there any more is what would make the panel offer a
	 * download that 500s.
	 *
	 * @param int $post_id Post ID.
	 * @return bool Whether there was a file to forget.
	 */
	private static function forget_file( $post_id ) {
		$file = self::file_of( $post_id );

		if ( null === $file ) {
			return false;
		}

		WPCPM_Private_Files::forget( $file['path'] );
		delete_post_meta( (int) $post_id, self::META_FILE );

		return true;
	}

	/**
	 * Add one row to a document's event log.
	 *
	 * @param int      $post_id Post ID.
	 * @param string   $event   What happened, in the words the log prints.
	 * @param int|null $actor   Who did it; null for the current user, 0 for the system.
	 */
	private static function add_event( $post_id, $event, $actor = null ) {
		add_post_meta(
			(int) $post_id,
			self::META_EVENT,
			array(
				'event' => (string) $event,
				'at'    => time(),
				'actor' => null === $actor ? get_current_user_id() : (int) $actor,
			)
		);
	}

	/**
	 * Retire one document, with a row saying so.
	 *
	 * @param int $post_id Post ID.
	 */
	private static function supersede( $post_id ) {
		update_post_meta( (int) $post_id, self::META_STATE, self::STATE_SUPERSEDED );
		self::add_event( (int) $post_id, self::EVENT_SUPERSEDED );
	}

	/**
	 * Retire the generated templates an upload has just answered, and say which version and name.
	 *
	 * A template the institution generated and then signed is the same agreement, so the
	 * generated row stops being an outstanding step. The version comes back so the uploaded
	 * copy can carry it: that is what lets the reviewer's checklist say which template the
	 * paper in front of them was cut from, on a copy that arrived as a scan with nothing
	 * machine-readable in it. The name the school typed on that document comes back with it.
	 *
	 * @param string $record Institutions record ID.
	 * @param int    $except The new post, which is not to be touched.
	 * @return array{version: string, name: string} The newest generated document's template
	 *                                              version and name on the document, each '' when none.
	 */
	private static function supersede_generated( $record, $except ) {
		$version = '';
		$name    = '';
		$found   = false;

		foreach ( self::posts_for( $record ) as $post ) {
			if ( (int) $post->ID === (int) $except ) {
				continue;
			}

			if ( self::STATE_GENERATED !== (string) get_post_meta( $post->ID, self::META_STATE, true ) ) {
				continue;
			}

			// `posts_for()` is newest first, so the first one found is the one they printed. The
			// version is the newest one recorded, as before; the name is the newest document's.
			if ( '' === $version ) {
				$version = (string) get_post_meta( $post->ID, self::META_TEMPLATE_VERSION, true );
			}

			if ( ! $found ) {
				$found = true;
				$name  = (string) get_post_meta( $post->ID, self::META_NAME_ON_DOCUMENT, true );
			}

			self::supersede( (int) $post->ID );
		}

		return array(
			'version' => $version,
			'name'    => $name,
		);
	}

	/**
	 * How the base spells one of this class's kinds.
	 *
	 * @param string $kind A `KIND_*` value.
	 * @return string The `Agreement Kind` choice, or '' for a kind the base has no word for.
	 */
	private static function airtable_kind( $kind ) {
		$map = array(
			self::KIND_TEMPLATE => self::AIRTABLE_KIND_TEMPLATE,
			self::KIND_OWN      => self::AIRTABLE_KIND_OWN,
			self::KIND_LEGACY   => self::AIRTABLE_KIND_LEGACY,
		);

		return isset( $map[ (string) $kind ] ) ? $map[ (string) $kind ] : '';
	}

	/**
	 * The cells this institution's agreement state says the base should hold.
	 *
	 * Every transition builds its own `$cells` inline, because each one knows exactly what it
	 * has just changed. A retry knows nothing of the sort: the request that owed the write is
	 * hours gone, and the document it was about may have been accepted, returned or
	 * replaced since. So the cells are derived here from what the site holds now, each branch
	 * in the vocabulary of the transition that would have written it, and a state no
	 * transition writes a cell for answers with no cells rather than with a guess.
	 *
	 * A cell the site holds no value for is left out rather than sent empty. `Agreement
	 * Document` and `Agreement Accepted By` on a row this site did not accept itself are the
	 * base's own, and a retry that blanked them would be a worse fault than the one it fixes.
	 * The single cell sent empty on purpose is `Agreement Template Version`, for the reason
	 * T5 gives: `Institution-specific` standing beside a version is a contradiction.
	 *
	 * @param string $record Institutions record ID.
	 * @return array Cells for `update_records()`, keyed by the base's own column names.
	 */
	private static function airtable_cells_for( $record ) {
		$fields = WPCPM_Institutions_Sync::fields();
		$site   = self::site_summary( self::posts_for( $record ) );
		$state  = $site['site_state'];

		if ( self::SUMMARY_ACCEPTED === $state || self::SUMMARY_ON_FILE === $state ) {
			$legacy  = self::KIND_LEGACY === $site['kind'];
			$decided = (int) get_post_meta( $site['agreement_id'], self::META_DECIDED_BY, true );
			$by      = $decided ? get_userdata( $decided ) : false;
			$signed  = self::date_or_empty( get_post_meta( $site['agreement_id'], self::META_SIGNED_ON, true ) );

			$cells = array(
				$fields['agr_status']      => $legacy ? self::AIRTABLE_ON_FILE : self::AIRTABLE_ACCEPTED,
				$fields['agr_kind']        => self::airtable_kind( $site['kind'] ),
				$fields['agr_accepted_on'] => $site['accepted_at'],
			);

			// The account of the manager who decided, not whoever the cron is running as. A
			// row the reconcile materialized from the grid records nobody, and the name the
			// base already carries is then the only one anybody has.
			if ( $by instanceof WP_User && '' !== trim( (string) $by->display_name ) ) {
				$cells[ $fields['agr_accepted_by'] ] = $by->display_name;
			}

			if ( '' !== $site['drive_url'] ) {
				$cells[ $fields['agr_document'] ] = $site['drive_url'];
			}

			if ( '' !== $signed ) {
				$cells[ $fields['agr_signed_on'] ] = $signed;
			}

			// T5 writes the version on both kinds it can see, the empty value clearing one an
			// earlier upload left. T7 never writes the cell at all, and a legacy post carries
			// the version the base itself had, so a legacy row is left holding it.
			if ( ! $legacy ) {
				$cells[ $fields['agr_template'] ] = self::KIND_TEMPLATE === $site['kind']
					? (string) get_post_meta( $site['agreement_id'], self::META_TEMPLATE_VERSION, true )
					: '';
			}

			// T10: a replacement uploaded while an agreement stands owes the base its date
			// and nothing else, and that date is still owed now.
			if ( $site['pending_id'] ) {
				$cells[ $fields['agr_submitted_on'] ] = self::submitted_on_of( $site['pending_id'] );
			}

			return $cells;
		}

		if ( self::SUMMARY_SUBMITTED === $state ) {
			// T3 with nothing standing: the awaiting status, the kind of the copy in review,
			// and the day it arrived.
			return array(
				$fields['agr_status']       => self::AIRTABLE_AWAITING,
				$fields['agr_kind']         => self::airtable_kind( (string) get_post_meta( $site['pending_id'], self::META_KIND, true ) ),
				$fields['agr_submitted_on'] => self::submitted_on_of( $site['pending_id'] ),
			);
		}

		if ( self::SUMMARY_GENERATED === $state ) {
			// T2: the kind and the version always, the status only over one the base has not
			// moved past. `WPCPM_Agreement_Generate` owns that rule and those words and is
			// loaded beside this class, so it is asked rather than spelled here a second
			// time, and the status it compares against is read the way T2 reads it.
			$cells = array(
				$fields['agr_kind']     => self::airtable_kind( self::KIND_TEMPLATE ),
				$fields['agr_template'] => (string) get_post_meta( $site['generated_id'], self::META_TEMPLATE_VERSION, true ),
			);

			if ( in_array( self::known_airtable_status( $record ), WPCPM_Agreement_Generate::AIRTABLE_STATUS_OPEN, true ) ) {
				$cells[ $fields['agr_status'] ] = WPCPM_Agreement_Generate::AIRTABLE_STATUS;
			}

			return $cells;
		}

		if ( self::SUMMARY_RETURNED === $state ) {
			return array( $fields['agr_status'] => self::AIRTABLE_RETURNED );
		}

		if ( self::SUMMARY_REVOKED === $state ) {
			return array( $fields['agr_status'] => self::AIRTABLE_REVOKED );
		}

		// Nothing stands, nothing waits, nothing was generated and nothing was sent back or
		// revoked: every document this institution ever had was withdrawn or superseded, and
		// T4 writes no cell for that. There is nothing left to finish.
		return array();
	}

	/**
	 * What the base's `Agreement Status` said the last time this site read it.
	 *
	 * `WPCPM_Agreement_Generate::airtable_status()` is the reader this mirrors, key for key,
	 * because T2's "only over a status the base has not moved past" is worth nothing if the
	 * two sides of that comparison read different sources. The option first, which every site
	 * transition rewrites as well as every sync; the pipeline index when there is no readable
	 * option, which is the case that matters here: a revoke and the sync's lock phase both
	 * delete the option, and an empty status counts as open, so the option alone would send
	 * `Template generated` over an `Awaiting review` or an `Accepted` the base already holds.
	 * That backwards move is the one thing T2 exists to refuse. Never a live read: the sync's
	 * retry is already one HTTP call per record and a second one to decide the first is a
	 * run's budget spent on a cell almost nobody is owed.
	 *
	 * @param string $record Institutions record ID.
	 * @return string
	 */
	private static function known_airtable_status( $record ) {
		$option = self::option( $record );

		if ( is_array( $option ) && isset( $option['airtable_status'] ) ) {
			return trim( (string) $option['airtable_status'] );
		}

		$row = WPCPM_Institutions_Index::row( $record );

		return is_array( $row ) && isset( $row['agreement']['status'] ) ? trim( (string) $row['agreement']['status'] ) : '';
	}

	/**
	 * The day a document in review arrived, `Y-m-d`.
	 *
	 * The post's own date, which is what T3 put in `Agreement Submitted On` on the day: the
	 * upload sent `wp_date( 'Y-m-d' )`, and whenever the retry runs, that day is still the post's.
	 *
	 * @param int $post_id A document's post ID.
	 * @return string
	 */
	private static function submitted_on_of( $post_id ) {
		$post = get_post( (int) $post_id );

		return $post instanceof WP_Post ? self::date_or_empty( substr( (string) $post->post_date, 0, 10 ) ) : '';
	}

	/**
	 * The Airtable block to rebuild an option from, after a transition wrote part of one.
	 *
	 * `rebuild()` wants the record's whole agreement block and a handler knows only the cells
	 * it just wrote. What the option already holds stands in for the rest, so a transition
	 * that changed the status does not quietly forget the Drive link a legacy row settled on.
	 * A handler whose Airtable write failed passes no changes at all and gets the state the
	 * base is still in, which is the state the sync will find on its next pass.
	 *
	 * The status is `known_airtable_status()` rather than the option's own field, so that the
	 * base's state is carried even when there is no option to read: the option is the ordinary
	 * absence rather than the rare one, because `WPCPM_Institutions_Sync::phase_revoke()`
	 * deletes it on every run for every institution outside `institution_active_stages` and a
	 * manager's revoke deletes it too, while the agreement panel stays reachable there
	 * (`WPCPM_Institution_Policy::ungated()` exempts `ACT_AGREEMENT` alone). An empty status
	 * counts as open, so a block built from an absent option would let the next Generate send
	 * `Template generated` over the `Accepted` or `Revoked` the base is really at, which is
	 * the one backwards move T2 exists to refuse; and it settles nothing, so a replacement
	 * sent back under an agreement in force would lock a settled institution out of every
	 * gated action until the sync's next rebuild (deep check FADMN-1). `retry_airtable()`
	 * still passes the status itself, because it knows whether its own PATCH carried one.
	 *
	 * @param string $record  Institutions record ID.
	 * @param array  $changed The cells this request wrote, in `rebuild()`'s vocabulary.
	 * @return array
	 */
	private static function airtable_block( $record, array $changed ) {
		$option = self::option( $record );

		return array_merge(
			array(
				'status'   => self::known_airtable_status( $record ),
				'document' => null === $option ? '' : $option['drive_url'],
			),
			$changed
		);
	}

	/**
	 * Whether a stage read from the base comes before `Confirmed`.
	 *
	 * Forward only, and never off the end: an institution already at `Student` is not moved
	 * back to `Confirmed` by an acceptance. An empty stage counts as preceding, because a
	 * record nothing has moved yet is at the start of the list rather than off it. A stage
	 * the list does not know is not moved at all: this class does not guess where somebody
	 * else's word belongs.
	 *
	 * @param string $stage The `Current Stage` value read live.
	 * @return bool
	 */
	private static function precedes_confirmed( $stage ) {
		$stage = trim( (string) $stage );

		if ( '' === $stage ) {
			return true;
		}

		$at     = array_search( $stage, self::STAGE_ORDER, true );
		$target = array_search( self::STAGE_CONFIRMED, self::STAGE_ORDER, true );

		return false !== $at && false !== $target && $at < $target;
	}

	/**
	 * The unix time a document's decision was made, falling back to when it arrived.
	 *
	 * @param WP_Post $post The document.
	 * @return int
	 */
	private static function decided_at_of( WP_Post $post ) {
		$decided = self::date_or_empty( get_post_meta( $post->ID, self::META_DECIDED_AT, true ) );

		if ( '' !== $decided ) {
			return (int) strtotime( $decided . ' 00:00:00 UTC' );
		}

		return self::post_time( $post );
	}

	/**
	 * The unix time a document was created.
	 *
	 * Read from `post_date` rather than `post_date_gmt` because the stand-ins the suite runs
	 * against carry one date, and because every comparison this feeds is in days: an offset
	 * of a few hours cannot move an item across a three-day or a thirty-day line in a way
	 * that matters to anybody.
	 *
	 * @param WP_Post $post The document.
	 * @return int
	 */
	private static function post_time( WP_Post $post ) {
		$time = strtotime( (string) $post->post_date . ' UTC' );

		return false === $time ? 0 : (int) $time;
	}

	/**
	 * The filename a download is offered under.
	 *
	 * The institution and the date, from what this site holds. Never
	 * `_wpcpm_agr_original_name`: that string is the one thing on this path an outsider chose,
	 * and a header is exactly where a chosen string should not end up.
	 *
	 * @param WP_Post $post The document.
	 * @return string
	 */
	private static function download_name( WP_Post $post ) {
		$record = (string) get_post_meta( $post->ID, self::META_INSTITUTION, true );
		$row    = WPCPM_Institutions_Index::row( $record );
		$name   = ( is_array( $row ) && '' !== trim( (string) $row['name'] ) ) ? trim( (string) $row['name'] ) : $record;
		$slug   = sanitize_title( $name );

		if ( '' === $slug ) {
			$slug = 'collaboration-agreement';
		}

		return sanitize_file_name( $slug . '-' . substr( (string) $post->post_date, 0, 10 ) ) . '.pdf';
	}

	/**
	 * The download link this request was making, for the login form to come back to.
	 *
	 * Rebuilt from the three arguments the route takes rather than read out of
	 * `REQUEST_URI`, so the host in it is this site's and not a header somebody sent.
	 *
	 * @return string
	 */
	private static function current_url() {
		return add_query_arg(
			array(
				'action'   => self::ACTION_DOWNLOAD,
				'post'     => self::requested_document(),
				'_wpnonce' => WPCPM_Request::key( '_wpnonce' ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Which document a download link names.
	 *
	 * The download is a `wp_nonce_url()` link rather than a form, so its arguments arrive in
	 * the query string and `WPCPM_Request::id()` is the right reader for them. It is the
	 * wrong reader inside a handler that receives a posted form, and `bin/check-references.php`
	 * says so of any handler that checks a nonce, which is why the read is named here instead
	 * of sitting in `handle_download()`'s body.
	 *
	 * @return int
	 */
	private static function requested_document() {
		return WPCPM_Request::id( 'post' );
	}

	/**
	 * The note a manager typed, with its line breaks.
	 *
	 * `WPCPM_Request` has no reader for a textarea, and `sanitize_text_field()` would fold
	 * the paragraphs of a note that is mailed verbatim into one line.
	 *
	 * @return string
	 */
	private static function posted_note() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The calling handler verifies the nonce before reaching here.
		if ( ! isset( $_POST['wpcpm_agreement_note'] ) || ! is_scalar( $_POST['wpcpm_agreement_note'] ) ) {
			return '';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- As above.
		return trim( sanitize_textarea_field( wp_unslash( $_POST['wpcpm_agreement_note'] ) ) );
	}

	/**
	 * What a refused return typed into its note, handed back once for the one time its form is drawn
	 * again, on the Administrator Dashboard's review block, or null when nothing is.
	 *
	 * @param int $post_id The document.
	 * @return string|null
	 */
	public static function kept_return_note( $post_id ) {
		return WPCPM_Typed_Text::kept_box( WPCPM_Typed_Text::box_form( self::TYPED_RETURN, $post_id ), 'note' );
	}

	/**
	 * What a refused revoke typed into its note, handed back once for the one time its form is drawn
	 * again, on the Institutions screen's Agreements tab, or null when nothing is.
	 *
	 * @param int $post_id The accepted document.
	 * @return string|null
	 */
	public static function kept_revoke_note( $post_id ) {
		return WPCPM_Typed_Text::kept_box( WPCPM_Typed_Text::box_form( self::TYPED_REVOKE, $post_id ), 'note' );
	}

	/**
	 * Send one message to every live member of an institution.
	 *
	 * Every member at every step, because equal members should not learn from a colleague
	 * that the account is open, or that it is not.
	 *
	 * @param string   $record  Institutions record ID.
	 * @param string   $context Mail context, for the log.
	 * @param callable $build   Builder in `WPCPM_Mail::send()`'s shape.
	 * @return int How many were sent.
	 */
	private static function mail_members( $record, $context, $build ) {
		$sent = 0;

		foreach ( WPCPM_Institution_Members::members_of( $record ) as $member ) {
			$sent += WPCPM_Mail::send( $member, $context, $build ) ? 1 : 0;
		}

		return $sent;
	}

	/**
	 * Tell the institution its signed agreement arrived (T3, T10).
	 *
	 * @param string $record  Institutions record ID.
	 * @param int    $post_id The submitted document.
	 * @return int How many members were mailed.
	 */
	private static function mail_received( $record, $post_id ) {
		$facts = self::review_facts( $post_id );

		if ( empty( $facts ) ) {
			return 0;
		}

		$site = WPCPM_Mail::site_name();
		$days = max( 1, (int) WPCPM_Settings::get_value( 'agreement_review_days', 3 ) );

		// Worked out in the member's language, the uploader's name and the working days alike.
		$build = static function () use ( $site, $facts, $days ) {
			return WPCPM_Mail_Templates::mail(
				self::MAIL_RECEIVED,
				array(
					'site_name'     => $site,
					'uploaded_on'   => $facts['uploaded_at'],
					'uploaded_by'   => '' === $facts['uploaded_by'] ? __( 'a member of your institution', 'wpcredits-program-manager' ) : $facts['uploaded_by'],
					'review_window' => sprintf(
						/* translators: %s: a number of working days. */
						_n( '%s working day', '%s working days', $days, 'wpcredits-program-manager' ),
						number_format_i18n( $days )
					),
				)
			);
		};

		return self::mail_members( $record, self::MAIL_RECEIVED, $build );
	}

	/**
	 * Tell the managers that a signed agreement is waiting to be read.
	 *
	 * One per upload. The reminder digest is what carries the queue after this; a first
	 * notice that never came would make the digest read as a surprise.
	 *
	 * @param string $record  Institutions record ID.
	 * @param int    $post_id The submitted document.
	 * @return int How many managers were mailed.
	 */
	private static function mail_landed( $record, $post_id ) {
		$facts = self::review_facts( $post_id );

		if ( empty( $facts ) ) {
			return 0;
		}

		$site  = WPCPM_Mail::site_name();
		$queue = WPCPM_Admin_Redirects::institutions( '', array(), 'agreements' );
		// What the courtesy scan noticed, or nothing: two emails in other words.
		$id = $facts['flags'] ? self::MAIL_LANDED_FLAGGED : self::MAIL_LANDED;

		$build = static function () use ( $id, $site, $facts, $queue ) {
			return WPCPM_Mail_Templates::mail(
				$id,
				array(
					'site_name'        => $site,
					'institution_name' => $facts['institution_name'],
					'uploaded_on'      => $facts['uploaded_at'],
					// An account with no name is "a member of the institution": the Administrators have the
					// institution's name beside it, and the record would tell them nothing.
					'uploaded_by'      => '' === $facts['uploaded_by'] ? __( 'a member of the institution', 'wpcredits-program-manager' ) : $facts['uploaded_by'],
					// What the scan noticed, in words, in the Administrator's language (since 1.122.23).
					'scan_flags'       => WPCPM_Pdf_Check::in_words( $facts['flags'] ),
					'queue_link'       => $queue,
				)
			);
		};

		return (int) WPCPM_Institutions::notify_managers( $id, $build );
	}

	/**
	 * Tell the institution its agreement was accepted, and its account is open (T5).
	 *
	 * The link is to the dashboard, not to the file: a download link carries a nonce, a nonce
	 * belongs to the account it was made for, and this one message goes to every member. The
	 * card at the foot of the dashboard draws each of them a link that is theirs.
	 *
	 * @param string $record  Institutions record ID.
	 * @param int    $post_id The accepted document.
	 * @return int How many members were mailed.
	 */
	private static function mail_accepted( $record, $post_id ) {
		$facts = self::review_facts( $post_id );

		if ( empty( $facts ) ) {
			return 0;
		}

		$site = WPCPM_Mail::site_name();
		$when = wp_date( 'Y-m-d' );
		$page = WPCPM_Institutions_Dashboard::page_url();

		$build = static function () use ( $site, $when, $page ) {
			return WPCPM_Mail_Templates::mail(
				self::MAIL_ACCEPTED,
				array(
					'site_name'      => $site,
					'accepted_on'    => $when,
					'dashboard_link' => $page,
				)
			);
		};

		return self::mail_members( $record, self::MAIL_ACCEPTED, $build );
	}

	/**
	 * Send the institution the manager's note, word for word (T6).
	 *
	 * Verbatim, and with reply-to the manager who wrote it: an institution told only that
	 * its agreement came back learns nothing, and the person who can answer the question it
	 * will ask is the one who sent it.
	 *
	 * A mail is plain text, so the note is read back to what was typed: a "<" the cleaner wrote as
	 * `&lt;` arrives as "<", and a quote mark or an ampersand after it as itself. It is handed over
	 * as the cleaner left it, and read back once, as every value is (`WPCPM_Mail_Templates::fill()`).
	 * The subject carries no typed text.
	 *
	 * @param string $record  Institutions record ID.
	 * @param int    $post_id The returned document.
	 * @param string $note    The note, as the cleaner left it.
	 * @return int How many members were mailed.
	 */
	private static function mail_returned( $record, $post_id, $note ) {
		$facts = self::review_facts( $post_id );

		if ( empty( $facts ) ) {
			return 0;
		}

		$site    = WPCPM_Mail::site_name();
		$manager = wp_get_current_user();
		$named   = $manager instanceof WP_User ? $manager->display_name : '';
		$headers = WPCPM_Mail::reply_to( $manager instanceof WP_User ? $manager : null );
		$when    = wp_date( 'Y-m-d' );

		$build = static function () use ( $site, $note, $named, $headers, $when ) {
			return WPCPM_Mail_Templates::mail(
				self::MAIL_RETURNED,
				array(
					'site_name'          => $site,
					'returned_on'        => $when,
					// The Administrator by name, or, for an account that holds none, in the
					// member's language, as the sponsor's returned agreement says it.
					/* translators: who sent a Collaboration Agreement back or revoked it, when the Administrator's account holds no name: "... by an Administrator, with this note:". */
					'administrator_name' => '' === trim( $named ) ? __( 'an Administrator', 'wpcredits-program-manager' ) : $named,
					'note'               => $note,
				),
				array( 'headers' => $headers )
			);
		};

		return self::mail_members( $record, self::MAIL_RETURNED, $build );
	}

	/**
	 * Tell the institution its agreement was revoked, and why (T8).
	 *
	 * Verbatim, like the return note, and for a harder reason: this message is the whole of
	 * what an institution is told about why the account it signed in to yesterday shows one
	 * panel today. It says what is limited rather than what is gone, because nothing about
	 * their students is deleted by a revocation, and it names the assigned Administrator so there is
	 * somebody to write to who is not the address this mail was sent from.
	 *
	 * The note is read back to what was typed, as in `mail_returned()`. An institution with an assigned Administrator
	 * and one with none are two emails in other words (`contact_of()`).
	 *
	 * @param string $record  Institutions record ID.
	 * @param int    $post_id The revoked document.
	 * @param string $note    The note, as the cleaner left it.
	 * @return int How many members were mailed.
	 */
	private static function mail_revoked( $record, $post_id, $note ) {
		$facts = self::review_facts( $post_id );

		if ( empty( $facts ) ) {
			return 0;
		}

		$site    = WPCPM_Mail::site_name();
		$manager = wp_get_current_user();
		$named   = $manager instanceof WP_User ? $manager->display_name : '';
		$when    = wp_date( 'Y-m-d' );
		$contact = self::contact_of( $record );
		$id      = null === $contact ? self::MAIL_REVOKED_NO_CONTACT : self::MAIL_REVOKED;

		// The country's name and contact read here, as stored; the sentence around them is the
		// template's, worded in the member's language.
		$build = static function () use ( $id, $site, $note, $named, $when, $contact ) {
			return WPCPM_Mail_Templates::mail(
				$id,
				array(
					'site_name'          => $site,
					'revoked_on'         => $when,
					/* translators: who sent a Collaboration Agreement back or revoked it, when the Administrator's account holds no name: "... by an Administrator, with this note:". */
					'administrator_name' => '' === trim( $named ) ? __( 'an Administrator', 'wpcredits-program-manager' ) : $named,
					'note'               => $note,
					'country'            => null === $contact ? '' : WPCPM_Countries::name_of( $contact['country'] ),
					'country_contact'    => null === $contact ? '' : $contact['email'],
				)
			);
		};

		return self::mail_members( $record, $id, $build );
	}

	/**
	 * Tell the institution its agreement is in force again (T9).
	 *
	 * Sent under the `agreement-accepted` context until 1.122.22, as the same account opening; an
	 * email of its own since, `agreement-reinstated`, as every email that says words of its own
	 * is. The second line answers the question the first raises, which is what happened to
	 * everything while the account was shut.
	 *
	 * @param string $record  Institutions record ID.
	 * @param int    $post_id The reinstated document.
	 * @return int How many members were mailed.
	 */
	private static function mail_reinstated( $record, $post_id ) {
		$facts = self::review_facts( $post_id );

		if ( empty( $facts ) ) {
			return 0;
		}

		$site = WPCPM_Mail::site_name();
		$when = wp_date( 'Y-m-d' );
		$page = WPCPM_Institutions_Dashboard::page_url();

		$build = static function () use ( $site, $when, $page ) {
			return WPCPM_Mail_Templates::mail(
				self::MAIL_REINSTATED,
				array(
					'site_name'      => $site,
					'reinstated_on'  => $when,
					'dashboard_link' => $page,
				)
			);
		};

		return self::mail_members( $record, self::MAIL_REINSTATED, $build );
	}

	/**
	 * Who to write to about a revoked agreement: the institution's assigned Administrator, or null
	 * when nobody is assigned, and the email then says the panel's own neutral sentence, so the two
	 * places an institution reads this read the same. Named in the body and never added as a
	 * recipient: that is the rule design spec 7.4 sets for this address everywhere it appears, and
	 * this mail is not the Administrator's business unless the institution decides it is.
	 *
	 * @param string $record Institutions record ID.
	 * @return array{country:string,email:string}|null The country and the Administrator's address.
	 */
	private static function contact_of( $record ) {
		$row     = WPCPM_Institutions_Index::row( $record );
		$country = is_array( $row ) ? (string) $row['country'] : '';
		$contact = '' === WPCPM_Countries::name_of( $country ) ? null : WPCPM_Institution_Assignment::contact_of( $record );

		if ( null === $contact || '' === trim( (string) $contact['email'] ) ) {
			return null;
		}

		return array(
			'country' => $country,
			'email'   => trim( (string) $contact['email'] ),
		);
	}

	/**
	 * Return from an agreement handler with a one-shot outcome, and stop.
	 *
	 * The same shape as `bounce_on_file()`, which Phase 2 shipped and which this phase does
	 * not touch: back where the request came from, since every one of these forms is drawn on
	 * both the institution's panel and the manager's row, with the Institutions screen as the
	 * fallback for a request that carried no referer. A decision posted from the Administrator
	 * Dashboard names its way back (`WPCPM_Return`), and goes there, to the Collaboration
	 * Agreements card: the referer is that page without the card's anchor, and a card whose last
	 * document was just decided is drawn folded. The words for each outcome live in
	 * `WPCPM_Institution_Panel::messages()`, once, because both screens print them.
	 *
	 * @param string $status Outcome slug.
	 */
	private static function bounce( $status ) {
		WPCPM_Flash::set( WPCPM_Institutions::FLASH, $status );

		$back = wp_get_referer();
		$back = $back ? $back : WPCPM_Admin_Redirects::institutions( '', array(), 'agreements' );

		wp_safe_redirect( class_exists( 'WPCPM_Return' ) ? WPCPM_Return::url( $back ) : $back );
		exit;
	}
}
