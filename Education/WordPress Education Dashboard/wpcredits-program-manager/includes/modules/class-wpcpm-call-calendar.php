<?php
/**
 * Mentors module - the call calendar, on both dashboards.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Draws the booking calendar for a student and the diary for a mentor.
 *
 * The month grid and the day picker are ordinary links, and booking is an ordinary
 * form post. Nothing here needs JavaScript: a student on a borrowed laptop with a
 * strict extension still has to be able to book a call, and a calendar is exactly the
 * kind of thing that is usually unusable without it.
 *
 * Everything is rendered on the *viewer's* clock. The mentor's schedule is stored in
 * the mentor's timezone and slots come back from it as UTC timestamps; which calendar
 * day a slot falls on is then a question about the viewer's zone, not the mentor's - a
 * 23:00 slot in Riga is the small hours of the next day in Kathmandu, and putting it on
 * the wrong square is how somebody misses a call.
 */
class WPCPM_Call_Calendar {

	/** Query argument naming the first month on show, as `Y-m`. */
	const ARG_MONTH = 'wpcpm_month';

	/** Query argument naming the selected day, as `Y-m-d`. */
	const ARG_DAY = 'wpcpm_day';

	/** Anchor both dashboards' call sections carry. */
	const ANCHOR = 'wpcpm-calls';

	/** Anchor of the months, where Earlier and Later land. */
	const ANCHOR_MONTHS = 'wpcpm-calendar';

	/** Anchor of the picked day's times, where a day lands. */
	const ANCHOR_DAY = 'wpcpm-slots';

	/** The most months drawn side by side. */
	const MONTHS = 3;

	const STYLE  = 'wpcpm-call-calendar';
	const SCRIPT = 'wpcpm-call-calendar';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_assets' ) );
	}

	/**
	 * Register the calendar's own stylesheet and script.
	 *
	 * The stylesheet declares the mentor dashboard's as a dependency so it loads after
	 * it and can rely on its `--wpcpm-*` tokens; both dashboards enqueue it, since the
	 * mentor's editor and the student's picker share most of it.
	 *
	 * Guarded per asset rather than behind one early return: registering the style and
	 * skipping the script is a bug that only shows up as "the timezone hint never
	 * appears", which is a long way from where it would have been introduced.
	 */
	public static function register_assets() {
		if ( ! wp_style_is( self::STYLE, 'registered' ) ) {
			wp_register_style(
				self::STYLE,
				WPCPM_PLUGIN_URL . 'assets/css/calendar.css',
				array( WPCPM_Mentors_Dashboard::STYLE ),
				WPCPM_VERSION
			);
		}

		// The submit guard is its own script. It started as the tail of calendar.js, when
		// the calendar's pages were the only ones with a form worth guarding; the
		// Institutions screens have forms and no calendar, and should not load a calendar
		// for a guard that has nothing to do with it. The calendar script names it as a
		// dependency, so every page that had the guard still has it, loaded first.
		if ( ! wp_script_is( 'wpcpm-forms', 'registered' ) ) {
			wp_register_script(
				'wpcpm-forms',
				WPCPM_PLUGIN_URL . 'assets/js/forms.js',
				array(),
				WPCPM_VERSION,
				true
			);
		}

		if ( ! wp_script_is( self::SCRIPT, 'registered' ) ) {
			wp_register_script(
				self::SCRIPT,
				WPCPM_PLUGIN_URL . 'assets/js/calendar.js',
				array( 'wpcpm-forms' ),
				WPCPM_VERSION,
				true
			);
		}
	}

	/*
	 * The student's side
	 * --------------------------------------------------------------------
	 */

	/**
	 * Render the student's call section.
	 *
	 * @param WP_User $student    The student whose page this is.
	 * @param bool    $can_manage Whether the viewer manages the program.
	 * @param string  $lead       Escaped markup the section says first, right under its heading: the
	 *                            Student Report Card's quiet notice. Inside the section it takes the
	 *                            section's inset, and under the heading it is clear of the module's
	 *                            arrows, which sit on the heading's line (Release B, the trial's F1).
	 * @param bool    $events     Whether to draw the sponsor events list.
	 */
	public static function render_student( WP_User $student, $can_manage, $lead = '', bool $events = true ) {
		wp_enqueue_style( self::STYLE );
		wp_enqueue_script( self::SCRIPT );

		if ( self::parts() ) {
			self::render_student_parts( $student, $can_manage, $lead, $events );

			return;
		}

		$viewer_is_student = ( get_current_user_id() === (int) $student->ID );
		$mentor            = WPCPM_Mentor_Calls::mentor_for_student( $student->ID );
		$zone              = WPCPM_Mentor_Availability::viewer_timezone( $student->ID );
		$upcoming          = array();

		// One-to-one calls only. A group session the student is on has its own list below, with
		// Leave; drawn here it carried the call's Cancel, which for a manager reading this page
		// canceled the session for everybody on it under words meant for one student's call (the
		// deep check of 1.109.1, SESSIONS-12 and HOTFIX-1).
		foreach ( WPCPM_Mentor_Calls::for_student( $student->ID, true ) as $call ) {
			if ( WPCPM_Mentor_Calls::capacity( $call->ID ) <= 1 ) {
				$upcoming[] = $call;
			}
		}

		echo '<section class="wpcpm-student__section wpcpm-calls" id="' . esc_attr( self::ANCHOR ) . '">';

		printf(
			'<h3 class="wpcpm-student__heading">%s</h3>',
			esc_html__( 'My mentor call', 'wpcredits-program-manager' )
		);

		echo $lead; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by its builder, WPCPM_Student_Flags::student_notice().

		// Above the columns: it reports on the last action, which could have come from
		// either of them.
		self::render_message();

		// Two columns: what is booked, and what can be. They answer different questions -
		// "when am I speaking to my mentor" and "when could I" - and the second needs the
		// width a month grid wants, which is why this section spans the card rather than
		// sitting in one of the page's own columns.
		echo '<div class="wpcpm-calls__cols">';

		echo '<div class="wpcpm-calls__col wpcpm-calls__col--booked">';

		if ( ! empty( $upcoming ) ) {
			self::render_call_list( $upcoming, $zone, 'student' );
		} else {
			printf(
				'<p class="wpcpm-calls__empty">%s</p>',
				esc_html__( 'Nothing booked yet.', 'wpcredits-program-manager' )
			);
		}

		echo '</div>';

		echo '<div class="wpcpm-calls__col wpcpm-calls__col--pick">';

		if ( ! $mentor instanceof WP_User ) {
			printf(
				'<p class="wpcpm-calls__empty">%s</p>',
				esc_html__( 'No mentor is linked to your account yet. Once the program data names one, you can book a call here.', 'wpcredits-program-manager' )
			);
			self::close_student( $student, $viewer_is_student, $can_manage, $events );

			return;
		}

		$reason = WPCPM_Mentor_Calls::why_not_bookable( $student->ID, $mentor );

		if ( '' !== $reason ) {
			echo self::away_callout( $student, $mentor, array(), $upcoming, $zone, $viewer_is_student ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in away_callout().
			printf( '<p class="wpcpm-calls__empty">%s</p>', esc_html( $reason ) );
			self::close_student( $student, $viewer_is_student, $can_manage, $events );

			return;
		}

		$times = WPCPM_Mentor_Availability::times( (int) $mentor->ID );
		$slots = $times['open'];
		echo self::away_callout( $student, $mentor, $slots, $upcoming, $zone, $viewer_is_student ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in away_callout().

		// A manager looking at somebody else's page can book on their behalf, which is a
		// real need, but the copy should not pretend the call is the manager's own.
		if ( ! $viewer_is_student && $can_manage ) {
			printf(
				'<p class="wpcpm-calls__note">%s</p>',
				esc_html(
					sprintf(
						/* translators: %s: student's name. */
						__( 'Booking on behalf of %s.', 'wpcredits-program-manager' ),
						$student->display_name
					)
				)
			);
		}

		$schedule = WPCPM_Mentor_Availability::get( $mentor->ID );

		printf(
			'<p class="wpcpm-calls__intro">%s</p>',
			esc_html(
				sprintf(
					/* translators: 1: mentor's name, 2: call length in minutes. */
					__( 'Pick a time with %1$s. Calls are %2$s minutes.', 'wpcredits-program-manager' ),
					$mentor->display_name,
					number_format_i18n( $schedule['duration'] )
				)
			)
		);

		if ( '' !== $schedule['note'] ) {
			printf(
				'<p class="wpcpm-calls__mentor-note">%s</p>',
				esc_html( $schedule['note'] )
			);
		}

		if ( $viewer_is_student ) {
			self::render_timezone_form( $student->ID, $zone );
		}

		if ( empty( $slots ) ) {
			$none = WPCPM_Mentor_Days_Away::nothing_open( (int) $mentor->ID, $times, $upcoming, $zone, $viewer_is_student );

			if ( '' !== $none ) {
				printf( '<p class="wpcpm-calls__empty">%s</p>', esc_html( $none ) );
			}

			self::close_student( $student, $viewer_is_student, $can_manage, $events );

			return;
		}

		$by_day = self::group_by_day( $slots, $zone );
		$months = self::shown_months( $by_day, $zone );
		$day    = self::resolve_day( $by_day, $months );

		self::render_months( $by_day, $months, $day, $zone, self::last_day( $schedule, $zone, $by_day ) );
		self::render_day( $by_day, $day, $zone, $student, $can_manage && ! $viewer_is_student );

		self::close_student( $student, $viewer_is_student, $can_manage, $events );
	}

	/**
	 * The student's call card on the shared parts. With no mentor on record, no call and no session it is not drawn:
	 * the mentor card above says so, and whom to ask.
	 *
	 * @param WP_User $student    Whose card this is.
	 * @param bool    $can_manage Whether the reader manages the program.
	 * @param string  $lead       Escaped quiet notice.
	 * @param bool    $events     Whether to include sponsor events.
	 */
	private static function render_student_parts( WP_User $student, bool $can_manage, string $lead, bool $events ): void {
		$own      = get_current_user_id() === (int) $student->ID;
		$mentor   = WPCPM_Mentor_Calls::mentor_for_student( $student->ID );
		$card     = $mentor instanceof WP_User ? array() : WPCPM_Students_Sync::get_mentor( $student->ID );
		$nobody   = ! $mentor instanceof WP_User && empty( $card['name'] ) && empty( $card['username'] );
		$zone     = WPCPM_Mentor_Availability::viewer_timezone( $student->ID );
		$upcoming = array();
		foreach ( WPCPM_Mentor_Calls::for_student( $student->ID, true ) as $call ) {
			if ( WPCPM_Mentor_Calls::capacity( $call->ID ) <= 1 ) {
				$upcoming[] = $call;
			}
		}
		// The clock of the calls and the sessions, said once: above the first of the two lists this card draws.
		$clock = WPCPM_Mentor_Availability::zone_sentence( (int) $student->ID, $own ? 'own' : 'student' );
		ob_start();
		echo $lead; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by student_notice().
		self::render_message_parts();
		if ( empty( $upcoming ) && ! $nobody ) {
			echo WPCPM_UI::list_empty( __( 'Nothing booked yet.', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared empty line escapes its text.
		} elseif ( ! empty( $upcoming ) ) {
			echo WPCPM_UI::intro( $clock ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared intro escapes its text.
			echo WPCPM_UI::list_open( array( 'facts' => 'under' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static markup.
			foreach ( $upcoming as $call ) {
				$facts = WPCPM_Mentor_Calls::details( $call );
				$runs  = get_user_by( 'id', $facts['mentor_id'] );
				/* translators: %s: mentor's name. */
				$name = $runs instanceof WP_User ? sprintf( __( 'With %s', 'wpcredits-program-manager' ), $runs->display_name ) : '';
				// The date stays whole, and keeps the machine-readable time the old row printed.
				$range = WPCPM_Mentor_Calls::format_range( $facts['start'], $facts['end'], $zone );
				$when  = str_replace( esc_html( $range ), '<time datetime="' . esc_attr( gmdate( 'c', $facts['start'] ) ) . '">' . esc_html( $range ) . '</time>', WPCPM_UI::whole( $range ) );
				ob_start();
				if ( WPCPM_Mentor_Calls::user_can_cancel( $call ) ) {
					self::render_cancel_form_parts( $call, $facts, $name );
				}
				$actions = (string) ob_get_clean();
				$shared  = WPCPM_UI::row(
					array(
						'name_html' => WPCPM_UI::breakable( $name ),
						'facts'     => array( array( 'html' => $when ), WPCPM_Mentor_Calls::relative( $facts['start'] ) ),
						'note'      => $facts['topic'],
						'more'      => $actions,
					)
				);
				echo $shared; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared row and its builders escape their contents.
			}
			echo WPCPM_UI::list_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static markup.
		}
		$reason = $mentor instanceof WP_User ? WPCPM_Mentor_Calls::why_not_bookable( $student->ID, $mentor ) : '';
		if ( ! $nobody && ! $mentor instanceof WP_User ) {
			// The record names a mentor, and no account on the site is theirs.
			/* translators: %s: the program's email address. */
			$reason = sprintf( __( 'You cannot book a call with your mentor here yet. If you have a question, write to %s.', 'wpcredits-program-manager' ), WPCPM_Student_Registration_Form::CONTACT );
			echo WPCPM_Student_Registration_Form::link_contact( WPCPM_UI::list_empty( $reason ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared empty line escapes its text.
		} elseif ( '' !== $reason ) {
			echo self::away_callout( $student, $mentor, array(), $upcoming, $zone, $own ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in away_callout().
			echo WPCPM_UI::list_empty( $reason ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared empty line escapes its text.
		} elseif ( $mentor instanceof WP_User ) {
			$times = WPCPM_Mentor_Availability::times( (int) $mentor->ID );
			$slots = $times['open'];
			echo self::away_callout( $student, $mentor, $slots, $upcoming, $zone, $own ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in away_callout().
			if ( ! $own && $can_manage ) {
				/* translators: %s: student's name. */
				echo WPCPM_UI::intro( sprintf( __( 'Booking on behalf of %s.', 'wpcredits-program-manager' ), $student->display_name ), 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared intro escapes its text.
			}
			$schedule = WPCPM_Mentor_Availability::get( $mentor->ID );
			/* translators: 1: mentor's name, 2: call length in minutes. */
			echo WPCPM_UI::intro( sprintf( __( 'Pick a time with %1$s. Calls are %2$s minutes.', 'wpcredits-program-manager' ), $mentor->display_name, number_format_i18n( $schedule['duration'] ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared intro escapes its text.
			if ( '' !== $schedule['note'] ) {
				echo WPCPM_UI::note( $schedule['note'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared note escapes its text.
			}
			if ( $own ) {
				self::render_timezone_form( $student->ID, $zone );
			}
			if ( empty( $slots ) ) {
				$none = WPCPM_Mentor_Days_Away::nothing_open( (int) $mentor->ID, $times, $upcoming, $zone, $own );
				echo '' !== $none ? WPCPM_UI::list_empty( $none ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared empty line escapes its text.
			} else {
				$by_day = self::group_by_day( $slots, $zone );
				$months = self::shown_months( $by_day, $zone );
				$day    = self::resolve_day( $by_day, $months );
				self::render_months( $by_day, $months, $day, $zone, self::last_day( $schedule, $zone, $by_day ) );
				self::render_day( $by_day, $day, $zone, $student, $can_manage && ! $own );
			}
		}
		self::close_student( $student, $own, $can_manage, $events, empty( $upcoming ) ? $clock : '' );
		$body = (string) ob_get_clean();
		if ( '</section>' === trim( $body ) ) {
			return;
		}
		echo '<section class="wpcpm-ui-block wpcpm-calls wpcpm-calls--parts" id="' . esc_attr( self::ANCHOR ) . '">';
		echo WPCPM_UI::heading( __( 'My mentor call', 'wpcredits-program-manager' ), 'h3' ) . $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared heading escapes its text; the body is escaped where it is drawn above.
	}

	/**
	 * That the student's mentor is away, above the times they can book. Not for a student who has finished: they book no
	 * call, whether the mentor is away or not.
	 *
	 * @param WP_User      $student Whose card this is.
	 * @param WP_User      $mentor  Their mentor.
	 * @param array[]      $open    The free times the student can book, soonest first.
	 * @param WP_Post[]    $calls   The student's upcoming one-to-one calls, soonest first.
	 * @param DateTimeZone $zone    The student's zone.
	 * @param bool         $own     Whether the student is the reader.
	 * @return string Escaped markup, '' when the mentor is not away.
	 */
	private static function away_callout( WP_User $student, WP_User $mentor, array $open, array $calls, DateTimeZone $zone, bool $own ): string {
		$lines = WPCPM_Mentor_Days_Away::away_lines( (int) $mentor->ID, $open, $calls, $zone, $own );

		return array() !== $lines && '' === WPCPM_Mentor_Calls::why_not_bookable( $student->ID, $mentor, false )
			? WPCPM_Report_Card_Frame::callout( '<p class="wpcpm-calls__away">' . implode( '</p><p class="wpcpm-calls__away">', array_map( 'esc_html', $lines ) ) . '</p>' )
			: '';
	}

	/**
	 * Close the picking column, the column pair and the section.
	 *
	 * Four different paths through `render_student()` finish early - no mentor, not
	 * bookable, nothing open, or a full calendar - and every one of them is inside two
	 * open `<div>`s. Closing them by hand at each exit is how one of them eventually
	 * does not, and unbalanced markup on this page pulls the whole card apart.
	 *
	 * Being the single funnel, it is also where the group sessions render - so they appear on the
	 * three early exits too, which is where they matter most: a student whose mentor has published
	 * no private hours can still be invited to a session. The events from the program's sponsors
	 * follow the sessions, for the student on their own page alone.
	 *
	 * @param WP_User|null $student           The student, when there is one.
	 * @param bool         $viewer_is_student Whether the viewer may join or leave.
	 * @param bool         $can_manage        Whether the viewer manages the program, and so may take
	 *                                        the student off a session (HOTFIX-1).
	 * @param bool         $events            Whether to draw the sponsor events list.
	 * @param string       $clock             The sentence that names the clock, for the sessions to say; '' when it
	 *                                        was said above.
	 */
	private static function close_student( $student = null, $viewer_is_student = false, $can_manage = false, bool $events = true, string $clock = '' ) {
		if ( self::parts() ) {
			if ( $student instanceof WP_User ) {
				WPCPM_Group_Sessions::render_student_list( $student, $viewer_is_student, $can_manage, $clock );
			}
			if ( $events && $viewer_is_student && $student instanceof WP_User && class_exists( 'WPCPM_Sponsor_Event_List' ) ) {
				WPCPM_Sponsor_Event_List::render( $student, WPCPM_Sponsor_Event_List::BACK_STUDENT );
			}
			echo '</section>';

			return;
		}

		echo '</div>';

		// Outside the picking column but inside the pair, so it sits under both and is not
		// squeezed into half the card.
		if ( $student instanceof WP_User ) {
			self::render_student_sessions( $student, $viewer_is_student, $can_manage );
		}

		// Under the sessions, and for the student looking at their own page alone: a Join puts
		// whoever presses it on the event, and a program manager reading this page joins on the
		// Administrator Dashboard, as themselves, never on the student's behalf.
		if ( $events && $viewer_is_student && $student instanceof WP_User && class_exists( 'WPCPM_Sponsor_Event_List' ) ) {
			WPCPM_Sponsor_Event_List::render( $student, WPCPM_Sponsor_Event_List::BACK_STUDENT );
		}

		echo '</div>';
		echo '</section>';
	}

	/**
	 * The student's group sessions, under their own calls.
	 *
	 * Called from every path that closes the booked column, including the early exits: a student
	 * whose mentor has published no private hours can still be invited to a session, and the
	 * version that only rendered this on the happy path hid it from exactly the people most
	 * likely to need it.
	 *
	 * @param WP_User $student           The student.
	 * @param bool    $viewer_is_student Whether the viewer may join or leave.
	 * @param bool    $can_manage        Whether the viewer manages the program.
	 */
	private static function render_student_sessions( WP_User $student, $viewer_is_student, $can_manage = false ) {
		WPCPM_Group_Sessions::render_student_list( $student, $viewer_is_student, $can_manage );
	}

	/**
	 * Sort slots into calendar days on the viewer's clock.
	 *
	 * @param array[]      $slots Slots from the availability model.
	 * @param DateTimeZone $zone  Viewer's timezone.
	 * @return array<string, array[]> Keyed by `Y-m-d`, in order.
	 */
	private static function group_by_day( array $slots, DateTimeZone $zone ) {
		$days = array();

		foreach ( $slots as $slot ) {
			// Deliberately not `$slot['date']`, which is the mentor's calendar day.
			$key = wp_date( 'Y-m-d', $slot['start'], $zone );

			$days[ $key ][] = $slot;
		}

		ksort( $days );

		return $days;
	}

	/**
	 * The calendar months the open times reach, from the first to the last with nothing left out between, so that the
	 * months follow each other. The month after the only one is added: two stand side by side at the least.
	 *
	 * @param array        $by_day Slots keyed by day, in order.
	 * @param DateTimeZone $zone   Viewer's timezone.
	 * @return string[] Each `Y-m`.
	 */
	private static function months( array $by_day, DateTimeZone $zone ): array {
		$dates = array_keys( $by_day );
		$first = substr( array() !== $dates ? (string) reset( $dates ) : (string) wp_date( 'Y-m-d', time(), $zone ), 0, 7 );
		$last  = array() !== $dates ? substr( (string) end( $dates ), 0, 7 ) : $first;
		$at    = new DateTimeImmutable( $first . '-01 12:00:00', $zone );
		$out   = array( $at->format( 'Y-m' ) );

		do {
			$at    = $at->modify( 'first day of next month' );
			$out[] = $at->format( 'Y-m' );
		} while ( end( $out ) < $last );

		return $out;
	}

	/**
	 * Which months to draw: three at the most, from the month asked. Only a month the open times reach counts; anything
	 * else - a hand-typed argument, a stale bookmark - falls back to the first. Near the end the last three are drawn.
	 *
	 * @param array        $by_day Slots keyed by day.
	 * @param DateTimeZone $zone   Viewer's timezone.
	 * @return string[] Each `Y-m`, in order.
	 */
	private static function shown_months( array $by_day, DateTimeZone $zone ): array {
		$months = self::months( $by_day, $zone );
		$at     = (int) array_search( WPCPM_Request::text( self::ARG_MONTH ), $months, true );

		return array_slice( $months, max( 0, min( $at, count( $months ) - self::MONTHS ) ), self::MONTHS );
	}

	/**
	 * Which day's slots to list: the day asked while it is open and in view, else the soonest open day in view, so the
	 * page always opens on something bookable rather than on an instruction to click.
	 *
	 * @param array    $by_day Slots keyed by day.
	 * @param string[] $months `shown_months()`.
	 * @return string `Y-m-d`, or an empty string.
	 */
	private static function resolve_day( array $by_day, array $months ) {
		$open  = array_values(
			array_filter(
				array_map( 'strval', array_keys( $by_day ) ),
				static function ( string $date ) use ( $months ): bool {
					return in_array( substr( $date, 0, 7 ), $months, true );
				}
			)
		);
		$asked = WPCPM_Request::text( self::ARG_DAY );

		return in_array( $asked, $open, true ) ? $asked : (string) ( $open[0] ?? '' );
	}

	/**
	 * The current page's URL with calendar arguments replaced.
	 *
	 * @param array  $args   Arguments to set.
	 * @param string $anchor Where on the page it lands.
	 * @return string
	 */
	private static function url( array $args, string $anchor ) {
		// `wpcpm_call` used to be stripped here too, because the outcome traveled in the
		// URL and a month link had to shed it. It is a flash now, so there is nothing to
		// strip - and leaving the name here would suggest otherwise.
		$base = remove_query_arg(
			array( self::ARG_MONTH, self::ARG_DAY ),
			self::current_url()
		);

		return add_query_arg( $args, $base ) . '#' . $anchor;
	}

	/**
	 * The URL of the page being viewed.
	 *
	 * @return string
	 */
	private static function current_url() {
		global $wp;

		$path = isset( $wp->request ) ? $wp->request : '';
		$url  = home_url( '' !== $path ? user_trailingslashit( $path ) : '/' );

		// Keep the view state a manager is holding - which mentor or student they are
		// inspecting - rather than dropping them back to their own page on every click.
		//
		// `wpcpm_student_view`, not `wpcpm_student`: the latter is the *notes* focus on the
		// mentor page and carries an Airtable record ID, so keeping it did nothing here
		// while the argument that actually selects a student was being dropped - a manager
		// paging the calendar on somebody else's page landed back on their own.
		foreach ( array( 'wpcpm_mentor', 'wpcpm_student_view' ) as $keep ) {
			$id = WPCPM_Request::id( $keep );

			if ( $id ) {
				$url = add_query_arg( $keep, $id, $url );
			}
		}

		$view = WPCPM_Request::key( 'wpcpm_view' );

		if ( '' !== $view ) {
			$url = add_query_arg( 'wpcpm_view', $view, $url );
		}

		return $url;
	}

	/**
	 * Render the months side by side, as many as the width holds, with one line under them that says what the marks mean.
	 * Earlier and Later stand over them only while there are months to go to.
	 *
	 * @param array        $by_day Slots keyed by day.
	 * @param string[]     $months `shown_months()`.
	 * @param string       $day    The day whose times are listed, `Y-m-d`, or ''.
	 * @param DateTimeZone $zone   Viewer's timezone.
	 * @param string       $until  The last day that can be booked, in words, or ''.
	 */
	private static function render_months( array $by_day, array $months, $day, DateTimeZone $zone, $until = '' ) {
		$all   = self::months( $by_day, $zone );
		$at    = (int) array_search( $months[0], $all, true );
		$steps = '';

		// A step moves by what is in view, and stops at the first and at the last three.
		foreach ( array(
			'prev' => array( $at > 0, max( 0, $at - self::MONTHS ), __( 'Earlier', 'wpcredits-program-manager' ) ),
			'next' => array( $at + count( $months ) < count( $all ), min( $at + self::MONTHS, count( $all ) - self::MONTHS ), __( 'Later', 'wpcredits-program-manager' ) ),
		) as $rel => $step ) {
			if ( $step[0] ) {
				$steps .= sprintf(
					'<a class="wpcpm-calendar__nav wpcpm-calendar__nav--%2$s" href="%1$s" rel="%2$s">%3$s</a>',
					esc_url( self::url( array( self::ARG_MONTH => $all[ $step[1] ] ), self::ANCHOR_MONTHS ) ),
					esc_attr( $rel ),
					esc_html( $step[2] )
				);
			}
		}

		echo '<div class="wpcpm-calendar" id="' . esc_attr( self::ANCHOR_MONTHS ) . '">';

		if ( '' !== $steps ) {
			echo '<div class="wpcpm-calendar__steps">' . $steps . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
		}

		echo '<div class="wpcpm-calendar__months">';

		foreach ( $months as $month ) {
			self::render_month( $by_day, $month, $months[0], $day, $zone );
		}

		printf(
			'</div><p class="wpcpm-calendar__legend">%1$s%2$s</p></div>',
			esc_html__( 'Days in blue have open times. The small number says how many.', 'wpcredits-program-manager' ),
			/* translators: %s: the last date a call can be booked for. */
			'' === $until ? '' : ' ' . esc_html( sprintf( __( 'You can book up to %s.', 'wpcredits-program-manager' ), $until ) )
		);
	}

	/**
	 * The last day a call can be booked for, in words: a month that is not drawn is past it, or has nothing open.
	 *
	 * The open times end with a day of the mentor's calendar (`WPCPM_Mentor_Availability::slots()`), counted in whole
	 * days, as they are there, so that the clocks changing moves nothing. For a viewer far away a time of that day may
	 * fall on their next one, and then that is the last.
	 *
	 * @param array        $schedule The mentor's schedule.
	 * @param DateTimeZone $zone     Viewer's timezone.
	 * @param array        $by_day   Slots keyed by the viewer's day, `Y-m-d`.
	 * @param int          $now      The time it is asked at, or 0 for now.
	 * @return string
	 */
	private static function last_day( array $schedule, DateTimeZone $zone, array $by_day, $now = 0 ) {
		$today = ( new DateTimeImmutable( '@' . ( (int) $now > 0 ? (int) $now : time() ) ) )->setTimezone( WPCPM_Mentor_Availability::timezone( $schedule['timezone'] ) );
		$last  = $today->setTime( 0, 0 )->modify( '+' . (int) $schedule['horizon'] . ' days' )->format( 'Y-m-d' );
		$last  = array() !== $by_day ? max( $last, (string) max( array_keys( $by_day ) ) ) : $last;

		// Noon, so that the day stands whatever the clocks do.
		return (string) wp_date( get_option( 'date_format' ), ( new DateTimeImmutable( $last . ' 12:00:00', $zone ) )->getTimestamp(), $zone );
	}

	/**
	 * Render one month: its name, its grid and, with nothing open in it, the words that say so.
	 *
	 * @param array        $by_day Slots keyed by day.
	 * @param string       $month  The month, `Y-m`.
	 * @param string       $from   The first month in view, `Y-m`.
	 * @param string       $day    The day whose times are listed, `Y-m-d`, or ''.
	 * @param DateTimeZone $zone   Viewer's timezone.
	 */
	private static function render_month( array $by_day, $month, $from, $day, DateTimeZone $zone ) {
		global $wp_locale;

		$first = new DateTimeImmutable( $month . '-01 00:00:00', $zone );
		$today = wp_date( 'Y-m-d', time(), $zone );

		printf(
			'<div class="wpcpm-calendar__block"><h4 class="wpcpm-calendar__month">%s</h4>',
			esc_html( wp_date( 'F Y', $first->getTimestamp(), $zone ) )
		);

		$start_of_week = (int) get_option( 'start_of_week', 1 );

		echo '<table class="wpcpm-calendar__grid">';
		printf(
			'<caption class="screen-reader-text">%s</caption>',
			esc_html(
				sprintf(
					/* translators: %s: month and year. */
					__( 'Days with open call slots in %s', 'wpcredits-program-manager' ),
					wp_date( 'F Y', $first->getTimestamp(), $zone )
				)
			)
		);

		echo '<thead><tr>';
		for ( $column = 0; $column < 7; $column++ ) {
			$weekday = ( $start_of_week + $column ) % 7;
			$name    = $wp_locale instanceof WP_Locale ? $wp_locale->get_weekday( $weekday ) : '';

			printf(
				'<th scope="col"><abbr title="%1$s">%2$s</abbr></th>',
				esc_attr( $name ),
				esc_html(
					$wp_locale instanceof WP_Locale
						? $wp_locale->get_weekday_initial( $name )
						: substr( $name, 0, 1 )
				)
			);
		}
		echo '</tr></thead><tbody>';

		$days_in_month = (int) $first->format( 't' );
		// How many blank cells before the 1st, given where this site's week starts.
		$lead  = ( (int) $first->format( 'w' ) - $start_of_week + 7 ) % 7;
		$cell  = 0;
		$total = $lead + $days_in_month;
		$weeks = (int) ceil( $total / 7 );

		for ( $week = 0; $week < $weeks; $week++ ) {
			echo '<tr>';

			for ( $column = 0; $column < 7; $column++ ) {
				$number = $cell - $lead + 1;
				++$cell;

				if ( $number < 1 || $number > $days_in_month ) {
					echo '<td class="wpcpm-calendar__pad"></td>';
					continue;
				}

				$date  = sprintf( '%1$s-%2$02d', $month, $number );
				$count = isset( $by_day[ $date ] ) ? count( $by_day[ $date ] ) : 0;

				$classes = array( 'wpcpm-calendar__cell' );

				if ( $count > 0 ) {
					$classes[] = 'is-open';
				}

				if ( $date === $today ) {
					$classes[] = 'is-today';
				}

				if ( $date === $day ) {
					$classes[] = 'is-picked';
				}

				printf( '<td class="%s">', esc_attr( implode( ' ', $classes ) ) );

				if ( $count > 0 ) {
					printf(
						'<a class="wpcpm-calendar__day" href="%1$s" aria-label="%2$s"%5$s><span class="wpcpm-calendar__number">%3$s</span><span class="wpcpm-calendar__slots">%4$s</span></a>',
						// The months in view stay where they are, whichever of them the day is in.
						esc_url(
							self::url(
								array(
									self::ARG_MONTH => $from,
									self::ARG_DAY   => $date,
								),
								self::ANCHOR_DAY
							)
						),
						esc_attr(
							sprintf(
								/* translators: 1: full date, 2: number of slots. */
								_n( '%1$s, %2$s slot open', '%1$s, %2$s slots open', $count, 'wpcredits-program-manager' ),
								wp_date( get_option( 'date_format' ), strtotime( $date . ' 12:00:00' ), $zone ),
								number_format_i18n( $count )
							)
						),
						esc_html( number_format_i18n( $number ) ),
						esc_html( number_format_i18n( $count ) ),
						$date === $day ? ' aria-current="true"' : ''
					);
				} else {
					printf(
						'<span class="wpcpm-calendar__day is-empty"><span class="wpcpm-calendar__number">%s</span></span>',
						esc_html( number_format_i18n( $number ) )
					);
				}

				echo '</td>';
			}

			echo '</tr>';
		}

		echo '</tbody></table>';

		$open = false;

		foreach ( array_keys( $by_day ) as $date ) {
			$open = $open || 0 === strpos( (string) $date, $month . '-' );
		}

		if ( ! $open ) {
			printf( '<p class="wpcpm-calendar__none">%s</p>', esc_html__( 'Nothing open this month.', 'wpcredits-program-manager' ) );
		}

		echo '</div>';
	}

	/**
	 * Render one day's slots, each a booking form.
	 *
	 * @param array        $by_day     Slots keyed by day.
	 * @param string       $day        Day to list, `Y-m-d`.
	 * @param DateTimeZone $zone       Viewer's timezone.
	 * @param WP_User      $student    Student the booking is for.
	 * @param bool         $on_behalf  Whether a manager is booking for somebody else.
	 */
	private static function render_day( array $by_day, $day, DateTimeZone $zone, WP_User $student, $on_behalf ) {
		echo '<div class="wpcpm-slots" id="' . esc_attr( self::ANCHOR_DAY ) . '">';

		if ( '' === $day || empty( $by_day[ $day ] ) ) {
			printf(
				'<p class="wpcpm-calls__empty">%s</p>',
				esc_html__( 'Nothing open in these months. Try later ones.', 'wpcredits-program-manager' )
			);
			echo '</div>';

			return;
		}

		printf(
			'<h5 class="wpcpm-slots__title">%s</h5>',
			esc_html( wp_date( 'l, ' . get_option( 'date_format' ), strtotime( $day . ' 12:00:00' ), $zone ) )
		);

		// The zone the times are in, set apart from the sentence around it (WordPress/WPCredits#311).
		printf(
			'<p class="wpcpm-slots__zone">%s</p>',
			sprintf(
				/* translators: %s: timezone name. */
				esc_html__( 'Times in %s.', 'wpcredits-program-manager' ),
				'<strong>' . esc_html( WPCPM_Mentor_Availability::zone_label( $zone->getName() ) ) . '</strong>'
			)
		);

		// A student who has saved none reads the site's clock, so is told before picking a time. The device hint
		// above needs scripts and a device set to another zone; this needs neither. Not for a manager booking on
		// their behalf, who is drawn no zone form to save it with.
		if ( ! $on_behalf && ! WPCPM_Mentor_Availability::has_timezone( $student->ID ) ) {
			printf(
				'<p class="wpcpm-slots__unsaved">%s</p>',
				esc_html__( 'You have not saved a timezone, so these times are in the site\'s. Choose yours under Show times in, then press Use this timezone.', 'wpcredits-program-manager' )
			);
		}

		$time_format = get_option( 'time_format' );

		printf(
			'<form class="wpcpm-slots__form" method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s" data-wpcpm-status="%3$s">',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Booking…', 'wpcredits-program-manager' ),
			esc_attr__( 'Booking your call. One moment.', 'wpcredits-program-manager' )
		);
		if ( self::parts() ) {
			echo WPCPM_UI::nonce( WPCPM_Mentor_Calls::ACTION_BOOK ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared nonce escapes its attributes.
		} else {
			wp_nonce_field( WPCPM_Mentor_Calls::ACTION_BOOK );
		}
		echo '<input type="hidden" name="action" value="' . esc_attr( WPCPM_Mentor_Calls::ACTION_BOOK ) . '" />';

		if ( $on_behalf ) {
			printf( '<input type="hidden" name="student" value="%d" />', (int) $student->ID );
		}

		if ( self::parts() ) {
			$shared = WPCPM_UI::field(
				array(
					'id'    => 'wpcpm-call-topic',
					'name'  => 'topic',
					'type'  => 'textarea',
					'label' => __( 'What would you like to discuss? (optional)', 'wpcredits-program-manager' ),
					'rows'  => 2,
					'attrs' => array(
						'maxlength'   => WPCPM_Mentor_Calls::MAX_TOPIC,
						'placeholder' => __( 'Anything you would like your mentor to prepare.', 'wpcredits-program-manager' ),
					),
					'value' => WPCPM_Mentor_Calls::kept_topic( $student->ID ),
				)
			);
			echo $shared; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared field escapes its contents.
		} else {
			printf(
				'<label class="wpcpm-slots__label" for="wpcpm-call-topic">%s</label>',
				esc_html__( 'What would you like to discuss? (optional)', 'wpcredits-program-manager' )
			);
			// A booking that lost its slot keeps the topic typed for it (1.123.58, CARD-04).
			printf(
				'<textarea class="wpcpm-slots__topic" id="wpcpm-call-topic" name="topic" rows="2" maxlength="%1$d" placeholder="%2$s">%3$s</textarea>',
				(int) WPCPM_Mentor_Calls::MAX_TOPIC,
				esc_attr__( 'Anything you would like your mentor to prepare.', 'wpcredits-program-manager' ),
				esc_textarea( WPCPM_Mentor_Calls::kept_topic( $student->ID ) )
			);

		}

		echo '<ul class="wpcpm-slots__list">';

		foreach ( $by_day[ $day ] as $slot ) {
			echo '<li class="wpcpm-slots__item">';
			if ( self::parts() ) {
				/* translators: %s: end time of the call. */
				$label  = wp_date( $time_format, $slot['start'], $zone ) . ' ' . sprintf( __( 'to %s', 'wpcredits-program-manager' ), wp_date( $time_format, $slot['end'], $zone ) );
				$shared = WPCPM_UI::button(
					array(
						'label' => $label,
						'name'  => 'start',
						'value' => (string) $slot['start'],
						'kind'  => 'secondary',
						'side'  => 'front',
					)
				);
				echo $shared; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared button escapes its contents.
			} else {
				printf(
					'<button type="submit" class="wpcpm-slots__button" name="start" value="%1$d"><span class="wpcpm-slots__time">%2$s</span> <span class="wpcpm-slots__until">%3$s</span></button>',
					(int) $slot['start'],
					esc_html( wp_date( $time_format, $slot['start'], $zone ) ),
					esc_html(
						sprintf(
						/* translators: %s: end time of the call. */
							__( 'to %s', 'wpcredits-program-manager' ),
							wp_date( $time_format, $slot['end'], $zone )
						)
					)
				);
			}
			echo '</li>';
		}

		echo '</ul>';

		// Filled in by the script when a slot is pressed. `aria-live` so the change is
		// announced, and empty in the markup so nothing is claimed before it is true.
		echo '<p class="wpcpm-slots__busy" role="status" aria-live="polite" data-wpcpm-busy-status></p>';

		echo '</form>';
		echo '</div>';
	}

	/**
	 * Render the timezone chooser.
	 *
	 * @param int          $user_id Viewer's user ID.
	 * @param DateTimeZone $zone    Current timezone.
	 */
	private static function render_timezone_form( $user_id, DateTimeZone $zone ) {
		$parts = self::parts();

		printf(
			'<form class="%1$s" method="post" action="%2$s" data-wpcpm-once data-wpcpm-busy="%3$s">',
			$parts ? 'wpcpm-calls__zone wpcpm-calls__zone--parts' : 'wpcpm-calls__zone',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Saving…', 'wpcredits-program-manager' )
		);

		if ( $parts ) {
			self::render_timezone_form_parts_body( $user_id, $zone );
			echo '</form>';

			return;
		}

		wp_nonce_field( WPCPM_Mentor_Calls::ACTION_ZONE );
		echo '<input type="hidden" name="action" value="' . esc_attr( WPCPM_Mentor_Calls::ACTION_ZONE ) . '" />';

		printf(
			'<label for="wpcpm-call-zone">%s</label>',
			esc_html__( 'Show times in', 'wpcredits-program-manager' )
		);

		// The select names the zone it shows, and its label, for the script to read, never the select's value: a site
		// zone that is a raw offset ("+05:45") is not in PHP's list, so it is printed as the one selected option first,
		// where a browser would otherwise show the list's first zone (Scan release 2, fix round).
		$shown = $zone->getName();
		$names = timezone_identifiers_list();

		printf(
			'<select id="wpcpm-call-zone" name="timezone" data-wpcpm-zone="%1$s" data-wpcpm-zone-label="%2$s">',
			esc_attr( $shown ),
			esc_attr( WPCPM_Mentor_Availability::zone_label( $shown ) )
		);

		if ( ! in_array( $shown, $names, true ) ) {
			printf(
				'<option value="%1$s"%2$s>%3$s</option>',
				esc_attr( $shown ),
				selected( true, true, false ),
				esc_html( WPCPM_Mentor_Availability::zone_label( $shown ) )
			);
		}

		foreach ( $names as $name ) {
			printf(
				'<option value="%1$s"%2$s>%3$s</option>',
				esc_attr( $name ),
				selected( $name, $zone->getName(), false ),
				esc_html( WPCPM_Mentor_Availability::zone_label( $name ) )
			);
		}
		echo '</select> ';

		printf(
			'<button type="submit" class="wpcpm-button">%s</button>',
			esc_html__( 'Use this timezone', 'wpcredits-program-manager' )
		);

		// The nudge is only worth making to somebody who has never chosen: replacing a
		// deliberate choice with the browser's guess would be worse than not helping.
		// Rendered hidden and opened by the script, which fills in both zones and puts the
		// device's zone on the one button (Scan release 2, CARD-06). The select is never
		// switched: it says the zone the slots below are drawn in, so the page never names one
		// zone over times in another. The button posts this form with `timezone` set to the
		// device's zone; it comes after the select, so its value is the one the handler reads,
		// and the page comes back with every time in that zone. With no JavaScript the hint
		// stays hidden and promises nothing. The button's words sit in `data-wpcpm-words`, as the
		// sentence's do, and never in `data-wpcpm-label`: that one is the forms script's, which
		// writes it back over a button when the page returns from the browser's cache. It is the
		// secondary button: the form's own, Use this timezone, stays its one primary button.
		if ( ! WPCPM_Mentor_Availability::has_timezone( $user_id ) ) {
			printf(
				'<span class="wpcpm-calls__zone-hint" data-wpcpm-zone-hint hidden><span data-wpcpm-zone-text data-wpcpm-words="%1$s"></span> <button type="submit" class="wpcpm-button wpcpm-button--secondary" name="timezone" value="" data-wpcpm-zone-save data-wpcpm-words="%2$s">%3$s</button></span>',
				/* translators: 1: the timezone the visitor's device is set to, 2: the timezone the times on the page are in. */
				esc_attr__( 'Your device is set to %1$s, and the times here are in %2$s.', 'wpcredits-program-manager' ),
				/* translators: %s: a timezone, such as Europe / Warsaw. */
				esc_attr__( 'Show times in %s', 'wpcredits-program-manager' ),
				esc_html__( 'Use my device\'s timezone', 'wpcredits-program-manager' )
			);
		}
		echo '</form>';
	}

	/**
	 * Render the timezone chooser body on the shared parts.
	 *
	 * @param int          $user_id Viewer's user ID.
	 * @param DateTimeZone $zone    Current timezone.
	 */
	private static function render_timezone_form_parts_body( $user_id, DateTimeZone $zone ): void {
		echo WPCPM_UI::nonce( WPCPM_Mentor_Calls::ACTION_ZONE ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared nonce escapes its attributes.
		echo '<input type="hidden" name="action" value="' . esc_attr( WPCPM_Mentor_Calls::ACTION_ZONE ) . '" />';

		$shown   = $zone->getName();
		$names   = timezone_identifiers_list();
		$options = array();

		if ( ! in_array( $shown, $names, true ) ) {
			$options[ $shown ] = WPCPM_Mentor_Availability::zone_label( $shown );
		}

		foreach ( $names as $name ) {
			$options[ $name ] = WPCPM_Mentor_Availability::zone_label( $name );
		}

		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared field, actions, intro and button escape their contents.
		echo WPCPM_UI::field(
			array(
				'id'      => 'wpcpm-call-zone',
				'name'    => 'timezone',
				'label'   => __( 'Show times in', 'wpcredits-program-manager' ),
				'type'    => 'select',
				'long'    => true,
				'value'   => $shown,
				'options' => $options,
				'data'    => array(
					'wpcpm-zone'       => $shown,
					'wpcpm-zone-label' => WPCPM_Mentor_Availability::zone_label( $shown ),
				),
			)
		);

		echo WPCPM_UI::actions(
			array(
				WPCPM_UI::button(
					array(
						'label' => __( 'Use this timezone', 'wpcredits-program-manager' ),
						'kind'  => 'quiet',
						'side'  => 'front',
					)
				),
			)
		);

		if ( ! WPCPM_Mentor_Availability::has_timezone( $user_id ) ) {
			echo '<div class="wpcpm-calls__zone-hint" data-wpcpm-zone-hint hidden>';
			echo WPCPM_UI::intro(
				'',
				'muted',
				'',
				sprintf(
					'<span data-wpcpm-zone-text data-wpcpm-words="%s"></span>',
					/* translators: 1: the timezone the visitor's device is set to, 2: the timezone the times on the page are in. */
					esc_attr__( 'Your device is set to %1$s, and the times here are in %2$s.', 'wpcredits-program-manager' )
				)
			);
			echo WPCPM_UI::button(
				array(
					'label' => __( 'Use my device\'s timezone', 'wpcredits-program-manager' ),
					'kind'  => 'secondary',
					'type'  => 'submit',
					'name'  => 'timezone',
					'value' => '',
					'side'  => 'front',
					'data'  => array(
						'wpcpm-zone-save' => true,
						/* translators: %s: a timezone, such as Europe / Warsaw. */
						'wpcpm-words'     => __( 'Show times in %s', 'wpcredits-program-manager' ),
					),
				)
			);
			echo '</div>';
		}
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/*
	 * The mentor's side
	 * --------------------------------------------------------------------
	 */

	/**
	 * Whether the Mentor Report Card's Calls and Availability views draw on the shared parts.
	 *
	 * @return bool
	 */
	private static function parts(): bool {
		return class_exists( 'WPCPM_UI', false ) && WPCPM_UI::on() && 'report-cards' === WPCPM_UI::surface();
	}

	/**
	 * Render the Calls view: every upcoming call and session in one list, then the group-session planner.
	 *
	 * @param WP_User $mentor The mentor whose page this is.
	 */
	public static function render_mentor_calls( WP_User $mentor ): void {
		wp_enqueue_style( self::STYLE );
		wp_enqueue_script( self::SCRIPT );

		if ( self::parts() ) {
			self::render_mentor_calls_parts( $mentor );

			return;
		}

		echo '<section class="wpcpm-calls wpcpm-calls--mentor wpcpm-calls--frame" id="' . esc_attr( self::ANCHOR ) . '">';
		self::render_mentor_agenda( $mentor );

		// Today's planner, opened in place by its own disclosure, which stands open when its form came back with a problem.
		echo '<div class="wpcpm-calls__col wpcpm-calls__col--planner">';
		WPCPM_Group_Sessions::render_mentor_planner( $mentor );
		echo '</div>';
		echo '</section>';
	}

	/**
	 * The Calls view on the shared parts: the agenda list, then the group-session planner.
	 *
	 * @param WP_User $mentor The mentor whose page this is.
	 */
	private static function render_mentor_calls_parts( WP_User $mentor ): void {
		echo '<section class="wpcpm-calls wpcpm-calls--mentor wpcpm-calls--frame" id="' . esc_attr( self::ANCHOR ) . '">';
		self::render_mentor_agenda_parts( $mentor );

		echo '<div class="wpcpm-calls__col wpcpm-calls__col--planner">';
		WPCPM_Group_Sessions::render_mentor_planner( $mentor );
		echo '</div>';
		echo '</section>';
	}

	/**
	 * Render the Availability view: the card that says the hours in a sentence, then the editor.
	 *
	 * @param WP_User $mentor The mentor whose page this is.
	 */
	public static function render_mentor_availability( WP_User $mentor ): void {
		wp_enqueue_style( self::STYLE );
		wp_enqueue_script( self::SCRIPT );

		if ( self::parts() ) {
			self::render_mentor_availability_parts( $mentor );

			return;
		}

		$own       = get_current_user_id() === (int) $mentor->ID;
		$sentence  = WPCPM_Mentor_Availability::sentence( (int) $mentor->ID );
		$title     = $own ? __( 'Your hours for calls', 'wpcredits-program-manager' ) : __( 'Their hours for calls', 'wpcredits-program-manager' );
		$not_known = $own
			? __( 'Your hours are not published yet, so students cannot book a call.', 'wpcredits-program-manager' )
			: __( 'The mentor\'s hours are not published yet, so students cannot book a call.', 'wpcredits-program-manager' );

		echo '<div class="wpcpm-hourscard">';
		printf( '<h3 class="wpcpm-hourscard__title">%s</h3>', esc_html( $title ) );
		printf( '<p class="wpcpm-hourscard__line">%s</p>', esc_html__( 'Students book from these; a group session blocks its time.', 'wpcredits-program-manager' ) );
		printf( '<p class="wpcpm-hourscard__sentence">%s</p>', esc_html( '' !== $sentence ? $sentence : $not_known ) );
		echo '</div>';

		WPCPM_Mentor_Availability::render_editor( $mentor );
		WPCPM_Mentor_Days_Away::render( $mentor );
		echo WPCPM_Mentor_Places::render( $mentor ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Mentor_Places::render().
	}

	/**
	 * The Availability view on the shared parts: the hours card, then the editor.
	 *
	 * @param WP_User $mentor The mentor whose page this is.
	 */
	private static function render_mentor_availability_parts( WP_User $mentor ): void {
		$own       = get_current_user_id() === (int) $mentor->ID;
		$sentence  = WPCPM_Mentor_Availability::sentence( (int) $mentor->ID );
		$title     = $own ? __( 'Your hours for calls', 'wpcredits-program-manager' ) : __( 'Their hours for calls', 'wpcredits-program-manager' );
		$not_known = $own
			? __( 'Your hours are not published yet, so students cannot book a call.', 'wpcredits-program-manager' )
			: __( 'The mentor\'s hours are not published yet, so students cannot book a call.', 'wpcredits-program-manager' );

		echo '<section class="wpcpm-hourscard wpcpm-hourscard--parts">';
		echo WPCPM_UI::heading( $title, 'h3' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::heading().
		echo WPCPM_UI::intro( __( 'Students book from these; a group session blocks its time.', 'wpcredits-program-manager' ), 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
		printf( '<p class="wpcpm-hourscard__sentence">%s</p>', esc_html( '' !== $sentence ? $sentence : $not_known ) );
		echo '</section>';

		WPCPM_Mentor_Availability::render_editor( $mentor );
		WPCPM_Mentor_Days_Away::render( $mentor );
		echo WPCPM_Mentor_Places::render( $mentor ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Mentor_Places::render().
	}

	/**
	 * A mentor's upcoming one-to-one calls and group sessions, sorted soonest first with ties kept in store order.
	 *
	 * @param WP_User $mentor The mentor whose calls these are.
	 * @return array[] Each holding `call`, `facts` and `position`.
	 */
	private static function mentor_upcoming( WP_User $mentor ): array {
		$upcoming = array();

		foreach ( WPCPM_Mentor_Calls::for_mentor( $mentor->ID, true ) as $position => $call ) {
			$upcoming[] = array(
				'call'     => $call,
				'facts'    => WPCPM_Mentor_Calls::details( $call ),
				'position' => (int) $position,
			);
		}

		// Soonest first, whatever order the store gave them; two that start together keep the store's order.
		usort(
			$upcoming,
			static function ( array $a, array $b ): int {
				$by_start = (int) $a['facts']['start'] <=> (int) $b['facts']['start'];

				return 0 !== $by_start ? $by_start : $a['position'] <=> $b['position'];
			}
		);

		return $upcoming;
	}

	/**
	 * The Calls view's one list: the mentor's upcoming one-to-one calls and group sessions, in date order.
	 *
	 * Each row is a date tile, the title over its time range and length in the reader's zone, and the controls that
	 * call has: a call's cancel, a session's attendees, note, change and cancel.
	 *
	 * @param WP_User $mentor The mentor whose calls these are.
	 */
	private static function render_mentor_agenda( WP_User $mentor ): void {
		$zone     = WPCPM_Mentor_Availability::viewer_timezone( $mentor->ID );
		$upcoming = self::mentor_upcoming( $mentor );

		echo '<div class="wpcpm-calls__col wpcpm-calls__col--diary wpcpm-agenda">';

		printf(
			'<h3 class="wpcpm-agenda__name">%1$s <span class="wpcpm-calls__count">%2$s</span></h3>',
			esc_html__( 'This week and later', 'wpcredits-program-manager' ),
			esc_html( number_format_i18n( count( $upcoming ) ) )
		);

		self::render_message();

		if ( empty( $upcoming ) ) {
			// `wpcpm-calls__empty`, never the shared `wpcpm-dashboard__empty`: the theme's dashboard script anchors its
			// search toolbar on the first of those.
			$empty = WPCPM_Mentor_Availability::is_published( $mentor->ID )
				? __( 'Nothing booked yet. Students pick from the hours you set under Availability.', 'wpcredits-program-manager' )
				: __( 'Nothing booked yet. Set your availability and your students can start picking times.', 'wpcredits-program-manager' );

			printf( '<p class="wpcpm-calls__empty">%s</p>', esc_html( $empty ) );
		} else {
			echo '<ul class="wpcpm-agenda__list">';

			foreach ( $upcoming as $row ) {
				self::render_agenda_row( $row['call'], $row['facts'], $zone );
			}

			echo '</ul>';
		}

		echo '</div>';
	}

	/**
	 * A row's time beside its date tile: the start and end times alone, since the tile holds the date, or the
	 * calendar's whole range, both dates, when the call crosses midnight on the reader's clock.
	 *
	 * @param int          $start UTC timestamp.
	 * @param int          $end   UTC timestamp.
	 * @param DateTimeZone $zone  The reader's time zone.
	 * @return string
	 */
	private static function agenda_time( int $start, int $end, DateTimeZone $zone ): string {
		if ( wp_date( 'Y-m-d', $start, $zone ) !== wp_date( 'Y-m-d', $end, $zone ) ) {
			return WPCPM_Mentor_Calls::format_range( $start, $end, $zone );
		}

		$time_format = (string) get_option( 'time_format' );

		return sprintf(
			/* translators: 1: start time, 2: end time. Joined by the word "to", not a hyphen: WordPress would texturize a spaced hyphen into an en dash once this renders on the page. */
			__( '%1$s to %2$s', 'wpcredits-program-manager' ),
			wp_date( $time_format, $start, $zone ),
			wp_date( $time_format, $end, $zone )
		);
	}

	/**
	 * One row of the Calls view's list.
	 *
	 * @param WP_Post      $call  The call or session.
	 * @param array        $facts From `WPCPM_Mentor_Calls::details()`.
	 * @param DateTimeZone $zone  The reader's time zone.
	 */
	private static function render_agenda_row( WP_Post $call, array $facts, DateTimeZone $zone ): void {
		$minutes = max( 1, (int) round( ( (int) $facts['end'] - (int) $facts['start'] ) / MINUTE_IN_SECONDS ) );
		$topic   = trim( (string) $facts['topic'] );

		if ( $facts['is_group'] ) {
			$title = '' !== $topic ? $topic : __( 'Group session', 'wpcredits-program-manager' );
		} else {
			$title = sprintf(
				/* translators: %s: the student's name. */
				__( 'Call with %s', 'wpcredits-program-manager' ),
				'' !== $facts['name'] ? $facts['name'] : __( 'Unnamed student', 'wpcredits-program-manager' )
			);
		}

		echo '<li class="wpcpm-agenda__row">';
		echo WPCPM_Report_Card_Frame::date_tile( (int) $facts['start'], $zone ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by the frame, which escapes what it interpolates.
		echo '<div class="wpcpm-agenda__text">';
		printf( '<p class="wpcpm-agenda__title">%s</p>', esc_html( $title ) );
		printf(
			'<p class="wpcpm-agenda__when"><time datetime="%1$s">%2$s</time><span>%3$s</span>',
			esc_attr( gmdate( 'c', (int) $facts['start'] ) ),
			esc_html( self::agenda_time( (int) $facts['start'], (int) $facts['end'], $zone ) ),
			esc_html(
				sprintf(
					/* translators: %s: number of minutes. */
					_n( '%s minute', '%s minutes', $minutes, 'wpcredits-program-manager' ),
					number_format_i18n( $minutes )
				)
			)
		);

		if ( $facts['is_group'] ) {
			printf(
				'<span>%s</span>',
				esc_html(
					sprintf(
						/* translators: 1: places taken, 2: places in total. */
						__( '%1$s of %2$s places taken', 'wpcredits-program-manager' ),
						number_format_i18n( count( $facts['attendees'] ) ),
						number_format_i18n( $facts['capacity'] )
					)
				)
			);
		}

		echo '</p>';

		if ( $facts['is_group'] ) {
			// A session keeps the controls the sessions list gave it: who has joined, the note, the change, the cancel.
			WPCPM_Group_Sessions::render_mentor_controls( $call, $facts );
		} else {
			// The student booked on their own clock; the mentor reading a time wants to know when it is for them.
			if ( '' !== $facts['zone'] && $facts['zone'] !== $zone->getName() ) {
				printf(
					'<p class="wpcpm-call__their-zone">%s</p>',
					esc_html(
						sprintf(
							/* translators: 1: time on the student's clock, 2: timezone name. */
							__( 'For them: %1$s (%2$s)', 'wpcredits-program-manager' ),
							wp_date( get_option( 'time_format' ), $facts['start'], WPCPM_Mentor_Availability::timezone( $facts['zone'] ) ),
							WPCPM_Mentor_Availability::zone_label( $facts['zone'] )
						)
					)
				);
			}

			if ( '' !== $topic ) {
				printf( '<p class="wpcpm-call__topic">%s</p>', esc_html( $topic ) );
			}

			if ( WPCPM_Mentor_Calls::user_can_cancel( $call ) ) {
				self::render_cancel_form( $call, $facts );
			}
		}

		echo '</div>';
		echo '</li>';
	}

	/**
	 * The Calls view's one list on the shared parts: upcoming calls and group sessions, in date order.
	 *
	 * @param WP_User $mentor The mentor whose calls these are.
	 */
	private static function render_mentor_agenda_parts( WP_User $mentor ): void {
		$zone     = WPCPM_Mentor_Availability::viewer_timezone( $mentor->ID );
		$upcoming = self::mentor_upcoming( $mentor );

		echo '<div class="wpcpm-calls__col wpcpm-calls__col--diary wpcpm-agenda wpcpm-agenda--parts">';

		printf(
			'<h3 class="wpcpm-agenda__name">%1$s <span class="wpcpm-calls__count">%2$s</span></h3>',
			esc_html__( 'This week and later', 'wpcredits-program-manager' ),
			esc_html( number_format_i18n( count( $upcoming ) ) )
		);

		self::render_message_parts();

		if ( empty( $upcoming ) ) {
			$empty = WPCPM_Mentor_Availability::is_published( $mentor->ID )
				? __( 'Nothing booked yet. Students pick from the hours you set under Availability.', 'wpcredits-program-manager' )
				: __( 'Nothing booked yet. Set your availability and your students can start picking times.', 'wpcredits-program-manager' );

			echo WPCPM_UI::list_empty( $empty ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::list_empty().
		} else {
			$meeting = trim( (string) WPCPM_Mentor_Availability::meeting_place( $mentor->ID ) );

			echo WPCPM_UI::intro( WPCPM_Mentor_Availability::zone_sentence( (int) $mentor->ID, get_current_user_id() === (int) $mentor->ID ? 'own' : 'mentor' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
			echo '<ul class="wpcpm-agenda__list">';

			foreach ( $upcoming as $row ) {
				self::render_agenda_row_parts( $row['call'], $row['facts'], $zone, $meeting );
			}

			echo '</ul>';
		}

		echo '</div>';
	}

	/**
	 * A row's time on the shared parts, keeping each date or clock range whole.
	 *
	 * @param int          $start UTC timestamp.
	 * @param int          $end   UTC timestamp.
	 * @param DateTimeZone $zone  The reader's time zone.
	 * @return string Escaped markup.
	 */
	private static function agenda_time_html( int $start, int $end, DateTimeZone $zone ): string {
		$range = self::agenda_time( $start, $end, $zone );

		if ( wp_date( 'Y-m-d', $start, $zone ) === wp_date( 'Y-m-d', $end, $zone ) ) {
			return WPCPM_UI::whole( $range );
		}

		$moments = WPCPM_Mentor_Calls::range_moments( $start, $end, $zone );
		$from    = (string) ( $moments['from'] ?? '' );
		$to      = (string) ( $moments['to'] ?? '' );
		$between = strlen( $range ) - strlen( $from ) - strlen( $to );

		if ( '' !== $from && '' !== $to && $between > 0 && 0 === strpos( $range, $from ) && substr( $range, -strlen( $to ) ) === $to ) {
			return WPCPM_UI::whole( $from ) . esc_html( substr( $range, strlen( $from ), $between ) ) . WPCPM_UI::whole( $to );
		}

		return WPCPM_UI::whole( $range );
	}

	/**
	 * One row of the Calls view's list on the shared parts.
	 *
	 * @param WP_Post      $call    The call or session.
	 * @param array        $facts   From `WPCPM_Mentor_Calls::details()`.
	 * @param DateTimeZone $zone    The reader's time zone.
	 * @param string       $meeting The mentor's meeting link, which every call and session of theirs is held at, or ''.
	 */
	private static function render_agenda_row_parts( WP_Post $call, array $facts, DateTimeZone $zone, string $meeting ): void {
		$minutes = max( 1, (int) round( ( (int) $facts['end'] - (int) $facts['start'] ) / MINUTE_IN_SECONDS ) );
		$topic   = trim( (string) $facts['topic'] );

		if ( $facts['is_group'] ) {
			$title = '' !== $topic ? $topic : __( 'Group session', 'wpcredits-program-manager' );
		} else {
			$title = sprintf(
				/* translators: %s: the student's name. */
				__( 'Call with %s', 'wpcredits-program-manager' ),
				'' !== $facts['name'] ? $facts['name'] : __( 'Unnamed student', 'wpcredits-program-manager' )
			);
		}

		$meta = array(
			array(
				'html' => sprintf(
					'<time datetime="%1$s">%2$s</time>',
					esc_attr( gmdate( 'c', (int) $facts['start'] ) ),
					self::agenda_time_html( (int) $facts['start'], (int) $facts['end'], $zone )
				),
			),
			sprintf(
				/* translators: %s: number of minutes. */
				_n( '%s minute', '%s minutes', $minutes, 'wpcredits-program-manager' ),
				number_format_i18n( $minutes )
			),
		);

		if ( $facts['is_group'] ) {
			$meta[] = sprintf(
				/* translators: 1: places taken, 2: places in total. */
				__( '%1$s of %2$s places taken', 'wpcredits-program-manager' ),
				number_format_i18n( count( $facts['attendees'] ) ),
				number_format_i18n( $facts['capacity'] )
			);
		} elseif ( '' !== $facts['zone'] && $facts['zone'] !== $zone->getName() ) {
			$meta[] = sprintf(
				/* translators: 1: time on the student's clock, 2: timezone name. */
				__( 'For them: %1$s (%2$s)', 'wpcredits-program-manager' ),
				wp_date( get_option( 'time_format' ), $facts['start'], WPCPM_Mentor_Availability::timezone( $facts['zone'] ) ),
				WPCPM_Mentor_Availability::zone_label( $facts['zone'] )
			);
		}

		if ( '' !== $meeting ) {
			$meta[] = array(
				'html' => sprintf(
					'<a class="wpcpm-agenda__meeting" href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a> %3$s',
					esc_url( $meeting ),
					esc_html__( 'Open the meeting link', 'wpcredits-program-manager' ),
					esc_html__( '(opens in a new tab)', 'wpcredits-program-manager' )
				),
			);
		}

		echo '<li class="wpcpm-agenda__row">';
		echo WPCPM_Report_Card_Frame::date_tile( (int) $facts['start'], $zone, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by the frame, which escapes what it interpolates.
		echo '<div class="wpcpm-agenda__text">';
		echo '<p class="wpcpm-agenda__title">' . WPCPM_UI::breakable( $title ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::breakable().
		echo WPCPM_UI::facts_line( $meta, 'wpcpm-agenda__facts' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::facts_line() and agenda_time_html().

		if ( $facts['is_group'] ) {
			WPCPM_Group_Sessions::render_mentor_controls( $call, $facts );
		} else {
			if ( '' !== $topic ) {
				echo WPCPM_UI::note( $topic ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::note().
			}

			if ( WPCPM_Mentor_Calls::user_can_cancel( $call ) ) {
				self::render_cancel_form_parts( $call, $facts, $title );
			}
		}

		echo '</div>';
		echo '</li>';
	}

	/*
	 * Shared
	 * --------------------------------------------------------------------
	 */

	/**
	 * Render a list of calls with a cancel control on each.
	 *
	 * @param WP_Post[]    $calls Calls, soonest first.
	 * @param DateTimeZone $zone  Viewer's timezone.
	 * @param string       $side  `mentor` or `student`, deciding whose name is shown.
	 */
	private static function render_call_list( array $calls, DateTimeZone $zone, $side ) {
		echo '<ul class="wpcpm-calls__list">';

		foreach ( $calls as $call ) {
			$facts = WPCPM_Mentor_Calls::details( $call );

			echo '<li class="wpcpm-call">';

			echo '<div class="wpcpm-call__when">';
			printf(
				'<time class="wpcpm-call__time" datetime="%1$s">%2$s</time>',
				esc_attr( gmdate( 'c', $facts['start'] ) ),
				esc_html( WPCPM_Mentor_Calls::format_range( $facts['start'], $facts['end'], $zone ) )
			);
			printf(
				'<span class="wpcpm-call__relative">%s</span>',
				esc_html( WPCPM_Mentor_Calls::relative( $facts['start'] ) )
			);
			echo '</div>';

			if ( 'mentor' === $side && $facts['is_group'] ) {
				// A session in the diary is the session, not a student: it carries no student's name,
				// and read as a call it showed as "Unnamed student" (the deep check of 1.109.1,
				// SESSIONS-12). Who is on it is in the sessions list under this one.
				printf( '<p class="wpcpm-call__who">%s</p>', esc_html__( 'Group session', 'wpcredits-program-manager' ) );
				printf(
					'<p class="wpcpm-sessions__places">%s</p>',
					esc_html(
						sprintf(
							/* translators: 1: places taken, 2: places in total. */
							__( '%1$s of %2$s places taken', 'wpcredits-program-manager' ),
							number_format_i18n( count( $facts['attendees'] ) ),
							number_format_i18n( $facts['capacity'] )
						)
					)
				);
			} elseif ( 'mentor' === $side ) {
				$name = '' !== $facts['name'] ? $facts['name'] : __( 'Unnamed student', 'wpcredits-program-manager' );

				printf( '<p class="wpcpm-call__who">%s</p>', esc_html( $name ) );

				// The student booked on their own clock; a mentor reading "09:00" wants to
				// know that was 13:45 where the student is, or the call gets rescheduled
				// over a misunderstanding.
				if ( '' !== $facts['zone'] && $facts['zone'] !== $zone->getName() ) {
					printf(
						'<p class="wpcpm-call__their-zone">%s</p>',
						esc_html(
							sprintf(
								/* translators: 1: time on the student's clock, 2: timezone name. */
								__( 'For them: %1$s (%2$s)', 'wpcredits-program-manager' ),
								wp_date( get_option( 'time_format' ), $facts['start'], WPCPM_Mentor_Availability::timezone( $facts['zone'] ) ),
								WPCPM_Mentor_Availability::zone_label( $facts['zone'] )
							)
						)
					);
				}
			} else {
				$mentor = get_user_by( 'id', $facts['mentor_id'] );

				if ( $mentor instanceof WP_User ) {
					printf(
						'<p class="wpcpm-call__who">%s</p>',
						esc_html(
							sprintf(
								/* translators: %s: mentor's name. */
								__( 'With %s', 'wpcredits-program-manager' ),
								$mentor->display_name
							)
						)
					);
				}
			}

			if ( '' !== $facts['topic'] ) {
				printf(
					'<p class="wpcpm-call__topic">%s</p>',
					esc_html( $facts['topic'] )
				);
			}

			if ( WPCPM_Mentor_Calls::user_can_cancel( $call ) ) {
				self::render_cancel_form( $call, $facts );
			}

			echo '</li>';
		}

		echo '</ul>';
	}

	/**
	 * A call's cancel control: one button, with the question a session or a call is asked.
	 *
	 * @param WP_Post $call  The call or session.
	 * @param array   $facts From `WPCPM_Mentor_Calls::details()`.
	 */
	private static function render_cancel_form( WP_Post $call, array $facts ): void {
		printf(
			'<form class="wpcpm-call__cancel" method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s">',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Canceling…', 'wpcredits-program-manager' )
		);
		wp_nonce_field( WPCPM_Mentor_Calls::ACTION_CANCEL . '_' . $call->ID );
		echo '<input type="hidden" name="action" value="' . esc_attr( WPCPM_Mentor_Calls::ACTION_CANCEL ) . '" />';
		printf( '<input type="hidden" name="call" value="%d" />', (int) $call->ID );
		printf(
			'<button type="submit" class="wpcpm-call__cancel-button" data-wpcpm-confirm="%1$s">%2$s</button>',
			esc_attr(
				// A session is canceled for everybody on it, and its question says so, as
				// the sessions list's own Cancel does (SESSIONS-12).
				self::cancel_question( $facts )
			),
			esc_html__( 'Cancel', 'wpcredits-program-manager' )
		);
		echo '</form>';
	}

	/**
	 * What a call's Cancel asks first. The slot of a call on a day the mentor is away is not offered again, so its question
	 * does not say it is.
	 *
	 * @param array $facts From `WPCPM_Mentor_Calls::details()`.
	 * @return string
	 */
	private static function cancel_question( array $facts ): string {
		if ( $facts['is_group'] ) {
			return __( 'Cancel this session for everybody on it?', 'wpcredits-program-manager' );
		}

		return WPCPM_Mentor_Days_Away::falls_on( (int) $facts['mentor_id'], (int) $facts['start'] )
			? __( 'Cancel this call?', 'wpcredits-program-manager' )
			: __( 'Cancel this call? The slot goes back on the calendar.', 'wpcredits-program-manager' );
	}

	/**
	 * A call's cancel control on the shared parts: who gets an email, then a quiet red button with a unique nonce (no
	 * id attribute).
	 *
	 * @param WP_Post $call    The call or session.
	 * @param array   $facts   From `WPCPM_Mentor_Calls::details()`.
	 * @param string  $context Screen-reader context naming the call.
	 */
	private static function render_cancel_form_parts( WP_Post $call, array $facts, string $context ): void {
		echo self::cancel_form( $call, $facts, $context, __( 'Cancel', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in cancel_form().
	}

	/**
	 * The same control as markup, with the words its button says, for a card that is not a list of calls.
	 *
	 * @param WP_Post $call    The call or session.
	 * @param array   $facts   From `WPCPM_Mentor_Calls::details()`.
	 * @param string  $context Screen-reader context naming the call.
	 * @param string  $label   The button's words.
	 * @return string Escaped markup.
	 */
	public static function cancel_form( WP_Post $call, array $facts, string $context, string $label ): string {
		$form = sprintf(
			'<form class="wpcpm-call__cancel" method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s">',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Canceling…', 'wpcredits-program-manager' )
		)
			. WPCPM_UI::nonce( WPCPM_Mentor_Calls::ACTION_CANCEL . '_' . $call->ID )
			. '<input type="hidden" name="action" value="' . esc_attr( WPCPM_Mentor_Calls::ACTION_CANCEL ) . '" />'
			. sprintf( '<input type="hidden" name="call" value="%d" />', (int) $call->ID )
			. WPCPM_UI::intro( WPCPM_Mentor_Calls::cancel_line( $call, $facts ) )
			. WPCPM_UI::button(
				array(
					'label'   => $label,
					'kind'    => 'quiet-danger',
					'confirm' => self::cancel_question( $facts ),
					'context' => $context,
					'side'    => 'front',
				)
			)
			. '</form>';

		return WPCPM_UI::actions( array( $form ) );
	}

	/**
	 * Render the outcome of a booking or cancellation, if there was one.
	 */
	private static function render_message() {
		$message = WPCPM_Mentor_Calls::message( WPCPM_Mentor_Calls::status(), WPCPM_Mentor_Calls::args() );

		if ( empty( $message ) ) {
			return;
		}

		echo WPCPM_Dashboard_Card::message( $message[0], $message[1], 'wpcpm-notes__message' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WPCPM_Dashboard_Card::message() escapes what it prints.
	}

	/**
	 * Render the outcome of a booking or cancellation on the shared parts.
	 */
	private static function render_message_parts(): void {
		$message = WPCPM_Mentor_Calls::message( WPCPM_Mentor_Calls::status(), WPCPM_Mentor_Calls::args() );

		if ( empty( $message ) ) {
			return;
		}

		if ( class_exists( 'WPCPM_Dashboard_Card' ) ) {
			echo WPCPM_Dashboard_Card::message( $message[0], $message[1] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Dashboard_Card::message().

			return;
		}

		$tone = in_array( $message[0], array( 'success', 'info', 'warning', 'error' ), true ) ? (string) $message[0] : 'info';
		$role = 'error' === $tone ? 'alert' : 'status';

		printf(
			'<p class="wpcpm-dashboard__message wpcpm-dashboard__message--%1$s is-%1$s" role="%2$s" tabindex="-1" data-wpcpm-card-message>%3$s</p>',
			esc_attr( $tone ),
			esc_attr( $role ),
			esc_html( $message[1] )
		);
	}
}
