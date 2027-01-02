<?php
/**
 * The invitations in the Students view of the Administrator Dashboard (1.123.140): what the wp-admin Students screen's
 * Accounts tab held, in the one list of students.
 *
 * - **The list stays a list.** The field Invitation is always there; the day each was invited and the buttons come only
 *   while it holds a choice.
 * - **A person is invited once.** A student with two enrollments has one button.
 * - **A press comes back to the list as it stood**, with its outcome.
 * - **Nobody is offered who cannot be sent one:** no account, an account without the Student role, one in the queue.
 *
 * Several at once are bin/test-students-bulk.php's.
 *
 * Run: php bin/test-student-invites.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require __DIR__ . '/stubs/students-world.php';

echo "=== The list, and the field that narrows it ===\n";

here();
$html = page();
ck( 'as the list opens: its six columns, no button on a row, and the field Invitation with its three choices', array(
	heads_in( $html ),
	has( plain( $html ), 'Send invite Example' ),
	1 === preg_match( '#<select[^>]*name="wpcpm_students_invite"[^>]*>(.*?)</select>#s', $html, $m ) ? plain( str_replace( '</option>', ' | ', $m[1] ) ) : '',
), array( array( 'Student', 'Track', 'State', 'Mentor', 'Started', 'Hours' ), false, 'All | Never invited | Invited |' ) );

$never = page( array( 'wpcpm_students_invite' => 'never' ) );
ck( 'Never invited: the current ones with an account and the Student role that no invitation was sent to, each with its day and its button', array( heads_in( $never ), rows_in( $never ) ), array(
	array( 'Student', 'Track', 'State', 'Started', 'Invitation sent', 'Action' ),
	array(
		array( 'Example Ada Wyższa Szkoła Górnołąćka', 'Developer', 'Enrolled', '1 September 2026', 'Never', 'Send invite Example Ada' ),
		array( 'Example Bob Wyższa Szkoła Górnołąćka', 'Developer', 'Enrolled', '1 September 2026', 'Never', 'Send invite Example Bob' ),
		array( 'Example Dan Wyższa Szkoła Górnołąćka', 'Developer', 'Enrolled', '1 September 2026', 'Waiting to be sent', '' ),
		array( 'Example Eve Wyższa Szkoła Górnołąćka', 'Developer', 'Enrolled', '1 September 2026', 'On hold Check that the account is this person\'s, then press Send invite.', 'Send invite Example Eve' ),
	),
) );
ck( 'what is chosen is said over the list, and Clear all takes it off', array( has( plain( $never ), 'Invitation: Never invited' ), has( $never, 'Clear all' ) ), array( true, true ) );

$every = page( array( 'wpcpm_students_show' => 'all', 'wpcpm_students_invite' => 'never' ) );
ck( 'under All, those who left too', array_column( rows_in( $every ), 0 ),
	array( 'Example Ada Wyższa Szkoła Górnołąćka', 'Example Bob Wyższa Szkoła Górnołąćka', 'Example Bob Wyższa Szkoła Górnołąćka', 'Example Dan Wyższa Szkoła Górnołąćka', 'Example Eve Wyższa Szkoła Górnołąćka', 'Example Hal Wyższa Szkoła Górnołąćka' )
);
ck( 'a student with two enrollments has one button, on the first', substr_count( plain( $every ), 'Send invite Example Bob' ), 1 );

$sent = page( array( 'wpcpm_students_invite' => 'sent' ) );
ck( 'Invited: who was, with the day, and a second one to send', array_map( static function ( $r ) { return array( $r[0], $r[4], $r[5] ); }, rows_in( $sent ) ), array(
	array( 'Example Cid Wyższa Szkoła Górnołąćka', '3 September 2026', 'Resend invite Example Cid' ),
	array( 'Example Ida Wyższa Szkoła Górnołąćka', '10 September 2026', 'Resend invite Example Ida' ),
) );
ck( 'sorted by the day, the last invited first', array_column( rows_in( page( array( 'wpcpm_students_invite' => 'sent', 'wpcpm_students_sort' => 'invited', 'wpcpm_students_dir' => 'desc' ) ) ), 0 ), array( 'Example Ida Wyższa Szkoła Górnołąćka', 'Example Cid Wyższa Szkoła Górnołąćka' ) );
ck( 'a choice the field does not have narrows nothing', array( count( rows_in( page( array( 'wpcpm_students_invite' => 'maybe' ) ) ) ), count( rows_in( page( array( 'wpcpm_students_invite' => array( 'never' ) ) ) ) ) ), array( 7, 7 ) );
// The file's cells, as handle_csv() makes them of the address's choices; the second column is the student.
$privately = static function ( $name, ...$args ) {
	$method = new ReflectionMethod( View::class, $name );
	if ( PHP_VERSION_ID < 80100 ) { $method->setAccessible( true ); }
	return $method->invoke( null, ...$args );
};
View::forget();
ck( 'the rows the file is made of hold the same people', array_column( array_slice( $privately( 'matrix', $privately( 'picked', 'all', '', array( 'invite' => 'sent' ) ) ), 1 ), 1 ), array( 'Example Cid', 'Example Ida' ) );
ck( 'the file keeps the choice', has( $never, '<input type="hidden" name="wpcpm_students_invite" value="never" />' ), true );
$none = page( array( 'wpcpm_students_invite' => 'never', 'wpcpm_students_find' => 'nobody' ) );
ck( 'nobody left: no bar and no button', array( boxes( $none ), has( $none, 'method="post"' ), has( plain( $none ), 'No student matches.' ) ), array( array(), false, true ) );
$GLOBALS['on_site'] = false;
$off                = page( array( 'wpcpm_students_invite' => 'never' ) );
$GLOBALS['on_site'] = true;
ck( 'while the site does not keep the record: no field, no narrowing, no button', array( has( $off, '<select id="wpcpm-students-invite"' ), count( rows_in( $off ) ), has( $off, 'method="post"' ) ), array( false, 7, false ) );

echo "\n=== Sending one ===\n";

here();
$at          = array( 'wpcpm_students_invite' => 'never', 'wpcpm_students_track' => 'track-dev', 'wpcpm_students_sort' => 'started' );
list( $one ) = form_with( page( $at ), 'Send invite Example Ada' );
ck( 'the row\'s button posts the student and the list as it stood', array( $one['action'] ?? '', $one['_wpnonce'] ?? '', $one[ Invites::FIELD_ONE ] ?? '', $one['wpcpm_students_track'] ?? '', $one['wpcpm_students_invite'] ?? '' ), array( Invites::ACTION, 'nonce-' . Invites::ACTION, '201', 'track-dev', 'never' ) );
ck( 'it is sent at once, asks nothing, and comes back to the list as it stood', array( press( (array) $one, false ), $GLOBALS['sent'], said() ), array( 'redirect:' . HERE . '&wpcpm_students_track=track-dev&wpcpm_students_invite=never&wpcpm_students_sort=started', array( 201 ), 'Invitation email sent to Example Ada.' ) );
$GLOBALS['send_answer'] = new WP_Error( 'invite-too-soon', 'x' );
press( (array) $one );
ck( 'one not sent says why', said(), 'Nothing was sent: this person was sent an invitation a moment ago.' );

echo "\n=== On one student's card ===\n";

here();
$card = HERE . '&wpcpm_enrollment=cid';
$drawn = static function ( array $one ): string {
	ob_start();
	if ( array() !== $one ) { ( $one['hidden'] )(); }
	return (string) ob_get_clean();
};
ck( 'the day of the invitation; none for an account that is no student\'s, and none for no account', array( plain( Invites::words( 203 ) ), Invites::words( 207 ), Invites::words( 0 ) ), array( '3 September 2026', '', '' ) );
ck( 'never invited; in the queue; on hold, with what to do', array( plain( Invites::words( 201 ) ), plain( Invites::words( 204 ) ), plain( Invites::words( 205 ) ) ), array( 'Never', 'Waiting to be sent', 'On hold Check that the account is this person\'s, then press Send invite.' ) );
ck( 'its button among the card\'s decisions: the first or another, asked before it goes; none for one on its way, for no student and for no account', array_map( static function ( $id ) use ( $card ) { $one = Invites::decision( $id, $card ); return array( $one['label'] ?? '', $one['kind'] ?? '', $one['confirm'] ?? '' ); }, array( 201, 203, 205, 204, 207, 0 ) ), array(
	array( 'Send invite', 'secondary', 'Send this student an email with a link to set a password?' ),
	array( 'Resend invite', 'secondary', 'Send this student a new invitation? The link in their earlier one stops working.' ),
	array( 'Send invite', 'secondary', 'Send this student an email with a link to set a password?' ),
	array( '', '', '' ),
	array( '', '', '' ),
	array( '', '', '' ),
) );
$one = as_drawn( '<form method="post" action="https://example.test/wp-admin/admin-post.php">' . $drawn( Invites::decision( 203, $card ) ) . '</form>' );
ck( 'the press comes back to the card', array( press( (array) $one, false ), $GLOBALS['sent'] ), array( 'redirect:' . $card, array( 203 ) ) );
ob_start();
Invites::messages( '' );
ck( 'which says what came of it, once', plain( (string) ob_get_clean() ), 'Invitation email sent to Example Cid.' );

echo "\n=== A run, and who may ===\n";

here();
$GLOBALS['invite_run']      = array( 'total' => 12, 'started' => 1, 'finished' => 0, 'unsent' => 0 );
$GLOBALS['invite_progress'] = array( 'running' => true, 'sent' => 3, 'total' => 12, 'waiting' => 9, 'count' => 'Sending: 3 of 12 sent.', 'detail' => '9 still to go.' );
ck( 'while a run goes: how far it is, a link that looks again and a Stop, on every list, since invitations are sent from every list', array_map( static function ( $get ) { return has( plain( page( $get ) ), 'Sending: 3 of 12 sent. 9 still to go. Check again Stop and cancel the remaining 9' ); }, array( array( 'wpcpm_students_invite' => 'never' ), array(), array( 'wpcpm_students_show' => 'left' ) ) ), array( true, true, true ) );
ck( 'Check again is the list as it stands', has( page( array( 'wpcpm_students_show' => 'left' ) ), '<a href="' . esc_url( HERE . '&wpcpm_students_show=left' ) . '">Check again</a>' ), true );
$GLOBALS['invite_run']      = array( 'total' => 12, 'started' => 1, 'finished' => 2, 'unsent' => 2 );
$GLOBALS['invite_progress'] = array( 'sent' => 10, 'total' => 12 );
ck( 'over with some not sent: how many, and where they are', has( plain( page( array( 'wpcpm_students_invite' => 'never' ) ) ), 'The last run of invitations is over: 10 of 12 were sent. Anyone it left out is still under Never invited, or can be sent another from Invited.' ), true );
$GLOBALS['invite_run']      = array( 'total' => 2, 'started' => 1, 'finished' => time() - 60, 'unsent' => 0 );
$GLOBALS['invite_progress'] = array( 'sent' => 2, 'total' => 2 );
$over = page( array( 'wpcpm_students_invite' => 'never' ) );
$last = preg_match( '#<a href="([^"]*)">See who was invited last</a>#', $over, $m ) ? html_entity_decode( $m[1] ) : '';
parse_str( (string) parse_url( $last, PHP_URL_QUERY ), $way );
ck( 'over with every one sent: when, and the way to who they were', array( has( plain( $over ), 'All 2 invitations were sent, the last one on ' . WPCPM_Dates::moment( time() - 60 ) ), $way ), array( true, array( 'wpcpm_view' => 'students', 'wpcpm_students_show' => 'all', 'wpcpm_students_invite' => 'sent', 'wpcpm_students_sort' => 'invited', 'wpcpm_students_dir' => 'desc' ) ) );
unset( $way['wpcpm_view'] );
ck( 'which is the list of the invited, the last one first', array_column( rows_in( page( $way ) ), 0 ), array_reverse( array_column( rows_in( page( array( 'wpcpm_students_dir' => 'asc' ) + $way ) ), 0 ) ) );
here();
list( $one ) = form_with( page( array( 'wpcpm_students_invite' => 'never' ) ), 'Send invite Example Ada' );
ck( 'refused without the nonce, then to a member, then while the site does not keep the record', array(
	has( press( array( '_wpnonce' => 'bad' ) + (array) $one ), 'nonce:' ),
	has( press( (array) $one, true, 40 ), 'permission' ),
	( static function () use ( $one ) { $GLOBALS['on_site'] = false; $said = press( (array) $one ); $GLOBALS['on_site'] = true; return has( $said, 'only once the site keeps' ); } )(),
	$GLOBALS['sent'],
), array( true, true, true, array() ) );

printf( "\n%s (%d checks)\n", $fails ? $fails . ' FAILED' : 'ALL PASS', $total );
exit( $fails ? 1 : 0 );
