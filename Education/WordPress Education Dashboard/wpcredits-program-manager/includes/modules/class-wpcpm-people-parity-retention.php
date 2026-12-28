<?php
/**
 * Students and mentors off Airtable - the saved comparison of the move (`WPCPM_People_Parity`), deleted by the site
 * itself once the 30 days after the switch end (the owner's decision of 16 December 2026).
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keeps the saved comparison while Airtable is frozen and the way back is open, and deletes it once.
 *
 * - **When.** The switch's sitting finished (its eighth step, `open`, stamped), `DAYS` days have passed since that
 *   stamp, and the site keeps the record (`WPCPM_People::on_site()`). A way back sets the sitting aside, its stamps and
 *   this class's record with it (`WPCPM_People_Switch::earlier()`), so an earlier sitting starts nothing and a later
 *   one counts its own days from its own eighth step.
 * - **How.** A daily event (`CRON`), booked by the switch when it stamps the eighth step, and on `init` whenever the
 *   site keeps the record and none is booked. Each run asks again, so a missed run deletes at the next one. Under the
 *   switch's lock and then the fill's, the order of the privacy tools' erasure of the comparison, released in a
 *   `finally`, it writes the counts into the switch's record and then deletes the comparison's option, and nothing
 *   else. Run again, it finds its record and the option gone, and does nothing. The event stays booked while the site
 *   keeps the record; a run that finds the setting off clears it.
 * - **Never written back.** Once the switch's record holds the deletion, `WPCPM_People_Parity::save()` asks
 *   `deleted()` and refuses, so a fill still running in the frozen days cannot put the comparison back.
 * - **Counts kept.** The switch's first step keeps the comparing fill's own facts (complete, changed, new, gone,
 *   seconds, since, began), not the comparison's counts, so this class keeps those: under the key `KEY` of the
 *   switch's record, the deletion's time, the comparison's `built` time and its counts as `read()` puts them together,
 *   numbers only, each under a count's own lowercase key. No name, address, username, key of a person or answer.
 */
final class WPCPM_People_Parity_Retention {

	/**
	 * The days the comparison is kept after the switch's eighth step. The design's way back (section 8.9): "Airtable
	 * is frozen, not deleted, for 30 days after the switch, and the syncs' code stays for those 30 days". The owner
	 * decided on 16 December 2026 that the comparison is kept for those days, and deleted when they end.
	 */
	const DAYS = 30;

	/** The daily event that asks whether the comparison is due to go. */
	const CRON = 'wpcpm_people_parity_delete';

	/** The key of the switch's record that holds the deletion: `deleted`, `built` and `counts`. */
	const KEY = 'parity';

	/** The switch's record (`WPCPM_People_Switch::OPT_STEPS`), named here as the privacy tools name it. */
	private const STEPS = 'wpcpm_people_switch_steps';

	/** The step whose stamp the days count from: the switch's last, `open`. */
	private const OPEN = 8;

	/**
	 * The locks a deletion takes, in this order, as the privacy tools' erasure of the comparison takes them: the
	 * switch's (`WPCPM_People_Switch::LOCK`), then the fill's (`WPCPM_People_Fill::LOCK`).
	 */
	private const LOCKS = array( 'wpcpm_people_switch', 'wpcpm_people_fill' );

	/** Each lock's lifetime, in seconds, as the erasure's. */
	private const LOCK_TTL = 120;

	/**
	 * The daily event's listener, and its booking on `init`.
	 */
	public static function init(): void {
		add_action( self::CRON, array( __CLASS__, 'daily' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
	}

	/**
	 * The daily event's listener: `run()`, whose answer is for whoever calls it by hand and is not an action's to give.
	 */
	public static function daily(): void {
		self::run();
	}

	/**
	 * Book the daily event when the site keeps the record and none is booked: a site that took the switch before this
	 * class shipped has its eighth step stamped and no event. Two reads of autoloaded rows, the settings and the cron.
	 */
	public static function schedule(): void {
		if ( WPCPM_People::on_site() ) {
			self::book();
		}
	}

	/**
	 * Book the daily event, once: called by the switch when it stamps its eighth step.
	 */
	public static function book(): void {
		if ( false === wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
	}

	/**
	 * When the comparison was deleted, for the sitting the switch's record holds now, while the site keeps the record.
	 * While it does not (a way back cut short, or the setting turned off outside the switch), the site reads Airtable
	 * again: the deletion holds nothing back and nothing says it, so `save()` saves and the card reads as before the
	 * switch. Turned on again in the same sitting, the deletion holds again, and the next daily run deletes what was
	 * saved meanwhile.
	 *
	 * @param bool $fresh Whether to read the setting and the switch's record past this request's copies, as `save()`
	 *                    does: a fill that read them early in a long run must not write the comparison back.
	 * @return int A Unix time; 0 while it was not deleted, and while the site does not keep the record.
	 */
	public static function deleted( $fresh = false ): int {
		if ( $fresh && class_exists( 'WPCPM_Settings' ) ) {
			self::forget( WPCPM_Settings::OPT_NAME );
		}

		if ( ! class_exists( 'WPCPM_People' ) || ! WPCPM_People::on_site() ) {
			return 0;
		}

		$steps = $fresh ? self::fresh( self::STEPS, array() ) : get_option( self::STEPS, array() );

		return is_array( $steps ) && isset( $steps[ self::KEY ] ) && is_array( $steps[ self::KEY ] ) && isset( $steps[ self::KEY ]['deleted'] ) ? max( 0, (int) $steps[ self::KEY ]['deleted'] ) : 0;
	}

	/**
	 * What the switch's record kept of the comparison when it was deleted: the deletion's time, the comparison's built
	 * time and its counts, numbers only; array() while it was not deleted.
	 *
	 * @return array
	 */
	public static function kept(): array {
		if ( self::deleted() <= 0 ) {
			return array();
		}

		$kept = (array) get_option( self::STEPS, array() )[ self::KEY ];

		return array(
			'deleted' => self::deleted(),
			'built'   => isset( $kept['built'] ) ? max( 0, (int) $kept['built'] ) : 0,
			'counts'  => isset( $kept['counts'] ) && is_array( $kept['counts'] ) ? $kept['counts'] : array(),
		);
	}

	/**
	 * The sentence a command says once the comparison was deleted, with the time in UTC as the comparison's own lines
	 * write one; '' while it was not deleted.
	 *
	 * @return string
	 */
	public static function sentence(): string {
		$at = self::deleted();

		if ( $at <= 0 ) {
			return '';
		}

		/* translators: %s: when the comparison was deleted, as "Monday 25 January 2027, 03:10 UTC". */
		return sprintf( __( 'The saved comparison was deleted on %s, once 30 days had passed since the switch, as planned.', 'wpcredits-program-manager' ), gmdate( 'l j F Y, H:i', $at ) . ' UTC' );
	}

	/**
	 * The daily event: delete the comparison once it is due, its counts kept first.
	 *
	 * @return string What was done: `off` (the setting is off, the event cleared), `not_due`, `done` (deleted
	 *                before), `busy` (a lock refused), `unwritten` (the counts could not be kept, so nothing was
	 *                deleted), `undeleted` (the counts kept, the delete refused: the next daily run deletes it) or
	 *                `deleted`.
	 */
	public static function run(): string {
		if ( ! WPCPM_People::on_site() ) {
			// The record went back to Airtable: a later sitting books its own event at its eighth step.
			wp_clear_scheduled_hook( self::CRON );

			return 'off';
		}

		$steps = get_option( self::STEPS, array() );
		$steps = is_array( $steps ) ? $steps : array();

		if ( ! self::due( $steps ) ) {
			return 'not_due';
		}

		if ( self::deleted() > 0 && ! self::held( WPCPM_People_Parity::OPT ) ) {
			return 'done';
		}

		$held = array();

		try {
			foreach ( self::LOCKS as $lock ) {
				$token = (string) WPCPM_Lock::take( $lock, self::LOCK_TTL );

				if ( '' === $token ) {
					return 'busy';
				}

				$held[ $lock ] = $token;
			}

			// Read again under the locks, past this request's copies: a way back, a fill or an erasure may have
			// written since the first reading, and each of them writes only under one of these locks.
			$steps = self::fresh( self::STEPS, array() );
			$steps = is_array( $steps ) ? $steps : array();

			self::forget( WPCPM_Settings::OPT_NAME );

			if ( ! WPCPM_People::on_site() || ! self::due( $steps ) ) {
				return 'not_due';
			}

			$there = self::held( WPCPM_People_Parity::OPT );

			if ( ! isset( $steps[ self::KEY ]['deleted'] ) ) {
				// `held()` let go of the request's copy, so `read()` reads the row as the table holds it.
				$report = $there ? WPCPM_People_Parity::read() : array();

				$steps[ self::KEY ] = array(
					'deleted' => time(),
					'built'   => isset( $report['built'] ) ? max( 0, (int) $report['built'] ) : 0,
					'counts'  => isset( $report['counts'] ) && is_array( $report['counts'] ) ? self::counts( $report['counts'] ) : array(),
				);

				// Core answers false for a value the option already holds as well as for a refused write.
				if ( ! ( update_option( self::STEPS, $steps, false ) || get_option( self::STEPS ) === $steps ) ) {
					return 'unwritten';
				}
			} elseif ( ! $there ) {
				return 'done';
			}

			// Held under the locks, so a false answer is a refused delete: the counts stay kept, the next day retries.
			if ( $there && ! delete_option( WPCPM_People_Parity::OPT ) ) {
				return 'undeleted';
			}

			return 'deleted';
		} finally {
			foreach ( array_reverse( $held, true ) as $lock => $token ) {
				WPCPM_Lock::release( $lock, $token );
			}
		}
	}

	/**
	 * Whether the days have passed since the switch's eighth step, in the sitting the record holds now.
	 *
	 * @param array $steps The switch's record.
	 * @return bool
	 */
	private static function due( array $steps ): bool {
		$at = isset( $steps[ self::OPEN ] ) && is_array( $steps[ self::OPEN ] ) && isset( $steps[ self::OPEN ]['at'] ) ? (int) $steps[ self::OPEN ]['at'] : 0;

		return $at > 0 && time() >= $at + self::DAYS * DAY_IN_SECONDS;
	}

	/**
	 * The counts with nothing in them but numbers: each key a count's own lowercase name, each value a whole number
	 * or a map of them. A value under any other key, or of any other kind, is left out, so no name, address,
	 * username, person's key or answer can be kept, whatever a stored report holds.
	 *
	 * @param array $counts The counts, as `WPCPM_People_Parity::read()` puts them together.
	 * @param int   $depth  How deep the map is so far.
	 * @return array
	 */
	private static function counts( array $counts, $depth = 0 ): array {
		$out = array();

		foreach ( $counts as $key => $value ) {
			if ( ! is_string( $key ) || 1 !== preg_match( '/^[a-z][a-z0-9_]{0,63}$/', $key ) ) {
				continue;
			}

			if ( is_int( $value ) || ( is_float( $value ) && is_finite( $value ) ) ) {
				$out[ $key ] = (int) $value;
			} elseif ( is_array( $value ) && $depth < 3 ) {
				$out[ $key ] = self::counts( $value, $depth + 1 );
			}
		}

		return $out;
	}

	/**
	 * Whether an option is in the table, read past this request's copies.
	 *
	 * @param string $name The option.
	 * @return bool
	 */
	private static function held( $name ): bool {
		$absent = new stdClass();

		return self::fresh( $name, $absent ) !== $absent;
	}

	/**
	 * An option read from the table, past every copy this request holds, as the privacy tools read one.
	 *
	 * @param string $name     The option.
	 * @param mixed  $fallback What an absent option answers.
	 * @return mixed
	 */
	private static function fresh( $name, $fallback ) {
		self::forget( $name );

		return get_option( $name, $fallback );
	}

	/**
	 * Let go of this request's copies of an option: its own entry in the object cache, and each of WordPress's lists
	 * of options known absent and of options loaded at the start that names it. Its next read goes to the table.
	 *
	 * A list that names the option is dropped whole, and WordPress builds it from the table again on later reads. It is
	 * never written back with the name taken out: another request may change another option between the read of the
	 * list and that write, and the write would put that option's older value, or its absence, back.
	 *
	 * @param string $name The option.
	 */
	private static function forget( $name ): void {
		if ( ! function_exists( 'wp_cache_delete' ) ) {
			return;
		}

		wp_cache_delete( $name, 'options' );

		foreach ( array( 'notoptions', 'alloptions' ) as $list ) {
			$cached = wp_cache_get( $list, 'options', true );

			if ( is_array( $cached ) && array_key_exists( $name, $cached ) ) {
				wp_cache_delete( $list, 'options' );
			}
		}
	}
}
