<?php
/**
 * The invitations of the Administrator Dashboard's Students view.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the wp-admin Students screen's Accounts tab held, in the one list of students (1.123.140): who was never invited
 * and who was, and a button on each row that sends one. Several are sent from the bar over the list, with every other
 * action for several students (`WPCPM_Students_Bulk`).
 *
 * `WPCPM_Students_View` draws the day and the button only while its field Invitation holds a choice. A row is an
 * enrollment and an invitation goes to a person, so a student with two enrollments on a page has one button, on the
 * first. A student's own card (`WPCPM_Enrollment_Card`) says when they were invited (`words()`) and has the button among
 * its decisions (`decision()`).
 *
 * Who may be invited, and when again, is the mail's (`WPCPM_Mail`, `WPCPM_Students_Table::queue_ticked()`); what an
 * invitation is called and asks is `WPCPM_Invites`', as on every list of people.
 */
final class WPCPM_Student_Invites {

	/** The press's action on admin-post.php, and the key its nonce is made with. */
	const ACTION = 'wpcpm_student_invites';

	/** The field that names the student's account. */
	const FIELD_ONE = 'wpcpm_invite_student';

	/** The list's argument that narrows it, and its choices. */
	const ARG   = 'wpcpm_students_invite';
	const NEVER = 'never';
	const SENT  = 'sent';

	/** The flash channel the list reads its outcomes from. */
	const FLASH = 'student_invites';

	/**
	 * The accounts of each choice, read once a request: account ID => true.
	 *
	 * @var array<string, array<int, true>>
	 */
	private static $holds = array();

	/**
	 * Hook the press.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
	}

	/**
	 * Forget what was read (a suite that changes the accounts between drawings).
	 */
	public static function forget(): void {
		self::$holds = array();
	}

	/**
	 * A choice of the field, or '' for none and while the site does not keep the record.
	 *
	 * @param string $value What was asked.
	 * @return string `NEVER`, `SENT` or ''.
	 */
	public static function choice( string $value ): string {
		return WPCPM_People::on_site() && in_array( $value, array( self::NEVER, self::SENT ), true ) ? $value : '';
	}

	/**
	 * The field that narrows the list, as `WPCPM_UI::field()` takes it; none while the site does not keep the record.
	 *
	 * @param string $value The choice made.
	 * @return array[] One field, or none.
	 */
	public static function field( string $value ): array {
		if ( ! WPCPM_People::on_site() ) {
			return array();
		}

		return array(
			array(
				'key'     => 'invite',
				'id'      => 'wpcpm-students-invite',
				'name'    => self::ARG,
				'label'   => __( 'Invitation', 'wpcredits-program-manager' ),
				'type'    => 'select',
				'options' => array(
					''          => __( 'All', 'wpcredits-program-manager' ),
					self::NEVER => __( 'Never invited', 'wpcredits-program-manager' ),
					self::SENT  => __( 'Invited', 'wpcredits-program-manager' ),
				),
				'value'   => $value,
			),
		);
	}

	/**
	 * The accounts of a choice: those with the Student role that were never sent an invitation, the ones on hold among
	 * them, or those that were. An enrollment with no account, and one whose account is no student's any more, is in
	 * neither.
	 *
	 * @param string $choice `NEVER` or `SENT`.
	 * @return array<int, true> By account ID.
	 */
	public static function holds( string $choice ): array {
		if ( array() === self::$holds ) {
			$holds = array(
				self::NEVER => array(),
				self::SENT  => array(),
			);

			// The accounts' meta comes with them, in one query.
			foreach ( WPCPM_Mail::everyone( WPCPM_Roles::ROLE_STUDENT ) as $id ) {
				$holds[ WPCPM_Invites::was( (int) $id ) ? self::SENT : self::NEVER ][ (int) $id ] = true;
			}

			self::$holds = $holds;
		}

		return self::$holds[ $choice ] ?? array();
	}

	/**
	 * What the reader's last press did, and a run: how far it is on every list, since every list sends invitations; and
	 * how it ended, where they are shown.
	 *
	 * @param string $choice The choice made.
	 * @param string $here   The list's address; '' for a page that is no list.
	 */
	public static function messages( string $choice, string $here = '' ): void {
		WPCPM_Invites::said( self::FLASH );

		if ( '' !== $here && ( '' !== $choice || ! empty( WPCPM_Mail::invite_progress()['running'] ) ) ) {
			WPCPM_Invites::run( self::FLASH, __( 'Anyone it left out is still under Never invited, or can be sent another from Invited.', 'wpcredits-program-manager' ), WPCPM_Students_View::invited_last(), $here );
		}
	}

	/**
	 * A page's rows as their boxes and buttons need them: the accounts' facts, and which row is the first of its person.
	 *
	 * @param array[] $rows The page's rows, each with its `account`.
	 * @return array[] For each row, in order: the account's facts (`WPCPM_Invites::facts()`) with `first`, or an empty
	 *                 list for a row with no account.
	 */
	public static function of_rows( array $rows ): array {
		$facts = WPCPM_Invites::facts( array_column( $rows, 'account' ) );
		$seen  = array();
		$out   = array();

		foreach ( $rows as $row ) {
			$id   = (int) $row['account'];
			$fact = $facts[ $id ] ?? array();

			if ( array() !== $fact ) {
				$fact['first'] = ! isset( $seen[ $id ] );
				$seen[ $id ]   = true;
			}

			$out[] = $fact;
		}

		return $out;
	}

	/**
	 * The button that sends one student an invitation; nothing for one that is on its way, and once for a person.
	 *
	 * @param array  $fact One of `of_rows()`.
	 * @param string $here The list's address, which the press comes back to.
	 * @return string Escaped markup.
	 */
	public static function action( array $fact, string $here ): string {
		if ( $fact['waits'] || ! $fact['first'] ) {
			return '';
		}

		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-wpcpm-once>' . self::carried( $here, array( self::FIELD_ONE => (string) $fact['user']->ID ) )
			. WPCPM_UI::button(
				array(
					'label'   => WPCPM_Invites::act( $fact ),
					'kind'    => 'quiet',
					'context' => (string) $fact['user']->display_name,
					'side'    => 'front',
				)
			) . '</form>';
	}

	/**
	 * What a student's own card says of the invitation: when they were invited.
	 *
	 * @param int $id The student's account.
	 * @return string Escaped markup; '' for no account, and for one without the Student role.
	 */
	public static function words( int $id ): string {
		$fact = self::fact( $id );

		return array() === $fact ? '' : WPCPM_Invites::words( $fact );
	}

	/**
	 * The press that sends a student an invitation, as the Decide area of their card takes it; it comes back to the card.
	 *
	 * @param int    $id   The student's account.
	 * @param string $here The card's address.
	 * @return array A decision for `WPCPM_UI::decide()`; empty for no account, for one without the Student role and for
	 *               one whose invitation is on its way.
	 */
	public static function decision( int $id, string $here ): array {
		$fact = self::fact( $id );

		if ( array() === $fact || $fact['waits'] ) {
			return array();
		}

		return array(
			'key'        => 'invite',
			'label'      => WPCPM_Invites::act( $fact ),
			'kind'       => 'secondary',
			'confirm'    => $fact['invited'] > 0 && ! $fact['held']
				? __( 'Send this student a new invitation? The link in their earlier one stops working.', 'wpcredits-program-manager' )
				: __( 'Send this student an email with a link to set a password?', 'wpcredits-program-manager' ),
			'form_attrs' => array(
				'method'          => 'post',
				'action'          => admin_url( 'admin-post.php' ),
				'data-wpcpm-once' => true,
			),
			'hidden'     => static function () use ( $fact, $here ): void {
				echo self::carried( $here, array( self::FIELD_ONE => (string) $fact['user']->ID ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in carried().
			},
		);
	}

	/**
	 * A student's account and its invitation.
	 *
	 * @param int $id The account.
	 * @return array One of `WPCPM_Invites::facts()`; empty for no account, and for one without the Student role.
	 */
	private static function fact( int $id ): array {
		$fact = WPCPM_Invites::facts( array( $id ) )[ $id ] ?? array();

		return array() !== $fact && in_array( WPCPM_Roles::ROLE_STUDENT, (array) $fact['user']->roles, true ) ? $fact : array();
	}

	/**
	 * What a form of the list posts: its action, its nonce, and the list's own choices, by which it comes back.
	 *
	 * @param string $here   The list's address.
	 * @param array  $fields What it posts besides.
	 * @return string Escaped markup.
	 */
	private static function carried( string $here, array $fields = array() ): string {
		return sprintf( '<input type="hidden" name="action" value="%s" />', esc_attr( self::ACTION ) ) . WPCPM_UI::nonce( self::ACTION, '_wpnonce', false ) . WPCPM_UI::hidden_fields( $here, $fields );
	}

	/**
	 * Send one student an invitation, at once, and come back to the list or the card.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );

		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		if ( ! WPCPM_People::on_site() ) {
			wp_die( esc_html__( 'Students are invited here only once the site keeps the record of students.', 'wpcredits-program-manager' ), 403 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked above; each choice is cleaned where it is read.
		$back = WPCPM_Students_View::address_from( (array) $_POST );
		$one  = WPCPM_Request::posted_id( self::FIELD_ONE );

		self::back( $back, WPCPM_Invites::sent_one( WPCPM_Students_Sync::send_invite( $one ), $one ) );
	}

	/**
	 * Leave a press's outcome for the reader, and go back to the list.
	 *
	 * @param string   $to   The list's address, made by the view.
	 * @param string[] $said The tone, then the words.
	 */
	private static function back( string $to, array $said ): void {
		WPCPM_Flash::set(
			self::FLASH,
			array(
				'tone' => (string) $said[0],
				'text' => (string) $said[1],
			)
		);
		wp_safe_redirect( $to );
		exit;
	}
}
