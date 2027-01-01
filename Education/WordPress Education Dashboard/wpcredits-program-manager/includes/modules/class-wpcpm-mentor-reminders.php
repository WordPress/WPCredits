<?php
/**
 * The reminders to selected applicants who have not completed the mentors' course.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Emails a selected applicant twice at most while the course does not show on their WordPress.org profile.
 *
 * - The first email goes 14 days after the days of the application started, the second 14 days before it closes, each once.
 *   A new selection starts the days again, and the two emails with them.
 * - Nobody gets both within 14 days: with less time than that between the two, only the second goes.
 * - It goes only while the daily check of these days found that the course does not show, because the emails say so. A
 *   profile the check could not read gets none.
 * - At most 20 go in a day, the applications that close soonest first.
 *
 * `due()` is the one place that decides who is emailed: the daily run sends to the people it names (`run()`), and the
 * sentence beside the switch counts them (`sentence()`). Two selected applications of one address are one person, who is
 * emailed about the one that closes last.
 *
 * What was sent is the history of the application and nothing else, so its page, its list and this class agree. The texts
 * are the two templates', in includes/mail/templates/mentor-applications.php.
 */
final class WPCPM_Mentor_Reminders {

	/** The setting that turns the emails on. */
	const SETTING = 'mentor_course_reminders';

	/** The first email's id in the catalog. */
	const MAIL_COURSE = 'mentor-course-reminder';

	/** The second email's id, the one before the application closes. */
	const MAIL_CLOSING = 'mentor-closing-reminder';

	/** The days from the start to the first email, from the second to the closing day, and the fewest between the two. */
	const DAYS = 14;

	/** The most emails of a day. */
	const PER_DAY = 20;

	/** How long a look of the daily check holds: a day, and one that was missed. */
	const LOOK_HOLDS = 172800;

	/** How many went on the last day one did: `day` and `sent`. */
	const OPT_SENT = 'wpcpm_mentor_reminders_sent';

	/** The run's lock. */
	const LOCK = 'wpcpm_mentor_reminders_lock';

	/** Long enough for a day's emails over a slow mail server. */
	const LOCK_TTL = 900;

	/**
	 * Whether the emails are on.
	 *
	 * @phpstan-impure A run asks it again after another request may have changed it.
	 *
	 * @return bool
	 */
	public static function enabled(): bool {
		return (bool) WPCPM_Settings::get_value( self::SETTING, false );
	}

	/**
	 * What keeps every email back, whatever the switch says: `link` with no course link to send, `check` while the daily
	 * check is off and nobody would know that the course shows.
	 *
	 * @return string '' for nothing.
	 */
	public static function kept_back_by(): string {
		if ( '' === trim( (string) WPCPM_Settings::get_value( 'mentor_course_link', '' ) ) ) {
			return 'link';
		}

		return WPCPM_Settings::get_value( 'checker_cron_enabled', false ) ? '' : 'check';
	}

	/**
	 * Everybody who is due an email, the application that closes soonest first.
	 *
	 * @param int $now A Unix time.
	 * @return array<int, array{post: WP_Post, posts: WP_Post[], mail: string, closes: int}> The application, all the
	 *               selected ones of the same person, the email's id and when the application closes.
	 */
	public static function due( int $now ): array {
		if ( '' !== self::kept_back_by() ) {
			return array();
		}

		$people = array();

		foreach ( WPCPM_Mentor_Application::listed( array( WPCPM_Mentor_Application::STATE_SELECTED ) ) as $post ) {
			$email = mb_strtolower( (string) WPCPM_Mentor_Application::email_of( $post ) );

			if ( '' !== $email ) {
				$people[ $email ][] = $post;
			}
		}

		$out = array();

		foreach ( $people as $posts ) {
			$row = self::due_of( $posts, $now );

			if ( null !== $row ) {
				$out[] = $row;
			}
		}

		usort(
			$out,
			static function ( array $a, array $b ) {
				return array( $a['closes'], $a['post']->ID ) <=> array( $b['closes'], $b['post']->ID );
			}
		);

		return $out;
	}

	/**
	 * Those of them who get their email on the day of a moment: as many as that day still has room for.
	 *
	 * @param int $now A Unix time.
	 * @return array<int, array{post: WP_Post, posts: WP_Post[], mail: string, closes: int}>
	 */
	public static function today( int $now ): array {
		return array_slice( self::due( $now ), 0, max( 0, self::PER_DAY - self::sent_on( $now ) ) );
	}

	/**
	 * The daily run's last step: email those who get one today.
	 *
	 * @param int $now A Unix time, or 0 for now.
	 * @return int How many went.
	 */
	public static function run( int $now = 0 ): int {
		$now = $now > 0 ? $now : time();

		if ( ! self::enabled() ) {
			return 0;
		}

		$token = WPCPM_Lock::take( self::LOCK, self::LOCK_TTL );

		if ( '' === $token ) {
			return 0;
		}

		$sent = 0;

		try {
			foreach ( self::today( $now ) as $row ) {
				// Somebody may have turned the emails off, or taken the link away, while the last one went.
				self::forget_settings();

				if ( ! self::enabled() || '' !== self::kept_back_by() ) {
					break;
				}

				if ( self::send( $row, $now ) ) {
					++$sent;
					update_option(
						self::OPT_SENT,
						array(
							'day'  => wp_date( 'Y-m-d', $now ),
							'sent' => self::sent_on( $now ) + 1,
						),
						false
					);
				}
			}
		} finally {
			WPCPM_Lock::release( self::LOCK, $token );
		}

		return $sent;
	}

	/**
	 * What the switch does, for the line under it: while it is off, how many people would get an email in the next daily
	 * run, with its day, since the run of today may be over; while it is on, how many went today and how many people are
	 * due one.
	 *
	 * @param int $now A Unix time, or 0 for now.
	 * @return string
	 */
	public static function sentence( int $now = 0 ): string {
		$now = $now > 0 ? $now : time();

		switch ( self::kept_back_by() ) {
			case 'link':
				return __( 'Nobody gets an email while Mentors\' course invitation link is empty.', 'wpcredits-program-manager' );

			case 'check':
				return __( 'Nobody gets an email while Check every day, under Mentor Status Checker, is off.', 'wpcredits-program-manager' );
		}

		if ( self::enabled() ) {
			return sprintf(
				/* translators: 1: a number of emails, 2: a number of people. */
				__( 'Emails sent today: %1$s. People due one now: %2$s.', 'wpcredits-program-manager' ),
				number_format_i18n( self::sent_on( $now ) ),
				number_format_i18n( count( self::due( $now ) ) )
			);
		}

		// A run that is late comes with the next visit, so now.
		$next  = max( $now, (int) wp_next_scheduled( WPCPM_Mentor_Application::CRON_DAILY ) );
		$day   = wp_date( (string) get_option( 'date_format', 'F j, Y' ), $next );
		$get   = count( self::today( $next ) );
		$wait  = count( self::due( $next ) ) - $get;
		$words = 0 === $get
			/* translators: %s: a day. */
			? sprintf( __( 'If this were on, nobody would get an email in the next daily run, on %s.', 'wpcredits-program-manager' ), $day )
			: sprintf(
				/* translators: 1: a number of people, 2: a day. */
				_n( 'If this were on, %1$s person would get an email in the next daily run, on %2$s.', 'If this were on, %1$s people would get an email in the next daily run, on %2$s.', $get, 'wpcredits-program-manager' ),
				number_format_i18n( $get ),
				$day
			);

		if ( $wait < 1 ) {
			return $words;
		}

		return $words . ' ' . sprintf(
			/* translators: %s: a number of people. */
			_n( '%s person would wait for another day.', '%s people would wait for another day.', $wait, 'wpcredits-program-manager' ),
			number_format_i18n( $wait )
		);
	}

	/**
	 * When an applicant was last reminded since their last selection.
	 *
	 * @param WP_Post $post The application.
	 * @return int A Unix time, or 0 for not yet.
	 */
	public static function reminded_at( WP_Post $post ): int {
		$sent = self::sent_to( $post );

		return array() === $sent ? 0 : max( $sent );
	}

	/**
	 * How many emails went on the day a moment falls on.
	 *
	 * @param int $now A Unix time.
	 * @return int
	 */
	private static function sent_on( int $now ): int {
		$kept = get_option( self::OPT_SENT, array() );

		return is_array( $kept ) && isset( $kept['day'], $kept['sent'] ) && wp_date( 'Y-m-d', $now ) === $kept['day'] ? max( 0, (int) $kept['sent'] ) : 0;
	}

	/**
	 * What one person is due, from all their selected applications.
	 *
	 * @param WP_Post[] $posts The applications, at least one.
	 * @param int       $now   A Unix time.
	 * @return array{post: WP_Post, posts: WP_Post[], mail: string, closes: int}|null Null for nothing.
	 */
	private static function due_of( array $posts, int $now ): ?array {
		$last   = null;
		$closes = 0;
		$told   = 0;

		foreach ( $posts as $post ) {
			$check = WPCPM_Mentor_Application::last_check( $post );
			$at    = WPCPM_Mentor_Application::closes_at( $post );

			// Ready by one of them, or with days that have not started on one: no email would be true.
			if ( $at <= 0 || ( isset( $check['state'] ) && 'completed' === $check['state'] ) ) {
				return null;
			}

			if ( $at > $closes ) {
				$last   = $post;
				$closes = $at;
			}

			$told = max( $told, self::last_email( $post ) );
		}

		if ( null === $last || ! self::course_is_missing( $last, $now ) ) {
			return null;
		}

		$mail = self::mail_due( $last, $closes, $told, $now );

		return '' === $mail ? null : array(
			'post'   => $last,
			'posts'  => $posts,
			'mail'   => $mail,
			'closes' => $closes,
		);
	}

	/**
	 * Which email an application is due on a day, by the days of the site's calendar.
	 *
	 * @param WP_Post $post   The application.
	 * @param int     $closes When it closes.
	 * @param int     $told   When the person was last reminded, whatever the application and the selection; 0 for never.
	 * @param int     $now    A Unix time.
	 * @return string An email's id, or ''.
	 */
	private static function mail_due( WP_Post $post, int $closes, int $told, int $now ): string {
		$today  = WPCPM_Mentor_Application::site_day( $now );
		$end    = WPCPM_Mentor_Application::site_day( $closes );
		$second = $end - self::DAYS;
		$first  = WPCPM_Mentor_Application::site_day( (int) WPCPM_Mentor_Application::lapse_from( $post ) ) + self::DAYS;
		$sent   = self::sent_to( $post );

		if ( $today >= $end || isset( $sent[ self::MAIL_CLOSING ] ) || ( $told > 0 && $today - WPCPM_Mentor_Application::site_day( $told ) < self::DAYS ) ) {
			return '';
		}

		if ( $today >= $second ) {
			return self::MAIL_CLOSING;
		}

		return $today >= $first && $second - $today >= self::DAYS && ! isset( $sent[ self::MAIL_COURSE ] ) ? self::MAIL_COURSE : '';
	}

	/**
	 * Whether the daily check of these days found that the course does not show on the profile, which both emails say.
	 *
	 * @param WP_Post $post The application.
	 * @param int     $now  A Unix time.
	 * @return bool
	 */
	private static function course_is_missing( WP_Post $post, int $now ): bool {
		$check = WPCPM_Mentor_Application::last_check( $post );

		return isset( $check['state'], $check['at'] ) && 'not_completed' === $check['state'] && (int) $check['at'] >= $now - self::LOOK_HOLDS;
	}

	/**
	 * The emails an applicant got since their last selection, as the history has them.
	 *
	 * @param WP_Post $post The application.
	 * @return array<string, int> When each went, by the email's id.
	 */
	private static function sent_to( WP_Post $post ): array {
		$sent = array();

		foreach ( WPCPM_Mentor_Application::events( (int) $post->ID ) as $event ) {
			$mail = array_search( $event['event'], self::events(), true );

			if ( WPCPM_Mentor_Application::EVENT_SELECTED === $event['event'] ) {
				$sent = array();
			} elseif ( false !== $mail ) {
				$sent[ $mail ] = (int) $event['at'];
			}
		}

		return $sent;
	}

	/**
	 * When the last of the two emails went about an application, whatever the selection.
	 *
	 * @param WP_Post $post The application.
	 * @return int A Unix time, or 0.
	 */
	private static function last_email( WP_Post $post ): int {
		$last = 0;

		foreach ( self::events() as $event ) {
			$last = max( $last, (int) WPCPM_Mentor_Application::last_at( (int) $post->ID, $event ) );
		}

		return $last;
	}

	/**
	 * The row of the history each email leaves.
	 *
	 * @return array<string, string> The event, by the email's id.
	 */
	private static function events(): array {
		return array(
			self::MAIL_COURSE  => WPCPM_Mentor_Application::EVENT_REMINDED,
			self::MAIL_CLOSING => WPCPM_Mentor_Application::EVENT_REMINDED_CLOSING,
		);
	}

	/**
	 * Email one person under their application's lock, if what made them due still stands there. The row of the history is
	 * written first, so a request that dies never sends an email twice, and taken back when the email did not go.
	 *
	 * @param array{post: WP_Post, posts: WP_Post[], mail: string, closes: int} $row A row of `due()`.
	 * @param int                                                               $now A Unix time.
	 * @return bool Whether the email went.
	 */
	private static function send( array $row, int $now ): bool {
		$id    = (int) $row['post']->ID;
		$lock  = WPCPM_Mentor_Application::lock_name( $id );
		$token = WPCPM_Lock::take( $lock, WPCPM_Mentor_Application::LOCK_TTL );

		if ( '' === $token ) {
			return false;
		}

		$went = false;

		try {
			$still = self::still_due( $row['posts'], $now );

			if ( null === $still || $id !== (int) $still['post']->ID ) {
				return false;
			}

			$event = self::events()[ $still['mail'] ];

			WPCPM_Mentor_Application::add_event(
				$id,
				$event,
				0,
				sprintf(
					/* translators: %s: a day. */
					__( 'The email said that the application closes on %s.', 'wpcredits-program-manager' ),
					wp_date( 'Y-m-d', $still['closes'] )
				),
				$now,
				$still['closes']
			);

			try {
				$went = self::mail( $still );
			} finally {
				if ( ! $went ) {
					WPCPM_Mentor_Application::take_back_event( $id, $event, $now );
				}
			}
		} finally {
			WPCPM_Lock::release( $lock, $token );
		}

		return $went;
	}

	/**
	 * What one person is due as the database has their applications now.
	 *
	 * @param WP_Post[] $posts The applications that were selected when the run began.
	 * @param int       $now   A Unix time.
	 * @return array{post: WP_Post, posts: WP_Post[], mail: string, closes: int}|null
	 */
	private static function still_due( array $posts, int $now ): ?array {
		$selected = array();

		foreach ( $posts as $post ) {
			WPCPM_Mentor_Application::forget_cached( (int) $post->ID );

			if ( WPCPM_Mentor_Application::STATE_SELECTED === WPCPM_Mentor_Application::state_of( $post ) ) {
				$selected[] = $post;
			}
		}

		return array() === $selected ? null : self::due_of( $selected, $now );
	}

	/**
	 * Hand one email to the mail layer.
	 *
	 * @param array{post: WP_Post, posts: WP_Post[], mail: string, closes: int} $row A row of `due()`.
	 * @return bool
	 */
	private static function mail( array $row ): bool {
		$build = static function () use ( $row ) {
			$title = trim( (string) WPCPM_Settings::get_value( 'checker_course_title', '' ) );

			return WPCPM_Mail_Templates::mail(
				$row['mail'],
				array(
					'applicant_name'  => WPCPM_Mentor_Application::name_of( $row['post'] ),
					// A title an Administrator blanked is the default one, as in the selection's email.
					'course_name'     => '' !== $title ? $title : 'WordPress Credits Mentor\'s Course',
					'course_link'     => trim( (string) WPCPM_Settings::get_value( 'mentor_course_link', '' ) ),
					// Written here, where the mail layer has turned to the language of the email.
					'closes_on'       => WPCPM_Dates::day( $row['closes'] ),
					'program_contact' => WPCPM_Mail_Templates::program_contact(),
				),
				array( 'headers' => WPCPM_Mentor_Application_Form::reply_headers() )
			);
		};

		return (bool) WPCPM_Mail::send_to( (string) WPCPM_Mentor_Application::email_of( $row['post'] ), $row['mail'], $build );
	}

	/**
	 * Drop this request's copy of the settings, so the next read is the table's: a save of another request since the run
	 * began counts. The list loaded at the start is dropped whole and never written back (`WPCPM_People::on_site_fresh()`).
	 */
	private static function forget_settings(): void {
		wp_cache_delete( WPCPM_Settings::OPT_NAME, 'options' );

		$loaded = wp_cache_get( 'alloptions', 'options', true );

		if ( is_array( $loaded ) && array_key_exists( WPCPM_Settings::OPT_NAME, $loaded ) ) {
			wp_cache_delete( 'alloptions', 'options' );
		}
	}
}
