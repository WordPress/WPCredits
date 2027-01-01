<?php
/**
 * The Monday email of applications that wait too long, from institutions, mentors and sponsors together (1.123.169).
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Once a week, on Monday at 07:00 on the site's own clock, the applications that have waited longer than the number of
 * days set under **Settings**, **Who is emailed** are named in one email. Nothing goes when none has.
 *
 * **What waits** is what Overview's waiting rows count, read by the same readers: the open states of each kind, a test
 * institution's application left out and a test sponsor's counted.
 *
 * **Who is told** is who gets that kind's first email: the Administrator an institution's application was given to, and
 * nobody else, or the people the kind's own setting names (`WPCPM_Institutions::recipients()`). A person who gets two
 * kinds gets one email with both, and an email holds no word of a kind its reader does not get.
 *
 * **When.** One event at a time: the next Monday, worked out on the site's clock each time, so a change to summer time
 * moves nothing. The week is noted under a lock before the first email goes, also when there is nothing to send, so a
 * job that runs twice sends once. A Monday whose job never ran is made up by the next run of that week. The week the
 * plugin is installed, updated or switched on again in is noted as done, so nobody is written to in the middle of it.
 */
final class WPCPM_Applications_Weekly {

	/** The one event, booked again each time it has run. */
	const CRON = 'wpcpm_applications_weekly';

	/** The Monday (`Y-m-d`, on the site's clock) of the last week that is done. */
	const OPT_WEEK = 'wpcpm_applications_week';

	/** The lock one run holds (`WPCPM_Lock`). */
	const LOCK = 'wpcpm_applications_weekly_lock';

	/** How long a run holds the lock at most, in seconds. */
	const LOCK_TTL = 600;

	/** The email's id in the catalog. */
	const MAIL = 'applications-waiting-weekly';

	/** The hour of Monday the event runs at, on the site's clock. */
	const HOUR = 7;

	/** The kinds, in the order two of one moment are named in. */
	const INSTITUTION = 'institution';
	const MENTOR      = 'mentor';
	const SPONSOR     = 'sponsor';

	/** The setting that names who gets each kind's first email. */
	const TOLD_BY = array(
		self::INSTITUTION => 'agreement_notify',
		self::MENTOR      => 'mentor_notify',
		self::SPONSOR     => 'sponsor_notify',
	);

	/**
	 * Hang the run on its hook, and keep the next one on the clock.
	 */
	public static function init() {
		add_action( self::CRON, array( __CLASS__, 'run_weekly' ) );
		add_action( 'init', array( __CLASS__, 'sync_schedule' ), 20 );
	}

	/**
	 * Put the next run on the clock when none is there: at once while this week is still to do, else next Monday. With
	 * no week noted, which is a new installation's or an update's first load, this week is noted as done.
	 */
	public static function sync_schedule() {
		if ( wp_next_scheduled( self::CRON ) ) {
			return;
		}

		$now   = time();
		$week  = self::week_of( $now );
		$noted = (string) get_option( self::OPT_WEEK, '' );

		if ( '' === $noted ) {
			update_option( self::OPT_WEEK, $week, false );

			$noted = $week;
		}

		wp_schedule_single_event( $noted === $week ? self::next_monday( $now ) : $now, self::CRON );
	}

	/**
	 * Take the event off the clock and forget the week, when the plugin is switched off.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON );
		delete_option( self::OPT_WEEK );
	}

	/**
	 * Monday 07:00 of the week a time is in, on the site's clock.
	 *
	 * @param int $now Unix time.
	 * @return DateTimeImmutable
	 */
	private static function monday( $now ) {
		$at = ( new DateTimeImmutable( '@' . (int) $now ) )->setTimezone( wp_timezone() );

		return $at->modify( '-' . ( (int) $at->format( 'N' ) - 1 ) . ' days' )->setTime( self::HOUR, 0 );
	}

	/**
	 * The week whose email is due at a time, by its Monday: the last Monday whose 07:00 has passed.
	 *
	 * @param int $now Unix time.
	 * @return string `Y-m-d`.
	 */
	public static function week_of( $now ) {
		$monday = self::monday( $now );

		return ( $monday->getTimestamp() > (int) $now ? $monday->modify( '-7 days' ) : $monday )->format( 'Y-m-d' );
	}

	/**
	 * The next Monday 07:00 after a time, on the site's clock.
	 *
	 * @param int $now Unix time.
	 * @return int
	 */
	public static function next_monday( $now ) {
		$monday = self::monday( $now );

		return ( $monday->getTimestamp() > (int) $now ? $monday : $monday->modify( '+7 days' ) )->getTimestamp();
	}

	/**
	 * The hook's callback: the run, then the next one on the clock.
	 */
	public static function run_weekly() {
		self::run();
		self::sync_schedule();
	}

	/**
	 * The week's run: one email to each person who is told about an application that waits too long.
	 *
	 * @param int $now Unix time; 0 for the current time.
	 * @return int How many emails were handed off.
	 */
	public static function run( $now = 0 ) {
		$now  = $now > 0 ? (int) $now : time();
		$week = self::week_of( $now );

		if ( (string) get_option( self::OPT_WEEK, '' ) === $week ) {
			return 0;
		}

		$token = WPCPM_Lock::take( self::LOCK, self::LOCK_TTL );

		if ( '' === $token ) {
			return 0;
		}

		$sent = 0;

		try {
			// Read again under the lock, from the table: another run may have noted the week since. A week that cannot be
			// noted sends nothing, since the next run would send it again.
			self::forget_week();

			if ( (string) get_option( self::OPT_WEEK, '' ) === $week || ! update_option( self::OPT_WEEK, $week, false ) ) {
				return 0;
			}

			$days = max( 1, (int) WPCPM_Settings::get_value( 'application_remind_days', 7 ) );

			foreach ( self::emails( self::late( $now - $days * DAY_IN_SECONDS ) ) as $email ) {
				$to     = $email['to'];
				$rows   = $email['rows'];
				$build  = static function () use ( $rows, $days ) {
					return WPCPM_Mail_Templates::mail( self::MAIL, self::values( $rows, $days ) );
				};
				$handed = $to instanceof WP_User ? WPCPM_Mail::send( $to, self::MAIL, $build ) : WPCPM_Mail::send_to( $to, self::MAIL, $build );

				if ( $handed ) {
					++$sent;
				}
			}
		} finally {
			WPCPM_Lock::release( self::LOCK, $token );
		}

		return $sent;
	}

	/**
	 * Drop what this request's cache holds of the week, its own key and its place in `notoptions` and `alloptions`, so the
	 * next read is the table's.
	 */
	private static function forget_week() {
		wp_cache_delete( self::OPT_WEEK, 'options' );

		foreach ( array( 'notoptions', 'alloptions' ) as $list ) {
			$cached = wp_cache_get( $list, 'options' );

			if ( is_array( $cached ) && array_key_exists( self::OPT_WEEK, $cached ) ) {
				unset( $cached[ self::OPT_WEEK ] );
				wp_cache_set( $list, $cached, 'options' );
			}
		}
	}

	/**
	 * The applications that wait and came in before a time, the oldest first: each kind by the reader Overview's count
	 * of it uses.
	 *
	 * @param int $before Unix time.
	 * @return array<int,array{kind: string, id: int, at: int, name: string, url: string}>
	 */
	private static function late( $before ) {
		$found = array();

		foreach ( WPCPM_Test_Institutions::real_application_ids( WPCPM_Institution_Application::application_ids( WPCPM_Institutions::open_states() ) ) as $id ) {
			$post = get_post( $id );

			if ( $post instanceof WP_Post ) {
				$found[] = self::row( self::INSTITUTION, $post, (string) $post->post_title, WPCPM_Institution_Application::queue_url( $id ) );
			}
		}

		foreach ( WPCPM_Mentor_Application::applications( WPCPM_Mentor_Application::open_states() ) as $post ) {
			$found[] = self::row( self::MENTOR, $post, WPCPM_Mentor_Application::name_of( $post ), WPCPM_Admin_Redirects::mentors( 'queue', array( 'mapp_ref' => WPCPM_Mentor_Application::reference_of( $post ) ) ) );
		}

		foreach ( WPCPM_Sponsor_Application::application_ids( WPCPM_Sponsor_Application::open_states() ) as $id ) {
			$post = get_post( $id );

			if ( $post instanceof WP_Post ) {
				$found[] = self::row( self::SPONSOR, $post, (string) WPCPM_Sponsor_Application::facts( $post )['company'], WPCPM_Sponsor_Application::queue_url( $id ) );
			}
		}

		$found = array_values(
			array_filter(
				$found,
				static function ( $one ) use ( $before ) {
					return $one['at'] > 0 && $one['at'] < $before;
				}
			)
		);
		$order = array_flip( array_keys( self::TOLD_BY ) );

		usort(
			$found,
			static function ( $one, $other ) use ( $order ) {
				return array( $one['at'], $order[ $one['kind'] ], $one['id'] ) <=> array( $other['at'], $order[ $other['kind'] ], $other['id'] );
			}
		);

		return $found;
	}

	/**
	 * One application, as the email needs it.
	 *
	 * @param string  $kind The kind.
	 * @param WP_Post $post The application.
	 * @param string  $name The applicant's name as stored.
	 * @param string  $url  Where it is opened.
	 * @return array{kind: string, id: int, at: int, name: string, url: string}
	 */
	private static function row( $kind, WP_Post $post, $name, $url ) {
		return array(
			'kind' => $kind,
			'id'   => (int) $post->ID,
			'at'   => (int) get_post_time( 'U', true, $post ),
			'name' => trim( (string) preg_replace( '/\s+/u', ' ', (string) $name ) ),
			'url'  => (string) $url,
		);
	}

	/**
	 * The emails to send: each person once, with the applications they are told about and no other.
	 *
	 * @param array $rows `late()`.
	 * @return array<string,array{to: WP_User|string, rows: array}>
	 */
	private static function emails( array $rows ) {
		$asked  = array();
		$emails = array();

		foreach ( $rows as $row ) {
			$given = self::INSTITUTION === $row['kind'] ? WPCPM_Institution_Assignment::contact_for( WPCPM_Institution_Assignment::for_application( $row['id'] ) ) : null;

			if ( null !== $given ) {
				$told = array_filter( array( get_userdata( (int) $given['user_id'] ) ) );
			} else {
				if ( ! isset( $asked[ $row['kind'] ] ) ) {
					$asked[ $row['kind'] ] = WPCPM_Institutions::recipients( self::TOLD_BY[ $row['kind'] ] );
				}

				$told = $asked[ $row['kind'] ];
			}

			// One person is one account, or one address however it was typed, and has a row once.
			foreach ( $told as $one ) {
				$who = $one instanceof WP_User ? 'account ' . (int) $one->ID : 'address ' . strtolower( (string) $one );

				if ( ! isset( $emails[ $who ] ) ) {
					$emails[ $who ] = array(
						'to'   => $one,
						'rows' => array(),
					);
				}

				$emails[ $who ]['rows'][ $row['kind'] . ' ' . $row['id'] ] = $row;
			}
		}

		return $emails;
	}

	/**
	 * What the email's placeholders hold, in the language the email is being built in.
	 *
	 * @param array $rows The applications it names.
	 * @param int   $days The number of days they have waited longer than.
	 * @return array<string,string>
	 */
	private static function values( array $rows, $days ) {
		return array(
			'site_name'    => WPCPM_Mail::site_name(),
			'waiting'      => self::waiting( count( $rows ) ),
			'days'         => self::days( $days ),
			'applications' => implode( "\r\n", array_map( array( __CLASS__, 'line' ), $rows ) ),
		);
	}

	/**
	 * How many have waited, as the start of a sentence that goes on "longer than 7 days".
	 *
	 * @param int $count How many.
	 * @return string
	 */
	private static function waiting( $count ) {
		return sprintf(
			/* translators: %s: how many applications. The words "longer than 7 days" follow. */
			_n( '%s application has waited', '%s applications have waited', (int) $count, 'wpcredits-program-manager' ),
			number_format_i18n( (int) $count )
		);
	}

	/**
	 * The number of days, in words.
	 *
	 * @param int $days How many.
	 * @return string
	 */
	private static function days( $days ) {
		return sprintf(
			/* translators: %s: a number of days, after the words "longer than". */
			_n( '%s day', '%s days', (int) $days, 'wpcredits-program-manager' ),
			number_format_i18n( (int) $days )
		);
	}

	/**
	 * One application's line: "<name>, <kind>, since <day>: <link>", the link left out while there is no page to open.
	 *
	 * @param array $row One of `late()`.
	 * @return string
	 */
	private static function line( array $row ) {
		$name = '' !== $row['name'] ? $row['name'] : __( '(no name)', 'wpcredits-program-manager' );
		$day  = WPCPM_Dates::day( (int) $row['at'] );

		if ( self::MENTOR === $row['kind'] ) {
			/* translators: 1: the name of a person who applied to be a mentor, 2: the day they applied. */
			$line = sprintf( __( '%1$s, mentor, since %2$s', 'wpcredits-program-manager' ), $name, $day );
		} elseif ( self::SPONSOR === $row['kind'] ) {
			/* translators: 1: the name of a company that applied to be a sponsor, 2: the day it applied. */
			$line = sprintf( __( '%1$s, sponsor, since %2$s', 'wpcredits-program-manager' ), $name, $day );
		} else {
			/* translators: 1: the name of an institution that applied, 2: the day it applied. */
			$line = sprintf( __( '%1$s, institution, since %2$s', 'wpcredits-program-manager' ), $name, $day );
		}

		return '' !== $row['url'] ? $line . ': ' . $row['url'] : $line;
	}
}
