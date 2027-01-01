<?php
/**
 * The shapes of an enrollment key and a mentor key, and the site's own keys.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What an enrollment key and a mentor key look like, and how the site mints its own.
 *
 * **Two sources of keys.** A student or mentor that came from Airtable keeps its record ID,
 * `rec` and 14 letters and digits, as its key. A row the site makes itself gets a key of
 * the same length minted here: `enr` for an enrollment, `mnt` for a mentor record. So an
 * enrollment key is `rec` or `enr` and 14, a mentor key is `rec` or `mnt` and 14, and a key
 * the site minted is `enr` or `mnt` and 14. The same length keeps every route and column
 * that holds a record ID today, such as the Student Report Card's `/report/<record>`, able
 * to hold the site's own keys too.
 *
 * **The patterns end in `\z`, not `$`.** `$` also matches before a trailing newline, so
 * `WPCPM_Airtable::RECORD_ID_PATTERN` takes one; these do not, as `WPCPM_Sponsors_Index`'
 * pattern does not. A value that is not a string is no key.
 *
 * **Minting does not check for a clash.** 62 to the 14th power is far past any count of
 * rows this site holds; the writer that stores a minted key refuses a key already held.
 * Each character is drawn with `random_int()`, never with `rand()` or `uniqid()`.
 *
 * **Nothing here writes.** The class only answers and mints. It also holds the one name
 * of the post status a removed row moves to, so every class that reads or writes the
 * record names the status the same way.
 */
final class WPCPM_People_Keys {

	/** An enrollment key: an Airtable Students record ID, or the site's own `enr` key. */
	const ENROLLMENT_PATTERN = '/^(rec|enr)[A-Za-z0-9]{14}\z/';

	/** A mentor key: an Airtable Mentors record ID, or the site's own `mnt` key. */
	const MENTOR_PATTERN = '/^(rec|mnt)[A-Za-z0-9]{14}\z/';

	/** A key the site minted, of either kind. */
	const SITE_PATTERN = '/^(enr|mnt)[A-Za-z0-9]{14}\z/';

	/** The post status of a removed row, an Administrator's command only. Closed by the plan. */
	const STATUS_REMOVED = 'wpcpm_removed';

	/**
	 * Whether a value is an enrollment key.
	 *
	 * @param mixed $value The value to test.
	 * @return bool
	 */
	public static function is_enrollment_key( $value ): bool {
		return is_string( $value ) && 1 === preg_match( self::ENROLLMENT_PATTERN, $value );
	}

	/**
	 * Whether a value is a mentor key.
	 *
	 * @param mixed $value The value to test.
	 * @return bool
	 */
	public static function is_mentor_key( $value ): bool {
		return is_string( $value ) && 1 === preg_match( self::MENTOR_PATTERN, $value );
	}

	/**
	 * Whether a value is a key the site minted, of either kind.
	 *
	 * @param mixed $value The value to test.
	 * @return bool
	 */
	public static function is_site_key( $value ): bool {
		return is_string( $value ) && 1 === preg_match( self::SITE_PATTERN, $value );
	}

	/**
	 * A new enrollment key: `enr` and 14 random characters.
	 *
	 * @return string
	 * @throws Exception From `random_int()`, when the system has no source of randomness.
	 */
	public static function mint_enrollment(): string {
		return 'enr' . self::tail();
	}

	/**
	 * A new mentor key: `mnt` and 14 random characters.
	 *
	 * @return string
	 * @throws Exception From `random_int()`, when the system has no source of randomness.
	 */
	public static function mint_mentor(): string {
		return 'mnt' . self::tail();
	}

	/**
	 * A new institution's record ID, made by the site: `recSite` and 10 random characters.
	 *
	 * The length and the first three letters are an Airtable record ID's on purpose: every test of an institution's ID
	 * (`WPCPM_Mentors_Sync::is_record_id()`) goes on taking both kinds, the IDs the schools have today stay as they
	 * are, and `Site` tells a reader where this one was made.
	 *
	 * Never the ID of an institution the site already lists: the callers take a row under the ID they are given for
	 * their own, so an ID drawn twice would join a new school to another one. Drawn again until it is free.
	 *
	 * @return string
	 * @throws Exception From `random_int()`, when the system has no source of randomness.
	 */
	public static function mint_institution(): string {
		do {
			$record_id = 'recSite' . substr( self::tail(), 0, 10 );
		} while ( class_exists( 'WPCPM_Institutions_Index' ) && WPCPM_Institutions_Index::has( $record_id ) );

		return $record_id;
	}

	/**
	 * Whether a value is a country's key: an ID the list was given with, or one the site made.
	 *
	 * @param mixed $value The value to test.
	 * @return bool
	 */
	public static function is_country( $value ): bool {
		return is_string( $value ) && WPCPM_Mentors_Sync::is_record_id( $value );
	}

	/**
	 * The key of a country an Administrator adds: `recSite` and 10 random characters, as an institution's. Drawn again
	 * until no country has it.
	 *
	 * @return string
	 * @throws Exception From `random_int()`, when the system has no source of randomness.
	 */
	public static function mint_country(): string {
		do {
			$key = 'recSite' . substr( self::tail(), 0, 10 );
		} while ( '' !== WPCPM_Countries::name_of( $key ) );

		return $key;
	}

	/**
	 * Fourteen characters, each drawn from the 62 letters and digits.
	 *
	 * @return string
	 * @throws Exception From `random_int()`, when the system has no source of randomness.
	 */
	private static function tail(): string {
		$alphabet = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
		$out      = '';
		for ( $i = 0; $i < 14; $i++ ) {
			$out .= $alphabet[ random_int( 0, 61 ) ];
		}
		return $out;
	}
}
