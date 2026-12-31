<?php
/**
 * Who can choose a track on the registration form: students at every school, or only students at schools that have it
 * ticked under Tracks offered.
 *
 * Some tracks are made for one school. Every other track is offered to each student who registers, unless their school has
 * a list of its own (`WPCPM_Institution_Tracks::choices()`), so an Administrator says on the track's page which of the
 * two a track is. Kept apart from the track's definition, as its course invitation
 * link is: it changes no question, so it counts at once, with nothing to publish, and a copy of the track starts with
 * every school. A track taken off the site keeps it for when it comes back.
 *
 * It decides what the registration form shows (`WPCPM_Institution_Tracks::choices()`) and nothing else: a school and an
 * Administrator can enroll a student on any track.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The tracks for ticked schools only.
 */
final class WPCPM_Track_Choice {
	/**
	 * The option: the post IDs of the tracks for ticked schools only. A track that is not in it is for every school. Not
	 * autoloaded: only the registration form, a school's details and the track's page read it.
	 */
	const OPTION = 'wpcpm_track_ticked_only';

	/** The two radios on the track's page, and the field beside them that says which was chosen when the page was drawn. */
	const FIELD       = 'wpcpm_track_choice';
	const FIELD_DRAWN = 'wpcpm_track_choice_drawn';

	/** The two choices, as they are posted. */
	const EVERY  = 'every';
	const TICKED = 'ticked';

	/**
	 * The lock a save holds, since every track's choice is in the one option: how long at most, in seconds, and how many
	 * times a save tries for it, 50 milliseconds apart.
	 */
	const LOCK       = 'wpcpm_track_choice_lock';
	const LOCK_TTL   = 10;
	const LOCK_TRIES = 10;

	/**
	 * The two choices in words.
	 *
	 * @return array<string, string>
	 */
	public static function words(): array {
		return array(
			self::EVERY  => __( 'Students at every school', 'wpcredits-program-manager' ),
			self::TICKED => __( 'Only students at schools that have it ticked', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * What is chosen for a track.
	 *
	 * @param int $post_id A track's post ID.
	 * @return string `EVERY` or `TICKED`.
	 */
	public static function of( int $post_id ): string {
		return in_array( $post_id, self::posts(), true ) ? self::TICKED : self::EVERY;
	}

	/**
	 * The live tracks for ticked schools only.
	 *
	 * @return array<string, true> By the track's status.
	 */
	public static function ticked_only(): array {
		$posts = self::posts();
		$out   = array();

		if ( array() === $posts ) {
			return $out;
		}

		foreach ( WPCPM_Tracks::live() as $status => $row ) {
			if ( in_array( (int) ( $row['post'] ?? 0 ), $posts, true ) ) {
				$out[ $status ] = true;
			}
		}

		return $out;
	}

	/**
	 * Save what is chosen for a track.
	 *
	 * @param int    $post_id A track's post ID.
	 * @param string $choice  `EVERY` or `TICKED`, as posted.
	 * @param string $drawn   What was chosen when the page was drawn, as posted.
	 * @return bool|WP_Error True when it changed, false when it was chosen already; an error, with nothing written, for
	 *                       anything else posted, for a page drawn before somebody else's change, while another save holds
	 *                       the lock, and when the database refuses the write.
	 */
	public static function save( int $post_id, string $choice, string $drawn ) {
		if ( ! isset( self::words()[ $choice ] ) ) {
			return new WP_Error( 'wpcpm_track_choice', __( 'Nothing was changed: pick one of the two and save again.', 'wpcredits-program-manager' ) );
		}

		$token = self::turn();

		if ( '' === $token ) {
			return new WP_Error( 'wpcpm_track_choice_busy', __( 'Nothing was changed: another Administrator is saving a choice right now. Press the button again.', 'wpcredits-program-manager' ) );
		}

		try {
			// Read again inside the lock, so the change is made to what the last save left.
			self::forget();

			$now = self::of( $post_id );

			if ( $choice === $now ) {
				return false;
			}

			if ( $drawn !== $now ) {
				return new WP_Error( 'wpcpm_track_choice_changed', __( 'Nothing was changed: another Administrator changed this after you opened the page. Check it and save again.', 'wpcredits-program-manager' ) );
			}

			$posts = array_values( array_diff( self::posts(), array( $post_id ) ) );

			if ( self::TICKED === $choice ) {
				$posts[] = $post_id;
			}

			$written = array() === $posts ? delete_option( self::OPTION ) : update_option( self::OPTION, $posts, false );

			return $written ? true : new WP_Error( 'wpcpm_track_choice_not_saved', __( 'Nothing was changed: the site could not save it. Try again.', 'wpcredits-program-manager' ) );
		} finally {
			WPCPM_Lock::release( self::LOCK, $token );
		}
	}

	/**
	 * The tracks kept as for ticked schools only.
	 *
	 * @return int[] Their post IDs.
	 */
	private static function posts(): array {
		$stored = get_option( self::OPTION, array() );

		return is_array( $stored ) ? array_map( 'intval', array_filter( $stored, 'is_numeric' ) ) : array();
	}

	/**
	 * Take the lock a save holds, trying for it as often as `LOCK_TRIES` says.
	 *
	 * @return string What releases it; '' when somebody else held it all the while.
	 */
	private static function turn(): string {
		for ( $try = 0; $try < self::LOCK_TRIES; $try++ ) {
			if ( $try > 0 ) {
				usleep( 50000 );
			}

			$token = (string) WPCPM_Lock::take( self::LOCK, self::LOCK_TTL );

			if ( '' !== $token ) {
				return $token;
			}
		}

		return '';
	}

	/**
	 * Drop what this request's cache holds of the option, and its note that the option is not there, so that the next read
	 * is of what is stored.
	 */
	private static function forget(): void {
		wp_cache_delete( self::OPTION, 'options' );

		$absent = wp_cache_get( 'notoptions', 'options' );

		if ( is_array( $absent ) && isset( $absent[ self::OPTION ] ) ) {
			unset( $absent[ self::OPTION ] );
			wp_cache_set( 'notoptions', $absent, 'options' );
		}
	}
}
