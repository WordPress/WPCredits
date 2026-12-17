<?php
/**
 * Students and mentors off Airtable - the freeze of the students' and mentors' record for the move (design 8.2,
 * decision 32): what holds it, how it starts and ends, and the sentences people read while it holds.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The freeze, kept in one option (`OPT`: `since`, `until`, `by`, `moved`), set by `wp wpcredits people_freeze on` and
 * ended by `people_freeze off`, by the switch's last step or by its abandon.
 *
 * - **It never lifts by itself.** `holds()` is the option alone: the until time is what people are told, and nothing
 *   compares it with now.
 * - **It never begins over a sync in flight**: a run that started before it could not finish while it holds, and the
 *   switch would then wait for it for good. So `on()` refuses while either sync runs, and starts or cancels neither.
 * - **Its until time moves once**, by 30 minutes at most either way, and a move writes no history row: the history
 *   keeps the freeze's beginning and its end.
 * - **Each beginning and end is in the history** (`people_frozen`, on the program); a refused row undoes the write.
 * - **A time is written so nobody reads it on the wrong clock**: in UTC, said so; and where the account chose a zone of
 *   its own, its time first, the zone named, then the UTC time.
 *
 * Every writer of a student's or a mentor's row asks `holds()` first and answers `refusal()`; a loop that writes one
 * record after another asks `holds_fresh()` before each.
 */
final class WPCPM_People_Freeze {

	/** The freeze's option: since, until, by, moved. */
	const OPT = 'wpcpm_people_freeze';

	/** The most an until time moves, in seconds, either way; it moves once. */
	const MOVE_MAX = 1800;

	/**
	 * The furthest a freeze's until time may be from now, in seconds: a sitting is hours, and the sentences print no
	 * year, so a mistyped year or day would otherwise be taken and only its weekday would give it away. Two days, written
	 * in seconds: PHP works out a class's constants the first time one of its static properties is read, and the
	 * processes that load this class without WordPress's time constants read `$seen_fresh` through `holds()`.
	 */
	const UNTIL_MAX = 172800;

	/** The ways a freeze ends: the command, the switch's last step, the switch's abandon, the way back before that step. */
	private const WHYS = array( 'command', 'switch', 'abandon', 'back' );

	/**
	 * The clock, for a suite that holds the time still (PHP cannot stand in for `time()`): a callable answering a Unix
	 * time, or null for `time()`.
	 *
	 * @var callable|null
	 */
	public static $clock = null;

	/**
	 * The freeze as its row held it when `holds_fresh()` last found the record frozen in this request, or null: a freeze
	 * ends only when somebody lifts it, and a request is short, so once seen afresh it is believed for the rest of the
	 * request. Held in memory only; nothing a later request sees.
	 *
	 * @var array|null
	 */
	private static $seen_fresh = null;

	/**
	 * Whether the record is frozen: the option is there with its beginning, or this request found it so through
	 * `holds_fresh()`. The until time is never compared with now, so a freeze past its until time still holds until it
	 * is ended.
	 *
	 * @return bool
	 */
	public static function holds(): bool {
		return null !== self::stored();
	}

	/**
	 * The freeze's value as this request knows it: its own copy of the option when that holds a freeze, else the freeze
	 * `holds_fresh()` found in this request.
	 *
	 * @return array|null Null when not frozen.
	 */
	private static function stored() {
		$stored = get_option( self::OPT );

		if ( self::frozen_in( $stored ) ) {
			return $stored;
		}

		return self::$seen_fresh;
	}

	/**
	 * Whether the record is frozen, read from the freeze's row in the options table itself: a request that read the
	 * option before the freeze began is otherwise told "not frozen" for as long as it runs. One query each time; it
	 * touches no cache and no list a request keeps or shares. A freeze it finds is kept for the rest of the request, in
	 * memory only, so `holds()`, `state()` and every sentence answer from it after: the request can say why it stopped.
	 * A read of no freeze lets go of what was kept; a read that failed keeps nothing and changes nothing kept.
	 *
	 * A page, and a single save, ask `holds()`: every page asks it many times.
	 * A loop that writes one record after another, in one request, asks `holds_fresh()` before each record.
	 * So a run that lasts minutes stops at the first record after the freeze began.
	 *
	 * A read that fails (the database answers nothing and reports an error) answers "frozen": a loop is about to write,
	 * and stopping costs one run's delay, where writing past a freeze loses a record. An absent row answers "not frozen".
	 *
	 * @return bool
	 */
	public static function holds_fresh(): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the row itself, past every copy.
		$stored = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::OPT ) );

		// No row: absent with no error is "not frozen"; a read that failed (a lock wait, a timeout) is "frozen".
		if ( null === $stored ) {
			if ( ! empty( $wpdb->last_error ) ) {
				return true;
			}

			self::$seen_fresh = null;

			return false;
		}

		$stored           = maybe_unserialize( $stored );
		self::$seen_fresh = self::frozen_in( $stored ) ? $stored : null;

		return null !== self::$seen_fresh;
	}

	/**
	 * The test `holds()` and `holds_fresh()` make of what they read: a freeze with its beginning.
	 *
	 * @param mixed $stored The option's value.
	 * @return bool
	 */
	private static function frozen_in( $stored ) {
		return is_array( $stored ) && ! empty( $stored['since'] );
	}

	/**
	 * The freeze as stored.
	 *
	 * @return array{since?: int, until?: int, by?: int, moved?: int} array() when not frozen.
	 */
	public static function state(): array {
		$stored = self::stored();

		if ( null === $stored ) {
			return array();
		}

		return array(
			'since' => isset( $stored['since'] ) ? (int) $stored['since'] : 0,
			'until' => isset( $stored['until'] ) ? (int) $stored['until'] : 0,
			'by'    => isset( $stored['by'] ) ? (int) $stored['by'] : 0,
			'moved' => empty( $stored['moved'] ) ? 0 : 1,
		);
	}

	/**
	 * Freeze the record until a time, or move the until time of the freeze that holds.
	 *
	 * Refused, in this order, each refusal writing nothing: while the site keeps the record (before the time is
	 * read); a time that is missing, unreadable, not in the future or, to start a freeze, more than `UNTIL_MAX` away;
	 * a sync running, the students' asked first; and, while frozen, a second move or one of more than `MOVE_MAX`. While frozen, the same time answers true and writes
	 * nothing, and a first move within `MOVE_MAX` rewrites the until time with no history row. A freeze that begins
	 * is refused too while a school's import is running, asked before its state is written and once more after (the
	 * state then taken back, no history row); a move asks nothing of the import. A state that cannot be taken back
	 * (its delete refused, and the option read afresh still there) is a freeze that holds: its history row is written
	 * and the answer is `wpcpm_freeze_stuck`, which says so and how to lift it; when that row is refused too, the answer
	 * is the same, and the later lift's row then has no beginning before it in the history. Whether a freeze holds is
	 * read afresh first, so a freeze another request began is moved, not begun again.
	 *
	 * @param string|int $until The end planned, as "Y-m-d H:i" in UTC, or a Unix time.
	 * @param int        $actor The account that freezes it; 0 for the system.
	 * @return true|WP_Error
	 */
	public static function on( $until, $actor = 0 ) {
		if ( WPCPM_People::on_site() ) {
			return new WP_Error( 'wpcpm_freeze_on_site', __( 'The site keeps the record now, so there is nothing to freeze.', 'wpcredits-program-manager' ) );
		}

		$time = self::read_until( $until );

		// What this request may have read of the freeze before (the command reads it first) is let go, the freeze it
		// may have kept from a fresh read with it, so whether a freeze holds, and so whether this is a move, is the
		// table's answer and not an older copy's.
		self::forget();
		self::$seen_fresh = null;

		// A time past, or further away than a sitting can be; a move while frozen keeps its own rule (`move()`).
		if ( $time <= self::now() || ( ! self::holds() && $time > self::now() + self::UNTIL_MAX ) ) {
			return new WP_Error( 'wpcpm_freeze_until', __( 'Give the time the freeze is planned to end, in UTC: --until="2026-12-28 02:00".', 'wpcredits-program-manager' ) );
		}

		$running = self::running();

		if ( '' !== $running ) {
			return new WP_Error(
				'wpcpm_freeze_sync_running',
				sprintf(
					/* translators: 1: "students" or "mentors", 2: how long that sync's last run took, as "1:05:03". */
					__( 'The record was not frozen: the %1$s sync is running. Wait until it finishes (its last run took %2$s, on its Sync tab), then run the command again.', 'wpcredits-program-manager' ),
					$running,
					self::last_run( $running )
				)
			);
		}

		$actor = absint( $actor );
		$state = self::state();

		if ( array() !== $state ) {
			return self::move( $state, $time );
		}

		// A school's import running may have an Airtable create in flight that the comparing fill would miss: asked
		// before the state is written, and once more after, since an import can begin in between.
		if ( self::import_running() ) {
			return self::import_refused();
		}

		$state = array(
			'since' => self::now(),
			'until' => $time,
			'by'    => $actor,
			'moved' => 0,
		);

		update_option( self::OPT, $state, false );

		if ( self::import_running() ) {
			// The state that could not be taken back still holds: the record is frozen, its beginning is in the history
			// as any beginning, and the person is told so and how to lift it, never that nothing was frozen. A delete
			// that answered false because the row is already gone is no stuck freeze: the row is read afresh to tell.
			// The sentence is answered even when the history row is refused, since the record is frozen either way.
			if ( ! delete_option( self::OPT ) && self::holds_fresh() ) {
				self::row( $actor, 'on', $time, 'command' );

				return new WP_Error(
					'wpcpm_freeze_stuck',
					sprintf(
						/* translators: %s: the command that lifts a freeze, "wp wpcredits people_freeze off". */
						__( "A school's import is running, and the freeze that had just begun could not be taken back, so the record is frozen now. Lift it with %s, wait a minute, then freeze again.", 'wpcredits-program-manager' ),
						'wp wpcredits people_freeze off'
					)
				);
			}

			return self::import_refused();
		}

		if ( is_wp_error( self::row( $actor, 'on', $time, 'command' ) ) ) {
			delete_option( self::OPT );

			return self::history_refused();
		}

		return true;
	}

	/**
	 * Lift the freeze. Nothing frozen, it answers true and writes nothing. A freeze this request kept from a fresh read is
	 * let go: after this request's own lift, it is not frozen.
	 *
	 * @param int    $actor The account that lifts it; 0 for the system.
	 * @param string $why   How it ends: `command`, `switch` (the switch's last step), `abandon`, or `back` (the way back,
	 *                      made after the switch's seventh step and before its last, lifting the sitting's freeze).
	 * @return true|WP_Error
	 */
	public static function off( $actor = 0, $why = 'command' ) {
		if ( ! in_array( $why, self::WHYS, true ) ) {
			return new WP_Error( 'wpcpm_freeze_why', __( 'That is not a way the freeze ends.', 'wpcredits-program-manager' ) );
		}

		if ( ! self::holds() ) {
			return true;
		}

		$stored           = self::stored();
		$state            = self::state();
		self::$seen_fresh = null;

		delete_option( self::OPT );

		if ( is_wp_error( self::row( absint( $actor ), 'off', $state['until'], $why ) ) ) {
			update_option( self::OPT, $stored, false );

			return self::history_refused();
		}

		return true;
	}

	/**
	 * What a writer answers while the record is frozen.
	 *
	 * @param WP_User|int|null $user The account the sentence is for; null for the signed-in one.
	 * @return WP_Error `wpcpm_people_frozen`, with `sentence()`.
	 */
	public static function refusal( $user = null ): WP_Error {
		return new WP_Error( 'wpcpm_people_frozen', self::sentence( $user ) );
	}

	/**
	 * The sentence a refused save shows.
	 *
	 * @param WP_User|int|null $user The account it is for; null for the signed-in one.
	 * @return string '' when not frozen.
	 */
	public static function sentence( $user = null ): string {
		$until = self::until_text( $user );

		return '' === $until ? '' : sprintf(
			/* translators: %s: when saving comes back, as "Monday 28 December, 02:00 UTC". */
			__( 'The program\'s records are being moved to this site. Saving is paused until %s. What you typed is kept, so you can save it then.', 'wpcredits-program-manager' ),
			$until
		);
	}

	/**
	 * The Student Report Card's line while the record is frozen.
	 *
	 * @param WP_User|int|null $user The account reading the card; null for the signed-in one.
	 * @return string '' when not frozen.
	 */
	public static function card_line( $user = null ): string {
		$until = self::until_text( $user );

		return '' === $until ? '' : sprintf(
			/* translators: %s: when saving comes back, as "Monday 28 December, 02:00 UTC". */
			__( 'The program\'s records are being moved to this site. You can read everything; saving comes back by %s.', 'wpcredits-program-manager' ),
			$until
		);
	}

	/**
	 * The Sync tabs' line while the record is frozen: since when, in UTC, whoever reads it.
	 *
	 * @return string '' when not frozen.
	 */
	public static function sync_line(): string {
		$state = self::state();

		return array() === $state ? '' : sprintf(
			/* translators: %s: when the freeze began, as "Monday 28 December, 00:05 UTC". */
			__( 'The record is frozen for the move since %s, so this sync does not run.', 'wpcredits-program-manager' ),
			WPCPM_People_Move_Card::utc( $state['since'] )
		);
	}

	/**
	 * The freeze's until time as an account reads it: in UTC, said so, for an account with no zone of its own; else
	 * its own time first, its zone named, then the UTC time, as the call emails write a time.
	 *
	 * @param WP_User|int|null $user The account; null for the signed-in one.
	 * @return string '' when not frozen.
	 */
	public static function until_text( $user = null ): string {
		$state = self::state();

		if ( array() === $state ) {
			return '';
		}

		$utc = WPCPM_People_Move_Card::utc( $state['until'] );
		$id  = $user instanceof WP_User ? (int) $user->ID : ( null === $user ? (int) get_current_user_id() : absint( $user ) );

		if ( $id <= 0 || ! class_exists( 'WPCPM_Mentor_Availability' ) || ! WPCPM_Mentor_Availability::has_timezone( $id ) ) {
			return $utc;
		}

		// A reader who chose UTC, or whose stored zone is no zone at all, reads the time once: the UTC form already
		// names their clock. A named zone on UTC's clock that day (London in December) keeps both parts.
		$zone = trim( (string) get_user_meta( $id, WPCPM_Mentor_Availability::META_TIMEZONE, true ) );

		if ( 'UTC' === $zone || ! in_array( $zone, timezone_identifiers_list(), true ) ) {
			return $utc;
		}

		return sprintf(
			/* translators: 1: a weekday, a date and an hour on the reader's clock, 2: the reader's time zone, as "America / Sao Paulo", 3: the same time in UTC, as "Monday 28 December, 02:00 UTC". */
			__( '%1$s (%2$s), which is %3$s', 'wpcredits-program-manager' ),
			/* translators: A date format for wp_date(): the weekday, the day, the month and the hour, as "Friday 27 November, 14:03". */
			(string) wp_date( __( 'l j F, H:i', 'wpcredits-program-manager' ), $state['until'], WPCPM_Mentor_Availability::viewer_timezone( $id ) ),
			WPCPM_Mentor_Availability::zone_label( $zone ),
			$utc
		);
	}

	/**
	 * How long a save refused while the record is frozen keeps what was typed: until the freeze's until time and a day
	 * more, so the sentence's "What you typed is kept" holds for the whole freeze and the day after it.
	 *
	 * Counted from now on `time()`, the clock the stores that keep the typing date their entries by
	 * (`WPCPM_Flash::keep()`, `WPCPM_Typed_Text::keep()`).
	 *
	 * @param int $least The store's own lifetime, in seconds: never less than this, and this when nothing is frozen.
	 * @return int Seconds.
	 */
	public static function kept_for( $least ): int {
		$state = self::state();

		return max( (int) $least, ( isset( $state['until'] ) ? (int) $state['until'] : 0 ) + DAY_IN_SECONDS - time() );
	}

	/**
	 * `wp wpcredits people_freeze <on|off> [--until=<datetime>]`. The actor is the account WP-CLI runs as: the
	 * one `--user` names, or 0 (the system) with none.
	 *
	 * @param array $args       Positional arguments: on or off.
	 * @param array $assoc_args Associative arguments: until.
	 */
	public static function command( array $args, array $assoc_args ): void {
		$what  = isset( $args[0] ) ? (string) $args[0] : '';
		$actor = (int) get_current_user_id();

		if ( 'on' === $what ) {
			$before = self::state();
			$done   = self::on( isset( $assoc_args['until'] ) ? $assoc_args['until'] : '', $actor );

			if ( is_wp_error( $done ) ) {
				WP_CLI::error( $done->get_error_message() );
				return;
			}

			$after = self::state();

			if ( array() !== $before && $before['until'] !== $after['until'] ) {
				/* translators: %s: when the freeze now ends, as "Monday 28 December, 02:30 UTC". */
				WP_CLI::success( sprintf( __( 'The freeze now ends at %s.', 'wpcredits-program-manager' ), WPCPM_People_Move_Card::utc( $after['until'] ) ) );
				return;
			}

			/* translators: %s: when the freeze is planned to end, as "Monday 28 December, 02:00 UTC". */
			WP_CLI::success( sprintf( __( 'The record is frozen until %s.', 'wpcredits-program-manager' ), WPCPM_People_Move_Card::utc( $after['until'] ) ) );
			return;
		}

		if ( 'off' === $what ) {
			if ( ! self::holds() ) {
				WP_CLI::log( __( 'The record is not frozen. Nothing was changed.', 'wpcredits-program-manager' ) );
				return;
			}

			$done = self::off( $actor, 'command' );

			if ( is_wp_error( $done ) ) {
				WP_CLI::error( $done->get_error_message() );
				return;
			}

			WP_CLI::success( __( 'The freeze is lifted.', 'wpcredits-program-manager' ) );
			return;
		}

		WP_CLI::error( __( 'Say on or off: wp wpcredits people_freeze on --until="2026-12-28 02:00", or wp wpcredits people_freeze off.', 'wpcredits-program-manager' ) );
	}

	/**
	 * Move the until time of the freeze that holds: the same time is no move; a first move within `MOVE_MAX` either
	 * way is written, with no history row; any other is refused.
	 *
	 * @param array $state The freeze as stored.
	 * @param int   $time  The new until time.
	 * @return true|WP_Error
	 */
	private static function move( array $state, $time ) {
		if ( $time === $state['until'] ) {
			return true;
		}

		if ( ! empty( $state['moved'] ) || abs( $time - $state['until'] ) > self::MOVE_MAX ) {
			return new WP_Error( 'wpcpm_freeze_moved', __( 'The freeze\'s time was moved once already, or this moves it by more than 30 minutes. Abandon the sitting: wp wpcredits people_switch --abandon.', 'wpcredits-program-manager' ) );
		}

		$state['until'] = $time;
		$state['moved'] = 1;

		update_option( self::OPT, $state, false );

		return true;
	}

	/**
	 * An until time as given: a Unix time, or "Y-m-d H:i" read in UTC and nothing else (a date alone, seconds, a
	 * day that does not exist, a word, a space around it).
	 *
	 * @param mixed $until The time given.
	 * @return int A Unix time; 0 when it cannot be read.
	 */
	private static function read_until( $until ) {
		if ( is_int( $until ) ) {
			return $until;
		}

		if ( ! is_string( $until ) || '' === $until ) {
			return 0;
		}

		$date = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $until, new DateTimeZone( 'UTC' ) );

		// A day or an hour past its end ("2026-02-30") is read by PHP as a later one: the round trip refuses it.
		return $date instanceof DateTimeImmutable && $date->format( 'Y-m-d H:i' ) === $until ? $date->getTimestamp() : 0;
	}

	/**
	 * The sync that is running, the students' asked first.
	 *
	 * @return string `students`, `mentors` or ''.
	 */
	private static function running() {
		if ( class_exists( 'WPCPM_Students_Sync' ) && WPCPM_Students_Sync::is_running() ) {
			return 'students';
		}

		if ( class_exists( 'WPCPM_Mentors_Sync' ) && WPCPM_Mentors_Sync::is_running() ) {
			return 'mentors';
		}

		return '';
	}

	/**
	 * How long a sync's last finished run took, as its Sync tab writes it.
	 *
	 * @param string $sync `students` or `mentors`.
	 * @return string As "1:05:03"; "an unknown time" with no finished run.
	 */
	private static function last_run( $sync ) {
		$report = get_option( 'students' === $sync ? WPCPM_Students_Sync::OPT_REPORT : WPCPM_Mentors_Sync::OPT_REPORT );
		$start  = is_array( $report ) && isset( $report['started'] ) ? (int) $report['started'] : 0;
		$end    = is_array( $report ) && isset( $report['finished'] ) ? (int) $report['finished'] : 0;

		if ( $start <= 0 || $end < $start ) {
			return __( 'an unknown time', 'wpcredits-program-manager' );
		}

		$seconds = $end - $start;

		if ( class_exists( 'WPCPM_Mentors' ) ) {
			return WPCPM_Mentors::format_duration( $seconds );
		}

		// The Mentors module's own form (hours, minutes and seconds), for a process that loads the syncs alone.
		return $seconds >= 3600
			? sprintf( '%d:%02d:%02d', intdiv( $seconds, 3600 ), intdiv( $seconds % 3600, 60 ), $seconds % 60 )
			: sprintf( '%d:%02d', intdiv( $seconds, 60 ), $seconds % 60 );
	}

	/**
	 * The history row of a beginning or an end, on the program.
	 *
	 * @param int    $actor The account; 0 for the system.
	 * @param string $state `on` or `off`.
	 * @param int    $until The until time.
	 * @param string $why   How it began or ended.
	 * @return int|WP_Error The row's post ID, or why it was not written.
	 */
	private static function row( $actor, $state, $until, $why ) {
		return WPCPM_Institution_Audit::record_program(
			array(
				'kind'     => WPCPM_Institution_Audit::KIND_PEOPLE_FROZEN,
				'ground'   => $actor > 0 ? WPCPM_Institution_Audit::GROUND_MANAGER : WPCPM_Institution_Audit::GROUND_SYSTEM,
				'evidence' => WPCPM_Institution_Audit::EVIDENCE_LIVE,
				'actor'    => $actor,
				'data'     => array(
					'state' => $state,
					'until' => (int) $until,
					'why'   => $why,
				),
				'message'  => 'on' === $state
					? __( 'The record was frozen for the move.', 'wpcredits-program-manager' )
					: __( 'The freeze was lifted.', 'wpcredits-program-manager' ),
			)
		);
	}

	/**
	 * The answer of a change whose history row was refused, and so undone.
	 *
	 * @return WP_Error
	 */
	private static function history_refused() {
		return new WP_Error( 'wpcpm_people_history', __( 'The change could not be written to the history, so it was not made. Try again in a while.', 'wpcredits-program-manager' ) );
	}

	/**
	 * Whether a school's import is running (`WPCPM_Institution_Create::running()`): false where the import's class
	 * is not loaded.
	 *
	 * @phpstan-impure An import can begin between two asks of one request, and each ask reads it afresh.
	 *
	 * @return bool
	 */
	private static function import_running() {
		return class_exists( 'WPCPM_Institution_Create' ) && (bool) call_user_func( array( 'WPCPM_Institution_Create', 'running' ) );
	}

	/**
	 * The answer of a freeze refused because a school's import is running.
	 *
	 * @return WP_Error
	 */
	private static function import_refused() {
		return new WP_Error( 'wpcpm_freeze_import_running', __( "The record was not frozen: a school's import is running. Wait a minute, then run the command again.", 'wpcredits-program-manager' ) );
	}

	/**
	 * Let go of every copy of the freeze's option this request may hold, for `on()` alone, once a command, so that
	 * `holds()` and `state()` agree after it: its own entry in the object cache, and its place in WordPress's lists of
	 * options known absent (`notoptions`) and of options loaded at the start (`alloptions`). A request that read the
	 * option while there was none keeps it in `notoptions`, and one that read it while it held keeps its value: either
	 * is answered from that copy until it is let go. It writes no option; it does write the cache, and a list it
	 * changes is read forced, from the store, so what it writes back is what the store holds and not this request's
	 * older copy.
	 */
	private static function forget() {
		wp_cache_delete( self::OPT, 'options' );

		foreach ( array( 'notoptions', 'alloptions' ) as $list ) {
			$cached = wp_cache_get( $list, 'options', true );

			if ( is_array( $cached ) && array_key_exists( self::OPT, $cached ) ) {
				unset( $cached[ self::OPT ] );
				wp_cache_set( $list, $cached, 'options' );
			}
		}
	}

	/**
	 * Now, from the clock.
	 *
	 * @return int A Unix time.
	 */
	private static function now() {
		return is_callable( self::$clock ) ? (int) call_user_func( self::$clock ) : time();
	}
}
