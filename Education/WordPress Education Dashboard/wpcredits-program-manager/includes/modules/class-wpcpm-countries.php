<?php
/**
 * The site's list of countries: which program manager an institution's country routes to.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Loaded here as well as by the plugin, since many suites load this class with a handful of others.
require_once dirname( __DIR__ ) . '/class-wpcpm-read-once.php';

/**
 * Record ID to country name, and to the program manager the country routes to.
 *
 * Every institution's row names one of these countries by its record ID, and a country's row
 * carries the program manager who follows the country up, with their booking link, which the
 * acknowledgement to an applicant embeds. The rest of the plugin needs the list for a country's
 * name on the pipeline, for the choices of every form that asks for a country, and for the
 * "for information" contact beside a queue row.
 *
 * **One option, which this class only reads.** In the shape `WPCPM_Mentors_Sync::lookups()` uses
 * for its own tables: versioned, discarded on a version mismatch, never autoloaded. The site keeps
 * the list as it stands, and nothing in the plugin writes it. The rows hold a name, a Team record
 * ID, an address and a URL: no prose, nothing a disclosure could hide in.
 *
 * **A country with no contact is not an error.** On 2 September 2026, 138 of the 196
 * countries carried a contact and 58 did not, three of which an institution names
 * (Nigeria, Thailand, Cambodia). `routing()` answers null for them; `name_of()` still resolves them, because an institution in
 * Nigeria is still in Nigeria.
 *
 * **Why `manager` is a record ID.** The list came from a table whose contact was a link, and a
 * link's value is a record ID; its address and its booking link came beside it, its name did not.
 * Inventing a name from the address is worse than showing the address, and a record ID is never
 * printed.
 */
class WPCPM_Countries {

	/** The option holding the map, never autoloaded. */
	const OPT_NAME = 'wpcpm_countries';

	/** Bump when the row shape changes; a stored map with another version is discarded on read. */
	const VERSION = 1;

	/** The empty envelope, returned when nothing usable is stored. */
	const EMPTY_SHAPE = array(
		'v'    => self::VERSION,
		'read' => 0,
		'rows' => array(),
	);

	/**
	 * The stored map, or the empty shape.
	 *
	 * A map written by another version of this class is discarded rather than read
	 * around: the version exists so a shape change cannot put stale keys on a screen.
	 *
	 * @return array `array( 'v' => int, 'read' => int, 'rows' => array( record ID => row ) )`.
	 */
	public static function read() {
		// Asked for a country at a time: taken apart once and kept while the option is the same.
		return WPCPM_Read_Once::option(
			self::OPT_NAME,
			static function ( $stored ) {
				if ( ! is_array( $stored ) || (int) ( isset( $stored['v'] ) ? $stored['v'] : 0 ) !== self::VERSION ) {
					return self::EMPTY_SHAPE;
				}

				return array(
					'v'    => self::VERSION,
					'read' => isset( $stored['read'] ) ? (int) $stored['read'] : 0,
					'rows' => ( isset( $stored['rows'] ) && is_array( $stored['rows'] ) ) ? $stored['rows'] : array(),
				);
			}
		);
	}

	/**
	 * Every country the forms offer, keyed by record ID: the list the site was given, then what an Administrator added to it
	 * (`WPCPM_Countries_Added`), which has no contact. An added one that the list has by the same name is the list's.
	 *
	 * @return array<string, array> Record ID => `array( 'name', 'manager', 'email', 'calendly' )`.
	 */
	public static function all() {
		$rows  = self::read()['rows'];
		$names = array_column( $rows, 'name' );

		foreach ( WPCPM_Countries_Added::listed() as $key => $added ) {
			if ( ! in_array( $added['name'], $names, true ) ) {
				$rows += array( $key => self::row_of( $added['name'] ) );
			}
		}

		return $rows;
	}

	/**
	 * A row with a name and nobody to route to.
	 *
	 * @param string $name The country's name.
	 * @return array
	 */
	private static function row_of( $name ) {
		return array(
			'name'     => $name,
			'manager'  => '',
			'email'    => '',
			'calendly' => '',
		);
	}

	/**
	 * One country's row, or null when the ID is unknown.
	 *
	 * @param string $record_id Countries record ID.
	 * @return array|null
	 */
	private static function row( $record_id ) {
		$record_id = trim( (string) $record_id );

		if ( ! WPCPM_Mentors_Sync::is_record_id( $record_id ) ) {
			return null;
		}

		$rows = self::all();

		if ( isset( $rows[ $record_id ] ) ) {
			return $rows[ $record_id ];
		}

		// One that was added and is off the forms: what holds it still reads its name.
		$added = WPCPM_Countries_Added::row( $record_id );

		return null === $added ? null : self::row_of( $added['name'] );
	}

	/**
	 * A country's name, or an empty string when the ID is unknown.
	 *
	 * Resolves whether or not the country has a contact: a routing gap is about who
	 * follows the institution up, not about where it is.
	 *
	 * @param string $record_id Countries record ID.
	 * @return string
	 */
	public static function name_of( $record_id ) {
		$row = self::row( $record_id );

		return null === $row ? '' : (string) $row['name'];
	}

	/**
	 * Who a country routes to, or null when it routes to nobody.
	 *
	 * Null for an unknown ID and null for a known country with no contact, so a caller
	 * that wants to route has one check to make. A caller that wants to know whether
	 * the ID is a country at all asks `name_of()`, which answers for both.
	 *
	 * @param string $record_id Countries record ID.
	 * @return array|null `array( 'name', 'manager', 'email', 'calendly' )`.
	 */
	public static function routing( $record_id ) {
		$row = self::row( $record_id );

		return ( null === $row || ! self::has_contact( $row ) ) ? null : $row;
	}

	/**
	 * Record ID to country name, sorted, for a select.
	 *
	 * The application form's Country field offers exactly this list and validates the
	 * posted value against its keys, so a country without a contact is offered too.
	 *
	 * @param string $held The country a record holds, for the form of that record: one an Administrator added and took
	 *                     off the forms since stays on that one form, so that the record can keep it.
	 * @return array<string, string> Record ID => name.
	 */
	public static function options( $held = '' ) {
		$options = array();
		$name    = '' === (string) $held ? '' : self::name_of( $held );

		if ( '' !== $name ) {
			$options[ trim( (string) $held ) ] = $name;
		}

		foreach ( self::all() as $record_id => $row ) {
			$options[ $record_id ] = (string) $row['name'];
		}

		natcasesort( $options );

		return $options;
	}

	/**
	 * Whether a row names anyone to route to.
	 *
	 * The link is the fact; the two lookups follow from it. Any of the three counts, so
	 * a manager whose Team row has no address yet is still a contact and not a gap.
	 *
	 * @param array $row A stored row.
	 * @return bool
	 */
	private static function has_contact( array $row ) {
		foreach ( array( 'manager', 'email', 'calendly' ) as $key ) {
			if ( isset( $row[ $key ] ) && '' !== trim( (string) $row[ $key ] ) ) {
				return true;
			}
		}

		return false;
	}
}
