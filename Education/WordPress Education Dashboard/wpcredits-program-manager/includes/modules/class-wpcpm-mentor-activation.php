<?php
/**
 * Mentors module - making a selected mentor applicant a mentor on the site (1.122.33).
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The one step that makes a selected applicant a mentor (design of 16 October 2026, section 3,
 * decisions 6 and 7, and section 7), used by the Mentor Status Checker's daily check when the
 * mentors' course shows on the profile, and by The course is completed on the Waiting for review tab.
 *
 * **In order, so a mentor is never kept waiting on Airtable** (section 7): under the application's
 * lock, the account is made or linked through the mentors sync's own step
 * (`WPCPM_Mentor_Provision`), so there is one way to make a person a mentor (decision 6); the
 * application is filed `active`; the invitation, which carries the welcome, is queued; the Mentor
 * Status Checker's Slack message is told; and only then is the Mentors row written
 * (`WPCPM_Mentor_Airtable_Row`, decision 7). A refusal from Airtable stays on the application, the
 * mentor made and invited all the same, and Write the Airtable row again (`retry_airtable()`) writes
 * it later; the row is searched for by the address before anything is created, so no path makes a
 * second row. While the row is not written, the account carries
 * `WPCPM_Mentor_Provision::USER_ROW_PENDING`, and the mentors sync leaves it alone.
 *
 * **The account, in the sync's order of reliability.** The account the applicant's address, then
 * WordPress.org username, then stored profile finds (`find_account()`) is the one made a mentor,
 * unless the Mentors row that holds the address is linked to another account by its record id: that
 * account is the person's, and the one holding the address gains nothing. Two cases leave a doubt
 * about whose address the welcome, which carries the private links, would reach, so the invitation
 * is held until an Administrator confirms the account and presses Send invite or Resend invite on
 * its row: an account found by its username alone, which may be somebody else's (ruling R5), and a
 * record holder made a mentor while another account answered for the applicant (ruling P9b). An
 * Administrator's roles are never touched, nor is an Administrator sent an invitation.
 *
 * **An invitation the queue does not take**, since another request holds it, is said and never lost in
 * silence: the mentor is made all the same, and the answer and the application's history both say to
 * press Send invite or Resend invite.
 *
 * **The defaults it takes**, each the owner's: nothing activates while Make mentors from
 * applications is off, its default, until the launch (owner item 1); a Mentors row that already
 * holds the address, whatever its Status, is set back to Active and linked (owner item 3); and a
 * current mentor selected again, an Administrator linked and active as one among them, is filed as
 * already a mentor, with nothing sent and nothing written (owner item 4, a departure from the
 * design's section 6).
 *
 * **Settling.** An application whose row the mentors sync or a person linked meanwhile, or whose
 * account is gone, is settled (`settle()`): it no longer reads as refused, and retention applies to
 * it again. The daily run settles every one, and so do the lists the screens draw.
 *
 * **Once the site keeps the mentors' record** (`WPCPM_People::on_site()`), the activation makes the
 * mentor's record on the site (`WPCPM_Mentor_Records`) and asks Airtable nothing: no row is written or
 * searched for, so no account waits for one (`activate_on_site()`). **While the record is frozen**
 * for the move, the activation and Write the Airtable row again do nothing at all, and the
 * application stays selected.
 *
 * Nothing here reads or writes Airtable on a public request: the daily check, WP-CLI and an
 * Administrator's press are the callers.
 */
final class WPCPM_Mentor_Activation {

	/**
	 * The account's lock, with the account's ID: taken in site mode around reading the account's mentor
	 * record and making one, so two applications of one person activated at the same moment make one
	 * record. Under the application's lock prefix, which the uninstaller sweeps.
	 */
	const ACCOUNT_LOCK = 'wpcpm_mapp_lock_account_';

	/** Post meta, in site mode: the account an activation of this application made, for the try that finishes on it. */
	private const META_MADE = '_wpcpm_mapp_made_account';

	/** In site mode: why an account's invitation is held while its record is still to be made. */
	private const HELD_UNRECORDED = 'unrecorded';

	/**
	 * The name of an account's lock.
	 *
	 * @param int $user_id The account.
	 * @return string
	 */
	public static function account_lock_name( $user_id ) {
		return self::ACCOUNT_LOCK . (int) $user_id;
	}

	/**
	 * Whether Make mentors from applications is on: nothing is made a mentor from an application
	 * while it is off (owner item 1).
	 *
	 * @return bool
	 */
	public static function enabled() {
		return (bool) WPCPM_Settings::get_value( 'mentor_activation_enabled', false );
	}

	/*
	 * The activation
	 * --------------------------------------------------------------------
	 */

	/**
	 * Make a selected applicant a mentor.
	 *
	 * While the record is frozen for the move it does nothing, before anything is read and before the
	 * application's lock: the answer is `frozen`, worded by the freeze's line, since nothing typed is
	 * kept here, and the application stays selected for the press or the daily check after the move.
	 *
	 * @param int    $post_id The application.
	 * @param int    $actor   Who pressed The course is completed; 0 for the daily check or WP-CLI.
	 * @param string $note    What they wrote, or ''.
	 * @return array `outcome` (`activated`, `already-mentor`, `already`, `off`, `busy`, `not-selected`,
	 *               `no-account`, `frozen` or `unknown`), `user_id`, `airtable` (`created`,
	 *               `reactivated`, `adopted`, `refused` or ''; '' in site mode, which writes no row),
	 *               `invited` (whether the invitation is in the queue), `unqueued` (whether the queue,
	 *               busy with another request, did not take it),
	 *               `held` (why it was held for a person to confirm the account: `login` or `record`,
	 *               else ''), `linked` (whether an account that was there already was linked,
	 *               rather than one made) and `message` (a sentence for an Administrator for every
	 *               outcome but `activated`, and for that one what was held, not queued or not written,
	 *               else '').
	 */
	public static function activate( $post_id, $actor = 0, $note = '' ) {
		if ( self::frozen() ) {
			return self::answer( 'frozen', array( 'message' => WPCPM_People_Freeze::card_line() ) );
		}

		$post = WPCPM_Mentor_Application::application( $post_id );

		if ( null === $post ) {
			return self::answer( 'unknown' );
		}

		if ( ! self::enabled() ) {
			return self::answer( 'off' );
		}

		$lock  = WPCPM_Mentor_Application::lock_name( (int) $post->ID );
		$token = WPCPM_Lock::take( $lock, WPCPM_Mentor_Application::LOCK_TTL );

		if ( '' === $token ) {
			return self::answer( 'busy' );
		}

		try {
			return self::activate_held( $post, absint( $actor ), trim( (string) $note ) );
		} finally {
			WPCPM_Lock::release( $lock, $token );
		}
	}

	/**
	 * The activation, with the application's lock held.
	 *
	 * @param WP_Post $post  The application.
	 * @param int     $actor Who pressed, or 0.
	 * @param string  $note  What they wrote, or ''.
	 * @return array As `activate()` answers.
	 */
	private static function activate_held( WP_Post $post, $actor, $note ) {
		$post_id = (int) $post->ID;

		WPCPM_Mentor_Application::forget_cached( $post_id );

		$state = WPCPM_Mentor_Application::state_of( $post );

		if ( WPCPM_Mentor_Application::STATE_ACTIVE === $state ) {
			return self::answer( 'already', array( 'user_id' => WPCPM_Mentor_Application::user_of( $post ) ) );
		}

		if ( WPCPM_Mentor_Application::STATE_SELECTED !== $state ) {
			return self::answer( 'not-selected' );
		}

		$email   = WPCPM_Mentor_Application::email_of( $post );
		$handle  = WPCPM_Mentor_Application::handle_of( $post );
		$profile = WPCPM_Mentor_Application::profile_url( $handle );
		$name    = WPCPM_Typed_Text::mail_text( WPCPM_Mentor_Application::name_of( $post ) );

		// The login the shared step would name a new account, so the answer is the one it would read.
		$found = WPCPM_Mentor_Provision::find_account( $email, WPCPM_Mentors_Sync::wporg_username( $profile ), $handle );
		$user  = $found['user'] instanceof WP_User ? $found['user'] : null;

		// The site keeps the mentors' record: the record is made there, and Airtable is not asked who
		// holds the address.
		if ( self::on_site() ) {
			return self::activate_on_site( $post, $actor, $note, $found, $name, $profile, $email );
		}

		$record   = null !== $user ? trim( (string) get_user_meta( $user->ID, WPCPM_Mentors_Sync::META_RECORD_ID, true ) ) : '';
		$airtable = WPCPM_Settings::is_connected() ? new WPCPM_Airtable() : null;
		$notes    = array( $note );
		$other    = null;
		$other_by = '';

		// The found account's own record id is the one it holds, so it is that record's holder. Without
		// one, the Mentors row that holds the address may be linked to another account by its record id,
		// which then is the person's: record id, then address, then username, as the sync trusts them.
		if ( '' === $record && null !== $airtable ) {
			$holder = self::holder_by_address( $email, $airtable );

			if ( null !== $holder ) {
				// The account find_account() named, by the address, the username or the stored profile,
				// is not the one made a mentor; the history and the answer say how it answered.
				$other    = $user;
				$other_by = null !== $other ? (string) $found['how'] : '';

				// `record` when another account answered for the applicant, whose invitation is held
				// (P9b); `row` when none did.
				$user   = $holder['user'];
				$record = $holder['record'];
				$found  = array(
					'user' => $user,
					'how'  => null !== $other ? 'record' : 'row',
				);
			}
		}

		$how = null !== $user ? (string) $found['how'] : 'created';

		// A mentor already: linked to its row, active, and a Mentor, or an Administrator, whom the shared
		// step never gives the Mentor role, so who is known by the record and the flag alone.
		if ( null !== $user && '' !== $record && array() !== array_intersect( array( WPCPM_Roles::ROLE_MENTOR, WPCPM_Roles::ROLE_ADMIN ), (array) $user->roles ) && 1 === (int) get_user_meta( $user->ID, WPCPM_Mentors_Sync::META_ACTIVE, true ) ) {
			if ( null !== $other ) {
				$notes = array_merge( $notes, self::other_account_notes( $other, $other_by, $user, true ) );
			}

			return self::file_already_mentor( $post_id, $user, $record, $how, $actor, $notes );
		}

		if ( null !== $other ) {
			$notes = array_merge( $notes, self::other_account_notes( $other, $other_by, $user, false ) );
		}

		$report  = array();
		$user_id = WPCPM_Mentor_Provision::provision(
			array(
				'record_id' => $record,
				'name'      => $name,
				'profile'   => $profile,
				'email'     => $email,
			),
			$report,
			$found
		);

		if ( $user_id <= 0 ) {
			return self::account_refused( $post_id, $report );
		}

		// On the account first, so a request that dies before the next write cannot leave `settle()`
		// reading an older record on the account as this row's: it waits for its row from now on.
		update_user_meta( $user_id, WPCPM_Mentor_Provision::USER_ACTIVATED_AT, time() );
		update_user_meta( $user_id, WPCPM_Mentor_Provision::USER_ROW_PENDING, 1 );

		update_post_meta( $post_id, WPCPM_Mentor_Application::META_USER, $user_id );
		update_post_meta( $post_id, WPCPM_Mentor_Application::META_ACTIVATED_AT, time() );
		update_post_meta( $post_id, WPCPM_Mentor_Application::META_LINKED_BY, $how );
		delete_post_meta( $post_id, WPCPM_Mentor_Application::META_PROBLEM );
		self::keep_row(
			$post_id,
			array(
				'state'  => 'pending',
				'how'    => '' !== $record ? 'reactivate' : 'create',
				'record' => $record,
			)
		);

		$filed = self::file_activated( $post_id, $user_id, $how, $actor, $notes, $report, $name, $profile );
		$row   = self::write_row( $post, $record, $user_id, 0, $airtable );

		return self::answer(
			'activated',
			array(
				'user_id'  => $user_id,
				'airtable' => $row['ok'] ? $row['how'] : 'refused',
				'invited'  => $filed['invited'],
				'held'     => $filed['held'],
				'unqueued' => $filed['unqueued'],
				'linked'   => 'created' !== $how,
				'message'  => self::activated_sentence( $filed, $other_by, $row['ok'] ? '' : (string) $row['error'] ),
			)
		);
	}

	/**
	 * What an activation answers when the shared step could not make or link the account: why, kept on
	 * the application, which stays selected.
	 *
	 * @param int   $post_id The application.
	 * @param array $report  The shared step's report.
	 * @return array As `activate()` answers.
	 */
	private static function account_refused( $post_id, array $report ) {
		$why = isset( $report['notices'][0] ) && '' !== (string) $report['notices'][0] ? (string) $report['notices'][0] : __( 'The account could not be made.', 'wpcredits-program-manager' );

		update_post_meta(
			$post_id,
			WPCPM_Mentor_Application::META_PROBLEM,
			wp_slash(
				array(
					'at'      => time(),
					'message' => $why,
				)
			)
		);

		return self::answer(
			'no-account',
			array(
				'message' => sprintf(
					/* translators: %s: why WordPress could not make the account, in the words the account step gave. */
					__( 'The account could not be made, so the application stays selected: %s', 'wpcredits-program-manager' ),
					$why
				),
			)
		);
	}

	/**
	 * File an application whose account is made a mentor, then what follows it: a held invitation marked
	 * on the account, the application filed `active` with the notes, the invitation queued, and the
	 * Mentor Status Checker's Slack message told. In both modes, after the account, the application's
	 * own fields and its row are written.
	 *
	 * @param int      $post_id The application.
	 * @param int      $user_id The mentor's account.
	 * @param string   $how     How the account was found, or `created`.
	 * @param int      $actor   Who pressed, or 0.
	 * @param string[] $notes   The press's note first, then what the lookup noticed.
	 * @param array    $report  The shared step's report, whose notices join the notes.
	 * @param string   $name    The applicant's name, as typed.
	 * @param string   $profile The applicant's profile address.
	 * @return array `invited` (whether the invitation is in the queue), `held` (`login`, `record` or '') and `unqueued`
	 *               (whether the queue did not take it, which the history then says too).
	 */
	private static function file_activated( $post_id, $user_id, $how, $actor, array $notes, array $report, $name, $profile ) {
		$account  = get_userdata( $user_id );
		$is_admin = $account instanceof WP_User && in_array( WPCPM_Roles::ROLE_ADMIN, (array) $account->roles, true );
		$held     = ! $is_admin && in_array( $how, array( 'login', 'record' ), true ) ? $how : '';
		$notes    = array_merge( $notes, isset( $report['notices'] ) ? (array) $report['notices'] : array() );

		// A held invitation is marked on the account before the application is filed, so the bulk
		// invite and the queue pass the account over until an Administrator sends it from its row; an
		// account this activation invites holds nothing back any more.
		if ( '' !== $held ) {
			update_user_meta( $user_id, WPCPM_Mentor_Provision::USER_INVITE_HELD, $held );
		} elseif ( ! $is_admin ) {
			delete_user_meta( $user_id, WPCPM_Mentor_Provision::USER_INVITE_HELD );
		}

		if ( $is_admin ) {
			$notes[] = __( 'The account is an Administrator\'s, which signs in already: no invitation was sent.', 'wpcredits-program-manager' );
		} elseif ( 'login' === $held ) {
			$notes[] = __( 'No invitation was sent, since a match by username alone may be somebody else: once that is confirmed, press Send invite or Resend invite for them under Mentors.', 'wpcredits-program-manager' );
		} elseif ( 'record' === $held ) {
			$notes[] = __( 'No invitation was sent: once it is confirmed which of the two accounts is the person\'s, press Send invite or Resend invite for them under Mentors.', 'wpcredits-program-manager' );
		}

		WPCPM_Mentor_Application::decide( $post_id, WPCPM_Mentor_Application::STATE_ACTIVE, WPCPM_Mentor_Application::EVENT_ACTIVATED, $actor, self::joined( $notes ) );

		// Whatever the sync's invitation setting says: this invitation carries the welcome. Never to an
		// Administrator, who is not one of the plugin's people; and held where it is not sure whose
		// address it would reach: an account matched by its username alone (R5), and a record holder
		// made a mentor while another account answered for the applicant (P9b).
		$invited = ! $is_admin && '' === $held;

		// Not taken while another request holds the queue for longer than this one waits. The account step may have queued
		// the account before; one that waits there already gets its invitation, and nothing is said.
		$unqueued = $invited && WPCPM_Mail::QUEUE_BUSY === WPCPM_Mail::queue_invite( $user_id ) && ! in_array( $user_id, WPCPM_Mail::queue(), true );

		if ( $unqueued ) {
			WPCPM_Mentor_Application::add_event( $post_id, WPCPM_Mentor_Application::EVENT_INVITE_UNQUEUED, 0, __( 'The queue was busy. Press Send invite or Resend invite for them under Mentors.', 'wpcredits-program-manager' ) );
		}

		if ( class_exists( 'WPCPM_Mentor_Checker_Slack' ) ) {
			WPCPM_Mentor_Checker_Slack::record(
				array(
					'id'      => 'app-' . $post_id,
					'name'    => $name,
					'profile' => $profile,
					'source'  => 'site',
				)
			);
		}

		return array(
			'invited'  => $invited && ! $unqueued,
			'held'     => $held,
			'unqueued' => $unqueued,
		);
	}

	/*
	 * The record kept on the site
	 * --------------------------------------------------------------------
	 */

	/**
	 * The activation in site mode, with the application's lock held: the mentor's record is made on
	 * the site, and no Airtable row is written or searched for.
	 *
	 * The account found is locked first (`ACCOUNT_LOCK`, not waiting: a held one answers `busy`, and
	 * nothing is written), and its record read under that lock, so two applications of one person
	 * activated at the same moment make one record: the second, after the first, finds it. An account
	 * holding an active record of another application is a mentor on this site already, whatever its
	 * roles, and is filed as one with that record's key: an account found by its username alone may
	 * be somebody else's, whose record is never given to this applicant. An active record of this
	 * application is an earlier try's, finished here, when that try left its mark
	 * (`left_unfinished()`); without one it is a mentor's whom the move off Airtable linked to it,
	 * filed as already a mentor too.
	 *
	 * Otherwise the key is the account's own record's, or a new one (`WPCPM_People_Keys::mint_mentor()`,
	 * which throws when the system has no source of randomness: the answer is then `no-account` with
	 * its sentence, and nothing is written). A stamp on the account naming another key is one no
	 * record of the account holds, left by an earlier try that died or was refused: it is taken off so
	 * the shared step (`WPCPM_Mentor_Provision`) links the account and stamps it with this key, and put
	 * back when the step refuses the account. A new account is locked once the step has made it.
	 *
	 * Before the record, the account's invitation is held (`USER_INVITE_HELD`), since the shared step
	 * queues one for an account it makes: a record refused, or a request that dies, sends nobody a
	 * welcome into an account with no record. The filing lets the hold go and queues the invitation
	 * once (`file_activated()`). An account this application's own try made is kept on the
	 * application (`META_MADE`), so the try that finishes on it answers as an account made.
	 *
	 * Then the record: made (`make_record()`), or the account's own set back to active and given this
	 * application. A record the store refuses leaves the account as it was made and held, the
	 * application selected with the record's sentence on it, and never the store's words. Then the
	 * application is filed and the invitation queued as today; its row is kept as the site's
	 * (`keep_row()` with the state `site`), so nothing waits for a Mentors row.
	 *
	 * The application's lock and the account's are held throughout; each of the store's writers takes
	 * the key's own lock, a different name, so none waits on another.
	 *
	 * @param WP_Post $post    The application.
	 * @param int     $actor   Who pressed, or 0.
	 * @param string  $note    What they wrote, or ''.
	 * @param array   $found   What `WPCPM_Mentor_Provision::find_account()` answered.
	 * @param string  $name    The applicant's name, as typed.
	 * @param string  $profile The applicant's profile address.
	 * @param string  $email   The applicant's address.
	 * @return array As `activate()` answers.
	 */
	private static function activate_on_site( WP_Post $post, $actor, $note, array $found, $name, $profile, $email ) {
		$user = $found['user'] instanceof WP_User ? $found['user'] : null;

		if ( null === $user ) {
			return self::on_site_held( $post, $actor, $note, $found, $name, $profile, $email, null );
		}

		$lock  = self::account_lock_name( $user->ID );
		$token = WPCPM_Lock::take( $lock, WPCPM_Mentor_Application::LOCK_TTL );

		if ( '' === $token ) {
			return self::answer( 'busy' );
		}

		try {
			return self::on_site_held( $post, $actor, $note, $found, $name, $profile, $email, $user );
		} finally {
			WPCPM_Lock::release( $lock, $token );
		}
	}

	/**
	 * The activation in site mode, with the account's lock held when an account was found
	 * (`activate_on_site()`). A new account is locked here once the shared step has made it.
	 *
	 * @param WP_Post      $post    The application.
	 * @param int          $actor   Who pressed, or 0.
	 * @param string       $note    What they wrote, or ''.
	 * @param array        $found   What `WPCPM_Mentor_Provision::find_account()` answered.
	 * @param string       $name    The applicant's name, as typed.
	 * @param string       $profile The applicant's profile address.
	 * @param string       $email   The applicant's address.
	 * @param WP_User|null $user    The account found, locked, or null for none.
	 * @return array As `activate()` answers.
	 */
	private static function on_site_held( WP_Post $post, $actor, $note, array $found, $name, $profile, $email, $user ) {
		$post_id = (int) $post->ID;
		$how     = null !== $user ? (string) $found['how'] : 'created';
		$own     = null !== $user ? self::account_record( $user->ID ) : null;

		// The account this application's own earlier try made is the account made, not one linked.
		if ( null !== $user && (int) get_post_meta( $post_id, self::META_MADE, true ) === (int) $user->ID ) {
			$how = 'created';
		}

		if ( null !== $own && self::mentor_already( $own, $user->ID, $post_id ) ) {
			return self::file_already_mentor( $post_id, $user, (string) $own['key'], $how, $actor, array( $note ) );
		}

		if ( null !== $own ) {
			$key = (string) $own['key'];
		} else {
			try {
				$key = WPCPM_People_Keys::mint_mentor();
			} catch ( Exception $e ) {
				return self::answer( 'no-account', array( 'message' => __( 'The site could not make a key for the mentor, so the application stays selected. Try again in a minute.', 'wpcredits-program-manager' ) ) );
			}
		}

		$stamp = null !== $user ? trim( (string) get_user_meta( $user->ID, WPCPM_Mentors_Sync::META_RECORD_ID, true ) ) : '';

		if ( '' !== $stamp && $stamp !== $key ) {
			delete_user_meta( $user->ID, WPCPM_Mentors_Sync::META_RECORD_ID );
		}

		$report  = array();
		$user_id = WPCPM_Mentor_Provision::provision(
			array(
				'record_id' => $key,
				'name'      => $name,
				'profile'   => $profile,
				'email'     => $email,
			),
			$report,
			$found
		);

		if ( $user_id <= 0 ) {
			if ( '' !== $stamp && $stamp !== $key ) {
				update_user_meta( $user->ID, WPCPM_Mentors_Sync::META_RECORD_ID, $stamp );
			}

			return self::account_refused( $post_id, $report );
		}

		self::hold_invitation( $user_id );

		if ( 'created' === $how ) {
			update_post_meta( $post_id, self::META_MADE, $user_id );
		}

		if ( null !== $user ) {
			return self::on_site_record( $post, $actor, $note, $how, $own, $key, $user_id, $report, $name, $profile );
		}

		// A new account: locked now that it exists, and read again under the lock.
		$lock  = self::account_lock_name( $user_id );
		$token = WPCPM_Lock::take( $lock, WPCPM_Mentor_Application::LOCK_TTL );

		if ( '' === $token ) {
			return self::answer( 'busy' );
		}

		try {
			$now = self::account_record( $user_id );

			if ( null !== $now ) {
				update_user_meta( $user_id, WPCPM_Mentors_Sync::META_RECORD_ID, (string) $now['key'] );

				if ( self::mentor_already( $now, $user_id, $post_id ) ) {
					// Another request made the account a mentor meanwhile, and its invitation is its own.
					delete_user_meta( $user_id, WPCPM_Mentor_Provision::USER_INVITE_HELD );
					$account = get_userdata( $user_id );

					return self::file_already_mentor( $post_id, $account, (string) $now['key'], $how, $actor, array( $note ) );
				}
			}

			return self::on_site_record( $post, $actor, $note, $how, $now, null !== $now ? (string) $now['key'] : $key, $user_id, $report, $name, $profile );
		} finally {
			WPCPM_Lock::release( $lock, $token );
		}
	}

	/**
	 * The record made or set back, then the application filed, with the account's lock held.
	 *
	 * @param WP_Post    $post    The application.
	 * @param int        $actor   Who pressed, or 0.
	 * @param string     $note    What they wrote, or ''.
	 * @param string     $how     How the account was found, or `created`.
	 * @param array|null $own     The account's record, or null for none.
	 * @param string     $key     The record's key.
	 * @param int        $user_id The account.
	 * @param array      $report  The shared step's report.
	 * @param string     $name    The applicant's name, as typed.
	 * @param string     $profile The applicant's profile address.
	 * @return array As `activate()` answers.
	 */
	private static function on_site_record( WP_Post $post, $actor, $note, $how, $own, $key, $user_id, array $report, $name, $profile ) {
		$post_id = (int) $post->ID;
		$made    = null === $own ? self::make_record( $post, $key, $user_id, $actor ) : self::restore_record( $own, $post_id, $actor );

		if ( is_wp_error( $made ) ) {
			$sentence = 'wpcpm_mrec_erased' === $made->get_error_code()
				? __( 'No mentor record was made: this person\'s record is being erased or was erased at their request, so the application stays selected. If the erasure is not finished, run it again in Tools > Erase Personal Data. If it is, this account cannot be a mentor again: withdraw the application.', 'wpcredits-program-manager' )
				: __( 'The mentor record could not be made, so the application stays selected. Try again in a minute.', 'wpcredits-program-manager' );

			update_post_meta(
				$post_id,
				WPCPM_Mentor_Application::META_PROBLEM,
				array(
					'at'      => time(),
					'message' => $sentence,
				)
			);

			return self::answer( 'no-account', array( 'message' => $sentence ) );
		}

		// No Mentors row is owed, so the account waits for none.
		update_user_meta( $user_id, WPCPM_Mentor_Provision::USER_ACTIVATED_AT, time() );

		update_post_meta( $post_id, WPCPM_Mentor_Application::META_USER, $user_id );
		update_post_meta( $post_id, WPCPM_Mentor_Application::META_ACTIVATED_AT, time() );
		update_post_meta( $post_id, WPCPM_Mentor_Application::META_LINKED_BY, $how );
		delete_post_meta( $post_id, WPCPM_Mentor_Application::META_PROBLEM );
		self::keep_row(
			$post_id,
			array(
				'state'  => 'site',
				'how'    => 'create',
				'record' => $key,
			)
		);

		$filed = self::file_activated( $post_id, $user_id, $how, $actor, array( $note ), $report, $name, $profile );

		return self::answer(
			'activated',
			array(
				'user_id'  => $user_id,
				'airtable' => '',
				'invited'  => $filed['invited'],
				'held'     => $filed['held'],
				'unqueued' => $filed['unqueued'],
				'linked'   => 'created' !== $how,
				'message'  => self::activated_sentence( $filed, '', '' ),
			)
		);
	}

	/**
	 * An account's live mentor record, or null.
	 *
	 * @param int $user_id The account.
	 * @return array|null
	 */
	private static function account_record( $user_id ) {
		return WPCPM_Mentor_Records::get( WPCPM_Mentor_Records::for_user( (int) $user_id ) );
	}

	/**
	 * Whether an account's record makes it a mentor on this site already: active, and of another
	 * application, or of this one with no activation of it left unfinished. The move off Airtable gave
	 * a mentor's record the application of its address, a selected one too, so naming this application
	 * is no sign of an earlier try. Its roles are not asked.
	 *
	 * @param array $record  The record.
	 * @param int   $user_id The account.
	 * @param int   $post_id The application.
	 * @return bool
	 */
	private static function mentor_already( array $record, $user_id, $post_id ) {
		if ( WPCPM_Mentor_Records::ACTIVE !== $record['state'] ) {
			return false;
		}

		return (int) $record['application'] !== (int) $post_id || ! self::left_unfinished( $user_id, $post_id );
	}

	/**
	 * Whether an earlier try at this application made its record and died before it filed the
	 * application: the invitation is still held as it is before a record is made (`hold_invitation()`),
	 * or the account is on the application, written once the record is made. An Administrator's account
	 * is never held, so a try that died between those two writes is not seen for one; it is then filed
	 * as already a mentor, and only the Slack line is lost.
	 *
	 * @param int $user_id The account.
	 * @param int $post_id The application.
	 * @return bool
	 */
	private static function left_unfinished( $user_id, $post_id ) {
		return self::HELD_UNRECORDED === get_user_meta( (int) $user_id, WPCPM_Mentor_Provision::USER_INVITE_HELD, true )
			|| (int) get_post_meta( (int) $post_id, WPCPM_Mentor_Application::META_USER, true ) === (int) $user_id;
	}

	/**
	 * Hold an account's invitation until its record is made: the shared step queues one for an account
	 * it makes, and the queue passes over a held account. An Administrator's account is never invited
	 * and is not held.
	 *
	 * @param int $user_id The account.
	 */
	private static function hold_invitation( $user_id ) {
		$account = get_userdata( $user_id );

		if ( $account instanceof WP_User && ! in_array( WPCPM_Roles::ROLE_ADMIN, (array) $account->roles, true ) ) {
			update_user_meta( $user_id, WPCPM_Mentor_Provision::USER_INVITE_HELD, self::HELD_UNRECORDED );
		}
	}

	/**
	 * Make the mentor's record from the application: active since now, of this application and the
	 * account, its answers stored as the fill stores a mentor's (the name and the texts as typed, the
	 * address, the profile's address, the country and the hours as text, the languages and expertise as
	 * names, the answers and the sponsorship by the Mentors columns `WPCPM_Mentor_Airtable_Row::ANSWERS`
	 * names, non-empty ones only), and, for an application the import made, the Mentors row's ID it
	 * holds, trimmed, when it is a mentor key. A language that is on the forms' list by now is spelled
	 * as it is there; the application keeps what was typed.
	 *
	 * @param WP_Post $post    The application.
	 * @param string  $key     The new mentor key.
	 * @param int     $user_id The mentor's account.
	 * @param int     $actor   Who pressed, or 0 for the site.
	 * @return int|WP_Error What `WPCPM_Mentor_Records::insert()` answers.
	 */
	private static function make_record( WP_Post $post, $key, $user_id, $actor ) {
		$post_id = (int) $post->ID;
		$answers = WPCPM_Mentor_Application::fields_of( $post );
		$fields  = array(
			'key'         => (string) $key,
			'user_id'     => (int) $user_id,
			'state'       => WPCPM_Mentor_Records::ACTIVE,
			'since'       => time(),
			'application' => $post_id,
			'name'        => WPCPM_Typed_Text::mail_text( WPCPM_Mentor_Application::name_of( $post ) ),
			'email'       => WPCPM_Mentor_Application::email_of( $post ),
			'profile'     => WPCPM_Mentor_Application::profile_url( WPCPM_Mentor_Application::handle_of( $post ) ),
			'country'     => self::answer_text( $answers, 'country' ),
			'languages'   => WPCPM_Spoken_Languages::spelled( self::answer_names( $answers, 'languages' ) ),
			'expertise'   => self::answer_names( $answers, 'expertise' ),
			'hours'       => self::answer_text( $answers, 'hours' ),
			'answers'     => self::answer_columns( $answers, array( 'teacher', 'anything' ) ),
			'sponsorship' => self::answer_columns( $answers, array( 'sponsored', 'sponsor_company', 'wants_sponsor' ) ),
		);

		$imported = class_exists( 'WPCPM_People_Move' ) ? get_post_meta( $post_id, WPCPM_People_Move::META_IMPORTED, true ) : '';
		$imported = is_scalar( $imported ) ? trim( (string) $imported ) : '';

		if ( WPCPM_People_Keys::is_mentor_key( $imported ) ) {
			$fields['airtable'] = $imported;
		}

		return WPCPM_Mentor_Records::insert( $fields, $actor, $actor > 0 ? 'manager' : 'system', 'activation' );
	}

	/**
	 * Make the account's own record this application's mentor again: set back to active when it is not,
	 * and given this application when it names another.
	 *
	 * @param array $record  The record, as `WPCPM_Mentor_Records::get()` reads it.
	 * @param int   $post_id The application.
	 * @param int   $actor   Who pressed, or 0 for the site.
	 * @return int|WP_Error The record's post ID, or the store's refusal.
	 */
	private static function restore_record( array $record, $post_id, $actor ) {
		$ground = $actor > 0 ? 'manager' : 'system';

		if ( WPCPM_Mentor_Records::ACTIVE !== $record['state'] ) {
			$set = WPCPM_Mentor_Records::set_state(
				$record['key'],
				WPCPM_Mentor_Records::ACTIVE,
				array(
					'actor'  => $actor,
					'ground' => $ground,
				)
			);

			if ( is_wp_error( $set ) ) {
				return $set;
			}
		}

		if ( (int) $record['application'] !== (int) $post_id ) {
			$patched = WPCPM_Mentor_Records::patch( $record['post_id'], array( 'application' => (int) $post_id ), $actor, $ground );

			if ( is_wp_error( $patched ) ) {
				return $patched;
			}
		}

		return (int) $record['post_id'];
	}

	/**
	 * One answer as text, as typed: trimmed, '' for none.
	 *
	 * @param array  $answers The answers, as stored.
	 * @param string $key     The answer's key.
	 * @return string
	 */
	private static function answer_text( array $answers, $key ) {
		return isset( $answers[ $key ] ) && is_scalar( $answers[ $key ] ) ? WPCPM_Typed_Text::mail_text( trim( (string) $answers[ $key ] ) ) : '';
	}

	/**
	 * A list answer as its names, as typed, the empty ones left out.
	 *
	 * @param array  $answers The answers, as stored.
	 * @param string $key     The answer's key.
	 * @return string[]
	 */
	private static function answer_names( array $answers, $key ) {
		$names = array();

		foreach ( isset( $answers[ $key ] ) ? (array) $answers[ $key ] : array() as $item ) {
			if ( is_scalar( $item ) && '' !== trim( (string) $item ) ) {
				$names[] = WPCPM_Typed_Text::mail_text( trim( (string) $item ) );
			}
		}

		return $names;
	}

	/**
	 * Answers by the name of the Mentors column each is written to, the empty ones left out.
	 *
	 * @param array    $answers The answers, as stored.
	 * @param string[] $keys    The answers' keys, each one of `WPCPM_Mentor_Airtable_Row::ANSWERS`.
	 * @return array<string, string>
	 */
	private static function answer_columns( array $answers, array $keys ) {
		$columns = WPCPM_Mentors_Sync::fields();
		$out     = array();

		foreach ( $keys as $key ) {
			$column = isset( WPCPM_Mentor_Airtable_Row::ANSWERS[ $key ], $columns[ WPCPM_Mentor_Airtable_Row::ANSWERS[ $key ] ] ) ? (string) $columns[ WPCPM_Mentor_Airtable_Row::ANSWERS[ $key ] ] : '';
			$text   = self::answer_text( $answers, $key );

			if ( '' !== $column && '' !== $text ) {
				$out[ $column ] = $text;
			}
		}

		return $out;
	}

	/**
	 * What Write the Airtable row again says once the site keeps the mentors' record.
	 *
	 * @return string
	 */
	private static function no_row_owed() {
		return __( 'There is nothing to write: the mentor\'s record is on the site already.', 'wpcredits-program-manager' );
	}

	/**
	 * Whether the students' and mentors' record is frozen for the move. Asked only while the freeze is
	 * loaded, so a site or a suite without it activates as before.
	 *
	 * @return bool
	 */
	private static function frozen() {
		return class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds();
	}

	/**
	 * Whether the site keeps the students' and mentors' record (`WPCPM_People::on_site()`).
	 *
	 * @return bool
	 */
	private static function on_site() {
		return class_exists( 'WPCPM_People' ) && WPCPM_People::on_site();
	}

	/**
	 * What an activation that made a mentor says to an Administrator: why the invitation was held or is not
	 * in the queue, then why the Airtable row was not written; '' when neither.
	 *
	 * @param array  $filed    What `file_activated()` answered: its `held` and `unqueued`.
	 * @param string $other_by For `record`, how the other account answered for the applicant: `email`,
	 *                         `login` or `profile`.
	 * @param string $error    Why the Airtable row was not written, or ''.
	 * @return string
	 */
	private static function activated_sentence( array $filed, $other_by, $error ) {
		$held      = $filed['held'];
		$sentences = array();

		if ( 'login' === $held ) {
			$sentences[] = __( 'Made a mentor, but the invitation is held: the account was matched by its username alone. Confirm it is the same person, then press Send invite or Resend invite for them under Mentors.', 'wpcredits-program-manager' );
		} elseif ( 'record' === $held && 'login' === $other_by ) {
			$sentences[] = __( 'Made a mentor, but the invitation is held: another account is named after the applicant\'s WordPress.org username. Confirm which account is the person\'s, then press Send invite or Resend invite for them under Mentors.', 'wpcredits-program-manager' );
		} elseif ( 'record' === $held && 'profile' === $other_by ) {
			$sentences[] = __( 'Made a mentor, but the invitation is held: another account holds the applicant\'s WordPress.org profile. Confirm which account is the person\'s, then press Send invite or Resend invite for them under Mentors.', 'wpcredits-program-manager' );
		} elseif ( 'record' === $held ) {
			$sentences[] = __( 'Made a mentor, but the invitation is held: another account holds the applicant\'s address. Confirm which account is the person\'s, then press Send invite or Resend invite for them under Mentors.', 'wpcredits-program-manager' );
		} elseif ( $filed['unqueued'] ) {
			$sentences[] = __( 'The invitation could not be queued: the queue was busy. Press Send invite or Resend invite for them under Mentors.', 'wpcredits-program-manager' );
		}

		if ( '' !== $error && array() === $sentences ) {
			/* translators: %s: Airtable's words, or the site's, for why the Mentors row was not written. */
			$sentences[] = sprintf( __( 'Made a mentor, but the Airtable row was not written: %s', 'wpcredits-program-manager' ), $error );
		} elseif ( '' !== $error ) {
			/* translators: %s: Airtable's words, or the site's, for why the Mentors row was not written. */
			$sentences[] = sprintf( __( 'The Airtable row was not written: %s', 'wpcredits-program-manager' ), $error );
		}

		return implode( ' ', $sentences );
	}

	/**
	 * What the history says when the account linked to the Mentors row that holds the address is not
	 * the account `find_account()` named for the applicant: how that other account answered (by the
	 * address, the username or the stored profile), then what became of the record holder.
	 *
	 * @param WP_User $other    The account `find_account()` named.
	 * @param string  $other_by How it named it: `email`, `login` or `profile`.
	 * @param WP_User $holder   The account linked to the row by its record id.
	 * @param bool    $already  Whether the holder is a mentor on this site already, and so was made
	 *                          nothing.
	 * @return string[] Two sentences.
	 */
	private static function other_account_notes( WP_User $other, $other_by, WP_User $holder, $already ) {
		if ( 'login' === $other_by ) {
			/* translators: %s: the username of another account on the site. */
			$first = sprintf( __( 'Another account, "%s", is named after the applicant\'s WordPress.org username.', 'wpcredits-program-manager' ), $other->user_login );
		} elseif ( 'profile' === $other_by ) {
			/* translators: %s: the username of another account on the site. */
			$first = sprintf( __( 'Another account, "%s", holds the applicant\'s WordPress.org profile.', 'wpcredits-program-manager' ), $other->user_login );
		} else {
			/* translators: %s: the username of another account on the site. */
			$first = sprintf( __( 'Another account, "%s", holds the applicant\'s address.', 'wpcredits-program-manager' ), $other->user_login );
		}

		if ( $already ) {
			/* translators: %s: the username of the account linked to the Mentors row that holds the applicant's address. */
			$second = sprintf( __( 'The account linked to the Mentors row with the applicant\'s address, "%s", is a mentor on this site already.', 'wpcredits-program-manager' ), $holder->user_login );
		} else {
			/* translators: %s: the username of the account linked to the Mentors row that holds the applicant's address. */
			$second = sprintf( __( 'The account linked to the Mentors row with the applicant\'s address, "%s", was made a mentor.', 'wpcredits-program-manager' ), $holder->user_login );
		}

		return array( $first, $second );
	}

	/**
	 * File a current mentor's application as already a mentor: nothing is sent, written or told to
	 * Slack (owner item 4).
	 *
	 * @param int      $post_id The application.
	 * @param WP_User  $user    The mentor's account.
	 * @param string   $record  Its record id.
	 * @param string   $how     How it was found.
	 * @param int      $actor   Who pressed, or 0.
	 * @param string[] $notes   The press's note first, then what the lookup noticed.
	 * @return array As `activate()` answers.
	 */
	private static function file_already_mentor( $post_id, WP_User $user, $record, $how, $actor, array $notes ) {
		if ( ( ! isset( $notes[0] ) || '' === trim( (string) $notes[0] ) ) && self::on_site() ) {
			$notes[0] = __( 'A mentor on this site already: nothing was sent, and nothing was changed.', 'wpcredits-program-manager' );
		} elseif ( ! isset( $notes[0] ) || '' === trim( (string) $notes[0] ) ) {
			$notes[0] = __( 'A mentor on this site already: nothing was sent, and nothing was written to Airtable.', 'wpcredits-program-manager' );
		}

		update_post_meta( $post_id, WPCPM_Mentor_Application::META_USER, (int) $user->ID );
		update_post_meta( $post_id, WPCPM_Mentor_Application::META_ACTIVATED_AT, time() );
		update_post_meta( $post_id, WPCPM_Mentor_Application::META_LINKED_BY, $how );
		delete_post_meta( $post_id, WPCPM_Mentor_Application::META_PROBLEM );
		self::keep_row(
			$post_id,
			array(
				'state'  => 'already',
				'record' => $record,
			)
		);

		WPCPM_Mentor_Application::decide( $post_id, WPCPM_Mentor_Application::STATE_ACTIVE, WPCPM_Mentor_Application::EVENT_ALREADY_MENTOR, $actor, self::joined( $notes ) );

		return self::answer( 'already-mentor', array( 'user_id' => (int) $user->ID ) );
	}

	/**
	 * The account linked, by its record id, to the one Mentors row that holds an address.
	 *
	 * A search that fails, or that finds no row or two, finds nobody: the write searches again and
	 * says what it found.
	 *
	 * @param string         $email    The applicant's address.
	 * @param WPCPM_Airtable $airtable The client.
	 * @return array|null `user` (WP_User) and `record`, or null.
	 */
	private static function holder_by_address( $email, WPCPM_Airtable $airtable ) {
		if ( '' === (string) $email ) {
			return null;
		}

		$rows = WPCPM_Mentor_Airtable_Row::find_by_email( $email, $airtable );

		if ( is_wp_error( $rows ) || 1 !== count( $rows ) ) {
			return null;
		}

		$holder = WPCPM_Mentor_Provision::find_by_record_id( $rows[0] );

		return $holder instanceof WP_User ? array(
			'user'   => $holder,
			'record' => (string) $rows[0],
		) : null;
	}

	/*
	 * The Mentors row
	 * --------------------------------------------------------------------
	 */

	/**
	 * Write the Airtable row again: for an active application whose row is still to be written.
	 *
	 * Under the application's lock. An account that holds a record id now, where the activation was to
	 * create one, was linked meanwhile, by the mentors sync or by hand, and nothing is written; an
	 * account that is gone has nothing written for it. Otherwise the row is written as the activation
	 * writes it, whose write searches the table by the address before it creates anything, so a row a
	 * request that died had made is found, not made twice.
	 *
	 * While the record is frozen for the move it does nothing, before anything is read and before the
	 * lock: `frozen`, worded by the freeze's line. In site mode an activation keeps no row to write
	 * (`keep_row()` with the state `site`), so this answers `not-needed`.
	 *
	 * @param int $post_id The application.
	 * @param int $actor   Who pressed.
	 * @return array `outcome` (`written`, `refused`, `not-needed`, `gone` for an account that no
	 *               longer exists, `busy`, `not-active`, `frozen` or `unknown`) and `message`, a
	 *               sentence for an Administrator.
	 */
	public static function retry_airtable( $post_id, $actor ) {
		if ( self::frozen() ) {
			return self::retry_answer( 'frozen', WPCPM_People_Freeze::card_line() );
		}

		$post = WPCPM_Mentor_Application::application( $post_id );

		if ( null === $post ) {
			return self::retry_answer( 'unknown' );
		}

		$lock  = WPCPM_Mentor_Application::lock_name( (int) $post->ID );
		$token = WPCPM_Lock::take( $lock, WPCPM_Mentor_Application::LOCK_TTL );

		if ( '' === $token ) {
			return self::retry_answer( 'busy' );
		}

		try {
			return self::retry_held( $post, absint( $actor ) );
		} finally {
			WPCPM_Lock::release( $lock, $token );
		}
	}

	/**
	 * Write the Airtable row again, with the application's lock held.
	 *
	 * @param WP_Post $post  The application.
	 * @param int     $actor Who pressed.
	 * @return array As `retry_airtable()` answers.
	 */
	private static function retry_held( WP_Post $post, $actor ) {
		$post_id = (int) $post->ID;

		WPCPM_Mentor_Application::forget_cached( $post_id );

		if ( WPCPM_Mentor_Application::STATE_ACTIVE !== WPCPM_Mentor_Application::state_of( $post ) ) {
			return self::retry_answer( 'not-active' );
		}

		// The site keeps the mentors' record: no row is owed, whatever an activation before the switch kept.
		if ( self::on_site() ) {
			return self::retry_answer( 'not-needed', self::no_row_owed() );
		}

		if ( ! WPCPM_Mentor_Application::row_unwritten( $post ) ) {
			return self::retry_answer( 'not-needed' );
		}

		$kept    = WPCPM_Mentor_Application::airtable_of( $post );
		$user_id = WPCPM_Mentor_Application::user_of( $post );

		wp_cache_delete( $user_id, 'user_meta' );

		if ( ! get_userdata( $user_id ) instanceof WP_User ) {
			self::settle_as( $post_id, 'gone', '', $actor );

			return self::retry_answer( 'gone', self::gone_note() );
		}

		$record = trim( (string) get_user_meta( $user_id, WPCPM_Mentors_Sync::META_RECORD_ID, true ) );

		if ( 'create' === $kept['how'] && '' !== $record ) {
			// Stamped before the wait ends, as a write is: a sync run that read the table before this
			// record was linked must not revoke the account in the moment it stops waiting.
			update_user_meta( $user_id, WPCPM_Mentor_Provision::USER_ACTIVATED_AT, time() );
			delete_user_meta( $user_id, WPCPM_Mentor_Provision::USER_ROW_PENDING );
			self::settle_as( $post_id, 'found', $record, $actor, __( 'The account already holds its Airtable record; nothing was written.', 'wpcredits-program-manager' ) );

			return self::retry_answer( 'not-needed', __( 'Nothing was written: the mentor\'s account holds its Airtable record already.', 'wpcredits-program-manager' ) );
		}

		$row = self::write_row( $post, $record, $user_id, $actor, WPCPM_Settings::is_connected() ? new WPCPM_Airtable() : null );

		if ( $row['ok'] ) {
			return self::retry_answer( 'written' );
		}

		return self::retry_answer(
			'refused',
			sprintf(
				/* translators: %s: Airtable's words, or the site's, for why the Mentors row was not written. */
				__( 'The Airtable row was not written: %s', 'wpcredits-program-manager' ),
				$row['error']
			)
		);
	}

	/**
	 * Write the application's Mentors row and keep what became of it: on the account, the record id
	 * (a new or adopted one replacing a stale one), a fresh `USER_ACTIVATED_AT` and then the end of its
	 * wait; on the application, the row's state and a line in the history.
	 *
	 * @param WP_Post             $post     The application.
	 * @param string              $record   The account's own Mentors row, or ''.
	 * @param int                 $user_id  The mentor's account.
	 * @param int                 $actor    Who pressed, or 0.
	 * @param WPCPM_Airtable|null $airtable The client, or null when Airtable is not connected, which
	 *                                      asks nothing of it.
	 * @return array `ok`, `how`, `record` and `error`, as the row's `write()` answers them.
	 */
	private static function write_row( WP_Post $post, $record, $user_id, $actor, $airtable ) {
		$post_id = (int) $post->ID;
		$kept    = WPCPM_Mentor_Application::airtable_of( $post );
		$how     = isset( $kept['how'] ) ? $kept['how'] : '';

		if ( $airtable instanceof WPCPM_Airtable ) {
			$row = WPCPM_Mentor_Airtable_Row::write( $post, $record, $user_id, $airtable );
		} else {
			$row = array(
				'ok'       => false,
				'how'      => '',
				'record'   => '',
				'error'    => __( 'Airtable is not connected.', 'wpcredits-program-manager' ),
				'left_out' => array(),
			);
		}

		$left_out = isset( $row['left_out'] ) && is_array( $row['left_out'] ) ? $row['left_out'] : array();

		if ( ! empty( $row['ok'] ) ) {
			update_user_meta( (int) $user_id, WPCPM_Mentors_Sync::META_RECORD_ID, (string) $row['record'] );
			// The record is this account's now, so a match waiting for it under Needs confirming is not
			// another account's to confirm (1.123.58).
			WPCPM_Mentor_Provision::forget_unconfirmed( (string) $row['record'] );
			// Stamped now, before the wait ends: a mentors sync run that started before this write read
			// the table without this row, or with its Status not yet set back, and its revoke passes by
			// an account stamped at or after its start. Stamped at the activation alone, a row written
			// again later, or a run that started between the activation and its own write, would leave
			// the account neither waiting nor stamped inside the run, and the run would revoke it.
			update_user_meta( (int) $user_id, WPCPM_Mentor_Provision::USER_ACTIVATED_AT, time() );
			delete_user_meta( (int) $user_id, WPCPM_Mentor_Provision::USER_ROW_PENDING );

			self::keep_row(
				$post_id,
				array(
					'state'    => (string) $row['how'],
					'how'      => $how,
					'record'   => (string) $row['record'],
					'left_out' => $left_out,
				)
			);
			WPCPM_Mentor_Application::add_event( $post_id, WPCPM_Mentor_Application::EVENT_AIRTABLE_WRITTEN, $actor, WPCPM_Mentor_Airtable_Row::left_out_sentence( $left_out ) );

			return $row;
		}

		self::keep_row(
			$post_id,
			array(
				'state'    => 'refused',
				'how'      => $how,
				'record'   => isset( $kept['record'] ) ? $kept['record'] : '',
				'error'    => (string) $row['error'],
				'left_out' => $left_out,
			)
		);
		WPCPM_Mentor_Application::add_event( $post_id, WPCPM_Mentor_Application::EVENT_AIRTABLE_REFUSED, $actor, (string) $row['error'] );

		return $row;
	}

	/*
	 * Settling
	 * --------------------------------------------------------------------
	 */

	/**
	 * Settle an application whose Mentors row is still to be written, once nothing more is to be
	 * written for it: its account holds a record id and waits for no row, linked by the mentors sync
	 * or by hand (`found`), or its account no longer exists (`gone`). Each is its own event, so the
	 * history never says the site wrote a row it did not.
	 *
	 * The conditions are read without the lock first, so a list that reads every activated row takes
	 * no lock for a row with nothing to settle; a row that has is settled under the application's lock
	 * and read again under it, and one whose lock another request holds is left, as `lapse()` leaves
	 * one.
	 *
	 * @param WP_Post $post The application.
	 * @return bool Whether it settled.
	 */
	public static function settle( WP_Post $post ) {
		if ( '' === self::settles_as( $post ) ) {
			return false;
		}

		$post_id = (int) $post->ID;
		$lock    = WPCPM_Mentor_Application::lock_name( $post_id );
		$token   = WPCPM_Lock::take( $lock, WPCPM_Mentor_Application::LOCK_TTL );

		if ( '' === $token ) {
			return false;
		}

		try {
			WPCPM_Mentor_Application::forget_cached( $post_id );
			wp_cache_delete( WPCPM_Mentor_Application::user_of( $post ), 'user_meta' );

			$as = self::settles_as( $post );

			if ( 'gone' === $as ) {
				self::settle_as( $post_id, 'gone', '', 0 );

				return true;
			}

			if ( 'found' === $as ) {
				self::settle_as( $post_id, 'found', trim( (string) get_user_meta( WPCPM_Mentor_Application::user_of( $post ), WPCPM_Mentors_Sync::META_RECORD_ID, true ) ), 0 );

				return true;
			}

			return false;
		} finally {
			WPCPM_Lock::release( $lock, $token );
		}
	}

	/**
	 * Settle every active application that has something to settle.
	 *
	 * @return int How many settled.
	 */
	public static function settle_all() {
		$settled = 0;

		foreach ( WPCPM_Mentor_Application::applications( array( WPCPM_Mentor_Application::STATE_ACTIVE ) ) as $post ) {
			if ( self::settle( $post ) ) {
				++$settled;
			}
		}

		return $settled;
	}

	/**
	 * How an application would settle, read as it stands.
	 *
	 * @param WP_Post $post The application.
	 * @return string `found`, `gone`, or '' when it has nothing to settle.
	 */
	private static function settles_as( WP_Post $post ) {
		if ( WPCPM_Mentor_Application::STATE_ACTIVE !== WPCPM_Mentor_Application::state_of( $post ) || ! WPCPM_Mentor_Application::row_unwritten( $post ) ) {
			return '';
		}

		$user_id = WPCPM_Mentor_Application::user_of( $post );

		if ( ! get_userdata( $user_id ) instanceof WP_User ) {
			return 'gone';
		}

		if ( '' !== (string) get_user_meta( $user_id, WPCPM_Mentor_Provision::USER_ROW_PENDING, true ) ) {
			return '';
		}

		return '' !== trim( (string) get_user_meta( $user_id, WPCPM_Mentors_Sync::META_RECORD_ID, true ) ) ? 'found' : '';
	}

	/**
	 * Keep a settled row, with its own event.
	 *
	 * @param int    $post_id The application.
	 * @param string $state   `found` or `gone`.
	 * @param string $record  The record the account holds, for `found`.
	 * @param int    $actor   Who pressed, or 0 for the site.
	 * @param string $note    The event's note, or '' for the state's own.
	 */
	private static function settle_as( $post_id, $state, $record, $actor, $note = '' ) {
		$post = get_post( (int) $post_id );
		$kept = $post instanceof WP_Post ? WPCPM_Mentor_Application::airtable_of( $post ) : array();

		self::keep_row(
			(int) $post_id,
			array(
				'state'  => $state,
				'how'    => isset( $kept['how'] ) ? $kept['how'] : '',
				'record' => (string) $record,
			)
		);

		if ( '' === $note ) {
			$note = 'gone' === $state ? self::gone_note() : __( 'Linked by the mentors sync or by hand; nothing was written from here.', 'wpcredits-program-manager' );
		}

		WPCPM_Mentor_Application::add_event( (int) $post_id, WPCPM_Mentor_Application::EVENT_AIRTABLE_SETTLED, $actor, $note );
	}

	/**
	 * What the history says of an application whose account is gone.
	 *
	 * @return string
	 */
	private static function gone_note() {
		return __( 'The account made for this mentor no longer exists; nothing more is written for it.', 'wpcredits-program-manager' );
	}

	/*
	 * The lists
	 * --------------------------------------------------------------------
	 */

	/**
	 * The active applications whose Mentors row is still to be written and whose account still waits
	 * for it (the mentors sync clears the wait once it links the account to an Active row), oldest
	 * first, the ID ascending on a tie. It may settle rows as it reads them, as a screen draws them.
	 *
	 * @return WP_Post[]
	 */
	public static function unwritten() {
		$waiting = array();

		foreach ( WPCPM_Mentor_Application::applications( array( WPCPM_Mentor_Application::STATE_ACTIVE ) ) as $post ) {
			self::settle( $post );

			if ( self::is_unwritten( $post ) ) {
				$waiting[] = $post;
			}
		}

		return self::by_activation( $waiting, SORT_ASC );
	}

	/**
	 * How many active applications wait for their Mentors row. It may settle rows as it counts them.
	 *
	 * @return int
	 */
	public static function unwritten_count() {
		return count( self::unwritten() );
	}

	/**
	 * The Made a mentor list: every application still waiting for its Mentors row first, oldest first,
	 * then the other active applications, the newest made a mentor first, the ID descending on a
	 * tie; at most `$limit`. It may settle rows as it reads them, as a screen draws them.
	 *
	 * @param int $limit Most rows to answer; one at least.
	 * @return WP_Post[]
	 */
	public static function activated_posts( $limit ) {
		// The site keeps the mentors' record: no row waits for an Airtable write, so the newest come first.
		if ( self::on_site() ) {
			return array_slice( self::by_activation( WPCPM_Mentor_Application::applications( array( WPCPM_Mentor_Application::STATE_ACTIVE ) ), SORT_DESC ), 0, max( 1, (int) $limit ) );
		}

		$waiting = array();
		$rest    = array();

		foreach ( WPCPM_Mentor_Application::applications( array( WPCPM_Mentor_Application::STATE_ACTIVE ) ) as $post ) {
			self::settle( $post );

			if ( self::is_unwritten( $post ) ) {
				$waiting[] = $post;
			} else {
				$rest[] = $post;
			}
		}

		return array_slice( array_merge( self::by_activation( $waiting, SORT_ASC ), self::by_activation( $rest, SORT_DESC ) ), 0, max( 1, (int) $limit ) );
	}

	/**
	 * Whether an active application waits for its Mentors row: its row still to be written, and its
	 * account waiting for it.
	 *
	 * @param WP_Post $post The application.
	 * @return bool
	 */
	private static function is_unwritten( WP_Post $post ) {
		if ( ! WPCPM_Mentor_Application::row_unwritten( $post ) ) {
			return false;
		}

		$user_id = WPCPM_Mentor_Application::user_of( $post );

		return get_userdata( $user_id ) instanceof WP_User && '' !== (string) get_user_meta( $user_id, WPCPM_Mentor_Provision::USER_ROW_PENDING, true );
	}

	/**
	 * Applications in the order they were made mentors, the ID breaking a tie in the same direction:
	 * with `array_multisort()`, since `usort()` keeps equal rows in place only from PHP 8.0.
	 *
	 * @param WP_Post[] $posts     The applications.
	 * @param int       $direction `SORT_ASC` or `SORT_DESC`.
	 * @return WP_Post[]
	 */
	private static function by_activation( array $posts, $direction ) {
		if ( array() === $posts ) {
			return array();
		}

		$at  = array();
		$ids = array();

		foreach ( $posts as $post ) {
			$at[]  = (int) get_post_meta( (int) $post->ID, WPCPM_Mentor_Application::META_ACTIVATED_AT, true );
			$ids[] = (int) $post->ID;
		}

		array_multisort( $at, $direction, SORT_NUMERIC, $ids, $direction, SORT_NUMERIC, $posts );

		return $posts;
	}

	/*
	 * The answers
	 * --------------------------------------------------------------------
	 */

	/**
	 * Keep what became of an application's Mentors row, every key there, stamped now.
	 *
	 * @param int   $post_id The application.
	 * @param array $row     `state` and what else is known of it.
	 */
	private static function keep_row( $post_id, array $row ) {
		update_post_meta(
			(int) $post_id,
			WPCPM_Mentor_Application::META_AIRTABLE,
			// Slashed, as post meta unslashes what it is handed and Airtable's words may hold a backslash.
			wp_slash(
				array_merge(
					array(
						'state'    => '',
						'how'      => '',
						'record'   => '',
						'error'    => '',
						'left_out' => array(),
					),
					$row,
					array( 'at' => time() )
				)
			)
		);
	}

	/**
	 * The notes of an event, joined by a space, the empty ones left out.
	 *
	 * @param string[] $notes The notes.
	 * @return string
	 */
	private static function joined( array $notes ) {
		return implode( ' ', array_filter( array_map( 'trim', array_map( 'strval', $notes ) ), 'strlen' ) );
	}

	/**
	 * What `activate()` answers, its sentence filled in for every outcome but `activated`.
	 *
	 * @param string $outcome The outcome.
	 * @param array  $more    What else it answers.
	 * @return array
	 */
	private static function answer( $outcome, array $more = array() ) {
		$answer = array_merge(
			array(
				'outcome'  => $outcome,
				'user_id'  => 0,
				'airtable' => '',
				'invited'  => false,
				'held'     => '',
				'unqueued' => false,
				'linked'   => false,
				'message'  => '',
			),
			$more
		);

		if ( '' === $answer['message'] ) {
			$answer['message'] = self::sentence( $outcome );
		}

		return $answer;
	}

	/**
	 * The sentence of an outcome of `activate()`, for an Administrator: '' for `activated`.
	 *
	 * @param string $outcome The outcome.
	 * @return string
	 */
	private static function sentence( $outcome ) {
		switch ( $outcome ) {
			case 'unknown':
				return __( 'There is no such mentor application.', 'wpcredits-program-manager' );

			case 'off':
				return __( 'Nothing was done: Make mentors from applications is off, in Settings under Mentor applications.', 'wpcredits-program-manager' );

			case 'busy':
				return __( 'Another request is making this applicant a mentor at this moment, so nothing was done.', 'wpcredits-program-manager' );

			case 'not-selected':
				return __( 'This application is not selected, so it was not made a mentor.', 'wpcredits-program-manager' );

			case 'already':
				return __( 'This application was made a mentor already, so nothing was changed.', 'wpcredits-program-manager' );

			case 'already-mentor':
				if ( self::on_site() ) {
					return __( 'The applicant is a mentor on this site already: the application is filed as already a mentor, and nothing was sent or changed.', 'wpcredits-program-manager' );
				}

				return __( 'The applicant is a mentor on this site already: the application is filed as already a mentor, and nothing was sent or written to Airtable.', 'wpcredits-program-manager' );

			case 'no-account':
				return __( 'The account could not be made, so the application stays selected.', 'wpcredits-program-manager' );
		}

		return '';
	}

	/**
	 * What `retry_airtable()` answers.
	 *
	 * @param string $outcome The outcome.
	 * @param string $message Its sentence, or '' for the outcome's own.
	 * @return array
	 */
	private static function retry_answer( $outcome, $message = '' ) {
		if ( '' === $message ) {
			switch ( $outcome ) {
				case 'unknown':
					$message = __( 'There is no such mentor application.', 'wpcredits-program-manager' );
					break;

				case 'busy':
					$message = __( 'Another request is working on this application at this moment, so nothing was done.', 'wpcredits-program-manager' );
					break;

				case 'not-active':
					$message = __( 'Only an application that was made a mentor has an Airtable row to write, and this one was not.', 'wpcredits-program-manager' );
					break;

				case 'not-needed':
					$message = __( 'Nothing was written: the mentor\'s Airtable row needs nothing more.', 'wpcredits-program-manager' );
					break;

				case 'gone':
					$message = self::gone_note();
					break;

				case 'written':
					$message = __( 'The Airtable row is written, and the mentor\'s account holds its record.', 'wpcredits-program-manager' );
					break;
			}
		}

		return array(
			'outcome' => $outcome,
			'message' => $message,
		);
	}
}
