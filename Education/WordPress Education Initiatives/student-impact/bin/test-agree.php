<?php
/**
 * Only a graduate who agreed is named (1.8.4). The WPCredits Program Manager says who, each time the
 * page is drawn; the figures are the ones the last sync read. The page is run through the_content, as
 * a reader gets it. No request leaves the site, no account is touched: who reads is a stand-in, and
 * bootstrap.php puts back what the suite stores.
 */
require __DIR__ . '/bootstrap.php';

$ok = 0; $n = 0;
$check = function ( $label, $cond ) use ( &$ok, &$n ) { $n++; if ( $cond ) { $ok++; } echo ( $cond ? 'ok   ' : 'FAIL ' ) . $label . "\n"; };

if ( ! WP_Block_Type_Registry::get_instance()->is_registered( 'student-impact/showcase' ) ) {
	SI_Block::instance()->register();
}
foreach ( array( 'student_impact', 'ei_student_stories', 'education_student_stories' ) as $tag ) {
	add_shortcode( $tag, array( 'SI_Render', 'shortcode' ) );
}
$_GET['doing_wp_cron'] = '1'; // WordPress then starts no cron request of its own.

// Who reads the page: nobody signed in, with the rights $may names.
wp_set_current_user( 0 );
$may = array();
add_filter( 'user_has_cap', static function () use ( &$may ) { return array_fill_keys( $may, true ); }, PHP_INT_MAX );

// What the WPCredits Program Manager answers. A second filter counts how often it is asked.
remove_all_filters( 'wpcpm_graduates_shown' );
$agreed = null; $asked = 0;
$tells  = static function () use ( &$agreed, &$asked ) { ++$asked; return $agreed; };
$list   = static function ( $rows, $count = null, $source = 'record' ) { return array( 'count' => null === $count ? count( $rows ) : $count, 'source' => $source, 'graduates' => $rows ); };
$who    = static function ( $name, $username, $team = 'Support' ) { return array( 'name' => $name, 'username' => $username, 'team' => $team ); };
add_filter( 'wpcpm_graduates_shown', $tells );

// What the last sync read.
$read  = static function ( $score, $contributions, $face = '', $days = 2 ) { return array( 'panel' => true, 'score' => $score, 'contributions' => $contributions, 'high' => 1, 'recent90' => 3, 'avatar' => '' === $face ? '' : 'https://secure.gravatar.com/avatar/' . $face . '?s=224&d=mm&r=g', 'read' => time() - $days * DAY_IN_SECONDS ); };
$ann   = $who( 'Ann Example', 'ann-example', 'Polyglots, Photos' );
$ben   = $who( 'Ben Example', 'ben-example', 'Docs' );
$cleo  = $who( 'Cleo Example', 'cleo-example', 'Support' );
$gifts = array( 'ann-example' => $read( 100, 40, 'aaaa1111' ), 'ben-example' => $read( 50, 90, 'bbbb2222' ), 'cleo-example' => $read( 10, 5, 'cccc3333' ), 'silent-example' => $read( 90, 1000, 'dddd4444' ) );
update_option( SI_OPT_PROFILES, $gifts, false );
update_option( SI_OPT_SETTINGS, array( 'count' => 50 ) );
update_option( SI_OPT_LASTSYNC, time() - 2 * DAY_IN_SECONDS );
update_option( SI_OPT_TOTALS, array( 'students' => 9, 'profiles' => 4, 'contributions' => 1135, 'impact' => 250, 'high' => 4, 'active' => 4 ) );
// The ready list an older version stored, with everybody in it.
$ready = array( array( 'rank' => 1, 'name' => 'Silent Example', 'username' => 'silent-example', 'url' => 'https://profiles.wordpress.org/silent-example/', 'avatar' => 'https://secure.gravatar.com/avatar/dddd4444', 'team' => 'Themes', 'score' => 90, 'contributions' => 1000, 'high' => 1, 'recent90' => 3, 'composite' => 95.0 ) );
update_option( 'si_data', $ready );

$block  = static function ( $more = array() ) { return apply_filters( 'the_content', '<!-- wp:student-impact/showcase ' . wp_json_encode( (object) $more ) . ' /-->' ); };
$cards  = static function ( $html ) { preg_match_all( '#<p class="si-card__handle">@([^<]+)</p>#', $html, $m ); return $m[1]; };
$places = static function ( $html ) { preg_match_all( '#</span>\s*\#(\d+)\s*</span>#', $html, $m ); return array_map( 'intval', $m[1] ); };
$holds  = static function ( $html, $words ) { return array_values( array_filter( $words, static function ( $w ) use ( $html ) { return false !== stripos( $html, $w ); } ) ); };
$silent = array( 'Silent', 'silent-example', 'dddd4444', 'Themes' );

echo "=== 1. The graduates who agreed, and nobody else ===\n";
$agreed = $list( array( $cleo, $ben, $ann ) );
$html   = $block();
$check( 'the three who agreed have a card', array( 'ann-example', 'ben-example', 'cleo-example' ) === $cards( $html ) );
$check( 'each with the name the record gives, the profile\'s address and the picture the sync read', array( 'Ann Example', 'https://profiles.wordpress.org/ann-example/', 'aaaa1111' ) === $holds( $html, array( 'Ann Example', 'https://profiles.wordpress.org/ann-example/', 'aaaa1111' ) ) );
$check( 'the one who did not agree is nowhere on the page, though the sync read the profile and an older version stored a card', array() === $holds( $html, $silent ) );
$check( 'the order is by the rule for all graduates: scaled by the best of everybody read, not of the ones shown', array( 'ann-example', 'ben-example' ) === array_slice( $cards( $html ), 0, 2 ) );
$check( 'the places are counted among the ones shown', array( 1, 2, 3 ) === $places( $html ) );
$check( 'of several teams, the first', false !== strpos( $html, 'data-si-team="Polyglots"' ) );
$check( 'the shortcode prints the same people', array( 'ann-example', 'ben-example', 'cleo-example' ) === $cards( do_shortcode( '[student_impact]' ) ) );
$asked = 0; $block();
$check( 'the site is asked once for each drawing', 1 === $asked );

$agreed = $list( array( $ann, $who( 'New Example', 'new-example' ), $ben ) );
$check( 'a graduate the sync has not read yet is left out', array( 'ann-example', 'ben-example' ) === $cards( $block() ) && array() === $holds( $block(), array( 'New Example', 'new-example' ) ) );
update_option( SI_OPT_PROFILES, array( 'new-example' => $read( 5, 5 ), 'ann-example' => $read( 100, 40, '', 36 ), 'ben-example' => array( 'score' => 7 ) ) + $gifts, false );
$check( 'once it is read the card is there; a reading stays on the page until the next sync; one that is not whole is none', array( 'ann-example', 'new-example' ) === $cards( $block() ) );
update_option( SI_OPT_PROFILES, $gifts, false );

echo "\n=== 2. At most as many as the settings and the block allow ===\n";
$agreed = $list( array( $ann, $ben, $cleo ) );
update_option( SI_OPT_SETTINGS, array( 'count' => 2 ) );
$check( 'the settings allow two: the first two', array( 'ann-example', 'ben-example' ) === $cards( $block() ) );
$check( 'the block cannot allow more than the settings', array( 'ann-example', 'ben-example' ) === $cards( $block( array( 'count' => 3 ) ) ) );
$check( 'the block may allow fewer', array( 'ann-example' ) === $cards( $block( array( 'count' => 1 ) ) ) );
update_option( SI_OPT_SETTINGS, array( 'count' => 50 ) );

echo "\n=== 3. A graduate takes the yes back ===\n";
$before = $block();
$agreed = $list( array( $ben, $cleo ) );
$traces = array( 'Ann', 'ann-example', 'aaaa1111', 'Polyglots"' );
$check( 'before, the page names them: the name, the username, the picture\'s address and the team\'s filter', $traces === $holds( $before, $traces ) );
$check( 'the very next drawing has no trace of them', array() === $holds( $block( array( 'showLegend' => false ) ), array( 'Ann', 'ann-example', 'aaaa1111', 'Polyglots' ) ) );
$check( 'nor has the shortcode\'s', array() === $holds( do_shortcode( '[student_impact legend="no"]' ), array( 'Ann', 'ann-example', 'aaaa1111', 'Polyglots' ) ) );

// What the figures mean: the buttons are named only where they are drawn, which takes two teams.
$agreed  = $list( array( $ann, $ben ) );
$buttons = 'The buttons above the cards filter by it.';
$two     = do_shortcode( '[student_impact]' );
$agreed  = $list( array( $ann ) );
$one     = do_shortcode( '[student_impact]' );
$check( 'two teams: the buttons are drawn, and the explanation names them', false !== strpos( $two, 'si-filter' ) && false !== strpos( $two, $buttons ) );
$check( 'one team: no buttons, and the explanation names none', false === strpos( $one, 'si-filter' ) && false !== strpos( $one, 'si-legend' ) && false === strpos( $one, 'buttons' ) );

echo "\n=== 4. Nothing means no ===\n";
$everyone = array( 'Ann', 'Ben', 'Cleo', 'ann-example', 'ben-example', 'cleo-example', 'gravatar', 'Silent', 'silent-example' );
$none     = static function () use ( $block, $holds, $everyone ) { return '' === trim( $block() ) && '' === do_shortcode( '[student_impact]' ); };
remove_filter( 'wpcpm_graduates_shown', $tells );
$check( 'no such filter (no plugin, or an older one): a visitor sees nothing, not even an empty box', $none() );
$may = array( 'manage_options', 'edit_posts' );
$check( 'and an Administrator reads no name either', array() === $holds( $block() . do_shortcode( '[student_impact]' ), $everyone ) );
$may = array();
add_filter( 'wpcpm_graduates_shown', $tells );
$rows = array( $ann, $ben, $cleo );
foreach ( array(
	'an answer that is no list'          => 'record',
	'an answer from the copies'          => $list( $rows, 3, 'copies' ),
	'an answer with no source'           => array( 'count' => 3, 'graduates' => $rows ),
	'a source of another kind'           => $list( $rows, 3, true ),
	'people that are no list'            => array( 'count' => 3, 'source' => 'record', 'graduates' => 'everyone' ),
	'nobody agreed'                      => $list( array() ),
	'only a username that is none'       => $list( array( $who( 'Path Example', '../admin' ) ) ),
	'only usernames others have too'     => $list( array(), 2 ),
	'only graduates nobody has read yet' => $list( array( $who( 'New Example', 'new-example' ) ) ),
) as $what => $given ) {
	$agreed = $given;
	$check( $what . ': a visitor sees nothing', $none() );
}

echo "\n=== 5. The one line an Administrator reads ===\n";
$line = static function () use ( $block ) {
	$html = $block();
	return 1 === substr_count( $html, '<p>' ) && false === strpos( $html, '<h' ) && false === strpos( $html, 'si-filter' ) && false === strpos( $html, 'si-legend' ) ? trim( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) : $html;
};
$off     = 'Visitors see nothing here: the WPCredits Program Manager does not say which graduates agreed to be shown.';
$nobody  = 'Visitors see nothing here: no graduate has agreed to be shown yet. Graduates choose this on their Student Report Card.';
$waiting = 'Visitors see nothing here yet. Graduates who agreed to be shown: 2. A card appears after a sync has read the graduate\'s WordPress.org profile. A username that another enrollment has too can keep a card off the page.';
$may     = array( 'manage_options', 'edit_posts' );
$agreed  = null;
$check( 'the site gives no answer: says so', $off === $line() );
$agreed = $list( array() );
$check( 'nobody agreed: says so, and where a graduate chooses', $nobody === $line() );
$agreed = $list( array( $who( 'New Example', 'new-example' ) ), 2 );
$check( 'agreed, with no card yet: how many, and what a card needs', $waiting === $line() );
$agreed = $list( array(), 2 );
$check( 'agreed, and each username is on another enrollment too: the same line is true', $waiting === $line() );
$may = array( 'edit_posts' );
$check( 'on the page itself, somebody who may only write posts sees nothing', '' === trim( $block() ) );

echo "\n=== 6. The settings screen ===\n";
$may    = array( 'manage_options' );
$screen = static function () { ob_start(); SI_Settings::instance()->render_page(); return preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( ob_get_clean() ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ); };
require_once ABSPATH . 'wp-admin/includes/template.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
$agreed = $list( array( $ann, $ben, $who( 'New Example', 'new-example' ) ), 4 );
$text   = $screen();
$check( 'how many agreed, and how many of them have a card', false !== strpos( $text, 'Graduates who agreed to be shown: 4' ) && false !== strpos( $text, 'Cards the showcase can show: 2' ) );
$check( 'that a block may show fewer', false !== strpos( $text, 'A block or shortcode with a smaller number of its own shows fewer.' ) );
$check( 'that graduates choose it, and where', false !== strpos( $text, 'Graduates choose this themselves, on their Student Report Card, under My profile.' ) );
$check( 'and no name', array() === $holds( $text, array( 'Ann', 'Ben', 'New Example', 'Silent' ) ) );
$agreed = null; $text = $screen();
$check( 'with no answer from the site: that it is not known, and that nobody is shown', false !== strpos( $text, 'Graduates who agreed to be shown: not known. The WPCredits Program Manager on this site does not say, so nobody is shown.' ) && false !== strpos( $text, 'Cards the showcase can show: 0' ) );
$check( 'who qualifies: agreeing is one of the rules', false !== strpos( $text, 'They agreed to be shown, on their Student Report Card.' ) );
$check( 'and so is the username they agreed under, on their enrollment alone', false !== strpos( $text, 'The WordPress.org username they agreed to be shown under is still on their enrollment, and on nobody else\'s.' ) );
$check( 'that a card which is gone can still be seen for a few minutes', false !== strpos( $text, 'is gone the next time the page is drawn. Visitors can still see an older copy of the page for a few minutes.' ) );

echo "\n=== 7. No number of cards is promised ===\n";
$ships = static function ( $file ) { return (string) file_get_contents( SI_DIR . $file ); };
$said  = array(
	'the settings screen' => $text,
	'the block'           => $ships( 'blocks/showcase/block.json' ) . $ships( 'blocks/showcase/editor.js' ),
	'the readme'          => strstr( $ships( 'readme.txt' ), '== Changelog ==', true ),
	'the page\'s copy'    => preg_replace( '#<style>.*?</style>#s', '', $ships( 'docs/student-impact-page.html' ) ),
);
foreach ( $said as $where => $words ) {
	$check( $where . ' promises no fifty', 0 === preg_match( '/default 50|count="50"|\b(the|top|all) (50|fifty)\b|top[ -]N/i', $words ) );
}
$defaults = json_decode( $ships( 'blocks/showcase/block.json' ), true )['attributes'];
$check( 'the block\'s own words hold no number', 0 === preg_match( '/\d/', $defaults['title']['default'] . $defaults['subtitle']['default'] ) );

echo "\n=== 8. No list of names is kept ===\n";
$kept = static function ( $words ) { global $wpdb; $found = array(); foreach ( $words as $w ) { foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value LIKE %s", 'si\_%', '%' . $wpdb->esc_like( $w ) . '%' ) ) as $name ) { $found[] = $name; } } return array_values( array_unique( $found ) ); };
$run  = array( 'run' => 'example', 'phase' => 'done', 'candidates' => array( $who( 'Silent Example', 'silent-example' ) ), 'results' => $ready );
update_option( SI_OPT_VERSION, '1.8.3' ); update_option( 'si_data', $ready ); update_option( SI_OPT_STATE, $run, false );
update_option( SI_OPT_LASTERR, 'An error of today' ); update_option( SI_OPT_SETTINGS, array( 'count' => 24 ) );
wp_clear_scheduled_hook( SI_CRON_SYNC ); $monday = time() + 3 * DAY_IN_SECONDS; wp_schedule_event( $monday, 'weekly', SI_CRON_SYNC );
$check( 'before the update two options hold a name', array( 'si_data', 'si_state' ) === ( static function ( $a ) { sort( $a ); return $a; } )( $kept( array( 'Silent Example' ) ) ) );
si_upgrade();
$check( 'an update removes them', false === get_option( 'si_data' ) && false === get_option( SI_OPT_STATE ) && array() === $kept( array( 'Silent Example' ) ) );
$check( 'and leaves the rest: the settings, the readings, the totals, the last error, the weekly run', array( 'count' => 24 ) === get_option( SI_OPT_SETTINGS ) && $gifts === get_option( SI_OPT_PROFILES ) && 9 === get_option( SI_OPT_TOTALS )['students'] && 'An error of today' === get_option( SI_OPT_LASTERR ) && $monday === wp_next_scheduled( SI_CRON_SYNC ) );
$check( 'the update is on record', SI_VERSION === get_option( SI_OPT_VERSION ) && version_compare( SI_VERSION, '1.8.4', '>=' ) );
update_option( SI_OPT_STATE, array( 'phase' => 'scrape' ), false ); si_upgrade();
$check( 'a second time it does nothing', array( 'phase' => 'scrape' ) === get_option( SI_OPT_STATE ) );

// The site went back to 1.8.3, which leaves the version as it is, and its sync wrote the names again.
update_option( 'si_data', $ready ); update_option( SI_OPT_STATE, $run, false ); wp_schedule_single_event( time() + 60, SI_CRON_RUN );
si_upgrade();
$check( 'after a way back to an older version and forth: the names it wrote are gone at once, and so is its sync', array() === $kept( array( 'Silent Example' ) ) && false === get_option( 'si_data' ) && false === get_option( SI_OPT_STATE ) && false === wp_next_scheduled( SI_CRON_RUN ) );
$check( 'and the rest stays', array( 'count' => 24 ) === get_option( SI_OPT_SETTINGS ) && $gifts === get_option( SI_OPT_PROFILES ) && $monday === wp_next_scheduled( SI_CRON_SYNC ) );
update_option( 'si_data', $ready );
SI_Sync::start();
$check( 'a sync that finds them removes them too', false === get_option( 'si_data' ) );

// A sync: everybody is read, for the totals; no name is written, not on the way and not at the end.
$tile = static function ( $label ) { return $label . ' 10 contributions high 1 medium 1 score 20 '; };
$seen = array(); $asks = array();
add_filter( 'pre_http_request', static function ( $pre, $args, $url ) use ( &$seen, &$asks, $tile, $kept ) {
	$user = trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );
	$asks[] = $user; $seen = array_merge( $seen, $kept( array( 'Ann Example', 'Silent Example' ) ) );
	return array( 'response' => array( 'code' => 200 ), 'headers' => array(), 'cookies' => array(), 'body' => '<html><head><link rel="canonical" href="https://profiles.wordpress.org/' . $user . '/"></head><body><section class="wp-p2-impact">' . $tile( 'Last 90 days' ) . $tile( 'Last 12 months' ) . '</section></body></html>' );
}, PHP_INT_MAX, 3 );
$everybody = $list( array( $ann, $who( 'Silent Example', 'silent-example', 'Themes' ) ), 5 );
add_filter( 'wpcpm_graduates', static function () use ( $everybody ) { return $everybody; }, PHP_INT_MAX );
$agreed = $list( array( $ann ) );
$GLOBALS['wpdb']->delete( $GLOBALS['wpdb']->options, array( 'option_name' => 'si_sync_lock' ) );
delete_option( SI_OPT_STATE ); wp_unschedule_hook( SI_CRON_RUN );
SI_Sync::weekly();
$totals = (array) get_option( SI_OPT_TOTALS );
$check( 'a sync still reads every profile, for the totals', array( 'ann-example', 'silent-example' ) === $asks && 'done' === ( get_option( SI_OPT_STATE )['phase'] ?? '' ) && 5 === $totals['students'] && 2 === $totals['profiles'] && 40 === $totals['impact'] );
$check( 'nothing the plugin stores holds a name, while it runs and when it is done', array() === $seen && array() === $kept( array( 'Ann Example', 'Silent Example' ) ) && false === get_option( 'si_data' ) );
$may = array();
$check( 'and the page shows the one who agreed', array( 'ann-example' ) === $cards( $block() ) && array() === $holds( $block(), $silent ) );

echo "\n=== 9. An erased person ===\n";
// The WPCredits Program Manager says which username is erased.
$erase = static function ( $username ) { do_action( 'wpcpm_username_erased', $username ); };
$row   = static function ( $username ) { return array( 'username' => $username ); };
$names = static function ( $rows ) { return array_column( $rows, 'username' ); };
$going = array( 'run' => 'example', 'phase' => 'scrape', 'cursor' => 2, 'round' => 0, 'missing' => 0, 'grad_count' => 4, 'started' => time(), 'candidates' => array( $row( 'silent-example' ), $row( 'ann-example' ), $row( 'ben-example' ), $row( 'cleo-example' ) ), 'results' => array( $row( 'silent-example' ) + $gifts['silent-example'] ), 'failed' => array( $row( 'ann-example' ) ) );
update_option( SI_OPT_PROFILES, $gifts, false ); update_option( SI_OPT_STATE, $going, false );
$erase( 'silent-example' );
$now = (array) get_option( SI_OPT_STATE );
$check( 'the reading is gone at once, and nobody else\'s', array_diff_key( $gifts, array( 'silent-example' => 1 ) ) === get_option( SI_OPT_PROFILES ) );
$check( 'a sync that is running has no trace of the person either', array() === $kept( array( 'silent-example', 'dddd4444' ) ) );
$check( 'it goes on with the next profile, and leaves nobody out', 'scrape' === $now['phase'] && 'ben-example' === $now['candidates'][ $now['cursor'] ]['username'] && array( 'ann-example', 'ben-example', 'cleo-example' ) === $names( $now['candidates'] ) );
$erase( 'cleo-example' );
$now = (array) get_option( SI_OPT_STATE );
$check( 'one who was not read yet: the same', 'ben-example' === $now['candidates'][ $now['cursor'] ]['username'] && array( 'ann-example', 'ben-example' ) === $names( $now['candidates'] ) );
$erase( 'ann-example' );
$now = (array) get_option( SI_OPT_STATE );
$check( 'one who was to be read again: the same', array() === $now['failed'] && array( 'ben-example' ) === $names( $now['candidates'] ) && 0 === $now['cursor'] );

$done = array( 'phase' => 'done' ) + $going;
update_option( SI_OPT_PROFILES, $gifts, false ); update_option( SI_OPT_STATE, $done, false );
$erase( 'nobody-example' );
$check( 'a username that was never read changes nothing', $gifts === get_option( SI_OPT_PROFILES ) && $done === get_option( SI_OPT_STATE ) );
$erase( 'silent-example' );
$check( 'what a finished sync kept goes as well', array() === $kept( array( 'silent-example', 'dddd4444' ) ) && 'done' === get_option( SI_OPT_STATE )['phase'] );
delete_option( SI_OPT_PROFILES ); delete_option( SI_OPT_STATE );
$erase( 'silent-example' );
$check( 'with nothing stored, nothing is written', false === get_option( SI_OPT_PROFILES ) && false === get_option( SI_OPT_STATE ) );

// The person is erased while a step has their profile in hand.
$left = $everybody; $asks = array(); $told = false;
add_filter( 'wpcpm_graduates', static function () use ( &$left ) { return $left; }, PHP_INT_MAX );
add_filter( 'pre_http_request', static function ( $answer, $args, $url ) use ( &$left, &$told, $erase, $list, $ann ) {
	if ( ! $told && false !== strpos( $url, 'silent-example' ) ) {
		$told = true; $left = $list( array( $ann ), 5 ); $erase( 'silent-example' );
	}
	return $answer;
}, PHP_INT_MAX, 3 );
$GLOBALS['wpdb']->delete( $GLOBALS['wpdb']->options, array( 'option_name' => 'si_sync_lock' ) );
SI_Sync::weekly();
$check( 'erased while the profile is being read: that step keeps nothing of it', $told && array() === $kept( array( 'silent-example' ) ) );
$check( 'and the sync is still there to go on', SI_Sync::is_running() && false !== wp_next_scheduled( SI_CRON_RUN, array( SI_Sync::WATCH ) ) );
SI_Sync::run_step();
$check( 'its next step ends it, without the person', array( 'ann-example' ) === array_keys( (array) get_option( SI_OPT_PROFILES ) ) && 'done' === get_option( SI_OPT_STATE )['phase'] && array() === $kept( array( 'silent-example' ) ) );

echo "\n=== 10. In the block editor ===\n";
// The editor asks for the block over REST. The mark stays for the rest of the run, so this part is the last.
define( 'REST_REQUEST', true );
$draw   = static function () { $r = new WP_REST_Request( 'GET', '/wp/v2/block-renderer/student-impact/showcase' ); $r->set_param( 'context', 'edit' ); $d = rest_do_request( $r )->get_data(); return trim( html_entity_decode( wp_strip_all_tags( (string) ( $d['rendered'] ?? '' ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ); };
$agreed = $list( array() );
$may    = array( 'edit_posts' );
$check( 'somebody who edits the page reads the same line in the block\'s place', $nobody === $draw() );
$may = array( 'edit_posts', 'manage_options' );
$check( 'an Administrator too', $nobody === $draw() );
$may = array();
$check( 'a visitor who asks the same way reads nothing', '' === trim( $block() ) );

echo "$ok of $n passed\n";
