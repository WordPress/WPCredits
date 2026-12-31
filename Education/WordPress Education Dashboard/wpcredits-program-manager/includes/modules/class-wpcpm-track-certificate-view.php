<?php
/**
 * The certificate on a track's page of the Administrator Dashboard.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The part of the page Track after the course invitation link: what a student has to do, whether the code is set, and where
 * a student sees it.
 *
 * It only prints. `WPCPM_Track_Certificate` reads what it says. The code is printed nowhere: whether there is one is all that
 * is read of it.
 */
final class WPCPM_Track_Certificate_View {
	/** The card, for its anchor. */
	const ID = 'wpcpm-track-certificate';
	/** How many of the students who wait for the code are named; of the others it says how many. */
	const NAMED = 10;

	/**
	 * The card.
	 *
	 * @param int   $track The track.
	 * @param bool  $live  Whether the track is live.
	 * @param array $flash What the last press left for this page.
	 * @return string Escaped markup.
	 */
	public static function card( int $track, bool $live, array $flash = array() ): string {
		$out = WPCPM_UI::card_open(
			array(
				'id'    => self::ID,
				'title' => __( 'Certificate', 'wpcredits-program-manager' ),
			)
		);

		if ( ! $live ) {
			return $out . WPCPM_UI::intro( WPCPM_Track_Certificate::says( 'draft' ) ) . WPCPM_UI::card_close();
		}

		$has  = WPCPM_Track_Certificate::of( $track );
		$kept = (array) ( $flash[ WPCPM_Track_Certificate::KEPT ] ?? array() );
		$part = (string) ( $kept['part'] ?? '' );

		$what = __( 'Once a student has done what you choose here, they see the certificate code on their Student Report Card.', 'wpcredits-program-manager' );
		$name = __( 'Certificate', 'wpcredits-program-manager' );
		$wait = self::waiting( $track, $has );
		$help = 'done' === WPCPM_Track_Certificate::state( $has ) && '' === $wait ? WPCPM_Guide_Jobs::link( 'track-certificate-change', $name ) : WPCPM_Guide_Jobs::link( 'track-certificate', $name );

		return $out
			. WPCPM_UI::intro( '', '', '', trim( esc_html( $what ) . ' ' . $help ) )
			. WPCPM_UI::facts( self::facts( $track, $has ) )
			. self::notes( $has )
			. $wait
			. self::add_place( $track, $has )
			. self::rule_fold( $track, $has, 'rule' === $part ? $kept : array() )
			. self::code_fold( $track, $has, 'code' === $part ? $kept : array() )
			. self::removals( $track, $has )
			. WPCPM_UI::card_close();
	}

	/**
	 * The three things that make a certificate.
	 *
	 * @param int   $track The track.
	 * @param array $has   `WPCPM_Track_Certificate::of()`.
	 * @return array[] For `WPCPM_UI::facts()`.
	 */
	private static function facts( int $track, array $has ): array {
		$set = $has['code']
			? WPCPM_UI::tag( __( 'Set', 'wpcredits-program-manager' ), 'green' )
			: WPCPM_UI::tag( __( 'Not set', 'wpcredits-program-manager' ), $has['rule'] ? 'amber' : '' );

		return array(
			array(
				'label' => __( 'What a student has to do', 'wpcredits-program-manager' ),
				'html'  => self::rule( $track, $has ),
				'wide'  => true,
			),
			array(
				'label' => __( 'Code', 'wpcredits-program-manager' ),
				'html'  => $set,
			),
			array(
				'label' => __( 'Where a student sees it', 'wpcredits-program-manager' ),
				'html'  => self::place( $track, $has ),
				'long'  => true,
			),
		);
	}

	/**
	 * The rule in words.
	 *
	 * @param int   $track The track.
	 * @param array $has   `WPCPM_Track_Certificate::of()`.
	 * @return string Escaped markup.
	 */
	private static function rule( int $track, array $has ): string {
		if ( ! $has['rule'] ) {
			return esc_html( WPCPM_Track_Certificate::says( 'none' ) );
		}

		if ( WPCPM_Track_Certificate::asks_nothing( $has ) ) {
			return esc_html( WPCPM_Track_Certificate::says( 'empty' ) );
		}

		$many = count( $has['asked'] );

		/* translators: %s: a number of hours. */
		$hours = sprintf( _n( 'Reach %s hour', 'Reach %s hours', $has['hours'], 'wpcredits-program-manager' ), number_format_i18n( $has['hours'] ) );

		if ( 0 === $many ) {
			return esc_html( $hours . '.' );
		}

		if ( 0 === $has['hours'] ) {
			$words = _n( 'Answer this question:', 'Answer these questions:', $many, 'wpcredits-program-manager' );
		} else {
			/* translators: %s: how many hours a student has to reach, as "Reach 120 hours". A list of questions follows. */
			$words = sprintf( _n( '%s and answer this question:', '%s and answer these questions:', $many, 'wpcredits-program-manager' ), $hours );
		}

		return esc_html( $words ) . WPCPM_UI::checklist( WPCPM_Track_Certificate::named( $track, $has['asked'] ) );
	}

	/**
	 * Where the code is shown to a student, or that it has no place yet, or none in the draft any more. That is something to
	 * do only on a track that has a rule or a code: the others give no certificate.
	 *
	 * @param int   $track The track.
	 * @param array $has   `WPCPM_Track_Certificate::of()`.
	 * @return string Escaped markup.
	 */
	private static function place( int $track, array $has ): string {
		$gives = 'optional' !== WPCPM_Track_Certificate::state( $has );
		$to_do = $gives ? WPCPM_UI::state_tag( 'to-do', __( 'To do', 'wpcredits-program-manager' ) ) . ' ' : '';

		if ( $has['loses'] && $gives ) {
			return $to_do . esc_html( WPCPM_Track_Certificate::says( 'loses' ) );
		}

		if ( '' !== $has['place'] ) {
			/* translators: %s: the words of a question. */
			return esc_html( sprintf( __( 'On the Report form, in the question "%s".', 'wpcredits-program-manager' ), $has['place'] ) );
		}

		if ( '' === $has['waits'] ) {
			return $to_do . esc_html( WPCPM_Track_Certificate::says( 'place' ) );
		}

		$publish = sprintf( '<a href="%1$s">%2$s</a>', esc_url( WPCPM_Tracks_View::page( $track, 'publish' ) ), esc_html__( 'Publish', 'wpcredits-program-manager' ) );

		return $to_do . esc_html( WPCPM_Track_Certificate::says( 'waits', $has ) ) . ' ' . sprintf( esc_html( WPCPM_Tracks_View::go_to() ), $publish );
	}

	/**
	 * The button that gives the code a place on the form: on a track that has a rule or a code, and a draft with no such
	 * question, whether the live form has one or not.
	 *
	 * @param int   $track The track.
	 * @param array $has   `WPCPM_Track_Certificate::of()`.
	 * @return string Escaped markup, '' when there is nothing to add.
	 */
	private static function add_place( int $track, array $has ): string {
		if ( ! array_intersect( array( 'place', 'loses' ), WPCPM_Track_Certificate::lacks( $has ) ) || 'optional' === WPCPM_Track_Certificate::state( $has ) ) {
			return '';
		}

		$says = $has['loses']
			? __( 'It goes at the end of Wrap-up. The program fills it in, and institutions do not see it. Students then still see the code after you publish the track.', 'wpcredits-program-manager' )
			: __( 'It goes at the end of Wrap-up. The program fills it in, and institutions do not see it. Students see it once you publish the track.', 'wpcredits-program-manager' );

		$button = WPCPM_UI::button(
			array(
				'label' => __( 'Add the question to the form', 'wpcredits-program-manager' ),
				'kind'  => 'secondary',
				'side'  => 'front',
			)
		);

		return WPCPM_Track_View::form(
			WPCPM_Track_Certificate::ACTION_PLACE,
			$track,
			self::stamp( $track ) . WPCPM_UI::actions( array( $button ), $says )
		);
	}

	/**
	 * How many students had done what is asked before the rule was saved, and the button that shows them the code. A change
	 * of a student's answers, files or hours records their day by itself; nothing does for these until they save again.
	 *
	 * @param int   $track The track.
	 * @param array $has   `WPCPM_Track_Certificate::of()`.
	 * @return string Escaped markup, '' when nobody waits.
	 */
	private static function waiting( int $track, array $has ): string {
		$ids  = WPCPM_Track_Certificate::who_waits( $has );
		$many = count( $ids );

		if ( 0 === $many ) {
			return '';
		}

		$says = WPCPM_Track_Certificate::waiting_words( $many );
		$who  = self::who( $ids );

		if ( ! WPCPM_Track_Certificate::ready( $has ) ) {
			$says .= ' ' . __( 'You can show it to them here once the code is set and the form has a place for it.', 'wpcredits-program-manager' );

			return WPCPM_UI::intro( '', '', '', esc_html( $says ) . ' ' . $who );
		}

		$button = WPCPM_UI::button(
			array(
				'label'   => __( 'Show them the code', 'wpcredits-program-manager' ),
				'kind'    => 'secondary',
				'confirm' => WPCPM_Track_Certificate::show_question( $many ),
				'side'    => 'front',
			)
		);

		return WPCPM_UI::intro( '', '', '', esc_html( $says ) . ' ' . $who ) . WPCPM_Track_View::form( WPCPM_Track_Certificate::ACTION_SHOW, $track, self::stamp( $track ) . self::mark( $has ) . WPCPM_UI::actions( array( $button ) ) );
	}

	/**
	 * The students who wait, by name, each with a link to their page: whoever presses the button can look at them first. Of
	 * many, the first ones and how many more.
	 *
	 * @param int[] $ids The post IDs of their enrollments.
	 * @return string Escaped markup.
	 */
	private static function who( array $ids ): string {
		$page  = WPCPM_Administrators_Dashboard::view_url( WPCPM_Administrators_Dashboard::VIEW_STUDENTS );
		$names = array();

		foreach ( array_slice( $ids, 0, self::NAMED ) as $id ) {
			$record  = (array) WPCPM_Enrollments::get( $id );
			$key     = (string) ( $record['key'] ?? '' );
			$name    = trim( (string) ( $record['name'] ?? '' ) );
			$names[] = '<a href="' . esc_url( add_query_arg( WPCPM_Administrators_Dashboard::ARG_ENROLLMENT, rawurlencode( $key ), $page ) ) . '">' . WPCPM_UI::breakable( '' === $name ? $key : $name ) . '</a>';
		}

		$left  = count( $ids ) - count( $names );
		$names = implode( ', ', $names );

		if ( $left > 0 ) {
			/* translators: 1: names, separated by commas, 2: how many more. */
			$names = sprintf( esc_html__( '%1$s and %2$s more', 'wpcredits-program-manager' ), $names, esc_html( number_format_i18n( $left ) ) );
		}

		/* translators: %s: the names of students. */
		return sprintf( esc_html__( 'Who they are: %s', 'wpcredits-program-manager' ), $names );
	}

	/**
	 * What the three do not say by themselves.
	 *
	 * @param array $has `WPCPM_Track_Certificate::of()`.
	 * @return string Escaped markup.
	 */
	private static function notes( array $has ): string {
		return $has['code'] && ! $has['rule']
			? WPCPM_UI::intro( WPCPM_Track_Certificate::says( 'rule' ), '', '', '', 'wpcpm-tracks-warning' )
			: '';
	}

	/**
	 * The form that says what a student has to do, in a closed fold. It holds what is stored, or after a refusal what was
	 * typed, open.
	 *
	 * @param int   $track The track.
	 * @param array $has   `WPCPM_Track_Certificate::of()`.
	 * @param array $kept  What a refusal left: `typed` and `problems`.
	 * @return string Escaped markup.
	 */
	private static function rule_fold( int $track, array $has, array $kept ): string {
		$drawn    = array() === $kept ? WPCPM_Track_Certificate::drawn( $track ) : (array) $kept['typed'];
		$problems = (array) ( $kept['problems'] ?? array() );
		$inner    = self::stamp( $track );

		if ( $has['target'] > 0 ) {
			$inner .= WPCPM_UI::field(
				array(
					'id'      => WPCPM_Track_Certificate::FIELD_HOURS,
					'name'    => WPCPM_Track_Certificate::FIELD_HOURS,
					'label'   => __( 'Hours', 'wpcredits-program-manager' ),
					'type'    => 'number',
					'value'   => (string) $drawn['hours'],
					/* translators: %s: a number of hours. */
					'hint'    => sprintf( _n( 'The track\'s target is %s hour. Leave the box empty to ask for no hours.', 'The track\'s target is %s hours. Leave the box empty to ask for no hours.', $has['target'], 'wpcredits-program-manager' ), number_format_i18n( $has['target'] ) ),
					'problem' => (string) ( $problems[ WPCPM_Track_Certificate::FIELD_HOURS ] ?? '' ),
					'attrs'   => array(
						'min'       => 1,
						'max'       => 9999,
						'step'      => 1,
						'inputmode' => 'numeric',
					),
				)
			);
		}

		$save = WPCPM_UI::button(
			array(
				'label' => __( 'Save what a student has to do', 'wpcredits-program-manager' ),
				'kind'  => 'secondary',
				'side'  => 'front',
			)
		);

		return WPCPM_UI::inner_open(
			array(
				'id'    => 'wpcpm-certificate-rule',
				'title' => $has['rule'] ? __( 'Change what a student has to do', 'wpcredits-program-manager' ) : __( 'Choose what a student has to do', 'wpcredits-program-manager' ),
				'open'  => array() !== $kept,
			)
		)
			. WPCPM_Track_View::form(
				WPCPM_Track_Certificate::ACTION_RULE,
				$track,
				$inner
				. self::questions( $track, (array) $drawn['asked'], (string) ( $problems[ WPCPM_Track_Certificate::FIELD_ASKED ] ?? '' ), ! $has['rule'] && array() === $kept )
				. WPCPM_UI::actions( array( $save ), __( 'Students who already see the code keep it.', 'wpcredits-program-manager' ) )
			)
			. WPCPM_UI::inner_close();
	}

	/**
	 * The questions a student can be asked to answer, under the headings of the form.
	 *
	 * @param int      $track   The track.
	 * @param string[] $chosen  The tokens of the ones chosen.
	 * @param string   $problem Why the choice was refused.
	 * @param bool     $first   Whether nobody has chosen yet: the ones chosen are then the ones marked Required.
	 * @return string Escaped markup.
	 */
	private static function questions( int $track, array $chosen, string $problem, bool $first ): string {
		$groups = WPCPM_Track_Editor_Screen::groups();
		$sets   = array();
		$ticked = array();

		foreach ( WPCPM_Track_Certificate::offered( $track ) as $n => $heading ) {
			$options = array();

			foreach ( $heading['questions'] as $column => $words ) {
				$options[ WPCPM_Track_Certificate::token( (string) $column ) ] = $words;
			}

			$group  = (string) ( $groups[ $heading['group'] ] ?? $heading['group'] );
			$ticked = array_merge( $ticked, array_intersect( array_keys( $options ), $chosen ) );

			$sets[] = WPCPM_UI::choices(
				array(
					'id'            => WPCPM_Track_Certificate::FIELD_ASKED . '-' . $n,
					'name'          => WPCPM_Track_Certificate::FIELD_ASKED . '[]',
					'legend'        => '' === $heading['title']
						? $group
						/* translators: 1: a part of the report form, such as Onboarding, 2: a heading in it. */
						: sprintf( __( '%1$s: %2$s', 'wpcredits-program-manager' ), $group, $heading['title'] ),
					'options'       => $options,
					'checked'       => $chosen,
					'group_problem' => 0 === $n ? $problem : '',
				)
			);
		}

		$says = __( 'A student has to answer every question you choose here.', 'wpcredits-program-manager' );

		if ( $first && array() !== $ticked ) {
			$says .= ' ' . __( 'The questions marked Required are ticked already. Check them before you save.', 'wpcredits-program-manager' );
		}

		return WPCPM_UI::intro( $says ) . WPCPM_UI::columns( $sets );
	}

	/**
	 * The form that sets the code or replaces it, in a closed fold, open after a refusal.
	 *
	 * The box is empty on every page: what is kept is not shown, and what was typed is not kept. The browser is asked not
	 * to fill it in, and not to send it to a service that checks spelling.
	 *
	 * @param int   $track The track.
	 * @param array $has   `WPCPM_Track_Certificate::of()`.
	 * @param array $kept  What a refusal left: `problems`.
	 * @return string Escaped markup.
	 */
	private static function code_fold( int $track, array $has, array $kept ): string {
		$problems = (array) ( $kept['problems'] ?? array() );
		$many     = WPCPM_Track_Certificate::seen_by( $has );
		$does     = $has['code'] ? __( 'Replace the code', 'wpcredits-program-manager' ) : __( 'Set the code', 'wpcredits-program-manager' );
		$says     = __( 'This page does not show the code again after you save it.', 'wpcredits-program-manager' );
		$inner    = self::stamp( $track ) . self::mark( $has );

		if ( ! $has['code'] && $many > 0 ) {
			/* translators: %s: a number of students. */
			$says .= ' ' . sprintf( _n( '%s student sees it as soon as you set it.', '%s students see it as soon as you set it.', $many, 'wpcredits-program-manager' ), number_format_i18n( $many ) );
		}

		$inner .= WPCPM_UI::field(
			array(
				'id'      => WPCPM_Track_Certificate::FIELD_CODE,
				'name'    => WPCPM_Track_Certificate::FIELD_CODE,
				'label'   => $has['code'] ? __( 'New code', 'wpcredits-program-manager' ) : __( 'Code', 'wpcredits-program-manager' ),
				'type'    => 'text',
				'need'    => 'required',
				'problem' => (string) ( $problems[ WPCPM_Track_Certificate::FIELD_CODE ] ?? '' ),
				'attrs'   => array( 'autocomplete' => 'off' ),
			)
		);

		if ( $has['code'] ) {
			$inner .= WPCPM_UI::choices(
				array(
					'id'      => WPCPM_Track_Certificate::FIELD_SURE,
					'name'    => WPCPM_Track_Certificate::FIELD_SURE,
					'need'    => 'required',
					'options' => array(
						'1' => array(
							'label' => __( 'Replace the code that is set', 'wpcredits-program-manager' ),
							'hint'  => 0 === $many
								? __( 'No student can see the code today.', 'wpcredits-program-manager' )
								/* translators: %s: a number of students. */
								: sprintf( _n( '%s student can see the code today and would see the new one instead.', '%s students can see the code today and would see the new one instead.', $many, 'wpcredits-program-manager' ), number_format_i18n( $many ) ),
						),
					),
					'problem' => (string) ( $problems[ WPCPM_Track_Certificate::FIELD_SURE ] ?? '' ),
				)
			);
		}

		$inner .= WPCPM_UI::actions(
			array(
				WPCPM_UI::button(
					array(
						'label' => $does,
						'kind'  => 'secondary',
						'side'  => 'front',
					)
				),
			)
		);

		return WPCPM_UI::inner_open(
			array(
				'id'    => 'wpcpm-certificate-code',
				'title' => $does,
				'open'  => array() !== $kept,
			)
		)
			. WPCPM_UI::intro( $says )
			. WPCPM_Track_View::form( WPCPM_Track_Certificate::ACTION_CODE, $track, $inner, '', ' spellcheck="false" autocapitalize="off"' )
			. WPCPM_UI::inner_close();
	}

	/**
	 * What can be taken away: the code, and the certificate. Each asks once more and says how many students see the code.
	 *
	 * @param int   $track The track.
	 * @param array $has   `WPCPM_Track_Certificate::of()`.
	 * @return string Escaped markup, '' when there is nothing to take away.
	 */
	private static function removals( int $track, array $has ): string {
		$forms = array();

		if ( $has['code'] ) {
			$forms[] = self::removal( $track, WPCPM_Track_Certificate::ACTION_CODE_REMOVE, __( 'Remove the code', 'wpcredits-program-manager' ), WPCPM_Track_Certificate::code_question( $has ), self::mark( $has ) );
		}

		if ( $has['rule'] ) {
			$forms[] = self::removal( $track, WPCPM_Track_Certificate::ACTION_REMOVE, __( 'Remove the certificate', 'wpcredits-program-manager' ), WPCPM_Track_Certificate::remove_question( $has ) );
		}

		return array() === $forms ? '' : WPCPM_UI::actions( $forms );
	}

	/**
	 * One button that takes something away.
	 *
	 * @param int    $track    The track.
	 * @param string $action   The press.
	 * @param string $label    The button.
	 * @param string $question What is asked before anything is done.
	 * @param string $more     More hidden fields. Escaped markup.
	 * @return string Escaped markup.
	 */
	private static function removal( int $track, string $action, string $label, string $question, string $more = '' ): string {
		$button = WPCPM_UI::button(
			array(
				'label'   => $label,
				'kind'    => 'quiet-danger',
				'confirm' => $question,
				'side'    => 'front',
			)
		);

		return WPCPM_Track_View::form( $action, $track, self::stamp( $track ) . $more . $button );
	}

	/**
	 * What the track was when this page was drawn: its saved draft, and what was live of it. The numbers of students the
	 * page says come from the live form.
	 *
	 * @param int $track The track.
	 * @return string Escaped markup.
	 */
	private static function stamp( int $track ): string {
		return WPCPM_Track_View::hidden( WPCPM_Track_Builder::FIELD_REVISION, (string) WPCPM_Track_Store::revision( $track ) )
			. WPCPM_Track_View::hidden( WPCPM_Track_Builder::FIELD_LIVE, WPCPM_Track_Store::live_mark( $track ) );
	}

	/**
	 * Which code it had, by a mark that says nothing of the code.
	 *
	 * @param array $has `WPCPM_Track_Certificate::of()`.
	 * @return string Escaped markup.
	 */
	private static function mark( array $has ): string {
		return WPCPM_Track_View::hidden( WPCPM_Track_Certificate::FIELD_MARK, WPCPM_Certificate_Codes::mark( $has['key'] ) );
	}
}
