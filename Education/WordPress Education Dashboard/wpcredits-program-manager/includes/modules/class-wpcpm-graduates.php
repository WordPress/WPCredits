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
 */
final class WPCPM_Graduates {

	/** The filter Student Impact asks: any value in, the answer out. */
	const FILTER = 'wpcpm_graduates';

	/** The report answer a graduate's team is read from on the record (`WPCPM_People_Fill::COLUMNS`). */
	private const COLUMN_TEAM = 'Main Contribution Team';

	/** The longest name or team answered, in characters. */
	private const LONGEST = 100;

	/**
	 * Answer the filter.
	 */
	public static function init(): void {
		add_filter( self::FILTER, array( __CLASS__, 'answer' ) );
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
		$found   = $on_site ? self::from_record() : self::from_copies();
		$rows    = array_values( $found['rows'] );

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
	 * Every graduate the copies hold: the accounts that hold a program row, in one query, each row read as stored.
	 *
	 * @return array `count` (graduate accounts) and `rows` (those with a username).
	 */
	private static function from_copies(): array {
		$users = get_users(
			array(
				'number'     => -1,
				'fields'     => 'ID',
				'meta_query' => array(
					array(
						'key'     => WPCPM_Students_Sync::META_PROGRAM,
						'compare' => 'EXISTS',
					),
				),
			)
		);

		// An `'ID'` query answers `stdClass` rows on this program's site, so each is read through `id_of()`.
		$ids   = array_values( array_filter( array_map( array( 'WPCPM_Roles', 'id_of' ), (array) $users ) ) );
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
	 * Every graduate the record holds: the live enrollments at Graduated, in one query, their posts and meta primed.
	 *
	 * @return array `count` (people) and `rows` (one a username, from the newest enrollment).
	 */
	private static function from_record(): array {
		$ids = get_posts(
			array(
				'post_type'        => WPCPM_Enrollments::POST_TYPE,
				'post_status'      => WPCPM_Enrollments::READ_STATUSES,
				'meta_key'         => WPCPM_Enrollments::META_STATE,
				'meta_value'       => WPCPM_Enrollment_States::GRADUATED,
				'fields'           => 'ids',
				'numberposts'      => -1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
			)
		);
		$ids = array_map( 'intval', (array) $ids );

		if ( array() === $ids ) {
			return array(
				'count' => 0,
				'rows'  => array(),
			);
		}

		_prime_post_caches( $ids, false, true );

		// The newest enrollment last, so its row is the one a username keeps.
		sort( $ids );

		$people = array();
		$rows   = array();

		foreach ( $ids as $post_id ) {
			$record = WPCPM_Enrollments::get( $post_id );

			// The database compares a meta value without regard to letter case; a state is compared exactly.
			if ( null === $record || $record['removed'] || WPCPM_Enrollment_States::GRADUATED !== $record['state'] ) {
				continue;
			}

			$people[ self::person( $record ) ] = true;

			$team = is_array( $record['answers'] ) && isset( $record['answers'][ self::COLUMN_TEAM ] ) ? $record['answers'][ self::COLUMN_TEAM ] : '';
			$row  = self::row( $record['name'], $record['username'], $team );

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
	 * Who an enrollment is, for the count: its account, else the address it is held by, else its key.
	 *
	 * @param array $record An enrollment, as `WPCPM_Enrollments::get()` answers it.
	 * @return string
	 */
	private static function person( array $record ): string {
		if ( $record['user_id'] > 0 ) {
			return 'account:' . $record['user_id'];
		}

		$email = is_string( $record['email'] ) ? strtolower( trim( $record['email'] ) ) : '';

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
