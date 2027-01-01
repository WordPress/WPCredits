<?php
/**
 * The screens for several mentors of the Administrator Dashboard's Mentors view.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The mentors' `WPCPM_Bulk_Screen` (1.123.141): its names, its words, the note Make inactive asks for and the table of
 * the page to check. `WPCPM_Mentors_View` draws the list between them, and `WPCPM_Mentors_Bulk` does the work.
 */
final class WPCPM_Mentors_Bulk_View extends WPCPM_Bulk_Screen {

	/** The names of its arguments and fields begin with this, as the list's own do. */
	const PREFIX = 'wpcpm_mentors';

	/** The bar's form, and its engine. */
	const FORM   = 'wpcpm-mentors-bulk';
	const ENGINE = 'WPCPM_Mentors_Bulk';

	/** What the page to check may post. */
	const TYPED = array( 'note' );

	/**
	 * The words of the list.
	 *
	 * @return array<string, string>
	 */
	protected static function words(): array {
		return array(
			'bar'     => __( 'What you can do with several mentors at once', 'wpcredits-program-manager' ),
			'hint'    => __( 'Select them in the list below, then press a button. You check everything on the next page before it is done.', 'wpcredits-program-manager' ),
			'next'    => __( 'Press a button. You check everything on the next page before it is done. A gray button fits none of the mentors you selected.', 'wpcredits-program-manager' ),
			'nothing' => __( 'Nothing to do for the mentors you selected', 'wpcredits-program-manager' ),
			'table'   => __( 'The mentors this is for', 'wpcredits-program-manager' ),
			'gone'    => __( 'That page is out of date, so nothing was done. Select the mentors again.', 'wpcredits-program-manager' ),
			'off'     => __( 'Mentors are changed here only once the site keeps the record of mentors.', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * The bar's groups, in order.
	 *
	 * @return array<string, string>
	 */
	protected static function groups(): array {
		return array(
			WPCPM_Mentors_Bulk::EMAIL => __( 'Email', 'wpcredits-program-manager' ),
			WPCPM_Mentors_Bulk::STATE => __( 'State', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * The list's address from the choices a form carried.
	 *
	 * @param array $from The fields posted, whose nonce the handler has checked.
	 * @return string Not escaped.
	 */
	protected static function address_from( array $from ): string {
		return WPCPM_Mentors_View::address_from( $from );
	}

	/**
	 * The keys of every mentor the choices a form carried leave.
	 *
	 * @param array $from The fields posted, whose nonce the handler has checked.
	 * @return string[]
	 */
	protected static function keys_from( array $from ): array {
		return WPCPM_Mentors_View::keys( $from );
	}

	/**
	 * The act in full: the title of the page to check and the words on its button.
	 *
	 * @param string $action The action.
	 * @param int    $n      For how many.
	 * @return string
	 */
	protected static function act( string $action, int $n ): string {
		switch ( $action ) {
			case WPCPM_Mentors_Bulk::INVITE:
				/* translators: %s: how many invitations. */
				$words = _n( 'Send %s invitation', 'Send %s invitations', $n, 'wpcredits-program-manager' );
				break;

			case WPCPM_Mentors_Bulk::RESEND:
				/* translators: %s: how many invitations. */
				$words = _n( 'Resend %s invitation', 'Resend %s invitations', $n, 'wpcredits-program-manager' );
				break;

			case WPCPM_Mentors_Bulk::ACTIVE:
				/* translators: %s: how many mentors. */
				$words = _n( 'Make %s mentor active', 'Make %s mentors active', $n, 'wpcredits-program-manager' );
				break;

			default:
				/* translators: %s: how many mentors. */
				$words = _n( 'Make %s mentor inactive', 'Make %s mentors inactive', $n, 'wpcredits-program-manager' );
		}

		return sprintf( $words, number_format_i18n( $n ) );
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

		$words = array(
			WPCPM_Mentors_Bulk::INVITE   => __( 'Each mentor gets an email with a link to set a password. An email cannot be recalled.', 'wpcredits-program-manager' ),
			WPCPM_Mentors_Bulk::RESEND   => __( 'Each mentor gets an email with a new link to set a password. The link in their earlier email stops working.', 'wpcredits-program-manager' ),
			WPCPM_Mentors_Bulk::ACTIVE   => __( 'They can be chosen as a student\'s mentor again. Nobody is emailed.', 'wpcredits-program-manager' ),
			WPCPM_Mentors_Bulk::INACTIVE => __( 'Their current students keep them as their mentor until you change it on each enrollment. The mentors keep their accounts. Nobody is emailed.', 'wpcredits-program-manager' ),
		);

		return $words[ $action ] ?? '';
	}

	/**
	 * The note Make inactive takes, as on a mentor's own page; the other actions ask nothing.
	 *
	 * @param string                $action   The action.
	 * @param array<string, string> $typed    What was typed, by field.
	 * @param array<string, string> $problems What a field needs, by field.
	 * @return string Escaped markup.
	 */
	protected static function fields( string $action, array $typed, array $problems ): string {
		if ( WPCPM_Mentors_Bulk::INACTIVE !== $action ) {
			return '';
		}

		return WPCPM_UI::field(
			array(
				'type'    => 'textarea',
				'id'      => 'wpcpm-mentors-bulk-note',
				'name'    => 'note',
				'label'   => __( 'Note', 'wpcredits-program-manager' ),
				'need'    => 'optional',
				'hint'    => __( 'Kept in the history of every mentor below.', 'wpcredits-program-manager' ),
				'rows'    => 3,
				'value'   => (string) ( $typed['note'] ?? '' ),
				'problem' => (string) ( $problems['note'] ?? '' ),
				'attrs'   => array( 'maxlength' => WPCPM_Person_Notes::MAX_LENGTH ),
			)
		);
	}

	/**
	 * Who the action is for, with their languages: how many students each mentor has now, then when they were invited, or
	 * their hours a week, the state they are in and the one they go to.
	 *
	 * @param string  $action The action.
	 * @param array[] $rows   The records, by key.
	 * @return string Escaped markup.
	 */
	protected static function table( string $action, array $rows ): string {
		$invites  = WPCPM_Bulk::invites( $action );
		$facts    = $invites ? WPCPM_Invites::facts( array_column( $rows, 'user_id' ) ) : array();
		$students = WPCPM_Mentors_View::current();
		$mentor   = array(
			'key'    => 'mentor',
			'label'  => __( 'Mentor', 'wpcredits-program-manager' ),
			'kind'   => 'text',
			'header' => 'row',
		);
		$current  = array(
			'key'   => 'students',
			'label' => __( 'Current students', 'wpcredits-program-manager' ),
			'kind'  => 'num',
		);
		$invited  = array(
			'key'   => 'invited',
			'label' => __( 'Invitation sent', 'wpcredits-program-manager' ),
			'kind'  => 'date',
		);
		$now      = array(
			'key'   => 'now',
			'label' => __( 'Now', 'wpcredits-program-manager' ),
			'kind'  => 'short',
		);
		$after    = array(
			'key'   => 'after',
			'label' => __( 'After', 'wpcredits-program-manager' ),
			'kind'  => 'short',
		);
		$columns  = $invites ? array( $mentor, $current, $invited ) : array( $mentor, WPCPM_Mentors_View::hours_column(), $current, $now, $after );
		$out      = WPCPM_UI::table_open( $columns, array( 'label' => self::words()['table'] ) );

		foreach ( $rows as $key => $record ) {
			$speaks = WPCPM_Mentors_View::spoken( (int) $record['post_id'] );

			$out .= WPCPM_UI::row_open() . WPCPM_UI::cell( $mentor, WPCPM_UI::breakable( WPCPM_Mentors_Bulk::name_of( $record ) ) . ( '' !== $speaks ? WPCPM_UI::cell_sub( $speaks ) : '' ) );
			$out .= $invites ? '' : WPCPM_Mentors_View::hours_cell( (int) $record['post_id'] );
			$out .= WPCPM_UI::cell( $current, esc_html( number_format_i18n( $students[ $key ] ?? 0 ) ) );
			$out .= $invites
				? WPCPM_UI::cell( $invited, WPCPM_Invites::words( $facts[ (int) $record['user_id'] ] ) )
				: WPCPM_UI::cell( $now, WPCPM_Mentors_View::state_tag( (string) $record['state'] ) ) . WPCPM_UI::cell( $after, WPCPM_Mentors_View::state_tag( $action ) );
			$out .= WPCPM_UI::row_close();
		}

		return $out . WPCPM_UI::table_close();
	}

	/**
	 * What was done, with the mentors named.
	 *
	 * @param string  $action The action.
	 * @param array[] $done   What `WPCPM_Mentors_Bulk` answered of each.
	 * @return string[] Sentences.
	 */
	protected static function done_words( string $action, array $done ): array {
		$n     = count( $done );
		$words = WPCPM_Mentors_Bulk::ACTIVE === $action
			/* translators: 1: how many mentors, 2: their names, with commas. */
			? _n( '%1$s mentor is active again: %2$s.', '%1$s mentors are active again: %2$s.', $n, 'wpcredits-program-manager' )
			/* translators: 1: how many mentors, 2: their names, with commas. */
			: _n( '%1$s mentor is now inactive: %2$s.', '%1$s mentors are now inactive: %2$s.', $n, 'wpcredits-program-manager' );

		return array( sprintf( $words, number_format_i18n( $n ), self::some( array_column( $done, 'name' ) ) ), __( 'Nobody was emailed.', 'wpcredits-program-manager' ) );
	}

	/**
	 * That some mentors are still to do, and what to press.
	 *
	 * @param string $action The action.
	 * @param int    $left   How many.
	 * @return string
	 */
	protected static function left_words( string $action, int $left ): string {
		/* translators: 1: how many mentors, 2: the words on the button, as "Make 3 mentors inactive". */
		return sprintf( _n( '%1$s mentor is still to do. Press %2$s to go on.', '%1$s mentors are still to do. Press %2$s to go on.', $left, 'wpcredits-program-manager' ), number_format_i18n( $left ), self::act( $action, $left ) );
	}
}
