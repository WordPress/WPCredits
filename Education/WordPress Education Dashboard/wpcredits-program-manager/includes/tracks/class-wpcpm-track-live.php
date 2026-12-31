<?php
/**
 * Tracks - one lock for everything that changes what is live.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The lock over the tracks the live site runs: the compiled options every form and list is read from
 * (`WPCPM_Track_Store::compile()`).
 *
 * A compile reads every published track and writes the whole of what is live, so two at one moment could each write what the
 * other had not read yet. Publish, taking a track off, the seeding, a tick that changes a row and a rebuild after a change of
 * Settings all take this lock before they read the tracks, and what they read from there on is what is stored, past
 * anything this request or the site's object cache holds.
 *
 * **The order, everywhere the same.** A press on one track holds that track's own turn (`WPCPM_Track_Turn`) first and takes this
 * lock second. Whoever holds this lock never asks for a turn (`WPCPM_Track_Turn::take()` refuses at once), so it waits for
 * nobody, and two requests can never each wait for the other.
 *
 * **Who does not get it.** A press says so (`refusal()`) and changes nothing. A rebuild (`rebuild()`), whose setting is saved
 * already, is tried again at the end of the request, and failing that by an event a minute later, until one of them is done.
 *
 * It holds in one request as often as it is taken: a publish run takes it, and the store's own `publish()` inside takes it
 * again. Each `take()` that answers true is followed by one `let_go()`.
 */
final class WPCPM_Track_Live {
	/** The lock's row. */
	const LOCK = 'wpcpm_tracks_live_lock';

	/** How long it holds at most, in seconds: a request killed inside leaves it behind. */
	const TTL = 60;

	/** How often it is asked for, 50 thousandths of a second apart, before the answer is no. */
	const TRIES = 40;

	/** The event that tries a refused rebuild again, and how many seconds later. */
	const REBUILD = 'wpcpm_tracks_rebuild';
	const AFTER   = 60;

	/** The refusal's code. */
	const BUSY = 'wpcpm_track_publish_running';

	/**
	 * This request's token, '' while it does not hold the lock.
	 *
	 * @var string
	 */
	private static $token = '';

	/**
	 * How often this request has taken it and not let go.
	 *
	 * @var int
	 */
	private static $depth = 0;

	/**
	 * Whether a rebuild of this request waits to be tried again.
	 *
	 * @var bool
	 */
	private static $waits = false;

	/**
	 * Listen for the event a refused rebuild books.
	 */
	public static function init(): void {
		add_action( self::REBUILD, array( __CLASS__, 'try_again' ) );
	}

	/**
	 * Take the lock, waiting a moment for whoever holds it.
	 *
	 * A request that holds it already asks whether it still does, since one that outlasted its time was taken over.
	 *
	 * @param int $ttl   How long it holds at most, in seconds.
	 * @param int $tries How often to ask.
	 * @return bool Whether this request holds it now. When not, nothing that is live may be changed.
	 */
	public static function take( int $ttl = self::TTL, int $tries = self::TRIES ): bool {
		if ( self::held() ) {
			self::$token = (string) WPCPM_Lock::extend( self::LOCK, self::$token, $ttl );
			self::$depth = self::held() ? self::$depth + 1 : 0;

			return self::held();
		}

		for ( $try = 0; '' === self::$token && $try < $tries; $try++ ) {
			if ( $try > 0 ) {
				usleep( 50000 );
			}

			self::$token = (string) WPCPM_Lock::take( self::LOCK, $ttl );
		}

		if ( ! self::held() ) {
			return false;
		}

		self::$depth = 1;
		self::read_afresh();

		return true;
	}

	/**
	 * Let go of one taking; the lock itself goes with the last.
	 */
	public static function let_go(): void {
		if ( self::$depth > 0 ) {
			--self::$depth;
		}

		if ( 0 === self::$depth && self::held() ) {
			WPCPM_Lock::release( self::LOCK, self::$token );
			self::$token = '';
		}
	}

	/**
	 * Whether this request holds the lock. The answer changes with each taking and letting go.
	 *
	 * @phpstan-impure
	 *
	 * @return bool
	 */
	public static function held(): bool {
		return '' !== self::$token;
	}

	/**
	 * Do something that changes what is live, under the lock.
	 *
	 * @param callable $work What to do; called with nothing.
	 * @param int      $ttl  How long the lock holds at most, in seconds.
	 * @return mixed What `$work` answers; the refusal, as a WP_Error, when the lock is somebody else's and nothing was done.
	 */
	public static function under( callable $work, int $ttl = self::TTL ) {
		if ( ! self::take( $ttl ) ) {
			return self::refusal();
		}

		try {
			return $work();
		} finally {
			self::let_go();
		}
	}

	/**
	 * What a press that did not get the lock says.
	 *
	 * @return WP_Error
	 */
	public static function refusal(): WP_Error {
		return new WP_Error( self::BUSY, __( 'Nothing was changed: the tracks on the live site are being changed by somebody else right now. Try again in a moment.', 'wpcredits-program-manager' ) );
	}

	/**
	 * Compile the published tracks again, after something they are judged against changed. One that does not get the lock is
	 * tried again at the end of this request, then by the event.
	 *
	 * @return bool Whether it is done; false while it waits.
	 */
	public static function rebuild(): bool {
		if ( self::rebuilt() ) {
			return true;
		}

		if ( ! self::$waits ) {
			self::$waits = true;
			add_action( 'shutdown', array( __CLASS__, 'try_again' ) );
		}

		return false;
	}

	/**
	 * Whether a rebuild this request asked for is still to come.
	 *
	 * @return bool
	 */
	public static function waits(): bool {
		return self::$waits;
	}

	/**
	 * A refused rebuild once more: at the end of the request, then by the event, which books the next one while the lock is
	 * still somebody else's.
	 */
	public static function try_again(): void {
		self::$waits = false;

		if ( ! self::rebuilt() && false === wp_next_scheduled( self::REBUILD ) ) {
			wp_schedule_single_event( time() + self::AFTER, self::REBUILD );
		}
	}

	/**
	 * One rebuild under the lock.
	 *
	 * @return bool False when the lock is somebody else's, and nothing was done.
	 */
	private static function rebuilt(): bool {
		if ( ! self::take() ) {
			return false;
		}

		try {
			WPCPM_Track_Store::compile();
		} finally {
			self::let_go();
		}

		return true;
	}

	/**
	 * Forget what this request, or the site's object cache, holds of the tracks, of what is live and of the settings they
	 * are judged against, so that the next read of each is of the database.
	 */
	private static function read_afresh(): void {
		foreach ( array( 'alloptions', 'notoptions', WPCPM_Settings::OPT_NAME, WPCPM_Tracks::OPT_TRACKS, WPCPM_Track_Store::OPT_SKIPPED ) as $name ) {
			wp_cache_delete( $name, 'options' );
		}

		// A form is compared with its stored copy before it is written.
		foreach ( (array) get_option( WPCPM_Tracks::OPT_TRACKS, array() ) as $row ) {
			wp_cache_delete( WPCPM_Tracks::OPT_FIELDS_PREFIX . ( $row['key'] ?? '' ), 'options' );
		}

		// The list of posts an earlier query answered goes with the mark it was kept under.
		wp_cache_delete( 'last_changed', 'posts' );

		foreach ( WPCPM_Track_Store::all_ids() as $track ) {
			wp_cache_delete( (int) $track, 'posts' );
			wp_cache_delete( (int) $track, 'post_meta' );
		}

		WPCPM_Tracks::flush();
	}
}
