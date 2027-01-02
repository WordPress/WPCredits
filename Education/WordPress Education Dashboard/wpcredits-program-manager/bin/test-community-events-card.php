<?php
/**
 * The card of the community events on the Settings page (`WPCPM_Community_Events_Card`).
 *
 * What is pinned here and why:
 *
 * - **The head says the value**, as every card that starts closed does: off, or how many events there are.
 * - **Switched off the card is one box**, and reads nothing.
 * - **Switched on it says when the last good reading was, and for each list how many events are ahead**: one list for each
 *   country, then that of the WordCamps, and last the WordPress groups, of which it counts the active ones. One that gave no
 *   good answer is named as such.
 * - **What came from outside is printed as text.**
 *
 * Run from the plugin root:  php bin/test-community-events-card.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );

function __( $text, $domain = '' ) { return $text; }
function _n( $one, $many, $n, $domain = '' ) { return 1 === (int) $n ? $one : $many; }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function esc_html__( $text, $domain = '' ) { return esc_html( $text ); }
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function esc_url( $url ) { return esc_attr( $url ); }
function number_format_i18n( $n ) { return number_format( (float) $n ); }
function get_option( $name, $default = false ) { return array( 'date_format' => 'j M Y', 'time_format' => 'H:i' )[ $name ] ?? $default; }
function wp_date( $format, $at = null ) { return gmdate( $format, $at ); }
function remove_accents( $text ) { return $text; }

class WPCPM_Community_Events {
	const SETTING = 'community_events_enabled';
	public static $asked  = 0;
	public static $record = array();
	public static function record() { ++self::$asked; return self::$record; }
}
class WPCPM_Settings_Cards {
	public static function box( $name, $label, $hint, array $settings ) { echo '<label>' . ( empty( $settings[ $name ] ) ? '[ ] ' : '[x] ' ) . $name . ': ' . $label . '</label><p>' . $hint . '</p>'; }
}

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dates.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ui.php';

$fail = 0;
$pass = 0;
function ck( $label, $actual, $expected = true ) {
	global $fail, $pass;
	if ( $actual === $expected ) { ++$pass; echo "ok   $label\n"; return; }
	++$fail;
	echo "FAIL $label\n       expected: " . var_export( $expected, true ) . "\n       actual:   " . var_export( $actual, true ) . "\n";
}

if ( ! is_file( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-community-events-card.php' ) ) {
	echo "FAIL the class WPCPM_Community_Events_Card is not there\n1 FAILURE(S)\n";
	exit( 1 );
}
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-community-events-card.php';

function card( bool $on ): string {
	ob_start();
	WPCPM_Community_Events_Card::render_fields( array( 'community_events_enabled' => $on ) );
	return (string) ob_get_clean();
}
function words( string $html ): string { return trim( preg_replace( '/\s*\|[\s|]*/', ' | ', html_entity_decode( strip_tags( preg_replace( '~</(p|label|th|td|span|caption)>~', '|', $html ) ), ENT_QUOTES ) ), ' |' ); }

/** 2 January 2027, 14:30 UTC. */
const AT = 1798900200;
$box     = 'community_events_enabled: Show WordPress community events to students | On the Events page of their Student Report Card: near their school, in its country, WordCamps and online.';
$land    = static function ( $name, $count, $at = AT, $failed = false ) { return array( 'name' => $name, 'at' => $at, 'failed' => $failed, 'late' => false, 'count' => $count ); };

ck( 'switched off: the box alone, and nothing is read', array( words( card( false ) ), WPCPM_Community_Events_Card::phrase( array( 'community_events_enabled' => false ) ), WPCPM_Community_Events::$asked ), array( '[ ] ' . $box, 'Off', 0 ) );

WPCPM_Community_Events::$record = array( 'since' => AT, 'tried' => 0, 'late' => false, 'stopped' => false, 'countries' => array(), 'camps' => $land( 'WordCamps', 0, 0 ), 'groups' => $land( 'WordPress groups', 0, 0 ) );
ck( 'switched on and not read yet', array( words( card( true ) ), WPCPM_Community_Events_Card::phrase( array( 'community_events_enabled' => true ) ) ), array( '[x] ' . $box . ' | Not read yet. The first reading starts by itself in a few minutes.', 'On, not read yet' ) );

WPCPM_Community_Events::$record = array( 'since' => AT, 'tried' => AT, 'late' => false, 'stopped' => false, 'countries' => array(), 'camps' => $land( 'WordCamps', 0 ), 'groups' => $land( 'WordPress groups', 0, 0 ) );
ck( 'read, with no country to ask about: the WordCamps, and the groups, which are read later in the day', array( words( card( true ) ), WPCPM_Community_Events_Card::phrase( array( 'community_events_enabled' => true ) ) ), array( '[x] ' . $box . ' | Last good reading: 2 Jan 2027 14:30. Events still to come and active groups, by list: | List | How many | Last good reading | WordCamps | 0 | 2 Jan 2027 14:30 | WordPress groups | 0 | Never', 'On, no events' ) );
WPCPM_Community_Events::$record['camps'] = $land( 'WordCamps', 9, AT + 60 );
ck( 'and the head counts them', WPCPM_Community_Events_Card::phrase( array( 'community_events_enabled' => true ) ), 'On, 9 WordCamps' );

WPCPM_Community_Events::$record['groups']    = $land( 'WordPress groups', 239, AT - 36000, true );
WPCPM_Community_Events::$record['countries'] = array( 'ZZ' => $land( 'Zeta <b>', 1 ), 'AA' => $land( 'Alpha', 1200, AT - 90000, true ), 'BB' => $land( 'Beta', 0, 0, true ) );
$html = card( true );
ck( 'the last good reading, then the countries by name, the WordCamps and the groups, each with what it has now and its own last good reading', words( $html ), '[x] ' . $box . ' | Last good reading: 2 Jan 2027 14:31. Events still to come and active groups, by list: | List | How many | Last good reading | Alpha | 1,200 | 1 Jan 2027 13:30 The last try got no good answer. | Beta | 0 | Never The last try got no good answer. | Zeta <b> | 1 | 2 Jan 2027 14:30 | WordCamps | 9 | 2 Jan 2027 14:31 | WordPress groups | 239 | 2 Jan 2027 04:30 The last try got no good answer.' );
ck( 'the head counts the events, and no groups', WPCPM_Community_Events_Card::phrase( array( 'community_events_enabled' => true ) ), 'On, 1,201 events in 3 countries, 9 WordCamps' );
ck( 'a name is printed as text', substr_count( $html, 'Zeta &lt;b&gt;' ), 1 );

WPCPM_Community_Events::$record['countries'] = array( 'AA' => $land( 'Alpha', 0, 0, true ) );
WPCPM_Community_Events::$record['camps']     = $land( 'WordCamps', 0, 0, true );
WPCPM_Community_Events::$record['groups']    = $land( 'WordPress groups', 0, 0, true );
ck( 'no list was ever read well: no time is given', substr_count( words( card( true ) ), 'There is no good reading yet. Events still to come and active groups, by list:' ), 1 );
WPCPM_Community_Events::$record['countries'] = array( 'AA' => $land( 'Alpha', 1 ) );
ck( 'one of each', WPCPM_Community_Events_Card::phrase( array( 'community_events_enabled' => true ) ), 'On, 1 event in 1 country' );

echo 0 === $fail ? "\nALL PASS ($pass checks)\n" : "\n$fail FAILURE(S)\n";
exit( 0 === $fail ? 0 : 1 );
