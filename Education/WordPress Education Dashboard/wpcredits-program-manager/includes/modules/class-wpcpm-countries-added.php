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

	/** Short names people type, as `fold()` leaves them => the name the forms get. */
	const IN_FULL = array(
		'us'        => 'United States',
		'usa'       => 'United States',
		'u s'       => 'United States',
		'u s a'     => 'United States',
		'uk'        => 'United Kingdom',
		'u k'       => 'United Kingdom',
		'gb'        => 'United Kingdom',
		'uae'       => 'United Arab Emirates',
		'u a e'     => 'United Arab Emirates',
		'drc'       => 'Democratic Republic of the Congo',
		'd r c'     => 'Democratic Republic of the Congo',
		'dr congo'  => 'Democratic Republic of the Congo',
		'd r congo' => 'Democratic Republic of the Congo',
	);

	/** Other names of a country, as `fold()` leaves them => one it is known by, folded too. */
	const OTHER = array(
		'united states of america'     => 'united states',
		'great britain'                => 'united kingdom',
		'congo drc'                    => 'democratic republic of congo',
		'congo kinshasa'               => 'democratic republic of congo',
		'congo democratic republic of' => 'democratic republic of congo',
		'congo democratic republic'    => 'democratic republic of congo',
		'congo dem rep'                => 'democratic republic of congo',
		'congo dr'                     => 'democratic republic of congo',
		'congo brazzaville'            => 'republic of congo',
		'congo republic'               => 'republic of congo',
		'congo republic of'            => 'republic of congo',
		'czechia'                      => 'czech republic',
		'czech republic'               => 'czechia',
		'turkiye'                      => 'turkey',
		'burma'                        => 'myanmar',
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

		foreach ( $every as $one => $row ) {
			if ( self::same( $row['name'], $name ) ) {
				$key = (string) $one;
			}
		}

		// The same name typed again corrects how it is written, and any name takes the place of a short one as "Uk".
		// Another name of the country leaves the one its records show.
		$had           = '' === $key ? '' : self::fold( $every[ $key ]['name'] );
		$keeps         = '' !== $had && self::fold( $name ) !== $had && ! isset( self::IN_FULL[ $had ] );
		$key           = '' === $key ? WPCPM_People_Keys::mint_country() : $key;
		$every[ $key ] = array(
			'name'   => $keeps ? $every[ $key ]['name'] : ( self::IN_FULL[ self::fold( $name ) ] ?? self::written( $name ) ),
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
	 * whichever of the two the list has. "Congo" is not "Congo (DRC)": another country goes by that name.
	 *
	 * @param string $country The country's name, as a list has it.
	 * @param string $name    The name.
	 * @return bool
	 */
	private static function same( string $country, string $name ): bool {
		$names = array_merge( self::both_names( $country ), array_diff( array_map( array( __CLASS__, 'fold' ), self::parts( $country ) ), array( 'congo' ) ) );
		$typed = self::both_names( $name );
		$parts = array_map( array( __CLASS__, 'both_names' ), self::parts( $name ) );

		// The same two names the other way round: "Swaziland (Eswatini)".
		if ( array() !== $parts && array() !== self::parts( $country ) && array( $parts[1][0], $parts[0][0] ) === array_map( array( __CLASS__, 'fold' ), self::parts( $country ) ) ) {
			return true;
		}

		// "Turkey (Türkiye)": brackets count when they hold a second name of the country. In "Hong Kong (China)" and in
		// "Korea (North)" they say something else.
		if ( array() !== $parts && array() !== array_intersect( $parts[0], $parts[1] ) ) {
			$typed = array_merge( $typed, $parts[0], $parts[1] );
		}

		return array() !== array_intersect( $typed, $names );
	}

	/**
	 * The name before the brackets and the one in them.
	 *
	 * @param string $name The name.
	 * @return string[] Both, or none for a name without brackets.
	 */
	private static function parts( string $name ): array {
		return 1 === preg_match( '/\A([^()]+)\(([^()]+)\)\z/u', trim( $name ), $both ) ? array( $both[1], $both[2] ) : array();
	}

	/**
	 * A name as `fold()` leaves it, and the other one it has in `IN_FULL` or `OTHER`.
	 *
	 * @param string $name The name.
	 * @return string[]
	 */
	private static function both_names( string $name ): array {
		$fold = self::fold( $name );

		return array( $fold, isset( self::IN_FULL[ $fold ] ) ? self::fold( self::IN_FULL[ $fold ] ) : ( self::OTHER[ $fold ] ?? $fold ) );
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
