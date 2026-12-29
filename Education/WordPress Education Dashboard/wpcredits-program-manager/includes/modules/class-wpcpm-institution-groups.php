<?php
/**
 * Which institution a school record is part of, and the one map every count of institutions reads.
 *
 * Two departments of one university that applied apart are two records, each with its own contact, students and
 * agreement. An Administrator says what a record is part of, and from then on every figure and public list counts
 * the institution once, under its own name.
 *
 * - **Where it is kept.** One string on the record's row in the institutions index, `part_of`: nothing (the record
 *   stands alone), another record's ID (the institution has a record of its own), or `name:` and a name (it has
 *   none; the name is kept by the records that hold it, and by nothing else).
 * - **One level only.** A record that others are part of is part of nothing, and nothing is part of itself.
 *   `clean()` refuses what breaks that, and `of_rows()` reads what breaks it anyway (a record since deleted, a
 *   value written some other way) as standing alone, so a stored value that makes no sense never breaks a count.
 * - **One rule, asked by everyone.** A counter asks `key_of()` and `name_of()`, or `of_rows()` for rows of its
 *   own, and holds no rule of its own about departments.
 * - **A name is never made twice.** A name typed that is a record's, or a kept name's, by case, accents and spaces
 *   becomes that one.
 *
 * All static. The map of the index is kept for the request and follows the index when its rows change.
 *
 * @package WPCredits_Program_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The institution a school record is part of.
 */
class WPCPM_Institution_Groups {

	/** The index row's key holding what a record is part of. */
	const ROW_KEY = 'part_of';

	/** A stored value that is a kept name: this, then the name as typed. */
	const NAME_PREFIX = 'name:';

	/** What the field posts for a name typed that is not on its list: this, then the name. */
	const NEW_PREFIX = 'new:';

	/** The most characters a kept name holds. */
	const MAX_NAME = 200;

	/** The four classes whose kept answers count institutions, each by its `TRANSIENT`. */
	private const KEPT_FIGURES = array( 'WPCPM_Program_Stats', 'WPCPM_Program_Figures_Feed', 'WPCPM_Partner_Places_Feed', 'WPCPM_Mentor_Impact' );

	/**
	 * The map of the index, for this request.
	 *
	 * @var array|null
	 */
	private static $map = null;

	/**
	 * The rows that map was made of.
	 *
	 * @var array|null
	 */
	private static $seen = null;

	/**
	 * Each record's institution, worked out from rows alone.
	 *
	 * @param array $rows Record ID => row, as the institutions index holds them. What is no array is left out.
	 * @return array Record ID => `key` (the institution's: a record ID, or `name:` and the kept name folded), `name`
	 *               (the institution's, trimmed) and `part` (whether the record is part of an institution that is not
	 *               itself), in the order given. A kept name that a record carries reads as that record.
	 */
	public static function of_rows( array $rows ): array {
		$names  = array();
		$values = array();

		foreach ( $rows as $id => $row ) {
			if ( is_array( $row ) ) {
				$names[ (string) $id ]  = isset( $row['name'] ) && is_scalar( $row['name'] ) ? trim( (string) $row['name'] ) : '';
				$values[ (string) $id ] = self::held( $row );
			}
		}

		// The name a kept name is shown by: as the smallest record ID holds it, so it does not move with the order.
		$kept = array();
		$ids  = array_keys( $values );
		sort( $ids, SORT_STRING );

		foreach ( $ids as $id ) {
			if ( self::is_name( $values[ $id ] ) ) {
				$text = substr( $values[ $id ], strlen( self::NAME_PREFIX ) );
				$fold = self::fold( $text );

				if ( ! isset( $kept[ $fold ] ) ) {
					$kept[ $fold ] = $text;
				}
			}
		}

		// A kept name that a record carries is that record: the departments linked by name before the institution had a
		// record of its own, and those linked to the record since, are one institution. The record is part of nothing
		// itself; of several that carry the name, the smallest record ID.
		$carried = array();

		foreach ( $ids as $id ) {
			if ( '' !== $names[ $id ] && ! self::means( $id, $values ) ) {
				$fold = self::fold( $names[ $id ] );

				if ( ! isset( $carried[ $fold ] ) ) {
					$carried[ $fold ] = $id;
				}
			}
		}

		$map = array();

		foreach ( $values as $id => $value ) {
			$id    = (string) $id;
			$entry = array(
				'key'  => $id,
				'name' => $names[ $id ],
				'part' => false,
			);

			if ( self::is_name( $value ) ) {
				$fold  = self::fold( substr( $value, strlen( self::NAME_PREFIX ) ) );
				$entry = array(
					'key'  => self::NAME_PREFIX . $fold,
					'name' => $kept[ $fold ],
					'part' => true,
				);

				if ( isset( $carried[ $fold ] ) ) {
					$entry = array(
						'key'  => $carried[ $fold ],
						'name' => $names[ $carried[ $fold ] ],
						'part' => true,
					);
				}
			} elseif ( self::means( $id, $values ) && ! self::means( $value, $values ) && '' !== $names[ $value ] ) {
				// One level only: the record it names is part of nothing itself. And it has a name: a record with none
				// is no institution to be part of, so every figure and every list reads its department as alone.
				$entry = array(
					'key'  => $value,
					'name' => $names[ $value ],
					'part' => true,
				);
			}

			$map[ $id ] = $entry;
		}

		return $map;
	}

	/**
	 * `of_rows()` of the institutions index, kept for the request.
	 *
	 * @return array
	 */
	public static function map(): array {
		$rows = WPCPM_Institutions_Index::rows();

		if ( null === self::$map || $rows !== self::$seen ) {
			self::$seen = $rows;
			self::$map  = self::of_rows( $rows );
		}

		return self::$map;
	}

	/**
	 * Drop this request's map.
	 */
	public static function forget(): void {
		self::$map  = null;
		self::$seen = null;
	}

	/**
	 * The key of a record's institution.
	 *
	 * @param mixed $record_id A school's record ID.
	 * @return string The record ID itself for a record that stands alone or that the index does not hold.
	 */
	public static function key_of( $record_id ): string {
		$record_id = is_scalar( $record_id ) ? trim( (string) $record_id ) : '';
		$map       = '' !== $record_id ? self::map() : array();

		return isset( $map[ $record_id ] ) ? $map[ $record_id ]['key'] : $record_id;
	}

	/**
	 * The name a record's institution is shown by.
	 *
	 * @param mixed  $record_id A school's record ID.
	 * @param string $own       The record's own name, as the caller has it.
	 * @return string `$own` for a record that stands alone or that the index does not hold.
	 */
	public static function name_of( $record_id, $own = '' ): string {
		$record_id = is_scalar( $record_id ) ? trim( (string) $record_id ) : '';
		$map       = '' !== $record_id ? self::map() : array();

		return isset( $map[ $record_id ] ) && $map[ $record_id ]['part'] ? $map[ $record_id ]['name'] : (string) $own;
	}

	/**
	 * The records of one institution.
	 *
	 * @param mixed $key An institution's key, as `key_of()` answers.
	 * @return string[] Record IDs: the institution's own record first, then by name and by ID.
	 */
	public static function members( $key ): array {
		$key  = is_scalar( $key ) ? trim( (string) $key ) : '';
		$rows = WPCPM_Institutions_Index::rows();
		$own  = array();
		$rest = array();

		foreach ( '' !== $key ? self::map() : array() as $id => $entry ) {
			if ( $entry['key'] !== $key ) {
				continue;
			}

			if ( (string) $id === $key ) {
				$own[] = (string) $id;
			} else {
				$rest[ (string) $id ] = self::fold( isset( $rows[ $id ]['name'] ) && is_scalar( $rows[ $id ]['name'] ) ? (string) $rows[ $id ]['name'] : '' );
			}
		}

		uksort(
			$rest,
			static function ( $a, $b ) use ( $rest ) {
				$by_name = strcmp( $rest[ $a ], $rest[ $b ] );

				return 0 !== $by_name ? $by_name : strcmp( (string) $a, (string) $b );
			}
		);

		return array_merge( $own, array_map( 'strval', array_keys( $rest ) ) );
	}

	/**
	 * What a record is part of, as the value to store and to offer: only while it makes sense.
	 *
	 * @param mixed $record_id A school's record ID.
	 * @return string '' for a record that stands alone, the institution's record ID, or `name:` and the name as kept.
	 */
	public static function stored_of( $record_id ): string {
		$record_id = is_scalar( $record_id ) ? trim( (string) $record_id ) : '';
		$map       = '' !== $record_id ? self::map() : array();

		return isset( $map[ $record_id ] ) ? self::stored( $map[ $record_id ] ) : '';
	}

	/**
	 * Both ways of every record at once, worked out from rows alone: what it is part of, and what is part of it. For
	 * a reader of every school, which would otherwise ask the index again for each.
	 *
	 * @param array $rows Record ID => row, as the institutions index holds them. What is no array is left out.
	 * @return array Record ID => `part_of` (as `stored_of()` answers) and `departments` (the record IDs that are part
	 *               of it, as `members()` orders them, without the record itself), in the order given.
	 */
	public static function links( array $rows ): array {
		$map   = self::of_rows( $rows );
		$links = array();
		$parts = array();

		foreach ( $map as $id => $entry ) {
			$id           = (string) $id;
			$links[ $id ] = array(
				'part_of'     => self::stored( $entry ),
				'departments' => array(),
			);

			// A department of a record; a kept name has no record to list them on.
			if ( $entry['part'] && ! self::is_name( $entry['key'] ) ) {
				$parts[ $entry['key'] ][ $id ] = self::fold( isset( $rows[ $id ]['name'] ) && is_scalar( $rows[ $id ]['name'] ) ? (string) $rows[ $id ]['name'] : '' );
			}
		}

		foreach ( $parts as $key => $names ) {
			if ( ! isset( $links[ $key ] ) ) {
				continue;
			}

			uksort(
				$names,
				static function ( $a, $b ) use ( $names ) {
					$by_name = strcmp( $names[ $a ], $names[ $b ] );

					return 0 !== $by_name ? $by_name : strcmp( (string) $a, (string) $b );
				}
			);

			$links[ $key ]['departments'] = array_map( 'strval', array_keys( $names ) );
		}

		return $links;
	}

	/**
	 * The value to store for one entry of the map.
	 *
	 * @param array $entry An entry of `of_rows()`.
	 * @return string As `stored_of()` answers.
	 */
	private static function stored( array $entry ): string {
		if ( empty( $entry['part'] ) ) {
			return '';
		}

		return self::is_name( $entry['key'] ) ? self::NAME_PREFIX . $entry['name'] : (string) $entry['key'];
	}

	/**
	 * What the field offers a record: every institution it may be part of.
	 *
	 * @param mixed $record_id The record the field is drawn for.
	 * @return array Value to store => name: each record that is not this one, is part of no other and has a name, and
	 *               each kept name in use; by name, whatever the case.
	 */
	public static function choices( $record_id ): array {
		$record_id = is_scalar( $record_id ) ? trim( (string) $record_id ) : '';
		$choices   = array();

		foreach ( self::map() as $id => $entry ) {
			if ( $entry['part'] ) {
				if ( self::is_name( $entry['key'] ) ) {
					$choices[ self::NAME_PREFIX . $entry['name'] ] = $entry['name'];
				}
			} elseif ( (string) $id !== $record_id && '' !== $entry['name'] ) {
				$choices[ (string) $id ] = $entry['name'];
			}
		}

		uksort(
			$choices,
			static function ( $a, $b ) use ( $choices ) {
				$by_name = strcmp( self::fold( $choices[ $a ] ), self::fold( $choices[ $b ] ) );

				return 0 !== $by_name ? $by_name : strcmp( (string) $a, (string) $b );
			}
		);

		return $choices;
	}

	/**
	 * What the field posted, as the value to store.
	 *
	 * @param mixed $posted '' (stands alone), a record ID, a kept name (`name:` and the name) or a name typed (`new:`
	 *                      and the name).
	 * @param mixed $record_id    The record it was posted for.
	 * @return string|WP_Error '' | a record ID | `name:` and the name; or the refusal, its message for the field.
	 */
	public static function clean( $posted, $record_id ) {
		$posted    = is_string( $posted ) ? trim( $posted ) : '';
		$record_id = is_scalar( $record_id ) ? trim( (string) $record_id ) : '';

		if ( '' === $posted ) {
			return '';
		}

		$rows   = WPCPM_Institutions_Index::rows();
		$map    = self::map();
		$values = array();

		foreach ( $rows as $id => $row ) {
			if ( is_array( $row ) ) {
				$values[ (string) $id ] = self::held( $row );
			}
		}

		$typed = null;

		foreach ( array( self::NEW_PREFIX, self::NAME_PREFIX ) as $prefix ) {
			if ( 0 === strpos( $posted, $prefix ) ) {
				$typed = self::tidy( substr( $posted, strlen( $prefix ) ) );
				break;
			}
		}

		if ( null !== $typed ) {
			if ( '' === $typed ) {
				return self::refusal( 'unknown' );
			}

			if ( self::length( $typed ) > self::MAX_NAME ) {
				return self::refusal( 'long' );
			}

			$fold   = self::fold( $typed );
			$record = self::record_named( $fold, $record_id, $rows, $map );

			if ( '' === $record ) {
				if ( self::has_parts( $record_id, $map ) ) {
					return self::refusal( 'has_parts' );
				}

				// A name is never made twice: one already kept is the name as kept.
				foreach ( $map as $entry ) {
					if ( self::NAME_PREFIX . $fold === $entry['key'] ) {
						return self::NAME_PREFIX . $entry['name'];
					}
				}

				return self::NAME_PREFIX . $typed;
			}

			// A name on record is that record.
			$posted = $record;
		}

		if ( ! WPCPM_Mentors_Sync::is_record_id( $posted ) ) {
			return self::refusal( 'unknown' );
		}

		if ( $posted === $record_id ) {
			return self::refusal( 'self' );
		}

		// A record the site does not hold, or one with no name: no institution to be part of.
		if ( ! isset( $map[ $posted ] ) || '' === ( isset( $rows[ $posted ]['name'] ) && is_scalar( $rows[ $posted ]['name'] ) ? trim( (string) $rows[ $posted ]['name'] ) : '' ) ) {
			return self::refusal( 'unknown' );
		}

		if ( self::has_parts( $record_id, $map ) ) {
			return self::refusal( 'has_parts' );
		}

		if ( self::means( $posted, $values ) ) {
			return self::refusal( 'level', isset( $rows[ $posted ]['name'] ) && is_scalar( $rows[ $posted ]['name'] ) ? trim( (string) $rows[ $posted ]['name'] ) : '' );
		}

		return $posted;
	}

	/**
	 * A stored value as words.
	 *
	 * @param mixed $stored '' | a record ID | `name:` and a name.
	 * @return string The institution's name; '' for nothing and for a record the index does not hold.
	 */
	public static function label( $stored ): string {
		$stored = is_string( $stored ) ? trim( $stored ) : '';

		if ( self::is_name( $stored ) ) {
			$text = self::tidy( substr( $stored, strlen( self::NAME_PREFIX ) ) );
			$key  = self::NAME_PREFIX . self::fold( $text );

			foreach ( self::map() as $entry ) {
				if ( $entry['key'] === $key ) {
					return $entry['name'];
				}
			}

			return $text;
		}

		$row = '' !== $stored ? WPCPM_Institutions_Index::row( $stored ) : null;

		return is_array( $row ) && isset( $row['name'] ) && is_scalar( $row['name'] ) ? trim( (string) $row['name'] ) : '';
	}

	/**
	 * "Part of <institution>", the words under a department's name in a list an Administrator works from.
	 *
	 * @param mixed       $record_id A school's record ID.
	 * @param string|null $stored    What the record is part of, when the caller already holds it (as `stored_of()`
	 *                               answers, a school's `part_of` among its Talks facts): the map is then not asked.
	 * @return string Escaped markup, the name breakable; '' for a record that stands alone, for an institution's own
	 *                record, for an institution with no name and for a key that is no record's, a lead's among them.
	 */
	public static function part_words( $record_id, $stored = null ): string {
		if ( is_string( $stored ) ) {
			$name = '' !== trim( $stored ) ? self::label( $stored ) : '';
		} else {
			$record_id = is_scalar( $record_id ) ? trim( (string) $record_id ) : '';
			$map       = '' !== $record_id ? self::map() : array();
			$entry     = isset( $map[ $record_id ] ) && $map[ $record_id ]['part'] ? $map[ $record_id ] : null;
			$name      = '';

			// An institution with a record is named by that record alone, and by nothing when it has no name.
			if ( null !== $entry ) {
				$name = self::is_name( $entry['key'] ) ? $entry['name'] : ( isset( $map[ $entry['key'] ] ) ? $map[ $entry['key'] ]['name'] : '' );
			}
		}

		if ( '' === $name ) {
			return '';
		}

		/* translators: %s: the name of the institution a school is a department of. */
		return sprintf( esc_html__( 'Part of %s', 'wpcredits-program-manager' ), WPCPM_UI::breakable( $name ) );
	}

	/**
	 * Those words as the second line of a table's cell (`WPCPM_UI::cell_sub()`), to print after the school's name.
	 *
	 * @param mixed       $record_id A school's record ID.
	 * @param string|null $stored    As `part_words()` takes it.
	 * @return string Escaped markup, or '' when there is no line.
	 */
	public static function part_line( $record_id, $stored = null ): string {
		$words = self::part_words( $record_id, $stored );

		return '' !== $words ? WPCPM_UI::cell_sub( '', $words ) : '';
	}

	/**
	 * Drop the site's kept answers that count institutions, so a change shows in every figure at once and not when
	 * each answer's time runs out.
	 */
	public static function drop_kept_figures(): void {
		foreach ( self::KEPT_FIGURES as $class ) {
			if ( class_exists( $class, false ) && defined( $class . '::TRANSIENT' ) ) {
				delete_transient( (string) constant( $class . '::TRANSIENT' ) );
			}
		}
	}

	/**
	 * What a row holds, shaped: nothing, a record ID, or `name:` and a name with letters in it.
	 *
	 * @param array $row An index row; one written before the value existed has no such key.
	 * @return string
	 */
	private static function held( array $row ): string {
		$value = isset( $row[ self::ROW_KEY ] ) && is_string( $row[ self::ROW_KEY ] ) ? trim( $row[ self::ROW_KEY ] ) : '';

		if ( 0 === strpos( $value, self::NAME_PREFIX ) ) {
			$text = self::tidy( substr( $value, strlen( self::NAME_PREFIX ) ) );

			return '' !== $text ? self::NAME_PREFIX . $text : '';
		}

		return WPCPM_Mentors_Sync::is_record_id( $value ) ? $value : '';
	}

	/**
	 * Whether a record's value says it is part of something: a kept name, or another record among these.
	 *
	 * @param string $id     A record ID.
	 * @param array  $values Record ID => `held()`.
	 * @return bool
	 */
	private static function means( string $id, array $values ): bool {
		$value = isset( $values[ $id ] ) ? $values[ $id ] : '';

		return '' !== $value && ( self::is_name( $value ) || ( $value !== $id && isset( $values[ $value ] ) ) );
	}

	/**
	 * Whether other records are part of this one.
	 *
	 * @param string $record_id A record ID.
	 * @param array  $map       `map()`.
	 * @return bool
	 */
	private static function has_parts( string $record_id, array $map ): bool {
		foreach ( $map as $id => $entry ) {
			if ( $entry['key'] === $record_id && (string) $id !== $record_id ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The record a typed name is the name of.
	 *
	 * @param string $fold A name, folded.
	 * @param string $record_id  The record the name was typed for.
	 * @param array  $rows The index's rows.
	 * @param array  $map  `map()`.
	 * @return string A record that is part of no other, before the record itself, before a department; by record ID
	 *                within each. '' when no record has that name.
	 */
	private static function record_named( string $fold, string $record_id, array $rows, array $map ): string {
		$found = array();

		foreach ( $map as $id => $entry ) {
			$id   = (string) $id;
			$name = isset( $rows[ $id ]['name'] ) && is_scalar( $rows[ $id ]['name'] ) ? trim( (string) $rows[ $id ]['name'] ) : '';

			if ( '' !== $name && self::fold( $name ) === $fold ) {
				$found[ $id ] = ( $id === $record_id ? 1 : ( $entry['part'] ? 2 : 0 ) ) . ' ' . $id;
			}
		}

		asort( $found, SORT_STRING );

		return array() !== $found ? (string) array_key_first( $found ) : '';
	}

	/**
	 * Whether a value is a kept name.
	 *
	 * @param string $value A stored value or an institution's key.
	 * @return bool
	 */
	private static function is_name( string $value ): bool {
		return 0 === strpos( $value, self::NAME_PREFIX );
	}

	/**
	 * A name as typed, tidied: trimmed, its runs of spaces as one.
	 *
	 * @param string $text A name.
	 * @return string
	 */
	private static function tidy( string $text ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * A name as two are compared: the index's own fold, then its accents off.
	 *
	 * @param string $text A name.
	 * @return string
	 */
	private static function fold( string $text ): string {
		$fold = WPCPM_Institutions_Index::fold( $text );

		return function_exists( 'remove_accents' ) ? (string) remove_accents( $fold ) : $fold;
	}

	/**
	 * How many characters a name holds.
	 *
	 * @param string $text A name.
	 * @return int
	 */
	private static function length( string $text ): int {
		return function_exists( 'mb_strlen' ) ? (int) mb_strlen( $text, 'UTF-8' ) : strlen( $text );
	}

	/**
	 * A refusal, its message the one the field shows.
	 *
	 * @param string $which `self`, `level`, `has_parts`, `unknown` or `long`.
	 * @param string $name  For `level`: the name of the record picked.
	 * @return WP_Error
	 */
	private static function refusal( string $which, string $name = '' ): WP_Error {
		switch ( $which ) {
			case 'self':
				$message = __( 'A school cannot be part of itself.', 'wpcredits-program-manager' );
				break;
			case 'level':
				$message = '' !== $name
					/* translators: %s: a school's name. */
					? sprintf( __( '%s is itself part of another institution. Pick that institution.', 'wpcredits-program-manager' ), $name )
					: __( 'That school is itself part of another institution. Pick that institution.', 'wpcredits-program-manager' );
				break;
			case 'has_parts':
				$message = __( 'Other records are part of this one, so it cannot be part of another institution.', 'wpcredits-program-manager' );
				break;
			case 'long':
				/* translators: %s: a number of characters. */
				$message = sprintf( __( 'An institution\'s name can be up to %s characters.', 'wpcredits-program-manager' ), number_format_i18n( self::MAX_NAME ) );
				break;
			default:
				$which   = 'unknown';
				$message = __( 'Pick an institution from the list, or type a new name.', 'wpcredits-program-manager' );
		}

		return new WP_Error( 'wpcpm_part_of_' . $which, $message );
	}
}
