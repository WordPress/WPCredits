<?php
/**
 * Mentors module - the days a mentor is away.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A mentor's days away: a first and a last day, added and removed one entry at a time.
 *
 * The days are stored where they always were, as single dates under `blocked` in the mentor's schedule
 * (`WPCPM_Mentor_Availability::META`), so every reader of them reads what it read before. An entry is not stored: it is
 * the dates that follow each other, read as one, so days that touch or overlap are one entry by themselves, and the dates
 * mentors typed one by one before there was a first and a last day are entries too. Past dates stay stored and are not
 * listed.
 *
 * A day is a day on the mentor's own calendar, in the zone of their weekly hours.
 */
class WPCPM_Mentor_Days_Away {

	const ACTION_ADD    = 'wpcpm_add_days_away';
	const ACTION_REMOVE = 'wpcpm_remove_days_away';

	/** The card's anchor on the Availability view. */
	const ANCHOR = 'wpcpm-days-away';

	/** The flash that says what a press did. */
	const FLASH = 'days-away';

	/** The ids of the two boxes. */
	const FIRST = 'wpcpm-da-first';
	const LAST  = 'wpcpm-da-last';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_' . self::ACTION_ADD, array( __CLASS__, 'handle_add' ) );
		add_action( 'admin_post_' . self::ACTION_REMOVE, array( __CLASS__, 'handle_remove' ) );
	}

	/*
	 * The days
	 * --------------------------------------------------------------------
	 */

	/**
	 * Single dates as entries: dates that follow each other are one.
	 *
	 * @param array $dates Dates as `Y-m-d`, in any order.
	 * @return array[] Each with `first` and `last`, soonest first.
	 */
	public static function ranges( array $dates ): array {
		$dates  = array_unique( array_filter( array_map( array( 'WPCPM_Mentor_Availability', 'date_string' ), $dates ) ) );
		$ranges = array();
		$at     = -1;

		sort( $dates );

		foreach ( $dates as $date ) {
			if ( $at >= 0 && self::day( $ranges[ $at ]['last'] )->modify( '+1 day' )->format( 'Y-m-d' ) === $date ) {
				$ranges[ $at ]['last'] = $date;
				continue;
			}

			$ranges[] = array(
				'first' => $date,
				'last'  => $date,
			);
			++$at;
		}

		return $ranges;
	}

	/**
	 * A mentor's entries that run now or are still to come. One that runs now keeps its first day.
	 *
	 * @param int $mentor_id Mentor user ID.
	 * @return array[] As `ranges()`.
	 */
	public static function coming( int $mentor_id ): array {
		$schedule = WPCPM_Mentor_Availability::get( $mentor_id );
		$today    = self::today( $schedule );

		return array_values(
			array_filter(
				self::ranges( $schedule['blocked'] ),
				static function ( array $entry ) use ( $today ): bool {
					return $entry['last'] >= $today;
				}
			)
		);
	}

	/**
	 * The entry a mentor is away on today, by their own calendar.
	 *
	 * @param int $mentor_id Mentor user ID.
	 * @return array `first` and `last`, or an empty array when they are not away.
	 */
	public static function current( int $mentor_id ): array {
		$coming = self::coming( $mentor_id );

		return array() !== $coming && $coming[0]['first'] <= self::today( WPCPM_Mentor_Availability::get( $mentor_id ) ) ? $coming[0] : array();
	}

	/**
	 * Whether a moment is on a day the mentor is away, so that its slot is not offered.
	 *
	 * @param int $mentor_id Mentor user ID.
	 * @param int $moment    UTC timestamp.
	 * @return bool
	 */
	public static function falls_on( int $mentor_id, int $moment ): bool {
		$schedule = WPCPM_Mentor_Availability::get( $mentor_id );

		return in_array( (string) wp_date( 'Y-m-d', $moment, WPCPM_Mentor_Availability::timezone( $schedule['timezone'] ) ), $schedule['blocked'], true );
	}

	/**
	 * What a press that planned or moved sessions hands its answer, for `planned_words()`.
	 *
	 * @param int   $mentor_id Mentor user ID.
	 * @param int[] $starts    When the sessions begin, UTC timestamps.
	 * @return array How many begin on a day the mentor is away, and `own` or `mentor` for who pressed; empty for none.
	 */
	public static function planned_args( int $mentor_id, array $starts ): array {
		$on = 0;

		foreach ( $starts as $start ) {
			$on += self::falls_on( $mentor_id, (int) $start ) ? 1 : 0;
		}

		return $on > 0 ? array( $on, get_current_user_id() === $mentor_id ? 'own' : 'mentor' ) : array();
	}

	/**
	 * What the answer says after its usual words when a session was planned or moved onto a day away, which is allowed.
	 *
	 * @param int  $on     How many of the sessions begin on such a day.
	 * @param bool $own    Whether the mentor pressed, and not an Administrator.
	 * @param bool $series Whether the press planned a series.
	 * @return string
	 */
	public static function planned_words( int $on, bool $own, bool $series ): string {
		if ( ! $series ) {
			return $own ? __( 'You are away on that day.', 'wpcredits-program-manager' ) : __( 'The mentor is away on that day.', 'wpcredits-program-manager' );
		}

		return sprintf(
			$own
				/* translators: %d: how many of the sessions just planned. */
				? _n( '%d of the sessions is on a day you are away.', '%d of the sessions are on days you are away.', $on, 'wpcredits-program-manager' )
				/* translators: %d: how many of the sessions just planned. */
				: _n( '%d of the sessions is on a day the mentor is away.', '%d of the sessions are on days the mentor is away.', $on, 'wpcredits-program-manager' ),
			$on
		);
	}

	/**
	 * Today on the mentor's own calendar.
	 *
	 * @param array $schedule From `WPCPM_Mentor_Availability::get()`.
	 * @return string `Y-m-d`.
	 */
	private static function today( array $schedule ): string {
		return (string) wp_date( 'Y-m-d', time(), WPCPM_Mentor_Availability::timezone( $schedule['timezone'] ) );
	}

	/**
	 * A day to count from. A day has no clock, so it is counted in UTC, where every day is as long.
	 *
	 * @param string $date `Y-m-d`.
	 * @return DateTimeImmutable
	 */
	private static function day( string $date ): DateTimeImmutable {
		return new DateTimeImmutable( $date, new DateTimeZone( 'UTC' ) );
	}

	/*
	 * Adding and removing
	 * --------------------------------------------------------------------
	 */

	/**
	 * Add a first and a last day.
	 */
	public static function handle_add() {
		$mentor = isset( $_POST['mentor'] ) ? absint( wp_unslash( $_POST['mentor'] ) ) : 0;

		check_admin_referer( self::ACTION_ADD . '_' . $mentor );
		self::guard( $mentor );

		$typed = array();

		foreach ( array( 'first', 'last' ) as $side ) {
			$value          = isset( $_POST[ $side . '_day' ] ) ? wp_unslash( $_POST[ $side . '_day' ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Kept as typed for the box's redraw, and escaped where it is drawn; only a date `date_string()` reads is saved.
			$typed[ $side ] = is_scalar( $value ) ? trim( (string) $value ) : '';
		}

		$schedule = WPCPM_Mentor_Availability::get( $mentor );
		$problems = self::problems( $typed['first'], $typed['last'], self::today( $schedule ) );

		if ( array() !== $problems ) {
			WPCPM_Flash::keep( self::kept_form( $mentor ), $typed, $problems );
			self::redirect_back( $mentor );
		}

		$last  = self::day( '' !== $typed['last'] ? $typed['last'] : $typed['first'] );
		$dates = $schedule['blocked'];

		for ( $day = self::day( $typed['first'] ); $day <= $last; $day = $day->modify( '+1 day' ) ) {
			$dates[] = $day->format( 'Y-m-d' );
		}

		$dates = array_values( array_unique( $dates ) );
		sort( $dates );

		if ( $dates === $schedule['blocked'] ) {
			self::redirect_back( $mentor, 'there' );
		}

		self::store( $mentor, $dates );
		self::redirect_back( $mentor, 'added' );
	}

	/**
	 * Remove one entry: the days it showed when it was pressed, and no other.
	 */
	public static function handle_remove() {
		$mentor = isset( $_POST['mentor'] ) ? absint( wp_unslash( $_POST['mentor'] ) ) : 0;

		check_admin_referer( self::ACTION_REMOVE . '_' . $mentor );
		self::guard( $mentor );

		$first    = WPCPM_Mentor_Availability::date_string( isset( $_POST['first_day'] ) ? wp_unslash( $_POST['first_day'] ) : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- `date_string()` takes a date or nothing.
		$last     = WPCPM_Mentor_Availability::date_string( isset( $_POST['last_day'] ) ? wp_unslash( $_POST['last_day'] ) : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- `date_string()` takes a date or nothing.
		$schedule = WPCPM_Mentor_Availability::get( $mentor );
		$left     = array();

		foreach ( $schedule['blocked'] as $date ) {
			if ( '' === $first || '' === $last || $date < $first || $date > $last ) {
				$left[] = $date;
			}
		}

		if ( $left === $schedule['blocked'] ) {
			self::redirect_back( $mentor, 'gone' );
		}

		self::store( $mentor, $left );
		self::redirect_back( $mentor, 'removed' );
	}

	/**
	 * Who may change these days, as the weekly hours ask it; and what an earlier press was refused with is over.
	 *
	 * @param int $mentor Mentor user ID.
	 */
	private static function guard( int $mentor ) {
		if ( ! WPCPM_Mentor_Availability::user_can_edit( $mentor ) ) {
			wp_die( esc_html__( 'You cannot change that mentor\'s availability.', 'wpcredits-program-manager' ), 403 );
		}

		WPCPM_Flash::forget( self::kept_form( $mentor ) );
	}

	/**
	 * What a first and a last day cannot be added with.
	 *
	 * @param string $first The first day, as typed.
	 * @param string $last  The last day, as typed; '' for one day alone.
	 * @param string $today Today on the mentor's own calendar.
	 * @return array<string, string> The refused box's id => the sentence saying why.
	 */
	private static function problems( string $first, string $last, string $today ): array {
		$problems = array();
		$unread   = __( 'This cannot be read as a date. Write it as 2026-12-24.', 'wpcredits-program-manager' );
		$from     = WPCPM_Mentor_Availability::date_string( $first );
		$to       = WPCPM_Mentor_Availability::date_string( $last );

		if ( '' === $first ) {
			$problems[ self::FIRST ] = __( 'Choose the first day.', 'wpcredits-program-manager' );
		} elseif ( '' === $from ) {
			$problems[ self::FIRST ] = $unread;
		} elseif ( $from < $today ) {
			$problems[ self::FIRST ] = __( 'This day is past. Choose today or a later day.', 'wpcredits-program-manager' );
		}

		if ( '' === $last ) {
			return $problems;
		}

		if ( '' === $to ) {
			$problems[ self::LAST ] = $unread;
		} elseif ( '' !== $from && $to < $from ) {
			$problems[ self::LAST ] = __( 'The last day cannot be before the first day.', 'wpcredits-program-manager' );
		} elseif ( '' !== $from && self::day( $to ) > self::day( $from )->modify( '+1 year -1 day' ) ) {
			$problems[ self::LAST ] = sprintf(
				/* translators: %s: the last day that can be chosen, a date. */
				__( 'That is longer than a year. Choose %s or an earlier day.', 'wpcredits-program-manager' ),
				WPCPM_Dates::day( self::day( $from )->modify( '+1 year -1 day' )->format( 'Y-m-d' ) )
			);
		}

		return $problems;
	}

	/**
	 * Write the days, and nothing else of the schedule: a mentor who has no weekly hours yet is not given the site's
	 * defaults as if they had chosen them.
	 *
	 * @param int      $mentor Mentor user ID.
	 * @param string[] $dates  Every date, sorted.
	 */
	private static function store( int $mentor, array $dates ) {
		$stored            = get_user_meta( $mentor, WPCPM_Mentor_Availability::META, true );
		$stored            = is_array( $stored ) ? $stored : array();
		$stored['blocked'] = $dates;

		// Slashed, because user meta unslashes what it is handed and the note beside the days is not.
		update_user_meta( $mentor, WPCPM_Mentor_Availability::META, wp_slash( $stored ) );
	}

	/**
	 * The name refused days are kept under.
	 *
	 * @param int $mentor Mentor user ID.
	 * @return string
	 */
	private static function kept_form( int $mentor ): string {
		return 'days-away:' . $mentor;
	}

	/**
	 * Return to the card.
	 *
	 * @param int    $mentor Mentor user ID.
	 * @param string $status What the press did, or '' for a refused one, which its boxes say.
	 */
	private static function redirect_back( int $mentor, string $status = '' ) {
		if ( '' !== $status ) {
			WPCPM_Flash::set( self::FLASH, $status );
		}

		$who = current_user_can( WPCPM_Roles::CAP_MANAGE ) ? $mentor : 0;
		$url = WPCPM_Mentors_Dashboard::view_card_url( 'availability', $who, self::ANCHOR );

		wp_safe_redirect( '' !== $url ? $url : add_query_arg( $who > 0 ? array( 'wpcpm_mentor' => $who ) : array(), home_url( '/' ) ) . '#' . self::ANCHOR );
		exit;
	}

	/*
	 * The card on the Availability view
	 * --------------------------------------------------------------------
	 */

	/**
	 * Draw the card: the two boxes, then every entry to come with its Remove, and the calls booked on its days.
	 *
	 * @param WP_User $mentor The mentor whose days they are.
	 */
	public static function render( WP_User $mentor ): void {
		if ( ! WPCPM_Mentor_Availability::user_can_edit( $mentor->ID ) ) {
			return;
		}

		$own      = get_current_user_id() === (int) $mentor->ID;
		$schedule = WPCPM_Mentor_Availability::get( $mentor->ID );
		$entries  = self::coming( (int) $mentor->ID );

		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Each part escapes what it is given.
		echo '<section class="wpcpm-days-away" id="' . esc_attr( self::ANCHOR ) . '">';
		echo WPCPM_UI::heading( __( 'Days away', 'wpcredits-program-manager' ), 'h3' );
		echo WPCPM_UI::intro( __( 'Students cannot book a call on these days.', 'wpcredits-program-manager' ) . ' ' . self::zone_sentence( $mentor, $schedule, $own ), 'muted' );
		echo self::messages();
		echo self::form( $mentor, $schedule );

		if ( array() === $entries ) {
			echo WPCPM_UI::list_empty( __( 'No days away are planned.', 'wpcredits-program-manager' ) );
		} else {
			$booked = self::booked( WPCPM_Mentor_Calls::for_mentor( (int) $mentor->ID, true ), $schedule );

			echo WPCPM_UI::list_open( array( 'facts' => 'under' ) );

			foreach ( $entries as $entry ) {
				echo self::entry_row( $mentor, $entry, $booked, $own );
			}

			echo WPCPM_UI::list_close();
		}

		echo '</section>';
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Whose calendar the days are on. A mentor who never saved their weekly hours has not chosen a zone, and the site's is
	 * used.
	 *
	 * @param WP_User $mentor   The mentor.
	 * @param array   $schedule From `WPCPM_Mentor_Availability::get()`.
	 * @param bool    $own      Whether the mentor is the reader.
	 * @return string
	 */
	private static function zone_sentence( WP_User $mentor, array $schedule, bool $own ): string {
		$stored = get_user_meta( $mentor->ID, WPCPM_Mentor_Availability::META, true );

		if ( ! is_array( $stored ) || empty( $stored['timezone'] ) ) {
			/* translators: %s: the time zone's name, e.g. America / New York. */
			$words = __( 'The days are in the site\'s time zone, %s.', 'wpcredits-program-manager' );
		} elseif ( $own ) {
			/* translators: %s: the time zone's name, e.g. America / New York. */
			$words = __( 'The days are in your time zone, %s.', 'wpcredits-program-manager' );
		} else {
			/* translators: %s: the time zone's name, e.g. America / New York. */
			$words = __( 'The days are in the mentor\'s time zone, %s.', 'wpcredits-program-manager' );
		}

		return sprintf( $words, WPCPM_Mentor_Availability::zone_label( $schedule['timezone'] ) );
	}

	/**
	 * What the last press did, on the days or on a call that was canceled from this card.
	 *
	 * @return string Escaped markup.
	 */
	private static function messages(): string {
		$said = array(
			'added'   => array( 'success', __( 'Days away added.', 'wpcredits-program-manager' ) ),
			'there'   => array( 'info', __( 'These days are already in the list.', 'wpcredits-program-manager' ) ),
			'removed' => array( 'success', __( 'Days away removed.', 'wpcredits-program-manager' ) ),
			'gone'    => array( 'info', __( 'Those days are not in the list any more.', 'wpcredits-program-manager' ) ),
		);
		$code = (string) WPCPM_Flash::take( self::FLASH );
		$call = WPCPM_Mentor_Calls::message( WPCPM_Mentor_Calls::status(), WPCPM_Mentor_Calls::args() );

		return ( isset( $said[ $code ] ) ? WPCPM_Dashboard_Card::message( $said[ $code ][0], $said[ $code ][1] ) : '' )
			. ( ! empty( $call ) ? WPCPM_Dashboard_Card::message( $call[0], $call[1] ) : '' );
	}

	/**
	 * The two boxes and Add days away, with what was typed when the last press was refused.
	 *
	 * @param WP_User $mentor   The mentor.
	 * @param array   $schedule From `WPCPM_Mentor_Availability::get()`.
	 * @return string Escaped markup.
	 */
	private static function form( WP_User $mentor, array $schedule ): string {
		$kept     = WPCPM_Flash::kept( self::kept_form( (int) $mentor->ID ) );
		$problems = $kept['problems'];
		$today    = self::today( $schedule );
		$labels   = array(
			self::FIRST => __( 'First day', 'wpcredits-program-manager' ),
			self::LAST  => __( 'Last day', 'wpcredits-program-manager' ),
		);
		$fields   = array();

		foreach ( $labels as $id => $label ) {
			$fields[ $id ] = array(
				'id'    => $id,
				'label' => $label,
			);
		}

		return WPCPM_Form_Errors::summary(
			$problems,
			$fields,
			array(
				'level'   => 4,
				'heading' => sprintf(
					/* translators: %s: how many answers need a change, such as "Two answers need a change". */
					__( 'Nothing was saved. %s.', 'wpcredits-program-manager' ),
					WPCPM_Form_Errors::heading( count( $problems ) )
				),
			)
		)
			. self::form_open( $mentor, self::ACTION_ADD, __( 'Adding…', 'wpcredits-program-manager' ) )
			. WPCPM_UI::side_by_side(
				array(
					WPCPM_UI::field(
						array(
							'id'      => self::FIRST,
							'name'    => 'first_day',
							'label'   => $labels[ self::FIRST ],
							'type'    => 'date',
							'need'    => 'required',
							'value'   => (string) ( $kept['values']['first'] ?? '' ),
							'problem' => (string) ( $problems[ self::FIRST ] ?? '' ),
							'attrs'   => array( 'min' => $today ),
						)
					),
					WPCPM_UI::field(
						array(
							'id'      => self::LAST,
							'name'    => 'last_day',
							'label'   => $labels[ self::LAST ],
							'type'    => 'date',
							'need'    => 'optional',
							'value'   => (string) ( $kept['values']['last'] ?? '' ),
							'hint'    => __( 'Leave it empty for one day alone.', 'wpcredits-program-manager' ),
							'problem' => (string) ( $problems[ self::LAST ] ?? '' ),
							'attrs'   => array( 'min' => $today ),
						)
					),
				)
			)
			. WPCPM_UI::actions(
				array(
					WPCPM_UI::button(
						array(
							'label' => __( 'Add days away', 'wpcredits-program-manager' ),
							'kind'  => 'primary',
							'side'  => 'front',
						)
					),
				)
			)
			. '</form>';
	}

	/**
	 * Open a form of this card, with its nonce and whose days it changes.
	 *
	 * @param WP_User $mentor The mentor.
	 * @param string  $action One of the two actions.
	 * @param string  $busy   What the button says while the press is under way.
	 * @return string Escaped markup.
	 */
	private static function form_open( WP_User $mentor, string $action, string $busy ): string {
		return sprintf(
			'<form class="wpcpm-days-away__form" method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s">',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr( $busy )
		)
			. WPCPM_UI::nonce( $action . '_' . (int) $mentor->ID )
			. '<input type="hidden" name="action" value="' . esc_attr( $action ) . '" />'
			. '<input type="hidden" name="mentor" value="' . (int) $mentor->ID . '" />';
	}

	/**
	 * An entry's days in words: one day, or the first and the last.
	 *
	 * @param array $entry `first` and `last`.
	 * @return string
	 */
	private static function entry_name( array $entry ): string {
		if ( $entry['first'] === $entry['last'] ) {
			return WPCPM_Dates::day( $entry['first'] );
		}

		return sprintf(
			/* translators: 1: the first day, 2: the last day. Joined by the word "to", not a hyphen: WordPress would texturize a spaced hyphen into an en dash once this renders on the page. */
			__( '%1$s to %2$s', 'wpcredits-program-manager' ),
			WPCPM_Dates::day( $entry['first'] ),
			WPCPM_Dates::day( $entry['last'] )
		);
	}

	/**
	 * One entry: its days, what students read on them, Remove, and the calls booked on them.
	 *
	 * @param WP_User $mentor The mentor.
	 * @param array   $entry  `first` and `last`.
	 * @param array[] $booked From `booked()`.
	 * @param bool    $own    Whether the mentor is the reader.
	 * @return string Escaped markup.
	 */
	private static function entry_row( WP_User $mentor, array $entry, array $booked, bool $own ): string {
		$one  = $entry['first'] === $entry['last'];
		$name = self::entry_name( $entry );
		$read = $one
			/* translators: %s: what a student reads, a whole sentence. */
			? __( 'On this day students read: %s', 'wpcredits-program-manager' )
			/* translators: %s: what a student reads, a whole sentence. */
			: __( 'On these days students read: %s', 'wpcredits-program-manager' );
		$here = array_values(
			array_filter(
				$booked,
				static function ( array $call ) use ( $entry ): bool {
					return self::is_on( $call, $entry );
				}
			)
		);

		return WPCPM_UI::row(
			array(
				'name'    => $name,
				'level'   => 'h4',
				'facts'   => array( sprintf( $read, self::until( $entry['last'], true ) ) ),
				'actions' => array(
					self::form_open( $mentor, self::ACTION_REMOVE, __( 'Removing…', 'wpcredits-program-manager' ) )
						. '<input type="hidden" name="first_day" value="' . esc_attr( $entry['first'] ) . '" />'
						. '<input type="hidden" name="last_day" value="' . esc_attr( $entry['last'] ) . '" />'
						. WPCPM_UI::button(
							array(
								'label'   => __( 'Remove', 'wpcredits-program-manager' ),
								'kind'    => 'quiet-danger',
								'context' => $name,
								'side'    => 'front',
							)
						)
						. '</form>',
				),
				'more'    => self::booked_html( $here, $one, $own ),
			)
		);
	}

	/**
	 * Those of these calls and sessions that are not over, each with the days it is on.
	 *
	 * @param WP_Post[] $calls    Calls and sessions, soonest first.
	 * @param array     $schedule The mentor's, from `WPCPM_Mentor_Availability::get()`.
	 * @return array[] Each with `call`, `facts`, `when`, `from` and `to`, the last two as `Y-m-d` on the mentor's calendar.
	 */
	private static function booked( array $calls, array $schedule ): array {
		$zone = WPCPM_Mentor_Availability::timezone( $schedule['timezone'] );
		$out  = array();

		foreach ( $calls as $call ) {
			$facts = WPCPM_Mentor_Calls::details( $call );

			if ( (int) $facts['end'] <= time() ) {
				continue;
			}

			$out[] = array(
				'call'  => $call,
				'facts' => $facts,
				'when'  => self::moment( (int) $facts['start'], $zone ),
				'from'  => (string) wp_date( 'Y-m-d', (int) $facts['start'], $zone ),
				'to'    => (string) wp_date( 'Y-m-d', max( (int) $facts['start'], (int) $facts['end'] - 1 ), $zone ),
			);
		}

		return $out;
	}

	/**
	 * Whether a call or a session is on an entry's days, for any part of it.
	 *
	 * @param array $call  One of `booked()`.
	 * @param array $entry `first` and `last`.
	 * @return bool
	 */
	private static function is_on( array $call, array $entry ): bool {
		return $call['from'] <= $entry['last'] && $call['to'] >= $entry['first'];
	}

	/**
	 * The calls and sessions booked on an entry's days: how many, that they stay, and each with its own Cancel.
	 *
	 * @param array[] $booked Those of `booked()` on these days.
	 * @param bool    $one    Whether the entry is one day.
	 * @param bool    $own    Whether the mentor is the reader.
	 * @return string Escaped markup, '' for none.
	 */
	private static function booked_html( array $booked, bool $one, bool $own ): string {
		if ( array() === $booked ) {
			return '';
		}

		$rows     = '';
		$sessions = 0;

		foreach ( $booked as $at ) {
			$facts = $at['facts'];
			$topic = trim( (string) $facts['topic'] );

			if ( $facts['is_group'] ) {
				++$sessions;
				$who   = '' !== $topic ? $topic : __( 'Group session', 'wpcredits-program-manager' );
				$label = __( 'Cancel the session', 'wpcredits-program-manager' );
				$with  = array(
					$who,
					sprintf(
						/* translators: 1: places taken, 2: places in total. */
						__( '%1$s of %2$s places taken', 'wpcredits-program-manager' ),
						number_format_i18n( count( $facts['attendees'] ) ),
						number_format_i18n( $facts['capacity'] )
					),
				);
			} else {
				$who   = '' !== (string) $facts['name'] ? (string) $facts['name'] : __( 'Unnamed student', 'wpcredits-program-manager' );
				$label = __( 'Cancel the call', 'wpcredits-program-manager' );
				$with  = array( $who );
			}

			$rows .= WPCPM_UI::row(
				array(
					'name_html' => '<time datetime="' . esc_attr( gmdate( 'c', (int) $facts['start'] ) ) . '">' . esc_html( $at['when'] ) . '</time>',
					'facts'     => $with,
					'more'      => WPCPM_Mentor_Calls::user_can_cancel( $at['call'] ) ? WPCPM_Call_Calendar::cancel_form( $at['call'], $facts, $who . ', ' . $at['when'], $label ) : '',
				)
			);
		}

		$all  = count( $booked );
		$stay = 1 === $all
			? ( $own ? __( 'It stays until you cancel it.', 'wpcredits-program-manager' ) : __( 'It stays until somebody cancels it.', 'wpcredits-program-manager' ) )
			: ( $own ? __( 'They stay until you cancel them.', 'wpcredits-program-manager' ) : __( 'They stay until somebody cancels them.', 'wpcredits-program-manager' ) );

		return WPCPM_UI::intro( '', '', '', '<strong>' . esc_html( self::how_many( $all - $sessions, $sessions, $one ) ) . '</strong> ' . esc_html( $stay ) )
			. WPCPM_UI::list_open( array( 'facts' => 'under' ) ) . $rows . WPCPM_UI::list_close();
	}

	/**
	 * How many calls and sessions are booked on an entry's days, as a sentence.
	 *
	 * @param int  $calls    One-to-one calls.
	 * @param int  $sessions Group sessions.
	 * @param bool $one      Whether the entry is one day.
	 * @return string
	 */
	private static function how_many( int $calls, int $sessions, bool $one ): string {
		/* translators: %s: how many one-to-one calls. */
		$words_calls = sprintf( _n( '%s call', '%s calls', $calls, 'wpcredits-program-manager' ), number_format_i18n( $calls ) );
		/* translators: %s: how many group sessions. */
		$words_sessions = sprintf( _n( '%s group session', '%s group sessions', $sessions, 'wpcredits-program-manager' ), number_format_i18n( $sessions ) );

		if ( $calls > 0 && $sessions > 0 ) {
			return sprintf(
				$one
					/* translators: 1: how many calls, such as "2 calls", 2: how many group sessions, such as "1 group session". */
					? __( '%1$s and %2$s are booked on this day.', 'wpcredits-program-manager' )
					/* translators: 1: how many calls, such as "2 calls", 2: how many group sessions, such as "1 group session". */
					: __( '%1$s and %2$s are booked on these days.', 'wpcredits-program-manager' ),
				$words_calls,
				$words_sessions
			);
		}

		return sprintf(
			$one
				/* translators: %s: how many calls or group sessions, such as "1 call". */
				? _n( '%s is booked on this day.', '%s are booked on this day.', $calls + $sessions, 'wpcredits-program-manager' )
				/* translators: %s: how many calls or group sessions, such as "1 call". */
				: _n( '%s is booked on these days.', '%s are booked on these days.', $calls + $sessions, 'wpcredits-program-manager' ),
			$calls > 0 ? $words_calls : $words_sessions
		);
	}

	/**
	 * A day and a time, the weekday before them, in the site's formats.
	 *
	 * @param int          $moment UTC timestamp.
	 * @param DateTimeZone $zone   The reader's zone.
	 * @return string
	 */
	private static function moment( int $moment, DateTimeZone $zone ): string {
		$date = (string) get_option( 'date_format', 'F j, Y' );
		$time = (string) get_option( 'time_format', 'g:i a' );

		return (string) wp_date( 'D, ' . ( '' !== $date ? $date : 'F j, Y' ) . ', ' . ( '' !== $time ? $time : 'g:i a' ), $moment, $zone );
	}

	/*
	 * What a student reads
	 * --------------------------------------------------------------------
	 */

	/**
	 * That the mentor is away, and until when.
	 *
	 * @param string $last The last day, `Y-m-d`.
	 * @param bool   $own  Whether the student is the reader.
	 * @return string
	 */
	private static function until( string $last, bool $own ): string {
		return sprintf(
			/* translators: %s: the mentor's last day away, a date. */
			$own ? __( 'Your mentor is away until %s.', 'wpcredits-program-manager' ) : __( 'The mentor is away until %s.', 'wpcredits-program-manager' ),
			WPCPM_Dates::day( $last )
		);
	}

	/**
	 * What a student reads while their mentor is away: until when, with the next free time when there is one to book, and
	 * under it that their calls on those days are still booked.
	 *
	 * @param int          $mentor_id Mentor user ID.
	 * @param array[]      $open      The free times this student can book, soonest first.
	 * @param WP_Post[]    $calls     The student's upcoming one-to-one calls, soonest first.
	 * @param DateTimeZone $zone      The student's zone.
	 * @param bool         $own       Whether the student is the reader.
	 * @return string[] One or two lines; none when the mentor is not away.
	 */
	public static function away_lines( int $mentor_id, array $open, array $calls, DateTimeZone $zone, bool $own ): array {
		$entry = self::current( $mentor_id );

		if ( array() === $entry ) {
			return array();
		}

		// East of the mentor the student's next day has begun while the mentor's last day runs: never a day already past.
		$last = max( $entry['last'], (string) wp_date( 'Y-m-d', time(), $zone ) );
		$line = self::until( $last, $own );

		if ( array() !== $open ) {
			$start = (int) $open[0]['start'];
			/* translators: %s: a date and a time. */
			$next = sprintf( __( 'The next free time is %s.', 'wpcredits-program-manager' ), self::moment( $start, $zone ) );

			// By the student's clock that time can fall on the last day away, or before it: "until" that day would deny it.
			if ( wp_date( 'Y-m-d', $start, $zone ) <= $last ) {
				return array( $next );
			}

			$line .= ' ' . $next;
		}

		return array_values( array_filter( array( $line, self::still_booked( $mentor_id, array( $entry ), $calls, $zone, $own ) ) ) );
	}

	/**
	 * That a student's calls on days the mentor is away are still booked: nothing is canceled by itself.
	 *
	 * @param int          $mentor_id Mentor user ID.
	 * @param array[]      $entries   The days away the student is told of, each with `first` and `last`.
	 * @param WP_Post[]    $calls     The student's upcoming one-to-one calls, soonest first.
	 * @param DateTimeZone $zone      The student's zone.
	 * @param bool         $own       Whether the student is the reader.
	 * @return string A sentence for each call, '' for none.
	 */
	private static function still_booked( int $mentor_id, array $entries, array $calls, DateTimeZone $zone, bool $own ): string {
		$lines = array();

		foreach ( self::booked( $calls, WPCPM_Mentor_Availability::get( $mentor_id ) ) as $call ) {
			// A call booked before the student changed mentors is not on this one's days.
			if ( (int) $call['facts']['mentor_id'] !== $mentor_id ) {
				continue;
			}

			foreach ( $entries as $entry ) {
				if ( self::is_on( $call, $entry ) ) {
					$lines[] = sprintf(
						/* translators: %s: a date and a time. */
						$own ? __( 'Your call on %s is still booked.', 'wpcredits-program-manager' ) : __( 'The student\'s call on %s is still booked.', 'wpcredits-program-manager' ),
						self::moment( (int) $call['facts']['start'], $zone )
					);
					break;
				}
			}
		}

		return implode( ' ', $lines );
	}

	/**
	 * Why nothing can be booked although the mentor has weekly hours. Days away that take times out are named, whether the
	 * other times are taken or there are none: a student who reads only that the times are taken comes back in a few days
	 * to a mentor who is away for weeks.
	 *
	 * @param int          $mentor_id Mentor user ID.
	 * @param array        $times     From `WPCPM_Mentor_Availability::times()`, with nothing open.
	 * @param WP_Post[]    $calls     The student's upcoming one-to-one calls, soonest first.
	 * @param DateTimeZone $zone      The student's zone.
	 * @param bool         $own       Whether the student is the reader.
	 * @return string '' when `away_lines()` has said it all.
	 */
	public static function nothing_open( int $mentor_id, array $times, array $calls, DateTimeZone $zone, bool $own ): string {
		$none    = __( 'No other time is open yet.', 'wpcredits-program-manager' );
		$current = self::current( $mentor_id );
		$later   = array();
		$now     = false;

		foreach ( self::coming( $mentor_id ) as $entry ) {
			$out = array_filter(
				$times['away'],
				static function ( string $date ) use ( $entry ): bool {
					return $date >= $entry['first'] && $date <= $entry['last'];
				}
			);

			if ( array() === $out ) {
				continue;
			}

			if ( $entry === $current ) {
				$now = true;
			} else {
				$later[] = $entry;
			}
		}

		if ( array() !== $later ) {
			return trim( self::away_on( $later, $own ) . ' ' . $none . ' ' . self::still_booked( $mentor_id, $later, $calls, $zone, $own ) );
		}

		if ( array() !== $current ) {
			return $now && ! $times['taken'] ? '' : $none;
		}

		return $times['taken']
			? __( 'Your mentor has availability set but nothing is open at the moment: every slot in the current window is taken. Check back in a few days.', 'wpcredits-program-manager' )
			: __( 'Your mentor has availability set but nothing is open at the moment. Check back in a few days.', 'wpcredits-program-manager' );
	}

	/**
	 * On which days the mentor is away, as a sentence.
	 *
	 * @param array[] $entries One or more, each with `first` and `last`.
	 * @param bool    $own     Whether the student is the reader.
	 * @return string
	 */
	private static function away_on( array $entries, bool $own ): string {
		if ( count( $entries ) > 1 ) {
			/* translators: %s: two or more days, or first and last days such as "January 8, 2027 to January 12, 2027", with semicolons between. */
			$words = $own ? __( 'Your mentor is away on these days: %s.', 'wpcredits-program-manager' ) : __( 'The mentor is away on these days: %s.', 'wpcredits-program-manager' );

			return sprintf( $words, implode( '; ', array_map( array( __CLASS__, 'entry_name' ), $entries ) ) );
		}

		$entry = $entries[0];

		if ( $entry['first'] === $entry['last'] ) {
			/* translators: %s: a date. */
			$words = $own ? __( 'Your mentor is away on %s.', 'wpcredits-program-manager' ) : __( 'The mentor is away on %s.', 'wpcredits-program-manager' );

			return sprintf( $words, WPCPM_Dates::day( $entry['first'] ) );
		}

		/* translators: 1: the first day, 2: the last day, both dates. */
		$words = $own ? __( 'Your mentor is away from %1$s to %2$s.', 'wpcredits-program-manager' ) : __( 'The mentor is away from %1$s to %2$s.', 'wpcredits-program-manager' );

		return sprintf( $words, WPCPM_Dates::day( $entry['first'] ), WPCPM_Dates::day( $entry['last'] ) );
	}
}
