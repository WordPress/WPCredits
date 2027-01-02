<?php
/**
 * Rows of Site checks, beside the scheduled tasks and the storage test: whether the AI provider answers, how the daily check
 * of the mentors' course ended and, while they are switched on, how the community events were read.
 *
 * All are read from what the site already knows. The provider is never asked here (`WPCPM_AI_Call::known_state()`): the
 * card is read with every page of the Administrator Dashboard, and a provider that is slow would hold them all up. The
 * daily check is told from the record of the daily runs alone (`WPCPM_Mentor_Checker_Runner::daily()`).
 *
 * `WPCPM_Administrators_Cards` draws the rows in its table, and counts the ones that need a look on the card and on
 * **Overview**.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The AI provider, the daily mentor check and the community events, as Site checks tells them.
 */
final class WPCPM_Site_Checks {

	/** For how long no daily run may have ended well: a day, and half of one for a run that is late. */
	const LATE = 36 * HOUR_IN_SECONDS;

	/** What is no fault of the provider: it answers, nothing is known now, or Need help? is off. */
	const PROVIDER_FINE = array( 'ready', '', 'off' );

	/**
	 * What the rows are made of. The community events have one only while they are switched on.
	 *
	 * @return array{provider: array{state: string, at: int, tutor: bool}, mentors: array{on: bool, next: int, since: int, started: int, read: int, ok: int, failed: int, why: string}, events?: array}
	 *               `events` is `WPCPM_Community_Events::record()` with `next`, when the next reading is.
	 */
	public static function read(): array {
		// The AI Mentor answers nobody either while Need help? is off, so nothing asks the provider then.
		$state = WPCPM_Handbook::is_enabled() ? WPCPM_AI_Call::known_state() : 'off';
		$check = in_array( $state, array( 'off', 'not_set_up', '' ), true ) ? null : WPCPM_AI_Call::check();

		$events = WPCPM_Community_Events::on()
			? array( 'events' => array( 'next' => (int) wp_next_scheduled( WPCPM_Community_Events::HOOK ) ) + WPCPM_Community_Events::record() )
			: array();

		return array(
			'provider' => array(
				'state' => $state,
				'at'    => null === $check ? 0 : (int) $check['at'],
				'tutor' => WPCPM_Tutor::switched_on(),
			),
			'mentors'  => array(
				'on'   => ! empty( WPCPM_Mentor_Checker::config()['cron_enabled'] ),
				'next' => WPCPM_Mentor_Checker_Runner::next_daily(),
			) + WPCPM_Mentor_Checker_Runner::daily(),
		) + $events;
	}

	/**
	 * Which of them needs a look.
	 *
	 * @param array $checks What `read()` returned; an empty array needs none.
	 * @return array{provider: bool, mentors: bool, failed: bool, events: bool} The provider, the daily check, whether the
	 *               daily check's last run failed, and the community events.
	 */
	public static function looks( array $checks ): array {
		$daily  = (array) ( $checks['mentors'] ?? array() );
		$failed = ! empty( $daily['on'] ) && self::failed( $daily );

		return array(
			'provider' => isset( $checks['provider'] ) && ! in_array( $checks['provider']['state'], self::PROVIDER_FINE, true ) && ! self::does_without( $checks['provider'] ),
			'mentors'  => $failed || ( ! empty( $daily['on'] ) && self::late( $daily ) ),
			'failed'   => $failed,
			'events'   => ! empty( $checks['events']['late'] ),
		);
	}

	/**
	 * The rows, for the card's table.
	 *
	 * @param array $checks What `read()` returned; an empty array gives no row.
	 * @return array<string, array{name: string, sub: string, state: string, last: int, ok: int, next: int, error: string, href: string}>
	 *               Each row's name and a line under it; its state, escaped markup; when it last ran, and when it last ended
	 *               well where that was another run, 0 for not on record; when it runs next; what went wrong; and where its
	 *               Open leads.
	 */
	public static function rows( array $checks ): array {
		return array() === $checks ? array() : array(
			'provider' => self::provider( $checks['provider'] ),
			'mentors'  => self::daily( $checks['mentors'] ),
		) + ( isset( $checks['events'] ) ? array( 'events' => self::events( $checks['events'] ) ) : array() );
	}

	/**
	 * The AI provider's row, with the two names **How answers are made** has for it, and its words for each state.
	 *
	 * @param array $provider `read()`'s `provider`.
	 * @return array
	 */
	private static function provider( array $provider ): array {
		if ( 'off' === $provider['state'] ) {
			$state = esc_html__( 'Not used: Need help? is off', 'wpcredits-program-manager' );
		} elseif ( '' === $provider['state'] ) {
			$state = esc_html__( 'Not known now', 'wpcredits-program-manager' ) . WPCPM_UI::cell_sub( __( 'The site asks when you open it.', 'wpcredits-program-manager' ) );
		} elseif ( self::does_without( $provider ) ) {
			// No tag: a red No would say that something is wrong.
			$state = esc_html__( 'None is set up', 'wpcredits-program-manager' ) . WPCPM_UI::cell_sub( __( 'Need help? gives no written answers, and nobody gets the AI Mentor.', 'wpcredits-program-manager' ) );
		} else {
			$state = WPCPM_Help_Folds::answer_state( (string) $provider['state'] );

			if ( 'not_set_up' === $provider['state'] ) {
				$state .= WPCPM_UI::cell_sub( __( 'The AI Mentor is on, but nobody gets it.', 'wpcredits-program-manager' ) );
			}
		}

		return array(
			'name'  => __( 'AI provider', 'wpcredits-program-manager' ),
			'sub'   => __( 'Does it answer?', 'wpcredits-program-manager' ),
			'state' => $state,
			'last'  => (int) $provider['at'],
			'ok'    => 0,
			'next'  => 0,
			'error' => '',
			// Opening the card asks the provider when nothing is kept (`WPCPM_Help_Folds::answers_said()`).
			'href'  => WPCPM_Settings_View::card_url( 'answer-models' ),
		);
	}

	/**
	 * Whether the site has no provider and misses none: none is set up, and **AI Mentor is on** is not ticked. Need help?
	 * works without one, with the guides' own parts for an answer; the AI Mentor does not, so while it is on a site with
	 * none, a key that got lost among them, needs a look.
	 *
	 * @param array $provider `read()`'s `provider`.
	 * @return bool
	 */
	private static function does_without( array $provider ): bool {
		return 'not_set_up' === $provider['state'] && ! $provider['tutor'];
	}

	/**
	 * The daily mentor check's row. A run that has begun and not ended is at work or, until the longest time one can take
	 * is over (`WPCPM_Mentor_Checker_Runner::LONGEST`), may have died: the row says what is known, and is no fault yet.
	 * What the run before it left at fault stays until this one ends.
	 *
	 * @param array $daily `read()`'s `mentors`.
	 * @return array
	 */
	private static function daily( array $daily ): array {
		$failed = $daily['on'] && self::failed( $daily );
		$late   = $daily['on'] && self::late( $daily );
		$last   = max( $daily['ok'], $daily['failed'] );

		if ( ! $daily['on'] ) {
			$state = esc_html__( 'Switched off', 'wpcredits-program-manager' );
		} elseif ( $failed || $late ) {
			$state = WPCPM_UI::tag( __( 'Needs a look', 'wpcredits-program-manager' ), 'amber' );
		} elseif ( $daily['started'] > $last ) {
			$state = esc_html__( 'Started, not ended yet', 'wpcredits-program-manager' );
			$last  = $daily['started'];
		} elseif ( 0 === $last ) {
			$state = esc_html__( 'No run on record yet', 'wpcredits-program-manager' );
		} elseif ( $last < $daily['since'] ) {
			// Switched on again since its last run.
			$state = esc_html__( 'Waiting for its next run', 'wpcredits-program-manager' );
		} else {
			$state = WPCPM_UI::tag( __( 'Works', 'wpcredits-program-manager' ), 'green' );
		}

		if ( $late ) {
			$hours  = (int) ( self::LATE / HOUR_IN_SECONDS );
			$state .= WPCPM_UI::cell_sub(
				sprintf(
					/* translators: %s: a number of hours. */
					_n( 'No run has ended well for %s hour.', 'No run has ended well for %s hours.', $hours, 'wpcredits-program-manager' ),
					number_format_i18n( $hours )
				)
			);
		}

		return array(
			'name'  => __( 'Daily mentor check', 'wpcredits-program-manager' ),
			'sub'   => '',
			'state' => $state,
			'last'  => $last,
			'ok'    => $failed ? $daily['ok'] : 0,
			'next'  => $daily['next'],
			'error' => $failed ? self::why( $daily['why'] ) : '',
			'href'  => WPCPM_Mentor_Checker_Cards::page_url(),
		);
	}

	/**
	 * The community events' row: when the lists were last asked for, and which of them, a country's, that of the WordCamps or
	 * that of the WordPress groups, has had no good answer. One that gives none is asked again at the next reading, and is a
	 * fault only after two days: then it counts whether the last reading came to it or not, for a reading stops after a few
	 * failures.
	 *
	 * @param array $events `read()`'s `events`.
	 * @return array
	 */
	private static function events( array $events ): array {
		$lists  = $events['countries'] + array(
			'camps'  => $events['camps'],
			'groups' => $events['groups'],
		);
		$failed = array_values(
			array_filter(
				$lists,
				static function ( array $one ) use ( $events ): bool {
					return $one['failed'] || ( $one['late'] && $events['tried'] > 0 );
				}
			)
		);
		$days   = (int) ( WPCPM_Community_Events::LATE / DAY_IN_SECONDS );
		$error  = '';

		if ( $events['late'] ) {
			$state = WPCPM_UI::tag( __( 'Needs a look', 'wpcredits-program-manager' ), 'amber' ) . WPCPM_UI::cell_sub(
				sprintf(
					$events['stopped']
						/* translators: %s: a number of days. */
						? _n( 'No reading for %s day.', 'No reading for %s days.', $days, 'wpcredits-program-manager' )
						/* translators: %s: a number of days. */
						: _n( 'No good answer for %s day.', 'No good answer for %s days.', $days, 'wpcredits-program-manager' ),
					number_format_i18n( $days )
				)
			);
		} elseif ( 0 === $events['tried'] ) {
			$state = esc_html__( 'Not read yet', 'wpcredits-program-manager' );
		} elseif ( array() !== $failed ) {
			$state = esc_html__( 'Tries again at its next run', 'wpcredits-program-manager' );
		} else {
			$state = WPCPM_UI::tag( __( 'Works', 'wpcredits-program-manager' ), 'green' );
		}

		if ( 1 === count( $failed ) ) {
			/* translators: %s: a country, "WordCamps" or "WordPress groups". */
			$error = sprintf( __( 'No good answer for %s.', 'wpcredits-program-manager' ), $failed[0]['name'] );
		} elseif ( array() !== $failed ) {
			/* translators: %s: a number of lists, two or more. */
			$error = sprintf( _n( 'No good answer for %s list.', 'No good answer for %s lists.', count( $failed ), 'wpcredits-program-manager' ), number_format_i18n( count( $failed ) ) );
		}

		return array(
			'name'  => __( 'WordPress community events', 'wpcredits-program-manager' ),
			'sub'   => '',
			'state' => $state,
			'last'  => $events['tried'],
			// The last time every list had been read well. The groups' is read once a day, so its time counts only when it failed.
			'ok'    => array() === $failed ? 0 : (int) min( array_column( $failed, 'at' ) ),
			'next'  => $events['next'],
			'error' => $error,
			'href'  => WPCPM_Settings_View::card_url( 'community-events' ),
		);
	}

	/**
	 * Whether the last daily run failed.
	 *
	 * @param array $daily `read()`'s `mentors`.
	 * @return bool
	 */
	private static function failed( array $daily ): bool {
		return $daily['failed'] > $daily['ok'];
	}

	/**
	 * Whether no daily run ended well for `LATE`, counted from when the runs are kept at the earliest: so neither the first
	 * day after the update nor the days the check was off count.
	 *
	 * @param array $daily `read()`'s `mentors`.
	 * @return bool
	 */
	private static function late( array $daily ): bool {
		return $daily['since'] > 0 && max( $daily['ok'], $daily['since'] ) < time() - self::LATE;
	}

	/**
	 * Why a daily run failed, in a sentence of this site's own: the record holds a word (`WPCPM_Mentor_Checker_Runner::why_failed()`),
	 * so no address and no name of what a service answered is ever printed.
	 *
	 * @param string $why The word kept.
	 * @return string
	 */
	private static function why( string $why ): string {
		switch ( $why ) {
			case 'profiles':
				return __( 'No profile on WordPress.org could be read.', 'wpcredits-program-manager' );
			case 'most':
				return __( 'Most profiles on WordPress.org could not be read.', 'wpcredits-program-manager' );
			case 'mentors':
				return __( 'The list of mentors could not be read.', 'wpcredits-program-manager' );
			case 'stopped':
				return __( 'It stopped before everyone was read.', 'wpcredits-program-manager' );
			default:
				return __( 'It ended with an error.', 'wpcredits-program-manager' );
		}
	}
}
