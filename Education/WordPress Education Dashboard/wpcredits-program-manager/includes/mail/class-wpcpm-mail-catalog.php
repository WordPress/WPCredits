<?php
/**
 * Every email the site can send, by name.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The names the Emails pages show for what the site sends.
 *
 * An email's id is the context the plugin hands `WPCPM_Mail` when it sends it, so the log can name
 * it without the sending code knowing the log exists; WordPress's own emails and the Two Factor
 * plugin's sign-in code are named by the filters they pass through on the way out
 * (`wordpress_filters()`), which the capture hooks. An email nothing names is "Other email".
 *
 * Each email belongs to an area of the program, which the Log's Area column and filter show. The
 * code calls the areas modules (`MODULE_*`, `modules()`, the table's `module` column) and the
 * screens call them areas: no string a person reads says module (the owner's one-vocabulary rule of
 * 28 September 2026, which bin/test-admin-menu.php holds every translated string to).
 *
 * `audience` is who an email is for when the account cannot say: an applicant or an invitee has no
 * account, and a person with two roles is shown as the one this email is for. Empty means the email
 * goes to people of several kinds in the same words (a group session canceled mails the mentor and
 * every student on it) and the account decides.
 */
final class WPCPM_Mail_Catalog {

	const MODULE_INVITATIONS  = 'invitations';
	const MODULE_CALLS        = 'calls';
	const MODULE_INSTITUTIONS = 'institutions';
	const MODULE_REPORTS      = 'reports';
	const MODULE_SPONSORS     = 'sponsors';
	const MODULE_EVENTS       = 'events';
	const MODULE_MENTOR_APPS  = 'mentor-applications';
	const MODULE_ALL_APPS     = 'all-applications';
	const MODULE_STUDENT_REGS = 'student-registrations';
	const MODULE_ENROLLMENTS  = 'enrollments';
	const MODULE_STUDENT_INTS = 'student-interests';
	const MODULE_STUDENTS     = 'students';
	const MODULE_NEED_HELP    = 'need-help';
	const MODULE_WORDPRESS    = 'wordpress';
	const MODULE_TWO_FACTOR   = 'two-factor';
	const MODULE_OTHER        = 'other';

	const TYPE_STUDENT     = 'student';
	const TYPE_MENTOR      = 'mentor';
	const TYPE_INSTITUTION = 'institution';
	const TYPE_SPONSOR     = 'sponsor';
	const TYPE_ADMIN       = 'administrator';
	const TYPE_APPLICANT   = 'applicant';
	const TYPE_OTHER       = 'other';

	/** The id of an email nothing names. */
	const OTHER = 'other';

	/**
	 * The list `emails()` worked out, kept for the rest of the request; null until it is first read and
	 * after `flush()`.
	 *
	 * @var array|null
	 */
	private static $emails = null;

	/**
	 * The areas, in the order the Log's Area filter lists them.
	 *
	 * @return array<string,string> Slug to label.
	 */
	public static function modules() {
		return array(
			self::MODULE_INVITATIONS  => __( 'Invitations', 'wpcredits-program-manager' ),
			self::MODULE_CALLS        => __( 'Mentor calls', 'wpcredits-program-manager' ),
			self::MODULE_INSTITUTIONS => __( 'Institutions', 'wpcredits-program-manager' ),
			self::MODULE_REPORTS      => __( 'Semester reports', 'wpcredits-program-manager' ),
			self::MODULE_SPONSORS     => __( 'Sponsors', 'wpcredits-program-manager' ),
			self::MODULE_EVENTS       => __( 'Sponsor events', 'wpcredits-program-manager' ),
			self::MODULE_MENTOR_APPS  => __( 'Mentor applications', 'wpcredits-program-manager' ),
			self::MODULE_ALL_APPS     => __( 'All applications', 'wpcredits-program-manager' ),
			self::MODULE_STUDENT_REGS => __( 'Student registrations', 'wpcredits-program-manager' ),
			self::MODULE_ENROLLMENTS  => __( 'Enrollments', 'wpcredits-program-manager' ),
			self::MODULE_STUDENT_INTS => __( 'Student interests', 'wpcredits-program-manager' ),
			self::MODULE_STUDENTS     => __( 'Quiet students', 'wpcredits-program-manager' ),
			self::MODULE_NEED_HELP    => __( 'Need help?', 'wpcredits-program-manager' ),
			self::MODULE_WORDPRESS    => __( 'WordPress', 'wpcredits-program-manager' ),
			self::MODULE_TWO_FACTOR   => __( 'Two Factor', 'wpcredits-program-manager' ),
			self::MODULE_OTHER        => __( 'Other', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * The recipient types, in the order the Log's filter lists them.
	 *
	 * @return array<string,string> Slug to label.
	 */
	public static function types() {
		return array(
			self::TYPE_STUDENT     => __( 'Student', 'wpcredits-program-manager' ),
			self::TYPE_MENTOR      => __( 'Mentor', 'wpcredits-program-manager' ),
			self::TYPE_INSTITUTION => __( 'Institution member', 'wpcredits-program-manager' ),
			self::TYPE_SPONSOR     => __( 'Sponsor member', 'wpcredits-program-manager' ),
			self::TYPE_ADMIN       => __( 'Administrator', 'wpcredits-program-manager' ),
			self::TYPE_APPLICANT   => __( 'Applicant (no account)', 'wpcredits-program-manager' ),
			self::TYPE_OTHER       => __( 'Other', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * Every email, by id, worked out once a request: the labels are shown in wp-admin only, and the
	 * capture stores ids. The list names a welcome for each live track, so it is worked out again after
	 * the tracks change (`flush()`).
	 *
	 * @return array<string,array{label:string,module:string,audience:string,test:bool}>
	 */
	public static function emails() {
		if ( null !== self::$emails ) {
			return self::$emails;
		}

		$i = self::MODULE_INVITATIONS;
		$c = self::MODULE_CALLS;
		$n = self::MODULE_INSTITUTIONS;
		$r = self::MODULE_REPORTS;
		$s = self::MODULE_SPONSORS;
		$e = self::MODULE_EVENTS;
		$m = self::MODULE_MENTOR_APPS;
		$g = self::MODULE_STUDENT_REGS;
		$t = self::MODULE_STUDENT_INTS;
		$q = self::MODULE_STUDENTS;
		$w = self::MODULE_WORDPRESS;

		$list = array(
			// Invitations.
			'invite-student'                     => array( __( 'Invitation: student', 'wpcredits-program-manager' ), $i, self::TYPE_STUDENT ),
			'invite-mentor'                      => array( __( 'Invitation: mentor', 'wpcredits-program-manager' ), $i, self::TYPE_MENTOR ),
			'student-assigned-mentor'            => array( __( 'Student assigned, to the mentor', 'wpcredits-program-manager' ), $i, self::TYPE_MENTOR ),
			'invite-institution'                 => array( __( 'Invitation: institution', 'wpcredits-program-manager' ), $i, self::TYPE_INSTITUTION ),
			'invite-institution-settled'         => array( __( 'Invitation: institution, agreement on file', 'wpcredits-program-manager' ), $i, self::TYPE_INSTITUTION ),
			'invite-sponsor'                     => array( __( 'Invitation: sponsor', 'wpcredits-program-manager' ), $i, self::TYPE_SPONSOR ),
			'test-student'                       => array( __( 'Sample invitation: student', 'wpcredits-program-manager' ), $i, self::TYPE_ADMIN, true ),
			'test-mentor'                        => array( __( 'Sample invitation: mentor', 'wpcredits-program-manager' ), $i, self::TYPE_ADMIN, true ),
			'test-institution'                   => array( __( 'Sample invitation: institution', 'wpcredits-program-manager' ), $i, self::TYPE_ADMIN, true ),
			'test-sponsor'                       => array( __( 'Sample invitation: sponsor', 'wpcredits-program-manager' ), $i, self::TYPE_ADMIN, true ),
			// Mentor calls. Until 1.122.21 these five named every email of the area, to the mentor and to
			// the students alike, about a call and a session alike; they stay so the Log names the rows
			// they left, which it keeps for 30 days, and nothing sends them now. Their labels say so, "(no longer sent)",
			// since the Log's Email field lists them beside the new names.
			'call-booked'                        => array( __( 'Call booked (no longer sent)', 'wpcredits-program-manager' ), $c, '' ),
			'series-joined'                      => array( __( 'Joined a session series (no longer sent)', 'wpcredits-program-manager' ), $c, '' ),
			'session-moved'                      => array( __( 'Group session moved (no longer sent)', 'wpcredits-program-manager' ), $c, '' ),
			'call-cancelled'                     => array( __( 'Call canceled (no longer sent)', 'wpcredits-program-manager' ), $c, '' ),
			'call-reminder'                      => array( __( 'Call reminder (no longer sent)', 'wpcredits-program-manager' ), $c, '' ),
			// Since 1.122.21, one email each, as the template registry holds them.
			'call-booked-mentor'                 => array( __( 'Call booked, to the mentor', 'wpcredits-program-manager' ), $c, self::TYPE_MENTOR ),
			'call-booked-mentor-no-link'         => array( __( 'Call booked, to a mentor with no meeting link', 'wpcredits-program-manager' ), $c, self::TYPE_MENTOR ),
			'call-booked-student'                => array( __( 'Call booked, to the student', 'wpcredits-program-manager' ), $c, self::TYPE_STUDENT ),
			'session-joined-mentor'              => array( __( 'Group session joined, to the mentor', 'wpcredits-program-manager' ), $c, self::TYPE_MENTOR ),
			'session-joined-mentor-no-link'      => array( __( 'Group session joined, to a mentor with no meeting link', 'wpcredits-program-manager' ), $c, self::TYPE_MENTOR ),
			'session-joined-student'             => array( __( 'Group session joined, to the student', 'wpcredits-program-manager' ), $c, self::TYPE_STUDENT ),
			'series-joined-mentor'               => array( __( 'Session series joined, to the mentor', 'wpcredits-program-manager' ), $c, self::TYPE_MENTOR ),
			'series-joined-mentor-no-link'       => array( __( 'Session series joined, to a mentor with no meeting link', 'wpcredits-program-manager' ), $c, self::TYPE_MENTOR ),
			'series-joined-student'              => array( __( 'Session series joined, to the student', 'wpcredits-program-manager' ), $c, self::TYPE_STUDENT ),
			'session-moved-student'              => array( __( 'Group session moved, to the student', 'wpcredits-program-manager' ), $c, self::TYPE_STUDENT ),
			'session-moved-mentor'               => array( __( 'Group session moved, to the mentor', 'wpcredits-program-manager' ), $c, self::TYPE_MENTOR ),
			'session-left'                       => array( __( 'Left a group session, to the student', 'wpcredits-program-manager' ), $c, self::TYPE_STUDENT ),
			'session-released'                   => array( __( 'Place on a group session released, to the student', 'wpcredits-program-manager' ), $c, self::TYPE_STUDENT ),
			'call-cancelled-mentor'              => array( __( 'Call canceled, to the mentor', 'wpcredits-program-manager' ), $c, self::TYPE_MENTOR ),
			'call-cancelled-mentor-away'         => array( __( 'Call canceled, to a mentor who is away that day', 'wpcredits-program-manager' ), $c, self::TYPE_MENTOR ),
			'call-cancelled-student'             => array( __( 'Call canceled, to the student', 'wpcredits-program-manager' ), $c, self::TYPE_STUDENT ),
			'session-cancelled'                  => array( __( 'Group session canceled', 'wpcredits-program-manager' ), $c, '' ),
			'call-reminder-mentor'               => array( __( 'Call reminder, to the mentor', 'wpcredits-program-manager' ), $c, self::TYPE_MENTOR ),
			'call-reminder-student'              => array( __( 'Call reminder, to the student', 'wpcredits-program-manager' ), $c, self::TYPE_STUDENT ),
			'session-reminder'                   => array( __( 'Group session reminder', 'wpcredits-program-manager' ), $c, '' ),
			// Institutions. Since 1.122.22 each email that says words of its own has an id of its own: the
			// acknowledgement with no call to book, the upload the courtesy scan noticed something in,
			// the agreement put back in force (sent as an acceptance until then) and the revocation with
			// nobody assigned are new; the agreement's names say Collaboration Agreement in full.
			// The names of the emails about an application, an upload, a reminder and a template say they
			// are the institution's, as the sponsors' say they are the sponsor's, since the Log's Email field
			// lists every name side by side.
			'institution-applied'                => array( __( 'Institution application received, to the applicant', 'wpcredits-program-manager' ), $n, self::TYPE_APPLICANT ),
			'institution-applied-no-call'        => array( __( 'Institution application received, to an applicant with no call to book', 'wpcredits-program-manager' ), $n, self::TYPE_APPLICANT ),
			'institution-application'            => array( __( 'New institution application, to Administrators', 'wpcredits-program-manager' ), $n, self::TYPE_ADMIN ),
			'institution-information'            => array( __( 'Question about an institution application', 'wpcredits-program-manager' ), $n, self::TYPE_APPLICANT ),
			'institution-declined'               => array( __( 'Institution application declined', 'wpcredits-program-manager' ), $n, self::TYPE_APPLICANT ),
			'institution-invite'                 => array( __( 'Invitation to join an institution', 'wpcredits-program-manager' ), $n, self::TYPE_INSTITUTION ),
			'institution-invite-no-sender'       => array( __( 'Invitation to join an institution, with no sender named', 'wpcredits-program-manager' ), $n, self::TYPE_INSTITUTION ),
			'institution-invite-tutor'           => array( __( 'Invitation to an institution as a tutor', 'wpcredits-program-manager' ), $n, self::TYPE_INSTITUTION ),
			'institution-invite-tutor-no-sender' => array( __( 'Invitation to an institution as a tutor, with no sender named', 'wpcredits-program-manager' ), $n, self::TYPE_INSTITUTION ),
			'agreement-received'                 => array( __( 'Collaboration Agreement received, to the institution', 'wpcredits-program-manager' ), $n, self::TYPE_INSTITUTION ),
			'agreement-landed'                   => array( __( 'Collaboration Agreement uploaded by an institution, to Administrators', 'wpcredits-program-manager' ), $n, self::TYPE_ADMIN ),
			'agreement-landed-flagged'           => array( __( 'Collaboration Agreement uploaded by an institution with the scan\'s notes, to Administrators', 'wpcredits-program-manager' ), $n, self::TYPE_ADMIN ),
			'agreement-accepted'                 => array( __( 'Collaboration Agreement accepted, to the institution', 'wpcredits-program-manager' ), $n, self::TYPE_INSTITUTION ),
			'agreement-reinstated'               => array( __( 'Collaboration Agreement back in force, to the institution', 'wpcredits-program-manager' ), $n, self::TYPE_INSTITUTION ),
			'agreement-returned'                 => array( __( 'Collaboration Agreement returned with a note, to the institution', 'wpcredits-program-manager' ), $n, self::TYPE_INSTITUTION ),
			'agreement-revoked'                  => array( __( 'Collaboration Agreement taken out of force, to the institution', 'wpcredits-program-manager' ), $n, self::TYPE_INSTITUTION ),
			'agreement-revoked-no-contact'       => array( __( 'Collaboration Agreement taken out of force, to an institution nobody is assigned to', 'wpcredits-program-manager' ), $n, self::TYPE_INSTITUTION ),
			'agreement-reminder'                 => array( __( 'Collaboration Agreements from institutions waiting for review, to Administrators', 'wpcredits-program-manager' ), $n, self::TYPE_ADMIN ),
			'agreement-template'                 => array( __( 'Collaboration Agreement for an institution could not be generated, to Administrators', 'wpcredits-program-manager' ), $n, self::TYPE_ADMIN ),
			'member-last'                        => array( __( 'Institution has no members left, to Administrators', 'wpcredits-program-manager' ), $n, self::TYPE_ADMIN ),
			// What happens to the details of an institution (Institutions release 2): a correction saved
			// at once, a request to correct a checked detail and its withdrawal go to Administrators; the
			// approval and the decline go to the account that asked.
			'institution-details-saved'          => array( __( 'Institution details corrected, to Administrators', 'wpcredits-program-manager' ), $n, self::TYPE_ADMIN ),
			'institution-details-request'        => array( __( 'Institution asks to correct its details, to Administrators', 'wpcredits-program-manager' ), $n, self::TYPE_ADMIN ),
			'institution-details-approved'       => array( __( 'Correction of institution details approved, to the institution', 'wpcredits-program-manager' ), $n, self::TYPE_INSTITUTION ),
			'institution-details-declined'       => array( __( 'Correction of institution details declined, to the institution', 'wpcredits-program-manager' ), $n, self::TYPE_INSTITUTION ),
			'institution-details-withdrawn'      => array( __( 'Institution withdrew its request to correct its details, to Administrators', 'wpcredits-program-manager' ), $n, self::TYPE_ADMIN ),
			// An institution assigned to an Administrator (Institutions off Airtable, release 1).
			'institution-assigned'               => array( __( 'Institution assigned, to the Administrator', 'wpcredits-program-manager' ), $n, self::TYPE_ADMIN ),
			// The Monday email of follow-ups due (Institutions release 2).
			'institution-follow-ups-weekly'      => array( __( 'Institution follow-ups due this week, to the Administrator', 'wpcredits-program-manager' ), $n, self::TYPE_ADMIN ),
			// Semester reports.
			'report-drafted'                     => array( __( 'Semester report drafted, to Administrators', 'wpcredits-program-manager' ), $r, self::TYPE_ADMIN ),
			'reports-drafted'                    => array( __( 'Semester reports drafted, to Administrators', 'wpcredits-program-manager' ), $r, self::TYPE_ADMIN ),
			'report-approved'                    => array( __( 'Semester report approved, to the institution', 'wpcredits-program-manager' ), $r, self::TYPE_INSTITUTION ),
			'report-consent'                     => array( __( 'Consent for the semester report, to the student', 'wpcredits-program-manager' ), $r, self::TYPE_STUDENT ),
			// Sponsors. Since 1.122.22 the acknowledgement whose logo was not kept and the request to
			// sponsor a mentor (sent as a sponsor's interest until then) have ids of their own, and the
			// agreement's names say who receives each email, as the institution's do.
			'sponsor-applied'                    => array( __( 'Sponsor application received, to the applicant', 'wpcredits-program-manager' ), $s, self::TYPE_APPLICANT ),
			'sponsor-applied-no-logo'            => array( __( 'Sponsor application received, to an applicant whose logo was not kept', 'wpcredits-program-manager' ), $s, self::TYPE_APPLICANT ),
			'sponsor-application'                => array( __( 'New sponsor application, to Administrators', 'wpcredits-program-manager' ), $s, self::TYPE_ADMIN ),
			'sponsor-information'                => array( __( 'Question about a sponsor application', 'wpcredits-program-manager' ), $s, self::TYPE_APPLICANT ),
			'sponsor-declined'                   => array( __( 'Sponsor application declined', 'wpcredits-program-manager' ), $s, self::TYPE_APPLICANT ),
			'sponsor-agreement-received'         => array( __( 'Collaboration Agreement received, to Administrators', 'wpcredits-program-manager' ), $s, self::TYPE_ADMIN ),
			'sponsor-agreement-accepted'         => array( __( 'Collaboration Agreement accepted, to the sponsor', 'wpcredits-program-manager' ), $s, self::TYPE_SPONSOR ),
			'sponsor-agreement-returned'         => array( __( 'Collaboration Agreement returned with a note, to the sponsor', 'wpcredits-program-manager' ), $s, self::TYPE_SPONSOR ),
			'sponsor-agreement-revoked'          => array( __( 'Collaboration Agreement taken out of force, to the sponsor', 'wpcredits-program-manager' ), $s, self::TYPE_SPONSOR ),
			'sponsor-agreement-reinstated'       => array( __( 'Collaboration Agreement back in force, to the sponsor', 'wpcredits-program-manager' ), $s, self::TYPE_SPONSOR ),
			'sponsor-interest'                   => array( __( 'Sponsor interest', 'wpcredits-program-manager' ), $s, self::TYPE_ADMIN ),
			'sponsor-mentor-interest'            => array( __( 'Request to sponsor a mentor', 'wpcredits-program-manager' ), $s, self::TYPE_ADMIN ),
			'offer-low-stock'                    => array( __( 'Codes running low', 'wpcredits-program-manager' ), $s, '' ),
			'claim-problem'                      => array( __( 'Problem with a claimed code', 'wpcredits-program-manager' ), $s, self::TYPE_ADMIN ),
			'sponsor-post-returned'              => array( __( 'Sponsor post returned with a note', 'wpcredits-program-manager' ), $s, self::TYPE_SPONSOR ),
			'sponsor-offer-returned'             => array( __( 'Sponsor offer returned with a note', 'wpcredits-program-manager' ), $s, self::TYPE_SPONSOR ),
			// The thirty-day mail of a sponsor's term, to its program contact: before the last day, and
			// once the day has passed when the daily run finds it late.
			'sponsor-term-ending'                => array( __( 'Sponsor term ending, to Administrators', 'wpcredits-program-manager' ), $s, self::TYPE_ADMIN ),
			'sponsor-term-ended'                 => array( __( 'Sponsor term ended, to Administrators', 'wpcredits-program-manager' ), $s, self::TYPE_ADMIN ),
			// Sponsor events: the sponsors' events and the program's own. A person who joins, leaves or is on an
			// event is a student, a mentor, an institution's contact or an Administrator, and the account
			// decides; an event of the program's own says so in words of its own, so it has ids of its
			// own; and what an Administrator did on a sponsor's behalf is said in words of its own too.
			'event-joined'                       => array( __( 'Event joined, to the person who joined', 'wpcredits-program-manager' ), $e, '' ),
			'event-joined-program'               => array( __( 'Program event joined, to the person who joined', 'wpcredits-program-manager' ), $e, '' ),
			'event-left'                         => array( __( 'Event left, to the person who left', 'wpcredits-program-manager' ), $e, '' ),
			'event-left-program'                 => array( __( 'Program event left, to the person who left', 'wpcredits-program-manager' ), $e, '' ),
			'event-changed'                      => array( __( 'Event changed, to the people on it', 'wpcredits-program-manager' ), $e, '' ),
			'event-changed-program'              => array( __( 'Program event changed, to the people on it', 'wpcredits-program-manager' ), $e, '' ),
			'event-canceled'                     => array( __( 'Event canceled, to the people on it', 'wpcredits-program-manager' ), $e, '' ),
			'event-canceled-program'             => array( __( 'Program event canceled, to the people on it', 'wpcredits-program-manager' ), $e, '' ),
			'event-reminder'                     => array( __( 'Event reminder, to the people on it', 'wpcredits-program-manager' ), $e, '' ),
			'event-reminder-program'             => array( __( 'Program event reminder, to the people on it', 'wpcredits-program-manager' ), $e, '' ),
			'event-reminder-sponsor'             => array( __( 'Event reminder, to the sponsor', 'wpcredits-program-manager' ), $e, self::TYPE_SPONSOR ),
			'event-approved'                     => array( __( 'Event approved, to the sponsor', 'wpcredits-program-manager' ), $e, self::TYPE_SPONSOR ),
			'event-returned'                     => array( __( 'Event returned with a note, to the sponsor', 'wpcredits-program-manager' ), $e, self::TYPE_SPONSOR ),
			'event-returned-no-events'           => array( __( 'Event returned with a note, to a sponsor whose tier no longer includes events', 'wpcredits-program-manager' ), $e, self::TYPE_SPONSOR ),
			'event-canceled-with-note'           => array( __( 'Event canceled with a note, to the sponsor', 'wpcredits-program-manager' ), $e, self::TYPE_SPONSOR ),
			'event-changed-sponsor'              => array( __( 'Approved event changed, to the sponsor', 'wpcredits-program-manager' ), $e, self::TYPE_SPONSOR ),
			'event-changed-sponsor-for'          => array( __( 'Approved event changed by an Administrator, to the sponsor', 'wpcredits-program-manager' ), $e, self::TYPE_SPONSOR ),
			'event-canceled-sponsor'             => array( __( 'Approved event canceled, to the sponsor', 'wpcredits-program-manager' ), $e, self::TYPE_SPONSOR ),
			'event-canceled-sponsor-for'         => array( __( 'Approved event canceled by an Administrator, to the sponsor', 'wpcredits-program-manager' ), $e, self::TYPE_SPONSOR ),
			'event-planned'                      => array( __( 'Event planned by a sponsor, to Administrators', 'wpcredits-program-manager' ), $e, self::TYPE_ADMIN ),
			'event-planned-for'                  => array( __( 'Event planned for a sponsor by an Administrator, to Administrators', 'wpcredits-program-manager' ), $e, self::TYPE_ADMIN ),
			'event-changed-waiting'              => array( __( 'Waiting event changed by its sponsor, to Administrators', 'wpcredits-program-manager' ), $e, self::TYPE_ADMIN ),
			'event-changed-waiting-for'          => array( __( 'Waiting event changed for a sponsor by an Administrator, to Administrators', 'wpcredits-program-manager' ), $e, self::TYPE_ADMIN ),
			'event-changed-approved'             => array( __( 'Approved event changed by its sponsor, to Administrators', 'wpcredits-program-manager' ), $e, self::TYPE_ADMIN ),
			'event-changed-approved-for'         => array( __( 'Approved event changed for a sponsor by an Administrator, to Administrators', 'wpcredits-program-manager' ), $e, self::TYPE_ADMIN ),
			'event-canceled-by-sponsor'          => array( __( 'Event canceled by its sponsor, to Administrators', 'wpcredits-program-manager' ), $e, self::TYPE_ADMIN ),
			'event-canceled-for'                 => array( __( 'Event canceled for a sponsor by an Administrator, to Administrators', 'wpcredits-program-manager' ), $e, self::TYPE_ADMIN ),
			// Mentor applications (1.122.31): the six emails to the person who applied to mentor, who
			// has no account, two of them the reminders of the course, and the Administrators' notice of a new application.
			'mentor-application-received'        => array( __( 'Mentor application received, to the applicant', 'wpcredits-program-manager' ), $m, self::TYPE_APPLICANT ),
			'mentor-selected'                    => array( __( 'Mentor application approved: the mentors\' course', 'wpcredits-program-manager' ), $m, self::TYPE_APPLICANT ),
			'mentor-course-reminder'             => array( __( 'Reminder of the mentors\' course, to an approved applicant', 'wpcredits-program-manager' ), $m, self::TYPE_APPLICANT ),
			'mentor-closing-reminder'            => array( __( 'Mentor application closes soon, to an approved applicant', 'wpcredits-program-manager' ), $m, self::TYPE_APPLICANT ),
			'mentor-more-information'            => array( __( 'More information asked of a mentor applicant', 'wpcredits-program-manager' ), $m, self::TYPE_APPLICANT ),
			'mentor-declined'                    => array( __( 'Mentor application declined', 'wpcredits-program-manager' ), $m, self::TYPE_APPLICANT ),
			'mentor-application-notice'          => array( __( 'New mentor application, to Administrators', 'wpcredits-program-manager' ), $m, self::TYPE_ADMIN ),
			// The Monday email of applications that wait too long (1.123.169), of every kind, so in an area of its own.
			'applications-waiting-weekly'        => array( __( 'Applications that wait too long, to Administrators', 'wpcredits-program-manager' ), self::MODULE_ALL_APPS, self::TYPE_ADMIN ),
			// Student registrations (1.123.54): the three emails to the address a registration gave, which
			// may have no account (the second goes to one that does, but the form's visitor is still an
			// applicant for it), and the link that confirms that address, sent once the site keeps the
			// students' record or while it is frozen for the move.
			'student-registration-received'      => array( __( 'Student registration received, to the student', 'wpcredits-program-manager' ), $g, self::TYPE_APPLICANT ),
			'student-registration-account'       => array( __( 'Student registration from an address with an account', 'wpcredits-program-manager' ), $g, self::TYPE_APPLICANT ),
			'student-registration-already'       => array( __( 'Student registration from an address already registered', 'wpcredits-program-manager' ), $g, self::TYPE_APPLICANT ),
			'student-registration-confirm'       => array( __( 'Confirm the address of a student registration, to the student', 'wpcredits-program-manager' ), $g, self::TYPE_APPLICANT ),
		);

		// Enrollments: what the site sends about a student's enrollment once it keeps the students'
		// record, after the Student registrations as the Log lists the areas.
		$list += self::enrollment_emails();

		$list += array(
			// Student interests (1.123.64): the acknowledgement to a student who sent the student interest
			// form, who has no account, and the Administrators' notice of a new interest.
			'student-interest-received'          => array( __( 'Student interest received, to the student', 'wpcredits-program-manager' ), $t, self::TYPE_APPLICANT ),
			'student-interest-notice'            => array( __( 'New student interest, to Administrators', 'wpcredits-program-manager' ), $t, self::TYPE_ADMIN ),
			// Quiet students (1.123.60): the daily job's reminder, its mentor digest and the Monday list.
			'student-quiet-student'              => array( __( 'Quiet student reminder, to the student', 'wpcredits-program-manager' ), $q, self::TYPE_STUDENT ),
			'student-quiet-mentor'               => array( __( 'Quiet students, to the mentor', 'wpcredits-program-manager' ), $q, self::TYPE_MENTOR ),
			'student-quiet-weekly'               => array( __( 'Quiet students this week, to the Administrator', 'wpcredits-program-manager' ), $q, self::TYPE_ADMIN ),
			// Need help? (1.123.103): a student's question, sent to their mentor to answer by replying.
			'student-question-mentor'            => array( __( 'A student\'s question, to the mentor', 'wpcredits-program-manager' ), self::MODULE_NEED_HELP, self::TYPE_MENTOR ),
			// WordPress's own.
			'wp-password-reset'                  => array( __( 'Password reset', 'wpcredits-program-manager' ), $w, '' ),
			'wp-password-changed'                => array( __( 'Password changed', 'wpcredits-program-manager' ), $w, '' ),
			'wp-password-changed-admin'          => array( __( 'Password changed, to the site\'s address', 'wpcredits-program-manager' ), $w, self::TYPE_ADMIN ),
			'wp-email-changed'                   => array( __( 'Email address changed', 'wpcredits-program-manager' ), $w, '' ),
			'wp-email-change-confirm'            => array( __( 'Confirm a new email address', 'wpcredits-program-manager' ), $w, '' ),
			'wp-new-user'                        => array( __( 'New account', 'wpcredits-program-manager' ), $w, '' ),
			'wp-new-user-admin'                  => array( __( 'New account, to the site\'s address', 'wpcredits-program-manager' ), $w, self::TYPE_ADMIN ),
			'wp-admin-email-change'              => array( __( 'Confirm the site\'s new address', 'wpcredits-program-manager' ), $w, self::TYPE_ADMIN ),
			'wp-admin-email-changed'             => array( __( 'The site\'s address changed', 'wpcredits-program-manager' ), $w, self::TYPE_ADMIN ),
			'wp-personal-data-request'           => array( __( 'Personal data request', 'wpcredits-program-manager' ), $w, '' ),
			'wp-personal-data-request-confirmed' => array( __( 'Personal data request confirmed, to the site\'s address', 'wpcredits-program-manager' ), $w, self::TYPE_ADMIN ),
			'wp-personal-data-export'            => array( __( 'Personal data export ready', 'wpcredits-program-manager' ), $w, '' ),
			'wp-personal-data-erased'            => array( __( 'Personal data erased', 'wpcredits-program-manager' ), $w, '' ),
			'wp-core-update'                     => array( __( 'WordPress updated', 'wpcredits-program-manager' ), $w, self::TYPE_ADMIN ),
			'wp-plugin-theme-update'             => array( __( 'Plugins or themes updated', 'wpcredits-program-manager' ), $w, self::TYPE_ADMIN ),
			'wp-updates-debug'                   => array( __( 'Background update details', 'wpcredits-program-manager' ), $w, self::TYPE_ADMIN ),
			'wp-recovery-mode'                   => array( __( 'Recovery mode', 'wpcredits-program-manager' ), $w, self::TYPE_ADMIN ),
			'wp-comment-notification'            => array( __( 'New comment', 'wpcredits-program-manager' ), $w, '' ),
			'wp-comment-moderation'              => array( __( 'Comment waiting for moderation', 'wpcredits-program-manager' ), $w, '' ),
			// The Two Factor plugin's.
			'two-factor-code'                    => array( __( 'Sign-in code', 'wpcredits-program-manager' ), self::MODULE_TWO_FACTOR, '' ),
			// The Emails tool's test of the signature and footer, which belongs to no area.
			'footer-test'                        => array( __( 'Test of the signature and footer', 'wpcredits-program-manager' ), self::MODULE_OTHER, self::TYPE_ADMIN, true ),
		);

		$out = array();

		foreach ( $list as $id => $row ) {
			$out[ $id ] = array(
				'label'    => $row[0],
				'module'   => $row[1],
				'audience' => $row[2],
				'test'     => ! empty( $row[3] ),
			);
		}

		self::$emails = $out;

		return $out;
	}

	/**
	 * Forget the list `emails()` kept, so the next read works it out again. `WPCPM_Tracks::flush()` calls
	 * it when the live tracks change: a track published and welcomed in one request then finds its
	 * welcome named, and the mail capture logs it under its own id rather than as Other email.
	 */
	public static function flush() {
		self::$emails = null;
	}

	/**
	 * The Enrollments area's emails, as `emails()` lists them: one welcome for each live track, in the
	 * tracks' order, then the three leaving notices, the certificate and the Administrators' notice of a
	 * new registration.
	 *
	 * A welcome's id is `enrollment-welcome-` and the track's key, and its name is the track's as the
	 * program map gives it, else the compiled row's own. The catalog is loaded alone by many suites and
	 * read early in a request, so the tracks and the program map are asked for only when both classes are
	 * loaded: with either missing no welcome is listed, and the five others always are.
	 *
	 * @return array<string,array> Id to the row `emails()` reads: label, area, audience.
	 */
	private static function enrollment_emails() {
		$a    = self::MODULE_ENROLLMENTS;
		$list = array();

		if ( class_exists( 'WPCPM_Tracks' ) && class_exists( 'WPCPM_Program' ) ) {
			$names = WPCPM_Program::labels();

			foreach ( (array) WPCPM_Tracks::live() as $status => $row ) {
				$key = is_array( $row ) && isset( $row['key'] ) ? (string) $row['key'] : '';

				if ( '' === $key ) {
					continue;
				}

				if ( isset( $names[ $status ] ) && '' !== (string) $names[ $status ] ) {
					$name = (string) $names[ $status ];
				} elseif ( isset( $row['label'] ) && '' !== (string) $row['label'] ) {
					$name = (string) $row['label'];
				} else {
					$name = $key;
				}

				$list[ 'enrollment-welcome-' . $key ] = array(
					/* translators: %s: the track's name. */
					sprintf( __( 'Track welcome: %s, to the student', 'wpcredits-program-manager' ), $name ),
					$a,
					self::TYPE_STUDENT,
				);
			}
		}

		$list['enrollment-not-moving-forward'] = array( __( 'Not continuing, to the student', 'wpcredits-program-manager' ), $a, self::TYPE_STUDENT );
		$list['enrollment-dropped-out']        = array( __( 'Dropped out, to the student', 'wpcredits-program-manager' ), $a, self::TYPE_STUDENT );
		$list['enrollment-withdrawn']          = array( __( 'Withdrawal, to the student', 'wpcredits-program-manager' ), $a, self::TYPE_STUDENT );
		$list['enrollment-certificate']        = array( __( 'Certificate, to the student', 'wpcredits-program-manager' ), $a, self::TYPE_STUDENT );
		$list['enrollment-registered']         = array( __( 'New student registered, to Administrators', 'wpcredits-program-manager' ), $a, self::TYPE_ADMIN );

		return $list;
	}

	/**
	 * One email's entry.
	 *
	 * @param string $id The email's id.
	 * @return array|null The entry, or null for an id the catalog does not hold.
	 */
	public static function get( $id ) {
		$emails = self::emails();

		return isset( $emails[ (string) $id ] ) ? $emails[ (string) $id ] : null;
	}

	/**
	 * An email's name as the Log shows it.
	 *
	 * @param string $id The email's id.
	 * @return string The label, or "Other email".
	 */
	public static function label( $id ) {
		$entry = self::get( $id );

		return null === $entry ? __( 'Other email', 'wpcredits-program-manager' ) : $entry['label'];
	}

	/**
	 * An email's area.
	 *
	 * @param string $id The email's id.
	 * @return string One of the `MODULE_*` slugs; `MODULE_OTHER` for an id the catalog does not hold.
	 */
	public static function module_of( $id ) {
		$entry = self::get( $id );

		return null === $entry ? self::MODULE_OTHER : $entry['module'];
	}

	/**
	 * The filters WordPress and the Two Factor plugin pass an email through on its way out, and the
	 * email each one names. WordPress's were read in WordPress 7.1.2 on 10 October 2026, each a
	 * current filter and none deprecated. `two_factor_token_email_subject` was checked against the Two
	 * Factor plugin 0.17.0 and exists since 0.5.2; the local copies run 0.16.0, which has it too.
	 *
	 * `wp_new_user_notification_email` is WordPress's new-account email, which the plugin rewrites
	 * into its invitations; an invitation is named by the plugin's own context, which wins over this
	 * name (`WPCPM_Mail_Capture::open()`).
	 *
	 * The two comment emails' subject filters run inside WordPress 7.1.2's loop over the recipients,
	 * once before each send, so every recipient's email is named. A WordPress that ran a filter once
	 * before such a loop would have its first recipient's email named and the rest shown as Other.
	 * The Two Factor plugin's two emails about a compromised password pass no filter of their own,
	 * so they show as Other.
	 *
	 * @return array<string,string> Filter name to email id.
	 */
	public static function wordpress_filters() {
		return array(
			'retrieve_password_notification_email'   => 'wp-password-reset',
			'password_change_email'                  => 'wp-password-changed',
			'wp_password_change_notification_email'  => 'wp-password-changed-admin',
			'email_change_email'                     => 'wp-email-changed',
			'new_user_email_content'                 => 'wp-email-change-confirm',
			'wp_new_user_notification_email'         => 'wp-new-user',
			'wp_new_user_notification_email_admin'   => 'wp-new-user-admin',
			'new_admin_email_content'                => 'wp-admin-email-change',
			'site_admin_email_change_email'          => 'wp-admin-email-changed',
			'user_request_action_email_content'      => 'wp-personal-data-request',
			'user_request_confirmed_email_content'   => 'wp-personal-data-request-confirmed',
			'wp_privacy_personal_data_email_content' => 'wp-personal-data-export',
			'user_erasure_fulfillment_email_content' => 'wp-personal-data-erased',
			'auto_core_update_email'                 => 'wp-core-update',
			'auto_plugin_theme_update_email'         => 'wp-plugin-theme-update',
			'automatic_updates_debug_email'          => 'wp-updates-debug',
			'recovery_mode_email'                    => 'wp-recovery-mode',
			'comment_notification_subject'           => 'wp-comment-notification',
			'comment_moderation_subject'             => 'wp-comment-moderation',
			'two_factor_token_email_subject'         => 'two-factor-code',
		);
	}
}
