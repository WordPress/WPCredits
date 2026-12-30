<?php
/**
 * The invitations in the Mentors view of the Administrator Dashboard.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the wp-admin Mentors screen's Accounts tab held, in the one list of mentors (1.123.141): `WPCPM_List_Invites`
 * with the mentors' names, role and words.
 *
 * `WPCPM_Mentors_View` draws the day and the button only while its field Invitation holds a choice. A mentor's own card
 * (`WPCPM_Mentor_Card`) says when they were invited (`told()`) and has the button among its decisions (`decision()`).
 * Several are sent from the bar over the list, with every other action (`WPCPM_Mentors_Bulk`).
 *
 * Who is invited is one rule, `barred()`: an active mentor whose account has the Mentor role and is no Administrator's.
 */
final class WPCPM_Mentor_Invites extends WPCPM_List_Invites {

	/** The press's action on admin-post.php, and the key its nonce is made with. */
	const ACTION = 'wpcpm_mentor_invites';

	/** The field that names the mentor's account. */
	const FIELD_ONE = 'wpcpm_invite_mentor';

	/** The list's argument that narrows it, and its field's id. */
	const ARG = 'wpcpm_mentors_invite';
	const ID  = 'wpcpm-mentors-invite';

	/** The flash channel the list reads its outcomes from. */
	const FLASH = 'mentor_invites';

	/** Whose accounts they are, and the view that draws the list. */
	const ROLE = WPCPM_Roles::ROLE_MENTOR;
	const VIEW = 'WPCPM_Mentors_View';

	/** Why a mentor is not invited (`barred()`): no account, an Administrator's, an inactive mentor's, another role's. */
	const NOBODY = 'nobody';
	const ADMIN  = 'admin';
	const IDLE   = 'inactive';
	const OTHER  = 'role';

	/**
	 * The questions before one invitation, and the refusal of a press while the site does not keep the record.
	 *
	 * @return array<string, string>
	 */
	protected static function asks(): array {
		return array(
			'again' => __( 'Send this mentor a new invitation? The link in their earlier one stops working.', 'wpcredits-program-manager' ),
			'first' => __( 'Send this mentor an email with a link to set a password?', 'wpcredits-program-manager' ),
			'off'   => __( 'Mentors are invited here only once the site keeps the record of mentors.', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * Why a mentor is not sent an invitation, whenever their last one was. An active mentor whose account has the Mentor role
	 * is; an Administrator signs in already and is never invited, as when an application makes them a mentor
	 * (`WPCPM_Mentor_Activation`), whatever other role the account has.
	 *
	 * @param WP_User|null $user  The account; null for none.
	 * @param string       $state The state the mentor's record has.
	 * @return string `NOBODY`, `ADMIN`, `IDLE` or `OTHER`; '' for a mentor who is invited.
	 */
	public static function barred( ?WP_User $user, string $state ): string {
		if ( null === $user ) {
			return self::NOBODY;
		}

		if ( in_array( WPCPM_Roles::ROLE_ADMIN, (array) $user->roles, true ) ) {
			return self::ADMIN;
		}

		if ( WPCPM_Mentor_Records::ACTIVE !== $state ) {
			return self::IDLE;
		}

		return in_array( self::ROLE, (array) $user->roles, true ) ? '' : self::OTHER;
	}

	/**
	 * A reason of `barred()`, in the words of one mentor's page and row.
	 *
	 * @param string $why The reason.
	 * @return string '' for none.
	 */
	private static function why( string $why ): string {
		$words = array(
			self::NOBODY => __( 'No account, so there is nobody to invite', 'wpcredits-program-manager' ),
			self::ADMIN  => __( 'An Administrator, who needs no invitation', 'wpcredits-program-manager' ),
			self::IDLE   => __( 'Inactive, so press Make active before you invite them', 'wpcredits-program-manager' ),
			self::OTHER  => __( 'The account does not have the Mentor role, so it is not invited', 'wpcredits-program-manager' ),
		);

		return $words[ $why ] ?? '';
	}

	/**
	 * What a mentor's own page says of the invitation.
	 *
	 * @param int    $id    The account the record names; 0 for none.
	 * @param string $state The state the record has.
	 * @return string Escaped markup.
	 */
	public static function told( int $id, string $state ): string {
		$row = array(
			'account' => $id,
			'state'   => $state,
		);

		return self::cell( self::of_rows( array( $row ) )[0] );
	}

	/**
	 * The same for a row of the list: the day the invitation went, or that it never did; and for somebody who is not
	 * invited, why, under the day when there is one.
	 *
	 * @param array $fact One of `of_rows()`.
	 * @return string Escaped markup.
	 */
	public static function cell( array $fact ): string {
		$why = array() === $fact ? self::NOBODY : $fact['barred'];

		// One on its way is on its way, whatever changed since.
		if ( '' === $why || ( array() !== $fact && $fact['waits'] ) ) {
			return WPCPM_Invites::words( $fact );
		}

		$day = array() !== $fact ? (string) WPCPM_Dates::day( $fact['invited'] ) : '';

		return '' !== $day ? WPCPM_UI::whole( $day ) . WPCPM_UI::cell_sub( self::why( $why ) ) : esc_html( self::why( $why ) );
	}

	/**
	 * Why the press for one sends an account nothing: the rule asked of the record that names the account now, which another
	 * Administrator may have changed since the button was drawn.
	 *
	 * @param int $id The account posted.
	 * @return string A sentence; '' when it is sent.
	 */
	protected static function refusal( int $id ): string {
		$user  = $id > 0 ? get_userdata( $id ) : false;
		$state = '';

		foreach ( WPCPM_People::mentors( WPCPM_Mentor_Records::ACTIVE, WPCPM_People::SOURCE_RECORD ) as $record ) {
			$state = (int) $record['user_id'] === $id ? WPCPM_Mentor_Records::ACTIVE : $state;
		}

		$why = self::why( self::barred( $user ? $user : null, $state ) );

		/* translators: %s: why, as "An Administrator, who needs no invitation". */
		return '' !== $why ? sprintf( __( 'Nothing was sent. %s.', 'wpcredits-program-manager' ), $why ) : '';
	}

	/**
	 * Send one mentor an invitation now.
	 *
	 * @param int $id The account.
	 * @return true|WP_Error
	 */
	protected static function send( int $id ) {
		return WPCPM_Mentors_Sync::send_invite( $id );
	}
}
