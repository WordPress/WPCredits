<?php
/**
 * Mentors module - call notes against a student.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lets a mentor keep a running history of notes against each of their students -
 * one per call, typically.
 *
 * Stored as a private post type rather than in user meta. Two reasons decide it.
 * The sync rewrites the whole `wpcpm_mentees` meta value on every run, so a note
 * kept in there would be destroyed the next time anything synced; and a history
 * grows without limit, which wants rows that can be ordered, paged and attributed
 * rather than one ever-growing serialized array that two browser tabs can clobber.
 *
 * Notes belong to the *student*, not to the mentor-student pair, and each one
 * shows who wrote it. A student normally has one mentor, but where they have two,
 * continuity of history is worth more than siloing it.
 *
 * **Every note names its audience, and an absent name means the mentor's.** A school
 * once kept notes on its own students in this same post type, under `META_AUDIENCE`. That
 * card was retired in Institutions release 2 and the class behind it removed, and the live
 * site held none of its notes, but the audience stays recognized: a row an older install
 * still holds is told apart from a mentor's, shown to nobody, and removed with every other
 * row of the type on uninstall. Nothing back-fills the rows written before that meta
 * existed, so every one of them still means exactly what it meant, and `audience_of()` is
 * the only place that sentence is written down. `get_notes()` takes the audience as a
 * required argument for the same reason: "all of them" is the one answer no card may have,
 * and a default is a way to ask for it by accident.
 */
class WPCPM_Mentor_Notes {

	const POST_TYPE = 'wpcpm_mentor_note';

	/** Post meta: which Airtable student record the note is about. */
	const META_STUDENT = '_wpcpm_student_record';

	/** Post meta: the student's name when the note was written, for admin listings. */
	const META_STUDENT_NAME = '_wpcpm_student_name';

	/**
	 * The group session a note was written after, when it was.
	 *
	 * Stored so a note that appears on several cards can say which session it came from, rather
	 * than looking like the same text typed five times.
	 */
	const META_SESSION = '_wpcpm_note_session';

	/**
	 * Whose note this is: the mentor's history of calls, or (retired) the institution's own record.
	 *
	 * **Absent means `mentor`.** Every note written before this meta existed is a mentor's
	 * note about their student and keeps that meaning; `audience_of()` holds the default,
	 * and no migration writes it into the rows. Notes written from here on name themselves.
	 */
	const META_AUDIENCE = '_wpcpm_note_audience';

	/** Audience: the mentor's running history of calls with their student. */
	const AUDIENCE_MENTOR = 'mentor';

	/**
	 * Audience: an institution's own notes about a student it sent.
	 *
	 * Nothing writes one and nothing reads one. It is kept so that a row an older install still holds is
	 * recognized as not a mentor's, which `user_can_read_note()` and the mentor's lists depend on.
	 */
	const AUDIENCE_INSTITUTION = 'institution';

	/**
	 * Who wrote the note: the mentor, as every note so far, or Need help? on the student's behalf.
	 *
	 * **Absent means the mentor.** `is_mentors()` is the one place that is written down. A Need help? note
	 * is written by `add_need_help_note()` alone, with `post_author` the student it is about, so no count
	 * of what a mentor wrote, and no row of the engagement figures (which group notes by `post_author`),
	 * reads it as theirs.
	 */
	const META_SOURCE = '_wpcpm_note_source';

	/** Source: a note Need help? wrote about the student, for their mentor to read. */
	const SOURCE_NEED_HELP = 'need_help';

	/** Longest Need help? note kept: longer words are cut, never refused for length. */
	const NEED_HELP_MAX = 2000;

	/** How many Need help? notes one student's account may have written a UTC day. */
	const NEED_HELP_PER_DAY = 10;

	const ACTION_ADD    = 'wpcpm_add_note';
	const ACTION_DELETE = 'wpcpm_delete_note';

	/** Longest note accepted, to keep one paste from filling the table. */
	const MAX_LENGTH = 5000;

	/**
	 * How long, in seconds, the same note by the same person on the same student counts as the
	 * same press (1.123.58, CARD-05): a double click, or a second press on a slow connection, lands
	 * well inside a minute, and a mentor who means to file the same words again a minute later
	 * files them.
	 */
	const DUPLICATE_WINDOW = 60;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
		add_action( 'admin_post_' . self::ACTION_ADD, array( __CLASS__, 'handle_add' ) );
		add_action( 'admin_post_' . self::ACTION_DELETE, array( __CLASS__, 'handle_delete' ) );
	}

	/**
	 * Register the note post type.
	 *
	 * Invisible everywhere by design: not public, not queryable, not in REST, not
	 * in search, no admin UI. These are private records about named students, and
	 * the only route to them is the mentor page, which checks the reader against
	 * that student's assignment first.
	 *
	 * Rows are inserted and read as `private`, never `publish`. A published row of any
	 * type is published work by its author as far as WordPress is concerned, and
	 * `redirect_canonical()` then answers `?author=N` with a 301 to `/author/<login>/`
	 * for the mentor or institution member who wrote the note. Every read names the
	 * status, because `get_posts()` defaults to `publish` and would return nothing.
	 * `WPCPM_Privacy_Guard` flips the rows written before this on upgrade.
	 */
	public static function register_post_type() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Mentor notes', 'wpcredits-program-manager' ),
					'singular_name' => __( 'Mentor note', 'wpcredits-program-manager' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => false,
				'show_in_menu'        => false,
				'show_in_rest'        => false,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'supports'            => array( 'editor', 'author' ),
				// A capability type nothing is granted, so no role can reach these
				// through any generic post screen even if one were exposed.
				'capability_type'     => array( 'wpcpm_mentor_note', 'wpcpm_mentor_notes' ),
				'map_meta_cap'        => true,
			)
		);
	}

	/**
	 * Whether a user may read and write notes about a student.
	 *
	 * This is the whole access control for notes: a mentor may only touch students
	 * their own synced list contains. Program managers may touch any.
	 *
	 * @param string           $student_record The student's enrollment key: a Students record ID, or the site's own.
	 * @param int|WP_User|null $user           Optional user; defaults to the current user.
	 * @return bool
	 */
	public static function user_can_access( $student_record, $user = null ) {
		$student_record = trim( (string) $student_record );

		if ( '' === $student_record || ! WPCPM_People_Keys::is_enrollment_key( trim( (string) $student_record ) ) ) {
			return false;
		}

		$user = WPCPM_Roles::resolve_user( $user );

		if ( ! $user instanceof WP_User || ! $user->exists() ) {
			return false;
		}

		if ( user_can( $user->ID, WPCPM_Roles::CAP_MANAGE ) ) {
			return true;
		}

		if ( ! WPCPM_Roles::user_has_role( $user, WPCPM_Roles::ROLE_MENTOR ) ) {
			return false;
		}

		foreach ( WPCPM_Mentors_Dashboard::get_mentees( $user->ID ) as $mentee ) {
			if ( isset( $mentee['record_id'] ) && (string) $mentee['record_id'] === $student_record ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The stored row for a student, if the viewer can see it.
	 *
	 * @param string $student_record Airtable record ID.
	 * @param int    $mentor_id      Whose list to look in. Defaults to the current user's.
	 * @return array|null
	 */
	private static function student_row( $student_record, $mentor_id = 0 ) {
		$mentor_id = $mentor_id ? (int) $mentor_id : get_current_user_id();

		foreach ( WPCPM_Mentors_Dashboard::get_mentees( $mentor_id ) as $mentee ) {
			if ( isset( $mentee['record_id'] ) && (string) $mentee['record_id'] === (string) $student_record ) {
				return $mentee;
			}
		}

		return null;
	}

	/**
	 * Whether a *new* note may be added for a student.
	 *
	 * Reading and deleting stay available for finished students - the history is
	 * worth keeping - but a graduated student is not going to be called again, so
	 * nothing new gets written against them. Enforced here and not only by hiding
	 * the form, since a hidden form is not a restriction.
	 *
	 * @param string $student_record Airtable record ID.
	 * @param int    $mentor_id      Whose list to look in.
	 * @return bool
	 */
	public static function can_add_note( $student_record, $mentor_id = 0 ) {
		if ( ! self::user_can_access( $student_record ) ) {
			return false;
		}

		$row = self::student_row( $student_record, $mentor_id );

		// No row in the list being viewed means a program manager inspecting
		// without a mentor context; leave that to their judgment.
		if ( null === $row ) {
			return true;
		}

		return empty( $row['is_past'] );
	}

	/**
	 * The audiences a note can be written for.
	 *
	 * The full list, so a caller passing anything else is answered with nothing rather than
	 * with somebody's notes.
	 *
	 * @return string[]
	 */
	public static function audiences() {
		return array( self::AUDIENCE_MENTOR, self::AUDIENCE_INSTITUTION );
	}

	/**
	 * Whose note this is.
	 *
	 * The one place "absent means the mentor's" is written down, and the only reader of
	 * `META_AUDIENCE` anywhere. Absent is the mentor's, and *only* absent: a value this
	 * class did not write comes back as it stands, so it matches neither audience, is drawn
	 * on neither card and is read by nobody. A hand-edited row fails closed rather than
	 * landing in whichever list the default happens to name.
	 *
	 * @param int|WP_Post $note The note, or its ID.
	 * @return string The note's audience.
	 */
	public static function audience_of( $note ) {
		$note_id = $note instanceof WP_Post ? (int) $note->ID : (int) $note;
		$stored  = sanitize_key( (string) get_post_meta( $note_id, self::META_AUDIENCE, true ) );

		return '' === $stored ? self::AUDIENCE_MENTOR : $stored;
	}

	/**
	 * Whether the mentor wrote this note.
	 *
	 * The one place "absent means the mentor's" is written down for the source, as `audience_of()` is for
	 * the audience, and the only reader of `META_SOURCE` that decides whose a note is. Absent is the
	 * mentor's, and *only* absent: a Need help? note is not, and a value this class did not write is not
	 * either, so a hand-edited row fails closed and is counted as nobody's.
	 *
	 * @param int|WP_Post $note The note, or its ID.
	 * @return bool
	 */
	public static function is_mentors( $note ) {
		$note_id = $note instanceof WP_Post ? (int) $note->ID : (int) $note;

		return '' === sanitize_key( (string) get_post_meta( $note_id, self::META_SOURCE, true ) );
	}

	/**
	 * Whether Need help? wrote this note.
	 *
	 * @param int|WP_Post $note The note, or its ID.
	 * @return bool
	 */
	private static function is_need_help( $note ) {
		$note_id = $note instanceof WP_Post ? (int) $note->ID : (int) $note;

		return self::SOURCE_NEED_HELP === sanitize_key( (string) get_post_meta( $note_id, self::META_SOURCE, true ) );
	}

	/**
	 * Every note about a student for one audience, newest first.
	 *
	 * **The audience is required and has no default.** A mentor's notes and a school's (a row an
	 * older install may still hold) are the same post type about the same student, and this
	 * argument is the whole of what separates them: a caller allowed to leave it out would be
	 * asking for all of them, which is the one answer no card may have.
	 *
	 * The audience is filtered here rather than in the `meta_query` because "absent means
	 * mentor" is not a condition SQL can be handed without a second `NOT EXISTS` branch,
	 * and one pass over one student's notes keeps that default in `audience_of()` alone.
	 * The ceiling spans both audiences, which for a student with two mentors is nowhere near it.
	 *
	 * **Need help? notes are left out unless asked for.** They are a note about the student, not one the
	 * mentor wrote, so the default keeps every caller (`count_notes()`, the card's "N notes" line, the
	 * triage's "No recent note") meaning the mentor's notes. `render()` alone passes `true`, to draw them in
	 * a list of their own.
	 *
	 * @param string $student_record  The student's enrollment key: a Students record ID, or the site's own.
	 * @param string $audience        One of `audiences()`. Required: see above.
	 * @param bool   $with_need_help  Whether to add the Need help? notes to the mentor's. Default false.
	 * @return WP_Post[]
	 */
	public static function get_notes( $student_record, $audience, $with_need_help = false ) {
		if ( ! WPCPM_People_Keys::is_enrollment_key( trim( (string) $student_record ) ) ) {
			return array();
		}

		$audience = sanitize_key( (string) $audience );

		if ( ! in_array( $audience, self::audiences(), true ) ) {
			return array();
		}

		$posts = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => 'private',
				'numberposts'      => 200,
				'orderby'          => 'date',
				'order'            => 'DESC',
				'suppress_filters' => false,
				'meta_query'       => array(
					array(
						'key'   => self::META_STUDENT,
						'value' => $student_record,
					),
				),
			)
		);

		$notes = array();

		foreach ( $posts as $note ) {
			if ( ! $note instanceof WP_Post || self::audience_of( $note ) !== $audience ) {
				continue;
			}

			if ( self::is_mentors( $note ) || ( $with_need_help && self::is_need_help( $note ) ) ) {
				$notes[] = $note;
			}
		}

		return $notes;
	}

	/**
	 * How many notes exist for a student, for one audience.
	 *
	 * @param string $student_record Airtable record ID of the student.
	 * @param string $audience       One of `audiences()`. Required, for get_notes()' reason.
	 * @return int
	 */
	public static function count_notes( $student_record, $audience ) {
		return count( self::get_notes( $student_record, $audience ) );
	}

	/**
	 * Whether a user may read one particular note.
	 *
	 * The per-note gate, and the one that keeps the audiences apart when a post ID
	 * arrives from a request rather than from a list. It reads the *note's own* audience
	 * meta, never the caller's opinion of it: a mentor's note goes to the mentee list, and
	 * every other audience is read by nobody. That includes the retired institution
	 * audience, a program manager among the nobodies: there is no card left to show such a
	 * note on, and a gate that handed it to anything by the old class's name would be a
	 * door for a file this plugin no longer ships. A mentor of the student passes their own
	 * notes, and a program manager does too, which is what CAP_MANAGE means everywhere else
	 * in this plugin.
	 *
	 * A group session note carries a `META_STUDENT` row per attendee and shows on each of
	 * their cards, so a mentor who may open any one of those cards may read it. Writing one
	 * needs the right to note every attendee, which is `add_for_records()`'s rule and not this one.
	 *
	 * Fails closed: a note whose audience is not the mentor's is read by nobody.
	 *
	 * @param int|WP_Post      $note The note, or its ID.
	 * @param int|WP_User|null $user Optional user; defaults to the current user.
	 * @return bool
	 */
	public static function user_can_read_note( $note, $user = null ) {
		$note = $note instanceof WP_Post ? $note : get_post( $note );

		if ( ! $note instanceof WP_Post || self::POST_TYPE !== $note->post_type ) {
			return false;
		}

		if ( self::AUDIENCE_MENTOR !== self::audience_of( $note ) ) {
			return false;
		}

		foreach ( (array) get_post_meta( $note->ID, self::META_STUDENT, false ) as $record ) {
			if ( is_scalar( $record ) && self::user_can_access( (string) $record, $user ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Save a new note.
	 */
	public static function handle_add() {
		$student = isset( $_POST['student'] ) ? sanitize_text_field( wp_unslash( $_POST['student'] ) ) : '';

		check_admin_referer( self::ACTION_ADD . '_' . $student );

		$mentor = isset( $_POST['mentor'] ) ? absint( wp_unslash( $_POST['mentor'] ) ) : 0;

		if ( ! self::user_can_access( $student ) ) {
			wp_die( esc_html__( 'You cannot add notes for that student.', 'wpcredits-program-manager' ), 403 );
		}

		if ( ! self::can_add_note( $student, $mentor ) ) {
			wp_die( esc_html__( 'Mentoring has finished for that student, so no new notes can be added.', 'wpcredits-program-manager' ), 403 );
		}

		$note = isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '';
		$note = trim( mb_substr( $note, 0, self::MAX_LENGTH ) );

		if ( '' === $note ) {
			self::redirect_back( $student, 'empty' );
		}

		// The same words by the same person on the same student, saved a moment ago, are the same
		// press arriving twice: nothing more is filed, and the second press is told what the first
		// was, so neither tab reads as having failed (1.123.58, CARD-05).
		if ( self::duplicate_of( $student, get_current_user_id(), $note ) > 0 ) {
			self::redirect_back( $student, 'saved' );
		}

		$name = isset( $_POST['student_name'] ) ? sanitize_text_field( wp_unslash( $_POST['student_name'] ) ) : '';

		// Written under the student's record's lock, from a fresh read: a record being erased, or erased, takes no
		// note. The lock is let go before the page is left, since a redirect ends the request.
		$post_id = self::under_record(
			$student,
			static function () use ( $student, $note, $name ) {
				// The post is made with no words and a title that names nobody, and the student's row is written
				// next: a request stopped in between leaves an empty post with nothing of a person, and a row
				// refused is a failure, the post deleted. Only then are the words and the title written.
				$post_id = wp_insert_post(
					array(
						'post_type'    => self::POST_TYPE,
						'post_status'  => 'private',
						'post_author'  => get_current_user_id(),
						'post_content' => '',
						'post_title'   => '',
					),
					true
				);

				if ( is_wp_error( $post_id ) ) {
					return $post_id;
				}

				if ( false === update_post_meta( $post_id, self::META_STUDENT, $student ) ) {
					return self::unsaved( $post_id );
				}

				// Written out rather than left to the absent-means-mentor default. Only the notes
				// that predate the audience lean on that default, so a row somebody has to reason
				// about later is one this release did not write.
				update_post_meta( $post_id, self::META_AUDIENCE, self::AUDIENCE_MENTOR );

				// The note and the name are written as slashed copies (`wp_slash()`): core unslashes what
				// it is handed and both were read unslashed, so a backslash would otherwise go.
				$words = wp_update_post(
					wp_slash(
						array(
							'ID'           => $post_id,
							'post_content' => $note,
							'post_title'   => sprintf(
								/* translators: 1: student name, 2: date and time. */
								__( 'Note on %1$s - %2$s', 'wpcredits-program-manager' ),
								'' !== $name ? $name : $student,
								wp_date( 'Y-m-d H:i' )
							),
						)
					),
					true
				);

				if ( is_wp_error( $words ) || ! $words ) {
					return self::unsaved( $post_id );
				}

				if ( '' !== $name ) {
					update_post_meta( $post_id, self::META_STUDENT_NAME, wp_slash( $name ) );
				}

				return $post_id;
			}
		);

		if ( is_wp_error( $post_id ) && 'wpcpm_enr_erasing' === $post_id->get_error_code() ) {
			wp_die( esc_html( $post_id->get_error_message() ), 403 );
		}

		if ( is_wp_error( $post_id ) && 'wpcpm_enr_erased' === $post_id->get_error_code() ) {
			wp_die( esc_html__( 'You cannot add notes for that student.', 'wpcredits-program-manager' ), 403 );
		}

		if ( is_wp_error( $post_id ) ) {
			self::redirect_back( $student, 'error' );
		}

		self::redirect_back( $student, 'saved' );
	}

	/**
	 * Run a note's writes about a student under the lock of the enrollment the key names, the enrollment read again
	 * there (`WPCPM_Enrollments::with_key()`): refused before the first write while an erasure has marked the
	 * enrollment (`wpcpm_enr_erasing`) or once it reads erased (`wpcpm_enr_erased`), and while the lock is held
	 * elsewhere (`wpcpm_person_locked`). The lock is let go after the writes, on every path. A key no enrollment holds,
	 * or a site without the store, writes as before, with no lock.
	 *
	 * @param string   $record The student's enrollment key, or an old Airtable ID.
	 * @param callable $work   The writes.
	 * @return mixed What `$work` returns, or the refusal.
	 */
	private static function under_record( $record, callable $work ) {
		return class_exists( 'WPCPM_Enrollments' ) ? WPCPM_Enrollments::with_key( trim( (string) $record ), $work ) : $work( null );
	}

	/**
	 * The note this person saved on this student in the last `DUPLICATE_WINDOW` seconds with these
	 * very words, or 0 when there is none (1.123.58, CARD-05).
	 *
	 * The query narrows by author, student and date; the words and the time are compared here as
	 * well, so the answer does not lean on how a query reads a date column. The words are compared
	 * as `WPCPM_Typed_Text::same_lines()` reads them: core runs kses on the insert for anybody without
	 * `unfiltered_html`, which stores an `&` as `&amp;`, and a break may come back as CR LF.
	 *
	 * @param string $record The student's Airtable record ID.
	 * @param int    $author Who is saving.
	 * @param string $text   The note's words, as they would be saved.
	 * @return int The note's post ID, or 0.
	 */
	private static function duplicate_of( string $record, int $author, string $text ): int {
		if ( '' === $record || $author <= 0 || '' === $text ) {
			return 0;
		}

		$since = time() - self::DUPLICATE_WINDOW;
		$posts = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => 'private',
				'author'           => $author,
				'numberposts'      => 20,
				'orderby'          => 'date',
				'order'            => 'DESC',
				'suppress_filters' => false,
				'date_query'       => array(
					array(
						'column'    => 'post_date_gmt',
						'after'     => gmdate( 'Y-m-d H:i:s', $since ),
						'inclusive' => true,
					),
				),
				'meta_query'       => array(
					array(
						'key'   => self::META_STUDENT,
						'value' => $record,
					),
				),
			)
		);

		foreach ( $posts as $post ) {
			if ( ! $post instanceof WP_Post || (int) $post->post_author !== $author || ! WPCPM_Typed_Text::same_lines( $text, (string) $post->post_content ) ) {
				continue;
			}

			if ( (int) get_post_time( 'U', true, $post ) >= $since ) {
				return (int) $post->ID;
			}
		}

		return 0;
	}

	/**
	 * One note, on every student who attended a group session.
	 *
	 * **One post with a `META_STUDENT` row per attendee, not one post each.** `get_notes()` matches
	 * a meta *value*, so repeated rows put the same note on every attendee's card, count for each
	 * of them in the triage - so nobody is stranded in *No recent note* after a session they were at -
	 * and one deletion removes it from everybody. Writing a copy per student would have left the
	 * mentor deleting the same note five times, and five chances to miss one.
	 *
	 * Refuses unless the writer may note **every** attendee: through the pairing
	 * (`user_can_access()`), or through attendance, as the mentor whose session it was. A note is
	 * one object visible on several cards, so partial permission is not a thing it can honor. The
	 * pairing alone refused the whole note, for everybody on the session, once one of them had been
	 * re-paired with another mentor (the deep check of 1.109.1, SESSIONS-7).
	 *
	 * Each attendee's row is written under that attendee's enrollment's lock, one at a time, the enrollment read
	 * again there: an attendee whose record an erasure has marked, or that reads erased, is left out with nothing
	 * said, and the note is written for the rest. With nobody left it is refused (`wpcpm_note_nobody`) and no post
	 * is made. A lock held elsewhere refuses the whole note (`wpcpm_person_locked`), the post made so far deleted, and
	 * so does a student's row the database refused (`wpcpm_note_unsaved`).
	 *
	 * The post is made under the first kept attendee's lock, with its session and audience, and read again past this
	 * request's copy under each later lock: an earlier attendee's erasure run between two locks deletes a post that
	 * holds that attendee's row alone (`WPCPM_People_Privacy`), and the post is then made again there, so the note
	 * reaches the students still on it. Once the last lock is let go, only the title is written, counting the
	 * student rows the post holds as read afresh then. A post every student on it had erased by then is gone, and
	 * that is the accepted residual: nothing more is written to it, and its ID is still answered.
	 *
	 * @param int      $call_id Session post ID.
	 * @param string   $note    The note body, already trimmed.
	 * @param string[] $records Attendee record IDs.
	 * @return int|WP_Error Post ID, or why not.
	 */
	public static function add_for_records( $call_id, $note, array $records ) {
		$note = trim( (string) $note );

		if ( '' === $note ) {
			return new WP_Error( 'wpcpm_note_empty', __( 'Nothing was saved: the note was empty.', 'wpcredits-program-manager' ) );
		}

		$clean = array();

		foreach ( $records as $record ) {
			$record = trim( (string) $record );

			if ( '' === $record || in_array( $record, $clean, true ) ) {
				continue;
			}

			if ( ! self::user_can_access( $record ) && ! self::attended( $call_id, $record ) ) {
				return new WP_Error( 'wpcpm_note_denied', __( 'You cannot add notes for everybody on that session.', 'wpcredits-program-manager' ) );
			}

			$clean[] = $record;
		}

		if ( empty( $clean ) ) {
			return self::nobody();
		}

		// Each attendee's row is written under that attendee's record's lock, one lock at a time, from a fresh read:
		// a record being erased, or erased, is left out with nothing said, and the note is written for the rest. The
		// post itself is made under the first kept record's lock, so a note with nobody left is never made, and under
		// each later lock it is read again: one an earlier attendee's erasure deleted between the locks is made again.
		$post_id = 0;
		$left    = 0;
		$when    = wp_date( 'Y-m-d H:i' );

		foreach ( $clean as $record ) {
			$kept = self::under_record(
				$record,
				static function () use ( &$post_id, $call_id, $record, $note, $clean, $left, $when ) {
					if ( 0 !== $post_id && null === self::fresh_group_note( $post_id ) ) {
						$post_id = 0;
					}

					if ( 0 === $post_id ) {
						$made = self::insert_group_note( $note, count( $clean ) - $left, $when, $call_id, $record );

						if ( is_wp_error( $made ) ) {
							return $made;
						}

						$post_id = $made;

						return true;
					}

					if ( false === add_post_meta( $post_id, self::META_STUDENT, $record ) ) {
						return new WP_Error( 'wpcpm_note_unsaved' );
					}

					return true;
				}
			);

			if ( is_wp_error( $kept ) && in_array( $kept->get_error_code(), array( 'wpcpm_enr_erasing', 'wpcpm_enr_erased' ), true ) ) {
				++$left;
				continue;
			}

			if ( is_wp_error( $kept ) ) {
				if ( 0 !== $post_id ) {
					wp_delete_post( $post_id, true );
				}

				return $kept;
			}
		}

		if ( 0 === $post_id ) {
			return self::nobody();
		}

		// The title counts the student rows the post holds, read afresh. A post gone by now was deleted by the erasure
		// of every student on it, after the last row was written: nothing more is written to it.
		$post = self::fresh_group_note( $post_id );

		if ( null !== $post ) {
			$title = self::group_note_title( count( (array) get_post_meta( $post_id, self::META_STUDENT, false ) ), $when );

			if ( $title !== (string) $post->post_title ) {
				wp_update_post(
					array(
						'ID'         => $post_id,
						'post_title' => $title,
					)
				);
			}
		}

		return (int) $post_id;
	}

	/**
	 * A group note's post read again past this request's copies of it and its meta, or null when it is gone: an
	 * erasure in another request deletes a note that holds only that person's row.
	 *
	 * @param int $post_id The note's post ID.
	 * @return WP_Post|null
	 */
	private static function fresh_group_note( $post_id ) {
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( (int) $post_id, 'posts' );
			wp_cache_delete( (int) $post_id, 'post_meta' );
		}

		$post = get_post( (int) $post_id );

		return $post instanceof WP_Post && self::POST_TYPE === $post->post_type ? $post : null;
	}

	/**
	 * The refusal of a group note with nobody to note.
	 *
	 * @return WP_Error
	 */
	private static function nobody(): WP_Error {
		return new WP_Error( 'wpcpm_note_nobody', __( 'Nobody joined that session, so there is nobody to note.', 'wpcredits-program-manager' ) );
	}

	/**
	 * A group note's post, with its first attendee's row: made with no words, titled with the number of students it
	 * is written for (the title names nobody), its session and audience written with it (neither holds anything of a
	 * person), then the attendee's row, and only then the words, as a slashed copy, as `handle_add()` writes them. A
	 * request stopped before the row leaves an empty post with nothing of a person; a row or words refused are a
	 * failure, the post deleted. Nothing is written to the post once the attendees' locks are let go but its title.
	 *
	 * @param string $note    The note body.
	 * @param int    $count   The number of students the note is written for.
	 * @param string $when    The date and time the title gives.
	 * @param int    $call_id The session's post ID.
	 * @param string $record  The first kept attendee's record.
	 * @return int|WP_Error The post ID, or why not.
	 */
	private static function insert_group_note( $note, $count, $when, $call_id, $record ) {
		$post_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => self::POST_TYPE,
					'post_status'  => 'private',
					'post_author'  => get_current_user_id(),
					'post_content' => '',
					'post_title'   => self::group_note_title( $count, $when ),
				)
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		update_post_meta( (int) $post_id, self::META_SESSION, (int) $call_id );
		update_post_meta( (int) $post_id, self::META_AUDIENCE, self::AUDIENCE_MENTOR );

		if ( false === add_post_meta( (int) $post_id, self::META_STUDENT, $record ) ) {
			return self::unsaved( $post_id );
		}

		$words = wp_update_post(
			wp_slash(
				array(
					'ID'           => (int) $post_id,
					'post_content' => $note,
				)
			),
			true
		);

		if ( is_wp_error( $words ) || ! $words ) {
			return self::unsaved( $post_id );
		}

		return (int) $post_id;
	}

	/**
	 * A note's post whose student row, source or words were refused: deleted, so nothing half written is left, and the
	 * failure its writer answers.
	 *
	 * @param int $post_id The note's post ID.
	 * @return WP_Error
	 */
	private static function unsaved( $post_id ): WP_Error {
		wp_delete_post( (int) $post_id, true );

		return new WP_Error( 'wpcpm_note_unsaved' );
	}

	/**
	 * A group note's title.
	 *
	 * @param int    $count The number of students the note is written for.
	 * @param string $when  The date and time.
	 * @return string
	 */
	private static function group_note_title( $count, $when ) {
		return sprintf(
			/* translators: 1: number of students, 2: date and time. */
			__( 'Group session note, %1$s students - %2$s', 'wpcredits-program-manager' ),
			number_format_i18n( $count ),
			$when
		);
	}

	/**
	 * Whether the writer is the mentor whose session a student was on.
	 *
	 * The attendee rows were written when the student joined this mentor's own session, so the
	 * mentor may note everybody on it, a student moved to another mentor since then included
	 * (SESSIONS-7). Only a mentor, on their own session, and only a record that is one.
	 *
	 * @param int    $call_id Session post ID.
	 * @param string $record  The student's enrollment key: a Students record ID, or the site's own.
	 * @return bool
	 */
	private static function attended( $call_id, $record ) {
		$user = WPCPM_Roles::resolve_user( null );

		if ( ! $user instanceof WP_User || ! WPCPM_Roles::user_has_role( $user, WPCPM_Roles::ROLE_MENTOR ) || ! WPCPM_People_Keys::is_enrollment_key( trim( (string) $record ) ) ) {
			return false;
		}

		if ( (int) get_post_meta( (int) $call_id, WPCPM_Mentor_Calls::META_MENTOR, true ) !== (int) $user->ID ) {
			return false;
		}

		return in_array( (string) $record, WPCPM_Mentor_Calls::attendee_records( (int) $call_id ), true );
	}

	/**
	 * Delete a note.
	 *
	 * Only its author, or a program manager, may remove one - a mentor should not
	 * be able to erase a colleague's record of a call.
	 */
	public static function handle_delete() {
		$note_id = isset( $_POST['note_id'] ) ? absint( wp_unslash( $_POST['note_id'] ) ) : 0;

		check_admin_referer( self::ACTION_DELETE . '_' . $note_id );

		$note = $note_id ? get_post( $note_id ) : null;

		if ( ! $note instanceof WP_Post || self::POST_TYPE !== $note->post_type ) {
			wp_die( esc_html__( 'That note does not exist.', 'wpcredits-program-manager' ), 404 );
		}

		$student = (string) get_post_meta( $note->ID, self::META_STUDENT, true );

		// The mentor page deletes the mentor page's notes. A school's note about the same
		// student, a row an older install may still hold, is the same post type with the same
		// key, so a note ID posted here could be one of theirs; the note's own audience says
		// whose it is, and nothing deletes theirs from here.
		if ( self::AUDIENCE_MENTOR !== self::audience_of( $note ) || ! self::user_can_access( $student ) ) {
			wp_die( esc_html__( 'You cannot change notes for that student.', 'wpcredits-program-manager' ), 403 );
		}

		$is_author = ( get_current_user_id() === (int) $note->post_author );

		// A Need help? note is about the student, written for them: the mentor reads it and does not
		// remove it, and its author is the student, who has no business here. Administrators alone delete one.
		if ( self::is_need_help( $note ) && ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You cannot change notes for that student.', 'wpcredits-program-manager' ), 403 );
		}

		if ( ! $is_author && ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You can only delete your own notes.', 'wpcredits-program-manager' ), 403 );
		}

		wp_delete_post( $note->ID, true );

		self::redirect_back( $student, 'deleted' );
	}

	/**
	 * Return to the mentor page, focused on the student that was just edited.
	 *
	 * The destination is rebuilt here rather than taken from the request, so the
	 * form cannot be used to bounce anyone somewhere else.
	 *
	 * @param string $student Airtable record ID of the student.
	 * @param string $status  Outcome flag.
	 */
	private static function redirect_back( $student, $status ) {
		$page = WPCPM_Mentors_Dashboard::page_url();

		if ( '' === $page ) {
			$page = home_url( '/' );
		}

		WPCPM_Flash::set( 'note', $status );

		// `wpcpm_student` stays in the URL: it is view state, not a message. It says which
		// card to open, and that *should* survive a reload.
		$args = array( 'wpcpm_student' => $student );

		// Keep a program manager on the mentor they were inspecting. The nonce for this
		// request was verified by the handler that called us.
		if ( current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			$mentor = WPCPM_Request::posted_id( 'mentor' );

			if ( $mentor ) {
				$args['wpcpm_mentor'] = $mentor;
			}
		}

		$url = WPCPM_Mentors_Dashboard::view_card_url( 'student', 0, self::anchor( $student ), $args );

		wp_safe_redirect( '' !== $url ? $url : add_query_arg( $args, $page ) . '#' . self::anchor( $student ) );
		exit;
	}

	/**
	 * The page anchor for a student, so a save returns to the right card.
	 *
	 * @param string $student Airtable record ID of the student.
	 * @return string
	 */
	public static function anchor( $student ) {
		return 'wpcpm-student-' . sanitize_html_class( $student );
	}

	/**
	 * Which student the request is focused on, if any.
	 *
	 * A fragment never reaches the server, so the record ID travels as a query
	 * argument too - that is what lets the right card be rendered already open
	 * after a note is saved, with no JavaScript involved.
	 *
	 * @return string The student's enrollment key (a Students record ID, or the site's own), or an empty string.
	 */
	public static function focused_student() {
		$student = WPCPM_Request::text( 'wpcpm_student' );

		return WPCPM_People_Keys::is_enrollment_key( trim( (string) $student ) ) ? $student : '';
	}

	/**
	 * Whether the notes box is drawn on the shared parts (the Report Cards' surface while on).
	 *
	 * @return bool
	 */
	private static function parts(): bool {
		return class_exists( 'WPCPM_UI', false )
			&& WPCPM_UI::on()
			&& 'report-cards' === WPCPM_UI::surface();
	}

	/**
	 * Render the notes history and the add-note form for one student.
	 *
	 * The mentor's notes, and only ever the mentor's: the audience is named here rather
	 * than taken from anything the caller passes, so the school's notes about this same
	 * student cannot reach this page however it is called.
	 *
	 * @param string $student_record Airtable record ID.
	 * @param string $student_name   Student's name, stored with any new note.
	 * @param int    $mentor_id      Mentor whose page is being viewed.
	 * @param string $before         Markup already escaped by its maker, printed first inside the container: the
	 *                               questions sent from Need help?, which the theme's grid can only place inside
	 *                               this block. It carries none of the classes the card's script reads.
	 */
	public static function render( $student_record, $student_name, $mentor_id = 0, $before = '' ) {
		if ( ! self::user_can_access( $student_record ) ) {
			return;
		}

		// The mentor's notes and, apart from them, the ones Need help? wrote. The heading's count and the
		// list the card's script reads are the mentor's alone.
		$all       = self::get_notes( $student_record, self::AUDIENCE_MENTOR, true );
		$notes     = array();
		$need_help = array();

		foreach ( $all as $one ) {
			if ( self::is_mentors( $one ) ) {
				$notes[] = $one;
			} else {
				$need_help[] = $one;
			}
		}

		$focused = ( self::focused_student() === $student_record );
		$status  = $focused ? sanitize_key( (string) WPCPM_Flash::take( 'note' ) ) : '';

		echo '<section class="wpcpm-notes">';

		echo $before; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it is built.

		if ( self::parts() ) {
			$count   = ' <span class="wpcpm-notes__count">' . esc_html( number_format_i18n( count( $notes ) ) ) . '</span>';
			$heading = str_replace( '</h4>', $count . '</h4>', WPCPM_UI::heading( __( 'Notes', 'wpcredits-program-manager' ), 'h4' ) );
			echo $heading; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::heading() and esc_html().
		} else {
			printf(
				'<h4 class="wpcpm-notes__title">%1$s <span class="wpcpm-notes__count">%2$s</span></h4>',
				esc_html__( 'Notes', 'wpcredits-program-manager' ),
				esc_html( number_format_i18n( count( $notes ) ) )
			);
		}

		$messages = array(
			'saved'   => array( 'success', __( 'Note saved.', 'wpcredits-program-manager' ) ),
			'deleted' => array( 'success', __( 'Note deleted.', 'wpcredits-program-manager' ) ),
			'empty'   => array( 'error', __( 'Nothing was saved: the note was empty.', 'wpcredits-program-manager' ) ),
			'error'   => array( 'error', __( 'That note could not be saved.', 'wpcredits-program-manager' ) ),
		);

		if ( isset( $messages[ $status ] ) ) {
			echo WPCPM_Dashboard_Card::message( $messages[ $status ][0], $messages[ $status ][1], 'wpcpm-notes__message' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WPCPM_Dashboard_Card::message() escapes what it prints.
		}

		$can_add = self::can_add_note( $student_record, $mentor_id );

		if ( empty( $notes ) ) {
			echo '<p class="wpcpm-notes__empty">';
			echo esc_html(
				$can_add
					? __( 'No notes yet. Add one after your next call.', 'wpcredits-program-manager' )
					: __( 'No notes were recorded for this student.', 'wpcredits-program-manager' )
			);
			echo '</p>';
		} else {
			echo '<ol class="wpcpm-notes__list">';
			foreach ( $notes as $note ) {
				self::render_note( $note, $mentor_id );
			}
			echo '</ol>';
		}

		// In a list of their own, with none of the classes the card's script counts and reads
		// (`wpcpm-note`, `wpcpm-note__meta`): see render_need_help_note().
		if ( ! empty( $need_help ) ) {
			echo '<ol class="wpcpm-need-help-notes">';
			foreach ( $need_help as $note ) {
				self::render_need_help_note( $note, $mentor_id );
			}
			echo '</ol>';
		}

		if ( $can_add ) {
			self::render_form( $student_record, $student_name, $mentor_id );
		} elseif ( ! empty( $notes ) ) {
			// Say why the form is absent rather than just leaving a gap.
			printf(
				'<p class="wpcpm-notes__closed">%s</p>',
				esc_html__( 'Mentoring has finished, so no new notes can be added. The history above is kept for reference.', 'wpcredits-program-manager' )
			);
		}

		echo '</section>';
	}

	/**
	 * Render one note.
	 *
	 * @param WP_Post $note      Note post.
	 * @param int     $mentor_id Mentor whose page is being viewed.
	 */
	private static function render_note( WP_Post $note, $mentor_id ) {
		$author    = get_userdata( (int) $note->post_author );
		$is_author = ( get_current_user_id() === (int) $note->post_author );
		$can_purge = ( $is_author || current_user_can( WPCPM_Roles::CAP_MANAGE ) );

		echo '<li class="wpcpm-note">';

		echo '<div class="wpcpm-note__meta">';
		printf(
			'<time datetime="%1$s">%2$s</time>',
			esc_attr( get_post_time( 'c', true, $note ) ),
			esc_html( get_post_time( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), false, $note ) )
		);
		printf(
			' <span class="wpcpm-note__author">%s</span>',
			esc_html(
				$author instanceof WP_User
					? $author->display_name
					: __( 'Unknown author', 'wpcredits-program-manager' )
			)
		);
		echo '</div>';

		// Stored as plain text, so escaping then adding paragraphs is enough - no
		// markup is ever accepted from the form.
		echo '<div class="wpcpm-note__body">' . wp_kses_post( wpautop( esc_html( $note->post_content ) ) ) . '</div>';

		if ( $can_purge ) {
			printf(
				'<form class="wpcpm-note__delete" method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s">',
				esc_url( admin_url( 'admin-post.php' ) ),
				esc_attr__( 'Deleting the note', 'wpcredits-program-manager' )
			);
			wp_nonce_field( self::ACTION_DELETE . '_' . $note->ID );
			echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION_DELETE ) . '" />';
			printf( '<input type="hidden" name="note_id" value="%d" />', (int) $note->ID );
			printf( '<input type="hidden" name="mentor" value="%d" />', (int) $mentor_id );
			printf(
				'<button type="submit" class="wpcpm-note__delete-button" data-wpcpm-confirm="%1$s">%2$s</button>',
				esc_attr__( 'Delete this note? This cannot be undone.', 'wpcredits-program-manager' ),
				esc_html__( 'Delete', 'wpcredits-program-manager' )
			);
			echo '</form>';
		}

		echo '</li>';
	}

	/**
	 * Render one Need help? note.
	 *
	 * **Drawn without the card's classes.** `assets/js/triage.js` counts `.wpcpm-notes__list .wpcpm-note`
	 * and reads the first `.wpcpm-note__meta time[datetime]` of a card as the date of the last note, so
	 * a note drawn with either would reach the browser's "No recent note" and last-note date as the mentor's.
	 * This one is an `li.wpcpm-need-help-note` in an `ol.wpcpm-need-help-notes`, its date is plain text with
	 * no `datetime`, and an Administrator alone has a delete control, through the existing action.
	 *
	 * @param WP_Post $note      Note post.
	 * @param int     $mentor_id Mentor whose page is being viewed.
	 */
	private static function render_need_help_note( WP_Post $note, $mentor_id ) {
		echo '<li class="wpcpm-need-help-note">';

		echo '<div class="wpcpm-need-help-note__meta">';
		printf(
			'<span class="wpcpm-need-help-note__label">%1$s</span> <span class="wpcpm-need-help-note__date">%2$s</span>',
			esc_html__( 'Need help?', 'wpcredits-program-manager' ),
			esc_html( get_post_time( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), false, $note ) )
		);
		echo '</div>';

		echo '<div class="wpcpm-need-help-note__body">' . wp_kses_post( wpautop( esc_html( $note->post_content ) ) ) . '</div>';

		if ( current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			printf(
				'<form class="wpcpm-need-help-note__delete" method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s">',
				esc_url( admin_url( 'admin-post.php' ) ),
				esc_attr__( 'Deleting the note', 'wpcredits-program-manager' )
			);
			wp_nonce_field( self::ACTION_DELETE . '_' . $note->ID );
			echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION_DELETE ) . '" />';
			printf( '<input type="hidden" name="note_id" value="%d" />', (int) $note->ID );
			printf( '<input type="hidden" name="mentor" value="%d" />', (int) $mentor_id );
			printf(
				'<button type="submit" class="wpcpm-need-help-note__delete-button" data-wpcpm-confirm="%1$s">%2$s</button>',
				esc_attr__( 'Delete this note? This cannot be undone.', 'wpcredits-program-manager' ),
				esc_html__( 'Delete', 'wpcredits-program-manager' )
			);
			echo '</form>';
		}

		echo '</li>';
	}

	/**
	 * Who can read notes, for the hint under a box where one is written: here, and in the copy of a student's data
	 * that an Administrator exports, which holds a mentor's note about the student alone and one for a whole session
	 * (`WPCPM_People_Privacy::mentoring_items()`).
	 *
	 * @return string Plain text.
	 */
	public static function readers_line(): string {
		return __( 'Only a student\'s mentor and the Administrators can read notes here. A student who asks the program for a copy of their data gets them too.', 'wpcredits-program-manager' );
	}

	/**
	 * Render the add-note form.
	 *
	 * @param string $student_record Airtable record ID.
	 * @param string $student_name   Student's name.
	 * @param int    $mentor_id      Mentor whose page is being viewed.
	 */
	private static function render_form( $student_record, $student_name, $mentor_id ) {
		$field_id = 'wpcpm-note-' . sanitize_html_class( $student_record );
		$parts    = self::parts();

		// Guarded like every other form on the card: a double click filed the note twice
		// (1.123.58, CARD-05). `handle_add()` refuses the second copy as well.
		printf(
			'<form class="wpcpm-notes__form" method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s">',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Saving the note', 'wpcredits-program-manager' )
		);
		if ( $parts ) {
			echo WPCPM_UI::nonce( self::ACTION_ADD . '_' . $student_record ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared nonce escapes its attributes.
		} else {
			wp_nonce_field( self::ACTION_ADD . '_' . $student_record );
		}
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION_ADD ) . '" />';
		printf( '<input type="hidden" name="student" value="%s" />', esc_attr( $student_record ) );
		printf( '<input type="hidden" name="student_name" value="%s" />', esc_attr( $student_name ) );
		printf( '<input type="hidden" name="mentor" value="%d" />', (int) $mentor_id );

		if ( $parts ) {
			$field = WPCPM_UI::field(
				array(
					'id'    => $field_id,
					'name'  => 'note',
					'type'  => 'textarea',
					'label' => __( 'Add a note', 'wpcredits-program-manager' ),
					'need'  => 'required',
					'hint'  => self::readers_line(),
					'rows'  => 3,
					'attrs' => array(
						'maxlength'   => (int) self::MAX_LENGTH,
						'placeholder' => __( 'What did you discuss on this call?', 'wpcredits-program-manager' ),
					),
				)
			);
			$save  = WPCPM_UI::actions(
				array(
					WPCPM_UI::button(
						array(
							'label' => __( 'Save note', 'wpcredits-program-manager' ),
							'kind'  => 'primary',
							'type'  => 'submit',
							'side'  => 'front',
						)
					),
				)
			);

			echo $field . $save; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::field(), actions() and button().
		} else {
			printf(
				'<label class="wpcpm-notes__label" for="%1$s">%2$s</label>',
				esc_attr( $field_id ),
				esc_html__( 'Add a note', 'wpcredits-program-manager' )
			);

			printf(
				'<textarea class="wpcpm-notes__input" id="%1$s" name="note" rows="3" maxlength="%2$d" placeholder="%3$s" required></textarea>',
				esc_attr( $field_id ),
				(int) self::MAX_LENGTH,
				esc_attr__( 'What did you discuss on this call?', 'wpcredits-program-manager' )
			);

			printf(
				'<button type="submit" class="wpcpm-button">%s</button>',
				esc_html__( 'Save note', 'wpcredits-program-manager' )
			);
		}

		echo '</form>';
	}

	/**
	 * Write a note about a student, as Need help? (AI Mentor R2, 1.123.103).
	 *
	 * For the student's own account, while `WPCPM_Student_Questions::mentor_of()` lets them through: its
	 * refusal comes back unchanged. The row is a mentor-audience note with `post_author` the student, the
	 * source `need_help` and the student's record, cut at `NEED_HELP_MAX`, so it shows in the mentor's list
	 * apart from their own notes and no count reads it as theirs.
	 *
	 * Two limits answer rather than fail: the same words written for the student in the last 24 hours are
	 * `duplicate` (the earlier note's ID and time come back), and an eleventh in a UTC day is `limit`, which
	 * claims nothing. The repeat is judged first, so words that are not written spend no place of the day.
	 *
	 * The note is written under the student's enrollment's lock, the enrollment read again there: a record an
	 * erasure has marked is refused with the store's words for it (`wpcpm_enr_erasing`), one that reads erased with
	 * the store's refusal of an erased enrollment (`wpcpm_enr_erased`), and a lock held elsewhere with
	 * `wpcpm_person_locked`; each gives the day's place back and writes nothing. The note is made with no words and
	 * its source and the student's record are written before them, each checked: a row or the words refused is
	 * `wpcpm_note_unsaved`, the post deleted and the day's place given back.
	 *
	 * @param int    $student_user_id The student's account.
	 * @param string $text            The words.
	 * @return array|WP_Error `note_id`, `student_record_id`, `state` (`written`, `limit` or `duplicate`), `written_at`.
	 */
	public static function add_need_help_note( $student_user_id, $text ) {
		$who = WPCPM_Student_Questions::mentor_of( (int) $student_user_id );

		if ( is_wp_error( $who ) ) {
			return $who;
		}

		$text = trim( mb_substr( trim( sanitize_textarea_field( (string) $text ) ), 0, self::NEED_HELP_MAX ) );

		if ( mb_strlen( $text ) < 3 ) {
			return new WP_Error( 'wpcpm_note_short', __( 'Nothing was saved: the note was too short.', 'wpcredits-program-manager' ) );
		}

		$student = $who['student'];
		$record  = (string) $who['student_record'];
		$answer  = array(
			'note_id'           => 0,
			'student_record_id' => $record,
			'state'             => 'written',
			'written_at'        => 0,
		);

		$earlier = self::need_help_repeat_of( (int) $student->ID, $text );

		if ( $earlier instanceof WP_Post ) {
			$answer['note_id']    = (int) $earlier->ID;
			$answer['state']      = 'duplicate';
			$answer['written_at'] = (int) get_post_time( 'U', true, $earlier );

			return $answer;
		}

		$key = WPCPM_Ceiling::key( 'need_help_day_' . (int) $student->ID );

		if ( ! WPCPM_Ceiling::claim( $key, self::NEED_HELP_PER_DAY, DAY_IN_SECONDS ) ) {
			$answer['state'] = 'limit';

			return $answer;
		}

		$now = time();

		// Written under the student's record's lock, from a fresh read: a record being erased, or erased, takes no
		// note, and the refusal (`wpcpm_enr_erasing`, `wpcpm_enr_erased`, or `wpcpm_person_locked` while the lock is
		// held elsewhere) is the answer, the day's place given back.
		$post_id = self::under_record(
			$record,
			static function () use ( $student, $text, $record ) {
				// The post is made with no words, under a title that names nobody, and the rows an erasure finds it by
				// are written next, each checked: the source first, so a request stopped before the student's row leaves
				// an empty post no count reads as the mentor's own, then the student's record. A row refused is a
				// failure, the post deleted. Only then are the words written.
				$post_id = wp_insert_post(
					wp_slash(
						array(
							'post_type'    => self::POST_TYPE,
							'post_status'  => 'private',
							'post_author'  => (int) $student->ID,
							'post_content' => '',
							'post_title'   => sprintf(
								/* translators: %s: date and time. */
								__( 'Need help? note - %s', 'wpcredits-program-manager' ),
								wp_date( 'Y-m-d H:i' )
							),
						)
					),
					true
				);

				if ( is_wp_error( $post_id ) ) {
					return $post_id;
				}

				if ( false === update_post_meta( $post_id, self::META_SOURCE, self::SOURCE_NEED_HELP ) ) {
					return self::unsaved( $post_id );
				}

				if ( false === update_post_meta( $post_id, self::META_STUDENT, $record ) ) {
					return self::unsaved( $post_id );
				}

				$words = wp_update_post(
					wp_slash(
						array(
							'ID'           => $post_id,
							'post_content' => $text,
						)
					),
					true
				);

				if ( is_wp_error( $words ) || ! $words ) {
					return self::unsaved( $post_id );
				}

				update_post_meta( $post_id, self::META_AUDIENCE, self::AUDIENCE_MENTOR );

				if ( '' !== (string) $student->display_name ) {
					update_post_meta( $post_id, self::META_STUDENT_NAME, wp_slash( (string) $student->display_name ) );
				}

				return (int) $post_id;
			}
		);

		if ( is_wp_error( $post_id ) ) {
			WPCPM_Ceiling::release( $key, DAY_IN_SECONDS );

			return $post_id;
		}

		$answer['note_id']    = (int) $post_id;
		$answer['written_at'] = $now;

		return $answer;
	}

	/**
	 * The Need help? note written for this student in the last `DAY_IN_SECONDS` with these very words, or null.
	 *
	 * Narrowed by author and source in the query and judged here as well, by the note's own time and by
	 * `WPCPM_Typed_Text::same_lines()` (kses may have stored an `&` as `&amp;`, and a break may be CR LF).
	 *
	 * @param int    $student_user_id The student's account, the notes' author.
	 * @param string $text            The words, as they would be saved.
	 * @return WP_Post|null
	 */
	private static function need_help_repeat_of( int $student_user_id, string $text ) {
		$since = time() - DAY_IN_SECONDS;
		$posts = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => 'private',
				'author'           => $student_user_id,
				'numberposts'      => 50,
				'orderby'          => 'date',
				'order'            => 'DESC',
				'suppress_filters' => false,
				'date_query'       => array(
					array(
						'column'    => 'post_date_gmt',
						'after'     => gmdate( 'Y-m-d H:i:s', $since ),
						'inclusive' => true,
					),
				),
				'meta_query'       => array(
					array(
						'key'   => self::META_SOURCE,
						'value' => self::SOURCE_NEED_HELP,
					),
				),
			)
		);

		foreach ( $posts as $post ) {
			if ( ! $post instanceof WP_Post || (int) $post->post_author !== $student_user_id || (int) get_post_time( 'U', true, $post ) < $since ) {
				continue;
			}

			if ( WPCPM_Typed_Text::same_lines( $text, (string) $post->post_content ) ) {
				return $post;
			}
		}

		return null;
	}

	/**
	 * Delete every note. Called on uninstall.
	 */
	public static function delete_all() {
		$notes = get_posts(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);

		foreach ( $notes as $note_id ) {
			wp_delete_post( $note_id, true );
		}
	}
}
