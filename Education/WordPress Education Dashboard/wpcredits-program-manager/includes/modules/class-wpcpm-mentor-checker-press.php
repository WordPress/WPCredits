<?php
/**
 * What a press on the Mentor Status Checker's page does, and what the page says of it and of the last check.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The press that makes mentors of the people selected on `WPCPM_Mentor_Checker_View`, and the way back to the page.
 *
 * The work is `WPCPM_Mentor_Checker::make()`'s. This class reads who was selected, asks before the press when the browser
 * did not, and says in a sentence what came of it. The page's sentence about the last check is here too.
 */
final class WPCPM_Mentor_Checker_Press {

	/** The press that makes mentors, and its nonce. */
	const ACTION = 'wpcpm_checker_make';

	/** What a press or a check did, for the next page. */
	const SAID = 'wpcpm_checker_said';

	/** Who is still selected after a press that could not do them all. */
	const KEPT = 'wpcpm_checker_kept';

	/**
	 * What each person made a mentor gets, and the team: said before the press (`WPCPM_Mentor_Activation`,
	 * `WPCPM_Mentor_Checker_Slack`). A mentor of Airtable's gets a status there and nothing else.
	 *
	 * @return string
	 */
	public static function effect(): string {
		$words = __( 'Each gets an account on this site if they have none, and an email with their invitation, which cannot be recalled.', 'wpcredits-program-manager' );

		if ( ! WPCPM_Mentor_Checker::site_mode() ) {
			/* translators: %s: a status of a mentor in Airtable, such as "Active". */
			$words .= ' ' . sprintf( __( 'A mentor from Airtable gets the status %s there, and no email.', 'wpcredits-program-manager' ), WPCPM_Mentor_Checker::config()['target_status'] );
		}

		return '' === (string) WPCPM_Settings::get_value( 'checker_slack_webhook', '' ) ? $words : $words . ' ' . __( 'Their names go to Slack.', 'wpcredits-program-manager' );
	}

	/**
	 * The question before the press. It names the two who get no email, which the bar leaves out.
	 *
	 * @return string
	 */
	public static function question(): string {
		return __( 'Make them mentors?', 'wpcredits-program-manager' ) . ' ' . self::effect() . ' ' . __( 'An Administrator gets no email, and neither does somebody whose account you have to confirm first.', 'wpcredits-program-manager' );
	}

	/**
	 * Make mentors of the ones selected. Only those the last check left ready are taken, whatever the form holds, and each
	 * profile is read again before anything is done.
	 */
	public static function handle_make(): void {
		WPCPM_Mentor_Checker::verify_request( self::ACTION );

		$drawn = WPCPM_Request::posted_list( WPCPM_Mentor_Checker_View::FIELD_PEOPLE, WPCPM_Mentor_Checker_View::KEY );
		$asked = array_values( array_unique( array_merge( $drawn, preg_grep( WPCPM_Mentor_Checker_View::KEY, explode( ' ', WPCPM_Request::posted_text( WPCPM_Mentor_Checker_View::FIELD_OTHERS ) ) ) ) ) );

		// Asked before who is ready, which is nobody while a check runs or the record is frozen: the person is told why.
		if ( WPCPM_Mentor_Checker_Runner::running() > 0 ) {
			self::back( 'error', __( 'Nobody was made a mentor: a check is running. Select them again when it is finished.', 'wpcredits-program-manager' ) );
		}

		if ( WPCPM_Mentor_Checker_Runner::frozen() ) {
			self::back( 'error', WPCPM_Mentor_Checker_Runner::frozen_refusal()->get_error_message(), array(), $asked );
		}

		if ( array() === $asked ) {
			self::back( 'error', __( 'Select at least one person first.', 'wpcredits-program-manager' ) );
		}

		$rows   = (array) ( WPCPM_Mentor_Checker::shown_run()['rows'] ?? array() );
		$ready  = WPCPM_Mentor_Checker_View::groups( $rows )[ WPCPM_Mentor_Checker_View::READY ];
		$ids    = array_values( array_intersect( WPCPM_Mentor_Checker_View::open_keys( $ready ), $asked ) );
		$gone   = array_diff( $asked, array_column( $ready, 'record_id' ) );
		$listed = array_values( array_intersect( $gone, array_column( $rows, 'record_id' ) ) );

		if ( array() === $ids && count( $gone ) < count( $asked ) ) {
			self::back( 'error', __( 'Nobody was made a mentor: Make mentors from applications is off.', 'wpcredits-program-manager' ) );
		}

		if ( array() === $ids ) {
			$text = __( 'Nobody you selected is still waiting to be made a mentor, so nothing changed.', 'wpcredits-program-manager' );

			self::back( 'warning', array() === $listed ? $text : $text . ' ' . __( 'The list they are in now is open.', 'wpcredits-program-manager' ), $listed );
		}

		$count = count( $ids );

		WPCPM_Request::ask_first(
			array(
				'question'     => WPCPM_UI::picked( $count, count( array_diff( $ids, $drawn ) ) ) . '. ' . self::question(),
				/* translators: %s: how many people are selected, 2 or more. */
				'button'       => 1 === $count ? __( 'Make 1 person a mentor', 'wpcredits-program-manager' ) : sprintf( __( 'Make %s people mentors', 'wpcredits-program-manager' ), number_format_i18n( $count ) ),
				'nonce_action' => self::ACTION,
				'back'         => WPCPM_List_State::address( WPCPM_Return::url( WPCPM_Mentor_Checker_View::url() ), array( WPCPM_Mentor_Checker_View::ARG_ALL => WPCPM_Mentor_Checker_View::KEPT ) ) . '#' . WPCPM_Mentor_Checker_View::BAR,
				'keep'         => static function () use ( $ids ): void {
					WPCPM_Flash::keep( self::KEPT, array( 'ids' => $ids ) );
				},
			)
		);

		WPCPM_Flash::forget( self::KEPT );

		$done = WPCPM_Mentor_Checker::make( $ids );

		list( $tone, $text, $told ) = self::made_words( $done['rows'], count( $done['left'] ), $done['why'], count( $gone ) );

		self::back( $tone, $text, array_merge( $told, $listed ), $done['left'] );
	}

	/**
	 * What came of the press, in words.
	 *
	 * @param array[] $rows The rows as they are now.
	 * @param int     $left How many were not reached.
	 * @param string  $why  Why, when it was not the time.
	 * @param int     $gone How many of those selected were not waiting any more.
	 * @return array{0: string, 1: string, 2: string[]} The tone, the words, and the keys of those with a note to read.
	 */
	private static function made_words( array $rows, int $left, string $why, int $gone ): array {
		$made   = array();
		$same   = 0;
		$busy   = 0;
		$noted  = array();
		$failed = array();

		foreach ( $rows as $row ) {
			if ( in_array( $row['action'], array( 'activated', 'promoted' ), true ) ) {
				$made[] = $row['record_id'];

				if ( 'activated' === $row['action'] && WPCPM_Mentor_Checker_Runner::made_note() !== $row['action_note'] ) {
					$noted[] = $row['record_id'];
				}
			} elseif ( 'skipped' === $row['action'] ) {
				++$same;
			} elseif ( 'busy' === $row['action'] ) {
				++$busy;
			} else {
				$failed[] = $row['record_id'];
			}
		}

		$words = array();

		if ( array() !== $made ) {
			/* translators: %s: how many people. */
			$words[] = sprintf( _n( '%s person is now a mentor.', '%s people are now mentors.', count( $made ), 'wpcredits-program-manager' ), number_format_i18n( count( $made ) ) );
		} elseif ( array() !== $failed ) {
			$words[] = __( 'Nobody was made a mentor.', 'wpcredits-program-manager' );
		}

		if ( array() !== $noted ) {
			/* translators: %s: how many of the people just made mentors. "Already dealt with" is a list on the page. */
			$words[] = sprintf( _n( 'There is a note about %s of them, under Already dealt with.', 'There is a note about %s of them, under Already dealt with.', count( $noted ), 'wpcredits-program-manager' ), number_format_i18n( count( $noted ) ) );
		}

		if ( $same > 0 ) {
			/* translators: %s: how many people. */
			$words[] = sprintf( _n( '%s person was a mentor already: nothing changed for them.', '%s people were mentors already: nothing changed for them.', $same, 'wpcredits-program-manager' ), number_format_i18n( $same ) );
		}

		if ( $busy > 0 ) {
			/* translators: %s: how many people. */
			$words[] = sprintf( _n( '%s person is being made a mentor by another press at this moment: open the page again in a minute.', '%s people are being made mentors by another press at this moment: open the page again in a minute.', $busy, 'wpcredits-program-manager' ), number_format_i18n( $busy ) );
		}

		if ( $gone > 0 ) {
			/* translators: %s: how many people. */
			$words[] = sprintf( _n( '%s person you selected was not waiting any more: nothing changed for them.', '%s people you selected were not waiting any more: nothing changed for them.', $gone, 'wpcredits-program-manager' ), number_format_i18n( $gone ) );
		}

		if ( array() !== $failed ) {
			/* translators: %s: how many people. */
			$words[] = sprintf( _n( 'For %s person it did not work: the reason is beside the name.', 'For %s people it did not work: the reason is beside each name.', count( $failed ), 'wpcredits-program-manager' ), number_format_i18n( count( $failed ) ) );
		}

		if ( $left > 0 ) {
			/* translators: %s: how many people. */
			$words[] = sprintf( _n( '%s person is still to do, and stays selected.', '%s people are still to do, and stay selected.', $left, 'wpcredits-program-manager' ), number_format_i18n( $left ) ) . ' ' . ( '' !== $why ? $why : __( 'Press the button again.', 'wpcredits-program-manager' ) );
		}

		$tone = array() === $failed && 0 === $left && 0 === $busy ? 'success' : ( array() === $made && 0 === $same && 0 === $busy ? 'error' : 'warning' );

		return array( $tone, implode( ' ', $words ), array_merge( $noted, $failed ) );
	}

	/**
	 * The last check in words: what started it, when, and how many it found in each list.
	 *
	 * @param array $run     The last run.
	 * @param array $groups  Its rows by list.
	 * @param bool  $running Whether a check is at work now.
	 * @return string
	 */
	public static function last_words( array $run, array $groups, bool $running ): string {
		// Between the moment a check starts and the moment it knows whom to read, the site still keeps the one before.
		if ( $running && empty( $run['is_partial'] ) ) {
			return __( 'A check has just started.', 'wpcredits-program-manager' );
		}

		if ( empty( $run['started'] ) ) {
			return __( 'No check has run yet. Press Check the profiles now to see who has completed the course.', 'wpcredits-program-manager' );
		}

		$counts  = array_map( 'count', $groups );
		$checked = array_sum( $counts );

		if ( ! empty( $run['is_partial'] ) ) {
			$total = max( $checked, (int) ( $run['total'] ?? 0 ) );

			if ( $running ) {
				/* translators: 1: which check, as "The daily check of" and its date and time, 2: how many people were checked, 3: how many there are to check. */
				$text = _n( '%1$s is running: %2$s of %3$s person is read.', '%1$s is running: %2$s of %3$s people are read.', $total, 'wpcredits-program-manager' );
			} else {
				/* translators: 1: which check, as "The daily check of" and its date and time, 2: how many people were checked, 3: how many there were to check. */
				$text = _n( '%1$s stopped before its end: %2$s of %3$s person is read. Start a new one.', '%1$s stopped before its end: %2$s of %3$s people are read. Start a new one.', $total, 'wpcredits-program-manager' );
			}

			return sprintf( $text, self::which( $run ), number_format_i18n( $checked ), number_format_i18n( $total ) );
		}

		$ago = human_time_diff( (int) $run['started'], time() );

		if ( 0 === $checked ) {
			/* translators: 1: which check, as "The daily check of" and its date and time, 2: how long ago that was, as "5 mins". */
			return sprintf( __( '%1$s, %2$s ago: there was nobody to check.', 'wpcredits-program-manager' ), self::which( $run ), $ago );
		}

		$found = array(
			/* translators: %s: how many people. */
			sprintf( _n( '%s person checked', '%s people checked', $checked, 'wpcredits-program-manager' ), number_format_i18n( $checked ) ),
			/* translators: %s: how many people of a list, 0 or more: they are ready to be made mentors. */
			sprintf( __( '%s ready', 'wpcredits-program-manager' ), number_format_i18n( $counts[ WPCPM_Mentor_Checker_View::READY ] ) ),
			/* translators: %s: how many people of a list, 0 or more. */
			sprintf( __( '%s not ready', 'wpcredits-program-manager' ), number_format_i18n( $counts[ WPCPM_Mentor_Checker_View::NOT ] ) ),
			/* translators: %s: how many people of a list, 0 or more: their profiles could not be read. */
			sprintf( __( '%s could not be read', 'wpcredits-program-manager' ), number_format_i18n( $counts[ WPCPM_Mentor_Checker_View::UNREAD ] ) ),
		);

		if ( $counts[ WPCPM_Mentor_Checker_View::DONE ] > 0 ) {
			/* translators: %s: how many people of a list, 1 or more. */
			$found[] = sprintf( __( '%s already dealt with', 'wpcredits-program-manager' ), number_format_i18n( $counts[ WPCPM_Mentor_Checker_View::DONE ] ) );
		}

		/* translators: 1: which check, as "The daily check of" and its date and time, 2: how long ago that was, as "5 mins", 3: what it found, as "5 people checked, 2 ready, 3 not ready". */
		return sprintf( __( '%1$s, %2$s ago: %3$s.', 'wpcredits-program-manager' ), self::which( $run ), $ago, implode( ', ', $found ) );
	}

	/**
	 * A check by what started it and when, to begin a sentence with. One kept from before the site noted it, and one run
	 * from the command line, says only when.
	 *
	 * @param array $run A run.
	 * @return string
	 */
	private static function which( array $run ): string {
		$when = WPCPM_Dates::moment( $run['started'] );
		$by   = (string) ( $run['by'] ?? '' );

		if ( WPCPM_Mentor_Checker_Runner::BY_DAILY === $by ) {
			/* translators: %s: a date and time. */
			return sprintf( __( 'The daily check of %s', 'wpcredits-program-manager' ), $when );
		}

		if ( WPCPM_Mentor_Checker_Runner::BY_PERSON === $by ) {
			$who = get_userdata( (int) ( $run['user'] ?? 0 ) );

			/* translators: 1: a person's name, 2: a date and time. */
			return sprintf( __( 'A check started by %1$s on %2$s', 'wpcredits-program-manager' ), $who instanceof WP_User ? $who->display_name : __( 'an Administrator', 'wpcredits-program-manager' ), $when );
		}

		/* translators: %s: a date and time. */
		return sprintf( __( 'The last check of %s', 'wpcredits-program-manager' ), $when );
	}

	/**
	 * Say what a check found, on the page that opens when it is finished.
	 */
	public static function said_finished(): void {
		$rows  = (array) ( WPCPM_Mentor_Checker::shown_run()['rows'] ?? array() );
		$ready = count( WPCPM_Mentor_Checker_View::groups( $rows )[ WPCPM_Mentor_Checker_View::READY ] );

		if ( array() === $rows ) {
			$text = __( 'The check is finished: nobody is approved and waiting for the course.', 'wpcredits-program-manager' );
		} elseif ( 0 === $ready ) {
			$text = __( 'The check is finished: nobody is ready.', 'wpcredits-program-manager' );
		} else {
			/* translators: %s: how many people. */
			$text = sprintf( _n( 'The check is finished: %s person is ready.', 'The check is finished: %s people are ready.', $ready, 'wpcredits-program-manager' ), number_format_i18n( $ready ) );
		}

		self::say( 'success', $text );
	}

	/**
	 * Keep a sentence for the next page.
	 *
	 * @param string   $tone 'success', 'warning' or 'error'.
	 * @param string   $text What happened.
	 * @param string[] $rows The keys of those with something to read beside their name.
	 */
	public static function say( string $tone, string $text, array $rows = array() ): void {
		WPCPM_Flash::set(
			self::SAID,
			array(
				'tone' => $tone,
				'text' => $text,
				'rows' => array_values( $rows ),
			)
		);
	}

	/**
	 * Go back to the page a press was made on, with what came of it.
	 *
	 * @param string   $tone 'success', 'warning' or 'error'.
	 * @param string   $text What happened.
	 * @param string[] $rows The keys of those with something to read beside their name.
	 * @param string[] $ids  Who is still selected.
	 */
	public static function back( string $tone, string $text, array $rows = array(), array $ids = array() ): void {
		self::say( $tone, $text, $rows );

		$url = WPCPM_Return::url( WPCPM_Mentor_Checker_View::url() );

		if ( array() !== $ids ) {
			WPCPM_Flash::keep( self::KEPT, array( 'ids' => array_values( $ids ) ) );

			$url = WPCPM_List_State::address( $url, array( WPCPM_Mentor_Checker_View::ARG_ALL => WPCPM_Mentor_Checker_View::KEPT ) );
		}

		wp_safe_redirect( $url );
		exit;
	}
}
