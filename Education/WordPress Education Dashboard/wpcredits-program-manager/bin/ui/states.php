<?php
/**
 * Gate 7: the states a round switches between on one seeded copy, applied by `snap.mjs --state <events>,<students>`
 * right after the database is put back to ui-ready (so each state starts from the same invented items and the
 * same frozen moment, under either build). On the local copy only, prepared by bin/ui/copy.sh prepare.
 *
 *   events   a  as seeded: events waiting and coming up (gate 6's seed)
 *            b  NO event waiting: the two waiting events and the long-titled one taken away, so two come up, the
 *               program's own with the Administrator on it and the sponsor's approved one
 *            c  no event at all
 *   students p0  nobody pending: every roster row at Pending graduation is moved to Graduate (the copy's own
 *               rows, under both builds alike)
 *            p2  p0, then two pending students in two invented institutions (one stamped nine days before the
 *               frozen moment, one marked already pending, so it reads "Before <date>"), and one in an invented
 *               test institution stamped older than both; one with no mentor, one on a track with no hours
 *               target, one with a 40-character unbroken word in the name; an invented mentor whose Mentor
 *               Report Card lists the first
 *            p60 p2 and fifty-seven more over five institutions with mixed stamps, one roster row with no account
 *   accounts (Gate B, `{"accounts":true}`, run by seed.mjs once its forms are done, before ui-ready is saved, instead of a
 *            state): two of the design school's students given accounts, one signed in, one invited and not signed in
 *   long_cards (`{"long_cards":true}`, run by seed.mjs after the Report Cards' content, instead of a state): an invented
 *            mentor with a 40-character word for a name and a 48-character address, and an invented student with a 40-character
 *            word for a name whose mentor it is (both Report Cards' long words)
 *   round 7b: the second real student is at an invented school whose name is a 40-character unbroken word, the test
 *   school's name has eight words or more, the test student's mentor a name of two long words, and p60 holds one
 *   more pending row under an invented school the pipeline index does not list (a roster of its own only)
 *
 * Every name is invented (it holds "Example"); every address is at example.org. The status is written straight
 * into the roster index and the stamp into user meta, as the Task 22 report's "For the rig" says: no sync starts,
 * nothing is read from or written to Airtable, and the accounts are made with every hook of a new account taken
 * off first. Prints one line per thing made, and the last line is a JSON object of the values the scenes need.
 *
 * @package WPCreditsProgramManager
 */

if ( 'http://localhost:8900' !== (string) get_option( 'siteurl' ) || 'http://localhost:8900' !== (string) get_option( 'home' ) || ! defined( 'WPCPM_UI_RIG' ) ) {
	echo "refusing: not the prepared local copy\n";
	return;
}

$in       = json_decode( isset( $args[0] ) ? (string) $args[0] : '{}', true );
$in       = is_array( $in ) ? $in : array();
$events   = isset( $in['events'] ) ? (string) $in['events'] : 'a';
$students = isset( $in['students'] ) ? (string) $in['students'] : 'p0';
$schools  = isset( $in['schools'] ) && is_array( $in['schools'] ) ? $in['schools'] : array();
$now      = (int) get_option( 'wpcpm_ui_rig_now' );
$now      = $now > 0 ? $now : time();
$out      = array(
	'events'   => $events,
	'students' => $students,
);

if ( ! in_array( $events, array( 'a', 'b', 'c' ), true ) || ! in_array( $students, array( 'p0', 'p2', 'p60' ), true ) ) {
	echo "refusing: unknown state {$events},{$students}\n";
	return;
}

// No mail leaves the copy (its safety plugin swallows it), and nothing below sends any; no event of the plugin runs.
remove_all_actions( 'user_register' );
remove_all_actions( 'profile_update' );
remove_all_actions( 'set_user_role' );
remove_all_actions( 'add_user_role' );
remove_all_actions( 'added_user_meta' );
remove_all_actions( 'updated_user_meta' );

// ------------------------------------------------------------------ accounts (Gate B, at the end of seed.mjs's forms)
// Two of the design school's enrolled students given accounts, so a student's card exists on the copy: Drew Example signed
// in, Sky Example invited and not signed in (the card's Send the invitation again). No form makes a student's account (the
// program records' sync does, and the rig starts none), so each is written as the pending students are below: the account
// with no hook of a new account, its stamps in user meta, and its roster row given the account. Runs instead of a state.
if ( ! empty( $in['accounts'] ) ) {
	$design = isset( $schools['Example School of Design'] ) ? (string) $schools['Example School of Design'] : '';
	if ( ! WPCPM_Mentors_Sync::is_record_id( $design ) ) {
		echo "refusing: the design school's record was not handed over\n";
		return;
	}
	$rows = WPCPM_Roster_Index::rows( $design );
	$made = array();
	foreach ( array( 'drew.example@example.org' => 'signed-in', 'sky.example@example.org' => 'invited' ) as $email => $how ) {
		$row = null;
		foreach ( $rows as $r ) {
			if ( is_array( $r ) && isset( $r['email'] ) && strtolower( trim( (string) $r['email'] ) ) === $email ) {
				$row = $r;
				break;
			}
		}
		if ( null === $row || ! isset( $row['record_id'] ) || ! WPCPM_Mentors_Sync::is_record_id( (string) $row['record_id'] ) ) {
			echo "not made account {$email}: no roster row of the design school holds it\n";
			continue;
		}
		$name = isset( $row['name'] ) && '' !== trim( (string) $row['name'] ) ? trim( (string) $row['name'] ) : $email;
		$u    = get_user_by( 'email', $email );
		if ( $u ) {
			$uid = (int) $u->ID;
		} else {
			$parts = explode( ' ', $name, 2 );
			$uid   = wp_insert_user(
				array(
					'user_login'   => strtok( $email, '@' ),
					'user_email'   => $email,
					'user_pass'    => wp_generate_password( 32 ),
					'display_name' => $name,
					'first_name'   => $parts[0],
					'last_name'    => isset( $parts[1] ) ? $parts[1] : '',
					'role'         => WPCPM_Roles::ROLE_STUDENT,
				)
			);
			if ( is_wp_error( $uid ) ) {
				echo "not made account {$email}: " . $uid->get_error_code() . "\n";
				continue;
			}
			$uid = (int) $uid;
		}
		$record = (string) $row['record_id'];
		update_user_meta( $uid, WPCPM_Students_Sync::META_RECORD_ID, $record );
		update_user_meta( $uid, WPCPM_Students_Sync::META_INSTITUTION, $design );
		update_user_meta( $uid, 'wpcpm_student_active', '1' );
		update_user_meta(
			$uid,
			'wpcpm_student_program',
			array(
				'record_id'      => $record,
				'name'           => $name,
				'email'          => $email,
				'program'        => isset( $row['status'] ) ? (string) $row['status'] : '',
				'is_past'        => false,
				'start'          => isset( $row['start'] ) ? (string) $row['start'] : '',
				'end'            => isset( $row['end'] ) ? (string) $row['end'] : '',
				'institution'    => 'Example School of Design',
				'profile'        => '',
				'username'       => '',
				'slack'          => '',
				'team'           => '',
				'website'        => '',
				'link'           => '',
				'tutor'          => '',
				'field_of_study' => '',
				'accessibility'  => '',
			)
		);
		update_user_meta( $uid, 'wpcpm_student_updated', $now );
		if ( 'signed-in' === $how ) {
			update_user_meta( $uid, WPCPM_Sign_Ins::META_SIGN_IN, $now - 3 * DAY_IN_SECONDS );
		} else {
			delete_user_meta( $uid, WPCPM_Sign_Ins::META_SIGN_IN );
			update_user_meta( $uid, WPCPM_Mail::STAMPS[ WPCPM_Roles::ROLE_STUDENT ], $now - 2 * DAY_IN_SECONDS );
		}
		$row['user_id'] = $uid;
		WPCPM_Roster_Index::insert( $design, $row );
		$made[ $email ] = $uid;
		echo "made account {$email} ({$how})\n";
	}
	// The card's line speaks of sign-ins since the day the site began recording them; a copy that holds no such day is given
	// one, a month before the frozen moment (the plugin writes it once, on its upgrade, never through a form).
	if ( WPCPM_Sign_Ins::since() <= 0 ) {
		update_option( WPCPM_Sign_Ins::OPT_SINCE, $now - 30 * DAY_IN_SECONDS );
		echo "made the day sign-ins are recorded from\n";
	}
	wp_cache_flush();
	echo wp_json_encode( array( 'accounts' => $made ) ) . "\n";
	return;
}

// ------------------------------------------------------------------ long words on both Report Cards (at the end of seed.mjs)
// An invented mentor whose name is one unbroken word of 40 characters and whose address is 48 characters long, and one
// invented student with a 40-character word for a name, whose mentor the first is: the mentor's own cards, an Administrator
// viewing either, and the choice states' lists all print the long words (`long_cards`, `{"long_cards":true,"schools":{...}}`).
// No form of the site makes either account (the syncs do, and the rig starts none), so each is written as the accounts above
// are: the account with no hook of a new account, the role, an invented record, the rows the sync would leave in user meta.
// The student's mentor row names the mentor; the mentor's list holds the student (current) and no other. Runs instead of a
// state, once, after the Report Cards' own content.
if ( ! empty( $in['long_cards'] ) ) {
	$design = isset( $schools['Example School of Design'] ) ? (string) $schools['Example School of Design'] : '';
	if ( ! WPCPM_Mentors_Sync::is_record_id( $design ) ) {
		echo "refusing: the design school's record was not handed over\n";
		return;
	}
	$long_mentor  = array(
		'name'   => 'Examplementorwithaveryveryverylongnamexy',
		'email'  => 'averyveryveryverylongmailboxname1234@example.org',
		'login'  => 'long-mentor.example',
		'record' => 'recRc' . substr( md5( 'long-mentor.example@example.org' ), 0, 12 ),
	);
	$long_student = array(
		'name'   => 'Examplestudentwithaveryveryverylongnamex',
		'email'  => 'averyveryveryverylongstudentmailbox1@example.org',
		'login'  => 'long-student.example',
		'record' => 'recRc' . substr( md5( 'long-student.example@example.org' ), 0, 12 ),
	);
	$made_ids     = array();
	foreach (
		array(
			'mentor'  => array( $long_mentor, WPCPM_Roles::ROLE_MENTOR ),
			'student' => array( $long_student, WPCPM_Roles::ROLE_STUDENT ),
		) as $kind => $pair
	) {
		list( $who, $role ) = $pair;
		$u                  = get_user_by( 'email', $who['email'] );
		$uid                = $u ? (int) $u->ID : wp_insert_user(
			array(
				'user_login'   => $who['login'],
				'user_email'   => $who['email'],
				'user_pass'    => wp_generate_password( 32 ),
				'display_name' => $who['name'],
				'first_name'   => $who['name'],
				'last_name'    => '',
				'role'         => $role,
			)
		);
		if ( is_wp_error( $uid ) || ! $uid ) {
			echo "not made long {$kind}: " . ( is_wp_error( $uid ) ? $uid->get_error_code() : 'no account' ) . "\n";
			continue;
		}
		$made_ids[ $kind ] = (int) $uid;
	}
	if ( 2 !== count( $made_ids ) ) {
		echo "not made long cards: both accounts are needed\n";
		return;
	}
	$mid    = $made_ids['mentor'];
	$sid    = $made_ids['student'];
	$tracks = array_keys( WPCPM_Program::labels() );
	$target = '';
	foreach ( $tracks as $t ) {
		if ( '' === $target && WPCPM_Program::has_hours_target( $t ) ) {
			$target = $t;
		}
	}
	$program = array(
		'record_id'      => $long_student['record'],
		'name'           => $long_student['name'],
		'email'          => $long_student['email'],
		'program'        => 'In Sensei',
		'is_past'        => false,
		'start'          => '2026-09-01',
		'end'            => '2027-01-29',
		'institution'    => 'Example School of Design',
		'profile'        => '',
		'username'       => '',
		'slack'          => '',
		'team'           => 'Core',
		'website'        => '',
		'link'           => '',
		'tutor'          => '',
		'field_of_study' => 'Computer Science',
		'accessibility'  => '',
	);
	update_user_meta( $mid, WPCPM_Mentors_Sync::META_RECORD_ID, $long_mentor['record'] );
	update_user_meta( $mid, 'wpcpm_mentor_active', '1' );
	update_user_meta(
		$mid,
		WPCPM_Mentors_Sync::META_MENTEES,
		array(
			array_merge(
				$program,
				array(
					'status' => 'In Sensei',
					'hours'  => '12',
				)
			),
		)
	);
	update_user_meta( $mid, 'wpcpm_mentee_count', 1 );
	update_user_meta( $mid, 'wpcpm_mentee_past_count', 0 );
	update_user_meta( $mid, 'wpcpm_mentees_updated', $now );
	update_user_meta( $sid, WPCPM_Students_Sync::META_RECORD_ID, $long_student['record'] );
	update_user_meta( $sid, WPCPM_Students_Sync::META_INSTITUTION, $design );
	update_user_meta( $sid, 'wpcpm_student_active', '1' );
	update_user_meta( $sid, WPCPM_Students_Sync::META_PROGRAM, $program );
	update_user_meta( $sid, 'wpcpm_student_updated', $now );
	update_user_meta( $sid, WPCPM_Sign_Ins::META_SIGN_IN, $now - 3 * DAY_IN_SECONDS );
	update_user_meta(
		$sid,
		WPCPM_Students_Sync::META_MENTOR,
		array(
			'record_id'     => $long_mentor['record'],
			'name'          => $long_mentor['name'],
			'email'         => $long_mentor['email'],
			'username'      => '',
			'profile'       => '',
			'slack'         => '',
			'jobline'       => '',
			'location'      => '',
			'website'       => '',
			'website_label' => '',
			'github'        => '',
			'teams'         => array(),
			'avatar'        => '',
		)
	);
	if ( '' !== $target ) {
		update_user_meta( $sid, WPCPM_Students_Sync::META_COURSE, $target );
	}
	$beginner = get_user_by( 'email', 'beginner.example@example.org' );
	if ( $beginner ) {
		$fb_record = 'recRc' . substr( md5( 'feedback-beginner.example@example.org' ), 0, 12 );
		update_user_meta( (int) $beginner->ID, WPCPM_Student_Feedback::META_RECORD, $fb_record );
		update_user_meta( (int) $beginner->ID, WPCPM_Student_Feedback::META_RECORD_PLACEMENT, $design );
		set_transient(
			WPCPM_Student_Feedback::CACHE_PREFIX . md5( $fb_record ),
			array(
				'F2 - Overall experience so far' => 4,
				'F3 - Overall experience so far' => 5,
			),
			0
		);
	}
	echo "made long mentor and long student\n";
	wp_cache_flush();
	echo wp_json_encode( array( 'long_cards' => $made_ids ) ) . "\n";
	return;
}

// ------------------------------------------------------------------ group session restoration for no-script cancel scenes
// Makes the seeded group session again before a cancel scene runs, only for the rig's invented example.org accounts,
// so cancel can run across widths and readers without adding a second session to earlier pictures.
if ( ! empty( $in['ensure_session'] ) ) {
	$mid    = isset( $in['mentor'] ) ? (int) $in['mentor'] : 0;
	$mentor = $mid > 0 ? get_user_by( 'id', $mid ) : false;
	if ( ! $mentor || ! preg_match( '/@example\.org$/i', (string) $mentor->user_email ) ) {
		echo "refusing: not an invented Example mentor\n";
		return;
	}
	$has_future = false;
	foreach ( WPCPM_Group_Sessions::for_mentor( (int) $mentor->ID ) as $session ) {
		if ( (int) get_post_meta( (int) $session->ID, WPCPM_Mentor_Calls::META_START, true ) > time() ) {
			$has_future = true;
			break;
		}
	}
	$created = 0;
	if ( ! $has_future ) {
		$av   = WPCPM_Mentor_Availability::get( (int) $mentor->ID );
		$tz   = isset( $av['timezone'] ) && '' !== (string) $av['timezone'] ? (string) $av['timezone'] : 'Europe/Warsaw';
		$zone = WPCPM_Mentor_Availability::timezone( $tz );
		$when = new DateTime( 'now', $zone );
		$when->modify( '+5 days' );
		$when->setTime( 15, 0 );
		$prev = get_current_user_id();
		wp_set_current_user( (int) $mentor->ID );
		$made = WPCPM_Group_Sessions::create_sessions( (int) $mentor->ID, array( $when->getTimestamp() ), 60, 6, 'Example topic: reviewing a first patch together.', $zone );
		wp_set_current_user( $prev );
		$created = count( (array) $made );
		wp_cache_flush();
		echo "ensured session: {$created}\n";
	} else {
		echo "ensured session: already present\n";
	}
	echo wp_json_encode(
		array(
			'ensure_session' => (int) $mentor->ID,
			'created'        => $created,
		)
	) . "\n";
	return;
}

// ------------------------------------------------------------------ mentor one-to-one call restoration for no-script cancel scenes
// Makes the seeded one-to-one call with Drew Example again before a mentor one-to-one cancel scene runs,
// only for the rig's invented example.org accounts, so cancel is repeatable across widths and readers.
if ( ! empty( $in['ensure_mentor_call'] ) ) {
	$mid    = isset( $in['mentor'] ) ? (int) $in['mentor'] : 0;
	$mentor = $mid > 0 ? get_user_by( 'id', $mid ) : false;
	if ( ! $mentor || ! preg_match( '/@example\.org$/i', (string) $mentor->user_email ) ) {
		echo "refusing: not an invented Example mentor\n";
		return;
	}
	$has_future = false;
	foreach ( WPCPM_Mentor_Calls::for_mentor( (int) $mentor->ID, true ) as $call ) {
		if ( WPCPM_Mentor_Calls::capacity( (int) $call->ID ) <= 1 && (int) get_post_meta( (int) $call->ID, WPCPM_Mentor_Calls::META_START, true ) > time() ) {
			$has_future = true;
			break;
		}
	}
	$created = 0;
	if ( ! $has_future ) {
		$student = get_user_by( 'email', 'drew.example@example.org' );
		if ( ! $student || ! preg_match( '/@example\.org$/i', (string) $student->user_email ) ) {
			echo "refusing: Drew Example is not on the copy\n";
			return;
		}
		$av   = WPCPM_Mentor_Availability::get( (int) $mentor->ID );
		$tz   = isset( $av['timezone'] ) && '' !== (string) $av['timezone'] ? (string) $av['timezone'] : 'Europe/Warsaw';
		$zone = WPCPM_Mentor_Availability::timezone( $tz );
		$when = new DateTime( 'now', $zone );
		$when->modify( '+3 days' );
		$when->setTime( 10, 0 );
		$start  = $when->getTimestamp();
		$record = (string) get_user_meta( (int) $student->ID, WPCPM_Students_Sync::META_RECORD_ID, true );
		$call   = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => WPCPM_Mentor_Calls::POST_TYPE,
					'post_status'  => 'private',
					'post_author'  => (int) $student->ID,
					'post_content' => 'Example topic: my first patch and how to test it.',
					'post_title'   => 'Call with Drew Example',
				)
			),
			true
		);
		if ( ! is_wp_error( $call ) && $call ) {
			update_post_meta( $call, WPCPM_Mentor_Calls::META_START, $start );
			update_post_meta( $call, WPCPM_Mentor_Calls::META_END, $start + 30 * MINUTE_IN_SECONDS );
			update_post_meta( $call, WPCPM_Mentor_Calls::META_MENTOR, (int) $mentor->ID );
			update_post_meta( $call, WPCPM_Mentor_Calls::META_STUDENT, (int) $student->ID );
			update_post_meta( $call, WPCPM_Mentor_Calls::META_RECORD, $record );
			update_post_meta( $call, WPCPM_Mentor_Calls::META_NAME, 'Drew Example' );
			update_post_meta( $call, WPCPM_Mentor_Calls::META_ZONE, $tz );
			$created = 1;
			wp_cache_flush();
		}
		echo "ensured mentor call: {$created}\n";
	} else {
		echo "ensured mentor call: already present\n";
	}
	echo wp_json_encode(
		array(
			'ensure_mentor_call' => (int) $mentor->ID,
			'created'            => $created,
		)
	) . "\n";
	return;
}

// ------------------------------------------------------------------ mentor days away for no-script add/remove scenes
// Puts an invented example.org mentor's days away in `none` (ready to add) or `set` (one entry of three days, ready to
// remove) state, so the two scenes repeat cleanly across widths and readers. The weekly hours are left as they are.
if ( ! empty( $in['ensure_days_away'] ) ) {
	$mid    = isset( $in['mentor'] ) ? (int) $in['mentor'] : 0;
	$mentor = $mid > 0 ? get_user_by( 'id', $mid ) : false;
	if ( ! $mentor || ! preg_match( '/@example\.org$/i', (string) $mentor->user_email ) ) {
		echo "refusing: not an invented Example mentor\n";
		return;
	}
	$mode   = isset( $in['mode'] ) && 'set' === $in['mode'] ? 'set' : 'none';
	$stored = get_user_meta( (int) $mentor->ID, WPCPM_Mentor_Availability::META, true );
	$stored = is_array( $stored ) ? $stored : array();

	$stored['blocked'] = array();
	foreach ( 'set' === $mode ? array( 60, 61, 62 ) : array() as $days ) {
		$stored['blocked'][] = gmdate( 'Y-m-d', time() + $days * DAY_IN_SECONDS );
	}

	update_user_meta( (int) $mentor->ID, WPCPM_Mentor_Availability::META, wp_slash( $stored ) );
	wp_cache_flush();
	echo "ensured days away: {$mode}\n";
	echo wp_json_encode(
		array(
			'ensure_days_away' => (int) $mentor->ID,
			'mode'             => $mode,
		)
	) . "\n";
	return;
}

// ------------------------------------------------------------------ student one-to-one call state for no-script book/cancel scenes
// Puts an invented example.org student in `none` (ready to book or set timezone) or `booked` (ready to cancel)
// state so paired book and cancel scenes repeat cleanly across widths and readers.
if ( ! empty( $in['ensure_student_call'] ) ) {
	$sid     = isset( $in['student'] ) ? (int) $in['student'] : 0;
	$student = $sid > 0 ? get_user_by( 'id', $sid ) : false;
	if ( ! $student || ! preg_match( '/@example\.org$/i', (string) $student->user_email ) ) {
		echo "refusing: not an invented Example student\n";
		return;
	}
	$mode     = isset( $in['mode'] ) && 'booked' === (string) $in['mode'] ? 'booked' : 'none';
	$upcoming = array();
	foreach ( WPCPM_Mentor_Calls::for_student( (int) $student->ID, true ) as $call ) {
		if ( WPCPM_Mentor_Calls::capacity( (int) $call->ID ) <= 1 && (int) get_post_meta( (int) $call->ID, WPCPM_Mentor_Calls::META_START, true ) > time() ) {
			$upcoming[] = $call;
		}
	}
	if ( 'none' === $mode ) {
		// Only a call between two invented example.org accounts is the rig's own (seeded, or booked by a
		// booking scene); any other call is left as it is and counted as kept.
		$trashed = 0;
		$kept    = 0;
		foreach ( $upcoming as $call ) {
			$with = get_user_by( 'id', (int) get_post_meta( (int) $call->ID, WPCPM_Mentor_Calls::META_MENTOR, true ) );
			if ( ! $with || ! preg_match( '/@example\.org$/i', (string) $with->user_email ) ) {
				++$kept;
				continue;
			}
			wp_trash_post( (int) $call->ID );
			++$trashed;
		}
		if ( $trashed > 0 ) {
			wp_cache_flush();
		}
		echo "ensured student call none: {$trashed}\n";
		echo wp_json_encode(
			array(
				'ensure_student_call' => (int) $student->ID,
				'mode'                => 'none',
				'trashed'             => $trashed,
				'kept'                => $kept,
			)
		) . "\n";
		return;
	}
	$created = 0;
	if ( empty( $upcoming ) ) {
		$mentor = WPCPM_Mentor_Calls::mentor_for_student( (int) $student->ID );
		if ( ! $mentor instanceof WP_User || ! preg_match( '/@example\.org$/i', (string) $mentor->user_email ) ) {
			echo "refusing: student has no invented Example mentor\n";
			return;
		}
		$slots = WPCPM_Mentor_Availability::slots( (int) $mentor->ID );
		if ( ! empty( $slots[0]['start'] ) && ! empty( $slots[0]['end'] ) ) {
			$start = (int) $slots[0]['start'];
			$end   = (int) $slots[0]['end'];
		} else {
			$when = new DateTime( 'now', new DateTimeZone( 'UTC' ) );
			$when->modify( '+3 days' );
			$when->setTime( 10, 0 );
			$start = $when->getTimestamp();
			$end   = $start + 30 * MINUTE_IN_SECONDS;
		}
		$record = WPCPM_Mentor_Calls::student_record( (int) $student->ID );
		$zone   = WPCPM_Mentor_Availability::viewer_timezone( (int) $student->ID )->getName();
		$call   = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => WPCPM_Mentor_Calls::POST_TYPE,
					'post_status'  => 'private',
					'post_author'  => (int) $student->ID,
					'post_content' => 'Example topic: prepared for no-script cancel.',
					'post_title'   => 'Call with ' . (string) $student->display_name,
				)
			),
			true
		);
		if ( ! is_wp_error( $call ) && $call ) {
			update_post_meta( $call, WPCPM_Mentor_Calls::META_START, $start );
			update_post_meta( $call, WPCPM_Mentor_Calls::META_END, $end );
			update_post_meta( $call, WPCPM_Mentor_Calls::META_MENTOR, (int) $mentor->ID );
			update_post_meta( $call, WPCPM_Mentor_Calls::META_STUDENT, (int) $student->ID );
			update_post_meta( $call, WPCPM_Mentor_Calls::META_RECORD, $record );
			update_post_meta( $call, WPCPM_Mentor_Calls::META_NAME, (string) $student->display_name );
			update_post_meta( $call, WPCPM_Mentor_Calls::META_ZONE, $zone );
			$created = 1;
			wp_cache_flush();
		}
		echo "ensured student call booked: {$created}\n";
	} else {
		echo "ensured student call booked: already present\n";
	}
	echo wp_json_encode(
		array(
			'ensure_student_call' => (int) $student->ID,
			'mode'                => 'booked',
			'created'             => $created,
		)
	) . "\n";
	return;
}

// ------------------------------------------------------------------ sponsor event registration state for no-script join/leave scenes
// Ensures an invented example.org reader has an open event to join (`unjoined`) or leave (`joined`) across widths.
if ( ! empty( $in['ensure_event'] ) ) {
	$uid  = isset( $in['user'] ) ? (int) $in['user'] : 0;
	$user = $uid > 0 ? get_user_by( 'id', $uid ) : false;
	if ( ! $user || ! preg_match( '/@example\.org$/i', (string) $user->user_email ) ) {
		echo "refusing: not an invented Example account\n";
		return;
	}
	$mode    = isset( $in['mode'] ) && 'joined' === (string) $in['mode'] ? 'joined' : 'unjoined';
	$events  = WPCPM_Sponsor_Event::open_for( $user );
	$changed = 0;
	if ( 'unjoined' === $mode ) {
		$has_open = false;
		foreach ( $events as $event ) {
			$facts = WPCPM_Sponsor_Event::facts( $event );
			$full  = $facts['places'] > 0 && $facts['joined'] >= $facts['places'];
			if ( ! WPCPM_Sponsor_Event::joined( $event, $user ) && ! $full && WPCPM_Sponsor_Event::offers_events( $event ) ) {
				$has_open = true;
				break;
			}
		}
		if ( ! $has_open ) {
			foreach ( $events as $event ) {
				if ( WPCPM_Sponsor_Event::joined( $event, $user ) ) {
					$left = WPCPM_Sponsor_Event::leave( $event, (int) $user->ID );
					if ( ! is_wp_error( $left ) ) {
						$changed = 1;
						wp_cache_flush();
					}
					break;
				}
			}
		}
	} else {
		$has_joined = false;
		foreach ( $events as $event ) {
			if ( WPCPM_Sponsor_Event::joined( $event, $user ) ) {
				$has_joined = true;
				break;
			}
		}
		if ( ! $has_joined ) {
			foreach ( $events as $event ) {
				$facts = WPCPM_Sponsor_Event::facts( $event );
				$full  = $facts['places'] > 0 && $facts['joined'] >= $facts['places'];
				if ( ! $full && WPCPM_Sponsor_Event::offers_events( $event ) ) {
					$joined = WPCPM_Sponsor_Event::join( $event, (int) $user->ID );
					if ( ! is_wp_error( $joined ) ) {
						$changed = 1;
						wp_cache_flush();
					}
					break;
				}
			}
		}
	}
	echo "ensured event {$mode}: {$changed}\n";
	echo wp_json_encode(
		array(
			'ensure_event' => (int) $user->ID,
			'mode'         => $mode,
			'changed'      => $changed,
		)
	) . "\n";
	return;
}

// ------------------------------------------------------------------ sponsor tool claim/problem state for no-script tools scenes
// Ensures an invented example.org reader has a claimable offer (`claimable`) or a claimed code with a clear daily
// problem ceiling (`claimed`), because a claim cannot be undone through the site's own forms.
if ( ! empty( $in['ensure_tool'] ) ) {
	$uid  = isset( $in['user'] ) ? (int) $in['user'] : 0;
	$user = $uid > 0 ? get_user_by( 'id', $uid ) : false;
	if ( ! $user || ! preg_match( '/@example\.org$/i', (string) $user->user_email ) ) {
		echo "refusing: not an invented Example account\n";
		return;
	}
	$audience = isset( $in['audience'] ) && WPCPM_Sponsor_Tools::AUDIENCE_MENTORS === (string) $in['audience']
		? WPCPM_Sponsor_Tools::AUDIENCE_MENTORS
		: WPCPM_Sponsor_Tools::AUDIENCE_STUDENTS;
	$mode     = isset( $in['mode'] ) && 'claimed' === (string) $in['mode'] ? 'claimed' : 'claimable';
	$offers   = WPCPM_Sponsor_Tools::offers_for( $audience, $user );
	$changed  = 0;
	if ( 'claimable' === $mode ) {
		$has_claimable = false;
		foreach ( $offers as $offer ) {
			if ( ! WPCPM_Sponsor_Claims::has_claimed( (int) $user->ID, (int) $offer['id'] ) && WPCPM_Sponsor_Tools::may_claim( $user, $offer ) ) {
				$has_claimable = true;
				break;
			}
		}
		if ( ! $has_claimable ) {
			$claims = WPCPM_Sponsor_Claims::claims_of( (int) $user->ID );
			foreach ( $offers as $offer ) {
				$oid = (int) $offer['id'];
				if ( ! isset( $claims[ $oid ] ) ) {
					continue;
				}
				$index = isset( $claims[ $oid ]['i'] ) ? (int) $claims[ $oid ]['i'] : WPCPM_Sponsor_Codes::SHARED_INDEX;
				unset( $claims[ $oid ] );
				update_user_meta( (int) $user->ID, WPCPM_Sponsor_Claims::META_CLAIMS, $claims );
				$pool = WPCPM_Sponsor_Codes::read( $oid );
				if ( $index >= 0 && isset( $pool['codes'][ $index ] ) ) {
					$pool['codes'][ $index ]['st'] = WPCPM_Sponsor_Codes::ST_AVAILABLE;
					unset( $pool['codes'][ $index ]['by'], $pool['codes'][ $index ]['at'] );
				}
				$pool['claims'] = array_values(
					array_filter(
						(array) $pool['claims'],
						static function ( $row ) use ( $user ) {
							return ! is_array( $row ) || (int) ( isset( $row['u'] ) ? $row['u'] : 0 ) !== (int) $user->ID;
						}
					)
				);
				WPCPM_Sponsor_Codes::write( $oid, $pool );
				if ( WPCPM_Sponsor_Offers::KIND_CODES === $offer['kind'] && WPCPM_Sponsor_Codes::counts( $oid )['available'] < 1 ) {
					WPCPM_Sponsor_Codes::add( $oid, 'EXAMPLE-RIG-CODE-' . (int) $user->ID . '-' . time(), false );
				}
				$changed = 1;
				wp_cache_flush();
				break;
			}
		}
	} else {
		if ( class_exists( 'WPCPM_Ceiling' ) ) {
			WPCPM_Ceiling::unlock( WPCPM_Ceiling::key( WPCPM_Sponsor_Claims::CEILING_PROBLEM, (string) $user->ID ), DAY_IN_SECONDS );
		}
		$has_claimed = false;
		foreach ( array_keys( WPCPM_Sponsor_Claims::claims_of( (int) $user->ID ) ) as $oid ) {
			if ( null !== WPCPM_Sponsor_Offers::read( (int) $oid ) ) {
				$has_claimed = true;
				break;
			}
		}
		if ( ! $has_claimed ) {
			foreach ( $offers as $offer ) {
				if ( WPCPM_Sponsor_Tools::may_claim( $user, $offer ) ) {
					$claimed = WPCPM_Sponsor_Claims::claim( (int) $offer['id'], $user );
					if ( ! is_wp_error( $claimed ) && is_array( $claimed ) ) {
						$changed = 1;
						wp_cache_flush();
					}
					break;
				}
			}
		}
	}
	echo "ensured tool {$mode}: {$changed}\n";
	echo wp_json_encode(
		array(
			'ensure_tool' => (int) $user->ID,
			'audience'    => $audience,
			'mode'        => $mode,
			'changed'     => $changed,
		)
	) . "\n";
	return;
}

// ------------------------------------------------------------------ mentor note restoration for no-script delete scenes
// Ensures an invented example.org mentor has at least one deletable mentor note on the student record.
if ( ! empty( $in['ensure_note'] ) ) {
	$mid    = isset( $in['mentor'] ) ? (int) $in['mentor'] : 0;
	$mentor = $mid > 0 ? get_user_by( 'id', $mid ) : false;
	$record = isset( $in['record'] ) ? trim( (string) $in['record'] ) : '';
	if ( ! $mentor || ! preg_match( '/@example\.org$/i', (string) $mentor->user_email ) || ! WPCPM_Mentors_Sync::is_record_id( $record ) ) {
		echo "refusing: not an invented Example mentor or student record\n";
		return;
	}
	// The record must belong to exactly one account, an invented example.org student, whose mentor is this mentor.
	$owners = get_users(
		array(
			'meta_key'   => WPCPM_Students_Sync::META_RECORD_ID,
			'meta_value' => $record,
			'number'     => 2,
			'fields'     => 'ID',
		)
	);
	$owner  = 1 === count( (array) $owners ) ? get_user_by( 'id', (int) reset( $owners ) ) : false;
	$his    = $owner ? WPCPM_Mentor_Calls::mentor_for_student( (int) $owner->ID ) : null;
	if ( ! $owner || ! preg_match( '/@example\.org$/i', (string) $owner->user_email ) || ! $his instanceof WP_User || (int) $his->ID !== (int) $mentor->ID ) {
		echo "refusing: the record is not one invented Example student of this mentor\n";
		return;
	}
	$has_note = false;
	foreach ( WPCPM_Mentor_Notes::get_notes( $record, WPCPM_Mentor_Notes::AUDIENCE_MENTOR, true ) as $note ) {
		if ( WPCPM_Mentor_Notes::is_mentors( $note ) && (int) $note->post_author === (int) $mentor->ID ) {
			$has_note = true;
			break;
		}
	}
	$created = 0;
	if ( ! $has_note ) {
		$note_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => WPCPM_Mentor_Notes::POST_TYPE,
					'post_status'  => 'private',
					'post_author'  => (int) $mentor->ID,
					'post_content' => 'Example note: prepared for no-script delete.',
					'post_title'   => 'Note on Drew Example',
				)
			),
			true
		);
		if ( ! is_wp_error( $note_id ) && $note_id ) {
			update_post_meta( $note_id, WPCPM_Mentor_Notes::META_STUDENT, $record );
			update_post_meta( $note_id, WPCPM_Mentor_Notes::META_AUDIENCE, WPCPM_Mentor_Notes::AUDIENCE_MENTOR );
			update_post_meta( $note_id, WPCPM_Mentor_Notes::META_STUDENT_NAME, wp_slash( 'Drew Example' ) );
			$created = 1;
			wp_cache_flush();
		}
		echo "ensured note: {$created}\n";
	} else {
		echo "ensured note: already present\n";
	}
	echo wp_json_encode(
		array(
			'ensure_note' => (int) $mentor->ID,
			'created'     => $created,
		)
	) . "\n";
	return;
}

// ------------------------------------------------------------------ group session attendee restoration for no-script session-note scenes
// Ensures an invented example.org mentor has an upcoming group session attended by the named invented student of that mentor,
// leaving any session that holds a non-invented attendee completely untouched.
if ( ! empty( $in['ensure_session_attendee'] ) ) {
	$mid     = isset( $in['mentor'] ) ? (int) $in['mentor'] : 0;
	$sid     = isset( $in['student'] ) ? (int) $in['student'] : 0;
	$mentor  = $mid > 0 ? get_user_by( 'id', $mid ) : false;
	$student = $sid > 0 ? get_user_by( 'id', $sid ) : false;
	if ( ! $mentor || ! preg_match( '/@example\.org$/i', (string) $mentor->user_email ) ) {
		echo "refusing: not an invented Example mentor\n";
		return;
	}
	if ( ! $student || ! preg_match( '/@example\.org$/i', (string) $student->user_email ) ) {
		echo "refusing: not an invented Example student\n";
		return;
	}
	$record   = WPCPM_Mentor_Calls::student_record( (int) $student->ID );
	$assigned = WPCPM_Mentor_Calls::mentor_for_student( (int) $student->ID );
	if ( ! WPCPM_Mentors_Sync::is_record_id( $record ) || ! $assigned instanceof WP_User || (int) $assigned->ID !== (int) $mentor->ID ) {
		echo "refusing: student is not an invented student assigned to this mentor\n";
		return;
	}
	$kept       = 0;
	$already    = false;
	$target_id  = 0;
	foreach ( WPCPM_Group_Sessions::for_mentor( (int) $mentor->ID ) as $session ) {
		if ( (int) get_post_meta( (int) $session->ID, WPCPM_Mentor_Calls::META_START, true ) <= time() ) {
			continue;
		}
		$attendees    = WPCPM_Mentor_Calls::attendees( (int) $session->ID );
		$all_invented = true;
		foreach ( $attendees as $att_id ) {
			$att = get_user_by( 'id', (int) $att_id );
			if ( ! $att || ! preg_match( '/@example\.org$/i', (string) $att->user_email ) ) {
				$all_invented = false;
				break;
			}
		}
		if ( ! $all_invented ) {
			++$kept;
			continue;
		}
		if ( in_array( (int) $student->ID, $attendees, true ) ) {
			$already = true;
			break;
		}
		if ( 0 === $target_id && WPCPM_Mentor_Calls::has_room( (int) $session->ID ) ) {
			$target_id = (int) $session->ID;
		}
	}
	$created = 0;
	$added   = 0;
	if ( ! $already ) {
		if ( 0 === $target_id ) {
			$av   = WPCPM_Mentor_Availability::get( (int) $mentor->ID );
			$tz   = isset( $av['timezone'] ) && '' !== (string) $av['timezone'] ? (string) $av['timezone'] : 'Europe/Warsaw';
			$zone = WPCPM_Mentor_Availability::timezone( $tz );
			$when = new DateTime( 'now', $zone );
			$when->modify( '+5 days' );
			$when->setTime( 15, 0 );
			$prev = get_current_user_id();
			wp_set_current_user( (int) $mentor->ID );
			$made = WPCPM_Group_Sessions::create_sessions( (int) $mentor->ID, array( $when->getTimestamp() ), 60, 6, 'Example topic: reviewing a first patch together.', $zone );
			wp_set_current_user( $prev );
			if ( ! empty( $made[0] ) ) {
				$target_id = (int) $made[0];
				$created   = 1;
			}
		}
		if ( $target_id > 0 ) {
			$why = '';
			if ( WPCPM_Mentor_Calls::add_attendee( $target_id, (int) $student->ID, $record, $why ) ) {
				$added = 1;
			}
		}
		if ( $created > 0 || $added > 0 ) {
			wp_cache_flush();
		}
	}
	echo "ensured session attendee: created={$created} added={$added} kept={$kept}\n";
	echo wp_json_encode(
		array(
			'ensure_session_attendee' => (int) $mentor->ID,
			'student'                 => (int) $student->ID,
			'created'                 => $created,
			'added'                   => $added,
			'kept'                    => $kept,
		)
	) . "\n";
	return;
}

// ------------------------------------------------------------------ student group session state for no-script join/series/leave scenes
// Puts an invented example.org student and their invented mentor into `joinable`, `series`, or `joined` group-session state,
// modifying only sessions whose mentor and every attendee are invented example.org accounts.
if ( ! empty( $in['ensure_student_session'] ) ) {
	$sid     = isset( $in['student'] ) ? (int) $in['student'] : 0;
	$student = $sid > 0 ? get_user_by( 'id', $sid ) : false;
	if ( ! $student || ! preg_match( '/@example\.org$/i', (string) $student->user_email ) ) {
		echo "refusing: not an invented Example student\n";
		return;
	}
	$record = WPCPM_Mentor_Calls::student_record( (int) $student->ID );
	if ( ! WPCPM_Mentors_Sync::is_record_id( $record ) ) {
		echo "refusing: student has no valid record ID\n";
		return;
	}
	$mentor = WPCPM_Mentor_Calls::mentor_for_student( (int) $student->ID );
	if ( ! $mentor instanceof WP_User || ! preg_match( '/@example\.org$/i', (string) $mentor->user_email ) ) {
		echo "refusing: student has no invented Example mentor\n";
		return;
	}
	$mode = isset( $in['mode'] ) ? (string) $in['mode'] : 'joinable';
	if ( ! in_array( $mode, array( 'joinable', 'series', 'joined' ), true ) ) {
		$mode = 'joinable';
	}
	$session_all_invented = static function ( $call_id ) {
		$host = get_user_by( 'id', (int) get_post_meta( (int) $call_id, WPCPM_Mentor_Calls::META_MENTOR, true ) );
		if ( ! $host || ! preg_match( '/@example\.org$/i', (string) $host->user_email ) ) {
			return false;
		}
		foreach ( WPCPM_Mentor_Calls::attendees( (int) $call_id ) as $att_id ) {
			$att = get_user_by( 'id', (int) $att_id );
			if ( ! $att || ! preg_match( '/@example\.org$/i', (string) $att->user_email ) ) {
				return false;
			}
		}
		return true;
	};
	$av   = WPCPM_Mentor_Availability::get( (int) $mentor->ID );
	$tz   = isset( $av['timezone'] ) && '' !== (string) $av['timezone'] ? (string) $av['timezone'] : 'Europe/Warsaw';
	$zone = WPCPM_Mentor_Availability::timezone( $tz );
	$upcoming = array();
	foreach ( WPCPM_Group_Sessions::for_mentor( (int) $mentor->ID ) as $session ) {
		if ( (int) get_post_meta( (int) $session->ID, WPCPM_Mentor_Calls::META_START, true ) > time() ) {
			$upcoming[] = $session;
		}
	}
	// The rig changes only sessions it made itself, marked with FIXTURE_META: a session or series that is not
	// one of them is never joined or left by this helper, even when every account on it is invented.
	$fixture_meta = 'wpcpm_ui_rig_fixture';
	$fixtures     = static function ( $kind ) use ( $upcoming, $fixture_meta, $session_all_invented ) {
		return array_values(
			array_filter(
				$upcoming,
				static function ( $s ) use ( $kind, $fixture_meta, $session_all_invented ) {
					return $kind === (string) get_post_meta( (int) $s->ID, $fixture_meta, true ) && $session_all_invented( (int) $s->ID );
				}
			)
		);
	};
	$make = static function ( $kind, array $days, $topic ) use ( $mentor, $zone, $fixture_meta ) {
		$starts = array();
		foreach ( $days as $d ) {
			$when = new DateTime( 'now', $zone );
			$when->modify( '+' . (int) $d . ' days' );
			$when->setTime( 15, 0 );
			$starts[] = $when->getTimestamp();
		}
		$prev = get_current_user_id();
		wp_set_current_user( (int) $mentor->ID );
		$made = (array) WPCPM_Group_Sessions::create_sessions( (int) $mentor->ID, $starts, 60, 6, $topic, $zone );
		wp_set_current_user( $prev );
		foreach ( $made as $id ) {
			update_post_meta( (int) $id, $fixture_meta, $kind );
		}
		return array_map( 'intval', $made );
	};
	$created = 0;
	$changed = 0;
	$kept    = 0;
	foreach ( $upcoming as $session ) {
		if ( '' !== (string) get_post_meta( (int) $session->ID, $fixture_meta, true ) && ! $session_all_invented( (int) $session->ID ) ) {
			++$kept;
		}
	}
	if ( 'joinable' === $mode ) {
		$own = $fixtures( 'joinable' );
		if ( empty( $own ) ) {
			$created = count( $make( 'joinable', array( 6 ), 'Example topic: group office hour for students.' ) );
		} else {
			foreach ( $own as $session ) {
				if ( WPCPM_Group_Sessions::has_joined( (int) $session->ID, (int) $student->ID ) ) {
					WPCPM_Mentor_Calls::remove_attendee( (int) $session->ID, (int) $student->ID, $record );
					++$changed;
				}
			}
		}
	} elseif ( 'series' === $mode ) {
		$own = $fixtures( 'series' );
		if ( count( $own ) < 2 ) {
			$created = count( $make( 'series', array( 8, 15 ), 'Example series: weekly contributor office hours.' ) );
		} else {
			foreach ( $own as $session ) {
				if ( WPCPM_Group_Sessions::has_joined( (int) $session->ID, (int) $student->ID ) ) {
					WPCPM_Mentor_Calls::remove_attendee( (int) $session->ID, (int) $student->ID, $record );
					++$changed;
				}
			}
		}
	} else {
		$own    = $fixtures( 'joinable' );
		$joined = false;
		foreach ( $own as $session ) {
			if ( WPCPM_Group_Sessions::has_joined( (int) $session->ID, (int) $student->ID ) ) {
				$joined = true;
				break;
			}
		}
		if ( ! $joined ) {
			$target_id = 0;
			foreach ( $own as $session ) {
				if ( WPCPM_Mentor_Calls::has_room( (int) $session->ID ) ) {
					$target_id = (int) $session->ID;
					break;
				}
			}
			if ( 0 === $target_id ) {
				$made      = $make( 'joinable', array( 6 ), 'Example topic: group office hour for students.' );
				$target_id = ! empty( $made[0] ) ? (int) $made[0] : 0;
				$created   = count( $made );
			}
			if ( $target_id > 0 ) {
				$why = '';
				if ( WPCPM_Mentor_Calls::add_attendee( $target_id, (int) $student->ID, $record, $why ) ) {
					$changed = 1;
				}
			}
		}
	}
	if ( $created > 0 || $changed > 0 ) {
		wp_cache_flush();
	}
	echo "ensured student session {$mode}: created={$created} changed={$changed} kept={$kept}\n";
	echo wp_json_encode(
		array(
			'ensure_student_session' => (int) $student->ID,
			'mode'                   => $mode,
			'created'                => $created,
			'changed'                => $changed,
			'kept'                   => $kept,
		)
	) . "\n";
	return;
}

// ------------------------------------------------------------------ quiet student state for no-script "We've already talked" scenes
// Ensures an invented example.org student is listed as quiet with student_flags_mode on, clearing only all-invented
// calls/sessions and preserving every other student's snapshot row and any non-invented call or session.
if ( ! empty( $in['ensure_quiet'] ) ) {
	$sid     = isset( $in['student'] ) ? (int) $in['student'] : 0;
	$student = $sid > 0 ? get_user_by( 'id', $sid ) : false;
	if ( ! $student || ! preg_match( '/@example\.org$/i', (string) $student->user_email ) ) {
		echo "refusing: not an invented Example student\n";
		return;
	}
	$record = WPCPM_Mentor_Calls::student_record( (int) $student->ID );
	if ( ! WPCPM_Mentors_Sync::is_record_id( $record ) ) {
		echo "refusing: student has no valid record ID\n";
		return;
	}
	$mentor = WPCPM_Mentor_Calls::mentor_for_student( (int) $student->ID );
	if ( $mentor instanceof WP_User && ! preg_match( '/@example\.org$/i', (string) $mentor->user_email ) ) {
		echo "refusing: student's mentor is not an invented Example account\n";
		return;
	}
	$settings = (array) get_option( 'wpcpm_settings', array() );
	$mode_on  = isset( $settings['student_flags_mode'] ) && WPCPM_Student_Flags::MODE_ON === (string) $settings['student_flags_mode'];
	$snapshot = get_option( WPCPM_Student_Flags::OPT_SNAPSHOT, array() );
	$snap_at  = ( is_array( $snapshot ) && isset( $snapshot['at'] ) ) ? (int) $snapshot['at'] : 0;
	$ref_now  = min( $now, time() );
	$notice   = $mode_on ? WPCPM_Student_Flags::notice_row( (int) $student->ID, false, $now ) : null;
	if ( $mode_on && null !== $notice && $snap_at > 0 && $snap_at <= $ref_now - 60 ) {
		echo "ensured quiet: already present\n";
		echo wp_json_encode(
			array(
				'ensure_quiet' => (int) $student->ID,
				'changed'      => 0,
				'trashed'      => 0,
				'removed'      => 0,
				'kept'         => 0,
			)
		) . "\n";
		return;
	}
	$trashed = 0;
	$removed = 0;
	$kept    = 0;
	// Only what can break a quiet stretch goes: a call or session from the last 60 days (the longest quiet
	// setting, WPCPM_Student_Flags::threshold()) or ahead, and activity stamped in those 60 days. Older
	// history is the student's and stays.
	$window = $ref_now - 60 * DAY_IN_SECONDS;
	foreach ( WPCPM_Mentor_Calls::for_student( (int) $student->ID, false ) as $call ) {
		if ( (int) get_post_meta( (int) $call->ID, WPCPM_Mentor_Calls::META_START, true ) <= $window ) {
			continue;
		}
		$host         = get_user_by( 'id', (int) get_post_meta( (int) $call->ID, WPCPM_Mentor_Calls::META_MENTOR, true ) );
		$all_invented = $host && preg_match( '/@example\.org$/i', (string) $host->user_email );
		if ( $all_invented ) {
			foreach ( WPCPM_Mentor_Calls::attendees( (int) $call->ID ) as $att_id ) {
				$att = get_user_by( 'id', (int) $att_id );
				if ( ! $att || ! preg_match( '/@example\.org$/i', (string) $att->user_email ) ) {
					$all_invented = false;
					break;
				}
			}
		}
		if ( ! $all_invented ) {
			++$kept;
			continue;
		}
		if ( WPCPM_Mentor_Calls::capacity( (int) $call->ID ) > 1 ) {
			WPCPM_Mentor_Calls::remove_attendee( (int) $call->ID, (int) $student->ID, $record );
			++$removed;
		} else {
			wp_trash_post( (int) $call->ID );
			++$trashed;
		}
	}
	foreach ( array( WPCPM_Sign_Ins::META_SIGN_IN, WPCPM_Sign_Ins::META_VISIT, WPCPM_Student_Activity::META_REPORT, WPCPM_Student_Activity::META_EDITED, WPCPM_Student_Activity::META_TALKED ) as $key ) {
		$stamp = get_user_meta( (int) $student->ID, $key, true );
		$at    = is_array( $stamp ) ? ( isset( $stamp['at'] ) && is_numeric( $stamp['at'] ) ? (int) $stamp['at'] : 0 ) : ( is_numeric( $stamp ) ? (int) $stamp : 0 );
		if ( $at > $window ) {
			delete_user_meta( (int) $student->ID, $key );
		}
	}
	// The quiet clock starts at the later of the account date and the track's start (clock_start()). Either one
	// inside the 60-day window moves back to 90 days, so the student is quiet at any setting; older dates stay.
	$old = $ref_now - 90 * DAY_IN_SECONDS;
	if ( empty( $student->user_registered ) || strtotime( (string) $student->user_registered . ' UTC' ) > $window ) {
		wp_update_user(
			array(
				'ID'              => (int) $student->ID,
				'user_registered' => gmdate( 'Y-m-d H:i:s', $old ),
			)
		);
	}
	$program = get_user_meta( (int) $student->ID, WPCPM_Students_Sync::META_PROGRAM, true );
	if ( is_array( $program ) && ! empty( $program['start'] ) && strtotime( (string) $program['start'] . ' UTC' ) > $window ) {
		$program['start'] = gmdate( 'Y-m-d', $old );
		update_user_meta( (int) $student->ID, WPCPM_Students_Sync::META_PROGRAM, $program );
	}
	$settings['student_flags_mode'] = WPCPM_Student_Flags::MODE_ON;
	update_option( 'wpcpm_settings', $settings );
	$rows = ( is_array( $snapshot ) && isset( $snapshot['rows'] ) && is_array( $snapshot['rows'] ) ) ? array_values( $snapshot['rows'] ) : array();
	$rows = array_values(
		array_filter(
			$rows,
			static function ( $r ) use ( $student ) {
				return ! is_array( $r ) || ! isset( $r['user_id'] ) || (int) $r['user_id'] !== (int) $student->ID;
			}
		)
	);
	$rows[] = array(
		'user_id'      => (int) $student->ID,
		'record'       => $record,
		'name'         => (string) $student->display_name,
		'days'         => 90,
		'last_at'      => $old,
		'last_kind'    => 'start',
		'mentor_id'    => $mentor instanceof WP_User ? (int) $mentor->ID : 0,
		'manager_id'   => 0,
		'test'         => false,
		'reminded_at'  => 0,
		'would_remind' => false,
		'start_from'   => 'account',
	);
	update_option(
		WPCPM_Student_Flags::OPT_SNAPSHOT,
		array(
			'at'   => $ref_now - HOUR_IN_SECONDS,
			'rows' => $rows,
		),
		false
	);
	wp_cache_flush();
	echo "ensured quiet: 1\n";
	echo wp_json_encode(
		array(
			'ensure_quiet' => (int) $student->ID,
			'changed'      => 1,
			'trashed'      => $trashed,
			'removed'      => $removed,
			'kept'         => $kept,
		)
	) . "\n";
	return;
}

// ------------------------------------------------------------------ AI Mentor memory state for no-script forget scenes
// Stores two neutral profile items and a session summary for an invented example.org student,
// leaving every other account's memory untouched.
if ( ! empty( $in['ensure_tutor_memory'] ) ) {
	$sid     = isset( $in['student'] ) ? (int) $in['student'] : 0;
	$student = $sid > 0 ? get_user_by( 'id', $sid ) : false;
	if ( ! $student || ! preg_match( '/@example\.org$/i', (string) $student->user_email ) ) {
		echo "refusing: not an invented Example student\n";
		return;
	}
	if ( ! in_array( WPCPM_Roles::ROLE_STUDENT, (array) $student->roles, true ) ) {
		echo "refusing: account does not hold the student role\n";
		return;
	}
	$record = WPCPM_Mentor_Calls::student_record( (int) $student->ID );
	if ( ! WPCPM_Mentors_Sync::is_record_id( $record ) ) {
		echo "refusing: student has no valid record ID\n";
		return;
	}
	$items        = array(
		'Understands WordPress hooks and filter priorities',
		'Comfortable running the standalone PHP test suites',
	);
	$summary_body = 'Practiced reading filter hooks and checking PHP test output.';
	$enabled      = WPCPM_Tutor_Memory::is_enabled();
	$installed    = WPCPM_Tutor_Memory::exists();
	$profile      = $installed ? WPCPM_Tutor_Memory::get_profile( (int) $student->ID ) : array();
	$summary      = $installed ? WPCPM_Tutor_Memory::latest_summary( (int) $student->ID ) : null;
	$has_items    = isset( $profile['mastered'] ) && $profile['mastered'] === $items;
	$has_summary  = is_array( $summary ) && isset( $summary['body'] ) && $summary['body'] === $summary_body;
	if ( $enabled && $installed && $has_items && $has_summary ) {
		echo "ensured tutor memory: already present\n";
		echo wp_json_encode(
			array(
				'ensure_tutor_memory' => (int) $student->ID,
				'changed'             => 0,
			)
		) . "\n";
		return;
	}
	if ( ! $enabled ) {
		$settings                 = (array) get_option( 'wpcpm_settings', array() );
		$settings['tutor_memory'] = true;
		update_option( 'wpcpm_settings', $settings );
	}
	if ( ! $installed ) {
		WPCPM_Tutor_Memory::install();
	}
	WPCPM_Tutor_Memory::save_profile(
		(int) $student->ID,
		$record,
		array(
			'mastered'    => $items,
			'shaky'       => array(),
			'preferences' => array(),
			'blockers'    => array(),
			'forgotten'   => array(),
		)
	);
	WPCPM_Tutor_Memory::save_summary( (int) $student->ID, $record, gmdate( 'Y-m-d', $now ), $summary_body );
	wp_cache_flush();
	echo "ensured tutor memory: 1\n";
	echo wp_json_encode(
		array(
			'ensure_tutor_memory' => (int) $student->ID,
			'changed'             => 1,
		)
	) . "\n";
	return;
}

// ------------------------------------------------------------------ events
if ( 'a' !== $events ) {
	$keep = array( 'Office hours: your first patch', 'Accessibility checks in practice' );
	$gone = 0;
	foreach ( get_posts( array( 'post_type' => 'wpcpm_sponsor_event', 'post_status' => 'any', 'numberposts' => -1 ) ) as $p ) {
		if ( 'b' === $events && in_array( $p->post_title, $keep, true ) ) {
			continue;
		}
		wp_delete_post( $p->ID, true );
		++$gone;
	}
	echo "events {$events}: {$gone} taken away\n";
}

// ------------------------------------------------------------------ students
// p0: the copy's own pending rows move to Graduate, in every roster and in the unlinked list.
global $wpdb;
$moved = 0;
foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'wpcpm_roster_' ) . '%' ) ) as $opt ) { // phpcs:ignore WordPress.DB
	$v = get_option( $opt );
	if ( ! is_array( $v ) || empty( $v['rows'] ) || ! is_array( $v['rows'] ) ) {
		continue;
	}
	$changed = false;
	foreach ( $v['rows'] as $k => $row ) {
		if ( is_array( $row ) && isset( $row['status'] ) && 'Pending graduation' === trim( (string) $row['status'] ) ) {
			$v['rows'][ $k ]['status'] = 'Graduate';
			$changed                   = true;
			++$moved;
		}
	}
	if ( $changed ) {
		update_option( $opt, $v, false );
	}
}
echo "students p0: {$moved} pending roster rows moved to Graduate\n";

/** An invented record ID in Airtable's shape, the same for the same input. */
$rec = static function ( $seed ) {
	$chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
	$hash  = md5( 'ui-rig-gate-7' . $seed );
	$id    = 'recGat';
	for ( $i = 0; $i < 11; $i++ ) {
		$id .= $chars[ hexdec( substr( $hash, $i * 2, 2 ) ) % strlen( $chars ) ];
	}
	return $id;
};

/** An invented account, made with no hook of a new account; answers its ID. */
$account = static function ( $login, $name, $role = '' ) {
	$u = get_user_by( 'login', $login );
	if ( $u ) {
		return (int) $u->ID;
	}
	$parts = explode( ' ', $name, 2 );
	$id    = wp_insert_user(
		array(
			'user_login'   => $login,
			'user_email'   => $login . '@example.org',
			'user_pass'    => wp_generate_password( 32 ),
			'display_name' => $name,
			'first_name'   => $parts[0],
			'last_name'    => isset( $parts[1] ) ? $parts[1] : '',
			'role'         => $role,
		)
	);
	return is_wp_error( $id ) ? 0 : (int) $id;
};

// The tracks the copy defines: one with an hours target, one with none where there is one.
$tracks = array_keys( WPCPM_Program::labels() );
$target = '';
$none   = '';
foreach ( $tracks as $t ) {
	if ( WPCPM_Program::has_hours_target( $t ) && '' === $target ) {
		$target = $t;
	}
	if ( ! WPCPM_Program::has_hours_target( $t ) && '' === $none ) {
		$none = $t;
	}
}
$out['tracks'] = array(
	'all'       => $tracks,
	'target'    => $target,
	'no_target' => $none,
);

if ( 'p0' !== $students ) {
	$design = isset( $schools['Example School of Design'] ) ? (string) $schools['Example School of Design'] : '';
	$inst   = isset( $schools['Example Institute of Technology'] ) ? (string) $schools['Example Institute of Technology'] : '';
	$comm   = isset( $schools['Example Community College'] ) ? (string) $schools['Example Community College'] : '';
	$univ   = isset( $schools['Example University'] ) ? (string) $schools['Example University'] : '';
	if ( '' === $design || '' === $inst ) {
		echo "refusing: the invented schools' records were not handed over\n";
		return;
	}
	$names_of = array(
		$design => 'Example School of Design',
		$inst   => 'Example Institute of Technology',
		$comm   => 'Example Community College',
		$univ   => 'Example University',
	);

	// Two invented institutions of the index: a test one (its name starts TEST) and, for p60, a fifth real one.
	$index_row = static function ( $record, $name, $from ) {
		$row               = WPCPM_Institutions_Index::row( $from );
		$row               = is_array( $row ) ? $row : WPCPM_Institutions_Index::empty_row();
		$row['record_id']  = $record;
		$row['name']       = $name;
		$row['website']    = 'academy.example.org';
		$row['contact_person'] = 'Sage Example';
		$row['contact_email']  = 'sage.example@example.org';
		WPCPM_Institutions_Index::insert( $row );
		WPCPM_Institutions_Index::forget_cached();
		return WPCPM_Institutions_Index::has( $record );
	};
	$test = $rec( 'test-academy' );
	$tname = 'TEST Example Academy of Design, Media and the Applied Arts';
	echo $index_row( $test, $tname, $design ) ? "made index row {$tname}\n" : "not made index row {$tname}\n";
	$names_of[ $test ] = $tname;
	// Round 7b: an invented school whose name is one unbroken word of 40 characters.
	$longschool = $rec( 'long-word-school' );
	$lname      = 'Exampleinstituteforappliedwebengineering';
	echo $index_row( $longschool, $lname, $design ) ? "made index row {$lname}\n" : "not made index row {$lname}\n";
	$names_of[ $longschool ] = $lname;

	// The mentor whose Mentor Report Card lists the first pending student.
	$mentor_id = $account( 'harper.example', 'Harper Example', 'wpcpm_mentor' );
	$mentor    = array(
		'record_id'     => $rec( 'mentor-harper' ),
		'name'          => 'Harper Example',
		'email'         => 'harper.example@example.org',
		'username'      => '',
		'profile'       => '',
		'slack'         => '',
		'jobline'       => '',
		'location'      => '',
		'website'       => '',
		'website_label' => '',
		'github'        => '',
		'teams'         => array(),
		'avatar'        => '',
	);
	$mentees   = array();

	/*
	 * One pending student: the roster row, and with an account its program row, mentor, course and stamp.
	 * $s: key, name, school (record), end, hours, course, mentor ('' for none), at (0 for no stamp), before,
	 * account (bool).
	 */
	$pending = static function ( array $s ) use ( $rec, $account, $now, $names_of, $mentor, &$mentees ) {
		$record = $rec( 'student-' . $s['key'] );
		$login  = sanitize_user( strtolower( str_replace( ' ', '.', $s['key'] ) ), true );
		$uid    = ! empty( $s['account'] ) ? $account( $login, $s['name'] ) : 0;
		$school = (string) $s['school'];
		$row    = array(
			'record_id'   => $record,
			'name'        => $s['name'],
			'email'       => $login . '@example.org',
			'status'      => 'Pending graduation',
			'institution' => $school,
			'start'       => '2026-02-02',
			'end'         => $s['end'],
			'has_mentor'  => '' !== $s['mentor'],
			'username'    => '',
			'mentor_name' => $s['mentor'],
			'team'        => 'Core',
			'hours'       => $s['hours'],
			'reports'     => array(),
			'user_id'     => $uid,
		);
		WPCPM_Roster_Index::insert( $school, $row );
		if ( $uid > 0 ) {
			$program = array(
				'record_id'      => $record,
				'name'           => $s['name'],
				'email'          => $login . '@example.org',
				'program'        => 'Pending graduation',
				'is_past'        => false,
				'start'          => '2026-02-02',
				'end'            => $s['end'],
				'institution'    => isset( $names_of[ $school ] ) ? $names_of[ $school ] : '',
				'profile'        => '',
				'username'       => '',
				'slack'          => '',
				'team'           => 'Core',
				'website'        => '',
				'link'           => '',
				'tutor'          => '',
				'field_of_study' => 'Computer Science',
				'accessibility'  => '',
			);
			update_user_meta( $uid, 'wpcpm_student_record_id', $record );
			update_user_meta( $uid, 'wpcpm_student_active', '1' );
			update_user_meta( $uid, 'wpcpm_student_program', $program );
			update_user_meta( $uid, 'wpcpm_student_institution', $school );
			update_user_meta( $uid, 'wpcpm_student_updated', $now );
			if ( '' !== $s['course'] ) {
				update_user_meta( $uid, 'wpcpm_student_course', $s['course'] );
			}
			if ( 'Harper Example' === $s['mentor'] ) {
				update_user_meta( $uid, 'wpcpm_student_mentor', $mentor );
				$mentees[] = array_merge( $program, array( 'status' => 'Pending graduation', 'hours' => $s['hours'] ) );
				unset( $mentees[ count( $mentees ) - 1 ]['program'] );
			}
			if ( $s['at'] > 0 ) {
				update_user_meta(
					$uid,
					'wpcpm_student_pending_since',
					array(
						'at'     => (int) $s['at'],
						'before' => ! empty( $s['before'] ),
					)
				);
			}
		}
		return $uid > 0 ? $uid : $record;
	};

	$day   = DAY_IN_SECONDS;
	$first = $pending(
		array(
			'key'     => 'riley example',
			'name'    => 'Riley Example',
			'school'  => $design,
			'end'     => '2026-10-30',
			'hours'   => '152',
			'course'  => $target,
			'mentor'  => 'Harper Example',
			'at'      => $now - 9 * $day,
			'before'  => false,
			'account' => true,
		)
	);
	$second = $pending(
		array(
			'key'     => 'jules example',
			'name'    => 'Examplegraduatewaitingonthefinalquizpass Example',
			'school'  => $longschool,
			'end'     => '2026-11-06',
			'hours'   => '87.5',
			'course'  => '' !== $none ? $none : $target,
			'mentor'  => '',
			'at'      => $now - 2 * $day,
			'before'  => true,
			'account' => true,
		)
	);
	$third = $pending(
		array(
			'key'     => 'sage example',
			'name'    => 'Sage Example',
			'school'  => $test,
			'end'     => '2026-09-25',
			'hours'   => '150',
			'course'  => $target,
			'mentor'  => 'Christopherexample Wojciechowskaexample',
			'at'      => $now - 20 * $day,
			'before'  => false,
			'account' => true,
		)
	);
	echo "made pending students: 2 real and 1 at the test institution\n";
	$out['pending_student'] = (int) $first;
	$out['pending_mentor']  = (int) $mentor_id;

	if ( 'p60' === $students ) {
		$fifth = $rec( 'academy-of-arts' );
		echo $index_row( $fifth, 'Example Academy of Arts', $design ) ? "made index row Example Academy of Arts\n" : "not made index row Example Academy of Arts\n";
		$names_of[ $fifth ] = 'Example Academy of Arts';
		$five    = array_values( array_filter( array( $design, $inst, $comm, $univ, $fifth ) ) );
		$mentors = array( 'Harper Example', 'Rowan Mentor Example', 'Indigo Example', '', 'Marlowe Example' );
		$courses = array_values( array_filter( array( $target, $none ) ) );
		for ( $n = 1; $n <= 57; $n++ ) {
			$stamp  = 0 === $n % 11 ? 0 : $now - ( ( $n * 7 ) % 31 + 1 ) * $day;
			$pending(
				array(
					'key'     => sprintf( 'learner %02d example', $n ),
					'name'    => sprintf( 'Learner %02d Example', $n ),
					'school'  => $five[ $n % count( $five ) ],
					'end'     => gmdate( 'Y-m-d', strtotime( '2026-09-01' ) + ( ( $n * 5 ) % 70 ) * DAY_IN_SECONDS ),
					'hours'   => 0 === $n % 9 ? '' : (string) ( 100 + ( $n * 13 ) % 90 ),
					'course'  => $courses ? $courses[ $n % count( $courses ) ] : '',
					'mentor'  => $mentors[ $n % count( $mentors ) ],
					'at'      => $stamp,
					'before'  => 0 === $n % 4,
					// One roster row with no account at all: no link, no day.
					'account' => 30 !== $n,
				)
			);
		}
		echo "made pending students: 57 more over five institutions, one with no account\n";
		// Round 7b: one more under an invented school the pipeline index does not list (its roster only).
		$pending(
			array(
				'key'     => 'unlisted example',
				'name'    => 'Unlisted Example',
				'school'  => $rec( 'school-not-in-the-index' ),
				'end'     => '2026-10-15',
				'hours'   => '140',
				'course'  => $target,
				'mentor'  => 'Indigo Example',
				'at'      => $now - 5 * $day,
				'before'  => false,
				'account' => true,
			)
		);
		echo "made pending student: one under a school the index does not list\n";
	}

	if ( $mentor_id > 0 ) {
		update_user_meta( $mentor_id, 'wpcpm_mentor_record_id', $mentor['record_id'] );
		update_user_meta( $mentor_id, 'wpcpm_mentor_active', '1' );
		update_user_meta( $mentor_id, 'wpcpm_mentees', $mentees );
		update_user_meta( $mentor_id, 'wpcpm_mentee_count', count( $mentees ) );
		update_user_meta( $mentor_id, 'wpcpm_mentee_past_count', 0 );
		update_user_meta( $mentor_id, 'wpcpm_mentees_updated', $now );
		echo 'made mentor Harper Example with ' . count( $mentees ) . " students\n";
	}
}

wp_cache_flush();
echo wp_json_encode( $out ) . "\n";
