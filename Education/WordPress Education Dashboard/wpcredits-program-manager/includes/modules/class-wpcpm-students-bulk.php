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
 * What the bar over the Students list offers (1.123.140): the actions of a student's own page, for the students of a page
 * of the list or for everybody its filters leave.
 *
 * A press makes a draft (`draft()`): the action, the students and the state each had, kept for the Administrator who
 * pressed. Its page says who it is for and what it asks, and only its button carries it out (`press()`), for the
 * students that page listed and nobody else, each through the same code as their own page
 * (`WPCPM_Enrollment_Card::perform()`): the same rules, the same emails, a row of their own in the history. A student it
 * does not fit is left out and named on the page (`sorted()`).
 *
 * An email cannot be taken back, so there is no Undo: Resume, Back to the track and Reopen are actions of the same bar.
 * A press works for `SECONDS`; the students it did not reach stay in the draft, to press again.
 *
 * The screens are `WPCPM_Students_Bulk_View`'s.
 */
final class WPCPM_Students_Bulk {

	/** The most students one draft holds. */
	const MAX = 5000;

	/** How many seconds one press works before it leaves the rest for another. */
	const SECONDS = 20;

	/** How many invitations go to the mail's queue before the time is looked at again. */
	private const PART = 25;

	/** The two invitations, which are no decision of a student's page. */
	const INVITE = 'invite';
	const RESEND = 'resend';

	/** The three kinds of actions, each on a line of its own in the bar. */
	const ENROLLMENT = 'enrollment';
	const EMAIL      = 'email';
	const LEAVING    = 'leaving';

	/** The name the draft is kept under, one for each Administrator, and how long it waits. */
	private const KEPT  = 'students-bulk';
	private const WAITS = HOUR_IN_SECONDS;

	/** Where a sentence about several students takes their names. */
	const NAMES = '%s';

	/** The lock a press takes its draft under, one for each Administrator, before the account's ID. */
	const LOCK = 'wpcpm_students_bulk_lock_';

	/** What a field of the draft's page is kept under, before the field's own name. */
	private const TYPED = 'typed:';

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

	/*
	 * The draft
	 * --------------------------------------------------------------------
	 */

	/**
	 * Keep a press for its page.
	 *
	 * @param string   $action One of `actions()`.
	 * @param string[] $keys   The selected enrollments' keys.
	 * @param string[] $spared Those whose box was cleared after everybody was selected, for the page to name.
	 * @return string|WP_Error The draft's id, which its page's address holds.
	 */
	public static function draft( string $action, array $keys, array $spared = array() ) {
		if ( ! isset( self::actions()[ $action ] ) ) {
			return new WP_Error( 'wpcpm_bulk_action', __( 'Press one of the buttons of the bar.', 'wpcredits-program-manager' ) );
		}

		$keys = array_unique( $keys );
		$rows = array();

		if ( count( $keys ) > self::MAX ) {
			/* translators: 1: how many students were selected, 2: the most one action takes. */
			return new WP_Error( 'wpcpm_bulk_many', sprintf( __( 'You selected %1$s students, and %2$s is the most at once. Narrow the list first, for example by institution.', 'wpcredits-program-manager' ), number_format_i18n( count( $keys ) ), number_format_i18n( self::MAX ) ) );
		}

		foreach ( WPCPM_People::enrollments( $keys ) as $record ) {
			$rows[ (string) $record['key'] ] = (string) $record['state'];
		}

		if ( array() === $rows ) {
			return new WP_Error( 'wpcpm_bulk_none', __( 'Select at least one student first.', 'wpcredits-program-manager' ) );
		}

		return self::keep_anew( $action, $rows, array(), $spared );
	}

	/**
	 * Keep a draft under an id of its own, so that the page of the one before it does nothing more.
	 *
	 * @param string                $action The action.
	 * @param array<string, string> $rows   Key => state.
	 * @param array<string, string> $typed  What was typed, by field.
	 * @param string[]              $spared Those whose box was cleared, by key.
	 * @return string The id.
	 */
	private static function keep_anew( string $action, array $rows, array $typed = array(), array $spared = array() ): string {
		$id = wp_generate_password( 20, false );

		self::keep( $id, $action, $rows, $typed, array(), $spared );

		return $id;
	}

	/**
	 * The reader's draft.
	 *
	 * @param string $id Its id.
	 * @return array|null `id`, `action`, `rows` (key => the state it had), `typed` and `problems` (by field), `spared` (keys); null for
	 *                    another's, a used one, and one older than `WAITS`.
	 */
	public static function drafted( string $id ): ?array {
		$kept   = WPCPM_Flash::peek_kept( self::KEPT );
		$values = $kept['values'];

		if ( '' === $id || ! isset( $values['id'], $values['action'], $values['rows'] ) || $id !== $values['id'] || ! is_array( $values['rows'] ) ) {
			return null;
		}

		$draft = array(
			'id'       => $id,
			'action'   => (string) $values['action'],
			'rows'     => array(),
			'typed'    => array(),
			'problems' => $kept['problems'],
			'spared'   => array_map( 'strval', (array) ( $values['spared'] ?? array() ) ),
		);

		foreach ( $values['rows'] as $row ) {
			$parts = explode( ' ', (string) $row, 2 );

			$draft['rows'][ $parts[0] ] = $parts[1] ?? '';
		}

		foreach ( $values as $field => $value ) {
			if ( 0 === strpos( (string) $field, self::TYPED ) ) {
				$draft['typed'][ substr( (string) $field, strlen( self::TYPED ) ) ] = (string) $value;
			}
		}

		return $draft;
	}

	/**
	 * Keep a draft.
	 *
	 * @param string                $id       Its id.
	 * @param string                $action   Its action.
	 * @param array<string, string> $rows     Key => the state it had.
	 * @param array<string, string> $typed    What was typed on its page, by field.
	 * @param array<string, string> $problems What a field needs, by field.
	 * @param string[]              $spared   Those whose box was cleared, by key.
	 */
	private static function keep( string $id, string $action, array $rows, array $typed = array(), array $problems = array(), array $spared = array() ): void {
		$values = array(
			'id'     => $id,
			'action' => $action,
			'rows'   => array(),
			'spared' => array_values( $spared ),
		);

		foreach ( $rows as $key => $state ) {
			$values['rows'][] = $key . ' ' . $state;
		}

		foreach ( $typed as $field => $value ) {
			$values[ self::TYPED . $field ] = $value;
		}

		WPCPM_Flash::keep( self::KEPT, $values, $problems, self::WAITS );
	}

	/*
	 * Who it is for
	 * --------------------------------------------------------------------
	 */

	/**
	 * A draft's students as the record holds them now: those the action fits, and those it does not, with why.
	 *
	 * @param array $draft `drafted()`'s.
	 * @return array{fits: array[], out: array[], changed: string[]} `fits`: enrollments by key. `out`: a list,
	 *         each `why` (a sentence with `NAMES` where the names go) and `names`. `changed`: the names of those whose
	 *         state is not the one the draft was made for, who are in neither of the others.
	 */
	public static function sorted( array $draft ): array {
		$fits    = array();
		$out     = array();
		$changed = array();
		$records = WPCPM_People::enrollments( array_map( 'strval', array_keys( $draft['rows'] ) ) );
		$invited = array();

		$facts = in_array( $draft['action'], array( self::INVITE, self::RESEND ), true ) ? WPCPM_Invites::facts( array_column( $records, 'user_id' ) ) : array();

		foreach ( $records as $key => $record ) {
			$account = (int) $record['user_id'];

			if ( $draft['rows'][ $key ] !== (string) $record['state'] ) {
				$changed[] = self::name_of( $record );
				continue;
			}

			// One person, one email: a second enrollment of theirs adds none, and is not worth a word.
			if ( isset( $facts[ $account ], $invited[ $account ] ) ) {
				continue;
			}

			$why = array() !== $facts || in_array( $draft['action'], array( self::INVITE, self::RESEND ), true )
				? self::uninvitable( $draft['action'], $facts[ $account ] ?? array() )
				: self::unfit( $draft['action'], $record );

			if ( '' === $why ) {
				$fits[ $key ]        = $record;
				$invited[ $account ] = true;
			} else {
				$out[ $why ][] = self::name_of( $record );
			}
		}

		$left = array();

		foreach ( $out as $why => $names ) {
			$left[] = array(
				'why'   => (string) $why,
				'names' => $names,
			);
		}

		return array(
			'fits'    => $fits,
			'out'     => $left,
			'changed' => $changed,
		);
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
	 * Why a decision does not fit an enrollment; '' when it does.
	 *
	 * @param string $action A decision's key.
	 * @param array  $record The enrollment.
	 * @return string A sentence with `NAMES` where the students' names go.
	 */
	private static function unfit( string $action, array $record ): string {
		$state = (string) $record['state'];

		if ( in_array( $action, WPCPM_Enrollment_Card::offers( $record ), true ) ) {
			return 'enroll' === $action && ! WPCPM_Enrollment_Card::track_ready( $record )
				/* translators: %s: students' names, with commas. */
				? __( 'No track yet. Press the name in the list to choose one and enroll them there: %s.', 'wpcredits-program-manager' )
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

		if ( $fact['waits'] ) {
			/* translators: %s: students' names, with commas. */
			return __( 'Their invitation is waiting to be sent already: %s.', 'wpcredits-program-manager' );
		}

		if ( $fact['held'] ) {
			/* translators: %s: students' names, with commas. */
			return __( 'On hold. Press the name in the list, check that the account is this person\'s, and invite them there: %s.', 'wpcredits-program-manager' );
		}

		if ( self::RESEND === $action && $fact['invited'] < 1 ) {
			/* translators: %s: students' names, with commas. */
			return __( 'Never invited. On the list, press Send invites for them: %s.', 'wpcredits-program-manager' );
		}

		if ( self::INVITE === $action && $fact['invited'] > 0 ) {
			/* translators: %s: students' names, with commas. */
			return __( 'Invited before. On the list, press Resend invites for them: %s.', 'wpcredits-program-manager' );
		}

		// The queue would refuse them (`WPCPM_Mail::may_invite()`), after this page promised an email.
		if ( $fact['invited'] + WPCPM_Mail::INVITE_GAP > time() ) {
			/* translators: %s: students' names, with commas. */
			return __( 'Invited less than 15 minutes ago, so wait a little before another one: %s.', 'wpcredits-program-manager' );
		}

		return '';
	}

	/**
	 * The sentence for those somebody else changed since the draft was made.
	 *
	 * @return string With `NAMES` where the students' names go.
	 */
	public static function changed(): string {
		/* translators: %s: students' names, with commas. */
		return __( 'Changed by somebody else in the meantime, so nothing was done for them: %s.', 'wpcredits-program-manager' );
	}

	/**
	 * A student as a sentence names them.
	 *
	 * @param array $record The enrollment.
	 * @return string
	 */
	private static function name_of( array $record ): string {
		$name = is_scalar( $record['name'] ) ? trim( (string) $record['name'] ) : '';

		return '' !== $name ? $name : (string) $record['key'];
	}

	/*
	 * The act
	 * --------------------------------------------------------------------
	 */

	/**
	 * Take the reader's draft, so that of two presses of one page the second finds it gone: read again under its lock, then
	 * forgotten.
	 *
	 * @param string $id    The draft's id.
	 * @param int    $actor The Administrator.
	 * @return array|null `drafted()`'s; null for one that is gone, or that another press is taking at this moment.
	 */
	private static function take( string $id, int $actor ): ?array {
		$token = WPCPM_Lock::take( self::LOCK . $actor, MINUTE_IN_SECONDS );

		if ( '' === $token ) {
			return null;
		}

		// This request read the account before it had the lock.
		wp_cache_delete( $actor, 'user_meta' );

		$draft = self::drafted( $id );

		if ( null !== $draft ) {
			WPCPM_Flash::forget( self::KEPT );
		}

		WPCPM_Lock::release( self::LOCK . $actor, $token );

		return $draft;
	}

	/**
	 * Keep what was typed on a draft's page, for the page again: nothing is done.
	 *
	 * @param array                 $draft `drafted()`'s.
	 * @param array<string, string> $typed What was typed, by field.
	 */
	public static function hold( array $draft, array $typed ): void {
		self::keep( $draft['id'], $draft['action'], $draft['rows'], $typed, array(), $draft['spared'] );
	}

	/**
	 * Carry out a draft for the students its page listed. The caller has checked the nonce, the capability, the mode and the
	 * freeze.
	 *
	 * @param string                $id      The draft's id. It is used up.
	 * @param string[]              $listed  The enrollments the page listed, by key. One it left out stays left out, also
	 *                                       when the action has come to fit it since.
	 * @param array<string, string> $typed   What its page posted, by field.
	 * @param int                   $actor   The Administrator.
	 * @param float                 $seconds How long to work.
	 * @return array|null Null when the draft is gone and nothing was done. Else action (the draft's), done (a list: name,
	 *               state, mailed, on: the day of a graduation to come), warned and refused (each a
	 *               sentence => names), left_out (`sorted()`'s), left (how many are still to do), problems (what a field
	 *               needs, by field: then nothing was done), queued (what the mail's queue said of invitations), asked
	 *               (whom it took, by name), id (the draft's for its page again: a new one when some are still to do).
	 */
	public static function press( string $id, array $listed, array $typed, int $actor, float $seconds = self::SECONDS ): ?array {
		$draft = self::take( $id, $actor );

		if ( null === $draft ) {
			return null;
		}

		$sorted         = self::sorted( $draft );
		$sorted['fits'] = array_intersect_key( $sorted['fits'], array_flip( $listed ) );

		$out = array(
			'action'   => $draft['action'],
			'done'     => array(),
			'warned'   => array(),
			'refused'  => array() === $sorted['changed'] ? array() : array( self::changed() => $sorted['changed'] ),
			'left_out' => $sorted['out'],
			'left'     => 0,
			'problems' => array(),
			'queued'   => array(),
			'asked'    => array(),
			'id'       => $id,
		);

		if ( array() === $sorted['fits'] ) {
			return $out;
		}

		if ( in_array( $draft['action'], array( self::INVITE, self::RESEND ), true ) ) {
			wpcpm_load_accounts_tables();

			return self::invite( $draft, $sorted['fits'], microtime( true ) + $seconds, $out );
		}

		return WPCPM_People_Views::batch(
			static function () use ( $draft, $typed, $actor, $seconds, $sorted, $out ): array {
				return self::each( $draft, $sorted['fits'], $typed, $actor, microtime( true ) + $seconds, $out );
			}
		);
	}

	/**
	 * Hand invitations to the mail's queue, some at a time. Whom it did not take, as in a busy moment, and whom the time did
	 * not reach, stay in a draft of their own.
	 *
	 * @param array   $draft The draft.
	 * @param array[] $fits  The enrollments it fits, by key: one for each account.
	 * @param float   $until When to stop, after the part at hand.
	 * @param array   $out   `press()`'s answer so far.
	 * @return array `press()`'s answer.
	 */
	private static function invite( array $draft, array $fits, float $until, array $out ): array {
		$rows   = array_intersect_key( $draft['rows'], $fits );
		$resend = self::RESEND === $draft['action'];

		foreach ( array_chunk( $fits, self::PART, true ) as $part ) {
			$since         = time();
			$out['queued'] = WPCPM_Students_Table::queue_ticked( array_map( 'intval', array_column( $part, 'user_id' ) ), $resend );
			$waiting       = array_fill_keys( array_map( 'intval', WPCPM_Mail::queue() ), true );

			foreach ( $part as $key => $record ) {
				if ( isset( $waiting[ (int) $record['user_id'] ] ) || self::sent_since( (int) $record['user_id'], $since ) ) {
					$out['asked'][] = self::name_of( $record );
					unset( $rows[ $key ] );
				}
			}

			if ( microtime( true ) >= $until ) {
				break;
			}
		}

		if ( array() !== $out['asked'] ) {
			$out['queued'] = array(
				'invites-queued',
				array(
					'resend' => $resend,
					'queued' => count( $out['asked'] ),
				),
			);
		}

		if ( array() !== $rows ) {
			$out['id']   = self::keep_anew( $draft['action'], $rows );
			$out['left'] = count( $rows );
		}

		return $out;
	}

	/**
	 * Whether an invitation left the queue again before it was read: its first batch can go out at that very moment.
	 *
	 * @param int $id    The account.
	 * @param int $since A Unix time.
	 * @return bool
	 */
	private static function sent_since( int $id, int $since ): bool {
		// Written by another request, past what this one keeps of the account.
		wp_cache_delete( $id, 'user_meta' );

		return WPCPM_Invites::last( $id ) >= $since;
	}

	/**
	 * Carry out a decision for each student in turn.
	 *
	 * @param array                 $draft The draft.
	 * @param array[]               $fits  The enrollments it fits, by key.
	 * @param array<string, string> $typed What its page posted, by field.
	 * @param int                   $actor The Administrator.
	 * @param float                 $until When to stop, after the student at hand.
	 * @param array                 $out   `press()`'s answer so far.
	 * @return array `press()`'s answer.
	 */
	private static function each( array $draft, array $fits, array $typed, int $actor, float $until, array $out ): array {
		$rows = array_intersect_key( $draft['rows'], $fits );

		foreach ( $fits as $key => $record ) {
			if ( count( $rows ) < count( $fits ) && microtime( true ) >= $until ) {
				$out['id']   = self::keep_anew( $draft['action'], $rows, $typed );
				$out['left'] = count( $rows );

				return $out;
			}

			$name = self::name_of( $record );
			$done = WPCPM_Enrollment_Card::perform( $draft['action'], $record, self::typed_for( $draft['action'], $typed, $record ), $actor, $rows[ $key ] );

			// What a field needs is the same for everybody, and it is asked before anything is written.
			if ( array() !== $done['fields'] && array() === $out['done'] ) {
				self::keep( $draft['id'], $draft['action'], $draft['rows'], $typed, $done['fields'], $draft['spared'] );
				$out['problems'] = $done['fields'];

				return $out;
			}

			unset( $rows[ $key ] );

			if ( array() !== $done['fields'] ) {
				$out['refused'][ (string) reset( $done['fields'] ) ][] = $name;
			} elseif ( null !== $done['refused'] ) {
				$out['refused'][ 'wpcpm_move_changed' === $done['refused']->get_error_code() ? self::changed() : WPCPM_Enrollment_Card::refusal_words( $done['refused'] ) ][] = $name;
			} elseif ( ! in_array( $done['said'][0], array( 'success', 'warning' ), true ) ) {
				// Not done, or done already by somebody else a moment ago, as a welcome email that went meanwhile.
				$out['refused'][ $done['said'][1] ][] = $name;
			} else {
				$out['done'][] = self::done( $draft['action'], $name, $record, (array) $done['now'] );

				if ( 'warning' === $done['said'][0] ) {
					$out['warned'][ $done['said'][1] ][] = $name;
				}
			}
		}

		return $out;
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
