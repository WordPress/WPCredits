<?php
/**
 * Every email the site can edit, one by one, on the Emails pages of the Administrator Dashboard.
 *
 * bin/test-emails-view.php checks how the list works and bin/test-email-page-view.php how one email's page does. This suite
 * goes through the emails themselves:
 *
 * - **The list** names every one of them, in the group of the people it goes to, with the sentence that says what sends it.
 *   Each notice to Administrators names its list on the **Who is emailed** card.
 * - **Each email's page and its test** are filled with its example values, each where the text puts it, and end with the
 *   footer of the people it goes to: the signature, the site's address, their own dashboard unless the text names it
 *   already, and the closing line.
 * - **What a save refuses**: a text without a placeholder its email needs, such as a call's time or a link that carries a
 *   secret, and one with a placeholder in the subject that goes in the body alone, since the log keeps the subject. For
 *   every such placeholder of the institutions', the sponsors' and the events' emails.
 * - **What an example has to get right**: a call tomorrow at 3 pm on the clock of the Administrator who looks, and a date
 *   on the site's clock, whichever side of the date line the Administrator is on.
 *
 * Run from the plugin root:  php bin/test-emails-templates.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/emails-world.php';

new_administrator();

/** The email's page, or, with `edit`, its boxes. */
function email_page( $id, $edit = false ) {
	return page( array( 'wpcpm_emails_one' => $id ) + ( $edit ? array( 'wpcpm_emails_do' => 'edit' ) : array() ) );
}

/** A text as the checks compare it: decoded, each line break one character. */
function plain( $text ) {
	return str_replace( array( "\r\n", "\r" ), "\n", html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5 ) );
}

/** The email as its page shows it: its subject and its text, footer and all. */
function shown_on( $page ) {
	return array(
		preg_match( '#<section[^>]*id="wpcpm-email-sent".*?<strong>Subject:</strong> (.*?)</p>#s', $page, $subject ) ? plain( $subject[1] ) : null,
		preg_match( '#<section[^>]*id="wpcpm-email-sent".*?<pre[^>]*>(.*?)</pre>#s', $page, $body ) ? plain( $body[1] ) : null,
	);
}

/** What the two boxes of a page hold, as a browser shows them. */
function boxes_of( $page ) {
	$fields = fields_of( forms_of( $page )['wpcpm_email_save'] ?? '' );

	return array( $fields['subject'] ?? null, isset( $fields['body'] ) ? plain( $fields['body'] ) : null );
}

/** The message a page opens with after a press: its tone and its words, or '' for none. */
function said_on( $page ) {
	return preg_match( '#<p class="wpcpm-dashboard__message [^"]*is-([a-z]+)"[^>]*>(.*?)</p>#s', $page, $found ) ? $found[1] . ': ' . words_of( $found[2] ) : '';
}

/** Save an email with these words, through its form as drawn: where the press went. */
function save_as( $id, $subject, $body ) {
	return press( 'handle_save', array( 'subject' => $subject, 'body' => str_replace( "\n", "\r\n", $body ) ) + fields_of( forms_of( email_page( $id, true ) )['wpcpm_email_save'] ) );
}

/** Send a test of an email through its form as drawn: the emails it sent. */
function test_of( $id ) {
	$fields          = fields_of( forms_of( email_page( $id ) )['wpcpm_email_test'] );
	$GLOBALS['mail'] = array();

	press( 'handle_test', $fields + array( 'to' => 'someone@example.test' ) );

	return $GLOBALS['mail'];
}

/** Keep the clock of a time zone, as the signed-in Administrator. */
function on_the_clock_of( $zone ) {
	$GLOBALS['umeta'][ $GLOBALS['uid'] ]['wpcpm_timezone'] = $zone;
}

$all = WPCPM_Mail_Templates::all();

echo "=== The list ===\n";

$page = page();
$got  = array();
$said = array();

foreach ( array_slice( preg_split( '#(?=<section class="wpcpm-ui-fold-card)#', $page ), 1 ) as $fold ) {
	preg_match( '#<h3[^>]*>(.*?)</h3>#s', $fold, $title );
	preg_match_all( '#<th scope="row"[^>]*><a href="[^"]*wpcpm_emails_one=([a-z0-9-]+)[^"]*">(.*?)</a> <span class="wpcpm-ui-cell__sub">(.*?)</span></th>#s', $fold, $rows, PREG_SET_ORDER );

	foreach ( $rows as $row ) {
		$got[ words_of( $title[1] ?? '' ) ][ $row[1] ] = words_of( $row[2] );
		$said[ $row[1] ]                               = words_of( $row[3] );
	}
}

// Written out, so an email that changes its name or the people it goes to, or that is gone from the list, fails here.
$emails = array(
	'To students' => array(
		'invite-student' => 'Invitation: student',
		'call-booked-student' => 'Call booked, to the student',
		'session-joined-student' => 'Group session joined, to the student',
		'series-joined-student' => 'Session series joined, to the student',
		'session-moved-student' => 'Group session moved, to the student',
		'session-left' => 'Left a group session, to the student',
		'session-released' => 'Place on a group session released, to the student',
		'call-cancelled-student' => 'Call canceled, to the student',
		'call-reminder-student' => 'Call reminder, to the student',
		'report-consent' => 'Consent for the semester report, to the student',
		'enrollment-welcome-track-a' => 'Track welcome: Track A, to the student',
		'enrollment-welcome-track-b' => 'Track welcome: Pădure Înaltă, to the student',
		'enrollment-not-moving-forward' => 'Not continuing, to the student',
		'enrollment-dropped-out' => 'Dropped out, to the student',
		'enrollment-withdrawn' => 'Withdrawal, to the student',
		'enrollment-certificate' => 'Certificate, to the student',
		'student-quiet-student' => 'Quiet student reminder, to the student',
	),
	'To mentors' => array(
		'invite-mentor' => 'Invitation: mentor',
		'student-assigned-mentor' => 'Student assigned, to the mentor',
		'call-booked-mentor' => 'Call booked, to the mentor',
		'call-booked-mentor-no-link' => 'Call booked, to a mentor with no meeting link',
		'session-joined-mentor' => 'Group session joined, to the mentor',
		'session-joined-mentor-no-link' => 'Group session joined, to a mentor with no meeting link',
		'series-joined-mentor' => 'Session series joined, to the mentor',
		'series-joined-mentor-no-link' => 'Session series joined, to a mentor with no meeting link',
		'session-moved-mentor' => 'Group session moved, to the mentor',
		'call-cancelled-mentor' => 'Call canceled, to the mentor',
		'call-cancelled-mentor-away' => 'Call canceled, to a mentor who is away that day',
		'call-reminder-mentor' => 'Call reminder, to the mentor',
		'student-quiet-mentor' => 'Quiet students, to the mentor',
		'student-question-mentor' => 'A student\'s question, to the mentor',
	),
	'To institution members' => array(
		'invite-institution' => 'Invitation: institution',
		'invite-institution-settled' => 'Invitation: institution, agreement on file',
		'institution-invite' => 'Invitation to join an institution',
		'institution-invite-no-sender' => 'Invitation to join an institution, with no sender named',
		'institution-invite-tutor' => 'Invitation to an institution as a tutor',
		'institution-invite-tutor-no-sender' => 'Invitation to an institution as a tutor, with no sender named',
		'agreement-received' => 'Collaboration Agreement received, to the institution',
		'agreement-accepted' => 'Collaboration Agreement accepted, to the institution',
		'agreement-reinstated' => 'Collaboration Agreement back in force, to the institution',
		'agreement-returned' => 'Collaboration Agreement returned with a note, to the institution',
		'agreement-revoked' => 'Collaboration Agreement taken out of force, to the institution',
		'agreement-revoked-no-contact' => 'Collaboration Agreement taken out of force, to an institution nobody is assigned to',
		'institution-details-approved' => 'Correction of institution details approved, to the institution',
		'institution-details-declined' => 'Correction of institution details declined, to the institution',
		'report-approved' => 'Semester report approved, to the institution',
	),
	'To sponsor members' => array(
		'invite-sponsor' => 'Invitation: sponsor',
		'sponsor-agreement-accepted' => 'Collaboration Agreement accepted, to the sponsor',
		'sponsor-agreement-returned' => 'Collaboration Agreement returned with a note, to the sponsor',
		'sponsor-agreement-revoked' => 'Collaboration Agreement taken out of force, to the sponsor',
		'sponsor-agreement-reinstated' => 'Collaboration Agreement back in force, to the sponsor',
		'sponsor-post-returned' => 'Sponsor post returned with a note',
		'sponsor-offer-returned' => 'Sponsor offer returned with a note',
		'event-reminder-sponsor' => 'Event reminder, to the sponsor',
		'event-approved' => 'Event approved, to the sponsor',
		'event-returned' => 'Event returned with a note, to the sponsor',
		'event-returned-no-events' => 'Event returned with a note, to a sponsor whose tier no longer includes events',
		'event-canceled-with-note' => 'Event canceled with a note, to the sponsor',
		'event-changed-sponsor' => 'Approved event changed, to the sponsor',
		'event-changed-sponsor-for' => 'Approved event changed by an Administrator, to the sponsor',
		'event-canceled-sponsor' => 'Approved event canceled, to the sponsor',
		'event-canceled-sponsor-for' => 'Approved event canceled by an Administrator, to the sponsor',
	),
	'To Administrators' => array(
		'institution-application' => 'New institution application, to Administrators',
		'agreement-landed' => 'Collaboration Agreement uploaded by an institution, to Administrators',
		'agreement-landed-flagged' => 'Collaboration Agreement uploaded by an institution with the scan\'s notes, to Administrators',
		'agreement-reminder' => 'Collaboration Agreements from institutions waiting for review, to Administrators',
		'agreement-template' => 'Collaboration Agreement for an institution could not be generated, to Administrators',
		'member-last' => 'Institution has no members left, to Administrators',
		'institution-details-saved' => 'Institution details corrected, to Administrators',
		'institution-details-request' => 'Institution asks to correct its details, to Administrators',
		'institution-details-withdrawn' => 'Institution withdrew its request to correct its details, to Administrators',
		'institution-assigned' => 'Institution assigned, to the Administrator',
		'institution-follow-ups-weekly' => 'Institution follow-ups due this week, to the Administrator',
		'report-drafted' => 'Semester report drafted, to Administrators',
		'reports-drafted' => 'Semester reports drafted, to Administrators',
		'sponsor-application' => 'New sponsor application, to Administrators',
		'sponsor-agreement-received' => 'Collaboration Agreement received, to Administrators',
		'sponsor-interest' => 'Sponsor interest',
		'sponsor-mentor-interest' => 'Request to sponsor a mentor',
		'claim-problem' => 'Problem with a claimed code',
		'sponsor-term-ending' => 'Sponsor term ending, to Administrators',
		'sponsor-term-ended' => 'Sponsor term ended, to Administrators',
		'event-planned' => 'Event planned by a sponsor, to Administrators',
		'event-planned-for' => 'Event planned for a sponsor by an Administrator, to Administrators',
		'event-changed-waiting' => 'Waiting event changed by its sponsor, to Administrators',
		'event-changed-waiting-for' => 'Waiting event changed for a sponsor by an Administrator, to Administrators',
		'event-changed-approved' => 'Approved event changed by its sponsor, to Administrators',
		'event-changed-approved-for' => 'Approved event changed for a sponsor by an Administrator, to Administrators',
		'event-canceled-by-sponsor' => 'Event canceled by its sponsor, to Administrators',
		'event-canceled-for' => 'Event canceled for a sponsor by an Administrator, to Administrators',
		'mentor-application-notice' => 'New mentor application, to Administrators',
		'applications-waiting-weekly' => 'Applications that wait too long, to Administrators',
		'enrollment-registered' => 'New student registered, to Administrators',
		'student-interest-notice' => 'New student interest, to Administrators',
		'student-quiet-weekly' => 'Quiet students this week, to the Administrator',
	),
	'To applicants with no account' => array(
		'institution-applied' => 'Institution application received, to the applicant',
		'institution-applied-no-call' => 'Institution application received, to an applicant with no call to book',
		'institution-information' => 'Question about an institution application',
		'institution-declined' => 'Institution application declined',
		'sponsor-applied' => 'Sponsor application received, to the applicant',
		'sponsor-applied-no-logo' => 'Sponsor application received, to an applicant whose logo was not kept',
		'sponsor-information' => 'Question about a sponsor application',
		'sponsor-declined' => 'Sponsor application declined',
		'mentor-application-received' => 'Mentor application received, to the applicant',
		'mentor-selected' => 'Mentor application approved: the mentors\' course',
		'mentor-course-reminder' => 'Reminder of the mentors\' course, to an approved applicant',
		'mentor-closing-reminder' => 'Mentor application closes soon, to an approved applicant',
		'mentor-more-information' => 'More information asked of a mentor applicant',
		'mentor-declined' => 'Mentor application declined',
		'student-registration-received' => 'Student registration received, to the student',
		'student-registration-account' => 'Student registration from an address with an account',
		'student-registration-already' => 'Student registration from an address already registered',
		'student-registration-confirm' => 'Confirm the address of a student registration, to the student',
		'student-interest-received' => 'Student interest received, to the student',
	),
	'To several kinds of people' => array(
		'session-cancelled' => 'Group session canceled',
		'session-reminder' => 'Group session reminder',
		'offer-low-stock' => 'Codes running low',
		'event-joined' => 'Event joined, to the person who joined',
		'event-joined-program' => 'Program event joined, to the person who joined',
		'event-left' => 'Event left, to the person who left',
		'event-left-program' => 'Program event left, to the person who left',
		'event-changed' => 'Event changed, to the people on it',
		'event-changed-program' => 'Program event changed, to the people on it',
		'event-canceled' => 'Event canceled, to the people on it',
		'event-canceled-program' => 'Program event canceled, to the people on it',
		'event-reminder' => 'Event reminder, to the people on it',
		'event-reminder-program' => 'Program event reminder, to the people on it',
	),
);
ck( 'every email is in the list by its name, in the group of the people it goes to', $got, $emails );
ck( 'and the list holds every email the site can edit', array( count( $said ), array_diff( array_keys( $all ), array_keys( $said ) ) ), array( count( $all ), array() ) );
ck( 'under each name, the sentence that says what sends it', $said, array_map( static function ( $entry ) { return words_of( esc_html( $entry['trigger'] ) ); }, array_replace( $said, $all ) ) );

$told = array( 'Institutions' => 0, 'Sponsors' => 0, 'Semester reports' => 0, 'Mentor applications' => 0, 'Interest from students' => 0 );

foreach ( array_keys( $told ) as $list ) {
	$told[ $list ] = count( preg_grep( '/\bthe people under Who is emailed, ' . $list . ', in Settings,/', $said ) );
}

ck( 'each of the 26 notices to Administrators names its list on the Who is emailed card', array( array_sum( $told ), min( $told ) > 0 ), array( 26, true ) );
ck( 'the sponsors\' invitation says when it goes out', $said['invite-sponsor'] ?? '', 'When a sponsor\'s member is sent the invitation to their account: when the sponsor\'s application is approved, or when an Administrator creates the account, attaches it to the sponsor or sends the invitation.' );
ck( 'no word on the page says module, and there is no em or en dash', array( preg_match_all( '/\bmodules?\b/i', words_of( $page ) ), preg_match( '/\x{2013}|\x{2014}/u', $page ) ), array( 0, 0 ) );

echo "\n=== Each email's page and its test ===\n";

// The people who write to the program have a page of their own, and it is named at the end of what they get. The addresses
// are written out here, so a footer made for somebody else, or with no values, cannot pass. An applicant has no dashboard.
// An email to several kinds of people names a sponsor's in the Sponsors area, whose one such email is the codes running low,
// and a student's elsewhere.
$dashboards = array(
	WPCPM_Mail_Catalog::TYPE_STUDENT     => 'https://example.test/student-report-card/',
	WPCPM_Mail_Catalog::TYPE_MENTOR      => 'https://example.test/mentor-report-card/',
	WPCPM_Mail_Catalog::TYPE_INSTITUTION => 'https://example.test/institution-dashboard/',
	WPCPM_Mail_Catalog::TYPE_SPONSOR     => 'https://example.test/sponsor-dashboard/',
	WPCPM_Mail_Catalog::TYPE_ADMIN       => DASHBOARD,
);

/** What follows the "-- " line of an email, or null with no such line, and what its people should find there. */
$footer_of = static function ( array $entry, $text ) use ( $dashboards ) {
	$at    = strrpos( (string) $text, "\n-- \n" );
	$above = false === $at ? '' : substr( $text, 0, $at );
	$page  = $dashboards[ $entry['audience'] ] ?? '';

	if ( '' === $entry['audience'] ) {
		$page = $dashboards[ WPCPM_Mail_Catalog::MODULE_SPONSORS === $entry['module'] ? WPCPM_Mail_Catalog::TYPE_SPONSOR : WPCPM_Mail_Catalog::TYPE_STUDENT ];
	}

	// The site's address is left out where the text names the home page, standing whole.
	$names_home = 1 === preg_match( '~https://example\.test/?(?=$|[\s<>"\')\]]|[.,;:!?](?:$|\s))~', $above );

	return array(
		false === $at ? null : substr( $text, $at + 5 ),
		"WordPress Credits, WordPress Education\n" . ( $names_home ? '' : "https://example.test/\n" ) . ( '' !== $page && ! has( $above, $page ) ? $page . "\n" : '' ) . 'This email comes from the WordPress Credits program.' . ( "\n" === substr( $entry['body'], -1 ) ? "\n" : '' ),
	);
};

/** The placeholders of a text whose example is not where the text puts it: an empty fill leaves no brace to see it by. */
$gone_from = static function ( array $entry, array $examples, $subject, $body ) {
	$gone = array();

	foreach ( array( 'subject' => $subject, 'body' => $body ) as $part => $text ) {
		foreach ( WPCPM_Mail_Templates::placeholders_in( $entry[ $part ] ) as $name ) {
			$example = plain( $examples[ $name ] ?? '' );
			$example = 'subject' === $part ? str_replace( "\n", ' ', $example ) : $example;

			if ( '' !== $example && ! has( $text, $example ) ) {
				$gone[] = $part . ':' . $name;
			}
		}
	}

	return $gone;
};

// The placeholders with no example, whose sentence is left out of the page and the test as the email leaves it out. Nobody is
// on an event that waits for approval. The quiet student of the example was seen before and has a call to book, so the words
// for one never seen, or with nothing to book, are not used. A track's welcome comes with its private links' line empty.
$empty = array_fill_keys( array( 'event-planned', 'event-planned-for', 'event-changed-waiting', 'event-changed-waiting-for' ), array( 'joined' ) ) + array(
	'student-quiet-student'      => array( 'days_since_track', 'days_since_account', 'contact_address' ),
	'enrollment-welcome-track-a' => array( 'private_links' ),
	'enrollment-welcome-track-b' => array( 'private_links' ),
);

$works = array();
$wants = array();
$shows = array();
$tests = array();

foreach ( $all as $id => $entry ) {
	$me = new_administrator();
	on_the_clock_of( 'Asia/Tokyo' );

	$examples     = WPCPM_Mail_Templates::example_values( $id );
	$shows[ $id ] = shown_on( email_page( $id ) );
	$sent         = test_of( $id );
	$tests[ $id ] = array( $sent[0]['subject'] ?? '', plain( $sent[0]['body'] ?? '' ) );
	$under        = array( $footer_of( $entry, $shows[ $id ][1] ), $footer_of( $entry, $tests[ $id ][1] ) );
	$works[ $id ] = array(
		'empty' => array_values( array_filter( WPCPM_Mail_Templates::placeholders_in( $entry['subject'] . "\n" . $entry['body'] ), static function ( $name ) use ( $examples ) { return '' === ( $examples[ $name ] ?? '' ); } ) ),
		'left'  => WPCPM_Mail_Templates::placeholders_in( implode( "\n", array_merge( $shows[ $id ], $tests[ $id ] ) ) ),
		'gone'  => array( $gone_from( $entry, $examples, ...$shows[ $id ] ), $gone_from( $entry, $examples, ...$tests[ $id ] ) ),
		'ends'  => array( $under[0][0], $under[1][0] ),
		'sent'  => array( count( $sent ), $sent[0]['to'] ?? '', $sent[0]['headers'] ?? null, $sent[0]['context'] ?? '', $sent[0]['test'] ?? null ),
		'same'  => array( '[Test] ' . $shows[ $id ][0], $shows[ $id ][1] ) === $tests[ $id ],
	);
	$wants[ $id ] = array(
		'empty' => $empty[ $id ] ?? array(),
		'left'  => array(),
		'gone'  => array( array(), array() ),
		'ends'  => array( $under[0][1], $under[1][1] ),
		'sent'  => array( 1, $me->user_email, array(), $id, true ),
		'same'  => true,
	);
}

$wrong = array_filter( $works, static function ( $work, $id ) use ( $wants ) { return $work !== $wants[ $id ]; }, ARRAY_FILTER_USE_BOTH );
ck( 'every email is shown filled with its examples, no placeholder left, each example where the text puts it, and ends as its people see it; its test is that same email, one, to the presser alone, with no header, marked [Test], under its own id', $wrong, array_intersect_key( $wants, $wrong ) );

$tokyo    = new DateTimeZone( 'Asia/Tokyo' );
$tomorrow = ( new DateTimeImmutable( 'tomorrow 15:00', $tokyo ) )->getTimestamp();
$day      = static function ( $days ) use ( $tomorrow, $tokyo ) { return wp_date( 'F j, Y', $tomorrow + $days * DAY_IN_SECONDS, $tokyo ); };

ck( 'a call\'s example is tomorrow at 3 pm on the clock of the Administrator who looks, as a mentor reads it, the Mentor Report Card named once', $shows['call-booked-mentor'], array(
	'[WordPress Credits] Call booked with Ada Okonjo',
	'Ada Okonjo booked a call with you on ' . $day( 0 ) . " 3:00 pm to 3:30 pm.\n\nTimes are shown in Asia / Tokyo. For Ada Okonjo, that is " . $day( 0 ) . " 11:30 am to 12:00 pm (Asia / Kolkata).\n\nWhere you will meet:\nhttps://meet.example.test/ben-lindqvist\n\nWhat the student would like to discuss:\nMy first plugin, and how to get it reviewed\n\nhttps://example.test/mentor-report-card/\n\n-- \nWordPress Credits, WordPress Education\nhttps://example.test/\nThis email comes from the WordPress Credits program.",
) );
ck( 'a series names its three weekly sessions on that clock, one to a line', has( $tests['series-joined-student'][1], "You are on 3 group sessions with Ben Lindqvist:\n" . implode( "\n", array_map( static function ( $days ) use ( $day ) { return $day( $days ) . ' 3:00 pm to 3:30 pm'; }, array( 0, 7, 14 ) ) ) . "\n\nTimes are shown in Asia / Tokyo." ), true );
ck( 'a track\'s welcome names the Student Report Card once, in its text, so the footer leaves that line out', array( substr_count( $tests['enrollment-welcome-track-a'][1], 'https://example.test/student-report-card/' ), has( $tests['enrollment-welcome-track-a'][1], "Keep your Student Report Card up to date as you go: https://example.test/student-report-card/\n" ) ), array( 1, true ) );

// An agreement sent back names a day, which is the site's: looked at by an Administrator whose clock is a day apart from the
// site's at every hour, once from each side of the date line, so the day cannot be the Administrator's or UTC's.
$site_zone = $GLOBALS['opts']['timezone_string'];
$dated     = array();
$wanted    = array();

foreach ( array( 'Pacific/Pago_Pago' => 'Pacific/Kiritimati', 'Pacific/Kiritimati' => 'Pacific/Pago_Pago' ) as $site => $mine ) {
	$GLOBALS['opts']['timezone_string'] = $site;
	new_administrator();
	on_the_clock_of( $mine );
	$dated[ $site ]  = shown_on( email_page( 'agreement-returned' ) );
	$wanted[ $site ] = array(
		'[WordPress Credits] Your signed agreement needs a change',
		'Your signed Collaboration Agreement was sent back on ' . ( new DateTimeImmutable( 'now', new DateTimeZone( $site ) ) )->format( 'Y-m-d' ) . " by Cleo Marsh, with this note:\n\nPlease sign page 2 as well, and date it.\n\nUpload the corrected copy under Agreement on your Institution Dashboard. Replying to this message reaches the Administrator who wrote the note.\n\n-- \nWordPress Credits, WordPress Education\nhttps://example.test/\nhttps://example.test/institution-dashboard/\nThis email comes from the WordPress Credits program.",
	);
}

$GLOBALS['opts']['timezone_string'] = $site_zone;
ck( 'an agreement sent back is dated today on the site\'s clock, whatever the Administrator\'s', $dated, $wanted );

echo "\n=== What a save refuses ===\n";

$dropped = 0;
$moved   = 0;
$wrong   = array();

foreach ( $all as $id => $entry ) {
	if ( ! in_array( $entry['module'], array( WPCPM_Mail_Catalog::MODULE_INSTITUTIONS, WPCPM_Mail_Catalog::MODULE_SPONSORS, WPCPM_Mail_Catalog::MODULE_EVENTS ), true ) ) {
		continue;
	}

	$cases = array();

	foreach ( $entry['placeholders'] as $name => $placeholder ) {
		if ( ! empty( $placeholder['required'] ) ) {
			++$dropped;
			$cases[ $id . ' without {' . $name . '}' ] = array( $entry['subject'], str_replace( '{' . $name . '}', '', $entry['body'] ), 'error: Nothing was saved: this email needs {' . $name . '}.' );
		}

		if ( ! empty( $placeholder['body_only'] ) ) {
			++$moved;
			$cases[ $id . ' with {' . $name . '} in the subject' ] = array( $entry['subject'] . ' {' . $name . '}', $entry['body'], 'error: Nothing was saved: {' . $name . '} goes in the body, never in the subject.' );
		}
	}

	foreach ( $cases as $what => $case ) {
		$back = page( save_as( $id, $case[0], $case[1] ) );
		$got  = array( said_on( $back ), boxes_of( $back ), WPCPM_Mail_Templates::edit( $id ) );

		if ( array( $case[2], array( $case[0], $case[1] ), null ) !== $got ) {
			$wrong[ $what ] = $got;
		}
	}
}

ck( 'a text of an institutions\', a sponsors\' or an events\' email without a placeholder it needs, or with one in the subject that goes in the body alone, is refused by name, stored nowhere and given back in its boxes: every such placeholder, one at a time', array( $dropped, $moved, $wrong ), array( 111, 62, array() ) );

$call = $all['call-booked-mentor'];
$back = array();

foreach ( array(
	array( $call['subject'], str_replace( ' on {when}', '', $call['body'] ) ),
	array( $call['subject'] . ' {meeting_place}', $call['body'] ),
	array( $call['subject'] . ': {topic}', $call['body'] ),
) as $typed ) {
	$again  = page( save_as( 'call-booked-mentor', $typed[0], $typed[1] ) );
	$back[] = array( said_on( $again ), boxes_of( $again ) === $typed );
}

ck( 'so is a call\'s without its time, or with its meeting link or the topic the student typed in the subject', array( $back, WPCPM_Mail_Templates::edit( 'call-booked-mentor' ) ), array(
	array(
		array( 'error: Nothing was saved: this email needs {when}.', true ),
		array( 'error: Nothing was saved: {meeting_place} goes in the body, never in the subject.', true ),
		array( 'error: Nothing was saved: {topic} goes in the body, never in the subject.', true ),
	),
	null,
) );

echo "\n=== Saved, tested and restored ===\n";

save_as( 'call-booked-mentor', $call['subject'], $call['body'] . "\n\nSee you there." );
$saved = WPCPM_Mail_Templates::state( 'call-booked-mentor' )['state'];
$sent  = test_of( 'call-booked-mentor' );
press( 'handle_restore', array( 'wpcpm_confirmed' => '1' ) + fields_of( forms_of( email_page( 'call-booked-mentor' ) )['wpcpm_email_restore'] ?? '' ) );
ck( 'an edit is what the test sends, its footer under it, and Restore the original drops it', array( $saved, has( plain( $sent[0]['body'] ?? '' ), "\n\nSee you there.\n\n-- \nWordPress Credits, WordPress Education\n" ), WPCPM_Mail_Templates::edit( 'call-booked-mentor' ), WPCPM_Mail_Templates::state( 'call-booked-mentor' )['state'] ), array( 'edited', true, null, 'shipped' ) );

// The original of the report's email ends with a line break, which a save does not keep.
save_as( 'report-drafted', $all['report-drafted']['subject'], "A line the Administrators added.\n\n" . $all['report-drafted']['body'] );
$edit = WPCPM_Mail_Templates::edit( 'report-drafted' );
$show = shown_on( email_page( 'report-drafted' ) );
$sent = test_of( 'report-drafted' );
WPCPM_Mail_Templates::restore( 'report-drafted' );
ck( 'an edit of an email whose original ends with a line break is shown and tested with the same ending, though the break is not stored', array( substr( $edit['body'] ?? "\n", -1 ) === "\n", $show[1], plain( $sent[0]['body'] ?? '' ), substr( (string) $show[1], -1 ) ), array( false, "A line the Administrators added.\n\n" . $shows['report-drafted'][1], "A line the Administrators added.\n\n" . $tests['report-drafted'][1], "\n" ) );

save_as( 'sponsor-post-returned', 'Your post "{post_title}" <3 needs a change', $all['sponsor-post-returned']['body'] );
$edit = WPCPM_Mail_Templates::edit( 'sponsor-post-returned' );
$sent = test_of( 'sponsor-post-returned' );
WPCPM_Mail_Templates::restore( 'sponsor-post-returned' );
ck( 'a subject with a "<" in it is stored as the cleaner keeps it, and sent as it was typed', array( $edit['subject'] ?? '', $sent[0]['subject'] ?? '' ), array( 'Your post "{post_title}" &lt;3 needs a change', '[Test] Your post "Our first study day" <3 needs a change' ) );

finish();
