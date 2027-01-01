<?php
/**
 * Enrollment emails and the switch's stamps for emails sent before the move.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Sends each enrollment's welcome, leaving notice, certificate and registration notice under its person's lock. */
final class WPCPM_Enrollment_Emails {

	const WELCOME            = 'enrollment-welcome';
	const NOT_MOVING_FORWARD = 'enrollment-not-moving-forward';
	const DROPPED_OUT        = 'enrollment-dropped-out';
	const WITHDRAWN          = 'enrollment-withdrawn';
	const CERTIFICATE        = 'enrollment-certificate';
	const REGISTERED         = 'enrollment-registered';
	const WITHDRAWAL_REASON  = 'Withdrew';

	/** How long, in seconds, a leaving, certificate or registration notice holds the person's lock: a send can take a minute. */
	private const NOTICE_LOCK = 120;

	/** The three stamps a Reopen takes off: one for each leaving notice. */
	private const LEAVING = array(
		self::NOT_MOVING_FORWARD,
		self::DROPPED_OUT,
		self::WITHDRAWN,
	);

	/** The switch's six stamp keys, in the order returned to its caller. */
	private const STAMP_KEYS = array(
		self::WELCOME,
		self::NOT_MOVING_FORWARD,
		self::DROPPED_OUT,
		self::WITHDRAWN,
		self::CERTIFICATE,
		self::REGISTERED,
	);

	/**
	 * Listener calls refused by a held lock, retried once at shutdown.
	 *
	 * @var array<string,bool>
	 */
	private static $waiting = array();

	/**
	 * Whether the retry callback has been hooked in this request.
	 *
	 * @var bool
	 */
	private static $retry_hooked = false;

	/**
	 * Move operations and registration notices refused once, grouped by method and enrollment key.
	 *
	 * @var array<string,array<string,bool>>
	 */
	private static $move_waiting = array();

	/**
	 * Whether the move retry has been hooked in this request.
	 *
	 * @var bool
	 */
	private static $move_retry_hooked = false;

	/**
	 * Whether the welcome a move to Enrolled would send is held back while the caller finishes what it is making.
	 *
	 * @var bool
	 */
	private static $welcome_held = false;

	/**
	 * Hold back, or let go of, the welcome a move to Enrolled sends: the caller that holds it sends the welcome itself
	 * once it has written the rest, and always lets go.
	 *
	 * @param bool $held True to hold the welcome, false to let go.
	 * @return void
	 */
	public static function hold_welcome( bool $held ): void {
		self::$welcome_held = $held;
	}

	/**
	 * Listen after the views and the accounts have finished.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'wpcpm_enrollment_made', array( __CLASS__, 'on_made' ), 20, 4 );
		add_action( 'wpcpm_enrollment_moved', array( __CLASS__, 'on_moved' ), 20, 4 );
		add_action( 'wpcpm_enrollment_changed', array( __CLASS__, 'on_changed' ), 20, 3 );
	}

	/**
	 * An enrollment just made may owe its welcome or a registration notice to Administrators.
	 *
	 * @param string $key    Enrollment key.
	 * @param string $state  Initial state.
	 * @param int    $actor  Acting account.
	 * @param string $source Where the enrollment came from.
	 * @return void
	 */
	public static function on_made( $key, $state, $actor, $source ): void {
		if ( ! ( class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() ) ) {
			return;
		}

		unset( $actor );

		if ( WPCPM_Enrollment_States::REGISTERED === $state && 'registration' === $source ) {
			self::follow_move( 'registered', $key );
		}

		if ( 'switch' !== $source && WPCPM_Enrollment_States::ENROLLED === $state ) {
			self::follow_welcome( $key );
		}
	}

	/**
	 * Reopen clears leaving stamps; moves to leaving states, Graduated or Enrolled send their notice.
	 *
	 * @param string $key   Enrollment key.
	 * @param string $from  Previous state.
	 * @param string $to    New state.
	 * @param int    $actor Acting account.
	 * @return void
	 */
	public static function on_moved( $key, $from, $to, $actor ): void {
		if ( ! ( class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() ) ) {
			return;
		}

		unset( $actor );

		if ( in_array( $from, WPCPM_Enrollment_States::closed_states(), true ) && WPCPM_Enrollment_States::is_current( $to ) ) {
			self::follow_move( 'reopen', $key );
		}

		if ( in_array( $to, array( WPCPM_Enrollment_States::DROPPED_OUT, WPCPM_Enrollment_States::NOT_MOVING_FORWARD ), true ) ) {
			self::follow_move( 'leaving_moved', $key );
		} elseif ( WPCPM_Enrollment_States::GRADUATED === $to ) {
			self::follow_move( 'certificate', $key );
		}

		if ( WPCPM_Enrollment_States::ENROLLED === $to && ! self::$welcome_held ) {
			self::follow_welcome( $key );
		}
	}

	/**
	 * The first mentor may make an enrolled student's welcome due.
	 *
	 * @param string $key     Enrollment key.
	 * @param mixed  $changes Changed fields, each with from and to.
	 * @param int    $actor   Acting account.
	 * @return void
	 */
	public static function on_changed( $key, $changes, $actor ): void {
		if ( ! ( class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() ) ) {
			return;
		}

		unset( $actor );

		if ( is_array( $changes ) && isset( $changes['mentor'] ) && is_array( $changes['mentor'] ) && array_key_exists( 'from', $changes['mentor'] ) && array_key_exists( 'to', $changes['mentor'] ) ) {
			if ( '' === trim( (string) $changes['mentor']['from'] ) && WPCPM_People_Keys::is_mentor_key( trim( (string) $changes['mentor']['to'] ) ) ) {
				self::follow_welcome( $key );
			}
		}
	}

	/**
	 * Try a listener's welcome, keeping only a held-lock refusal for shutdown.
	 *
	 * @param string $key Enrollment key.
	 * @return void
	 */
	private static function follow_welcome( $key ): void {
		$key    = trim( (string) $key );
		$answer = self::welcome( $key );

		if ( is_wp_error( $answer ) && 'wpcpm_person_locked' === $answer->get_error_code() ) {
			self::$waiting[ $key ] = true;

			if ( ! self::$retry_hooked ) {
				self::$retry_hooked = true;
				add_action( 'shutdown', array( __CLASS__, 'retry' ) );
			}
		}
	}

	/**
	 * Ask once more; a second refusal is left for the card's button.
	 *
	 * @return void
	 */
	public static function retry(): void {
		$waiting       = self::$waiting;
		self::$waiting = array();

		foreach ( array_keys( $waiting ) as $key ) {
			self::welcome( $key );
		}
	}

	/**
	 * The welcome template of a track, or no template for an empty key.
	 *
	 * @param mixed $track_key Track key.
	 * @return string
	 */
	public static function welcome_id( $track_key ): string {
		$track_key = trim( (string) $track_key );

		return '' === $track_key ? '' : self::WELCOME . '-' . $track_key;
	}

	/**
	 * Send a welcome if owed, or explicitly requested for an allowed current state.
	 *
	 * The read, send and stamp hold the person's lock. Acceptance still answers true if the store refuses the
	 * later stamp: the mail log has the send, but a second asking may send again.
	 *
	 * @param string $key    Enrollment key.
	 * @param bool   $forced Whether Administrators explicitly asked to send the welcome.
	 * @return bool|WP_Error True when accepted, false when not owed, or a refusal.
	 */
	public static function welcome( $key, $forced = false ) {
		if ( class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds() ) {
			return new WP_Error( 'wpcpm_people_frozen', WPCPM_People_Freeze::card_line() );
		}

		if ( ! ( class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() ) ) {
			return false;
		}

		$post_id = WPCPM_Enrollments::find_by_key( trim( (string) $key ) );
		$record  = self::fresh( $post_id );

		if ( ! self::may_write_about( $record ) ) {
			return false;
		}

		$email  = is_string( $record['email'] ) ? $record['email'] : '';
		$lock   = WPCPM_Enrollments::lock_name( $record['user_id'], $email );
		$forced = (bool) $forced;

		return WPCPM_Enrollments::with_lock(
			$record['user_id'],
			$email,
			static function () use ( $post_id, $lock, $forced ) {
				$now = self::fresh( $post_id );

				if ( ! self::may_write_about( $now ) ) {
					return false;
				}

				$now_email = is_string( $now['email'] ) ? $now['email'] : '';

				if ( WPCPM_Enrollments::lock_name( $now['user_id'], $now_email ) !== $lock ) {
					return new WP_Error( 'wpcpm_person_locked', __( 'Somebody else is changing this student\'s record. Try again in a minute.', 'wpcredits-program-manager' ) );
				}

				$mentor  = trim( (string) $now['mentor'] );
				$allowed = array(
					WPCPM_Enrollment_States::ENROLLED,
					WPCPM_Enrollment_States::PAUSED,
					WPCPM_Enrollment_States::PENDING,
				);
				$owed    = ( WPCPM_Enrollment_States::ENROLLED === $now['state'] && WPCPM_People_Keys::is_mentor_key( $mentor ) ) || ( $forced && in_array( $now['state'], $allowed, true ) );
				$mailed  = is_array( $now['mailed'] ) ? $now['mailed'] : array();

				if ( ! $owed ) {
					return false;
				}

				if ( array_key_exists( self::WELCOME, $mailed ) ) {
					$held = is_array( $mailed[ self::WELCOME ] ) ? $mailed[ self::WELCOME ] : array();

					if ( ! ( $forced && 'before' === ( $held['by'] ?? '' ) && ! empty( $held['owed'] ) ) ) {
						return false;
					}
				}

				$id = self::welcome_id( $now['track'] );

				if ( null === WPCPM_Mail_Templates::get( $id ) ) {
					return new WP_Error( 'wpcpm_mail_track', __( 'This enrollment\'s track has no welcome email, so nothing was sent.', 'wpcredits-program-manager' ) );
				}

				$recipients = self::recipients( $id, $now );

				if ( array() === $recipients['to'] ) {
					return new WP_Error( 'wpcpm_mail_address', __( 'This student has no email address, so nothing was sent.', 'wpcredits-program-manager' ) );
				}

				$account = $now['user_id'] > 0 ? get_userdata( $now['user_id'] ) : false;
				$locale  = $account ? WPCPM_Mail::language_of( $account->ID ) : '';

				if ( ! self::send( $id, $recipients['to'], $recipients['cc'], self::welcome_values( $now ), $locale ) ) {
					return new WP_Error( 'wpcpm_mail_refused', __( 'The email could not be sent just now. Nothing was marked as sent.', 'wpcredits-program-manager' ) );
				}

				WPCPM_Enrollments::stamp_mailed(
					$post_id,
					self::WELCOME,
					array(
						'at'   => time(),
						'by'   => 'site',
						'id'   => $id,
						'owed' => false,
					),
					array( $lock )
				);

				return true;
			},
			120
		);
	}

	/**
	 * Tell Administrators once of a registration, including arrivals sent inside the switch's freeze.
	 *
	 * The read, send and stamp hold the person's lock. Acceptance still answers true if the store refuses the
	 * later stamp: the mail log has the send, but a second asking may send again.
	 *
	 * @param string $key Enrollment key.
	 * @return bool|WP_Error True when any copy was accepted, false when not owed, or a refusal.
	 */
	public static function registered( $key ) {
		if ( ! ( class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() ) ) {
			return false;
		}

		$post_id = WPCPM_Enrollments::find_by_key( trim( (string) $key ) );
		$record  = self::fresh( $post_id );

		if ( ! self::may_write_about( $record ) ) {
			return false;
		}

		$email = is_string( $record['email'] ) ? $record['email'] : '';
		$lock  = WPCPM_Enrollments::lock_name( $record['user_id'], $email );

		return WPCPM_Enrollments::with_lock(
			$record['user_id'],
			$email,
			static function () use ( $post_id, $lock ) {
				$current = self::fresh( $post_id );

				if ( ! self::may_write_about( $current ) ) {
					return false;
				}

				$current_email = is_string( $current['email'] ) ? $current['email'] : '';

				if ( WPCPM_Enrollments::lock_name( $current['user_id'], $current_email ) !== $lock ) {
					return new WP_Error( 'wpcpm_person_locked', __( 'Somebody else is changing this student\'s record. Try again in a minute.', 'wpcredits-program-manager' ) );
				}

				$mailed = is_array( $current['mailed'] ) ? $current['mailed'] : array();

				if ( WPCPM_Enrollment_States::REGISTERED !== $current['state'] || array_key_exists( self::REGISTERED, $mailed ) ) {
					return false;
				}

				$recipients = self::recipients( self::REGISTERED, $current );

				if ( array() === $recipients['to'] ) {
					return new WP_Error( 'wpcpm_mail_address', __( 'No Administrators have an email address, so nothing was sent.', 'wpcredits-program-manager' ) );
				}

				$institution = trim( (string) $current['institution'] );
				$school      = '' !== $institution && class_exists( 'WPCPM_Institutions_Index' ) ? WPCPM_Institutions_Index::row( $institution ) : null;
				$asked       = WPCPM_Institution_Student_Track::wish( $current );
				$values      = array(
					'student_name'     => $current['name'],
					'institution_name' => is_array( $school ) ? trim( (string) ( $school['name'] ?? '' ) ) : '',
					'track_name'       => '' !== $asked ? $asked : __( 'Not recorded', 'wpcredits-program-manager' ),
					'queue_link'       => add_query_arg( 'wpcpm_enrollment', $current['key'], WPCPM_Administrators_Dashboard::view_url( 'students' ) ),
				);

				if ( ! self::send( self::REGISTERED, $recipients['to'], array(), $values, '' ) ) {
					return new WP_Error( 'wpcpm_mail_refused', __( 'The email could not be sent just now. Nothing was marked as sent.', 'wpcredits-program-manager' ) );
				}

				WPCPM_Enrollments::stamp_mailed(
					$post_id,
					self::REGISTERED,
					array(
						'at'   => time(),
						'by'   => 'site',
						'id'   => self::REGISTERED,
						'owed' => false,
					),
					array( $lock )
				);

				return true;
			},
			self::NOTICE_LOCK
		);
	}

	/**
	 * Refuse while frozen, then require site mode.
	 *
	 * @return bool|WP_Error True in site mode when not frozen, false when off, or the freeze refusal.
	 */
	private static function gate() {
		$frozen = class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds();

		if ( $frozen ) {
			return new WP_Error( 'wpcpm_people_frozen', WPCPM_People_Freeze::card_line() );
		}

		return class_exists( 'WPCPM_People' ) && WPCPM_People::on_site();
	}

	/**
	 * Follow a move or a registration notice, with one shutdown retry for a held lock or refused mail.
	 *
	 * @param string $method The method to call: a move operation, or `registered`.
	 * @param string $key    Enrollment key.
	 * @return void
	 */
	private static function follow_move( $method, $key ): void {
		$key    = trim( (string) $key );
		$answer = self::$method( $key );

		if ( is_wp_error( $answer ) && in_array( $answer->get_error_code(), array( 'wpcpm_person_locked', 'wpcpm_mail_refused' ), true ) ) {
			self::$move_waiting[ $method ][ $key ] = true;

			if ( ! self::$move_retry_hooked ) {
				self::$move_retry_hooked = true;
				add_action( 'shutdown', array( __CLASS__, 'retry_moves' ) );
			}
		}
	}

	/**
	 * Drain the retries of moves and registration notices before asking, so another shutdown cannot try a refusal again.
	 *
	 * @return void
	 */
	public static function retry_moves(): void {
		$waiting            = self::$move_waiting;
		self::$move_waiting = array();

		foreach ( $waiting as $method => $keys ) {
			foreach ( array_keys( $keys ) as $key ) {
				self::$method( $key );
			}
		}
	}

	/**
	 * Remove only leaving stamps on Reopen, keeping the welcome and certificate.
	 *
	 * @param string $key Enrollment key.
	 * @return int|false|WP_Error Number removed, nothing to do, or a refusal.
	 */
	private static function reopen( $key ) {
		$ready = self::gate();

		if ( true !== $ready ) {
			return $ready;
		}

		$post_id = WPCPM_Enrollments::find_by_key( trim( (string) $key ) );
		$record  = self::fresh( $post_id );

		if ( null === $record || $record['removed'] ) {
			return false;
		}

		$email = is_string( $record['email'] ) ? $record['email'] : '';
		$lock  = WPCPM_Enrollments::lock_name( $record['user_id'], $email );

		return WPCPM_Enrollments::with_lock(
			$record['user_id'],
			$email,
			static function () use ( $post_id, $lock ) {
				$current = self::fresh( $post_id );

				if ( null === $current || $current['removed'] || ! WPCPM_Enrollment_States::is_current( trim( (string) $current['state'] ) ) ) {
					return false;
				}

				$current_email = is_string( $current['email'] ) ? $current['email'] : '';

				if ( WPCPM_Enrollments::lock_name( $current['user_id'], $current_email ) !== $lock ) {
					return new WP_Error( 'wpcpm_person_locked', __( 'Somebody else is changing this student\'s record. Try again in a minute.', 'wpcredits-program-manager' ) );
				}

				return self::spend_leaving( $post_id, $lock );
			}
		);
	}

	/**
	 * Take the three leaving stamps off an enrollment, under the lock the caller holds.
	 *
	 * @param int    $post_id Enrollment post ID.
	 * @param string $lock    Name of the person's lock the caller holds.
	 * @return int|WP_Error Number removed, or a refusal.
	 */
	private static function spend_leaving( $post_id, $lock ) {
		return WPCPM_Enrollments::unstamp_mailed( $post_id, self::LEAVING, array( $lock ) );
	}

	/**
	 * When the enrollment was last reopened, as its moves say.
	 *
	 * The newest move out of a closed state into a current one, from the history's moves.
	 *
	 * @param array $enrollment Enrollment record.
	 * @return int The move's time, or 0 when there is none or the history cannot be read.
	 */
	private static function reopened_at( array $enrollment ): int {
		if ( ! class_exists( 'WPCPM_Institution_Audit' ) ) {
			return 0;
		}

		foreach ( WPCPM_Institution_Audit::entries_for_enrollment( (string) $enrollment['key'], 0 ) as $row ) {
			if ( ! is_array( $row ) || WPCPM_Institution_Audit::KIND_ENROLLMENT_MOVED !== ( $row['kind'] ?? '' ) || ! is_array( $row['data'] ?? null ) ) {
				continue;
			}

			if ( in_array( trim( (string) ( $row['data']['from'] ?? '' ) ), WPCPM_Enrollment_States::closed_states(), true ) && WPCPM_Enrollment_States::is_current( trim( (string) ( $row['data']['to'] ?? '' ) ) ) ) {
				return (int) ( $row['time'] ?? 0 );
			}
		}

		return 0;
	}

	/**
	 * The leaving stamps held that were written strictly before the enrollment's last Reopen.
	 *
	 * A stamp written at or after the Reopen belongs to the close now, and is never spent: a student is never told twice.
	 * A stamp without a positive whole number time is kept because its age cannot be trusted.
	 *
	 * @param array $enrollment Enrollment record.
	 * @param array $stamps     The stamps held.
	 * @return string[] Stamp keys.
	 */
	private static function stale_leaving( array $enrollment, array $stamps ): array {
		$held = array_intersect_key( $stamps, array_flip( self::LEAVING ) );

		if ( array() === $held ) {
			return array();
		}

		$reopened = self::reopened_at( $enrollment );
		$stale    = array();

		foreach ( $held as $key => $stamp ) {
			$at = is_array( $stamp ) ? ( $stamp['at'] ?? null ) : null;

			if ( ! ( is_int( $at ) || ( is_string( $at ) && ctype_digit( $at ) ) ) || (int) $at <= 0 ) {
				continue;
			}

			if ( $reopened > 0 && (int) ( $stamp['at'] ?? 0 ) < $reopened ) {
				$stale[] = $key;
			}
		}

		return $stale;
	}

	/**
	 * Send the leaving notice owed by the state and exact withdrawal reason.
	 *
	 * @param string $key Enrollment key.
	 * @return bool|WP_Error Whether sent, or a refusal.
	 */
	public static function leaving( $key ) {
		return self::notice( $key, false, self::NOTICE_LOCK );
	}

	/**
	 * The leaving notice of a move just made: as `leaving()`, and a leaving stamp that a refused Reopen left is spent first.
	 *
	 * @param string $key Enrollment key.
	 * @return bool|WP_Error Whether sent, or a refusal.
	 */
	private static function leaving_moved( $key ) {
		return self::notice( $key, false, self::NOTICE_LOCK, true );
	}

	/**
	 * Send a certificate notice only for a graduate, never for a scheduled day.
	 *
	 * @param string $key Enrollment key.
	 * @return bool|WP_Error Whether sent, or a refusal.
	 */
	public static function certificate( $key ) {
		return self::notice( $key, true, self::NOTICE_LOCK );
	}

	/**
	 * Read, send and stamp a move notice under the person's lock.
	 *
	 * As with the welcome, acceptance answers true even if the later stamp is refused; the mail log holds the send.
	 *
	 * @param string $key         Enrollment key.
	 * @param bool   $certificate Whether this is the certificate branch.
	 * @param int    $ttl         Lock lifetime in seconds.
	 * @param bool   $moved       Whether the move that closed the enrollment has just been made, so a leaving stamp held
	 *                            from before a Reopen can be told from this close's own.
	 * @return bool|WP_Error Whether sent, or a refusal.
	 */
	private static function notice( $key, $certificate, $ttl, $moved = false ) {
		$ready = self::gate();

		if ( true !== $ready ) {
			return $ready;
		}

		$post_id = WPCPM_Enrollments::find_by_key( trim( (string) $key ) );
		$record  = self::fresh( $post_id );

		if ( ! self::may_write_about( $record ) ) {
			return false;
		}

		$email = is_string( $record['email'] ) ? $record['email'] : '';
		$lock  = WPCPM_Enrollments::lock_name( $record['user_id'], $email );

		return WPCPM_Enrollments::with_lock(
			$record['user_id'],
			$email,
			static function () use ( $post_id, $lock, $certificate, $moved ) {
				$current = self::fresh( $post_id );

				if ( ! self::may_write_about( $current ) ) {
					return false;
				}

				$current_email = is_string( $current['email'] ) ? $current['email'] : '';

				if ( WPCPM_Enrollments::lock_name( $current['user_id'], $current_email ) !== $lock ) {
					return new WP_Error( 'wpcpm_person_locked', __( 'Somebody else is changing this student\'s record. Try again in a minute.', 'wpcredits-program-manager' ) );
				}

				$state  = trim( (string) $current['state'] );
				$id     = $certificate ? ( WPCPM_Enrollment_States::GRADUATED === $state ? self::CERTIFICATE : '' ) : self::leaving_id( $current );
				$stamps = is_array( $current['mailed'] ) ? $current['mailed'] : array();

				// A Reopen that was refused left the stamps of the close before; the move just made is a new close.
				$stale = $moved && '' !== $id ? self::stale_leaving( $current, $stamps ) : array();

				if ( array() !== $stale ) {
					$spent = WPCPM_Enrollments::unstamp_mailed( $post_id, $stale, array( $lock ) );

					if ( is_wp_error( $spent ) ) {
						return $spent;
					}

					$stamps = array_diff_key( $stamps, array_flip( $stale ) );
				}

				if ( '' === $id || array_key_exists( $id, $stamps ) ) {
					return false;
				}

				$recipients = self::recipients( $id, $current );

				if ( array() === $recipients['to'] ) {
					return new WP_Error( 'wpcpm_mail_address', __( 'This student has no email address, so nothing was sent.', 'wpcredits-program-manager' ) );
				}

				// Made as the email is written, in its reader's language: "the program" and a month are words too.
				$values = static function () use ( $certificate, $current, $recipients ) {
					return $certificate ? self::certificate_values( $current, $recipients ) : self::leaving_values( $current, $recipients );
				};
				$user   = $current['user_id'] > 0 ? get_userdata( $current['user_id'] ) : false;
				$locale = $user ? WPCPM_Mail::language_of( $user->ID ) : '';

				if ( ! self::send( $id, $recipients['to'], $recipients['cc'], $values, $locale ) ) {
					return new WP_Error( 'wpcpm_mail_refused', __( 'The email could not be sent just now. Nothing was marked as sent.', 'wpcredits-program-manager' ) );
				}

				WPCPM_Enrollments::stamp_mailed(
					$post_id,
					$id,
					array(
						'at'   => time(),
						'by'   => 'site',
						'id'   => $id,
						'owed' => false,
					),
					array( $lock )
				);

				return true;
			},
			$ttl
		);
	}

	/**
	 * The leaving notice selected by the stored state and reason, or none.
	 *
	 * @param array $enrollment Enrollment record.
	 * @return string
	 */
	private static function leaving_id( array $enrollment ): string {
		$state = trim( (string) $enrollment['state'] );

		if ( WPCPM_Enrollment_States::NOT_MOVING_FORWARD === $state ) {
			return self::NOT_MOVING_FORWARD;
		}

		if ( WPCPM_Enrollment_States::DROPPED_OUT === $state ) {
			return self::WITHDRAWAL_REASON === trim( (string) $enrollment['reason'] ) ? self::WITHDRAWN : self::DROPPED_OUT;
		}

		return '';
	}

	/**
	 * The student's first name as the enrollment holds it.
	 *
	 * @param array $enrollment Enrollment record.
	 * @return string
	 */
	private static function first_name( array $enrollment ): string {
		$names = preg_split( '/\s+/u', trim( (string) $enrollment['name'] ) );

		return is_array( $names ) && isset( $names[0] ) ? $names[0] : '';
	}

	/**
	 * The live track's name, matching the welcome's lookup.
	 *
	 * @param array $enrollment Enrollment record.
	 * @return string
	 */
	private static function track_name( array $enrollment ): string {
		$track  = trim( (string) $enrollment['track'] );
		$labels = WPCPM_Program::labels();

		foreach ( WPCPM_Tracks::live() as $track_status => $row ) {
			if ( is_array( $row ) && isset( $row['key'] ) && trim( (string) $row['key'] ) === $track ) {
				if ( isset( $labels[ $track_status ] ) && '' !== (string) $labels[ $track_status ] ) {
					return (string) $labels[ $track_status ];
				}

				if ( isset( $row['label'] ) && '' !== (string) $row['label'] ) {
					return (string) $row['label'];
				}

				break;
			}
		}

		return '';
	}

	/**
	 * The live track's name, or "the program" for an enrollment that names none, and for one that was closed straight from
	 * the registration: nobody enrolled that student, so the track on the record is only what they asked for, or what
	 * their school chose and they may never have heard of.
	 *
	 * @param array $enrollment Enrollment record.
	 * @return string
	 */
	private static function track_or_program( array $enrollment ): string {
		$track = WPCPM_Enrollment_States::REGISTERED === trim( (string) $enrollment['closed_from'] ) ? '' : self::track_name( $enrollment );

		/* translators: stands in an email where a track's name would, as in "You are not continuing in the program this time." */
		return '' !== $track ? $track : __( 'the program', 'wpcredits-program-manager' );
	}

	/**
	 * Fill a leaving notice's values without reading mentor or dashboard data.
	 *
	 * The school is named only when a school contact is among the copies the email goes out with.
	 *
	 * @param array $enrollment Enrollment record.
	 * @param array $recipients The recipients the email is sent to, as `recipients()` gives them.
	 * @return array<string,string>
	 */
	private static function leaving_values( array $enrollment, array $recipients ): array {
		$institution = trim( (string) $enrollment['institution'] );
		$named       = array() !== $recipients['school'] && '' !== $institution && class_exists( 'WPCPM_Institutions_Index' );
		$school      = $named ? WPCPM_Institutions_Index::row( $institution ) : null;

		return array(
			'first_name'       => self::first_name( $enrollment ),
			'track_name'       => self::track_or_program( $enrollment ),
			'institution_name' => is_array( $school ) && isset( $school['name'] ) ? trim( (string) $school['name'] ) : '',
		);
	}

	/**
	 * Fill a certificate notice's values.
	 *
	 * The mentor is named only when the mentor is among the copies, and the Student Report Card only when it shows a
	 * certificate code.
	 *
	 * @param array $enrollment Enrollment record.
	 * @param array $recipients The recipients the email is sent to, as `recipients()` gives them.
	 * @return array<string,string>
	 */
	private static function certificate_values( array $enrollment, array $recipients ): array {
		$day = is_array( $enrollment['graduation'] ) && isset( $enrollment['graduation']['date'] ) ? trim( (string) $enrollment['graduation']['date'] ) : '';

		if ( 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}\z/', $day ) ) {
			$day = gmdate( 'Y-m-d' );
		}

		$stamp = strtotime( $day . ' 12:00:00 UTC' );

		if ( false === $stamp ) {
			$stamp = strtotime( gmdate( 'Y-m-d' ) . ' 12:00:00 UTC' );
		}

		$mentor_key = trim( (string) $enrollment['mentor'] );
		$mentor     = '' !== $recipients['mentor'] ? self::mentor_of( $mentor_key ) : null;

		return array(
			'first_name'       => self::first_name( $enrollment ),
			'track_name'       => self::track_or_program( $enrollment ),
			'graduation_date'  => wp_date( (string) get_option( 'date_format' ), $stamp, new DateTimeZone( 'UTC' ) ),
			'report_card_link' => self::shows_code( $enrollment ) ? WPCPM_Mail_Templates::page_of_type( WPCPM_Mail_Catalog::TYPE_STUDENT ) : '',
			'mentor_name'      => null === $mentor ? '' : $mentor['name'],
		);
	}

	/**
	 * Whether the enrollment's Student Report Card shows a certificate code to the student: the check the card makes
	 * before it draws the code, for the enrollment's own account.
	 *
	 * @param array $enrollment Enrollment record.
	 * @return bool
	 */
	private static function shows_code( array $enrollment ): bool {
		if ( ! class_exists( 'WPCPM_Certificate_Codes' ) ) {
			return false;
		}

		return '' !== WPCPM_Certificate_Codes::for_enrollment( $enrollment, (int) $enrollment['user_id'] );
	}

	/**
	 * Live enrollments in the requested states, in post order: their IDs alone, with no post or meta loaded.
	 *
	 * @param string[] $states Enrollment states.
	 * @return int[] Post IDs.
	 */
	private static function list_ids( array $states ): array {
		$ids = get_posts(
			array(
				'post_type'              => WPCPM_Enrollments::POST_TYPE,
				'post_status'            => WPCPM_Enrollments::READ_STATUSES,
				'fields'                 => 'ids',
				'numberposts'            => -1,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'suppress_filters'       => true,
				'cache_results'          => false,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- The states are the one way to the enrollments a list may name.
					array(
						'key'     => WPCPM_Enrollments::META_STATE,
						'value'   => $states,
						'compare' => 'IN',
					),
				),
			)
		);

		return array_map( 'intval', $ids );
	}

	/**
	 * The first value of each named meta key of each post, read in one statement, never the post's other meta.
	 *
	 * @param int[]    $ids  Post IDs.
	 * @param string[] $keys Meta keys.
	 * @return array<int,array<string,mixed>> Post ID => meta key => value, as `get_post_meta()` reads it with `$single`.
	 */
	private static function meta_of( array $ids, array $keys ): array {
		global $wpdb;

		if ( array() === $ids ) {
			return array();
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- One read of the rows a list needs, for an Administrator's view; nothing to cache across requests.
		$rows = $wpdb->get_results(
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- One placeholder for each meta key and each post ID, filled from one array.
				"SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_key IN (" . implode( ', ', array_fill( 0, count( $keys ), '%s' ) ) . ') AND post_id IN (' . implode( ', ', array_fill( 0, count( $ids ), '%d' ) ) . ') ORDER BY meta_id',
				array_merge( $keys, $ids )
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery

		$out = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$post_id  = (int) $row['post_id'];
			$meta_key = (string) $row['meta_key'];

			if ( ! isset( $out[ $post_id ] ) || ! array_key_exists( $meta_key, $out[ $post_id ] ) ) {
				$out[ $post_id ][ $meta_key ] = maybe_unserialize( $row['meta_value'] );
			}
		}

		return $out;
	}

	/**
	 * The enrollments in the requested states, in post order, each with the four values the lists decide from.
	 *
	 * @param string[] $states Enrollment states.
	 * @return array[] Each `post_id`, `key`, `state`, `reason` and `mailed` (an array).
	 */
	private static function candidates( array $states ): array {
		$ids  = self::list_ids( $states );
		$meta = self::meta_of( $ids, array( WPCPM_Enrollments::META_KEY, WPCPM_Enrollments::META_STATE, WPCPM_Enrollments::META_REASON, WPCPM_Enrollments::META_MAILED ) );
		$out  = array();

		foreach ( $ids as $post_id ) {
			$have = isset( $meta[ $post_id ] ) ? $meta[ $post_id ] : array();

			if ( ! WPCPM_People_Keys::is_enrollment_key( $have[ WPCPM_Enrollments::META_KEY ] ?? '' ) ) {
				continue;
			}

			$mailed = $have[ WPCPM_Enrollments::META_MAILED ] ?? array();
			$out[]  = array(
				'post_id' => $post_id,
				'key'     => trim( (string) $have[ WPCPM_Enrollments::META_KEY ] ),
				'state'   => trim( (string) ( $have[ WPCPM_Enrollments::META_STATE ] ?? '' ) ),
				'reason'  => trim( (string) ( $have[ WPCPM_Enrollments::META_REASON ] ?? '' ) ),
				'mailed'  => is_array( $mailed ) ? $mailed : array(),
			);
		}

		return $out;
	}

	/**
	 * The names of the enrollments a list holds, read together and only for them. An erased enrollment has none here:
	 * no email is owed to its student, so no list asks an Administrator to send one.
	 *
	 * @param int[] $ids Post IDs.
	 * @return array<int,string> Post ID => the student's name as the enrollment holds it, in the order given.
	 */
	private static function names_of( array $ids ): array {
		$meta = self::meta_of( $ids, array( WPCPM_Enrollments::META_NAME, WPCPM_Enrollments::META_EMAIL, WPCPM_Enrollments::META_USERNAME ) );
		$out  = array();

		foreach ( $ids as $post_id ) {
			$have = array(
				'name'     => (string) ( $meta[ $post_id ][ WPCPM_Enrollments::META_NAME ] ?? '' ),
				'email'    => (string) ( $meta[ $post_id ][ WPCPM_Enrollments::META_EMAIL ] ?? '' ),
				'username' => (string) ( $meta[ $post_id ][ WPCPM_Enrollments::META_USERNAME ] ?? '' ),
			);

			if ( ! WPCPM_Enrollments::is_erased( $have ) ) {
				$out[ $post_id ] = $have['name'];
			}
		}

		return $out;
	}

	/**
	 * Welcomes from before the move whose owed stamp is still held, for the students the card can send one to: the
	 * Enrolled. A paused student, or one pending graduation, is listed again if they come back to Enrolled.
	 *
	 * @return array<string,array<string,string>> Enrollment key => `name`, in post order.
	 */
	public static function doubtful(): array {
		if ( ! ( class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() ) ) {
			return array();
		}

		$states = array( WPCPM_Enrollment_States::ENROLLED );
		$found  = array();

		foreach ( self::candidates( $states ) as $record ) {
			$stamp = isset( $record['mailed'][ self::WELCOME ] ) && is_array( $record['mailed'][ self::WELCOME ] ) ? $record['mailed'][ self::WELCOME ] : array();

			if ( in_array( $record['state'], $states, true ) && 'before' === trim( (string) ( $stamp['by'] ?? '' ) ) && ! empty( $stamp['owed'] ) ) {
				$found[ $record['post_id'] ] = $record['key'];
			}
		}

		$names = self::names_of( array_keys( $found ) );
		$out   = array();

		foreach ( $names as $post_id => $name ) {
			$out[ $found[ $post_id ] ] = array( 'name' => $name );
		}

		return $out;
	}

	/**
	 * Leaving and certificate notices with no accepted stamp, for manual follow-up.
	 *
	 * @return array<string,array<string,string>> Enrollment key => `name` and `email` (the notice's ID), in post order.
	 */
	public static function unsent(): array {
		if ( ! ( class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() ) ) {
			return array();
		}

		$states = array(
			WPCPM_Enrollment_States::NOT_MOVING_FORWARD,
			WPCPM_Enrollment_States::DROPPED_OUT,
			WPCPM_Enrollment_States::GRADUATED,
		);
		$found  = array();

		foreach ( self::candidates( $states ) as $record ) {
			$id     = WPCPM_Enrollment_States::GRADUATED === $record['state'] ? self::CERTIFICATE : self::leaving_id( $record );
			$mailed = $record['mailed'];

			if ( WPCPM_Enrollment_States::DROPPED_OUT === $record['state'] && ( array_key_exists( self::DROPPED_OUT, $mailed ) || array_key_exists( self::WITHDRAWN, $mailed ) ) ) {
				continue;
			}

			if ( '' !== $id && ! array_key_exists( $id, $mailed ) ) {
				$found[ $record['post_id'] ] = array( $record['key'], $id );
			}
		}

		$names = self::names_of( array_keys( $found ) );
		$out   = array();

		foreach ( $names as $post_id => $name ) {
			$out[ $found[ $post_id ][0] ] = array(
				'name'  => $name,
				'email' => $found[ $post_id ][1],
			);
		}

		return $out;
	}

	/**
	 * Read a post and its meta past this request's copies before deciding under a lock.
	 *
	 * @param int $post_id Enrollment post ID.
	 * @return array|null
	 */
	private static function fresh( $post_id ): ?array {
		if ( $post_id > 0 && function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( $post_id, 'posts' );
			wp_cache_delete( $post_id, 'post_meta' );
		}

		return $post_id > 0 ? WPCPM_Enrollments::get( $post_id ) : null;
	}

	/**
	 * Whether an enrollment may be written about: one that is there, and whose student was not erased. An erased
	 * student's account may still hold the address, so a missing address on the enrollment alone does not stop an
	 * email.
	 *
	 * @param array|null $enrollment Enrollment record.
	 * @return bool
	 */
	private static function may_write_about( ?array $enrollment ): bool {
		return null !== $enrollment && ! $enrollment['removed'] && ! WPCPM_Enrollments::is_erased( $enrollment );
	}

	/**
	 * Fill the welcome's values from the enrollment, its live track and its mentor record.
	 *
	 * @param array $enrollment Enrollment record.
	 * @return array<string,string>
	 */
	private static function welcome_values( array $enrollment ): array {
		$names  = preg_split( '/\s+/u', trim( (string) $enrollment['name'] ) );
		$track  = trim( (string) $enrollment['track'] );
		$status = '';
		$label  = '';
		$labels = WPCPM_Program::labels();

		foreach ( WPCPM_Tracks::live() as $track_status => $row ) {
			if ( is_array( $row ) && isset( $row['key'] ) && trim( (string) $row['key'] ) === $track ) {
				$status = $track_status;

				if ( isset( $labels[ $status ] ) && '' !== (string) $labels[ $status ] ) {
					$label = (string) $labels[ $status ];
				} elseif ( isset( $row['label'] ) && '' !== (string) $row['label'] ) {
					$label = (string) $row['label'];
				}

				break;
			}
		}

		$mentor = self::mentor_of( trim( (string) $enrollment['mentor'] ) );

		return array(
			'first_name'         => is_array( $names ) && isset( $names[0] ) ? $names[0] : '',
			'track_name'         => $label,
			'course_link'        => WPCPM_Program::course_url( $status ),
			// The private join link of this enrollment's own track (#298); '' leaves its lines out.
			'course_invite_link' => '' !== $status && class_exists( 'WPCPM_Track_Invites' ) ? WPCPM_Track_Invites::for_status( $status ) : '',
			'report_card_link'   => WPCPM_Mail_Templates::page_of_type( WPCPM_Mail_Catalog::TYPE_STUDENT ),
			'mentor_name'        => null === $mentor ? '' : $mentor['name'],
			'mentor_email'       => null === $mentor ? '' : $mentor['email'],
			'private_links'      => '',
		);
	}

	/**
	 * Hand one rendered email to each recipient, with copies and the program's reply address.
	 *
	 * @param string        $id     Template ID and mail context.
	 * @param array         $to     Recipient addresses.
	 * @param array         $cc     Copy addresses.
	 * @param array|Closure $values Template values, or what answers them once the email's language is on.
	 * @param string        $locale Account locale, or '' for the site's.
	 * @return bool Whether any send was accepted.
	 */
	private static function send( $id, array $to, array $cc, $values, $locale ): bool {
		$headers = array();

		if ( array() !== $cc ) {
			$headers[] = 'Cc: ' . implode( ', ', $cc );
		}

		$contact = WPCPM_Mail_Templates::program_contact();

		if ( '' !== $contact ) {
			$headers[] = 'Reply-To: ' . $contact;
		}

		$build = static function () use ( $id, $values, $headers ) {
			return WPCPM_Mail_Templates::mail( $id, $values instanceof Closure ? $values() : $values, array( 'headers' => $headers ) );
		};
		$sent  = false;

		foreach ( $to as $to_address ) {
			if ( WPCPM_Mail::send_to( $to_address, $id, $build, $locale ) ) {
				$sent = true;
			}
		}

		return $sent;
	}

	/**
	 * The student receives welcomes, leaving notices and certificates; Administrators receive registrations: the
	 * school's own, else the one of its area, else all of them (`administrator_of()`).
	 *
	 * Leaving notices copy the school's contact address and tutor; certificates copy the mentor. The school and
	 * mentor are listed apart so an email names only those it copies. Nobody is written to about an erased student, and
	 * an erased mentor is not copied.
	 *
	 * @param string $id         Template ID.
	 * @param array  $enrollment Enrollment record.
	 * @return array<string,mixed> `to` and `cc` addresses, the `school` contacts in `cc`, and the `mentor`'s address in
	 *                             `cc` or ''.
	 */
	public static function recipients( $id, array $enrollment ): array {
		$out   = array(
			'to'     => array(),
			'cc'     => array(),
			'school' => array(),
			'mentor' => '',
		);
		$id    = (string) $id;
		$known = array(
			self::NOT_MOVING_FORWARD,
			self::DROPPED_OUT,
			self::WITHDRAWN,
			self::CERTIFICATE,
		);

		$is_track_welcome = 0 === strpos( $id, self::WELCOME . '-' ) && strlen( $id ) > strlen( self::WELCOME . '-' );

		// Nobody is written to about an erased student, Administrators included.
		if ( WPCPM_Enrollments::is_erased( $enrollment ) ) {
			return $out;
		}

		if ( self::REGISTERED === $id ) {
			$account  = self::administrator_of( trim( (string) ( $enrollment['institution'] ?? '' ) ) );
			$accounts = null !== $account ? array( $account ) : ( class_exists( 'WPCPM_Institutions' ) ? WPCPM_Institutions::managers() : array() );

			foreach ( $accounts as $account ) {
				$address = $account ? self::address( $account->user_email ) : '';

				if ( '' !== $address && ! in_array( $address, $out['to'], true ) ) {
					$out['to'][] = $address;
				}
			}

			return $out;
		}

		if ( ! $is_track_welcome && ! in_array( $id, $known, true ) ) {
			return $out;
		}

		$user_id = isset( $enrollment['user_id'] ) && is_numeric( $enrollment['user_id'] ) ? (int) $enrollment['user_id'] : 0;
		$account = $user_id > 0 ? get_userdata( $user_id ) : false;
		$address = $account ? self::address( $account->user_email ) : '';

		if ( ! is_email( $address ) ) {
			$address = self::address( $enrollment['email'] ?? '' );
		}

		if ( is_email( $address ) ) {
			$out['to'][] = $address;
		}

		if ( in_array( $id, self::LEAVING, true ) ) {
			$out['school'] = array_values( array_diff( self::school_contacts( $enrollment['institution'] ?? '' ), $out['to'] ) );
			$out['cc']     = $out['school'];
			$tutor         = self::address( $enrollment['tutor']['email'] ?? '' );

			if ( '' !== $tutor && ! in_array( $tutor, array_merge( $out['to'], $out['cc'] ), true ) ) {
				$out['cc'][] = $tutor;
			}
		} elseif ( self::CERTIFICATE === $id ) {
			$mentor  = self::mentor_of( trim( (string) ( $enrollment['mentor'] ?? '' ) ) );
			$address = is_array( $mentor ) ? self::address( $mentor['email'] ?? '' ) : '';

			if ( '' === $address && is_array( $mentor ) ) {
				$account = ! empty( $mentor['user_id'] ) ? get_userdata( (int) $mentor['user_id'] ) : false;
				$address = $account ? self::address( $account->user_email ) : '';
			}

			if ( '' !== $address && ! in_array( $address, $out['to'], true ) ) {
				$out['mentor'] = $address;
				$out['cc'][]   = $address;
			}
		}

		return $out;
	}

	/**
	 * The mentor an email may name and write to: none for a mentor erased at their own request, whose account may
	 * still hold the address their record no longer does.
	 *
	 * @param string $mentor_key A mentor key.
	 * @return array|null The mentor's row.
	 */
	private static function mentor_of( string $mentor_key ): ?array {
		$mentor = WPCPM_People_Keys::is_mentor_key( $mentor_key ) ? WPCPM_People::mentor( $mentor_key, WPCPM_People::SOURCE_RECORD ) : null;

		return null === $mentor || WPCPM_Mentor_Records::is_erased( $mentor ) ? null : $mentor;
	}

	/**
	 * The one contact address supplied by the institution's record.
	 *
	 * @param string $institution Institution record ID.
	 * @return string[] Valid, normalized school contact addresses.
	 */
	private static function school_contacts( $institution ): array {
		$institution = trim( (string) $institution );
		$school      = '' !== $institution && class_exists( 'WPCPM_Institutions_Index' ) ? WPCPM_Institutions_Index::row( $institution ) : null;
		$address     = is_array( $school ) ? self::address( $school['contact_email'] ?? '' ) : '';

		return '' === $address ? array() : array( $address );
	}

	/**
	 * The Administrator who hears about a school's new registrations: the school's own, while that account is an
	 * Administrator, else the one **Areas** names for its country. An account with no address to write to is passed over.
	 *
	 * @param string $institution The school's record ID, '' for none.
	 * @return WP_User|null Null when neither is there, and then every Administrator is told.
	 */
	private static function administrator_of( string $institution ): ?WP_User {
		$own     = '' !== $institution && class_exists( 'WPCPM_Institution_Assignment' ) ? WPCPM_Institution_Assignment::assignee_of( $institution ) : 0;
		$account = $own > 0 ? get_userdata( $own ) : false;

		if ( $account && '' !== self::address( $account->user_email ) ) {
			return $account;
		}

		$school  = '' !== $institution && class_exists( 'WPCPM_Institutions_Index' ) ? WPCPM_Institutions_Index::row( $institution ) : null;
		$country = is_array( $school ) ? trim( (string) ( $school['country'] ?? '' ) ) : '';
		$holder  = class_exists( 'WPCPM_Institution_Areas' ) ? (int) WPCPM_Institution_Areas::administrator_for( $country ) : 0;
		$account = $holder > 0 ? get_userdata( $holder ) : false;

		return $account && '' !== self::address( $account->user_email ) ? $account : null;
	}

	/**
	 * Normalize an address and keep it only when WordPress accepts it.
	 *
	 * @param mixed $value Address supplied by a record or account.
	 * @return string Valid address, or ''.
	 */
	private static function address( $value ): string {
		$address = is_string( $value ) ? strtolower( trim( $value ) ) : '';

		return is_email( $address ) ? $address : '';
	}

	/**
	 * Read only the supplied stamp for the card's welcome status.
	 *
	 * @param array $enrollment Enrollment record.
	 * @return string sent, before or not_sent.
	 */
	public static function welcome_state( array $enrollment ): string {
		$mailed = isset( $enrollment['mailed'] ) && is_array( $enrollment['mailed'] ) ? $enrollment['mailed'] : array();
		$stamp  = isset( $mailed[ self::WELCOME ] ) && is_array( $mailed[ self::WELCOME ] ) ? $mailed[ self::WELCOME ] : array();

		if ( 'site' === ( $stamp['by'] ?? '' ) ) {
			return 'sent';
		}

		return 'before' === ( $stamp['by'] ?? '' ) && empty( $stamp['owed'] ) ? 'before' : 'not_sent';
	}

	/**
	 * Mark the emails of before the move, keeping every stamp already held and excluding the switch's arrivals.
	 *
	 * Each write takes the person's lock through stamp_mailed(), which says it to what counts the emails. A held lock
	 * or refused write is listed for the switch to resume; no mail and no history row is made here.
	 *
	 * @return array|WP_Error Counts by email key, owed welcomes and failed enrollment keys, or a refusal.
	 */
	public static function stamp_before() {
		if ( ! ( class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds() ) || ( class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() ) ) {
			return new WP_Error( 'wpcpm_emails_switch', __( 'Only the switch marks the emails sent before the move, inside the freeze.', 'wpcredits-program-manager' ) );
		}

		$out           = array(
			'stamped' => array_fill_keys( self::STAMP_KEYS, 0 ),
			'owed'    => 0,
			'failed'  => array(),
		);
		$steps         = class_exists( 'WPCPM_People_Switch' ) ? WPCPM_People_Switch::steps() : array();
		$registrations = isset( $steps[2]['facts']['registrations'] ) && is_array( $steps[2]['facts']['registrations'] ) ? $steps[2]['facts']['registrations'] : array();
		$arrivals      = array();

		foreach ( $registrations as $arrival ) {
			if ( is_string( $arrival ) || is_numeric( $arrival ) ) {
				$trimmed = trim( (string) $arrival );

				if ( '' !== $trimmed ) {
					$arrivals[] = $trimmed;
				}
			}
		}

		$ids = get_posts(
			array(
				'post_type'        => WPCPM_Enrollments::POST_TYPE,
				'post_status'      => WPCPM_Enrollments::READ_STATUSES,
				'fields'           => 'ids',
				'numberposts'      => -1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
			)
		);

		$closed         = WPCPM_Enrollment_States::closed_states();
		$welcome_states = array(
			WPCPM_Enrollment_States::ENROLLED,
			WPCPM_Enrollment_States::PAUSED,
			WPCPM_Enrollment_States::PENDING,
		);

		foreach ( $ids as $post_id ) {
			$record = self::fresh( (int) $post_id );

			if ( null === $record || $record['removed'] ) {
				continue;
			}

			$keys   = array();
			$state  = $record['state'];
			$key    = trim( (string) $record['key'] );
			$mailed = is_array( $record['mailed'] ) ? $record['mailed'] : array();

			if ( WPCPM_Enrollment_States::REGISTERED === $state ) {
				if ( ! in_array( $key, $arrivals, true ) ) {
					$keys[] = self::REGISTERED;
				}
			} elseif ( in_array( $state, $welcome_states, true ) ) {
				$keys[] = self::WELCOME;
			} elseif ( in_array( $state, $closed, true ) ) {
				$keys = array(
					self::WELCOME,
					self::NOT_MOVING_FORWARD,
					self::DROPPED_OUT,
					self::WITHDRAWN,
				);

				if ( WPCPM_Enrollment_States::GRADUATED === $state ) {
					$keys[] = self::CERTIFICATE;
				}
			}

			foreach ( $keys as $mail_key ) {
				if ( array_key_exists( $mail_key, $mailed ) ) {
					continue;
				}

				$owed   = self::WELCOME === $mail_key && WPCPM_Enrollment_States::ENROLLED === $state && ! WPCPM_People_Keys::is_mentor_key( trim( (string) $record['mentor'] ) );
				$result = WPCPM_Enrollments::stamp_mailed(
					$post_id,
					$mail_key,
					array(
						'at'   => time(),
						'by'   => 'before',
						'id'   => '',
						'owed' => $owed,
					)
				);

				if ( true === $result ) {
					++$out['stamped'][ $mail_key ];

					if ( $owed ) {
						++$out['owed'];
					}
				} elseif ( is_wp_error( $result ) ) {
					$out['failed'][] = $key;
				}
			}
		}

		$out['failed'] = array_values( array_unique( $out['failed'] ) );

		return $out;
	}
}
