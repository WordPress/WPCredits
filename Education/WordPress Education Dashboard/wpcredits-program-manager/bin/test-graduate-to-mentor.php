<?php
/**
 * A graduate who becomes a mentor (1.123.184): what their own Student Report Card offers them, and what an Administrator
 * reads on their application.
 *
 * - **The card is the graduate's alone**: drawn on their own page, after graduating, while the form can be filled in. Never
 *   to somebody who is a mentor, of any standing, and never beside an application that is still under way: its line says
 *   where that one is instead.
 * - **Whoever could not be told from the form's own check is not told here**: a mentor and an open application are found as
 *   the form finds them, by address and by username.
 * - **An applicant is a graduate** when a graduated enrollment holds their address, or else their username, however either
 *   is spelled. Worked out as the page is drawn, from one reading of the list for all the rows.
 *
 * The form, the applications, the enrollments and the graduates are the plugin's own. Every person is invented.
 *
 * Run: php bin/test-graduate-to-mentor.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/mentor-applications-world.php';
require_once __DIR__ . '/stubs/settings-link.php';

if ( ! function_exists( '_prime_post_caches' ) ) {
	function _prime_post_caches( $ids, $terms = true, $meta = true ) {}
}

/** The live tracks, as far as an application names one. */
class WPCPM_Tracks {
	public static function live() { return array( 'Example track status' => array( 'key' => 'developer', 'label' => 'Developer Track' ), 'Example design status' => array( 'key' => 'designer', 'label' => 'Designer Track' ) ); }
}
class WPCPM_Program {
	public static function labels() { return array( 'Example track status' => 'WordPress Developer Track' ); }
}

foreach ( array( 'class-wpcpm-contribution-teams', 'modules/class-wpcpm-countries-added', 'modules/class-wpcpm-countries', 'modules/class-wpcpm-people-keys', 'modules/class-wpcpm-enrollments', 'modules/class-wpcpm-enrollment-card', 'modules/class-wpcpm-mentor-applications-bulk', 'modules/class-wpcpm-mentor-applications-bulk-view', 'modules/class-wpcpm-mentor-applications-view' ) as $file ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/' . $file . '.php';
}

class_alias( 'WPCPM_Mentor_Application_Form', 'Form' );
class_alias( 'WPCPM_Enrollment_States', 'States' );

const ONE      = 'wpcpm_mentor_applications_one';
const ADA      = 21;
const STUDENTS = 'https://example.test/administrator-dashboard/?wpcpm_view=students';

/** An enrollment of an account, as the record holds it and as the list of people says it. */
function enrolled( $key, $user, $state, array $more = array() ) {
	$post              = new WP_Post();
	$post->ID          = $GLOBALS['next_id']++;
	$post->post_type   = WPCPM_Enrollments::POST_TYPE;
	$post->post_status = 'private';
	$post->post_author = (int) $user;
	$fields            = $more + array( 'key' => $key, 'name' => 'Example Ada', 'email' => 'ada@example.test', 'username' => 'ada-example', 'track' => 'developer', 'state' => $state, 'graduation' => array( 'date' => '2026-06-12' ) );

	$GLOBALS['posts'][ $post->ID ] = $post;
	foreach ( $fields as $field => $value ) { update_post_meta( $post->ID, WPCPM_Enrollments::FIELDS[ $field ], $value ); }
	$GLOBALS['enrollments'][ $key ] = array( 'post_id' => $post->ID, 'user_id' => (int) $user ) + array_diff_key( $fields, array( 'graduation' => 1 ) );
	return $post->ID;
}
/** A graduate with an account, the form open on its page. */
function a_graduate( array $more = array(), array $roles = array( 'wpcpm_student' ) ) {
	here();
	$page                 = new WP_Post();
	$page->ID             = 42;
	$page->post_type      = 'page';
	$GLOBALS['posts'][42] = $page;
	$GLOBALS['slugs'][42] = 'become-a-mentor';
	$GLOBALS['opts'][ Form::OPT_PAGE ]                   = 42;
	$GLOBALS['settings']['mentor_applications_enabled'] = true;
	$GLOBALS['opts'][ WPCPM_Countries::OPT_NAME ]       = array( 'v' => WPCPM_Countries::VERSION, 'read' => 1, 'rows' => array( 'recCOUNTRY0000001' => array( 'name' => 'Poland', 'manager' => '', 'email' => '', 'calendly' => '' ) ) );
	offered( true );
	an_account( ADA, 'Example Ada', 'ada@example.test', $roles );
	enrolled( 'recEXAMPLEADA0001', ADA, States::GRADUATED, $more );
}
/** The teams the form offers, or none of them. */
function offered( $teams ) { $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LOOKUPS ] = array( 'v' => WPCPM_Mentors_Sync::LOOKUPS_VERSION, 'teams' => $teams ? array( 'recEXAMPLETEAM001' => 'Training' ) : array() ); }
/** What the card draws for a reader, in words. */
function card( $reader = ADA, $whose = ADA ) {
	WPCPM_UI::enter( 'report-cards' );
	$html = Form::graduate_card( get_user_by( 'id', $whose ), get_user_by( 'id', $reader ) );
	WPCPM_UI::leave();
	$GLOBALS['card'] = $html;
	return plain( $html );
}
/** An application of the graduate, or one that shares only what is given. */
function applies( $state, array $fields = array() ) { return applied( 'Ada', $state, '2026-12-20', '2026-12-22', array( 'fields' => $fields ) ); }

const INVITED = 'Become a mentor You finished the program, so you know what new students go through. Mentors help them along, for at least two hours a week. Apply to become a mentor';
const WAITS   = 'Become a mentor Your mentor application is with the program team. They write to you at the email address you gave in it.';
const ASKED   = 'Become a mentor The program team asked for more information about your mentor application. If you have not answered yet, reply to their email.';
const COURSE  = 'Become a mentor Your mentor application is approved. Next, complete the mentors\' course. The link is in the email about the approval.';
const CONFIRM = 'Become a mentor The program team has a mentor application with your email address. If you sent it, open the link in the email about it to confirm the address.';

echo "\n=== The graduate's own card ===\n";

a_graduate();
ck( 'a graduate is told what mentoring is and asks of them, with one button', card(), INVITED );
ck( '  which opens the application form', array( has( $GLOBALS['card'], 'href="https://example.test/become-a-mentor/"' ), substr_count( $GLOBALS['card'], '<a ' ), has( $GLOBALS['card'], 'target=' ) ), array( true, 1, false ) );
ck( '  and the hours are the ones that the form asks for', has( Form::fields()['hours']['help'], 'at least two hours a week' ), true );

foreach ( array( 'applied' => States::ENROLLED, 'graduating' => States::PENDING ) as $word => $state ) {
	a_graduate();
	$GLOBALS['posts'] = array( 42 => $GLOBALS['posts'][42] );
	enrolled( 'recEXAMPLEADA0002', ADA, $state );
	$before[ $word ] = card();
}
ck( 'nobody reads it before they graduate', $before, array( 'applied' => '', 'graduating' => '' ) );
a_graduate();
enrolled( 'recEXAMPLEADA0002', ADA, States::ENROLLED );
ck( 'somebody who graduated from one track and is on a second one does', card(), INVITED );

an_account( 31, 'Example Bo', 'bo@example.test', array( 'wpcpm_mentor' ) );
ck( 'an Administrator and a mentor who look at the page do not', array( card( 9 ), card( 31 ) ), array( '', '' ) );

a_graduate( array(), array( 'wpcpm_student', 'wpcpm_mentor' ) );
$mentor[] = card();
a_graduate();
update_user_meta( ADA, WPCPM_Mentors_Sync::META_RECORD_ID, 'recEXAMPLEMNT0001' );
$mentor[] = card();
ck( 'nor somebody who is a mentor on this account, or was one', $mentor, array( '', '' ) );
a_graduate();
an_account( 31, 'Example Bo', 'another@example.test', array( 'wpcpm_mentor' ), array( WPCPM_Mentors_Sync::META_PROFILE => 'https://profiles.wordpress.org/Ada-Example/' ) );
$theirs[] = card();
a_graduate();
applies( 'new', array( 'email' => 'private@example.test' ) );
$theirs[] = card();
ck( 'the username, which a student types on their own report, tells nobody whether its holder is a mentor or applied', $theirs, array( INVITED, INVITED ) );

foreach ( array( 'new', 'held', 'info', 'second', 'selected' ) as $state ) {
	a_graduate();
	applies( $state );
	$under_way[ $state ] = card();
}
ck( 'while an application of theirs is under way one line says where it is and what they do next, with no date and no button', $under_way, array( 'new' => WAITS, 'held' => WAITS, 'info' => ASKED, 'second' => WAITS, 'selected' => COURSE ) );
ck( '  and nothing to press', has( $GLOBALS['card'], '<a ' ), false );
a_graduate();
applies( 'new', array( 'email' => 'ADA@example.test', 'profile' => 'someone-else' ) );
$same[] = card();
a_graduate();
applies( 'new', array( 'email' => 'private@example.test', 'profile' => 'someone-else' ) );
$same[] = card();
ck( 'theirs is the one with their address; anybody else\'s is not', $same, array( WAITS, INVITED ) );
a_graduate();
App::note_check( applies( 'selected' ), 'completed', '' );
ck( 'once the course shows, what is left is the program team\'s', card(), WAITS );
a_graduate();
delete_post_meta( applies( 'new' ), App::META_VERIFIED );
ck( 'one whose address nobody confirmed asks for that', card(), CONFIRM );

foreach ( array( 'declined', 'lapsed' ) as $state ) {
	a_graduate();
	applies( $state );
	$over[ $state ] = card();
}
ck( 'after one that was declined, or whose time ran out, they can apply again, as the form lets them', $over, array( 'declined' => INVITED, 'lapsed' => INVITED ) );

a_graduate();
$GLOBALS['settings']['mentor_applications_enabled'] = false;
$shut[] = card();
applies( 'new' );
$line = card();
a_graduate();
offered( false );
$shut[] = card();
a_graduate();
$GLOBALS['posts'][42]->post_status = 'draft';
$shut[] = card();
a_graduate();
unset( $GLOBALS['opts'][ WPCPM_Countries::OPT_NAME ] );
$shut[] = card();
ck( 'while the form is closed, cannot be drawn, or has no published page, nobody is sent to it', $shut, array( '', '', '', '' ) );
ck( '  but an application sent before is still with the team', $line, WAITS );

echo "\n=== The application of a graduate ===\n";

/** The list's cell about the applicant, by name; and the fact on one application's page. */
function applicants() {
	$out = array();
	foreach ( rows_in( page( array( 'wpcpm_mentor_applications_show' => 'all' ) ) ) as $row ) { $out[ (string) strstr( $row[0] . ' MAPP', ' MAPP', true ) ] = trim( (string) preg_replace( '/^.*MAPP-\S+/', '', $row[0] ) ); }
	return $out;
}
function fact( $id ) { return facts_in( page( array( ONE => (string) $id ) ), 'Where it is' )['Graduate of the program'] ?? null; }

const SAID = 'WordPress Developer Track Graduated on June 12, 2026 Open the student';

a_graduate();
$ada = applies( 'new', array( 'email' => 'Ada@Example.test', 'profile' => 'someone-else' ) );
$bea = applied( 'Bea' );
ck( 'the list says it of the applicant who gave a graduate\'s address, in one word, and nothing of the others', applicants(), array( 'Example Ada' => 'Graduate', 'Example Bea' => '' ) );
ck( 'the application says which track, when, and has the way to the student\'s page', array( fact( $ada ), has( page( array( ONE => (string) $ada ) ), 'href="' . esc_url( STUDENTS . '&wpcpm_enrollment=recEXAMPLEADA0001' ) . '"' ) ), array( SAID, true ) );
ck( '  and nothing of it for anybody else', fact( $bea ), null );

$spelled = array();
foreach ( array( 'ada-example', 'Ada-Example', '@ada-example', 'https://profiles.wordpress.org/ada-example/', 'profiles.wordpress.org/Ada-Example' ) as $held ) {
	a_graduate( array( 'username' => $held ) );
	$spelled[ $held ] = fact( applies( 'new', array( 'email' => 'private@example.test' ) ) );
}
ck( 'by the username it is found however the enrollment spells it', array_unique( $spelled ), array( 'ada-example' => SAID ) );
a_graduate();
ck( '  and however the applicant does', array( fact( applies( 'new', array( 'email' => 'private@example.test', 'profile' => 'Ada-Example' ) ) ), fact( applies( 'new', array( 'email' => 'private@example.test', 'profile' => 'ada-example-2' ) ) ) ), array( SAID, null ) );

a_graduate();
enrolled( 'recEXAMPLEADA0002', ADA, States::ENROLLED, array( 'track' => 'designer', 'graduation' => '' ) );
$two[] = fact( applies( 'new' ) );
a_graduate();
enrolled( 'recEXAMPLEADA0002', ADA, States::GRADUATED, array( 'track' => 'designer', 'graduation' => array( 'date' => '2026-11-30' ) ) );
$two[] = fact( applies( 'new' ) );
$GLOBALS['enrollments'] = array_reverse( $GLOBALS['enrollments'], true );
$two[] = fact( applies( 'new' ) );
ck( 'of two tracks one graduated is enough, and of two graduated the later one is named, whatever order they are listed in', $two, array( SAID, 'Designer Track Graduated on November 30, 2026 Open the student', 'Designer Track Graduated on November 30, 2026 Open the student' ) );

foreach ( array( 'another account' => 31, 'nobody\'s account' => 0 ) as $word => $holder ) {
	a_graduate();
	enrolled( 'recEXAMPLEBOB0001', $holder, States::ENROLLED, array( 'email' => 'bo@example.test' ) );
	$held_by_two[ $word ] = array( fact( applies( 'new', array( 'email' => 'private@example.test' ) ) ), fact( applies( 'new' ) ) );
}
ck( 'a username that two people hold says nothing of who applied; the address still does', $held_by_two, array( 'another account' => array( null, SAID ), 'nobody\'s account' => array( null, SAID ) ) );
a_graduate();
enrolled( 'recEXAMPLEADA0002', 0, States::ENROLLED );
ck( '  but one person with an enrollment that has no account yet is one person', fact( applies( 'new', array( 'email' => 'private@example.test' ) ) ), SAID );

foreach ( array( States::ENROLLED, States::PENDING, States::DROPPED_OUT ) as $state ) {
	a_graduate();
	$GLOBALS['enrollments'] = array();
	enrolled( 'recEXAMPLEADA0002', ADA, $state );
	$not[] = fact( applies( 'new' ) );
}
a_graduate( array( 'email' => '', 'username' => '' ) );
$not[] = fact( applies( 'new', array( 'email' => '', 'profile' => '' ) ) );
ck( 'nobody who has not graduated is called a graduate, and nothing given matches nothing held', $not, array( null, null, null, null ) );

a_graduate( array( 'graduation' => '', 'track' => '' ) );
ck( 'with no date and no track on record the page says what there is', fact( applies( 'new' ) ), 'Open the student' );

a_graduate();
$asked = array();
foreach ( array( 1, 20 ) as $many ) {
	while ( count( WPCPM_Mentor_Application::listed( App::states() ) ) < $many ) { applied( 'Cal' ); }
	$GLOBALS['list_reads']  = 0;
	$GLOBALS['posts_asked'] = array();
	page();
	$asked[ $many ] = array( $GLOBALS['list_reads'], count( $GLOBALS['posts_asked'] ), count( array_filter( $GLOBALS['posts_asked'], static function ( $query ) { return WPCPM_Enrollments::POST_TYPE === ( $query['post_type'] ?? '' ); } ) ) );
	$GLOBALS['posts_asked'] = null;
}
ck( 'twenty rows read the list of people once and ask the database no more than one row does, and never for an enrollment', array( $asked[20], $asked[1][0], $asked[20][2] ), array( $asked[1], 1, 0 ) );
$id   = applies( 'new' );
$held = $GLOBALS['pmeta'][ $id ];
ck( 'and nothing of it is stored with the application', array( fact( $id ), $GLOBALS['pmeta'][ $id ] === $held ), array( SAID, true ) );
ck( 'every query was one the stand-in site can answer', array_values( array_unique( $GLOBALS['unmodeled'] ?? array() ) ), array() );

if ( function_exists( 'wpcpm_layout_keep' ) ) {
	a_graduate();
	card();
	wpcpm_layout_keep( 'Student Report Card: a graduate offered to mentor', $GLOBALS['card'], 'student' );
	$id = applies( 'new' );
	card();
	wpcpm_layout_keep( 'Student Report Card: a graduate whose mentor application is open', $GLOBALS['card'], 'student' );
	$GLOBALS['enrollments']['recEXAMPLEADA0001']['track'] = 'averyveryveryverylongtracknamewithnospaceinitatall';
	wpcpm_layout_keep( 'Mentor applications: a graduate in the list', page(), 'administrator/mentor-applications' );
	wpcpm_layout_keep( 'Mentor application: of a graduate', page( array( ONE => (string) $id ) ), 'administrator/mentor-applications' );
}

finish();
