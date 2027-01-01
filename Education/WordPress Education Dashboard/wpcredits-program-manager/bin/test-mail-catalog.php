<?php
/**
 * The mail catalog: every email the site can send has a name, an area and an audience.
 *
 * The catalog is what the Email log shows as an email's name, so an email the code sends under a
 * context the catalog does not know would show as "Other email" for no reason. The source
 * scan below reads every context the plugin passes to the mail layer and fails on one the catalog
 * lacks.
 *
 * Run from the plugin root:  php bin/test-mail-catalog.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );

function __( $s, $d = null ) { return $s; }

require __DIR__ . '/../includes/mail/class-wpcpm-mail-catalog.php';
require __DIR__ . '/../includes/mail/class-wpcpm-mail-templates.php';

// Two live tracks for the Enrollments area's welcomes, one per live track, stood in before the catalog
// is first read, since it is worked out once a request. The third row has no key: a compiled track the
// site no longer runs, which `live()` leaves out, as the real class does. The fourth holds an empty key,
// which `live()` keeps (it asks only that a key is there) and which names no welcome. Each class
// counts how often it is asked, so the suite can say the catalog reads the live tracks and not every
// compiled row.
if ( ! class_exists( 'WPCPM_Tracks' ) ) {
	final class WPCPM_Tracks {
		public static $reads = array( 'rows' => 0, 'live' => 0 );

		public static function rows() {
			++self::$reads['rows'];

			return self::compiled();
		}

		public static function live() {
			++self::$reads['live'];

			return array_filter(
				self::compiled(),
				static function ( $row ) {
					return is_array( $row ) && isset( $row['key'] );
				}
			);
		}

		private static function compiled() {
			return array(
				'In Track A'    => array( 'key' => 'track-a', 'label' => 'Track A as compiled' ),
				'Pădure Înaltă' => array( 'key' => 'track-b', 'label' => 'Pădure Înaltă' ),
				'Old Track'     => array( 'label' => 'Old Track' ),
				'Blank Track'   => array( 'key' => '', 'label' => 'Blank Track' ),
			);
		}
	}
}
if ( ! class_exists( 'WPCPM_Program' ) ) {
	final class WPCPM_Program {
		public static function labels() {
			return array(
				'In Track A'    => 'Track A',
				'Pădure Înaltă' => 'Pădure Înaltă',
				'Old Track'     => 'Old Track',
			);
		}
	}
}

$fails = 0;
$total = 0;

function ck( $label, $got, $want ) {
	global $fails, $total;

	++$total;

	if ( $got === $want ) {
		printf( "ok   %s\n", $label );
		return;
	}

	++$fails;
	printf( "FAIL %s\n     got:  %s\n     want: %s\n", $label, var_export( $got, true ), var_export( $want, true ) );
}

$emails = WPCPM_Mail_Catalog::emails();

ck( 'the catalog asks for the live tracks, never for every compiled row', array( WPCPM_Tracks::$reads['live'] > 0, WPCPM_Tracks::$reads['rows'] ), array( true, 0 ) );
$live_reads = WPCPM_Tracks::$reads['live'];
WPCPM_Mail_Catalog::emails();
WPCPM_Mail_Catalog::label( 'enrollment-registered' );
ck( 'and keeps its list for the request: reading it again asks the tracks nothing more', WPCPM_Tracks::$reads['live'], $live_reads );

ck( 'the catalog names the plugin\'s 75 emails: the 42 contexts it sent before 1.122.19, the institution invitation for an agreement on file, the test of the signature and footer, the 19 Mentor calls emails of their own since 1.122.21, the 4 Institutions and 2 Sponsors emails of their own since 1.122.22, the institution\'s invitation with no sender named, its own since 1.122.23, and the 5 Mentor applications emails since 1.122.31; with the 2 Sponsors emails of a term\'s end, the 27 Sponsor events emails and, since 1.123.18, the Sponsors email of an offer returned with a note, and the 5 Institutions emails about the details of a school of Institutions release 2, and the 1 that tells an Administrator an institution is assigned to them, and, since Institutions release 1, the 2 invitations of a tutor, and, since 1.123.54, the 3 Student registrations emails, and, since 1.123.60, the 3 Quiet students emails, and, since 1.123.64, the 2 Student interests emails, and the mentor\'s email about a new student, and, since Institutions release 2, the Monday email of follow-ups due, and, since 1.123.103, the mentor\'s email of a student\'s question from Need help?, and the Enrollments area\'s 5 emails about a student\'s enrollment and its welcome for each live track, 2 here, and the email that asks a student to confirm the address of a registration, and, since 1.123.169, the 2 reminders of the mentors\' course and the Monday email of applications that wait too long, and, since 1.123.170, the second version of a canceled call\'s email to the mentor, and, since 1.123.182, the one that lists the semester reports drafted in a day, 137', count( array_filter( $emails, function ( $e ) { return ! in_array( $e['module'], array( 'wordpress', 'two-factor' ), true ); } ) ), 137 );
ck( 'and reads the same list twice in a request', WPCPM_Mail_Catalog::emails() === $emails, true );

$bad = array();
foreach ( $emails as $id => $e ) {
	if ( ! preg_match( '/^[a-z0-9-]+$/', $id ) || '' === $e['label'] || ! isset( WPCPM_Mail_Catalog::modules()[ $e['module'] ] ) || ( '' !== $e['audience'] && ! isset( WPCPM_Mail_Catalog::types()[ $e['audience'] ] ) ) || ! is_bool( $e['test'] ) ) {
		$bad[] = $id;
	}
}
ck( 'every entry has a key of letters, digits and hyphens, a label, a known area and a known audience', $bad, array() );

ck( 'the four samples from Settings > Mail and the test of the signature and footer are tests, nothing else is', array_keys( array_filter( $emails, function ( $e ) { return $e['test']; } ) ), array( 'test-student', 'test-mentor', 'test-institution', 'test-sponsor', 'footer-test' ) );
ck( 'the test of the signature and footer belongs to no area, and goes to an Administrator', WPCPM_Mail_Catalog::get( 'footer-test' ), array( 'label' => 'Test of the signature and footer', 'module' => 'other', 'audience' => 'administrator', 'test' => true ) );

ck( 'an unknown id is "Other email" in the Other area', array( WPCPM_Mail_Catalog::label( 'no-such' ), WPCPM_Mail_Catalog::module_of( 'no-such' ), WPCPM_Mail_Catalog::label( '' ) ), array( 'Other email', 'other', 'Other email' ) );

ck( 'a known id reads back', array( WPCPM_Mail_Catalog::label( 'call-booked' ), WPCPM_Mail_Catalog::module_of( 'call-booked' ) ), array( 'Call booked (no longer sent)', 'calls' ) );

// Each email of the Mentor calls area that says words of its own has an id of its own, named for who
// receives it; the two a group session sends its mentor and its students in the same words are one
// each, and the account decides who it is to. The five ids the area was sent under before 1.122.21
// keep their names with " (no longer sent)" after them, so the Log's Email field, which lists them
// beside the new names, tells the old from the new.
$calls = array();
foreach ( $emails as $id => $e ) {
	if ( 'calls' === $e['module'] ) {
		$calls[ $id ] = $e['label'] . ' / ' . ( '' === $e['audience'] ? 'the account decides' : $e['audience'] );
	}
}
ck(
	'the Mentor calls area names its five ids of before 1.122.21, each labeled as one of before, and the twenty emails it sends since, each with who receives it',
	$calls,
	array(
		'call-booked'                   => 'Call booked (no longer sent) / the account decides',
		'series-joined'                 => 'Joined a session series (no longer sent) / the account decides',
		'session-moved'                 => 'Group session moved (no longer sent) / the account decides',
		'call-cancelled'                => 'Call canceled (no longer sent) / the account decides',
		'call-reminder'                 => 'Call reminder (no longer sent) / the account decides',
		'call-booked-mentor'            => 'Call booked, to the mentor / mentor',
		'call-booked-mentor-no-link'    => 'Call booked, to a mentor with no meeting link / mentor',
		'call-booked-student'           => 'Call booked, to the student / student',
		'session-joined-mentor'         => 'Group session joined, to the mentor / mentor',
		'session-joined-mentor-no-link' => 'Group session joined, to a mentor with no meeting link / mentor',
		'session-joined-student'        => 'Group session joined, to the student / student',
		'series-joined-mentor'          => 'Session series joined, to the mentor / mentor',
		'series-joined-mentor-no-link'  => 'Session series joined, to a mentor with no meeting link / mentor',
		'series-joined-student'         => 'Session series joined, to the student / student',
		'session-moved-student'         => 'Group session moved, to the student / student',
		'session-moved-mentor'          => 'Group session moved, to the mentor / mentor',
		'session-left'                  => 'Left a group session, to the student / student',
		'session-released'              => 'Place on a group session released, to the student / student',
		'call-cancelled-mentor'         => 'Call canceled, to the mentor / mentor',
		'call-cancelled-mentor-away'    => 'Call canceled, to a mentor who is away that day / mentor',
		'call-cancelled-student'        => 'Call canceled, to the student / student',
		'session-cancelled'             => 'Group session canceled / the account decides',
		'call-reminder-mentor'          => 'Call reminder, to the mentor / mentor',
		'call-reminder-student'         => 'Call reminder, to the student / student',
		'session-reminder'              => 'Group session reminder / the account decides',
	)
);
ck(
	'and the Semester reports area\'s three ids are its three emails, as they were, with the one that lists the drafts of a day',
	array_map( function ( $id ) { return WPCPM_Mail_Catalog::get( $id ); }, array( 'report-drafted', 'report-approved', 'report-consent', 'reports-drafted' ) ),
	array(
		array( 'label' => 'Semester report drafted, to Administrators', 'module' => 'reports', 'audience' => 'administrator', 'test' => false ),
		array( 'label' => 'Semester report approved, to the institution', 'module' => 'reports', 'audience' => 'institution', 'test' => false ),
		array( 'label' => 'Consent for the semester report, to the student', 'module' => 'reports', 'audience' => 'student', 'test' => false ),
		array( 'label' => 'Semester reports drafted, to Administrators', 'module' => 'reports', 'audience' => 'administrator', 'test' => false ),
	)
);

// The Log's Email field lists every name, so two emails with the same words in it could not be told
// apart: the institution's and the sponsor's emails about an application or a Collaboration Agreement
// say whose they are (1.123.27), and no name is any other's.
$labels = array_column( $emails, 'label' );
ck( 'no two emails share a name', array_keys( array_filter( array_count_values( $labels ), function ( $count ) { return $count > 1; } ) ), array() );
ck(
	'and every institution email about an application, an upload, a reminder or a template says it is the institution\'s',
	array_map( function ( $id ) { return false !== stripos( WPCPM_Mail_Catalog::label( $id ), 'institution' ); }, array( 'institution-applied', 'institution-applied-no-call', 'institution-information', 'institution-declined', 'agreement-landed', 'agreement-landed-flagged', 'agreement-reminder', 'agreement-template' ) ),
	array_fill( 0, 8, true )
);

// Each email of the Institutions and the Sponsors areas that says words of its own has an id of its own
// since 1.122.22: the ids each area was sent under keep their emails, their names reading true of
// them, and six new ones name the emails that said other words under them (the acknowledgement with
// no call to book or whose logo was not kept, the upload the courtesy scan noticed something in, the
// revocation with nobody assigned) or another email altogether (the agreement put back in force,
// sent as an acceptance until then, and the request to sponsor a mentor, sent as a sponsor's
// interest). The institution's agreement emails are named for the Collaboration Agreement in full,
// and the sponsor's say who receives each, as the institution's do.
$named = array();
foreach ( $emails as $id => $e ) {
	if ( in_array( $e['module'], array( 'institutions', 'sponsors', 'events' ), true ) ) {
		$named[ $e['module'] ][ $id ] = $e['label'] . ' / ' . ( '' === $e['audience'] ? 'the account decides' : $e['audience'] );
	}
}
ck(
	'the Institutions area names its thirteen ids of before 1.122.22, the four emails of their own since, the invitation with no sender named, its own since 1.122.23, the five about a school\'s details of Institutions release 2, and the one that tells an Administrator an institution is assigned to them, and the two invitations of a tutor of Institutions release 1, and the Monday email of follow-ups due of release 2, each with who receives it',
	isset( $named['institutions'] ) ? $named['institutions'] : null,
	array(
		'institution-applied'          => 'Institution application received, to the applicant / applicant',
		'institution-applied-no-call'  => 'Institution application received, to an applicant with no call to book / applicant',
		'institution-application'      => 'New institution application, to Administrators / administrator',
		'institution-information'      => 'Question about an institution application / applicant',
		'institution-declined'         => 'Institution application declined / applicant',
		'institution-invite'           => 'Invitation to join an institution / institution',
		'institution-invite-no-sender' => 'Invitation to join an institution, with no sender named / institution',
		'institution-invite-tutor'     => 'Invitation to an institution as a tutor / institution',
		'institution-invite-tutor-no-sender' => 'Invitation to an institution as a tutor, with no sender named / institution',
		'agreement-received'           => 'Collaboration Agreement received, to the institution / institution',
		'agreement-landed'             => 'Collaboration Agreement uploaded by an institution, to Administrators / administrator',
		'agreement-landed-flagged'     => 'Collaboration Agreement uploaded by an institution with the scan\'s notes, to Administrators / administrator',
		'agreement-accepted'           => 'Collaboration Agreement accepted, to the institution / institution',
		'agreement-reinstated'         => 'Collaboration Agreement back in force, to the institution / institution',
		'agreement-returned'           => 'Collaboration Agreement returned with a note, to the institution / institution',
		'agreement-revoked'            => 'Collaboration Agreement taken out of force, to the institution / institution',
		'agreement-revoked-no-contact' => 'Collaboration Agreement taken out of force, to an institution nobody is assigned to / institution',
		'agreement-reminder'           => 'Collaboration Agreements from institutions waiting for review, to Administrators / administrator',
		'agreement-template'           => 'Collaboration Agreement for an institution could not be generated, to Administrators / administrator',
		'member-last'                  => 'Institution has no members left, to Administrators / administrator',
		'institution-details-saved'     => 'Institution details corrected, to Administrators / administrator',
		'institution-details-request'   => 'Institution asks to correct its details, to Administrators / administrator',
		'institution-details-approved'  => 'Correction of institution details approved, to the institution / institution',
		'institution-details-declined'  => 'Correction of institution details declined, to the institution / institution',
		'institution-details-withdrawn' => 'Institution withdrew its request to correct its details, to Administrators / administrator',
		'institution-assigned'          => 'Institution assigned, to the Administrator / administrator',
		'institution-follow-ups-weekly' => 'Institution follow-ups due this week, to the Administrator / administrator',
	)
);
ck(
	'and the Sponsors area its thirteen ids of before 1.122.22 and the two emails of their own since, and the two of a term\'s end; the low codes go to the sponsor\'s accounts and its Administrator in the same words, so the account decides',
	isset( $named['sponsors'] ) ? $named['sponsors'] : null,
	array(
		'sponsor-applied'              => 'Sponsor application received, to the applicant / applicant',
		'sponsor-applied-no-logo'      => 'Sponsor application received, to an applicant whose logo was not kept / applicant',
		'sponsor-application'          => 'New sponsor application, to Administrators / administrator',
		'sponsor-information'          => 'Question about a sponsor application / applicant',
		'sponsor-declined'             => 'Sponsor application declined / applicant',
		'sponsor-agreement-received'   => 'Collaboration Agreement received, to Administrators / administrator',
		'sponsor-agreement-accepted'   => 'Collaboration Agreement accepted, to the sponsor / sponsor',
		'sponsor-agreement-returned'   => 'Collaboration Agreement returned with a note, to the sponsor / sponsor',
		'sponsor-agreement-revoked'    => 'Collaboration Agreement taken out of force, to the sponsor / sponsor',
		'sponsor-agreement-reinstated' => 'Collaboration Agreement back in force, to the sponsor / sponsor',
		'sponsor-interest'             => 'Sponsor interest / administrator',
		'sponsor-mentor-interest'      => 'Request to sponsor a mentor / administrator',
		'offer-low-stock'              => 'Codes running low / the account decides',
		'claim-problem'                => 'Problem with a claimed code / administrator',
		'sponsor-post-returned'        => 'Sponsor post returned with a note / sponsor',
		'sponsor-offer-returned'       => 'Sponsor offer returned with a note / sponsor',
		'sponsor-term-ending'          => 'Sponsor term ending, to Administrators / administrator',
		'sponsor-term-ended'           => 'Sponsor term ended, to Administrators / administrator',
	)
);
// The Sponsor events area: an email to the people who join, leave or are on an event goes to
// students, mentors, institutions' contacts and Administrators in the same words, so the account
// decides; the program's own events have ids of their own, and so has what an Administrator did on a
// sponsor's behalf.
ck(
	'the Sponsor events area names its 27 emails, each with who receives it',
	isset( $named['events'] ) ? $named['events'] : null,
	array(
		'event-joined'               => 'Event joined, to the person who joined / the account decides',
		'event-joined-program'       => 'Program event joined, to the person who joined / the account decides',
		'event-left'                 => 'Event left, to the person who left / the account decides',
		'event-left-program'         => 'Program event left, to the person who left / the account decides',
		'event-changed'              => 'Event changed, to the people on it / the account decides',
		'event-changed-program'      => 'Program event changed, to the people on it / the account decides',
		'event-canceled'             => 'Event canceled, to the people on it / the account decides',
		'event-canceled-program'     => 'Program event canceled, to the people on it / the account decides',
		'event-reminder'             => 'Event reminder, to the people on it / the account decides',
		'event-reminder-program'     => 'Program event reminder, to the people on it / the account decides',
		'event-reminder-sponsor'     => 'Event reminder, to the sponsor / sponsor',
		'event-approved'             => 'Event approved, to the sponsor / sponsor',
		'event-returned'             => 'Event returned with a note, to the sponsor / sponsor',
		'event-returned-no-events'   => 'Event returned with a note, to a sponsor whose tier no longer includes events / sponsor',
		'event-canceled-with-note'   => 'Event canceled with a note, to the sponsor / sponsor',
		'event-changed-sponsor'      => 'Approved event changed, to the sponsor / sponsor',
		'event-changed-sponsor-for'  => 'Approved event changed by an Administrator, to the sponsor / sponsor',
		'event-canceled-sponsor'     => 'Approved event canceled, to the sponsor / sponsor',
		'event-canceled-sponsor-for' => 'Approved event canceled by an Administrator, to the sponsor / sponsor',
		'event-planned'              => 'Event planned by a sponsor, to Administrators / administrator',
		'event-planned-for'          => 'Event planned for a sponsor by an Administrator, to Administrators / administrator',
		'event-changed-waiting'      => 'Waiting event changed by its sponsor, to Administrators / administrator',
		'event-changed-waiting-for'  => 'Waiting event changed for a sponsor by an Administrator, to Administrators / administrator',
		'event-changed-approved'     => 'Approved event changed by its sponsor, to Administrators / administrator',
		'event-changed-approved-for' => 'Approved event changed for a sponsor by an Administrator, to Administrators / administrator',
		'event-canceled-by-sponsor'  => 'Event canceled by its sponsor, to Administrators / administrator',
		'event-canceled-for'         => 'Event canceled for a sponsor by an Administrator, to Administrators / administrator',
	)
);

ck( 'the last member leaving an institution is named, as the Administrators\' email it is', WPCPM_Mail_Catalog::get( 'member-last' ), array( 'label' => 'Institution has no members left, to Administrators', 'module' => 'institutions', 'audience' => 'administrator', 'test' => false ) );

// The Mentor applications area (1.122.31): the four emails to the person who applied to mentor and the
// Administrators' notice. The four go to somebody with no account, so they are the applicant's, as
// the other two forms' are: a preview names no dashboard for them, and the Log lists them as an
// applicant's.
ck(
	'the Mentor applications area names its seven emails, each with who receives it',
	array_map(
		function ( $e ) {
			return $e['label'] . ' / ' . $e['audience'];
		},
		array_filter(
			$emails,
			function ( $e ) {
				return 'mentor-applications' === $e['module'];
			}
		)
	),
	array(
		'mentor-application-received' => 'Mentor application received, to the applicant / applicant',
		'mentor-selected'             => 'Mentor application approved: the mentors\' course / applicant',
		'mentor-course-reminder'      => 'Reminder of the mentors\' course, to an approved applicant / applicant',
		'mentor-closing-reminder'     => 'Mentor application closes soon, to an approved applicant / applicant',
		'mentor-more-information'     => 'More information asked of a mentor applicant / applicant',
		'mentor-declined'             => 'Mentor application declined / applicant',
		'mentor-application-notice'   => 'New mentor application, to Administrators / administrator',
	)
);

// The Student registrations area (1.123.54): three emails to the address a registration gave, which has
// no account of its own to ask, so the Log lists them as an applicant's; and the fourth, the link that confirms
// the address, sent once the site keeps the students' record or while it is frozen for the move.
ck(
	'the Student registrations area names its four emails, each with who receives it',
	array_map(
		function ( $e ) {
			return $e['label'] . ' / ' . $e['audience'];
		},
		array_filter(
			$emails,
			function ( $e ) {
				return 'student-registrations' === $e['module'];
			}
		)
	),
	array(
		'student-registration-received' => 'Student registration received, to the student / applicant',
		'student-registration-account'  => 'Student registration from an address with an account / applicant',
		'student-registration-already'  => 'Student registration from an address already registered / applicant',
		'student-registration-confirm'  => 'Confirm the address of a student registration, to the student / applicant',
	)
);

// The Student interests area (1.123.64): the acknowledgement to a student who sent the student
// interest form, who has no account, and the Administrators' notice of a new interest.
ck(
	'the Student interests area names its two emails, each with who receives it',
	array_map(
		function ( $e ) {
			return $e['label'] . ' / ' . $e['audience'];
		},
		array_filter(
			$emails,
			function ( $e ) {
				return 'student-interests' === $e['module'];
			}
		)
	),
	array(
		'student-interest-received' => 'Student interest received, to the student / applicant',
		'student-interest-notice'   => 'New student interest, to Administrators / administrator',
	)
);

// The Quiet students area (1.123.60): the reminder to the student, the digest to the mentor, the Monday
// list to the Administrator.
ck(
	'the Quiet students area names its three emails, each with who receives it',
	array_map(
		function ( $e ) {
			return $e['label'] . ' / ' . $e['audience'];
		},
		array_filter(
			$emails,
			function ( $e ) {
				return 'students' === $e['module'];
			}
		)
	),
	array(
		'student-quiet-student' => 'Quiet student reminder, to the student / student',
		'student-quiet-mentor'  => 'Quiet students, to the mentor / mentor',
		'student-quiet-weekly'  => 'Quiet students this week, to the Administrator / administrator',
	)
);

ck(
	'the Invitations area holds the mentor\'s email about a new student, to the mentor, right after the mentor\'s invitation',
	array( WPCPM_Mail_Catalog::get( 'student-assigned-mentor' ), array_slice( array_keys( array_filter( $emails, function ( $e ) { return 'invitations' === $e['module']; } ) ), 0, 3 ) ),
	array(
		array( 'label' => 'Student assigned, to the mentor', 'module' => 'invitations', 'audience' => 'mentor', 'test' => false ),
		array( 'invite-student', 'invite-mentor', 'student-assigned-mentor' ),
	)
);

// The Enrollments area: the emails the site sends about a student's enrollment once it keeps the
// students' record. One welcome for each live track, in the tracks' order, named for the track as the
// program map names it; then the three leaving notices, the certificate and the Administrators' notice
// of a new registration. A compiled track with no key is no live track and has no welcome.
$enrollments = array_keys( array_filter( $emails, function ( $e ) { return 'enrollments' === $e['module']; } ) );
ck(
	'the Enrollments area holds a welcome for each live track, in the tracks\' order, then its five emails, and no welcome of a track with no key',
	array( $enrollments, in_array( 'enrollment-welcome-', array_keys( $emails ), true ) ),
	array( array( 'enrollment-welcome-track-a', 'enrollment-welcome-track-b', 'enrollment-not-moving-forward', 'enrollment-dropped-out', 'enrollment-withdrawn', 'enrollment-certificate', 'enrollment-registered' ), false )
);
ck(
	'a welcome is named for its track, byte for byte, in the Enrollments area, to the student, and is no test',
	array( WPCPM_Mail_Catalog::get( 'enrollment-welcome-track-b' ), WPCPM_Mail_Catalog::label( 'enrollment-welcome-track-a' ) ),
	array( array( 'label' => 'Track welcome: Pădure Înaltă, to the student', 'module' => 'enrollments', 'audience' => 'student', 'test' => false ), 'Track welcome: Track A, to the student' )
);
ck(
	'and the five emails of the area are named, each with who receives it: the new registration goes to Administrators, the rest to the student',
	array_map(
		function ( $id ) {
			$e = WPCPM_Mail_Catalog::get( $id );
			return null === $e ? null : $e['label'] . ' / ' . $e['module'] . ' / ' . $e['audience'] . ' / ' . ( $e['test'] ? 'test' : 'sent' );
		},
		array( 'enrollment-not-moving-forward', 'enrollment-dropped-out', 'enrollment-withdrawn', 'enrollment-certificate', 'enrollment-registered' )
	),
	array(
		'Not continuing, to the student / enrollments / student / sent',
		'Dropped out, to the student / enrollments / student / sent',
		'Withdrawal, to the student / enrollments / student / sent',
		'Certificate, to the student / enrollments / student / sent',
		'New student registered, to Administrators / enrollments / administrator / sent',
	)
);
// Every other area is as it was: the catalog with the Enrollments area left out is, entry for entry and
// in its order, the catalog as it stood before the area came (its var_export(), taken on that code).
// The email that asks a student to confirm the address of a registration came after that recording, so
// it is left out of it too, and so are the two reminders of the mentors' course and the Monday email of
// applications, an area of its own, the second version of a canceled call's email to the mentor, and the one email of the
// drafts of a day.
$others = array_filter( $emails, function ( $e, $id ) { return ! in_array( $e['module'], array( 'enrollments', 'all-applications' ), true ) && ! in_array( $id, array( 'student-registration-confirm', 'call-cancelled-mentor-away', 'mentor-course-reminder', 'mentor-closing-reminder', 'reports-drafted' ), true ); }, ARRAY_FILTER_USE_BOTH );
// The email to an approved applicant has its name of 1.123.174; the recording had the one before.
$others['mentor-selected']['label'] = 'Selected to mentor: the mentors\' course';
ck( 'every email of every other area keeps its id, its place, its name, its area and its audience', array( count( $others ), md5( var_export( $others, true ) ) ), array( 144, '64c3e2b94437b5dcd4f0d1bbbd9c0ebc' ) );

// The catalog is loaded alone by many suites, with neither the tracks nor the program map: read so, in
// a process of its own, the area holds its five emails and no welcome, and nothing fails. And with the
// two classes there but a track the program map does not name, its welcome takes the track's own name.
$alone = function ( $classes ) {
	$script = 'define( "ABSPATH", "/" ); function __( $s, $d = null ) { return $s; } function apply_filters( $h, $v ) { return $v; } '
		. $classes
		. ' require ' . var_export( realpath( __DIR__ . '/../includes/mail/class-wpcpm-mail-catalog.php' ), true ) . ';'
		. ' $out = array(); foreach ( WPCPM_Mail_Catalog::emails() as $id => $e ) { if ( "enrollments" === $e["module"] ) { $out[ $id ] = $e["label"]; } } echo json_encode( $out );';
	$output = shell_exec( escapeshellarg( PHP_BINARY ) . ' -d display_errors=stderr -r ' . escapeshellarg( $script ) . ' 2>/dev/null' );
	return json_decode( (string) $output, true );
};
ck(
	'the catalog read alone lists the Enrollments area\'s five emails and no welcome',
	array_keys( (array) $alone( '' ) ),
	array( 'enrollment-not-moving-forward', 'enrollment-dropped-out', 'enrollment-withdrawn', 'enrollment-certificate', 'enrollment-registered' )
);
ck(
	'and with the tracks but not the program map, no welcome either',
	array_keys( (array) $alone( 'final class WPCPM_Tracks { public static function live() { return array( "In Track A" => array( "key" => "track-a", "label" => "Track A" ) ); } }' ) ),
	array( 'enrollment-not-moving-forward', 'enrollment-dropped-out', 'enrollment-withdrawn', 'enrollment-certificate', 'enrollment-registered' )
);
ck(
	'a live track the program map does not name is welcomed under its own compiled name',
	array_slice( (array) $alone( 'final class WPCPM_Tracks { public static function live() { return array( "In Track A" => array( "key" => "track-a", "label" => "Track A as compiled" ) ); } } final class WPCPM_Program { public static function labels() { return array(); } }' ), 0, 1, true ),
	array( 'enrollment-welcome-track-a' => 'Track welcome: Track A as compiled, to the student' )
);

// The list is kept for the request, and forgotten when the tracks forget theirs: a request that
// publishes a track and then sends its welcome finds the welcome in the catalog, so the Log names it.
// Read in a process of its own, with the real tracks and program classes over a stood-in option: the catalog read,
// the tracks changed, read again (the kept list stands), then the tracks flushed and read again.
$flushed_script = <<<'PHP'
define( 'ABSPATH', '/' );
function __( $s, $d = null ) { return $s; }
function apply_filters( $h, $v ) { return $v; }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
require PROGRAM_FILE;
require TRACKS_FILE;
require CATALOG_FILE;
$welcomes = function () {
	return array_values( array_filter( array_keys( WPCPM_Mail_Catalog::emails() ), function ( $id ) { return 0 === strpos( $id, 'enrollment-welcome-' ); } ) );
};
$GLOBALS['opts'] = array( WPCPM_Tracks::OPT_TRACKS => array( 'In Track A' => array( 'key' => 'track-a', 'label' => 'Track A' ), 'In Track B' => array( 'key' => 'track-b', 'label' => 'Track B' ) ) );
$out = array( $welcomes() );
$GLOBALS['opts'][ WPCPM_Tracks::OPT_TRACKS ] = array( 'In Track C' => array( 'key' => 'track-c', 'label' => 'Track C' ) );
$out[] = $welcomes();
WPCPM_Tracks::flush();
$out[] = $welcomes();
echo json_encode( $out );
PHP;
$flushed_script = strtr(
	$flushed_script,
	array(
		'PROGRAM_FILE' => var_export( realpath( __DIR__ . '/../includes/class-wpcpm-program.php' ), true ),
		'TRACKS_FILE'  => var_export( realpath( __DIR__ . '/../includes/tracks/class-wpcpm-tracks.php' ), true ),
		'CATALOG_FILE' => var_export( realpath( __DIR__ . '/../includes/mail/class-wpcpm-mail-catalog.php' ), true ),
	)
);
ck(
	'the catalog keeps its list through a change of the tracks, and forgets it when the tracks are flushed: the new track\'s welcome is there and the old ones are gone',
	json_decode( (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' -d display_errors=stderr -r ' . escapeshellarg( $flushed_script ) . ' 2>/dev/null' ), true ),
	array(
		array( 'enrollment-welcome-track-a', 'enrollment-welcome-track-b' ),
		array( 'enrollment-welcome-track-a', 'enrollment-welcome-track-b' ),
		array( 'enrollment-welcome-track-c' ),
	)
);

// The template registry knows the area and its file, which defines its emails: the registry requires
// the file of every area it lists. Read as the registry reads it, in a scope of its own.
$enrollments_file = __DIR__ . '/../includes/mail/templates/enrollments.php';
ck(
	'the template registry lists the Enrollments area with its file, which exists and returns an array',
	array( WPCPM_Mail_Templates::AREAS['enrollments'] ?? null, is_file( $enrollments_file ), is_file( $enrollments_file ) ? is_array( ( static function ( $path ) { return require $path; } )( $enrollments_file ) ) : false ),
	array( 'enrollments', true, true )
);

ck( 'the areas are the ones the Log lists, in its order, the Sponsor events after the Sponsors, the Mentor applications after them, the applications of every kind after those (1.123.169), the Student registrations, the Enrollments after them, the Student interests after those (1.123.64), the Quiet students after them and Need help? (1.123.103) after those', array_values( WPCPM_Mail_Catalog::modules() ), array( 'Invitations', 'Mentor calls', 'Institutions', 'Semester reports', 'Sponsors', 'Sponsor events', 'Mentor applications', 'All applications', 'Student registrations', 'Enrollments', 'Student interests', 'Quiet students', 'Need help?', 'WordPress', 'Two Factor', 'Other' ) );

// Every context the plugin hands the mail layer, read from the source: a literal, or a constant the
// same file declares, as the second argument of send(), send_to() and mail_members(), the first of
// notify_managers() (called directly or through call_user_func()), the third of mail_manager() or
// its default, and the two built from a kind.
$contexts = array();
foreach ( array_merge( glob( __DIR__ . '/../includes/*.php' ), glob( __DIR__ . '/../includes/*/*.php' ) ) as $file ) {
	$src = (string) file_get_contents( $file );
	preg_match_all( "/const\s+(\w+)\s*=\s*'([a-z0-9-]+)'\s*;/", $src, $c, PREG_SET_ORDER );
	$consts = array_column( $c, 2, 1 );
	$arg    = "(?:'([a-z0-9-]+)'|self::(\w+))\s*[,)]";
	foreach ( array( "/(?:WPCPM_Mail|self)::send(?:_to)?\(\s*[^,]+,\s*$arg/", "/mail_members\(\s*[^,]+,\s*$arg/", "/notify_managers(?:\(|'\s*\),)\s*$arg/", "/mail_manager\(\s*[^,]+,\s*[^,]+,\s*$arg/" ) as $pattern ) {
		preg_match_all( $pattern, $src, $m, PREG_SET_ORDER );
		foreach ( $m as $hit ) {
			$contexts[ ! empty( $hit[1] ) ? $hit[1] : ( isset( $consts[ $hit[2] ] ) ? $consts[ $hit[2] ] : 'unresolved:' . $hit[2] ) ] = true;
		}
	}
	if ( preg_match( '/mail_manager\(\s*[^,()]+,\s*\$\w+\s*\)/', $src ) ) {
		$contexts['sponsor-interest'] = true;
	}
	if ( false !== strpos( $src, "'invite-' . " ) ) {
		foreach ( array( 'student', 'mentor', 'institution', 'sponsor' ) as $k ) {
			$contexts[ 'invite-' . $k ] = true;
		}
	}
	if ( false !== strpos( $src, "'test-' . " ) ) {
		$contexts['test- built from a kind'] = true;
	}
}
$missing = array_values( array_diff( array_keys( $contexts ), array_keys( $emails ) ) );
sort( $missing );
ck( 'every context the source passes to the mail layer is in the catalog', $missing, array() );
ck( 'and the scan found all 46 of them (it is not reading nothing), the mentor\'s "Student assigned" email among them since its sender landed, the mentor application form\'s two among them since 1.122.31, the offer returned with a note since 1.123.18, the three Quiet students emails since 1.123.60 and the student interest form\'s two since 1.123.64, the assignment\'s since Institutions off Airtable release 1, the Monday email of follow-ups due since release 2, the mentor\'s email of a student\'s question since 1.123.103, the email that asks a student to confirm the address of a registration, the Monday email of applications that wait too long since 1.123.169; the institution\'s invitation is set from a choice between two ids since 1.122.23, and read from the registry\'s files below; the one email of the drafts of a day since 1.123.182', count( $contexts ), 49 );

// The template registry's ids, read from its definition files as each file writes them: one at the
// start of each line of the array the file returns. An invitation is named by its template's id,
// and one of them, the institution invitation for an agreement on file, is set from a choice
// between two ids rather than passed as a literal the scan above can read; so, since 1.122.22, is
// each email of the Institutions and the Sponsors that says other words in one case than in another
// (the acknowledgement with or without a call to book, or with its logo kept or not; the upload with
// the scan's notes or none; the revocation with a country contact or none), and, since 1.122.23, the
// institution's invitation, with its inviter named or with nobody to name; so the registry's files
// are where both of each two are read.
$templates = array();
foreach ( glob( __DIR__ . '/../includes/mail/templates/*.php' ) as $file ) {
	$source = (string) file_get_contents( $file );
	preg_match_all( "/^\t'([a-z0-9-]+)'\s*=>\s*array\(/m", $source, $t );
	$templates = array_merge( $templates, $t[1] );
	// The Enrollments' file ships one welcome and copies it under an id of its own for each live track,
	// built from the track's key, so its welcomes are the stood-in tracks' with a key.
	if ( false !== strpos( $source, "'enrollment-welcome-' . " ) ) {
		foreach ( WPCPM_Tracks::live() as $row ) {
			if ( isset( $row['key'] ) && '' !== (string) $row['key'] ) {
				$templates[] = 'enrollment-welcome-' . $row['key'];
			}
		}
	}
}
ck( 'every template the registry defines is in the catalog', array_values( array_diff( $templates, array_keys( $emails ) ) ), array() );
// The four samples Settings > Mail sent until 1.122.19, and the five ids the Mentor calls were sent
// under until 1.122.21, stay in the catalog, so the Log names the rows they left, which it keeps for
// 30 days; nothing sends them now: Send me a test logs a test under its template's own id, and each
// email of the Mentor calls is sent under its own template's.
$retired    = array( 'test-student', 'test-mentor', 'test-institution', 'test-sponsor', 'call-booked', 'series-joined', 'session-moved', 'call-cancelled', 'call-reminder' );
$plugin_ids = array_values( array_diff( array_keys( array_filter( $emails, function ( $e ) { return ! in_array( $e['module'], array( 'wordpress', 'two-factor' ), true ); } ) ), $retired ) );
$sent_ids   = array_unique( array_merge( array_keys( $contexts ), $templates ) );
sort( $plugin_ids );
sort( $sent_ids );
ck( 'and every email of the plugin\'s the catalog names is one the source sends or a template the registry holds, but the four samples Settings > Mail sent before 1.122.19, the five Mentor calls ids of before 1.122.21, the Enrollments area\'s emails among them', $plugin_ids, $sent_ids );
ck( 'which nothing sends any more', array_values( array_intersect( $retired, $sent_ids ) ), array() );

$filters = WPCPM_Mail_Catalog::wordpress_filters();
$unnamed = array_values( array_diff( array_values( $filters ), array_keys( $emails ) ) );
ck( 'every WordPress and Two Factor filter names an email the catalog has', $unnamed, array() );
ck( 'and every WordPress and Two Factor email the catalog has is named by one', array_values( array_diff( array_keys( array_filter( $emails, function ( $e ) { return in_array( $e['module'], array( 'wordpress', 'two-factor' ), true ); } ) ), array_values( $filters ) ) ), array() );
ck( 'the Two Factor sign-in code is named by its subject filter', isset( $filters['two_factor_token_email_subject'] ) ? $filters['two_factor_token_email_subject'] : '', 'two-factor-code' );
ck( 'WordPress\'s password reset is named', isset( $filters['retrieve_password_notification_email'] ) ? $filters['retrieve_password_notification_email'] : '', 'wp-password-reset' );
ck(
	'and so are the erasure, the confirmed request and the background update details',
	array( $filters['user_erasure_fulfillment_email_content'] ?? '', $filters['user_request_confirmed_email_content'] ?? '', $filters['automatic_updates_debug_email'] ?? '' ),
	array( 'wp-personal-data-erased', 'wp-personal-data-request-confirmed', 'wp-updates-debug' )
);

$text = (string) file_get_contents( __DIR__ . '/../includes/mail/class-wpcpm-mail-catalog.php' );
ck( 'no em or en dash in the catalog', preg_match( '/\x{2013}|\x{2014}/u', $text ), 0 );
ck( 'and no label says module', array_values( array_filter( array_merge( array_column( $emails, 'label' ), array_values( WPCPM_Mail_Catalog::modules() ), array_values( WPCPM_Mail_Catalog::types() ) ), function ( $l ) { return 1 === preg_match( '/\bmodules?\b/i', $l ); } ) ), array() );

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILURE(S)', $fails ) : 'ALL PASS', $total );

exit( $fails ? 1 : 0 );
