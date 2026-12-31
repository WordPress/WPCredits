<?php
/**
 * One action for several students at once.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The students' `WPCPM_Bulk`: what the bar over the Students list offers (1.123.140), the actions of a student's own page,
 * for the students of a page of the list or for everybody its filters leave.
 *
 * Each student is done by the code of their own page (`WPCPM_Enrollment_Card::perform()`): the same rules, the same emails, a
 * row of their own in the history. An email cannot be taken back, so there is no Undo: Resume, Back to the track and Reopen
 * are actions of the same bar. The screens are `WPCPM_Students_Bulk_View`'s.
 */
final class WPCPM_Students_Bulk extends WPCPM_Bulk {

	/** The three kinds of actions, each on a line of its own in the bar. */
	const ENROLLMENT = 'enrollment';
	const EMAIL      = 'email';
	const LEAVING    = 'leaving';

	/** The name an Administrator's draft is kept under, and the lock a press takes it under. */
	const KEPT = 'students-bulk';
	const LOCK = 'wpcpm_students_bulk_lock_';

	/**
	 * Every action, in the order the bar draws them.
	 *
	 * @return array<string, array{label: string, kind: string, group: string}>
	 */
	public static function actions(): array {
		$words = WPCPM_Enrollment_Card::decision_words() + array(
			self::INVITE => array( WPCPM_Invites::button( false ), 'secondary' ),
			self::RESEND => array( WPCPM_Invites::button( true ), 'secondary' ),
		);
		$out   = array();

		foreach ( array(
			self::ENROLLMENT => array( 'enroll', 'graduate', 'pending', 'back', 'pause', 'resume', 'reopen' ),
			self::EMAIL      => array( self::INVITE, self::RESEND, 'welcome' ),
			self::LEAVING    => array( 'drop_out', 'not_continuing', 'failed', 'spam' ),
		) as $group => $actions ) {
			foreach ( $actions as $action ) {
				$out[ $action ] = array(
					'label' => $words[ $action ][0],
					// None is the one to press first, so none is filled.
					'kind'  => 'danger' === $words[ $action ][1] ? 'danger' : 'secondary',
					'group' => $group,
				);
			}
		}

		return $out;
	}

	/**
	 * What a row of the list can be selected for, read from the row alone. A press may still leave a student out:
	 * `sorted()` reads the enrollment itself.
	 *
	 * @param string $state    The enrollment's state.
	 * @param bool   $welcomed Whether the welcome email went already.
	 * @param array  $fact     The account's invitation (`WPCPM_Invites::facts()`); empty for no account.
	 * @return string[] Actions.
	 */
	public static function can( string $state, bool $welcomed, array $fact ): array {
		$can = array_values( array_diff( WPCPM_Enrollment_Card::for_state( $state ), $welcomed ? array( 'welcome' ) : array() ) );

		foreach ( array( self::INVITE, self::RESEND ) as $action ) {
			if ( '' === self::uninvitable( $action, $fact ) ) {
				$can[] = $action;
			}
		}

		return $can;
	}

	/**
	 * Whether a student in a state can be selected at all, read from the state alone.
	 *
	 * @param string $state The enrollment's state.
	 * @return bool
	 */
	public static function takes( string $state ): bool {
		return array() !== WPCPM_Enrollment_Card::for_state( $state );
	}

	/**
	 * The enrollments of some keys as they are now, by key.
	 *
	 * @param string[] $keys The keys.
	 * @return array[]
	 */
	protected static function records( array $keys ): array {
		return array_column( WPCPM_People::enrollments( $keys ), null, 'key' );
	}

	/**
	 * With the history of those who wait for a decision: whose choice the track of each is, is read from it.
	 *
	 * @param array[] $records The enrollments, by key.
	 * @return array[]
	 */
	protected static function made_ready( array $records ): array {
		return WPCPM_Institution_Student_Track::with_history( $records );
	}

	/**
	 * The button that brings an enrollment back to where an action fits it: Resume for a paused one, Back to the track for
	 * one pending graduation. None when the action asks for the state the enrollment has.
	 *
	 * @param string $action A decision's key.
	 * @param array  $record The enrollment.
	 * @return string The button's words; '' for none.
	 */
	private static function first_step( string $action, array $record ): string {
		$state = (string) $record['state'];

		if ( 'welcome' === $action || WPCPM_Enrollment_Card::after( $action, $record ) === $state ) {
			return '';
		}

		foreach ( array( 'resume', 'back' ) as $first ) {
			$fits = in_array( $first, WPCPM_Enrollment_Card::for_state( $state ), true );

			if ( $fits && in_array( $action, WPCPM_Enrollment_Card::for_state( WPCPM_Enrollment_Card::after( $first, $record ) ), true ) ) {
				return self::actions()[ $first ]['label'];
			}
		}

		return '';
	}

	/**
	 * Why an action does not fit an enrollment; '' when it does.
	 *
	 * @param string $action The action.
	 * @param array  $record The enrollment.
	 * @param array  $fact   The account's invitation when the action is one; else empty.
	 * @return string A sentence with `NAMES` where the students' names go.
	 */
	protected static function unfit( string $action, array $record, array $fact ): string {
		if ( self::invites( $action ) ) {
			return self::uninvitable( $action, $fact );
		}

		$state = (string) $record['state'];

		if ( in_array( $action, WPCPM_Enrollment_Card::offers( $record ), true ) ) {
			if ( 'reopen' === $action && WPCPM_Enrollment_Card::track_gone( $record ) ) {
				/* translators: %s: students' names, with commas. */
				return __( 'Their track has to be on the live site first. Publish it in the Track Builder, then reopen them: %s.', 'wpcredits-program-manager' );
			}

			return 'enroll' === $action && ! WPCPM_Enrollment_Card::track_ready( $record )
				/* translators: %s: students' names, with commas. */
				? __( 'No track chosen yet. Press the name in the list to choose one and enroll them there: %s.', 'wpcredits-program-manager' )
				: '';
		}

		if ( ! in_array( $action, WPCPM_Enrollment_Card::for_state( $state ), true ) ) {
			$first = self::first_step( $action, $record );
			$why   = sprintf(
				/* translators: %1$s: a state, as "Paused", %2$s: the names of the students in it, with commas. */
				__( '%1$s now, so this does not fit: %2$s.', 'wpcredits-program-manager' ),
				WPCPM_Enrollment_States::words( $state ),
				self::NAMES
			);

			/* translators: %s: a button over the list, as "Resume". "Them" are the students just named. */
			return '' === $first ? $why : $why . ' ' . sprintf( __( 'Press %s for them first.', 'wpcredits-program-manager' ), $first );
		}

		if ( 'welcome' === $action ) {
			/* translators: %s: students' names, with commas. */
			return __( 'They have had the welcome email already: %s.', 'wpcredits-program-manager' );
		}

		return 'reopen' === $action
			/* translators: %s: students' names, with commas. */
			? __( 'They have another enrollment that is current, so this one stays closed: %s.', 'wpcredits-program-manager' )
			/* translators: %s: students' names, with commas. */
			: __( 'This does not fit them now: %s.', 'wpcredits-program-manager' );
	}

	/**
	 * Why an account is not sent an invitation; '' when it can be.
	 *
	 * @param string $action `INVITE` or `RESEND`.
	 * @param array  $fact   One of `WPCPM_Invites::facts()`; empty for no account.
	 * @return string A sentence with `NAMES` where the students' names go.
	 */
	private static function uninvitable( string $action, array $fact ): string {
		if ( array() === $fact || ! in_array( WPCPM_Roles::ROLE_STUDENT, (array) $fact['user']->roles, true ) ) {
			/* translators: %s: students' names, with commas. */
			return __( 'No student account, so there is nobody to invite: %s.', 'wpcredits-program-manager' );
		}

		return self::not_now( $action, $fact );
	}

	/**
	 * A student as a sentence names them.
	 *
	 * @param array $record The enrollment.
	 * @return string
	 */
	public static function name_of( array $record ): string {
		$name = is_scalar( $record['name'] ) ? trim( (string) $record['name'] ) : '';

		return '' !== $name ? $name : (string) $record['key'];
	}

	/**
	 * The names of some students, as the record has them: no key where a name is missing, so that this sentence of the page
	 * stays as it was before the lists shared their code.
	 *
	 * @param string[] $keys Their keys.
	 * @return string[]
	 */
	public static function names( array $keys ): array {
		return array_column( self::records( $keys ), 'name' );
	}

	/**
	 * The words for a press nothing came of.
	 *
	 * @return array<string, string>
	 */
	protected static function refusals(): array {
		return array(
			'action' => __( 'Press one of the buttons of the bar.', 'wpcredits-program-manager' ),
			/* translators: 1: how many students were selected, 2: the most one action takes. */
			'many'   => __( 'You selected %1$s students, and %2$s is the most at once. Narrow the list first, for example by institution.', 'wpcredits-program-manager' ),
			'none'   => __( 'Select at least one student first.', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * The mail's queue for the students' invitations.
	 *
	 * @param int[] $ids   The accounts.
	 * @param bool  $again Whether they are second ones.
	 * @return array The outcome and its detail.
	 */
	protected static function queue( array $ids, bool $again ): array {
		wpcpm_load_accounts_tables();

		return WPCPM_Students_Table::queue_ticked( $ids, $again );
	}

	/**
	 * Change several enrollments, and rebuild the shared views once.
	 *
	 * @param callable $work The work.
	 * @return array What it answered.
	 */
	protected static function together( callable $work ): array {
		return WPCPM_People_Views::batch( $work );
	}

	/**
	 * To enroll, the page to check shows each student's track, and the press enrolls them in it.
	 *
	 * @param string $action The action.
	 * @param array  $record The enrollment.
	 * @return string
	 */
	protected static function decided_on( string $action, array $record ): string {
		return 'enroll' === $action ? ' ' . trim( (string) $record['track'] ) : '';
	}

	/**
	 * Carry out a decision for one student, as their own page does.
	 *
	 * @param string                $action The action.
	 * @param array                 $record The enrollment.
	 * @param array<string, string> $typed  What the page for several posted.
	 * @param int                   $actor  The Administrator.
	 * @return array As `WPCPM_Bulk::one()` says; `done` holds name, state, mailed, and on: the day of a graduation to come.
	 */
	protected static function one( string $action, array $record, array $typed, int $actor ): array {
		$done = WPCPM_Enrollment_Card::perform( $action, $record, self::typed_for( $action, $typed, $record ), $actor, (string) $record['state'] );

		if ( array() !== $done['fields'] ) {
			return array( 'problems' => $done['fields'] );
		}

		if ( null !== $done['refused'] ) {
			return array( 'refused' => 'wpcpm_move_changed' === $done['refused']->get_error_code() ? self::changed() : WPCPM_Enrollment_Card::refusal_words( $done['refused'] ) );
		}

		if ( ! in_array( $done['said'][0], array( 'success', 'warning' ), true ) ) {
			// Not done, or done already by somebody else a moment ago, as a welcome email that went meanwhile.
			return array( 'refused' => $done['said'][1] );
		}

		return array(
			'done'   => self::done( $action, self::name_of( $record ), $record, (array) $done['now'] ),
			'warned' => 'warning' === $done['said'][0] ? $done['said'][1] : '',
		);
	}

	/**
	 * What one student's own page would have posted: to enroll, the track they hold, and their own mentor and start date
	 * where the page for several gave none.
	 *
	 * @param string                $action The action.
	 * @param array<string, string> $typed  What the page for several posted.
	 * @param array                 $record The enrollment.
	 * @return array<string, string>
	 */
	private static function typed_for( string $action, array $typed, array $record ): array {
		if ( 'enroll' !== $action ) {
			return $typed;
		}

		$mentor = trim( (string) ( $typed['mentor'] ?? '' ) );
		$start  = trim( (string) ( $typed['start'] ?? '' ) );
		$own    = trim( (string) $record['start'] );
		$theirs = trim( (string) $record['mentor'] );

		if ( '' === $start ) {
			$start = '' !== $own ? $own : gmdate( 'Y-m-d' );
		}

		// A mentor who takes no students any more is not one to enroll with: the student waits for another.
		if ( '' === $mentor && WPCPM_Enrollment_Card::takes_mentor( $theirs ) ) {
			$mentor = $theirs;
		}

		return array(
			'track'   => trim( (string) $record['track'] ),
			// The same track: one that changes before the student's lock is taken is not written over.
			'was'     => trim( (string) $record['track'] ),
			'mentor'  => $mentor,
			'start'   => $start,
			'welcome' => (string) ( $typed['welcome'] ?? '' ),
		);
	}

	/**
	 * What became of one student.
	 *
	 * @param string $action The action.
	 * @param string $name   The student's name.
	 * @param array  $was    The enrollment before.
	 * @param array  $now    The enrollment after.
	 * @return array{name: string, state: string, mailed: bool, on: string}
	 */
	private static function done( string $action, string $name, array $was, array $now ): array {
		$state  = (string) ( $now['state'] ?? $was['state'] );
		$before = is_array( $was['mailed'] ) ? $was['mailed'] : array();
		$after  = isset( $now['mailed'] ) && is_array( $now['mailed'] ) ? $now['mailed'] : array();

		return array(
			'name'   => $name,
			'state'  => $state,
			'mailed' => array() !== array_diff( array_keys( $after ), array_keys( $before ) ),
			'on'     => 'graduate' === $action && WPCPM_Enrollment_States::GRADUATED !== $state ? trim( (string) ( $now['graduates_on'] ?? '' ) ) : '',
		);
	}
}
