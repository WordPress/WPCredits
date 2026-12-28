<?php
/**
 * Thin read-only client for the Education Directory feed: a public address that
 * lists a program's confirmed schools as JSON, and needs no token.
 *
 * Knows nothing about institutions or markers. It checks the address, performs
 * one GET, and hands the places back only when the whole answer has the shape it
 * expects, so a sync never acts on half a feed.
 *
 * @package Education_Programs_Map
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads the list of places from an Education Directory feed.
 */
class EPM_Feed_Client {

	/**
	 * How long the one read of the feed may take, in seconds.
	 */
	const TIMEOUT = 10;

	/**
	 * The shape of a school's key: short enough to fit the column it is stored
	 * in behind its prefix, and made of nothing that needs escaping.
	 */
	const KEY_PATTERN = '/^[A-Za-z0-9_-]{1,59}$/';

	/**
	 * Whether an address is one the feed may be read from: https, with a host.
	 *
	 * @param string $url The feed's address.
	 * @return bool
	 */
	public static function is_https( $url ) {
		$parts = wp_parse_url( (string) $url );

		return is_array( $parts ) && isset( $parts['scheme'], $parts['host'] ) && 'https' === strtolower( $parts['scheme'] ) && '' !== $parts['host'];
	}

	/**
	 * Read the feed's places.
	 *
	 * Anything but a complete, well-formed, non-empty list is an error, and the
	 * error says that nothing was changed: the caller returns it before it has
	 * written or hidden anything. An empty list is refused too, because acting
	 * on it would hide every marker the sync owns.
	 *
	 * @param string $url The feed's address.
	 * @return array[]|WP_Error The places, each with a `key` and a `name`.
	 */
	public static function fetch_places( $url ) {
		if ( ! self::is_https( $url ) ) {
			return self::refusal( 'epm_feed_not_https', __( 'The feed address must start with https://.', 'education-programs-map' ) );
		}

		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'    => self::TIMEOUT,
				'headers'    => array( 'Accept' => 'application/json' ),
				// Named the way the Campus Connect read of central.wordcamp.org names itself.
				'user-agent' => 'Education Programs Map/' . EPM_VERSION . '; ' . home_url( '/' ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return self::refusal(
				'epm_feed_unreachable',
				sprintf(
					/* translators: %s: the error the request ended with. */
					__( 'The Education Directory feed could not be read (%s).', 'education-programs-map' ),
					$response->get_error_message()
				)
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		if ( 200 !== $code ) {
			return self::refusal(
				'epm_feed_http',
				sprintf(
					/* translators: %d: HTTP status code. */
					__( 'The Education Directory feed answered HTTP %d.', 'education-programs-map' ),
					$code
				)
			);
		}

		$body   = json_decode( wp_remote_retrieve_body( $response ), true );
		$places = is_array( $body ) && isset( $body['places'] ) ? $body['places'] : null;

		// An error envelope is still valid JSON and can still arrive with a 200.
		// A list of places, each with a key and a name, is the only shape that may be used.
		if ( ! is_array( $places ) || array_values( $places ) !== $places ) {
			return self::refusal( 'epm_feed_shape', __( 'The Education Directory feed did not return a list of places.', 'education-programs-map' ) );
		}

		foreach ( $places as $place ) {
			if ( ! is_array( $place ) || ! isset( $place['key'], $place['name'] ) || ! is_string( $place['key'] ) || ! is_string( $place['name'] ) || 1 !== preg_match( self::KEY_PATTERN, $place['key'] ) || '' === trim( $place['name'] ) ) {
				return self::refusal( 'epm_feed_shape', __( 'The Education Directory feed did not return a list of places.', 'education-programs-map' ) );
			}
		}

		if ( empty( $places ) ) {
			return self::refusal( 'epm_feed_empty', __( 'The Education Directory feed lists no schools.', 'education-programs-map' ) );
		}

		return $places;
	}

	/**
	 * An error that says what went wrong and that the sync left everything as it was.
	 *
	 * @param string $code    Error code.
	 * @param string $message What went wrong, as a sentence.
	 * @return WP_Error
	 */
	private static function refusal( $code, $message ) {
		return new WP_Error( $code, $message . ' ' . __( 'Nothing was changed and nothing was hidden.', 'education-programs-map' ) );
	}
}
