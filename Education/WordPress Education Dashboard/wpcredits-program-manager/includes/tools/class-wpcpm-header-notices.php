<?php
/**
 * Tool - Header notices.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Writing the audience notices: the Saves, and the screen in wp-admin.
 *
 * Notices are written on the Administrator Dashboard, under Program updates (`WPCPM_Notices_View`). The screen here draws
 * only while the dashboard has no page (`listed()`), so nobody is locked out; its old address opens Notices
 * (`WPCPM_Admin_Redirects`). Both post to `handle_save()`, with the fields and the editor of this class.
 *
 * One editor and one Save button for each audience, each in a form of its own (1.123.58). `wp_editor()` gives each one the
 * classic editor with its media button, so a notice can hold links, images, lists and headings without either page having
 * to provide any of that itself.
 *
 * The editors are deliberately *not* `teeny`. The small editor drops the media button, and
 * the combination of `teeny` with a custom toolbar cancels both the toolbar and the media
 * button - which would leave a notice unable to hold the images the feature was asked for.
 */
class WPCPM_Header_Notices extends WPCPM_Tool {

	/** Nonce action and field name for the save. */
	const NONCE = 'wpcpm_save_notices';

	/** Flash channel for the outcome message. */
	const FLASH = 'notices';

	/** The name and the value the button Remove this notice posts. Without it the same form is a Save. */
	const FIELD_DO = 'wpcpm_notice_do';
	const DO_STOP  = 'stop';

	/**
	 * Tool ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'header-notices';
	}

	/**
	 * Tool name.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'Header notices', 'wpcredits-program-manager' );
	}

	/**
	 * One-line description for the Tools screen.
	 *
	 * @return string
	 */
	public function description() {
		return __( 'Write a notice for one audience: students, mentors, institutions, sponsors or administrators. Each one appears at the top of the page for the people it is addressed to, and for nobody else.', 'wpcredits-program-manager' );
	}

	/**
	 * Out of the menu, of the Tools screen and of the Overview once notices are written on the Administrator Dashboard. It
	 * is still booted, so the dashboard's form posts to it.
	 *
	 * @return bool
	 */
	public function listed() {
		return ! self::on_dashboard();
	}

	/**
	 * Whether notices are written on the Administrator Dashboard: its page is there to hold them.
	 *
	 * @return bool
	 */
	private static function on_dashboard() {
		return class_exists( 'WPCPM_Notices_View' ) && WPCPM_Notices_View::on_dashboard();
	}

	/**
	 * Hooks.
	 */
	public function boot() {
		add_action( 'admin_post_' . self::NONCE, array( $this, 'handle_save' ) );
	}

	/**
	 * Always ready.
	 *
	 * The base class treats "ready" as "Airtable is connected", which every other tool needs
	 * and this one does not - a notice is written by hand and reads nothing.
	 *
	 * @return bool
	 */
	public function is_ready() {
		return true;
	}

	/**
	 * How many notices are live, for the Tools screen.
	 *
	 * @return string
	 */
	public function status_line() {
		$live = 0;

		foreach ( WPCPM_Notices::bodies() as $body ) {
			if ( '' !== $body ) {
				++$live;
			}
		}

		if ( ! $live ) {
			return __( 'No notices are showing.', 'wpcredits-program-manager' );
		}

		return sprintf(
			/* translators: %s: number of notices. */
			_n( '%s notice is showing.', '%s notices are showing.', $live, 'wpcredits-program-manager' ),
			number_format_i18n( $live )
		);
	}

	/**
	 * Persist one audience's notice, when the page it was written on is still current (1.123.58).
	 *
	 * Capability first, then the audience's own nonce. The form posts the fingerprint of the body as
	 * the editor was filled (`wpcpm_drawn_body`):
	 *
	 * - a body posted back as drawn changed nothing, so nothing is written and the person is told the
	 *   notice is saved, as it stands;
	 * - a body the person changed is written while the stored body is still the one drawn, in one step
	 *   (`WPCPM_Notices::replace()`);
	 * - when the stored body changed since, or the site could not write, nothing is written, the typing
	 *   is kept for the redraw and the sentence says so.
	 *
	 * The dashboard's form has a second button, which empties the notice (`stop()`). The other audiences are never written
	 * by this form.
	 */
	public function handle_save() {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		$audience = isset( $_POST['wpcpm_audience'] ) ? sanitize_key( wp_unslash( $_POST['wpcpm_audience'] ) ) : '';

		if ( ! array_key_exists( $audience, WPCPM_Notices::audiences() ) ) {
			wp_die( esc_html__( 'That is not an audience with a notice.', 'wpcredits-program-manager' ), 400 );
		}

		check_admin_referer( 'wpcpm_notice_' . $audience, self::NONCE . '_' . $audience );

		$posted = isset( $_POST['wpcpm_notice_body'] ) && is_string( $_POST['wpcpm_notice_body'] )
			? wp_unslash( $_POST['wpcpm_notice_body'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The body is filtered through wp_kses_post() in WPCPM_Notices::clean().
			: '';
		$drawn  = isset( $_POST['wpcpm_drawn_body'] ) ? sanitize_text_field( wp_unslash( $_POST['wpcpm_drawn_body'] ) ) : '';
		$form   = self::form( $audience );

		// The refusal of an earlier press whose page never drew the form must not fill the box after this one.
		WPCPM_Flash::forget( $form );

		if ( isset( $_POST[ self::FIELD_DO ] ) && self::DO_STOP === sanitize_key( wp_unslash( $_POST[ self::FIELD_DO ] ) ) ) {
			$this->leave( $audience, self::stop( $audience, $drawn, $posted ) );
		}

		$result = WPCPM_Notices::fingerprint( $posted ) === $drawn ? WPCPM_Notices::STORED : WPCPM_Notices::replace( $audience, $posted, $drawn );

		if ( WPCPM_Notices::STORED === $result ) {
			$outcome = '' === WPCPM_Notices::body( $audience ) ? 'notice-saved-empty' : 'notice-saved';
		} else {
			WPCPM_Flash::keep( $form, array( 'body' => $posted ) );

			$outcome = WPCPM_Notices::CHANGED === $result ? 'notice-stale' : 'notice-busy';
		}

		$this->leave( $audience, $outcome );
	}

	/**
	 * Remove one audience's notice, which empties it. It asks once, because the words are lost: with scripts in the
	 * page, without them on a page of its own, whose way back finds what was typed.
	 *
	 * Only the notice the person was looking at is emptied: one that was changed elsewhere since stays, and they are told.
	 *
	 * @param string $audience Audience slug.
	 * @param string $drawn    The fingerprint of the notice the page was drawn with.
	 * @param string $posted   What stands in the editor, unslashed.
	 * @return string The outcome.
	 */
	private static function stop( $audience, $drawn, $posted ) {
		$audiences = WPCPM_Notices::audiences();

		WPCPM_Request::ask_first(
			array(
				'question'     => self::stop_question( $audiences[ $audience ] ),
				'button'       => __( 'Remove this notice', 'wpcredits-program-manager' ),
				'nonce_action' => 'wpcpm_notice_' . $audience,
				'nonce_name'   => self::NONCE . '_' . $audience,
				'back'         => self::on_dashboard() ? WPCPM_Notices_View::edit_url( $audience ) : '',
				'keep'         => static function () use ( $audience, $posted ) {
					WPCPM_Flash::keep( self::form( $audience ), array( 'body' => $posted ) );
				},
			)
		);

		$result = WPCPM_Notices::replace( $audience, '', $drawn );

		if ( WPCPM_Notices::STORED === $result ) {
			return 'notice-stopped';
		}

		return WPCPM_Notices::CHANGED === $result ? 'notice-not-stopped' : 'notice-stop-busy';
	}

	/**
	 * What Remove this notice asks before it empties a notice.
	 *
	 * @param string $who The audience's name.
	 * @return string
	 */
	public static function stop_question( $who ) {
		return sprintf(
			/* translators: %s: the audience, such as Students. */
			__( 'Remove the notice for %s? Its words are deleted.', 'wpcredits-program-manager' ),
			$who
		);
	}

	/**
	 * Go back to the page the notice was written on, which says what the press did.
	 *
	 * @param string $audience Audience slug.
	 * @param string $outcome  What the press did.
	 */
	private function leave( $audience, $outcome ) {
		// A flash rather than a query argument: `?saved=1` stays in the address bar, so
		// reloading the screen reports a save that did not happen.
		WPCPM_Flash::set(
			self::FLASH,
			array(
				'outcome'  => $outcome,
				'audience' => $audience,
			)
		);

		wp_safe_redirect( self::on_dashboard() ? WPCPM_Notices_View::edit_url( $audience ) : $this->admin_url() );
		exit;
	}

	/**
	 * The kept-values form of one audience's notice.
	 *
	 * @param string $audience Audience slug.
	 * @return string
	 */
	private static function form( $audience ) {
		return 'notice:' . $audience;
	}

	/**
	 * What the last press did, for the page it came back to: said once.
	 *
	 * @return array `tone` (success or error) and `text`, plain; empty when there is nothing to say.
	 */
	public static function outcome() {
		$flash     = WPCPM_Flash::take( self::FLASH );
		$audiences = WPCPM_Notices::audiences();

		if ( ! is_array( $flash ) || ! isset( $flash['outcome'], $flash['audience'], $audiences[ $flash['audience'] ] ) ) {
			return array();
		}

		$tone = 'success';

		switch ( $flash['outcome'] ) {
			case 'notice-saved':
				/* translators: %s: the audience, such as Students. */
				$text = __( 'The notice for %s is saved.', 'wpcredits-program-manager' );
				break;
			case 'notice-saved-empty':
				/* translators: %s: the audience, such as Students. */
				$text = __( 'The notice for %s is saved empty, so nothing shows.', 'wpcredits-program-manager' );
				break;
			case 'notice-stopped':
				/* translators: %s: the audience, such as Students. */
				$text = __( 'The notice for %s is removed.', 'wpcredits-program-manager' );
				break;
			case 'notice-stale':
				$tone = 'error';
				/* translators: %s: the audience, such as Students. */
				$text = __( 'The notice for %s was not saved: it was changed elsewhere after this page was opened. Your text is still in the box: check it against the notice as it is now, and save again.', 'wpcredits-program-manager' );
				break;
			case 'notice-not-stopped':
				$tone = 'error';
				/* translators: %s: the audience, such as Students. */
				$text = __( 'The notice for %s was not removed: it was changed elsewhere after this page was opened. Read it as it is now, and remove it again if you still want to.', 'wpcredits-program-manager' );
				break;
			case 'notice-busy':
				$tone = 'error';
				/* translators: %s: the audience, such as Students. */
				$text = __( 'The notice for %s was not saved: the site could not write it just now. Your text is still in the box, so press Save this notice again.', 'wpcredits-program-manager' );
				break;
			case 'notice-stop-busy':
				$tone = 'error';
				/* translators: %s: the audience, such as Students. */
				$text = __( 'The notice for %s was not removed: the site could not write it just now. Press Remove this notice again.', 'wpcredits-program-manager' );
				break;
			default:
				return array();
		}

		return array(
			'tone' => $tone,
			'text' => sprintf( $text, $audiences[ $flash['audience'] ] ),
		);
	}

	/**
	 * The fields of one audience's form: where it posts, whose notice it is, the notice it was drawn with and its nonce.
	 *
	 * @param string $slug Audience slug.
	 * @param string $body The stored notice.
	 */
	public static function fields( $slug, $body ) {
		printf( '<input type="hidden" name="action" value="%s" />', esc_attr( self::NONCE ) );
		printf( '<input type="hidden" name="wpcpm_audience" value="%s" />', esc_attr( $slug ) );
		// The fingerprint is of the stored body, not of the typing drawn back, so a Save after a refusal is a deliberate one.
		printf( '<input type="hidden" name="wpcpm_drawn_body" value="%s" />', esc_attr( WPCPM_Notices::fingerprint( $body ) ) );
		// A field of its own for each form, so the five nonce fields do not share one id.
		wp_nonce_field( 'wpcpm_notice_' . $slug, self::NONCE . '_' . $slug );
	}

	/**
	 * What the editor is filled with: the words a refused press kept, once, or the stored notice.
	 *
	 * @param string $slug Audience slug.
	 * @param string $body The stored notice.
	 * @return string
	 */
	public static function typed( $slug, $body ) {
		$kept = WPCPM_Flash::kept( self::form( $slug ) );

		return isset( $kept['values']['body'] ) && is_string( $kept['values']['body'] ) ? $kept['values']['body'] : $body;
	}

	/**
	 * The id of an audience's editor, and of its row in the list on the dashboard, so an old link to one still lands.
	 *
	 * Lowercase letters and underscores only: TinyMCE is initialized by that id, and a hyphen in it breaks the editor
	 * rather than degrading it.
	 *
	 * @param string $slug Audience slug.
	 * @return string
	 */
	public static function editor_id( $slug ) {
		return 'wpcpm_notice_' . $slug;
	}

	/**
	 * One audience's editor, the same on both pages.
	 *
	 * @param string $slug  Audience slug.
	 * @param string $typed What it is filled with (`typed()`).
	 */
	public static function editor( $slug, $typed ) {
		wp_editor(
			$typed,
			self::editor_id( $slug ),
			array(
				'textarea_name' => 'wpcpm_notice_body',
				'textarea_rows' => 6,
				'media_buttons' => true,
				'teeny'         => false,
				'quicktags'     => true,
				'tinymce'       => true,
				// Bare lines are paragraphs, in the editor as on the page. Core would ask the post the editor stands on, and
				// the dashboard is a post made of blocks, for which it answers no.
				'wpautop'       => true,
			)
		);
	}

	/**
	 * Render the tool's screen.
	 */
	public function render_admin_page() {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		echo '<div class="wrap wpcpm-wrap">';
		echo '<h1>' . esc_html( $this->label() ) . '</h1>';
		echo '<p class="wpcpm-lede">' . esc_html( $this->description() ) . '</p>';

		$said = self::outcome();

		if ( $said ) {
			printf(
				'<div class="notice %1$s"><p>%2$s</p></div>',
				'error' === $said['tone'] ? 'notice-error' : 'notice-success is-dismissible',
				esc_html( $said['text'] )
			);
		}

		printf(
			'<div class="wpcpm-card"><p class="description">%s</p></div>',
			esc_html__( 'Empty a notice to stop it showing; there is no separate switch. Anyone in two audiences sees both notices, so an administrator who also mentors gets the mentor notice as well as the administrator one.', 'wpcredits-program-manager' )
		);

		$bodies = WPCPM_Notices::bodies();

		foreach ( WPCPM_Notices::audiences() as $slug => $label ) {
			$body = isset( $bodies[ $slug ] ) ? $bodies[ $slug ] : '';

			// One form for each audience, so a Save writes that audience alone.
			printf( '<form method="post" action="%s">', esc_url( admin_url( 'admin-post.php' ) ) );
			self::fields( $slug, $body );

			echo '<div class="wpcpm-card">';

			// A plain `h2`: the admin stylesheet styles `.wpcpm-card h2`, so a card heading
			// with its own class would go unstyled.
			printf(
				'<h2><label for="%1$s">%2$s</label></h2>',
				esc_attr( self::editor_id( $slug ) ),
				esc_html( $label )
			);

			printf(
				'<p class="description">%s</p>',
				'' === $body
					? esc_html__( 'Not showing.', 'wpcredits-program-manager' )
					: '<strong>' . esc_html__( 'Showing now.', 'wpcredits-program-manager' ) . '</strong>'
			);

			self::editor( $slug, self::typed( $slug, $body ) );

			submit_button( __( 'Save this notice', 'wpcredits-program-manager' ), 'primary', 'submit', true, array( 'id' => 'wpcpm-save-notice-' . $slug ) );

			echo '</div>';
			echo '</form>';
		}

		echo '</div>';
	}
}
