<?php
/**
 * Institutions module - the track a school's representative chooses for a student who waits for a decision.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One field on the school's Students view, its save, and whose choice a waiting student's track is.
 *
 * A school offers several tracks, so the site never picks one by itself (owner, 31 December 2026): the student says in
 * the registration form what they would like, the school's representative or an Administrator chooses, and an
 * Administrator decides. The choice stands in the record's own `track` while the student waits, so **Enroll** starts
 * from it.
 *
 * - **Who and when**: the people who may correct the student's details (`ACT_EDIT_STUDENT`), and only while the
 *   student waits for a decision. The state is compared again under the person's lock (`WPCPM_Enrollments::patch()`),
 *   so a press that arrives after an Administrator decided changes nothing.
 * - **What is written**: the track alone, with the history row every change of the record has, and one row in the
 *   school's own history. The state stays and nobody is emailed.
 * - **Whose choice** is read from the record's history (`chooser()`), and never guessed from a track being there: a
 *   registration writes what the student asked for into the same `track`. The newest row that set the track counts, so
 *   a choice stops counting the moment somebody else changes it.
 */
final class WPCPM_Institution_Student_Track {

	/** The admin-post action, and the start of its nonce. */
	const ACTION = 'wpcpm_institution_student_track';

	/** The flash channel of the last save's outcome. */
	const FLASH = 'institution_student_track';

	/** The id of the outcome's line, where a save lands. */
	const OUTCOME_ID = 'wpcpm-track-outcome';

	/** Who chose: the school's own people. */
	const BY_SCHOOL = 'school';

	/** Who chose: an Administrator. */
	const BY_ADMINISTRATOR = 'administrator';

	/** Who chose: the student, in the registration form. */
	const BY_STUDENT = 'student';

	/** How many of the record's newest history rows are read to find a choice. A student who waits has a handful. */
	private const ROWS = 50;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle_save' ) );
	}

	/*
	 * Whose choice it is
	 * --------------------------------------------------------------------
	 */

	/**
	 * What a page says about a waiting student's track: the track that stands in the box, and whose it is.
	 *
	 * The box holds the school's or an Administrator's choice, else what the student asked for, else nothing. A track
	 * the site no longer runs, and one nobody is on record for, is named in the sentences and never put in the box. Of a
	 * student who no longer waits the answer is the record's track and no sentence.
	 *
	 * @param array $record An enrollment as `WPCPM_Enrollments::get()` gives it.
	 * @return array{box: string, chose: string, asked: string} The track's key for the box, and the sentences about the
	 *                                                          choice and about the student's wish, each '' for none.
	 */
	public static function said( array $record ): array {
		$track = self::text( $record['track'] ?? '' );
		$out   = array(
			'box'   => $track,
			'chose' => '',
			'asked' => '',
		);

		if ( ! self::waits( $record ) ) {
			return $out;
		}

		$live  = self::live();
		$by    = self::chooser( $record );
		$asked = self::asked( $record );
		$wish  = self::BY_STUDENT === $by ? $track : self::key_of( $asked );
		$gone  = __( 'That track is no longer on the site.', 'wpcredits-program-manager' );

		if ( self::BY_SCHOOL === $by ) {
			/* translators: %s: a track's name. */
			$out['chose'] = sprintf( __( 'The school chose: %s.', 'wpcredits-program-manager' ), self::name( $track ) );
		} elseif ( self::BY_ADMINISTRATOR === $by ) {
			/* translators: %s: a track's name. */
			$out['chose'] = sprintf( __( 'An Administrator chose: %s.', 'wpcredits-program-manager' ), self::name( $track ) );
		} elseif ( '' === $by && '' !== $track ) {
			/* translators: %s: a track's name. */
			$out['chose'] = sprintf( __( 'The record names %s, but not who chose it.', 'wpcredits-program-manager' ), self::name( $track ) );
		}

		if ( '' !== $out['chose'] && ! isset( $live[ $track ] ) ) {
			$out['chose'] .= ' ' . $gone;
		}

		if ( WPCPM_Institution_Tracks::NOT_SURE_TEXT === $asked ) {
			$out['asked'] = __( 'The student is not sure yet.', 'wpcredits-program-manager' );
		} elseif ( '' !== $asked || '' !== $wish ) {
			/* translators: %s: the track the student asked for in the registration form. */
			$out['asked'] = sprintf( __( 'The student asked for: %s.', 'wpcredits-program-manager' ), isset( $live[ $wish ] ) || '' === $asked ? self::name( $wish ) : $asked );

			// Of an answer the site has the name alone: a track that was renamed may still be there under its new one.
			if ( ! isset( $live[ $wish ] ) ) {
				$out['asked'] .= ' ' . ( '' === $asked || '' !== self::key_of( $asked ) ? $gone : __( 'No track has that name now.', 'wpcredits-program-manager' ) );
			}
		}

		$box        = in_array( $by, array( self::BY_SCHOOL, self::BY_ADMINISTRATOR ), true ) ? $track : $wish;
		$out['box'] = isset( $live[ $box ] ) ? $box : '';

		return $out;
	}

	/**
	 * Who chose the track the record holds while the student waits.
	 *
	 * Read from the record's history (`set_by()`). On a record brought over from the old ones the history does not say:
	 * its track is the student's when their answer names it, and else nobody's on record.
	 *
	 * @param array $record An enrollment as `WPCPM_Enrollments::get()` gives it.
	 * @return string One of the BY_* words; '' for no track, for a student who no longer waits, and when nobody is on
	 *                record for it.
	 */
	public static function chooser( array $record ): string {
		$track = self::text( $record['track'] ?? '' );

		if ( '' === $track || ! self::waits( $record ) ) {
			return '';
		}

		$by = self::set_by( $record, 'track', $track );

		if ( '' !== $by ) {
			return $by;
		}

		$asked = self::asked( $record );

		if ( '' === $asked || WPCPM_Institution_Tracks::NOT_SURE_TEXT === $asked ) {
			return '';
		}

		$named = isset( self::live()[ $track ] ) ? self::key_of( $asked ) === $track : self::names_kept( $asked, $track );

		return $named ? self::BY_STUDENT : '';
	}

	/**
	 * Whether a text names a track that is not on the live site, by the name or the status the Track Builder keeps for it.
	 *
	 * @param string $words The student's answer.
	 * @param string $key   The track's key.
	 * @return bool
	 */
	private static function names_kept( string $words, string $key ): bool {
		foreach ( class_exists( 'WPCPM_Track_Store' ) ? WPCPM_Track_Store::all_ids() : array() as $post_id ) {
			$track = WPCPM_Track_Store::get( $post_id );

			if ( is_array( $track ) && self::text( $track['key'] ?? '' ) === $key ) {
				return in_array( $words, array( self::text( $track['label'] ?? '' ), self::text( $track['status'] ?? '' ) ), true );
			}
		}

		return false;
	}

	/**
	 * What a list says of a waiting student's track, in a few words: "Track: X" once the school or an Administrator chose
	 * it, "Asked for: X" while it is only the student's wish, "No track yet" for none. The one place these words are, so
	 * that a wish reads the same on every page.
	 *
	 * @param array $record An enrollment, whole; from `with_history()` or `of_list()` where there are several.
	 * @param bool  $bare   Whether the place says Track already, so that a choice is its plain name.
	 * @return string Plain text; '' for a student who no longer waits.
	 */
	public static function line( array $record, bool $bare = false ): string {
		return self::waits( $record ) ? self::line_of( $record, self::said( $record ), $bare ) : '';
	}

	/**
	 * The words of `line()`, for a caller who has read what is said of the track.
	 *
	 * @param array $record The enrollment of a student who waits.
	 * @param array $said   What `said()` says of it.
	 * @param bool  $bare   See `line()`.
	 * @return string
	 */
	private static function line_of( array $record, array $said, bool $bare = false ): string {
		if ( '' === $said['box'] ) {
			return __( 'No track yet', 'wpcredits-program-manager' );
		}

		$name = self::name( $said['box'] );

		if ( '' !== $said['chose'] && self::text( $record['track'] ) === $said['box'] ) {
			/* translators: %s: a track's name. */
			return $bare ? $name : sprintf( __( 'Track: %s', 'wpcredits-program-manager' ), $name );
		}

		/* translators: %s: the track a student asked for in the registration form. */
		return sprintf( __( 'Asked for: %s', 'wpcredits-program-manager' ), $name );
	}

	/**
	 * Enrollments with the history of each student who waits on them, under `history`, read at once: `said()` would
	 * otherwise read it once for each row of a list. For drawing alone, never for a save, which reads the history anew.
	 *
	 * @param array[] $records Enrollments, whole, under any keys.
	 * @return array[] The same, under the same keys.
	 */
	public static function with_history( array $records ): array {
		$waiting = array_filter( $records, array( __CLASS__, 'waits' ) );
		$entries = WPCPM_Institution_Audit::entries_for_enrollments( array_column( $waiting, 'key' ) );

		foreach ( array_keys( $waiting ) as $i ) {
			$records[ $i ]['history'] = $entries[ $records[ $i ]['key'] ] ?? array();
		}

		return $records;
	}

	/**
	 * `with_history()` for a list whose rows hold less than an enrollment: the enrollments of some posts, whole, their
	 * posts and meta read at once too.
	 *
	 * @param int[] $posts Post IDs; 0 is none.
	 * @return array[] By the enrollment's key; a post that is none has none.
	 */
	public static function of_list( array $posts ): array {
		$posts = array_values( array_filter( array_map( 'intval', $posts ) ) );

		if ( array() === $posts ) {
			return array();
		}

		_prime_post_caches( $posts, false, true );

		return self::with_history( array_column( array_filter( array_map( array( 'WPCPM_Enrollments', 'get' ), $posts ) ), null, 'key' ) );
	}

	/**
	 * The line under **Start date** while a student waits, when the day on record is before today on the site's clock:
	 * whose day it is, and that it has passed. Where the history does not say who set it, it is the day of the student's
	 * own registration.
	 *
	 * @param array $record An enrollment as `WPCPM_Enrollments::get()` gives it.
	 * @return string The line, '' for a day that has not passed, for none, and once the student is decided on.
	 */
	public static function start_line( array $record ): string {
		$start = self::text( $record['start'] ?? '' );
		$day   = WPCPM_Dates::day( $start );

		if ( '' === $day || ! self::waits( $record ) || substr( $start, 0, 10 ) >= wp_date( 'Y-m-d' ) ) {
			return '';
		}

		switch ( self::set_by( $record, 'start', $start ) ) {
			case self::BY_SCHOOL:
				/* translators: %s: a day, in the site's date format. */
				return sprintf( __( 'The school asked for %s. That day has passed.', 'wpcredits-program-manager' ), $day );
			case self::BY_ADMINISTRATOR:
				/* translators: %s: a day, in the site's date format. */
				return sprintf( __( 'An Administrator set %s. That day has passed.', 'wpcredits-program-manager' ), $day );
			default:
				/* translators: %s: a day, in the site's date format. */
				return sprintf( __( 'The student asked for %s. That day has passed.', 'wpcredits-program-manager' ), $day );
		}
	}

	/**
	 * Who set a field to the value it has, by the record's history: the newest row that changed the field, or the row
	 * that made the record when nothing changed it since. A record brought over from the old ones has neither: it is the
	 * school's when the school had enrolled the student from its own list, which its import key says. A track chosen by
	 * the school the student was at before they were moved is not this school's choice.
	 *
	 * @param array  $record An enrollment as `WPCPM_Enrollments::get()` gives it, or as `with_history()` does.
	 * @param string $field  A field whose values the history keeps.
	 * @param string $value  The value the record holds.
	 * @return string One of the BY_* words, '' when the history does not say.
	 */
	private static function set_by( array $record, string $field, string $value ): string {
		$moved = false;
		$by    = '' !== self::answer( $record, 'student_import_key' ) ? self::BY_SCHOOL : '';

		foreach ( $record['history'] ?? WPCPM_Institution_Audit::entries_for_enrollment( $record['key'], self::ROWS ) as $entry ) {
			$data   = isset( $entry['data'] ) && is_array( $entry['data'] ) ? $entry['data'] : array();
			$ground = $entry['ground'] ?? '';

			if ( isset( $data[ $field ] ) && is_array( $data[ $field ] ) && array_key_exists( 'to', $data[ $field ] ) ) {
				if ( self::text( $data[ $field ]['to'] ) !== $value ) {
					return '';
				}

				$by = self::by_ground( $ground );

				break;
			}

			// What a registration makes holds the student's own answers; a school's or an Administrator's holds theirs. The row
			// of a record brought over says nothing of who chose.
			if ( isset( $data['made'] ) && 'switch' !== $data['made'] ) {
				$by = 'registration' === $data['made'] ? self::BY_STUDENT : self::by_ground( $ground );

				break;
			}

			$moved = $moved || isset( $data['institution'] );
		}

		return $moved && 'track' === $field && self::BY_SCHOOL === $by ? '' : $by;
	}

	/**
	 * Who acts on a ground of the log, as this page says it.
	 *
	 * @param mixed $ground One of the log's grounds.
	 * @return string One of the BY_* words; '' for the site itself.
	 */
	private static function by_ground( $ground ): string {
		$who = array(
			WPCPM_Institution_Audit::GROUND_MEMBER  => self::BY_SCHOOL,
			WPCPM_Institution_Audit::GROUND_TUTOR   => self::BY_SCHOOL,
			WPCPM_Institution_Audit::GROUND_MANAGER => self::BY_ADMINISTRATOR,
		);

		return is_string( $ground ) && isset( $who[ $ground ] ) ? $who[ $ground ] : '';
	}

	/**
	 * The track a student asked for when they registered, in the reader's words: the track's name today, "Not sure yet",
	 * or, for a track that is no longer on the site, the answer as it was given.
	 *
	 * @param array $record The enrollment.
	 * @return string '' when the registration says nothing of a track.
	 */
	public static function wish( array $record ): string {
		$asked = self::asked( $record );
		$key   = self::key_of( $asked );

		if ( WPCPM_Institution_Tracks::NOT_SURE_TEXT === $asked ) {
			return __( 'Not sure yet', 'wpcredits-program-manager' );
		}

		return '' !== $key ? self::name( $key ) : $asked;
	}

	/**
	 * What the student answered to the form's question about a track, as the record keeps it; '' for none.
	 *
	 * @param array $record An enrollment.
	 * @return string A track's name, "Not sure yet", or ''.
	 */
	private static function asked( array $record ): string {
		return self::answer( $record, 'student_requested_track' );
	}

	/**
	 * What the record's registration keeps under one of its columns; '' for none.
	 *
	 * @param array  $record An enrollment.
	 * @param string $field  A key of `WPCPM_Mentors_Sync::fields()`.
	 * @return string
	 */
	private static function answer( array $record, string $field ): string {
		$answers = isset( $record['registration'] ) && is_array( $record['registration'] ) ? $record['registration'] : array();

		return self::text( $answers[ WPCPM_Mentors_Sync::fields()[ $field ] ] ?? '' );
	}

	/**
	 * The key of the live track a text names, by its name or by its status, as older answers have it; '' for none.
	 *
	 * @param string $words A track's name or status.
	 * @return string
	 */
	private static function key_of( string $words ): string {
		if ( '' === $words ) {
			return '';
		}

		foreach ( self::live() as $key => $track ) {
			if ( $words === $track['name'] || $words === $track['status'] ) {
				return (string) $key;
			}
		}

		return '';
	}

	/**
	 * A track's name, or its key when the site does not run it.
	 *
	 * @param string $key A track's key.
	 * @return string
	 */
	private static function name( string $key ): string {
		$live = self::live();

		return isset( $live[ $key ] ) ? $live[ $key ]['name'] : $key;
	}

	/**
	 * The live tracks by their key.
	 *
	 * @return array<string, array{status: string, name: string}>
	 */
	private static function live(): array {
		$labels = WPCPM_Program::labels();
		$out    = array();

		foreach ( WPCPM_Tracks::live() as $status => $track ) {
			$name = self::text( $labels[ $status ] ?? '' );

			$out[ self::text( $track['key'] ) ] = array(
				'status' => (string) $status,
				'name'   => '' !== $name ? $name : self::text( $track['label'] ?? '' ),
			);
		}

		return $out;
	}

	/**
	 * The tracks a school may choose, by key: the list **Enroll students** offers it.
	 *
	 * @return array<string, string> Track key => name.
	 */
	private static function choices(): array {
		$offered = WPCPM_Institutions::offered_programs();
		$out     = array();

		foreach ( self::live() as $key => $track ) {
			if ( isset( $offered[ $track['status'] ] ) ) {
				$out[ (string) $key ] = $track['name'];
			}
		}

		return $out;
	}

	/**
	 * Whether the student waits for a decision.
	 *
	 * @param array $record An enrollment.
	 * @return bool
	 */
	private static function waits( array $record ): bool {
		return WPCPM_Enrollment_States::REGISTERED === ( $record['state'] ?? '' );
	}

	/**
	 * A value of the record as trimmed text; '' for anything but text and a number.
	 *
	 * @param mixed $value The value.
	 * @return string
	 */
	private static function text( $value ): string {
		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}

	/*
	 * The field
	 * --------------------------------------------------------------------
	 */

	/**
	 * The field and its button, for a student of the reader's school who waits for a decision; '' for everybody else.
	 *
	 * Asked of the roster without counting a refusal: a list draws this for each of its students.
	 *
	 * @param mixed $key An enrollment's key.
	 * @return string Escaped markup.
	 */
	public static function form( $key ): string {
		$record = self::readable( $key );

		return null === $record || ! self::waits( $record ) ? '' : self::draw( $record, self::said( $record ) );
	}

	/**
	 * What a list says of one student who waits: a short line for the closed row, so that nobody opens each row to see
	 * who has no track, and the field for the open one. The history is read once for both.
	 *
	 * @param mixed $key The enrollment's key.
	 * @return array{line: string, form: string} The line in plain text and the form's markup, each '' where the reader is
	 *                                           drawn no form.
	 */
	public static function row( $key ): array {
		$out    = array(
			'line' => '',
			'form' => '',
		);
		$record = self::readable( $key );

		if ( null === $record || ! self::waits( $record ) ) {
			return $out;
		}

		$said        = self::said( $record );
		$out['form'] = self::draw( $record, $said );

		if ( '' === $out['form'] ) {
			return $out;
		}

		$out['line'] = self::line_of( $record, $said );

		return $out;
	}

	/**
	 * The field itself, for a student who waits and a reader who may choose.
	 *
	 * @param array $record The enrollment.
	 * @param array $said   What `said()` says of it.
	 * @return string '' while no track is on the live site.
	 */
	private static function draw( array $record, array $said ): string {
		$choices = self::choices();

		if ( array() === $choices ) {
			return '';
		}

		return sprintf(
			'<form method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s">',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Saving...', 'wpcredits-program-manager' )
		)
			. WPCPM_UI::nonce( self::ACTION . '_' . $record['key'] )
			. sprintf( '<input type="hidden" name="action" value="%s" />', esc_attr( self::ACTION ) )
			. sprintf( '<input type="hidden" name="record" value="%s" />', esc_attr( $record['key'] ) )
			// The track the page was drawn with, so that a choice made since is not written over unseen.
			. sprintf( '<input type="hidden" name="was" value="%s" />', esc_attr( self::text( $record['track'] ) ) )
			. WPCPM_UI::intro( __( 'An Administrator decides about this student. Until then you can choose the track here, and change it.', 'wpcredits-program-manager' ) )
			. WPCPM_UI::field(
				array(
					// A list draws one form for each student who waits, so the id carries the student's key.
					'id'      => 'wpcpm-track-' . $record['key'],
					'name'    => 'track',
					'label'   => __( 'Track', 'wpcredits-program-manager' ),
					'type'    => 'select',
					'need'    => 'required',
					'options' => array( '' => __( 'Choose a track', 'wpcredits-program-manager' ) ) + $choices,
					'value'   => isset( $choices[ $said['box'] ] ) ? $said['box'] : '',
					'hint'    => trim( $said['chose'] . ' ' . $said['asked'] ),
				)
			)
			. WPCPM_UI::actions(
				array(
					WPCPM_UI::button(
						array(
							'label' => __( 'Save the track', 'wpcredits-program-manager' ),
							'side'  => 'front',
						)
					),
				)
			)
			. '</form>';
	}

	/**
	 * An enrollment the reader may correct, whole; null for any other.
	 *
	 * @param mixed $key An enrollment's key.
	 * @return array|null As `WPCPM_Enrollments::get()` gives it.
	 */
	private static function readable( $key ): ?array {
		$key = self::text( $key );

		if ( ! self::on_site() || ! WPCPM_Institution_Roster::allows( $key, WPCPM_Institution_Policy::ACT_EDIT_STUDENT, WPCPM_Institution_Roster::TYPE_REPORT ) ) {
			return null;
		}

		$enrollment = WPCPM_Institution_Roster::enrollment_for( $key, WPCPM_Institution_Roster::TYPE_REPORT );

		return null === $enrollment ? null : WPCPM_Enrollments::get( $enrollment['post_id'] );
	}

	/**
	 * Whether somebody may choose the track of a school's students who wait: what the Students view and the Overview ask
	 * before they say so, so that neither promises a field `form()` does not draw.
	 *
	 * @param string           $school The school's Institutions record ID.
	 * @param int|WP_User|null $user   The reader; null for the current one.
	 * @return bool
	 */
	public static function may_choose( $school, $user = null ): bool {
		if ( ! self::on_site() || array() === self::choices() ) {
			return false;
		}

		$decision = WPCPM_Institution_Policy::decide( WPCPM_Institution_Policy::ACT_EDIT_STUDENT, WPCPM_Institution_Policy::subject_institution( $school ), $user );

		return ! empty( $decision['allowed'] );
	}

	/**
	 * Whether the site keeps the students' record: while it does not, there is no record to write the choice to.
	 *
	 * @return bool
	 */
	private static function on_site(): bool {
		return class_exists( 'WPCPM_People' ) && WPCPM_People::on_site();
	}

	/**
	 * What happened to the reader's last press, once; '' for none. Drawn over the list, so it is there whichever group
	 * the student is in, and also when the field is gone.
	 *
	 * @return string Escaped markup.
	 */
	public static function outcome(): string {
		$flash  = WPCPM_Flash::take( self::FLASH );
		$status = is_array( $flash ) ? self::text( $flash['status'] ?? '' ) : '';

		if ( '' === $status ) {
			return '';
		}

		// The student is named only to a reader who may see them now: one moved to another school since is not.
		$record = self::readable( $flash['record'] ?? '' );
		$name   = null === $record ? '' : self::text( $record['name'] );
		$name   = '' !== $name ? $name : __( 'this student', 'wpcredits-program-manager' );
		$said   = self::outcome_words( $status, $name, self::name( self::text( $flash['track'] ?? '' ) ) );

		return '' === $said[1] ? '' : sprintf( '<div id="%1$s">%2$s</div>', esc_attr( self::OUTCOME_ID ), WPCPM_Dashboard_Card::message( $said[0], $said[1], 'wpcpm-institution__edit-message' ) );
	}

	/**
	 * What each outcome says.
	 *
	 * @param string $status The outcome.
	 * @param string $name   The student, by name, or "this student".
	 * @param string $track  The track saved, by name.
	 * @return array{0: string, 1: string} Its tone and its words.
	 */
	private static function outcome_words( string $status, string $name, string $track ): array {
		switch ( $status ) {
			case 'saved':
				/* translators: 1: the student's name, 2: the track's name. */
				return array( 'success', sprintf( __( 'The track for %1$s is saved: %2$s. An Administrator decides, and you can change the track until then.', 'wpcredits-program-manager' ), $name, $track ) );

			case 'nothing':
				return array( 'info', __( 'Nothing changed, so nothing was saved.', 'wpcredits-program-manager' ) );

			case 'choose':
				/* translators: %s: the student's name. */
				return array( 'error', sprintf( __( 'Nothing was saved. Choose a track from the list for %s.', 'wpcredits-program-manager' ), $name ) );

			case 'decided':
				/* translators: %s: the student's name. */
				return array( 'error', sprintf( __( 'An Administrator has already decided about %s, so the track was not changed.', 'wpcredits-program-manager' ), $name ) );

			case 'changed':
				/* translators: %s: the student's name. */
				return array( 'error', sprintf( __( 'The details of %s were changed while the page was open, so nothing was saved. Check them, then choose the track again.', 'wpcredits-program-manager' ), $name ) );

			case 'refused':
				return array( 'error', WPCPM_Institution_Policy::refusal()->get_error_message() );

			case 'frozen':
				// Worded as it is drawn, in the reader's own time.
				return array( 'error', class_exists( 'WPCPM_People_Freeze' ) ? WPCPM_People_Freeze::sentence() : '' );

			default:
				/* translators: %s: the student's name. */
				return array( 'error', sprintf( __( 'The track for %s could not be saved. Try again in a moment.', 'wpcredits-program-manager' ), $name ) );
		}
	}

	/*
	 * The save
	 * --------------------------------------------------------------------
	 */

	/**
	 * Keep the track a school chose. The nonce first, keyed to the student; then the freeze; then the claim, which
	 * decides on the school the record names and counts a stranger's press; and only then what was posted.
	 */
	public static function handle_save() {
		$key = WPCPM_Request::posted_text( 'record' );

		check_admin_referer( self::ACTION . '_' . $key );

		if ( class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds() ) {
			self::bounce( 'frozen', $key );
		}

		$claim = self::on_site() ? WPCPM_Institution_Roster::claim( $key, WPCPM_Institution_Policy::ACT_EDIT_STUDENT, WPCPM_Institution_Roster::TYPE_REPORT ) : null;

		if ( ! is_array( $claim ) || empty( $claim['enrollment'] ) ) {
			self::bounce( 'refused', $key );
		}

		$enrollment = $claim['enrollment'];
		$track      = WPCPM_Request::posted_text( 'track' );

		if ( ! self::waits( $enrollment ) ) {
			self::bounce( 'decided', $key );
		}

		if ( ! isset( self::choices()[ $track ] ) ) {
			self::bounce( 'choose', $key );
		}

		self::bounce( self::save( $enrollment, $claim['decision'], $track, WPCPM_Request::posted_text( 'was' ) ), $key, $track );
	}

	/**
	 * Write the choice, under the person's lock and only on the record as the page showed it: still waiting, still at
	 * this school, still with the track the page was drawn with.
	 *
	 * @param array  $enrollment The claim's enrollment.
	 * @param array  $decision   The claim's decision: the ground the choice is made on, and the school.
	 * @param string $track      The track's key, one of `choices()`.
	 * @param string $was        The track the page was drawn with.
	 * @return string An outcome.
	 */
	private static function save( array $enrollment, array $decision, string $track, string $was ): string {
		$post_id = (int) $enrollment['post_id'];
		$ground  = (string) $decision['ground'];
		$chosen  = self::is_chosen( (array) WPCPM_Enrollments::get( $post_id ) );
		$made_on = array(
			'state'       => WPCPM_Enrollment_States::REGISTERED,
			'institution' => $enrollment['institution'],
			'track'       => $was,
		);

		$written = WPCPM_Enrollments::patch( $post_id, array( 'track' => $track ), get_current_user_id(), $ground, $made_on );

		// The record held this track already. Chosen by the school or an Administrator, there is nothing to do; as the
		// student's wish, or with nobody on record for it, the school's choice of it is what the history has to say.
		if ( array() === $written ) {
			$written = self::confirm( $enrollment['key'], $made_on, $ground );
		}

		if ( is_wp_error( $written ) ) {
			$now = WPCPM_Enrollments::get( $post_id );

			if ( null !== $now && ! self::waits( $now ) ) {
				return 'decided';
			}

			return 'wpcpm_enr_changed' === $written->get_error_code() ? 'changed' : 'failed';
		}

		if ( false === $written ) {
			return 'nothing';
		}

		self::log( $enrollment['key'], $decision, $chosen ? $was : '', $track );

		return 'saved';
	}

	/**
	 * Whether the school or an Administrator chose the track the record holds.
	 *
	 * @param array $record An enrollment as `WPCPM_Enrollments::get()` gives it.
	 * @return bool
	 */
	private static function is_chosen( array $record ): bool {
		return in_array( self::chooser( $record ), array( self::BY_SCHOOL, self::BY_ADMINISTRATOR ), true );
	}

	/**
	 * Say in the history that somebody chose the track the record already holds, under the same lock and on the same
	 * record a change of it would be made on.
	 *
	 * @param string $key     The enrollment's key.
	 * @param array  $made_on Field => the value the page showed.
	 * @param string $ground  The ground the choice is made on.
	 * @return int|false|WP_Error The history row, false when somebody had chosen it, or why nothing was written.
	 */
	private static function confirm( string $key, array $made_on, string $ground ) {
		return WPCPM_Enrollments::with_key(
			$key,
			static function ( $record ) use ( $made_on, $ground ) {
				foreach ( $made_on as $field => $value ) {
					if ( ! is_array( $record ) || self::text( $record[ $field ] ) !== self::text( $value ) ) {
						return new WP_Error( 'wpcpm_enr_changed' );
					}
				}

				if ( self::is_chosen( $record ) ) {
					return false;
				}

				return WPCPM_Institution_Audit::record_enrollment(
					array(
						'kind'       => WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED,
						'enrollment' => $record['key'],
						'subject'    => $record['key'],
						'actor'      => get_current_user_id(),
						'ground'     => $ground,
						'evidence'   => WPCPM_Institution_Audit::EVIDENCE_LIVE,
						'message'    => WPCPM_Language::for_the_record(
							static function () {
								return __( 'Track changed.', 'wpcredits-program-manager' );
							}
						),
						'data'       => array(
							'track' => array(
								'from' => $record['track'],
								'to'   => $record['track'],
							),
						),
					)
				);
			}
		);
	}

	/**
	 * The row in the school's own history, as a correction of a student's details has one. The record's history holds
	 * the choice already, so a row the log refuses loses nothing.
	 *
	 * @param string $key      The enrollment's key.
	 * @param array  $decision The claim's decision.
	 * @param string $before   The track chosen before, '' for none.
	 * @param string $track    The track chosen.
	 */
	private static function log( string $key, array $decision, string $before, string $track ) {
		$message = WPCPM_Language::for_the_record(
			static function () use ( $before, $track ) {
				$from = '' === $before ? __( 'empty', 'wpcredits-program-manager' ) : self::name( $before );

				/* translators: 1: field label, 2: the value before the change, 3: the value after it. */
				return sprintf( __( '%1$s: %2$s to %3$s.', 'wpcredits-program-manager' ), __( 'Track', 'wpcredits-program-manager' ), $from, self::name( $track ) );
			}
		);

		WPCPM_Institution_Audit::record(
			array(
				'kind'        => 'student_edited',
				'institution' => $decision['institution'],
				'subject'     => $key,
				'actor'       => get_current_user_id(),
				'ground'      => $decision['ground'],
				'evidence'    => WPCPM_Institution_Audit::EVIDENCE_LIVE,
				'message'     => $message,
				'data'        => array(
					'changes' => array(
						array(
							'field' => 'track',
							'from'  => $before,
							'to'    => $track,
						),
					),
				),
			)
		);
	}

	/**
	 * Keep the outcome and go back to the page the press was made on, to the line that says it. Does not return.
	 *
	 * @param string $status The outcome.
	 * @param string $key    The student's key, as posted.
	 * @param string $track  The track saved.
	 */
	private static function bounce( string $status, string $key, string $track = '' ) {
		WPCPM_Flash::set(
			self::FLASH,
			array(
				'status' => $status,
				'record' => $key,
				'track'  => $track,
			)
		);

		wp_safe_redirect( WPCPM_Request::back( WPCPM_Institutions_Dashboard::way_back( 'roster' ), home_url( '/' ) ) . '#' . self::OUTCOME_ID );
		exit;
	}
}
