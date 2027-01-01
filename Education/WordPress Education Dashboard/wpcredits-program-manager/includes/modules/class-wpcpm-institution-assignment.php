<?php
/**
 * The Administrator an institution is assigned to, and the email that tells them.
 *
 * An institution's assigned Administrator is the one who follows it up. It is kept on the
 * institution's record on the site (`WPCPM_Institution_Record`, the answer `assigned`, a user ID), so it
 * outlives the application that gave it. An application holds its own copy (`META_ASSIGNED` on
 * `WPCPM_Institution_Application`) from the day it was sent, and approval copies it across.
 *
 * - **Stored is not assigned.** `stored_of()` answers with the stored ID, whoever the account is now;
 *   `assignee_of()` answers with it only while that account still holds `WPCPM_Roles::CAP_MANAGE`, and
 *   with 0 once it does not, so nothing routes to an account that is no longer an Administrator. The
 *   screens use `label()`, which says so.
 * - **One change, one row, one email.** `assign()` writes the audit row (`LOG_CHANGED`) and tells the new
 *   Administrator, unless it is the same Administrator as before (nothing changes), the one who made the
 *   change (they know), or the caller asked for no email (the import, the application's own message).
 * - **Only an Administrator can be assigned**, and a record that could not be kept is an error and not a
 *   quiet false.
 *
 * All static, no state.
 *
 * @package WPCredits_Program_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The assigned Administrator of an institution.
 */
class WPCPM_Institution_Assignment {

	/** The record's answer holding the assigned Administrator's user ID. */
	const RECORD_KEY = 'assigned';

	/** The audit kind of a change of Administrator. */
	const LOG_CHANGED = 'assignment_changed';

	/** The email that tells an Administrator an institution is assigned to them. */
	const MAIL_ASSIGNED = 'institution-assigned';

	/**
	 * The stored Administrator, whoever that account is now.
	 *
	 * @param string $record_id The institution's record ID.
	 * @return int User ID, 0 for none.
	 */
	public static function stored_of( $record_id ) {
		$answers = WPCPM_Institution_Record::get( $record_id );

		return self::user_id( isset( $answers[ self::RECORD_KEY ] ) ? $answers[ self::RECORD_KEY ] : 0 );
	}

	/**
	 * Whether the record holds an assignment at all, **Nobody** chosen on the details card included.
	 *
	 * `stored_of()` reads 0 both for a school nobody has assigned yet and for one an Administrator set to
	 * Nobody; this tells the two apart, so a caller that assigns on the site's behalf (the institutions sync)
	 * never undoes somebody's choice of Nobody.
	 *
	 * @param string $record_id The institution's record ID.
	 * @return bool
	 */
	public static function has_choice( $record_id ) {
		return array_key_exists( self::RECORD_KEY, WPCPM_Institution_Record::get( $record_id ) );
	}

	/**
	 * The assigned Administrator, while that account holds the manage capability.
	 *
	 * @param string $record_id The institution's record ID.
	 * @return int User ID, 0 for none and for an account that is no Administrator now.
	 */
	public static function assignee_of( $record_id ) {
		$user_id = self::stored_of( $record_id );

		return self::is_administrator( $user_id ) ? $user_id : 0;
	}

	/**
	 * The assignee as a contact: who, how to write and where to book a call.
	 *
	 * @param string $record_id The institution's record ID.
	 * @return array{user_id: int, name: string, email: string, calendly: string}|null Null for none.
	 */
	public static function contact_of( $record_id ) {
		return self::contact_for( self::assignee_of( $record_id ) );
	}

	/**
	 * An Administrator as a contact.
	 *
	 * @param int $user_id The account.
	 * @return array{user_id: int, name: string, email: string, calendly: string}|null Null for 0, for
	 *                                                                                  an account that is gone and for one that is no Administrator now.
	 */
	public static function contact_for( $user_id ) {
		$user_id = (int) $user_id;
		$user    = self::is_administrator( $user_id ) ? get_userdata( $user_id ) : false;

		if ( ! $user instanceof WP_User ) {
			return null;
		}

		return array(
			'user_id'  => $user_id,
			'name'     => self::name_of( $user ),
			'email'    => (string) $user->user_email,
			'calendly' => WPCPM_Manager_Booking::url_for( $user_id ),
		);
	}

	/**
	 * What to print for an assigned Administrator.
	 *
	 * @param int $user_id The stored ID.
	 * @return string Their name, "<name> (not an Administrator now)" once the capability is gone, and
	 *                '' for 0.
	 */
	public static function label( $user_id ) {
		$user_id = (int) $user_id;

		if ( $user_id < 1 ) {
			return '';
		}

		$user = get_userdata( $user_id );
		$name = $user instanceof WP_User ? self::name_of( $user ) : (string) $user_id;

		return self::noted( $user_id, $name );
	}

	/**
	 * A name as it is printed for an assigned Administrator: with a note beside it once the capability is gone.
	 *
	 * @param int    $user_id The stored ID.
	 * @param string $name    The name to print.
	 * @return string
	 */
	public static function noted( $user_id, $name ) {
		if ( self::is_administrator( (int) $user_id ) ) {
			return $name;
		}

		return sprintf(
			/* translators: %s: a person's name. */
			__( '%s (not an Administrator now)', 'wpcredits-program-manager' ),
			$name
		);
	}

	/**
	 * Every Administrator an institution can be assigned to.
	 *
	 * @return array<int, string> User ID => display name, A to Z.
	 */
	public static function choices() {
		return WPCPM_Settings_Choices::manager_accounts();
	}

	/**
	 * Assign an institution to an Administrator, or to nobody.
	 *
	 * @param string $record_id The institution's record ID.
	 * @param int    $user_id   The Administrator, 0 for nobody.
	 * @param int    $actor     Who is making the change, 0 for the site.
	 * @param bool   $notify    Whether to tell the new Administrator. The import and the approval, which
	 *                          follows an application whose own message already told them, pass false.
	 * @param bool   $emailed   Set to whether the email was handed off, so a caller says "emailed" only
	 *                          when it was (`handle_save()`); false whenever none was asked for or sent.
	 * @return bool|WP_Error True when it changed, false when it was the same Administrator already, or
	 *                       the refusal: `wpcpm_assign_record` for an ID that is no record,
	 *                       `wpcpm_assign_not_admin` for an account without the manage capability and
	 *                       `wpcpm_assign_not_kept` for a record the site could not keep.
	 */
	public static function assign( $record_id, $user_id, $actor, $notify = true, &$emailed = null ) {
		$record_id = trim( (string) $record_id );
		$user_id   = (int) $user_id;
		$actor     = (int) $actor;
		$emailed   = false;

		if ( ! WPCPM_Mentors_Sync::is_record_id( $record_id ) ) {
			return new WP_Error( 'wpcpm_assign_record', __( 'That is not an institution.', 'wpcredits-program-manager' ) );
		}

		if ( $user_id < 0 || ( $user_id > 0 && ! self::is_administrator( $user_id ) ) ) {
			return new WP_Error( 'wpcpm_assign_not_admin', __( 'Only an Administrator can be assigned an institution.', 'wpcredits-program-manager' ) );
		}

		$from = self::stored_of( $record_id );

		// The same Administrator is no change, but Nobody on a school with no assignment yet is:
		// the 0 is the choice, and without it the seed and the sync would assign the school.
		if ( $from === $user_id && self::has_choice( $record_id ) ) {
			return false;
		}

		if ( ! WPCPM_Institution_Record::set( $record_id, array( self::RECORD_KEY => $user_id ) ) ) {
			return new WP_Error( 'wpcpm_assign_not_kept', __( 'The assignment could not be kept. Try again.', 'wpcredits-program-manager' ) );
		}

		WPCPM_Institution_Audit::record(
			array(
				'kind'        => self::LOG_CHANGED,
				'institution' => $record_id,
				'subject'     => $record_id,
				'actor'       => $actor,
				'ground'      => $actor > 0 ? WPCPM_Institution_Audit::GROUND_MANAGER : WPCPM_Institution_Audit::GROUND_SYSTEM,
				'evidence'    => WPCPM_Institution_Audit::EVIDENCE_INDEX,
				'message'     => $user_id > 0
					? sprintf(
						/* translators: %s: an Administrator's name. */
						__( '%s is now the assigned Administrator.', 'wpcredits-program-manager' ),
						self::label( $user_id )
					)
					: __( 'Nobody is assigned now.', 'wpcredits-program-manager' ),
				'data'        => array(
					'from' => $from,
					'to'   => $user_id,
				),
			)
		);

		if ( $notify && $user_id > 0 && $user_id !== $actor ) {
			$row = WPCPM_Institutions_Index::row( $record_id );
			$row = is_array( $row ) ? $row : array();

			$emailed = self::notify(
				$user_id,
				isset( $row['name'] ) && '' !== trim( (string) $row['name'] ) ? trim( (string) $row['name'] ) : $record_id,
				isset( $row['country_name'] ) ? trim( (string) $row['country_name'] ) : '',
				self::page_url( $record_id )
			);
		}

		return true;
	}

	/**
	 * Tell an Administrator an institution is assigned to them.
	 *
	 * @param int    $user_id          The Administrator.
	 * @param string $institution_name The institution's name.
	 * @param string $country_name     Its country's name, or ''.
	 * @param string $link             Where to open it.
	 * @return bool Whether the email was handed off.
	 */
	public static function notify( $user_id, $institution_name, $country_name, $link ) {
		if ( (int) $user_id < 1 ) {
			return false;
		}

		$site    = WPCPM_Mail::site_name();
		$country = trim( (string) $country_name );
		$build   = static function () use ( $site, $institution_name, $country, $link ) {
			// In here, where the email is in its reader's language already, and not in the sender's.
			// An institution with no country on record reads "X is now assigned to you", not "X, in , is...".
			$place = '' !== $country
				? sprintf(
					/* translators: %s: a country's name. The commas are part of the phrase: "Example University, in Poland, is now assigned to you." */
					__( ', in %s,', 'wpcredits-program-manager' ),
					$country
				)
				: '';

			return WPCPM_Mail_Templates::mail(
				self::MAIL_ASSIGNED,
				array(
					'site_name'        => $site,
					'institution_name' => $institution_name,
					'country_phrase'   => $place,
					'institution_link' => $link,
				)
			);
		};

		return (bool) WPCPM_Mail::send( (int) $user_id, self::MAIL_ASSIGNED, $build );
	}

	/**
	 * Where an Administrator opens an institution: its page on the Institution Dashboard, at its Partnership card on the
	 * For Administrators view (`card_url()`), where the assignment is changed, or the front page while the page has no
	 * address. Not escaped: the assignment mail's link.
	 *
	 * @param string $record_id The institution's record ID.
	 * @return string An address.
	 */
	public static function page_url( $record_id ) {
		$talks = WPCPM_Institutions_Dashboard::card_url( 'talks', trim( (string) $record_id ) );

		if ( '' !== $talks ) {
			return $talks;
		}

		$url = add_query_arg( WPCPM_Institution_Roster::ARG_VIEW, trim( (string) $record_id ), home_url( '/' ) );

		return $url . '#' . WPCPM_Institution_Details_Card::ANCHOR;
	}

	/**
	 * The Administrator an application was given to when it was sent.
	 *
	 * @param int $post_id The application.
	 * @return int User ID, 0 for none.
	 */
	public static function for_application( $post_id ) {
		return self::user_id( get_post_meta( (int) $post_id, WPCPM_Institution_Application::META_ASSIGNED, true ) );
	}

	/**
	 * Who an application is for, by name, where a screen shows its contact "for information".
	 *
	 * The Administrator it was given to when it was sent. An application filed before the areas existed,
	 * or while none were set, has nobody and holds the country contact as it was snapshotted
	 * (`META_MANAGER`), so an older row does not show nobody: that contact's name, or their address when the
	 * snapshot holds only a record ID in the name.
	 *
	 * @param int $post_id The application.
	 * @return string The name, or ''.
	 */
	public static function application_label( $post_id ) {
		$stored = self::for_application( $post_id );

		if ( $stored > 0 ) {
			return self::label( $stored );
		}

		$snapshot = get_post_meta( (int) $post_id, WPCPM_Institution_Application::META_MANAGER, true );

		if ( ! is_array( $snapshot ) ) {
			return '';
		}

		$name = isset( $snapshot['manager'] ) ? trim( (string) $snapshot['manager'] ) : '';

		if ( '' !== $name && ! WPCPM_Mentors_Sync::is_record_id( $name ) ) {
			return $name;
		}

		return isset( $snapshot['email'] ) ? trim( (string) $snapshot['email'] ) : '';
	}

	/**
	 * A stored value as a user ID.
	 *
	 * @param mixed $value Whatever was stored.
	 * @return int 0 for anything that is not a whole number above 0.
	 */
	private static function user_id( $value ) {
		return ( is_scalar( $value ) && ctype_digit( (string) $value ) ) ? (int) $value : 0;
	}

	/**
	 * Whether an account is an Administrator.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	private static function is_administrator( $user_id ) {
		return $user_id > 0 && user_can( $user_id, WPCPM_Roles::CAP_MANAGE );
	}

	/**
	 * An account's name: its display name, its login when it has none.
	 *
	 * @param WP_User $user The account.
	 * @return string
	 */
	private static function name_of( WP_User $user ) {
		$name = trim( (string) $user->display_name );

		return '' !== $name ? $name : (string) $user->user_login;
	}
}
