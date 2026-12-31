<?php
/**
 * WPCPM_Institution_Audit: one log, four keys (institution, sponsor, program and Claude's calls).
 *
 * Run: php bin/test-audit.php
 *
 * @package WPCreditsProgramManager
 */

define( 'ABSPATH', __DIR__ . '/' );

class WP_Error {
	public $code; public $message;
	public function __construct( $code = '', $message = '' ) { $this->code = $code; $this->message = $message; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
}
function is_wp_error( $t ) { return $t instanceof WP_Error; }
class WP_Post {
	public $ID; public $post_type; public $post_status; public $post_author; public $post_content; public $post_title; public $post_date_gmt; public $post_date;
	public function __construct( array $a ) { foreach ( $a as $k => $v ) { $this->$k = $v; } }
}
class WPCPM_Mentors_Sync {
	public static function is_record_id( $v ) { return 1 === preg_match( '/^rec[A-Za-z0-9]{14}$/', (string) $v ); }
}

function __( $t ) { return $t; }
function sanitize_key( $k ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ); }
function sanitize_text_field( $t ) { return trim( strip_tags( (string) $t ) ); }
function sanitize_textarea_field( $t ) { return trim( strip_tags( (string) $t ) ); }
function absint( $n ) { return abs( (int) $n ); }
function wp_date( $f, $t = null ) { return '2026-09-05 10:00'; }
// A row's time: its own `post_date_gmt` when a check set one, else a second per ID after a fixed start, so
// the rows written one after another are in order.
function wpcpm_test_when( $post ) { return ! empty( $post->post_date_gmt ) ? (int) strtotime( $post->post_date_gmt . ' UTC' ) : 1757000000 + (int) $post->ID; }
function get_post_time( $f, $gmt, $post, $translate = false ) { return wpcpm_test_when( $post ); }
function add_action() {}
function register_post_type() {}

$GLOBALS['posts'] = array();
$GLOBALS['pmeta'] = array();
$GLOBALS['next']  = 100;
// As core's insert: the fields unslashed, so words reach it as slashed copies.
function wp_insert_post( array $a, $wp_error = false ) {
	$id = $GLOBALS['next']++;
	$a = stripslashes_deep( $a );
	$a['ID'] = $id;
	$GLOBALS['posts'][ $id ] = new WP_Post( $a );
	return $id;
}
// As core's: what is written is unslashed first, at any depth.
// Each meta write is kept in order, and a check can kill the request before a named key lands (`$GLOBALS['kill_before']`).
class Killed extends Exception {}
function update_post_meta( $id, $k, $v ) {
	if ( isset( $GLOBALS['kill_before'] ) && $GLOBALS['kill_before'] === $k ) { $GLOBALS['kill_before'] = null; throw new Killed( $k ); }
	// A write the database refuses, once (`$GLOBALS['meta_refuse']`): false, nothing written.
	if ( isset( $GLOBALS['meta_refuse'] ) && $GLOBALS['meta_refuse'] === $k ) { $GLOBALS['meta_refuse'] = null; return false; }
	$GLOBALS['meta_order'][] = $k;
	$GLOBALS['pmeta'][ $id ][ $k ] = stripslashes_deep( $v );
	return true;
}
function wp_slash( $v ) { if ( is_array( $v ) ) { return array_map( 'wp_slash', $v ); } return is_string( $v ) ? addslashes( $v ) : $v; }
function stripslashes_deep( $v ) { return is_array( $v ) ? array_map( 'stripslashes_deep', $v ) : ( is_string( $v ) ? stripslashes( $v ) : $v ); }
function get_post_meta( $id, $k, $single = false ) { return isset( $GLOBALS['pmeta'][ $id ][ $k ] ) ? $GLOBALS['pmeta'][ $id ][ $k ] : ''; }
function delete_post_meta( $id, $k ) { unset( $GLOBALS['pmeta'][ $id ][ $k ] ); return true; }
function get_post( $id ) { return is_numeric( $id ) && isset( $GLOBALS['posts'][ (int) $id ] ) ? $GLOBALS['posts'][ (int) $id ] : null; }
// As core's: the fields given are unslashed and set on the post, the rest kept; recorded, and refused once on asking
// (`$GLOBALS['update_refuse']`).
function wp_update_post( $a, $wp_error = false ) {
	$GLOBALS['updates'][] = $a;
	if ( ! empty( $GLOBALS['update_refuse'] ) ) { $GLOBALS['update_refuse'] = false; return $wp_error ? new WP_Error( 'db_update_error', 'refused' ) : 0; }
	// The words written, kept in the order of the meta writes too.
	if ( isset( $a['post_content'] ) ) { $GLOBALS['meta_order'][] = 'post_content'; }
	$a  = stripslashes_deep( $a );
	$id = isset( $a['ID'] ) ? (int) $a['ID'] : 0;
	if ( ! isset( $GLOBALS['posts'][ $id ] ) ) { return $wp_error ? new WP_Error( 'invalid_post', 'no post' ) : 0; }
	foreach ( $a as $k => $v ) { if ( 'ID' !== $k ) { $GLOBALS['posts'][ $id ]->$k = $v; } }
	return $id;
}
// As core's: the post it deleted, or false.
function wp_delete_post( $id, $force = false ) {
	if ( ! isset( $GLOBALS['posts'][ $id ] ) ) { return false; }
	$post = $GLOBALS['posts'][ $id ];
	unset( $GLOBALS['posts'][ $id ], $GLOBALS['pmeta'][ $id ] );
	return $post;
}
// Enough of get_posts() for the readers: post type, status, numberposts, fields (`ids`), a meta_query of
// `key`+`value` or `key`+`compare EXISTS` clauses (AND), a date_query of `before` clauses on the GMT date
// (exclusive), and newest first (date, then ID) unless the date is asked for ascending.
function get_posts( array $args ) {
	$GLOBALS['post_reads'] = ( $GLOBALS['post_reads'] ?? 0 ) + 1;
	$out = array();
	$ids = array_keys( $GLOBALS['posts'] );
	usort( $ids, function ( $a, $b ) {
		return array( wpcpm_test_when( $GLOBALS['posts'][ $b ] ), $b ) <=> array( wpcpm_test_when( $GLOBALS['posts'][ $a ] ), $a );
	} );
	if ( isset( $args['orderby']['date'] ) && 'ASC' === $args['orderby']['date'] ) { $ids = array_reverse( $ids ); }
	foreach ( $ids as $id ) {
		$post = $GLOBALS['posts'][ $id ];
		if ( $post->post_type !== $args['post_type'] ) { continue; }
		$ok = true;
		foreach ( isset( $args['meta_query'] ) ? $args['meta_query'] : array() as $clause ) {
			if ( ! is_array( $clause ) || ! isset( $clause['key'] ) ) { continue; }
			$have = isset( $GLOBALS['pmeta'][ $id ][ $clause['key'] ] );
			if ( isset( $clause['compare'] ) && 'EXISTS' === $clause['compare'] ) { $ok = $ok && $have; continue; }
			$ok = $ok && $have && in_array( strtolower( (string) $GLOBALS['pmeta'][ $id ][ $clause['key'] ] ), array_map( 'strtolower', array_map( 'strval', (array) $clause['value'] ) ), true );
		}
		foreach ( isset( $args['date_query'] ) ? $args['date_query'] : array() as $clause ) {
			if ( is_array( $clause ) && isset( $clause['before'] ) ) { $ok = $ok && wpcpm_test_when( $post ) < strtotime( $clause['before'] . ' UTC' ); }
		}
		if ( $ok ) { $out[] = ( isset( $args['fields'] ) && 'ids' === $args['fields'] ) ? $id : $post; }
		if ( isset( $args['numberposts'] ) && $args['numberposts'] > 0 && count( $out ) >= $args['numberposts'] ) { break; }
	}
	return $out;
}

require_once __DIR__ . '/../includes/modules/class-wpcpm-institution-audit.php';

$fail   = 0;
$checks = 0;
function ck( $label, $actual, $expected ) {
	global $fail, $checks;
	++$checks;
	if ( $actual === $expected ) { echo "ok   $label\n"; return; }
	++$fail;
	echo "FAIL $label\n  expected: " . var_export( $expected, true ) . "\n  actual:   " . var_export( $actual, true ) . "\n";
}

// rec + 14 alphanumeric characters, the shape WPCPM_Airtable::RECORD_ID_PATTERN and this
// stub both require; a mnemonic string one character over that length would be refused by
// is_record_id() and every write below would fail before the behavior under test ran.
$A = 'recSPONSOR0000001';
$B = 'recSPONSOR0000002';
$I = 'recINSTITUTION001';
$base = array( 'ground' => WPCPM_Institution_Audit::GROUND_MANAGER, 'evidence' => WPCPM_Institution_Audit::EVIDENCE_INDEX, 'actor' => 3, 'subject' => '5' );

echo "=== Writing on the sponsor key ===\n";
$row = WPCPM_Institution_Audit::record_sponsor( array_merge( $base, array( 'kind' => 'member_added', 'sponsor' => $A, 'message' => 'Rep One was added.', 'data' => array( 'user' => 5 ) ) ) );
ck( 'a sponsor row is written', is_int( $row ) && $row > 0, true );
ck( 'under the sponsor key', get_post_meta( $row, WPCPM_Institution_Audit::META_SPONSOR, true ), $A );
ck( 'and not under the institution key', isset( $GLOBALS['pmeta'][ $row ][ WPCPM_Institution_Audit::META_INSTITUTION ] ), false );
ck( 'the key is the log stem\'s', WPCPM_Institution_Audit::META_SPONSOR, '_wpcpm_log_sponsor' );
ck( 'the title names the sponsor', $GLOBALS['posts'][ $row ]->post_title, 'member_added on ' . $A . ' - 2026-09-05 10:00' );
ck( 'private, like every row', $GLOBALS['posts'][ $row ]->post_status, 'private' );
$bad = WPCPM_Institution_Audit::record_sponsor( array_merge( $base, array( 'kind' => 'x', 'sponsor' => 'not-a-record' ) ) );
ck( 'a malformed sponsor is refused with its own code', is_wp_error( $bad ) ? $bad->get_error_code() : '', 'wpcpm_audit_sponsor' );
$bad = WPCPM_Institution_Audit::record_sponsor( array_merge( $base, array( 'kind' => 'x', 'sponsor' => $A, 'ground' => 'nobody' ) ) );
ck( 'and the ground is still checked', is_wp_error( $bad ) ? $bad->get_error_code() : '', 'wpcpm_audit_ground' );

echo "\n=== The institution writer is unchanged ===\n";
$inst = WPCPM_Institution_Audit::record( array_merge( $base, array( 'kind' => 'member_added', 'institution' => $I, 'message' => 'x' ) ) );
ck( 'an institution row carries the institution key', get_post_meta( $inst, WPCPM_Institution_Audit::META_INSTITUTION, true ), $I );
ck( 'and no sponsor key', isset( $GLOBALS['pmeta'][ $inst ][ WPCPM_Institution_Audit::META_SPONSOR ] ), false );
ck( 'the grounds a row may carry, a tutor\'s among them since Institutions release 1, a student\'s since People release 1 and a mentor\'s since 1.123.164', WPCPM_Institution_Audit::grounds(), array( 'manager', 'member', 'tutor', 'system', 'mentor', 'student' ) );
$tutor_row = WPCPM_Institution_Audit::record( array_merge( $base, array( 'kind' => 'member_added', 'institution' => $I, 'message' => 'x', 'ground' => 'tutor' ) ) );
ck( 'a row on the tutor ground is written, and keeps it', is_int( $tutor_row ) ? get_post_meta( $tutor_row, WPCPM_Institution_Audit::META_GROUND, true ) : 'no row', 'tutor' );
$inst_bad = WPCPM_Institution_Audit::record( array_merge( $base, array( 'kind' => 'x', 'institution' => '' ) ) );
ck( 'and still refuses a row with no institution', is_wp_error( $inst_bad ) ? $inst_bad->get_error_code() : '', 'wpcpm_audit_institution' );

echo "\n=== Reading ===\n";
WPCPM_Institution_Audit::record_sponsor( array_merge( $base, array( 'kind' => 'sponsor_interest', 'sponsor' => $A, 'message' => 'Interest one.' ) ) );
WPCPM_Institution_Audit::record_sponsor( array_merge( $base, array( 'kind' => 'sponsor_interest', 'sponsor' => $B, 'message' => 'Interest two.' ) ) );
WPCPM_Institution_Audit::record_sponsor( array_merge( $base, array( 'kind' => 'member_added', 'sponsor' => strtolower( $B ), 'message' => 'Case-different twin.' ) ) );
$for_a = WPCPM_Institution_Audit::entries_for_sponsor( $A );
ck( 'entries_for_sponsor() lists the sponsor\'s rows, newest first', array_column( $for_a, 'kind' ), array( 'sponsor_interest', 'member_added' ) );
ck( 'each carrying the sponsor and an empty institution', array( $for_a[0]['sponsor'], $for_a[0]['institution'] ), array( $A, '' ) );
ck( 'and never an institution\'s rows', WPCPM_Institution_Audit::entries_for_sponsor( $I ), array() );
$for_b = WPCPM_Institution_Audit::entries_for_sponsor( $B );
ck( 'the database matched the case-different twin; the reader drops it', count( $for_b ), 1 );
ck( 'entries_for() carries the new key too, empty', WPCPM_Institution_Audit::entries_for( $I )[0]['sponsor'], '' );
$interests = WPCPM_Institution_Audit::sponsor_entries( 'sponsor_interest' );
ck( 'sponsor_entries() lists one kind across every sponsor, newest first', array_column( $interests, 'sponsor' ), array( $B, $A ) );
ck( 'and every kind when none is named', count( WPCPM_Institution_Audit::sponsor_entries() ), 4 );
ck( 'capped', count( WPCPM_Institution_Audit::sponsor_entries( '', 2 ) ), 2 );
ck( 'and none of them is the institution row', in_array( $I, array_column( WPCPM_Institution_Audit::sponsor_entries(), 'institution' ), true ), false );

$of_schools = WPCPM_Institution_Audit::institution_entries( WPCPM_Institution_Audit::entries_for( $I )[0]['kind'] );
ck( 'institution_entries() lists one kind across every institution, and no sponsor\'s row', array( in_array( $I, array_column( $of_schools, 'institution' ), true ), in_array( '', array_column( $of_schools, 'institution' ), true ), array_unique( array_column( $of_schools, 'kind' ) ) ), array( true, false, array( WPCPM_Institution_Audit::entries_for( $I )[0]['kind'] ) ) );

echo "\n=== A minted key is accepted everywhere a record id was ===\n";
// WPCPM_Sponsors_Index is never loaded in this suite, so this also proves the fallback pattern
// works with the real class absent, not only the real is_key().
$SPO     = 'spoAAAA0000000001';
$spo_row = WPCPM_Institution_Audit::record_sponsor( array_merge( $base, array( 'kind' => 'member_added', 'sponsor' => $SPO, 'message' => 'Minted sponsor.', 'data' => array() ) ) );
ck( 'record_sponsor() writes a row for a spo key', is_int( $spo_row ) && $spo_row > 0, true );

echo "\n=== Writing a row about the program's own work ===\n";

// An event the program plans itself is about no institution and no sponsor. Asked through a guard,
// so a writer that is not there fails these checks rather than ending the run.
$program_write = static function ( array $entry ) {
	return method_exists( 'WPCPM_Institution_Audit', 'record_program' ) ? WPCPM_Institution_Audit::record_program( $entry ) : new WP_Error( 'no_writer', 'record_program() is not there' );
};
$prog = $program_write( array_merge( $base, array( 'kind' => 'sponsor_event_planned', 'sponsor' => $A, 'institution' => $I, 'message' => 'A program event was planned for August 20, 2027.', 'data' => array( 'start' => 1818514800, 'joined' => 0 ) ) ) );
ck( 'a row about the program\'s own work is written', is_int( $prog ) && $prog > 0, true );
ck( 'under the program\'s key, which holds program, and the key is the log stem\'s', array( is_int( $prog ) ? get_post_meta( $prog, defined( 'WPCPM_Institution_Audit::META_PROGRAM' ) ? constant( 'WPCPM_Institution_Audit::META_PROGRAM' ) : '_wpcpm_log_program', true ) : 'no row', defined( 'WPCPM_Institution_Audit::META_PROGRAM' ) ? constant( 'WPCPM_Institution_Audit::META_PROGRAM' ) : 'undefined' ), array( 'program', '_wpcpm_log_program' ) );
ck( 'and under neither the sponsor key nor the institution key, whatever the entry named', array( is_int( $prog ), is_int( $prog ) && isset( $GLOBALS['pmeta'][ $prog ][ WPCPM_Institution_Audit::META_SPONSOR ] ), is_int( $prog ) && isset( $GLOBALS['pmeta'][ $prog ][ WPCPM_Institution_Audit::META_INSTITUTION ] ) ), array( true, false, false ) );
ck( 'the row as every row keeps it: the kind, the subject, the actor, the ground, the evidence and the facts; private, its title naming the program', is_int( $prog ) ? array( get_post_meta( $prog, WPCPM_Institution_Audit::META_KIND, true ), get_post_meta( $prog, WPCPM_Institution_Audit::META_SUBJECT, true ), get_post_meta( $prog, WPCPM_Institution_Audit::META_ACTOR, true ), get_post_meta( $prog, WPCPM_Institution_Audit::META_GROUND, true ), get_post_meta( $prog, WPCPM_Institution_Audit::META_EVIDENCE, true ), get_post_meta( $prog, WPCPM_Institution_Audit::META_DATA, true ), $GLOBALS['posts'][ $prog ]->post_status, $GLOBALS['posts'][ $prog ]->post_title ) : 'no row', array( 'sponsor_event_planned', '5', 3, 'manager', 'index', array( 'start' => 1818514800, 'joined' => 0 ), 'private', 'sponsor_event_planned on program - 2026-09-05 10:00' ) );
$bad = $program_write( array_merge( $base, array( 'kind' => 'sponsor_event_planned', 'ground' => 'nobody' ) ) );
ck( 'the ground is checked as for every row', is_wp_error( $bad ) ? $bad->get_error_code() : '', 'wpcpm_audit_ground' );
$bad = $program_write( array_merge( $base, array( 'kind' => '' ) ) );
ck( 'and the kind', is_wp_error( $bad ) ? $bad->get_error_code() : '', 'wpcpm_audit_kind' );
ck( 'no reader of a sponsor\'s or an institution\'s rows lists it', array( is_int( $prog ), in_array( $prog, array_column( WPCPM_Institution_Audit::sponsor_entries(), 'id' ), true ), in_array( $prog, array_column( WPCPM_Institution_Audit::entries_for_sponsor( $A ), 'id' ), true ), in_array( $prog, array_column( WPCPM_Institution_Audit::entries_for( $I ), 'id' ), true ) ), array( true, false, false, false ) );

echo "\n=== A row's words keep their backslashes ===\n";
// The message goes into `wp_insert_post()` and the data into post meta, which unslash what they
// are handed, as core's do: a typed note or a name a row carries keeps a backslash only when both
// are written as slashed copies.
$typed = 'Filed in C:\drafts\log, two \\\\ in a row, under "kept".';
$typed_row = WPCPM_Institution_Audit::record( array_merge( $base, array( 'kind' => 'note_added', 'institution' => $I, 'message' => $typed, 'data' => array( 'name' => $typed ) ) ) );
$typed_entry = WPCPM_Institution_Audit::entries_for( $I )[0];
ck( 'a row\'s message is kept exactly as written', $typed_entry['message'], $typed );
ck( 'and so are the words in its data', $typed_entry['data']['name'] ?? null, $typed );

echo "\n=== Writing a row about a call to an ability (Claude access) ===\n";

// The fourth key, in the same shape as the program's. Asked through a guard, so a writer that is not there
// fails these checks rather than ending the run.
$mcp_write = static function ( array $entry ) {
	return method_exists( 'WPCPM_Institution_Audit', 'record_mcp' ) ? WPCPM_Institution_Audit::record_mcp( $entry ) : new WP_Error( 'no_writer', 'record_mcp() is not there' );
};
$mcp_read = static function ( $limit = 100 ) {
	return method_exists( 'WPCPM_Institution_Audit', 'mcp_entries' ) ? WPCPM_Institution_Audit::mcp_entries( $limit ) : array();
};
$mcp_key = defined( 'WPCPM_Institution_Audit::META_MCP' ) ? constant( 'WPCPM_Institution_Audit::META_MCP' ) : '_wpcpm_log_mcp';
$call    = array( 'ability' => 'wpcpm/institution-summary', 'outcome' => 'answered', 'reason' => '', 'input' => array( 'institution' => 'Example' ), 'rows' => 1, 'records' => array( $I ), 'ms' => 12, 'password' => 'Claude - laptop', 'password_id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee' );
$mcp = $mcp_write( array( 'actor' => 3, 'ground' => 'manager', 'evidence' => 'index', 'data' => $call ) );
ck( 'a row about a call is written', is_int( $mcp ) && $mcp > 0, true );
ck( 'the fourth key is the log stem\'s, and the row holds mcp under it', array( $mcp_key, is_int( $mcp ) ? get_post_meta( $mcp, $mcp_key, true ) : 'no row' ), array( '_wpcpm_log_mcp', 'mcp' ) );
ck( 'the row is of kind mcp_call, with the subject empty and the actor and ground and evidence as given', is_int( $mcp ) ? array( get_post_meta( $mcp, WPCPM_Institution_Audit::META_KIND, true ), get_post_meta( $mcp, WPCPM_Institution_Audit::META_SUBJECT, true ), get_post_meta( $mcp, WPCPM_Institution_Audit::META_ACTOR, true ), get_post_meta( $mcp, WPCPM_Institution_Audit::META_GROUND, true ), get_post_meta( $mcp, WPCPM_Institution_Audit::META_EVIDENCE, true ) ) : 'no row', array( 'mcp_call', '', 3, 'manager', 'index' ) );
ck( 'its facts are kept', is_int( $mcp ) ? get_post_meta( $mcp, WPCPM_Institution_Audit::META_DATA, true ) : 'no row', $call );
ck( 'the row is private and its title names the call', is_int( $mcp ) ? array( $GLOBALS['posts'][ $mcp ]->post_status, $GLOBALS['posts'][ $mcp ]->post_title, $GLOBALS['posts'][ $mcp ]->post_content ) : 'no row', array( 'private', 'mcp_call on mcp - 2026-09-05 10:00', '' ) );
ck( 'under none of the other three keys, whatever the entry named', is_int( $mcp ) ? array( isset( $GLOBALS['pmeta'][ $mcp ][ WPCPM_Institution_Audit::META_INSTITUTION ] ), isset( $GLOBALS['pmeta'][ $mcp ][ WPCPM_Institution_Audit::META_SPONSOR ] ), isset( $GLOBALS['pmeta'][ $mcp ][ WPCPM_Institution_Audit::META_PROGRAM ] ) ) : 'no row', array( false, false, false ) );
$named = $mcp_write( array( 'institution' => $I, 'sponsor' => $A, 'kind' => 'member_added', 'actor' => 4, 'ground' => 'member', 'evidence' => 'live', 'message' => 'A message', 'data' => array( 'outcome' => 'refused', 'reason' => 'hour_limit' ) ) );
ck( 'an institution or a sponsor in the entry is not written, and the kind is always mcp_call', is_int( $named ) ? array( isset( $GLOBALS['pmeta'][ $named ][ WPCPM_Institution_Audit::META_INSTITUTION ] ), isset( $GLOBALS['pmeta'][ $named ][ WPCPM_Institution_Audit::META_SPONSOR ] ), get_post_meta( $named, WPCPM_Institution_Audit::META_KIND, true ), get_post_meta( $named, $mcp_key, true ) ) : 'no row', array( false, false, 'mcp_call', 'mcp' ) );
$bad = $mcp_write( array( 'actor' => 3, 'ground' => 'nobody', 'evidence' => 'index' ) );
ck( 'the ground is checked as for every row', is_wp_error( $bad ) ? $bad->get_error_code() : '', 'wpcpm_audit_ground' );
$bad = $mcp_write( array( 'actor' => 3, 'ground' => 'manager', 'evidence' => 'nowhere' ) );
ck( 'and the evidence', is_wp_error( $bad ) ? $bad->get_error_code() : '', 'wpcpm_audit_evidence' );
$typed_call = $mcp_write( array( 'actor' => 3, 'ground' => 'manager', 'evidence' => 'index', 'data' => array( 'input' => array( 'institution' => 'C:\drafts "x"' ) ) ) );
ck( 'a name looked up keeps its backslash, like every row\'s words', is_int( $typed_call ) ? get_post_meta( $typed_call, WPCPM_Institution_Audit::META_DATA, true ) : 'no row', array( 'input' => array( 'institution' => 'C:\drafts "x"' ) ) );

echo "\n=== No other reader lists a call; the call reader lists only calls ===\n";
$prog_row = $program_write( array_merge( $base, array( 'kind' => 'sponsor_event_planned', 'message' => 'Program row for the call reader.' ) ) );
ck( 'no reader of a sponsor\'s or an institution\'s rows lists a call', array( is_int( $mcp ), in_array( $mcp, array_column( WPCPM_Institution_Audit::sponsor_entries(), 'id' ), true ), in_array( $mcp, array_column( WPCPM_Institution_Audit::entries_for_sponsor( $A ), 'id' ), true ), in_array( $mcp, array_column( WPCPM_Institution_Audit::entries_for( $I ), 'id' ), true ), in_array( $named, array_column( WPCPM_Institution_Audit::sponsor_entries(), 'id' ), true ), in_array( $named, array_column( WPCPM_Institution_Audit::entries_for_sponsor( $A ), 'id' ), true ), in_array( $named, array_column( WPCPM_Institution_Audit::entries_for( $I ), 'id' ), true ) ), array( true, false, false, false, false, false, false ) );
ck( 'and the sponsor reader still lists its own rows', count( WPCPM_Institution_Audit::sponsor_entries() ) > 0, true );
$listed = $mcp_read();
ck( 'mcp_entries() lists the three calls, newest first', array_column( $listed, 'id' ), is_int( $typed_call ) ? array( $typed_call, $named, $mcp ) : array() );
ck( 'none of them an institution\'s, a sponsor\'s or the program\'s row', array_unique( array_column( $listed, 'kind' ) ), array( 'mcp_call' ) );
ck( 'each in the shape entries_for() returns', array_keys( $listed[0] ?? array() ), array_keys( WPCPM_Institution_Audit::entries_for( $I )[0] ) );
ck( 'with the call\'s facts under data', $listed[2]['data'] ?? null, $call );
ck( 'capped by the limit', array_column( $mcp_read( 2 ), 'id' ), is_int( $typed_call ) ? array( $typed_call, $named ) : array() );
ck( 'all of them for a limit of zero', count( $mcp_read( 0 ) ), 3 );
ck( 'and the program\'s row is in none of it', in_array( $prog_row, array_column( $mcp_read( 0 ), 'id' ), true ), false );

echo "\n=== Deleting old calls, and only calls ===\n";
$delete = static function ( $before, $limit = null ) {
	if ( ! method_exists( 'WPCPM_Institution_Audit', 'delete_mcp_before' ) ) { return 'no deleter'; }
	return null === $limit ? WPCPM_Institution_Audit::delete_mcp_before( $before ) : WPCPM_Institution_Audit::delete_mcp_before( $before, $limit );
};
$dated = static function ( $id, $when ) { if ( is_int( $id ) ) { $GLOBALS['posts'][ $id ]->post_date_gmt = $when; } return $id; };
$cut   = strtotime( '2026-09-01 00:00:00 UTC' );
// The three calls written above are recent, so they are not among the old ones.
$dated( $mcp, '2026-10-21 08:00:00' );
$dated( $named, '2026-10-21 09:00:00' );
$dated( $typed_call, '2026-10-21 10:00:00' );
$old_a = $dated( $mcp_write( array( 'actor' => 3, 'ground' => 'manager', 'evidence' => 'index', 'data' => array( 'n' => 1 ) ) ), '2026-07-01 08:00:00' );
$old_b = $dated( $mcp_write( array( 'actor' => 3, 'ground' => 'manager', 'evidence' => 'index', 'data' => array( 'n' => 2 ) ) ), '2026-07-02 08:00:00' );
$old_c = $dated( $mcp_write( array( 'actor' => 3, 'ground' => 'manager', 'evidence' => 'index', 'data' => array( 'n' => 3 ) ) ), '2026-07-03 08:00:00' );
$edge  = $dated( $mcp_write( array( 'actor' => 3, 'ground' => 'manager', 'evidence' => 'index', 'data' => array( 'n' => 4 ) ) ), '2026-09-01 00:00:00' );
$new_a = $dated( $mcp_write( array( 'actor' => 3, 'ground' => 'manager', 'evidence' => 'index', 'data' => array( 'n' => 5 ) ) ), '2026-10-20 08:00:00' );
$old_inst    = $dated( WPCPM_Institution_Audit::record( array_merge( $base, array( 'kind' => 'member_added', 'institution' => $I, 'message' => 'Old institution row.' ) ) ), '2026-06-01 08:00:00' );
$old_sponsor = $dated( WPCPM_Institution_Audit::record_sponsor( array_merge( $base, array( 'kind' => 'member_added', 'sponsor' => $A, 'message' => 'Old sponsor row.' ) ) ), '2026-06-02 08:00:00' );
$old_prog    = $dated( $program_write( array_merge( $base, array( 'kind' => 'sponsor_event_planned', 'message' => 'Old program row.' ) ) ), '2026-06-03 08:00:00' );
$alive = static function ( $id ) { return is_int( $id ) && isset( $GLOBALS['posts'][ $id ] ); };

ck( 'a limit of two deletes the two oldest calls and says two', array( $delete( $cut, 2 ), $alive( $old_a ), $alive( $old_b ), $alive( $old_c ) ), array( 2, false, false, true ) );
ck( 'the next run deletes the one that is left, and says one', array( $delete( $cut ), $alive( $old_c ) ), array( 1, false ) );
ck( 'a call written at the very time is not older than it, and a newer one stays', array( $alive( $edge ), $alive( $new_a ) ), array( true, true ) );
ck( 'an old institution row, an old sponsor row and an old program row are left, whatever their age', array( $alive( $old_inst ), $alive( $old_sponsor ), $alive( $old_prog ) ), array( true, true, true ) );
ck( 'nothing left to delete says zero', $delete( $cut ), 0 );
ck( 'a time of zero deletes nothing', array( $delete( 0 ), $alive( $edge ), $alive( $new_a ) ), array( 0, true, true ) );
ck( 'a limit of zero deletes nothing', array( $delete( strtotime( '2027-01-01 00:00:00 UTC' ), 0 ), $alive( $edge ), $alive( $new_a ) ), array( 0, true, true ) );
ck( 'a later cut deletes the rest of the calls, five in all, and still no row of another key', array( $delete( strtotime( '2026-11-01 00:00:00 UTC' ) ), $alive( $edge ), $alive( $new_a ), $alive( $mcp ), $alive( $named ), $alive( $typed_call ), $alive( $old_inst ), $alive( $old_sponsor ), $alive( $old_prog ), $alive( $prog_row ) ), array( 5, false, false, false, false, false, true, true, true, true ) );
ck( 'and the readers of the other keys list their rows as before', array( count( WPCPM_Institution_Audit::entries_for( $I ) ) > 0, count( WPCPM_Institution_Audit::sponsor_entries() ) > 0, $mcp_read( 0 ) ), array( true, true, array() ) );

echo "\n=== A lead's rows, and moving them to the record it became (Institutions release 2) ===\n";
// A fifth key, for a school the program has not talked to yet: its rows are about a lead key until the lead is
// promoted, when they become the new record's. Asked through guards, so a missing writer fails these checks.
$lead_key   = defined( 'WPCPM_Institution_Audit::META_LEAD' ) ? constant( 'WPCPM_Institution_Audit::META_LEAD' ) : '_wpcpm_log_lead';
$lead_write = static function ( array $entry ) {
	return method_exists( 'WPCPM_Institution_Audit', 'record_lead' ) ? WPCPM_Institution_Audit::record_lead( $entry ) : new WP_Error( 'no_writer', 'record_lead() is not there' );
};
$lead_read  = static function ( $key, $limit = 50 ) {
	return method_exists( 'WPCPM_Institution_Audit', 'entries_for_lead' ) ? WPCPM_Institution_Audit::entries_for_lead( $key, $limit ) : array();
};
$lead_move  = static function ( $from, $to ) {
	return method_exists( 'WPCPM_Institution_Audit', 'move_lead_rows' ) ? WPCPM_Institution_Audit::move_lead_rows( $from, $to ) : -1;
};
$L   = 'lead-41';
$N   = 'recNEWRECORD00001';
$la  = $lead_write( array_merge( $base, array( 'kind' => 'talks_saved', 'lead' => $L, 'subject' => $L, 'message' => 'Next step was changed.', 'data' => array( 'changed' => array( 'next_step' ) ) ) ) );
$lb  = $lead_write( array_merge( $base, array( 'kind' => 'assignment_changed', 'lead' => $L, 'subject' => $L, 'institution' => $I, 'message' => 'Ana Admin is now the assigned Administrator.' ) ) );
$lc  = $lead_write( array_merge( $base, array( 'kind' => 'talks_saved', 'lead' => 'lead-42', 'subject' => 'lead-42', 'message' => 'City was changed.' ) ) );
$lup = $lead_write( array_merge( $base, array( 'kind' => 'talks_saved', 'lead' => 'LEAD-41', 'message' => 'x' ) ) );
ck( 'the lead key is the log stem\'s', $lead_key, '_wpcpm_log_lead' );
ck( 'a lead\'s row is written under it, and under no other key, whatever the entry named', is_int( $lb ) ? array( get_post_meta( $lb, $lead_key, true ), isset( $GLOBALS['pmeta'][ $lb ][ WPCPM_Institution_Audit::META_INSTITUTION ] ), isset( $GLOBALS['pmeta'][ $lb ][ WPCPM_Institution_Audit::META_SPONSOR ] ), $GLOBALS['posts'][ $lb ]->post_status ) : 'no row', array( $L, false, false, 'private' ) );
ck( 'a key that is no lead\'s is refused with its own code', array( is_wp_error( $lup ) ? $lup->get_error_code() : '', ( static function () use ( $lead_write, $base ) { $r = $lead_write( array_merge( $base, array( 'kind' => 'x', 'lead' => 'lead-0' ) ) ); return is_wp_error( $r ) ? $r->get_error_code() : ''; } )() ), array( 'wpcpm_audit_lead', 'wpcpm_audit_lead' ) );
ck( 'and the ground is still checked', ( static function () use ( $lead_write, $base, $L ) { $r = $lead_write( array_merge( $base, array( 'kind' => 'x', 'lead' => $L, 'ground' => 'nobody' ) ) ); return is_wp_error( $r ) ? $r->get_error_code() : ''; } )(), 'wpcpm_audit_ground' );
ck( 'entries_for_lead() lists the lead\'s rows, newest first, and no other lead\'s', array_column( $lead_read( $L ), 'id' ), array( $lb, $la ) );
ck( 'no institution, sponsor or call reader lists them', array( in_array( $lb, array_column( WPCPM_Institution_Audit::entries_for( $I, 0 ), 'id' ), true ), in_array( $la, array_column( WPCPM_Institution_Audit::sponsor_entries( '', 0 ), 'id' ), true ), in_array( $la, array_column( $mcp_read( 0 ), 'id' ), true ) ), array( false, false, false ) );
ck( 'a key in other case is no lead\'s key, so it lists nothing', $lead_read( 'LEAD-41' ), array() );
ck( 'move_lead_rows() moves the lead\'s two rows and says none is left (the outside review, O4: it answers how many it could not move)', $lead_move( $L, $N ), 0 );
ck( 'they are the record\'s now, about it, and the lead\'s key is gone from them', is_int( $la ) ? array( array_column( WPCPM_Institution_Audit::entries_for( $N, 0 ), 'id' ), get_post_meta( $la, WPCPM_Institution_Audit::META_SUBJECT, true ), isset( $GLOBALS['pmeta'][ $la ][ $lead_key ] ), $lead_read( $L ) ) : 'no row', array( array( $lb, $la ), $N, false, array() ) );
ck( 'the other lead\'s row stayed where it was', array_column( $lead_read( 'lead-42' ), 'id' ), array( $lc ) );
ck( 'a move between keys of the wrong shape moves nothing', array( $lead_move( 'lead-42', 'not-a-record' ), $lead_move( $I, $N ), count( $lead_read( 'lead-42' ) ) ), array( 0, 0, 1 ) );

echo "\n=== The key that lists a row is written first, its words last (eraser fix 7) ===\n";

/** The history rows on the site, by ID. */
function audit_rows() {
	return array_keys( array_filter( $GLOBALS['posts'], static function ( $post ) { return WPCPM_Institution_Audit::POST_TYPE === $post->post_type; } ) );
}

$GLOBALS['meta_order'] = array();
$first_row             = WPCPM_Institution_Audit::record( array( 'kind' => 'member_added', 'institution' => 'recKEY00000000001', 'subject' => '5', 'actor' => 0, 'ground' => 'system', 'evidence' => 'index', 'message' => 'A row.', 'data' => array( 'from' => 'airtable' ) ) );
ck( 'the institution\'s key right after the post, then every other meta, the data among them, and the words last, so a row cut short is listed with nothing of a person in it; read back whole', array( $GLOBALS['meta_order'], array_map( static function ( $e ) { return array( $e['message'], $e['data'] ); }, WPCPM_Institution_Audit::entries_for( 'recKEY00000000001', 0 ) ) ), array( array( '_wpcpm_log_institution', '_wpcpm_log_kind', '_wpcpm_log_subject', '_wpcpm_log_actor', '_wpcpm_log_ground', '_wpcpm_log_evidence', '_wpcpm_log_data', 'post_content' ), array( array( 'A row.', array( 'from' => 'airtable' ) ) ) ) );
$GLOBALS['meta_order'] = array();
WPCPM_Institution_Audit::record_lead( array( 'kind' => 'talks_saved', 'lead' => 'lead-77', 'subject' => 'lead-77', 'actor' => 0, 'ground' => 'system', 'evidence' => 'index', 'message' => 'A row.' ) );
ck( 'a lead\'s key first too', reset( $GLOBALS['meta_order'] ), '_wpcpm_log_lead' );
$GLOBALS['meta_order'] = array();
WPCPM_Institution_Audit::record( array( 'kind' => 'member_added', 'institution' => 'recKEY00000000003', 'subject' => '5', 'actor' => 0, 'ground' => 'system', 'evidence' => 'index', 'message' => '' ) );
ck( 'a row with no words writes no words', in_array( 'post_content', $GLOBALS['meta_order'], true ), false );

$rows_before            = audit_rows();
$GLOBALS['kill_before'] = '_wpcpm_log_institution';
try {
	WPCPM_Institution_Audit::record( array( 'kind' => 'member_added', 'institution' => 'recKEY00000000002', 'subject' => '5', 'actor' => 0, 'ground' => 'system', 'evidence' => 'index', 'message' => 'Killed.', 'data' => array( 'from' => 'airtable' ) ) );
	$died = false;
} catch ( Killed $e ) {
	$died = true;
}
$killed_posts      = array_values( array_diff( audit_rows(), $rows_before ) );
$listed_after_kill = count( WPCPM_Institution_Audit::entries_for( 'recKEY00000000002', 0 ) );
WPCPM_Institution_Audit::record( array( 'kind' => 'member_added', 'institution' => 'recKEY00000000002', 'subject' => '5', 'actor' => 0, 'ground' => 'system', 'evidence' => 'index', 'message' => 'Again.', 'data' => array( 'from' => 'airtable' ) ) );
ck( 'a kill before the key leaves a post with no words and no meta, nothing listed, and the rerun writes one row with its data', array( $died, array_map( static function ( $id ) { return array( $GLOBALS['posts'][ $id ]->post_content, $GLOBALS['pmeta'][ $id ] ?? array() ); }, $killed_posts ), $listed_after_kill, array_map( static function ( $e ) { return array( $e['message'], $e['data'] ); }, WPCPM_Institution_Audit::entries_for( 'recKEY00000000002', 0 ) ) ), array( true, array( array( '', array() ) ), 0, array( array( 'Again.', array( 'from' => 'airtable' ) ) ) ) );

$GLOBALS['kill_before'] = '_wpcpm_log_kind';
try {
	WPCPM_Institution_Audit::record_enrollment( array( 'kind' => 'enrollment_changed', 'enrollment' => 'enrSITE0000000K01', 'subject' => 'enrSITE0000000K01', 'actor' => 3, 'ground' => 'manager', 'message' => 'A note: the words of Ada Example.', 'data' => array( 'note' => 'The words of Ada Example' ) ) );
	$died = false;
} catch ( Killed $e ) {
	$died = true;
}
ck( 'a kill right after the key leaves a row that holds no words and no data, for an erasure to find by the key, and the history passes it over (eraser fix 7b)', array( $died, array_map( static function ( $e ) { return array( $e['kind'], $e['message'], $e['data'] ); }, WPCPM_Institution_Audit::entries_for_enrollment( 'enrSITE0000000K01', 0, true ) ), WPCPM_Institution_Audit::entries_for_enrollment( 'enrSITE0000000K01', 0 ) ), array( true, array( array( '', '', array() ) ), array() ) );

$write_refused = array( 'wpcpm_audit_write', 'The history row could not be changed.' );
$refusals      = array();

foreach ( array( 'the key' => WPCPM_Institution_Audit::META_ENROLLMENT, 'the data' => WPCPM_Institution_Audit::META_DATA, 'the words' => '' ) as $refused_what => $refused_key ) {
	$rows_before = audit_rows();

	if ( '' === $refused_key ) {
		$GLOBALS['update_refuse'] = true;
	} else {
		$GLOBALS['meta_refuse'] = $refused_key;
	}

	$refused_answer            = WPCPM_Institution_Audit::record_enrollment( array( 'kind' => 'enrollment_changed', 'enrollment' => 'enrSITE0000000K02', 'subject' => 'enrSITE0000000K02', 'actor' => 3, 'ground' => 'manager', 'message' => 'A note was kept.', 'data' => array( 'note' => 'Kept words' ) ) );
	$GLOBALS['update_refuse']  = false;
	$GLOBALS['meta_refuse']    = null;
	$refusals[ $refused_what ] = array( is_wp_error( $refused_answer ) ? array( $refused_answer->get_error_code(), $refused_answer->get_error_message() ) : $refused_answer, array_values( array_diff( audit_rows(), $rows_before ) ), WPCPM_Institution_Audit::entries_for_enrollment( 'enrSITE0000000K02', 0 ) );
}

ck( 'a write the database refuses, the key, the data or the words: wpcpm_audit_write, the post deleted, nothing listed', $refusals, array( 'the key' => array( $write_refused, array(), array() ), 'the data' => array( $write_refused, array(), array() ), 'the words' => array( $write_refused, array(), array() ) ) );

echo "\n=== A row its writer did not finish is passed over by the readers (eraser fix 7b) ===\n";

// A row with no kind or no data is unfinished: every finished row has both, the data written always, so one without
// is a request stopped on its way. The readers pass it over, a limited one reading on to the finished rows; the
// erasure's lookup (`$every`) lists every row by its key. The row is left where it is.
$cut_rows = audit_rows();
$cut_at   = static function ( $before, callable $write ) {
	$GLOBALS['kill_before'] = $before;
	try {
		$write();
	} catch ( Killed $e ) {
		unset( $e );
	}
	$GLOBALS['kill_before'] = null;
};
$cut_enr  = 'enrSITE0000000K03';
$cut_mnt  = 'mntSITE0000000K01';
$cut_spo  = 'recSPONSOR0000009';
$cut_inst = 'recINSTITUTION009';
$cut_base = array( 'actor' => 3, 'ground' => 'manager', 'evidence' => 'live', 'message' => 'A row.', 'data' => array( 'note' => 'Words' ) );
WPCPM_Institution_Audit::record_enrollment( array_merge( $cut_base, array( 'kind' => 'enrollment_changed', 'enrollment' => $cut_enr, 'subject' => $cut_enr, 'message' => 'The finished one.' ) ) );
$cut_at( WPCPM_Institution_Audit::META_KIND, static function () use ( $cut_base, $cut_enr ) { WPCPM_Institution_Audit::record_enrollment( array_merge( $cut_base, array( 'kind' => 'enrollment_changed', 'enrollment' => $cut_enr, 'subject' => $cut_enr ) ) ); } );
$cut_at( WPCPM_Institution_Audit::META_DATA, static function () use ( $cut_base, $cut_enr ) { WPCPM_Institution_Audit::record_enrollment( array_merge( $cut_base, array( 'kind' => 'enrollment_moved', 'enrollment' => $cut_enr, 'subject' => $cut_enr ) ) ); } );
$cut_at( WPCPM_Institution_Audit::META_KIND, static function () use ( $cut_base, $cut_mnt ) { WPCPM_Institution_Audit::record_mentor_rec( array_merge( $cut_base, array( 'kind' => 'mentor_rec_changed', 'mentor_rec' => $cut_mnt, 'subject' => $cut_mnt ) ) ); } );
$cut_at( WPCPM_Institution_Audit::META_DATA, static function () use ( $cut_base, $cut_inst ) { WPCPM_Institution_Audit::record( array_merge( $cut_base, array( 'kind' => 'member_added', 'institution' => $cut_inst, 'subject' => '5' ) ) ); } );
$cut_at( WPCPM_Institution_Audit::META_KIND, static function () use ( $cut_base, $cut_spo ) { WPCPM_Institution_Audit::record_sponsor( array_merge( $cut_base, array( 'kind' => 'sponsor_interest', 'sponsor' => $cut_spo, 'subject' => '5' ) ) ); } );
$cut_at( WPCPM_Institution_Audit::META_DATA, static function () use ( $cut_base, $cut_spo ) { WPCPM_Institution_Audit::record_sponsor( array_merge( $cut_base, array( 'kind' => 'sponsor_interest', 'sponsor' => $cut_spo, 'subject' => '5' ) ) ); } );
$cut_at( WPCPM_Institution_Audit::META_DATA, static function () use ( $cut_base ) { WPCPM_Institution_Audit::record_mcp( array_merge( $cut_base, array( 'subject' => 'wpcpm/a-call' ) ) ); } );
$cut_at( WPCPM_Institution_Audit::META_KIND, static function () { WPCPM_Institution_Audit::record_tutor_persona( 4, array( 'length' => 1, 'hash' => 'aa' ), array( 'length' => 2, 'hash' => 'bb' ) ); } );
$cut_new  = array_values( array_diff( audit_rows(), $cut_rows ) );
$cut_mine = static function ( array $entries ) use ( $cut_new ) {
	return array_values( array_intersect( array_column( $entries, 'id' ), $cut_new ) );
};
ck( 'the fixture: one finished row and eight a request stopped before their kind or their data',
	count( $cut_new ), 9 );
ck( 'every reader passes over a row with no kind or no data: an enrollment\'s, a mentor record\'s, an institution\'s and a sponsor\'s history, every sponsor\'s rows by kind and in all, the calls\' log and the persona\'s saves list none of the eight',
	array(
		array_column( WPCPM_Institution_Audit::entries_for_enrollment( $cut_enr, 0 ), 'message' ),
		$cut_mine( WPCPM_Institution_Audit::entries_for_mentor_rec( $cut_mnt, 0 ) ),
		$cut_mine( WPCPM_Institution_Audit::entries_for( $cut_inst, 0 ) ),
		$cut_mine( WPCPM_Institution_Audit::entries_for_sponsor( $cut_spo, 0 ) ),
		$cut_mine( WPCPM_Institution_Audit::sponsor_entries( 'sponsor_interest', 0 ) ),
		$cut_mine( WPCPM_Institution_Audit::sponsor_entries( '', 0 ) ),
		$cut_mine( WPCPM_Institution_Audit::mcp_entries( 0 ) ),
		$cut_mine( WPCPM_Institution_Audit::tutor_persona_saves( 0 ) ),
	),
	array( array( 'The finished one.' ), array(), array(), array(), array(), array(), array(), array() ) );
ck( 'a limited read passes over the newest rows when they are unfinished and answers the finished one below them; past the rows there are, the same',
	array( array_column( WPCPM_Institution_Audit::entries_for_enrollment( $cut_enr, 1 ), 'message' ), array_column( WPCPM_Institution_Audit::entries_for_enrollment( $cut_enr, 2 ), 'message' ), WPCPM_Institution_Audit::entries_for_mentor_rec( $cut_mnt, 1 ) ),
	array( array( 'The finished one.' ), array( 'The finished one.' ), array() ) );
ck( 'the erasure\'s lookup lists every row by its key, the unfinished ones as the reader reads them (no kind, or a kind and no data), newest first, and leaves them where they are',
	array(
		array_map( static function ( $e ) { return array( $e['kind'], $e['data'] ); }, WPCPM_Institution_Audit::entries_for_enrollment( $cut_enr, 0, true ) ),
		array_map( static function ( $e ) { return array( $e['kind'], $e['data'] ); }, WPCPM_Institution_Audit::entries_for_mentor_rec( $cut_mnt, 0, true ) ),
		count( array_diff( audit_rows(), $cut_rows ) ),
	),
	array(
		array( array( 'enrollment_moved', array() ), array( '', array() ), array( 'enrollment_changed', array( 'note' => 'Words' ) ) ),
		array( array( '', array() ) ),
		9,
	) );

// The rows put here go, so the counts below are the readers' own.
foreach ( $cut_new as $cut_id ) {
	unset( $GLOBALS['posts'][ $cut_id ], $GLOBALS['pmeta'][ $cut_id ] );
}

echo "\n=== A read of a tutor transcript (AI Mentor R3) ===\n";

$T = 'recSTUDENT0000001';
ck( 'the key, the kind and the methods are the ruling\'s', array( WPCPM_Institution_Audit::META_TUTOR, WPCPM_Institution_Audit::KIND_TUTOR_READ ), array( '_wpcpm_log_tutor', 'tutor_transcript_read' ) );
$t1 = WPCPM_Institution_Audit::record_tutor_read( $T, 3 );
$t2 = WPCPM_Institution_Audit::record_tutor_read( $T, 4 );
$t3 = WPCPM_Institution_Audit::record_tutor_read( 'recSTUDENT0000002', 3 );
ck( 'a read is written, under the tutor key alone', is_int( $t1 ) ? array( get_post_meta( $t1, WPCPM_Institution_Audit::META_TUTOR, true ), isset( $GLOBALS['pmeta'][ $t1 ][ WPCPM_Institution_Audit::META_INSTITUTION ] ), isset( $GLOBALS['pmeta'][ $t1 ][ WPCPM_Institution_Audit::META_SPONSOR ] ), isset( $GLOBALS['pmeta'][ $t1 ][ WPCPM_Institution_Audit::META_MCP ] ), isset( $GLOBALS['pmeta'][ $t1 ][ WPCPM_Institution_Audit::META_LEAD ] ), $GLOBALS['posts'][ $t1 ]->post_status ) : 'no row', array( $T, false, false, false, false, 'private' ) );
ck( 'its kind, subject, reader, ground and evidence, with no data and no text', array( get_post_meta( $t1, WPCPM_Institution_Audit::META_KIND, true ), get_post_meta( $t1, WPCPM_Institution_Audit::META_SUBJECT, true ), get_post_meta( $t1, WPCPM_Institution_Audit::META_ACTOR, true ), get_post_meta( $t1, WPCPM_Institution_Audit::META_GROUND, true ), get_post_meta( $t1, WPCPM_Institution_Audit::META_EVIDENCE, true ), get_post_meta( $t1, WPCPM_Institution_Audit::META_DATA, true ), $GLOBALS['posts'][ $t1 ]->post_content ), array( 'tutor_transcript_read', $T, 3, 'manager', 'live', array(), '' ) );
ck( 'a malformed record ID is refused with its own code, and a record that is a lead\'s or a sponsor\'s is no student\'s', array( ( static function () { $r = WPCPM_Institution_Audit::record_tutor_read( 'not-a-record', 3 ); return is_wp_error( $r ) ? $r->get_error_code() : ''; } )(), ( static function () { $r = WPCPM_Institution_Audit::record_tutor_read( 'lead-41', 3 ); return is_wp_error( $r ) ? $r->get_error_code() : ''; } )(), ( static function () { $r = WPCPM_Institution_Audit::record_tutor_read( '', 3 ); return is_wp_error( $r ) ? $r->get_error_code() : ''; } )() ), array( 'wpcpm_audit_tutor', 'wpcpm_audit_tutor', 'wpcpm_audit_tutor' ) );
ck( 'tutor_reads() lists the record\'s reads, newest first, and no other record\'s', array_column( WPCPM_Institution_Audit::tutor_reads( $T, 0 ), 'id' ), array( $t2, $t1 ) );
ck( 'its limit is five by default', ( static function () use ( $T ) { for ( $n = 0; $n < 6; $n++ ) { WPCPM_Institution_Audit::record_tutor_read( $T, 5 + $n ); } return array( count( WPCPM_Institution_Audit::tutor_reads( $T ) ), count( WPCPM_Institution_Audit::tutor_reads( $T, 2 ) ), count( WPCPM_Institution_Audit::tutor_reads( $T, 0 ) ) ); } )(), array( 5, 2, 8 ) );
ck( 'a malformed record asks for nothing', array( WPCPM_Institution_Audit::tutor_reads( 'not-a-record' ), WPCPM_Institution_Audit::tutor_reads( 'RECSTUDENT0000001', 0 ) ), array( array(), array() ) );
ck( 'no institution, sponsor, lead or call reader lists a read', array(
	in_array( $t1, array_column( WPCPM_Institution_Audit::entries_for( $T, 0 ), 'id' ), true ),
	in_array( $t1, array_column( WPCPM_Institution_Audit::entries_for_sponsor( $T, 0 ), 'id' ), true ),
	in_array( $t1, array_column( WPCPM_Institution_Audit::sponsor_entries( '', 0 ), 'id' ), true ),
	in_array( $t1, array_column( WPCPM_Institution_Audit::mcp_entries( 0 ), 'id' ), true ),
	in_array( $t1, array_column( WPCPM_Institution_Audit::entries_for_lead( 'lead-41', 0 ), 'id' ), true ),
), array( false, false, false, false, false ) );
ck( 'and the institution reader, asked for the same record ID, lists none of them', WPCPM_Institution_Audit::entries_for( $T, 0 ), array() );

echo "\n=== An enrollment's and a mentor record's history (People release 1, task A6) ===\n";

// The two new keys and the seven kinds. Asked through guards, so a missing constant or writer fails these checks
// rather than ending the run. WPCPM_People_Keys is never loaded in this suite, so the key checks prove the fallback
// patterns, a literal copy of 4.2's.
$aud      = 'WPCPM_Institution_Audit';
$constant = static function ( $name ) use ( $aud ) {
	return defined( $aud . '::' . $name ) ? constant( $aud . '::' . $name ) : null;
};
ck(
	'the two keys, the student ground and the seven kinds hold their strings (4.1)',
	array(
		$constant( 'META_ENROLLMENT' ),
		$constant( 'META_MENTOR_REC' ),
		$constant( 'GROUND_STUDENT' ),
		$constant( 'KIND_ENROLLMENT_MOVED' ),
		$constant( 'KIND_ENROLLMENT_CHANGED' ),
		$constant( 'KIND_ENROLLMENT_FILLED' ),
		$constant( 'KIND_ENROLLMENT_IMPORTED' ),
		$constant( 'KIND_MENTOR_REC_CHANGED' ),
		$constant( 'KIND_PEOPLE_FROZEN' ),
		$constant( 'KIND_PEOPLE_MOVED' ),
	),
	array( '_wpcpm_log_enrollment', '_wpcpm_log_mentor_rec', 'student', 'enrollment_moved', 'enrollment_changed', 'enrollment_filled', 'enrollment_imported', 'mentor_rec_changed', 'people_frozen', 'people_moved' )
);
ck( 'class_exists( WPCPM_People_Keys ) is false here, so the fallback patterns answer', class_exists( 'WPCPM_People_Keys' ), false );

$enr_write = static function ( array $entry ) use ( $aud ) {
	return method_exists( $aud, 'record_enrollment' ) ? $aud::record_enrollment( $entry ) : new WP_Error( 'no_writer', 'record_enrollment() is not there' );
};
$enr_read  = static function ( $key, $limit = 50 ) use ( $aud ) {
	return method_exists( $aud, 'entries_for_enrollment' ) ? $aud::entries_for_enrollment( $key, $limit ) : array();
};
$mrec_write = static function ( array $entry ) use ( $aud ) {
	return method_exists( $aud, 'record_mentor_rec' ) ? $aud::record_mentor_rec( $entry ) : new WP_Error( 'no_writer', 'record_mentor_rec() is not there' );
};
$mrec_read  = static function ( $key, $limit = 50 ) use ( $aud ) {
	return method_exists( $aud, 'entries_for_mentor_rec' ) ? $aud::entries_for_mentor_rec( $key, $limit ) : array();
};
$code_of    = static function ( $answer ) {
	return is_wp_error( $answer ) ? array( $answer->get_error_code(), $answer->get_error_message() ) : $answer;
};
$keys_on    = static function ( $id ) {
	$on = array();
	foreach ( array( 'META_INSTITUTION', 'META_SPONSOR', 'META_PROGRAM', 'META_MCP', 'META_LEAD', 'META_TUTOR', 'META_ENROLLMENT', 'META_MENTOR_REC' ) as $name ) {
		$meta = defined( 'WPCPM_Institution_Audit::' . $name ) ? constant( 'WPCPM_Institution_Audit::' . $name ) : '_none_' . $name;
		if ( isset( $GLOBALS['pmeta'][ $id ][ $meta ] ) ) {
			$on[] = $name;
		}
	}
	return $on;
};

$E   = 'enrSITE00000000A1';
$E2  = 'recSTUREPORT0000A';
$M   = 'mntSITE00000000A1';
$e1  = $enr_write( array( 'kind' => 'enrollment_moved', 'enrollment' => $E, 'subject' => $E, 'actor' => 3, 'ground' => 'manager', 'message' => 'Moved from Enrolled to Paused.', 'data' => array( 'from' => 'enrolled', 'to' => 'paused', 'reason' => '' ) ) );
$e2  = $enr_write( array( 'kind' => 'enrollment_moved', 'enrollment' => $E, 'subject' => $E, 'actor' => 0, 'ground' => 'student', 'evidence' => 'index', 'message' => 'Moved from Enrolled to Pending graduation.' ) );
$e3  = $enr_write( array( 'kind' => 'enrollment_changed', 'enrollment' => $E2, 'subject' => $E2, 'actor' => 3, 'ground' => 'manager', 'message' => 'Mentor changed.' ) );
ck( 'record_enrollment() of an enr key writes a row, under the enrollment key alone', is_int( $e1 ) ? array( get_post_meta( $e1, '_wpcpm_log_enrollment', true ), $keys_on( $e1 ) ) : $code_of( $e1 ), array( $E, array( 'META_ENROLLMENT' ) ) );
ck( 'and a key kept from Airtable, rec and 14 characters, too', is_int( $e3 ) ? get_post_meta( $e3, '_wpcpm_log_enrollment', true ) : $code_of( $e3 ), $E2 );
ck( 'evidence is live when the entry gives none, and kept as given when it gives one', array( is_int( $e1 ) ? get_post_meta( $e1, WPCPM_Institution_Audit::META_EVIDENCE, true ) : 'no row', is_int( $e2 ) ? get_post_meta( $e2, WPCPM_Institution_Audit::META_EVIDENCE, true ) : 'no row' ), array( 'live', 'index' ) );
ck( 'a row on the student ground is written, and keeps it', is_int( $e2 ) ? get_post_meta( $e2, WPCPM_Institution_Audit::META_GROUND, true ) : $code_of( $e2 ), 'student' );
$read_e = $enr_read( $E );
ck( 'entries_for_enrollment() reads that key\'s rows back, newest first, and no other key\'s', array_column( $read_e, 'id' ), array( $e2, $e1 ) );
ck( 'each row in the shape entries_for() returns, with its kind, actor, ground, message and data', isset( $read_e[1] ) ? array( array_keys( $read_e[1] ) === array_keys( WPCPM_Institution_Audit::entries_for( $I )[0] ), $read_e[1]['kind'], $read_e[1]['actor'], $read_e[1]['ground'], $read_e[1]['evidence'], $read_e[1]['message'], $read_e[1]['data'] ) : 'no rows', array( true, 'enrollment_moved', 3, 'manager', 'live', 'Moved from Enrolled to Paused.', array( 'from' => 'enrolled', 'to' => 'paused', 'reason' => '' ) ) );
ck( 'its limit caps it', array_column( $enr_read( $E, 1 ), 'id' ), array( $e2 ) );
ck( 'a key in other letter case lists nothing, and a malformed key asks for nothing', array( $enr_read( strtolower( $E ) ), $enr_read( 'enr-not-a-key' ), $enr_read( array( $E ) ) ), array( array(), array(), array() ) );

foreach (
	array(
		'none'              => null,
		'a lead key'        => 'lead-41',
		'a mentor key'      => $M,
		'a short key'       => 'enrSITE0000000A1',
		'a padded key'      => ' ' . $E,
		'a trailing newline' => $E . "\n",
		'not a string'      => array( $E ),
	) as $why => $bad_key
) {
	ck( 'record_enrollment() refuses ' . $why . ', with its code and sentence', $code_of( $enr_write( array( 'kind' => 'enrollment_moved', 'enrollment' => $bad_key, 'ground' => 'manager' ) ) ), array( 'wpcpm_audit_enrollment', 'An audit row needs the enrollment it is about.' ) );
}
ck( 'and the ground is still checked', $code_of( $enr_write( array( 'kind' => 'enrollment_moved', 'enrollment' => $E, 'ground' => 'nobody' ) ) )[0] ?? null, 'wpcpm_audit_ground' );

$m1 = $mrec_write( array( 'kind' => 'mentor_rec_changed', 'mentor_rec' => $M, 'subject' => $M, 'actor' => 0, 'ground' => 'system', 'message' => 'Filled.', 'data' => array( 'fields' => array( 'name' ) ) ) );
$m2 = $mrec_write( array( 'kind' => 'mentor_rec_changed', 'mentor_rec' => 'recMENTOR00000001', 'subject' => 'recMENTOR00000001', 'actor' => 0, 'ground' => 'system', 'message' => 'Filled.' ) );
ck( 'record_mentor_rec() of an mnt key writes a row under the mentor record key alone, evidence live', is_int( $m1 ) ? array( get_post_meta( $m1, '_wpcpm_log_mentor_rec', true ), $keys_on( $m1 ), get_post_meta( $m1, WPCPM_Institution_Audit::META_EVIDENCE, true ) ) : $code_of( $m1 ), array( $M, array( 'META_MENTOR_REC' ), 'live' ) );
ck( 'entries_for_mentor_rec() reads it back, and only that key\'s rows', array( array_column( $mrec_read( $M ), 'id' ), array_column( $mrec_read( 'recMENTOR00000001' ), 'id' ) ), array( array( $m1 ), array( $m2 ) ) );
foreach ( array( 'none' => null, 'an enrollment key' => $E, 'a sponsor key' => 'spoAAAA0000000001', 'not a string' => 7 ) as $why => $bad_key ) {
	ck( 'record_mentor_rec() refuses ' . $why . ', with its code and sentence', $code_of( $mrec_write( array( 'kind' => 'mentor_rec_changed', 'mentor_rec' => $bad_key, 'ground' => 'system' ) ) ), array( 'wpcpm_audit_mentor_rec', 'An audit row needs the mentor record it is about.' ) );
}

ck( 'no reader of another key lists an enrollment\'s or a mentor record\'s row', array(
	in_array( $e1, array_column( WPCPM_Institution_Audit::entries_for( $E, 0 ), 'id' ), true ),
	in_array( $e3, array_column( WPCPM_Institution_Audit::entries_for( $E2, 0 ), 'id' ), true ),
	in_array( $e1, array_column( WPCPM_Institution_Audit::entries_for( $I, 0 ), 'id' ), true ),
	in_array( $m2, array_column( WPCPM_Institution_Audit::entries_for( 'recMENTOR00000001', 0 ), 'id' ), true ),
	in_array( $m2, array_column( WPCPM_Institution_Audit::entries_for_sponsor( 'recMENTOR00000001', 0 ), 'id' ), true ),
	in_array( $e1, array_column( WPCPM_Institution_Audit::sponsor_entries( '', 0 ), 'id' ), true ),
	in_array( $e1, array_column( WPCPM_Institution_Audit::mcp_entries( 0 ), 'id' ), true ),
	in_array( $e3, array_column( WPCPM_Institution_Audit::tutor_reads( $E2, 0 ), 'id' ), true ),
	in_array( $m1, array_column( $enr_read( $E ), 'id' ), true ),
	in_array( $e1, array_column( $mrec_read( $M ), 'id' ), true ),
), array_fill( 0, 10, false ) );
ck( 'and entries_for() of an institution lists none of them, and every one was written', array( array_values( array_intersect( array_filter( array( $e1, $e2, $e3, $m1, $m2 ), 'is_int' ), array_column( WPCPM_Institution_Audit::entries_for( $I, 0 ), 'id' ) ) ), count( array_filter( array( $e1, $e2, $e3, $m1, $m2 ), 'is_int' ) ) ), array( array(), 5 ) );

// The student ground opens no institution door: the two callers that accept any listed ground take theirs from
// WPCPM_Institution_Policy, which never gives `student`, and no institution file names it as a ground. Read off the
// source with comments removed; `'student'` as a subject type (passed to subject()) is not a ground and not matched.
// The audit file is one of them by its name and defines the constant: it is read apart, and may hold the token in
// its definition and in grounds() alone.
$named = array();
foreach ( glob( __DIR__ . '/../includes/modules/class-wpcpm-institution-*.php' ) as $file ) {
	$code = (string) preg_replace( '#/\*.*?\*/|//[^\n]*#s', '', (string) file_get_contents( $file ) );
	if ( 'class-wpcpm-institution-audit.php' === basename( $file ) ) {
		$code = str_replace( array( "const GROUND_STUDENT = 'student';", 'self::GROUND_STUDENT )' ), '', $code );
	}
	if ( false !== strpos( $code, 'GROUND_STUDENT' ) || 1 === preg_match( "/'ground'\s*=>\s*'student'/", $code ) ) {
		$named[] = basename( $file );
	}
}
ck( 'no file includes/modules/class-wpcpm-institution-*.php holds GROUND_STUDENT or a \'ground\' => \'student\' pair, but the audit\'s definition and its grounds()', $named, array() );
ck( 'the source check reads files: the institution files are there, the audit among them', count( glob( __DIR__ . '/../includes/modules/class-wpcpm-institution-*.php' ) ) > 20 && in_array( 'class-wpcpm-institution-audit.php', array_map( 'basename', glob( __DIR__ . '/../includes/modules/class-wpcpm-institution-*.php' ) ), true ), true );
ck( 'a mentor acting on their own record has a ground of their own, and no institution policy gives it (1.123.164)', array( $constant( 'GROUND_MENTOR' ), in_array( 'mentor', WPCPM_Institution_Audit::grounds(), true ), false === strpos( (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-institution-policy.php' ), "GROUND_MENTOR" ) ), array( 'mentor', true, true ) );
ck( 'and the check would see the pair: it matches a planted line', 1 === preg_match( "/'ground'\s*=>\s*'student'/", "array( 'ground'  =>  'student' )" ), true );

echo "\n=== A save of the AI Mentor's persona ===\n";

// Finding 4 of the OWASP review of 27 Nov 2026: who changed the persona, and when, with nothing of its text.
ck( 'the key and the kind', array( WPCPM_Institution_Audit::META_TUTOR_PERSONA, WPCPM_Institution_Audit::KIND_TUTOR_PERSONA ), array( '_wpcpm_log_tutor_persona', 'tutor_persona_saved' ) );
$p1 = WPCPM_Institution_Audit::record_tutor_persona( 4, array( 'length' => 8, 'hash' => '1a2b3c4d5e6f' ), array( 'length' => 53, 'hash' => 'aabbccddeeff' ) );
ck( 'a save is written, private, under the persona key alone', is_int( $p1 ) ? array( get_post_meta( $p1, WPCPM_Institution_Audit::META_TUTOR_PERSONA, true ), isset( $GLOBALS['pmeta'][ $p1 ][ WPCPM_Institution_Audit::META_TUTOR ] ), isset( $GLOBALS['pmeta'][ $p1 ][ WPCPM_Institution_Audit::META_INSTITUTION ] ), isset( $GLOBALS['pmeta'][ $p1 ][ WPCPM_Institution_Audit::META_SPONSOR ] ), isset( $GLOBALS['pmeta'][ $p1 ][ WPCPM_Institution_Audit::META_PROGRAM ] ), isset( $GLOBALS['pmeta'][ $p1 ][ WPCPM_Institution_Audit::META_MCP ] ), $GLOBALS['posts'][ $p1 ]->post_status ) : 'no row', array( 'persona', false, false, false, false, false, 'private' ) );
$persona_rows = WPCPM_Institution_Audit::tutor_persona_saves( 0 );
ck( 'the row: its kind, the subject persona, who saved it, the manager\'s ground, live, when, and the length and hash before and after, with no message',
    array( $persona_rows[0]['kind'], $persona_rows[0]['subject'], $persona_rows[0]['actor'], $persona_rows[0]['ground'], $persona_rows[0]['evidence'], $persona_rows[0]['time'] > 0, $persona_rows[0]['data'], $persona_rows[0]['message'] ),
    array( 'tutor_persona_saved', 'persona', 4, 'manager', 'live', true, array( 'before' => array( 'length' => 8, 'hash' => '1a2b3c4d5e6f' ), 'after' => array( 'length' => 53, 'hash' => 'aabbccddeeff' ) ), '' ) );
$p2 = WPCPM_Institution_Audit::record_tutor_persona( 3, array( 'length' => '12', 'hash' => 'You are the AI Mentor. Door code 4711.', 'text' => 'You are the AI Mentor. Door code 4711.' ), array( 'length' => -5, 'hash' => 'ABCDEF', 'message' => 'Door code 4711.' ) );
ck( 'whatever a caller hands in, only a whole number and hexadecimal are kept: no word of a text reaches the row',
    array( get_post_meta( $p2, WPCPM_Institution_Audit::META_DATA, true ), $GLOBALS['posts'][ $p2 ]->post_content, false !== strpos( serialize( array( $GLOBALS['posts'][ $p2 ], $GLOBALS['pmeta'][ $p2 ] ) ), '4711' ) ),
    array( array( 'before' => array( 'length' => 0, 'hash' => '' ), 'after' => array( 'length' => 0, 'hash' => '' ) ), '', false ) );
ck( 'tutor_persona_saves() lists them newest first, five by default', array( array_column( WPCPM_Institution_Audit::tutor_persona_saves( 0 ), 'id' ), count( WPCPM_Institution_Audit::tutor_persona_saves() ) ), array( array( $p2, $p1 ), 2 ) );
ck( 'and no other reader lists a save', array(
	in_array( $p1, array_column( WPCPM_Institution_Audit::tutor_reads( $T, 0 ), 'id' ), true ),
	in_array( $p1, array_column( WPCPM_Institution_Audit::sponsor_entries( '', 0 ), 'id' ), true ),
	in_array( $p1, array_column( WPCPM_Institution_Audit::mcp_entries( 0 ), 'id' ), true ),
	in_array( $t1, array_column( WPCPM_Institution_Audit::tutor_persona_saves( 0 ), 'id' ), true ),
), array( false, false, false, false ) );

echo "\n=== erase_values(): named values of one enrollment's or mentor record's row blanked, for the eraser ===\n";

// Asked through a guard, so a writer that is not there fails these checks rather than ending the run.
$erase_values = static function ( $id, array $blank, $message = null ) {
	if ( ! method_exists( 'WPCPM_Institution_Audit', 'erase_values' ) ) { return array( 'none', 'erase_values() is not there' ); }
	$answer = WPCPM_Institution_Audit::erase_values( $id, $blank, $message );
	return is_wp_error( $answer ) ? array( $answer->get_error_code(), $answer->get_error_message() ) : $answer;
};
// A row as it is kept, but for what erase_values() may change: every meta key but the data, and the post but its message.
$kept_of = static function ( $id ) {
	$meta = $GLOBALS['pmeta'][ $id ];
	unset( $meta[ WPCPM_Institution_Audit::META_DATA ] );
	$post = (array) $GLOBALS['posts'][ $id ];
	unset( $post['post_content'] );
	return array( $meta, $post );
};
$EK = 'enrSITE0000000001';
$moved_row = WPCPM_Institution_Audit::record_enrollment( array( 'kind' => 'enrollment_moved', 'enrollment' => $EK, 'subject' => $EK, 'actor' => 3, 'ground' => 'manager', 'message' => 'Moved from Enrolled to Dropped out: Moved away.', 'data' => array( 'from' => 'enrolled', 'to' => 'dropped_out', 'reason' => 'Moved away' ) ) );
$GLOBALS['posts'][ $moved_row ]->post_date_gmt = '2026-11-30 08:00:00';
$GLOBALS['posts'][ $moved_row ]->post_date     = '2026-11-30 09:00:00';
$moved_kept        = $kept_of( $moved_row );
$GLOBALS['updates'] = array();
ck( 'an enrollment_moved row with a reason: erase_values( $id, array( \'reason\', \'note\' ), \'Moved from Enrolled to Dropped out.\' ) is true', $erase_values( $moved_row, array( 'reason', 'note' ), 'Moved from Enrolled to Dropped out.' ), true );
ck( 'the data\'s reason is \'\', no note key is added, and the message is replaced', array( get_post_meta( $moved_row, WPCPM_Institution_Audit::META_DATA, true ), $GLOBALS['posts'][ $moved_row ]->post_content ), array( array( 'from' => 'enrolled', 'to' => 'dropped_out', 'reason' => '' ), 'Moved from Enrolled to Dropped out.' ) );
ck( 'every other meta, the kind, the subject, the actor, the ground, the evidence, the key and the time, is unchanged', $kept_of( $moved_row ), $moved_kept );
ck( 'the message is written by wp_update_post() of the message alone', $GLOBALS['updates'], array( array( 'ID' => $moved_row, 'post_content' => 'Moved from Enrolled to Dropped out.' ) ) );
$moved_read = WPCPM_Institution_Audit::entries_for_enrollment( $EK );
ck( 'and entries_for_enrollment() reads it so', array( $moved_read[0]['id'], $moved_read[0]['message'], $moved_read[0]['data'], $moved_read[0]['time'] ), array( $moved_row, 'Moved from Enrolled to Dropped out.', array( 'from' => 'enrolled', 'to' => 'dropped_out', 'reason' => '' ), strtotime( '2026-11-30 08:00:00 UTC' ) ) );

$MK       = 'mntSITE0000000001';
$note_row = WPCPM_Institution_Audit::record_mentor_rec( array( 'kind' => 'mentor_rec_changed', 'mentor_rec' => $MK, 'subject' => $MK, 'actor' => 3, 'ground' => 'manager', 'message' => 'Hours changed.', 'data' => array( 'hours' => array( 'from' => 4, 'to' => 6 ), 'note' => 'Called on Monday' ) ) );
$note_kept = $kept_of( $note_row );
$GLOBALS['updates'] = array();
ck( 'a mentor record\'s row with its note blanked, the message kept when none is given', array( $erase_values( $note_row, array( 'note' ) ), get_post_meta( $note_row, WPCPM_Institution_Audit::META_DATA, true ), $GLOBALS['posts'][ $note_row ]->post_content, $kept_of( $note_row ) === $note_kept, $GLOBALS['updates'] ), array( true, array( 'hours' => array( 'from' => 4, 'to' => 6 ), 'note' => '' ), 'Hours changed.', true, array() ) );

$GLOBALS['meta_order'] = array();
$GLOBALS['updates']    = array();
ck( 'the same calls again: false, no write', array( $erase_values( $moved_row, array( 'reason', 'note' ), 'Moved from Enrolled to Dropped out.' ), $erase_values( $note_row, array( 'note' ) ), $GLOBALS['meta_order'], $GLOBALS['updates'] ), array( false, false, array(), array() ) );
ck( 'a key the data does not hold is passed over, and a message given as it is stored changes nothing: false', array( $erase_values( $note_row, array( 'reason' ), 'Hours changed.' ), array_keys( get_post_meta( $note_row, WPCPM_Institution_Audit::META_DATA, true ) ) ), array( false, array( 'hours', 'note' ) ) );

$inst_row  = WPCPM_Institution_Audit::record( array_merge( $base, array( 'kind' => 'note_added', 'institution' => $I, 'message' => 'A note: called on Monday.', 'data' => array( 'note' => 'Called on Monday' ) ) ) );
$inst_kept = array( $GLOBALS['pmeta'][ $inst_row ], (array) $GLOBALS['posts'][ $inst_row ] );
$row_gone  = array( 'wpcpm_audit_row', 'That history row is not here any more.' );
ck( 'an institution\'s row is refused wpcpm_audit_row and left unchanged', array( $erase_values( $inst_row, array( 'note' ), 'Blanked.' ), array( $GLOBALS['pmeta'][ $inst_row ], (array) $GLOBALS['posts'][ $inst_row ] ) === $inst_kept ), array( $row_gone, true ) );
$program_row = WPCPM_Institution_Audit::record_program( array_merge( $base, array( 'kind' => 'people_moved', 'message' => 'Moved.', 'data' => array( 'note' => 'x' ) ) ) );
$not_a_row   = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Not a row', 'post_content' => 'x' ) );
ck( 'and so are the program\'s row, an unknown ID, a post that is no row, and an ID that is no number', array( $erase_values( $program_row, array( 'note' ) ), $erase_values( 999999, array( 'note' ) ), $erase_values( $not_a_row, array( 'note' ) ), $erase_values( 'x', array( 'note' ) ) ), array( $row_gone, $row_gone, $row_gone, $row_gone ) );

$refused_row = WPCPM_Institution_Audit::record_enrollment( array( 'kind' => 'enrollment_moved', 'enrollment' => $EK, 'subject' => $EK, 'actor' => 3, 'ground' => 'manager', 'message' => 'Moved from Enrolled to Dropped out: Gone.', 'data' => array( 'from' => 'enrolled', 'to' => 'dropped_out', 'reason' => 'Gone' ) ) );
$write_gone  = array( 'wpcpm_audit_write', 'The history row could not be changed.' );
$GLOBALS['update_refuse'] = true;
ck( 'the database refusing the message: wpcpm_audit_write, the data put back, the message kept', array( $erase_values( $refused_row, array( 'reason' ), 'Moved from Enrolled to Dropped out.' ), get_post_meta( $refused_row, WPCPM_Institution_Audit::META_DATA, true ), $GLOBALS['posts'][ $refused_row ]->post_content ), array( $write_gone, array( 'from' => 'enrolled', 'to' => 'dropped_out', 'reason' => 'Gone' ), 'Moved from Enrolled to Dropped out: Gone.' ) );
$GLOBALS['meta_refuse'] = WPCPM_Institution_Audit::META_DATA;
$GLOBALS['updates']     = array();
ck( 'the database refusing the data: wpcpm_audit_write, nothing changed, the message never asked', array( $erase_values( $refused_row, array( 'reason' ), 'Moved from Enrolled to Dropped out.' ), get_post_meta( $refused_row, WPCPM_Institution_Audit::META_DATA, true ), $GLOBALS['posts'][ $refused_row ]->post_content, $GLOBALS['updates'] ), array( $write_gone, array( 'from' => 'enrolled', 'to' => 'dropped_out', 'reason' => 'Gone' ), 'Moved from Enrolled to Dropped out: Gone.', array() ) );
ck( 'a new message is cleaned and cut as a written one is', array( $erase_values( $refused_row, array(), '<b>Moved</b> ' . str_repeat( 'a', 2100 ) ), mb_strlen( $GLOBALS['posts'][ $refused_row ]->post_content ), substr( $GLOBALS['posts'][ $refused_row ]->post_content, 0, 6 ) ), array( true, 2000, 'Moved ' ) );
ck( 'a row\'s words keep their backslashes', array( $erase_values( $refused_row, array(), 'Kept in C:\drafts\log.' ), array_column( WPCPM_Institution_Audit::entries_for_enrollment( $EK ), 'message', 'id' )[ $refused_row ] ?? 'no row' ), array( true, 'Kept in C:\drafts\log.' ) );

echo "\n=== The history of several enrollments, read at once (1.123.162) ===\n";
$many_a = 'enrMANYEXAMPLE001';
$many_b = 'enrMANYEXAMPLE002';
$many_c = 'enrMANYEXAMPLE003';
$many   = array();
foreach ( array( array( $many_a, 'First.' ), array( $many_b, 'Other.' ), array( $many_a, 'Second.' ), array( 'enrmanyexample001', 'Case-different twin.' ) ) as $one ) {
	$many[] = WPCPM_Institution_Audit::record_enrollment( array_merge( $base, array( 'kind' => 'enrollment_changed', 'enrollment' => $one[0], 'subject' => $one[0], 'message' => $one[1], 'data' => array( 'track' => array( 'from' => '', 'to' => 'x' ) ) ) ) );
}
$cut = WPCPM_Institution_Audit::record_enrollment( array_merge( $base, array( 'kind' => 'enrollment_changed', 'enrollment' => $many_b, 'subject' => $many_b, 'message' => 'Unfinished.', 'data' => array( 'a' => 1 ) ) ) );
unset( $GLOBALS['pmeta'][ $cut ][ WPCPM_Institution_Audit::META_DATA ] );
$GLOBALS['post_reads'] = 0;
$read                  = WPCPM_Institution_Audit::entries_for_enrollments( array( $many_a, $many_b, $many_c, 'not a key', $many_a ) );
ck( 'the rows of each, by key, newest first; a key with none is there with none, a value that is no key is not; and one read of the posts for all', array( array_map( static function ( $rows ) { return array_column( $rows, 'message' ); }, $read ), $GLOBALS['post_reads'] ), array( array( $many_a => array( 'Second.', 'First.' ), $many_b => array( 'Other.' ), $many_c => array() ), 1 ) );
ck( 'each row as a read of one enrollment gives it', $read[ $many_a ], WPCPM_Institution_Audit::entries_for_enrollment( $many_a ) );
$GLOBALS['post_reads'] = 0;
ck( 'no keys, no read', array( WPCPM_Institution_Audit::entries_for_enrollments( array() ), WPCPM_Institution_Audit::entries_for_enrollments( array( 'no key' ) ), $GLOBALS['post_reads'] ), array( array(), array(), 0 ) );

echo "\n=== House rules ===\n";
ck( 'no em or en dash in the class', preg_match( '/\x{2013}|\x{2014}/u', (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-institution-audit.php' ) ), 0 );

printf( "\n%s (%d checks)\n", $fail ? "$fail FAILED" : 'ALL PASS', $checks );
exit( $fail ? 1 : 0 );
