<?php
/**
 * Institutions module - whether an applicant was acknowledged.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the applicant of an institution application was sent the acknowledgement, with the link
 * that confirms the address.
 *
 * One answer, read by the queue (`WPCPM_Institutions`) and by a second press of the form
 * (`WPCPM_Institution_Application`), so the queue never says the applicant holds the link while
 * the form tells the same applicant no acknowledgement could be sent. Its own file, loaded by the
 * plugin's loader and by the form's file, because each of the two classes is stood in for in the
 * other's suite: kept in either one, the rule would be read from a stand-in by one of them.
 */
class WPCPM_Institution_Acknowledgement {

	/**
	 * The two events on an application's history that send the acknowledgement after the form did,
	 * or in its place (1.123.26): the queue's Send the confirmation link again and Put back in the
	 * queue write them.
	 */
	const EVENT_LINK_SENT             = 'confirmation link sent again';
	const EVENT_REOPENED_ACKNOWLEDGED = 'reopened, acknowledgement sent';

	/**
	 * The form's signals that mean the acknowledgement never went: the two that file a submission
	 * as spam, which is told nothing, the day's limit on acknowledgements, and a hand-off the mail
	 * server refused.
	 */
	const SIGNALS_UNACKNOWLEDGED = array( 'honeypot', 'dwell', 'mail-ceiling', 'mail-failed' );

	/**
	 * Whether the applicant was sent the acknowledgement.
	 *
	 * Every application but one the form's checks filed as spam, one that came past the day's
	 * limit on acknowledgements or one whose acknowledgement the mail server refused
	 * (`SIGNALS_UNACKNOWLEDGED`), until one of the queue's two sends made up for it, which its
	 * history records. The signal stays on the row as history either way.
	 *
	 * @param WP_Post $post The application.
	 * @return bool
	 */
	public static function given( WP_Post $post ) {
		$signals = get_post_meta( (int) $post->ID, WPCPM_Institution_Application::META_SIGNALS, true );

		if ( ! is_array( $signals ) || array() === array_intersect( self::SIGNALS_UNACKNOWLEDGED, array_map( 'strval', $signals ) ) ) {
			return true;
		}

		foreach ( (array) get_post_meta( (int) $post->ID, WPCPM_Institution_Application::META_EVENT, false ) as $row ) {
			if ( is_array( $row ) && isset( $row['event'] ) && in_array( (string) $row['event'], array( self::EVENT_LINK_SENT, self::EVENT_REOPENED_ACKNOWLEDGED ), true ) ) {
				return true;
			}
		}

		return false;
	}
}
