<?php
/**
 * The Offers and codes view of the Administrator Dashboard (1.123.143): what the wp-admin Sponsors screen's Offers and codes
 * tab held, as a list that narrows, with a page for each offer.
 *
 * - **What can be claimed today is first**, and every other state is one press away with its count.
 * - **A person who asks about a code is found by name or address**, with the offer, the day and what became of the code.
 * - **No page draws a whole code**: its last four characters tell one from another.
 * - **An offer is two pages, Offer and Who claimed**, each with its own address, and a link opens the one it is about.
 * - **Void and Create the first offer are the tab's own handlers**, and a press comes back where it was made.
 *
 * The offers, their codes, the claims, the companies and both handlers are the plugin's own; the dashboard's addresses and
 * the audit log are stand-ins.
 *
 * Run: php bin/test-sponsor-offers-view.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

/*
 * The shared stand-in with its `get_posts()` renamed: the offers and the companies ask for a post by a meta value, by a list
 * of statuses and by a key that is only there, which it does not model.
 */
$wpcpm_stub_text = (string) file_get_contents( __DIR__ . '/stubs/mentor-applications.php' );
$wpcpm_stub_text = str_replace( '__DIR__', var_export( __DIR__ . '/stubs', true ), (string) preg_replace( '/\A<\?php/', '', $wpcpm_stub_text ) );
eval( str_replace( 'function get_posts(', 'function wpcpm_stub_get_posts(', $wpcpm_stub_text ) ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- The shared stand-in, one function renamed.
unset( $wpcpm_stub_text );
require_once __DIR__ . '/stubs/options-lock-wpdb.php';
require_once __DIR__ . '/stubs/plain-address.php';
require_once __DIR__ . '/stubs/sponsor-card-url.php';

/** The posts of a type, by statuses and meta, the oldest first or in the order asked. */
function get_posts( $args = array() ) {
	$out = array();
	foreach ( $GLOBALS['posts'] as $id => $post ) {
		$status = (array) ( $args['post_status'] ?? 'any' );
		if ( $post->post_type !== $args['post_type'] || ( array( 'any' ) !== $status && ! in_array( $post->post_status, $status, true ) ) || ( isset( $args['name'] ) && $post->post_name !== $args['name'] ) ) { continue; }
		$clauses = (array) ( $args['meta_query'] ?? array() );
		if ( isset( $args['meta_key'] ) ) { $clauses[] = array( 'key' => $args['meta_key'] ) + ( array_key_exists( 'meta_value', $args ) ? array( 'value' => $args['meta_value'] ) : array( 'compare' => 'EXISTS' ) ); }
		foreach ( $clauses as $clause ) {
			$has = isset( $GLOBALS['pmeta'][ $id ][ $clause['key'] ] );
			if ( ! $has || ( 'EXISTS' !== ( $clause['compare'] ?? '=' ) && (string) $clause['value'] !== (string) get_post_meta( $id, $clause['key'], true ) ) ) { continue 2; }
		}
		$out[ $id ] = $post;
	}
	ksort( $out );
	$out = 'DESC' === ( $args['order'] ?? 'DESC' ) ? array_reverse( $out, true ) : $out;
	$out = ( $args['numberposts'] ?? 5 ) > 0 ? array_slice( $out, 0, (int) $args['numberposts'], true ) : $out;
	return 'ids' === ( $args['fields'] ?? '' ) ? array_keys( $out ) : array_values( $out );
}
function is_admin() { return false; }
function wp_get_referer() { return 'https://example.test/administrator-dashboard/'; }
function wp_referer_field( $echo = true ) { return '<input type="hidden" name="_wp_http_referer" value="/administrator-dashboard/" />'; }
function _x( $text, $context, $domain = null ) { return $text; }
function wp_register_style( ...$args ) { return true; }
function wp_enqueue_style( ...$args ) { return true; }
function wp_register_script( ...$args ) { return true; }
function wp_enqueue_script( ...$args ) { return true; }
function wp_style_is( ...$args ) { return true; }
function wp_script_is( ...$args ) { return true; }
function wp_salt( $scheme = 'auth' ) { return 'a-salt-for-the-suite'; }
function sanitize_title( $title ) { return trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( (string) $title ) ), '-' ); }
function wp_unique_post_slug( $slug, ...$args ) { return $slug; }
function cache_users( $ids ) { $GLOBALS['cached'][] = count( $ids ); }
function wp_prime_option_caches( $names ) { $GLOBALS['primed'][] = count( $names ); }
function wp_nonce_ays( $action ) { wp_die( 'expired' ); }
/** A list in words, as WordPress joins one. */
function wp_sprintf( $pattern, ...$args ) {
	$list = array_values( (array) $args[0] );
	$last = array_pop( $list );
	return array() === $list ? (string) $last : implode( ', ', $list ) . ( count( $list ) > 1 ? ', and ' : ' and ' ) . $last;
}

class WPCPM_Settings {
	public static function get() { return $GLOBALS['settings']; }
	public static function get_value( $key, $fallback = null ) { return $GLOBALS['settings'][ $key ] ?? $fallback; }
}
class WPCPM_Institution_Audit {
	const GROUND_MANAGER = 'manager';
	const GROUND_MEMBER  = 'member';
	const GROUND_SYSTEM  = 'system';
	const EVIDENCE_INDEX = 'index';
	public static function record_sponsor( array $entry ) { $GLOBALS['audit'][] = $entry; return count( $GLOBALS['audit'] ); }
}
class WPCPM_Mentors_Sync { public static function is_record_id( $value ) { return 1 === preg_match( '/^rec[A-Za-z0-9]{14}\z/', (string) $value ); } }
/** Whether the companies' move to the site is complete. */
class WPCPM_Sponsors_Migration { public static function report() { return array( 'complete' => $GLOBALS['moved'] ); } }
class WPCPM_Sponsors_Dashboard {
	const FLASH = 'sponsor_dashboard';
	public static function page_url() { return 'https://example.test/sponsor-dashboard/'; }
	public static function card_url( $card, $record = '', $item = '' ) { return wpcpm_test_sponsor_card_url( self::page_url(), $card, $record, $item ); }
}
/** The dashboard's addresses. */
class WPCPM_Administrators_Dashboard {
	const VIEW_ARG            = 'wpcpm_view';
	const VIEW_SPONSOR_OFFERS = 'sponsor-offers';
	const ARG_SPONSOR         = 'wpcpm_sponsor';
	const ARG_INSTITUTION     = 'wpcpm_institution';
	public static function page_url() { return 'https://example.test/administrator-dashboard/'; }
	public static function is_view( $view ) { return in_array( $view, array( 'sponsors', 'sponsor-offers' ), true ); }
	public static function view_url( $view ) { return wpcpm_test_view_address( self::page_url() . '?wpcpm_view=' . $view, (string) $view ); }
	public static function show_arg( $view ) { return 'sponsor-offers' === $view ? 'wpcpm_sponsor_offers_show' : ''; }
	public static function asked_card_url( $card, array $args = array(), $anchor = '' ) { return self::page_url() . '?wpcpm_card=' . $card . '#' . $anchor; }
}

foreach ( array(
	'class-wpcpm-lock.php',
	'class-wpcpm-roles.php',
	'class-wpcpm-request.php',
	'class-wpcpm-flash.php',
	'class-wpcpm-ceiling.php',
	'class-wpcpm-refusal-meter.php',
	'class-wpcpm-secret.php',
	'class-wpcpm-field-value.php',
	'class-wpcpm-typed-text.php',
	'class-wpcpm-form-errors.php',
	'class-wpcpm-dates.php',
	'class-wpcpm-icons.php',
	'class-wpcpm-dashboards.php',
	'class-wpcpm-ui.php',
	'class-wpcpm-dashboard-card.php',
	'class-wpcpm-list-state.php',
	'class-wpcpm-return.php',
	'class-wpcpm-screen-tabs.php',
	'modules/class-wpcpm-module.php',
	'modules/class-wpcpm-sync-module.php',
	'modules/trait-wpcpm-accounts-screen.php',
	'modules/class-wpcpm-sponsors-index.php',
	'modules/class-wpcpm-sponsor-members.php',
	'modules/class-wpcpm-sponsor-policy.php',
	'modules/class-wpcpm-sponsor-roster.php',
	'modules/class-wpcpm-sponsor-codes.php',
	'modules/class-wpcpm-sponsor-offers.php',
	'modules/class-wpcpm-sponsor-claims.php',
	'modules/class-wpcpm-sponsors.php',
	'modules/class-wpcpm-sponsors-view.php',
	'modules/class-wpcpm-sponsor-record-view.php',
	'modules/class-wpcpm-sponsor-offers-view.php',
) as $file ) {
	require_once dirname( __DIR__ ) . '/includes/' . $file;
}
require_once __DIR__ . '/stubs/list-helpers.php';

class_alias( 'WPCPM_Sponsor_Offers_View', 'View' );
class_alias( 'WPCPM_Sponsor_Offers', 'Offers' );
class_alias( 'WPCPM_Sponsor_Codes', 'Codes' );

const HERE    = 'https://example.test/administrator-dashboard/?wpcpm_view=sponsor-offers';
const SHOW    = 'wpcpm_sponsor_offers_show';
const FIND    = 'wpcpm_sponsor_offers_find';
const COMPANY = 'wpcpm_sponsor_offers_company';
const ONE     = 'wpcpm_sponsor_offers_one';
const PART    = 'wpcpm_sponsor_offers_part';
/** Two companies the site made and one that came with the move, whose key keeps its capitals. */
const HOSTING = 'spoEXAMPLEhost001';
const PLUGINS = 'recEXAMPLEPLUG001';
const THEMES  = 'spoEXAMPLEthem001';

$fails = 0;
$total = 0;

/** One check. */
function ck( $what, $got, $want ) {
	global $fails, $total;
	++$total;
	if ( $got === $want ) { echo "  ok   $what\n"; return; }
	++$fails;
	echo "  FAIL $what\n       got  " . json_encode( $got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n       want " . json_encode( $want, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n";
}
function has( $haystack, $needle ) { return false !== strpos( (string) $haystack, $needle ); }
function plain( $html ) { return trim( (string) preg_replace( array( '/\s+/', '/ (?=[.,])/' ), array( ' ', '' ), html_entity_decode( strip_tags( str_replace( array( '<wbr>', '<' ), array( '', ' <' ), (string) $html ) ), ENT_QUOTES ) ) ); }
/** The fields a form posts, as a browser names and fills them. */
function as_drawn( $html ) {
	$out = array();
	preg_match_all( '#<input type="hidden"[^>]*name="([^"]+)" value="([^"]*)"#', $html, $m, PREG_SET_ORDER );
	foreach ( $m as $one ) { $out[ html_entity_decode( $one[1], ENT_QUOTES ) ] = html_entity_decode( $one[2], ENT_QUOTES ); }
	return $out;
}
/** A company of the store, and the account that acts for it. */
function a_company( $key, $name, $status = 'Approved', $account = 0, $test = false ) {
	WPCPM_Sponsors_Index::write( array( $key => array_merge( WPCPM_Sponsors_Index::empty_row(), array( 'name' => $name, 'status' => $status, 'test' => $test ) ) ), 0 );
	if ( $account > 0 ) { an_account( $account, 'Example Person of ' . $name, 'person' . $account . '@example.test', array( 'wpcpm_sponsor' ), array( WPCPM_Sponsor_Members::META_RECORD_ID => $key, WPCPM_Sponsor_Members::META_ACTIVE => 1 ) ); }
}
/** An offer in a state, made on a day, with its codes. */
function an_offer( $record, $title, $state = 'live', $day = '2026-12-01', array $more = array() ) {
	$id = wp_insert_post( array( 'post_type' => Offers::POST_TYPE, 'post_status' => 'private', 'post_title' => $title ) );
	$GLOBALS['posts'][ $id ]->post_date     = $day . ' 12:00:00';
	$GLOBALS['posts'][ $id ]->post_date_gmt = $day . ' 10:00:00';
	$meta = array( Offers::META_SPONSOR => $record, Offers::META_STATE => $state, Offers::META_KIND => $more['kind'] ?? Offers::KIND_CODES, Offers::META_LOW => $more['low'] ?? 1, Offers::META_APPROVED => 'live' === $state ? '1' : '0', Offers::META_EXPIRES => $more['expires'] ?? '', Offers::META_TEXT => $more['text'] ?? 'A year of hosting.', Offers::META_INSTRUCTIONS => 'Enter the code at checkout.' ) + ( $more['meta'] ?? array() );
	foreach ( $meta as $key => $value ) { update_post_meta( $id, $key, $value ); }
	if ( isset( $more['shared'] ) ) { Codes::set_shared( $id, $more['shared'] ); }
	if ( isset( $more['codes'] ) ) { Codes::add( $id, implode( "\n", $more['codes'] ) ); }
	return $id;
}
/** A claim of a person on a day, voided on another when one is given. */
function claimed( $offer, $user, $day, $voided = '' ) {
	Offers::KIND_SHARED === Offers::read( $offer )['kind'] ? Codes::record_shared( $offer, $user ) : Codes::take( $offer, $user );
	$pool = Codes::read( $offer );
	$last = count( $pool['claims'] ) - 1;
	$pool['claims'][ $last ]['at'] = strtotime( $day . ' 10:00:00 UTC' );
	if ( '' !== $voided ) {
		$pool['claims'][ $last ]['v'] = strtotime( $voided . ' 10:00:00 UTC' );
		if ( $pool['claims'][ $last ]['i'] >= 0 ) { $pool['codes'][ $pool['claims'][ $last ]['i'] ]['st'] = Codes::ST_VOID; }
	}
	Codes::write( $offer, $pool );
}
/** The world as it starts: an Administrator, three companies, two students, no offer. */
function here() {
	foreach ( array( 'posts', 'pmeta', 'umeta', 'users', 'audit', 'slugs' ) as $empty ) { $GLOBALS[ $empty ] = array(); }
	$GLOBALS['opts']     = array( 'date_format' => 'F j, Y' );
	$GLOBALS['now']      = gmmktime( 10, 0, 0, 12, 22, 2026 );
	$GLOBALS['moved']    = true;
	$GLOBALS['next_id']  = 500;
	$GLOBALS['uid']      = 9;
	$GLOBALS['manage']   = array( 9 );
	$GLOBALS['settings'] = array( 'offer_low_stock' => 10 );
	WPCPM_Sponsors_Index::forget();
	an_account( 9, 'Example Ida', 'ida@example.test', array( 'administrator' ) );
	an_account( 20, 'Example Anna', 'anna@example.test', array( 'wpcpm_student' ) );
	an_account( 21, 'Example Łukasz', 'lukasz@example.test', array( 'wpcpm_student' ) );
	an_account( 22, 'Example Zoe', 'zoe@example.org', array( 'wpcpm_mentor' ) );
	a_company( HOSTING, 'Example Hosting', 'Approved', 5 );
	a_company( PLUGINS, 'Example Plugins', 'Approved', 6 );
	a_company( THEMES, 'Example Themes', 'Approved' );
}
/** One of each state; their IDs by name. */
function several() {
	here();
	$ids = array(
		'year'    => an_offer( HOSTING, 'A year of hosting', 'live', '2026-11-01', array( 'codes' => array( 'HOST-AAAA-1111', 'HOST-BBBB-2222', 'HOST-CCCC-3333', 'HOST-DDDD-4444' ), 'expires' => '2027-03-31' ) ),
		'plugin'  => an_offer( PLUGINS, 'One plugin for free', 'live', '2026-11-05', array( 'kind' => Offers::KIND_SHARED, 'shared' => 'PLUGINS-FOR-ALL-9876' ) ),
		'draft'   => an_offer( HOSTING, 'A domain name', 'draft', '2026-12-03' ),
		'review'  => an_offer( HOSTING, 'An hour of help', 'review', '2026-12-05', array( 'codes' => array( 'HELP-1234-5678' ), 'meta' => array( Offers::META_SUBMITTED => array( 'by' => 5, 'at' => strtotime( '2026-12-07 10:00:00 UTC' ) ) ) ) ),
		'paused'  => an_offer( PLUGINS, 'Support for a month', 'paused', '2026-10-01', array( 'codes' => array( 'SUPP-1234-0001', 'SUPP-1234-0002' ) ) ),
		'ended'   => an_offer( PLUGINS, 'Last year\'s plugin', 'ended', '2026-01-10', array( 'codes' => array( 'OLD1-1234-0001' ) ) ),
		'expired' => an_offer( HOSTING, 'Autumn hosting', 'live', '2026-09-01', array( 'codes' => array( 'FALL-1234-0001', 'FALL-1234-0002' ), 'expires' => '2026-12-21' ) ),
	);
	claimed( $ids['year'], 20, '2026-12-10' );
	claimed( $ids['year'], 21, '2026-11-20', '2026-12-08' );
	claimed( $ids['plugin'], 22, '2026-12-11' );
	claimed( $ids['ended'], 20, '2026-02-01' );
	return $ids;
}
/** The view, as its address asks for it: what the last request took from the outcomes is not remembered. */
function page( array $get = array(), $uid = 9 ) {
	$GLOBALS['uid'] = (int) $uid;
	$_POST          = array();
	$_GET           = $get;
	$_REQUEST       = $get;
	$taken          = new ReflectionProperty( 'WPCPM_Flash', 'taken' );
	if ( PHP_VERSION_ID < 80100 ) { $taken->setAccessible( true ); }
	$taken->setValue( null, array() );
	WPCPM_Sponsors_Index::forget();
	WPCPM_UI::enter( 'administrator' );
	ob_start();
	View::render( array( 'page_name' => '<h1>Administrator Dashboard</h1>', 'messages' => static function () { echo '<p>the page says</p>'; } ) );
	$html = (string) ob_get_clean();
	WPCPM_UI::leave();
	$_GET = array();
	return $html;
}
/** A press of the form that holds some words, the question answered unless told otherwise: where it went. */
function press( $html, $words, $yes = true, $uid = 9 ) {
	list( $fields ) = form_with( $html, $words );
	if ( null === $fields ) { return 'no such form'; }
	$GLOBALS['uid'] = (int) $uid;
	$_GET           = array();
	parse_str( http_build_query( $fields + ( $yes ? array( WPCPM_Request::CONFIRMED => WPCPM_Request::CONFIRMED_VALUE ) : array() ) ), $_POST );
	foreach ( $fields as $name => $value ) { if ( has( $name, '[' ) ) { unset( $_POST[ $name ] ); parse_str( rawurlencode( $name ) . '=' . rawurlencode( $value ), $one ); $_POST = array_replace_recursive( $_POST, $one ); } }
	$_REQUEST = $_POST;
	$module   = new WPCPM_Sponsors();
	$stop     = run( array( $module, WPCPM_Sponsors::ACTION_SEED === ( $_POST['action'] ?? '' ) ? 'handle_seed' : 'handle_claim_void' ) )['stop'];
	$_POST    = array();
	return str_replace( 'redirect: ', 'redirect:', $stop );
}
/** The offers of a list, by title, and one cell of each row, by its place. */
function titles( array $get = array() ) { return array_map( static function ( $row ) { return $row[0]; }, linked( page( $get ) ) ); }
function linked( $html ) { return array_map( static function ( $row ) { preg_match( '#<th[^>]*><a [^>]*>(.*?)</a>#s', $row, $m ); return array( plain( $m[1] ?? '' ) ); }, array_slice( explode( '<tr', (string) strstr( (string) strstr( $html . '</table>', '</table>', true ), '<tbody' ) ), 1 ) ); }
/** One row of a list, by its place, and one cell of it; blank for a list that has no such row. */
function nth( $html, $at ) { return rows_in( $html )[ $at ] ?? array(); }
function first( $html ) { return nth( $html, 0 )[0] ?? ''; }
function column( $html, $at ) { return array_map( static function ( $row ) use ( $at ) { return $row[ $at ] ?? null; }, rows_in( $html ) ); }
/** The filter's choices with their counts. */
function choices_in( $html ) {
	preg_match_all( '#<a [^>]*>(.*?)</a>#s', (string) strstr( (string) strstr( $html, '<div class="wpcpm-ui-bar">' ), '</div>', true ), $m );
	return array_map( 'plain', $m[1] );
}
/** The rows of a table by its caption: each its cells' words. */
function table_in( $html, $caption ) {
	foreach ( explode( '<table', $html ) as $piece ) {
		$piece = (string) strstr( $piece . '</table>', '</table>', true );
		if ( has( $piece, $caption . '</caption>' ) ) { return rows_in( '<table' . $piece . '</table>' ); }
	}
	return array();
}
/** The facts of an offer's page, label => words: the offer's own come first, its codes' stand under their heading. */
function facts_in( $html, $of ) {
	$html = 'Codes' === $of ? (string) strstr( $html, '>Codes</h2>' ) : $html;
	preg_match_all( '#<dt>(.*?)</dt><dd[^>]*>(.*?)</dd>#s', (string) strstr( (string) strstr( $html, '<dl class="wpcpm-ui-facts">' ), '</dl>', true ), $m );
	return array_combine( array_map( 'plain', $m[1] ), array_map( 'plain', $m[2] ) );
}
/** Who claimed from an offer, on the page of its own. */
function claims_page( $id, array $more = array() ) { return page( array( ONE => (string) $id, PART => 'claims' ) + $more ); }
/** The pages of an offer: each its words, its address, and whether it is the one shown. */
function pages_in( $html ) {
	preg_match_all( '#<li><a href="([^"]*)"( aria-current="page")?>(.*?)</a></li>#s', (string) strstr( (string) strstr( $html, '<nav class="wpcpm-ui-pages"' ), '</nav>', true ), $m, PREG_SET_ORDER );
	return array_map( static function ( $one ) { return array( plain( $one[3] ), html_entity_decode( $one[1], ENT_QUOTES ), '' !== $one[2] ); }, $m );
}
/** What an empty list says, and where its link leads. */
function empty_says( array $asked ) {
	preg_match( '#<p class="wpcpm-ui-list__empty">.*?</p>#s', page( $asked ), $m );
	return array( plain( $m[0] ?? '' ), preg_match( '#<a href="([^"]*)"#', $m[0] ?? '', $l ) ? html_entity_decode( $l[1], ENT_QUOTES ) : '' );
}
/** The rows under a heading: each its name and its buttons. */
function without_offer( $html ) {
	preg_match_all( '#<li class="wpcpm-ui-list__row.*?</li>#s', (string) strstr( $html, 'id="wpcpm-sponsor-offers-none"' ), $m );
	return array_map( static function ( $row ) { preg_match( '#<span class="wpcpm-ui-list__name">(.*?)</span>#s', $row, $name ); preg_match( '#<button[^>]*>(.*?)</button>#s', $row, $button ); return array( plain( $name[1] ?? '' ), plain( $button[1] ?? '' ) ); }, $m[0] );
}

echo "\n=== The list ===\n";

$ids  = several();
$list = page();
ck( 'it opens with those that can be claimed today, by company', titles(), array( 'A year of hosting', 'One plugin for free' ) );
ck( 'its title, and what is live and what waits', array( title_in( $list ), ledes_in( $list ) ), array( 'Offers and codes', array( '2 offers are live. 1 offer waits for your review.' ) ) );
ck( 'what the page has to say comes first', has( $list, '<p>the page says</p>' ), true );
ck( 'the states, each with its count, Live first; one past its last day is among the ended', choices_in( $list ), array( 'Live 2', 'Draft 1', 'Waiting for review 1', 'Paused 1', 'Ended 2', 'All 7' ) );
ck( 'what each column holds, and that each sorts but the state', array( heads_in( $list ), sorts_in( $list ) ), array( array( 'Offer', 'Company', 'State', 'Codes left', 'Claimed', 'Void', 'Last day' ), array( 'Offer', 'Company', 'Codes left', 'Claimed', 'Void', 'Last day' ) ) );
ck( 'a row: the company, the state, the codes left, claimed and void, the last day', array_slice( nth( $list, 0 ), 1 ), array( 'Example Hosting', 'Live', '2', '1', '1', 'March 31, 2027' ) );
ck( 'a code everyone shares has no codes left and none void, only how many took it', array_slice( nth( $list, 1 ), 1 ), array( 'Example Plugins', 'Live', 'Shared code', '1', '', 'None' ) );
ck( 'an offer leads to its page, and a company to its own', array( has( $list, 'href="' . esc_url( HERE . '&' . ONE . '=' . $ids['year'] ) . '"' ), has( $list, 'href="' . esc_url( WPCPM_Sponsor_Record_View::url( PLUGINS ) ) . '"' ) ), array( true, true ) );
ck( 'no address of a person is drawn in the list', has( $list, '@example' ), false );
ck( 'the line under the count says what can be done', has( plain( $list ), '2 offers These can be claimed today. Open an offer to see who claimed a code.' ), true );

$drafts = page( array( SHOW => 'draft' ) );
ck( 'a draft says since when it is one, and the page what happens next', array( first( $drafts ), column( $drafts, 2 ), has( plain( $drafts ), 'Nobody can claim these yet. The company completes a draft on its Sponsor Dashboard and sends it for your review.' ) ), array( 'A domain name Draft since December 3, 2026', array( 'Draft' ), true ) );
update_post_meta( $ids['draft'], Offers::META_RETURNED, strtotime( '2026-12-15 10:00:00 UTC' ) );
ck( 'one sent back with a note is a draft since that day', first( page( array( SHOW => 'draft' ) ) ), 'A domain name Draft since December 15, 2026' );
update_post_meta( $ids['draft'], Offers::META_EVENT, array( 'what' => 'state-draft', 'at' => strtotime( '2026-12-18 10:00:00 UTC' ), 'by' => 5 ) );
ck( 'one the company took back is a draft since that day', first( page( array( SHOW => 'draft' ) ) ), 'A domain name Draft since December 18, 2026' );
$waiting = page( array( SHOW => 'review' ) );
ck( 'one that waits says since when, with the way to its card on Overview', array( first( $waiting ), column( $waiting, 2 ), has( $waiting, 'wpcpm_card=sponsor-offers-review#wpcpm-sponsor-offer-' . $ids['review'] . '"' ) ), array( 'An hour of help Sent for review December 7, 2026. Review it on Overview', array( 'Waiting for review' ), true ) );
ck( 'Paused and Ended: the one past its last day says so', array( titles( array( SHOW => 'paused' ) ), column( page( array( SHOW => 'ended' ) ), 0 ), column( page( array( SHOW => 'ended' ) ), 2 ) ), array( array( 'Support for a month' ), array( 'Autumn hosting', 'Last year\'s plugin' ), array( 'Expired', 'Ended' ) ) );
ck( 'All holds every one, by company, then by offer', titles( array( SHOW => 'all' ) ), array( 'A domain name', 'A year of hosting', 'An hour of help', 'Autumn hosting', 'Last year\'s plugin', 'One plugin for free', 'Support for a month' ) );
ck( 'sorted by the codes left, the most first, and by the last day', array( titles( array( SHOW => 'all', 'wpcpm_sponsor_offers_sort' => 'left', 'wpcpm_sponsor_offers_dir' => 'desc' ) )[0] ?? '', titles( array( SHOW => 'all', 'wpcpm_sponsor_offers_sort' => 'last' ) )[0] ?? '' ), array( 'A year of hosting', 'Autumn hosting' ) );
ck( 'a state the site does not know opens the first one', titles( array( SHOW => 'everything' ) ), array( 'A year of hosting', 'One plugin for free' ) );
update_post_meta( $ids['year'], Offers::META_LOW, 3 );
ck( 'an offer that runs low says so', column( page(), 2 )[0] ?? '', 'Live Running low' );
$ids = several();
update_post_meta( $ids['year'], Offers::META_PROPOSED, array( 'title' => 'Two years of hosting' ) );
update_post_meta( $ids['year'], Offers::META_SUBMITTED, array( 'by' => 5, 'at' => strtotime( '2026-12-20 10:00:00 UTC' ) ) );
$changed = page( array( SHOW => 'review' ) );
ck( 'a live offer with a change waiting is among both, so the count is the one of the card', array( choices_in( $changed ), titles( array( SHOW => 'review' ) ), first( page() ) ), array( array( 'Live 2', 'Draft 1', 'Waiting for review 2', 'Paused 1', 'Ended 2', 'All 7' ), array( 'A year of hosting', 'An hour of help' ), 'A year of hosting Changes sent for review December 20, 2026. Review them on Overview' ) );
update_post_meta( $ids['paused'], Offers::META_STATE, 'dormant' );
ck( 'an offer the daily run parked is named in the filter, only then', array( choices_in( page() ), titles( array( SHOW => 'dormant' ) ) ), array( array( 'Live 2', 'Draft 1', 'Waiting for review 2', 'Paused 0', 'Ended 2', 'Dormant 1', 'All 7' ), array( 'Support for a month' ) ) );
here();
ck( 'nothing at all: it says so', array( ledes_in( page() )[0] ?? '', has( plain( page() ), 'No offer is live.' ), has( plain( page( array( SHOW => 'draft' ) ) ), 'No offer is a draft.' ), has( plain( page( array( SHOW => 'review' ) ) ), 'No offer waits for review.' ), has( plain( page( array( SHOW => 'all' ) ) ), 'No sponsor has an offer yet.' ) ), array( 'No offer is live. 2 companies have no offer yet.', true, true, true, true ) );

echo "\n=== More than a hundred ===\n";

here();
for ( $i = 1; $i <= 120; $i++ ) { an_offer( HOSTING, sprintf( 'Offer %03d', $i ), 'live', '2026-12-01', array( 'codes' => array( sprintf( 'MANY-%04d-ABCD', $i ) ) ) ); }
$many = page();
ck( 'every one is counted, and the list goes on in pages', array( choices_in( $many )[0] ?? '', count( rows_in( $many ) ), titles( array( 'wpcpm_sponsor_offers_page' => '6' ) )[19] ?? '', has( $many, 'wpcpm_sponsor_offers_page=6' ) ), array( 'Live 120', 20, 'Offer 120', true ) );
ck( 'the reader\'s rows a page: a hundred', count( rows_in( page( array( 'wpcpm_sponsor_offers_rows' => '100' ) ) ) ), 100 );
$GLOBALS['primed'] = array();
page( array( 'wpcpm_sponsor_offers_rows' => '50' ) );
ck( 'the codes of a page of offers are read in one query', $GLOBALS['primed'], array( 50 ) );

echo "\n=== Find ===\n";

$ids = several();
ck( 'by offer, and by company', array( titles( array( FIND => 'PLUGIN FOR' ) ), titles( array( SHOW => 'all', FIND => 'example hosting' ) ) ), array( array( 'One plugin for free' ), array( 'A domain name', 'A year of hosting', 'An hour of help', 'Autumn hosting' ) ) );
$anna = page( array( FIND => 'anna' ) );
ck( 'by a person: the offer, the day and how the code ends', array( titles( array( FIND => 'anna' ) ), first( $anna ) ), array( array( 'A year of hosting' ), 'A year of hosting Example Anna claimed the code ending 1111 on December 10, 2026.' ) );
ck( 'and how many more match in all, with the way there', array( has( plain( $anna ), '1 more matches under All' ), has( $anna, esc_url( HERE . '&' . SHOW . '=all&' . FIND . '=anna' ) ) ), array( true, true ) );
ck( 'by their address, which the list does not draw', array( titles( array( FIND => 'zoe@example.org' ) ), first( page( array( FIND => 'zoe@example.org' ) ) ), has( str_replace( 'value="zoe@example.org"', '', page( array( FIND => 'zoe@example.org' ) ) ), 'mailto:' ) ), array( array( 'One plugin for free' ), 'One plugin for free Example Zoe claimed the shared code on December 11, 2026.', false ) );
ck( 'one whose claim was voided is found too, with what became of the code, and a letter with no accent finds the one with it', first( page( array( FIND => 'lukasz' ) ) ), 'A year of hosting Example Łukasz claimed the code ending 2222 on November 20, 2026. The claim was voided on December 8, 2026.' );
ck( 'a search by offer or company names nobody', first( page( array( FIND => 'year of' ) ) ), 'A year of hosting' );
foreach ( range( 30, 35 ) as $user ) { an_account( $user, 'Example Kim ' . $user, 'kim' . $user . '@example.test' ); claimed( $ids['plugin'], $user, '2026-12-1' . ( $user - 28 ) ); }
ck( 'more than three of an offer: three, and how many more its page has', has( plain( page( array( FIND => 'kim' ) ) ), 'Example Kim 33 claimed the shared code on December 15, 2026. 3 more on the offer\'s page' ), true );
$leads = static function ( $find ) { preg_match_all( '#<a href="([^"]*' . ONE . '[^"]*)"#', page( array( FIND => $find ) ), $m ); return array_map( static function ( $href ) { return html_entity_decode( $href, ENT_QUOTES ); }, $m[1] ); };
ck( 'an offer found by a person opens on who claimed, from its name and from the line under the three; one found by its own name or its company opens on the offer', array( $leads( 'kim' ), $leads( 'free' ) ), array( array_fill( 0, 2, HERE . '&' . ONE . '=' . $ids['plugin'] . '&' . PART . '=claims&' . FIND . '=kim' ), array( HERE . '&' . ONE . '=' . $ids['plugin'] . '&' . FIND . '=free' ) ) );
ck( 'a search that finds nothing under Live says where it looked and in which state the offer is, with the way there, the company kept', array( empty_says( array( FIND => 'month' ) ), empty_says( array( FIND => 'autumn', COMPANY => HOSTING ) ), empty_says( array( SHOW => 'ended', FIND => 'free' ) ) ), array(
	array( 'No offer matches. Searched for "month" under Live. Show the 1 offer under Paused', HERE . '&' . SHOW . '=paused&' . FIND . '=month' ),
	array( 'No offer matches. Searched for "autumn" under Live, with Company: Example Hosting. Show the 1 offer under Ended', HERE . '&' . SHOW . '=ended&' . FIND . '=autumn&' . COMPANY . '=' . HOSTING ),
	array( 'No offer matches. Searched for "free" under Ended. Show the 1 offer under Live', HERE . '&' . FIND . '=free' ),
) );
ck( 'in several states: each is named, in the filter\'s order, and the way leads to All', empty_says( array( SHOW => 'draft', COMPANY => PLUGINS ) ), array( 'No offer matches. Looked under Draft, with Company: Example Plugins. Show the 3 offers under Live, Paused, and Ended', HERE . '&' . SHOW . '=all&' . COMPANY . '=' . PLUGINS ) );
ck( 'the line over a list with rows does not say it a second time', array( has( page( array( FIND => 'month' ) ), 'under All' ), has( page( array( FIND => 'anna' ) ), 'under All' ) ), array( false, true ) );
ck( 'in no state: that there is none, and no way to anywhere', array( empty_says( array( FIND => 'nobody at all' ) ), empty_says( array( SHOW => 'all', FIND => 'nobody at all' ) ), titles( array( SHOW => 'all', FIND => 'nobody at all' ) ) ), array( array( 'No offer matches. Searched for "nobody at all" under Live. None under All either.', '' ), array( 'No offer matches. Searched for "nobody at all" under All.', '' ), array() ) );
ck( 'the search says what it takes', array( has( plain( $list ), 'Find by company, offer or person' ), has( $list, 'placeholder="Name or email address"' ) ), array( true, true ) );
$hosted = page( array( SHOW => 'all', COMPANY => HOSTING ) );
ck( 'one company, chosen by name, its key as it is stored', array( titles( array( SHOW => 'all', COMPANY => PLUGINS ) ), choices_in( $hosted ), has( plain( $hosted ), 'Example Hosting' ) ), array( array( 'Last year\'s plugin', 'One plugin for free', 'Support for a month' ), array( 'Live 2', 'Draft 1', 'Waiting for review 1', 'Paused 1', 'Ended 2', 'All 7' ), true ) );
preg_match_all( '#<option value="([^"]*)"#', $hosted, $m );
ck( 'the choices are the companies that have an offer', array_values( array_intersect( $m[1], array( HOSTING, PLUGINS, THEMES ) ) ), array( HOSTING, PLUGINS ) );
ck( 'a value that is no company\'s narrows nothing', count( titles( array( SHOW => 'all', COMPANY => '../x' ) ) ), 7 );
ck( 'on a site with plain addresses the search brings the dashboard\'s page, or it would open the site\'s home page', wpcpm_test_search_fields( wpcpm_test_on_plain_addresses( static function () { return page( array( SHOW => 'all' ) ); } ) ), array( 'page_id' => '42', 'wpcpm_view' => 'sponsor-offers', SHOW => 'all' ) );

echo "\n=== One offer ===\n";

$ids = several();
$one = page( array( ONE => (string) $ids['year'] ) );
ck( 'its page: what it is, whose, and the way back', array( title_in( $one ), ledes_in( $one ), has( $one, 'wpcpm_sponsor=' . HOSTING ) ), array( 'A year of hosting', array( 'An offer of Example Hosting. Back to Offers and codes' ), true ) );
$at_one = HERE . '&' . ONE . '=' . $ids['year'];
$who    = claims_page( $ids['year'] );
ck( 'two pages, each with an address of its own: the offer, and who claimed with how many claims there are', array( pages_in( $one ), pages_in( $who ), has( $one, '<nav class="wpcpm-ui-pages" aria-label="A year of hosting">' ) ), array(
	array( array( 'Offer', $at_one, true ), array( 'Who claimed 2', $at_one . '&' . PART . '=claims', false ) ),
	array( array( 'Offer', $at_one, false ), array( 'Who claimed 2', $at_one . '&' . PART . '=claims', true ) ),
	true,
) );
ck( 'the claims are on their page alone, and what the offer is on its own', array( table_in( $one, 'Who claimed' ), has( $one, 'mailto:' ), facts_in( $who, 'The offer' ), has( $who, '>Codes</h2>' ), has( $who, 'Open it on the Sponsor Dashboard' ), title_in( $who ), ledes_in( $who ) ), array( array(), false, array(), false, false, 'A year of hosting', array( 'An offer of Example Hosting. Back to Offers and codes' ) ) );
ck( 'a page the site does not know is the offer', pages_in( page( array( ONE => (string) $ids['year'], PART => 'other' ) ) )[0][2] ?? null, true );
ck( 'another place links to the offer, or to who claimed, by the view\'s own address', array( View::url( 77 ), View::url( 77, View::PART_CLAIMS ) ), array( HERE . '&' . ONE . '=77', HERE . '&' . ONE . '=77&' . PART . '=claims' ) );
ck( 'the pages keep the list as it stood, for the way back', array_column( pages_in( page( array( ONE => (string) $ids['year'], SHOW => 'all', FIND => 'anna' ) ) ), 1 ), array( $at_one . '&' . SHOW . '=all&' . FIND . '=anna', $at_one . '&' . PART . '=claims&' . SHOW . '=all&' . FIND . '=anna' ) );
ck( 'what it offers', facts_in( $one, 'The offer' ), array( 'State' => 'Live', 'Open to' => 'Current students', 'Last day' => 'March 31, 2027', 'Kind' => 'A pool of one-time codes, one per person', 'Warns the company at' => '1 code left', 'What it gives' => 'A year of hosting.', 'How to redeem it' => 'Enter the code at checkout.' ) );
$wordy = an_offer( HOSTING, 'A long one', 'live', '2026-12-01', array( 'text' => str_repeat( 'Hosting for a year. ', 12 ) ) );
update_post_meta( $wordy, Offers::META_INSTRUCTIONS, '' );
$long  = page( array( ONE => (string) $wordy ) );
ck( 'a long text takes the whole line, a short one stands beside the others, and one not written yet says so', array( substr_count( $long, 'wpcpm-ui-facts__wide' ), has( $long, '<div class="wpcpm-ui-facts__wide"><dt>What it gives</dt>' ), has( $one, 'wpcpm-ui-facts__wide' ), facts_in( $long, 'The offer' )['How to redeem it'] ?? '' ), array( 1, true, false, 'Not written yet.' ) );
ck( 'its numbers', facts_in( $one, 'Codes' ), array( 'Codes left' => '2', 'Claimed' => '1', 'Void' => '1', 'In all' => '4' ) );
ck( 'why Who claimed counts more than Claimed, under the numbers, and the way to the claims', array( substr_count( plain( $one ), 'Void claims do not count as claimed: 1 of 2. Show who claimed' ), substr_count( $one, 'href="' . esc_url( $at_one . '&' . PART . '=claims' ) . '">Show who claimed</a>' ), has( plain( $who ), 'do not count as claimed' ) ), array( 1, 1, false ) );
ck( 'that way keeps the list as it stood', has( page( array( ONE => (string) $ids['year'], SHOW => 'all', FIND => 'anna' ) ), 'href="' . esc_url( $at_one . '&' . PART . '=claims&' . SHOW . '=all&' . FIND . '=anna' ) . '">Show who claimed</a>' ), true );
ck( 'with no void claim the two numbers agree, and nothing is said', has( plain( page( array( ONE => (string) $ids['plugin'] ) ) ), 'do not count as claimed' ), false );
ck( 'who claimed, the last one first: the name, the address, the day, the last four characters, and what became of it', table_in( $who, 'Who claimed' ), array(
	array( 'Example Anna', 'anna@example.test', 'December 10, 2026', '1111', 'Claimed', 'Void the claim of Example Anna' ),
	array( 'Example Łukasz', 'lukasz@example.test', 'November 20, 2026', '2222', 'Voided December 8, 2026', '' ),
) );
ck( 'how many claims there are and how many are void, as the offer\'s own numbers have them', has( plain( $who ), '2 claims, 1 void' ), true );
ck( 'on a phone Void stands on the line of the name it is about', preg_match_all( '#<td class="[^"]*wpcpm-ui-cell--action[^"]*wpcpm-ui-cell--joins#', $who ), 2 );
ck( 'what Void does and who hears of it, said before a press', has( plain( $who ), 'Void frees the person to claim again. The code stays void, so nobody else gets it. Nobody gets an email.' ), true );
ck( 'and the question asks about that person and that offer', has( $who, 'data-wpcpm-confirm="' . esc_attr( 'Void the claim of Example Anna on A year of hosting? They may then claim again.' ) . '"' ), true );
ck( 'where to change it', has( $one, 'sponsor-dashboard/?wpcpm_view=offers' ) && has( $one, HOSTING ) && has( plain( $one ), 'Open it on the Sponsor Dashboard' ), true );
ck( 'no whole code, on its page or in the list', array_map( static function ( $html ) { return preg_match( '/HOST-[A-D]{4}|PLUGINS-FOR|HELP-1234|SUPP-1234|OLD1-|FALL-/', $html ); }, array( $one, $who, page( array( SHOW => 'all' ) ), page( array( SHOW => 'all', FIND => 'example' ) ), page( array( ONE => (string) $ids['plugin'] ) ), claims_page( $ids['plugin'] ), page( array( ONE => (string) $ids['review'] ) ) ) ), array( 0, 0, 0, 0, 0, 0, 0 ) );
$shared = claims_page( $ids['plugin'] );
ck( 'a shared code: how many took it and its last four, said once and not beside every person', array( facts_in( page( array( ONE => (string) $ids['plugin'] ) ), 'Codes' ), table_in( $shared, 'Who claimed' ) ), array( array( 'Taken by' => '1 person', 'Code ends in' => '9876' ), array( array( 'Example Zoe', 'zoe@example.org', 'December 11, 2026', 'Void the claim of Example Zoe' ) ) ) );
ck( 'and what Void does there: the code itself is not void', array( has( plain( $shared ), 'Void frees the person to claim again. The shared code or link still works for everyone who has it. Nobody gets an email.' ), has( plain( $shared ), 'The code stays void' ) ), array( true, false ) );
$link = an_offer( HOSTING, 'A link', 'live', '2026-12-01', array( 'kind' => Offers::KIND_SHARED, 'shared' => 'https://example.org/students/offer' ) );
ck( 'a shared link has no ending to show', facts_in( page( array( ONE => (string) $link ) ), 'Codes' ), array( 'Taken by' => '0 people' ) );
$short = an_offer( HOSTING, 'A short one', 'live', '2026-12-01', array( 'kind' => Offers::KIND_SHARED, 'shared' => 'WP26' ) );
claimed( $short, 20, '2026-12-12' );
ck( 'a code of four characters or fewer would be whole, so none of it is drawn', array( has( page( array( ONE => (string) $short ) ) . claims_page( $short ), 'WP26' ), has( page( array( FIND => 'anna' ) ), 'WP26' ), facts_in( page( array( ONE => (string) $short ) ), 'Codes' )['Code ends in'] ?? '' ), array( false, false, 'Too short to show' ) );
$review = page( array( ONE => (string) $ids['review'] ) );
ck( 'one that waits: the way to its review first', array( has( plain( $review ), 'Review it on Overview' ), has( $review, 'wpcpm_card=sponsor-offers-review#wpcpm-sponsor-offer-' . $ids['review'] . '"' ), has( plain( $one ), 'Review it on Overview' ) ), array( true, true, false ) );
ck( 'and once: the day it was sent stands with its state, without a second way', array( substr_count( $review, 'wpcpm_card=sponsor-offers-review' ), facts_in( $review, 'The offer' )['State'] ?? '' ), array( 1, 'Waiting for review Sent for review December 7, 2026.' ) );
$review = claims_page( $ids['review'] );
ck( 'nobody claimed yet: the page\'s count and the page say so, with no table', array( pages_in( $review )[1][0] ?? '', has( plain( $review ), 'Nobody has claimed a code yet.' ), table_in( $review, 'Who claimed' ) ), array( 'Who claimed 0', true, array() ) );
unset( $GLOBALS['users'][20] );
ck( 'an account that is gone keeps its claim, by its number', table_in( claims_page( $ids['year'] ), 'Who claimed' )[0] ?? array(), array( 'Account 20, no longer on the site', '', 'December 10, 2026', '1111', 'Claimed', 'Void the claim of Account 20, no longer on the site' ) );
ck( 'an ID the site does not hold: the list, and that there is no such offer', array_map( static function ( $id ) { $html = page( array( ONE => $id ) ); return array( title_in( $html ), told_in( $html ) ); }, array( '99999', 'x', '9' ) ), array_fill( 0, 3, array( 'Offers and codes', array( 'warning: That offer is no longer on the site.' ) ) ) );
$ids = several();
Codes::add( $ids['year'], implode( "\n", array_map( static function ( $i ) { return sprintf( 'HOST-MORE-%04d', $i ); }, range( 5000, 5070 ) ) ) );
foreach ( range( 100, 165 ) as $user ) { an_account( $user, 'Example Student ' . $user, 'student' . $user . '@example.test' ); claimed( $ids['year'], $user, '2026-12-12' ); }
$rows = array( 'wpcpm_sponsor_offers_claims_rows' => '50' );
$long = claims_page( $ids['year'], $rows );
preg_match( '#href="([^"]*wpcpm_sponsor_offers_claims_page=2[^"]*)"#', $long, $m );
parse_str( (string) wp_parse_url( html_entity_decode( $m[1] ?? '', ENT_QUOTES ), PHP_URL_QUERY ), $next );
ck( 'a long list of claims goes on in pages, each still who claimed', array( count( table_in( $long, 'Who claimed' ) ), $next[ PART ] ?? '', count( table_in( claims_page( $ids['year'], $rows + array( 'wpcpm_sponsor_offers_claims_page' => '2' ) ), 'Who claimed' ) ) ), array( 50, 'claims', 18 ) );
$from = claims_page( $ids['year'], array( FIND => 'anna' ) );
ck( 'and the person the list was searched for is first, with the reason', array( table_in( $from, 'Who claimed' )[0][0] ?? '', ledes_in( $from ), has( $from, esc_url( HERE . '&' . FIND . '=anna' ) ) ), array( 'Example Anna Matches your search', array( 'An offer of Example Hosting. Back to Offers and codes' ), true ) );

ck( 'the way back stands under the claims too, over the list as it stood; a page with none is short and has it once', array( substr_count( $from, '>Back to Offers and codes</a>' ), substr_count( $from, esc_url( HERE . '&' . FIND . '=anna' ) . '">Back to Offers and codes</a>' ), strrpos( $from, '>Back to Offers and codes</a>' ) > strrpos( $from, '</table>' ), substr_count( claims_page( $ids['draft'] ), '>Back to Offers and codes</a>' ) ), array( 2, 2, true, 1 ) );

echo "\n=== Void ===\n";

$ids = several();
$at  = array( SHOW => 'all', FIND => 'anna', COMPANY => HOSTING, 'wpcpm_sponsor_offers_sort' => 'offer', ONE => (string) $ids['year'], PART => 'claims' );
$one = page( $at );
ck( 'without the browser\'s question the site asks its own, and nothing is done', array( has( press( $one, 'Void', false ), 'Void the claim of Example Anna on A year of hosting? They may then claim again.' ), Codes::counts( $ids['year'] )['void'], $GLOBALS['audit'] ), array( true, 1, array() ) );
$went = press( $one, 'Void' );
ck( 'with it the claim is void by the tab\'s own rules', array( Codes::counts( $ids['year'] ), Codes::claim_of( $ids['year'], 20 ), $GLOBALS['audit'][0]['kind'] ?? '' ), array( array( 'available' => 2, 'claimed' => 0, 'void' => 2, 'total' => 4 ), null, WPCPM_Sponsor_Claims::LOG_VOIDED ) );
ksort( $at );
$way = way( $went );
ksort( $way );
$back = page( $way );
ck( 'and it comes back to who claimed, over the list as it stood, and says what it did over the claims', array( strpos( $back, 'The claim was voided.' ) < strpos( $back, '<table' ), pages_in( $back )[1][2] ?? null ), array( true, true ) );
ck( 'every choice in the address, and the claim now void', array( $way, told_in( $back ), table_in( $back, 'Who claimed' )[0][4] ?? '' ), array( $at, array( 'success: The claim was voided. The person can claim again. Nobody was emailed.' ), 'Voided ' . wp_date( 'F j, Y', time() ) ) );
ck( 'said once', told_in( page( $way ) ), array() );
press( $one, 'Void' );
ck( 'pressed again from a page left open: nothing to void', told_in( page( $way ) ), array( 'info: That person holds no claim on that offer.' ) );

echo "\n=== The first offer ===\n";

here();
a_company( 'spoEXAMPLEtest001', 'Example Trial', 'Approved', 8, true );
$list = page();
ck( 'a test sponsor there is marked, and no other', array( substr_count( $list, '>Test</span>' ), 1 === preg_match( '#>Example Trial</a></span><span class="wpcpm-status[^"]*">Test</span>#', $list ) ), array( 1, true ) );
ck( 'the heading, the sentence and the companies are one block of the page', 1 === preg_match( '#<section[^>]*aria-labelledby="wpcpm-sponsor-offers-none"[^>]*><h2[^>]*id="wpcpm-sponsor-offers-none".*</ul></section>#s', $list ), true );

here();
a_company( 'spoEXAMPLEpast001', 'Example Past', 'Rejected', 7 );
an_offer( HOSTING, 'A year of hosting', 'draft' );
$list = page();
ck( 'the approved companies with an account and no offer, each with its press', without_offer( $list ), array( array( 'Example Plugins', 'Create the first offer for Example Plugins' ) ) );
ck( 'said in the head too, with the way down', array( ledes_in( $list ), has( $list, 'href="#wpcpm-sponsor-offers-none"' ) ), array( array( 'No offer is live. 1 company has no offer yet.' ), true ) );
ck( 'the companies are a list of names, so on a phone the Test tag goes under a name it would break', substr_count( $list, '<ul class="wpcpm-ui-list wpcpm-ui-list--names">' ), 1 );
ck( 'what the press does and who hears of it', has( plain( $list ), 'Create the first offer makes a draft for the company. Nobody gets an email: tell the company to complete it on its Sponsor Dashboard and send it for review.' ), true );
$went = press( page( array( SHOW => 'draft' ) ), 'Create the first offer' );
$back = page( way( $went ) );
ck( 'the press makes the draft and comes back to the list', array( way( $went ), told_in( $back ), column( $back, 1 ), without_offer( $back ), has( $back, 'wpcpm-sponsor-offers-none' ) ), array( array( SHOW => 'draft' ), array( 'success: The first offer was created in draft; the sponsor completes it and sends it for review from the Sponsor Dashboard.' ), array( 'Example Hosting', 'Example Plugins' ), array(), false ) );

echo "\n=== Who and when ===\n";

$ids  = several();
$list = page();
$one  = claims_page( $ids['year'] );
ck( 'only who manages the program: a sponsor, a student and a visitor see nothing', array_map( static function ( $uid ) use ( $ids ) { return page( array( ONE => (string) $ids['year'] ), $uid ) . page( array( ONE => (string) $ids['year'], PART => 'claims' ), $uid ) . page( array(), $uid ); }, array( 5, 20, 0 ) ), array( '', '', '' ) );
ck( 'and their press is refused', array( has( press( $one, 'Void', true, 5 ), 'You do not have permission' ), Codes::counts( $ids['year'] )['void'] ), array( true, 1 ) );
$GLOBALS['moved'] = false;
ck( 'and only once the companies are on the site', array( View::shown(), page() ), array( false, '' ) );

printf( $fails > 0 ? "\n%d FAILED (%d checks)\n" : "\nALL PASS (%2\$d checks)\n", $fails, $total );
exit( $fails > 0 ? 1 : 0 );
