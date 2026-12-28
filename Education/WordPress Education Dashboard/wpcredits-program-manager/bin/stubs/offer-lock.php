<?php
/**
 * The lock an offer's press holds (`WPCPM_Lock`), for the suites that press the Sponsor Dashboard's offer forms: kept in
 * memory, one holder at a time. `apart()` runs a step as another request, which knows nothing of the lock this one holds.
 *
 * @package WPCredits_Program_Manager
 */

// phpcs:disable

class WPCPM_Lock {
	public static $held = array();

	public static function take( $name, $ttl ) {
		if ( isset( self::$held[ $name ] ) ) {
			return '';
		}

		self::$held[ $name ] = (string) ( count( self::$held ) + 1 );

		return self::$held[ $name ];
	}

	public static function release( $name, $token ) {
		if ( ! isset( self::$held[ $name ] ) || self::$held[ $name ] !== $token ) {
			return false;
		}

		unset( self::$held[ $name ] );

		return true;
	}

	/** Run a step as another request does: `WPCPM_Sponsor_Offers` starts with no lock of its own, and gets its own back after. */
	public static function apart( callable $step ) {
		$swap = Closure::bind(
			static function ( $now ) {
				$was          = self::$holds;
				self::$holds = $now;

				return $was;
			},
			null,
			'WPCPM_Sponsor_Offers'
		);
		$mine = $swap( array() );

		try {
			return $step();
		} finally {
			$swap( $mine );
		}
	}
}
