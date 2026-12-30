<?php
/**
 * Administrator Dashboard - one action for several companies of the Sponsors list.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Create account, Send invites and Resend invites for several companies at once (1.123.143): `WPCPM_Bulk` for the
 * Administrator Dashboard's Sponsors list, whose screens are `WPCPM_Sponsors_Bulk_View`.
 *
 * It also knows, for every company, who acts for it and why it cannot be given an account (`companies()`), so that the
 * list's rows and the page to check say the same.
 *
 * **An invitation is for an account, not for a company.** One company can have several accounts, so a draft of invitations
 * holds a row for each, `<company key>-<account ID>`; a company with none keeps its own key, and the page says why it is
 * left out.
 *
 * **One contact email makes one account, and an account acts for one company.** Of two companies with the same contact
 * email the first of a selection gets the account, and the other is named with what to do about it.
 */
final class WPCPM_Sponsors_Bulk extends WPCPM_Bulk {

	/** The name a draft is kept under, one for each Administrator. */
	const KEPT = 'sponsors-bulk';

	/** The lock a press takes its draft under, before the account's ID; uninstall.php sweeps it. */
	const LOCK = 'wpcpm_sponsors_bulk_lock_';

	/** Give a company an account from its contact email. */
	const CREATE = 'create';

	/** What a row can be selected for when no button fits it: nothing lights, and the page to check says why. */
	const NOTHING = 'nothing';

	/** The bar's groups. */
	const ACCOUNT = 'account';
	const EMAIL   = 'email';

	/** Why a company gets no account; each has its sentence in `reason()` and its words for a row in `WPCPM_Sponsors_View`. */
	const BARRED_ACCOUNT     = 'account';
	const BARRED_STATUS      = 'status';
	const BARRED_ADDRESS     = 'address';
	const BARRED_ADMIN       = 'admin';
	const BARRED_STUDENT     = 'student';
	const BARRED_INSTITUTION = 'institution';
	const BARRED_ELSEWHERE   = 'elsewhere';

	/**
	 * Every company as this request read it; null before it does.
	 *
	 * @var array[]|null
	 */
	private static $companies = null;

	/**
	 * Every action, in the order the bar draws them.
	 *
	 * @return array<string, array{label: string, kind: string, group: string}>
	 */
	public static function actions(): array {
		return array(
			self::CREATE => array(
				'label' => __( 'Create account', 'wpcredits-program-manager' ),
				'kind'  => 'secondary',
				'group' => self::ACCOUNT,
			),
			self::INVITE => array(
				'label' => __( 'Send invites', 'wpcredits-program-manager' ),
				'kind'  => 'secondary',
				'group' => self::EMAIL,
			),
			self::RESEND => array(
				'label' => __( 'Resend invites', 'wpcredits-program-manager' ),
				'kind'  => 'secondary',
				'group' => self::EMAIL,
			),
		);
	}

	/*
	 * The companies
	 * --------------------------------------------------------------------
	 */

	/**
	 * Every company, with the accounts that act for it and why it cannot be given one. Read once a request.
	 *
	 * @return array[] By key. Each: `key`, `state` (its status), `name`, `person` (its contact person), `email` (the contact
	 *                 email an account would be made from, '' when it cannot be used), `accounts` (`WP_User`s), `free` (the ID
	 *                 of the account that has that address and can act for the company, 0 for none), `barred` (one of the
	 *                 `BARRED_` names, '' when it can be given an account), `other` (the company the address's account acts
	 *                 for, by name), `row` (its row of the index), and `user_id` 0, which only an account's row fills.
	 */
	public static function companies(): array {
		if ( null !== self::$companies ) {
			return self::$companies;
		}

		$rows     = WPCPM_Sponsors_Index::rows();
		$accounts = WPCPM_Sponsors::accounts_by_sponsor();
		$out      = array();

		foreach ( $rows as $key => $row ) {
			$key     = (string) $key;
			$company = array(
				'key'      => $key,
				'state'    => trim( (string) $row['status'] ),
				'name'     => '' !== trim( (string) $row['name'] ) ? trim( (string) $row['name'] ) : $key,
				'person'   => trim( (string) $row['contact_person'] ),
				'email'    => WPCPM_Sponsors::contact_address( $row ),
				'accounts' => array_values( $accounts[ $key ] ?? array() ),
				'user_id'  => 0,
				'free'     => 0,
				'barred'   => '',
				'other'    => '',
				'row'      => $row,
			);

			$out[ $key ] = array_merge( $company, self::barred( $company, $rows ) );
		}

		self::$companies = $out;

		return $out;
	}

	/**
	 * Read the companies anew.
	 */
	public static function forget(): void {
		self::$companies = null;
	}

	/**
	 * Why a company cannot be given an account from its contact email, by the rules `WPCPM_Sponsors::provision_account()`
	 * and `WPCPM_Sponsor_Members::attach()` go by.
	 *
	 * @param array   $company One of `companies()`, before this.
	 * @param array[] $rows    The index, for another company's name.
	 * @return array{free: int, barred: string, other: string}
	 */
	private static function barred( array $company, array $rows ): array {
		$out = array(
			'free'   => 0,
			'barred' => '',
			'other'  => '',
		);

		if ( array() !== $company['accounts'] ) {
			return array( 'barred' => self::BARRED_ACCOUNT ) + $out;
		}

		if ( WPCPM_Sponsors_Index::STATUS_APPROVED !== $company['state'] ) {
			return array( 'barred' => self::BARRED_STATUS ) + $out;
		}

		if ( ! is_email( $company['email'] ) ) {
			return array( 'barred' => self::BARRED_ADDRESS ) + $out;
		}

		$user = get_user_by( 'email', $company['email'] );

		if ( ! $user instanceof WP_User ) {
			return $out;
		}

		$refused = WPCPM_Sponsor_Members::refusal( $user, $company['key'] );

		if ( null === $refused ) {
			return array( 'free' => (int) $user->ID ) + $out;
		}

		$codes = array(
			'wpcpm_sponsor_is_admin'         => self::BARRED_ADMIN,
			'wpcpm_sponsor_is_student'       => self::BARRED_STUDENT,
			'wpcpm_sponsor_is_institution'   => self::BARRED_INSTITUTION,
			'wpcpm_sponsor_member_already'   => self::BARRED_ACCOUNT,
			'wpcpm_sponsor_member_elsewhere' => self::BARRED_ELSEWHERE,
		);

		$out['barred'] = $codes[ $refused->get_error_code() ] ?? self::BARRED_ELSEWHERE;

		if ( self::BARRED_ELSEWHERE === $out['barred'] ) {
			$live         = WPCPM_Sponsor_Members::sponsor_of( $user );
			$out['other'] = trim( (string) ( $rows[ $live ]['name'] ?? '' ) );
			$out['other'] = '' !== $out['other'] ? $out['other'] : $live;
		}

		return $out;
	}

	/**
	 * The actions a company can be selected for: a row without one can be selected all the same, so that the page to check
	 * says why nothing is done for it.
	 *
	 * @param array   $company One of `companies()`.
	 * @param array[] $facts   `WPCPM_Invites::facts()` of its accounts, by ID.
	 * @return string[]
	 */
	public static function can( array $company, array $facts ): array {
		$out = '' === $company['barred'] ? array( self::CREATE ) : array();

		foreach ( array( self::INVITE, self::RESEND ) as $action ) {
			foreach ( $company['accounts'] as $user ) {
				if ( '' === self::unfit( $action, array( 'user_id' => (int) $user->ID ) + $company, $facts[ (int) $user->ID ] ?? array() ) ) {
					$out[] = $action;
					break;
				}
			}
		}

		return array() === $out ? array( self::NOTHING ) : $out;
	}

	/*
	 * The draft
	 * --------------------------------------------------------------------
	 */

	/**
	 * Keep a press for its page, one of invitations with a row for each account of the companies selected.
	 *
	 * @param string   $action One of `actions()`.
	 * @param string[] $keys   The selected companies' keys.
	 * @param string[] $spared Those whose box was cleared after everybody was selected.
	 * @return string|WP_Error The draft's id.
	 */
	public static function draft( string $action, array $keys, array $spared = array() ) {
		if ( ! self::invites( $action ) ) {
			return parent::draft( $action, $keys, $spared );
		}

		$companies = self::companies();
		$rows      = array();

		foreach ( $keys as $key ) {
			$accounts = $companies[ $key ]['accounts'] ?? array();

			foreach ( $accounts as $user ) {
				$rows[] = $key . '-' . (int) $user->ID;
			}

			if ( array() === $accounts ) {
				$rows[] = $key;
			}
		}

		return parent::draft( $action, $rows, $spared );
	}

	/**
	 * The companies a draft was opened for, whichever of their accounts it holds.
	 *
	 * @param array $draft `drafted()`'s.
	 * @return string[]
	 */
	public static function selected( array $draft ): array {
		return array_values( array_unique( array_map( array( self::class, 'company_of' ), array_map( 'strval', array_keys( $draft['rows'] ) ) ) ) );
	}

	/**
	 * The company a draft's row is about.
	 *
	 * @param string $key A company's key, alone or with an account's ID.
	 * @return string
	 */
	private static function company_of( string $key ): string {
		return explode( '-', $key, 2 )[0];
	}

	/**
	 * The records of some companies, or of some of their accounts, as they are now.
	 *
	 * @param string[] $keys The keys.
	 * @return array[] By key, each one of `companies()`; for an account, its ID as `user_id` (0 once it acts for the company
	 *                 no more), its name as `person` and, as `several`, whether another account acts for the company too.
	 */
	protected static function records( array $keys ): array {
		$companies = self::companies();
		$out       = array();

		foreach ( $keys as $key ) {
			$record = $companies[ self::company_of( $key ) ] ?? null;

			if ( null === $record ) {
				continue;
			}

			$id = (int) ( explode( '-', $key, 2 )[1] ?? 0 );

			if ( $id > 0 ) {
				$ids               = array_map( 'intval', array_column( $record['accounts'], 'ID' ) );
				$user              = get_userdata( $id );
				$record['user_id'] = in_array( $id, $ids, true ) ? $id : 0;
				$record['person']  = $user ? (string) $user->display_name : '';
				$record['several'] = array() !== array_diff( $ids, array( $id ) );
			}

			$out[ $key ] = $record;
		}

		return $out;
	}

	/**
	 * Where an email about a record goes. For a company it is the account at its contact email, or that address while nobody
	 * has it, and how many accounts the company has: one that got its account since the page was drawn is another company by
	 * then.
	 *
	 * @param array $record The record.
	 * @return array{0: int, 1: string}
	 */
	protected static function reached( array $record ): array {
		if ( isset( $record['several'] ) ) {
			return parent::reached( $record );
		}

		return array( (int) $record['free'], $record['email'] . ' ' . count( $record['accounts'] ) );
	}

	/**
	 * A draft's companies as the record holds them now, with the two things only this list has.
	 *
	 * An account that came about while the page was open is a reason of its own ("their contact email belongs to..."), which
	 * says what to do, so it is said in place of "changed by somebody else". And of two companies with one contact email the
	 * first gets the account; the other could only be refused.
	 *
	 * @param array $draft `drafted()`'s.
	 * @return array{fits: array[], out: array[], changed: string[]} As `WPCPM_Bulk::sorted()`.
	 */
	public static function sorted( array $draft ): array {
		if ( self::CREATE !== $draft['action'] ) {
			return parent::sorted( $draft );
		}

		$records = self::records( array_map( 'strval', array_keys( $draft['rows'] ) ) );
		$drawn   = self::drawn( $records );

		foreach ( $records as $key => $record ) {
			if ( '' !== $record['barred'] ) {
				$draft['rows'][ $key ] = $drawn[ $key ];
			}
		}

		$sorted = parent::sorted( $draft );
		$gets   = array();

		foreach ( $sorted['fits'] as $key => $record ) {
			$address = strtolower( $record['email'] );

			if ( ! isset( $gets[ $address ] ) ) {
				$gets[ $address ] = $record['name'];
				continue;
			}

			unset( $sorted['fits'][ $key ] );

			$sorted['out'][] = array(
				/* translators: 1: a company's name, 2: other companies' names, with commas. */
				'why'   => sprintf( __( 'The contact email is also that of %1$s, which gets the account, and an account acts for one company only. Give the company another contact email, or attach another account on its page: %2$s.', 'wpcredits-program-manager' ), $gets[ $address ], self::NAMES ),
				'names' => array( $record['name'] ),
			);
		}

		return $sorted;
	}

	/**
	 * Why an action does not fit a company or an account; '' when it does.
	 *
	 * @param string $action The action.
	 * @param array  $record The record.
	 * @param array  $fact   The account's invitation, for the two that send one.
	 * @return string A sentence with `NAMES` where the names go.
	 */
	protected static function unfit( string $action, array $record, array $fact ): string {
		if ( ! self::invites( $action ) ) {
			return self::reason( $record );
		}

		if ( $record['user_id'] < 1 || array() === $fact ) {
			/* translators: %s: companies' names, with commas. */
			return __( 'There is no account, so there is nobody to invite. Create the account first: %s.', 'wpcredits-program-manager' );
		}

		if ( WPCPM_Roles::user_has_role( $fact['user'], WPCPM_Roles::ROLE_ADMIN ) ) {
			/* translators: %s: people's names, with commas. */
			return __( 'Administrators, who need no invitation: %s.', 'wpcredits-program-manager' );
		}

		// The queue takes the accounts of the role alone (`WPCPM_Accounts_Table::queue_ticked()`).
		if ( ! WPCPM_Roles::user_has_role( $fact['user'], WPCPM_Roles::ROLE_SPONSOR ) ) {
			/* translators: %s: companies' names, with commas. */
			return __( 'The account does not have the Sponsor role, so it is not invited: %s.', 'wpcredits-program-manager' );
		}

		return self::not_now( $action, $fact );
	}

	/**
	 * Why a company gets no account, and what to do about it.
	 *
	 * @param array $company One of `companies()`.
	 * @return string A sentence with `NAMES` where the names go; '' when it can have one.
	 */
	private static function reason( array $company ): string {
		switch ( $company['barred'] ) {
			case '':
				return '';

			case self::BARRED_ACCOUNT:
				/* translators: %s: companies' names, with commas. */
				return __( 'There is an account already. To add another person, open the company: %s.', 'wpcredits-program-manager' );

			case self::BARRED_STATUS:
				/* translators: %s: companies' names, with commas. */
				return __( 'Only an Approved company gets an account. Change the status on the company\'s page first: %s.', 'wpcredits-program-manager' );

			case self::BARRED_ADDRESS:
				/* translators: %s: companies' names, with commas. */
				return __( 'There is no contact email that can be used. Add one on the company\'s page: %s.', 'wpcredits-program-manager' );

			case self::BARRED_ADMIN:
				/* translators: %s: companies' names, with commas. */
				return __( 'The contact email belongs to an Administrator, who already reaches every company. Give the company another contact email: %s.', 'wpcredits-program-manager' );

			case self::BARRED_STUDENT:
				/* translators: %s: companies' names, with commas. */
				return __( 'The contact email belongs to a student, who cannot act for a company while in the program. Give the company another contact email: %s.', 'wpcredits-program-manager' );

			case self::BARRED_INSTITUTION:
				/* translators: %s: companies' names, with commas. */
				return __( 'The contact email belongs to an account that acts for an institution, and one person cannot act for both. Give the company another contact email: %s.', 'wpcredits-program-manager' );
		}

		/* translators: 1: the company the account acts for, 2: other companies' names, with commas. */
		return sprintf( __( 'The contact email belongs to an account that acts for another company (%1$s), and an account acts for one company only. Give the company another contact email, or attach another account on its page: %2$s.', 'wpcredits-program-manager' ), $company['other'], self::NAMES );
	}

	/**
	 * A company as a sentence names it; for one of its accounts, with the person when another account acts for it too.
	 *
	 * @param array $record The record.
	 * @return string
	 */
	public static function name_of( array $record ): string {
		return empty( $record['several'] ) || '' === $record['person']
			? $record['name']
			/* translators: 1: a company's name, 2: a person's name. */
			: sprintf( __( '%1$s (%2$s)', 'wpcredits-program-manager' ), $record['name'], $record['person'] );
	}

	/*
	 * The act
	 * --------------------------------------------------------------------
	 */

	/**
	 * Whether the account a company would be given gets an invitation with it: one that was invited before is not invited
	 * again, whoever invited it, and one on hold waits for an Administrator to look at it.
	 *
	 * @param array $company One of `companies()`.
	 * @return bool
	 */
	public static function will_email( array $company ): bool {
		return $company['free'] < 1 || ( ! WPCPM_Invites::was( $company['free'] ) && ! WPCPM_Mail::is_held( $company['free'] ) );
	}

	/**
	 * Give one company its account, by the code of its own page.
	 *
	 * @param string                $action The action: Create account alone comes here.
	 * @param array                 $record The company.
	 * @param array<string, string> $typed  Nothing: no action here asks anything.
	 * @param int                   $actor  The Administrator.
	 * @return array{done?: array, warned?: string, refused?: string} `done`: `name`, `created` (false when an account that
	 *               existed was attached) and `emailed` (whether an invitation waits in the mail's queue).
	 */
	protected static function one( string $action, array $record, array $typed, int $actor ): array {
		unset( $action, $typed );

		$decision = WPCPM_Sponsor_Policy::decide( WPCPM_Sponsor_Policy::ACT_PROVISION, WPCPM_Sponsor_Policy::subject_sponsor( $record['key'] ) );

		if ( empty( $decision['allowed'] ) ) {
			return array( 'refused' => WPCPM_Sponsor_Policy::refusal()->get_error_message() );
		}

		$expects = self::will_email( $record );
		$came    = WPCPM_Sponsors::provision( $record['key'], $actor );
		$status  = (string) $came['status'];

		self::forget();

		if ( ! in_array( $status, array( 'provisioned', 'provision-attached', 'record-unmarked' ), true ) ) {
			$said = (string) $came['detail'];

			return array( 'refused' => '' !== $said ? $said : (string) ( WPCPM_Sponsors::messages()[ $status ][1] ?? '' ) );
		}

		$id = (int) $came['user_id'];
		// The queue's first batch can go out while this press still works: the stamp says so.
		wp_cache_delete( $id, 'user_meta' );
		$emailed = $expects && ( in_array( $id, array_map( 'intval', WPCPM_Mail::queue() ), true ) || WPCPM_Invites::was( $id ) );
		$out     = array(
			'done' => array(
				'name'    => $record['name'],
				'created' => ! empty( $came['created'] ),
				'emailed' => $emailed,
			),
		);

		if ( $expects && ! $emailed ) {
			/* translators: %s: companies' names, with commas. */
			$out['warned'] = __( 'The invitation could not be queued, because the queue was busy. Select them and press Send invites: %s.', 'wpcredits-program-manager' );
		} elseif ( in_array( $status, array( 'record-unmarked' ), true ) ) {
			/* translators: %s: companies' names, with commas. */
			$out['warned'] = __( 'The account acts for the company, but the company\'s record could not be marked as having one. Open the company and save its details once: %s.', 'wpcredits-program-manager' );
		}

		return $out;
	}

	/**
	 * The words for a press nothing came of.
	 *
	 * @return array<string, string>
	 */
	protected static function refusals(): array {
		return array(
			'action' => __( 'Press one of the buttons of the bar.', 'wpcredits-program-manager' ),
			/* translators: 1: how many companies were selected, 2: the most that can be at once. */
			'many'   => __( 'You selected %1$s companies, and %2$s is the most at once. Narrow the list first, for example by status.', 'wpcredits-program-manager' ),
			'none'   => __( 'Select at least one company first.', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * The mail's queue for the companies' invitations.
	 *
	 * @param int[] $ids   The accounts.
	 * @param bool  $again Whether they are second ones.
	 * @return array The outcome and its detail.
	 */
	protected static function queue( array $ids, bool $again ): array {
		wpcpm_load_accounts_tables();

		return WPCPM_Sponsors_Table::queue_ticked( $ids, $again );
	}
}
