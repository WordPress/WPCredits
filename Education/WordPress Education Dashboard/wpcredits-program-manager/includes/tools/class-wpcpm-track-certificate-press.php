<?php
/**
 * The presses of a track's certificate.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the forms of the part Certificate do (`WPCPM_Track_Certificate_View`).
 *
 * Each press asks for the right to manage the program, a nonce of its own, and a page that still says what is stored: the
 * track's stamp and, for a press about the code, the mark of the code. What is written is written in the track's turn, and
 * the track's log says that it happened and who did it, and nothing of what was typed.
 */
final class WPCPM_Track_Certificate_Press {
	/**
	 * The presses, routed with the track's own (`WPCPM_Track_Builder::boot()`).
	 */
	public function boot(): void {
		add_action( 'admin_post_' . WPCPM_Track_Certificate::ACTION_RULE, array( $this, 'handle_rule' ) );
		add_action( 'admin_post_' . WPCPM_Track_Certificate::ACTION_REMOVE, array( $this, 'handle_remove' ) );
		add_action( 'admin_post_' . WPCPM_Track_Certificate::ACTION_CODE, array( $this, 'handle_code' ) );
		add_action( 'admin_post_' . WPCPM_Track_Certificate::ACTION_CODE_REMOVE, array( $this, 'handle_code_remove' ) );
		add_action( 'admin_post_' . WPCPM_Track_Certificate::ACTION_PLACE, array( $this, 'handle_place' ) );
		add_action( 'admin_post_' . WPCPM_Track_Certificate::ACTION_SHOW, array( $this, 'handle_show' ) );
	}

	/**
	 * Save what a student has to do.
	 */
	public function handle_rule(): void {
		$track = $this->begin( WPCPM_Track_Certificate::ACTION_RULE );
		$typed = array(
			'hours' => WPCPM_Request::posted_text( WPCPM_Track_Certificate::FIELD_HOURS ),
			'asked' => WPCPM_Request::posted_list( WPCPM_Track_Certificate::FIELD_ASKED, '/\Aq[0-9a-f]{12}\z/' ),
		);

		$then  = __( 'Your choices are still in the form: check them and save again.', 'wpcredits-program-manager' );

		$this->hold( $track, $then, 'rule', $typed );

		$rule     = self::posted_rule( $track, $typed );
		$problems = self::problems_of( $track, $typed['hours'], $rule );

		if ( array() !== $problems ) {
			$this->refuse( $track, (string) reset( $problems ), 'rule', $problems, $typed );
		}

		if ( self::asks_already( $track, $rule ) ) {
			$this->back( $track, 'success', __( 'Nothing was changed: the certificate asks for this already.', 'wpcredits-program-manager' ) );
		}

		$written = WPCPM_Track_Store::write_certificate( (string) WPCPM_Track_Store::published( $track )['key'], $rule );

		if ( is_wp_error( $written ) ) {
			$this->refuse( $track, $written->get_error_message(), 'rule', array(), $typed );
		}

		self::log( $track, 'certificate' );
		$this->back( $track, 'success', __( 'What a student has to do is saved. Students who already see the code keep it.', 'wpcredits-program-manager' ) );
	}

	/**
	 * Take the certificate off a track: its rule, out of both copies. The code stays, and so does everybody's day.
	 */
	public function handle_remove(): void {
		$track = $this->begin( WPCPM_Track_Certificate::ACTION_REMOVE );
		$then  = self::press_again();

		$this->fresh( $track, $then );

		$has = WPCPM_Track_Certificate::of( $track );

		if ( ! $has['rule'] ) {
			$this->refuse( $track, __( 'Nothing was changed: this track gives no certificate.', 'wpcredits-program-manager' ) );
		}

		$this->ask( $track, WPCPM_Track_Certificate::remove_question( $has ), __( 'Remove the certificate', 'wpcredits-program-manager' ), WPCPM_Track_Certificate::ACTION_REMOVE );
		$this->hold( $track, $then );

		$removed = WPCPM_Track_Store::remove_certificate( $has['key'] );

		if ( is_wp_error( $removed ) ) {
			$this->refuse( $track, $removed->get_error_message() );
		}

		self::log( $track, 'certificate_off' );
		$this->back( $track, 'success', __( 'The certificate is removed: no more students get the code. Students who already see it keep it.', 'wpcredits-program-manager' ) );
	}

	/**
	 * Set the code, or replace it.
	 *
	 * What was typed is in this function and in the call that seals it, and nowhere else: no message, redirect or log is
	 * handed it, and a refused form comes back empty. Replacing asks with a box to tick. The page that asks before other
	 * presses (`WPCPM_Request::ask_first()`) prints every field of the form again, the code among them.
	 */
	public function handle_code(): void {
		$track = $this->begin( WPCPM_Track_Certificate::ACTION_CODE );
		$code  = self::typed_code();
		$then  = __( 'Read the page again, then type the code again.', 'wpcredits-program-manager' );

		$this->fresh( $track, $then, 'code', null, true );

		if ( '' === $code ) {
			$this->refuse(
				$track,
				__( 'Nothing was changed: type the code first.', 'wpcredits-program-manager' ),
				'code',
				array( WPCPM_Track_Certificate::FIELD_CODE => __( 'Type the code first.', 'wpcredits-program-manager' ) )
			);
		}

		$has = WPCPM_Track_Certificate::of( $track );

		if ( $has['code'] && '1' !== WPCPM_Request::posted_key( WPCPM_Track_Certificate::FIELD_SURE ) ) {
			$this->refuse(
				$track,
				__( 'Nothing was changed: tick the box to replace the code. The site did not keep what you typed, so type the code again.', 'wpcredits-program-manager' ),
				'code',
				array( WPCPM_Track_Certificate::FIELD_SURE => __( 'Tick this box to replace the code.', 'wpcredits-program-manager' ) )
			);
		}

		$this->hold( $track, $then, 'code' );

		$kept = WPCPM_Certificate_Codes::set( $has['key'], $code, WPCPM_Request::posted_text( WPCPM_Track_Certificate::FIELD_MARK ) );
		$code = '';

		if ( is_wp_error( $kept ) ) {
			$this->refuse( $track, self::code_refusal( $kept, $then ), 'code' );
		}

		self::log( $track, $has['code'] ? 'code_replaced' : 'code_set' );
		$this->back(
			$track,
			'success',
			$has['code']
				? __( 'The certificate code is replaced. Students who could see the old one see the new one.', 'wpcredits-program-manager' )
				: __( 'The certificate code is set. This page does not show it again.', 'wpcredits-program-manager' )
		);
	}

	/**
	 * Take the code away.
	 */
	public function handle_code_remove(): void {
		$track = $this->begin( WPCPM_Track_Certificate::ACTION_CODE_REMOVE );
		$then  = self::press_again();

		// The question prints the form's fields again: one with the code in it, which no page of the site sends, loses it.
		self::typed_code();
		$this->fresh( $track, $then, '', null, true );

		$has = WPCPM_Track_Certificate::of( $track );

		$this->ask( $track, WPCPM_Track_Certificate::code_question( $has ), __( 'Remove the code', 'wpcredits-program-manager' ), WPCPM_Track_Certificate::ACTION_CODE_REMOVE );
		$this->hold( $track, $then );

		$removed = WPCPM_Certificate_Codes::remove( $has['key'], WPCPM_Request::posted_text( WPCPM_Track_Certificate::FIELD_MARK ) );

		if ( is_wp_error( $removed ) ) {
			$this->refuse( $track, self::code_refusal( $removed, $then ) );
		}

		self::log( $track, 'code_removed' );
		$this->back( $track, 'success', __( 'The certificate code is removed. Students no longer see it.', 'wpcredits-program-manager' ) );
	}

	/**
	 * Give the code a place on the form: a question at the end of Wrap-up, in the draft alone. The track is not published by
	 * it, and no other question is touched.
	 */
	public function handle_place(): void {
		$track = $this->begin( WPCPM_Track_Certificate::ACTION_PLACE );

		$this->hold( $track, self::press_again() );

		$has = WPCPM_Track_Certificate::of( $track );

		if ( ! array_intersect( array( 'place', 'loses' ), WPCPM_Track_Certificate::lacks( $has ) ) ) {
			$this->refuse( $track, __( 'Nothing was changed: the form has a place for the code already.', 'wpcredits-program-manager' ) );
		}

		$draft                  = (array) WPCPM_Track_Store::get( $track );
		list( $name, $question ) = WPCPM_Track_Certificate::place_question( $draft );
		$questions              = WPCPM_Track_Questions::add( (array) ( $draft['questions'] ?? array() ), $name, $question );
		$held                   = (string) ( WPCPM_Track_Store::once_published( $track )[ $name ] ?? '' );

		if ( null === $questions && 'text' !== ( $draft['questions'][ $name ]['type'] ?? '' ) ) {
			$this->refuse(
				$track,
				/* translators: %s: the name a question is saved under. */
				sprintf( __( 'The question was not added: the form already has one saved under the name "%s". Its answer is not one line of text, so it cannot show the code.', 'wpcredits-program-manager' ), $name )
					. ' ' . self::by_hand( $track, $draft, $name )
			);
		}

		if ( null === $questions ) {
			$this->refuse(
				$track,
				sprintf(
					/* translators: 1: the name a question is saved under, 2: the words of a box of the question's form. */
					__( 'The question was not added: the form already has one saved under the name "%1$s", which students fill in. Open it on Questions and tick "%2$s".', 'wpcredits-program-manager' ),
					$name,
					WPCPM_Track_Editor_Screen::property_labels()['read_only']
				)
			);
		}

		if ( ! in_array( $held, array( '', $question['type'] ), true ) ) {
			/* translators: %s: the name a question is saved under. */
			$this->refuse( $track, sprintf( __( 'The question was not added: students\' answers to an earlier question of this track are kept under the name "%s".', 'wpcredits-program-manager' ), $name ) . ' ' . self::by_hand( $track, $draft, $name ) );
		}

		$draft['questions'] = $questions;
		$wrong              = self::wrong_with( $track, $draft );

		if ( '' !== $wrong ) {
			/* translators: %s: what has to be fixed, a sentence. */
			$this->refuse( $track, sprintf( __( 'The question was not added, because something else in the track has to be fixed first. %s', 'wpcredits-program-manager' ), $wrong ) );
		}

		$saved = WPCPM_Track_Store::save( $track, $draft );

		if ( is_wp_error( $saved ) ) {
			$this->refuse( $track, $saved->get_error_message() );
		}

		$this->back(
			$track,
			'success',
			$has['loses']
				? __( 'The draft has a place for the code again.', 'wpcredits-program-manager' )
				: __( 'The question is added to the form. Publish the track to show it to students.', 'wpcredits-program-manager' )
		);
	}

	/**
	 * How to give the code a place when the name its question would have is taken: a question added by hand, under a name
	 * that starts the same, which is how the Student Report Card knows it.
	 *
	 * @param int    $track The track.
	 * @param array  $draft Its draft.
	 * @param string $name  The name that is taken.
	 * @return string
	 */
	private static function by_hand( int $track, array $draft, string $name ): string {
		$taken = (array) ( $draft['questions'] ?? array() ) + WPCPM_Track_Store::once_published( $track );
		$next  = 2;

		while ( isset( $taken[ $name . ' ' . $next ] ) ) {
			++$next;
		}

		return sprintf(
			/* translators: 1: a kind of answer, "Text, one line", 2: a name to type, 3: the box it is typed in, 4: a box to tick. "Questions" is a page of the track and "More settings" a part of its form. */
			__( 'Add one yourself on Questions: choose "%1$s" and, under "More settings", type "%2$s" in "%3$s". Then tick "%4$s" on its own page.', 'wpcredits-program-manager' ),
			WPCPM_Track_Editor_Screen::controls()['text'],
			$name . ' ' . $next,
			WPCPM_Track_Editor_Screen::column_label(),
			WPCPM_Track_Editor_Screen::property_labels()['read_only']
		);
	}

	/**
	 * The first thing that keeps a draft from being saved, as the form of a question asks it (`WPCPM_Track_Editor`): the
	 * Hours question's own two rules hold up its own form alone.
	 *
	 * @param int   $track The track.
	 * @param array $draft The draft as it would be.
	 * @return string '' when nothing does.
	 */
	private static function wrong_with( int $track, array $draft ): string {
		foreach ( WPCPM_Track_Store::check( $track, $draft ) as $error ) {
			if ( in_array( (string) ( $error['code'] ?? '' ), array( 'hours_only', 'hours_group' ), true ) ) {
				continue;
			}

			$where = (string) ( $error['where'] ?? '' );
			$why   = (string) ( $error['message'] ?? '' );

			/* translators: 1: the name a question is saved under, 2: why it was refused. */
			return '' === $where ? $why : sprintf( __( '%1$s: %2$s', 'wpcredits-program-manager' ), $where, $why );
		}

		return '';
	}

	/**
	 * Show the code to the students who had done what it asks before the rule was saved. Each student's day is recorded in
	 * their own record (`WPCPM_Certificate_Codes::show()`), and the track's log names none of them.
	 */
	public function handle_show(): void {
		$track = $this->begin( WPCPM_Track_Certificate::ACTION_SHOW );
		$then  = self::press_again();

		self::typed_code();
		$this->fresh( $track, $then, '', null, true );

		$has  = WPCPM_Track_Certificate::of( $track );
		$many = WPCPM_Track_Certificate::ready( $has ) ? WPCPM_Track_Certificate::waiting( $has ) : 0;

		if ( 0 === $many ) {
			$this->refuse( $track, __( 'Nothing was changed: no student is waiting for the code.', 'wpcredits-program-manager' ) );
		}

		$this->ask( $track, WPCPM_Track_Certificate::show_question( $many ), __( 'Show them the code', 'wpcredits-program-manager' ), WPCPM_Track_Certificate::ACTION_SHOW );
		$this->hold( $track, $then );

		$done = WPCPM_Certificate_Codes::show( $has['key'], get_current_user_id() );

		if ( is_wp_error( $done ) ) {
			$this->refuse( $track, __( 'Nothing was changed: the students\' records cannot be changed right now. Try again later.', 'wpcredits-program-manager' ) );
		}

		if ( 0 === $done['shown'] ) {
			$this->refuse(
				$track,
				0 === $done['left']
					? __( 'Nothing was changed: no student is waiting for the code.', 'wpcredits-program-manager' )
					/* translators: %s: a number of students. */
					: sprintf( _n( 'Nothing was changed: the record of %s student could not be saved. Press the button again.', 'Nothing was changed: the records of %s students could not be saved. Press the button again.', $done['left'], 'wpcredits-program-manager' ), number_format_i18n( $done['left'] ) )
			);
		}

		self::log( $track, 'code_shown' );

		/* translators: %s: a number of students. */
		$says = sprintf( _n( '%s student sees the code now.', '%s students see the code now.', $done['shown'], 'wpcredits-program-manager' ), number_format_i18n( $done['shown'] ) );

		if ( $done['left'] > 0 ) {
			/* translators: %s: a number of students. */
			$says .= ' ' . sprintf( _n( 'The record of %s more could not be saved: press the button again.', 'The records of %s more could not be saved: press the button again.', $done['left'], 'wpcredits-program-manager' ), number_format_i18n( $done['left'] ) );
		}

		$this->back( $track, 'success', $says );
	}

	/**
	 * The code as typed, taken out of the request, so that nothing that reads the request later finds it there.
	 *
	 * @return string '' when none was typed.
	 */
	private static function typed_code(): string {
		$code = WPCPM_Request::posted_verbatim( WPCPM_Track_Certificate::FIELD_CODE );

		unset( $_POST[ WPCPM_Track_Certificate::FIELD_CODE ], $_REQUEST[ WPCPM_Track_Certificate::FIELD_CODE ] );

		return $code;
	}

	/**
	 * Why the codes' class did not change a code, in the page's words: its own are for whoever runs the command.
	 *
	 * @param WP_Error $refusal Its refusal.
	 * @param string   $then    What to do, one sentence.
	 * @return string
	 */
	private static function code_refusal( WP_Error $refusal, string $then ): string {
		switch ( $refusal->get_error_code() ) {
			case 'wpcpm_code_changed':
				return __( 'Nothing was changed: the code was set, replaced or removed after you opened the page.', 'wpcredits-program-manager' ) . ' ' . $then;

			case 'wpcpm_code_busy':
				return __( 'Nothing was changed: somebody else is saving a code right now.', 'wpcredits-program-manager' ) . ' ' . $then;

			case 'wpcpm_code_track':
				return __( 'Set the certificate once the track is live.', 'wpcredits-program-manager' );

			case 'wpcpm_code_removal':
				return __( 'The code was not removed: the site could not save the change. Try again.', 'wpcredits-program-manager' );

			default:
				return __( 'Nothing was changed: the site could not store the code safely. Ask whoever looks after the site.', 'wpcredits-program-manager' );
		}
	}

	/**
	 * What to do after a press that held nothing typed was refused.
	 *
	 * @return string
	 */
	private static function press_again(): string {
		return __( 'Read the page again, then press the button again.', 'wpcredits-program-manager' );
	}

	/**
	 * Ask once more before a press that takes something away, on a page of its own when the browser has not asked.
	 *
	 * @param int    $track    The track.
	 * @param string $question What is asked.
	 * @param string $button   The yes.
	 * @param string $action   The press.
	 */
	private function ask( int $track, string $question, string $button, string $action ): void {
		WPCPM_Tracks_View::ask_first( $question, $button, $action, array( WPCPM_Tracks_View::ARG_TRACK => $track ) );
	}

	/**
	 * The rule a form asks for, its questions in the form's order.
	 *
	 * @param int   $track The track, live.
	 * @param array $typed The `hours` and the `asked` tokens posted.
	 * @return array As `WPCPM_Track_Store::write_certificate()` takes it. Hours that are no whole number are left out:
	 *               `problems_of()` refuses them.
	 */
	private static function posted_rule( int $track, array $typed ): array {
		$rule = array();

		foreach ( WPCPM_Track_Certificate::offered( $track ) as $heading ) {
			foreach ( array_keys( $heading['questions'] ) as $column ) {
				if ( in_array( WPCPM_Track_Certificate::token( (string) $column ), $typed['asked'], true ) ) {
					$rule['questions'][] = (string) $column;
				}
			}
		}

		if ( 1 === preg_match( '/\A0*[1-9][0-9]{0,3}\z/', $typed['hours'] ) ) {
			$rule['hours'] = (int) $typed['hours'];
		}

		return $rule;
	}

	/**
	 * Why a rule cannot be saved, in the page's words. The store refuses the same (`WPCPM_Track_Definition::validate()`), in
	 * words for whoever runs the command.
	 *
	 * @param int    $track The track, live.
	 * @param string $hours The hours as typed.
	 * @param array  $rule  `posted_rule()`.
	 * @return string[] Field => sentence, none when it can.
	 */
	private static function problems_of( int $track, string $hours, array $rule ): array {
		$target = WPCPM_Track_Certificate::of( $track )['target'];

		if ( '' !== $hours && $target <= 0 ) {
			return array( WPCPM_Track_Certificate::FIELD_HOURS => __( 'Nothing was saved: this track has no hours target, so its certificate cannot ask for hours.', 'wpcredits-program-manager' ) );
		}

		if ( '' !== $hours && ! isset( $rule['hours'] ) ) {
			return array( WPCPM_Track_Certificate::FIELD_HOURS => __( 'Type a whole number of hours from 1 to 9999, or leave the box empty.', 'wpcredits-program-manager' ) );
		}

		if ( isset( $rule['questions'] ) ) {
			return array();
		}

		// A rule that names no question asks the required ones, which is not what an empty form says.
		$required = array();

		foreach ( array( WPCPM_Track_Store::get( $track ), WPCPM_Track_Store::published( $track ) ) as $copy ) {
			unset( $copy['certificate'] );
			$required = array_merge( $required, WPCPM_Track_Definition::certificate_questions( (array) $copy ) );
		}

		if ( isset( $rule['hours'] ) ) {
			return array() === $required
				? array()
				: array( WPCPM_Track_Certificate::FIELD_ASKED => __( 'Choose at least one question. With none chosen the certificate asks for every question marked required.', 'wpcredits-program-manager' ) );
		}

		return array(
			WPCPM_Track_Certificate::FIELD_ASKED => $target > 0 && array() === $required
				? __( 'Choose at least one question, or type the hours.', 'wpcredits-program-manager' )
				: __( 'Choose at least one question.', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * Whether both copies of a track ask for this already, by name or because they name no question.
	 *
	 * @param int   $track The track.
	 * @param array $rule  `posted_rule()`.
	 * @return bool
	 */
	private static function asks_already( int $track, array $rule ): bool {
		foreach ( array( WPCPM_Track_Store::get( $track ), WPCPM_Track_Store::published( $track ) ) as $copy ) {
			if ( ! isset( $copy['certificate'] ) ) {
				return false;
			}

			$asked = WPCPM_Track_Definition::certificate_questions( $copy );
			$named = $rule['questions'] ?? array();
			sort( $asked );
			sort( $named );

			if ( $asked !== $named || (int) ( $copy['certificate']['hours'] ?? 0 ) !== ( $rule['hours'] ?? 0 ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * What every press starts with: the right, the nonce, and a live track. Ends a press that lacks one.
	 *
	 * @param string $action The press.
	 * @return int The track.
	 */
	private function begin( string $action ): int {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		check_admin_referer( $action );

		$track = WPCPM_Request::posted_id( 'track' );

		if ( ! is_array( WPCPM_Track_Store::get( $track ) ) ) {
			$this->back( 0, 'error', __( 'That track does not exist.', 'wpcredits-program-manager' ) );
		}

		if ( ! self::live( $track ) ) {
			$this->back( $track, 'error', __( 'Set the certificate once the track is live.', 'wpcredits-program-manager' ) );
		}

		return $track;
	}

	/**
	 * Whether a track is live.
	 *
	 * @param int $track The track.
	 * @return bool
	 */
	private static function live( int $track ): bool {
		return in_array( WPCPM_Track_Store::state( $track ), array( 'published', 'changed' ), true );
	}

	/**
	 * End a press on a page that no longer says what is stored: the track was saved, published or taken off the live site
	 * since, or the code was changed.
	 *
	 * @param int        $track The track.
	 * @param string     $then  What to do, one sentence.
	 * @param string     $part  The form it was, as `KEPT` names it; '' for a press with none.
	 * @param array|null $typed What to keep for the form; null for a press with nothing to keep.
	 * @param bool       $code  Whether the press is about the code.
	 */
	private function fresh( int $track, string $then, string $part = '', ?array $typed = null, bool $code = false ): void {
		$fields = array( WPCPM_Track_Builder::FIELD_REVISION, WPCPM_Track_Builder::FIELD_LIVE );

		if ( $code ) {
			$fields[] = WPCPM_Track_Certificate::FIELD_MARK;
		}

		foreach ( $fields as $field ) {
			if ( WPCPM_Track_Builder::from_before( $field ) ) {
				$this->refuse( $track, __( 'Nothing was changed: the site was updated while the page was open.', 'wpcredits-program-manager' ) . ' ' . $then, $part, array(), $typed );
			}
		}

		if ( WPCPM_Track_Store::revision( $track ) !== WPCPM_Request::posted_text( WPCPM_Track_Builder::FIELD_REVISION ) ) {
			$user = get_userdata( (int) WPCPM_Track_Store::saved_by( $track ) );
			$said = sprintf(
				/* translators: 1: the display name of the Administrator who saved the track, 2: the date and time of that save. */
				__( 'Nothing was changed: %1$s saved this track at %2$s, after you opened it.', 'wpcredits-program-manager' ),
				$user ? $user->display_name : __( 'An Administrator', 'wpcredits-program-manager' ),
				wp_date( get_option( 'date_format', 'F j, Y' ) . ' ' . get_option( 'time_format', 'g:i a' ), (int) WPCPM_Track_Store::saved_at( $track ) )
			);

			$this->refuse( $track, $said . ' ' . $then, $part, array(), $typed );
		}

		if ( WPCPM_Track_Store::live_mark( $track ) !== WPCPM_Request::posted_text( WPCPM_Track_Builder::FIELD_LIVE ) || ! self::live( $track ) ) {
			$this->refuse( $track, __( 'Nothing was changed: the track was published, or taken off the live site, after you opened the page.', 'wpcredits-program-manager' ) . ' ' . $then, $part, array(), $typed );
		}

		if ( $code && WPCPM_Certificate_Codes::mark( WPCPM_Track_Certificate::of( $track )['key'] ) !== WPCPM_Request::posted_text( WPCPM_Track_Certificate::FIELD_MARK ) ) {
			$this->refuse( $track, self::code_refusal( new WP_Error( 'wpcpm_code_changed' ), $then ), $part );
		}
	}

	/**
	 * Take the track's turn for a press whose page still says what is stored. Ends any other, and nothing is written by it.
	 *
	 * @param int        $track The track.
	 * @param string     $then  What to do after a refusal, one sentence.
	 * @param string     $part  The form it was, as `KEPT` names it; '' for a press with none.
	 * @param array|null $typed What to keep for the form; null for a press with nothing to keep.
	 */
	private function hold( int $track, string $then, string $part = '', ?array $typed = null ): void {
		$this->fresh( $track, $then, $part, $typed );

		if ( ! WPCPM_Track_Turn::take( $track ) ) {
			$this->refuse( $track, __( 'Nothing was changed: somebody else is saving this track right now.', 'wpcredits-program-manager' ) . ' ' . $then, $part, array(), $typed );
		}

		// Again inside the turn: from here on nobody else writes the track.
		$this->fresh( $track, $then, $part, $typed );
	}

	/**
	 * One line in the track's log: that it changed, when and who did it, and nothing of what changed.
	 *
	 * @param int    $track The track.
	 * @param string $did   What happened, as History names it.
	 */
	private static function log( int $track, string $did ): void {
		// The store gave the turn back with its own write. The log is read and written whole, so it takes one too.
		WPCPM_Track_Turn::take( $track );
		WPCPM_Track_Store::log( $track, $did );
	}

	/**
	 * End a press that did nothing, the form it was open again.
	 *
	 * @param int        $track    The track.
	 * @param string     $message  Why.
	 * @param string     $part     The form it was, as `KEPT` names it; '' for a press with none.
	 * @param string[]   $problems Field => sentence.
	 * @param array|null $typed    What was typed, never for the code.
	 */
	private function refuse( int $track, string $message, string $part = '', array $problems = array(), ?array $typed = null ): void {
		$kept = array(
			'part'     => $part,
			'typed'    => (array) $typed,
			'problems' => $problems,
		);

		$this->back( $track, 'error', $message, '' === $part ? array() : array( WPCPM_Track_Certificate::KEPT => $kept ) );
	}

	/**
	 * Back to the track's page, with a message for it.
	 *
	 * @param int    $track   The track, 0 for the list of tracks.
	 * @param string $status  `success` or `error`.
	 * @param string $message The message.
	 * @param array  $kept    What the page keeps beside it.
	 */
	private function back( int $track, string $status, string $message, array $kept = array() ): void {
		WPCPM_Track_Turn::end();

		$args    = $track > 0 ? array( WPCPM_Tracks_View::ARG_TRACK => $track ) : array();
		$url     = WPCPM_Tracks_View::url( $args );
		$outcome = array(
			'status'  => $status,
			'message' => $message,
		);

		WPCPM_Tracks_View::leave( $outcome + $kept, $args );
		wp_safe_redirect( WPCPM_Return::url( $url ) );
		exit;
	}
}
