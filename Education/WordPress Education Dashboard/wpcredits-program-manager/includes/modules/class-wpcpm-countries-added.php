<?php
/**
 * The countries an Administrator added to the forms.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Countries beside the list the site was given (`WPCPM_Countries`), each with its region.
 *
 * `WPCPM_Countries` joins them to its own: every form offers them, and every screen reads their names. One that is taken
 * off leaves the forms only. The schools and people that hold it store its key, so its name has to go on answering.
 */
final class WPCPM_Countries_Added {

	/** The option: country key => `array( 'name', 'region', 'off' )`. Never autoloaded. */
	const OPTION = 'wpcpm_countries_added';

	/** As long as a name may be. */
	const LONGEST = 60;

	/** Short names people type, as `fold()` leaves them => the name in full, folded too. */
	const SHORT = array(
		'usa'                      => 'united states',
		'us'                       => 'united states',
		'u s a'                    => 'united states',
		'u s'                      => 'united states',
		'united states of america' => 'united states',
		'uk'                       => 'united kingdom',
		'u k'                      => 'united kingdom',
		'great britain'            => 'united kingdom',
		'uae'                      => 'united arab emirates',
		'drc'                      => 'democratic republic of congo',
		'dr congo'                 => 'democratic republic of congo',
		'czechia'                  => 'czech republic',
		'czech republic'           => 'czechia',
		'turkiye'                  => 'turkey',
	);

	/** The words inside a name that take no capital. */
	const SMALL = array( 'and', 'of', 'the' );

	/**
	 * Every one that was ever added, the ones taken off among them.
	 *
	 * @return array<string, array{name:string,region:string,off:bool}> Key => row.
	 */
	public static function every(): array {
		$stored = get_option( self::OPTION, array() );
		$out    = array();

		foreach ( is_array( $stored ) ? $stored : array() as $key => $row ) {
			$name = is_array( $row ) && isset( $row['name'] ) && is_string( $row['name'] ) ? trim( $row['name'] ) : '';

			if ( '' === $name || ! WPCPM_People_Keys::is_country( $key ) ) {
				continue;
			}

			$out[ (string) $key ] = array(
				'name'   => $name,
				'region' => isset( $row['region'] ) && is_string( $row['region'] ) ? $row['region'] : '',
				'off'    => ! empty( $row['off'] ),
			);
		}

		return $out;
	}

	/**
	 * The ones the forms offer, A to Z.
	 *
	 * @return array<string, array{name:string,region:string,off:bool}> Key => row.
	 */
	public static function listed(): array {
		$listed = array_filter(
			self::every(),
			static function ( $row ) {
				return ! $row['off'];
			}
		);

		uasort(
			$listed,
			static function ( $one, $other ) {
				return strcasecmp( remove_accents( $one['name'] ), remove_accents( $other['name'] ) );
			}
		);

		return $listed;
	}

	/**
	 * One that was added, taken off or not.
	 *
	 * @param string $key Its key.
	 * @return array{name:string,region:string,off:bool}|null
	 */
	public static function row( string $key ): ?array {
		return self::every()[ $key ] ?? null;
	}

	/**
	 * Put a country on every form. One that was taken off comes back under the key it had, in the region given now.
	 *
	 * @param string $name   Its name, as typed.
	 * @param string $region A key of `WPCPM_Institution_Areas::regions()`.
	 * @return string `added`; `listed` when the forms have it; `no-name`, `letters`, `long` or `no-region` for what was
	 *                refused; or `failed` when the site did not save it.
	 */
	public static function add( string $name, string $region ): string {
		$name    = self::typed( $name );
		$problem = self::problem( $name );

		if ( '' !== $problem ) {
			return $problem;
		}

		if ( '' !== self::known( $name ) ) {
			return 'listed';
		}

		if ( ! isset( WPCPM_Institution_Areas::regions()[ $region ] ) ) {
			return 'no-region';
		}

		$every = self::every();
		$key   = '';

		foreach ( $every as $had => $row ) {
			if ( self::same( $row['name'], $name ) ) {
				$key = (string) $had;
			}
		}

		// The same name typed again corrects how it is written. Another name of the country leaves the one its records show.
		$keeps         = '' !== $key && self::fold( $every[ $key ]['name'] ) !== self::fold( $name );
		$key           = '' === $key ? WPCPM_People_Keys::mint_country() : $key;
		$every[ $key ] = array(
			'name'   => $keeps ? $every[ $key ]['name'] : self::written( $name ),
			'region' => $region,
			'off'    => false,
		);

		if ( ! update_option( self::OPTION, $every, false ) ) {
			return 'failed';
		}

		// One that was moved before it was taken off goes where it is put now, not where it was moved to then.
		if ( WPCPM_Institution_Areas::region_of( $key ) !== $region ) {
			WPCPM_Settings::patch(
				array(
					WPCPM_Institution_Areas::SETTING_REGIONS => array(
						'move_country' => $key,
						'move_region'  => '',
					),
				)
			);
		}

		return 'added';
	}

	/**
	 * Take an added country off the forms. What holds it keeps it, and its name.
	 *
	 * @param string $key Its key.
	 * @return string `removed`, `unknown` when it is not among the added ones on the forms, or `failed`.
	 */
	public static function remove( string $key ): string {
		$every = self::every();

		if ( ! isset( $every[ $key ] ) || $every[ $key ]['off'] ) {
			return 'unknown';
		}

		$every[ $key ]['off'] = true;

		return update_option( self::OPTION, $every, false ) ? 'removed' : 'failed';
	}

	/**
	 * The name on the forms that a name is: itself, in another case, without its accents, with "&" for "and", one of the
	 * two names of "Myanmar (Burma)", or a short name as "USA".
	 *
	 * @param string $name The name.
	 * @return string '' for one the forms lack.
	 */
	public static function known( string $name ): string {
		foreach ( WPCPM_Countries::options() as $one ) {
			if ( self::same( (string) $one, $name ) ) {
				return (string) $one;
			}
		}

		return '';
	}

	/**
	 * Whether a name is a country's: its whole name, one of the two of "Myanmar (Burma)", or another name of it,
	 * whichever of the two the list has.
	 *
	 * @param string $country The country's name, as a list has it.
	 * @param string $name    The name.
	 * @return bool
	 */
	private static function same( string $country, string $name ): bool {
		$names = self::both_names( $country );

		if ( 1 === preg_match( '/\A([^()]+)\(([^()]+)\)\z/u', trim( $country ), $both ) ) {
			$names[] = self::fold( $both[1] );
			$names[] = self::fold( $both[2] );
		}

		return array() !== array_intersect( self::both_names( $name ), $names );
	}

	/**
	 * A name as `fold()` leaves it, and the other one it has in `SHORT`.
	 *
	 * @param string $name The name.
	 * @return string[]
	 */
	private static function both_names( string $name ): array {
		$fold = self::fold( $name );

		return array( $fold, self::SHORT[ $fold ] ?? $fold );
	}

	/**
	 * What is wrong with a typed name.
	 *
	 * @param string $name The name, out of `typed()`.
	 * @return string '', or `no-name`, `letters` or `long`.
	 */
	private static function problem( string $name ): string {
		if ( '' === $name ) {
			return 'no-name';
		}

		if ( 1 !== preg_match( '/\A\p{L}[\p{L}\p{M} \'().,&-]*\z/u', $name ) ) {
			return 'letters';
		}

		return mb_strlen( $name, 'UTF-8' ) > self::LONGEST ? 'long' : '';
	}

	/**
	 * A name without what a keyboard puts in by itself: more than one space, a curly apostrophe, the longer hyphens.
	 *
	 * @param string $name What was typed.
	 * @return string
	 */
	private static function typed( string $name ): string {
		return trim( (string) preg_replace( array( '/\s+/u', '/[\x{2018}\x{2019}]/u', '/[\x{2010}-\x{2013}]/u' ), array( ' ', "'", '-' ), $name ) );
	}

	/**
	 * A name as the list writes them: one typed all in capitals or all in small letters gets a capital first letter in each
	 * word but the small ones. Any other spelling stays, and so does a name in a script without capitals.
	 *
	 * @param string $name The name.
	 * @return string
	 */
	private static function written( string $name ): string {
		if ( ! in_array( $name, array( mb_strtolower( $name, 'UTF-8' ), mb_strtoupper( $name, 'UTF-8' ) ), true ) ) {
			return $name;
		}

		$first = true;

		return (string) preg_replace_callback(
			'/(\p{L})([\p{L}\p{M}\']*)/u',
			static function ( $word ) use ( &$first ) {
				$small = ! $first && in_array( mb_strtolower( $word[0], 'UTF-8' ), self::SMALL, true );
				$first = false;

				return ( $small ? mb_strtolower( $word[1], 'UTF-8' ) : mb_convert_case( $word[1], MB_CASE_TITLE, 'UTF-8' ) ) . mb_strtolower( $word[2], 'UTF-8' );
			},
			$name
		);
	}

	/**
	 * A name as it is compared: case, accents, signs and the small words aside, and "St." read as "Saint".
	 *
	 * @param string $name The name.
	 * @return string
	 */
	private static function fold( string $name ): string {
		$words = (array) preg_split( '/[^\p{L}\p{M}]+/u', mb_strtolower( remove_accents( self::typed( $name ) ), 'UTF-8' ), -1, PREG_SPLIT_NO_EMPTY );
		$words = array_map(
			static function ( $word ) {
				return 'st' === $word ? 'saint' : $word;
			},
			array_diff( $words, array( 'and', 'the' ) )
		);

		return implode( ' ', $words );
	}
}
