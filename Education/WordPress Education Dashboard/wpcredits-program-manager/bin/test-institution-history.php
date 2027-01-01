<?php
/**
 * The For Administrators section of an institution's page (1.123.29): what the application told the
 * program that the Airtable base has no column for, and the institution's history.
 *
 * What is pinned here and why:
 *
 * - **One section, two folded cards.** `render()` returns the heading "For Administrators", the
 *   line "Only Administrators see this section." and two cards in the shape the dashboard's other
 *   cards have: a `<section>` with the card class around a closed `<details>`. "From the
 *   application" comes first and "History" second.
 * - **It is for Administrators in the class itself,** and not only on the page that calls it: a
 *   caller without the manage capability, or with an ID that is no record, is handed nothing.
 * - **"From the application"** lists each kept answer under its form label, in the form's order
 *   and not the order they were stored in, the languages joined by ", ", and only the answers the
 *   form asks and the record holds: a key the form does not know never shows. It says "Nothing
 *   kept from the application." for an institution approved before the answers were kept.
 * - **"History"** lists the entries newest first. A row holds the moment in the site's formats, who
 *   did it ("The site" for the system, "A removed account" for a user who is gone) and a plain
 *   sentence, twenty a page, down to the oldest.
 *   Rows that belong to a sponsor, whatever kind they carry and whatever key they were written
 *   under, never appear in an institution's history.
 * - **Plain sentences.** For every institution kind the plugin writes, `sentence()` is a non-empty
 *   sentence with no record ID, no kind slug and no meta key in it, whether the stored message is
 *   a plain sentence (it is returned), empty (`student_linked` stores none), or built around a
 *   slug, an ID or a key (the words for the kind take its place). An agreement's revoke row reads
 *   its sentence and then "Note: " and the note it was revoked with.
 * - **Today's words, whatever the date of the row (Institutions release 2).**
 *   - A member row (`member_added`, `member_removed`) is built from its facts and not read from its
 *     stored message: the account's display name now ("A former member" when the account is gone),
 *     then the way it joined or left in the People card's words (`WPCPM_Institution_People::how_label()`
 *     and `reason_label()`). A stored "(provisioned)" never shows.
 *   - A stored message that says "program manager" is not read as it is: the words for the kind are.
 *   - A closed request (`request_resolved`) reads its state, and for a withdrawal the ground it was made
 *     on, so it keeps its outcome when its note cannot be shown. The raise of a details request, and the
 *     details saved, have words of their own.
 *   - The kinds are checked both ways: every kind passed to `WPCPM_Institution_Audit::record(` (or to
 *     `record_lead(`, whose rows a promoted lead's school keeps) in
 *     `includes/`, found by reading the source, has words, and every kind listed here is written
 *     (but the two the retired notes wrote, whose words stay for the rows an older site holds).
 * - **Every string is escaped at output.**
 *
 * The stand-ins below model enough of WordPress for the audit log and the institution record, which
 * are the real classes: private posts with meta, found by a meta value, newest first. The form's
 * five site-only questions are stood in for, because the application class loads the whole mentor
 * form; the labels are checked against its source below, so the stand-in cannot drift.
 *
 * Run from the plugin root:  php bin/test-institution-history.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );

$GLOBALS['posts'] = array();
$GLOBALS['pmeta'] = array();
$GLOBALS['users'] = array();
$GLOBALS['next']  = 100;
$GLOBALS['can']   = true;

class WP_Error {
	public $code;
	public $message;

	public function __construct( $code = '', $message = '' ) {
		$this->code    = $code;
		$this->message = $message;
	}

	public function get_error_code() {
		return $this->code;
	}

	public function get_error_message() {
		return $this->message;
	}
}

class WP_Post {
	public $ID = 0;
	public $post_type = 'post';
	public $post_status = 'draft';
	public $post_title = '';
	public $post_author = 0;
	public $post_content = '';

	public function __construct( array $fields = array() ) {
		foreach ( $fields as $key => $value ) {
			$this->$key = $value;
		}
	}
}

class WP_User {
	public $ID = 0;
	public $display_name = '';
	public $user_login = '';

	public function __construct( $id, $display_name, $user_login = '' ) {
		$this->ID           = $id;
		$this->display_name = $display_name;
		$this->user_login   = $user_login;
	}
}

class WPCPM_Mentors_Sync {
	public static function is_record_id( $value ) {
		return is_string( $value ) && 1 === preg_match( '/^rec[A-Za-z0-9]{14}\z/', trim( $value ) );
	}
}

/**
 * The form's five site-only questions, in the form's order, with the labels it asks them under.
 * Checked against the class's source below.
 */
/** The dashboard's address of a school's view, which the paging line's steps are. */
class WPCPM_Institutions_Dashboard {
	const PAGE_PARTNERSHIP = 'partnership';
	const PAGE_NOTES       = 'notes';
	const PAGE_APPLICATION = 'application';
	const PAGE_HISTORY     = 'history';
	const VIEW_ADMINISTRATORS = 'administrators';
	public static function card_url( string $card, string $record = '', string $item = '', array $args = array() ): string { return self::view_url( self::VIEW_ADMINISTRATORS, $record, array( 'wpcpm_page' => self::PAGE_HISTORY ) + $args ) . '#wpcpm-' . $card; }
	public static function view_url( string $view = '', string $record = '', array $args = array() ): string { return 'https://example.test/institution-dashboard/?' . http_build_query( array( 'wpcpm_view' => $view ) + $args + array( 'wpcpm_institution_view' => $record ) ); }
}
/** The switch of the institutions' record, as the people card's reason words ask it (T5). */
class WPCPM_Institutions_Index {
	public static function on_site() { return ! empty( $GLOBALS['t5_on_site'] ); }
}
class WPCPM_Institution_Application {
	public static function site_fields() {
		return array(
			'contact_role'      => array( 'label' => 'Their role at the institution', 'site' => true ),
			'student_languages' => array( 'label' => 'In which languages do your students study?', 'site' => true ),
			'signer_name'       => array( 'label' => 'Who will sign the agreement for the institution?', 'site' => true ),
			'signer_title'      => array( 'label' => 'Their title', 'site' => true ),
			'credits_page'      => array( 'label' => 'Your page about WordPress Credits', 'site' => true ),
		);
	}
}

function __( $text, $domain = null ) {
	return isset( $GLOBALS['translations'][ $text ] ) ? $GLOBALS['translations'][ $text ] : $text;
}

function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}

function esc_html__( $text, $domain = null ) {
	return esc_html( $text );
}

function esc_attr( $text ) {
	return esc_html( $text );
}

function number_format_i18n( $number, $decimals = 0 ) {
	return (string) $number;
}

function _n( $single, $plural, $number, $domain = null ) {
	return 1 === (int) $number ? $single : $plural;
}

function sanitize_key( $key ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}

function sanitize_text_field( $text ) {
	return trim( preg_replace( '/\s+/', ' ', strip_tags( (string) $text ) ) );
}

function sanitize_textarea_field( $text ) {
	return trim( strip_tags( (string) $text ) );
}

function absint( $value ) {
	return abs( (int) $value );
}

function add_action() {}

function register_post_type() {}

function wp_date( $format, $time = null ) {
	return gmdate( $format, (int) $time );
}

function get_current_user_id() { return 0; }
function esc_url( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function get_option( $key, $default = false ) {
	return $default;
}

function current_user_can( $capability ) {
	return ! empty( $GLOBALS['can'] ) && WPCPM_Roles::CAP_MANAGE === $capability;
}

function get_userdata( $id ) {
	return isset( $GLOBALS['users'][ (int) $id ] ) ? $GLOBALS['users'][ (int) $id ] : false;
}

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

function wp_slash( $value ) {
	return is_array( $value ) ? array_map( 'wp_slash', $value ) : ( is_string( $value ) ? addslashes( $value ) : $value );
}

function wp_unslash( $value ) {
	return is_array( $value ) ? array_map( 'wp_unslash', $value ) : ( is_string( $value ) ? stripslashes( $value ) : $value );
}

// As core's insert: the fields unslashed, so words reach it as slashed copies.
function wp_insert_post( $postarr, $wp_error = false ) {
	$id                      = $GLOBALS['next']++;
	$postarr                 = wp_unslash( $postarr );
	$postarr['ID']           = $id;
	$GLOBALS['posts'][ $id ] = new WP_Post( $postarr );

	return $id;
}

// As core's update: the fields given set on the post already there, unslashed as the insert unslashes them; its ID,
// or 0 for none. Since eraser fix 7 a history row's words are written by one, after the key that lists the row.
function wp_update_post( $postarr, $wp_error = false ) {
	$id = (int) ( $postarr['ID'] ?? 0 );
	if ( ! isset( $GLOBALS['posts'][ $id ] ) ) { return $wp_error ? new WP_Error( 'invalid_post', 'no post' ) : 0; }
	foreach ( array( 'post_title', 'post_content', 'post_status' ) as $field ) {
		if ( isset( $postarr[ $field ] ) ) { $GLOBALS['posts'][ $id ]->$field = stripslashes( (string) $postarr[ $field ] ); }
	}
	return $id;
}

// As core's: what is written is unslashed first, at any depth.
function update_post_meta( $id, $key, $value ) {
	$GLOBALS['pmeta'][ (int) $id ][ $key ] = wp_unslash( $value );

	return true;
}

function get_post_meta( $id, $key = '', $single = false ) {
	return isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $key ] : '';
}

// A minute apart, in the order the rows were written, so the newest row is the highest ID.
function get_post_time( $format, $gmt, $post, $translate = false ) {
	return 1757000000 + ( (int) $post->ID * 60 );
}

/*
 * Enough of get_posts() for both readers: the post type, the status (one, or a list), a meta_key
 * with its value or a meta_query of `key` + `value` clauses, `fields`, and `numberposts`; newest
 * ID first, which is how the audit reads orders its rows (date, then ID).
 */
function get_posts( array $args ) {
	// Counted, so a check can say nothing was read (Institution Dashboard, Task 22).
	$GLOBALS['get_posts_calls'] = ( isset( $GLOBALS['get_posts_calls'] ) ? (int) $GLOBALS['get_posts_calls'] : 0 ) + 1;
	$ids = array_keys( $GLOBALS['posts'] );
	rsort( $ids );
	$out = array();

	foreach ( $ids as $id ) {
		$post = $GLOBALS['posts'][ $id ];

		if ( isset( $args['post_type'] ) && $post->post_type !== $args['post_type'] ) {
			continue;
		}

		if ( isset( $args['post_status'] ) && ! in_array( $post->post_status, (array) $args['post_status'], true ) ) {
			continue;
		}

		if ( isset( $args['meta_key'] ) ) {
			$have = get_post_meta( $id, $args['meta_key'], true );

			if ( '' === $have || 0 !== strcasecmp( (string) $have, (string) $args['meta_value'] ) ) {
				continue;
			}
		}

		$ok = true;

		foreach ( isset( $args['meta_query'] ) ? $args['meta_query'] : array() as $clause ) {
			$have = get_post_meta( $id, $clause['key'], true );
			$ok   = $ok && '' !== $have && 0 === strcasecmp( (string) $have, (string) $clause['value'] );
		}

		if ( ! $ok ) {
			continue;
		}

		$out[] = ( isset( $args['fields'] ) && 'ids' === $args['fields'] ) ? $id : $post;

		if ( isset( $args['numberposts'] ) && (int) $args['numberposts'] > 0 && count( $out ) >= (int) $args['numberposts'] ) {
			break;
		}
	}

	return $out;
}

require_once __DIR__ . '/../includes/class-wpcpm-roles.php';
require_once __DIR__ . '/stubs/view-faults.php';
require_once __DIR__ . '/../includes/class-wpcpm-dates.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-institution-audit.php';
// The classes whose words and constants a row is read with: the People card's words for how a member
// joined or left, the members' ways and reasons, and the request's kinds and states.
require_once __DIR__ . '/../includes/modules/class-wpcpm-institution-members.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-institution-people.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-institution-request.php';
// The client, for the one check of a record ID's shape the institution's record makes (Institutions
// release 2).
require_once __DIR__ . '/../includes/class-wpcpm-airtable.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-institution-record.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-institution-history.php';
// The parts the section is drawn with (Institution Dashboard, Task 23: the old markup is gone).
require_once __DIR__ . '/../includes/class-wpcpm-icons.php';
require_once __DIR__ . '/../includes/class-wpcpm-form-errors.php';
require_once __DIR__ . '/../includes/class-wpcpm-ui.php';
require_once __DIR__ . '/../includes/class-wpcpm-list-state.php';
require_once __DIR__ . '/../includes/class-wpcpm-dashboard-card.php';

$fail = 0;

function ck( $label, $actual, $expected ) {
	global $fail;

	if ( $actual === $expected ) {
		echo "ok   $label\n";
		return;
	}

	++$fail;
	echo "FAIL $label\n       expected: " . var_export( $expected, true ) . "\n       actual:   " . var_export( $actual, true ) . "\n";
}

/**
 * Write one audit row about an institution, as the plugin's writers do.
 *
 * @param string $institution Record ID.
 * @param string $kind        The kind.
 * @param string $message     The stored message.
 * @param int    $actor       The user, 0 for the system.
 * @param array  $data        The row's facts.
 * @param string $ground      The ground the row is written under.
 * @return int The row's post ID.
 */
function audit_row( $institution, $kind, $message, $actor = 0, array $data = array(), $ground = WPCPM_Institution_Audit::GROUND_MANAGER ) {
	$row = WPCPM_Institution_Audit::record(
		array(
			'kind'        => $kind,
			'institution' => $institution,
			'subject'     => '5',
			'actor'       => $actor,
			'ground'      => $ground,
			'evidence'    => WPCPM_Institution_Audit::EVIDENCE_CACHE,
			'message'     => $message,
			'data'        => $data,
		)
	);

	return is_int( $row ) ? $row : 0;
}

/** The text of the page, tags gone and entities decoded. */
function text_of( $html ) {
	return html_entity_decode( trim( preg_replace( '/\s+/', ' ', strip_tags( $html ) ) ), ENT_QUOTES, 'UTF-8' );
}

$krakow    = 'recKRAKOW12345678';
$older     = 'recOLDER123456789';
$empty     = 'recEMPTY123456789';
$crowded   = 'recCROWDED1234567';
$full      = 'recFULLHUNDRED001';
$revoked   = 'recREVOKED1234567';
$escaping  = 'recESCAPING123456';
$sponsored = 'recSPONSOR1234567';
$stopped_id = 'recSTOPPED1234567';

ck(
	'the fixture\'s record IDs are the shape Airtable uses',
	array_map( array( 'WPCPM_Mentors_Sync', 'is_record_id' ), array( $krakow, $older, $empty, $crowded, $full, $revoked, $escaping, $sponsored, $stopped_id ) ),
	array( true, true, true, true, true, true, true, true, true )
);

$GLOBALS['users'][7] = new WP_User( 7, 'Test Member', 'testmember' );
$GLOBALS['users'][8] = new WP_User( 8, '', 'login-only' );
$GLOBALS['users'][9] = new WP_User( 9, '<script>alert(1)</script>Bold "Q" & Co', 'bold' );

echo "=== The five questions, as the form asks them ===\n";

$application = (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-institution-application.php' );

foreach ( WPCPM_Institution_Application::site_fields() as $key => $spec ) {
	ck(
		'the stand-in\'s label for ' . $key . ' is the form\'s own',
		1 === preg_match( '/\'label\'\s*=>\s*__\(\s*\'' . preg_quote( $spec['label'], '/' ) . '\'/', $application ),
		true
	);
}

echo "\n=== The section ===\n";

WPCPM_Institution_Record::fill_empty(
	$krakow,
	array(
		'credits_page'      => 'https://example.test/credits',
		'signer_title'      => 'Dean of the Faculty of Engineering',
		'signer_name'       => 'Example Signer',
		'student_languages' => array( 'English', 'Polish' ),
		'contact_role'      => 'Internship coordinator',
		'not_a_question'    => 'Never shown',
	)
);
audit_row( $krakow, 'member_added', 'Test Member was added as a member (approved).', 7, array( 'user' => 7, 'how' => 'approved', 'invite' => 0, 'readded' => false ) );
audit_row( $krakow, 'student_linked', '', 0 );
audit_row( $krakow, 'invite_accepted', 'The invitation to invitee@example.test was accepted.', 99 );

$html = WPCPM_Institution_History::render( $krakow );

ck( 'render() returns a string', is_string( $html ), true );


preg_match_all( '/<summary class="wpcpm-group__summary"><h3 class="wpcpm-group__title">([^<]*)<\/h3><span class="wpcpm-mentee__toggle" aria-hidden="true"><\/span><\/summary>/', $html, $titles );

echo "\n=== For Administrators alone ===\n";

$GLOBALS['can'] = false;
ck( 'without the capability the class hands back nothing', WPCPM_Institution_History::render( $krakow ), '' );
$GLOBALS['can'] = true;
ck( 'an ID that is no record is handed nothing either', array( WPCPM_Institution_History::render( 'not-a-record' ), WPCPM_Institution_History::render( '' ) ), array( '', '' ) );

echo "\n=== From the application ===\n";

$text = text_of( $html );

ck(
	'every kept answer sits under its form label, in the form\'s order and not the order it was stored in',
	array(
		strpos( $html, 'Their role at the institution' ) < strpos( $html, 'In which languages do your students study?' ),
		strpos( $html, 'In which languages do your students study?' ) < strpos( $html, 'Who will sign the agreement for the institution?' ),
		strpos( $html, 'Who will sign the agreement for the institution?' ) < strpos( $html, 'Their title' ),
		strpos( $html, 'Their title' ) < strpos( $html, 'Your page about WordPress Credits' ),
	),
	array( true, true, true, true )
);
ck( 'a key the form does not ask is never shown, nor its name nor its value', array( false !== strpos( $html, 'not_a_question' ), false !== strpos( $html, 'Never shown' ) ), array( false, false ) );

WPCPM_Institution_Record::fill_empty( $older, array( 'contact_role' => 'Head of department' ) );
$partial = WPCPM_Institution_History::render( $older );

$none = WPCPM_Institution_History::render( $empty );
ck( 'an institution approved before the answers were kept says so', array( false !== strpos( $none, 'Nothing kept from the application.' ), false !== strpos( $none, '<dl' ) ), array( true, false ) );
ck( 'and shows no label for answers it does not hold', false !== strpos( $none, 'Their role at the institution' ), false );

WPCPM_Institution_Record::fill_empty( $escaping, array( 'contact_role' => '<script>alert(1)</script> & "quoted"' ) );
$escaped = WPCPM_Institution_History::render( $escaping );
ck( 'an answer is escaped at output', array( false !== strpos( $escaped, '<script>' ), false !== strpos( $escaped, '&lt;script&gt;alert(1)&lt;/script&gt; &amp; &quot;quoted&quot;' ) ), array( false, true ) );

echo "\n=== History ===\n";


$entries = WPCPM_Institution_Audit::entries_for( $krakow, 10 );
ck( 'and the moment is not empty', '' !== WPCPM_Dates::moment( $entries[0]['time'] ), true );
ck( 'nothing in the card says how many there are when all of them are drawn', false !== strpos( $html, 'Showing the latest' ), false );

$quiet = WPCPM_Institution_History::render( $empty );

// Core's own display name field is user-typed text.
audit_row( $escaping, 'member_added', 'Added.', 9 );
audit_row( $escaping, 'member_added', 'Added again.', 8 );

echo "\n=== Twenty a page, down to the oldest (1.123.137, 1.123.145) ===\n";

for ( $n = 1; $n <= 101; $n++ ) {
	audit_row( $crowded, 'invite_sent', sprintf( 'Entry %03d.', $n ), 7 );
}

$pages = array();

foreach ( array( '', '2', '6', '99', 'nonsense' ) as $asked ) {
	$_GET    = array_filter( array( 'wpcpm_history_page' => $asked ) );
	$pages[] = preg_match_all( '~Entry (\\d+)\\.~', WPCPM_Institution_History::render( $crowded ), $drawn ) ? $drawn[1][0] . ' to ' . end( $drawn[1] ) : '';
}

$_GET = array();
$page = WPCPM_Institution_History::render( $crowded );
ck( 'the newest first, twenty a page, the oldest on the last; a page past the end is the last, and one that is no page the first', $pages, array( '101 to 082', '081 to 062', '001 to 001', '001 to 001', '101 to 082' ) );
$_GET  = array( 'wpcpm_history_rows' => '50' );
$fifty = WPCPM_Institution_History::render( $crowded );
$_GET  = array();
ck( 'a number of rows a reader chooses is drawn: twenty is only what the list opens with (bin/test-list-state.php has the one a person keeps)', preg_match_all( '~Entry \\d+\\.~', $fifty ), 50 );
ck( 'the steps lead back to the History card of this school, and nothing says only the latest are shown', array(
	1 === preg_match( '~href="[^"]*wpcpm_view=administrators&(?:amp;|\#038;)?wpcpm_page=history&[^"]*wpcpm_institution_view=' . $crowded . '[^"]*#wpcpm-admin-history"~', $page ),
	false !== strpos( $page, 'wpcpm_history_page=2' ),
	false !== strpos( $page, 'Showing the latest' ),
), array( true, true, false ) );
for ( $n = 1; $n <= 100; $n++ ) {
	audit_row( $full, 'invite_sent', sprintf( 'Entry %03d.', $n ), 7 );
}

ck( 'a short history has no steps and no sizes', false !== strpos( WPCPM_Institution_History::render( $krakow ), 'wpcpm-ui-paging' ), false );

echo "\n=== A page each (short pages, 1.123.145) ===\n";

$one = WPCPM_Institution_History::render( $krakow, WPCPM_Institutions_Dashboard::PAGE_APPLICATION );
$two = WPCPM_Institution_History::render( $krakow, WPCPM_Institutions_Dashboard::PAGE_HISTORY );
ck( 'From the application alone, then History alone, each in the section\'s own wrapper; without a page both, in one', array_map( static function ( $h ) { return array( substr_count( $h, 'id="wpcpm-for-administrators"' ), substr_count( $h, 'id="wpcpm-admin-answers"' ), substr_count( $h, 'id="wpcpm-admin-history"' ) ); }, array( $one, $two, WPCPM_Institution_History::render( $krakow ) ) ), array( array( 1, 1, 0 ), array( 1, 0, 1 ), array( 1, 1, 1 ) ) );
ck( 'the count beside the link to History is every row, not a page of them', array( WPCPM_Institution_History::count_for( $crowded ), WPCPM_Institution_History::count_for( $empty ) ), array( 101, 0 ) );
$GLOBALS['can'] = false;
ck( 'a reader who cannot manage the program is drawn neither', array( WPCPM_Institution_History::render( $krakow, 'application' ), WPCPM_Institution_History::render( $krakow, 'history' ) ), array( '', '' ) );
$GLOBALS['can'] = true;

echo "\n=== A sponsor's rows are not an institution's ===\n";

audit_row( $sponsored, 'member_added', 'Institution member row.', 7, array( 'user' => 7, 'how' => 'manager' ) );
foreach ( array( 'member_added', 'application_approved', 'provisioned' ) as $kind ) {
	WPCPM_Institution_Audit::record_sponsor(
		array(
			'kind'     => $kind,
			'sponsor'  => $sponsored,
			'subject'  => '5',
			'actor'    => 7,
			'ground'   => WPCPM_Institution_Audit::GROUND_MANAGER,
			'evidence' => WPCPM_Institution_Audit::EVIDENCE_INDEX,
			'message'  => 'SPONSOR ROW ' . $kind . '.',
		)
	);
}
WPCPM_Institution_Audit::record_program(
	array(
		'kind'     => 'member_added',
		'subject'  => '5',
		'actor'    => 7,
		'ground'   => WPCPM_Institution_Audit::GROUND_MANAGER,
		'evidence' => WPCPM_Institution_Audit::EVIDENCE_INDEX,
		'message'  => 'PROGRAM ROW.',
	)
);

$shown = WPCPM_Institution_History::render( $sponsored );

echo "\n=== Plain sentences ===\n";

// The forty kinds the plugin has written about an institution (the two the retired notes wrote
// among them), and where each is declared. The source is read below, so a kind renamed there fails here
// rather than reaching a row unworded.
$kinds = array(
	'member_added',
	'member_removed',
	'application_approved',
	'agreement_generated',
	'agreement_on_file',
	'agreement_upload',
	'agreement_accept',
	'agreement_return',
	'agreement_withdraw',
	'agreement_revoke',
	'agreement_reinstate',
	'claim_refused',
	'claim_locked',
	'import_created',
	'import_stopped',
	'import_rows_unimportable',
	'import_refused',
	'invite_sent',
	'invite_resent',
	'invite_accepted',
	'invite_cancelled',
	'invite_expired',
	'note_added',
	'note_deleted',
	'request_raised',
	'request_resolved',
	'student_edited',
	'extend',
	'student_graduated',
	'student_withdrawn',
	'student_linked',
	'student-invite-resent',
	'details_saved',
	'tracks_saved',
	'assignment_changed',
	'tutor_added',
	'tutor_removed',
	'talks_stage',
	'talks_saved',
	'talks_imported',
);

ck( 'forty kinds, each once', array( count( $kinds ), count( array_unique( $kinds ) ) ), array( 40, 40 ) );

$declared = '';
foreach ( array_merge( glob( __DIR__ . '/../includes/modules/class-wpcpm-institution-*.php' ), array( __DIR__ . '/../includes/modules/class-wpcpm-institutions.php', __DIR__ . '/../includes/modules/class-wpcpm-agreement-generate.php', __DIR__ . '/../includes/modules/class-wpcpm-institutions-move.php' ) ) as $file ) {
	$declared .= (string) file_get_contents( $file );
}

// The two kinds the institution's notes wrote (retired in Institutions release 2, with the class that
// declared them): nothing writes them now, and a row an older site holds is still worded below.
$retired = array( 'note_added', 'note_deleted' );

$undeclared = array();
foreach ( array_diff( $kinds, $retired ) as $kind ) {
	if ( 1 !== preg_match( '/const\s+\w+\s*=\s*\'' . preg_quote( $kind, '/' ) . '\'\s*;/', $declared ) ) {
		$undeclared[] = $kind;
	}
}
ck( 'every kind but the two retired ones is a constant the plugin declares', $undeclared, array() );

// What each writer stores, as it stores it (translated at write time, so in English here).
$stored = array(
	'member_added'          => 'Test Member was added as a member (approved).',
	'member_removed'        => 'Test Member is no longer a member (removed).',
	'application_approved'  => 'An application was approved, and the institution record and its first account were created.',
	'agreement_generated'   => 'The program\'s Collaboration Agreement template was generated for signature.',
	'agreement_on_file'     => 'A Collaboration Agreement the program already held was recorded as on file, and the account opened.',
	'agreement_upload'      => 'A signed Collaboration Agreement was uploaded and is waiting for an Administrator to read it.',
	'agreement_accept'      => 'A signed Collaboration Agreement was accepted, and the institution\'s account opened.',
	'agreement_return'      => 'A signed Collaboration Agreement was returned to the institution with a note.',
	'agreement_withdraw'    => 'A submitted Collaboration Agreement was withdrawn and its file deleted.',
	'agreement_revoke'      => 'An accepted Collaboration Agreement was revoked, and the institution\'s account closed.',
	'agreement_reinstate'   => 'A revoked Collaboration Agreement was reinstated, and the institution\'s account opened again.',
	'claim_refused'         => 'A live read placed this record with another institution than the site held for it.',
	'claim_locked'          => 'This account was refused 5 claims today, on the shape of the request or on what the site holds, and cannot change the roster again until tomorrow.',
	'import_created'        => 'Import finished: 12 created, 1 blocked, 0 failed.',
	// As `WPCPM_Institution_Create::park()` stores it: the reason is one of agreement, no-actor and not-allowed,
	// through sanitize_key(), and the count says "students" for one as well.
	'import_stopped'        => 'The import stopped: not-allowed. 3 students had been created.',
	// As `WPCPM_Institution_Import::note_unimportable()` stores it, with the count and the account as facts.
	'import_rows_unimportable' => '21 rows of that day\'s lists could not be imported by the time of this check.',
	// As `WPCPM_Institution_Import::may_check()` stores it once the site keeps the record, with the count as a fact.
	'import_refused'        => 'A list check was refused: this member\'s lists held more than 10 students known elsewhere today.',
	'invite_sent'           => 'Test Member invited invitee@example.test to act for this institution.',
	'invite_resent'         => 'Test Member sent the invitation to invitee@example.test again, with a new link.',
	'invite_accepted'       => 'The invitation to invitee@example.test was accepted.',
	'invite_cancelled'      => 'The invitation was canceled: the member who sent it is no longer one.',
	'invite_expired'        => 'The invitation to invitee@example.test expired after 14 days without being accepted.',
	'note_added'            => 'An institution note was added about this student. The note stays on the student card and is not copied here.',
	'note_deleted'          => 'An institution note about this student was deleted. The text of the note is not kept here.',
	'request_raised'        => 'A mentor is wanted. Raised by the institution and waiting for an Administrator.',
	'request_resolved'      => "An Administrator closed this request as handled.\nThe mentor was found.",
	'student_edited'        => 'Full name: Example Student to Example Learner. Field of study: empty to Design & Creative Media.',
	'extend'                => 'End date: 2026-01-31 to 2026-06-30.',
	'student_graduated'     => 'Status: In Sensei to Graduate.',
	'student_withdrawn'     => 'Status: In Sensei to Withdrawn.',
	'student_linked'        => '',
	'student-invite-resent' => 'Welcome invitation sent from the Institution Dashboard.',
	'details_saved'         => 'Details were corrected: Website, City.',
	'tracks_saved'          => 'Tracks offered were set: Designer Track, Developer Track.',
	'assignment_changed'    => 'Ana Admin is now the assigned Administrator.',
	'tutor_added'           => 'Tess Tutor was added to the tutors.',
	'tutor_removed'         => 'Tess Tutor was removed from the tutors.',
	// As the agreement path stores it in site mode (Institutions off Airtable, release 2, Task 13).
	'talks_stage'           => 'The stage of the partnership moved from Agreement Sent to Confirmed.',
	// As a lead's save stores it (Institutions off Airtable, release 2, Task 14), the row the school keeps once
	// the lead is promoted.
	'talks_saved'           => 'The partnership was updated: Next step, Follow up on.',
	// As the import stores it (Institutions off Airtable, release 2, Task 18).
	'talks_imported'        => 'Brought over from Airtable: 4 notes, the next step and the follow-up.',
);

ck( 'the stored messages above cover the same forty kinds', array_keys( $stored ), $kinds );

// What may never show: a record ID, a kind slug, or a meta key. The slug is matched as a word, so
// "extend" does not count against "extended".
$slug_pattern = '/(?<![A-Za-z0-9_-])(?:' . implode( '|', array_map( static function ( $kind ) { return preg_quote( $kind, '/' ); }, $kinds ) ) . ')(?![A-Za-z0-9_-])/i';

function leaks( $sentence, $slug_pattern ) {
	$found = array();

	if ( '' === trim( (string) $sentence ) ) {
		$found[] = 'empty';
	}
	if ( 1 === preg_match( '/rec[A-Za-z0-9]{14}/', (string) $sentence ) ) {
		$found[] = 'record ID';
	}
	if ( 1 === preg_match( $slug_pattern, (string) $sentence ) ) {
		$found[] = 'kind slug';
	}
	if ( 1 === preg_match( '/_wpcpm|wpcpm_|\bstudents\||\|/i', (string) $sentence ) ) {
		$found[] = 'meta key';
	}
	if ( 1 === preg_match( '/[A-Za-z0-9]_[A-Za-z0-9]/', preg_replace( '/\S+@\S+/', '', (string) $sentence ) ) ) {
		$found[] = 'snake_case word';
	}

	return $found;
}

$problems = array();
$worded   = array();
$returned = array();
// The facts a writer stores beside its message, for the kind whose sentence is built from them.
$stored_data = array(
	'import_stopped'   => array( 'batch' => 7, 'reason' => 'not-allowed', 'created' => 3 ),
	'import_rows_unimportable' => array( 'rows' => 21, 'user' => 7 ),
	// The facts the writers store beside these messages: the member rows and the closed request are read
	// from them and not from the message, and the raise of a mentor request is still its message.
	'member_added'     => array( 'user' => 7, 'how' => 'approved', 'invite' => 0, 'readded' => false ),
	'member_removed'   => array( 'user' => 7, 'reason' => 'removed' ),
	'request_raised'   => array( 'request' => 5, 'kind' => 'mentor' ),
	'request_resolved' => array( 'request' => 5, 'kind' => 'mentor', 'state' => 'done' ),
);

foreach ( $kinds as $kind ) {
	$entry = array(
		'kind'    => $kind,
		'message' => $stored[ $kind ],
		'data'    => isset( $stored_data[ $kind ] ) ? $stored_data[ $kind ] : array(),
		'actor'   => 0,
	);

	$sentence          = WPCPM_Institution_History::sentence( $entry );
	$returned[ $kind ] = $sentence;

	foreach ( leaks( $sentence, $slug_pattern ) as $leak ) {
		$problems[] = $kind . ' as stored: ' . $leak;
	}

	// The same kind with an empty message, and with one built round a record ID, a kind slug and
	// a meta key: the words for the kind take over, and they hold none of those.
	foreach ( array( 'empty' => '', 'ids' => 'Record recABCDEFGHIJKLMN of kind ' . $kind . ' changed _wpcpm_log_kind and students|End Date.', 'key' => '_wpcpm_inst_record', 'slug' => $kind ) as $name => $message ) {
		$words = WPCPM_Institution_History::sentence( array_merge( $entry, array( 'message' => $message ) ) );

		foreach ( leaks( $words, $slug_pattern ) as $leak ) {
			$problems[] = $kind . ' with ' . $name . ' message: ' . $leak;
		}

		if ( 'empty' === $name ) {
			$worded[ $kind ] = $words;
		}
	}
}
ck( 'for all forty kinds, a stored message, an empty one or a leaking one gives a sentence with no ID, slug or key', $problems, array() );
ck( 'each kind has words of its own', array( count( $worded ), count( array_unique( $worded ) ) ), array( 40, 40 ) );
ck( 'a single list of forty is worded at its forty', WPCPM_Institution_History::sentence( array( 'kind' => 'import_rows_unimportable', 'message' => '', 'data' => array( 'rows' => 40, 'user' => 7 ) ) ), '40 rows of that day\'s lists could not be imported by the time of this check.' );
ck( 'a day of rows that could not be imported is worded from its count, whatever the message says', array( $returned['import_rows_unimportable'], WPCPM_Institution_History::sentence( array( 'kind' => 'import_rows_unimportable', 'message' => 'Record recABCDEFGHIJKLMN anna@example.edu', 'data' => array( 'rows' => 34, 'user' => 7 ) ) ) ), array( '21 rows of that day\'s lists could not be imported by the time of this check.', '34 rows of that day\'s lists could not be imported by the time of this check.' ) );
ck( 'the import\'s row has its own words, and keeps the stored sentence, which says what came', array( $worded['talks_imported'], $returned['talks_imported'] ), array( 'The partnership with the institution was brought over from Airtable.', 'Brought over from Airtable: 4 notes, the next step and the follow-up.' ) );
$GLOBALS['t5_on_site'] = true;
$imported_on_site      = array(
	WPCPM_Institution_History::sentence( array( 'kind' => 'talks_imported', 'message' => '', 'data' => array() ) ),
	WPCPM_Institution_History::sentence( array( 'kind' => 'talks_imported', 'message' => $stored['talks_imported'], 'data' => array() ) ),
	WPCPM_Institution_History::sentence( array( 'kind' => 'talks_imported', 'message' => 'Brought over from the Outreach Tracker: 2 notes and the lead owner.', 'data' => array() ) ),
);
$GLOBALS['t5_on_site'] = false;
ck( 'once the site keeps the institutions\' record the import\'s row says the old records, and still says what came', $imported_on_site, array( 'The partnership with the institution was brought over from the old records.', 'Brought over from the old records: 4 notes, the next step and the follow-up.', 'Brought over from the Outreach Tracker: 2 notes and the lead owner.' ) );
ck( 'the talks\' save has its own words, and keeps the stored sentence, which names the fields', array( $worded['talks_saved'], $returned['talks_saved'] ), array( 'The partnership with the institution was updated.', 'The partnership was updated: Next step, Follow up on.' ) );
ck( 'a change of Part of is read as stored: the institution now, and the one before', WPCPM_Institution_History::sentence( array( 'kind' => 'talks_saved', 'message' => 'The partnership was updated: Part of. The institution is now part of Example City College. Before, it was part of Example College.', 'data' => array( 'changed' => array( 'part_of' ), 'part_of' => array( 'from' => 'Example College', 'to' => 'Example City College' ) ) ) ), 'The partnership was updated: Part of. The institution is now part of Example City College. Before, it was part of Example College.' );
ck( 'the stage row has its own words, and keeps the stored sentence, which names the stages', array( $worded['talks_stage'], $returned['talks_stage'] ), array( 'The stage of the partnership with the institution was changed.', 'The stage of the partnership moved from Agreement Sent to Confirmed.' ) );
ck( 'the tutor rows have their own words, and keep the stored sentence, which names the person', array( $worded['tutor_added'], $worded['tutor_removed'], $returned['tutor_added'], $returned['tutor_removed'] ), array( 'A tutor was added to the institution\'s list.', 'A tutor was removed from the institution\'s list.', 'Tess Tutor was added to the tutors.', 'Tess Tutor was removed from the tutors.' ) );
ck( 'the assignment row has its own words, and keeps the stored one when it is plain', array( $worded['assignment_changed'], $returned['assignment_changed'] ), array( 'The institution\'s assigned Administrator was changed.', 'Ana Admin is now the assigned Administrator.' ) );
ck( 'and a sentence ends with a full stop', array_values( array_filter( $worded, static function ( $sentence ) { return '.' !== substr( $sentence, -1 ); } ) ), array() );

$plain = array_diff( $kinds, array( 'import_stopped', 'import_rows_unimportable', 'student_linked', 'request_resolved', 'agreement_revoke', 'member_added', 'member_removed' ) );
$kept  = array();
foreach ( $plain as $kind ) {
	if ( $returned[ $kind ] !== $stored[ $kind ] ) {
		$kept[] = $kind;
	}
}
ck( 'a stored message that is a plain sentence is the one returned', $kept, array() );
ck( 'the stopped import never reads its stored message, which names a slug and says "1 students"', array( $returned['import_stopped'] === $stored['import_stopped'], false !== strpos( $returned['import_stopped'], 'not-allowed' ) ), array( false, false ) );
ck( 'the linked student, whose message is empty, gets words', $returned['student_linked'], $worded['student_linked'] );
ck( 'a request closed with a note reads its state, and keeps the note run into one line', $returned['request_resolved'], 'An Administrator closed a request as handled. The mentor was found.' );
ck( 'the member rows read the facts and not their stored messages, which name the code', array( $returned['member_added'], $returned['member_removed'] ), array( 'Test Member was added as a member. Added when the application was approved.', 'Test Member is no longer a member. Their access was removed.' ) );

ck( 'a kind the map does not know, with a plain message, reads as that message', WPCPM_Institution_History::sentence( array( 'kind' => 'some_future_kind', 'message' => 'Something happened to this institution.' ) ), 'Something happened to this institution.' );
$unknown = WPCPM_Institution_History::sentence( array( 'kind' => 'some_future_kind', 'message' => '' ) );
ck( 'and with none, reads as a sentence that names nothing', array( '' !== $unknown, leaks( $unknown, $slug_pattern ), false !== strpos( $unknown, 'some_future_kind' ) ), array( true, array(), false ) );
ck( 'an entry with nothing in it still reads', '' !== WPCPM_Institution_History::sentence( array() ), true );

echo "\n=== The stopped import ===\n";

// `WPCPM_Institution_Create::park()` stores "The import stopped: <reason>. N students had been created."
// with a reason of agreement, no-actor or not-allowed and the facts batch, reason and created. The
// sentence is built from the facts, so no reason slug shows and one student is not "1 students".
$stopped = static function ( $reason, $created, $message = null ) {
	return WPCPM_Institution_History::sentence(
		array(
			'kind'    => 'import_stopped',
			'message' => null === $message ? sprintf( 'The import stopped: %s. %s students had been created.', $reason, $created ) : $message,
			'data'    => array( 'batch' => 7, 'reason' => $reason, 'created' => $created ),
		)
	);
};
$stems   = array(
	'agreement'     => 'The import stopped because the institution\'s agreement is no longer in force.',
	'no-actor'      => 'The import stopped because the batch no longer names the account that confirmed it.',
	'not-allowed'   => 'The import stopped because the account that confirmed it may no longer add students.',
	'anything-else' => 'The import stopped.',
);
foreach ( $stems as $reason => $stem ) {
	ck( 'reason ' . $reason . ': three created', $stopped( $reason, 3 ), $stem . ' 3 students had been created.' );
	ck( 'reason ' . $reason . ': one created reads in the singular', $stopped( $reason, 1 ), $stem . ' 1 student had been created.' );
	ck( 'reason ' . $reason . ': none created reads in the plural', $stopped( $reason, 0 ), $stem . ' 0 students had been created.' );
}
ck( 'a missing reason reads as the plain stem', WPCPM_Institution_History::sentence( array( 'kind' => 'import_stopped', 'message' => 'The import stopped: . 2 students had been created.', 'data' => array( 'created' => 2 ) ) ), 'The import stopped. 2 students had been created.' );
ck( 'a missing count reads 0, in the plural', WPCPM_Institution_History::sentence( array( 'kind' => 'import_stopped', 'message' => '', 'data' => array( 'reason' => 'agreement' ) ) ), $stems['agreement'] . ' 0 students had been created.' );
ck( 'a row with no facts at all reads as the plain stem', WPCPM_Institution_History::sentence( array( 'kind' => 'import_stopped', 'message' => 'The import stopped: not-allowed. 3 students had been created.' ) ), 'The import stopped. 0 students had been created.' );
ck( 'a count that is no number reads 0', WPCPM_Institution_History::sentence( array( 'kind' => 'import_stopped', 'data' => array( 'reason' => 'no-actor', 'created' => 'many' ) ) ), $stems['no-actor'] . ' 0 students had been created.' );
$shown = implode( ' ', array_map( static function ( $reason ) use ( $stopped ) { return $stopped( $reason, 3 ); }, array_keys( $stems ) ) );
ck( 'no reason slug and no stored colon shows, for any reason', array( false !== strpos( $shown, 'no-actor' ), false !== strpos( $shown, 'not-allowed' ), false !== strpos( $shown, 'stopped:' ) ), array( false, false, false ) );

audit_row( $stopped_id, 'import_stopped', 'The import stopped: no-actor. 1 students had been created.', 0, array( 'batch' => 7, 'reason' => 'no-actor', 'created' => 1 ) );

echo "\n=== The revoke row ===\n";

$revoke = array(
	'kind'    => 'agreement_revoke',
	'message' => $stored['agreement_revoke'],
	'data'    => array( 'note' => 'The partnership has ended, so the agreement ends with it.' ),
);
ck( 'reads its sentence, then "Note: " and the note', WPCPM_Institution_History::sentence( $revoke ), 'An accepted Collaboration Agreement was revoked, and the institution\'s account closed. Note: The partnership has ended, so the agreement ends with it.' );
ck( 'the note follows the words for the kind when the message is empty', WPCPM_Institution_History::sentence( array_merge( $revoke, array( 'message' => '' ) ) ), $worded['agreement_revoke'] . ' Note: The partnership has ended, so the agreement ends with it.' );
ck( 'a revoke row from before the note was kept has no note line', WPCPM_Institution_History::sentence( array_merge( $revoke, array( 'data' => array() ) ) ), $stored['agreement_revoke'] );
ck( 'nor does one whose note is only space', WPCPM_Institution_History::sentence( array_merge( $revoke, array( 'data' => array( 'note' => '   ' ) ) ) ), $stored['agreement_revoke'] );
ck( 'no other kind reads a note', WPCPM_Institution_History::sentence( array( 'kind' => 'agreement_return', 'message' => $stored['agreement_return'], 'data' => array( 'note' => 'Not for the history.' ) ) ), $stored['agreement_return'] );

audit_row( $revoked, 'agreement_revoke', $stored['agreement_revoke'], 7, array( 'kind' => 'own', 'members' => 2, 'note' => 'It ended <b>early</b> & for good.' ) );

echo "\n=== Member rows are built from their facts ===\n";

// `member_added` and `member_removed` store the account's name as it was and the way it joined or left as a
// slug in brackets, "(provisioned)". The row reads the account's name now, and the way in the People card's
// words (`WPCPM_Institution_People::how_label()` and `reason_label()`), from the facts the writer stores
// beside the message: `user`, `how` and `reason`.
$GLOBALS['users'][10] = new WP_User( 10, 'Renamed Member', 'oldlogin' );
$member_row           = static function ( $kind, array $data, $message = '' ) {
	return WPCPM_Institution_History::sentence( array( 'kind' => $kind, 'message' => $message, 'data' => $data ) );
};

// The words for a kind alone, as a row that holds none of the facts it is read from gets them.
$bare = static function ( $kind ) {
	return WPCPM_Institution_History::sentence( array( 'kind' => $kind, 'message' => '' ) );
};

$hows = array(
	'provisioned' => 'Added by the institutions sync',
	'approved'    => 'Added when the application was approved',
	'manager'     => 'Added by an Administrator',
	'invited'     => 'Joined by invitation',
	'legacy'      => 'Added before memberships were recorded',
	'something'   => 'How this access was given was not recorded',
	''            => 'How this access was given was not recorded',
);
foreach ( $hows as $how => $words ) {
	ck(
		'a member added ' . ( '' === $how ? 'with no way recorded' : 'as ' . $how ) . ' reads "<name> was added as a member. <how words>."',
		array( $member_row( 'member_added', array( 'user' => 10, 'how' => $how ), 'Old Name was added as a member (' . $how . ').' ), WPCPM_Institution_People::how_label( $how ) ),
		array( 'Renamed Member was added as a member. ' . $words . '.', $words )
	);
}

$reasons = array(
	'removed'   => 'Their access was removed',
	'left'      => 'They removed their own access',
	'revoked'   => 'Ended by the institutions sync',
	'something' => 'Why this access ended was not recorded',
	''          => 'Why this access ended was not recorded',
);
foreach ( $reasons as $reason => $words ) {
	ck(
		'a member removed ' . ( '' === $reason ? 'with no reason recorded' : 'for ' . $reason ) . ' reads "<name> is no longer a member. <reason words>."',
		array( $member_row( 'member_removed', array( 'user' => 10, 'reason' => $reason ), 'Old Name is no longer a member (' . $reason . ').' ), WPCPM_Institution_People::reason_label( $reason ) ),
		array( 'Renamed Member is no longer a member. ' . $words . '.', $words )
	);
}
// T5 (the trial's second pass): once the site keeps the record, a revoked membership ended when the school left the
// active stages, by the Partnership card's move or the sync's revoke phase; with the setting off, the words as before.
$GLOBALS['t5_on_site'] = true;
$t5_on                 = array( WPCPM_Institution_People::reason_label( 'revoked' ), $member_row( 'member_removed', array( 'user' => 10, 'reason' => 'revoked' ) ), WPCPM_Institution_People::reason_label( 'removed' ) );
$GLOBALS['t5_on_site'] = false;
ck( 'T5: in site mode the revoked reason reads "Ended when the institution left the active stages", in the label and the History row; the other reasons and the setting off as before', array( $t5_on, WPCPM_Institution_People::reason_label( 'revoked' ) ), array(
	array( 'Ended when the institution left the active stages', 'Renamed Member is no longer a member. Ended when the institution left the active stages.', 'Their access was removed' ),
	'Ended by the institutions sync',
) );

// The Institutions check (words only): once the site keeps the record the run that adds a member by itself syncs with
// nothing, and the way it added one says so, in the label and the History row; the other ways and the setting off as before.
$GLOBALS['t5_on_site'] = true;
$check_on              = array( WPCPM_Institution_People::how_label( 'provisioned' ), $member_row( 'member_added', array( 'user' => 10, 'how' => 'provisioned' ) ), WPCPM_Institution_People::how_label( 'manager' ) );
$GLOBALS['t5_on_site'] = false;
ck( 'in site mode a member the run added reads "Added by the Institutions check", in the label and the History row; the other ways and the setting off as before', array( $check_on, WPCPM_Institution_People::how_label( 'provisioned' ), $member_row( 'member_added', array( 'user' => 10, 'how' => 'provisioned' ) ) ), array(
	array( 'Added by the Institutions check', 'Renamed Member was added as a member. Added by the Institutions check.', 'Added by an Administrator' ),
	'Added by the institutions sync',
	'Renamed Member was added as a member. Added by the institutions sync.',
) );

$provisioned = $member_row( 'member_added', array( 'user' => 7, 'how' => 'provisioned' ), 'Test Member was added as a member (provisioned).' );
ck( 'a stored "(provisioned)" never shows, nor its slug', array( $provisioned, false !== strpos( $provisioned, '(' ), false !== stripos( $provisioned, 'provisioned' ) ), array( 'Test Member was added as a member. Added by the institutions sync.', false, false ) );
ck( 'the name is the account\'s now, and not the one the message stored', false !== strpos( $member_row( 'member_added', array( 'user' => 10, 'how' => 'manager' ), 'Old Name was added as a member (manager).' ), 'Old Name' ), false );
ck(
	'an account that is gone is "A former member", for a row of either kind',
	array(
		$member_row( 'member_added', array( 'user' => 4040, 'how' => 'manager' ), 'Gone Person was added as a member (manager).' ),
		$member_row( 'member_removed', array( 'user' => 4040, 'reason' => 'left' ), 'Gone Person is no longer a member (left).' ),
	),
	array( 'A former member was added as a member. Added by an Administrator.', 'A former member is no longer a member. They removed their own access.' )
);
ck( 'an account with no display name is known by its login', $member_row( 'member_added', array( 'user' => 8, 'how' => 'invited' ) ), 'login-only was added as a member. Joined by invitation.' );
ck(
	'a row that holds no account (an older one) reads the words for the kind and not its message, which may still carry the code',
	array(
		$member_row( 'member_added', array(), 'Test Member was added as a member (provisioned).' ),
		$member_row( 'member_removed', array( 'reason' => 'removed' ), 'Test Member is no longer a member (removed).' ),
		$member_row( 'member_added', array( 'user' => 0, 'how' => 'manager' ), 'Test Member was added as a member (manager).' ),
	),
	array( $bare( 'member_added' ), $bare( 'member_removed' ), $bare( 'member_added' ) )
);
ck( 'which are the plain words for the kinds', array( $bare( 'member_added' ), $bare( 'member_removed' ) ), array( 'A member was added to this institution.', 'A member was removed from this institution.' ) );

audit_row( $escaping, 'member_added', 'Added.', 9, array( 'user' => 9, 'how' => 'invited' ) );

echo "\n=== A message in the old words is read through the words for its kind ===\n";

// Agreement rows written before the rename say "program manager". A stored message that says so is not
// read as it is, whatever its case or number, and the words for the kind take its place.
foreach ( array(
	'agreement_accept'  => 'A signed Collaboration Agreement was accepted by a program manager.',
	'agreement_return'  => 'A Program Manager returned the signed Collaboration Agreement with a note.',
	'agreement_upload'  => 'A signed Collaboration Agreement was uploaded and is waiting for the program managers to read it.',
	'agreement_on_file' => 'The program manager recorded a Collaboration Agreement as on file.',
) as $kind => $old ) {
	ck( $kind . ': an old message reads as the words for the kind', WPCPM_Institution_History::sentence( array( 'kind' => $kind, 'message' => $old ) ), $worded[ $kind ] );
}
ck( 'and the words for a kind do not themselves say it', array_values( array_filter( $worded, static function ( $sentence ) { return false !== stripos( $sentence, 'program manager' ); } ) ), array() );
ck( 'a message in today\'s words is returned as it is', WPCPM_Institution_History::sentence( array( 'kind' => 'agreement_accept', 'message' => 'A signed Collaboration Agreement was accepted by an Administrator.' ) ), 'A signed Collaboration Agreement was accepted by an Administrator.' );
ck(
	'a revoke row in the old words keeps its note after the words for the kind',
	WPCPM_Institution_History::sentence( array( 'kind' => 'agreement_revoke', 'message' => 'A program manager revoked the agreement.', 'data' => array( 'note' => 'It ended.' ) ) ),
	$worded['agreement_revoke'] . ' Note: It ended.'
);

echo "\n=== A closed request reads its state ===\n";

$state_row = static function ( $state, $kind, $ground, $message = '' ) {
	return WPCPM_Institution_History::sentence(
		array(
			'kind'    => 'request_resolved',
			'ground'  => $ground,
			'message' => $message,
			'data'    => array( 'request' => 5, 'kind' => $kind, 'state' => $state ),
		)
	);
};
$done      = WPCPM_Institution_Request::STATE_DONE;
$declined  = WPCPM_Institution_Request::STATE_DECLINED;
$withdrawn = WPCPM_Institution_Request::STATE_WITHDRAWN;
$details   = WPCPM_Institution_Request::KIND_DETAILS;
$mentor    = WPCPM_Institution_Request::KIND_MENTOR;

ck(
	'closed as handled, declined, approved (a details request) and withdrawn by the school, each in its own sentence',
	array(
		$state_row( $done, $mentor, 'manager' ),
		$state_row( $declined, $mentor, 'manager' ),
		$state_row( $done, $details, 'manager' ),
		$state_row( $declined, $details, 'manager' ),
		$state_row( $withdrawn, $details, 'member' ),
	),
	array(
		'An Administrator closed a request as handled.',
		'An Administrator declined a request.',
		'An Administrator approved a change to the institution\'s details.',
		'An Administrator declined a request.',
		'The institution withdrew a request.',
	)
);
ck(
	'a withdrawal reads by who withdrew it: an Administrator on the manager ground, the institution on any other, an older row with no ground among them',
	array(
		$state_row( $withdrawn, $details, WPCPM_Institution_Audit::GROUND_MANAGER ),
		$state_row( $withdrawn, $details, WPCPM_Institution_Audit::GROUND_MEMBER ),
		$state_row( $withdrawn, $details, WPCPM_Institution_Audit::GROUND_SYSTEM ),
		$state_row( $withdrawn, $details, '' ),
		WPCPM_Institution_History::sentence( array( 'kind' => 'request_resolved', 'data' => array( 'kind' => $details, 'state' => $withdrawn ) ) ),
	),
	array(
		'An Administrator withdrew a request.',
		'The institution withdrew a request.',
		'The institution withdrew a request.',
		'The institution withdrew a request.',
		'The institution withdrew a request.',
	)
);
ck(
	'the stored first line is not what is read, so a row written in the old words reads in today\'s',
	array(
		$state_row( $done, $mentor, 'manager', "A program manager closed this request as handled.\nThe mentor was found." ),
		$state_row( $declined, $details, 'manager', 'A program manager declined this request.' ),
	),
	array( 'An Administrator closed a request as handled. The mentor was found.', 'An Administrator declined a request.' )
);
ck(
	'the Administrator\'s note follows on the same line when it can be shown',
	$state_row( $declined, $details, 'manager', "An Administrator declined this request.\nPlease give the legal name as it is on your website,\nnot the short one." ),
	'An Administrator declined a request. Please give the legal name as it is on your website, not the short one.'
);
ck(
	'and when it cannot (it holds a record ID, a meta key or a pipe) the outcome is kept without it',
	array(
		$state_row( $declined, $details, 'manager', "An Administrator declined this request.\nSee recABCDEFGHIJKLMN." ),
		$state_row( $declined, $details, 'manager', "An Administrator declined this request.\nThe _wpcpm_req_note was wrong." ),
		$state_row( $done, $mentor, 'manager', "An Administrator closed this request as handled.\nName|Value" ),
		$state_row( $withdrawn, $details, 'member', "The institution withdrew this request.\nrecABCDEFGHIJKLMN" ),
	),
	array(
		'An Administrator declined a request.',
		'An Administrator declined a request.',
		'An Administrator closed a request as handled.',
		'The institution withdrew a request.',
	)
);
// The outcome and the note are joined by a translatable format and not by a space of ours, so a language that
// orders them the other way, or joins them with something else, can say so.
$GLOBALS['translations'] = array( '%1$s %2$s' => '%2$s <- %1$s' );
$moved                   = $state_row( $declined, $details, 'manager', "An Administrator declined this request.\nPlease give the legal name." );
$GLOBALS['translations'] = array();
ck( 'the note is joined to the outcome by a format a translator can reorder', $moved, 'Please give the legal name. <- An Administrator declined a request.' );
ck( 'an Administrator\'s own words for the note are theirs, whatever they say', $state_row( $declined, $details, 'manager', "An Administrator declined this request.\nAsk the program manager of your country." ), 'An Administrator declined a request. Ask the program manager of your country.' );
ck(
	'a row with no state it knows is read as before: its message when that is plain, the words for the kind when it is not',
	array(
		WPCPM_Institution_History::sentence( array( 'kind' => 'request_resolved', 'message' => "An Administrator closed this request as handled.\nThe mentor was found." ) ),
		WPCPM_Institution_History::sentence( array( 'kind' => 'request_resolved', 'message' => 'A program manager closed this request as handled.' ) ),
		WPCPM_Institution_History::sentence( array( 'kind' => 'request_resolved', 'message' => '', 'data' => array( 'state' => 'mystery' ) ) ),
	),
	array( 'An Administrator closed this request as handled. The mentor was found.', $bare( 'request_resolved' ), $bare( 'request_resolved' ) )
);

audit_row( $revoked, 'request_resolved', "An Administrator declined this request.\nSee recABCDEFGHIJKLMN.", 7, array( 'request' => 5, 'kind' => $details, 'state' => $declined ) );
audit_row( $revoked, 'request_resolved', 'The institution withdrew this request.', 7, array( 'request' => 6, 'kind' => $details, 'state' => $withdrawn ), WPCPM_Institution_Audit::GROUND_MANAGER );

echo "\n=== The kinds a details correction adds ===\n";

ck( 'details saved reads "The institution\'s details were corrected." when its row holds no sentence', WPCPM_Institution_History::sentence( array( 'kind' => 'details_saved', 'message' => '' ) ), 'The institution\'s details were corrected.' );
ck( 'and the sentence its writer stores, which names the details, when it does', WPCPM_Institution_History::sentence( array( 'kind' => 'details_saved', 'message' => $stored['details_saved'] ) ), 'Details were corrected: Website, City.' );
$raised = static function ( $kind, $message ) {
	return WPCPM_Institution_History::sentence( array( 'kind' => 'request_raised', 'message' => $message, 'data' => array( 'request' => 5, 'kind' => $kind ) ) );
};
ck(
	'the raise of a details request reads "The institution asked to correct its details.", whatever its stored message says',
	array(
		$raised( $details, 'A change to its details. Raised by the institution and waiting for an Administrator.' ),
		$raised( $details, '' ),
		$raised( $details, 'A change to its details: recABCDEFGHIJKLMN at _wpcpm_req_kind.' ),
	),
	array( 'The institution asked to correct its details.', 'The institution asked to correct its details.', 'The institution asked to correct its details.' )
);
ck(
	'the raise of another kind is read as it was: its message when plain, the words for the kind when not',
	array( $raised( $mentor, 'A mentor is wanted. Raised by the institution and waiting for an Administrator.' ), $raised( $mentor, '' ), $raised( $mentor, 'See recABCDEFGHIJKLMN.' ) ),
	array( 'A mentor is wanted. Raised by the institution and waiting for an Administrator.', $worded['request_raised'], $worded['request_raised'] )
);

echo "\n=== The kinds, both ways ===\n";

/** Every PHP file under a directory. */
function php_files_under( $dir ) {
	$found = array();
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
		if ( 'php' === $file->getExtension() ) {
			$found[] = $file->getPathname();
		}
	}
	sort( $found );
	return $found;
}

/**
 * Source without its comments, so a docblock that names `WPCPM_Institution_Audit::record(` is not read as a call.
 *
 * @param string $code PHP source, with its opening tag.
 * @return string
 */
function code_without_comments( $code ) {
	$out = '';
	foreach ( token_get_all( $code ) as $token ) {
		if ( is_array( $token ) ) {
			if ( ! in_array( $token[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) {
				$out .= $token[1];
			} elseif ( "\n" === substr( $token[1], -1 ) ) {
				// Below PHP 8.0 a line comment's token holds its line's end: keep it, so no two lines join.
				$out .= "\n";
			}
		} else {
			$out .= $token;
		}
	}
	return $out;
}

/**
 * The kinds the plugin passes to `WPCPM_Institution_Audit::record(` and `::record_lead(` (a lead's rows, which
 * become a school's when the lead is promoted), found by reading the source, and the calls it could not read.
 *
 * Every call is read, whatever follows `record(`. A call's kind is a quoted literal (`'some_kind'`), a constant of
 * its own class (`self::LOG_RAISED`) or of another (`WPCPM_Institution_Audit::KIND_MEMBER_ADDED`, read from
 * that class's file in the sources). Anything else is a call the scan cannot read: an array held in a variable,
 * a kind held in one, a lookup, a constant it cannot find, no kind at all. That is a failure and not a skip,
 * unless the file is in `$allowed`, with the constants its kind can take (and the reason), which are then read as
 * written, so long as the file uses each of them; a listed constant nothing uses, and a listed file that has no
 * such call, fail as well.
 *
 * @param array $source  Base name of a file => its PHP source.
 * @param array $allowed Base name => `reason` and `constants` (the constant names a computed kind takes there).
 * @return array `kinds` (sorted, each once), `calls` (how many calls were found) and `unresolved` (each a
 *               "file: why" line; empty when every call was read).
 */
function written_kinds( array $source, array $allowed ) {
	$kinds      = array();
	$unresolved = array();
	$calls      = 0;
	$consts     = array();
	$clean      = array();

	foreach ( $source as $name => $code ) {
		$clean[ $name ] = code_without_comments( $code );
		preg_match_all( '/const\s+([A-Z][A-Z0-9_]*)\s*=\s*\'([^\']*)\'\s*;/', $clean[ $name ], $found, PREG_SET_ORDER );
		foreach ( $found as $c ) {
			$consts[ $name ][ $c[1] ] = $c[2];
		}
	}

	$computed = array();

	foreach ( $clean as $name => $code ) {
		if ( ! preg_match_all( '/WPCPM_Institution_Audit::record(?:_lead)?\(/', $code, $found, PREG_OFFSET_CAPTURE ) ) {
			continue;
		}

		foreach ( $found[0] as $call ) {
			++$calls;
			$head = substr( $code, $call[1] + strlen( $call[0] ), 600 );
			$why  = '';

			if ( ! preg_match( '/^\s*array\(/', $head ) ) {
				$why = 'the argument is not an inline array, so its kind cannot be read';
			} elseif ( ! preg_match( '/\'kind\'\s*=>\s*([^\n]+?),\s*\n/', $head, $k ) ) {
				$why = 'no kind line was found in the array';
			} elseif ( preg_match( '/^\'([^\']+)\'$/', trim( $k[1] ), $literal ) ) {
				$kinds[ $literal[1] ] = true;
			} elseif ( preg_match( '/^([A-Za-z_]+)::([A-Z][A-Z0-9_]*)$/', trim( $k[1] ), $ref ) ) {
				$file  = 'self' === $ref[1] ? $name : 'class-' . strtolower( str_replace( '_', '-', $ref[1] ) ) . '.php';
				$value = isset( $consts[ $file ][ $ref[2] ] ) ? $consts[ $file ][ $ref[2] ] : null;
				if ( null === $value ) {
					$why = 'the constant ' . trim( $k[1] ) . ' was not found';
				} else {
					$kinds[ $value ] = true;
				}
			} else {
				$why = 'the kind (' . trim( $k[1] ) . ') is not a literal or a constant';
			}

			if ( '' === $why ) {
				continue;
			}

			if ( isset( $allowed[ $name ] ) ) {
				$computed[ $name ] = true;
			} else {
				$unresolved[] = $name . ': ' . $why;
			}
		}
	}

	foreach ( $allowed as $name => $site ) {
		if ( empty( $computed[ $name ] ) ) {
			$unresolved[] = $name . ': listed as computing a kind, but no call there needs it';
			continue;
		}

		foreach ( $site['constants'] as $constant ) {
			if ( ! isset( $consts[ $name ][ $constant ] ) ) {
				$unresolved[] = $name . ': the listed constant ' . $constant . ' is not declared';
			} elseif ( false === strpos( $clean[ $name ], 'self::' . $constant ) ) {
				$unresolved[] = $name . ': the listed constant ' . $constant . ' is never used';
			} else {
				$kinds[ $consts[ $name ][ $constant ] ] = true;
			}
		}
	}

	$kinds = array_keys( $kinds );
	sort( $kinds );

	return array(
		'kinds'      => $kinds,
		'calls'      => $calls,
		'unresolved' => $unresolved,
	);
}

/** Every PHP file under a directory, as base name => source. */
function source_map( $dir ) {
	$map = array();
	foreach ( php_files_under( $dir ) as $file ) {
		$map[ basename( $file ) ] = (string) file_get_contents( $file );
	}
	return $map;
}

// The calls whose kind the scan cannot read off the call, each by file with the reason, and the constants the
// kind can be there. A kind that is computed is a variable (or a lookup) filled from constants of its own
// class; the scan takes those constants as written, and fails a constant that is declared and never used.
// Any other call it cannot read is a failure, so a new one is looked at by whoever adds it.
$computed_sites = array(
	'class-wpcpm-institution-invite.php'       => array(
		'reason'    => 'log() writes the row and each caller hands it a LOG_ constant',
		'constants' => array( 'LOG_SENT', 'LOG_RESENT' ),
	),
	'class-wpcpm-institution-student-form.php' => array(
		'reason'    => 'the kind is picked between two constants by what the correction changed',
		'constants' => array( 'KIND_EDIT', 'KIND_EXTEND' ),
	),
	'class-wpcpm-institution-students.php'     => array(
		'reason'    => 'the kind is looked up by the state written, in a map of constants',
		'constants' => array( 'KIND_GRADUATED', 'KIND_WITHDRAWN' ),
	),
);

// The scan against scratch sources, the way a mutation of the real tree would be read: each case is one file
// of PHP (and the file next to it, where a constant of another class is read).
$fixture = static function ( $code, array $allowed = array(), array $others = array() ) {
	return written_kinds( array_merge( array( 'class-wpcpm-fixture.php' => '<?php ' . $code ), $others ), $allowed );
};
$call    = static function ( $kind_line, $head = 'WPCPM_Institution_Audit::record( array(' ) {
	return "class WPCPM_Fixture {\n" . "\tconst LOG_NEVER = 'declared_never_passed';\n\tfunction f() {\n\t\t" . $head . "\n\t\t\t" . $kind_line . "\n\t\t\t'institution' => \$i,\n\t\t) );\n\t}\n}\n";
};

$r = $fixture( $call( "'kind'        => 'brand_new_kind'," ) );
ck( 'the scan collects a kind written as a quoted literal, and not a constant that is declared and never passed', array( $r['kinds'], $r['calls'], $r['unresolved'] ), array( array( 'brand_new_kind' ), 1, array() ) );

$r = $fixture( str_replace( 'function f()', "const LOG_OWN = 'own_kind';\n\tfunction f()", $call( "'kind'        => self::LOG_OWN," ) ), array(), array( 'class-other-class.php' => "<?php class Other_Class {\n\tconst KIND_THEIRS = 'their_kind';\n}\n" ) );
ck( 'and a constant of its own class', array( $r['kinds'], $r['unresolved'] ), array( array( 'own_kind' ), array() ) );

$r = $fixture( $call( "'kind'        => Other_Class::KIND_THEIRS," ), array(), array( 'class-other-class.php' => "<?php class Other_Class {\n\tconst KIND_THEIRS = 'their_kind';\n}\n" ) );
ck( 'and a constant of another class, read from that class\'s file', array( $r['kinds'], $r['unresolved'] ), array( array( 'their_kind' ), array() ) );

$unreadable = array(
	'an array held in a variable'     => $call( '', 'WPCPM_Institution_Audit::record( $args );' ),
	'a kind held in a variable'       => $call( "'kind'        => \$kind," ),
	'a kind that is a lookup'         => $call( "'kind'        => isset( \$kinds[ \$state ] ) ? \$kinds[ \$state ] : ''," ),
	'a constant of a class not there' => $call( "'kind'        => Missing_Class::KIND_NOPE," ),
	'a constant that is not there'    => $call( "'kind'        => self::LOG_NOT_DECLARED," ),
	'an array with no kind in it'     => $call( "'subject'     => '5'," ),
);
foreach ( $unreadable as $why => $code ) {
	$r = $fixture( $code );
	ck( 'a call the scan cannot read is a failure: ' . $why, array( $r['calls'], $r['kinds'], count( $r['unresolved'] ), 0 === strpos( (string) ( $r['unresolved'][0] ?? '' ), 'class-wpcpm-fixture.php: ' ) ), array( 1, array(), 1, true ) );
}

$r = $fixture( "// Passed to WPCPM_Institution_Audit::record( by every writer.\n/**\n * Calls WPCPM_Institution_Audit::record() once.\n */\nclass WPCPM_Fixture {\n\tfunction f() {\n\t\tWPCPM_Institution_Audit::record_sponsor( \$entry );\n\t\tWPCPM_Institution_Audit::record_program( \$entry );\n\t}\n}\n" );
ck( 'a comment that names record( is not a call, and neither are record_sponsor( and record_program(', array( $r['calls'], $r['kinds'], $r['unresolved'] ), array( 0, array(), array() ) );

$r = $fixture( $call( "'kind'        => 'a_lead_kind',", 'WPCPM_Institution_Audit::record_lead( array(' ) );
ck( 'a call to record_lead( is read as record( is, since a promoted lead\'s rows are its school\'s', array( $r['kinds'], $r['calls'], $r['unresolved'] ), array( array( 'a_lead_kind' ), 1, array() ) );

$computed = "class WPCPM_Fixture {\n\tconst LOG_A = 'a_one';\n\tconst LOG_B = 'b_two';\n\tconst LOG_C = 'c_three';\n\tfunction f() {\n\t\tself::log( self::LOG_A );\n\t\tself::log( self::LOG_B );\n\t}\n\tfunction log( \$kind ) {\n\t\tWPCPM_Institution_Audit::record( array(\n\t\t\t'kind'        => \$kind,\n\t\t) );\n\t}\n}\n";
$allowed  = array( 'class-wpcpm-fixture.php' => array( 'reason' => 'log() is handed a constant', 'constants' => array( 'LOG_A', 'LOG_B' ) ) );
$r        = $fixture( $computed, $allowed );
ck( 'a computed kind is read when the file is listed with the constants it takes, and no other constant of the file counts', array( $r['kinds'], $r['unresolved'] ), array( array( 'a_one', 'b_two' ), array() ) );
$r = $fixture( str_replace( "\t\tself::log( self::LOG_B );\n", '', $computed ), $allowed );
ck( 'but a listed constant that nothing uses fails, so a kind no longer written is not counted as written', array( count( $r['unresolved'] ), false !== strpos( (string) ( $r['unresolved'][0] ?? '' ), 'LOG_B' ) ), array( 1, true ) );
$r = $fixture( $call( "'kind'        => 'plain_literal'," ), $allowed );
ck( 'and a listed file that no longer computes a kind fails too, so the list does not outlive its reason', array( $r['kinds'], count( $r['unresolved'] ) ), array( array( 'plain_literal' ), 1 ) );
$r = $fixture( $computed, array( 'class-wpcpm-gone.php' => array( 'reason' => 'x', 'constants' => array( 'LOG_A' ) ) ) );
ck( 'and so does a listed file the tree does not have, beside the unlisted call it leaves unread', count( $r['unresolved'] ), 2 );

$scan    = written_kinds( source_map( __DIR__ . '/../includes' ), $computed_sites );
$written = $scan['kinds'];
$listed  = array_values( array_diff( $kinds, $retired ) );
sort( $listed );
$generic = WPCPM_Institution_History::sentence( array( 'kind' => 'a_kind_nothing_writes', 'message' => '' ) );

ck( 'every call to record( in includes/ is read: none is left whose kind cannot be told, and the calls are found', array( $scan['unresolved'], $scan['calls'] > 25 ), array( array(), true ) );
ck( 'the source of includes/ passes 38 kinds to record( and record_lead(', count( $written ), 38 );
ck( 'every kind it passes is in this suite\'s list, so a new one is a line here before it reaches a row', array_values( array_diff( $written, $listed ) ), array() );
ck( 'and every kind in the list but the two retired ones is passed there, so a kind renamed or dropped fails here', array_values( array_diff( $listed, $written ) ), array() );
ck(
	'every kind it passes has words of its own, and not the sentence that names nothing',
	array_values(
		array_filter(
			$written,
			static function ( $kind ) use ( $generic, $stored_data ) {
				$words = WPCPM_Institution_History::sentence( array( 'kind' => $kind, 'message' => '', 'data' => isset( $stored_data[ $kind ] ) ? $stored_data[ $kind ] : array() ) );
				return $words === $generic;
			}
		)
	),
	array()
);
ck( 'the two retired kinds keep their words, for the rows an older site holds', array( $worded['note_added'] === $generic, $worded['note_deleted'] === $generic ), array( false, false ) );

echo "\n=== Who ===\n";

ck( 'an account is its display name', WPCPM_Institution_History::who( array( 'actor' => 7 ) ), 'Test Member' );
ck( 'the system is the site', array( WPCPM_Institution_History::who( array( 'actor' => 0 ) ), WPCPM_Institution_History::who( array() ) ), array( 'The site', 'The site' ) );
ck( 'an account that is gone is a removed account', WPCPM_Institution_History::who( array( 'actor' => 4040 ) ), 'A removed account' );
ck( 'an account with no display name is its login', WPCPM_Institution_History::who( array( 'actor' => 8 ) ), 'login-only' );
ck( 'who() returns text, not markup', WPCPM_Institution_History::who( array( 'actor' => 9 ) ), '<script>alert(1)</script>Bold "Q" & Co' );

echo "\n=== The section keeps the modules' rhythm on the WPCredits theme ===\n";

// On `.wpc-institution-page` the theme gives every `.wpcpm-module` a hairline over its title, 20px of
// top padding and 22px from the module above, and cards inside a module margin 0 and 10px apart
// (assets/css/dashboard.css of the theme, `.wpc-institution-page .wpcpm-module` and the three rules
// after it). The section is not a module (the script that arranges the modules would collect it), so
// the plugin's stylesheet carries the same values for it, with the theme's own soft line, #ededed, as
// the fallback. Parsed rather than matched as text, so the check reads values and not spacing.
$stylesheet = (string) file_get_contents( __DIR__ . '/../assets/css/institution.css' );
$rules      = array();
foreach ( explode( '}', preg_replace( '#/\*.*?\*/#s', '', $stylesheet ) ) as $chunk ) {
	if ( false === strpos( $chunk, '{' ) ) {
		continue;
	}

	list( $selectors, $body ) = explode( '{', $chunk, 2 );

	foreach ( explode( ',', $selectors ) as $selector ) {
		$selector = trim( preg_replace( '/\s+/', ' ', $selector ) );

		foreach ( array_filter( array_map( 'trim', explode( ';', $body ) ) ) as $declaration ) {
			list( $property, $value ) = array_map( 'trim', explode( ':', $declaration, 2 ) );

			$rules[ $selector ][ $property ] = trim( preg_replace( '/\s+/', ' ', $value ) );
		}
	}
}

$page    = '.wpc-institution-page .wpcpm-institution__admin';
$section = isset( $rules[ $page ] ) ? $rules[ $page ] : array();
$cards   = isset( $rules[ $page . ' > .wpcpm-institution__card' ] ) ? $rules[ $page . ' > .wpcpm-institution__card' ] : array();
$gap     = isset( $rules[ $page . ' > .wpcpm-institution__card + .wpcpm-institution__card' ] ) ? $rules[ $page . ' > .wpcpm-institution__card + .wpcpm-institution__card' ] : array();


echo "\n=== For Administrators on the parts (Institution Dashboard, Task 22) ===\n";

// The two cards are the card shell's, its title through the parts' fold head, which draws the icons' chevron; the
// sanitizer and the address escaper are core's, as the other card suites stand them in.
require_once __DIR__ . '/../includes/class-wpcpm-icons.php';
require_once __DIR__ . '/../includes/class-wpcpm-form-errors.php';
require_once __DIR__ . '/../includes/class-wpcpm-ui.php';
require_once __DIR__ . '/../includes/class-wpcpm-dashboard-card.php';
if ( ! function_exists( 'esc_url' ) ) {
	function esc_url( $url ) { return htmlspecialchars( (string) $url, ENT_QUOTES ); }
}
if ( ! function_exists( 'sanitize_html_class' ) ) {
	function sanitize_html_class( $c, $f = '' ) { $c = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $c ); return '' === $c ? (string) $f : $c; }
}
if ( ! function_exists( 'is_admin' ) ) {
	function is_admin() { return false; }
}

// The layout's cases: an application with a 40-character word, a 48-character address, a web address and an answer
// the record holds blank; a history of twelve rows by an account whose name is a 40-character word.
$t22_answers  = 'recTWENTYTWOANS01';
$t22_long     = 'Exampleanswerforappliedwebengineeringxyz';
$t22_email    = 'averyveryveryverylongmailboxname1234@example.org';
$t22_name     = 'Exampleadministratorwithaverylongname123';
$t22_history  = 'recTWENTYTWOHIS01';
$GLOBALS['users'][11] = new WP_User( 11, $t22_name, 'longname' );
WPCPM_Institution_Record::fill_empty(
	$t22_answers,
	array(
		'contact_role'      => $t22_long,
		'student_languages' => array( 'English', 'Polish', 'Spanish', 'Portuguese', 'Romanian', 'Ukrainian' ),
		'signer_name'       => $t22_email,
		'credits_page'      => 'https://example.test/a-page-about-wordpress-credits-at-our-school',
	)
);
// An answer kept blank, as an older record may hold one: written to the record's own meta, as `fill_empty()` never writes one.
foreach ( $GLOBALS['pmeta'] as $t22_post => $t22_meta ) {
	if ( isset( $t22_meta[ WPCPM_Institution_Record::META_ANSWERS ]['signer_name'] ) && $t22_email === $t22_meta[ WPCPM_Institution_Record::META_ANSWERS ]['signer_name'] ) {
		$GLOBALS['pmeta'][ $t22_post ][ WPCPM_Institution_Record::META_ANSWERS ]['signer_title'] = '  ';
	}
}
audit_row( $t22_history, 'member_added', 'Added.', 11, array( 'user' => 11, 'how' => 'invite', 'invite' => 1, 'readded' => false ) );
for ( $n = 1; $n <= 10; $n++ ) {
	audit_row( $t22_history, 'invite_sent', sprintf( 'An invitation went to person%02d@example.test.', $n ), 11 );
}
audit_row( $t22_history, 'invite_accepted', '', 0 );

ck( 'the fixture\'s long words are as long as the layout asks', array( strlen( $t22_long ), strlen( $t22_email ), strlen( $t22_name ), WPCPM_Mentors_Sync::is_record_id( $t22_answers ), WPCPM_Mentors_Sync::is_record_id( $t22_history ) ), array( 40, 48, 40, true, true ) );

/**
 * The section for one record under a surface: '' (none named), 'off' (the Institution Dashboard named, its switch as it
 * ships), 'parts' (the Institution Dashboard named and live), or another surface's name with the Institution Dashboard
 * live.
 *
 * @param string $record  The record.
 * @param string $surface The surface.
 * @return string
 */
function t22_render( $record, $surface ) {
	if ( '' !== $surface ) {
		if ( 'off' !== $surface ) {
			WPCPM_UI::set_live( array( 'administrator', 'institution' ) );
		}
		WPCPM_UI::enter( in_array( $surface, array( 'off', 'parts' ), true ) ? 'institution' : $surface );
	}
	try {
		return WPCPM_Institution_History::render( $record );
	} finally {
		if ( '' !== $surface ) {
			WPCPM_UI::leave();
			WPCPM_UI::set_live( null );
		}
	}
}

/**
 * The words a reader sees, a word each, sorted as strings: sorted as they come, words equal as
 * numbers ("04", "4") keep their order only from PHP 8.0, so the digests would differ before it.
 */
function t22_words( $html ) {
	$text = html_entity_decode( strip_tags( str_replace( array( '<wbr>', '<' ), array( '', ' <' ), (string) $html ) ), ENT_QUOTES, 'UTF-8' );
	preg_match_all( '/[\p{L}\p{N}]+/u', $text, $m );
	$words = array_values( array_unique( $m[0] ) );
	sort( $words, SORT_STRING );
	return $words;
}

$t22_records = array(
	'krakow'    => $krakow,
	'older'     => $older,
	'empty'     => $empty,
	'crowded'   => $crowded,
	'full'      => $full,
	'revoked'   => $revoked,
	'escaping'  => $escaping,
	'sponsored' => $sponsored,
	'stopped'   => $stopped_id,
	'answers'   => $t22_answers,
	'history'   => $t22_history,
);

// Digests of each record's section as the class at 68d6c986 draws it (T22_PRINT=1 prints them), before the parts.
// 'escaping' retaken in fix round 1, from the class at 68d6c986, once its name held a double quote and an ampersand too.
// The words the old section said for each record, its heading and lede left out (the view's head says them), read from
// the class at db850661 (the last commit that drew it) before it was deleted (Task 23): digests of the sorted words.
// Sorted as strings since December 2026, so the order is the same on every PHP version: eight retaken from the same
// words, which the digests of their earlier order matched on PHP 8.5 (the other three do not move).
const T22_OLD_WORDS = array(
	'krakow'    => '5454d86d79ddac296520dee4ba77cd48',
	'older'     => 'b68de00181cb8ac6b704c65e5feb0b03',
	'empty'     => '9f3afd23266a6dd766d6726c3ed72908',
	'crowded'   => 'e2d480811140430f95509b51ea877fd5',
	'full'      => 'c925cc3d94af9de61a99c610399fd3f2',
	'revoked'   => '08f0db0c3e77d76fc09f92a2b7f8701f',
	'escaping'  => '41bb003828fb6e8a1386df22dea68178',
	'sponsored' => '72f9ee92f85556c0d8e90b5df55a1228',
	'stopped'   => 'de86ef0596bff871c821f3624cdced0d',
	'answers'   => 'b91568d7c95513cb15a26e26422d72a2',
	'history'   => 'ba1391156b9f91dc922f340e928d9d97',
);

$t22_new = array_map( static function ( $record ) { return t22_render( $record, 'parts' ); }, $t22_records );
// Each record on its own line (Task 23, fix round 1, S5): the twelve rows, newest first, each sentence with its own
// moment and its own actor. Read off the fixture by hand: ten invitations a minute apart after the long-named
// Administrator was added, then the site accepting an invitation.
$t22_rows_want = array( 'An invitation to act for this institution was accepted. | September 4, 2025 9:04 pm; The site | ' );
for ( $t22_n = 10; $t22_n >= 1; $t22_n-- ) {
	$t22_rows_want[] = sprintf( 'An invitation went to person%02d@example.test. | September 4, 2025 %s pm; Exampleadministratorwithaverylongname123 | ', $t22_n, gmdate( 'g:i', gmmktime( 20, 53 + $t22_n, 0, 9, 4, 2025 ) ) );
}
$t22_rows_want[] = 'Exampleadministratorwithaverylongname123 was added as a member. How this access was given was not recorded. | September 4, 2025 8:53 pm; Exampleadministratorwithaverylongname123 | ';
ck( 'each of the twelve records reads its own moment and its own actor on its own line, newest first', wpcpm_list_rows( $t22_new['history'] ), $t22_rows_want );
// The whole view on the real section (Task 23, fix round 1): every record's For Administrators section, under the
// view's own head (`bin/stubs/view-faults.php`).
ck( 'the whole For Administrators view on the real section, every record: one H1, the headings in order, no id twice, the lede once, no title again', array( wpcpm_view_faults_of( 'For Administrators', $t22_new ), count( array_filter( array_map( 'trim', $t22_new ) ) ) ), array( array(), count( $t22_new ) ) );
if ( getenv( 'T22_PRINT' ) ) {
	echo $t22_new['answers'], "\n", $t22_new['history'], "\n";
}
$t22_a = $t22_new['answers'];
$t22_h = $t22_new['history'];

ck(
	'on the parts: the menu says "For Administrators" and the view\'s lede "Only Administrators see this section." once, so the section prints neither; its anchor stays, around two cards',
	array(
		0 === strpos( $t22_new['krakow'], '<div id="wpcpm-for-administrators">' ),
		substr( $t22_new['krakow'], -6 ),
		strpos( $t22_new['krakow'], 'Only Administrators see this section.' ),
		strpos( $t22_new['krakow'], '>For Administrators<' ),
		preg_match( '/wpcpm-institution__|wpcpm-group|wpcpm-student__|wpcpm-admin-answers__|wpcpm-admin-history__/', $t22_new['krakow'] ),
	),
	array( true, '</div>', false, false, 0 )
);
ck(
	'the two cards keep their keys and anchors, drawn open on the parts\' card fold: From the application, then History',
	array(
		preg_match_all( '/<section class="wpcpm-ui-fold-card" id="(wpcpm-admin-answers|wpcpm-admin-history)"><details class="wpcpm-ui-fold" open><summary class="wpcpm-ui-fold__head"><h3 class="wpcpm-ui-fold__title"(?: id="wpcpm-admin-answers-title")?>([^<]+)<\/h3>/', $t22_new['krakow'], $t22_cards ),
		$t22_cards[1],
		$t22_cards[2],
	),
	array( 2, array( 'wpcpm-admin-answers', 'wpcpm-admin-history' ), array( 'From the application', 'History' ) )
);
ck(
	'From the application is the key and value table: each question answered a row header in the label column, in the form\'s order, a blank answer skipped as the live version skips it (Task 28, W3)',
	array(
		substr_count( $t22_a, '<table class="wpcpm-ui-table wpcpm-ui-table--keyvalue wpcpm-ui-table--two" role="table" aria-labelledby="wpcpm-admin-answers-title">' ),
		preg_match_all( '/<th scope="row" role="rowheader" class="wpcpm-ui-cell--text">([^<]+)<\/th>/', $t22_a, $t22_labels ),
		$t22_labels[1],
	),
	array( 1, 4, array( 'Their role at the institution', 'In which languages do your students study?', 'Who will sign the agreement for the institution?', 'Your page about WordPress Credits' ) )
);
ck(
	'an answer: a 40-character word as typed, which the key and value table breaks where it would overflow (no `<wbr>`, fix round 1); an address and a web address token cells, printed as today with no link; the languages joined; a blank answer not drawn at all (Task 28, W3)',
	array(
		false !== strpos( $t22_a, '<td class="wpcpm-ui-cell--text" role="cell">' . $t22_long . '</td>' ),
		false !== strpos( $t22_a, '<td class="wpcpm-ui-cell--token" role="cell">' . $t22_email . '</td>' ),
		false !== strpos( $t22_a, '<td class="wpcpm-ui-cell--token" role="cell">https://example.test/a-page-about-wordpress-credits-at-our-school</td>' ),
		false !== strpos( $t22_a, '<td class="wpcpm-ui-cell--text" role="cell">English, Polish, Spanish, Portuguese, Romanian, Ukrainian</td>' ),
		false !== strpos( $t22_a, 'Not recorded' ) || false !== strpos( $t22_a, 'wpcpm-ui-cell--empty' ),
		strpos( $t22_a, '<a ' ),
	),
	array( true, true, true, true, false, false )
);
ck(
	'History is a list of rows, the facts under: each sentence, then the moment whole in a time element and who, a long name as typed (the sheet breaks it; fix round 1)',
	array(
		substr_count( $t22_h, '<ul class="wpcpm-ui-list wpcpm-ui-list--under">' ),
		preg_match_all( '/<li class="wpcpm-ui-list__row">/', $t22_h ),
		false !== strpos( $t22_h, '<li class="wpcpm-ui-list__row"><div class="wpcpm-ui-list__line"><span class="wpcpm-ui-list__name">An invitation to act for this institution was accepted.</span>' ),
		preg_match_all( '/<span class="wpcpm-ui-list__facts"><span class="wpcpm-ui-item__fact"><time datetime="[0-9T:+-]+"><span class="wpcpm-ui-whole">[^<]+<\/span><\/time><\/span><span class="wpcpm-ui-item__fact">' . $t22_name . '<\/span><\/span>/', $t22_h ),
		false !== strpos( $t22_h, '<span class="wpcpm-ui-list__name">' . $t22_name . ' was added as a member.' ),
		false !== strpos( $t22_h, '<span class="wpcpm-ui-item__fact">The site</span>' ),
		strpos( $t22_h, '&middot;' ),
	),
	array( 1, 12, true, 11, true, true, false )
);
ck(
	'the newest twenty and the paging line, after the list; nothing kept and nothing recorded each the list\'s one muted line',
	array(
		preg_match_all( '/<li class="wpcpm-ui-list__row">/', $t22_new['crowded'] ),
		false !== strpos( $t22_new['crowded'], '</ul><nav class="wpcpm-ui-paging"' ),
		false !== strpos( $t22_new['empty'], '<p class="wpcpm-ui-list__empty">Nothing kept from the application.</p>' ),
		false !== strpos( $t22_new['empty'], '<p class="wpcpm-ui-list__empty">Nothing has been recorded for this institution yet.</p>' ),
		strpos( $t22_new['empty'], '<table' ),
		strpos( $t22_new['empty'], '<ul' ),
	),
	array( 20, true, true, true, false, false )
);

// Who sees what does not move: the same policy question before anything is read, on both branches.
$t22_reads      = array();
$GLOBALS['can'] = false;
foreach ( array( '', 'off', 'parts' ) as $t22_surface ) {
	$GLOBALS['get_posts_calls'] = 0;
	$t22_reads[ $t22_surface ]  = array( t22_render( $krakow, $t22_surface ), $GLOBALS['get_posts_calls'] );
}
$GLOBALS['can'] = true;
ck( 'without the capability nothing is drawn and nothing is read, on either branch', $t22_reads, array( '' => array( '', 0 ), 'off' => array( '', 0 ), 'parts' => array( '', 0 ) ) );
ck( 'and an ID that is no record is handed nothing on the parts either', array( t22_render( 'not-a-record', 'parts' ), t22_render( '', 'parts' ) ), array( '', '' ) );

// The same facts on both branches: today's heading and lede are the view's head on the parts; a blank answer is left out
// on both, as today's list leaves it out (Task 28, W3).
$t22_same = array();
foreach ( $t22_records as $t22_key => $t22_record ) {
	// The old section drew a hundred at once and said so: the same hundred on one page, its paging line read as that line.
	$_GET      = array( 'wpcpm_history_rows' => '100' );
	$t22_long  = in_array( $t22_key, array( 'crowded', 'full' ), true ) ? preg_replace( '~<nav class="wpcpm-ui-paging".*?</nav>~s', 'crowded' === $t22_key ? '<p class="wpcpm-ui-intro wpcpm-ui-intro--muted">Showing the latest 100.</p>' : '', t22_render( $t22_record, 'parts' ) ) : $t22_new[ $t22_key ];
	$_GET      = array();
	$t22_words = t22_words( $t22_long );
	$t22_same[ $t22_key ] = md5( serialize( $t22_words ) );
}
ck(
	'the parts say the old section\'s words for every record, exactly, the blank answer\'s row left out as there',
	$t22_same,
	T22_OLD_WORDS
);

ck(
	'a name, a sentence and an answer holding a tag, a quote and an ampersand are escaped once',
	array(
		array( strpos( $t22_new['escaping'], '<script' ), preg_match( '/&amp;(amp|lt|gt|quot);/', $t22_new['escaping'] ), false !== strpos( str_replace( '<wbr>', '', $t22_new['escaping'] ), '&lt;script&gt;alert(1)&lt;/script&gt;Bold &quot;Q&quot; &amp; Co' ), false !== strpos( str_replace( '<wbr>', '', $t22_new['escaping'] ), '&lt;script&gt;alert(1)&lt;/script&gt; &amp; &quot;quoted&quot;' ) ),
	),
	array( array( false, 0, true, true ) )
);

ck(
	'one helper per rule: the section reads the answers through `answers()`, the rows through `entries()`, a row\'s facts through `row_facts()`, and the empty lines through their words',
	array_map(
		static function ( $helper ) {
			return substr_count( (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-institution-history.php' ), 'self::' . $helper . '(' ) >= 1;
		},
		array( 'answers' => 'answers', 'row_facts' => 'row_facts', 'nothing_kept' => 'nothing_kept', 'nothing_recorded' => 'nothing_recorded' )
	),
	array( 'answers' => true, 'row_facts' => true, 'nothing_kept' => true, 'nothing_recorded' => true )
);

// Fix round 1, point 2: `breakable()` is for a data table's cell. A sentence holding a 24-character address keeps it
// whole, and nothing the parts draw here carries a break opportunity of its own.
$t22_address = 'abcdefgh1234@example.org';
audit_row( 'recTWENTYTWOADDR1', 'invite_sent', 'An invitation went to ' . $t22_address . '.', 7 );
$t22_addressed = t22_render( 'recTWENTYTWOADDR1', 'parts' );
ck(
	'fix round 1: a History sentence holding a 24-character address prints it whole, no `<wbr>`; no drawing on the parts holds one',
	array( strlen( $t22_address ), false !== strpos( $t22_addressed, '<span class="wpcpm-ui-list__name">An invitation went to ' . $t22_address . '.</span>' ), substr_count( $t22_addressed . implode( '', $t22_new ), '<wbr>' ) ),
	array( 24, true, 0 )
);

if ( function_exists( 'wpcpm_layout_keep' ) ) {
	wpcpm_layout_keep( 'For Administrators: a sentence holding a 24-character address', $t22_addressed );
	foreach ( array( 'answers' => 'the application with long answers, a blank one', 'history' => 'twelve rows, a 40-character name', 'empty' => 'nothing kept, nothing recorded', 'krakow' => 'three rows', 'escaping' => 'hostile words', 'crowded' => 'the latest hundred' ) as $t22_key => $t22_case ) {
		wpcpm_layout_keep( 'For Administrators: ' . $t22_case, $t22_new[ $t22_key ] );
	}
}

echo "\n=== House rules ===\n";

$source = (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-institution-history.php' );
ck( 'no em or en dash in the class', preg_match( '/\x{2013}|\x{2014}/u', $source ), 0 );
ck( 'no em or en dash in this suite', preg_match( '/\x{2013}|\x{2014}/u', (string) file_get_contents( __FILE__ ) ), 0 );
ck( 'the class writes nothing: no option, no post, no meta, no hook', preg_match( '/update_option|add_option|wp_insert_post|update_post_meta|add_action|add_filter|register_rest_route|wp_send_json/', $source ), 0 );

echo "\n" . ( $fail ? "$fail FAILURE(S)\n" : "ALL PASS\n" );
exit( $fail ? 1 : 0 );
