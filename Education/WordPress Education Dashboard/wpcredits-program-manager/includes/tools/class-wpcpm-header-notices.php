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
 * One editor and one Save button for each notice, each in a form of its own (1.123.58). `wp_editor()` gives each one the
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

	/** The field that says which notice of the audience a form is for: its number, or `A_NEW`. */
	const FIELD_ID = 'wpcpm_notice_id';
	const A_NEW    = 'new';

	/** The field of a notice's last day. */
	const FIELD_UNTIL = 'wpcpm_notice_until';

	/** The field that holds the fingerprint of the words a form was drawn with. */
	const FIELD_WORDS = 'wpcpm_drawn_words';

	/** The field of a Remove button on another notice's page: the notice of the page it stands on, or `A_NEW`. */
	const FIELD_THEN = 'wpcpm_notice_then';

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
	 * Out of the menu and of the Tools screen once notices are written on the Administrator Dashboard. It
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
		return self::count_line();
	}

	/**
	 * How many notices show now, for all audiences together, as a sentence.
	 *
	 * @return string
	 */
	public static function count_line(): string {
		$live = 0;

		foreach ( array_keys( WPCPM_Notices::audiences() ) as $slug ) {
			$live += count( WPCPM_Notices::showing( WPCPM_Notices::all( $slug ) ) );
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
	 * Persist one notice, when the page it was written on is still current (1.123.58).
	 *
	 * Capability first, then the audience's own nonce. The form posts which notice it is for, and a mark of what it was
	 * drawn with (`wpcpm_drawn_body`):
	 *
	 * - a notice posted back as it is stored changed nothing, so nothing is written and the person is told the notice is
	 *   saved, as it stands;
	 * - one the person changed is written while the stored one is still the one drawn, in one step (`WPCPM_Notices::write()`);
	 * - a last day that has passed, or is no day, is refused, unless it is the one an ended notice has already;
	 * - when the stored notice changed since, two show already, or the site could not write, nothing is written, the typing
	 *   is kept for the redraw and the sentence says so.
	 *
	 * The form has a second button, which removes the notice (`stop()`). The other audiences are never written by this form.
	 * A form that names no notice was drawn by a version from before there could be two, for the one there was.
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
		$until  = isset( $_POST[ self::FIELD_UNTIL ] ) && is_string( $_POST[ self::FIELD_UNTIL ] ) ? trim( sanitize_text_field( wp_unslash( $_POST[ self::FIELD_UNTIL ] ) ) ) : '';
		$drawn  = isset( $_POST['wpcpm_drawn_body'] ) ? sanitize_text_field( wp_unslash( $_POST['wpcpm_drawn_body'] ) ) : '';
		$words  = isset( $_POST[ self::FIELD_WORDS ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::FIELD_WORDS ] ) ) : '';
		$asked  = isset( $_POST[ self::FIELD_ID ] ) ? sanitize_key( wp_unslash( $_POST[ self::FIELD_ID ] ) ) : '';
		$before = ! isset( $_POST[ self::FIELD_ID ] );
		$id     = self::number( $asked );

		if ( $before ) {
			$one = WPCPM_Notices::one( $audience );
			$id  = $one ? $one['id'] : null;
		}

		// The refusal of an earlier press whose page never drew the form must not fill the box after this one.
		WPCPM_Flash::forget( self::form( $audience, $id ) );

		if ( isset( $_POST[ self::FIELD_DO ] ) && self::DO_STOP === sanitize_key( wp_unslash( $_POST[ self::FIELD_DO ] ) ) ) {
			$then = isset( $_POST[ self::FIELD_THEN ] ) ? sanitize_key( wp_unslash( $_POST[ self::FIELD_THEN ] ) ) : null;

			$this->stop( $audience, $id, $drawn, $words, $before, $then );
		}

		$typed = array(
			'body'  => $posted,
			'until' => $until,
		);
		$empty = '' === WPCPM_Notices::clean( $posted );
		$wrong = $empty || $before ? '' : self::day_problem( $audience, $id, $until );

		if ( '' !== $wrong || ( $empty && null === $id && ! $before ) ) {
			$why = '' === $wrong ? array() : array( 'until' => self::day_refusals()[ $wrong ] );
			// One removed elsewhere has no page to come back to.
			$id = self::number_now( $audience, $id, $words );

			WPCPM_Flash::keep( self::form( $audience, $id ), $typed, $why );
			$this->leave( $audience, '' === $wrong ? 'notice-no-words' : $wrong, self::page_of( $audience, $id ) );
		}

		if ( $before ) {
			$result = WPCPM_Notices::replace( $audience, $posted, $drawn );
			$one    = WPCPM_Notices::one( $audience );
			$id     = $one ? $one['id'] : null;
			$until  = $one ? $one['until'] : '';
		} elseif ( $empty ) {
			// An emptied box takes the notice away as its button does: one that shows again under a later number is not gone.
			$result = WPCPM_Notices::remove( $audience, $id, $drawn, $words );
		} else {
			list( $result, $id ) = WPCPM_Notices::write( $audience, $id, $posted, $until, $drawn );
		}

		if ( WPCPM_Notices::STORED === $result ) {
			$this->leave( $audience, $empty ? 'notice-saved-empty' : 'notice-saved', $empty ? self::list_page() : self::page_of( $audience, $id ), $until );
		}

		$outcomes = array(
			WPCPM_Notices::FULL    => 'notice-full',
			WPCPM_Notices::CHANGED => null === $id && ! $before ? 'notice-others' : 'notice-stale',
		);
		$outcome  = isset( $outcomes[ $result ] ) ? $outcomes[ $result ] : 'notice-busy';

		if ( 'notice-stale' === $outcome && null !== $id ) {
			$id = self::number_now( $audience, $id, $words );
			// Removed elsewhere: its page is gone too, so the typing goes to the page a notice is written on.
			$outcome = null === $id ? 'notice-gone' : $outcome;
		}

		WPCPM_Flash::keep( self::form( $audience, $id ), $typed );
		$this->leave( $audience, $outcome, self::page_of( $audience, $id ) );
	}

	/**
	 * A notice's number as a form or an address gives it.
	 *
	 * @param string $given What was given.
	 * @return int|null Null for a new notice, and for anything that is no number.
	 */
	public static function number( string $given ): ?int {
		return 1 === preg_match( '/^\d{1,15}\z/', $given ) ? (int) $given : null;
	}

	/**
	 * The number a notice has now, for the page a press on it comes back to.
	 *
	 * @param string   $audience Audience slug.
	 * @param int|null $id       The number the page was drawn with, or null for a new one.
	 * @param string   $words    `WPCPM_Notices::fingerprint()` of the words it was drawn with.
	 * @return int|null Null for a new one, and for one that is gone.
	 */
	private static function number_now( string $audience, ?int $id, string $words ): ?int {
		return null === $id ? null : WPCPM_Notices::number_now( WPCPM_Notices::all( $audience ), $id, $words );
	}

	/**
	 * What is wrong with a last day, as the outcome that says so. An ended notice may keep the day it has, so its words can be
	 * put right.
	 *
	 * @param string   $audience Audience slug.
	 * @param int|null $id       The notice's number, or null for a new one.
	 * @param string   $until    What was posted.
	 * @return string '' for nothing.
	 */
	private static function day_problem( string $audience, ?int $id, string $until ): string {
		if ( '' === $until ) {
			return '';
		}

		if ( '' === WPCPM_Notices::day( $until ) ) {
			return 'notice-day-wrong';
		}

		$one = null === $id ? null : WPCPM_Notices::one( $audience, $id );

		return WPCPM_Notices::ended( $until ) && ( null === $one || $until !== $one['until'] ) ? 'notice-day-past' : '';
	}

	/**
	 * What stands under the field of a last day that was refused, by the outcome.
	 *
	 * @return array<string, string>
	 */
	private static function day_refusals(): array {
		return array(
			'notice-day-past'  => __( 'This day has passed. Choose today or a later day, or leave it empty.', 'wpcredits-program-manager' ),
			/* translators: %s: today's date, such as 2027-01-31. */
			'notice-day-wrong' => sprintf( __( 'Write the day like %s, or leave it empty.', 'wpcredits-program-manager' ), wp_date( 'Y-m-d', time() ) ),
		);
	}

	/**
	 * Remove one notice. It asks once, because the words are lost: with scripts in the page, without them on a page of its
	 * own, whose way back finds what was typed.
	 *
	 * Only the notice the person was looking at is removed: one that was changed elsewhere since stays, and they are told.
	 *
	 * @param string      $audience Audience slug.
	 * @param int|null    $id       The notice's number.
	 * @param string      $drawn    The mark of the notice the page was drawn with.
	 * @param string      $words    The fingerprint of its words then.
	 * @param bool        $before   Whether the form was drawn by a version from before there could be two.
	 * @param string|null $then     The notice whose page the button stands on, or `A_NEW`, when that is another one's.
	 */
	private function stop( string $audience, ?int $id, string $drawn, string $words, bool $before, ?string $then ) {
		$from = self::page_of( $audience, null === $then ? $id : self::number( $then ) );
		$one  = null === $id ? null : WPCPM_Notices::one( $audience, $id );

		WPCPM_Request::ask_first(
			array(
				'question'     => self::stop_question( $audience, $one ),
				'button'       => __( 'Remove this notice', 'wpcredits-program-manager' ),
				'nonce_action' => 'wpcpm_notice_' . $audience,
				'nonce_name'   => self::NONCE . '_' . $audience,
				'back'         => self::on_dashboard() ? $from : '',
				'keep'         => static function () use ( $audience, $id, $then ) {
					// A button on another notice's page stands in a form with no box.
					if ( null === $then ) {
						WPCPM_Flash::keep(
							self::form( $audience, $id ),
							array(
								'body'  => WPCPM_Request::posted_raw( 'wpcpm_notice_body' ),
								'until' => WPCPM_Request::posted_text( self::FIELD_UNTIL ),
							)
						);
					}
				},
			)
		);

		if ( $before ) {
			$result = WPCPM_Notices::replace( $audience, '', $drawn );
		} else {
			$result = null === $id ? WPCPM_Notices::STORED : WPCPM_Notices::remove( $audience, $id, $drawn, $words );
		}

		if ( WPCPM_Notices::STORED === $result ) {
			$this->leave( $audience, 'notice-stopped', null === $then ? self::list_page() : $from );
		}

		if ( WPCPM_Notices::CHANGED === $result && null === $then ) {
			$from = self::page_of( $audience, self::number_now( $audience, $id, $words ) ?? $id );
		}

		$this->leave( $audience, WPCPM_Notices::CHANGED === $result ? 'notice-not-stopped' : 'notice-stop-busy', $from );
	}

	/**
	 * What Remove this notice asks before it removes one. Where a group has more than one, its first words say which.
	 *
	 * @param string     $audience Audience slug.
	 * @param array|null $one      The notice.
	 * @return string
	 */
	public static function stop_question( string $audience, ?array $one ): string {
		$who = WPCPM_Notices::audiences()[ $audience ];

		if ( null === $one || count( WPCPM_Notices::all( $audience ) ) < 2 || ! class_exists( 'WPCPM_Notices_View' ) ) {
			return sprintf(
				/* translators: %s: the audience, such as Students. */
				__( 'Remove the notice for %s? Its words are deleted.', 'wpcredits-program-manager' ),
				$who
			);
		}

		return sprintf(
			/* translators: 1: the audience, such as Students. 2: the notice's first words. */
			__( 'Remove the notice for %1$s that starts "%2$s"? Its words are deleted.', 'wpcredits-program-manager' ),
			$who,
			WPCPM_Notices_View::first_words( $one['body'] )
		);
	}

	/**
	 * The page a notice is written on, where a press on it comes back to.
	 *
	 * @param string   $audience Audience slug.
	 * @param int|null $id       The notice's number, or null for a new one.
	 * @return string Not escaped; '' while the dashboard has no page.
	 */
	private static function page_of( string $audience, ?int $id ): string {
		return self::on_dashboard() ? WPCPM_Notices_View::edit_url( $audience, null === $id ? self::A_NEW : $id ) : '';
	}

	/**
	 * The page that lists the notices, where a removed one leads.
	 *
	 * @return string Not escaped; '' while the dashboard has no page.
	 */
	private static function list_page(): string {
		return self::on_dashboard() ? WPCPM_Notices_View::url() : '';
	}

	/**
	 * Go to the page that says what the press did.
	 *
	 * @param string $audience Audience slug.
	 * @param string $outcome  What the press did.
	 * @param string $page     That page, or '' for the screen in wp-admin.
	 * @param string $until    The last day of a notice that was saved, or ''.
	 */
	private function leave( $audience, $outcome, $page, $until = '' ) {
		// A flash rather than a query argument: `?saved=1` stays in the address bar, so
		// reloading the screen reports a save that did not happen.
		WPCPM_Flash::set(
			self::FLASH,
			array(
				'outcome'  => $outcome,
				'audience' => $audience,
				'until'    => $until,
			)
		);

		wp_safe_redirect( '' === $page ? $this->admin_url() : $page );
		exit;
	}

	/**
	 * The kept-values form of one notice.
	 *
	 * @param string   $audience Audience slug.
	 * @param int|null $id       The notice's number, or null for a new one.
	 * @return string
	 */
	private static function form( $audience, $id = 0 ) {
		return 'notice:' . $audience . ( 0 === $id ? '' : ':' . ( null === $id ? self::A_NEW : $id ) );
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

		$tone  = 'success';
		$until = WPCPM_Notices::day( $flash['until'] ?? '' );
		$more  = '';

		switch ( $flash['outcome'] ) {
			case 'notice-saved':
				/* translators: %s: the audience, such as Students. */
				$text = __( 'The notice for %s is saved.', 'wpcredits-program-manager' );

				if ( '' !== $until ) {
					$more = WPCPM_Notices::ended( $until )
						/* translators: %s: a date. */
						? __( 'It does not show: its last day was %s.', 'wpcredits-program-manager' )
						/* translators: %s: a date. */
						: __( '%s is the last day it shows.', 'wpcredits-program-manager' );
					$more = ' ' . sprintf( $more, WPCPM_Dates::day( $until ) );
				}
				break;
			case 'notice-saved-empty':
				/* translators: %s: the audience, such as Students. */
				$text = __( 'The notice for %s is saved empty, so it is removed.', 'wpcredits-program-manager' );
				break;
			case 'notice-no-words':
				$tone = 'error';
				/* translators: %s: the audience, such as Students. */
				$text = __( 'Nothing was saved for %s: there are no words in the box.', 'wpcredits-program-manager' );
				break;
			case 'notice-day-past':
				$tone = 'error';
				/* translators: %s: the audience, such as Students. */
				$text = __( 'The notice for %s was not saved: the last day has already passed. Your text is still in the box: choose today or a later day, or leave the day empty.', 'wpcredits-program-manager' );
				break;
			case 'notice-day-wrong':
				$tone = 'error';
				/* translators: 1: the audience, such as Students. 2: today's date, such as 2027-01-31. */
				$text = __( 'The notice for %1$s was not saved: the last day is not a date. Your text is still in the box: write the day like %2$s, or leave it empty.', 'wpcredits-program-manager' );
				break;
			case 'notice-full':
				$tone = 'error';
				/* translators: %s: the audience, such as Students. */
				$text = __( 'The notice for %s was not saved: two show already, and there is room for two. Your text is still in the box: remove one of the two, then save again.', 'wpcredits-program-manager' );
				break;
			case 'notice-others':
				$tone = 'error';
				/* translators: %s: the audience, such as Students. */
				$text = __( 'The notice for %s was not saved: the group\'s other notices were changed elsewhere after this page was opened. Your text is still in the box: look at what shows now, and save again.', 'wpcredits-program-manager' );
				break;
			case 'notice-gone':
				$tone = 'error';
				/* translators: %s: the audience, such as Students. */
				$text = __( 'The notice for %s was not saved: it was removed elsewhere after this page was opened. Your text is still in the box: save it again if it is to show.', 'wpcredits-program-manager' );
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
			'text' => sprintf( $text, $audiences[ $flash['audience'] ], wp_date( 'Y-m-d', time() ) ) . $more,
		);
	}

	/**
	 * The fields of one notice's form: where it posts, whose notice it is and which, what it was drawn with and its nonce.
	 *
	 * @param string     $slug Audience slug.
	 * @param array|null $one  The stored notice, or null for a new one.
	 */
	public static function fields( string $slug, ?array $one ) {
		printf( '<input type="hidden" name="action" value="%s" />', esc_attr( self::NONCE ) );
		printf( '<input type="hidden" name="wpcpm_audience" value="%s" />', esc_attr( $slug ) );
		printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::FIELD_ID ), esc_attr( null === $one ? self::A_NEW : (string) $one['id'] ) );
		// The mark is of the stored notice, not of the typing drawn back, so a Save after a refusal is a deliberate one.
		printf( '<input type="hidden" name="wpcpm_drawn_body" value="%s" />', esc_attr( null === $one ? WPCPM_Notices::marks( WPCPM_Notices::all( $slug ) ) : WPCPM_Notices::mark( $one['body'], $one['until'] ) ) );
		if ( null !== $one ) {
			// Its words alone, to know it by when it gets a new number while this page is open.
			printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::FIELD_WORDS ), esc_attr( WPCPM_Notices::fingerprint( $one['body'] ) ) );
		}

		// A field of its own for each audience's forms. Without an id, since a page may hold two for one audience.
		printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::NONCE . '_' . $slug ), esc_attr( wp_create_nonce( 'wpcpm_notice_' . $slug ) ) );
	}

	/**
	 * What a notice's form is filled with: what a refused press kept, once, or the stored notice.
	 *
	 * @param string     $slug Audience slug.
	 * @param array|null $one  The stored notice, or null for a new one.
	 * @return array{body: string, until: string, problem: string, kept: bool} `problem` is why the last day was refused.
	 */
	public static function typed( string $slug, ?array $one ): array {
		$kept   = WPCPM_Flash::kept( self::form( $slug, null === $one ? null : $one['id'] ) );
		$values = $kept['values'];
		$body   = isset( $values['body'] ) && is_string( $values['body'] );

		return array(
			'body'    => $body ? $values['body'] : ( $one['body'] ?? '' ),
			'until'   => isset( $values['until'] ) && is_string( $values['until'] ) ? $values['until'] : ( $one['until'] ?? '' ),
			'problem' => isset( $kept['problems']['until'] ) ? (string) $kept['problems']['until'] : '',
			'kept'    => $body && '' !== trim( $values['body'] ),
		);
	}

	/**
	 * Keep what was typed for a notice once more, for a page that draws it and has a button which leaves that page.
	 *
	 * @param string     $slug  Audience slug.
	 * @param array|null $one   The stored notice, or null for a new one.
	 * @param array      $typed As `typed()` answered it.
	 */
	public static function keep_on( string $slug, ?array $one, array $typed ) {
		WPCPM_Flash::keep(
			self::form( $slug, null === $one ? null : $one['id'] ),
			array(
				'body'  => $typed['body'],
				'until' => $typed['until'],
			)
		);
	}

	/**
	 * The id of a notice's editor, and of its audience's first row in the list on the dashboard, so an old link to one still
	 * lands.
	 *
	 * Lowercase letters, digits and underscores only: TinyMCE is initialized by that id, and a hyphen in it breaks the editor
	 * rather than degrading it.
	 *
	 * @param string $slug Audience slug.
	 * @param int    $at   Its place among the audience's editors, on a page that holds more than one.
	 * @return string
	 */
	public static function editor_id( string $slug, int $at = 0 ): string {
		return 'wpcpm_notice_' . $slug . ( 0 === $at ? '' : '_' . $at );
	}

	/**
	 * One notice's editor, the same on both pages.
	 *
	 * @param string $editor_id Its id (`editor_id()`).
	 * @param string $typed     What it is filled with (`typed()`).
	 */
	public static function editor( string $editor_id, string $typed ) {
		wp_editor(
			$typed,
			$editor_id,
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
	 * The field of a notice's last day, on the dashboard.
	 *
	 * @param string $field_id Its id.
	 * @param array  $typed    As `typed()` answers it.
	 * @param bool   $fresh    Whether the notice is a new one: the browser then offers no day that has passed. A notice that is
	 *                         there may hold one, and a browser that refuses it would refuse Remove this notice too.
	 * @return string Escaped markup.
	 */
	public static function until_field( string $field_id, array $typed, bool $fresh ): string {
		return WPCPM_UI::field(
			array(
				'id'      => $field_id,
				'name'    => self::FIELD_UNTIL,
				'label'   => __( 'Show until', 'wpcredits-program-manager' ),
				'type'    => 'date',
				'need'    => 'optional',
				'value'   => $typed['until'],
				'hint'    => __( 'The last day it shows, to the end of that day on the site\'s clock. Leave it empty to show it until you remove it.', 'wpcredits-program-manager' ),
				'attrs'   => $fresh ? array( 'min' => wp_date( 'Y-m-d', time() ) ) : array(),
				'problem' => $typed['problem'],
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
			esc_html__( 'Empty a notice to remove it; there is no separate switch. Anyone in two audiences sees the notices of both, so an administrator who also mentors gets the mentor notice as well as the administrator one.', 'wpcredits-program-manager' )
		);

		foreach ( WPCPM_Notices::audiences() as $slug => $label ) {
			$all   = array_values( WPCPM_Notices::all( $slug ) );
			$fresh = self::typed( $slug, null );

			// One form for each notice, so a Save writes that one alone; an audience with none has one to write it in, and so
			// has one whose notice was removed while somebody typed.
			foreach ( $all && ! $fresh['kept'] ? $all : array_merge( $all, array( null ) ) as $at => $one ) {
				$editor = self::editor_id( $slug, $at );
				$typed  = null === $one ? $fresh : self::typed( $slug, $one );

				printf( '<form method="post" action="%s">', esc_url( admin_url( 'admin-post.php' ) ) );
				self::fields( $slug, $one );

				echo '<div class="wpcpm-card">';

				// A plain `h2`: the admin stylesheet styles `.wpcpm-card h2`, so a card heading
				// with its own class would go unstyled.
				printf(
					'<h2><label for="%1$s">%2$s</label></h2>',
					esc_attr( $editor ),
					esc_html( $label )
				);

				if ( null === $one ) {
					$state = esc_html__( 'Not showing.', 'wpcredits-program-manager' );
				} elseif ( WPCPM_Notices::ended( $one['until'] ) ) {
					/* translators: %s: a date. */
					$state = esc_html( sprintf( __( 'Not showing: its last day was %s.', 'wpcredits-program-manager' ), WPCPM_Dates::day( $one['until'] ) ) );
				} else {
					$state = '<strong>' . esc_html__( 'Showing now.', 'wpcredits-program-manager' ) . '</strong>';
				}

				echo '<p class="description">' . $state . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.

				self::editor( $editor, $typed['body'] );

				printf(
					'<p><label for="%1$s_until">%2$s</label> <input type="date" id="%1$s_until" name="%3$s" value="%4$s" /></p>',
					esc_attr( $editor ),
					esc_html__( 'Show until (optional)', 'wpcredits-program-manager' ),
					esc_attr( self::FIELD_UNTIL ),
					esc_attr( $typed['until'] )
				);

				submit_button( __( 'Save this notice', 'wpcredits-program-manager' ), 'primary', 'submit', true, array( 'id' => 'wpcpm-save-notice-' . $slug . ( 0 === $at ? '' : '-' . $at ) ) );

				echo '</div>';
				echo '</form>';
			}
		}

		echo '</div>';
	}
}
