<?php
/**
 * Tool - Emails.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The site's emails: what they say, the signature and footer under them, and the log of what was sent.
 *
 * The pages are the Administrator Dashboard's (`WPCPM_Emails_View`), and the tool holds their presses: Save, Restore the
 * original and Send me a test. It is in wp-admin's menu and on the **Tools** screen only while the dashboard has no page
 * (`listed()`), and draws the same pages there, so nobody is locked out; its old addresses lead to the new ones
 * (`WPCPM_Admin_Redirects`).
 *
 * What an email says, and the edits, are the template registry's (`WPCPM_Mail_Templates`), which every email reads as it is
 * sent, so a site that filters this tool out of `wpcpm_tools` loses the pages and keeps sending its emails as they were
 * last saved. The recording, the table's creation and upgrade, the daily cleanup and the privacy tools' hooks boot from
 * the plugin's bootstrap (`WPCPM_Mail_Log::init()`), so the log is kept all the same.
 */
class WPCPM_Emails extends WPCPM_Tool {

	/** Admin-post action of Save. */
	const ACTION_SAVE = 'wpcpm_email_save';

	/** Admin-post action of Restore the original. */
	const ACTION_RESTORE = 'wpcpm_email_restore';

	/** Send me a test, a form of its own: sends the email as it is saved, to the presser alone. */
	const ACTION_TEST = 'wpcpm_email_test';

	/** The field each form names its email in: a template's id, or the footer's. */
	const FIELD = 'wpcpm_email';

	/**
	 * The hidden field of the Save form and of Restore the original: the `at` of the edit the page showed, 0 for none, so
	 * that neither is done to an edit the person has not seen.
	 */
	const FIELD_EDIT_AT = 'wpcpm_edit_at';

	/**
	 * The mark of the boxes, a hidden field of the Save form that posts '1'. A page opened before the site was updated posts
	 * none, and what language its text was drawn in is not known: nothing is stored and nothing sent for it.
	 */
	const FIELD_BOXES = 'wpcpm_boxes';

	/** Beside a typing kept for the boxes: '1' when the email is shown under them as it is saved now, to compare. */
	const KEPT_STALE = 'stale';

	/** Beside a typing kept for the boxes: the `at` of the edit they were drawn from, or '' for the one stored now. */
	const KEPT_BASE = 'base';

	/**
	 * The name of the second button the Save form had in wp-admin, Send me a test, which posts `test` under it. Only a page
	 * opened before the site was updated can still post it.
	 */
	const THEN = 'wpcpm_then';

	/** The flash channel the buttons leave their notice on. */
	const FLASH = 'emails';

	/**
	 * Tool ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'emails';
	}

	/**
	 * Tool name.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'Emails', 'wpcredits-program-manager' );
	}

	/**
	 * One-line description for the Tools screen.
	 *
	 * @return string
	 */
	public function description() {
		return __( 'Read and edit the texts of the site\'s emails, change the signature and footer they end with, and see every email the site sent in the last 30 days.', 'wpcredits-program-manager' );
	}

	/**
	 * Always ready: the log needs no connection, and says itself when its table is missing.
	 *
	 * @return bool
	 */
	public function is_ready() {
		return true;
	}

	/**
	 * How many emails the log holds for the last 30 days, or that it is not ready yet.
	 *
	 * @return string
	 */
	public function status_line() {
		if ( ! WPCPM_Mail_Log::exists() ) {
			return __( 'The email log is not ready yet.', 'wpcredits-program-manager' );
		}

		$count = WPCPM_Mail_Log::count_since( gmdate( 'Y-m-d H:i:s', time() - WPCPM_Mail_Log::KEEP_DAYS * DAY_IN_SECONDS ) );

		return sprintf(
			/* translators: %s: number of emails. */
			_n( '%s email in the last 30 days.', '%s emails in the last 30 days.', $count, 'wpcredits-program-manager' ),
			number_format_i18n( $count )
		);
	}

	/**
	 * Hooks: the pages' three presses. Nothing else: the log boots on its own, and every email reads the registry as it
	 * is sent.
	 */
	public function boot() {
		add_action( 'admin_post_' . self::ACTION_SAVE, array( $this, 'handle_save' ) );
		add_action( 'admin_post_' . self::ACTION_RESTORE, array( $this, 'handle_restore' ) );
		add_action( 'admin_post_' . self::ACTION_TEST, array( $this, 'handle_test' ) );
	}

	/**
	 * In wp-admin's menu and on the Tools screen only while the Administrator Dashboard has no page to hold the pages.
	 *
	 * @return bool
	 */
	public function listed() {
		return ! WPCPM_Admin_Redirects::emails_moved();
	}

	/**
	 * The tool's screen, while the dashboard has no page: the same pages as there, drawn as the dashboard draws them, at
	 * this screen's address (`WPCPM_Emails_View::url()`).
	 */
	public function render_admin_page() {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		WPCPM_UI::enter( 'administrator' );

		try {
			echo '<div class="wrap wpcpm-wrap wpcpm-wrap--emails wpcpm-administrator--emails">';
			WPCPM_Emails_View::render( array( 'page_name' => '<h1 class="screen-reader-text">' . esc_html( $this->label() ) . '</h1>' ) );
			echo '</div>';
		} finally {
			WPCPM_UI::leave();
		}
	}

	/**
	 * The name a refused save of an email keeps its typing under (`WPCPM_Typed_Text::keep()`).
	 *
	 * @param string $id The email's id.
	 * @return string
	 */
	public static function kept_form( $id ) {
		return 'email:' . $id;
	}

	/**
	 * The email a press names, when it is one the screen edits: a template of the registry's, or the
	 * footer; '' for anything else.
	 *
	 * @return string
	 */
	private static function posted_email() {
		$id = WPCPM_Request::posted_key( self::FIELD );

		return WPCPM_Mail_Templates::FOOTER === $id || null !== WPCPM_Mail_Templates::get( $id ) ? $id : '';
	}

	/**
	 * What each of the two forms asks first: the right to manage the program, then the nonce.
	 *
	 * @param string $action The button's admin-post action.
	 */
	private static function verify( $action ) {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		check_admin_referer( $action );
	}

	/**
	 * Queue the notice a press leaves, and go back to where it was made: the email's own page, with the list behind it as it
	 * stood, or the signature and footer's; the list for an email the site does not have. A form that names no way back, of a
	 * page opened before the tool moved, lands on the same pages.
	 *
	 * @param string $id   The email, or ''.
	 * @param string $type The notice's kind: success, info or error.
	 * @param string $text Its sentence.
	 * @param string $outcome The refusal's name when it has one, such as `email-stale`.
	 * @param bool   $boxes   Whether the press left typing to go on with, so the email's boxes are open.
	 */
	private function back( $id, $type, $text, $outcome = '', $boxes = false ) {
		$flash = array(
			'type' => $type,
			'text' => $text,
		);

		if ( '' !== $outcome ) {
			$flash['outcome'] = $outcome;
		}

		WPCPM_Flash::set( self::FLASH, $flash );

		wp_safe_redirect( self::way_back( $id, $boxes ) );
		exit;
	}

	/**
	 * The page a press comes back to.
	 *
	 * @param string $id    The email, or ''.
	 * @param bool   $boxes Whether to open its boxes.
	 * @return string Not escaped.
	 */
	private static function way_back( $id, $boxes = false ) {
		$list = (string) WPCPM_Return::url( WPCPM_Emails_View::url() );

		if ( '' === $id ) {
			return $list;
		}

		$page = WPCPM_Mail_Templates::FOOTER === $id ? array( WPCPM_Emails_View::ARG_SHOW => WPCPM_Emails_View::PAGE_FOOTER ) : array( WPCPM_Emails_View::ARG_ONE => $id );

		if ( $boxes ) {
			$page[ WPCPM_Emails_View::ARG_DO ] = WPCPM_Emails_View::DO_EDIT;
		}

		return (string) add_query_arg( $page, $list );
	}

	/**
	 * Save: store the edit, or refuse it, store nothing, and keep what was typed for the boxes, as every form of the
	 * plugin keeps a refused typing. A press from a page opened before the site was updated stores nothing and sends
	 * nothing: its typing goes into the boxes of today, with the email as it is saved now under them.
	 */
	public function handle_save() {
		self::verify( self::ACTION_SAVE );

		$id   = self::posted_email();
		$test = 'test' === WPCPM_Request::posted_key( self::THEN );

		if ( '' === $id ) {
			$this->back( '', 'error', $test ? __( 'Nothing was sent: the site has no such email.', 'wpcredits-program-manager' ) : __( 'Nothing was saved: the site has no such email.', 'wpcredits-program-manager' ) );
		}

		$footer  = WPCPM_Mail_Templates::FOOTER === $id;
		$subject = $footer ? null : WPCPM_Request::posted_raw( 'subject' );
		$body    = WPCPM_Request::posted_raw( 'body' );
		$base_at = WPCPM_Request::posted_text( self::FIELD_EDIT_AT, null );

		WPCPM_Typed_Text::forget( self::kept_form( $id ) );

		if ( null === $base_at || '1' !== WPCPM_Request::posted_key( self::FIELD_BOXES ) ) {
			self::keep_typing( $id, $subject, $body );

			$this->back(
				$id,
				'error',
				$test
					? __( 'Nothing was sent: the site was updated while the page was open. Your wording is still in the boxes: check it against the text as it is now, press Save or Cancel, and then Send me a test on the page that opens.', 'wpcredits-program-manager' )
					: __( 'Nothing was saved: the site was updated while the page was open. Your wording is still in the boxes: check it against the text as it is now, and press Save again.', 'wpcredits-program-manager' ),
				'',
				true
			);
		}

		$saved = WPCPM_Mail_Templates::save( $id, $subject, $body, get_current_user_id(), (int) $base_at );

		if ( is_wp_error( $saved ) ) {
			$stale = 'wpcpm_edit_stale' === $saved->get_error_code();
			$says  = $stale && null === WPCPM_Mail_Templates::edit( $id )
				? __( 'Nothing was saved: this email went back to its original text after you opened it. Your wording is still in the boxes: check it against the email as it is now, and save again.', 'wpcredits-program-manager' )
				: $saved->get_error_message();

			self::keep_typing( $id, $subject, $body, $stale ? null : (int) $base_at );

			$this->back( $id, 'error', $says, $stale ? 'email-stale' : '', true );
		}

		if ( WPCPM_Mail_Templates::STATE_SHIPPED === WPCPM_Mail_Templates::state( $id )['state'] ) {
			$this->back( $id, 'success', __( 'Saved. These are the original words, so the original text goes on being sent.', 'wpcredits-program-manager' ) );
		}

		$this->back( $id, 'success', $footer ? __( 'Saved. Every email ends with the signature and footer as you wrote it from now on.', 'wpcredits-program-manager' ) : __( 'Saved. The email is sent as you wrote it from now on.', 'wpcredits-program-manager' ) );
	}

	/**
	 * Restore the original: drop the edit the page showed, after the question the button asks. A browser that did not ask
	 * it, with scripts off, is asked on a page of its own, which posts the same edit on.
	 *
	 * Another edit than that one is never dropped: `WPCPM_Mail_Templates::restore()` checks it as it drops it, so one saved
	 * while the question stood is safe too. A page opened before the site was updated names no edit, and drops none.
	 */
	public function handle_restore() {
		self::verify( self::ACTION_RESTORE );

		$id = self::posted_email();

		if ( '' === $id ) {
			$this->back( '', 'error', __( 'Nothing was restored: the site has no such email.', 'wpcredits-program-manager' ) );
		}

		$edit    = WPCPM_Mail_Templates::edit( $id );
		$base_at = WPCPM_Request::posted_text( self::FIELD_EDIT_AT, null );

		if ( null !== $edit && null === $base_at ) {
			$this->back( $id, 'error', __( 'Nothing was restored: the site was updated while the page was open. This is the text as it is now: to go back to the original, press Restore the original again.', 'wpcredits-program-manager' ) );
		}

		// Nobody is asked about an edit they have not seen: over another one `restore()` says who made it.
		if ( null !== $edit && (int) $base_at === $edit['at'] ) {
			WPCPM_Request::ask_first(
				array(
					'question'     => sprintf(
						/* translators: %s: an email's name, or "Signature and footer". */
						__( 'Restore the original of "%s"? Your edit is deleted and cannot be brought back, and the original text is sent from now on. This sends nothing.', 'wpcredits-program-manager' ),
						WPCPM_Mail_Templates::FOOTER === $id ? __( 'Signature and footer', 'wpcredits-program-manager' ) : WPCPM_Mail_Templates::get( $id )['label']
					),
					'button'       => __( 'Restore the original', 'wpcredits-program-manager' ),
					'nonce_action' => self::ACTION_RESTORE,
					'back'         => self::way_back( $id ),
				)
			);
		}

		$restored = WPCPM_Mail_Templates::restore( $id, (int) $base_at );

		if ( is_wp_error( $restored ) ) {
			$this->back( $id, 'error', $restored->get_error_message(), 'wpcpm_edit_stale' === $restored->get_error_code() ? 'email-stale' : '' );
		}

		if ( $restored ) {
			$this->back( $id, 'success', __( 'The original text is back, and is sent from now on.', 'wpcredits-program-manager' ) );
		}

		$this->back( $id, 'info', __( 'There was no edit to restore: the original text is already the one sent.', 'wpcredits-program-manager' ) );
	}

	/**
	 * Send me a test, a form of its own that posts the email's id and nothing else: the email as it is
	 * saved, to the address of the Administrator who pressed and to nobody else. It stores nothing.
	 */
	public function handle_test() {
		self::verify( self::ACTION_TEST );

		$id = self::posted_email();

		if ( '' === $id ) {
			$this->back( '', 'error', __( 'Nothing was sent: the site has no such email.', 'wpcredits-program-manager' ) );
		}

		$this->send_saved( $id );
	}

	/**
	 * Send the email as it is saved, filled with its example values, to the Administrator who pressed, and say where it
	 * went. The address is their account's, whatever the press posted.
	 *
	 * @param string $id The email's id, or `WPCPM_Mail_Templates::FOOTER`.
	 */
	private function send_saved( $id ) {
		$me = wp_get_current_user();

		if ( $me instanceof WP_User && $me->exists() && WPCPM_Mail_Templates::send_test( $id, $me ) ) {
			$this->back(
				$id,
				'success',
				sprintf(
					/* translators: %s: the Administrator's own email address. */
					__( 'The test is on its way to your own address, %s.', 'wpcredits-program-manager' ),
					$me->user_email
				)
			);
		}

		$this->back( $id, 'error', __( 'The test could not be sent: whatever handles mail on this site refused it, so the real email would not arrive either.', 'wpcredits-program-manager' ) );
	}

	/**
	 * Keep what was typed in the boxes for them to be drawn with again, once and whole, over the limit too, as every form of
	 * the plugin keeps a refused typing.
	 *
	 * With it goes the edit the boxes were drawn from, so that a save by somebody else in the meantime still stops the next
	 * Save. Without one, the page shows the email as it is saved now under the boxes (`KEPT_STALE`), and that is the edit the
	 * next Save replaces.
	 *
	 * @param string      $id      The email's id, or `WPCPM_Mail_Templates::FOOTER`.
	 * @param string|null $subject The subject as posted; null for the footer.
	 * @param string      $body    The body as posted.
	 * @param int|null    $base_at The `at` of the edit the boxes were drawn from, 0 for none; null when it is another one by
	 *                             now, or not known.
	 */
	private static function keep_typing( $id, $subject, $body, $base_at = null ) {
		$base_at = (string) $base_at;

		WPCPM_Typed_Text::keep(
			self::kept_form( $id ),
			array(
				'subject'        => (string) $subject,
				'body'           => (string) $body,
				self::KEPT_STALE => '' === $base_at ? '1' : '',
				self::KEPT_BASE  => $base_at,
			),
			array(
				'subject'        => WPCPM_Typed_Text::typed_room( (string) $subject, WPCPM_Mail_Templates::SUBJECT_MAX ),
				'body'           => WPCPM_Typed_Text::typed_room( (string) $body, WPCPM_Mail_Templates::BODY_MAX ),
				self::KEPT_STALE => 1,
				self::KEPT_BASE  => strlen( $base_at ),
			)
		);
	}
}
