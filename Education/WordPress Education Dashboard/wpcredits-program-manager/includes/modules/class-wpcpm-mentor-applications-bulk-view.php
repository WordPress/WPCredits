<?php
/**
 * The screens for several applications of the Administrator Dashboard's Mentor applications view.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The mentor applications' `WPCPM_Bulk_Screen` (1.123.141): its names, its words, the note and the table of the page to
 * check. `WPCPM_Mentor_Applications_View` draws the list between them, and `WPCPM_Mentor_Applications_Bulk` does the work.
 */
final class WPCPM_Mentor_Applications_Bulk_View extends WPCPM_Bulk_Screen {

	/** The names of its arguments and fields begin with this, as the list's own do. */
	const PREFIX = 'wpcpm_mentor_applications';

	/** The bar's form, and its engine. */
	const FORM   = 'wpcpm-mentor-applications-bulk';
	const ENGINE = 'WPCPM_Mentor_Applications_Bulk';

	/** What the page to check may post. */
	const TYPED = array( 'note' );

	/**
	 * The words of the list.
	 *
	 * @return array<string, string>
	 */
	protected static function words(): array {
		return array(
			'bar'     => __( 'What you can do with several applicants at once', 'wpcredits-program-manager' ),
			'hint'    => __( 'Select them in the list below, then press the button. You check everything on the next page before it is done.', 'wpcredits-program-manager' ),
			'next'    => __( 'Press the button. You check everything on the next page before it is done.', 'wpcredits-program-manager' ),
			'nothing' => __( 'Nothing to do for the applicants you selected', 'wpcredits-program-manager' ),
			'table'   => __( 'The applicants this is for', 'wpcredits-program-manager' ),
			'gone'    => __( 'That page is out of date, so nothing was done. Select the applicants again.', 'wpcredits-program-manager' ),
			'off'     => __( 'Applications are decided here only once the site keeps the record of mentors.', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * The bar's one group.
	 *
	 * @return array<string, string>
	 */
	protected static function groups(): array {
		return array( WPCPM_Mentor_Applications_Bulk::COURSE => __( 'Course', 'wpcredits-program-manager' ) );
	}

	/**
	 * The list's address from the choices a form carried.
	 *
	 * @param array $from The fields posted, whose nonce the handler has checked.
	 * @return string Not escaped.
	 */
	protected static function address_from( array $from ): string {
		return WPCPM_Mentor_Applications_View::address_from( $from );
	}

	/**
	 * The IDs of every application the choices a form carried leave.
	 *
	 * @param array $from The fields posted, whose nonce the handler has checked.
	 * @return string[]
	 */
	protected static function keys_from( array $from ): array {
		return WPCPM_Mentor_Applications_View::keys( $from );
	}

	/**
	 * The act in full: the title of the page to check and the words on its button.
	 *
	 * @param string $action The action.
	 * @param int    $n      For how many.
	 * @return string
	 */
	protected static function act( string $action, int $n ): string {
		/* translators: %s: how many applicants. */
		return sprintf( _n( 'Make %s applicant a mentor', 'Make %s applicants mentors', $n, 'wpcredits-program-manager' ), number_format_i18n( $n ) );
	}

	/**
	 * What the action does, and who is emailed.
	 *
	 * @param string  $action The action.
	 * @param array[] $rows   The records it is for, by key; the words are the same for all.
	 * @return string
	 */
	protected static function what( string $action, array $rows ): string {
		unset( $rows );

		return WPCPM_Mentor_Applications_Bulk::COMPLETE === $action ? self::makes() : '';
	}

	/**
	 * What The course is completed does, on this page and in the panel of an application's own.
	 *
	 * @return string
	 */
	public static function makes(): string {
		return __( 'The site makes an account, or links the one the applicant has, adds them to Mentors and sends the invitation with the welcome. An Administrator gets no invitation, and an account that a person has to check first gets none yet. Somebody who is a mentor already is only filed as one.', 'wpcredits-program-manager' );
	}

	/**
	 * The note, once for everybody.
	 *
	 * @param string                $action   The action.
	 * @param array<string, string> $typed    What was typed, by field.
	 * @param array<string, string> $problems What a field needs, by field.
	 * @return string Escaped markup.
	 */
	protected static function fields( string $action, array $typed, array $problems ): string {
		return WPCPM_UI::field(
			array(
				'type'    => 'textarea',
				'id'      => 'wpcpm-mentor-applications-bulk-note',
				'name'    => 'note',
				'label'   => __( 'Note', 'wpcredits-program-manager' ),
				'need'    => 'optional',
				'hint'    => __( 'How you know that the course is completed. Kept in the history of every application below, and never sent.', 'wpcredits-program-manager' ),
				'rows'    => 3,
				'value'   => (string) ( $typed['note'] ?? '' ),
				'problem' => (string) ( $problems['note'] ?? '' ),
				'attrs'   => array( 'maxlength' => (int) WPCPM_Typed_Text::drawn_limit( '', WPCPM_Mentor_Application_Queue::MAX_NOTE ) ),
			)
		);
	}

	/**
	 * Who the action is for: since when each has waited for the course, and what the site last found of it.
	 *
	 * @param string  $action The action.
	 * @param array[] $rows   The applications, by ID.
	 * @return string Escaped markup.
	 */
	protected static function table( string $action, array $rows ): string {
		$applicant = array(
			'key'    => 'applicant',
			'label'  => __( 'Applicant', 'wpcredits-program-manager' ),
			'kind'   => 'text',
			'header' => 'row',
		);
		$selected  = array(
			'key'   => 'selected',
			'label' => __( 'Selected', 'wpcredits-program-manager' ),
			'kind'  => 'date',
		);
		$course    = array(
			'key'   => 'course',
			'label' => __( 'Course', 'wpcredits-program-manager' ),
			'kind'  => 'text',
		);
		$out       = WPCPM_UI::table_open( array( $applicant, $selected, $course ), array( 'label' => self::words()['table'] ) );

		foreach ( $rows as $key => $record ) {
			$day  = (string) WPCPM_Dates::day( WPCPM_Mentor_Application::last_at( (int) $key, WPCPM_Mentor_Application::EVENT_SELECTED ) );
			$out .= WPCPM_UI::row_open() . WPCPM_UI::cell( $applicant, WPCPM_UI::breakable( WPCPM_Mentor_Applications_Bulk::name_of( $record ) ) );
			$out .= '' !== $day ? WPCPM_UI::cell( $selected, WPCPM_UI::whole( $day ) ) : WPCPM_UI::cell( $selected, esc_html__( 'Not recorded', 'wpcredits-program-manager' ), 'empty' );
			$out .= WPCPM_UI::cell( $course, implode( '<br />', array_map( 'esc_html', WPCPM_Mentor_Application_Queue::course_lines( $record['post'] ) ) ) ) . WPCPM_UI::row_close();
		}

		return $out . WPCPM_UI::table_close();
	}

	/**
	 * What was done, with the new mentors named, and to whom the invitation goes.
	 *
	 * @param string  $action The action.
	 * @param array[] $done   What `WPCPM_Mentor_Applications_Bulk` answered of each.
	 * @return string[] Sentences.
	 */
	protected static function done_words( string $action, array $done ): array {
		$n       = count( $done );
		$invited = array_column( array_filter( $done, array( self::class, 'is_invited' ) ), 'name' );
		$words   = array(
			/* translators: 1: how many applicants, 2: their names, with commas. */
			sprintf( _n( '%1$s applicant is a mentor now: %2$s.', '%1$s applicants are mentors now: %2$s.', $n, 'wpcredits-program-manager' ), number_format_i18n( $n ), self::some( array_column( $done, 'name' ) ) ),
		);

		if ( count( $invited ) === $n ) {
			$words[] = __( 'The invitation with the welcome is on its way.', 'wpcredits-program-manager' );
		} elseif ( array() !== $invited ) {
			/* translators: %s: people's names, with commas. */
			$words[] = sprintf( __( 'The invitation with the welcome is on its way to %s.', 'wpcredits-program-manager' ), self::some( $invited ) );
		}

		return $words;
	}

	/**
	 * Whether a new mentor is sent the invitation.
	 *
	 * @param array $one What `WPCPM_Mentor_Applications_Bulk` answered of one.
	 * @return bool
	 */
	private static function is_invited( array $one ): bool {
		return $one['invited'];
	}

	/**
	 * That some applicants are still to do, and what to press.
	 *
	 * @param string $action The action.
	 * @param int    $left   How many.
	 * @return string
	 */
	protected static function left_words( string $action, int $left ): string {
		/* translators: 1: how many applicants, 2: the words on the button, as "Make 3 applicants mentors". */
		return sprintf( _n( '%1$s applicant is still to do. Press %2$s to go on.', '%1$s applicants are still to do. Press %2$s to go on.', $left, 'wpcredits-program-manager' ), number_format_i18n( $left ), self::act( $action, $left ) );
	}
}
