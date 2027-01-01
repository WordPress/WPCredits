<?php
/**
 * How many students a mentor can take.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A card on the Mentor Report Card's page with the days away: one question, one number, **Save**.
 *
 * Only the mentor answers here, about themselves, and can take the answer back by emptying the field. An Administrator
 * changes the number with the mentor's other details (`WPCPM_Mentor_Card`). It is for the cohort timeline alone: it decides
 * nothing about who is given a student. It is kept on the mentor's record, so while the site does not keep the records
 * there is no card.
 */
final class WPCPM_Mentor_Places {

	/** The form's action. */
	const ACTION = 'wpcpm_mentor_places';

	/** The card's anchor. */
	const ANCHOR = 'wpcpm-mentor-places';

	/** The most students a mentor can say. */
	const MOST = 20;

	/** The number field's id. */
	private const ID_FIELD = 'wpcpm-mentor-places-number';

	/** Where the outcome of a save waits for the next page. */
	private const CHANNEL = 'mentor-places';

	/**
	 * Register the form's handler.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
	}

	/**
	 * What a typed value says: a whole number from 0 to `MOST`, or '' for no answer.
	 *
	 * @param string $typed What was typed.
	 * @return int|string|null Null for anything else.
	 */
	public static function read( string $typed ) {
		$typed = trim( $typed );

		if ( '' === $typed ) {
			return '';
		}

		return 1 === preg_match( '/^[0-9]{1,2}$/D', $typed ) && (int) $typed <= self::MOST ? (int) $typed : null;
	}

	/**
	 * What to write instead of a value `read()` does not take.
	 *
	 * @return string
	 */
	public static function problem(): string {
		/* translators: %s: the most students a mentor can say, 20. */
		return sprintf( __( 'Write a whole number from 0 to %s, or leave it empty.', 'wpcredits-program-manager' ), number_format_i18n( self::MOST ) );
	}

	/**
	 * The field's attributes, the same wherever the number is typed.
	 *
	 * @return array<string, string>
	 */
	public static function attrs(): array {
		return array(
			'min'       => '0',
			'max'       => (string) self::MOST,
			'step'      => '1',
			'inputmode' => 'numeric',
		);
	}

	/**
	 * Keep a mentor's answer.
	 */
	public static function handle(): void {
		$mentor = WPCPM_Request::posted_id( 'mentor' );

		check_admin_referer( self::ACTION . '_' . $mentor );

		if ( $mentor <= 0 || get_current_user_id() !== $mentor ) {
			wp_die( esc_html__( 'You can only save your own number.', 'wpcredits-program-manager' ), 403 );
		}

		$record = self::record_of( $mentor );

		if ( null === $record ) {
			self::leave( 'error', __( 'Nothing was saved: the site holds no active mentor record of yours.', 'wpcredits-program-manager' ) );
		}

		$form  = self::kept_form( $mentor );
		$typed = WPCPM_Request::posted_text( 'places', null );
		$kept  = array( 'places' => (string) $typed );

		if ( WPCPM_People_Freeze::holds() ) {
			WPCPM_Flash::keep( $form, $kept, array(), WPCPM_People_Freeze::kept_for( WPCPM_Flash::KEPT_FOR ) );
			self::leave( 'error', WPCPM_People_Freeze::sentence() );
		}

		// Whatever comes of this save, what an earlier one was refused with is over.
		WPCPM_Flash::forget( $form );

		// A request without the field is no wish to empty it.
		$places = null === $typed ? null : self::read( $typed );

		if ( null === $places ) {
			WPCPM_Flash::keep( $form, $kept, array( 'places' => self::problem() ) );
			self::leave();
		}

		$done = WPCPM_Mentor_Records::patch( (int) $record['post_id'], array( 'places' => $places ), $mentor, WPCPM_Institution_Audit::GROUND_MENTOR );

		if ( is_wp_error( $done ) ) {
			WPCPM_Flash::keep( $form, $kept );
			self::leave( 'error', __( 'Your number could not be saved. What you typed is still here: press Save again.', 'wpcredits-program-manager' ) );
		}

		self::leave( 'success', self::saved( $places ) );
	}

	/**
	 * What a save says it did.
	 *
	 * @param int|string $places The number saved, '' for none.
	 * @return string
	 */
	private static function saved( $places ): string {
		if ( '' === $places ) {
			return __( 'Saved. You have not said a number.', 'wpcredits-program-manager' );
		}

		if ( 0 === $places ) {
			return __( 'Saved. You can take no students for now.', 'wpcredits-program-manager' );
		}

		/* translators: %s: students. */
		return sprintf( _n( 'Saved. You can take %s student at the same time.', 'Saved. You can take %s students at the same time.', $places, 'wpcredits-program-manager' ), number_format_i18n( $places ) );
	}

	/**
	 * Go back to the card with an outcome.
	 *
	 * @param string $tone The message's tone.
	 * @param string $text The message, '' when the form says it.
	 */
	private static function leave( string $tone = '', string $text = '' ): void {
		if ( '' !== $text ) {
			WPCPM_Flash::set(
				self::CHANNEL,
				array(
					'tone' => $tone,
					'text' => $text,
				)
			);
		}

		$url = WPCPM_Mentors_Dashboard::view_card_url( 'availability', 0, self::ANCHOR );

		wp_safe_redirect( '' !== $url ? $url : home_url( '/' ) );
		exit;
	}

	/**
	 * What a refused save is kept under.
	 *
	 * @param int $mentor The mentor's account.
	 * @return string
	 */
	private static function kept_form( int $mentor ): string {
		return self::CHANNEL . ':' . $mentor;
	}

	/**
	 * The active record of an account, or null, as for the mentor's monthly hours. While the site does not keep the
	 * records there is none.
	 *
	 * @param int $mentor An account.
	 * @return array|null
	 */
	private static function record_of( int $mentor ): ?array {
		return WPCPM_People::on_site() ? WPCPM_Mentor_Hours::record_of( $mentor ) : null;
	}

	/**
	 * Whether the card is on a Mentor Report Card: the mentor's own, with an active record.
	 *
	 * @param WP_User $mentor The mentor whose Mentor Report Card is open.
	 * @return bool
	 */
	public static function shown( WP_User $mentor ): bool {
		return get_current_user_id() === (int) $mentor->ID && null !== self::record_of( (int) $mentor->ID );
	}

	/**
	 * The card on the mentor's own page; '' for everybody else, and for an account with no active record.
	 *
	 * @param WP_User $mentor The mentor whose Mentor Report Card is open.
	 * @return string Escaped markup.
	 */
	public static function render( WP_User $mentor ): string {
		$record = get_current_user_id() === (int) $mentor->ID ? self::record_of( (int) $mentor->ID ) : null;

		if ( null === $record ) {
			return '';
		}

		$name     = self::kept_form( (int) $mentor->ID );
		$kept     = WPCPM_People_Freeze::holds() ? WPCPM_Flash::peek_kept( $name ) : WPCPM_Flash::kept( $name );
		$said     = WPCPM_Flash::take( self::CHANNEL );
		$ratio    = WPCPM_Cohort_Timeline::ratio();
		$question = __( 'How many students can you mentor at the same time?', 'wpcredits-program-manager' );
		$value    = (string) ( $kept['values']['places'] ?? $record['places'] );
		// A browser draws words in a number field as an empty one, so words that were refused come back in a text field.
		$number = '' === $value || is_numeric( $value );

		return '<section class="wpcpm-mentor-places" id="' . esc_attr( self::ANCHOR ) . '">'
			. WPCPM_UI::heading( __( 'Students you can take', 'wpcredits-program-manager' ), 'h3' )
			. WPCPM_UI::intro( __( 'This is for planning. A smaller number takes no student away from you.', 'wpcredits-program-manager' ), 'muted' )
			. ( is_array( $said ) && isset( $said['tone'], $said['text'] ) ? WPCPM_Dashboard_Card::message( (string) $said['tone'], (string) $said['text'] ) : '' )
			. WPCPM_Form_Errors::summary(
				$kept['problems'],
				array(
					'places' => array(
						'id'    => self::ID_FIELD,
						'label' => $question,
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
			)
			. '<form class="wpcpm-mentor-places__form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-wpcpm-once data-wpcpm-busy="' . esc_attr__( 'Saving…', 'wpcredits-program-manager' ) . '">'
			. WPCPM_UI::nonce( self::ACTION . '_' . $mentor->ID )
			. '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />'
			. '<input type="hidden" name="mentor" value="' . esc_attr( (string) $mentor->ID ) . '" />'
			. WPCPM_UI::field(
				array(
					'id'      => self::ID_FIELD,
					'name'    => 'places',
					'label'   => $question,
					'type'    => $number ? 'number' : 'text',
					'value'   => $value,
					'need'    => 'optional',
					'hint'    => sprintf(
						/* translators: 1: the most students a mentor can say, 20, 2: the setting Students per mentor. */
						__( 'Count the students you have now too. From 0 to %1$s; 0 means none for now. While it is empty, the program plans with %2$s.', 'wpcredits-program-manager' ),
						number_format_i18n( self::MOST ),
						number_format_i18n( $ratio )
					),
					'attrs'   => $number ? self::attrs() : array( 'inputmode' => 'numeric' ),
					'problem' => $kept['problems']['places'] ?? '',
					'side'    => 'front',
				)
			)
			. WPCPM_UI::actions(
				array(
					WPCPM_UI::button(
						array(
							'label' => __( 'Save', 'wpcredits-program-manager' ),
							'kind'  => 'primary',
							'side'  => 'front',
						)
					),
				)
			)
			. '</form></section>';
	}
}
