<?php
/**
 * The Mentor Report Card's card about the hours a mentor gave.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * On the Overview, while the site asks (`WPCPM_Mentor_Hours::asks()`): the year's total, the question about the month just
 * ended, then the other months the mentor was asked about or answered, each of the last twelve with a link that opens it in
 * the same form: **Answer** for one they missed, **Change** for one they answered.
 *
 * Only the mentor answers, about themselves. An Administrator who reads somebody else's card sees the answers and no form.
 * Nothing is kept until **Save**, and nobody is emailed. Every link and the form work without JavaScript.
 */
final class WPCPM_Mentor_Hours_Card {

	/** The form's action. */
	const ACTION = 'wpcpm_mentor_hours';

	/** The card's anchor. */
	const ANCHOR = 'wpcpm-hours';

	/** The argument of the address that names the month whose answer is open in the form. */
	const ARG_MONTH = 'wpcpm_hours_month';

	/** Where the outcome of a save waits for the next page. */
	private const CHANNEL = 'mentor-hours';

	/** The ids of the form's two questions. */
	private const ID_HOURS = 'wpcpm-hours-given';
	private const ID_AREAS = 'wpcpm-hours-area';

	/** What a posted area may look like; it is then looked up among those offered. */
	private const AREA = '/^[^\x00-\x1F\x7F]{1,200}$/Du';

	/**
	 * Register the form's handler.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
	}

	/*
	 * Saving
	 * --------------------------------------------------------------------
	 */

	/**
	 * Keep a mentor's answer for a month.
	 */
	public static function handle(): void {
		$mentor = WPCPM_Request::posted_id( 'mentor' );
		$month  = (string) WPCPM_Request::posted_text( 'month' );

		check_admin_referer( self::ACTION . '_' . $mentor . '_' . $month );

		if ( $mentor <= 0 || get_current_user_id() !== $mentor ) {
			wp_die( esc_html__( 'You can only save your own hours.', 'wpcredits-program-manager' ), 403 );
		}

		$record = WPCPM_Mentor_Hours::asks() ? WPCPM_Mentor_Hours::record_of( $mentor ) : null;

		if ( null === $record || ! in_array( $month, WPCPM_Mentor_Hours::open_months( $record, WPCPM_Mentor_Hours::now() ), true ) ) {
			self::leave( 'error', __( 'Nothing was saved: the site does not ask you about that month.', 'wpcredits-program-manager' ) );
		}

		$form  = self::kept_form( $mentor, $month );
		$typed = array(
			'hours' => trim( (string) WPCPM_Request::posted_text( 'hours' ) ),
			'areas' => WPCPM_Request::posted_list( 'areas', self::AREA ),
		);

		if ( WPCPM_People_Freeze::holds() ) {
			WPCPM_Flash::keep( $form, $typed, array(), WPCPM_People_Freeze::kept_for( WPCPM_Flash::KEPT_FOR ) );
			self::leave( 'error', WPCPM_People_Freeze::sentence(), $month );
		}

		// Whatever comes of this save, what an earlier one was refused with is over.
		WPCPM_Flash::forget( $form );

		$hours    = WPCPM_Mentor_Hours::read( $typed['hours'] );
		$problems = array();

		if ( null === $hours ) {
			$problems['hours'] = __( 'Enter a number from 0 to 200, in half hours, such as 3.5.', 'wpcredits-program-manager' );
		}

		if ( count( $typed['areas'] ) > WPCPM_Mentor_Hours::AREAS ) {
			$problems['areas'] = __( 'Choose three areas at the most.', 'wpcredits-program-manager' );
		} elseif ( array() !== array_diff( $typed['areas'], self::offered( $record, $month ) ) ) {
			$problems['areas'] = __( 'Choose areas from this list.', 'wpcredits-program-manager' );
		}

		if ( array() !== $problems ) {
			WPCPM_Flash::keep( $form, $typed, $problems );
			self::leave( '', '', $month );
		}

		$done = WPCPM_Mentor_Hours::keep( (int) $record['post_id'], $mentor, $month, (float) $hours, $typed['areas'] );

		if ( is_wp_error( $done ) ) {
			WPCPM_Flash::keep( $form, $typed );
			self::leave( 'error', __( 'Your hours could not be saved. What you typed is still here: press Save again.', 'wpcredits-program-manager' ), $month );
		}

		self::leave(
			'success',
			sprintf(
				/* translators: 1: a month and its year, 2: a number of hours, such as "3.5 hours". */
				__( 'Saved for %1$s: %2$s. To correct it, press Change beside the month.', 'wpcredits-program-manager' ),
				WPCPM_Mentor_Hours::month_words( $month ),
				WPCPM_Mentor_Hours::words( (float) $hours )
			)
		);
	}

	/**
	 * Go back to the card with an outcome.
	 *
	 * @param string $tone  The message's tone.
	 * @param string $text  The message, '' when the form says it.
	 * @param string $month The month whose form is to be open, '' for the card as it stands.
	 */
	private static function leave( string $tone, string $text, string $month = '' ): void {
		if ( '' !== $text ) {
			WPCPM_Flash::set(
				self::CHANNEL,
				array(
					'tone' => $tone,
					'text' => $text,
				)
			);
		}

		$url = self::url( $month );

		wp_safe_redirect( '' !== $url ? $url : home_url( '/' ) );
		exit;
	}

	/**
	 * The card's address on the reader's own Mentor Report Card.
	 *
	 * @param string $month The month whose form is open, or ''.
	 */
	private static function url( string $month = '' ): string {
		return WPCPM_Mentors_Dashboard::view_card_url( 'hours', 0, self::ANCHOR, '' !== $month ? array( self::ARG_MONTH => $month ) : array() );
	}

	/**
	 * What a refused save is kept under.
	 *
	 * @param int    $mentor The mentor's account.
	 * @param string $month  The month.
	 */
	private static function kept_form( int $mentor, string $month ): string {
		return self::CHANNEL . ':' . $mentor . ':' . $month;
	}

	/**
	 * The areas the form offers for a month: the mentor's, and those the month's answer already names. One that both have
	 * is written as the answer has it, so that its tick stays when the letter case changed on the record.
	 *
	 * @param array  $record The mentor's record.
	 * @param string $month  The month.
	 * @return string[]
	 */
	private static function offered( array $record, string $month ): array {
		$named = WPCPM_Mentor_Hours::given( $record['given'] )[ $month ]['areas'] ?? array();
		$named = array_combine( array_map( 'strtolower', $named ), $named );
		$areas = array();

		foreach ( WPCPM_Mentor_Hours::areas_of( $record ) as $area ) {
			$areas[] = $named[ strtolower( $area ) ] ?? $area;
		}

		return WPCPM_Mentor_Hours::names( array_merge( $areas, array_values( $named ) ) );
	}

	/*
	 * The card
	 * --------------------------------------------------------------------
	 */

	/**
	 * The card, or '' when there is nothing to ask and nothing to show.
	 *
	 * @param WP_User $mentor The mentor whose Mentor Report Card is open.
	 * @param WP_User $viewer Who reads it.
	 * @return string Escaped markup.
	 */
	public static function render( WP_User $mentor, WP_User $viewer ): string {
		$record = WPCPM_Mentor_Hours::asks() ? WPCPM_Mentor_Hours::record_of( (int) $mentor->ID ) : null;

		if ( null === $record ) {
			return '';
		}

		$now    = WPCPM_Mentor_Hours::now();
		$own    = (int) $mentor->ID === (int) $viewer->ID;
		$given  = WPCPM_Mentor_Hours::given( $record['given'] );
		$last   = WPCPM_Mentor_Hours::ended( $now, 1 )[0];
		$months = WPCPM_Mentor_Hours::open_months( $record, $now );
		$asked  = in_array( $last, $months, true );
		$rows   = $given + array_fill_keys( $months, null );

		if ( array() === $rows ) {
			return '';
		}

		krsort( $rows );

		$open = $own ? WPCPM_Request::text( self::ARG_MONTH ) : '';

		if ( ! in_array( $open, $months, true ) ) {
			$open = $own && $asked && ! isset( $given[ $last ] ) ? $last : '';
		}

		$out = WPCPM_UI::card_open(
			array(
				'id'    => self::ANCHOR,
				'title' => $own ? __( 'Hours you gave', 'wpcredits-program-manager' ) : __( 'Hours they gave', 'wpcredits-program-manager' ),
			)
		);

		if ( $own ) {
			$said = WPCPM_Flash::take( self::CHANNEL );
			$out .= is_array( $said ) && isset( $said['tone'], $said['text'] ) ? WPCPM_Dashboard_Card::message( (string) $said['tone'], (string) $said['text'] ) : '';
		}

		$can  = $own ? $months : array();
		$out .= self::year( $given, substr( $last, 0, 4 ), $own );

		if ( '' !== $open ) {
			$out .= self::form( $record, $open, $given[ $open ] ?? null, $open === $last, $now );
			unset( $rows[ $open ] );
		} elseif ( $asked ) {
			$out .= WPCPM_UI::list_open( array( 'facts' => 'under' ) ) . self::row( $last, $rows[ $last ], in_array( $last, $can, true ) ) . WPCPM_UI::list_close();
			unset( $rows[ $last ] );
		}

		if ( array() !== $rows ) {
			$count  = number_format_i18n( count( $rows ) );
			$missed = count( $rows ) - count( array_filter( $rows ) );

			$out .= WPCPM_UI::inner_open(
				array(
					'title'  => __( 'Other months', 'wpcredits-program-manager' ),
					/* translators: 1: how many months have no answer, 2: how many months are listed. */
					'second' => $missed > 0 ? sprintf( __( '%1$s of %2$s not answered', 'wpcredits-program-manager' ), number_format_i18n( $missed ), $count ) : $count,
				)
			) . WPCPM_UI::list_open( array( 'facts' => 'under' ) );

			foreach ( $rows as $month => $answer ) {
				$out .= self::row( $month, $answer, in_array( $month, $can, true ) );
			}

			$out .= WPCPM_UI::list_close() . WPCPM_UI::inner_close();
		}

		return $out . WPCPM_UI::card_close();
	}

	/**
	 * The line with the calendar year's total, or '' when the year has no answer.
	 *
	 * @param array  $given The answers.
	 * @param string $year  The year of the month just ended.
	 * @param bool   $own   Whether the mentor reads it.
	 * @return string Escaped markup.
	 */
	private static function year( array $given, string $year, bool $own ): string {
		$months = array_filter(
			array_keys( $given ),
			static function ( $month ) use ( $year ) {
				return 0 === strpos( $month, $year . '-' );
			}
		);

		if ( array() === $months ) {
			return '';
		}

		$hours = WPCPM_Mentor_Hours::words( WPCPM_Mentor_Hours::of( $given, $months )['hours'] );

		return WPCPM_UI::intro(
			$own
				/* translators: 1: the four-digit year, 2: a number of hours, such as "41.5 hours". */
				? sprintf( __( 'Your total for %1$s: %2$s.', 'wpcredits-program-manager' ), $year, $hours )
				/* translators: 1: the four-digit year, 2: a number of hours, such as "41.5 hours". */
				: sprintf( __( 'Their total for %1$s: %2$s.', 'wpcredits-program-manager' ), $year, $hours )
		);
	}

	/**
	 * One month and its answer.
	 *
	 * @param string     $month  The month.
	 * @param array|null $answer Its answer, null for none.
	 * @param bool       $can    Whether the reader can answer or correct it.
	 * @return string Escaped markup.
	 */
	private static function row( string $month, ?array $answer, bool $can ): string {
		$words = WPCPM_Mentor_Hours::month_words( $month );
		$facts = array( null === $answer ? __( 'Not answered', 'wpcredits-program-manager' ) : WPCPM_Mentor_Hours::words( $answer['hours'] ) );
		$url   = $can ? self::url( $month ) : '';

		if ( null !== $answer && $answer['hours'] > 0 ) {
			$facts[] = array() !== $answer['areas'] ? implode( ', ', $answer['areas'] ) : __( 'No area given', 'wpcredits-program-manager' );
		}

		return WPCPM_UI::row(
			array(
				'name'    => $words,
				'facts'   => $facts,
				'actions' => '' === $url ? array() : array(
					WPCPM_UI::button(
						array(
							'label'   => null === $answer ? __( 'Answer', 'wpcredits-program-manager' ) : __( 'Change', 'wpcredits-program-manager' ),
							'context' => $words,
							'kind'    => 'secondary',
							'href'    => $url,
							'side'    => 'front',
						)
					),
				),
			)
		);
	}

	/**
	 * The question about a month.
	 *
	 * @param array      $record The mentor's record.
	 * @param string     $month  The month.
	 * @param array|null $answer Its answer, null for none.
	 * @param bool       $last   Whether it is the month just ended.
	 * @param int        $now    A Unix time.
	 * @return string Escaped markup.
	 */
	private static function form( array $record, string $month, ?array $answer, bool $last, int $now ): string {
		$mentor = (int) $record['user_id'];
		$name   = self::kept_form( $mentor, $month );
		$kept   = WPCPM_People_Freeze::holds() ? WPCPM_Flash::peek_kept( $name ) : WPCPM_Flash::kept( $name );
		$called = WPCPM_Mentor_Hours::called( $mentor, $month, $now );
		$hours  = null !== $answer ? $answer['hours'] : ( $called > 0 ? $called : null );
		$areas  = self::offered( $record, $month );

		$question = sprintf(
			/* translators: %s: a month, such as "December" or "November 2026". */
			__( 'About how many hours did you give in %s?', 'wpcredits-program-manager' ),
			WPCPM_Mentor_Hours::month_words( $month, $last ? 'F' : 'F Y' )
		);
		$legend = __( 'Contribution areas', 'wpcredits-program-manager' );

		$out = WPCPM_Form_Errors::summary(
			$kept['problems'],
			array(
				'hours' => array(
					'id'    => self::ID_HOURS,
					'label' => $question,
				),
				'areas' => array(
					'id'    => WPCPM_UI::choice_id( self::ID_AREAS, $areas[0] ?? '' ),
					'label' => $legend,
				),
			),
			array(
				'level'   => 4,
				'heading' => sprintf(
					/* translators: %s: how many answers need a change, such as "Two answers need a change". */
					__( 'Nothing was saved. %s.', 'wpcredits-program-manager' ),
					WPCPM_Form_Errors::heading( count( $kept['problems'] ) )
				),
			)
		);

		$out .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-wpcpm-once data-wpcpm-busy="' . esc_attr__( 'Saving…', 'wpcredits-program-manager' ) . '">'
			. WPCPM_UI::nonce( self::ACTION . '_' . $mentor . '_' . $month )
			. '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />'
			. '<input type="hidden" name="mentor" value="' . esc_attr( (string) $mentor ) . '" />'
			. '<input type="hidden" name="month" value="' . esc_attr( $month ) . '" />';

		$out .= WPCPM_UI::field(
			array(
				'id'      => self::ID_HOURS,
				'name'    => 'hours',
				'label'   => $question,
				'type'    => 'number',
				'value'   => (string) ( $kept['values']['hours'] ?? ( null === $hours ? '' : $hours ) ),
				'need'    => 'required',
				'hint'    => $called > 0
					? sprintf(
						/* translators: %s: a number of hours, such as "3.5 hours". */
						__( 'Your calls and sessions on the site add up to %s. Add the time you gave elsewhere, such as on Slack or reviewing work.', 'wpcredits-program-manager' ),
						WPCPM_Mentor_Hours::words( $called )
					)
					: __( 'Count all the time you gave, such as on Slack or reviewing work.', 'wpcredits-program-manager' ),
				'attrs'   => array(
					'min'       => '0',
					'max'       => (string) WPCPM_Mentor_Hours::MOST,
					'step'      => '0.5',
					'inputmode' => 'decimal',
				),
				'problem' => $kept['problems']['hours'] ?? '',
				'side'    => 'front',
			)
		);

		$out .= WPCPM_UI::choices(
			array(
				'id'            => self::ID_AREAS,
				'legend'        => $legend,
				'name'          => 'areas[]',
				'type'          => 'checkbox',
				'options'       => array_combine( $areas, $areas ),
				'checked'       => array() !== $kept['values'] ? ( $kept['values']['areas'] ?? array() ) : ( $answer['areas'] ?? array() ),
				'need'          => 'optional',
				'hint'          => __( 'Choose up to three. The hours are shared equally between them.', 'wpcredits-program-manager' ),
				'group_problem' => $kept['problems']['areas'] ?? '',
				'columns'       => true,
			)
		);

		$buttons = array(
			WPCPM_UI::button(
				array(
					'label' => __( 'Save', 'wpcredits-program-manager' ),
					'kind'  => 'primary',
					'side'  => 'front',
				)
			),
		);

		if ( null !== $answer || ! $last ) {
			$buttons[] = WPCPM_UI::button(
				array(
					'label' => __( 'Cancel', 'wpcredits-program-manager' ),
					'kind'  => 'quiet',
					'href'  => self::url(),
					'side'  => 'front',
				)
			);
		}

		return $out . WPCPM_UI::actions( $buttons ) . '</form>';
	}
}
