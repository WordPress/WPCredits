<?php
/**
 * What the abilities answer, and the schemas that say so.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The answers of Claude access: Phase A's four (1.123.30), counts, institution names, stages and labels,
 * with an institution's talks, partnership notes and sign-up answers, and the schools assigned to the asking
 * account, since the design of 15 December 2026, and an institution's contact, since its amendment of
 * 17 December 2026; and Phase B's lookups of people, which point to a person by record ID and never by name.
 *
 * Each builder reads what the plugin already keeps and the dashboards already show, through the reader the
 * dashboard itself uses, so Claude's number and the screen's cannot differ: the Programs and Sponsors cards,
 * the attention strip and the syncs' health, the Engagement tab's report, the institutions and roster
 * indexes, the sponsors store, the mentor application feed, the published outcome figures and the cards the
 * students sync keeps on the students' accounts, the Partnership card with its notes, and the institution sign-up
 * form's answers. Nothing here calls Airtable, WordPress.org or any other address. Every builder reads,
 * except the two that write for the signed-in student and nobody else (`student_message()` and
 * `mentor_note()`), which hand the words to the student questions module. Every answer says when its
 * sources were read, so "as of" is always known.
 *
 * Those two are not registered as abilities: they need a signed-in student, and the MCP address lets in
 * only Administrators (OWASP review of 27 November 2026, finding 5). They stay, with their schemas and
 * tests, for a server a student can reach. Registering them again also means putting back the frame's
 * handling of a write that 1.123.103 added to `WPCPM_Abilities`: a permission check for a student, the
 * module's refusals passed on by `answer()`, and a log row with no input.
 *
 * A builder returns what `WPCPM_Abilities::answer()` takes: `answer`, the array the caller gets, and
 * `records`, the record ID of every record-shaped row the answer carries and nothing else (never a name,
 * never a stage). The two writing builders return the module's `WP_Error` when its rule refuses the account;
 * every other builder never returns an error: nothing found is an answer with an empty list, and input it
 * cannot read is ignored as if it were absent, since core's schema check has already refused malformed input
 * before the build runs. A reader that throws is `answer()`'s to turn into its one fixed sentence.
 *
 * A lookup of the mentor applications (`applications()`) points to an applicant by the application's
 * reference and gives five of the closed answers the form keeps (country, the teacher question, languages,
 * contribution areas, hours a week), the day received, the state and the days in it, whether the address is
 * confirmed and the duplicate and held flags. The applicant's name, address and profile, the free-text answer,
 * the history's notes, the checks' signals and the consent evidence never leave: the application's answers
 * and signals are loaded whole, as their accessors give them, and the builder takes five answers and one
 * signal from them by key.
 *
 * The mentors' hours (`mentor_hours()`) come as sums by contribution area and never of one mentor: an area with
 * fewer than five of them, in the period or in one of its months, gives its name alone, and the answer holds no total
 * to work the rest out by.
 *
 * Three rules hold for every field, and the tests pin each:
 *
 * - **No person, but in written text and an institution's contact.** The person who accepted an
 *   institution's agreement, an account that acts for it, a student, a mentor, a sponsor's contact and the
 *   words of a sync's error never leave: the answers count them, leave them out or, in a lookup of people,
 *   give their record IDs (the product owner's decision of 25 October 2026). A partnership note, a next step and a
 *   permitted sign-up answer are given as written, with email addresses and phone numbers hidden
 *   (`masked()`), so a name written in one goes out (the product owner, 15 December 2026). An institution's
 *   contact goes out as one field: the contact person and their email address of its Partnership card, else of
 *   its sign-up form, never masked (`contact_of()`, the product owner, 17 December 2026,
 *   WordPress/WPCredits#329). The contact's role, the signer and their title never do. No code here so
 *   much as names a field that holds a person, but two methods: `people_matching()`, which reads the
 *   address key and the username of a roster row to compare them with what was asked and gives back record
 *   IDs, and `contact_of()`, which reads the contact of the Partnership card and of the sign-up form. A lookup of
 *   a mentor (`mentor()`) hands what was
 *   asked to the command's own lookup of an account and reads of the account its Mentors record ID, its
 *   list of students and when it was written, of each student the record ID, status, hours, start and
 *   whether past, and of the mentor's row of the Engagement report its flags and two times.
 * - **Typed text is cleaned.** Every string a person or a sync wrote (an institution's name, a stage, a
 *   country, a city, a track or tier label, a next step, a partnership note, a sign-up answer or a contact)
 *   goes through `WPCPM_Abilities::text()` before masking and cutting where applicable, so it is one line
 *   without control or zero-width characters, at most 120 characters except next steps (200), partnership notes
 *   and sign-up answers (1,500), guide passages (600) and a contact's email address, which is never cut.
 * - **Times are ISO 8601 in UTC,** or null when the source has never been read, through
 *   `WPCPM_Abilities::time()`.
 *
 * The three lookups give each person or school the address of its page on the site, as an Administrator
 * opens it: a Student Report Card, a Mentor Report Card, an institution's page on the Institution Dashboard.
 * Each is the page's permalink with an account's ID or a record ID, made by the page's own helper where it
 * has one, never from text in a record, so it is no typed text; it is null where there is no page to open.
 *
 * A map whose keys are data (the tracks by label, the institutions by stage, the sponsors by tier) is built
 * with `map()`, so an empty one is `{}` in the JSON and never `[]`, which a client checking the answer
 * against its object schema would refuse.
 *
 * The schemas live beside the builders they describe, and `WPCPM_Abilities::definitions()` hands them to
 * the Abilities API. An object with fixed keys is closed (`additionalProperties` false) and names every key
 * it can hold; a map says what its values are instead, as its keys are not known until the answer is built.
 */
class WPCPM_Ability_Answers {

	/** The longest name an account can have, in characters: the length of WordPress's own column. */
	const NAME_MAX = 250;

	/** The longest name a question may give: an account's, with the card's note beside it. */
	const ASKED_MAX = 300;

	/** The outcome figures an answer may carry, as the homepage shows them. */
	const FIGURES = array( 'graduation', 'recommend', 'keep' );

	/**
	 * The Engagement tab's headline figures, in the order its report lists them. The report's summary is
	 * passed on key for key, each an integer; a key the report grows later is left out until this list and
	 * the schema name it.
	 */
	const ENGAGEMENT_KEYS = array( 'active', 'signed_in', 'seen_30', 'seen_7', 'never', 'acted', 'idle', 'with_students', 'with_students_hours', 'with_students_link', 'with_students_notes', 'with_students_seen_30', 'calls_held', 'calls_upcoming', 'calls_noted', 'sessions_held', 'sessions_upcoming', 'sessions_noted', 'staff' );

	/** The most institutions one lookup returns. */
	const MATCHES_MAX = 5;

	/** The stage of a record marked Spam, as `WPCPM_Institutions::STAGE_SPAM` names it (kept here, the module can be off). */
	const SPAM_STAGE = 'SPAM';

	/** The fewest characters of a name a lookup searches for. */
	const NAME_MIN = 3;

	/** The most characters a lookup of a student takes: room for a WordPress.org profile address. */
	const WHO_MAX = 200;

	/** The most choices of one pick (the languages, the contribution areas) an application's row lists. */
	const PICKED_MAX = 50;

	/** The most characters of a guide passage's text an answer carries. */
	const PASSAGE_MAX = 600;

	/** The most characters of the search words, the input schema's own bound. */
	const SEARCH_MAX = 200;

	/** The audiences a guide search may take as its home guide: the five, never `public`. */
	const HOME_AUDIENCES = array( 'student', 'mentor', 'institution', 'sponsor', 'administrator' );

	/** The six audiences the ranking reads: only an Administrator's account reaches the ability. */
	const SEARCH_AUDIENCES = array( 'student', 'mentor', 'institution', 'sponsor', 'administrator', 'public' );

	/** The most passages a guide search returns. */
	const PASSAGES_MAX = 5;

	/** The groups a roster puts an institution's students in. */
	const GROUPS = array( 'registered', 'current', 'waiting', 'finished', 'not_started' );

	/**
	 * The stage an institution with none is named by and counted under. It is data, a key of the answer
	 * as the stages typed into the records are, so it is not translated: the answer reads the same whatever
	 * language the account that asks reads the site in.
	 */
	const NO_STAGE = 'No stage';

	/** The column a registration keeps the preferred language under, spelled as the program's records spell it. */
	const COLUMN_LANGUAGE = 'Prefered language';

	/** The column a registration keeps the course asked for under. */
	const COLUMN_COURSE = 'Requested track';

	/** The column a registration keeps the expected hours under. */
	const COLUMN_HOURS = 'Total hours';

	/** The column a registration keeps the languages the student speaks under. */
	const COLUMN_LANGUAGES = 'Languages';

	/** The column a registration keeps the department or area of study under. */
	const COLUMN_STUDY = 'Your field of study';

	/** How many people or institutions a page of a list holds. */
	const PAGE_ROWS = 25;

	/** The highest page number a list takes: past it a number is no page, and is neither answered nor kept in the log. */
	const PAGE_LAST = 1000000;

	/** What a quiet student was last seen doing, by `WPCPM_Student_Activity::times()`'s kinds. */
	const SEEN = array( 'sign_in', 'visit', 'report', 'edited', 'talked', 'call' );

	/*
	 * --------------------------------------------------------------------
	 * The builders
	 * --------------------------------------------------------------------
	 */

	/**
	 * `wpcpm/search-guides`: the passages of the site's guides, its FAQ and the handbook that best match
	 * English search words, ranked by the guide index. No model is called.
	 *
	 * The ranking reads all six audiences, since only an Administrator's account reaches the ability, less
	 * the public pages that account may not be given now (`WPCPM_Guide_Sources::excluded_for()`); the
	 * input's audience is the home guide, whose passages the ranking lifts. `indexed_at` is the latest time
	 * any source was indexed, '' when the index holds none. It names no record, so its log row counts none.
	 *
	 * @param mixed $input `words` and, optionally, `audience`.
	 * @return array `answer` (`passages`, `indexed_at`) and `records` (empty).
	 */
	public static function guides( $input = null ) {
		$input = is_array( $input ) ? $input : array();
		$words = self::passage_text( isset( $input['words'] ) ? $input['words'] : '', self::SEARCH_MAX );
		$home  = isset( $input['audience'] ) && is_string( $input['audience'] ) && in_array( $input['audience'], self::HOME_AUDIENCES, true ) ? $input['audience'] : '';

		$passages   = array();
		$indexed_at = '';

		if ( class_exists( 'WPCPM_Guide_Search' ) && class_exists( 'WPCPM_Guide_Index' ) ) {
			// A public page the account may not be given now (a draft, a password, a level) is left out, as
			// it is for every asker of Need help?.
			$excluded = class_exists( 'WPCPM_Guide_Sources' ) && '' !== $words ? WPCPM_Guide_Sources::excluded_for() : array();
			$rows     = '' === $words ? array() : WPCPM_Guide_Search::rank( array( $words ), self::SEARCH_AUDIENCES, $home, self::PASSAGES_MAX, $excluded );

			foreach ( $rows as $row ) {
				$passages[] = array(
					'title'   => self::passage_text( isset( $row['title'] ) ? $row['title'] : '', WPCPM_Abilities::TEXT_MAX ),
					'section' => self::passage_text( isset( $row['heading'] ) ? $row['heading'] : '', self::SEARCH_MAX ),
					'url'     => self::passage_text( isset( $row['url'] ) ? $row['url'] : '', WPCPM_Guide_Index::URL_CHARS ),
					'text'    => self::passage_text( isset( $row['body'] ) ? $row['body'] : '' ),
					'source'  => self::passage_text( isset( $row['kind'] ) ? $row['kind'] : '', 20 ),
				);
			}

			$latest = 0;

			foreach ( WPCPM_Guide_Index::sources() as $source ) {
				if ( is_array( $source ) && isset( $source['indexed_at'] ) && is_numeric( $source['indexed_at'] ) ) {
					$latest = max( $latest, (int) $source['indexed_at'] );
				}
			}

			$time       = WPCPM_Abilities::time( $latest );
			$indexed_at = null === $time ? '' : $time;
		}

		return array(
			'answer'  => array(
				'passages'   => $passages,
				'indexed_at' => $indexed_at,
			),
			'records' => array(),
		);
	}

	/**
	 * `wpcpm/post-student-message`: send the signed-in student's question to their mentor. Not registered
	 * now (see the class comment).
	 *
	 * It acts for the signed-in account and for nobody else: the module decides whether that account may send
	 * (`WPCPM_Student_Questions::mentor_of()`) and refuses with its own error, which comes back as it is. A
	 * limit or a repeat is an answer with that state, not an error. The answer holds the question's ID, the
	 * student's and the mentor's record IDs, the state and the time, and never a name, an address, whether an
	 * email went or any of the words written. The text is the module's to clean and cut.
	 *
	 * @param mixed $input `question` and, optionally, `note` and `links`.
	 * @return array|WP_Error `answer` (`question_id`, `student_record_id`, `mentor_record_id`, `state`, `sent_at`)
	 *                        and `records` (the student's, then the mentor's), or the module's error.
	 */
	public static function student_message( $input = null ) {
		$input = is_array( $input ) ? $input : array();
		$sent  = WPCPM_Student_Questions::send(
			get_current_user_id(),
			isset( $input['question'] ) && is_string( $input['question'] ) ? $input['question'] : '',
			isset( $input['note'] ) && is_string( $input['note'] ) ? $input['note'] : '',
			isset( $input['links'] ) && is_array( $input['links'] ) ? $input['links'] : array()
		);

		if ( is_wp_error( $sent ) ) {
			return $sent;
		}

		$student = isset( $sent['student_record_id'] ) ? WPCPM_Abilities::text( $sent['student_record_id'] ) : '';
		$mentor  = isset( $sent['mentor_record_id'] ) ? WPCPM_Abilities::text( $sent['mentor_record_id'] ) : '';

		return array(
			'answer'  => array(
				'question_id'       => isset( $sent['question_id'] ) ? (int) $sent['question_id'] : 0,
				'student_record_id' => $student,
				'mentor_record_id'  => $mentor,
				'state'             => isset( $sent['state'] ) ? (string) $sent['state'] : '',
				'sent_at'           => WPCPM_Abilities::time( isset( $sent['sent_at'] ) ? $sent['sent_at'] : 0 ),
			),
			'records' => array_values(
				array_filter(
					array( $student, $mentor ),
					static function ( $value ) {
						return '' !== $value;
					}
				)
			),
		);
	}

	/**
	 * `wpcpm/add-mentor-note`: write a note for the signed-in student's mentor, as Need help? notes are written.
	 * Not registered now (see the class comment).
	 *
	 * As `student_message()`: the signed-in account only, the module's refusal unchanged, a limit or a repeat an
	 * answer, and no name, address or text in what goes out.
	 *
	 * @param mixed $input `text`.
	 * @return array|WP_Error `answer` (`note_id`, `student_record_id`, `state`, `written_at`) and `records` (the
	 *                        student's, then the mentor's), or the module's error.
	 */
	public static function mentor_note( $input = null ) {
		$input   = is_array( $input ) ? $input : array();
		$written = WPCPM_Mentor_Notes::add_need_help_note(
			get_current_user_id(),
			isset( $input['text'] ) && is_string( $input['text'] ) ? $input['text'] : ''
		);

		if ( is_wp_error( $written ) ) {
			return $written;
		}

		$student = isset( $written['student_record_id'] ) ? WPCPM_Abilities::text( $written['student_record_id'] ) : '';

		// The log row names the mentor's record too (Ruling 11); the answer holds none.
		$who    = WPCPM_Student_Questions::mentor_of( get_current_user_id() );
		$mentor = is_array( $who ) && isset( $who['mentor_record'] ) ? WPCPM_Abilities::text( $who['mentor_record'] ) : '';

		return array(
			'answer'  => array(
				'note_id'           => isset( $written['note_id'] ) ? (int) $written['note_id'] : 0,
				'student_record_id' => $student,
				'state'             => isset( $written['state'] ) ? (string) $written['state'] : '',
				'written_at'        => WPCPM_Abilities::time( isset( $written['written_at'] ) ? $written['written_at'] : 0 ),
			),
			'records' => array_values(
				array_filter(
					array( $student, $mentor ),
					static function ( $value ) {
						return '' !== $value;
					}
				)
			),
		);
	}

	/**
	 * A passage of a guide, a title or search words as one clean paragraph: `WPCPM_Abilities::text()`'s
	 * cleaning, with a longer cap than a name's 120 characters.
	 *
	 * @param mixed $value The text.
	 * @param int   $max   The most characters; `PASSAGE_MAX` for a passage's body.
	 * @return string
	 */
	private static function passage_text( $value, $max = self::PASSAGE_MAX ) {
		return WPCPM_Abilities::text( $value, $max );
	}

	/**
	 * `wpcpm/program-counts`: the program's figures for the current semester, as the Administrator Dashboard
	 * counts them.
	 *
	 * The students per track are the Programs card's own numbers, by the track's label; the sponsors are the
	 * Sponsors card's, with how many of the approved are test sponsors; the institutions per stage count the
	 * index's rows. It names no record, so its log row counts none.
	 *
	 * @return array `answer` and `records` (empty).
	 */
	public static function program_counts() {
		$programs = WPCPM_Administrators_Cards::programs();
		$labels   = WPCPM_Administrators_Cards::tracks();
		$mentors  = WPCPM_Mentor_Engagement::report( time() )['summary'];
		$sponsors = WPCPM_Administrators_Cards::sponsors();
		$today    = WPCPM_Mentor_Application_Feed::build()['today'];
		$figures  = WPCPM_Outcome_Figures::published();
		$index    = WPCPM_Institutions_Index::read();

		// A track is named by its label. Two tracks that read the same after cleaning are one key, their
		// numbers added, so an answer never holds a key twice.
		$tracks = array();

		foreach ( (array) $programs['tracks'] as $key => $counts ) {
			$label = WPCPM_Abilities::text( isset( $labels[ $key ] ) ? (string) $labels[ $key ] : (string) $key );

			if ( ! isset( $tracks[ $label ] ) ) {
				$tracks[ $label ] = array(
					'in_progress' => 0,
					'signed_up'   => 0,
				);
			}

			$tracks[ $label ]['in_progress'] += (int) $counts['in_progress'];
			$tracks[ $label ]['signed_up']   += (int) $counts['signed_up'];
		}

		$stages = array();

		// A test institution is in no stage's count, and a stage only test institutions are at is not named.
		foreach ( WPCPM_Institutions_Index::by_stage() as $stage => $rows ) {
			$rows = WPCPM_Test_Institutions::real_keys( (array) $rows );

			if ( empty( $rows ) ) {
				continue;
			}

			$label            = self::stage( $stage );
			$stages[ $label ] = ( isset( $stages[ $label ] ) ? $stages[ $label ] : 0 ) + count( $rows );
		}

		$test = 0;

		foreach ( WPCPM_Sponsors_Index::rows() as $row ) {
			if ( is_array( $row ) && isset( $row['status'] ) && WPCPM_Sponsors_Index::STATUS_APPROVED === $row['status'] && WPCPM_Sponsors_Index::is_test( $row ) ) {
				++$test;
			}
		}

		$tiers = array();

		if ( isset( $sponsors['tiers'] ) && is_array( $sponsors['tiers'] ) ) {
			foreach ( $sponsors['tiers'] as $tier => $count ) {
				$label           = WPCPM_Abilities::text( (string) $tier );
				$tiers[ $label ] = ( isset( $tiers[ $label ] ) ? $tiers[ $label ] : 0 ) + (int) $count;
			}
		}

		// The figures the homepage may show: none at all when no figure may be shown, else those that may.
		$outcomes = array( 'read_at' => WPCPM_Abilities::time( isset( $figures['read'] ) ? $figures['read'] : 0 ) );

		foreach ( self::FIGURES as $name ) {
			if ( isset( $figures['figures'][ $name ] ) ) {
				$outcomes[ $name ] = array(
					'share' => (int) $figures['figures'][ $name ]['share'],
					'count' => (int) $figures['figures'][ $name ]['count'],
					'n'     => (int) $figures['figures'][ $name ]['n'],
				);
			}
		}

		return array(
			'answer'  => array(
				'semester'            => WPCPM_Abilities::text( $programs['semester'] ),
				'students'            => array(
					'tracks'                     => self::map( $tracks ),
					'finished_this_semester'     => (int) $programs['finished'],
					'institutions_with_students' => WPCPM_Test_Institutions::count_real_rows( (array) $programs['rows'], 'record' ),
					'read_at'                    => WPCPM_Abilities::time( $programs['read'] ),
				),
				'mentors'             => array(
					'active' => (int) $mentors['active'],
					'staff'  => (int) $mentors['staff'],
				),
				'institutions'        => array(
					'by_stage' => self::map( $stages ),
					'read_at'  => WPCPM_Abilities::time( $index['read'] ),
				),
				'sponsors'            => array(
					'approved'             => (int) $sponsors['approved'],
					'test_approved'        => $test,
					'with_accounts'        => (int) $sponsors['with_accounts'],
					'live_offers'          => (int) $sponsors['live_offers'],
					'claims_this_semester' => (int) $sponsors['claims_semester'],
					'tiers'                => self::map( $tiers ),
				),
				'mentor_applications' => array(
					'open'             => (int) $today['open'],
					'selected_waiting' => (int) $today['selected'],
				),
				'outcome_figures'     => $outcomes,
			),
			'records' => array(),
		);
	}

	/**
	 * `wpcpm/waiting-for-decision`: what the Administrator Dashboard's attention strip lists, and when each
	 * sync last ran and runs next.
	 *
	 * The tiles are `counts( collect() )`, the call the Administrator Dashboard makes, so Claude's number and the
	 * strip's cannot differ. A tile's `open` is the address its tile opens: its own, or the dashboard page at
	 * the card the tile points to, and empty when there is no published page to open it on. A sync is its key,
	 * its label, its two times and whether it needs a look, and nothing of its progress: the words of an
	 * error are the site's.
	 *
	 * Whether a sync needs a look is the Syncs and health card's own answer, asked of the same entry of
	 * `health()` with the switch `health()` read (Automatic sync, on when it did not say, as the card reads
	 * it), so the number of syncs that say so here is the number on the card. The outcome figures' weekly
	 * read has a rule of its own on the card, and is asked by that rule instead.
	 *
	 * @return array `answer` and `records` (empty).
	 */
	public static function waiting() {
		$tiles  = WPCPM_Administrators_Cards::counts( WPCPM_Administrators_Cards::collect() );
		$health = WPCPM_Administrators_Cards::health();
		$page   = (string) WPCPM_Administrators_Dashboard::page_url();
		$auto   = ! isset( $health['auto_sync'] ) || ! empty( $health['auto_sync'] );
		$list   = array();
		$syncs  = array();

		foreach ( $tiles as $key => $tile ) {
			if ( ! empty( $tile['url'] ) ) {
				$open = (string) $tile['url'];
			} elseif ( '' !== $page && ! empty( $tile['card'] ) ) {
				$open = WPCPM_Administrators_Dashboard::card_url( (string) $tile['card'] );
			} else {
				$open = '';
			}

			$list[] = array(
				'key'   => (string) $key,
				'label' => WPCPM_Abilities::text( $tile['label'] ),
				'count' => (int) $tile['n'],
				'shown' => isset( $tile['shown'] ) ? (string) $tile['shown'] : (string) (int) $tile['n'],
				'open'  => $open,
			);
		}

		foreach ( (array) $health['syncs'] as $key => $sync ) {
			if ( ! is_array( $sync ) ) {
				continue;
			}

			$syncs[] = array(
				'key'        => (string) $key,
				'label'      => WPCPM_Abilities::text( isset( $sync['label'] ) ? $sync['label'] : '' ),
				'last_run'   => WPCPM_Abilities::time( isset( $sync['last'] ) ? $sync['last'] : 0 ),
				'next_run'   => WPCPM_Abilities::time( isset( $sync['next'] ) ? $sync['next'] : 0 ),
				'needs_look' => 'outcome_figures' === $key ? WPCPM_Administrators_Cards::figures_need_look() : WPCPM_Administrators_Cards::sync_needs_look( $sync, $auto ),
			);
		}

		return array(
			'answer'  => array(
				'tiles'           => $list,
				'nothing_waiting' => array() === $list,
				'syncs'           => $syncs,
			),
			'records' => array(),
		);
	}

	/**
	 * `wpcpm/mentor-engagement-summary`: the Engagement tab's headline figures as of a day.
	 *
	 * A day counts as of its last second, 23:59:59 UTC, and never as of a time that has not come: today and
	 * any day after it count as of now, as does a value that is no date (the schema has refused one before the
	 * build runs; a caller that gets here with one is answered as if it had left the date out). The answer
	 * says the time it used.
	 *
	 * @param mixed $input `as_of`, a `Y-m-d` date, or nothing.
	 * @return array `answer` and `records` (empty).
	 */
	public static function engagement( $input = null ) {
		$now  = time();
		$used = $now;

		if ( is_array( $input ) && isset( $input['as_of'] ) && is_string( $input['as_of'] ) && 1 === preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/D', $input['as_of'], $day ) && checkdate( (int) $day[2], (int) $day[3], (int) $day[1] ) ) {
			$end = gmmktime( 23, 59, 59, (int) $day[2], (int) $day[3], (int) $day[1] );

			// A day before the Unix epoch has no time to count as of, and the report takes a time of zero
			// or less for now, so it is left out like any other date that cannot be used.
			if ( $end > 0 ) {
				$used = min( $end, $now );
			}
		}

		$report  = WPCPM_Mentor_Engagement::report( $used );
		$summary = array();

		foreach ( self::ENGAGEMENT_KEYS as $key ) {
			$summary[ $key ] = isset( $report['summary'][ $key ] ) ? (int) $report['summary'][ $key ] : 0;
		}

		return array(
			'answer'  => array(
				'as_of'   => WPCPM_Abilities::time( $used ),
				'summary' => $summary,
			),
			'records' => array(),
		);
	}

	/**
	 * `wpcpm/mentor-hours`: the hours the mentors say they gave in a period by contribution area, as the card Hours by
	 * area on Mentor activity adds them up, and how many answered of how many were asked.
	 *
	 * An area with fewer than `WPCPM_Mentor_Impact::SMALL_AREA` mentors gives its name alone: its hours come close to
	 * saying what one person gave. So does one with as few in any month of a quarter or a semester, since the period less
	 * its other months would give that month away. Those areas come last and by name, as their place in the order would say
	 * something of their hours too, and there is no total, by which they could be worked out. The hours with no area keep
	 * the same rule.
	 *
	 * A period counts its months that are over. One with none over yet, and input that is no period, are answered as the
	 * month just ended, and the answer says the period it used. Mentors were asked about its `months_asked` alone.
	 *
	 * @param mixed $input `period`, a month ("2026-12"), a quarter ("2026-Q4") or a semester ("2026-H2"), or nothing.
	 * @return array `answer` and `records` (empty: it points at nobody).
	 */
	public static function mentor_hours( $input = null ) {
		$now    = WPCPM_Mentor_Hours::now();
		$period = is_array( $input ) && isset( $input['period'] ) && is_string( $input['period'] ) ? $input['period'] : '';
		$months = WPCPM_Mentor_Hours::months_in( $period, $now );

		if ( array() === $months ) {
			$months = WPCPM_Mentor_Hours::ended( $now, 1 );
			$period = $months[0];
		}

		$sums  = WPCPM_Mentor_Hours::sums( WPCPM_Mentor_Hours::mentors(), $months );
		$given = static function ( array $of ) {
			return array(
				'hours'           => $of['held'] ? null : $of['hours'],
				'mentors'         => $of['held'] ? null : $of['mentors'],
				'fewer_than_five' => $of['held'],
			);
		};
		$large = array();
		$small = array();

		foreach ( $sums['areas'] as $area ) {
			$row = array( 'name' => WPCPM_Abilities::text( $area['name'] ) ) + $given( $area );

			if ( $area['held'] ) {
				$small[ strtolower( $row['name'] ) ] = $row;
			} else {
				$large[] = $row;
			}
		}

		ksort( $small, SORT_STRING );

		return array(
			'answer'  => array(
				'as_of'        => WPCPM_Abilities::time( $now ),
				'period'       => $period,
				'months'       => $months,
				'months_asked' => $sums['months'],
				'asking'       => WPCPM_Mentor_Hours::asks(),
				'answered'     => $sums['answered'],
				'asked'        => $sums['asked'],
				'areas'        => array_merge( $large, array_values( $small ) ),
				'no_area'      => $sums['none']['mentors'] > 0 ? $given( $sums['none'] ) : null,
			),
			'records' => array(),
		);
	}

	/**
	 * Clean without cutting, then hide addresses, whole number runs and their extensions.
	 * Unsigned runs need eight digits, signed runs seven; calendar parts can keep an unsigned run.
	 * Callers cut the result to their field's limit.
	 *
	 * @param string $text The original text.
	 * @return string The cleaned, masked text, uncut.
	 */
	public static function masked( $text ) {
		$text = is_string( $text ) ? str_replace( "\u{E000}", '', $text ) : '';
		$text = WPCPM_Abilities::text( $text, PHP_INT_MAX );

		$spans = self::mask_addresses( $text );
		$unit  = '(?:' . self::mask_plus() . '|%[0-9A-Fa-f]{2}|&(?:\#[0-9]+|\#[xX][0-9A-Fa-f]+|[A-Za-z]+);|[^\p{L}\p{Nd}@\x{FF20}])';
		$hour  = '\p{Nd}{1,2}(?:[hH]\p{Nd}{0,2}|[aApP][mM])(?![\p{L}\p{Nd}])';
		// Tokenize once: encoded bytes and references are units, never decimal groups.
		preg_match_all( '~(?<![\p{L}\p{Nd}])rec[A-Za-z0-9]{14}(?![\p{L}\p{Nd}])|' . $hour . '|\p{Nd}++|' . $unit . '|.~u', $text, $found, PREG_OFFSET_CAPTURE );
		$tokens = $found[0];
		$count  = count( $tokens );
		for ( $i = 0; $i < $count; ++$i ) {
			if ( ! preg_match( '/^\p{Nd}/u', $tokens[ $i ][0] ) ) {
				continue;
			}
			$first = $i;
			$last  = $i;
			while ( $last + 1 < $count ) {
				$next  = $last + 1;
				$units = 0;
				while ( $next < $count && $units < 8 && preg_match( '~^' . $unit . '$~uD', $tokens[ $next ][0] ) ) {
					++$next;
					++$units;
				}
				if ( $next >= $count || ! preg_match( '/^\p{Nd}/u', $tokens[ $next ][0] ) ) {
					break;
				}
				$last = $next;
			}
			$i = $last;
			// Include signs and opening brackets at the start, marks and closing brackets at the end.
			while ( $first > 0 ) {
				// An encoded Unicode bracket can span up to four byte tokens.
				$limit = min( 4, $first );
				for ( $size = 1; $size <= $limit; ++$size ) {
					$prefix = implode( '', array_column( array_slice( $tokens, $first - $size, $size ), 0 ) );
					if ( self::mask_prefix_unit( $prefix ) ) {
						$first -= $size;
						continue 2;
					}
				}
				break;
			}
			while ( $first < $last && ( ' ' === $tokens[ $first ][0] || '%20' === $tokens[ $first ][0] ) ) {
				++$first;
			}
			while ( $last + 1 < $count && preg_match( '~^(?:[\p{M}\p{Pe}}>\x{00BB}]|%29|%5[Dd])$~uD', $tokens[ $last + 1 ][0] ) ) {
				++$last;
			}
			$start = $tokens[ $first ][1];
			$end   = $tokens[ $last ][1] + strlen( $tokens[ $last ][0] );
			if ( self::mask_run( substr( $text, $start, $end - $start ) ) === '[phone hidden]' ) {
				$spans[] = array( $start, $end, '[phone hidden]' );
			}
		}
		$text = self::mask_spans( $text, $spans );
		return self::mask_extensions( $text, $unit );
	}

	/**
	 * Find addresses without changing the text seen by the run scanner.
	 *
	 * @param string $text Cleaned text.
	 * @return array Start, end and kind for each address.
	 */
	private static function mask_addresses( $text ) {
		if ( ! preg_match( '~[@\x{FF20}]|%40|%2540|&#0*64;|&#[xX]0*40;|&commat;|(?i:at)~u', $text ) ) {
			return array();
		}
		$label     = '[\p{L}\p{M}\p{Nd}](?:[\p{L}\p{M}\p{Nd}\p{Pd}\x{2212}]*[\p{L}\p{M}\p{Nd}])?';
		$at_form   = '(?:\[ *(?:at|[@\x{FF20}]) *\]|\( *(?:at|[@\x{FF20}]) *\)|\{ *(?:at|[@\x{FF20}]) *\}|< *(?:at|[@\x{FF20}]) *>)';
		$at        = '(?:[@\x{FF20}]|%40|%2540|&#0*64;|&#[xX]0*40;|&commat;|(?i:' . $at_form . '))';
		$dot_plain = '(?:[.\x{FF0E}]|%2[Ee]|%252[Ee]|&#0*46;|&#[xX]0*2[Ee];|&period;)';
		$dot_brack = '(?i:\[ *(?:dot|[.\x{FF0E}]) *\]|\( *(?:dot|[.\x{FF0E}]) *\)|\{ *(?:dot|[.\x{FF0E}]) *\}|< *(?:dot|[.\x{FF0E}]) *>)';
		$space     = '(?: |%20)?';
		$chars     = '[\p{L}\p{M}\p{Nd}._%+=?\x{27}\x{60}!#$&*/^{|}~\p{Pd}\x{2212}\x{FF0B}]';
		$quoted    = '(?:"{2,3}(?:\\\\.|[^"\\\\])*+"{2,3}|"(?:\\\\.|""|[^"\\\\])*+"+|\x{201C}(?:\\\\.|\x{201D}\x{201D}|[^\x{201D}\\\\])*+\x{201D}|\x{201E}(?:\\\\.|\x{201D}\x{201D}|[^\x{201D}\\\\])*+\x{201D}|\x{201E}(?:\\\\.|\x{201C}\x{201C}|[^\x{201C}\\\\])*+\x{201C})';
		$local     = '(?:' . $quoted . '|(?:(?!' . $at . '|%20)' . $chars . '|(?!' . $at . ')\([^()]*\))++)';
		$domain    = '(?:\[[\p{L}\p{Nd}:.]+\]|' . $label . ' ?(?:' . $dot_plain . '|' . $dot_brack . ') ?' . $label . '(?: ?(?:' . $dot_plain . '|' . $dot_brack . ' ?)' . $label . ')*+)';
		// Keep URL query keys outside an address, including keys with dots or brackets.
		$query   = '(?:https?://[^ ?]*\?|[?&])[\p{L}\p{Nd}_.\[\]-]+=';
		$pattern = '~' . $query . '(*SKIP)(*F)|(?i:mailto:)?' . str_replace( '~', '\\~', $local ) . $space . $at . $space . $domain . '~u';
		preg_match_all( $pattern, $text, $found, PREG_OFFSET_CAPTURE );
		$spans = array();
		foreach ( $found[0] as $address ) {
			$spans[] = array( $address[1], $address[1] + strlen( $address[0] ), '[email hidden]' );
		}
		return $spans;
	}

	/**
	 * Merge intersecting spans. A run wholly within an address adds no marker.
	 *
	 * @param string $text  Cleaned text.
	 * @param array  $spans Independently found spans.
	 * @return string
	 */
	private static function mask_spans( $text, $spans ) {
		usort(
			$spans,
			static function ( $a, $b ) {
				return $a[0] <=> $b[0] ? $a[0] <=> $b[0] : $b[1] <=> $a[1];
			}
		);
		$groups = array();
		foreach ( $spans as $span ) {
			$index = count( $groups ) - 1;
			if ( $index < 0 || $span[0] >= $groups[ $index ][1] ) {
				$groups[] = array( $span[0], $span[1], array( $span ) );
			} else {
				$groups[ $index ][1]   = max( $groups[ $index ][1], $span[1] );
				$groups[ $index ][2][] = $span;
			}
		}
		$output = '';
		$offset = 0;
		foreach ( $groups as $group ) {
			$markers = array();
			foreach ( $group[2] as $span ) {
				if ( '[phone hidden]' === $span[2] ) {
					foreach ( $group[2] as $other ) {
						if ( '[email hidden]' === $other[2] && $other[0] <= $span[0] && $other[1] >= $span[1] ) {
							continue 2;
						}
					}
				}
				$markers[] = $span[2];
			}
			$output .= substr( $text, $offset, $group[0] - $offset ) . implode( ' ', array_unique( $markers ) );
			$offset  = $group[1];
		}
		return $output . substr( $text, $offset );
	}

	/**
	 * Hide a nearby extension after a hidden run, but never consume a calendar part.
	 *
	 * @param string $text Text with markers.
	 * @param string $unit The number scanner's unit pattern.
	 * @return string
	 */
	private static function mask_extensions( $text, $unit ) {
		$word   = '[\p{L}\p{M}]{1,12}[.:=\p{Pd}\x{2212}]? *';
		$number = '\p{Nd}{1,7}(?!\p{Nd})';
		return (string) preg_replace_callback(
			'~\[phone hidden\](' . $unit . '{0,24}?(?:' . $word . '){0,2}#? *)(' . $number . '(?:[\p{Pd}\x{2212}/,] *' . $number . ')*)(?![\p{Nd}:]|[./\p{Pd}\x{2212}]\p{Nd}|\. \p{Nd})([\p{Pe}}>\x{00BB}]?)~u',
			static function ( $found ) {
				if ( mb_strlen( $found[1], 'UTF-8' ) > 24 || self::mask_school_year_list( $found[2] ) || in_array( self::mask_part( $found[2] ), array( 'date', 'month year', 'colon time', 'academic year', 'school year' ), true ) ) {
					return $found[0];
				}
				return '[phone hidden]';
			},
			$text
		);
	}

	/**
	 * Plus aliases are atomic units, so an encoding never divides a number run.
	 *
	 * @return string Regex for literal, referenced and percent-encoded plus signs.
	 */
	private static function mask_plus() {
		return '(?:[+\x{FF0B}\x{FE62}\x{207A}]|(?i:%252B|%2B|%EF%BC%8B|%EF%B9%A2|%E2%81%BA|&plus;|&#0*(?:43|8314|65122|65291);|&#x0*(?:2b|207a|fe62|ff0b);))';
	}

	/**
	 * Whether a token or encoded code point may precede the first phone digit.
	 *
	 * @param string $unit One literal or encoded unit.
	 * @return bool
	 */
	private static function mask_prefix_unit( $unit ) {
		if ( preg_match( '~^' . self::mask_plus() . '$~uD', $unit ) ) {
			return true;
		}
		$decoded = html_entity_decode( rawurldecode( $unit ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return 1 === preg_match( '~^[ \p{Ps}{<\x{00AB}]$~uD', $decoded );
	}

	/**
	 * Recognize a leading plus or international 00 prefix, including encoded opening brackets.
	 * The 00 prefix needs another digit; midnight with colons is not a sign.
	 *
	 * @param string $part A run or one of its parts.
	 * @return bool
	 */
	private static function mask_has_sign( $part ) {
		$part = preg_replace( '~' . self::mask_plus() . '~u', '+', $part );
		$part = preg_replace_callback(
			'~(?:%[0-9A-Fa-f]{2})+|&(?:\#[0-9]+|\#[xX][0-9A-Fa-f]+|[A-Za-z]+);~',
			static function ( $found ) {
				$decoded = html_entity_decode( rawurldecode( $found[0] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				return preg_match( '~^[ \p{Ps}{<\x{00AB}]+$~uD', $decoded ) ? $decoded : $found[0];
			},
			$part
		);
		if ( ! preg_match( '~^[\p{Ps}{<\x{00AB} ]*(?:\+|(\p{Nd}{2})(?=\p{Nd}))~u', $part, $found ) ) {
			return false;
		}
		return ! isset( $found[1] ) || 0 === self::mask_decimal( $found[1] );
	}

	/**
	 * Protect complete chains and comma lists even when the general parser calls them years.
	 *
	 * @param string $part Candidate extension number or list.
	 * @return bool
	 */
	private static function mask_school_year_list( $part ) {
		$atom = '\p{Nd}{4}[/\p{Pd}\x{2212}]\p{Nd}{4}';
		if ( ! preg_match( '~^' . $atom . '(?:[/\p{Pd}\x{2212},] *' . $atom . ')*$~uD', $part ) ) {
			return false;
		}
		preg_match_all( '~' . $atom . '~u', $part, $years );
		foreach ( $years[0] as $year ) {
			if ( ! self::mask_school_year( $year ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Judge every part of a number run together. Encoding units do not contribute digits.
	 *
	 * @param string $run A whole run.
	 * @return string The run or its marker.
	 */
	private static function mask_run( $run ) {
		$signed = self::mask_has_sign( $run );
		$plain  = preg_replace( '~' . self::mask_plus() . '|%[0-9A-Fa-f]{2}|&(?:\#[0-9]+|\#[xX][0-9A-Fa-f]+|[A-Za-z]+);~u', '', $run );
		if ( preg_match_all( '/\p{Nd}/u', $plain ) < ( $signed ? 7 : 8 ) ) {
			return $run;
		}
		// Signs at the start never turn a phone into a date, even with a space after the sign.
		if ( $signed ) {
			return '[phone hidden]';
		}
		// Dot-space dates and fractional colon times contain part boundaries of their own.
		$protected = preg_replace_callback(
			'~(?<!\p{Nd})(?:\p{Nd}{1,4}\. \p{Nd}{1,2}\. \p{Nd}{1,4}|\p{Nd}{1,2}:\p{Nd}{2}:\p{Nd}{2},\p{Nd}+)(?!\p{Nd})~u',
			static function ( $found ) {
				return self::mask_kind( $found[0] ) ? str_replace( array( '. ', ',' ), array( '.', '.' ), $found[0] ) : $found[0];
			},
			$run
		);
		if ( self::mask_parts_stay( $protected ) ) {
			return $run;
		}
		$joined = preg_replace( '~ +([/\p{Pd}\x{2212}]) +~u', '$1', $protected );
		if ( $joined !== $protected && self::mask_parts_stay( $joined ) ) {
			return $run;
		}
		return '[phone hidden]';
	}

	/**
	 * Split a run into parts on spaces, brackets, commas and semicolons and apply the stay rule.
	 *
	 * @param string $text Run text with dot-space dates and fractional commas protected.
	 * @return bool True when every part is recognized and the stay rule holds.
	 */
	private static function mask_parts_stay( $text ) {
		$text  = preg_replace( '~' . self::mask_plus() . '~u', '+', $text );
		$parts = preg_split( '/[ \p{Ps}\p{Pe}{}<>\x{00AB}\x{00BB},;\x{055D}\x{060C}\x{07F8}\x{1363}\x{1802}\x{1808}\x{2E32}\x{2E34}\x{2E41}\x{2E49}\x{2E4C}\x{A4FE}\x{A60D}\x{A6F5}\x{FE10}\x{FE11}\x{FE50}\x{FE51}\x{FF0C}\x{FF64}\x{3001}\x{FF1B}\x{061B}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY );
		$kinds = array();
		$year  = false;
		foreach ( $parts as $part ) {
			if ( self::mask_has_sign( $part ) ) {
				return false;
			}
			if ( ! preg_match( '/\p{Nd}/u', $part ) ) {
				continue;
			}
			$part = preg_replace( '~^[./\p{Pd}\x{2212}]+|[./\p{Pd}\x{2212}]+$~u', '', $part );
			$kind = self::mask_part( $part );
			if ( ! $kind ) {
				return false;
			}
			$kinds[] = $kind;
			$year    = $year || 'colon time' === $kind || (bool) preg_match( '/(?<!\p{Nd})\p{Nd}{4}(?!\p{Nd})/u', $part );
		}
		return count( $kinds ) <= 1 || $year;
	}

	/**
	 * Recognize an atom or a chain whose joiner never occurs inside its members.
	 * Recursive members allow chains of chains, keeping one kind throughout.
	 *
	 * @param string $part  One piece between part boundaries.
	 * @param int    $depth Current recursion depth for chained parts.
	 * @return string The kind, or an empty string.
	 */
	private static function mask_part( $part, $depth = 0 ) {
		if ( preg_match( '~[^\p{Nd}:. ,/\p{Pd}\x{2212}+\x{FF0B}%2bBhHamMpP]~u', $part ) ) {
			return '';
		}
		$kind = self::mask_kind( $part );
		if ( $kind ) {
			return $kind;
		}
		if ( $depth >= 3 ) {
			return '';
		}
		preg_match_all( '~[/\p{Pd}\x{2212}]~u', $part, $joiners );
		foreach ( array_unique( $joiners[0] ) as $joiner ) {
			$atoms = explode( $joiner, $part );
			$kind  = self::mask_part( $atoms[0], $depth + 1 );
			if ( ! $kind ) {
				continue;
			}
			foreach ( array_slice( $atoms, 1 ) as $atom ) {
				if ( self::mask_part( $atom, $depth + 1 ) !== $kind ) {
					continue 2;
				}
			}
			return $kind;
		}
		return '';
	}

	/**
	 * Identify a complete date, month/year, year, academic year or time by digit values.
	 *
	 * @param string $part One complete calendar atom.
	 * @return string The kind, or an empty string.
	 */
	private static function mask_kind( $part ) {
		$part = preg_replace_callback(
			'/\p{Nd}/u',
			static function ( $found ) {
				return (string) self::mask_decimal( $found[0] );
			},
			$part
		);
		if ( self::mask_school_year( $part ) ) {
			return 'school year';
		}
		$dash = '[\p{Pd}\x{2212}]';
		$sign = '(?:[+\x{FF0B}]|%2[Bb]|' . $dash . ')';
		if ( preg_match( '~^([0-9]{1,2}):([0-9]{2})(?::([0-9]{2})(?:[.,][0-9]+)?)?(?:' . $sign . '([0-9]{2}):?([0-9]{2}))?$~uD', $part, $m ) ) {
			return (int) $m[1] <= 24 && (int) $m[2] <= 59 && ( empty( $m[3] ) || (int) $m[3] <= 59 ) && ( empty( $m[4] ) || ( (int) $m[4] <= 24 && (int) $m[5] <= 59 ) ) ? 'colon time' : '';
		}
		if ( preg_match( '~^([0-9]{2})\.([0-9]{2})(?:\.(00))?$~D', $part, $m ) && (int) $m[1] <= 24 && (int) $m[2] <= 59 && 0 === (int) $m[2] % 5 ) {
			return 'dotted time';
		}
		if ( preg_match( '~^([0-9]{1,2})h([0-9]{2})?$~iD', $part, $m ) && (int) $m[1] <= 24 && ( ! isset( $m[2] ) || (int) $m[2] <= 59 ) ) {
			return 'hour';
		}
		if ( preg_match( '~^([0-9]{1,2})(?:am|pm)$~iD', $part, $m ) && (int) $m[1] >= 1 && (int) $m[1] <= 12 ) {
			return 'hour';
		}
		if ( preg_match( '/^(19[0-9]{2}|20[0-9]{2})$/D', $part ) ) {
			return 'year';
		}
		if ( preg_match( '~^(19[0-9]{2}|20[0-9]{2})[/\p{Pd}\x{2212}]([0-9]{2})$~uD', $part, $m ) && ( (int) $m[1] + 1 ) % 100 === (int) $m[2] ) {
			return 'academic year';
		}
		if ( preg_match( '~^([0-9]{1,4})(\. |[./\p{Pd}\x{2212}])([0-9]{1,2})\2([0-9]{1,4})$~uD', $part, $m ) ) {
			$pairs = array();
			if ( 4 === strlen( $m[1] ) && (int) $m[1] >= 1900 && (int) $m[1] <= 2099 ) {
				$pairs[] = array( $m[3], $m[4] );
			}
			if ( ( 4 === strlen( $m[4] ) && (int) $m[4] >= 1900 && (int) $m[4] <= 2099 ) || 2 === strlen( $m[4] ) ) {
				$pairs[] = array( $m[1], $m[3] );
			}
			foreach ( $pairs as $pair ) {
				if ( strlen( $pair[0] ) <= 2 && strlen( $pair[1] ) <= 2 && (int) $pair[0] >= 1 && (int) $pair[1] >= 1 && ( ( (int) $pair[0] <= 12 && (int) $pair[1] <= 31 ) || ( (int) $pair[0] <= 31 && (int) $pair[1] <= 12 ) ) ) {
					return 'date';
				}
			}
		}
		if ( preg_match( '~^([0-9]{1,2})' . $dash . '([0-9]{1,2})([./\p{Pd}\x{2212}])([0-9]{1,2})\3(19[0-9]{2}|20[0-9]{2})$~uD', $part, $m ) ) {
			return (int) $m[1] >= 1 && (int) $m[1] <= 31 && (int) $m[2] >= 1 && (int) $m[2] <= 31 && (int) $m[4] >= 1 && (int) $m[4] <= 12 ? 'date' : '';
		}
		if ( preg_match( '~^((?:19|20)[0-9]{2}([./\p{Pd}\x{2212}])[0-9]{1,2}\2)([0-9]{1,2})(/|' . $dash . ')([0-9]{1,2})$~uD', $part, $m ) && $m[4] !== $m[2] ) {
			return self::mask_kind( $m[1] . $m[3] ) && self::mask_kind( $m[1] . $m[5] ) ? 'date' : '';
		}
		if ( preg_match( '~^(19[0-9]{2}|20[0-9]{2})[./\p{Pd}\x{2212}]([0-9]{1,2})$~uD', $part, $m ) || preg_match( '~^([0-9]{1,2})[./\p{Pd}\x{2212}](19[0-9]{2}|20[0-9]{2})$~uD', $part, $m ) ) {
			$month = strlen( $m[1] ) <= 2 ? (int) $m[1] : (int) $m[2];
			return $month >= 1 && $month <= 12 ? 'month year' : '';
		}
		return '';
	}

	/**
	 * Whether a part is a school year written with both years in full, the second one year after the first
	 * (`2025/2026`, `2025-2026`).
	 *
	 * @param string $part One part of a run.
	 * @return bool
	 */
	private static function mask_school_year( $part ) {
		if ( ! preg_match( '~^(\p{Nd}{4})[/\p{Pd}\x{2212}](\p{Nd}{4})$~uD', $part, $m ) ) {
			return false;
		}
		$first  = self::mask_decimal( $m[1] );
		$second = self::mask_decimal( $m[2] );
		return $first >= 1900 && $first <= 2098 && $second === $first + 1;
	}

	/**
	 * Read decimal digits by value on PHP installations with or without intl.
	 *
	 * @param string $digits Decimal digits of any script.
	 * @return int
	 */
	private static function mask_decimal( $digits ) {
		$value = 0;
		foreach ( preg_split( '//u', $digits, -1, PREG_SPLIT_NO_EMPTY ) as $digit ) {
			if ( class_exists( 'IntlChar' ) ) {
				$number = IntlChar::charDigitValue( $digit );
			} else {
				$bytes = array_values( unpack( 'C*', $digit ) );
				$point = $bytes[0];
				if ( count( $bytes ) > 1 ) {
					$point &= 0x7f >> count( $bytes );
					foreach ( array_slice( $bytes, 1 ) as $byte ) {
						$point = ( $point << 6 ) | ( $byte & 0x3f );
					}
				}
				$number = 0;
				// Decimal zeroes, including supplementary-plane and mathematical digit blocks.
				foreach ( array( 0x30, 0x660, 0x6f0, 0x7c0, 0x966, 0x9e6, 0xa66, 0xae6, 0xb66, 0xbe6, 0xc66, 0xce6, 0xd66, 0xde6, 0xe50, 0xed0, 0xf20, 0x1040, 0x1090, 0x17e0, 0x1810, 0x1946, 0x19d0, 0x1a80, 0x1a90, 0x1b50, 0x1bb0, 0x1c40, 0x1c50, 0xa620, 0xa8d0, 0xa900, 0xa9d0, 0xa9f0, 0xaa50, 0xabf0, 0xff10, 0x104a0, 0x10d30, 0x11066, 0x110f0, 0x11136, 0x111d0, 0x112f0, 0x11450, 0x114d0, 0x11650, 0x116c0, 0x11730, 0x118e0, 0x11950, 0x11c50, 0x11d50, 0x11da0, 0x16a60, 0x16ac0, 0x16b50, 0x1d7ce, 0x1d7d8, 0x1d7e2, 0x1d7ec, 0x1d7f6, 0x1e140, 0x1e2f0, 0x1e4f0, 0x1e950, 0x1fbf0 ) as $zero ) {
					if ( $point >= $zero && $point <= $zero + 9 ) {
						$number = $point - $zero;
						break;
					}
				}
			}
			$value = $value * 10 + $number;
		}
		return $value;
	}

	/**
	 * `wpcpm/institution-summary`: one institution's pipeline stage, Collaboration Agreement, member count
	 * and students per group, with its Partnership card fields, newest partnership notes and sign-up answers.
	 *
	 * Found by its record ID, or by three or more characters of its name (case-insensitive, in the name as
	 * it is shown, cleaned). At most five come back, by name A to Z, and `more` says there were others. The
	 * person who accepted its agreement and the accounts that act for it are left out: the members are
	 * counted and never named. The students are counted per group, for the semester asked for or for
	 * every semester. Talks say whether the school is assigned
	 * to you, another account or nobody, its masked next step, valid days, estimated students and notes
	 * count. The newest ten notes follow the reader's date and post ID descending order, with a UTC time,
	 * an author kind and text cleaned, then masked by `masked()`, then cut at 1,500 characters. A note's
	 * names stay as written. Next steps follow the same order with a 200-character cut.
	 * `notes_more` says there were more than ten. `application` gives the sign-up answers of the permitted
	 * questions (`application_of()`). `contact` says whom to write to (`contact_of()`): the contact person
	 * and their email address of the Partnership card, else of the sign-up form, never masked, or null; never the
	 * contact's role or the signer. The records of the matches go to the log, which also counts the notes
	 * returned and the matches with a contact, across all matches.
	 * The answer says when each of its two sources was read: `read_at` is the roster's (the students per
	 * group), `institutions_read_at` the institutions index's (the names, stages, places and agreements).
	 *
	 * Each match comes with `dashboard_url`, its page on the Institution Dashboard as an Administrator opens it
	 * (`WPCPM_Institutions_Dashboard::view_url()` at the Overview, with the school's record ID): the address
	 * the Administrator Dashboard and the Institutions screen link the school's name to. It is the site's own
	 * address, null while the page is not published.
	 *
	 * A record marked Spam (`is_spam()`) is never a match, by record ID or by name.
	 *
	 * @param mixed $input `institution` (a record ID or part of a name) and `cohort` (`YYYY-H1` or
	 *                     `YYYY-H2`, optional).
	 * @return array `answer` and `records` (the record IDs of the matches).
	 */
	public static function institutions( $input = null ) {
		$input  = is_array( $input ) ? $input : array();
		$needle = isset( $input['institution'] ) ? WPCPM_Abilities::text( $input['institution'] ) : '';
		$cohort = '';

		if ( isset( $input['cohort'] ) && WPCPM_Cohort::is_key( $input['cohort'] ) && WPCPM_Cohort::NONE !== $input['cohort'] ) {
			$cohort = $input['cohort'];
		}

		$found   = self::schools_meant( $needle );
		$more    = count( $found ) > self::MATCHES_MAX;
		$found   = array_slice( $found, 0, self::MATCHES_MAX );
		$matches = array();
		$records = array();
		$tests   = array_flip( WPCPM_Test_Institutions::test_ids() ); // Read once, not once a match.

		foreach ( $found as $match ) {
			$row       = $match['row'];
			$agreement = isset( $row['agreement'] ) && is_array( $row['agreement'] ) ? $row['agreement'] : array();
			$groups    = WPCPM_Roster_Index::groups( $match['id'], $cohort );
			$students  = array();

			foreach ( self::GROUPS as $group ) {
				$students[ $group ] = isset( $groups[ $group ] ) ? count( (array) $groups[ $group ] ) : 0;
			}

			$students['cohort'] = '' !== $cohort ? $cohort : null;

			// The country's name when the base has one, else the country as the record holds it.
			$country = WPCPM_Abilities::text( isset( $row['country_name'] ) ? $row['country_name'] : '' );

			if ( '' === $country ) {
				$country = WPCPM_Abilities::text( isset( $row['country'] ) ? $row['country'] : '' );
			}

			$facts    = WPCPM_Institution_Talks::facts( $match['id'] );
			$facts    = is_array( $facts ) ? $facts : array();
			$assigned = isset( $facts['assigned'] ) ? (int) $facts['assigned'] : 0;
			$estimate = isset( $facts['estimated_students'] ) ? (string) $facts['estimated_students'] : '';
			$all      = WPCPM_Institution_Talk_Notes::for_key( $match['id'] );
			$notes    = array();

			foreach ( array_slice( $all, 0, 10 ) as $note ) {
				$text    = WPCPM_Abilities::text( self::masked( $note['text'] ), PHP_INT_MAX );
				$date    = '' !== trim( $note['date'] ) ? strtotime( $note['date'] . ' UTC' ) : false;
				$notes[] = array(
					'date' => WPCPM_Abilities::time( $date ),
					'by'   => (int) get_post_meta( $note['id'], WPCPM_Institution_Talk_Notes::META_AUTHOR, true ) > 0 ? 'administrator' : 'import',
					'text' => WPCPM_Abilities::text( $text, 1500 ),
					'cut'  => mb_strlen( $text, 'UTF-8' ) > 1500,
				);
			}

			$matches[] = array(
				'record_id'     => $match['id'],
				'name'          => $match['name'],
				'test'          => isset( $tests[ $match['id'] ] ),
				'stage'         => self::stage( isset( $row['stage'] ) ? $row['stage'] : '' ),
				'country'       => $country,
				'city'          => WPCPM_Abilities::text( isset( $row['city'] ) ? $row['city'] : '' ),
				'agreement'     => array(
					'status'       => WPCPM_Abilities::text( isset( $agreement['status'] ) ? $agreement['status'] : '' ),
					'kind'         => WPCPM_Abilities::text( isset( $agreement['kind'] ) ? $agreement['kind'] : '' ),
					'submitted_on' => WPCPM_Abilities::text( isset( $agreement['submitted_on'] ) ? $agreement['submitted_on'] : '' ),
					'accepted_on'  => WPCPM_Abilities::text( isset( $agreement['accepted_on'] ) ? $agreement['accepted_on'] : '' ),
					'signed_on'    => WPCPM_Abilities::text( isset( $agreement['signed_on'] ) ? $agreement['signed_on'] : '' ),
					'has_document' => ! empty( $agreement['has_document'] ),
				),
				'members'       => count( (array) WPCPM_Institution_Members::members_of( $match['id'] ) ),
				'students'      => $students,
				'talks'         => array(
					'assigned'           => 0 < $assigned ? ( get_current_user_id() === $assigned ? 'you' : 'another' ) : 'nobody',
					'administrator'      => self::administrator( $assigned )['name'],
					'next_step'          => WPCPM_Abilities::text( self::masked( isset( $facts['next_step'] ) ? $facts['next_step'] : '' ), 200 ),
					'follow_up'          => self::day( isset( $facts['follow_up'] ) ? $facts['follow_up'] : '' ),
					'last_contact'       => self::day( isset( $facts['last_contact'] ) ? $facts['last_contact'] : '' ),
					'first_students'     => self::day( isset( $facts['first_students'] ) ? $facts['first_students'] : '' ),
					'estimated_students' => ctype_digit( $estimate ) ? (int) $estimate : null,
					'notes_total'        => count( $all ),
				),
				'notes'         => $notes,
				'notes_more'    => count( $all ) > 10,
				'application'   => self::application_of( $match['id'] ),
				'contact'       => self::contact_of( $match['id'], $facts ),
				// The school's page as an Administrator opens it, the address its name links to on the
				// Administrator Dashboard and the Institutions screen.
				'dashboard_url' => self::address( WPCPM_Institutions_Dashboard::view_url( WPCPM_Institutions_Dashboard::VIEW_OVERVIEW, $match['id'] ) ),
			);

			$records[] = $match['id'];
		}

		return array(
			'answer'  => array(
				'matches'              => $matches,
				'more'                 => $more,
				'read_at'              => WPCPM_Abilities::time( WPCPM_Roster_Index::counts()['read'] ),
				'institutions_read_at' => WPCPM_Abilities::time( WPCPM_Institutions_Index::read()['read'] ),
			),
			'records' => $records,
		);
	}

	/**
	 * The institutions a record ID or part of a name means, by name A to Z as the dashboards order names, then by record
	 * ID. A record marked Spam (`is_spam()`) is never one of them.
	 *
	 * @param string $needle What was asked, cleaned: a record ID, or three or more characters of a name.
	 * @return array[] Rows: `id`, `name` and `row`, the institutions index's.
	 */
	private static function schools_meant( $needle ) {
		$found = array();

		if ( WPCPM_Mentors_Sync::is_record_id( $needle ) ) {
			$row = WPCPM_Institutions_Index::row( $needle );

			if ( is_array( $row ) && ! self::is_spam( isset( $row['stage'] ) ? $row['stage'] : '' ) ) {
				$found[] = array(
					'id'   => $needle,
					'name' => WPCPM_Abilities::text( isset( $row['name'] ) ? $row['name'] : '' ),
					'row'  => $row,
				);
			}
		} elseif ( mb_strlen( $needle, 'UTF-8' ) >= self::NAME_MIN ) {
			foreach ( WPCPM_Institutions_Index::rows() as $id => $row ) {
				$name = WPCPM_Abilities::text( is_array( $row ) && isset( $row['name'] ) ? $row['name'] : '' );

				if ( is_array( $row ) && ! self::is_spam( isset( $row['stage'] ) ? $row['stage'] : '' ) && false !== ( function_exists( 'mb_stripos' ) ? mb_stripos( $name, $needle, 0, 'UTF-8' ) : stripos( $name, $needle ) ) ) {
					$found[] = array(
						'id'   => (string) $id,
						'name' => $name,
						'row'  => $row,
					);
				}
			}
		}

		// By name as the dashboards order names, accents and case aside, then by record ID.
		usort(
			$found,
			static function ( $a, $b ) {
				$order = WPCPM_Dashboards::compare_names( $a['name'], $b['name'] );

				return 0 !== $order ? $order : strcmp( $a['id'], $b['id'] );
			}
		);

		return $found;
	}

	/**
	 * The one institution a list of its students is asked for, and the ones the words mean.
	 *
	 * Words that mean several institutions choose none, so nobody of the wrong school is ever listed: the institutions are
	 * given, at most five, and the next call names one by its record ID.
	 *
	 * @param array $input The call's input.
	 * @return array `id` (the record ID of the one meant, or ''), `schools` (each as `school()` gives one) and `more`.
	 */
	private static function school_asked( array $input ) {
		$found = self::schools_meant( isset( $input['institution'] ) ? WPCPM_Abilities::text( $input['institution'] ) : '' );
		$given = array();

		foreach ( array_slice( $found, 0, self::MATCHES_MAX ) as $match ) {
			$given[] = array(
				'record_id' => $match['id'],
				'name'      => $match['name'],
			);
		}

		return array(
			'id'      => 1 === count( $found ) ? $found[0]['id'] : '',
			'schools' => $given,
			'more'    => count( $found ) > self::MATCHES_MAX,
		);
	}

	/**
	 * The institution's sign-up answers, in the form's order with its labels. Only the eight listed
	 * questions leave. The newest linked application, excluding trash, takes precedence even when empty;
	 * without one, only four imported meanings are read. Cleaning precedes the Unicode address and phone
	 * masking rules of `masked()`, followed by the 1,500-character cut.
	 *
	 * @param string $record_id The institution's record ID.
	 * @return array[]|null Question and answer pairs, or null when none has an answer.
	 */
	public static function application_of( $record_id ) {
		if ( ! WPCPM_Mentors_Sync::is_record_id( $record_id ) ) {
			return null;
		}

		$post     = self::newest_application( $record_id );
		$fields   = array();
		$site     = array();
		$imported = array();

		if ( null === $post ) {
			$facts    = WPCPM_Institution_Talks::facts( $record_id );
			$imported = isset( $facts['application_answers'] ) && is_array( $facts['application_answers'] ) ? $facts['application_answers'] : array();
		} else {
			$fields = WPCPM_Institutions::application_fields( $post );
			$site   = WPCPM_Institution_Application::site_answers( (int) $post->ID );
		}

		// Keys name the only form fields permitted; values name their imported equivalents, if any.
		$allowed = array(
			'Department'                           => 'department',
			'How do your internships or practices typically work?' => 'internships',
			'Comments'                             => '',
			'Estimated number of students who may be interested' => '',
			'student_languages'                    => '',
			'Why are you interested in offering WordPress Credits to your students?' => 'why',
			'Anything else you’d like us to know?' => 'anything_else',
			'credits_page'                         => '',
		);
		$answers = array();

		foreach ( WPCPM_Institution_Application::fields() as $key => $spec ) {
			if ( ! array_key_exists( $key, $allowed ) ) {
				continue;
			}

			if ( null === $post ) {
				$value = '' !== $allowed[ $key ] && isset( $imported[ $allowed[ $key ] ] ) ? $imported[ $allowed[ $key ] ] : '';
			} else {
				$source = ! empty( $spec['site'] ) ? $site : $fields;
				$value  = isset( $source[ $key ] ) ? $source[ $key ] : '';
			}

			// A language the list lacks is one somebody typed.
			if ( 'student_languages' === $key && is_array( $value ) ) {
				$value = array_diff( $value, WPCPM_Spoken_Languages::unlisted( $value ) );
			}

			$value = is_array( $value ) ? implode( ', ', array_map( 'strval', $value ) ) : (string) $value;
			$value = WPCPM_Abilities::text( self::masked( $value ), 1500 );

			if ( '' !== $value ) {
				$answers[] = array(
					'question' => $spec['label'],
					'answer'   => $value,
				);
			}
		}

		return empty( $answers ) ? null : $answers;
	}

	/**
	 * The newest application linked to an institution's record, trash left out: the one application
	 * `application_of()` and `contact_of()` both read, so the two never read different ones. Approval writes
	 * the link; the application's state field is not read.
	 *
	 * @param string $record_id The institution's record ID.
	 * @return WP_Post|null The application, or null when none is linked.
	 */
	private static function newest_application( $record_id ) {
		$posts = get_posts(
			array(
				'post_type'   => WPCPM_Institution_Application::POST_TYPE,
				'post_status' => 'any',
				'numberposts' => 20,
				'orderby'     => array(
					'date' => 'DESC',
					'ID'   => 'DESC',
				),
				'meta_query'  => array(
					array(
						'key'   => WPCPM_Institution_Application::META_RECORD,
						'value' => $record_id,
					),
				),
			)
		);

		// Meta comparisons in the database ignore case; record IDs do not.
		foreach ( $posts as $post ) {
			if ( get_post_meta( $post->ID, WPCPM_Institution_Application::META_RECORD, true ) === $record_id ) {
				return $post;
			}
		}

		return null;
	}

	/**
	 * Whom to write to at an institution (the product owner, 17 December 2026, WordPress/WPCredits#329): the
	 * contact person and their email address of one source, whole, or null.
	 *
	 * A source counts only when it gives something: a name, or an address `is_email()` takes. The Partnership card
	 * is the source when it does: for a school the institution record's, for a lead the lead's
	 * (`WPCPM_Institution_Talks::facts()`). Else the `Contact Person` and `Contact Email` of the application
	 * `application_of()` reads (`newest_application()`) are, by the same test. Else there is none, so a
	 * contact with neither a name nor an address never goes out. A name from one source is never given with
	 * an address from the other, and the imported sign-up answers are never a source.
	 *
	 * The name is cleaned and cut at 120 characters (`WPCPM_Abilities::text()`). The address is cleaned and
	 * kept only when `is_email()` takes it, and never cut. Neither is masked. With `people_matching()`, this
	 * is the one method that names a field holding a person; it never reads the contact's role, the signer
	 * or their title.
	 *
	 * @param string $record_id The institution's record ID, or a lead key.
	 * @param array  $facts     Its Partnership card (`WPCPM_Institution_Talks::facts()`); empty when it has none.
	 * @return array|null `name` (a string, or null when the source has none), `email` (a string, or null when
	 *                    the source has none or it is not an email address) and `from` (`talks` or `sign-up`),
	 *                    or null when neither source gives a name or an email address.
	 */
	private static function contact_of( $record_id, array $facts ) {
		$from  = 'talks';
		$name  = WPCPM_Abilities::text( isset( $facts['contact_person'] ) ? $facts['contact_person'] : '' );
		$email = WPCPM_Abilities::text( isset( $facts['contact_email'] ) ? $facts['contact_email'] : '', PHP_INT_MAX );
		$email = false !== is_email( $email ) ? $email : '';

		// The card is the source when it gives a name or an email address; else the sign-up form is, whole,
		// by the same test.
		if ( '' === $name && '' === $email ) {
			$post   = self::newest_application( $record_id );
			$fields = null === $post ? array() : WPCPM_Institutions::application_fields( $post );
			$from   = 'sign-up';
			$name   = WPCPM_Abilities::text( isset( $fields['Contact Person'] ) ? $fields['Contact Person'] : '' );
			$email  = WPCPM_Abilities::text( isset( $fields['Contact Email'] ) ? $fields['Contact Email'] : '', PHP_INT_MAX );
			$email  = false !== is_email( $email ) ? $email : '';
		}

		if ( '' === $name && '' === $email ) {
			return null;
		}

		return array(
			'name'  => '' !== $name ? $name : null,
			'email' => '' !== $email ? $email : null,
			'from'  => $from,
		);
	}

	/**
	 * An Administrator schools are assigned to, by name and by nothing else of their account: the name as a Partnership card
	 * prints it, with its note when they are no Administrator now, and their own name, which is what a name asked for is
	 * compared with. The card has a number for an account that is gone and a login for one without a name: neither leaves
	 * here. A name is typed by its owner, so tags, links, addresses and phone numbers are taken out of it, and what is left
	 * has to hold a letter.
	 *
	 * @param int $user_id The assigned account, 0 for nobody.
	 * @return array{name: string|null, own: string} Null and '' for nobody, and for an account that is gone or has no name.
	 */
	private static function administrator( $user_id ) {
		$user = 0 < $user_id ? get_userdata( $user_id ) : false;
		$own  = $user instanceof WP_User ? wp_strip_all_tags( (string) $user->display_name ) : '';
		$own  = (string) preg_replace( '~\b(?:https?://|www\.|mailto:)\S+~iu', ' ', $own );
		$own  = str_replace( array( '[email hidden]', '[phone hidden]' ), ' ', self::masked( $own ) );
		$own  = WPCPM_Abilities::text( $own, self::NAME_MAX );
		$has  = 1 === preg_match( '/\p{L}/u', $own );

		return array(
			'name' => $has ? WPCPM_Institution_Assignment::noted( $user_id, $own ) : null,
			'own'  => $has ? $own : '',
		);
	}

	/**
	 * The one Administrator a name means: the only one with exactly that name, their own or with the card's note, else the
	 * only one whose name holds it, three characters or more of it. Names are compared as schools' names are
	 * (`WPCPM_Institutions_Index::fold()`): in any case, and with an accent written either way.
	 *
	 * @param array  $people User ID => `administrator()`.
	 * @param string $asked  The name, or a part of it.
	 * @return int The user ID; 0 when it means nobody, or more than one.
	 */
	private static function one_named( array $people, $asked ) {
		$asked = WPCPM_Institutions_Index::fold( $asked );
		$exact = array();
		$part  = array();

		if ( '' === $asked ) {
			return 0;
		}

		foreach ( $people as $user_id => $person ) {
			$own = WPCPM_Institutions_Index::fold( $person['own'] );

			if ( $asked === $own || WPCPM_Institutions_Index::fold( $person['name'] ) === $asked ) {
				$exact[] = (int) $user_id;
			} elseif ( 3 <= mb_strlen( $asked, 'UTF-8' ) && false !== strpos( $own, $asked ) ) {
				$part[] = (int) $user_id;
			}
		}

		$found = array() === $exact ? $part : $exact;

		return 1 === count( $found ) ? $found[0] : 0;
	}

	/**
	 * The Administrators who have no school and no open lead.
	 *
	 * @param array $people Those who have, user ID => `administrator()`.
	 * @param int   $me     The asking account; 0 is told of nobody.
	 * @return array User ID => `administrator()`.
	 */
	private static function others( array $people, $me ) {
		$others = array();

		foreach ( 0 < $me ? WPCPM_Settings_Screen::accounts_that_manage() : array() as $user ) {
			if ( ! array_key_exists( $user->ID, $people ) ) {
				$others[ $user->ID ] = self::administrator( $user->ID );
			}
		}

		return $others;
	}

	/**
	 * The page of a list an input asks for: a positive whole number, as a number or as text; anything else is page one.
	 *
	 * @param array $input The input.
	 * @return int
	 */
	private static function page_asked( array $input ) {
		$page  = isset( $input['page'] ) ? $input['page'] : 1;
		$whole = is_int( $page ) || ( is_string( $page ) && 1 === preg_match( '/^[0-9]+$/D', $page ) ) || ( is_float( $page ) && is_finite( $page ) && floor( $page ) === $page );

		return $whole && $page >= 1 ? (int) min( $page, self::PAGE_LAST ) : 1;
	}

	/**
	 * Whether the site keeps the students' and mentors' records itself. The two lists of people read that record alone.
	 *
	 * @return bool
	 */
	private static function keeps_people() {
		return class_exists( 'WPCPM_People' ) && WPCPM_People::on_site();
	}

	/**
	 * `wpcpm/assigned-institutions`: one Administrator's institutions, 25 a page, ordered by the
	 * Talks reader's follow-up comparator, then record ID A to Z for ties. The Administrator is the asking account, or
	 * the one a name means (`one_named()`), among those with a school or an open lead and every other Administrator, so
	 * that the name of somebody with none never gives a longer name's schools. Those are compared and never named, but for
	 * the asking account itself. A name that means one of them, nobody, or more than one, lists nothing, never the asking
	 * account's own. Everybody with a school or an open lead is named beside it, with how many, so that a name can be
	 * chosen. A call without an account is told nothing. Pages accept positive whole
	 * integers, strings or floats; anything else uses page one. Next steps are cleaned, masked by
	 * `masked()` and then cut at 200 characters. Open leads are counted only. The newest note's UTC day
	 * and note count accompany each row; note text and sign-up answers belong to `institutions()`. A record
	 * marked Spam (`is_spam()`) is never listed.
	 *
	 * @param mixed $input Optional page, a whole number from one, and an Administrator's name.
	 * @return array `answer` and `records` (only the listed institutions' record IDs).
	 */
	public static function assigned( $input = null ) {
		$input = is_array( $input ) ? $input : array();
		$page  = self::page_asked( $input );
		$me    = get_current_user_id();
		$asked = null;
		$lists = array();
		$leads = array();

		// Cleaned as the names it is compared with are. Anything but a text means nobody, and is never read as no name asked for.
		if ( array_key_exists( 'administrator', $input ) ) {
			$asked = is_string( $input['administrator'] ) ? WPCPM_Abilities::text( $input['administrator'], self::ASKED_MAX ) : '';
		}

		foreach ( 0 < $me ? WPCPM_Institution_Talks::all_facts() : array() as $record_id => $facts ) {
			$whose = (int) $facts['assigned'];

			// A school assigned to nobody holds 0, and is on nobody's list.
			if ( 0 >= $whose ) {
				continue;
			}

			// A record marked Spam is not a school: never listed, and as a lead never counted.
			if ( self::is_spam( isset( $facts['stage'] ) ? $facts['stage'] : '' ) ) {
				continue;
			}

			if ( ! empty( $facts['lead'] ) ) {
				if ( empty( $facts['closed'] ) ) {
					$leads[ $whose ] = ( isset( $leads[ $whose ] ) ? $leads[ $whose ] : 0 ) + 1;
				}
				continue;
			}

			$lists[ $whose ][ $record_id ] = $facts;
		}

		$people = array();

		foreach ( array_keys( $lists + $leads ) as $whose ) {
			$people[ $whose ] = self::administrator( $whose );
		}

		uasort(
			$people,
			static function ( $a, $b ) {
				return strnatcasecmp( (string) $a['name'], (string) $b['name'] );
			}
		);

		$user  = null === $asked ? $me : self::one_named( $people + self::others( $people, $me ), $asked );
		$user  = $me === $user || isset( $people[ $user ] ) ? $user : 0;
		$found = isset( $lists[ $user ] ) ? $lists[ $user ] : array();
		$all   = array();

		foreach ( $people as $whose => $person ) {
			$all[] = array(
				'name'           => $person['name'],
				'institutions'   => isset( $lists[ $whose ] ) ? count( $lists[ $whose ] ) : 0,
				'leads_assigned' => isset( $leads[ $whose ] ) ? $leads[ $whose ] : 0,
			);
		}

		uksort(
			$found,
			static function ( $a, $b ) use ( $found ) {
				$order = WPCPM_Institution_Talks::by_follow_up( $found[ $a ], $found[ $b ] );
				return 0 !== $order ? $order : strcmp( (string) $a, (string) $b );
			}
		);
		$total = count( $found );
		$pages = max( 1, (int) ceil( $total / self::PAGE_ROWS ) );
		$found = array_slice( $found, ( $page - 1 ) * self::PAGE_ROWS, self::PAGE_ROWS, true );
		$tests = array_flip( WPCPM_Test_Institutions::test_ids() );
		$rows  = array();

		foreach ( $found as $record_id => $facts ) {
			$notes    = WPCPM_Institution_Talk_Notes::for_key( $record_id );
			$country  = WPCPM_Abilities::text( isset( $facts['country_name'] ) ? $facts['country_name'] : '' );
			$estimate = isset( $facts['estimated_students'] ) ? (string) $facts['estimated_students'] : '';
			$rows[]   = array(
				'record_id'          => (string) $record_id,
				'name'               => WPCPM_Abilities::text( $facts['name'] ),
				'test'               => isset( $tests[ $record_id ] ),
				'stage'              => self::stage( $facts['stage'] ),
				'country'            => '' !== $country ? $country : WPCPM_Abilities::text( isset( $facts['country'] ) ? $facts['country'] : '' ),
				'city'               => WPCPM_Abilities::text( $facts['city'] ),
				'next_step'          => WPCPM_Abilities::text( self::masked( $facts['next_step'] ), 200 ),
				'follow_up'          => self::day( $facts['follow_up'] ),
				'last_contact'       => self::day( $facts['last_contact'] ),
				'first_students'     => self::day( $facts['first_students'] ),
				'estimated_students' => ctype_digit( $estimate ) ? (int) $estimate : null,
				'notes_total'        => count( $notes ),
				'newest_note_on'     => empty( $notes ) ? null : self::day( substr( $notes[0]['date'], 0, 10 ) ),
				'dashboard_url'      => self::address( WPCPM_Institutions_Dashboard::view_url( WPCPM_Institutions_Dashboard::VIEW_OVERVIEW, $record_id ) ),
			);
		}

		return array(
			'answer'  => array(
				'institutions'         => $rows,
				'total'                => $total,
				'page'                 => $page,
				'pages'                => $pages,
				'leads_assigned'       => isset( $leads[ $user ] ) ? $leads[ $user ] : 0,
				'institutions_read_at' => WPCPM_Abilities::time( WPCPM_Institutions_Index::read()['read'] ),
				'administrator'        => self::administrator( $user )['name'],
				'administrators'       => $all,
			),
			'records' => array_column( $rows, 'record_id' ),
		);
	}

	/**
	 * `wpcpm/waiting-students`: the students whose registration waits for a decision, 25 a page, in the order the
	 * Administrator Dashboard's card draws them, the ones on record the longest first (owner, 31 December 2026).
	 *
	 * They are the ones that card counts: every enrollment at Registered (`WPCPM_Administrators_Cards::waiting_enrollments()`,
	 * which the card reads too), a test institution's left out. The history is read for the page asked alone, for the day
	 * they registered and whether they confirmed their address. Of a record copied from the old system the site may know
	 * only the day of the copy: the day is null then, and the student stands where that day puts them.
	 *
	 * Nothing of the person goes out, as in `students()`: each is given by record ID and by the address of their page on the
	 * Administrator Dashboard. What they answered is what decides where they go: the hours they expect, the languages
	 * they speak and prefer, the course they asked for, beside the courses their school offers (`wishes()`).
	 *
	 * @param mixed $input Optional page, a whole number from one.
	 * @return array `answer` and `records` (the record IDs of the students listed).
	 */
	public static function waiting_students( $input = null ) {
		$page  = self::page_asked( is_array( $input ) ? $input : array() );
		$here  = self::keeps_people();
		$queue = array();

		foreach ( $here ? WPCPM_Administrators_Cards::waiting_enrollments() : array() as $one ) {
			if ( empty( $one['test'] ) ) {
				$queue[] = $one;
			}
		}

		$total   = count( $queue );
		$queue   = array_slice( $queue, ( $page - 1 ) * self::PAGE_ROWS, self::PAGE_ROWS );
		$queue   = array() === $queue ? array() : WPCPM_Administrators_Cards::mark_enrollments( $queue );
		$schools = array_values( array_unique( array_filter( array_column( $queue, 'institution' ) ) ) );
		$courses = array() === $schools ? array() : WPCPM_Institution_Tracks::runnable_among( $schools );
		$posts   = array_values( array_filter( array_map( 'intval', array_column( $queue, 'post' ) ) ) );
		$rows    = array();

		// Read in one go, so that a record asks the database nothing more.
		if ( array() !== $posts ) {
			_prime_post_caches( $posts, false, true );
		}

		foreach ( $queue as $one ) {
			$kept   = WPCPM_Enrollments::get( ! empty( $one['post'] ) ? (int) $one['post'] : WPCPM_Enrollments::find_by_key( $one['key'] ) );
			$school = $one['institution'];
			$track  = WPCPM_Abilities::text( $one['track'] );
			$rows[] = array(
				'record_id'         => $one['key'],
				'page_url'          => self::student_page( $one['key'] ),
				'registered_on'     => self::date_of( $one['at'] ),
				'address_confirmed' => empty( $one['unconfirmed'] ),
				'institution'       => self::school( $school ),
				'track'             => '' !== $track ? $track : null,
				'start'             => self::day( isset( $kept['start'] ) ? $kept['start'] : '' ),
			) + self::wishes( self::registration( $kept ), isset( $courses[ $school ] ) ? $courses[ $school ] : array() );
		}

		return array(
			'answer'  => array(
				'students' => $rows,
				'total'    => $total,
				'page'     => $page,
				'pages'    => max( 1, (int) ceil( $total / self::PAGE_ROWS ) ),
				'on_site'  => $here,
			),
			'records' => array_column( $rows, 'record_id' ),
		);
	}

	/**
	 * `wpcpm/institution-students`: one institution's students, 25 a page, group by group as the Institution Dashboard
	 * keeps them, in each group the latest start first and then by record ID (owner, 31 December 2026).
	 *
	 * The groups are the roster's (`WPCPM_Roster_Index::groups()`), which `institutions()` counts, so the numbers of the two
	 * answers are the same for the same institution and semester. The mentor is the one on the enrollment's own record:
	 * `students()` tells a mentor on one track alone, since it reads the account.
	 *
	 * Nothing of the person goes out, as in `waiting_students()`: a student is their record ID and the address of their page.
	 *
	 * @param mixed $input `institution`, a record ID or part of a name (`school_asked()`); optional `cohort`, `group` (one
	 *                     of `GROUPS`) and `page`. A semester or a group that is none is read as none asked.
	 * @return array `answer` and `records` (the record IDs of the institutions given, then of the students listed).
	 */
	public static function institution_students( $input = null ) {
		$input  = is_array( $input ) ? $input : array();
		$asked  = self::school_asked( $input );
		$cohort = isset( $input['cohort'] ) && WPCPM_Cohort::is_key( $input['cohort'] ) && WPCPM_Cohort::NONE !== $input['cohort'] ? $input['cohort'] : '';
		$group  = isset( $input['group'] ) && in_array( $input['group'], self::GROUPS, true ) ? $input['group'] : null;
		$page   = self::page_asked( $input );
		$here   = self::keeps_people();
		$groups = $here && '' !== $asked['id'] ? WPCPM_Roster_Index::groups( $asked['id'], $cohort ) : array();
		$counts = array();
		$queue  = array();

		foreach ( self::GROUPS as $each ) {
			$students        = isset( $groups[ $each ] ) ? (array) $groups[ $each ] : array();
			$counts[ $each ] = count( $students );

			if ( null === $group || $group === $each ) {
				$queue = array_merge( $queue, self::latest_first( $students, $each ) );
			}
		}

		$total   = count( $queue );
		$queue   = array_slice( $queue, ( $page - 1 ) * self::PAGE_ROWS, self::PAGE_ROWS );
		$records = array() === $queue ? array() : self::enrollments_on_record();
		$rows    = array();

		foreach ( $queue as $one ) {
			$row    = $one['row'];
			$start  = self::day( isset( $row['start'] ) ? $row['start'] : '' );
			$rows[] = array(
				'record_id'        => $one['key'],
				'page_url'         => self::student_page( $one['key'] ),
				'group'            => $one['group'],
				'status'           => WPCPM_Abilities::text( isset( $row['status'] ) ? $row['status'] : '' ),
				'cohort'           => null === $start ? null : WPCPM_Cohort::key( $start ),
				'start'            => $start,
				'end'              => self::day( isset( $row['end'] ) ? $row['end'] : '' ),
				'hours'            => self::hours( isset( $row['hours'] ) ? $row['hours'] : '' ),
				'team'             => WPCPM_Abilities::text( isset( $row['team'] ) ? $row['team'] : '' ),
				'mentor_record_id' => self::mentor_on_record( $records, $one['key'] ),
			);
		}

		return array(
			'answer'  => array(
				'institution' => '' !== $asked['id'] ? $asked['schools'][0] : null,
				'schools'     => $asked['schools'],
				'more'        => $asked['more'],
				'cohort'      => '' !== $cohort ? $cohort : null,
				'group'       => $group,
				'counts'      => $counts,
				'students'    => $rows,
				'total'       => $total,
				'page'        => $page,
				'pages'       => max( 1, (int) ceil( $total / self::PAGE_ROWS ) ),
				'on_site'     => $here,
				'read_at'     => WPCPM_Abilities::time( WPCPM_Roster_Index::counts()['read'] ),
			),
			'records' => array_merge( array_column( $asked['schools'], 'record_id' ), array_column( $rows, 'record_id' ) ),
		);
	}

	/**
	 * One group's students, the latest start first, those with no start last, then by record ID.
	 *
	 * @param array[] $students The group's rows, by record ID.
	 * @param string  $group    The group.
	 * @return array[] Rows: `key`, `group` and `row`.
	 */
	private static function latest_first( array $students, $group ) {
		$out = array();

		foreach ( $students as $key => $row ) {
			if ( is_array( $row ) ) {
				$out[] = array(
					'key'   => (string) $key,
					'group' => $group,
					'row'   => $row,
					'start' => (string) self::day( isset( $row['start'] ) ? $row['start'] : '' ),
				);
			}
		}

		usort(
			$out,
			static function ( $a, $b ) {
				return $a['start'] !== $b['start'] ? strcmp( $b['start'], $a['start'] ) : strcmp( $a['key'], $b['key'] );
			}
		);

		return $out;
	}

	/**
	 * The enrollments of the site's own record, by key, as the Administrator Dashboard's lists read them.
	 *
	 * @return array[]
	 */
	private static function enrollments_on_record() {
		$list = WPCPM_People_Views::list_view();

		return isset( $list['enrollments'] ) && is_array( $list['enrollments'] ) ? array_column( $list['enrollments'], null, 'key' ) : array();
	}

	/**
	 * The mentor an enrollment names on the site's record.
	 *
	 * @param array[] $records `enrollments_on_record()`.
	 * @param string  $key     The enrollment's key.
	 * @return string|null The mentor's record ID; null for none, and for a value that is no mentor's record ID.
	 */
	private static function mentor_on_record( array $records, $key ) {
		$mentor = isset( $records[ $key ]['mentor'] ) && is_scalar( $records[ $key ]['mentor'] ) ? trim( (string) $records[ $key ]['mentor'] ) : '';

		return WPCPM_People_Keys::is_mentor_key( $mentor ) ? $mentor : null;
	}

	/**
	 * `wpcpm/quiet-students`: the students gone quiet, 25 a page, the longest quiet first (owner, 31 December 2026).
	 *
	 * They are the ones the Students gone quiet page lists (`WPCPM_Student_Flags::snapshot()`), made once a night: a test
	 * institution's are left out, and `made_at` says when. While the setting is off there is no list. The institution and the
	 * mentor are read from the enrollment's record.
	 *
	 * Nothing of the person goes out, as in `waiting_students()`.
	 *
	 * @param mixed $input Optional `institution` (`school_asked()`), `without_mentor` and `page`. An institution that is
	 *                     given and means none, or several, lists nobody: it is never read as nothing asked.
	 * @return array `answer` and `records` (the record IDs of the institutions given, then of the students listed).
	 */
	public static function quiet_students( $input = null ) {
		$input   = is_array( $input ) ? $input : array();
		$chosen  = array_key_exists( 'institution', $input );
		$asked   = self::school_asked( $input );
		$alone   = isset( $input['without_mentor'] ) && in_array( $input['without_mentor'], array( true, 1, '1', 'true' ), true );
		$page    = self::page_asked( $input );
		$here    = self::keeps_people();
		$list    = $here ? WPCPM_Student_Flags::snapshot() : array(
			'at'   => 0,
			'rows' => array(),
		);
		$records = array() === $list['rows'] ? array() : self::enrollments_on_record();
		$queue   = array();

		foreach ( $list['rows'] as $row ) {
			if ( ! is_array( $row ) || ! empty( $row['test'] ) ) {
				continue;
			}

			$key    = isset( $row['record'] ) && is_scalar( $row['record'] ) ? trim( (string) $row['record'] ) : '';
			$key    = WPCPM_People_Keys::is_enrollment_key( $key ) ? $key : '';
			$school = isset( $records[ $key ]['institution'] ) ? (string) $records[ $key ]['institution'] : '';
			$mentor = self::mentor_on_record( $records, $key );

			if ( ( $chosen && ( '' === $asked['id'] || $school !== $asked['id'] ) ) || ( $alone && null !== $mentor ) ) {
				continue;
			}

			$queue[] = array(
				'key'    => $key,
				'school' => $school,
				'mentor' => $mentor,
				'row'    => $row,
			);
		}

		$total = count( $queue );
		$rows  = array();

		foreach ( array_slice( $queue, ( $page - 1 ) * self::PAGE_ROWS, self::PAGE_ROWS ) as $one ) {
			$row    = $one['row'];
			$kind   = isset( $row['last_kind'] ) ? $row['last_kind'] : '';
			$rows[] = array(
				'record_id'        => '' !== $one['key'] ? $one['key'] : null,
				'page_url'         => '' !== $one['key'] ? self::student_page( $one['key'] ) : null,
				'institution'      => self::school( $one['school'] ),
				'days_quiet'       => isset( $row['days'] ) ? (int) $row['days'] : 0,
				'quiet_since'      => self::date_of( isset( $row['last_at'] ) ? $row['last_at'] : 0 ),
				'last_seen'        => in_array( $kind, self::SEEN, true ) ? $kind : null,
				'mentor_record_id' => $one['mentor'],
				'reminded_on'      => self::date_of( isset( $row['reminded_at'] ) ? $row['reminded_at'] : 0 ),
			);
		}

		return array(
			'answer'  => array(
				'switched_on' => WPCPM_Student_Flags::MODE_OFF !== WPCPM_Student_Flags::mode(),
				'days'        => WPCPM_Student_Flags::threshold(),
				'made_at'     => WPCPM_Abilities::time( $list['at'] ),
				'institution' => '' !== $asked['id'] ? $asked['schools'][0] : null,
				'schools'     => $asked['schools'],
				'more'        => $asked['more'],
				'students'    => $rows,
				'total'       => $total,
				'page'        => $page,
				'pages'       => max( 1, (int) ceil( $total / self::PAGE_ROWS ) ),
				'on_site'     => $here,
			),
			'records' => array_values( array_filter( array_merge( array_column( $asked['schools'], 'record_id' ), array_column( $rows, 'record_id' ) ) ) ),
		);
	}

	/**
	 * The address of a student's page on the Administrator Dashboard, or null while that page is not published.
	 *
	 * @param string $key The enrollment's key.
	 * @return string|null
	 */
	private static function student_page( $key ) {
		// Asked first: without a published dashboard, `view_url()` answers with the page being drawn, whichever that is.
		if ( '' === WPCPM_Administrators_Dashboard::page_url() ) {
			return null;
		}

		return self::address( add_query_arg( 'wpcpm_enrollment', rawurlencode( $key ), WPCPM_Administrators_Dashboard::view_url( 'students' ) ) );
	}

	/**
	 * `wpcpm/find-mentor`: the active mentors who speak a language, know a contribution area or live in a country, 25 a page,
	 * the ones with the fewest current students first, then those who offer the most hours, then by record ID (owner,
	 * 31 December 2026). Each of the three may be left out, and a mentor has to answer every one that is asked.
	 *
	 * The words asked mean the names on record they are (`meant()`), and `matched` says which. A value that is no text, or
	 * is blank, means no name, so it finds nobody: it is never read as nothing asked.
	 *
	 * Nothing of the person goes out: a mentor is their record ID, as `mentor()` takes and gives it, their country, languages,
	 * areas, hours a week and how many current students they have, as the Mentors page counts them, with the address
	 * of their Mentor Report Card. Of the record nothing else is taken: not the name, the address, the sponsor or an answer.
	 *
	 * @param mixed $input Optional `language`, `area`, `country` and `page`.
	 * @return array `answer` and `records` (the record IDs of the mentors listed).
	 */
	public static function mentors( $input = null ) {
		$input   = is_array( $input ) ? $input : array();
		$page    = self::page_asked( $input );
		$here    = self::keeps_people();
		$found   = $here ? self::active_mentors() : array();
		$matched = array(
			'languages' => array(),
			'areas'     => array(),
			'countries' => array(),
		);
		$kinds   = array(
			'language' => 'languages',
			'area'     => 'areas',
			'country'  => 'countries',
		);
		$every   = $found;
		// The names the program knows, so that one nobody active has is still that name and not a part of another.
		$known = array(
			'languages' => array( 'WPCPM_Mentor_Application_Form', 'languages' ),
			'areas'     => array( 'WPCPM_Mentor_Application_Form', 'teams' ),
			'countries' => array( 'WPCPM_Mentor_Application_Form', 'countries' ),
		);

		foreach ( $kinds as $asked => $kind ) {
			if ( ! $here || ! array_key_exists( $asked, $input ) ) {
				continue;
			}

			$words            = is_string( $input[ $asked ] ) ? WPCPM_Abilities::text( $input[ $asked ] ) : '';
			$names            = array_merge( array(), ...array_values( array_column( $every, $kind ) ) );
			$matched[ $kind ] = self::meant( $names, $words, call_user_func( $known[ $kind ] ), 'languages' === $kind ? WPCPM_Mentor_Impact::language_aliases() : array() );
			$found            = array_filter(
				$found,
				static function ( $mentor ) use ( $kind, $matched ) {
					return array() !== array_intersect( $mentor[ $kind ], $matched[ $kind ] );
				}
			);
		}

		usort(
			$found,
			static function ( $a, $b ) {
				return array( $a['current'], -1 * (float) $a['hours'], $a['key'] ) <=> array( $b['current'], -1 * (float) $b['hours'], $b['key'] );
			}
		);

		$total    = count( $found );
		$found    = array_slice( $found, ( $page - 1 ) * self::PAGE_ROWS, self::PAGE_ROWS );
		$accounts = array_values( array_filter( array_column( $found, 'account' ) ) );
		$rows     = array();

		if ( array() !== $accounts ) {
			cache_users( $accounts );
		}

		foreach ( $found as $mentor ) {
			$user   = $mentor['account'] > 0 ? get_user_by( 'id', $mentor['account'] ) : false;
			$rows[] = array(
				'record_id'        => $mentor['key'],
				'country'          => array() === $mentor['countries'] ? null : implode( ', ', $mentor['countries'] ),
				'languages'        => $mentor['languages'],
				'areas'            => $mentor['areas'],
				'hours_per_week'   => $mentor['hours'],
				'current_students' => $mentor['current'],
				'report_card_url'  => $user instanceof WP_User ? self::mentor_card( $user ) : null,
			);
		}

		return array(
			'answer'  => array(
				'mentors' => $rows,
				'total'   => $total,
				'page'    => $page,
				'pages'   => max( 1, (int) ceil( $total / self::PAGE_ROWS ) ),
				'matched' => $matched,
				'on_site' => $here,
			),
			'records' => array_column( $rows, 'record_id' ),
		);
	}

	/**
	 * The active mentors on the site's record, as `mentors()` compares them: of each record the languages, the areas, the
	 * country and the hours a week are taken by key, and nothing else. The list names them and the record decides: one
	 * taken off it, or no longer active on it, is left out while the list is still to be made again.
	 *
	 * @return array[] Each `key`, `account` (0 for none), `languages`, `areas` and `countries` (one, a few records two, or none),
	 *                 `hours` (a number or null) and `current` (current students).
	 */
	private static function active_mentors() {
		$list    = WPCPM_People_Views::list_view();
		$load    = WPCPM_Mentors_View::current();
		$active  = array();
		$mentors = array();
		$named   = WPCPM_Countries::options();
		$whole   = array_map( array( __CLASS__, 'folded' ), $named );

		foreach ( $list['mentors'] as $row ) {
			if ( is_array( $row ) && isset( $row['key'], $row['post_id'], $row['state'] ) && WPCPM_Mentor_Records::ACTIVE === $row['state'] ) {
				$active[ (int) $row['post_id'] ] = $row;
			}
		}

		// Read in one go, so that a record asks the database nothing more.
		if ( array() !== $active ) {
			_prime_post_caches( array_keys( $active ), false, true );
		}

		foreach ( $active as $post_id => $row ) {
			$record = WPCPM_Mentor_Records::get( $post_id );

			if ( null === $record || ! empty( $record['removed'] ) || WPCPM_Mentor_Records::ACTIVE !== $record['state'] ) {
				continue;
			}

			$key       = trim( (string) $row['key'] );
			$languages = self::listed( $record['languages'] );
			$mentors[] = array(
				'key'       => $key,
				'account'   => isset( $row['user_id'] ) ? (int) $row['user_id'] : 0,
				// A name the list lacks, in any spelling, is one somebody typed: it never leaves the site.
				'languages' => array_values( array_diff( $languages, WPCPM_Spoken_Languages::unlisted( $languages ) ) ),
				'areas'     => self::listed( $record['expertise'] ),
				'countries' => self::countries_of( $record['country'], $named, $whole ),
				'hours'     => self::hours( $record['hours'] ),
				'current'   => isset( $load[ $key ] ) ? (int) $load[ $key ] : 0,
			);
		}

		return $mentors;
	}

	/**
	 * The countries a mentor's record names. The old directory could link a mentor to two, and the record keeps them as one
	 * text with a comma between, so each is a name of its own; a country whose own name has a comma stays one. A record ID
	 * is named as the site names it, or left out.
	 *
	 * @param mixed                 $value The record's country.
	 * @param array<string, string> $named The site's countries, record ID => name.
	 * @param array<string, string> $whole The same names, folded.
	 * @return string[]
	 */
	private static function countries_of( $value, array $named, array $whole ) {
		$text = is_scalar( $value ) ? trim( (string) $value ) : '';
		$text = isset( $named[ $text ] ) ? $named[ $text ] : $text;

		return self::listed( in_array( self::folded( $text ), $whole, true ) ? array( $text ) : $text );
	}

	/**
	 * The names on record that some words mean: the one they are, whatever the case and the accents; only when they are no
	 * name at all, every one with a word that starts with them ("Dari" is not "Mandarin Chinese"). So "Core" is not "Core AI", "Niger" is not "Nigeria", and "nig" is both
	 * countries. A name the program knows and nobody on record has is still that name, and means none of the others. Two
	 * letters have to be a whole word ("AI" in "Core AI"), and one means nothing. Two spellings of one name are one:
	 * whichever is meant, in full or in part, both are given.
	 *
	 * @param string[]              $names The names on record, with repeats.
	 * @param string                $words The words, cleaned; '' means none.
	 * @param string[]              $known The names the program knows, on record or not.
	 * @param array<string, string> $same  A spelling in lower case => the one it is counted under.
	 * @return string[] A to Z, each once.
	 */
	private static function meant( array $names, $words, array $known, array $same = array() ) {
		$words = self::folded( $words );
		$long  = mb_strlen( $words, 'UTF-8' );
		$exact = array();
		$part  = array();
		$under = array();

		if ( $long < 2 ) {
			return array();
		}

		$asked = isset( $same[ $words ] ) ? $same[ $words ] : $words;
		$whole = in_array( $asked, array_map( array( __CLASS__, 'folded' ), $known ), true );
		$holds = static function ( $fold ) use ( $words, $long ) {
			return 1 === preg_match( '/(?<![\p{L}\p{N}])' . preg_quote( $words, '/' ) . ( $long > 2 ? '' : '(?![\p{L}\p{N}])' ) . '/u', $fold );
		};

		foreach ( $same as $from => $to ) {
			if ( $holds( (string) $from ) || $holds( $to ) ) {
				$part[ $to ] = true;
			}
		}

		foreach ( array_unique( $names ) as $name ) {
			$fold           = self::folded( $name );
			$under[ $name ] = isset( $same[ $fold ] ) ? $same[ $fold ] : $fold;

			if ( $under[ $name ] === $asked ) {
				$exact[ $asked ] = true;
			} elseif ( $holds( $fold ) ) {
				$part[ $under[ $name ] ] = true;
			}
		}

		$whole = $whole || array() !== $exact;
		$meant = array();

		foreach ( $under as $name => $key ) {
			if ( $whole ? isset( $exact[ $key ] ) : isset( $part[ $key ] ) ) {
				$meant[] = (string) $name;
			}
		}

		sort( $meant, SORT_STRING );

		return $meant;
	}

	/**
	 * A name as `meant()` compares two: the one fold for schools' names, without the accents.
	 *
	 * @param mixed $name A name.
	 * @return string
	 */
	private static function folded( $name ) {
		return WPCPM_Institutions_Index::fold( remove_accents( is_scalar( $name ) ? (string) $name : '' ) );
	}

	/**
	 * `wpcpm/find-student`: every track a student holds, each by its Students record ID, and the student by
	 * none of their names.
	 *
	 * `who` is read by its shape. An email address (no space, one at sign) finds the rows whose address key
	 * it is, in any case; a Students record ID finds that row. Anything else is searched for in the rows'
	 * names, three or more characters of it, case-insensitive, as `institutions()` searches; and when it has
	 * no space in it, it is read as a WordPress.org username or profile address too, and finds the rows
	 * whose username it is. A person is the rows that share one address key, and a row with none is a
	 * person of its own: a row found brings its person, with every track they hold among the rows looked at.
	 *
	 * The rows looked at are every roster's (the institutions `WPCPM_Roster_Index::counts()` names, the
	 * list `WPCPM_Institution_Roster` walks too) and the rows that name no institution. `institution`
	 * narrows them to one roster, by its record ID, or to the rosters of every institution whose name holds
	 * three or more characters of it; an institution that is no text is ignored as if absent, as any input
	 * the schema has already refused. A `Duplicated` or `SPAM` row (`WPCPM_Roster_Index::NEVER_SHOWN`) is
	 * never looked at: it is no track, and finds and brings nobody.
	 *
	 * At most `PEOPLE_MAX` people come back, and `more` says there were others: those found by address,
	 * username, profile address or record ID first, then those found by name; each by their most recent
	 * start, the latest first, a person with no start after the rest; then by record ID. A person's tracks
	 * are in start order, the earliest first and a track with no start last.
	 *
	 * Nothing of a person goes out: not a name, an address, a username, a profile address, a tutor's or a
	 * mentor's name or a website. A track is its record ID and what the program records of it. The mentor
	 * is the Mentors record ID on the card the students sync keeps on the student's account (where the
	 * dashboards read a student's mentor too), given on the one track that mentor belongs to and on no
	 * other (`mentor_tracks()`), judged over every track the person holds, those an institution hides from
	 * the answer too. The course a student waiting to graduate took is the one the screens name,
	 * through `WPCPM_Program::course_status()`. An institution is an organization, so its record ID and
	 * name go out, as in `institutions()`. The fields that hold a person are read in one method,
	 * `people_matching()`, only to compare them with what was asked, and it gives back record IDs. The
	 * records of the tracks go to the log, and the log keeps the input, which is the Administrator's own
	 * words for whom they looked up.
	 *
	 * Each track also says what the student answered when they registered: the language they prefer, the course they asked
	 * for, the hours they expect, the languages they speak and their department or area of study, beside the courses
	 * their school offers (`wishes()`). Their accessibility needs are never read. The answers are read where the site keeps
	 * the record itself: elsewhere it may hold two copies of one row, and could give a track the answers of another.
	 *
	 * Each person comes with `report_card_url`, the address of their Student Report Card as an Administrator
	 * opens it (`student_card()`), for the one account their listed tracks name; null when they name none, or
	 * more than one. It is the site's own address and holds the account's ID, never a name.
	 *
	 * @param mixed $input `who` (an email address, a WordPress.org username or profile address, a Students
	 *                     record ID or part of a name) and `institution` (a record ID or part of a name,
	 *                     optional).
	 * @return array `answer` and `records` (the record IDs of the tracks listed).
	 */
	public static function students( $input = null ) {
		$input   = is_array( $input ) ? $input : array();
		$counts  = WPCPM_Roster_Index::counts();
		$rosters = array_keys( (array) $counts['institutions'] );
		$narrow  = isset( $input['institution'] ) ? $input['institution'] : null;
		$pool    = self::roster_pool( $rosters, $narrow );

		// A person's tracks an institution hides still say which track their mentor belongs to, so with an
		// institution asked for, the people found are looked up again among every roster's rows.
		$everyone = '' === WPCPM_Abilities::text( $narrow ) ? null : static function () use ( $rosters ) {
			return self::roster_pool( $rosters, null );
		};

		$people = self::people_matching( $pool, isset( $input['who'] ) && is_string( $input['who'] ) ? $input['who'] : '', $everyone );

		// The order is settled on the rows alone, so only the people listed have their tracks built and
		// their accounts read.
		foreach ( $people as $n => $person ) {
			$starts = array();

			foreach ( $person['ids'] as $record ) {
				$start = self::day( isset( $pool[ $record ]['row']['start'] ) ? $pool[ $record ]['row']['start'] : '' );

				if ( null !== $start ) {
					$starts[] = $start;
				}
			}

			$people[ $n ]['latest'] = array() === $starts ? '' : max( $starts );
			$people[ $n ]['first']  = min( $person['ids'] );
		}

		// Found by address, username, profile address or record ID first; then the most recent start, the
		// latest first and a person with no start last; then by record ID.
		usort(
			$people,
			static function ( $a, $b ) {
				if ( $a['exact'] !== $b['exact'] ) {
					return $a['exact'] ? -1 : 1;
				}

				$order = strcmp( $b['latest'], $a['latest'] );

				return 0 !== $order ? $order : strcmp( $a['first'], $b['first'] );
			}
		);

		$more    = count( $people ) > WPCPM_Abilities::PEOPLE_MAX;
		$people  = array_slice( $people, 0, WPCPM_Abilities::PEOPLE_MAX );
		$listed  = array();
		$records = array();
		$schools = array();

		foreach ( $people as $person ) {
			foreach ( $person['ids'] as $record ) {
				$schools[] = $pool[ $record ]['institution'];
			}
		}

		// The schools' courses are read once, for every track listed.
		$schools = array_values( array_unique( array_filter( $schools ) ) );
		$courses = array() === $schools ? array() : WPCPM_Institution_Tracks::runnable_among( $schools );
		$here    = self::keeps_people();

		foreach ( $people as $person ) {
			$rows     = array();
			$tracks   = array();
			$account  = false;
			$accounts = array();

			foreach ( $person['ids'] as $record ) {
				$rows[ $record ] = $pool[ $record ]['row'];
			}

			$mentors = self::mentor_tracks( $person['every'] );

			foreach ( $rows as $record => $row ) {
				$school   = $pool[ $record ]['institution'];
				$answers  = $here ? self::registration( WPCPM_Enrollments::get( WPCPM_Enrollments::find_by_key( $record ) ) ) : array();
				$tracks[] = self::track( $record, $row, $school, isset( $mentors[ $record ] ) ? $mentors[ $record ] : null )
					+ self::wishes( $answers, isset( $courses[ $school ] ) ? $courses[ $school ] : array() )
					+ array( 'field_of_study' => self::wish( $answers, self::COLUMN_STUDY ) );
				$account  = $account || ( isset( $row['user_id'] ) && (int) $row['user_id'] > 0 );

				if ( isset( $row['user_id'] ) && (int) $row['user_id'] > 0 ) {
					$accounts[ (int) $row['user_id'] ] = true;
				}
			}

			// Earliest start first, a track with no start last, then by record ID.
			usort(
				$tracks,
				static function ( $a, $b ) {
					if ( $a['start'] !== $b['start'] ) {
						if ( null === $a['start'] || null === $b['start'] ) {
							return null === $a['start'] ? 1 : -1;
						}

						return strcmp( $a['start'], $b['start'] );
					}

					return strcmp( $a['record_id'], $b['record_id'] );
				}
			);

			// One card per account: a person whose rows name two accounts has none the answer can point to.
			$listed[] = array(
				'has_account'     => $account,
				'tracks'          => $tracks,
				'report_card_url' => 1 === count( $accounts ) ? self::student_card( array_key_first( $accounts ) ) : null,
			);
			$records  = array_merge( $records, array_column( $tracks, 'record_id' ) );
		}

		return array(
			'answer'  => array(
				'people'  => $listed,
				'more'    => $more,
				'read_at' => WPCPM_Abilities::time( $counts['read'] ),
			),
			'records' => $records,
		);
	}

	/**
	 * `wpcpm/mentor-students`: a mentor's students as the Mentor Report Card lists them, each by its record
	 * ID, and the mentor by none of their names.
	 *
	 * `mentor` is a Mentors record ID, or what `wp wpcredits mentor` takes: a login, an email address or a
	 * WordPress.org profile address (`WPCPM_Mentors_Dashboard::find_mentor()`, the command's own lookup).
	 * Only a mentor is found: an account the Engagement tab does not list, which is every account that is not
	 * a mentor's (the Mentor role, or a Mentors record ID on the account), is nobody, so a student's login
	 * finds nobody. Nobody is `found` false, `mentor` null, no students, no more and no time.
	 *
	 * The mentor is their Mentors record ID (null on an account that holds none: a Mentor made by hand), the
	 * Engagement tab's active flag, the tab's view they are filed under (`mentor_view()`), and the dates of
	 * the last sign-in and the last visit, as the tab records them, each only as a day in UTC. The students
	 * are the list the mentors sync keeps on the account, which the page reads too
	 * (`WPCPM_Mentors_Dashboard::get_mentees()`), the current students before the past ones as the page
	 * draws them and each group in the order the sync keeps it, at most `LIST_MAX`, with `more` when there
	 * were others. A row on the list is a Students Reports record, and a student is named as
	 * `wpcpm/find-student` names a track: by the Students record ID of the track that holds that record
	 * among every roster's (`tracks_holding()`, `track_of_report()`, the rule `mentor_tracks()` tells a
	 * track's mentor by), or null when the roster cannot tell. A student with two records on the list is two
	 * entries under one ID, as the page draws two cards. The status and the start are the list's; the hours
	 * are the number the card prints, the student's own account's count first
	 * (`WPCPM_Mentors_Dashboard::logged_count()`, which reads the program row and gives back the number
	 * alone). A row without a Students Reports record ID cannot be matched to a track and is left out, and a
	 * record listed twice is listed once.
	 *
	 * Nothing of a person goes out: not a name, an address, a login, a profile address, a tutor, a Slack
	 * handle, a website or an accessibility answer. The records of the mentor and the students go to the log,
	 * and the log keeps the input, which is the Administrator's own words for whom they looked up.
	 *
	 * The mentor comes with `report_card_url`, their Mentor Report Card as an Administrator opens it
	 * (`mentor_card()`), and each student with theirs, the Student Report Card of the account the student's
	 * track names (`student_card()`), null when no track can be told. Both are the site's own addresses and
	 * hold an account's ID, never a name.
	 *
	 * @param mixed $input `mentor`, a Mentors record ID, a login, an email address or a WordPress.org profile
	 *                     address.
	 * @return array `answer` and `records` (the mentor's record ID, when they have one, and the Students
	 *               record IDs of the students, once each).
	 */
	public static function mentor( $input = null ) {
		$who  = is_array( $input ) && isset( $input['mentor'] ) && is_string( $input['mentor'] ) ? trim( $input['mentor'] ) : '';
		$user = '' === $who ? null : self::mentor_account( $who );
		$row  = null;

		// The Engagement tab lists every mentor and no one else: a row is what makes an account a mentor
		// here, and it comes before any account's meta is read.
		if ( $user instanceof WP_User ) {
			$report = WPCPM_Mentor_Engagement::report( time() );

			foreach ( is_array( $report ) && isset( $report['rows'] ) && is_array( $report['rows'] ) ? $report['rows'] : array() as $candidate ) {
				if ( is_array( $candidate ) && isset( $candidate['id'] ) && (int) $candidate['id'] === (int) $user->ID ) {
					$row = $candidate;
					break;
				}
			}
		}

		if ( null === $row ) {
			return array(
				'answer'  => array(
					'found'    => false,
					'mentor'   => null,
					'students' => array(),
					'more'     => false,
					'read_at'  => null,
				),
				'records' => array(),
			);
		}

		$record = get_user_meta( $user->ID, WPCPM_Mentors_Sync::META_RECORD_ID, true );
		$record = is_scalar( $record ) && WPCPM_People_Keys::is_mentor_key( trim( (string) $record ) ) ? trim( (string) $record ) : null;

		// The page lists the current students, then the past ones, each in the order the sync keeps.
		$mentees  = array_values( array_filter( WPCPM_Mentors_Dashboard::get_mentees( $user->ID ), 'is_array' ) );
		$students = array();
		$listed   = array();
		$seen     = array();

		foreach ( array( false, true ) as $past ) {
			foreach ( $mentees as $mentee ) {
				$id = isset( $mentee['record_id'] ) && is_scalar( $mentee['record_id'] ) ? trim( (string) $mentee['record_id'] ) : '';

				if ( ! empty( $mentee['is_past'] ) !== $past || ! WPCPM_People_Keys::is_enrollment_key( trim( (string) $id ) ) || isset( $seen[ $id ] ) ) {
					continue;
				}

				$seen[ $id ] = true;
				$listed[]    = $mentee;
				$students[]  = array(
					// The Students Reports record for now; the Students record ID of its track below.
					'record_id'       => $id,
					'status'          => WPCPM_Abilities::text( isset( $mentee['status'] ) ? $mentee['status'] : '' ),
					// Filled in below, once the list is cut.
					'hours'           => null,
					'start'           => self::day( isset( $mentee['start'] ) ? $mentee['start'] : '' ),
					// Filled in below, with the track.
					'report_card_url' => null,
				);
			}
		}

		$more     = count( $students ) > WPCPM_Abilities::LIST_MAX;
		$students = array_slice( $students, 0, WPCPM_Abilities::LIST_MAX );

		// The number the card prints: the student's account's count first, the list's second. Worked out for the
		// rows that are kept and for no other: it looks the student's account up, and a mentor with a hundred
		// students would otherwise cost a hundred lookups for twenty-five rows.
		foreach ( $students as $n => $student ) {
			$students[ $n ]['hours'] = self::hours( WPCPM_Mentors_Dashboard::logged_count( $listed[ $n ] ) );
		}

		$updated = get_user_meta( $user->ID, WPCPM_Mentors_Sync::META_UPDATED, true );
		$tracks  = array();

		// Each student is named as `wpcpm/find-student` names a track, by its Students record ID: the track
		// among every roster's (a `Duplicated` or `SPAM` row is none) that holds the report row the list is
		// made of. The rosters are read once, and only when there is a student to name.
		if ( array() !== $students ) {
			$counts = WPCPM_Roster_Index::counts();

			foreach ( self::roster_pool( array_keys( (array) $counts['institutions'] ), null ) as $track => $entry ) {
				$tracks[ (string) $track ] = $entry['row'];
			}
		}

		// The Student Report Card is the one of the account that track names, as find-student gives it for the
		// person, so one student has one address in both answers.
		foreach ( $students as $n => $student ) {
			$track = self::track_of_report( self::tracks_holding( $student['record_id'], $tracks ), $tracks );

			$students[ $n ]['record_id']       = $track;
			$students[ $n ]['report_card_url'] = null !== $track && isset( $tracks[ $track ]['user_id'] ) ? self::student_card( $tracks[ $track ]['user_id'] ) : null;
		}

		$named = array_values( array_unique( array_filter( array_column( $students, 'record_id' ) ) ) );

		return array(
			'answer'  => array(
				'found'    => true,
				'mentor'   => array(
					'record_id'       => $record,
					'active'          => ! empty( $row['active'] ),
					'view'            => self::mentor_view( $row ),
					'last_sign_in'    => self::date_of( isset( $row['last_sign_in'] ) ? $row['last_sign_in'] : 0 ),
					'last_visit'      => self::date_of( isset( $row['last_visit'] ) ? $row['last_visit'] : 0 ),
					'report_card_url' => self::mentor_card( $user ),
				),
				'students' => $students,
				'more'     => $more,
				'read_at'  => WPCPM_Abilities::time( $updated ),
			),
			'records' => array_merge( null === $record ? array() : array( $record ), $named ),
		);
	}

	/**
	 * `wpcpm/mentor-applications`: the mentor applications in one state, newest received first, by reference.
	 *
	 * The state is `open` (the Mentors screen's Waiting for review tab: new, held, more information asked for
	 * or a second opinion wanted; the default), `selected` (waiting for the course) or `lapsed`; anything else
	 * is ignored as if it were not asked. An application filed as spam, declined or already made a mentor is
	 * in none of them, and a row whose state is not one of those asked for when it is read is left out. The
	 * limit is a whole number from 1 to `LIST_MAX`, `LIST_MAX` when it is anything else; `more` is true when
	 * more applications are in the state than are listed.
	 *
	 * An applicant is their application's reference, such as `MAPP-2026-0007`, which the queue prints over the
	 * answers of each application. A row gives the day it was received in UTC, its state, the days it has been
	 * in that state (counted from the history's row for the move into the state: a new one from the day it was
	 * put back in the queue, if it was; one asked for more information, one asked for a second opinion and a
	 * selected one from that day; a lapsed one from the day it lapsed or was withdrawn; else from the day it
	 * arrived), the country, the languages, the hours a week and the contribution areas the applicant ticked,
	 * the teacher question (true for Yes, false for No, null for anything else), whether the address is
	 * confirmed, and the flags: `duplicate` when the checks marked another application in the queue or waiting
	 * for the course as having the same address or username, `held` for a held one. Each of the five answers is
	 * a closed one the form takes from a list or a yes or no; the teacher question is read as true, false or
	 * null and nothing else, and each of the others is kept only when it is on the form's own list of them: the
	 * languages (`WPCPM_Mentor_Application_Form::languages()`), the country (`countries()`, null when it is not
	 * on the list) and the areas (`teams()`, left out when not), which the form's validators take the same way.
	 * An answer edited by hand cannot carry text out, and a list the site has not synced yet is empty, so
	 * nothing is on it: no country and no areas, never what the application holds. A list stops at `PICKED_MAX`.
	 *
	 * The totals are the feed's two numbers of today (`WPCPM_Mentor_Application_Feed::today()`, which the feed's
	 * own `build()` uses too, and which does not walk every application's history): the open applications and the
	 * selected ones waiting for the course, as the Mentors screen and the Administrator Dashboard print them, and
	 * the count of the lapsed ones.
	 *
	 * Nothing of the applicant goes out: not the name, the address, the profile, the free-text answer, the notes
	 * in the history, what the checks raised (but the one flag) or the consent evidence. The answers come from
	 * the accessor whole, as the application class keeps them, and the five above are taken by key; the history
	 * is asked for times alone. The log keeps the input, and its `records` are the references listed.
	 *
	 * @param mixed $input `state` and `limit`.
	 * @return array `answer` and `records` (the references of the rows listed).
	 */
	public static function applications( $input = null ) {
		$input  = is_array( $input ) ? $input : array();
		$groups = array(
			'open'     => WPCPM_Mentor_Application::open_states(),
			'selected' => array( WPCPM_Mentor_Application::STATE_SELECTED ),
			'lapsed'   => array( WPCPM_Mentor_Application::STATE_LAPSED ),
		);
		$asked  = isset( $input['state'] ) && is_string( $input['state'] ) && isset( $groups[ $input['state'] ] ) ? $input['state'] : 'open';
		$states = $groups[ $asked ];
		$limit  = isset( $input['limit'] ) ? $input['limit'] : null;

		// A whole number from 1 to the list's limit; digits and a whole float are read as the number.
		if ( is_string( $limit ) && 1 === preg_match( '/^\d{1,3}$/', $limit ) ) {
			$limit = (int) $limit;
		} elseif ( is_float( $limit ) && $limit >= 1 && $limit <= WPCPM_Abilities::LIST_MAX && floor( $limit ) === $limit ) {
			$limit = (int) $limit;
		}

		$limit   = is_int( $limit ) && $limit >= 1 && $limit <= WPCPM_Abilities::LIST_MAX ? $limit : WPCPM_Abilities::LIST_MAX;
		$now     = time();
		$rows    = array();
		$records = array();
		$more    = false;

		// The form's own lists, read once. The site holds the countries and the teams once its syncs have run, and
		// until then a list is empty and nothing is on it: privacy over completeness.
		$countries = self::names( WPCPM_Mentor_Application_Form::countries() );
		$teams     = self::names( WPCPM_Mentor_Application_Form::teams() );

		// The list is oldest first; the newest received is listed first.
		foreach ( array_reverse( WPCPM_Mentor_Application::listed( $states ) ) as $post ) {
			$state = WPCPM_Mentor_Application::state_of( $post );

			if ( ! in_array( $state, $states, true ) ) {
				continue;
			}

			if ( count( $rows ) >= $limit ) {
				$more = true;
				break;
			}

			$fields    = WPCPM_Mentor_Application::fields_of( $post );
			$fields    = is_array( $fields ) ? $fields : array();
			$arrived   = (int) get_post_time( 'U', true, $post );
			$since     = self::application_since( $post, $state, $arrived );
			$teacher   = isset( $fields['teacher'] ) && is_string( $fields['teacher'] ) ? strtolower( trim( $fields['teacher'] ) ) : '';
			$reference = WPCPM_Abilities::text( WPCPM_Mentor_Application::reference_of( $post ) );
			$country   = WPCPM_Abilities::text( isset( $fields['country'] ) ? $fields['country'] : '' );
			$flags     = array();

			if ( in_array( WPCPM_Mentor_Application_Form::SIGNAL_DUPLICATE, WPCPM_Mentor_Application::signals_of( $post ), true ) ) {
				$flags[] = 'duplicate';
			}

			if ( WPCPM_Mentor_Application::STATE_HELD === $state ) {
				$flags[] = 'held';
			}

			$rows[]    = array(
				'reference'      => $reference,
				'received'       => self::date_of( $arrived ),
				'state'          => $state,
				'days_in_state'  => $since > 0 ? max( 0, intdiv( $now - $since, DAY_IN_SECONDS ) ) : null,
				'country'        => '' !== $country && in_array( $country, $countries, true ) ? $country : null,
				'languages'      => array_values( array_intersect( self::picked( isset( $fields['languages'] ) ? $fields['languages'] : array() ), WPCPM_Mentor_Application_Form::languages() ) ),
				'hours_per_week' => self::hours( isset( $fields['hours'] ) ? $fields['hours'] : '' ),
				'areas'          => array_values( array_intersect( self::picked( isset( $fields['expertise'] ) ? $fields['expertise'] : array() ), $teams ) ),
				'teacher'        => 'yes' === $teacher ? true : ( 'no' === $teacher ? false : null ),
				'confirmed'      => WPCPM_Mentor_Application::is_confirmed( (int) $post->ID ),
				'flags'          => $flags,
			);
			$records[] = $reference;
		}

		$today = WPCPM_Mentor_Application_Feed::today();

		return array(
			'answer'  => array(
				'applications' => $rows,
				'totals'       => array(
					'open'     => (int) $today['open'],
					'selected' => (int) $today['selected'],
					'lapsed'   => WPCPM_Mentor_Application::count_in( array( WPCPM_Mentor_Application::STATE_LAPSED ) ),
				),
				'more'         => $more,
			),
			'records' => array_values( array_filter( $records, 'strlen' ) ),
		);
	}

	/**
	 * When an application entered the state it is in, as a Unix time: the later of the days it was put back in
	 * the queue for a new one; the day more information, or a second opinion, was last asked for; the day a
	 * selected one was last selected; the day a lapsed one lapsed or was withdrawn. The day it arrived when the
	 * history holds no row for the move, as an older application's may not.
	 *
	 * @param object $post    The application.
	 * @param string $state   Its state.
	 * @param int    $arrived When it arrived, a Unix time, or 0.
	 * @return int A Unix time, or 0 when there is none.
	 */
	private static function application_since( $post, $state, $arrived ) {
		$id = (int) $post->ID;

		switch ( $state ) {
			case WPCPM_Mentor_Application::STATE_INFO:
				$since = WPCPM_Mentor_Application::last_at( $id, WPCPM_Mentor_Application::EVENT_INFO );
				break;

			case WPCPM_Mentor_Application::STATE_SECOND:
				$since = WPCPM_Mentor_Application::last_at( $id, WPCPM_Mentor_Application::EVENT_SECOND );
				break;

			case WPCPM_Mentor_Application::STATE_SELECTED:
				$since = WPCPM_Mentor_Application::last_at( $id, WPCPM_Mentor_Application::EVENT_SELECTED );
				break;

			case WPCPM_Mentor_Application::STATE_LAPSED:
				$since = WPCPM_Mentor_Application::decided_at( $post );
				break;

			default:
				$since = max( WPCPM_Mentor_Application::last_at( $id, WPCPM_Mentor_Application::EVENT_REOPENED ), WPCPM_Mentor_Application::last_at( $id, WPCPM_Mentor_Application::EVENT_REOPENED_ACKNOWLEDGED ) );
		}

		return (int) $since > 0 ? (int) $since : max( 0, (int) $arrived );
	}

	/**
	 * The names of one of the form's lists, cleaned the way an answer is (`WPCPM_Abilities::text()`), so that
	 * what an applicant ticked or chose can be held against them: a name that is not on the list does not go out.
	 *
	 * @param string[] $offered The form's list (`countries()`, `teams()`).
	 * @return string[] The names, each as an answer would carry it; none that cleans to nothing.
	 */
	private static function names( array $offered ) {
		return array_values( array_filter( array_map( array( 'WPCPM_Abilities', 'text' ), $offered ), 'strlen' ) );
	}

	/**
	 * The choices ticked in one pick of the form, as clean lines: each once, in the order ticked, and no more
	 * than `PICKED_MAX`. Anything in the list that is not text is left out, and so is a pick that is not a list.
	 *
	 * @param mixed $value The pick, as the answers keep it.
	 * @return string[]
	 */
	private static function picked( $value ) {
		$out = array();

		foreach ( is_array( $value ) ? $value : array() as $one ) {
			$one = WPCPM_Abilities::text( $one );

			if ( '' !== $one && ! in_array( $one, $out, true ) ) {
				$out[] = $one;
			}

			if ( count( $out ) >= self::PICKED_MAX ) {
				break;
			}
		}

		return $out;
	}

	/**
	 * The account a mentor is asked for by: the one that holds a mentor key (a Mentors record ID, or a key
	 * the site made with `mnt`), else the one `wp wpcredits mentor` finds. In site mode a key is found by the record:
	 * the account of the live mentor record that holds it, or none.
	 *
	 * @param string $who A Mentors record ID, a login, an email address or a WordPress.org profile address.
	 * @return WP_User|null
	 */
	private static function mentor_account( $who ) {
		if ( class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() && WPCPM_People_Keys::is_mentor_key( trim( (string) $who ) ) ) {
			// The account of the live mentor record that holds the key, with no stamp asked.
			$mentor = WPCPM_People::mentor( trim( (string) $who ) );
			$id     = null !== $mentor ? (int) $mentor['user_id'] : 0;
			$user   = $id > 0 ? get_user_by( 'id', $id ) : false;

			return $user instanceof WP_User ? $user : null;
		}

		if ( WPCPM_People_Keys::is_mentor_key( trim( (string) $who ) ) ) {
			// A flat list of IDs, read through `id_of()`, as every other lookup of an account by its record
			// does: on this site the rows arrive as `stdClass`.
			$found = get_users(
				array(
					'meta_key'   => WPCPM_Mentors_Sync::META_RECORD_ID,
					'meta_value' => $who,
					'number'     => 1,
					'fields'     => 'ID',
				)
			);
			$id    = ! empty( $found[0] ) ? WPCPM_Roles::id_of( $found[0] ) : 0;
			$user  = $id > 0 ? get_user_by( 'id', $id ) : false;

			// The database compares meta under its own collation, which does not tell recABC from recabc;
			// Airtable record IDs do, so the account found is checked again, as the Engagement tab's search is.
			if ( $user instanceof WP_User && trim( (string) get_user_meta( $user->ID, WPCPM_Mentors_Sync::META_RECORD_ID, true ) ) === $who ) {
				return $user;
			}
		}

		return WPCPM_Mentors_Dashboard::find_mentor( $who );
	}

	/**
	 * The Engagement tab's view a mentor is filed under, one of `WPCPM_Mentor_Engagement::views()`.
	 *
	 * A mentor is in several of the tab's views at once (everybody is in All, a mentor with students is
	 * in two or three more), so the one given is the one an Administrator looks first: the Administrators
	 * view for an Administrator who mentors, then the follow-ups in the order the tab prints them (never
	 * signed in, not seen in 30 days, no program action, students and no open hours), then With students
	 * now, then Active, and All for a mentor who stopped mentoring, whom no other view holds.
	 *
	 * @param array $row The mentor's row of the Engagement report.
	 * @return string The view's key.
	 */
	private static function mentor_view( array $row ) {
		$views = WPCPM_Mentor_Engagement::views();

		foreach ( array( WPCPM_Mentor_Engagement::VIEW_STAFF, WPCPM_Mentor_Engagement::VIEW_NEVER, WPCPM_Mentor_Engagement::VIEW_QUIET, WPCPM_Mentor_Engagement::VIEW_IDLE, WPCPM_Mentor_Engagement::VIEW_NO_HOURS, WPCPM_Mentor_Engagement::VIEW_STUDENTS, WPCPM_Mentor_Engagement::VIEW_ACTIVE ) as $view ) {
			if ( isset( $views[ $view ] ) && WPCPM_Mentor_Engagement::in_view( $row, $view ) ) {
				return $view;
			}
		}

		return WPCPM_Mentor_Engagement::VIEW_ALL;
	}

	/**
	 * The address of a student's Student Report Card as an Administrator opens it, or null when there is none.
	 *
	 * The page's own helper builds it (`WPCPM_Students_Dashboard::card_url()`): for a reader who manages the
	 * program, the page with `wpcpm_student_view` set to the account, the address the Administrator Dashboard's
	 * names open. It is null when there is no account, while the page is not published (the helper would give
	 * the front page), and when the page would not show the account, which it shows only to an account that
	 * has a Student Report Card (`WPCPM_Students_Dashboard::card_gate()`, the page's own question).
	 *
	 * @param mixed $account The student's account ID; 0 for none.
	 * @return string|null
	 */
	private static function student_card( $account ) {
		$account = is_numeric( $account ) ? (int) $account : 0;

		if ( $account <= 0 || '' === (string) WPCPM_Students_Dashboard::page_url() || ! WPCPM_Students_Dashboard::card_gate( 'S4', $account ) ) {
			return null;
		}

		return self::address( WPCPM_Students_Dashboard::card_url( $account ) );
	}

	/**
	 * The address of a mentor's Mentor Report Card as an Administrator opens it, or null when there is none.
	 *
	 * The page with `wpcpm_mentor` set to the account: the argument the page reads for a reader who manages
	 * the program, and the address the Engagement tab's View page link opens. The page has no helper of its own
	 * for it, so it is made as that link makes it, on the page's permalink. It is null while the page is not
	 * published, and when the page would not show the account, which it shows only to a mentor
	 * (`WPCPM_Mentors_Dashboard::mentor_gate()`, the page's own question).
	 *
	 * @param WP_User $user The mentor's account.
	 * @return string|null
	 */
	private static function mentor_card( WP_User $user ) {
		$page = (string) WPCPM_Mentors_Dashboard::page_url();

		if ( '' === $page || ! WPCPM_Mentors_Dashboard::mentor_gate( 'M8', $user ) ) {
			return null;
		}

		return self::address( add_query_arg( 'wpcpm_mentor', (int) $user->ID, $page ) );
	}

	/**
	 * An address of the site's own, as an answer gives it: null for none.
	 *
	 * @param mixed $url What a page's helper gave: an address, or '' while the page has none.
	 * @return string|null
	 */
	private static function address( $url ) {
		$url = is_string( $url ) ? trim( $url ) : '';

		return '' !== $url ? $url : null;
	}

	/**
	 * A time the Engagement tab recorded, as the day it fell on in UTC, or null when there is none.
	 *
	 * @param mixed $unix Unix time, a number or text; zero, below zero and anything else is never.
	 * @return string|null `Y-m-d`.
	 */
	private static function date_of( $unix ) {
		$time = WPCPM_Abilities::time( $unix );

		return null === $time ? null : substr( $time, 0, 10 );
	}

	/**
	 * The roster rows a lookup of a student looks at, each with the institution whose roster lists it.
	 *
	 * Every roster and the rows that name no institution, or, with an institution asked for, the roster of
	 * that record ID or the rosters of every institution whose name, as the institutions index holds it,
	 * holds the words. A roster whose institution the index does not hold has no name to be found by. A
	 * `Duplicated` or `SPAM` row, and a row whose record ID is no record ID, is left out.
	 *
	 * @param string[] $rosters     The institutions with a roster.
	 * @param mixed    $institution The institution asked for: a record ID, part of a name, or nothing.
	 * @return array[] Students record ID => `row` and `institution` (its record ID, '' for none).
	 */
	private static function roster_pool( array $rosters, $institution ) {
		$needle = WPCPM_Abilities::text( $institution );
		$read   = array();
		$pool   = array();

		if ( '' === $needle ) {
			$read = $rosters;
		} elseif ( WPCPM_Mentors_Sync::is_record_id( $needle ) ) {
			$read = array( $needle );
		} elseif ( mb_strlen( $needle, 'UTF-8' ) >= self::NAME_MIN ) {
			foreach ( $rosters as $id ) {
				$row  = WPCPM_Institutions_Index::row( $id );
				$name = WPCPM_Abilities::text( is_array( $row ) && isset( $row['name'] ) ? $row['name'] : '' );

				if ( '' !== $name && self::holds( $name, $needle ) ) {
					$read[] = $id;
				}
			}
		}

		$add = static function ( $row, $institution ) use ( &$pool ) {
			if ( ! is_array( $row ) || ! isset( $row['record_id'] ) || ! is_scalar( $row['record_id'] ) || ! WPCPM_People_Keys::is_enrollment_key( trim( (string) $row['record_id'] ) ) ) {
				return;
			}

			$record = trim( (string) $row['record_id'] );
			$status = isset( $row['status'] ) && is_scalar( $row['status'] ) ? trim( (string) $row['status'] ) : '';

			if ( ! isset( $pool[ $record ] ) && ! in_array( $status, WPCPM_Roster_Index::NEVER_SHOWN, true ) ) {
				$pool[ $record ] = array(
					'row'         => $row,
					'institution' => $institution,
				);
			}
		};

		foreach ( $read as $id ) {
			if ( ! WPCPM_Mentors_Sync::is_record_id( $id ) ) {
				continue;
			}

			foreach ( WPCPM_Roster_Index::rows( trim( (string) $id ) ) as $row ) {
				$add( $row, trim( (string) $id ) );
			}
		}

		if ( '' === $needle ) {
			foreach ( WPCPM_Roster_Index::unlinked() as $row ) {
				$add( $row, '' );
			}
		}

		return $pool;
	}

	/**
	 * The people a lookup of a student finds among the rows looked at, as record IDs.
	 *
	 * The one method that reads the fields of a row that hold a person, the address key, the username and
	 * the name, and only to compare them with what was asked: what it gives back is record IDs, and whether
	 * the person was found by address, username, profile address or record ID (`exact`) or only by name.
	 * The rows sharing an address key are one person, and a row without one is a person of its own.
	 *
	 * Each person found also comes back with every row of theirs among every roster's (`every`), those the
	 * institution asked for left out of the pool among them, for `mentor_tracks()` alone: those rows are
	 * read only when someone was found, and none of them is listed.
	 *
	 * @param array[]       $pool     The rows looked at, by Students record ID (`roster_pool()`).
	 * @param string        $who      What was asked.
	 * @param callable|null $everyone Gives every roster's rows when the pool is narrowed to an institution;
	 *                                null when the pool is every row already.
	 * @return array[] Each person found, in the pool's order: `exact`; `ids`, the record IDs of every row of
	 *                 theirs in the pool; and `every`, each of their rows anywhere, by record ID.
	 */
	private static function people_matching( array $pool, $who, $everyone = null ) {
		$raw   = trim( (string) $who );
		$words = WPCPM_Abilities::text( $who );
		$email = 1 === preg_match( '/^[^@\s]+@[^@\s]+$/D', $raw ) ? strtolower( $raw ) : '';
		$id    = '' === $email && WPCPM_People_Keys::is_enrollment_key( trim( (string) $raw ) ) ? $raw : '';
		$other = '' === $email && '' === $id;
		$user  = $other && 0 === preg_match( '/\s/u', $raw ) ? WPCPM_Mentors_Sync::typed_username( $raw ) : '';
		$words = $other && mb_strlen( $words, 'UTF-8' ) >= self::NAME_MIN ? $words : '';
		$rows  = array();
		$found = array();

		foreach ( $pool as $record => $entry ) {
			$row    = $entry['row'];
			$key    = strtolower( isset( $row['email_key'] ) && is_scalar( $row['email_key'] ) ? trim( (string) $row['email_key'] ) : '' );
			$person = '' !== $key ? 'address ' . $key : 'row ' . $record;

			$rows[ $person ][] = (string) $record;

			$exact = ( '' !== $email && $key === $email )
				|| ( '' !== $id && (string) $record === $id )
				|| ( '' !== $user && isset( $row['username'] ) && is_scalar( $row['username'] ) && strtolower( trim( (string) $row['username'] ) ) === $user );

			if ( $exact ) {
				$found[ $person ] = true;
			} elseif ( '' !== $words && ! isset( $found[ $person ] ) && self::holds( WPCPM_Abilities::text( isset( $row['name'] ) ? $row['name'] : '' ), $words ) ) {
				$found[ $person ] = false;
			}
		}

		if ( array() === $found ) {
			return array();
		}

		$all   = null === $everyone ? $pool : call_user_func( $everyone );
		$every = array();

		foreach ( $all as $record => $entry ) {
			$key    = strtolower( isset( $entry['row']['email_key'] ) && is_scalar( $entry['row']['email_key'] ) ? trim( (string) $entry['row']['email_key'] ) : '' );
			$person = '' !== $key ? 'address ' . $key : 'row ' . $record;

			if ( isset( $found[ $person ] ) ) {
				$every[ $person ][ (string) $record ] = $entry['row'];
			}
		}

		$out = array();

		foreach ( $found as $person => $exact ) {
			$theirs = isset( $every[ $person ] ) ? $every[ $person ] : array();

			foreach ( $rows[ $person ] as $record ) {
				if ( ! isset( $theirs[ $record ] ) ) {
					$theirs[ $record ] = $pool[ $record ]['row'];
				}
			}

			$out[] = array(
				'exact' => $exact,
				'ids'   => $rows[ $person ],
				'every' => $theirs,
			);
		}

		return $out;
	}

	/**
	 * Which of a person's tracks the mentor on their account belongs to, and that mentor's record ID.
	 *
	 * The card the students sync keeps on an account (`META_MENTOR`) is the mentor of the Students Reports
	 * row the account follows, the one `governing_reports()` chose for the address, whose record ID the same
	 * pass writes on the account (`META_RECORD_ID`). The track it belongs to is the one whose `reports` holds
	 * that record. The sync joins a report to every Students row of its address, so two tracks can hold it:
	 * then the mentor goes to the one of those whose row names a mentor, when exactly one does, and to none
	 * otherwise. An account may also follow a report no track holds, or none: then the mentor goes to the
	 * one track whose row names a mentor, when the person has exactly one such track and it is on that
	 * account, and to none otherwise. A card without a Mentors record ID is no mentor. No other track
	 * carries it: a finished track's mentor is not the mentor of the student's current report. The rows are
	 * every track the person holds, those an institution hides from the answer too, so a visible track is
	 * never given a mentor that belongs to a hidden one.
	 *
	 * @param array[] $rows The person's roster rows, every one of them, by Students record ID.
	 * @return string[] Students record ID => Mentors record ID, for the tracks that have one.
	 */
	private static function mentor_tracks( array $rows ) {
		$accounts = array();
		$named    = array();

		foreach ( $rows as $record => $row ) {
			$account = isset( $row['user_id'] ) ? (int) $row['user_id'] : 0;

			if ( $account > 0 ) {
				$accounts[ $account ][ $record ] = $row;
			}

			if ( ! empty( $row['has_mentor'] ) ) {
				$named[] = (string) $record;
			}
		}

		$out = array();

		foreach ( $accounts as $account => $tracks ) {
			$card = get_user_meta( $account, WPCPM_Students_Sync::META_MENTOR, true );

			if ( ! is_array( $card ) || ! isset( $card['record_id'] ) || ! is_scalar( $card['record_id'] ) || ! WPCPM_People_Keys::is_mentor_key( trim( (string) $card['record_id'] ) ) ) {
				continue;
			}

			$followed = get_user_meta( $account, WPCPM_Students_Sync::META_RECORD_ID, true );
			$followed = is_scalar( $followed ) ? trim( (string) $followed ) : '';
			$holding  = self::tracks_holding( $followed, $tracks );
			$track    = self::track_of_report( $holding, $tracks );

			if ( null !== $track ) {
				$out[ $track ] = trim( (string) $card['record_id'] );
			} elseif ( array() === $holding && 1 === count( $named ) && isset( $tracks[ $named[0] ] ) ) {
				// The report is on no track: the person's one track that names a mentor, when it is on this account.
				$out[ $named[0] ] = trim( (string) $card['record_id'] );
			}
		}

		return $out;
	}

	/**
	 * The tracks that hold a Students Reports record: the rows whose `reports` list it.
	 *
	 * The sync joins a report to every Students row of its address, so more than one track can hold it.
	 * What is no enrollment key (a Students Reports record ID, or a key the site made with `enr`) is held by
	 * nothing.
	 *
	 * @param string  $report The Students Reports record ID.
	 * @param array[] $rows   Students record ID => roster row.
	 * @return string[] The Students record IDs, in the rows' order.
	 */
	private static function tracks_holding( $report, array $rows ) {
		$holding = array();

		if ( ! WPCPM_People_Keys::is_enrollment_key( trim( (string) $report ) ) ) {
			return $holding;
		}

		foreach ( $rows as $record => $row ) {
			if ( isset( $row['reports'] ) && is_array( $row['reports'] ) && in_array( $report, $row['reports'], true ) ) {
				$holding[] = (string) $record;
			}
		}

		return $holding;
	}

	/**
	 * The one track a Students Reports record belongs to, of the tracks that hold it: the rule both lookups
	 * of people use, so that a mentor's mentee and a student's mentor are told apart the same way.
	 *
	 * The only track that holds it. When two or more do, the one of them whose row names a mentor, when
	 * exactly one does; otherwise none can be told.
	 *
	 * @param string[] $holding The Students record IDs of the tracks that hold it (`tracks_holding()`).
	 * @param array[]  $rows    Students record ID => roster row, those of `$holding` among them.
	 * @return string|null The Students record ID, or null.
	 */
	private static function track_of_report( array $holding, array $rows ) {
		if ( 1 === count( $holding ) ) {
			return $holding[0];
		}

		$named = array();

		foreach ( $holding as $record ) {
			if ( ! empty( $rows[ $record ]['has_mentor'] ) ) {
				$named[] = $record;
			}
		}

		return count( $holding ) > 1 && 1 === count( $named ) ? $named[0] : null;
	}

	/**
	 * One track of a student as `wpcpm/find-student` answers it: what the program records of a Students row,
	 * and nothing of the person.
	 *
	 * @param string      $record      The Students record ID.
	 * @param array       $row         The roster row.
	 * @param string      $institution The record ID of the institution whose roster lists it; '' for none.
	 * @param string|null $mentor      The Mentors record ID of the mentor this track belongs to, or null
	 *                                 (`mentor_tracks()`).
	 * @return array
	 */
	private static function track( $record, array $row, $institution, $mentor ) {
		$account = isset( $row['user_id'] ) ? (int) $row['user_id'] : 0;
		$status  = WPCPM_Abilities::text( isset( $row['status'] ) ? $row['status'] : '' );
		$start   = self::day( isset( $row['start'] ) ? $row['start'] : '' );
		$course  = null;

		// The course a student waiting to graduate took, as every screen names it: the one their account
		// keeps, and only while a track on this site holds it.
		if ( WPCPM_Program::STATUS_PENDING === $status ) {
			$kept   = WPCPM_Abilities::text( WPCPM_Program::course_status( $status, $account ) );
			$course = '' !== $kept ? $kept : null;
		}

		return array(
			'record_id'        => $record,
			'status'           => $status,
			'institution'      => self::school( $institution ),
			'cohort'           => null === $start ? null : WPCPM_Cohort::key( $start ),
			'start'            => $start,
			'end'              => self::day( isset( $row['end'] ) ? $row['end'] : '' ),
			'has_mentor'       => ! empty( $row['has_mentor'] ),
			'mentor_record_id' => $mentor,
			'team'             => WPCPM_Abilities::text( isset( $row['team'] ) ? $row['team'] : '' ),
			'hours'            => self::hours( isset( $row['hours'] ) ? $row['hours'] : '' ),
			'reports'          => isset( $row['reports'] ) && is_array( $row['reports'] ) ? count( $row['reports'] ) : 0,
			'waiting_course'   => $course,
		);
	}

	/**
	 * A student's institution as an answer gives it: an organization, so by its record ID and name.
	 *
	 * @param string $institution The institution's record ID; '' for none.
	 * @return array|null
	 */
	private static function school( $institution ) {
		if ( '' === $institution ) {
			return null;
		}

		$index = WPCPM_Institutions_Index::row( $institution );

		return array(
			'record_id' => $institution,
			'name'      => WPCPM_Abilities::text( is_array( $index ) && isset( $index['name'] ) ? $index['name'] : '' ),
		);
	}

	/**
	 * The answers of a registration the site keeps, by column.
	 *
	 * @param array|null $kept The enrollment (`WPCPM_Enrollments::get()`), or null for none.
	 * @return array
	 */
	private static function registration( $kept ) {
		return isset( $kept['registration'] ) && is_array( $kept['registration'] ) ? $kept['registration'] : array();
	}

	/**
	 * What a student asked for and said when they registered, and what their school offers: the keys a track and a waiting
	 * student share. The courses ticked for the school are given beside the answer: they are no answer of the student's.
	 * The accessibility needs are never read, and nor is any other answer.
	 *
	 * @param array                 $answers The registration's answers, by column.
	 * @param array<string, string> $courses The courses the school offers and the site runs, status to name.
	 * @return array `preferred_language` and `course_asked`, each null when none is on record; `school_courses`, a list
	 *               of names; `hours_expected`, a number or null; and `languages`, a list of names.
	 */
	private static function wishes( array $answers, array $courses ) {
		return array(
			'preferred_language' => self::wish( $answers, self::COLUMN_LANGUAGE ),
			'course_asked'       => self::wish( $answers, self::COLUMN_COURSE ),
			'school_courses'     => array_values( array_map( array( 'WPCPM_Abilities', 'text' ), $courses ) ),
			'hours_expected'     => self::hours( isset( $answers[ self::COLUMN_HOURS ] ) ? $answers[ self::COLUMN_HOURS ] : '' ),
			'languages'          => self::listed( isset( $answers[ self::COLUMN_LANGUAGES ] ) ? $answers[ self::COLUMN_LANGUAGES ] : '' ),
		);
	}

	/**
	 * The names a value of a record holds, a list or a text with commas: each once, in the record's order, a record ID
	 * that stayed in place of a name left out. An old record may hold typed text, so addresses and phone numbers are
	 * hidden as everywhere else (`masked()`). A list stops at `PICKED_MAX`.
	 *
	 * @param mixed $value The value.
	 * @return string[]
	 */
	private static function listed( $value ) {
		$names = array();

		// A text is masked before it is cut at its commas: a phone number written with one would pass in two pieces.
		foreach ( is_array( $value ) ? $value : explode( ',', is_scalar( $value ) ? self::masked( (string) $value ) : '' ) as $name ) {
			$name = is_scalar( $name ) ? trim( (string) $name ) : '';

			if ( '' !== $name && ! WPCPM_Mentors_Sync::is_record_id( $name ) ) {
				$names[] = WPCPM_Abilities::text( self::masked( $name ) );
			}
		}

		return self::picked( $names );
	}

	/**
	 * One answer of a registration (`wishes()`). A record ID that stayed in place of a name says nothing to a
	 * reader and is left out. The form's answers are fixed choices, but an old record may hold typed text, so
	 * addresses and phone numbers are hidden as everywhere else (`masked()`).
	 *
	 * @param array  $answers The registration's answers, by column.
	 * @param string $column  The column.
	 * @return string|null The answer on one line, or null when there is none.
	 */
	private static function wish( array $answers, $column ) {
		$kept  = isset( $answers[ $column ] ) ? $answers[ $column ] : '';
		$kept  = is_array( $kept ) ? implode( ',', array_filter( $kept, 'is_scalar' ) ) : ( is_scalar( $kept ) ? (string) $kept : '' );
		$parts = array();

		foreach ( explode( ',', $kept ) as $part ) {
			if ( '' !== trim( $part ) && ! WPCPM_Mentors_Sync::is_record_id( trim( $part ) ) ) {
				$parts[] = trim( $part );
			}
		}

		$text = WPCPM_Abilities::text( self::masked( implode( ', ', $parts ) ) );

		return '' === $text ? null : $text;
	}

	/**
	 * Hours as a row holds them: kept as the base sends them, and some are fractional, so a whole number stays
	 * whole.
	 *
	 * @param mixed $value The value.
	 * @return int|float|null A number, or null when the row holds none.
	 */
	private static function hours( $value ) {
		$hours = is_scalar( $value ) ? trim( (string) $value ) : '';
		$hours = is_numeric( $hours ) ? 0 + $hours : null;

		return is_float( $hours ) && ! is_finite( $hours ) ? null : $hours;
	}

	/**
	 * A day as a roster row or Partnership card holds it, when it is one: `Y-m-d`, a date that exists, or null.
	 *
	 * @param mixed $value The value.
	 * @return string|null
	 */
	private static function day( $value ) {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';

		return WPCPM_Cohort::NONE !== WPCPM_Cohort::key( $value ) ? $value : null;
	}

	/**
	 * Whether a text holds some words, case-insensitive.
	 *
	 * @param string $text  The text, cleaned.
	 * @param string $words The words, cleaned.
	 * @return bool
	 */
	private static function holds( $text, $words ) {
		return false !== ( function_exists( 'mb_stripos' ) ? mb_stripos( $text, $words, 0, 'UTF-8' ) : stripos( $text, $words ) );
	}

	/**
	 * Whether a school's record is marked Spam (`SPAM_STAGE`), its stage trimmed as the Pipeline
	 * tab trims it, so "SPAM " is Spam too. Neither school question returns one (owner, 16 December 2026): it is not a
	 * school, and what was typed into it, a stranger's name or a long number included, stays on the site.
	 *
	 * @param mixed $stage The stage as the record holds it.
	 * @return bool
	 */
	private static function is_spam( $stage ) {
		return self::SPAM_STAGE === trim( (string) $stage );
	}

	/**
	 * A pipeline stage as an answer names it: cleaned, and the stage a record with none is counted in.
	 *
	 * @param mixed $stage A stage as the index holds it.
	 * @return string
	 */
	private static function stage( $stage ) {
		$stage = WPCPM_Abilities::text( $stage );

		return '' !== $stage ? $stage : self::NO_STAGE;
	}

	/**
	 * A map whose keys are data, as an object: `{}` in the JSON when it is empty, where an empty array would
	 * be `[]`, and the same shape whatever its keys are (a key such as "0" would make a list of it).
	 *
	 * @param array $values Key => value.
	 * @return object
	 */
	private static function map( array $values ) {
		return (object) $values;
	}

	/*
	 * --------------------------------------------------------------------
	 * The schemas
	 * --------------------------------------------------------------------
	 */

	/**
	 * The page a list of students takes.
	 *
	 * @return array
	 */
	private static function page_of_students() {
		return array(
			'type'        => 'integer',
			'minimum'     => 1,
			'maximum'     => self::PAGE_LAST,
			'default'     => 1,
			'description' => __( 'The page to read, from one; 25 students per page.', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * What an ability takes, for `wp_register_ability()`'s `input_schema`.
	 *
	 * Two abilities take nothing and declare nothing. The engagement summary's input is optional, so its
	 * schema says `default` is an empty list, which core hands to a call that gives no input at all.
	 * `as_of` is checked by its pattern as well as by its format, as core does not check the format `date`.
	 * A lookup of a student requires `who`, and a lookup of a mentor `mentor`, each of three characters or
	 * more, so core refuses a shorter one before the build, and takes it up to `WHO_MAX`, the length of a
	 * profile address. The mentor applications take a state and a limit, both optional, and their default is
	 * an empty list, as the engagement summary's is, and so is the default of the mentors' hours, which take a period.
	 *
	 * @param string $method The builder's name: `program_counts`, `waiting`, `engagement`, `mentor_hours`, `institutions`,
	 *                       `students`, `mentor`, `applications`, `guides`, `student_message` or `mentor_note`.
	 * @return array|null The schema, or null for an ability that takes no input.
	 */
	public static function input_schema( $method ) {
		if ( 'assigned' === $method ) {
			return array(
				'type'                 => 'object',
				'properties'           => array(
					'page' => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'default'     => 1,
						'description' => __( 'The page to read, from one; 25 assigned institutions per page.', 'wpcredits-program-manager' ),
					),
					'administrator' => array(
						'type'        => 'string',
						'minLength'   => 1,
						'maxLength'   => self::ASKED_MAX,
						'description' => __( 'The Administrator whose schools to list: the full name, or three or more characters of it. Leave it out for your own schools.', 'wpcredits-program-manager' ),
					),
				),
				'additionalProperties' => false,
				'default'              => array(),
			);
		}

		if ( 'engagement' === $method ) {
			return array(
				'type'                 => 'object',
				'properties'           => array(
					'as_of' => array(
						'type'        => 'string',
						'format'      => 'date',
						'pattern'     => '^\d{4}-\d{2}-\d{2}$',
						'description' => __( 'The day to count as of, as Y-m-d. A past day counts as of the end of that day in UTC; today and any day to come count as of now. Leave it out to count as of now.', 'wpcredits-program-manager' ),
					),
				),
				'additionalProperties' => false,
				'default'              => array(),
			);
		}

		if ( 'mentor_hours' === $method ) {
			return array(
				'type'                 => 'object',
				'properties'           => array(
					'period' => array(
						'type'        => 'string',
						'pattern'     => '^\d{4}-(0[1-9]|1[0-2]|Q[1-4]|H[12])$',
						'description' => __( 'A month as 2026-12, a quarter as 2026-Q4 or a semester as 2026-H2. Only its months that are over count. Leave it out for the month just ended, which is also the answer for a period with no month over yet.', 'wpcredits-program-manager' ),
					),
				),
				'additionalProperties' => false,
				'default'              => array(),
			);
		}

		if ( 'institutions' === $method ) {
			return array(
				'type'                 => 'object',
				'properties'           => array(
					'institution' => array(
						'type'        => 'string',
						'minLength'   => self::NAME_MIN,
						'maxLength'   => WPCPM_Abilities::TEXT_MAX,
						'description' => __( 'An institution\'s record ID, or three or more characters of its name. At most five institutions are returned.', 'wpcredits-program-manager' ),
					),
					'cohort'      => array(
						'type'        => 'string',
						'pattern'     => '^\d{4}-H[12]$',
						'description' => __( 'A semester, YYYY-H1 for January to June or YYYY-H2 for July to December. Leave it out to count every semester.', 'wpcredits-program-manager' ),
					),
				),
				'required'             => array( 'institution' ),
				'additionalProperties' => false,
			);
		}

		if ( 'institution_students' === $method ) {
			return array(
				'type'                 => 'object',
				'properties'           => array(
					'institution' => array(
						'type'        => 'string',
						'minLength'   => self::NAME_MIN,
						'maxLength'   => WPCPM_Abilities::TEXT_MAX,
						'description' => __( 'An institution\'s record ID, or three or more characters of its name. When the words mean more than one institution, the answer gives the institutions and no students: ask again with one record ID.', 'wpcredits-program-manager' ),
					),
					'group'       => array(
						'type'        => 'string',
						'enum'        => self::GROUPS,
						'description' => __( 'One group alone: registered (asked to join, and waits for an Administrator\'s decision), current, waiting (enrolled, with no report and no mentor yet), finished or not_started. Leave it out for every group.', 'wpcredits-program-manager' ),
					),
					'cohort'      => array(
						'type'        => 'string',
						'pattern'     => '^\d{4}-H[12]$',
						'description' => __( 'A semester, YYYY-H1 for January to June or YYYY-H2 for July to December, by the day the student starts. Leave it out for every semester.', 'wpcredits-program-manager' ),
					),
					'page'        => self::page_of_students(),
				),
				'required'             => array( 'institution' ),
				'additionalProperties' => false,
			);
		}

		if ( 'quiet_students' === $method ) {
			return array(
				'type'                 => 'object',
				'properties'           => array(
					'institution'    => array(
						'type'        => 'string',
						'minLength'   => self::NAME_MIN,
						'maxLength'   => WPCPM_Abilities::TEXT_MAX,
						'description' => __( 'One institution\'s students alone: its record ID, or three or more characters of its name. When the words mean more than one institution, the answer gives the institutions and no students: ask again with one record ID. Leave it out for every institution.', 'wpcredits-program-manager' ),
					),
					'without_mentor' => array(
						'type'        => 'boolean',
						'default'     => false,
						'description' => __( 'True for the students without a mentor alone.', 'wpcredits-program-manager' ),
					),
					'page'           => self::page_of_students(),
				),
				'additionalProperties' => false,
				'default'              => array(),
			);
		}

		if ( 'waiting_students' === $method ) {
			return array(
				'type'                 => 'object',
				'properties'           => array(
					'page' => self::page_of_students(),
				),
				'additionalProperties' => false,
				'default'              => array(),
			);
		}

		if ( 'mentors' === $method ) {
			$words = static function ( $description ) {
				return array(
					'type'        => 'string',
					'minLength'   => 2,
					'maxLength'   => WPCPM_Abilities::TEXT_MAX,
					'description' => $description,
				);
			};

			return array(
				'type'                 => 'object',
				'properties'           => array(
					'language' => $words( __( 'A language the mentor speaks, in English, such as Spanish. The whole name, or the start of one of its words when it is no name of a language.', 'wpcredits-program-manager' ) ),
					'area'     => $words( __( 'A contribution area the mentor knows, such as Polyglots or Core. The whole name, or the start of one of its words when it is no name of an area.', 'wpcredits-program-manager' ) ),
					'country'  => $words( __( 'The country the mentor lives in, in English. The whole name, or the start of one of its words when it is no name of a country.', 'wpcredits-program-manager' ) ),
					'page'     => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'maximum'     => self::PAGE_LAST,
						'default'     => 1,
						'description' => __( 'The page to read, from one; 25 mentors per page.', 'wpcredits-program-manager' ),
					),
				),
				'additionalProperties' => false,
				'default'              => array(),
			);
		}

		if ( 'students' === $method ) {
			return array(
				'type'                 => 'object',
				'properties'           => array(
					'who'         => array(
						'type'        => 'string',
						'minLength'   => self::NAME_MIN,
						'maxLength'   => self::WHO_MAX,
						'description' => __( 'The student: an email address, a WordPress.org username or profile address, a Students record ID, or three or more characters of a name. At most ten people are returned, by record ID and never by name.', 'wpcredits-program-manager' ),
					),
					'institution' => array(
						'type'        => 'string',
						'minLength'   => self::NAME_MIN,
						'maxLength'   => WPCPM_Abilities::TEXT_MAX,
						'description' => __( 'An institution\'s record ID, or three or more characters of its name, to look among its students only. Leave it out to look among every institution\'s students and those with none.', 'wpcredits-program-manager' ),
					),
				),
				'required'             => array( 'who' ),
				'additionalProperties' => false,
			);
		}

		if ( 'mentor' === $method ) {
			return array(
				'type'                 => 'object',
				'properties'           => array(
					'mentor' => array(
						'type'        => 'string',
						'minLength'   => self::NAME_MIN,
						'maxLength'   => self::WHO_MAX,
						'description' => __( 'The mentor: a Mentors record ID, a WordPress username, an email address or a WordPress.org profile address. The mentor and the students are returned by record ID and never by name; at most 25 students are returned.', 'wpcredits-program-manager' ),
					),
				),
				'required'             => array( 'mentor' ),
				'additionalProperties' => false,
			);
		}

		if ( 'applications' === $method ) {
			return array(
				'type'                 => 'object',
				'properties'           => array(
					'state' => array(
						'type'        => 'string',
						'enum'        => array( 'open', 'selected', 'lapsed' ),
						'default'     => 'open',
						'description' => __( 'Which applications to list: `open` (the default) for those in the queue, new, held, asked for more information or waiting for a second opinion; `selected` for those waiting for the course; `lapsed` for those that closed. An application filed as spam, declined or already made a mentor is never listed.', 'wpcredits-program-manager' ),
					),
					'limit' => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'maximum'     => WPCPM_Abilities::LIST_MAX,
						'default'     => WPCPM_Abilities::LIST_MAX,
						'description' => __( 'How many applications to list, the newest received first, from 1 to 25. When more are in the state, `more` says so.', 'wpcredits-program-manager' ),
					),
				),
				'additionalProperties' => false,
				'default'              => array(),
			);
		}

		if ( 'guides' === $method ) {
			return array(
				'type'                 => 'object',
				'properties'           => array(
					'words'    => array(
						'type'        => 'string',
						'minLength'   => 2,
						'maxLength'   => self::SEARCH_MAX,
						'description' => __( 'English search words for what to look up, such as book a call or collaboration agreement. The passages that match them best come back, best first.', 'wpcredits-program-manager' ),
					),
					'audience' => array(
						'type'        => 'string',
						'enum'        => self::HOME_AUDIENCES,
						'description' => __( 'The guide to favor when passages match about equally: student, mentor, institution, sponsor or administrator. Every guide, the FAQ and the handbook are searched whichever is given. Leave it out to favor none.', 'wpcredits-program-manager' ),
					),
				),
				'required'             => array( 'words' ),
				'additionalProperties' => false,
			);
		}

		if ( 'student_message' === $method ) {
			return self::student_message_input();
		}

		if ( 'mentor_note' === $method ) {
			return self::mentor_note_input();
		}

		return null;
	}

	/**
	 * What an ability answers, for `wp_register_ability()`'s `output_schema`: every key the answer can hold.
	 *
	 * An object with fixed keys is closed. The three maps whose keys are data say what their values are
	 * instead. A key that is only there while it has something to say (an outcome figure that may not be
	 * shown) is a property that is not required; a value that may be missing (a track's dates, its
	 * institution) is there as null, and its type says so. `WPCPM_Abilities::definitions()` adds the schema's
	 * description, the sentence that tells the reader a name in an answer is data.
	 *
	 * @param string $method The builder's name.
	 * @return array The schema.
	 */
	public static function output_schema( $method ) {
		switch ( $method ) {
			case 'program_counts':
				return self::program_counts_schema();

			case 'waiting':
				return self::waiting_schema();

			case 'engagement':
				return self::engagement_schema();

			case 'mentor_hours':
				return self::mentor_hours_schema();

			case 'assigned':
				return self::assigned_schema();

			case 'institutions':
				return self::institutions_schema();

			case 'students':
				return self::students_schema();

			case 'waiting_students':
				return self::waiting_students_schema();

			case 'quiet_students':
				return self::quiet_students_schema();

			case 'institution_students':
				return self::institution_students_schema();

			case 'mentors':
				return self::mentors_schema();

			case 'mentor':
				return self::mentor_schema();

			case 'applications':
				return self::applications_schema();

			case 'guides':
				return self::guides_schema();

			case 'student_message':
				return self::student_message_schema();

			case 'mentor_note':
				return self::mentor_note_schema();
		}

		return array();
	}

	/**
	 * The schema of `program_counts()`.
	 *
	 * @return array
	 */
	private static function program_counts_schema() {
		$figure = self::object(
			array(
				'share' => self::integer( __( 'The share, as a whole percent.', 'wpcredits-program-manager' ) ),
				'count' => self::integer( __( 'How many, the share\'s numerator.', 'wpcredits-program-manager' ) ),
				'n'     => self::integer( __( 'Out of how many, the share\'s denominator.', 'wpcredits-program-manager' ) ),
			)
		);

		return self::object(
			array(
				'semester'            => self::text_of( __( 'The current semester: YYYY-H1 for January to June, YYYY-H2 for July to December.', 'wpcredits-program-manager' ) ),
				'students'            => self::object(
					array(
						'tracks'                     => self::keyed(
							self::object(
								array(
									'in_progress' => self::integer( __( 'Students in progress on this track now.', 'wpcredits-program-manager' ) ),
									'signed_up'   => self::integer( __( 'Students who signed up on this track this semester.', 'wpcredits-program-manager' ) ),
								)
							),
							__( 'Per track, by the track\'s label.', 'wpcredits-program-manager' )
						),
						'finished_this_semester'     => self::integer( __( 'Students who graduated this semester, across every track.', 'wpcredits-program-manager' ) ),
						'institutions_with_students' => self::integer( __( 'Institutions with at least one student in progress.', 'wpcredits-program-manager' ) ),
						'read_at'                    => self::when( __( 'When the roster was last read, ISO 8601 in UTC; null when it never was.', 'wpcredits-program-manager' ) ),
					)
				),
				'mentors'             => self::object(
					array(
						'active' => self::integer( __( 'Active mentors, staff not counted.', 'wpcredits-program-manager' ) ),
						'staff'  => self::integer( __( 'Active mentors who are program staff.', 'wpcredits-program-manager' ) ),
					)
				),
				'institutions'        => self::object(
					array(
						'by_stage' => self::keyed(
							self::integer( __( 'Institutions at this pipeline stage.', 'wpcredits-program-manager' ) ),
							/* translators: "No stage" is a key of the answer, which stays in English: keep it as it is. */
							__( 'Institutions per pipeline stage; "No stage" counts those with none.', 'wpcredits-program-manager' )
						),
						'read_at'  => self::when( __( 'When the institutions were last read, ISO 8601 in UTC; null when they never were.', 'wpcredits-program-manager' ) ),
					)
				),
				'sponsors'            => self::object(
					array(
						'approved'             => self::integer( __( 'Approved sponsors, test sponsors included.', 'wpcredits-program-manager' ) ),
						'test_approved'        => self::integer( __( 'Of the approved sponsors, how many are test sponsors.', 'wpcredits-program-manager' ) ),
						'with_accounts'        => self::integer( __( 'Approved sponsors that hold an account.', 'wpcredits-program-manager' ) ),
						'live_offers'          => self::integer( __( 'Offers live today.', 'wpcredits-program-manager' ) ),
						'claims_this_semester' => self::integer( __( 'Claims made since this semester began.', 'wpcredits-program-manager' ) ),
						'tiers'                => self::keyed( self::integer( __( 'Approved sponsors in this tier.', 'wpcredits-program-manager' ) ), __( 'Approved sponsors per tier.', 'wpcredits-program-manager' ) ),
					)
				),
				'mentor_applications' => self::object(
					array(
						'open'             => self::integer( __( 'Mentor applications waiting for review.', 'wpcredits-program-manager' ) ),
						'selected_waiting' => self::integer( __( 'Mentor applications selected and waiting for the course.', 'wpcredits-program-manager' ) ),
					)
				),
				'outcome_figures'     => self::object(
					array(
						'read_at'    => self::when( __( 'When the outcome figures were last read, ISO 8601 in UTC; null when no figure may be shown.', 'wpcredits-program-manager' ) ),
						'graduation' => $figure,
						'recommend'  => $figure,
						'keep'       => $figure,
					),
					array( 'read_at' ),
					__( 'Only the figures that may be shown are there.', 'wpcredits-program-manager' )
				),
			)
		);
	}

	/**
	 * The schema of `waiting()`.
	 *
	 * @return array
	 */
	private static function waiting_schema() {
		return self::object(
			array(
				'tiles'           => array(
					'type'        => 'array',
					'description' => __( 'What waits for a decision, in the order the dashboard lists it. Empty when nothing waits.', 'wpcredits-program-manager' ),
					'items'       => self::object(
						array(
							'key'   => self::text_of( __( 'The tile\'s name.', 'wpcredits-program-manager' ) ),
							'label' => self::text_of( __( 'What the tile counts.', 'wpcredits-program-manager' ) ),
							'count' => self::integer( __( 'How many wait. Past the screen\'s ceiling this is a lower bound.', 'wpcredits-program-manager' ) ),
							'shown' => self::text_of( __( 'The number as the dashboard prints it, for example 25+.', 'wpcredits-program-manager' ) ),
							'open'  => self::text_of( __( 'The address that opens it; empty when there is no published dashboard page to open it on.', 'wpcredits-program-manager' ) ),
						)
					),
				),
				'nothing_waiting' => array(
					'type'        => 'boolean',
					'description' => __( 'True when no tile is listed.', 'wpcredits-program-manager' ),
				),
				'syncs'           => array(
					'type'        => 'array',
					'description' => __( 'Each sync, with when it last ran and runs next.', 'wpcredits-program-manager' ),
					'items'       => self::object(
						array(
							'key'        => self::text_of( __( 'The sync\'s name.', 'wpcredits-program-manager' ) ),
							'label'      => self::text_of( __( 'The sync, as the dashboard names it.', 'wpcredits-program-manager' ) ),
							'last_run'   => self::when( __( 'When it last ran, ISO 8601 in UTC; null when it never has.', 'wpcredits-program-manager' ) ),
							'next_run'   => self::when( __( 'When it runs next, ISO 8601 in UTC; null when none is booked.', 'wpcredits-program-manager' ) ),
							'needs_look' => array(
								'type'        => 'boolean',
								'description' => __( 'Whether the dashboard counts it among the syncs that need a look: its last run left an error, or, while Automatic sync is on, none finished in the last six hours. The outcome figures\' weekly read needs a look when it was held or failed or has stopped.', 'wpcredits-program-manager' ),
							),
						)
					),
				),
			)
		);
	}

	/**
	 * The schema of `engagement()`.
	 *
	 * @return array
	 */
	private static function engagement_schema() {
		$summary = array();

		foreach ( self::ENGAGEMENT_KEYS as $key ) {
			$summary[ $key ] = self::integer();
		}

		return self::object(
			array(
				'as_of'   => array(
					'type'        => 'string',
					'format'      => 'date-time',
					'description' => __( 'The time the figures were counted as of, ISO 8601 in UTC.', 'wpcredits-program-manager' ),
				),
				'summary' => self::object( $summary, null, __( 'The figures of the Mentor engagement card: active mentors, how many signed in, were seen in 30 and in 7 days, have no sign-in on record, acted or stayed idle, those with students and what they set up, the calls and group sessions held, upcoming and noted, and the staff.', 'wpcredits-program-manager' ) ),
			)
		);
	}

	/**
	 * The schema of `mentor_hours()`.
	 *
	 * @return array
	 */
	private static function mentor_hours_schema() {
		$given = array(
			'hours'           => self::described( array( 'type' => array( 'number', 'null' ) ), __( 'The hours given, to a tenth; null when they are held back. Hours that name two or three areas are shared equally between them.', 'wpcredits-program-manager' ) ),
			'mentors'         => self::described( array( 'type' => array( 'integer', 'null' ) ), __( 'How many mentors gave them; null when the hours are held back.', 'wpcredits-program-manager' ) ),
			'fewer_than_five' => self::described( array( 'type' => 'boolean' ), __( 'Whether fewer than five mentors gave hours here, in the period or in one of its months, so that the hours are held back. Say so, and do not estimate them.', 'wpcredits-program-manager' ) ),
		);
		$none  = self::object( $given, null, __( 'The hours whose mentors named no area, by the same rule; null when there are none.', 'wpcredits-program-manager' ) );

		$none['type'] = array( 'object', 'null' );

		return self::object(
			array(
				'as_of'        => self::described(
					array(
						'type'   => 'string',
						'format' => 'date-time',
					),
					__( 'The time the hours were added up, ISO 8601 in UTC.', 'wpcredits-program-manager' )
				),
				'period'       => self::described( array( 'type' => 'string' ), __( 'The period the answer is for: a month, a quarter (Q1 to Q4) or a semester (H1 or H2).', 'wpcredits-program-manager' ) ),
				'months'       => self::described(
					array(
						'type'  => 'array',
						'items' => array( 'type' => 'string' ),
					),
					__( 'The months of it that are over and counted.', 'wpcredits-program-manager' )
				),
				'months_asked' => self::described(
					array(
						'type'  => 'array',
						'items' => array( 'type' => 'string' ),
					),
					__( 'Those of them that mentors were asked about. Nobody was asked about the others, so no answer for them says nothing about the mentors. Say so when any is missing.', 'wpcredits-program-manager' )
				),
				'asking'       => self::described( array( 'type' => 'boolean' ), __( 'Whether mentors are asked for their hours now.', 'wpcredits-program-manager' ) ),
				'answered'     => self::integer( __( 'How many mentors answered for the period. An answer of no hours is an answer.', 'wpcredits-program-manager' ) ),
				'asked'        => self::integer( __( 'Out of how many: the mentors who were asked about any of its months, and whoever answered. 0 when nobody was asked. Mentors who leave after a month\'s question is over stay counted; one whose record is removed or erased does not.', 'wpcredits-program-manager' ) ),
				'areas'        => self::described(
					array(
						'type'  => 'array',
						'items' => self::object( array( 'name' => self::described( array( 'type' => 'string' ), __( 'The contribution area.', 'wpcredits-program-manager' ) ) ) + $given ),
					),
					__( 'The areas, the most hours first, then by name those whose hours are held back. Empty when nobody gave hours to one.', 'wpcredits-program-manager' )
				),
				'no_area'      => $none,
			)
		);
	}

	/**
	 * The schema of `institutions()`.
	 *
	 * @return array
	 */
	private static function institutions_schema() {
		$students = array();

		foreach ( self::GROUPS as $group ) {
			$students[ $group ] = self::integer( 'registered' === $group ? __( 'The students who asked to join and wait for an Administrator\'s decision. They are in no other group, and are not counted as current.', 'wpcredits-program-manager' ) : '' );
		}

		$students['cohort'] = array(
			'type'        => array( 'string', 'null' ),
			'description' => __( 'The semester the counts are for; null for every semester.', 'wpcredits-program-manager' ),
		);

		return self::object(
			array(
				'matches'              => array(
					'type'        => 'array',
					'description' => __( 'The institutions found, by name A to Z; at most five. Empty when none was found.', 'wpcredits-program-manager' ),
					'items'       => self::object(
						array(
							'record_id'     => self::text_of( __( 'The institution\'s record ID.', 'wpcredits-program-manager' ) ),
							'name'          => self::text_of( __( 'The institution\'s name.', 'wpcredits-program-manager' ) ),
							'test'          => array(
								'type'        => 'boolean',
								'description' => __( 'True for a test institution, whose name starts with the word TEST: it is left out of every count the site gives.', 'wpcredits-program-manager' ),
							),
							/* translators: "No stage" is a value of the answer, which stays in English: keep it as it is. */
							'stage'         => self::text_of( __( 'Its pipeline stage; "No stage" when it has none.', 'wpcredits-program-manager' ) ),
							'country'       => self::text_of( __( 'Its country\'s name; empty when none is recorded.', 'wpcredits-program-manager' ) ),
							'city'          => self::text_of( __( 'Its city; empty when none is recorded.', 'wpcredits-program-manager' ) ),
							'agreement'     => self::object(
								array(
									'status'       => self::text_of( __( 'The Collaboration Agreement\'s status; empty when there is none.', 'wpcredits-program-manager' ) ),
									'kind'         => self::text_of( __( 'The kind of agreement; empty when there is none.', 'wpcredits-program-manager' ) ),
									'submitted_on' => self::text_of( __( 'The day it was submitted, as Y-m-d; empty when it was not.', 'wpcredits-program-manager' ) ),
									'accepted_on'  => self::text_of( __( 'The day the program accepted it, as Y-m-d; empty when it has not.', 'wpcredits-program-manager' ) ),
									'signed_on'    => self::text_of( __( 'The day it was signed, as Y-m-d; empty when it was not.', 'wpcredits-program-manager' ) ),
									'has_document' => array(
										'type'        => 'boolean',
										'description' => __( 'Whether a signed document is on file.', 'wpcredits-program-manager' ),
									),
								)
							),
							'members'       => self::integer( __( 'How many accounts act for the institution. None is named.', 'wpcredits-program-manager' ) ),
							'students'      => self::object( $students, null, __( 'Its students per group, for the semester asked for or for every semester.', 'wpcredits-program-manager' ) ),
							'talks'         => self::object(
								array(
									'assigned'           => array(
										'type'        => 'string',
										'enum'        => array( 'you', 'another', 'nobody' ),
										'description' => __( 'Whether the school is assigned to you, another account or nobody.', 'wpcredits-program-manager' ),
									),
									'administrator'      => self::name_or_none( __( 'The name of the Administrator the school is assigned to, as on its Partnership card, which says so when the person is no Administrator now; null for nobody, and for an account that is gone or has no name.', 'wpcredits-program-manager' ) ),
									'next_step'          => self::text_of( __( 'Its next step, with email addresses and phone numbers hidden, cleaned and cut at 200 characters; empty when none is recorded.', 'wpcredits-program-manager' ) ),
									'follow_up'          => self::date_of_day( __( 'The follow-up day as Y-m-d; null when absent or invalid.', 'wpcredits-program-manager' ) ),
									'last_contact'       => self::date_of_day( __( 'The last contact day as Y-m-d; null when absent or invalid.', 'wpcredits-program-manager' ) ),
									'first_students'     => self::date_of_day( __( 'The day the first students begin as Y-m-d; null when absent or invalid.', 'wpcredits-program-manager' ) ),
									'estimated_students' => array(
										'type'        => array( 'integer', 'null' ),
										'description' => __( 'Its estimated students as a whole number; null when absent or invalid.', 'wpcredits-program-manager' ),
									),
									'notes_total'        => self::integer( __( 'How many partnership notes the school has, as the notes reader lists them.', 'wpcredits-program-manager' ) ),
								)
							),
							'notes'         => array(
								'type'        => 'array',
								'maxItems'    => 10,
								'description' => __( 'The newest ten partnership notes, by date then post ID descending. Names in a note stay as written.', 'wpcredits-program-manager' ),
								'items'       => self::object(
									array(
										'date' => self::when( __( 'When the note was written, ISO 8601 in UTC; null when its time is unavailable.', 'wpcredits-program-manager' ) ),
										'by'   => array(
											'type'        => 'string',
											'enum'        => array( 'administrator', 'import' ),
											'description' => __( 'The author kind: administrator for an account, import for author zero. Never a name.', 'wpcredits-program-manager' ),
										),
										'text' => self::text_of( __( 'The note with email addresses and phone numbers hidden, then cleaned and cut at 1,500 characters.', 'wpcredits-program-manager' ) ),
										'cut'  => array(
											'type'        => 'boolean',
											'description' => __( 'True when the masked, cleaned note was longer than 1,500 characters.', 'wpcredits-program-manager' ),
										),
									)
								),
							),
							'application'   => array(
								'description' => __( 'The school\'s permitted sign-up answers, in form order; null when none is recorded.', 'wpcredits-program-manager' ),
								'type'        => array( 'array', 'null' ),
								'items'       => self::object(
									array(
										'question' => self::text_of( __( 'The sign-up form\'s own question label.', 'wpcredits-program-manager' ) ),
										'answer'   => self::text_of( __( 'The answer with email addresses and phone numbers hidden, cleaned and cut at 1,500 characters.', 'wpcredits-program-manager' ) ),
									)
								),
							),
							'notes_more'    => array(
								'type'        => 'boolean',
								'description' => __( 'True when the school has more than ten partnership notes.', 'wpcredits-program-manager' ),
							),
							'contact'       => array_merge(
								self::object(
									array(
										'name'  => array(
											'type'        => array( 'string', 'null' ),
											'description' => __( 'The contact person, cleaned and cut at 120 characters; null when the source has no name.', 'wpcredits-program-manager' ),
										),
										'email' => array(
											'type'        => array( 'string', 'null' ),
											'description' => __( 'The contact\'s email address, not hidden; null when the source has none, or when what it has is not an email address.', 'wpcredits-program-manager' ),
										),
										'from'  => array(
											'type'        => 'string',
											'enum'        => array( 'talks', 'sign-up' ),
											'description' => __( 'Where the contact comes from: talks for the school\'s Partnership card, sign-up for its sign-up form.', 'wpcredits-program-manager' ),
										),
									),
									null,
									__( 'Whom to write to at the school: the contact person and their email address of its Partnership card, or else of its sign-up form, never one from each and never hidden. Null when neither gives a name or an email address. The contact\'s role and the signer are never given.', 'wpcredits-program-manager' )
								),
								array( 'type' => array( 'object', 'null' ) )
							),
							'dashboard_url' => self::address_of( __( 'The address of the institution\'s page on the Institution Dashboard, as an Administrator opens it: the page the Administrator Dashboard links its name to. It is the site\'s own address, never text from a record. Null when the site has no published Institution Dashboard page.', 'wpcredits-program-manager' ) ),
						)
					),
				),
				'more'                 => array(
					'type'        => 'boolean',
					'description' => __( 'True when more institutions matched than are listed.', 'wpcredits-program-manager' ),
				),
				'read_at'              => self::when( __( 'When the roster, where the students per group come from, was last read, ISO 8601 in UTC; null when it never was.', 'wpcredits-program-manager' ) ),
				'institutions_read_at' => self::when( __( 'When the institutions, where the names, stages, places and agreements come from, were last read, ISO 8601 in UTC; null when they never were.', 'wpcredits-program-manager' ) ),
			)
		);
	}

	/**
	 * The schema of `assigned()`, sharing the definitions of the summary's institution and Talks fields.
	 *
	 * @return array
	 */
	private static function assigned_schema() {
		$summary = self::institutions_schema()['properties']['matches']['items']['properties'];
		$row     = array();

		foreach ( array( 'record_id', 'name', 'test', 'stage', 'country', 'city' ) as $key ) {
			$row[ $key ] = $summary[ $key ];
		}

		foreach ( $summary['talks']['properties'] as $key => $schema ) {
			if ( ! in_array( $key, array( 'assigned', 'administrator' ), true ) ) {
				$row[ $key ] = $schema;
			}
		}

		// The other answers leave a test school out of their counts. This one is a person's list of work, and holds it.
		$row['test']['description'] = __( 'True for a test institution, whose name starts with the word TEST: the figures of the program leave it out, while this list and its counts hold it.', 'wpcredits-program-manager' );

		$row['newest_note_on'] = self::date_of_day( __( 'The UTC day of the newest partnership note, as Y-m-d; null when there is none.', 'wpcredits-program-manager' ) );
		$row['dashboard_url']  = $summary['dashboard_url'];

		return self::object(
			array(
				'institutions'         => array(
					'type'        => 'array',
					'maxItems'    => 25,
					'description' => __( 'The Administrator\'s institutions on this page, with the soonest follow-up first.', 'wpcredits-program-manager' ),
					'items'       => self::object( $row ),
				),
				'total'                => self::integer( __( 'How many institutions are assigned to the Administrator across all pages.', 'wpcredits-program-manager' ) ),
				'page'                 => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'description' => __( 'The page returned, from one.', 'wpcredits-program-manager' ),
				),
				'pages'                => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'description' => __( 'How many pages of assigned institutions there are; at least one.', 'wpcredits-program-manager' ),
				),
				'leads_assigned'       => self::integer( __( 'How many open leads are assigned to the Administrator. They are counted, never listed.', 'wpcredits-program-manager' ) ),
				'institutions_read_at' => self::when( __( 'When the institutions were last read, ISO 8601 in UTC; null when they never were.', 'wpcredits-program-manager' ) ),
				'administrator'        => self::name_or_none( __( 'Whose institutions these are. When a name was asked for, null means that it fits nobody with an institution or an open lead, or more than one person: choose a full name from `administrators` and ask again. Two people with the same name cannot be told apart here. When no name was asked for, null means only that your own account has no name.', 'wpcredits-program-manager' ) ),
				'administrators'       => array(
					'type'        => 'array',
					'description' => __( 'Everybody an institution or an open lead is assigned to, in the order of their names.', 'wpcredits-program-manager' ),
					'items'       => self::object(
						array(
							'name'           => self::name_or_none( __( 'The person\'s name as on a Partnership card, which says so when they are no Administrator now; null for an account that is gone or has no name.', 'wpcredits-program-manager' ) ),
							'institutions'   => self::integer( __( 'How many institutions are assigned to them.', 'wpcredits-program-manager' ) ),
							'leads_assigned' => self::integer( __( 'How many open leads are assigned to them.', 'wpcredits-program-manager' ) ),
						)
					),
				),
			)
		);
	}

	/**
	 * The schema of `students()`.
	 *
	 * @return array
	 */
	private static function students_schema() {
		$track = self::object(
			array(
				'record_id'          => self::text_of( __( 'The track\'s Students record ID. An Administrator puts the name to it on the site: for a student with an account, search it under Students on the Administrator Dashboard, with All shown; for any student, with an account or not, search it in the roster of the track\'s institution on the Institution Dashboard, in the cohort the track started in. A track with no institution is on no roster.', 'wpcredits-program-manager' ) ),
				'status'             => self::text_of( __( 'The track or the state the row is in, as the Students table spells it.', 'wpcredits-program-manager' ) ),
				'institution'        => self::school_schema( __( 'The institution whose roster lists the track; null when the row names none.', 'wpcredits-program-manager' ) ),
				'cohort'             => self::described( array( 'type' => array( 'string', 'null' ) ), __( 'The semester the track started in, YYYY-H1 or YYYY-H2; null when it has no start date.', 'wpcredits-program-manager' ) ),
				'start'              => self::described( array( 'type' => array( 'string', 'null' ) ), __( 'The day the track started, as Y-m-d; null when the row has none.', 'wpcredits-program-manager' ) ),
				'end'                => self::described( array( 'type' => array( 'string', 'null' ) ), __( 'The day the track ended or ends, as Y-m-d; null when the row has none.', 'wpcredits-program-manager' ) ),
				'has_mentor'         => self::described( array( 'type' => 'boolean' ), __( 'Whether the Students row names a mentor.', 'wpcredits-program-manager' ) ),
				'mentor_record_id'   => self::described( array( 'type' => array( 'string', 'null' ) ), __( 'The Mentors record ID of the student\'s mentor, on the one track that mentor belongs to: the track whose Students Reports row the student\'s account follows, or, when that cannot be told, the person\'s one track whose row names a mentor. Null on every other track, and when there is no account or it holds no mentor.', 'wpcredits-program-manager' ) ),
				'team'               => self::text_of( __( 'The contribution team; empty when none is recorded.', 'wpcredits-program-manager' ) ),
				'hours'              => self::described( array( 'type' => array( 'number', 'null' ) ), __( 'The hours recorded for the track, a fraction for some; null when none are.', 'wpcredits-program-manager' ) ),
				'reports'            => self::integer( __( 'How many Students Reports rows the track has.', 'wpcredits-program-manager' ) ),
				'waiting_course'     => self::described( array( 'type' => array( 'string', 'null' ) ), __( 'For a track waiting to graduate, the course the student took, as the site\'s screens name it; null otherwise, and when the site no longer runs that course.', 'wpcredits-program-manager' ) ),
			) + self::wishes_schema() + array(
				'field_of_study'     => self::described( array( 'type' => array( 'string', 'null' ) ), __( 'The student\'s department or area of study, as they gave it when they registered; null when none is on record.', 'wpcredits-program-manager' ) ),
			)
		);

		return self::object(
			array(
				'people'  => array(
					'type'        => 'array',
					'description' => __( 'The people found, at most ten: those found by their email address, username, profile address or record ID first, then those whose name holds the words, each with the most recent start first. Empty when none was found. No one is named: an Administrator puts the name to a track\'s record ID on the site, under Students on the Administrator Dashboard for a student with an account and in the Institution Dashboard roster of the track\'s institution for any student.', 'wpcredits-program-manager' ),
					'items'       => self::object(
						array(
							'has_account'     => self::described( array( 'type' => 'boolean' ), __( 'Whether the person has an account on this site.', 'wpcredits-program-manager' ) ),
							'tracks'          => array(
								'type'        => 'array',
								'description' => __( 'Every track the person holds, one per Students row, the earliest start first. A row marked Duplicated or SPAM is never one.', 'wpcredits-program-manager' ),
								'items'       => $track,
							),
							'report_card_url' => self::address_of( __( 'The address of the student\'s Student Report Card, as an Administrator opens it. It is the site\'s own address, never text from a record. Null when the person has no account, when their tracks name more than one account, when the site has no published Student Report Card page, and when that page would not show the account.', 'wpcredits-program-manager' ) ),
						)
					),
				),
				'more'    => self::described( array( 'type' => 'boolean' ), __( 'True when more people matched than are listed.', 'wpcredits-program-manager' ) ),
				'read_at' => self::when( __( 'When the roster was last read, ISO 8601 in UTC; null when it never was.', 'wpcredits-program-manager' ) ),
			)
		);
	}

	/**
	 * The schema of `wishes()`: the keys a track and a waiting student share.
	 *
	 * @return array Key => schema.
	 */
	private static function wishes_schema() {
		return array(
			'preferred_language' => self::described( array( 'type' => array( 'string', 'null' ) ), __( 'The language the student prefers, as they gave it when they registered; a few records name two. Null when none is on record, or this site does not keep the records of people itself.', 'wpcredits-program-manager' ) ),
			'course_asked'       => self::described( array( 'type' => array( 'string', 'null' ) ), __( 'The course the student asked for when they registered, or Not sure yet. It is a wish: the school or an Administrator decides. Null when none is on record, as for many who registered before the form asked everybody, or this site does not keep the records of people itself.', 'wpcredits-program-manager' ) ),
			'school_courses'     => array(
				'type'        => 'array',
				'description' => __( 'The courses ticked for the student\'s school today that the site runs. A school can have students on other courses too, so never take one from here as the course a student is waiting for. Empty when none is ticked, or the track has no institution.', 'wpcredits-program-manager' ),
				'items'       => array( 'type' => 'string' ),
			),
			'hours_expected'     => self::described( array( 'type' => array( 'number', 'null' ) ), __( 'The hours the student expects to spend in the program, as they gave them when they registered; null when none are on record.', 'wpcredits-program-manager' ) ),
			'languages'          => array(
				'type'        => 'array',
				'description' => __( 'The languages the student speaks, as they ticked them when they registered; empty when none are on record.', 'wpcredits-program-manager' ),
				'items'       => array( 'type' => 'string' ),
			),
		);
	}

	/**
	 * The schema of `school()`: an institution, or null.
	 *
	 * @param string $description Which institution it is, and what null means.
	 * @return array
	 */
	private static function school_schema( $description ) {
		$school = self::object(
			array(
				'record_id' => self::text_of( __( 'The institution\'s record ID.', 'wpcredits-program-manager' ) ),
				'name'      => self::text_of( __( 'The institution\'s name; empty when the institutions index does not hold it.', 'wpcredits-program-manager' ) ),
			)
		);

		$school['type']        = array( 'object', 'null' );
		$school['description'] = $description;

		return $school;
	}

	/**
	 * The keys of a list read page by page.
	 *
	 * @param string $total What the total counts.
	 * @return array Key => schema.
	 */
	private static function pages_schema( $total ) {
		return array(
			'total' => self::integer( $total ),
			'page'  => self::integer( __( 'The page this is, from one.', 'wpcredits-program-manager' ) ),
			'pages' => self::integer( __( 'How many pages there are, one when the list is empty.', 'wpcredits-program-manager' ) ),
		);
	}

	/**
	 * The key that says whether the site keeps the people's records itself.
	 *
	 * @return array
	 */
	private static function here_schema() {
		return self::described( array( 'type' => 'boolean' ), __( 'Whether this site keeps the program\'s records of people itself. When it is false the list is empty because the records are kept elsewhere, not because there is nobody.', 'wpcredits-program-manager' ) );
	}

	/**
	 * The schema of `waiting_students()`.
	 *
	 * @return array
	 */
	private static function waiting_students_schema() {
		$student = self::object(
			array(
				'record_id'         => self::text_of( __( 'The student\'s record ID. An Administrator puts the name to it by opening page_url.', 'wpcredits-program-manager' ) ),
				'page_url'          => self::address_of( __( 'The address of the student\'s page on the Administrator Dashboard, where the decision is made. It is the site\'s own address, never text from a record. Null while that page is not published.', 'wpcredits-program-manager' ) ),
				'registered_on'     => self::date_of_day( __( 'The day the student registered, or the day an Administrator or their school added them, in UTC. Null when the site knows only the day the record was copied from the old system: they registered on that day or before it, so they may have waited longer than those listed above them.', 'wpcredits-program-manager' ) ),
				'address_confirmed' => self::described( array( 'type' => 'boolean' ), __( 'Whether the student has confirmed their email address, or never had to. False when they have not followed the link in the email yet, or registered before the site sent one.', 'wpcredits-program-manager' ) ),
				'institution'       => self::school_schema( __( 'The institution the student registered with; null when the record names none.', 'wpcredits-program-manager' ) ),
				'track'             => self::name_or_none( __( 'The track on the student\'s record. While they wait it may be only the one they asked for, as course_asked says, that nobody chose for them; an Administrator decides. Null while the record names none.', 'wpcredits-program-manager' ) ),
				'start'             => self::date_of_day( __( 'The day the student is to start, as Y-m-d; null when none is on record.', 'wpcredits-program-manager' ) ),
			) + self::wishes_schema()
		);

		return self::object(
			array(
				'students' => array(
					'type'        => 'array',
					'description' => __( 'The students on this page, at most 25, those on record the longest first. No one is named.', 'wpcredits-program-manager' ),
					'items'       => $student,
				),
			) + self::pages_schema( __( 'How many students wait for a decision, as the Administrator Dashboard counts them: a test institution\'s are left out.', 'wpcredits-program-manager' ) ) + array(
				'on_site' => self::here_schema(),
			)
		);
	}

	/**
	 * The keys that say which institution a list of students is of (`school_asked()`).
	 *
	 * @param string $institution What `institution` says.
	 * @return array
	 */
	private static function school_asked_schema( $institution ) {
		$one = self::school_schema( '' );

		$one['type'] = 'object';
		unset( $one['description'] );

		return array(
			'institution' => self::school_schema( $institution ),
			'schools'     => array(
				'type'        => 'array',
				'description' => __( 'The institutions the words meant, at most five, by name. When there are two or more, no students are listed: ask again with one record ID.', 'wpcredits-program-manager' ),
				'items'       => $one,
			),
			'more'        => self::described( array( 'type' => 'boolean' ), __( 'Whether the words meant more institutions than are given.', 'wpcredits-program-manager' ) ),
		);
	}

	/**
	 * The schema of `institution_students()`.
	 *
	 * @return array
	 */
	private static function institution_students_schema() {
		$student = self::object(
			array(
				'record_id'        => self::text_of( __( 'The student\'s record ID. An Administrator puts the name to it by opening page_url.', 'wpcredits-program-manager' ) ),
				'page_url'         => self::address_of( __( 'The address of the student\'s page on the Administrator Dashboard. It is the site\'s own address, never text from a record. Null while that page is not published.', 'wpcredits-program-manager' ) ),
				'group'            => self::described(
					array(
						'type' => 'string',
						'enum' => self::GROUPS,
					),
					__( 'The group the Institution Dashboard keeps the student in: registered (asked to join, and waits for an Administrator\'s decision), current, waiting (enrolled, with no report and no mentor yet), finished or not_started.', 'wpcredits-program-manager' )
				),
				'status'           => self::text_of( __( 'The track or the state the student is in, as the record spells it; empty when none is.', 'wpcredits-program-manager' ) ),
				'cohort'           => self::name_or_none( __( 'The semester the student starts in, YYYY-H1 or YYYY-H2; null when there is no start date.', 'wpcredits-program-manager' ) ),
				'start'            => self::date_of_day( __( 'The day the student starts or started, as Y-m-d; null when none is on record.', 'wpcredits-program-manager' ) ),
				'end'              => self::date_of_day( __( 'The day the student ends or ended, as Y-m-d; null when none is on record.', 'wpcredits-program-manager' ) ),
				'hours'            => self::described( array( 'type' => array( 'number', 'null' ) ), __( 'The hours recorded, a fraction for some; null when none are.', 'wpcredits-program-manager' ) ),
				'team'             => self::text_of( __( 'The contribution team; empty when none is recorded.', 'wpcredits-program-manager' ) ),
				'mentor_record_id' => self::name_or_none( __( 'The record ID of the student\'s mentor, as mentor-students takes it; null when they have none.', 'wpcredits-program-manager' ) ),
			)
		);

		$counts = array();

		foreach ( self::GROUPS as $group ) {
			$counts[ $group ] = array( 'type' => 'integer' );
		}

		return self::object(
			self::school_asked_schema( __( 'The institution whose students are listed; null when the words meant none, or more than one.', 'wpcredits-program-manager' ) ) + array(
				'cohort'   => self::name_or_none( __( 'The semester asked for; null for every semester.', 'wpcredits-program-manager' ) ),
				'group'    => self::name_or_none( __( 'The group asked for; null for every group.', 'wpcredits-program-manager' ) ),
				'counts'   => self::described( self::object( $counts ), __( 'How many students the institution has in each group, in the semester asked for, whichever group is listed. They are the numbers institution-summary gives.', 'wpcredits-program-manager' ) ),
				'students' => array(
					'type'        => 'array',
					'description' => __( 'The students on this page, at most 25: those who wait for a decision first, then the current ones, those waiting for a mentor, finished and not started, in each group the latest start first. No one is named.', 'wpcredits-program-manager' ),
					'items'       => $student,
				),
			) + self::pages_schema( __( 'How many students are in the group asked for, or in every group.', 'wpcredits-program-manager' ) ) + array(
				'on_site'  => self::here_schema(),
				'read_at'  => self::described( array( 'type' => array( 'string', 'null' ) ), __( 'When the students\' groups were last written; null for never.', 'wpcredits-program-manager' ) ),
			)
		);
	}

	/**
	 * The schema of `quiet_students()`.
	 *
	 * @return array
	 */
	private static function quiet_students_schema() {
		$student = self::object(
			array(
				'record_id'        => self::name_or_none( __( 'The student\'s record ID. An Administrator puts the name to it by opening page_url. Null for a row of the list without one.', 'wpcredits-program-manager' ) ),
				'page_url'         => self::address_of( __( 'The address of the student\'s page on the Administrator Dashboard. It is the site\'s own address, never text from a record. Null while that page is not published.', 'wpcredits-program-manager' ) ),
				'institution'      => self::school_schema( __( 'The student\'s institution; null when the record names none.', 'wpcredits-program-manager' ) ),
				'days_quiet'       => self::integer( __( 'How many days the student had been quiet when the list was made.', 'wpcredits-program-manager' ) ),
				'quiet_since'      => self::date_of_day( __( 'The day the count runs from, in UTC: the day the student was last seen, or, when last_seen is null, the day their track started or their account was made.', 'wpcredits-program-manager' ) ),
				'last_seen'        => self::described(
					array(
						'type' => array( 'string', 'null' ),
						'enum' => array_merge( self::SEEN, array( null ) ),
					),
					__( 'What the student was last seen doing: sign_in, visit (the site), report (saved their report), edited (their report), talked (somebody of the program noted that they talked) or call (a mentor call or group session). Null when nothing was seen since the track started.', 'wpcredits-program-manager' )
				),
				'mentor_record_id' => self::name_or_none( __( 'The record ID of the student\'s mentor, as mentor-students takes it; null when they have none.', 'wpcredits-program-manager' ) ),
				'reminded_on'      => self::date_of_day( __( 'The day the site reminded the student by email since they went quiet, in UTC; null when it has not.', 'wpcredits-program-manager' ) ),
			)
		);

		return self::object(
			array(
				'switched_on' => self::described( array( 'type' => 'boolean' ), __( 'Whether the site looks for students gone quiet. When it is false there is no list: the students may be quiet all the same.', 'wpcredits-program-manager' ) ),
				'days'        => self::integer( __( 'After how many days without being seen a student counts as quiet, as the setting says.', 'wpcredits-program-manager' ) ),
				'made_at'     => self::described( array( 'type' => array( 'string', 'null' ) ), __( 'When the list was made. It is made once a night, so somebody seen since is still on it. Null when no list has been made.', 'wpcredits-program-manager' ) ),
			) + self::school_asked_schema( __( 'The institution whose students are listed; null when none was asked for, or the words meant none or more than one.', 'wpcredits-program-manager' ) ) + array(
				'students'    => array(
					'type'        => 'array',
					'description' => __( 'The students on this page, at most 25, the longest quiet first. No one is named.', 'wpcredits-program-manager' ),
					'items'       => $student,
				),
			) + self::pages_schema( __( 'How many students the list holds, for what was asked, as the Students gone quiet page counts them: a test institution\'s are left out.', 'wpcredits-program-manager' ) ) + array(
				'on_site'     => self::here_schema(),
			)
		);
	}

	/**
	 * The schema of `mentors()`.
	 *
	 * @return array
	 */
	private static function mentors_schema() {
		$names = static function ( $description ) {
			return array(
				'type'        => 'array',
				'description' => $description,
				'items'       => array( 'type' => 'string' ),
			);
		};

		$mentor = self::object(
			array(
				'record_id'        => self::text_of( __( 'The mentor\'s Mentors record ID, as mentor-students takes it. An Administrator puts the name to it by opening report_card_url, or by searching it under Mentors on the Administrator Dashboard.', 'wpcredits-program-manager' ) ),
				'country'          => self::name_or_none( __( 'The country the mentor lives in; a few records name two. Null when none is on record, or the site cannot name it.', 'wpcredits-program-manager' ) ),
				'languages'        => $names( __( 'The languages the mentor speaks.', 'wpcredits-program-manager' ) ),
				'areas'            => $names( __( 'The contribution areas the mentor knows.', 'wpcredits-program-manager' ) ),
				'hours_per_week'   => self::described( array( 'type' => array( 'number', 'null' ) ), __( 'The hours a week the mentor offers; null when none are on record.', 'wpcredits-program-manager' ) ),
				'current_students' => self::integer( __( 'How many current students the mentor has, as the Mentors page counts them.', 'wpcredits-program-manager' ) ),
				'report_card_url'  => self::address_of( __( 'The address of the mentor\'s Mentor Report Card, as an Administrator opens it. It is the site\'s own address, never text from a record. Null when the mentor has no account, or when that page is not published or does not show the account.', 'wpcredits-program-manager' ) ),
			)
		);

		return self::object(
			array(
				'mentors' => array(
					'type'        => 'array',
					'description' => __( 'The active mentors on this page, at most 25: the fewest current students first, then the most hours a week. No one is named.', 'wpcredits-program-manager' ),
					'items'       => $mentor,
				),
			) + self::pages_schema( __( 'How many active mentors answer everything asked.', 'wpcredits-program-manager' ) ) + array(
				'matched' => self::object(
					array(
						'languages' => $names( __( 'The languages on record that the language asked for means; empty when none was asked for, or none on record is it.', 'wpcredits-program-manager' ) ),
						'areas'     => $names( __( 'The contribution areas on record that the area asked for means; empty when none was asked for, or none on record is it.', 'wpcredits-program-manager' ) ),
						'countries' => $names( __( 'The countries on record that the country asked for means; empty when none was asked for, or none on record is it.', 'wpcredits-program-manager' ) ),
					),
					null,
					__( 'What the words asked mean on the record. Check it before relying on the list: part of a name can mean more than one.', 'wpcredits-program-manager' )
				),
				'on_site' => self::here_schema(),
			)
		);
	}

	/**
	 * The schema of `mentor()`.
	 *
	 * @return array
	 */
	private static function mentor_schema() {
		$mentor = self::object(
			array(
				'record_id'       => self::described( array( 'type' => array( 'string', 'null' ) ), __( 'The mentor\'s Mentors record ID. Search it under Mentors on the Administrator Dashboard, with All shown, to find the mentor. Null for an account that holds none, a mentor made by hand.', 'wpcredits-program-manager' ) ),
				'active'          => self::described( array( 'type' => 'boolean' ), __( 'Whether the mentor is active, as the Mentor engagement card counts it: false for a mentor who stopped mentoring.', 'wpcredits-program-manager' ) ),
				'view'            => self::described(
					array(
						'type' => 'string',
						'enum' => array( 'all', 'active', 'students', 'never', 'quiet', 'idle', 'no-hours', 'staff' ),
					),
					__( 'What the site files the mentor under, one of `all`, `active`, `students`, `never`, `quiet`, `idle`, `no-hours` or `staff`: `staff` for an Administrator who mentors, else the first follow-up that holds the mentor (`never` with no sign-in on record, `quiet` for 30 days, `idle` with no program action, `no-hours` with students and no hours open for calls), else `students` for a mentor with students now, `active`, and `all` for a mentor who stopped mentoring.', 'wpcredits-program-manager' )
				),
				'last_sign_in'    => self::date_of_day( __( 'The day of the mentor\'s last sign-in, as Y-m-d in UTC; null when no sign-in has been recorded for them since the site began keeping the record.', 'wpcredits-program-manager' ) ),
				'last_visit'      => self::date_of_day( __( 'The day of the mentor\'s last visit to the site, as Y-m-d in UTC; null when they never visited.', 'wpcredits-program-manager' ) ),
				'report_card_url' => self::address_of( __( 'The address of the mentor\'s Mentor Report Card, as an Administrator opens it. It is the site\'s own address, never text from a record. Null when the site has no published Mentor Report Card page, and when that page would not show the account.', 'wpcredits-program-manager' ) ),
			)
		);

		$mentor['type']        = array( 'object', 'null' );
		$mentor['description'] = __( 'The mentor; null when no mentor was found. An account that is not a mentor\'s is no mentor.', 'wpcredits-program-manager' );

		$student = self::object(
			array(
				'record_id'       => self::described( array( 'type' => array( 'string', 'null' ) ), __( 'The student\'s Students record ID, the one wpcpm/find-student gives for the track, so that the two answers can be matched: the track that holds the Students Reports row the Mentor Report Card lists the student by, or, when several do, the one of them whose row names a mentor if only one does. Null when the roster cannot tell: no track holds that row, or the roster has not been read. A student with two such rows on the list is listed once for each. An Administrator puts the name to it on the site: for a student with an account, search it under Students on the Administrator Dashboard, with All shown; for any student, ask wpcpm/find-student for it, which gives the track\'s institution, and search it in that institution\'s roster on the Institution Dashboard.', 'wpcredits-program-manager' ) ),
				'status'          => self::text_of( __( 'The track or the state the student is in, as the base spells it.', 'wpcredits-program-manager' ) ),
				'hours'           => self::described( array( 'type' => array( 'number', 'null' ) ), __( 'The hours recorded for the student, a fraction for some; null when none are.', 'wpcredits-program-manager' ) ),
				'start'           => self::date_of_day( __( 'The day the student started, as Y-m-d; null when the list has none.', 'wpcredits-program-manager' ) ),
				'report_card_url' => self::address_of( __( 'The address of the student\'s Student Report Card, as an Administrator opens it: the card of the account that the track in record_id names. It is the site\'s own address, never text from a record. Null when record_id is null, when the track names no account, when the site has no published Student Report Card page, and when that page would not show the account.', 'wpcredits-program-manager' ) ),
			)
		);

		return self::object(
			array(
				'found'    => self::described( array( 'type' => 'boolean' ), __( 'Whether a mentor was found. False, with nothing else filled, for a mentor nobody has and for an account that is not a mentor\'s.', 'wpcredits-program-manager' ) ),
				'mentor'   => $mentor,
				'students' => array(
					'type'        => 'array',
					'description' => __( 'The mentor\'s students as the Mentor Report Card lists them, one for each Students Reports row on the list, the current ones before the past ones, at most 25. Empty when the mentor has none. No one is named: each record ID says where on the site to put the name to it.', 'wpcredits-program-manager' ),
					'items'       => $student,
				),
				'more'     => self::described( array( 'type' => 'boolean' ), __( 'True when the mentor has more students than are listed.', 'wpcredits-program-manager' ) ),
				'read_at'  => self::when( __( 'When the mentors sync last wrote this mentor\'s list of students, ISO 8601 in UTC; null when it never did, and when no mentor was found. The Students record IDs are the roster\'s, as it stands: wpcpm/find-student says when it was read.', 'wpcredits-program-manager' ) ),
			)
		);
	}

	/**
	 * The schema of `applications()`.
	 *
	 * @return array
	 */
	private static function applications_schema() {
		$item = self::object(
			array(
				'reference'      => self::text_of( __( 'The application\'s reference, such as MAPP-2026-0007, the one the applicant was shown on the thank-you page. Find the application by it under Mentor applications on the Administrator Dashboard, with All shown; no one is named here.', 'wpcredits-program-manager' ) ),
				'received'       => self::date_of_day( __( 'The day the application was received, as Y-m-d in UTC; null when the site holds no time for it.', 'wpcredits-program-manager' ) ),
				'state'          => self::described(
					array(
						'type' => 'string',
						'enum' => array( 'new', 'held', 'info', 'second', 'selected', 'lapsed' ),
					),
					__( 'The application\'s state: `new`, `held` (the form\'s checks held it for a person to read first), `info` (more information was asked for), `second` (a second opinion is wanted), `selected` (waiting for the course) or `lapsed` (closed).', 'wpcredits-program-manager' )
				),
				'days_in_state'  => self::described(
					array(
						'type'    => array( 'integer', 'null' ),
						'minimum' => 0,
					),
					__( 'Whole days since the application entered its state, counted from the history\'s row for the move into the state: for a new one, since it arrived or was put back in the queue; for one asked for more information or a second opinion, since that was asked; for a selected one, since it was selected; for a closed one, since it closed or was withdrawn. Null when the site holds no time for it.', 'wpcredits-program-manager' )
				),
				'country'        => self::described( array( 'type' => array( 'string', 'null' ) ), __( 'The country the applicant chose from the form\'s list; null when none was chosen, when what the application holds is not on the form\'s list, and while the site\'s list of countries has not been synced.', 'wpcredits-program-manager' ) ),
				'languages'      => array(
					'type'        => 'array',
					'maxItems'    => self::PICKED_MAX,
					'description' => __( 'The languages the applicant could mentor in, chosen from the form\'s list; empty when none was.', 'wpcredits-program-manager' ),
					'items'       => array( 'type' => 'string' ),
				),
				'hours_per_week' => self::described( array( 'type' => array( 'number', 'null' ) ), __( 'The hours a week the applicant has to mentor, a fraction for some; null when none were given.', 'wpcredits-program-manager' ) ),
				'areas'          => array(
					'type'        => 'array',
					'maxItems'    => self::PICKED_MAX,
					'description' => __( 'The contribution areas the applicant has expertise in, chosen from the form\'s list; empty when none were chosen, and while the site\'s list of contribution teams has not been synced.', 'wpcredits-program-manager' ),
					'items'       => array( 'type' => 'string' ),
				),
				'teacher'        => self::described( array( 'type' => array( 'boolean', 'null' ) ), __( 'The answer to the question whether the applicant is a teacher from a WordPress Credits participating institution: true for Yes, false for No; null when it was not answered.', 'wpcredits-program-manager' ) ),
				'confirmed'      => self::described( array( 'type' => 'boolean' ), __( 'Whether the applicant has confirmed the email address by following the link in the acknowledgement.', 'wpcredits-program-manager' ) ),
				'flags'          => array(
					'type'        => 'array',
					'description' => __( 'What the queue marks the application with: `duplicate` for a possible duplicate (another application in the queue or waiting for the course has the same address or WordPress.org username), and `held` for a held one. Empty when it has neither.', 'wpcredits-program-manager' ),
					'items'       => array(
						'type' => 'string',
						'enum' => array( 'duplicate', 'held' ),
					),
				),
			)
		);

		return self::object(
			array(
				'applications' => array(
					'type'        => 'array',
					'maxItems'    => WPCPM_Abilities::LIST_MAX,
					'description' => __( 'The applications in the state asked for, the newest received first, at most the limit asked for. Empty when there are none. No one is named: look the references up on the site.', 'wpcredits-program-manager' ),
					'items'       => $item,
				),
				'totals'       => self::object(
					array(
						'open'     => self::integer( __( 'How many applications are open (new, held, asked for more information or waiting for a second opinion), the number the Administrator Dashboard prints.', 'wpcredits-program-manager' ) ),
						'selected' => self::integer( __( 'How many applications are selected and waiting for the course.', 'wpcredits-program-manager' ) ),
						'lapsed'   => self::integer( __( 'How many applications have closed.', 'wpcredits-program-manager' ) ),
					),
					null,
					__( 'How many applications are in each state asked about, whichever one is listed.', 'wpcredits-program-manager' )
				),
				'more'         => self::described( array( 'type' => 'boolean' ), __( 'True when more applications are in the state than are listed.', 'wpcredits-program-manager' ) ),
			)
		);
	}

	/**
	 * The schema of `guides()`.
	 *
	 * @return array
	 */
	private static function guides_schema() {
		$item = self::object(
			array(
				'title'   => self::text_of( __( 'The title of the page the passage is on.', 'wpcredits-program-manager' ) ),
				'section' => self::text_of( __( 'The path of headings above the passage, the page\'s own title not among them; empty for a passage before the first heading.', 'wpcredits-program-manager' ) ),
				'url'     => self::text_of( __( 'The address of the passage, with the section\'s anchor when it has one.', 'wpcredits-program-manager' ) ),
				'text'    => self::text_of( __( 'The passage as one paragraph, cut at 600 characters.', 'wpcredits-program-manager' ) ),
				'source'  => self::described(
					array(
						'type' => 'string',
						'enum' => array( 'guide', 'faq', 'handbook' ),
					),
					__( 'Where the passage comes from: `guide` for one of the site\'s guides, `faq` for its FAQ, `handbook` for the WordPress Credits handbook.', 'wpcredits-program-manager' )
				),
			)
		);

		return self::object(
			array(
				'passages'   => array(
					'type'        => 'array',
					'maxItems'    => self::PASSAGES_MAX,
					'description' => __( 'The passages that best match the words, best first, at most five. Empty when none match or the index is empty.', 'wpcredits-program-manager' ),
					'items'       => $item,
				),
				'indexed_at' => self::text_of( __( 'When the index was last built, as ISO 8601 in UTC; empty when it holds nothing yet.', 'wpcredits-program-manager' ) ),
			)
		);
	}

	/**
	 * The input schema of `student_message()`: what the student's question, the line they add and the guide
	 * addresses may be.
	 *
	 * @return array
	 */
	private static function student_message_input() {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'question' => array(
					'type'        => 'string',
					'minLength'   => 3,
					'maxLength'   => 400,
					'description' => __( 'The question to send the student\'s mentor, 3 to 400 characters.', 'wpcredits-program-manager' ),
				),
				'note'     => array(
					'type'        => 'string',
					'maxLength'   => 600,
					'description' => __( 'A line the student adds for their mentor, at most 600 characters. Leave it out for none.', 'wpcredits-program-manager' ),
				),
				'links'    => array(
					'type'        => 'array',
					'maxItems'    => 5,
					'items'       => array( 'type' => 'string' ),
					'description' => __( 'The addresses of the guides the answer showed, at most five. Only addresses of this site and of the WordPress Credits handbook are kept; any other is dropped.', 'wpcredits-program-manager' ),
				),
			),
			'required'             => array( 'question' ),
			'additionalProperties' => false,
		);
	}

	/**
	 * The input schema of `mentor_note()`.
	 *
	 * @return array
	 */
	private static function mentor_note_input() {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'text' => array(
					'type'        => 'string',
					'minLength'   => 3,
					'maxLength'   => 2000,
					'description' => __( 'The note for the student\'s mentor, 3 to 2,000 characters.', 'wpcredits-program-manager' ),
				),
			),
			'required'             => array( 'text' ),
			'additionalProperties' => false,
		);
	}

	/**
	 * The schema of `student_message()`.
	 *
	 * @return array
	 */
	private static function student_message_schema() {
		return self::object(
			array(
				'question_id'       => self::integer( __( 'The question\'s ID on this site; the earlier question\'s when the state is duplicate, 0 when it is limit.', 'wpcredits-program-manager' ) ),
				'student_record_id' => self::text_of( __( 'The student\'s Students record ID.', 'wpcredits-program-manager' ) ),
				'mentor_record_id'  => self::text_of( __( 'The mentor\'s Mentors record ID; empty when the mentor has none.', 'wpcredits-program-manager' ) ),
				'state'             => self::described(
					array(
						'type' => 'string',
						'enum' => array( 'sent', 'limit', 'duplicate' ),
					),
					__( 'sent: the question was kept and the mentor emailed. limit: the student already sent three questions today and nothing was sent. duplicate: the same question was sent in the last day and nothing was sent.', 'wpcredits-program-manager' )
				),
				'sent_at'           => self::when( __( 'When the question was sent, or when the earlier one was, as ISO 8601 in UTC; null when nothing was sent.', 'wpcredits-program-manager' ) ),
			)
		);
	}

	/**
	 * The schema of `mentor_note()`.
	 *
	 * @return array
	 */
	private static function mentor_note_schema() {
		return self::object(
			array(
				'note_id'           => self::integer( __( 'The note\'s ID on this site; the earlier note\'s when the state is duplicate, 0 when it is limit.', 'wpcredits-program-manager' ) ),
				'student_record_id' => self::text_of( __( 'The student\'s Students record ID.', 'wpcredits-program-manager' ) ),
				'state'             => self::described(
					array(
						'type' => 'string',
						'enum' => array( 'written', 'limit', 'duplicate' ),
					),
					__( 'written: the note was kept for the mentor. limit: the student already wrote ten notes today and nothing was written. duplicate: the same note was written in the last day and nothing was written.', 'wpcredits-program-manager' )
				),
				'written_at'        => self::when( __( 'When the note was written, or when the earlier one was, as ISO 8601 in UTC; null when nothing was written.', 'wpcredits-program-manager' ) ),
			)
		);
	}

	/**
	 * A day: `Y-m-d`, or null when there is none.
	 *
	 * @param string $description What the day is, and that null means none.
	 * @return array
	 */
	private static function date_of_day( $description ) {
		return self::described(
			array(
				'type'    => array( 'string', 'null' ),
				'pattern' => '^\d{4}-\d{2}-\d{2}$',
			),
			$description
		);
	}

	/**
	 * An object with fixed keys: closed, every key named, and, unless told otherwise, every key required.
	 *
	 * @param array      $properties  Key => schema.
	 * @param array|null $required    The keys always there; null for all of them.
	 * @param string     $description What the object is.
	 * @return array
	 */
	private static function object( array $properties, $required = null, $description = '' ) {
		$schema = array(
			'type'                 => 'object',
			'properties'           => $properties,
			'required'             => null === $required ? array_keys( $properties ) : $required,
			'additionalProperties' => false,
		);

		if ( '' !== $description ) {
			$schema['description'] = $description;
		}

		return $schema;
	}

	/**
	 * A map whose keys are data: it names no keys and says what each value is.
	 *
	 * @param array  $values      The schema of every value.
	 * @param string $description What the map is.
	 * @return array
	 */
	private static function keyed( array $values, $description ) {
		return array(
			'type'                 => 'object',
			'description'          => $description,
			'additionalProperties' => $values,
		);
	}

	/**
	 * A whole number.
	 *
	 * @param string $description What it counts; '' for none.
	 * @return array
	 */
	private static function integer( $description = '' ) {
		return self::described( array( 'type' => 'integer' ), $description );
	}

	/**
	 * A string.
	 *
	 * @param string $description What it is.
	 * @return array
	 */
	private static function text_of( $description ) {
		return self::described( array( 'type' => 'string' ), $description );
	}

	/**
	 * A name, or null when there is none.
	 *
	 * @param string $description Whose name it is, and what null means.
	 * @return array
	 */
	private static function name_or_none( $description ) {
		return self::described( array( 'type' => array( 'string', 'null' ) ), $description );
	}

	/**
	 * A schema with its description, when it has one.
	 *
	 * @param array  $schema      The schema.
	 * @param string $description What it is; '' for none.
	 * @return array
	 */
	private static function described( array $schema, $description ) {
		if ( '' !== $description ) {
			$schema['description'] = $description;
		}

		return $schema;
	}

	/**
	 * An address on this site: an absolute address, or null when there is no page to open.
	 *
	 * @param string $description Which page it opens, that it is the site's own address, and when it is null.
	 * @return array
	 */
	private static function address_of( $description ) {
		return self::described(
			array(
				'type'   => array( 'string', 'null' ),
				'format' => 'uri',
			),
			$description
		);
	}

	/**
	 * A time: ISO 8601 in UTC, or null when the source has never been read.
	 *
	 * @param string $description What was read, and that null means never.
	 * @return array
	 */
	private static function when( $description ) {
		return self::described(
			array(
				'type'   => array( 'string', 'null' ),
				'format' => 'date-time',
			),
			$description
		);
	}
}
