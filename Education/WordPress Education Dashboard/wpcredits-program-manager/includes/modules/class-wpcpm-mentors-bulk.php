<?php
/**
 * One action for several mentors of the Administrator Dashboard's Mentors view.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The mentors' `WPCPM_Bulk` (1.123.141): the two invitations, and Make active and Make inactive.
 *
 * Each mentor is done by the code of their own page (`WPCPM_Mentor_Card::change_state()`), so the history says the same
 * and nobody is emailed. Invitations go to the mail's queue, which sends them later, as before. The screens are
 * `WPCPM_Mentors_Bulk_View`.
 */
final class WPCPM_Mentors_Bulk extends WPCPM_Bulk {

	/** The two states, and the groups of the bar: `WPCPM_Mentors_Bulk_View` says their names. */
	const ACTIVE   = 'active';
	const INACTIVE = 'inactive';
	const EMAIL    = 'email';
	const STATE    = 'state';

	/** The name an Administrator's draft is kept under, and the lock a press takes it under. */
	const KEPT = 'mentors-bulk';
	const LOCK = 'wpcpm_mentors_bulk_lock_';

	/**
	 * Every action, in the order the bar draws them.
	 *
	 * @return array<string, array{label: string, kind: string, group: string}>
	 */
	public static function actions(): array {
		return array(
			self::INVITE   => array(
				'label' => WPCPM_Invites::button( false ),
				'kind'  => 'secondary',
				'group' => self::EMAIL,
			),
			self::RESEND   => array(
				'label' => WPCPM_Invites::button( true ),
				'kind'  => 'secondary',
				'group' => self::EMAIL,
			),
			self::ACTIVE   => array(
				'label' => __( 'Make active', 'wpcredits-program-manager' ),
				'kind'  => 'secondary',
				'group' => self::STATE,
			),
			self::INACTIVE => array(
				'label' => __( 'Make inactive', 'wpcredits-program-manager' ),
				'kind'  => 'danger',
				'group' => self::STATE,
			),
		);
	}

	/**
	 * Whether a mentor in a state can be selected.
	 *
	 * @param string $state The record's state.
	 * @return bool
	 */
	public static function takes( string $state ): bool {
		return in_array( $state, array( WPCPM_Mentor_Records::ACTIVE, WPCPM_Mentor_Records::INACTIVE ), true );
	}

	/**
	 * What a mentor of the list can be selected for. The page to check reads each record again.
	 *
	 * @param string $state The record's state.
	 * @param array  $fact  The account's invitation (`WPCPM_Invites::facts()`); empty for a mentor with no account.
	 * @return string[] Actions; none for a state the list does not change.
	 */
	public static function can( string $state, array $fact ): array {
		if ( ! self::takes( $state ) ) {
			return array();
		}

		$can = array( WPCPM_Mentor_Records::ACTIVE === $state ? self::INACTIVE : self::ACTIVE );

		foreach ( array( self::INVITE, self::RESEND ) as $action ) {
			if ( '' === self::uninvitable( $action, $state, $fact ) ) {
				$can[] = $action;
			}
		}

		return $can;
	}

	/**
	 * The records of some keys as they are now, by key.
	 *
	 * @param string[] $keys The keys.
	 * @return array[]
	 */
	protected static function records( array $keys ): array {
		$all = array_column( WPCPM_People::mentors( '', WPCPM_People::SOURCE_RECORD ), null, 'key' );
		$out = array();

		foreach ( $keys as $key ) {
			if ( isset( $all[ $key ] ) && self::takes( (string) $all[ $key ]['state'] ) ) {
				$out[ $key ] = $all[ $key ];
			}
		}

		return $out;
	}

	/**
	 * Why an action does not fit a mentor; '' when it does.
	 *
	 * @param string $action The action.
	 * @param array  $record The record.
	 * @param array  $fact   The account's invitation when the action is one; else empty.
	 * @return string A sentence with `NAMES` where the names go.
	 */
	protected static function unfit( string $action, array $record, array $fact ): string {
		if ( self::invites( $action ) ) {
			return self::uninvitable( $action, (string) $record['state'], $fact );
		}

		if ( $action !== $record['state'] ) {
			return '';
		}

		return self::ACTIVE === $action
			/* translators: %s: mentors' names, with commas. */
			? __( 'Active already: %s.', 'wpcredits-program-manager' )
			/* translators: %s: mentors' names, with commas. */
			: __( 'Inactive already: %s.', 'wpcredits-program-manager' );
	}

	/**
	 * Why a mentor cannot be sent an invitation; '' when they can. Who is invited at all is `WPCPM_Mentor_Invites`' rule.
	 *
	 * @param string $action `INVITE` or `RESEND`.
	 * @param string $state  The record's state.
	 * @param array  $fact   The account's invitation; empty for a mentor with no account.
	 * @return string A sentence with `NAMES` where the names go.
	 */
	private static function uninvitable( string $action, string $state, array $fact ): string {
		switch ( WPCPM_Mentor_Invites::barred( $fact['user'] ?? null, $state ) ) {
			case WPCPM_Mentor_Invites::NOBODY:
				/* translators: %s: mentors' names, with commas. */
				return __( 'They have no account, so there is nobody to invite: %s.', 'wpcredits-program-manager' );
			case WPCPM_Mentor_Invites::ADMIN:
				/* translators: %s: mentors' names, with commas. */
				return __( 'Administrators, who need no invitation: %s.', 'wpcredits-program-manager' );
			case WPCPM_Mentor_Invites::IDLE:
				/* translators: %s: mentors' names, with commas. */
				return __( 'Inactive, so they are not invited. Make them active first: %s.', 'wpcredits-program-manager' );
			case WPCPM_Mentor_Invites::OTHER:
				/* translators: %s: mentors' names, with commas. */
				return __( 'Their account does not have the Mentor role, so it is not invited: %s.', 'wpcredits-program-manager' );
		}

		return self::not_now( $action, $fact );
	}

	/**
	 * A mentor as a sentence names them.
	 *
	 * @param array $record The record.
	 * @return string
	 */
	public static function name_of( array $record ): string {
		$name = trim( (string) $record['name'] );

		return '' !== $name ? $name : (string) $record['key'];
	}

	/**
	 * Make one mentor active or inactive, as their own page does.
	 *
	 * @param string                $action The action, which is the state to go to.
	 * @param array                 $record The record.
	 * @param array<string, string> $typed  `note`, for Make inactive.
	 * @param int                   $actor  The Administrator.
	 * @return array As `WPCPM_Bulk::one()` says.
	 */
	protected static function one( string $action, array $record, array $typed, int $actor ): array {
		$note = self::INACTIVE === $action ? WPCPM_Mentor_Card::lines( (string) ( $typed['note'] ?? '' ) ) : '';

		if ( WPCPM_Mentor_Card::too_long( $note ) ) {
			return array( 'problems' => array( 'note' => WPCPM_Mentor_Card::too_long_line() ) );
		}

		$came = WPCPM_Mentor_Card::change_state( (string) $record['key'], $action, $note, $actor );

		if ( ! $came['made'] ) {
			return array( 'refused' => $came['said'] );
		}

		return array(
			'done'   => array( 'name' => self::name_of( $record ) ),
			'warned' => $came['said'],
		);
	}

	/**
	 * The words for a press nothing came of.
	 *
	 * @return array<string, string>
	 */
	protected static function refusals(): array {
		return array(
			'action' => __( 'Press one of the buttons of the bar.', 'wpcredits-program-manager' ),
			/* translators: 1: how many mentors were selected, 2: the most one press can take. */
			'many'   => __( 'You selected %1$s mentors, and %2$s is the most at once. Narrow the list first, for example by country.', 'wpcredits-program-manager' ),
			'none'   => __( 'Select at least one mentor first.', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * The mail's queue for the mentors' invitations.
	 *
	 * @param int[] $ids   The accounts.
	 * @param bool  $again Whether they are second ones.
	 * @return array The outcome and its detail.
	 */
	protected static function queue( array $ids, bool $again ): array {
		wpcpm_load_accounts_tables();

		return WPCPM_Mentors_Table::queue_ticked( $ids, $again );
	}

	/**
	 * Change several records, and rebuild the shared views once.
	 *
	 * @param callable $work The work.
	 * @return array What it answered.
	 */
	protected static function together( callable $work ): array {
		return WPCPM_People_Views::batch( $work );
	}
}
