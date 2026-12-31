<?php
/**
 * Need help? and the AI Mentor on the Settings page of the Administrator Dashboard: the one place their settings, their
 * counts, how answers are made and a question to try are at.
 *
 * What is pinned here and why:
 *
 * - **What is wrong is said at the top, and nothing is said when all is well**: switched off, no provider, the model not
 *   offered or refused, an empty index; each with the place to put it right.
 * - **Each of the eleven settings is on one card**, and a card's Save leaves the other cards' settings alone. The AI
 *   Mentor's persona, which has an option of its own, is saved by the AI Mentor's card and by no other.
 * - **A closed head tells the truth**: its numbers are the table's under it.
 * - **Only a press of Ask asks the provider for text**, once, and reloading the answer asks nothing. A press with no right,
 *   a wrong nonce or a GET asks and rebuilds nothing.
 * - **After a press the person is back at the fold they pressed in**, open, with the answer or the sentence.
 * - **The old address opens the new page**, and the wp-admin screen draws the same cards while the dashboard has no page.
 *
 * The settings, the save handler, the cards, the redirects, the index, the answers and the counts are the real classes,
 * over WordPress's stand-ins (bin/stubs/help-site.php). The lock is one over an array.
 *
 * Run from the plugin root:  php bin/test-help-settings.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WEEK_IN_SECONDS', 604800 );
define( 'MONTH_IN_SECONDS', 2592000 );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'OBJECT', 'OBJECT' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/wp-content/plugins/wpcredits-program-manager/' );
define( 'WPCPM_VERSION', 'test' );
define( 'NOW', 1795000000 ); // 18 November 2026, 11:06 UTC.
define( 'HELP', 'https://example.test/administrator-dashboard/?wpcpm_view=settings&wpcpm_settings=help' );
define( 'OLD', 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-handbook' );
define( 'KEY', 'example-key-never-drawn' );

require_once __DIR__ . '/stubs/help-site.php';
require_once __DIR__ . '/stubs/browser-post.php';

/** The guides' tables, refusing every passage of one source, as a full disk or a lost connection would. */
class Help_Wpdb extends WPCPM_Test_Wpdb {
	public $refuse = '';
	public function insert( $table, array $data, $format = null ) {
		return '' !== $this->refuse && ( $data['source'] ?? '' ) === $this->refuse ? false : parent::insert( $table, $data, $format );
	}
}
$GLOBALS['wpdb'] = new Help_Wpdb();
$GLOBALS['wpdb']->create_guide_tables();
$GLOBALS['dashboard'] = 'https://example.test/administrator-dashboard/';

class WPCPM_People {
	public static function on_site() { return true; }
	public static function counts_by_status( $source = '' ) { return array(); }
}
class WPCPM_Institutions_Index { public static function on_site() { return true; } }
class WPCPM_Administrators_Dashboard {
	public static function page_url() { return $GLOBALS['dashboard']; }
	public static function view_url( $view = 'overview' ) { return $GLOBALS['dashboard'] . '?wpcpm_view=' . $view; }
}
class WPCPM_Dashboards { public static function register_assets() {} }
class WPCPM_Content_Access {
	public static function can_view( $page, $user = null ) { return true; }
	public static function __callStatic( $name, $args ) { return array(); }
}
/** The lock as WPCPM_Lock gives it, over an array instead of the options table. */
class WPCPM_Lock {
	public static function take( $name, $ttl ) {
		if ( isset( $GLOBALS['locks'][ $name ] ) ) { return ''; }
		return $GLOBALS['locks'][ $name ] = (string) ( time() + $ttl );
	}
	public static function extend( $name, $token, $ttl ) { if ( isset( $GLOBALS['taken'] ) ) { $GLOBALS['locks'][ $name ] = 'another run'; } return ( $GLOBALS['locks'][ $name ] ?? '' ) === $token ? $token : ''; }
	public static function release( $name, $token ) { $held = '' !== $token && ( $GLOBALS['locks'][ $name ] ?? '' ) === $token; if ( $held ) { unset( $GLOBALS['locks'][ $name ] ); } return $held; }
	public static function until( $name ) { return (int) ( $GLOBALS['locks'][ $name ] ?? 0 ); }
}
/** Whose AI Mentor notes a change of who may use it would cost; bin/test-tutor-memory.php checks the count itself. */
class WPCPM_Tutor_Memory {
	public static function losing( array $settings ) { $GLOBALS['would'] = $settings; return WPCPM_Tutor::OPEN_LISTED === $settings['tutor_open'] && '' === $settings['tutor_accounts'] ? ( $GLOBALS['losing'] ?? array() ) : array(); }
	public static function __callStatic( $name, $args ) { return false; }
}
/** The row a changed persona leaves, which its fold names. */
class WPCPM_Institution_Audit {
	public static function tutor_persona_saves( $most = 1 ) { return $GLOBALS['persona_saves'] ?? array(); }
	public static function __callStatic( $name, $args ) { return array(); }
}

foreach ( array(
	'class-wpcpm-roles', 'class-wpcpm-settings', 'class-wpcpm-airtable', 'class-wpcpm-settings-choices', 'class-wpcpm-request', 'class-wpcpm-flash', 'class-wpcpm-ceiling', 'class-wpcpm-program',
	'tracks/class-wpcpm-tracks', 'tracks/class-wpcpm-track-definition', 'modules/class-wpcpm-countries', 'modules/class-wpcpm-institution-areas', 'class-wpcpm-form-errors', 'class-wpcpm-guide-jobs', 'class-wpcpm-icons',
	'class-wpcpm-ui', 'class-wpcpm-dashboard-card', 'class-wpcpm-settings-rows', 'class-wpcpm-settings-screen', 'modules/class-wpcpm-mentor-checker-cards', 'modules/class-wpcpm-settings-cards', 'modules/class-wpcpm-settings-view', 'modules/class-wpcpm-help-folds', 'modules/class-wpcpm-help-settings',
	'class-wpcpm-admin-redirects', 'tools/class-wpcpm-guide-text', 'tools/class-wpcpm-guide-index', 'tools/class-wpcpm-guide-search', 'tools/class-wpcpm-guide-sources', 'tools/class-wpcpm-ai-call',
	'tools/class-wpcpm-handbook-answer', 'tools/class-wpcpm-handbook-assistant', 'modules/class-wpcpm-tutor-store', 'modules/class-wpcpm-tutor', 'tools/class-wpcpm-tool', 'tools/class-wpcpm-handbook',
) as $file ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/' . $file . '.php';
}

WPCPM_Ceiling::for_tests( static function () { return NOW; } );
WPCPM_Handbook_Answer::for_tests( static function () { return NOW; } );
WPCPM_Tutor::for_tests( static function () { return NOW; } );
WPCPM_UI::set_live( array( 'administrator' ) );
WPCPM_UI::enter( 'administrator' );

$GLOBALS['users'] = array( 2 => new WP_User( 2, 'mentor', array( 'wpcpm_mentor' ) ), 3 => new WP_User( 3, 'administrator', array( 'administrator' ) ) );

$GLOBALS['pages'] = array( 'student-guide' => new WP_Post( 801 ), 'administrator-guide' => new WP_Post( 805 ) );

$fail = 0;
$pass = 0;
function ck( $label, $actual, $expected ) {
	global $fail, $pass;
	if ( $actual === $expected ) { ++$pass; echo "ok   $label\n"; return; }
	++$fail;
	echo "FAIL $label\n       expected: " . var_export( $expected, true ) . "\n       actual:   " . var_export( $actual, true ) . "\n";
}

/** The site with everything well, but for what is given: settings, and `provider` (its models, `fails`, or none) and `index`. */
function site( array $settings = array(), array $more = array() ) {
	$GLOBALS['opts'] = array(
		WPCPM_Settings::OPT_NAME       => array_merge( WPCPM_Settings::defaults(), array( 'people_on_site' => true, 'institutions_on_site' => true, 'handbook_access' => 'program' ), $settings ),
		WPCPM_Settings::OPT_VERSION    => WPCPM_Settings::SETTINGS_VERSION,
		'date_format'                  => 'j F Y',
		'time_format'                  => 'H:i',
		'connectors_ai_google_api_key' => KEY,
	);
	$GLOBALS['umeta']         = array();
	$GLOBALS['uid']           = 3;
	$GLOBALS['admin_side']    = false;
	$GLOBALS['dashboard']     = 'https://example.test/administrator-dashboard/';
	$GLOBALS['persona_saves'] = array();
	$GLOBALS['ai_providers']  = array( 'google' => ( $more['provider'] ?? array() ) + array( 'models' => array( 'gemini-helium', 'gemini-flash-lite-latest' ) ) );
	$GLOBALS['connectors']    = array( 'google' => array( 'name' => 'Google', 'type' => 'ai_provider', 'authentication' => array( 'method' => 'api_key', 'setting_name' => 'connectors_ai_google_api_key' ) ) );
	$GLOBALS['ai_lookups']    = array();
	$GLOBALS['ai_prompts']    = array();
	$GLOBALS['replies']       = array();
	$GLOBALS['sent']          = array();
	$GLOBALS['http']          = array();
	$GLOBALS['handbook']      = null;
	$GLOBALS['wpdb']->refuse  = '';

	if ( isset( $more['key'] ) ) {
		$GLOBALS['opts']['connectors_ai_google_api_key'] = $more['key'];
	}

	foreach ( array_keys( WPCPM_Guide_Index::sources() ) as $source ) { WPCPM_Guide_Index::remove( $source ); }
	WPCPM_Guide_Index::remove( 'page:805' );
	WPCPM_Guide_Index::remove( 'page:801' );

	if ( ! isset( $more['index'] ) ) {
		foreach ( array( 'administrator' => 805, 'student' => 801 ) as $audience => $id ) {
			WPCPM_Guide_Index::write(
				'page:' . $id,
				array( 'kind' => 'guide', 'audience' => $audience, 'post_id' => $id, 'title' => ucfirst( $audience ) . ' guide', 'url' => home_url( $audience . '-guide/' ), 'modified' => '2026-11-19 00:00:00' ),
				array( array( 'heading' => 'Weekly report', 'anchor' => 'weekly-report', 'body' => 'Send the weekly report every Friday, the ' . $audience . ' way.' ) )
			);
		}
	}

	$GLOBALS['locks'] = array();
}

/** The kept answer of Try a question, from one of a person's numbers to the next. */
function tried( $from, $to ) {
	$key = 'T_wpcpm_hb_kept_try_';

	if ( isset( $GLOBALS['opts'][ $key . $from ] ) ) {
		$GLOBALS['opts'][ $key . $to ] = $GLOBALS['opts'][ $key . $from ];
		unset( $GLOBALS['opts'][ $key . $from ] );
	}
}

/** The page as the next request draws it: a flash is remembered for the length of a request, by person. */
function page( ?callable $draw = null ) {
	static $next = 900;

	$from = $GLOBALS['uid'];
	++$next;
	$GLOBALS['users'][ $next ] = $GLOBALS['users'][ $from ];
	$GLOBALS['umeta'][ $next ] = $GLOBALS['umeta'][ $from ] ?? array();
	tried( $from, $next );
	$GLOBALS['uid']            = $next;
	$GLOBALS['managers']       = array( 3, $next );
	$_GET                      = array( 'wpcpm_view' => 'settings', 'wpcpm_settings' => 'help' );

	ob_start();
	try {
		null === $draw ? WPCPM_Settings_View::render() : $draw();
	} catch ( Help_Refused $e ) {
		echo 'refused ' . $e->getCode(); // phpcs:ignore
	}
	$html = (string) ob_get_clean();

	$GLOBALS['umeta'][ $from ] = $GLOBALS['umeta'][ $next ] ?? array();
	$GLOBALS['uid']            = $from;
	tried( $next, $from );
	$_GET                      = array();

	return $html;
}

/** One card or fold of the page, by its anchor. */
function part( $html, $id ) {
	return 1 === preg_match( '#<section [^>]*id="' . preg_quote( $id, '#' ) . '".*?</section>#s', $html, $found ) ? $found[0] : '';
}
/** A part's head: array( its name, whether it is open, what it says ). */
function head( $part ) {
	preg_match( '#<h3 [^>]*>([^<]+)</h3>(?:<span class="wpcpm-ui-fold__phrase">([^<]*)</span>)?#', $part, $found );

	return array( plain( $found[1] ?? '' ), 1 !== preg_match( '#<details class="wpcpm-ui-fold">#', $part ), plain( $found[2] ?? '' ) );
}
function plain( $html ) { return trim( preg_replace( '/\s+/', ' ', html_entity_decode( strip_tags( (string) $html ), ENT_QUOTES ) ) ); }
/** What the page says is wrong, over its cards: the words, and where each link in them goes. */
function wrong( $html ) {
	preg_match_all( '#<p class="wpcpm-ui-intro wpcpm-settings__problem">(.*?)</p>#s', $html, $found );

	return array_map( static function ( $line ) { preg_match_all( '#href="([^"]+)"#', $line, $to ); return array( plain( $line ), array_map( 'plain', $to[1] ) ); }, $found[1] );
}
/** What a part says about a press. */
function said( $part ) {
	preg_match_all( '#<p class="wpcpm-dashboard__message wpcpm-dashboard__message--(\w+)[^>]*>(.*?)</p>#s', $part, $found, PREG_SET_ORDER );

	return array_map( static function ( $message ) { return array( $message[1], plain( $message[2] ) ); }, $found );
}
/** A request to admin-post.php, or to the handler given: where it leads, or its refusal's number and words. */
function send( callable $handler, array $post, $method = 'POST' ) {
	$_POST                     = $post;
	$_SERVER['REQUEST_METHOD'] = $method;

	try {
		$handler();
		$out = 'no answer';
	} catch ( Help_Redirect $e ) {
		$out = $e->getMessage();
	} catch ( Help_Refused $e ) {
		$out = $e->getCode() . ' ' . $e->getMessage();
	}

	$_POST = array();

	return $out;
}
/** Press the Save of a card as it is drawn, some answers changed; null leaves one out. */
function save( $set, array $changes = array(), $html = null ) {
	$form = part( null === $html ? page() : $html, 'wpcpm-settings-' . $set );
	$form = substr( $form, 0, (int) strpos( $form, '</form>' ) );
	$flat = array_filter( array_merge( browser_post( $form ), $changes ), static function ( $value ) { return null !== $value; } );
	parse_str( http_build_query( $flat ), $post );

	return send( array( new WPCPM_Settings_Screen(), 'handle_card_save' ), $post );
}
/** The hidden fields of one form of a part, the one that posts this action. */
function fields( $part, $action ) {
	preg_match_all( '#<form .*?</form>#s', $part, $forms );

	foreach ( $forms[0] as $form ) {
		$post = browser_post( $form );

		if ( ( $post['action'] ?? '' ) === $action ) {
			return $post;
		}
	}

	return array();
}

$tool    = new WPCPM_Handbook();
$rebuild = array( $tool, 'handle_rebuild' );
$try     = array( 'WPCPM_Help_Settings', 'handle_try' );
$card    = 'wpcpm-settings-need-help';
$mentor  = 'wpcpm-settings-ai-mentor';
$how     = 'wpcpm-settings-answer-models';

echo "=== The page, with everything well ===\n";
site();
$html = page();
preg_match_all( '#<section [^>]*id="([^"]+)"#', $html, $order );
ck( 'two cards, then the folds, in this order', $order[1], array( $card, $mentor, 'wpcpm-help-questions', 'wpcpm-help-messages', $how, 'wpcpm-help-try' ) );
ck( 'their names, which of them are open, and what a closed one holds', array_map( static function ( $id ) use ( $html ) { return head( part( $html, $id ) ); }, $order[1] ), array(
	array( 'Need help?', true, '' ),
	array( 'AI Mentor', true, '' ),
	array( 'Need help? questions in the last 7 days', false, 'None' ),
	array( 'AI Mentor messages in the last 7 days', false, 'None' ),
	array( 'How answers are made', false, 'Google, 2 passages' ),
	array( 'Try a question', false, '' ),
) );
ck( 'nothing is said to be wrong', wrong( $html ), array() );
$titles = array_values( WPCPM_Settings_Cards::group_titles() );
ck( 'the link Need help? and AI Mentor stands after Sponsors, before Site checks, and is the page shown', array(
	array_slice( $titles, -2 ),
	1 === preg_match( '#>Sponsors</a></li><li><a href="' . preg_quote( str_replace( '&', '&#038;', HELP ), '#' ) . '" aria-current="page">Need help\? and AI Mentor</a></li><li><a href="[^"]+">Site checks</a>#', $html ),
), array( array( 'Sponsors', 'Need help? and AI Mentor' ), true ) );
ck( 'no two parts share an ID', array_keys( array_filter( array_count_values( preg_match_all( '# id="([^"]+)"#', $html, $ids ) ? $ids[1] : array() ), static function ( $n ) { return $n > 1; } ) ), array() );
ck( 'the provider\'s key is nowhere, and no long dash', array( strpos( $html, KEY ), preg_match( '/\x{2013}|\x{2014}/u', $html ) ), array( false, 0 ) );
ck( 'drawing it asks the provider for no text, and whether it offers the model once in twelve hours', array( count( $GLOBALS['ai_lookups'] ), count( $GLOBALS['ai_prompts'] ), count( $GLOBALS['sent'] ), ( page() ? count( $GLOBALS['ai_lookups'] ) : 0 ), $GLOBALS['http'] ), array( 1, 0, 0, 1, array() ) );

echo "=== What is wrong is said at the top ===\n";
$tops = array();
site( array( 'handbook_enabled' => false ) );
$tops['off'] = wrong( page() );
site( array(), array( 'key' => '' ) );
$tops['none'] = wrong( $none = page() );
site( array( 'handbook_model' => 'gemini-gone' ) );
$tops['not offered'] = wrong( $not_offered = page() );
site( array(), array( 'provider' => array( 'fails' => new WordPress\AiClient\Providers\Http\Exception\ClientException( 'refused', 401 ) ) ) );
$tops['refused'] = wrong( $refused = page() );
site( array(), array( 'provider' => array( 'fails' => new RuntimeException( 'busy' ) ) ) );
$tops['unreachable'] = wrong( $unreachable = page() );
site( array(), array( 'index' => false ) );
$tops['empty'] = wrong( $empty = page() );
$connectors = 'https://example.test/wp-admin/options-connectors.php';
ck( 'each says what is wrong, what people get meanwhile, and where to put it right', $tops, array(
	'off'         => array( array( 'Off Need help? is switched off, so it and the AI Mentor answer nobody. Switch it on', array( '#' . $card ) ) ),
	'none'        => array( array( 'No provider No AI provider is set up. Need help? gives only the matching parts of the guides, and students do not get the AI Mentor. Set one up in WordPress, under Settings > Connectors', array( $connectors ) ) ),
	'not offered' => array( array( 'Wrong model The AI provider does not offer the model gemini-gone. Need help? gives only the matching parts of the guides, and students do not get the AI Mentor. Choose another model', array( '#' . $how ) ) ),
	'refused'     => array( array( 'Refused The AI provider refused this site. Need help? gives only the matching parts of the guides, and students do not get the AI Mentor. Check its key in WordPress, under Settings > Connectors', array( $connectors ) ) ),
	'unreachable' => array( array( 'AI not answering The AI provider is not answering right now. People get the matching parts of the guides, without a written answer. The site asks it again within 15 minutes. If this stays, check its key in WordPress, under Settings > Connectors', array( $connectors ) ) ),
	'empty'       => array( array( 'Empty index The index of the guides is empty, so no question finds an answer. Rebuild the index', array( '#' . $how ) ) ),
) );
ck( 'and the head of How answers are made says it too', array_map( static function ( $html ) use ( $how ) { return head( part( $html, $how ) )[2]; }, array( $none, $not_offered, $refused, $unreachable, $empty ) ), array( 'No AI provider, 2 passages', 'Google does not offer the model, 2 passages', 'Google refused this site, 2 passages', 'Google is not answering, 2 passages', 'Google, the index is empty' ) );
site( array( 'handbook_enabled' => false ), array( 'key' => '', 'index' => false ) );
ck( 'more than one thing wrong is a line each', array_map( static function ( $line ) { return strtok( $line[0], ' ' ); }, wrong( page() ) ), array( 'Off', 'No', 'Empty' ) );

echo "=== A rebuild already running ===\n";
site( array(), array( 'index' => false ) );
WPCPM_Lock::take( WPCPM_Guide_Sources::LOCK, 300 );
$html = page();
ck( 'the top says the empty index is being read now, and the fold has no button to press', array( wrong( $html ), substr_count( part( $html, $how ), 'Rebuild the index</button>' ), false !== strpos( plain( part( $html, $how ) ), 'A rebuild is running now. Open this page again in a few minutes.' ) ),
	array( array( array( 'Empty index The index of the guides is empty, and a rebuild is running now. Open this page again in a few minutes.', array() ) ), 0, true ) );
ck( 'a press from a page opened before comes back to the fold, open, and says so', array( send( $rebuild, array( '_wpnonce' => wp_create_nonce( 'wpcpm_guide_rebuild' ) ) ), head( $part = part( page(), $how ) )[1], said( $part ) ), array( HELP . '#' . $how, true, array( array( 'warning', 'A rebuild is already running.' ) ) ) );
site();
WPCPM_Lock::take( WPCPM_Guide_Sources::LOCK, 300 );
ck( 'with the index full nothing is wrong meanwhile', wrong( page() ), array() );

echo "=== The counts of seven days ===\n";
site();
$days = array( gmdate( 'Y-m-d', NOW - DAY_IN_SECONDS ), gmdate( 'Y-m-d', NOW ) );
$GLOBALS['opts'][ WPCPM_Handbook_Answer::OPT_COUNTS ] = array( $days[0] => array( 'answered' => 1200, 'failed' => 2 ), $days[1] => array( 'answered' => 7, 'nothing' => 3, 'not_sent' => 1 ) );
$GLOBALS['opts'][ WPCPM_Tutor::OPT_COUNTS ]           = array( $days[0] => array( 'answered' => 4, 'fallback' => 1, 'given_back' => 1 ), $days[1] => array( 'answered' => 5, 'failed' => 2, 'busy' => 1 ) );
$html = page();
/** A count table by its rows' names: name => the numbers, the last their total. */
function counts( $part ) {
	$rows = array();
	preg_match_all( '#<tr[^>]*><th scope="row"[^>]*>(.*?)</th>(.*?)</tr>#s', $part, $found, PREG_SET_ORDER );
	foreach ( $found as $row ) { preg_match_all( '#<td[^>]*>([^<]*)</td>#', $row[2], $cells ); $rows[ plain( $row[1] ) ] = array_map( static function ( $n ) { return (int) str_replace( ',', '', $n ); }, $cells[1] ); }
	return $rows;
}
$questions = counts( part( $html, 'wpcpm-help-questions' ) );
$messages  = counts( part( $html, 'wpcpm-help-messages' ) );
ck( 'a row for each way that happened, and one for all', array( $questions, $messages ), array(
	array( 'Answered' => array( 0, 0, 0, 0, 0, 1200, 7, 1207 ), 'Nothing found in the guides' => array( 0, 0, 0, 0, 0, 0, 3, 3 ), 'Failed after it was sent' => array( 0, 0, 0, 0, 0, 2, 0, 2 ), 'Failed before it was sent' => array( 0, 0, 0, 0, 0, 0, 1, 1 ), 'All questions' => array( 0, 0, 0, 0, 0, 1202, 11, 1213 ) ),
	array( 'Answered' => array( 0, 0, 0, 0, 0, 4, 5, 9 ), 'Ran out of time or calls' => array( 0, 0, 0, 0, 0, 1, 0, 1 ), 'A model call failed' => array( 0, 0, 0, 0, 0, 0, 2, 2 ), 'Sent while another was being answered' => array( 0, 0, 0, 0, 0, 0, 1, 1 ), 'All messages' => array( 0, 0, 0, 0, 0, 5, 8, 13 ), 'Place given back counted above too' => array( 0, 0, 0, 0, 0, 1, 0, 1 ) ),
) );
ck( 'the heads\' numbers are the tables\'', array( head( part( $html, 'wpcpm-help-questions' ) )[2], head( part( $html, 'wpcpm-help-messages' ) )[2] ), array(
	sprintf( '%s questions, %d failed', number_format( end( $questions['All questions'] ) ), end( $questions['Failed after it was sent'] ) + end( $questions['Failed before it was sent'] ) ),
	sprintf( '%d messages, %d failed', end( $messages['All messages'] ), end( $messages['Ran out of time or calls'] ) + end( $messages['A model call failed'] ) ),
) );
$sum = static function ( array $rows, array $but ) { $all = 0; foreach ( array_diff_key( $rows, array_flip( $but ) ) as $row ) { $all += end( $row ); } return $all; };
ck( 'and a total is the sum of its rows', array( $sum( $questions, array( 'All questions' ) ), $sum( $messages, array( 'All messages', 'Place given back counted above too' ) ) ), array( 1213, 13 ) );
ck( 'the ways nothing ended are named, so none is lost', array(
	false !== strpos( plain( part( $html, 'wpcpm-help-questions' ) ), 'None ended these ways: Answered without a source, Past the hourly limit, Past a person\'s daily limit, Past the site\'s daily limit, Asked while another was being answered.' ),
	false !== strpos( plain( part( $html, 'wpcpm-help-messages' ) ), 'None ended these ways: Answered without a source, Past a student\'s daily limit, Past the site\'s daily limit.' ),
), array( true, true ) );
ck( 'every way a question and a message can end has a name', array( array_keys( WPCPM_Help_Folds::question_ends() ), array_keys( WPCPM_Help_Folds::message_ends() ) ), array( WPCPM_Handbook_Answer::OUTCOMES, WPCPM_Tutor::OUTCOMES ) );
ck( 'on a phone each number stands beside its day, so nothing scrolls sideways: the shared table that stacks, every cell with its column\'s name', array(
	preg_match_all( '#<table class="wpcpm-ui-table wpcpm-ui-table--wide wpcpm-ui-table--pairs-8"#', $html ),
	preg_match_all( '#<td (?![^>]*data-label="[^"]+")#', part( $html, 'wpcpm-help-questions' ) . part( $html, 'wpcpm-help-messages' ) ),
	1 === preg_match( '#data-label="18 Nov">7</td><td [^>]*data-label="7 days">1,207</td>#', $html ),
), array( 2, 0, true ) );
$GLOBALS['opts'][ WPCPM_Handbook_Answer::OPT_COUNTS ] = array( $days[1] => array( 'answered' => 1 ) );
ck( 'one question is one', head( part( page(), 'wpcpm-help-questions' ) )[2], '1 question, none failed' );

echo "=== Twelve settings, each on one card ===\n";
site();
$html  = page();
$old   = array( 'handbook_enabled', 'handbook_model', 'handbook_backup_model', 'handbook_access', 'handbook_limit', 'handbook_to_mentors', 'tutor_on', 'tutor_open', 'tutor_accounts', 'tutor_turns', 'tutor_site_turns', 'tutor_memory' );
$sets  = WPCPM_Settings_Cards::GROUPS['help'];
$held  = array();
$drawn = array();
foreach ( $sets as $set ) {
	$held  = array_merge( $held, WPCPM_Settings::scopes()[ $set ] );
	$names = preg_match_all( '#<(?:input|select|textarea)\b(?![^>]*type="hidden")[^>]*name="([a-z_]+)"#', part( $html, 'wpcpm-settings-' . $set ), $found ) ? array_values( array_unique( $found[1] ) ) : array();
	$drawn[ $set ] = $names;
}
sort( $held );
$want = $old;
sort( $want );
ck( 'the three cards hold the twelve, no more and no less', $held, $want );
ck( 'each card draws the settings of its set, and the AI Mentor\'s the persona besides', $drawn, array( 'need-help' => WPCPM_Settings::scopes()['need-help'], 'ai-mentor' => array_merge( WPCPM_Settings::scopes()['ai-mentor'], array( 'tutor_persona' ) ), 'answer-models' => WPCPM_Settings::scopes()['answer-models'] ) );
ck( 'the old set is no set any more, and the tool keeps none', array( isset( WPCPM_Settings::scopes()['tool:handbook'] ), $tool->settings_keys() ), array( false, array() ) );

$changes = array(
	'need-help'     => array( array( 'handbook_enabled' => null, 'handbook_access' => 'manage', 'handbook_limit' => '9', 'handbook_to_mentors' => '1' ), array( 'handbook_enabled' => false, 'handbook_access' => 'manage', 'handbook_limit' => 9, 'handbook_to_mentors' => true ) ),
	'ai-mentor'     => array( array( 'tutor_on' => null, 'tutor_open' => 'listed', 'tutor_accounts' => "ana\n bo ", 'tutor_turns' => '12', 'tutor_site_turns' => '450', 'tutor_memory' => null ), array( 'tutor_on' => false, 'tutor_open' => 'listed', 'tutor_accounts' => "ana\nbo", 'tutor_turns' => 12, 'tutor_site_turns' => 450, 'tutor_memory' => false ) ),
	'answer-models' => array( array( 'handbook_model' => 'gemini-pro-latest', 'handbook_backup_model' => '' ), array( 'handbook_model' => 'gemini-pro-latest', 'handbook_backup_model' => '' ) ),
);
foreach ( $changes as $set => $change ) {
	site( array( 'tutor_memory' => true ) );
	$before = WPCPM_Settings::get();
	$back   = save( $set, $change[0] );
	$after  = WPCPM_Settings::get();
	$moved  = array_filter( $after, static function ( $value, $key ) use ( $before ) { return $value !== $before[ $key ]; }, ARRAY_FILTER_USE_BOTH );
	ksort( $moved );
	ksort( $change[1] );
	$title = WPCPM_Settings_Cards::titles()[ $set ];
	ck( $title . ': its Save writes each of its settings and no other card\'s, and comes back to it, open, with what happened', array( $moved, $back, head( $part = part( page(), 'wpcpm-settings-' . $set ) )[1], said( $part ) ), array( $change[1], HELP . '#wpcpm-settings-' . $set, true, array( array( 'success', '"' . $title . '" is saved. It counts from now on.' ) ) ) );
}
site( array( 'handbook_to_mentors' => true, 'tutor_memory' => true ) );
$before = WPCPM_Settings::get();
foreach ( $sets as $set ) { save( $set ); }
ck( 'three Saves with nothing changed change nothing', WPCPM_Settings::get(), $before );

echo "=== Switching the AI Mentor off, and whom a list leaves out ===\n";
site();
$part = part( page(), $mentor );
ck( 'the switch stands first on its card, is on, and says that the notes stay', array(
	1 === preg_match( '#<input[^>]*name="tutor_on"[^>]*checked#', $part ),
	strpos( $part, 'name="tutor_on"' ) < strpos( $part, 'name="tutor_open"' ),
	false !== strpos( plain( $part ), 'Off: nobody can use it, and the students\' notes are kept, up to 90 days after their last message.' ),
	false === strpos( plain( $part ), 'leave it empty' ),
), array( true, true, true, true ) );
$GLOBALS['losing'] = array( 21, 22, 23 );
ck( 'switched off, it asks nothing, for no notes go', array( save( 'ai-mentor', array( 'tutor_on' => null ) ), WPCPM_Settings::get()['tutor_on'] ), array( HELP . '#wpcpm-settings-ai-mentor', false ) );
site();
$asked = save( 'ai-mentor', array( 'tutor_open' => 'listed', 'tutor_accounts' => '', 'tutor_turns' => '12', 'tutor_persona' => 'Speak plainly.' ) );
ck( 'a save that costs students their notes asks first, and has written nothing', array(
	false !== strpos( plain( $asked ), '3 students with AI Mentor notes could no longer use the AI Mentor. The next nightly run would delete those notes, and nothing brings them back. To keep them, go back and switch the AI Mentor off instead.' ),
	false !== strpos( $asked, 'Save and delete the notes' ), WPCPM_Settings::get()['tutor_open'], WPCPM_Settings::get()['tutor_turns'], get_option( WPCPM_Tutor::OPT_PERSONA, 'none' ),
), array( true, true, 'students', 30, 'none' ) );
$form = browser_post( '<form' . explode( '</form>', explode( '<form', $asked, 2 )[1], 2 )[0] );
parse_str( http_build_query( $form ), $post );
$GLOBALS['losing'] = array( 21, 22, 23, 24 );
$again = send( array( new WPCPM_Settings_Screen(), 'handle_card_save' ), $post );
ck( 'a yes given for three students is no yes for a fourth, who got notes since: it is asked again, and nothing is written', array( false !== strpos( plain( $again ), '4 students with AI Mentor notes could no longer use the AI Mentor.' ), WPCPM_Settings::get()['tutor_open'] ), array( true, 'students' ) );
$GLOBALS['losing'] = array( 21, 22, 23 );
$back = send( array( new WPCPM_Settings_Screen(), 'handle_card_save' ), $post );
ck( 'pressed again it saves all that was typed, once', array( $back, WPCPM_Settings::get()['tutor_open'], WPCPM_Settings::get()['tutor_turns'], get_option( WPCPM_Tutor::OPT_PERSONA ) ), array( HELP . '#wpcpm-settings-ai-mentor', 'listed', 12, 'Speak plainly.' ) );
site();
$GLOBALS['losing'] = array( 21 );
ck( 'one student is one', false !== strpos( plain( save( 'ai-mentor', array( 'tutor_open' => 'listed', 'tutor_accounts' => '' ) ) ), 'One student with AI Mentor notes could no longer use the AI Mentor.' ), true );
$part = part( page(), $mentor );
ck( 'and somebody who goes back finds what they typed, and reads that it is not saved', array( 1 === preg_match( '#value="listed"[^>]*checked#', $part ), false !== strpos( plain( $part ), 'Not saved yet: students would lose their AI Mentor notes.' ), WPCPM_Settings::get()['tutor_open'] ), array( true, true, 'students' ) );
unset( $GLOBALS['losing'] );
ck( 'with nobody\'s notes at stake the list is saved at once', array( save( 'ai-mentor', array( 'tutor_open' => 'listed', 'tutor_accounts' => '' ) ), WPCPM_Settings::get()['tutor_open'] ), array( HELP . '#wpcpm-settings-ai-mentor', 'listed' ) );

site();
save( 'ai-mentor', array( 'tutor_persona' => 'Speak plainly.' ) );
$kept = get_option( WPCPM_Tutor::OPT_PERSONA );
save( 'need-help', array( 'tutor_persona' => 'Speak rudely.' ) );
ck( 'the persona is saved by the AI Mentor\'s card, and by no other whatever it posts', array( $kept, get_option( WPCPM_Tutor::OPT_PERSONA ) ), array( 'Speak plainly.', 'Speak plainly.' ) );

// A page opened before somebody else changed the persona.
site();
update_option( WPCPM_Tutor::OPT_PERSONA, "Speak plainly.\r\nBe kind." );
$opened = page();
update_option( WPCPM_Tutor::OPT_PERSONA, 'Speak warmly.' );
save( 'ai-mentor', array( 'tutor_turns' => '12' ), $opened );
$part = part( page(), $mentor );
ck( 'a Save that did not touch the persona leaves the one saved meanwhile, and says nothing of it', array( get_option( WPCPM_Tutor::OPT_PERSONA ), WPCPM_Settings::get()['tutor_turns'], array_column( said( $part ), 0 ) ), array( 'Speak warmly.', 12, array( 'success' ) ) );
save( 'ai-mentor', array( 'tutor_persona' => 'Speak like a coach.', 'tutor_turns' => '14' ), $opened );
$part = part( page(), $mentor );
$else = ': ' . WPCPM_Settings_Screen::changed_elsewhere();
ck( 'one that changed it as well keeps the one saved meanwhile too, and names it beside the other settings kept', array( get_option( WPCPM_Tutor::OPT_PERSONA ), array_slice( said( $part ), 1 ), 1 === preg_match( '#<details class="wpcpm-ui-fold wpcpm-ui-fold--inner" open><summary[^>]*>(?:(?!</summary>).)*How the AI Mentor speaks#s', $part ) ), array( 'Speak warmly.', array( array( 'warning', 'Messages a day for each student' . $else ), array( 'warning', 'AI Mentor persona' . $else ) ), true ) );
save( 'ai-mentor', array( 'tutor_persona' => "Speak plainly.\r\nBe brief." ) );
$text = get_option( WPCPM_Tutor::OPT_PERSONA );
save( 'ai-mentor', array( 'tutor_persona' => '' ) );
ck( 'on a page that is up to date it is changed and emptied as before', array( $text, get_option( WPCPM_Tutor::OPT_PERSONA, 'none' ) ), array( "Speak plainly.\r\nBe brief.", 'none' ) );

site( array( 'handbook_model' => 'gemini-pro-latest' ) );
save( 'answer-models', array( 'handbook_model' => ' ' ) );
$part = part( page(), $how );
ck( 'an empty Model is put back to the default, and the card says so', array( WPCPM_Settings::get()['handbook_model'], said( $part ) ), array( WPCPM_Settings::defaults()['handbook_model'], array( array( 'success', '"How answers are made" is saved. It counts from now on.' ), array( 'warning', 'Model cannot be empty, so the default was put back.' ) ) ) );
site();
$GLOBALS['persona_saves'] = array( array( 'time' => NOW, 'actor' => 3 ) );
ck( 'its fold says when it was changed last, and by whom', false !== strpos( plain( part( page(), $mentor ) ), 'Last changed on 18 November 2026 by Administrator Example' ), true );
WPCPM_AI_Call::provider();
$checked = is_array( WPCPM_AI_Call::check() );
save( 'need-help' );
$still = is_array( WPCPM_AI_Call::check() );
save( 'answer-models' );
ck( 'a Save of How answers are made has the provider looked up again, as a Save of the old screen did', array( $checked, $still, WPCPM_AI_Call::check() ), array( true, true, null ) );

echo "=== Try a question ===\n";
$words  = json_encode( array( 'language' => 'English', 'words' => array( 'weekly', 'report' ) ) );
$answer = json_encode( array( 'answer' => 'Send it on **Friday**.', 'cited' => array( 1 ), 'found' => true ) );
$ask    = 'When is the "weekly" report due?';
site();
$form = fields( part( page(), 'wpcpm-help-try' ), 'wpcpm_help_try' );
$form['wpcpm_help_question'] = $ask;
$GLOBALS['replies'] = array( $words, $answer );
$back = send( $try, $form );
$asked = count( $GLOBALS['sent'] );
$html = page();
$part = part( $html, 'wpcpm-help-try' );
ck( 'a press leads back to the fold, open, with the answer and its source, and the address holds no question', array( $back, head( $part )[1], said( $part ), substr_count( $part, '<strong>Friday</strong>' ), 1 === preg_match( '#<a href="https://example.test/administrator-guide/\#weekly-report"[^>]*>#', $part ) ), array( HELP . '#wpcpm-help-try', true, array( array( 'success', 'The answer to: ' . $ask ) ), 1, true ) );
ck( 'one press is one answer: the two calls of one question, one question counted, and none more for the page or a reload', array( $asked, count( $GLOBALS['sent'] ), array_sum( WPCPM_Handbook_Answer::counts( 1 )[ $days[1] ] ), said( part( page(), 'wpcpm-help-try' ) ), count( $GLOBALS['sent'] ) ), array( 2, 2, 1, array(), 2 ) );
ck( 'the question is in the box again, to change a word of it', browser_post( $part )['wpcpm_help_question'], $ask );
$GLOBALS['replies'] = array( $words, json_encode( array( 'answer' => 'Perhaps.', 'cited' => array(), 'found' => true ) ) );
send( $try, $form );
ck( 'an answer that points to no passage says so', said( part( page(), 'wpcpm-help-try' ) )[0], array( 'warning', 'This answer does not point to a passage of the guides, so it could not be checked against them. Treat it as unconfirmed.' ) );
$calls = count( $GLOBALS['sent'] );
ck( 'an empty question asks nothing and says so, at the fold', array( send( $try, array( 'wpcpm_help_question' => ' ' ) + $form ), count( $GLOBALS['sent'] ) - $calls, head( $part = part( page(), 'wpcpm-help-try' ) )[1], said( $part ) ), array( HELP . '#wpcpm-help-try', 0, true, array( array( 'error', 'Type a question, then press Ask.' ) ) ) );
WPCPM_Settings::patch( array( 'handbook_limit' => 1 ) );
send( $try, $form );
ck( 'the limits of the question box count here too', array( count( $GLOBALS['sent'] ) - $calls, false !== strpos( plain( part( page(), 'wpcpm-help-try' ) ), 'The answer to: ' . $ask ) ), array( 0, true ) );
// What was asked waits ten minutes for the page it is shown on, as an answer kept for a reload does, and then it is gone.
site();
$GLOBALS['replies'] = array( $words, $answer );
send( $try, $form );
$key = WPCPM_Handbook_Answer::KEPT_PREFIX . 'try_3';
ck( 'an answer nobody came back for is kept for ten minutes, where the site deletes what is past its time, and not with the account', array( $GLOBALS['expires'][ $key ] ?? 0, false !== strpos( json_encode( $GLOBALS['umeta'] ), 'weekly' ) ), array( 600, false ) );
$GLOBALS['opts'][ 'T_' . $key ]['at'] = time() - 601;
ck( 'and is not shown after them', array( head( $part = part( page(), 'wpcpm-help-try' ) )[1], said( $part ), isset( $GLOBALS['opts'][ 'T_' . $key ] ) ), array( false, array(), false ) );
ck( 'under the box and before the button: who is answered, from what, what a press costs and what it counts toward', 1 === preg_match( '#Your question\s*You are answered as an Administrator, from every guide\. A student is answered only from what students may read\.\s*Each press sends one question to the AI provider, which costs money\. It counts toward your own limit\.\s*Ask$#', plain( part( $html, 'wpcpm-help-try' ) ) ), true );

echo "=== Who may press, and how ===\n";
site();
$form = array( 'wpcpm_help_question' => $ask, '_wpnonce' => wp_create_nonce( 'wpcpm_help_try' ) );
$read = array( '_wpnonce' => wp_create_nonce( 'wpcpm_guide_rebuild' ) );
$at   = WPCPM_Guide_Index::state();
$GLOBALS['uid'] = 2;
$no = 'You do not have permission to manage the program.';
ck( 'no right: refused before anything else', array( send( $try, $form ), send( $rebuild, $read ) ), array( '403 ' . $no, '403 ' . $no ) );
$GLOBALS['uid'] = 3;
ck( 'a wrong nonce is refused', array( send( $try, array( '_wpnonce' => 'x' ) + $form ), send( $rebuild, array( '_wpnonce' => 'x' ) ) ), array( '403 wrong nonce', '403 wrong nonce' ) );
ck( 'a GET is refused, with the way to do it', array( send( $try, $form, 'GET' ), send( $rebuild, $read, 'GET' ) ), array( '405 Ask from the box under Try a question, on the Settings page of the Administrator Dashboard.', '405 Rebuild the index from its button under How answers are made, on the Settings page of the Administrator Dashboard.' ) );
ck( 'and none of the six asked the provider or touched the index', array( $GLOBALS['sent'], $GLOBALS['ai_prompts'], $GLOBALS['umeta'][3] ?? array(), WPCPM_Guide_Index::state() ), array( array(), array(), array(), $at ) );
$press = array( new WPCPM_Settings_Screen(), 'handle_card_save' );
$GLOBALS['uid'] = 2;
$nobody = send( $press, array() );
$GLOBALS['uid'] = 3;
ck( 'a card\'s Save refuses both too, before it leaves a message', array( $nobody, send( $press, array(), 'GET' ), $GLOBALS['umeta'] ), array( '403 ' . $no, '405 Press Save on the card, on the Settings page of the Administrator Dashboard.', array() ) );
$GLOBALS['uid'] = 2;
ck( 'somebody who does not manage the program is drawn nothing', WPCPM_Help_Settings_drawn(), '' );
/** The page for an account that does not manage the program. */
function WPCPM_Help_Settings_drawn() { ob_start(); WPCPM_Settings_View::render(); return (string) ob_get_clean(); }
$GLOBALS['uid'] = 3;
( new WPCPM_Handbook() )->boot();
ck( 'both presses are answered, whether Need help? is on or off', array( isset( $GLOBALS['hooked']['admin_post_wpcpm_help_try'] ), isset( $GLOBALS['hooked']['admin_post_wpcpm_guide_rebuild'] ) ), array( true, true ) );

echo "=== Rebuild the index says what happened ===\n";
$book = array( array( 'id' => 9, 'link' => 'https://make.wordpress.org/community/handbook/education/credits/faq/', 'title' => array( 'rendered' => 'Program FAQ' ), 'modified_gmt' => '2026-11-01 00:00:00', 'content' => array( 'rendered' => '<h2 id="a">Weeks</h2><p>The program is twelve weeks long.</p>' ) ) );
$post = fields( part( page(), $how ), 'wpcpm_guide_rebuild' );
$ends = array();
/** Press it with the site in some state: what the fold says, whether the index is marked as built, and the handbook's tag. */
function rebuilt( array $post, $book, ?callable $set = null ) {
	site();
	foreach ( $GLOBALS['pages'] as $path => $page ) { $page->post_title = 'student-guide' === $path ? 'Student guide' : 'Administrator guide'; $page->post_content = '<h2 id="w">Week</h2><p>Send the report on Friday.</p>'; }
	$GLOBALS['handbook'] = $book;
	null === $set || $set();
	$to   = send( array( new WPCPM_Handbook(), 'handle_rebuild' ), $post );
	$part = part( page(), 'wpcpm-settings-answer-models' );
	return array( $to === HELP . '#wpcpm-settings-answer-models' && head( $part )[1], said( $part ), WPCPM_Guide_Index::state()['built_for'] ?? '', 1 === preg_match( '#The handbook in the index</span>.*?</summary>#s', $part, $fold ) && preg_match( '#wpcpm-status--red[^>]*>(.*?)</span>#s', $fold[0], $tag ) ? plain( $tag[1] ) : '' );
}
ck( 'the button posts its action and its nonce, and nothing else', array_keys( $post ), array( 'action', '_wpnonce' ) );
ck( 'all read: green, with how many passages the index holds, back at the open fold', rebuilt( $post, $book ), array( true, array( array( 'success', 'The index was rebuilt: 3 passages.' ) ), WPCPM_VERSION, '' ) );
ck( 'the handbook not read: amber, with why, and its fold is red', rebuilt( $post, null ), array( true, array( array( 'warning', 'The guides and the FAQ were read again, but not the handbook. The handbook could not be reached. The index keeps what it held of the handbook.' ) ), '', 'Last reading failed' ) );
ck( 'a guide that could not be written: red, by its name', rebuilt( $post, $book, static function () { $GLOBALS['wpdb']->refuse = 'page:801'; } ), array( true, array( array( 'error', 'The index is not complete. These could not be written to it: Student guide. Until they are, a question about them may find no answer. Press Rebuild the index again.' ) ), '', '' ) );
ck( 'a page of the handbook that could not be written: red, and its fold says how many', rebuilt( $post, $book, static function () { $GLOBALS['wpdb']->refuse = 'handbook:9'; } ), array( true, array( array( 'error', 'The index is not complete. 1 of the handbook\'s pages could not be updated in the index. The next run tries again.' ) ), '', '1 not read' ) );
$lost = rebuilt( $post, $book, static function () { $GLOBALS['taken'] = true; } );
unset( $GLOBALS['taken'], $GLOBALS['locks'] );
ck( 'a run that lost its place halfway: amber, and no word of one that was running before', array_slice( $lost, 0, 3 ), array( true, array( array( 'warning', 'The rebuild stopped halfway: it took longer than 5 minutes, and another one took its place. Open this page again in a few minutes.' ) ), '' ) );
site();
$GLOBALS['opts'][ WPCPM_Guide_Sources::OPT_HANDBOOK ] = array( 'synced_at' => NOW, 'ok' => false, 'error' => 'The handbook answered with HTTP 503.', 'pages' => 0 );
ck( 'the tag is there without a press too, while the last reading is a failed one', 1 === preg_match( '#The handbook in the index</span>.*?Last reading failed.*?</summary>#s', part( page(), $how ) ), true );

echo "=== One date for what was read together ===\n";
/** The list of the guides as it is drawn: what stands over it, and its lines. */
function listed( $title = 'The guides in the index' ) {
	preg_match( '#' . $title . '</span>.*?</details>#s', part( page(), 'wpcpm-settings-answer-models' ), $fold );
	preg_match_all( '#<p class="wpcpm-ui-intro[^>]*>(.*?)</p>#s', $fold[0], $over );
	preg_match_all( '#<li>(.*?)</li>#s', $fold[0], $lines );
	return array( array_map( 'plain', $over[1] ), array_map( 'plain', $lines[1] ) );
}
/** Say when each source was read. */
function read_at( array $times ) {
	$state = WPCPM_Guide_Index::state();
	foreach ( $times as $source => $at ) { $state['sources'][ $source ] = array( 'indexed_at' => $at ) + ( $state['sources'][ $source ] ?? array( 'kind' => 'handbook', 'title' => ucfirst( strtr( $source, ':', ' ' ) ), 'passages' => 2 ) ); }
	update_option( WPCPM_Guide_Index::OPT_STATE, $state );
}
site();
read_at( array( 'page:805' => NOW, 'page:801' => NOW + 70 ) );
ck( 'two guides read in one run have one date, over the list', listed(), array( array( 'Indexed on 18 November 2026 11:07.' ), array( 'Administrator guide: 1 passage', 'Student guide: 1 passage' ) ) );
read_at( array( 'page:801' => NOW + 70, 'page:9' => NOW - 40, 'page:805' => NOW - DAY_IN_SECONDS ) );
$state = WPCPM_Guide_Index::state();
$state['sources']['page:9'] = array( 'kind' => 'faq', 'title' => 'FAQ' ) + $state['sources']['page:9'];
update_option( WPCPM_Guide_Index::OPT_STATE, $state );
ck( 'and one read at another time has its own beside it', listed(), array( array( 'Indexed on 18 November 2026 11:07, but for the ones with a date of their own.' ), array( 'Administrator guide: 1 passage, indexed 17 November 2026 11:06', 'Student guide: 1 passage', 'FAQ: 2 passages' ) ) );
$GLOBALS['opts'][ WPCPM_Guide_Sources::OPT_HANDBOOK ] = array( 'synced_at' => NOW + 90, 'ok' => true, 'error' => '', 'pages' => 2 );
read_at( array( 'handbook:1' => NOW + 80, 'handbook:2' => NOW + 85 ) );
$same = listed( 'The handbook in the index' );
$GLOBALS['opts'][ WPCPM_Guide_Sources::OPT_HANDBOOK ]['synced_at'] = NOW + DAY_IN_SECONDS;
ck( 'the handbook\'s pages: no date when it is the last sync\'s, and one when they are older', array( $same, listed( 'The handbook in the index' )[0] ), array( array( array( 'The handbook last synced 18 November 2026 11:08: 2 pages.' ), array( 'Handbook 1: 2 passages', 'Handbook 2: 2 passages' ) ), array( 'The handbook last synced 19 November 2026 11:06: 2 pages. Indexed on 18 November 2026 11:08.' ) ) );

echo "=== What stands beside the buttons, and the folds a link leads to ===\n";
site();
$html = page();
$css  = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/css/settings.css' );
ck( 'Rebuild the index says when the site reads the guides by itself', false !== strpos( plain( part( $html, $how ) ), 'Reads every guide, the FAQ and the handbook again. The site also does it by itself: a guide or the FAQ when it is saved, the handbook once a day.' ), true );
ck( 'and stands apart from the handbook\'s fold: under the line every such fold ends with, and further from it than what belongs to a fold', array( 1 === preg_match( '#</details><form class="wpcpm-settings__rebuild"#', part( $html, $how ) ), preg_match( '#\n\.wpcpm-settings \.wpcpm-ui-fold--inner \+ \.wpcpm-settings__rebuild \{\s*margin-top: var\( --wpcpm-f-apart \);\s*\}#', $css ) ), array( true, 1 ) );
ck( 'a message is green, amber or red by what it says, as on the other pages of the dashboard', array_map( static function ( $tone ) use ( $css ) { return preg_match( '#\.wpcpm-administrator--settings\.wpcpm-ui-on \[data-wpcpm-card-message\]\.is-' . $tone . ' \{\s*border-inline-start-color: var\( --#', $css ); }, array( 'success', 'warning', 'error' ) ), array( 1, 1, 1 ) );
ck( 'the persona\'s box is the first thing in its fold, so no space is left for something before it', 1 === preg_match( '#How the AI Mentor speaks(?:(?!</summary>).)*</summary><div class="wpcpm-ui-fold__body"><div class="wpcpm-ui-field#s', part( $html, $mentor ) ), true );
ck( 'two numbers in a row stand on one line when a name takes two', preg_match( '#\n\.wpcpm-settings__row \{\s*align-items: end;\s*\}#', $css ), 1 );
ck( 'each Save says from when it applies, and what a wrong model costs', array( false !== strpos( plain( part( $html, $mentor ) ), 'It applies from the next message on. If a change would cost students their AI Mentor notes, you are asked first.' ), false !== strpos( plain( part( $html, $how ) ), 'It applies from the next question on. If the provider does not offer the model, students lose the AI Mentor until you save one that it offers.' ), strpos( $html, 'It counts from' ) ), array( true, true, false ) );
/** Whether a page brings the script that opens the fold a link leads to. */
function opens( callable $draw ) { $GLOBALS['assets'] = array(); page( $draw ); return in_array( 'wpcpm-dashboard-open', array_column( array_filter( $GLOBALS['assets'], static function ( $asset ) { return 'script' === $asset[0]; } ), 1 ), true ); }
$there = opens( array( 'WPCPM_Settings_View', 'render' ) );
$GLOBALS['dashboard']  = '';
$GLOBALS['admin_side'] = true;
ck( 'a link to a closed fold opens it, in wp-admin too', array( $there, opens( array( $tool, 'render_admin_page' ) ) ), array( true, true ) );

echo "=== The old address, and the screen in wp-admin ===\n";
site();
/** An old address opened with the dashboard there: where it leads. */
function opened( array $query, array $post = array() ) {
	$GLOBALS['plugin_page'] = $query['page'];
	$_GET                   = $query;
	$out                    = send( array( 'WPCPM_Admin_Redirects', 'handle_denied_page' ), $post );
	$_GET                   = array();
	unset( $GLOBALS['plugin_page'] );
	return $out;
}
ck( 'it opens the new page; a question in it opens Try a question, and is not carried on', array( opened( array( 'page' => 'wpcpm-tool-handbook' ) ), opened( array( 'page' => 'wpcpm-tool-handbook', 'wpcpm_ask' => 'Who is Ana?', 'wpcpm_ask_nonce' => 'x' ) ) ), array( HELP, HELP . '#wpcpm-help-try' ) );
$html = page();
ck( 'the browser keeps #settings, which stands over the cards of the new page', array( substr_count( $html, 'id="settings"' ), strpos( $html, 'id="settings"' ) < strpos( $html, 'id="' . $card . '"' ) ), array( 1, true ) );
$GLOBALS['uid'] = 2;
ck( 'somebody who does not manage the program keeps WordPress\'s own answer', opened( array( 'page' => 'wpcpm-tool-handbook' ) ), 'no answer' );
$GLOBALS['uid'] = 3;
ck( 'the tool is in no menu', $tool->listed(), false );
$before = WPCPM_Settings::get();
$stale  = array( WPCPM_Settings_Screen::SETTINGS_NONCE => wp_create_nonce( WPCPM_Settings_Screen::SETTINGS_NONCE ), 'wpcpm_tab' => 'tool:handbook', 'handbook_limit' => '3' );
ck( 'a Save on a page opened before the move saves nothing and says so on the new page', array( opened( array( 'page' => 'wpcpm-tool-handbook' ), $stale ), WPCPM_Settings::get() === $before, said( page() ) ), array( HELP, true, array( array( 'error', 'Nothing was saved: that page was opened before its settings moved here. Make your change in the card below and press its Save.' ) ) ) );

$GLOBALS['dashboard'] = '';
ck( 'while the dashboard has no page the tool is in the menu, and its address stays', array( $tool->listed(), opened( array( 'page' => 'wpcpm-tool-handbook' ) ), WPCPM_Settings_View::group_url( 'help' ), WPCPM_Settings_View::card_url( 'ai-mentor' ) ), array( true, 'no answer', OLD, OLD . '#' . $mentor ) );
$GLOBALS['admin_side'] = true;
$html = page( array( $tool, 'render_admin_page' ) );
preg_match_all( '#<section [^>]*id="([^"]+)"#', $html, $there );
ck( 'and its screen draws the same cards and folds', array( $there[1], substr_count( $html, '<h1>Need help?</h1>' ) ), array( $order[1], 1 ) );
ck( 'a Save there comes back there', save( 'need-help', array( 'handbook_limit' => '4' ), $html ), OLD . '#' . $card );
ck( 'and so does a rebuild', send( $rebuild, $read ), OLD . '#' . $how );
ck( 'and an old Save, which says it saved nothing', array( send( array( new WPCPM_Settings_Screen(), 'handle_settings_save' ), $stale ), substr_count( page( array( $tool, 'render_admin_page' ) ), 'Nothing was saved: that page was opened before its settings moved here.' ) ), array( OLD, 1 ) );
$GLOBALS['uid'] = 2;
ck( 'the screen refuses an account that does not manage the program', send( array( $tool, 'render_admin_page' ), array() ), '403 ' . $no );

ck( 'the one address any of it asked for is the handbook\'s, by the rebuild, and no network was there to answer', array_values( array_unique( array_map( static function ( $asked ) { return strtok( $asked[0], '?' ); }, $GLOBALS['http'] ) ) ), array( WPCPM_Guide_Sources::HANDBOOK_ROUTE ) );

printf( "\n%d checks, %s\n", $pass + $fail, 0 === $fail ? 'ALL PASS' : $fail . ' FAILURE(S)' );
exit( 0 === $fail ? 0 : 1 );
