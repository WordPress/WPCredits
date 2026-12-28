<?php
/**
 * The account a student's enrollment follows, and the role a mentor's record follows, once the site keeps the
 * students' and mentors' record (People release 2).
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gives an enrolled student the account their record follows (design 9.6), as the students sync gives one today.
 *
 * **When.** On `wpcpm_enrollment_made` and `wpcpm_enrollment_moved`, for an enrollment that is Enrolled and held by its
 * address (no account yet); on `wpcpm_enrollment_changed` when the change holds the address and not the account (an
 * Administrator correcting it; the change `assign_account()` fires is never followed); and on this class's own try
 * again, a single event a minute after a give a lock refused. Each callback returns after its one test of the mode
 * while the site does not keep the record, reading nothing; the fill fires none of the actions. `follow()` reads the
 * enrollment again from the record and never trusts what the action carried.
 *
 * **Which account, in this order.** The account stamped `wpcpm_student_record_id` with the enrollment's own key,
 * compared exactly, and only when its own address is the enrollment's: a stamp is not proof of who the account is, so a
 * stamped account at another address is not the key's, and the stamp is taken off it. Else the account whose address
 * is the enrollment's. Either is compared in lower case, exactly, never as the database compares (letter case, an
 * accent, a space at the end), and goes through `WPCPM_Students_Sync::adoption_block()`. Else a new one, made by the
 * students sync's rules for a login and given the Student role, its invitation queued while `send_welcome_email` is
 * on. Never by a login or a WordPress.org username: a login made from an address's local part is far too weak to claim
 * an account on. An address with a plus tag or other dots is another address, and an account whose address was
 * changed after the enrollment was made is not found by it.
 *
 * **What is never changed.** An account that may manage the program (`WPCPM_Roles::CAP_MANAGE`), or holds the
 * Administrator role, is never adopted, given a role or stamped (`wpcpm_accounts_manager`, no history row). An account
 * the fence refuses (a mentor's, a school member's, a sponsor's, any role this program did not give a student) is left
 * as it is: `wpcpm_accounts_fenced`, one history row, and the enrollment stays held by its address for an
 * Administrator. No password and no address of an existing account is ever written.
 *
 * **The record's author** is written by `WPCPM_Enrollments::assign_account()`, which takes the address's lock and then
 * the account's and writes the history row "Given the student's account." before the author; this class writes no row
 * for it. No person's lock is held when the store is called: the lock is not re-entrant. A lock of this class's own,
 * by the address, is held around the whole choice, so two requests that follow one address at once (the made and a
 * moved action, or two enrollments of one address) make one account at most: the second is refused while the first
 * works, and once it has worked finds the account the first made.
 *
 * **The stamp** (`wpcpm_student_record_id`) is written here to the enrollment's key: for an account made here with the
 * account itself (core's `meta_input`, written before `user_register` fires), so a request cut short once the account
 * exists, or a refused give, finds the same account by it next time; for an account found, only once the store has
 * given it the record, so a refusal leaves its stamp as it was. **The Student role** of an account found comes with the
 * record too, after the give: a refused give leaves the account as it was. The views' rebuild that follows the store's `wpcpm_enrollment_changed` (at once, or after a batch) writes the stamp again among the account's
 * keys, as the key it chooses, which is this one while this is the account's one current enrollment.
 *
 * **A refused give is tried again.** Refused because a lock was held (the store's `wpcpm_person_locked`, or this
 * class's own), the give books one single event a minute later (`RETRY`, the key its one argument, never two for a
 * key), whose callback is `follow()`; while the record is frozen the event is booked again for a minute after the
 * freeze's planned end. A give refused for another reason (another current enrollment) is not booked: a try could not
 * help.
 *
 * **An invitation is owed** to an account made here while invitations are on: the account is made with a mark
 * (`wpcpm_people_invite_owed`, in the same `meta_input` as its stamp), and the mark is taken off once the invitation is in the
 * queue, or found sent or waiting another way. The queue's lock held (`WPCPM_Mail::QUEUE_BUSY`) books the event, and any
 * later follow of the enrollment queues what is owed and does nothing else; a request killed between the account and
 * the queue leaves the mark for the next. Never for an account this class did not make, never while invitations are
 * off, never two.
 *
 * **The Student role follows the record**, each time an enrollment an account holds is followed (any move, a corrected
 * address, the try again, the daily pass), as the students sync gave it on every run: at Enrolled, Paused or Pending
 * graduation the account holds it (`given`, or `kept`); at Graduated it is `kept`; at another closed state it is taken
 * while `student_on_inactive` is `revoke`, the account holds it and holds no other enrollment that is current
 * (`WPCPM_Enrollments::current_of()`) or Graduated (`taken`, else `kept`); at Waiting for a decision nothing is given
 * or taken. The Graduated test is per account, not per enrollment: an account that holds any Graduated enrollment
 * keeps the role, and so the Student Report Card, whatever closes later. Subscriber is left when no role remains, as
 * the students sync's revoke leaves it. No history is read: the state the enrollment holds decides.
 * A role an Administrator gives or takes by hand is put back to what the record says at the next follow or the next
 * daily pass (`heal()`), as it was under the syncs.
 *
 * **Under the account's lock.** Every change of a role here (the give with the record, a close, the give back, a
 * mentor's, an account left behind) is made under this class's lock of that account's own address, the lock the give
 * takes, with the enrollment, the record and the account read again under it. A lock held elsewhere books the try
 * again for the enrollment's key; a mentor's waits for the daily pass. An account that may manage the program is never
 * changed, on any path. The account is kept, with its password and its address. No run revokes in bulk.
 *
 * **A mentor's role** (`follow_mentor()`, on `wpcpm_mentor_rec_changed` when the change holds `state` or `made`): the
 * record's author loses the Mentor role at `inactive` while `on_inactive` is `revoke`, Subscriber left when none
 * remains, and is given it at `active`. Only the role: the mentor's list of students and `wpcpm_mentor_active` are the
 * views' to write, from the same record.
 *
 * **An account left behind** at an address corrected since this class made it: before the stamp is taken off an
 * account at another address, that account's lock is taken; while another request holds it, the stamp stays and the
 * follow is refused and booked, so the next follow finds it again. Under the lock, an account that holds no enrollment
 * at all and may not manage the program has its queued invitation taken back (`WPCPM_Mail::unqueue_invite()`; the
 * queue's lock held is refused and booked the same way), its owed mark deleted and, under `student_on_inactive` at
 * `revoke`, its Student role taken as on a close; then the stamp goes.
 *
 * **Put right each day.** `heal()` finds, with one query a kind, the accounts whose role the record contradicts and
 * puts each right by the same rule and lock; the daily run calls it.
 *
 * **The record follows an account's own address.** When somebody's address changes on their account (they confirm a
 * new one on their profile, or an Administrator corrects it), each record of theirs that held the old address, their
 * enrollments and their mentor record, takes the new one, so the lists, the student's welcome email and the copy of a
 * certificate email name the address they use. A record kept at another address on purpose stays as it is. A lock
 * held, or a frozen record, books one try a minute later, which carries a hash of the old address and never the
 * address.
 *
 * **A refusal is written once.** The fenced row and the row for an address no account can be made for are written
 * only when the enrollment's newest history row is not already that sentence.
 *
 * **While the record is frozen** for the move, in either mode, nothing is read or written: `follow()` answers
 * `wpcpm_people_frozen` with the Student Report Card's line. A direct `follow()` tests the freeze before the mode, as
 * every writer does. A request killed inside the store's give, between its row and the author, can leave two
 * "Given the student's account." rows once the next follow gives the account.
 *
 * No email is sent here (the invitation is queued, and the queue sends it), nothing is asked of Airtable, and no name
 * or address reaches a history row, a lock's name or an answer's words.
 */
final class WPCPM_People_Accounts {

	/** This class's lock around one address's choice of account: the prefix and a hash of the address. */
	private const LOCK_PREFIX = 'wpcpm_people_account_';

	/** How long that lock is held at most, in seconds, as the person's lock. */
	private const LOCK_TTL = 30;

	/** The length of a new account's password, as the students sync makes one. */
	private const PASSWORD_LENGTH = 24;

	/** The single event that tries a refused give again, its one argument the enrollment's key. */
	private const RETRY = 'wpcpm_people_account_retry';

	/** The single event that has the record follow a changed address again: the account, a hash of the old address. */
	private const RETRY_ADDRESS = 'wpcpm_people_address_retry';

	/** How long after a refusal the give is tried again, in seconds. */
	private const RETRY_AFTER = 60;

	/**
	 * User meta: the time an account made here was owed its invitation, until the queue holds it. Public, so the eraser
	 * of WordPress's privacy tools names it by this constant when it deletes what an account keeps.
	 */
	const META_INVITE_OWED = 'wpcpm_people_invite_owed';

	/** The states at which an enrollment's account holds the Student role. */
	private const STUDENT_STATES = array( WPCPM_Enrollment_States::ENROLLED, WPCPM_Enrollment_States::PAUSED, WPCPM_Enrollment_States::PENDING );

	/** How many accounts `heal()` changes in one call, unless told otherwise. */
	private const HEAL_LIMIT = 200;

	/**
	 * Hook the actions an enrolled student is made, moved or corrected by, the try again, a mentor record's change, and
	 * a change of an account's own address with its try again. Called from `wpcpm_bootstrap()`.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'wpcpm_enrollment_made', array( __CLASS__, 'on_enrollment_made' ), 10, 4 );
		add_action( 'wpcpm_enrollment_moved', array( __CLASS__, 'on_enrollment_moved' ), 10, 4 );
		add_action( 'wpcpm_enrollment_changed', array( __CLASS__, 'on_enrollment_changed' ), 10, 3 );
		add_action( self::RETRY, array( __CLASS__, 'on_retry' ), 10, 1 );
		add_action( 'wpcpm_mentor_rec_changed', array( __CLASS__, 'on_mentor_rec_changed' ), 10, 3 );
		add_action( 'profile_update', array( __CLASS__, 'on_profile_update' ), 10, 2 );
		add_action( self::RETRY_ADDRESS, array( __CLASS__, 'on_address_retry' ), 10, 2 );
	}

	/**
	 * `wpcpm_enrollment_made`: an enrollment made at Enrolled is followed. Reads only the key and the state, and nothing
	 * at all while the site does not keep the record.
	 *
	 * @param mixed $key    The enrollment's key.
	 * @param mixed $state  The state it was made at.
	 * @param mixed $actor  Who made it.
	 * @param mixed $source Where it came from.
	 * @return void
	 */
	public static function on_enrollment_made( $key, $state, $actor, $source ): void {
		if ( ! self::on_site() ) {
			return;
		}

		unset( $actor, $source );

		if ( WPCPM_Enrollment_States::ENROLLED === $state ) {
			self::follow( $key );
		}
	}

	/**
	 * `wpcpm_enrollment_moved`: every move of an enrollment is followed, so its account's role follows its state.
	 * Reads only the key, and nothing at all while the site does not keep the record.
	 *
	 * @param mixed $key   The enrollment's key.
	 * @param mixed $from  The state before.
	 * @param mixed $to    The state after.
	 * @param mixed $actor Who moved it.
	 * @return void
	 */
	public static function on_enrollment_moved( $key, $from, $to, $actor ): void {
		if ( ! self::on_site() ) {
			return;
		}

		unset( $from, $to, $actor );

		self::follow( $key );
	}

	/**
	 * `wpcpm_enrollment_changed`: an enrollment whose address changed is followed, so an address an Administrator
	 * corrected is heard. A change that holds the account is never followed: it is the give's own.
	 *
	 * @param mixed $key     The enrollment's key.
	 * @param mixed $changes Field => `array( 'from' => ..., 'to' => ... )`.
	 * @param mixed $actor   Who changed it.
	 * @return void
	 */
	public static function on_enrollment_changed( $key, $changes, $actor ): void {
		if ( ! self::on_site() ) {
			return;
		}

		unset( $actor );

		if ( is_array( $changes ) && array_key_exists( 'email', $changes ) && ! array_key_exists( 'user_id', $changes ) ) {
			self::follow( $key );
		}
	}

	/**
	 * `wpcpm_mentor_rec_changed`: a mentor record made, or whose state changed, is followed. Reads only the change's
	 * fields, and nothing at all while the site does not keep the record.
	 *
	 * @param mixed $key     The mentor key.
	 * @param mixed $changes Field => `array( 'from' => ..., 'to' => ... )`.
	 * @param mixed $actor   Who changed it.
	 * @return void
	 */
	public static function on_mentor_rec_changed( $key, $changes, $actor ): void {
		if ( ! self::on_site() ) {
			return;
		}

		unset( $actor );

		if ( is_array( $changes ) && ( array_key_exists( 'state', $changes ) || array_key_exists( 'made', $changes ) ) ) {
			self::follow_mentor( $key );
		}
	}

	/**
	 * The try again of a give a lock refused: `follow()` once more. While the record is frozen it is booked again for a
	 * minute after the freeze's planned end, or a minute from now once that time is past (a freeze ends only when it
	 * is lifted), so a long freeze does not rewrite the cron every minute.
	 *
	 * @param mixed $key The enrollment's key.
	 * @return void
	 */
	public static function on_retry( $key ): void {
		if ( ! self::on_site() ) {
			return;
		}

		$answer = self::follow( $key );

		if ( is_wp_error( $answer ) && 'wpcpm_people_frozen' === $answer->get_error_code() ) {
			$state = WPCPM_People_Freeze::state();
			$until = isset( $state['until'] ) ? (int) $state['until'] : 0;

			self::book( $key, $until > time() ? $until + self::RETRY_AFTER : 0 );
		}
	}

	/**
	 * `profile_update`: an account whose address changed has its records follow it. Reads the two addresses alone, and
	 * nothing at all while the site does not keep the record.
	 *
	 * @param mixed $user_id The account.
	 * @param mixed $old     The account as it was before, as WordPress hands it.
	 * @return void
	 */
	public static function on_profile_update( $user_id, $old ): void {
		if ( ! self::on_site() || ! is_object( $old ) || ! isset( $old->user_email ) ) {
			return;
		}

		$before = self::address( $old->user_email );
		$user   = get_userdata( (int) $user_id );

		if ( '' === $before || ! $user || self::address( $user->user_email ) === $before ) {
			return;
		}

		self::follow_address( (int) $user_id, self::address_hash( $before ) );
	}

	/**
	 * The try again of records a lock or the freeze kept at an account's old address.
	 *
	 * @param mixed $user_id The account.
	 * @param mixed $before  The hash of its address before the change.
	 * @return void
	 */
	public static function on_address_retry( $user_id, $before ): void {
		if ( self::on_site() && is_numeric( $user_id ) && is_string( $before ) && '' !== $before ) {
			self::follow_address( (int) $user_id, $before );
		}
	}

	/**
	 * Write an account's address to each of its records that holds the one it had before.
	 *
	 * Each record is changed through its store, under that store's lock and with its one history row, and only while it
	 * still holds the address read here, a mentor record the account too. A record erased or being erased, one changed
	 * since, and one the store refuses for the person it would join, is left as it is; one a lock or the freeze kept is
	 * tried again (`RETRY_ADDRESS`).
	 *
	 * @param int    $user_id The account.
	 * @param string $before  `address_hash()` of its address before the change.
	 * @return void
	 */
	private static function follow_address( int $user_id, string $before ): void {
		if ( self::frozen() ) {
			$state = WPCPM_People_Freeze::state();
			$until = isset( $state['until'] ) ? (int) $state['until'] : 0;

			self::book_address( $user_id, $before, $until > time() ? $until + self::RETRY_AFTER : 0 );

			return;
		}

		$user = get_userdata( $user_id );
		$now  = $user ? self::address( $user->user_email ) : '';

		if ( ! is_email( $now ) ) {
			return;
		}

		$answers = array();
		$mentor  = WPCPM_Mentor_Records::for_user( $user_id );
		$record  = $mentor > 0 ? WPCPM_Mentor_Records::get( $mentor ) : null;

		if ( is_array( $record ) && self::address_hash( $record['email'] ) === $before ) {
			$answers[] = WPCPM_Mentor_Records::patch(
				$mentor,
				array( 'email' => $now ),
				get_current_user_id(),
				WPCPM_Institution_Audit::GROUND_SYSTEM,
				array(
					'email'   => $record['email'],
					'user_id' => $user_id,
				)
			);
		}

		foreach ( WPCPM_Enrollments::by_person( $user_id ) as $post_id ) {
			$enrollment = WPCPM_Enrollments::get( $post_id );

			if ( is_array( $enrollment ) && ! $enrollment['removed'] && self::address_hash( $enrollment['email'] ) === $before ) {
				$answers[] = WPCPM_Enrollments::patch(
					$post_id,
					array( 'email' => $now ),
					get_current_user_id(),
					WPCPM_Institution_Audit::GROUND_SYSTEM,
					array(
						'email'   => $enrollment['email'],
						'user_id' => $user_id,
					)
				);
			}
		}

		foreach ( $answers as $answer ) {
			if ( is_wp_error( $answer ) && in_array( $answer->get_error_code(), array( 'wpcpm_person_locked', 'wpcpm_mrec_locked' ), true ) ) {
				self::book_address( $user_id, $before );

				break;
			}
		}

		// The account's address changed again while this one was written: that change found the records at the address
		// before this one, so they are taken on from here.
		if ( array() !== $answers ) {
			wp_cache_delete( $user_id, 'users' );

			$user = get_userdata( $user_id );

			if ( $user && self::address( $user->user_email ) !== $now ) {
				self::follow_address( $user_id, self::address_hash( $now ) );
			}
		}
	}

	/**
	 * Book the try again of an account's changed address, once.
	 *
	 * @param int    $user_id The account.
	 * @param string $before  The hash of its address before the change.
	 * @param int    $at      When, 0 for `RETRY_AFTER` seconds from now.
	 * @return void
	 */
	private static function book_address( int $user_id, string $before, int $at = 0 ): void {
		$args = array( $user_id, $before );

		if ( false === wp_next_scheduled( self::RETRY_ADDRESS, $args ) ) {
			wp_schedule_single_event( $at > 0 ? $at : time() + self::RETRY_AFTER, self::RETRY_ADDRESS, $args );
		}
	}

	/**
	 * A hash of an address, trimmed and in lower case, '' for none: what the try again carries in the address's place.
	 *
	 * @param mixed $email The address.
	 * @return string
	 */
	private static function address_hash( $email ): string {
		$address = self::address( $email );

		return '' === $address ? '' : hash( 'sha256', $address );
	}

	/**
	 * Give an enrolled student's enrollment its account (design 9.6; plan frame 4.11).
	 *
	 * Acts only on the enrollment read again from the record, live, at Enrolled and held by its address; any other
	 * answers its author and changes nothing. The account is found by the stamp, then by the address through the fence,
	 * else made; then the store gives the enrollment the account, and the account's stamp is the enrollment's key.
	 *
	 * A new account's password is drawn by `wp_generate_password()`, whose `random_int()` throws an `Exception` when the
	 * system has no source of randomness: it is caught here and answered `wpcpm_accounts_made`, with no account made.
	 * An account made and then refused by the store (another request holding the person's lock, say) is kept, stamped,
	 * and the give booked to be tried again: the next call finds it by the stamp and makes no second one. An enrollment
	 * already given has the invitation its account is owed queued, and its account's Student role made what its state
	 * says, under the account's lock (the class's docblock).
	 *
	 * @param mixed $key The enrollment's key, as the store keeps it.
	 * @return array|WP_Error `account` (the account given, or the enrollment's author, 0 for none), `made` (made here),
	 *                        `adopted` (an account that was there before was given the enrollment), `role` (`given`
	 *                        when the Student role was given, `taken` when a close took it, `kept` when it was
	 *                        already what the record says, '' when the state asks nothing of it); or
	 *                        `wpcpm_people_frozen` while the record is frozen, `wpcpm_accounts_manager`,
	 *                        `wpcpm_accounts_fenced`, `wpcpm_accounts_address`, `wpcpm_accounts_made`,
	 *                        `wpcpm_person_locked` while another request follows the same address, or the store's
	 *                        refusal as it answered it.
	 */
	public static function follow( $key ) {
		if ( self::frozen() ) {
			return new WP_Error( 'wpcpm_people_frozen', WPCPM_People_Freeze::card_line() );
		}

		if ( ! self::on_site() ) {
			return self::answer( 0, false, false, '' );
		}

		$record = self::enrollment( $key );

		if ( null === $record || ! self::waits( $record ) ) {
			if ( null !== $record && ! $record['removed'] && (int) $record['user_id'] > 0 ) {
				self::invite_owed( (int) $record['user_id'], (string) $record['key'] );

				return self::settle_student( $record );
			}

			return self::answer( null === $record ? 0 : (int) $record['user_id'], false, false, '' );
		}

		$email = self::address( $record['email'] );
		$lock  = self::LOCK_PREFIX . substr( hash( 'sha256', $email ), 0, 32 );
		$token = WPCPM_Lock::take( $lock, self::LOCK_TTL );

		if ( '' === $token ) {
			self::book( $record['key'] );

			return self::locked();
		}

		try {
			return self::follow_locked( (int) $record['post_id'], $email );
		} finally {
			WPCPM_Lock::release( $lock, $token );
		}
	}

	/**
	 * The part of `follow()` made under this class's lock of the address: the enrollment read once more, the account
	 * chosen or made, the store asked, the stamp written.
	 *
	 * @param int    $post_id The enrollment's post ID.
	 * @param string $email   The address whose lock is held.
	 * @return array|WP_Error As `follow()`.
	 */
	private static function follow_locked( $post_id, $email ) {
		$record = WPCPM_Enrollments::get( $post_id );

		if ( null === $record || ! self::waits( $record ) ) {
			return self::answer( null === $record ? 0 : (int) $record['user_id'], false, false, '' );
		}

		// The address changed between the first read and the lock: the lock held is another address's.
		if ( self::address( $record['email'] ) !== $email ) {
			return self::locked();
		}

		$key  = (string) $record['key'];
		$user = self::stamped( $key, $email );
		$made = false;

		// An account left behind at another address could not be put right yet: tried again, with its stamp kept.
		if ( is_wp_error( $user ) ) {
			self::book( $key );

			return $user;
		}

		if ( null === $user ) {
			$user = self::at_address( $email );
		}

		if ( null !== $user && self::manages( $user ) ) {
			return new WP_Error( 'wpcpm_accounts_manager', __( 'This address belongs to an Administrator\'s account, so no student account was given.', 'wpcredits-program-manager' ) );
		}

		if ( null !== $user && '' !== WPCPM_Students_Sync::adoption_block( $user ) ) {
			return self::refused_once( $key, 'wpcpm_accounts_fenced', __( 'The address belongs to an account that cannot be a student\'s, so no account was given.', 'wpcredits-program-manager' ), array( 'fenced' => true ) );
		}

		if ( null === $user ) {
			if ( ! is_email( $email ) ) {
				return self::refused_once( $key, 'wpcpm_accounts_address', __( 'The enrollment\'s address is not one an account can be made for, so no account was given.', 'wpcredits-program-manager' ), array( 'address' => false ) );
			}

			$user = self::make( $record, $email, $key );

			if ( is_wp_error( $user ) ) {
				return $user;
			}

			$made = true;

			// The account was written with its stamp and its mark, so a give refused or cut short finds it again by the
			// stamp, and the invitation the mark owes is queued by whichever asking comes first.
			self::invite_owed( $user->ID, $key );
		}

		$given = WPCPM_Enrollments::assign_account( $post_id, $user->ID, 0, WPCPM_Institution_Audit::GROUND_SYSTEM );

		if ( is_wp_error( $given ) ) {
			if ( 'wpcpm_person_locked' === $given->get_error_code() ) {
				self::book( $key );
			}

			return $given;
		}

		// The role and the stamp come with the record, never before it.
		$role = 'given';

		if ( $made || in_array( WPCPM_Roles::ROLE_STUDENT, (array) $user->roles, true ) ) {
			$role = $made ? 'given' : 'kept';
		} else {
			$user->add_role( WPCPM_Roles::ROLE_STUDENT );
		}

		update_user_meta( $user->ID, WPCPM_Students_Sync::META_RECORD_ID, $key );

		if ( ! $made ) {
			self::invite_owed( $user->ID, $key );
		}

		return self::answer( (int) $user->ID, $made, ! $made, $role );
	}

	/**
	 * The Mentor role of a mentor record's author follows the record's state (design 9.6; plan frame 4.11).
	 *
	 * The record is read again by its key, live; a removed one, or one with no author, answers that nothing changed.
	 * `inactive` under `on_inactive` at `revoke` takes the Mentor role, Subscriber left when none remains, as the
	 * mentors sync's revoke takes it; `active` gives it. Only the role: the mentor's list of students and
	 * `wpcpm_mentor_active` are the views', written from the same record. Under the account's lock, the record and the
	 * account read again under it. Never an account that may manage the program, never a password or an address; the
	 * account is kept. Nothing is booked when the lock is held, or while the record is frozen (when nothing is read or
	 * changed): `heal()`, in the daily run, puts a mentor's role right after either.
	 *
	 * @param mixed $key A mentor key, as the store keeps it.
	 * @return array|WP_Error As `follow()`: `account` (the author, 0 for none), `made` and `adopted` false, `role`
	 *                        (`given`, `taken`, `kept`, or '' for a record with no author); or `wpcpm_people_frozen`,
	 *                        or `wpcpm_person_locked` while another request holds the account's lock.
	 */
	public static function follow_mentor( $key ) {
		if ( self::frozen() ) {
			return new WP_Error( 'wpcpm_people_frozen', WPCPM_People_Freeze::card_line() );
		}

		if ( ! self::on_site() ) {
			return self::answer( 0, false, false, '' );
		}

		$record = self::mentor_record( $key );

		if ( null === $record ) {
			return self::answer( 0, false, false, '' );
		}

		$user = get_userdata( (int) $record['user_id'] );

		if ( ! $user instanceof WP_User ) {
			return self::answer( (int) $record['user_id'], false, false, '' );
		}

		$lock  = self::lock_of( $user );
		$token = WPCPM_Lock::take( $lock, self::LOCK_TTL );

		if ( '' === $token ) {
			return self::locked();
		}

		try {
			$record = self::mentor_record( $key );
			$user   = null === $record ? false : get_userdata( (int) $record['user_id'] );

			if ( ! $user instanceof WP_User ) {
				return self::answer( null === $record ? 0 : (int) $record['user_id'], false, false, '' );
			}

			// The account's address changed between the first read and the lock: the lock held is another address's.
			if ( self::lock_of( $user ) !== $lock ) {
				return self::locked();
			}

			return self::answer( (int) $user->ID, false, false, self::mentor_role( $record, $user ) );
		} finally {
			WPCPM_Lock::release( $lock, $token );
		}
	}

	/**
	 * Put wrong roles right: the daily run's pass (design 9.6), so a role changed by hand, by another plugin, or while
	 * the record was frozen follows the record again.
	 *
	 * Two queries, one a kind, each answering only the accounts whose role the record contradicts: the authors of a
	 * live enrollment at Enrolled, Paused or Pending graduation that lack the Student role; and the authors of a live
	 * mentor record that is active and lack the Mentor role, or (under `on_inactive` at `revoke`) inactive and hold it.
	 * Each is put right by the rule and under the lock `follow()` and `follow_mentor()` use: an account that may manage
	 * the program is never changed, and one whose lock is held is counted busy and left for the next pass. With the
	 * setting off or while the record is frozen nothing is read. It gives a missing role and, for a mentor, takes one
	 * under the leaving rule; it does not take a Student role given by hand to a student whose enrollment is closed,
	 * which goes at that enrollment's next follow.
	 *
	 * Each account it would put right asks the freeze's own row first (`frozen_fresh()`), since the request answers
	 * `holds()` from the copy it read at its start: the first frozen answer ends the pass, which answers what it changed
	 * before it, as the limit ends it.
	 *
	 * @param int $limit At most this many accounts changed in one call.
	 * @return array `students` and `mentors` (the accounts changed), `busy` (refused by a lock held).
	 */
	public static function heal( $limit = self::HEAL_LIMIT ): array {
		$done = array(
			'students' => 0,
			'mentors'  => 0,
			'busy'     => 0,
		);

		if ( self::frozen() || ! self::on_site() ) {
			return $done;
		}

		$limit = max( 0, (int) $limit );

		foreach ( self::wrong_students() as $user_id ) {
			if ( $done['students'] >= $limit ) {
				return $done;
			}

			$post_id = WPCPM_Enrollments::current_of( $user_id );
			$record  = 0 === $post_id ? null : WPCPM_Enrollments::get( $post_id );

			if ( null === $record ) {
				continue;
			}

			if ( self::frozen_fresh() ) {
				return $done;
			}

			$answer = self::settle_student( $record );

			if ( is_wp_error( $answer ) ) {
				++$done['busy'];
			} elseif ( in_array( $answer['role'], array( 'given', 'taken' ), true ) ) {
				++$done['students'];
			}
		}

		foreach ( self::wrong_mentors() as $user_id ) {
			if ( $done['students'] + $done['mentors'] >= $limit ) {
				return $done;
			}

			$post_id = WPCPM_Mentor_Records::for_user( $user_id );
			$record  = 0 === $post_id ? null : WPCPM_Mentor_Records::get( $post_id );

			if ( null === $record ) {
				continue;
			}

			if ( self::frozen_fresh() ) {
				return $done;
			}

			$answer = self::follow_mentor( $record['key'] );

			if ( is_wp_error( $answer ) ) {
				++$done['busy'];
			} elseif ( in_array( $answer['role'], array( 'given', 'taken' ), true ) ) {
				++$done['mentors'];
			}
		}

		return $done;
	}

	/**
	 * The accounts that hold a live enrollment at Enrolled, Paused or Pending graduation and lack the Student role:
	 * one query, joining the enrollments' state to the account's roles as core stores them.
	 *
	 * @return int[]
	 */
	private static function wrong_students(): array {
		global $wpdb;

		$states = self::STUDENT_STATES;
		$sql    = "SELECT DISTINCT p.post_author FROM {$wpdb->posts} p INNER JOIN {$wpdb->users} u ON u.ID = p.post_author INNER JOIN {$wpdb->postmeta} s ON s.post_id = p.ID AND s.meta_key = %s WHERE p.post_type = %s AND p.post_status = %s AND s.meta_value IN (%s, %s, %s) AND NOT EXISTS ( SELECT 1 FROM {$wpdb->usermeta} c WHERE c.user_id = p.post_author AND c.meta_key = %s AND c.meta_value LIKE %s ) ORDER BY p.post_author";

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- the statement is prepared here; a pass that must see the roles as they are now.
		$ids = $wpdb->get_col( $wpdb->prepare( $sql, WPCPM_Enrollments::META_STATE, WPCPM_Enrollments::POST_TYPE, WPCPM_Enrollments::READ_STATUSES[0], $states[0], $states[1], $states[2], $wpdb->get_blog_prefix() . 'capabilities', self::role_like( WPCPM_Roles::ROLE_STUDENT ) ) );

		return array_map( 'intval', (array) $ids );
	}

	/**
	 * The accounts that hold a live mentor record whose state contradicts their Mentor role: active and lacking it,
	 * or, under `on_inactive` at `revoke`, inactive and holding it. One query.
	 *
	 * @return int[]
	 */
	private static function wrong_mentors(): array {
		global $wpdb;

		$caps = $wpdb->get_blog_prefix() . 'capabilities';
		$like = self::role_like( WPCPM_Roles::ROLE_MENTOR );
		$held = "EXISTS ( SELECT 1 FROM {$wpdb->usermeta} c WHERE c.user_id = p.post_author AND c.meta_key = %s AND c.meta_value LIKE %s )";
		$args = array( WPCPM_Mentor_Records::META_STATE, WPCPM_Mentor_Records::POST_TYPE, WPCPM_Mentor_Records::READ_STATUSES[0], WPCPM_Mentor_Records::ACTIVE, $caps, $like );
		$when = "( s.meta_value = %s AND NOT {$held} )";

		if ( 'revoke' === WPCPM_Settings::get_value( 'on_inactive', 'revoke' ) ) {
			$when  .= " OR ( s.meta_value = %s AND {$held} )";
			$args[] = WPCPM_Mentor_Records::INACTIVE;
			$args[] = $caps;
			$args[] = $like;
		}

		$sql = "SELECT DISTINCT p.post_author FROM {$wpdb->posts} p INNER JOIN {$wpdb->users} u ON u.ID = p.post_author INNER JOIN {$wpdb->postmeta} s ON s.post_id = p.ID AND s.meta_key = %s WHERE p.post_type = %s AND p.post_status = %s AND ( {$when} ) ORDER BY p.post_author";

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- the statement is prepared here; a pass that must see the roles as they are now.
		$ids = $wpdb->get_col( $wpdb->prepare( $sql, $args ) );

		return array_map( 'intval', (array) $ids );
	}

	/**
	 * The LIKE pattern that finds a role in core's stored capabilities, a serialized array keyed by the role.
	 *
	 * @param string $role A role.
	 * @return string
	 */
	private static function role_like( $role ): string {
		global $wpdb;

		return '%' . $wpdb->esc_like( '"' . $role . '"' ) . '%';
	}

	/**
	 * A mentor record of a key, live and with an author, read from the record.
	 *
	 * @param mixed $key A mentor key.
	 * @return array|null As `WPCPM_Mentor_Records::get()`, or null.
	 */
	private static function mentor_record( $key ): ?array {
		$post_id = WPCPM_Mentor_Records::find_by_key( $key );
		$record  = 0 === $post_id ? null : WPCPM_Mentor_Records::get( $post_id );

		return null === $record || $record['removed'] || (int) $record['user_id'] <= 0 ? null : $record;
	}

	/**
	 * The Mentor role made what a record says. Called under the account's lock.
	 *
	 * @param array   $record A mentor record, live.
	 * @param WP_User $user   Its author, read under the lock.
	 * @return string `given`, `taken` or `kept`.
	 */
	private static function mentor_role( array $record, WP_User $user ): string {
		if ( self::manages( $user ) ) {
			return 'kept';
		}

		$holds = in_array( WPCPM_Roles::ROLE_MENTOR, (array) $user->roles, true );

		if ( WPCPM_Mentor_Records::ACTIVE === $record['state'] && ! $holds ) {
			$user->add_role( WPCPM_Roles::ROLE_MENTOR );

			return 'given';
		}

		if ( WPCPM_Mentor_Records::INACTIVE === $record['state'] && $holds && 'revoke' === WPCPM_Settings::get_value( 'on_inactive', 'revoke' ) ) {
			self::take_role( $user, WPCPM_Roles::ROLE_MENTOR );

			return 'taken';
		}

		return 'kept';
	}

	/**
	 * The Student role of an enrollment's account made what the enrollment's state says, under the account's lock,
	 * with the enrollment and the account read again under it. A lock held books the try again for the key.
	 *
	 * @param array $record An enrollment, live, held by an account.
	 * @return array|WP_Error As `follow()`.
	 */
	private static function settle_student( array $record ) {
		$user = get_userdata( (int) $record['user_id'] );

		if ( ! $user instanceof WP_User ) {
			return self::answer( (int) $record['user_id'], false, false, '' );
		}

		$lock  = self::lock_of( $user );
		$token = WPCPM_Lock::take( $lock, self::LOCK_TTL );

		if ( '' === $token ) {
			self::book( $record['key'] );

			return self::locked();
		}

		try {
			$now  = WPCPM_Enrollments::get( (int) $record['post_id'] );
			$user = get_userdata( (int) $record['user_id'] );

			if ( null === $now || $now['removed'] || (int) $now['user_id'] !== (int) $record['user_id'] || ! $user instanceof WP_User ) {
				return self::answer( null === $now ? 0 : (int) $now['user_id'], false, false, '' );
			}

			// The account's address changed between the first read and the lock: the lock held is another address's.
			if ( self::lock_of( $user ) !== $lock ) {
				self::book( $record['key'] );

				return self::locked();
			}

			return self::answer( (int) $user->ID, false, false, self::student_role( $now, $user ) );
		} finally {
			WPCPM_Lock::release( $lock, $token );
		}
	}

	/**
	 * The Student role made what an enrollment's state says (the class's docblock). Called under the account's lock.
	 *
	 * @param array   $record An enrollment, live, held by the account.
	 * @param WP_User $user   The account, read under the lock.
	 * @return string `given`, `taken`, `kept`, or '' at a state that asks nothing of the role.
	 */
	private static function student_role( array $record, WP_User $user ): string {
		$state = is_string( $record['state'] ) ? $record['state'] : '';
		$holds = in_array( WPCPM_Roles::ROLE_STUDENT, (array) $user->roles, true );

		if ( in_array( $state, self::STUDENT_STATES, true ) ) {
			if ( $holds || self::manages( $user ) ) {
				return 'kept';
			}

			$user->add_role( WPCPM_Roles::ROLE_STUDENT );

			return 'given';
		}

		if ( WPCPM_Enrollment_States::GRADUATED === $state ) {
			return 'kept';
		}

		if ( ! in_array( $state, WPCPM_Enrollment_States::closed_states(), true ) ) {
			return '';
		}

		if ( ! $holds || self::manages( $user ) || 'revoke' !== WPCPM_Settings::get_value( 'student_on_inactive', 'revoke' )
			|| 0 !== WPCPM_Enrollments::current_of( $user->ID ) || self::graduate( $user->ID ) ) {
			return 'kept';
		}

		self::take_role( $user, WPCPM_Roles::ROLE_STUDENT );

		return 'taken';
	}

	/**
	 * Whether an account holds a Graduated enrollment.
	 *
	 * @param int $user_id The account.
	 * @return bool
	 */
	private static function graduate( $user_id ): bool {
		foreach ( WPCPM_Enrollments::by_person( $user_id ) as $post_id ) {
			if ( WPCPM_Enrollment_States::GRADUATED === get_post_meta( $post_id, WPCPM_Enrollments::META_STATE, true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Take a role from an account, and leave it Subscriber when no role remains, as the syncs' revoke does.
	 *
	 * @param WP_User $user The account.
	 * @param string  $role The role.
	 * @return void
	 */
	private static function take_role( WP_User $user, $role ): void {
		$user->remove_role( $role );

		if ( empty( $user->roles ) ) {
			$user->set_role( 'subscriber' );
		}
	}

	/**
	 * This class's lock of an account's own address, the lock a give at that address takes.
	 *
	 * @param WP_User $user The account.
	 * @return string
	 */
	private static function lock_of( WP_User $user ): string {
		return self::LOCK_PREFIX . substr( hash( 'sha256', self::address( $user->user_email ) ), 0, 32 );
	}

	/**
	 * An account at another address that holds this enrollment's stamp, put right under its own lock before the stamp
	 * goes: when it holds no enrollment at all and may not manage the program, its queued invitation is taken back,
	 * its owed mark deleted, and under `student_on_inactive` at `revoke` its Student role taken. A lock held, its own
	 * or the queue's, leaves the account and its stamp as they are, so the try again finds it. An invitation the queue
	 * is sending at that very moment has left the queue already and still goes to the old address; nothing here can
	 * stop it.
	 *
	 * @param WP_User $user The account stamped with the key at another address.
	 * @param string  $key  The enrollment's key.
	 * @return WP_Error|null `wpcpm_person_locked` when a lock was held, null once done.
	 */
	private static function left_behind( WP_User $user, $key ): ?WP_Error {
		$lock  = self::lock_of( $user );
		$token = WPCPM_Lock::take( $lock, self::LOCK_TTL );

		if ( '' === $token ) {
			return self::locked();
		}

		try {
			$now = get_userdata( $user->ID );

			if ( $now instanceof WP_User && ! self::manages( $now ) && array() === WPCPM_Enrollments::by_person( $now->ID ) ) {
				if ( WPCPM_Mail::QUEUE_BUSY === WPCPM_Mail::unqueue_invite( $now->ID ) ) {
					return self::locked();
				}

				if ( metadata_exists( 'user', $now->ID, self::META_INVITE_OWED ) ) {
					delete_user_meta( $now->ID, self::META_INVITE_OWED );
				}

				if ( 'revoke' === WPCPM_Settings::get_value( 'student_on_inactive', 'revoke' ) && in_array( WPCPM_Roles::ROLE_STUDENT, (array) $now->roles, true ) ) {
					self::take_role( $now, WPCPM_Roles::ROLE_STUDENT );
				}
			}

			// The stamp goes last, so a request cut short here leaves it for the next follow to find.
			delete_user_meta( $user->ID, WPCPM_Students_Sync::META_RECORD_ID, $key );
		} finally {
			WPCPM_Lock::release( $lock, $token );
		}

		return null;
	}

	/**
	 * Queue the invitation an account made here is owed, and nothing else: only while invitations are on, only once.
	 * An account sent its invitation already, or waiting in the queue, is owed none. The queue's lock held books the
	 * try again, and the mark stays.
	 *
	 * @param int    $user_id The account.
	 * @param string $key     The enrollment's key, for the try again.
	 * @return void
	 */
	private static function invite_owed( $user_id, $key ): void {
		if ( ! metadata_exists( 'user', $user_id, self::META_INVITE_OWED ) || ! WPCPM_Settings::get_value( 'send_welcome_email' ) ) {
			return;
		}

		foreach ( WPCPM_Mail::STAMPS as $stamp ) {
			if ( metadata_exists( 'user', $user_id, $stamp ) ) {
				delete_user_meta( $user_id, self::META_INVITE_OWED );
				return;
			}
		}

		// Queued, not sent, as the students sync queues it: the queue sends a batch at a time. Already waiting is 0.
		if ( WPCPM_Mail::QUEUE_BUSY === WPCPM_Mail::queue_invite( $user_id ) ) {
			self::book( $key );
			return;
		}

		delete_user_meta( $user_id, self::META_INVITE_OWED );
	}

	/**
	 * Book the try again of a key a minute on, or at a given time, unless one is booked for it already. Its one argument
	 * is the key, trimmed: no name and no address reach the cron entry, and a value that is no enrollment's key books
	 * nothing. A give the store refuses for another reason (another current enrollment, say) is not booked: trying it
	 * again every minute could not help.
	 *
	 * @param mixed $key An enrollment key.
	 * @param int   $at  When, as a Unix time; 0 for a minute from now.
	 * @return void
	 */
	private static function book( $key, $at = 0 ): void {
		$key = is_scalar( $key ) ? trim( (string) $key ) : '';

		if ( ! WPCPM_People_Keys::is_enrollment_key( $key ) ) {
			return;
		}

		$args = array( $key );

		if ( false === wp_next_scheduled( self::RETRY, $args ) ) {
			wp_schedule_single_event( $at > 0 ? (int) $at : time() + self::RETRY_AFTER, self::RETRY, $args );
		}
	}

	/**
	 * The enrollment of a key, live, read from the record.
	 *
	 * @param mixed $key An enrollment key.
	 * @return array|null As `WPCPM_Enrollments::get()`, or null for none.
	 */
	private static function enrollment( $key ): ?array {
		$post_id = WPCPM_Enrollments::find_by_key( $key );

		return 0 === $post_id ? null : WPCPM_Enrollments::get( $post_id );
	}

	/**
	 * Whether an enrollment waits for an account: live, Enrolled, and held by its address.
	 *
	 * @param array $record An enrollment.
	 * @return bool
	 */
	private static function waits( array $record ): bool {
		return ! $record['removed'] && WPCPM_Enrollment_States::ENROLLED === $record['state'] && 0 === (int) $record['user_id'];
	}

	/**
	 * The account stamped with this key, compared exactly: the database compares a meta value without regard to letter
	 * case or a space at its end, so only an account holding the key as it is counts. And only at the enrollment's own
	 * address: an account stamped with the key at another address (an address corrected since the account was made) is
	 * not the key's, and the stamp is taken off it under that account's lock (`left_behind()`), so the choice goes on
	 * by the address. That lock, or the queue's, held refuses the follow, the stamp kept.
	 *
	 * @param string $key   The enrollment's own key.
	 * @param string $email The enrollment's address, trimmed and lowercased.
	 * @return WP_User|WP_Error|null The account, `wpcpm_person_locked`, or null for none.
	 */
	private static function stamped( $key, $email ) {
		$users = get_users(
			array(
				'meta_key'   => WPCPM_Students_Sync::META_RECORD_ID,
				'meta_value' => $key,
				'orderby'    => 'ID',
				'order'      => 'ASC',
			)
		);

		foreach ( (array) $users as $user ) {
			if ( ! $user instanceof WP_User || get_user_meta( $user->ID, WPCPM_Students_Sync::META_RECORD_ID, true ) !== $key ) {
				continue;
			}

			if ( self::holds_address( $user, $email ) ) {
				return $user;
			}

			$left = self::left_behind( $user, $key );

			if ( null !== $left ) {
				return $left;
			}
		}

		return null;
	}

	/**
	 * The account whose address is this one, in lower case, exactly. The database's comparison also takes an address
	 * that differs in letter case, an accent or a space at its end; only the letter case is forgiven here.
	 *
	 * @param string $email The enrollment's address, trimmed and lowercased.
	 * @return WP_User|null
	 */
	private static function at_address( $email ): ?WP_User {
		if ( '' === $email ) {
			return null;
		}

		$user = get_user_by( 'email', $email );

		return $user instanceof WP_User && self::holds_address( $user, $email ) ? $user : null;
	}

	/**
	 * Whether an account's own address is this one, in lower case, exactly.
	 *
	 * @param WP_User $user  An account.
	 * @param string  $email An address, trimmed and lowercased.
	 * @return bool
	 */
	private static function holds_address( WP_User $user, $email ): bool {
		return '' !== $email && is_string( $user->user_email ) && strtolower( $user->user_email ) === $email;
	}

	/**
	 * Whether an account may manage the program, or holds the Administrator role: never adopted or changed here.
	 *
	 * @param WP_User $user An account.
	 * @return bool
	 */
	private static function manages( WP_User $user ): bool {
		return user_can( $user, WPCPM_Roles::CAP_MANAGE ) || in_array( WPCPM_Roles::ROLE_ADMIN, (array) $user->roles, true );
	}

	/**
	 * A refusal that leaves the enrollment held by its address, and its one history row: the sentence and the data,
	 * with no name, no address and no account. The row is written only when the enrollment's newest row is not already
	 * that sentence (one query of the newest row), so asking again writes nothing.
	 *
	 * @param string $key      The enrollment's key.
	 * @param string $code     The refusal's code.
	 * @param string $sentence The sentence, also the row's message.
	 * @param array  $data     The row's data.
	 * @return WP_Error
	 */
	private static function refused_once( $key, $code, $sentence, array $data ): WP_Error {
		$newest = WPCPM_Institution_Audit::entries_for_enrollment( $key, 1 );

		if ( isset( $newest[0]['message'] ) && $sentence === $newest[0]['message'] ) {
			return new WP_Error( $code, $sentence );
		}

		WPCPM_Institution_Audit::record_enrollment(
			array(
				'kind'       => WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED,
				'enrollment' => $key,
				'subject'    => $key,
				'actor'      => 0,
				'ground'     => WPCPM_Institution_Audit::GROUND_SYSTEM,
				'evidence'   => WPCPM_Institution_Audit::EVIDENCE_LIVE,
				'message'    => $sentence,
				'data'       => $data,
			)
		);

		return new WP_Error( $code, $sentence );
	}

	/**
	 * Make a student's account, as the students sync makes one: the login by its rule, the Student role, a password of
	 * 24, the student's name as the display name and nickname, the WordPress.org profile's address when the
	 * enrollment holds a username. The stamp, and while invitations are on the mark of the invitation owed, are written
	 * with the account (`meta_input`, which core writes before `user_register` fires), so a request cut short once the
	 * account exists leaves an account the next asking finds by its stamp and invites once.
	 *
	 * @param array  $record The enrollment.
	 * @param string $email  Its address, trimmed and lowercased.
	 * @param string $key    The enrollment's key, the account's stamp.
	 * @return WP_User|WP_Error The account, or `wpcpm_accounts_made` with nothing made.
	 */
	private static function make( array $record, $email, $key ) {
		$username = is_string( $record['username'] ) ? $record['username'] : '';
		$name     = is_string( $record['name'] ) ? $record['name'] : '';
		$login    = self::login_for( $username, $email );
		$meta     = array( WPCPM_Students_Sync::META_RECORD_ID => $key );

		if ( WPCPM_Settings::get_value( 'send_welcome_email' ) ) {
			$meta[ self::META_INVITE_OWED ] = time();
		}

		try {
			$user_id = WPCPM_Roles::insert_user(
				array(
					'user_login'   => $login,
					'user_email'   => $email,
					'user_pass'    => wp_generate_password( self::PASSWORD_LENGTH, true, true ),
					'display_name' => '' !== $name ? $name : $login,
					'nickname'     => '' !== $name ? $name : $login,
					'user_url'     => WPCPM_Mentor_Application::profile_url( $username ),
					'role'         => WPCPM_Roles::ROLE_STUDENT,
					'meta_input'   => $meta,
				)
			);
		} catch ( Exception $e ) {
			unset( $e );

			return self::not_made();
		}

		$user = is_wp_error( $user_id ) || ! $user_id ? false : get_userdata( (int) $user_id );

		if ( ! $user instanceof WP_User ) {
			return self::not_made();
		}

		return $user;
	}

	/**
	 * A free login for a new student's account: a twin of the students sync's own rule, which is private to it. The
	 * WordPress.org username when there is one; else the address's local part, lowercased and cleaned to
	 * `[a-z0-9._-]`; then `sanitize_user()` strictly; "student" when nothing is left; a number from 2 added while the
	 * login is taken. `bin/test-people-accounts.php` pins that the two give the same login.
	 *
	 * @param string $username The WordPress.org username as the enrollment holds it, or ''.
	 * @param string $email    The address.
	 * @return string
	 */
	private static function login_for( $username, $email ): string {
		$base = (string) $username;

		if ( '' === $base ) {
			$base = strtolower( (string) strstr( (string) $email, '@', true ) );
			$base = (string) preg_replace( '/[^a-z0-9._\-]/', '', $base );
		}

		$base = sanitize_user( $base, true );

		if ( '' === $base ) {
			$base = 'student';
		}

		$login = $base;
		$n     = 1;

		while ( username_exists( $login ) ) {
			++$n;
			$login = $base . $n;
		}

		return $login;
	}

	/**
	 * An address as the store keeps it: trimmed and lowercased; '' for anything that is not a string.
	 *
	 * @param mixed $email An address.
	 * @return string
	 */
	private static function address( $email ): string {
		return is_string( $email ) ? strtolower( trim( $email ) ) : '';
	}

	/**
	 * The answer of `follow()`.
	 *
	 * @param int    $account The account.
	 * @param bool   $made    Whether it was made here.
	 * @param bool   $adopted Whether an account that was there before was given the enrollment.
	 * @param string $role    `given`, `taken`, `kept` or ''.
	 * @return array
	 */
	private static function answer( $account, $made, $adopted, $role ): array {
		return array(
			'account' => (int) $account,
			'made'    => (bool) $made,
			'adopted' => (bool) $adopted,
			'role'    => (string) $role,
		);
	}

	/**
	 * The refusal while another request follows the same address, in the store's words for a person's record being
	 * changed elsewhere.
	 *
	 * @return WP_Error
	 */
	private static function locked(): WP_Error {
		return new WP_Error( 'wpcpm_person_locked', __( 'Somebody else is changing this student\'s record. Try again in a minute.', 'wpcredits-program-manager' ) );
	}

	/**
	 * The refusal of an account that could not be made.
	 *
	 * @return WP_Error
	 */
	private static function not_made(): WP_Error {
		return new WP_Error( 'wpcpm_accounts_made', __( 'The student account could not be made. Try again in a minute.', 'wpcredits-program-manager' ) );
	}

	/**
	 * Whether the site keeps the students' and mentors' record (`WPCPM_People::on_site()`), the one test of the mode.
	 *
	 * @return bool
	 */
	private static function on_site(): bool {
		return class_exists( 'WPCPM_People' ) && WPCPM_People::on_site();
	}

	/**
	 * Whether the record is frozen for the move (`WPCPM_People_Freeze::holds()`).
	 *
	 * @return bool
	 */
	private static function frozen(): bool {
		return class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds();
	}

	/**
	 * Whether the record is frozen for the move, read from the freeze's own row (`WPCPM_People_Freeze::holds_fresh()`),
	 * for the pass that puts one account after another right.
	 *
	 * @return bool
	 */
	private static function frozen_fresh(): bool {
		if ( ! class_exists( 'WPCPM_People_Freeze' ) ) {
			return false;
		}

		return WPCPM_People_Freeze::holds_fresh();
	}
}
