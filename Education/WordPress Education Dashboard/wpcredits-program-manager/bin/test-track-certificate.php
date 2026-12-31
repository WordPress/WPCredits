<?php
/**
 * The certificate on a track's page of the Administrator Dashboard: what a student has to do for it, the track's code, where
 * a student sees it, and the students who did it before there was a code. On the plugin's own store, its handlers, the class
 * of the codes and its seal (bin/stubs/tracks-world.php), with a stand-in for the store of the enrollments that keeps them
 * as posts; bin/test-certificate-codes.php holds the codes' side of it on the real one.
 *
 * The code is a secret of the program. The last section searches all that a press can leave behind for the invented ones.
 *
 * Run from the plugin root:  php bin/test-track-certificate.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

/** The plugin's own class of the codes, not the stand-in. */
const REAL_CODES = true;

/** The enrollments, by the store's own names: posts of a type of their own, with what a certificate asks of them. */
class WPCPM_Enrollments {
	const POST_TYPE        = 'wpcpm_enrollment';
	const READ_STATUSES    = array( 'private' );
	const META_GRADUATION  = '_wpcpm_enr_graduation';
	const META_STATE       = '_wpcpm_enr_state';
	const META_CLOSED_FROM = '_wpcpm_enr_closed_from';
	public static function on_track( $track ): array {
		return array_values( array_filter( self::all(), static function ( $id ) use ( $track ) { return $track === $GLOBALS['pmeta'][ $id ]['track'] && 'private' === $GLOBALS['posts'][ $id ]->post_status; } ) );
	}
	private static function all(): array { return array_keys( array_filter( $GLOBALS['posts'], static function ( $post ) { return self::POST_TYPE === $post->post_type; } ) ); }
	public static function find_by_key( $key ): int {
		foreach ( self::all() as $id ) { if ( $key === $GLOBALS['pmeta'][ $id ]['key'] ) { return $id; } }
		return 0;
	}
	public static function get( $id ): ?array {
		$post = $GLOBALS['posts'][ (int) $id ] ?? null;
		if ( null === $post || self::POST_TYPE !== $post->post_type ) { return null; }
		$meta = $GLOBALS['pmeta'][ (int) $id ];
		return array( 'key' => $meta['key'], 'name' => $meta['name'] ?? '', 'track' => $meta['track'], 'answers' => $meta['answers'], 'files' => array(), 'hours' => $meta['hours'], 'graduation' => $meta[ self::META_GRADUATION ] ?? array(), 'post_id' => (int) $id, 'user_id' => (int) $post->post_author, 'removed' => 'private' !== $post->post_status, 'state' => $meta[ self::META_STATE ] ?? 'enrolled' );
	}
	/** One whose person was erased; the store's own suite has what makes it so. */
	public static function is_erased( array $record ): bool { return in_array( $record['post_id'], $GLOBALS['erased'] ?? array(), true ); }
	/** One write of some keys, under the person's lock, and the row of the student's own history it leaves. */
	public static function patch_entries( $id, $field, array $set, array $unset, $actor, $ground ) {
		if ( in_array( (int) $id, $GLOBALS['locked'] ?? array(), true ) ) { return new WP_Error( 'wpcpm_person_locked', 'Somebody else is saving this person.' ); }
		$GLOBALS['pmeta'][ (int) $id ][ self::META_GRADUATION ] = array_diff_key( array_merge( $GLOBALS['pmeta'][ (int) $id ][ self::META_GRADUATION ] ?? array(), $set ), array_flip( $unset ) );
		$GLOBALS['student_history'][]                           = array( (int) $id, $field, (int) $actor, $ground );
		do_action( 'wpcpm_enrollment_changed', $GLOBALS['pmeta'][ (int) $id ]['key'], array( $field => array( 'from' => array(), 'to' => array() ) ), $actor );
		return array( $field => array( 'from' => array(), 'to' => $set ) );
	}
}
/** Read many posts at once: nothing to do where they are in an array. */
function _prime_post_caches( $ids, $terms = true, $meta = true ) {}

require_once __DIR__ . '/stubs/temp-dir.php';
require_once __DIR__ . '/stubs/tracks-world.php';

/** The invented codes, each of them searched for at the end. */
const CODE_ONE = 'EXAMPLE-CODE-1';
const CODE_TWO = 'EXAMPLE-CODE-2 "x" & y';

/** The question that shows a code, as the button adds it. */
const PLACE = array( 'type' => 'text', 'group' => 'wrapup', 'label' => 'Certificate code', 'read_only' => true, 'hide_from_institution' => true );

/** The address of a page of a track. */
function page( $id, $page = '' ) { return DASH . '?wpcpm_view=tracks&wpcpm_track=' . $id . ( '' === $page ? '' : '&wpcpm_track_page=' . $page ); }
/** The part of a track's page this suite is about. */
function card( $id, $uid = 5 ) { return element( open( page( $id ), $uid ), '<section class="wpcpm-ui-fold-card wpcpm-ui-card" id="wpcpm-track-certificate"' ); }
/** What it says beside each of its names, in order. */
function facts( $html ) {
	preg_match_all( '#<dt>(.*?)</dt><dd[^>]*>(.*?)</dd>#s', element( $html, '<dl class="wpcpm-ui-facts"' ), $found, PREG_SET_ORDER );
	return array_combine( array_map( 'plain', array_column( $found, 1 ) ), array_map( static function ( $said ) { return str_replace( ' .', '.', plain( $said ) ); }, array_column( $found, 2 ) ) );
}
/** The color of a tag in it, by its words. */
function tone( $html, $words ) { return preg_match( '#<span class="wpcpm-status(?: wpcpm-status--([a-z]+))?[^"]*"[^>]*>(?:<svg.*?</svg>)?' . preg_quote( $words, '#' ) . '</span>#s', $html, $found ) ? ( $found[1] ?? '' ) : 'no such tag'; }

/**
 * An invented track, live unless told otherwise: two questions under one heading of Onboarding, one the program fills in, two
 * with the same words under two headings of Project, and a target of 150 hours.
 */
function example_track( array $more = array(), array $questions = array(), $live = true ) {
	static $n = 0;
	++$n;
	$id = (int) WPCPM_Track_Store::create( array_filter( $more + array(
		'label'        => 'Example Track ' . $n,
		'status'       => 'Example Status ' . $n,
		'key'          => 'example-' . $n,
		'hue'          => 'blue',
		'hours_target' => 150,
		'questions'    => array(
			'Hours'                 => array( 'type' => 'number', 'group' => 'hours', 'label' => 'Hours', 'step' => 1, 'min' => 0, 'max' => 300 ),
			'Example site ' . $n    => array( 'type' => 'url', 'group' => 'onboarding', 'label' => 'Your website', 'lead' => 'Your first steps', 'required' => true ),
			'Example course ' . $n  => array( 'type' => 'checkbox', 'group' => 'onboarding', 'label' => 'The example course' ),
			'Example mentor ' . $n  => array( 'type' => 'text', 'group' => 'onboarding', 'label' => 'Your mentor', 'read_only' => true ),
			'Example notes A ' . $n => array( 'type' => 'textarea', 'group' => 'project', 'label' => 'Your notes', 'lead' => 'The first task' ),
			'Example notes B ' . $n => array( 'type' => 'textarea', 'group' => 'project', 'label' => 'Your notes', 'lead' => 'The second task' ),
		) + $questions,
	), static function ( $value ) { return null !== $value; } ) );
	$refused = WPCPM_Track_Store::check( $id, WPCPM_Track_Store::get( $id ) );
	if ( $refused ) { exit( 'the invented track is refused: ' . print_r( $refused, true ) ); }
	if ( $live ) { WPCPM_Track_Store::publish( $id ); another_request(); }
	return $id;
}
/** A track's key, and one of its columns by the words it starts with. */
function key_of( $id ) { return WPCPM_Track_Store::get( $id )['key']; }
function column( $id, $starts ) { return current( preg_grep( '/^' . preg_quote( $starts, '/' ) . '/', array_map( 'strval', array_keys( WPCPM_Track_Store::get( $id )['questions'] ) ) ) ); }
/** What a rule asks, written as the command writes it. */
function rule( $id, array $starts, $hours = null ) {
	$rule = array() === $starts ? array() : array( 'questions' => array_map( static function ( $one ) use ( $id ) { return column( $id, $one ); }, $starts ) );
	$done = WPCPM_Track_Store::write_certificate( key_of( $id ), $rule + ( null === $hours ? array() : array( 'hours' => $hours ) ) );
	if ( is_wp_error( $done ) ) { exit( 'the invented rule is refused: ' . $done->get_error_message() ); }
	another_request();
}
/** The question that shows the code, on the draft and, when told so, live. */
function with_place( $id, $live = true ) {
	$track = WPCPM_Track_Store::get( $id );
	$track['questions'][ 'Certificate code (' . $track['label'] . ')' ] = PLACE;
	WPCPM_Track_Store::save( $id, $track );
	if ( $live ) { WPCPM_Track_Store::publish( $id ); }
	another_request();
}

/** Take the question that shows the code out of a track's draft alone. */
function lose_place( $id ) {
	$track = WPCPM_Track_Store::get( $id );
	unset( $track['questions'][ 'Certificate code (' . $track['label'] . ')' ] );
	WPCPM_Track_Store::save( $id, $track );
	another_request();
}
/** What is said of a draft without a place for the code, when the live form has one. */
const LOST = 'The draft has no place for the code any more. Once you publish it, no student sees the code.';

echo "\n=== The part of the page, before anything is pressed ===\n";

fresh_site( false );
$draft = example_track( array(), array(), false );
$card  = card( $draft );
ck( 'a draft: the part is there, and says one sentence', plain( $card ), 'Certificate Set the certificate once the track is live.' );
ck( 'with nothing to press', array( has( $card, '<form' ), has( $card, '<details' ), has( $card, '<a ' ) ), array( false, false, false ) );

$id   = example_track();
$page = open( page( $id ) );
$at   = array_map( static function ( $part ) use ( $page ) { return strpos( $page, 'id="wpcpm-track-' . $part . '"' ); }, array( 'invite', 'certificate', 'copy' ) );
ck( 'a live track: the part stands after the course link and before Duplicate', array( $at[0] < $at[1], $at[1] < $at[2] ), array( true, true ) );
$card = card( $id );
ck( 'with no rule and no code it says so, and asks for nothing', facts( $card ), array( 'What a student has to do' => 'This track gives no certificate.', 'Code' => 'Not set', 'Where a student sees it' => 'The form has no place for the code yet.' ) );
ck( 'and none of it is marked as something to do', array( tone( $card, 'Not set' ), tone( $card, 'To do' ) ), array( '', 'no such tag' ) );

rule( $id, array( 'Example site', 'Example notes B' ), 120 );
$card = card( $id );
ck( 'a rule and no code: the hours and the questions by their words, two with the same words told apart by their heading', facts( $card )['What a student has to do'], 'Reach 120 hours and answer these questions: Your website The second task: Your notes' );
ck( 'the code is not set, which holds the certificate up, and so does the form', array( tone( $card, 'Not set' ), facts( $card )['Code'], tone( $card, 'To do' ), facts( $card )['Where a student sees it'] ), array( 'amber', 'Not set', 'amber', 'To do The form has no place for the code yet.' ) );
rule( $id, array( 'Example site' ) );
ck( 'one question and no hours', facts( card( $id ) )['What a student has to do'], 'Answer this question: Your website' );
rule( $id, array( 'Example site' ), 1 );
ck( 'one hour and one question', facts( card( $id ) )['What a student has to do'], 'Reach 1 hour and answer this question: Your website' );
rule( $id, array(), 40 );
ck( 'a rule that names no question asks the ones marked required, and the page says which', facts( card( $id ) )['What a student has to do'], 'Reach 40 hours and answer this question: Your website' );
$bare = example_track( array( 'hours_target' => 150 ), array( 'Example only' => array( 'type' => 'text', 'group' => 'project', 'label' => 'Only this' ) ) );
$all  = WPCPM_Track_Store::get( $bare );
unset( $all['questions'][ column( $bare, 'Example site' ) ]['required'] );
WPCPM_Track_Store::save( $bare, $all );
WPCPM_Track_Store::publish( $bare );
rule( $bare, array(), 40 );
ck( 'hours alone', facts( card( $bare ) )['What a student has to do'], 'Reach 40 hours.' );

$other = example_track();
WPCPM_Certificate_Codes::set( key_of( $other ), CODE_ONE );
$card = card( $other );
ck( 'a code and no rule: the code is set, the track gives no certificate, and the page says what that means', array( facts( $card )['Code'], tone( $card, 'Set' ), facts( $card )['What a student has to do'], has( plain( $card ), 'The code is kept, but no more students get it until you choose what they have to do.' ) ), array( 'Set', 'green', 'This track gives no certificate.', true ) );
ck( 'and the form has no place for it, which is to do', array( tone( $card, 'To do' ), facts( $card )['Where a student sees it'] ), array( 'amber', 'To do The form has no place for the code yet.' ) );

with_place( $other, false );
$card = card( $other );
ck( 'the question saved and not published: still to do, with the way to Publish', array( tone( $card, 'To do' ), facts( $card )['Where a student sees it'], links_in( $card )['Publish'] ?? '' ), array( 'amber', 'To do The question "Certificate code" is saved, but it is not live yet. Go to Publish.', page( $other, 'publish' ) ) );
WPCPM_Track_Store::publish( $other );
another_request();
$card = card( $other );
ck( 'the question live: the page names it, and nothing is to do there', array( tone( $card, 'To do' ), facts( $card )['Where a student sees it'] ), array( 'no such tag', 'On the Report form, in the question "Certificate code".' ) );
rule( $other, array( 'Example site' ), 120 );
$card = card( $other );
ck( 'all three in place: nothing is to do', array( tone( $card, 'To do' ), tone( $card, 'Set' ), has( plain( $card ), 'The code is kept, but' ) ), array( 'no such tag', 'green', false ) );

$by_hand = example_track( array(), array( 'Certificate code (by hand)' => array( 'read_only' => null ) + PLACE ) );
ck( 'a question of that name which a student fills in shows no code, so it is no place', facts( card( $by_hand ) )['Where a student sees it'], 'The form has no place for the code yet.' );
$kinds = array();
foreach ( array_diff( WPCPM_Track_Definition::READ_ONLY_TYPES, array( 'text' ) ) as $kind ) {
	$kinds[ $kind ] = facts( card( example_track( array(), array( 'Certificate code (as a ' . $kind . ')' => array( 'type' => $kind ) + ( 'select' === $kind ? array( 'options' => array( 'A', 'B' ) ) : array() ) + ( 'number' === $kind ? array( 'min' => 0, 'max' => 9, 'step' => 1 ) : array() ) + PLACE ) ) ) )['Where a student sees it'];
}
ck( 'nor is one of another kind than a line of text, which could show something else than the code', array( count( $kinds ), array_unique( array_values( $kinds ) ) ), array( 7, array( 'The form has no place for the code yet.' ) ) );
$GLOBALS['opts'][ WPCPM_Secret::OPT_KEY . '_kept' ] = $GLOBALS['opts'][ WPCPM_Secret::OPT_KEY ];
$GLOBALS['opts'][ WPCPM_Secret::OPT_KEY ]           = str_repeat( 'ab', 32 );
ck( 'a code sealed under a key the site no longer has is not set', facts( card( $other ) )['Code'], 'Not set' );
$GLOBALS['opts'][ WPCPM_Secret::OPT_KEY ] = $GLOBALS['opts'][ WPCPM_Secret::OPT_KEY . '_kept' ];
unset( $GLOBALS['opts'][ WPCPM_Secret::OPT_KEY . '_kept' ] );

$before = stored();
foreach ( array( $draft, $id, $bare, $other, $by_hand ) as $one ) { card( $one ); }
ck( 'opening the page of any of them stores nothing', stored() === $before, true );

/** The form that says what a student has to do: its fold on a track's page, and the form as it is drawn. */
function rule_fold( $card ) { return element( $card, '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner" id="wpcpm-certificate-rule"' ) ?: element( $card, '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner" open id="wpcpm-certificate-rule"' ); }
function rule_form( $id ) { return form_of( card( $id ), WPCPM_Track_Certificate::ACTION_RULE ); }
/** The questions the form offers: the words over them => each question's words => whether it is chosen. */
function offered( $card ) {
	preg_match_all( '#<fieldset.*?</fieldset>#s', rule_fold( $card ), $sets );
	$out = array();
	foreach ( $sets[0] as $set ) {
		preg_match_all( '#<label class="wpcpm-ui-choice".*?</label>#s', $set, $boxes );
		foreach ( $boxes[0] as $box ) { $out[ plain( element( $set, '<legend' ) ) ][ plain( $box ) ] = has( $box, ' checked' ); }
	}
	return $out;
}
/** What a form posts for some questions of a track, by the words their names start with. */
function asked( $id, array $starts ) { return array( WPCPM_Track_Certificate::FIELD_ASKED => array_map( static function ( $one ) use ( $id ) { return WPCPM_Track_Certificate::token( column( $id, $one ) ); }, $starts ) ); }
/** The rule both copies of a track hold, or the word apart when they do not hold the same. */
function rule_of( $id ) {
	$copies = array( WPCPM_Track_Store::get( $id )['certificate'] ?? null, WPCPM_Track_Store::published( $id )['certificate'] ?? null );
	return $copies[0] === $copies[1] ? $copies[0] : 'apart';
}
/** The lines of a track's log since it was made, each as who did it and what. */
function log_of( $id ) {
	$lines = array_filter( WPCPM_Track_Store::log_entries( $id ), static function ( $entry ) { return ! in_array( $entry['did'], array( 'publish', 'unpublish' ), true ); } );
	return array_values( array_map( static function ( $entry ) { return array( $entry['did'], (int) ( $entry['by'] ?? $entry['user'] ?? 0 ), $entry['detail'] ?? array() ); }, $lines ) );
}
/** What the last press left says, on the page it ended on, and the problem a box holds. */
function said( $to ) { return sentence( said_on( open( $to ) ) ); }
function problems( $card ) { preg_match_all( '#<p class="wpcpm-field__problem[^>]*>.*?</p>#s', $card, $found ); return array_map( 'plain', $found[0] ); }
/** Hours of a rule and its questions' columns. */
const HOURS = 'wpcpm_certificate_hours';

echo "\n=== The form that says what a student has to do ===\n";

fresh_site( false );
$id   = example_track();
$card = card( $id );
$form = rule_form( $id );
ck( 'it stands in a closed fold, and its words say that nothing is chosen yet', array( has( rule_fold( $card ), ' open' ), has( plain( rule_fold( $card ) ), 'Choose what a student has to do' ) ), array( false, true ) );
ck( 'the questions are offered under the group and the heading they stand under, the ones marked required chosen; neither Hours nor one the program fills in is there', offered( $card ), array( 'Onboarding: Your first steps' => array( 'Your website' => true, 'The example course' => false ), 'Project: The first task' => array( 'Your notes' => false ), 'Project: The second task' => array( 'Your notes' => false ) ) );
ck( 'the hours are empty, the line under them says the target, and the form says what it was drawn from', array( $form[ HOURS ] ?? null, has( plain( $card ), 'The track\'s target is 150 hours. Leave the box empty to ask for no hours.' ), ( $form[ WPCPM_Track_Builder::FIELD_REVISION ] ?? '' ) === WPCPM_Track_Store::revision( $id ) ), array( '', true, true ) );

$plain = example_track( array(), array( 'Example talk' => array( 'type' => 'url', 'group' => 'wrapup', 'label' => 'Your last page' ), 'Example word' => array( 'type' => 'text', 'group' => 'wrapup', 'label' => 'Your last word' ) ) );
ck( 'questions with no heading over them stand together under the name of their group, not each under a copy of it', array( offered( card( $plain ) )['Wrap-up'] ?? array(), substr_count( rule_fold( card( $plain ) ), '<fieldset' ) ), array( array( 'Your last page' => false, 'Your last word' => false ), 4 ) );
ck( 'the questions stand side by side where there is room', substr_count( element( rule_fold( card( $plain ) ), '<div class="wpcpm-ui-cols"' ), '<fieldset' ), 4 );

/** Whether the form says why some questions are chosen before anybody chose one. */
function says_required( $id ) { return has( plain( rule_fold( card( $id ) ) ), 'The questions marked Required are ticked already. Check them before you save.' ); }
$loose = example_track();
$none  = WPCPM_Track_Store::get( $loose );
unset( $none['questions'][ column( $loose, 'Example site' ) ]['required'] );
WPCPM_Track_Store::save( $loose, $none );
WPCPM_Track_Store::publish( $loose );
another_request();
$said = array( says_required( $id ), says_required( $loose ) );
press( array( HOURS => '0' ) + asked( $id, array( 'Example site' ) ) + $form );
$back = rule_fold( card( $id ) );
ck( 'with no rule yet the form says why some are ticked; not where none is marked Required, nor where a refusal kept somebody\'s own choice', array_merge( $said, array( has( $back, ' open' ), has( $back, 'are ticked already' ) ) ), array( true, false, true, false ) );

$live = WPCPM_Track_Store::published( $id );
$to   = press( array( HOURS => '120' ) + asked( $id, array( 'Example notes B', 'Example site' ) ) + $form );
ck( 'saved: both copies hold the rule, its questions in the form\'s order, and nothing else of the track changed', array( $to, rule_of( $id ), array_diff_key( WPCPM_Track_Store::published( $id ), array( 'certificate' => 1 ) ) === $live, WPCPM_Track_Store::state( $id ) ), array( page( $id ), array( 'questions' => array( column( $id, 'Example site' ), column( $id, 'Example notes B' ) ), 'hours' => 120 ), true, 'published' ) );
ck( 'the page says so, and that nobody loses a code by it', said( $to ), 'What a student has to do is saved. Students who already see the code keep it.' );
ck( 'the track\'s own log says that it changed and who did it, and nothing of what it asks', log_of( $id ), array( array( 'certificate', 5, array() ) ) );
ck( 'and History says it in words', has( plain( open( page( $id, 'history' ) ) ), 'Changed what a student has to do for the certificate' ), true );
ck( 'the turn is given back', turns(), array() );
$twin = example_track();
rule( $twin, array( 'Example site', 'Example notes B' ), 120 );
ck( 'it is the rule the command writes, letter for letter', str_replace( key_of( $twin ), '', wp_json_encode( array_keys( rule_of( $twin ) ) ) ) . rule_of( $twin )['hours'], wp_json_encode( array_keys( rule_of( $id ) ) ) . rule_of( $id )['hours'] );

$card = card( $id );
$form = rule_form( $id );
ck( 'and no longer says that of the ones marked Required', says_required( $id ), false );
ck( 'the form then holds the rule', array( has( plain( rule_fold( $card ) ), 'Change what a student has to do' ), $form[ HOURS ], offered( $card )['Onboarding: Your first steps'], offered( $card )['Project: The second task'] ), array( true, '120', array( 'Your website' => true, 'The example course' => false ), array( 'Your notes' => true ) ) );
$was = array( stored(), WPCPM_Track_Store::revision( $id ) );
$to  = press( $form );
ck( 'and saved as drawn it changes nothing, writes no line and no new stamp', array( said( $to ), rule_of( $id )['hours'], count( log_of( $id ) ), WPCPM_Track_Store::revision( $id ) === $was[1] ), array( 'Nothing was changed: the certificate asks for this already.', 120, 1, true ) );

$bydefault = example_track();
rule( $bydefault, array() );
$form = rule_form( $bydefault );
press( $form );
ck( 'a rule that names no question, saved as drawn, still names none', rule_of( $bydefault ), array() );
press( asked( $bydefault, array( 'Example site', 'Example course' ) ) + $form );
ck( 'and names them once another one is chosen', rule_of( $bydefault ), array( 'questions' => array( column( $bydefault, 'Example site' ), column( $bydefault, 'Example course' ) ) ) );

$ro = example_track();
// Written past the store, which refuses it, as a track would hold it from before.
foreach ( array( WPCPM_Track_Store::META_DEFINITION, WPCPM_Track_Store::META_PUBLISHED ) as $copy ) { update_post_meta( $ro, $copy, wp_slash( WPCPM_Track_Definition::encode( array( 'certificate' => array( 'questions' => array( column( $ro, 'Example mentor' ) ) ) ) + WPCPM_Track_Store::get( $ro ) ) ) ); }
another_request();
// Answers the enrollment keeps for after the program (its `alumni`), where no rule looks.
$fill = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-fill.php' );
ck( 'the stand-in names the columns kept for after the program as the fill does', array_filter( WPCPM_People_Fill::COLUMNS['reports'], static function ( $column, $key ) use ( $fill ) { return 1 !== preg_match( "/'" . $key . "' +=> '" . preg_quote( $column, '/' ) . "',/", $fill ); }, ARRAY_FILTER_USE_BOTH ), array() );
$later = example_track( array(), array( 'Permanent contact email' => array( 'type' => 'email', 'group' => 'wrapup', 'label' => 'Your own email', 'required' => true ), 'Alumni program: personal email' => array( 'type' => 'email', 'group' => 'wrapup', 'label' => 'For the alumni program' ), 'Alumni program: mentoring opt-in' => array( 'type' => 'checkbox', 'group' => 'wrapup', 'label' => 'I want to mentor' ), 'Example word' => array( 'type' => 'text', 'group' => 'wrapup', 'label' => 'Your last word' ) ) );
ck( 'nor is one whose answer is kept for after the program, marked Required or not: no rule reads it there', offered( card( $later ) )['Wrap-up'], array( 'Your last word' => false ) );
press( asked( $later, array( 'Example word', 'Alumni program: mentoring opt-in' ) ) + rule_form( $later ) );
ck( 'one posted all the same is not taken', rule_of( $later ), array( 'questions' => array( 'Example word' ) ) );
rule( $later, array( 'Example word', 'Permanent contact email' ) );
ck( 'one that a rule asks already stays on the form', offered( card( $later ) )['Wrap-up'], array( 'Your own email' => true, 'Your last word' => true ) );

ck( 'a question the program fills in that a rule asks already is offered, so that a Save does not drop it', offered( card( $ro ) )['Onboarding: Your first steps'], array( 'Your website' => false, 'The example course' => false, 'Your mentor' => true ) );

$to = press( array( HOURS => '20' ) + rule_form( $ro ) );
ck( 'saved again with it, the page says why not', array( said( $to ), rule_of( $ro ) ), array( 'The certificate asks for this question, so a student has to be able to answer it: ' . column( $ro, 'Example mentor' ) . '.', array( 'questions' => array( column( $ro, 'Example mentor' ) ) ) ) );
press( asked( $ro, array( 'Example site' ) ) + rule_form( $ro ) );
ck( 'and saved without it', rule_of( $ro ), array( 'questions' => array( column( $ro, 'Example site' ) ) ) );

// The hours named as a question, as a command could write it before the check.
$as_question = example_track();
foreach ( array( WPCPM_Track_Store::META_DEFINITION, WPCPM_Track_Store::META_PUBLISHED ) as $copy ) { update_post_meta( $as_question, $copy, wp_slash( WPCPM_Track_Definition::encode( array( 'certificate' => array( 'questions' => array( 'Hours', column( $as_question, 'Example site' ) ) ) ) + WPCPM_Track_Store::get( $as_question ) ) ) ); }
another_request();
ck( 'a rule that names Hours keeps it on the form, and says why it cannot be saved with it', array( offered( card( $as_question ) )['Total hours'] ?? array(), said( press( array( HOURS => '120' ) + rule_form( $as_question ) ) ) ), array( array( 'Hours' => true ), 'The certificate has a box of its own for the hours, so it cannot ask for the question "Hours" as well.' ) );
press( array( HOURS => '120' ) + asked( $as_question, array( 'Example site' ) ) + rule_form( $as_question ) );
ck( 'unticked, with the hours typed in their box, it is saved', rule_of( $as_question ), array( 'questions' => array( column( $as_question, 'Example site' ) ), 'hours' => 120 ) );

echo "\n=== What the form refuses, beside the box, with the typing kept ===\n";

$id   = example_track();
$form = rule_form( $id );
$none = $form;
unset( $none[ WPCPM_Track_Certificate::FIELD_ASKED ] );
$number = 'Type a whole number of hours from 1 to 9999, or leave the box empty.';
foreach ( array( 'twelve', '0', '-3', '1.5', '1000000' ) as $typed ) {
	$to   = press( array( HOURS => $typed ) + asked( $id, array( 'Example course' ) ) + $form );
	$card = card( $id );
	ck( "hours of \"$typed\": said at the box, in an open fold, and nothing is saved", array( $to, rule_of( $id ), problems( $card ), has( rule_fold( $card ), ' open' ), form_of( $card, WPCPM_Track_Certificate::ACTION_RULE )[ HOURS ] ?? '', offered( $card )['Onboarding: Your first steps'] ), array( page( $id ), null, array( $number ), true, $typed, array( 'Your website' => false, 'The example course' => true ) ) );
}
$to = press( array( HOURS => 'twelve' ) + $form );
ck( 'the message on top says it too', said( $to ), $number );
ck( 'and it is gone from the page the next time it is opened', array( problems( card( $id ) ), rule_form( $id )[ HOURS ] ), array( array(), '' ) );

$to   = press( $none );
$card = card( $id );
ck( 'nothing chosen and no hours: refused at the questions', array( problems( $card ), rule_of( $id ), offered( $card )['Onboarding: Your first steps'] ), array( array( 'Choose at least one question.' ), null, array( 'Your website' => false, 'The example course' => false ) ) );
$to   = press( array( HOURS => '120' ) + $none );
$card = card( $id );
ck( 'hours alone on a track that marks a question required: refused, since the certificate would ask for those', array( problems( $card ), rule_of( $id ), rule_form( $id )[ HOURS ] ), array( array( 'Choose at least one question. With none chosen the certificate asks for every question marked required.' ), null, '' ) );

$free = example_track();
$all  = WPCPM_Track_Store::get( $free );
unset( $all['questions'][ column( $free, 'Example site' ) ]['required'] );
WPCPM_Track_Store::save( $free, $all );
WPCPM_Track_Store::publish( $free );
another_request();
$form = rule_form( $free );
ck( 'on a track that marks none, nothing is chosen for you', array_key_exists( WPCPM_Track_Certificate::FIELD_ASKED, $form ), false );
press( $form );
ck( 'an empty form is refused, and says that hours would do too', problems( card( $free ) ), array( 'Choose at least one question, or type the hours.' ) );
press( array( HOURS => '120' ) + $form );
ck( 'and hours alone are enough', rule_of( $free ), array( 'hours' => 120 ) );

$no_target = example_track( array( 'hours_target' => null ) );
$card      = card( $no_target );
$form      = rule_form( $no_target );
ck( 'a track with no hours target is asked for no hours', array( array_key_exists( HOURS, $form ), has( plain( $card ), 'The track\'s target' ) ), array( false, false ) );
$to = press( array( HOURS => '40' ) + $form );
ck( 'and hours posted all the same are refused in the page\'s words', array( rule_of( $no_target ), said( $to ) ), array( null, 'Nothing was saved: this track has no hours target, so its certificate cannot ask for hours.' ) );
unset( $form[ WPCPM_Track_Certificate::FIELD_ASKED ] );
press( $form );
ck( 'nothing chosen there says nothing of hours', problems( card( $no_target ) ), array( 'Choose at least one question.' ) );

$gone = example_track();
$form = rule_form( $gone );
$less = WPCPM_Track_Store::get( $gone );
unset( $less['questions'][ column( $gone, 'Example notes A' ) ] );
WPCPM_Track_Store::save( $gone, $less );
another_request();
ck( 'a question the saved changes take away is not offered, since a rule both copies hold could not ask it', array_keys( offered( card( $gone ) ) ), array( 'Onboarding: Your first steps', 'Project: The second task' ) );

$odd  = every_property();
$form = rule_form( $odd );
$card = card( $odd );
preg_match_all( '#name="' . preg_quote( WPCPM_Track_Certificate::FIELD_ASKED, '#' ) . '\[\]" value="([^"]*)"#', $card, $values );
$to = press( array( WPCPM_Track_Certificate::FIELD_ASKED => $values[1] ) + $form );
$want = array_map( 'strval', array_keys( array_filter( WPCPM_Track_Store::published( $odd )['questions'], static function ( $spec ) { return empty( $spec['read_only'] ) && 'hours' !== $spec['group']; } ) ) );
$kept = rule_of( $odd )['questions'] ?? array();
sort( $want );
sort( $kept );
ck( 'columns an address or a form could change on the way are saved letter for letter', $kept, $want );

echo "\n=== Who may save it, and when ===\n";

$id    = example_track();
$form  = array( HOURS => '120' ) + asked( $id, array( 'Example course' ) ) + rule_form( $id );
$draft = example_track( array(), array(), false );
$was   = stored();
ck( 'a person without the right gets nothing', array( press( $form, 9 ), stored() === $was ), array( 'die:You do not have permission to manage the program.', true ) );
ck( 'nor does a press that was not made on the page', array( press( array( '_wpnonce' => 'nope' ) + $form ), stored() === $was ), array( 'die:The link you followed has expired.', true ) );
$to = press( array( 'track' => (string) $draft ) + $form );
ck( 'a draft is refused', array( $to, said( $to ), rule_of( $draft ) ), array( page( $draft ), 'Set the certificate once the track is live.', null ) );
$to = press( array( 'track' => '99999' ) + $form );
ck( 'and a track that is not there', array( $to, said( $to ) ), array( DASH . '?wpcpm_view=tracks', 'That track does not exist.' ) );

$GLOBALS['uid'] = 6;
WPCPM_Track_Store::save( $id, array( 'partners_narrative' => 'Written by somebody else.' ) + WPCPM_Track_Store::get( $id ) );
$to   = press( $form );
$back = open( $to );
$card = card( $id );
press( $form );
$card = card( $id );
ck( 'a page drawn before somebody else\'s change is refused, says who, and keeps what was typed', array( rule_of( $id ), 1 === preg_match( '/^Nothing was changed: Piotr Example saved this track at .*, after you opened it\. Your choices are still in the form: check them and save again\.$/', sentence( said_on( $back ) ) ), form_of( $card, WPCPM_Track_Certificate::ACTION_RULE )[ HOURS ], offered( $card )['Onboarding: Your first steps'], has( rule_fold( $card ), ' open' ) ), array( null, true, '120', array( 'Your website' => false, 'The example course' => true ), true ) );
press( $form );
press( form_of( card( $id ), WPCPM_Track_Certificate::ACTION_RULE ) );
ck( 'and the next Save of that form keeps both', array( rule_of( $id ), WPCPM_Track_Store::get( $id )['partners_narrative'] ), array( array( 'questions' => array( column( $id, 'Example course' ) ), 'hours' => 120 ), 'Written by somebody else.' ) );

$form = array( HOURS => '130' ) + rule_form( $id );
$GLOBALS['meanwhile'] = static function () use ( $id ) { $GLOBALS['uid'] = 6; WPCPM_Track_Store::save( $id, array( 'partners_narrative' => 'In the same moment.' ) + WPCPM_Track_Store::get( $id ) ); $GLOBALS['uid'] = 5; };
press( $form );
ck( 'the same when they save in the moment before this press writes', array( rule_of( $id )['hours'], WPCPM_Track_Store::get( $id )['partners_narrative'], form_of( card( $id ), WPCPM_Track_Certificate::ACTION_RULE )[ HOURS ] ), array( 120, 'In the same moment.', '130' ) );
$form = array( HOURS => '130' ) + rule_form( $id );
unset( $form[ WPCPM_Track_Builder::FIELD_REVISION ] );
$to = press( $form );
ck( 'a form that does not say what it was drawn from is refused too', array( rule_of( $id )['hours'], said( $to ) ), array( 120, 'Nothing was changed: the site was updated while the page was open. Your choices are still in the form: check them and save again.' ) );
$form = array( HOURS => '130' ) + rule_form( $id );
$GLOBALS['opts'][ 'wpcpm_track_turn_' . $id ] = (string) ( time() + 600 );
$to = press( $form );
ck( 'while somebody holds the track\'s turn nothing is saved, and the typing is kept', array( rule_of( $id )['hours'], said_on( $card = open( $to ) ) !== '' ? sentence( said_on( $card ) ) : '', form_of( $card, WPCPM_Track_Certificate::ACTION_RULE )[ HOURS ] ), array( 120, 'Nothing was changed: somebody else is saving this track right now. Your choices are still in the form: check them and save again.', '130' ) );
unset( $GLOBALS['opts'][ 'wpcpm_track_turn_' . $id ] );

/** Presses that ask first, with the yes given in the browser. */
const YES = array( 'wpcpm_confirmed' => '1' );
const TYPED = 'wpcpm_certificate_code';
const SURE = 'wpcpm_certificate_sure';

/** A fold of the part by its id, and the forms of it as they are drawn. */
function code_fold( $card ) { return element( $card, '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner" id="wpcpm-certificate-code"' ) ?: element( $card, '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner" open id="wpcpm-certificate-code"' ); }
function code_form( $id ) { return form_of( card( $id ), WPCPM_Track_Certificate::ACTION_CODE ); }
/** The code kept for a track, opened as its reader opens it. */
function code_of( $id ) {
	$kept = new ReflectionMethod( 'WPCPM_Certificate_Codes', 'kept' );
	if ( PHP_VERSION_ID < 80100 ) { $kept->setAccessible( true ); }
	return (string) $kept->invoke( null, key_of( $id ) );
}
/** A student on a track, as the store keeps an enrollment. */
function student( $id, array $answers = array(), $hours = '', array $graduation = array(), $account = null ) {
	static $n = 0;
	++$n;
	$post              = new WP_Post();
	$post->ID          = 7000 + $n;
	$post->post_type   = WPCPM_Enrollments::POST_TYPE;
	$post->post_status = 'private';
	$post->post_author = (string) ( null === $account ? 300 + $n : $account );
	$GLOBALS['posts'][ $post->ID ] = $post;
	$columns = array();
	foreach ( $answers as $starts => $answer ) { $columns[ column( $id, $starts ) ] = $answer; }
	$GLOBALS['pmeta'][ $post->ID ] = array( 'key' => 'enrEXAMPLE' . $n, 'track' => key_of( $id ), 'answers' => $columns, 'hours' => $hours, WPCPM_Enrollments::META_GRADUATION => $graduation );
	return $post->ID;
}
/** What a student reads of their code. */
function reads( $student ) { return WPCPM_Certificate_Codes::for_enrollment( WPCPM_Enrollments::get( $student ), (int) $GLOBALS['posts'][ $student ]->post_author ); }
/** What a question asks before anything is done, and that nothing was. */
function question( $answer ) { return preg_match( '#^die:<h1>.*?</h1><p>(.*?)</p>#s', $answer, $found ) ? plain( $found[1] ) : $answer; }

echo "\n=== The code: set, replace, remove ===\n";

fresh_site( false );
$id   = example_track();
$card = card( $id );
$form = code_form( $id );
ck( 'with none set, a closed fold offers to set one, in a box that is empty, that the browser does not fill in, and whose words are not checked by a service', array( has( code_fold( $card ), ' open' ), has( plain( code_fold( $card ) ), 'Set the code' ), $form[ TYPED ] ?? null, preg_match( '#<form[^>]* spellcheck="false" autocapitalize="off"[^>]*>.*?<input type="text"[^>]* name="' . TYPED . '"[^>]* autocomplete="off"[^>]* value="">#s', code_fold( $card ) ), array_key_exists( SURE, $form ), has( code_fold( $card ), SURE ) ), array( false, true, '', 1, false, false ) );
ck( 'and nothing is there to remove', array( forms_of( $card, WPCPM_Track_Certificate::ACTION_CODE_REMOVE ), forms_of( $card, WPCPM_Track_Certificate::ACTION_REMOVE ) ), array( array(), array() ) );

$before = WPCPM_Track_Store::revision( $id );
$to     = press( array( TYPED => '  ' . CODE_ONE . ' ' ) + $form );
ck( 'set: it is kept, trimmed and sealed, and the page says that it is not shown again', array( $to, code_of( $id ), said( $to ), WPCPM_Track_Store::revision( $id ) === $before ), array( page( $id ), CODE_ONE, 'The certificate code is set. This page does not show it again.', true ) );
ck( 'and so the form said before it was typed', has( plain( code_fold( card( example_track() ) ) ), 'This page does not show the code again after you save it.' ), true );
ck( 'the page says Set, and nothing of what it is', array( facts( card( $id ) )['Code'], has( open( page( $id ) ), 'EXAMPLE-CODE' ) ), array( 'Set', false ) );
ck( 'the log says that it was set and by whom, and nothing more', log_of( $id ), array( array( 'code_set', 5, array() ) ) );

$card = card( $id );
$form = code_form( $id );
ck( 'then the fold offers to replace it, in an empty box, with a box to tick that says who sees it', array( has( plain( code_fold( $card ) ), 'Replace the code' ), $form[ TYPED ], array_key_exists( SURE, $form ), has( plain( code_fold( $card ) ), 'No student can see the code today.' ) ), array( true, '', false, true ) );

ck( 'the browser itself asks for the box and the tick before it sends the form, so that a typed code is not lost to a refusal', array( preg_match( '#<input[^>]* name="' . TYPED . '"[^>]* required#', code_fold( $card ) ), preg_match( '#<input[^>]* name="' . SURE . '"[^>]* required#', code_fold( $card ) ) ), array( 1, 1 ) );

rule( $id, array( 'Example site' ) );
with_place( $id );
$ana   = student( $id, array(), '', array( 'code_date' => '2026-12-01' ) );
$own   = student( $id, array(), '', array( 'code_date' => '2026-12-01', 'code' => WPCPM_Secret::seal_for_option( 'EXAMPLE-CODE-OWN' ) ) );
$ready = student( $id, array( 'Example site' => 'https://example.org' ) );
ck( 'one student reads it, one reads a code of their own, one has no day yet', array( reads( $ana ), reads( $own ), reads( $ready ) ), array( CODE_ONE, 'EXAMPLE-CODE-OWN', '' ) );
$card = card( $id );
ck( 'the box to tick says how many would see another one', has( plain( code_fold( $card ) ), '1 student can see the code today and would see the new one instead.' ), true );
$zoe = student( $id, array(), '', array( 'code_date' => '2026-12-02' ) );
ck( 'and counts them again on every opening', has( plain( code_fold( card( $id ) ) ), '2 students can see the code today and would see the new one instead.' ), true );

$form = code_form( $id );
$to   = press( array( TYPED => CODE_TWO ) + $form );
$back = open( $to );
$card = element( $back, '<section class="wpcpm-ui-fold-card wpcpm-ui-card" id="wpcpm-track-certificate"' );
ck( 'the box not ticked: nothing is replaced, the page says so at the box, and that the code has to be typed again', array( code_of( $id ), problems( $card ), sentence( said_on( $back ) ), has( code_fold( $card ), ' open' ) ), array( CODE_ONE, array( 'Tick this box to replace the code.' ), 'Nothing was changed: tick the box to replace the code. The site did not keep what you typed, so type the code again.', true ) );
ck( 'and holds nothing of what was typed', array( has( $back, 'EXAMPLE-CODE' ), form_of( $card, WPCPM_Track_Certificate::ACTION_CODE )[ TYPED ] ), array( false, '' ) );
$to = press( array( SURE => '1' ) + $form );
$card = card( $id );
ck( 'an empty box is refused at the box, and is no wish to remove the code', array( code_of( $id ), problems( $card ), has( code_fold( $card ), ' open' ) ), array( CODE_ONE, array( 'Type the code first.' ), true ) );
unset( $form[ TYPED ] );
ck( 'and so is a form without one', array( said( press( array( SURE => '1' ) + $form ) ), code_of( $id ) ), array( 'Nothing was changed: type the code first.', CODE_ONE ) );
$to = press( array( TYPED => CODE_TWO, SURE => '1' ) + $form );
ck( 'ticked and typed: the code is replaced, character for character, and those who saw the old one see the new one', array( code_of( $id ), said( $to ), reads( $ana ), reads( $own ), reads( $ready ) ), array( CODE_TWO, 'The certificate code is replaced. Students who could see the old one see the new one.', CODE_TWO, 'EXAMPLE-CODE-OWN', '' ) );
ck( 'the log says that it was replaced', array_column( log_of( $id ), 0 ), array( 'code_set', 'code_replaced' ) );

$form = forms_of( card( $id ), WPCPM_Track_Certificate::ACTION_CODE_REMOVE )[0] ?? array();
$was  = stored();
ck( 'Remove the code asks first and says how many see it today', array( question( press( $form ) ), stored() === $was ), array( 'Remove the certificate code? 2 students can see it today, and would no longer see it. The site keeps no copy.', true ) );
$to = press( YES + $form );
ck( 'and then takes it away: nobody reads it, their day stays, and a code of their own does too', array( code_of( $id ), said( $to ), reads( $ana ), reads( $own ), WPCPM_Enrollments::get( $ana )['graduation'] ), array( '', 'The certificate code is removed. Students no longer see it.', '', 'EXAMPLE-CODE-OWN', array( 'code_date' => '2026-12-01' ) ) );
$card = card( $id );
ck( 'the page offers to set one again, and says who sees it at once', array( has( plain( code_fold( $card ) ), 'Set the code' ), has( plain( code_fold( $card ) ), '2 students see it as soon as you set it.' ), forms_of( $card, WPCPM_Track_Certificate::ACTION_CODE_REMOVE ) ), array( true, true, array() ) );
press( array( TYPED => CODE_ONE ) + code_form( $id ) );
ck( 'and they do', array( reads( $ana ), reads( $zoe ) ), array( CODE_ONE, CODE_ONE ) );

echo "\n=== Remove the certificate ===\n";

$form = forms_of( card( $id ), WPCPM_Track_Certificate::ACTION_REMOVE )[0] ?? array();
$was  = stored();
ck( 'it asks first, and says that whoever sees the code keeps it', array( question( press( $form ) ), stored() === $was ), array( 'Remove the certificate from this track? No more students get the code after that. 2 students can see it today and keep it.', true ) );
$to = press( YES + $form );
ck( 'and then takes the rule out of both copies, and leaves the code and those who see it', array( rule_of( $id ), said( $to ), code_of( $id ), reads( $ana ), reads( $ready ) ), array( null, 'The certificate is removed: no more students get the code. Students who already see it keep it.', CODE_ONE, CODE_ONE, '' ) );
$logged = array_column( log_of( $id ), 0 );
ck( 'the log says so', end( $logged ), 'certificate_off' );
$history = plain( open( page( $id, 'history' ) ) );
ck( 'and History names each of them in words', array( has( $history, 'Set the certificate code' ), has( $history, 'Replaced the certificate code' ), has( $history, 'Removed the certificate code' ), preg_match( '/Removed the certificate(?! code)/', $history ) ), array( true, true, true, 1 ) );
ck( 'with no rule there is none to remove, and the code can still be removed', array( forms_of( card( $id ), WPCPM_Track_Certificate::ACTION_REMOVE ), count( forms_of( card( $id ), WPCPM_Track_Certificate::ACTION_CODE_REMOVE ) ) ), array( array(), 1 ) );
ck( 'a press on a page that is out of date by then says that there is none', said( press( YES + array( WPCPM_Track_Builder::FIELD_REVISION => WPCPM_Track_Store::revision( $id ), WPCPM_Track_Builder::FIELD_LIVE => WPCPM_Track_Store::live_mark( $id ) ) + $form ) ), 'Nothing was changed: this track gives no certificate.' );

$off = example_track();
rule( $off, array( 'Example site' ) );
WPCPM_Certificate_Codes::set( key_of( $off ), CODE_ONE );
student( $off, array(), '', array( 'code_date' => '2026-12-01' ) );
$card = card( $off );
ck( 'a form with no place for the code shows it to nobody, whoever has a day', array( has( plain( code_fold( $card ) ), 'No student can see the code today.' ), question( press( form_of( $card, WPCPM_Track_Certificate::ACTION_CODE_REMOVE ) ) ), question( press( form_of( $card, WPCPM_Track_Certificate::ACTION_REMOVE ) ) ) ), array( true, 'Remove the certificate code? No student can see it today. The site keeps no copy.', 'Remove the certificate from this track? No more students get the code after that. No student can see it today.' ) );

echo "\n=== The code: who may press, and when ===\n";

$id    = example_track();
$draft = example_track( array(), array(), false );
rule( $id, array( 'Example site' ) );
with_place( $id );
WPCPM_Certificate_Codes::set( key_of( $id ), CODE_ONE );
$page  = card( $id );
$forms = array(
	'Replace the code'       => array( TYPED => CODE_TWO, SURE => '1' ) + form_of( $page, WPCPM_Track_Certificate::ACTION_CODE ),
	'Remove the code'        => YES + form_of( $page, WPCPM_Track_Certificate::ACTION_CODE_REMOVE ),
	'Remove the certificate' => YES + form_of( $page, WPCPM_Track_Certificate::ACTION_REMOVE ),
);
$then  = array( 'Replace the code' => 'Read the page again, then type the code again.', 'Remove the code' => 'Read the page again, then press the button again.', 'Remove the certificate' => 'Read the page again, then press the button again.' );
$rule  = rule_of( $id );
$same  = static function () use ( $id, $rule ) { return array( rule_of( $id ) === $rule, code_of( $id ) ); };
foreach ( $forms as $name => $form ) {
	$was = stored();
	ck( "{$name}: a person without the right gets nothing, nor does a press that was not made on the page", array( press( $form, 9 ), press( array( '_wpnonce' => 'nope' ) + $form ), stored() === $was ), array( 'die:You do not have permission to manage the program.', 'die:The link you followed has expired.', true ) );
	ck( "{$name}: a draft and a track that is not there are refused", array( said( press( array( 'track' => (string) $draft ) + $form ) ), said( press( array( 'track' => '99999' ) + $form ) ) ), array( 'Set the certificate once the track is live.', 'That track does not exist.' ) );

	$GLOBALS['uid'] = 6;
	WPCPM_Track_Store::save( $id, array( 'partners_narrative' => 'By somebody else, before ' . $name ) + WPCPM_Track_Store::get( $id ) );
	$to = press( $form );
	ck( "{$name}: refused on a page drawn before somebody else's change", array( $same(), 1 === preg_match( '/^Nothing was changed: Piotr Example saved this track at .*, after you opened it\. ' . preg_quote( $then[ $name ], '/' ) . '$/', said( $to ) ) ), array( array( true, CODE_ONE ), true ) );

	$form = array( WPCPM_Track_Builder::FIELD_REVISION => WPCPM_Track_Store::revision( $id ) ) + $form;
	if ( 'Remove the certificate' !== $name ) {
		WPCPM_Certificate_Codes::set( key_of( $id ), CODE_ONE );
		ck( "{$name}: refused when the code is another one by now, the same characters or not", array( said( press( $form ) ), $same() ), array( 'Nothing was changed: the code was set, replaced or removed after you opened the page. ' . $then[ $name ], array( true, CODE_ONE ) ) );
		$form = array( WPCPM_Track_Certificate::FIELD_MARK => WPCPM_Certificate_Codes::mark( key_of( $id ) ) ) + $form;
		$GLOBALS['meanwhile_code'] = static function () use ( $id ) { WPCPM_Certificate_Codes::set( key_of( $id ), 'EXAMPLE-CODE-3' ); };
		ck( "{$name}: also in the moment before this press writes", array( said( press( $form ) ), code_of( $id ) ), array( 'Nothing was changed: the code was set, replaced or removed after you opened the page. ' . $then[ $name ], 'EXAMPLE-CODE-3' ) );
		WPCPM_Certificate_Codes::set( key_of( $id ), CODE_ONE );
		$form = array( WPCPM_Track_Certificate::FIELD_MARK => WPCPM_Certificate_Codes::mark( key_of( $id ) ) ) + $form;
		$bare = $form;
		unset( $bare[ WPCPM_Track_Certificate::FIELD_MARK ] );
		ck( "{$name}: a page that does not say which code it was drawn from is refused", array( said( press( $bare ) ), $same() ), array( 'Nothing was changed: the site was updated while the page was open. ' . $then[ $name ], array( true, CODE_ONE ) ) );
		$GLOBALS['opts']['wpcpm_certificate_codes_lock'] = (string) ( time() + 600 );
		ck( "{$name}: refused while another code is being saved", array( said( press( $form ) ), $same() ), array( 'Nothing was changed: somebody else is saving a code right now. ' . $then[ $name ], array( true, CODE_ONE ) ) );
		unset( $GLOBALS['opts']['wpcpm_certificate_codes_lock'] );
	}
	$GLOBALS['opts'][ 'wpcpm_track_turn_' . $id ] = (string) ( time() + 600 );
	ck( "{$name}: refused while somebody else saves the track", array( said( press( $form ) ), $same() ), array( 'Nothing was changed: somebody else is saving this track right now. ' . $then[ $name ], array( true, CODE_ONE ) ) );
	unset( $GLOBALS['opts'][ 'wpcpm_track_turn_' . $id ] );
}
$two = example_track();
$GLOBALS['meanwhile_code'] = static function () use ( $two ) { WPCPM_Certificate_Codes::set( key_of( $two ), CODE_TWO ); };
press( array( TYPED => 'EXAMPLE-CODE-3', SURE => '1' ) + code_form( $id ) );
ck( 'two people at two tracks in the same moment: both codes are kept', array( code_of( $id ), code_of( $two ) ), array( 'EXAMPLE-CODE-3', CODE_TWO ) );
$form = code_form( $id );
$GLOBALS['opts'][ WPCPM_Secret::OPT_KEY . '_kept' ] = $GLOBALS['opts'][ WPCPM_Secret::OPT_KEY ];
$GLOBALS['opts'][ WPCPM_Secret::OPT_KEY ]           = 'not a key';
$to = press( array( TYPED => CODE_ONE, SURE => '1' ) + $form );
$GLOBALS['opts'][ WPCPM_Secret::OPT_KEY ] = $GLOBALS['opts'][ WPCPM_Secret::OPT_KEY . '_kept' ];
unset( $GLOBALS['opts'][ WPCPM_Secret::OPT_KEY . '_kept' ] );
ck( 'a site that cannot seal a code says so in plain words, and keeps the one before', array( said( $to ), code_of( $id ) ), array( 'Nothing was changed: the site could not store the code safely. Ask whoever looks after the site.', 'EXAMPLE-CODE-3' ) );

echo "\n=== A place for the code on the form ===\n";

/** The form with the button that adds the question, array() when it is not drawn. */
function place_form( $id ) { return forms_of( card( $id ), WPCPM_Track_Certificate::ACTION_PLACE )[0] ?? array(); }
/** What the page says when the button cannot add the question: how to add one by hand. */
function by_hand( $name ) { return 'Add one yourself on Questions: choose "Text, one line" and, under "More settings", type "' . $name . '" in "Answers are kept under". Then tick "Filled in by the program: students see it but cannot change it" on its own page.'; }
/** The columns of a track's draft, or of its live copy. */
function columns( $id, $live = false ) { return array_map( 'strval', array_keys( ( $live ? WPCPM_Track_Store::published( $id ) : WPCPM_Track_Store::get( $id ) )['questions'] ) ); }

$id = example_track( array(), array( 'Example talk' => array( 'type' => 'url', 'group' => 'wrapup', 'label' => 'Your last page' ) ) );
ck( 'a track that gives no certificate and holds no code is offered no place for one', place_form( $id ), array() );
rule( $id, array( 'Example site' ) );
$card = card( $id );
ck( 'with a rule and no place, one button adds it, and says where it goes and what is left to do', array( array() !== place_form( $id ), has( $card, 'Add the question to the form' ), has( plain( $card ), 'It goes at the end of Wrap-up. The program fills it in, and institutions do not see it. Students see it once you publish the track.' ) ), array( true, true, true ) );
$bare = example_track();
WPCPM_Certificate_Codes::set( key_of( $bare ), CODE_ONE );
ck( 'and so it is with a code and no rule', array() !== place_form( $bare ), true );

$form = place_form( $id );
$was  = stored();
ck( 'a person without the right adds nothing, nor does a press that was not made on the page', array( press( $form, 9 ), press( array( '_wpnonce' => 'nope' ) + $form ), stored() === $was ), array( 'die:You do not have permission to manage the program.', 'die:The link you followed has expired.', true ) );
$draft = example_track( array(), array(), false );
ck( 'a draft and a track that is not there are refused', array( said( press( array( 'track' => (string) $draft ) + $form ) ), said( press( array( 'track' => '99999' ) + $form ) ) ), array( 'Set the certificate once the track is live.', 'That track does not exist.' ) );
$GLOBALS['opts'][ 'wpcpm_track_turn_' . $id ] = (string) ( time() + 600 );
ck( 'refused while somebody else saves the track', array( said( press( $form ) ), count( columns( $id ) ) ), array( 'Nothing was changed: somebody else is saving this track right now. Read the page again, then press the button again.', 7 ) );
unset( $GLOBALS['opts'][ 'wpcpm_track_turn_' . $id ] );
$GLOBALS['uid'] = 6;
WPCPM_Track_Store::save( $id, array( 'partners_narrative' => 'By somebody else, before the place' ) + WPCPM_Track_Store::get( $id ) );
ck( 'refused on a page drawn before somebody else\'s change, which stays', array( 1 === preg_match( '/^Nothing was changed: Piotr Example saved this track at .*, after you opened it\. Read the page again, then press the button again\.$/', said( press( $form ) ) ), count( columns( $id ) ), WPCPM_Track_Store::get( $id )['partners_narrative'] ), array( true, 7, 'By somebody else, before the place' ) );

$before = WPCPM_Track_Store::get( $id );
$name   = 'Certificate code (' . $before['label'] . ')';
$to     = press( place_form( $id ) );
$after  = WPCPM_Track_Store::get( $id );
ck( 'pressed: the question is the last of Wrap-up, filled in by the program and hidden from institutions', array( columns( $id )[7] ?? '', $after['questions'][ $name ] ?? null ), array( $name, PLACE + array( 'help' => 'The code appears here once you have done everything the certificate asks. You do not type anything here.', 'airtable_type' => 'singleLineText' ) ) );
unset( $after['questions'][ $name ] );
ck( 'nothing else of the draft is changed', $after, $before );
ck( 'the live form is not: the site does not publish by itself, and the page says that it has to be published', array( in_array( $name, columns( $id, true ), true ), said( $to ), facts( card( $id ) )['Where a student sees it'], links_in( card( $id ) )['Publish'] ?? '' ), array( false, 'The question is added to the form. Publish the track to show it to students.', 'To do The question "Certificate code" is saved, but it is not live yet. Go to Publish.', page( $id, 'publish' ) ) );
ck( 'the button is gone, and a second press of it changes nothing', array( place_form( $id ), said( press( array( WPCPM_Track_Builder::FIELD_REVISION => WPCPM_Track_Store::revision( $id ) ) + $form ) ), count( columns( $id ) ) ), array( array(), 'Nothing was changed: the form has a place for the code already.', 8 ) );
ck( 'the definition is one that can be published', WPCPM_Track_Store::check( $id, WPCPM_Track_Store::get( $id ) ), array() );
WPCPM_Track_Store::publish( $id );
another_request();
ck( 'and once it is, the page says where a student sees the code', facts( card( $id ) )['Where a student sees it'], 'On the Report form, in the question "Certificate code".' );

$taken = example_track();
$name  = 'Certificate code (' . WPCPM_Track_Store::get( $taken )['label'] . ')';
$track = WPCPM_Track_Store::get( $taken );
$track['questions'][ $name ] = array( 'read_only' => null ) + PLACE;
unset( $track['questions'][ $name ]['read_only'] );
WPCPM_Track_Store::save( $taken, $track );
rule( $taken, array( 'Example site' ) );
$was = WPCPM_Track_Store::get( $taken );
ck( 'a question of that name that students fill in is left as it is, and the page says what to do', array( said( press( place_form( $taken ) ) ), WPCPM_Track_Store::get( $taken ) === $was ), array( 'The question was not added: the form already has one saved under the name "' . $name . '", which students fill in. Open it on Questions and tick "Filled in by the program: students see it but cannot change it".', true ) );

$other = example_track();
$name  = 'Certificate code (' . WPCPM_Track_Store::get( $other )['label'] . ')';
$track = WPCPM_Track_Store::get( $other );
$kept  = $track;
$track['questions'][ $name ] = array( 'type' => 'url', 'group' => 'wrapup', 'label' => 'A link' );
WPCPM_Track_Store::save( $other, $track );
WPCPM_Track_Store::publish( $other );
WPCPM_Track_Store::save( $other, $kept );
WPCPM_Track_Store::publish( $other );
another_request();
rule( $other, array( 'Example site' ) );
$was = WPCPM_Track_Store::get( $other );
ck( 'a name that keeps students\' answers of another kind is refused too', array( said( press( place_form( $other ) ) ), WPCPM_Track_Store::get( $other ) === $was ), array( 'The question was not added: students\' answers to an earlier question of this track are kept under the name "' . $name . '". ' . by_hand( $name . ' 2' ), true ) );

$wrong = example_track();
$name  = 'Certificate code (' . WPCPM_Track_Store::get( $wrong )['label'] . ')';
$track = WPCPM_Track_Store::get( $wrong );
$track['questions'][ $name ]        = array( 'type' => 'checkbox' ) + PLACE;
$track['questions'][ $name . ' 2' ] = array( 'type' => 'textarea' ) + PLACE;
WPCPM_Track_Store::save( $wrong, $track );
rule( $wrong, array( 'Example site' ) );
$was = WPCPM_Track_Store::get( $wrong );
ck( 'a question of that name and another kind is left as it is, and the page says how to add one by hand, under a name that is free', array( said( press( place_form( $wrong ) ) ), WPCPM_Track_Store::get( $wrong ) === $was ), array( 'The question was not added: the form already has one saved under the name "' . $name . '". Its answer is not one line of text, so it cannot show the code. ' . by_hand( $name . ' 3' ), true ) );
$form = form_of( open( page( $wrong, 'questions' ) . '&wpcpm_group=wrapup' ), WPCPM_Track_Editor::ACTION_ADD );
press( array( 'wpcpm_label' => 'Your code', 'wpcpm_type' => 'text', 'wpcpm_column' => $name . ' 3' ) + $form );
press( array( 'wpcpm_read_only' => '1' ) + form_of( open( page( $wrong ) . '&wpcpm_question=' . rawurlencode( $name . ' 3' ) ), WPCPM_Track_Editor::ACTION_SAVE ) );
ck( 'and whoever does that has a place for the code', facts( card( $wrong ) )['Where a student sees it'], 'To do The question "Your code" is saved, but it is not live yet. Go to Publish.' );

$broken = example_track();
rule( $broken, array( 'Example site' ) );
$track = WPCPM_Track_Store::get( $broken );
$track['questions']['Example half-written'] = array( 'type' => 'select', 'group' => 'project', 'label' => 'Half-written' );
WPCPM_Track_Store::save( $broken, $track );
$was = WPCPM_Track_Store::get( $broken );
$to  = press( place_form( $broken ) );
ck( 'a draft with something else to fix is refused, by the name of what it is', array( 0 === strpos( said( $to ), 'The question was not added, because something else in the track has to be fixed first. Example half-written: ' ), WPCPM_Track_Store::get( $broken ) === $was ), array( true, true ) );

echo "\n=== Students who had done it before ===\n";

/** The form with the button that shows them the code, array() when it is not drawn. */
function show_form( $id ) { return forms_of( card( $id ), WPCPM_Track_Certificate::ACTION_SHOW )[0] ?? array(); }

$id = example_track();
$done = array( student( $id, array( 'Example site' => 'https://example.org/1' ) ), student( $id, array( 'Example site' => 'https://example.org/2' ), '', array( 'date' => '2026-06-30' ) ) );
$not  = student( $id );
$GLOBALS['pmeta'][ $done[0] ]['name'] = 'Ada Example & Co';
$else = example_track();
rule( $else, array( 'Example site' ) );
student( $else, array( 'Example site' => 'https://example.org/3' ) );
ck( 'a track with no rule says nothing of students who have done it', array( has( plain( card( $id ) ), 'done what the certificate asks' ), show_form( $id ) ), array( false, array() ) );
$was = stored();
rule( $id, array( 'Example site' ) );
ck( 'saving a rule shows the code to nobody by itself', array( WPCPM_Enrollments::get( $done[0] )['graduation'], WPCPM_Enrollments::get( $done[1] )['graduation'] ), array( array(), array( 'date' => '2026-06-30' ) ) );
ck( 'the page says how many have done it already, and what is still missing before they can be shown the code', array( has( plain( card( $id ) ), '2 students have done what the certificate asks and do not see the code yet. You can show it to them here once the code is set and the form has a place for it.' ), show_form( $id ) ), array( true, array() ) );
WPCPM_Certificate_Codes::set( key_of( $id ), CODE_ONE );
ck( 'with the code set and no place on the form there is no button yet', show_form( $id ), array() );
with_place( $id );
$card = card( $id );
$form = show_form( $id );
ck( 'with all three in place one button offers it', array( has( plain( $card ), '2 students have done what the certificate asks and do not see the code yet.' ), has( plain( $card ), 'You can show it to them here once' ), has( $card, 'Show them the code' ), array() !== $form ), array( true, false, true, true ) );

$to_them = static function ( $student ) { return DASH . '?wpcpm_view=students&wpcpm_enrollment=' . WPCPM_Enrollments::get( $student )['key']; };
$who     = static function ( $id ) { return array_filter( links_in( card( $id ) ), static function ( $to ) { return has( $to, 'wpcpm_enrollment=' ); } ); };
ck( 'the page names them, each with a link to the student\'s own page; one with no name goes by the key of the record', array( has( str_replace( ' ,', ',', plain( $card ) ), 'and do not see the code yet. Who they are: Ada Example & Co, ' . WPCPM_Enrollments::get( $done[1] )['key'] . ' ' ), $who( $id ) ), array( true, array( 'Ada Example & Co' => $to_them( $done[0] ), WPCPM_Enrollments::get( $done[1] )['key'] => $to_them( $done[1] ) ) ) );
$many = example_track();
for ( $i = 1; $i <= 13; ++$i ) { $GLOBALS['pmeta'][ student( $many, array( 'Example site' => 'https://example.org/m' ) ) ]['name'] = 'Student ' . $i . ' Example'; }
rule( $many, array( 'Example site' ) );
ck( 'of many it names ten and says how many more, before the code is set too', array( count( $who( $many ) ), has( plain( card( $many ) ), 'Student 10 Example and 3 more' ), has( card( $many ), 'Student 11 Example' ) ), array( 10, true, false ) );

$was = stored();
ck( 'a person without the right shows it to nobody, nor does a press that was not made on the page', array( press( YES + $form, 9 ), press( array( '_wpnonce' => 'nope' ) + YES + $form ), stored() === $was ), array( 'die:You do not have permission to manage the program.', 'die:The link you followed has expired.', true ) );
ck( 'it asks first, with the number, and does nothing by that', array( question( press( $form ) ), stored() === $was ), array( 'Show the certificate code to 2 students now? They have done what the certificate asks. Each of them keeps it.', true ) );
$draft = example_track( array(), array(), false );
ck( 'a draft and a track that is not there are refused', array( said( press( array( 'track' => (string) $draft ) + YES + $form ) ), said( press( array( 'track' => '99999' ) + YES + $form ) ) ), array( 'Set the certificate once the track is live.', 'That track does not exist.' ) );
$GLOBALS['opts'][ 'wpcpm_track_turn_' . $id ] = (string) ( time() + 600 );
ck( 'refused while somebody else saves the track', array( said( press( YES + $form ) ), reads( $done[0] ) ), array( 'Nothing was changed: somebody else is saving this track right now. Read the page again, then press the button again.', '' ) );
unset( $GLOBALS['opts'][ 'wpcpm_track_turn_' . $id ] );
ck( 'the sentence stands above the button, so that "them" has somebody to point at', strpos( $card, '2 students have done what the certificate asks' ) < strpos( $card, '>Show them the code<' ), true );
ck( 'refused on a page drawn from another code', array( said( press( array( WPCPM_Track_Certificate::FIELD_MARK => 'an older one' ) + YES + $form ) ), reads( $done[0] ) ), array( 'Nothing was changed: the code was set, replaced or removed after you opened the page. Read the page again, then press the button again.', '' ) );
$GLOBALS['uid'] = 6;
WPCPM_Track_Store::save( $id, array( 'partners_narrative' => 'By somebody else, before the students' ) + WPCPM_Track_Store::get( $id ) );
ck( 'refused on a page drawn before somebody else\'s change', array( 1 === preg_match( '/^Nothing was changed: Piotr Example saved this track at .*, after you opened it\. Read the page again, then press the button again\.$/', said( press( YES + $form ) ) ), reads( $done[0] ) ), array( true, '' ) );

$form              = show_form( $id );
$GLOBALS['locked'] = array( $done[1] );
$GLOBALS['student_history'] = array();
$to                = press( YES + $form );
ck( 'pressed: one is shown the code; the other, whose record somebody else is saving, is not, and the page says so', array( said( $to ), reads( $done[0] ), reads( $done[1] ), reads( $not ) ), array( '1 student sees the code now. The record of 1 more could not be saved: press the button again.', CODE_ONE, '', '' ) );
$GLOBALS['locked'] = array();
ck( 'the page counts the one who is left', has( plain( card( $id ) ), '1 student has done what the certificate asks and does not see the code yet.' ), true );
$to = press( YES + show_form( $id ) );
ck( 'pressed again it does the rest, beside what the record held', array( said( $to ), reads( $done[1] ), WPCPM_Enrollments::get( $done[1] )['graduation'] ), array( '1 student sees the code now.', CODE_ONE, array( 'date' => '2026-06-30', 'code_date' => gmdate( 'Y-m-d' ), 'track' => key_of( $id ) ) ) );
ck( 'each student\'s own history says who did it', $GLOBALS['student_history'], array( array( $done[0], 'graduation', 5, 'manager' ), array( $done[1], 'graduation', 5, 'manager' ) ) );
ck( 'the button is gone, and a press of it then changes nothing', array( show_form( $id ), said( press( array( WPCPM_Track_Builder::FIELD_REVISION => WPCPM_Track_Store::revision( $id ) ) + YES + $form ) ) ), array( array(), 'Nothing was changed: no student is waiting for the code.' ) );
ck( 'the track\'s log says that it was done, twice, and to nobody by name', array_slice( log_of( $id ), -2 ), array( array( 'code_shown', 5, array() ), array( 'code_shown', 5, array() ) ) );
ck( 'and History says it in words', has( plain( open( page( $id, 'history' ) ) ), 'Showed the code to students who had done what the certificate asks' ), true );
ck( 'the student of another track waits as before', count( WPCPM_Certificate_Codes::waiting( key_of( $else ) ) ), 1 );

$late              = student( $id, array( 'Example site' => 'https://example.org/4' ) );
$form              = show_form( $id );
$GLOBALS['locked'] = array( $late );
ck( 'when none could be saved it is no success', array( said( press( YES + $form ) ), reads( $late ) ), array( 'Nothing was changed: the record of 1 student could not be saved. Press the button again.', '' ) );
$GLOBALS['locked'] = array();

echo "\n=== A page opened before the track was published ===\n";

// The saved draft has a place for the code and the live form has none: published, the students with a day see the code.
$id = example_track();
rule( $id, array( 'Example site' ) );
WPCPM_Certificate_Codes::set( key_of( $id ), CODE_ONE );
student( $id, array(), '', array( 'code_date' => '2026-12-01' ) );
with_place( $id, false );
$page  = card( $id );
$typed = array( HOURS => '90' ) + asked( $id, array( 'Example course' ) );
$old   = array(
	'Save what a student has to do' => $typed + rule_form( $id ),
	'Replace the code'              => array( TYPED => CODE_TWO, SURE => '1' ) + code_form( $id ),
	'Remove the code'               => YES + form_of( $page, WPCPM_Track_Certificate::ACTION_CODE_REMOVE ),
	'Remove the certificate'        => YES + form_of( $page, WPCPM_Track_Certificate::ACTION_REMOVE ),
);
$then = array( 'Save what a student has to do' => 'Your choices are still in the form: check them and save again.', 'Replace the code' => 'Read the page again, then type the code again.' );
$press_again = 'Read the page again, then press the button again.';
$published   = 'Nothing was changed: the track was published, or taken off the live site, after you opened the page. ';
$revision    = WPCPM_Track_Store::revision( $id );
ck( 'the page says that no student sees the code', question( press( array_diff_key( $old['Remove the code'], YES ) ) ), 'Remove the certificate code? No student can see it today. The site keeps no copy.' );
WPCPM_Track_Store::publish( $id );
another_request();
$held = array( rule_of( $id ), code_of( $id ) );
ck( 'a publish leaves the draft\'s own mark as it was, and a student sees the code', array( WPCPM_Track_Store::revision( $id ) === $revision, WPCPM_Track_Certificate::seen_by( WPCPM_Track_Certificate::of( $id ) ) ), array( true, 1 ) );
foreach ( $old as $name => $form ) {
	ck( "{$name}: refused on the page from before, and says why", array( said( press( $form ) ), array( rule_of( $id ), code_of( $id ) ) === $held ), array( $published . ( $then[ $name ] ?? $press_again ), true ) );
}
press( $old['Save what a student has to do'] );
$card = card( $id );
ck( 'what was chosen is still in the form', array( form_of( $card, WPCPM_Track_Certificate::ACTION_RULE )[ HOURS ], offered( $card )['Onboarding: Your first steps'] ), array( '90', array( 'Your website' => false, 'The example course' => true ) ) );
press( $old['Replace the code'] );
$card = card( $id );
ck( 'and the code is not', array( form_of( $card, WPCPM_Track_Certificate::ACTION_CODE )[ TYPED ] ?? '', has( $card, CODE_TWO ) ), array( '', false ) );
ck( 'the page as it is now asks with the number', question( press( form_of( card( $id ), WPCPM_Track_Certificate::ACTION_CODE_REMOVE ) ) ), 'Remove the certificate code? 1 student can see it today, and would no longer see it. The site keeps no copy.' );

student( $id, array( 'Example site' => 'https://example.org' ) );
$show = YES + show_form( $id );
WPCPM_Track_Store::unpublish( $id );
WPCPM_Track_Store::publish( $id );
another_request();
ck( 'Show them the code: refused once the track was taken off the live site and published again', said( press( $show ) ), $published . $press_again );
$bare = YES + show_form( $id );
unset( $bare[ WPCPM_Track_Builder::FIELD_LIVE ] );
ck( 'a form that does not say what was live is refused too', said( press( $bare ) ), 'Nothing was changed: the site was updated while the page was open. ' . $press_again );
$show                 = YES + show_form( $id );
$GLOBALS['meanwhile'] = static function () use ( $id ) { WPCPM_Track_Store::unpublish( $id ); WPCPM_Track_Store::publish( $id ); };
ck( 'also when that happens in the moment before this press writes', array( said( press( $show ) ), has( card( $id ), 'Show them the code' ) ), array( $published . $press_again, true ) );

$lone = example_track();
rule( $lone, array( 'Example site' ) );
$add = place_form( $lone );
$all = WPCPM_Track_Store::get( $lone );
WPCPM_Track_Store::unpublish( $lone );
WPCPM_Track_Store::publish( $lone );
another_request();
ck( 'Add the question to the form: refused the same way', array( said( press( $add ) ), WPCPM_Track_Store::get( $lone ) === $all ), array( $published . $press_again, true ) );
$old      = array( HOURS => '90' ) + rule_form( $lone );
$by_piotr = press( array( HOURS => '80' ) + form_of( card( $lone, 6 ), WPCPM_Track_Certificate::ACTION_RULE ), 6 );
ck( 'a rule somebody else saved in the meantime is still said as a save, with who', array( $by_piotr, rule_of( $lone )['hours'], 1 === preg_match( '/^Nothing was changed: Piotr Example saved this track at .*, after you opened it\\. Your choices are still in the form: check them and save again\\.$/', said( press( $old ) ) ) ), array( page( $lone ), 80, true ) );

echo "\n=== Every press of the part, and a person without the right ===\n";

$id = example_track();
rule( $id, array( 'Example site' ) );
WPCPM_Certificate_Codes::set( key_of( $id ), CODE_ONE );
with_place( $id );
student( $id, array( 'Example site' => 'https://example.org' ) );
$presses = array_values( preg_grep( '/^admin_post_(nopriv_)?wpcpm_track_certificate/', array_keys( $GLOBALS['hooks'] ) ) );
$fields  = array( 'track' => (string) $id, WPCPM_Track_Builder::FIELD_REVISION => WPCPM_Track_Store::revision( $id ), WPCPM_Track_Builder::FIELD_LIVE => WPCPM_Track_Store::live_mark( $id ), WPCPM_Track_Certificate::FIELD_MARK => WPCPM_Certificate_Codes::mark( key_of( $id ) ), TYPED => CODE_TWO, SURE => '1', HOURS => '100' ) + YES;
$was     = array( stored(), $GLOBALS['student_history'] ?? array(), $GLOBALS['umeta'] );
$answers = array();
foreach ( $presses as $one ) {
	$action             = substr( $one, strlen( 'admin_post_' ) );
	$answers[ $action ] = press( array( 'action' => $action, '_wpnonce' => wp_create_nonce( $action ) ) + $fields, 9 );
}
ck( 'the part has six presses, none of them for somebody who is not signed in', $presses, array_map( static function ( $action ) { return 'admin_post_' . $action; }, array( WPCPM_Track_Certificate::ACTION_RULE, WPCPM_Track_Certificate::ACTION_REMOVE, WPCPM_Track_Certificate::ACTION_CODE, WPCPM_Track_Certificate::ACTION_CODE_REMOVE, WPCPM_Track_Certificate::ACTION_PLACE, WPCPM_Track_Certificate::ACTION_SHOW ) ) );
ck( 'with a nonce of their own, a person without the right gets the same refusal from each', array_unique( array_values( $answers ) ), array( 'die:You do not have permission to manage the program.' ) );
ck( 'and nothing is written: no option, no post, no student\'s record and no message', array( stored(), $GLOBALS['student_history'] ?? array(), $GLOBALS['umeta'] ) === $was, true );
ck( 'nor do they see the part of the page', has( open( page( $id ), 9 ), 'wpcpm-track-certificate' ), false );

echo "\n=== The code is left nowhere but in its seal ===\n";

/** A code in every shape something could leave it in: as typed, for a page, an address or a script, turned into other characters, or as its fingerprint. */
function shapes( $code ) {
	$shapes = array( 'as typed' => $code, 'its start' => substr( $code, 0, 9 ), 'its end' => substr( $code, -9 ), 'small letters' => strtolower( $code ), 'for a page' => esc_html( $code ), 'for an attribute' => esc_attr( $code ), 'for an address' => rawurlencode( $code ), 'for an address, spaces as +' => urlencode( $code ), 'for a script' => trim( json_encode( $code ), '"' ), 'slashed' => addslashes( $code ), 'backwards' => strrev( $code ), 'in hexadecimal' => bin2hex( $code ) );
	foreach ( array( 0, 1, 2 ) as $before ) {
		// What stands before it moves the letters base64 makes of it, and the first and last of them hold a neighbor's bits.
		$shapes[ 'in base64, ' . $before . ' after' ] = substr( rtrim( base64_encode( str_repeat( ' ', $before ) . $code ), '=' ), $before > 0 ? 4 : 0, 8 );
	}
	foreach ( array( 'md5', 'sha1', 'sha256', 'crc32b' ) as $kind ) { $shapes[ $kind ] = hash( $kind, $code ); }
	return $shapes;
}
/** Which shapes of which codes some text holds. */
function found_in( $text, array $codes ) {
	$found = array();
	foreach ( $codes as $code ) {
		foreach ( shapes( $code ) as $name => $shape ) { if ( false !== stripos( $text, $shape ) ) { $found[] = $code . ' ' . $name; } }
	}
	return $found;
}
/** Everything a press can leave behind: what it answered, what the site keeps, the pages drawn after it, and the error log. */
function left_behind( $answer, $id, $log ) {
	$places = array( 'the answer' => $answer );
	foreach ( array( 'opts' => 'the options', 'transients' => 'the transients', 'posts' => 'the posts', 'pmeta' => 'the post meta', 'umeta' => 'the message kept for the page', 'mails' => 'the emails', 'student_history' => 'the students\' history', 'enqueued' => 'the scripts', 'cached' => 'the object cache' ) as $kept => $name ) { $places[ $name ] = serialize( $GLOBALS[ $kept ] ?? array() ); }
	foreach ( array( 'the page' => page( $id ), 'the page, opened again' => page( $id ), 'History' => page( $id, 'history' ), 'Publish' => page( $id, 'publish' ), 'Questions' => page( $id, 'questions' ), 'Preview' => page( $id, 'preview' ), 'Details' => page( $id, 'details' ), 'the list of tracks' => DASH . '?wpcpm_view=tracks' ) as $name => $address ) { $places[ $name ] = open( $address ); }
	$places['the options after']  = serialize( $GLOBALS['opts'] );
	$places['the message after']  = serialize( $GLOBALS['umeta'] );
	$places['the error log']      = (string) file_get_contents( $log );
	return $places;
}
/** The places that hold a code, by name. */
function holding( array $places, array $codes ) { return array_filter( array_map( static function ( $text ) use ( $codes ) { return found_in( $text, $codes ); }, $places ) ); }

$log  = wpcpm_test_temp_dir() . 'errors.log';
$kept = array( ini_set( 'error_log', $log ), ini_set( 'log_errors', '1' ), ini_set( 'zend.exception_ignore_args', '0' ), ini_set( 'zend.exception_string_param_max_len', '1000' ) );
file_put_contents( $log, '' );
fresh_site( false );
$id = example_track();
rule( $id, array( 'Example site' ), 120 );
with_place( $id );
$ana   = student( $id, array(), '', array( 'code_date' => '2026-12-01' ) );
student( $id, array( 'Example site' => 'https://example.org' ), '130' );
$codes = array( CODE_ONE, CODE_TWO, 'EXAMPLE-CODE-3' );
$sure  = array( SURE => '1' );

// The search itself, first: each shape is found where it is planted.
$missed = array();
foreach ( $codes as $code ) { foreach ( shapes( $code ) as $name => $shape ) { if ( array() === found_in( 'before ' . $shape . ' after', array( $code ) ) ) { $missed[] = $name; } } }
ck( 'the search finds a code planted in any of its shapes, inside base64 of a longer text too', array( $missed, array() !== found_in( base64_encode( 'x' . CODE_ONE . 'y' ), array( CODE_ONE ) ), array() !== found_in( base64_encode( 'xy' . CODE_ONE ), array( CODE_ONE ) ), array_keys( holding( array( 'here' => esc_html( CODE_TWO ), 'there' => 'nothing' ), $codes ) ) ), array( array(), true, true, array( 'here' ) ) );

$presses = array(
	'set'                                => static function () use ( $id ) { return press( array( TYPED => CODE_ONE ) + code_form( $id ) ); },
	'refused, the box not ticked'        => static function () use ( $id ) { return press( array( TYPED => CODE_TWO ) + code_form( $id ) ); },
	'refused, drawn before a change'     => static function () use ( $id, $sure ) { return press( array( TYPED => CODE_TWO, WPCPM_Track_Builder::FIELD_REVISION => 'an older one' ) + $sure + code_form( $id ) ); },
	'refused, published since'           => static function () use ( $id, $sure ) { return press( array( TYPED => CODE_TWO, WPCPM_Track_Builder::FIELD_LIVE => 'an older one' ) + $sure + code_form( $id ) ); },
	'refused, another code by now'       => static function () use ( $id, $sure ) { return press( array( TYPED => CODE_TWO, WPCPM_Track_Certificate::FIELD_MARK => 'an older one' ) + $sure + code_form( $id ) ); },
	'refused, an older page'             => static function () use ( $id, $sure ) { return press( array_diff_key( array( TYPED => CODE_TWO ) + $sure + code_form( $id ), array( WPCPM_Track_Certificate::FIELD_MARK => 1 ) ) ); },
	'refused, a person without the right' => static function () use ( $id, $sure ) { return press( array( TYPED => CODE_TWO ) + $sure + code_form( $id ), 9 ); },
	'refused, not made on the page'      => static function () use ( $id, $sure ) { return press( array( TYPED => CODE_TWO, '_wpnonce' => 'nope' ) + $sure + code_form( $id ) ); },
	'refused, no such track'             => static function () use ( $id, $sure ) { return press( array( TYPED => CODE_TWO, 'track' => '99999' ) + $sure + code_form( $id ) ); },
	'refused, the turn is taken'         => static function () use ( $id, $sure ) {
		$form = array( TYPED => CODE_TWO ) + $sure + code_form( $id );
		$GLOBALS['opts'][ 'wpcpm_track_turn_' . $id ] = (string) ( time() + 600 );
		$answer = press( $form );
		unset( $GLOBALS['opts'][ 'wpcpm_track_turn_' . $id ] );
		return $answer;
	},
	'refused, it could not be sealed'    => static function () use ( $id, $sure ) {
		$form = array( TYPED => CODE_TWO ) + $sure + code_form( $id );
		$key  = $GLOBALS['opts'][ WPCPM_Secret::OPT_KEY ];
		$GLOBALS['opts'][ WPCPM_Secret::OPT_KEY ] = 'not a key';
		$answer = press( $form );
		$GLOBALS['opts'][ WPCPM_Secret::OPT_KEY ] = $key;
		return $answer;
	},
	'a fault in the middle, logged with every call\'s arguments' => static function () use ( $id, $sure ) {
		$form = array( TYPED => CODE_TWO ) + $sure + code_form( $id );
		$GLOBALS['meanwhile_code'] = static function () { throw new RuntimeException( 'the database went away' ); };
		try { press( $form ); } catch ( RuntimeException $fault ) { error_log( (string) $fault ); return 'it stopped: ' . $fault; }
		return 'nothing stopped it';
	},
	'students shown the code'            => static function () use ( $id ) { return press( YES + form_of( card( $id ), WPCPM_Track_Certificate::ACTION_SHOW ) ); },
	'replaced'                           => static function () use ( $id, $sure ) { return press( array( TYPED => CODE_TWO ) + $sure + code_form( $id ) ); },
	'replaced again'                     => static function () use ( $id, $sure ) { return press( array( TYPED => 'EXAMPLE-CODE-3' ) + $sure + code_form( $id ) ); },
	'Remove the code, asked, with a code in the request' => static function () use ( $id ) { return press( array( TYPED => 'EXAMPLE-CODE-3' ) + form_of( card( $id ), WPCPM_Track_Certificate::ACTION_CODE_REMOVE ) ); },
	'removed'                            => static function () use ( $id ) { return press( YES + form_of( card( $id ), WPCPM_Track_Certificate::ACTION_CODE_REMOVE ) ); },
);
$sealed = array();
foreach ( $presses as $name => $press ) {
	$answer          = $press();
	$sealed[ $name ] = array( code_of( $id ), reads( $ana ) );
	ck( "{$name}: no code in the answer, the site's tables, the pages or the error log", holding( left_behind( $answer, $id, $log ), $codes ), array() );
}
ck( 'while the seal held each in turn, and the student who has it read it', array_values( array_unique( $sealed, SORT_REGULAR ) ), array( array( CODE_ONE, CODE_ONE ), array( CODE_TWO, CODE_TWO ), array( 'EXAMPLE-CODE-3', 'EXAMPLE-CODE-3' ), array( '', '' ) ) );
ck( 'and the error log was open: it holds the fault that was logged, with the track\'s key among the arguments', array( has( (string) file_get_contents( $log ), 'the database went away' ), has( (string) file_get_contents( $log ), "'" . key_of( $id ) . "'" ) ), array( true, true ) );
ini_set( 'error_log', (string) $kept[0] );
ini_set( 'log_errors', (string) $kept[1] );
ini_set( 'zend.exception_ignore_args', (string) $kept[2] );
ini_set( 'zend.exception_string_param_max_len', (string) $kept[3] );

echo "\n=== Publish says the same of the certificate as the track's own page ===\n";

/** The certificate's row of the card What this track still needs: its state, and what is said, with its link. */
function row_on_publish( $id ) {
	$needs = element( open( page( $id, 'publish' ) ), '<section class="wpcpm-ui-card" id="wpcpm-track-needs"' ) ?: open( page( $id, 'publish' ) );
	foreach ( explode( '<li class="wpcpm-ui-list__row', $needs ) as $row ) {
		if ( preg_match( '/^Certificate (Done|To do|Optional) (.*)$/', plain( '<li class="' . explode( '</li>', $row )[0] ), $said ) ) { return array( $said[1], $said[2] ); }
	}
	return array();
}
// The store refuses a rule that asks for nothing, so this one is written past it, as a damaged copy would be.
$empty_rule = example_track();
rule( $empty_rule, array(), 40 );
WPCPM_Certificate_Codes::set( key_of( $empty_rule ), CODE_ONE );
with_place( $empty_rule );
$bent = array( 'certificate' => array() ) + WPCPM_Track_Store::get( $empty_rule );
unset( $bent['questions'][ column( $empty_rule, 'Example site' ) ]['required'] );
foreach ( array( WPCPM_Track_Store::META_DEFINITION, WPCPM_Track_Store::META_PUBLISHED ) as $copy ) { update_post_meta( $empty_rule, $copy, wp_slash( WPCPM_Track_Definition::encode( $bent ) ) ); }
another_request();
$rows = array(
	'a draft'                                   => array( example_track( array(), array(), false ), 'Optional', array( 'Set the certificate once the track is live.' ), '' ),
	'no certificate'                            => array( example_track(), 'Optional', array( 'This track gives no certificate.' ), 'Set the certificate' ),
	'a rule'                                    => array( example_track(), 'To do', array( 'The code is not set.', 'The form has no place for the code yet.' ), 'Set the certificate' ),
	'a code'                                    => array( example_track(), 'To do', array( 'The code is kept, but no more students get it until you choose what they have to do.', 'The form has no place for the code yet.' ), 'Set the certificate' ),
	'a rule and a code'                         => array( example_track(), 'To do', array( 'The form has no place for the code yet.' ), 'Set the certificate' ),
	'a rule and a place'                        => array( example_track(), 'To do', array( 'The code is not set.' ), 'Set the certificate' ),
	'a rule, and a place that is not live'      => array( example_track(), 'To do', array( 'The code is not set.', 'The question "Certificate code" is saved, but it is not live yet.' ), 'Set the certificate' ),
	'all but a live place'                      => array( example_track(), 'To do', array( 'The question "Certificate code" is saved, but it is not live yet.' ), 'Publish the changes' ),
	'all three'                                 => array( example_track(), 'Done', array( 'Set.' ), '' ),
	'all three, and a draft that lost the place' => array( example_track(), 'To do', array( LOST ), 'Set the certificate' ),
	'a rule and a place, and a draft that lost it' => array( example_track(), 'To do', array( 'The code is not set.', LOST ), 'Set the certificate' ),
	'no certificate, and a draft that lost a place' => array( example_track(), 'Optional', array( 'This track gives no certificate.' ), 'Set the certificate' ),
	'a code and a place, and a rule that asks for nothing' => array( $empty_rule, 'To do', array( 'Nothing is chosen, so no student gets the code.' ), 'Set the certificate' ),
);
foreach ( array( 'a rule', 'a rule and a code', 'a rule and a place', 'a rule, and a place that is not live', 'all but a live place', 'all three', 'all three, and a draft that lost the place', 'a rule and a place, and a draft that lost it' ) as $name ) { rule( $rows[ $name ][0], array( 'Example site' ) ); }
foreach ( array( 'a code', 'a rule and a code', 'all but a live place', 'all three', 'all three, and a draft that lost the place' ) as $name ) { WPCPM_Certificate_Codes::set( key_of( $rows[ $name ][0] ), CODE_ONE ); }
foreach ( array( 'a rule and a place' => true, 'all three' => true, 'a rule, and a place that is not live' => false, 'all but a live place' => false ) as $name => $live ) { with_place( $rows[ $name ][0], $live ); }
foreach ( array( 'all three, and a draft that lost the place', 'a rule and a place, and a draft that lost it', 'no certificate, and a draft that lost a place' ) as $name ) { with_place( $rows[ $name ][0] ); lose_place( $rows[ $name ][0] ); }
foreach ( $rows as $name => list( $id, $state, $says, $link ) ) {
	$own = plain( card( $id ) );
	ck( "{$name}: Publish says {$state}, and why", row_on_publish( $id ), array( $state, trim( implode( ' ', $says ) . ' ' . $link ) ) );
	ck( "{$name}: the track's own page says each of these too", array_values( array_filter( $says, static function ( $one ) use ( $own ) { return ! has( $own, array( 'Set.' => 'Code Set', 'The code is not set.' => 'Code Not set' )[ $one ] ?? $one ); } ) ), array() );
}
ck( 'and Publish holds no code and none of the commands', array_values( array_filter( array_column( $rows, 0 ), static function ( $id ) { $html = open( page( $id, 'publish' ) ); return has( $html, CODE_ONE ) || has( $html, 'wp wpcredits' ); } ) ), array() );

echo "\n=== The way to the guide ===\n";

ck( 'a draft has no link to the guide: it has nothing to do yet', guide_links( card( $rows['a draft'][0] ) ), array() );
ck( 'until the certificate is whole the link leads to how to set one', array_map( static function ( $name ) use ( $rows ) { return guide_links( card( $rows[ $name ][0] ) ); }, array( 'no certificate', 'a rule', 'a code', 'all but a live place' ) ), array_fill( 0, 4, array( 'track-certificate' ) ) );
ck( 'and then to how to change or remove it', guide_links( card( $rows['all three'][0] ) ), array( 'track-certificate-change' ) );
student( $rows['all three'][0], array( 'Example site' => 'https://example.org' ) );
$waits = 'student has done what the certificate asks and does not see the code yet.';
ck( 'while a student waits Publish says so, in the words of the track\'s own page, and leads there', array( row_on_publish( $rows['all three'][0] ), has( plain( card( $rows['all three'][0] ) ), '1 ' . $waits ), has( open( page( $rows['all three'][0], 'publish' ) ), esc_url( page( $rows['all three'][0] ) ) . '#wpcpm-track-certificate">Show them the code</a>' ) ), array( array( 'To do', '1 ' . $waits . ' Show them the code' ), true, true ) );
student( $rows['a rule and a code'][0], array( 'Example site' => 'https://example.org' ) );
ck( 'what is not set yet comes first: then Publish says that alone', row_on_publish( $rows['a rule and a code'][0] ), array( 'To do', 'The form has no place for the code yet. Set the certificate' ) );
ck( 'but while a student waits for the code, to the task whose last step shows it to them', array( has( card( $rows['all three'][0] ), 'Show them the code' ), guide_links( card( $rows['all three'][0] ) ) ), array( true, array( 'track-certificate' ) ) );

echo "\n=== Who is left out: nobody reads a code there ===\n";

$id   = $rows['all three'][0];
$left = array();
foreach ( array( 'dropped_out', 'not_moving_forward', 'failed' ) as $state ) {
	$left[ $state ] = student( $id, array( 'Example site' => 'https://example.org' ) );
	$GLOBALS['pmeta'][ $left[ $state ] ][ WPCPM_Enrollments::META_STATE ] = $state;
}
$left['no account'] = student( $id, array( 'Example site' => 'https://example.org' ), '', array(), 0 );
$left['erased']     = student( $id, array( 'Example site' => 'https://example.org' ) );
$GLOBALS['erased']  = array( $left['erased'] );
ck( 'the number is of those who can read it', array( has( plain( card( $id ) ), '1 student has done what the certificate asks and does not see the code yet.' ), question( press( show_form( $id ) ) ) ), array( true, 'Show the certificate code to 1 student now? They have done what the certificate asks, and they keep it.' ) );
$to = press( YES + show_form( $id ) );
ck( 'and the press records a day for none of the others', array( said( $to ), array_filter( $left, static function ( $student ) { return array() !== WPCPM_Enrollments::get( $student )['graduation']; } ), has( card( $id ), 'Show them the code' ) ), array( '1 student sees the code now.', array(), false ) );
ck( 'then nobody waits, and Publish says Done again', row_on_publish( $id ), array( 'Done', 'Set.' ) );
$GLOBALS['erased'] = array();

echo "\n=== A draft that lost the place, while the live form still has it ===\n";

$id   = $rows['all three, and a draft that lost the place'][0];
$card = card( $id );
$done = student( $id, array( 'Example site' => 'https://example.org' ) );
ck( 'it is to do, the button is there to press, and the link leads to how to set one', array( facts( $card )['Where a student sees it'], tone( $card, 'To do' ), array() !== place_form( $id ), guide_links( $card ) ), array( 'To do ' . LOST, 'amber', true, array( 'track-certificate' ) ) );
ck( 'the button says what it does for students who see the code today', has( plain( $card ), 'It goes at the end of Wrap-up. The program fills it in, and institutions do not see it. Students then still see the code after you publish the track.' ), true );
ck( 'the live form is as it was, so a student who waits can be shown the code', array( WPCPM_Track_Certificate::ready( WPCPM_Track_Certificate::of( $id ) ), has( card( $id ), 'Show them the code' ) ), array( true, true ) );
press( YES + show_form( $id ) );
ck( 'and sees it', reads( $done ), CODE_ONE );
$old = place_form( $id );
$to  = press( $old );
ck( 'pressed, the draft has it again, and nothing is left to do', array( said( $to ), has( implode( '|', columns( $id ) ), 'Certificate code (' ), row_on_publish( $id ), place_form( $id ) ), array( 'The draft has a place for the code again.', true, array( 'Done', 'Set.' ), array() ) );
ck( 'asked for again it is refused', said( press( array( WPCPM_Track_Builder::FIELD_REVISION => WPCPM_Track_Store::revision( $id ) ) + $old ) ), 'Nothing was changed: the form has a place for the code already.' );

$given = example_track();
rule( $given, array( 'Example site' ) );
with_place( $given );
$name  = 'Certificate code (' . WPCPM_Track_Store::get( $given )['label'] . ')';
$track = WPCPM_Track_Store::get( $given );
unset( $track['questions'][ $name ]['read_only'] );
WPCPM_Track_Store::save( $given, $track );
another_request();
ck( 'so it is when the draft lets students fill the question in; the button then says where to put that right', array( facts( card( $given ) )['Where a student sees it'], said( press( place_form( $given ) ) ) ), array( 'To do ' . LOST, 'The question was not added: the form already has one saved under the name "' . $name . '", which students fill in. Open it on Questions and tick "Filled in by the program: students see it but cannot change it".' ) );
$id = $rows['no certificate, and a draft that lost a place'][0];
ck( 'a track that gives no certificate has nothing to do about it', array( facts( card( $id ) )['Where a student sees it'], tone( card( $id ), 'To do' ), place_form( $id ) ), array( 'On the Report form, in the question "Certificate code".', 'no such tag', array() ) );

printf( "\n%s (%d checks)\n", $fails ? $fails . ' FAILED' : 'ALL PASS', $total );
exit( $fails ? 1 : 0 );
