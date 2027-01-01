<?php
/**
 * Overview's group Keep an eye on: one sentence for each thing that needs a look, with its number and one link to the page
 * that holds the list.
 *
 * What waits for a decision is a card over these lines (`WPCPM_Administrators_Dashboard::render_waiting()`). Nothing here
 * waits for one, so nothing here is a card: the lists stand on the pages they are about. A thing with nothing to say has no
 * line, and with no line there is no group.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the lines say, and how they are drawn.
 */
final class WPCPM_Overview_Lines {

	/** The line that has an Administrator and a country, so it stays, narrowed, when one is chosen. */
	const CHOSEN = 'quiet-students';

	/**
	 * The lines there are to draw: one with a red tag first, then in their order, about students, mentors, sponsors, and
	 * the site itself.
	 *
	 * @param array $data  What `WPCPM_Administrators_Cards::collect()` returned, narrowed by the choice, with
	 *                     `emails_codes`: how many each of those lists holds (`WPCPM_Emails_Codes_Card::counts()`), and
	 *                     `frozen`: the sentence of a freeze that holds (`WPCPM_People_Move_Card::frozen_line()`), or ''.
	 * @param array $asked `WPCPM_Work_Filter::asked()`; empty where there is no choice to make.
	 * @return array[] Each `key`, `id` (its anchor: the one its card had, where old emails lead), `words`, `href` (not
	 *                 escaped; '' where the dashboard has no page of its own), `link` (the link's words), `context` (which
	 *                 list the link is for, where its words do not say it) and `tag` (`words` and `tone`, or null).
	 */
	public static function lines( array $data, array $asked = array() ): array {
		$chosen = array() !== $asked && WPCPM_Work_Filter::chosen( $asked );
		$lines  = array( self::quiet( self::part( $data, 'quiet_students' ), $asked ) );

		if ( ! $chosen ) {
			$lines[] = self::cohorts( self::part( $data, 'cohort_timeline' ) );
			$lines[] = self::offers( count( self::part( $data, 'offers_low' ) ) );
			$lines[] = self::interests( count( self::part( $data, 'interests' ) ) );
			$lines[] = self::terms( count( self::part( $data, 'tiers_ending' ) ) );
			$frozen  = (string) ( $data['frozen'] ?? '' );
			$lines[] = self::frozen( $frozen );
			$lines[] = self::health( self::part( $data, 'health' ), self::part( $data, 'locked' ) );
			$lines[] = self::emails_codes( self::part( $data, 'emails_codes' ), '' !== $frozen );
		}

		$lines = array_filter( $lines );
		$red   = array_filter(
			$lines,
			static function ( array $line ): bool {
				return 'red' === ( $line['tag']['tone'] ?? '' );
			}
		);

		return array_values( $red + $lines );
	}

	/**
	 * How many of the lines have no Administrator and no country, so a choice takes them away.
	 *
	 * @param array[] $lines `lines()`, with nothing chosen.
	 * @return int
	 */
	public static function elsewhere( array $lines ): int {
		return count( array_diff( array_column( $lines, 'key' ), array( self::CHOSEN ) ) );
	}

	/**
	 * The lines as a list of rows: the sentence, its tag and its link, where there is an address to link to.
	 *
	 * @param array[] $lines `lines()`.
	 * @return string Escaped markup; '' for no line, so the group is not drawn.
	 */
	public static function render( array $lines ): string {
		if ( array() === $lines ) {
			return '';
		}

		$out = WPCPM_UI::list_open( array( 'facts' => 'under' ) );

		foreach ( $lines as $line ) {
			$out .= WPCPM_UI::row(
				array(
					'id'      => $line['id'],
					'name'    => $line['words'],
					'tag'     => $line['tag'],
					'actions' => '' === $line['href'] ? array() : array(
						WPCPM_UI::button(
							array(
								'label'   => $line['link'],
								'kind'    => 'quiet',
								'href'    => $line['href'],
								'context' => $line['context'],
								'side'    => 'front',
							)
						),
					),
				)
			);
		}

		return $out . WPCPM_UI::list_close();
	}

	/**
	 * The students gone quiet: how many, a test school's left out, and for how long.
	 *
	 * @param array $snapshot `WPCPM_Student_Flags::snapshot()`; empty while the setting is off.
	 * @param array $asked    The choice, which the link asks for too.
	 * @return array|null
	 */
	private static function quiet( array $snapshot, array $asked ): ?array {
		$n = WPCPM_Administrators_Cards::quiet_real( $snapshot );

		if ( $n <= 0 ) {
			return null;
		}

		$page = (string) WPCPM_Administrators_Dashboard::view_url( WPCPM_Administrators_Dashboard::VIEW_STUDENTS_QUIET );

		return self::line(
			'quiet-students',
			sprintf(
				/* translators: 1: a number of students, 2: a number of days. */
				_n( '%1$s student has been quiet for %2$s days or more.', '%1$s students have been quiet for %2$s days or more.', $n, 'wpcredits-program-manager' ),
				number_format_i18n( $n ),
				number_format_i18n( WPCPM_Student_Flags::threshold() )
			),
			'' === $page || array() === $asked ? $page : WPCPM_List_State::address( $page, WPCPM_Work_Filter::args( $asked ) ),
			__( 'Open Students gone quiet', 'wpcredits-program-manager' )
		);
	}

	/**
	 * The mentors missing for the intakes to come, or, while no month is short, the first month that is tight if the
	 * registrations in review are placed: said early, so there is time to find somebody. Never both. How many are missing
	 * is the timeline's figure Mentors to recruit.
	 *
	 * @param array $report `WPCPM_Cohort_Timeline::report()`.
	 * @return array|null
	 */
	private static function cohorts( array $report ): ?array {
		$summary = self::part( $report, 'summary' );
		$short   = (string) ( $summary['first_short'] ?? '' );
		$first   = '' !== $short ? $short : (string) ( $summary['first_tight'] ?? '' );

		if ( '' === $first || empty( $report['read'] ) || empty( $report['months'] ) ) {
			return null;
		}

		// The month and its year stay on one line.
		$month = str_replace( ' ', "\u{00A0}", (string) WPCPM_Cohort_Timeline_View::month_long( $first ) );
		$n     = max( 1, (int) ( $summary['recruit'] ?? 0 ) );

		if ( '' !== $short ) {
			$words = 1 === (int) ( $summary['short_months'] ?? 0 )
				/* translators: 1: how many more mentors, 2: the only month short of places, as "March 2027". */
				? _n( 'In %2$s there are more students than mentor places: %1$s more mentor is needed.', 'In %2$s there are more students than mentor places: %1$s more mentors are needed.', $n, 'wpcredits-program-manager' )
				/* translators: 1: how many more mentors, 2: the first month short of places, as "March 2027". */
				: _n( 'Mentors run out of places from %2$s: %1$s more mentor is needed.', 'Mentors run out of places from %2$s: %1$s more mentors are needed.', $n, 'wpcredits-program-manager' );
			$words = sprintf( $words, number_format_i18n( $n ), $month );
		} else {
			$words = 1 === (int) ( $summary['tight_months'] ?? 0 )
				/* translators: %s: the only month short of places, as "March 2027". */
				? __( 'In %s there are more students than mentor places if the registrations in review are placed.', 'wpcredits-program-manager' )
				/* translators: %s: the first month short of places, as "March 2027". */
				: __( 'Mentors run out of places from %s if the registrations in review are placed.', 'wpcredits-program-manager' );
			$words = sprintf( $words, $month );
		}

		return self::line(
			'cohort-timeline',
			$words,
			(string) WPCPM_Cohort_Timeline_View::url(),
			__( 'Open Cohort timeline', 'wpcredits-program-manager' )
		);
	}

	/**
	 * The offers with fewer codes left than their own threshold.
	 *
	 * @param int $n How many.
	 * @return array|null
	 */
	private static function offers( int $n ): ?array {
		return $n <= 0 ? null : self::sponsors_line(
			'offers-low',
			sprintf(
				/* translators: %s: a number of offers. */
				_n( '%s offer is running low on codes.', '%s offers are running low on codes.', $n, 'wpcredits-program-manager' ),
				number_format_i18n( $n )
			),
			'offers',
			__( 'Offers running low', 'wpcredits-program-manager' )
		);
	}

	/**
	 * What sponsors said lately they would like to do more of.
	 *
	 * @param int $n How many in the last 30 days.
	 * @return array|null
	 */
	private static function interests( int $n ): ?array {
		return $n <= 0 ? null : self::sponsors_line(
			'interests',
			sprintf(
				/* translators: %s: a number of interests. */
				_n( '%s new interest came from a sponsor in the last 30 days.', '%s new interests came from sponsors in the last 30 days.', $n, 'wpcredits-program-manager' ),
				number_format_i18n( $n )
			),
			'interests',
			__( 'New interests', 'wpcredits-program-manager' )
		);
	}

	/**
	 * The sponsors to talk to before their term ends.
	 *
	 * @param int $n How many end within 60 days.
	 * @return array|null
	 */
	private static function terms( int $n ): ?array {
		return $n <= 0 ? null : self::sponsors_line(
			'tiers-ending',
			sprintf(
				/* translators: %s: a number of sponsor terms. */
				_n( '%s sponsor term ends within 60 days.', '%s sponsor terms end within 60 days.', $n, 'wpcredits-program-manager' ),
				number_format_i18n( $n )
			),
			'sponsors',
			__( 'Sponsor terms ending', 'wpcredits-program-manager' )
		);
	}

	/**
	 * What is wrong with the site's own work: a task that needs a look, in the words of the card, an account the site
	 * locked today, an AI provider that does not answer, the list of who is online that is off, and a storage test that
	 * failed. One line for all of it, since one card holds it all.
	 *
	 * @param array $health What `WPCPM_Administrators_Cards::health()` returned.
	 * @param array $locked The accounts locked today.
	 * @return array|null
	 */
	private static function health( array $health, array $locked ): ?array {
		$look  = array() === $health ? array() : WPCPM_Administrators_Cards::health_look( $health );
		$shut  = WPCPM_Test_Institutions::count_real_accounts( $locked );
		$words = array();
		$tag   = null;

		if ( ! empty( $look['tasks'] ) ) {
			/* translators: %s: what needs a look, as "1 scheduled task needs a look". */
			$words[] = sprintf( __( '%s.', 'wpcredits-program-manager' ), (string) $look['state'] );

			if ( ! empty( $look['failed'] ) ) {
				$tag = array(
					'words' => __( 'Last run failed', 'wpcredits-program-manager' ),
					'tone'  => 'amber',
				);
			}
		}

		if ( $shut > 0 ) {
			$words[] = sprintf(
				/* translators: %s: a number of accounts. */
				_n( '%s institution account is locked until tomorrow.', '%s institution accounts are locked until tomorrow.', $shut, 'wpcredits-program-manager' ),
				number_format_i18n( $shut )
			);
		}

		if ( ! empty( $look['provider'] ) ) {
			$words[] = __( 'No AI provider answers, so Need help? gives no written answers.', 'wpcredits-program-manager' );
			$tag     = array(
				'words' => __( 'AI not answering', 'wpcredits-program-manager' ),
				'tone'  => 'amber',
			);
		}

		if ( ! empty( $look['online'] ) ) {
			$words[] = __( 'Administrators cannot see who is online, or who else has a record open.', 'wpcredits-program-manager' );
			$tag     = array(
				'words' => __( 'Online list is off', 'wpcredits-program-manager' ),
				'tone'  => 'amber',
			);
		}

		if ( ! empty( $look['storage'] ) ) {
			$words[] = __( 'Stored agreements can be downloaded until the web host blocks their folder.', 'wpcredits-program-manager' );
			$tag     = array(
				'words' => __( 'Storage test failed', 'wpcredits-program-manager' ),
				'tone'  => 'red',
			);
		}

		return array() === $words ? null : self::line(
			'health',
			implode( ' ', $words ),
			(string) WPCPM_Administrators_Dashboard::card_url( 'health' ),
			self::opens( WPCPM_Administrators_Cards::health_title() ),
			'',
			$tag
		);
	}

	/**
	 * The record of students and mentors, frozen for the move: nothing in it can be changed until somebody lifts the
	 * freeze, so it is said for as long as it holds.
	 *
	 * @param string $words `WPCPM_People_Move_Card::frozen_line()`.
	 * @return array|null
	 */
	private static function frozen( string $words ): ?array {
		return '' === $words ? null : self::line(
			WPCPM_People_Move_Card::CARD,
			$words,
			(string) WPCPM_Administrators_Dashboard::card_url( WPCPM_People_Move_Card::CARD ),
			self::opens( __( 'Students and mentors move', 'wpcredits-program-manager' ) ),
			'',
			WPCPM_People_Move_Card::frozen_tag()
		);
	}

	/**
	 * The emails and the certificate codes somebody has to check, on the anchor of the card they were a part of, unless
	 * the line of the freeze is on it.
	 *
	 * @param array $counts How many each list holds (`WPCPM_Emails_Codes_Card::counts()`).
	 * @param bool  $frozen Whether the freeze has a line.
	 * @return array|null
	 */
	private static function emails_codes( array $counts, bool $frozen ): ?array {
		$words = WPCPM_Emails_Codes_Card::words( $counts );

		if ( '' === $words ) {
			return null;
		}

		$line = self::line(
			WPCPM_Emails_Codes_Card::CARD,
			$words,
			(string) WPCPM_Administrators_Dashboard::card_url( WPCPM_Emails_Codes_Card::CARD ),
			self::opens( WPCPM_Emails_Codes_Card::title() )
		);

		return $frozen ? $line : array_merge( $line, array( 'id' => 'wpcpm-people-move' ) );
	}

	/**
	 * A line about sponsors: to the page that holds its list, or to the tab of the Sponsors screen until that screen has
	 * moved.
	 *
	 * @param string $key   The line's key, its card's on the page.
	 * @param string $words The sentence.
	 * @param string $tab   The tab of the Sponsors screen that holds the list.
	 * @param string $title The list's name.
	 * @return array
	 */
	private static function sponsors_line( string $key, string $words, string $tab, string $title ): array {
		if ( ! WPCPM_Admin_Redirects::sponsors_moved() ) {
			return self::line( $key, $words, WPCPM_Admin_Redirects::sponsors( $tab ), __( 'Open on the Sponsors screen', 'wpcredits-program-manager' ), $title );
		}

		// The offers' page marks each that runs low; the other two lists are cards under the companies.
		return 'offers' === $tab
			? self::line( $key, $words, WPCPM_Admin_Redirects::sponsors( $tab ), __( 'Open Offers and codes', 'wpcredits-program-manager' ) )
			: self::line( $key, $words, (string) WPCPM_Administrators_Dashboard::card_url( $key ), self::opens( $title ) );
	}

	/**
	 * The words of a link to a card, which name it: a page holds several, so the page's name would not say which.
	 *
	 * @param string $title The card's title.
	 * @return string
	 */
	private static function opens( string $title ): string {
		/* translators: %s: the title of a card on another page, as "New interests" or "Emails and codes to check". */
		return sprintf( __( 'Open %s', 'wpcredits-program-manager' ), $title );
	}

	/**
	 * One line.
	 *
	 * @param string     $key   Its key.
	 * @param string     $words The sentence.
	 * @param string     $href  The page that holds the list, or ''.
	 * @param string     $link  The link's words.
	 * @param string     $title The list's name, said after the link's words to a screen reader; '' where they name it.
	 * @param array|null $tag   `words` and `tone`.
	 * @return array
	 */
	private static function line( string $key, string $words, string $href, string $link, string $title = '', ?array $tag = null ): array {
		return array(
			'key'     => $key,
			'id'      => 'wpcpm-' . $key,
			'words'   => $words,
			'href'    => $href,
			'link'    => $link,
			/* translators: %s: the name of a list, as "New interests". */
			'context' => '' === $title ? '' : sprintf( __( 'for %s', 'wpcredits-program-manager' ), $title ),
			'tag'     => $tag,
		);
	}

	/**
	 * A part of some data as an array: what is not there holds nothing.
	 *
	 * @param array  $data The data.
	 * @param string $key  The part.
	 * @return array
	 */
	private static function part( array $data, string $key ): array {
		return isset( $data[ $key ] ) && is_array( $data[ $key ] ) ? $data[ $key ] : array();
	}
}
