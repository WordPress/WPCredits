<?php
/**
 * Whose work the Overview and Students gone quiet show (1.123.137): one choice of an Administrator and a country for every card.
 *
 * - The rule of whose a school is, is Partnerships' own (`WPCPM_Institution_Talks_View::looked_after_by()`), so a person
 *   chosen here holds the schools Partnerships and the Students list hold for them. That class is the real one here; the
 *   schools it reads and whose countries are whose are this file's.
 * - A choice the address names wrongly is no choice.
 *
 * Run from the plugin root:  php bin/test-work-filter.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['manage'] = array( 7, 11 );

function user_can( $id, $cap ) { return in_array( (int) $id, $GLOBALS['manage'], true ); }
function wp_unslash( $v ) { return is_string( $v ) ? stripslashes( $v ) : $v; }
function sanitize_text_field( $v ) { return trim( strip_tags( (string) $v ) ); }

final class WPCPM_Roles {
	const CAP_MANAGE = 'wpcpm_manage';
}
// The countries as they are called now: one was renamed after an application kept its old name.
final class WPCPM_Countries {
	public static function name_of( $country ) { return array( 'PL' => 'Poland', 'IT' => 'Italy', 'BR' => 'Brazil', 'TR' => 'Türkiye' )[ $country ] ?? ''; }
}
final class WPCPM_Institution_Areas {
	public static function administrator_for( $country ) { return array( 'PL' => 7, 'IT' => 11, 'JP' => 99 )[ $country ] ?? 0; }
}
$GLOBALS['app_reads'] = 0;
class WP_Post {
	public $ID;
	public function __construct( $id ) { $this->ID = $id; }
}
function get_post( $id ) { return new WP_Post( (int) $id ); }
function update_meta_cache( $type, $ids ) { return array(); }
function _prime_post_caches( $ids, $terms = true, $meta = true ) {}
function get_current_user_id() { return 0; }
function absint( $v ) { return abs( (int) $v ); }
function get_post_meta( $id, $key, $single = false ) {
	$of = array( 1 => array( 7, 'PL', 'Poland' ), 2 => array( 11, 'PL', 'Poland' ), 3 => array( 0, 'PL', 'Poland' ), 4 => array( 11, 'IT', 'Italy' ), 5 => array( 7, 'IT', 'Italy' ), 6 => array( 0, 'TR', 'Turkey' ) );
	// A document's and a request's school: the odd ones are School Two's.
	if ( $id > 1000 ) { return $id % 2 ? 'recSCHOOLTWO00002' : ( $id > 1300 ? 'recSCHOOLONE00001' : 'recSCHOOLTWO00002' ); }
	return $of[ $id ][ array( '_a' => 0, '_c' => 1, '_n' => 2 )[ $key ] ];
}
function get_user_meta( $id, $key, $single = false ) { return array( 101 => 'recSCHOOLONE00001', 102 => 'recSCHOOLTWO00002' )[ $id ] ?? ''; }
final class WPCPM_Students_Sync {
	const META_INSTITUTION = '_i';
}
/** Whose school a quiet student is of is the list's own answer (bin/test-student-flags.php). */
final class WPCPM_Student_Flags {
	public static function school_of( int $id ): string { return trim( (string) get_user_meta( $id, WPCPM_Students_Sync::META_INSTITUTION, true ) ); }
}
final class WPCPM_Test_Institutions {
	public static function test_ids() { return array( 'recSCHOOLSIX00006' ); }
	public static function real_application_ids( array $ids ) { return array_values( array_diff( $ids, array( 3 ) ) ); }
}
final class WPCPM_Institutions {
	public static function open_states() { return array( 'new' ); }
}
final class WPCPM_Institution_Application {
	const META_ASSIGNED     = '_a';
	const META_COUNTRY      = '_c';
	const META_COUNTRY_NAME = '_n';
	const STATE_REJECTED    = 'rejected';
	const STATE_SPAM        = 'spam';
	const STATE_APPROVED    = 'approved';
	const QUERY_QUEUE       = 'wpcpm_app_id';
	public static function application_ids( $states ) { ++$GLOBALS['app_reads']; return in_array( 'new', $states, true ) ? array( 1, 2, 3, 5, 6 ) : array( 4 ); }
}
final class WPCPM_Institution_Agreement {
	const META_INSTITUTION = '_s';
	public static function awaiting_review( $limit = 200 ) { return array_slice( range( 1001, 1310 ), 0, min( $limit, 310 ) ); }
}
final class WPCPM_Institution_Request {
	const META_INSTITUTION = '_s';
	const QUEUE_MAX        = 200;
	public static function open_ids( $limit = 0 ) { return $limit > 0 ? array_slice( range( 1001, 1310 ), 0, $limit ) : range( 1001, 1310 ); }
}
/** Three interests: from a country of the person's, from another's, and with none on record. */
final class WPCPM_Student_Interests_Card {
	public static function read( $holds = null ) { return array( 'open' => array_values( array_filter( array( 31, 32, 33 ), $holds ?? '__return_true' ) ) ); }
	public static function held_by( array $asked, int $id ) { return WPCPM_Work_Filter::holds_one( $asked, 0, array( 31 => 'PL', 32 => 'IT', 33 => '' )[ $id ], array( 31 => 'Poland', 32 => 'Italy', 33 => '' )[ $id ] ); }
}
final class WPCPM_Administrators_Cards {
	const LIMIT = 50;
	const QUEUE = 200;
	public static function awaiting_rows( array $ids ) { return array_map( static function ( $id ) { return array( 'id' => $id, 'record' => get_post_meta( $id, '_s', true ), 'overdue' => true ); }, $ids ); }
	public static function open_request_rows( array $ids ) { return array_map( static function ( $id ) { return array( 'id' => $id, 'institution' => get_post_meta( $id, '_s', true ), 'overdue' => true ); }, $ids ); }
	public static function mark_enrollments( array $rows ) { return array_map( static function ( $one ) { return $one + array( 'marked' => true ); }, $rows ); }
}
final class WPCPM_Institution_Talks {
	const ARG_LEAD = 'wpcpm_lead';
	public static $reads = 0;
	public static function all_facts() {
		++self::$reads;
		$out = array();
		foreach ( array(
			'recSCHOOLONE00001' => array( 7, 'PL', 'Poland' ),
			'recSCHOOLTWO00002' => array( 11, 'PL', 'Poland' ),
			'recSCHOOLTHREE003' => array( 0, 'IT', 'Italy' ),
			'recSCHOOLFOUR0004' => array( 0, 'BR', 'Brazil' ),
			'recSCHOOLFIVE0005' => array( 0, '', '' ),
			'recSCHOOLSIX00006' => array( 55, 'PL', 'Poland' ),
		) as $key => $one ) {
			$out[ $key ] = array( 'assigned' => $one[0], 'country' => $one[1], 'country_name' => $one[2], 'program_details' => 'x' );
		}
		return $out;
	}
}

$fail = 0;
function ck( $label, $actual, $expected ) {
	global $fail;
	$ok = $actual === $expected;
	if ( ! $ok ) { $fail++; }
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n";
	if ( ! $ok ) {
		echo '       expected: ' . json_encode( $expected ) . "\n       actual:   " . json_encode( $actual ) . "\n";
	}
}

require_once dirname( __DIR__ ) . '/includes/class-wpcpm-request.php';
require_once dirname( __DIR__ ) . '/includes/class-wpcpm-list-state.php';
require_once dirname( __DIR__ ) . '/includes/modules/class-wpcpm-application-lists.php';
require_once dirname( __DIR__ ) . '/includes/modules/class-wpcpm-institution-talks-view.php';
$file = dirname( __DIR__ ) . '/includes/modules/class-wpcpm-work-filter.php';
if ( is_file( $file ) ) {
	require_once $file;
}
if ( ! class_exists( 'WPCPM_Work_Filter' ) ) {
	echo "FAIL the class WPCPM_Work_Filter is not there\n1 FAILURE(S)\n";
	exit( 1 );
}

$all = array_keys( WPCPM_Institution_Talks::all_facts() );
function held( array $asked ) {
	global $all;
	return implode( ' ', array_map( static function ( $key ) { return strtolower( substr( $key, 9, 3 ) ); }, array_filter( $all, static function ( $key ) use ( $asked ) { return WPCPM_Work_Filter::holds( $asked, $key ); } ) ) );
}
function asked( $admin = null, $country = null ) {
	$get = array();
	if ( null !== $admin ) { $get[ WPCPM_Work_Filter::ARG_ADMIN ] = $admin; }
	if ( null !== $country ) { $get[ WPCPM_Work_Filter::ARG_COUNTRY ] = $country; }
	return WPCPM_Work_Filter::asked( $get );
}

$none = array( 'admin' => '', 'country' => '' );
ck( 'nothing in the address is no choice', asked(), $none );
ck( 'an Administrator and a country are read', asked( '7', 'Poland' ), array( 'admin' => '7', 'country' => 'Poland' ) );
ck( 'an account that is no Administrator is no choice', asked( '55' ), $none );
ck( 'and neither is a word, a list, or a number with something after it', array( asked( 'seven' ), asked( array( '7' ) ), asked( '7x' ), asked( '0' ) ), array( $none, $none, $none, $none ) );
ck( 'nobody assigned is a choice', asked( 'none' ), array( 'admin' => 'none', 'country' => '' ) );
ck( 'a country no school is in is no choice, and neither is a list', array( asked( null, 'Atlantis' ), asked( null, array( 'Poland' ) ) ), array( $none, $none ) );
ck( 'no country on record is a choice', asked( null, 'none' ), array( 'admin' => '', 'country' => 'none' ) );

ck( 'no choice holds every school', held( $none ), 'one two thr fou fiv six' );
ck( 'a person holds the schools assigned to them, and those of their countries nobody is assigned to', array( held( asked( '7' ) ), held( asked( '11' ) ) ), array( 'one six', 'two thr' ) );
ck( 'nobody assigned holds every school with no Administrator, one assigned to somebody who is none any more too', held( asked( 'none' ) ), 'thr fou fiv six' );
ck( 'a country holds its schools', array( held( asked( null, 'Poland' ) ), held( asked( null, 'none' ) ) ), array( 'one two six', 'fiv' ) );
ck( 'a country only an application comes from is a choice, by the name it has now, and holds that application', array( asked( null, 'Türkiye' )['country'], asked( null, 'Turkey' )['country'], WPCPM_Work_Filter::holds_one( asked( null, 'Türkiye' ), 0, 'TR', 'Turkey' ) ), array( 'Türkiye', '', true ) );
ck( 'both hold what each holds', held( asked( '11', 'Poland' ) ), 'two' );

ck( 'a school the site has no record of is held by no choice, and by nobody assigned', array( WPCPM_Work_Filter::holds( $none, 'recGONE0000000001' ), WPCPM_Work_Filter::holds( asked( '7' ), 'recGONE0000000001' ), WPCPM_Work_Filter::holds( asked( 'none' ), '' ), WPCPM_Work_Filter::holds( asked( null, 'Poland' ), '' ) ), array( true, false, true, false ) );
ck( 'an application is held by its own Administrator and country', array(
	WPCPM_Work_Filter::holds_one( asked( '11' ), 11, 'PL', 'Poland' ),
	WPCPM_Work_Filter::holds_one( asked( '7' ), 11, 'PL', 'Poland' ),
	WPCPM_Work_Filter::holds_one( asked( '7' ), 0, 'PL', 'Poland' ),
	WPCPM_Work_Filter::holds_one( asked( null, 'Italy' ), 0, 'PL', 'Poland' ),
), array( true, false, true, false ) );

ck( 'the address keeps the choices made, and only those', array( WPCPM_Work_Filter::args( $none ), WPCPM_Work_Filter::args( asked( '7', 'Poland' ) ) ), array( array(), array( WPCPM_Work_Filter::ARG_ADMIN => '7', WPCPM_Work_Filter::ARG_COUNTRY => 'Poland' ) ) );
ck( 'and says whether anything is chosen', array( WPCPM_Work_Filter::chosen( $none ), WPCPM_Work_Filter::chosen( asked( null, 'none' ) ) ), array( false, true ) );

/* The third choice, an institution: Students gone quiet adds it, and no other page knows it (1.123.184). */

$school = static function ( $key, $with = null ) { return WPCPM_Work_Filter::with_school( $with ?? array( 'admin' => '', 'country' => '' ), null === $key ? array() : array( WPCPM_Work_Filter::ARG_SCHOOL => $key ) ); };
ck( 'an institution in the address is a choice only to the page that asks for it', array( WPCPM_Work_Filter::asked( array( WPCPM_Work_Filter::ARG_SCHOOL => 'recSCHOOLONE00001' ) ), $school( 'recSCHOOLONE00001' ) ), array( $none, $none + array( 'school' => 'recSCHOOLONE00001' ) ) );
ck( 'one the site has no record of is no choice, and neither is a list or nothing', array( $school( 'recGONE0000000001' )['school'], $school( array( 'recSCHOOLONE00001' ) )['school'], $school( null )['school'], $school( '' )['school'] ), array( '', '', '', '' ) );
ck( 'an institution holds itself alone, and with the two others what all of them hold', array( held( $school( 'recSCHOOLTWO00002' ) ), held( $school( 'recSCHOOLTWO00002', asked( '11', 'Poland' ) ) ), held( $school( 'recSCHOOLTWO00002', asked( '7' ) ) ), held( $school( '' ) ) ), array( 'two', 'two', '', 'one two thr fou fiv six' ) );
ck( 'it holds no student whose school is not recorded', array( WPCPM_Work_Filter::holds( $school( 'recSCHOOLTWO00002' ), '' ), WPCPM_Work_Filter::holds( $school( 'recSCHOOLTWO00002' ), 'recGONE0000000001' ) ), array( false, false ) );
ck( 'the address keeps it beside the two, under a name that begins as the quiet list\'s own do, so a press brings it back', array( WPCPM_Work_Filter::args( $school( 'recSCHOOLTWO00002', asked( '11' ) ) ), WPCPM_Work_Filter::args( $school( '' ) ), 1 === preg_match( '#^wpcpm_quiet_[a-z_]+\z#', WPCPM_Work_Filter::ARG_SCHOOL ) ), array( array( WPCPM_Work_Filter::ARG_ADMIN => '11', WPCPM_Work_Filter::ARG_SCHOOL => 'recSCHOOLTWO00002' ), array(), true ) );
ck( 'and it alone is something chosen', array( WPCPM_Work_Filter::chosen( $school( 'recSCHOOLTWO00002' ) ), WPCPM_Work_Filter::chosen( $school( '' ) ) ), array( true, false ) );

/* What the Overview and Students gone quiet draw, narrowed. */

$row  = static function ( $school, $more = array() ) { return array( 'institution' => $school ) + $more; };
$data = array(
	'applications'     => array( 'open' => array( get_post( 1 ), get_post( 2 ), get_post( 3 ) ), 'open_total' => 2, 'closed' => array( get_post( 4 ) ), 'closed_total' => 1 ),
	'agreements'       => array(
		'awaiting' => array( array( 'record' => 'recSCHOOLONE00001', 'overdue' => true ), array( 'record' => 'recSCHOOLTWO00002', 'overdue' => true ), array( 'record' => 'recSCHOOLSIX00006', 'overdue' => true ) ),
		'returned' => array( array( 'record' => 'recSCHOOLTWO00002' ) ),
		'revoked'  => array( array( 'record' => 'recSCHOOLONE00001' ) ),
		'overdue'  => 2,
	),
	'reports'          => array( 'queue' => array( $row( 'recSCHOOLTWO00002' ) ), 'due' => array( $row( 'recSCHOOLONE00001' ), $row( 'recSCHOOLTHREE003' ) ), 'approved' => array( $row( 'recSCHOOLTWO00002' ) ) ),
	'requests'         => array( 'open' => array( $row( 'recSCHOOLONE00001', array( 'overdue' => true ) ), $row( 'recSCHOOLONE00001' ), $row( 'recSCHOOLTWO00002', array( 'overdue' => true ) ) ), 'closed' => array( $row( 'recSCHOOLTWO00002' ) ), 'overdue' => 2 ),
	'graduation'       => array( $row( 'recSCHOOLTWO00002', array( 'name' => 'b' ) ), $row( 'recSCHOOLONE00001', array( 'name' => 'a' ) ), $row( '', array( 'name' => 'c' ) ) ),
	'enrollment_queue' => array( $row( 'recSCHOOLONE00001' ), $row( 'recSCHOOLTWO00002' ) ),
	'registrations'    => array( $row( 'recSCHOOLTWO00002' ), $row( 'recSCHOOLONE00001', array( 'name' => 'r' ) ), $row( 'A school by name' ) ),
	'student_interests' => array( 'open' => array( 'every one' ) ),
	'quiet_students'   => array( 'at' => 5, 'rows' => array( array( 'user_id' => 101 ), array( 'user_id' => 102 ), array( 'user_id' => 103 ) ) ),
	'sponsor_posts'    => array( 'kept' ),
);

$GLOBALS['app_reads'] = 0;
ck( 'with nothing chosen what is drawn is untouched, and nothing more is read', array( WPCPM_Work_Filter::narrow( $data, $none ) === $data, $GLOBALS['app_reads'] ), array( true, 0 ) );

$seven = WPCPM_Work_Filter::narrow( $data, asked( '7' ) );
$post  = static function ( array $posts ) { return array_map( static function ( $one ) { return $one->ID; }, $posts ); };
$of    = static function ( array $rows, $key = 'institution' ) { return array_values( array_map( static function ( $one ) use ( $key ) { return strtolower( substr( $one[ $key ], 9, 3 ) ); }, $rows ) ); };

ck( 'applications: those whose Administrator is the person, or whose country is theirs while nobody is; the numbers say so, a test school left out', array( $post( $seven['applications']['open'] ), $seven['applications']['open_total'], $post( $seven['applications']['closed'] ), $seven['applications']['closed_total'] ), array( array( 1, 3, 5 ), 2, array(), 0 ) );
ck( 'an application past the fifty the card draws is found too', in_array( 5, $post( $seven['applications']['open'] ), true ), true );
ck( 'agreements: each list, and how many are late, a test school left out of that', array( $of( $seven['agreements']['awaiting'], 'record' ), $of( $seven['agreements']['returned'], 'record' ), $of( $seven['agreements']['revoked'], 'record' ), $seven['agreements']['overdue'] ), array( array( 'one', 'six' ), array(), array( 'one' ), 1 ) );
ck( 'semester reports: those to review, those due and those approved', array( $of( $seven['reports']['queue'] ), $of( $seven['reports']['due'] ), $of( $seven['reports']['approved'] ) ), array( array(), array( 'one' ), array() ) );
ck( 'requests: open, closed, and how many are late', array( $of( $seven['requests']['open'] ), $of( $seven['requests']['closed'] ), $seven['requests']['overdue'] ), array( array( 'one', 'one' ), array(), 1 ) );
ck( 'students waiting to graduate, in their order, as a plain list', $seven['graduation'], array( $row( 'recSCHOOLONE00001', array( 'name' => 'a' ) ) ) );
ck( 'registrations to check: those of the choice\'s schools; one that names no school on record is nobody\'s', array( $seven['registrations'], in_array( 'registrations', WPCPM_Work_Filter::QUEUES, true ) ), array( array( $row( 'recSCHOOLONE00001', array( 'name' => 'r' ) ) ), true ) );
ck( 'interest from students: read again, each by its own country, since its institution is none of the program\'s', array( $seven['student_interests'], in_array( 'student-interests', WPCPM_Work_Filter::QUEUES, true ) ), array( array( 'open' => array( 31 ) ), true ) );
ck( 'registrations: marked again, for the rows now drawn', $seven['enrollment_queue'], array( $row( 'recSCHOOLONE00001', array( 'marked' => true ) ) ) );
ck( 'quiet students, by the school on their account; when the list was made stays', $seven['quiet_students'], array( 'at' => 5, 'rows' => array( array( 'user_id' => 101 ) ) ) );
ck( 'quiet students of one institution', WPCPM_Work_Filter::narrow( array( 'quiet_students' => $data['quiet_students'] ), $school( 'recSCHOOLTWO00002' ) )['quiet_students']['rows'], array( array( 'user_id' => 102 ) ) );
$late = $data;
$late['agreements']['awaiting'] = WPCPM_Administrators_Cards::awaiting_rows( WPCPM_Institution_Agreement::awaiting_review( 200 ) );
$late['requests']['open']       = WPCPM_Administrators_Cards::open_request_rows( WPCPM_Institution_Request::open_ids( 200 ) );
$late = WPCPM_Work_Filter::narrow( $late, asked( '7' ) );
ck( 'a queue longer than the 200 the page reads is read whole for a choice, so what waits past them is found', array( array_column( $late['agreements']['awaiting'], 'id' ), array_column( $late['requests']['open'], 'id' ), $late['agreements']['overdue'], $late['requests']['overdue'] ), array( array( 1302, 1304, 1306, 1308, 1310 ), array( 1302, 1304, 1306, 1308, 1310 ), 5, 5 ) );
ck( 'sponsors are untouched', $seven['sponsor_posts'], array( 'kept' ) );
ck( 'a page without a queue gets none', array_keys( WPCPM_Work_Filter::narrow( array( 'graduation' => array() ), asked( '7' ) ) ), array( 'graduation' ) );

echo "\n" . ( $fail ? "$fail FAILURE(S)\n" : "ALL PASS\n" );
exit( $fail ? 1 : 0 );
