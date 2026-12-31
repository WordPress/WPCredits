<?php
/**
 * One action for several people of a list, between the press and what it does.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What every list of the Administrator Dashboard that takes one action for several rows does the same way (1.123.141).
 *
 * A press makes a draft (`draft()`): the action, the rows and the state each had, kept for the Administrator who pressed.
 * Its page says who it is for and what it asks, and only its button carries it out (`press()`), for the rows that page
 * listed and no other. A row the action does not fit is left out and named, with why (`sorted()`). A press works for
 * `SECONDS`; what it did not reach stays in a draft of its own, to press again.
 *
 * A list extends this class with its actions, with what they fit and with the code that does one: always the code of the
 * person's own page, so that one and several follow the same rules. Its screens extend `WPCPM_Bulk_Screen`.
 */
abstract class WPCPM_Bulk {

	/** The most rows one draft holds. */
	const MAX = 5000;

	/** How many seconds one press works before it leaves the rest for another. */
	const SECONDS = 20;

	/** How many invitations go to the mail's queue before the time is looked at again. */
	const PART = 25;

	/** The two invitations. */
	const INVITE = 'invite';
	const RESEND = 'resend';

	/** The name a list's draft is kept under, one for each Administrator; each list has its own. */
	const KEPT = '';

	/** The lock a press takes its draft under, before the account's ID; each list has its own, which uninstall.php sweeps. */
	const LOCK = '';

	/** How long a draft waits. */
	const WAITS = HOUR_IN_SECONDS;

	/** Where a sentence about several people takes their names. */
	const NAMES = '%s';

	/** What a field of the draft's page is kept under, before the field's own name. */
	private const TYPED = 'typed:';

	/*
	 * What a list says of itself
	 * --------------------------------------------------------------------
	 */

	/**
	 * Every action, in the order the bar draws them.
	 *
	 * @return array<string, array{label: string, kind: string, group: string}>
	 */
	abstract public static function actions(): array;

	/**
	 * The records of some keys as they are now, by key, each with its `state`.
	 *
	 * @param string[] $keys The keys.
	 * @return array[]
	 */
	abstract protected static function records( array $keys ): array;

	/**
	 * Why an action does not fit a record; '' when it does.
	 *
	 * @param string $action The action.
	 * @param array  $record The record.
	 * @param array  $fact   The account's invitation (`WPCPM_Invites::facts()`) when the action is one; else empty.
	 * @return string A sentence with `NAMES` where the names go.
	 */
	abstract protected static function unfit( string $action, array $record, array $fact ): string;

	/**
	 * A person as a sentence names them.
	 *
	 * @param array $record The record.
	 * @return string
	 */
	abstract public static function name_of( array $record ): string;

	/**
	 * Do the action for one record.
	 *
	 * @param string                $action The action.
	 * @param array                 $record The record.
	 * @param array<string, string> $typed  What the draft's page posted, by field.
	 * @param int                   $actor  The Administrator.
	 * @return array{done?: array, warned?: string, refused?: string, problems?: array<string, string>} `done`: what became of
	 *               it, with its `name`; `warned`: what to know about it; `refused`: why nothing was done; `problems`: what
	 *               a field needs, by field, the same for every record and asked before anything is written.
	 */
	abstract protected static function one( string $action, array $record, array $typed, int $actor ): array;

	/**
	 * The words for a press nothing came of: `action` (no button of the bar), `many` (over `MAX`, with two `%s`: how many
	 * were selected and the most) and `none` (nobody selected).
	 *
	 * @return array<string, string>
	 */
	abstract protected static function refusals(): array;

	/**
	 * The mail's queue for this list's invitations.
	 *
	 * @param int[] $ids   The accounts.
	 * @param bool  $again Whether they are second ones.
	 * @return array The outcome and its detail, as `WPCPM_Accounts_Table::queue_ticked()` answers.
	 */
	protected static function queue( array $ids, bool $again ): array {
		return array( 'invites-busy', array( 'resend' => $again ) );
	}

	/**
	 * Do some work whose records' shared views are rebuilt once at its end.
	 *
	 * @param callable $work The work.
	 * @return array What it answered.
	 */
	protected static function together( callable $work ): array {
		return $work();
	}

	/**
	 * Whether an action is one of the two invitations.
	 *
	 * @param string $action The action.
	 * @return bool
	 */
	public static function invites( string $action ): bool {
		return in_array( $action, array( self::INVITE, self::RESEND ), true );
	}

	/*
	 * The draft
	 * --------------------------------------------------------------------
	 */

	/**
	 * Keep a press for its page.
	 *
	 * @param string   $action One of `actions()`.
	 * @param string[] $keys   The selected rows' keys.
	 * @param string[] $spared Those whose box was cleared after everybody was selected, for the page to name.
	 * @return string|WP_Error The draft's id, which its page's address holds.
	 */
	public static function draft( string $action, array $keys, array $spared = array() ) {
		$words = static::refusals();

		if ( ! isset( static::actions()[ $action ] ) ) {
			return new WP_Error( 'wpcpm_bulk_action', $words['action'] );
		}

		$keys = array_unique( $keys );
		$rows = array();

		if ( count( $keys ) > static::MAX ) {
			return new WP_Error( 'wpcpm_bulk_many', sprintf( $words['many'], number_format_i18n( count( $keys ) ), number_format_i18n( static::MAX ) ) );
		}

		foreach ( self::drawn( static::records( $keys ), $action ) as $key => $drawn ) {
			$rows[ (string) $key ] = $drawn;
		}

		return array() === $rows ? new WP_Error( 'wpcpm_bulk_none', $words['none'] ) : self::keep_anew( $action, $rows, array(), $spared );
	}

	/**
	 * What each record stands at as its page is drawn: its state, and where an email about it goes. A press compares it, so
	 * nothing is done for a person whose record names another account by then, or whose address is another one: the reader
	 * agreed to somebody else.
	 *
	 * The account and the address are kept as a digest. A draft needs to know that they are the same, and no copy of
	 * anybody's address.
	 *
	 * @param array[] $records The records, by key.
	 * @param string  $action  The action of the draft, for what else it is decided on (`decided_on()`).
	 * @return array<string, string> By key: the state, a space, the digest, then what else the action is decided on.
	 */
	protected static function drawn( array $records, string $action = '' ): array {
		$out = array();

		// One query for them all: a draft can hold thousands.
		cache_users( array_values( array_unique( array_filter( array_map( 'intval', array_column( $records, 'user_id' ) ) ) ) ) );

		foreach ( $records as $key => $record ) {
			$out[ $key ] = $record['state'] . ' ' . md5( strtolower( implode( ' ', static::reached( $record ) ) ) ) . static::decided_on( $action, $record );
		}

		return $out;
	}

	/**
	 * What else of a record the reader decides on, beside its state and its address: a list whose page shows more that an
	 * action uses adds it here, and a press leaves out whoever has another by then.
	 *
	 * @param string $action The action.
	 * @param array  $record The record.
	 * @return string '' for nothing, as most actions.
	 */
	protected static function decided_on( string $action, array $record ): string {
		unset( $action, $record );

		return '';
	}

	/**
	 * Where an email about a record goes: its account and the address that account has, or the record's own address while it
	 * names no account.
	 *
	 * @param array $record The record.
	 * @return array{0: int, 1: string} The account's ID, 0 for none, and the address.
	 */
	protected static function reached( array $record ): array {
		$id   = (int) ( $record['user_id'] ?? 0 );
		$user = $id > 0 ? get_userdata( $id ) : false;

		return array( $id, trim( (string) ( $user ? $user->user_email : ( $record['email'] ?? '' ) ) ) );
	}

	/**
	 * Keep a draft under an id of its own, so that the page of the one before it does nothing more.
	 *
	 * @param string                $action The action.
	 * @param array<string, string> $rows   Key => `drawn()`'s.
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
	 * @return array|null `id`, `action`, `rows` (key => what `drawn()` said of it), `typed` and `problems` (by field),
	 *                    `spared` (keys); null for another's, a used one, and one older than `WAITS`.
	 */
	public static function drafted( string $id ): ?array {
		$kept   = WPCPM_Flash::peek_kept( static::KEPT );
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

			// Kept before 1.123.141, with the state alone: nobody can tell whom its page showed.
			if ( false === strpos( $parts[1] ?? '', ' ' ) ) {
				return null;
			}

			$draft['rows'][ $parts[0] ] = $parts[1];
		}

		foreach ( $values as $field => $value ) {
			if ( 0 === strpos( (string) $field, self::TYPED ) ) {
				$draft['typed'][ substr( (string) $field, strlen( self::TYPED ) ) ] = (string) $value;
			}
		}

		return $draft;
	}

	/**
	 * Which rows of the list a draft's page was opened for, for the list to draw them selected again: the draft's own, but
	 * for a list whose draft holds more than one of a row.
	 *
	 * @param array $draft `drafted()`'s.
	 * @return string[] Keys of the list's rows.
	 */
	public static function selected( array $draft ): array {
		return array_map( 'strval', array_keys( $draft['rows'] ) );
	}

	/**
	 * Keep a draft.
	 *
	 * @param string                $id       Its id.
	 * @param string                $action   Its action.
	 * @param array<string, string> $rows     Key => `drawn()`'s.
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

		foreach ( $rows as $key => $drawn ) {
			$values['rows'][] = $key . ' ' . $drawn;
		}

		foreach ( $typed as $field => $value ) {
			$values[ self::TYPED . $field ] = $value;
		}

		WPCPM_Flash::keep( static::KEPT, $values, $problems, static::WAITS );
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
	 * Take the reader's draft, so that of two presses of one page the second finds it gone: read again under its lock, then
	 * forgotten.
	 *
	 * @param string $id    The draft's id.
	 * @param int    $actor The Administrator.
	 * @return array|null `drafted()`'s; null for one that is gone, or that another press is taking at this moment.
	 */
	private static function take( string $id, int $actor ): ?array {
		$token = WPCPM_Lock::take( static::LOCK . $actor, MINUTE_IN_SECONDS );

		if ( '' === $token ) {
			return null;
		}

		// This request read the account before it had the lock.
		wp_cache_delete( $actor, 'user_meta' );

		$draft = static::drafted( $id );

		if ( null !== $draft ) {
			WPCPM_Flash::forget( static::KEPT );
		}

		WPCPM_Lock::release( static::LOCK . $actor, $token );

		return $draft;
	}

	/*
	 * Who it is for
	 * --------------------------------------------------------------------
	 */

	/**
	 * A draft's people as the record holds them now: those the action fits, and those it does not, with why.
	 *
	 * @param array $draft `drafted()`'s.
	 * @return array{fits: array[], out: array[], changed: string[]} `fits`: records by key. `out`: a list, each `why` (a
	 *         sentence with `NAMES` where the names go) and `names`. `changed`: the names of those whose state, account or
	 *         address, or what else the action is decided on, is not the one the draft was made for, who are in neither of
	 *         the others.
	 */
	public static function sorted( array $draft ): array {
		$fits    = array();
		$out     = array();
		$changed = array();
		$asked   = array();
		$records = static::made_ready( static::records( array_map( 'strval', array_keys( $draft['rows'] ) ) ) );
		$drawn   = self::drawn( $records, $draft['action'] );
		$facts   = self::invites( $draft['action'] ) ? WPCPM_Invites::facts( array_column( $records, 'user_id' ) ) : array();

		foreach ( $records as $key => $record ) {
			$account = (int) ( $record['user_id'] ?? 0 );

			if ( $draft['rows'][ $key ] !== $drawn[ $key ] ) {
				$changed[] = static::name_of( $record );
				continue;
			}

			// One person, one email: a second row of theirs adds none, and is not worth a word.
			if ( isset( $facts[ $account ], $asked[ $account ] ) ) {
				continue;
			}

			$why = static::unfit( $draft['action'], $record, $facts[ $account ] ?? array() );

			if ( '' === $why ) {
				$fits[ $key ]      = $record;
				$asked[ $account ] = true;
			} else {
				$out[ $why ][] = static::name_of( $record );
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
	 * A draft's records with what a list reads beside them, read once for all of them and not once for each; most lists
	 * need nothing.
	 *
	 * @param array[] $records The records, by key.
	 * @return array[] The same, by key.
	 */
	protected static function made_ready( array $records ): array {
		return $records;
	}

	/**
	 * The names of some people, as a sentence names them.
	 *
	 * @param string[] $keys Their keys.
	 * @return string[]
	 */
	public static function names( array $keys ): array {
		return array() === $keys ? array() : array_values( array_map( array( static::class, 'name_of' ), static::records( $keys ) ) );
	}

	/**
	 * Why an account cannot be sent an invitation at this moment, whoever holds it; '' when it can.
	 *
	 * @param string $action `INVITE` or `RESEND`.
	 * @param array  $fact   One of `WPCPM_Invites::facts()`.
	 * @return string A sentence with `NAMES` where the names go.
	 */
	protected static function not_now( string $action, array $fact ): string {
		if ( $fact['waits'] ) {
			/* translators: %s: people's names, with commas. */
			return __( 'Their invitation is waiting to be sent already: %s.', 'wpcredits-program-manager' );
		}

		if ( $fact['held'] ) {
			/* translators: %s: people's names, with commas. */
			return __( 'On hold. Press the name in the list, check that the account is this person\'s, and invite them there: %s.', 'wpcredits-program-manager' );
		}

		// The queue would refuse them (`WPCPM_Mail::may_invite()`), after the page to check promised an email. Said before the
		// sentences that point to the other button, which would refuse them too.
		if ( $fact['invited'] + WPCPM_Mail::INVITE_GAP > time() ) {
			/* translators: %s: people's names, with commas. */
			return __( 'Invited less than 15 minutes ago, so wait a little before another one: %s.', 'wpcredits-program-manager' );
		}

		if ( self::RESEND === $action && $fact['invited'] < 1 ) {
			/* translators: %s: people's names, with commas. */
			return __( 'Never invited. On the list, press Send invites for them: %s.', 'wpcredits-program-manager' );
		}

		if ( self::INVITE === $action && $fact['invited'] > 0 ) {
			/* translators: %s: people's names, with commas. */
			return __( 'Invited before. On the list, press Resend invites for them: %s.', 'wpcredits-program-manager' );
		}

		return '';
	}

	/**
	 * The sentence for those somebody else changed since the draft was made.
	 *
	 * @return string With `NAMES` where the names go.
	 */
	public static function changed(): string {
		/* translators: %s: people's names, with commas. */
		return __( 'Changed by somebody else in the meantime, so nothing was done for them: %s.', 'wpcredits-program-manager' );
	}

	/*
	 * The act
	 * --------------------------------------------------------------------
	 */

	/**
	 * Carry out a draft for the rows its page listed. The caller has checked the nonce, the capability, the mode and the
	 * freeze.
	 *
	 * @param string                $id      The draft's id. It is used up.
	 * @param string[]              $listed  The rows the page listed, by key. One it left out stays left out, also when the
	 *                                       action has come to fit it since.
	 * @param array<string, string> $typed   What its page posted, by field.
	 * @param int                   $actor   The Administrator.
	 * @param float                 $seconds How long to work.
	 * @return array|null Null when the draft is gone and nothing was done. Else action (the draft's), done (a list of what
	 *               `one()` answered), warned and refused (each a sentence => names), left_out (`sorted()`'s), left (how
	 *               many are still to do), problems (what a field needs, by field: then nothing was done), queued (what the
	 *               mail's queue said of invitations), asked (whom it took, by name), id (the draft's for its page again: a
	 *               new one when some are still to do).
	 */
	public static function press( string $id, array $listed, array $typed, int $actor, float $seconds = self::SECONDS ): ?array {
		$draft = self::take( $id, $actor );

		if ( null === $draft ) {
			return null;
		}

		$sorted = static::sorted( $draft );
		$fits   = array_intersect_key( $sorted['fits'], array_flip( $listed ) );
		$until  = microtime( true ) + $seconds;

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

		if ( array() === $fits ) {
			return $out;
		}

		if ( self::invites( $draft['action'] ) ) {
			return self::invite( $draft, $fits, $until, $out );
		}

		return static::together(
			static function () use ( $draft, $fits, $typed, $actor, $until, $out ): array {
				return self::each( $draft, $fits, $typed, $actor, $until, $out );
			}
		);
	}

	/**
	 * Hand invitations to the mail's queue, some at a time. Whom it did not take, as in a busy moment, and whom the time did
	 * not reach, stay in a draft of their own.
	 *
	 * @param array   $draft The draft.
	 * @param array[] $fits  The records it fits, by key: one for each account.
	 * @param float   $until When to stop, after the part at hand.
	 * @param array   $out   `press()`'s answer so far.
	 * @return array `press()`'s answer.
	 */
	private static function invite( array $draft, array $fits, float $until, array $out ): array {
		$rows  = array_intersect_key( $draft['rows'], $fits );
		$again = self::RESEND === $draft['action'];

		foreach ( array_chunk( $fits, self::PART, true ) as $part ) {
			$since         = time();
			$out['queued'] = static::queue( array_map( 'intval', array_column( $part, 'user_id' ) ), $again );
			$waiting       = array_fill_keys( array_map( 'intval', WPCPM_Mail::queue() ), true );

			foreach ( $part as $key => $record ) {
				if ( isset( $waiting[ (int) $record['user_id'] ] ) || self::sent_since( (int) $record['user_id'], $since ) ) {
					$out['asked'][] = static::name_of( $record );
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
					'resend' => $again,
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
	 * Carry out an action for each record in turn.
	 *
	 * @param array                 $draft The draft.
	 * @param array[]               $fits  The records it fits, by key.
	 * @param array<string, string> $typed What its page posted, by field.
	 * @param int                   $actor The Administrator.
	 * @param float                 $until When to stop, after the record at hand.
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

			$name = static::name_of( $record );
			$came = static::one( $draft['action'], $record, $typed, $actor );

			// What a field needs is the same for everybody, and it is asked before anything is written.
			if ( ! empty( $came['problems'] ) && array() === $out['done'] ) {
				self::keep( $draft['id'], $draft['action'], $draft['rows'], $typed, $came['problems'], $draft['spared'] );
				$out['problems'] = $came['problems'];

				return $out;
			}

			unset( $rows[ $key ] );

			if ( ! empty( $came['problems'] ) ) {
				$came['refused'] = (string) reset( $came['problems'] );
			}

			if ( isset( $came['done'] ) ) {
				$out['done'][] = $came['done'];
			}

			foreach ( array( 'warned', 'refused' ) as $how ) {
				if ( '' !== ( $came[ $how ] ?? '' ) ) {
					$out[ $how ][ $came[ $how ] ][] = $name;
				}
			}
		}

		return $out;
	}
}
