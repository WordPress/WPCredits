<?php
/**
 * Students module - the Registrations tab (1.123.54).
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Where an Administrator reads the registrations students made on the site (design of 5 November
 * 2026, section 6): the Students screen's Registrations tab, in four views (five while an address is
 * confirmed, the unconfirmed under a view of their own), newest first, each row dated when its form was
 * sent, with what became of it and the answers and consent folded under it.
 *
 * **The presses**, three, each for the states it takes:
 *
 * - Write it now, on a registration that could not be written, or a waiting one held for an
 *   Administrator past the form's 200 a day: it is tried once at once, a held one with its hold taken
 *   off first.
 * - Put back, on spam: it is queued again and tried once at once, like a new registration.
 * - Delete for good, on spam: the registration is removed, after a question.
 *
 * Each press asks the capability first, then the nonce keyed to the press and the row, then the
 * registration, which must be in a state the press takes, and comes back to the view it was made on.
 * The site never changes or deletes the Airtable row of a registration it wrote.
 */
class WPCPM_Student_Registrations_Tab {

	const ACTION_WRITE   = 'wpcpm_sreg_write';
	const ACTION_RESTORE = 'wpcpm_sreg_restore';
	const ACTION_DELETE  = 'wpcpm_sreg_delete';
	const ACTION_SPAM    = 'wpcpm_sreg_spam';

	/** The field a press names its registration in. */
	const FIELD_REGISTRATION = 'wpcpm_sreg_id';

	/** The query argument the tab's views travel in. */
	const VIEW_ARG = 'sreg_view';

	/** Most registrations a view draws, the newest first. */
	const LIST_MAX = 50;

	/** The flash channel the Students screen reads its outcomes from. */
	const FLASH = 'students_admin';

	/** Whose form or interest the outcome is about, for the sentence that names them. */
	const FLASH_WHO = 'students_admin_who';

	/**
	 * The test institutions' record IDs, read once as the tab draws.
	 *
	 * @var string[]
	 */
	private static $tests = array();

	/**
	 * Hooks: the three presses, for a signed-in Administrator alone (`admin_post_`, never `nopriv`).
	 */
	public static function init() {
		add_action( 'admin_post_' . self::ACTION_WRITE, array( __CLASS__, 'handle_write' ) );
		add_action( 'admin_post_' . self::ACTION_RESTORE, array( __CLASS__, 'handle_restore' ) );
		add_action( 'admin_post_' . self::ACTION_DELETE, array( __CLASS__, 'handle_delete' ) );
		add_action( 'admin_post_' . self::ACTION_SPAM, array( __CLASS__, 'handle_spam' ) );
	}

	/**
	 * The tab's four views, slug => the states each lists and its label, in the bar's order. Spam is
	 * listed under Spam alone. While an address is confirmed (`WPCPM_Student_Registration_Process::confirms()`) a fifth,
	 * Not confirmed yet, right after Waiting to be written, lists the unconfirmed, which no other view lists or counts.
	 *
	 * @return array<string, array{states: string[], label: string}>
	 */
	public static function views() {
		$views = array(
			'all'     => array(
				'states' => array(
					WPCPM_Student_Registration::STATE_WAITING,
					WPCPM_Student_Registration::STATE_FAILED,
					WPCPM_Student_Registration::STATE_WRITTEN,
					WPCPM_Student_Registration::STATE_ACCOUNT,
					WPCPM_Student_Registration::STATE_ALREADY,
				),
				'label'  => __( 'All', 'wpcredits-program-manager' ),
			),
			'waiting' => array(
				'states' => array( WPCPM_Student_Registration::STATE_WAITING ),
				'label'  => __( 'Waiting to be written', 'wpcredits-program-manager' ),
			),
		);

		if ( self::confirms() || get_option( WPCPM_Student_Registration::OPT_UNCONFIRMED, false ) ) {
			$views['unconfirmed'] = array(
				'states' => array( WPCPM_Student_Registration::STATE_UNCONFIRMED ),
				'label'  => __( 'Not confirmed yet', 'wpcredits-program-manager' ),
			);
		}

		$views['failed'] = array(
			'states' => array( WPCPM_Student_Registration::STATE_FAILED ),
			'label'  => __( 'Could not be written', 'wpcredits-program-manager' ),
		);
		$views['spam']   = array(
			'states' => array( WPCPM_Student_Registration::STATE_SPAM ),
			'label'  => __( 'Spam', 'wpcredits-program-manager' ),
		);

		return $views;
	}

	/**
	 * The view the request names, or All.
	 *
	 * @return string A key of `views()`.
	 */
	public static function current_view() {
		$view = WPCPM_Request::key( self::VIEW_ARG );

		return isset( self::views()[ $view ] ) ? $view : 'all';
	}

	/**
	 * The tab's address at one view, or once the Students screen has moved, the Registrations view's at the set it became.
	 *
	 * @param string $view A key of `views()`.
	 * @return string
	 */
	public static function view_url( $view = 'all' ) {
		return WPCPM_Admin_Redirects::students( 'registrations', 'all' === $view ? array() : array( self::VIEW_ARG => (string) $view ) );
	}

	/**
	 * What each press can leave, in the Administrator's words.
	 *
	 * @param string $who The name on the registration, for the results that say whose it was; '' for the words without.
	 * @return array<string, array{0: string, 1: string}> Status => notice class and sentence.
	 */
	public static function messages( string $who = '' ) {
		$site     = self::on_site();
		$messages = array(
			'sreg-written' => array( 'success', $site ? __( 'The student is added and waits for a decision under Students. An email tells them the registration was received.', 'wpcredits-program-manager' ) : __( 'The registration is written to Airtable, and the student is sent the received email.', 'wpcredits-program-manager' ) ),
			'sreg-settled' => array( $site ? 'info' : 'success', $site ? __( 'Nobody was added: this email address is registered already.', 'wpcredits-program-manager' ) : __( 'The registration is settled without a new row: the address has an account or is registered already, and the student is sent that email.', 'wpcredits-program-manager' ) ),
			'sreg-waiting' => array( 'warning', $site ? __( 'The student could not be added yet. The site tries again every hour.', 'wpcredits-program-manager' ) : __( 'Airtable could not take the registration; it waits, and is tried again every hour.', 'wpcredits-program-manager' ) ),
			'sreg-failed'  => array( 'error', $site ? __( 'The student could not be added. The registration says why.', 'wpcredits-program-manager' ) : __( 'Airtable refused the registration again. The reason is on it.', 'wpcredits-program-manager' ) ),
			'sreg-busy'    => array( 'warning', __( 'Another request is writing a registration for that address at this moment. Reload the page in a minute.', 'wpcredits-program-manager' ) ),
			'sreg-deleted' => array( 'success', __( 'The registration is deleted for good.', 'wpcredits-program-manager' ) ),
			'sreg-unknown' => array( 'error', __( 'There is no registration with that ID.', 'wpcredits-program-manager' ) ),
			'sreg-state'   => array( 'error', __( 'That registration is not in a state this press applies to. Reload the page to see where it got to.', 'wpcredits-program-manager' ) ),
		);

		if ( $site ) {
			$messages['sreg-spam']           = array( 'success', __( 'The registration is marked as spam. The student is sent nothing.', 'wpcredits-program-manager' ) );
			$messages['sreg-written-unsent'] = array( 'warning', __( 'The student is added and waits for a decision under Students. The email to them was not sent: the registration says why.', 'wpcredits-program-manager' ) );
		}

		// While an address is confirmed, a spam registration put back asks for its link (`handle_restore()`): what became
		// of the link. With the setting off and nothing frozen there is no such press, and no such notice.
		if ( self::confirms() ) {
			$messages['sreg-link-sent']       = array( 'success', __( 'The registration is put back, not confirmed: its address is sent a link, and the registration counts once the link is followed.', 'wpcredits-program-manager' ) );
			$messages['sreg-link-covered']    = array( 'success', __( 'The registration is put back, not confirmed: the address holds a link that still works, and that link now confirms this registration, so no new link was sent.', 'wpcredits-program-manager' ) );
			$messages['sreg-link-superseded'] = array( 'warning', __( 'The registration is put back, not confirmed: a registration from the same address sent after this one replaces it, so this one is sent no link and cannot be confirmed.', 'wpcredits-program-manager' ) );
			$messages['sreg-link-later']      = array( 'warning', __( 'The registration is put back, not confirmed: its link could not be sent at this moment, and the hourly run tries again for three days.', 'wpcredits-program-manager' ) );
			$messages['sreg-link-failed']     = array( 'error', __( 'The registration is put back, not confirmed, but the email with its link could not be sent.', 'wpcredits-program-manager' ) );
		}

		// Two cases settled one after the other are told apart by the name.
		if ( $site && '' !== $who ) {
			$named = array(
				/* translators: %s: a student's name. */
				'sreg-written'        => __( '%s is added and waits for a decision under Students. An email tells them the registration was received.', 'wpcredits-program-manager' ),
				/* translators: %s: a student's name. */
				'sreg-written-unsent' => __( '%s is added and waits for a decision under Students. The email to them was not sent: the registration says why.', 'wpcredits-program-manager' ),
				/* translators: %s: a student's name. */
				'sreg-settled'        => __( '%s was not added: this email address is registered already.', 'wpcredits-program-manager' ),
				/* translators: %s: a student's name. */
				'sreg-waiting'        => __( '%s could not be added yet. The site tries again every hour.', 'wpcredits-program-manager' ),
				/* translators: %s: a student's name. */
				'sreg-failed'         => __( '%s could not be added. The registration says why.', 'wpcredits-program-manager' ),
				/* translators: %s: a student's name. */
				'sreg-link-sent'      => __( 'The registration of %s is put back. A link is sent to their address, and the registration counts once they open it.', 'wpcredits-program-manager' ),
				/* translators: %s: a student's name. */
				'sreg-spam'           => __( 'The registration of %s is marked as spam. The student is sent nothing.', 'wpcredits-program-manager' ),
				/* translators: %s: a student's name. */
				'sreg-deleted'        => __( 'The registration of %s is deleted for good.', 'wpcredits-program-manager' ),
			);

			foreach ( $named as $status => $sentence ) {
				if ( isset( $messages[ $status ] ) ) {
					$messages[ $status ][1] = sprintf( $sentence, $who );
				}
			}
		}

		// A press that left a registration waiting under the freeze is told why in the freeze's own line,
		// which promises nothing kept (nothing was typed). Its words come from the freeze, so once the
		// freeze is lifted the status has no notice and none is drawn.
		$frozen = self::frozen() ? WPCPM_People_Freeze::card_line() : '';

		if ( '' !== $frozen ) {
			$messages['sreg-frozen'] = array( 'warning', $frozen );
		}

		return $messages;
	}

	/**
	 * Whether the site keeps the students' record.
	 *
	 * @return bool
	 */
	private static function on_site() {
		return class_exists( 'WPCPM_People' ) && WPCPM_People::on_site();
	}

	/**
	 * Whether the record is frozen for the move.
	 *
	 * @return bool
	 */
	private static function frozen() {
		return class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds();
	}

	/**
	 * Whether an address is confirmed: the site keeps the record, or it is frozen for the move.
	 *
	 * @return bool
	 */
	private static function confirms() {
		return class_exists( 'WPCPM_Student_Registration_Process' ) && WPCPM_Student_Registration_Process::confirms();
	}

	/*
	 * The presses
	 * --------------------------------------------------------------------
	 */

	/**
	 * What every press does first: the capability, then the nonce keyed to the press and the row,
	 * then the registration, which must be in a state the press takes.
	 *
	 * @param string   $action The press.
	 * @param string[] $states The states it takes a registration from.
	 * @return WP_Post
	 */
	private static function begin( $action, array $states ) {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		$post_id = WPCPM_Request::posted_id( self::FIELD_REGISTRATION );

		check_admin_referer( $action . '_' . $post_id );

		$post = WPCPM_Student_Registration::registration( $post_id );

		if ( null === $post ) {
			self::leave( 'sreg-unknown' );
		}

		if ( ! in_array( WPCPM_Student_Registration::state_of( $post ), $states, true ) ) {
			self::leave( 'sreg-state' );
		}

		return $post;
	}

	/**
	 * Write it now: a registration that could not be written, or a waiting one held for an
	 * Administrator, is tried once at once. The hold comes off first, so a try that does not settle it
	 * leaves it to the hourly job from then on.
	 */
	public static function handle_write() {
		$post = self::begin( self::ACTION_WRITE, array( WPCPM_Student_Registration::STATE_FAILED, WPCPM_Student_Registration::STATE_WAITING ) );
		$who  = WPCPM_Student_Registration::name_of( $post );
		$held = self::is_held( $post );

		if ( WPCPM_Student_Registration::STATE_WAITING === WPCPM_Student_Registration::state_of( $post ) && ! $held ) {
			self::leave( 'sreg-state', $who );
		}

		if ( $held && ! self::release( $post ) ) {
			self::leave( 'sreg-busy', $who );
		}

		self::leave( self::outcome_status( WPCPM_Student_Registration_Process::process( (int) $post->ID ), (int) $post->ID ), $who );
	}

	/**
	 * Take the hold off a registration, under the address's own lock, which a try and **Mark as spam** hold too: one that
	 * another press has settled by then keeps what that press left.
	 *
	 * @param WP_Post $post The registration.
	 * @return bool False while another request holds the address: nothing was changed.
	 */
	private static function release( WP_Post $post ): bool {
		$post_id = (int) $post->ID;
		$lock    = self::address_lock( $post );
		$held    = WPCPM_Lock::take( $lock, WPCPM_Student_Registration::LOCK_TTL );

		if ( '' === $held ) {
			return false;
		}

		try {
			WPCPM_Student_Registration::forget_cached( $post_id );
			$fresh = WPCPM_Student_Registration::registration( $post_id );

			if ( null !== $fresh && WPCPM_Student_Registration::STATE_WAITING === WPCPM_Student_Registration::state_of( $fresh ) ) {
				WPCPM_Student_Registration::remove_signal( $post_id, WPCPM_Student_Registration_Process::SIGNAL_HELD );
			}
		} finally {
			WPCPM_Lock::release( $lock, $held );
		}

		return true;
	}

	/**
	 * The lock of a registration's address, as a try takes it; the registration's own for one that holds no address.
	 *
	 * @param WP_Post $post The registration.
	 * @return string
	 */
	private static function address_lock( WP_Post $post ): string {
		$fields  = WPCPM_Student_Registration::fields_of( $post );
		$address = isset( $fields['email'] ) && is_scalar( $fields['email'] ) ? trim( (string) $fields['email'] ) : '';

		return '' !== $address ? WPCPM_Student_Registration::lock_name( $address ) : WPCPM_Student_Registration::restore_lock_name( (int) $post->ID );
	}

	/**
	 * Whether a registration is held for an Administrator: the form took it past its 200 a day.
	 *
	 * @param WP_Post $post The registration.
	 * @return bool
	 */
	public static function is_held( WP_Post $post ) {
		return in_array( WPCPM_Student_Registration_Process::SIGNAL_HELD, WPCPM_Student_Registration::signals_of( $post ), true );
	}

	/**
	 * Put back: a spam registration is queued again and tried once at once, as a new one is.
	 *
	 * While an address is confirmed (the site keeps the record, or the record is frozen), a form caught as spam may
	 * hold a stranger's answers under somebody's address: it is put back unconfirmed instead, and its address is sent
	 * the link (`WPCPM_Student_Registration_Process::send_confirmation()`, under the flood rule and the ceilings), so it
	 * counts once the link is followed. Nothing is made at the press.
	 */
	public static function handle_restore() {
		$post = self::begin( self::ACTION_RESTORE, array( WPCPM_Student_Registration::STATE_SPAM ) );
		$who  = WPCPM_Student_Registration::name_of( $post );
		$busy = false;

		if ( ! WPCPM_Student_Registration::requeue( (int) $post->ID, $busy ) ) {
			self::leave( $busy ? 'sreg-busy' : 'sreg-state', $who );
		}

		$back = WPCPM_Student_Registration::registration( (int) $post->ID );

		if ( null !== $back && WPCPM_Student_Registration::STATE_PUBLISHING === WPCPM_Student_Registration::state_of( $back ) ) {
			self::leave( 'sreg-link-later', $who );
		}

		if ( null !== $back && WPCPM_Student_Registration::STATE_UNCONFIRMED === WPCPM_Student_Registration::state_of( $back ) ) {
			self::leave( self::link_status( WPCPM_Student_Registration_Process::send_confirmation( (int) $post->ID ), $back ), $who );
		}

		self::leave( self::outcome_status( WPCPM_Student_Registration_Process::process( (int) $post->ID ), (int) $post->ID ), $who );
	}

	/**
	 * The notice a registration put back to ask for its link leaves, by what became of the link. A link the address
	 * holds already confirms the address's registration sent last (`WPCPM_Student_Registration::sent_last()`): this one,
	 * or one sent after it, which leaves this one never confirmed.
	 *
	 * @param string  $answer What `WPCPM_Student_Registration_Process::send_confirmation()` answered.
	 * @param WP_Post $post   The registration put back.
	 * @return string A key of `messages()`.
	 */
	private static function link_status( $answer, WP_Post $post ) {
		if ( 'told' === $answer ) {
			WPCPM_Student_Registration::forget_cached( (int) $post->ID );
			$fresh = WPCPM_Student_Registration::registration( (int) $post->ID );

			if ( null === $fresh ) {
				return 'sreg-state';
			}

			$decided = (string) ( WPCPM_Student_Registration::outcome_of( $fresh )['confirm_mail'] ?? '' );

			if ( ! in_array( $decided, array( 'sent', 'covered', 'superseded', 'ceiling', 'failed' ), true ) ) {
				return 'sreg-state';
			}

			$answer = $decided;
			$post   = $fresh;
		}

		switch ( $answer ) {
			case 'sent':
				return 'sreg-link-sent';
			case 'superseded':
				return 'sreg-link-superseded';
			case 'covered':
				$last = WPCPM_Student_Registration::sent_last( WPCPM_Student_Registration::email_of( $post ) );

				return null !== $last && (int) $last->ID === (int) $post->ID ? 'sreg-link-covered' : 'sreg-link-superseded';
			case 'ceiling':
			case 'busy':
				return 'sreg-link-later';
			case 'failed':
				return 'sreg-link-failed';
		}

		return 'sreg-state';
	}

	/**
	 * Mark as spam: a registration that waits for an Administrator, one that could not be added or one held, and is no
	 * student's. One the site tries by itself is left to it. Under the address's own lock, which a try holds too, after a
	 * fresh state check, so a registration being added at that moment is never also spam. Put back undoes it.
	 */
	public static function handle_spam() {
		$takes   = array( WPCPM_Student_Registration::STATE_FAILED, WPCPM_Student_Registration::STATE_WAITING );
		$post    = self::begin( self::ACTION_SPAM, $takes );
		$post_id = (int) $post->ID;
		$who     = WPCPM_Student_Registration::name_of( $post );
		$lock    = self::address_lock( $post );
		$held    = WPCPM_Lock::take( $lock, WPCPM_Student_Registration::LOCK_TTL );

		if ( '' === $held ) {
			self::leave( 'sreg-busy', $who );
		}

		$marked = false;

		try {
			WPCPM_Student_Registration::forget_cached( $post_id );
			$fresh = WPCPM_Student_Registration::registration( $post_id );
			$state = null !== $fresh ? WPCPM_Student_Registration::state_of( $fresh ) : '';

			if ( WPCPM_Student_Registration::STATE_FAILED === $state || ( WPCPM_Student_Registration::STATE_WAITING === $state && self::is_held( $fresh ) ) ) {
				$marked = WPCPM_Student_Registration::set_state( $post_id, WPCPM_Student_Registration::STATE_SPAM );
			}
		} finally {
			WPCPM_Lock::release( $lock, $held );
		}

		self::leave( $marked ? 'sreg-spam' : 'sreg-state', $who );
	}

	/**
	 * Delete for good: a spam registration is removed under its Restore lock after a fresh state check. A browser with
	 * scripts off is asked first on a page of its own.
	 */
	public static function handle_delete() {
		$post    = self::begin( self::ACTION_DELETE, array( WPCPM_Student_Registration::STATE_SPAM ) );
		$post_id = (int) $post->ID;
		$who     = WPCPM_Student_Registration::name_of( $post );

		WPCPM_Request::ask_first(
			array(
				'question'     => self::delete_question( $post ),
				'button'       => __( 'Delete for good', 'wpcredits-program-manager' ),
				'nonce_action' => self::ACTION_DELETE . '_' . $post_id,
			)
		);

		$lock = WPCPM_Student_Registration::restore_lock_name( $post_id );
		$held = WPCPM_Lock::take( $lock, WPCPM_Student_Registration::LOCK_TTL );

		if ( '' === $held ) {
			self::leave( 'sreg-busy', $who );
		}

		$deleted = false;

		try {
			wp_cache_delete( $post_id, 'posts' );
			WPCPM_Student_Registration::forget_cached( $post_id );
			$fresh = WPCPM_Student_Registration::registration( $post_id );

			if ( null !== $fresh && WPCPM_Student_Registration::STATE_SPAM === WPCPM_Student_Registration::state_of( $fresh ) ) {
				$deleted = (bool) wp_delete_post( $post_id, true );
			}
		} finally {
			WPCPM_Lock::release( $lock, $held );
		}

		self::leave( $deleted ? 'sreg-deleted' : 'sreg-state', $who );
	}

	/**
	 * What is asked before a registration is deleted.
	 *
	 * @param WP_Post $post The registration.
	 * @return string
	 */
	public static function delete_question( WP_Post $post ): string {
		$name = WPCPM_Student_Registration::name_of( $post );

		return sprintf(
			/* translators: %s: the name on the registration. */
			__( 'Delete the registration of %s for good? It cannot be brought back.', 'wpcredits-program-manager' ),
			'' !== $name ? $name : __( '(no name)', 'wpcredits-program-manager' )
		);
	}

	/**
	 * The notice a try at writing leaves, by what the process answered.
	 *
	 * @param string $answer  What `WPCPM_Student_Registration_Process::process()` answered.
	 * @param int    $post_id The registration.
	 * @return string A key of `messages()`.
	 */
	private static function outcome_status( $answer, $post_id ) {
		if ( WPCPM_Student_Registration::STATE_WAITING === $answer && self::frozen() ) {
			return 'sreg-frozen';
		}

		switch ( $answer ) {
			case WPCPM_Student_Registration::STATE_WRITTEN:
				return self::on_site() && self::unsent( $post_id ) ? 'sreg-written-unsent' : 'sreg-written';
			case WPCPM_Student_Registration::STATE_ACCOUNT:
			case WPCPM_Student_Registration::STATE_ALREADY:
				return 'sreg-settled';
			case WPCPM_Student_Registration::STATE_WAITING:
				return 'sreg-waiting';
			case WPCPM_Student_Registration::STATE_FAILED:
				return 'sreg-failed';
			case 'busy':
				return 'sreg-busy';
		}

		return 'sreg-state';
	}

	/**
	 * Whether the email that tells the student what became of a registration did not go: the day's limit was spent, or
	 * the mail host refused it.
	 *
	 * @param int $post_id The registration.
	 * @return bool
	 */
	private static function unsent( $post_id ) {
		WPCPM_Student_Registration::forget_cached( $post_id );

		$post = WPCPM_Student_Registration::registration( $post_id );

		return null !== $post && in_array( (string) WPCPM_Student_Registration::outcome_of( $post )['mail'], array( 'ceiling', 'failed' ), true );
	}

	/**
	 * Back with a one-shot outcome: to the Registrations view of the Administrator Dashboard or its Overview card when
	 * the press was made there (`WPCPM_Return`), else to the tab, at the view the press was made on.
	 *
	 * @param string $status A key of `messages()`.
	 * @param string $who    The name on the registration, read before a press that deletes it.
	 */
	private static function leave( $status, string $who = '' ) {
		$view = WPCPM_Request::posted_key( self::VIEW_ARG, 'all' );

		WPCPM_Flash::set( self::FLASH, $status );
		WPCPM_Flash::set( self::FLASH_WHO, $who );
		wp_safe_redirect( WPCPM_Return::url( self::view_url( isset( self::views()[ $view ] ) ? $view : 'all' ) ) );
		exit;
	}

	/*
	 * The tab
	 * --------------------------------------------------------------------
	 */

	/**
	 * The Registrations tab: the views with their counts, then the view's registrations, newest
	 * first. The capability is asked here as well as by the screen: every answer a stranger typed is
	 * printed below.
	 */
	public static function render() {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			return;
		}

		$view  = self::current_view();
		$views = self::views();
		// The test institutions' record IDs, read once: their registrations are listed but left out of
		// every count. With none, the queries and the output are what they always were.
		self::$tests = WPCPM_Test_Institutions::test_ids();
		$total       = WPCPM_Student_Registration::count_in( $views[ $view ]['states'], self::$tests );
		$rows        = WPCPM_Student_Registration::in_states( $views[ $view ]['states'], self::LIST_MAX );
		$open        = WPCPM_Student_Registration::count_in( array( WPCPM_Student_Registration::STATE_WAITING, WPCPM_Student_Registration::STATE_FAILED ), self::$tests );
		$drawn       = count( $rows );

		if ( ! empty( self::$tests ) ) {
			$drawn = 0;

			foreach ( $rows as $post ) {
				if ( ! WPCPM_Student_Registration::is_test_registration( $post, self::$tests ) ) {
					++$drawn;
				}
			}
		}

		echo '<div class="wpcpm-card" id="wpcpm-student-registrations">';
		printf( '<h2>%1$s <span class="wpcpm-count">%2$s</span></h2>', esc_html__( 'Student registrations', 'wpcredits-program-manager' ), esc_html( number_format_i18n( $open ) ) );
		// The sentence, then the help link to the job in the guide, which a site with no guide leaves out.
		$help  = WPCPM_Guide_Jobs::link( 'student-registration', __( 'Student registrations', 'wpcredits-program-manager' ) );
		$about = self::on_site()
			? __( 'Students who registered through the form on the site, newest first. A registration becomes a student waiting for a decision on the Students view unless the address is registered already; one that cannot be made waits and is tried again every hour, and after 72 hours shows as Could not be written.', 'wpcredits-program-manager' )
			: __( 'Students who registered through the form on the site, newest first. A registration is written to the Airtable Students table unless the address has an account or is registered already; one Airtable could not take waits and is tried again every hour, and after 72 hours shows as Could not be written.', 'wpcredits-program-manager' );
		echo '<p class="description">' . esc_html( $about ) . ( '' === $help ? '' : ' ' . $help ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in esc_html() and WPCPM_Guide_Jobs::link().

		echo '<ul class="subsubsub">';

		$links = array();

		foreach ( $views as $slug => $about ) {
			$links[] = sprintf(
				'<li class="%1$s"><a href="%2$s"%3$s>%4$s <span class="count">(%5$s)</span></a>',
				esc_attr( $slug ),
				esc_url( self::view_url( $slug ) ),
				$slug === $view ? ' class="current" aria-current="page"' : '',
				esc_html( $about['label'] ),
				esc_html( number_format_i18n( WPCPM_Student_Registration::count_in( $about['states'], self::$tests ) ) )
			);
		}

		echo implode( ' |</li>', $links ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Each link is built escaped above.
		echo '</ul><div class="clear"></div>';

		if ( empty( $rows ) ) {
			echo '<p>' . esc_html__( 'Nothing here.', 'wpcredits-program-manager' ) . '</p></div>';

			return;
		}

		if ( $drawn < $total ) {
			printf(
				'<p class="description">%s</p>',
				esc_html(
					sprintf(
						/* translators: 1: how many registrations are drawn, 2: how many there are. */
						__( 'Showing the newest %1$s of %2$s.', 'wpcredits-program-manager' ),
						number_format_i18n( $drawn ),
						number_format_i18n( $total )
					)
				)
			);
		}

		echo '<ol class="wpcpm-queue">';

		foreach ( $rows as $post ) {
			self::render_row( $post, $view );
		}

		echo '</ol></div>';
	}

	/**
	 * One registration: when its form was sent (`WPCPM_Student_Registration::sent_at()`, which Restore and a confirmation
	 * keep), who, what became of it, then the answers and consent folded.
	 *
	 * An entry filed as already registered with no answers and no name (it is titled for that) is named
	 * by the registration that holds the address, which it links. One that kept its own answers (put
	 * back by the way back, or cut short after its state) is named by them, and still links the holder.
	 *
	 * @param WP_Post $post The registration.
	 * @param string  $view The view to come back to.
	 */
	private static function render_row( WP_Post $post, $view ) {
		$state  = WPCPM_Student_Registration::state_of( $post );
		$first  = self::first_of( $post );
		$shown  = null !== $first && array() === WPCPM_Student_Registration::fields_of( $post ) ? $first : $post;
		$fields = WPCPM_Student_Registration::fields_of( $shown );
		$name   = WPCPM_Student_Registration::name_of( $shown );
		$email  = isset( $fields['email'] ) ? trim( (string) $fields['email'] ) : '';
		$when   = WPCPM_Student_Registration::sent_at( $post );
		$format = (string) get_option( 'date_format', 'F j, Y' );

		printf( '<li class="wpcpm-queue-item" id="%s">', esc_attr( 'wpcpm-sreg-' . (int) $post->ID ) );
		printf(
			'<h3 class="wpcpm-queue-title"><span class="wpcpm-inst-name__text">%1$s</span> <span class="wpcpm-inst-muted">%2$s</span></h3>',
			esc_html( '' !== $name ? $name : __( '(no name)', 'wpcredits-program-manager' ) ),
			esc_html( $email )
		);
		printf(
			'<p class="wpcpm-queue-age">%s</p>',
			esc_html(
				trim( wp_date( $format, $when ) . ' ' . self::institution_of( $fields ) )
			)
		);

		self::render_outcome( $post, $state, $first );
		self::render_folded( $post, $state );
		self::render_presses( $post, $state, $view );

		echo '</li>';
	}

	/**
	 * The registration an `already` entry points at, or null for any other.
	 *
	 * @param WP_Post $post The registration.
	 * @return WP_Post|null
	 */
	public static function first_of( WP_Post $post ) {
		if ( WPCPM_Student_Registration::STATE_ALREADY !== WPCPM_Student_Registration::state_of( $post ) ) {
			return null;
		}

		return WPCPM_Student_Registration::registration( (int) get_post_meta( (int) $post->ID, WPCPM_Student_Registration::META_FIRST, true ) );
	}

	/**
	 * The institution's name, or the stored value where the index no longer holds it.
	 *
	 * @param array      $fields The answers.
	 * @param array|null $tests  The record IDs of the test institutions; null for the ones the tab read.
	 * @return string
	 */
	private static function institution_of( array $fields, ?array $tests = null ) {
		$tests = null === $tests ? self::$tests : $tests;
		$value = isset( $fields['institution'] ) ? trim( (string) $fields['institution'] ) : '';

		if ( '' === $value ) {
			return '';
		}

		$names = WPCPM_Student_Airtable_Row::institution_links();

		$name = isset( $names[ $value ] ) ? (string) $names[ $value ] : $value;

		// A test institution's registration is listed, and its institution reads "(Test)".
		if ( ! empty( $tests ) && ( in_array( $value, $tests, true ) || WPCPM_Sponsors_Index::is_test_name( $value ) ) ) {
			return WPCPM_Test_Institutions::labeled( $name );
		}

		return $name;
	}

	/**
	 * What happened to the registration, in a sentence with its link, then the columns the row left
	 * out and an email that was not sent.
	 *
	 * @param WP_Post      $post  The registration.
	 * @param string       $state Its state.
	 * @param WP_Post|null $first The registration an `already` entry points at.
	 */
	private static function render_outcome( WP_Post $post, $state, $first ) {
		$outcome = WPCPM_Student_Registration::outcome_of( $post );
		$site    = self::on_site();

		echo '<p class="wpcpm-sreg-outcome">';

		switch ( $state ) {
			case WPCPM_Student_Registration::STATE_WRITTEN:
				$key = isset( $outcome['enrollment'] ) && is_scalar( $outcome['enrollment'] ) ? trim( (string) $outcome['enrollment'] ) : '';

				// Once the site keeps the record nothing here says Airtable or links to it: a registration
				// the site made is named by its enrollment's key, one written to Airtable before the move
				// by when it was written.
				if ( $site && '' !== $key ) {
					echo '<strong>' . esc_html__( 'Made an enrollment on the site', 'wpcredits-program-manager' ) . '</strong>';
					self::print_after( esc_html( $key ) );
				} elseif ( $site ) {
					echo '<strong>' . esc_html__( 'Written before the record moved to this site', 'wpcredits-program-manager' ) . '</strong>';
				} else {
					echo '<strong>' . esc_html__( 'Written to Airtable', 'wpcredits-program-manager' ) . '</strong>';
					self::print_after( self::record_link( (string) $outcome['record'] ) );
				}
				break;

			case WPCPM_Student_Registration::STATE_ACCOUNT:
				echo '<strong>' . esc_html__( 'Already has an account', 'wpcredits-program-manager' ) . '</strong>';
				self::print_after( self::account_link( (int) $outcome['user'] ) );
				break;

			case WPCPM_Student_Registration::STATE_ALREADY:
				echo '<strong>' . esc_html__( 'Already registered', 'wpcredits-program-manager' ) . '</strong>';

				$records = array_values( array_filter( array_map( 'strval', (array) $outcome['records'] ) ) );

				if ( $site && 'record' === (string) $outcome['found_on'] ) {
					self::print_after( esc_html__( 'the address already holds a current enrollment.', 'wpcredits-program-manager' ) );
				} elseif ( ! empty( $records ) ) {
					// A Students row found before the move is named, linked, only while Airtable keeps the record.
					self::print_after( $site ? '' : self::record_link( $records[0] ) );
				} elseif ( 'reports' === (string) $outcome['found_on'] ) {
					// Filed before the switch: in site mode no reason names a table of Airtable's.
					self::print_after( $site ? '' : esc_html__( 'the address is on a Students Reports row.', 'wpcredits-program-manager' ) );
				} elseif ( null !== $first ) {
					self::print_after( sprintf( '<a href="%1$s">%2$s</a>', esc_url( '#wpcpm-sreg-' . (int) $first->ID ), esc_html__( 'an earlier registration', 'wpcredits-program-manager' ) ) );
				}
				break;

			case WPCPM_Student_Registration::STATE_WAITING:
				echo '<strong>' . esc_html__( 'Waiting to be written', 'wpcredits-program-manager' ) . '</strong>: ' . esc_html( self::waiting_why( $post ) );

				if ( (int) $outcome['tries'] > 0 ) {
					echo ' ' . esc_html(
						sprintf(
							/* translators: 1: how many tries have been made, 2: the date and time of the last try. */
							_n( 'Tried %1$s time, last on %2$s.', 'Tried %1$s times, last on %2$s.', (int) $outcome['tries'], 'wpcredits-program-manager' ),
							number_format_i18n( (int) $outcome['tries'] ),
							self::time_text( (int) $outcome['tried_at'] )
						)
					);
				}

				if ( '' !== (string) $outcome['error'] ) {
					echo ' ' . esc_html( self::error_text( (string) $outcome['error'], $site, true ) );
				}
				break;

			case WPCPM_Student_Registration::STATE_FAILED:
				echo '<strong>' . esc_html__( 'Could not be written', 'wpcredits-program-manager' ) . '</strong>';

				if ( '' !== (string) $outcome['error'] ) {
					echo ': ' . esc_html( self::error_text( (string) $outcome['error'], $site ) );
				}
				break;

			case WPCPM_Student_Registration::STATE_SPAM:
				echo '<strong>' . esc_html__( 'Spam', 'wpcredits-program-manager' ) . '</strong>';
				break;

			case WPCPM_Student_Registration::STATE_UNCONFIRMED:
				echo '<strong>' . esc_html__( 'Not confirmed yet', 'wpcredits-program-manager' ) . '</strong>: ' . esc_html( self::unconfirmed_line( $post ) );
				break;
		}

		echo '</p>';

		// What an Airtable row left out is about Airtable's base, and is not said once the site keeps the record.
		if ( ! $site && is_array( $outcome['left_out'] ) && array() !== $outcome['left_out'] ) {
			$sentence = WPCPM_Student_Airtable_Row::left_out_sentence( $outcome['left_out'] );

			if ( '' !== $sentence ) {
				printf( '<p class="wpcpm-sreg-leftout">%s</p>', esc_html( $sentence ) );
			}
		}

		$signals = WPCPM_Student_Registration::signals_of( $post );

		if ( in_array( WPCPM_Student_Registration_Process::SIGNAL_MAIL_CEILING, $signals, true ) ) {
			printf( '<p class="wpcpm-sreg-mail">%s</p>', esc_html__( 'The email was not sent: the day\'s limit on emails was reached.', 'wpcredits-program-manager' ) );
		} elseif ( in_array( WPCPM_Student_Registration_Process::SIGNAL_MAIL_FAILED, $signals, true ) ) {
			printf( '<p class="wpcpm-sreg-mail">%s</p>', esc_html__( 'The email could not be handed off.', 'wpcredits-program-manager' ) );
		}
	}

	/**
	 * What will happen to an unconfirmed registration, in a sentence true of it now
	 * (`WPCPM_Student_Registration::link_fate()`), its days in the tab's date format.
	 *
	 * @param WP_Post $post An unconfirmed registration.
	 * @return string
	 */
	public static function unconfirmed_line( WP_Post $post ) {
		$fate   = WPCPM_Student_Registration::link_fate( $post );
		$format = (string) get_option( 'date_format', 'F j, Y' );

		switch ( $fate['fate'] ) {
			case 'works':
				/* translators: %s: the day the link stops working. */
				return sprintf( __( 'The link in the email works until %s.', 'wpcredits-program-manager' ), wp_date( $format, $fate['at'] ) );
			case 'later':
				/* translators: %s: the last day the link can still be sent. */
				return sprintf( __( 'The email with the link is not sent yet. The site tries again every hour until %s.', 'wpcredits-program-manager' ), wp_date( $format, $fate['at'] ) );
			case 'newer':
				/* translators: %s: the day the registration is deleted. */
				return sprintf( __( 'A registration sent later from this address replaces this one, so this one cannot be confirmed. It is deleted on %s.', 'wpcredits-program-manager' ), wp_date( $format, $fate['deleted'] ) );
			case 'ended':
				if ( '' === get_post_meta( (int) $post->ID, WPCPM_Student_Registration::META_CONFIRM, true ) && 'covered' !== ( WPCPM_Student_Registration::outcome_of( $post )['confirm_mail'] ?? '' ) ) {
					/* translators: 1: the last day to confirm, 2: the day the registration is deleted. */
					return sprintf( __( 'It was not confirmed by %1$s; this registration is deleted on %2$s.', 'wpcredits-program-manager' ), wp_date( $format, $fate['at'] ), wp_date( $format, $fate['deleted'] ) );
				}

				/* translators: 1: the day the link ended, 2: the day the registration is deleted. */
				return sprintf( __( 'The link ended on %1$s; this registration is deleted on %2$s.', 'wpcredits-program-manager' ), wp_date( $format, $fate['at'] ), wp_date( $format, $fate['deleted'] ) );
		}

		/* translators: %s: the day the registration is deleted. */
		return sprintf( __( 'The email with the link could not be sent, so this registration cannot be confirmed. It is deleted on %s. The student can send the form again.', 'wpcredits-program-manager' ), wp_date( $format, $fate['deleted'] ) );
	}

	/**
	 * Why a registration waits, in a sentence: held for an Administrator, past the day's 40, or
	 * Airtable has not taken it yet.
	 *
	 * @param WP_Post $post The registration.
	 * @return string
	 */
	private static function waiting_why( WP_Post $post ) {
		if ( self::is_held( $post ) ) {
			return __( 'Held for an Administrator: more than 200 registrations arrived that day.', 'wpcredits-program-manager' );
		}

		if ( in_array( WPCPM_Student_Registration_Process::SIGNAL_SITE_CEILING, WPCPM_Student_Registration::signals_of( $post ), true ) ) {
			return __( 'Past the day\'s limit of 40: the hourly job writes it.', 'wpcredits-program-manager' );
		}

		if ( self::on_site() ) {
			return __( 'The student could not be added yet. The site tries again every hour.', 'wpcredits-program-manager' );
		}

		return __( 'Airtable could not take it yet; it is tried again every hour.', 'wpcredits-program-manager' );
	}

	/**
	 * A try's noted error as the tab prints it. In site mode a refusal of the record is noted by its code
	 * alone, never its own sentence, so the tab says it in a sentence of its own: one for each refusal
	 * that can occur, and the code in brackets for any other. On a waiting row it is followed by when
	 * it is tried again.
	 *
	 * @param string $error   The error noted on the try.
	 * @param bool   $site    Whether the site keeps the record.
	 * @param bool   $waiting Whether the registration waits.
	 * @return string
	 */
	public static function error_text( $error, $site, $waiting = false ) {
		$noted = 1 === preg_match( '/^wpcpm_[a-z_]+\z/', $error );

		// A try made before the site kept the record may have noted Airtable's own answer, which says nothing about why
		// the registration waits now.
		if ( $site && ! $noted && false !== stripos( $error, 'Airtable' ) ) {
			$text = __( 'The registration could not be saved at that moment.', 'wpcredits-program-manager' );

			return $waiting ? $text . ' ' . __( 'It is tried again every hour.', 'wpcredits-program-manager' ) : $text;
		}

		if ( ! $site || ! $noted ) {
			return $error;
		}

		switch ( $error ) {
			case 'wpcpm_person_locked':
				$text = __( 'Somebody else was changing this student\'s record at that moment.', 'wpcredits-program-manager' );
				break;
			case 'wpcpm_enr_current':
				$text = __( 'The address already holds a current enrollment.', 'wpcredits-program-manager' );
				break;
			case 'wpcpm_enr_write':
				$text = __( 'The site could not save the enrollment.', 'wpcredits-program-manager' );
				break;
			default:
				$text = sprintf(
					/* translators: %s: the code of the refusal, as wpcpm_enr_key. */
					__( 'The site could not make the enrollment (%s).', 'wpcredits-program-manager' ),
					$error
				);
		}

		return $waiting ? $text . ' ' . __( 'It is tried again every hour.', 'wpcredits-program-manager' ) : $text;
	}

	/**
	 * Print a link after the outcome's name, if there is one.
	 *
	 * @param string $link Escaped markup, or ''.
	 */
	private static function print_after( $link ) {
		if ( '' !== $link ) {
			echo ': ' . $link; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built escaped by the caller.
		}
	}

	/**
	 * A link to the Students row in Airtable, or its ID where the base cannot be linked to.
	 *
	 * @param string $record The record ID.
	 * @return string Escaped markup, or ''.
	 */
	private static function record_link( $record ) {
		if ( '' === $record ) {
			return '';
		}

		$url = WPCPM_Settings::airtable_record_url( 'students_table', $record );

		if ( '' === $url ) {
			return esc_html( $record );
		}

		return sprintf( '<a href="%1$s" rel="noopener">%2$s</a>', esc_url( $url ), esc_html__( 'the row', 'wpcredits-program-manager' ) );
	}

	/**
	 * A link to the account's edit screen.
	 *
	 * @param int $user_id The account.
	 * @return string Escaped markup, or ''.
	 */
	private static function account_link( $user_id ) {
		if ( $user_id <= 0 ) {
			return '';
		}

		$link = get_edit_user_link( $user_id );

		if ( ! $link ) {
			return '';
		}

		return sprintf( '<a href="%1$s">%2$s</a>', esc_url( $link ), esc_html__( 'the account', 'wpcredits-program-manager' ) );
	}

	/**
	 * A time the way the tab prints one.
	 *
	 * @param int $time Unix time; 0 for none.
	 * @return string
	 */
	private static function time_text( $time ) {
		if ( $time <= 0 ) {
			return '';
		}

		return wp_date( (string) get_option( 'date_format', 'F j, Y' ) . ' ' . (string) get_option( 'time_format', 'g:i a' ), $time );
	}

	/**
	 * The questions of the form with what was answered, in the form's order: the consent apart (`consent_line()`), and the
	 * track only where it was asked, by the name the student saw.
	 *
	 * @param array      $fields The answers.
	 * @param array|null $tests  The record IDs of the test institutions; null for the ones the tab read.
	 * @return array[] Each the question, the answer as plain text, '' for none, and the kind of question it is.
	 */
	public static function answers( array $fields, ?array $tests = null ): array {
		$out = array();

		foreach ( WPCPM_Student_Registration_Form::fields() as $key => $spec ) {
			if ( 'consent' === $spec['type'] ) {
				continue;
			}

			$answer = isset( $fields[ $key ] ) ? $fields[ $key ] : '';

			if ( 'statement' === $spec['type'] ) {
				$text = true === $answer ? __( 'Agreed', 'wpcredits-program-manager' ) : __( 'Not agreed', 'wpcredits-program-manager' );
			} elseif ( 'institution' === $spec['type'] ) {
				$text = self::institution_of( $fields, $tests );
			} elseif ( 'track' === $spec['type'] ) {
				// The track's name as the student saw it, never the posted key (a status). A registration
				// that was never asked has none, and the question is not listed for it.
				$text = isset( $fields['track_name'] ) ? (string) $fields['track_name'] : '';

				if ( '' === trim( $text ) ) {
					continue;
				}
			} else {
				$text = is_array( $answer ) ? implode( ', ', array_map( 'strval', $answer ) ) : (string) $answer;
			}

			$text  = '' === trim( $text ) ? '' : $text;
			$out[] = array( (string) $spec['label'], $text, (string) $spec['type'] );
		}

		return $out;
	}

	/**
	 * What the student agreed to when they sent the form, when, and from where.
	 *
	 * @param WP_Post $post The registration.
	 * @return string Plain text.
	 */
	public static function consent_line( WP_Post $post ): string {
		$consent = WPCPM_Student_Registration::consent_of( $post );

		if ( array() === $consent ) {
			return __( 'No consent is kept.', 'wpcredits-program-manager' );
		}

		return sprintf(
			/* translators: 1: the sentence the student agreed to, 2: when, 3: the address it was agreed from, shortened, 4: the browser. */
			__( 'Agreed to: %1$s Time: %2$s. Address: %3$s. Browser: %4$s.', 'wpcredits-program-manager' ),
			isset( $consent['sentence'] ) ? (string) $consent['sentence'] : '',
			self::time_text( isset( $consent['at'] ) ? (int) $consent['at'] : 0 ),
			isset( $consent['ip'] ) ? (string) $consent['ip'] : '',
			isset( $consent['agent'] ) ? (string) $consent['agent'] : ''
		);
	}

	/**
	 * The answers and the consent, folded under the registration.
	 *
	 * @param WP_Post $post  The registration.
	 * @param string  $state Its state.
	 */
	private static function render_folded( WP_Post $post, $state ) {
		$fields = WPCPM_Student_Registration::fields_of( $post );

		echo '<details class="wpcpm-sreg-details"><summary>' . esc_html__( 'Answers and consent', 'wpcredits-program-manager' ) . '</summary>';

		// An entry filed under an earlier registration keeps none; one a Students row answered keeps them.
		if ( WPCPM_Student_Registration::STATE_ALREADY === $state && array() === $fields ) {
			echo '<p>' . esc_html__( 'No answers are kept for a registration of an address that is registered already.', 'wpcredits-program-manager' ) . '</p>';
		} else {
			echo '<table class="widefat striped wpcpm-list wpcpm-app-answers"><tbody>';

			foreach ( self::answers( $fields ) as $answer ) {
				$cell = '' !== $answer[1] ? nl2br( esc_html( $answer[1] ) ) : '<span class="wpcpm-inst-muted">' . esc_html__( 'no answer', 'wpcredits-program-manager' ) . '</span>';

				printf( '<tr><th scope="row">%1$s</th><td>%2$s</td></tr>', esc_html( $answer[0] ), $cell ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Each cell is built escaped above.
			}

			echo '</tbody></table>';
		}

		echo '<p class="wpcpm-sreg-consent">';

		echo esc_html( self::consent_line( $post ) );

		echo '</p></details>';
	}

	/**
	 * The presses the registration's state allows.
	 *
	 * @param WP_Post $post  The registration.
	 * @param string  $state Its state.
	 * @param string  $view  The view to come back to.
	 */
	private static function render_presses( WP_Post $post, $state, $view ) {
		if ( WPCPM_Student_Registration::STATE_FAILED === $state || ( WPCPM_Student_Registration::STATE_WAITING === $state && self::is_held( $post ) ) ) {
			self::render_form( $post, $view, self::ACTION_WRITE, __( 'Write it now', 'wpcredits-program-manager' ), 'button-primary', '' );
		} elseif ( WPCPM_Student_Registration::STATE_SPAM === $state ) {
			self::render_form( $post, $view, self::ACTION_RESTORE, __( 'Put back', 'wpcredits-program-manager' ), 'button', '' );
			self::render_form(
				$post,
				$view,
				self::ACTION_DELETE,
				__( 'Delete for good', 'wpcredits-program-manager' ),
				'button',
				self::delete_question( $post )
			);
		}
	}

	/**
	 * One press: a form with its own nonce that comes back to the view.
	 *
	 * @param WP_Post $post    The registration.
	 * @param string  $view    The view to come back to.
	 * @param string  $action  The press.
	 * @param string  $label   The button's words.
	 * @param string  $button  The button's class.
	 * @param string  $confirm The question to ask first, or ''.
	 */
	private static function render_form( WP_Post $post, $view, $action, $label, $button, $confirm ) {
		printf(
			'<form class="wpcpm-app-action" method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s"%3$s>',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Working', 'wpcredits-program-manager' ),
			'' !== $confirm ? ' data-wpcpm-confirm="' . esc_attr( $confirm ) . '"' : ''
		);
		wp_nonce_field( $action . '_' . (int) $post->ID );
		printf( '<input type="hidden" name="action" value="%s" />', esc_attr( $action ) );
		printf( '<input type="hidden" name="%1$s" value="%2$d" />', esc_attr( self::FIELD_REGISTRATION ), (int) $post->ID );
		printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::VIEW_ARG ), esc_attr( $view ) );
		printf( '<button type="submit" class="%1$s">%2$s</button>', esc_attr( $button ), esc_html( $label ) );
		echo '</form>';
	}
}
