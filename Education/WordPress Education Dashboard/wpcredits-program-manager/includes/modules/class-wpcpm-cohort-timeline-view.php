<?php
/**
 * The cohort timeline, drawn: the Administrator Dashboard's Upcoming cohorts card and the
 * full-width timeline view it opens (design of 10 November 2026).
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Draws what `WPCPM_Cohort_Timeline` computed, and nothing it did not.
 *
 * **The view is the dashboard page itself**, at its own address with `?wpcpm_view=cohort-timeline`,
 * so it is gated exactly as the page is (its access level and `CAP_MANAGE`, checked by
 * `WPCPM_Administrators_Dashboard::render()` before this class is asked for anything), and there is
 * no second page to create, adopt or lose.
 *
 * **The view is three pages** (1.123.145), a row of links under its head, each at the view's address with `ARG_PAGE`: Chart,
 * the first and the one shown when none is named, Month by month and Intakes. The four figures are on every page, since
 * they answer the question the view is for, and so is how the numbers are made, a closed fold at the end.
 *
 * **The chart is HTML and CSS**: one column per month, stacked from the baseline in the three kinds
 * (already on the program, confirmed and starting, in review), with the mentors' places as one line
 * across. No script and no library: the heights are percentages printed on each segment. Identity is
 * never color alone: the legend names the three, the review layer carries a diagonal hatch, and the
 * month table, on its own page, holds every number the chart draws. Each column is a tab stop whose
 * accessible name says its numbers, and whose tooltip shows them on hover and focus.
 */
final class WPCPM_Cohort_Timeline_View {

	/** The query argument the view is asked for by, and its one value. */
	const ARG  = 'wpcpm_view';
	const VIEW = 'cohort-timeline';

	/** Which of the view's pages is shown, and their keys, the first shown for anything else. */
	const ARG_PAGE      = 'wpcpm_page';
	private const PAGES = array( 'chart', 'months', 'intakes' );

	/** The card's key: its anchor is `wpcpm-cohort-timeline`. */
	const CARD = 'cohort-timeline';

	/** The stylesheet handle. */
	const STYLE = 'wpcpm-cohort-timeline';

	/**
	 * Register (but do not enqueue) the stylesheet, over the Administrator Dashboard's.
	 */
	public static function register_assets() {
		if ( ! wp_style_is( self::STYLE, 'registered' ) ) {
			wp_register_style(
				self::STYLE,
				WPCPM_PLUGIN_URL . 'assets/css/cohort-timeline.css',
				array( WPCPM_Administrators_Dashboard::STYLE ),
				WPCPM_VERSION
			);
		}
	}

	/**
	 * Whether this request asks the dashboard page for the timeline view.
	 *
	 * @return bool
	 */
	public static function is_requested() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A view to read, which changes nothing.
		return isset( $_GET[ self::ARG ] ) && self::VIEW === sanitize_key( wp_unslash( $_GET[ self::ARG ] ) );
	}

	/**
	 * The view's address, or '' while the dashboard page has none.
	 *
	 * @return string
	 */
	public static function url() {
		$page = WPCPM_Administrators_Dashboard::page_url();

		return '' === $page ? '' : add_query_arg( self::ARG, self::VIEW, $page );
	}

	/*
	 * --------------------------------------------------------------------
	 * The card
	 * --------------------------------------------------------------------
	 */

	/**
	 * The Upcoming cohorts card: the next six months in four figures and a small chart, and the way
	 * to the whole timeline.
	 *
	 * @param array $report What `WPCPM_Cohort_Timeline::report()` returned; empty draws nothing.
	 */
	public static function render_card( array $report ) {
		// Before the students sync has read any roster the twelve months are empty, which would read as
		// covered: no card until there is something to count (from the release's review, 1.123.69).
		if ( empty( $report['months'] ) || empty( $report['read'] ) ) {
			return;
		}

		$summary = $report['summary'];
		$starts  = (int) $summary['starting_confirmed'] + (int) $summary['starting_review'];
		$url     = self::url();
		$action  = '' === $url ? null : array(
			'label'   => __( 'Open the cohort timeline', 'wpcredits-program-manager' ),
			'href'    => $url,
			'context' => __( 'Upcoming cohorts', 'wpcredits-program-manager' ),
		);

		WPCPM_Dashboard_Card::open(
			array_merge(
				WPCPM_Administrators_Cards::SHELL,
				array(
					'key'    => self::CARD,
					'title'  => __( 'Upcoming cohorts', 'wpcredits-program-manager' ),
					'help'   => WPCPM_Guide_Jobs::link( 'cohorts', __( 'Upcoming cohorts', 'wpcredits-program-manager' ) ),
					'count'  => $starts,
					'open'   => WPCPM_Cohort_Timeline::STATE_SHORT === $summary['state'],
					'state'  => self::phrase( $summary ),
					'action' => $action,
				)
			)
		);

		self::render_stats( $summary, true );
		self::render_chart( $report, WPCPM_Cohort_Timeline::HORIZON, true );

		// The way to the view ends the body as every Watch card's way to its home does, the fold's foot, drawn by the fold
		// part, in today's words, to today's address and, as today, with no hidden words; the four figures and the small
		// chart above it are today's, since no part draws a tile or a chart.
		if ( null !== $action ) {
			echo WPCPM_UI::fold_foot( $action['href'], $action['label'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::fold_foot().
		}

		WPCPM_Dashboard_Card::close();
	}

	/**
	 * The phrase on the card's row: the first shortage, else the first tight month, else that the
	 * mentors cover the next six months.
	 *
	 * @param array $summary The report's summary.
	 * @return string
	 */
	public static function phrase( array $summary ) {
		if ( '' !== $summary['first_short'] ) {
			return sprintf(
				/* translators: 1: how many more mentors, 2: a month and year, as "March 2027". */
				_n( '%1$s more mentor needed by %2$s', '%1$s more mentors needed by %2$s', max( 1, (int) $summary['recruit_confirmed'] ), 'wpcredits-program-manager' ),
				number_format_i18n( max( 1, (int) $summary['recruit_confirmed'] ) ),
				// The card head's phrase: its month and year whole (Task 18f, fix round 2).
				str_replace( ' ', "\u{00A0}", self::month_long( $summary['first_short'] ) )
			);
		}

		if ( '' !== $summary['first_tight'] ) {
			return sprintf(
				/* translators: %s: a month and year, as "March 2027". */
				__( 'Tight from %s if the registrations in review are placed', 'wpcredits-program-manager' ),
				str_replace( ' ', "\u{00A0}", self::month_long( $summary['first_tight'] ) )
			);
		}

		return __( 'The mentors cover the next six months', 'wpcredits-program-manager' );
	}

	/*
	 * --------------------------------------------------------------------
	 * The view
	 * --------------------------------------------------------------------
	 */

	/**
	 * One page of the timeline: the head, the row of pages, the four figures, the page's own part (the outlook and the
	 * chart, the month table, or the intakes) and the notes on how the numbers are made.
	 *
	 * The head is the frame's, the one the Reference view opens with: the page's name, then the view's
	 * in the serif. It has no way back of its own (1.123.70): the menu beside it is the way back, and a
	 * link naming the Administrator Dashboard a third time was one name too many (the owner, 11 November
	 * 2026: "Duplicated").
	 *
	 * Called from `WPCPM_Administrators_Dashboard::render()` alone, as the dashboard's cohort timeline view. The body
	 * after the four figures is drawn on the shared parts (`render_view_parts()`) and a roster not read yet is said by
	 * the parts' muted note (there is no list to be empty, and no page to choose); the head, the four figures, the chart,
	 * the intakes and the notes' lines are today's.
	 *
	 * @param array  $report  What `WPCPM_Cohort_Timeline::report()` returned.
	 * @param string $eyebrow The page's name, as the dashboard prints it, or '' for none. Markup.
	 */
	public static function render_view( array $report, $eyebrow = '' ) {
		echo '<div class="wpcpm-timeline-view">';

		echo '<header class="wpcpm-head wpcpm-timeline-view__header"><div class="wpcpm-head__copy">';
		echo $eyebrow; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it is built, WPCPM_Administrators_Dashboard::page_name().
		printf( '<h2 class="wpcpm-head__title">%s</h2>', esc_html__( 'Cohort timeline', 'wpcredits-program-manager' ) );
		printf(
			'<p class="wpcpm-head__lede">%s</p>',
			esc_html__( 'Who is on the program each month for the next twelve, who is new, and whether the active mentors have the places for them.', 'wpcredits-program-manager' )
		);

		if ( ! empty( $report['read'] ) ) {
			printf(
				'<p class="wpcpm-head__facts">%s</p>',
				esc_html(
					sprintf(
						/* translators: %s: a date and time. */
						__( 'Read from the program records on %s.', 'wpcredits-program-manager' ),
						wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $report['read'] )
					)
				)
			);
		}

		echo '</div></header>';

		if ( empty( $report['months'] ) || empty( $report['read'] ) ) {
			$unread = class_exists( 'WPCPM_People' ) && WPCPM_People::on_site()
				? __( 'Nothing to show yet: the site has not read the students\' record.', 'wpcredits-program-manager' )
				: __( 'Nothing to show yet: the students sync has not read the Students table.', 'wpcredits-program-manager' );

			echo WPCPM_UI::intro( $unread, 'muted' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().

			return;
		}

		// The months some students start in: the intakes, and how many of them the row says.
		$starts = array_filter(
			$report['months'],
			static function ( $month ) {
				return (int) $month['starts']['confirmed'] + (int) $month['starts']['review'] > 0;
			}
		);
		$page   = self::page();

		self::render_pages( $page, count( $starts ) );
		self::render_stats( $report['summary'], false );
		self::render_view_parts( $report, $page, array() !== $starts );
	}

	/**
	 * The page the address asks for.
	 *
	 * @return string `chart`, `months` or `intakes`; the first for one that is not there.
	 */
	private static function page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A view to read, which changes nothing.
		$asked = isset( $_GET[ self::ARG_PAGE ] ) && is_scalar( $_GET[ self::ARG_PAGE ] ) ? sanitize_key( wp_unslash( $_GET[ self::ARG_PAGE ] ) ) : '';

		return in_array( $asked, self::PAGES, true ) ? $asked : self::PAGES[0];
	}

	/**
	 * The row of the view's pages, under its head. Each names the places its page holds, so an address with one of them
	 * and no page moves to it (assets/js/dashboard-open.js).
	 *
	 * @param string $shown   The page shown.
	 * @param int    $intakes How many months some students start in.
	 */
	private static function render_pages( $shown, $intakes ) {
		$items = array(
			'chart'   => array(
				'label'   => __( 'Chart', 'wpcredits-program-manager' ),
				'anchors' => array( 'wpcpm-timeline-chart-title', 'wpcpm-timeline-chart-caption' ),
			),
			'months'  => array(
				'label'   => __( 'Month by month', 'wpcredits-program-manager' ),
				'anchors' => array( 'wpcpm-timeline-table-title' ),
			),
			'intakes' => array(
				'label'   => __( 'Intakes', 'wpcredits-program-manager' ),
				'count'   => $intakes,
				'anchors' => array( 'wpcpm-timeline-intakes-title' ),
			),
		);
		$home  = WPCPM_Administrators_Dashboard::view_url( self::VIEW );

		foreach ( $items as $key => $item ) {
			$items[ $key ] = array(
				'href'    => add_query_arg( self::ARG_PAGE, $key, $home ),
				'current' => $shown === $key,
			) + $item;
		}

		$row = array(
			'label' => __( 'Cohort timeline', 'wpcredits-program-manager' ),
			'items' => array_values( $items ),
		);

		echo WPCPM_UI::pages( $row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::pages().
	}

	/**
	 * The page's own part after the four figures on the shared parts (design 2.2, 2.7, 2.11, 4.1; builder's call 25),
	 * then how the numbers are made, and the view's end.
	 *
	 * The outlook's state is the parts' tag in its tone and today's sentence, word for word, the parts' plain line,
	 * still a status for a screen reader: the box and its icon were the state's colour, which the tag carries now. Each
	 * section keeps today's named region and its spacing (no part draws a view's section), its heading through the
	 * heading part at today's level with today's id. The chart is today's. The month table is the table part (see
	 * `render_table_parts()`). The intakes are today's tiles (no part draws an intake's tile, its split bar or a chip
	 * with a count); with none, today's sentence is the parts' muted note, with no empty list before it. The notes are
	 * today's lines (sentences, one with a link inside it, which no part draws) in a closed inner fold.
	 *
	 * @param array  $report  The report, read and with its months.
	 * @param string $page    `chart`, `months` or `intakes`.
	 * @param bool   $intakes Whether some students start in one of the months.
	 */
	private static function render_view_parts( array $report, $page, $intakes ) {
		if ( 'months' === $page ) {
			self::render_months( $report );
		} elseif ( 'intakes' === $page ) {
			self::render_starts( $report, $intakes );
		} else {
			self::render_outlook( $report );
		}

		echo '<aside class="wpcpm-timeline-notes">' . WPCPM_UI::inner_open( array( 'title' => __( 'How these numbers are made', 'wpcredits-program-manager' ) ) ) . '<ul>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::inner_open().
		self::render_note_lines( $report['summary'] );
		echo '</ul>' . WPCPM_UI::inner_close() . '</aside></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup.
	}

	/**
	 * Chart: the outlook, then the chart.
	 *
	 * @param array $report The report.
	 */
	private static function render_outlook( array $report ) {
		$state = (string) $report['summary']['state'];

		printf(
			'<div role="status">%1$s%2$s</div>',
			WPCPM_UI::tag( self::state_word( $state ), self::tone( $state ) ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::tag().
			WPCPM_UI::intro( self::outlook_text( $report['summary'] ) ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
		);

		echo '<section class="wpcpm-timeline-view__section" aria-labelledby="wpcpm-timeline-chart-title">' . WPCPM_UI::heading( __( 'Students on the program each month', 'wpcredits-program-manager' ), 'h3', 'wpcpm-timeline-chart-title' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::heading().
		self::render_chart( $report, count( $report['months'] ), false );
		echo '</section>';
	}

	/**
	 * Month by month: the month table.
	 *
	 * @param array $report The report.
	 */
	private static function render_months( array $report ) {
		echo '<section class="wpcpm-timeline-view__section" aria-labelledby="wpcpm-timeline-table-title">' . WPCPM_UI::heading( __( 'Month by month', 'wpcredits-program-manager' ), 'h3', 'wpcpm-timeline-table-title' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::heading().
		self::render_table_parts( $report );
		echo '</section>';
	}

	/**
	 * Intakes: the months some students start in, or the one line that says none does.
	 *
	 * @param array $report  The report.
	 * @param bool  $intakes Whether some students start in one of the months.
	 */
	private static function render_starts( array $report, $intakes ) {
		echo '<section class="wpcpm-timeline-view__section" aria-labelledby="wpcpm-timeline-intakes-title">' . WPCPM_UI::heading( __( 'Intakes', 'wpcredits-program-manager' ), 'h3', 'wpcpm-timeline-intakes-title' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::heading().

		if ( ! $intakes ) {
			echo WPCPM_UI::intro( __( 'No students start in the next twelve months yet.', 'wpcredits-program-manager' ), 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
		} else {
			self::render_intakes( $report );
		}

		echo '</section>';
	}

	/**
	 * The month table on the shared parts (design 2.7): named by its heading as today's box was, with no box that
	 * scrolls, since the table part stacks on a phone. The month is each row's header; the counts are numbers, the
	 * registrations in review the starting cell's second line in today's words; the balance is today's words, plain,
	 * since the state is said in the next cell; the outlook is the state's tag in its tone, in place of today's chip
	 * and its icon.
	 *
	 * @param array $report The report.
	 */
	private static function render_table_parts( array $report ) {
		$column  = static function ( $key, $label, $kind, $header = false ) {
			return array(
				'key'    => $key,
				'label'  => $label,
				'kind'   => $kind,
				'header' => $header,
			);
		};
		$name    = $column( 'month', __( 'Month', 'wpcredits-program-manager' ), 'date', 'row' );
		$start   = $column( 'starting', __( 'Starting', 'wpcredits-program-manager' ), 'num' );
		$finish  = $column( 'finishing', __( 'Finishing', 'wpcredits-program-manager' ), 'num' );
		$total   = $column( 'total', __( 'On the program', 'wpcredits-program-manager' ), 'num' );
		$alone   = $column( 'unassigned', __( 'Without a mentor', 'wpcredits-program-manager' ), 'num' );
		$places  = $column( 'places', __( 'Places', 'wpcredits-program-manager' ), 'num' );
		$balance = $column( 'balance', __( 'Balance', 'wpcredits-program-manager' ), 'num' );
		$outlook = $column( 'outlook', __( 'Outlook', 'wpcredits-program-manager' ), 'short' );
		// The outlook is a status tag that speaks for itself: stacked, it joins the month's line (Task 18f, fix round 3).
		$outlook['joins'] = true;
		// Eight columns: the sheet stacks it while the dashboard's main area is too narrow for it.
		$out = WPCPM_UI::table_open(
			array( $name, $start, $finish, $total, $alone, $places, $balance, $outlook ),
			array(
				'labelledby' => 'wpcpm-timeline-table-title',
				'wide'       => true,
			)
		);

		foreach ( $report['months'] as $month ) {
			$review = (int) $month['starts']['review'];
			$state  = (string) $month['state'];

			$out .= WPCPM_UI::row_open()
				. WPCPM_UI::cell( $name, esc_html( self::month_long( $month['key'] ) ) )
				. WPCPM_UI::cell( $start, esc_html( number_format_i18n( (int) $month['starts']['confirmed'] ) ) . ( $review > 0 ? WPCPM_UI::cell_sub( sprintf( /* translators: %s: registrations in review. */ __( '+%s in review', 'wpcredits-program-manager' ), number_format_i18n( $review ) ) ) : '' ) )
				. WPCPM_UI::cell( $finish, esc_html( number_format_i18n( (int) $month['ending'] ) ) )
				. WPCPM_UI::cell( $total, esc_html( number_format_i18n( (int) $month['total'] ) ) )
				. WPCPM_UI::cell( $alone, esc_html( number_format_i18n( (int) $month['unassigned'] ) ) )
				. WPCPM_UI::cell( $places, esc_html( number_format_i18n( (int) $month['places'] ) ) )
				. WPCPM_UI::cell( $balance, esc_html( self::balance_words( (int) $month['balance_total'] ) ) )
				. WPCPM_UI::cell( $outlook, WPCPM_UI::tag( self::state_word( $state ), self::tone( $state ) ) )
				. WPCPM_UI::row_close();
		}

		echo $out . WPCPM_UI::table_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the table parts; each value through esc_html() above, the second line in WPCPM_UI::cell_sub(), the tag in WPCPM_UI::tag().
	}

	/**
	 * The four figures: students starting in the next six months, active mentors, places, mentors to
	 * recruit for the peak.
	 *
	 * @param array $summary The report's summary.
	 * @param bool  $compact Whether this is the card's row.
	 */
	private static function render_stats( array $summary, $compact ) {
		$starts  = (int) $summary['starting_confirmed'] + (int) $summary['starting_review'];
		$recruit = (int) $summary['recruit'];
		$stats   = array(
			array(
				'label' => __( 'Starting in the next 6 months', 'wpcredits-program-manager' ),
				'value' => $starts,
				'note'  => sprintf(
					/* translators: 1: confirmed students, 2: registrations in review. */
					__( '%1$s confirmed, %2$s in review', 'wpcredits-program-manager' ),
					number_format_i18n( (int) $summary['starting_confirmed'] ),
					number_format_i18n( (int) $summary['starting_review'] )
				),
				'tone'  => '',
			),
			array(
				'label' => __( 'Active mentors', 'wpcredits-program-manager' ),
				'value' => (int) $summary['mentors'],
				'note'  => sprintf(
					/* translators: %s: students per mentor. */
					_n( '%s student each', '%s students each', (int) $summary['ratio'], 'wpcredits-program-manager' ),
					number_format_i18n( (int) $summary['ratio'] )
				),
				'tone'  => '',
			),
			array(
				'label' => __( 'Mentor places', 'wpcredits-program-manager' ),
				'value' => (int) $summary['places'],
				'note'  => '' === $summary['peak_month'] ? __( 'No students in the next 6 months', 'wpcredits-program-manager' ) : sprintf(
					/* translators: 1: students, 2: a month and year. */
					__( 'Peak: %1$s students in %2$s', 'wpcredits-program-manager' ),
					number_format_i18n( (int) $summary['peak_load'] ),
					self::month_long( $summary['peak_month'] )
				),
				'tone'  => '',
			),
			array(
				'label' => __( 'Mentors to recruit', 'wpcredits-program-manager' ),
				'value' => $recruit,
				'note'  => 0 === $recruit
					? __( 'Enough for the peak', 'wpcredits-program-manager' )
					: sprintf(
						/* translators: %s: how many mentors cover the peak. */
						_n( '%s mentor covers the peak', '%s mentors cover the peak', (int) $summary['needed'], 'wpcredits-program-manager' ),
						number_format_i18n( (int) $summary['needed'] )
					),
				'tone'  => 0 === $recruit ? 'ok' : ( (int) $summary['recruit_confirmed'] > 0 ? 'short' : 'tight' ),
			),
		);

		$tags = array(
			'ok'    => __( 'Covered', 'wpcredits-program-manager' ),
			'tight' => __( 'Tight', 'wpcredits-program-manager' ),
			'short' => __( 'Short', 'wpcredits-program-manager' ),
		);

		printf( '<ul class="wpcpm-timeline-stats%s">', $compact ? ' wpcpm-timeline-stats--compact' : '' );

		foreach ( $stats as $stat ) {
			printf(
				'<li class="wpcpm-timeline-stats__item%1$s"><span class="wpcpm-timeline-stats__label">%2$s</span><span class="wpcpm-timeline-stats__value">%3$s%5$s</span><span class="wpcpm-timeline-stats__note">%4$s</span></li>',
				'' === $stat['tone'] ? '' : ' wpcpm-timeline-stats__item--' . esc_attr( $stat['tone'] ),
				esc_html( $stat['label'] ),
				esc_html( number_format_i18n( (int) $stat['value'] ) ),
				esc_html( $stat['note'] ),
				// The state in words, the homepage's status tag beside the figure (1.123.69).
				isset( $tags[ $stat['tone'] ] ) ? sprintf( '<span class="wpcpm-timeline-stats__tag wpcpm-timeline-stats__tag--%1$s">%2$s</span>', esc_attr( $stat['tone'] ), esc_html( $tags[ $stat['tone'] ] ) ) : ''
			);
		}

		echo '</ul>';
	}

	/**
	 * The outlook's sentence on the next six months.
	 *
	 * @param array $summary The report's summary.
	 * @return string
	 */
	private static function outlook_text( array $summary ) {
		$state = (string) $summary['state'];

		if ( WPCPM_Cohort_Timeline::STATE_SHORT === $state ) {
			// The how-many is the Mentors to recruit figure above, so the sentence says only when (1.123.83).
			$text = sprintf(
				/* translators: %s: a month and year. */
				__( 'From %s the confirmed students alone need more places than the mentors have.', 'wpcredits-program-manager' ),
				self::month_long( $summary['first_short'] )
			);
		} elseif ( WPCPM_Cohort_Timeline::STATE_TIGHT === $state ) {
			$text = sprintf(
				/* translators: 1: a month and year, 2: how many more mentors. */
				_n( 'The confirmed students fit. From %1$s the registrations in review would need more places: %2$s more mentor covers them.', 'The confirmed students fit. From %1$s the registrations in review would need more places: %2$s more mentors cover them.', (int) $summary['recruit'], 'wpcredits-program-manager' ),
				self::month_long( $summary['first_tight'] ),
				number_format_i18n( (int) $summary['recruit'] )
			);
		} else {
			$text = __( 'The active mentors have places for every student in the next six months, the registrations in review included.', 'wpcredits-program-manager' );
		}

		return $text;
	}

	/**
	 * The chart: one stacked column per month against the places line, the half-year bands above.
	 *
	 * @param array $report  The report.
	 * @param int   $count   How many months to draw, from the first.
	 * @param bool  $compact The card's small chart: no axis, no bands, no starts and finishes.
	 */
	private static function render_chart( array $report, $count, $compact ) {
		$months = array_slice( $report['months'], 0, max( 1, (int) $count ) );
		$places = (int) $report['places'];
		$peak   = $places;

		// The longest flag's characters: no column is narrower than its flag (cohort-timeline.css), so a flag
		// never spills over the next month's.
		$flag = 0;

		foreach ( $months as $month ) {
			$peak = max( $peak, (int) $month['total'] );
			$flag = max( $flag, mb_strlen( self::flag_text( $month ) ) );
		}

		$scale = self::scale( $peak );
		$top   = $scale['top'];
		$id    = $compact ? 'wpcpm-timeline-mini' : 'wpcpm-timeline-chart';

		$places_label = sprintf(
			/* translators: %s: the mentor places. */
			_n( '%s place', '%s places', $places, 'wpcredits-program-manager' ),
			number_format_i18n( $places )
		);

		// The longest flag's characters and the places label's: the columns are never narrower than the flag
		// over them, and the room past the last month holds the label (cohort-timeline.css).
		printf(
			'<figure class="wpcpm-timeline%1$s" style="--wpcpm-timeline-months: %2$d; --wpcpm-timeline-flag: %4$d; --wpcpm-timeline-places: %5$d;" aria-labelledby="%3$s-caption">',
			$compact ? ' wpcpm-timeline--compact' : '',
			count( $months ),
			esc_attr( $id ),
			(int) $flag,
			(int) mb_strlen( $places_label )
		);

		printf(
			'<figcaption id="%1$s-caption" class="screen-reader-text">%2$s</figcaption>',
			esc_attr( $id ),
			esc_html(
				sprintf(
					/* translators: 1: how many months, 2: the places. */
					__( 'Students on the program for the next %1$s months against %2$s mentor places. The month table holds every number.', 'wpcredits-program-manager' ),
					number_format_i18n( count( $months ) ),
					number_format_i18n( $places )
				)
			)
		);

		self::render_legend( $places );

		// A tab stop and a named region, as every box that scrolls sideways on this site: a keyboard
		// reaches it and its arrow keys scroll it, and a screen reader says what scrolls. `data-wpcpm-scrolls`
		// tells the layout harness (bin/ui/layout/measure.js) that it scrolls on purpose (20 Nov 2026).
		printf( '<div class="wpcpm-timeline__scroll" tabindex="0" role="region" aria-labelledby="%s-caption" data-wpcpm-scrolls><div class="wpcpm-timeline__plot">', esc_attr( $id ) );

		if ( ! $compact ) {
			echo '<div class="wpcpm-timeline__bands" aria-hidden="true">';

			$bands = array();
			$taken = 0;

			foreach ( $report['bands'] as $band ) {
				if ( $taken >= count( $months ) ) {
					break;
				}

				$span    = min( (int) $band['span'], count( $months ) - $taken );
				$taken  += $span;
				$bands[] = array(
					'label' => WPCPM_Cohort::label( $band['key'] ),
					'year'  => WPCPM_Cohort::year( $band['key'] ),
					'span'  => $span,
				);
			}

			// A band of one or two months is too narrow for "July to December 2026" at any width, and cut it
			// read "July to ...": it shows its year, the half-year's name on hover. From three months the
			// name fits, the columns being at least 60px wide (cohort-timeline.css).
			foreach ( $bands as $i => $band ) {
				$short = $band['span'] < 3 && '' !== $band['year'];

				printf(
					'<span class="wpcpm-timeline__band wpcpm-timeline__band--%1$s" style="grid-column: span %2$d;"%4$s>%3$s</span>',
					0 === $i % 2 ? 'odd' : 'even',
					(int) $band['span'],
					esc_html( $short ? $band['year'] : $band['label'] ),
					$short ? ' title="' . esc_attr( $band['label'] ) . '"' : ''
				);
			}

			echo '</div>';
		}

		// The overlay is the bars' height exactly, so the gridlines and the places line sit on the
		// same scale as the segments, whatever the labels under the columns take.
		echo '<div class="wpcpm-timeline__area"><div class="wpcpm-timeline__overlay wpcpm-timeline__overlay--grid">';

		if ( ! $compact ) {
			echo '<div class="wpcpm-timeline__axis" aria-hidden="true">';

			foreach ( $scale['ticks'] as $tick ) {
				printf(
					'<span class="wpcpm-timeline__tick" style="bottom: %1$s%%;"><span>%2$s</span></span>',
					esc_attr( self::pct( $tick, $top ) ),
					esc_html( number_format_i18n( $tick ) )
				);
			}

			echo '</div>';
		}

		echo '</div><div class="wpcpm-timeline__overlay wpcpm-timeline__overlay--places">';

		printf(
			'<div class="wpcpm-timeline__places" style="bottom: %1$s%%;" aria-hidden="true"><span class="wpcpm-timeline__places-label">%2$s</span></div>',
			esc_attr( self::pct( $places, $top ) ),
			esc_html( $places_label )
		);

		echo '</div><ol class="wpcpm-timeline__months">';

		foreach ( $months as $i => $month ) {
			self::render_column( $month, $top, $compact, $i, count( $months ) );
		}

		echo '</ol></div></div></div></figure>';
	}

	/**
	 * The flag's words over a month that is short or tight: the students over the places, as "+675";
	 * '' for a month the places cover.
	 *
	 * @param array $month One month of the report.
	 * @return string
	 */
	private static function flag_text( array $month ) {
		$state = (string) $month['state'];

		if ( WPCPM_Cohort_Timeline::STATE_OK === $state ) {
			return '';
		}

		$over = WPCPM_Cohort_Timeline::STATE_SHORT === $state ? - (int) $month['balance_confirmed'] : - (int) $month['balance_total'];

		/* translators: %s: students over the places. */
		return sprintf( __( '+%s', 'wpcredits-program-manager' ), number_format_i18n( $over ) );
	}

	/**
	 * One month's column: the stack, the flag over a month that is short or tight, the month's
	 * name under it, and the tooltip.
	 *
	 * @param array $month   One month of the report.
	 * @param int   $top     The scale's top.
	 * @param bool  $compact The card's small chart.
	 * @param int   $index   The column's place, from 0.
	 * @param int   $count   How many columns.
	 */
	private static function render_column( array $month, $top, $compact, $index, $count ) {
		$state  = (string) $month['state'];
		$starts = (int) $month['starts']['confirmed'] + (int) $month['starts']['review'];
		$side   = $index >= $count - 3 ? ' wpcpm-timeline__month--end' : ( $index < 2 ? ' wpcpm-timeline__month--start' : '' );
		$name   = self::month_long( $month['key'] );
		$lines  = self::column_lines( $month );

		printf(
			'<li class="wpcpm-timeline__month wpcpm-timeline__month--%1$s%2$s" tabindex="0" aria-label="%3$s">',
			esc_attr( $state ),
			esc_attr( $side ),
			esc_attr( $name . ': ' . implode( ', ', $lines ) . '.' )
		);

		echo '<span class="wpcpm-timeline__bar" aria-hidden="true">';

		if ( WPCPM_Cohort_Timeline::STATE_OK !== $state ) {
			printf(
				'<span class="wpcpm-timeline__flag" style="bottom: %1$s%%;">%2$s<span>%3$s</span></span>',
				esc_attr( self::pct( (int) $month['total'], $top ) ),
				self::icon( $state, 12 ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A fixed inline SVG.
				esc_html( self::flag_text( $month ) )
			);
		}

		echo '<span class="wpcpm-timeline__stack">';

		foreach ( WPCPM_Cohort_Timeline::KINDS as $kind ) {
			$n = (int) $month['load'][ $kind ];

			if ( $n < 1 ) {
				continue;
			}

			printf(
				'<span class="wpcpm-timeline__seg wpcpm-timeline__seg--%1$s" style="height: %2$s%%;"></span>',
				esc_attr( $kind ),
				esc_attr( self::pct( $n, $top ) )
			);
		}

		echo '</span></span>';

		printf(
			'<span class="wpcpm-timeline__label" aria-hidden="true"><span class="wpcpm-timeline__mon">%1$s</span>%2$s</span>',
			esc_html( self::month_short( $month['key'] ) ),
			( ! $compact && ( 0 === $index || '01' === substr( $month['key'], 5, 2 ) ) ) ? '<span class="wpcpm-timeline__year">' . esc_html( substr( $month['key'], 0, 4 ) ) . '</span>' : ''
		);

		if ( ! $compact ) {
			printf(
				'<span class="wpcpm-timeline__flow" aria-hidden="true"><span class="wpcpm-timeline__in%1$s">%2$s</span><span class="wpcpm-timeline__out%3$s">%4$s</span></span>',
				$starts > 0 ? '' : ' is-zero',
				esc_html( $starts > 0 ? '+' . number_format_i18n( $starts ) : "\xC2\xA0" ),
				(int) $month['ending'] > 0 ? '' : ' is-zero',
				esc_html( (int) $month['ending'] > 0 ? "\xE2\x88\x92" . number_format_i18n( (int) $month['ending'] ) : "\xC2\xA0" )
			);
		}

		echo '<span class="wpcpm-timeline__tip" aria-hidden="true">';
		printf( '<strong>%s</strong>', esc_html( $name ) );

		foreach ( $lines as $line ) {
			printf( '<span>%s</span>', esc_html( $line ) );
		}

		echo '</span></li>';
	}

	/**
	 * What a month's tooltip and accessible name say, line by line.
	 *
	 * @param array $month One month of the report.
	 * @return string[]
	 */
	private static function column_lines( array $month ) {
		$lines = array(
			sprintf(
				/* translators: %s: students. */
				_n( '%s student on the program', '%s students on the program', (int) $month['total'], 'wpcredits-program-manager' ),
				number_format_i18n( (int) $month['total'] )
			),
			sprintf(
				/* translators: 1: already in progress, 2: confirmed and new, 3: in review. */
				__( '%1$s continuing, %2$s confirmed new, %3$s in review', 'wpcredits-program-manager' ),
				number_format_i18n( (int) $month['load'][ WPCPM_Cohort_Timeline::KIND_CONTINUING ] ),
				number_format_i18n( (int) $month['load'][ WPCPM_Cohort_Timeline::KIND_STARTING ] ),
				number_format_i18n( (int) $month['load'][ WPCPM_Cohort_Timeline::KIND_REVIEW ] )
			),
			sprintf(
				/* translators: 1: starting, 2: finishing. */
				__( '%1$s starting, %2$s finishing', 'wpcredits-program-manager' ),
				number_format_i18n( (int) $month['starts']['confirmed'] + (int) $month['starts']['review'] ),
				number_format_i18n( (int) $month['ending'] )
			),
			sprintf(
				/* translators: 1: the places, 2: a balance word, as "2 free" or "3 short". */
				__( '%1$s places, %2$s', 'wpcredits-program-manager' ),
				number_format_i18n( (int) $month['places'] ),
				self::balance_words( (int) $month['balance_total'] )
			),
		);

		return $lines;
	}

	/**
	 * The legend: the three kinds and the places line.
	 *
	 * @param int $places The places.
	 */
	private static function render_legend( $places ) {
		$items = array(
			WPCPM_Cohort_Timeline::KIND_CONTINUING => __( 'Already on the program', 'wpcredits-program-manager' ),
			WPCPM_Cohort_Timeline::KIND_STARTING   => __( 'Confirmed, starting', 'wpcredits-program-manager' ),
			WPCPM_Cohort_Timeline::KIND_REVIEW     => __( 'Registration in review', 'wpcredits-program-manager' ),
		);

		echo '<ul class="wpcpm-timeline__legend">';

		foreach ( $items as $kind => $label ) {
			printf(
				'<li><span class="wpcpm-timeline__key wpcpm-timeline__seg--%1$s" aria-hidden="true"></span>%2$s</li>',
				esc_attr( $kind ),
				esc_html( $label )
			);
		}

		printf(
			'<li><span class="wpcpm-timeline__key wpcpm-timeline__key--places" aria-hidden="true"></span>%s</li>',
			esc_html(
				sprintf(
					/* translators: %s: the mentor places. */
					__( 'Mentor places (%s)', 'wpcredits-program-manager' ),
					number_format_i18n( (int) $places )
				)
			)
		);

		echo '</ul>';
	}

	/**
	 * The intakes: each month with students starting, how many, from which institutions, on which
	 * tracks. A month with none is not listed.
	 *
	 * @param array $report The report.
	 */
	private static function render_intakes( array $report ) {
		$tracks = WPCPM_Administrators_Cards::tracks();
		$any    = false;

		echo '<ol class="wpcpm-timeline-intakes">';

		foreach ( $report['months'] as $month ) {
			$confirmed = (int) $month['starts']['confirmed'];
			$review    = (int) $month['starts']['review'];

			if ( $confirmed + $review < 1 ) {
				continue;
			}

			$any = true;

			echo '<li class="wpcpm-timeline-intakes__item">';
			printf(
				'<p class="wpcpm-timeline-intakes__when"><span class="wpcpm-timeline-intakes__month">%1$s</span><span class="wpcpm-timeline-intakes__n">%2$s</span></p>',
				esc_html( self::month_long( $month['key'] ) ),
				esc_html(
					sprintf(
						/* translators: %s: students starting. */
						_n( '%s starting', '%s starting', $confirmed + $review, 'wpcredits-program-manager' ),
						number_format_i18n( $confirmed + $review )
					)
				)
			);

			// The split as a thin bar, the numbers beside it in words.
			printf(
				'<p class="wpcpm-timeline-intakes__split"><span class="wpcpm-timeline-intakes__bar" aria-hidden="true"><span class="wpcpm-timeline__seg--starting" style="width: %1$s%%;"></span><span class="wpcpm-timeline__seg--review" style="width: %2$s%%;"></span></span><span>%3$s</span></p>',
				esc_attr( self::pct( $confirmed, $confirmed + $review ) ),
				esc_attr( self::pct( $review, $confirmed + $review ) ),
				esc_html(
					sprintf(
						/* translators: 1: confirmed, 2: in review. */
						__( '%1$s confirmed, %2$s in review', 'wpcredits-program-manager' ),
						number_format_i18n( $confirmed ),
						number_format_i18n( $review )
					)
				)
			);

			self::render_chips( __( 'Institutions', 'wpcredits-program-manager' ), $month['institutions'], __( 'No institution named', 'wpcredits-program-manager' ), array() );
			self::render_chips( __( 'Tracks', 'wpcredits-program-manager' ), $month['tracks'], __( 'Track not assigned yet', 'wpcredits-program-manager' ), $tracks );

			echo '</li>';
		}

		echo '</ol>';

		if ( ! $any ) {
			printf( '<p class="wpcpm-administrator__quiet">%s</p>', esc_html__( 'No students start in the next twelve months yet.', 'wpcredits-program-manager' ) );
		}
	}

	/**
	 * One labelled list of name and count chips.
	 *
	 * @param string $label  The list's label.
	 * @param array  $counts Name => count, largest first.
	 * @param string $unnamed What an empty name is called.
	 * @param array  $names  Key => display name, for keys that are not names themselves.
	 */
	private static function render_chips( $label, array $counts, $unnamed, array $names ) {
		if ( empty( $counts ) ) {
			return;
		}

		printf( '<div class="wpcpm-timeline-intakes__group"><span class="wpcpm-timeline-intakes__label">%s</span><ul class="wpcpm-timeline-intakes__chips">', esc_html( $label ) );

		foreach ( $counts as $key => $n ) {
			$key  = (string) $key;
			$name = '' === $key ? $unnamed : ( isset( $names[ $key ] ) ? (string) $names[ $key ] : $key );

			printf(
				'<li class="wpcpm-timeline-intakes__chip%1$s">%2$s <span>%3$s</span></li>',
				'' === $key ? ' is-unknown' : '',
				esc_html( $name ),
				esc_html( number_format_i18n( (int) $n ) )
			);
		}

		echo '</ul></div>';
	}

	/**
	 * The notes' lines: sentences, the first with the way to the setting inside it.
	 *
	 * @param array $summary The report's summary.
	 */
	private static function render_note_lines( array $summary ) {
		printf(
			'<li>%1$s %2$s</li>',
			esc_html(
				sprintf(
					/* translators: 1: active mentors, 2: students per mentor, 3: the places. */
					__( 'Places are the %1$s active mentors times %2$s students each: %3$s. The site cannot know who will join or leave, so the places are the same every month.', 'wpcredits-program-manager' ),
					number_format_i18n( (int) $summary['mentors'] ),
					number_format_i18n( (int) $summary['ratio'] ),
					number_format_i18n( (int) $summary['places'] )
				)
			),
			WPCPM_Settings_View::link( 'mentors-on-program', __( 'Change students per mentor', 'wpcredits-program-manager' ) ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in link().
		);

		printf(
			'<li>%s</li>',
			class_exists( 'WPCPM_People' ) && WPCPM_People::on_site()
				? esc_html__( 'Registrations in review are the students the program has not placed yet: the students waiting for a decision, and the registrations that still wait under Registrations. Interested leads are not counted.', 'wpcredits-program-manager' )
				: esc_html__( 'Registrations in review are the students the program has not placed yet: Students rows with no status, and registrations the site has not written to Airtable. Interested leads are not counted.', 'wpcredits-program-manager' )
		);

		if ( (int) $summary['estimated'] > 0 ) {
			printf(
				'<li>%s</li>',
				esc_html(
					sprintf(
						/* translators: 1: students, 2: months. */
						_n( '%1$s student has no end date and is counted for %2$s months from the start.', '%1$s students have no end date and are counted for %2$s months from the start.', (int) $summary['estimated'], 'wpcredits-program-manager' ),
						number_format_i18n( (int) $summary['estimated'] ),
						number_format_i18n( WPCPM_Cohort_Timeline::DEFAULT_MONTHS )
					)
				)
			);
		}

		if ( (int) $summary['overdue'] > 0 ) {
			printf(
				'<li>%s</li>',
				esc_html(
					sprintf(
						/* translators: %s: students. */
						_n( '%s student is still in progress after the end date and is counted this month.', '%s students are still in progress after the end date and are counted this month.', (int) $summary['overdue'], 'wpcredits-program-manager' ),
						number_format_i18n( (int) $summary['overdue'] )
					)
				)
			);
		}

		printf( '<li>%s</li>', esc_html__( 'Test institutions are left out of every number.', 'wpcredits-program-manager' ) );
	}

	/*
	 * --------------------------------------------------------------------
	 * Helpers
	 * --------------------------------------------------------------------
	 */

	/**
	 * A clean scale for a peak: the top and three or four ticks on round numbers.
	 *
	 * @param int $peak The highest value drawn.
	 * @return array{top: int, ticks: int[]}
	 */
	public static function scale( $peak ) {
		$peak = max( 1, (int) $peak );
		$step = 1;

		foreach ( array( 1, 2, 5, 10, 20, 25, 50, 100, 200, 250, 500, 1000 ) as $candidate ) {
			$step = $candidate;

			if ( $peak / $candidate <= 4 ) {
				break;
			}
		}

		$top   = (int) ( ceil( $peak / $step ) * $step );
		$top   = $top === $peak ? $top + $step : $top;
		$ticks = array();

		for ( $tick = 0; $tick <= $top; $tick += $step ) {
			$ticks[] = $tick;
		}

		return array(
			'top'   => $top,
			'ticks' => $ticks,
		);
	}

	/**
	 * A share as a percentage for a style, with a dot whatever the locale.
	 *
	 * @param int $value The part.
	 * @param int $whole The whole.
	 * @return string
	 */
	private static function pct( $value, $whole ) {
		if ( (int) $whole < 1 ) {
			return '0';
		}

		return rtrim( rtrim( sprintf( '%.2F', min( 100, max( 0, 100 * (int) $value / (int) $whole ) ) ), '0' ), '.' );
	}

	/**
	 * A balance in words: free places, exactly full, or short.
	 *
	 * @param int $balance Places minus students.
	 * @return string
	 */
	private static function balance_words( $balance ) {
		if ( 0 === (int) $balance ) {
			return __( 'full', 'wpcredits-program-manager' );
		}

		if ( $balance > 0 ) {
			/* translators: %s: free places. */
			return sprintf( __( '%s free', 'wpcredits-program-manager' ), number_format_i18n( (int) $balance ) );
		}

		/* translators: %s: places short. */
		return sprintf( __( '%s short', 'wpcredits-program-manager' ), number_format_i18n( - (int) $balance ) );
	}

	/**
	 * A state in one word.
	 *
	 * @param string $state A STATE_* value.
	 * @return string
	 */
	private static function state_word( $state ) {
		if ( WPCPM_Cohort_Timeline::STATE_SHORT === $state ) {
			return __( 'Short', 'wpcredits-program-manager' );
		}

		if ( WPCPM_Cohort_Timeline::STATE_TIGHT === $state ) {
			return __( 'Tight', 'wpcredits-program-manager' );
		}

		return __( 'Covered', 'wpcredits-program-manager' );
	}

	/**
	 * A state's tone as the parts' tag draws it (design 2.2): short is red, as today's mark of it is, and as the four
	 * figures above, which keep today's tiles, still draw it; tight is the warning, amber; covered is all well, green.
	 *
	 * @param string $state A STATE_* value.
	 * @return string
	 */
	private static function tone( $state ) {
		if ( WPCPM_Cohort_Timeline::STATE_SHORT === $state ) {
			return 'red';
		}

		return WPCPM_Cohort_Timeline::STATE_TIGHT === $state ? 'amber' : 'green';
	}

	/**
	 * The state's icon: a check, a clock for tight, an exclamation for short. Decorative: the word
	 * beside it always says the state.
	 *
	 * @param string $state A STATE_* value.
	 * @param int    $size  Pixels.
	 * @return string Fixed markup.
	 */
	private static function icon( $state, $size = 20 ) {
		$paths = array(
			WPCPM_Cohort_Timeline::STATE_OK    => '<circle cx="12" cy="12" r="9"/><path d="m8 12.5 2.7 2.7L16.5 9.5"/>',
			WPCPM_Cohort_Timeline::STATE_TIGHT => '<circle cx="12" cy="12" r="9"/><path d="M12 7.5V12l3 2"/>',
			WPCPM_Cohort_Timeline::STATE_SHORT => '<path d="M12 3.5 21.5 20h-19z"/><path d="M12 10v4.5M12 17v.5"/>',
		);
		$path  = isset( $paths[ $state ] ) ? $paths[ $state ] : $paths[ WPCPM_Cohort_Timeline::STATE_OK ];

		return sprintf(
			'<svg class="wpcpm-timeline-icon" width="%1$d" height="%1$d" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">%2$s</svg>',
			(int) $size,
			$path
		);
	}

	/**
	 * A month key as "Mar", in the site's language.
	 *
	 * @param string $key `Y-m`.
	 * @return string
	 */
	private static function month_short( $key ) {
		return (string) wp_date( 'M', self::mid_month( $key ), new DateTimeZone( 'UTC' ) );
	}

	/**
	 * A month key as "March 2027", in the site's language.
	 *
	 * @param string $key `Y-m`.
	 * @return string
	 */
	public static function month_long( $key ) {
		return (string) wp_date( 'F Y', self::mid_month( $key ), new DateTimeZone( 'UTC' ) );
	}

	/**
	 * Noon on the 15th of a month, UTC: a moment no timezone moves into another month.
	 *
	 * @param string $key `Y-m`.
	 * @return int
	 */
	private static function mid_month( $key ) {
		return (int) gmmktime( 12, 0, 0, (int) substr( (string) $key, 5, 2 ), 15, (int) substr( (string) $key, 0, 4 ) );
	}
}
