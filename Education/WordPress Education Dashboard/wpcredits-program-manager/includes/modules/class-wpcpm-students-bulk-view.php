<?php
/**
 * The bar over the Students list, the page to check before several students are changed, and what came of it.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The screens of `WPCPM_Students_Bulk` (1.123.140), drawn by `WPCPM_Students_View`: the students' names, words and table for
 * `WPCPM_Bulk_Screen`, which draws the boxes, the bar and the page to check.
 */
final class WPCPM_Students_Bulk_View extends WPCPM_Bulk_Screen {

	/** The names of its arguments and fields begin with this, as the list's own do. */
	const PREFIX = 'wpcpm_students';

	/** The bar's form, and its engine. */
	const FORM   = 'wpcpm-students-bulk';
	const ENGINE = 'WPCPM_Students_Bulk';

	/** What the page to check may post. */
	const TYPED = array( 'mentor', 'start', 'welcome', 'graduates_on', 'reason', 'note', 'why' );

	/** Fourteen actions, and a set of the list fits only some: a bar with them all would be mostly gray (1.123.140). */
	const WHOLE_BAR = false;

	/** What an enrollment's key can hold; whose it is, the record says. */
	const KEY = '/^[A-Za-z0-9]{1,40}\z/';

	/**
	 * The words of the list.
	 *
	 * @return array<string, string>
	 */
	protected static function words(): array {
		return array(
			'bar'     => __( 'What you can do with several students at once', 'wpcredits-program-manager' ),
			'hint'    => __( 'Select them in the list below, then press a button. You check everything on the next page before it is done.', 'wpcredits-program-manager' ),
			'next'    => __( 'Press a button. You check everything on the next page before it is done. A gray button fits none of the students you selected.', 'wpcredits-program-manager' ),
			'nothing' => __( 'Nothing to do for the students you selected', 'wpcredits-program-manager' ),
			'table'   => __( 'The students this is for', 'wpcredits-program-manager' ),
			'gone'    => __( 'That page is out of date, so nothing was done. Select the students again.', 'wpcredits-program-manager' ),
			'off'     => __( 'Students are changed here only once the site keeps the record of students.', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * The bar's groups, in order.
	 *
	 * @return array<string, string>
	 */
	protected static function groups(): array {
		return array(
			WPCPM_Students_Bulk::ENROLLMENT => __( 'Enrollment', 'wpcredits-program-manager' ),
			WPCPM_Students_Bulk::EMAIL      => __( 'Email', 'wpcredits-program-manager' ),
			WPCPM_Students_Bulk::LEAVING    => __( 'Leaving', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * The list's address from the choices a form carried.
	 *
	 * @param array $from The fields posted, whose nonce the handler has checked.
	 * @return string Not escaped.
	 */
	protected static function address_from( array $from ): string {
		return WPCPM_Students_View::address_from( $from );
	}

	/**
	 * The keys of every enrollment the choices a form carried leave.
	 *
	 * @param array $from The fields posted, whose nonce the handler has checked.
	 * @return string[]
	 */
	protected static function keys_from( array $from ): array {
		return WPCPM_Students_View::keys( $from );
	}

	/**
	 * The students an action is for: who, and their state now and after it, or when they were invited.
	 *
	 * @param string  $action The action.
	 * @param array[] $rows   The enrollments, by key.
	 * @return string Escaped markup.
	 */
	protected static function table( string $action, array $rows ): string {
		$invites = WPCPM_Bulk::invites( $action );
		// One sentence for everybody is said over the list (`what()`), and a column says it only where it differs.
		$emails  = self::emails( $action, $rows );
		$emails  = count( array_unique( $emails ) ) > 1 ? $emails : array();
		$facts   = $invites ? WPCPM_Invites::facts( array_column( $rows, 'user_id' ) ) : array();
		$none    = esc_html__( 'Not recorded', 'wpcredits-program-manager' );
		$student = array(
			'key'    => 'student',
			'label'  => __( 'Student', 'wpcredits-program-manager' ),
			'kind'   => 'text',
			'header' => 'row',
		);
		$track   = array(
			'key'   => 'track',
			'label' => __( 'Track', 'wpcredits-program-manager' ),
			'kind'  => 'text',
		);
		$invited = array(
			'key'   => 'invited',
			'label' => __( 'Invitation sent', 'wpcredits-program-manager' ),
			'kind'  => 'date',
		);
		$now     = array(
			'key'   => 'now',
			'label' => __( 'Now', 'wpcredits-program-manager' ),
			'kind'  => 'short',
		);
		$after   = array(
			'key'   => 'after',
			'label' => __( 'After', 'wpcredits-program-manager' ),
			'kind'  => 'short',
		);
		$email   = array(
			'key'   => 'email',
			'label' => __( 'Email', 'wpcredits-program-manager' ),
			'kind'  => 'text',
		);
		$columns = array( $student, $track );

		if ( $invites ) {
			$columns[] = $invited;
		} elseif ( 'welcome' !== $action ) {
			array_push( $columns, $now, $after );
		}

		if ( array() !== $emails ) {
			$columns[] = $email;
		}

		$out = WPCPM_UI::table_open( $columns, array( 'label' => self::words()['table'] ) );

		foreach ( $rows as $key => $record ) {
			// The press enrolls each in the track they have now, so its name stands alone, and under it whose choice it is, as
			// the student's own page says it.
			$said = 'enroll' === $action ? WPCPM_Institution_Student_Track::said( $record ) : array();
			$row  = WPCPM_Students_View::shaped( 'enroll' === $action ? array_diff_key( $record, array( 'history' => true ) ) : $record, false );
			$name = WPCPM_UI::breakable( '' !== $row['name'] ? $row['name'] : (string) $key ) . ( '' !== $row['institution'] ? WPCPM_UI::cell_sub( $row['institution'] ) : '' );
			$out .= WPCPM_UI::row_open() . WPCPM_UI::cell( $student, $name );
			$out .= '' === $row['track'] ? WPCPM_UI::cell( $track, $none, 'empty' ) : WPCPM_UI::cell( $track, esc_html( $row['track'] ) . ( array() === $said ? '' : WPCPM_UI::cell_sub( trim( $said['chose'] . ' ' . $said['asked'] ) ) ) );

			if ( $invites ) {
				$out .= WPCPM_UI::cell( $invited, WPCPM_Invites::words( $facts[ (int) $record['user_id'] ] ) );
			} elseif ( 'welcome' !== $action ) {
				$out .= WPCPM_UI::cell( $now, self::state( (string) $record['state'] ) ) . WPCPM_UI::cell( $after, self::state( WPCPM_Enrollment_Card::after( $action, $record ) ) );
			}

			if ( array() !== $emails ) {
				$out .= WPCPM_UI::cell( $email, esc_html( $emails[ $key ] ) );
			}

			$out .= WPCPM_UI::row_close();
		}

		return $out . WPCPM_UI::table_close();
	}

	/**
	 * A state as the list shows it.
	 *
	 * @param string $state A key of `WPCPM_Enrollment_States::states()`.
	 * @return string Escaped markup.
	 */
	private static function state( string $state ): string {
		return WPCPM_UI::tag( WPCPM_Enrollment_States::words( $state ), WPCPM_Enrollment_States::tone( $state ) );
	}

	/**
	 * What an action asks, once for everybody.
	 *
	 * @param string                $action   The action.
	 * @param array<string, string> $typed    What was typed, by field.
	 * @param array<string, string> $problems What a field needs, by field.
	 * @return string Escaped markup; '' for an action that asks nothing.
	 */
	protected static function fields( string $action, array $typed, array $problems ): string {
		$field = static function ( string $name, string $label, string $type, string $value, array $more ) use ( $typed, $problems ): string {
			return WPCPM_UI::field(
				array(
					'id'      => 'wpcpm-students-check-' . $name,
					'name'    => $name,
					'label'   => $label,
					'type'    => $type,
					'value'   => $typed[ $name ] ?? $value,
					'problem' => $problems[ $name ] ?? '',
					'side'    => 'front',
				) + $more
			);
		};
		$note  = $field(
			'note',
			__( 'Note', 'wpcredits-program-manager' ),
			'textarea',
			'',
			array(
				'need' => 'optional',
				'hint' => __( 'Kept in the history of each student. It is sent to nobody.', 'wpcredits-program-manager' ),
			)
		);
		$out   = '';

		switch ( $action ) {
			case 'enroll':
				$out = $field(
					'mentor',
					__( 'Mentor', 'wpcredits-program-manager' ),
					'combo',
					'',
					array(
						'need'    => 'optional',
						'options' => array( '' => __( 'Each student\'s own, if they have one', 'wpcredits-program-manager' ) ) + array_diff_key( WPCPM_Enrollment_Card::mentors(), array( '' => true ) ),
						'hint'    => __( 'A new mentor is emailed about their students.', 'wpcredits-program-manager' ),
					)
				) . $field(
					'start',
					__( 'Start date', 'wpcredits-program-manager' ),
					'date',
					'',
					array(
						'need' => 'optional',
						'hint' => __( 'Empty keeps each student\'s own start date. A student who has none starts today.', 'wpcredits-program-manager' ),
					)
				) . WPCPM_UI::choices(
					array(
						'id'      => 'wpcpm-students-check-welcome',
						'name'    => 'welcome',
						'options' => array(
							'1' => array(
								'label' => __( 'Send the welcome email now, also to those with no mentor', 'wpcredits-program-manager' ),
								'hint'  => __( 'A student with a mentor gets their track\'s welcome email now. One with none gets it when a mentor is set, unless you tick the box.', 'wpcredits-program-manager' ),
							),
						),
						'checked' => '1' === ( $typed['welcome'] ?? '' ) ? '1' : '',
					)
				);
				break;

			case 'graduate':
				$out = $field(
					'graduates_on',
					__( 'Graduation date', 'wpcredits-program-manager' ),
					'date',
					gmdate( 'Y-m-d' ),
					array(
						'need' => 'required',
						'hint' => __( 'Today or a later day.', 'wpcredits-program-manager' ),
					)
				) . $note;
				break;

			case 'drop_out':
				$reasons = WPCPM_Enrollment_Card::reasons();
				$out     = $field(
					'reason',
					__( 'Reason', 'wpcredits-program-manager' ),
					'select',
					'',
					array(
						'need'    => 'required',
						'options' => array( '' => __( 'Choose a reason', 'wpcredits-program-manager' ) ) + array_combine( $reasons, $reasons ),
						'hint'    => WPCPM_Enrollment_Card::reason_words(),
					)
				) . $note;
				break;

			case 'not_continuing':
				$out = $note;
				break;

			case 'reopen':
				$out = $field(
					'why',
					__( 'Why', 'wpcredits-program-manager' ),
					'textarea',
					'',
					array(
						'need' => 'required',
						'hint' => __( 'Kept in the history of each student. It is sent to nobody.', 'wpcredits-program-manager' ),
					)
				);
		}

		return $out;
	}

	/**
	 * What an action does to each student, and who is emailed when that is the same for all.
	 *
	 * @param string  $action The action.
	 * @param array[] $rows   The enrollments, by key.
	 * @return string
	 */
	protected static function what( string $action, array $rows ): string {
		$emails = array_unique( self::emails( $action, $rows ) );
		$email  = count( $emails ) > 1 ? '' : (string) reset( $emails );
		$words  = array(
			'enroll'                    => __( 'Each student is enrolled in the track shown.', 'wpcredits-program-manager' ),
			'graduate'                  => __( 'They graduate on the day you choose.', 'wpcredits-program-manager' ),
			'resume'                    => __( 'Each enrollment goes on.', 'wpcredits-program-manager' ),
			'pending'                   => __( 'They wait for you to graduate them.', 'wpcredits-program-manager' ),
			'pause'                     => __( 'Each enrollment stands still until you press Resume.', 'wpcredits-program-manager' ),
			'back'                      => __( 'They go on with their track and do not wait to graduate any more.', 'wpcredits-program-manager' ),
			'reopen'                    => __( 'Each enrollment goes back to the state it had before it was closed, and the student can use the site as before.', 'wpcredits-program-manager' ),
			'welcome'                   => '',
			WPCPM_Students_Bulk::INVITE => __( 'Each student gets an email with a link to set a password. An email cannot be recalled.', 'wpcredits-program-manager' ),
			WPCPM_Students_Bulk::RESEND => __( 'Each student gets an email with a new link to set a password. The link in their earlier email stops working.', 'wpcredits-program-manager' ),
			'drop_out'                  => __( 'For students who left or stopped taking part. They are recorded as dropped out.', 'wpcredits-program-manager' ),
			'not_continuing'            => __( 'For students who will not go on for another reason. They are recorded as not continuing.', 'wpcredits-program-manager' ),
			'failed'                    => __( 'For students whose time ended with the work not finished. They are recorded as not having completed the program.', 'wpcredits-program-manager' ),
			'spam'                      => __( 'Their registrations are marked as spam.', 'wpcredits-program-manager' ),
		);

		return implode( ' ', array_filter( array( $words[ $action ] ?? '', $email ) ) );
	}

	/**
	 * The act in full: the page's title and the words on its button.
	 *
	 * @param string $action The action.
	 * @param int    $n      For how many students.
	 * @return string
	 */
	protected static function act( string $action, int $n ): string {
		switch ( $action ) {
			case 'enroll':
				/* translators: %s: how many students. */
				$words = _n( 'Enroll %s student', 'Enroll %s students', $n, 'wpcredits-program-manager' );
				break;

			case 'graduate':
				/* translators: %s: how many students. */
				$words = _n( 'Graduate %s student', 'Graduate %s students', $n, 'wpcredits-program-manager' );
				break;

			case 'resume':
				/* translators: %s: how many enrollments. */
				$words = _n( 'Resume %s enrollment', 'Resume %s enrollments', $n, 'wpcredits-program-manager' );
				break;

			case 'pending':
				/* translators: %s: how many students. */
				$words = _n( 'Mark %s student as pending graduation', 'Mark %s students as pending graduation', $n, 'wpcredits-program-manager' );
				break;

			case 'pause':
				/* translators: %s: how many enrollments. */
				$words = _n( 'Pause %s enrollment', 'Pause %s enrollments', $n, 'wpcredits-program-manager' );
				break;

			case 'back':
				/* translators: %s: how many students. */
				$words = _n( 'Send %s student back to the track', 'Send %s students back to their tracks', $n, 'wpcredits-program-manager' );
				break;

			case 'reopen':
				/* translators: %s: how many enrollments. */
				$words = _n( 'Reopen %s enrollment', 'Reopen %s enrollments', $n, 'wpcredits-program-manager' );
				break;

			case 'welcome':
				/* translators: %s: how many emails. */
				$words = _n( 'Send %s welcome email', 'Send %s welcome emails', $n, 'wpcredits-program-manager' );
				break;

			case WPCPM_Students_Bulk::INVITE:
				/* translators: %s: how many invitations. */
				$words = _n( 'Send %s invitation', 'Send %s invitations', $n, 'wpcredits-program-manager' );
				break;

			case WPCPM_Students_Bulk::RESEND:
				/* translators: %s: how many invitations. */
				$words = _n( 'Resend %s invitation', 'Resend %s invitations', $n, 'wpcredits-program-manager' );
				break;

			case 'drop_out':
				/* translators: %s: how many students. */
				$words = _n( 'Record %s student as dropped out', 'Record %s students as dropped out', $n, 'wpcredits-program-manager' );
				break;

			case 'not_continuing':
				/* translators: %s: how many students. */
				$words = _n( 'Record %s student as not continuing', 'Record %s students as not continuing', $n, 'wpcredits-program-manager' );
				break;

			case 'failed':
				/* translators: %s: how many students. */
				$words = _n( 'Record that %s student did not complete', 'Record that %s students did not complete', $n, 'wpcredits-program-manager' );
				break;

			default:
				/* translators: %s: how many registrations. */
				$words = _n( 'Mark %s registration as spam', 'Mark %s registrations as spam', $n, 'wpcredits-program-manager' );
		}

		return sprintf( $words, number_format_i18n( $n ) );
	}

	/**
	 * Who gets an email for each student; '' where the page says it elsewhere.
	 *
	 * @param string  $action The action.
	 * @param array[] $rows   The enrollments, by key.
	 * @return string[] By key.
	 */
	private static function emails( string $action, array $rows ): array {
		$out = array();

		foreach ( $rows as $key => $record ) {
			$out[ $key ] = 'enroll' === $action || WPCPM_Bulk::invites( $action ) ? '' : WPCPM_Enrollment_Card::email_words( $action, $record );
		}

		return $out;
	}

	/**
	 * What was done, with the students named, and how many of them were emailed.
	 *
	 * @param string  $action The action.
	 * @param array[] $done   What `WPCPM_Students_Bulk` answered of each.
	 * @return string[] Sentences.
	 */
	protected static function done_words( string $action, array $done ): array {
		$by    = array();
		$said  = array();
		$mails = count( array_filter( array_column( $done, 'mailed' ) ) );

		foreach ( $done as $one ) {
			$by[ $one['state'] . ' ' . $one['on'] ][] = $one;
		}

		foreach ( $by as $some ) {
			$n     = count( $some );
			$names = self::some( array_column( $some, 'name' ) );

			if ( 'welcome' === $action ) {
				/* translators: 1: how many students, 2: their names, with commas. */
				$said[] = sprintf( _n( '%1$s student got the welcome email: %2$s.', '%1$s students got the welcome email: %2$s.', $n, 'wpcredits-program-manager' ), number_format_i18n( $n ), $names );
			} elseif ( '' !== $some[0]['on'] ) {
				/* translators: 1: how many students, 2: a day, 3: their names, with commas. */
				$said[] = sprintf( _n( '%1$s student graduates on %2$s: %3$s.', '%1$s students graduate on %2$s: %3$s.', $n, 'wpcredits-program-manager' ), number_format_i18n( $n ), WPCPM_Dates::day( $some[0]['on'] ), $names ) . ' ' . __( 'The certificate email goes on that day.', 'wpcredits-program-manager' );
			} else {
				/* translators: 1: how many students, 2: the state they are in now, as "Graduated", 3: their names, with commas. */
				$said[] = sprintf( _n( '%1$s student is now %2$s: %3$s.', '%1$s students are now %2$s: %3$s.', $n, 'wpcredits-program-manager' ), number_format_i18n( $n ), WPCPM_Enrollment_States::words( $some[0]['state'] ), $names );
			}
		}

		if ( 'welcome' !== $action && array() === array_filter( array_column( $done, 'on' ) ) ) {
			$said[] = count( $done ) === $mails ? self::all_mailed( $action, $mails ) : (
				$mails > 0
					/* translators: %s: for how many students emails went, to them or to their institution. */
					? sprintf( _n( 'Emails were sent for %s student.', 'Emails were sent for %s students.', $mails, 'wpcredits-program-manager' ), number_format_i18n( $mails ) )
					: __( 'Nobody was emailed.', 'wpcredits-program-manager' )
			);
		}

		return $said;
	}

	/**
	 * Which email went, when it went to every student something was done for.
	 *
	 * @param string $action The action.
	 * @param int    $n      How many students, 1 or more.
	 * @return string
	 */
	private static function all_mailed( string $action, int $n ): string {
		if ( 'graduate' === $action ) {
			return _n( 'The certificate email went to them.', 'The certificate email went to each of them.', $n, 'wpcredits-program-manager' );
		}

		return in_array( $action, array( 'drop_out', 'not_continuing' ), true )
			? _n( 'An email went to them.', 'An email went to each of them.', $n, 'wpcredits-program-manager' )
			: _n( 'The welcome email went to them.', 'The welcome email went to each of them.', $n, 'wpcredits-program-manager' );
	}

	/**
	 * That some students are still to do, and what to press.
	 *
	 * @param string $action The action.
	 * @param int    $left   How many.
	 * @return string
	 */
	protected static function left_words( string $action, int $left ): string {
		/* translators: 1: how many students, 2: the words on the button, as "Graduate 40 students". */
		return sprintf( _n( '%1$s student is still to do. Press %2$s to go on.', '%1$s students are still to do. Press %2$s to go on.', $left, 'wpcredits-program-manager' ), number_format_i18n( $left ), self::act( $action, $left ) );
	}
}
