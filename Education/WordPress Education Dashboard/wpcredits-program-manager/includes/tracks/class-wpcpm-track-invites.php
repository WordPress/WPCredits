<?php
/**
 * Each track's course invitation link: the private join link of the track's group on Learn
 * WordPress, which the student welcome prints so a new student can open their course (#298).
 *
 * Kept apart from the track's definition on purpose. A definition is published, diffed in History
 * and seeded from the repository, and this link is private: whoever holds it joins the course's
 * group. So it lives in one option of its own, by track post, typed on the track's page by an
 * Administrator and never written to a definition, a seed, History or the repository.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The course invitation links, by track.
 */
class WPCPM_Track_Invites {

	/**
	 * The option: track post ID => the link. Not autoloaded: only the student welcome and the track's
	 * page read it.
	 */
	const OPTION = 'wpcpm_track_invite_links';

	/**
	 * The host every link must be on: the group belongs to the track's course on Learn WordPress.
	 */
	const HOST = 'learn.wordpress.org';

	/**
	 * The box on the track's page.
	 */
	const FIELD = 'wpcpm_course_invite';

	/** The placeholder an email's text holds where the link is printed. */
	const PLACEHOLDER = '{course_invite_link}';

	/**
	 * The lock a save holds. Every track's link is in the one option, so a save reads them all, changes one
	 * and writes them all back: two saves at once, without it, each write what they read, and the second
	 * drops the first one's link.
	 */
	const LOCK = 'wpcpm_track_invites_lock';

	/**
	 * How long the lock holds at most, in seconds, and how many times a save tries for it, 50 milliseconds
	 * apart, before it tells the Administrator to try again.
	 */
	const LOCK_TTL   = 10;
	const LOCK_TRIES = 10;

	/**
	 * Every link, by track post ID; links that are no longer valid are left out.
	 *
	 * @return array<int, string>
	 */
	public static function all() {
		$stored = get_option( self::OPTION, array() );
		$out    = array();

		if ( ! is_array( $stored ) ) {
			return $out;
		}

		foreach ( $stored as $post_id => $link ) {
			if ( (int) $post_id > 0 && is_string( $link ) && self::is_link( $link ) ) {
				$out[ (int) $post_id ] = $link;
			}
		}

		return $out;
	}

	/**
	 * One track's link.
	 *
	 * @param int $post_id A track's post ID.
	 * @return string The link, or '' for a track with none.
	 */
	public static function for_post( $post_id ) {
		$all = self::all();

		return isset( $all[ (int) $post_id ] ) ? $all[ (int) $post_id ] : '';
	}

	/**
	 * Which of the two emails that carry a track's link do not print it as they are sent now.
	 *
	 * The link reaches a student in the account invitation and in the welcome of their track, where the email's text
	 * holds the placeholder. An Administrator's edit of a text is what is sent, and one saved before the placeholder
	 * existed does not hold it: the link is then never printed there, whatever is saved here. The Track Builder asks, to
	 * say so beside the link and not promise an email that will not carry it.
	 *
	 * A text into which an Administrator typed the track's own address carries the link as well, so it is not named
	 * while that address is the one saved for the track.
	 *
	 * @param string $track_key The track's key.
	 * @param string $link      The link saved for the track, '' for none.
	 * @return string[] `welcome`, `invitation`, both, or neither. A track with no welcome in the registry, as one that is
	 *                  not live, names no welcome.
	 */
	public static function not_printed_by( $track_key, $link = '' ) {
		$track_key = trim( (string) $track_key );
		$link      = trim( (string) $link );

		if ( '' === $track_key || ! class_exists( 'WPCPM_Mail_Templates' ) ) {
			return array();
		}

		$missing = array();

		foreach ( array(
			'welcome'    => 'enrollment-welcome-' . $track_key,
			'invitation' => 'invite-student',
		) as $name => $id ) {
			$text = WPCPM_Mail_Templates::text_of( $id );

			if ( ! is_array( $text ) || ! isset( $text['body'] ) ) {
				continue;
			}

			$body = (string) $text['body'];

			if ( false === strpos( $body, self::PLACEHOLDER ) && ( '' === $link || false === strpos( $body, $link ) ) ) {
				$missing[] = $name;
			}
		}

		return $missing;
	}

	/**
	 * What to tell an Administrator about each email that does not print a track's link (`not_printed_by()`).
	 *
	 * @param string $track_key The track's key.
	 * @param string $link      The link saved for the track, '' for none.
	 * @return array<string,string> The email's id in the registry => one sentence; none when both emails print the link.
	 */
	public static function not_printed_notes( $track_key, $link = '' ) {
		$notes = array();

		foreach ( self::not_printed_by( $track_key, $link ) as $name ) {
			if ( 'welcome' === $name ) {
				$notes[ 'enrollment-welcome-' . trim( (string) $track_key ) ] = sprintf(
					/* translators: %s: a placeholder of an email's text, in braces, as it is typed. */
					__( 'This track\'s welcome email is sent with an edited text that does not hold %s, so it does not print the link.', 'wpcredits-program-manager' ),
					self::PLACEHOLDER
				);
			} else {
				$notes['invite-student'] = sprintf(
					/* translators: %s: a placeholder of an email's text, in braces, as it is typed. */
					__( 'The student invitation is sent with an edited text that does not hold %s, so it does not print the link.', 'wpcredits-program-manager' ),
					self::PLACEHOLDER
				);
			}
		}

		return $notes;
	}

	/**
	 * The link of the live track a status names.
	 *
	 * @param string $status A track's status, as a student's program row holds it.
	 * @return string The link, or '' when the status is no live track or its track has none.
	 */
	public static function for_status( $status ) {
		$status = trim( (string) $status );

		if ( '' === $status ) {
			return '';
		}

		$live = WPCPM_Tracks::live();

		if ( ! isset( $live[ $status ]['post'] ) ) {
			return '';
		}

		return self::for_post( (int) $live[ $status ]['post'] );
	}

	/**
	 * The link for a student's invitation to their account: the track their program row names, read as the
	 * Student Report Card reads it (`WPCPM_People::program_row()`). A row that names no live track, as one waiting
	 * to graduate, gets no link: the course the account remembers can be one the student left, and a private link
	 * is not sent on a guess. The track's own welcome reads `for_status()` with its enrollment's track.
	 *
	 * @param int $user_id The student's account.
	 * @return string The link, or '' for a student whose row names no live track or a track without one.
	 */
	public static function for_student( $user_id ) {
		$user_id = (int) $user_id;

		if ( $user_id <= 0 || ! class_exists( 'WPCPM_Students_Sync' ) ) {
			return '';
		}

		// The row the Student Report Card reads: the site's own record once it keeps one, the account's copy before.
		// The copy can still name a track the student left, and a resent invitation would give that track's link.
		$program = class_exists( 'WPCPM_People' ) ? WPCPM_People::program_row( $user_id ) : get_user_meta( $user_id, WPCPM_Students_Sync::META_PROGRAM, true );
		$held    = is_array( $program ) && isset( $program['program'] ) && is_scalar( $program['program'] ) ? (string) $program['program'] : '';

		return self::for_status( $held );
	}

	/**
	 * Whether a link is one this option keeps: an https address on Learn WordPress, with no
	 * credentials, port or fragment, and no whitespace.
	 *
	 * @param string $link The link.
	 * @return bool
	 */
	public static function is_link( $link ) {
		$link = (string) $link;

		if ( '' === $link || strlen( $link ) > 500 || preg_match( '/\s/', $link ) ) {
			return false;
		}

		$parts = wp_parse_url( $link );

		if ( ! is_array( $parts ) || ! isset( $parts['scheme'], $parts['host'] ) ) {
			return false;
		}

		if ( 'https' !== strtolower( $parts['scheme'] ) || self::HOST !== strtolower( $parts['host'] ) ) {
			return false;
		}

		return ! isset( $parts['user'] ) && ! isset( $parts['pass'] ) && ! isset( $parts['port'] ) && ! isset( $parts['fragment'] );
	}

	/**
	 * Set or clear one track's link.
	 *
	 * @param int    $post_id A track's post ID.
	 * @param string $link    The link as typed; '' clears it.
	 * @return true|WP_Error True when stored or cleared; an error, with nothing written, for a link
	 *                       that is not on Learn WordPress, while another save holds the lock, and
	 *                       when the database refuses the write.
	 */
	public static function save( $post_id, $link ) {
		$post_id = (int) $post_id;
		$link    = trim( (string) $link );

		if ( $post_id <= 0 ) {
			return new WP_Error( 'wpcpm_invite_track', __( 'That track does not exist.', 'wpcredits-program-manager' ) );
		}

		if ( '' !== $link && ! self::is_link( $link ) ) {
			return new WP_Error(
				'wpcpm_invite_link',
				__( 'The course invitation link must be an https address on learn.wordpress.org, as the course group gives it.', 'wpcredits-program-manager' )
			);
		}

		$token = '';

		for ( $try = 0; $try < self::LOCK_TRIES; $try++ ) {
			if ( $try > 0 ) {
				usleep( 50000 );
			}

			$token = (string) WPCPM_Lock::take( self::LOCK, self::LOCK_TTL );

			if ( '' !== $token ) {
				break;
			}
		}

		if ( '' === $token ) {
			return new WP_Error( 'wpcpm_invite_busy', __( 'Another Administrator is saving a course invitation link right now. Try again in a moment.', 'wpcredits-program-manager' ) );
		}

		try {
			// Read again inside the lock, past what this request's cache holds of the option and its note that
			// the option is not there, so the change is made to what the last save left.
			wp_cache_delete( self::OPTION, 'options' );

			$absent = wp_cache_get( 'notoptions', 'options' );

			if ( is_array( $absent ) && isset( $absent[ self::OPTION ] ) ) {
				unset( $absent[ self::OPTION ] );
				wp_cache_set( 'notoptions', $absent, 'options' );
			}

			$before = self::all();
			$all    = $before;

			if ( '' === $link ) {
				unset( $all[ $post_id ] );
			} else {
				$all[ $post_id ] = $link;
			}

			// Nothing to change: the write would answer no for a value that is already there.
			if ( $all === $before ) {
				return true;
			}

			$written = array() === $all ? delete_option( self::OPTION ) : update_option( self::OPTION, $all, false );

			return $written ? true : self::not_saved();
		} finally {
			WPCPM_Lock::release( self::LOCK, $token );
		}
	}

	/**
	 * The answer for a link that was not saved: the database refused the write, or the post did not hold the box.
	 *
	 * @return WP_Error
	 */
	public static function not_saved() {
		return new WP_Error( 'wpcpm_invite_not_saved', __( 'The course invitation link was not saved. Try again.', 'wpcredits-program-manager' ) );
	}
}
