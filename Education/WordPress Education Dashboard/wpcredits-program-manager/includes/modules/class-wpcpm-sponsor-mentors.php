<?php
/**
 * The Sponsor Dashboard's sponsored-mentors card.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The mentors a sponsor funds, with their student counts, and the mentors looking for one.
 *
 * Names of mentors and numbers of students, never a student's name (design spec of
 * 4 September 2026, section 5.6 and decision 7). Read from the mentors sync's sponsorship
 * index, so a mentor who is not Active is counted and not named: their name is not on the site.
 */
final class WPCPM_Sponsor_Mentors {

	const ACTION_INTEREST_MENTOR = 'wpcpm_sponsor_interest_mentor';
	const CARD                   = 'mentors';
	/** The second card: the mentors looking for a sponsor, with the interest form. */
	const CARD_LOOKING           = 'looking';
	/** The profile photo, as the Credits Program Mentors plugin draws it: 116px, from the WordPress.org profile. */
	const PHOTO_SIZE             = 116;
	const PER_DAY                = 5;
	const CEILING                = 'sponsor-mentor-interest';
	const LOG_KIND               = 'sponsor_interest_mentor';
	/** The email this card sends, named for the mail log: sent as a sponsor's interest until 1.122.22. */
	const MAIL_CONTEXT           = 'sponsor-mentor-interest';

	/**
	 * How long an interest in a mentor stands as filed: a second one by the same sponsor in the same
	 * mentor within it is answered as already sent, writes no row and spends none of the day's
	 * `PER_DAY` (1.123.58, SDB-08).
	 */
	const REPEAT_WINDOW = 30 * DAY_IN_SECONDS;

	/**
	 * Prefix of the option row an interest is checked and written under, one per sponsor and mentor:
	 * the sponsor's record, an underscore and the mentor's follow it (1.123.58, SDB-08). Uninstall
	 * sweeps the rows by it, since a request that dies holding one leaves it behind.
	 */
	const INTEREST_LOCK = 'wpcpm_interest_lock_';

	/**
	 * The handler.
	 */
	public static function init() {
		add_action( 'admin_post_' . self::ACTION_INTEREST_MENTOR, array( __CLASS__, 'handle_interest' ) );
	}

	/**
	 * This card's outcomes.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function messages() {
		return array(
			'mentor-interest-sent'    => array( 'success', __( 'Thank you. Your program contact will get in touch about that mentor.', 'wpcredits-program-manager' ) ),
			'mentor-interest-unknown' => array( 'error', __( 'That mentor is not on the list.', 'wpcredits-program-manager' ) ),
			// The count is the ceiling's own (`handle_interest()` claims `PER_DAY`), and the sentence names
			// what was limited (1.123.58, SDB-23).
			'mentor-interest-ceiling' => array(
				'error',
				sprintf(
					/* translators: %s: how many mentors a sponsor can tell the program about a day. */
					_n( 'You can tell the program about %s mentor a day. Try again tomorrow.', 'You can tell the program about %s mentors a day. Try again tomorrow.', self::PER_DAY, 'wpcredits-program-manager' ),
					number_format_i18n( self::PER_DAY )
				),
			),
			// The interest is on record whoever could be mailed (1.123.58, SDB-08), so nobody to mail is a
			// warning and not a failure; `mentor-interest-failed` is left to what nothing could record.
			'mentor-interest-unsent'  => array( 'warning', __( 'Your interest is on record. The program will see it, though nobody could be emailed about it right now.', 'wpcredits-program-manager' ) ),
			/* translators: 1: the mentor's name, 2: the day the interest was filed, in the site's date format. */
			'mentor-interest-repeat'  => array( 'info', __( 'You already told the program you would like to sponsor %1$s, on %2$s. It is on record, so there is nothing to send again.', 'wpcredits-program-manager' ) ),
			'mentor-interest-failed'  => array( 'error', __( 'That could not be sent right now. Try again later.', 'wpcredits-program-manager' ) ),
			'refused'                 => array( 'error', __( 'That is not something your account can do here.', 'wpcredits-program-manager' ) ),
		);
	}

	/**
	 * The mentors linked to a sponsor, resolved through the sponsorship index.
	 *
	 * @param string $record Sponsor key.
	 * @return array `mentors` (each `record`, `name`, `profile`, `current`, `past`), `others` (linked mentors the index does not hold: not Active) and `index_empty` (the sponsorship index has not been built yet, so `others` means nothing).
	 */
	public static function linked( $record ) {
		$row   = WPCPM_Sponsors_Index::row( $record );
		$known = WPCPM_Mentors_Sync::sponsorship();
		$out   = array(
			'mentors'     => array(),
			'others'      => 0,
			// An index the mentors sync has not written yet is not the same as every linked
			// mentor being inactive, and the card said the second (queued item A, found live on
			// 5 September 2026). Reported so the two cases can be told apart.
			'index_empty' => empty( $known ),
		);

		if ( ! is_array( $row ) ) {
			return $out;
		}

		foreach ( (array) $row['mentors'] as $mentor ) {
			if ( ! isset( $known[ $mentor ] ) ) {
				++$out['others'];
				continue;
			}

			$facts  = $known[ $mentor ];
			$counts = self::counts_for( (int) $facts['user_id'] );

			$out['mentors'][] = array(
				'record'    => $mentor,
				'name'      => (string) $facts['name'],
				'profile'   => (string) $facts['profile'],
				'user_id'   => (int) $facts['user_id'],
				'current'   => $counts['current'],
				'past'      => $counts['past'],
				'expertise' => isset( $facts['expertise'] ) ? (array) $facts['expertise'] : array(),
			);
		}

		return $out;
	}

	/**
	 * The Active mentors who said they would like a sponsor and have none, by name.
	 *
	 * @return array[] Each `record`, `name`, `profile`, `expertise`.
	 */
	public static function looking() {
		$out = array();

		foreach ( WPCPM_Mentors_Sync::sponsorship() as $record => $facts ) {
			if ( 'Active' !== $facts['status'] || empty( $facts['wants'] ) || ! empty( $facts['sponsored'] ) ) {
				continue;
			}

			// The same counts the linked list carries (owner request of 5 September 2026): a
			// sponsor choosing whom to support wants to know how many students a mentor has had.
			$counts = self::counts_for( isset( $facts['user_id'] ) ? (int) $facts['user_id'] : 0 );

			$out[] = array(
				'record'    => (string) $record,
				'name'      => (string) $facts['name'],
				'profile'   => (string) $facts['profile'],
				'expertise' => (array) $facts['expertise'],
				'user_id'   => isset( $facts['user_id'] ) ? (int) $facts['user_id'] : 0,
				'current'   => $counts['current'],
				'past'      => $counts['past'],
			);
		}

		usort(
			$out,
			static function ( $a, $b ) {
				return strcasecmp( $a['name'], $b['name'] );
			}
		);

		return $out;
	}

	/**
	 * A sponsor would like to sponsor a mentor on the list.
	 */
	public static function handle_interest() {
		check_admin_referer( self::ACTION_INTEREST_MENTOR );

		$claim = WPCPM_Sponsor_Roster::claim( WPCPM_Request::posted_text( 'wpcpm_sponsor' ), WPCPM_Sponsor_Policy::ACT_EXPRESS_INTEREST );

		if ( is_wp_error( $claim ) ) {
			self::leave( 'refused', '' );
		}

		$record = $claim['record'];
		$row    = is_array( $claim['row'] ) ? $claim['row'] : WPCPM_Sponsors_Index::empty_row();
		$viewer = wp_get_current_user();
		$asked  = WPCPM_Request::posted_text( 'wpcpm_mentor' );
		$mentor = null;

		foreach ( self::looking() as $candidate ) {
			if ( 0 === strcmp( $candidate['record'], $asked ) ) {
				$mentor = $candidate;
				break;
			}
		}

		// The check and the write run under one lock per sponsor and mentor, so two tabs posting within
		// a second file one interest (1.123.58, SDB-08).
		$lock  = '';
		$token = '';

		if ( null !== $mentor ) {
			$lock  = self::INTEREST_LOCK . $record . '_' . $mentor['record'];
			$token = WPCPM_Lock::take( $lock, 30 );

			if ( '' === $token ) {
				self::leave( 'mentor-interest-failed', $record );
			}
		}

		// A second interest in the same mentor within the window is already sent: it writes no row
		// and spends none of the day's count, so it is asked before the ceiling is claimed.
		$earlier = null === $mentor ? 0 : self::repeat_of( $record, $mentor['record'] );

		if ( $earlier > 0 ) {
			WPCPM_Lock::release( $lock, $token );
			self::leave( 'mentor-interest-repeat', $record, '', array( $mentor['name'], WPCPM_Dates::day( $earlier ) ) );
		}

		if ( ! WPCPM_Ceiling::claim( WPCPM_Ceiling::key( self::CEILING, (string) $viewer->ID ), self::PER_DAY, DAY_IN_SECONDS ) ) {
			WPCPM_Lock::release( $lock, $token );
			self::leave( 'mentor-interest-ceiling', $record );
		}

		if ( null === $mentor ) {
			self::leave( 'mentor-interest-unknown', $record );
		}

		$sponsor = '' === trim( $row['name'] ) ? $record : trim( $row['name'] );
		$build   = static function () use ( $sponsor, $mentor ) {
			return WPCPM_Mail_Templates::mail(
				self::MAIL_CONTEXT,
				array(
					'site_name'      => WPCPM_Mail::site_name(),
					'company_name'   => $sponsor,
					'mentor_name'    => $mentor['name'],
					'mentor_profile' => $mentor['profile'],
				)
			);
		};

		$mailed = WPCPM_Sponsor_Interests::mail_manager( $record, $build, self::MAIL_CONTEXT );

		// Logged whether or not anybody could be told: the audit row is the record that the
		// interest was ever raised, the same bargain the Sponsorship card's Talk to your program
		// contact strikes when nobody is reachable (its `tier-unsent` flash beside this one).
		WPCPM_Institution_Audit::record_sponsor(
			array(
				'kind'     => self::LOG_KIND,
				'sponsor'  => $record,
				'subject'  => $mentor['record'],
				'actor'    => (int) $viewer->ID,
				'ground'   => $claim['decision']['ground'],
				'evidence' => WPCPM_Institution_Audit::EVIDENCE_INDEX,
				'message'  => sprintf(
					/* translators: 1: company name, 2: mentor name. */
					__( '%1$s would like to sponsor the mentor %2$s.', 'wpcredits-program-manager' ),
					$sponsor,
					$mentor['name']
				),
				'data'     => array(
					'mentor' => $mentor['record'],
					'mailed' => (int) $mailed,
				),
			)
		);

		WPCPM_Lock::release( $lock, $token );

		// The row is written whoever could be mailed, so an interest nobody was told about is on record
		// and says so, in place of a failure (1.123.58, SDB-08).
		self::leave( $mailed > 0 ? 'mentor-interest-sent' : 'mentor-interest-unsent', $record );
	}

	/**
	 * When a sponsor last told the program it would like to sponsor a mentor, if that was within
	 * `REPEAT_WINDOW`: the newest row of the interest in the audit log (`LOG_KIND`) about the mentor.
	 *
	 * @param string $record Sponsor key.
	 * @param string $mentor The mentor's record.
	 * @return int A Unix time, or 0 when the sponsor has not told the program within the window.
	 */
	private static function repeat_of( string $record, string $mentor ): int {
		$since = time() - self::REPEAT_WINDOW;

		// Every row, newest first, walked until one is older than the window: other modules write many
		// sponsor rows, so a fixed count of the newest could miss an interest still inside it. The first
		// row that names the mentor is the last interest.
		foreach ( WPCPM_Institution_Audit::entries_for_sponsor( $record, 0 ) as $entry ) {
			if ( $entry['time'] < $since ) {
				return 0;
			}

			if ( self::LOG_KIND === $entry['kind'] && 0 === strcmp( (string) $entry['subject'], $mentor ) ) {
				return (int) $entry['time'];
			}
		}

		return 0;
	}

	/**
	 * A mentor's current and past students, counted from the site's own mentee cache; a mentor
	 * with no site account has no count to give honestly, and the card says so instead.
	 *
	 * @param int $user_id The mentor's account, or 0.
	 * @return array `current`, `past`.
	 */
	private static function counts_for( $user_id ) {
		$counts = array(
			'current' => 0,
			'past'    => 0,
		);

		if ( $user_id < 1 ) {
			return $counts;
		}

		foreach ( WPCPM_Mentors_Dashboard::get_mentees( $user_id ) as $mentee ) {
			if ( ! empty( $mentee['is_past'] ) ) {
				++$counts['past'];
			} else {
				++$counts['current'];
			}
		}

		return $counts;
	}

	/**
	 * The WordPress.org username in a profile address, for the photo: the last path segment of
	 * `https://profiles.wordpress.org/<user>/`; '' for anything else.
	 *
	 * @param string $profile The profile address.
	 * @return string
	 */
	public static function username_from_profile( $profile ) {
		$parts = wp_parse_url( trim( (string) $profile ) );

		if ( ! is_array( $parts ) || ! isset( $parts['host'], $parts['path'] ) || 'profiles.wordpress.org' !== strtolower( $parts['host'] ) ) {
			return '';
		}

		$segments = array_values( array_filter( explode( '/', $parts['path'] ), 'strlen' ) );
		$username = empty( $segments ) ? '' : end( $segments );

		return preg_match( '/^[A-Za-z0-9._-]{1,60}$/', $username ) ? $username : '';
	}

	/**
	 * The two cards: the sponsor's own mentors, and the mentors looking for a sponsor.
	 *
	 * Two disclosures rather than one card with a sub-heading, and every mentor a card in a
	 * grid, the way the Credits Program Mentors plugin shows the program's mentors (owner
	 * request of 5 September 2026): photo from the WordPress.org profile, name, expertise as
	 * chips, one line of student counts. Names of mentors and numbers of students, never a
	 * student's name (spec section 5.6).
	 *
	 * Mentors you sponsor is the company's own live state and is open whatever a flash says; the
	 * list of mentors looking for a sponsor is long and folds until a flash names it (the design the
	 * owner approved on 27 September 2026). Each row says how many, and neither offers an action after
	 * its fold: the one press is on each looking mentor's own tile.
	 *
	 * @param string $record  Sponsor key.
	 * @param array  $context `can_manage`, `open`, `viewer`.
	 */
	public static function render( $record, array $context ) {
		$linked  = self::linked( $record );
		$looking = self::looking();
		$open    = isset( $context['open'] ) ? (string) $context['open'] : '';
		$count   = count( $linked['mentors'] ) + (int) $linked['others'];

		// Mentors you sponsor.
		WPCPM_Dashboard_Card::open(
			array(
				'key'   => self::CARD,
				'title' => __( 'Mentors you sponsor', 'wpcredits-program-manager' ),
				'count' => $count,
				'open'  => true,
				'state' => 0 === $count
					? __( 'None yet', 'wpcredits-program-manager' )
					: sprintf(
						/* translators: %s: how many mentors the company sponsors. */
						_n( '%s mentor', '%s mentors', $count, 'wpcredits-program-manager' ),
						number_format_i18n( $count )
					),
			)
		);

		if ( ! empty( $linked['index_empty'] ) ) {
			// The mentors sync has not written its index since it learned to: nothing can be
			// named yet, and "not currently active" would be a statement about people the site
			// simply has not read (found live on 5 September 2026). The sponsor reading this is told
			// when the list comes, in words that name no sync.
			echo '<p class="wpcpm-student__note">' . esc_html__( 'The mentor list refreshes with the next update of the mentor records.', 'wpcredits-program-manager' ) . '</p>';
		} elseif ( empty( $linked['mentors'] ) && 0 === $linked['others'] ) {
			echo '<p>' . esc_html__( 'No mentor is linked to your company yet.', 'wpcredits-program-manager' ) . '</p>';
		} else {
			if ( ! empty( $linked['mentors'] ) ) {
				echo '<div class="wpcpm-mentor-tiles">';

				foreach ( $linked['mentors'] as $mentor ) {
					self::render_mentor_card( $mentor, $record, false );
				}

				echo '</div>';
			}

			if ( $linked['others'] > 0 ) {
				printf(
					'<p class="wpcpm-student__note">%s</p>',
					esc_html(
						sprintf(
							/* translators: %d: mentors. */
							_n( 'And %d mentor who is not currently active.', 'And %d mentors who are not currently active.', $linked['others'], 'wpcredits-program-manager' ),
							$linked['others']
						)
					)
				);
			}
		}

		WPCPM_Dashboard_Card::close();

		// Mentors looking for a sponsor.
		WPCPM_Dashboard_Card::open(
			array(
				'key'   => self::CARD_LOOKING,
				'title' => __( 'Mentors looking for a sponsor', 'wpcredits-program-manager' ),
				'count' => count( $looking ),
				'open'  => self::CARD_LOOKING === $open,
				'state' => sprintf(
					/* translators: %s: how many mentors are looking for a sponsor. */
					_n( '%s looking', '%s looking', count( $looking ), 'wpcredits-program-manager' ),
					number_format_i18n( count( $looking ) )
				),
			)
		);

		if ( empty( $looking ) ) {
			echo '<p>' . esc_html__( 'Nobody is on the list right now.', 'wpcredits-program-manager' ) . '</p>';
		} else {
			echo '<div class="wpcpm-mentor-tiles">';

			foreach ( $looking as $mentor ) {
				self::render_mentor_card( $mentor, $record, true );
			}

			echo '</div>';
		}

		WPCPM_Dashboard_Card::close();
	}

	/**
	 * One mentor card: photo, name, counts, expertise chips, the profile link, and for a mentor
	 * looking for a sponsor the interest form.
	 *
	 * @param array  $mentor    `name`, `profile`, `user_id`, `current`, `past`, `expertise`, `record`.
	 * @param string $record    Sponsor key, for the form.
	 * @param bool   $with_form Whether to draw the interest form.
	 */
	private static function render_mentor_card( array $mentor, $record, $with_form ) {
		$name     = trim( (string) $mentor['name'] );
		$profile  = isset( $mentor['profile'] ) ? WPCPM_Field_Value::clean_url( (string) $mentor['profile'] ) : '';
		$username = self::username_from_profile( $profile );

		echo '<article class="wpcpm-mentor-tile">';
		echo '<div class="wpcpm-mentor-tile__photo">';

		if ( '' !== $username ) {
			printf(
				// The name follows as the tile's heading, so the photo says nothing more (Scan release 2, SDB-30).
				'<img class="wpcpm-mentor-tile__img" src="%1$s" srcset="%2$s 2x" width="%3$d" height="%3$d" alt="" loading="lazy" decoding="async" />',
				esc_url( WPCPM_Mentors_Dashboard::avatar_url( $username, '', self::PHOTO_SIZE ) ),
				esc_url( WPCPM_Mentors_Dashboard::avatar_url( $username, '', self::PHOTO_SIZE * 2 ) ),
				(int) self::PHOTO_SIZE
			);
		} else {
			// No WordPress.org profile on record: the initials stand in, so the grid keeps its shape.
			printf( '<span class="wpcpm-mentor-tile__initials" aria-hidden="true">%s</span>', esc_html( mb_substr( $name, 0, 1 ) ) );
		}

		echo '</div>';

		if ( '' !== $profile ) {
			printf( '<h4 class="wpcpm-mentor-tile__name"><a href="%1$s" rel="external noopener">%2$s</a></h4>', esc_url( $profile ), esc_html( $name ) );
		} else {
			printf( '<h4 class="wpcpm-mentor-tile__name">%s</h4>', esc_html( $name ) );
		}

		if ( (int) $mentor['user_id'] > 0 ) {
			printf(
				'<p class="wpcpm-mentor-tile__stats">%s</p>',
				esc_html(
					sprintf(
						/* translators: 1: students now, 2: students before. */
						__( '%1$s now, %2$s before', 'wpcredits-program-manager' ),
						sprintf( /* translators: %d: students. */ _n( '%d student', '%d students', (int) $mentor['current'], 'wpcredits-program-manager' ), (int) $mentor['current'] ),
						number_format_i18n( (int) $mentor['past'] )
					)
				)
			);
		} else {
			// A mentor the sync has not matched to a site account has no count to show honestly:
			// "0 now, 0 before" reads as an inactive mentor, not as one whose account is not linked.
			echo '<p class="wpcpm-mentor-tile__stats">' . esc_html__( 'No site account yet', 'wpcredits-program-manager' ) . '</p>';
		}

		if ( ! empty( $mentor['expertise'] ) ) {
			echo '<p class="wpcpm-mentor-tile__tags">';

			foreach ( (array) $mentor['expertise'] as $area ) {
				printf( '<span class="wpcpm-mentor-tile__tag">%s</span>', esc_html( (string) $area ) );
			}

			echo '</p>';
		}

		if ( '' !== $profile ) {
			printf( '<p class="wpcpm-mentor-tile__link"><a href="%1$s" rel="external noopener">%2$s</a></p>', esc_url( $profile ), esc_html__( 'WordPress.org profile', 'wpcredits-program-manager' ) );
		}

		if ( $with_form ) {
			printf(
				'<form method="post" action="%1$s" class="wpcpm-inline-form" data-wpcpm-once data-wpcpm-busy="%2$s">',
				esc_url( admin_url( 'admin-post.php' ) ),
				esc_attr__( 'Sending', 'wpcredits-program-manager' )
			);
			wp_nonce_field( self::ACTION_INTEREST_MENTOR );
			printf( '<input type="hidden" name="action" value="%s" />', esc_attr( self::ACTION_INTEREST_MENTOR ) );
			printf( '<input type="hidden" name="wpcpm_sponsor" value="%s" />', esc_attr( $record ) );
			printf( '<input type="hidden" name="wpcpm_mentor" value="%s" />', esc_attr( $mentor['record'] ) );
			// Every tile's button reads the same, so it names its mentor for a screen reader (Scan release 2, SDB-09).
			printf( '<button type="submit" class="wpcpm-button wpcpm-button--secondary">%1$s<span class="screen-reader-text"> %2$s</span></button>', esc_html__( 'I would like to sponsor this mentor', 'wpcredits-program-manager' ), esc_html( $name ) );
			echo '</form>';
		}

		echo '</article>';
	}

	/**
	 * Flash and go back to the dashboard, through the dashboard's own method (see the profile card).
	 *
	 * @param string   $status A key of `messages()`.
	 * @param string   $record The sponsor, or ''.
	 * @param string   $detail A sentence after the status's own, or ''.
	 * @param string[] $args   The values the status's sentence names, in its order, or none.
	 */
	private static function leave( $status, $record, $detail = '', array $args = array() ) {
		// Every outcome of this class is the interest form's, which lives on the second card.
		call_user_func( array( 'WPCPM_Sponsors_Dashboard', 'leave' ), $status, self::CARD_LOOKING, $record, $detail, $args );
		exit;
	}
}
