<?php
/**
 * The mentor card of the Administrator Dashboard.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A mentor's card, opened from the Mentors view (`?wpcpm_view=mentors&wpcpm_mentor=<key>`): whose page it is, the record's
 * details in a key and value table, and the folds Students and History, read from the site's record in both modes; in
 * site mode, also the fold "Change the details", where an Administrator changes the mentor's country, languages,
 * expertise, hours and sponsorship on the record.
 *
 * **What it draws, in order:** the head (`WPCPM_UI::record_head()`: the way back to All mentors with what the reader had
 * chosen there, the mentor's name as the page's heading, the state's tag, then "Held by no account" for a record no
 * account holds, the country, the languages and the start; titled "Mentors", with the one line that says the mentor is not
 * on the record, when none is found); who else has the page open; the frame's messages; the last save's outcome line; with
 * the setting off, the muted line that says the record is read only; then the item: the table, which ends with the key, in
 * site mode the fold "Change the details" (in its place, for a record erased at the mentor's request,
 * one muted line) and under it the Decide area (none for an erased record), then the folds Students, in site mode Notes,
 * and History, each closed.
 *
 * **Which mentor:** the key is read trimmed and exactly. A mentor is found when the key is a mentor key and the people
 * reader, asked for the record, answers a row whose post is a mentor record that is not removed. Anything else draws the
 * head and its line and no item.
 *
 * **The Students fold** lists the list view's enrollments whose mentor is the key, the current ones first, each group by
 * start newest first, an enrollment with no start last, then by key. No student's address is read. **The History fold** is
 * the institution history's shape: the latest rows the audit holds about the mentor, each its stored sentence, then when
 * and who.
 *
 * **Change the details** posts to `admin-post.php` (`handle_details()`): the checks come in this order, the nonce keyed to
 * the mentor, the capability, the setting, the freeze; then the record is read, each posted value is checked against the
 * lists the site offers (and the values the record already holds), and the fields the person changed go to
 * `WPCPM_Mentor_Records::patch()` in one call, which takes the mentor's lock and writes the history row. The form carries,
 * hidden, each field's value as it drew it; a field counts as changed only when its posted value differs from that, and
 * when the record holds such a field differently from what the page drew, nothing is written. The name, the address, the
 * state and the key are never read from the post. The outcome waits in the flash for the card's next drawing.
 *
 * **The Decide area** holds the one decision the mentor's state allows. Make inactive opens a panel with an optional note and
 * posts to `handle_state()`; Make active asks its question and posts the same way. The handler takes the nonce keyed to the
 * mentor, the capability, the setting and the freeze, reads the record, and makes the one call that writes the state and its
 * history row; the note goes to that row alone. The students keep the mentor on their enrollments, and the role, the mentor's
 * list and the directory follow the record's own announcement. **The Notes fold** draws every note the site keeps for the
 * mentor, the imported ones too, newest first, and a form that adds one (`handle_note()`): the same words by the same
 * Administrator within a minute are one note, and two presses at once add one.
 *
 * The card writes nothing but through those calls and the flash, asks Airtable nothing and sends no email.
 */
final class WPCPM_Mentor_Card {

	/** The `admin-post.php` action that saves the details, and the nonce's, and the kept typing's, name before the key. */
	const ACTION_DETAILS = 'wpcpm_mentor_details';

	/** The `admin-post.php` action that makes a mentor inactive or active, and the nonce's name before the key. */
	const ACTION_STATE = 'wpcpm_mentor_state';

	/** The `admin-post.php` action that adds a note, and the nonce's name before the key. */
	const ACTION_NOTE = 'wpcpm_mentor_note_add';

	/** The dashboard's view of the students, where an enrollment's card opens. */
	private const VIEW_STUDENTS = 'students';

	/** The dashboard's view of the mentors, where the card is. */
	private const VIEW_MENTORS = 'mentors';

	/** The enrollment's card, by the enrollment's key. */
	private const ARG_ENROLLMENT = 'wpcpm_enrollment';

	/** The mentor's card, by the mentor's key. */
	private const ARG_MENTOR = 'wpcpm_mentor';

	/** The start of every argument of the list All mentors, by which its choices are carried along. */
	private const LIST_PREFIX = 'wpcpm_mentors';

	/** The item's id, which the address of the card ends with. */
	private const ANCHOR = 'wpcpm-mentor-record';

	/** How many history rows the fold draws. One more is read, to know whether there were more. */
	private const HISTORY_SHOWN = 50;

	/** The flash channel the card's outcome waits in: `key`, `tone`, `text` and `open`. */
	private const FLASH = 'mentor-card';

	/** The channel a refused save's typing waits in, before the mentor's key. */
	private const KEPT_FORM = 'mentor-details:';

	/** The channel a refused Make inactive keeps its note in, before the mentor's key. */
	private const KEPT_STATE = 'mentor-state:';

	/** The channel a refused note keeps its words in, before the mentor's key. */
	private const KEPT_NOTE = 'mentor-note:';

	/** The flash's `open` that opens the fold "Change the details". */
	private const OPEN_DETAILS = 'details';

	/** The flash's `open` that opens the panel of Make inactive. */
	private const OPEN_STATE = 'state';

	/** The flash's `open` that opens the fold "Notes". */
	private const OPEN_NOTES = 'notes';

	/** How many seconds the same words by the same Administrator are one note. */
	private const NOTE_AGAIN = 60;

	/** The most hours a week a mentor can give. */
	private const HOURS_MAX = 40;

	/** The most characters a mentor's key can have; a post with a longer one keeps nothing. */
	private const KEY_MAX = 64;

	/** The eight values of the form, each drawn once more as a hidden field named `was_` and the field's name. */
	private const FIELDS = array( 'country', 'languages', 'expertise', 'hours', 'places', 'sponsored', 'sponsor', 'sponsor_list' );

	/** The fields of `FIELDS` that hold a list of names. */
	private const LISTS = array( 'languages', 'expertise' );

	/*
	 * The handler
	 * --------------------------------------------------------------------
	 */

	/**
	 * Hook the handlers of the three forms.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION_DETAILS, array( __CLASS__, 'handle_details' ) );
		add_action( 'admin_post_' . self::ACTION_STATE, array( __CLASS__, 'handle_state' ) );
		add_action( 'admin_post_' . self::ACTION_NOTE, array( __CLASS__, 'handle_note' ) );
	}

	/**
	 * Save the details form: country, languages, expertise, hours and sponsorship, on the record, in one call that writes
	 * the history row.
	 *
	 * The checks, in this order: the mentor's key and the nonce keyed to it; the capability; the setting (off, the post is
	 * answered with the read-only line and nothing is read further); the freeze (the typing is kept for the whole freeze).
	 * Then the record is read, every posted value is checked, and only the fields the person changed (the posted value
	 * differs from the value the page drew) are patched; when the record has moved from what the page drew on one of
	 * them, nothing is written. Every outcome is told through the flash and the card is drawn again.
	 */
	public static function handle_details(): void {
		$key = trim( (string) WPCPM_Request::posted_text( 'key' ) );

		check_admin_referer( self::ACTION_DETAILS . '_' . $key );

		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		if ( ! WPCPM_People::on_site() ) {
			self::leave( $key, 'error', self::read_only_line(), '' );
		}

		$form = self::KEPT_FORM . $key;

		if ( WPCPM_People_Freeze::holds() ) {
			self::remember( $form, $key, self::posted(), self::was( array() ), null, array(), WPCPM_People_Freeze::kept_for( WPCPM_Flash::KEPT_FOR ) );
			self::leave( $key, 'error', WPCPM_People_Freeze::sentence(), self::OPEN_DETAILS );
		}

		// The form has been posted again: what an earlier refusal kept is let go.
		WPCPM_Flash::forget( $form );

		$post_id = WPCPM_People_Keys::is_mentor_key( $key ) ? WPCPM_Mentor_Records::find_by_key( $key ) : 0;
		$record  = $post_id > 0 ? WPCPM_Mentor_Records::get( $post_id ) : null;

		if ( null === $record || ! empty( $record['removed'] ) ) {
			self::leave( $key, 'error', self::not_found_line(), '' );
		}

		if ( self::taken( $record ) ) {
			self::leave( $key, 'error', self::note_refused_line( $record ), '' );
		}

		$posted   = self::posted();
		$drawn    = self::drawn( $record );
		$was      = self::was( $drawn );
		$changed  = self::changed( $posted, $was );
		$problems = array();

		if ( self::country_misposted() ) {
			$problems['country'] = __( 'Choose a country from the list.', 'wpcredits-program-manager' );
		}

		$changes = self::changes( $record, $posted, $changed, $problems );

		if ( array() !== $problems ) {
			self::remember( $form, $key, $posted, $was, $record, $problems );
			self::leave( $key, 'error', __( 'Nothing was saved. Correct what is marked below and save again.', 'wpcredits-program-manager' ), self::OPEN_DETAILS );
		}

		// A field the person changed that the record holds differently from what the page drew was changed meanwhile.
		foreach ( $changed as $field ) {
			if ( self::comparable( $field, $drawn[ $field ] ) !== $was[ $field ] ) {
				self::remember( $form, $key, $posted, $was, $record );
				self::leave( $key, 'error', __( 'This mentor\'s record was changed while the page was open, so nothing was saved. Here it is as it is now.', 'wpcredits-program-manager' ), self::OPEN_DETAILS );
			}
		}

		$done = WPCPM_Mentor_Records::patch( $post_id, $changes, get_current_user_id(), 'manager' );

		if ( is_wp_error( $done ) ) {
			// Whatever the record refused, the typing is kept for the next drawing.
			self::remember( $form, $key, $posted, $was, $record );
			self::leave( $key, 'error', self::refusal_line( $done, (int) $post_id ), self::OPEN_DETAILS );
		}

		if ( array() === $done ) {
			self::leave( $key, 'info', __( 'Nothing was changed: the details were already as given.', 'wpcredits-program-manager' ), '' );
		}

		self::leave( $key, 'success', __( 'The details are saved.', 'wpcredits-program-manager' ), '' );
	}

	/**
	 * Make a mentor inactive or active again, on the record, in one call that writes the history row.
	 *
	 * The checks, in this order: the mentor's key and the nonce keyed to it; the capability; the setting (off, the read-only
	 * line); the freeze (Make inactive keeps its note for the whole freeze and says the freeze's sentence, Make active says
	 * the card's line and keeps nothing). Then the record is read, and the direction must be one of the two states and not the
	 * one the record holds. A note is kept for the history row alone, at most as long as a note is; Make active takes none.
	 * Nobody is emailed, and nothing else is written here: the students keep the mentor on their enrollments, and the
	 * mentor's account, list and directory follow the record's own announcement.
	 */
	public static function handle_state(): void {
		$key = trim( (string) WPCPM_Request::posted_text( 'key' ) );

		check_admin_referer( self::ACTION_STATE . '_' . $key );

		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		if ( ! WPCPM_People::on_site() ) {
			self::leave( $key, 'error', self::read_only_line(), '' );
		}

		$to   = (string) WPCPM_Request::posted_text( 'to' );
		$note = WPCPM_Mentor_Records::INACTIVE === $to ? self::lines( (string) WPCPM_Request::posted_verbatim( 'note' ) ) : '';
		$form = self::KEPT_STATE . $key;

		if ( WPCPM_People_Freeze::holds() ) {
			if ( WPCPM_Mentor_Records::INACTIVE === $to ) {
				self::keep_note( $form, $key, $note, array(), WPCPM_People_Freeze::kept_for( WPCPM_Flash::KEPT_FOR ) );
				self::leave( $key, 'error', WPCPM_People_Freeze::sentence(), self::OPEN_STATE );
			}

			self::leave( $key, 'error', WPCPM_People_Freeze::card_line(), '' );
		}

		WPCPM_Flash::forget( $form );

		$record = self::writable( $key );

		if ( ! in_array( $to, array( WPCPM_Mentor_Records::ACTIVE, WPCPM_Mentor_Records::INACTIVE ), true ) ) {
			self::leave( $key, 'error', self::refused_line(), '' );
		}

		if ( ! in_array( $record['state'], array( WPCPM_Mentor_Records::ACTIVE, WPCPM_Mentor_Records::INACTIVE ), true ) ) {
			self::leave( $key, 'error', self::refused_line(), '' );
		}

		if ( $to === $record['state'] ) {
			self::leave(
				$key,
				'info',
				WPCPM_Mentor_Records::ACTIVE === $to
					? __( 'Nothing was changed: the mentor is already active.', 'wpcredits-program-manager' )
					: __( 'Nothing was changed: the mentor is already inactive.', 'wpcredits-program-manager' ),
				''
			);
		}

		if ( self::too_long( $note ) ) {
			self::keep_note( $form, $key, $note, array( 'note' => self::too_long_line() ) );
			self::leave( $key, 'error', '', self::OPEN_STATE );
		}

		$came = self::change_state( $key, $to, $note, get_current_user_id() );

		if ( '' !== $came['said'] ) {
			// A state that did change has no panel to draw the note in; one that did not keeps it for the next drawing.
			if ( ! $came['made'] && WPCPM_Mentor_Records::INACTIVE === $to ) {
				self::keep_note( $form, $key, $note );
			}

			self::leave( $key, 'error', $came['said'], ! $came['made'] && WPCPM_Mentor_Records::INACTIVE === $to ? self::OPEN_STATE : '' );
		}

		self::leave(
			$key,
			'success',
			WPCPM_Mentor_Records::INACTIVE === $to
				? __( 'The mentor is inactive.', 'wpcredits-program-manager' )
				: __( 'The mentor is active again.', 'wpcredits-program-manager' ),
			''
		);
	}

	/**
	 * Make a mentor active or inactive: what the card's Decide area and the list's bar (`WPCPM_Mentors_Bulk`) both do.
	 * The caller has checked the nonce, the capability, the mode, the freeze and the note's length.
	 *
	 * @param string $key   The mentor's key.
	 * @param string $to    The state to go to.
	 * @param string $note  What the history keeps with it; '' for nothing.
	 * @param int    $actor The Administrator.
	 * @return array{made: bool, said: string} Whether the state changed, and what to say of it: '' when all went well, why
	 *                                         not when it did not, or what is missing when it did.
	 */
	public static function change_state( string $key, string $to, string $note, int $actor ): array {
		$done = WPCPM_Mentor_Records::set_state(
			$key,
			$to,
			array(
				'actor'  => $actor,
				'ground' => 'manager',
				'note'   => $note,
			)
		);

		if ( ! is_wp_error( $done ) ) {
			return array(
				'made' => true,
				'said' => '',
			);
		}

		return array(
			'made' => self::made_but_not_written( $done ),
			'said' => self::state_refusal_line( $done, WPCPM_Mentor_Records::find_by_key( $key, true ) ),
		);
	}

	/**
	 * Whether a note is longer than the history keeps.
	 *
	 * @param string $note The note.
	 * @return bool
	 */
	public static function too_long( string $note ): bool {
		return mb_strlen( trim( $note ), 'UTF-8' ) > WPCPM_Person_Notes::MAX_LENGTH;
	}

	/**
	 * Add a note about a mentor, to the notes the site keeps for them.
	 *
	 * The checks, in this order: the mentor's key and the nonce keyed to it; the capability; the setting; the freeze (the
	 * words are kept for the whole freeze). Then the record is read, and under the record's own lock the newest note is
	 * compared with these words: the same words by the same Administrator less than a minute ago are one note, so two presses
	 * add one. The note goes to the notes alone: no history row, no email.
	 */
	public static function handle_note(): void {
		$key = trim( (string) WPCPM_Request::posted_text( 'key' ) );

		check_admin_referer( self::ACTION_NOTE . '_' . $key );

		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		if ( ! WPCPM_People::on_site() ) {
			self::leave( $key, 'error', self::read_only_line(), '' );
		}

		$note = self::lines( (string) WPCPM_Request::posted_verbatim( 'note' ) );
		$form = self::KEPT_NOTE . $key;

		if ( WPCPM_People_Freeze::holds() ) {
			self::keep_note( $form, $key, $note, array(), WPCPM_People_Freeze::kept_for( WPCPM_Flash::KEPT_FOR ) );
			self::leave( $key, 'error', WPCPM_People_Freeze::sentence(), self::OPEN_NOTES );
		}

		WPCPM_Flash::forget( $form );

		$record = self::writable( $key );
		$actor  = get_current_user_id();
		$post   = (int) $record['post_id'];

		// The record's own lock, the one the eraser holds: no note lands between its note delete and the end of its erase.
		$done = WPCPM_Mentor_Records::with_lock(
			$key,
			static function () use ( $key, $note, $actor, $post ) {
				if ( class_exists( 'WPCPM_People_Privacy' ) && WPCPM_People_Privacy::erasing( $post ) ) {
					return array( 'refused' => self::note_refused_line( WPCPM_Mentor_Records::get( $post ) ) );
				}

				// The whole erasure may have run since the first read: the record is read again under the lock.
				$now = WPCPM_Mentor_Records::get( $post );

				if ( null === $now || ! empty( $now['removed'] ) || self::taken( $now ) ) {
					return array( 'refused' => self::note_refused_line( $now ) );
				}

				$again = self::added_already( $key, $note, $actor );

				return array(
					'again' => $again,
					'added' => $again ? 0 : WPCPM_Person_Notes::add( $key, $note, $actor ),
				);
			}
		);

		if ( is_wp_error( $done ) ) {
			self::keep_note( $form, $key, $note );
			self::leave( $key, 'error', __( 'Nothing was changed: somebody else was changing this mentor\'s record at that moment. Try again in a minute.', 'wpcredits-program-manager' ), self::OPEN_NOTES );
		}

		if ( isset( $done['refused'] ) ) {
			self::leave( $key, 'error', $done['refused'], '' );
		}

		$again = $done['again'];
		$added = $done['added'];

		if ( $again ) {
			self::leave( $key, 'info', __( 'That note is already added.', 'wpcredits-program-manager' ), '' );
		}

		if ( is_wp_error( $added ) ) {
			self::keep_note( $form, $key, $note, array( 'note' => $added->get_error_message() ) );
			self::leave( $key, 'error', __( 'The note was not added. Correct what is marked below and add it again.', 'wpcredits-program-manager' ), self::OPEN_NOTES );
		}

		self::leave( $key, 'success', __( 'The note is added.', 'wpcredits-program-manager' ), '' );
	}

	/**
	 * The record a state change or a note is for, read for the handler; the card is drawn again, with the sentence, when the
	 * site holds none for the key or the record was erased at the mentor's request, or is being erased (`note_refused_line()`).
	 * Never returns for those.
	 *
	 * @param string $key The mentor's key, as posted and trimmed.
	 * @return array The mentor record.
	 */
	private static function writable( string $key ): array {
		$post_id = WPCPM_People_Keys::is_mentor_key( $key ) ? WPCPM_Mentor_Records::find_by_key( $key ) : 0;
		$record  = $post_id > 0 ? WPCPM_Mentor_Records::get( $post_id ) : null;

		if ( null === $record || ! empty( $record['removed'] ) ) {
			self::leave( $key, 'error', self::not_found_line(), '' );
		}

		if ( self::taken( $record ) ) {
			self::leave( $key, 'error', self::note_refused_line( $record ), '' );
		}

		return $record;
	}

	/**
	 * The line for a note, a details save or a state change refused on a record that is erased, removed, or being erased:
	 * an erasure's mark on a record that does not read erased yet says the erasure is to be run again
	 * (`being_erased_line()`); every other is `erased_line()`.
	 *
	 * @param array|null $record The mentor record, as read under its lock, or null for none.
	 * @return string
	 */
	private static function note_refused_line( ?array $record ): string {
		if ( null === $record || ! empty( $record['removed'] ) || WPCPM_Mentor_Records::is_erased( $record ) || ! class_exists( 'WPCPM_People_Privacy' ) ) {
			return self::erased_line();
		}

		if ( WPCPM_People_Privacy::is_erased( $record, true ) || ! WPCPM_People_Privacy::erasing( (int) $record['post_id'] ) ) {
			return self::erased_line();
		}

		return self::being_erased_line();
	}

	/**
	 * A posted note with each CR LF pair made one LF, as a text area's box counts it; nothing else changes.
	 *
	 * @param string $text The words posted.
	 * @return string
	 */
	public static function lines( string $text ): string {
		return str_replace( "\r\n", "\n", $text );
	}

	/**
	 * Whether the record is erased, or its erasure has begun: nothing is taken from the card for it.
	 *
	 * @param array $record The mentor record.
	 * @return bool
	 */
	private static function taken( array $record ): bool {
		if ( WPCPM_Mentor_Records::is_erased( $record ) ) {
			return true;
		}

		return class_exists( 'WPCPM_People_Privacy' )
			&& ( WPCPM_People_Privacy::erasing( (int) $record['post_id'] ) || WPCPM_People_Privacy::is_erased( $record, true ) );
	}

	/**
	 * Whether the newest note of a mentor is these words, added by this Administrator less than `NOTE_AGAIN` seconds ago.
	 *
	 * @param string $key   The mentor's key.
	 * @param string $text  The words posted.
	 * @param int    $actor Who posts them.
	 * @return bool
	 */
	private static function added_already( string $key, string $text, int $actor ): bool {
		$notes = WPCPM_Person_Notes::for_key( $key );
		$text  = trim( $text );

		if ( array() === $notes || '' === $text || $actor < 1 ) {
			return false;
		}

		$when = strtotime( $notes[0]['date'] . ' UTC' );

		return trim( (string) $notes[0]['text'] ) === $text
			&& (int) $notes[0]['author_id'] === $actor
			&& false !== $when
			&& time() - $when < self::NOTE_AGAIN;
	}

	/**
	 * Keep words a refused press typed, for the next drawing of the form they came from.
	 *
	 * @param string   $form     The form's channel.
	 * @param string   $key      The mentor's key, as posted.
	 * @param string   $text     The words.
	 * @param string[] $problems Field => sentence.
	 * @param int      $lifetime How long the typing waits, in seconds.
	 */
	private static function keep_note( string $form, string $key, string $text, array $problems = array(), int $lifetime = WPCPM_Flash::KEPT_FOR ): void {
		if ( strlen( $key ) > self::KEY_MAX ) {
			return;
		}

		WPCPM_Flash::keep( $form, array( 'note' => $text ), $problems, $lifetime );
	}

	/**
	 * Tell the outcome through the flash and go back to the card. Never returns.
	 *
	 * @param string $key  The mentor's key, as posted and trimmed.
	 * @param string $tone `success`, `info` or `error`.
	 * @param string $text The sentence.
	 * @param string $open `OPEN_DETAILS` to open the fold, or ''.
	 */
	private static function leave( string $key, string $tone, string $text, string $open ): void {
		WPCPM_Flash::set(
			self::FLASH,
			array(
				'key'  => $key,
				'tone' => $tone,
				'text' => $text,
				'open' => $open,
			)
		);

		// To the page's top, which says whose page it is, with the outcome right under the head.
		wp_safe_redirect( self::url( WPCPM_People_Keys::is_mentor_key( $key ) ? $key : '', WPCPM_List_State::pressed_on() ) );
		exit;
	}

	/**
	 * The line the card says for a post made with the setting off.
	 *
	 * @return string
	 */
	private static function read_only_line(): string {
		return __( 'Read only: the site does not keep the record now. Change students and mentors in Airtable.', 'wpcredits-program-manager' );
	}

	/**
	 * The line for a mentor whose record was erased at their request.
	 *
	 * @return string
	 */
	private static function erased_line(): string {
		return __( 'Nothing was changed: this mentor\'s record was erased at their request.', 'wpcredits-program-manager' );
	}

	/**
	 * The line for a note refused because the mentor's record is being erased: the stores' own words.
	 *
	 * @return string
	 */
	private static function being_erased_line(): string {
		return __( 'This record is being erased. Run the erasure again in Tools > Erase Personal Data to finish it.', 'wpcredits-program-manager' );
	}

	/**
	 * The line for a change the record would not take.
	 *
	 * @return string
	 */
	private static function refused_line(): string {
		return __( 'Nothing was changed: the record refused the change.', 'wpcredits-program-manager' );
	}

	/**
	 * The notes' own sentence for a note that is too long.
	 *
	 * @return string
	 */
	public static function too_long_line(): string {
		/* translators: %s: the longest note, in characters, formatted for the site's language. */
		return sprintf( __( 'A note is at most %s characters.', 'wpcredits-program-manager' ), number_format_i18n( WPCPM_Person_Notes::MAX_LENGTH ) );
	}

	/**
	 * Whether the record's refusal of a state change says the state was changed and its history row was not written.
	 *
	 * @param WP_Error $error The answer of `WPCPM_Mentor_Records::set_state()`.
	 * @return bool
	 */
	private static function made_but_not_written( WP_Error $error ): bool {
		$data = $error->get_error_data();

		return 'wpcpm_mrec_write' === $error->get_error_code() && is_array( $data ) && ! empty( $data['changes'] );
	}

	/**
	 * What the record's refusal of a state change is told as. Never the refusal's own words.
	 *
	 * @param WP_Error $error   The answer of `WPCPM_Mentor_Records::set_state()`.
	 * @param int      $post_id The record's post ID, read again for a refusal of an erased record or one being erased.
	 * @return string
	 */
	private static function state_refusal_line( WP_Error $error, int $post_id ): string {
		if ( self::made_but_not_written( $error ) ) {
			return __( 'The change was made, but its history row could not be written. Read the card again before you change more.', 'wpcredits-program-manager' );
		}

		return self::refusal_line( $error, $post_id );
	}

	/**
	 * The line for a mentor the site's record does not hold.
	 *
	 * @return string
	 */
	private static function not_found_line(): string {
		return __( 'Nothing was changed: this mentor is not on the site\'s record any more.', 'wpcredits-program-manager' );
	}

	/**
	 * What the record's refusal of a save is told as. Never the refusal's own words. The stores refuse an erased record
	 * and one being erased with the one code (`wpcpm_mrec_erased`), so the record is read again to tell them apart
	 * (`note_refused_line()`).
	 *
	 * @param WP_Error $error   The answer of `WPCPM_Mentor_Records::patch()`.
	 * @param int      $post_id The record's post ID.
	 * @return string
	 */
	private static function refusal_line( WP_Error $error, int $post_id ): string {
		$code = $error->get_error_code();
		$data = $error->get_error_data();

		if ( 'wpcpm_mrec_locked' === $code ) {
			return __( 'Nothing was changed: somebody else was changing this mentor\'s record at that moment. Try again in a minute.', 'wpcredits-program-manager' );
		}

		if ( 'wpcpm_mrec_write' === $code && is_array( $data ) && ! empty( $data['changes'] ) ) {
			return __( 'Some details were saved and the rest were not; read the card again before you change more.', 'wpcredits-program-manager' );
		}

		if ( 'wpcpm_mrec_unknown' === $code ) {
			return self::not_found_line();
		}

		if ( 'wpcpm_mrec_erased' === $code ) {
			return self::note_refused_line( WPCPM_Mentor_Records::get( $post_id ) );
		}

		return self::refused_line();
	}

	/**
	 * What the form posted, as text: the one value of each box, the ticked values of each group, and a tick as '1' or ''.
	 * Nothing else the post holds is read. A language is read as the list spells it, so on a record that has it in another
	 * spelling it counts as changed, and any save of the form writes it as the list has it.
	 *
	 * @return array{country: string, languages: string[], expertise: string[], hours: string, places: string, sponsored: string, sponsor: string, sponsor_list: string}
	 */
	private static function posted(): array {
		return array(
			'country'      => (string) WPCPM_Request::posted_text( 'country' ),
			'languages'    => WPCPM_Spoken_Languages::spelled( self::posted_names( 'languages' ) ),
			'expertise'    => self::posted_names( 'expertise' ),
			'hours'        => (string) WPCPM_Request::posted_text( 'hours' ),
			'places'       => (string) WPCPM_Request::posted_text( 'places' ),
			'sponsored'    => '1' === WPCPM_Request::posted_text( 'sponsored' ) ? '1' : '',
			'sponsor'      => (string) WPCPM_Request::posted_text( 'sponsor' ),
			'sponsor_list' => '1' === WPCPM_Request::posted_text( 'sponsor_list' ) ? '1' : '',
		);
	}

	/**
	 * The names a group of boxes posted, each trimmed and once.
	 *
	 * @param string $field The group's name, without the brackets.
	 * @return string[]
	 */
	private static function posted_names( string $field ): array {
		$names = array();

		foreach ( WPCPM_Request::posted_list( $field, '/^\\P{C}{1,100}\\z/u' ) as $name ) {
			$name = trim( $name );

			if ( '' !== $name ) {
				$names[ $name ] = $name;
			}
		}

		return array_values( $names );
	}

	/**
	 * What the form drew for each of its eight fields, from the record: the value a field starts with.
	 *
	 * A list is in a stable order. The hours are the stored text when it is a whole number of hours, else empty (the
	 * field cannot show other text, and leaving it alone keeps the stored text).
	 *
	 * @param array $record The mentor record.
	 * @return array Field => value; a list for `languages` and `expertise`, text for the rest.
	 */
	private static function drawn( array $record ): array {
		$languages = self::items( $record['languages'] );
		$expertise = self::items( $record['expertise'] );
		$hours     = is_scalar( $record['hours'] ) ? trim( (string) $record['hours'] ) : '';

		sort( $languages, SORT_STRING );
		sort( $expertise, SORT_STRING );

		return array(
			'country'      => self::country( $record ),
			'languages'    => $languages,
			'expertise'    => $expertise,
			'hours'        => 1 === preg_match( self::hours_pattern(), $hours ) ? $hours : '',
			'places'       => (string) $record['places'],
			'sponsored'    => 'Yes' === self::sponsorship( $record, 'sponsored' ) ? '1' : '',
			'sponsor'      => self::sponsor_value( $record ),
			'sponsor_list' => 'Yes' === self::sponsorship( $record, 'sponsor_list' ) ? '1' : '',
		);
	}

	/**
	 * The pattern of a whole number of hours, from 1 to the most.
	 *
	 * @return string
	 */
	private static function hours_pattern(): string {
		return '/^(?:[1-9]|[1-3][0-9]|' . self::HOURS_MAX . ')\\z/';
	}

	/**
	 * A value of a field as the form compares it: text as the card reads a posted text, a list as the digest of its names in a stable order.
	 *
	 * @param string       $field The field.
	 * @param string|array $value The value.
	 * @return string
	 */
	private static function comparable( string $field, $value ): string {
		if ( ! in_array( $field, self::LISTS, true ) ) {
			return is_string( $value ) ? trim( sanitize_text_field( $value ) ) : '';
		}

		$names = is_array( $value ) ? array_values( array_unique( array_filter( $value, 'is_string' ) ) ) : array();

		sort( $names, SORT_STRING );

		return hash( 'sha256', (string) wp_json_encode( $names ) );
	}

	/**
	 * What the page drew, as the form posts it back: the value of each hidden `was_` field, as `comparable()` gives it. A
	 * field whose value is missing reads as the record's, when a record was read.
	 *
	 * @param array $fallback `drawn()` of the record just read, or an empty list when no record was read.
	 * @return array Field => text, for the fields that have a value.
	 */
	private static function was( array $fallback ): array {
		$was = array();

		foreach ( self::FIELDS as $field ) {
			$text = WPCPM_Request::posted_text( 'was_' . $field, null );

			if ( null !== $text ) {
				$was[ $field ] = in_array( $field, array( 'sponsored', 'sponsor_list' ), true ) && '1' !== $text ? '' : $text;
			} elseif ( isset( $fallback[ $field ] ) ) {
				$was[ $field ] = self::comparable( $field, $fallback[ $field ] );
			}
		}

		return $was;
	}

	/**
	 * The fields the person changed: the posted value differs from the value the page drew. A field with no drawn value
	 * counts as changed.
	 *
	 * @param array $posted `posted()`.
	 * @param array $was    `was()`.
	 * @return string[]
	 */
	private static function changed( array $posted, array $was ): array {
		$changed = array();

		foreach ( self::FIELDS as $field ) {
			// A form drawn before the site had this field posts nothing for it: that is no wish to empty it.
			if ( 'places' === $field && null === WPCPM_Request::posted_text( $field, null ) ) {
				continue;
			}

			if ( ! isset( $was[ $field ] ) || self::comparable( $field, $posted[ $field ] ) !== $was[ $field ] ) {
				$changed[] = $field;
			}
		}

		return $changed;
	}

	/**
	 * Whether the country was posted as a list, which the form's box never sends.
	 *
	 * @return bool
	 */
	private static function country_misposted(): bool {
		return array() !== WPCPM_Request::posted_list( 'country', '/^/' );
	}

	/**
	 * Keep the typing of a refused save for the next drawing of the form: the fields the person changed alone, the rest
	 * is drawn from the record. Nothing is kept for a key that is too long, or a list longer than the list the form offers.
	 *
	 * @param string     $form     The kept form's name.
	 * @param string     $key      The mentor's key, as posted.
	 * @param array      $posted   `posted()`.
	 * @param array      $was      `was()`.
	 * @param array|null $record   The mentor record, or null when none was read.
	 * @param string[]   $problems Field => sentence.
	 * @param int        $lifetime How long the typing waits, in seconds.
	 */
	private static function remember( string $form, string $key, array $posted, array $was, ?array $record, array $problems = array(), int $lifetime = WPCPM_Flash::KEPT_FOR ): void {
		if ( strlen( $key ) > self::KEY_MAX ) {
			return;
		}

		$offered = array(
			'languages' => WPCPM_Mentor_Application_Form::languages(),
			'expertise' => WPCPM_Mentor_Application_Form::teams(),
		);

		foreach ( $offered as $field => $names ) {
			$extra = null === $record ? array() : array_diff( self::items( $record[ $field ] ), $names );

			if ( count( $posted[ $field ] ) > count( $names ) + count( $extra ) ) {
				return;
			}
		}

		$typed = array();

		foreach ( self::changed( $posted, $was ) as $field ) {
			$typed[ $field ] = $posted[ $field ];
		}

		WPCPM_Flash::keep( $form, $typed, $problems, $lifetime );
	}

	/**
	 * The fields of the record the person changed that the posted values change, and the sentence for each posted value
	 * that is refused. A field the person left alone is not looked at.
	 *
	 * @param array    $record   The mentor record.
	 * @param array    $posted   `posted()`.
	 * @param string[] $changed  `changed()`.
	 * @param string[] $problems Field => sentence, filled here.
	 * @return array Field => new value, for `WPCPM_Mentor_Records::patch()`.
	 */
	private static function changes( array $record, array $posted, array $changed, array &$problems ): array {
		$changes = array();

		// The country: nothing, or a name of the list.
		if ( in_array( 'country', $changed, true ) ) {
			if ( '' === $posted['country'] ) {
				$changes['country'] = '';
			} elseif ( in_array( $posted['country'], WPCPM_Mentor_Application_Form::countries(), true ) ) {
				$changes['country'] = $posted['country'];
			} else {
				$problems['country'] = __( 'Choose a country from the list.', 'wpcredits-program-manager' );
			}
		}

		// Languages and expertise: names of the lists or names the record holds, as a set, in the list's order.
		$sets = array(
			'languages' => array( WPCPM_Mentor_Application_Form::languages(), __( 'Choose languages from the list.', 'wpcredits-program-manager' ) ),
			'expertise' => array( WPCPM_Mentor_Application_Form::teams(), __( 'Choose areas from the list.', 'wpcredits-program-manager' ) ),
		);

		foreach ( $sets as $field => $set ) {
			if ( ! in_array( $field, $changed, true ) ) {
				continue;
			}

			$offered = array_merge( $set[0], array_diff( self::items( $record[ $field ] ), $set[0] ) );

			if ( array() !== array_diff( $posted[ $field ], $offered ) ) {
				$problems[ $field ] = $set[1];
				continue;
			}

			$changes[ $field ] = array_values( array_intersect( $offered, $posted[ $field ] ) );
		}

		// The hours: nothing, or a whole number of hours.
		if ( in_array( 'hours', $changed, true ) ) {
			if ( '' === $posted['hours'] || 1 === preg_match( self::hours_pattern(), $posted['hours'] ) ) {
				$changes['hours'] = $posted['hours'];
			} else {
				$problems['hours'] = __( 'Write a whole number of hours from 1 to 40.', 'wpcredits-program-manager' );
			}
		}

		// How many students the mentor can take: nothing, or a whole number, as the mentor's own card reads it.
		if ( in_array( 'places', $changed, true ) ) {
			$places = WPCPM_Mentor_Places::read( $posted['places'] );

			if ( null === $places ) {
				$problems['places'] = WPCPM_Mentor_Places::problem();
			} else {
				$changes['places'] = $places;
			}
		}

		// The sponsorship, cell by cell, on the cells the record holds.
		$cells = self::sponsorship_cells( $record, $posted, $changed, $problems );

		if ( null !== $cells ) {
			$changes['sponsorship'] = $cells;
		}

		return $changes;
	}

	/**
	 * The sponsorship cells the post asks for, or null when they stay as they are.
	 *
	 * A tick the person changed writes "Yes"; no tick writes "No" only where the cell holds "Yes", since any other text
	 * already reads as No. The sponsor drawn stays as it is when the post gives it back (`typed` stands for the company's
	 * name the record holds as text, so an untouched save keeps it); nothing removes the sponsor's key and the company's
	 * name; a sponsor the site approves is written as the key and the company's text is removed.
	 *
	 * @param array    $record   The mentor record.
	 * @param array    $posted   `posted()`.
	 * @param string[] $changed  `changed()`.
	 * @param string[] $problems Field => sentence; `sponsor` is added when the sponsor is refused.
	 * @return array|null The record's cells with the changes made, or null for no change.
	 */
	private static function sponsorship_cells( array $record, array $posted, array $changed, array &$problems ): ?array {
		$columns = WPCPM_People_Fill::COLUMNS['mentors'];
		$cells   = is_array( $record['sponsorship'] ) ? $record['sponsorship'] : array();
		$was     = $cells;

		foreach ( array(
			'sponsored'    => 'sponsored',
			'sponsor_list' => 'sponsor_list',
		) as $field => $cell ) {
			if ( ! in_array( $field, $changed, true ) ) {
				continue;
			}

			if ( '1' === $posted[ $field ] ) {
				$cells[ $columns[ $cell ] ] = 'Yes';
			} elseif ( 'Yes' === self::sponsorship( $record, $cell ) ) {
				$cells[ $columns[ $cell ] ] = 'No';
			}
		}

		if ( in_array( 'sponsor', $changed, true ) ) {
			if ( '' === $posted['sponsor'] ) {
				unset( $cells[ $columns['sponsor_name'] ], $cells[ $columns['sponsor_company'] ] );
			} elseif ( self::sponsor_approved( $posted['sponsor'] ) ) {
				$cells[ $columns['sponsor_name'] ] = $posted['sponsor'];
				unset( $cells[ $columns['sponsor_company'] ] );
			} else {
				$problems['sponsor'] = __( 'Choose a sponsor from the list.', 'wpcredits-program-manager' );
			}
		}

		return $cells === $was ? null : $cells;
	}

	/**
	 * Whether a sponsor's key is one the site approves.
	 *
	 * @param string $value The posted sponsor.
	 * @return bool
	 */
	private static function sponsor_approved( string $value ): bool {
		return isset( WPCPM_Sponsors_Index::approved()[ $value ] );
	}

	/**
	 * The sponsor the form draws as chosen: the sponsor's key the record holds; else `typed` when the record holds a
	 * company's name as text; else '' for none.
	 *
	 * @param array $record The mentor record.
	 * @return string
	 */
	private static function sponsor_value( array $record ): string {
		$named = self::sponsorship( $record, 'sponsor_name' );

		if ( WPCPM_Sponsors_Index::is_key( $named ) ) {
			return $named;
		}

		return '' !== self::sponsorship( $record, 'sponsor_company' ) ? 'typed' : '';
	}

	/**
	 * The names a record keeps as a list: a list's names, or the text kept in place of a list as one name.
	 *
	 * @param mixed $value A list, or text.
	 * @return string[] Each trimmed, none empty, each once, in the record's order.
	 */
	private static function items( $value ): array {
		$names = array();

		foreach ( is_array( $value ) ? $value : array( $value ) as $item ) {
			if ( is_scalar( $item ) && '' !== trim( (string) $item ) ) {
				$names[ trim( (string) $item ) ] = trim( (string) $item );
			}
		}

		return array_values( $names );
	}

	/**
	 * Draw the card of one mentor.
	 *
	 * @param mixed $key   The mentor's key, as the address gave it.
	 * @param array $frame What the dashboard gives the view: `page_name` (the page's H1, escaped markup, or '') and
	 *                     `messages` (a callable that prints the page's outcomes, after the head).
	 */
	public static function render( $key, array $frame = array() ): void {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			return;
		}

		$frame = array_merge(
			array(
				'page_name' => '',
				'messages'  => null,
			),
			$frame
		);
		$key   = is_scalar( $key ) ? trim( (string) $key ) : '';
		$found = self::find( $key );

		echo self::head( (string) $frame['page_name'], $key, $found ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::record_head().

		if ( null !== $found ) {
			echo WPCPM_Presence::line( 'mentor', $key ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Presence::line().
		}

		if ( is_callable( $frame['messages'] ) ) {
			call_user_func( $frame['messages'] );
		}

		// The last save's outcome, once, under the head that says whose page it is, as a student's page tells it.
		$flash = null !== $found ? self::outcome( $key ) : null;

		if ( null !== $flash ) {
			echo WPCPM_Dashboard_Card::message( $flash['tone'], $flash['text'], 'wpcpm-mentor-record__message' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the card's message.
		}

		WPCPM_Mentor_Invites::messages( '' );

		if ( ! WPCPM_People::on_site() ) {
			echo WPCPM_UI::intro( __( 'Read only: the site does not keep the record now. Change students and mentors in Airtable.', 'wpcredits-program-manager' ), 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
		}

		if ( null === $found ) {
			return;
		}

		$students = self::students( $key );

		echo WPCPM_UI::item_open( 'wpcpm-mentor-record', self::ANCHOR ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::item_open().
		echo self::details( $key, $found ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.

		if ( WPCPM_People::on_site() ) {
			$taken  = self::taken( $found );
			$change = $taken
				? WPCPM_UI::intro( __( 'This mentor\'s record was erased at their request, so it is not changed here.', 'wpcredits-program-manager' ), 'muted' )
				: self::details_fold( $key, $found, null !== $flash && self::OPEN_DETAILS === $flash['open'] );

			echo $change; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.

			if ( $taken ) {
				// Typing kept for a record being erased is not kept past the erasure.
				WPCPM_Flash::forget( self::KEPT_STATE . $key );
				WPCPM_Flash::forget( self::KEPT_NOTE . $key );
			} else {
				echo self::decide_area( $key, $found ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::decide().
			}
		}

		echo WPCPM_UI::inner_list(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup.
		echo self::fold( __( 'Students', 'wpcredits-program-manager' ), self::students_phrase( self::current_count( $students ) ), self::students_body( $students ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.

		if ( WPCPM_People::on_site() ) {
			echo self::notes_fold( $key, $found, null !== $flash && self::OPEN_NOTES === $flash['open'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
		}

		echo self::fold( __( 'History', 'wpcredits-program-manager' ), '', self::history_body( $key ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
		echo WPCPM_UI::inner_list_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup.
		echo '</article>';
	}

	/**
	 * The outcome of the last save for this mentor, taken once for this drawing.
	 *
	 * @param string $key The mentor's key.
	 * @return array{tone: string, text: string, open: string}|null Null when nothing waits, or what waits is for another mentor.
	 */
	private static function outcome( string $key ): ?array {
		$flash = WPCPM_Flash::take( self::FLASH );

		if ( ! is_array( $flash ) || ! isset( $flash['key'], $flash['tone'], $flash['text'] ) || $key !== $flash['key'] || ! is_string( $flash['text'] ) || '' === $flash['text'] ) {
			return null;
		}

		return array(
			'tone' => is_string( $flash['tone'] ) ? $flash['tone'] : 'info',
			'text' => $flash['text'],
			'open' => isset( $flash['open'] ) && is_string( $flash['open'] ) ? $flash['open'] : '',
		);
	}

	/*
	 * What is read
	 * --------------------------------------------------------------------
	 */

	/**
	 * The mentor's record, when the site holds one that is not removed.
	 *
	 * @param string $key The key, trimmed.
	 * @return array|null The record as `WPCPM_Mentor_Records::get()` answers it, or null.
	 */
	private static function find( string $key ): ?array {
		if ( ! WPCPM_People_Keys::is_mentor_key( $key ) ) {
			return null;
		}

		$row = WPCPM_People::mentor( $key, WPCPM_People::SOURCE_RECORD );

		if ( ! is_array( $row ) || ! isset( $row['post_id'] ) ) {
			return null;
		}

		$record = WPCPM_Mentor_Records::get( $row['post_id'] );

		return null === $record || ! empty( $record['removed'] ) ? null : $record;
	}

	/**
	 * A list the record keeps as one line: the items joined by a comma and a space; a text kept in place of a list is
	 * that text.
	 *
	 * @param mixed $value A list, or text.
	 * @return string
	 */
	private static function listed( $value ): string {
		if ( ! is_array( $value ) ) {
			return is_scalar( $value ) ? trim( (string) $value ) : '';
		}

		$items = array();

		foreach ( $value as $item ) {
			if ( is_scalar( $item ) && '' !== trim( (string) $item ) ) {
				$items[] = trim( (string) $item );
			}
		}

		return implode( ', ', $items );
	}

	/**
	 * The country as it is drawn: '' for none, and for a Countries record ID, which is never drawn.
	 *
	 * @param array $record The mentor record.
	 * @return string
	 */
	private static function country( array $record ): string {
		$place = is_scalar( $record['country'] ) ? trim( (string) $record['country'] ) : '';

		return '' === $place || WPCPM_Airtable::is_record_id( $place ) ? '' : $place;
	}

	/**
	 * One cell of the sponsorship, by its field.
	 *
	 * @param array  $record The mentor record.
	 * @param string $field  `sponsored`, `sponsor_company`, `sponsor_name` or `sponsor_list`.
	 * @return string The cell's text, trimmed; '' for none.
	 */
	private static function sponsorship( array $record, string $field ): string {
		$column = WPCPM_People_Fill::COLUMNS['mentors'][ $field ];
		$cells  = is_array( $record['sponsorship'] ) ? $record['sponsorship'] : array();

		return isset( $cells[ $column ] ) && is_scalar( $cells[ $column ] ) ? trim( (string) $cells[ $column ] ) : '';
	}

	/**
	 * The sponsor's name: the site's sponsor when the cell names one by its key, else the company's name as the cell
	 * holds it.
	 *
	 * @param array $record The mentor record.
	 * @return string
	 */
	private static function sponsor( array $record ): string {
		$named = self::sponsorship( $record, 'sponsor_name' );

		if ( WPCPM_Sponsors_Index::is_key( $named ) ) {
			$row = WPCPM_Sponsors_Index::row( $named );

			if ( is_array( $row ) && isset( $row['name'] ) && is_scalar( $row['name'] ) && '' !== trim( (string) $row['name'] ) ) {
				return trim( (string) $row['name'] );
			}
		}

		return self::sponsorship( $record, 'sponsor_company' );
	}

	/**
	 * The reference of the application the record names, when the post is one.
	 *
	 * @param array $record The mentor record.
	 * @return string '' for none.
	 */
	private static function application( array $record ): string {
		$id   = (int) $record['application'];
		$post = $id > 0 ? get_post( $id ) : null;

		if ( ! $post instanceof WP_Post || WPCPM_Mentor_Application::POST_TYPE !== $post->post_type ) {
			return '';
		}

		return trim( (string) WPCPM_Mentor_Application::reference_of( $post ) );
	}

	/**
	 * The application's reference as the way to the application, where the Administrator Dashboard has its page.
	 *
	 * @param array $record The mentor record.
	 * @return string Escaped markup; '' for a mentor with no application, and while its page is not there.
	 */
	private static function application_link( array $record ): string {
		$reference = self::application( $record );

		if ( '' === $reference || ! WPCPM_Administrators_Dashboard::is_view( WPCPM_Administrators_Dashboard::VIEW_MENTOR_APPLICATIONS ) ) {
			return '';
		}

		return '<a href="' . esc_url( WPCPM_Mentor_Applications_View::one_url( (int) $record['application'] ) ) . '">' . esc_html( $reference ) . '</a>';
	}

	/**
	 * The words of a yes or no answer the record keeps as text.
	 *
	 * @param string $text The cell's text.
	 * @return string "Yes" for the text Yes, "No" for any other, '' for none.
	 */
	private static function yes_no( string $text ): string {
		if ( '' === $text ) {
			return '';
		}

		return 'Yes' === $text ? __( 'Yes', 'wpcredits-program-manager' ) : __( 'No', 'wpcredits-program-manager' );
	}

	/*
	 * The drawing
	 * --------------------------------------------------------------------
	 */

	/**
	 * The address of a mentor's page with what the reader had chosen in the list, which its way back brings again.
	 *
	 * @param string     $key  The mentor's key; '' for the list itself.
	 * @param array|null $from The arguments of the page it is opened from; null reads this page's own.
	 * @return string Not escaped.
	 */
	private static function url( string $key, ?array $from = null ): string {
		return WPCPM_List_State::address( (string) WPCPM_Administrators_Dashboard::view_url( self::VIEW_MENTORS ), array( self::ARG_MENTOR => $key ) + WPCPM_List_State::carried( self::LIST_PREFIX, $from ) );
	}

	/**
	 * The page's head: the way back to the list, the mentor's name, the state's tag and the facts; or, when no mentor was
	 * found, the line that says so.
	 *
	 * @param string     $page_name The page's H1, escaped, or ''.
	 * @param string     $key       The key.
	 * @param array|null $record    The mentor record; null when none was found.
	 * @return string Escaped markup.
	 */
	private static function head( string $page_name, string $key, ?array $record ): string {
		$head = array(
			'page_name' => $page_name,
			'back'      => array(
				'label' => __( 'All mentors', 'wpcredits-program-manager' ),
				'href'  => self::url( '' ),
			),
		);

		if ( null === $record ) {
			return WPCPM_UI::record_head(
				$head + array(
					'name' => __( 'Mentors', 'wpcredits-program-manager' ),
					'lede' => __( 'This mentor is not on the site\'s record.', 'wpcredits-program-manager' ),
				)
			);
		}

		$name   = is_scalar( $record['name'] ) ? trim( (string) $record['name'] ) : '';
		$active = WPCPM_Mentor_Records::ACTIVE === (string) $record['state'];
		$place  = self::country( $record );
		$spoken = self::listed( $record['languages'] );
		$since  = is_numeric( $record['since'] ) ? (int) $record['since'] : 0;
		$facts  = array();

		// A record no account holds is never hidden, and says so first.
		if ( (int) $record['user_id'] <= 0 || ! get_userdata( (int) $record['user_id'] ) ) {
			$facts[] = __( 'Held by no account', 'wpcredits-program-manager' );
		}

		if ( '' !== $place ) {
			$facts[] = $place;
		}

		if ( '' !== $spoken ) {
			$facts[] = $spoken;
		}

		if ( $since > 0 ) {
			$facts[] = sprintf(
				/* translators: %s: the day the mentor started. */
				__( 'Since %s', 'wpcredits-program-manager' ),
				WPCPM_Dates::day( $since )
			);
		}

		return WPCPM_UI::record_head(
			$head + array(
				'id'    => 'wpcpm-mentor-record-title',
				'name'  => '' !== $name ? $name : $key,
				'tag'   => $active
					? array(
						'words' => __( 'Active', 'wpcredits-program-manager' ),
						'tone'  => 'green',
					)
					: array( 'words' => __( 'Inactive', 'wpcredits-program-manager' ) ),
				'facts' => $facts,
			)
		);
	}

	/**
	 * The record's details as a key and value table: a label and a value a row, a value that is empty in words, muted.
	 *
	 * @param string $key    The key.
	 * @param array  $record The mentor record.
	 * @return string Escaped markup.
	 */
	private static function details( string $key, array $record ): string {
		$label = array(
			'key'    => 'label',
			'label'  => '',
			'kind'   => 'text',
			'header' => true,
		);
		$text  = array(
			'key'   => 'value',
			'label' => '',
			'kind'  => 'text',
		);
		$token = array(
			'key'   => 'value',
			'label' => '',
			'kind'  => 'token',
		);
		$rows  = array(
			array_merge( array( __( 'Email address', 'wpcredits-program-manager' ), $token ), self::mail_line( $record ) ),
			array_merge( array( __( 'WordPress.org profile', 'wpcredits-program-manager' ), $text ), self::profile( $record ) ),
			array( __( 'Country', 'wpcredits-program-manager' ), $text, self::country( $record ) ),
			array( __( 'Languages', 'wpcredits-program-manager' ), $text, self::listed( $record['languages'] ) ),
			array( __( 'Expertise', 'wpcredits-program-manager' ), $text, self::listed( $record['expertise'] ) ),
			array( __( 'Available hours per week', 'wpcredits-program-manager' ), $text, is_scalar( $record['hours'] ) ? trim( (string) $record['hours'] ) : '' ),
			array( __( 'Students they can take', 'wpcredits-program-manager' ), $text, (string) $record['places'], __( 'Not said', 'wpcredits-program-manager' ) ),
			array( __( 'Sponsored', 'wpcredits-program-manager' ), $text, self::yes_no( self::sponsorship( $record, 'sponsored' ) ) ),
			array( __( 'Sponsor', 'wpcredits-program-manager' ), $text, self::sponsor( $record ) ),
			array( __( 'Looking for a sponsor', 'wpcredits-program-manager' ), $text, self::yes_no( self::sponsorship( $record, 'sponsor_list' ) ) ),
			array( __( 'Application', 'wpcredits-program-manager' ), $text, self::application( $record ), null, self::application_link( $record ) ),
			array_merge( array( __( 'Mentor Report Card', 'wpcredits-program-manager' ), $text ), self::report_card( (int) $record['user_id'] ) ),
			array( __( 'Last seen', 'wpcredits-program-manager' ), $text, self::last_seen( (int) $record['user_id'] ), __( 'Not on record', 'wpcredits-program-manager' ) ),
		);
		$out   = WPCPM_UI::table_open(
			array( $label, $text ),
			array(
				'keyvalue'   => true,
				'labelledby' => 'wpcpm-mentor-record-title',
			)
		);

		foreach ( $rows as $row ) {
			$out .= WPCPM_UI::row_open() . WPCPM_UI::cell( $label, esc_html( $row[0] ) );
			$out .= '' === $row[2]
				? WPCPM_UI::cell( $row[1], esc_html( $row[3] ?? __( 'Not recorded', 'wpcredits-program-manager' ) ), 'empty' )
				: WPCPM_UI::cell( $row[1], empty( $row[4] ) ? esc_html( $row[2] ) : $row[4] );
			$out .= WPCPM_UI::row_close();
		}

		if ( WPCPM_People::on_site() ) {
			$out .= WPCPM_UI::row_open() . WPCPM_UI::cell( $label, esc_html__( 'Invitation sent', 'wpcredits-program-manager' ) );
			$out .= WPCPM_UI::cell( $text, WPCPM_Mentor_Invites::told( (int) $record['user_id'], (string) $record['state'] ) );
			$out .= WPCPM_UI::row_close();
		}

		// Last, for whoever needs it: an export, a command or a message that names the record by it.
		$out .= WPCPM_UI::row_open() . WPCPM_UI::cell( $label, esc_html__( 'Mentor key', 'wpcredits-program-manager' ) );
		$out .= WPCPM_UI::cell( $text, WPCPM_UI::reference( $key ) ) . WPCPM_UI::row_close();

		return $out . WPCPM_UI::table_close();
	}

	/**
	 * The mentor's WordPress.org profile, when the record names one.
	 *
	 * @param array $record The mentor record.
	 * @return array{0: string, 1: null, 2: string} The username, '' for none; nothing of its own for an empty row; the escaped link.
	 */
	private static function profile( array $record ): array {
		$username = (string) WPCPM_Mentors_Sync::wporg_username( $record['profile'] );

		return array( $username, null, '<a href="' . esc_url( 'https://profiles.wordpress.org/' . rawurlencode( $username ) . '/' ) . '">' . WPCPM_UI::breakable( $username ) . '</a>' );
	}

	/**
	 * The address the mentor is written to: their account's, and the record's while no account holds one. A record that keeps
	 * another address names it, since the mentor may write from it. A student's page says it the same way.
	 *
	 * @param array $record The mentor record.
	 * @return array{0: string, 1: null, 2: string} The words, '' for none; nothing of its own for an empty row; the escaped markup.
	 */
	private static function mail_line( array $record ): array {
		$user = (int) $record['user_id'] > 0 ? get_userdata( (int) $record['user_id'] ) : false;
		$kept = is_scalar( $record['email'] ) ? trim( (string) $record['email'] ) : '';
		/* translators: %s: an email address, the one kept with the mentor's record, when the mentor's account has another. */
		$line = WPCPM_UI::mail_line( $user ? (string) $user->user_email : '', $kept, __( 'The record has another one: %s', 'wpcredits-program-manager' ) );

		// What is kept and is no address is shown as it is, so that somebody can put it right.
		return array( '' !== $line ? $line : $kept, null, $line );
	}

	/**
	 * The way to the Mentor Report Card as this mentor sees it, or why there is none.
	 *
	 * @param int $id The mentor's account; 0 for none.
	 * @return array{0: string, 1: string|null, 2: string} The words, '' for none; what the row says then; the escaped link.
	 */
	private static function report_card( int $id ): array {
		$page = (string) WPCPM_Mentors_Dashboard::page_url();
		$user = $id > 0 ? get_userdata( $id ) : false;

		if ( ! $user instanceof WP_User ) {
			return array( '', __( 'No account', 'wpcredits-program-manager' ), '' );
		}

		if ( '' === $page ) {
			return array( '', __( 'The page is not published', 'wpcredits-program-manager' ), '' );
		}

		if ( ! WPCPM_Mentors_Dashboard::mentor_gate( 'M8', $user ) ) {
			return array( '', __( 'Closed while the mentor is inactive', 'wpcredits-program-manager' ), '' );
		}

		$words = __( 'Open the Mentor Report Card', 'wpcredits-program-manager' );

		return array( $words, null, '<a href="' . esc_url( add_query_arg( WPCPM_Mentors_Dashboard::MENTOR_ARG, $id, $page ) ) . '">' . esc_html( $words ) . '</a>' );
	}

	/**
	 * The day the mentor's account last signed in or opened the site, whichever is later.
	 *
	 * @param int $id The account; 0 for none.
	 * @return string '' for a mentor with no account, and for one with neither on record.
	 */
	private static function last_seen( int $id ): string {
		$time = WPCPM_Mentor_Engagement::last_seen( array( $id ) )[ $id ] ?? 0;

		return $time > 0 ? WPCPM_Dates::day( $time ) : '';
	}

	/**
	 * The fold "Change the details": the form that changes the mentor's country, languages, expertise, hours, the
	 * students they can take and sponsorship.
	 *
	 * Closed, unless the last save asked for it open or its typing is kept for the form. The typing a refusal kept is drawn
	 * in place of the stored values, with each refusal's sentence at its field.
	 *
	 * @param string $key    The mentor's key.
	 * @param array  $record The mentor record.
	 * @param bool   $open   Whether the last save's outcome asks for the fold open.
	 * @return string Escaped markup.
	 */
	private static function details_fold( string $key, array $record, bool $open ): string {
		$typing   = self::kept_typing( self::KEPT_FORM . $key );
		$typed    = $typing['values'];
		$problems = $typing['problems'];
		$has      = array() !== $typed;
		$say      = static function ( string $field ) use ( $problems ): string {
			return isset( $problems[ $field ] ) && is_string( $problems[ $field ] ) ? $problems[ $field ] : '';
		};
		$text     = static function ( string $field, string $stored ) use ( $typed ): string {
			return isset( $typed[ $field ] ) && is_string( $typed[ $field ] ) ? $typed[ $field ] : $stored;
		};
		$list     = static function ( string $field, array $stored ) use ( $typed ): array {
			return isset( $typed[ $field ] ) && is_array( $typed[ $field ] ) ? $typed[ $field ] : $stored;
		};
		$tick     = static function ( string $field, bool $stored ) use ( $typed ): bool {
			return isset( $typed[ $field ] ) ? '1' === $typed[ $field ] : $stored;
		};
		$id       = static function ( string $field ) use ( $key ): string {
			return 'wpcpm-mrec-' . $field . '-' . $key;
		};
		$drawn    = self::drawn( $record );
		$spoken   = WPCPM_Spoken_Languages::spelled( self::items( $record['languages'] ) );
		$was      = array();

		foreach ( $drawn as $field => $value ) {
			$was[ 'was_' . $field ] = self::comparable( $field, $value );
		}

		$out = sprintf(
			'<form method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s">',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Saving', 'wpcredits-program-manager' )
		)
			. WPCPM_UI::nonce( self::ACTION_DETAILS . '_' . $key )
			. WPCPM_Institution_Details_Card::hidden_html(
				array_merge(
					array(
						'action' => self::ACTION_DETAILS,
						'key'    => $key,
					),
					$was
				)
			);

		$out .= self::country_field( $id( 'country' ), $text( 'country', self::country( $record ) ), $record, $say( 'country' ) );
		$out .= self::group_field( $id( 'languages' ), 'languages', __( 'Languages', 'wpcredits-program-manager' ), WPCPM_Mentor_Application_Form::languages(), $spoken, $list( 'languages', $spoken ), $say( 'languages' ) );
		$out .= self::group_field( $id( 'expertise' ), 'expertise', __( 'Expertise', 'wpcredits-program-manager' ), WPCPM_Mentor_Application_Form::teams(), self::items( $record['expertise'] ), $list( 'expertise', self::items( $record['expertise'] ) ), $say( 'expertise' ) );
		$out .= WPCPM_UI::field(
			array(
				'type'    => 'number',
				'id'      => $id( 'hours' ),
				'name'    => 'hours',
				'label'   => __( 'Available hours per week', 'wpcredits-program-manager' ),
				'value'   => $text( 'hours', $drawn['hours'] ),
				'problem' => $say( 'hours' ),
				'attrs'   => array(
					'min'  => 1,
					'max'  => self::HOURS_MAX,
					'step' => 1,
				),
			)
		);
		$out .= WPCPM_UI::field(
			array(
				'type'    => 'number',
				'id'      => $id( 'places' ),
				'name'    => 'places',
				'label'   => __( 'Students they can take', 'wpcredits-program-manager' ),
				'value'   => $text( 'places', $drawn['places'] ),
				'problem' => $say( 'places' ),
				'hint'    => sprintf(
					/* translators: 1: the most students a mentor can say, 20, 2: the setting Students per mentor. */
					__( 'From 0 to %1$s; 0 means none for now. Empty counts as %2$s.', 'wpcredits-program-manager' ),
					number_format_i18n( WPCPM_Mentor_Places::MOST ),
					number_format_i18n( WPCPM_Cohort_Timeline::ratio() )
				),
				'attrs'   => WPCPM_Mentor_Places::attrs(),
			)
		);
		$out .= self::tick( $id( 'sponsored' ), 'sponsored', __( 'Sponsored', 'wpcredits-program-manager' ), $tick( 'sponsored', 'Yes' === self::sponsorship( $record, 'sponsored' ) ) );
		$out .= self::sponsor_field( $id( 'sponsor' ), $record, $text( 'sponsor', self::sponsor_value( $record ) ), $say( 'sponsor' ) );
		$out .= self::tick( $id( 'sponsor-list' ), 'sponsor_list', __( 'List this mentor as looking for a sponsor', 'wpcredits-program-manager' ), $tick( 'sponsor_list', 'Yes' === self::sponsorship( $record, 'sponsor_list' ) ) );
		$out .= WPCPM_UI::actions(
			array(
				WPCPM_UI::button(
					array(
						'label' => __( 'Save the details', 'wpcredits-program-manager' ),
						'side'  => 'front',
					)
				),
			)
		) . '</form>';

		return WPCPM_UI::inner_open(
			array(
				'title' => __( 'Change the details', 'wpcredits-program-manager' ),
				'open'  => $open || $has || array() !== $problems,
			)
		) . $out . WPCPM_UI::inner_close();
	}

	/**
	 * What a refused save kept for this mentor's form, for this drawing: while the record is frozen and the typing was
	 * kept for the whole freeze, it is read and left, so every drawing shows it; otherwise it is taken, once.
	 *
	 * @param string $form The form's channel, with the mentor's key.
	 * @return array{values: array, problems: array}
	 */
	private static function kept_typing( string $form ): array {
		$entry = WPCPM_Flash::peek_kept( $form );

		if ( $entry['lasting'] && WPCPM_People_Freeze::holds() ) {
			return $entry;
		}

		return WPCPM_Flash::kept( $form );
	}

	/**
	 * The country: one field to type and pick, "Not recorded" first, a name the record holds that the list lacks as an
	 * option of its own.
	 *
	 * @param string $id      The field's id.
	 * @param string $current The name chosen.
	 * @param array  $record  The mentor record.
	 * @param string $problem The refusal's sentence, or ''.
	 * @return string Escaped markup.
	 */
	private static function country_field( string $id, string $current, array $record, string $problem ): string {
		$options = array( '' => __( 'Not recorded', 'wpcredits-program-manager' ) );
		$held    = self::country( $record );

		if ( '' !== $held && ! in_array( $held, WPCPM_Mentor_Application_Form::countries(), true ) ) {
			$options[ $held ] = $held;
		}

		foreach ( WPCPM_Mentor_Application_Form::countries() as $name ) {
			$options[ $name ] = $name;
		}

		return WPCPM_UI::field(
			array(
				'type'    => 'combo',
				'id'      => $id,
				'name'    => 'country',
				'label'   => __( 'Country', 'wpcredits-program-manager' ),
				'value'   => $current,
				'options' => $options,
				'problem' => $problem,
				'find'    => __( 'Type to find a country', 'wpcredits-program-manager' ),
				'none'    => __( 'No country has that name.', 'wpcredits-program-manager' ),
			)
		);
	}

	/**
	 * A group of boxes in columns, in a closed fold whose line names the ticked ones: each name of the list, and then each
	 * name the record holds that the list lacks, ticked.
	 *
	 * @param string   $id      The group's id.
	 * @param string   $name    The name posted, before the brackets.
	 * @param string   $legend  The group's legend.
	 * @param string[] $offered The names the site offers.
	 * @param string[] $held    The names the record holds.
	 * @param string[] $ticked  The names ticked.
	 * @param string   $problem The refusal's sentence, or ''.
	 * @return string Escaped markup.
	 */
	private static function group_field( string $id, string $name, string $legend, array $offered, array $held, array $ticked, string $problem ): string {
		$options = array();

		foreach ( array_merge( $offered, array_diff( $held, $offered ) ) as $item ) {
			$options[ $item ] = $item;
		}

		return WPCPM_UI::choices(
			array(
				'id'            => $id,
				'name'          => $name . '[]',
				'legend'        => $legend,
				'options'       => $options,
				'checked'       => array_values( $ticked ),
				'columns'       => true,
				'fold'          => __( 'None ticked', 'wpcredits-program-manager' ),
				'group_problem' => $problem,
			)
		);
	}

	/**
	 * One box to tick, alone.
	 *
	 * @param string $id     The box's id.
	 * @param string $name   The name posted.
	 * @param string $words  What the box says.
	 * @param bool   $ticked Whether it is ticked.
	 * @return string Escaped markup.
	 */
	private static function tick( string $id, string $name, string $words, bool $ticked ): string {
		return WPCPM_UI::choices(
			array(
				'id'      => $id,
				'name'    => $name,
				'options' => array( '1' => $words ),
				'checked' => $ticked ? array( '1' ) : array(),
			)
		);
	}

	/**
	 * The sponsor: one field to type and pick, "No sponsor" first; then the company's name the record holds as text, when
	 * it holds no sponsor's key; then the sponsors the site approves by name, and the one the record names when the site
	 * does not approve it.
	 *
	 * @param string $id      The field's id.
	 * @param array  $record  The mentor record.
	 * @param string $current The choice drawn: '', `typed` or a sponsor's key.
	 * @param string $problem The refusal's sentence, or ''.
	 * @return string Escaped markup.
	 */
	private static function sponsor_field( string $id, array $record, string $current, string $problem ): string {
		$options  = array( '' => __( 'No sponsor', 'wpcredits-program-manager' ) );
		$named    = self::sponsorship( $record, 'sponsor_name' );
		$company  = self::sponsorship( $record, 'sponsor_company' );
		$sponsors = array();

		if ( ! WPCPM_Sponsors_Index::is_key( $named ) && '' !== $company ) {
			$options['typed'] = $company;
		}

		foreach ( WPCPM_Sponsors_Index::approved() as $key => $row ) {
			$sponsors[ (string) $key ] = self::sponsor_name( (string) $key, $row );
		}

		if ( WPCPM_Sponsors_Index::is_key( $named ) && ! isset( $sponsors[ $named ] ) ) {
			$sponsors[ $named ] = self::sponsor_name( $named, WPCPM_Sponsors_Index::row( $named ) );
		}

		uksort(
			$sponsors,
			static function ( $a, $b ) use ( $sponsors ): int {
				$order = WPCPM_Dashboards::compare_names( $sponsors[ $a ], $sponsors[ $b ] );

				return 0 !== $order ? $order : strnatcmp( (string) $a, (string) $b );
			}
		);

		return WPCPM_UI::field(
			array(
				'type'    => 'combo',
				'id'      => $id,
				'name'    => 'sponsor',
				'label'   => __( 'Sponsor', 'wpcredits-program-manager' ),
				'value'   => $current,
				'options' => $options + $sponsors,
				'problem' => $problem,
				'find'    => __( 'Type to find a sponsor', 'wpcredits-program-manager' ),
				'none'    => __( 'No sponsor has that name.', 'wpcredits-program-manager' ),
			)
		);
	}

	/**
	 * A sponsor's name as the list reads it: the index's name, else the key.
	 *
	 * @param string     $key The sponsor's key.
	 * @param array|null $row The index's row, or null.
	 * @return string
	 */
	private static function sponsor_name( string $key, $row ): string {
		$name = is_array( $row ) && isset( $row['name'] ) && is_scalar( $row['name'] ) ? trim( (string) $row['name'] ) : '';

		return '' !== $name ? $name : $key;
	}

	/**
	 * One inner fold of the card's list, closed.
	 *
	 * @param string $title  The fold's title.
	 * @param string $second Its second piece, or ''.
	 * @param string $body   Its body, escaped markup.
	 * @param bool   $open   Whether it is drawn open.
	 * @return string Escaped markup.
	 */
	private static function fold( string $title, string $second, string $body, bool $open = false ): string {
		return WPCPM_UI::inner_item()
			. WPCPM_UI::inner_open(
				array(
					'title'  => $title,
					'second' => $second,
					'open'   => $open,
				)
			)
			. $body
			. WPCPM_UI::inner_close()
			. WPCPM_UI::inner_item_close();
	}

	/*
	 * The Decide area and the Notes fold
	 * --------------------------------------------------------------------
	 */

	/**
	 * The Decide area: the one decision the mentor's state allows, and the invitation. An active mentor gets Make inactive, a
	 * danger decision with a panel that holds an optional note; an inactive mentor gets Make active, the primary, at once,
	 * with its question. The panel is open when a refusal kept the note typed for it. Send invite, or Resend invite, stands
	 * beside it for a mentor who is invited (`WPCPM_Mentor_Invites::barred()`).
	 *
	 * @param string $key    The mentor's key.
	 * @param array  $record The mentor record.
	 * @return string Escaped markup.
	 */
	private static function decide_area( string $key, array $record ): string {
		$form = array(
			'method'          => 'post',
			'action'          => admin_url( 'admin-post.php' ),
			'data-wpcpm-once' => true,
		);
		$to   = WPCPM_Mentor_Records::INACTIVE === $record['state'] ? WPCPM_Mentor_Records::ACTIVE : WPCPM_Mentor_Records::INACTIVE;

		if ( ! in_array( $record['state'], array( WPCPM_Mentor_Records::ACTIVE, WPCPM_Mentor_Records::INACTIVE ), true ) ) {
			return '';
		}

		$field = 'wpcpm-mrec-state-note-' . $key;

		$hidden = static function () use ( $key, $to ): void {
			echo WPCPM_UI::nonce( self::ACTION_STATE . '_' . $key ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::nonce().
			$fields = WPCPM_Institution_Details_Card::hidden_html(
				array(
					'action' => self::ACTION_STATE,
					'key'    => $key,
					'to'     => $to,
				)
			);

			echo $fields; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the helper.
		};

		if ( WPCPM_Mentor_Records::ACTIVE === $to ) {
			// A refusal's kept note must not come back on a later Make inactive.
			self::kept_typing( self::KEPT_STATE . $key );

			$decision = array(
				'key'        => 'active',
				'label'      => __( 'Make active', 'wpcredits-program-manager' ),
				'kind'       => 'primary',
				'form_attrs' => $form,
				'hidden'     => $hidden,
				'confirm'    => __( 'Make this mentor active again? Nobody is emailed.', 'wpcredits-program-manager' ),
			);
		} else {
			$typing   = self::kept_typing( self::KEPT_STATE . $key );
			$problem  = isset( $typing['problems']['note'] ) && is_string( $typing['problems']['note'] ) ? $typing['problems']['note'] : '';
			$decision = array(
				'key'           => 'inactive',
				'label'         => __( 'Make inactive', 'wpcredits-program-manager' ),
				'kind'          => 'danger',
				'form_attrs'    => $form,
				'hidden'        => $hidden,
				'fields'        => WPCPM_UI::field(
					array(
						'type'    => 'textarea',
						'id'      => $field,
						'name'    => 'note',
						'label'   => __( 'Note', 'wpcredits-program-manager' ),
						'need'    => 'optional',
						'hint'    => __( 'Their current students keep them as their mentor until you change it on each enrollment. The mentor keeps their account. Nobody is emailed.', 'wpcredits-program-manager' ),
						'rows'    => 3,
						'value'   => isset( $typing['values']['note'] ) && is_string( $typing['values']['note'] ) ? $typing['values']['note'] : '',
						'problem' => $problem,
						'attrs'   => array( 'maxlength' => WPCPM_Person_Notes::MAX_LENGTH ),
					)
				),
				'confirm_label' => __( 'Make the mentor inactive', 'wpcredits-program-manager' ),
				'open'          => array() !== $typing['values'] || array() !== $typing['problems'],
			);
		}

		$invite = WPCPM_Mentor_Invites::decision( (int) $record['user_id'], self::url( $key ), (string) $record['state'] );

		$says = 'inactive' === $decision['key']
			? __( 'Make inactive asks you to confirm first. The mentor\'s current students keep them as their mentor until you change it on each enrollment.', 'wpcredits-program-manager' )
			: __( 'Make active emails nobody.', 'wpcredits-program-manager' );

		return WPCPM_UI::decide(
			array(
				'id'        => 'wpcpm-decide-mrec-' . $key,
				'level'     => 'h3',
				'side'      => 'front',
				'says'      => $says,
				'decisions' => array_values( array_filter( array( $decision, $invite ) ) ),
			)
		);
	}

	/**
	 * The Notes fold: every note the site keeps for the mentor, newest first, the imported ones signed as they were
	 * imported; then, but for an erased record, the form that adds one. Open when a refusal kept words for the form.
	 *
	 * @param string $key    The mentor's key.
	 * @param array  $record The mentor record.
	 * @param bool   $open   Whether the last outcome asks for the fold open.
	 * @return string Escaped markup.
	 */
	private static function notes_fold( string $key, array $record, bool $open ): string {
		$erased = self::taken( $record );
		$typing = $erased ? array(
			'values'   => array(),
			'problems' => array(),
		) : self::kept_typing( self::KEPT_NOTE . $key );
		$notes  = WPCPM_Person_Notes::for_key( $key );
		$body   = '';

		if ( array() === $notes ) {
			$body .= WPCPM_UI::list_empty( __( 'No notes yet.', 'wpcredits-program-manager' ) );
		} else {
			$body .= WPCPM_UI::list_open( array( 'facts' => 'under' ) );

			foreach ( $notes as $note ) {
				$time   = strtotime( $note['date'] . ' UTC' );
				$moment = false !== $time ? WPCPM_Dates::moment( $time ) : '';
				$facts  = '' !== $moment ? array( array( 'html' => '<time datetime="' . esc_attr( gmdate( 'c', $time ) ) . '">' . WPCPM_UI::whole( $moment ) . '</time>' ) ) : array();
				$author = trim( WPCPM_Enrollments::old_records_words( (string) $note['author_name'] ) );

				$body .= WPCPM_UI::row(
					array(
						'name'  => '' !== $author ? $author : $moment,
						'facts' => '' !== $author ? $facts : array(),
						'more'  => WPCPM_UI::note( (string) $note['text'] ),
					)
				);
			}

			$body .= WPCPM_UI::list_close();
		}

		if ( ! $erased ) {
			$body .= sprintf(
				'<form method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s">',
				esc_url( admin_url( 'admin-post.php' ) ),
				esc_attr__( 'Adding', 'wpcredits-program-manager' )
			)
				. WPCPM_UI::nonce( self::ACTION_NOTE . '_' . $key )
				. WPCPM_Institution_Details_Card::hidden_html(
					array(
						'action' => self::ACTION_NOTE,
						'key'    => $key,
					)
				)
				. WPCPM_UI::field(
					array(
						'type'    => 'textarea',
						'id'      => 'wpcpm-mrec-note-' . $key,
						'name'    => 'note',
						'label'   => __( 'Add a note', 'wpcredits-program-manager' ),
						'hint'    => __( 'Seen by Administrators only.', 'wpcredits-program-manager' ),
						'rows'    => 4,
						'value'   => isset( $typing['values']['note'] ) && is_string( $typing['values']['note'] ) ? $typing['values']['note'] : '',
						'problem' => isset( $typing['problems']['note'] ) && is_string( $typing['problems']['note'] ) ? $typing['problems']['note'] : '',
						'attrs'   => array( 'maxlength' => WPCPM_Person_Notes::MAX_LENGTH ),
					)
				)
				. WPCPM_UI::actions(
					array(
						WPCPM_UI::button(
							array(
								'label' => __( 'Add the note', 'wpcredits-program-manager' ),
								'kind'  => 'secondary',
								'side'  => 'front',
							)
						),
					)
				)
				. '</form>';
		}

		$count = WPCPM_Person_Notes::count_for( $key );

		return self::fold(
			__( 'Notes', 'wpcredits-program-manager' ),
			sprintf(
				/* translators: %s: how many notes the mentor has. */
				_n( '%s note', '%s notes', $count, 'wpcredits-program-manager' ),
				number_format_i18n( $count )
			),
			$body,
			$open || array() !== $typing['values'] || array() !== $typing['problems']
		);
	}

	/*
	 * The Students fold
	 * --------------------------------------------------------------------
	 */

	/**
	 * The mentor's students: the list view's enrollments whose mentor, trimmed, is the key exactly; the current ones first,
	 * each group by start newest first, an enrollment with none last, then by key.
	 *
	 * @param string $key The mentor's key.
	 * @return array[] The list view's enrollment rows.
	 */
	private static function students( string $key ): array {
		$list = WPCPM_People_Views::list_view();
		$rows = array();

		foreach ( isset( $list['enrollments'] ) && is_array( $list['enrollments'] ) ? $list['enrollments'] : array() as $row ) {
			if ( is_array( $row ) && isset( $row['key'], $row['mentor'] ) && trim( (string) $row['mentor'] ) === $key ) {
				$rows[] = $row;
			}
		}

		usort(
			$rows,
			static function ( array $a, array $b ): int {
				$now = WPCPM_Enrollment_States::is_current( (string) ( $a['state'] ?? '' ) );
				$was = WPCPM_Enrollment_States::is_current( (string) ( $b['state'] ?? '' ) );

				if ( $now !== $was ) {
					return $now ? -1 : 1;
				}

				$one = trim( (string) ( $a['start'] ?? '' ) );
				$two = trim( (string) ( $b['start'] ?? '' ) );

				if ( $one !== $two ) {
					if ( '' === $one || '' === $two ) {
						return '' === $one ? 1 : -1;
					}

					return strcmp( $two, $one );
				}

				return strcmp( (string) $a['key'], (string) $b['key'] );
			}
		);

		return $rows;
	}

	/**
	 * How many of the students are current.
	 *
	 * @param array[] $students `students()`.
	 * @return int
	 */
	private static function current_count( array $students ): int {
		$count = 0;

		foreach ( $students as $row ) {
			$count += WPCPM_Enrollment_States::is_current( (string) ( $row['state'] ?? '' ) ) ? 1 : 0;
		}

		return $count;
	}

	/**
	 * The Students fold's second piece.
	 *
	 * @param int $count How many current students.
	 * @return string Plain text.
	 */
	private static function students_phrase( int $count ): string {
		return sprintf(
			/* translators: %s: how many current students the mentor has. */
			_n( '%s current student', '%s current students', $count, 'wpcredits-program-manager' ),
			number_format_i18n( $count )
		);
	}

	/**
	 * The Students fold's body: a list of the students, or the one line that says there is none.
	 *
	 * @param array[] $students `students()`.
	 * @return string Escaped markup.
	 */
	private static function students_body( array $students ): string {
		if ( array() === $students ) {
			return WPCPM_UI::list_empty( __( 'No student has this mentor.', 'wpcredits-program-manager' ) );
		}

		$tracks = array();

		foreach ( WPCPM_Tracks::live() as $status => $track ) {
			$tracks[ (string) $track['key'] ] = WPCPM_Program::label( $status );
		}

		$out = WPCPM_UI::list_open( array( 'titles' => 'names' ) );

		foreach ( $students as $row ) {
			$key    = (string) $row['key'];
			$name   = trim( (string) ( $row['name'] ?? '' ) );
			$state  = (string) ( $row['state'] ?? '' );
			$track  = trim( (string) ( $row['track'] ?? '' ) );
			$school = WPCPM_Institutions_Index::row( trim( (string) ( $row['institution'] ?? '' ) ) );
			$start  = WPCPM_Dates::day( trim( (string) ( $row['start'] ?? '' ) ) );
			$facts  = array();

			if ( '' !== $track ) {
				$facts[] = isset( $tracks[ $track ] ) ? $tracks[ $track ] : $track;
			}

			if ( is_array( $school ) && isset( $school['name'] ) && '' !== trim( (string) $school['name'] ) ) {
				$facts[] = trim( (string) $school['name'] );
			}

			if ( '' !== $start ) {
				$facts[] = sprintf(
					/* translators: %s: the day the enrollment started. */
					__( 'Started %s', 'wpcredits-program-manager' ),
					$start
				);
			}

			$out .= WPCPM_UI::row(
				array(
					'name_html' => WPCPM_UI::breakable( '' !== $name ? $name : $key ),
					'href'      => add_query_arg( self::ARG_ENROLLMENT, $key, WPCPM_Administrators_Dashboard::view_url( self::VIEW_STUDENTS ) ),
					'tag'       => array(
						'words' => WPCPM_Enrollment_States::words( $state ),
						'tone'  => WPCPM_Enrollment_States::tone( $state ),
					),
					'facts'     => $facts,
				)
			);
		}

		return $out . WPCPM_UI::list_close();
	}

	/*
	 * The History fold
	 * --------------------------------------------------------------------
	 */

	/**
	 * The History fold's body: the latest rows the audit holds about the mentor, each its sentence, then when and who; the
	 * line that says only the latest are drawn; or the one line that says there is none.
	 *
	 * @param string $key The mentor's key.
	 * @return string Escaped markup.
	 */
	private static function history_body( string $key ): string {
		$entries = WPCPM_Institution_Audit::entries_for_mentor_rec( $key, self::HISTORY_SHOWN + 1 );

		if ( array() === $entries ) {
			return WPCPM_UI::list_empty( __( 'Nothing has been recorded for this mentor yet.', 'wpcredits-program-manager' ) );
		}

		$out = WPCPM_UI::list_open( array( 'facts' => 'under' ) );

		foreach ( array_slice( $entries, 0, self::HISTORY_SHOWN ) as $entry ) {
			$time   = isset( $entry['time'] ) ? (int) $entry['time'] : 0;
			$moment = (string) WPCPM_Dates::moment( $time );
			$facts  = array();

			if ( '' !== $moment ) {
				$facts[] = array( 'html' => '<time datetime="' . esc_attr( gmdate( 'c', $time ) ) . '">' . WPCPM_UI::whole( $moment ) . '</time>' );
			}

			$facts[] = WPCPM_Institution_History::who( $entry );
			$out    .= WPCPM_UI::row(
				array(
					'name'  => self::sentence( $entry ),
					'facts' => $facts,
				)
			);
		}

		$out .= WPCPM_UI::list_close();

		if ( count( $entries ) > self::HISTORY_SHOWN ) {
			$out .= WPCPM_UI::intro(
				sprintf(
					/* translators: %s: how many of the latest rows are shown, e.g. 50. */
					__( 'Showing the latest %s.', 'wpcredits-program-manager' ),
					number_format_i18n( self::HISTORY_SHOWN )
				),
				'muted'
			);
		}

		return $out;
	}

	/**
	 * What one history row says: its sentence, then the note an Administrator gave when the row holds one.
	 *
	 * @param array $entry One row of `WPCPM_Institution_Audit::entries_for_mentor_rec()`.
	 * @return string Plain text, never empty.
	 */
	private static function sentence( array $entry ): string {
		$message = WPCPM_Mentor_Records::history_sentence( $entry );
		$data    = isset( $entry['data'] ) && is_array( $entry['data'] ) ? $entry['data'] : array();
		$note    = isset( $data['note'] ) && is_scalar( $data['note'] ) ? trim( (string) $data['note'] ) : '';

		if ( '' === $message ) {
			$message = __( 'Something was recorded for this mentor.', 'wpcredits-program-manager' );
		}

		if ( '' === $note ) {
			return $message;
		}

		return sprintf(
			/* translators: 1: what happened, 2: the note an Administrator gave. */
			__( '%1$s Note: %2$s', 'wpcredits-program-manager' ),
			$message,
			$note
		);
	}
}
