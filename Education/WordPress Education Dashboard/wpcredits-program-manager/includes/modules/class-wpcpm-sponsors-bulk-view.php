<?php
/**
 * Administrator Dashboard - the screens of one action for several companies.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the Sponsors list draws and answers for one action for several companies (1.123.143): `WPCPM_Bulk_Screen` for
 * `WPCPM_Sponsors_Bulk`. Its words, its table, and who is emailed.
 */
final class WPCPM_Sponsors_Bulk_View extends WPCPM_Bulk_Screen {

	/** The list's prefix. */
	const PREFIX = WPCPM_Sponsors_View::PREFIX;

	/** The bar's form, its id, which each row's box names. */
	const FORM = 'wpcpm-sponsors-bulk';

	/** The list's engine. */
	const ENGINE = 'WPCPM_Sponsors_Bulk';

	/**
	 * The companies' record is the site's own once their move is complete, whatever the students' and the mentors' does.
	 *
	 * @return bool
	 */
	protected static function keeps_record(): bool {
		return WPCPM_Sponsors_View::shown();
	}

	/**
	 * The freeze is of the students' and the mentors' record, and holds nothing of a company.
	 *
	 * @return bool
	 */
	protected static function frozen(): bool {
		return false;
	}

	/**
	 * The words of the list, by their use.
	 *
	 * @return array<string, string>
	 */
	protected static function words(): array {
		return array(
			'bar'     => __( 'What you can do with several companies at once', 'wpcredits-program-manager' ),
			'hint'    => __( 'Select them in the list below, then press a button. You check everything on the next page before it is done.', 'wpcredits-program-manager' ),
			'next'    => __( 'Press a button. You check everything on the next page before it is done. A gray button fits none of the companies you selected.', 'wpcredits-program-manager' ),
			'nothing' => __( 'Nothing to do for the companies you selected', 'wpcredits-program-manager' ),
			'table'   => __( 'The companies you selected', 'wpcredits-program-manager' ),
			'gone'    => __( 'That page is out of date, so nothing was done. Select the companies again.', 'wpcredits-program-manager' ),
			'off'     => __( 'Companies are changed here only once the sponsors have moved to the site.', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * The bar's groups, in order, with their names.
	 *
	 * @return array<string, string>
	 */
	protected static function groups(): array {
		return array(
			WPCPM_Sponsors_Bulk::ACCOUNT => __( 'Account', 'wpcredits-program-manager' ),
			WPCPM_Sponsors_Bulk::EMAIL   => __( 'Email', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * The list's address from the choices a form carried.
	 *
	 * @param array $from The fields posted, whose nonce the handler has checked.
	 * @return string Not escaped.
	 */
	protected static function address_from( array $from ): string {
		return WPCPM_Sponsors_View::address_from( $from );
	}

	/**
	 * The keys of every company the choices a form carried leave.
	 *
	 * @param array $from The fields posted, whose nonce the handler has checked.
	 * @return string[]
	 */
	protected static function keys_from( array $from ): array {
		return WPCPM_Sponsors_View::keys( $from );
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
			case WPCPM_Sponsors_Bulk::INVITE:
				/* translators: %s: how many invitations. */
				$words = _n( 'Send %s invitation', 'Send %s invitations', $n, 'wpcredits-program-manager' );
				break;

			case WPCPM_Sponsors_Bulk::RESEND:
				/* translators: %s: how many invitations. */
				$words = _n( 'Resend %s invitation', 'Resend %s invitations', $n, 'wpcredits-program-manager' );
				break;

			default:
				/* translators: %s: how many accounts. */
				$words = _n( 'Create %s account', 'Create %s accounts', $n, 'wpcredits-program-manager' );
		}

		return sprintf( $words, number_format_i18n( $n ) );
	}

	/**
	 * What the action does, and who is emailed.
	 *
	 * @param string  $action The action.
	 * @param array[] $rows   The records it is for, by key.
	 * @return string
	 */
	protected static function what( string $action, array $rows ): string {
		$n = count( $rows );

		if ( WPCPM_Sponsors_Bulk::INVITE === $action ) {
			return __( 'Each person below gets an email with a link to set a password. An email cannot be recalled.', 'wpcredits-program-manager' );
		}

		if ( WPCPM_Sponsors_Bulk::RESEND === $action ) {
			return __( 'Each person below gets an email with a new link to set a password. The link in their earlier email stops working.', 'wpcredits-program-manager' );
		}

		$emails = count( array_filter( $rows, array( 'WPCPM_Sponsors_Bulk', 'will_email' ) ) );

		if ( $emails === $n ) {
			return _n( 'The company gets one account, for its contact person, who gets an email with a link to set a password. An email cannot be recalled.', 'Each company gets one account, for its contact person, who gets an email with a link to set a password. An email cannot be recalled.', $n, 'wpcredits-program-manager' );
		}

		$gets = _n( 'The company gets one account, for its contact person.', 'Each company gets one account, for its contact person.', $n, 'wpcredits-program-manager' );

		if ( 0 === $emails ) {
			return $gets . ' ' . __( 'Nobody is emailed.', 'wpcredits-program-manager' );
		}

		return $gets . ' ' . sprintf(
			/* translators: 1: how many people get an email, 2: how many people there are, always more. */
			_n( '%1$s of the %2$s people gets an email with a link to set a password; the table says who. An email cannot be recalled.', '%1$s of the %2$s people get an email with a link to set a password; the table says who. An email cannot be recalled.', $emails, 'wpcredits-program-manager' ),
			number_format_i18n( $emails ),
			number_format_i18n( $n )
		);
	}

	/**
	 * No action here asks anything.
	 *
	 * @param string                $action   The action.
	 * @param array<string, string> $typed    What was typed, by field.
	 * @param array<string, string> $problems What a field needs, by field.
	 * @return string
	 */
	protected static function fields( string $action, array $typed, array $problems ): string {
		unset( $action, $typed, $problems );

		return '';
	}

	/**
	 * Who the action is for: the company and the person; then what becomes of the account and whether an email goes, or
	 * when the person was invited.
	 *
	 * @param string  $action The action.
	 * @param array[] $rows   The records, by key.
	 * @return string Escaped markup.
	 */
	protected static function table( string $action, array $rows ): string {
		$invites = WPCPM_Bulk::invites( $action );
		$facts   = $invites ? WPCPM_Invites::facts( array_column( $rows, 'user_id' ) ) : array();
		$company = array(
			'key'    => 'company',
			'label'  => __( 'Company', 'wpcredits-program-manager' ),
			'kind'   => 'text',
			'header' => 'row',
		);
		$person  = array(
			'key'   => 'person',
			'label' => $invites ? __( 'Account', 'wpcredits-program-manager' ) : __( 'Account for', 'wpcredits-program-manager' ),
			'kind'  => 'text',
		);
		$happens = array(
			'key'   => 'happens',
			'label' => __( 'What happens', 'wpcredits-program-manager' ),
			'kind'  => 'text',
		);
		$email   = array(
			'key'   => 'email',
			'label' => __( 'Email', 'wpcredits-program-manager' ),
			'kind'  => 'text',
		);
		$invited = array(
			'key'   => 'invited',
			'label' => __( 'Invitation sent', 'wpcredits-program-manager' ),
			'kind'  => 'date',
		);
		$columns = $invites ? array( $company, $person, $invited ) : array( $company, $person, $happens, $email );
		$out     = WPCPM_UI::table_open( $columns, array( 'label' => self::words()['table'] ) );

		foreach ( $rows as $record ) {
			$user = get_userdata( $invites ? (int) $record['user_id'] : (int) $record['free'] );
			$name = $user ? (string) $user->display_name : ( '' !== $record['person'] ? $record['person'] : $record['name'] );
			// Enough of the address to see that it is the right one, and no more of it than that.
			$sub  = WPCPM_UI::cell_sub( WPCPM_Mail::mask_address( $user ? $user->user_email : $record['email'] ) );
			$out .= WPCPM_UI::row_open() . WPCPM_UI::cell( $company, WPCPM_UI::breakable( $record['name'] ) ) . WPCPM_UI::cell( $person, WPCPM_UI::breakable( $name ) . $sub );

			if ( $invites ) {
				$out .= WPCPM_UI::cell( $invited, WPCPM_Invites::words( $facts[ (int) $record['user_id'] ] ) );
			} else {
				$out .= WPCPM_UI::cell( $happens, $user ? esc_html__( 'The account with this address acts for the company', 'wpcredits-program-manager' ) : esc_html__( 'A new account', 'wpcredits-program-manager' ) );
				$out .= WPCPM_UI::cell( $email, self::email_words( $record ) );
			}

			$out .= WPCPM_UI::row_close();
		}

		return $out . WPCPM_UI::table_close();
	}

	/**
	 * Whether the person a company's account is for gets an email, and why not.
	 *
	 * @param array $record The company.
	 * @return string Escaped markup.
	 */
	private static function email_words( array $record ): string {
		if ( WPCPM_Sponsors_Bulk::will_email( $record ) ) {
			return esc_html__( 'An invitation', 'wpcredits-program-manager' );
		}

		$none = esc_html__( 'None', 'wpcredits-program-manager' );
		$day  = WPCPM_Dates::day( WPCPM_Invites::last( (int) $record['free'] ) );

		if ( WPCPM_Mail::is_held( (int) $record['free'] ) ) {
			return $none . WPCPM_UI::cell_sub( __( 'The invitation is on hold. Open the company afterward and check that the account is this person\'s.', 'wpcredits-program-manager' ) );
		}

		/* translators: %s: a day. */
		return $none . WPCPM_UI::cell_sub( '' !== $day ? sprintf( __( 'Invited before, on %s', 'wpcredits-program-manager' ), $day ) : __( 'Invited before', 'wpcredits-program-manager' ) );
	}

	/**
	 * What was done, with the companies named.
	 *
	 * @param string  $action The action.
	 * @param array[] $done   What `WPCPM_Sponsors_Bulk` answered of each.
	 * @return string[] Sentences.
	 */
	protected static function done_words( string $action, array $done ): array {
		unset( $action );

		$out = array();
		$by  = array(
			'new'  => array(),
			'had'  => array(),
			'mail' => array(),
		);

		foreach ( $done as $one ) {
			$by[ $one['created'] ? 'new' : 'had' ][] = $one['name'];

			if ( $one['emailed'] ) {
				$by['mail'][] = $one['name'];
			}
		}

		if ( array() !== $by['new'] ) {
			$n = count( $by['new'] );
			/* translators: 1: how many accounts, 2: the companies they are for, with commas. */
			$out[] = sprintf( _n( '%1$s account was created, for: %2$s.', '%1$s accounts were created, for: %2$s.', $n, 'wpcredits-program-manager' ), number_format_i18n( $n ), self::some( $by['new'] ) );
		}

		if ( array() !== $by['had'] ) {
			$n = count( $by['had'] );
			/* translators: 1: how many accounts, 2: the companies they act for, with commas. */
			$out[] = sprintf( _n( '%1$s account that existed now acts for its company: %2$s.', '%1$s accounts that existed now act for their companies: %2$s.', $n, 'wpcredits-program-manager' ), number_format_i18n( $n ), self::some( $by['had'] ) );
		}

		$out[] = array() === $by['mail']
			? __( 'Nobody was emailed.', 'wpcredits-program-manager' )
			/* translators: %s: companies' names, with commas. */
			: sprintf( __( 'An invitation by email is on its way to: %s.', 'wpcredits-program-manager' ), self::some( $by['mail'] ) );

		return $out;
	}

	/**
	 * That some are still to do, and what to press.
	 *
	 * @param string $action The action.
	 * @param int    $left   How many.
	 * @return string
	 */
	protected static function left_words( string $action, int $left ): string {
		$words = WPCPM_Bulk::invites( $action )
			/* translators: 1: how many invitations, 2: the words on the button, as "Send 3 invitations". */
			? _n( '%1$s invitation is still to do. Press %2$s to go on.', '%1$s invitations are still to do. Press %2$s to go on.', $left, 'wpcredits-program-manager' )
			/* translators: 1: how many companies, 2: the words on the button, as "Create 3 accounts". */
			: _n( '%1$s company is still to do. Press %2$s to go on.', '%1$s companies are still to do. Press %2$s to go on.', $left, 'wpcredits-program-manager' );

		return sprintf( $words, number_format_i18n( $left ), self::act( $action, $left ) );
	}
}
