<?php
/**
 * The program's graduates, for Student Impact on the same site (Students and mentors off Airtable, release 2).
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What Student Impact reads of the program's graduates: each graduate's name, WordPress.org username and main
 * contribution team, the count of all graduates, and which side answered. It asks through the filter
 * `wpcpm_graduates`, the way the Credits Program Mentors plugin asks `wpcpm_public_mentors`
 * (`WPCPM_Mentor_Directory`), and never reads Airtable or this plugin's stores itself. It asks in its weekly sync and
 * from its Sync now button, stores the answer and prints from its store, escaping all three fields; so nothing here
 * is cached.
 *
 * **The answer:** `array( 'count' => int, 'source' => 'record'|'copies', 'graduates' => array( array( 'name',
 * 'username', 'team' ) ) )`.
 *
 * - `source` is `record` when `WPCPM_People::on_site()` and `copies` otherwise, nothing else. The copies cannot see
 *   a graduate who never had an account, so their count is lower than the one the public page shows today: a caller
 *   takes the answer when `source` is `record`, and with `copies` keeps what it read before.
 * - `count` counts people. On the record: each graduate once, by the enrollment's account when it has one, else by
 *   the address it is held by (compared lowercased, read here and never answered), else by its key, so an erased
 *   graduate is counted once and never listed. On the copies: the accounts that hold a graduate's program row; they
 *   have no account for a graduate who never had one, and an account follows its newest row only.
 * - `graduates` lists the graduates that hold a username, since Student Impact finds a graduate by it, once a
 *   username (compared lowercased; on the record the newest graduated enrollment's row), in name order.
 *
 * **The answer leaves the plugin**, so nothing typed leaves as typed (`row()`): the username only when the typed text
 * plainly was a WordPress.org username or a profile address ending in it; a name and a team as plain text, with no
 * markup or control character; a name that still looks like an address, a web address, or is empty or longer than
 * 100 characters, replaced by the username; a team that looks like an address or a web address, or is longer than
 * 100 characters, answered ''. No address, no key, no account ID is answered.
 *
 * **Where it reads**, by `WPCPM_People::on_site()` alone:
 *
 * - Off, the copies: the program rows the students sync keeps on the accounts, walked in one users query, their
 *   meta read into the cache in one go, each row read as stored. Not through the reader: its healing of a blank
 *   field asks for the mentor's account, one more query a row, and none of the three fields comes from it. A
 *   graduate is a past student whose status reads as a graduation, the sync's own test
 *   (`WPCPM_Program::is_graduation()`); the sync does not keep its `is_graduate` flag on the row, so the flag is
 *   read when a row holds it and worked out from the status when it does not.
 * - On, the record: the live enrollments at Graduated, found in one query and read with their meta primed. The team
 *   is the report's "Main Contribution Team" answer, as the views read it.
 *
 * Neither state reads the other's store. Reads only: no write, no email, no Airtable request.
 *
 * **Who is named on a public page** is a second question, asked through `wpcpm_graduates_shown` (`shown()`): the
 * graduates who agreed in their own account (`WPCPM_Impact_Consent`), with the same three fields cleaned the same way.
 * The first answer is for the totals alone. Student Impact asks the second each time it draws the page, so a graduate who
 * no longer agrees is gone from the next drawing; it starts from the accounts that agreed.
 *
 * The page finds a photo and its figures by the username alone. So a yes counts for the one username it was given for,
 * and nobody is named under a username that another person's enrollment holds too (`shared()`).
 */
final class WPCPM_Graduates {

	/** The filter Student Impact asks: any value in, the answer out. */
	const FILTER = 'wpcpm_graduates';

	/** The filter Student Impact asks for the graduates it may name: any value in, the answer out. */
	const FILTER_SHOWN = 'wpcpm_graduates_shown';

	/** The report answer a graduate's team is read from on the record (`WPCPM_People_Fill::COLUMNS`). */
	private const COLUMN_TEAM = 'Main Contribution Team';

	/** The longest name or team answered, in characters. */
	private const LONGEST = 100;

	/**
	 * Answer the two filters.
	 */
	public static function init(): void {
		add_filter( self::FILTER, array( __CLASS__, 'answer' ) );
		add_filter( self::FILTER_SHOWN, array( __CLASS__, 'shown' ) );
	}

	/**
	 * The graduates.
	 *
	 * @param mixed $value What the filter was given; not read, since the answer is always the plugin's.
	 * @return array `count` (int, people), `source` (`record` or `copies`) and `graduates` (each `name`, `username`,
	 *               `team`, for the graduates that hold a username, once a username, in name order).
	 */
	public static function answer( $value ): array {
		unset( $value );

		$on_site = WPCPM_People::on_site();

		return self::as_answer( $on_site ? self::from_record() : self::from_copies(), $on_site );
	}

	/**
	 * The graduates who agreed to be shown on the Student Impact page.
	 *
	 * The accounts that agreed are found first, in one query, and only their enrollments are read: with nobody who
	 * agreed, none is. Each account is named once, by its newest graduated enrollment that holds a username, and only
	 * while that is the username the yes was given for and no other person's enrollment holds it. An enrollment in
	 * another state, removed or erased names nobody, and neither does an account no enrollment holds.
	 *
	 * @param mixed $value What the filter was given; not read, since the answer is always the plugin's.
	 * @return array `count` (graduates who agreed under the username they have now, the ones whose username is on another
	 *               person's enrollment among them), `source` (`record` or `copies`; the copies name nobody) and
	 *               `graduates` (each `name`, `username`, `team`, in name order).
	 */
	public static function shown( $value = null ): array {
		unset( $value );

		$on_site = WPCPM_People::on_site();
		$found   = array(
			'count' => 0,
			'rows'  => array(),
		);
		$ids     = $on_site ? self::accounts_with( WPCPM_Impact_Consent::META ) : array();

		if ( array() !== $ids ) {
			$named = array();

			update_meta_cache( 'user', $ids );

			foreach ( self::records( $ids ) as $record ) {
				$row = self::row( $record['name'], $record['username'], self::team( $record ) );

				if ( '' !== $row['username'] ) {
					$named[ $record['user_id'] ] = $row;
				}
			}

			foreach ( $named as $user_id => $row ) {
				if ( WPCPM_Impact_Consent::agreed_as( $user_id ) !== $row['username'] ) {
					unset( $named[ $user_id ] );
				}
			}

			$found['count'] = count( $named );
			$found['rows']  = array_diff_key( array_column( $named, null, 'username' ), self::shared( array_column( $named, 'username' ) ) );
		}

		return self::as_answer( $found, $on_site );
	}

	/**
	 * What an account is as a graduate, for its own card: read as the answers read it.
	 *
	 * @param int $user_id An account.
	 * @return array `graduate` (whether a live enrollment of the account is at Graduated), `name` and `username` (as the
	 *               page would print them, from its newest such enrollment with a username; '' for none), `shared`
	 *               (whether another person's enrollment holds that username too) and `key` (the newest one's key, ''
	 *               for no graduate).
	 */
	public static function account( int $user_id ): array {
		$found = array(
			'graduate' => false,
			'name'     => '',
			'username' => '',
			'shared'   => false,
			'key'      => '',
		);

		foreach ( $user_id > 0 && WPCPM_People::on_site() ? self::records( array( $user_id ) ) : array() as $record ) {
			$row = self::row( $record['name'], $record['username'], '' );

			$found['graduate'] = true;
			$found['key']      = (string) $record['key'];

			if ( '' !== $row['username'] ) {
				$found['name']     = $row['name'];
				$found['username'] = $row['username'];
			}
		}

		$found['shared'] = '' !== $found['username'] && array() !== self::shared( array( $found['username'] ) );

		return $found;
	}

	/**
	 * The graduates by what somebody else would know them by: the email address and the WordPress.org username their
	 * enrollments hold. For a list that asks about many people at once (`known()`): the list of people is read once, and
	 * no enrollment for itself. A username that two people hold is left out, as `shared()` leaves it out of the figures:
	 * a student types theirs, so it can be somebody else's.
	 *
	 * @return array[] `email` and `username`, each the list view's row of the newest graduated enrollment that holds it.
	 */
	public static function by_contact(): array {
		$found = array(
			'email'    => array(),
			'username' => array(),
		);
		$accounts = array();
		$people   = array();

		foreach ( WPCPM_People::on_site() ? (array) ( WPCPM_People_Views::list_view()['enrollments'] ?? array() ) : array() as $row ) {
			if ( ! is_array( $row ) || WPCPM_Enrollment_States::SPAM === ( $row['state'] ?? '' ) ) {
				continue;
			}

			$holds = array(
				'email'    => self::address( $row['email'] ?? '' ),
				'username' => self::username( $row['username'] ?? '' ),
			);

			// An enrollment with no account is its address's; an account that has one under that address is that person.
			if ( '' !== $holds['username'] ) {
				$people[ $holds['username'] ][ (int) ( $row['user_id'] ?? 0 ) > 0 ? 'account:' . (int) $row['user_id'] : 'address:' . $holds['email'] ] = true;

				if ( (int) ( $row['user_id'] ?? 0 ) > 0 ) {
					$accounts[ $holds['username'] ][ 'address:' . $holds['email'] ] = true;
				}
			}

			if ( WPCPM_Enrollment_States::GRADUATED !== ( $row['state'] ?? '' ) ) {
				continue;
			}

			foreach ( $holds as $by => $value ) {
				if ( '' !== $value && (int) ( $row['post_id'] ?? 0 ) > (int) ( $found[ $by ][ $value ]['post_id'] ?? 0 ) ) {
					$found[ $by ][ $value ] = $row;
				}
			}
		}

		foreach ( $people as $username => $holders ) {
			if ( 1 < count( array_diff_key( $holders, $accounts[ $username ] ?? array() ) ) ) {
				unset( $found['username'][ $username ] );
			}
		}

		return $found;
	}

	/**
	 * The graduate somebody is, by the address they gave, else by the username.
	 *
	 * @param array[] $graduates What `by_contact()` found.
	 * @param mixed   $email     The address they gave.
	 * @param mixed   $username  The WordPress.org username they gave.
	 * @return array The list view's row of their newest graduated enrollment; empty for nobody.
	 */
	public static function known( array $graduates, $email, $username ): array {
		return $graduates['email'][ self::address( $email ) ] ?? $graduates['username'][ self::username( $username ) ] ?? array();
	}

	/**
	 * The accounts whose live enrollments hold a username.
	 *
	 * @param mixed $username A username, as an enrollment holds it.
	 * @return int[]
	 */
	public static function accounts_named( $username ): array {
		$username = self::username( $username );
		$ids      = array();
		$query    = array(
			'meta_key'   => WPCPM_Enrollments::META_USERNAME,
			'meta_value' => $username,
		);

		foreach ( '' !== $username ? self::found( $query ) : array() as $record ) {
			if ( $record['user_id'] > 0 && self::username( $record['username'] ) === $username ) {
				$ids[ $record['user_id'] ] = (int) $record['user_id'];
			}
		}

		return array_values( $ids );
	}

	/**
	 * Whether a live enrollment that is not this account's holds a username. One found to be spam does not count, as in
	 * `shared()`.
	 *
	 * @param mixed $username A username, as an enrollment holds it.
	 * @param int   $user_id  The account; 0 for none, so that every enrollment counts.
	 * @return bool
	 */
	public static function held_by_another( $username, int $user_id ): bool {
		$username = self::username( $username );
		$query    = array(
			'meta_key'   => WPCPM_Enrollments::META_USERNAME,
			'meta_value' => $username,
		);

		foreach ( '' !== $username ? self::found( $query ) : array() as $record ) {
			$theirs = $user_id > 0 && $user_id === (int) $record['user_id'];

			if ( ! $theirs && WPCPM_Enrollment_States::SPAM !== $record['state'] && self::username( $record['username'] ) === $username ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * An answer as the filters give it: the rows in name order.
	 *
	 * @param array $found   `count` and `rows`.
	 * @param bool  $on_site Whether the record answered.
	 * @return array `count`, `source` and `graduates`.
	 */
	private static function as_answer( array $found, bool $on_site ): array {
		$rows = array_values( $found['rows'] );

		usort(
			$rows,
			static function ( $a, $b ) {
				return WPCPM_Dashboards::compare_names( $a['name'], $b['name'] );
			}
		);

		return array(
			'count'     => $found['count'],
			'source'    => $on_site ? 'record' : 'copies',
			'graduates' => $rows,
		);
	}

	/**
	 * The accounts that hold a key, in one query.
	 *
	 * @param string $key A user meta key.
	 * @return int[]
	 */
	private static function accounts_with( string $key ): array {
		$users = get_users(
			array(
				'number'     => -1,
				'fields'     => 'ID',
				'meta_query' => array(
					array(
						'key'     => $key,
						'compare' => 'EXISTS',
					),
				),
			)
		);

		// An `'ID'` query answers `stdClass` rows on this program's site, so each is read through `id_of()`.
		return array_values( array_filter( array_map( array( 'WPCPM_Roles', 'id_of' ), (array) $users ) ) );
	}

	/**
	 * Every graduate the copies hold: the accounts that hold a program row, in one query, each row read as stored.
	 *
	 * @return array `count` (graduate accounts) and `rows` (those with a username).
	 */
	private static function from_copies(): array {
		$ids   = self::accounts_with( WPCPM_Students_Sync::META_PROGRAM );
		$found = array(
			'count' => 0,
			'rows'  => array(),
		);

		if ( array() === $ids ) {
			return $found;
		}

		update_meta_cache( 'user', $ids );

		foreach ( $ids as $user_id ) {
			$program = get_user_meta( $user_id, WPCPM_Students_Sync::META_PROGRAM, true );

			if ( ! is_array( $program ) || ! self::is_graduate( $program ) ) {
				continue;
			}

			++$found['count'];

			$row = self::row( $program['name'] ?? '', $program['username'] ?? '', $program['team'] ?? '' );

			if ( '' !== $row['username'] ) {
				$found['rows'][] = $row;
			}
		}

		return $found;
	}

	/**
	 * Every graduate the record holds.
	 *
	 * @return array `count` (people) and `rows` (one a username, from the newest enrollment).
	 */
	private static function from_record(): array {
		$people = array();
		$rows   = array();

		foreach ( self::records() as $record ) {
			$people[ self::person( $record ) ] = true;

			$row = self::row( $record['name'], $record['username'], self::team( $record ) );

			if ( '' !== $row['username'] ) {
				$rows[ $row['username'] ] = $row;
			}
		}

		return array(
			'count' => count( $people ),
			'rows'  => $rows,
		);
	}

	/**
	 * The live enrollments at Graduated, in one query, their posts and meta primed; the newest last, so its row is the
	 * one a username keeps.
	 *
	 * @param int[] $accounts Only these accounts' enrollments; every one when none is named.
	 * @return array[] As `WPCPM_Enrollments::get()` answers each.
	 */
	private static function records( array $accounts = array() ): array {
		$query = array(
			'meta_key'   => WPCPM_Enrollments::META_STATE,
			'meta_value' => WPCPM_Enrollment_States::GRADUATED,
		);

		if ( array() !== $accounts ) {
			$query['author__in'] = $accounts;
		}

		$graduated = static function ( array $record ): bool {
			// The database compares a meta value without regard to letter case; a state is compared exactly.
			return WPCPM_Enrollment_States::GRADUATED === $record['state'];
		};

		return array_values( array_filter( self::found( $query ), $graduated ) );
	}

	/**
	 * The usernames, out of these, that the enrollments of more than one person hold.
	 *
	 * Every live enrollment counts, whatever its state, but one that was found to be spam. One held by an address is
	 * the same person's as an account's when that account has an enrollment under that address.
	 *
	 * @param string[] $usernames Usernames, as `username()` reads them.
	 * @return array<string, true> The shared ones, as keys.
	 */
	private static function shared( array $usernames ): array {
		$holders = array();
		$same    = array();
		$shared  = array();
		$query   = array(
			'meta_key'     => WPCPM_Enrollments::META_USERNAME,
			'meta_value'   => array_values( $usernames ),
			'meta_compare' => 'IN',
		);

		foreach ( array() !== $usernames ? self::found( $query ) : array() as $record ) {
			$username = self::username( $record['username'] );

			if ( WPCPM_Enrollment_States::SPAM === $record['state'] ) {
				continue;
			}

			$holders[ $username ][ self::person( $record ) ] = true;

			if ( $record['user_id'] > 0 ) {
				$same[ $username ][ self::person( array( 'user_id' => 0 ) + $record ) ] = true;
			}
		}

		foreach ( $holders as $username => $people ) {
			if ( 1 < count( array_diff_key( $people, $same[ $username ] ?? array() ) ) ) {
				$shared[ $username ] = true;
			}
		}

		return $shared;
	}

	/**
	 * The live enrollments a query finds, their posts and meta primed; the newest last.
	 *
	 * @param array $query What to ask for, over what every such query asks.
	 * @return array[] As `WPCPM_Enrollments::get()` answers each.
	 */
	private static function found( array $query ): array {
		$ids = array_map(
			'intval',
			(array) get_posts(
				$query + array(
					'post_type'        => WPCPM_Enrollments::POST_TYPE,
					'post_status'      => WPCPM_Enrollments::READ_STATUSES,
					'fields'           => 'ids',
					'numberposts'      => -1,
					'orderby'          => 'ID',
					'order'            => 'ASC',
					'suppress_filters' => true,
				)
			)
		);

		if ( array() === $ids ) {
			return array();
		}

		_prime_post_caches( $ids, false, true );

		sort( $ids );

		$records = array();

		foreach ( $ids as $post_id ) {
			$record = WPCPM_Enrollments::get( $post_id );

			if ( null !== $record && ! $record['removed'] ) {
				$records[] = $record;
			}
		}

		return $records;
	}

	/**
	 * The main contribution team a graduate's report names, as typed.
	 *
	 * @param array $record An enrollment, as `WPCPM_Enrollments::get()` answers it.
	 * @return mixed
	 */
	private static function team( array $record ) {
		return is_array( $record['answers'] ) && isset( $record['answers'][ self::COLUMN_TEAM ] ) ? $record['answers'][ self::COLUMN_TEAM ] : '';
	}

	/**
	 * Who an enrollment is, for the count: its account, else the address it is held by, else its key.
	 *
	 * @param array $record An enrollment, as `WPCPM_Enrollments::get()` answers it.
	 * @return string
	 */
	private static function person( array $record ): string {
		if ( $record['user_id'] > 0 ) {
			return 'account:' . $record['user_id'];
		}

		$email = self::address( $record['email'] );

		return '' !== $email ? 'address:' . $email : 'key:' . $record['key'];
	}

	/**
	 * Whether a program row is a graduate's: the sync's `is_graduate` when the row holds it, else a past student whose
	 * status reads as a graduation, as the sync works it out.
	 *
	 * @param array $program A program row.
	 * @return bool
	 */
	private static function is_graduate( array $program ): bool {
		if ( array_key_exists( 'is_graduate', $program ) ) {
			return ! empty( $program['is_graduate'] );
		}

		$status = isset( $program['program'] ) && is_scalar( $program['program'] ) ? (string) $program['program'] : '';

		return ! empty( $program['is_past'] ) && WPCPM_Program::is_graduation( $status );
	}

	/**
	 * One graduate as the answer gives it, nothing typed left as typed.
	 *
	 * @param mixed $name     The name, as typed.
	 * @param mixed $username The WordPress.org username, as typed.
	 * @param mixed $team     The main contribution team, as typed.
	 * @return array `name`, `username`, `team`.
	 */
	private static function row( $name, $username, $team ): array {
		$username = self::username( $username );
		$name     = self::plain( $name );
		$team     = self::plain( $team );

		if ( '' === $name || self::too_long( $name ) || 1 === preg_match( '#\x40|://|www\.#i', $name ) ) {
			$name = $username;
		}

		if ( self::too_long( $team ) || 1 === preg_match( '#\x40|://#', $team ) ) {
			$team = '';
		}

		return array(
			'name'     => $name,
			'username' => $username,
			'team'     => $team,
		);
	}

	/**
	 * A WordPress.org username only when the typed text plainly was one, or a profile address ending in one: the
	 * mentors sync's own rule, or, without its class, the characters a username holds and nothing else.
	 *
	 * @param mixed $typed What was typed.
	 * @return string The lowercased username, or '' for none.
	 */
	private static function username( $typed ): string {
		if ( class_exists( 'WPCPM_Mentors_Sync' ) ) {
			return (string) WPCPM_Mentors_Sync::typed_username( $typed );
		}

		$typed = is_scalar( $typed ) ? strtolower( trim( (string) $typed ) ) : '';

		return 1 === preg_match( '/^[a-z0-9._-]{1,60}\z/', $typed ) ? $typed : '';
	}

	/**
	 * An email address as two of them are compared.
	 *
	 * @param mixed $typed What was typed.
	 * @return string Lowercased, or '' for none.
	 */
	private static function address( $typed ): string {
		return is_string( $typed ) ? strtolower( trim( $typed ) ) : '';
	}

	/**
	 * Typed text as plain text: no markup, no run of white space, no control character, trimmed.
	 *
	 * @param mixed $value What was typed.
	 * @return string
	 */
	private static function plain( $value ): string {
		$text = sanitize_text_field( is_scalar( $value ) ? (string) $value : '' );

		return trim( (string) preg_replace( '/[\x00-\x1F\x7F]/', '', $text ) );
	}

	/**
	 * Whether a text is longer than an answer holds.
	 *
	 * @param string $text A text.
	 * @return bool
	 */
	private static function too_long( $text ): bool {
		$length = function_exists( 'mb_strlen' ) ? mb_strlen( $text, 'UTF-8' ) : strlen( $text );

		return $length > self::LONGEST;
	}
}
