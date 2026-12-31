<?php
/**
 * Tools - the Track Builder.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Track Builder screen: every program track, what state it is in, and what to do about it.
 *
 * A tool rather than a module, so the Tools menu lists it beside the others, and its handlers do
 * their own capability and nonce check in that order rather than borrowing `WPCPM_Module`'s,
 * which serves modules (the design's decision 3.9). The rows it draws come from the store and the
 * students sync; nothing here reads Airtable, which is what lets this release ship without the
 * schema token that T2c needs.
 */
class WPCPM_Track_Builder extends WPCPM_Tool {

	/** Save a track's properties. */
	const ACTION_SAVE = 'wpcpm_track_save';

	/** Copy a track into a new one. */
	const ACTION_DUPLICATE = 'wpcpm_track_duplicate';

	/** Start a track from nothing. */
	const ACTION_NEW = 'wpcpm_track_new';

	/** Read the track's Learn course again. */
	const ACTION_COURSE = 'wpcpm_track_course';

	/** Set or clear the track's private course invitation link (#298). */
	const ACTION_INVITE = 'wpcpm_track_invite';

	/** Say who can choose the track on the registration form. */
	const ACTION_CHOICE = 'wpcpm_track_choice';

	/** How many saves History shows, the cap the semester report screen gives its own. */
	const HISTORY_LIMIT = 20;

	/** Publish a track: create its columns, then put it live. */
	const ACTION_PUBLISH = 'wpcpm_track_publish';

	/** Take a published track off the live site. */
	const ACTION_UNPUBLISH = 'wpcpm_track_unpublish';

	/** Read the base and say whether a live track still matches it. */
	const ACTION_VERIFY = 'wpcpm_track_verify';

	/** Tick one checklist item. */
	const ACTION_TICK = 'wpcpm_track_tick';

	/** Take a tick back. */
	const ACTION_UNTICK = 'wpcpm_track_untick';

	/** Flash channel for this screen's outcomes. */
	const FLASH = 'track-builder';

	/**
	 * The property form's hidden field: the track's save stamp (`WPCPM_Track_Store::revision()`) as the form was drawn.
	 * A Save posts it back, and a track saved by anybody since (Publish and Take off do not count) (the question list's own moves
	 * excepted, which hand the page the new one) is refused as stale. assets/js/track-editor.js writes a move's answer into
	 * every field of this name on its page.
	 */
	const FIELD_REVISION = 'wpcpm_track_revision';

	/**
	 * The hidden field of Publish, of Take it off the live site and of Remove a question: what was live when the page was
	 * drawn (`WPCPM_Track_Store::live_mark()`).
	 */
	const FIELD_LIVE = 'wpcpm_track_live';

	/** The turn a press that makes a track takes, and how long it holds at most, in seconds. */
	const LOCK     = 'wpcpm_track_create';
	const LOCK_TTL = 15;

	/** The box a publish that creates columns asks the track's name in (PUBLISH-LEARN-3). */
	const FIELD_CONFIRM = 'wpcpm_confirm';

	/** The columns the publish screen listed beside that box, compared at the press, never stored. */
	const FIELD_CONFIRM_COLUMNS = 'wpcpm_confirm_columns';

	/**
	 * What a listed column may be: one line of at most 255 characters, the longest column name
	 * Airtable accepts (`WPCPM_Track_Definition::MAX_COLUMN`). Anything else is dropped from the
	 * list, which then cannot match, so the press is refused rather than a value repaired.
	 *
	 * A tab is allowed, since nothing refuses one in a column name, and a track with such a column
	 * could otherwise never be published; the end is `\z`, since `$` also matches before a
	 * trailing newline, which is not one line (the final fix wave of PUBLISH-LEARN-3).
	 */
	const CONFIRM_COLUMN_PATTERN = '/^[^\x00-\x08\x0A-\x1F\x7F]{1,255}\z/u';

	/**
	 * Tool identifier.
	 *
	 * @return string
	 */
	public function id() {
		return 'track-builder';
	}

	/**
	 * Human-readable tool name.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'Track Builder', 'wpcredits-program-manager' );
	}

	/**
	 * One-line description for the Tools screen.
	 *
	 * @return string
	 */
	public function description() {
		return __( 'Every program track: what state it is in, how many students are on it, and what the last compile left out.', 'wpcredits-program-manager' );
	}

	/**
	 * The list reads the site's own tracks, so it works with no Airtable connection at all.
	 *
	 * @return bool
	 */
	public function is_ready() {
		return true;
	}

	/**
	 * How many tracks there are, and how many the live site runs.
	 *
	 * Reads the store directly rather than through `self::rows()`: a row also asks the students
	 * sync for a count per track, which scans every provisioned student, and this runs for every
	 * listed tool on every load of the Tools screen. The state is all a status line needs.
	 *
	 * @return string
	 */
	public function status_line() {
		$ids   = WPCPM_Track_Store::all_ids();
		$total = count( $ids );
		$live  = 0;

		foreach ( $ids as $post_id ) {
			$state = WPCPM_Track_Store::state( $post_id );

			if ( 'published' === $state || 'changed' === $state ) {
				++$live;
			}
		}

		return sprintf(
			/* translators: 1: how many tracks exist, 2: how many of them are published. */
			_n( '%1$s track, %2$s published.', '%1$s tracks, %2$s published.', $total, 'wpcredits-program-manager' ),
			number_format_i18n( $total ),
			number_format_i18n( $live )
		);
	}

	/**
	 * A track's own page, by its post ID, on the dashboard or in wp-admin, whichever the tool is in
	 * (`WPCPM_Tracks_View::url()`). A public static so another screen naming a track -
	 * the Sponsors screen's Tier box, for the track a Partner sponsors - can send a program
	 * manager to the one place that names it, rather than build a second address to keep in
	 * step with this one.
	 *
	 * @param int $post_id A track's post ID.
	 * @return string
	 */
	public static function track_url( $post_id ) {
		return WPCPM_Tracks_View::url( array( WPCPM_Tracks_View::ARG_TRACK => (int) $post_id ) );
	}

	/**
	 * In wp-admin's menu and on the Tools screen only until the tool has moved to the Administrator Dashboard.
	 *
	 * @return bool
	 */
	public function listed() {
		return ! class_exists( 'WPCPM_Admin_Redirects' ) || ! WPCPM_Admin_Redirects::tracks_moved();
	}

	/**
	 * Hooks.
	 */
	public function boot() {
		add_action( 'admin_post_' . self::ACTION_SAVE, array( $this, 'handle_save' ) );
		add_action( 'admin_post_' . self::ACTION_DUPLICATE, array( $this, 'handle_duplicate' ) );
		add_action( 'admin_post_' . self::ACTION_NEW, array( $this, 'handle_new' ) );
		add_action( 'admin_post_' . self::ACTION_COURSE, array( $this, 'handle_course' ) );
		add_action( 'admin_post_' . self::ACTION_INVITE, array( $this, 'handle_invite' ) );
		add_action( 'admin_post_' . self::ACTION_CHOICE, array( $this, 'handle_choice' ) );
		add_action( 'admin_post_' . self::ACTION_PUBLISH, array( $this, 'handle_publish' ) );
		add_action( 'admin_post_' . self::ACTION_UNPUBLISH, array( $this, 'handle_unpublish' ) );
		add_action( 'admin_post_' . self::ACTION_VERIFY, array( $this, 'handle_verify' ) );
		add_action( 'admin_post_' . self::ACTION_TICK, array( $this, 'handle_tick' ) );
		add_action( 'admin_post_' . self::ACTION_UNTICK, array( $this, 'handle_untick' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );

		// The question editor's five handlers live in a class of their own, so this one stays the
		// track's and the editor stays the questions' (the design's decision 22).
		( new WPCPM_Track_Editor() )->boot();

		// The certificate's presses, in a class of their own too.
		( new WPCPM_Track_Certificate_Press() )->boot();
	}

	/**
	 * The screen's own stylesheet, on this screen only.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( false === strpos( (string) $hook_suffix, $this->page_slug() ) ) {
			return;
		}

		wp_enqueue_style( 'wpcpm-track-builder', WPCPM_PLUGIN_URL . 'assets/css/track-builder.css', array( 'wpcpm-admin' ), WPCPM_VERSION );

		// The question list's arrows move a row in place and post in the background; without the
		// script the same forms post the ordinary way (the design's section 6).
		wp_enqueue_script( 'wpcpm-track-editor', WPCPM_PLUGIN_URL . 'assets/js/track-editor.js', array(), WPCPM_VERSION, true );

		// The preview draws the draft through the report form's own renderer, so it needs the sheet
		// that dresses the form on the student's page, which nothing in wp-admin enqueues otherwise
		// (decision 27). Registered first, as the calendar module does on `init`, so the handle
		// resolves whichever order the modules booted in. Two selectors in those sheets are not
		// scoped to the form, dashboard.css's `.screen-reader-text` and calendar.css's `.is-sending`
		// family; nothing on this page carries either, so they are inert here (the T3b final review).
		if ( WPCPM_Request::id( 'wpcpm_preview' ) > 0 ) {
			WPCPM_Call_Calendar::register_assets();
			wp_enqueue_style( WPCPM_Call_Calendar::STYLE );
		}
	}

	/**
	 * One row per track, in the order the tracks were made.
	 *
	 * Everything the list prints, read once here so the screen asks nothing of the store while it
	 * draws: the state, who published it last, how many students hold its status, what the last
	 * compile left out, whether a live track has lost its status from "Currently mentoring", which
	 * the students sync reads alone (the deep check of 1.109.1, BUILDER-3), and the partners the
	 * track names, a lapsed or unknown one with its note.
	 *
	 * @return array[]
	 */
	public static function rows() {
		$skipped  = get_option( WPCPM_Track_Store::OPT_SKIPPED, array() );
		$skipped  = is_array( $skipped ) ? $skipped : array();
		$settings = WPCPM_Settings::get();
		$listed   = isset( $settings['student_statuses'] ) ? array_map( 'trim', array_map( 'strval', (array) $settings['student_statuses'] ) ) : array();
		$live     = array();
		$rows     = array();

		// The status each live track runs under, by post: its published copy's, which a draft with
		// unpublished changes may no longer carry.
		foreach ( WPCPM_Tracks::live() as $live_status => $live_row ) {
			if ( is_array( $live_row ) && isset( $live_row['post'] ) ) {
				$live[ (int) $live_row['post'] ] = (string) $live_status;
			}
		}

		foreach ( WPCPM_Track_Store::all_ids() as $post_id ) {
			$post_id    = (int) $post_id;
			$definition = WPCPM_Track_Store::get( $post_id );

			if ( ! is_array( $definition ) ) {
				continue;
			}

			$status = isset( $definition['status'] ) ? (string) $definition['status'] : '';
			$last   = self::last_publish( WPCPM_Track_Store::log_entries( $post_id ) );

			$rows[] = array(
				'id'             => $post_id,
				'label'          => isset( $definition['label'] ) ? (string) $definition['label'] : '',
				'status'         => $status,
				'key'            => isset( $definition['key'] ) ? (string) $definition['key'] : '',
				'course'         => isset( $definition['course_url'] ) ? (string) $definition['course_url'] : '',
				'partners'       => self::partners_of( $definition ),
				'state'          => WPCPM_Track_Store::state( $post_id ),
				'students'       => WPCPM_Track_Publish::students( $definition )['now'],
				'published_by'   => (int) $last['by'],
				'published_at'   => (int) $last['at'],
				'skipped'        => isset( $skipped[ $post_id ] ) ? (array) $skipped[ $post_id ] : array(),
				// The live status the list lacks, or ''; matched exactly, as the sync matches.
				'unlisted'       => isset( $live[ $post_id ] ) && ! in_array( $live[ $post_id ], $listed, true ) ? $live[ $post_id ] : '',
				// From the log, not the state: an unpublished track is a draft again and is
				// still the record of what was created in the base (decision 25).
				'ever_published' => WPCPM_Track_Store::ever_published( $post_id ),
			);
		}

		return $rows;
	}

	/**
	 * A track's properties, as the form edits them.
	 *
	 * The questions are T3's, so this is what a track *is* rather than what it asks. Every track is
	 * edited here, the four original tracks included; the store keeps their statuses and keys.
	 *
	 * `learn_course_id` and `hours_target` default to an empty string, not zero: a track may have
	 * no hours target at all (a standing product decision), and a field that rendered "0" for
	 * "no target" would save back as an explicit zero the moment somebody pressed Save without
	 * touching it - turning a published track into one with unpublished changes for nothing it
	 * asked for.
	 *
	 * The partners come with what the picker offers, read here so the screen asks nothing of the
	 * sponsors store, and with their narrative, the one text the track keeps for all of them.
	 *
	 * @param int $post_id The track.
	 * @return array
	 */
	public static function form( $post_id ) {
		$post_id    = (int) $post_id;
		$definition = WPCPM_Track_Store::get( $post_id );
		$definition = is_array( $definition ) ? $definition : array();
		$published  = WPCPM_Track_Store::published( $post_id );
		$lessons    = self::lessons_of( $definition );
		$sponsors   = self::sponsors_of( $definition );

		return array(
			'id'                 => $post_id,
			// When the draft was last written, which the property form carries and a Save compares
			// (`FIELD_REVISION`).
			'revision'           => WPCPM_Track_Store::revision( $post_id ),
			'label'              => isset( $definition['label'] ) ? (string) $definition['label'] : '',
			'status'             => isset( $definition['status'] ) ? (string) $definition['status'] : '',
			'key'                => isset( $definition['key'] ) ? (string) $definition['key'] : '',
			'course_url'         => isset( $definition['course_url'] ) ? (string) $definition['course_url'] : '',
			'learn_course_id'    => isset( $definition['learn_course_id'] ) ? (int) $definition['learn_course_id'] : '',
			'hours_target'       => isset( $definition['hours_target'] ) ? (int) $definition['hours_target'] : '',
			'hue'                => isset( $definition['hue'] ) ? (string) $definition['hue'] : '',
			// The partners the draft names, and what the picker offers: the sponsors that may be
			// named today, then each one the draft names that is not among them, with its note, so a
			// save cannot drop one nobody unticked.
			'sponsors'           => $sponsors,
			'partner_choices'    => WPCPM_Track_Partners::choices( $sponsors ),
			// The draft's words for its partners, which each partner's annual report starts its
			// block for the track with once the track is published.
			'partners_narrative' => WPCPM_Track_Definition::narrative( $definition ),
			// The questions and every other track's columns, for the list under the properties
			// (T3a): the sharing index is read once here, not once per row.
			'questions'          => isset( $definition['questions'] ) && is_array( $definition['questions'] ) ? $definition['questions'] : array(),
			'others'             => WPCPM_Track_Store::others( $post_id ),
			'schema'             => self::schema_line( $definition ),
			// The columns of the published copy: a row for one of these promises no fork, since
			// that is the change `handle_save()` refuses (decision 23, the whole-branch review).
			'locked'             => is_array( $published ) && isset( $published['questions'] ) && is_array( $published['questions'] ) ? array_map( 'strval', array_keys( $published['questions'] ) ) : array(),
			// What Learn says about the course, for the line beside the link (T3c, decision 31).
			'course'             => self::course_of( $definition ),
			// The course's lessons by the form's group, and one sentence when they could not be
			// read (decision 32).
			'lessons'            => $lessons['by_group'],
			'other_lessons'      => $lessons['others'],
			'learn'              => $lessons['error'],
		);
	}

	/**
	 * What the preview draws: the draft compiled as the live site would compile it (decision 27).
	 *
	 * `compile_fields()` is the call `compile()` makes, so the preview and the published form come
	 * from the same reading of the definition, with the same authoring properties left out. The
	 * course comes too, because the student's page draws the hours box beside the course button, or
	 * in a section of its own when there is no course, and the preview draws the same (TRACKS-3).
	 *
	 * So does the partnership line, which the student's page draws after the course columns, or
	 * after the hours box on a track with no course, or on its own when there is neither, as
	 * `render_preview()` draws it: the draft's partners as they would render once published, so a
	 * partner ticked in a draft shows here before the track is published, and one unticked goes.
	 * No line appears while the tiers' switch is off, as none appears to students.
	 *
	 * @param int  $post_id The track.
	 * @param bool $live    Whether to draw the copy students have in place of the draft.
	 * @return array `track`, `label`, `fields` (column => spec), `state`, `course`, the Learn
	 *               course link or empty, and `partners`, the partnership line's HTML or empty.
	 */
	public static function preview( $post_id, $live = false ) {
		$post_id    = (int) $post_id;
		$definition = $live ? WPCPM_Track_Store::published( $post_id ) : WPCPM_Track_Store::get( $post_id );
		$definition = is_array( $definition ) ? $definition : array();

		return array(
			'track'    => $post_id,
			'label'    => isset( $definition['label'] ) ? (string) $definition['label'] : '',
			'fields'   => WPCPM_Track_Definition::compile_fields( $definition ),
			'state'    => WPCPM_Track_Store::state( $post_id ),
			'course'   => isset( $definition['course_url'] ) ? (string) $definition['course_url'] : '',
			'partners' => WPCPM_Track_Partners::render_line( isset( $definition['key'] ) ? (string) $definition['key'] : '', '', self::sponsors_of( $definition ) ),
		);
	}

	/**
	 * What History shows (the design's decision 28), read here so the screen asks the store nothing.
	 *
	 * The store hands back one revision more than shown, so the oldest shown still has the copy
	 * before it to be compared with; the one with no predecessor is the creation, and says how
	 * many questions it started with. A save that kept no definition, which the store never
	 * makes but a site's own revision handling could, is handed over with neither.
	 *
	 * @param int $post_id The track.
	 * @return array `track`, `label`, `pending` (the published copy against the draft, or null when
	 *               nothing was published), `revisions` (each `at`, `by`, a `diff` with the two copies
	 *               it compared, `was` and `is`, or a `created` count, and `pruned`), `more` (whether older saves exist than are shown), `cap`
	 *               (how many saves this site keeps, -1 for no cap), `pruned` (whether the oldest
	 *               shown may be a survivor of the site's pruning rather than the creation), `log`
	 *               (newest first) and `items` (checklist item => its label, for the log's ticks).
	 */
	public static function history( $post_id ) {
		$post_id    = (int) $post_id;
		$definition = WPCPM_Track_Store::get( $post_id );
		$definition = is_array( $definition ) ? $definition : array();
		$published  = WPCPM_Track_Store::published( $post_id );
		$kept       = WPCPM_Track_Store::revisions( $post_id, self::HISTORY_LIMIT );
		$cap        = WPCPM_Track_Store::revisions_cap( $post_id );
		$revisions  = array();

		// WordPress prunes a track's revisions to the site's cap at every save, so a list standing
		// at the cap is one whose oldest entry may be a survivor of that pruning rather than the
		// first save: it is not called the creation. At exactly cap saves this understates a real
		// creation, which is the safe direction - a save read as one more edit says less than the
		// screen knows, where "Created" would say something untrue (the final review of T3b,
		// finding 1). A cap of 0 means revisions are off, so `$kept` is empty and the "no saves
		// kept" sentence holds instead.
		$pruned = $cap >= 0 && array() !== $kept && count( $kept ) >= $cap;

		// Each entry is compared with the one at the next index, so the list is read zero-based
		// whatever the store answered.
		$kept = array_values( $kept );

		foreach ( array_slice( $kept, 0, self::HISTORY_LIMIT ) as $i => $revision ) {
			$entry = array(
				'at'      => isset( $revision['at'] ) ? (int) $revision['at'] : 0,
				'by'      => isset( $revision['by'] ) ? (int) $revision['by'] : 0,
				'diff'    => null,
				'was'     => array(),
				'is'      => array(),
				'created' => null,
				'pruned'  => false,
			);

			if ( isset( $revision['definition'] ) && is_array( $revision['definition'] ) ) {
				if ( isset( $kept[ $i + 1 ] ) ) {
					$previous      = isset( $kept[ $i + 1 ]['definition'] ) && is_array( $kept[ $i + 1 ]['definition'] ) ? $kept[ $i + 1 ]['definition'] : array();
					$entry['diff'] = WPCPM_Track_Diff::between( $previous, $revision['definition'] );
					$entry['was']  = $previous;
					$entry['is']   = $revision['definition'];
				} else {
					$entry['created'] = isset( $revision['definition']['questions'] ) && is_array( $revision['definition']['questions'] ) ? count( $revision['definition']['questions'] ) : 0;
					$entry['pruned']  = $pruned;
				}
			}

			$revisions[] = $entry;
		}

		$items = array();

		foreach ( WPCPM_Track_Publish::checklist( $post_id ) as $item => $spec ) {
			$items[ $item ] = isset( $spec['label'] ) ? (string) $spec['label'] : (string) $item;
		}

		return array(
			'track'     => $post_id,
			'label'     => isset( $definition['label'] ) ? (string) $definition['label'] : '',
			'pending'   => is_array( $published ) ? WPCPM_Track_Diff::between( $published, $definition ) : null,
			'revisions' => $revisions,
			'more'      => count( $kept ) > self::HISTORY_LIMIT,
			'cap'       => $cap,
			'pruned'    => $pruned,
			'log'       => array_reverse( WPCPM_Track_Store::log_entries( $post_id ) ),
			'items'     => $items,
		);
	}

	/**
	 * What publishing would create in the base, off the cached reading (decision 24).
	 *
	 * The same verdicts the preflight reaches, from the same class, on the reading the editor is
	 * allowed to use: the line above the question list is advice, and the publish screen reads
	 * the base afresh before anything is created. A column no control can create is left out of
	 * the count, because the preflight refuses it rather than creating it, and a row that said
	 * "publishing will create this" of it would be wrong.
	 *
	 * @param array $definition The track's definition.
	 * @return array `create` (the columns) and `age` (seconds), or empty when the base could not
	 *               be read, so the line is left off rather than guessed.
	 */
	public static function schema_line( array $definition ) {
		// Once the site keeps the students' and mentors' record a question needs no column, and the line is not drawn:
		// no client is made and Airtable is not asked.
		if ( class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() ) {
			return array();
		}

		$settings = WPCPM_Settings::get();
		$reports  = isset( $settings['reports_table'] ) ? (string) $settings['reports_table'] : '';
		$client   = new WPCPM_Airtable();
		$held     = $client->cached_schema();

		if ( is_wp_error( $held ) || '' === $reports || ! isset( $held['schema'][ $reports ]['columns'] ) || ! is_array( $held['schema'][ $reports ]['columns'] ) ) {
			return array();
		}

		$columns   = $held['schema'][ $reports ]['columns'];
		$questions = isset( $definition['questions'] ) && is_array( $definition['questions'] ) ? $definition['questions'] : array();
		$create    = array();

		foreach ( $questions as $column => $question ) {
			$column   = (string) $column;
			$question = is_array( $question ) ? $question : array();

			if ( 'create' === WPCPM_Track_Columns::judge( $column, $question, $columns ) && null !== WPCPM_Track_Columns::field( $column, $question ) ) {
				$create[] = $column;
			}
		}

		return array(
			'create' => $create,
			'age'    => isset( $held['age'] ) ? (int) $held['age'] : 0,
		);
	}

	/**
	 * What a copy of a track needs of its own: the three things two tracks may never share.
	 *
	 * @param int $post_id The track being copied.
	 * @return array
	 */
	public static function duplicate_form( $post_id ) {
		$definition = WPCPM_Track_Store::get( $post_id );
		$label      = is_array( $definition ) && isset( $definition['label'] ) ? (string) $definition['label'] : '';

		return array(
			'id'     => (int) $post_id,
			'from'   => $label,
			'label'  => '' === $label ? '' : sprintf(
				/* translators: %s: the name of the track being copied. */
				__( '%s copy', 'wpcredits-program-manager' ),
				$label
			),
			'status' => '',
			'key'    => '',
		);
	}

	/**
	 * One question, with everything its screen says about it.
	 *
	 * The sharing index, the fork it came from and the lock are read here, once, so the screen
	 * prints facts and decides nothing: `WPCPM_Track_Questions` answers each of the three from the
	 * same inputs the handler will use when Save is pressed.
	 *
	 * @param int    $post_id The track.
	 * @param string $column  The question's column, exactly as the URL carries it.
	 * @return array|null Null when the track or the question does not exist.
	 */
	public static function question_form( $post_id, $column ) {
		$post_id    = (int) $post_id;
		$column     = (string) $column;
		$definition = WPCPM_Track_Store::get( $post_id );

		if ( ! is_array( $definition ) ) {
			return null;
		}

		$questions = isset( $definition['questions'] ) && is_array( $definition['questions'] ) ? $definition['questions'] : array();

		if ( ! array_key_exists( $column, $questions ) || ! is_array( $questions[ $column ] ) ) {
			return null;
		}

		return self::about_question( $post_id, $definition, $column, $questions[ $column ] );
	}

	/**
	 * What the same boxes need for a question that is not on the track: one that was being changed when somebody removed or
	 * renamed it, for Add a question to be drawn with what was typed. Nothing of it is fixed, and nothing is said of the
	 * other tracks that ask it: the name of its own that the sentence promises is given by a Save, not by an Add.
	 *
	 * @param int    $post_id The track.
	 * @param string $column  The column it would be kept under.
	 * @return array As `question_form()`, with no question and `again` set.
	 */
	public static function question_again( $post_id, $column ) {
		return array(
			'again'       => true,
			'locked'      => false,
			'owners'      => array(),
			'forked_from' => '',
		) + self::about_question( (int) $post_id, (array) WPCPM_Track_Store::get( $post_id ), (string) $column, array() );
	}

	/**
	 * Everything a question's boxes and sentences are drawn from.
	 *
	 * @param int    $post_id    The track.
	 * @param array  $definition Its definition.
	 * @param string $column     The question's column.
	 * @param array  $question   The question as it is stored.
	 * @return array
	 */
	private static function about_question( $post_id, array $definition, $column, array $question ) {
		$key       = isset( $definition['key'] ) ? (string) $definition['key'] : '';
		$published = WPCPM_Track_Store::published( $post_id );
		$others    = WPCPM_Track_Store::others( $post_id );
		$course_id = isset( $definition['learn_course_id'] ) ? (int) $definition['learn_course_id'] : 0;
		$modules   = $course_id > 0 ? WPCPM_Learn::structure( $course_id ) : array();

		return array(
			'track'       => $post_id,
			'label'       => isset( $definition['label'] ) ? (string) $definition['label'] : '',
			'key'         => $key,
			'column'      => $column,
			'question'    => $question,
			'questions'   => isset( $definition['questions'] ) && is_array( $definition['questions'] ) ? $definition['questions'] : array(),
			'owners'      => WPCPM_Track_Questions::owners( $column, $others ),
			'forked_from' => WPCPM_Track_Questions::forked_from( $column, $key, $others ),
			'locked'      => WPCPM_Track_Questions::locked( $column, is_array( $published ) && isset( $published['questions'] ) && is_array( $published['questions'] ) ? $published['questions'] : array() ),
			// Whether an earlier question of the track was published on this column and taken off since.
			'answered'    => ! isset( $published['questions'][ $column ] ) && isset( WPCPM_Track_Store::once_published( $post_id )[ $column ] ),
			// The course's modules with their lessons for the lesson row, why they could not be
			// read when they could not, and whether there is a course at all (decision 32).
			'lessons'     => is_wp_error( $modules ) ? array() : $modules,
			'learn'       => is_wp_error( $modules ) ? $modules->get_error_message() : '',
			'course'      => $course_id > 0,
		);
	}

	/**
	 * Render the screen: a copy being started, one question, one track's properties, or the list.
	 */
	public function render_admin_page() {
		$this->require_manager();

		$track     = WPCPM_Request::id( 'wpcpm_track' );
		$duplicate = WPCPM_Request::id( 'wpcpm_duplicate' );
		$flash     = (array) WPCPM_Flash::take( self::FLASH );

		echo '<div class="wrap wpcpm-wrap">';
		echo '<h1>' . esc_html( $this->label() ) . '</h1>';

		if ( 1 === WPCPM_Request::id( 'wpcpm_new' ) ) {
			WPCPM_Track_Builder_Screen::render_new(
				array(
					'url'   => $this->admin_url(),
					'flash' => $flash,
				)
			);

			echo '</div>';

			return;
		}

		if ( $duplicate > 0 && is_array( WPCPM_Track_Store::get( $duplicate ) ) ) {
			WPCPM_Track_Builder_Screen::render_duplicate(
				array(
					'form'  => self::duplicate_form( $duplicate ),
					'url'   => $this->admin_url(),
					'flash' => $flash,
				)
			);

			echo '</div>';

			return;
		}

		$preview = WPCPM_Request::id( 'wpcpm_preview' );

		if ( $preview > 0 && is_array( WPCPM_Track_Store::get( $preview ) ) ) {
			WPCPM_Track_Builder_Screen::render_preview(
				self::preview( $preview ) + array(
					'url'   => $this->admin_url(),
					'flash' => $flash,
				)
			);

			echo '</div>';

			return;
		}

		$history = WPCPM_Request::id( 'wpcpm_history' );

		if ( $history > 0 && is_array( WPCPM_Track_Store::get( $history ) ) ) {
			WPCPM_Track_History_Screen::render( self::history( $history ) + array( 'url' => $this->admin_url() ) );

			echo '</div>';

			return;
		}

		$publish = WPCPM_Request::id( 'wpcpm_publish' );

		if ( $publish > 0 && is_array( WPCPM_Track_Store::get( $publish ) ) ) {
			$held = WPCPM_Track_Store::get( $publish );

			WPCPM_Track_Builder_Screen::render_publish(
				array(
					'track'     => $publish,
					'label'     => isset( $held['label'] ) ? (string) $held['label'] : '',
					'state'     => WPCPM_Track_Store::state( $publish ),
					// The saved definition's status, as `take_down()` and the store's
					// `unpublish()` read it.
					'reserved'  => WPCPM_Tracks::is_reserved( isset( $held['status'] ) ? (string) $held['status'] : '' ),
					'preflight' => WPCPM_Track_Publish::preflight( $publish ),
					'checklist' => WPCPM_Track_Publish::checklist( $publish ),
					'can_make'  => WPCPM_Settings::has_schema_token(),
					// The saved definition's key, which the commands the screen names in site mode take.
					'key'       => isset( $held['key'] ) ? (string) $held['key'] : '',
					'url'       => $this->admin_url(),
					'flash'     => $flash,
				)
			);

			echo '</div>';

			return;
		}

		$question = WPCPM_Request::exact( 'wpcpm_question' );

		if ( $track > 0 && '' !== $question ) {
			$form = self::question_form( $track, $question );

			if ( is_array( $form ) ) {
				WPCPM_Track_Editor_Screen::render_question(
					array(
						'form'  => $form,
						'url'   => $this->admin_url(),
						'flash' => $flash,
					)
				);

				echo '</div>';

				return;
			}
		}

		if ( $track > 0 && is_array( WPCPM_Track_Store::get( $track ) ) ) {
			WPCPM_Track_Builder_Screen::render_form(
				array(
					'form'   => self::form( $track ),
					'url'    => $this->admin_url(),
					'flash'  => $flash,
					// "Add a question under this lesson" names the lesson to choose in the
					// group's add form (decision 32).
					'lesson' => WPCPM_Request::id( 'wpcpm_lesson' ),
				)
			);

			echo '</div>';

			return;
		}

		echo '<p class="wpcpm-lede">' . esc_html( $this->description() ) . '</p>';

		WPCPM_Track_Builder_Screen::render_list(
			array(
				'rows'  => self::rows(),
				'url'   => $this->admin_url(),
				'flash' => $flash,
			)
		);

		echo '</div>';
	}

	/**
	 * Save a track's properties.
	 */
	public function handle_save() {
		$this->verify( self::ACTION_SAVE );

		$post_id = WPCPM_Request::posted_id( 'track' );
		$stored  = $this->stored( $post_id );

		if ( self::from_before( self::FIELD_REVISION ) ) {
			$this->refuse_stale( $post_id, self::updated_sentence() );
		}

		// A track saved by somebody else since this form was drawn is refused before anything is read
		// from Learn or written, with the typing kept. The old screen's form may not say which copy it
		// was drawn from, and is held to the one this press reads.
		$drawn_at = WPCPM_Request::posted_text( self::FIELD_REVISION, null );
		$drawn_at = null === $drawn_at ? WPCPM_Track_Store::revision( $post_id ) : $drawn_at;

		if ( WPCPM_Track_Store::revision( $post_id ) !== $drawn_at ) {
			$this->refuse_stale( $post_id );
		}

		$definition = self::posted_definition( $stored );
		$course     = self::resolve_course( $definition, $stored );
		$warning    = $course['warning'];
		$typed_link = isset( $definition['course_url'] ) ? (string) $definition['course_url'] : '';
		$rematched  = self::rematch_lessons( $definition, $stored );

		// Learn has answered. From here on nobody else writes this track, and what was read of it before is only good if
		// nobody did meanwhile.
		if ( ! WPCPM_Track_Turn::take( $post_id ) ) {
			$this->refuse_stale( $post_id, WPCPM_Track_Turn::busy() );
		}

		$this->stored( $post_id );

		if ( WPCPM_Track_Store::revision( $post_id ) !== $drawn_at ) {
			$this->refuse_stale( $post_id );
		}

		$lost     = WPCPM_Track_Drawn::lost( array( 'label', 'status', 'key', 'partners_narrative' ), WPCPM_Track_Builder_Screen::track_labels() );
		$problems = $lost + self::problems_of( WPCPM_Track_Store::check( $post_id, $definition ) );

		if ( array() !== $problems ) {
			$this->refuse( $post_id, $problems, self::posted_properties() );
		}

		// Nothing changed, so on the dashboard there is nothing to write and no line to add to History.
		$saved = $definition === $stored && WPCPM_Tracks_View::moved() ? $post_id : WPCPM_Track_Store::save( $post_id, $definition );

		if ( is_wp_error( $saved ) ) {
			$this->refuse( $post_id, array(), self::posted_properties(), $saved->get_error_message() );
		}

		// A link that did not resolve saves all the same (4.2), and the notice says so; so does a
		// course change that left questions with no lesson, one held back because the new course's
		// lessons could not be read (the final review of T3c), and a new link held back because
		// Learn did not answer for it (BUILDER-5).
		$warned  = '' !== $warning || 0 < $rematched['cleared'] || $rematched['held'];
		$invite  = '';

		// The link in the welcome email lets a student into the course it was saved for, and the track has another one now.
		if ( ( $definition['course_url'] ?? '' ) !== ( $stored['course_url'] ?? '' ) ) {
			WPCPM_Track_Invites::stood_for( $post_id, $stored );

			if ( WPCPM_Tracks_View::moved() && WPCPM_Track_Invites::for_other_course( $post_id, $definition ) ) {
				$warned = true;
				$invite = __( 'The course invitation link was saved for another course. Replace it.', 'wpcredits-program-manager' );
			}
		}

		$message = implode( ' ', array_filter( array( __( 'The track was saved.', 'wpcredits-program-manager' ), $warning, $rematched['message'], $invite ) ) );
		$outcome = array( 'status' => $warned ? 'warning' : 'success' ) + WPCPM_Tracks_View::saved( (int) $post_id, $message, __( 'Nothing reaches students until it is published.', 'wpcredits-program-manager' ) );

		// A new link held back while Learn could not answer for it comes back in its box, so the
		// Save the notice asks for sends it again rather than the old link (the fix round of
		// BUILDER-5), and so does one whose course answered while its lessons could not be read,
		// which `rematch_lessons()` held back (the final fix wave of BUILDER-5); every other box is
		// drawn from the track as saved.
		$held = '' !== $course['held'] ? $course['held'] : ( $rematched['held'] ? $typed_link : '' );

		if ( '' !== $held ) {
			$outcome['values'] = array( 'course_url' => $held );
		}

		$this->redirect_back(
			$outcome,
			array(
				'wpcpm_track'      => $post_id,
				// Where the box is, for a link that comes back in it; the track's own page otherwise.
				'wpcpm_track_page' => '' !== $held ? 'details' : '',
			)
		);
	}

	/**
	 * The draft a handler works on, or the list with a refusal.
	 *
	 * @param int $post_id The track.
	 * @return array
	 */
	private function stored( $post_id ) {
		$stored = WPCPM_Track_Store::get( $post_id );

		if ( ! is_array( $stored ) ) {
			$this->redirect_back(
				array(
					'status'  => 'error',
					'message' => __( 'That track does not exist.', 'wpcredits-program-manager' ),
				)
			);
		}

		return $stored;
	}

	/**
	 * Copy a track.
	 */
	public function handle_duplicate() {
		$this->verify( self::ACTION_DUPLICATE );

		$from                 = WPCPM_Request::posted_id( 'track' );
		$definition           = $this->stored( $from );
		$definition['label']  = WPCPM_Request::posted_text( 'wpcpm_label' );
		$definition['status'] = WPCPM_Request::posted_text( 'wpcpm_status' );
		$definition['key']    = WPCPM_Request::posted_text( 'wpcpm_key' );

		// No course and no hours target: the design's section 5 starts a copy's course empty, and
		// a copy that kept its original's course and target pointed its students at both until
		// somebody noticed (the deep check of 1.109.1, BUILDER-9). The questions keep their
		// lessons, which point at no course until the copy has one; the question's screen says so.
		// No partners either, for the same reason: a partner co-brands the track it chose, not
		// every copy made of it; and so no partners' narrative, which is written to those partners.
		// No certificate rule: its hours would be refused on a copy with no hours target, and the
		// rule is for the original's own code.
		unset( $definition['course_url'], $definition['learn_course_id'], $definition['hours_target'], $definition['sponsors'], $definition['partners_narrative'], $definition['certificate'] );

		$copy = $this->make(
			$definition,
			static function ( array $definition ) use ( $from ) {
				return WPCPM_Track_Store::duplicate( $from, $definition );
			},
			array( 'wpcpm_duplicate' => $from )
		);

		$this->redirect_back(
			array(
				'status'  => 'success',
				'message' => __( 'The copy was made, as a draft. Nothing reaches students until it is published.', 'wpcredits-program-manager' ),
			),
			array( 'wpcpm_track' => $copy )
		);
	}

	/**
	 * Start a track from nothing: a status, a key and a label, and an empty form (the design's 5);
	 * or from a Learn course link, which fills the course and, when the name was left empty, the
	 * name from the course's title (decision 31).
	 *
	 * Checked as a track with nothing locked to it, as a copy is, so a status or key another track
	 * holds is refused before a draft nobody asked for exists. Everything else about the track, and
	 * every question, is edited on the track's page this opens.
	 */
	public function handle_new() {
		$this->verify( self::ACTION_NEW );

		$definition = array(
			'schema_version' => WPCPM_Track_Definition::SCHEMA_VERSION,
			'status'         => WPCPM_Request::posted_text( 'wpcpm_status' ),
			'key'            => WPCPM_Request::posted_text( 'wpcpm_key' ),
			'label'          => WPCPM_Request::posted_text( 'wpcpm_label' ),
			'hue'            => '',
			'questions'      => array(),
		);

		// A link is a code, not prose: the one-line cleaner removes every `%XX`, which would rewrite a
		// link with a space in its query or an address in another alphabet. Read as typed, and through
		// esc_url_raw(), which keeps them.
		$link    = WPCPM_Request::posted_verbatim( 'wpcpm_course_url' );
		$warning = '';

		if ( '' !== $link ) {
			$definition['course_url'] = esc_url_raw( $link );
			$course                   = WPCPM_Learn::resolve( $definition['course_url'] );

			if ( is_wp_error( $course ) ) {
				// Kept as typed, with the warning (4.2): the link is shown to students and can be
				// put right on the track's page.
				$warning = sprintf(
					/* translators: %s: why the link did not resolve. */
					__( 'The course page could not be read: %s', 'wpcredits-program-manager' ),
					$course->get_error_message()
				);
			} else {
				$definition['learn_course_id'] = (int) $course['id'];

				if ( '' === $definition['label'] ) {
					$definition['label'] = (string) $course['title'];
				}
			}
		}

		$created = $this->make( $definition, array( 'WPCPM_Track_Store', 'create' ), array( 'wpcpm_new' => 1 ), $warning );

		$next = WPCPM_Tracks_View::moved()
			? __( 'Add them on its Questions page. Nothing reaches students until it is published.', 'wpcredits-program-manager' )
			: __( 'Add them below. Nothing reaches students until it is published.', 'wpcredits-program-manager' );

		$this->redirect_back(
			array(
				'status'  => '' === $warning ? 'success' : 'warning',
				'message' => implode( ' ', array_filter( array( __( 'The track was created, as a draft with no questions yet.', 'wpcredits-program-manager' ), $warning, $next ) ) ),
			),
			array( 'wpcpm_track' => $created )
		);
	}

	/**
	 * Check a new track or a copy and store it, one press at a time: two that overlap would both pass the check and make two
	 * tracks with one name. A refusal goes back to its form with everything typed and makes nothing.
	 *
	 * Checked as a track with nothing locked to it, so a status or a key another track holds is refused before a draft nobody
	 * asked for exists. On the dashboard both may stay empty and come from the name.
	 *
	 * @param array    $definition The track; its color is the first no track holds (the design's section 5).
	 * @param callable $store      Stores it: takes the definition and answers the post's ID or an error.
	 * @param array    $form       The form's address, for a refusal.
	 * @param string   $unread     Why its Learn course could not be read, or ''. A refused form says it at the course's box,
	 *                             since a name left empty was to come from there.
	 * @return int The new track.
	 */
	private function make( array $definition, callable $store, array $form, $unread = '' ) {
		$problems = WPCPM_Track_Drawn::lost( array( 'label', 'status', 'key' ), WPCPM_Track_Builder_Screen::track_labels() );
		$message  = __( 'Another track is being made right now, so nothing was made. Press the button again.', 'wpcredits-program-manager' );
		$made     = 0;
		$turn     = WPCPM_Lock::take( self::LOCK, self::LOCK_TTL );
		$left     = array();

		if ( WPCPM_Tracks_View::moved() ) {
			$left = array_filter( array( 'status', 'key' ), static fn( $property ) => '' === trim( (string) $definition[ $property ] ) );
		}

		if ( '' !== $turn ) {
			try {
				$definition['hue'] = WPCPM_Track_Palette::first_free( self::hues_in_use() );
				$definition        = array() === $left ? $definition : WPCPM_Track_Names::completed( $definition );
				$problems         += self::problems_of( WPCPM_Track_Store::check( 0, $definition ) );
				// What is wrong with the name is no fault of the boxes that were left to it.
				$problems = isset( $problems['label'] ) ? array_diff_key( $problems, array_flip( $left ) ) : $problems;
				$made     = array() === $problems ? $store( $definition ) : 0;
			} finally {
				WPCPM_Lock::release( self::LOCK, $turn );
			}

			$message = is_wp_error( $made ) ? $made->get_error_message() : (string) reset( $problems );
		}

		if ( ! is_wp_error( $made ) && (int) $made > 0 ) {
			return (int) $made;
		}

		if ( '' !== $unread && array() !== $problems ) {
			$problems += array( 'course_url' => $unread );
		}

		$typed = array();

		foreach ( array( 'label', 'status', 'key', 'course_url' ) as $property ) {
			$typed[ $property ] = trim( WPCPM_Request::posted_raw( 'wpcpm_' . $property ) );
		}

		$this->redirect_back(
			array(
				'status'   => 'error',
				'message'  => $message,
				'problems' => $problems,
				'values'   => $typed,
			),
			$form
		);
	}

	/**
	 * The hue every track holds, drafts included, so a new one can take the first that is free.
	 *
	 * @return string[]
	 */
	private static function hues_in_use() {
		$hues = array();

		foreach ( WPCPM_Track_Store::all_ids() as $post_id ) {
			$definition = WPCPM_Track_Store::get( $post_id );

			if ( is_array( $definition ) && isset( $definition['hue'] ) ) {
				$hues[] = (string) $definition['hue'];
			}
		}

		return $hues;
	}

	/**
	 * What Learn says about the track's course, for the line beside the link (decision 31).
	 *
	 * Read through `WPCPM_Learn`, which keeps the answer for a day, so a track's page costs Learn
	 * nothing after its first open.
	 *
	 * @param array $definition The track's definition.
	 * @return array `id` and `title` of the course the link resolves to, with `error` empty; or
	 *               `error` saying why it did not, with the `id` the track last resolved to and no
	 *               title; all empty for a track with no link.
	 */
	public static function course_of( array $definition ) {
		$url  = isset( $definition['course_url'] ) ? (string) $definition['course_url'] : '';
		$last = isset( $definition['learn_course_id'] ) ? (int) $definition['learn_course_id'] : 0;

		if ( '' === $url ) {
			return array(
				'id'    => 0,
				'title' => '',
				'error' => '',
			);
		}

		$course = WPCPM_Learn::resolve( $url );

		if ( is_wp_error( $course ) ) {
			return array(
				'id'    => $last,
				'title' => '',
				'error' => $course->get_error_message(),
			);
		}

		return array(
			'id'    => (int) $course['id'],
			'title' => (string) $course['title'],
			'error' => '',
		);
	}

	/**
	 * The course's lessons by the form's group, for the track's page (decision 32).
	 *
	 * Read through `WPCPM_Learn`, which keeps the structure for a day. When Learn cannot be read
	 * the lessons are left off and one sentence says why, the rule decision 24 set for the schema
	 * line; a track with no course has neither.
	 *
	 * @param array $definition The track's definition.
	 * @return array `by_group` (group => a list of lessons, each `id` and `title`), `others` (those of the modules that are no
	 *               group's) and `error`.
	 */
	public static function lessons_of( array $definition ) {
		$course_id = isset( $definition['learn_course_id'] ) ? (int) $definition['learn_course_id'] : 0;

		if ( $course_id <= 0 ) {
			return array(
				'by_group' => array(),
				'others'   => array(),
				'error'    => '',
			);
		}

		$modules = WPCPM_Learn::structure( $course_id );

		if ( is_wp_error( $modules ) ) {
			return array(
				'by_group' => array(),
				'others'   => array(),
				'error'    => $modules->get_error_message(),
			);
		}

		return array(
			'by_group' => WPCPM_Learn::by_group( $modules ),
			'others'   => WPCPM_Learn::others( $modules ),
			'error'    => '',
		);
	}

	/**
	 * Resolve the posted link to its course and set `learn_course_id` from the answer.
	 *
	 * A link that does not resolve still saves (4.2), with a warning for the notice. While the link
	 * is the one the stored ID came from, that ID is kept, so a passing outage on Learn never blanks
	 * a course; a new link that Learn says has no course gets no ID, since the last one was another
	 * course's (decision 31).
	 *
	 * A new link Learn could not answer for at all is held back: the track keeps the link and the ID
	 * it has, and the notice says the link was not taken. Stored with no ID, as it was, the track
	 * showed the new course with no lessons and no reason once Learn answered, while its questions
	 * kept the old course's lessons, and the guide says a link to a different course is not taken
	 * until Learn answers (the deep check of 1.109.1, BUILDER-5). It is the hold-back
	 * `rematch_lessons()` makes when the new course's lessons cannot be read (decision 33). The link
	 * held back is handed back too, for the box to draw it again (the fix round of BUILDER-5).
	 *
	 * @param array $definition The posted definition, by reference.
	 * @param array $stored     The definition as it was stored.
	 * @return array `warning`, or '' when the link resolved or there is none; and `held`, the new
	 *               link held back, or ''.
	 */
	private static function resolve_course( array &$definition, array $stored ) {
		$url  = isset( $definition['course_url'] ) ? (string) $definition['course_url'] : '';
		$none = array(
			'warning' => '',
			'held'    => '',
		);

		if ( '' === $url ) {
			return $none;
		}

		$course = WPCPM_Learn::resolve( $url );

		if ( ! is_wp_error( $course ) ) {
			$definition['learn_course_id'] = (int) $course['id'];

			return $none;
		}

		$unchanged = isset( $stored['course_url'] ) && (string) $stored['course_url'] === $url;

		// Learn answered for the link, or had no need to be asked, only when it said there is no
		// course there or the link is not a course's; anything else is Learn not answering.
		$answered = in_array( $course->get_error_code(), array( 'wpcpm_learn_no_course', 'wpcpm_learn_not_a_course' ), true );

		if ( ! $unchanged && ! $answered ) {
			if ( isset( $stored['course_url'] ) ) {
				$definition['course_url'] = $stored['course_url'];
			} else {
				unset( $definition['course_url'] );
			}

			if ( isset( $stored['learn_course_id'] ) ) {
				$definition['learn_course_id'] = $stored['learn_course_id'];
			} else {
				unset( $definition['learn_course_id'] );
			}

			return array(
				'warning' => sprintf(
					/* translators: %s: why Learn could not be read. */
					__( 'The new course page was not taken: %s It is taken once Learn answers for it, so save it again then.', 'wpcredits-program-manager' ),
					$course->get_error_message()
				),
				'held'    => $url,
			);
		}

		if ( $unchanged && isset( $stored['learn_course_id'] ) ) {
			$definition['learn_course_id'] = (int) $stored['learn_course_id'];
		} else {
			unset( $definition['learn_course_id'] );
		}

		return array(
			'warning' => sprintf(
				/* translators: %s: why the link did not resolve. */
				__( 'The course page could not be read: %s', 'wpcredits-program-manager' ),
				$course->get_error_message()
			),
			'held'    => '',
		);
	}

	/**
	 * When the save resolved the link to another course, match every question that carried a
	 * lesson against the new course by heading (decision 33).
	 *
	 * A match takes the new lesson; the rest lose theirs and are named, since a person who changed
	 * the course wants to know which questions still report on one. Questions with no lesson are
	 * left alone, and so is everything when the course did not change or was cleared; when they
	 * cannot be read from Learn just now, the course change is held back, since a course the
	 * questions cannot be matched to would leave them pointing outside it (the final review of T3c).
	 *
	 * @param array $definition The posted definition, by reference.
	 * @param array $stored     The definition as it was stored.
	 * @return array `message` for the notice, or '', `cleared`, how many questions lost a lesson,
	 *               and `held`, whether the course change was held back.
	 */
	private static function rematch_lessons( array &$definition, array $stored ) {
		$none = array(
			'message' => '',
			'cleared' => 0,
			'held'    => false,
		);
		$now  = isset( $definition['learn_course_id'] ) ? (int) $definition['learn_course_id'] : 0;
		$was  = isset( $stored['learn_course_id'] ) ? (int) $stored['learn_course_id'] : 0;

		if ( $now <= 0 || $now === $was ) {
			return $none;
		}

		$questions = isset( $definition['questions'] ) && is_array( $definition['questions'] ) ? $definition['questions'] : array();
		$lessoned  = false;

		foreach ( $questions as $spec ) {
			if ( is_array( $spec ) && isset( $spec['learn_lesson_id'] ) ) {
				$lessoned = true;
				break;
			}
		}

		if ( ! $lessoned ) {
			return $none;
		}

		$modules = WPCPM_Learn::structure( $now );

		if ( is_wp_error( $modules ) ) {
			// The change is held back whole. Storing the new course while the questions keep the
			// old course's lessons would make the next save see the same course on both sides,
			// so the re-match would never run and every lessoned question would read "not in this
			// course" for good (the final review of T3c). The link and the ID go back to what the
			// track holds, the ID unset when the track has none, as `posted_definition()` leaves it.
			if ( isset( $stored['course_url'] ) ) {
				$definition['course_url'] = $stored['course_url'];
			} else {
				unset( $definition['course_url'] );
			}

			if ( isset( $stored['learn_course_id'] ) ) {
				$definition['learn_course_id'] = $stored['learn_course_id'];
			} else {
				unset( $definition['learn_course_id'] );
			}

			return array(
				'message' => __( 'The course was not changed: the lessons of the new course could not be read from Learn, so the questions could not be matched to it. Try again once Learn answers.', 'wpcredits-program-manager' ),
				'cleared' => 0,
				'held'    => true,
			);
		}

		$lessons = array();

		foreach ( $modules as $module ) {
			foreach ( isset( $module['lessons'] ) && is_array( $module['lessons'] ) ? $module['lessons'] : array() as $lesson ) {
				$lessons[] = $lesson;
			}
		}

		$result                  = WPCPM_Track_Questions::rematch( $questions, $lessons );
		$definition['questions'] = $result['questions'];
		$parts                   = array( __( 'The course changed.', 'wpcredits-program-manager' ) );

		if ( array() !== $result['matched'] ) {
			$parts[] = sprintf(
				/* translators: %s: the questions, comma-separated. */
				__( 'Matched to the new course\'s lessons by heading: %s.', 'wpcredits-program-manager' ),
				implode( ', ', self::question_names( $questions, $result['matched'] ) )
			);
		}

		if ( array() !== $result['cleared'] ) {
			$parts[] = sprintf(
				/* translators: %s: the questions, comma-separated. */
				__( 'No longer pointing at a lesson: %s.', 'wpcredits-program-manager' ),
				implode( ', ', self::question_names( $questions, $result['cleared'] ) )
			);
		}

		return array(
			'message' => implode( ' ', $parts ),
			'cleared' => count( $result['cleared'] ),
			'held'    => false,
		);
	}

	/**
	 * Questions by the words a student reads, falling back to the column, for a notice.
	 *
	 * @param array    $questions Column => spec.
	 * @param string[] $columns   The columns to name.
	 * @return string[]
	 */
	private static function question_names( array $questions, array $columns ) {
		$names = array();

		foreach ( $columns as $column ) {
			$names[] = isset( $questions[ $column ]['label'] ) && '' !== (string) $questions[ $column ]['label'] ? (string) $questions[ $column ]['label'] : (string) $column;
		}

		return $names;
	}

	/**
	 * Read the track's Learn course again: forget what was kept and come back to the track, whose
	 * page reads it afresh (decision 31). For the day a lesson is added on Learn.
	 */
	public function handle_course() {
		$this->verify( self::ACTION_COURSE );

		$post_id = WPCPM_Request::posted_id( 'track' );
		$stored  = WPCPM_Track_Store::get( $post_id );

		if ( ! is_array( $stored ) ) {
			$this->redirect_back(
				array(
					'status'  => 'error',
					'message' => __( 'That track does not exist.', 'wpcredits-program-manager' ),
				)
			);
		}

		WPCPM_Learn::forget(
			isset( $stored['learn_course_id'] ) ? (int) $stored['learn_course_id'] : 0,
			isset( $stored['course_url'] ) ? (string) $stored['course_url'] : ''
		);

		$this->redirect_back(
			array(
				'status'  => 'success',
				// The press forgets what was kept; the track's page is what reads Learn again, and
				// it has not drawn yet, so the notice says what is about to happen rather than
				// reporting something that has not (the final review of T3c).
				'message' => __( 'The course is read again from Learn on this page.', 'wpcredits-program-manager' ),
			),
			array( 'wpcpm_track' => $post_id )
		);
	}

	/**
	 * Set or clear the track's course invitation link (#298), which the student welcome prints.
	 *
	 * Its own form and its own option (`WPCPM_Track_Invites`), never the definition: the link is
	 * private, so it must not reach History, a publish's diff or a seed. It takes effect at once,
	 * draft or live, since it changes no question and no column.
	 */
	public function handle_invite() {
		$this->verify( self::ACTION_INVITE );

		$post_id = WPCPM_Request::posted_id( 'track' );

		if ( ! is_array( WPCPM_Track_Store::get( $post_id ) ) ) {
			$this->redirect_back(
				array(
					'status'  => 'error',
					'message' => __( 'That track does not exist.', 'wpcredits-program-manager' ),
				)
			);
		}

		if ( self::from_before( WPCPM_Track_Invites::FIELD_MARK ) ) {
			$this->redirect_back(
				array(
					'status'  => 'error',
					'message' => __( 'Nothing was changed: the site was updated while the page was open. Try again.', 'wpcredits-program-manager' ),
				),
				array( 'wpcpm_track' => $post_id )
			);
		}

		$remove = '1' === WPCPM_Request::posted_key( WPCPM_Track_Invites::FIELD_REMOVE );
		$drawn  = WPCPM_Request::posted_text( WPCPM_Track_Invites::FIELD_MARK, null );

		// Nobody is asked about a link that is another one by now.
		$changed = WPCPM_Track_Invites::changed_since( $post_id, $drawn );

		if ( $remove && null !== $changed ) {
			$this->redirect_back(
				array(
					'status'  => 'error',
					'message' => $changed->get_error_message(),
				),
				array( 'wpcpm_track' => $post_id )
			);
		}

		if ( $remove ) {
			$link = '';

			WPCPM_Tracks_View::ask_first( WPCPM_Track_Invites::remove_question(), __( 'Remove the link', 'wpcredits-program-manager' ), self::ACTION_INVITE, array( 'wpcpm_track' => $post_id ) );
		} else {
			// A link is a code, not prose, read as typed (`handle_new()`). A post that does not hold the box, or holds
			// it as a list, is no emptied box: nothing is removed.
			$link = WPCPM_Request::posted_verbatim( WPCPM_Track_Invites::FIELD, null );
		}

		// The box is drawn empty whether or not there is a link, so an empty one is no wish to remove it: that is the press
		// above. The old screen in wp-admin held the link in its box before that was so, and emptied, that box removes it.
		$front = '1' === WPCPM_Request::posted_key( WPCPM_Track_Invites::FIELD_FRONT );

		if ( '' === $link && ! $remove && $front ) {
			$saved = new WP_Error( 'wpcpm_invite_empty', __( 'Paste the link first. Nothing was changed.', 'wpcredits-program-manager' ) );
		} else {
			$saved = null === $link ? WPCPM_Track_Invites::not_saved() : WPCPM_Track_Invites::save( $post_id, $link, $drawn, (array) WPCPM_Track_Store::get( $post_id ) );
		}

		if ( is_wp_error( $saved ) ) {
			$outcome = array(
				'status'  => 'error',
				'message' => $saved->get_error_message(),
			);

			// The box is named for the dashboard's fold to open, never what was typed in it: the link is private, refused
			// or not.
			if ( $front ) {
				$outcome['box'] = WPCPM_Track_Invites::FIELD;
			}

			$this->redirect_back( $outcome, array( 'wpcpm_track' => $post_id ) );
		}

		if ( '' === $link ) {
			$message = __( 'The course invitation link is removed. New students on this track get no join link in their welcome.', 'wpcredits-program-manager' );
		} else {
			// The welcome is promised only where it prints the link: an email sent as edited without the placeholder
			// is named, as the track's page names it.
			$definition = WPCPM_Track_Store::get( $post_id );
			$notes      = WPCPM_Track_Invites::not_printed_notes( (string) ( $definition['key'] ?? '' ), (string) $link );
			$message    = array() === $notes
				? __( 'The course invitation link is saved. New students on this track get it in their welcome email.', 'wpcredits-program-manager' )
				: __( 'The course invitation link is saved.', 'wpcredits-program-manager' ) . ' ' . implode( ' ', $notes );
		}

		$this->redirect_back(
			array(
				'status'  => 'success',
				'message' => $message,
			),
			array( 'wpcpm_track' => $post_id )
		);
	}
	/**
	 * Save who can choose the track on the registration form (`WPCPM_Track_Choice`): students at every school, or only
	 * those at schools that have it ticked.
	 *
	 * Its own form and its own option, as the course invitation link has: it changes no question and no column, so it
	 * counts at once and nothing has to be published. It is not private, so History names who changed it, written in the
	 * track's turn like every other line of its log.
	 */
	public function handle_choice() {
		$this->verify( self::ACTION_CHOICE );

		$post_id = WPCPM_Request::posted_id( 'track' );
		$page    = array( 'wpcpm_track' => $post_id );

		if ( ! is_array( WPCPM_Track_Store::get( $post_id ) ) ) {
			$this->redirect_back(
				array(
					'status'  => 'error',
					'message' => __( 'That track does not exist.', 'wpcredits-program-manager' ),
				)
			);
		}

		if ( ! WPCPM_Track_Turn::take( $post_id ) ) {
			$this->redirect_back(
				array(
					'status'  => 'error',
					'message' => WPCPM_Track_Turn::busy(),
				),
				$page
			);
		}

		$choice = WPCPM_Request::posted_key( WPCPM_Track_Choice::FIELD );
		$saved  = WPCPM_Track_Choice::save( $post_id, $choice, WPCPM_Request::posted_key( WPCPM_Track_Choice::FIELD_DRAWN ) );

		if ( is_wp_error( $saved ) ) {
			$this->redirect_back(
				array(
					'status'  => 'error',
					'message' => $saved->get_error_message(),
				),
				$page
			);
		}

		if ( ! $saved ) {
			$message = __( 'Nothing was changed: this is saved already.', 'wpcredits-program-manager' );
		} elseif ( WPCPM_Track_Choice::TICKED === $choice ) {
			$message = __( 'Saved. Students can choose this track only at schools that have it ticked under Tracks offered.', 'wpcredits-program-manager' );
		} else {
			$message = __( 'Saved. Students at every school can choose this track, except where the school has a list of its own and this track is not on it.', 'wpcredits-program-manager' );
		}

		if ( $saved ) {
			WPCPM_Track_Store::log( $post_id, 'choice_' . $choice );
		}

		$this->redirect_back(
			array(
				'status'  => 'success',
				'message' => $message,
			),
			$page
		);
	}


	/**
	 * The posted properties, on top of the definition the track holds.
	 *
	 * The questions travel untouched, because this form does not show them: an editor that rebuilt
	 * the definition from its fields alone would drop every question the moment somebody renamed a
	 * track. The partners are the picker's boxes, kept to the ones it offered, and their narrative
	 * is the box under them.
	 *
	 * @param array $stored The definition as it is stored.
	 * @return array
	 */
	private static function posted_definition( array $stored ) {
		$definition           = $stored;
		$definition['label']  = WPCPM_Request::posted_text( 'wpcpm_label' );
		$definition['status'] = WPCPM_Request::posted_text( 'wpcpm_status' );
		$definition['key']    = WPCPM_Request::posted_text( 'wpcpm_key' );
		$course               = WPCPM_Request::posted_verbatim( 'wpcpm_course_url' );
		$hours                = WPCPM_Request::posted_text( 'wpcpm_hours_target' );
		$hue                  = WPCPM_Request::posted_text( 'wpcpm_hue' );

		// An empty course url is "no course," the same as no hours target below: writing '' here
		// would give a track that never had one a key it did not have (the final review). The
		// course's ID goes with it, whatever ID the stored definition carried, since the ID is not
		// typed since T3c: `resolve_course()` sets it from the link on save (decision 31). The link
		// is read as typed, as a new track's is (`handle_new()`).
		if ( '' === $course ) {
			unset( $definition['course_url'], $definition['learn_course_id'] );
		} else {
			$definition['course_url'] = esc_url_raw( $course );
		}

		// A track may have no hours target at all, which is the Developer Track's answer, so an
		// empty field means no target rather than zero. The dashboard draws a stored 0 as an empty
		// box: one left as it was drawn is no wish to take the 0 away.
		if ( '' === $hours ) {
			if ( array() !== WPCPM_Track_Drawn::changed( array( 'hours_target' ) ) ) {
				unset( $definition['hours_target'] );
			}
		} else {
			// What is no whole number is the definition's to refuse, not to be made into one here.
			$definition['hours_target'] = 1 === preg_match( '/\A-?\d{1,9}\z/', $hours ) ? (int) $hours : $hours;
		}

		if ( WPCPM_Track_Palette::is_hue( $hue ) ) {
			$definition['hue'] = $hue;
		}

		// The partners: the ones the track already names that were left ticked, whether or not they
		// still qualify, so a lapsed partner is unticked on purpose and never dropped by a save that
		// did not mean it; then the ones newly ticked that qualify today. The kept ones keep the
		// track's order, since the picker lists its boxes by name and a save that left the partners
		// alone must not reorder them into a change History and the publish screen would name (the
		// Sponsors screen's lists keep a stored order for the same reason, in
		// `WPCPM_Sponsors::clean_list()`). A form that drew no picker leaves them as they are.
		if ( self::partners_drawn() ) {
			$ticked   = WPCPM_Request::posted_list( WPCPM_Track_Partners::FIELD, WPCPM_Track_Definition::SPONSOR_KEY );
			$kept     = array_intersect( self::sponsors_of( $stored ), $ticked );
			$added    = array_intersect( $ticked, array_keys( WPCPM_Track_Partners::eligible() ) );
			$sponsors = array_values( array_unique( array_merge( $kept, $added ) ) );

			if ( empty( $sponsors ) ) {
				unset( $definition['sponsors'] );
			} else {
				$definition['sponsors'] = $sponsors;
			}
		}

		// The partners' narrative: the box's words, and none once the box is emptied, as an emptied
		// course link is no course. A form that drew no box leaves the text as it is, as the sponsor
		// report's editor leaves the words of a box it never drew.
		$narrative = WPCPM_Request::posted_lines( 'wpcpm_partners_narrative', null );

		if ( '' === $narrative ) {
			unset( $definition['partners_narrative'] );
		} elseif ( null !== $narrative ) {
			$definition['partners_narrative'] = $narrative;
		}

		// A box that came back as it was drawn keeps the stored letters.
		foreach ( array( 'label', 'status', 'key', 'partners_narrative' ) as $property ) {
			if ( isset( $stored[ $property ] ) && WPCPM_Track_Drawn::untouched( $property, $stored[ $property ] ) ) {
				$definition[ $property ] = $stored[ $property ];
			}
		}

		return $definition;
	}

	/**
	 * Whether the posted form drew the partner picker. The picker posts its hidden empty value
	 * whatever is ticked, as the Sponsors screen's lists do (`WPCPM_Sponsors::posted_fields()`), so
	 * a picker with nothing ticked is told from a form that drew none.
	 *
	 * @return bool
	 */
	private static function partners_drawn() {
		return in_array( '', WPCPM_Request::posted_list( WPCPM_Track_Partners::FIELD, '/\A\z/' ), true );
	}

	/**
	 * The sponsor keys a definition names as its partners, in its order.
	 *
	 * @param array $definition A track's definition.
	 * @return string[]
	 */
	private static function sponsors_of( array $definition ) {
		return isset( $definition['sponsors'] ) && is_array( $definition['sponsors'] ) ? array_values( array_map( 'strval', $definition['sponsors'] ) ) : array();
	}

	/**
	 * The partners a definition names, in its order, as the list shows them: each one's name, and the
	 * note the picker gives one that no longer qualifies or that the sponsors store does not know.
	 *
	 * @param array $definition A track's definition.
	 * @return array[] Each `label` and `note`; none for a track that names no partner.
	 */
	private static function partners_of( array $definition ) {
		$stored = self::sponsors_of( $definition );

		if ( array() === $stored ) {
			return array();
		}

		$choices  = WPCPM_Track_Partners::choices( $stored );
		$partners = array();

		foreach ( $stored as $record ) {
			if ( isset( $choices[ $record ] ) ) {
				$partners[] = $choices[ $record ];
			}
		}

		return $partners;
	}

	/**
	 * The properties form's boxes as the person left them, the emptied ones included, for a refused
	 * Save to draw again.
	 *
	 * Not the definition built from them: that has no course link and no hours target once their
	 * boxes are emptied, so the form drew both from the stored track again, and the Save that
	 * followed the refusal put them back (the deep check of 1.109.1, BUILDER-6).
	 *
	 * @return array Property => what its box held; `sponsors`, when the form drew the partner
	 *               picker, the keys ticked in it, none included; `partners_narrative`, when the
	 *               form drew its box, the words in it, line breaks and all.
	 */
	private static function posted_properties() {
		$typed = array();

		// The words and the course link as typed, with the `%XX` the one-line cleaner would take out: the
		// box is drawn with them again, and the Save that follows would send the link without them.
		foreach ( array( 'label', 'status', 'key', 'course_url' ) as $property ) {
			$typed[ $property ] = trim( WPCPM_Request::posted_raw( 'wpcpm_' . $property ) );
		}

		foreach ( array( 'hours_target', 'hue' ) as $property ) {
			$typed[ $property ] = WPCPM_Request::posted_text( 'wpcpm_' . $property );
		}

		// The boxes as they were left, so a refusal does not tick again the ones somebody cleared.
		if ( self::partners_drawn() ) {
			$typed['sponsors'] = WPCPM_Request::posted_list( WPCPM_Track_Partners::FIELD, WPCPM_Track_Definition::SPONSOR_KEY );
		}

		$narrative = WPCPM_Request::posted_raw( 'wpcpm_partners_narrative', null );

		if ( null !== $narrative ) {
			$typed['partners_narrative'] = $narrative;
		}

		return $typed;
	}

	/**
	 * Back to the form with the refusal and what the person typed, so nothing has to be retyped.
	 *
	 * @param int    $post_id  The track.
	 * @param array  $problems Field => the sentence saying why it was refused, every one of
	 *                         `WPCPM_Track_Store::check()`'s (`problems_of()`); empty for a refusal
	 *                         of the whole form, which says its `$message` instead.
	 * @param array  $typed    The boxes as the person left them (`posted_properties()`).
	 * @param string $message  The refusal in one sentence; the first problem's when empty.
	 * @param string $outcome  The refusal's name when it has one, such as `track-stale`.
	 */
	private function refuse( $post_id, array $problems, array $typed, $message = '', $outcome = '' ) {
		$flash = array(
			'status'   => 'error',
			'message'  => '' !== $message ? $message : (string) reset( $problems ),
			'problems' => $problems,
			'values'   => $typed,
		);

		if ( '' !== $outcome ) {
			$flash['outcome'] = $outcome;
		}

		$this->redirect_back(
			$flash,
			array(
				'wpcpm_track'      => (int) $post_id,
				'wpcpm_track_page' => 'details',
			)
		);
	}

	/**
	 * Back to the form of a track somebody else saved after this one was drawn.
	 *
	 * The form then shows what is stored now, with this person's own changes over it, so the next Save keeps both. A form
	 * without marks, the old screen's, cannot tell the two apart and comes back as it was typed.
	 *
	 * @param int    $post_id The track.
	 * @param string $why     Why it is refused, when it is not that somebody saved it.
	 */
	private function refuse_stale( $post_id, $why = '' ) {
		// The form is read below, its course from Learn too: nobody waits for that.
		WPCPM_Track_Turn::end();

		$typed   = self::posted_properties();
		$mine    = WPCPM_Track_Drawn::changed( array_keys( $typed ), $typed );
		$message = '' === $why ? self::stale_sentence( $post_id, null !== $mine ) : $why;

		if ( null !== $mine ) {
			$message .= WPCPM_Track_Editor::both_sentence( WPCPM_Track_Drawn::changed_by_both( $mine, $typed, self::form( $post_id ) ), WPCPM_Track_Builder_Screen::track_labels() );
			$typed    = array_intersect_key( $typed, array_flip( $mine ) );
		}

		$this->refuse( $post_id, array(), $typed, $message, 'track-stale' );
	}

	/**
	 * Every rule a definition fails, as the problems of the form's fields.
	 *
	 * A rule of the track itself (its `where` is empty) belongs to the box it is about, named by the
	 * start of its code: two rules about one box share its sentence. A rule of a question, or one
	 * about the track as a whole, belongs to no box this form draws, so it is listed on its own.
	 *
	 * @param array[] $errors What `WPCPM_Track_Store::check()` answered.
	 * @return array<string, string> Field (`label`, `status`, `key`, `course_url`, `hours_target`,
	 *                               `hue`, `sponsors`, `partners_narrative`, or `other-N`) => sentence.
	 */
	public static function problems_of( array $errors ) {
		$boxes    = array(
			'label'     => 'label',
			'status'    => 'status',
			'key'       => 'key',
			'course'    => 'course_url',
			'hours'     => 'hours_target',
			'hue'       => 'hue',
			'sponsors'  => 'sponsors',
			'narrative' => 'partners_narrative',
		);
		$problems = array();

		foreach ( $errors as $error ) {
			$message = isset( $error['message'] ) ? (string) $error['message'] : '';

			if ( '' === $message ) {
				continue;
			}

			$code  = isset( $error['code'] ) ? (string) $error['code'] : '';
			$where = isset( $error['where'] ) ? (string) $error['where'] : '';
			$field = '';

			foreach ( '' === $where ? $boxes : array() as $prefix => $box ) {
				if ( $code === $prefix || 0 === strpos( $code, $prefix . '_' ) ) {
					$field = $box;
					break;
				}
			}

			if ( '' === $field ) {
				$field = 'other-' . count( $problems );
			}

			$problems[ $field ] = isset( $problems[ $field ] ) ? $problems[ $field ] . ' ' . $message : $message;
		}

		return $problems;
	}

	/**
	 * Whether a press came from a page opened before the Track Builder was on the dashboard. Every form there that could
	 * write over somebody's work, or do what its reader has not read, says what it was drawn from; the old screen's did not
	 * all say it, and is not asked while it is the tool's.
	 *
	 * @param string $field The field that says it.
	 * @return bool
	 */
	public static function from_before( $field ) {
		return WPCPM_Tracks_View::moved() && null === WPCPM_Request::posted_text( $field, null );
	}

	/**
	 * What a Save from such a page says.
	 *
	 * @return string
	 */
	public static function updated_sentence() {
		return __( 'Nothing was saved: the site was updated while the page was open. What you typed is in the form: check it and save again.', 'wpcredits-program-manager' );
	}

	/**
	 * The sentence a Save refused as stale says: who saved the track and when, in the site's date
	 * and time formats. "An Administrator" stands for a saver the stamp does not name.
	 *
	 * @param int  $post_id The track.
	 * @param bool $merged  Whether the form comes back with both people's changes (`refuse_stale()`).
	 * @return string
	 */
	private static function stale_sentence( $post_id, $merged ) {
		$by   = WPCPM_Track_Store::saved_by( $post_id );
		$user = $by > 0 ? get_userdata( $by ) : false;
		$at   = WPCPM_Track_Store::saved_at( $post_id );

		return sprintf(
			$merged
				/* translators: 1: the display name of the Administrator who saved the track, 2: the date and time of that save. */
				? __( 'Nothing was saved: %1$s saved this track at %2$s, after you opened it. The form now holds their changes and yours: check it and save again.', 'wpcredits-program-manager' )
				/* translators: 1: the display name of the Administrator who saved the track, 2: the date and time of that save. */
				: __( 'Nothing was saved: %1$s saved this track at %2$s, after you opened it. Your changes are still in the form: check them against the track\'s History and save again.', 'wpcredits-program-manager' ),
			$user ? $user->display_name : __( 'An Administrator', 'wpcredits-program-manager' ),
			wp_date( get_option( 'date_format', 'F j, Y' ) . ' ' . get_option( 'time_format', 'g:i a' ), $at )
		);
	}

	/**
	 * Flash what the store answered and go back to the list.
	 *
	 * @param int|WP_Error $result  What the store answered.
	 * @param string       $message What to say when it worked.
	 * @param array        $args    Query arguments naming the screen to come back to; none for the list.
	 */
	private function report( $result, $message, array $args = array() ) {
		if ( is_wp_error( $result ) ) {
			$this->redirect_back(
				array(
					'status'  => 'error',
					'message' => $result->get_error_message(),
				),
				$args
			);
		}

		$this->redirect_back(
			array(
				'status'  => 'success',
				'message' => $message,
			),
			$args
		);
	}

	/**
	 * When a track was last published, and by whom.
	 *
	 * @param array[] $entries The track's log, oldest first.
	 * @return array `at` and `by`, both 0 when it has never been published.
	 */
	private static function last_publish( array $entries ) {
		$last = array(
			'at' => 0,
			'by' => 0,
		);

		foreach ( $entries as $entry ) {
			if ( isset( $entry['did'] ) && 'publish' === $entry['did'] ) {
				$last = array(
					'at' => isset( $entry['at'] ) ? (int) $entry['at'] : 0,
					'by' => isset( $entry['by'] ) ? (int) $entry['by'] : 0,
				);
			}
		}

		return $last;
	}

	/**
	 * Publish a track from the screen.
	 *
	 * A publish that creates columns in Airtable waits for the track's name, typed exactly as it is
	 * written, since the site can never remove a column it made (the design's section 6; the
	 * product owner, 23 September 2026; the deep check of 1.109.1, PUBLISH-LEARN-3). Asked of the
	 * preflight rather than of the page, so a column that went missing after the page was drawn is
	 * not created on one press either. With nothing to create, or nothing the site could create, it
	 * stays one press and `run()` answers for itself.
	 *
	 * The name consents to the columns the page listed, which travel with it: a press whose list is
	 * not what the preflight would create now, in any order, is sent back to the publish screen to
	 * read the list again, so a consent given for one list never makes another (the fix round of
	 * PUBLISH-LEARN-3). The list is compared and nothing else.
	 *
	 * One preflight a press, read here and handed to `run()`: the name is compared with the name of
	 * the draft it judged, which is the draft that goes live, and the columns created are the ones
	 * compared with the list. A preflight that refuses ends the press here, with its first refusal,
	 * and `run()` is not asked: handed nothing, it read the base again, and a second reading that
	 * answered where this one had failed created columns without the box, which this press had
	 * skipped (the final fix wave of PUBLISH-LEARN-3).
	 */
	public function handle_publish() {
		$this->verify( self::ACTION_PUBLISH );

		$track = WPCPM_Request::posted_id( 'track' );

		if ( self::from_before( self::FIELD_REVISION ) || self::from_before( self::FIELD_LIVE ) ) {
			$this->redirect_back(
				array(
					'status'  => 'error',
					'message' => __( 'Nothing was published: the site was updated while the page was open. Read what would change, then publish.', 'wpcredits-program-manager' ),
				),
				array( 'wpcpm_publish' => $track )
			);
		}

		$drawn_at = WPCPM_Request::posted_text( self::FIELD_REVISION, null );
		$drawn_at = null === $drawn_at ? WPCPM_Track_Store::revision( $track ) : $drawn_at;
		$flight   = WPCPM_Track_Publish::preflight( $track );

		$this->read_before_publishing( $track, $drawn_at );

		if ( empty( $flight['ready'] ) ) {
			$this->redirect_back(
				array(
					'status'  => 'error',
					'message' => isset( $flight['refusals'][0]['message'] ) ? (string) $flight['refusals'][0]['message'] : '',
				),
				array( 'wpcpm_publish' => $track )
			);
		}

		$this->sure_to_publish( $track );

		$create = isset( $flight['columns']['create'] ) ? (array) $flight['columns']['create'] : array();

		if ( array() !== $create && WPCPM_Settings::has_schema_token() ) {
			// The judged draft's name, not a second read: a name saved in another tab between the
			// two would consent to a draft it never named.
			$name    = isset( $flight['definition']['label'] ) ? (string) $flight['definition']['label'] : '';
			$listed  = WPCPM_Request::posted_list( self::FIELD_CONFIRM_COLUMNS, self::CONFIRM_COLUMN_PATTERN );
			$pending = array_map( 'strval', $create );

			sort( $listed, SORT_STRING );
			sort( $pending, SORT_STRING );

			// The name first, since it is what the person did, then whether it was given for these
			// columns. An empty name never confirms: it would match a box left empty.
			if ( '' === $name || WPCPM_Request::posted_text( self::FIELD_CONFIRM ) !== $name ) {
				$this->redirect_back(
					array(
						'status'  => 'error',
						'message' => sprintf(
							/* translators: %s: the track's name. */
							__( 'Nothing was published. Publishing creates columns in Airtable that the site can never remove, so it waits for the name of the track, typed exactly as it is written: %s.', 'wpcredits-program-manager' ),
							$name
						),
					),
					array( 'wpcpm_publish' => $track )
				);
			}

			if ( $listed !== $pending ) {
				$this->redirect_back(
					array(
						'status'  => 'error',
						'message' => __( 'Nothing was published: the columns publishing would create are not the ones this page listed. Read the list again, then type the name of the track to publish it.', 'wpcredits-program-manager' ),
					),
					array( 'wpcpm_publish' => $track )
				);
			}
		}

		// The preflight has asked Learn, and Airtable while it keeps the record. The draft it judged goes live only if
		// nobody saved another meanwhile.
		$this->take_turn( $track );
		$this->read_before_publishing( $track, $drawn_at );

		$done = WPCPM_Track_Publish::run( $track, get_current_user_id(), $flight );

		if ( is_wp_error( $done ) ) {
			$this->redirect_back(
				array(
					'status'  => 'error',
					'message' => $done->get_error_message(),
				),
				array( 'wpcpm_publish' => $track )
			);
		}

		// Once the site keeps the record nothing is made in Airtable, so the flash says the track is live and no more.
		if ( self::site_mode() ) {
			$this->redirect_back(
				array(
					'status'  => 'success',
					'message' => __( 'The track is live.', 'wpcredits-program-manager' ),
				),
				array( 'wpcpm_publish' => $track )
			);
		}

		$made = count( $done['created'] );

		$this->redirect_back(
			array(
				'status'  => 'success',
				'message' => 0 === $made
					? __( 'The track is live. Nothing had to be created in Airtable: every column was already there.', 'wpcredits-program-manager' )
					: sprintf(
						/* translators: %d: how many columns were created. */
						_n( 'The track is live, and %d column was created in Airtable.', 'The track is live, and %d columns were created in Airtable.', $made, 'wpcredits-program-manager' ),
						$made
					),
			),
			array( 'wpcpm_publish' => $track )
		);
	}

	/**
	 * Refuse to publish a copy other than the one its reader has read: the one its page was drawn from (`FIELD_REVISION`),
	 * while what is live is what that page showed (`FIELD_LIVE`). The old screen says neither, and publishes the draft as it
	 * stood when the press began.
	 *
	 * @param int    $track    The track.
	 * @param string $drawn_at That copy's revision.
	 */
	private function read_before_publishing( $track, $drawn_at ) {
		$was_live = WPCPM_Request::posted_text( self::FIELD_LIVE, null );
		$outcome  = array( 'status' => 'error' );

		if ( WPCPM_Track_Store::revision( $track ) !== $drawn_at ) {
			$outcome['message'] = __( 'Nothing was published: this track was saved after you opened this page. Read what would change, then publish.', 'wpcredits-program-manager' );
		} elseif ( null === $was_live || WPCPM_Track_Store::live_mark( $track ) === $was_live ) {
			return;
		} elseif ( 'draft' === WPCPM_Track_Store::state( $track ) ) {
			$outcome['message'] = __( 'Nothing was published: this track was taken off the live site after you opened this page. Read what publishing it does now, then publish.', 'wpcredits-program-manager' );
		} elseif ( 'published' !== WPCPM_Track_Store::state( $track ) || WPCPM_Track_Store::left_out( $track ) ) {
			$outcome['message'] = __( 'Nothing was published: this track was published after you opened this page. Read what is live now, then publish.', 'wpcredits-program-manager' );
		} else {
			// Somebody published the very draft this press is for, or the button was pressed twice.
			$outcome = array(
				'status'  => 'success',
				'message' => __( 'The track is live.', 'wpcredits-program-manager' ),
			);
		}

		$this->redirect_back( $outcome, array( 'wpcpm_publish' => $track ) );
	}

	/**
	 * Take a track's turn for a press on its page Publish, or go back there and say that somebody else has it.
	 *
	 * @param int $track The track.
	 */
	private function take_turn( $track ) {
		if ( WPCPM_Track_Turn::take( $track ) ) {
			return;
		}

		$this->redirect_back(
			array(
				'status'  => 'error',
				'message' => WPCPM_Track_Turn::busy(),
			),
			array( 'wpcpm_publish' => $track )
		);
	}

	/**
	 * On the dashboard, before a track is published: nothing is written when nothing changed and the track is live, and a
	 * press students see at once is asked once more.
	 *
	 * @param int $track The track.
	 */
	private function sure_to_publish( $track ) {
		if ( ! WPCPM_Tracks_View::moved() ) {
			return;
		}

		$state = WPCPM_Track_Store::state( $track );
		$back  = array( 'wpcpm_publish' => $track );

		if ( 'published' === $state && ! WPCPM_Track_Store::left_out( $track ) ) {
			$this->redirect_back(
				array(
					'status'  => 'success',
					'message' => __( 'The track is live.', 'wpcredits-program-manager' ),
				),
				$back
			);
		}

		if ( WPCPM_Track_Publish_View::students( $track ) > 0 ) {
			WPCPM_Tracks_View::ask_first( WPCPM_Track_Publish_View::question( $track ), WPCPM_Track_Publish_View::press_label( $state ), self::ACTION_PUBLISH, $back );
		}
	}

	/**
	 * Take a track off the live site.
	 *
	 * `take_down()` decides, and says why when it refuses: one of the four original tracks is never
	 * taken off (the design's decision 38), and any other track is kept while students need it. The
	 * screen offers no Unpublish on one of the four; a press from a page drawn before, or a crafted
	 * one, is answered by that refusal, which is true.
	 */
	public function handle_unpublish() {
		$this->verify( self::ACTION_UNPUBLISH );

		$track = WPCPM_Request::posted_id( 'track' );

		// Asked only where the press would do it: one that would be refused is answered with the reason.
		if ( WPCPM_Tracks_View::moved() && WPCPM_Track_Publish_View::can_take_off( $track ) ) {
			$this->read_before_taking_off( $track );
			WPCPM_Tracks_View::ask_first( WPCPM_Track_Publish_View::take_off_question( $track ), __( 'Take it off the live site', 'wpcredits-program-manager' ), self::ACTION_UNPUBLISH, array( 'wpcpm_publish' => $track ) );
		}

		$this->take_turn( $track );
		$this->read_before_taking_off( $track );

		// Back to the track's own publish screen, where the press came from, rather than the list:
		// the screen shows the state the press changed.
		$this->report(
			WPCPM_Track_Publish::take_down( $track, get_current_user_id() ),
			self::site_mode()
				? __( 'The track is a draft again, and its status is still in "Currently mentoring".', 'wpcredits-program-manager' )
				: __( 'The track is a draft again. Nothing was changed in Airtable, and its status is still in "Currently mentoring".', 'wpcredits-program-manager' ),
			array( 'wpcpm_publish' => $track )
		);
	}

	/**
	 * Refuse to take off a copy other than the one its page showed (`FIELD_LIVE`): somebody published the track again since.
	 * A track that cannot be taken off, or is off already, is `take_down()`'s to answer, and the old screen does not say what
	 * it showed.
	 *
	 * @param int $track The track.
	 */
	private function read_before_taking_off( $track ) {
		$was_live = WPCPM_Request::posted_text( self::FIELD_LIVE, null );
		$message  = __( 'Nothing was changed: this track was published after you opened this page. Read what is live now, then take it off.', 'wpcredits-program-manager' );

		if ( ! WPCPM_Tracks_View::moved() || ! WPCPM_Track_Publish_View::can_take_off( $track ) ) {
			return;
		}

		if ( null === $was_live ) {
			$message = __( 'Nothing was changed: the site was updated while the page was open. Read what is live, then take it off.', 'wpcredits-program-manager' );
		} elseif ( WPCPM_Track_Store::live_mark( $track ) === $was_live ) {
			return;
		}

		$this->redirect_back(
			array(
				'status'  => 'error',
				'message' => $message,
			),
			array( 'wpcpm_publish' => $track )
		);
	}

	/**
	 * Whether the site keeps the students' and mentors' record (release 2). False when the reader is not loaded.
	 *
	 * @return bool
	 */
	private static function site_mode() {
		return class_exists( 'WPCPM_People' ) && WPCPM_People::on_site();
	}

	/**
	 * Check a live track against the base.
	 */
	public function handle_verify() {
		$this->verify( self::ACTION_VERIFY );

		$track = WPCPM_Request::posted_id( 'track' );
		$seen  = WPCPM_Track_Publish::verify( $track );

		if ( is_wp_error( $seen ) ) {
			$this->redirect_back(
				array(
					'status'  => 'error',
					'message' => $seen->get_error_message(),
				),
				array( 'wpcpm_publish' => $track )
			);
		}

		$this->redirect_back( self::verified( $seen ), array( 'wpcpm_publish' => $track ) );
	}

	/**
	 * What a verify found, as a notice.
	 *
	 * @param array $seen What `WPCPM_Track_Publish::verify()` answered.
	 * @return array
	 */
	private static function verified( array $seen ) {
		$trouble = array_merge( $seen['columns']['missing'], $seen['columns']['wrong'] );

		if ( array() !== $trouble ) {
			return array(
				'status'  => 'error',
				'message' => sprintf(
					/* translators: %s: a list of column names. */
					__( 'These columns are missing from the base, or are no longer the type this track needs: %s. A column renamed in Airtable takes its answers with it, so students would be writing into nothing.', 'wpcredits-program-manager' ),
					implode( ', ', $trouble )
				),
			);
		}

		if ( 'ok' !== $seen['choices']['reports'] || 'ok' !== $seen['choices']['students'] ) {
			return array(
				'status'  => 'error',
				'message' => __( 'The track\'s status is not a choice on both tables, so students on it are not synced. "Add the two Status choices" is the checklist item to do.', 'wpcredits-program-manager' ),
			);
		}

		return array(
			'status'  => 'success',
			'message' => __( 'Every column this track writes to is still in the base, with the type it needs, and its status is a choice on both tables.', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * Tick one checklist item.
	 */
	public function handle_tick() {
		$this->verify( self::ACTION_TICK );
		$this->refuse_ticks_on_site();

		$this->ticked( true );
	}

	/**
	 * Take one tick back.
	 */
	public function handle_untick() {
		$this->verify( self::ACTION_UNTICK );
		$this->refuse_ticks_on_site();

		$this->ticked( false );
	}

	/**
	 * Once the site keeps the record the checklist is not drawn, so a tick or its Undo can only come from a page
	 * drawn before the switch: it is refused before anything is written, as the check against Airtable is. A tick
	 * taken then could be neither seen nor taken back, and an Undo would delete a flag the way back reads.
	 *
	 * @return void
	 */
	private function refuse_ticks_on_site() {
		if ( ! self::site_mode() ) {
			return;
		}

		$this->redirect_back(
			array(
				'status'  => 'error',
				'message' => __( 'The site keeps the students\' and mentors\' record now, so this list is no longer used. Nothing was changed.', 'wpcredits-program-manager' ),
			),
			array( 'wpcpm_publish' => WPCPM_Request::posted_id( 'track' ) )
		);
	}

	/**
	 * Record a tick either way, and say so.
	 *
	 * @param bool $on Whether it is now ticked.
	 * @return void
	 */
	private function ticked( $on ) {
		$track = WPCPM_Request::posted_id( 'track' );
		$item  = WPCPM_Request::posted_text( 'item' );
		$done  = $on
			? WPCPM_Track_Publish::tick( $track, $item, get_current_user_id() )
			: WPCPM_Track_Publish::untick( $track, $item, get_current_user_id() );

		if ( is_wp_error( $done ) ) {
			$this->redirect_back(
				array(
					'status'  => 'error',
					'message' => $done->get_error_message(),
				),
				array( 'wpcpm_publish' => $track )
			);
		}

		$this->redirect_back(
			array(
				'status'  => 'success',
				'message' => $on
					? __( 'Ticked, and recorded against your name.', 'wpcredits-program-manager' )
					: __( 'The tick is taken back.', 'wpcredits-program-manager' ),
			),
			array( 'wpcpm_publish' => $track )
		);
	}

	/**
	 * The capability, then the nonce, before a handler does anything.
	 *
	 * @param string $action The action being verified.
	 */
	private function verify( $action ) {
		$this->require_manager();

		check_admin_referer( $action );
	}

	/**
	 * Refuse anybody who does not manage the program.
	 */
	private function require_manager() {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}
	}

	/**
	 * Back to the screen, with what happened flashed for the person who pressed.
	 *
	 * @param array $outcome `status`, `message`, and `values` when a form has to come back.
	 * @param array $args    Query arguments naming the screen to come back to; none for the list.
	 * @return never
	 */
	private function redirect_back( array $outcome, array $args = array() ) {
		WPCPM_Track_Turn::end();

		$url = WPCPM_Tracks_View::url( $args );

		WPCPM_Tracks_View::leave( $outcome, $args );
		wp_safe_redirect( class_exists( 'WPCPM_Return' ) ? WPCPM_Return::url( $url ) : $url );
		exit;
	}
}
