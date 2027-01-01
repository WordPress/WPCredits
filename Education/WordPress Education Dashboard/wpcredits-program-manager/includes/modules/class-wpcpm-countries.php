<?php
/**
 * The site's list of countries: which program manager an institution's country routes to.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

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
 * (Nigeria, Thailand, Cambodia). `gaps()` lists them for the manager screen; `routing()`
 * answers null for them; `name_of()` still resolves them, because an institution in
 * Nigeria is still in Nigeria.
 *
 * **Why `manager` is a record ID.** The list came from a table whose contact was a link, and a
 * link's value is a record ID; its address and its booking link came beside it, its name did not.
 * Inventing a name from the address is worse than showing the address, so `contact_of()` is what a
 * screen should print: a name where the row holds one, the address otherwise, and never a record ID.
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
		$stored = get_option( self::OPT_NAME );

		if ( ! is_array( $stored ) || (int) ( isset( $stored['v'] ) ? $stored['v'] : 0 ) !== self::VERSION ) {
			return self::EMPTY_SHAPE;
		}

		return array(
			'v'    => self::VERSION,
			'read' => isset( $stored['read'] ) ? (int) $stored['read'] : 0,
			'rows' => ( isset( $stored['rows'] ) && is_array( $stored['rows'] ) ) ? $stored['rows'] : array(),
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
	 * What to print for a country's contact.
	 *
	 * The name when the row holds one, otherwise the address, otherwise nothing.
	 * Screens go through this rather than reading `manager` directly, because
	 * that column holds a Team record ID (see the class docblock) and a record ID on a
	 * queue row tells a program manager nothing.
	 *
	 * @param string $record_id Countries record ID.
	 * @return string
	 */
	public static function contact_of( $record_id ) {
		$row = self::row( $record_id );

		if ( null === $row ) {
			return '';
		}

		if ( '' !== $row['manager'] && ! WPCPM_Mentors_Sync::is_record_id( $row['manager'] ) ) {
			return $row['manager'];
		}

		return $row['email'];
	}

	/**
	 * The program manager's name for one country, or '' when the site cannot name them.
	 *
	 * `contact_of()` answers with the name when the row holds one and with the address
	 * otherwise, and no row holds one: read on the live site on 5 November 2026, all 141
	 * country rows that have a contact hold a Team record ID in that column, so `contact_of()`
	 * answers with an address every time. An address is the right answer for a manager screen,
	 * which is what that method is for. It is not what belongs in a message to a channel.
	 *
	 * The name comes from the account instead. The country contacts are the program's own
	 * Administrators, so each of those addresses belongs to an account on this site: all 141
	 * resolved on the same read, and so did every Confirmed institution's country.
	 *
	 * Nothing is guessed and nothing is half-answered. A country with no contact, an address
	 * with no account, and an account with no display name all answer '', and the caller leaves
	 * its line out rather than printing an address or a record ID where a person belongs.
	 *
	 * @param string $record_id Countries record ID.
	 * @return string
	 */
	public static function manager_name_of( $record_id ) {
		$contact = trim( (string) self::contact_of( $record_id ) );

		if ( '' === $contact ) {
			return '';
		}

		// A name the row holds needs no account behind it.
		if ( false === strpos( $contact, '@' ) ) {
			return $contact;
		}

		if ( ! function_exists( 'get_user_by' ) ) {
			return '';
		}

		$user = get_user_by( 'email', $contact );

		if ( ! $user || ! isset( $user->display_name ) ) {
			return '';
		}

		return trim( (string) $user->display_name );
	}

	/**
	 * Every country with nobody to route to, by name.
	 *
	 * A list for the manager screen, never a reason to refuse anything: an institution
	 * in one of these countries still applies, still confirms and still gets accounts.
	 * It just has no program manager named against it yet.
	 *
	 * @return array<string, array> Record ID => row, sorted by country name.
	 */
	public static function gaps() {
		$gaps = array();

		foreach ( self::all() as $record_id => $row ) {
			if ( ! self::has_contact( $row ) ) {
				$gaps[ $record_id ] = $row;
			}
		}

		uasort(
			$gaps,
			static function ( $a, $b ) {
				return strnatcasecmp( $a['name'], $b['name'] );
			}
		);

		return $gaps;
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
