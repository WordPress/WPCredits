<?php
/**
 * The public feed of the confirmed partner schools and where they are.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * `GET /wp-json/wpcpm/v1/partner-places`: the program's confirmed schools, each with its city, its country, its
 * website and its coordinates, for the Education Programs Map plugin, which runs on another site and draws a marker
 * for each. The site keeps these schools and already shows them on the map of its public stats page; this feed
 * gives the same schools one by one.
 *
 * **Which schools.** The ones the stats page map draws, by the rule `WPCPM_Program_Stats` holds
 * (`partner_schools()`): a school whose stage is Confirmed and that is not a test school. A school with no name is
 * left out, as it is left off the map. While the site does not keep the record (`WPCPM_People::on_site()` false)
 * the list is empty, as the stats page's figures are not answered then.
 *
 * **What a place holds, and no more.** The route is public, so the answer holds what is already public of a school:
 * its name, city and country and the coordinates of its city, as the stats page's map shows them, and its website,
 * the school's own public address, which the Education Programs Map shows on a marker. It never holds a record ID, a
 * person's name, an email address, a contact, a stage, a note or a count of students, nor a school that is not
 * confirmed. A reader tells one school from another by `key`, the first 16 hex characters of an HMAC of the record
 * ID under the site's `auth` salt: the same for the same school in every answer, and no way back to the record ID.
 * The website is given only when it is an http or https address; anything else is an empty text. The coordinates
 * are the site's own for the school's city (`WPCPM_Program_Stats::coords()`, found by `city_key()`), and `null` for
 * both when the site has none: the school is still listed, and the reader places it its own way.
 *
 * The places are sorted by name, then by key, so two answers built from the same schools are the same byte for
 * byte, but for `generated`.
 *
 * A reader: `build()` writes nothing. The route is metered per address through `WPCPM_Ceiling` and keeps the built
 * answer in a transient for fifteen minutes, like every other public feed of this plugin, so a school confirmed
 * now reaches the answer within that time. The kept answer is given only while the site keeps the record, which every
 * request asks: once it does not, the kept answer is deleted, the empty answer is built fresh and kept nowhere.
 */
final class WPCPM_Partner_Places_Feed {

	/** Registered under `wpcpm/v1`. */
	const ROUTE = '/partner-places';

	/** The built answer, held for a while. */
	const TRANSIENT = 'wpcpm_partner_places_feed';

	/** This route's own name for the per-address ceiling. */
	const CEILING = 'partner-places-feed';

	/** Requests one address may make in an hour. */
	const PER_HOUR = 60;

	/** How long an answer is kept and may be kept by a cache on the way, in seconds. */
	const CACHE_SECONDS = 900;

	/** How many hex characters of the HMAC a school's key is. */
	const KEY_LENGTH = 16;

	/**
	 * Hook the route.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_route' ) );
	}

	/**
	 * Register the feed: public, and taking no argument, since the answer is the same for everybody who asks.
	 */
	public static function register_route() {
		register_rest_route(
			'wpcpm/v1',
			self::ROUTE,
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_places' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * The feed: metered first, then the kept answer or a fresh one; while the site does not keep the record, a fresh
	 * one with no place, which neither this site nor a cache on the way keeps.
	 *
	 * @param WP_REST_Request $request The request. Unused: the route reads no argument.
	 * @return WP_REST_Response
	 */
	public static function rest_places( WP_REST_Request $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found,VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- the REST dispatcher always hands the callback a request; see the docblock.
		// Metered before anything is read, the same order every public route in this plugin uses.
		if ( ! WPCPM_Ceiling::claim( WPCPM_Form_Guard::actor_key( self::CEILING ), self::PER_HOUR, HOUR_IN_SECONDS ) ) {
			return new WP_REST_Response(
				array(
					'code'    => 'wpcpm_feed_busy',
					'message' => __( 'Too many requests. Try again in an hour.', 'wpcredits-program-manager' ),
				),
				429
			);
		}

		// Asked on every request, so an answer kept before the setting was turned off is not given after it.
		if ( ! WPCPM_People::on_site() ) {
			delete_transient( self::TRANSIENT );

			$response = new WP_REST_Response( self::build(), 200 );
			$response->header( 'Cache-Control', 'no-store' );

			return $response;
		}

		$answer = get_transient( self::TRANSIENT );

		if ( ! is_array( $answer ) ) {
			$answer = self::build();

			set_transient( self::TRANSIENT, $answer, self::CACHE_SECONDS );
		}

		$response = new WP_REST_Response( $answer, 200 );
		$response->header( 'Cache-Control', 'public, max-age=' . self::CACHE_SECONDS );

		return $response;
	}

	/**
	 * The answer, built fresh.
	 *
	 * @return array `generated` (`c`, in UTC, when this was built) and `places` (an array list; empty while the
	 *               site does not keep the record).
	 */
	public static function build() {
		return array(
			'generated' => gmdate( 'c' ),
			'places'    => WPCPM_People::on_site() ? self::places() : array(),
		);
	}

	/**
	 * The confirmed schools that are not tests, by name and then by key.
	 *
	 * @return array[] Each `key`, `name`, `city`, `country`, `website` (an http or https address, or ''), `lat` and
	 *                 `lng` (floats, or null for both).
	 */
	private static function places() {
		$coords = WPCPM_Program_Stats::coords();
		$out    = array();

		foreach ( WPCPM_Program_Stats::partner_schools() as $record_id => $row ) {
			$name    = isset( $row['name'] ) && is_string( $row['name'] ) ? trim( $row['name'] ) : '';
			$city    = isset( $row['city'] ) && is_string( $row['city'] ) ? trim( $row['city'] ) : '';
			$country = isset( $row['country_name'] ) && is_string( $row['country_name'] ) ? trim( $row['country_name'] ) : '';

			// A school with no name is left off the map too: there is nothing to show for it.
			if ( '' === $name ) {
				continue;
			}

			$spot  = WPCPM_Program_Stats::city_key( $city, $country );
			$place = ( '' !== $spot && isset( $coords[ $spot ] ) && is_array( $coords[ $spot ] ) ) ? $coords[ $spot ] : array();
			$known = isset( $place['lat'], $place['lng'] ) && is_numeric( $place['lat'] ) && is_numeric( $place['lng'] );

			$out[] = array(
				// Never the record ID itself: the route is public.
				'key'     => substr( hash_hmac( 'sha256', (string) $record_id, wp_salt( 'auth' ) ), 0, self::KEY_LENGTH ),
				'name'    => $name,
				'city'    => $city,
				'country' => $country,
				'website' => self::website( isset( $row['website'] ) ? $row['website'] : '' ),
				'lat'     => $known ? (float) $place['lat'] : null,
				'lng'     => $known ? (float) $place['lng'] : null,
			);
		}

		usort(
			$out,
			static function ( $a, $b ) {
				$by_name = strcasecmp( $a['name'], $b['name'] );

				return 0 !== $by_name ? $by_name : strcmp( $a['key'], $b['key'] );
			}
		);

		return $out;
	}

	/**
	 * A school's website as the answer gives it.
	 *
	 * @param mixed $website The row's website.
	 * @return string The address as `esc_url_raw()` leaves it when that is an http or https address, else ''.
	 */
	private static function website( $website ) {
		$url = is_string( $website ) ? esc_url_raw( trim( $website ) ) : '';

		return 1 === preg_match( '#^https?://#i', $url ) ? $url : '';
	}
}
