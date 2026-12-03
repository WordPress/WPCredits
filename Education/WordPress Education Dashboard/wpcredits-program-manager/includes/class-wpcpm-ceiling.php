<?php
/**
 * Counted claims in fixed time windows: the one rate-limit primitive.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * How many times something may happen in a window, kept as one option per key and window.
 *
 * Every ceiling in the Institutions module is this class: the public form's five submissions
 * an hour per address and forty a day for the whole site, the dwell token's single use, an
 * institution's signed-agreement uploads and template generations per day. Each of those was
 * about to become its own counter with its own shape and its own race; one primitive means
 * the race is thought about once.
 *
 * Time is cut into windows of a fixed length. Every window has a number, the bucket,
 * `floor( time() / $window )`, and a key's claims in one bucket are one row in the options
 * table named after the pair. The row is created with `add_option()`, which is one INSERT
 * that reports failure when the row already exists, so two requests arriving in the same
 * instant cannot both be the first. That is what makes a limit of 1 exact within its window,
 * and the dwell token relies on it: a harvested token is refused on its second use however
 * close the two uses are. Within its window, and not for ever: `option_name()` says what a
 * caller with a limit of one is promised at a bucket boundary. Above 1 the count is read and
 * written back, and two requests that read the same number can each add one and land on the
 * same total, so a ceiling of five can admit a sixth under a burst. That is the price of not
 * taking a lock on every submission, and every ceiling here is a nuisance control rather than
 * an entitlement.
 *
 * The first-claim row carries no timestamp and no amount, deliberately. `add_option()` is an
 * `INSERT ... ON DUPLICATE KEY UPDATE` that reports success by rows affected, so a second
 * first claim writing a different value would overwrite the winner's row and be told it won.
 * Two first claims write byte-identical rows - one place taken, whatever the amount - and the
 * second is told the truth. A claim for more than one place then raises the row to its amount
 * with the same write every later claim uses, and that write reopens the race above for the
 * moment it takes: a second first claim whose INSERT lands after it overwrites the count and
 * is told it won. That is the read-and-write race in a different order, not a new one, and the
 * one ceiling counted in things rather than events (the import's rows a day) is a nuisance
 * control like the rest. What the marker row buys is that the second claim is refused in every
 * ordering where it used to be admitted on top of a row it had just overwritten.
 *
 * Nothing here is autoloaded. There is a row per key per window and each lives for a few
 * hours, and a row that loads on every page of the site to say how many times a form was
 * posted last Tuesday is exactly the kind of option that accumulates until the site is slow.
 *
 * The window and the bucket are stored inside the value rather than parsed out of the name.
 * The name is a hash, so a key can be anything (an address hash, a record ID, a token) and
 * nothing about it is readable in the options table, and a hash cannot be dated. `sweep()`
 * reads the value instead and removes what is old by the row's own clock, whichever window
 * it was cut for.
 */
class WPCPM_Ceiling {

	/** Option name prefix. The rest is `md5( key . '|' . bucket )`. */
	const PREFIX = 'wpcpm_ceiling_';

	/** The daily cron that removes rows whose window has long passed. */
	const CRON_SWEEP = 'wpcpm_ceiling_sweep';

	/**
	 * How many windows behind the current one a row is kept.
	 *
	 * Two, so a row is never swept while a request that read the bucket number a moment
	 * before the boundary could still be counting against it, and so the previous window is
	 * still there to read when somebody asks why a form was refused an hour ago.
	 */
	const KEEP_WINDOWS = 2;

	/** Value shape version, so a later shape can tell an older row from a broken one. */
	const VERSION = 1;

	/**
	 * The suite's clock, or null for the real one (`for_tests()`).
	 *
	 * @var callable|null
	 */
	private static $clock = null;

	/**
	 * Replace the clock the windows are cut by. Test-only: a suite that has to say when an hour
	 * turns hands a clock of its own, and null puts the real one back.
	 *
	 * @param callable|null $clock Answers the current Unix time.
	 */
	public static function for_tests( $clock = null ) {
		self::$clock = is_callable( $clock ) ? $clock : null;
	}

	/**
	 * When the current window of a length closes and the next one opens: the moment a key
	 * refused in this window is counted afresh, the turn of the clock hour for a window of an
	 * hour. The buckets `claim()` counts in, so a sentence that says when to try again says the
	 * moment the ceiling itself lets go (1.123.58).
	 *
	 * @param int $window Window length in seconds.
	 * @return int A Unix time.
	 */
	public static function resets_at( $window ) {
		$window = self::window( $window );

		return ( self::bucket( $window ) + 1 ) * $window;
	}

	/**
	 * Hook the sweep. Scheduling it is the module's job at activation.
	 */
	public static function init() {
		add_action( self::CRON_SWEEP, array( __CLASS__, 'sweep' ) );
	}

	/**
	 * Claim one of the `$limit` places in the current window for a key.
	 *
	 * True means the claim was counted and the caller may proceed. False means the window is
	 * full, or the limit admits nobody, or another request created the row in the same
	 * instant: that request's claim counts and this one is refused, which is wrong only in
	 * the safe direction and only in that instant.
	 *
	 * **`$amount` is for ceilings counted in things rather than in events.** The import's
	 * six-hundred-rows-a-day is one claim of however many rows the file holds, not six hundred
	 * claims: a loop calling this once per row would write six hundred option rows to learn
	 * one answer, and would admit a file that goes over the line halfway through. Claiming the
	 * whole amount at once means a batch that does not fit is refused before a row is parsed,
	 * which is where the spec puts it.
	 *
	 * A claim larger than the whole limit can never fit and is refused rather than clamped, so
	 * a caller cannot get a free pass by asking for too much.
	 *
	 * @param string $key    What is being limited, e.g. `'dwell:' . $hash`. Never a raw
	 *                       address: callers pass `wp_hash()` of one.
	 * @param int    $limit  How many claims a window admits.
	 * @param int    $window Window length in seconds.
	 * @param int    $amount How much of the window's allowance this claim takes. One by
	 *                       default, which is every caller that counts events.
	 * @return bool Whether the claim was counted.
	 */
	public static function claim( $key, $limit, $window, $amount = 1 ) {
		$limit  = (int) $limit;
		$amount = max( 1, (int) $amount );
		$window = self::window( $window );
		$bucket = self::bucket( $window );
		$name   = self::option_name( $key, $bucket );

		if ( $limit < 1 || $amount > $limit ) {
			return false;
		}

		$row = get_option( $name );

		if ( false === $row ) {
			// The first claim in this window. `add_option()` is the test-and-set: one INSERT
			// that fails when the row is already there, so two first claims arriving together
			// cannot both succeed, and a limit of 1 is exact. Never autoloaded.
			//
			// The row is one place taken, whatever the amount. add_option() reports success by
			// rows affected, and a row carrying the amount let a second first claim of a
			// different size overwrite the winner's row and be told it won (class docblock).
			// A refusal here is another request's row landing in the same instant: that
			// claim counts and this one does not, which is wrong only in the safe direction.
			if ( ! add_option( $name, self::row( $window, $bucket, 1 ), '', false ) ) {
				return false;
			}

			if ( 1 === $amount ) {
				return true;
			}

			// The rest of the amount, through the same write as every later claim. This
			// request holds the row, so the count is known without reading it back, which
			// also keeps clear of the "not there" answer WordPress caches for a name it was
			// just asked about.
			$total = $amount;
		} else {
			$count = self::count_of( $row );

			if ( $count + $amount > $limit ) {
				return false;
			}

			$total = $count + $amount;
		}

		update_option( $name, self::row( $window, $bucket, $total ), false );

		return true;
	}

	/**
	 * Give back places a claim took in the current window, when what it was claimed for did not
	 * happen.
	 *
	 * Read and written back, as a later claim is, with the same race: two releases that read the
	 * same count give back one place between them, and a release and a claim that read the same
	 * count keep only one of their two writes. Every ceiling here is a nuisance control, so that
	 * is the price of taking no lock, as it is for claims. The count never goes below zero, and a
	 * window with no row, or none above zero, is left as it is. A release that lands after the
	 * window of its claim has closed gives back a place of the window it lands in.
	 *
	 * @param string $key    What is being limited, as it was claimed.
	 * @param int    $window Window length in seconds, the same one `claim()` was given.
	 * @param int    $amount How many places to give back. One by default, and one for an amount
	 *                       of zero or less, as `claim()` takes one.
	 * @return bool Whether a place was given back.
	 */
	public static function release( $key, $window, $amount = 1 ) {
		$window = self::window( $window );
		$bucket = self::bucket( $window );
		$name   = self::option_name( $key, $bucket );
		$count  = self::count_of( get_option( $name ) );

		if ( $count < 1 ) {
			return false;
		}

		update_option( $name, self::row( $window, $bucket, max( 0, $count - max( 1, (int) $amount ) ) ), false );

		return true;
	}

	/**
	 * Let go of a key claimed with a limit of one, the lock of a job in flight: the current window's row
	 * is deleted, so the next claim in the window is a first claim again.
	 *
	 * `release()` leaves the row at zero, and a claim that finds a row counts by reading it and writing
	 * it back, so two requests that arrive after a release can both be told yes. A first claim is one
	 * INSERT that only one request wins, which is what keeps a lock exact after it has been let go. On a
	 * key with a larger limit this forgets every place taken in the window, so it is for locks only.
	 *
	 * Windows are cut by the clock, so a job can end in the window after the one it was claimed in, where
	 * another request may have taken the lock meanwhile. Give `$until`, what `resets_at()` answered just
	 * before the claim, and the row of the claim's own window is deleted, never the next one's. Without
	 * it, the current window's row is deleted.
	 *
	 * @param string   $key    What is being limited, as it was claimed.
	 * @param int      $window Window length in seconds, the same one `claim()` was given.
	 * @param int|null $until  `resets_at( $window )` read just before the claim, or null for the current window.
	 * @return bool Whether a row was there to delete.
	 */
	public static function unlock( $key, $window, $until = null ) {
		$window = self::window( $window );
		$bucket = null === $until ? self::bucket( $window ) : (int) floor( (int) $until / $window ) - 1;

		return (bool) delete_option( self::option_name( $key, $bucket ) );
	}

	/**
	 * How many claims the current window holds for a key.
	 *
	 * @param string $key    What is being limited.
	 * @param int    $window Window length in seconds, the same one `claim()` was given.
	 * @return int
	 */
	public static function count( $key, $window ) {
		$window = self::window( $window );

		return self::count_of( get_option( self::option_name( $key, self::bucket( $window ) ) ) );
	}

	/**
	 * Remove the rows whose window is long past. The daily cron body.
	 *
	 * A row is judged by its own window and bucket, read from its value: the name says
	 * nothing about when it was cut, and a row cut for a day-long window is still current
	 * when an hour-long one from the same moment is stale. Anything under the prefix this
	 * class cannot read goes too, because nothing will ever claim against it again and
	 * nothing else will ever remove it.
	 *
	 * @return int How many rows were removed.
	 */
	public static function sweep() {
		$swept = 0;

		foreach ( self::names() as $name ) {
			if ( ! self::is_stale( get_option( $name ) ) ) {
				continue;
			}

			delete_option( $name );
			++$swept;
		}

		return $swept;
	}

	/**
	 * Remove every row, current or not. Called on uninstall.
	 *
	 * @return int How many rows were removed.
	 */
	public static function delete_all() {
		$names = self::names();

		foreach ( $names as $name ) {
			delete_option( $name );
		}

		return count( $names );
	}

	/**
	 * Build a key from parts.
	 *
	 * Each part goes through `sanitize_key()` except one that is a hash, which is kept whole.
	 * Callers pass `wp_hash()` of an address rather than the address, and that is the point
	 * of the rule: a raw address sanitized loses its dots, so two addresses could share a key,
	 * and a hashed one is never readable from the options table.
	 *
	 * @param string ...$parts Key parts, joined with `:`.
	 * @return string
	 */
	public static function key( ...$parts ) {
		$clean = array();

		foreach ( $parts as $part ) {
			$part = (string) $part;

			$clean[] = preg_match( '/^[0-9a-f]{32,128}$/i', $part ) ? $part : sanitize_key( $part );
		}

		return implode( ':', $clean );
	}

	/**
	 * Every option name under the prefix.
	 *
	 * @return string[]
	 */
	private static function names() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Rows are addressable only by exact name; this runs from the daily sweep and from uninstall.
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::PREFIX ) . '%' ) );

		return array_map( 'strval', (array) $names );
	}

	/**
	 * Whether a stored row is older than `KEEP_WINDOWS` windows of its own length.
	 *
	 * @param mixed $row The option value.
	 * @return bool
	 */
	private static function is_stale( $row ) {
		if ( ! is_array( $row ) || empty( $row['window'] ) || ! isset( $row['bucket'] ) ) {
			return true;
		}

		$window = self::window( $row['window'] );

		return ( self::bucket( $window ) - (int) $row['bucket'] ) > self::KEEP_WINDOWS;
	}

	/**
	 * The option name for a key in a bucket.
	 *
	 * The bucket in the name is what makes a claim a count inside a window rather than a count
	 * for ever, and it is the whole of what "single use" means to a caller with a limit of one:
	 * exact inside the window, and starting again in the next one. `WPCPM_Form_Guard` claims a
	 * dwell token for the token's own twelve hours, so a token minted a minute before a
	 * boundary and posted again a minute after it meets an empty count (FANON-4). Documented
	 * rather than closed: a claim that outlived its window would need a row `sweep()` never
	 * removes, and the replay it would prevent is already bounded by the per-actor ceiling of
	 * five submissions an hour, which counts submissions and not tokens.
	 *
	 * @param string $key    What is being limited.
	 * @param int    $bucket Bucket number.
	 * @return string
	 */
	private static function option_name( $key, $bucket ) {
		return self::PREFIX . md5( (string) $key . '|' . (int) $bucket );
	}

	/**
	 * The current bucket number for a window length.
	 *
	 * @param int $window Window length in seconds, already floored by `window()`.
	 * @return int
	 */
	private static function bucket( $window ) {
		return (int) floor( self::now() / $window );
	}

	/**
	 * The current Unix time: the real clock, or the suite's.
	 *
	 * @return int
	 */
	private static function now() {
		return null !== self::$clock ? (int) call_user_func( self::$clock ) : time();
	}

	/**
	 * A usable window length: whole seconds, at least one.
	 *
	 * @param mixed $window Window length as given.
	 * @return int
	 */
	private static function window( $window ) {
		return max( 1, (int) $window );
	}

	/**
	 * The stored row. Deterministic for a given count; see the class docblock for why.
	 *
	 * @param int $window Window length in seconds.
	 * @param int $bucket Bucket number.
	 * @param int $count  Claims so far.
	 * @return array
	 */
	private static function row( $window, $bucket, $count ) {
		return array(
			'v'      => self::VERSION,
			'window' => (int) $window,
			'bucket' => (int) $bucket,
			'count'  => (int) $count,
		);
	}

	/**
	 * The count held by a stored row, or zero for anything that is not one.
	 *
	 * @param mixed $row The option value.
	 * @return int
	 */
	private static function count_of( $row ) {
		if ( ! is_array( $row ) || ! isset( $row['count'] ) ) {
			return 0;
		}

		return max( 0, (int) $row['count'] );
	}
}
