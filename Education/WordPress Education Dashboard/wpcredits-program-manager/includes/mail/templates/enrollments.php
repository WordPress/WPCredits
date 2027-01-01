<?php
/**
 * The Enrollments area's emails, as the template registry ships them.
 *
 * Read by `WPCPM_Mail_Templates::all()`, which adds each email's name, area and audience from the
 * catalog (`WPCPM_Mail_Catalog::MODULE_ENROLLMENTS`). They are the emails the site sends about a
 * student's enrollment once it keeps the students' record: a welcome for each live track, the three
 * leaving notices, the certificate and the Administrators' notice of a new registration.
 *
 * These texts are the plugin's starting words, which their owner reads and completes in
 * Emails, on the Administrator Dashboard. Every welcome ships the same words: the file defines one welcome and copies it under
 * an id of its own for each live track, `enrollment-welcome-` and the track's key, as the catalog
 * names them. The tracks are read only when their class is loaded, so with none no welcome is defined
 * and the five others always are. `{private_links}` is a line of its own, empty as shipped, where the
 * owner of the texts adds the private links of the program: the shipped text holds no link but the
 * course, the Student Report Card and the track's course invitation link (`WPCPM_Track_Invites`), which
 * are filled; the invitation link and its line go for a track that has none.
 *
 * The student's first name, the student's name and the mentor's address go in a body alone, never in
 * a subject, which the mail log keeps. No text carries a reason, a note or an answer.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Every placeholder an email of the area may have: what each means and its example, an invented value or
// a function that works one out from the site when a preview or a test asks for it.
// An email takes the ones it uses (`$wpcpm_take`).
$wpcpm_placeholders = static function () {
	return array(
		'first_name'         => array(
			'means'     => __( 'The student\'s first name, as the enrollment holds it. Left out, with the greeting, when there is none. It goes in the body, never in the subject, which the mail log keeps.', 'wpcredits-program-manager' ),
			'example'   => 'Ada',
			'body_only' => true,
		),
		'track_name'         => array(
			'means'   => __( 'The track\'s name.', 'wpcredits-program-manager' ),
			'example' => 'Track A',
		),
		'course_link'        => array(
			'means'   => __( 'The track\'s course on Learn WordPress. It is the email\'s point, so the email needs it.', 'wpcredits-program-manager' ),
			'example' => 'https://learn.wordpress.org/course/example/',
		),
		'report_card_link'   => array(
			'means'   => __( 'The student\'s Student Report Card.', 'wpcredits-program-manager' ),
			// The site's own page while it is published, so a preview or a test names it once and the
			// footer leaves its dashboard line out; an invented address on a site with none.
			'example' => static function () {
				$page = WPCPM_Mail_Templates::page_of_type( WPCPM_Mail_Catalog::TYPE_STUDENT );

				return '' !== $page ? $page : 'https://example.org/student-report-card/';
			},
		),
		'mentor_name'        => array(
			'means'   => __( 'The mentor\'s name. Left out, with its sentence, when there is no mentor.', 'wpcredits-program-manager' ),
			'example' => 'Mentor A',
		),
		'mentor_email'       => array(
			'means'     => __( 'The mentor\'s email address. Left out, with its sentence, when there is no mentor.', 'wpcredits-program-manager' ),
			'example'   => 'mentor-a@example.org',
			'body_only' => true,
		),
		'private_links'      => array(
			'means'   => __( 'The private links an Administrator adds here, under Emails on the Administrator Dashboard. Empty as the plugin ships it.', 'wpcredits-program-manager' ),
			'example' => '',
		),
		// Whoever holds the link joins the course's group, and the mail log keeps every subject: in a body alone.
		'course_invite_link' => array(
			'means'     => __( 'The private join link of the course group of the student\'s track, typed on the track\'s page in the Track Builder. Empty for a track without one, which leaves its line out.', 'wpcredits-program-manager' ),
			'example'   => 'https://example.test/course-group-invite/',
			'body_only' => true,
		),
		'institution_name'   => array(
			'means'   => __( 'The institution of the enrollment. Left out, with its sentence, when there is none.', 'wpcredits-program-manager' ),
			'example' => 'School A',
		),
		'graduation_date'    => array(
			'means'   => __( 'The day the student graduated.', 'wpcredits-program-manager' ),
			'example' => 'December 20, 2026',
		),
		'student_name'       => array(
			'means'     => __( 'The student\'s name, as they typed it on the form. Left out, with its sentence, when there is none. It goes in the body, never in the subject, which the mail log keeps.', 'wpcredits-program-manager' ),
			'example'   => 'Student A',
			'body_only' => true,
		),
		'queue_link'         => array(
			'means'   => __( 'The registration on the Students view of the Administrator Dashboard. It is the email\'s point, so the email needs it.', 'wpcredits-program-manager' ),
			'example' => static function () {
				$page = WPCPM_Mail_Templates::page_of_type( WPCPM_Mail_Catalog::TYPE_ADMIN );

				return '' !== $page ? $page : 'https://example.org/administrator-dashboard/';
			},
		),
	);
};

// The placeholders one email has, in the order given, those named in `$required` required.
$wpcpm_take = static function ( array $names, array $required ) use ( $wpcpm_placeholders ) {
	$all = $wpcpm_placeholders();
	$out = array();

	foreach ( $names as $name ) {
		$out[ $name ] = array(
			'means'     => $all[ $name ]['means'],
			'example'   => $all[ $name ]['example'],
			'required'  => in_array( $name, $required, true ),
			'body_only' => ! empty( $all[ $name ]['body_only'] ),
		);
	}

	return $out;
};

// A body: its paragraphs, a blank line between each two.
$wpcpm_body = static function ( array $paragraphs ) {
	return implode( "\n\n", $paragraphs );
};

// The opening every email to the student has. The name is optional in each, so the greeting goes with it when a record
// has none, rather than greet nobody.
$wpcpm_hi = sprintf(
	/* translators: %s: the student's first name. */
	__( 'Hi %s,', 'wpcredits-program-manager' ),
	'{first_name}'
);

// The one welcome, which every live track's welcome copies.
$wpcpm_welcome = array(
	'trigger'      => __( 'When an enrollment made or enrolled after the move is first Enrolled with a mentor, or when an Administrator sends it: to the student.', 'wpcredits-program-manager' ),
	'subject'      => sprintf(
		/* translators: %s: the track's name. */
		__( 'Welcome to %s - WordPress Credits Program', 'wpcredits-program-manager' ),
		'{track_name}'
	),
	'body'         => $wpcpm_body(
		array(
			$wpcpm_hi,
			sprintf(
				/* translators: 1: the track's name, 2: the link to the track's course. */
				__( 'Welcome to the WordPress Credits Program. You are enrolled in %1$s, and your course is ready: %2$s', 'wpcredits-program-manager' ),
				'{track_name}',
				'{course_link}'
			),
			// The private link that joins the course's group (#298), under a line of its own; both go for a track without one.
			/* translators: The line above the private link that joins the student's course group on Learn WordPress. Keep the colon at the end; the site leaves this line out with the address under it for a track that has no such link. */
			__( 'Join your course on Learn WordPress:', 'wpcredits-program-manager' ) . "\n" . '{course_invite_link}',
			sprintf(
				/* translators: 1: the mentor's name, 2: the mentor's email address. Keep the two sentences apart: each is left out when its value is empty. */
				__( 'Your mentor is %1$s. You can write to them at %2$s.', 'wpcredits-program-manager' ),
				'{mentor_name}',
				'{mentor_email}'
			),
			sprintf(
				/* translators: %s: the link to the student's Student Report Card. */
				__( 'Keep your Student Report Card up to date as you go: %s', 'wpcredits-program-manager' ),
				'{report_card_link}'
			),
			'{private_links}',
			__( 'If you have any questions, reply to this email.', 'wpcredits-program-manager' ),
		)
	),
	'placeholders' => $wpcpm_take(
		array( 'first_name', 'track_name', 'course_link', 'course_invite_link', 'report_card_link', 'mentor_name', 'mentor_email', 'private_links' ),
		array( 'track_name', 'course_link', 'report_card_link' )
	),
);

// A welcome for each live track with a key, in the tracks' order, as the catalog names them.
$wpcpm_welcomes = array();

if ( class_exists( 'WPCPM_Tracks' ) ) {
	foreach ( (array) WPCPM_Tracks::live() as $wpcpm_row ) {
		$wpcpm_key = is_array( $wpcpm_row ) && isset( $wpcpm_row['key'] ) ? (string) $wpcpm_row['key'] : '';

		if ( '' !== $wpcpm_key ) {
			$wpcpm_welcomes[ 'enrollment-welcome-' . $wpcpm_key ] = $wpcpm_welcome;
		}
	}
}

// The line every leaving notice ends its news with: the institution was told. Left out when there is
// no institution.
$wpcpm_told = sprintf(
	/* translators: %s: the institution's name. */
	__( 'We have let %s know.', 'wpcredits-program-manager' ),
	'{institution_name}'
);

return $wpcpm_welcomes + array(
	'enrollment-not-moving-forward' => array(
		'trigger'      => __( 'When an enrollment moves to Not continuing: to the student, with the institution\'s contacts and the tutor in copy.', 'wpcredits-program-manager' ),
		'subject'      => sprintf(
			/* translators: %s: the track's name. */
			__( 'Your place in %s - WordPress Credits Program', 'wpcredits-program-manager' ),
			'{track_name}'
		),
		'body'         => $wpcpm_body(
			array(
				$wpcpm_hi,
				sprintf(
					/* translators: %s: the track's name. */
					__( 'You are not continuing in %s this time.', 'wpcredits-program-manager' ),
					'{track_name}'
				) . ' ' . $wpcpm_told,
				__( 'If you think this is a mistake, or would like to join again later, reply to this email.', 'wpcredits-program-manager' ),
			)
		),
		'placeholders' => $wpcpm_take( array( 'first_name', 'track_name', 'institution_name' ), array( 'track_name' ) ),
	),
	'enrollment-dropped-out'        => array(
		'trigger'      => __( 'When an enrollment moves to Dropped out for any reason but a withdrawal: to the student, with the institution\'s contacts and the tutor in copy.', 'wpcredits-program-manager' ),
		'subject'      => sprintf(
			/* translators: %s: the track's name. */
			__( 'You have left %s - WordPress Credits Program', 'wpcredits-program-manager' ),
			'{track_name}'
		),
		'body'         => $wpcpm_body(
			array(
				$wpcpm_hi,
				sprintf(
					/* translators: %s: the track's name. */
					__( 'We have recorded that you left %s.', 'wpcredits-program-manager' ),
					'{track_name}'
				) . ' ' . $wpcpm_told,
				__( 'If you would like to come back, reply to this email.', 'wpcredits-program-manager' ),
			)
		),
		'placeholders' => $wpcpm_take( array( 'first_name', 'track_name', 'institution_name' ), array( 'track_name' ) ),
	),
	'enrollment-withdrawn'          => array(
		'trigger'      => __( 'When an enrollment moves to Dropped out with the reason Withdrew: to the student, with the institution\'s contacts and the tutor in copy.', 'wpcredits-program-manager' ),
		'subject'      => sprintf(
			/* translators: %s: the track's name. */
			__( 'Your withdrawal from %s - WordPress Credits Program', 'wpcredits-program-manager' ),
			'{track_name}'
		),
		'body'         => $wpcpm_body(
			array(
				$wpcpm_hi,
				sprintf(
					/* translators: %s: the track's name. */
					__( 'We have recorded your withdrawal from %s.', 'wpcredits-program-manager' ),
					'{track_name}'
				) . ' ' . $wpcpm_told,
				__( 'If you change your mind, reply to this email.', 'wpcredits-program-manager' ),
			)
		),
		'placeholders' => $wpcpm_take( array( 'first_name', 'track_name', 'institution_name' ), array( 'track_name' ) ),
	),
	'enrollment-certificate'        => array(
		'trigger'      => __( 'When an enrollment becomes Graduated on its day: to the student, with the mentor in copy.', 'wpcredits-program-manager' ),
		'subject'      => sprintf(
			/* translators: %s: the track's name. */
			__( 'Your certificate for %s - WordPress Credits Program', 'wpcredits-program-manager' ),
			'{track_name}'
		),
		'body'         => $wpcpm_body(
			array(
				$wpcpm_hi,
				sprintf(
					/* translators: 1: the track's name, 2: the day the student graduated. */
					__( 'Congratulations: you graduated from %1$s on %2$s.', 'wpcredits-program-manager' ),
					'{track_name}',
					'{graduation_date}'
				),
				sprintf(
					/* translators: %s: the link to the student's Student Report Card. */
					__( 'Your certificate code is on your Student Report Card: %s', 'wpcredits-program-manager' ),
					'{report_card_link}'
				),
				sprintf(
					/* translators: %s: the mentor's name. */
					__( 'Your mentor, %s, is copied on this email.', 'wpcredits-program-manager' ),
					'{mentor_name}'
				),
			)
		),
		'placeholders' => $wpcpm_take( array( 'first_name', 'track_name', 'graduation_date', 'report_card_link', 'mentor_name' ), array( 'track_name', 'graduation_date' ) ),
	),
	'enrollment-registered'         => array(
		'trigger'      => __( 'When a registration made on the site waits for a decision: to the institution\'s own Administrator, else to the one of its area, else to every Administrator.', 'wpcredits-program-manager' ),
		'subject'      => __( 'New student registered - WordPress Credits Program', 'wpcredits-program-manager' ),
		'body'         => $wpcpm_body(
			array(
				sprintf(
					/* translators: %s: the student's name, as they typed it. */
					__( 'A student registered and waits for a decision: %s.', 'wpcredits-program-manager' ),
					'{student_name}'
				),
				sprintf(
					/* translators: %s: the institution's name. */
					__( 'Institution: %s.', 'wpcredits-program-manager' ),
					'{institution_name}'
				),
				sprintf(
					/* translators: %s: the track's name, or "Not sure yet". */
					__( 'Track the student asked for: %s.', 'wpcredits-program-manager' ),
					'{track_name}'
				),
				sprintf(
					/* translators: %s: the link to the registration on the Administrator Dashboard. */
					__( 'Open the registration: %s', 'wpcredits-program-manager' ),
					'{queue_link}'
				),
			)
		),
		'placeholders' => $wpcpm_take( array( 'student_name', 'institution_name', 'track_name', 'queue_link' ), array( 'queue_link' ) ),
	),
);
