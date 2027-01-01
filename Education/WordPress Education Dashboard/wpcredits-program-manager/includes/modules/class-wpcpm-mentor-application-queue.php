<?php
/**
 * Mentors module - the Waiting for review tab and its decisions (1.122.31).
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Where an Administrator reads a mentor application and decides it (design of 16 October 2026,
 * sections 5 to 7): the Mentors screen's Waiting for review tab, in six views, each row whole, and the
 * decisions under it; then, under the views, the rows recently decided as spam or declined, which
 * no view lists, so a genuine application the checks filed as spam, or a declined applicant who
 * appeals, can still be reached (the sponsor queue's "Recently decided", its S5 review's lesson).
 *
 * **The decisions** are the Status choices the program used in Airtable, under their own names:
 *
 * - Select: to `selected`, the selection email goes, with the mentors' course invitation link;
 *   offered on a lapsed row and on a declined one too, for the applicant who appeals (section 5).
 * - Ask for more information: to `info`, the request goes; the row stays in the queue, dated.
 * - Second opinion: to `second`, no email; the note is for a colleague, and needed.
 * - Decline: to `declined`, the decline email goes; the note stays on the site.
 * - Mark as spam: to `spam`, nothing is sent.
 * - Withdraw, on a selected row whose applicant wrote that they are not continuing: to `lapsed`,
 *   nothing is sent; the note says why, and is needed.
 * - Put back in the queue, on a spam row: to `new`; a row that was never acknowledged (one the
 *   form's checks filed as spam, or one past the day's limit on acknowledgements) is sent the
 *   acknowledgement then, once, with the link that confirms the address, and one acknowledged
 *   before, marked as spam by mistake, is sent nothing.
 * - Make active mentor, on a selected row while Make mentors from applications is on
 *   (1.122.33): the applicant is made a mentor through the step the daily check takes
 *   (`WPCPM_Mentor_Activation::activate()`), by who pressed and with the note, and the Mentor Status
 *   Checker's Slack message names them; the row moves to `active`, listed under Made a mentor.
 * - Write the Airtable row again, on a row there whose Mentors row is still to be written
 *   (1.122.33): the row is written as the activation writes it (`retry_airtable()`). Once the site
 *   keeps the mentors' record no row is owed, and the press is not drawn.
 * - Send the acknowledgement, on an open row whose acknowledgement never went (1.122.33): it goes
 *   now, once, with the link that confirms the address, and the row stays where it is.
 * - Send the confirmation link again (1.123.77), on an open row that was acknowledged and whose
 *   address is not confirmed: drawn first on the row and carried by the notice of a decision refused
 *   for the unconfirmed address; the same sender and signed link, counted against the day's limit on
 *   acknowledgements, recorded in the history, under the application's lock.
 *
 * Beside them, and no decision: **Add to the list**, at a language the applicant typed that the forms do not offer. One
 * press puts it on the list of every form, whatever state the application is in, which stays as it is
 * (`WPCPM_Spoken_Languages`).
 *
 * While the students' and mentors' record is frozen for the move, Make active mentor and Write
 * the Airtable row again make nothing (`mapp-frozen`): the note typed with the first is kept for its
 * box until the freeze has ended (`keep_frozen()`, `kept_note()`). Once the site keeps the record,
 * the activation's notices say the mentor's record is made, and nothing of an Airtable row.
 *
 * Ask for more information and Decline refuse an address nobody has confirmed through the
 * acknowledgement's link, as the institution approval does; Approve takes it, with a warning
 * (1.123.174). Approve refuses while no course invitation link is set. The email goes before the state moves: a send that fails leaves the row as
 * it was. Every decision is a press by an Administrator, the capability asked first and then the
 * nonce keyed to the decision and the row, and is written to the row's history with who and when.
 *
 * **Made a mentor** lists the mentors made from applications, each with its account, what became of the
 * invitation since the activation (`invitation_line()`), read from the email queue, the mail log and
 * the account's stamp and never from before the activation, and what became of its Mentors row in
 * Airtable. The activation's own sentence for an outcome that made no mentor, and the retry's, are
 * carried beside the outcome and printed as its notice (`notices()`).
 */
final class WPCPM_Mentor_Application_Queue {

	/** The decisions, one action apiece, so a nonce from one form cannot press another. */
	const ACTION_SELECT      = 'wpcpm_mapp_select';
	const ACTION_INFO        = 'wpcpm_mapp_info';
	const ACTION_SECOND      = 'wpcpm_mapp_second';
	const ACTION_DECLINE     = 'wpcpm_mapp_decline';
	const ACTION_SPAM        = 'wpcpm_mapp_spam';
	const ACTION_WITHDRAW    = 'wpcpm_mapp_withdraw';
	const ACTION_REOPEN      = 'wpcpm_mapp_reopen';
	const ACTION_COMPLETE    = 'wpcpm_mapp_complete';
	const ACTION_AIRTABLE    = 'wpcpm_mapp_airtable';
	const ACTION_ACKNOWLEDGE = 'wpcpm_mapp_acknowledge';
	const ACTION_RESEND      = 'wpcpm_mapp_resend';
	const ACTION_LANGUAGE    = 'wpcpm_mapp_language';

	/** The field naming the application a decision is posted for. */
	const FIELD_APPLICATION = 'wpcpm_mapp_app';

	/** The field the three emailing decisions post the state the row was drawn in. */
	const FIELD_DRAWN = 'wpcpm_drawn_state';

	/** The field a decision's note is posted in. */
	const FIELD_NOTE = 'wpcpm_mapp_note';

	/** The form name a refused note's typing is kept under, with the row's ID (`WPCPM_Typed_Text::box_form()`). */
	const TYPED = 'mapp-note';

	/** A needed note: long enough to be a sentence, short enough to read. */
	const MIN_NOTE = 10;
	const MAX_NOTE = 2000;

	/** The three emails the decisions send, named for the mail log. */
	const MAIL_SELECTED = 'mentor-selected';
	const MAIL_INFO     = 'mentor-more-information';
	const MAIL_DECLINED = 'mentor-declined';

	/** The query argument the tab's views travel in. */
	const VIEW_ARG = 'mapp_view';

	/** The query argument the Find by reference field is sent in. */
	const FIND_ARG = 'mapp_ref';

	/** The ID of the region that answers the field, which the field's form lands on. */
	const FOUND_ANCHOR = 'wpcpm-mapp-found';

	/**
	 * Most rows a view draws, and Recently decided under it: the first in the list's own order, the
	 * oldest first in the views of applications still open, whose turn it is, and in Made a mentor and
	 * Recently decided the order each gives (`render()`, `render_decided()`).
	 */
	const QUEUE_MAX = 50;

	/** The flash channel the Mentors screen reads its outcomes from. */
	const FLASH = 'mentors_admin';

	/**
	 * The flash channel a press's own sentence for its notice travels on, tagged with the outcome it
	 * was worded for (1.122.33): the activation's for an outcome that made no mentor, and the retry's.
	 */
	const FLASH_MESSAGE = 'mentors_admin_mapp';

	/** The mentor invitation's id, which the mail log keeps every one under. */
	const MAIL_INVITE = 'invite-mentor';

	/**
	 * The IDs the view listed, oldest first, as the press found them (`begin()`), so an outcome can
	 * land on the row after the one decided when that row has left the view (`landing()`).
	 *
	 * @var int[]
	 */
	private static $order = array();

	/**
	 * Hooks: the ten decisions, for a signed-in Administrator alone (`admin_post_`, never `nopriv`).
	 */
	public static function init() {
		foreach ( self::decisions() as $action => $method ) {
			add_action( 'admin_post_' . $action, array( __CLASS__, $method ) );
		}
	}

	/**
	 * Each decision's action and its handler.
	 *
	 * @return array<string, string>
	 */
	public static function decisions() {
		return array(
			self::ACTION_SELECT      => 'handle_select',
			self::ACTION_INFO        => 'handle_info',
			self::ACTION_SECOND      => 'handle_second',
			self::ACTION_DECLINE     => 'handle_decline',
			self::ACTION_SPAM        => 'handle_spam',
			self::ACTION_WITHDRAW    => 'handle_withdraw',
			self::ACTION_REOPEN      => 'handle_reopen',
			self::ACTION_COMPLETE    => 'handle_complete',
			self::ACTION_AIRTABLE    => 'handle_airtable',
			self::ACTION_ACKNOWLEDGE => 'handle_acknowledge',
			self::ACTION_RESEND      => 'handle_resend',
			self::ACTION_LANGUAGE    => 'handle_language',
		);
	}

	/**
	 * The states a row is decided in and listed under Recently decided for, until retention deletes
	 * it: filed as spam, and declined.
	 *
	 * @return string[]
	 */
	public static function decided_states() {
		return WPCPM_Mentor_Application::decided_states();
	}

	/**
	 * The tab's six views, slug => the states each lists and its label, in the bar's order: the
	 * queue itself, the two kinds of row in it a person may look for, then the three the queue has let
	 * go of, the selected ones waiting for the course, the ones made mentors (1.122.33) and the lapsed
	 * ones.
	 *
	 * @return array<string, array{states: string[], label: string}>
	 */
	public static function views() {
		return array(
			'waiting'  => array(
				'states' => WPCPM_Mentor_Application::open_states(),
				'label'  => __( 'Needs you', 'wpcredits-program-manager' ),
			),
			'info'     => array(
				'states' => array( WPCPM_Mentor_Application::STATE_INFO ),
				'label'  => __( 'Asked for more information', 'wpcredits-program-manager' ),
			),
			'second'   => array(
				'states' => array( WPCPM_Mentor_Application::STATE_SECOND ),
				'label'  => __( 'Second opinion', 'wpcredits-program-manager' ),
			),
			'selected' => array(
				'states' => array( WPCPM_Mentor_Application::STATE_SELECTED ),
				'label'  => __( 'Course pending', 'wpcredits-program-manager' ),
			),
			'active'   => array(
				'states' => array( WPCPM_Mentor_Application::STATE_ACTIVE ),
				'label'  => __( 'Made a mentor', 'wpcredits-program-manager' ),
			),
			'lapsed'   => array(
				'states' => array( WPCPM_Mentor_Application::STATE_LAPSED ),
				'label'  => __( 'Closed', 'wpcredits-program-manager' ),
			),
		);
	}

	/**
	 * The view the request names, or the queue.
	 *
	 * @return string A key of `views()`.
	 */
	public static function current_view() {
		$view = WPCPM_Request::key( self::VIEW_ARG );

		return isset( self::views()[ $view ] ) ? $view : 'waiting';
	}

	/**
	 * The tab's address at one view.
	 *
	 * @param string $view A key of `views()`.
	 * @return string
	 */
	public static function view_url( $view = 'waiting' ) {
		return WPCPM_Admin_Redirects::mentors( 'queue', 'waiting' === $view ? array() : array( self::VIEW_ARG => (string) $view ) );
	}

	/**
	 * The states the Find by reference field draws an application from: every state the tab lists an
	 * application under, in any view, Made a mentor and Recently decided included, and none but a state the
	 * application class knows, so a row with no state, or one the tab does not know, is never found.
	 * Not an application filed as spam: the field says nothing of it, so the sentence it gets is the one
	 * a reference nobody has gets, and its row stays where Recently decided lists it.
	 *
	 * @return string[]
	 */
	private static function findable_states() {
		return array_values( array_diff( WPCPM_Mentor_Application::states(), array( WPCPM_Mentor_Application::STATE_SPAM ) ) );
	}

	/**
	 * The application a reference names, when it is in a state the field draws (`findable_states()`).
	 *
	 * @param string $reference A reference such as `MAPP-2026-0007`.
	 * @return WP_Post|null
	 */
	private static function found( $reference ) {
		$post = WPCPM_Mentor_Application::by_reference( $reference );

		if ( $post instanceof WP_Post && class_exists( 'WPCPM_People_Move' ) && WPCPM_People_Move::is_dormant( (int) $post->ID ) ) {
			return null;
		}

		return $post instanceof WP_Post && in_array( WPCPM_Mentor_Application::state_of( $post ), self::findable_states(), true ) ? $post : null;
	}

	/**
	 * The rows of a list without the one the Find by reference field drew above the views, so the page
	 * holds its ID once.
	 *
	 * @param WP_Post[]    $rows  A list's rows.
	 * @param WP_Post|null $found The application the field drew, or null.
	 * @return WP_Post[]
	 */
	private static function without( array $rows, $found ) {
		if ( ! $found instanceof WP_Post ) {
			return $rows;
		}

		return array_values(
			array_filter(
				$rows,
				static function ( $post ) use ( $found ) {
					return (int) $post->ID !== (int) $found->ID;
				}
			)
		);
	}

	/*
	 * The decisions
	 * --------------------------------------------------------------------
	 */

	/**
	 * What every decision does first: the capability, then the nonce keyed to the decision and the
	 * row, then the row, which must be an application in a state the decision takes.
	 *
	 * @param string   $action The decision.
	 * @param string[] $states The states it takes a row from.
	 * @return WP_Post
	 */
	private static function begin( $action, array $states ) {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		$post_id = WPCPM_Request::posted_id( self::FIELD_APPLICATION );

		check_admin_referer( $action . '_' . $post_id );

		$post = WPCPM_Mentor_Application::application( $post_id );

		if ( null === $post || ( class_exists( 'WPCPM_People_Move' ) && WPCPM_People_Move::is_dormant( $post_id ) ) ) {
			self::leave( 'mapp-unknown' );
		}

		self::$order = self::listed_ids( self::posted_view() );

		if ( ! in_array( WPCPM_Mentor_Application::state_of( $post ), $states, true ) ) {
			self::leave( 'mapp-state' );
		}

		return $post;
	}

	/**
	 * The note posted with a decision, cleaned, or a refusal that gives the typing back: one the
	 * cleaner would take words from, one longer than the box holds, and, where the note is needed,
	 * one shorter than a sentence.
	 *
	 * @param WP_Post $post   The row.
	 * @param string  $key    The decision's own box (`select`, `info`, `second`, `decline`,
	 *                        `withdraw`, `complete`).
	 * @param bool    $needed Whether the decision needs a note.
	 * @return string
	 */
	private static function note( WP_Post $post, $key, $needed ) {
		$form  = WPCPM_Typed_Text::box_form( self::TYPED, (int) $post->ID );
		$typed = WPCPM_Request::posted_raw( self::FIELD_NOTE );

		// What an earlier refusal of a box kept is stale once a form of this row is posted again.
		WPCPM_Typed_Text::forget( $form );

		$refused = self::note_refusal( (string) $typed, (bool) $needed );

		if ( '' !== $refused ) {
			WPCPM_Typed_Text::keep_box( $form, $key, $typed, self::MAX_NOTE );
			self::leave( $refused, '', (int) $post->ID, $key );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- begin() checked the nonce before any handler reads this.
		return isset( $_POST[ self::FIELD_NOTE ] ) && is_scalar( $_POST[ self::FIELD_NOTE ] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST[ self::FIELD_NOTE ] ) ) ) : '';
	}

	/**
	 * Why a note is refused, for a decision on one application or on several.
	 *
	 * @param string $typed  The note as typed, unslashed.
	 * @param bool   $needed Whether the decision needs one.
	 * @return string A key of `messages()`; '' for a note that can be kept.
	 */
	public static function note_refusal( string $typed, bool $needed ): string {
		if ( WPCPM_Typed_Text::cleaner_loses( $typed, 'lines' ) ) {
			return 'mapp-note-loss';
		}

		if ( WPCPM_Typed_Text::box_length( $typed ) > self::MAX_NOTE ) {
			return 'mapp-note-long';
		}

		return $needed && WPCPM_Typed_Text::box_length( $typed ) < self::MIN_NOTE ? 'mapp-note-short' : '';
	}

	/**
	 * The applicant's address: refused when the row holds none.
	 *
	 * @param WP_Post $post The row.
	 * @return string
	 */
	private static function address( WP_Post $post ) {
		$email = WPCPM_Mentor_Application::email_of( $post );

		if ( '' === $email ) {
			self::leave( 'mapp-no-email' );
		}

		return $email;
	}

	/**
	 * The applicant's address for Ask for more information and Decline: refused while nobody has confirmed it
	 * through the acknowledgement's link, or when the row holds none.
	 *
	 * @param WP_Post $post The row.
	 * @return string
	 */
	private static function confirmed_address( WP_Post $post ) {
		$email = self::address( $post );

		if ( ! WPCPM_Mentor_Application::is_confirmed( (int) $post->ID ) ) {
			self::leave( 'mapp-unconfirmed' );
		}

		return $email;
	}

	/**
	 * Email the applicant under one id, with their name, the reference and what the email adds, and
	 * the program's Reply-To; and say whether it went. It never redirects, so a press may call it
	 * inside the application's lock (`locked()`).
	 *
	 * @param WP_Post $post  The row.
	 * @param string  $email Where it goes.
	 * @param string  $id    The email's id.
	 * @param array   $more  What this email adds to the name and the reference.
	 * @return bool Whether the email was handed off.
	 */
	private static function send_mail( WP_Post $post, $email, $id, array $more = array() ) {
		$values = array_merge(
			array(
				'site_name'      => WPCPM_Mail::site_name(),
				'applicant_name' => WPCPM_Mentor_Application::name_of( $post ),
				'reference'      => WPCPM_Mentor_Application::reference_of( $post ),
			),
			$more
		);

		$build = static function () use ( $id, $values ) {
			return WPCPM_Mail_Templates::mail( $id, $values, array( 'headers' => WPCPM_Mentor_Application_Form::reply_headers() ) );
		};

		return WPCPM_Mail::send_to( $email, $id, $build );
	}

	/**
	 * Select: the selection email with the mentors' course invitation link, and the row waits for the
	 * course. From the queue, from a lapsed row whose applicant turned up again, and from a declined
	 * row whose applicant appealed (design, section 5: "a note and Select on the same row").
	 *
	 * The mail and the write run under the application's lock (`locked()`), with the state read again
	 * there: a row another press decided meanwhile answers `mapp-decided`, and nothing is sent.
	 */
	public static function handle_select() {
		$post  = self::begin( self::ACTION_SELECT, self::select_states() );
		$link  = trim( (string) WPCPM_Settings::get_value( 'mentor_course_link', '' ) );
		$title = trim( (string) WPCPM_Settings::get_value( 'checker_course_title', '' ) );

		if ( '' === $link ) {
			self::leave( 'mapp-no-course-link' );
		}

		$note = self::note( $post, 'select', false );
		// Confirmed or not (1.123.174): who approves somebody whose address nobody has confirmed was told so, over the button
		// and at the question, and knows the address is theirs.
		$email = self::address( $post );

		self::locked(
			$post,
			static function ( WP_Post $row ) use ( $email, $link, $title, $note ) {
				if ( self::moved( $row ) || ! in_array( WPCPM_Mentor_Application::state_of( $row ), self::select_states(), true ) ) {
					return self::decided( $row );
				}

				$sent = self::send_mail(
					$row,
					$email,
					self::MAIL_SELECTED,
					array(
						// The template's course name is optional but shares its sentence with the required link, so a
						// title an Administrator blanked is the default title, as the template's example has it, never
						// a hole before the link.
						'course_name'     => '' !== $title ? $title : 'WordPress Credits Mentor\'s Course',
						'course_link'     => $link,
						'program_contact' => WPCPM_Mail_Templates::program_contact(),
					)
				);

				if ( ! $sent ) {
					return 'mapp-not-sent';
				}

				WPCPM_Mentor_Application::decide( (int) $row->ID, WPCPM_Mentor_Application::STATE_SELECTED, WPCPM_Mentor_Application::EVENT_SELECTED, get_current_user_id(), $note );

				return 'mapp-selected';
			}
		);
	}

	/**
	 * Ask for more information: the request goes, and the row stays in the queue, dated. Under the
	 * application's lock, as Select and Decline are (`locked()`).
	 */
	public static function handle_info() {
		$post  = self::begin( self::ACTION_INFO, WPCPM_Mentor_Application::open_states() );
		$note  = self::note( $post, 'info', false );
		$email = self::confirmed_address( $post );

		self::locked(
			$post,
			static function ( WP_Post $row ) use ( $email, $note ) {
				if ( self::moved( $row ) || ! in_array( WPCPM_Mentor_Application::state_of( $row ), WPCPM_Mentor_Application::open_states(), true ) ) {
					return self::decided( $row );
				}

				if ( ! self::send_mail( $row, $email, self::MAIL_INFO ) ) {
					return 'mapp-not-sent';
				}

				WPCPM_Mentor_Application::decide( (int) $row->ID, WPCPM_Mentor_Application::STATE_INFO, WPCPM_Mentor_Application::EVENT_INFO, get_current_user_id(), $note );

				return 'mapp-info';
			}
		);
	}

	/**
	 * Second opinion: the row is marked for a colleague and stays in the queue. Nothing is sent, so the
	 * address needs no confirming; the note is what the colleague reads, so it is needed.
	 */
	public static function handle_second() {
		$post = self::begin( self::ACTION_SECOND, WPCPM_Mentor_Application::open_states() );
		$note = self::note( $post, 'second', true );

		WPCPM_Mentor_Application::decide( (int) $post->ID, WPCPM_Mentor_Application::STATE_SECOND, WPCPM_Mentor_Application::EVENT_SECOND, get_current_user_id(), $note );

		self::leave( 'mapp-second' );
	}

	/**
	 * Decline: the decline email goes, and the row closes. The note stays on the site and is never sent.
	 * Under the application's lock, as Select and Ask for more information are (`locked()`).
	 */
	public static function handle_decline() {
		$post  = self::begin( self::ACTION_DECLINE, WPCPM_Mentor_Application::open_states() );
		$note  = self::note( $post, 'decline', false );
		$email = self::confirmed_address( $post );

		self::locked(
			$post,
			static function ( WP_Post $row ) use ( $email, $note ) {
				if ( self::moved( $row ) || ! in_array( WPCPM_Mentor_Application::state_of( $row ), WPCPM_Mentor_Application::open_states(), true ) ) {
					return self::decided( $row );
				}

				if ( ! self::send_mail( $row, $email, self::MAIL_DECLINED ) ) {
					return 'mapp-not-sent';
				}

				WPCPM_Mentor_Application::decide( (int) $row->ID, WPCPM_Mentor_Application::STATE_DECLINED, WPCPM_Mentor_Application::EVENT_DECLINED, get_current_user_id(), $note );

				return 'mapp-declined';
			}
		);
	}

	/**
	 * Mark as spam: the row closes and nothing is sent, since the address on it is forged or somebody
	 * else's.
	 */
	public static function handle_spam() {
		$post = self::begin( self::ACTION_SPAM, WPCPM_Mentor_Application::open_states() );

		WPCPM_Mentor_Application::decide( (int) $post->ID, WPCPM_Mentor_Application::STATE_SPAM, WPCPM_Mentor_Application::EVENT_SPAM, get_current_user_id() );

		self::leave( 'mapp-spam' );
	}

	/**
	 * Withdraw: a selected applicant wrote that they are not continuing, so the row lapses now, with
	 * the note saying so, and nothing is sent, as Airtable's Dropped out sent nothing.
	 *
	 * Under the application's lock (`locked()`), as the activation and the lapse clock work: a row
	 * that an activation filed active meanwhile stays active, since one filed Lapsed under a mentor
	 * would never have its Airtable row written again, and a row another request holds is left.
	 */
	public static function handle_withdraw() {
		$post = self::begin( self::ACTION_WITHDRAW, array( WPCPM_Mentor_Application::STATE_SELECTED ) );
		$note = self::note( $post, 'withdraw', true );

		self::locked(
			$post,
			static function ( WP_Post $row ) use ( $note ) {
				if ( WPCPM_Mentor_Application::STATE_SELECTED !== WPCPM_Mentor_Application::state_of( $row ) ) {
					return 'mapp-state';
				}

				WPCPM_Mentor_Application::decide( (int) $row->ID, WPCPM_Mentor_Application::STATE_LAPSED, WPCPM_Mentor_Application::EVENT_WITHDRAWN, get_current_user_id(), $note );

				return 'mapp-withdrawn';
			}
		);
	}

	/**
	 * Whether the row, read under the lock, is in another state than the one the form was drawn in:
	 * somebody decided it in between, so an email would follow another one. A form that posts no
	 * state is not asked.
	 *
	 * @param WP_Post $row The row, read under the lock.
	 * @return bool
	 */
	private static function moved( WP_Post $row ) {
		$drawn = WPCPM_Request::posted_key( self::FIELD_DRAWN, '' );

		return '' !== $drawn && WPCPM_Mentor_Application::state_of( $row ) !== $drawn;
	}

	/**
	 * The answer for a press that finds, under the lock, the row no longer in a state it is offered
	 * from: who decided it, what, and when, in the history's own words. Nothing was sent.
	 *
	 * @param WP_Post $row The row, read under the lock.
	 * @return array{0: string, 1: string} `mapp-decided` and its sentence.
	 */
	private static function decided( WP_Post $row ) {
		$skipped = array(
			WPCPM_Mentor_Application::EVENT_SUBMITTED,
			WPCPM_Mentor_Application::EVENT_CONFIRMED,
			WPCPM_Mentor_Application::EVENT_ACKNOWLEDGED,
			WPCPM_Mentor_Application::EVENT_LINK_RESENT,
			WPCPM_Mentor_Application::EVENT_INVITE_UNQUEUED,
			WPCPM_Mentor_Application::EVENT_REMINDED,
			WPCPM_Mentor_Application::EVENT_REMINDED_CLOSING,
			WPCPM_Mentor_Application::EVENT_LANGUAGE,
		);
		$last    = null;

		foreach ( WPCPM_Mentor_Application::events( (int) $row->ID ) as $event ) {
			if ( ! in_array( $event['event'], $skipped, true ) ) {
				$last = $event;
			}
		}

		$words = self::event_words();
		$by    = is_array( $last ) && $last['actor'] > 0 ? get_userdata( $last['actor'] ) : null;
		$name  = $by instanceof WP_User ? $by->display_name : __( 'An Administrator', 'wpcredits-program-manager' );
		$state = WPCPM_Mentor_Application::state_of( $row );
		$state = WPCPM_Mentor_Application::STATE_LAPSED === $state ? $words[ WPCPM_Mentor_Application::EVENT_LAPSED ] : $state;
		$what  = is_array( $last ) ? ( isset( $words[ $last['event'] ] ) ? $words[ $last['event'] ] : $last['event'] ) : $state;
		$when  = is_array( $last ) ? wp_date( get_option( 'date_format', 'F j, Y' ) . ' ' . get_option( 'time_format', 'g:i a' ), $last['at'] ) : '';

		if ( '' === $when ) {
			// A row with no history to read: the state it is in, with no date.
			return array(
				'mapp-decided',
				sprintf(
					/* translators: 1: the application's reference, 2: its state. */
					__( '%1$s is already %2$s. Nothing was sent.', 'wpcredits-program-manager' ),
					WPCPM_Mentor_Application::reference_of( $row ),
					$what
				),
			);
		}

		return array( 'mapp-decided', sprintf( self::messages()['mapp-decided'][1], $name, $what, $when ) );
	}

	/**
	 * Do a press's work under the application's lock (`WPCPM_Mentor_Application::lock_name()`,
	 * through `WPCPM_Lock`), the one the activation, its retry, settling and the lapse clock take, so
	 * one of them at a time works on the row (1.122.33). Once the lock is held, the row's meta is
	 * dropped from this request's copy, so the work reads the row as it stands; the work answers the
	 * outcome. Another request holding the lock is `mapp-busy`, with that sentence carried and
	 * nothing done. The outcome is left with once the lock is let go, never inside the `try`: the
	 * redirect ends the request, and `exit` runs no `finally`.
	 *
	 * @param WP_Post  $post The row.
	 * @param callable $work Given the row, answers a key of `messages()`, or that key and the
	 *                       press's own sentence for it.
	 */
	private static function locked( WP_Post $post, callable $work ) {
		$lock  = WPCPM_Mentor_Application::lock_name( (int) $post->ID );
		$token = WPCPM_Lock::take( $lock, WPCPM_Mentor_Application::LOCK_TTL );

		if ( '' === $token ) {
			self::leave( 'mapp-busy', __( 'Another request is working on this application at this moment, so nothing was done.', 'wpcredits-program-manager' ) );
		}

		try {
			WPCPM_Mentor_Application::forget_cached( (int) $post->ID );

			$answer = call_user_func( $work, $post );
		} finally {
			WPCPM_Lock::release( $lock, $token );
		}

		if ( is_array( $answer ) ) {
			self::leave( (string) $answer[0], isset( $answer[1] ) ? (string) $answer[1] : '' );
		}

		self::leave( (string) $answer );
	}

	/**
	 * Put back in the queue: a row filed as spam is `new` again, for a person to decide. One that was
	 * never acknowledged, which the form's checks filed or which came past the day's limit on
	 * acknowledgements, is sent the acknowledgement now, through the form's own sender, so its
	 * applicant has the link that confirms the address; it goes once, since the history then says it
	 * went. One acknowledged before, marked as spam by mistake, is sent nothing, and so is one with no
	 * address. A send that fails leaves the row as it was.
	 */
	public static function handle_reopen() {
		$post = self::begin( self::ACTION_REOPEN, array( WPCPM_Mentor_Application::STATE_SPAM ) );
		$send = ! self::acknowledged( $post ) && '' !== WPCPM_Mentor_Application::email_of( $post );

		if ( $send && ! WPCPM_Mentor_Application_Form::mail_applicant( (int) $post->ID ) ) {
			self::leave( 'mapp-not-sent' );
		}

		WPCPM_Mentor_Application::decide( (int) $post->ID, WPCPM_Mentor_Application::STATE_NEW, $send ? WPCPM_Mentor_Application::EVENT_REOPENED_ACKNOWLEDGED : WPCPM_Mentor_Application::EVENT_REOPENED, get_current_user_id() );

		self::leave( $send ? 'mapp-reopened-sent' : 'mapp-reopened' );
	}

	/**
	 * Make active mentor: an Administrator who knows the applicant finished the mentors' course
	 * makes them a mentor now, through the step the daily check takes when the course shows on the
	 * profile (design, section 6), by who pressed and with the note. The step refuses while Make
	 * mentors from applications is off; the press is not offered then. The Mentor Status Checker's
	 * Slack message, which the step told, is sent at once. For an outcome that made no mentor, the
	 * step's own sentence is carried beside the outcome for the notice.
	 */
	public static function handle_complete() {
		$post = self::begin( self::ACTION_COMPLETE, array( WPCPM_Mentor_Application::STATE_SELECTED ) );

		// While the record is frozen for the move nobody is made a mentor, and the note typed is kept for
		// its box until the press can be made again; with none typed, the freeze's line keeps no promise.
		if ( self::frozen() ) {
			self::leave( 'mapp-frozen', self::keep_frozen( $post, 'complete' ) ? '' : WPCPM_People_Freeze::card_line() );
		}

		$note = self::note( $post, 'complete', false );
		$came = self::complete( (int) $post->ID, get_current_user_id(), $note );

		if ( $came['made'] ) {
			WPCPM_Mentor_Checker_Slack::flush();
		}

		self::leave( $came['status'], $came['message'] );
	}

	/**
	 * Make one selected applicant a mentor, for a press of Make active mentor on one application or on several
	 * (`WPCPM_Mentor_Applications_Bulk`). The caller has checked who presses and that the record takes changes, and sends
	 * the Slack message once it is done.
	 *
	 * @param int    $id    The application.
	 * @param int    $actor The Administrator.
	 * @param string $note  What they wrote, cleaned, or ''.
	 * @return array{status: string, message: string, made: bool} `status`: a key of `messages()`; `message`: the step's own
	 *                      sentence for it, '' for the key's; `made`: whether a mentor was made.
	 */
	public static function complete( $id, $actor, $note ) {
		$answer  = WPCPM_Mentor_Activation::activate( (int) $id, (int) $actor, (string) $note );
		$answer  = is_array( $answer ) ? $answer : array();
		$outcome = isset( $answer['outcome'] ) ? (string) $answer['outcome'] : '';

		if ( 'activated' === $outcome ) {
			return array(
				'status'  => self::activated_status( $answer ),
				'message' => '',
				'made'    => true,
			);
		}

		$statuses = array(
			'already'        => 'mapp-already',
			'already-mentor' => 'mapp-already-mentor',
			'off'            => 'mapp-off',
			'busy'           => 'mapp-busy',
			'no-account'     => 'mapp-no-account',
			'not-selected'   => 'mapp-state',
			'frozen'         => 'mapp-frozen',
		);

		return array(
			'status'  => isset( $statuses[ $outcome ] ) ? $statuses[ $outcome ] : 'mapp-unknown',
			'message' => isset( $answer['message'] ) ? (string) $answer['message'] : '',
			'made'    => false,
		);
	}

	/**
	 * Keep the note a press refused under the freeze posted, as it was typed, for its box, until the freeze's until
	 * time and a day more (`WPCPM_People_Freeze::kept_for()`), drawn at every drawing while the record is frozen and
	 * let go at the first one after (`kept_note()`). What an earlier refusal kept is stale once the row's form is
	 * posted again, as `note()` has it.
	 *
	 * @param WP_Post $post The row.
	 * @param string  $key  The decision's box.
	 * @return bool Whether a note was kept: false for a box left empty, or one that is not text.
	 */
	private static function keep_frozen( WP_Post $post, $key ) {
		$form  = WPCPM_Typed_Text::box_form( self::TYPED, (int) $post->ID );
		$typed = (string) WPCPM_Request::posted_raw( self::FIELD_NOTE );

		WPCPM_Typed_Text::forget( $form );

		if ( '' === trim( $typed ) || ! mb_check_encoding( $typed, 'UTF-8' ) ) {
			return false;
		}

		WPCPM_Typed_Text::keep( $form, array( $key => $typed ), array( $key => WPCPM_Typed_Text::typed_room( $typed, self::MAX_NOTE ) ), WPCPM_People_Freeze::kept_for( WPCPM_Typed_Text::KEPT_FOR ) );

		return true;
	}

	/**
	 * What a refused press kept for a row's box: while the record is frozen, the note a press refused under the freeze
	 * kept, read and left, so every drawing gives it back (and no other box takes it); otherwise what
	 * `WPCPM_Typed_Text::kept_box()` hands back once, the freeze's note among it at the first drawing after the freeze.
	 *
	 * @param string $form The row's form, as `WPCPM_Typed_Text::box_form()` names it.
	 * @param string $key  The decision's box.
	 * @return string|null
	 */
	private static function kept_note( $form, $key ) {
		if ( self::frozen() ) {
			$entry = WPCPM_Typed_Text::peek_kept( $form );

			if ( $entry['lasting'] ) {
				return isset( $entry['typed'][ $key ] ) && is_string( $entry['typed'][ $key ] ) ? $entry['typed'][ $key ] : null;
			}
		}

		return WPCPM_Typed_Text::kept_box( $form, $key );
	}

	/**
	 * Whether the students' and mentors' record is frozen for the move. Asked only while the freeze is loaded.
	 *
	 * @return bool
	 */
	private static function frozen() {
		return class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds();
	}

	/**
	 * Whether the site keeps the students' and mentors' record (`WPCPM_People::on_site()`).
	 *
	 * @return bool
	 */
	private static function on_site() {
		return class_exists( 'WPCPM_People' ) && WPCPM_People::on_site();
	}

	/**
	 * The notice an activation that made a mentor leaves, by what became of the invitation and of the
	 * Airtable row: sent, to an account made or to one that was there and was linked, held because
	 * the account was linked by its WordPress.org username alone (ruling R5), held because another
	 * account also answered for the applicant (ruling P9b), not queued because the queue was busy, or not
	 * sent, as an Administrator's account is never sent one; and the row written or refused.
	 *
	 * @param array $answer What `WPCPM_Mentor_Activation::activate()` answered.
	 * @return string A key of `messages()`.
	 */
	private static function activated_status( array $answer ) {
		$held    = isset( $answer['held'] ) ? (string) $answer['held'] : '';
		$refused = isset( $answer['airtable'] ) && 'refused' === $answer['airtable'];

		if ( in_array( $held, array( 'login', 'record' ), true ) ) {
			$status = 'mapp-activated-' . $held;
		} elseif ( ! empty( $answer['unqueued'] ) ) {
			$status = 'mapp-activated-busy';
		} elseif ( isset( $answer['invited'] ) && false === $answer['invited'] ) {
			$status = 'mapp-activated-admin';
		} elseif ( ! empty( $answer['linked'] ) ) {
			$status = 'mapp-activated-linked';
		} else {
			$status = 'mapp-activated';
		}

		return $refused ? $status . '-refused' : $status;
	}

	/**
	 * Write the Airtable row again: for an activated application whose Mentors row Airtable refused,
	 * or whose write a request that died never finished, by who pressed (design, section 7). No note
	 * and no question: the write searches the table by the address before it creates anything, so a
	 * second press makes no second row. The step's own sentence is carried beside the outcome for the
	 * notice, since a row with nothing more to write may be one whose account is gone.
	 */
	public static function handle_airtable() {
		$post = self::begin( self::ACTION_AIRTABLE, array( WPCPM_Mentor_Application::STATE_ACTIVE ) );

		// Nothing typed here: under the freeze, the freeze's line. Once the site keeps the record, no row is owed.
		if ( self::frozen() ) {
			self::leave( 'mapp-frozen', WPCPM_People_Freeze::card_line() );
		}

		if ( self::on_site() ) {
			self::leave( 'mapp-airtable-not-needed' );
		}

		$answer = WPCPM_Mentor_Activation::retry_airtable( (int) $post->ID, get_current_user_id() );
		$answer = is_array( $answer ) ? $answer : array();

		$statuses = array(
			'written'    => 'mapp-airtable-written',
			'refused'    => 'mapp-airtable-refused',
			'not-needed' => 'mapp-airtable-not-needed',
			'gone'       => 'mapp-airtable-gone',
			'busy'       => 'mapp-busy',
			'not-active' => 'mapp-state',
			'frozen'     => 'mapp-frozen',
		);
		$outcome  = isset( $answer['outcome'] ) ? (string) $answer['outcome'] : '';

		self::leave( isset( $statuses[ $outcome ] ) ? $statuses[ $outcome ] : 'mapp-unknown', isset( $answer['message'] ) ? (string) $answer['message'] : '' );
	}

	/**
	 * Send the acknowledgement: an open row whose acknowledgement never went, past the day's limit on
	 * acknowledgements or after a hand-off the mail layer refused, is sent it now, through the form's
	 * own sender, with the link that confirms the address, and stays where it is. It goes once, since
	 * the history then says it went, and it does not count against the form's daily limit, as Put back
	 * in the queue's does not. A row acknowledged before, or with no address, is sent nothing; a send
	 * that fails leaves the row as it was.
	 *
	 * The send is made under the application's lock (`locked()`), with the row read again there, so
	 * two presses at one moment send it once: the second finds the lock held, or, once it is let go,
	 * the acknowledgement in the history.
	 */
	public static function handle_acknowledge() {
		$post = self::begin( self::ACTION_ACKNOWLEDGE, WPCPM_Mentor_Application::open_states() );

		if ( self::acknowledged( $post ) ) {
			self::leave( 'mapp-state' );
		}

		if ( '' === WPCPM_Mentor_Application::email_of( $post ) ) {
			self::leave( 'mapp-no-email' );
		}

		self::locked(
			$post,
			static function ( WP_Post $row ) {
				if ( ! in_array( WPCPM_Mentor_Application::state_of( $row ), WPCPM_Mentor_Application::open_states(), true ) || self::acknowledged( $row ) ) {
					return 'mapp-state';
				}

				if ( ! WPCPM_Mentor_Application_Form::mail_applicant( (int) $row->ID ) ) {
					return 'mapp-not-sent';
				}

				WPCPM_Mentor_Application::add_event( (int) $row->ID, WPCPM_Mentor_Application::EVENT_ACKNOWLEDGED, get_current_user_id() );

				return 'mapp-acknowledged';
			}
		);
	}

	/**
	 * Send the confirmation link again: the acknowledgement goes once more, through the form's own
	 * sender, to an open row that was acknowledged and whose address is still not confirmed. The link
	 * is the same signed one (`verify_url()` signs the application), so the first email's keeps working.
	 * It counts against an allowance of its own, `WPCPM_Form_Guard::MANAGER_MAIL_PER_DAY` a day under
	 * the form's key with `-manager` added, and never against the form's or the address's, so a day
	 * the form's allowance is spent still lets an Administrator send the link. It is recorded in
	 * the history with who pressed. A confirmed address, a missing one and a row not offered the press
	 * are refused with nothing sent.
	 *
	 * The send is made under the application's lock (`locked()`), with the row read again there, so
	 * two presses at one moment send it once, and an address confirmed meanwhile is sent nothing.
	 */
	public static function handle_resend() {
		$post = self::begin( self::ACTION_RESEND, WPCPM_Mentor_Application::open_states() );

		if ( WPCPM_Mentor_Application::is_confirmed( (int) $post->ID ) ) {
			self::leave( 'mapp-confirmed' );
		}

		if ( '' === WPCPM_Mentor_Application::email_of( $post ) ) {
			self::leave( 'mapp-no-email' );
		}

		self::locked(
			$post,
			static function ( WP_Post $row ) {
				if ( WPCPM_Mentor_Application::is_confirmed( (int) $row->ID ) ) {
					return 'mapp-confirmed';
				}

				if ( ! self::can_resend( $row ) ) {
					return 'mapp-state';
				}

				if ( ! WPCPM_Form_Guard::claim_mail( WPCPM_Form_Guard::manager_key( WPCPM_Mentor_Application_Form::MAIL_KEY ), WPCPM_Form_Guard::MANAGER_MAIL_PER_DAY ) ) {
					return 'mapp-mail-limit';
				}

				if ( ! WPCPM_Mentor_Application_Form::mail_applicant( (int) $row->ID ) ) {
					return 'mapp-not-sent';
				}

				WPCPM_Mentor_Application::add_event( (int) $row->ID, WPCPM_Mentor_Application::EVENT_LINK_RESENT, get_current_user_id() );

				return 'mapp-link-sent';
			}
		);
	}

	/**
	 * Add a language the applicant typed to the list of every form, from any state. The application and its state stay as
	 * they are, and its history says who added which.
	 */
	public static function handle_language() {
		$post                   = self::begin( self::ACTION_LANGUAGE, WPCPM_Mentor_Application::states() );
		$fields                 = WPCPM_Mentor_Application::fields_of( $post );
		list( $outcome, $name ) = WPCPM_Spoken_Languages::add_from( isset( $fields['languages'] ) ? $fields['languages'] : array() );

		if ( 'added' === $outcome ) {
			WPCPM_Mentor_Application::add_event( (int) $post->ID, WPCPM_Mentor_Application::EVENT_LANGUAGE, get_current_user_id(), $name );
		}

		self::leave( 'mapp-lang-' . $outcome );
	}

	/**
	 * Whether Send the confirmation link again is offered for a row: open, acknowledged, its address
	 * not confirmed, and an address to send to.
	 *
	 * @param WP_Post $post The row.
	 * @return bool
	 */
	private static function can_resend( WP_Post $post ) {
		return in_array( WPCPM_Mentor_Application::state_of( $post ), WPCPM_Mentor_Application::open_states(), true )
			&& self::acknowledged( $post )
			&& ! WPCPM_Mentor_Application::is_confirmed( (int) $post->ID )
			&& '' !== WPCPM_Mentor_Application::email_of( $post );
	}

	/**
	 * What the notice of a refused decision adds under its sentence: for `mapp-unconfirmed`, the form
	 * that sends the confirmation link again for the application the press stored with it, while that
	 * application is still one the press is offered for; '' for any other outcome or application.
	 *
	 * @param string $status The outcome being printed.
	 * @return string HTML, escaped.
	 */
	public static function notice_extra( $status ) {
		if ( 'mapp-unconfirmed' !== (string) $status || ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			return '';
		}

		$carried = WPCPM_Flash::take( self::FLASH_MESSAGE );
		$post    = is_array( $carried ) && isset( $carried['id'] ) ? WPCPM_Mentor_Application::application( (int) $carried['id'] ) : null;

		if ( ! $post instanceof WP_Post || ! self::can_resend( $post ) ) {
			return '';
		}

		ob_start();
		self::render_form( $post, self::current_view(), self::resend_args( $post ) );

		return (string) ob_get_clean();
	}

	/**
	 * The press's form, as the row and the notice draw it.
	 *
	 * @param WP_Post $post The row.
	 * @return array The arguments of `render_form()`.
	 */
	private static function resend_args( WP_Post $post ) {
		$name = WPCPM_Mentor_Application::name_of( $post );
		$name = '' !== $name ? $name : WPCPM_Mentor_Application::reference_of( $post );

		return array(
			'action'  => self::ACTION_RESEND,
			'label'   => __( 'Send the confirmation link again', 'wpcredits-program-manager' ),
			'confirm' => sprintf(
				/* translators: %s: the applicant's name. */
				__( 'Send %s the acknowledgement again, with the link that confirms the address?', 'wpcredits-program-manager' ),
				$name
			),
		);
	}

	/**
	 * What the signals say kept the acknowledgement from going, most telling first: the mail layer
	 * refusing it, the day's limit on acknowledgements, and the form's checks filing the row as spam
	 * (the honeypot, the dwell token).
	 *
	 * @param WP_Post $post The row.
	 * @return string[] Signals, none when nothing kept it.
	 */
	private static function withheld( WP_Post $post ) {
		return array_values(
			array_intersect(
				array(
					WPCPM_Mentor_Application_Form::SIGNAL_MAIL_FAILED,
					WPCPM_Mentor_Application_Form::SIGNAL_MAIL_CEILING,
					WPCPM_Mentor_Application_Form::SIGNAL_HONEYPOT,
					WPCPM_Mentor_Application_Form::SIGNAL_DWELL,
				),
				WPCPM_Mentor_Application::signals_of( $post )
			)
		);
	}

	/**
	 * Whether the applicant was sent the acknowledgement, with the link that confirms the address:
	 * every row but one the form's checks filed as spam, one past the day's limit on acknowledgements
	 * or one whose hand-off the mail layer refused, until Put back in the queue or Send the
	 * acknowledgement sends it.
	 *
	 * @param WP_Post $post The row.
	 * @return bool
	 */
	private static function acknowledged( WP_Post $post ) {
		if ( array() === self::withheld( $post ) ) {
			return true;
		}

		return 0 < WPCPM_Mentor_Application::last_at( (int) $post->ID, WPCPM_Mentor_Application::EVENT_REOPENED_ACKNOWLEDGED )
			|| 0 < WPCPM_Mentor_Application::last_at( (int) $post->ID, WPCPM_Mentor_Application::EVENT_ACKNOWLEDGED );
	}

	/**
	 * What the mark says of a row whose acknowledgement never went: the cause the signals give, then
	 * what it means for the applicant and for the decisions.
	 *
	 * @param WP_Post $post The row.
	 * @return string
	 */
	private static function unacknowledged_sentence( WP_Post $post ) {
		$withheld = self::withheld( $post );
		$cause    = isset( $withheld[0] ) ? $withheld[0] : '';

		if ( WPCPM_Mentor_Application_Form::SIGNAL_MAIL_FAILED === $cause ) {
			$because = __( 'The acknowledgement was not sent, because the email could not be handed off.', 'wpcredits-program-manager' );
		} elseif ( WPCPM_Mentor_Application_Form::SIGNAL_MAIL_CEILING === $cause ) {
			$because = __( 'The acknowledgement was not sent, because the day\'s limit on acknowledgements had been reached.', 'wpcredits-program-manager' );
		} else {
			$because = __( 'The acknowledgement was not sent, because the form\'s checks filed the application as spam.', 'wpcredits-program-manager' );
		}

		return $because . ' ' . __( 'The applicant has no link to confirm the address with, so Ask for more information and Decline wait. Send the acknowledgement sends it now, once; for an application filed as spam, Put back in the queue does.', 'wpcredits-program-manager' );
	}

	/**
	 * What an Administrator is told before approving somebody whose address nobody has confirmed: the email goes there.
	 *
	 * @param WP_Post $post The row.
	 * @return string
	 */
	public static function unconfirmed_warning( WP_Post $post ): string {
		// One brought over from Airtable was never written to by this site either, and holds no sign of it.
		$imported = class_exists( 'WPCPM_People_Move' ) && '' !== (string) get_post_meta( (int) $post->ID, WPCPM_People_Move::META_IMPORTED, true );

		$why = self::acknowledged( $post ) && ! $imported
			? __( 'They have not opened the link that confirms their email address.', 'wpcredits-program-manager' )
			: __( 'They were never sent the link that confirms their email address.', 'wpcredits-program-manager' );

		return $why . ' ' . __( 'Approve them only if you know that the address is theirs.', 'wpcredits-program-manager' );
	}

	/**
	 * The states Approve takes a row from: the four open ones, lapsed and declined.
	 *
	 * @return string[]
	 */
	private static function select_states() {
		return array_merge( WPCPM_Mentor_Application::open_states(), array( WPCPM_Mentor_Application::STATE_LAPSED, WPCPM_Mentor_Application::STATE_DECLINED ) );
	}

	/**
	 * The view a press was made on: the one it posted, or the queue.
	 *
	 * @return string A key of `views()`.
	 */
	private static function posted_view() {
		$view = WPCPM_Request::posted_key( self::VIEW_ARG, 'waiting' );

		return isset( self::views()[ $view ] ) ? $view : 'waiting';
	}

	/**
	 * The IDs a view lists, in the order it draws them.
	 *
	 * @param string $view A key of `views()`.
	 * @return int[]
	 */
	private static function listed_ids( $view ) {
		$rows = 'active' === $view
			? WPCPM_Mentor_Activation::activated_posts( self::QUEUE_MAX )
			: WPCPM_Mentor_Application::listed( self::views()[ $view ]['states'], self::QUEUE_MAX );

		return array_values(
			array_map(
				static function ( $post ) {
					return (int) $post->ID;
				},
				(array) $rows
			)
		);
	}

	/**
	 * The row an outcome lands on: the one decided while the view still lists it, else the next row
	 * the view listed when the press began and still lists, else none (the view's top).
	 *
	 * @param int    $id   The application the press was for.
	 * @param string $view The view it was made on.
	 * @return int The row's ID, or 0.
	 */
	private static function landing( $id, $view ) {
		$at = array_search( $id, self::$order, true );

		if ( false === $at && null === WPCPM_Mentor_Application::application( $id ) ) {
			return 0;
		}

		$states = self::views()[ $view ]['states'];
		$ahead  = false === $at ? array( $id ) : array_merge( array( $id ), array_slice( self::$order, $at + 1 ) );

		foreach ( $ahead as $candidate ) {
			$row = WPCPM_Mentor_Application::application( $candidate );

			if ( $row instanceof WP_Post && in_array( WPCPM_Mentor_Application::state_of( $row ), $states, true ) ) {
				return (int) $candidate;
			}
		}

		return 0;
	}

	/**
	 * Back to the tab with a one-shot outcome, at the view the press was made on and the row it
	 * concerns, and with what names the applicant (the name and the reference, which `notices()` puts
	 * before the outcome's sentence) and, where the step pressed worded its own sentence for the
	 * outcome, that sentence, all tagged with the outcome. Every press writes the second channel, so a
	 * sentence a redirect nobody followed left behind is never printed under a later press.
	 *
	 * @param string $status  A key of `messages()`.
	 * @param string $message The step's own sentence for it, or ''.
	 * @param int    $land    The row to land on, or 0 for the row decided while the view lists it,
	 *                        else the next one it lists, else the view's top.
	 * @param string $box     The decision's note box that was refused, or ''.
	 */
	private static function leave( $status, $message = '', $land = 0, $box = '' ) {
		$view    = self::posted_view();
		$message = trim( (string) $message );
		$id      = WPCPM_Request::posted_id( self::FIELD_APPLICATION );
		$post    = $id > 0 ? WPCPM_Mentor_Application::application( $id ) : null;
		$dormant = $post instanceof WP_Post && class_exists( 'WPCPM_People_Move' ) && WPCPM_People_Move::is_dormant( $id );
		$post    = $dormant ? null : $post;
		$land    = $land > 0 ? (int) $land : ( $id > 0 && ! $dormant ? self::landing( $id, $view ) : 0 );
		$detail  = array(
			'status'  => (string) $status,
			'message' => $message,
		);

		if ( $post instanceof WP_Post ) {
			$name                = WPCPM_Mentor_Application::name_of( $post );
			$detail['who']       = '' !== $name ? $name : __( '(no name)', 'wpcredits-program-manager' );
			$detail['reference'] = WPCPM_Mentor_Application::reference_of( $post );
			$detail['id']        = (int) $post->ID;
			$detail['box']       = (string) $box;
		}

		WPCPM_Flash::set( self::FLASH, $status );
		WPCPM_Flash::set( self::FLASH_MESSAGE, $detail );

		// A press made on the Administrator Dashboard goes back to the page it was made on, which has no such anchors.
		$tab = self::view_url( $view );
		$to  = WPCPM_Return::url( $tab );

		wp_safe_redirect( $to . ( $land > 0 && $to === $tab ? '#wpcpm-mentor-application-' . $land : '' ) );
		exit;
	}

	/**
	 * The sentence a refused note is marked with at its box, when the last press was a refusal of
	 * this row's box of this decision, or ''. Read from what the press carried, which is the notice's
	 * too (`notices()`), and which `WPCPM_Flash::take()` hands to both.
	 *
	 * @param WP_Post $post The row.
	 * @param string  $key  The decision's box.
	 * @return string
	 */
	private static function refusal( WP_Post $post, $key ) {
		$carried = WPCPM_Flash::take( self::FLASH_MESSAGE );

		if ( ! is_array( $carried ) || ! isset( $carried['id'], $carried['box'], $carried['status'] ) || (int) $carried['id'] !== (int) $post->ID || (string) $carried['box'] !== $key ) {
			return '';
		}

		$messages = self::messages();

		return isset( $messages[ (string) $carried['status'] ] ) ? (string) $messages[ (string) $carried['status'] ][1] : '';
	}

	/**
	 * The notices the tab prints: `messages()`, with the sentence the last press carried for its
	 * outcome in place of that outcome's own, which the activation and the retry word themselves.
	 *
	 * Called where the notice is printed and nowhere else, since what was carried is one-shot: the
	 * Mentors screen's Waiting for review tab, which takes the outcome itself. It is taken whatever
	 * the outcome printed, and only the outcome it was carried for reads it, so it never surfaces
	 * under a later press. `messages()` stays a plain map anything may read (the S5 review's lesson).
	 *
	 * @return array<string, array{0: string, 1: string}> Status => notice class and sentence.
	 */
	public static function notices() {
		$messages = self::messages();
		$carried  = WPCPM_Flash::take( self::FLASH_MESSAGE );

		if ( is_array( $carried ) && isset( $carried['status'], $messages[ (string) $carried['status'] ] ) ) {
			$status = (string) $carried['status'];

			if ( isset( $carried['message'] ) && '' !== trim( (string) $carried['message'] ) ) {
				$messages[ $status ][1] = (string) $carried['message'];
			}

			// Every outcome names the applicant and the reference before what was done.
			if ( isset( $carried['who'], $carried['reference'] ) && '' !== (string) $carried['reference'] ) {
				$messages[ $status ][1] = sprintf(
					/* translators: 1: the applicant's name, 2: the application's reference, such as MAPP-2026-0007, 3: what was done, the outcome's own sentence. */
					__( '%1$s (%2$s): %3$s', 'wpcredits-program-manager' ),
					(string) $carried['who'],
					(string) $carried['reference'],
					$messages[ $status ][1]
				);
			}
		}

		return $messages;
	}

	/**
	 * What each press can leave, in the Administrator's words.
	 *
	 * @return array<string, array{0: string, 1: string}> Status => notice class and sentence.
	 */
	public static function messages() {
		$messages = array_merge( self::decision_messages(), self::activation_messages() );

		// Worded by the freeze where it is printed, in the reader's own time, and only while the record is frozen: a
		// notice of a press refused under the freeze is not drawn once the freeze is lifted.
		if ( self::frozen() ) {
			$messages['mapp-frozen'] = array( 'error', WPCPM_People_Freeze::sentence() );
		}

		return $messages;
	}

	/**
	 * What Make active mentor, Write the Airtable row again and Send the acknowledgement can
	 * leave (1.122.33). An activation that made a mentor says whether the account was made or linked
	 * and what became of the invitation, sent, held for a person to confirm the account (rulings R5
	 * and P9b), not queued because the queue was busy, or not sent to an Administrator, then of the
	 * Airtable row; an outcome that made none prints the activation's own sentence where the press
	 * carried it (`notices()`), and these where it did not.
	 *
	 * @return array<string, array{0: string, 1: string}> Status => notice class and sentence.
	 */
	private static function activation_messages() {
		// Once the site keeps the mentors' record an activation writes no Airtable row: its notices say the record is made.
		$site    = self::on_site();
		$written = $site ? __( 'The mentor\'s record is made.', 'wpcredits-program-manager' ) : __( 'The Airtable row is written.', 'wpcredits-program-manager' );
		$refused = __( 'Airtable refused the row, so Write the Airtable row again waits on it under Made a mentor.', 'wpcredits-program-manager' );
		$login   = __( 'The applicant is a mentor now, but the invitation with the welcome is held: the account was linked by WordPress.org username alone. Confirm it is the same person, then press Send invite or Resend invite for them under Mentors.', 'wpcredits-program-manager' );
		$record  = __( 'The applicant is a mentor now, but the invitation with the welcome is held: another account also answered for the applicant. Confirm which account is the person\'s, then press Send invite or Resend invite for them under Mentors.', 'wpcredits-program-manager' );
		$busy    = __( 'The applicant is a mentor now, but the invitation with the welcome could not be queued: the queue was busy. Press Send invite or Resend invite for them under Mentors.', 'wpcredits-program-manager' );
		$admin   = __( 'The applicant is a mentor now. No invitation was sent: the account is an Administrator\'s, which signs in already.', 'wpcredits-program-manager' );

		return array(
			'mapp-activated'                => array( 'success', $site ? __( 'The applicant is a mentor now: their account is made, their record is made, and the invitation with the welcome is on its way.', 'wpcredits-program-manager' ) : __( 'The applicant is a mentor now: their account is made, the Airtable row written, and the invitation with the welcome is on its way.', 'wpcredits-program-manager' ) ),
			'mapp-activated-refused'        => array( 'warning', __( 'The applicant is a mentor now: their account is made and the invitation with the welcome is on its way.', 'wpcredits-program-manager' ) . ' ' . $refused ),
			'mapp-activated-linked'         => array( 'success', $site ? __( 'The applicant is a mentor now: their existing account is linked, their record is made, and the invitation with the welcome is on its way.', 'wpcredits-program-manager' ) : __( 'The applicant is a mentor now: their existing account is linked, the Airtable row written, and the invitation with the welcome is on its way.', 'wpcredits-program-manager' ) ),
			'mapp-activated-linked-refused' => array( 'warning', __( 'The applicant is a mentor now: their existing account is linked and the invitation with the welcome is on its way.', 'wpcredits-program-manager' ) . ' ' . $refused ),
			'mapp-activated-login'          => array( 'warning', $login . ' ' . $written ),
			'mapp-activated-login-refused'  => array( 'warning', $login . ' ' . $refused ),
			'mapp-activated-record'         => array( 'warning', $record . ' ' . $written ),
			'mapp-activated-record-refused' => array( 'warning', $record . ' ' . $refused ),
			'mapp-activated-admin'          => array( 'success', $admin . ' ' . $written ),
			'mapp-activated-admin-refused'  => array( 'warning', $admin . ' ' . $refused ),
			'mapp-activated-busy'           => array( 'warning', $busy . ' ' . $written ),
			'mapp-activated-busy-refused'   => array( 'warning', $busy . ' ' . $refused ),
			'mapp-already'                  => array( 'warning', __( 'That application was made a mentor already. Nothing was changed.', 'wpcredits-program-manager' ) ),
			'mapp-already-mentor'           => array( 'success', $site ? __( 'That applicant is a mentor on this site already: the application is filed under Made a mentor with a note, and nothing was sent or changed.', 'wpcredits-program-manager' ) : __( 'That applicant is a mentor on this site already: the application is filed under Made a mentor with a note, and nothing was sent or written to Airtable.', 'wpcredits-program-manager' ) ),
			'mapp-off'                      => array( 'error', __( 'Nothing was done: Make mentors from applications is off, in Settings under Mentor applications.', 'wpcredits-program-manager' ) ),
			'mapp-busy'                     => array( 'warning', __( 'Another request is making that applicant a mentor at this moment. Reload the page in a minute to see where it got to.', 'wpcredits-program-manager' ) ),
			'mapp-no-account'               => array( 'error', __( 'The account could not be made, so the application waits under Course pending, with the reason on it.', 'wpcredits-program-manager' ) ),
			'mapp-airtable-written'         => array( 'success', __( 'The Airtable row is written, and the mentor\'s account holds its record.', 'wpcredits-program-manager' ) ),
			'mapp-airtable-refused'         => array( 'error', __( 'Airtable refused the row again. The reason is on the application; nothing else changed.', 'wpcredits-program-manager' ) ),
			'mapp-airtable-not-needed'      => array( 'success', $site ? __( 'There is nothing to write: the mentor\'s record is on the site already.', 'wpcredits-program-manager' ) : __( 'Nothing was written: the mentor\'s account holds its Airtable record already.', 'wpcredits-program-manager' ) ),
			'mapp-airtable-gone'            => array( 'warning', __( 'The account made for this mentor no longer exists; nothing more is written for it.', 'wpcredits-program-manager' ) ),
			'mapp-acknowledged'             => array( 'success', __( 'The acknowledgement is sent, with the link that confirms the address. The application stays where it was.', 'wpcredits-program-manager' ) ),
		);
	}

	/**
	 * What the seven decisions of the queue itself can leave (1.122.31), and the refusals every press
	 * shares.
	 *
	 * @return array<string, array{0: string, 1: string}> Status => notice class and sentence.
	 */
	private static function decision_messages() {
		return array(
			'mapp-selected'       => array( 'success', __( 'The applicant is approved, and the email with the link to the mentors\' course is sent. The application waits for the course under Course pending.', 'wpcredits-program-manager' ) ),
			'mapp-info'           => array( 'success', __( 'The request for more information is sent. The application stays under Needs you; record what comes back in the note of the decision you take next.', 'wpcredits-program-manager' ) ),
			'mapp-second'         => array( 'success', __( 'The application is marked for a second opinion, with your note for a colleague. Nothing was sent to the applicant.', 'wpcredits-program-manager' ) ),
			'mapp-declined'       => array( 'success', __( 'The application is declined, and the decline email is sent. Your note stays on this site.', 'wpcredits-program-manager' ) ),
			'mapp-spam'           => array( 'success', __( 'The application is marked as spam. Nothing was sent to the address on it.', 'wpcredits-program-manager' ) ),
			'mapp-withdrawn'      => array( 'success', __( 'The application is withdrawn and listed under Closed, with your note. Nothing was sent to the applicant, and Approve is offered there if they come back.', 'wpcredits-program-manager' ) ),
			'mapp-reopened'       => array( 'success', __( 'The application is back under Needs you. Nothing was sent to the address on it.', 'wpcredits-program-manager' ) ),
			'mapp-link-sent'      => array( 'success', __( 'Sent: the acknowledgement went again, with the link that confirms the address.', 'wpcredits-program-manager' ) ),
			'mapp-confirmed'      => array( 'warning', __( 'The address is already confirmed, so nothing was sent.', 'wpcredits-program-manager' ) ),
			'mapp-mail-limit'     => array(
				'error',
				sprintf(
					/* translators: %d: how many times a day Administrators, between them, can send the confirmation link again. */
					__( 'Nothing was sent. Administrators can send the confirmation link again %d times a day between them, and today\'s are used. Try again tomorrow.', 'wpcredits-program-manager' ),
					WPCPM_Form_Guard::MANAGER_MAIL_PER_DAY
				),
			),
			'mapp-reopened-sent'  => array( 'success', __( 'The application is back under Needs you, and the acknowledgement it never had is sent, with the link that confirms the address.', 'wpcredits-program-manager' ) ),
			/* translators: 1: the Administrator's display name, 2: the decision as the history prints it, such as "selected", 3: the date and time in the site's formats. */
			'mapp-decided'        => array( 'warning', __( '%1$s already decided this application: %2$s, on %3$s. Nothing was sent.', 'wpcredits-program-manager' ) ),
			'mapp-unknown'        => array( 'error', __( 'There is no mentor application with that ID.', 'wpcredits-program-manager' ) ),
			'mapp-state'          => array( 'error', __( 'That application is not in a state this decision applies to. Reload the page to see where it got to.', 'wpcredits-program-manager' ) ),
			'mapp-unconfirmed'    => array( 'error', __( 'Nothing was sent. They have not opened the link that confirms their email address, and Ask for more information and Decline wait until they do. If you know that the address is theirs, you can approve them. If they never open the link, press Mark as spam: nothing is sent to anyone.', 'wpcredits-program-manager' ) ),
			'mapp-no-email'       => array( 'error', __( 'Nothing was sent. That application holds no address an email can go to.', 'wpcredits-program-manager' ) ),
			'mapp-no-course-link' => array( 'error', __( 'Nothing was sent. The email to an approved applicant gives the link to the mentors\' course, and none is set. Add it in Settings, under Mentor applications, then approve the applicant again.', 'wpcredits-program-manager' ) ),
			'mapp-not-sent'       => array( 'error', __( 'The email could not be handed off, so the application was left as it was. The Email log, under Emails on the Administrator Dashboard, says what happened to it.', 'wpcredits-program-manager' ) ),
			/* translators: %s: the least length of a note, in characters. */
			'mapp-note-short'     => array( 'error', sprintf( __( 'Nothing was done. This decision needs a note of at least %s characters, for whoever reads the application next.', 'wpcredits-program-manager' ), number_format_i18n( self::MIN_NOTE ) ) ),
			/* translators: %s: the longest note allowed, in characters. */
			'mapp-note-long'      => array( 'error', sprintf( __( 'Nothing was done. The note is longer than %s characters: shorten it and press again.', 'wpcredits-program-manager' ), number_format_i18n( self::MAX_NOTE ) ) ),
			'mapp-note-loss'      => array( 'error', WPCPM_Typed_Text::loss_message( __( 'Note', 'wpcredits-program-manager' ), 'save' ) ),
			'mapp-lang-added'     => array( 'success', WPCPM_Spoken_Languages::said( 'added' ) ),
			'mapp-lang-listed'    => array( 'warning', WPCPM_Spoken_Languages::said( 'listed' ) ),
			'mapp-lang-refused'   => array( 'error', WPCPM_Spoken_Languages::said( 'refused' ) ),
			'mapp-lang-failed'    => array( 'error', WPCPM_Spoken_Languages::said( 'failed' ) ),
			'mapp-lang-unknown'   => array( 'error', WPCPM_Spoken_Languages::said( 'unknown' ) ),
		);
	}

	/*
	 * The tab
	 * --------------------------------------------------------------------
	 */

	/**
	 * The Waiting for review tab: the views with their counts, then the view's rows, oldest first,
	 * each whole with the decisions its state allows. The capability is asked here as well as by the
	 * screen: every answer a stranger typed is printed below.
	 *
	 * Made a mentor draws the activation's own list (`WPCPM_Mentor_Activation::activated_posts()`), every
	 * row still waiting for its Mentors row first, then the most recently made mentors, read one past
	 * the rows it draws so it can say when it was cut. The list may settle a row as it reads it, a
	 * row whose account was linked meanwhile or is gone, under that row's lock and only for such a
	 * row (ruling R1).
	 */
	public static function render() {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			return;
		}

		$view  = self::current_view();
		$views = self::views();
		$total = WPCPM_Mentor_Application::count_listed( $views[ $view ]['states'] );

		if ( 'active' === $view ) {
			$rows = WPCPM_Mentor_Activation::activated_posts( self::QUEUE_MAX + 1 );
			$cut  = count( $rows ) > self::QUEUE_MAX;
			$rows = array_slice( $rows, 0, self::QUEUE_MAX );
		} else {
			$rows = WPCPM_Mentor_Application::listed( $views[ $view ]['states'], self::QUEUE_MAX );
			$cut  = count( $rows ) < $total;
		}

		echo '<div class="wpcpm-card" id="wpcpm-mentor-applications">';
		printf( '<h2>%1$s <span class="wpcpm-count">%2$s</span></h2>', esc_html__( 'Mentor applications', 'wpcredits-program-manager' ), esc_html( number_format_i18n( WPCPM_Mentor_Application::waiting_count() ) ) );
		// The sentence, then the help link to the job in the guide, which a site with no guide leaves out.
		$help = WPCPM_Guide_Jobs::link( 'mentor-application', __( 'Mentor applications', 'wpcredits-program-manager' ) );
		echo '<p class="description">' . esc_html__( 'People who applied to mentor through the form on the site, oldest first. Approve sends the link to the mentors\' course; Ask for more information and Decline send their emails; Second opinion, Mark as spam and Withdraw send nothing. Ask for more information and Decline wait until the applicant has confirmed the address. Make active mentor, or the daily check finding the course on the profile, makes an approved applicant a mentor once Make mentors from applications is on.', 'wpcredits-program-manager' ) . ( '' === $help ? '' : ' ' . $help ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in esc_html__() and WPCPM_Guide_Jobs::link().

		$found = self::render_find( $view );

		echo '<ul class="subsubsub">';

		$links = array();

		foreach ( $views as $slug => $about ) {
			$links[] = sprintf(
				'<li class="%1$s"><a href="%2$s"%3$s>%4$s <span class="count">(%5$s)</span></a>',
				esc_attr( $slug ),
				esc_url( self::view_url( $slug ) ),
				$slug === $view ? ' class="current" aria-current="page"' : '',
				esc_html( $about['label'] ),
				esc_html( number_format_i18n( WPCPM_Mentor_Application::count_listed( $about['states'] ) ) )
			);
		}

		echo implode( ' |</li>', $links ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Each link is built escaped above.
		echo '</ul><div class="clear"></div>';

		if ( empty( $rows ) ) {
			echo '<p>' . esc_html__( 'Nothing here. New applications appear under Needs you.', 'wpcredits-program-manager' ) . '</p>';
			self::render_decided( $view, $found );
			echo '</div>';

			return;
		}

		if ( $cut && 'active' === $view ) {
			printf(
				'<p class="description">%s</p>',
				esc_html(
					sprintf(
						self::on_site()
							/* translators: 1: how many rows are drawn, 2: how many there are. */
							? __( 'Showing %1$s of %2$s, the most recently made mentors first.', 'wpcredits-program-manager' )
							/* translators: 1: how many rows are drawn, 2: how many there are. */
							: __( 'Showing %1$s of %2$s: those still waiting for their Airtable row first, then the most recently made mentors.', 'wpcredits-program-manager' ),
						number_format_i18n( count( $rows ) ),
						number_format_i18n( $total )
					)
				)
			);
		} elseif ( $cut ) {
			printf(
				'<p class="description">%s</p>',
				esc_html(
					sprintf(
						/* translators: 1: how many rows are drawn, 2: how many there are. */
						__( 'Showing the oldest %1$s of %2$s. As these are decided, the next take their place.', 'wpcredits-program-manager' ),
						number_format_i18n( count( $rows ) ),
						number_format_i18n( $total )
					)
				)
			);
		}

		// The row the field found is drawn once, above the views, where the page lands on it, and the list is
		// drawn only when a row remains.
		$listed = self::without( $rows, $found );

		if ( array() !== $listed ) {
			echo '<ol class="wpcpm-queue">';

			foreach ( $listed as $post ) {
				self::render_row( $post, $view );
			}

			echo '</ol>';
		}

		self::render_decided( $view, $found );

		echo '</div>';
	}

	/**
	 * The Find by reference field and, under it, what it found.
	 *
	 * A GET form that changes nothing, so it carries no nonce: the reference typed in it is cleaned
	 * and looked up (`WPCPM_Mentor_Application::by_reference()`), and the application is drawn here
	 * whole, with its decisions, whatever its age or the view it is listed under, when the tab lists it
	 * in any view (`findable_states()`: every state but spam); the form lands on this region, which
	 * holds the row and its anchor, and the lists below skip the row so the page holds its ID once.
	 * Otherwise one neutral sentence says no application was found for the reference, the same for a
	 * reference nobody has and for one filed as spam, and nothing of an application is drawn. Only
	 * `render()`'s capability check lets it be drawn at all.
	 *
	 * @param string $view The view the tab is drawn in, which the form keeps and a decision comes back to.
	 * @return WP_Post|null The application drawn, or null.
	 */
	private static function render_find( $view ) {
		$reference = trim( WPCPM_Request::text( self::FIND_ARG ) );

		printf( '<form method="get" action="#%s" class="wpcpm-mapp-find">', esc_attr( self::FOUND_ANCHOR ) );
		echo '<input type="hidden" name="page" value="' . esc_attr( WPCPM_Admin_Redirects::PAGE_MENTORS ) . '" /><input type="hidden" name="tab" value="queue" />';

		// The view Needs you is the default, as `view_url()` has it, and needs no field.
		if ( 'waiting' !== $view ) {
			printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::VIEW_ARG ), esc_attr( $view ) );
		}

		printf(
			'<label for="wpcpm-mapp-ref">%1$s</label> <input type="search" id="wpcpm-mapp-ref" name="%2$s" value="%3$s" /> <button type="submit" class="button">%4$s</button>',
			esc_html__( 'Find by reference', 'wpcredits-program-manager' ),
			esc_attr( self::FIND_ARG ),
			esc_attr( $reference ),
			esc_html__( 'Find', 'wpcredits-program-manager' )
		);
		echo '</form>';

		if ( '' === $reference ) {
			return null;
		}

		$post = self::found( $reference );

		printf( '<div id="%s">', esc_attr( self::FOUND_ANCHOR ) );

		if ( $post instanceof WP_Post ) {
			echo '<ol class="wpcpm-queue">';
			self::render_row( $post, $view );
			echo '</ol>';
		} else {
			printf( '<p class="description">%s</p>', esc_html__( 'No application was found for that reference.', 'wpcredits-program-manager' ) );
		}

		echo '</div>';

		return $post;
	}

	/**
	 * Recently decided: the rows filed as spam or declined, newest decision first, the fifty newest,
	 * each whole with the decision its state allows. Read in one query, ordered by the decision time the
	 * row carries and bounded at one row past the fifty drawn, so the list can say when it was cut, as
	 * the sponsor screen's does. Retention takes them away in time. The row the Find by reference field drew
	 * above the views is skipped here, so the page holds its ID once.
	 *
	 * @param string       $view  The view the tab is drawn in, which a press here comes back to.
	 * @param WP_Post|null $found The application the field drew, or null.
	 */
	private static function render_decided( $view, $found = null ) {
		$rows = WPCPM_Mentor_Application::decided_posts( self::QUEUE_MAX + 1 );
		$more = count( $rows ) > self::QUEUE_MAX;
		$rows = array_slice( $rows, 0, self::QUEUE_MAX );

		echo '<section class="wpcpm-mapp-decided">';
		printf( '<h3>%s</h3>', esc_html__( 'Recently decided', 'wpcredits-program-manager' ) );

		if ( empty( $rows ) ) {
			echo '<p>' . esc_html__( 'No application has been filed as spam or declined.', 'wpcredits-program-manager' ) . '</p>';
			echo '</section>';

			return;
		}

		printf(
			'<p class="description">%s</p>',
			esc_html(
				$more
					? sprintf(
						/* translators: %s: how many rows are listed. */
						__( 'The %s most recent applications filed as spam or declined, newest first. Older ones are listed again as these are put back in the queue or deleted. Put back in the queue returns one filed as spam to Needs you, and sends the acknowledgement to one that never had it; Approve is offered on a declined one, for an applicant who appeals.', 'wpcredits-program-manager' ),
						number_format_i18n( count( $rows ) )
					)
					: __( 'The applications filed as spam and the declined ones, newest first, until they are deleted. Put back in the queue returns one filed as spam to Needs you, and sends the acknowledgement to one that never had it; Approve is offered on a declined one, for an applicant who appeals.', 'wpcredits-program-manager' )
			)
		);
		$listed = self::without( $rows, $found );

		if ( array() !== $listed ) {
			echo '<ol class="wpcpm-queue">';

			foreach ( $listed as $post ) {
				self::render_row( $post, $view );
			}

			echo '</ol>';
		}

		echo '</section>';
	}

	/**
	 * One application, whole: who and when, its marks, its answers, its history and its decisions.
	 *
	 * @param WP_Post $post The row.
	 * @param string  $view The view it is drawn in.
	 */
	private static function render_row( WP_Post $post, $view ) {
		$state  = WPCPM_Mentor_Application::state_of( $post );
		$name   = WPCPM_Mentor_Application::name_of( $post );
		$anchor = 'wpcpm-mentor-application-' . (int) $post->ID;

		printf( '<li class="wpcpm-queue-item" id="%s">', esc_attr( $anchor ) );
		printf(
			'<h3 class="wpcpm-queue-title"><span class="wpcpm-inst-name__text">%1$s</span> <span class="wpcpm-inst-muted">%2$s</span></h3>',
			esc_html( '' !== $name ? $name : __( '(no name)', 'wpcredits-program-manager' ) ),
			esc_html( WPCPM_Mentor_Application::reference_of( $post ) )
		);
		printf( '<p class="wpcpm-queue-age">%s</p>', esc_html( self::age_line( $post, $state ) ) );

		self::render_marks( $post, $state );

		if ( WPCPM_Mentor_Application::STATE_SELECTED === $state ) {
			self::render_course( $post );
		} elseif ( WPCPM_Mentor_Application::STATE_ACTIVE === $state ) {
			self::render_activation( $post );
		}

		self::render_answers( $post, $view );
		self::render_history( $post );
		self::render_decisions( $post, $state, $view );

		echo '</li>';
	}

	/**
	 * When the row arrived, or for a selected, lapsed, declined or spam row, when that happened: the
	 * decision's own day (`WPCPM_Mentor_Application::decided_at()`), never the day of the newest thing
	 * that happened to the row, which an applicant confirming the address would move. An activated
	 * row says when it was made a mentor, or filed as already a mentor (1.122.33).
	 *
	 * @param WP_Post $post  The row.
	 * @param string  $state Its state.
	 * @return string
	 */
	public static function age_line( WP_Post $post, $state ) {
		$format = (string) get_option( 'date_format', 'F j, Y' );

		if ( WPCPM_Mentor_Application::STATE_SELECTED === $state ) {
			$selected = wp_date( $format, WPCPM_Mentor_Application::last_at( (int) $post->ID, WPCPM_Mentor_Application::EVENT_SELECTED ) );
			$closes   = WPCPM_Mentor_Application::closes_at( $post );

			if ( 0 === $closes ) {
				/* translators: %s: the day the applicant was selected. */
				return sprintf( __( 'Approved on %s.', 'wpcredits-program-manager' ), $selected );
			}

			$by = WPCPM_Mentor_Application::closes_by( $post );

			if ( $by > 0 ) {
				return sprintf(
					/* translators: 1: the day the applicant was selected, 2: the day the application was to close, 3: the last day it closes on. */
					__( 'Approved on %1$s. Its time ended on %2$s. It closes by %3$s if the course has not shown by then.', 'wpcredits-program-manager' ),
					$selected,
					wp_date( $format, $closes ),
					wp_date( $format, $by )
				);
			}

			return sprintf(
				/* translators: 1: the day the applicant was selected, 2: the day the application closes. */
				__( 'Approved on %1$s. It closes on %2$s if the course has not shown by then.', 'wpcredits-program-manager' ),
				$selected,
				wp_date( $format, $closes )
			);
		}

		if ( WPCPM_Mentor_Application::STATE_ACTIVE === $state ) {
			$airtable = WPCPM_Mentor_Application::airtable_of( $post );

			if ( isset( $airtable['state'] ) && 'already' === $airtable['state'] ) {
				return sprintf(
					/* translators: %s: the day the application was filed as already a mentor. */
					__( 'Filed as already a mentor on %s.', 'wpcredits-program-manager' ),
					wp_date( $format, self::activated_time( $post ) )
				);
			}

			return sprintf(
				/* translators: %s: the day the applicant was made a mentor. */
				__( 'Made a mentor on %s.', 'wpcredits-program-manager' ),
				wp_date( $format, self::activated_time( $post ) )
			);
		}

		if ( WPCPM_Mentor_Application::STATE_LAPSED === $state ) {
			return sprintf(
				/* translators: %s: the day the application closed. */
				__( 'Closed on %s.', 'wpcredits-program-manager' ),
				wp_date( $format, WPCPM_Mentor_Application::decided_at( $post ) )
			);
		}

		if ( WPCPM_Mentor_Application::STATE_DECLINED === $state ) {
			return sprintf(
				/* translators: %s: the day the application was declined. */
				__( 'Declined on %s.', 'wpcredits-program-manager' ),
				wp_date( $format, WPCPM_Mentor_Application::decided_at( $post ) )
			);
		}

		if ( WPCPM_Mentor_Application::STATE_SPAM === $state ) {
			return sprintf(
				/* translators: %s: the day the application was filed as spam. */
				__( 'Filed as spam on %s.', 'wpcredits-program-manager' ),
				wp_date( $format, WPCPM_Mentor_Application::decided_at( $post ) )
			);
		}

		$arrived = (int) get_post_time( 'U', true, $post );

		return sprintf(
			/* translators: 1: how long the application has waited, 2: the day it arrived. */
			__( 'Waiting %1$s, since %2$s.', 'wpcredits-program-manager' ),
			human_time_diff( $arrived, time() ),
			wp_date( $format, $arrived )
		);
	}

	/**
	 * The marks a row carries: held and why, a possible duplicate, a mentor already, the address
	 * unconfirmed, and when more information was asked for. A row whose acknowledgement never went
	 * carries one mark about it, and no unconfirmed mark, whose sentence (that the applicant has not
	 * followed the link in the acknowledgement) would contradict it; a held one keeps its held mark,
	 * worded without the claim that the applicant was acknowledged.
	 *
	 * @param WP_Post $post  The row.
	 * @param string  $state Its state.
	 * @return array[] Each its key, its word and the sentence that says what it means.
	 */
	public static function marks( WP_Post $post, $state ) {
		$signals = WPCPM_Mentor_Application::signals_of( $post );
		$sent    = self::acknowledged( $post );
		$marks   = array();

		if ( WPCPM_Mentor_Application::STATE_HELD === $state ) {
			$marks[] = array(
				'held',
				__( 'held', 'wpcredits-program-manager' ),
				$sent
					? __( 'The form\'s checks held it for a person to read first. Nobody was refused, and the applicant was acknowledged.', 'wpcredits-program-manager' )
					: __( 'The form\'s checks held it for a person to read first. Nobody was refused.', 'wpcredits-program-manager' ),
			);
		}

		if ( in_array( WPCPM_Mentor_Application_Form::SIGNAL_DUPLICATE, $signals, true ) ) {
			$marks[] = array( 'duplicate', __( 'possible duplicate', 'wpcredits-program-manager' ), __( 'Another application in the queue or waiting for the course has the same address or WordPress.org username. Nothing is ever merged.', 'wpcredits-program-manager' ) );
		}

		if ( in_array( WPCPM_Mentor_Application_Form::SIGNAL_MENTOR, $signals, true ) ) {
			$marks[] = array( 'account', __( 'already a mentor', 'wpcredits-program-manager' ), __( 'A mentor the site knows, current or former, has this address or WordPress.org username.', 'wpcredits-program-manager' ) );
		}

		if ( $sent && ! WPCPM_Mentor_Application::is_confirmed( (int) $post->ID ) ) {
			$marks[] = array( 'unconfirmed', __( 'address not confirmed', 'wpcredits-program-manager' ), __( 'They have not opened the link that confirms their email address. Ask for more information and Decline wait until they do.', 'wpcredits-program-manager' ) );
		}

		// The form sends no acknowledgement for a row its checks filed as spam, nor past the day's
		// limit on acknowledgements, nor when the mail layer refuses it, so that applicant has no link
		// to confirm the address with until Put back in the queue sends it. The mark says why, once.
		if ( ! $sent ) {
			$marks[] = array( 'unacknowledged', __( 'acknowledgement not sent', 'wpcredits-program-manager' ), self::unacknowledged_sentence( $post ) );
		}

		return $marks;
	}

	/**
	 * When an applicant was asked for more information.
	 *
	 * @param WP_Post $post  The row.
	 * @param string  $state Its state.
	 * @return string '' for a row in any other state.
	 */
	public static function asked_line( WP_Post $post, $state ) {
		if ( WPCPM_Mentor_Application::STATE_INFO !== $state ) {
			return '';
		}

		return sprintf(
			/* translators: %s: the day more information was asked for. */
			__( 'Asked for more information on %s.', 'wpcredits-program-manager' ),
			wp_date( (string) get_option( 'date_format', 'F j, Y' ), WPCPM_Mentor_Application::last_at( (int) $post->ID, WPCPM_Mentor_Application::EVENT_INFO ) )
		);
	}

	/**
	 * Print a row's marks, and when it was asked for more information.
	 *
	 * @param WP_Post $post  The row.
	 * @param string  $state Its state.
	 */
	private static function render_marks( WP_Post $post, $state ) {
		foreach ( self::marks( $post, $state ) as $mark ) {
			printf(
				'<p><span class="wpcpm-inst-mark wpcpm-inst-mark--%1$s">%2$s</span> %3$s</p>',
				esc_attr( $mark[0] ),
				esc_html( $mark[1] ),
				esc_html( $mark[2] )
			);
		}

		$asked = self::asked_line( $post, $state );

		if ( '' !== $asked ) {
			printf( '<p>%s</p>', esc_html( $asked ) );
		}
	}

	/**
	 * A selected row's course step (1.122.33): what the Mentor Status Checker last found on the
	 * applicant's profile, or that it has not looked yet; while Make mentors from applications is off,
	 * that the applicant waits for it; and, when an activation could not make the account, when and
	 * why.
	 *
	 * @param WP_Post $post The row.
	 * @return array<string, string> `waits`, `check` and `problem`, each only when there is something to say.
	 */
	public static function course_lines( WP_Post $post ) {
		$format  = (string) get_option( 'date_format', 'F j, Y' );
		$check   = WPCPM_Mentor_Application::last_check( $post );
		$problem = WPCPM_Mentor_Application::problem_of( $post );
		$lines   = array();

		if ( ! WPCPM_Mentor_Activation::enabled() ) {
			$lines['waits'] = __( 'Make mentors from applications is off in Settings: this applicant waits.', 'wpcredits-program-manager' );
		}

		if ( array() === $check ) {
			$line = __( 'Not checked yet: the Mentor Status Checker reads the profile on its next run.', 'wpcredits-program-manager' );
		} elseif ( 'completed' === $check['state'] ) {
			/* translators: %s: the day the profile was last checked. */
			$line = sprintf( __( 'Checked on %s: the course shows on the profile.', 'wpcredits-program-manager' ), wp_date( $format, $check['at'] ) );
		} elseif ( 'not_completed' === $check['state'] ) {
			/* translators: %s: the day the profile was last checked. */
			$line = sprintf( __( 'Checked on %s: the course does not show on the profile yet.', 'wpcredits-program-manager' ), wp_date( $format, $check['at'] ) );
		} else {
			$line = sprintf(
				/* translators: 1: the day the profile was last checked, 2: why it could not be read, as the check said. */
				__( 'Checked on %1$s: the profile could not be read (%2$s).', 'wpcredits-program-manager' ),
				wp_date( $format, $check['at'] ),
				'' !== $check['message'] ? $check['message'] : $check['state']
			);
		}

		$lines['check'] = $line;

		if ( array() !== $problem ) {
			$lines['problem'] = sprintf(
				/* translators: 1: the day the account could not be made, 2: why, in the words the account step gave. */
				__( 'The account could not be made on %1$s: %2$s', 'wpcredits-program-manager' ),
				wp_date( $format, $problem['at'] ),
				$problem['message']
			);
		}

		return $lines;
	}

	/**
	 * Print a selected row's course step.
	 *
	 * @param WP_Post $post The row.
	 */
	private static function render_course( WP_Post $post ) {
		foreach ( self::course_lines( $post ) as $key => $line ) {
			printf( '<p class="wpcpm-mapp-%1$s">%2$s</p>', esc_attr( $key ), esc_html( $line ) );
		}
	}

	/**
	 * An activated row's lines (1.122.33): the account it made a mentor, the invitation's fate since,
	 * and the Mentors row's in Airtable.
	 *
	 * @param WP_Post $post The row.
	 */
	private static function render_activation( WP_Post $post ) {
		$user = get_userdata( WPCPM_Mentor_Application::user_of( $post ) );

		if ( $user instanceof WP_User ) {
			$link  = (string) get_edit_user_link( (int) $user->ID );
			$named = '' !== $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $user->user_login ) . '</a>' : esc_html( $user->user_login );

			/* translators: %s: the username of the mentor's account, a link to its profile screen. */
			$account = sprintf( esc_html__( 'Account: %s', 'wpcredits-program-manager' ), $named );

			printf( '<p class="wpcpm-mapp-account">%s</p>', $account ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The words are escaped, and the username and its link are built escaped above.
		} else {
			printf( '<p class="wpcpm-mapp-account">%s</p>', esc_html__( 'Account: the account made for this mentor no longer exists.', 'wpcredits-program-manager' ) );
		}

		$invitation = self::invitation_line( $post );

		if ( '' !== $invitation ) {
			printf( '<p class="wpcpm-mapp-invitation">%s</p>', esc_html( $invitation ) );
		}

		$airtable = self::airtable_line( $post );

		if ( '' !== $airtable ) {
			printf( '<p class="wpcpm-mapp-airtable">%s</p>', esc_html( $airtable ) );
		}
	}

	/**
	 * What became of an activated applicant's invitation, which carries the welcome, since the
	 * activation (design, section 6; Review Focus 5). Only what happened at or after the moment the
	 * application was made a mentor counts: a refused or skipped invitation writes no stamp, so the
	 * account may hold an older one, and the mail log may hold an older invitation to the address.
	 *
	 * In order: none for an application filed as already a mentor; the account gone, or an
	 * Administrator's, which is sent none; waiting in the email queue; the newest mentor invitation of
	 * the mail log to the account's address since the activation, sent, refused by the mail host or
	 * not confirmed; past the log's thirty days, the account's stamp since the activation; and
	 * otherwise nothing since, with why when the activation held it for a person to confirm the
	 * account (rulings R5 and P9b), a send the fifteen minutes or another request's lock passed over,
	 * or one refused before the log's thirty days.
	 *
	 * @param WP_Post $post An activated application.
	 * @return string '' when there is nothing to say.
	 */
	public static function invitation_line( WP_Post $post ) {
		$airtable = WPCPM_Mentor_Application::airtable_of( $post );

		if ( isset( $airtable['state'] ) && 'already' === $airtable['state'] ) {
			return '';
		}

		$user = get_userdata( WPCPM_Mentor_Application::user_of( $post ) );

		if ( ! $user instanceof WP_User ) {
			return __( 'The account is gone, so no invitation can reach it.', 'wpcredits-program-manager' );
		}

		if ( in_array( WPCPM_Roles::ROLE_ADMIN, (array) $user->roles, true ) ) {
			return __( 'No invitation: the account is an Administrator\'s, which signs in already.', 'wpcredits-program-manager' );
		}

		if ( in_array( (int) $user->ID, WPCPM_Mail::queue(), true ) ) {
			return __( 'The invitation with the welcome waits in the email queue.', 'wpcredits-program-manager' );
		}

		$since  = self::activated_time( $post );
		$format = (string) get_option( 'date_format', 'F j, Y' );
		$email  = trim( (string) $user->user_email );
		// An account with no address is asked nothing: the log reads an empty address as no filter.
		$found = '' === $email ? array() : WPCPM_Mail_Log::find(
			array(
				'exact_email' => $email,
				'template'    => self::MAIL_INVITE,
			),
			1,
			1
		);
		$row   = isset( $found['rows'][0] ) && is_array( $found['rows'][0] ) ? $found['rows'][0] : null;
		$at    = null !== $row && isset( $row['sent_at'] ) ? (int) strtotime( (string) $row['sent_at'] . ' UTC' ) : 0;

		if ( null !== $row && $at >= $since ) {
			$status = isset( $row['status'] ) ? (string) $row['status'] : '';

			if ( WPCPM_Mail_Log::STATUS_FAILED === $status ) {
				return sprintf(
					/* translators: %s: the day the invitation was handed to the mail host. */
					__( 'The invitation with the welcome went to the mail host on %s.', 'wpcredits-program-manager' ),
					wp_date( $format, $at )
				) . ' ' . WPCPM_Mail::invite_refused_message( 'administrator' ) . ' ' . __( 'Press Send invite or Resend invite for them under Mentors.', 'wpcredits-program-manager' );
			}

			if ( WPCPM_Mail_Log::STATUS_UNCONFIRMED === $status ) {
				return sprintf(
					/* translators: %s: the day the invitation was handed over. */
					__( 'The invitation with the welcome was handed over on %s, and the mail log does not say whether it went.', 'wpcredits-program-manager' ),
					wp_date( $format, $at )
				);
			}

			if ( WPCPM_Mail_Log::STATUS_SENT === $status ) {
				return self::invitation_sent( $at );
			}
		}

		// No row since the activation, as the log keeps thirty days: the account's stamp, which only an
		// invitation that went writes.
		$stamp = (int) WPCPM_Mail::last_invited( (int) $user->ID );

		if ( $stamp > 0 && $stamp >= $since ) {
			return self::invitation_sent( $stamp );
		}

		$linked_by = WPCPM_Mentor_Application::linked_by_of( $post );

		if ( 'login' === $linked_by ) {
			return __( 'No invitation has gone since this applicant was made a mentor: the account was linked by WordPress.org username alone. Confirm it is the same person, then press Send invite or Resend invite for them under Mentors.', 'wpcredits-program-manager' );
		}

		if ( 'record' === $linked_by ) {
			return __( 'No invitation has gone since this applicant was made a mentor: another account also answered for the applicant. Confirm which account is the person\'s, then press Send invite or Resend invite for them under Mentors.', 'wpcredits-program-manager' );
		}

		return __( 'No invitation has gone since this applicant was made a mentor. Press Send invite or Resend invite for them under Mentors.', 'wpcredits-program-manager' );
	}

	/**
	 * The invitation line for one that went.
	 *
	 * @param int $at When, a Unix time.
	 * @return string
	 */
	private static function invitation_sent( $at ) {
		return sprintf(
			/* translators: %s: the day the invitation was sent. */
			__( 'The invitation with the welcome was sent on %s.', 'wpcredits-program-manager' ),
			wp_date( (string) get_option( 'date_format', 'F j, Y' ), (int) $at )
		);
	}

	/**
	 * What became of an activated applicant's Mentors row in Airtable, then what was left out of it
	 * when the base did not hold a value or a column.
	 *
	 * Once the site keeps the mentors' record, an application activated before that says what became of the mentor's
	 * record instead (`record_line()`).
	 *
	 * @param WP_Post $post An activated application.
	 * @return string '' when the activation kept nothing of it.
	 */
	public static function airtable_line( WP_Post $post ) {
		$row = WPCPM_Mentor_Application::airtable_of( $post );

		// Made on the site's record, which owes Airtable no row: nothing to say of one.
		if ( array() === $row || 'site' === $row['state'] ) {
			return '';
		}

		$day = wp_date( (string) get_option( 'date_format', 'F j, Y' ), $row['at'] );

		if ( self::on_site() ) {
			return self::record_line( $row['state'], $day );
		}

		switch ( $row['state'] ) {
			case 'created':
				/* translators: %s: the day the Mentors row was written. */
				$line = sprintf( __( 'Airtable row written on %s.', 'wpcredits-program-manager' ), $day );
				break;

			case 'reactivated':
				/* translators: %s: the day the mentor's own Mentors row was given the Mentor status to sync. */
				$line = sprintf( __( 'The mentor\'s own Airtable row was given the Mentor status to sync on %s.', 'wpcredits-program-manager' ), $day );
				break;

			case 'adopted':
				/* translators: %s: the day the Mentors row that held the address was given the Mentor status to sync and linked. */
				$line = sprintf( __( 'The Mentors row that held this address was given the Mentor status to sync and linked on %s.', 'wpcredits-program-manager' ), $day );
				break;

			case 'found':
				$line = __( 'The account holds its Airtable record, linked by the mentors sync or by hand; nothing was written from here.', 'wpcredits-program-manager' );
				break;

			case 'gone':
				$line = __( 'The account made for this mentor no longer exists, so no Airtable row is written for it.', 'wpcredits-program-manager' );
				break;

			case 'already':
				$line = __( 'A mentor already: nothing was written.', 'wpcredits-program-manager' );
				break;

			case 'refused':
				/* translators: 1: the day Airtable refused the Mentors row, 2: Airtable's words, or the site's, for why. */
				$line = sprintf( __( 'Airtable refused the row on %1$s: %2$s', 'wpcredits-program-manager' ), $day, $row['error'] );
				break;

			default:
				$line = __( 'The Airtable row has not been written yet.', 'wpcredits-program-manager' );
		}

		$left_out = WPCPM_Mentor_Airtable_Row::left_out_sentence( $row['left_out'] );

		return '' !== $left_out ? $line . ' ' . $left_out : $line;
	}

	/**
	 * What became of the mentor's record of an application activated before the site kept the record, said once it does.
	 *
	 * Nothing for an account that is gone, which the Account line says, and nothing for a row never written: the move to
	 * the site's record starts only when no mentor waits for one (`WPCPM_People_Guard::owed()`).
	 *
	 * @param string $state What became of the row, as `WPCPM_Mentor_Application::airtable_of()` keeps it.
	 * @param string $day   The day it did, written out.
	 * @return string '' when there is nothing to say.
	 */
	private static function record_line( $state, $day ) {
		switch ( $state ) {
			case 'created':
				/* translators: %s: the day the mentor's record was made. */
				return sprintf( __( 'The mentor\'s record was made on %s.', 'wpcredits-program-manager' ), $day );

			case 'reactivated':
				/* translators: %s: the day the mentor's own record was set back to active. */
				return sprintf( __( 'The mentor\'s record was set back to active on %s.', 'wpcredits-program-manager' ), $day );

			case 'adopted':
				/* translators: %s: the day the record that held the address was set to active and linked. */
				return sprintf( __( 'A mentor\'s record with this address was there already. It was set to active and linked to the account on %s.', 'wpcredits-program-manager' ), $day );

			case 'found':
				return __( 'The account is linked to its mentor\'s record.', 'wpcredits-program-manager' );

			case 'already':
				return __( 'A mentor already: nothing was written.', 'wpcredits-program-manager' );
		}

		return '';
	}

	/**
	 * When an application was made a mentor: the moment the activation kept, or, for one that keeps
	 * none, its newest activation in the history.
	 *
	 * @param WP_Post $post An activated application.
	 * @return int A Unix time, or 0.
	 */
	public static function activated_time( WP_Post $post ) {
		$at = (int) get_post_meta( (int) $post->ID, WPCPM_Mentor_Application::META_ACTIVATED_AT, true );

		if ( $at > 0 ) {
			return $at;
		}

		return max( WPCPM_Mentor_Application::last_at( (int) $post->ID, WPCPM_Mentor_Application::EVENT_ACTIVATED ), WPCPM_Mentor_Application::last_at( (int) $post->ID, WPCPM_Mentor_Application::EVENT_ALREADY_MENTOR ) );
	}

	/**
	 * Whether an activated row is offered Write the Airtable row again: its Mentors row still to be
	 * written, refused or never finished, and its account still there and still waiting for it. One
	 * the mentors sync linked meanwhile waits for nothing, and one whose account is gone has nothing
	 * to write for.
	 *
	 * @param WP_Post $post An activated application.
	 * @return bool
	 */
	private static function retry_offered( WP_Post $post ) {
		// The site keeps the mentors' record: no row is owed, whatever an activation before the switch kept.
		if ( self::on_site() || ! WPCPM_Mentor_Application::row_unwritten( $post ) ) {
			return false;
		}

		$user_id = WPCPM_Mentor_Application::user_of( $post );

		return get_userdata( $user_id ) instanceof WP_User && '' !== (string) get_user_meta( $user_id, WPCPM_Mentor_Provision::USER_ROW_PENDING, true );
	}

	/**
	 * Every answer, in the order the form asked, each printed escaped: a stranger's words on an
	 * Administrator's screen. The profile is a link, with the username beside it.
	 *
	 * @param WP_Post  $post   The row.
	 * @param callable $hidden Prints what the press on a language the list lacks sends (`WPCPM_Spoken_Languages::marked()`):
	 *                         `ACTION_LANGUAGE`, its nonce, the row and the way back to where the answers stand.
	 * @return array[] Each the question's label and the answer as escaped markup, null for none.
	 */
	public static function answers( WP_Post $post, callable $hidden ) {
		$fields = WPCPM_Mentor_Application::fields_of( $post );
		$out    = array();

		foreach ( WPCPM_Mentor_Application_Form::fields() as $key => $spec ) {
			if ( 'consent' === $spec['type'] ) {
				continue;
			}

			$answer = isset( $fields[ $key ] ) ? $fields[ $key ] : '';
			$label  = $spec['label'];

			if ( 'profile' === $spec['type'] && '' !== (string) $answer ) {
				$cell = sprintf( '<a href="%1$s" rel="noopener">%2$s</a>', esc_url( WPCPM_Mentor_Application::profile_url( (string) $answer ) ), esc_html( (string) $answer ) );
			} elseif ( 'email' === $spec['type'] && '' !== (string) $answer ) {
				$cell = esc_html(
					sprintf(
						WPCPM_Mentor_Application::is_confirmed( (int) $post->ID )
							/* translators: %s: an address. */
							? __( '%s (confirmed)', 'wpcredits-program-manager' )
							/* translators: %s: an address. */
							: __( '%s (not confirmed yet)', 'wpcredits-program-manager' ),
						(string) $answer
					)
				);
			} elseif ( 'institution' === $spec['type'] && '' !== (string) $answer ) {
				// The answer is the Airtable record ID the form posted, so the name is read from the
				// index here: a reviewer reads a school's name, never recXXXXXXXXXXXXXX
				// (WordPress/WPCredits#302). A record the index no longer holds, a school taken out of
				// the base after the application, shows the ID with a word saying so rather than
				// nothing, because the reviewer still has to be able to look it up.
				$row  = WPCPM_Institutions_Index::row( (string) $answer );
				$name = is_array( $row ) && isset( $row['name'] ) ? trim( (string) $row['name'] ) : '';
				$cell = '' !== $name
					? esc_html( WPCPM_Test_Institutions::label( $name, $name ) )
					: sprintf(
						/* translators: %s: an Airtable record ID. */
						esc_html__( '%s (not in the institutions the site holds)', 'wpcredits-program-manager' ),
						'<code>' . esc_html( (string) $answer ) . '</code>'
					);
			} elseif ( 'statement' === $spec['type'] ) {
				$cell = esc_html( true === $answer ? __( 'Agreed', 'wpcredits-program-manager' ) : __( 'Not agreed', 'wpcredits-program-manager' ) );
			} elseif ( 'languages' === $key && is_array( $answer ) && array() !== $answer ) {
				$cell = WPCPM_Spoken_Languages::marked( $answer, $hidden );
			} else {
				$text = is_array( $answer ) ? implode( ', ', array_map( 'strval', $answer ) ) : (string) $answer;
				$cell = '' !== trim( $text ) ? nl2br( esc_html( $text ) ) : null;
			}

			$out[] = array( (string) $label, $cell );
		}

		return $out;
	}

	/**
	 * Print every answer.
	 *
	 * @param WP_Post $post The row.
	 * @param string  $view The view it is drawn in, which a press comes back to.
	 */
	private static function render_answers( WP_Post $post, $view ) {
		$hidden = static function () use ( $post, $view ) {
			self::hidden( $post, $view, self::ACTION_LANGUAGE );
		};

		echo '<table class="widefat striped wpcpm-list wpcpm-app-answers"><tbody>';

		foreach ( self::answers( $post, $hidden ) as $answer ) {
			$cell = null !== $answer[1] ? $answer[1] : '<span class="wpcpm-inst-muted">' . esc_html__( 'no answer', 'wpcredits-program-manager' ) . '</span>';

			printf( '<tr><th scope="row">%1$s</th><td>%2$s</td></tr>', esc_html( $answer[0] ), $cell ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Each cell is built escaped in answers().
		}

		echo '</tbody></table>';
	}

	/**
	 * The row's history: each decision with its day, who took it and the note they wrote.
	 *
	 * @param WP_Post $post The row.
	 * @return array[] Each `at` (a Unix time), `what` (what happened), `who` (who did it) and `note` ('' for none), as text.
	 */
	public static function history( WP_Post $post ) {
		$airtable = WPCPM_Mentor_Application::airtable_of( $post );
		$words    = self::event_words( isset( $airtable['state'] ) && 'gone' === $airtable['state'] ? 'gone' : 'found' );
		$out      = array();

		foreach ( WPCPM_Mentor_Application::events( (int) $post->ID ) as $row ) {
			$who   = $row['actor'] > 0 ? get_userdata( $row['actor'] ) : null;
			$out[] = array(
				'at'   => (int) $row['at'],
				'what' => (string) ( isset( $words[ $row['event'] ] ) ? $words[ $row['event'] ] : $row['event'] ),
				'who'  => $who instanceof WP_User ? (string) $who->display_name : self::who_without_account( $row ),
				'note' => self::history_note( $row ),
			);
		}

		return $out;
	}

	/**
	 * Who did a thing that names no account of today: the applicant, who has none while applying, the site by itself, or an
	 * Administrator whose account is gone.
	 *
	 * @param array $row One event.
	 * @return string
	 */
	private static function who_without_account( array $row ): string {
		if ( $row['actor'] > 0 ) {
			return __( 'an Administrator', 'wpcredits-program-manager' );
		}

		return in_array( $row['event'], array( WPCPM_Mentor_Application::EVENT_SUBMITTED, WPCPM_Mentor_Application::EVENT_CONFIRMED ), true )
			? __( 'by the applicant', 'wpcredits-program-manager' )
			: __( 'by the site', 'wpcredits-program-manager' );
	}

	/**
	 * Print the row's history.
	 *
	 * @param WP_Post $post The row.
	 */
	private static function render_history( WP_Post $post ) {
		printf( '<h4>%s</h4>', esc_html__( 'History', 'wpcredits-program-manager' ) );
		echo '<ul class="wpcpm-app-history">';

		foreach ( self::history( $post ) as $row ) {
			printf(
				'<li>%1$s%2$s</li>',
				esc_html(
					sprintf(
						/* translators: 1: a day, 2: what happened, 3: who did it. */
						__( '%1$s: %2$s, %3$s.', 'wpcredits-program-manager' ),
						wp_date( (string) get_option( 'date_format', 'F j, Y' ), $row['at'] ),
						$row['what'],
						$row['who']
					)
				),
				'' !== $row['note'] ? '<br />' . nl2br( esc_html( $row['note'] ) ) : ''
			);
		}

		echo '</ul>';
	}

	/**
	 * The note a line of the history prints, which is the note it keeps, letter for letter, until the site keeps the
	 * mentors' record.
	 *
	 * From then on, the three events about the Mentors row print their own words alone: the site wrote their notes, never
	 * a person, and each is Airtable's answer or a column of its table. The sentence the site filed a current mentor's
	 * application with reads as it does today. What is stored stays as it is.
	 *
	 * @param array $row One of `WPCPM_Mentor_Application::events()`.
	 * @return string
	 */
	private static function history_note( array $row ) {
		$note = (string) $row['note'];

		if ( ! self::on_site() ) {
			return $note;
		}

		if ( in_array( $row['event'], array( WPCPM_Mentor_Application::EVENT_AIRTABLE_WRITTEN, WPCPM_Mentor_Application::EVENT_AIRTABLE_REFUSED, WPCPM_Mentor_Application::EVENT_AIRTABLE_SETTLED ), true ) ) {
			return '';
		}

		return str_replace(
			__( 'A mentor on this site already: nothing was sent, and nothing was written to Airtable.', 'wpcredits-program-manager' ),
			__( 'A mentor on this site already: nothing was sent, and nothing was changed.', 'wpcredits-program-manager' ),
			$note
		);
	}

	/**
	 * What the history calls each event, in the Administrator's words.
	 *
	 * The Mentors row settled with nothing written from here (ruling R2) is worded by how it settled,
	 * which the row's kept Airtable state says: an application settles once, since a settled row is no
	 * longer one to write.
	 *
	 * Once the site keeps the record, the three events about that row are worded by the mentor's record.
	 *
	 * @param string $settled How the application's Mentors row settled: `found` or `gone`.
	 * @return array<string, string>
	 */
	private static function event_words( $settled = 'found' ) {
		$site = self::on_site();

		return array(
			WPCPM_Mentor_Application::EVENT_SUBMITTED      => __( 'applied', 'wpcredits-program-manager' ),
			WPCPM_Mentor_Application::EVENT_CONFIRMED      => __( 'confirmed the address', 'wpcredits-program-manager' ),
			WPCPM_Mentor_Application::EVENT_SELECTED       => __( 'approved', 'wpcredits-program-manager' ),
			WPCPM_Mentor_Application::EVENT_INFO           => __( 'asked for more information', 'wpcredits-program-manager' ),
			WPCPM_Mentor_Application::EVENT_SECOND         => __( 'asked for a second opinion', 'wpcredits-program-manager' ),
			WPCPM_Mentor_Application::EVENT_DECLINED       => __( 'declined', 'wpcredits-program-manager' ),
			WPCPM_Mentor_Application::EVENT_SPAM           => __( 'marked as spam', 'wpcredits-program-manager' ),
			WPCPM_Mentor_Application::EVENT_WITHDRAWN      => __( 'withdrawn', 'wpcredits-program-manager' ),
			WPCPM_Mentor_Application::EVENT_REOPENED       => __( 'put back in the queue', 'wpcredits-program-manager' ),
			WPCPM_Mentor_Application::EVENT_REOPENED_ACKNOWLEDGED => __( 'put back in the queue, acknowledgement sent', 'wpcredits-program-manager' ),
			WPCPM_Mentor_Application::EVENT_ACKNOWLEDGED   => __( 'sent the acknowledgement', 'wpcredits-program-manager' ),
			WPCPM_Mentor_Application::EVENT_LINK_RESENT    => __( 'sent the confirmation link again', 'wpcredits-program-manager' ),
			WPCPM_Mentor_Application::EVENT_REMINDED       => __( 'sent the reminder of the course', 'wpcredits-program-manager' ),
			WPCPM_Mentor_Application::EVENT_REMINDED_CLOSING => __( 'sent the email that the application closes soon', 'wpcredits-program-manager' ),
			WPCPM_Mentor_Application::EVENT_LAPSED         => __( 'closed', 'wpcredits-program-manager' ),
			WPCPM_Mentor_Application::EVENT_ACTIVATED      => __( 'made a mentor', 'wpcredits-program-manager' ),
			WPCPM_Mentor_Application::EVENT_LANGUAGE       => __( 'added a language to the forms', 'wpcredits-program-manager' ),
			WPCPM_Mentor_Application::EVENT_INVITE_UNQUEUED => __( 'the invitation could not be queued', 'wpcredits-program-manager' ),
			WPCPM_Mentor_Application::EVENT_ALREADY_MENTOR => __( 'filed as already a mentor', 'wpcredits-program-manager' ),
			WPCPM_Mentor_Application::EVENT_AIRTABLE_WRITTEN => $site ? __( 'wrote the mentor\'s record', 'wpcredits-program-manager' ) : __( 'wrote the Airtable row', 'wpcredits-program-manager' ),
			WPCPM_Mentor_Application::EVENT_AIRTABLE_REFUSED => $site ? __( 'the mentor\'s record could not be written', 'wpcredits-program-manager' ) : __( 'Airtable refused the row', 'wpcredits-program-manager' ),
			WPCPM_Mentor_Application::EVENT_AIRTABLE_SETTLED => 'gone' === $settled
				? __( 'the account is gone, so nothing more is written for it', 'wpcredits-program-manager' )
				: ( $site ? __( 'the mentor\'s record was linked by the mentors sync or by hand', 'wpcredits-program-manager' ) : __( 'the row was linked by the mentors sync or by hand', 'wpcredits-program-manager' ) ),
		);
	}

	/**
	 * The decisions the row's state allows, in the order they are offered. What a refused press kept of its typing is
	 * among them, and is given back once: a page asks this once for a row.
	 *
	 * @param WP_Post $post  The row.
	 * @param string  $state Its state.
	 * @return array[] By the decision's key, the arguments of `render_form()`.
	 */
	public static function offered( WP_Post $post, $state ) {
		$name = WPCPM_Mentor_Application::name_of( $post );
		$name = '' !== $name ? $name : WPCPM_Mentor_Application::reference_of( $post );
		$open = in_array( $state, WPCPM_Mentor_Application::open_states(), true );
		$kept = WPCPM_Typed_Text::box_form( self::TYPED, (int) $post->ID );
		$out  = array();

		// First, since Ask for more information and Decline wait on the link it carries: the
		// acknowledgement again for a row that had it and whose address is not confirmed.
		if ( self::can_resend( $post ) ) {
			$out['resend'] = self::resend_args( $post );
		}

		if ( $open && ! self::acknowledged( $post ) && '' !== WPCPM_Mentor_Application::email_of( $post ) ) {
			$out['acknowledge'] = array(
				'action'  => self::ACTION_ACKNOWLEDGE,
				'label'   => __( 'Send the acknowledgement', 'wpcredits-program-manager' ),
				'confirm' => sprintf(
					/* translators: %s: the applicant's name. */
					__( 'Send %s the acknowledgement, with the link that confirms the address?', 'wpcredits-program-manager' ),
					$name
				),
			);
		}

		if ( in_array( $state, self::select_states(), true ) ) {
			$known = WPCPM_Mentor_Application::is_confirmed( (int) $post->ID ) ? '' : ' ' . self::unconfirmed_warning( $post );

			$out['select'] = array(
				'action'  => self::ACTION_SELECT,
				'drawn'   => $state,
				'label'   => __( 'Approve', 'wpcredits-program-manager' ),
				'class'   => 'button button-primary',
				'note'    => __( 'A note for the next Administrator, optional. It is never sent.', 'wpcredits-program-manager' ),
				'kept'    => self::kept_note( $kept, 'select' ),
				'refused' => self::refusal( $post, 'select' ),
				'confirm' => sprintf(
					/* translators: %s: the applicant's name. */
					__( 'Approve %s and send the email with the link to the mentors\' course?', 'wpcredits-program-manager' ),
					$name
				) . $known,
			);
		}

		if ( $open ) {
			$out['info']    = array(
				'action'  => self::ACTION_INFO,
				'drawn'   => $state,
				'label'   => __( 'Ask for more information', 'wpcredits-program-manager' ),
				'note'    => __( 'What you are asking about, for the next Administrator, optional. The email is the template\'s; this is never sent.', 'wpcredits-program-manager' ),
				'kept'    => self::kept_note( $kept, 'info' ),
				'refused' => self::refusal( $post, 'info' ),
			);
			$out['second']  = array(
				'action'  => self::ACTION_SECOND,
				'label'   => __( 'Second opinion', 'wpcredits-program-manager' ),
				'note'    => __( 'What a colleague should look at. Needed; nothing is sent to the applicant.', 'wpcredits-program-manager' ),
				'needed'  => true,
				'kept'    => self::kept_note( $kept, 'second' ),
				'refused' => self::refusal( $post, 'second' ),
			);
			$out['decline'] = array(
				'action'  => self::ACTION_DECLINE,
				'drawn'   => $state,
				'label'   => __( 'Decline', 'wpcredits-program-manager' ),
				'note'    => __( 'Why, for the next Administrator, optional. It is never sent.', 'wpcredits-program-manager' ),
				'kept'    => self::kept_note( $kept, 'decline' ),
				'refused' => self::refusal( $post, 'decline' ),
				'confirm' => sprintf(
					/* translators: %s: the applicant's name. */
					__( 'Decline the application from %s and send the decline email?', 'wpcredits-program-manager' ),
					$name
				),
			);
			$out['spam']    = array(
				'action'  => self::ACTION_SPAM,
				'label'   => __( 'Mark as spam', 'wpcredits-program-manager' ),
				'confirm' => sprintf(
					/* translators: %s: the applicant's name. */
					__( 'Mark the application from %s as spam? Nothing is sent to the address on it.', 'wpcredits-program-manager' ),
					$name
				),
			);
		}

		if ( WPCPM_Mentor_Application::STATE_SPAM === $state ) {
			$out['reopen'] = array(
				'action' => self::ACTION_REOPEN,
				'label'  => __( 'Put back in the queue', 'wpcredits-program-manager' ),
			);
		}

		// While Make mentors from applications is off the step refuses, so the press is not offered and
		// the row says the applicant waits (`render_course()`).
		if ( WPCPM_Mentor_Application::STATE_SELECTED === $state && WPCPM_Mentor_Activation::enabled() ) {
			$out['complete'] = array(
				'action'  => self::ACTION_COMPLETE,
				'label'   => __( 'Make active mentor', 'wpcredits-program-manager' ),
				'class'   => 'button button-primary',
				'note'    => __( 'How you know, for the next Administrator, optional. It is never sent.', 'wpcredits-program-manager' ),
				'kept'    => self::kept_note( $kept, 'complete' ),
				'refused' => self::refusal( $post, 'complete' ),
				'confirm' => sprintf(
					self::on_site()
						/* translators: %s: the applicant's name. */
						? __( 'Make %s a mentor now? It makes or links their account, makes or reactivates their record, and queues the invitation with the welcome unless the account must be confirmed first or is an Administrator\'s. An applicant who is a mentor already is only filed as one.', 'wpcredits-program-manager' )
						/* translators: %s: the applicant's name. */
						: __( 'Make %s a mentor now? It makes or links their account, writes or reactivates their Airtable row, and queues the invitation with the welcome unless the account must be confirmed first or is an Administrator\'s. If Airtable refuses the row, they are a mentor all the same. An applicant who is a mentor already is only filed as one.', 'wpcredits-program-manager' ),
					$name
				),
			);
		}

		if ( WPCPM_Mentor_Application::STATE_ACTIVE === $state && self::retry_offered( $post ) ) {
			$out['airtable'] = array(
				'action' => self::ACTION_AIRTABLE,
				'label'  => __( 'Write the Airtable row again', 'wpcredits-program-manager' ),
			);
		}

		if ( WPCPM_Mentor_Application::STATE_SELECTED === $state ) {
			$out['withdraw'] = array(
				'action'  => self::ACTION_WITHDRAW,
				'label'   => __( 'Withdraw', 'wpcredits-program-manager' ),
				'note'    => __( 'Why: what the applicant wrote. Needed; nothing is sent to them.', 'wpcredits-program-manager' ),
				'needed'  => true,
				'kept'    => self::kept_note( $kept, 'withdraw' ),
				'refused' => self::refusal( $post, 'withdraw' ),
				'confirm' => sprintf(
					/* translators: %s: the applicant's name. */
					__( 'Withdraw %s? The application moves to Closed and nothing is sent.', 'wpcredits-program-manager' ),
					$name
				),
			);
		}

		return $out;
	}

	/**
	 * Print the decisions the row's state allows, each its own form.
	 *
	 * @param WP_Post $post  The row.
	 * @param string  $state Its state.
	 * @param string  $view  The view it is drawn in, which a press comes back to.
	 */
	private static function render_decisions( WP_Post $post, $state, $view ) {
		foreach ( self::offered( $post, $state ) as $args ) {
			self::render_form( $post, $view, $args );
		}
	}

	/**
	 * Print what a press's form sends: the nonce keyed to the press and the row, the state the row was drawn in where the
	 * press asks for it, the press, the row and the view to come back to.
	 *
	 * @param WP_Post $post   The row.
	 * @param string  $view   The view.
	 * @param string  $action The press.
	 * @param string  $drawn  The state the row was drawn in, or ''.
	 */
	private static function hidden( WP_Post $post, $view, $action, $drawn = '' ) {
		wp_nonce_field( $action . '_' . (int) $post->ID );

		if ( '' !== $drawn ) {
			printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::FIELD_DRAWN ), esc_attr( $drawn ) );
		}

		printf( '<input type="hidden" name="action" value="%s" />', esc_attr( $action ) );
		printf( '<input type="hidden" name="%1$s" value="%2$d" />', esc_attr( self::FIELD_APPLICATION ), (int) $post->ID );
		printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::VIEW_ARG ), esc_attr( $view ) );
	}

	/**
	 * One decision's form: the nonce keyed to the decision and the row, the view to come back to, a
	 * note box where the decision takes one, and the button, which asks first where `confirm` says.
	 *
	 * @param WP_Post $post The row.
	 * @param string  $view The view to come back to.
	 * @param array   $args `action`, `label`, `class`, `note` (the box's label, or '' for no box),
	 *                      `needed`, `kept` (a refused press's typing, or null), `drawn` (the state
	 *                      the row was drawn in, or ''), `refused` (the sentence the box was refused
	 *                      with, or '') and `confirm`.
	 */
	private static function render_form( WP_Post $post, $view, array $args ) {
		$args = array_merge(
			array(
				'action'  => '',
				'label'   => '',
				'class'   => 'button',
				'note'    => '',
				'needed'  => false,
				'kept'    => null,
				'refused' => '',
				'drawn'   => '',
				'confirm' => '',
			),
			$args
		);
		$box  = $args['action'] . '-' . (int) $post->ID;

		printf(
			'<form class="wpcpm-app-action" method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s"%3$s>',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Working', 'wpcredits-program-manager' ),
			'' !== $args['confirm'] ? ' data-wpcpm-confirm="' . esc_attr( $args['confirm'] ) . '"' : ''
		);
		self::hidden( $post, $view, $args['action'], $args['drawn'] );

		if ( '' !== $args['note'] ) {
			printf(
				'<p class="wpcpm-app-action__note"><label for="%1$s">%2$s</label><br /><textarea id="%1$s" name="%3$s" rows="2" maxlength="%4$d"%5$s%7$s>%6$s</textarea>%8$s</p>',
				esc_attr( $box ),
				esc_html( $args['note'] ),
				esc_attr( self::FIELD_NOTE ),
				(int) WPCPM_Typed_Text::drawn_limit( '', self::MAX_NOTE ),
				$args['needed'] ? ' minlength="' . (int) self::MIN_NOTE . '" required="required"' : '',
				// The parser drops one line feed right after the opening tag, so kept typing that
				// begins with a line break keeps it.
				is_string( $args['kept'] ) ? "\n" . esc_textarea( $args['kept'] ) : '',
				WPCPM_Form_Errors::attrs( $box, $args['refused'] ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Form_Errors::attrs().
				WPCPM_Form_Errors::problem( $box, $args['refused'] ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Form_Errors::problem().
			);
		}

		printf( '<button type="submit" class="%1$s">%2$s</button>', esc_attr( $args['class'] ), esc_html( $args['label'] ) );
		echo '</form>';
	}
}
