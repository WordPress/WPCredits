<?php
/**
 * The enrollment card of the Administrator Dashboard.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * An enrollment's card, opened from the Students view (`?wpcpm_view=students&wpcpm_enrollment=<key>`): whose page it is,
 * the record's details in a key and value table and, once the site keeps the record, the fold "Change the details". It
 * is the mentor card's twin: one head and one container for both, drawn from the shared parts with no sheet of its own.
 *
 * **What it draws, in order:** the head (`WPCPM_UI::record_head()`: the way back to All students with what the reader had
 * chosen there, the student's name as the page's heading, the state's tag, then the track, the school, the start and the
 * mentor; titled "Students", with the one line that says the enrollment is not on the record, when none is found); who
 * else has the page open; the frame's messages; the card's own outcome; with the setting off, the muted line that says
 * the record is read only; then the item: the table, which ends with the key, in site mode the
 * folds "Registration answers" (open while a decision waits) and "Change the details", and what the cards of the Decide area and the folds add (`parts()`).
 *
 * **The Decide area** (site mode only) offers, in one row, exactly the decisions the enrollment's state allows and the
 * table of moves holds for a manager: one primary at most, a panel for each decision that needs a field, and the
 * decisions that need none act at once after a question. A panel opens when the typing a refused press kept names its
 * decision, or when the address asks for it with `ARG_DECIDE`. Reopen is offered only while the person, seen both
 * ways, holds no other current enrollment. The table says, for an enrolled student no account holds yet, why. Each form
 * posts the state the card drew, and a press made on a card whose state has changed since is refused with nothing sent. The
 * handlers make the moves on the `manager` ground and send what each move sends, once.
 *
 * **Which enrollment:** the key is read trimmed, from the site's record, as the people reader answers it; a key no live
 * enrollment holds, and a removed one, draw the head and its line and no item.
 *
 * **Privacy:** the student's email address is drawn (the owner, 30 December 2026: only Administrators see this page, and an
 * email that did not arrive is looked up by it), and so are the answers of the registration form, the accessibility needs
 * among them (the owner, 31 December 2026: they are read to decide about the student). The postal address is not, and never
 * a certificate code: the Student Report Card is the one place a code is read in the clear. The Certificate code row says
 * only that a code was given, and when. The folds at the end of the card draw the feedback answers, the history and the
 * Administrators' notes, which are seen by Administrators only; the notes and the registration's answers are neither read
 * nor drawn while the setting is off.
 *
 * **The details form** changes the track, the school, the mentor, the tutor and the dates through
 * `WPCPM_Enrollments::patch()` on the `manager` ground, the changed fields alone. Its handler checks, in order, the nonce
 * keyed to the posted key, the capability, the mode and the freeze; with the setting off a hand-made post is told the
 * record is read only and nothing is read or written.
 */
final class WPCPM_Enrollment_Card {

	/** The admin-post action of the details form. */
	const ACTION_DETAILS = 'wpcpm_enrollment_details';

	/** The admin-post action of a move the Decide area makes. */
	const ACTION_MOVE = 'wpcpm_enrollment_move';

	/** The admin-post action that sends the track's welcome email now. */
	const ACTION_WELCOME = 'wpcpm_enrollment_welcome';

	/** The admin-post action that adds an Administrators' note. */
	const ACTION_NOTE = 'wpcpm_enrollment_note';

	/** The query argument that opens the panel of a decision. */
	const ARG_DECIDE = 'wpcpm_decide';

	/** The dashboard's view of the students, where the card opens. */
	private const VIEW_STUDENTS = 'students';

	/** The query argument that names the enrollment. */
	private const ARG_ENROLLMENT = 'wpcpm_enrollment';

	/** The start of every argument of the list All students, by which its choices are carried along. */
	private const LIST_PREFIX = 'wpcpm_students';

	/** The flash channel every handler of the card lands its outcome on. */
	private const FLASH = 'enrollment-card';

	/** The form's name for the typing a refused save keeps: this and the enrollment's key. */
	private const KEPT = 'enrollment-details:';

	/** The form's name for the typing a refused move keeps: this and the enrollment's key. */
	private const KEPT_MOVE = 'enrollment-move:';

	/** The form's name for the typing a refused note keeps: this and the enrollment's key. */
	private const KEPT_NOTE = 'enrollment-note:';

	/** How many history rows the fold draws. */
	private const HISTORY_LIMIT = 50;

	/** How many more times a held person's lock is asked for before a note is refused, and how long each wait is. */
	private const NOTE_LOCK_RETRIES = 3;

	/** The wait between two asks of a held lock, in microseconds. */
	private const NOTE_LOCK_WAIT = 200000;

	/** How many seconds the same words by the same Administrator count as one note. */
	private const NOTE_AGAIN = 60;

	/**
	 * The decisions each state offers, in the order they are listed: a decision is drawn only when the table of moves
	 * holds its target.
	 *
	 * @var array<string, string[]>
	 */
	private const OFFERED = array(
		WPCPM_Enrollment_States::REGISTERED => array( 'enroll', 'not_continuing', 'spam' ),
		WPCPM_Enrollment_States::ENROLLED   => array( 'graduate', 'pause', 'pending', 'welcome', 'drop_out', 'not_continuing', 'failed' ),
		WPCPM_Enrollment_States::PAUSED     => array( 'resume', 'drop_out', 'not_continuing' ),
		WPCPM_Enrollment_States::PENDING    => array( 'graduate', 'back' ),
	);

	/**
	 * The state each decision moves the enrollment to; a Reopen goes back to the state the enrollment was closed from.
	 *
	 * @var array<string, string>
	 */
	private const TARGETS = array(
		'enroll'         => WPCPM_Enrollment_States::ENROLLED,
		'resume'         => WPCPM_Enrollment_States::ENROLLED,
		'back'           => WPCPM_Enrollment_States::ENROLLED,
		'pause'          => WPCPM_Enrollment_States::PAUSED,
		'pending'        => WPCPM_Enrollment_States::PENDING,
		'graduate'       => WPCPM_Enrollment_States::GRADUATED,
		'drop_out'       => WPCPM_Enrollment_States::DROPPED_OUT,
		'not_continuing' => WPCPM_Enrollment_States::NOT_MOVING_FORWARD,
		'failed'         => WPCPM_Enrollment_States::FAILED,
		'spam'           => WPCPM_Enrollment_States::SPAM,
	);

	/**
	 * The decisions that open a panel, each with the fields its panel posts, in the order the panel draws them.
	 *
	 * @var array<string, string[]>
	 */
	private const PANELS = array(
		'enroll'         => array( 'track', 'mentor', 'start', 'welcome' ),
		'graduate'       => array( 'graduates_on', 'note' ),
		'drop_out'       => array( 'reason', 'note' ),
		'not_continuing' => array( 'note' ),
		'reopen'         => array( 'why' ),
	);

	/** The fields the details form posts, in the order it draws them. */
	private const FIELDS = array( 'track', 'institution', 'mentor', 'tutor', 'start', 'end' );

	/**
	 * The registration's questions left out when no answer is kept, any other says so: those the table above answers, and
	 * the consent, which a registration made on the site keeps itself, with its evidence.
	 */
	private const REGISTRATION_ELSEWHERE = array( 'name', 'email', 'institution', 'tutor', 'tutor_email', 'consent' );

	/**
	 * Hook the handlers of the details form, of the decisions, of the welcome press and of the note form.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION_DETAILS, array( __CLASS__, 'handle_details' ) );
		add_action( 'admin_post_' . self::ACTION_MOVE, array( __CLASS__, 'handle_move' ) );
		add_action( 'admin_post_' . self::ACTION_WELCOME, array( __CLASS__, 'handle_welcome' ) );
		add_action( 'admin_post_' . self::ACTION_NOTE, array( __CLASS__, 'handle_note' ) );
	}

	/**
	 * Draw the card of one enrollment.
	 *
	 * @param mixed $key   The enrollment's key, as the address gave it.
	 * @param array $frame What the dashboard gives the view: `page_name` (the page's H1, escaped markup, or '') and
	 *                     `messages` (a callable that prints the page's outcomes, after the head).
	 */
	public static function render( $key, array $frame = array() ): void {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			return;
		}

		$frame  = array_merge(
			array(
				'page_name' => '',
				'messages'  => null,
			),
			$frame
		);
		$key    = is_scalar( $key ) ? trim( (string) $key ) : '';
		$record = WPCPM_People::enrollment( $key, WPCPM_People::SOURCE_RECORD );

		// The head, the details and the box of Enroll each say whose choice a waiting student's track is, from one read.
		if ( null !== $record && WPCPM_People::on_site() ) {
			$record = WPCPM_Institution_Student_Track::with_history( array( $record ) )[0];
		}

		echo self::head( (string) $frame['page_name'], $record ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::record_head().

		if ( null !== $record ) {
			echo WPCPM_Presence::line( 'student', (string) $record['key'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Presence::line().
		}

		if ( is_callable( $frame['messages'] ) ) {
			call_user_func( $frame['messages'] );
		}

		echo self::outcome(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Dashboard_Card::message().

		if ( class_exists( 'WPCPM_Student_Invites' ) ) {
			WPCPM_Student_Invites::messages( '' );
		}

		if ( ! WPCPM_People::on_site() ) {
			echo WPCPM_UI::intro( self::read_only_words(), 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
		}

		if ( null === $record ) {
			return;
		}

		echo WPCPM_UI::item_open( 'wpcpm-enrollment-record', 'wpcpm-enrollment-record' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::item_open().
		echo self::details( $record ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.

		if ( WPCPM_People::on_site() ) {
			echo self::registration_fold( $record ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
			echo self::details_form( $record ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
		}

		echo self::parts( $record ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the part that draws it.
		echo '</article>';
	}

	/**
	 * What the later parts of the card draw inside the item, after "Change the details": the Decide area in site mode,
	 * then the folds in one list.
	 *
	 * @param array $record The enrollment, as the people reader answers it.
	 * @return string Escaped markup.
	 */
	private static function parts( array $record ): string {
		return ( WPCPM_People::on_site() ? self::decide_area( $record ) : '' ) . self::folds( $record );
	}

	/*
	 * Words
	 * --------------------------------------------------------------------
	 */

	/**
	 * The muted line the card carries while the site does not keep the record.
	 *
	 * @return string Plain text.
	 */
	private static function read_only_words(): string {
		return __( 'Read only: the site does not keep the record now. Change students and mentors in Airtable.', 'wpcredits-program-manager' );
	}

	/*
	 * What is read
	 * --------------------------------------------------------------------
	 */

	/**
	 * A text a record keeps, trimmed; '' for anything that is no text.
	 *
	 * @param mixed $value A field.
	 * @return string
	 */
	private static function text( $value ): string {
		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}

	/**
	 * The live tracks by their key: the track's name and the status it is kept under.
	 *
	 * @return array<string, array{status: string, name: string}>
	 */
	private static function tracks(): array {
		$labels = WPCPM_Program::labels();
		$out    = array();

		foreach ( WPCPM_Tracks::live() as $status => $track ) {
			if ( ! is_array( $track ) || ! isset( $track['key'] ) || '' === self::text( $track['key'] ) ) {
				continue;
			}

			$name = isset( $labels[ $status ] ) ? self::text( $labels[ $status ] ) : '';

			$out[ self::text( $track['key'] ) ] = array(
				'status' => (string) $status,
				'name'   => '' !== $name ? $name : self::text( $track['label'] ?? '' ),
			);
		}

		return $out;
	}

	/**
	 * The track's name as it is drawn: the live track's name, else the key as kept; '' for none.
	 *
	 * @param string $track The enrollment's track.
	 * @return string
	 */
	private static function track_name( string $track ): string {
		$tracks = self::tracks();

		return isset( $tracks[ $track ] ) ? $tracks[ $track ]['name'] : $track;
	}

	/**
	 * What the head of the card says of the track: its name, and while the student waits for a decision whether it was
	 * chosen, only asked for, or none yet.
	 *
	 * @param array $record The enrollment.
	 * @return string '' for none.
	 */
	private static function track_words( array $record ): string {
		$line = WPCPM_People::on_site() ? WPCPM_Institution_Student_Track::line( $record ) : '';

		return '' !== $line ? $line : self::track_name( self::text( $record['track'] ) );
	}

	/**
	 * The institution's name, when the index holds the institution.
	 *
	 * @param string $institution The institution's record ID.
	 * @return string '' for none.
	 */
	private static function school_name( string $institution ): string {
		$row = WPCPM_Institutions_Index::row( $institution );

		return is_array( $row ) && isset( $row['name'] ) ? self::text( $row['name'] ) : '';
	}

	/**
	 * The mentor's name: the record's, else the key as kept.
	 *
	 * @param string $mentor The enrollment's mentor key.
	 * @return string '' for none.
	 */
	private static function mentor_name( string $mentor ): string {
		if ( '' === $mentor ) {
			return '';
		}

		$row  = WPCPM_People::mentor( $mentor, WPCPM_People::SOURCE_RECORD );
		$name = is_array( $row ) && isset( $row['name'] ) ? self::text( $row['name'] ) : '';

		return '' !== $name ? $name : $mentor;
	}

	/**
	 * The tutor's name and address as the enrollment keeps them.
	 *
	 * @param array $record The enrollment.
	 * @return array{name: string, email: string}
	 */
	private static function tutor_of( array $record ): array {
		if ( ! is_array( $record['tutor'] ) ) {
			return array(
				'name'  => self::text( $record['tutor'] ),
				'email' => '',
			);
		}

		return array(
			'name'  => self::text( $record['tutor']['name'] ?? '' ),
			'email' => strtolower( self::text( $record['tutor']['email'] ?? '' ) ),
		);
	}

	/**
	 * A day the record keeps, in the site's format.
	 *
	 * @param mixed $value A `Y-m-d` text.
	 * @return string '' for none.
	 */
	private static function day( $value ): string {
		return is_string( $value ) ? WPCPM_Dates::day( trim( $value ) ) : '';
	}

	/**
	 * The graduation's map, as a list that is always there.
	 *
	 * @param array $record The enrollment.
	 * @return array
	 */
	private static function graduation_of( array $record ): array {
		return is_array( $record['graduation'] ) ? $record['graduation'] : array();
	}

	/**
	 * The welcome email's words: when it was sent, that it was sent before the move, or that it was not sent.
	 *
	 * @param array $record The enrollment.
	 * @return string '' when it was sent on a day nobody can read.
	 */
	private static function welcome_words( array $record ): string {
		$state = WPCPM_Enrollment_Emails::welcome_state( $record );

		if ( 'before' === $state ) {
			return __( 'Before the move', 'wpcredits-program-manager' );
		}

		if ( 'sent' !== $state ) {
			return __( 'Not sent yet', 'wpcredits-program-manager' );
		}

		$mailed = is_array( $record['mailed'] ) ? $record['mailed'] : array();
		$stamp  = isset( $mailed[ WPCPM_Enrollment_Emails::WELCOME ] ) && is_array( $mailed[ WPCPM_Enrollment_Emails::WELCOME ] ) ? $mailed[ WPCPM_Enrollment_Emails::WELCOME ] : array();
		$day    = WPCPM_Dates::day( isset( $stamp['at'] ) && is_numeric( $stamp['at'] ) ? (int) $stamp['at'] : 0 );

		return '' === $day ? '' : sprintf(
			/* translators: %s: the day the welcome email was sent. */
			__( 'Sent on %s', 'wpcredits-program-manager' ),
			$day
		);
	}

	/**
	 * The graduation date's words: the day it is planned for while the student can still graduate on it, else the day
	 * it happened. A Reopen keeps the day of the graduation before, and a student who left keeps the day once planned:
	 * neither is what happens next, so the one is said only when no new day is chosen, and the other not at all.
	 *
	 * @param array $record The enrollment.
	 * @return string '' for neither.
	 */
	private static function graduation_words( array $record ): string {
		$planned = WPCPM_Enrollment_States::is_current( self::text( $record['state'] ) ) ? self::day( $record['graduates_on'] ) : '';

		if ( '' === $planned ) {
			return self::day( self::graduation_of( $record )['date'] ?? '' );
		}

		return sprintf(
			/* translators: %s: the day the student is due to graduate. */
			__( 'Graduates on %s', 'wpcredits-program-manager' ),
			$planned
		);
	}

	/*
	 * The drawing
	 * --------------------------------------------------------------------
	 */

	/**
	 * The card's own outcome, the one place every handler of the card lands.
	 *
	 * @return string Escaped markup, '' for none.
	 */
	private static function outcome(): string {
		$flash = WPCPM_Flash::take( self::FLASH );

		if ( ! is_array( $flash ) || ! isset( $flash['text'] ) || ! is_scalar( $flash['text'] ) || '' === trim( (string) $flash['text'] ) ) {
			return '';
		}

		// What was said in the freeze's words is not said again once the freeze is lifted.
		if ( ! empty( $flash['frozen'] ) && ! ( class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds() ) ) {
			return '';
		}

		return WPCPM_Dashboard_Card::message( isset( $flash['tone'] ) && is_scalar( $flash['tone'] ) ? (string) $flash['tone'] : 'info', trim( (string) $flash['text'] ) );
	}

	/**
	 * The address of a student's page with what the reader had chosen in the list, which its way back brings again.
	 *
	 * @param string     $key  The enrollment's key.
	 * @param array|null $from The arguments of the page it is opened from; null reads this page's own.
	 * @return string Not escaped.
	 */
	private static function url( string $key, ?array $from = null ): string {
		return WPCPM_List_State::address( (string) WPCPM_Administrators_Dashboard::view_url( self::VIEW_STUDENTS ), array( self::ARG_ENROLLMENT => $key ) + WPCPM_List_State::carried( self::LIST_PREFIX, $from ) );
	}

	/**
	 * The page's head: the way back to the list, the student's name, the state's tag and the facts; or, when no enrollment
	 * was found, the line that says so.
	 *
	 * @param string     $page_name The page's H1, escaped, or ''.
	 * @param array|null $record    The enrollment; null when none was found.
	 * @return string Escaped markup.
	 */
	private static function head( string $page_name, ?array $record ): string {
		$head = array(
			'page_name' => $page_name,
			'back'      => array(
				'label' => __( 'All students', 'wpcredits-program-manager' ),
				'href'  => WPCPM_List_State::address( (string) WPCPM_Administrators_Dashboard::view_url( self::VIEW_STUDENTS ), WPCPM_List_State::carried( self::LIST_PREFIX ) ),
			),
		);

		if ( null === $record ) {
			return WPCPM_UI::record_head(
				$head + array(
					'name' => __( 'Students', 'wpcredits-program-manager' ),
					'lede' => __( 'This enrollment is not on the site\'s record.', 'wpcredits-program-manager' ),
				)
			);
		}

		$key     = (string) $record['key'];
		$name    = self::text( $record['name'] );
		$user_id = (int) $record['user_id'];
		$held    = $user_id > 0 && (bool) get_userdata( $user_id );
		$state   = (string) $record['state'];
		$track   = self::track_words( $record );
		$school  = self::school_name( self::text( $record['institution'] ) );
		$start   = self::day( $record['start'] );
		$mentor  = self::mentor_name( self::text( $record['mentor'] ) );
		$facts   = array();

		if ( ! $held ) {
			$facts[] = __( 'Held by no account', 'wpcredits-program-manager' );
		}

		if ( '' !== $track ) {
			$facts[] = $track;
		}

		if ( '' !== $school ) {
			$facts[] = $school;
		}

		if ( '' !== $start ) {
			// Who waits for a decision has started nothing: the day is the one asked for (1.123.162).
			$facts[] = sprintf(
				WPCPM_Enrollment_States::REGISTERED === $state
					? /* translators: %s: the day the student asked to start. */ __( 'Asked to start %s', 'wpcredits-program-manager' )
					: /* translators: %s: the day the enrollment started. */ __( 'Started %s', 'wpcredits-program-manager' ),
				$start
			);
		}

		$facts[] = '' !== $mentor
			? sprintf(
				/* translators: %s: the mentor's name. */
				__( 'Mentor: %s', 'wpcredits-program-manager' ),
				$mentor
			)
			: __( 'No mentor', 'wpcredits-program-manager' );

		return WPCPM_UI::record_head(
			$head + array(
				'id'    => 'wpcpm-enrollment-record-title',
				'name'  => '' !== $name ? $name : $key,
				'tag'   => array(
					'words' => WPCPM_Enrollment_States::words( $state ),
					'tone'  => WPCPM_Enrollment_States::tone( $state ),
				),
				'facts' => $facts,
			)
		);
	}

	/**
	 * The record's details as a key and value table: a label and a value a row, a value that is empty in words, muted.
	 *
	 * @param array $record The enrollment.
	 * @return string Escaped markup.
	 */
	private static function details( array $record ): string {
		$label  = array(
			'key'    => 'label',
			'label'  => '',
			'kind'   => 'text',
			'header' => true,
		);
		$text   = array(
			'key'   => 'value',
			'label' => '',
			'kind'  => 'text',
		);
		$track  = self::text( $record['track'] );
		$tracks = self::tracks();
		$status = isset( $tracks[ $track ] ) ? $tracks[ $track ]['status'] : self::text( $record['status'] );
		$none   = __( 'Not recorded', 'wpcredits-program-manager' );
		$tutor  = self::tutor_of( $record );
		$mail   = WPCPM_UI::mail_line( $tutor['email'], '', '' );
		// While the student waits, the row says who chose the track, or that it is only what the student asked for.
		$chose  = WPCPM_People::on_site() ? WPCPM_Institution_Student_Track::said( $record )['chose'] : '';
		$rows   = array(
			array( __( 'Track', 'wpcredits-program-manager' ), '' !== $chose ? $chose : self::track_words( $record ), $none ),
			array( __( 'Institution', 'wpcredits-program-manager' ), self::school_name( self::text( $record['institution'] ) ), __( 'No institution', 'wpcredits-program-manager' ) ),
			array( __( 'Mentor', 'wpcredits-program-manager' ), self::mentor_name( self::text( $record['mentor'] ) ), __( 'No mentor', 'wpcredits-program-manager' ) ),
			array( __( 'Tutor', 'wpcredits-program-manager' ), esc_html( $tutor['name'] ) . ( '' !== $mail && '' !== $tutor['name'] ? WPCPM_UI::cell_sub( '', $mail ) : $mail ), __( 'No tutor', 'wpcredits-program-manager' ), true ),
			array( __( 'Start date', 'wpcredits-program-manager' ), self::day( $record['start'] ), $none ),
			array( __( 'End date', 'wpcredits-program-manager' ), self::day( $record['end'] ), $none ),
			array( __( 'Hours', 'wpcredits-program-manager' ), WPCPM_Program::hours_text( self::text( $record['hours'] ), $status ), $none ),
			array( __( 'Welcome email', 'wpcredits-program-manager' ), self::welcome_words( $record ), $none ),
		);
		$invite = WPCPM_People::on_site() && class_exists( 'WPCPM_Student_Invites' )
			? WPCPM_Student_Invites::words( (int) $record['user_id'] )
			: '';

		// The one row whose value is markup: when the student was invited to their account.
		if ( '' !== $invite ) {
			$rows[] = array( __( 'Invitation sent', 'wpcredits-program-manager' ), $invite, '', true );
		}

		// An enrolled student no account holds yet says why, once the site keeps the record.
		if ( WPCPM_People::on_site() && WPCPM_Enrollment_States::ENROLLED === (string) $record['state'] && 0 === (int) $record['user_id'] ) {
			array_splice( $rows, 3, 0, array( array( __( 'Student account', 'wpcredits-program-manager' ), self::account_line( $record ), $none ) ) );
		}

		// First, since the student is known by it: markup, for it leads to the reader's own mail.
		array_unshift( $rows, array( __( 'Email address', 'wpcredits-program-manager' ), self::mail_line( $record ), $none, true ) );

		// The code itself is never drawn, and the row exists only once the site keeps the record and a code was given.
		$given = self::day( self::graduation_of( $record )['code_date'] ?? '' );

		if ( WPCPM_People::on_site() && '' !== $given ) {
			$rows[] = array(
				__( 'Certificate code', 'wpcredits-program-manager' ),
				sprintf(
					/* translators: %s: the day the student was given the certificate code. */
					__( 'Given on %s', 'wpcredits-program-manager' ),
					$given
				),
				$none,
			);
		}

		$rows[] = array( __( 'Graduation date', 'wpcredits-program-manager' ), self::graduation_words( $record ), $none );

		if ( WPCPM_Enrollment_States::DROPPED_OUT === (string) $record['state'] ) {
			$rows[] = array( __( 'Reason', 'wpcredits-program-manager' ), self::text( $record['reason'] ), $none );
		}

		$rows[] = self::report_card( (int) $record['user_id'] );
		// Last, for whoever needs it: an export, a command or a message that names the record by it.
		$rows[] = array( __( 'Enrollment key', 'wpcredits-program-manager' ), WPCPM_UI::reference( (string) $record['key'] ), $none, true );

		$out = WPCPM_UI::table_open(
			array( $label, $text ),
			array(
				'keyvalue'   => true,
				'labelledby' => 'wpcpm-enrollment-record-title',
			)
		);

		foreach ( $rows as $row ) {
			$out .= WPCPM_UI::row_open() . WPCPM_UI::cell( $label, esc_html( $row[0] ) );
			$out .= '' === $row[1]
				? WPCPM_UI::cell( $text, esc_html( $row[2] ), 'empty' )
				: WPCPM_UI::cell( $text, empty( $row[3] ) ? esc_html( $row[1] ) : $row[1] );
			$out .= WPCPM_UI::row_close();
		}

		return $out . WPCPM_UI::table_close();
	}

	/**
	 * The row that leads to the student's Student Report Card, or says why there is none.
	 *
	 * @param int $user_id The account that holds the enrollment; 0 for none.
	 * @return array A row of `details()`: its label, its value, what it says with none, and that the value is markup.
	 */
	private static function report_card( int $user_id ): array {
		$held = $user_id > 0 && (bool) get_userdata( $user_id );
		$href = $held ? (string) WPCPM_Students_Dashboard::card_url( $user_id ) : '';

		return array(
			__( 'Student Report Card', 'wpcredits-program-manager' ),
			'' !== $href ? '<a href="' . esc_url( $href ) . '">' . esc_html__( 'Open the Student Report Card', 'wpcredits-program-manager' ) . '</a>' : '',
			$held ? __( 'The page is not published', 'wpcredits-program-manager' ) : __( 'No account', 'wpcredits-program-manager' ),
			true,
		);
	}

	/**
	 * What the student answered in the registration form (WordPress/WPCredits#353), as the record keeps it: by the form's
	 * own questions, in its order. Open while the student waits for a decision, for that is when it is read, and closed
	 * after it. What the table above says already is not said twice: the name, the address, the school, the tutor and the
	 * dates are drawn when the student answered something else than the record says now. A record brought over from the old
	 * records holds only some of the answers: a question with none says so, also the track and the dates, for what the
	 * student asked for is not known then; only one of `REGISTRATION_ELSEWHERE` is left out. The accessibility needs come from their one reader (`WPCPM_People::access_of()`), which says who may read them.
	 *
	 * @param array $record The enrollment.
	 * @return string Escaped markup.
	 */
	private static function registration_fold( array $record ): string {
		$kept    = is_array( $record['registration'] ) ? $record['registration'] : array();
		$columns = WPCPM_Mentors_Sync::fields();
		$tutor   = self::tutor_of( $record );
		$count   = 0;
		$above   = array(
			'name'        => self::text( $record['name'] ),
			'email'       => self::text( $record['email'] ),
			'institution' => self::school_name( self::text( $record['institution'] ) ),
			'tutor'       => $tutor['name'],
			'tutor_email' => $tutor['email'],
			'start'       => self::text( $record['start'] ),
			'end'         => self::text( $record['end'] ),
		);
		$missing = __( 'Not recorded', 'wpcredits-program-manager' );
		// An Administrator who is also a school's member is shown no needs, and is told so: "Not recorded" would say none.
		$fenced = class_exists( 'WPCPM_Institution_Members' ) && '' !== trim( (string) get_user_meta( get_current_user_id(), WPCPM_Institution_Members::META_RECORD_ID, true ) );
		$label  = array(
			'key'    => 'label',
			'label'  => '',
			'kind'   => 'text',
			'header' => true,
		);
		$value  = array(
			'key'   => 'value',
			'label' => '',
			'kind'  => 'text',
		);
		$table  = WPCPM_UI::table_open(
			array( $label, $value ),
			array(
				'keyvalue' => true,
				'caption'  => __( 'Registration answers', 'wpcredits-program-manager' ),
			)
		);

		foreach ( WPCPM_Student_Registration_Form::fields() as $question => $spec ) {
			// Two questions are kept under another name than the form's.
			$answer = array(
				'track'   => 'track_name',
				'consent' => 'privacy',
			)[ $question ] ?? $question;
			$column = $columns[ WPCPM_Student_Airtable_Row::ANSWERS[ $answer ] ] ?? '';
			$text   = 'access' === $question ? self::text( WPCPM_People::access_of( (string) $record['key'], get_current_user_id() ) ) : self::text( $kept[ $column ] ?? '' );

			if ( '' === $text ? in_array( $question, self::REGISTRATION_ELSEWHERE, true ) : isset( $above[ $question ] ) && 0 === strcasecmp( $text, $above[ $question ] ) ) {
				continue;
			}

			$table .= WPCPM_UI::row_open() . WPCPM_UI::cell( $label, esc_html( (string) $spec['label'] ) );

			if ( '' === $text ) {
				$table .= WPCPM_UI::cell( $value, esc_html( 'access' === $question && $fenced ? __( 'Not shown to school members', 'wpcredits-program-manager' ) : $missing ), 'empty' );
			} else {
				++$count;
				$table .= WPCPM_UI::cell( $value, self::registration_answer( (string) $spec['type'], $text ) );
			}

			$table .= WPCPM_UI::row_close();
		}

		return WPCPM_UI::inner_open(
			array(
				'title'  => __( 'Registration answers', 'wpcredits-program-manager' ),
				'second' => sprintf(
					/* translators: %s: how many answers of a student's registration form the site keeps. */
					_n( '%s answer', '%s answers', $count, 'wpcredits-program-manager' ),
					number_format_i18n( $count )
				),
				'open'   => WPCPM_Enrollment_States::REGISTERED === (string) $record['state'],
			)
		) . $table . WPCPM_UI::table_close() . WPCPM_UI::inner_close();
	}

	/**
	 * One answer of the registration form as it is read: a day in the site's format, an address that may break, "Agreed"
	 * for a statement, which is kept only when it was agreed to, and any other as it was typed, with its line breaks.
	 *
	 * @param string $type The question's type (`WPCPM_Student_Registration_Form::fields()`).
	 * @param string $text The answer; never ''.
	 * @return string Escaped markup.
	 */
	private static function registration_answer( string $type, string $text ): string {
		if ( in_array( $type, array( 'statement', 'consent' ), true ) ) {
			return esc_html__( 'Agreed', 'wpcredits-program-manager' );
		}

		if ( 'email' === $type ) {
			return WPCPM_UI::breakable( $text );
		}

		$day = 'date' === $type ? self::day( $text ) : '';

		return nl2br( esc_html( '' !== $day ? $day : $text ) );
	}

	/**
	 * The address the student is written to: their account's, as `WPCPM_Enrollment_Emails::recipients()` has it, and the
	 * record's while no account holds one. A record that keeps another address names it, since the student may write from it.
	 *
	 * @param array $record The enrollment.
	 * @return string Escaped markup; '' for none.
	 */
	private static function mail_line( array $record ): string {
		$user = (int) $record['user_id'] > 0 ? get_userdata( (int) $record['user_id'] ) : false;

		/* translators: %s: an email address, the one kept with the enrollment, when the student's account has another. */
		return WPCPM_UI::mail_line( $user ? (string) $user->user_email : '', self::text( $record['email'] ), __( 'The enrollment has another one: %s', 'wpcredits-program-manager' ) );
	}

	/*
	 * "Change the details"
	 * --------------------------------------------------------------------
	 */

	/**
	 * The options of the track field: "Not recorded", the live tracks by key, and the track as kept when it is no live
	 * track's, so a save made without touching the field leaves it as it is.
	 *
	 * @param string $stored The enrollment's track.
	 * @return array<string, string>
	 */
	private static function track_options( string $stored ): array {
		$options = array( '' => __( 'Not recorded', 'wpcredits-program-manager' ) );

		foreach ( self::tracks() as $key => $track ) {
			$options[ (string) $key ] = $track['name'];
		}

		if ( '' !== $stored && ! isset( $options[ $stored ] ) ) {
			$options[ $stored ] = $stored;
		}

		return $options;
	}

	/**
	 * The options of the institution field: "No institution", then every institution the index holds by name, and the
	 * institution as kept when the index does not hold it.
	 *
	 * @param string $stored The enrollment's institution.
	 * @return array<string, string>
	 */
	private static function school_options( string $stored ): array {
		$names = array();

		foreach ( WPCPM_Institutions_Index::rows() as $id => $row ) {
			if ( is_array( $row ) && '' !== self::text( $row['name'] ?? '' ) ) {
				$names[ (string) $id ] = self::text( $row['name'] );
			}
		}

		uasort( $names, 'strnatcasecmp' );

		$options = array( '' => __( 'No institution', 'wpcredits-program-manager' ) ) + $names;

		if ( '' !== $stored && ! isset( $options[ $stored ] ) ) {
			$options[ $stored ] = $stored;
		}

		return $options;
	}

	/**
	 * The options of the mentor field: "No mentor", the active mentor records by key, and the mentor as kept when that
	 * record is inactive, erased or none. A mentor erased at their own request is offered to no other student.
	 *
	 * @param string $stored The enrollment's mentor key.
	 * @return array<string, string>
	 */
	private static function mentor_options( string $stored ): array {
		$options = array( '' => __( 'No mentor', 'wpcredits-program-manager' ) );

		foreach ( WPCPM_People::mentors( WPCPM_Mentor_Records::ACTIVE, WPCPM_People::SOURCE_RECORD ) as $row ) {
			if ( WPCPM_Mentor_Records::is_erased( $row ) ) {
				continue;
			}

			$options[ (string) $row['key'] ] = '' !== self::text( $row['name'] ) ? self::text( $row['name'] ) : (string) $row['key'];
		}

		if ( '' !== $stored && ! isset( $options[ $stored ] ) ) {
			$options[ $stored ] = self::mentor_name( $stored );
		}

		return $options;
	}

	/**
	 * The options of the tutor field, by address: "No tutor", the tutors the stored institution lists, and the tutor as
	 * kept when the list does not hold the address.
	 *
	 * @param array $record The enrollment.
	 * @return array<string, string>
	 */
	private static function tutor_options( array $record ): array {
		$options = array( '' => __( 'No tutor', 'wpcredits-program-manager' ) );

		foreach ( WPCPM_Institution_Tutors::list_for( self::text( $record['institution'] ) ) as $tutor ) {
			$options[ (string) $tutor['email'] ] = (string) $tutor['name'];
		}

		$stored = self::tutor_of( $record );

		if ( '' !== $stored['email'] && ! isset( $options[ $stored['email'] ] ) ) {
			$options[ $stored['email'] ] = '' !== $stored['name'] ? $stored['name'] : $stored['email'];
		}

		return $options;
	}

	/**
	 * The fold "Change the details": a form of six fields and one primary button. Closed unless a refused save kept what
	 * was typed.
	 *
	 * @param array $record The enrollment.
	 * @return string Escaped markup.
	 */
	private static function details_form( array $record ): string {
		$key    = (string) $record['key'];
		$form   = self::KEPT . $key;
		$kept   = WPCPM_People_Freeze::holds() ? WPCPM_Flash::peek_kept( $form ) : WPCPM_Flash::kept( $form );
		$typed  = is_array( $kept['values'] ) ? $kept['values'] : array();
		$wrong  = is_array( $kept['problems'] ) ? $kept['problems'] : array();
		$tutor  = self::tutor_of( $record );
		$stored = array(
			'track'       => self::text( $record['track'] ),
			'institution' => self::text( $record['institution'] ),
			'mentor'      => self::text( $record['mentor'] ),
			'tutor'       => $tutor['email'],
			'start'       => self::text( $record['start'] ),
			'end'         => self::text( $record['end'] ),
		);
		$value  = static function ( string $field ) use ( $typed, $stored ): string {
			return isset( $typed[ $field ] ) && is_scalar( $typed[ $field ] ) ? (string) $typed[ $field ] : $stored[ $field ];
		};
		$field  = static function ( string $name, string $label, string $type, array $extra = array() ) use ( $key, $value, $wrong ): string {
			return WPCPM_UI::field(
				array_merge(
					array(
						'id'      => 'wpcpm-enr-' . $name . '-' . $key,
						'name'    => $name,
						'label'   => $label,
						'type'    => $type,
						'value'   => $value( $name ),
						'problem' => isset( $wrong[ $name ] ) && is_scalar( $wrong[ $name ] ) ? (string) $wrong[ $name ] : '',
					),
					$extra
				)
			);
		};

		$out  = WPCPM_UI::inner_open(
			array(
				'title' => __( 'Change the details', 'wpcredits-program-manager' ),
				'open'  => array() !== $typed || array() !== $wrong,
			)
		);
		$out .= sprintf(
			'<form method="post" action="%1$s" novalidate data-wpcpm-once data-wpcpm-busy="%2$s">',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Saving', 'wpcredits-program-manager' )
		);
		$out .= '<input type="hidden" name="action" value="' . esc_attr( self::ACTION_DETAILS ) . '"><input type="hidden" name="key" value="' . esc_attr( $key ) . '">';
		$out .= WPCPM_UI::nonce( self::ACTION_DETAILS . '_' . $key );

		// What each field held when this page was drawn: a save changes only what a person changed from it.
		foreach ( self::FIELDS as $name ) {
			$out .= '<input type="hidden" name="was_' . esc_attr( $name ) . '" value="' . esc_attr( $stored[ $name ] ) . '">';
		}

		$out .= $field(
			'track',
			__( 'Track', 'wpcredits-program-manager' ),
			'select',
			array(
				'options' => self::track_options( $stored['track'] ),
				'hint'    => __( 'Answers the student saved for questions the new track does not ask stay on the record and are not shown.', 'wpcredits-program-manager' ),
			)
		);
		$out .= $field(
			'institution',
			__( 'Institution', 'wpcredits-program-manager' ),
			'combo',
			array( 'options' => self::school_options( $stored['institution'] ) )
		);
		$out .= $field(
			'mentor',
			__( 'Mentor', 'wpcredits-program-manager' ),
			'combo',
			array(
				'options' => self::mentor_options( $stored['mentor'] ),
				'hint'    => WPCPM_Mentor_Assigned::hint(),
			)
		);
		$out .= $field(
			'tutor',
			__( 'Tutor', 'wpcredits-program-manager' ),
			'combo',
			array( 'options' => self::tutor_options( $record ) )
		);
		$out .= $field( 'start', __( 'Start date', 'wpcredits-program-manager' ), 'date' );
		$out .= $field( 'end', __( 'End date', 'wpcredits-program-manager' ), 'date' );
		$out .= WPCPM_UI::actions(
			array(
				WPCPM_UI::button(
					array(
						'label' => __( 'Save the details', 'wpcredits-program-manager' ),
						'side'  => 'front',
					)
				),
			)
		);

		return $out . '</form>' . WPCPM_UI::inner_close();
	}

	/*
	 * The Decide area
	 * --------------------------------------------------------------------
	 */

	/**
	 * The Decide area: the decisions the enrollment's state allows, each a form of its own. Nothing is drawn when the
	 * state allows none.
	 *
	 * @param array $record The enrollment.
	 * @return string Escaped markup, '' for none.
	 */
	private static function decide_area( array $record ): string {
		$decisions = self::decisions( $record );
		$invite    = class_exists( 'WPCPM_Student_Invites' )
			? WPCPM_Student_Invites::decision( (int) $record['user_id'], self::url( (string) $record['key'] ) )
			: array();

		// The invitation to the student's account stands beside the others, though it changes nothing of the enrollment.
		if ( array() !== $invite ) {
			$decisions[] = $invite;
		}

		if ( array() === $decisions ) {
			return '';
		}

		$name = self::text( $record['name'] );

		return WPCPM_UI::decide(
			array(
				'id'        => 'wpcpm-decide-enr-' . (string) $record['key'],
				'level'     => 'h3',
				'context'   => '' !== $name ? $name : (string) $record['key'],
				'side'      => 'front',
				'says'      => self::decide_says( $record, array_column( $decisions, 'key' ) ),
				'decisions' => $decisions,
			)
		);
	}

	/**
	 * What is said over the row: what the ways out of a track are for, where they stand side by side, then who the buttons
	 * that act at once email. A decision with a panel says the second there, and one that sends an email is named by it.
	 *
	 * @param array    $record The enrollment.
	 * @param string[] $keys   The decisions drawn.
	 * @return string[] Each a paragraph; empty for nothing to say.
	 */
	private static function decide_says( array $record, array $keys ): array {
		$says = array();
		$due  = self::welcome_due( $record );

		if ( in_array( 'drop_out', $keys, true ) && in_array( 'not_continuing', $keys, true ) ) {
			$says[] = in_array( 'failed', $keys, true )
				? __( 'Drop out is for a student who left or stopped taking part. Not continuing is for one who will not go on for another reason. Did not complete is for one whose time ended with the work not finished.', 'wpcredits-program-manager' )
				: __( 'Drop out is for a student who left or stopped taking part. Not continuing is for one who will not go on for another reason.', 'wpcredits-program-manager' );
		}

		if ( in_array( 'pause', $keys, true ) ) {
			$says[] = __( 'Pause, Mark as pending graduation and Did not complete email nobody.', 'wpcredits-program-manager' );
		} elseif ( in_array( 'resume', $keys, true ) ) {
			$says[] = $due ? __( 'Resume sends the student the track\'s welcome email.', 'wpcredits-program-manager' ) : __( 'Resume emails nobody.', 'wpcredits-program-manager' );
		} elseif ( in_array( 'back', $keys, true ) ) {
			$says[] = $due ? __( 'Back to the track sends the student the track\'s welcome email.', 'wpcredits-program-manager' ) : __( 'Back to the track emails nobody.', 'wpcredits-program-manager' );
		} elseif ( in_array( 'spam', $keys, true ) ) {
			$says[] = __( 'Mark as spam emails nobody.', 'wpcredits-program-manager' );
		}

		return $says;
	}

	/**
	 * Whether enrolling this student also sends them a link to set a password: they have no account and the site sends
	 * invitations (`WPCPM_People_Accounts::make()`).
	 *
	 * @param array $record The enrollment.
	 * @return bool
	 */
	private static function gets_link( array $record ): bool {
		$address = strtolower( self::text( $record['email'] ) );

		return 0 === (int) $record['user_id'] && '' !== $address && ! get_user_by( 'email', $address ) && (bool) WPCPM_Settings::get_value( 'send_welcome_email' );
	}

	/**
	 * The decisions `WPCPM_UI::decide()` takes: those the state lists and the table of moves holds for a manager.
	 *
	 * @param array $record The enrollment.
	 * @return array[] Empty when the state allows none.
	 */
	private static function decisions( array $record ): array {
		$key     = (string) $record['key'];
		$offered = self::offered( $record );

		if ( array() === $offered ) {
			return array();
		}

		$kept   = class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds() ? WPCPM_Flash::peek_kept( self::KEPT_MOVE . $key ) : WPCPM_Flash::kept( self::KEPT_MOVE . $key );
		$typed  = is_array( $kept['values'] ) ? $kept['values'] : array();
		$wrong  = is_array( $kept['problems'] ) ? $kept['problems'] : array();
		$naming = self::text( $typed['decision'] ?? '' );
		$asked  = self::asked( self::ARG_DECIDE );
		$panels = array_values( array_intersect( $offered, array_keys( self::PANELS ) ) );
		$open   = '';

		if ( in_array( $naming, $panels, true ) ) {
			$open = $naming;
		} elseif ( in_array( $asked, $panels, true ) ) {
			$open = $asked;
		}

		$decisions = array();

		foreach ( $offered as $decision ) {
			$form = self::decision( $decision, $record, $open === $decision ? $typed : array(), $open === $decision ? $wrong : array() );

			if ( $open === $decision ) {
				$form['open'] = true;
			}

			$decisions[] = $form;
		}

		return $decisions;
	}

	/**
	 * The decisions the state offers now: those it lists and the table of moves holds for a manager, a Reopen only while
	 * the person holds no other current enrollment.
	 *
	 * @param array $record The enrollment.
	 * @return string[] The decisions' keys in the order they are drawn; empty when the state allows none.
	 */
	private static function offered( array $record ): array {
		$state   = (string) $record['state'];
		$offered = self::OFFERED[ $state ] ?? array();
		$moves   = WPCPM_Enrollment_States::moves_from( $state, 'manager' );
		$targets = self::TARGETS;

		if ( in_array( $state, WPCPM_Enrollment_States::closed_states(), true ) ) {
			$offered           = array( 'reopen' );
			$targets['reopen'] = self::text( $record['closed_from'] );
		}

		$offered = array_values(
			array_filter(
				$offered,
				static function ( string $decision ) use ( $targets, $moves, $record ): bool {
					if ( 'welcome' === $decision ) {
						return 'not_sent' === WPCPM_Enrollment_Emails::welcome_state( $record ) && ! WPCPM_Enrollments::is_erased( $record );
					}

					return isset( $targets[ $decision ] ) && in_array( $targets[ $decision ], $moves, true );
				}
			)
		);

		// The person seen both ways: a Reopen is refused while another enrollment of theirs is current.
		if ( array( 'reopen' ) === $offered && 0 !== WPCPM_Enrollments::current_of_person( (int) $record['user_id'], self::text( $record['email'] ), (int) $record['post_id'] ) ) {
			$offered = array();
		}

		return $offered;
	}

	/**
	 * One decision as the Decide area takes it: its words, its kind, its form and, for one that needs a field, its panel.
	 *
	 * @param string $decision The decision's key.
	 * @param array  $record   The enrollment.
	 * @param array  $typed    What was typed in this decision's panel, by field; empty for none.
	 * @param array  $wrong    The refusal of each field of this panel; empty for none.
	 * @return array
	 */
	private static function decision( string $decision, array $record, array $typed, array $wrong ): array {
		$key     = (string) $record['key'];
		$drawn   = (string) $record['state'];
		$action  = 'welcome' === $decision ? self::ACTION_WELCOME : self::ACTION_MOVE;
		$words   = self::decision_words();
		$due     = self::welcome_due( $record );
		$asks    = array(
			'pause'   => __( 'Pause this enrollment? Nobody is emailed.', 'wpcredits-program-manager' ),
			'resume'  => $due
				? __( 'Resume this enrollment? The track\'s welcome email is sent.', 'wpcredits-program-manager' )
				: __( 'Resume this enrollment? Nobody is emailed.', 'wpcredits-program-manager' ),
			'pending' => __( 'Mark this student as pending graduation? Nobody is emailed.', 'wpcredits-program-manager' ),
			'back'    => $due
				? __( 'Send this student back to their track? The track\'s welcome email is sent.', 'wpcredits-program-manager' )
				: __( 'Send this student back to their track? Nobody is emailed.', 'wpcredits-program-manager' ),
			'failed'  => __( 'Record that the student did not complete? Nobody is emailed.', 'wpcredits-program-manager' ),
			'spam'    => __( 'Mark this registration as spam? Nobody is emailed.', 'wpcredits-program-manager' ),
			'welcome' => __( 'Send the track\'s welcome email to this student now?', 'wpcredits-program-manager' ),
		);
		$confirm = array(
			'enroll'         => __( 'Enroll the student', 'wpcredits-program-manager' ),
			'graduate'       => __( 'Graduate the student', 'wpcredits-program-manager' ),
			'drop_out'       => __( 'Record that the student dropped out', 'wpcredits-program-manager' ),
			'not_continuing' => __( 'Record that the student is not continuing', 'wpcredits-program-manager' ),
			'reopen'         => __( 'Reopen the enrollment', 'wpcredits-program-manager' ),
		);
		$out     = array(
			'key'        => $decision,
			'label'      => $words[ $decision ][0],
			'kind'       => $words[ $decision ][1],
			'confirm'    => $asks[ $decision ] ?? '',
			'form_attrs' => array(
				'method'          => 'post',
				'action'          => admin_url( 'admin-post.php' ),
				'data-wpcpm-once' => true,
				'data-wpcpm-busy' => __( 'Saving', 'wpcredits-program-manager' ),
			),
			'hidden'     => static function () use ( $action, $key, $decision, $drawn, $record ): void {
				echo WPCPM_UI::nonce( $action . '_' . $key ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::nonce().
				echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '"><input type="hidden" name="key" value="' . esc_attr( $key ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped here.

				if ( self::ACTION_MOVE === $action ) {
					echo '<input type="hidden" name="decision" value="' . esc_attr( $decision ) . '"><input type="hidden" name="from" value="' . esc_attr( $drawn ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped here.
				}

				// The track the card was drawn with, so that one chosen since is not written over unseen.
				if ( 'enroll' === $decision ) {
					echo '<input type="hidden" name="was" value="' . esc_attr( self::text( $record['track'] ) ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped here.
				}
			},
		);

		if ( isset( $confirm[ $decision ] ) ) {
			$out['confirm_label'] = $confirm[ $decision ];
			$out['fields']        = self::panel_fields( $decision, $record, $typed, $wrong );
		}

		return $out;
	}

	/**
	 * The fields of a decision's panel, with the typing a refused press kept in them.
	 *
	 * @param string $decision The decision's key.
	 * @param array  $record   The enrollment.
	 * @param array  $typed    What was typed in this panel, by field; empty for none.
	 * @param array  $wrong    The refusal of each field of this panel; empty for none.
	 * @return string Escaped markup.
	 */
	private static function panel_fields( string $decision, array $record, array $typed, array $wrong ): string {
		$key   = (string) $record['key'];
		$today = gmdate( 'Y-m-d' );
		$field = static function ( string $name, string $label, string $type, string $stored, array $extra = array() ) use ( $key, $decision, $typed, $wrong ): string {
			return WPCPM_UI::field(
				array_merge(
					array(
						// A note is asked by three panels, and "Change the details" asks for the track, the mentor and the start
						// date too: the id names the decision, for a field that is typed in is wired by its id (switcher.js).
						'id'      => 'wpcpm-enr-' . $name . '-' . $decision . '-' . $key,
						'name'    => $name,
						'label'   => $label,
						'type'    => $type,
						'value'   => isset( $typed[ $name ] ) && is_scalar( $typed[ $name ] ) ? (string) $typed[ $name ] : $stored,
						'problem' => isset( $wrong[ $name ] ) && is_scalar( $wrong[ $name ] ) ? (string) $wrong[ $name ] : '',
						'side'    => 'front',
					),
					$extra
				)
			);
		};
		$note  = static function ( string $hint ) use ( $field ): string {
			return $field(
				'note',
				__( 'Note', 'wpcredits-program-manager' ),
				'textarea',
				'',
				array(
					'need' => 'optional',
					'hint' => $hint,
				)
			);
		};

		if ( 'enroll' === $decision ) {
			// The track is somebody's choice, or none stands in the box: the line under it says whose.
			$said   = WPCPM_Institution_Student_Track::said( $record );
			$stored = array(
				'track'  => $said['box'],
				'mentor' => self::text( $record['mentor'] ),
				'start'  => self::text( $record['start'] ),
			);
			$out    = $field(
				'track',
				__( 'Track', 'wpcredits-program-manager' ),
				'select',
				$stored['track'],
				array(
					'need'    => 'required',
					'options' => self::track_options( $stored['track'] ),
					'hint'    => trim( $said['chose'] . ' ' . $said['asked'] ),
				)
			);
			$out   .= $field(
				'mentor',
				__( 'Mentor', 'wpcredits-program-manager' ),
				'combo',
				$stored['mentor'],
				array(
					'need'    => 'optional',
					'options' => self::mentor_options( $stored['mentor'] ),
					'hint'    => WPCPM_Mentor_Assigned::hint(),
				)
			);
			$out   .= $field(
				'start',
				__( 'Start date', 'wpcredits-program-manager' ),
				'date',
				'' !== $stored['start'] ? $stored['start'] : $today,
				array(
					'need' => 'required',
					'hint' => WPCPM_Institution_Student_Track::start_line( $record ),
				)
			);

			return $out . WPCPM_UI::choices(
				array(
					'id'      => 'wpcpm-enr-welcome-' . $key,
					'name'    => 'welcome',
					'options' => array(
						'1' => array(
							'label' => __( 'Send the welcome email now, with no mentor', 'wpcredits-program-manager' ),
							'hint'  => __( 'With a mentor, the student gets the track\'s welcome email now. With none, it goes when a mentor is set, unless you tick the box.', 'wpcredits-program-manager' )
								. ( self::gets_link( $record ) ? ' ' . __( 'Either way they get a link to set a password.', 'wpcredits-program-manager' ) : '' ),
						),
					),
					'checked' => isset( $typed['welcome'] ) && is_scalar( $typed['welcome'] ) && '1' === (string) $typed['welcome'] ? '1' : '',
				)
			);
		}

		if ( 'graduate' === $decision ) {
			$planned = self::text( $record['graduates_on'] );

			return $field(
				'graduates_on',
				__( 'Graduation date', 'wpcredits-program-manager' ),
				'date',
				'' !== $planned && $planned >= $today ? $planned : $today,
				array(
					'need' => 'required',
					'hint' => __( 'Today or a later day.', 'wpcredits-program-manager' ) . ' ' . self::graduate_words( $record ),
				)
			) . $note( __( 'The note stays here and is sent to nobody.', 'wpcredits-program-manager' ) );
		}

		if ( 'drop_out' === $decision ) {
			$reasons = array( '' => __( 'Choose a reason', 'wpcredits-program-manager' ) );

			foreach ( self::dropped_out_reasons() as $reason ) {
				$reasons[ $reason ] = $reason;
			}

			return $field(
				'reason',
				__( 'Reason', 'wpcredits-program-manager' ),
				'select',
				'',
				array(
					'need'    => 'required',
					'options' => $reasons,
					'hint'    => self::reason_words(),
				)
			) . $note(
				self::emailed_words( WPCPM_Enrollment_Emails::DROPPED_OUT, $record ) . ' ' . __( 'The note stays here and is sent to nobody.', 'wpcredits-program-manager' )
			);
		}

		if ( 'not_continuing' === $decision ) {
			return $note(
				self::emailed_words( WPCPM_Enrollment_Emails::NOT_MOVING_FORWARD, $record ) . ' ' . __( 'The note is sent to nobody.', 'wpcredits-program-manager' )
			);
		}

		// A reopened enrollment that lands on Enrolled sends the track's welcome when one is due.
		$welcomed = self::welcome_due( $record ) && WPCPM_Enrollment_States::ENROLLED === self::text( $record['closed_from'] );

		return $field(
			'why',
			__( 'Why', 'wpcredits-program-manager' ),
			'textarea',
			'',
			array(
				'need' => 'required',
				'hint' => $welcomed
					? __( 'The track\'s welcome email is sent. The student\'s access comes back at once. The reason is kept in the history.', 'wpcredits-program-manager' )
					: __( 'Nobody is emailed. The student\'s access comes back at once. The reason is kept in the history.', 'wpcredits-program-manager' ),
			)
		);
	}

	/**
	 * Whether a move to Enrolled would send the track's welcome: a mentor is held, no welcome stamp is, and the email can
	 * go (`welcome_can_go()`). The same conditions the emails class meets when a move lands on Enrolled.
	 *
	 * @param array $record The enrollment.
	 * @return bool
	 */
	private static function welcome_due( array $record ): bool {
		$mailed = is_array( $record['mailed'] ) ? $record['mailed'] : array();

		return WPCPM_People_Keys::is_mentor_key( self::text( $record['mentor'] ) ) && ! array_key_exists( WPCPM_Enrollment_Emails::WELCOME, $mailed ) && self::welcome_can_go( $record );
	}

	/**
	 * Whether the track's welcome can go to this student at all: the track is on the site, and so has one, and there is an
	 * address to send it to. An erased student has none.
	 *
	 * @param array $record The enrollment.
	 * @return bool
	 */
	private static function welcome_can_go( array $record ): bool {
		$id = WPCPM_Enrollment_Emails::welcome_id( self::text( $record['track'] ) );

		return null !== WPCPM_Mail_Templates::get( $id ) && array() !== WPCPM_Enrollment_Emails::recipients( $id, $record )['to'];
	}

	/**
	 * What the certificate email's day is told as: the student gets it, and the mentor is in copy only when the email
	 * copies one; nobody is emailed when the student was erased or has no address, and none goes twice.
	 *
	 * @param array $record The enrollment.
	 * @return string
	 */
	private static function graduate_words( array $record ): string {
		$to = WPCPM_Enrollment_Emails::recipients( WPCPM_Enrollment_Emails::CERTIFICATE, $record );

		if ( array() === $to['to'] ) {
			return self::nobody_words();
		}

		// A Reopen keeps the certificate email's stamp, so a second graduation sends none. The stamp is not always the site's
		// own: a student who had graduated before the move was marked as having had it, so the record is what is named.
		if ( is_array( $record['mailed'] ?? null ) && isset( $record['mailed'][ WPCPM_Enrollment_Emails::CERTIFICATE ] ) ) {
			return __( 'On record, this student already got the certificate email, so it is not sent again.', 'wpcredits-program-manager' );
		}

		return '' !== (string) $to['mentor']
			? __( 'On that day the student gets the certificate email, with their mentor in copy.', 'wpcredits-program-manager' )
			: __( 'On that day the student gets the certificate email.', 'wpcredits-program-manager' );
	}

	/**
	 * The reasons a student may be recorded as dropping out, as the states class keeps them.
	 *
	 * @return string[] Each reason as stored.
	 */
	private static function dropped_out_reasons(): array {
		if ( ! defined( 'WPCPM_Enrollment_States::DROPPED_OUT_REASONS' ) ) {
			return array();
		}

		$reasons = constant( 'WPCPM_Enrollment_States::DROPPED_OUT_REASONS' );

		$not_empty = static function ( $piece ) {
			return '' !== (string) $piece;
		};

		return is_array( $reasons ) ? array_values( array_filter( array_map( array( __CLASS__, 'text' ), $reasons ), $not_empty ) ) : array();
	}

	/**
	 * A query argument, trimmed; '' for none or for anything that is no text.
	 *
	 * @param string $name The argument's name.
	 * @return string
	 */
	private static function asked( string $name ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A view to read, which changes nothing.
		if ( ! isset( $_GET[ $name ] ) || ! is_scalar( $_GET[ $name ] ) ) {
			return '';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- As above; cleaned below.
		return trim( sanitize_text_field( wp_unslash( (string) $_GET[ $name ] ) ) );
	}

	/**
	 * Whether an account is an Administrator's: it may manage the program, or it holds the Administrator role.
	 *
	 * @param WP_User $user The account.
	 * @return bool
	 */
	private static function is_administrator( $user ): bool {
		return user_can( $user, WPCPM_Roles::CAP_MANAGE ) || in_array( WPCPM_Roles::ROLE_ADMIN, (array) $user->roles, true );
	}

	/**
	 * Why an enrolled student holds no account yet: the Administrator's sentence when the address is an Administrator's
	 * now, else the newest sentence the accounts class gave when it refused the address (the whole history, newest
	 * first), else that the site gives it within a minute. No address is drawn.
	 *
	 * @param array $record The enrollment.
	 * @return string Plain text.
	 */
	private static function account_line( array $record ): string {
		$address = strtolower( self::text( $record['email'] ) );
		$user    = '' !== $address ? get_user_by( 'email', $address ) : false;

		if ( $user && strtolower( (string) $user->user_email ) === $address && self::is_administrator( $user ) ) {
			return __( 'This address belongs to an Administrator\'s account, so no student account was given.', 'wpcredits-program-manager' );
		}

		foreach ( WPCPM_Institution_Audit::entries_for_enrollment( (string) $record['key'], 0 ) as $entry ) {
			$data    = isset( $entry['data'] ) && is_array( $entry['data'] ) ? $entry['data'] : array();
			$message = self::text( $entry['message'] ?? '' );

			if ( '' !== $message && ( ( isset( $data['fenced'] ) && true === $data['fenced'] ) || ( array_key_exists( 'address', $data ) && false === $data['address'] ) ) ) {
				return $message;
			}
		}

		return __( 'Not given yet: the site gives it within a minute.', 'wpcredits-program-manager' );
	}

	/*
	 * The folds
	 * --------------------------------------------------------------------
	 */

	/**
	 * The card's four inner folds in one list, closed: Notes (site mode only), Feedback, History and Earlier enrollments.
	 *
	 * @param array $record The enrollment.
	 * @return string Escaped markup.
	 */
	private static function folds( array $record ): string {
		$folds = array();

		if ( WPCPM_People::on_site() && class_exists( 'WPCPM_Person_Notes' ) ) {
			$folds[] = self::notes_fold( $record );
		}

		$folds[] = self::feedback_fold( $record );
		$folds[] = self::history_fold( $record );
		$folds[] = self::others_fold( $record );

		$out = WPCPM_UI::inner_list();

		foreach ( $folds as $fold ) {
			$out .= WPCPM_UI::inner_item() . $fold . WPCPM_UI::inner_item_close();
		}

		return $out . WPCPM_UI::inner_list_close();
	}

	/**
	 * The Administrators' notes: newest first, then the form that adds one. The notes are read once, and counted from
	 * that answer.
	 *
	 * @param array $record The enrollment.
	 * @return string Escaped markup.
	 */
	private static function notes_fold( array $record ): string {
		$key   = (string) $record['key'];
		$form  = self::KEPT_NOTE . $key;
		$kept  = class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds() ? WPCPM_Flash::peek_kept( $form ) : WPCPM_Flash::kept( $form );
		$typed = is_array( $kept['values'] ) && isset( $kept['values']['note'] ) && is_scalar( $kept['values']['note'] ) ? (string) $kept['values']['note'] : '';
		$wrong = is_array( $kept['problems'] ) && isset( $kept['problems']['note'] ) && is_scalar( $kept['problems']['note'] ) ? (string) $kept['problems']['note'] : '';
		$notes = WPCPM_Person_Notes::for_key( $key );
		$count = count( $notes );
		$out   = WPCPM_UI::inner_open(
			array(
				'title'  => __( 'Notes', 'wpcredits-program-manager' ),
				'second' => sprintf(
					/* translators: %s: how many notes the student has. */
					_n( '%s note', '%s notes', $count, 'wpcredits-program-manager' ),
					number_format_i18n( $count )
				),
				'open'   => '' !== $typed || '' !== $wrong,
			)
		);

		if ( array() === $notes ) {
			$out .= WPCPM_UI::list_empty( __( 'No note yet.', 'wpcredits-program-manager' ) );
		} else {
			$out .= WPCPM_UI::list_open( array( 'facts' => 'under' ) );

			foreach ( $notes as $note ) {
				$name  = self::text( WPCPM_Enrollments::old_records_words( (string) $note['author_name'] ) );
				$time  = strtotime( (string) $note['date'] . ' UTC' );
				$when  = false === $time ? '' : (string) WPCPM_Dates::moment( $time );
				$facts = array();

				if ( '' !== $when ) {
					$facts[] = array( 'html' => '<time datetime="' . esc_attr( gmdate( 'c', (int) $time ) ) . '">' . WPCPM_UI::whole( $when ) . '</time>' );
				}

				$out .= WPCPM_UI::row(
					array(
						'name'  => '' !== $name ? $name : __( 'An Administrator', 'wpcredits-program-manager' ),
						'facts' => $facts,
						'note'  => (string) $note['text'],
					)
				);
			}

			$out .= WPCPM_UI::list_close();
		}

		// An erased student, or one being erased, takes no note: no box is drawn.
		if ( self::takes_no_note( $record ) ) {
			return $out . WPCPM_UI::inner_close();
		}

		$out .= sprintf(
			'<form method="post" action="%1$s" novalidate data-wpcpm-once data-wpcpm-busy="%2$s">',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Saving', 'wpcredits-program-manager' )
		);
		$out .= '<input type="hidden" name="action" value="' . esc_attr( self::ACTION_NOTE ) . '"><input type="hidden" name="key" value="' . esc_attr( $key ) . '">';
		$out .= WPCPM_UI::nonce( self::ACTION_NOTE . '_' . $key );
		$out .= WPCPM_UI::field(
			array(
				'id'      => 'wpcpm-enr-note-' . $key,
				'name'    => 'note',
				'label'   => __( 'Add a note', 'wpcredits-program-manager' ),
				'type'    => 'textarea',
				'value'   => $typed,
				'hint'    => __( 'Seen by Administrators only.', 'wpcredits-program-manager' ),
				'problem' => $wrong,
				'attrs'   => array( 'maxlength' => WPCPM_Person_Notes::MAX_LENGTH ),
			)
		);
		$out .= WPCPM_UI::actions(
			array(
				WPCPM_UI::button(
					array(
						'label' => __( 'Add the note', 'wpcredits-program-manager' ),
						'kind'  => 'secondary',
						'side'  => 'front',
					)
				),
			)
		);

		return $out . '</form>' . WPCPM_UI::inner_close();
	}

	/**
	 * The feedback forms' answers, in the order of the forms and then the 50-hour form and the forms from before the
	 * website; the forms with no entry in one muted line. Nothing but `feedback` is read: no accessibility need.
	 *
	 * @param array $record The enrollment.
	 * @return string Escaped markup.
	 */
	private static function feedback_fold( array $record ): string {
		$feedback = is_array( $record['feedback'] ) ? $record['feedback'] : array();
		$forms    = class_exists( 'WPCPM_Student_Feedback' ) ? WPCPM_Student_Feedback::forms() : array();
		$order    = array_values( array_unique( array_merge( array_map( 'strval', array_keys( $forms ) ), array( 'f50h', 'older' ) ) ) );
		$asked    = self::forms_asked( $record );
		$sent     = 0;
		$missing  = array();
		$body     = '';

		foreach ( $order as $form_key ) {
			$spec  = isset( $forms[ $form_key ] ) && is_array( $forms[ $form_key ] ) ? $forms[ $form_key ] : array();
			$entry = isset( $feedback[ $form_key ] ) && is_array( $feedback[ $form_key ] ) ? $feedback[ $form_key ] : array();
			$title = self::text( $spec['title'] ?? '' );

			if ( '' === $title ) {
				$title = self::untitled_form( $form_key );
			}

			if ( array() === $entry ) {
				if ( array() !== $spec && in_array( $form_key, $asked, true ) ) {
					$missing[] = $title;
				}

				continue;
			}

			++$sent;
			$body .= WPCPM_UI::heading( $title, 'h4' ) . self::feedback_table( $title, $spec, $entry );
		}

		if ( array() !== $missing ) {
			$body .= WPCPM_UI::intro(
				sprintf(
					/* translators: %s: the titles of the feedback forms the student has not sent, joined by commas. */
					__( 'Not sent yet: %s.', 'wpcredits-program-manager' ),
					implode( ', ', $missing )
				),
				'muted'
			);
		}

		return WPCPM_UI::inner_open(
			array(
				'title'  => __( 'Feedback', 'wpcredits-program-manager' ),
				'second' => sprintf(
					/* translators: %s: how many feedback forms the student has sent. */
					_n( '%s form sent', '%s forms sent', $sent, 'wpcredits-program-manager' ),
					number_format_i18n( $sent )
				),
			)
		) . $body . WPCPM_UI::inner_close();
	}

	/**
	 * One feedback form's answers as a key and value table: each question under its words, the answers the form does
	 * not ask under their column's name, then the mentor the form named.
	 *
	 * @param string $title The form's title.
	 * @param array  $spec  The form as the survey class defines it, array() for none.
	 * @param array  $entry What was kept for it: `answers`, `mentor` and `time`.
	 * @return string Escaped markup.
	 */
	private static function feedback_table( string $title, array $spec, array $entry ): string {
		$answers = is_array( $entry['answers'] ?? null ) ? $entry['answers'] : array();
		$asked   = is_array( $spec['fields'] ?? null ) ? $spec['fields'] : array();
		$rows    = array();
		$read    = static function ( $answer ): string {
			if ( is_array( $answer ) ) {
				$not_empty = static function ( $piece ) {
					return '' !== (string) $piece;
				};

				$answer = implode( ', ', array_filter( array_map( 'strval', array_filter( $answer, 'is_scalar' ) ), $not_empty ) );
			}

			return is_scalar( $answer ) ? (string) $answer : '';
		};

		foreach ( array_merge( array_keys( $asked ), array_keys( $answers ) ) as $column ) {
			$column = (string) $column;

			if ( isset( $rows[ $column ] ) || ! isset( $answers[ $column ] ) || '' === trim( $read( $answers[ $column ] ) ) ) {
				continue;
			}

			$label           = isset( $asked[ $column ] ) && is_array( $asked[ $column ] ) ? self::text( $asked[ $column ]['label'] ?? '' ) : '';
			$rows[ $column ] = array( '' !== $label ? $label : $column, $read( $answers[ $column ] ) );
		}

		$mentor = self::text( $entry['mentor'] ?? '' );

		if ( '' !== $mentor ) {
			$rows[] = array( __( 'Mentor', 'wpcredits-program-manager' ), self::mentor_name( $mentor ) );
		}

		$sent = isset( $entry['time'] ) && is_numeric( $entry['time'] ) ? (int) $entry['time'] : 0;

		// The day it was sent is the table's first row, in view, as the welcome email's stamp is in the details table.
		if ( $sent > 0 ) {
			array_unshift(
				$rows,
				array(
					$title,
					sprintf(
						/* translators: %s: the day the student sent the feedback form. */
						__( 'Sent on %s', 'wpcredits-program-manager' ),
						(string) WPCPM_Dates::day( $sent )
					),
				)
			);
		}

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
		$out   = WPCPM_UI::table_open(
			array( $label, $text ),
			array(
				'keyvalue' => true,
				'caption'  => $title,
			)
		);

		foreach ( $rows as $row ) {
			$out .= WPCPM_UI::row_open() . WPCPM_UI::cell( $label, esc_html( $row[0] ) ) . WPCPM_UI::cell( $text, nl2br( esc_html( $row[1] ) ) ) . WPCPM_UI::row_close();
		}

		return $out . WPCPM_UI::table_close();
	}

	/**
	 * The forms a student is asked, by the enrollment's state: the leaving form for one who left, the three stage forms
	 * for every other state, as the survey class reads it.
	 *
	 * @param array $record The enrollment.
	 * @return string[] Form keys.
	 */
	private static function forms_asked( array $record ): array {
		$left = array( WPCPM_Enrollment_States::DROPPED_OUT, WPCPM_Enrollment_States::NOT_MOVING_FORWARD, WPCPM_Enrollment_States::FAILED );

		return in_array( self::text( $record['state'] ), $left, true ) ? array( 'f4' ) : array( 'f1', 'f2', 'f3' );
	}

	/**
	 * What a feedback form with no title of its own is called: the 50-hour track's form and the forms from before the
	 * website each by their own words, never by the key they are kept under.
	 *
	 * @param string $form_key The form's key.
	 * @return string
	 */
	private static function untitled_form( string $form_key ): string {
		if ( 'f50h' === $form_key ) {
			return __( 'The 50-hour track\'s form', 'wpcredits-program-manager' );
		}

		if ( 'older' === $form_key ) {
			return __( 'The forms from before the website', 'wpcredits-program-manager' );
		}

		return __( 'Feedback', 'wpcredits-program-manager' );
	}

	/**
	 * The history in plain sentences, newest first, each row's note after its sentence. A mentor's change is named by the
	 * record that holds the key now, when the row is drawn.
	 *
	 * @param array $record The enrollment.
	 * @return string Escaped markup.
	 */
	private static function history_fold( array $record ): string {
		$entries = WPCPM_Institution_Audit::entries_for_enrollment( (string) $record['key'], self::HISTORY_LIMIT + 1 );
		$more    = count( $entries ) > self::HISTORY_LIMIT;
		$out     = WPCPM_UI::inner_open( array( 'title' => __( 'History', 'wpcredits-program-manager' ) ) );

		if ( array() === $entries ) {
			return $out . WPCPM_UI::list_empty( __( 'Nothing has been recorded for this student yet.', 'wpcredits-program-manager' ) ) . WPCPM_UI::inner_close();
		}

		$out .= WPCPM_UI::list_open( array( 'facts' => 'under' ) );

		foreach ( array_slice( $entries, 0, self::HISTORY_LIMIT ) as $entry ) {
			$sentence = trim( WPCPM_Enrollments::history_sentence( $entry ) );
			$data     = isset( $entry['data'] ) && is_array( $entry['data'] ) ? $entry['data'] : array();
			$note     = self::text( $data['note'] ?? '' );
			$time     = isset( $entry['time'] ) ? (int) $entry['time'] : 0;
			$when     = (string) WPCPM_Dates::moment( $time );
			$facts    = array();

			if ( '' === $sentence ) {
				$sentence = __( 'Something was recorded for this student.', 'wpcredits-program-manager' );
			}

			if ( '' !== $note ) {
				$sentence = sprintf(
					/* translators: 1: what happened, 2: the note the Administrator gave. */
					__( '%1$s Note: %2$s', 'wpcredits-program-manager' ),
					$sentence,
					$note
				);
			}

			if ( '' !== $when ) {
				$facts[] = array( 'html' => '<time datetime="' . esc_attr( gmdate( 'c', $time ) ) . '">' . WPCPM_UI::whole( $when ) . '</time>' );
			}

			$facts[] = WPCPM_Institution_History::who( $entry );

			$out .= WPCPM_UI::row(
				array(
					'name'  => $sentence,
					'facts' => $facts,
				)
			);
		}

		$out .= WPCPM_UI::list_close();

		if ( $more ) {
			$out .= WPCPM_UI::intro(
				sprintf(
					/* translators: %s: how many of the latest rows are shown, e.g. 50. */
					__( 'Showing the latest %s.', 'wpcredits-program-manager' ),
					number_format_i18n( self::HISTORY_LIMIT )
				),
				'muted'
			);
		}

		return $out . WPCPM_UI::inner_close();
	}

	/**
	 * The person's other live enrollments, the account's and the address's, newest start first and one with no start
	 * last, each linked to its own card. This one is left out.
	 *
	 * @param array $record The enrollment.
	 * @return string Escaped markup.
	 */
	private static function others_fold( array $record ): string {
		$key     = (string) $record['key'];
		$user_id = (int) $record['user_id'];
		$email   = self::text( $record['email'] );
		$account = $user_id;

		// A card held by an address leads to the person's account, when one holds that address: its enrollments are the
		// person's current ones.
		if ( 0 === $account && '' !== $email ) {
			$found = get_user_by( 'email', $email );

			// The database folds accents, case and trailing spaces, so a look-alike address can find another person's
			// account: the account is taken only when its address is this one exactly, and an Administrator's is no student's.
			if ( $found instanceof WP_User && strtolower( (string) $found->user_email ) === strtolower( $email ) && ! self::is_administrator( $found ) ) {
				$account = (int) $found->ID;
			}
		}

		$ids    = $account > 0 ? WPCPM_Enrollments::by_person( $account ) : array();
		$ids    = array_merge( $ids, '' !== $email ? WPCPM_Enrollments::by_email( $email ) : array() );
		$others = array();

		foreach ( array_unique( array_map( 'intval', $ids ) ) as $post_id ) {
			$other = WPCPM_Enrollments::get( $post_id );

			if ( null === $other || $key === (string) $other['key'] ) {
				continue;
			}

			$others[] = $other;
		}

		usort(
			$others,
			static function ( $a, $b ) {
				$one = self::text( $a['start'] );
				$two = self::text( $b['start'] );

				if ( ( '' === $one ) !== ( '' === $two ) ) {
					return '' === $one ? 1 : -1;
				}

				$by_start = strcmp( $two, $one );

				return 0 !== $by_start ? $by_start : (int) $b['post_id'] - (int) $a['post_id'];
			}
		);

		$count = count( $others );
		$out   = WPCPM_UI::inner_open(
			array(
				'title'  => __( 'Earlier enrollments', 'wpcredits-program-manager' ),
				'second' => sprintf(
					/* translators: %s: how many other enrollments the person has. */
					_n( '%s enrollment', '%s enrollments', $count, 'wpcredits-program-manager' ),
					number_format_i18n( $count )
				),
			)
		);

		if ( 0 === $count ) {
			return $out . WPCPM_UI::list_empty( __( 'No other enrollment.', 'wpcredits-program-manager' ) ) . WPCPM_UI::inner_close();
		}

		$out .= WPCPM_UI::list_open( array( 'facts' => 'under' ) );

		foreach ( $others as $other ) {
			$name   = self::track_name( self::text( $other['track'] ) );
			$school = self::school_name( self::text( $other['institution'] ) );
			$start  = self::day( $other['start'] );
			$facts  = array();

			if ( '' !== $school ) {
				$facts[] = $school;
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
					'name'  => '' !== $name ? $name : __( 'Not recorded', 'wpcredits-program-manager' ),
					'href'  => self::url( (string) $other['key'] ),
					'tag'   => array(
						'words' => WPCPM_Enrollment_States::words( (string) $other['state'] ),
						'tone'  => WPCPM_Enrollment_States::tone( (string) $other['state'] ),
					),
					'facts' => $facts,
				)
			);
		}

		return $out . WPCPM_UI::list_close() . WPCPM_UI::inner_close();
	}

	/*
	 * The handler
	 * --------------------------------------------------------------------
	 */

	/**
	 * Save the details form. Checks, in order: the nonce keyed to the posted key, the capability, the mode, the freeze.
	 * **This does not return:** the outcome is flashed and the Administrator is sent back to the card.
	 */
	public static function handle_details(): void {
		$key = WPCPM_Request::posted_text( 'key' );

		check_admin_referer( self::ACTION_DETAILS . '_' . $key );

		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		if ( ! WPCPM_People::on_site() ) {
			self::finish( $key, 'info', self::read_only_words() );
		}

		$typed = array();

		foreach ( self::FIELDS as $field ) {
			$typed[ $field ] = WPCPM_Request::posted_raw( $field, null );
		}

		$kept = array_map(
			static function ( $value ) {
				return null === $value ? '' : $value;
			},
			$typed
		);

		if ( WPCPM_People_Freeze::holds() ) {
			WPCPM_Flash::keep( self::KEPT . $key, $kept, array(), WPCPM_People_Freeze::kept_for( WPCPM_Flash::KEPT_FOR ) );

			self::finish( $key, 'warning', WPCPM_People_Freeze::sentence(), true );
		}

		$post_id = WPCPM_Enrollments::find_by_key( $key );
		$record  = $post_id > 0 ? WPCPM_Enrollments::get( $post_id ) : null;

		if ( null === $record || ! empty( $record['removed'] ) ) {
			self::finish( $key, 'error', __( 'Nothing was changed: the record refused the change.', 'wpcredits-program-manager' ) );
		}

		// A field the post does not carry is as the page drew it; a page that drew no value is read as the record holds it.
		$tutor  = self::tutor_of( $record );
		$stored = array(
			'track'       => self::text( $record['track'] ),
			'institution' => self::text( $record['institution'] ),
			'mentor'      => self::text( $record['mentor'] ),
			'tutor'       => $tutor['email'],
			'start'       => self::text( $record['start'] ),
			'end'         => self::text( $record['end'] ),
		);
		$was    = array();
		$given  = array();

		foreach ( self::FIELDS as $field ) {
			$drawn           = WPCPM_Request::posted_raw( 'was_' . $field, null );
			$was[ $field ]   = null === $drawn ? $stored[ $field ] : trim( $drawn );
			$given[ $field ] = null === $typed[ $field ] ? $was[ $field ] : trim( $typed[ $field ] );
		}

		$was['tutor']   = strtolower( $was['tutor'] );
		$given['tutor'] = strtolower( $given['tutor'] );

		// A refused save keeps only what the person changed; the rest is drawn from the record again.
		foreach ( self::FIELDS as $field ) {
			if ( $given[ $field ] === $was[ $field ] ) {
				unset( $kept[ $field ] );
			}
		}

		$problems = self::problems( $given, $was, $stored, $record );

		if ( array() !== $problems ) {
			WPCPM_Flash::keep( self::KEPT . $key, $kept, $problems, WPCPM_Flash::KEPT_FOR );

			self::finish( $key, 'error', (string) reset( $problems ) );
		}

		$changes = self::changes( $given, $was, $record );

		if ( array() === $changes ) {
			self::finish( $key, 'info', __( 'Nothing was changed: the details were already as given.', 'wpcredits-program-manager' ) );
		}

		$answer = WPCPM_Enrollments::patch( $post_id, $changes, get_current_user_id(), 'manager', self::expected( $given, $was, $record ) );

		if ( is_wp_error( $answer ) ) {
			WPCPM_Flash::keep( self::KEPT . $key, $kept, array(), WPCPM_Flash::KEPT_FOR );

			list( $tone, $text ) = self::refusal( $answer );

			self::finish( $key, $tone, $text );
		}

		if ( array() === $answer ) {
			self::finish( $key, 'info', __( 'Nothing was changed: the details were already as given.', 'wpcredits-program-manager' ) );
		}

		self::finish( $key, 'success', self::saved_words( $answer, (string) $record['key'] ) );
	}

	/**
	 * Make the move a decision of the Decide area asks for. Checks, in order: the nonce keyed to the posted key, the
	 * capability, the mode, the freeze; only then the record is read. **This does not return:** the outcome is flashed and
	 * the Administrator is sent back to the card.
	 */
	public static function handle_move(): void {
		$key = WPCPM_Request::posted_text( 'key' );

		check_admin_referer( self::ACTION_MOVE . '_' . $key );

		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		if ( ! ( class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() ) ) {
			self::finish( $key, 'info', self::read_only_words() );
		}

		$decision = WPCPM_Request::posted_text( 'decision' );
		$typed    = self::typed( $decision );

		// What an earlier refusal kept is dropped: this post is the one that counts now.
		WPCPM_Flash::forget( self::KEPT_MOVE . $key );

		if ( class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds() ) {
			if ( array() === $typed ) {
				self::finish( $key, 'warning', WPCPM_People_Freeze::card_line(), true );
			}

			WPCPM_Flash::keep( self::KEPT_MOVE . $key, $typed, array(), WPCPM_People_Freeze::kept_for( WPCPM_Flash::KEPT_FOR ) );

			self::finish( $key, 'warning', WPCPM_People_Freeze::sentence(), true );
		}

		$record = WPCPM_People::enrollment( $key, WPCPM_People::SOURCE_RECORD );

		if ( null === $record ) {
			self::finish( $key, 'error', self::gone_words() );
		}

		if ( 'welcome' === $decision || ! in_array( $decision, self::offered( $record ), true ) ) {
			self::finish( $key, 'error', self::not_now_words() );
		}

		// The state the form drew: a press that names none, or one made on a card that has changed since, is refused with nothing sent.
		$from = WPCPM_Request::posted_text( 'from' );

		if ( '' === $from ) {
			self::finish( (string) $record['key'], 'error', self::changed_words() );
		}

		$key = (string) $record['key'];

		// The track the form drew goes with the press and is not kept as typing: a card drawn again says its own.
		$post = 'enroll' === $decision ? $typed + array( 'was' => WPCPM_Request::posted_text( 'was' ) ) : $typed;
		$done = self::perform( $decision, $record, $post, get_current_user_id(), $from );

		if ( array() !== $done['fields'] ) {
			self::refuse_fields( $key, $typed, $done['fields'] );
		}

		if ( null !== $done['refused'] ) {
			self::refuse_move( $key, $typed, $done['refused'] );
		}

		self::finish( $key, $done['said'][0], $done['said'][1] );
	}

	/**
	 * Carry out one decision for one enrollment: for a press on its card, and for each student of a press made for several
	 * (`WPCPM_Students_Bulk`). The caller has checked the nonce, the capability, the mode, the freeze and that the state
	 * offers the decision (`offers()`).
	 *
	 * @param string $decision The decision's key.
	 * @param array  $record   The enrollment.
	 * @param array  $typed    What its panel posted, by field; to enroll, with `was`, the track the page drew.
	 * @param int    $actor    The Administrator.
	 * @param string $from     The state the page drew.
	 * @return array{fields: array<string, string>, refused: WP_Error|null, said: string[], now: array|null} What a field
	 *         needs, by field; or why nothing was done; or the tone and the sentence of what was, with the enrollment as
	 *         it is then.
	 */
	public static function perform( string $decision, array $record, array $typed, int $actor, string $from ): array {
		$done = self::carry_out( $decision, $record, $typed, $actor, $from );

		return $done + array( 'now' => array() !== $done['said'] ? self::fresh( (int) $record['post_id'] ) : null );
	}

	/**
	 * The act of `perform()`.
	 *
	 * @param string $decision The decision's key.
	 * @param array  $record   The enrollment.
	 * @param array  $typed    What its panel posted, by field.
	 * @param int    $actor    The Administrator.
	 * @param string $from     The state the page drew.
	 * @return array{fields: array<string, string>, refused: WP_Error|null, said: string[]}
	 */
	private static function carry_out( string $decision, array $record, array $typed, int $actor, string $from ): array {
		$key  = (string) $record['key'];
		$args = array(
			'actor'  => $actor,
			'ground' => 'manager',
			'from'   => $from,
		);

		switch ( $decision ) {
			case 'enroll':
				return self::enroll_decision( $record, $typed, $actor, $from );

			case 'graduate':
				return self::graduate_decision( $record, $typed, $actor, $from );

			case 'welcome':
				return self::welcome_decision( $record );

			case 'drop_out':
				$reason = self::typed_value( $typed, 'reason' );

				if ( ! in_array( $reason, self::dropped_out_reasons(), true ) ) {
					return self::needs( array( 'reason' => __( 'Choose a reason.', 'wpcredits-program-manager' ) ) );
				}

				$answer = WPCPM_Enrollment_States::move(
					$key,
					WPCPM_Enrollment_States::DROPPED_OUT,
					array_merge(
						$args,
						array(
							'reason' => $reason,
							'note'   => self::typed_value( $typed, 'note' ),
						)
					)
				);
				break;

			case 'not_continuing':
				$answer = WPCPM_Enrollment_States::move( $key, WPCPM_Enrollment_States::NOT_MOVING_FORWARD, array_merge( $args, array( 'note' => self::typed_value( $typed, 'note' ) ) ) );
				break;

			case 'reopen':
				$why = self::typed_value( $typed, 'why' );

				if ( '' === $why ) {
					return self::needs( array( 'why' => __( 'Write why.', 'wpcredits-program-manager' ) ) );
				}

				if ( self::track_gone( $record ) ) {
					return self::refused( new WP_Error( 'wpcpm_track_not_live', '' ) );
				}

				$answer = WPCPM_Enrollment_States::move( $key, self::text( $record['closed_from'] ), array_merge( $args, array( 'note' => $why ) ) );
				break;

			default:
				$answer = WPCPM_Enrollment_States::move( $key, self::TARGETS[ $decision ], $args );
		}

		return is_wp_error( $answer ) ? self::refused( $answer ) : self::told( self::moved_words( $decision, $record ) );
	}

	/**
	 * `perform()`'s answer while a field needs something.
	 *
	 * @param array<string, string> $fields Each field and its sentence.
	 * @return array
	 */
	private static function needs( array $fields ): array {
		return array(
			'fields'  => $fields,
			'refused' => null,
			'said'    => array(),
		);
	}

	/**
	 * `perform()`'s answer when the store refused.
	 *
	 * @param WP_Error $error What it answered.
	 * @return array
	 */
	private static function refused( WP_Error $error ): array {
		return array(
			'fields'  => array(),
			'refused' => $error,
			'said'    => array(),
		);
	}

	/**
	 * `perform()`'s answer when it was done.
	 *
	 * @param string[] $said The tone, then the sentence.
	 * @return array
	 */
	private static function told( array $said ): array {
		return array(
			'fields'  => array(),
			'refused' => null,
			'said'    => $said,
		);
	}

	/**
	 * Every decision a state can offer, by its state alone, as a list of many students needs it. A decision may still be
	 * refused one of them for another reason: `offers()` reads the enrollment itself.
	 *
	 * @param string $state A key of `WPCPM_Enrollment_States::states()`.
	 * @return string[] The decisions' keys, in the order they are drawn.
	 */
	public static function for_state( string $state ): array {
		return in_array( $state, WPCPM_Enrollment_States::closed_states(), true ) ? array( 'reopen' ) : self::OFFERED[ $state ] ?? array();
	}

	/**
	 * The decisions an enrollment offers now, as its card draws them.
	 *
	 * @param array $record The enrollment.
	 * @return string[]
	 */
	public static function offers( array $record ): array {
		return self::offered( $record );
	}

	/**
	 * Each decision's words and kind, in the order they are drawn: the first choice, the second ones, then the red ones.
	 *
	 * @return array<string, string[]>
	 */
	public static function decision_words(): array {
		return array(
			'enroll'         => array( __( 'Enroll', 'wpcredits-program-manager' ), 'primary' ),
			'graduate'       => array( __( 'Graduate', 'wpcredits-program-manager' ), 'primary' ),
			'resume'         => array( __( 'Resume', 'wpcredits-program-manager' ), 'primary' ),
			'pause'          => array( __( 'Pause', 'wpcredits-program-manager' ), 'secondary' ),
			'pending'        => array( __( 'Mark as pending graduation', 'wpcredits-program-manager' ), 'secondary' ),
			'welcome'        => array( __( 'Send the welcome email', 'wpcredits-program-manager' ), 'secondary' ),
			'back'           => array( __( 'Back to the track', 'wpcredits-program-manager' ), 'secondary' ),
			'reopen'         => array( __( 'Reopen', 'wpcredits-program-manager' ), 'secondary' ),
			'drop_out'       => array( __( 'Drop out', 'wpcredits-program-manager' ), 'danger' ),
			'not_continuing' => array( __( 'Not continuing', 'wpcredits-program-manager' ), 'danger' ),
			'failed'         => array( __( 'Did not complete', 'wpcredits-program-manager' ), 'danger' ),
			'spam'           => array( __( 'Mark as spam', 'wpcredits-program-manager' ), 'danger' ),
		);
	}

	/**
	 * Who gets an email when a decision is made for an enrollment, said before it is made.
	 *
	 * @param string $decision The decision's key.
	 * @param array  $record   The enrollment.
	 * @return string
	 */
	public static function email_words( string $decision, array $record ): string {
		$closed = self::text( $record['closed_from'] ?? '' );

		if ( 'graduate' === $decision ) {
			return self::graduate_words( $record );
		}

		if ( 'drop_out' === $decision ) {
			return self::emailed_words( WPCPM_Enrollment_Emails::DROPPED_OUT, $record );
		}

		if ( 'not_continuing' === $decision ) {
			return self::emailed_words( WPCPM_Enrollment_Emails::NOT_MOVING_FORWARD, $record );
		}

		// The button sends it whatever the mentor and the old mark are; a move to Enrolled sends it only when it is due.
		$lands = in_array( $decision, array( 'resume', 'back' ), true ) || ( 'reopen' === $decision && WPCPM_Enrollment_States::ENROLLED === $closed );
		$sent  = 'welcome' === $decision ? self::welcome_can_go( $record ) : $lands && self::welcome_due( $record );

		return $sent ? __( 'The student gets the track\'s welcome email.', 'wpcredits-program-manager' ) : self::nobody_words();
	}

	/**
	 * The state a decision leaves an enrollment in: its own for an email, and for a Reopen the one it was closed from.
	 *
	 * @param string $decision The decision's key.
	 * @param array  $record   The enrollment.
	 * @return string
	 */
	public static function after( string $decision, array $record ): string {
		return 'reopen' === $decision ? self::text( $record['closed_from'] ) : self::TARGETS[ $decision ] ?? self::text( $record['state'] );
	}

	/**
	 * What the reason of a Drop out does to the email, said beside the field.
	 *
	 * @return string
	 */
	public static function reason_words(): string {
		return __( 'With Withdrew the email confirms the withdrawal. With any other reason it says that the student left, and not why.', 'wpcredits-program-manager' );
	}

	/**
	 * Whether an enrollment holds a live track that somebody chose, so that it can be enrolled as it is: while the
	 * student waits, only one the box of **Enroll** would hold too.
	 *
	 * @param array $record The enrollment.
	 * @return bool
	 */
	public static function track_ready( array $record ): bool {
		$track = self::text( $record['track'] );

		return isset( self::tracks()[ $track ] ) && WPCPM_Institution_Student_Track::said( $record )['box'] === $track;
	}

	/**
	 * Whether an enrollment names a track that is not on the live site. It is not reopened then: the form of its track is
	 * not there, and the student would get the 150-hour one. One that names no track is reopened as before, and told to
	 * choose one: the track of a closed enrollment cannot be changed, so a refusal would leave no way back.
	 *
	 * @param array $record The enrollment.
	 * @return bool
	 */
	public static function track_gone( array $record ): bool {
		return '' !== self::text( $record['track'] ) && ! self::track_ready( $record );
	}

	/**
	 * Whether a key is that of a mentor who takes students.
	 *
	 * @param string $key A mentor's key.
	 * @return bool
	 */
	public static function takes_mentor( string $key ): bool {
		return self::is_active_mentor( $key );
	}

	/**
	 * Why the store refused a decision, as the card says it.
	 *
	 * @param WP_Error $error What it answered.
	 * @return string
	 */
	public static function refusal_words( WP_Error $error ): string {
		return self::move_refusal( $error )[1];
	}

	/**
	 * The reasons a student can drop out for.
	 *
	 * @return string[]
	 */
	public static function reasons(): array {
		return self::dropped_out_reasons();
	}

	/**
	 * The mentors an enrollment can be given, as the card's field lists them.
	 *
	 * @return array<string, string>
	 */
	public static function mentors(): array {
		return self::mentor_options( '' );
	}

	/**
	 * Send the track's welcome email now. Checks, in order: the nonce keyed to the posted key, the capability, the mode, the
	 * freeze; only then the record is read. **This does not return:** the outcome is flashed and the Administrator is sent
	 * back to the card.
	 */
	public static function handle_welcome(): void {
		$key = WPCPM_Request::posted_text( 'key' );

		check_admin_referer( self::ACTION_WELCOME . '_' . $key );

		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		if ( ! ( class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() ) ) {
			self::finish( $key, 'info', self::read_only_words() );
		}

		if ( class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds() ) {
			self::finish( $key, 'warning', WPCPM_People_Freeze::card_line(), true );
		}

		$record = WPCPM_People::enrollment( $key, WPCPM_People::SOURCE_RECORD );

		if ( null === $record ) {
			self::finish( $key, 'error', self::gone_words() );
		}

		if ( WPCPM_Enrollment_States::ENROLLED !== (string) $record['state'] ) {
			self::finish( $key, 'error', self::not_now_words() );
		}

		$key = (string) $record['key'];

		if ( WPCPM_Enrollments::is_erased( $record ) ) {
			self::finish( $key, 'error', __( 'Nothing was sent: this student\'s personal data has been erased.', 'wpcredits-program-manager' ) );
		}

		$done = self::perform( 'welcome', $record, array(), get_current_user_id(), (string) $record['state'] );

		if ( null !== $done['refused'] ) {
			self::refuse_move( $key, array(), $done['refused'] );
		}

		self::finish( $key, $done['said'][0], $done['said'][1] );
	}

	/**
	 * Send the track's welcome email now, once.
	 *
	 * @param array $record The enrollment.
	 * @return array `perform()`'s answer.
	 */
	private static function welcome_decision( array $record ): array {
		$answer = WPCPM_Enrollment_Emails::welcome( (string) $record['key'], true );

		if ( is_wp_error( $answer ) && 'wpcpm_person_locked' === $answer->get_error_code() ) {
			return self::told( array( 'error', __( 'Nothing was sent: somebody else was changing this student\'s record at that moment. Try again in a minute.', 'wpcredits-program-manager' ) ) );
		}

		if ( is_wp_error( $answer ) ) {
			return self::refused( $answer );
		}

		return self::told(
			true === $answer
				? array( 'success', __( 'The welcome email is sent.', 'wpcredits-program-manager' ) )
				: array( 'info', __( 'Nothing was sent: the welcome email was sent already.', 'wpcredits-program-manager' ) )
		);
	}

	/**
	 * Add an Administrators' note. Checks, in order: the nonce keyed to the posted key, the capability, the mode, the
	 * freeze; only then the record is read. **This does not return:** the outcome is flashed and the Administrator is
	 * sent back to the card.
	 */
	public static function handle_note(): void {
		$key = WPCPM_Request::posted_text( 'key' );

		check_admin_referer( self::ACTION_NOTE . '_' . $key );

		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		if ( ! WPCPM_People::on_site() ) {
			self::finish( $key, 'info', self::read_only_words() );
		}

		// What an earlier refusal kept is dropped: this post is the one that counts now. A line break is one character, as
		// the box counts it; nothing else in the note changes.
		WPCPM_Flash::forget( self::KEPT_NOTE . $key );

		$note = str_replace( "\r\n", "\n", WPCPM_Request::posted_raw( 'note', '' ) );

		if ( class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds() ) {
			WPCPM_Flash::keep( self::KEPT_NOTE . $key, array( 'note' => $note ), array(), WPCPM_People_Freeze::kept_for( WPCPM_Flash::KEPT_FOR ) );

			self::finish( $key, 'warning', WPCPM_People_Freeze::sentence(), true );
		}

		$record = WPCPM_People::enrollment( $key, WPCPM_People::SOURCE_RECORD );

		if ( null === $record ) {
			self::finish( $key, 'error', self::note_gone_words() );
		}

		$key = (string) $record['key'];

		// An erased student, or one being erased, takes no note: the eraser deletes a person's notes, and none is put back.
		if ( self::takes_no_note( $record ) ) {
			self::finish( $key, 'error', self::no_note_words( $record ) );
		}

		if ( ! class_exists( 'WPCPM_Person_Notes' ) ) {
			self::finish( $key, 'error', self::note_not_saved_words() );
		}

		// The look at the record, the same-words guard and the add are made under the person's own lock, the one the store's
		// erasure takes, so an erasure that starts meanwhile is met by the look made under the lock. A lock that is held is
		// asked for again a few times: a second press of the one button then waits for the first and meets the guard.
		$tries = 0;

		do {
			$done = WPCPM_Enrollments::with_lock(
				$record['user_id'],
				is_string( $record['email'] ) ? $record['email'] : '',
				static function () use ( $record, $note ) {
					return self::note_under_lock( $record, $note );
				}
			);

			if ( ! is_wp_error( $done ) || 'wpcpm_person_locked' !== $done->get_error_code() || $tries >= self::NOTE_LOCK_RETRIES ) {
				break;
			}

			++$tries;
			usleep( self::NOTE_LOCK_WAIT );
		} while ( true );

		if ( is_wp_error( $done ) ) {
			WPCPM_Flash::keep( self::KEPT_NOTE . $key, array( 'note' => $note ), array(), WPCPM_Flash::KEPT_FOR );

			self::finish( $key, 'error', self::locked_words() );
		}

		if ( 'gone' === $done['stop'] ) {
			self::finish( $key, 'error', self::note_gone_words() );
		}

		if ( 'refused' === $done['stop'] ) {
			self::finish( $key, 'error', self::no_note_words( $done['record'] ) );
		}

		if ( 'moved' === $done['stop'] ) {
			WPCPM_Flash::keep( self::KEPT_NOTE . $key, array( 'note' => $note ), array(), WPCPM_Flash::KEPT_FOR );

			self::finish( $key, 'error', self::locked_words() );
		}

		if ( $done['again'] ) {
			self::finish( $key, 'info', __( 'That note is already added.', 'wpcredits-program-manager' ) );
		}

		$answer = $done['answer'];

		if ( ! is_wp_error( $answer ) ) {
			self::finish( $key, 'success', __( 'The note is added.', 'wpcredits-program-manager' ) );
		}

		$code = (string) $answer->get_error_code();

		if ( 'wpcpm_pnote_empty' === $code || 'wpcpm_pnote_long' === $code ) {
			$sentence = (string) $answer->get_error_message();

			WPCPM_Flash::keep( self::KEPT_NOTE . $key, array( 'note' => $note ), array( 'note' => $sentence ), WPCPM_Flash::KEPT_FOR );

			self::finish( $key, 'error', $sentence );
		}

		if ( 'wpcpm_pnote_key' === $code ) {
			self::finish( $key, 'error', self::note_gone_words() );
		}

		WPCPM_Flash::keep( self::KEPT_NOTE . $key, array( 'note' => $note ), array(), WPCPM_Flash::KEPT_FOR );

		self::finish( $key, 'error', self::note_not_saved_words() );
	}

	/**
	 * The work of a note, done under the person's lock: the enrollment is read again from the database, asked again
	 * whether it takes a note, the same words are asked for, and the note is added.
	 *
	 * @param array  $first The enrollment as the handler read it before the lock.
	 * @param string $note  The words posted, trimmed of nothing but their CR LF.
	 * @return array{stop: string, record: array, again: bool, answer: mixed} `stop` is '' when the work ran to the add or
	 *         to the same-words guard, `gone` for an enrollment the record no longer holds, `moved` for a record whose
	 *         person is another than the one whose lock is held, `refused` for one that takes no note now (`record`).
	 */
	private static function note_under_lock( array $first, string $note ): array {
		$none = array(
			'stop'   => '',
			'record' => $first,
			'again'  => false,
			'answer' => 0,
		);
		$now  = self::fresh( (int) $first['post_id'] );

		if ( null === $now || ! empty( $now['removed'] ) ) {
			return array_merge( $none, array( 'stop' => 'gone' ) );
		}

		// An erasure blanks the address, which moves the record to another person's lock: it is told as an erasure first.
		if ( self::takes_no_note( $now ) ) {
			return array_merge(
				$none,
				array(
					'stop'   => 'refused',
					'record' => $now,
				)
			);
		}

		$held = WPCPM_Enrollments::lock_name( $first['user_id'], is_string( $first['email'] ) ? $first['email'] : '' );

		if ( WPCPM_Enrollments::lock_name( $now['user_id'], is_string( $now['email'] ) ? $now['email'] : '' ) !== $held ) {
			return array_merge( $none, array( 'stop' => 'moved' ) );
		}

		$none['again'] = self::added_already( (string) $now['key'], $note, get_current_user_id() );

		if ( ! $none['again'] ) {
			$none['answer'] = WPCPM_Person_Notes::add( (string) $now['key'], $note, get_current_user_id() );
		}

		return $none;
	}

	/**
	 * What a decision's panel posted, raw, with the decision named first: the typing a refusal keeps. A field the post does
	 * not carry is left out.
	 *
	 * @param string $decision The posted decision.
	 * @return array<string, string> Empty for a decision that opens no panel.
	 */
	private static function typed( string $decision ): array {
		if ( ! isset( self::PANELS[ $decision ] ) ) {
			return array();
		}

		$typed = array( 'decision' => $decision );

		foreach ( self::PANELS[ $decision ] as $field ) {
			$value = WPCPM_Request::posted_raw( $field, null );

			if ( null !== $value ) {
				$typed[ $field ] = $value;
			}
		}

		return $typed;
	}

	/**
	 * One typed field, trimmed; '' for one the post did not carry.
	 *
	 * @param array  $typed The typing, as `typed()` read it.
	 * @param string $field The field.
	 * @return string
	 */
	private static function typed_value( array $typed, string $field ): string {
		return isset( $typed[ $field ] ) ? trim( $typed[ $field ] ) : '';
	}

	/**
	 * Keep the typing of a panel with what is wrong in it, and say the first sentence. **This does not return.**
	 *
	 * @param string                $key      The enrollment's key.
	 * @param array                 $typed    The typing.
	 * @param array<string, string> $problems Each refused field and its sentence.
	 * @return never
	 */
	private static function refuse_fields( string $key, array $typed, array $problems ): void {
		WPCPM_Flash::keep( self::KEPT_MOVE . $key, $typed, $problems, WPCPM_Flash::KEPT_FOR );

		self::finish( $key, 'error', (string) reset( $problems ) );
	}

	/**
	 * Say what a refused move says, keeping a panel's typing, except for a move that was made. **This does not return.**
	 *
	 * @param string   $key   The enrollment's key.
	 * @param array    $typed The typing; empty for a decision with no panel.
	 * @param WP_Error $error What the store answered.
	 * @return never
	 */
	private static function refuse_move( string $key, array $typed, WP_Error $error ): void {
		$code = $error->get_error_code();

		// A freeze that began after the handler looked: told as the handler tells it, with the typing kept for the freeze.
		if ( 'wpcpm_people_frozen' === $code && class_exists( 'WPCPM_People_Freeze' ) ) {
			if ( array() === $typed ) {
				self::finish( $key, 'warning', WPCPM_People_Freeze::card_line(), true );
			}

			WPCPM_Flash::keep( self::KEPT_MOVE . $key, $typed, array(), WPCPM_People_Freeze::kept_for( WPCPM_Flash::KEPT_FOR ) );

			self::finish( $key, 'warning', WPCPM_People_Freeze::sentence(), true );
		}

		list( $tone, $text ) = self::move_refusal( $error );

		// A card that changed while it was open is drawn as it is now, with none of the typing made for the old one.
		if ( array() !== $typed && 'warning' !== $tone && 'wpcpm_move_changed' !== $code ) {
			WPCPM_Flash::keep( self::KEPT_MOVE . $key, $typed, array(), WPCPM_Flash::KEPT_FOR );
		}

		self::finish( $key, $tone, $text );
	}

	/**
	 * Enroll: the move first, so the mentor's listener meets an enrolled student, then the track, the start and the mentor in
	 * one change, then the welcome, sent here once the change is saved so it is the saved track's.
	 *
	 * @param array  $record The enrollment.
	 * @param array  $typed  The typing.
	 * @param int    $actor  The Administrator.
	 * @param string $from   The state the form drew.
	 * @return array `perform()`'s answer.
	 */
	private static function enroll_decision( array $record, array $typed, int $actor, string $from ): array {
		$key    = (string) $record['key'];
		$tracks = self::tracks();
		$given  = array(
			'track'  => self::typed_value( $typed, 'track' ),
			'mentor' => self::typed_value( $typed, 'mentor' ),
			'start'  => self::typed_value( $typed, 'start' ),
		);
		$send   = '1' === self::typed_value( $typed, 'welcome' );
		$was    = self::typed_value( $typed, 'was' );
		$wrong  = array();

		// Somebody chose another track since the page was drawn: the Administrator decides on the one of now. A page that
		// says no track was opened before the update, and is drawn again. Compared once more under the lock (`enroll()`).
		if ( self::text( $record['track'] ) !== $was ) {
			return self::refused( new WP_Error( 'wpcpm_move_changed', self::changed_words() ) );
		}

		if ( ! isset( $tracks[ $given['track'] ] ) ) {
			$wrong['track'] = __( 'Choose a track from the list.', 'wpcredits-program-manager' );
		}

		if ( '' !== $given['mentor'] && ! self::is_active_mentor( $given['mentor'] ) ) {
			$wrong['mentor'] = __( 'Choose a mentor from the list.', 'wpcredits-program-manager' );
		}

		if ( ! self::is_day( $given['start'] ) ) {
			$wrong['start'] = __( 'Write the date as a day of the calendar.', 'wpcredits-program-manager' );
		}

		if ( array() !== $wrong ) {
			return self::needs( $wrong );
		}

		$changes = array();
		$status  = $tracks[ $given['track'] ]['status'];

		// The track and its status go together: a student who chose this track holds no status until the Enroll writes it.
		if ( self::text( $record['track'] ) !== $given['track'] || self::text( $record['status'] ) !== $status ) {
			$changes['track']  = $given['track'];
			$changes['status'] = $status;
		}

		if ( self::text( $record['start'] ) !== $given['start'] ) {
			$changes['start'] = $given['start'];
		}

		if ( self::text( $record['mentor'] ) !== $given['mentor'] ) {
			$changes['mentor'] = $given['mentor'];
		}

		// A mentor makes the welcome due; with none, the box does.
		$welcome = 'none';

		if ( '' !== $given['mentor'] ) {
			$welcome = 'owed';
		} elseif ( $send ) {
			$welcome = 'forced';
		}

		$done = WPCPM_People_Views::batch(
			static function () use ( $record, $changes, $welcome, $actor, $from ) {
				return self::enroll( $record, $changes, $welcome, $actor, $from );
			}
		);

		if ( is_wp_error( $done['move'] ) ) {
			return self::refused( $done['move'] );
		}

		$history = $done['unwritten'] ? ' ' . __( 'The history could not record the move.', 'wpcredits-program-manager' ) : '';

		if ( is_wp_error( $done['patch'] ) ) {
			$now  = self::fresh( (int) $record['post_id'] );
			$left = 'none' !== $welcome && ( null === $now || 'not_sent' === WPCPM_Enrollment_Emails::welcome_state( $now ) )
				? ' ' . __( 'The welcome email was not sent; send it from this card.', 'wpcredits-program-manager' )
				: '';

			return self::told( array( 'error', self::unsaved_words( $changes, $done['patch'] ) . $left . $history ) );
		}

		$text = __( 'The student is enrolled.', 'wpcredits-program-manager' );
		$tone = 'success';
		$now  = self::fresh( (int) $record['post_id'] );
		$mail = null === $now ? 'not_sent' : WPCPM_Enrollment_Emails::welcome_state( $now );

		if ( 'sent' === $mail ) {
			$text .= ' ' . __( 'The track\'s welcome email is sent.', 'wpcredits-program-manager' );
		} elseif ( 'before' !== $mail ) {
			if ( 'none' === $welcome ) {
				$text .= ' ' . __( 'The welcome email goes when a mentor is set.', 'wpcredits-program-manager' );
			} else {
				$why   = $done['welcome'];
				$tone  = 'warning';
				$text .= ' ' . ( is_wp_error( $why ) && in_array( $why->get_error_code(), array( 'wpcpm_mail_track', 'wpcpm_mail_address' ), true )
					? self::move_refusal( $why )[1]
					: __( 'The welcome email could not be sent just now; send it from this card.', 'wpcredits-program-manager' ) );
			}
		}

		if ( '' !== $given['mentor'] && isset( $changes['mentor'] ) ) {
			if ( ! WPCPM_Mentor_Assigned::is_on() ) {
				$text .= ' ' . __( 'The mentor is not emailed.', 'wpcredits-program-manager' );
			} else {
				$text .= self::is_owed( $key, $given['mentor'] )
					? ' ' . __( 'The mentor is emailed within a day.', 'wpcredits-program-manager' )
					: ' ' . __( 'The mentor has been emailed.', 'wpcredits-program-manager' );
			}
		}

		if ( '' !== $history ) {
			$tone  = 'warning';
			$text .= $history;
		}

		return self::told( array( $tone, $text ) );
	}

	/**
	 * The work of an Enroll, in its order.
	 *
	 * @param array  $record  The enrollment as it was.
	 * @param array  $changes The fields the panel changed: track with its status, start and mentor.
	 * @param string $welcome `owed` (a mentor was given), `forced` (none given, the box ticked) or `none`.
	 * @param int    $actor   The Administrator.
	 * @param string $from    The state the form drew.
	 * @return array `move` (true or the refusal), `unwritten` (the move was made and the history refused its row), `patch`
	 *               (null, the answer or the refusal), `welcome` (null or the answer).
	 */
	private static function enroll( array $record, array $changes, string $welcome, int $actor, string $from ): array {
		$out  = array(
			'move'      => null,
			'unwritten' => false,
			'patch'     => null,
			'welcome'   => null,
		);
		$key  = (string) $record['key'];
		$args = array(
			'actor'  => $actor,
			'ground' => 'manager',
			'from'   => $from,
			'expect' => array( 'track' => self::text( $record['track'] ) ),
		);

		// The track's welcome is sent below, once the track the Administrator chose is saved: not by this move.
		WPCPM_Enrollment_Emails::hold_welcome( true );

		try {
			$out['move'] = WPCPM_Enrollment_States::move( $key, WPCPM_Enrollment_States::ENROLLED, $args );
		} finally {
			WPCPM_Enrollment_Emails::hold_welcome( false );
		}

		// A move left made with no history row is made: the change and the welcome go on.
		if ( is_wp_error( $out['move'] ) && 'wpcpm_enr_write' === $out['move']->get_error_code() && self::left_made( $out['move'] ) ) {
			$out['unwritten'] = true;
			$out['move']      = true;
		}

		if ( true !== $out['move'] ) {
			return $out;
		}

		if ( array() !== $changes ) {
			$out['patch'] = WPCPM_Enrollments::patch( (int) $record['post_id'], $changes, $actor, 'manager' );

			if ( is_wp_error( $out['patch'] ) ) {
				return $out;
			}
		}

		if ( 'none' !== $welcome ) {
			$out['welcome'] = WPCPM_Enrollment_Emails::welcome( $key, 'forced' === $welcome );
		}

		return $out;
	}

	/**
	 * Whether a refused move was left made: the history refused its row and the state would not go back.
	 *
	 * @param WP_Error $error What the move answered.
	 * @return bool
	 */
	private static function left_made( WP_Error $error ): bool {
		$data = $error->get_error_data();

		return is_array( $data ) && ! empty( $data['moved'] );
	}

	/**
	 * The sentence for an Enroll whose move was made and whose change was refused: the move stands, and the sentence says
	 * which details were saved and which were not.
	 *
	 * @param array    $changes What the Enroll asked to change.
	 * @param WP_Error $error   What the change answered.
	 * @return string
	 */
	private static function unsaved_words( array $changes, WP_Error $error ): string {
		$names = array(
			'track'  => __( 'the track', 'wpcredits-program-manager' ),
			'start'  => __( 'the start date', 'wpcredits-program-manager' ),
			'mentor' => __( 'the mentor', 'wpcredits-program-manager' ),
		);
		$data  = $error->get_error_data();

		if ( 'wpcpm_enr_write' === $error->get_error_code() && is_array( $data ) && ! empty( $data['changes'] ) && is_array( $data['changes'] ) ) {
			$saved   = array();
			$missing = array();
			$wrote   = $data['changes'];

			// The track counts as saved only when its status was saved with it.
			foreach ( array(
				'track'  => isset( $wrote['track'], $wrote['status'] ),
				'start'  => isset( $wrote['start'] ),
				'mentor' => isset( $wrote['mentor'] ),
			) as $field => $written ) {
				if ( ! isset( $changes[ $field ] ) ) {
					continue;
				}

				if ( $written ) {
					$saved[] = $names[ $field ];
				} else {
					$missing[] = $names[ $field ];
				}
			}

			if ( array() !== $saved && array() === $missing ) {
				return __( 'The student is enrolled and every detail was saved, but the history could not record the change.', 'wpcredits-program-manager' );
			}

			if ( array() !== $saved ) {
				return sprintf(
					/* translators: 1: the details that were saved, 2: the details that were not. */
					__( 'The student is enrolled, but only some details were saved. Saved: %1$s. Not saved: %2$s. Read the card again before you change more.', 'wpcredits-program-manager' ),
					self::join_words( $saved ),
					self::join_words( $missing )
				);
			}
		}

		$head = __( 'The student is enrolled, but the track, the start date and the mentor were not saved.', 'wpcredits-program-manager' );

		switch ( $error->get_error_code() ) {
			case 'wpcpm_person_locked':
				$tail = __( 'Somebody else was changing this student\'s record at that moment. Try again in a minute.', 'wpcredits-program-manager' );
				break;

			case 'wpcpm_enr_current':
				$tail = __( 'That change would give this person a second current enrollment.', 'wpcredits-program-manager' );
				break;

			case 'wpcpm_enr_track_state':
				$tail = __( 'The track can be changed only while the enrollment is waiting for a decision or enrolled.', 'wpcredits-program-manager' );
				break;

			case 'wpcpm_people_frozen':
				$tail = class_exists( 'WPCPM_People_Freeze' ) ? WPCPM_People_Freeze::card_line() : self::not_now_words();
				break;

			case 'wpcpm_enr_write':
				$tail = __( 'The record could not be written. Try again in a while.', 'wpcredits-program-manager' );
				break;

			default:
				$tail = __( 'The record refused the change.', 'wpcredits-program-manager' );
		}

		return $head . ' ' . $tail;
	}

	/**
	 * Names joined as a sentence reads them: "a", "a and b", "a, b and c".
	 *
	 * @param string[] $items The names, at least one.
	 * @return string
	 */
	private static function join_words( array $items ): string {
		$last = (string) array_pop( $items );

		if ( array() === $items ) {
			return $last;
		}

		return sprintf(
			/* translators: 1: the first names, joined by commas, 2: the last name. */
			__( '%1$s and %2$s', 'wpcredits-program-manager' ),
			implode( ', ', $items ),
			$last
		);
	}

	/**
	 * Graduate on a day: today graduates now, a later day is kept and the daily run graduates on it.
	 *
	 * @param array  $record The enrollment.
	 * @param array  $typed  The typing.
	 * @param int    $actor  The Administrator.
	 * @param string $from   The state the form drew.
	 * @return array `perform()`'s answer.
	 */
	private static function graduate_decision( array $record, array $typed, int $actor, string $from ): array {
		$key = (string) $record['key'];
		$day = self::typed_value( $typed, 'graduates_on' );

		// The store's graduation takes no state to compare, and it writes before it moves: a changed card is told here.
		if ( $from !== (string) $record['state'] ) {
			return self::refused( new WP_Error( 'wpcpm_move_changed', self::changed_words() ) );
		}

		$answer = WPCPM_Student_Graduation::graduate(
			$key,
			$day,
			array(
				'actor'  => $actor,
				'ground' => 'manager',
				'note'   => self::typed_value( $typed, 'note' ),
			)
		);

		if ( is_wp_error( $answer ) ) {
			if ( 'wpcpm_graduate_day' === $answer->get_error_code() ) {
				return self::needs( array( 'graduates_on' => __( 'Choose a day.', 'wpcredits-program-manager' ) ) );
			}

			if ( 'wpcpm_graduate_past' === $answer->get_error_code() ) {
				return self::needs( array( 'graduates_on' => __( 'Choose today or a later day.', 'wpcredits-program-manager' ) ) );
			}

			if ( 'wpcpm_graduate_far' === $answer->get_error_code() ) {
				return self::needs( array( 'graduates_on' => __( 'Choose a day within a year from today.', 'wpcredits-program-manager' ) ) );
			}

			return self::refused( $answer );
		}

		if ( 'scheduled' === $answer ) {
			$now    = self::fresh( (int) $record['post_id'] );
			$copied = null !== $now && '' !== (string) WPCPM_Enrollment_Emails::recipients( WPCPM_Enrollment_Emails::CERTIFICATE, $now )['mentor'];
			$when   = WPCPM_Dates::day( $day );

			return self::told(
				array(
					'success',
					$copied
						? sprintf(
							/* translators: %s: the day the student graduates. */
							__( 'The student graduates on %s. On that day they get the certificate email, with their mentor in copy.', 'wpcredits-program-manager' ),
							$when
						)
						: sprintf(
							/* translators: %s: the day the student graduates. */
							__( 'The student graduates on %s. On that day they get the certificate email.', 'wpcredits-program-manager' ),
							$when
						),
				)
			);
		}

		return self::told( self::moved_words( 'graduate', $record ) );
	}

	/**
	 * The enrollment as the database holds it now, not this request's copy of it.
	 *
	 * @param int $post_id The enrollment's post.
	 * @return array|null
	 */
	private static function fresh( int $post_id ): ?array {
		if ( $post_id > 0 && function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( $post_id, 'posts' );
			wp_cache_delete( $post_id, 'post_meta' );
		}

		return $post_id > 0 ? WPCPM_Enrollments::get( $post_id ) : null;
	}

	/**
	 * The sentence of a move that was made, read after the work from the record read again: what was sent, and where an
	 * email has not gone, that Emails and codes to check lists it.
	 *
	 * @param string $decision The decision.
	 * @param array  $record   The enrollment as it was.
	 * @return array{0: string, 1: string} The tone and the sentence.
	 */
	private static function moved_words( string $decision, array $record ): array {
		$nobody = array(
			'pause'   => __( 'The enrollment is paused. Nobody was emailed.', 'wpcredits-program-manager' ),
			'resume'  => __( 'The enrollment is resumed. Nobody was emailed.', 'wpcredits-program-manager' ),
			'pending' => __( 'The student is marked as pending graduation. Nobody was emailed.', 'wpcredits-program-manager' ),
			'back'    => __( 'The student is back on their track. Nobody was emailed.', 'wpcredits-program-manager' ),
			'failed'  => __( 'The student is recorded as not having completed. Nobody was emailed.', 'wpcredits-program-manager' ),
			'spam'    => __( 'The registration is marked as spam. Nobody was emailed.', 'wpcredits-program-manager' ),
			'reopen'  => __( 'The enrollment is reopened. Nobody was emailed.', 'wpcredits-program-manager' ),
		);

		$now    = self::fresh( (int) $record['post_id'] );
		$mailed = null !== $now && isset( $now['mailed'] ) && is_array( $now['mailed'] ) ? $now['mailed'] : array();

		if ( isset( $nobody[ $decision ] ) ) {
			// A move back to Enrolled sends the track's welcome when a mentor is set and none has gone: said, not hidden.
			$welcomed = array(
				'resume' => __( 'The enrollment is resumed. The track\'s welcome email is sent.', 'wpcredits-program-manager' ),
				'back'   => __( 'The student is back on their track. The track\'s welcome email is sent.', 'wpcredits-program-manager' ),
				'reopen' => __( 'The enrollment is reopened. The track\'s welcome email is sent.', 'wpcredits-program-manager' ),
			);

			$said = isset( $welcomed[ $decision ] ) && null !== $now && 'sent' !== WPCPM_Enrollment_Emails::welcome_state( $record ) && 'sent' === WPCPM_Enrollment_Emails::welcome_state( $now )
				? $welcomed[ $decision ]
				: $nobody[ $decision ];

			// Back on the program with no live track, as a student whose old record named none: the report form
			// is not the right one until a track is chosen, so the sentence says where.
			if ( null !== $now && WPCPM_Enrollment_States::ENROLLED === (string) $now['state'] && ! isset( self::tracks()[ self::text( $now['track'] ) ] ) ) {
				return array( 'warning', $said . ' ' . __( 'The student has no track. Choose one under Change the details, so that they get the right report form.', 'wpcredits-program-manager' ) );
			}

			return array( 'success', $said );
		}

		if ( 'graduate' === $decision ) {
			$head = __( 'The student is graduated.', 'wpcredits-program-manager' );
			$sent = isset( $mailed[ WPCPM_Enrollment_Emails::CERTIFICATE ] );

			// A Reopen keeps the certificate email's stamp, so a second graduation sends none.
			if ( $sent && is_array( $record['mailed'] ) && isset( $record['mailed'][ WPCPM_Enrollment_Emails::CERTIFICATE ] ) ) {
				return array( 'success', $head . ' ' . __( 'On record, this student already got the certificate email, so it is not sent again.', 'wpcredits-program-manager' ) );
			}

			$copied = null !== $now && '' !== (string) WPCPM_Enrollment_Emails::recipients( WPCPM_Enrollment_Emails::CERTIFICATE, $now )['mentor'];
			$tail   = $copied
				? __( 'The certificate email is sent, with their mentor in copy.', 'wpcredits-program-manager' )
				: __( 'The certificate email is sent.', 'wpcredits-program-manager' );
		} else {
			$head = 'drop_out' === $decision
				? __( 'The student is recorded as dropped out.', 'wpcredits-program-manager' )
				: __( 'The student is recorded as not continuing.', 'wpcredits-program-manager' );
			$sent = null !== $now && isset( $mailed[ self::leaving_id( $now ) ] );
			$tail = null !== $now ? self::leaving_words( $now ) : '';
		}

		if ( $sent ) {
			return array( 'success', $head . ' ' . $tail );
		}

		// Nothing goes to an erased student, now or later, so nothing is said to be on its way.
		if ( null !== $now && WPCPM_Enrollments::is_erased( $now ) ) {
			return array( 'success', $head . ' ' . self::nobody_words() );
		}

		return array( 'warning', $head . ' ' . __( 'The email has not gone yet. If it does not go, it is listed in Settings, on Site checks.', 'wpcredits-program-manager' ) );
	}

	/**
	 * Who a leaving notice went to, said as the notice's own recipients list them: the student, and the school's contacts and
	 * the tutor only when the notice copies them.
	 *
	 * @param array $enrollment The enrollment, read again.
	 * @return string
	 */
	private static function leaving_words( array $enrollment ): string {
		return self::emailed_words( self::leaving_id( $enrollment ), $enrollment );
	}

	/**
	 * The sentence for a notice that goes to nobody: the student was erased, or has no address on the site.
	 *
	 * @return string
	 */
	private static function nobody_words(): string {
		return __( 'Nobody is emailed.', 'wpcredits-program-manager' );
	}

	/**
	 * Who a leaving notice goes to, said as the notice's own recipients list them.
	 *
	 * @param string $id         The notice's id.
	 * @param array  $enrollment The enrollment.
	 * @return string
	 */
	private static function emailed_words( string $id, array $enrollment ): string {
		$to = WPCPM_Enrollment_Emails::recipients( $id, $enrollment );

		if ( array() === $to['to'] ) {
			return self::nobody_words();
		}

		$school = array() !== $to['school'];
		$tutor  = count( $to['cc'] ) > count( $to['school'] );

		if ( $school && $tutor ) {
			return __( 'The student, their institution\'s contacts and their tutor are emailed.', 'wpcredits-program-manager' );
		}

		if ( $school ) {
			return __( 'The student and their institution\'s contacts are emailed.', 'wpcredits-program-manager' );
		}

		if ( $tutor ) {
			return __( 'The student and their tutor are emailed.', 'wpcredits-program-manager' );
		}

		return __( 'The student is emailed.', 'wpcredits-program-manager' );
	}

	/**
	 * The notice a leaving enrollment is sent, by the stamp it is kept under: the same choice the emails class makes.
	 *
	 * @param array $enrollment The enrollment, read again.
	 * @return string The stamp's key.
	 */
	private static function leaving_id( array $enrollment ): string {
		if ( WPCPM_Enrollment_States::NOT_MOVING_FORWARD === (string) $enrollment['state'] ) {
			return WPCPM_Enrollment_Emails::NOT_MOVING_FORWARD;
		}

		return WPCPM_Enrollment_Emails::WITHDRAWAL_REASON === self::text( $enrollment['reason'] ) ? WPCPM_Enrollment_Emails::WITHDRAWN : WPCPM_Enrollment_Emails::DROPPED_OUT;
	}

	/**
	 * The sentence a refused move, change or welcome is told by. A store's own sentence is never printed as it came.
	 *
	 * @param WP_Error $error What the store answered.
	 * @return array{0: string, 1: string} The tone and the sentence.
	 */
	private static function move_refusal( WP_Error $error ): array {
		switch ( $error->get_error_code() ) {
			case 'wpcpm_move_changed':
				return array( 'error', self::changed_words() );

			case 'wpcpm_enr_erasing':
				return array( 'error', self::erasing_words() );

			case 'wpcpm_enr_current':
			case 'wpcpm_move_reopen':
				return array( 'error', __( 'Nothing was changed: this student already has another current enrollment, under their account or their email address. Close that one first, or change its track.', 'wpcredits-program-manager' ) );

			case 'wpcpm_track_not_live':
				return array( 'error', __( 'Nothing was changed: this student\'s track has to be on the live site first. Publish it in the Track Builder, then reopen the enrollment.', 'wpcredits-program-manager' ) );

			case 'wpcpm_move_refused':
			case 'wpcpm_move_ground':
			case 'wpcpm_enr_state':
				return array( 'error', self::not_now_words() );

			case 'wpcpm_enr_track_state':
				return array( 'error', __( 'The track can be changed only while the enrollment is waiting for a decision or enrolled.', 'wpcredits-program-manager' ) );

			case 'wpcpm_person_locked':
				return array( 'error', __( 'Nothing was changed: somebody else was changing this student\'s record at that moment. Try again in a minute.', 'wpcredits-program-manager' ) );

			case 'wpcpm_enr_unknown':
			case 'wpcpm_enr_removed':
				return array( 'error', self::gone_words() );

			case 'wpcpm_mail_track':
				return array( 'error', __( 'This enrollment\'s track has no welcome email, so nothing was sent.', 'wpcredits-program-manager' ) );

			case 'wpcpm_mail_address':
				return array( 'error', __( 'This student has no email address, so nothing was sent.', 'wpcredits-program-manager' ) );

			case 'wpcpm_mail_refused':
				return array( 'error', __( 'The email could not be sent just now. Nothing was marked as sent.', 'wpcredits-program-manager' ) );

			case 'wpcpm_people_frozen':
				return array( 'warning', class_exists( 'WPCPM_People_Freeze' ) ? WPCPM_People_Freeze::card_line() : self::not_now_words() );

			case 'wpcpm_enr_write':
				$data = $error->get_error_data();

				if ( self::left_made( $error ) ) {
					return array( 'warning', __( 'The move was made, but the history could not record it. Nothing else is needed.', 'wpcredits-program-manager' ) );
				}

				if ( is_array( $data ) && ! empty( $data['changes'] ) ) {
					return array( 'warning', __( 'Some details were saved and the rest were not; read the card again before you change more.', 'wpcredits-program-manager' ) );
				}

				return array( 'error', __( 'Nothing was changed: the record could not be written. Try again in a while.', 'wpcredits-program-manager' ) );
		}

		return array( 'error', __( 'Nothing was changed: the record refused the change.', 'wpcredits-program-manager' ) );
	}

	/**
	 * The sentence for a decision the enrollment cannot make now: a hand-made post, or a card drawn before the state changed.
	 *
	 * @return string
	 */
	private static function not_now_words(): string {
		return __( 'Nothing was changed: this enrollment cannot make that move now. Read the card again.', 'wpcredits-program-manager' );
	}

	/**
	 * The sentence for a change refused because the enrollment is being erased (`WPCPM_Enrollments::erasing_refusal()`):
	 * the store's own words.
	 *
	 * @return string
	 */
	private static function erasing_words(): string {
		return __( 'This record is being erased. Run the erasure again in Tools > Erase Personal Data to finish it.', 'wpcredits-program-manager' );
	}

	/**
	 * The sentence for a card that was drawn before somebody else changed the enrollment: the store's own words.
	 *
	 * @return string
	 */
	private static function changed_words(): string {
		return __( 'This enrollment was changed while the page was open, so nothing was saved. Here it is as it is now.', 'wpcredits-program-manager' );
	}

	/**
	 * The sentence for an enrollment the site's record no longer holds.
	 *
	 * @return string
	 */
	private static function gone_words(): string {
		return __( 'Nothing was changed: this enrollment is no longer on the site\'s record.', 'wpcredits-program-manager' );
	}

	/**
	 * The sentence for a note whose enrollment the site's record no longer holds.
	 *
	 * @return string
	 */
	private static function note_gone_words(): string {
		return __( 'Nothing was saved: this enrollment is no longer on the site\'s record.', 'wpcredits-program-manager' );
	}

	/**
	 * The sentence for a note refused because the student's personal data has been erased, or is being erased: for a
	 * record being erased, the store's own words (`erasing_words()`), which say the erasure is to be run again.
	 *
	 * @param array $record The enrollment.
	 * @return string
	 */
	private static function no_note_words( array $record ): string {
		if ( WPCPM_Enrollments::is_erased( $record ) ) {
			return __( 'Nothing was saved: this student\'s personal data has been erased.', 'wpcredits-program-manager' );
		}

		return self::erasing_words();
	}

	/**
	 * The sentence for a note refused because another request holds the person's lock, the lock every writer of the
	 * student's record takes, and still held after the card asked for it again a few times.
	 *
	 * @return string
	 */
	private static function locked_words(): string {
		return __( 'Nothing was changed: somebody else was changing this student\'s record at that moment. Try again in a minute.', 'wpcredits-program-manager' );
	}

	/**
	 * Whether the student's personal data has been erased or is being erased, so the card takes no note for it.
	 *
	 * @param array $record The enrollment.
	 * @return bool
	 */
	private static function takes_no_note( array $record ): bool {
		if ( WPCPM_Enrollments::is_erased( $record ) ) {
			return true;
		}

		// The erasure belongs to another part of the plugin, which may not be there.
		$privacy = 'WPCPM_People_Privacy';

		return class_exists( $privacy ) && $privacy::erasing( (int) $record['post_id'] );
	}

	/**
	 * Whether the newest note of an enrollment is these words, trimmed, added by this Administrator no more than
	 * `NOTE_AGAIN` seconds ago.
	 *
	 * @param string $key   The enrollment's key.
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

		$when = strtotime( (string) $notes[0]['date'] . ' UTC' );

		return trim( (string) $notes[0]['text'] ) === $text
			&& (int) $notes[0]['author_id'] === $actor
			&& false !== $when
			&& time() - $when <= self::NOTE_AGAIN;
	}

	/**
	 * The sentence for a note the database did not take.
	 *
	 * @return string
	 */
	private static function note_not_saved_words(): string {
		return __( 'The note could not be saved. Try again in a while.', 'wpcredits-program-manager' );
	}

	/**
	 * What a save refuses, field by field.
	 *
	 * @param array $given  The values as posted, trimmed; a field the post did not carry is as the page drew it.
	 * @param array $was    The values the page was drawn with.
	 * @param array $stored The values the record holds now.
	 * @param array $record The enrollment.
	 * @return array<string, string> Field => the sentence, in the form's order; array() for none.
	 */
	private static function problems( array $given, array $was, array $stored, array $record ): array {
		$problems = array();

		if ( $given['track'] !== $was['track'] && '' !== $given['track'] && ! isset( self::tracks()[ $given['track'] ] ) ) {
			$problems['track'] = __( 'Choose a track from the list.', 'wpcredits-program-manager' );
		}

		if ( $given['institution'] !== $was['institution'] && '' !== $given['institution'] && ! WPCPM_Institutions_Index::has( $given['institution'] ) ) {
			$problems['institution'] = __( 'Choose an institution from the list.', 'wpcredits-program-manager' );
		}

		if ( $given['mentor'] !== $was['mentor'] && '' !== $given['mentor'] && ! self::is_active_mentor( $given['mentor'] ) ) {
			$problems['mentor'] = __( 'Choose a mentor from the list.', 'wpcredits-program-manager' );
		}

		if ( $given['tutor'] !== $was['tutor'] && '' !== $given['tutor'] && ! isset( self::tutor_options( $record )[ $given['tutor'] ] ) ) {
			$problems['tutor'] = __( 'Choose a tutor from the list.', 'wpcredits-program-manager' );
		}

		foreach ( array( 'start', 'end' ) as $field ) {
			if ( $given[ $field ] !== $was[ $field ] && '' !== $given[ $field ] && ! self::is_day( $given[ $field ] ) ) {
				$problems[ $field ] = __( 'Write the date as a day of the calendar.', 'wpcredits-program-manager' );
			}
		}

		// A day a person left as drawn is the record's now; the order is judged on the days the save would leave.
		$start = $given['start'] !== $was['start'] ? $given['start'] : $stored['start'];
		$end   = $given['end'] !== $was['end'] ? $given['end'] : $stored['end'];
		$moved = $given['start'] !== $was['start'] || $given['end'] !== $was['end'];

		if ( $moved && ! isset( $problems['start'] ) && ! isset( $problems['end'] ) && '' !== $start && '' !== $end && $end < $start ) {
			$problems['end'] = __( 'The end date is before the start date.', 'wpcredits-program-manager' );
		}

		return $problems;
	}

	/**
	 * Whether a key names an active mentor record that was not erased.
	 *
	 * @param string $key A mentor key.
	 * @return bool
	 */
	private static function is_active_mentor( string $key ): bool {
		if ( ! WPCPM_People_Keys::is_mentor_key( $key ) ) {
			return false;
		}

		$row = WPCPM_People::mentor( $key, WPCPM_People::SOURCE_RECORD );

		return is_array( $row ) && WPCPM_Mentor_Records::ACTIVE === (string) $row['state'] && ! WPCPM_Mentor_Records::is_erased( $row );
	}

	/**
	 * Whether a text is a day of the calendar, written `Y-m-d`.
	 *
	 * @param string $value The text.
	 * @return bool
	 */
	private static function is_day( string $value ): bool {
		return 1 === preg_match( '/^(\d{4})-(\d{2})-(\d{2})\z/', $value, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	/**
	 * The fields a save changes: only those whose value differs from the one the page was drawn with. A new track
	 * writes its status too.
	 *
	 * @param array $given  The values, checked.
	 * @param array $was    The values the page was drawn with.
	 * @param array $record The enrollment.
	 * @return array Field => new value, for `WPCPM_Enrollments::patch()`.
	 */
	private static function changes( array $given, array $was, array $record ): array {
		$changes = array();

		if ( $given['track'] !== $was['track'] ) {
			$tracks            = self::tracks();
			$changes['track']  = $given['track'];
			$changes['status'] = isset( $tracks[ $given['track'] ] ) ? $tracks[ $given['track'] ]['status'] : '';
		}

		foreach ( array( 'institution', 'mentor', 'start', 'end' ) as $field ) {
			if ( $given[ $field ] !== $was[ $field ] ) {
				$changes[ $field ] = $given[ $field ];
			}
		}

		if ( $given['tutor'] !== $was['tutor'] ) {
			$options = self::tutor_options( $record );

			$changes['tutor'] = '' === $given['tutor'] ? array() : array(
				'name'     => (string) $options[ $given['tutor'] ],
				'email'    => $given['tutor'],
				'official' => array(),
			);
		}

		return $changes;
	}

	/**
	 * The values a save was made on, for `WPCPM_Enrollments::patch()`'s `$expect`: what the page drew for each field the
	 * person changed. A tutor is drawn by address, so the record's own tutor stands for it while it has that address.
	 *
	 * @param array $given  The values, checked.
	 * @param array $was    The values the page was drawn with.
	 * @param array $record The enrollment.
	 * @return array Field => the drawn value.
	 */
	private static function expected( array $given, array $was, array $record ): array {
		$expect = array();

		foreach ( self::FIELDS as $field ) {
			if ( $given[ $field ] === $was[ $field ] ) {
				continue;
			}

			if ( 'tutor' === $field ) {
				$expect['tutor'] = self::tutor_of( $record )['email'] === $was['tutor'] ? $record['tutor'] : array(
					'name'     => '',
					'email'    => $was['tutor'],
					'official' => array(),
				);
			} elseif ( 'mentor' !== $field || '' === $was['mentor'] || WPCPM_People_Keys::is_mentor_key( $was['mentor'] ) ) {
				$expect[ $field ] = $was[ $field ];
			}
		}

		return $expect;
	}

	/**
	 * The sentence a refused `patch()` is told by: the card's own, and the store's for a page drawn before the record changed.
	 *
	 * @param WP_Error $error What `patch()` answered.
	 * @return array{0: string, 1: string} The tone and the sentence.
	 */
	private static function refusal( WP_Error $error ): array {
		switch ( $error->get_error_code() ) {
			case 'wpcpm_enr_changed':
				return array( 'error', $error->get_error_message() );

			case 'wpcpm_enr_erasing':
				return array( 'error', self::erasing_words() );

			case 'wpcpm_enr_track_state':
				return array( 'error', __( 'The track can be changed only while the enrollment is waiting for a decision or enrolled.', 'wpcredits-program-manager' ) );

			case 'wpcpm_person_locked':
				return array( 'error', __( 'Nothing was changed: somebody else was changing this student\'s record at that moment. Try again in a minute.', 'wpcredits-program-manager' ) );

			case 'wpcpm_enr_current':
				return array( 'error', __( 'Nothing was changed: that change would give this person a second current enrollment.', 'wpcredits-program-manager' ) );

			case 'wpcpm_enr_write':
				$data = $error->get_error_data();

				if ( is_array( $data ) && ! empty( $data['changes'] ) ) {
					return array( 'warning', __( 'Some details were saved and the rest were not; read the card again before you change more.', 'wpcredits-program-manager' ) );
				}

				break;
		}

		return array( 'error', __( 'Nothing was changed: the record refused the change.', 'wpcredits-program-manager' ) );
	}

	/**
	 * What a save that changed something says: a new mentor is told within a day while the pair's row is there, which
	 * the change itself has just written, and is not told while that email is switched off.
	 *
	 * @param array  $changes What `patch()` answered.
	 * @param string $key     The enrollment's key.
	 * @return string
	 */
	private static function saved_words( array $changes, string $key ): string {
		$mentor = isset( $changes['mentor']['to'] ) && is_scalar( $changes['mentor']['to'] ) ? trim( (string) $changes['mentor']['to'] ) : '';

		if ( ! WPCPM_People_Keys::is_mentor_key( $mentor ) ) {
			return __( 'The details are saved.', 'wpcredits-program-manager' );
		}

		if ( ! WPCPM_Mentor_Assigned::is_on() ) {
			return __( 'The details are saved. The mentor is not emailed.', 'wpcredits-program-manager' );
		}

		if ( self::is_owed( $key, $mentor ) ) {
			$post_id    = WPCPM_Enrollments::find_by_key( $key );
			$enrollment = $post_id > 0 ? WPCPM_Enrollments::get( $post_id ) : null;

			// A mentor is told about the students they mentor, and one who waits for a decision is not one of them yet.
			if ( null !== $enrollment && WPCPM_Enrollment_States::REGISTERED === $enrollment['state'] ) {
				return __( 'The details are saved. The mentor is emailed once the student is enrolled.', 'wpcredits-program-manager' );
			}

			return __( 'The details are saved, and the mentor is emailed within a day.', 'wpcredits-program-manager' );
		}

		return __( 'The details are saved.', 'wpcredits-program-manager' );
	}

	/**
	 * Whether the mentor's email about a student is still owed: the pair's own option row (`OWED_PREFIX` and the
	 * enrollment's key) is there and names this mentor. The teller deletes the row once the pair is told.
	 *
	 * @param string $key    The enrollment's key.
	 * @param string $mentor The mentor's key.
	 * @return bool
	 */
	private static function is_owed( string $key, string $mentor ): bool {
		if ( ! class_exists( 'WPCPM_Mentor_Assigned' ) ) {
			return false;
		}

		$row = get_option( WPCPM_Mentor_Assigned::OWED_PREFIX . $key, false );

		return is_array( $row ) && isset( $row['mentor'] ) && is_scalar( $row['mentor'] ) && trim( (string) $row['mentor'] ) === $mentor;
	}

	/**
	 * Flash the outcome and send the Administrator back to the card. **This does not return.**
	 *
	 * @param string $key  The enrollment's key.
	 * @param string $tone `success`, `info`, `warning` or `error`.
	 * @param string $text   The sentence.
	 * @param bool   $frozen Whether the sentence is the freeze's own, which is not drawn once the freeze is lifted.
	 * @return never
	 */
	private static function finish( string $key, string $tone, string $text, bool $frozen = false ): void {
		$flash = array(
			'tone' => $tone,
			'text' => $text,
		);

		if ( $frozen ) {
			$flash['frozen'] = true;
		}

		WPCPM_Flash::set( self::FLASH, $flash );

		wp_safe_redirect( self::url( $key, WPCPM_List_State::pressed_on() ) );
		exit;
	}
}
