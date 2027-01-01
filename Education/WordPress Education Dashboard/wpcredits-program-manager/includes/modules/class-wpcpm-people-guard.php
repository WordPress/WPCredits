<?php
/**
 * Students and mentors off Airtable - the guard of the switch: whether the students' and mentors' record may move to
 * the site, condition by condition, with the sentence each refusal says (design 8.3).
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Twelve conditions, asked in the design's order, the first that refuses answered.
 *
 * - **`facts()` reads, `judge()` decides.** `facts()` reads the site and writes nothing: one entry for each condition,
 *   holding what that condition reads. `judge()` and `all()` read their argument and nothing else (no option, no
 *   query, no reader of the site), so a suite writes the facts by hand and every sentence can be pinned, as
 *   `WPCPM_People_Fill::plan()` is pure on arrays. `WPCPM_People::may_turn_on()` is `judge( facts() )`.
 * - **Each refusal** is `wpcpm_guard_<condition>`, its sentence beginning "The students' and mentors' record was not
 *   moved:", and says what to do next: it is read when the command stops, at the most tense moment of the move.
 * - **What is owed is asked third**, right after the freeze: what the site owed Airtable is fixed the moment the
 *   freeze holds, and its way out lifts the freeze, which throws away the fills the later conditions ask for.
 * - **A condition refuses what it cannot read**: a time it cannot read as one, a page not published, an answer that
 *   lacks a key, a confirmation that is not `true` itself.
 * - **The fills.** `blocking`, `history` and `tracks` compare with the newer of the two fills `changed` found
 *   (complete, of both groups, not skipped, started once the freeze began), read from `changed`'s entry. In a dry
 *   run that finds none (before the freeze), they take the two newest complete fills of both groups whatever their
 *   time, so the dry run does not tell of a stale report or a late track that is not there.
 * - **Classes of the other stream** are asked only when loaded: the certificate codes, the privacy tools, and the
 *   history import's `last_run()`. Until each is there, its condition refuses with its own sentence, so the switch
 *   can never run past a check that was not made.
 * - **A dry run** has no comparing fill: `all()` judges `changed` on its fills alone and marks its answer
 *   `compared` false. On a rehearsal copy, where no file is fetched by design, `history` does not ask for the
 *   screenshots, and `all()` marks its answer `rehearsal` true when files were listed and not stored.
 */
final class WPCPM_People_Guard {

	/** The conditions, in the order they are asked. */
	const CONDITIONS = array( 'institutions', 'frozen', 'owed', 'sync', 'changed', 'blocking', 'history', 'confirmed', 'tracks', 'emails', 'codes', 'privacy' );

	/** The groups a fill must have read whole to count (`WPCPM_People_Fill::GROUPS`). */
	private const BOTH = array( 'students', 'mentors' );

	/** The Enrollments emails with fixed ids that must be saved in Emails, in the order they are asked. */
	private const EMAILS = array( 'enrollment-not-moving-forward', 'enrollment-dropped-out', 'enrollment-withdrawn', 'enrollment-certificate', 'enrollment-registered' );

	/** The id of a track's welcome, before the track's key. */
	private const WELCOME = 'enrollment-welcome-';

	/** The privacy tools' class, asked for only when loaded. */
	private const PRIVACY = 'WPCPM_People_Privacy';

	/** The time the privacy tools first ran on this site, written once by them. */
	private const TOOLS_SINCE = 'wpcpm_people_tools_since';

	/**
	 * What each condition reads, read from the site now. Writes nothing.
	 *
	 * @param array $options `yes` (true itself): the operator confirmed the Airtable steps of the day; `compared` (array): the
	 *                       answer of the switch's comparing fill (`complete`, `changed`, `new`, `gone`), left out by a
	 *                       dry run.
	 * @return array Condition => what it reads, one entry for each of `CONDITIONS`.
	 */
	public static function facts( array $options = array() ): array {
		$freeze = class_exists( 'WPCPM_People_Freeze' ) ? WPCPM_People_Freeze::state() : array();
		$since  = isset( $freeze['since'] ) ? (int) $freeze['since'] : 0;

		$changed = array(
			'since' => $since,
			'runs'  => WPCPM_People_Fill::runs(),
		);

		if ( array_key_exists( 'compared', $options ) ) {
			$changed['compared'] = is_array( $options['compared'] ) ? $options['compared'] : array();
		}

		return array(
			// The site keeps the institutions' record, so this condition never refuses.
			'institutions' => array( 'on' => true ),
			'frozen'       => array( 'holds' => class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds() ),
			'owed'         => self::owed(),
			'sync'         => array(
				'students' => (bool) WPCPM_Students_Sync::is_running(),
				'mentors'  => (bool) WPCPM_Mentors_Sync::is_running(),
			),
			'changed'      => $changed,
			'blocking'     => self::blocking_facts(),
			'history'      => self::history_facts(),
			'confirmed'    => array( 'yes' => array_key_exists( 'yes', $options ) ? $options['yes'] : false ),
			'tracks'       => self::track_facts(),
			'emails'       => self::email_facts(),
			'codes'        => self::code_facts(),
			'privacy'      => self::privacy_facts(),
		);
	}

	/**
	 * The first condition that refuses. Pure: reads the facts alone.
	 *
	 * @param array $facts What `facts()` answered, or facts written by hand.
	 * @return true|WP_Error
	 */
	public static function judge( array $facts ) {
		foreach ( self::CONDITIONS as $condition ) {
			$answer = self::check( $condition, $facts, false, false );

			if ( true !== $answer ) {
				return $answer;
			}
		}

		return true;
	}

	/**
	 * Every condition's answer, for a dry run. Pure: reads the facts alone.
	 *
	 * With no comparing fill in the facts, `changed` is judged on its fills alone: its refusal carries the data
	 * `array( 'compared' => false )`, and the answer gains the key `compared` with false after the twelve, so a
	 * line can say the comparing fill runs only in the real run. When `changed` finds no fill (before the freeze),
	 * `blocking`, `history` and `tracks` are judged on the two newest complete fills of both groups. On a rehearsal
	 * copy a met `history` did not ask for the screenshots: when files were listed and not stored, the answer gains
	 * the key `rehearsal` with true.
	 *
	 * @param array $facts What `facts()` answered, or facts written by hand.
	 * @return array Condition => true or a WP_Error, in the order of `CONDITIONS`; then `compared` => false when the
	 *               facts hold no comparing fill, and `rehearsal` => true when `history` was met on a rehearsal copy
	 *               with screenshots not stored.
	 *               A caller loops over `CONDITIONS`, never over the answer's keys.
	 */
	public static function all( array $facts ): array {
		$half = ! isset( $facts['changed'] ) || ! is_array( $facts['changed'] ) || ! array_key_exists( 'compared', $facts['changed'] );
		$out  = array();

		foreach ( self::CONDITIONS as $condition ) {
			$out[ $condition ] = self::check( $condition, $facts, $half, true );
		}

		if ( $half ) {
			$out['compared'] = false;
		}

		if ( true === $out['history'] && isset( $facts['history']['rehearsal'] ) && true === $facts['history']['rehearsal'] && self::skipped( $facts['history'] ) > 0 ) {
			$out['rehearsal'] = true;
		}

		return $out;
	}

	/**
	 * What the site owed Airtable when the freeze began: registrations waiting or failed that were queued before it
	 * (all of them when the record is not frozen), mentor rows owed, graduations owed, and school imports being created.
	 * A school import stopped part way (`WPCPM_Institution_Import::STATE_BLOCKED`, written by
	 * `WPCPM_Institution_Create::park()`) is not counted: nothing sets a stopped batch back to staged or creating, and
	 * every slice refuses one, so it owes Airtable nothing more. The purge removes it with the finished ones.
	 *
	 * @return array{registrations: int, mentor_rows: int, graduations: int, batches: int}
	 */
	public static function owed(): array {
		$freeze = class_exists( 'WPCPM_People_Freeze' ) ? WPCPM_People_Freeze::state() : array();
		$since  = isset( $freeze['since'] ) ? (int) $freeze['since'] : 0;

		$registrations = 0;

		foreach ( WPCPM_Student_Registration::in_states( array( WPCPM_Student_Registration::STATE_WAITING, WPCPM_Student_Registration::STATE_FAILED ) ) as $post ) {
			$queued = strtotime( $post->post_date_gmt . ' UTC' );

			// One queued during the freeze is the switch's to make (its second step), not a debt.
			if ( 0 === $since || ( false !== $queued && $queued < $since ) ) {
				++$registrations;
			}
		}

		$mentor_rows = get_users(
			array(
				'meta_key' => WPCPM_Mentor_Provision::USER_ROW_PENDING, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- the few accounts owed a row.
				'fields'   => 'ID',
				'number'   => -1,
			)
		);

		$batches = get_posts(
			array(
				'post_type'   => WPCPM_Institution_Import::POST_TYPE,
				'post_status' => 'private',
				'numberposts' => -1,
				'fields'      => 'ids',
				'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- the batches of a few schools.
					array(
						'key'   => WPCPM_Institution_Import::META_STATE,
						'value' => WPCPM_Institution_Import::STATE_CREATING,
					),
				),
			)
		);

		return array(
			'registrations' => $registrations,
			'mentor_rows'   => is_array( $mentor_rows ) ? count( $mentor_rows ) : 0,
			'graduations'   => count( (array) WPCPM_Student_Graduation::owing() ),
			'batches'       => is_array( $batches ) ? count( $batches ) : 0,
		);
	}

	/**
	 * The Airtable steps of the day (design 8.6), which the command prints before it asks for `--yes`.
	 *
	 * @return string[]
	 */
	public static function airtable_steps(): array {
		return array(
			__( 'The 27 Airtable automations of students and mentors are off, each one undeployed.', 'wpcredits-program-manager' ),
			__( 'Airtable is read-only for everyone but its owner, and the site\'s token holder when the write test asked for it.', 'wpcredits-program-manager' ),
			__( 'The Airtable forms of students and mentors are closed.', 'wpcredits-program-manager' ),
			__( 'The shared Airtable views are switched off.', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * One condition's answer.
	 *
	 * @param string $condition One of `CONDITIONS`.
	 * @param array  $facts     The facts.
	 * @param bool   $half      Whether `changed` is judged on its fills alone (a dry run with no comparing fill).
	 * @param bool   $dry       Whether `all()` asks: with no fill since the freeze, the later conditions take the
	 *                          newest fills whatever their time.
	 * @return true|WP_Error
	 */
	private static function check( $condition, array $facts, $half, $dry ) {
		$fact  = isset( $facts[ $condition ] ) && is_array( $facts[ $condition ] ) ? $facts[ $condition ] : array();
		$fills = self::fills( $facts );

		if ( $dry && empty( $fills ) ) {
			$fills = self::fills( $facts, true );
		}

		switch ( $condition ) {
			case 'institutions':
				return ! empty( $fact['on'] ) ? true : self::refuse( $condition, __( 'The students\' and mentors\' record was not moved: the institutions\' record is still Airtable\'s. Move it first, then run the command again.', 'wpcredits-program-manager' ) );

			case 'frozen':
				return ! empty( $fact['holds'] ) ? true : self::refuse( $condition, __( 'The students\' and mentors\' record was not moved: the record is not frozen. Run wp wpcredits people_freeze on first.', 'wpcredits-program-manager' ) );

			case 'sync':
				return empty( $fact['students'] ) && empty( $fact['mentors'] ) ? true : self::refuse( $condition, __( 'The students\' and mentors\' record was not moved: a students or mentors sync is running. Wait until it finishes, then run the command again.', 'wpcredits-program-manager' ) );

			case 'changed':
				return self::check_changed( $fact, $half );

			case 'blocking':
				return self::check_blocking( $fact, $fills );

			case 'owed':
				return self::check_owed( $fact, ! empty( $facts['frozen']['holds'] ) );

			case 'history':
				return self::check_history( $fact, $fills );

			case 'confirmed':
				return isset( $fact['yes'] ) && true === $fact['yes'] ? true : self::refuse( $condition, __( 'The students\' and mentors\' record was not moved: the Airtable steps of the day are not confirmed. Read the list above, and run the command again with --yes once each is done.', 'wpcredits-program-manager' ) );

			case 'tracks':
				return self::check_tracks( $fact, $fills );

			case 'emails':
				return self::check_emails( $fact );

			case 'codes':
				return self::check_codes( $fact );

			case 'privacy':
				// A time that cannot be read as one (absent, a date string, 0) refuses, as a page not published does.
				return ! empty( $fact['loaded'] ) && ! empty( $fact['registered'] ) && ! empty( $fact['published'] )
					&& isset( $fact['modified'], $fact['since'] ) && is_numeric( $fact['since'] ) && (int) $fact['since'] > 0 && (int) $fact['modified'] > (int) $fact['since']
					? true
					: self::refuse( $condition, __( 'The students\' and mentors\' record was not moved: the Privacy Notice has not been updated since the site began keeping students\' records. Update it, then run the command again.', 'wpcredits-program-manager' ) );
		}

		return true;
	}

	/**
	 * `changed`: two complete fills of both groups since the freeze began, the newer one writing nothing and no fill
	 * of both groups newer than it (one that stopped after writing rows would be passed over), and the switch's
	 * comparing fill complete, its answer holding `changed` and `new`, both empty. A row gone is `blocking`'s: it
	 * stays listed at every fill.
	 *
	 * @param array $fact `since`, `runs`, and `compared` when the switch's first step gave it.
	 * @param bool  $half Whether to judge the fills alone (a dry run), marking the answer.
	 * @return true|WP_Error
	 */
	private static function check_changed( array $fact, $half ) {
		$fills = self::fills( array( 'changed' => $fact ) );
		$met   = 2 === count( $fills ) && 0 === (int) $fills[0]['written'] && self::newest_started( $fact ) === (int) $fills[0]['started'];

		if ( $met && ! $half ) {
			$compared = isset( $fact['compared'] ) && is_array( $fact['compared'] ) ? $fact['compared'] : null;
			$met      = null !== $compared && ! empty( $compared['complete'] ) && array_key_exists( 'changed', $compared ) && array_key_exists( 'new', $compared )
				&& empty( $compared['changed'] ) && empty( $compared['new'] );
		}

		if ( $met ) {
			return true;
		}

		return self::refuse( 'changed', __( 'The students\' and mentors\' record was not moved: a row changed in Airtable after the last fill. Find it in Settings, on Site checks, then run wp wpcredits people_fill twice and this command again.', 'wpcredits-program-manager' ), $half ? array( 'compared' => false ) : null );
	}

	/**
	 * `blocking`: the stored report of differences was built by the newer fill and has nothing that blocks; no
	 * student current on the site is gone from Airtable; and no account with a Student Report Card today has no
	 * enrollment on the site.
	 *
	 * @param array   $fact  `report` (`started`: its fill's start, 0 for none; `blocking`: its blocking rows), `gone`
	 *                       (the state of each gone row's live enrollment, '' for none) and `no_enrollment` (the state
	 *                       of each such row's account's copy, '' for none).
	 * @param array[] $fills The fills `changed` found, newest first.
	 * @return true|WP_Error
	 */
	private static function check_blocking( array $fact, array $fills ) {
		$report   = isset( $fact['report'] ) && is_array( $fact['report'] ) ? $fact['report'] : array();
		$started  = isset( $report['started'] ) ? (int) $report['started'] : 0;
		$blocking = isset( $report['blocking'] ) ? (int) $report['blocking'] : 0;

		if ( empty( $fills ) || $started !== (int) $fills[0]['started'] ) {
			return self::refuse( 'blocking', __( 'The students\' and mentors\' record was not moved: the report of differences was not built by the last fill. Run wp wpcredits people_fill twice and this command again.', 'wpcredits-program-manager' ) );
		}

		if ( $blocking > 0 ) {
			return self::refuse(
				'blocking',
				sprintf(
					/* translators: %d: how many rows of the report of differences block the move. */
					_n( 'The students\' and mentors\' record was not moved: the report of differences has %d row that blocks the move. Read them on the Administrator Dashboard, in Settings, on Site checks, then run the command again.', 'The students\' and mentors\' record was not moved: the report of differences has %d rows that block the move. Read them on the Administrator Dashboard, in Settings, on Site checks, then run the command again.', $blocking, 'wpcredits-program-manager' ),
					$blocking
				)
			);
		}

		$gone = self::count_current( isset( $fact['gone'] ) ? $fact['gone'] : array() );

		if ( $gone > 0 ) {
			return self::refuse(
				'blocking',
				sprintf(
					/* translators: %d: how many students current on the site are gone from Airtable. */
					_n( 'The students\' and mentors\' record was not moved: %d student who is current on the site is gone from Airtable. Find them in Settings, on Site checks, under Good to know, put the row back in Airtable or remove the record with wp wpcredits people_fill --remove=<key> --yes, then run the command again.', 'The students\' and mentors\' record was not moved: %d students who are current on the site are gone from Airtable. Find them in Settings, on Site checks, under Good to know, put each row back in Airtable or remove the record with wp wpcredits people_fill --remove=<key> --yes, then run the command again.', $gone, 'wpcredits-program-manager' ),
					$gone
				)
			);
		}

		$lose = self::count_current( isset( $fact['no_enrollment'] ) ? $fact['no_enrollment'] : array() );

		if ( $lose > 0 ) {
			return self::refuse(
				'blocking',
				sprintf(
					/* translators: %d: how many students would lose their Student Report Card. */
					_n( 'The students\' and mentors\' record was not moved: %d student has a Student Report Card today and no enrollment on the site, so they would lose it. Find them in Settings, on Site checks, then run wp wpcredits people_fill and this command again.', 'The students\' and mentors\' record was not moved: %d students have a Student Report Card today and no enrollment on the site, so they would lose it. Find them in Settings, on Site checks, then run wp wpcredits people_fill and this command again.', $lose, 'wpcredits-program-manager' ),
					$lose
				)
			);
		}

		return true;
	}

	/**
	 * `owed`: nothing owed to Airtable when the freeze began, or now when no freeze is on (the dry run before the
	 * freeze asks every condition, and `owed()` then counts all that is owed).
	 *
	 * @param array $fact   `owed()`'s counts.
	 * @param bool  $frozen Whether the record is frozen.
	 * @return true|WP_Error
	 */
	private static function check_owed( array $fact, $frozen = true ) {
		$counts = array(
			'registrations' => isset( $fact['registrations'] ) ? (int) $fact['registrations'] : 0,
			'mentor_rows'   => isset( $fact['mentor_rows'] ) ? (int) $fact['mentor_rows'] : 0,
			'graduations'   => isset( $fact['graduations'] ) ? (int) $fact['graduations'] : 0,
			'batches'       => isset( $fact['batches'] ) ? (int) $fact['batches'] : 0,
		);
		$parts  = array();

		if ( $counts['registrations'] > 0 ) {
			/* translators: %d: how many registrations. */
			$parts[] = sprintf( _n( '%d registration', '%d registrations', $counts['registrations'], 'wpcredits-program-manager' ), $counts['registrations'] );
		}

		if ( $counts['mentor_rows'] > 0 ) {
			/* translators: %d: how many mentor rows. */
			$parts[] = sprintf( _n( '%d mentor row', '%d mentor rows', $counts['mentor_rows'], 'wpcredits-program-manager' ), $counts['mentor_rows'] );
		}

		if ( $counts['graduations'] > 0 ) {
			/* translators: %d: how many graduations. */
			$parts[] = sprintf( _n( '%d graduation', '%d graduations', $counts['graduations'], 'wpcredits-program-manager' ), $counts['graduations'] );
		}

		if ( $counts['batches'] > 0 ) {
			/* translators: %d: how many school imports. */
			$parts[] = sprintf( _n( '%d school import', '%d school imports', $counts['batches'], 'wpcredits-program-manager' ), $counts['batches'] );
		}

		if ( empty( $parts ) ) {
			return true;
		}

		if ( ! $frozen ) {
			return self::refuse(
				'owed',
				sprintf(
					/* translators: %s: what is owed, as "3 registrations, 1 mentor row, and 1 school import". */
					__( 'The students\' and mentors\' record was not moved: the site owes Airtable %s now. Settle them as wp wpcredits people_owed says, then run the command again.', 'wpcredits-program-manager' ),
					wp_sprintf_l( '%l', $parts )
				)
			);
		}

		return self::refuse(
			'owed',
			sprintf(
				/* translators: %s: what was owed, as "3 registrations, 1 mentor row, and 1 school import". */
				__( 'The students\' and mentors\' record was not moved: the site owed Airtable %s when the freeze began. Run wp wpcredits people_freeze off, settle them as wp wpcredits people_owed says, and start the sitting again.', 'wpcredits-program-manager' ),
				wp_sprintf_l( '%l', $parts )
			)
		);
	}

	/**
	 * How many files the fill listed are not stored.
	 *
	 * @param array $fact The `history` fact: `listed`, `stored`.
	 * @return int
	 */
	private static function skipped( array $fact ): int {
		return max( 0, ( isset( $fact['listed'] ) ? (int) $fact['listed'] : 0 ) - ( isset( $fact['stored'] ) ? (int) $fact['stored'] : 0 ) );
	}

	/**
	 * `history`: the history import finished after the newer fill began, and every file the fill listed is stored,
	 * but on a rehearsal copy, where no file is fetched by design. Its sentence names the cause and a step that
	 * works: while the import's `last_run()` cannot be asked, or with every screenshot stored, the history's; with
	 * screenshots not stored, theirs, whose steps end with the import, so the fill they start leaves no history
	 * behind it.
	 *
	 * @param array   $fact  `last_run` (its finish time, or null when it cannot be asked), `listed`, `stored`,
	 *                       `rehearsal`.
	 * @param array[] $fills The fills `changed` found, newest first.
	 * @return true|WP_Error
	 */
	private static function check_history( array $fact, array $fills ) {
		$rehearsal = isset( $fact['rehearsal'] ) && true === $fact['rehearsal'];
		$missing   = $rehearsal ? 0 : self::skipped( $fact );
		$finished  = isset( $fact['last_run'] ) ? (int) $fact['last_run'] : null;
		$current   = null !== $finished && ! empty( $fills ) && $finished > (int) $fills[0]['started'];

		if ( null !== $finished && $missing > 0 ) {
			return self::refuse(
				'history',
				sprintf(
					/* translators: %d: how many screenshots the fill listed are not stored. */
					_n( 'The students\' and mentors\' record was not moved: %d screenshot is not stored. Run wp wpcredits people_fill for the screenshots, then wp wpcredits people_import --since-last, then run the command again.', 'The students\' and mentors\' record was not moved: %d screenshots are not stored. Run wp wpcredits people_fill for the screenshots, then wp wpcredits people_import --since-last, then run the command again.', $missing, 'wpcredits-program-manager' ),
					$missing
				)
			);
		}

		if ( $current ) {
			return true;
		}

		return self::refuse( 'history', __( 'The students\' and mentors\' record was not moved: the history is not current. Run wp wpcredits people_import --since-last, then run the command again.', 'wpcredits-program-manager' ) );
	}

	/**
	 * `tracks`: no live track was published after the newer fill began, so every track's answers were read.
	 *
	 * @param array   $fact  Each live track: `label`, `published` (its newest publish time, 0 for none).
	 * @param array[] $fills The fills `changed` found, newest first.
	 * @return true|WP_Error
	 */
	private static function check_tracks( array $fact, array $fills ) {
		$started = empty( $fills ) ? 0 : (int) $fills[0]['started'];

		foreach ( $fact as $track ) {
			if ( is_array( $track ) && isset( $track['published'] ) && (int) $track['published'] > $started ) {
				return self::refuse(
					'tracks',
					sprintf(
						/* translators: %s: the track's name. */
						__( 'The students\' and mentors\' record was not moved: the track %s was published after the last fill. Run wp wpcredits people_fill, then run the command again.', 'wpcredits-program-manager' ),
						isset( $track['label'] ) ? (string) $track['label'] : ''
					)
				);
			}
		}

		return true;
	}

	/**
	 * `emails`: every Enrollments email the switch can send has an edit saved, or was saved in Emails with its
	 * shipped words (which stores no edit, so it stays at its shipped text, and the time of the save is recorded); the
	 * first that has neither named. An edit set aside refuses whatever time was recorded: it goes out with the shipped
	 * words, which that save did not keep.
	 *
	 * @param array $fact Each email in the order asked: `id`, `label`, `state`, `saved` (the time it was last saved in
	 *                    Emails, 0 for none).
	 * @return true|WP_Error
	 */
	private static function check_emails( array $fact ) {
		foreach ( $fact as $email ) {
			$state = is_array( $email ) && isset( $email['state'] ) ? (string) $email['state'] : '';
			$saved = is_array( $email ) && isset( $email['saved'] ) && is_numeric( $email['saved'] ) && (int) $email['saved'] > 0;
			$read  = in_array( $state, array( WPCPM_Mail_Templates::STATE_EDITED, WPCPM_Mail_Templates::STATE_CHANGED ), true ) || ( WPCPM_Mail_Templates::STATE_SHIPPED === $state && $saved );

			if ( is_array( $email ) && ! $read ) {
				return self::refuse(
					'emails',
					sprintf(
						/* translators: %s: the email's name, as Emails lists it. */
						__( 'The students\' and mentors\' record was not moved: %s has not been read and saved under Emails on the Administrator Dashboard, so it would go out with its shipped words. Save it there, then run the command again.', 'wpcredits-program-manager' ),
						isset( $email['label'] ) ? (string) $email['label'] : ''
					)
				);
			}
		}

		return true;
	}

	/**
	 * `codes`: every track with a certificate rule has its code typed in, and every track whose enrollments hold
	 * an imported code has a rule. While the certificate codes are not loaded, every live track is named. Both sentences
	 * name the command and not the certificate on the track's own page: that page opens only once the record has moved.
	 *
	 * @param array $fact `loaded`, `missing` and `unruled` (the tracks' names), `live` (every live track's name).
	 * @return true|WP_Error
	 */
	private static function check_codes( array $fact ) {
		$names   = static function ( $key ) use ( $fact ) {
			return isset( $fact[ $key ] ) && is_array( $fact[ $key ] ) ? array_values( array_map( 'strval', $fact[ $key ] ) ) : array();
		};
		$missing = empty( $fact['loaded'] ) ? $names( 'live' ) : $names( 'missing' );

		if ( empty( $fact['loaded'] ) || ! empty( $missing ) ) {
			return self::refuse(
				'codes',
				sprintf(
					/* translators: %s: the tracks' names, as "Track A and Track B". */
					__( 'The students\' and mentors\' record was not moved: the certificate code of %s is not typed in. Type it with wp wpcredits certificate_code, then run the command again.', 'wpcredits-program-manager' ),
					wp_sprintf_l( '%l', $missing )
				)
			);
		}

		$unruled = $names( 'unruled' );

		if ( ! empty( $unruled ) ) {
			return self::refuse(
				'codes',
				sprintf(
					/* translators: %s: the tracks' names, as "Track A and Track B". */
					_n( 'The students\' and mentors\' record was not moved: %s has no certificate rule yet. Give it with wp wpcredits track_certificate, then run the command again.', 'The students\' and mentors\' record was not moved: %s have no certificate rule yet. Give it with wp wpcredits track_certificate, then run the command again.', count( $unruled ), 'wpcredits-program-manager' ),
					wp_sprintf_l( '%l', $unruled )
				)
			);
		}

		return true;
	}

	/**
	 * The two newest fills `changed` counts: complete, of both groups, not skipped, started at or after the freeze
	 * began; none while the record is not frozen. With `$any`, the freeze's time is not read (a dry run before it).
	 * Pure.
	 *
	 * @param array $facts The facts; `changed`'s entry is read.
	 * @param bool  $any   Whether to take the newest whatever their time.
	 * @return array[] Up to two runs, newest first.
	 */
	private static function fills( array $facts, $any = false ): array {
		$fact  = isset( $facts['changed'] ) && is_array( $facts['changed'] ) ? $facts['changed'] : array();
		$since = $any ? 0 : ( isset( $fact['since'] ) ? (int) $fact['since'] : 0 );
		$out   = array();

		if ( ! $any && $since <= 0 ) {
			return $out;
		}

		foreach ( isset( $fact['runs'] ) && is_array( $fact['runs'] ) ? $fact['runs'] : array() as $run ) {
			$groups = is_array( $run ) && isset( $run['groups'] ) && is_array( $run['groups'] ) ? $run['groups'] : array();

			if ( is_array( $run ) && isset( $run['started'] ) && (int) $run['started'] >= $since && ! empty( $run['complete'] ) && empty( $run['skipped'] )
				&& array() === array_diff( self::BOTH, $groups ) ) {
				$out[] = array(
					'started' => (int) $run['started'],
					'written' => isset( $run['written'] ) ? (int) $run['written'] : 0,
				);
			}
		}

		usort(
			$out,
			static function ( $a, $b ) {
				return $b['started'] <=> $a['started'];
			}
		);

		return array_slice( $out, 0, 2 );
	}

	/**
	 * When the newest fill of both groups that was not skipped started, complete or not. Pure.
	 *
	 * @param array $fact `changed`'s entry.
	 * @return int A Unix time; 0 for none.
	 */
	private static function newest_started( array $fact ): int {
		$newest = 0;

		foreach ( isset( $fact['runs'] ) && is_array( $fact['runs'] ) ? $fact['runs'] : array() as $run ) {
			$groups = is_array( $run ) && isset( $run['groups'] ) && is_array( $run['groups'] ) ? $run['groups'] : array();

			if ( is_array( $run ) && isset( $run['started'] ) && empty( $run['skipped'] ) && array() === array_diff( self::BOTH, $groups ) ) {
				$newest = max( $newest, (int) $run['started'] );
			}
		}

		return $newest;
	}

	/**
	 * How many of the states given are current ones (Waiting for a decision, Enrolled, Paused, Pending graduation).
	 *
	 * @param mixed $states The states, '' for none.
	 * @return int
	 */
	private static function count_current( $states ): int {
		$count = 0;

		foreach ( is_array( $states ) ? $states : array() as $state ) {
			if ( in_array( $state, WPCPM_Enrollment_States::current_states(), true ) ) {
				++$count;
			}
		}

		return $count;
	}

	/**
	 * A refusal.
	 *
	 * @param string     $condition The condition.
	 * @param string     $sentence  What it says.
	 * @param array|null $data      Its data, or null for none.
	 * @return WP_Error
	 */
	private static function refuse( $condition, $sentence, $data = null ): WP_Error {
		return null === $data ? new WP_Error( 'wpcpm_guard_' . $condition, $sentence ) : new WP_Error( 'wpcpm_guard_' . $condition, $sentence, $data );
	}

	/**
	 * `blocking`'s facts: the stored report's fill and blocking rows, the state of each gone row's live enrollment,
	 * and the state of the copy of each account the report lists with no enrollment.
	 *
	 * @return array `report`, `gone`, `no_enrollment`.
	 */
	private static function blocking_facts(): array {
		$report = WPCPM_People_Parity::read();
		$fill   = isset( $report['fill'] ) && is_array( $report['fill'] ) ? $report['fill'] : array();
		$gone   = array();
		$lose   = array();
		$tracks = array_map( 'strval', array_keys( WPCPM_Tracks::live() ) );

		foreach ( WPCPM_People_Parity::good_to_know( $report ) as $row ) {
			$case   = isset( $row['case'] ) ? (string) $row['case'] : '';
			$record = isset( $row['records'][0] ) ? trim( (string) $row['records'][0] ) : '';

			if ( 'gone' === $case ) {
				$post_id = '' === $record ? 0 : WPCPM_Enrollments::find_by_key( $record );
				$live    = $post_id > 0 ? WPCPM_Enrollments::get( $post_id ) : null;
				$gone[]  = is_array( $live ) && empty( $live['removed'] ) && isset( $live['state'] ) ? (string) $live['state'] : '';
			} elseif ( 'no_enrollment' === $case ) {
				$user   = '' === $record ? null : WPCPM_Students_Sync::record_copy_user( $record );
				$copy   = $user instanceof WP_User ? WPCPM_Students_Sync::program_copy( $user->ID ) : array();
				$status = isset( $copy['program'] ) && is_scalar( $copy['program'] ) ? (string) $copy['program'] : '';
				$lose[] = $user instanceof WP_User ? WPCPM_Enrollment_States::from_airtable( $status, $tracks ) : '';
			}
		}

		return array(
			'report'        => array(
				'started'  => isset( $fill['started'] ) ? (int) $fill['started'] : 0,
				'blocking' => count( WPCPM_People_Parity::blocking( $report ) ),
			),
			'gone'          => $gone,
			'no_enrollment' => $lose,
		);
	}

	/**
	 * `history`'s facts: when the history import last finished, asked only when its `last_run()` is there; the files
	 * the fill listed and stored; and whether this is a rehearsal copy, where no file is fetched
	 * (`WPCPM_People_Files::may_fetch()` false).
	 *
	 * @return array `last_run` (a time, or null), `listed`, `stored`, `rehearsal`.
	 */
	private static function history_facts(): array {
		$last   = null;
		$listed = 0;
		$stored = 0;

		if ( is_callable( array( 'WPCPM_People_Move', 'last_run' ) ) ) {
			$run  = call_user_func( array( 'WPCPM_People_Move', 'last_run' ) );
			$last = is_array( $run ) && isset( $run['finished'] ) ? (int) $run['finished'] : 0;
		}

		foreach ( WPCPM_People_Files::progress() as $column ) {
			$listed += isset( $column['listed'] ) ? (int) $column['listed'] : 0;
			$stored += isset( $column['stored'] ) ? (int) $column['stored'] : 0;
		}

		return array(
			'last_run'  => $last,
			'listed'    => $listed,
			'stored'    => $stored,
			'rehearsal' => ! WPCPM_People_Files::may_fetch(),
		);
	}

	/**
	 * `tracks`' facts: each live track's name and the time it was last published, from its log.
	 *
	 * @return array[] Each `label`, `published`.
	 */
	private static function track_facts(): array {
		$out    = array();
		$labels = WPCPM_Program::labels();

		foreach ( WPCPM_Tracks::live() as $status => $row ) {
			$post      = isset( $row['post'] ) ? (int) $row['post'] : 0;
			$published = 0;

			foreach ( $post > 0 ? WPCPM_Track_Store::log_entries( $post ) : array() as $entry ) {
				if ( is_array( $entry ) && isset( $entry['did'], $entry['at'] ) && 'publish' === $entry['did'] ) {
					$published = max( $published, (int) $entry['at'] );
				}
			}

			$out[] = array(
				'label'     => self::track_label( $status, $row, $labels ),
				'published' => $published,
			);
		}

		return $out;
	}

	/**
	 * `emails`' facts: the five fixed Enrollments emails, then the welcome of each track that holds a current
	 * enrollment in the list view, and of each track a registration waiting to be made names (the switch's second step
	 * makes those enrollments, waiting for a decision, so their welcome is asked before the switch begins, not first at
	 * its seventh step), each with its catalog name, its state in Emails, and the time it was last saved there.
	 *
	 * @return array[] Each `id`, `label`, `state`, `saved`.
	 */
	private static function email_facts(): array {
		$ids  = self::EMAILS;
		$list = WPCPM_People_Views::list_view();

		foreach ( isset( $list['enrollments'] ) && is_array( $list['enrollments'] ) ? $list['enrollments'] : array() as $row ) {
			$track = is_array( $row ) && isset( $row['track'] ) ? trim( (string) $row['track'] ) : '';

			if ( '' !== $track && isset( $row['state'] ) && in_array( $row['state'], WPCPM_Enrollment_States::current_states(), true ) && ! in_array( self::WELCOME . $track, $ids, true ) ) {
				$ids[] = self::WELCOME . $track;
			}
		}

		foreach ( self::arriving_tracks() as $track ) {
			if ( ! in_array( self::WELCOME . $track, $ids, true ) ) {
				$ids[] = self::WELCOME . $track;
			}
		}

		$out = array();

		foreach ( $ids as $id ) {
			$state = WPCPM_Mail_Templates::state( $id );
			$out[] = array(
				'id'    => $id,
				'label' => (string) WPCPM_Mail_Catalog::label( $id ),
				'state' => is_array( $state ) && isset( $state['state'] ) ? (string) $state['state'] : '',
				'saved' => (int) WPCPM_Mail_Templates::saved_at( $id ),
			);
		}

		return $out;
	}

	/**
	 * The keys of the live tracks named by the registrations the switch's second step will make into enrollments: those
	 * waiting or failed that were queued once the freeze began (`owed()` counts the ones before it). A registration
	 * keeps a live track's status, or "not sure", or none; a status no live track holds any more names no track.
	 *
	 * @return string[] Track keys, each once, in the order met.
	 */
	private static function arriving_tracks(): array {
		$freeze = class_exists( 'WPCPM_People_Freeze' ) ? WPCPM_People_Freeze::state() : array();
		$since  = isset( $freeze['since'] ) ? (int) $freeze['since'] : 0;

		if ( 0 === $since ) {
			return array();
		}

		$live = WPCPM_Tracks::live();
		$keys = array();

		foreach ( WPCPM_Student_Registration::in_states( array( WPCPM_Student_Registration::STATE_WAITING, WPCPM_Student_Registration::STATE_FAILED ) ) as $post ) {
			$queued = strtotime( $post->post_date_gmt . ' UTC' );

			if ( false === $queued || $queued < $since ) {
				continue;
			}

			$fields = WPCPM_Student_Registration::fields_of( $post );
			$status = is_array( $fields ) && isset( $fields['track'] ) && is_string( $fields['track'] ) ? $fields['track'] : '';
			$key    = '' !== $status && isset( $live[ $status ]['key'] ) ? (string) $live[ $status ]['key'] : '';

			if ( '' !== $key && ! in_array( $key, $keys, true ) ) {
				$keys[] = $key;
			}
		}

		return $keys;
	}

	/**
	 * `codes`' facts: whether the certificate codes are loaded, the names of the tracks whose code is missing
	 * and of those with no rule, and the names of every live track.
	 *
	 * @return array `loaded`, `missing`, `unruled`, `live`.
	 */
	private static function code_facts(): array {
		$names  = array();
		$labels = WPCPM_Program::labels();

		foreach ( WPCPM_Tracks::live() as $status => $row ) {
			$names[ isset( $row['key'] ) ? (string) $row['key'] : (string) $status ] = self::track_label( $status, $row, $labels );
		}

		$loaded = class_exists( 'WPCPM_Certificate_Codes' );
		$named  = static function ( $keys ) use ( $names ) {
			$out = array();

			foreach ( is_array( $keys ) ? $keys : array() as $key ) {
				$out[] = isset( $names[ (string) $key ] ) ? $names[ (string) $key ] : (string) $key;
			}

			return $out;
		};

		return array(
			'loaded'  => $loaded,
			'missing' => $loaded ? $named( call_user_func( array( 'WPCPM_Certificate_Codes', 'missing' ) ) ) : array(),
			'unruled' => $loaded ? $named( call_user_func( array( 'WPCPM_Certificate_Codes', 'unruled' ) ) ) : array(),
			'live'    => array_values( $names ),
		);
	}

	/**
	 * `privacy`'s facts: whether the privacy tools are loaded and their exporter registered, whether the Privacy
	 * Notice page is published and when it was last saved, and when the tools first ran, as stored.
	 *
	 * @return array `loaded`, `registered`, `published`, `modified`, `since` (the option as stored, 0 when absent).
	 */
	private static function privacy_facts(): array {
		$loaded     = class_exists( self::PRIVACY );
		$registered = false;

		// The tools' exporter is registered under the class's `ID`, read by name: the class is stream B's.
		if ( $loaded && defined( self::PRIVACY . '::ID' ) ) {
			$exporters  = apply_filters( 'wp_privacy_personal_data_exporters', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's hook, read, not declared.
			$registered = is_array( $exporters ) && array_key_exists( constant( self::PRIVACY . '::ID' ), $exporters );
		}

		$page     = (int) get_option( 'wp_page_for_privacy_policy', 0 );
		$post     = $page > 0 ? get_post( $page ) : null;
		$modified = $post && ! empty( $post->post_modified_gmt ) ? strtotime( $post->post_modified_gmt . ' UTC' ) : 0;

		return array(
			'loaded'     => $loaded,
			'registered' => $registered,
			'published'  => $post && 'publish' === $post->post_status,
			'modified'   => false === $modified ? 0 : (int) $modified,
			'since'      => get_option( self::TOOLS_SINCE, 0 ),
		);
	}

	/**
	 * A live track's name, as the program's names give it.
	 *
	 * @param string $status The track's status.
	 * @param array  $row    Its compiled row.
	 * @param array  $labels `WPCPM_Program::labels()`: status => name.
	 * @return string
	 */
	private static function track_label( $status, array $row, array $labels ): string {
		if ( isset( $labels[ $status ] ) && '' !== (string) $labels[ $status ] ) {
			return (string) $labels[ $status ];
		}

		return isset( $row['label'] ) && '' !== (string) $row['label'] ? (string) $row['label'] : (string) $status;
	}
}
