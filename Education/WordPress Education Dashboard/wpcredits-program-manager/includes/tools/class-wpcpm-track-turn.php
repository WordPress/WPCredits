<?php
/**
 * Tools - the Track Builder's turn: one press at a time writes a track.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One track's turn, held by the press that is about to write its draft, publish it or take it off.
 *
 * A press reads the track, checks what was posted against it and writes the whole of it, so two presses at one moment would
 * each write over what the other just saved. The one that takes the turn reads the track afresh and compares it with what its
 * page was drawn from; the other waits, then does the same with what the first one left.
 *
 * What asks another site something (Learn) comes before the turn, so nobody waits for that.
 *
 * The lock of what is live (`WPCPM_Track_Live`) comes after the turn, everywhere: whoever holds that one is refused a turn it
 * does not hold already, at once, so that two requests can never each wait for the other.
 *
 * A handler ends in a redirect and `exit`, which runs no `finally`: whoever answers a press gives the turn back first
 * (`end()`), and the end of the request does it for one that stopped anywhere else.
 */
final class WPCPM_Track_Turn {
	/** The lock's row, one per track, by its post ID. Uninstall sweeps them by this name. */
	const PREFIX = 'wpcpm_track_turn_';

	/** How long a turn holds at most, in seconds: a press whose process was killed leaves it behind. */
	const TTL = 60;

	/** How often a press asks for the turn, 50 thousandths of a second apart, before it gives up. */
	const TRIES = 40;

	/**
	 * The turns this request holds: the lock's name => its token.
	 *
	 * @var string[]
	 */
	private static $held = array();

	/**
	 * Take a track's turn, waiting a moment for whoever holds it. What is read of the track from here on is what is stored,
	 * past anything this request or the site's object cache holds.
	 *
	 * @param int $track The track.
	 * @return bool Whether this request holds it now. When not, nothing may be written.
	 */
	public static function take( int $track ): bool {
		static $ends = false;

		$name  = self::PREFIX . $track;
		$token = self::$held[ $name ] ?? '';

		if ( '' === $token && WPCPM_Track_Live::held() ) {
			return false;
		}

		for ( $try = 0; '' === $token && $try < self::TRIES; $try++ ) {
			if ( $try > 0 ) {
				usleep( 50000 );
			}

			$token = (string) WPCPM_Lock::take( $name, self::TTL );
		}

		if ( '' === $token ) {
			return false;
		}

		self::$held[ $name ] = $token;

		if ( ! $ends ) {
			$ends = true;
			register_shutdown_function( array( __CLASS__, 'end' ) );
		}

		wp_cache_delete( $track, 'posts' );
		wp_cache_delete( $track, 'post_meta' );

		return true;
	}

	/**
	 * Give back every turn this request holds.
	 */
	public static function end(): void {
		foreach ( self::$held as $name => $token ) {
			unset( self::$held[ $name ] );
			WPCPM_Lock::release( $name, $token );
		}
	}

	/**
	 * What a press that did not get the turn says.
	 *
	 * @return string
	 */
	public static function busy(): string {
		return __( 'Nothing was changed: somebody else is saving this track right now. Press the button again.', 'wpcredits-program-manager' );
	}
}
