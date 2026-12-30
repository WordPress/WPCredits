<?php
/**
 * The invitations in a list of people on the Administrator Dashboard.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the Accounts tab of a wp-admin screen held, in the one list of the people it was about (1.123.141): the field that
 * says who was never invited and who was, a button on each row that sends one, and, on a person's own page, when they were
 * invited and the button among its decisions. Several are sent from the bar over the list (`WPCPM_Bulk`).
 *
 * An invitation goes to a person, so somebody who is on two rows of a page has one button, on the first.
 *
 * A list extends this class with its names, its role and its words. Who may be invited, and when again, is the mail's
 * (`WPCPM_Mail`); what an invitation is called and asks is `WPCPM_Invites`', as on every list of people.
 */
abstract class WPCPM_List_Invites {

	/** The press's action on admin-post.php, and the key its nonce is made with. */
	const ACTION = '';

	/** The field that names the account. */
	const FIELD_ONE = '';

	/** The list's argument that narrows it, its field's id on the page, and its choices. */
	const ARG   = '';
	const ID    = '';
	const NEVER = 'never';
	const SENT  = 'sent';

	/** The flash channel the list reads its outcomes from. */
	const FLASH = '';

	/** The role an account of this list has. */
	const ROLE = '';

	/** The view that draws the list: a class with `address_from()` and `invited_last()`. */
	const VIEW = '';

	/**
	 * The accounts of each choice, read once a request: the list's class => choice => account ID => true.
	 *
	 * @var array<string, array<string, array<int, true>>>
	 */
	private static $holds = array();

	/**
	 * The list's words: `again` and `first` (the questions before one invitation, a second one and the first) and `off` (a
	 * press while the site does not keep the record).
	 *
	 * @return array<string, string>
	 */
	abstract protected static function asks(): array;

	/**
	 * Send one account an invitation now.
	 *
	 * @param int $id The account.
	 * @return true|WP_Error
	 */
	abstract protected static function send( int $id );

	/**
	 * Why somebody of the list is not sent an invitation, whenever their last one was: the one rule that the list's button,
	 * the button on their own page, the press for one and the press for several ask. A list with such a rule answers it.
	 *
	 * @param WP_User|null $user  The account; null for none.
	 * @param string       $state The state the person's record has.
	 * @return string The list's own word for the reason; '' for somebody who is invited.
	 */
	protected static function barred( ?WP_User $user, string $state ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter,VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- A seam: here the account's role alone decides.
		return '';
	}

	/**
	 * Why the press for one sends an account nothing, as `barred()` has it.
	 *
	 * @param int $id The account posted.
	 * @return string A sentence; '' when it is sent.
	 */
	protected static function refusal( int $id ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter,VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- A seam, as `barred()`.
		return '';
	}

	/**
	 * Hook the press.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . static::ACTION, array( static::class, 'handle' ) );
	}

	/**
	 * Forget what was read (a suite that changes the accounts between drawings).
	 */
	public static function forget(): void {
		unset( self::$holds[ static::class ] );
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
				'id'      => static::ID,
				'name'    => static::ARG,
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
	 * The accounts of a choice: those with the list's role that were never sent an invitation, the ones on hold among
	 * them, or those that were. A row with no account, and one whose account has another role, is in neither.
	 *
	 * @param string $choice `NEVER` or `SENT`.
	 * @return array<int, true> By account ID.
	 */
	public static function holds( string $choice ): array {
		if ( ! isset( self::$holds[ static::class ] ) ) {
			$holds = array(
				self::NEVER => array(),
				self::SENT  => array(),
			);

			// The accounts' meta comes with them, in one query.
			foreach ( WPCPM_Mail::everyone( static::ROLE ) as $id ) {
				$holds[ WPCPM_Invites::was( (int) $id ) ? self::SENT : self::NEVER ][ (int) $id ] = true;
			}

			self::$holds[ static::class ] = $holds;
		}

		return self::$holds[ static::class ][ $choice ] ?? array();
	}

	/**
	 * What the reader's last press did, and a run: how far it is on every list, since every list sends invitations; and
	 * how it ended, where they are shown.
	 *
	 * @param string $choice The choice made.
	 * @param string $here   The list's address; '' for a page that is no list.
	 */
	public static function messages( string $choice, string $here = '' ): void {
		WPCPM_Invites::said( static::FLASH );

		if ( '' !== $here && ( '' !== $choice || ! empty( WPCPM_Mail::invite_progress()['running'] ) ) ) {
			WPCPM_Invites::run( static::FLASH, __( 'Anyone it left out is still under Never invited, or can be sent another from Invited.', 'wpcredits-program-manager' ), call_user_func( array( static::VIEW, 'invited_last' ) ), $here );
		}
	}

	/**
	 * A page's rows as their boxes and buttons need them: the accounts' facts, and which row is the first of its person.
	 *
	 * @param array[] $rows The page's rows, each with its `account`, and with its `state` where `barred()` asks for it.
	 * @return array[] For each row, in order: the account's facts (`WPCPM_Invites::facts()`) with `first` and `barred`, or an
	 *                 empty list for a row with no account.
	 */
	public static function of_rows( array $rows ): array {
		$facts = WPCPM_Invites::facts( array_column( $rows, 'account' ) );
		$seen  = array();
		$out   = array();

		foreach ( $rows as $row ) {
			$id   = (int) $row['account'];
			$fact = $facts[ $id ] ?? array();

			if ( array() !== $fact ) {
				$fact['first']  = ! isset( $seen[ $id ] );
				$fact['barred'] = static::barred( $fact['user'], (string) ( $row['state'] ?? '' ) );
				$seen[ $id ]    = true;
			}

			$out[] = $fact;
		}

		return $out;
	}

	/**
	 * The button that sends one person an invitation; nothing for one that is on its way or that `barred()` rules out, and
	 * once for a person.
	 *
	 * @param array  $fact One of `of_rows()`.
	 * @param string $here The list's address, which the press comes back to.
	 * @return string Escaped markup.
	 */
	public static function action( array $fact, string $here ): string {
		if ( $fact['waits'] || ! $fact['first'] || '' !== $fact['barred'] ) {
			return '';
		}

		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-wpcpm-once>' . self::carried( $here, array( static::FIELD_ONE => (string) $fact['user']->ID ) )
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
	 * What a person's own page says of the invitation: when they were invited.
	 *
	 * @param int $id The account.
	 * @return string Escaped markup; '' for no account, and for one without the list's role.
	 */
	public static function words( int $id ): string {
		$fact = self::fact( $id );

		return array() === $fact ? '' : WPCPM_Invites::words( $fact );
	}

	/**
	 * The press that sends a person an invitation, as the Decide area of their page takes it; it comes back to the page.
	 *
	 * @param int    $id    The account.
	 * @param string $here  The page's address.
	 * @param string $state The state the person's record has, where `barred()` asks for it.
	 * @return array A decision for `WPCPM_UI::decide()`; empty for no account, for one without the list's role, for one that
	 *               `barred()` rules out and for one whose invitation is on its way.
	 */
	public static function decision( int $id, string $here, string $state = '' ): array {
		$fact = self::fact( $id );

		if ( array() === $fact || $fact['waits'] || '' !== static::barred( $fact['user'], $state ) ) {
			return array();
		}

		return array(
			'key'        => 'invite',
			'label'      => WPCPM_Invites::act( $fact ),
			'kind'       => 'secondary',
			'confirm'    => static::asks()[ $fact['invited'] > 0 && ! $fact['held'] ? 'again' : 'first' ],
			'form_attrs' => array(
				'method'          => 'post',
				'action'          => admin_url( 'admin-post.php' ),
				'data-wpcpm-once' => true,
			),
			'hidden'     => static function () use ( $fact, $here ): void {
				echo self::carried( $here, array( static::FIELD_ONE => (string) $fact['user']->ID ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in carried().
			},
		);
	}

	/**
	 * An account and its invitation.
	 *
	 * @param int $id The account.
	 * @return array One of `WPCPM_Invites::facts()`; empty for no account, and for one without the list's role.
	 */
	private static function fact( int $id ): array {
		$fact = WPCPM_Invites::facts( array( $id ) )[ $id ] ?? array();

		return array() !== $fact && in_array( static::ROLE, (array) $fact['user']->roles, true ) ? $fact : array();
	}

	/**
	 * What a form of the list posts: its action, its nonce, and the list's own choices, by which it comes back.
	 *
	 * @param string $here   The list's address.
	 * @param array  $fields What it posts besides.
	 * @return string Escaped markup.
	 */
	private static function carried( string $here, array $fields = array() ): string {
		return sprintf( '<input type="hidden" name="action" value="%s" />', esc_attr( static::ACTION ) ) . WPCPM_UI::nonce( static::ACTION, '_wpnonce', false ) . WPCPM_UI::hidden_fields( $here, $fields );
	}

	/**
	 * Send one person an invitation, at once, and come back to the list or their page.
	 */
	public static function handle(): void {
		check_admin_referer( static::ACTION );

		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		if ( ! WPCPM_People::on_site() ) {
			wp_die( esc_html( static::asks()['off'] ), 403 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked above; each choice is cleaned where it is read.
		$back = call_user_func( array( static::VIEW, 'address_from' ), (array) $_POST );
		$one  = WPCPM_Request::posted_id( static::FIELD_ONE );
		$why  = static::refusal( $one );

		self::back( $back, '' !== $why ? array( 'error', $why ) : WPCPM_Invites::sent_one( static::send( $one ), $one ) );
	}

	/**
	 * Leave a press's outcome for the reader, and go back to the list.
	 *
	 * @param string   $to   The list's address, made by the view.
	 * @param string[] $said The tone, then the words.
	 */
	private static function back( string $to, array $said ): void {
		WPCPM_Flash::set(
			static::FLASH,
			array(
				'tone' => (string) $said[0],
				'text' => (string) $said[1],
			)
		);
		wp_safe_redirect( $to );
		exit;
	}
}
