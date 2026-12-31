<?php
/**
 * A graduate's own yes to being shown on the Student Impact page.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether a graduate agreed to be shown on the Student Impact page: the account's own yes, and nothing else.
 *
 * The Student Impact page is public. It names nobody who did not agree here, in their own account
 * (`WPCPM_Graduates::shown()`, the filter `wpcpm_graduates_shown`). Whether somebody is a graduate is the enrollment's to
 * say, never this key's: it is read again each time. The yes goes with the last graduated enrollment, so nothing is kept
 * that nobody can see, and somebody who graduates again is asked again (`follow()`).
 *
 * **The yes is the graduate's alone.** The box stands on the Student Report Card under My profile, and only the graduate
 * may tick it. An Administrator who opens that card reads whether the graduate agreed, and may take them off, after a
 * question: they cannot put them back. Nobody else sees it or may change it.
 *
 * **A yes is for one WordPress.org username**, kept with its time. The page finds a photo and its figures by the username,
 * so a yes that outlived a change of it would show somebody else. A yes ends when the username changes, whoever changed it,
 * and does not come back with the old one. A note of the old username stays, under a key of its own, so that the box can
 * say why it is off; the next save removes it. No yes is taken while an enrollment that is not the account's
 * holds the same username: another person's, or an older one of their own with no account.
 *
 * Each press that changes something leaves a line in the enrollment's history with who made it, as the plugin keeps
 * every change of an enrollment. A yes whose line cannot be written is not kept; a no is kept whatever happens to its
 * line, so nothing stands between a person and their untick, the freeze of the records included. Both are read again
 * after the write: the line and the card say what is kept then, never what was asked.
 */
final class WPCPM_Impact_Consent {

	/** User meta: `at` (when the graduate agreed, a Unix time) and `username` (what for). An account without it did not agree. */
	const META = 'wpcpm_impact_shown';

	/** User meta: the username of a yes that ended because the username changed. A note for the card, never a yes. */
	const META_BEFORE = 'wpcpm_impact_before';

	/** The press: the `admin-post.php` action, and the start of its nonce's action, the student's account after it. */
	const ACTION = 'wpcpm_impact_consent';

	/** The box's field. */
	const FIELD = 'wpcpm_impact_show';

	/** The username the box was drawn with: what the graduate read before they ticked it. */
	const FIELD_USERNAME = 'wpcpm_impact_username';

	/** The box's place on the card, and the channel of the line shown after a press. */
	const ANCHOR        = 'wpcpm-impact';
	const FLASH_CHANNEL = 'impact';

	/** The public page's slug, where the Student Impact plugin draws it. */
	const PAGE = 'student-impact';

	/** The privacy tools' ID for both. */
	const PRIVACY_ID = 'wpcpm-impact-page';

	/**
	 * Hooks.
	 */
	public static function init(): void {
		// Logged in only: there is no `nopriv` twin, so a visitor never reaches it.
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'wpcpm_enrollment_made', array( __CLASS__, 'follow' ) );
		add_action( 'wpcpm_enrollment_moved', array( __CLASS__, 'follow' ) );
		add_action( 'wpcpm_enrollment_removed', array( __CLASS__, 'follow' ) );
		add_action( 'wpcpm_enrollment_changed', array( __CLASS__, 'follow' ), 10, 2 );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
	}

	/**
	 * What an account agreed to: a time and the username the yes was given for. Anything less is no yes.
	 *
	 * @param int $user_id The account.
	 * @return array `at` (a Unix time, 0 for no yes) and `username` ('' for no yes).
	 */
	private static function kept( int $user_id ): array {
		$kept     = get_user_meta( $user_id, self::META, true );
		$at       = is_array( $kept ) && isset( $kept['at'] ) ? (int) $kept['at'] : 0;
		$username = is_array( $kept ) && isset( $kept['username'] ) && is_string( $kept['username'] ) ? $kept['username'] : '';

		return $at > 0 && '' !== $username ? compact( 'at', 'username' ) : array(
			'at'       => 0,
			'username' => '',
		);
	}

	/**
	 * The username an account agreed to be shown under.
	 *
	 * @param int $user_id The account.
	 * @return string '' when it did not agree.
	 */
	public static function agreed_as( int $user_id ): string {
		return self::kept( $user_id )['username'];
	}

	/**
	 * The username an account had agreed under before it changed.
	 *
	 * @param int $user_id The account.
	 * @return string '' for no such note.
	 */
	private static function before( int $user_id ): string {
		$before = get_user_meta( $user_id, self::META_BEFORE, true );

		return is_string( $before ) ? $before : '';
	}

	/**
	 * The box on a graduate's card, for the graduate; for an Administrator, what the graduate chose. Nothing for
	 * anybody else, and nothing on the card of somebody who has not graduated.
	 *
	 * @param WP_User $student Whose card it is.
	 * @param WP_User $viewer  Who reads it.
	 */
	public static function render( WP_User $student, WP_User $viewer ): void {
		$student_id = (int) $student->ID;
		$own        = $student_id > 0 && (int) $viewer->ID === $student_id;

		if ( ! $own && ! user_can( $viewer, WPCPM_Roles::CAP_MANAGE ) ) {
			return;
		}

		$graduate = WPCPM_Graduates::account( $student_id );

		if ( ! $graduate['graduate'] ) {
			return;
		}

		// Straight into the profile's block, with no box of its own: the parts then keep their room to what is above.
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Built of the shared parts, which escape every value they print.
		echo WPCPM_UI::heading( __( 'Student Impact page', 'wpcredits-program-manager' ), 'h4', self::ANCHOR );
		echo self::said();
		echo $own ? self::box( $student_id, $graduate ) : self::choice( $student, $graduate );
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * What ticking the box means, then the graduate's own box and its button: read first, then agreed to.
	 *
	 * @param int   $student_id The graduate's account.
	 * @param array $graduate   What `WPCPM_Graduates::account()` says of it.
	 * @return string Escaped markup.
	 */
	private static function box( int $student_id, array $graduate ): string {
		$page  = self::page_url();
		$rules = esc_html__( 'The page shows the most active graduates who agreed. Your card appears when WordPress.org has a profile under your username, and that can take up to a week. You can untick the box at any time, and your card then goes within a few minutes.', 'wpcredits-program-manager' );

		if ( '' !== $page ) {
			$rules .= ' <a href="' . esc_url( $page ) . '">' . esc_html__( 'See the Student Impact page', 'wpcredits-program-manager' ) . '</a>';
		}

		$html = WPCPM_UI::intro( __( 'If you tick the box, anyone on the web can see:', 'wpcredits-program-manager' ) )
			. WPCPM_UI::checklist(
				array(
					__( 'your name, profile photo and WordPress.org username, with a link to your profile', 'wpcredits-program-manager' ),
					__( 'your contribution team', 'wpcredits-program-manager' ),
					__( 'your impact and contribution figures for the last 12 months, and how many contributions were high-impact', 'wpcredits-program-manager' ),
					__( 'whether you contributed in the last 90 days', 'wpcredits-program-manager' ),
					__( 'your place in the list', 'wpcredits-program-manager' ),
				)
			)
			. WPCPM_UI::intro( '', '', '', $rules );

		// A yes is for one username, so with none there is no box to tick.
		if ( '' === $graduate['username'] ) {
			return $html . WPCPM_UI::intro( '', '', '', self::nameless( $student_id, $graduate['key'] ) );
		}

		return $html . WPCPM_UI::intro( '', '', '', self::whose( $graduate ) )
			. self::why_not( $graduate, self::before( $student_id ) )
			. self::form_open( $student_id )
			. '<input type="hidden" name="' . esc_attr( self::FIELD_USERNAME ) . '" value="' . esc_attr( $graduate['username'] ) . '">'
			. WPCPM_UI::choices(
				array(
					'id'      => 'wpcpm-impact-show',
					'name'    => self::FIELD,
					'type'    => 'checkbox',
					'options' => array( '1' => __( 'Show me on the Student Impact page', 'wpcredits-program-manager' ) ),
					'checked' => self::agreed_as( $student_id ) === $graduate['username'] ? array( '1' ) : array(),
				)
			)
			. WPCPM_UI::actions(
				array(
					WPCPM_UI::button(
						array(
							'label' => __( 'Save', 'wpcredits-program-manager' ),
							'kind'  => 'primary',
							'type'  => 'submit',
							'side'  => 'front',
						)
					),
				)
			)
			. '</form>';
	}

	/**
	 * Whose card it would be, as the page prints it, the profile linked: the name is the enrollment's, which can be
	 * another than the account's, and a mistyped username is somebody else's profile.
	 *
	 * @param array $graduate What `WPCPM_Graduates::account()` says of the graduate.
	 * @return string Escaped markup.
	 */
	private static function whose( array $graduate ): string {
		return sprintf(
			/* translators: 1: the graduate's name, 2: their WordPress.org username with its at-sign, as a link to their profile. */
			esc_html__( 'The name and username on your card: %1$s, %2$s.', 'wpcredits-program-manager' ),
			'<strong>' . esc_html( $graduate['name'] ) . '</strong>',
			'<a href="' . esc_url( WPCPM_WPorg_Profile::BASE . rawurlencode( $graduate['username'] ) . '/' ) . '">@' . esc_html( $graduate['username'] ) . '</a>'
		);
	}

	/**
	 * Why a graduate with a username is not shown, or cannot be: an enrollment that is not the account's holds it too, or
	 * it changed after they agreed. It may have changed back since.
	 *
	 * @param array  $graduate What `WPCPM_Graduates::account()` says of the graduate.
	 * @param string $before   The username they had agreed under before it changed, '' for none.
	 * @return string Escaped markup, '' when neither is so.
	 */
	private static function why_not( array $graduate, string $before ): string {
		if ( $graduate['shared'] ) {
			return WPCPM_UI::intro(
				'',
				'',
				'',
				sprintf(
					/* translators: 1: a WordPress.org username, 2: the program's email address, as a link. */
					esc_html__( 'Another enrollment in the program has the username @%1$s too, so nobody is shown under it. If you want to be on the page, write to %2$s.', 'wpcredits-program-manager' ),
					esc_html( $graduate['username'] ),
					self::contact()
				)
			);
		}

		if ( '' === $before ) {
			return '';
		}

		if ( $before === $graduate['username'] ) {
			return WPCPM_UI::intro( __( 'Your WordPress.org username changed since you agreed. Tick the box again to be shown.', 'wpcredits-program-manager' ) );
		}

		/* translators: 1: the WordPress.org username the graduate agreed under, 2: the one they have now. */
		return WPCPM_UI::intro( sprintf( __( 'Your WordPress.org username changed from @%1$s to @%2$s since you agreed. Tick the box again to be shown.', 'wpcredits-program-manager' ), $before, $graduate['username'] ) );
	}

	/**
	 * What a graduate with no username on record can do about it: add it in their own report form where that asks for the
	 * profile, else write to the program.
	 *
	 * @param int    $student_id The graduate's account.
	 * @param string $key        Their graduated enrollment.
	 * @return string Escaped markup.
	 */
	private static function nameless( int $student_id, string $key ): string {
		$form = WPCPM_Student_Report_Form::asks_for_profile( $student_id, $key ) ? WPCPM_Students_Dashboard::view_card_url( 'report-form' ) : '';

		if ( '' !== $form ) {
			return sprintf(
				/* translators: 1: opens the link to the student's report form, 2: closes it. */
				esc_html__( 'The page needs your WordPress.org username, and we have none for you. Add your WordPress.org profile in your %1$sreport form%2$s, then come back here.', 'wpcredits-program-manager' ),
				'<a href="' . esc_url( $form ) . '">',
				'</a>'
			);
		}

		return sprintf(
			/* translators: %s: the program's email address, as a link. */
			esc_html__( 'The page needs your WordPress.org username, and we have none for you. To add it, write to %s.', 'wpcredits-program-manager' ),
			self::contact()
		);
	}

	/**
	 * The program's address, as a link.
	 *
	 * @return string Escaped markup.
	 */
	private static function contact(): string {
		return '<a href="mailto:' . esc_attr( WPCPM_Student_Registration_Form::CONTACT ) . '">' . esc_html( WPCPM_Student_Registration_Form::CONTACT ) . '</a>';
	}

	/**
	 * What the graduate chose, for an Administrator, with the way to take them off while a yes is kept.
	 *
	 * @param WP_User $student  The graduate.
	 * @param array   $graduate What `WPCPM_Graduates::account()` says of them.
	 * @return string Escaped markup.
	 */
	private static function choice( WP_User $student, array $graduate ): string {
		$kept   = self::kept( (int) $student->ID );
		$before = self::before( (int) $student->ID );
		$only   = WPCPM_UI::intro( __( 'Only the graduate can agree, in their own account.', 'wpcredits-program-manager' ), 'muted' );
		$why    = '';

		if ( $graduate['shared'] ) {
			/* translators: %s: a WordPress.org username. */
			$why = WPCPM_UI::intro( sprintf( __( 'Another enrollment in the program has the username @%s too, so nobody is shown under it.', 'wpcredits-program-manager' ), $graduate['username'] ) );
		} elseif ( '' !== $before ) {
			/* translators: %s: the WordPress.org username the graduate had agreed under. */
			$why = WPCPM_UI::intro( sprintf( __( 'They agreed as @%s. Their username changed after that, so they are not shown until they agree again.', 'wpcredits-program-manager' ), $before ) );
		}

		if ( '' === $kept['username'] ) {
			return WPCPM_UI::intro( '', '', '', WPCPM_UI::state_tag( 'optional', __( 'Not agreed', 'wpcredits-program-manager' ) ) ) . $why . $only;
		}

		/* translators: %s: the day the graduate agreed. */
		$on = sprintf( __( 'Agreed on %s', 'wpcredits-program-manager' ), WPCPM_Dates::day( $kept['at'] ) );

		return WPCPM_UI::intro( '', '', '', WPCPM_UI::state_tag( 'done', $on ) ) . $why . $only
			. self::form_open( (int) $student->ID )
			. WPCPM_UI::actions(
				array(
					WPCPM_UI::button(
						array(
							'label'   => __( 'Take off the page', 'wpcredits-program-manager' ),
							'kind'    => 'danger',
							'type'    => 'submit',
							'confirm' => self::question( $student ),
							'side'    => 'front',
						)
					),
				)
			)
			. '</form>';
	}

	/**
	 * The question before an Administrator takes a graduate off.
	 *
	 * @param WP_User $student The graduate.
	 * @return string
	 */
	private static function question( WP_User $student ): string {
		/* translators: %s: the graduate's name. */
		return sprintf( __( 'Take %s off the Student Impact page? Only they can put themselves back.', 'wpcredits-program-manager' ), (string) $student->display_name );
	}

	/**
	 * The form's opening tag, with what every press carries.
	 *
	 * @param int $student_id The graduate's account.
	 * @return string Escaped markup.
	 */
	private static function form_open( int $student_id ): string {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-wpcpm-once data-wpcpm-busy="' . esc_attr__( 'Saving', 'wpcredits-program-manager' ) . '">'
			. '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">'
			. '<input type="hidden" name="student" value="' . esc_attr( (string) $student_id ) . '">'
			. WPCPM_UI::nonce( self::ACTION . '_' . $student_id );
	}

	/**
	 * Where the public page is, while it is published.
	 *
	 * @return string An address, or ''.
	 */
	private static function page_url(): string {
		$page = get_page_by_path( self::PAGE );

		return $page instanceof WP_Post && 'publish' === $page->post_status ? (string) get_permalink( $page ) : '';
	}

	/**
	 * The line after a press, once.
	 *
	 * @return string Escaped markup, or ''.
	 */
	private static function said(): string {
		// The page can be drawn after the freeze ended, and the freeze then has no sentence left.
		$frozen   = WPCPM_People_Freeze::sentence();
		$messages = array(
			'on'      => array( 'success', __( 'Saved. You agreed to be shown on the Student Impact page.', 'wpcredits-program-manager' ) ),
			'off'     => array( 'success', __( 'Saved. You are not shown on the Student Impact page.', 'wpcredits-program-manager' ) ),
			'taken'   => array( 'success', __( 'Taken off. This graduate is not shown on the Student Impact page.', 'wpcredits-program-manager' ) ),
			'stands'  => array( 'info', __( 'You agreed, and that stands. Your card is not shown now. The reason is below.', 'wpcredits-program-manager' ) ),
			'refused' => array( 'error', __( 'Your choice was not saved. The reason is below.', 'wpcredits-program-manager' ) ),
			'renamed' => array( 'error', __( 'Your choice was not saved: the username on your card changed after you opened this page. Check it below, then tick the box again.', 'wpcredits-program-manager' ) ),
			'failed'  => array( 'error', __( 'Your choice was not saved. Please try again.', 'wpcredits-program-manager' ) ),
			'frozen'  => array( 'error', '' !== $frozen ? $frozen : __( 'Your choice was not saved, because the records were being moved. Please try again.', 'wpcredits-program-manager' ) ),
		);
		$status   = WPCPM_Flash::take( self::FLASH_CHANNEL );
		$message  = is_string( $status ) && isset( $messages[ $status ] ) ? $messages[ $status ] : array( '', '' );

		return '' === $message[1] ? '' : WPCPM_Dashboard_Card::message( $message[0], $message[1], 'wpcpm-notes__message' );
	}

	/**
	 * A press: the graduate's own yes or no, or an Administrator's no.
	 *
	 * The nonce is bound to the account the post names, so no form for one account serves another. A yes is taken from
	 * the graduate alone, for the username they read above the box, while their enrollment still has it and nobody else's
	 * does. A press that changes nothing writes nothing.
	 */
	public static function handle(): void {
		$student_id = WPCPM_Request::posted_id( 'student' );

		check_admin_referer( self::ACTION . '_' . $student_id );

		$me  = (int) get_current_user_id();
		$own = $student_id > 0 && $me === $student_id;
		$yes = '1' === WPCPM_Request::posted_key( self::FIELD );

		if ( ! $own && ( $yes || $student_id <= 0 || ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) ) {
			wp_die( esc_html__( 'Only the graduate can agree, in their own account.', 'wpcredits-program-manager' ), '', array( 'response' => 403 ) );
		}

		$graduate = WPCPM_Graduates::account( $student_id );

		if ( $yes && ! $graduate['graduate'] ) {
			wp_die( esc_html__( 'Only a graduate can be shown on the Student Impact page.', 'wpcredits-program-manager' ), '', array( 'response' => 403 ) );
		}

		$agreed = self::agreed_as( $student_id );
		$status = $yes ? 'on' : ( $own ? 'off' : 'taken' );

		if ( $yes && ( '' === $graduate['username'] || $graduate['shared'] ) ) {
			$status = '' !== $agreed && $agreed === $graduate['username'] ? 'stands' : 'refused';
		} elseif ( $yes && $agreed !== $graduate['username'] ) {
			$status = WPCPM_Request::posted_text( self::FIELD_USERNAME ) === $graduate['username'] ? self::agree( $student_id, $graduate ) : 'renamed';
		} elseif ( ! $yes && '' !== $agreed ) {
			$student = get_userdata( $student_id );

			if ( ! $own && $student instanceof WP_User ) {
				WPCPM_Request::ask_first(
					array(
						'question'     => self::question( $student ),
						'button'       => __( 'Take off the page', 'wpcredits-program-manager' ),
						'nonce_action' => self::ACTION . '_' . $student_id,
						'back'         => self::back_to( $student_id ),
					)
				);
			}

			if ( ! self::take_off( $student_id, $graduate['key'], $me, $own ) ) {
				$status = 'failed';
			}
		} elseif ( ! $yes && $own && '' !== self::before( $student_id ) && ! self::forget( $student_id ) ) {
			$status = 'failed';
		}

		WPCPM_Flash::set( self::FLASH_CHANNEL, $status );
		wp_safe_redirect( self::back_to( $student_id ) );
		exit;
	}

	/**
	 * Keep a graduate's yes, with its line in the history.
	 *
	 * @param int   $student_id The graduate, whose own press it is.
	 * @param array $graduate   What `WPCPM_Graduates::account()` says of them.
	 * @return string What to say: `on`, `frozen` or `failed`.
	 */
	private static function agree( int $student_id, array $graduate ): string {
		// While the records are being moved the card says that saving waits, and the line belongs to a record.
		if ( WPCPM_People_Freeze::holds() ) {
			return 'frozen';
		}

		update_user_meta(
			$student_id,
			self::META,
			array(
				'at'       => time(),
				'username' => $graduate['username'],
			)
		);

		if ( self::agreed_as( $student_id ) !== $graduate['username'] ) {
			return 'failed';
		}

		if ( self::line( $graduate['key'], $student_id, 'agreed' ) ) {
			delete_user_meta( $student_id, self::META_BEFORE );
			self::refresh_public_page();

			return 'on';
		}

		self::forget( $student_id );

		return 'failed';
	}

	/**
	 * Remove what an account agreed to, and the note of a yes that a changed username ended.
	 *
	 * @param int $user_id The account.
	 * @return bool Whether nothing is kept after it.
	 */
	private static function forget( int $user_id ): bool {
		delete_user_meta( $user_id, self::META );
		delete_user_meta( $user_id, self::META_BEFORE );

		return ! self::holds( $user_id );
	}

	/**
	 * Whether anything is kept of an account's choice, a yes or a note.
	 *
	 * @param int $user_id The account.
	 * @return bool
	 */
	private static function holds( int $user_id ): bool {
		return '' !== get_user_meta( $user_id, self::META, true ) || '' !== get_user_meta( $user_id, self::META_BEFORE, true );
	}

	/**
	 * Remove a yes, and say so in the history. The removal stands whatever becomes of the line.
	 *
	 * @param int    $student_id The account.
	 * @param string $key        Its graduated enrollment, '' when it has none now: there is then no history to write in.
	 * @param int    $actor      Who pressed.
	 * @param bool   $own        Whether that is the graduate.
	 * @return bool Whether the yes is gone.
	 */
	private static function take_off( int $student_id, string $key, int $actor, bool $own ): bool {
		if ( ! self::forget( $student_id ) ) {
			return false;
		}

		self::refresh_public_page();

		if ( '' !== $key ) {
			self::line( $key, $actor, $own ? 'left' : 'taken' );
		}

		return true;
	}

	/**
	 * After an enrollment was made, changed, moved or removed: a yes goes when its person has no graduated enrollment any more,
	 * or none with a username it could be for, and when that username is another one now. The history says so, as a line
	 * of the site's own; an erased enrollment gets none. The public page's kept copy goes when the card of somebody who
	 * agreed may have changed, and at any changed username, since it can be one that somebody shown has. It goes too when
	 * an enrollment with the username of somebody who agreed came, went or changed state: their card goes, or returns.
	 *
	 * @param mixed      $key     The enrollment's key.
	 * @param mixed|null $changes After a change, field => its `from` and `to`; the account it was taken off is among them.
	 *                            Null after anything else.
	 */
	public static function follow( $key, $changes = null ): void {
		$record = WPCPM_Enrollments::get( WPCPM_Enrollments::find_by_key( $key, true ) );

		// Who is a graduate is known here only while the site keeps the record.
		if ( null === $record || ! WPCPM_People::on_site() ) {
			return;
		}

		$erased = WPCPM_Enrollments::is_erased( $record );
		$stale  = isset( $changes['username'] );

		if ( $erased && $stale ) {
			self::username_erased( $changes['username']['from'] ?? '' );
		}

		foreach ( null === $changes ? WPCPM_Graduates::accounts_named( $record['username'] ) : array() as $user_id ) {
			$stale = $stale || '' !== self::agreed_as( $user_id );
		}

		foreach ( array_unique( array( (int) $record['user_id'], (int) ( $changes['user_id']['from'] ?? 0 ) ) ) as $user_id ) {
			if ( $user_id <= 0 || ! self::holds( $user_id ) ) {
				continue;
			}

			$agreed   = self::agreed_as( $user_id );
			$graduate = WPCPM_Graduates::account( $user_id );
			$stale    = $stale || '' !== $agreed;
			$ends     = '' === $graduate['username'] || ( '' !== $agreed && $agreed !== $graduate['username'] );

			if ( ! $ends || ! self::forget( $user_id ) || '' === $agreed ) {
				continue;
			}

			if ( '' !== $graduate['username'] ) {
				update_user_meta( $user_id, self::META_BEFORE, $agreed );
			}

			if ( $erased ) {
				continue;
			}

			if ( $graduate['graduate'] ) {
				$what = '' !== $graduate['username'] ? 'renamed' : 'nameless';
			} else {
				$what = (int) $record['user_id'] > 0 ? 'ended' : 'unheld';
			}

			self::line( (string) $record['key'], 0, $what );
		}

		if ( $stale ) {
			self::refresh_public_page();
		}
	}

	/**
	 * Tell the host's page cache that the Student Impact page has changed, as `WPCPM_Sponsor_Event` does for the
	 * Partners page: `clean_post_cache()` of the page, which the host purges the page's address on. Without it signed-out
	 * visitors read the copy with the old cards until it expires.
	 */
	private static function refresh_public_page(): void {
		$page = get_page_by_path( self::PAGE );

		if ( $page instanceof WP_Post ) {
			clean_post_cache( $page->ID );
		}
	}

	/**
	 * Say that the person with a WordPress.org username was erased, so that whoever keeps something under it lets go. Not
	 * while another enrollment has the username: what was read under it is about that person's profile now.
	 *
	 * @param mixed $username The username, as it stood on the record.
	 * @param int   $user_id  The account being erased, whose own enrollments still have it; 0 after an enrollment's own.
	 */
	private static function username_erased( $username, int $user_id = 0 ): void {
		$username = WPCPM_Mentors_Sync::typed_username( $username );

		if ( '' !== $username && ! WPCPM_Graduates::held_by_another( $username, $user_id ) ) {
			/**
			 * A person of the program was erased. Student Impact, which reads every graduate's public profile, removes what
			 * it read under this username.
			 *
			 * @param string $username The WordPress.org username, in lower case.
			 */
			do_action( 'wpcpm_username_erased', $username );
		}
	}

	/**
	 * One line in an enrollment's history.
	 *
	 * @param string $key   The enrollment.
	 * @param int    $actor Who pressed, 0 for the site itself.
	 * @param string $what  `agreed` or `left` (the graduate's own press), `taken` (an Administrator's), `ended`,
	 *                      `unheld`, `nameless` or `renamed` (the site's own, `follow()`).
	 * @return bool Whether it was written.
	 */
	private static function line( string $key, int $actor, string $what ): bool {
		$grounds = array(
			'agreed' => WPCPM_Institution_Audit::GROUND_STUDENT,
			'left'   => WPCPM_Institution_Audit::GROUND_STUDENT,
			'taken'  => WPCPM_Institution_Audit::GROUND_MANAGER,
		);
		$written = WPCPM_Institution_Audit::record_enrollment(
			array(
				'kind'       => WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED,
				'enrollment' => $key,
				'subject'    => $key,
				'actor'      => $actor,
				'ground'     => $grounds[ $what ] ?? WPCPM_Institution_Audit::GROUND_SYSTEM,
				'message'    => WPCPM_Language::for_the_record(
					static function () use ( $what ) {
						$messages = array(
							'agreed'   => __( 'Agreed to be shown on the Student Impact page.', 'wpcredits-program-manager' ),
							'left'     => __( 'Took themselves off the Student Impact page.', 'wpcredits-program-manager' ),
							'taken'    => __( 'Taken off the Student Impact page by an Administrator.', 'wpcredits-program-manager' ),
							'ended'    => __( 'Taken off the Student Impact page: they have no enrollment at Graduated any more.', 'wpcredits-program-manager' ),
							'unheld'   => __( 'Taken off the Student Impact page: no account holds this enrollment any more.', 'wpcredits-program-manager' ),
							'nameless' => __( 'Taken off the Student Impact page: no WordPress.org username is on their enrollment any more.', 'wpcredits-program-manager' ),
							'renamed'  => __( 'Taken off the Student Impact page: their WordPress.org username changed after they agreed.', 'wpcredits-program-manager' ),
						);

						return $messages[ $what ];
					}
				),
				'data'       => array( 'impact_page' => 'agreed' === $what ? 'on' : 'off' ),
			)
		);

		return ! is_wp_error( $written );
	}

	/**
	 * The box on the card the press came from.
	 *
	 * @param int $student_id Whose card.
	 * @return string An address.
	 */
	private static function back_to( int $student_id ): string {
		$url = WPCPM_Students_Dashboard::view_url( WPCPM_Students_Dashboard::VIEW_PROGRAM, WPCPM_Students_Dashboard::managed_student( $student_id ) );

		return ( '' !== $url ? $url : WPCPM_Students_Dashboard::card_url( $student_id ) ) . '#' . self::ANCHOR;
	}

	/**
	 * The entry in WordPress's Export Personal Data tool.
	 *
	 * @param array $exporters WordPress's exporters.
	 * @return array The same, with ours.
	 */
	public static function register_exporter( $exporters ) {
		$exporters                     = is_array( $exporters ) ? $exporters : array();
		$exporters[ self::PRIVACY_ID ] = array(
			'exporter_friendly_name' => __( 'WPCredits Student Impact page', 'wpcredits-program-manager' ),
			'callback'               => array( __CLASS__, 'export' ),
		);

		return $exporters;
	}

	/**
	 * The entry in WordPress's Erase Personal Data tool.
	 *
	 * @param array $erasers WordPress's erasers.
	 * @return array The same, with ours.
	 */
	public static function register_eraser( $erasers ) {
		$erasers                     = is_array( $erasers ) ? $erasers : array();
		$erasers[ self::PRIVACY_ID ] = array(
			'eraser_friendly_name' => __( 'WPCredits Student Impact page', 'wpcredits-program-manager' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);

		return $erasers;
	}

	/**
	 * The account an address belongs to.
	 *
	 * @param mixed $email The address the tool asks about.
	 * @return int 0 for none.
	 */
	private static function account_of( $email ): int {
		$user = is_string( $email ) && '' !== trim( $email ) ? get_user_by( 'email', trim( $email ) ) : false;

		// The database matches an address without regard to accents; only an account whose own address is this one counts.
		return $user && strtolower( trim( (string) $user->user_email ) ) === strtolower( trim( $email ) ) ? (int) $user->ID : 0;
	}

	/**
	 * The exporter: that the person agreed, when, and for which username; or the username of a yes that ended when it changed.
	 *
	 * @param string $email The person's address.
	 * @param int    $page  The page asked for; everything is on the first.
	 * @return array `data` and `done`.
	 */
	public static function export( $email, $page = 1 ) {
		$user_id = 1 === (int) $page ? self::account_of( $email ) : 0;
		$kept    = self::kept( $user_id );
		$before  = self::before( $user_id );
		$found   = array();
		$data    = array();

		if ( $kept['at'] > 0 ) {
			$found[] = array(
				'name'  => __( 'Agreed to be shown on the Student Impact page', 'wpcredits-program-manager' ),
				'value' => WPCPM_Dates::day( $kept['at'] ),
			);
			$found[] = array(
				'name'  => __( 'WordPress.org username they agreed to be shown under', 'wpcredits-program-manager' ),
				'value' => $kept['username'],
			);
		}

		if ( '' !== $before ) {
			$found[] = array(
				'name'  => __( 'WordPress.org username they had agreed to be shown under before it changed', 'wpcredits-program-manager' ),
				'value' => $before,
			);
		}

		if ( array() !== $found ) {
			$data[] = array(
				'group_id'    => self::PRIVACY_ID,
				'group_label' => __( 'Student Impact page', 'wpcredits-program-manager' ),
				'item_id'     => self::PRIVACY_ID . '-' . $user_id,
				'data'        => $found,
			);
		}

		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * The eraser: the yes goes, so the person is not shown from the next drawing of the page, and what Student Impact read
	 * under the username it was for.
	 *
	 * @param string $email The person's address.
	 * @param int    $page  The page asked for; there is one.
	 * @return array `items_removed`, `items_retained`, `messages` and `done`.
	 */
	public static function erase( $email, $page = 1 ) {
		unset( $page );

		$user_id   = self::account_of( $email );
		$usernames = array_unique( array( self::agreed_as( $user_id ), self::before( $user_id ) ) );
		$had       = $user_id > 0 && self::holds( $user_id );
		$gone      = $had && self::forget( $user_id );

		if ( $gone ) {
			foreach ( $usernames as $username ) {
				self::username_erased( $username, $user_id );
			}

			self::refresh_public_page();
		}

		return array(
			'items_removed'  => $gone,
			'items_retained' => $had && ! $gone,
			'messages'       => array(),
			'done'           => true,
		);
	}
}
