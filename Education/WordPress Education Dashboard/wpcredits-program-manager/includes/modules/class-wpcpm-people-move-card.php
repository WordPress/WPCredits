<?php
/**
 * The Watch view's card "Students and mentors move": the report of differences, read by Administrators before the
 * site keeps the record of students and mentors (design of 20 November 2026, sections 6.2, 6.3 and 9.4).
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Draws the report `WPCPM_People_Parity` keeps, and nothing it does not hold.
 *
 * **The card** is folded like the other Watch cards, on the shared parts only: its phrase counts the rows that block
 * the move and the rows that are good to know; its body holds the blocking rows as a table (Case, Who, Airtable rows,
 * What to do), or the sentence that nothing blocks; the rows that do not block in the same table inside a closed inner
 * fold "Good to know"; the counts as a key and value table; and the last fill's facts, so a fill that failed inside a
 * sync shows here and never on the Sync tab. Each table prints the first `ROWS` rows, in the report's order, and under
 * a table that holds more, one sentence of how many more `wp wpcredits people_parity` lists; the head's counts stay the
 * report's whole counts (section 11, item 168).
 *
 * **A row's "What to do"** is the sentence the fill wrote for that very row when it wrote one, which is the more exact
 * (one case can have several sentences), else the card's words for the case. A case the card does not know is
 * "Something else", with the row's sentence: no case code is ever printed.
 *
 * **Nothing links.** The view is the Administrators' alone, so an address is printed, escaped, never as a link; a
 * record ID is plain text, and an entry that names an Airtable address is left out, so the card never prints one.
 *
 * It adds nothing to the Watch menu's badge in release 1.
 */
final class WPCPM_People_Move_Card {

	/** The card's key: its anchor is `wpcpm-people-move`. */
	const CARD = 'people-move';

	/** The most rows each table of the card prints; the command lists them all. */
	private const ROWS = 50;

	/** The id of the counts' heading, which names their table with the card's title. */
	const COUNTS_ID = 'wpcpm-people-move-counts';

	/**
	 * The tables each group of a fill reads, as `WPCPM_People_Fill::GROUPS` has them (bin/test-people-move-card.php pins
	 * the two alike): a fill of the mentors group alone read Mentors only.
	 */
	private const GROUP_TABLES = array(
		'students' => array( 'students', 'reports', 'feedback' ),
		'mentors'  => array( 'mentors' ),
	);

	/**
	 * The share of each column of the two tables, one family (design 2.7), as the Sponsor reports card's family gives
	 * its own: the case, who, the Airtable rows, what to do. At a main area of 800px a 17-character record ID with its
	 * comma and an ordinary address fit their columns whole, so no comma falls alone on a line, and what to do has the
	 * most room.
	 */
	private const WIDTHS = array(
		'case'    => '17%',
		'who'     => '25%',
		'records' => '27%',
		'todo'    => '31%',
	);

	/**
	 * The card, from the report (`WPCPM_People_Parity::read()`); an empty report, before any fill, draws the card with
	 * the sentence that says how a fill runs. Once the report was deleted 30 days after the switch
	 * (`WPCPM_People_Parity_Retention`), the site's own lists are still drawn and counted (the welcomes that may be
	 * owed, the emails not recorded as sent and the certificate codes that differ): with none waiting the head says the
	 * report was deleted and the body holds the sitting's lines alone; with some, the head counts them as before and
	 * the body says first that the report was deleted.
	 *
	 * @param array $report The report of differences, or array().
	 */
	public static function render( array $report ): void {
		$report   = self::with_codes( $report );
		$filled   = self::filled( $report );
		$deleted  = ! $filled && self::comparison_deleted();
		$problems = $filled || $deleted ? self::problems( $report ) : array( array(), array() );
		$site     = ( $filled || $deleted ) && class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() && class_exists( 'WPCPM_Enrollment_Emails' );
		$doubtful = $site ? WPCPM_Enrollment_Emails::doubtful() : array();
		$unsent   = $site ? WPCPM_Enrollment_Emails::unsent() : array();
		$frozen   = class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds();

		WPCPM_Dashboard_Card::open(
			array_merge(
				WPCPM_Administrators_Cards::SHELL,
				array(
					'key'   => self::CARD,
					'title' => __( 'Students and mentors move', 'wpcredits-program-manager' ),
					// The rows that block, zero before any fill: the number beside a title is the first its phrase says, or
					// zero beside a phrase that says none, as on every card of the page.
					'count' => count( $problems[0] ),
					'open'  => false,
					'state' => self::phrase_for( $filled, count( $problems[0] ), count( $problems[1] ) + count( $doubtful ) + count( $unsent ) ),
					// Folded, the row still says the record is frozen: amber, a state that waits and is no fault, as the
					// Watch menu's count and the state Waiting for a decision are.
					'tag'   => $frozen ? array(
						'words' => __( 'Frozen', 'wpcredits-program-manager' ),
						'tone'  => 'amber',
					) : null,
				)
			)
		);

		// While the record is frozen for the move, and once the switch has stamped a step, the body says so first.
		foreach ( self::sitting_lines() as $line ) {
			echo WPCPM_UI::intro( $line ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
		}

		if ( ! $filled ) {
			// The head already says no fill has run: the body says how one runs. Once the report was deleted after the
			// switch no fill is owed: with nothing waiting the head says it was deleted; with rows of the site's own
			// lists waiting, the head counts them, so the body says it first, before them.
			if ( ! $deleted ) {
				echo WPCPM_UI::intro( self::on_site() ? __( 'No report of the move is kept, so there is nothing to show here.', 'wpcredits-program-manager' ) : __( 'Tick Fill the site\'s record from Airtable at each sync on Settings > Advanced and the site fills its record at each sync. To run a fill now, use wp wpcredits people_fill.', 'wpcredits-program-manager' ), 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
			} else {
				$waiting = self::good_part( $problems[1], $doubtful, $unsent );

				if ( '' !== $waiting ) {
					echo WPCPM_UI::intro( self::deleted_words() ) . $waiting; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro() and in the parts.
				}
			}

			WPCPM_Dashboard_Card::close();

			return;
		}

		$fill  = (array) $report['fill'];
		$when  = self::utc( (int) $fill['finished'] );
		$title = WPCPM_Dashboard_Card::title_id( WPCPM_Administrators_Cards::SHELL['prefix'] . self::CARD );
		$out   = '';

		if ( empty( $problems[0] ) ) {
			/* translators: %s: when the last fill finished, as "Friday 27 November, 14:03 UTC". */
			$out .= WPCPM_UI::intro( sprintf( __( 'Nothing blocks the move. The last fill finished %s.', 'wpcredits-program-manager' ), $when ) );
		} else {
			$out .= self::table( $problems[0], array( 'labelledby' => $title ) );
		}

		$out .= self::good_part( $problems[1], $doubtful, $unsent );
		$out .= self::counts( $report, $title );

		foreach ( self::fill_lines( $fill, $when, ! empty( $problems[0] ) ) as $line ) {
			$out .= WPCPM_UI::intro( $line );
		}

		echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts; each value through esc_html() in table() and counts().
		WPCPM_Dashboard_Card::close();
	}

	/**
	 * The report with one more row for each imported certificate code that differs from its track's typed code, once the
	 * site keeps the record: a row that does not block, whose note says the enrollment's own code stays the one shown on
	 * the Student Report Card. It only reads, so nothing is written while the Watch view is drawn; no code, and nothing
	 * made of one, is in a row. With the setting off, with no way to ask, or before a fill has finished (unless the
	 * report was deleted after the switch), the report is given back as it came and nothing is read.
	 *
	 * @param array $report The report of differences, or array().
	 * @return array The report, with the rows added to its `problems`.
	 */
	private static function with_codes( array $report ): array {
		if ( ( ! self::filled( $report ) && ! self::comparison_deleted() ) || ! class_exists( 'WPCPM_People' ) || ! WPCPM_People::on_site() || ! is_callable( array( 'WPCPM_Certificate_Codes', 'compare_imported' ) ) ) {
			return $report;
		}

		$rows = WPCPM_Certificate_Codes::compare_imported();

		if ( empty( $rows ) ) {
			return $report;
		}

		$list     = class_exists( 'WPCPM_People_Views' ) ? (array) WPCPM_People_Views::list_view() : array();
		$people   = isset( $list['enrollments'] ) && is_array( $list['enrollments'] ) ? $list['enrollments'] : array();
		$problems = isset( $report['problems'] ) && is_array( $report['problems'] ) ? $report['problems'] : array();
		$names    = array();

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['key'], $row['track'] ) || ! is_scalar( $row['key'] ) || ! is_scalar( $row['track'] ) ) {
				continue;
			}

			$key   = (string) $row['key'];
			$track = (string) $row['track'];

			if ( ! isset( $names[ $track ] ) ) {
				$names[ $track ] = self::track_name( $track );
			}

			$problems[] = array(
				'case'    => 'code_differs',
				'blocks'  => false,
				'who'     => isset( $people[ $key ]['email'] ) && is_scalar( $people[ $key ]['email'] ) ? (string) $people[ $key ]['email'] : '',
				'records' => array( $key ),
				/* translators: %s: the name of the track whose certificate code is kept. */
				'note'    => sprintf( __( 'Its own code differs from the one kept for %s, and stays the one shown on the Student Report Card.', 'wpcredits-program-manager' ), $names[ $track ] ),
			);
		}

		$report['problems'] = $problems;

		return $report;
	}

	/**
	 * A track's name for a note: the program's name for the live row whose key it is, else that row's label, else the
	 * key itself.
	 *
	 * @param string $track The track's key.
	 * @return string
	 */
	private static function track_name( string $track ): string {
		$labels = class_exists( 'WPCPM_Program' ) ? (array) WPCPM_Program::labels() : array();
		$live   = class_exists( 'WPCPM_Tracks' ) ? (array) WPCPM_Tracks::live() : array();

		foreach ( $live as $status => $row ) {
			if ( ! is_array( $row ) || ! isset( $row['key'] ) || (string) $row['key'] !== $track ) {
				continue;
			}

			if ( isset( $labels[ $status ] ) && is_scalar( $labels[ $status ] ) && '' !== trim( (string) $labels[ $status ] ) ) {
				return trim( (string) $labels[ $status ] );
			}

			if ( isset( $row['label'] ) && is_scalar( $row['label'] ) && '' !== trim( (string) $row['label'] ) ) {
				return trim( (string) $row['label'] );
			}
		}

		return $track;
	}

	/**
	 * The phrase on the card's row: the rows that block the move, then the rows that are good to know, each counted with
	 * its singular and plural, joined by a comma and a space; with none blocking, that nothing blocks, and whether one
	 * row or some are good to know, with no number (two plain strings, not a plural form: a language whose first plural
	 * form also covers 21 would read "one row" for 21 rows); before any fill, that none has run; once the report was
	 * deleted after the switch, the site's own lists counted as before, and with none of them waiting that the report
	 * was deleted, with no number, as the badge beside it is 0.
	 *
	 * @param array $report The report of differences, or array().
	 * @return string
	 */
	public static function phrase( array $report ): string {
		$filled = self::filled( $report );

		if ( ! $filled && ! self::comparison_deleted() ) {
			return self::phrase_for( false, 0, 0 );
		}

		$problems = self::problems( $report );
		$blocks   = count( $problems[0] );
		$good     = count( $problems[1] );

		if ( class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() && class_exists( 'WPCPM_Enrollment_Emails' ) ) {
			$good += count( WPCPM_Enrollment_Emails::doubtful() ) + count( WPCPM_Enrollment_Emails::unsent() );
		}

		return self::phrase_for( $filled, $blocks, $good );
	}

	/**
	 * The head's phrase from already counted blocking and good-to-know rows.
	 *
	 * @param bool $filled Whether a fill has finished.
	 * @param int  $blocks Blocking row count.
	 * @param int  $good   Good-to-know row count.
	 * @return string
	 */
	private static function phrase_for( bool $filled, int $blocks, int $good ): string {
		if ( ! $filled ) {
			if ( ! self::comparison_deleted() ) {
				return __( 'No fill has run yet.', 'wpcredits-program-manager' );
			}

			// Deleted after the switch: the site's own lists still count, and the sentence stands alone with none waiting.
			if ( 0 === $blocks + $good ) {
				return self::deleted_words();
			}
		}

		// With nothing blocking the phrase says no number: the 0 beside the title is the first and only one, as the page's
		// rule for every card's row has it.
		if ( 0 === $blocks ) {
			if ( 0 === $good ) {
				return __( 'Nothing blocks the move.', 'wpcredits-program-manager' );
			}

			return 1 === $good
				? __( 'Nothing blocks the move; one row is good to know.', 'wpcredits-program-manager' )
				: __( 'Nothing blocks the move; some rows are good to know.', 'wpcredits-program-manager' );
		}

		return sprintf(
			/* translators: %s: how many rows block the move. */
			_n( '%s row blocks the move', '%s rows block the move', $blocks, 'wpcredits-program-manager' ),
			number_format_i18n( $blocks )
		) . ', ' . sprintf(
			/* translators: %s: how many rows are good to know. */
			_n( '%s is good to know.', '%s are good to know.', $good, 'wpcredits-program-manager' ),
			number_format_i18n( $good )
		);
	}

	/**
	 * The first owed welcomes, with no links.
	 *
	 * @param array $entries Each enrollment key with its `name`, as the list hands them back.
	 * @return string Escaped markup.
	 */
	private static function doubtful_part( array $entries ): string {
		if ( empty( $entries ) ) {
			return '';
		}

		$columns = array(
			array(
				'key'    => 'student',
				'label'  => __( 'Student', 'wpcredits-program-manager' ),
				'kind'   => 'text',
				'header' => 'row',
			),
			array(
				'key'   => 'reference',
				'label' => __( 'Reference', 'wpcredits-program-manager' ),
				'kind'  => 'token',
			),
		);
		$out     = WPCPM_UI::intro( __( 'Enrolled before the move with no mentor: no welcome was sent. Send it from the card if it is still owed.', 'wpcredits-program-manager' ) )
			. WPCPM_UI::table_open( $columns, array( 'caption' => __( 'Welcomes that may be owed', 'wpcredits-program-manager' ) ) );

		foreach ( array_slice( $entries, 0, self::ROWS, true ) as $raw_key => $row ) {
			$out .= WPCPM_UI::row_open()
				. WPCPM_UI::cell( $columns[0], esc_html( is_array( $row ) && isset( $row['name'] ) ? (string) $row['name'] : '' ) )
				. WPCPM_UI::cell( $columns[1], esc_html( trim( (string) $raw_key ) ) )
				. WPCPM_UI::row_close();
		}

		$out .= WPCPM_UI::table_close();
		$left = count( $entries ) - self::ROWS;

		if ( $left > 0 ) {
			$out .= WPCPM_UI::intro(
				sprintf(
					/* translators: %d: how many enrollments are not drawn in this table. */
					_n( '%d more enrollment is on this list.', '%d more enrollments are on this list.', $left, 'wpcredits-program-manager' ),
					$left
				)
			);
		}

		return $out;
	}

	/**
	 * The first unsent move notices, named by the mail catalog.
	 *
	 * @param array $entries Each enrollment key with its `name` and its `email` (the notice's ID), as the list hands them back.
	 * @return string Escaped markup.
	 */
	private static function unsent_part( array $entries ): string {
		if ( empty( $entries ) ) {
			return '';
		}

		$columns = array(
			array(
				'key'    => 'student',
				'label'  => __( 'Student', 'wpcredits-program-manager' ),
				'kind'   => 'text',
				'header' => 'row',
			),
			array(
				'key'   => 'reference',
				'label' => __( 'Reference', 'wpcredits-program-manager' ),
				'kind'  => 'token',
			),
			array(
				'key'   => 'email',
				'label' => __( 'Email', 'wpcredits-program-manager' ),
				'kind'  => 'text',
			),
		);
		$out     = WPCPM_UI::intro( __( 'Left or graduated on the site, and the email that says so is not recorded as sent. Check the Log in Tools > Emails first. If it is not there, nothing on the site sends it again: write to the student yourself, with the words in Tools > Emails, and copy the people the email copies.', 'wpcredits-program-manager' ) )
			. WPCPM_UI::table_open( $columns, array( 'caption' => __( 'Emails not recorded as sent', 'wpcredits-program-manager' ) ) );

		foreach ( array_slice( $entries, 0, self::ROWS, true ) as $raw_key => $row ) {
			$email = is_array( $row ) && isset( $row['email'] ) && class_exists( 'WPCPM_Mail_Catalog' ) ? WPCPM_Mail_Catalog::get( (string) $row['email'] ) : null;
			$label = is_array( $email ) && isset( $email['label'] ) ? (string) $email['label'] : '';
			$out  .= WPCPM_UI::row_open()
				. WPCPM_UI::cell( $columns[0], esc_html( is_array( $row ) && isset( $row['name'] ) ? (string) $row['name'] : '' ) )
				. WPCPM_UI::cell( $columns[1], esc_html( trim( (string) $raw_key ) ) )
				. WPCPM_UI::cell( $columns[2], esc_html( $label ) )
				. WPCPM_UI::row_close();
		}

		$out .= WPCPM_UI::table_close();
		$left = count( $entries ) - self::ROWS;

		if ( $left > 0 ) {
			$out .= WPCPM_UI::intro(
				sprintf(
					/* translators: %d: how many enrollments are not drawn in this table. */
					_n( '%d more enrollment is on this list.', '%d more enrollments are on this list.', $left, 'wpcredits-program-manager' ),
					$left
				)
			);
		}

		return $out;
	}

	/**
	 * The lines of the sitting, read from the freeze's option and the switch's steps' option themselves: while the
	 * record is frozen, since when and until when, and whether the time was moved; then one line for each step the
	 * switch stamped, in the steps' order, with the time it was done. Every time is in UTC. With neither option, none.
	 *
	 * @return string[] Plain sentences.
	 */
	private static function sitting_lines() {
		$lines  = array();
		$freeze = class_exists( 'WPCPM_People_Freeze' ) ? WPCPM_People_Freeze::state() : array();

		if ( array() !== $freeze ) {
			$lines[] = sprintf(
				/* translators: 1: when the freeze began, 2: when it is planned to end, each as "Monday 28 December, 02:00 UTC". */
				__( 'The record is frozen for the move since %1$s, until %2$s.', 'wpcredits-program-manager' ),
				self::utc( $freeze['since'] ),
				self::utc( $freeze['until'] )
			) . ( empty( $freeze['moved'] ) ? '' : __( ' The time was moved once.', 'wpcredits-program-manager' ) );
		}

		$steps = class_exists( 'WPCPM_People_Switch' ) ? get_option( WPCPM_People_Switch::OPT_STEPS, array() ) : array();
		$words = array(
			1 => self::on_site() ? __( 'comparing with the old records', 'wpcredits-program-manager' ) : __( 'comparing with Airtable', 'wpcredits-program-manager' ),
			2 => __( 'the registrations of the freeze', 'wpcredits-program-manager' ),
			3 => __( 'the emails marked as sent', 'wpcredits-program-manager' ),
			4 => __( 'the views rebuilt', 'wpcredits-program-manager' ),
			5 => __( 'the accounts\' keys', 'wpcredits-program-manager' ),
			6 => self::on_site() ? __( 'the old tools retired', 'wpcredits-program-manager' ) : __( 'the Airtable tools retired', 'wpcredits-program-manager' ),
			7 => __( 'the setting turned on', 'wpcredits-program-manager' ),
			8 => __( 'the freeze lifted', 'wpcredits-program-manager' ),
		);

		foreach ( $words as $step => $done ) {
			$at = is_array( $steps ) && isset( $steps[ $step ] ) && is_array( $steps[ $step ] ) && isset( $steps[ $step ]['at'] ) ? (int) $steps[ $step ]['at'] : 0;

			if ( $at > 0 ) {
				/* translators: 1: the step's number, 2: what the step does, as "comparing with Airtable", 3: when it was done, as "Monday 28 December, 00:52 UTC". */
				$lines[] = sprintf( __( 'Step %1$d, %2$s: done %3$s.', 'wpcredits-program-manager' ), $step, $done, self::utc( $at ) );
			}
		}

		return $lines;
	}

	/**
	 * The words that say the report was deleted after the switch, with no number: the head's phrase when nothing else
	 * waits, else the body's first sentence.
	 *
	 * @return string
	 */
	private static function deleted_words(): string {
		return __( 'The report of the move was deleted, as planned. There is nothing to do.', 'wpcredits-program-manager' );
	}

	/**
	 * The closed inner fold "Good to know": the rows that do not block, then the welcomes that may be owed and the
	 * emails not recorded as sent; nothing when all three are empty.
	 *
	 * @param array[] $rows     The rows that do not block.
	 * @param array   $doubtful The welcomes that may be owed.
	 * @param array   $unsent   The emails not recorded as sent.
	 * @return string Escaped markup.
	 */
	private static function good_part( array $rows, array $doubtful, array $unsent ): string {
		if ( empty( $rows ) && empty( $doubtful ) && empty( $unsent ) ) {
			return '';
		}

		$out = WPCPM_UI::inner_open( array( 'title' => __( 'Good to know', 'wpcredits-program-manager' ) ) );

		if ( ! empty( $rows ) ) {
			// Its own name, the fold's title as the caption, hidden: the inner fold's title carries no id to be named by.
			$out .= self::table( $rows, array( 'caption' => __( 'Good to know', 'wpcredits-program-manager' ) ) );
		}

		return $out . self::doubtful_part( $doubtful ) . self::unsent_part( $unsent ) . WPCPM_UI::inner_close();
	}

	/**
	 * Whether the report was deleted 30 days after the switch, in the sitting the switch's record holds now, while the
	 * site keeps the record: with the setting off the card reads as for a site on Airtable.
	 *
	 * @return bool
	 */
	private static function comparison_deleted(): bool {
		return is_callable( array( 'WPCPM_People_Parity_Retention', 'deleted' ) ) && WPCPM_People_Parity_Retention::deleted() > 0;
	}

	/**
	 * Whether a fill has run: the report holds the run row of a fill that finished.
	 *
	 * @param array $report The report.
	 * @return bool
	 */
	private static function filled( array $report ) {
		return isset( $report['fill'] ) && is_array( $report['fill'] ) && ! empty( $report['fill']['finished'] ) && (int) $report['fill']['finished'] > 0;
	}

	/**
	 * The report's rows, split: those that block the move, then those that are good to know, each in the report's order.
	 *
	 * @param array $report The report.
	 * @return array[] Two lists of rows.
	 */
	private static function problems( array $report ) {
		$split = array( array(), array() );

		foreach ( isset( $report['problems'] ) && is_array( $report['problems'] ) ? $report['problems'] : array() as $row ) {
			if ( is_array( $row ) ) {
				$split[ empty( $row['blocks'] ) ? 1 : 0 ][] = $row;
			}
		}

		return $split;
	}

	/**
	 * The rows as the parts' table: the case in words as each row's header, who as the address or addresses, the
	 * Airtable rows as their record IDs comma separated, and what to do. An address and a record ID may break anywhere.
	 * The first `ROWS` rows are printed, and under a table that holds more, one sentence says how many more the
	 * command lists.
	 *
	 * @param array[] $rows The rows.
	 * @param array   $args What `WPCPM_UI::table_open()` takes besides the columns.
	 * @return string Escaped markup.
	 */
	private static function table( array $rows, array $args ) {
		$more = count( $rows ) - self::ROWS;
		$rows = array_slice( $rows, 0, self::ROWS );

		$case    = array(
			'key'    => 'case',
			'label'  => __( 'Case', 'wpcredits-program-manager' ),
			'kind'   => 'text',
			'header' => 'row',
			'width'  => self::WIDTHS['case'],
		);
		$who     = array(
			'key'   => 'who',
			'label' => __( 'Who', 'wpcredits-program-manager' ),
			'kind'  => 'token',
			'width' => self::WIDTHS['who'],
		);
		$records = array(
			'key'   => 'records',
			'label' => self::on_site() ? __( 'Records', 'wpcredits-program-manager' ) : __( 'Airtable rows', 'wpcredits-program-manager' ),
			'kind'  => 'token',
			'width' => self::WIDTHS['records'],
		);
		$todo    = array(
			'key'   => 'todo',
			'label' => __( 'What to do', 'wpcredits-program-manager' ),
			'kind'  => 'text',
			'width' => self::WIDTHS['todo'],
		);
		$out     = WPCPM_UI::table_open( array( $case, $who, $records, $todo ), array( 'fixed' => true ) + $args );

		foreach ( $rows as $row ) {
			// A note that only repeats the case's words would say the same thing twice: the card's sentence then. The two are
			// compared in any letter case, with one final full stop and the spaces around them left aside.
			$code  = isset( $row['case'] ) && is_scalar( $row['case'] ) ? (string) $row['case'] : '';
			$words = self::case_words( $code );
			$note  = self::clean( isset( $row['note'] ) && is_scalar( $row['note'] ) ? (string) $row['note'] : '' );

			// Once the site keeps the record a stored note still asks for a change in a row of the old base: the card's own
			// words then, which say what to check on the site.
			if ( self::on_site() ) {
				$after = self::site_words( $code );
				$words = array() === $after ? $words : $after;
				$note  = array() === $after && false === stripos( $note, 'Airtable' ) ? $note : '';
			}

			$said  = '' !== $note && 0 !== strcasecmp( self::bare( $note ), self::bare( $words[0] ) ) ? $note : $words[1];

			$out .= WPCPM_UI::row_open()
				. WPCPM_UI::cell( $case, esc_html( $words[0] ) )
				. WPCPM_UI::cell( $who, esc_html( implode( ', ', self::no_airtable( self::texts( isset( $row['who'] ) ? $row['who'] : '' ) ) ) ) )
				. WPCPM_UI::cell( $records, esc_html( implode( ', ', self::no_airtable( self::texts( isset( $row['records'] ) ? $row['records'] : array() ) ) ) ) )
				. WPCPM_UI::cell( $todo, WPCPM_UI::with_commands( $said ) )
				. WPCPM_UI::row_close();
		}

		$out .= WPCPM_UI::table_close();

		if ( $more > 0 ) {
			/* translators: %d: how many rows of the table the card does not print. */
			$out .= WPCPM_UI::intro( sprintf( _n( '%d more row: wp wpcredits people_parity lists them all.', '%d more rows: wp wpcredits people_parity lists them all.', $more, 'wpcredits-program-manager' ), $more ) );
		}

		return $out;
	}

	/**
	 * Whether the site keeps the record of students and mentors (`WPCPM_People::on_site()`).
	 *
	 * @return bool
	 */
	private static function on_site(): bool {
		return class_exists( 'WPCPM_People' ) && WPCPM_People::on_site();
	}

	/**
	 * A case in words and what to do about it once the site keeps the record, for each case whose words before then ask
	 * for a change in the old base or for a fill: what the record holds, or where to check it on the site.
	 *
	 * @param string $code The case's code.
	 * @return string[] The case's words, and what to do; none for a case whose words hold as they are.
	 */
	private static function site_words( $code ): array {
		$words  = self::case_words( $code );
		$helper = __( 'Tell the person who maintains the site.', 'wpcredits-program-manager' );

		switch ( $code ) {
			case 'cannot_pair':
			case 'unknown_status':
			case 'link_other_address':
				return array( $words[0], __( 'Check on the Students view that the student has the right enrollment.', 'wpcredits-program-manager' ) );
			case 'two_current':
				return array( $words[0], __( 'Open the student on the Students view and check which enrollment is the right one.', 'wpcredits-program-manager' ) );
			case 'status_disagree':
				return array( $words[0], __( 'Check the student\'s status on their card.', 'wpcredits-program-manager' ) );
			case 'link_disagrees':
				return array( $words[0], __( 'Check the status and the start date on the student\'s card.', 'wpcredits-program-manager' ) );
			case 'answers_differ':
			case 'not_compared':
				return array( $words[0], __( 'The site shows what its own record holds. Check the details on the person\'s card.', 'wpcredits-program-manager' ) );
			case 'gone':
				return array( __( 'Not in the old records', 'wpcredits-program-manager' ), $words[1] );
			case 'adoption_blocked':
			case 'no_address':
				return array( $words[0], __( 'The record is kept with no account.', 'wpcredits-program-manager' ) . ' ' . $helper );
			case 'two_codes':
				return array( $words[0], __( 'The record keeps one of them. Check it on the Student Report Card.', 'wpcredits-program-manager' ) );
			case 'several_mentors':
				return array( $words[0], __( 'The record keeps the first. Check the mentor on the student\'s card.', 'wpcredits-program-manager' ) );
			case 'mentor_link_disagrees':
				return array( $words[0], __( 'Check the mentor on the student\'s card.', 'wpcredits-program-manager' ) );
			case 'institution_disagree':
				return array( $words[0], __( 'Check the institution on the student\'s card.', 'wpcredits-program-manager' ) );
			case 'no_enrollment':
				return array( $words[0], __( 'Check on the Students view whether the student has an enrollment under another address.', 'wpcredits-program-manager' ) );
			case 'several_feedback':
				return array( $words[0], __( 'The record keeps one of them.', 'wpcredits-program-manager' ) );
			case 'pending_not_shown':
				return array( __( 'Waiting for graduation in the old records only', 'wpcredits-program-manager' ), __( 'Check the student\'s status on their card.', 'wpcredits-program-manager' ) );
			case 'fill_incomplete':
			case 'not_written':
			case 'two_posts':
			case 'duplicated_recorded':
				return array( $words[0], $helper );
		}

		return array();
	}

	/**
	 * A row's case in words, and what to do about it (design 3.1, 3.2 and 6.3). A case the card does not know is
	 * "Something else", with nothing to do but the row's own sentence.
	 *
	 * @param string $code The case's code.
	 * @return string[] The case's words, and what to do.
	 */
	private static function case_words( $code ) {
		switch ( $code ) {
			case 'cannot_pair':
				return array( __( 'Rows that cannot be paired', 'wpcredits-program-manager' ), __( 'Fill in the Students row\'s Students Reports link, or correct the status or start date of the wrong row.', 'wpcredits-program-manager' ) );
			case 'two_current':
				return array( __( 'Two current enrollments', 'wpcredits-program-manager' ), __( 'Close one of them in Airtable, or correct its status.', 'wpcredits-program-manager' ) );
			case 'adoption_blocked':
				return array( __( 'The account belongs to someone else', 'wpcredits-program-manager' ), __( 'Give the student\'s rows an address of their own.', 'wpcredits-program-manager' ) );
			case 'unknown_status':
				return array( __( 'A status the site does not know', 'wpcredits-program-manager' ), __( 'Give the row a status the site knows.', 'wpcredits-program-manager' ) );
			case 'status_disagree':
				return array( __( 'The two tables disagree', 'wpcredits-program-manager' ), __( 'Make the two tables agree on the status.', 'wpcredits-program-manager' ) );
			case 'link_disagrees':
				return array( __( 'The link and the address disagree', 'wpcredits-program-manager' ), __( 'Check the Students Reports link: it names another row than the address does.', 'wpcredits-program-manager' ) );
			case 'answers_differ':
				return array( __( 'The site and the record differ', 'wpcredits-program-manager' ), __( 'Correct the row in Airtable; the next fill compares again.', 'wpcredits-program-manager' ) );
			case 'same_person':
				return array( __( 'Possibly the same person', 'wpcredits-program-manager' ), __( 'Each account stays held by its own address.', 'wpcredits-program-manager' ) );
			case 'two_usernames':
				return array( __( 'Two WordPress.org usernames', 'wpcredits-program-manager' ), __( 'Placed by the address.', 'wpcredits-program-manager' ) );
			case 'past_take':
				return array( __( 'A past take of the same track', 'wpcredits-program-manager' ), __( 'Kept as a past take.', 'wpcredits-program-manager' ) );
			case 'feedback_no_course':
				return array( __( 'Feedback with no course', 'wpcredits-program-manager' ), __( 'Placed on the earliest enrollment.', 'wpcredits-program-manager' ) );
			case 'feedback_no_student':
				return array( __( 'Feedback with no student', 'wpcredits-program-manager' ), __( 'Kept in the archive.', 'wpcredits-program-manager' ) );
			case 'broken_link':
				return array( __( 'A link to a row that is gone', 'wpcredits-program-manager' ), __( 'The field is left empty.', 'wpcredits-program-manager' ) );
			case 'gone':
				return array( __( 'Gone from Airtable', 'wpcredits-program-manager' ), __( 'It stays on the site.', 'wpcredits-program-manager' ) );
			case 'application_exists':
				return array( __( 'An application already on the site', 'wpcredits-program-manager' ), __( 'The application on the site is left as it is.', 'wpcredits-program-manager' ) );
			case 'no_track':
				return array( __( 'No track recorded', 'wpcredits-program-manager' ), __( 'Recorded as Not recorded.', 'wpcredits-program-manager' ) );
			case 'several_rows':
				return array( __( 'Several rows of one address', 'wpcredits-program-manager' ), __( 'Each row is its own enrollment.', 'wpcredits-program-manager' ) );
			case 'no_address':
				return array( __( 'No address and no account', 'wpcredits-program-manager' ), __( 'Add the student\'s address in Airtable.', 'wpcredits-program-manager' ) );
			case 'two_codes':
				return array( __( 'Two certificate codes', 'wpcredits-program-manager' ), __( 'Clear one of the two in Airtable.', 'wpcredits-program-manager' ) );
			case 'several_mentors':
				return array( __( 'More than one mentor', 'wpcredits-program-manager' ), __( 'Leave one mentor on the report row in Airtable.', 'wpcredits-program-manager' ) );
			case 'no_account':
				return array( __( 'No account yet', 'wpcredits-program-manager' ), __( 'Held by the address until the student has an account.', 'wpcredits-program-manager' ) );
			case 'duplicated':
				return array( __( 'Marked as duplicated', 'wpcredits-program-manager' ), __( 'Left out of the record.', 'wpcredits-program-manager' ) );
			case 'code_differs':
				return array( __( 'A certificate code that differs', 'wpcredits-program-manager' ), __( 'Kept as it was recorded.', 'wpcredits-program-manager' ) );
			case 'not_compared':
				return array( __( 'Not compared yet', 'wpcredits-program-manager' ), __( 'A complete fill of the same group compares it.', 'wpcredits-program-manager' ) );
			case 'fill_incomplete':
				return array( __( 'The last fill was not complete', 'wpcredits-program-manager' ), __( 'A complete fill of the same group reads the rows again.', 'wpcredits-program-manager' ) );
			case 'mentor_link_disagrees':
				return array( __( 'The two tables disagree on the mentor', 'wpcredits-program-manager' ), __( 'Make the two rows agree in Airtable.', 'wpcredits-program-manager' ) );
			case 'no_enrollment':
				return array( __( 'An account with no enrollment in the record', 'wpcredits-program-manager' ), __( 'Check that the student\'s rows in Airtable carry the account\'s address.', 'wpcredits-program-manager' ) );
			case 'several_feedback':
				return array( __( 'Two feedback rows on one enrollment', 'wpcredits-program-manager' ), __( 'Leave one Feedback row in Airtable.', 'wpcredits-program-manager' ) );
			case 'pending_not_shown':
				return array( __( 'Waiting for graduation in Airtable only', 'wpcredits-program-manager' ), __( 'After the move the site follows the Airtable row.', 'wpcredits-program-manager' ) );
			case 'two_posts':
				return array( __( 'Two records for one enrollment', 'wpcredits-program-manager' ), __( 'Remove the stale one with wp wpcredits people_fill --remove=<key>.', 'wpcredits-program-manager' ) );
			case 'not_written':
				return array( __( 'Not written to the record', 'wpcredits-program-manager' ), __( 'The next fill tries again.', 'wpcredits-program-manager' ) );
			case 'link_other_address':
				return array( __( 'A link to a row with another address', 'wpcredits-program-manager' ), __( 'Make the two addresses the same in Airtable, or correct the link.', 'wpcredits-program-manager' ) );
			case 'duplicated_recorded':
				return array( __( 'A record whose rows are marked duplicated', 'wpcredits-program-manager' ), __( 'Remove the record with wp wpcredits people_fill --remove=<key>.', 'wpcredits-program-manager' ) );
			case 'institution_disagree':
				return array( __( 'The two tables disagree on the school', 'wpcredits-program-manager' ), __( 'Make the two rows agree in Airtable.', 'wpcredits-program-manager' ) );
			case 'second_enrollment':
				return array( __( 'A second enrollment of one Students row', 'wpcredits-program-manager' ), __( 'Nothing needs correcting.', 'wpcredits-program-manager' ) );
		}

		return array( __( 'Something else', 'wpcredits-program-manager' ), '' );
	}

	/**
	 * The counts as a key and value table under its heading: the students, the enrollments by state in each state's
	 * one words, the mentors by state, and the files listed and stored.
	 *
	 * @param array  $report The report.
	 * @param string $title  The id of the card's title, which names the table with the heading.
	 * @return string Escaped markup.
	 */
	private static function counts( array $report, $title ) {
		$counts  = isset( $report['counts'] ) && is_array( $report['counts'] ) ? $report['counts'] : array();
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
		$mentors = array(
			'active'   => __( 'Active', 'wpcredits-program-manager' ),
			'inactive' => __( 'Inactive', 'wpcredits-program-manager' ),
		);
		$rows    = array(
			array( __( 'Students', 'wpcredits-program-manager' ), number_format_i18n( isset( $counts['persons'] ) ? (int) $counts['persons'] : 0 ) ),
			array( __( 'Enrollments', 'wpcredits-program-manager' ), self::by_state( isset( $counts['by_state'] ) ? (array) $counts['by_state'] : array(), self::enrollment_words() ) ),
			array( __( 'Mentors', 'wpcredits-program-manager' ), self::by_state( isset( $counts['mentors_by_state'] ) ? (array) $counts['mentors_by_state'] : array(), $mentors ) ),
			array( __( 'Files', 'wpcredits-program-manager' ), self::files( isset( $report['files'] ) && is_array( $report['files'] ) ? $report['files'] : array() ) ),
		);
		$out     = WPCPM_UI::heading( __( 'Counts', 'wpcredits-program-manager' ), 'h4', self::COUNTS_ID )
			. WPCPM_UI::table_open(
				array( $label, $value ),
				array(
					'keyvalue'   => true,
					'labelledby' => $title . ' ' . self::COUNTS_ID,
				)
			);

		foreach ( $rows as $row ) {
			$out .= WPCPM_UI::row_open()
				. WPCPM_UI::cell( $label, esc_html( $row[0] ) )
				. WPCPM_UI::cell( $value, esc_html( $row[1] ) )
				. WPCPM_UI::row_close();
		}

		return $out . WPCPM_UI::table_close();
	}

	/**
	 * The enrollment states' one words, in design 3.3's order; none while the states' class is not loaded.
	 *
	 * @return string[] State => words.
	 */
	private static function enrollment_words() {
		if ( ! class_exists( 'WPCPM_Enrollment_States' ) ) {
			return array();
		}

		return array_map(
			static function ( $state ) {
				return (string) $state['words'];
			},
			WPCPM_Enrollment_States::states()
		);
	}

	/**
	 * Counts by state, each state's words and its count, in the order of the words given: "Enrolled: 7, Graduated: 4".
	 * A state with no words is left out, so no state's code is printed; with none at all, the count is zero.
	 *
	 * @param array    $counts State => count.
	 * @param string[] $words  State => words, in their order.
	 * @return string Plain text.
	 */
	private static function by_state( array $counts, array $words ) {
		$parts = array();

		foreach ( $words as $state => $said ) {
			if ( isset( $counts[ $state ] ) && (int) $counts[ $state ] > 0 ) {
				/* translators: 1: a state's words, as "Enrolled", 2: how many are in it. */
				$parts[] = sprintf( __( '%1$s: %2$s', 'wpcredits-program-manager' ), $said, number_format_i18n( (int) $counts[ $state ] ) );
			}
		}

		return empty( $parts ) ? number_format_i18n( 0 ) : implode( ', ', $parts );
	}

	/**
	 * The files listed and stored, every column together; no file's name is printed.
	 *
	 * @param array $files Column => `listed`, `stored`, `failed`.
	 * @return string Plain text.
	 */
	private static function files( array $files ) {
		$listed = 0;
		$stored = 0;

		foreach ( $files as $column ) {
			$listed += is_array( $column ) && isset( $column['listed'] ) ? (int) $column['listed'] : 0;
			$stored += is_array( $column ) && isset( $column['stored'] ) ? (int) $column['stored'] : 0;
		}

		return sprintf(
			/* translators: 1: how many files are listed, 2: how many of them are stored. */
			_n( '%1$s file listed, %2$s stored.', '%1$s files listed, %2$s stored.', $listed, 'wpcredits-program-manager' ),
			number_format_i18n( $listed ),
			number_format_i18n( $stored )
		);
	}

	/**
	 * The last fill's facts, each a sentence that names the fill, so it reads alone: when it finished (unless the
	 * sentence that nothing blocks said it), whether it was complete, with the tables of its groups, or which tables it
	 * did not read whole, and its error or that it was skipped.
	 *
	 * @param array  $fill  The fill's run row.
	 * @param string $when  When it finished, in words.
	 * @param bool   $first Whether the finish is still to be said: some row blocks.
	 * @return string[] Plain sentences.
	 */
	private static function fill_lines( array $fill, $when, $first ) {
		$lines = array();

		if ( $first ) {
			/* translators: %s: when the last fill finished, as "Friday 27 November, 14:03 UTC". */
			$lines[] = sprintf( __( 'The last fill finished %s.', 'wpcredits-program-manager' ), $when );
		}

		$short = self::table_names( self::in_table_order( isset( $fill['short'] ) ? (array) $fill['short'] : array() ) );

		if ( ! empty( $fill['skipped'] ) ) {
			$lines[] = __( 'The last fill was skipped: a fill was already running.', 'wpcredits-program-manager' );
		} elseif ( ! empty( $fill['complete'] ) ) {
			/* translators: %s: the tables the fill read, as "Students, Students Reports, and Feedback". */
			$lines[] = sprintf( __( 'The last fill was complete: every row of %s was read.', 'wpcredits-program-manager' ), wp_sprintf( '%l', self::table_names( self::group_tables( isset( $fill['groups'] ) ? (array) $fill['groups'] : array() ) ) ) );
		} elseif ( ! empty( $short ) ) {
			/* translators: %s: the tables the fill did not read whole, as "Students Reports and Feedback". */
			$lines[] = sprintf( __( 'The last fill was not complete: not every row of %s was read.', 'wpcredits-program-manager' ), wp_sprintf( '%l', $short ) );
		} else {
			$lines[] = __( 'The last fill was not complete.', 'wpcredits-program-manager' );
		}

		$error = self::clean( isset( $fill['error'] ) && is_scalar( $fill['error'] ) ? (string) $fill['error'] : '' );

		if ( '' !== $error && self::on_site() && false !== stripos( $error, 'Airtable' ) ) {
			$lines[] = __( 'The last fill ended with an error.', 'wpcredits-program-manager' );
		} elseif ( '' !== $error ) {
			/* translators: %s: the error the fill ended with. */
			$lines[] = sprintf( __( 'The last fill ended with an error: %s', 'wpcredits-program-manager' ), $error );
		}

		return $lines;
	}

	/**
	 * The tables a fill's groups read, in the groups' order; a fill whose groups are not recorded read both groups'.
	 *
	 * @param array $groups The fill's groups.
	 * @return string[] Table keys.
	 */
	private static function group_tables( array $groups ) {
		$tables = array();

		foreach ( $groups as $group ) {
			if ( is_scalar( $group ) && isset( self::GROUP_TABLES[ (string) $group ] ) ) {
				$tables = array_merge( $tables, self::GROUP_TABLES[ (string) $group ] );
			}
		}

		return empty( $tables ) ? array_merge( ...array_values( self::GROUP_TABLES ) ) : array_values( array_unique( $tables ) );
	}

	/**
	 * Table keys in the tables' own fixed order (Students, Students Reports, Feedback, Mentors), whatever order they are
	 * given in, each once; a key the card does not know is left out.
	 *
	 * @param array $keys Table keys.
	 * @return string[] Table keys.
	 */
	private static function in_table_order( array $keys ) {
		$given = array();

		foreach ( $keys as $key ) {
			if ( is_scalar( $key ) ) {
				$given[] = (string) $key;
			}
		}

		return array_values(
			array_filter(
				array_merge( ...array_values( self::GROUP_TABLES ) ),
				static function ( $key ) use ( $given ) {
					return in_array( $key, $given, true );
				}
			)
		);
	}

	/**
	 * The fill's tables by their names in Airtable; a key the card does not know is left out.
	 *
	 * @param array $keys Table keys, as `WPCPM_People_Fill::TABLES` has them.
	 * @return string[]
	 */
	private static function table_names( array $keys ) {
		$names = array(
			'students' => __( 'Students', 'wpcredits-program-manager' ),
			'reports'  => __( 'Students Reports', 'wpcredits-program-manager' ),
			'feedback' => __( 'Feedback', 'wpcredits-program-manager' ),
			'mentors'  => __( 'Mentors', 'wpcredits-program-manager' ),
		);
		$out   = array();

		foreach ( $keys as $key ) {
			if ( is_scalar( $key ) && isset( $names[ (string) $key ] ) ) {
				$out[] = $names[ (string) $key ];
			}
		}

		return $out;
	}

	/**
	 * A time as design 8.2 writes one, so nobody reads it on the wrong clock: its weekday, date and hour in UTC, then
	 * "UTC", as "Friday 27 November, 14:03 UTC", the hour and "UTC" held together by a no-break space. The one home of
	 * this form: the freeze's sentences and the settings' "On since" line write a time through it too.
	 *
	 * @param int $time A Unix time.
	 * @return string
	 */
	public static function utc( $time ) {
		return sprintf(
			/* translators: %s: a weekday, a date and an hour, as "Friday 27 November, 14:03". */
			str_replace( ' UTC', "\u{00A0}UTC", __( '%s UTC', 'wpcredits-program-manager' ) ),
			/* translators: A date format for wp_date(): the weekday, the day, the month and the hour, as "Friday 27 November, 14:03". */
			(string) wp_date( __( 'l j F, H:i', 'wpcredits-program-manager' ), (int) $time, new DateTimeZone( 'UTC' ) )
		);
	}

	/**
	 * A value that is one text or a list of them, as a list of non-empty texts.
	 *
	 * @param mixed $value A string, a list of strings, or anything else.
	 * @return string[]
	 */
	private static function texts( $value ) {
		$out = array();

		foreach ( is_array( $value ) ? $value : array( $value ) as $text ) {
			if ( is_scalar( $text ) && '' !== trim( (string) $text ) ) {
				$out[] = trim( (string) $text );
			}
		}

		return $out;
	}

	/**
	 * Entries with no Airtable address: one that holds "airtable.com", in any letter case, is left out (a who, a record).
	 *
	 * @param string[] $texts The entries.
	 * @return string[]
	 */
	private static function no_airtable( array $texts ) {
		return array_values(
			array_filter(
				$texts,
				static function ( $text ) {
					return false === stripos( $text, 'airtable.com' );
				}
			)
		);
	}

	/**
	 * A text as it is compared with a case's words: with the spaces around it and one final full stop left aside.
	 *
	 * @param string $text The text.
	 * @return string
	 */
	private static function bare( $text ) {
		$text = trim( (string) $text );

		return trim( '.' === substr( $text, -1 ) ? substr( $text, 0, -1 ) : $text );
	}

	/**
	 * A text of the report the card prints (a row's note, the fill's error) with no web address in it. First the
	 * invisible format characters (the zero-width space among them) are taken out and the full-width dot is read as
	 * ".", so neither hides an address. Then an address with a scheme or with none (`//host` at the start of a word,
	 * `www.`, a host followed by a path), and any word that holds "airtable.com", in any letter case, are taken out, each
	 * with the punctuation after it kept (a closing bracket, a full stop). Last, an empty pair of brackets or quotes the
	 * addresses leave and a colon left hanging at the very end are taken out, the spaces left are collapsed and no space
	 * is left before that punctuation. A host alone ("wordpress.org"), an address of mail and a ratio ("3/4") stay.
	 *
	 * @param string $text The text.
	 * @return string Plain text.
	 */
	private static function clean( $text ) {
		$text  = str_replace( "\u{FF0E}", '.', (string) $text );
		$plain = preg_replace( '/\p{Cf}/u', '', $text );
		// A text that is not UTF-8 has no format character to take out: the patterns below still read it.
		$text = null === $plain ? $text : $plain;
		$end  = '(?=[)\]}>.,;:!?"\']*(?:\s|$))';
		$text = (string) preg_replace(
			array(
				'#(?<![^\s(\[{<"\'])(?:[a-z][a-z0-9+.\-]*:)?//\S+?' . $end . '#i',
				'#(?<!\S)www\.\S+?' . $end . '#i',
				'#(?<![\w@.-])(?:[a-z0-9-]+\.)+[a-z]{2,}/\S*?' . $end . '#i',
				'#[^\s(\[{<"\']*airtable\.com\S*?' . $end . '#i',
			),
			'',
			$text
		);

		// The marks an address leaves empty, until none is left ("(())"); then a colon with nothing after it.
		do {
			$before = $text;
			$text   = (string) preg_replace( '/\(\s*\)|\[\s*\]|<\s*>|""|\'\'/', '', $text );
		} while ( $before !== $text );

		$text = (string) preg_replace( '/\s*:\s*$/', '', $text );
		$text = (string) preg_replace( '/\s+([)\]}>.,;:!?])/', '$1', (string) preg_replace( '/\s{2,}/', ' ', $text ) );

		return trim( $text );
	}
}
