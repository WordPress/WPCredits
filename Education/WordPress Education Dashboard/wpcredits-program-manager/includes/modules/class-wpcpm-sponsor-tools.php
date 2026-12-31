<?php
/**
 * "Tools from our sponsors": the section on a person's own card, and who may claim.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sponsors design spec of 4 September 2026, sections 6.3 (may_claim) and 6.5 (the section).
 *
 * Drawn from three places by hand, because the dashboards have no registry: the Student Report
 * Card when the viewer is the student whose card it is, the Mentor Report Card when the viewer is
 * the mentor and `tools_mentors` is on, and the Administrator Dashboard for every manager. Never
 * on somebody else's view of a card: nobody needs another person's codes.
 *
 * Claiming a tool is not a sponsor action, so the sponsor policy is not asked: the claimant is
 * not a member of the sponsor. may_claim() is the one place that decides, on the claimant's own
 * account, and its clauses are tested one by one in bin/test-sponsor-tools.php.
 */
final class WPCPM_Sponsor_Tools {

	const ACTION_CLAIM   = 'wpcpm_claim_tool';
	const ACTION_PROBLEM = 'wpcpm_claim_problem';

	/** The flash channel: the viewer's own, taken once by render(). */
	const FLASH = 'tools';

	/** The section's id, and the anchor the handlers return to. */
	const ANCHOR = 'wpcpm-tools';

	/** The one hint every claimed code is described by (deep check FFRNT-6). */
	const HINT_ID = 'wpcpm-tools-code-hint';

	const AUDIENCE_STUDENTS = 'students';
	const AUDIENCE_MENTORS  = 'mentors';
	const AUDIENCE_MANAGERS = 'managers';

	/**
	 * The handlers.
	 */
	public static function init() {
		add_action( 'admin_post_' . self::ACTION_CLAIM, array( __CLASS__, 'handle_claim' ) );
		add_action( 'admin_post_' . self::ACTION_PROBLEM, array( __CLASS__, 'handle_problem' ) );
	}

	/**
	 * This section's outcomes.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function messages() {
		return array(
			'claimed'         => array( 'success', __( 'Your code is below. It is yours to keep, and it stays on this page.', 'wpcredits-program-manager' ) ),
			'claimed-again'   => array( 'info', __( 'You already have a code for that offer. It is below.', 'wpcredits-program-manager' ) ),
			'claim-refused'   => array( 'error', __( 'That offer is not open to your account.', 'wpcredits-program-manager' ) ),
			// A refusal says its own reason, one sentence per answer of `may_claim_reason()` that is
			// about the offer and not the person (1.123.58, SPA-16); `claim-refused` is left to the
			// answers that are about the person.
			'tool-closed'     => array( 'error', __( 'That offer is closed, so its code cannot be shown.', 'wpcredits-program-manager' ) ),
			'tool-off'        => array( 'error', __( 'That offer is switched off for now.', 'wpcredits-program-manager' ) ),
			'tool-test'       => array( 'error', __( 'That offer is a test, so only the sponsor and Administrators see it.', 'wpcredits-program-manager' ) ),
			'tool-partners'   => array( 'error', __( 'That offer is for partners of the program only.', 'wpcredits-program-manager' ) ),
			'tool-claimed'    => array( 'info', __( 'You have already claimed this offer: your code is below.', 'wpcredits-program-manager' ) ),
			'tool-empty'      => array( 'error', __( 'That offer has run out of codes.', 'wpcredits-program-manager' ) ),
			'tool-unshared'   => array( 'error', __( 'That offer has no code set yet.', 'wpcredits-program-manager' ) ),
			'claim-busy'      => array( 'info', __( 'Another request was going through. Reload the page to see your code.', 'wpcredits-program-manager' ) ),
			'claim-failed'    => array( 'error', __( 'That could not be done right now. Try again later.', 'wpcredits-program-manager' ) ),
			'problem-sent'    => array( 'success', __( 'Thank you. Your program contact has been told and will get back to you.', 'wpcredits-program-manager' ) ),
			'problem-refused' => array( 'error', __( 'You have not claimed that offer.', 'wpcredits-program-manager' ) ),
			'problem-limit'   => array( 'error', __( 'You have reported three problems today. Try again tomorrow, or write to your program contact.', 'wpcredits-program-manager' ) ),
		);
	}

	/**
	 * Whether the section is switched on for an audience. There is no switch for managers:
	 * the Administrator Dashboard shows every live offer with its audience.
	 *
	 * @param string $audience One of the AUDIENCE_* constants.
	 * @return bool
	 */
	public static function enabled( $audience ) {
		switch ( (string) $audience ) {
			case self::AUDIENCE_STUDENTS:
				return (bool) WPCPM_Settings::get_value( 'tools_students', true );
			case self::AUDIENCE_MENTORS:
				return (bool) WPCPM_Settings::get_value( 'tools_mentors', false );
			case self::AUDIENCE_MANAGERS:
				return true;
		}

		return false;
	}

	/**
	 * A current student: holds the student role, and the status the sync cached is one of the
	 * program's student statuses and not one of its past ones (decision: alumni have no access
	 * to tools, spec section 14). A student the sync has not reached yet has no status, and is
	 * not current until it has.
	 *
	 * @param int|WP_User|null $user The person.
	 * @return bool
	 */
	public static function is_current_student( $user ) {
		$user = WPCPM_Roles::resolve_user( $user );

		if ( ! $user instanceof WP_User || ! $user->exists() || ! WPCPM_Roles::user_has_role( $user, WPCPM_Roles::ROLE_STUDENT ) ) {
			return false;
		}

		$status = self::status_of( $user->ID );

		if ( '' === $status ) {
			return false;
		}

		return in_array( $status, (array) WPCPM_Settings::get_value( 'student_statuses', array() ), true )
			&& ! in_array( $status, (array) WPCPM_Settings::get_value( 'past_statuses', array() ), true );
	}

	/**
	 * A person's status as the students sync cached it, trimmed. The one reader of it here, so
	 * whether a student is current and which track they are on are read from the same key.
	 *
	 * @param int $user_id The person.
	 * @return string '' before the sync has reached them.
	 */
	private static function status_of( $user_id ) {
		// The status sits under `program` in the cache the students sync writes (there is no
		// separate Program column in the base, so the status is the program), never under
		// `status`: reading the latter counted no student as current and the section never drew
		// for a student, whatever the setting said (25 September 2026).
		$program = WPCPM_Students_Sync::get_program( (int) $user_id );

		return trim( (string) ( isset( $program['program'] ) ? $program['program'] : '' ) );
	}

	/**
	 * Which audience a person claims as. Managers first: a manager is staff whatever else the
	 * account holds. Then current students, then mentors. '' for everyone else.
	 *
	 * @param int|WP_User|null $user The person.
	 * @return string
	 */
	public static function kind_of( $user ) {
		$user = WPCPM_Roles::resolve_user( $user );

		if ( ! $user instanceof WP_User || ! $user->exists() ) {
			return '';
		}

		if ( user_can( $user, WPCPM_Roles::CAP_MANAGE ) ) {
			return self::AUDIENCE_MANAGERS;
		}

		if ( self::is_current_student( $user ) ) {
			return self::AUDIENCE_STUDENTS;
		}

		if ( WPCPM_Roles::user_has_role( $user, WPCPM_Roles::ROLE_MENTOR ) ) {
			return self::AUDIENCE_MENTORS;
		}

		return '';
	}

	/**
	 * Whether a person who claimed is counted as a student (WPCPM_Sponsor_Claims::reach()): the audience they claim
	 * as, and for somebody who may no longer claim as anybody, whether they have been a student of the program, so a
	 * graduate stays one of the students an offer reached.
	 *
	 * @param int $user_id The person.
	 * @return bool False for an account that is gone.
	 */
	public static function counts_as_student( $user_id ) {
		$user = get_user_by( 'id', (int) $user_id );

		if ( ! $user instanceof WP_User ) {
			return false;
		}

		$kind = self::kind_of( $user );

		return '' === $kind ? WPCPM_People::has_card( $user ) : self::AUDIENCE_STUDENTS === $kind;
	}

	/**
	 * Whether a person may claim an offer: seven clauses, each with a test.
	 *
	 * @param int|WP_User|null $user  The person.
	 * @param array            $offer The offer.
	 * @return bool
	 */
	public static function may_claim( $user, array $offer ) {
		return '' === self::may_claim_reason( $user, $offer );
	}

	/**
	 * Which clause said no, or '' when none did.
	 *
	 * Everything a claimant is told is still the one refusal, with one exception: a pool that
	 * emptied between the page being drawn and the button being pressed is not a fact about
	 * their account, and telling them "not open to your account" reads as a permissions problem
	 * they cannot fix (final review of Phase S2, finding 7). WPCPM_Sponsor_Claims::claim() asks
	 * for the reason so it can answer `empty` differently.
	 *
	 * @param int|WP_User|null $user  The person.
	 * @param array            $offer The offer.
	 * @return string '' when they may claim, else `nobody`, `closed`, `kind`, `off`, `test` (a test
	 *                sponsor's offer, for a student or a mentor), `partners`, `claimed`, `empty` or
	 *                `unshared`.
	 */
	public static function may_claim_reason( $user, array $offer ) {
		$user = WPCPM_Roles::resolve_user( $user );

		if ( ! $user instanceof WP_User || ! $user->exists() ) {
			return 'nobody';
		}

		// 1. The offer is live and not past its last day.
		if ( ! WPCPM_Sponsor_Offers::is_live( $offer ) ) {
			return 'closed';
		}

		// 2. The person is a current student, or a mentor when the offer opens to mentors, or a
		// manager when it opens to managers.
		$kind = self::kind_of( $user );

		if ( '' === $kind || ( self::AUDIENCE_STUDENTS !== $kind && ! in_array( $kind, (array) $offer['audience'], true ) ) ) {
			return 'kind';
		}

		// 3. The section is switched on for the audience they claim as: `tools_students` for a
		// student, `tools_mentors` for a mentor, and always on for a manager, who has no switch.
		// Asked where the code is taken as well as where the offers are listed, since a form drawn
		// while the switch was on still posts after it was turned off (deep check FOFFR-2).
		if ( ! self::enabled( $kind ) ) {
			return 'off';
		}

		// A test sponsor's offer is for no student and no mentor (1.123.18): it is never listed for
		// them, and a form drawn before the flag was set is refused where the code is taken. The
		// program team, who test with it, may still claim one opened to them.
		if ( self::AUDIENCE_MANAGERS !== $kind && WPCPM_Sponsors_Index::is_test( (string) $offer['sponsor'] ) ) {
			return 'test';
		}

		// 4. On a Partner's track, once the tiers are launched, the offer is one of the partners'
		// (the sponsor tiers design, section 9). offers_for() lists nothing else for such a
		// student, but a form drawn before the track named its partners, or before the switch was
		// turned on, still posts: the rule holds where the code is taken as well as where the
		// offer is shown, as clause 3 does for the section's switch. Asked before the pool, so a
		// stale form for another sponsor's pool that has since run out is refused, not told that
		// it ran out.
		$exclusive = self::exclusive_records_of( $user );

		if ( ! empty( $exclusive ) && ! in_array( (string) $offer['sponsor'], $exclusive, true ) ) {
			return 'partners';
		}

		// 5. The person has not claimed this offer.
		if ( WPCPM_Sponsor_Claims::has_claimed( $user->ID, $offer['id'] ) ) {
			return 'claimed';
		}

		// 6. For a pool, one code is available.
		if ( WPCPM_Sponsor_Offers::KIND_CODES === $offer['kind'] && WPCPM_Sponsor_Codes::counts( $offer['id'] )['available'] < 1 ) {
			return 'empty';
		}

		// 7. For a shared offer, there is something to show.
		if ( WPCPM_Sponsor_Offers::KIND_SHARED === $offer['kind'] && '' === WPCPM_Sponsor_Codes::shared( $offer['id'] ) ) {
			return 'unshared';
		}

		return '';
	}

	/**
	 * The live offers an audience is shown, sorted by sponsor name then title.
	 *
	 * A viewer who is not of the audience's kind (a Graduate on the student page, say) is shown
	 * nothing: the offers are not open to them, and a list they cannot act on is the sheet
	 * shown to the wrong person. Students and mentors are not shown a pool with nothing left
	 * unless they already hold a code from it; managers see it with a warning. Managers see
	 * every live offer, whatever its audience, so the program can see what students are offered.
	 *
	 * While the tiers' switch is on, a student on a track with a partner that qualifies today is
	 * shown that partner's offers alone, or those partners' (1.114.0).
	 *
	 * A test sponsor's offers are shown to no student and no mentor (1.123.18).
	 *
	 * @param string           $audience One of the AUDIENCE_* constants.
	 * @param int|WP_User|null $user     The viewer.
	 * @return array
	 */
	public static function offers_for( $audience, $user ) {
		$user = WPCPM_Roles::resolve_user( $user );
		$out  = array();

		if ( ! $user instanceof WP_User || ! $user->exists() || self::kind_of( $user ) !== (string) $audience ) {
			return $out;
		}

		// A Partner's track: its students see the partners' offers alone (the sponsor tiers design,
		// section 9). exclusive_records_of() is the gate, and may_claim_reason() asks the same one,
		// so a form drawn before the rule applied is refused when it is posted. A code already
		// claimed from anybody else's offer stays in "Your codes", which reads claims_of() and not
		// this list.
		$exclusive = self::exclusive_records_of( $user );

		foreach ( WPCPM_Sponsor_Offers::live() as $offer ) {
			if ( ! WPCPM_Sponsor_Offers::is_live( $offer ) ) {
				continue;
			}

			if ( ! empty( $exclusive ) && ! in_array( (string) $offer['sponsor'], $exclusive, true ) ) {
				continue;
			}

			// A test sponsor's offers, and so the guides under them, are shown to no student and no
			// mentor (1.123.18); the program team sees them, as it sees every live offer.
			if ( self::AUDIENCE_MANAGERS !== $audience && WPCPM_Sponsors_Index::is_test( (string) $offer['sponsor'] ) ) {
				continue;
			}

			if ( self::AUDIENCE_MENTORS === $audience && ! in_array( self::AUDIENCE_MENTORS, (array) $offer['audience'], true ) ) {
				continue;
			}

			if ( self::AUDIENCE_MANAGERS !== $audience
				&& WPCPM_Sponsor_Offers::KIND_CODES === $offer['kind']
				&& WPCPM_Sponsor_Codes::counts( $offer['id'] )['available'] < 1
				&& ! WPCPM_Sponsor_Claims::has_claimed( $user->ID, $offer['id'] ) ) {
				continue;
			}

			$out[] = $offer;
		}

		usort(
			$out,
			static function ( $a, $b ) {
				$by_sponsor = strcasecmp( self::sponsor_name( $a['sponsor'] ), self::sponsor_name( $b['sponsor'] ) );

				return 0 !== $by_sponsor ? $by_sponsor : strcasecmp( (string) $a['title'], (string) $b['title'] );
			}
		);

		return $out;
	}

	/**
	 * The sponsors whose offers alone a person is offered and may claim, or none when every
	 * sponsor's are open to them. A Partner's track binds its students and nobody else, since
	 * the rule is the students' list's: a mentor or a manager claims as no student, whatever
	 * program their account once carried. It binds only once the tiers are launched: the rule is
	 * a benefit of the tier (the sponsor tiers design, section 9). The one gate the list and the
	 * claim both ask, so the two cannot disagree about who it binds.
	 *
	 * @param WP_User $user  The person.
	 * @param string  $today A `Y-m-d` date, or '' for today.
	 * @return string[] Sponsor keys; none when the rule does not bind them.
	 */
	private static function exclusive_records_of( WP_User $user, $today = '' ) {
		if ( ! class_exists( 'WPCPM_Track_Partners' ) || ! WPCPM_Sponsor_Tiers::live() || self::AUDIENCE_STUDENTS !== self::kind_of( $user ) ) {
			return array();
		}

		return self::partner_records_of( $user, $today );
	}

	/**
	 * The sponsors a student's track names as its partners and that qualify today: the ones whose
	 * offers alone the student is shown. A student waiting to graduate is on the track of the course
	 * they took, which their account keeps (`WPCPM_Program::course_status()`). None for a student on
	 * no track, waiting with no course the site knows among them, on a track that names no partner,
	 * or on one whose partners have all lapsed. They are the partners the Student Report Card names,
	 * read by the same course and through the same resolver, so a partner stops deciding what the
	 * track's students are offered on the day it stops showing on their card.
	 *
	 * @param WP_User $user  A current student.
	 * @param string  $today A `Y-m-d` date, or '' for today.
	 * @return string[] Sponsor keys.
	 */
	private static function partner_records_of( WP_User $user, $today = '' ) {
		$track = WPCPM_Program::track( WPCPM_Program::course_status( self::status_of( $user->ID ), $user->ID ) );

		if ( '' === $track ) {
			return array();
		}

		return array_map( 'strval', array_column( WPCPM_Track_Partners::for_track( $track, $today ), 'record' ) );
	}

	/**
	 * A sponsor's name, trimmed; '' when the index does not hold the record.
	 *
	 * @param string $record Sponsor key.
	 * @return string
	 */
	private static function sponsor_name( $record ) {
		$row = WPCPM_Sponsors_Index::row( $record );

		return is_array( $row ) ? trim( (string) $row['name'] ) : '';
	}

	/**
	 * The section, on a person's own card. Echoes nothing when there is nothing to show: no live offer
	 * open to them, no claim of theirs, no flash. While the audience's switch is off no offer is listed,
	 * and the codes they already claimed stay (1.123.149). On a
	 * surface that is on it draws today's offers under its view's group title, its buttons the button part.
	 * The Report Cards also draw the offers and codes as shared rows while their surface is on, and the section's address
	 * (`ANCHOR`) is then on the heading over it, which `WPCPM_Resources::page()` draws.
	 *
	 * @param string           $audience One of the AUDIENCE_* constants: whose card this is.
	 * @param int|WP_User|null $viewer   The person whose card it is.
	 * @param string           $level    The level of the heading Your codes on the Report Cards, one step under the heading
	 *                                   over the section.
	 */
	public static function render( $audience, $viewer, $level = 'h4' ) {
		$viewer = WPCPM_Roles::resolve_user( $viewer );

		if ( ! $viewer instanceof WP_User || ! $viewer->exists() ) {
			return;
		}

		$offers = self::enabled( $audience ) ? self::offers_for( $audience, $viewer ) : array();
		$claims = WPCPM_Sponsor_Claims::claims_of( $viewer->ID );
		$flash  = WPCPM_Flash::take( self::FLASH, $viewer->ID );

		if ( empty( $offers ) && empty( $claims ) && empty( $flash ) ) {
			return;
		}

		if ( class_exists( 'WPCPM_UI', false ) && WPCPM_UI::on() && 'report-cards' === WPCPM_UI::surface() ) {
			self::render_card_parts( $offers, $claims, $flash, $viewer, (string) $level );
			return;
		}

		// The Administrator Dashboard on the shared parts draws today's offers too (task V1, ruling 5), under the group
		// title its view prints, so the section prints neither its own frame's inset nor its heading, and every button
		// in it is the button part. Report Cards with their switch off keep today's markup byte for byte.
		$parts = class_exists( 'WPCPM_UI', false ) && WPCPM_UI::on();

		if ( $parts ) {
			printf( '<section class="wpcpm-tools" id="%s">', esc_attr( self::ANCHOR ) );
		} else {
			printf( '<section class="wpcpm-student__section wpcpm-tools" id="%s">', esc_attr( self::ANCHOR ) );
			echo '<h3 class="wpcpm-student__heading">' . esc_html__( 'Tools from our sponsors', 'wpcredits-program-manager' ) . '</h3>';
		}

		self::render_message( $flash );

		// The one hint the code buttons are described by, printed once and only when at least one
		// claim actually draws as a button rather than a link: a code is a button so that its
		// role is announced and what pressing it does still has to be said somewhere, or the
		// behavior forms.js gives it is undiscoverable (deep check FFRNT-6), but a viewer whose
		// only claim is a checkout link sees no button anywhere on the page, and a hint about
		// pressing one would describe nothing there.
		$has_button_claim = false;

		foreach ( array_keys( $claims ) as $claimed_offer_id ) {
			$claimed_code = WPCPM_Sponsor_Claims::code_for( $viewer->ID, array( 'id' => (int) $claimed_offer_id ) );

			if ( '' !== $claimed_code && ! preg_match( '#^https?://#i', $claimed_code ) ) {
				$has_button_claim = true;
				break;
			}
		}

		if ( $has_button_claim ) {
			printf(
				'<p class="wpcpm-student__note" id="%1$s">%2$s</p>',
				esc_attr( self::HINT_ID ),
				esc_html__( 'Press a code, or press Enter or Space on it, to select the whole code.', 'wpcredits-program-manager' )
			);
		}

		if ( empty( $offers ) ) {
			echo '<p class="wpcpm-student__note">' . esc_html__( 'No offer is open to you right now. What you already claimed is below.', 'wpcredits-program-manager' ) . '</p>';
		} else {
			echo '<ul class="wpcpm-tools__list">';

			$shown = array();

			foreach ( $offers as $offer ) {
				// Guides are a sponsor's, not an offer's: under the first of its offers only, so
				// two offers from one company do not list the same guides twice (S3).
				$first = ! isset( $shown[ $offer['sponsor'] ] );

				$shown[ $offer['sponsor'] ] = true;

				self::render_offer( $offer, $viewer, $audience, $first, $parts );
			}

			echo '</ul>';
		}

		self::render_codes( $viewer, $claims, $parts );

		echo '</section>';
	}

	/**
	 * Tools on a Report Card: offers and codes as shared rows, with today's forms and words.
	 *
	 * @param array   $offers Offers open to this person.
	 * @param array   $claims Their claims, including ended offers.
	 * @param mixed   $flash  The outcome taken for this person.
	 * @param WP_User $viewer The person looking.
	 * @param string  $level  As `render()` takes it.
	 */
	private static function render_card_parts( array $offers, array $claims, $flash, WP_User $viewer, string $level ) {
		echo '<section class="wpcpm-ui-block">';
		self::render_message( $flash );
		if ( empty( $offers ) ) {
			echo WPCPM_UI::note( __( 'No offer is open to you right now. What you already claimed is below.', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the part.
		} else {
			echo WPCPM_UI::list_open( array( 'facts' => 'under' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static markup.
			$shown = array();
			foreach ( $offers as $offer ) {
				self::render_card_offer( $offer, $viewer, ! isset( $shown[ $offer['sponsor'] ] ) );
				$shown[ $offer['sponsor'] ] = true;
			}
			echo WPCPM_UI::list_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static markup.
		}
		if ( ! empty( $claims ) ) {
			echo WPCPM_UI::heading( __( 'Your codes', 'wpcredits-program-manager' ), $level ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the part.
			// How to select a code, once and right over the codes, while one of them is a button and not a link.
			foreach ( array_keys( $claims ) as $offer_id ) {
				$code = WPCPM_Sponsor_Claims::code_for( $viewer->ID, array( 'id' => (int) $offer_id ) );
				if ( '' !== $code && ! preg_match( '#^https?://#i', $code ) ) {
					echo WPCPM_UI::intro( __( 'Press a code, or press Enter or Space on it, to select the whole code.', 'wpcredits-program-manager' ), 'muted', self::HINT_ID ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the part.
					break;
				}
			}
			echo WPCPM_UI::list_open( array( 'facts' => 'under' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static markup.
			foreach ( $claims as $offer_id => $claim ) {
				$offer = WPCPM_Sponsor_Offers::read( (int) $offer_id );
				if ( null === $offer ) {
					continue;
				}
				ob_start();
				self::render_problem_form( $offer, true, 'quiet' );
				$form  = (string) ob_get_clean();
				$facts = array(
					array( 'html' => self::code_markup( WPCPM_Sponsor_Claims::code_for( $viewer->ID, $offer ), $offer, true, 'quiet' ) ),
					array( 'html' => WPCPM_UI::whole( wp_date( (string) get_option( 'date_format', 'F j, Y' ), (int) $claim['at'] ) ) ),
				);
				$more  = '';
				if ( WPCPM_Sponsor_Offers::is_live( $offer ) ) {
					$more = self::offer_notes( $offer );
					// Among the facts, which wrap on a phone; a row's actions stand on one line.
					if ( '' !== (string) $offer['url'] ) {
						$facts[] = array( 'html' => self::more_link( $offer ) );
					}
				}
				// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Values escaped by the parts and form renderer.
				echo WPCPM_UI::row(
					array(
						'name'    => self::sponsor_name( $offer['sponsor'] ) . ': ' . $offer['title'],
						'facts'   => $facts,
						'more'    => $more,
						'actions' => array( $form ),
					)
				);
				// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo WPCPM_UI::list_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static markup.
		}
		echo '</section>';
	}

	/**
	 * One offer on the shared list. Guides appear under the sponsor's first offer only.
	 *
	 * @param array   $offer      The offer.
	 * @param WP_User $viewer     The person looking.
	 * @param bool    $with_posts Whether to include the sponsor's guides.
	 */
	private static function render_card_offer( array $offer, WP_User $viewer, $with_posts ) {
		$row       = WPCPM_Sponsors_Index::row( $offer['sponsor'] );
		$name      = trim( (string) ( $row['name'] ?? '' ) );
		$name      = '' !== $name ? $name : __( 'A sponsor', 'wpcredits-program-manager' );
		$site      = WPCPM_Field_Value::clean_url( (string) ( $row['website'] ?? '' ) );
		$facts     = array( '' !== $site ? array( 'html' => '<a href="' . esc_url( $site ) . '" rel="external noopener">' . esc_html( $name ) . '</a>' ) : $name );
		$logo      = WPCPM_Sponsors_Index::display_logo( $offer['sponsor'] );
		$media     = is_array( $logo ) && ! empty( $logo['url'] )
			? '<img class="wpcpm-ui-list__media-img" src="' . esc_url( $logo['url'] ) . '" alt="" loading="lazy" decoding="async" />'
			: '<span class="wpcpm-ui-list__media-initials" aria-hidden="true">' . esc_html( mb_substr( $name, 0, 1 ) ) . '</span>';
		$claimed   = WPCPM_Sponsor_Claims::has_claimed( $viewer->ID, $offer['id'] );
		$claimable = ! $claimed && self::may_claim( $viewer, $offer );
		$actions   = array();
		$more      = '';
		$note      = '';
		if ( ! $claimed ) {
			$more .= self::offer_notes( $offer );
			if ( '' !== (string) $offer['url'] ) {
				$actions[] = WPCPM_UI::button(
					array(
						'label' => __( 'More information', 'wpcredits-program-manager' ),
						'kind'  => 'quiet',
						'href'  => $offer['url'],
						'rel'   => 'external noopener',
					)
				);
			}
			if ( $claimable ) {
				ob_start();
				self::render_claim_form( $offer, true, 'quiet' );
				$actions[] = (string) ob_get_clean();
			}
		}
		if ( $with_posts && class_exists( 'WPCPM_Sponsor_Posts' ) ) {
			$posts = WPCPM_Sponsor_Posts::tools_posts( $offer['sponsor'], $viewer );
			if ( ! empty( $posts ) ) {
				/* translators: %s: the company name. */
				$facts[] = sprintf( __( 'Guides from %s', 'wpcredits-program-manager' ), $name );
			}
			foreach ( $posts as $post ) {
				$facts[] = array( 'html' => '<a href="' . esc_url( $post['url'] ) . '">' . esc_html( $post['title'] ) . '</a> ' . WPCPM_UI::whole( $post['date'] ) );
			}
		}
		if ( $claimed ) {
			$claim = WPCPM_Sponsor_Claims::claims_of( $viewer->ID )[ $offer['id'] ];
			/* translators: %s: the day the offer was claimed, as 2026-09-25. */
			$more .= WPCPM_UI::intro( '', '', '', sprintf( esc_html__( 'Claimed %s. Your code is below, under Your codes.', 'wpcredits-program-manager' ), WPCPM_UI::whole( wp_date( (string) get_option( 'date_format', 'F j, Y' ), (int) $claim['at'] ) ) ) );
		} elseif ( ! $claimable && WPCPM_Sponsor_Offers::KIND_CODES === $offer['kind'] && WPCPM_Sponsor_Codes::counts( $offer['id'] )['available'] < 1 ) {
			$note = __( 'No codes left. The sponsor has been told.', 'wpcredits-program-manager' );
		}
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Values escaped by the parts and form renderer.
		echo WPCPM_UI::row(
			array(
				'media'   => $media,
				'name'    => $offer['title'],
				'facts'   => $facts,
				'note'    => $note,
				'more'    => $more,
				'actions' => $actions,
			)
		);
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * What an offer says, on the shared parts: its text, then its instructions, each a note.
	 *
	 * @param array $offer The offer.
	 * @return string Escaped markup, '' for an offer that says nothing.
	 */
	private static function offer_notes( array $offer ): string {
		$notes = '';

		foreach ( array( 'text', 'instructions' ) as $key ) {
			if ( '' !== trim( (string) $offer[ $key ] ) ) {
				$notes .= WPCPM_UI::note( (string) $offer[ $key ] );
			}
		}

		return $notes;
	}

	/**
	 * The one muted line a manager sees on somebody else's card. Nothing when the count is 0.
	 *
	 * @param WP_User $person Whose card it is.
	 */
	public static function render_count_line( WP_User $person ) {
		$n = WPCPM_Sponsor_Claims::count_for_user( $person->ID );

		if ( $n < 1 ) {
			return;
		}

		printf(
			'<p class="wpcpm-tools__count wpcpm-student__note">%s</p>',
			/* translators: %d: how many tools the student claimed. */
			esc_html( sprintf( _n( '%d tool claimed', '%d tools claimed', $n, 'wpcredits-program-manager' ), $n ) )
		);
	}

	/**
	 * The one flash message on the section, if the channel is holding one: toned, announced as a
	 * status, or as an alert for a refusal, and focused when the page loads (1.123.58, SPA-16), the
	 * way every dashboard prints an outcome (`WPCPM_Dashboard_Card::message()`).
	 *
	 * @param mixed $flash What the channel held.
	 */
	private static function render_message( $flash ) {
		$status   = is_array( $flash ) && isset( $flash['status'] ) ? sanitize_key( (string) $flash['status'] ) : '';
		$messages = self::messages();

		if ( '' === $status || ! isset( $messages[ $status ] ) ) {
			return;
		}

		echo WPCPM_Dashboard_Card::message( $messages[ $status ][0], $messages[ $status ][1] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WPCPM_Dashboard_Card::message() escapes every value it prints.
	}

	/**
	 * One offer card.
	 *
	 * An offer the viewer may claim puts its More information link and its button in one row,
	 * the link first, so the button reads with the link. An offer the viewer has claimed says
	 * what it is and the day it was claimed, and nothing more of its own: the code, with the
	 * offer's text, instructions and link and the button to report a problem with it, is under
	 * Your codes (1.123.160), so none of them prints twice. The sponsor's guides and the
	 * managers' audience line print either way, since neither is about the claim.
	 *
	 * @param array   $offer      The offer.
	 * @param WP_User $viewer     Whose card it is.
	 * @param string  $audience   Whose card it is, as an audience.
	 * @param bool    $with_posts Whether to draw the sponsor's guides on this card: only its
	 *                            first offer in the list does, so two offers from one company
	 *                            do not list the same guides twice (S3).
	 * @param bool    $parts      Whether the surface drawing it is on the shared parts: its claim button is then the
	 *                            button part.
	 */
	private static function render_offer( array $offer, WP_User $viewer, $audience, $with_posts = true, $parts = false ) {
		$row  = WPCPM_Sponsors_Index::row( $offer['sponsor'] );
		$row  = is_array( $row ) ? $row : WPCPM_Sponsors_Index::empty_row();
		$logo = WPCPM_Sponsors_Index::display_logo( $offer['sponsor'] );
		$name = '' !== trim( (string) $row['name'] ) ? trim( (string) $row['name'] ) : __( 'A sponsor', 'wpcredits-program-manager' );
		$site = WPCPM_Field_Value::clean_url( (string) $row['website'] );

		echo '<li class="wpcpm-tools__offer">';
		echo '<div class="wpcpm-tools__logo">';

		if ( is_array( $logo ) && ! empty( $logo['url'] ) ) {
			printf( '<img src="%s" alt="" loading="lazy" decoding="async" />', esc_url( $logo['url'] ) );
		} else {
			printf( '<span class="wpcpm-tools__initials" aria-hidden="true">%s</span>', esc_html( mb_substr( $name, 0, 1 ) ) );
		}

		echo '</div><div class="wpcpm-tools__body">';

		if ( '' !== $site ) {
			printf( '<p class="wpcpm-tools__sponsor"><a href="%1$s" rel="external noopener">%2$s</a></p>', esc_url( $site ), esc_html( $name ) );
		} else {
			printf( '<p class="wpcpm-tools__sponsor">%s</p>', esc_html( $name ) );
		}

		printf( '<h4 class="wpcpm-tools__title">%s</h4>', esc_html( $offer['title'] ) );

		$claimed   = WPCPM_Sponsor_Claims::has_claimed( $viewer->ID, $offer['id'] );
		$claimable = ! $claimed && self::may_claim( $viewer, $offer );

		if ( ! $claimed ) {
			self::render_words( $offer );

			if ( $claimable ) {
				// One row, the link first, so the button reads with the link; an offer with no
				// link has the row to its button alone.
				echo '<div class="wpcpm-tools__actions">';
				self::render_more( $offer );
				self::render_claim_form( $offer, $parts );
				echo '</div>';
			} else {
				self::render_more( $offer );
			}
		}

		if ( $with_posts && class_exists( 'WPCPM_Sponsor_Posts' ) ) {
			WPCPM_Sponsor_Posts::render_tools( $offer['sponsor'], $viewer, $name );
		}

		if ( self::AUDIENCE_MANAGERS === $audience ) {
			// Through a label map: the raw keys were printed untranslated, and "managers" is not
			// what the settings call that audience (final review of Phase S2, finding 11).
			$labels = array(
				self::AUDIENCE_STUDENTS => __( 'students', 'wpcredits-program-manager' ),
				self::AUDIENCE_MENTORS  => __( 'mentors', 'wpcredits-program-manager' ),
				self::AUDIENCE_MANAGERS => __( 'the program team', 'wpcredits-program-manager' ),
			);
			$open   = array( $labels[ self::AUDIENCE_STUDENTS ] );

			foreach ( (array) $offer['audience'] as $key ) {
				if ( isset( $labels[ (string) $key ] ) ) {
					$open[] = $labels[ (string) $key ];
				}
			}

			/* translators: %s: the audiences, comma-separated. */
			printf( '<p class="wpcpm-tools__audience wpcpm-student__note">%s</p>', esc_html( sprintf( __( 'Open to: %s', 'wpcredits-program-manager' ), implode( ', ', $open ) ) ) );
		}

		if ( $claimed ) {
			$claim = WPCPM_Sponsor_Claims::claims_of( $viewer->ID )[ $offer['id'] ];

			printf(
				'<p class="wpcpm-tools__claimed">%s</p>',
				/* translators: %s: the day the offer was claimed, as 2026-09-25. */
				esc_html( sprintf( __( 'Claimed %s. Your code is below, under Your codes.', 'wpcredits-program-manager' ), wp_date( (string) get_option( 'date_format', 'F j, Y' ), (int) $claim['at'] ) ) )
			);
		} elseif ( ! $claimable && WPCPM_Sponsor_Offers::KIND_CODES === $offer['kind'] && WPCPM_Sponsor_Codes::counts( $offer['id'] )['available'] < 1 ) {
			echo '<p class="wpcpm-tools__warning">' . esc_html__( 'No codes left. The sponsor has been told.', 'wpcredits-program-manager' ) . '</p>';
		}

		echo '</div></li>';
	}

	/**
	 * What an offer says: its text, then its instructions, each a paragraph; nothing for one that says nothing.
	 *
	 * @param array $offer The offer.
	 */
	private static function render_words( array $offer ) {
		if ( '' !== trim( (string) $offer['text'] ) ) {
			printf( '<p class="wpcpm-tools__text">%s</p>', esc_html( $offer['text'] ) );
		}

		if ( '' !== trim( (string) $offer['instructions'] ) ) {
			printf( '<p class="wpcpm-tools__instructions">%s</p>', nl2br( esc_html( $offer['instructions'] ) ) );
		}
	}

	/**
	 * The offer's More information link, in a paragraph of its own; nothing for an offer with
	 * no link.
	 *
	 * @param array $offer The offer.
	 */
	private static function render_more( array $offer ) {
		if ( '' !== (string) $offer['url'] ) {
			echo '<p class="wpcpm-tools__more">' . self::more_link( $offer ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in more_link().
		}
	}

	/**
	 * The link to an offer's More information, for an offer that has one.
	 *
	 * @param array $offer The offer.
	 * @return string Escaped markup.
	 */
	private static function more_link( array $offer ): string {
		return sprintf( '<a href="%1$s" rel="external noopener">%2$s</a>', esc_url( $offer['url'] ), esc_html__( 'More information', 'wpcredits-program-manager' ) );
	}

	/**
	 * The form that posts a claim, its nonce keyed to this offer. On the shared parts its button is the button part, the
	 * primary as today's, and its nonce prints no id (`WPCPM_UI::nonce()`), since the section may hold several; it posts
	 * the same fields. On the Report Cards the claim is an offer row's action, so the quiet button there (the parts'
	 * design 2.1, the row action rule; Gate B, 18 December).
	 *
	 * @param array  $offer The offer.
	 * @param bool   $parts Whether the surface drawing it is on the shared parts.
	 * @param string $kind  The parts button's kind: `primary`, or `quiet` in a list row.
	 */
	private static function render_claim_form( array $offer, $parts = false, $kind = 'primary' ) {
		$label = WPCPM_Sponsor_Offers::KIND_CODES === $offer['kind'] ? __( 'Get my code', 'wpcredits-program-manager' ) : __( 'Show me the code', 'wpcredits-program-manager' );

		printf(
			'<form method="post" action="%1$s" class="wpcpm-tools__form" data-wpcpm-once data-wpcpm-busy="%2$s">',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Getting your code', 'wpcredits-program-manager' )
		);

		if ( $parts ) {
			echo WPCPM_UI::nonce( self::ACTION_CLAIM . '_' . $offer['id'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::nonce().
		} else {
			wp_nonce_field( self::ACTION_CLAIM . '_' . $offer['id'] );
		}

		printf( '<input type="hidden" name="action" value="%s" />', esc_attr( self::ACTION_CLAIM ) );
		printf( '<input type="hidden" name="wpcpm_offer" value="%d" />', (int) $offer['id'] );

		if ( $parts ) {
			// Drawn on the shared parts' surfaces only, never in wp-admin.
			$button = WPCPM_UI::button(
				array(
					'label' => $label,
					'kind'  => $kind,
					'side'  => 'front',
				)
			);

			echo $button; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::button().
		} else {
			printf( '<button type="submit" class="wpcpm-button">%s</button>', esc_html( $label ) );
		}

		echo '</form>';
	}

	/**
	 * The form that reports a problem with a code already claimed, printed beside that code
	 * under Your codes. On the shared parts its button is the button part, the secondary as today's, and its nonce prints
	 * no id; it posts the same fields. On the Report Cards it is a Your codes row's action, so the quiet button there (the
	 * parts' design 2.1, the row action rule; Gate B, 18 December).
	 *
	 * @param array  $offer The offer.
	 * @param bool   $parts Whether the surface drawing it is on the shared parts.
	 * @param string $kind  The parts button's kind: `secondary`, or `quiet` in a list row.
	 */
	private static function render_problem_form( array $offer, $parts = false, $kind = 'secondary' ) {
		printf(
			'<form method="post" action="%1$s" class="wpcpm-tools__form wpcpm-tools__form--problem" data-wpcpm-once data-wpcpm-busy="%2$s">',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Sending', 'wpcredits-program-manager' )
		);

		if ( $parts ) {
			echo WPCPM_UI::nonce( self::ACTION_PROBLEM . '_' . $offer['id'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::nonce().
		} else {
			wp_nonce_field( self::ACTION_PROBLEM . '_' . $offer['id'] );
		}

		printf( '<input type="hidden" name="action" value="%s" />', esc_attr( self::ACTION_PROBLEM ) );
		printf( '<input type="hidden" name="wpcpm_offer" value="%d" />', (int) $offer['id'] );

		if ( $parts ) {
			$button = WPCPM_UI::button(
				array(
					'label' => __( 'Report a problem with this code', 'wpcredits-program-manager' ),
					'kind'  => $kind,
					// Drawn on the shared parts' surfaces only, never in wp-admin.
					'side'  => 'front',
				)
			);

			echo $button; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::button().
		} else {
			printf( '<button type="submit" class="wpcpm-button wpcpm-button--secondary">%s</button>', esc_html__( 'Report a problem with this code', 'wpcredits-program-manager' ) );
		}

		echo '</form>';
	}

	/**
	 * Everything the person holds, including from offers since paused or ended: a code once
	 * given is theirs, and this list is the one place it is shown.
	 *
	 * One row per code: the offer, the code with its Copy button, the day it was claimed and the
	 * button to report a problem with it, then what the offer says (its text, its instructions and
	 * More information), which is how the code is used, while the offer is live (1.123.160). One that
	 * is paused, past its last day or ended keeps the row alone. A code that is a link is a link; anything else is a button whose contents
	 * forms.js selects, described by the section's one hint so that the Enter and Space behavior
	 * is announced (deep check FFRNT-6). The button carries no aria-label: its accessible name is
	 * its own visible text, the code, which nothing here may replace (WCAG 2.5.3, Label in Name).
	 *
	 * @param WP_User $viewer The person.
	 * @param array   $claims Their claims.
	 * @param bool    $parts  Whether the surface drawing it is on the shared parts: each problem button is then the
	 *                        button part.
	 */
	private static function render_codes( WP_User $viewer, array $claims, $parts = false ) {
		if ( empty( $claims ) ) {
			return;
		}

		echo '<h4 class="wpcpm-tools__subheading">' . esc_html__( 'Your codes', 'wpcredits-program-manager' ) . '</h4>';
		echo '<ul class="wpcpm-tools__codes">';

		foreach ( $claims as $offer_id => $claim ) {
			$offer = WPCPM_Sponsor_Offers::read( (int) $offer_id );

			if ( null === $offer ) {
				continue;
			}

			$code = WPCPM_Sponsor_Claims::code_for( $viewer->ID, $offer );

			echo '<li>';
			printf( '<span class="wpcpm-tools__codes-offer">%1$s: %2$s</span> ', esc_html( self::sponsor_name( $offer['sponsor'] ) ), esc_html( $offer['title'] ) );

			echo self::code_markup( $code, $offer, $parts ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in code_markup().

			printf( ' <span class="wpcpm-tools__when">%s</span>', esc_html( wp_date( (string) get_option( 'date_format', 'F j, Y' ), (int) $claim['at'] ) ) );

			// The code and its problem button belong together, and this row is the one place every
			// code is listed: an offer since paused or ended has no card above to carry the button.
			self::render_problem_form( $offer, $parts );

			if ( WPCPM_Sponsor_Offers::is_live( $offer ) ) {
				self::render_words( $offer );
				self::render_more( $offer );
			}

			echo '</li>';
		}

		echo '</ul>';
	}

	/**
	 * A claimed code as both branches draw it: a link when it is one, else a button whose contents forms.js selects,
	 * described by the section's one hint (deep check FFRNT-6), with no aria-label (WCAG 2.5.3, Label in Name). Its Copy
	 * button follows it, with the place where copy.js says how it went.
	 *
	 * @param string $code  The code.
	 * @param array  $offer The offer it is from.
	 * @param bool   $parts Whether the surface drawing it is on the shared parts: Copy is then the button part.
	 * @param string $kind  That button's kind: `secondary`, or `quiet` in a list row.
	 * @return string Escaped markup.
	 */
	private static function code_markup( $code, array $offer, $parts = false, $kind = 'secondary' ) {
		$id = 'wpcpm-tools-code-' . (int) $offer['id'];

		if ( preg_match( '#^https?://#i', $code ) ) {
			$shown = sprintf( '<a class="wpcpm-tools__code" href="%1$s" rel="external noopener" id="%2$s">%3$s</a>', esc_url( $code ), esc_attr( $id ), esc_html( $code ) );
		} else {
			$shown = sprintf(
				'<button type="button" class="wpcpm-tools__code" data-wpcpm-select id="%1$s" aria-describedby="%2$s">%3$s</button>',
				esc_attr( $id ),
				esc_attr( self::HINT_ID ),
				esc_html( $code )
			);
		}

		return $shown . self::copy_button( $id, (string) $offer['title'], $parts, $kind );
	}

	/**
	 * The Copy button beside a code, as the site's other Copy buttons are made (assets/js/copy.js): it names the code by
	 * its id and carries the words the script says. Without the script the code is still there to select.
	 *
	 * @param string $id    The code's id.
	 * @param string $title The offer's title, so a screen reader tells one Copy from the next.
	 * @param bool   $parts As `code_markup()` takes it.
	 * @param string $kind  As `code_markup()` takes it.
	 * @return string Escaped markup.
	 */
	private static function copy_button( $id, $title, $parts, $kind ) {
		if ( ! wp_script_is( 'wpcpm-copy', 'registered' ) ) {
			wp_register_script( 'wpcpm-copy', WPCPM_PLUGIN_URL . 'assets/js/copy.js', array(), WPCPM_VERSION, true );
		}

		wp_enqueue_script( 'wpcpm-copy' );

		$label  = __( 'Copy', 'wpcredits-program-manager' );
		$copied = __( 'Copied.', 'wpcredits-program-manager' );
		$hint   = __( 'Selected. Copy it with your keyboard.', 'wpcredits-program-manager' );

		if ( $parts ) {
			$button = WPCPM_UI::button(
				array(
					'label'   => $label,
					'kind'    => $kind,
					'type'    => 'button',
					// Drawn on the shared parts' surfaces only, never in wp-admin.
					'side'    => 'front',
					'context' => $title,
					'data'    => array(
						'wpcpm-copy'        => '#' . $id,
						'wpcpm-copied'      => $copied,
						'wpcpm-select-hint' => $hint,
					),
				)
			);
		} else {
			$button = sprintf(
				'<button type="button" class="wpcpm-button wpcpm-button--secondary" data-wpcpm-copy="#%1$s" data-wpcpm-copied="%2$s" data-wpcpm-select-hint="%3$s">%4$s<span class="screen-reader-text"> %5$s</span></button>',
				esc_attr( $id ),
				esc_attr( $copied ),
				esc_attr( $hint ),
				esc_html( $label ),
				esc_html( $title )
			);
		}

		return ' ' . $button . ' <span class="wpcpm-copy__status" role="status" aria-live="polite"></span>';
	}

	/**
	 * Claim. The nonce is keyed to the offer; who may claim is may_claim()'s, inside
	 * WPCPM_Sponsor_Claims::claim().
	 */
	public static function handle_claim() {
		$offer_id = WPCPM_Request::posted_id( 'wpcpm_offer' );
		check_admin_referer( self::ACTION_CLAIM . '_' . $offer_id );

		if ( ! is_user_logged_in() ) {
			self::leave( 'claim-refused' );
		}

		$result = WPCPM_Sponsor_Claims::claim( $offer_id, wp_get_current_user() );

		if ( is_wp_error( $result ) ) {
			self::leave( self::refusal_status( $result->get_error_code(), $offer_id ) );
		}

		self::leave( ! empty( $result['new'] ) ? 'claimed' : 'claimed-again' );
	}

	/**
	 * The outcome a refused claim leaves with, worded by the reason (1.123.58, SPA-16): the answer of
	 * `may_claim_reason()` for the person and the offer as they stand now, when it is about the offer
	 * (`closed`, `off`, `test`, `partners`, `claimed`, `empty`, `unshared`), else the store's own
	 * status. An answer about the person (`nobody`, `kind`) stays the one refusal.
	 *
	 * @param string $code     A WP_Error code from `WPCPM_Sponsor_Claims::claim()`.
	 * @param int    $offer_id The offer.
	 * @return string A key of `messages()`.
	 */
	private static function refusal_status( $code, $offer_id ) {
		if ( 'wpcpm_claim_empty' === (string) $code ) {
			return 'tool-empty';
		}

		if ( 'wpcpm_claim_refused' !== (string) $code ) {
			return self::status_for( $code );
		}

		$offer = WPCPM_Sponsor_Offers::read( (int) $offer_id );

		if ( null === $offer ) {
			return 'claim-refused';
		}

		$why = self::may_claim_reason( wp_get_current_user(), $offer );

		return in_array( $why, array( 'closed', 'off', 'test', 'partners', 'claimed', 'empty', 'unshared' ), true ) ? 'tool-' . $why : 'claim-refused';
	}

	/**
	 * Report a problem with a claimed code.
	 */
	public static function handle_problem() {
		$offer_id = WPCPM_Request::posted_id( 'wpcpm_offer' );
		check_admin_referer( self::ACTION_PROBLEM . '_' . $offer_id );

		if ( ! is_user_logged_in() ) {
			self::leave( 'problem-refused' );
		}

		$result = WPCPM_Sponsor_Claims::report_problem( $offer_id, wp_get_current_user() );

		if ( is_wp_error( $result ) ) {
			self::leave( self::status_for( $result->get_error_code() ) );
		}

		self::leave( 'problem-sent' );
	}

	/**
	 * Turn one of WPCPM_Sponsor_Claims's WP_Error codes into a key of messages().
	 *
	 * @param string $code A WP_Error code from WPCPM_Sponsor_Claims.
	 * @return string A key of messages().
	 */
	private static function status_for( $code ) {
		$map = array(
			'wpcpm_claim_refused'   => 'claim-refused',
			'wpcpm_claim_empty'     => 'tool-empty',
			'wpcpm_claim_busy'      => 'claim-busy',
			'wpcpm_problem_refused' => 'problem-refused',
			'wpcpm_problem_limit'   => 'problem-limit',
		);

		return isset( $map[ (string) $code ] ) ? $map[ (string) $code ] : 'claim-failed';
	}

	/**
	 * Flash on the viewer's own channel and go back where they came from, at the section.
	 * The referer, because three pages draw this section and the form does not say which; a
	 * missing one lands on the front page, and wp_safe_redirect() refuses a foreign host.
	 *
	 * @param string $status A key of messages().
	 */
	private static function leave( $status ) {
		WPCPM_Flash::set( self::FLASH, array( 'status' => sanitize_key( (string) $status ) ) );

		$back = wp_get_referer();
		$url  = is_string( $back ) && '' !== $back ? $back : home_url( '/' );

		wp_safe_redirect( $url . '#' . self::ANCHOR );
		exit;
	}
}
