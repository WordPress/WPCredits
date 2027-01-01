<?php
/**
 * One person added to a sponsor by name and address, whether or not they have an account.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What **Add this person** does on a company's Accounts page (the Administrator Dashboard's Sponsors view).
 *
 * The address decides. An account that uses it joins the company and keeps its name, under the rules `attach()` refuses by.
 * Where none does, the site makes one, as Create account makes the first. Either way the person is sent the invitation the
 * first person gets, unless they had one: at once and not through the queue, so the answer can say that it could not be sent.
 *
 * One press works on one address at a time, under a lock, and what it came to is kept for a minute: a press sent twice makes
 * one account, sends one email and gives the same answer twice.
 */
final class WPCPM_Sponsor_Person {

	/** The lock on an address while a press works on it; one option row an address, swept by uninstall. */
	const LOCK = 'wpcpm_sponsor_person_lock_';

	/** What a press came to, kept a minute for the same press sent again; swept by uninstall. */
	const ANSWER = 'wpcpm_sponsor_person_';

	/** How long the lock holds at most, in seconds: a mail host may take its time. */
	const LOCK_TTL = 120;

	/** How long a press waits for another one on the same address, in tries a fifth of a second apart. */
	const TRIES = 15;

	/** The longest address an account can hold, as WordPress stores it. */
	const MAX_EMAIL = 100;

	/** The outcomes after which nothing typed is kept: the person acts for the company. */
	const DONE = array( 'person-added', 'person-added-look', 'person-already' );

	/**
	 * Add one person to a company. The right, the nonce and the policy are the handler's (`WPCPM_Sponsors::handle_members()`).
	 *
	 * @param string $record The sponsor's key.
	 * @param string $name   The name as typed; read only where an account is made.
	 * @param string $email  The address as typed.
	 * @param int    $actor  The Administrator.
	 * @return array{status: string, detail: array, problems: string[]} The outcome, what its sentence needs, and what is wrong
	 *               at the box `name` or `email`.
	 */
	public static function add( string $record, string $name, string $email, int $actor ): array {
		$email   = trim( $email );
		$problem = self::address_problem( $email );

		if ( '' !== $problem ) {
			return self::marked( 'email', $problem );
		}

		$lock  = self::LOCK . md5( strtolower( $email ) );
		$token = WPCPM_Lock::take( $lock, self::LOCK_TTL );

		for ( $try = 0; '' === $token && $try < self::TRIES; $try++ ) {
			usleep( 200000 );
			$token = WPCPM_Lock::take( $lock, self::LOCK_TTL );
		}

		if ( '' === $token ) {
			return self::outcome( 'person-busy' );
		}

		try {
			return self::join( $record, $name, $email, $actor );
		} finally {
			WPCPM_Lock::release( $lock, $token );
		}
	}

	/**
	 * The press itself, with the address locked. The account is looked up here and not before the lock, or the second of two
	 * presses would go by what it read before the first one made it.
	 *
	 * @param string $record The sponsor's key.
	 * @param string $name   The name as typed.
	 * @param string $email  The address.
	 * @param int    $actor  The Administrator.
	 * @return array As `add()` answers.
	 */
	private static function join( string $record, string $name, string $email, int $actor ): array {
		$row = WPCPM_Sponsors_Index::row( $record );

		if ( ! is_array( $row ) || WPCPM_Sponsors_Index::STATUS_APPROVED !== $row['status'] ) {
			return self::outcome( 'provision-inactive' );
		}

		$same = self::ANSWER . md5( $actor . '|' . $record . '|' . strtolower( $email ) );
		$user = get_user_by( 'email', $email );
		$made = ! ( $user instanceof WP_User && $user->exists() );

		if ( ! $made && WPCPM_Sponsor_Members::is_member( $user, $record ) ) {
			$before = get_transient( $same );

			return is_array( $before ) ? $before : self::outcome( 'person-already', array( 'who' => (string) $user->display_name ) );
		}

		if ( $made ) {
			$problem = self::name_problem( $name );

			if ( '' !== $problem ) {
				return self::marked( 'name', $problem );
			}

			$id = WPCPM_Sponsors::make_account( $email, sanitize_text_field( $name ) );

			if ( is_wp_error( $id ) ) {
				return self::outcome( 'provision-failed', array( 'reason' => $id->get_error_message() ) );
			}
		} else {
			$id = (int) $user->ID;
		}

		$first  = array() === WPCPM_Sponsor_Members::members_of( $record );
		$joined = WPCPM_Sponsor_Members::attach( $id, $record, $made ? WPCPM_Sponsor_Members::HOW_PROVISIONED : WPCPM_Sponsor_Members::HOW_MANAGER, $actor );

		if ( is_wp_error( $joined ) ) {
			return self::outcome( 'attach-refused', array( 'reason' => $joined->get_error_message() ) );
		}

		$person = get_userdata( $id );
		$detail = array(
			'who'      => $person instanceof WP_User ? (string) $person->display_name : $email,
			'made'     => $made,
			'mail'     => self::invite( $id ),
			'unmarked' => ! WPCPM_Sponsors::mark_dashboard_account( $record, true ),
		);

		if ( $made ) {
			self::note_account( $record, $id, $actor );
		}

		// The first account brings the company's first offer, as it does through Create account.
		if ( $first ) {
			WPCPM_Sponsor_Offers::seed( $record );
		}

		$look   = $detail['unmarked'] || in_array( $detail['mail'], array( 'unsent', 'held' ), true );
		$answer = self::outcome( $look ? 'person-added-look' : 'person-added', $detail );
		set_transient( $same, $answer, MINUTE_IN_SECONDS );

		return $answer;
	}

	/**
	 * Send a person who just joined the invitation, unless they had one, one waits in the queue, or theirs is on hold.
	 *
	 * @param int $id The account.
	 * @return string `sent`, `before`, `waits`, `held` or `unsent`.
	 */
	private static function invite( int $id ): string {
		$facts = WPCPM_Invites::facts( array( $id ) );

		if ( ! empty( $facts[ $id ]['waits'] ) ) {
			return 'waits';
		}

		if ( ! empty( $facts[ $id ]['held'] ) ) {
			return 'held';
		}

		if ( WPCPM_Invites::was( $id ) ) {
			return 'before';
		}

		$went = WPCPM_Mail::invite_outcome( WPCPM_Sponsor_Members::send_invite( $id ) );

		// Too soon after another one, with none stamped: another request is sending this account its invitation now.
		return 'invited' === $went ? 'sent' : ( 'invite-too-soon' === $went ? 'before' : 'unsent' );
	}

	/**
	 * The history row of an account made here. That the person joined has a row of its own, which `attach()` writes.
	 *
	 * @param string $record The sponsor's key.
	 * @param int    $id     The account.
	 * @param int    $actor  The Administrator.
	 */
	private static function note_account( string $record, int $id, int $actor ): void {
		WPCPM_Institution_Audit::record_sponsor(
			array(
				'kind'     => WPCPM_Sponsors::LOG_PROVISIONED,
				'sponsor'  => $record,
				'subject'  => (string) $id,
				'actor'    => $actor,
				'ground'   => WPCPM_Institution_Audit::GROUND_MANAGER,
				'evidence' => WPCPM_Institution_Audit::EVIDENCE_INDEX,
				'message'  => __( 'A sponsor account was created from an address an Administrator typed.', 'wpcredits-program-manager' ),
				'data'     => array(
					'user'    => $id,
					'created' => true,
				),
			)
		);
	}

	/**
	 * What is wrong with a typed address, or ''. An address the cleaner would have to change is another address, perhaps
	 * somebody's, so nothing is made of it (`WPCPM_Sponsors::contact_address()` reads the record's the same way, but for
	 * the "&").
	 *
	 * @param string $email The address, trimmed.
	 * @return string
	 */
	private static function address_problem( string $email ): string {
		if ( '' === $email ) {
			return __( 'Type the person\'s email address.', 'wpcredits-program-manager' );
		}

		if ( strlen( $email ) > self::MAX_EMAIL ) {
			/* translators: %s: the most characters an address can have. */
			return sprintf( __( 'This address is longer than %s characters. An account cannot hold it.', 'wpcredits-program-manager' ), number_format_i18n( self::MAX_EMAIL ) );
		}

		if ( ! is_email( $email ) || sanitize_email( $email ) !== $email ) {
			return __( 'This does not read as an email address. Check it for a space or a missing part.', 'wpcredits-program-manager' );
		}

		// WordPress stores it as "&amp;", so the account would have another address and its mail would go there.
		if ( false !== strpos( $email, '&' ) ) {
			return __( 'An account cannot hold an address with "&". Type another address.', 'wpcredits-program-manager' );
		}

		return '';
	}

	/**
	 * What is wrong with the name for a new account, or ''.
	 *
	 * @param string $name The name as typed.
	 * @return string
	 */
	private static function name_problem( string $name ): string {
		if ( '' === trim( $name ) ) {
			return __( 'This address has no account yet. Type the name for the new one.', 'wpcredits-program-manager' );
		}

		if ( WPCPM_Typed_Text::cleaner_loses( $name, 'line' ) ) {
			return __( 'WordPress would remove part of this name. Put a space after each "<" and after each "%", or leave them out.', 'wpcredits-program-manager' );
		}

		if ( WPCPM_Typed_Text::typed_length( $name ) > WPCPM_Sponsors::MAX_LINE ) {
			/* translators: %s: the most characters a name can have. */
			return sprintf( __( 'This name is longer than %s characters. Shorten it.', 'wpcredits-program-manager' ), number_format_i18n( WPCPM_Sponsors::MAX_LINE ) );
		}

		return '';
	}

	/**
	 * An outcome.
	 *
	 * @param string $status A key of `WPCPM_Sponsors::messages()`.
	 * @param array  $detail What its sentence needs.
	 * @return array As `add()` answers.
	 */
	private static function outcome( string $status, array $detail = array() ): array {
		return array(
			'status'   => $status,
			'detail'   => $detail,
			'problems' => array(),
		);
	}

	/**
	 * The outcome of a press refused for one box.
	 *
	 * @param string $box     `name` or `email`.
	 * @param string $problem What is wrong there.
	 * @return array As `add()` answers.
	 */
	private static function marked( string $box, string $problem ): array {
		return array( 'problems' => array( $box => $problem ) ) + self::outcome( 'person-marked' );
	}

	/**
	 * The outcomes of this press: how each is toned, and its sentence when what came with it is gone.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function messages(): array {
		return array(
			'person-added'      => array( 'success', __( 'The person now acts for this company.', 'wpcredits-program-manager' ) ),
			'person-added-look' => array( 'warning', __( 'The person now acts for this company.', 'wpcredits-program-manager' ) ),
			'person-already'    => array( 'info', __( 'That person acts for this company already, so nothing was changed.', 'wpcredits-program-manager' ) ),
			'person-marked'     => array( 'error', __( 'Nobody was added. The box marked below needs a change.', 'wpcredits-program-manager' ) ),
			'person-busy'       => array( 'info', __( 'This press changed nothing, because the same address was being added at that moment. Look for the person in the list. If they are not in it, press again.', 'wpcredits-program-manager' ) ),
		);
	}

	/**
	 * The sentence of an outcome that names the person: whether an account was made or joined, and what became of the
	 * invitation. '' for the one in `messages()`.
	 *
	 * @param string $status The outcome.
	 * @param array  $detail What came with it.
	 * @return string As text.
	 */
	public static function sentence( string $status, array $detail ): string {
		$who = isset( $detail['who'] ) && is_scalar( $detail['who'] ) ? trim( (string) $detail['who'] ) : '';

		if ( '' === $who || ! in_array( $status, self::DONE, true ) ) {
			return '';
		}

		if ( 'person-already' === $status ) {
			/* translators: %s: a person's name. */
			return sprintf( __( '%s acts for this company already, so nothing was changed.', 'wpcredits-program-manager' ), $who );
		}

		$mail = isset( $detail['mail'] ) ? (string) $detail['mail'] : '';

		if ( ! empty( $detail['made'] ) ) {
			$said = array(
				sprintf(
					'sent' === $mail
						/* translators: %s: a person's name. */
						? __( 'An account was made for %s, and the invitation was emailed.', 'wpcredits-program-manager' )
						/* translators: %s: a person's name. */
						: __( 'An account was made for %s, but the invitation could not be sent. Press Send invite beside the name to try again.', 'wpcredits-program-manager' ),
					$who
				),
			);
		} else {
			$went = array(
				'sent'   => __( 'The invitation was emailed.', 'wpcredits-program-manager' ),
				'before' => __( 'An invitation was sent before, so no email went out now.', 'wpcredits-program-manager' ),
				'waits'  => __( 'The invitation is waiting to be sent.', 'wpcredits-program-manager' ),
				'held'   => __( 'The invitation is on hold: check that the account is this person\'s, then press Send invite beside the name.', 'wpcredits-program-manager' ),
				'unsent' => __( 'The invitation could not be sent. Press Send invite beside the name to try again.', 'wpcredits-program-manager' ),
			);
			$said = array(
				/* translators: %s: a person's name. */
				sprintf( __( '%s had an account already, and it now acts for this company.', 'wpcredits-program-manager' ), $who ),
				isset( $went[ $mail ] ) ? $went[ $mail ] : '',
			);
		}

		if ( ! empty( $detail['unmarked'] ) ) {
			$said[] = __( 'The sponsor\'s record could not be found, so it is not marked as having an account. If the sponsor is still listed, saving its record marks it.', 'wpcredits-program-manager' );
		}

		return implode( ' ', array_filter( $said ) );
	}
}
