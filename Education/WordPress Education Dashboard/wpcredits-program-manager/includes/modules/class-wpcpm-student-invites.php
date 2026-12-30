<?php
/**
 * The invitations in the Students view of the Administrator Dashboard.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the wp-admin Students screen's Accounts tab held, in the one list of students (1.123.140): `WPCPM_List_Invites`
 * with the students' names, role and words.
 *
 * `WPCPM_Students_View` draws the day and the button only while its field Invitation holds a choice. A row is an
 * enrollment, so a student with two enrollments on a page has one button, on the first. A student's own card
 * (`WPCPM_Enrollment_Card`) says when they were invited (`words()`) and has the button among its decisions
 * (`decision()`). Several are sent from the bar over the list, with every other action (`WPCPM_Students_Bulk`).
 */
final class WPCPM_Student_Invites extends WPCPM_List_Invites {

	/** The press's action on admin-post.php, and the key its nonce is made with. */
	const ACTION = 'wpcpm_student_invites';

	/** The field that names the student's account. */
	const FIELD_ONE = 'wpcpm_invite_student';

	/** The list's argument that narrows it, and its field's id. */
	const ARG = 'wpcpm_students_invite';
	const ID  = 'wpcpm-students-invite';

	/** The flash channel the list reads its outcomes from. */
	const FLASH = 'student_invites';

	/** Whose accounts they are, and the view that draws the list. */
	const ROLE = WPCPM_Roles::ROLE_STUDENT;
	const VIEW = 'WPCPM_Students_View';

	/**
	 * The questions before one invitation, and the refusal of a press while the site does not keep the record.
	 *
	 * @return array<string, string>
	 */
	protected static function asks(): array {
		return array(
			'again' => __( 'Send this student a new invitation? The link in their earlier one stops working.', 'wpcredits-program-manager' ),
			'first' => __( 'Send this student an email with a link to set a password?', 'wpcredits-program-manager' ),
			'off'   => __( 'Students are invited here only once the site keeps the record of students.', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * Send one student an invitation now.
	 *
	 * @param int $id The account.
	 * @return true|WP_Error
	 */
	protected static function send( int $id ) {
		return WPCPM_Students_Sync::send_invite( $id );
	}
}
