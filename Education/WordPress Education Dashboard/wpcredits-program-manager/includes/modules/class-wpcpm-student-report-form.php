<?php
/**
 * The report form a student fills in on their own Student Report Card.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Students Reports record, as a form the student owns.
 *
 * **The fields differ by track, and the lists are the program's, not a guess.** A student on
 * *In Sensei* files twenty-two things; one on *In Sensei 50h* files ten. The two sets come from two
 * grid views in the base built for exactly this, and they are declared here in code rather than read
 * from those views because **Airtable exposes no way to read a view's visible fields** - the
 * metadata API returns a view's id, name and type, and asking for records with `view=` returned the
 * same forty-two fields for both. So the lists have to be maintained by hand, and `bin/test-report-form.php`
 * pins them so a silent drift shows up as a failure rather than as a missing field on somebody's card.
 *
 * The Designer Track's set has no view behind it at all: it is the Learn course, module by module
 * and lesson by lesson, as the design spec of 7 September 2026 section 4 writes it out. It brings
 * the form's two newest controls with it, a single select and a screenshot.
 *
 * **While Airtable keeps the record a screenshot is a public file, and that is the decision, not an
 * oversight.** The picture is
 * stored in the Media Library authored by the student, and Airtable is sent its URL rather than its
 * bytes: an attachment column is written with an address the base fetches for itself, which is how
 * `WPCPM_Sponsor_Logo` wrote a logo until 1.111.0, and the only way such a column can be written.
 * The copies Airtable hands back are signed and expire within hours, so the card shows this site's
 * own file and never the base's; when the base holds a file the site has no copy of, the control
 * says how many and offers to replace them (design spec section 5, and assumption 6.3).
 *
 * **The file is public; the Media Library record is not.** Assumption 6.3 makes the picture's
 * address public because Airtable fetches it, and says nothing about the row behind it. An
 * `inherit` attachment with no parent reads as published, so the unauthenticated `wp/v2/media`
 * listing would name every screenshot together with its author, which is a student. The
 * attachment is stored `private` instead: the listing drops it, the attachment page is a 404 for
 * a stranger and oEmbed answers nothing, while the file's own address goes on being served.
 *
 * **Grades and hours are the student's to type.** That looked wrong and was queried: they are graded
 * elsewhere and copy the score across, so this form is a transcription rather than an assessment.
 * Nothing here is computed from anything, and nothing here decides whether they pass.
 *
 * **The current values are read live from Airtable, not from the synced row.** The sync carries a
 * dozen fields for the cards; these twenty-two are not among them, and adding them would mean a page
 * that shows "Not set" for everything until the next sync runs - the trap that hid *Field of study*
 * on every student card for two days. A short transient keeps the page quick, and saving clears it,
 * so a student always sees what they just typed.
 *
 * **Once the site keeps the record** (`WPCPM_People::on_site()`), the form reads and saves the enrollment the card
 * draws (`enrollment_key()`): its answers and hours are read from the record with no cache, and a save is one patch
 * of the enrollment with its history row, asking Airtable nothing. The screenshots are that enrollment's own `files`, added
 * and removed there and never in the account's map, which stays for the way back. A new one goes to the private store,
 * encrypted, and is drawn through a handler that checks who asks (`WPCPM_Report_Pictures`); a picture is deleted only when the
 * card stored it and nothing else names it, and while the record is frozen the card offers no file control. A certificate code's question shows the code kept for the enrollment, read at the moment it is drawn, to its
 * own student or an Administrator once its day is recorded, and stored nowhere by this form. With the setting off,
 * everything here is as it was.
 */
class WPCPM_Student_Report_Form {

	/** The handle of the sheet that dresses this form, the feedback forms and the hours' box. */
	const STYLE = 'wpcpm-report-form';

	const ACTION_SAVE = 'wpcpm_student_report_save';

	/** Taking one screenshot back off the record. */
	const ACTION_REMOVE_IMAGE = 'wpcpm_student_report_image_remove';

	/**
	 * The site's copy of each screenshot: Airtable field name => attachment ID, per student.
	 *
	 * Hidden meta (the leading underscore), because it is the plugin's bookkeeping and not
	 * something a profile editor should offer to change. `uninstall.php` deletes it.
	 */
	const META_IMAGES = '_wpcpm_report_images';

	/** The one file input on the form; its keys are `key()` of each screenshot column. */
	const FILES_KEY = 'report_image';

	/** Ceiling key prefix. The rest is the student's user ID. */
	const CEILING_IMAGES = 'report-images:';

	/** How many screenshots one student may upload in a day. */
	const IMAGES_PER_DAY = 20;

	/**
	 * The screenshot size ceiling, in kilobytes.
	 *
	 * Its own rule rather than the `logo_max_kb` setting: a full-page site screenshot passes
	 * the sponsors' 1024 KB logo default more often than it fails it, and that setting is
	 * named, and sized, for a logo.
	 */
	const IMAGE_MAX_KB = 4096;

	/** How long a fetched record is reused, in seconds. */
	const CACHE_TTL = 300;

	/** Transient prefix for one student's record. */
	const CACHE_PREFIX = 'wpcpm_report_';

	/** Longest a free-text answer may be. */
	const MAX_TEXT = 5000;

	/** The alumni program's personal email, by the name every track gives it: the student may leave it empty. */
	const ALUMNI_EMAIL = 'Alumni program: personal email';

	/** The question for the link of a WordPress event the student went to, online or in person, on the tracks that ask it. */
	const EVENT_QUESTION = 'WP event participation URL';

	/**
	 * What a refused save keeps its answers under, followed by the student's record: one form per
	 * student, the hours box and the form alike, since both post to `handle_save()` (1.123.58).
	 */
	const KEPT_FORM = 'report-form:';

	/** Where a save was posted from: the hours box in *My course*, or the form (1.123.58, CARD-08). */
	const FROM_HOURS = 'hours';
	const FROM_FORM  = 'form';

	/** The total of hours a yes was given to, posted with the yes (`smaller_hours()`). */
	const HOURS_AGREED = 'wpcpm_hours_agreed';

	/** The saved total that yes was asked about: another tab may have saved a new one since. */
	const HOURS_ASKED = 'wpcpm_hours_asked';

	/** What the page the form was on showed for each question (`drawn()`), once the site keeps the record. */
	const DRAWN = 'wpcpm_drawn';

	/** The id of the hours box's own outcome when the count was refused (1.123.58). */
	const HOURS_MESSAGE_ID = 'wpcpm-hours-message';

	/**
	 * What the help of a certificate code's question says of the empty row (`WPCPM_Track_Certificate::place_question()`).
	 * A track keeps its own copy of its help, so it is taken out as the row is drawn once the code stands there.
	 */
	const CODE_BEFORE = 'The code appears here once you have done everything the certificate asks.';

	/** The address's argument naming an earlier enrollment to show, read by `shown_key()` alone. */
	private const ARG_ENROLLMENT = 'wpcpm_enrollment';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_' . self::ACTION_SAVE, array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_' . self::ACTION_REMOVE_IMAGE, array( __CLASS__, 'handle_image_remove' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_route' ) );
	}

	/**
	 * Load the form's own sheet. Every screen that draws the form, the feedback forms, the hours' box or a place a
	 * student's report is fetched into asks for it here, so no other page has it.
	 *
	 * It stands on the dashboards' shared sheet, whose tokens it uses, and is registered by the first screen that asks.
	 */
	public static function enqueue_style(): void {
		wp_enqueue_style( self::STYLE, WPCPM_PLUGIN_URL . 'assets/css/report-form.css', array( WPCPM_Mentors_Dashboard::STYLE ), WPCPM_VERSION );
	}

	/*
	 * The fields
	 * --------------------------------------------------------------------
	 */

	/**
	 * The fields one track's report form holds, in the order they are shown.
	 *
	 * Keys are the **Airtable field names**, because those are what a write has to name and having
	 * one identifier rather than two is one fewer thing to keep in step. `Company ` carries a
	 * trailing space in the base - the same trap as `Tutor ` on the Students table, and dropping it
	 * makes the write silently do nothing.
	 *
	 * `step` mirrors the column's own precision: the grades allow two decimals, hours and the three
	 * course marks are whole numbers.
	 *
	 * **Every form is a track's definition, compiled.** The filter is where the forms come from: this
	 * hands it an empty form, and `WPCPM_Tracks::filter_fields()` answers the compiled form of the live
	 * track holding the key, or the 150-hour track's for a key no live track holds, which is what such
	 * a key read while the hand-written 150-hour set was the fallback. While the 150-hour track is not
	 * live, a key no live track holds reads no form.
	 *
	 * **A student on no track reads the 150-hour track's form** (the product owner, 23 September
	 * 2026; TRACKS-5; the design's decision 34). Paused, Pending graduation and the finished states
	 * have no track, so `track()` gives them the empty string, which is asked as `150h`: they read
	 * whatever the 150-hour track runs, its published definition, edits included.
	 *
	 * @param string $track Track key from `WPCPM_Program::track()`. The empty string a student on no
	 *                      track has is read as `150h`, the form most of them filled in.
	 * @return array<string, array> Airtable field name => spec.
	 */
	public static function fields( $track ) {
		$track = '' === (string) $track ? '150h' : $track;

		/**
		 * Filter the report form's fields for one track.
		 *
		 * @param array  $fields Airtable field name => spec: empty, for the compiled tracks to fill.
		 * @param string $track  Track key: `150h`, `50h`, `dev`, `design`, or another track's;
		 *                       `150h` for a student on no track.
		 */
		return (array) apply_filters( 'wpcpm_report_form_fields', array(), $track );
	}

	/**
	 * The track whose form one student's report is drawn and saved with.
	 *
	 * The track their status names, or for a student waiting to graduate the track they took
	 * (`WPCPM_Program::course_status()`), so a pending student keeps their own course's questions and
	 * the answers saved under them, and a save writes the columns the form they were shown asks.
	 * Asked the same way by the form, the hours box, the save and the screenshot removal, which is
	 * what keeps the four on one form. The empty string, for a student on no course, reads as the
	 * 150-hour track's form in `fields()`, as before.
	 *
	 * Once the site keeps the record, the track is the one the card's enrollment names (`enrollment_key()`), a track
	 * key, whatever its state; '' for none, which `fields()` reads as the 150-hour track's form, as it reads a key no
	 * live track holds. A drawing of another of the student's enrollments (`shown_key()`, the route's key) passes that
	 * enrollment's key, and reads its track; a writer passes none.
	 *
	 * @param array       $program    The student's cached program row.
	 * @param int         $student_id The student's account.
	 * @param string|null $key        In site mode, the key of the enrollment drawn; null for `enrollment_key()`.
	 * @return string Track key, or ''.
	 */
	private static function track_of( array $program, $student_id, $key = null ) {
		if ( self::on_site() ) {
			$key        = null === $key ? self::enrollment_key( $student_id ) : (string) $key;
			$enrollment = '' !== $key ? WPCPM_People::enrollment( $key, WPCPM_People::SOURCE_RECORD ) : null;

			return null !== $enrollment && is_string( $enrollment['track'] ) ? trim( $enrollment['track'] ) : '';
		}

		return WPCPM_Program::track( WPCPM_Program::course_status( isset( $program['program'] ) ? $program['program'] : '', (int) $student_id ) );
	}

	/**
	 * Whether a student can put their WordPress.org profile on one of their enrollments themselves: the form they can
	 * save is that enrollment's (`enrollment_key()`), and its track asks for the profile.
	 *
	 * @param int    $student_id The student's account.
	 * @param string $key        The enrollment's key.
	 * @return bool False as well while the site does not keep the record.
	 */
	public static function asks_for_profile( int $student_id, string $key ): bool {
		return '' !== $key && self::enrollment_key( $student_id ) === $key
			&& array_key_exists( WPCPM_Mentors_Sync::fields()['report_profile'], self::fields( self::track_of( array(), $student_id, $key ) ) );
	}

	/**
	 * Whether a student's report asks for the link of a WordPress event they went to. Asked of the form itself, by the
	 * question's key, so a track added or changed in the Track Builder is answered as it is.
	 *
	 * @param int $student_id The student's account.
	 * @return bool False as well for a student with no program yet, who has no report form.
	 */
	public static function asks_for_event( int $student_id ): bool {
		$program = WPCPM_Students_Sync::get_program( $student_id );

		return ! empty( $program ) && array_key_exists( self::EVENT_QUESTION, self::fields( self::track_of( (array) $program, $student_id ) ) );
	}

	/**
	 * Every Airtable column on any track that holds screenshots.
	 *
	 * Read by `WPCPM_Students_Sync`, which asks Airtable for these columns by name and keeps
	 * the number of files each one holds in the student's program row. **The count is all it
	 * keeps.** Airtable's own attachment URLs expire within hours, so a card that had one would
	 * show a broken picture by the afternoon; the card shows this site's copy instead, and falls
	 * back to saying how many files the base holds.
	 *
	 * Derived from the field sets rather than listed again here, so a screenshot question added
	 * to a track is a column the sync asks for from the same release.
	 *
	 * @return string[] Airtable field names, in the order the form asks them.
	 */
	public static function image_columns() {
		// Memoized: the students sync asks for this once per page and once per record, and
		// building a field set per track for every student to answer the same question is a
		// bill nobody is paying attention to. A filter on `fields()` is registered long before
		// any sync tick, so nothing changes between the calls of one request.
		static $columns = null;

		if ( null !== $columns ) {
			return $columns;
		}

		$columns = array();

		// The tracks off the program map rather than written out here, the way
		// `WPCPM_Semester_Report::link_labels()` and the Administrator Dashboard's tile strip
		// read them: a new track is then one published definition, which fills the map, and
		// nothing else. A list of its own would go stale silently - the sync asks Airtable for
		// these columns by name, so a track missing from it is a track whose every card says "No
		// screenshot yet" for ever, with nothing failing anywhere to say why.
		$tracks = array();

		foreach ( array_keys( WPCPM_Program::labels() ) as $status ) {
			$track = WPCPM_Program::track( $status );

			// A status on no track - Paused, Graduate and the rest. `fields()` answers the
			// 150-hour track's form for anything it does not know, and that form is already in
			// this loop under the 150-hour status itself.
			if ( '' !== $track ) {
				$tracks[ $track ] = true;
			}
		}

		foreach ( array_keys( $tracks ) as $track ) {
			foreach ( self::fields( $track ) as $name => $spec ) {
				if ( isset( $spec['type'] ) && 'image' === $spec['type'] && ! in_array( $name, $columns, true ) ) {
					$columns[] = $name;
				}
			}
		}

		return $columns;
	}

	/**
	 * One student's screenshots: Airtable field name => attachment ID, or its entry when it is in the private store.
	 *
	 * With the setting off, or no key, the account's own map (`META_IMAGES`), as before. Once the site keeps the
	 * record, the screenshots of the enrollment the key names (`WPCPM_People_Files::images_of()` of its `files`), when
	 * it is this account's own; none for any other key. The account's map is never written then, and never removed:
	 * it is what the card reads again after a way back.
	 *
	 * @param int    $student_id Student user ID.
	 * @param string $key        In site mode, the key of the enrollment the card draws (`enrollment_key()`).
	 * @return array<string, int|array> The attachment ID, or in site mode the entry of a picture in the private store.
	 */
	public static function images( $student_id, $key = '' ) {
		$key = is_scalar( $key ) ? trim( (string) $key ) : '';

		if ( '' !== $key && self::on_site() ) {
			$files = self::files_of( $student_id, $key );

			return null !== $files && class_exists( 'WPCPM_People_Files' ) ? WPCPM_People_Files::images_of( $files ) : array();
		}

		$stored = get_user_meta( (int) $student_id, self::META_IMAGES, true );
		$out    = array();

		foreach ( is_array( $stored ) ? $stored : array() as $name => $id ) {
			if ( is_string( $name ) && (int) $id > 0 ) {
				$out[ $name ] = (int) $id;
			}
		}

		return $out;
	}

	/**
	 * The groups the fields are shown in, in order.
	 *
	 * **Twenty boxes in one run is a wall, not a form.** These are the sections of the Airtable form
	 * this replaces - Total hours, Onboarding, Project, Wrap-up - so a student who has filled that in
	 * before finds the same shape here, and the two can be read side by side while both exist.
	 *
	 * The numbers sit several to a row because they are two characters wide; the prose gets the full
	 * width.
	 *
	 * @return array<string, string> Group key => legend.
	 */
	public static function groups() {
		return array(
			'hours'      => __( 'Total hours', 'wpcredits-program-manager' ),
			'onboarding' => __( 'Onboarding', 'wpcredits-program-manager' ),
			'project'    => __( 'Project', 'wpcredits-program-manager' ),
			'wrapup'     => __( 'Wrap-up', 'wpcredits-program-manager' ),
		);
	}

	/*
	 * Reading
	 * --------------------------------------------------------------------
	 */

	/**
	 * One student's report record, from Airtable.
	 *
	 * Cached briefly and cleared on save. A failure returns the `WP_Error` rather than an empty
	 * array, so the form can say the record could not be read instead of showing every field blank
	 * - which a student would read as their work having been lost.
	 *
	 * Once the site keeps the record, the enrollment the key names answers instead: its answers and its hours, with
	 * no cache and no Airtable request.
	 *
	 * @param string $record Airtable record ID; in site mode an enrollment key.
	 * @return array|WP_Error Field name => value.
	 */
	public static function values( $record ) {
		$record = trim( (string) $record );

		if ( '' === $record ) {
			return new WP_Error( 'wpcpm_no_record', __( 'Your record could not be found in the program data.', 'wpcredits-program-manager' ) );
		}

		if ( self::on_site() ) {
			return self::values_on_site( $record );
		}

		$key    = self::CACHE_PREFIX . md5( $record );
		$cached = get_transient( $key );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		$settings = WPCPM_Settings::get();
		$airtable = new WPCPM_Airtable( $settings );
		$result   = $airtable->get_record( $settings['reports_table'], $record );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$fields = isset( $result['fields'] ) && is_array( $result['fields'] ) ? $result['fields'] : array();

		set_transient( $key, $fields, self::CACHE_TTL );

		return $fields;
	}

	/**
	 * The key of the enrollment a student's card draws, once the site keeps the record: '' while it does not.
	 *
	 * The key the program row names (`WPCPM_Students_Sync::get_program()`, which the views write from the record: the
	 * current enrollment, else the latest), trimmed, when it is an enrollment key and the enrollment the reader finds by
	 * it is this account's own; '' otherwise, so a program row that names somebody else's enrollment opens nothing.
	 * The form, the hours box and the save read it in place of the Students Reports ID the copies name, and the key
	 * is never taken from a request.
	 *
	 * @param int $student_id Student user ID.
	 * @return string
	 */
	public static function enrollment_key( $student_id ) {
		$student_id = (int) $student_id;

		if ( $student_id <= 0 || ! self::on_site() || ! class_exists( 'WPCPM_People_Keys' ) ) {
			return '';
		}

		$program = WPCPM_Students_Sync::get_program( $student_id );
		$key     = isset( $program['record_id'] ) && is_scalar( $program['record_id'] ) ? trim( (string) $program['record_id'] ) : '';

		if ( ! WPCPM_People_Keys::is_enrollment_key( $key ) ) {
			return '';
		}

		$enrollment = WPCPM_People::enrollment( $key, WPCPM_People::SOURCE_RECORD );

		return null !== $enrollment && (int) $enrollment['user_id'] === $student_id ? $key : '';
	}

	/**
	 * The key of the enrollment a student's card shows, once the site keeps the record: '' while it does not.
	 *
	 * The key asked in the address (`wpcpm_enrollment`, read from the query string alone, trimmed), when it is an
	 * enrollment key and one of the tracks this student was on (`tracks_of()`), so a student or an
	 * Administrator can open an earlier track from "My programs"; else `enrollment_key()`. **Only drawing code reads
	 * this.** Every writer reads `enrollment_key()`, the server's own choice, so a forged or stale request naming an
	 * earlier enrollment never writes it; a shown enrollment that is not the server's choice is drawn read-only for
	 * everybody, Administrators included.
	 *
	 * @param int $student_id Student user ID.
	 * @return string
	 */
	public static function shown_key( $student_id ) {
		return self::shown_of( $student_id, self::enrollment_key( $student_id ) );
	}

	/**
	 * `shown_key()` for a card that has `enrollment_key()` in hand already: the asked key when it is one of the student's
	 * own enrollments, else the drawn one. With nothing asked nothing more is read.
	 *
	 * @param int    $student_id Student user ID.
	 * @param string $drawn      `enrollment_key()` of the student.
	 * @return string
	 */
	private static function shown_of( $student_id, $drawn ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Which enrollment to draw, read-only: it changes nothing, no writer reads it, and it is taken only as an enrollment key below.
		$asked = isset( $_GET[ self::ARG_ENROLLMENT ] ) && is_scalar( $_GET[ self::ARG_ENROLLMENT ] ) ? trim( (string) wp_unslash( $_GET[ self::ARG_ENROLLMENT ] ) ) : '';

		if ( '' === $asked || $asked === $drawn || ! self::on_site() || ! class_exists( 'WPCPM_People_Keys' ) || ! WPCPM_People_Keys::is_enrollment_key( $asked ) ) {
			return $drawn;
		}

		foreach ( self::tracks_of( $student_id ) as $enrollment ) {
			if ( isset( $enrollment['key'] ) && $asked === $enrollment['key'] ) {
				return $asked;
			}
		}

		return $drawn;
	}

	/**
	 * The tracks a student was on, once the site keeps the record: every one of their enrollments
	 * (`WPCPM_People::enrollments_of()`, in its order: the current ones first, then the newest start first) but one
	 * that never was a track. Left out: a registration waiting for a decision (`registered`), one marked Spam, one
	 * archived or at a state the states class does not hold, and one Not continuing that was closed straight from the
	 * registration (`closed_from` `registered`), since it was declined before it began. "My programs" lists from
	 * this, and `shown_key()` opens only a key it holds. With the setting off, none.
	 *
	 * The record of before the move cannot tell a declined application from a track that was begun (the fill writes
	 * `closed_from` `enrolled`, and an empty one reads the same), so such a Not continuing one is listed: one too many
	 * is the safer side, since leaving one out would hide a student's own earlier report.
	 *
	 * @param int $student_id Student user ID.
	 * @return array[] Enrollments, as `WPCPM_People::enrollments_of()` answers them.
	 */
	public static function tracks_of( $student_id ) {
		if ( ! self::on_site() || ! class_exists( 'WPCPM_Enrollment_States' ) ) {
			return array();
		}

		$tracks = array();
		$never  = array( WPCPM_Enrollment_States::REGISTERED, WPCPM_Enrollment_States::SPAM, WPCPM_Enrollment_States::ARCHIVED );

		foreach ( WPCPM_People::enrollments_of( $student_id, WPCPM_People::SOURCE_RECORD ) as $enrollment ) {
			$state = isset( $enrollment['state'] ) && is_string( $enrollment['state'] ) ? $enrollment['state'] : '';
			$from  = isset( $enrollment['closed_from'] ) && is_string( $enrollment['closed_from'] ) ? $enrollment['closed_from'] : '';

			if ( in_array( $state, $never, true ) || ! array_key_exists( $state, WPCPM_Enrollment_States::states() ) ) {
				continue;
			}

			if ( WPCPM_Enrollment_States::NOT_MOVING_FORWARD === $state && WPCPM_Enrollment_States::REGISTERED === $from ) {
				continue;
			}

			$tracks[] = $enrollment;
		}

		return $tracks;
	}

	/**
	 * The `files` of one of a student's own enrollments, from the site's record: null for a key that is no enrollment
	 * key, one no live enrollment holds, or one another account holds.
	 *
	 * @param int    $student_id Student user ID.
	 * @param string $key        An enrollment key, trimmed.
	 * @return array|null Column => list of entries.
	 */
	private static function files_of( $student_id, $key ) {
		if ( ! class_exists( 'WPCPM_People_Keys' ) || ! WPCPM_People_Keys::is_enrollment_key( $key ) ) {
			return null;
		}

		$enrollment = WPCPM_People::enrollment( $key, WPCPM_People::SOURCE_RECORD );

		if ( null === $enrollment || (int) $enrollment['user_id'] !== (int) $student_id ) {
			return null;
		}

		return is_array( $enrollment['files'] ) ? $enrollment['files'] : array();
	}

	/**
	 * How many files one of a student's own enrollments holds for each screenshot question, as the program row counts
	 * the chosen enrollment's (`report_files`): only the questions that hold one.
	 *
	 * @param int    $student_id Student user ID.
	 * @param string $key        An enrollment key.
	 * @return array<string, int>
	 */
	public static function file_counts( $student_id, $key ) {
		$files  = self::files_of( $student_id, $key );
		$counts = array();

		foreach ( self::image_columns() as $column ) {
			$held = is_array( $files ) && isset( $files[ $column ] ) && is_array( $files[ $column ] ) ? count( $files[ $column ] ) : 0;

			if ( $held > 0 ) {
				$counts[ $column ] = $held;
			}
		}

		return $counts;
	}

	/**
	 * Whether the site keeps the students' and mentors' record: the one test of the mode, asked behind
	 * `class_exists()`, since many suites load this form without the reader.
	 *
	 * @return bool
	 */
	private static function on_site() {
		return class_exists( 'WPCPM_People' ) && WPCPM_People::on_site();
	}

	/**
	 * The record a student's form reads, saves and keeps typing under: in site mode the enrollment's key, else the
	 * Students Reports ID the copies name, as before.
	 *
	 * @param int $student_id Student user ID.
	 * @return string
	 */
	private static function record_of( $student_id ) {
		return self::on_site() ? self::enrollment_key( $student_id ) : WPCPM_Mentor_Calls::student_record( $student_id );
	}

	/**
	 * One enrollment's answers, those kept for after the program among them, and hours, from the site's record, as
	 * `values()` answers them in site mode.
	 *
	 * @param string $key An enrollment key, trimmed.
	 * @return array|WP_Error Column name => text, `Hours` among them when the hours are not ''.
	 */
	private static function values_on_site( $key ) {
		$enrollment = class_exists( 'WPCPM_People_Keys' ) && WPCPM_People_Keys::is_enrollment_key( $key ) ? WPCPM_People::enrollment( $key, WPCPM_People::SOURCE_RECORD ) : null;

		if ( null === $enrollment ) {
			return new WP_Error( 'wpcpm_no_record', __( 'Your record could not be found in the program data.', 'wpcredits-program-manager' ) );
		}

		$values = array();

		foreach ( is_array( $enrollment['answers'] ) ? $enrollment['answers'] : array() as $column => $text ) {
			if ( is_string( $column ) && is_scalar( $text ) ) {
				$values[ $column ] = (string) $text;
			}
		}

		foreach ( self::kept_after( $enrollment ) as $column => $text ) {
			$values[ $column ] = $text;
		}

		$hours = is_scalar( $enrollment['hours'] ) ? (string) $enrollment['hours'] : '';

		if ( '' !== $hours ) {
			$values['Hours'] = $hours;
		}

		return $values;
	}

	/**
	 * The questions whose answers the record keeps for after the program, in the enrollment's `alumni` and never in
	 * `answers`, as the fill puts them there. One home each, so an address a student clears is gone. A track's certificate
	 * reads `answers` alone, so its form offers none of them (`WPCPM_Track_Certificate::offered()`).
	 *
	 * @return string[] Column names.
	 */
	public static function after_columns() {
		if ( ! class_exists( 'WPCPM_People_Fill' ) ) {
			return array();
		}

		return array_values( array_intersect_key( WPCPM_People_Fill::COLUMNS['reports'], array_flip( array( 'permanent_email', 'alumni_email', 'alumni_mentoring' ) ) ) );
	}

	/**
	 * What an enrollment holds of those questions.
	 *
	 * @param array $enrollment An enrollment, as the store or the reader answers it.
	 * @return array<string, string> Column name => text.
	 */
	private static function kept_after( array $enrollment ) {
		$held = isset( $enrollment['alumni'] ) && is_array( $enrollment['alumni'] ) ? $enrollment['alumni'] : array();
		$out  = array();

		foreach ( self::after_columns() as $column ) {
			if ( isset( $held[ $column ] ) && is_scalar( $held[ $column ] ) ) {
				$out[ $column ] = (string) $held[ $column ];
			}
		}

		return $out;
	}

	/**
	 * Forget a cached record.
	 *
	 * @param string $record Airtable record ID.
	 */
	public static function forget( $record ) {
		delete_transient( self::CACHE_PREFIX . md5( trim( (string) $record ) ) );
	}

	/**
	 * Whether this person may fill in that student's form.
	 *
	 * The student themselves, or a program manager - the same rule the profile fields use. A mentor
	 * deliberately cannot: the report is the student's own account of their work, and a mentor typing
	 * it for them would make the record say something it does not mean.
	 *
	 * @param int $student_id Student user ID.
	 * @return bool
	 */
	public static function user_can_edit( $student_id ) {
		$student_id = (int) $student_id;

		if ( $student_id <= 0 || ! is_user_logged_in() ) {
			return false;
		}

		return get_current_user_id() === $student_id || current_user_can( WPCPM_Roles::CAP_MANAGE );
	}


	/*
	 * Rendering
	 * --------------------------------------------------------------------
	 */

	/**
	 * The form, as the *Report form* section's contents.
	 *
	 * One form for every field rather than a row of little ones: a student sits down once to fill
	 * this in, and twenty-two separate saves would be twenty-two page loads.
	 *
	 * @param WP_User $student The student whose report this is.
	 * @param array   $program Their cached program row, for the track.
	 * @param string  $heading Optional label for the disclosure; the student's own wording by
	 *                         default, so a mentor reading one is not told it is theirs.
	 * @param bool    $proofs  Optional. Draw the form as the proof list rather than grouped fieldsets
	 *                         inside a disclosure. Default false.
	 */
	public static function render( WP_User $student, array $program, $heading = '', bool $proofs = false ) {
		$record = self::record_of( $student->ID );

		// An earlier enrollment opened from "My programs" is a record to read, for everybody: no outcome of a save,
		// no kept typing, and the disclosure open, since opening it is what was asked.
		$shown   = self::on_site() ? self::shown_of( $student->ID, $record ) : $record;
		$earlier = $shown !== $record;
		$can     = ! $earlier && self::user_can_edit( $student->ID );
		$message = $earlier ? array() : self::message( self::status_for( $record, $can ) );

		// A save from the hours box says its outcome in the box, in *My course*, and leaves the
		// form as it was (1.123.58, CARD-08).
		if ( self::FROM_HOURS === self::from_for( $record, $can ) ) {
			$message = array();
		}

		if ( $proofs ) {
			self::render_body( $student, $program, false, 'own', $shown, true );
			return;
		}

		// What a save refused under the freeze kept is drawn back in an open form, with or without a word: after the
		// freeze is lifted no sentence goes with it, and a closed form would hide the typing.
		$held = $can ? self::held( $record ) : null;
		$open = $earlier || ! empty( $message ) || ( null !== $held && ! $held['hours'] );

		// Closed by default: it is a long form somebody opens deliberately, and a Student Report
		// Card that begins with twenty boxes buries everything under it. **Open when there is
		// something to say** - a "Saved" or a rejected grade behind a closed disclosure is a
		// message nobody reads, which is the same reasoning that reopens a student's card after
		// a note is saved.
		printf(
			'<details class="wpcpm-report__disclosure"%s>',
			$open ? ' open' : ''
		);
		// No field count beside it. It was there to say how much was behind the disclosure, and
		// what it actually said was "twenty-four things to do" - which is the opposite of the
		// reason the form is grouped and headed at all.
		printf(
			'<summary class="wpcpm-report__toggle">%s</summary>',
			esc_html( '' !== $heading ? $heading : __( 'Your report form', 'wpcredits-program-manager' ) )
		);

		self::render_body( $student, $program, false, 'own', $shown );

		echo '</details>';
	}

	/**
	 * What is inside the disclosure.
	 *
	 * Split from the wrapper so the mentor's page can fetch one on demand: the markup is the same
	 * either way, and there is no second copy of the form to keep in step.
	 *
	 * `$read_only` is the *view's* decision, separate from the capability check. A program manager
	 * may edit any report, but not from a mentor's page: there the report is somebody else's record
	 * being read, and an editable copy of it - with a Save button - is an invitation to answer a
	 * question on the student's behalf. The capability still governs where a manager does edit, on
	 * the student's own card.
	 *
	 * `$audience` is who is reading, and it decides what is drawn at all. A student, their
	 * mentor and a program manager see the whole card. An institution sees the card with two
	 * things left out: every field of type `email`, and every question flagged
	 * `hide_from_institution`, which the three alumni-program answers of the Developer and
	 * Designer Tracks carry (a personal address the student gave so the program can reach them
	 * after their student address dies, their plans, and the mentoring opt-in). Those are
	 * between the student and the program; the institution's card promises the school sees no
	 * address of the student's, and design spec 7.5 says the same. Filtered here, before any
	 * group is drawn, so no branch below can print what the audience was not to see.
	 *
	 * **The Total hours group is drawn for the student's own mentor and for a program manager**
	 * reading the record, and only there. On the student's own card the count is the box in *My
	 * course*, so the form leaves the group out; a mentor reading the record has no such box beside
	 * it, so there the group is drawn with the others, read only, from the same cell the box shows.
	 * The reading an institution opens leaves it out as before: the school reads the hours in its
	 * roster's own column. `rest_permission()` is what keeps another mentor's student out of
	 * reach; this is the second answer behind it, because `audience_for()` reads a record as a
	 * mentor's only when it is on their own list.
	 *
	 * Once the site keeps the record the body draws the enrollment `$shown` names: the card's own choice, an earlier
	 * enrollment opened from "My programs" (`shown_key()`), or the one the route's key names. One that is not the
	 * card's own choice (`enrollment_key()`) is a record for everybody: its own track's questions, its answers, its
	 * hours, its pictures and its code, with no form, no Save, no file control and no kept typing.
	 *
	 * @param WP_User     $student   The student whose report this is.
	 * @param array       $program   Their cached program row, for the track.
	 * @param bool        $read_only Force a record rather than a form, whatever the viewer may do.
	 * @param string      $audience  `own`, `mentor`, `manager` or `institution`.
	 * @param string|null $shown     In site mode, the key of the student's enrollment to draw; null for `shown_key()`.
	 * @param bool        $proofs    Optional. Draw the runs as proof rows instead of fieldsets. Default false.
	 */
	private static function render_body( WP_User $student, array $program, $read_only = false, $audience = 'own', $shown = null, bool $proofs = false ) {
		$record  = self::record_of( $student->ID );
		$site    = self::on_site();
		$shown   = $site ? ( null === $shown ? self::shown_of( $student->ID, $record ) : (string) $shown ) : $record;
		$earlier = $shown !== $record;
		$track   = self::track_of( $program, $student->ID, $site ? $shown : null );
		$fields  = self::fields( $track );

		if ( 'institution' === $audience ) {
			$fields = self::for_institution( $fields );
		}
		$values = self::values( $shown );
		$can    = ! $read_only && ! $earlier && self::user_can_edit( $student->ID );

		// A refused save is drawn again from what was posted, never from the record, and each
		// refused answer is marked at its field (1.123.58, CARD-01 and CARD-02). Only on the form
		// somebody may save, and not after a save from the hours box, which says its own outcome.
		$hours_only = self::FROM_HOURS === self::from_for( $record, $can );
		$kept       = $can && ! $hours_only ? self::kept_drawn( $record ) : array(
			'values'   => array(),
			'problems' => array(),
		);

		// What the screenshot control needs and no other control does: whose card this is, the
		// site's copy of each picture, and how many files the base holds for a question the site
		// has no copy of. Built once here rather than looked up per field, and passed rather
		// than read from a global, so `render_field()` stays a function of its arguments. Once the site keeps the record,
		// the pictures are the drawn enrollment's, and its key is passed for the certificate code's row, which reads the
		// code at the moment it is drawn: the code itself is never put here. An enrollment that is not the card's own
		// choice counts its own files, since the program row counts the chosen one's.
		$key     = $site ? $shown : '';
		$context = array(
			'student' => (int) $student->ID,
			'images'  => self::images( $student->ID, $key ),
			'files'   => $earlier ? self::file_counts( $student->ID, $key ) : ( isset( $program['report_files'] ) && is_array( $program['report_files'] ) ? $program['report_files'] : array() ),
		);

		if ( '' !== $key ) {
			$context['enrollment'] = $key;
		}

		// While the record is frozen a file cannot be kept, as typing is, so the screenshot questions are drawn as a
		// reader sees them: the picture or its note, and nothing that uploads or removes.
		$frozen = $can && self::frozen();

		if ( $frozen ) {
			$context['frozen'] = true;
		}

		// A file input needs the form to post as `multipart/form-data`, and only the tracks with
		// screenshot questions have one. Asked of the field set rather than of the track, so a
		// screenshot added to another course brings its own encoding with it.
		$has_files = false;

		foreach ( $fields as $spec ) {
			if ( isset( $spec['type'] ) && 'image' === $spec['type'] ) {
				$has_files = true;
				break;
			}
		}

		echo '<div class="wpcpm-report__body">';

		// The outcome of a save is the card's own enrollment's, and is never said over another one.
		if ( ! $hours_only && ! $earlier ) {
			self::render_message( $record, $can );
		}

		if ( is_wp_error( $values ) ) {
			// Said out loud rather than drawn as an empty form. Twenty-two blank boxes over a
			// student's real answers is the one outcome worse than an error message: they would
			// fill it in again, press Save, and overwrite what was already there.
			printf(
				'<p class="wpcpm-student__note wpcpm-report__error">%s</p>',
				esc_html(
					sprintf(
						/* translators: %s: the reason the record could not be read. */
						__( 'Your report form could not be loaded just now: %s Nothing has been lost. Try reloading the page.', 'wpcredits-program-manager' ),
						$values->get_error_message()
					)
				)
			);

			echo '</div>';

			return;
		}

		// An earlier track opened on the card says which it is and how to close it, for every viewer, in place of the
		// note a reader of somebody else's current report gets, which stays where it was.
		if ( $earlier && ! $read_only ) {
			echo self::shown_line( $student, $shown ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- shown_line() escapes everything it prints.
		} elseif ( ! $can ) {
			printf(
				'<p class="wpcpm-student__note">%s</p>',
				esc_html__( 'This is the student\'s own report, so it is shown here but not editable.', 'wpcredits-program-manager' )
			);
		}

		// Not a `<form>` at all when it cannot be saved. Disabled fields post nothing and the save
		// handler checks the capability again, so a form here would be harmless - but it would still
		// be a form, and the reason to leave it out is what it says: a reader of somebody else's
		// report is looking at a record, not at something addressed to them. It also means there is
		// no nonce, no student ID and no submit path in markup nobody may submit.
		if ( $can ) {
			printf(
				'<form class="wpcpm-report" method="post" action="%1$s"%3$s data-wpcpm-once data-wpcpm-busy="%2$s"%4$s>',
				esc_url( admin_url( 'admin-post.php' ) ),
				esc_attr__( 'Saving…', 'wpcredits-program-manager' ),
				$has_files ? ' enctype="multipart/form-data"' : '',
				// Typing the freeze refused is kept until it can be saved, so leaving the page does not lose it.
				self::hours_parts() ? self::leave_attrs( array() !== $kept['values'] && ! $frozen ) : '' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped there.
			);

			wp_nonce_field( self::ACTION_SAVE . '_' . (int) $student->ID );
			printf( '<input type="hidden" name="action" value="%s" />', esc_attr( self::ACTION_SAVE ) );
			printf( '<input type="hidden" name="student" value="%d" />', (int) $student->ID );
			printf( '<input type="hidden" name="wpcpm_from" value="%s" />', esc_attr( self::FROM_FORM ) );

			// What each question showed, so a save tells what its writer changed from what the page only held. A question
			// drawn from kept typing that is not what is stored has none: whatever is sent for it is its writer's.
			if ( $site ) {
				printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::DRAWN ), esc_attr( self::drawn( $fields, $values, $kept['values'] ) ) );
			}

			echo self::summary( $fields, $kept['problems'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WPCPM_Form_Errors::summary() escapes every value it prints.
		} else {
			// The same class, so one set of layout rules dresses both.
			echo '<div class="wpcpm-report wpcpm-report--readonly">';
		}

		// The proof list's states and count read the saved answers; the kept typing is drawn in the fields.
		if ( $proofs ) {
			$context['saved'] = $values;
			$context['over']  = $earlier || ( class_exists( 'WPCPM_Students_Dashboard' ) && WPCPM_Students_Dashboard::over( $program ) );
		}

		$values              = self::with_kept( $fields, $values, $kept['values'] );
		$context['problems'] = $kept['problems'];

		// An earlier enrollment opened on the card has no hours box beside it, so its count is drawn with the rest.
		$with_hours = $read_only ? in_array( $audience, array( 'mentor', 'manager' ), true ) : $earlier;

		if ( $proofs ) {
			self::render_proofs( $fields, $values, $can, $context, $with_hours );
		} else {
			self::render_groups( $fields, $values, $can, $context, $with_hours );
		}

		if ( $can && self::hours_parts() ) {
			$part = WPCPM_UI::actions(
				array(
					WPCPM_UI::button(
						array(
							'label' => __( 'Save my report', 'wpcredits-program-manager' ),
							'kind'  => 'primary',
							'side'  => 'front',
						)
					),
				)
			);
			echo $part; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared parts escape the label.
		} elseif ( $can ) {
			printf(
				'<p class="wpcpm-report__submit"><button type="submit" class="wpcpm-button">%s</button></p>',
				esc_html__( 'Save my report', 'wpcredits-program-manager' )
			);
		}

		echo $can ? '</form>' : '</div>';

		// The form every Remove button on the card posts through, printed here because a
		// `<form>` inside a `<form>` is markup a browser drops: the buttons name this one by
		// id, and each carries the field it removes as its own value. One form, one nonce,
		// however many screenshots the track asks for.
		//
		// Guarded once like the report form above it and like the sponsor logo's own Remove.
		// Remove is a delete, and a second press while the first is in flight sends a second
		// PATCH of a cell the first one already emptied.
		//
		// It asks first, too, and the question is on this form rather than on each button. A
		// button that names its form in a `form` attribute is still inside the report form in the
		// markup, and `forms.js` looks through a form's own descendants for a marked button when
		// the browser cannot say what was pressed: a question on the button could be the one a
		// Save was asked. Every button that posts this form is a Remove, so one sentence serves.
		if ( $can && $has_files && ! $frozen ) {
			printf(
				'<form class="wpcpm-report__remove" id="wpcpm-report-remove-%1$d" method="post" action="%2$s" data-wpcpm-once data-wpcpm-busy="%3$s" data-wpcpm-confirm="%4$s">',
				(int) $student->ID,
				esc_url( admin_url( 'admin-post.php' ) ),
				esc_attr__( 'Removing', 'wpcredits-program-manager' ),
				esc_attr__( 'Remove this screenshot? It goes from this site and from the program records. You can upload another one afterward.', 'wpcredits-program-manager' )
			);

			wp_nonce_field( self::ACTION_REMOVE_IMAGE . '_' . (int) $student->ID );
			printf( '<input type="hidden" name="action" value="%s" />', esc_attr( self::ACTION_REMOVE_IMAGE ) );
			printf( '<input type="hidden" name="student" value="%d" />', (int) $student->ID );

			echo '</form>';
		}

		echo '</div>';
	}

	/**
	 * What a form of the card carries for `assets/js/unsaved.js`: the question asked before typing in it is left behind, and
	 * the mark of a form drawn from typing a refused save kept, which is not saved although nothing was typed since.
	 *
	 * @param bool $kept Whether the form is drawn from kept typing.
	 * @return string Escaped attributes, with a space before them.
	 */
	public static function leave_attrs( bool $kept ): string {
		return ' data-wpcpm-leave="' . esc_attr__( 'You have answers here that are not saved. Leave without saving them?', 'wpcredits-program-manager' ) . '"' . ( $kept ? ' data-wpcpm-unsaved-now="1"' : '' );
	}

	/**
	 * The line over an earlier track opened on the card: which track it is and its state, that it is for reading, and
	 * the link "Close", back to the card without the asked key, at the report form or the feedback forms (its track's
	 * name for a screen reader). Drawn as the card draws its notes and its small links.
	 *
	 * @param WP_User $student  The student whose card this is.
	 * @param string  $key      The opened enrollment's key.
	 * @param bool    $feedback Whether it stands over the feedback forms, a page of their own.
	 * @return string Escaped markup.
	 */
	public static function shown_line( WP_User $student, $key, bool $feedback = false ) {
		$enrollment = WPCPM_People::enrollment( $key, WPCPM_People::SOURCE_RECORD );
		$status     = null !== $enrollment && is_scalar( $enrollment['status'] ) ? trim( (string) $enrollment['status'] ) : '';
		$names      = WPCPM_Program::labels();
		$name       = isset( $names[ $status ] ) ? (string) $names[ $status ] : $status;
		$state      = null !== $enrollment && is_string( $enrollment['state'] ) && class_exists( 'WPCPM_Enrollment_States' ) ? WPCPM_Enrollment_States::words( $enrollment['state'] ) : '';
		$card       = class_exists( 'WPCPM_Students_Dashboard' ) ? WPCPM_Students_Dashboard::view_card_url( $feedback ? 'feedback' : 'report-form', WPCPM_Students_Dashboard::managed_student( (int) $student->ID ) ) : '';
		$close      = '' === $card ? '' : sprintf(
			' <a href="%1$s">%2$s<span class="screen-reader-text"> %3$s</span></a>',
			esc_url( $card ),
			esc_html__( 'Close', 'wpcredits-program-manager' ),
			esc_html( $name )
		);

		return '<p class="wpcpm-student__note">' . esc_html(
			sprintf(
				$feedback
					/* translators: 1: the track's name, 2: the state of the student's enrollment on it, such as Dropped out. */
					? __( 'This is the feedback for %1$s (%2$s). It is shown for reading and cannot be changed.', 'wpcredits-program-manager' )
					/* translators: 1: the track's name, 2: the state of the student's enrollment on it, such as Dropped out. */
					: __( 'This is the report for %1$s (%2$s). It is shown for reading and cannot be changed.', 'wpcredits-program-manager' ),
				$name,
				$state
			)
		) . $close . '</p>';
	}

	/**
	 * The stored answers with what a refused save posted laid over them, by column name (1.123.58).
	 *
	 * A question the save posted nothing for, a screenshot or one the program fills in, keeps the
	 * stored answer.
	 *
	 * @param array $fields The fields, column name => spec.
	 * @param array $values The stored answers, column name => value.
	 * @param array $kept   What was posted, form key => value.
	 * @return array
	 */
	private static function with_kept( array $fields, array $values, array $kept ) {
		if ( array() === $kept ) {
			return $values;
		}

		foreach ( array_keys( $fields ) as $name ) {
			$key = self::key( $name );

			if ( array_key_exists( $key, $kept ) ) {
				$values[ $name ] = $kept[ $key ];
			}
		}

		return $values;
	}

	/**
	 * The summary a refused save's form opens with, or '' when nothing was refused (1.123.58).
	 *
	 * @param array $fields   The fields, column name => spec, in the form's order.
	 * @param array $problems Form key => the sentence saying why it was refused.
	 * @return string
	 */
	private static function summary( array $fields, array $problems ) {
		if ( array() === $problems ) {
			return '';
		}

		$map = array();

		foreach ( $fields as $name => $spec ) {
			$key         = self::key( $name );
			$map[ $key ] = array(
				'id'    => 'wpcpm-report-' . $key,
				'label' => isset( $spec['label'] ) ? (string) $spec['label'] : (string) $name,
			);
		}

		return WPCPM_Form_Errors::summary( $problems, $map, array( 'level' => 3 ) );
	}

	/**
	 * The form's questions grouped into proof rows, in the order `render_groups()` prints them.
	 *
	 * A run starts wherever `render_groups()` prints a subheading (`subgroup` change or `lead`),
	 * titled by that heading's words; a field before any heading in its group is a run of its own,
	 * titled by its label (or its field name if it has none). A field with a note stays in its run.
	 *
	 * @param array $fields     The fields, column name => spec.
	 * @param bool  $with_hours Whether the Total hours group is included.
	 * @return array<int, array{group: string, section: string, title: string, names: string[]}>
	 */
	public static function proof_runs( array $fields, bool $with_hours ): array {
		$runs = array();

		foreach ( self::groups() as $group => $legend ) {
			if ( 'hours' === $group && ! $with_hours ) {
				continue;
			}

			$in_group = array_filter(
				$fields,
				static function ( $spec ) use ( $group ) {
					return isset( $spec['group'] ) && $group === $spec['group'];
				}
			);

			if ( empty( $in_group ) ) {
				continue;
			}

			$subgroup = '';
			$current  = null;

			foreach ( $in_group as $name => $spec ) {
				$name    = (string) $name;
				$heading = '';

				if ( ! empty( $spec['subgroup'] ) && $spec['subgroup'] !== $subgroup ) {
					$subgroup = (string) $spec['subgroup'];
					$heading  = $subgroup;
				}

				if ( ! empty( $spec['lead'] ) ) {
					$heading = (string) $spec['lead'];
				}

				if ( '' !== $heading ) {
					if ( null !== $current ) {
						$runs[] = $current;
					}

					$current = array(
						'group'   => $group,
						'section' => $legend,
						'title'   => $heading,
						'names'   => array( $name ),
					);
				} elseif ( null !== $current ) {
					$current['names'][] = $name;
				} else {
					$label  = isset( $spec['label'] ) && '' !== trim( (string) $spec['label'] ) ? (string) $spec['label'] : $name;
					$runs[] = array(
						'group'   => $group,
						'section' => $legend,
						'title'   => $label,
						'names'   => array( $name ),
					);
				}
			}

			if ( null !== $current ) {
				$runs[] = $current;
			}
		}

		return $runs;
	}

	/**
	 * The form's rows and where each stands: the one reading behind the rows the form draws, the two counts of them (over
	 * the form and on the Overview), the row that comes next and the student's step.
	 *
	 * @param array $fields     The fields, column name => spec.
	 * @param array $values     Saved answers, column name => value.
	 * @param array $images     Saved screenshots, column name => attachment ID or private entry (`images()`).
	 * @param array $files      Files the record holds for a picture question, column name => count.
	 * @param bool  $with_hours Whether the Total hours group is among them.
	 * @return array[] A run of `proof_runs()` each, with `id` (its place on the page), `state` (`proof_state()`), `theirs`
	 *                 (whether the student answers any of it: a row the program alone fills in, such as the certificate's,
	 *                 is not theirs), `optional` (whether they may leave it out) and `counted` (whether the counts hold
	 *                 it: a row of theirs, and one they may leave out only once it is answered).
	 */
	public static function rows( array $fields, array $values, array $images = array(), array $files = array(), bool $with_hours = false ): array {
		$rows = array();

		foreach ( self::proof_runs( $fields, $with_hours ) as $run ) {
			$state  = self::proof_state( $run['names'], $fields, $values, $images, $files );
			$theirs = array() !== array_filter(
				$run['names'],
				static function ( $name ) use ( $fields ) {
					return empty( $fields[ $name ]['read_only'] );
				}
			);

			$rows[] = $run + array(
				'id'       => 'wpcpm-report-row-' . self::key( $run['names'][0] ),
				'state'    => $state,
				'theirs'   => $theirs,
				'optional' => 'optional' === self::proof_state( $run['names'], $fields, array(), array() ),
				'counted'  => $theirs && 'optional' !== $state,
			);
		}

		return $rows;
	}

	/**
	 * Of `rows()`, the one to answer next: the first the student still has to do.
	 *
	 * @param array[] $rows As `rows()` answers them.
	 * @return array|null The row, or null with none left.
	 */
	public static function next_row( array $rows ): ?array {
		foreach ( $rows as $row ) {
			if ( $row['theirs'] && 'todo' === $row['state'] ) {
				return $row;
			}
		}

		return null;
	}

	/**
	 * Whether the student may leave a question empty: then it holds back no row, no step and no figure.
	 *
	 * A tick box, since leaving it empty is an answer too, the alumni program's personal email, on every track, and one
	 * its track says may stay empty (`optional`). One the form marks required is owed like any question.
	 *
	 * @param array      $spec The question's field.
	 * @param string|int $name The question's name.
	 * @return bool
	 */
	public static function is_optional( array $spec, $name ): bool {
		return empty( $spec['required'] ) && ( 'checkbox' === ( $spec['type'] ?? '' ) || self::says_optional( $spec, $name ) );
	}

	/**
	 * Whether a question says by itself that it may stay empty: the alumni email, or one its track says so of. A tick box
	 * says nothing, and may stay unticked all the same (`is_optional()`).
	 *
	 * @param array      $spec The question's field.
	 * @param string|int $name The question's name.
	 * @return bool
	 */
	private static function says_optional( array $spec, $name ): bool {
		return ! empty( $spec['optional'] ) || self::ALUMNI_EMAIL === $name;
	}

	/**
	 * The rows one answer is enough for, as the question a row's heading stands on says (`one_answer`): "Complete one of
	 * the following courses".
	 *
	 * @param array $fields The form's fields, column name => spec.
	 * @return array<int, array{title: string, names: string[]}> Each row's heading and its questions.
	 */
	public static function one_answer_rows( array $fields ): array {
		$rows = array();

		foreach ( self::proof_runs( $fields, true ) as $run ) {
			if ( ! empty( $fields[ $run['names'][0] ]['one_answer'] ) ) {
				$rows[] = array(
					'title' => (string) $run['title'],
					'names' => $run['names'],
				);
			}
		}

		return $rows;
	}

	/**
	 * Whether a row one answer is enough for has it: any of its questions answered, one that may stay empty included, and
	 * every one marked required.
	 *
	 * @param array    $names  The row's questions.
	 * @param array    $fields The form's fields, column name => spec.
	 * @param callable $given  Whether a question, by its name, has its answer.
	 * @return bool
	 */
	public static function one_answer_given( array $names, array $fields, callable $given ): bool {
		$any = false;

		foreach ( $names as $name ) {
			if ( $given( $name ) ) {
				$any = true;
			} elseif ( ! empty( $fields[ $name ]['required'] ) ) {
				return false;
			}
		}

		return $any;
	}

	/**
	 * Whether every field named in a proof run has an answer on record, or any, where the run says one is enough.
	 *
	 * @param string[] $names  Airtable field names in the run.
	 * @param array    $fields The form's fields, column name => spec.
	 * @param array    $values Saved answers, column name => value.
	 * @param array    $images Saved screenshots, column name => attachment ID or private entry (`images()`).
	 * @param array    $files  Files the record holds for a picture question the card has no copy of, column name => count.
	 * @return string `done`, `todo`, or `optional` for a run that asks nothing the student owes and has no answer yet.
	 */
	public static function proof_state( array $names, array $fields, array $values, array $images, array $files = array() ): string {
		if ( array() === $names ) {
			return 'todo';
		}

		$one_answer = ! empty( $fields[ $names[0] ]['one_answer'] );

		// A question the program fills in (read only) is not the student's to answer: it does not hold back a run the
		// student answered. A run made of such questions alone follows their values, so it can still read done.
		$theirs = array_values(
			array_filter(
				$names,
				static function ( $name ) use ( $fields ) {
					return empty( $fields[ $name ]['read_only'] );
				}
			)
		);
		$names  = array() !== $theirs ? $theirs : $names;

		// A question the student may leave empty does not hold back a run with other questions. A run of such questions
		// alone, tick boxes included, is done once any is answered, and until then says it is optional.
		$asked = array_values(
			array_filter(
				$names,
				static function ( $name ) use ( $fields ) {
					return ! self::is_optional( $fields[ $name ] ?? array(), $name );
				}
			)
		);

		$may_stay_empty = array() === $asked;

		// Two runs of tick boxes alone are to do until one is ticked: one whose heading asks for one answer, as the Track
		// Builder says of it, and one the program fills in, which is not the student's to leave out.
		if ( $may_stay_empty && ( $one_answer || array() === $theirs ) ) {
			$may_stay_empty = array() !== array_filter(
				$names,
				static function ( $name ) use ( $fields ) {
					return self::says_optional( $fields[ $name ] ?? array(), $name );
				}
			);
		}

		if ( $may_stay_empty || $one_answer ) {
			$given = static function ( $name ) use ( $fields, $values, $images, $files ) {
				return self::proof_given( $name, $fields, $values, $images, $files );
			};

			if ( self::one_answer_given( $names, $fields, $given ) ) {
				return 'done';
			}

			return $may_stay_empty ? 'optional' : 'todo';
		}

		$names = array() !== $asked ? $asked : $names;

		foreach ( $names as $name ) {
			if ( ! self::proof_given( $name, $fields, $values, $images, $files ) ) {
				return 'todo';
			}
		}

		return 'done';
	}

	/**
	 * Whether one question of a run has its answer on record, a picture as the field draws it: one whose file has an
	 * address, or files on record the card cannot show.
	 *
	 * @param string $name   The question.
	 * @param array  $fields The form's fields, column name => spec.
	 * @param array  $values Saved answers, column name => value.
	 * @param array  $images Saved screenshots, column name => attachment ID or private entry.
	 * @param array  $files  Files on record the card has no copy of, column name => count.
	 * @return bool
	 */
	private static function proof_given( string $name, array $fields, array $values, array $images, array $files ): bool {
		$spec = isset( $fields[ $name ] ) && is_array( $fields[ $name ] ) ? $fields[ $name ] : array();

		if ( 'image' === ( $spec['type'] ?? '' ) ) {
			// The count first: it is in hand, and a picture's address is read from the database.
			return ( ! empty( $files[ $name ] ) && (int) $files[ $name ] > 0 ) || self::picture_held( $images[ $name ] ?? 0 );
		}

		return 'done' === self::proof_answer( $spec, $values[ $name ] ?? null );
	}

	/**
	 * Whether one saved answer, of any question but a picture, says something.
	 *
	 * @param array $spec  The question's field.
	 * @param mixed $value The saved value, null for none.
	 * @return string `done` or `todo`.
	 */
	private static function proof_answer( array $spec, $value ): string {
		if ( 'checkbox' === ( $spec['type'] ?? '' ) ) {
			// As the field draws it: a stored "0" or "no" is an empty box.
			return self::is_ticked( $value ) ? 'done' : 'todo';
		}

		if ( is_array( $value ) ) {
			return array() === $value ? 'todo' : 'done';
		}

		return is_scalar( $value ) && '' !== trim( (string) $value ) ? 'done' : 'todo';
	}

	/**
	 * An answer as text, to tell kept typing from the saved answer: a list joined by lines, anything else trimmed.
	 *
	 * @param mixed $value A saved or kept answer.
	 * @return string
	 */
	private static function answer_text( $value ): string {
		if ( is_array( $value ) ) {
			return implode( "\n", array_map( 'strval', array_filter( $value, 'is_scalar' ) ) );
		}

		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}

	/**
	 * Print one slice of fields with their pairs, stacks and notes, and optionally their subheadings.
	 *
	 * Shared by `render_groups()` and `render_proofs()` so every field keeps identical markup, pairs,
	 * stacks and notes in both layouts.
	 *
	 * @param array $slice    Field name => spec, in display order.
	 * @param array $values   The student's answers, column name => value.
	 * @param bool  $can      Whether the controls are drawn editable.
	 * @param array $context  `student`, `images`, `files` and `problems`, as `render_field()` reads them.
	 * @param bool  $headings Whether to print `<h4 class="wpcpm-report__sub">` on subgroup changes and leads.
	 */
	private static function render_field_slice( array $slice, array $values, $can, array $context, bool $headings = true ) {
		if ( self::hours_parts() ) {
			$subgroup = '';
			foreach ( $slice as $name => $spec ) {
				if ( $headings && ! empty( $spec['subgroup'] ) && $subgroup !== $spec['subgroup'] ) {
					$subgroup = $spec['subgroup'];
					echo WPCPM_UI::heading( $subgroup ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared heading escapes its text.
				}
				if ( $headings && ! empty( $spec['lead'] ) ) {
					echo WPCPM_UI::heading( $spec['lead'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared heading escapes its text.
				}
				self::render_field( $name, $spec, $values[ $name ] ?? '', $can, $context );
				if ( ! empty( $spec['note'] ) ) {
					echo WPCPM_UI::intro( $spec['note'], 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared intro escapes its text.
				}
			}
			return;
		}

		$subgroup = '';
		$row      = '';
		$stacked  = false;

		foreach ( $slice as $name => $spec ) {
			$mark = $headings && ! empty( $context['rows'][ $name ] ) ? self::optional_mark() : '';
			$lead = $headings && ! empty( $spec['lead'] );

			if ( $headings && ! empty( $spec['subgroup'] ) && $spec['subgroup'] !== $subgroup ) {
				$subgroup = $spec['subgroup'];

				// A heading closes whatever row was open: the lesson below it starts a new one.
				if ( '' !== $row ) {
					if ( $stacked ) {
						echo '</div>';
						$stacked = false;
					}

					echo '</div>';
					$row = '';
				}

				// A heading element, not a styled paragraph: a screen reader moving by headings
				// lands on the lesson, as a sighted reader's eye does (1.94.3).
				printf(
					'<h4 class="wpcpm-report__sub">%1$s%2$s</h4>',
					esc_html( $subgroup ),
					$lead ? '' : $mark // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built in optional_mark() from esc_html__().
				);
				$mark = $lead ? $mark : '';
			}

			// A run's opening sentence and a lesson's name are the same kind of heading: both
			// introduce what follows, and printing them as two different classes read as two
			// rules rather than one. The owner asked for a single treatment - capitals, the
			// rule above - for both, so this prints the same class `subgroup` does above (the
			// consistency pass of 6 September 2026; this heading had a class of its own from
			// 1.94.3 until here).
			if ( $lead ) {
				if ( '' !== $row ) {
					if ( $stacked ) {
						echo '</div>';
						$stacked = false;
					}

					echo '</div>';
					$row = '';
				}

				printf( '<h4 class="wpcpm-report__sub">%1$s%2$s</h4>', esc_html( $spec['lead'] ), $mark ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- As above.
				$mark = '';
			}

			$wants = isset( $spec['row'] ) ? (string) $spec['row'] : '';

			if ( $wants !== $row ) {
				if ( '' !== $row ) {
					if ( $stacked ) {
						echo '</div>';
						$stacked = false;
					}

					echo '</div>';
				}

				// Its own grid inside the group's, so a pair stays a pair: the group packs
				// whatever fits into a row, which is how the Slack box ended up in the middle
				// of a run of course marks.
				if ( '' !== $wants ) {
					printf( '<div class="wpcpm-report__pair wpcpm-report__pair--%s">', esc_attr( $wants ) );
				}

				$row = $wants;
			}

			// Everything marked `stack` shares one column of the pair, in order. Opened at the
			// first of them and closed with the row.
			if ( ! empty( $spec['stack'] ) && ! $stacked ) {
				echo '<div class="wpcpm-report__stack">';
				$stacked = true;
			}

			// The personal email says it at its own label on the student's page, whatever its row says.
			if ( isset( $context['rows'] ) && self::ALUMNI_EMAIL === $name ) {
				$mark = self::optional_mark();
			}

			self::render_field( $name, $spec, isset( $values[ $name ] ) ? $values[ $name ] : '', $can, array( 'mark' => $mark ) + $context );

			// A note under the run rather than a heading over it: "complete one of the
			// following" is a condition on the answers above, not a name for them.
			if ( ! empty( $spec['note'] ) ) {
				if ( '' !== $row ) {
					if ( $stacked ) {
						echo '</div>';
						$stacked = false;
					}

					echo '</div>';
					$row = '';
				}

				printf( '<p class="wpcpm-report__note">%s</p>', esc_html( $spec['note'] ) );
			}
		}

		if ( '' !== $row ) {
			if ( $stacked ) {
				echo '</div>';
				$stacked = false;
			}

			echo '</div>';
		}
	}

	/**
	 * The form's runs drawn as expandable proof rows in place of `render_groups()`'s fieldsets.
	 *
	 * @param array $fields     The fields, column name => spec.
	 * @param array $values     The student's answers, column name => value.
	 * @param bool  $can        Whether the controls are drawn editable.
	 * @param array $context    `student`, `images`, `files` and `problems`, as `render_field()` reads them; `over` when no
	 *                          row comes next: the program is over for the student, or the report is an earlier one.
	 *                          `preview` on the Track Builder's Preview, where nothing can be saved.
	 * @param bool  $with_hours Whether the Total hours group is drawn with the others.
	 */
	private static function render_proofs( array $fields, array $values, $can, array $context, bool $with_hours ) {
		$images   = isset( $context['images'] ) && is_array( $context['images'] ) ? $context['images'] : array();
		$files    = isset( $context['files'] ) && is_array( $context['files'] ) ? $context['files'] : array();
		$problems = isset( $context['problems'] ) && is_array( $context['problems'] ) ? $context['problems'] : array();
		$saved    = isset( $context['saved'] ) && is_array( $context['saved'] ) ? $context['saved'] : $values;

		// Done and to do are what is saved: typing a refused save kept is drawn in its field, and counts only once saved.
		$given = self::with_code_state( $fields, $saved, isset( $context['enrollment'] ) && is_string( $context['enrollment'] ) ? $context['enrollment'] : '' );
		$runs  = self::rows( $fields, $given, $images, $files, $with_hours );

		if ( array() === $runs ) {
			return;
		}

		$counted = array_filter( array_column( $runs, 'counted' ) );
		$done    = array_intersect_key( array_column( $runs, 'state' ), $counted );
		$next    = empty( $context['over'] ) ? self::next_row( $runs ) : null;

		echo '<div class="wpcpm-proofs__head">';
		printf(
			'<p class="wpcpm-proofs__lead">%s</p>',
			esc_html__( 'Your report form, as the list of what it asks for, in the order you meet it. Each row opens its questions.', 'wpcredits-program-manager' )
		);
		printf(
			'<p class="wpcpm-proofs__count">%s</p>',
			esc_html(
				sprintf(
					/* translators: 1: number of answered rows in the report form, 2: total number of rows. */
					__( '%1$d of %2$d done', 'wpcredits-program-manager' ),
					count( array_keys( $done, 'done', true ) ),
					count( $counted )
				)
			)
		);
		echo '</div>';

		echo '<div class="wpcpm-proofs">';

		foreach ( $runs as $run ) {
			$state       = $run['state'];
			$has_problem = false;
			$has_typing  = false;
			$theirs      = $run['theirs'];
			$had_before  = true;
			$slice       = array();

			foreach ( $run['names'] as $name ) {
				if ( isset( $fields[ $name ] ) ) {
					$slice[ $name ] = $fields[ $name ];
				}

				$key = self::key( $name );

				if ( isset( $problems[ $key ] ) && '' !== (string) $problems[ $key ] ) {
					$has_problem = true;

					// Of several refused answers in one row, each has to have an earlier one for the row to say so.
					$had_before = $had_before && self::proof_given( $name, $fields, $given, $images, $files );
				}

				// Typing a refused save kept that differs from what is saved opens its row, as the whole form opened
				// before: what the student typed is never kept behind a closed row.
				if ( self::answer_text( $values[ $name ] ?? '' ) !== self::answer_text( $saved[ $name ] ?? '' ) ) {
					$has_typing = true;
				}
			}

			$is_next = null !== $next && $next['id'] === $run['id'];

			// A refused answer was not saved, whatever the row held before: it never reads done, and says whether an
			// earlier answer is still saved (1.123.160). The count over the rows goes by what is saved.
			if ( $has_problem ) {
				$state      = 'refused';
				$row_class  = 'wpcpm-proof wpcpm-proof--todo' . ( $is_next ? ' wpcpm-proof--next' : '' );
				$state_word = $had_before ? __( 'Not saved. Your earlier answer is still here.', 'wpcredits-program-manager' ) : __( 'Not saved.', 'wpcredits-program-manager' );
				$mark       = '<span class="wpcpm-proof__mark wpcpm-proof__mark--' . ( $is_next ? 'next' : 'todo' ) . '" aria-hidden="true"></span>';
			} elseif ( 'done' === $state ) {
				$row_class  = 'wpcpm-proof wpcpm-proof--done';
				$state_word = __( 'done', 'wpcredits-program-manager' );
				$mark       = '<span class="wpcpm-proof__mark wpcpm-proof__mark--done" aria-hidden="true"><svg width="11" height="11" viewBox="0 0 12 12" focusable="false"><path d="M2 6.2l2.6 2.6L10 3.4" fill="none" stroke="currentColor" stroke-width="1.8" /></svg></span>';
			} elseif ( ! $theirs ) {
				// The certificate's row before there is a code: nothing in it is the student's to do.
				$state      = 'optional';
				$row_class  = 'wpcpm-proof wpcpm-proof--todo';
				$state_word = __( 'the program fills this in', 'wpcredits-program-manager' );
				$mark       = '<span class="wpcpm-proof__mark wpcpm-proof__mark--todo" aria-hidden="true"></span>';
			} elseif ( $is_next ) {
				$row_class  = 'wpcpm-proof wpcpm-proof--todo wpcpm-proof--next';
				$state_word = __( 'next', 'wpcredits-program-manager' );
				$mark       = '<span class="wpcpm-proof__mark wpcpm-proof__mark--next" aria-hidden="true"></span>';
			} elseif ( 'optional' === $state ) {
				$row_class  = 'wpcpm-proof wpcpm-proof--todo';
				$state_word = __( 'optional', 'wpcredits-program-manager' );
				$mark       = '<span class="wpcpm-proof__mark wpcpm-proof__mark--todo" aria-hidden="true"></span>';
			} else {
				$row_class  = 'wpcpm-proof wpcpm-proof--todo';
				$state_word = __( 'to do', 'wpcredits-program-manager' );
				$mark       = '<span class="wpcpm-proof__mark wpcpm-proof__mark--todo" aria-hidden="true"></span>';
			}

			if ( self::hours_parts() ) {
				$part = WPCPM_UI::inner_open(
					array(
						'title'  => $run['title'],
						'second' => $run['section'],
						'tag'    => $has_problem ? WPCPM_UI::tag( $state_word, 'red' ) : WPCPM_UI::state_tag( $is_next ? 'next' : $state, $state_word ),
						'open'   => $has_problem || $has_typing,
						'id'     => $run['id'],
					)
				);
				echo $part; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared parts escape the title, section and state.
			} else {
				// The old drawing's words, printed only while report-cards is off.
				if ( 'done' === $state || ! $can || ! $theirs ) {
					$action_text  = __( 'View', 'wpcredits-program-manager' );
					$action_class = 'wpcpm-proof__action';
				} else {
					$action_text  = __( 'Answer', 'wpcredits-program-manager' );
					$action_class = $is_next ? 'wpcpm-proof__action wpcpm-proof__action--next' : 'wpcpm-proof__action';
				}

				printf(
					'<details class="%1$s" id="%3$s"%2$s>',
					esc_attr( $row_class ),
					$has_problem || $has_typing ? ' open' : '',
					esc_attr( $run['id'] )
				);
				echo '<summary class="wpcpm-proof__summary">';
				echo $mark; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static markup built above.
				printf(
					'<span class="wpcpm-proof__text"><span class="wpcpm-proof__title">%1$s</span><span class="wpcpm-proof__meta">%2$s <span class="wpcpm-proof__sep" aria-hidden="true">&middot;</span> %3$s</span></span>',
					esc_html( $run['title'] ),
					esc_html( $run['section'] ),
					esc_html( $state_word )
				);
				printf(
					'<span class="%1$s">%2$s</span>',
					esc_attr( $action_class ),
					esc_html( $action_text )
				);
				echo '</summary>';
				echo '<div class="wpcpm-proof__body">';
			}

			self::render_field_slice( $slice, $values, $can, $context, false );
			if ( self::hours_parts() ) {
				// The form's own button stands under the last row, far from a row opened at the top. This one saves the same
				// whole form, and is not drawn in a row the student has nothing to fill in, nor on the Track Builder's Preview,
				// which keeps nothing.
				if ( $can && $theirs && empty( $context['preview'] ) ) {
					$part = WPCPM_UI::actions(
						array(
							WPCPM_UI::button(
								array(
									'label' => __( 'Save my report', 'wpcredits-program-manager' ),
									'kind'  => 'secondary',
									'side'  => 'front',
								)
							),
						)
					);
					echo $part; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared parts escape the label.
				}

				echo WPCPM_UI::inner_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static shared markup.
			} else {
				echo '</div>';
				echo '</details>';
			}
		}

		echo '</div>';
	}

	/**
	 * The groups of a report form, each a fieldset of its fields, as the student's page draws them.
	 *
	 * The loop `render_body()` ran in place until 1.106.0, taking what it gathers - the field set,
	 * the values, whether the reader may edit, the images and files context - as arguments, so the
	 * Track Builder's preview can draw a draft through the very same code with empty values and no
	 * student (the design's decision 27). `render_body()` calls it with exactly what it gathered
	 * before, so the live Student Report Card's markup is unchanged.
	 *
	 * @param array $fields     The fields, column name => spec, as `fields()` gives them.
	 * @param array $values     The student's answers, column name => value; empty for a preview.
	 * @param bool  $can        Whether the controls are drawn editable.
	 * @param array $context    `student`, `images` and `files`, as `render_field()` reads them.
	 * @param bool  $with_hours Whether the Total hours group is drawn with the others: only for a
	 *                          record being read, which has no hours box beside it.
	 */
	private static function render_groups( array $fields, array $values, $can, array $context, $with_hours = false ) {
		// Grouped, so the form reads as four short questions rather than twenty boxes. `hours`
		// is skipped where the hours box is drawn instead: in *My course*, beside the course
		// button, by `render_hours()` - one field, posting to this same handler - and in the
		// Track Builder's preview, which draws the same box. A record being read has no box
		// beside it, so there the group is drawn with the rest, read only like them.
		foreach ( self::groups() as $group => $legend ) {
			if ( 'hours' === $group && ! $with_hours ) {
				continue;
			}

			$in_group = array_filter(
				$fields,
				static function ( $spec ) use ( $group ) {
					return isset( $spec['group'] ) && $group === $spec['group'];
				}
			);

			if ( empty( $in_group ) ) {
				continue;
			}

			printf(
				'<fieldset class="wpcpm-report__group wpcpm-report__group--%1$s"><legend>%2$s</legend>',
				esc_attr( $group ),
				esc_html( $legend )
			);

			self::render_field_slice( $in_group, $values, $can, $context, true );

			echo '</fieldset>';
		}
	}

	/**
	 * Register the route that serves one student's report to their mentor.
	 */
	public static function register_route() {
		register_rest_route(
			'wpcpm/v1',
			'/report/(?P<record>[A-Za-z0-9]+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_report' ),
				'permission_callback' => array( __CLASS__, 'rest_permission' ),
				'args'                => array(
					'record' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * Who the current user is to this record's student, for `render_body()`.
	 *
	 * The same three grounds `rest_permission()` accepts, in the same order: a manager, the
	 * mentor whose synced list holds the record, and otherwise the institution whose claim
	 * let the request through. Never `own`: the REST route is not how a student reads their
	 * own card.
	 *
	 * Once the site keeps the record the grounds are `rest_permission()`'s there: a mentor is the enrollment's own, by
	 * an active mentor record.
	 *
	 * @param string $record Students Reports record ID; in site mode an enrollment's key.
	 * @return string `manager`, `mentor` or `institution`.
	 */
	public static function audience_for( $record ) {
		if ( current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			return 'manager';
		}

		if ( self::on_site() ) {
			$enrollment = self::route_enrollment( $record );

			return null !== $enrollment && self::mentor_reads( $enrollment ) ? 'mentor' : 'institution';
		}

		foreach ( WPCPM_Mentors_Dashboard::get_mentees( get_current_user_id() ) as $mentee ) {
			if ( isset( $mentee['record_id'] ) && (string) $mentee['record_id'] === (string) $record ) {
				return 'mentor';
			}
		}

		return 'institution';
	}

	/**
	 * The card's fields with everything an institution is not shown removed.
	 *
	 * Every field of type `email`, and every question flagged `hide_from_institution` (1.101.0):
	 * the flag is how a question stays off this view, and the three alumni-program answers of the
	 * Developer and Designer Tracks carry it in their definitions. They are the student's
	 * arrangement with the program for after the course, not part of what a school sent them to do.
	 * The flag is the whole rule, with no list of names behind it since the hand-written forms were
	 * removed (the Track Builder design's section 10). Public so the suite can hold the forms to the
	 * promise.
	 *
	 * @param array $fields Field specs, keyed by Airtable column name.
	 * @return array The same array with those fields removed.
	 */
	public static function for_institution( array $fields ) {
		$out = array();

		foreach ( $fields as $name => $spec ) {
			if ( isset( $spec['type'] ) && 'email' === $spec['type'] ) {
				continue;
			}

			if ( ! empty( $spec['hide_from_institution'] ) ) {
				continue;
			}

			$out[ $name ] = $spec;
		}

		return $out;
	}

	/**
	 * Who may read a report over the route.
	 *
	 * A program manager may read any; a mentor may read the students assigned to them and nobody
	 * else. **The mentee list is the authority**, not the request: it is the same list their page
	 * is drawn from, so a record they were never given cannot be asked for by editing a URL.
	 *
	 * **The third audience is an institution**, since the Institutions module: a member reading
	 * the card of a student on their own roster, from the detail view, which ships the same
	 * disclosure the mentor's card does and fetches it from this route. That branch owns none of
	 * the decision - `WPCPM_Institution_Roster::claim()` makes it, against the live Students row
	 * and its `Educational Institutions` link, because a record ID arriving in a URL is not
	 * evidence of anything. It is tried last of the three: a manager and a mentor are answered
	 * from what the site already holds, and `claim()` may spend an Airtable request.
	 *
	 * **A refusal is `false` and never the `WP_Error`.** One route, three audiences: a mentor who
	 * is not this student's mentor already gets core's one answer, and a member who gets a
	 * different one - with a code naming this module - could tell from the outside which
	 * question the site asked about them. The fence's one refusal message belongs where the
	 * fence puts it, in what `claim()` returns to the paths that render it. Every `WP_Error` is
	 * a no, an unreadable Airtable included: a route that opened when the base was down would
	 * be a fence that fails open on the one day nothing can check it.
	 *
	 * **Once the site keeps the record the key names an enrollment** (its key, or an old Airtable ID it came from), and
	 * only `WPCPM_People_Keys::is_enrollment_key()` takes it: a mentor's key, or anything else, opens nothing. A mentor
	 * reads it only as that enrollment's own mentor, by an active mentor record whose key is the enrollment's `mentor`,
	 * so a mentor of an earlier track reads the track they mentored and nothing else. A school's member is let
	 * through by `claim()` and then only while the enrollment's institution is the member's own: a claim made on an
	 * old Students ID never reaches an enrollment another school holds now.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return bool
	 */
	public static function rest_permission( $request ) {
		if ( ! is_user_logged_in() ) {
			return false;
		}

		if ( current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			return true;
		}

		if ( self::on_site() ) {
			return self::site_permission( (string) $request['record'] );
		}

		$record = (string) $request['record'];

		foreach ( WPCPM_Mentors_Dashboard::get_mentees( get_current_user_id() ) as $mentee ) {
			if ( isset( $mentee['record_id'] ) && (string) $mentee['record_id'] === $record ) {
				return true;
			}
		}

		// Guarded, not assumed: this route is a mentor's every working day, and it must not
		// depend on the Institutions module's files having been loaded to answer them.
		if ( class_exists( 'WPCPM_Institution_Roster' ) && class_exists( 'WPCPM_Institution_Policy' ) ) {
			$claim = WPCPM_Institution_Roster::claim( $record, WPCPM_Institution_Policy::ACT_VIEW_REPORT, 'report' );

			if ( ! is_wp_error( $claim ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * `rest_permission()` once the site keeps the record, for anyone but an Administrator: the enrollment's own active
	 * mentor or a mentor with it on their list, else a school's member whose claim passes and whose school holds the
	 * enrollment now. A refusal is false, as before.
	 *
	 * @param string $record  The key asked.
	 * @param bool   $counted Whether a refused claim of a school's member is counted against the day's limit. Not for what
	 *                        a page they could open asks for by itself.
	 * @return bool
	 */
	private static function site_permission( $record, $counted = true ) {
		$enrollment = self::route_enrollment( $record );

		if ( null === $enrollment ) {
			return false;
		}

		if ( self::mentor_reads( $enrollment ) ) {
			return true;
		}

		// Guarded as before; and without the members' class no school is known, so nobody is let in on that ground.
		if ( ! class_exists( 'WPCPM_Institution_Roster' ) || ! class_exists( 'WPCPM_Institution_Policy' ) || ! class_exists( 'WPCPM_Institution_Members' ) ) {
			return false;
		}

		$allowed = $counted
			? ! is_wp_error( WPCPM_Institution_Roster::claim( trim( $record ), WPCPM_Institution_Policy::ACT_VIEW_REPORT, 'report' ) )
			: WPCPM_Institution_Roster::allows( trim( $record ), WPCPM_Institution_Policy::ACT_VIEW_REPORT, 'report' );

		if ( ! $allowed ) {
			return false;
		}

		$school = trim( (string) WPCPM_Institution_Members::institution_of( get_current_user_id() ) );
		$holds  = is_scalar( $enrollment['institution'] ) ? trim( (string) $enrollment['institution'] ) : '';

		return '' !== $school && $school === $holds;
	}

	/**
	 * Whether the signed-in account reads one question of an enrollment's report, once the site keeps the record: the
	 * student and an Administrator on the card, and the enrollment's mentor and a member of its institution in the
	 * report the route draws for them, an institution without the questions it is not shown (`for_institution()`). What
	 * the report links, a screenshot, is handed over on this answer: so of a student who has an account here, as the
	 * report is drawn for no other, and of a question their track asks. A page asks for its pictures by itself, one
	 * request each, so what is refused here is not counted against a school's member, unlike a refused claim; its
	 * address, which holds a nonce made for this one question, cannot be used to try other students' keys.
	 *
	 * @param array  $enrollment An enrollment, as `WPCPM_People::enrollment()` answers it.
	 * @param string $column     The question's column.
	 * @return bool
	 */
	public static function may_read_question( array $enrollment, $column ): bool {
		$student = WPCPM_People::user_for_key( $enrollment['key'], WPCPM_People::SOURCE_RECORD );
		$fields  = self::fields( is_string( $enrollment['track'] ) ? trim( $enrollment['track'] ) : '' );

		// Drawn for nobody (`site_report()`), or asked by no question of the track.
		if ( ! $student instanceof WP_User || ! is_user_logged_in() || ! isset( $fields[ $column ] ) ) {
			return false;
		}

		if ( self::user_can_edit( $student->ID ) || self::mentor_reads( $enrollment ) ) {
			return true;
		}

		return self::site_permission( (string) $enrollment['key'], false ) && isset( self::for_institution( $fields )[ $column ] );
	}

	/**
	 * The enrollment the route's key names once the site keeps the record: the key trimmed, taken only as an
	 * enrollment key, found by its key or an old Airtable ID it came from (`WPCPM_People::enrollment()`); null for
	 * anything else, a mentor's key among it.
	 *
	 * @param string $record The key asked.
	 * @return array|null
	 */
	private static function route_enrollment( $record ) {
		$key = trim( (string) $record );

		if ( ! class_exists( 'WPCPM_People_Keys' ) || ! WPCPM_People_Keys::is_enrollment_key( $key ) ) {
			return null;
		}

		return WPCPM_People::enrollment( $key, WPCPM_People::SOURCE_RECORD );
	}

	/**
	 * Whether the current account reads an enrollment as its mentor: its own active mentor record's key is the
	 * enrollment's `mentor`, and nothing else. A mentor's list holds exactly the enrollments whose mentor is the active
	 * record's key, so it would let in nobody this does not; it is not asked, so no change to the list can open another
	 * student's report.
	 *
	 * @param array $enrollment An enrollment, as `WPCPM_People::enrollment()` answers it.
	 * @return bool
	 */
	private static function mentor_reads( array $enrollment ) {
		$viewer  = get_current_user_id();
		$post_id = $viewer > 0 ? WPCPM_Mentor_Records::for_user( $viewer ) : 0;
		$mentor  = $post_id > 0 ? WPCPM_Mentor_Records::get( $post_id ) : null;
		$own     = is_scalar( $enrollment['mentor'] ) ? trim( (string) $enrollment['mentor'] ) : '';

		return null !== $mentor && ! $mentor['removed'] && WPCPM_Mentor_Records::ACTIVE === $mentor['state'] && '' !== $own && $own === $mentor['key'];
	}

	/**
	 * One student's report, rendered read only.
	 *
	 * Served on demand rather than with the page: reading a report costs an Airtable request, and
	 * a mentor with sixty students would pay for sixty of them to look at one.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response
	 */
	public static function rest_report( $request ) {
		// Once the site keeps the record, the enrollment the key names, for the account that is its author.
		if ( self::on_site() ) {
			return self::site_report( (string) $request['record'] );
		}

		$record  = (string) $request['record'];
		$student = WPCPM_Students_Sync::user_for_record( $record );

		if ( ! $student instanceof WP_User ) {
			return self::no_account();
		}

		$program = WPCPM_Students_Sync::get_program( $student->ID );

		ob_start();
		// Read only for everyone, including a program manager: this route exists to show a mentor
		// the report their student wrote, and the answers are the student's to give. Who is
		// reading decides what is drawn: a manager or the student's own mentor sees the card
		// whole, and anybody else the permission callback let through is an institution.
		self::render_body( $student, $program, true, self::audience_for( $record ) );

		return new WP_REST_Response( array( 'html' => ob_get_clean() ), 200 );
	}

	/**
	 * `rest_report()` once the site keeps the record: the enrollment the key names (`route_enrollment()`), drawn read
	 * only with its own track's questions, its answers, its pictures and its code, for the account that is its author
	 * (`WPCPM_People::user_for_key()`). A key that names no enrollment, a mentor's among them, or an enrollment held by
	 * no account draws no student.
	 *
	 * @param string $record The key asked.
	 * @return WP_REST_Response
	 */
	private static function site_report( $record ) {
		$enrollment = self::route_enrollment( $record );
		$student    = null !== $enrollment ? WPCPM_People::user_for_key( $enrollment['key'], WPCPM_People::SOURCE_RECORD ) : null;

		if ( ! $student instanceof WP_User ) {
			return self::no_account();
		}

		ob_start();
		self::render_body( $student, WPCPM_Students_Sync::get_program( $student->ID ), true, self::audience_for( $record ), (string) $enrollment['key'] );

		return new WP_REST_Response( array( 'html' => ob_get_clean() ), 200 );
	}

	/**
	 * The route's answer for a key whose student has no account here.
	 *
	 * @return WP_REST_Response
	 */
	private static function no_account() {
		return new WP_REST_Response(
			array( 'html' => '<p class="wpcpm-report__error">' . esc_html__( 'That student has no account on this site yet, so there is no report to show.', 'wpcredits-program-manager' ) . '</p>' ),
			200
		);
	}

	/**
	 * What the hours box is drawn from: the record, the track's fields and the values read, or null where the box is not
	 * drawn (an earlier enrollment is opened, no record, the track has no `Hours` question, or the values could not be read).
	 *
	 * @param WP_User $student The student whose report this is.
	 * @param array   $program Their cached program row.
	 * @return array{record:string,fields:array,values:array}|null
	 */
	private static function hours_box( WP_User $student, array $program ) {
		// In site mode the box reads the enrollment the card draws, as the form does, and is not drawn while an earlier
		// enrollment is opened: that one is a record to read, its hours among its answers.
		if ( self::on_site() ) {
			$record = self::enrollment_key( $student->ID );

			if ( self::shown_of( $student->ID, $record ) !== $record ) {
				return null;
			}
		} else {
			$record = isset( $program['record_id'] ) ? (string) $program['record_id'] : '';
		}

		if ( '' === $record ) {
			return null;
		}

		$fields = self::fields( self::track_of( $program, $student->ID ) );

		if ( ! isset( $fields['Hours'] ) ) {
			return null;
		}

		$values = self::values( $record );

		// A failure is left to the form below, which says so properly. Showing an empty box here
		// would read as "you have logged nothing", which is a different and alarming statement.
		if ( is_wp_error( $values ) ) {
			return null;
		}

		return array(
			'record' => $record,
			'fields' => $fields,
			'values' => $values,
		);
	}

	/**
	 * Whether `render_hours()` would draw the box and the record's Hours is empty or 0.
	 *
	 * @param WP_User $student The student whose report this is.
	 * @param array   $program Their cached program row.
	 * @return bool
	 */
	public static function hours_unlogged( WP_User $student, array $program ): bool {
		$box = self::hours_box( $student, $program );

		if ( null === $box ) {
			return false;
		}

		$hours = isset( $box['values']['Hours'] ) ? $box['values']['Hours'] : '';

		return is_scalar( $hours ) && ( '' === trim( (string) $hours ) || 0.0 === (float) $hours );
	}

	/**
	 * The hours box, for *My course* rather than for the form.
	 *
	 * The one number a student updates most often, and the only one they update without having
	 * anything else to report - so it sits beside the course button rather than behind a
	 * disclosure with twenty other questions.
	 *
	 * Its own `<form>`, posting to the same handler with the same nonce. Two forms, one field
	 * each way: the handler walks the posted keys and ignores what it was not sent, so nothing
	 * here can clear an answer given in the other one.
	 *
	 * @param WP_User $student The student whose report this is.
	 * @param array   $program Their cached program row.
	 */
	public static function render_hours( WP_User $student, array $program ) {
		$box = self::hours_box( $student, $program );

		if ( null === $box ) {
			return;
		}

		$fields = $box['fields'];
		$values = $box['values'];

		$can = self::user_can_edit( $student->ID );

		printf(
			'<form class="wpcpm-hours" method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s">',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Saving…', 'wpcredits-program-manager' )
		);

		wp_nonce_field( self::ACTION_SAVE . '_' . (int) $student->ID );
		printf( '<input type="hidden" name="action" value="%s" />', esc_attr( self::ACTION_SAVE ) );
		printf( '<input type="hidden" name="student" value="%d" />', (int) $student->ID );
		printf( '<input type="hidden" name="wpcpm_from" value="%s" />', esc_attr( self::FROM_HOURS ) );

		// The outcome of a save made here, said here rather than at the form, and the count drawn
		// as typed when it was refused (1.123.58, CARD-08).
		$problem = '';

		$own = self::record_of( $student->ID );

		if ( $can && self::FROM_HOURS === self::from_for( $own, $can ) ) {
			// Read under the record the handler keeps under, which can differ from the program
			// row's copy.
			$kept    = self::kept_drawn( $own );
			$key     = self::key( 'Hours' );
			$problem = isset( $kept['problems'][ $key ] ) && is_string( $kept['problems'][ $key ] ) ? $kept['problems'][ $key ] : '';

			if ( array_key_exists( $key, $kept['values'] ) ) {
				$values['Hours'] = $kept['values'][ $key ];
			}

			$outcome = self::message( self::status_for( $own, $can ) );

			if ( '' !== $problem ) {
				$outcome = array( 'error', $problem );
			} elseif ( 'report-refused' === self::status() ) {
				// The form below is drawn from the record here, so the box says where the count is.
				$outcome = array( 'error', __( 'Airtable did not take your hours. They are still in the box: save them again in a moment.', 'wpcredits-program-manager' ) );
			} elseif ( 'report-site-refused' === self::status() ) {
				// The site's own record did not take the count, the person's lock held or a write refused.
				$outcome = array( 'error', __( 'Your hours were not saved just now. They are still in the box: save them again in a moment.', 'wpcredits-program-manager' ) );
			} elseif ( isset( $outcome[0] ) && 'success' === $outcome[0] ) {
				$outcome = array( 'success', __( 'Hours saved.', 'wpcredits-program-manager' ) );
			}

			if ( ! empty( $outcome ) ) {
				$said = WPCPM_Dashboard_Card::message( $outcome[0], $outcome[1], 'wpcpm-hours__message' );

				// A refused count's input names this paragraph as what describes it.
				if ( '' !== $problem ) {
					$said = preg_replace( '/^<p /', '<p id="' . esc_attr( self::HOURS_MESSAGE_ID ) . '" ', $said, 1 );
				}

				echo $said; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WPCPM_Dashboard_Card::message() escapes what it prints; the id is escaped here.
			}
		}

		// Drawn here rather than through `render_field()`. That renders one `<p>` holding label,
		// input and hint, which leaves the Save button an outsider beside all three - the label
		// above it, the hint below, and nothing lining up with anything. This is a box and a
		// button on one line, with the label over them and the hint under: three rows, one column,
		// left aligned.
		$spec  = $fields['Hours'];
		$value = isset( $values['Hours'] ) ? $values['Hours'] : '';
		self::render_hours_field( $spec, $value, $can, true, '' !== $problem, '' !== $problem ? self::HOURS_MESSAGE_ID : '' );
		echo '</form>';
	}

	/**
	 * Whether the hours box draws on the shared parts.
	 *
	 * @return bool
	 */
	private static function hours_parts(): bool {
		return class_exists( 'WPCPM_UI', false ) && WPCPM_UI::on() && 'report-cards' === WPCPM_UI::surface();
	}

	/**
	 * The hours box's label, input and hint, as the student's page draws them.
	 *
	 * Split out of `render_hours()` in 1.106.0 for the same reason the groups were: the Track
	 * Builder's preview draws the hours question through the same code, with no value, no form and
	 * no Save button (the design's decision 27). `render_hours()` passes exactly what it drew before.
	 *
	 * @param array  $spec        The `Hours` question.
	 * @param mixed  $value       The student's hours; empty for a preview.
	 * @param bool   $can         Whether the input is drawn editable.
	 * @param bool   $with_button Whether the Save button follows the input, which needs the form.
	 * @param bool   $refused     Whether the count was refused, which marks the input (1.123.58).
	 * @param string $problem_id  The id of the paragraph saying why, named first by the input's
	 *                            `aria-describedby`; '' for none.
	 */
	private static function render_hours_field( array $spec, $value, $can, $with_button, $refused = false, $problem_id = '' ) {
		$id = 'wpcpm-report-' . self::key( 'Hours' );

		// Same id scheme as render_field(), so a screen reader hears this box described the same
		// way as every other control on the card (phase two of the type review, 1.94.6).
		$hint_id = $id . '-hint';
		$hint    = isset( $spec['help'] ) ? trim( (string) $spec['help'] ) : '';

		// Said by the plugin wherever the count can be typed, after the track's own help: each track keeps its own copy
		// of that help, and a week's hours typed here would take the place of the whole total.
		if ( $can ) {
			$hint = trim( $hint . ' ' . __( 'Type your new total, not only this week\'s hours.', 'wpcredits-program-manager' ) );
		}

		if ( self::hours_parts() ) {
			$field = WPCPM_UI::field(
				array(
					'id'       => $id,
					'name'     => 'report[' . self::key( 'Hours' ) . ']',
					'label'    => isset( $spec['label'] ) ? (string) $spec['label'] : '',
					'type'     => self::number_box_type( $value ),
					'value'    => is_scalar( $value ) ? (string) $value : '',
					'disabled' => ! $can,
					'hint'     => $hint,
					'attrs'    => array(
						'step'      => isset( $spec['step'] ) ? $spec['step'] : 'any',
						'min'       => isset( $spec['min'] ) ? (string) $spec['min'] : '',
						'max'       => isset( $spec['max'] ) ? (string) $spec['max'] : '',
						'inputmode' => 'numeric',
					),
				)
			);

			if ( $refused ) {
				// Keep the hours outcome paragraph as the input's first accessible description.
				$field = (string) preg_replace( '/ aria-describedby="[^"]*"/', '', $field, 1 );
				$field = (string) preg_replace(
					'/<input /',
					'<input aria-invalid="true"' . self::described_by( array( $problem_id, '' === $hint ? '' : $hint_id ) ) . ' ',
					$field,
					1
				);
			}

			echo $field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared field escapes its values; description ids are escaped by described_by().

			if ( $can && $with_button ) {
				$actions = WPCPM_UI::actions(
					array(
						WPCPM_UI::button(
							array(
								'label' => __( 'Save hours', 'wpcredits-program-manager' ),
								'kind'  => 'secondary',
								'side'  => 'front',
							)
						),
					)
				);
				echo $actions; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared parts escape the button label.
			}

			return;
		}

		printf(
			'<label class="wpcpm-hours__label" for="%1$s">%2$s</label>',
			esc_attr( $id ),
			esc_html( isset( $spec['label'] ) ? (string) $spec['label'] : '' )
		);

		echo '<span class="wpcpm-hours__entry">';

		printf(
			'<input type="%10$s" id="%1$s" name="report[%2$s]" value="%3$s" step="%4$s" min="%5$s" max="%6$s" inputmode="numeric"%7$s%8$s%9$s />',
			esc_attr( $id ),
			esc_attr( self::key( 'Hours' ) ),
			esc_attr( is_scalar( $value ) ? (string) $value : '' ),
			esc_attr( isset( $spec['step'] ) ? $spec['step'] : 'any' ),
			esc_attr( isset( $spec['min'] ) ? (string) $spec['min'] : '' ),
			esc_attr( isset( $spec['max'] ) ? (string) $spec['max'] : '' ),
			$can ? '' : ' disabled="disabled"',
			self::described_by( array( $problem_id, '' === $hint ? '' : $hint_id ) ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by described_by(), which escapes.
			$refused ? ' aria-invalid="true"' : '',
			esc_attr( self::number_box_type( $value ) )
		);

		if ( $can && $with_button ) {
			printf(
				'<button type="submit" class="wpcpm-button">%s</button>',
				esc_html__( 'Save hours', 'wpcredits-program-manager' )
			);
		}

		echo '</span>';

		if ( '' !== $hint ) {
			printf( '<span class="wpcpm-field__hint" id="%1$s">%2$s</span>', esc_attr( $hint_id ), esc_html( $hint ) );
		}
	}

	/**
	 * A form drawn from a field set alone: the Track Builder's preview of a draft.
	 *
	 * The same code the student's page runs - `render_hours_field()` for the hours box, then
	 * `render_groups()` for the four groups - with empty values, the controls enabled as a student
	 * sees them, and a context holding no student, no pictures and no files, so the image control
	 * shows its upload box and no picture. Nothing here is a form: no action, no nonce, no Save
	 * button, and the wrappers are the form's classes on `div`s, so the report stylesheet applies.
	 * It takes a field set, never a definition: the Track Builder compiles the draft first, the way
	 * `compile()` does, and this class learns nothing about definitions (the design's decisions
	 * 3.4 and 27).
	 *
	 * The hours box sits where the student's page puts it, so the preview takes the track's course
	 * (TRACKS-3): with one, the button that opens it and then the box, in the columns My course
	 * draws them in; with none, the box alone, as the section of its own that
	 * `WPCPM_Students_Dashboard::render_links()` draws for a track with no course.
	 *
	 * The track's partnership line follows them, where the student's page draws it: after the
	 * course columns, after the box alone, or on its own, before the report in each case.
	 *
	 * @param array  $fields   The fields, column name => spec, as `compile_fields()` gives them.
	 * @param string $course   The track's Learn course link; empty for a track with none.
	 * @param string $partners The partnership line, as `WPCPM_Track_Partners::render_line()` builds
	 *                         it; empty for none.
	 */
	public static function render_preview( array $fields, $course = '', $partners = '' ) {
		$context = array(
			'student' => 0,
			'images'  => array(),
			'files'   => array(),
			'rows'    => array(),
		);
		$course  = (string) $course;

		// The rows that read optional on the student's page, by the question each starts with. Preview draws no rows, so
		// the word stands at the row's heading, or at the label of a question that is a row by itself.
		foreach ( self::proof_runs( $fields, false ) as $run ) {
			if ( 'optional' === self::proof_state( $run['names'], $fields, array(), array() ) ) {
				$context['rows'][ $run['names'][0] ] = true;
			}
		}

		echo '<div class="wpcpm-report__body wpcpm-report__body--preview">';

		if ( '' !== $course ) {
			echo '<div class="wpcpm-student__course-cols">';
			WPCPM_Students_Dashboard::render_course_button( $course );
		}

		if ( isset( $fields['Hours'] ) && is_array( $fields['Hours'] ) ) {
			echo '<div class="wpcpm-hours">';
			self::render_hours_field( $fields['Hours'], '', true, false );
			echo '</div>';
		}

		if ( '' !== $course ) {
			echo '</div>';
		}

		echo (string) $partners; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by WPCPM_Track_Partners::render_line(), which escapes every value it prints.

		echo '<div class="wpcpm-report">';
		self::render_groups( $fields, array(), true, $context );
		echo '</div>';
		echo '</div>';
	}

	/**
	 * The rows of the Report form for a student who has answered nothing: the Track Builder's Preview on the Administrator
	 * Dashboard.
	 *
	 * The student's page draws its rows by the same call and on the same surface (`render_body()`), so the two are the same
	 * markup. What is around them there is not here: no form, no key of one, no Save.
	 *
	 * @param array $fields The fields, column name => spec, as `compile_fields()` gives them.
	 */
	public static function render_rows_preview( array $fields ): void {
		$context = array(
			'student' => 0,
			'images'  => array(),
			'files'   => array(),
			'preview' => true,
		);

		WPCPM_UI::enter( 'report-cards' );
		echo '<div class="wpcpm-report__body"><div class="wpcpm-report">';
		self::render_proofs( $fields, array(), true, $context, false );
		echo '</div></div>';
		WPCPM_UI::leave();
	}

	/**
	 * What My programs has of a track for a student: the way to its course, the hours box with nothing in it and no Save,
	 * and its partners, in the order `WPCPM_Students_Dashboard::render_links()` draws them. For Preview, as the rows are.
	 *
	 * @param array  $fields   The fields, column name => spec, as `compile_fields()` gives them.
	 * @param string $course   The track's Learn course link; empty for a track with none.
	 * @param string $partners The partnership line, as `WPCPM_Track_Partners::render_line()` builds it; empty for none.
	 */
	public static function render_program_preview( array $fields, string $course, string $partners ): void {
		$open = array(
			'label'  => __( 'Open your course', 'wpcredits-program-manager' ),
			'href'   => $course,
			'target' => '_blank',
			'rel'    => 'noopener noreferrer',
			'side'   => 'front',
		);

		WPCPM_UI::enter( 'report-cards' );
		echo '' === $course ? '' : '<div class="wpcpm-student__course-cols">' . WPCPM_UI::actions( array( WPCPM_UI::button( $open ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.

		if ( isset( $fields['Hours'] ) && is_array( $fields['Hours'] ) ) {
			echo '<div class="wpcpm-hours">';
			self::render_hours_field( $fields['Hours'], '', true, false );
			echo '</div>';
		}

		echo '' === $course ? '' : '</div>';
		echo $partners; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by WPCPM_Track_Partners::render_line(), which escapes every value it prints.
		WPCPM_UI::leave();
	}

	/**
	 * The word Optional as Preview draws it, beside a heading or a label, in the look of Required.
	 *
	 * @return string Escaped markup.
	 */
	private static function optional_mark(): string {
		return ' <span class="wpcpm-field__required">' . esc_html__( 'Optional', 'wpcredits-program-manager' ) . '</span>';
	}

	/**
	 * One field.
	 *
	 * @param string $name    Airtable field name.
	 * @param array  $spec    Field spec.
	 * @param mixed  $value   Its current value.
	 * @param bool   $can     Whether it may be edited.
	 * @param array  $context What the screenshot control needs: `student`, `images`, `files`; and `mark`, the word a
	 *                        question that is not required carries at its label in Preview, escaped.
	 */
	private static function render_field( $name, array $spec, $value, $can, array $context = array() ) {
		$key  = self::key( $name );
		$id   = 'wpcpm-report-' . $key;
		$type = isset( $spec['type'] ) ? $spec['type'] : 'text';

		// A screenshot question while the record is frozen is drawn read-only (`render_body()`).
		if ( 'image' === $type && ! empty( $context['frozen'] ) ) {
			$can = false;
		}

		$dis = $can ? '' : ' disabled="disabled"';

		// Said in the label, not enforced by the browser. A student saves this form again and
		// again while the term runs, and `required` on the box would refuse every save until the
		// course they have not finished yet is graded.
		$required = empty( $spec['required'] )
			? ( $context['mark'] ?? '' )
			: ' <span class="wpcpm-field__required">' . esc_html__( 'Required', 'wpcredits-program-manager' ) . '</span>';

		// A hint is a description of its control, for a screen reader as for the eye: the span
		// gets an id and the control names it. One id scheme for the whole form, so a test can
		// pair every hint with its control (phase two of the type review, 1.94.6).
		$hint_id   = $id . '-hint';
		$described = empty( $spec['help'] ) ? '' : ' aria-describedby="' . esc_attr( $hint_id ) . '"';

		// A refused answer is marked at its control, its sentence read first (1.123.58, CARD-02).
		$problem = isset( $context['problems'][ $key ] ) && is_string( $context['problems'][ $key ] ) ? $context['problems'][ $key ] : '';

		if ( '' !== $problem ) {
			$described = WPCPM_Form_Errors::attrs( $id, $problem, empty( $spec['help'] ) ? '' : $hint_id );
		}

		// Once the site keeps the record, a certificate code's question is drawn from the code kept for the enrollment,
		// read here at the moment it is drawn and only for the enrollment's own account or an Administrator, once its
		// day is recorded (`WPCPM_Certificate_Codes::for_enrollment()`); '' otherwise, so the row reads as unanswered.
		// An answer stored under the column is never drawn in its place.
		if ( ! empty( $spec['read_only'] ) && self::on_site() && self::is_code_column( $name ) ) {
			$value = self::code_for( isset( $context['enrollment'] ) && is_string( $context['enrollment'] ) ? $context['enrollment'] : '' );
		}

		// A reader, not a writer: a mentor or a manager reading somebody else's card never fills
		// it in, and a disabled box said "something is wrong here" while lowering the contrast of
		// what it holds. The team list and the screenshot are the two exceptions: their own
		// renderers read `$can` and draw a reader the tiles and the picture, which a
		// label-and-value row cannot show at all - which is why they are excluded here rather
		// than inside `render_read_only()` itself.
		if ( ! $can && ! in_array( $type, array( 'team', 'image' ), true ) ) {
			self::render_read_only( $id, $spec, $value, $type );
			return;
		}

		// A question the program fills in, such as the certificate code an Airtable automation
		// writes: the same row, on the card of somebody who may edit it, with its help under it and
		// no control, so the form posts nothing for it and `handle_save()` skips it besides. Drawn
		// as a box, it was sent back with every save, empty on a page drawn before the code
		// arrived, and so wiped it (the test of 28 October 2026). The definition allows the flag on
		// the controls this row can show alone (`WPCPM_Track_Definition::READ_ONLY_TYPES`).
		if ( ! empty( $spec['read_only'] ) && ! in_array( $type, array( 'team', 'image' ), true ) ) {
			if ( self::is_code_column( $name ) && is_scalar( $value ) && '' !== trim( (string) $value ) ) {
				$spec['help'] = self::shown_code_help( isset( $spec['help'] ) ? (string) $spec['help'] : '', self::certificate_code_use() );
			}

			self::render_read_only( $id, $spec, $value, $type, true );
			return;
		}

		if ( self::hours_parts() && ! in_array( $type, array( 'team', 'image', 'checkbox' ), true ) ) {
			$options = array( '' => __( 'Choose one', 'wpcredits-program-manager' ) );
			foreach ( isset( $spec['options'] ) ? (array) $spec['options'] : array() as $option ) {
				$options[ (string) $option ] = (string) $option;
			}
			$chosen = is_scalar( $value ) ? (string) $value : '';
			if ( 'select' === $type && self::on_site() && '' !== $chosen && ! isset( $options[ $chosen ] ) ) {
				$options[ $chosen ] = $chosen;
			}
			$attrs = array();
			if ( 'number' === $type ) {
				$attrs = array(
					'step'      => $spec['step'] ?? 'any',
					'min'       => $spec['min'] ?? '',
					'max'       => $spec['max'] ?? '',
					'inputmode' => 'decimal',
				);
			} elseif ( 'email' === $type ) {
				$attrs = array(
					'inputmode'    => 'email',
					'autocomplete' => 'email',
				);
			} elseif ( 'url' === $type ) {
				$attrs = array( 'inputmode' => 'url' );
			} elseif ( in_array( $type, array( 'textarea', 'richtext' ), true ) ) {
				$attrs = array( 'maxlength' => self::MAX_TEXT );
			}
			$html = WPCPM_UI::field(
				array(
					'id'            => $id,
					'name'          => 'report[' . $key . ']',
					'label'         => $spec['label'],
					'type'          => 'number' === $type ? self::number_box_type( $value ) : ( 'richtext' === $type ? 'textarea' : ( 'url' === $type ? 'text' : $type ) ),
					'value'         => $chosen,
					'need'          => ! empty( $spec['required'] ) ? 'required' : ( self::ALUMNI_EMAIL === $name ? 'optional' : '' ),
					'required_attr' => false,
					'hint'          => $spec['help'] ?? '',
					'problem'       => $problem,
					'options'       => $options,
					'rows'          => 'richtext' === $type ? 8 : 4,
					'attrs'         => $attrs,
				)
			);
			if ( ! empty( $spec['mono'] ) ) {
				$html = str_replace( '<textarea ', '<textarea spellcheck="false" ', $html );
				$html = (string) preg_replace( '/(<textarea[^>]*class=")/', '$1wpcpm-report__code ', $html );
			}
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared field escapes every value.
			return;
		}

		if ( self::hours_parts() && 'checkbox' === $type ) {
			printf( '<input type="hidden" name="report[%s]" value="0" />', esc_attr( $key ) );
			$html = WPCPM_UI::choices(
				array(
					'id'      => $id,
					'name'    => 'report[' . $key . ']',
					'options' => array(
						'1' => array(
							'label' => $spec['label'],
							'hint'  => $spec['help'] ?? '',
						),
					),
					'checked' => self::is_ticked( $value ) ? array( '1' ) : array(),
					'need'    => empty( $spec['required'] ) ? '' : 'required',
					'problem' => $problem,
				)
			);
			// Report answers can be saved before every required question is complete.
			echo (string) preg_replace( '/(<input\b[^>]*?) required(?=[ >])/', '$1 aria-required="true"', $html ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared choices escape every value.
			return;
		}

		if ( self::hours_parts() && 'team' === $type ) {
			if ( ! $can ) {
				echo WPCPM_UI::heading( $spec['label'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared heading escapes its text.
			} else {
				$spec['problem'] = $problem;
			}
			self::render_teams( $key, $value, $can, $spec );
			if ( ! $can ) {
				echo WPCPM_Form_Errors::problem( $id, $problem ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared problem escapes its text.
				if ( ! empty( $spec['help'] ) ) {
					echo WPCPM_UI::intro( $spec['help'], '', $hint_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared intro escapes its text.
				}
			}
			return;
		}
		if ( self::hours_parts() && 'image' === $type ) {
			if ( ! $can ) {
				echo WPCPM_UI::heading( $spec['label'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared heading escapes its text.
			}
			self::render_image( $name, $key, $id, $spec, $can, $context );
			if ( ! $can ) {
				echo WPCPM_Form_Errors::problem( $id, $problem ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared problem escapes its text.
				if ( ! empty( $spec['help'] ) ) {
					echo WPCPM_UI::intro( $spec['help'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared intro escapes its text.
				}
			}
			return;
		}

		// A `<div>` for the two controls that hold a block of their own - the checkbox list and
		// the screenshot - and a `<p>` for the rest. **A `<p>` cannot contain a `<fieldset>`**:
		// the parser closes the paragraph the moment one opens, so the list and the hint after it
		// became siblings of the field rather than its children - and, in a grid, separate items.
		// That is what scattered the team block across the row. The screenshot takes the same
		// wrapper for the block layout its own CSS gives it, a column of controls rather than a
		// line of text.
		//
		// A checkbox list also has no single control to point `for` at, so its name is a plain
		// span; the `<fieldset>` inside carries the accessible grouping instead.
		$wrapper = in_array( $type, array( 'team', 'image' ), true ) ? 'div' : 'p';

		// A paragraph cannot hold the paragraph a refused answer's sentence is printed in, so a
		// refused field is a block of its own (1.123.58).
		if ( '' !== $problem ) {
			$wrapper = 'div';
		}

		// A checkbox reads as "[x] Yes, I agree to…", so the box comes first and the label after
		// it. Printing the label above would turn a consent question into a heading with an
		// unlabeled tick under it. The Required mark goes inside that label, after the words, as
		// every other control prints it: without it a consent box marked Required read as optional
		// (TRACKS-6).
		if ( 'checkbox' === $type ) {
			// **The hidden zero is what makes unticking possible.** A cleared checkbox posts
			// nothing at all, and `handle_save()` skips any field the browser did not send - so
			// without this a student could tick the box once and never take it back. It is a
			// consent checkbox, so that is the one direction that must work.
			printf(
				'<%8$s class="wpcpm-field wpcpm-field--checkbox"><input type="hidden" name="report[%2$s]" value="0" /><input type="checkbox" id="%1$s" name="report[%2$s]" value="1"%3$s%4$s%6$s /><label for="%1$s">%5$s%7$s</label>',
				esc_attr( $id ),
				esc_attr( $key ),
				checked( self::is_ticked( $value ), true, false ),
				$dis, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- One of two literals above.
				esc_html( $spec['label'] ),
				$described, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built above from esc_attr() or the empty string.
				$required, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built above from esc_html__() or the empty string.
				esc_attr( $wrapper )
			);

			echo ( '' === $problem ? '' : WPCPM_Form_Errors::problem( $id, $problem ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WPCPM_Form_Errors::problem().

			if ( ! empty( $spec['help'] ) ) {
				printf( '<span class="wpcpm-field__hint" id="%1$s">%2$s</span>', esc_attr( $hint_id ), esc_html( $spec['help'] ) );
			}

			printf( '</%s>', esc_attr( $wrapper ) );

			return;
		}

		printf(
			'<%1$s class="wpcpm-field wpcpm-field--%2$s">%3$s',
			esc_attr( $wrapper ),
			esc_attr( $type ),
			'team' === $type
				? '<span class="wpcpm-field__label">' . esc_html( $spec['label'] ) . $required . '</span>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $required is built above from esc_html__() or the empty string.
				: sprintf( '<label for="%1$s">%2$s%3$s</label>', esc_attr( $id ), esc_html( $spec['label'] ), $required ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- As above.
		);

		if ( 'team' === $type ) {
			self::render_teams( $key, $value, $can, $spec );
		} elseif ( 'image' === $type ) {
			self::render_image( $name, $key, $id, $spec, $can, $context );
		} elseif ( 'select' === $type ) {
			$chosen = is_scalar( $value ) ? (string) $value : '';

			printf(
				'<select id="%1$s" name="report[%2$s]"%3$s%4$s>',
				esc_attr( $id ),
				esc_attr( $key ),
				$dis, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- One of two literals above.
				$described // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built above from esc_attr() or the empty string.
			);

			// An empty first option, so a question nobody has answered yet does not read as
			// having been answered with whichever choice happens to be first. Choosing it back
			// clears the cell, which is the only way to unsay an answer in a select.
			printf( '<option value="">%s</option>', esc_html__( 'Choose one', 'wpcredits-program-manager' ) );

			foreach ( isset( $spec['options'] ) ? (array) $spec['options'] : array() as $option ) {
				printf(
					'<option value="%1$s"%2$s>%3$s</option>',
					esc_attr( $option ),
					selected( $chosen, $option, false ),
					esc_html( $option )
				);
			}

			// Once the site keeps the record, a stored choice the list no longer has (the choices are kept by hand) is
			// an option of its own, selected, so a save that does not touch it posts it back and keeps it.
			if ( '' !== $chosen && self::on_site() && ! in_array( $chosen, array_map( 'strval', isset( $spec['options'] ) ? (array) $spec['options'] : array() ), true ) ) {
				printf(
					'<option value="%1$s"%2$s>%3$s</option>',
					esc_attr( $chosen ),
					selected( $chosen, $chosen, false ),
					esc_html( $chosen )
				);
			}

			echo '</select>';
		} elseif ( 'number' === $type ) {
			printf(
				'<input type="%9$s" id="%1$s" name="report[%2$s]" value="%3$s" step="%4$s" min="%5$s" max="%6$s" inputmode="decimal"%7$s%8$s />',
				esc_attr( $id ),
				esc_attr( $key ),
				esc_attr( is_scalar( $value ) ? (string) $value : '' ),
				esc_attr( isset( $spec['step'] ) ? $spec['step'] : 'any' ),
				esc_attr( isset( $spec['min'] ) ? (string) $spec['min'] : '' ),
				esc_attr( isset( $spec['max'] ) ? (string) $spec['max'] : '' ),
				$dis, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- One of two literals above.
				$described, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built above from esc_attr() or the empty string.
				esc_attr( self::number_box_type( $value ) )
			);
		} elseif ( 'textarea' === $type || 'richtext' === $type ) {
			printf(
				'<textarea id="%1$s" name="report[%2$s]" rows="%3$d" maxlength="%4$d"%5$s%7$s%8$s>%6$s</textarea>',
				esc_attr( $id ),
				esc_attr( $key ),
				'richtext' === $type ? 8 : 4,
				(int) self::MAX_TEXT,
				$dis, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- One of two literals above.
				esc_textarea( is_scalar( $value ) ? (string) $value : '' ),
				$described, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built above from esc_attr() or the empty string.
				// The CSS answer is code: a proportional font misreads its indentation, and a
				// spell checker underlines every property name in it.
				empty( $spec['mono'] ) ? '' : ' class="wpcpm-report__code" spellcheck="false"'
			);
		} elseif ( 'email' === $type ) {
			printf(
				'<input type="email" id="%1$s" name="report[%2$s]" value="%3$s" inputmode="email" autocomplete="email"%4$s%5$s />',
				esc_attr( $id ),
				esc_attr( $key ),
				esc_attr( is_scalar( $value ) ? (string) $value : '' ),
				$dis, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- One of two literals above.
				$described // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built above from esc_attr() or the empty string.
			);
		} else {
			// `type="text"` even for the URLs, for the reason the profile editor gives: `type="url"`
			// refuses a scheme-less address, and Airtable's url columns are full of them - the
			// browser would block the save with a message a student cannot act on.
			// `WPCPM_Field_Value::clean_url()` adds the scheme instead. The web-address keyboard
			// is asked for on a URL box alone: on a single-line answer such as a Slack name it
			// took the space bar away on iPhone (1.122.29).
			$mode = 'url' === $type ? ' inputmode="url"' : '';

			printf(
				'<input type="text" id="%1$s" name="report[%2$s]" value="%3$s"%6$s%4$s%5$s />',
				esc_attr( $id ),
				esc_attr( $key ),
				esc_attr( is_scalar( $value ) ? (string) $value : '' ),
				$dis, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- One of two literals above.
				$described, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built above from esc_attr() or the empty string.
				$mode // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- One of two literals above.
			);
		}

		echo ( '' === $problem ? '' : WPCPM_Form_Errors::problem( $id, $problem ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WPCPM_Form_Errors::problem().

		if ( ! empty( $spec['help'] ) ) {
			printf( '<span class="wpcpm-field__hint" id="%1$s">%2$s</span>', esc_attr( $hint_id ), esc_html( $spec['help'] ) );
		}

		printf( '</%s>', esc_attr( $wrapper ) );
	}

	/**
	 * Whether a column is a certificate code's: its name, leading spaces aside, starts with `WPCPM_People_Fill::CODE_PREFIX`
	 * in any letter case, the fill's rule, so no column is named by a school.
	 *
	 * @param string $name A column name.
	 * @return bool
	 */
	public static function is_code_column( $name ) {
		return class_exists( 'WPCPM_People_Fill' ) && 0 === stripos( ltrim( (string) $name ), WPCPM_People_Fill::CODE_PREFIX );
	}

	/**
	 * The saved answers as the states of the rows read them: a certificate code's question says only whether its row shows
	 * a code to the account drawing the card. The code is in no answer, so read from the answers its row said to do for
	 * good. The code itself is not put here, and an old answer under its column, which is never drawn, does not count.
	 *
	 * @param array  $fields     The form's fields, column name => spec.
	 * @param array  $saved      Saved answers, column name => value.
	 * @param string $enrollment The key of the enrollment drawn, '' while the site does not keep the record.
	 * @return array Column name => value.
	 */
	private static function with_code_state( array $fields, array $saved, string $enrollment ): array {
		if ( ! self::on_site() ) {
			return $saved;
		}

		foreach ( $fields as $name => $spec ) {
			if ( ! empty( $spec['read_only'] ) && self::is_code_column( $name ) ) {
				$saved[ $name ] = '' === self::code_for( $enrollment ) ? '' : '1';
			}
		}

		return $saved;
	}

	/**
	 * The certificate code of an enrollment, in the clear, for the account drawing the card: what
	 * `WPCPM_Certificate_Codes::for_enrollment()` answers for the current account, '' without that class or a key. Kept
	 * nowhere: the caller prints it and lets it go.
	 *
	 * @param string $key The enrollment's key.
	 * @return string
	 */
	private static function code_for( $key ) {
		if ( '' === $key || ! class_exists( 'WPCPM_Certificate_Codes' ) ) {
			return '';
		}

		$enrollment = WPCPM_People::enrollment( $key, WPCPM_People::SOURCE_RECORD );

		return null === $enrollment ? '' : WPCPM_Certificate_Codes::for_enrollment( $enrollment, get_current_user_id() );
	}

	/**
	 * Where a student finds the certificate code they hold, for the row on Overview that leads there; null for none. The
	 * enrollment the card draws comes first, then their earlier tracks. A code whose track's form has no place for it is
	 * passed over, since there would be nothing to open. The code itself is in no answer. Site mode alone: with the
	 * setting off the code is a cell in Airtable, and the Overview does not read it.
	 *
	 * @param int $student_id Student user ID.
	 * @return array{item: string, args: array}|null The id of the code's row in the form, and the address's arguments
	 *                                               that open the form it stands on.
	 */
	public static function code_row( int $student_id ): ?array {
		$drawn = self::enrollment_key( $student_id );

		foreach ( array_unique( array_merge( array( $drawn ), array_column( self::tracks_of( $student_id ), 'key' ) ) ) as $key ) {
			if ( '' === self::code_for( $key ) ) {
				continue;
			}

			foreach ( self::fields( self::track_of( array(), $student_id, $key ) ) as $name => $spec ) {
				if ( ! empty( $spec['read_only'] ) && self::is_code_column( $name ) ) {
					return array(
						'item' => 'wpcpm-report-' . self::key( $name ),
						'args' => $key === $drawn ? array() : array( self::ARG_ENROLLMENT => $key ),
					);
				}
			}
		}

		return null;
	}

	/**
	 * Where a student uses the certificate code, printed under a code that is shown. The sentence is the owner's to give:
	 * while this answers '', nothing is printed.
	 *
	 * @return string One translated sentence, or ''.
	 */
	public static function certificate_code_use(): string {
		return '';
	}

	/**
	 * The help under a certificate code that is shown: where it is used, then the track's own help without the sentence
	 * that says when the code appears, which is no longer true.
	 *
	 * @param string $help The question's help, as the track keeps it.
	 * @param string $uses `certificate_code_use()`.
	 * @return string '' for nothing to print.
	 */
	public static function shown_code_help( string $help, string $uses ): string {
		return trim( $uses . ' ' . trim( str_replace( self::CODE_BEFORE, '', $help ) ) );
	}

	/**
	 * An `aria-describedby` naming the ids given, in order, or '' when none is given.
	 *
	 * @param string[] $ids The ids, '' for none.
	 * @return string
	 */
	private static function described_by( array $ids ) {
		$ids = array_values(
			array_filter(
				array_map( 'strval', $ids ),
				static function ( $value ) {
					return '' !== $value;
				}
			)
		);

		return array() === $ids ? '' : ' aria-describedby="' . esc_attr( implode( ' ', $ids ) ) . '"';
	}

	/**
	 * The type a number box is drawn with: `number`, or `text` for a refused answer that is not a
	 * number, which a number box would show as empty, losing the typing it was kept for (1.123.58).
	 *
	 * @param mixed $value The answer drawn.
	 * @return string
	 */
	private static function number_box_type( $value ) {
		if ( ! is_scalar( $value ) || '' === (string) $value || is_numeric( (string) $value ) ) {
			return 'number';
		}

		return 'text';
	}


	/**
	 * One screenshot question: what is on record, and the two things that can be done to it.
	 *
	 * **The picture shown is always this site's copy, never Airtable's.** The base holds its own
	 * copy of every screenshot, fetched from the Media Library URL the save wrote; the URLs
	 * Airtable hands back for those copies are signed and expire within hours, so a card that
	 * linked one would show a broken picture by the afternoon. When the site has no copy - a file
	 * uploaded in the base by hand, or an account restored without its uploads - the control says
	 * how many files the record holds and offers to replace them, which is everything a student
	 * needs to know and nothing that can rot.
	 *
	 * The count comes from the student's program row, where the students sync leaves it. Reading
	 * it from the live record instead would put the expiring URLs in the renderer's hands, which
	 * is the one place they must not be.
	 *
	 * @param string $name    Airtable field name.
	 * @param string $key     Form key.
	 * @param string $id      Control id.
	 * @param array  $spec    Field spec.
	 * @param bool   $can     Whether it may be changed.
	 * @param array  $context `student` (int), `images` (Airtable field name => a picture, as `images()` answers it), `files` (Airtable field name => int) and, in site mode, `enrollment` (the drawn enrollment's key).
	 */
	private static function render_image( $name, $key, $id, array $spec, $can, array $context ) {
		$student = isset( $context['student'] ) ? (int) $context['student'] : 0;
		$stored  = $context['images'][ $name ] ?? 0;
		$url     = self::picture_address( $stored, $key, $context );
		$held    = isset( $context['files'][ $name ] ) ? (int) $context['files'][ $name ] : 0;

		$parts = self::hours_parts();

		echo $parts ? '<div class="wpcpm-report__image">' : '<span class="wpcpm-report__image">';

		if ( '' !== $url ) {
			$thumb = self::picture_address( $stored, $key, $context, true );

			printf(
				'<a class="wpcpm-report__image-link" href="%1$s" target="_blank" rel="noopener noreferrer"><img class="wpcpm-report__image-thumb" src="%2$s" alt="%3$s" /></a>',
				esc_url( $url ),
				esc_url( '' !== $thumb ? $thumb : $url ),
				// The label says what the picture is; a screen reader reading the file name
				// instead would hear the upload's name, which says nothing.
				esc_attr( $spec['label'] )
			);
		} elseif ( $held > 0 && self::on_site() ) {
			// Once the site keeps the record, the files are on its own record: a stored file that is no picture, or one
			// whose picture is gone from the Media Library.
			printf(
				'<span class="wpcpm-report__image-note">%s</span>',
				esc_html(
					sprintf(
						/* translators: %s: how many files the record holds for this question that the card cannot show. */
						_n( '%s file on record', '%s files on record', $held, 'wpcredits-program-manager' ),
						number_format_i18n( $held )
					)
				)
			);
		} elseif ( $held > 0 ) {
			printf(
				'<span class="wpcpm-report__image-note">%s</span>',
				esc_html(
					sprintf(
						/* translators: %s: how many files the program records hold for this question. */
						_n( '%s file on record in Airtable', '%s files on record in Airtable', $held, 'wpcredits-program-manager' ),
						number_format_i18n( $held )
					)
				)
			);
		} else {
			printf(
				'<span class="wpcpm-report__image-note wpcpm-report__image-note--empty">%s</span>',
				esc_html__( 'No screenshot yet', 'wpcredits-program-manager' )
			);
		}

		if ( ! $can ) {
			echo $parts ? '</div>' : '</span>';

			return;
		}

		echo $parts ? '<div class="wpcpm-report__image-actions">' : '<span class="wpcpm-report__image-actions">';

		if ( '' !== $url ) {
			printf(
				'<span class="wpcpm-report__image-swap">%s</span>',
				esc_html__( 'Replace it by choosing a new file.', 'wpcredits-program-manager' )
			);
		}

		if ( self::hours_parts() ) {
			$part = WPCPM_UI::file(
				array(
					'id'      => $id,
					'name'    => self::FILES_KEY . '[' . $key . ']',
					'label'   => $spec['label'],
					'accept'  => 'image/png,image/jpeg,image/webp',
					'hint'    => $spec['help'] ?? '',
					'need'    => empty( $spec['required'] ) ? '' : 'required',
					'problem' => $context['problems'][ $key ] ?? '',
				)
			);
			echo (string) preg_replace( '/(<input\b[^>]*?) required(?=[ >])/', '$1 aria-required="true"', $part ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared file escapes every value.
		} else {
			printf(
				'<input type="file" id="%1$s" name="%2$s[%3$s]" accept="image/png,image/jpeg,image/webp"%4$s />',
				esc_attr( $id ),
				esc_attr( self::FILES_KEY ),
				esc_attr( $key ),
				empty( $spec['help'] ) ? '' : ' aria-describedby="' . esc_attr( $id . '-hint' ) . '"'
			);
		}

		// Only where this site holds the file. A cell whose only copy is in the base is the
		// program's record of something, and emptying it from here would be the site deciding
		// about a file it never had. Replace is offered instead, and the base's cell is
		// replaced with it.
		//
		// Read off the URL rather than off the map, because the two can disagree: a manager
		// deleting the attachment in wp-admin leaves the map naming a row that is gone, and the
		// question would then say "No screenshot yet" with a Remove button under it. There is
		// nothing there to remove.
		//
		// The button sits inside the report form, so its own form is a sibling printed after
		// it and named by id: a `<form>` inside a `<form>` is markup no browser keeps.
		if ( '' !== $url ) {
			if ( self::hours_parts() ) {
				$button = WPCPM_UI::button(
					array(
						'label' => __( 'Remove', 'wpcredits-program-manager' ),
						'kind'  => 'quiet-danger',
						'side'  => 'front',
						'form'  => 'wpcpm-report-remove-' . $student,
						'name'  => 'field',
						'value' => $key,
					)
				);
				echo $button; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared button escapes every attribute and its label.
			} else {
				printf(
					'<button type="submit" class="wpcpm-report__image-remove" form="wpcpm-report-remove-%1$d" name="field" value="%2$s">%3$s</button>',
					(int) $student,
					esc_attr( $key ),
					esc_html__( 'Remove', 'wpcredits-program-manager' )
				);
			}
		}

		echo $parts ? '</div></div>' : '</span></span>';
	}

	/**
	 * Whether a picture of `images()` can be shown: an attachment that has an address, or a private one whose file the
	 * store still holds.
	 *
	 * @param int|array $picture An attachment ID, or the entry of a picture in the private store.
	 * @return bool
	 */
	private static function picture_held( $picture ): bool {
		if ( is_array( $picture ) ) {
			return WPCPM_Report_Pictures::is_held( $picture );
		}

		return (int) $picture > 0 && '' !== (string) wp_get_attachment_url( (int) $picture );
	}

	/**
	 * Where the card links or draws a picture from: a private one through its handler, which checks who asks, and an
	 * attachment at its own address.
	 *
	 * @param int|array $picture An attachment ID, or the entry of a picture in the private store.
	 * @param string    $key     The question's form key.
	 * @param array     $context As `render_image()` takes it.
	 * @param bool      $small   The small copy rather than the whole picture.
	 * @return string '' when there is nothing to show.
	 */
	private static function picture_address( $picture, $key, array $context, bool $small = false ): string {
		if ( ! self::picture_held( $picture ) ) {
			return '';
		}

		if ( is_array( $picture ) ) {
			return empty( $context['enrollment'] ) ? '' : WPCPM_Report_Pictures::address( $context['enrollment'], $key, $small );
		}

		return (string) ( $small ? wp_get_attachment_image_url( (int) $picture, 'medium' ) : wp_get_attachment_url( (int) $picture ) );
	}

	/**
	 * A field for a reader, not a writer: the label and the value as a row.
	 *
	 * A mentor or a manager reads the card and never fills it in, and a disabled box says
	 * "something is wrong here" while lowering the contrast of what it holds. The row is the
	 * shape the profile table already has (phase two of the type review, 1.94.6).
	 *
	 * **The same row draws a question the program fills in** (`read_only`, 1.123.46) on the card
	 * of somebody who may edit it, with two differences, both for the student it is addressed to.
	 * The help is printed under it, since it is still a question on their own form and its help is
	 * what tells them what to do with the value. And an empty value is left out rather than said:
	 * "Not filled in" would read as something they had left undone, when the value is the program's
	 * to give and simply has not arrived. The hint carries no id, because there is no control for it
	 * to describe.
	 *
	 * @param string $id     Control id, kept as the row's id so links to a field still land.
	 * @param array  $spec   Field spec.
	 * @param mixed  $value  Stored value.
	 * @param string $type   Field type.
	 * @param bool   $filled Whether this is a question the program fills in, drawn on an editable card.
	 */
	private static function render_read_only( $id, array $spec, $value, $type, $filled = false ) {
		$text = is_scalar( $value ) ? trim( (string) $value ) : '';

		if ( 'checkbox' === $type ) {
			$text = self::is_ticked( $value ) ? __( 'Yes', 'wpcredits-program-manager' ) : __( 'No', 'wpcredits-program-manager' );
		}

		if ( '' === $text && $filled ) {
			$html = '';
		} elseif ( '' === $text ) {
			$html = '<span class="wpcpm-field__value wpcpm-field__value--empty">' . esc_html__( 'Not filled in', 'wpcredits-program-manager' ) . '</span>';
		} elseif ( 'url' === $type ) {
			// Airtable's url columns hold schemeless addresses ("example.org/me"), and `esc_url()`
			// alone leaves one relative - a link that stays inside this site instead of leaving it.
			// A stored value that is not a web address ("my site") answers '' from `clean_url()`
			// (1.123.59): it links nothing, because `<a href="">` would point at the page itself.
			$href = WPCPM_Field_Value::clean_url( $text );

			if ( '' === $href ) {
				$html = '<span class="wpcpm-field__value">' . esc_html( $text ) . '</span>';
			} else {
				$html = sprintf( '<span class="wpcpm-field__value"><a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a></span>', esc_url( $href ), esc_html( $text ) );
			}
		} elseif ( 'richtext' === $type ) {
			// The one richtext field holds what the student typed into a textarea, not markup: its
			// paragraphs are newlines, so `wp_kses_post()` alone - which keeps the tags a rich value
			// might carry - would run a multi-paragraph final project report into one block.
			$html = '<span class="wpcpm-field__value">' . nl2br( wp_kses_post( $text ) ) . '</span>';
		} else {
			$html = '<span class="wpcpm-field__value">' . nl2br( esc_html( $text ) ) . '</span>';
		}

		if ( $filled && ! empty( $spec['help'] ) ) {
			$html .= '<span class="wpcpm-field__hint">' . esc_html( $spec['help'] ) . '</span>';
		}

		if ( self::hours_parts() ) {
			echo '<div id="' . esc_attr( $id ) . '">' . WPCPM_UI::heading( $spec['label'] ) . WPCPM_UI::intro( '', '', '', $html ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared heading escapes its label; value HTML is escaped above.
			return;
		}

		printf(
			'<p class="wpcpm-field wpcpm-field--read%5$s wpcpm-field--%1$s" id="%2$s"><span class="wpcpm-field__label">%3$s</span>%4$s</p>',
			esc_attr( $type ),
			esc_attr( $id ),
			esc_html( $spec['label'] ),
			$html, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built above from escaped parts.
			$filled ? ' wpcpm-field--by-program' : ''
		);
	}


	/**
	 * Whether a stored value means a ticked box.
	 *
	 * Airtable sends a checkbox as `true` or omits the field entirely when it is unticked, so an
	 * absent value is a real answer here rather than missing data.
	 *
	 * @param mixed $value Stored value.
	 * @return bool
	 */
	public static function is_ticked( $value ) {
		if ( is_bool( $value ) ) {
			return $value;
		}

		return is_scalar( $value ) && in_array( strtolower( trim( (string) $value ) ), array( '1', 'true', 'yes' ), true );
	}

	/**
	 * The contribution-team checkboxes.
	 *
	 * A list of checkboxes rather than a `<select multiple>`: a student can contribute to more than
	 * one team, every option and every current answer is visible at once, and it is operable on a
	 * phone, where a multi-select is a scrolling trap that hides what is already chosen.
	 *
	 * Matched by **record ID**, not by name. The profile editor had to match on names because the
	 * cached student row keeps the resolved name; this form reads the record from Airtable live, so
	 * a linked-record column arrives as the IDs themselves. Once the site keeps the record, the stored answer is the
	 * teams' names, joined, and those are matched by name.
	 *
	 * @param string $key   Field key.
	 * @param mixed  $value Current value: an array of record IDs, or in site mode the names, joined.
	 * @param bool   $can   Whether it may be edited.
	 * @param array  $spec  Field spec.
	 */
	private static function render_teams( $key, $value, $can, array $spec ) {
		$teams = WPCPM_Contribution_Teams::options();

		if ( empty( $teams ) ) {
			printf(
				'<span class="wpcpm-field__hint">%s</span>',
				self::on_site()
					? esc_html__( 'The list of teams is not available yet.', 'wpcredits-program-manager' )
					: esc_html__( 'The team list has not been read from Airtable yet. Run a sync and this becomes editable.', 'wpcredits-program-manager' )
			);

			if ( self::hours_parts() ) {
				echo WPCPM_Form_Errors::problem( 'wpcpm-report-' . $key, $spec['problem'] ?? '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared problem escapes its text.
			}

			return;
		}

		$selected = array();

		// Names the record keeps that no team of the list holds today (a team renamed or retired since): drawn ticked
		// under the name as stored, so a save that does not touch them keeps them.
		$others = array();

		// The site's record keeps a linked cell as its names, joined (`teams_saved()`), so there a team is matched by
		// name; what a refused save kept is the ticked IDs, as Airtable's cell is, and is matched by ID, with any
		// stored name it carried back.
		if ( is_string( $value ) && self::on_site() ) {
			$stored   = self::stored_teams( $value, $teams );
			$selected = $stored['ids'];
			$others   = $stored['names'];
			$value    = array();
		}

		foreach ( (array) $value as $id ) {
			if ( is_scalar( $id ) && isset( $teams[ (string) $id ] ) ) {
				$selected[] = (string) $id;
			} elseif ( is_string( $id ) && '' !== trim( $id ) && self::on_site() ) {
				$others[] = trim( $id );
			}
		}

		if ( self::hours_parts() && $can ) {
			$base       = 'wpcpm-report-' . $key;
			$field_name = 'report[' . $key . '][]';
			$used_ids   = array();
			$rewritten  = array();

			foreach ( array_keys( $teams ) as $record_id ) {
				$used_ids[ WPCPM_UI::choice_id( $base, (string) $record_id ) ] = true;
			}

			foreach ( array_unique( $others ) as $team_name ) {
				$choice_id = WPCPM_UI::choice_id( $base, $team_name );
				if ( isset( $used_ids[ $choice_id ] ) || $base . '-' === $choice_id || isset( $teams[ $team_name ] ) ) {
					$empty  = $base . '-' === $choice_id;
					$prefix = $empty ? 'other' : substr( $choice_id, strlen( $base ) + 1 );
					$number = $empty ? 1 : 2;
					do {
						$option_key = $prefix . '-' . $number;
						$choice_id  = WPCPM_UI::choice_id( $base, $option_key );
						++$number;
					} while ( isset( $used_ids[ $choice_id ] ) || isset( $teams[ $option_key ] ) );
					$rewritten[ $choice_id ] = array( $option_key, $team_name );
				} else {
					$option_key = $team_name;
				}
				$used_ids[ $choice_id ] = true;
				$teams[ $option_key ]   = $team_name;
				$selected[]             = $option_key;
			}

			$part = WPCPM_UI::choices(
				array(
					'id'            => $base,
					'name'          => $field_name,
					'legend'        => $spec['label'],
					'options'       => $teams,
					'checked'       => $selected,
					'hint'          => $spec['help'] ?? '',
					'need'          => empty( $spec['required'] ) ? '' : 'required',
					'group_problem' => $spec['problem'] ?? '',
				)
			);
			foreach ( $rewritten as $choice_id => $pair ) {
				$part = str_replace(
					' id="' . esc_attr( $choice_id ) . '" name="' . esc_attr( $field_name ) . '" value="' . esc_attr( $pair[0] ) . '"',
					' id="' . esc_attr( $choice_id ) . '" name="' . esc_attr( $field_name ) . '" value="' . esc_attr( $pair[1] ) . '"',
					$part
				);
			}
			echo $part; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared choices and esc_attr() escape every value.
			printf( '<input type="hidden" name="report[%s][]" value="" />', esc_attr( $key ) );
			return;
		}

		// Same id scheme as a single control: the fieldset stands in for one, so its hint points
		// at it the same way (phase two of the type review, 1.94.6).
		printf(
			'<fieldset class="wpcpm-report__teams"%1$s><legend class="screen-reader-text">%2$s</legend>',
			empty( $spec['help'] ) ? '' : ' aria-describedby="' . esc_attr( 'wpcpm-report-' . $key . '-hint' ) . '"',
			esc_html( $spec['label'] )
		);

		foreach ( $teams as $record_id => $team_name ) {
			printf(
				// The team's own icon, the same one the student's card and the mentor's table
				// show for it, so a team is recognizable here by the mark rather than only by
				// reading the name. `label_icon()` escapes what it builds and is decorative -
				// `aria-hidden` - because the name beside it already says which team this is.
				'<label class="wpcpm-report__check"><input type="checkbox" name="report[%1$s][]" value="%2$s"%3$s%4$s />%5$s <span>%6$s</span></label>',
				esc_attr( $key ),
				esc_attr( $record_id ),
				in_array( (string) $record_id, $selected, true ) ? ' checked="checked"' : '',
				$can ? '' : ' disabled="disabled"',
				WPCPM_Contribution_Teams::label_icon( $team_name ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- One escaped <span> built by label_icon().
				esc_html( $team_name )
			);
		}

		foreach ( array_unique( $others ) as $team_name ) {
			printf(
				'<label class="wpcpm-report__check"><input type="checkbox" name="report[%1$s][]" value="%2$s" checked="checked"%3$s />%4$s <span>%5$s</span></label>',
				esc_attr( $key ),
				esc_attr( $team_name ),
				$can ? '' : ' disabled="disabled"',
				WPCPM_Contribution_Teams::label_icon( $team_name ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- One escaped <span> built by label_icon().
				esc_html( $team_name )
			);
		}

		// Unchecking every box posts nothing at all for `report[team]`, and the save loop skips a
		// key it was not sent - so clearing the last team would silently do nothing. This empty
		// value is always posted, so the array always arrives.
		//
		// Only where there is something to post to. In a read-only view it is the one control left
		// that could still carry a value, and a field nobody may change should not be in the markup
		// at all.
		if ( $can ) {
			printf( '<input type="hidden" name="report[%s][]" value="" />', esc_attr( $key ) );
		}

		echo '</fieldset>';
	}

	/**
	 * The outcome of the last save, if there is one: while the record is frozen, the freeze's sentence at every drawing
	 * of what it kept.
	 *
	 * @param string $record The student's record.
	 * @param bool   $can    Whether the reader may save the form.
	 */
	private static function render_message( $record = '', $can = false ) {
		$message = self::message( self::status_for( $record, $can ) );

		if ( empty( $message ) ) {
			return;
		}

		// Every error-toned outcome is an alert focused on load, as the hours box prints its own: Airtable's
		// refusal since the fix wave of 1.123.58, and the rest since its trial (T12). A success is a status.
		if ( 'error' === $message[0] ) {
			$said = WPCPM_Dashboard_Card::message( 'error', $message[1], 'wpcpm-calls__message' );

			// A save the site's own record did not take is drawn as the hours box draws its refusal, a red, rule-marked
			// alert, so it is not missed at the top of a long form.
			if ( 'report-site-refused' === self::status_for( $record, $can ) ) {
				$said = preg_replace( '/^<p class="/', '<p class="wpcpm-hours__message ', $said, 1 );
			}

			echo $said; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WPCPM_Dashboard_Card::message() escapes what it prints; the class added is a literal.

			return;
		}

		echo WPCPM_Dashboard_Card::message( $message[0], $message[1], 'wpcpm-calls__message' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WPCPM_Dashboard_Card::message() escapes what it prints.
	}

	/*
	 * Saving
	 * --------------------------------------------------------------------
	 */

	/**
	 * Write the submitted answers back to Airtable.
	 */
	public static function handle_save() {
		$student_id = isset( $_POST['student'] ) ? absint( wp_unslash( $_POST['student'] ) ) : 0;

		check_admin_referer( self::ACTION_SAVE . '_' . $student_id );

		if ( ! self::user_can_edit( $student_id ) ) {
			wp_die( esc_html__( 'You cannot fill in that report form.', 'wpcredits-program-manager' ), 403 );
		}

		// The hours box posts here too, and the student is sent back to the box they used, with its
		// outcome beside it, rather than to the form (1.123.58, CARD-08).
		$from = isset( $_POST['wpcpm_from'] ) ? sanitize_key( wp_unslash( $_POST['wpcpm_from'] ) ) : '';
		$from = self::FROM_HOURS === $from ? self::FROM_HOURS : self::FROM_FORM;

		// The card's own record, never one a request names: in site mode the enrollment the card draws.
		$record = self::record_of( $student_id );

		if ( '' === $record ) {
			self::bounce( 'report-no-record', $from, $student_id );
		}

		$form = self::KEPT_FORM . $record;

		$posted = isset( $_POST['report'] ) && is_array( $_POST['report'] )
			? wp_unslash( $_POST['report'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Every value is validated by type below; while frozen it is only kept, and escaped where the form draws it.
			: array();

		// While the record is frozen for the move nothing is read or written: everything typed is kept, as a refused
		// save keeps it, and the student is told until when (`WPCPM_People_Freeze::sentence()`).
		if ( class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds() ) {
			self::keep( $form, $posted, array(), WPCPM_People_Freeze::kept_for( WPCPM_Flash::KEPT_FOR ) );
			self::bounce( 'report-frozen', $from, $student_id );
		}

		// What an earlier refusal kept is dropped first, so a refusal whose page was never drawn
		// cannot fill the boxes after this save (1.123.58). The form's other channel goes with it (`let_go_old()`).
		WPCPM_Flash::forget( $form );
		self::let_go_old( $record );

		if ( self::on_site() ) {
			self::save_on_site( $student_id, $record, $posted, $from );
		}

		$program = WPCPM_Students_Sync::get_program( $student_id );
		$fields  = self::fields( self::track_of( $program, $student_id ) );
		$cleaned = self::clean_posted( $fields, $posted, $from );
		$cells   = $cleaned['cells'];

		$rejected = $cleaned['rejected'];
		$problems = $cleaned['problems'];

		// A total smaller than the saved one waits for the student's yes; the rest of the save does not wait for it.
		$smaller = self::smaller_hours( $cells, isset( $cells['Hours'] ) ? self::values( $record ) : array(), $fields );

		if ( null !== $smaller ) {
			unset( $cells['Hours'], $posted[ self::key( 'Hours' ) ] );
		}

		// The screenshots, which arrive as files rather than as posted values. Their cells join
		// the rest, so one PATCH carries the whole save: a second request for the pictures would
		// be a save that half succeeded whenever the base was slow.
		$images = self::store_images( $student_id, $fields, $cells );

		if ( empty( $cells ) ) {
			if ( null !== $smaller ) {
				if ( ! empty( $rejected ) ) {
					self::keep( $form, $posted, $problems );
				}

				self::ask_hours( $smaller, empty( $rejected ) ? $images : 'report-rejected', $from, $student_id );
			}

			// The unreadable answer first, for the reason given at the other bounce below.
			if ( '' !== $images && empty( $rejected ) ) {
				self::bounce( $images, $from, $student_id );
			}

			self::keep( $form, $posted, $problems );
			self::bounce( empty( $rejected ) ? 'report-nothing' : 'report-rejected', $from, $student_id );
		}

		$settings = WPCPM_Settings::get();
		$airtable = new WPCPM_Airtable( $settings );
		$result   = $airtable->update_records(
			$settings['reports_table'],
			array(
				array(
					'id'     => $record,
					'fields' => $cells,
				),
			)
		);

		// Nothing was written, so every answer typed is kept for the form to be drawn from, the
		// readable ones with the rest (1.123.58, CARD-01).
		if ( is_wp_error( $result ) ) {
			self::keep( $form, $posted, $problems );
			self::bounce( 'report-refused', $from, $student_id );
		}

		// Airtable accepted the write, so this is a report save the student made: activity.
		WPCPM_Student_Activity::stamp_report( $student_id );

		// The cache holds what Airtable had a moment ago, which is now wrong.
		self::forget( $record );

		// Four of these answers are also shown on the cards, from a copy the sync leaves behind -
		// so without this a student who chose their team saw *Not set* on their own card until the
		// next sync, with the answer sitting in Airtable the whole time.
		WPCPM_Students_Sync::apply_report( $student_id, $cells );

		// Everything readable was saved; anything that was not is named rather than dropped in
		// silence, which is what makes a rejected grade findable instead of mysterious.
		//
		// **One flash, and an unreadable answer wins it.** A screenshot that could not be used
		// leaves the file the student picked visibly absent from the question they picked it
		// for, while a grade typed as "eighty" leaves nothing on the page to see at all - so
		// naming only the screenshot would drop the rejection in silence, the outcome the
		// `$rejected` pair exists to prevent. The screenshot refusal is said on its own
		// whenever it is the only thing that went wrong, which is nearly always.
		$status = '' !== $images ? $images : 'report-saved';

		// Saved but for the answers named: they come back as typed, at their fields, beside the
		// saved ones, which the kept values hold as they were posted.
		if ( ! empty( $rejected ) ) {
			$status = 'report-partly';
			self::keep( $form, $posted, $problems );
		}

		// Asked last: the other answers are saved by now, and the way back says so.
		if ( null !== $smaller ) {
			self::ask_hours( $smaller, $status, $from, $student_id );
		}

		self::bounce( $status, $from, $student_id );
	}

	/**
	 * The two totals to ask about before a save of the hours goes on: the one saved and a smaller one typed, which is
	 * most often a week's hours typed over the whole total. Null when there is nothing to ask: no count in this save, no
	 * total saved, a count as large or larger, or the student's yes to this very number. An emptied box holds no number,
	 * and empties the count as before.
	 *
	 * @param array          $cells  Column => the cleaned answer (`clean_posted()`).
	 * @param array|WP_Error $held   Column => the stored answer, `Hours` among them; an error when they could not be read.
	 * @param array          $fields The track's field set.
	 * @return array{saved: string, typed: string}|null
	 */
	private static function smaller_hours( array $cells, $held, array $fields ): ?array {
		if ( ! isset( $cells['Hours'] ) || ! is_array( $held ) || ! isset( $held['Hours'] ) || ! is_scalar( $held['Hours'] ) ) {
			return null;
		}

		$typed = self::as_text( $cells['Hours'] );
		$saved = self::stored_as_saved( trim( (string) $held['Hours'] ), $fields['Hours'] );

		if ( ! is_numeric( $typed ) || ! is_numeric( $saved ) || (float) $typed >= (float) $saved ) {
			return null;
		}

		// A yes counts for the two totals it was given to, and for no others.
		if ( WPCPM_Request::confirmed() && WPCPM_Request::posted_text( self::HOURS_AGREED ) === $typed && WPCPM_Request::posted_text( self::HOURS_ASKED ) === $saved ) {
			return null;
		}

		// What to type to add the number instead, unless the field takes no total that large.
		$sum = (float) $typed > 0 ? (string) round( (float) $saved + (float) $typed, 2 ) : '';
		$max = isset( $fields['Hours']['max'] ) && is_numeric( $fields['Hours']['max'] ) ? (float) $fields['Hours']['max'] : null;

		return array(
			'saved' => $saved,
			'typed' => $typed,
			'sum'   => '' !== $sum && null !== $max && (float) $sum > $max ? '' : $sum,
		);
	}

	/**
	 * Ask whether a smaller total is meant, on a page of its own, and stop. The hours are not written; what else the
	 * press carried is saved by now. The page sends the whole press again with the yes and the number it is for, so an
	 * answer refused in it is refused and marked again; its link goes back to the card, where the saved total stands.
	 *
	 * @param array  $smaller    The two totals, and the one that adds the typed number, `smaller_hours()`.
	 * @param string $status     The outcome of the rest of the press, said on the way back; '' when it was the hours alone.
	 * @param string $from       `FROM_HOURS` or `FROM_FORM`.
	 * @param int    $student_id The student whose card the form is on.
	 */
	private static function ask_hours( array $smaller, $status, $from, $student_id ) {
		if ( '' !== $status ) {
			WPCPM_Flash::set( 'report', $status );
			WPCPM_Flash::set( 'report-from', $from );
		}

		// A yes to other numbers, or none: these are asked about, and the page posts them with the yes.
		unset( $_POST[ WPCPM_Request::CONFIRMED ] );
		$_POST[ self::HOURS_AGREED ] = $smaller['typed'];
		$_POST[ self::HOURS_ASKED ]  = $smaller['saved'];

		$question = sprintf(
			/* translators: 1: the total of hours saved, 2: the smaller total the student typed. */
			_n( 'You had %1$s hour. Is %2$s your new total?', 'You had %1$s hours. Is %2$s your new total?', (int) ceil( (float) $smaller['saved'] ), 'wpcredits-program-manager' ),
			$smaller['saved'],
			$smaller['typed']
		);

		if ( '' !== $smaller['sum'] ) {
			$question .= ' ' . sprintf(
				/* translators: 1: the number of hours the student typed, 2: the saved total with that number added. */
				_n( 'To add %1$s hour, go back and type %2$s.', 'To add %1$s hours, go back and type %2$s.', (int) ceil( (float) $smaller['typed'] ), 'wpcredits-program-manager' ),
				$smaller['typed'],
				$smaller['sum']
			);
		}

		WPCPM_Request::ask_first(
			array(
				'question'     => $question,
				/* translators: %s: the total of hours the student typed. */
				'button'       => sprintf( __( 'Change my total to %s', 'wpcredits-program-manager' ), $smaller['typed'] ),
				'nonce_action' => self::ACTION_SAVE . '_' . $student_id,
				'back'         => self::back_url( $from, $student_id ),
			)
		);
	}

	/**
	 * The posted answers of a track's form, cleaned: what may be written, and what was refused and why.
	 *
	 * Only the track's own questions are read, and of them only what was posted: a question the program fills in
	 * and a screenshot never are.
	 *
	 * @param array  $fields The track's fields, column name => spec.
	 * @param array  $posted The posted answers, form key => value, unslashed.
	 * @param string $from   `FROM_HOURS` or `FROM_FORM`.
	 * @return array{cells: array, rejected: string[], problems: array<string, string>}
	 */
	private static function clean_posted( array $fields, array $posted, $from ) {
		$cells    = array();
		$rejected = array();

		// Each refused answer, by its form key, with the one sentence that says why (1.123.58,
		// CARD-02): the field is marked and the summary links to it when the form comes back.
		$problems = array();

		foreach ( $fields as $name => $spec ) {
			$key = self::key( $name );

			// A question the program fills in is never written from here, whoever saves and
			// whatever the request holds: skipped before the posted value is looked at, so a page
			// drawn before the value arrived, one drawn from the five-minute cache, a typed or a
			// cleared value and a hand-made request naming the column alone all leave its cell as
			// the program wrote it (the certificate code test of 28 October 2026, cases a to g).
			// The card draws it with no control, so a browser posts nothing for it anyway; this is
			// what a request that did not come from the card cannot get round.
			if ( ! empty( $spec['read_only'] ) ) {
				continue;
			}

			// A screenshot never arrives here: it is a file, and `store_images()` writes
			// its cell. Skipped rather than cleaned, because a posted string named after a file
			// input would otherwise be sent to an attachment column, and Airtable answers that
			// with a 422 for the whole record - losing the other thirty-nine answers with it.
			if ( isset( $spec['type'] ) && 'image' === $spec['type'] ) {
				continue;
			}

			if ( ! isset( $posted[ $key ] ) ) {
				continue;
			}

			$result = self::clean_result( self::profile_typed( $name, $posted[ $key ] ), $spec );

			// **"Rejected" and "cleared" cannot be the same answer.** Airtable empties a number
			// column with `null`, so `null` is a legitimate value to send - and a first draft used
			// it for "could not be understood" as well, which would have made an unreadable grade
			// silently erase the stored one. Hence the pair: whether to write, and what.
			if ( $result['ok'] ) {
				$cells[ $name ] = $result['value'];
			} else {
				$rejected[] = $spec['label'];

				if ( self::FROM_HOURS === $from && 'Hours' === $name ) {
					$problems[ $key ] = self::hours_refused_text();
				} elseif ( 'bad_url' === $result['problem'] && WPCPM_Mentors_Sync::fields()['report_profile'] === $name ) {
					// This question takes a username too (`profile_typed()`), so its refusal names both ways (1.123.160).
					$problems[ $key ] = __( 'Enter the address of your WordPress.org profile page, or your username alone.', 'wpcredits-program-manager' );
				} else {
					$problems[ $key ] = self::problem_text( $result['problem'], $spec );
				}
			}
		}

		return array(
			'cells'    => $cells,
			'rejected' => $rejected,
			'problems' => $problems,
		);
	}

	/**
	 * Save the posted answers and hours on the enrollment the card draws, once the site keeps the record, and leave.
	 *
	 * The enrollment is the one `enrollment_key()` names, found again here and refused unless it is the student's
	 * own; nothing in the request names it. Each answer is stored as the fill stores Airtable's cell, as text
	 * (`WPCPM_Airtable::flatten()`), the teams as their names joined; an empty answer leaves `answers`, and an answer
	 * the track does not ask stays as stored. A changed WordPress.org profile is the enrollment's `username` too, in
	 * its short form, which is what the cards link; the questions kept for after the program (`after_columns()`) go to
	 * `alumni` by the same rules. The hours go to `hours` as their text. Only what changed is patched,
	 * with the time edited, in one `WPCPM_Enrollments::patch()` on the `student` ground for the student's own save
	 * and the `manager` ground for anyone else's: the store writes the history row and fires the action the views
	 * rebuild the card's copies from. Nothing is asked of Airtable. The screenshots the save carried are stored and
	 * join the same patch in the enrollment's `files` (`store_images_on_site()`), never in the account's map; once the
	 * patch is answered, a picture the card stored and nothing names any more is deleted (`let_go_pictures()`).
	 *
	 * An answer counts as changed only when what the save would store differs from what is stored, the stored text
	 * cleaned the same way (a link, a number, line breaks), and the teams as a set of names; an answer that did not
	 * change keeps its stored text. A save that changes nothing stamps nothing. A refused patch (the person's lock
	 * held, a write or the history row refused) is never printed: what was typed is kept and the student is told to
	 * save again.
	 *
	 * Not safe against a save made in between: the answers are read before the store's lock is taken and the map is
	 * written whole, so of two saves at once, or an older open page saved over a newer correction, the last wins.
	 *
	 * @param int    $student_id The student whose card the form is on.
	 * @param string $key        The enrollment's key, from `enrollment_key()`.
	 * @param array  $posted     The posted answers, form key => value, unslashed.
	 * @param string $from       `FROM_HOURS` or `FROM_FORM`.
	 */
	private static function save_on_site( $student_id, $key, array $posted, $from ) {
		$form = self::KEPT_FORM . $key;

		// Typing kept before the move under the Students Reports ID goes too, as the form's own channel just did.
		self::let_go_old( $key );

		$post_id    = WPCPM_Enrollments::find_by_key( $key );
		$enrollment = $post_id > 0 ? WPCPM_Enrollments::get( $post_id ) : null;

		if ( null === $enrollment || $enrollment['removed'] || (int) $enrollment['user_id'] !== (int) $student_id ) {
			self::bounce( 'report-no-record', $from, $student_id );
		}

		$fields = self::fields( is_string( $enrollment['track'] ) ? trim( $enrollment['track'] ) : '' );

		// A stored choice the list no longer has, posted back as it is, is no answer to clean: it stays as stored. Any
		// other value the list does not hold is refused, as before.
		$as_stored = false;

		foreach ( $fields as $name => $spec ) {
			$sent = isset( $posted[ self::key( $name ) ] ) ? $posted[ self::key( $name ) ] : null;

			if ( isset( $spec['type'] ) && 'select' === $spec['type'] && is_string( $sent ) && '' !== $sent && isset( $enrollment['answers'][ $name ] ) && $sent === (string) $enrollment['answers'][ $name ] && ! in_array( $sent, array_map( 'strval', isset( $spec['options'] ) ? (array) $spec['options'] : array() ), true ) ) {
				unset( $posted[ self::key( $name ) ] );

				$as_stored = true;
			}
		}

		$cleaned = self::clean_posted( $fields, $posted, $from );

		// The screenshots, stored and put in the enrollment's files, which join the answers in the one patch.
		$stored_in = array();
		$images    = self::store_images_on_site( $student_id, $fields, $stored_in );
		$pictures  = array() !== $stored_in;

		if ( empty( $cleaned['cells'] ) && ! $pictures ) {
			// The unreadable answer first, as with the setting off.
			if ( '' !== $images && empty( $cleaned['rejected'] ) ) {
				self::bounce( $images, $from, $student_id );
			}

			// Only a stored choice posted back: nothing changed, and nothing was refused.
			if ( $as_stored && empty( $cleaned['rejected'] ) ) {
				self::bounce( 'report-saved', $from, $student_id );
			}

			self::keep( $form, $posted, $cleaned['problems'] );
			self::bounce( empty( $cleaned['rejected'] ) ? 'report-nothing' : 'report-rejected', $from, $student_id );
		}

		// The form posts every question, changed or not. What its writer left as the page showed it is no answer of
		// this save, whatever the record holds by now.
		$cells = self::touched_cells( $cleaned['cells'], $fields, $posted );

		// A total smaller than the saved one waits for the student's yes; the rest of the save does not wait for it.
		$smaller = self::smaller_hours( $cells, array( 'Hours' => $enrollment['hours'] ), $fields );

		if ( null !== $smaller ) {
			unset( $cells['Hours'] );
		}

		$changes = self::changes_on_site( $enrollment, $fields, $cells, $posted, $stored_in );

		// This save's own answers are those of them that differ from the ones stored. A second try and the typing kept
		// for the form hold these alone, so neither puts back what somebody else has changed since.
		$own    = self::changed_cells( $cells, $enrollment, $changes );
		$typing = array_intersect_key( $posted, array_flip( array_map( array( __CLASS__, 'key' ), array_keys( $own ) ) ) + $cleaned['problems'] );

		if ( array() !== $changes ) {
			$actor  = get_current_user_id();
			$ground = (int) $actor === (int) $student_id ? 'student' : 'manager';

			// Another save is being written: this one waits for it, a second at most. Another save changed one of the maps
			// this one writes since they were read: this save's own changes are made again on what is held now, twice at
			// most, so neither save loses what the other wrote. The track is compared with every save: on another one the
			// questions are not the ones answered, and nothing is saved.
			$waits = 5;
			$again = 2;

			while ( true ) {
				// The form Airtable's "Student report last edited" is kept in by the fill.
				$changes['edited'] = gmdate( 'Y-m-d\TH:i:s.000\Z' );

				$result = WPCPM_Enrollments::patch( $post_id, $changes, $actor, $ground, array( 'track' => $enrollment['track'] ) + array_intersect_key( $enrollment, array_flip( array( 'answers', 'alumni', 'files' ) ), $changes ) );

				$refused = is_wp_error( $result ) ? $result->get_error_code() : '';

				if ( 'wpcpm_person_locked' === $refused && $waits > 0 ) {
					--$waits;
					usleep( 200000 );
					continue;
				}

				if ( 'wpcpm_enr_changed' !== $refused || 0 === $again ) {
					break;
				}

				--$again;
				$held = WPCPM_Enrollments::get( $post_id );

				// Another person's by now, or on another track, whose questions are not the ones answered.
				if ( null === $held || $held['removed'] || (int) $held['user_id'] !== (int) $student_id || $held['track'] !== $enrollment['track'] ) {
					break;
				}

				$enrollment = $held;
				$changes    = self::changes_on_site( $enrollment, $fields, $own, $posted, $stored_in );

				if ( array() === $changes ) {
					$result = array();
					break;
				}
			}

			$files_was = is_array( $enrollment['files'] ) ? $enrollment['files'] : array();

			// What stayed written is a change made, even when a later write of the same save was refused.
			$data    = is_wp_error( $result ) ? $result->get_error_data() : null;
			$written = is_wp_error( $result ) ? ( is_array( $data ) && isset( $data['changes'] ) && is_array( $data['changes'] ) ? $data['changes'] : array() ) : $result;

			if ( array() !== $written ) {
				WPCPM_Student_Activity::stamp_report( $student_id );
				update_user_meta( (int) $student_id, WPCPM_Student_Activity::META_EDITED, time() );
			}

			// Once the patch is answered: a picture replaced, or one stored for a patch refused, that nothing names any
			// more is deleted; one still named stays.
			if ( $pictures ) {
				self::let_go_pictures( $student_id, array_merge( self::picture_entries( $files_was ), array_values( $stored_in ) ) );
			}

			if ( is_wp_error( $result ) ) {
				self::keep( $form, $typing, $cleaned['problems'] );
				self::bounce( 'report-site-refused', $from, $student_id );
			}
		}

		// Whether the press carried anything but the hours it is asked about.
		$rest = $pictures || count( $cleaned['cells'] ) > ( null === $smaller ? 0 : 1 );

		// A screenshot that could not be used is said on its own when it is the only thing that went wrong, as with the
		// setting off.
		$status = '' !== $images ? $images : ( $rest ? 'report-saved' : '' );

		// The refused answers alone come back as typed: the others are stored, and drawn from there.
		if ( ! empty( $cleaned['rejected'] ) ) {
			$status = $rest ? 'report-partly' : 'report-rejected';
			self::keep( $form, array_intersect_key( $posted, $cleaned['problems'] ), $cleaned['problems'] );
		}

		// Asked last: the other answers are saved by now, and the way back says so.
		if ( null !== $smaller ) {
			self::ask_hours( $smaller, $status, $from, $student_id );
		}

		self::bounce( $status, $from, $student_id );
	}

	/**
	 * What a save changes on an enrollment, once the site keeps the record: only the fields whose value differs from the
	 * one stored, so an answer map read a moment ago is not written back over a save made in between unless this save
	 * changed it too. Made again on a fresh read, it is this save's own changes on what is held then.
	 *
	 * @param array $enrollment The enrollment, as `WPCPM_Enrollments::get()` gives it.
	 * @param array $fields     The track's field set.
	 * @param array $cells      Column => the cleaned answer (`clean_posted()`).
	 * @param array $posted     The answers as posted, by form key.
	 * @param array $pictures   Column => the entry of a picture stored for it.
	 * @return array Field of `WPCPM_Enrollments::FIELDS` => the value to write; `array()` when nothing changes.
	 */
	private static function changes_on_site( array $enrollment, array $fields, array $cells, array $posted, array $pictures ): array {
		$stored  = is_array( $enrollment['answers'] ) ? $enrollment['answers'] : array();
		$answers = $stored;
		$hours   = null;

		// The questions kept for after the program, in their own map.
		$after_columns = self::after_columns();
		$after_was     = is_array( $enrollment['alumni'] ) ? $enrollment['alumni'] : array();
		$after         = $after_was;

		foreach ( $cells as $name => $value ) {
			if ( 'Hours' === $name ) {
				$hours = self::as_text( $value );
				continue;
			}

			$is_after = in_array( $name, $after_columns, true );
			$held     = $is_after ? $after_was : $stored;
			$was      = isset( $held[ $name ] ) && is_scalar( $held[ $name ] ) ? (string) $held[ $name ] : '';

			if ( isset( $fields[ $name ]['type'] ) && 'team' === $fields[ $name ]['type'] ) {
				$text = self::teams_saved( $value, $was, isset( $posted[ self::key( $name ) ] ) ? $posted[ self::key( $name ) ] : array() );
			} else {
				$text = self::as_text( $value );

				// The same answer as stored, once cleaned as this save cleans it: the stored text stays.
				if ( self::stored_as_saved( $was, $fields[ $name ] ) === $text ) {
					$text = $was;
				}
			}

			if ( $is_after ) {
				// One home: a copy an older save left among the answers goes with it.
				unset( $answers[ $name ] );

				if ( '' === $text ) {
					unset( $after[ $name ] );
				} else {
					$after[ $name ] = $text;
				}
			} elseif ( '' === $text ) {
				unset( $answers[ $name ] );
			} else {
				$answers[ $name ] = $text;
			}
		}

		$changes = array();

		if ( $answers !== $stored ) {
			$changes['answers'] = $answers;
		}

		if ( $after !== $after_was ) {
			$changes['alumni'] = $after;
		}

		$hours_now = is_scalar( $enrollment['hours'] ) ? (string) $enrollment['hours'] : '';

		if ( null !== $hours && isset( $fields['Hours'] ) && self::stored_as_saved( $hours_now, $fields['Hours'] ) === $hours ) {
			$hours = $hours_now;
		}

		if ( null !== $hours && $hours_now !== $hours ) {
			$changes['hours'] = $hours;
		}

		if ( array() !== $pictures ) {
			$changes['files'] = self::with_pictures( is_array( $enrollment['files'] ) ? $enrollment['files'] : array(), $pictures );
		}

		// The profile the card links is the enrollment's username, taken from the answer as the save to Airtable takes
		// it (`WPCPM_Students_Sync::apply_report()`), and only when this save changed the answer.
		$profile = WPCPM_Mentors_Sync::fields()['report_profile'];
		$typed   = isset( $answers[ $profile ] ) ? (string) $answers[ $profile ] : '';
		$before  = isset( $stored[ $profile ] ) ? (string) $stored[ $profile ] : '';

		if ( isset( $changes['answers'] ) && $before !== $typed ) {
			$changes['username'] = WPCPM_Mentors_Sync::wporg_username( $typed );
		}

		return $changes;
	}

	/**
	 * What the form showed, a short mark for each question: the stored answer as a save of it would store it
	 * (`stored_as_saved()`), or for the teams the ones ticked. It goes with the form, and says nothing its reader does
	 * not see there.
	 *
	 * @param array $fields The track's field set.
	 * @param array $values Column => the stored answer.
	 * @param array $kept   Form key => the kept typing drawn in place of the stored answer; no mark for these, but for
	 *                      typing that is what is stored.
	 * @return string `key:mark`, with a space between two.
	 */
	private static function drawn( array $fields, array $values, array $kept ): string {
		$marks = array();

		foreach ( $fields as $name => $spec ) {
			$type   = isset( $spec['type'] ) ? $spec['type'] : '';
			$key    = self::key( $name );
			$typed  = isset( $kept[ $key ] ) ? $kept[ $key ] : '';
			$stored = isset( $values[ $name ] ) && is_scalar( $values[ $name ] ) ? (string) $values[ $name ] : '';

			if ( 'image' === $type || ! empty( $spec['read_only'] ) ) {
				continue;
			}

			if ( 'team' === $type ) {
				$teams = self::stored_teams( $stored, WPCPM_Contribution_Teams::options() );
				$mark  = self::teams_mark( array_merge( $teams['ids'], $teams['names'] ) );
				$typed = self::teams_mark( (array) $typed );
			} else {
				$mark  = self::mark( self::stored_as_saved( $stored, $spec ) );
				$typed = is_string( $typed ) ? self::mark( self::stored_as_saved( $typed, $spec ) ) : '';
			}

			if ( ! array_key_exists( $key, $kept ) || $typed === $mark ) {
				$marks[] = $key . ':' . $mark;
			}
		}

		return implode( ' ', $marks );
	}

	/**
	 * Of a save's answers, those that are not what the page it was made on showed (`drawn()`). All of them for a page
	 * that says nothing of it: the hours box, or one drawn by an earlier version.
	 *
	 * @param array $cells  Column => the cleaned answer.
	 * @param array $fields The track's field set.
	 * @param array $posted The answers as posted, by form key.
	 * @return array Column => the cleaned answer.
	 */
	private static function touched_cells( array $cells, array $fields, array $posted ): array {
		$sent  = isset( $_POST[ self::DRAWN ] ) && is_string( $_POST[ self::DRAWN ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::DRAWN ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- `handle_save()` checked the nonce before anything was read.
		$marks = array();

		if ( preg_match_all( '/(f[0-9a-f]{12}):([0-9a-f]{12})(?= |\z)/', $sent, $found ) ) {
			$marks = array_combine( $found[1], $found[2] );
		}

		foreach ( $cells as $name => $value ) {
			$key  = self::key( $name );
			$team = isset( $fields[ $name ]['type'] ) && 'team' === $fields[ $name ]['type'];
			$mark = $team ? self::teams_mark( isset( $posted[ $key ] ) ? (array) $posted[ $key ] : array() ) : self::mark( self::as_text( $value ) );

			if ( isset( $marks[ $key ] ) && $marks[ $key ] === $mark ) {
				unset( $cells[ $name ] );
			}
		}

		return $cells;
	}

	/**
	 * The mark of one answer.
	 *
	 * @param string $text The answer.
	 * @return string Twelve hexadecimal digits.
	 */
	private static function mark( $text ): string {
		return substr( md5( (string) $text ), 0, 12 );
	}

	/**
	 * The mark of a teams answer: the teams ticked, in any order, by the list's IDs and the stored names it lacks.
	 *
	 * @param array $ticked What the boxes hold.
	 * @return string
	 */
	private static function teams_mark( array $ticked ): string {
		$ticked = array_unique(
			array_filter(
				array_map( 'trim', array_filter( $ticked, 'is_string' ) ),
				static function ( $name ) {
					return '' !== $name;
				}
			)
		);

		sort( $ticked, SORT_STRING );

		return self::mark( implode( "\n", $ticked ) );
	}

	/**
	 * Of a save's answers, those it changes.
	 *
	 * @param array $cells      Column => the cleaned answer.
	 * @param array $enrollment The enrollment the save was read against.
	 * @param array $changes    What `changes_on_site()` answered for it.
	 * @return array Column => the cleaned answer.
	 */
	private static function changed_cells( array $cells, array $enrollment, array $changes ): array {
		$names = isset( $changes['hours'] ) ? array( 'Hours' => true ) : array();

		foreach ( array( 'answers', 'alumni' ) as $map ) {
			$was = is_array( $enrollment[ $map ] ) ? $enrollment[ $map ] : array();
			$now = isset( $changes[ $map ] ) ? $changes[ $map ] : $was;

			foreach ( array_keys( $now + $was ) as $name ) {
				if ( ! isset( $now[ $name ], $was[ $name ] ) || $now[ $name ] !== $was[ $name ] ) {
					$names[ $name ] = true;
				}
			}
		}

		return array_intersect_key( $cells, $names );
	}

	/**
	 * A cleaned answer as the site's record keeps it: text, line breaks as the fill keeps them.
	 *
	 * @param mixed $value A cleaned answer.
	 * @return string
	 */
	private static function as_text( $value ) {
		return str_replace( "\r\n", "\n", WPCPM_Airtable::flatten( $value ) );
	}

	/**
	 * A stored answer as this save would store it, cleaned by the same rules; as stored when the rules refuse it.
	 *
	 * @param string $stored The stored text.
	 * @param array  $spec   The question.
	 * @return string
	 */
	private static function stored_as_saved( $stored, array $spec ) {
		if ( '' === $stored ) {
			return '';
		}

		$result = self::clean_result( $stored, $spec );

		return $result['ok'] ? self::as_text( $result['value'] ) : $stored;
	}

	/**
	 * The teams answer a save stores: the ticked teams' names in the list's order, then the stored names no team of
	 * the list holds that came back ticked. The stored text stays as it is when the set of names is the same.
	 *
	 * @param mixed  $ids    The cleaned answer: the ticked teams' IDs.
	 * @param string $was    The stored answer.
	 * @param mixed  $posted What was posted for the question, the stored names among it.
	 * @return string
	 */
	private static function teams_saved( $ids, $was, $posted ) {
		$teams  = WPCPM_Contribution_Teams::options();
		$stored = self::stored_teams( $was, $teams );
		$sent   = array();

		foreach ( (array) $posted as $item ) {
			if ( is_string( $item ) ) {
				$sent[] = trim( $item );
			}
		}

		$names = array_merge( self::team_list( $ids ), array_values( array_intersect( $stored['names'], $sent ) ) );
		$had   = $stored['names'];

		foreach ( $stored['ids'] as $record_id ) {
			$had[] = (string) $teams[ $record_id ];
		}

		$now = $names;

		sort( $had );
		sort( $now );

		return $had === $now ? $was : implode( ', ', $names );
	}

	/**
	 * The names of the teams ticked, in the team list's order: the site's record keeps a linked cell as them, joined.
	 *
	 * @param mixed $ids The cleaned answer: the ticked teams' IDs.
	 * @return string[]
	 */
	private static function team_list( $ids ) {
		$names = array();

		foreach ( WPCPM_Contribution_Teams::options() as $record_id => $name ) {
			if ( in_array( (string) $record_id, array_map( 'strval', (array) $ids ), true ) ) {
				$names[] = (string) $name;
			}
		}

		return $names;
	}

	/**
	 * The teams a stored answer names, as the site's record keeps them: the names joined.
	 *
	 * The list's names are matched first, the longest first, so a name holding a comma is read whole; what is left is
	 * split at each comma, as the names were joined, and is the names no team of the list holds today.
	 *
	 * @param string $text  The stored answer.
	 * @param array  $teams The team list, ID => name.
	 * @return array{ids: string[], names: string[]} The teams of the list it names, and the names left over.
	 */
	private static function stored_teams( $text, array $teams ) {
		$rest = ', ' . (string) $text . ', ';
		$ids  = array();

		uasort(
			$teams,
			static function ( $a, $b ) {
				return strlen( (string) $b ) - strlen( (string) $a );
			}
		);

		foreach ( $teams as $record_id => $name ) {
			$needle = ', ' . (string) $name . ', ';
			$at     = '' === (string) $name ? false : strpos( $rest, $needle );

			if ( false !== $at ) {
				$ids[] = (string) $record_id;
				$rest  = substr_replace( $rest, ', ', $at, strlen( $needle ) );
			}
		}

		$names = array();

		foreach ( explode( ', ', $rest ) as $left ) {
			$left = trim( $left );

			if ( '' !== $left ) {
				$names[] = $left;
			}
		}

		return array(
			'ids'   => $ids,
			'names' => $names,
		);
	}

	/**
	 * Keep what a refused save posted, and why each refused answer was refused, for the one time
	 * the form is drawn again (1.123.58, CARD-01).
	 *
	 * @param string $form     The form, `KEPT_FORM` and the student's record.
	 * @param array  $posted   The posted answers, form key => value, unslashed and not cleaned.
	 * @param array  $problems Form key => the sentence saying why it was refused.
	 * @param int    $lifetime How long it waits, in seconds: the flash's own ten minutes unless a save refused under
	 *                         the freeze keeps it longer (`WPCPM_People_Freeze::kept_for()`).
	 */
	private static function keep( $form, array $posted, array $problems, $lifetime = WPCPM_Flash::KEPT_FOR ) {
		$values = array();

		foreach ( $posted as $key => $value ) {
			// A value longer than the store keeps is not kept at all, rather than kept cut.
			if ( is_string( $value ) && mb_strlen( $value ) > WPCPM_Flash::KEPT_MAX ) {
				continue;
			}

			$values[ sanitize_key( (string) $key ) ] = $value;
		}

		WPCPM_Flash::keep( $form, $values, $problems, $lifetime );
	}

	/**
	 * Whether the students' and mentors' record is frozen for the move.
	 *
	 * @return bool
	 */
	private static function frozen() {
		return class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds();
	}

	/**
	 * What a save refused under the freeze kept for this student's form, or null when there is none: while the
	 * record is frozen it is read and left, so every drawing shows it; once the freeze is lifted the first drawing
	 * takes it, as any refusal's typing is taken, and a save then stores it. `hours` says the hours box kept it.
	 *
	 * @param string $record The student's record.
	 * @return array{values: array, problems: array, hours: bool}|null
	 */
	private static function held( $record ) {
		if ( '' === (string) $record ) {
			return null;
		}

		$form  = self::kept_form( $record );
		$entry = WPCPM_Flash::peek_kept( $form );

		if ( ! $entry['lasting'] || array() === $entry['values'] ) {
			return null;
		}

		if ( ! self::frozen() ) {
			$entry = WPCPM_Flash::kept( $form );

			// The older typing goes with it, so a later drawing never brings it back over this.
			self::let_go_old( $record );
		}

		return array(
			'values'   => $entry['values'],
			'problems' => $entry['problems'],
			'hours'    => array( self::key( 'Hours' ) ) === array_keys( $entry['values'] ),
		);
	}

	/**
	 * What the form or the hours box is drawn from after a refusal: what the freeze kept, else what a refusal kept for
	 * this one drawing, as before.
	 *
	 * @param string $record The student's record.
	 * @return array{values: array, problems: array}
	 */
	private static function kept_drawn( $record ) {
		$held = self::held( $record );

		return null === $held ? self::kept( $record ) : $held;
	}

	/**
	 * Where the last save was posted from: what the freeze kept says it, from the hours box or the form, on every
	 * drawing while it is kept; else the flash of the save, as before.
	 *
	 * @param string $record The student's record.
	 * @param bool   $can    Whether the reader may save the form.
	 * @return string `FROM_HOURS` or `FROM_FORM`.
	 */
	private static function from_for( $record, $can ) {
		$from = self::from();
		$held = $can ? self::held( $record ) : null;

		if ( null === $held ) {
			return $from;
		}

		return $held['hours'] ? self::FROM_HOURS : self::FROM_FORM;
	}

	/**
	 * The outcome to say: the last save's, and while the record is frozen the freeze's sentence at every drawing of
	 * what it kept.
	 *
	 * @param string $record The student's record.
	 * @param bool   $can    Whether the reader may save the form.
	 * @return string
	 */
	private static function status_for( $record, $can ) {
		$status = self::status();

		if ( '' === $status && $can && self::frozen() && null !== self::held( $record ) ) {
			return 'report-frozen';
		}

		return $status;
	}

	/**
	 * What a refused save kept for this student's form, read once per request, or nothing when the
	 * last save was not refused (1.123.58).
	 *
	 * @param string $record The student's record.
	 * @return array{values: array, problems: array<string, string>}
	 */
	private static function kept( $record ) {
		if ( '' === (string) $record ) {
			return array(
				'values'   => array(),
				'problems' => array(),
			);
		}

		$kept = WPCPM_Flash::kept( self::kept_form( $record ) );

		self::let_go_old( $record );

		return $kept;
	}

	/**
	 * Let go of the typing kept under the form's other channel, when there is one: in site mode the Students Reports
	 * ID's, kept before the move; with the setting off after a way back, the enrollment's key's (`enrollment_channel()`).
	 * Called whenever the form's own typing is taken or let go, so the older typing never comes back after newer.
	 *
	 * @param string $record The student's record.
	 */
	private static function let_go_old( $record ) {
		if ( '' === (string) $record ) {
			return;
		}

		$enrollment = self::enrollment_channel( $record );

		if ( '' !== $enrollment ) {
			WPCPM_Flash::forget( $enrollment );

			return;
		}

		if ( ! self::on_site() ) {
			return;
		}

		$reports = self::reports_id( $record );

		if ( '' !== $reports && (string) $record !== $reports ) {
			WPCPM_Flash::forget( self::KEPT_FORM . $reports );
		}
	}

	/**
	 * The channel a form's kept typing is read from: the form's own, `KEPT_FORM` and the record.
	 *
	 * In site mode the record is the enrollment's key, and typing kept before the move, under the freeze, was kept
	 * under the Students Reports ID the copies named. For an enrollment imported from that row the two are one; for
	 * one whose key is its Students ID (its report row came after its first fill) they differ, and then, while the
	 * form's own channel holds nothing, the old one is read, once, as the form's own would be.
	 *
	 * With the setting off the record is the Students Reports ID the copies name, and after a way back typing kept while
	 * the site kept the record and the record was frozen waits under the enrollment's key: while the form's own channel
	 * holds nothing, that one is read, once, the same way (`enrollment_channel()`).
	 *
	 * @param string $record The student's record.
	 * @return string
	 */
	private static function kept_form( $record ) {
		$form = self::KEPT_FORM . $record;

		if ( '' === (string) $record ) {
			return $form;
		}

		$site = self::on_site();

		if ( $site ) {
			$now = WPCPM_Flash::peek_kept( $form );

			if ( array() !== $now['values'] || array() !== $now['problems'] ) {
				return $form;
			}
		}

		$old = self::enrollment_channel( $record );

		if ( '' === $old && $site ) {
			$reports = self::reports_id( $record );
			$old     = '' === $reports || $reports === (string) $record ? '' : self::KEPT_FORM . $reports;
		}

		if ( '' === $old ) {
			return $form;
		}

		// With the setting off the form's own channel is read only once a way back has been made.
		if ( ! $site ) {
			$now = WPCPM_Flash::peek_kept( $form );

			if ( array() !== $now['values'] || array() !== $now['problems'] ) {
				return $form;
			}
		}

		$then = WPCPM_Flash::peek_kept( $old );

		return array() !== $then['values'] || array() !== $then['problems'] ? $old : $form;
	}

	/**
	 * With the setting off, the channel typing kept under the enrollment's key waits in, after a way back: the form's
	 * other channel. '' in site mode, while no switch ever turned the setting on (`WPCPM_People_Switch::switched_at()`,
	 * and no sitting a way back set aside, `earlier()`: so no way back has been made), without the enrollments' store, and when no enrollment came from this Students
	 * Reports ID or its key is the record itself (the two channels are one). The store is read once a request for a
	 * record, as `reports_id()` reads it.
	 *
	 * @param string $record The Students Reports ID the copies name.
	 * @return string `KEPT_FORM` and the enrollment's key, or ''.
	 */
	private static function enrollment_channel( $record ) {
		static $known = array();

		if ( self::on_site()
			|| ! class_exists( 'WPCPM_People_Switch' ) || ( WPCPM_People_Switch::switched_at() <= 0 && array() === WPCPM_People_Switch::earlier() )
			|| ! class_exists( 'WPCPM_Enrollments' ) ) {
			return '';
		}

		$record = trim( (string) $record );

		if ( '' === $record ) {
			return '';
		}

		if ( ! array_key_exists( $record, $known ) ) {
			$post_id    = WPCPM_Enrollments::find_by_key( $record );
			$enrollment = $post_id > 0 ? WPCPM_Enrollments::get( $post_id ) : null;
			$key        = null !== $enrollment && is_string( $enrollment['key'] ) ? trim( $enrollment['key'] ) : '';

			$known[ $record ] = '' === $key || $key === $record ? '' : self::KEPT_FORM . $key;
		}

		return $known[ $record ];
	}

	/**
	 * The Students Reports ID an enrollment came from, '' for none: read once a request for a key, since a drawing
	 * asks for it several times and the record keeps it for good.
	 *
	 * @param string $key An enrollment key.
	 * @return string
	 */
	private static function reports_id( $key ) {
		static $known = array();

		$key = (string) $key;

		if ( ! array_key_exists( $key, $known ) ) {
			$post_id    = WPCPM_Enrollments::find_by_key( $key );
			$enrollment = $post_id > 0 ? WPCPM_Enrollments::get( $post_id ) : null;
			$reports    = null !== $enrollment && isset( $enrollment['airtable']['reports'] ) && is_string( $enrollment['airtable']['reports'] ) ? trim( $enrollment['airtable']['reports'] ) : '';

			// Taken as `WPCPM_People_Keys` takes a key, which a Students Reports ID is.
			$known[ $key ] = WPCPM_People_Keys::is_enrollment_key( $reports ) ? $reports : '';
		}

		return $known[ $key ];
	}

	/**
	 * The one sentence a refused answer is named with at its field (1.123.58, CARD-02), from the
	 * reason `WPCPM_Field_Value::clean()` gives. Shared with the feedback forms, which take the same
	 * rules.
	 *
	 * @param string $problem The reason, one of `WPCPM_Field_Value`'s keys.
	 * @param array  $spec    The field's spec, for the bounds a number takes.
	 * @return string
	 */
	public static function problem_text( $problem, array $spec ) {
		if ( 'not_a_number' === $problem ) {
			return self::number_text();
		}

		if ( ( 'below_min' === $problem || 'above_max' === $problem ) && isset( $spec['min'], $spec['max'] ) ) {
			return sprintf(
				/* translators: 1: the smallest number the answer takes, 2: the largest. */
				__( 'Write a number from %1$s to %2$s.', 'wpcredits-program-manager' ),
				number_format_i18n( (float) $spec['min'] ),
				number_format_i18n( (float) $spec['max'] )
			);
		}

		if ( 'below_min' === $problem || 'above_max' === $problem ) {
			return self::number_text();
		}

		if ( 'out_of_range' === $problem ) {
			return sprintf(
				/* translators: %s: the highest number on the scale. */
				__( 'Choose a rating from 1 to %s.', 'wpcredits-program-manager' ),
				number_format_i18n( isset( $spec['max'] ) ? (int) $spec['max'] : 5 )
			);
		}

		if ( 'bad_choice' === $problem ) {
			return __( 'Choose one of the options in the list.', 'wpcredits-program-manager' );
		}

		if ( 'bad_email' === $problem ) {
			return __( 'That does not look like an email address.', 'wpcredits-program-manager' );
		}

		if ( 'bad_date' === $problem ) {
			return __( 'Write the date as YYYY-MM-DD.', 'wpcredits-program-manager' );
		}

		// A web address that is not one: another scheme, a space, a host with no dot (1.123.59).
		if ( 'bad_url' === $problem ) {
			return WPCPM_Field_Value::bad_url_text();
		}

		return __( 'That answer could not be read. Write it again.', 'wpcredits-program-manager' );
	}

	/**
	 * What a grade or an hours count with words in it is told (1.123.58).
	 *
	 * @return string
	 */
	private static function number_text() {
		return __( 'Write the number only, such as 85.', 'wpcredits-program-manager' );
	}

	/**
	 * What the hours box says when the count it was given is refused (1.123.58, CARD-08).
	 *
	 * @return string
	 */
	private static function hours_refused_text() {
		return __( 'The hours were not saved. Write the number of hours only, such as 12.', 'wpcredits-program-manager' );
	}

	/**
	 * Where the last save was posted from, on the request its redirect lands on (1.123.58).
	 *
	 * @return string `FROM_HOURS` or `FROM_FORM`.
	 */
	private static function from() {
		return self::FROM_HOURS === (string) WPCPM_Flash::take( 'report-from' ) ? self::FROM_HOURS : self::FROM_FORM;
	}


	/**
	 * The screenshots this request carried, keyed by the form key of the column they answer.
	 *
	 * One file input per question, all named `report_image[<key>]`, so PHP hands them over as
	 * five parallel arrays rather than as one array per file. Pivoted here, once, and every
	 * member cast on the way out - which is the only sanitizing an upload admits. What makes the
	 * bytes safe is `WPCPM_Image_Upload`, not a filter on this array.
	 *
	 * @return array<string, array{error: int, size: int, tmp_name: string, name: string}>
	 */
	private static function uploaded_images() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- `handle_save()` verifies the nonce before it calls this.
		if ( ! isset( $_FILES[ self::FILES_KEY ] ) || ! is_array( $_FILES[ self::FILES_KEY ] ) ) {
			return array();
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- As above for the nonce; every member is cast or sanitized on the lines below.
		$raw   = wp_unslash( $_FILES[ self::FILES_KEY ] );
		$names = ( isset( $raw['name'] ) && is_array( $raw['name'] ) ) ? $raw['name'] : array();
		$out   = array();

		foreach ( array_keys( $names ) as $key ) {
			$key   = (string) $key;
			$error = isset( $raw['error'][ $key ] ) ? (int) $raw['error'][ $key ] : UPLOAD_ERR_NO_FILE;

			// A question the student left alone. Every file input on the form posts, whether or
			// not it was filled in, so this is most of them on most saves.
			if ( UPLOAD_ERR_NO_FILE === $error ) {
				continue;
			}

			$out[ $key ] = array(
				'error'    => $error,
				'size'     => isset( $raw['size'][ $key ] ) ? (int) $raw['size'][ $key ] : 0,
				'tmp_name' => isset( $raw['tmp_name'][ $key ] ) ? (string) $raw['tmp_name'][ $key ] : '',
				'name'     => isset( $raw['name'][ $key ] ) ? substr( sanitize_file_name( (string) $raw['name'][ $key ] ), 0, 200 ) : '',
			);
		}

		return $out;
	}

	/**
	 * Whether this path is a file PHP received on this request.
	 *
	 * `is_uploaded_file()` is what stops a posted string naming a file on disk from being read
	 * out of the filesystem and published as somebody's screenshot. It answers from PHP's own
	 * list, which is empty under CLI, where the suites run and where no `admin_post_` action can
	 * fire at all.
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
	 * Store the screenshots this save carried and put their cells in `$cells`.
	 *
	 * **Airtable is sent a URL, not the bytes.** An attachment column is written with
	 * `array( array( 'url' => ..., 'filename' => ... ) )` and Airtable fetches the file from that
	 * address itself, keeping its own copy - which is the same bargain `WPCPM_Sponsor_Logo`
	 * strikes for a logo, and the reason the Media Library copy has to be a public file. A
	 * screenshot is a picture of the student's own site, so that is a decision about their work
	 * rather than about them (design spec of 7 September 2026, sections 5 and 6.3).
	 *
	 * **One screenshot is one lesson's answer**, so a file that cannot be used refuses itself and
	 * nothing else. The sponsor logo refuses its pair together because two halves of one logo have
	 * to match; these ten pictures have nothing to do with each other.
	 *
	 * **Replace deletes the file it supersedes**, unlike the sponsor's logo, which leaves an old
	 * one in place because it may be linked from elsewhere. A screenshot answers one question and
	 * is not linked from anywhere but this card, so nothing is served by keeping it once the map
	 * no longer names it. The new file is stored and the map rewritten first; only then is the
	 * old id, read from the map itself, passed to `wp_delete_attachment()` - so a Replace that
	 * fails partway never deletes a file the map still names.
	 *
	 * @param int   $student_id Student user ID.
	 * @param array $fields     The track's field set.
	 * @param array $cells      Cells to be written, by reference.
	 * @return string '' when every file was stored, else the outcome flag to leave with.
	 */
	private static function store_images( $student_id, array $fields, array &$cells ) {
		$incoming = self::incoming_images( $student_id, $fields );

		if ( ! is_array( $incoming ) ) {
			return $incoming;
		}

		if ( empty( $incoming ) ) {
			return '';
		}

		$stored     = self::images( $student_id );
		$refused    = false;
		$anything   = false;
		$superseded = array();

		foreach ( $incoming as $name => $file ) {
			$id = self::store_image( $student_id, $fields[ $name ], $file );

			if ( 0 === $id ) {
				$refused = true;
				continue;
			}

			$url = (string) wp_get_attachment_url( $id );

			// The file this answer replaces, if any: only an id the map itself just held, and
			// only queued here - deleted below, after the map names the new one instead, so a
			// Replace that fails partway through this loop never deletes a file the map still
			// names.
			$was = isset( $stored[ $name ] ) ? (int) $stored[ $name ] : 0;

			if ( $was > 0 && $was !== $id ) {
				$superseded[] = $was;
			}

			$stored[ $name ] = $id;
			$anything        = true;

			// An attachment column is replaced whole, which is Airtable's only mode for one.
			$cells[ $name ] = array(
				array(
					'url'      => $url,
					'filename' => basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ),
				),
			);
		}

		if ( $anything ) {
			update_user_meta( (int) $student_id, self::META_IMAGES, $stored );

			// Only now, with the new files stored and the map already pointing at them: a
			// student who reloads mid-save must never find a question pointing at nothing.
			foreach ( $superseded as $old_id ) {
				wp_delete_attachment( $old_id, true );
			}
		}

		return $refused ? 'report-image-refused' : '';
	}

	/**
	 * Store the screenshots this save carried and put each in the enrollment's `files`, once the site keeps the record.
	 *
	 * Each picture goes to the private store (`WPCPM_Report_Pictures::store()`), since nothing outside the site fetches
	 * it any more, and becomes its column's one picture, in place of an attachment or an earlier private one. A stored
	 * private file of the column that is no picture stays.
	 * Nothing is written here and nothing deleted: the caller patches the enrollment with them (`with_pictures()`), then
	 * lets go of what the card stored and nothing names any more (`let_go_pictures()`). The account's map is never
	 * written.
	 *
	 * @param int   $student_id Student user ID.
	 * @param array $fields     The track's field set.
	 * @param array $kept       Column => the entry stored for it, by reference.
	 * @return string '' when every file was stored, else the outcome flag to leave with.
	 */
	private static function store_images_on_site( $student_id, array $fields, array &$kept ) {
		$incoming = self::incoming_images( $student_id, $fields );

		if ( ! is_array( $incoming ) ) {
			return $incoming;
		}

		$refused = false;

		foreach ( $incoming as $name => $file ) {
			$accepted = self::accept_image( $file );
			$stored   = null === $accepted ? null : WPCPM_Report_Pictures::store( $accepted, $fields[ $name ]['label'] );

			if ( ! is_array( $stored ) ) {
				$refused = true;
				continue;
			}

			$kept[ $name ] = $stored;
		}

		return $refused ? 'report-image-refused' : '';
	}

	/**
	 * An enrollment's `files` with each of these the one picture of its column; a stored private file of the column that
	 * is no picture stays.
	 *
	 * @param array $files The enrollment's `files`.
	 * @param array $kept  Column => the entry of the picture.
	 * @return array
	 */
	private static function with_pictures( array $files, array $kept ): array {
		foreach ( $kept as $name => $picture ) {
			$entries = array();

			foreach ( isset( $files[ $name ] ) && is_array( $files[ $name ] ) ? $files[ $name ] : array() as $entry ) {
				if ( ! self::is_picture( $entry ) ) {
					$entries[] = $entry;
				}
			}

			$entries[]      = $picture;
			$files[ $name ] = $entries;
		}

		return $files;
	}

	/**
	 * The screenshots this request carried for the track's questions, by column name, once the day's ceiling is
	 * claimed for them.
	 *
	 * Above the files on purpose, as the sponsor logo's ceiling is: a runaway script must be refused before a megabyte
	 * is read into this process. The whole submission's files are claimed at once, so a save that does not fit is
	 * refused before a byte of it is read rather than halfway through. A file that turns out to be unusable has still
	 * spent its place, which is the price of counting before reading. Twenty a day is a nuisance control rather than an
	 * allowance, and a student who has burnt it on twenty bad exports has a different problem.
	 *
	 * @param int   $student_id Student user ID.
	 * @param array $fields     The track's field set.
	 * @return array|string Column name => the file, `array()` for none; or `report-images-busy` when the ceiling refuses.
	 */
	private static function incoming_images( $student_id, array $fields ) {
		$incoming = self::uploaded_images();

		if ( empty( $incoming ) ) {
			return array();
		}

		// The columns this track has, by form key: a file posted under any other key answers no
		// question on this form and is dropped without being read.
		$columns = array();

		foreach ( $fields as $name => $spec ) {
			if ( isset( $spec['type'] ) && 'image' === $spec['type'] ) {
				$columns[ self::key( $name ) ] = $name;
			}
		}

		$incoming = array_intersect_key( $incoming, $columns );

		if ( empty( $incoming ) ) {
			return array();
		}

		if ( ! WPCPM_Ceiling::claim( self::CEILING_IMAGES . (int) $student_id, self::IMAGES_PER_DAY, DAY_IN_SECONDS, count( $incoming ) ) ) {
			return 'report-images-busy';
		}

		$out = array();

		foreach ( $incoming as $key => $file ) {
			$out[ $columns[ $key ] ] = $file;
		}

		return $out;
	}

	/**
	 * Check one upload and re-save it: what `WPCPM_Image_Upload::accept()` answers, or null when it cannot be used.
	 *
	 * @param array $file The upload, as `uploaded_images()` gives it.
	 * @return array|null
	 */
	private static function accept_image( array $file ): ?array {
		if ( UPLOAD_ERR_OK !== $file['error'] || $file['size'] < 1 || '' === $file['tmp_name'] || ! self::arrived_by_post( $file['tmp_name'] ) ) {
			return null;
		}

		$accepted = WPCPM_Image_Upload::accept(
			$file['tmp_name'],
			array(
				'name'   => $file['name'],
				'max_kb' => self::IMAGE_MAX_KB,
			)
		);

		return is_wp_error( $accepted ) ? null : $accepted;
	}

	/**
	 * Store one screenshot in the Media Library, at an address Airtable can fetch: its attachment ID, or 0 when it
	 * cannot be used. Only while Airtable keeps the record.
	 *
	 * @param int   $student_id Student user ID.
	 * @param array $spec       The question it answers.
	 * @param array $file       The upload, as `uploaded_images()` gives it.
	 * @return int
	 */
	private static function store_image( $student_id, array $spec, array $file ) {
		$accepted = self::accept_image( $file );

		if ( null === $accepted ) {
			return 0;
		}

		// Named and titled after the question rather than after the student: the file is
		// public, and a student's name in a public address is a thing to publish on purpose
		// or not at all. Generated rather than plain, so a stranger who can fetch one
		// screenshot's address cannot walk the rest of the cohort's screenshots by counting
		// from it.
		//
		// **Private, which is about the record rather than the file.** An `inherit`
		// attachment with no parent reads as published, so the unauthenticated
		// `wp/v2/media` listing would hand out every screenshot together with the
		// student's user ID and the lesson's name, and the attachment page would print
		// their display name beside the picture. The status hides the record; the
		// generated name hides the file, because a direct address under
		// `/wp-content/uploads/` is served whatever the status says - which is exactly
		// what the spec's assumption 6.3 needs, since Airtable fetches that address
		// itself. The sponsor application stores a stranger's logo the same way.
		$id = WPCPM_Image_Upload::store(
			$accepted,
			$spec['label'],
			(int) $student_id,
			$spec['label'],
			array(
				'private'        => true,
				'generated_name' => true,
			)
		);

		if ( is_wp_error( $id ) ) {
			return 0;
		}

		$url = wp_get_attachment_url( (int) $id );

		// A stored file with no address is no use to Airtable, which fetches it, and none to
		// the card, which links it. The row goes rather than sitting in the Media Library
		// with nothing pointing at it.
		if ( ! is_string( $url ) || '' === $url ) {
			wp_delete_attachment( (int) $id, true );

			return 0;
		}

		return (int) $id;
	}

	/**
	 * Whether an entry of an enrollment's `files` is a picture, as `WPCPM_People_Files::images_of()` reads one: an
	 * attachment above 0, or a picture in the private store.
	 *
	 * @param mixed $entry An entry.
	 * @return bool
	 */
	private static function is_picture( $entry ) {
		return self::is_attachment( $entry ) || WPCPM_Report_Pictures::is_picture( $entry );
	}

	/**
	 * Whether an entry of an enrollment's `files` names a picture in the Media Library: an attachment above 0 and no
	 * stored private file.
	 *
	 * @param mixed $entry An entry.
	 * @return bool
	 */
	private static function is_attachment( $entry ) {
		return is_array( $entry ) && ! isset( $entry['path'] ) && isset( $entry['attachment'] ) && is_numeric( $entry['attachment'] ) && (int) $entry['attachment'] > 0;
	}

	/**
	 * What names each picture in an enrollment's `files`: an attachment's ID, a private picture's path.
	 *
	 * @param array $files Column => list of entries.
	 * @return array<int|string>
	 */
	private static function picture_names( array $files ) {
		return array_values( array_unique( array_map( array( __CLASS__, 'picture_name' ), self::picture_entries( $files ) ), SORT_REGULAR ) );
	}

	/**
	 * What names a picture: its attachment's ID, or its path in the private store.
	 *
	 * @param array $entry A picture's entry (`is_picture()`).
	 * @return int|string
	 */
	private static function picture_name( array $entry ) {
		return self::is_attachment( $entry ) ? (int) $entry['attachment'] : (string) $entry['path'];
	}

	/**
	 * The picture entries of an enrollment's `files`, in their order.
	 *
	 * @param array $files Column => list of entries.
	 * @return array[]
	 */
	private static function picture_entries( array $files ) {
		$entries = array();

		foreach ( $files as $list ) {
			foreach ( is_array( $list ) ? $list : array() as $entry ) {
				if ( self::is_picture( $entry ) ) {
					$entries[] = $entry;
				}
			}
		}

		return $entries;
	}

	/**
	 * Delete each of these pictures that the card stored itself and nothing names any more, once the site keeps the
	 * record. A picture is deleted only when all four hold, and otherwise left where it is, its entry taken off
	 * `files` all the same:
	 *
	 * - its entry's `airtable` is empty: a copy of an Airtable attachment is the fill's, kept in its registry
	 *   (`WPCPM_People_Files::OPT`) and handed again to every row whose cell holds it, so one taken off an enrollment
	 *   stays there for the way back and a later fill;
	 * - its author is the card's student: the card deletes nothing somebody else stored or holds;
	 * - the account's own map from before the move (`META_IMAGES`, read again on the way back) does not name it;
	 * - no enrollment the account authors names it in its `files`, at any status, removed ones included, each read
	 *   again here, after the change was written or refused.
	 *
	 * So a picture an enrollment still names, the one the card draws included when its patch was refused, is never
	 * deleted, and one the card stored for a patch refused, named by nothing, is.
	 *
	 * A picture in the private store has no author, so each of its files goes only when no enrollment at all names it
	 * (`WPCPM_Report_Pictures::forget_unnamed()`), whoever holds that enrollment.
	 *
	 * @param int     $student_id Student user ID.
	 * @param array[] $entries    The picture entries a save or a Remove let go of, and those it stored.
	 */
	private static function let_go_pictures( $student_id, array $entries ) {
		$paths = array();

		foreach ( $entries as $entry ) {
			$paths = array_merge( $paths, class_exists( 'WPCPM_Report_Pictures' ) ? WPCPM_Report_Pictures::paths_of( $entry ) : array() );
		}

		if ( array() !== $paths ) {
			WPCPM_Report_Pictures::forget_unnamed( $paths );
		}

		$named = array_values( self::images( $student_id ) );
		$posts = get_posts(
			array(
				'post_type'        => WPCPM_Enrollments::POST_TYPE,
				'post_status'      => WPCPM_Enrollments::ALL_STATUSES,
				'author'           => (int) $student_id,
				'fields'           => 'ids',
				'numberposts'      => -1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
			)
		);

		foreach ( (array) $posts as $post_id ) {
			$enrollment = WPCPM_Enrollments::get( (int) $post_id );

			if ( null !== $enrollment && is_array( $enrollment['files'] ) ) {
				$named = array_merge( $named, self::picture_names( $enrollment['files'] ) );
			}
		}

		$asked = array();

		foreach ( $entries as $entry ) {
			$id = self::is_picture( $entry ) ? self::picture_name( $entry ) : 0;

			if ( ! is_int( $id ) || 0 === $id || isset( $asked[ $id ] ) ) {
				continue;
			}

			$asked[ $id ] = true;

			if ( isset( $entry['airtable'] ) && '' !== trim( (string) $entry['airtable'] ) ) {
				continue;
			}

			if ( in_array( $id, $named, true ) ) {
				continue;
			}

			$post = get_post( $id );

			if ( ! $post || 'attachment' !== $post->post_type || (int) $post->post_author !== (int) $student_id ) {
				continue;
			}

			wp_delete_attachment( $id, true );
		}
	}

	/**
	 * Take one screenshot off the record: off this site, and out of the program records.
	 *
	 * **The base is emptied first and the site's copy goes only if that worked.** The save wrote
	 * this site's public URL into the base, so there is no original to come back to; a file
	 * deleted here while that URL still stood in the base would leave the record pointing at a
	 * picture nobody can fetch again, and the sponsor logo's Remove is written the same way for
	 * the same reason.
	 *
	 * Once the site keeps the record, the picture is taken off the enrollment the card draws (`remove_on_site()`), and
	 * nothing is asked of Airtable. While the record is frozen nothing is removed, in either mode, and nothing is said
	 * of it but the card's standing line, since a Remove posts nothing typed to keep.
	 */
	public static function handle_image_remove() {
		$student_id = isset( $_POST['student'] ) ? absint( wp_unslash( $_POST['student'] ) ) : 0;

		check_admin_referer( self::ACTION_REMOVE_IMAGE . '_' . $student_id );

		if ( ! self::user_can_edit( $student_id ) ) {
			wp_die( esc_html__( 'You cannot change that report form.', 'wpcredits-program-manager' ), 403 );
		}

		// The card's own record, never one a request names: in site mode the enrollment the card draws.
		$record = self::record_of( $student_id );

		if ( '' === $record ) {
			self::bounce( 'report-no-record', self::FROM_FORM, $student_id );
		}

		// While the record is frozen for the move nothing is removed, here or from the program records. The frozen card
		// draws no Remove, so this comes only from a page opened before the freeze: Remove posts nothing typed, so
		// nothing is kept, and its own outcome says nothing (`message()` holds no notice for it); the card's standing
		// line, drawn once at the top of the card, is the answer.
		if ( class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds() ) {
			self::bounce( 'report-image-frozen', self::FROM_FORM, $student_id );
		}

		$asked = isset( $_POST['field'] ) ? sanitize_key( wp_unslash( $_POST['field'] ) ) : '';

		if ( self::on_site() ) {
			self::remove_on_site( $student_id, $record, $asked );
		}

		$program = WPCPM_Students_Sync::get_program( $student_id );
		$fields  = self::fields( self::track_of( $program, $student_id ) );
		$stored  = self::images( $student_id );
		$column  = '';

		foreach ( $fields as $name => $spec ) {
			if ( isset( $spec['type'] ) && 'image' === $spec['type'] && self::key( $name ) === $asked ) {
				$column = $name;
				break;
			}
		}

		// A key naming no screenshot question on this student's own track, or a question this
		// site holds no file for. Either way there is nothing here to take back, and the base's
		// cell is not this button's to empty: the control only draws it over a file the site
		// stored itself.
		if ( '' === $column || empty( $stored[ $column ] ) ) {
			self::bounce( 'report-image-none', self::FROM_FORM, $student_id );
		}

		$settings = WPCPM_Settings::get();
		$airtable = new WPCPM_Airtable( $settings );
		$written  = $airtable->update_records(
			$settings['reports_table'],
			array(
				array(
					'id'     => $record,
					'fields' => array( $column => array() ),
				),
			)
		);

		if ( is_wp_error( $written ) ) {
			self::bounce( 'report-image-kept', self::FROM_FORM, $student_id );
		}

		$deleted = wp_delete_attachment( (int) $stored[ $column ], true );

		// The count the last sync left says the base holds a file for this question, and it no
		// longer does - the PATCH above went through whatever happened to the file. Without this
		// the control would go straight from the picture to "1 file on record in Airtable" and
		// stay there until a sync happened to run.
		WPCPM_Students_Sync::forget_report_file( $student_id, $column );

		self::forget( $record );

		// **A delete that did not happen keeps its map entry.** `wp_delete_attachment()` answers
		// false when the row will not go, and dropping the entry anyway would leave a file in the
		// uploads directory with nothing on this site naming it - unfindable, undeletable from
		// here, and still fetchable by anyone holding its address. Keeping the entry means the
		// question still shows the picture and still offers Remove, so the next press finishes
		// what this one started; the PATCH it repeats empties a cell that is already empty.
		if ( false === $deleted || null === $deleted ) {
			self::bounce( 'report-image-partly', self::FROM_FORM, $student_id );
		}

		unset( $stored[ $column ] );
		update_user_meta( (int) $student_id, self::META_IMAGES, $stored );

		self::bounce( 'report-image-removed', self::FROM_FORM, $student_id );
	}

	/**
	 * Take one screenshot off the enrollment the card draws, once the site keeps the record, and leave.
	 *
	 * The enrollment is the one `enrollment_key()` names, found again here and refused unless it is the student's own.
	 * The question must be one of its track's screenshot questions and hold a picture in the enrollment's `files`, else
	 * `report-image-none`. Its pictures leave `files` in one `WPCPM_Enrollments::patch()`, on the `student` ground for
	 * the student's own Remove and the `manager` ground for anyone else's, a stored private file of the question
	 * staying; a patch that did not write `files` is `report-image-kept`. Then each picture taken off is deleted only
	 * when the card stored it and nothing else names it (`let_go_pictures()`): a copy of an Airtable file, another
	 * account's file, or one the account's map or another of its enrollments names stays. Nothing is asked of Airtable,
	 * the account's map is not written, and the sync's count is not touched: the views count the enrollment's files.
	 *
	 * A delete that fails still answers `report-image-removed`, which is true of the record: the file is left, private
	 * and its author the student, and goes with the person's data when that is erased.
	 *
	 * @param int    $student_id The student whose card it is.
	 * @param string $key        The enrollment's key, from `enrollment_key()`.
	 * @param string $asked      The form key of the question, as posted.
	 */
	private static function remove_on_site( $student_id, $key, $asked ) {
		$post_id    = WPCPM_Enrollments::find_by_key( $key );
		$enrollment = $post_id > 0 ? WPCPM_Enrollments::get( $post_id ) : null;

		if ( null === $enrollment || $enrollment['removed'] || (int) $enrollment['user_id'] !== (int) $student_id ) {
			self::bounce( 'report-no-record', self::FROM_FORM, $student_id );
		}

		$fields = self::fields( is_string( $enrollment['track'] ) ? trim( $enrollment['track'] ) : '' );
		$files  = is_array( $enrollment['files'] ) ? $enrollment['files'] : array();
		$column = '';

		// The Remove was pressed on these files: one made meanwhile, on this question or another, is not taken with them.
		$files_was = $files;

		foreach ( $fields as $name => $spec ) {
			if ( isset( $spec['type'] ) && 'image' === $spec['type'] && self::key( $name ) === $asked ) {
				$column = $name;
				break;
			}
		}

		$pictures = '' === $column || ! isset( $files[ $column ] ) ? array() : self::picture_entries( array( $files[ $column ] ) );

		if ( array() === $pictures ) {
			self::bounce( 'report-image-none', self::FROM_FORM, $student_id );
		}

		$left = array();

		foreach ( is_array( $files[ $column ] ) ? $files[ $column ] : array() as $entry ) {
			if ( ! self::is_picture( $entry ) ) {
				$left[] = $entry;
			}
		}

		if ( array() === $left ) {
			unset( $files[ $column ] );
		} else {
			$files[ $column ] = $left;
		}

		$actor  = get_current_user_id();
		$result = WPCPM_Enrollments::patch( $post_id, array( 'files' => $files ), $actor, (int) $actor === (int) $student_id ? 'student' : 'manager', array( 'files' => $files_was ) );

		// A refusal that left the files written is a Remove made; any other leaves the picture where it was.
		$data    = is_wp_error( $result ) ? $result->get_error_data() : null;
		$written = is_wp_error( $result ) ? ( is_array( $data ) && isset( $data['changes'] ) && is_array( $data['changes'] ) ? $data['changes'] : array() ) : $result;

		if ( ! isset( $written['files'] ) ) {
			self::bounce( 'report-image-kept', self::FROM_FORM, $student_id );
		}

		self::let_go_pictures( $student_id, $pictures );

		self::bounce( 'report-image-removed', self::FROM_FORM, $student_id );
	}

	/**
	 * What was typed for the WordPress.org profile, as the profile's address when it is a username alone, or the address
	 * of one of the profile's own pages, such as the one where its owner edits it: the question takes each, and the
	 * record keeps the profile's address. Any other address, an unreadable value and the answer to any other question go
	 * through as they are.
	 *
	 * @param string $name The question's column.
	 * @param mixed  $raw  Posted value.
	 * @return mixed
	 */
	private static function profile_typed( $name, $raw ) {
		if ( ! is_string( $raw ) || WPCPM_Mentors_Sync::fields()['report_profile'] !== $name ) {
			return $raw;
		}

		$page = '#^\s*(?:https?://)?' . preg_quote( 'profiles.wordpress.org', '#' ) . '/(?!profile/)[A-Za-z0-9._-]+/(?:profile|settings|activity|badges|notifications|messages)(?:[/?\#]\S*)?\s*\z#i';

		if ( 1 !== preg_match( '/^\s*@?[A-Za-z0-9._-]+\s*\z/', $raw ) && 1 !== preg_match( $page, $raw ) ) {
			return $raw;
		}

		$username = WPCPM_Mentors_Sync::wporg_username( $raw );

		// The site's own addresses have the shape of a username and name nobody.
		if ( in_array( $username, array( 'wordpress.org', 'www.wordpress.org', 'profiles.wordpress.org' ), true ) || 1 !== preg_match( '/[a-z0-9]/', $username ) ) {
			return $raw;
		}

		return 'https://profiles.wordpress.org/' . $username . '/';
	}

	/**
	 * A submitted value, in the shape Airtable takes, or a refusal with its reason (1.123.58, CARD-02).
	 *
	 * The rules live in `WPCPM_Field_Value`, shared with the feedback forms. This passes the form's
	 * own text cap so nothing a student can type got shorter when the rules moved.
	 *
	 * @param mixed $raw  Posted value.
	 * @param array $spec Field spec.
	 * @return array{ok:bool,value:mixed,problem:string}
	 */
	private static function clean_result( $raw, array $spec ) {
		$spec['max_text'] = self::MAX_TEXT;

		// This form calls a single select's list `options`, because that is what the control
		// prints; the shared rules call it `choices`, because that is what Airtable calls a
		// column's list. Translated here rather than renaming either: the word each of them
		// uses is the right word where it is used.
		if ( isset( $spec['options'] ) ) {
			$spec['choices'] = (array) $spec['options'];
		}

		return WPCPM_Field_Value::clean( $raw, $spec );
	}


	/**
	 * A form key for an Airtable field name.
	 *
	 * Airtable names contain spaces, slashes and colons, none of which belong in a form key - and
	 * `Company ` ends in a space, which would be lost in transit and take the field with it.
	 *
	 * @param string $name Airtable field name.
	 * @return string
	 */
	public static function key( $name ) {
		return 'f' . substr( md5( (string) $name ), 0, 12 );
	}

	/**
	 * Back to the student page with a message.
	 *
	 * A save from the hours box lands on *My course*, where the box is, and the box says the
	 * outcome; every other lands on the form (1.123.58, CARD-08).
	 *
	 * @param string $status     Outcome flag.
	 * @param string $from       `FROM_HOURS` or `FROM_FORM`.
	 * @param int    $student_id The student whose card the form was on.
	 */
	private static function bounce( $status, $from, $student_id ) {
		WPCPM_Flash::set( 'report', $status );
		WPCPM_Flash::set( 'report-from', self::FROM_HOURS === $from ? self::FROM_HOURS : self::FROM_FORM );

		wp_safe_redirect( self::back_url( $from, $student_id ) );
		exit;
	}

	/**
	 * The address of the card a save was posted from: *My course* for the hours box, the form for the rest.
	 *
	 * @param string $from       `FROM_HOURS` or `FROM_FORM`.
	 * @param int    $student_id The student whose card the form was on.
	 * @return string
	 */
	private static function back_url( $from, $student_id ): string {
		$hours = self::FROM_HOURS === $from;

		// Back to the card the form was on: an Administrator keeps the student they were viewing (1.123.99).
		$managed = WPCPM_Students_Dashboard::managed_student( (int) $student_id );
		$url     = $hours
			? WPCPM_Students_Dashboard::view_card_url( 'module-course', $managed, 'wpcpm-module-' . WPCPM_Students_Dashboard::MODULE_COURSE )
			: WPCPM_Students_Dashboard::view_card_url( 'report-form', $managed, 'wpcpm-report-form' );

		// A copy with no published page keeps the address the form always went back to.
		return '' !== $url ? $url : WPCPM_Students_Dashboard::card_url( $student_id ) . ( $hours ? '#wpcpm-module-' . WPCPM_Students_Dashboard::MODULE_COURSE : '#wpcpm-report-form' );
	}

	/**
	 * The message for an outcome flag.
	 *
	 * @param string $status Outcome flag.
	 * @return array{0:string,1:string}|array
	 */
	public static function message( $status ) {
		$messages = array(
			'report-saved'         => array( 'success', __( 'Your report form is saved, and your mentor can see it.', 'wpcredits-program-manager' ) ),
			'report-nothing'       => array( 'error', __( 'Nothing was submitted, so nothing changed.', 'wpcredits-program-manager' ) ),
			'report-no-record'     => array( 'error', __( 'Your record could not be found in the program data, so there is nothing to save to.', 'wpcredits-program-manager' ) ),
			'report-refused'       => array( 'error', __( 'Airtable did not take your report. Your answers are still in the form below: save it again in a moment.', 'wpcredits-program-manager' ) ),
			// The site's own record did not take the save, the person's lock held or a write refused: never printed.
			'report-site-refused'  => array( 'error', __( 'Your report was not saved just now. Your answers are still in the form below: save it again in a moment.', 'wpcredits-program-manager' ) ),
			// Each answer that could not be read is named at its field, under the summary (1.123.58).
			'report-partly'        => array( 'error', __( 'The rest was saved. The answers marked below need a change.', 'wpcredits-program-manager' ) ),
			'report-rejected'      => array( 'error', __( 'Nothing was saved. The answers marked below need a change.', 'wpcredits-program-manager' ) ),
			// The screenshots. Each says what to do next, because every one of these is
			// something the student can act on rather than something that has gone wrong.
			'report-image-refused' => array(
				'error',
				sprintf(
					/* translators: 1: the least width in pixels, 2: the longest side in pixels, 3: the size ceiling in kilobytes. */
					__( 'Saved, except for one or more screenshots. A screenshot has to be a PNG, JPEG or WebP picture, at least %1$d pixels wide, with no side longer than %2$d pixels, and no more than %3$d KB. Export it again and try that one on its own.', 'wpcredits-program-manager' ),
					WPCPM_Image_Upload::MIN_WIDTH,
					WPCPM_Image_Upload::MAX_SIDE,
					self::IMAGE_MAX_KB
				),
			),
			'report-images-busy'   => array(
				'error',
				sprintf(
					/* translators: %d: how many screenshots a student may upload in a day. */
					__( 'Your answers were saved, but the screenshots were not: this site takes %d screenshot uploads per student per day, and today\'s are used up. They will be accepted again tomorrow.', 'wpcredits-program-manager' ),
					self::IMAGES_PER_DAY
				),
			),
			'report-image-removed' => array( 'success', __( 'That screenshot is removed, here and from the program records.', 'wpcredits-program-manager' ) ),
			'report-image-partly'  => array( 'error', __( 'That screenshot is removed from the program records, but this site could not delete its own copy, so it is still shown here. Press Remove again.', 'wpcredits-program-manager' ) ),
			'report-image-kept'    => array( 'error', __( 'The screenshot was left in place: the program records could not be told to drop it. Try again.', 'wpcredits-program-manager' ) ),
			'report-image-none'    => array( 'error', __( 'There is no screenshot of yours on that question, so there was nothing to remove.', 'wpcredits-program-manager' ) ),
			// A save refused while the record is frozen for the move: until when, on the reader's clock, and that what was
			// typed is kept. A screenshot it carried is not kept, and the sentence names none.
			'report-frozen'        => array( 'error', class_exists( 'WPCPM_People_Freeze' ) ? WPCPM_People_Freeze::sentence() : '' ),
		);

		// Lifted since the save was refused: nothing is said, and the form is drawn from what was typed.
		if ( isset( $messages[ $status ] ) && '' === $messages[ $status ][1] ) {
			return array();
		}

		return isset( $messages[ $status ] ) ? $messages[ $status ] : array();
	}

	/**
	 * The outcome flag on this request, if any.
	 *
	 * @return string
	 */
	public static function status() {
		return sanitize_key( (string) WPCPM_Flash::take( 'report' ) );
	}
}
