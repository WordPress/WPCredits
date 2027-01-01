<?php
/**
 * Administrator Dashboard - the Emails view's page of one email.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One email of the Emails view (`WPCPM_Emails_View`), at `?wpcpm_view=emails&wpcpm_emails_one=<id>`.
 *
 * The page opens to be read: who gets the email, what sends it and when it was last edited, what can be done about it, and
 * the email as it is sent now, filled with example values and ending with the footer. **Edit the text** opens the boxes, on
 * an address of its own.
 *
 * The signature and footer has the same two pages, at `?wpcpm_view=emails&wpcpm_emails=footer`: it is the block every
 * email ends with, so it has no subject, and its page is one of the view's three.
 *
 * It draws and never writes: what an email says is `WPCPM_Mail_Templates`', and the presses are the tool's
 * (`WPCPM_Emails`). A stored text can hold a private link, so it is printed on this page and nowhere else.
 */
final class WPCPM_Email_Page_View {

	/**
	 * Draw one email's page.
	 *
	 * @param array    $frame `WPCPM_Emails_View::render()`'s, complete.
	 * @param string   $id    The email, one of `WPCPM_Mail_Templates::all()`.
	 * @param string[] $list  What the list was narrowed to on the way here, for the way back.
	 * @param bool     $edit  Whether the boxes are asked for.
	 */
	public static function render( array $frame, string $id, array $list, bool $edit = false ): void {
		if ( $edit ) {
			self::render_editing( $frame, $id, $list );

			return;
		}

		$entry = WPCPM_Mail_Templates::get( $id );
		$state = WPCPM_Mail_Templates::state( $id );
		$back  = '<a href="' . esc_url( WPCPM_Emails_View::url( '', '', false, $list ) ) . '">' . esc_html__( 'Back to Email texts', 'wpcredits-program-manager' ) . '</a>';

		WPCPM_Emails_View::render_head( $frame, WPCPM_UI::breakable( (string) $entry['label'] ), $back );
		printf( '<h2 class="screen-reader-text">%s</h2>', esc_html( $entry['label'] ) );

		self::render_facts(
			array(
				array(
					'label' => __( 'Who gets it', 'wpcredits-program-manager' ),
					'value' => WPCPM_Emails_View::audience_label( (string) $entry['audience'] ),
				),
			),
			$state,
			array(
				array(
					'label' => __( 'What sends it', 'wpcredits-program-manager' ),
					'value' => (string) $entry['trigger'],
					'wide'  => true,
				),
			)
		);

		self::render_reading( $id, $state, self::ships( $id ), $list );
	}

	/**
	 * Draw the signature and footer's page.
	 *
	 * @param array $frame `WPCPM_Emails_View::render()`'s, complete.
	 * @param bool  $edit  Whether its box is asked for.
	 */
	public static function render_footer( array $frame, bool $edit = false ): void {
		$id = WPCPM_Mail_Templates::FOOTER;

		if ( $edit ) {
			self::render_editing( $frame, $id, array() );

			return;
		}

		$state = WPCPM_Mail_Templates::state( $id );
		$about = esc_html__( 'Every email listed here ends with this block, under a line of two hyphens. WordPress\'s own emails and those of the Two Factor plugin do not have it.', 'wpcredits-program-manager' );

		WPCPM_Emails_View::render_head( $frame, esc_html__( 'Emails', 'wpcredits-program-manager' ), '' );
		WPCPM_Emails_View::render_links( WPCPM_Emails_View::PAGE_FOOTER );
		echo WPCPM_UI::intro( '', '', '', trim( $about . ' ' . WPCPM_Guide_Jobs::link( 'email-footer', __( 'Signature and footer', 'wpcredits-program-manager' ) ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.

		self::render_facts( array(), $state, array() );
		self::render_reading( $id, $state, self::ships( $id ), array() );
	}

	/*
	 * Reading
	 * --------------------------------------------------------------------
	 */

	/**
	 * What is known of the text, side by side, then what an Administrator has to know about its edit. When it was last
	 * edited says where it stands too: a text nobody edited is the original, and an edit an update touched has its tag.
	 *
	 * @param array[] $before The facts before it, as `WPCPM_UI::facts()` takes them.
	 * @param array   $state  What `WPCPM_Mail_Templates::state()` answered.
	 * @param array[] $after  The facts after it.
	 */
	private static function render_facts( array $before, array $state, array $after ): void {
		$edited = WPCPM_Mail_Templates::STATE_SHIPPED === $state['state'] ? __( 'Never, this is the original text', 'wpcredits-program-manager' ) : WPCPM_Emails_View::edited_by( $state );
		$facts  = array(
			array(
				'label' => __( 'Last edited', 'wpcredits-program-manager' ),
				'html'  => esc_html( $edited ) . ( WPCPM_Emails_View::needs_look( $state ) ? ' ' . WPCPM_Emails_View::state_words( $state ) : '' ),
			),
		);

		echo WPCPM_UI::facts( array_merge( $before, $facts, $after ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::facts() and in state_words().

		$warning = self::warning( $state );

		if ( '' !== $warning ) {
			echo WPCPM_UI::intro( $warning ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
		}
	}

	/**
	 * What an Administrator has to know about an edit an update set aside, or whose original it changed.
	 *
	 * @param array $state What `WPCPM_Mail_Templates::state()` answered.
	 * @return string Not escaped; '' for a text that is sent as it stands.
	 */
	private static function warning( array $state ): string {
		if ( WPCPM_Mail_Templates::STATE_SET_ASIDE === $state['state'] ) {
			return $state['reason'] . ' ' . __( 'The original text is sent until the edit is saved again in a form this email can use.', 'wpcredits-program-manager' );
		}

		if ( WPCPM_Mail_Templates::STATE_CHANGED === $state['state'] ) {
			return __( 'An update changed the original text since this edit was saved. Your edit is still the one sent; the new original is at the end of this page, to compare. Saving your edit again clears this.', 'wpcredits-program-manager' );
		}

		return '';
	}

	/**
	 * What can be done about the text, then the email as it is sent now with nothing else in its card, what there is to know
	 * about it, and at the end, for one that holds an edit, the original to compare and the way back to it.
	 *
	 * @param string   $id    The email.
	 * @param array    $state What `WPCPM_Mail_Templates::state()` answered.
	 * @param array    $ships The original text: `subject` and `body`.
	 * @param string[] $list  What the list was narrowed to on the way here.
	 */
	private static function render_reading( string $id, array $state, array $ships, array $list ): void {
		$footer = WPCPM_Mail_Templates::FOOTER === $id;
		$sent   = self::sent_now( $id );
		$edit   = WPCPM_UI::button(
			array(
				'label' => __( 'Edit the text', 'wpcredits-program-manager' ),
				'kind'  => 'primary',
				'href'  => WPCPM_Emails_View::url( '', $id, true, $list ),
			)
		);

		echo '<div class="wpcpm-emails__presses">' . $edit; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::button().
		self::render_press(
			$id,
			WPCPM_Emails::ACTION_TEST,
			$list,
			array(
				'label' => __( 'Send me a test', 'wpcredits-program-manager' ),
				'kind'  => 'secondary',
				'busy'  => __( 'Working', 'wpcredits-program-manager' ),
				'says'  => $footer
					? __( 'Sends an email that ends with this block as it is saved now, filled with example values and marked [Test], to your own address and to nobody else.', 'wpcredits-program-manager' )
					: __( 'Sends this email as it is saved now, filled with example values and marked [Test], to your own address and to nobody else.', 'wpcredits-program-manager' ),
			)
		);
		echo '</div><div class="wpcpm-emails__groups">';

		$card = array(
			'id'    => 'wpcpm-email-sent',
			'title' => __( 'As it is sent now', 'wpcredits-program-manager' ),
		);

		echo WPCPM_UI::card_open( $card ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::card_open().
		self::render_text( $sent['subject'], $sent['body'] );
		echo WPCPM_UI::card_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup.

		self::render_notes( $id, $state, $sent['body'] );

		if ( WPCPM_Mail_Templates::STATE_SHIPPED !== $state['state'] ) {
			self::shipped_open( $state );
			self::render_text( (string) $ships['subject'], (string) $ships['body'] );
			self::render_press(
				$id,
				WPCPM_Emails::ACTION_RESTORE,
				$list,
				array(
					'label' => __( 'Restore the original', 'wpcredits-program-manager' ),
					'kind'  => 'danger',
					'busy'  => __( 'Restoring', 'wpcredits-program-manager' ),
					'asks'  => __( 'Restore the original? Your edit is dropped, and the original text is sent from now on.', 'wpcredits-program-manager' ),
					'says'  => __( 'Your text is deleted and cannot be brought back. The original text is sent from now on. This sends nothing.', 'wpcredits-program-manager' ),
					'posts' => array( WPCPM_Emails::FIELD_EDIT_AT => (string) $state['at'] ),
				)
			);
			echo WPCPM_UI::card_close( true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup.
		}

		echo '</div>';
	}

	/**
	 * What there is to know about the sample, under its card: that its values are examples, in which language each person gets
	 * a text nobody edited, and whose page the link at its end is. Under the signature and footer's, the page each kind of
	 * person is given, and the contact address.
	 *
	 * @param string $id    The email.
	 * @param array  $state What `WPCPM_Mail_Templates::state()` answered.
	 * @param string $body  The body as the card shows it.
	 */
	private static function render_notes( string $id, array $state, string $body ): void {
		$footer = WPCPM_Mail_Templates::FOOTER === $id;
		$says   = array( $footer ? __( 'It is shown under a line of text, with example values.', 'wpcredits-program-manager' ) : __( 'It is shown with example values.', 'wpcredits-program-manager' ) );

		if ( in_array( $state['state'], array( WPCPM_Mail_Templates::STATE_SHIPPED, WPCPM_Mail_Templates::STATE_SET_ASIDE ), true ) ) {
			$says[] = self::language( $id );
		}

		if ( ! $footer && self::ends_with_one_of_many( $id, $body ) ) {
			$says[] = __( 'The dashboard link in it is each person\'s own.', 'wpcredits-program-manager' );
		}

		echo '<div class="wpcpm-emails__note">' . WPCPM_UI::intro( implode( ' ', $says ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().

		if ( $footer ) {
			self::render_dashboards();
			self::render_contact();
		}

		echo '</div>';
	}

	/**
	 * Whether a sample ends with the dashboard of one kind of person although the email goes to several, each of whom is
	 * given their own: in the footer, or in the text, whose own `{dashboard_link}` leaves the footer's out.
	 *
	 * @param string $id   The email.
	 * @param string $body The body as the card shows it, the footer at its end.
	 * @return bool
	 */
	private static function ends_with_one_of_many( string $id, string $body ): bool {
		if ( '' !== (string) WPCPM_Mail_Templates::get( $id )['audience'] ) {
			return false;
		}

		$link = (string) WPCPM_Mail_Templates::footer_examples( $id )['dashboard_link'];
		$end  = strrpos( $body, "\n-- " );

		if ( '' === $link ) {
			return false;
		}

		return ( false !== $end && false !== strpos( $body, $link, $end ) ) || false !== strpos( WPCPM_Mail_Templates::text_of( $id )['body'], '{dashboard_link}' );
	}

	/**
	 * The contact address the footer names, and the way to change it. The links to this tool's settings open at `#settings`:
	 * its one setting is said here and changed on its card.
	 */
	private static function render_contact(): void {
		$contact = WPCPM_Mail_Templates::program_contact();
		$fact    = array(
			'label' => __( 'Contact address', 'wpcredits-program-manager' ),
			'html'  => sprintf(
				'<span id="settings">%1$s</span> %2$s',
				esc_html( '' === $contact ? __( 'None is set, so the footer leaves out the sentence that names it.', 'wpcredits-program-manager' ) : $contact ),
				WPCPM_Settings_View::link( 'mail-contact', __( 'Change the contact address', 'wpcredits-program-manager' ) )
			),
			'wide'  => true,
		);

		echo WPCPM_UI::facts( array( $fact ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::facts() and above.
	}

	/**
	 * In which language each person gets a text nobody edited. An applicant's email and an invitation to join an
	 * institution go to an address, which has no language of its own, so `WPCPM_Mail` builds them in the site's.
	 *
	 * @param string $id The email.
	 * @return string Not escaped.
	 */
	private static function language( string $id ): string {
		$entry = WPCPM_Mail_Templates::get( $id );

		if ( null !== $entry && ( WPCPM_Mail_Catalog::TYPE_APPLICANT === $entry['audience'] || 0 === strpos( $id, 'institution-invite' ) ) ) {
			return __( 'Everybody gets it in the site\'s language.', 'wpcredits-program-manager' );
		}

		return __( 'Each person gets it in the language they chose, where there is a translation. Somebody with no account gets it in the site\'s language.', 'wpcredits-program-manager' );
	}

	/**
	 * Whose footer the page shows, and what `{dashboard_link}` links to for each kind of person whose page is published: an
	 * Administrator who reads the Administrator Dashboard in it knows that everybody else is given their own page.
	 */
	private static function render_dashboards(): void {
		$pages = WPCPM_Mail_Templates::dashboard_pages();
		$whose = esc_html__( 'The preview and Send me a test show the footer as an Administrator gets it.', 'wpcredits-program-manager' );
		$none  = __( 'Somebody with no account, such as an applicant, gets no dashboard link, and its line is left out.', 'wpcredits-program-manager' );

		if ( array() === $pages ) {
			echo WPCPM_UI::intro( '', '', '', $whose . ' ' . esc_html( $none ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped here and above.

			return;
		}

		$whose .= ' ' . sprintf(
			/* translators: %s: the placeholder {dashboard_link}, shown as code. */
			esc_html__( 'In each email, %s links to the recipient\'s own page, unless the email names that page already:', 'wpcredits-program-manager' ),
			'<code>{dashboard_link}</code>'
		);

		echo WPCPM_UI::intro( '', '', '', $whose ) . '<ul class="wpcpm-emails__dashboards">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.

		foreach ( $pages as $page ) {
			printf(
				'<li>%s</li>',
				sprintf(
					/* translators: 1: a kind of person, such as Students, 2: the full name of their page, such as Student Report Card, 3: the page's address. */
					esc_html__( '%1$s: %2$s, %3$s', 'wpcredits-program-manager' ),
					esc_html( $page['who'] ),
					esc_html( $page['page'] ),
					'<a href="' . esc_url( $page['url'] ) . '">' . esc_html( $page['url'] ) . '</a>'
				)
			);
		}

		echo '</ul>' . WPCPM_UI::intro( $none ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
	}

	/**
	 * Open the fold of the original text: open while an update changed it since the edit was saved, so the two are compared.
	 *
	 * @param array $state What `WPCPM_Mail_Templates::state()` answered.
	 */
	private static function shipped_open( array $state ): void {
		$fold = WPCPM_UI::card_open(
			array(
				'id'    => 'wpcpm-email-shipped',
				'title' => __( 'The original text', 'wpcredits-program-manager' ),
				'folds' => true,
				'open'  => WPCPM_Mail_Templates::STATE_CHANGED === $state['state'],
			)
		);

		echo $fold; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::card_open().
	}

	/**
	 * The email as a recipient of its audience would read it: the text that goes out, filled with the example values, and
	 * the footer. The signature and footer is shown under a line of text, as its test sends it.
	 *
	 * @param string $id The email.
	 * @return string[] `subject` and `body`.
	 */
	private static function sent_now( string $id ): array {
		if ( WPCPM_Mail_Templates::FOOTER === $id ) {
			return array(
				'subject' => '',
				'body'    => (string) WPCPM_Mail_Templates::add_footer( __( 'The text of the email.', 'wpcredits-program-manager' ), null, 'footer-test', WPCPM_Mail_Templates::footer_examples( 'footer-test' ) ),
			);
		}

		$mail = WPCPM_Mail_Templates::render( $id, WPCPM_Mail_Templates::example_values( $id ) );

		return array(
			'subject' => (string) $mail['subject'],
			'body'    => (string) WPCPM_Mail_Templates::add_footer( $mail['body'], null, $id, WPCPM_Mail_Templates::footer_examples( $id ) ),
		);
	}

	/**
	 * A text of an email's to read: its subject, when it has one, and its body, with its lines as they are.
	 *
	 * @param string $subject The subject, or ''.
	 * @param string $body    The body.
	 */
	private static function render_text( string $subject, string $body ): void {
		if ( '' !== $subject ) {
			printf( '<p class="wpcpm-emails__subject"><strong>%1$s</strong> %2$s</p>', esc_html__( 'Subject:', 'wpcredits-program-manager' ), self::still( $subject ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in still().
		}

		printf( '<pre class="wpcpm-emails__text">%s</pre>', self::still( $body ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in still().
	}

	/**
	 * A button that is a form of its own and posts the email's id, with what it does said beside it, and the way back to
	 * this page.
	 *
	 * @param string   $id     The email.
	 * @param string   $action The admin-post action, which its nonce is made for.
	 * @param string[] $list   What the list was narrowed to on the way here.
	 * @param array    $press  `label`, `kind`, `busy` (what it says while the press is on its way), `says` (what it does)
	 *                         and optionally `asks` (a question to ask first, where the browser runs scripts) and `posts`
	 *                         (what else it posts, name => value).
	 */
	private static function render_press( string $id, string $action, array $list, array $press ): void {
		printf(
			'<form method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s"%3$s>',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr( $press['busy'] ),
			isset( $press['asks'] ) ? ' data-wpcpm-confirm="' . esc_attr( $press['asks'] ) . '"' : ''
		);
		self::hidden( $id, $action, $list, $press['posts'] ?? array() );

		$button = WPCPM_UI::button(
			array(
				'label' => $press['label'],
				'kind'  => $press['kind'],
				'type'  => 'submit',
			)
		);

		echo WPCPM_UI::actions( array( $button ), $press['says'] ) . '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
	}

	/*
	 * Editing
	 * --------------------------------------------------------------------
	 */

	/**
	 * The boxes of one email, with what may stand in them beside them, and under them, for an email that holds an edit, the
	 * original text to compare. The test and Restore the original are on the page that is read: here nothing is pressed but
	 * Save.
	 *
	 * @param array    $frame `WPCPM_Emails_View::render()`'s, complete.
	 * @param string   $id    The email.
	 * @param string[] $list  What the list was narrowed to on the way here.
	 */
	private static function render_editing( array $frame, string $id, array $list ): void {
		$ships = self::ships( $id );
		$state = WPCPM_Mail_Templates::state( $id );
		$read  = WPCPM_Emails_View::url( '', $id, false, $list );
		$back  = WPCPM_Mail_Templates::FOOTER === $id ? __( 'Back to Signature and footer', 'wpcredits-program-manager' ) : __( 'Back to the email', 'wpcredits-program-manager' );
		$back  = '<a href="' . esc_url( $read ) . '">' . esc_html( $back ) . '</a>';

		WPCPM_Emails_View::render_head( $frame, WPCPM_UI::breakable( $ships['label'] ), $back );
		printf( '<h2 class="screen-reader-text">%s</h2>', esc_html( $ships['label'] ) );

		$warning = self::warning( $state );

		if ( '' !== $warning ) {
			echo WPCPM_UI::intro( $warning ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
		}

		echo '<div class="wpcpm-emails__groups"><div class="wpcpm-emails__edit"><div>';
		self::render_boxes( $id, $ships, $list, $read );

		// Right under the boxes, on a phone too, where the placeholders come after them.
		if ( '1' === ( WPCPM_Typed_Text::kept( WPCPM_Emails::kept_form( $id ) )[ WPCPM_Emails::KEPT_STALE ] ?? '' ) ) {
			self::render_saved_now( $id, $state, $ships );
		}

		echo '</div>';
		self::render_placeholders( $ships['placeholders'] );
		echo '</div>';

		if ( WPCPM_Mail_Templates::STATE_SHIPPED !== $state['state'] ) {
			self::shipped_open( $state );
			self::render_text( $ships['subject'], $ships['body'] );
			echo WPCPM_UI::card_close( true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup.
		}

		echo '</div>';
	}

	/**
	 * The email as it is saved now, under boxes that hold what a save lost to somebody else's, or what was typed on a page
	 * opened before the site was updated: the edit as it was typed, or the original while there is none. The boxes' next Save
	 * replaces it, so it is read before.
	 *
	 * @param string $id    The email.
	 * @param array  $state What `WPCPM_Mail_Templates::state()` answered.
	 * @param array  $ships `ships()`'s answer.
	 */
	private static function render_saved_now( string $id, array $state, array $ships ): void {
		$edit = WPCPM_Mail_Templates::edit( $id );
		$says = null === $edit
			? __( 'This is the original text. Compare it with your words in the boxes: the next Save replaces it.', 'wpcredits-program-manager' )
			/* translators: %s: when the email was saved and by whom, such as "3 Dec 2026, 10:00, by Ida Example". */
			: sprintf( __( 'Saved %s. Compare it with your words in the boxes: the next Save replaces it.', 'wpcredits-program-manager' ), WPCPM_Emails_View::edited_by( $state ) );
		$card = array(
			'id'    => 'wpcpm-email-now',
			'title' => __( 'As it is saved now', 'wpcredits-program-manager' ),
		);

		echo WPCPM_UI::card_open( $card ) . WPCPM_UI::intro( $says ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
		self::render_text(
			null === $edit ? $ships['subject'] : WPCPM_Typed_Text::typed_text( $edit['subject'] ),
			null === $edit ? $ships['body'] : WPCPM_Typed_Text::typed_text( $edit['body'] )
		);
		echo WPCPM_UI::card_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup.
	}

	/**
	 * An email's original: its text in the site's language, which an edit is written from and compared with,
	 * and the rest in the reader's.
	 *
	 * @param string $id The email.
	 * @return array `label`, `subject`, `body` and `placeholders` (name => what the registry holds for each).
	 */
	private static function ships( string $id ): array {
		$footer = WPCPM_Mail_Templates::FOOTER === $id;
		$entry  = $footer ? array() : WPCPM_Mail_Templates::get( $id );
		$text   = WPCPM_Mail_Templates::original( $id );

		return array(
			'label'        => $footer ? __( 'Signature and footer', 'wpcredits-program-manager' ) : (string) $entry['label'],
			'subject'      => (string) $text['subject'],
			'body'         => (string) $text['body'],
			'placeholders' => $footer ? WPCPM_Mail_Templates::footer_placeholders() : $entry['placeholders'],
		);
	}

	/**
	 * The form: the boxes, what Save does, then Save and the way out. Save is its only button, so Enter in Subject presses it. The signature
	 * and footer has one box.
	 *
	 * @param string   $id    The email.
	 * @param array    $ships `ships()`'s answer.
	 * @param string[] $list  What the list was narrowed to on the way here.
	 * @param string   $read  The address of the page that is read, for Cancel.
	 */
	private static function render_boxes( string $id, array $ships, array $list, string $read ): void {
		$footer = WPCPM_Mail_Templates::FOOTER === $id;
		$edit   = WPCPM_Mail_Templates::edit( $id );
		$typed  = self::typed( $id, $edit, $ships );
		$says   = ( $footer ? __( 'It counts for every email from the next one on. Saving sends nothing.', 'wpcredits-program-manager' ) : __( 'It counts from the next email on. Saving sends nothing.', 'wpcredits-program-manager' ) )
			. ' ' . __( 'Once you change the original words, their translations stop: everybody gets your text as you wrote it, whatever language they read.', 'wpcredits-program-manager' );
		$boxes  = $footer
			? self::body_box( $ships['label'], 5, $typed['body'] )
			: self::subject_box( $typed['subject'] ) . self::body_box( __( 'Body', 'wpcredits-program-manager' ), 18, $typed['body'] );
		$card   = array(
			'id'    => 'wpcpm-email-edit',
			'title' => __( 'Edit the text', 'wpcredits-program-manager' ),
		);
		$save   = WPCPM_UI::button(
			array(
				'label' => __( 'Save', 'wpcredits-program-manager' ),
				'kind'  => 'primary',
				'type'  => 'submit',
			)
		);
		$leave  = WPCPM_UI::button(
			array(
				'label' => __( 'Cancel', 'wpcredits-program-manager' ),
				'kind'  => 'secondary',
				'href'  => $read,
			)
		);

		echo WPCPM_UI::card_open( $card ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::card_open().
		printf(
			'<form method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s">',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Saving', 'wpcredits-program-manager' )
		);
		self::hidden(
			$id,
			WPCPM_Emails::ACTION_SAVE,
			$list,
			array(
				WPCPM_Emails::FIELD_EDIT_AT => (string) self::drawn_from( $id, $edit ),
				WPCPM_Emails::FIELD_BOXES   => '1',
			)
		);

		echo $boxes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in still() and in WPCPM_UI::field().
		echo WPCPM_UI::intro( $says ) . WPCPM_UI::actions( array( $save, $leave ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
		echo '</form>' . WPCPM_UI::card_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup.
	}

	/**
	 * The `at` of the edit the boxes are drawn from: with a typing kept from boxes drawn before, still theirs, so a save by
	 * somebody else since then stops the next one.
	 *
	 * @param string     $id   The email.
	 * @param array|null $edit `WPCPM_Mail_Templates::edit()`'s answer.
	 * @return int 0 for none.
	 */
	private static function drawn_from( string $id, ?array $edit ): int {
		$kept = WPCPM_Typed_Text::kept( WPCPM_Emails::kept_form( $id ) )[ WPCPM_Emails::KEPT_BASE ] ?? '';

		if ( is_string( $kept ) && '' !== $kept ) {
			return (int) $kept;
		}

		return null === $edit ? 0 : (int) $edit['at'];
	}

	/**
	 * What the boxes are drawn with: the typing a refused save kept, once, or the edit as it is stored, or the original text.
	 *
	 * @param string     $id    The email.
	 * @param array|null $edit  `WPCPM_Mail_Templates::edit()`'s answer.
	 * @param array      $ships `ships()`'s answer.
	 * @return string[] `subject` and `body`, as they are to be read in the boxes; not escaped.
	 */
	private static function typed( string $id, ?array $edit, array $ships ): array {
		$kept = WPCPM_Typed_Text::kept( WPCPM_Emails::kept_form( $id ) );

		if ( isset( $kept['body'] ) && is_string( $kept['body'] ) ) {
			return array(
				'subject' => isset( $kept['subject'] ) && is_string( $kept['subject'] ) ? $kept['subject'] : '',
				'body'    => $kept['body'],
			);
		}

		if ( null !== $edit ) {
			return array(
				'subject' => WPCPM_Typed_Text::typed_text( $edit['subject'] ),
				'body'    => WPCPM_Typed_Text::typed_text( $edit['body'] ),
			);
		}

		return $ships;
	}

	/**
	 * The Subject box. It is drawn empty and its text put in by `still()`: WordPress runs short codes in attributes too.
	 *
	 * @param string $subject The text, not escaped.
	 * @return string Escaped markup.
	 */
	private static function subject_box( string $subject ): string {
		$box = WPCPM_UI::field(
			array(
				'id'    => 'wpcpm-email-subject',
				'name'  => 'subject',
				'label' => __( 'Subject', 'wpcredits-program-manager' ),
				'attrs' => array( 'maxlength' => WPCPM_Mail_Templates::SUBJECT_MAX ),
			)
		);

		return str_replace( ' value=""', ' value="' . self::still( $subject ) . '"', $box );
	}

	/**
	 * The box of the text. It is drawn empty and its text put in by `still()`, so a save stores what was read in it.
	 *
	 * @param string $label The box's label.
	 * @param int    $rows  Its lines.
	 * @param string $body  The text, not escaped.
	 * @return string Escaped markup.
	 */
	private static function body_box( string $label, int $rows, string $body ): string {
		$box = WPCPM_UI::field(
			array(
				'id'    => 'wpcpm-email-body',
				'name'  => 'body',
				'label' => $label,
				'type'  => 'textarea',
				'rows'  => $rows,
				'attrs' => array( 'maxlength' => WPCPM_Mail_Templates::BODY_MAX ),
			)
		);

		return str_replace( '</textarea>', self::still( $body ) . '</textarea>', $box );
	}

	/**
	 * What may stand in the boxes: each placeholder with what it means, its example and whether the email needs it, by itself
	 * or as one of two, and what becomes of one that has no value.
	 *
	 * @param array $placeholders Name => what the registry holds for each.
	 */
	private static function render_placeholders( array $placeholders ): void {
		$card = array(
			'id'    => 'wpcpm-email-placeholders',
			'title' => __( 'Placeholders', 'wpcredits-program-manager' ),
		);

		echo WPCPM_UI::card_open( $card ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::card_open().
		echo WPCPM_UI::intro( __( 'Each one is replaced by its value as the email is sent. A sentence whose placeholders are all empty is left out, and so is a line left with nothing on it, together with a line ending in a colon directly above it that holds no placeholder. A sentence ends at a full stop followed by a space; a question or exclamation mark does not end one.', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
		echo WPCPM_UI::list_open( array( 'facts' => 'under' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup.

		$examples = WPCPM_Mail_Templates::examples_of( $placeholders );

		foreach ( $placeholders as $name => $about ) {
			$need    = empty( $about['required'] ) ? '' : __( 'Required', 'wpcredits-program-manager' );
			$need    = empty( $about['one_of'] ) ? $need : __( 'One of these is required', 'wpcredits-program-manager' );
			$example = '' === $examples[ $name ] ? __( 'Empty here', 'wpcredits-program-manager' ) : WPCPM_Typed_Text::one_line( $examples[ $name ] );
			$row     = array(
				'name_html' => '<code>{' . esc_html( $name ) . '}</code>',
				'mark'      => '' === $need ? '' : ' <span class="wpcpm-emails__need">' . esc_html( $need ) . '</span>',
				'facts'     => array( (string) $about['means'] ),
				/* translators: %s: the value a placeholder has in the preview and in a test. */
				'note'      => sprintf( __( 'Example: %s', 'wpcredits-program-manager' ), $example ),
			);

			echo WPCPM_UI::row( $row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::row() and here.
		}

		echo WPCPM_UI::list_close() . WPCPM_UI::card_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup.
	}

	/*
	 * Both
	 * --------------------------------------------------------------------
	 */

	/**
	 * What every form of the page carries: its nonce, its action, the email, and the way back; and what else it posts.
	 *
	 * @param string   $id     The email.
	 * @param string   $action The admin-post action.
	 * @param string[] $list   What the list was narrowed to on the way here.
	 * @param string[] $posts  What else the form posts, name => value.
	 */
	private static function hidden( string $id, string $action, array $list, array $posts = array() ): void {
		echo WPCPM_UI::nonce( $action ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::nonce().
		printf( '<input type="hidden" name="action" value="%s" />', esc_attr( $action ) );
		printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( WPCPM_Emails::FIELD ), esc_attr( $id ) );
		WPCPM_Return::view_field( WPCPM_Emails_View::VIEW, '', WPCPM_Mail_Templates::FOOTER === $id ? WPCPM_Emails_View::PAGE_FOOTER : '', $list );

		foreach ( $posts as $name => $value ) {
			printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( $name ), esc_attr( $value ) );
		}
	}

	/**
	 * A text written so that nothing WordPress does to a page's blocks changes it.
	 *
	 * The dashboard is a block, and WordPress makes the quotation marks, dashes and dots of every block's text typographic
	 * (`wptexturize()`, which skips a `pre` and not a `textarea`), runs short codes and corrects one spelling of its own
	 * name (`capital_P_dangit()`). In a box, a text changed so would be saved so. Every character those filters look for is
	 * written as its number, which a browser reads as the character itself; that escapes the text too.
	 *
	 * @param string $text The text.
	 * @return string Escaped markup.
	 */
	public static function still( string $text ): string {
		$text = (string) preg_replace_callback(
			'/[^A-Za-wyz0-9 \r\n\t\x80-\xFF]/',
			static function ( $found ) {
				return '&#' . ord( $found[0] ) . ';';
			},
			wp_check_invalid_utf8( $text )
		);

		return str_replace( 'Wordpress', 'Word&#112;ress', $text ); // phpcs:ignore WordPress.WP.CapitalPDangit.MisspelledInText -- The misspelling this keeps as it was typed.
	}
}
