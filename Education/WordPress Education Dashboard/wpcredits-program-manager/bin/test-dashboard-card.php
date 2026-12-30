<?php
/**
 * WPCPM_Dashboard_Card: the one shell every card on the Sponsor Dashboard and the Administrator
 * Dashboard is drawn in, and the script that opens a card a link lands on.
 *
 * What each block pins, and why:
 *
 * - **The shell, byte for byte.** Every card is a section around a disclosure. On the Sponsor
 *   Dashboard the disclosure's id is the card's anchor, `wpcpm-sponsor-<key>`: the theme's card
 *   rhythm keys on the section, and `WPCPM_Sponsors_Dashboard::leave()`, the mails and the
 *   Administrator Dashboard land on the id. The shell is pinned whole for each thing a card can
 *   ask of it: nothing but a title, open, a count, a state, an action, and the agreement card's
 *   extra body class, so a card moved onto the shell draws exactly what it drew by hand.
 * - **The Administrator Dashboard's shape, byte for byte what its own card_open() printed.** Its
 *   cards keep their anchors on the section, `wpcpm-<key>`, where the mails, the wp-admin screens
 *   and every decision's way back land, and their own class on the section and on the disclosure,
 *   before the shared two, which is what that page's stylesheets key on. The expected bytes are a
 *   stored copy of what the page's own helper printed before its cards moved onto the shell: an
 *   open card, a folded one at zero, a count that needs formatting, a title and a key that need
 *   escaping.
 * - **The count is beside the title, inside the heading**, formatted for the reader, and absent
 *   when a card has none to give; a zero is a count and is printed. A card may give words of its
 *   own for its count, a count past a ceiling as the ceiling with a plus sign, which are printed in
 *   the number's place, escaped.
 * - **The state is one phrase in the summary**, after the heading and before the toggle, the way
 *   an offer's line of counts sits in its own summary.
 * - **The action sits after the fold, inside the section**, never in the summary: a control
 *   inside the summary would be a second interactive element inside the toggle, and anything
 *   else inside a closed disclosure is hidden. It links to the card's own anchor unless it names
 *   an address of its own, and close() prints the action of the card it closes, whether the card
 *   is drawn open or folded. The stylesheets show it only while its card is folded, whatever
 *   opened the card, a flash or a press in the browser: once the card is open its body is on
 *   screen, and an action after the body would come last in the reading and focus order while
 *   drawn beside the title. Words saying what the link does, naming its card or where it goes, may
 *   follow the label, visually hidden, so a link read out of its row, in a screen reader's list of
 *   links, stands alone.
 * - **Every value is escaped**: the key, the prefix, the title, the state, the action's words and
 *   address, the section's and the disclosure's classes, and the extra body class. The esc_url()
 *   stand-in drops and encodes what core's does for the characters these checks use.
 * - **Every card is drawn in the shell**: the files that draw the Sponsor Dashboard's thirteen
 *   cards and the Administrator Dashboard's seventeen open it once per card, close it wherever a
 *   card ends, and print no piece of it by hand, read from their source, so a change to the row
 *   reaches every card on both pages at once. Each names its key by a class constant or a literal
 *   and its title by a literal: the shell defaults both to '', and a card that could ask for an
 *   empty key would print an anchor that names no card.
 * - **The opener**, assets/js/dashboard-open.js, opens the disclosure a fragment names, the one a
 *   section it names opens with (an Administrator Dashboard card's anchor is on its section, and so
 *   is an Institution Dashboard part's, `#wpcpm-import` for Enroll students), and
 *   the ones around the element it names, when the page loads, whenever the fragment changes, and
 *   when a link to one of the page's anchors is pressed, since a link to the fragment already in
 *   the address fires no hashchange; it leaves the scrolling to the browser. After a press that
 *   opened a card and hid the link pressed (a row's action, hidden while its card is open), it
 *   moves the focus to the card's title once the browser has followed the link, since a browser
 *   drops the focus of what it hides; it does the same after a press on an At a glance tile, which
 *   stays on screen, since the browser leaves the focus on the page or on the tile rather than in
 *   the card the tile opened. A tabindex of -1 is given only to a title that has no place in the
 *   tab order, since -1 would take a title that has one out of it. A press that opens the link
 *   somewhere other than this page (a new tab or window, a download) is left to the browser: no
 *   card opens here and no focus moves. Read from the source, as bin/test-sponsor-badge.php reads
 *   copy.js, and run by node on a stand-in for each of the three pages it is loaded on
 *   (bin/js/dashboard-open.js): a link to `#wpcpm-import` opens the Enroll students part of the
 *   Institution Dashboard, a fragment naming nothing on the page changes nothing, and the Sponsor
 *   Dashboard and the Administrator Dashboard open their cards as they did. The suites run no browser.
 * - **All three dashboards enqueue the opener through the shell**: `enqueue_opener()` registers it
 *   once, in the footer and depending on nothing, keeps a registration something else made first, and
 *   enqueues it; none of the three registers the script itself. The Institution Dashboard's folded
 *   parts are drawn by their own cards, not by the shell, in the same shape (a section whose first
 *   child is the disclosure), which is all the opener reads.
 * - **A run of cards drawn folded, and how long one has waited** (1.123.69): after `fold( true )`
 *   every card is drawn folded, whatever it asks, with the cue it was given in its row, until
 *   `fold( false )`; a card that holds the page's outcome is drawn open all the same, so the outcome
 *   is on screen. `age()` names a card by its anchor and puts how long its oldest item has waited in
 *   that card's row, after the phrase, as the homepage's red status tag, escaped; no words take it
 *   back, and `forget()` clears every age, the fold and its cue.
 * - **One group of cards, one shape for both pages**: `group()` prints a group's wrapper, its
 *   heading and its one sentence over its cards, in the Sponsor Dashboard's classes unless a page
 *   asks for its own, every value escaped, and nothing at all for a group whose cards print nothing
 *   or nothing but white space; the Administrator Dashboard prints each of its three groups through
 *   it, and neither dashboard prints a group by hand.
 * - **A page that holds one card draws no fold** (1.123.145): `view()` draws a view's cards open, and when one card is
 *   all the view holds, that card is a plain section: its anchor on the section, its title for a screen reader alone,
 *   its help link over its body and its outcome in it. With a second card, or anything beside the card, every card is
 *   the fold it was, byte for byte.
 * - **One waiting item, a closed line** (1.123.145): `waiting_item()` prints every card's waiting items alike, an
 *   inner fold whose head says the name, its state as a tag and how long it waits; what a caller draws stands inside.
 *   It is open when the card asks, and whatever the card asks when what is inside holds a refused field or kept typing.
 *   `waited()` is the one wording of how long, in days, today's in words, and nothing for a time that is not known.
 * - **The plugin loads the class** among its shared classes, before any card drawn in it, and
 *   uninstall.php loads it too.
 *
 * Run from the plugin root:  php bin/test-dashboard-card.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );

function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr( $s ) { return esc_html( $s ); }
/**
 * Core's esc_url() for what these checks give it: a space becomes %20, every character outside
 * its allowed set is dropped (a quote, an angle bracket), and in display context an ampersand
 * and an apostrophe are encoded. A fragment alone is left as it is, as core leaves it.
 *
 * @param string $url The address.
 * @return string
 */
function esc_url( $url ) {
	$url = str_replace( ' ', '%20', ltrim( (string) $url ) );
	$url = (string) preg_replace( '|[^a-z0-9-~+_.?#=!&;,/:%@$\|*\'()\[\]\\x80-\\xff]|i', '', $url );
	return str_replace( array( '&', "'" ), array( '&#038;', '&#039;' ), $url );
}
// Core's, for the outcome a card holds (`hold()`), whose message prints its class through it.
function sanitize_html_class( $c ) { return (string) preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $c ); }
// With the thousands separator core's English locale prints, so a count that skipped it shows.
function number_format_i18n( $n, $d = 0 ) { return number_format( (float) $n, (int) $d ); }
// The script registry, as the two dashboards' suites stand it in: a handle registered once, with
// where it is from, its dependencies, its version and whether it waits for the footer, and enqueued
// by name. Every registration is recorded, so one made over another shows.
define( 'WPCPM_PLUGIN_URL', 'https://example.test/wp-content/plugins/wpcredits-program-manager/' );
define( 'WPCPM_VERSION', 'test' );
$GLOBALS['scripts']              = array();
$GLOBALS['script_src']           = array();
$GLOBALS['script_args']          = array();
$GLOBALS['script_registrations'] = array();
function wp_script_is( $handle, $list = 'enqueued' ) { return 'registered' === $list && isset( $GLOBALS['script_src'][ $handle ] ); }
function wp_register_script( $handle, $src, $deps = array(), $ver = false, $footer = false ) { $GLOBALS['script_src'][ $handle ] = $src; $GLOBALS['script_args'][ $handle ] = array( $deps, $ver, $footer ); $GLOBALS['script_registrations'][] = $handle; }
function wp_enqueue_script( $handle ) { $GLOBALS['scripts'][] = $handle; }

// The parts' branch of the shell (Task 9 of the shared parts) prints the parts' helpers: the switch, the fold
// head, the button and the tag, with the icons they draw and the few words they translate.
function is_admin() { return false; }
function __( $s, $d = null ) { return $s; }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function _n( $one, $many, $n, $d = null ) { return 1 === (int) $n ? $one : $many; }
define( 'DAY_IN_SECONDS', 86400 );
require_once __DIR__ . '/../includes/class-wpcpm-icons.php';
require_once __DIR__ . '/../includes/class-wpcpm-ui.php';

// Loaded only when it is there, so that before the class exists its checks fail as checks.
if ( file_exists( __DIR__ . '/../includes/class-wpcpm-dashboard-card.php' ) ) {
	require_once __DIR__ . '/../includes/class-wpcpm-dashboard-card.php';
}

$fail   = 0;
$checks = 0;
function ck( $label, $actual, $expected ) {
	global $fail, $checks;
	++$checks;
	$ok = $actual === $expected;
	if ( ! $ok ) { $fail++; }
	echo ( $ok ? "ok   " : "FAIL " ) . $label . "\n";
	if ( ! $ok ) {
		echo "       expected: " . var_export( $expected, true ) . "\n";
		echo "       actual:   " . var_export( $actual, true ) . "\n";
	}
}

/**
 * One card drawn in the shell around a body, as a card draws itself: open(), its body, close().
 *
 * @param array  $args What the card asks of the shell.
 * @param string $body The card's own markup.
 * @return string The markup, or '' while the class is missing.
 */
function shell( array $args, $body = '<p>Body.</p>' ) {
	if ( ! class_exists( 'WPCPM_Dashboard_Card' ) ) {
		return '';
	}
	ob_start();
	WPCPM_Dashboard_Card::open( $args );
	echo $body;
	WPCPM_Dashboard_Card::close();
	return (string) ob_get_clean();
}

/**
 * The markup a call prints, or '' while the class is missing.
 *
 * @param callable $draw What to call.
 * @return string
 */
function printed( callable $draw ) {
	if ( ! class_exists( 'WPCPM_Dashboard_Card' ) ) {
		return '';
	}
	ob_start();
	$draw();
	return (string) ob_get_clean();
}

$section = '<section class="wpcpm-sponsor__card">';
$toggle  = '<span class="wpcpm-mentee__toggle" aria-hidden="true"></span></summary>';
$body    = '<div class="wpcpm-group__body"><p>Body.</p></div></details>';

echo "=== The shell ===\n";
ck( 'the plainest card: a section around a disclosure keyed to its anchor, the title, the toggle and the body, closed',
	shell( array( 'key' => 'profile', 'title' => 'Company profile and logo' ) ),
	$section . '<details id="wpcpm-sponsor-profile" class="wpcpm-group wpcpm-group__disclosure"><summary class="wpcpm-group__summary"><h3 class="wpcpm-group__title">Company profile and logo</h3>' . $toggle . $body . '</section>'
);
ck( 'open: the disclosure carries the open attribute, and nothing else moves',
	shell( array( 'key' => 'events', 'title' => 'Events', 'open' => true ) ),
	$section . '<details id="wpcpm-sponsor-events" class="wpcpm-group wpcpm-group__disclosure" open><summary class="wpcpm-group__summary"><h3 class="wpcpm-group__title">Events</h3>' . $toggle . $body . '</section>'
);
ck( 'a count: beside the title, inside the heading',
	shell( array( 'key' => 'posts', 'title' => 'Posts', 'count' => 3 ) ),
	$section . '<details id="wpcpm-sponsor-posts" class="wpcpm-group wpcpm-group__disclosure"><summary class="wpcpm-group__summary"><h3 class="wpcpm-group__title">Posts <span class="wpcpm-group__count">3</span></h3>' . $toggle . $body . '</section>'
);
ck( 'formatted for the reader, and a zero is a count, printed as one',
	array(
		false !== strpos( shell( array( 'key' => 'usage', 'title' => 'Usage', 'count' => 1234 ) ), '<h3 class="wpcpm-group__title">Usage <span class="wpcpm-group__count">1,234</span></h3>' ),
		false !== strpos( shell( array( 'key' => 'people', 'title' => 'People', 'count' => 0 ) ), '<h3 class="wpcpm-group__title">People <span class="wpcpm-group__count">0</span></h3>' ),
	),
	array( true, true )
);
// The title's words carry an id when a card asks for one (`title_id`, 1.123.17), the anchor and
// `-title`, for a table's scroll box to be named by them and not by the count; the heading is the
// same otherwise, and a card that does not ask prints none.
ck( 'a card that asks gives its title words an id, the anchor and -title, on either page, and one that does not prints none',
	array(
		false !== strpos( shell( array( 'key' => 'usage', 'title' => 'Usage', 'count' => 5, 'title_id' => true ) ), '<h3 class="wpcpm-group__title"><span id="wpcpm-sponsor-usage-title">Usage</span> <span class="wpcpm-group__count">5</span></h3>' ),
		false !== strpos( shell( array( 'key' => 'health', 'title' => 'Syncs and health', 'prefix' => 'wpcpm-', 'title_id' => true ) ), '<h3 class="wpcpm-group__title"><span id="wpcpm-health-title">Syncs and health</span></h3>' ),
		strpos( shell( array( 'key' => 'usage', 'title' => 'Usage', 'count' => 5 ) ), '-title"' ),
		WPCPM_Dashboard_Card::title_id( 'wpcpm-sponsor-usage' ),
	),
	array( true, true, false, 'wpcpm-sponsor-usage-title' )
);
// Each card drawn first, so a shell that printed nothing cannot pass for one without a count.
$null_count = shell( array( 'key' => 'reports', 'title' => 'Reports', 'count' => null ) );
$no_count   = shell( array( 'key' => 'reports', 'title' => 'Reports' ) );
ck( 'no count at all when a card has none to give',
	array(
		false !== strpos( $null_count, '<h3 class="wpcpm-group__title">Reports</h3>' ),
		strpos( $null_count, 'wpcpm-group__count' ),
		false !== strpos( $no_count, '<h3 class="wpcpm-group__title">Reports</h3>' ),
		strpos( $no_count, 'wpcpm-group__count' ),
	),
	array( true, false, true, false )
);
// A count past a ceiling is printed as the words a card gives for it, the ceiling with a plus sign,
// while the number stays what the card counts: the words stand in for the number, never for the
// count itself, so a card with no count prints none whatever words it gives.
ck( 'a count may come with words of its own, printed in its place beside the title and escaped; with no count there is still none',
	array(
		false !== strpos( shell( array( 'key' => 'posts', 'title' => 'Posts', 'count' => 201, 'shown' => '200+' ) ), '<h3 class="wpcpm-group__title">Posts <span class="wpcpm-group__count">200+</span></h3>' ),
		false !== strpos( shell( array( 'key' => 'posts', 'title' => 'Posts', 'count' => 201, 'shown' => '<b>200</b>+' ) ), '<h3 class="wpcpm-group__title">Posts <span class="wpcpm-group__count">&lt;b&gt;200&lt;/b&gt;+</span></h3>' ),
		false !== strpos( shell( array( 'key' => 'posts', 'title' => 'Posts', 'count' => 1234, 'shown' => '' ) ), '<h3 class="wpcpm-group__title">Posts <span class="wpcpm-group__count">1,234</span></h3>' ),
		strpos( shell( array( 'key' => 'posts', 'title' => 'Posts', 'shown' => '200+' ) ), 'wpcpm-group__count' ),
	),
	array( true, true, true, false )
);
ck( 'a state: one phrase in the summary, after the heading and before the toggle',
	shell( array( 'key' => 'offers', 'title' => 'Offers and codes', 'state' => 'Two live, five claims this month.' ) ),
	$section . '<details id="wpcpm-sponsor-offers" class="wpcpm-group wpcpm-group__disclosure"><summary class="wpcpm-group__summary"><h3 class="wpcpm-group__title">Offers and codes</h3><span class="wpcpm-sponsor__state">Two live, five claims this month.</span>' . $toggle . $body . '</section>'
);
ck( 'an action: after the fold, inside the section, a link to the card\'s own anchor unless it names another',
	shell( array( 'key' => 'offers', 'title' => 'Offers and codes', 'action' => array( 'label' => 'New offer' ) ) ),
	$section . '<details id="wpcpm-sponsor-offers" class="wpcpm-group wpcpm-group__disclosure"><summary class="wpcpm-group__summary"><h3 class="wpcpm-group__title">Offers and codes</h3>' . $toggle . $body . '<p class="wpcpm-sponsor__row-action"><a class="wpcpm-button wpcpm-button--secondary" href="#wpcpm-sponsor-offers">New offer</a></p></section>'
);
ck( 'and an address of its own when it names one',
	substr( shell( array( 'key' => 'posts', 'title' => 'Posts', 'action' => array( 'label' => 'Write a post', 'href' => 'https://example.test/wp-admin/post-new.php' ) ) ), -strlen( '</details><p class="wpcpm-sponsor__row-action"><a class="wpcpm-button wpcpm-button--secondary" href="https://example.test/wp-admin/post-new.php">Write a post</a></p></section>' ) ),
	'</details><p class="wpcpm-sponsor__row-action"><a class="wpcpm-button wpcpm-button--secondary" href="https://example.test/wp-admin/post-new.php">Write a post</a></p></section>'
);
ck( 'everything at once on a folded row, in its place',
	shell( array( 'key' => 'offers', 'title' => 'Offers and codes', 'count' => 3, 'state' => 'Two live.', 'action' => array( 'label' => 'New offer' ) ) ),
	$section . '<details id="wpcpm-sponsor-offers" class="wpcpm-group wpcpm-group__disclosure"><summary class="wpcpm-group__summary"><h3 class="wpcpm-group__title">Offers and codes <span class="wpcpm-group__count">3</span></h3><span class="wpcpm-sponsor__state">Two live.</span>' . $toggle . $body . '<p class="wpcpm-sponsor__row-action"><a class="wpcpm-button wpcpm-button--secondary" href="#wpcpm-sponsor-offers">New offer</a></p></section>'
);
// The action is printed whatever the card's state when the page is drawn, and the stylesheets hide it
// while its card is open: a card opens in the browser too, by a press on its title, a tile or the
// action itself, and a card drawn open can be folded, so what the server knew at render is not what
// decides it. One rule, keyed on the disclosure's own state, does.
ck( 'and drawn open, the same card prints its action too: the stylesheets hide it while the card is open, whatever opened it',
	shell( array( 'key' => 'offers', 'title' => 'Offers and codes', 'count' => 3, 'open' => true, 'state' => 'Two live.', 'action' => array( 'label' => 'New offer' ) ) ),
	$section . '<details id="wpcpm-sponsor-offers" class="wpcpm-group wpcpm-group__disclosure" open><summary class="wpcpm-group__summary"><h3 class="wpcpm-group__title">Offers and codes <span class="wpcpm-group__count">3</span></h3><span class="wpcpm-sponsor__state">Two live.</span>' . $toggle . $body . '<p class="wpcpm-sponsor__row-action"><a class="wpcpm-button wpcpm-button--secondary" href="#wpcpm-sponsor-offers">New offer</a></p></section>'
);
// A row's link read out of its row, in a screen reader's list of links, says only "Edit": the words
// that name the card follow the label inside the link, visually hidden, as the Reports card's Open
// and PDF carry the report's title.
ck( 'an action may name its card for a screen reader: the words follow the label inside the link, visually hidden',
	substr( shell( array( 'key' => 'profile', 'title' => 'Company profile and logo', 'action' => array( 'label' => 'Edit', 'context' => 'the company profile and logo' ) ) ), -strlen( '</details><p class="wpcpm-sponsor__row-action"><a class="wpcpm-button wpcpm-button--secondary" href="#wpcpm-sponsor-profile">Edit<span class="screen-reader-text"> the company profile and logo</span></a></p></section>' ) ),
	'</details><p class="wpcpm-sponsor__row-action"><a class="wpcpm-button wpcpm-button--secondary" href="#wpcpm-sponsor-profile">Edit<span class="screen-reader-text"> the company profile and logo</span></a></p></section>'
);
ck( 'a body class a card adds is added to the body, after the shared one',
	shell( array( 'key' => 'agreement', 'title' => 'Collaboration Agreement', 'body_class' => 'wpcpm-agreement' ) ),
	$section . '<details id="wpcpm-sponsor-agreement" class="wpcpm-group wpcpm-group__disclosure"><summary class="wpcpm-group__summary"><h3 class="wpcpm-group__title">Collaboration Agreement</h3>' . $toggle . '<div class="wpcpm-group__body wpcpm-agreement"><p>Body.</p></div></details></section>'
);
ck( 'an empty state and an action with no words print nothing: a row says nothing rather than an empty phrase, and offers no link without a name',
	shell( array( 'key' => 'usage', 'title' => 'Usage', 'state' => '', 'action' => array( 'label' => '' ) ) ),
	$section . '<details id="wpcpm-sponsor-usage" class="wpcpm-group wpcpm-group__disclosure"><summary class="wpcpm-group__summary"><h3 class="wpcpm-group__title">Usage</h3>' . $toggle . $body . '</section>'
);

echo "\n=== The Administrator Dashboard's shape ===\n";
/**
 * One Administrator Dashboard card drawn in the shell, as that page asks for its cards: the anchor
 * `wpcpm-<key>` on the section, the page's class on the section and on the disclosure, the count
 * always given, and open as the card's rule asks: this helper's cards, the queues', open above
 * zero.
 *
 * @param string $key   The card's key.
 * @param string $title The title.
 * @param int    $count The count.
 * @param array  $more  Anything else the card asks of the shell.
 * @return string The markup, or '' while the class is missing.
 */
function administrator_card( $key, $title, $count, array $more = array() ) {
	return shell(
		array_merge(
			array(
				'key'           => $key,
				'title'         => $title,
				'count'         => $count,
				'open'          => $count > 0,
				'prefix'        => 'wpcpm-',
				'section_class' => 'wpcpm-administrator__card',
				'details_class' => 'wpcpm-administrator__disclosure',
				'id_on'         => 'section',
			),
			$more
		)
	);
}
// A stored copy of what WPCPM_Administrators_Cards::card_open() and card_close() printed around
// '<p>Body.</p>' at cde94e7, the last commit before that page's cards moved onto the shell, with this
// suite's stand-ins: the page's anchors, mails and wp-admin screens land where these put them.
$administrator_today = array(
	'open, with its count'         => '<section class="wpcpm-administrator__card" id="wpcpm-applications"><details class="wpcpm-administrator__disclosure wpcpm-group wpcpm-group__disclosure" open><summary class="wpcpm-group__summary"><h3 class="wpcpm-group__title">Institution applications <span class="wpcpm-group__count">2</span></h3><span class="wpcpm-mentee__toggle" aria-hidden="true"></span></summary><div class="wpcpm-group__body"><p>Body.</p></div></details></section>',
	'folded at zero, zero printed' => '<section class="wpcpm-administrator__card" id="wpcpm-health"><details class="wpcpm-administrator__disclosure wpcpm-group wpcpm-group__disclosure"><summary class="wpcpm-group__summary"><h3 class="wpcpm-group__title">Syncs and health <span class="wpcpm-group__count">0</span></h3><span class="wpcpm-mentee__toggle" aria-hidden="true"></span></summary><div class="wpcpm-group__body"><p>Body.</p></div></details></section>',
	'a count formatted'            => '<section class="wpcpm-administrator__card" id="wpcpm-sponsor-reports"><details class="wpcpm-administrator__disclosure wpcpm-group wpcpm-group__disclosure" open><summary class="wpcpm-group__summary"><h3 class="wpcpm-group__title">Sponsor reports <span class="wpcpm-group__count">1,234</span></h3><span class="wpcpm-mentee__toggle" aria-hidden="true"></span></summary><div class="wpcpm-group__body"><p>Body.</p></div></details></section>',
	'a title escaped'              => '<section class="wpcpm-administrator__card" id="wpcpm-interests"><details class="wpcpm-administrator__disclosure wpcpm-group wpcpm-group__disclosure" open><summary class="wpcpm-group__summary"><h3 class="wpcpm-group__title">Offers &lt;b&gt;and&lt;/b&gt; codes &amp; more <span class="wpcpm-group__count">3</span></h3><span class="wpcpm-mentee__toggle" aria-hidden="true"></span></summary><div class="wpcpm-group__body"><p>Body.</p></div></details></section>',
	'a key escaped'                => '<section class="wpcpm-administrator__card" id="wpcpm-x&quot; onclick=&quot;y"><details class="wpcpm-administrator__disclosure wpcpm-group wpcpm-group__disclosure" open><summary class="wpcpm-group__summary"><h3 class="wpcpm-group__title">Odd <span class="wpcpm-group__count">1</span></h3><span class="wpcpm-mentee__toggle" aria-hidden="true"></span></summary><div class="wpcpm-group__body"><p>Body.</p></div></details></section>',
);
ck( 'an open card with its count: the anchor on the section, the page\'s class before the shared two, byte for byte what card_open() printed',
	administrator_card( 'applications', 'Institution applications', 2 ),
	$administrator_today['open, with its count']
);
ck( 'folded at zero, the zero printed', administrator_card( 'health', 'Syncs and health', 0 ), $administrator_today['folded at zero, zero printed'] );
ck( 'a count formatted for the reader', administrator_card( 'sponsor-reports', 'Sponsor reports', 1234 ), $administrator_today['a count formatted'] );
ck( 'a title escaped', administrator_card( 'interests', 'Offers <b>and</b> codes & more', 3 ), $administrator_today['a title escaped'] );
ck( 'and a key escaped in the section\'s id', administrator_card( 'x" onclick="y', 'Odd', 1 ), $administrator_today['a key escaped'] );
ck( 'an action on such a card links to the anchor on its section',
	substr( administrator_card( 'applications', 'Institution applications', 0, array( 'action' => array( 'label' => 'Go' ) ) ), -strlen( '</details><p class="wpcpm-sponsor__row-action"><a class="wpcpm-button wpcpm-button--secondary" href="#wpcpm-applications">Go</a></p></section>' ) ),
	'</details><p class="wpcpm-sponsor__row-action"><a class="wpcpm-button wpcpm-button--secondary" href="#wpcpm-applications">Go</a></p></section>'
);
// Each argument on its own, with the Sponsor Dashboard's anchor on the disclosure: a class for the
// section is the section's, a class for the disclosure comes before the shared two, and a place for
// the anchor the shell does not know is the disclosure, so no card can ask for an anchor on nothing.
ck( 'a section class and a disclosure class of their own, the second before the shared two, and an unknown place for the anchor is the disclosure',
	array(
		0 === strpos( shell( array( 'key' => 'offers', 'title' => 'Offers', 'section_class' => 'wpcpm-extra-card', 'details_class' => 'wpcpm-extra' ) ), '<section class="wpcpm-extra-card"><details id="wpcpm-sponsor-offers" class="wpcpm-extra wpcpm-group wpcpm-group__disclosure"><summary' ),
		'' !== shell( array( 'key' => 'offers', 'title' => 'Offers' ) ) && shell( array( 'key' => 'offers', 'title' => 'Offers', 'id_on' => 'summary' ) ) === shell( array( 'key' => 'offers', 'title' => 'Offers' ) ),
	),
	array( true, true )
);

echo "\n=== Every value escaped ===\n";
$loud = shell(
	array(
		'key'        => 'offers',
		'title'      => 'Offers <b>and</b> codes',
		'state'      => 'Two <b>live</b> & more.',
		'body_class' => 'wpcpm-agreement" data-x="1',
		'action'     => array(
			'label'   => '<b>New</b> offer',
			'href'    => 'https://example.test/?a=1&b=2"><script>',
			'context' => 'for <b>your</b> offers & codes',
		),
	)
);
ck( 'the title, the state and the action\'s words, the ones a screen reader hears among them, are text, never markup',
	array(
		false !== strpos( $loud, '<h3 class="wpcpm-group__title">Offers &lt;b&gt;and&lt;/b&gt; codes</h3>' ),
		false !== strpos( $loud, '<span class="wpcpm-sponsor__state">Two &lt;b&gt;live&lt;/b&gt; &amp; more.</span>' ),
		false !== strpos( $loud, '>&lt;b&gt;New&lt;/b&gt; offer<span class="screen-reader-text"> for &lt;b&gt;your&lt;/b&gt; offers &amp; codes</span></a>' ),
		strpos( $loud, '<b>' ),
	),
	array( true, true, true, false )
);
ck( 'the action\'s address goes through esc_url(), and the body class through esc_attr()',
	array(
		false !== strpos( $loud, 'href="https://example.test/?a=1&#038;b=2script"' ),
		false !== strpos( $loud, '<div class="wpcpm-group__body wpcpm-agreement&quot; data-x=&quot;1">' ),
		strpos( $loud, '<script>' ),
	),
	array( true, true, false )
);
$odd      = shell( array( 'key' => 'x" onclick="y', 'title' => 'Odd', 'action' => array( 'label' => 'Go' ) ) );
$odd_page = shell( array( 'key' => 'k', 'title' => 'Odd', 'prefix' => 'wpcpm-"x-', 'section_class' => 'a" onclick="b', 'details_class' => 'c" onclick="d', 'id_on' => 'section', 'action' => array( 'label' => 'Go' ) ) );
ck( 'the prefix, the section\'s class and the disclosure\'s class are escaped where they are printed',
	array(
		0 === strpos( $odd_page, '<section class="a&quot; onclick=&quot;b" id="wpcpm-&quot;x-k"><details class="c&quot; onclick=&quot;d wpcpm-group wpcpm-group__disclosure"><summary' ),
		false !== strpos( $odd_page, 'href="#wpcpm-x-k"' ),
	),
	array( true, true )
);
ck( 'a key is escaped in the id and in the anchor the action links to',
	array(
		false !== strpos( $odd, '<details id="wpcpm-sponsor-x&quot; onclick=&quot;y" class="wpcpm-group wpcpm-group__disclosure">' ),
		false !== strpos( $odd, 'href="#wpcpm-sponsor-x%20onclick=y"' ),
	),
	array( true, true )
);

echo "\n=== close() closes the card it opened ===\n";
$two = printed(
	static function () {
		WPCPM_Dashboard_Card::open( array( 'key' => 'offers', 'title' => 'Offers and codes', 'action' => array( 'label' => 'New offer' ) ) );
		WPCPM_Dashboard_Card::close();
		WPCPM_Dashboard_Card::open( array( 'key' => 'usage', 'title' => 'Usage' ) );
		WPCPM_Dashboard_Card::close();
	}
);
ck( 'two cards in a row: the first prints its action, and the second, which has none, prints none of the first\'s',
	array( substr_count( $two, 'wpcpm-sponsor__row-action' ), substr_count( $two, '</details></section>' ), false !== strpos( $two, '<p class="wpcpm-sponsor__row-action"><a class="wpcpm-button wpcpm-button--secondary" href="#wpcpm-sponsor-offers">New offer</a></p></section><section class="wpcpm-sponsor__card"><details id="wpcpm-sponsor-usage"' ) ),
	array( 1, 1, true )
);
$nested = printed(
	static function () {
		WPCPM_Dashboard_Card::open( array( 'key' => 'outer', 'title' => 'Outer', 'action' => array( 'label' => 'Outer action' ) ) );
		WPCPM_Dashboard_Card::open( array( 'key' => 'inner', 'title' => 'Inner', 'action' => array( 'label' => 'Inner action' ) ) );
		WPCPM_Dashboard_Card::close();
		WPCPM_Dashboard_Card::close();
	}
);
ck( 'one inside another: each close() prints the action of the card it closes, the inner one first',
	false !== strpos( $nested, '</div></details><p class="wpcpm-sponsor__row-action"><a class="wpcpm-button wpcpm-button--secondary" href="#wpcpm-sponsor-inner">Inner action</a></p></section></div></details><p class="wpcpm-sponsor__row-action"><a class="wpcpm-button wpcpm-button--secondary" href="#wpcpm-sponsor-outer">Outer action</a></p></section>' ),
	true
);
ck( 'a close() with nothing open still ends the markup, with no action',
	printed(
		static function () {
			WPCPM_Dashboard_Card::close();
		}
	),
	'</div></details></section>'
);

echo "\n=== A run of cards drawn folded, and how long one has waited ===\n";
// The Administrator Dashboard's Overview draws each card as one row (1.123.69): the queues' cards
// folded with a Review cue, the cards to watch folded with none. A card asks to be open by its own
// rule, the queues' above zero, and fold() outweighs it until it is switched off. Each call is made
// only while the shell has it, so before it does these checks fail as checks.
$fold         = static function ( $on, $cue = '' ) {
	if ( is_callable( array( 'WPCPM_Dashboard_Card', 'fold' ) ) ) {
		WPCPM_Dashboard_Card::fold( $on, $cue );
	}
};
$age          = static function ( $anchor, $words ) {
	if ( is_callable( array( 'WPCPM_Dashboard_Card', 'age' ) ) ) {
		WPCPM_Dashboard_Card::age( $anchor, $words );
	}
};
$cue          = '<span class="wpcpm-card__cue" aria-hidden="true">Re&lt;b&gt;view&lt;/b&gt;</span>';
$admin_toggle = '<span class="wpcpm-mentee__toggle" aria-hidden="true"></span></summary>';
$fold( true, 'Re<b>view</b>' );
$folded_open   = administrator_card( 'applications', 'Institution applications', 2 );
$folded_phrase = administrator_card( 'health', 'Syncs and health', 3, array( 'state' => '3 syncs need a look', 'open' => true ) );
$fold( false );
$unfolded = administrator_card( 'applications', 'Institution applications', 2 );
ck( 'after fold( true ) a card is drawn folded though its own rule asks for it open, the cue it was given in its row before the toggle, hidden from a screen reader and escaped; after fold( false ) the same card is drawn open again, byte for byte as before, with no cue',
	array( $folded_open, $unfolded ),
	array(
		'<section class="wpcpm-administrator__card" id="wpcpm-applications"><details class="wpcpm-administrator__disclosure wpcpm-group wpcpm-group__disclosure"><summary class="wpcpm-group__summary"><h3 class="wpcpm-group__title">Institution applications <span class="wpcpm-group__count">2</span></h3>' . $cue . $admin_toggle . '<div class="wpcpm-group__body"><p>Body.</p></div></details></section>',
		$administrator_today['open, with its count'],
	)
);
ck( 'a card that asks to be open by name is folded too, and its cue comes after its phrase',
	array( strpos( $folded_phrase, ' open>' ), false !== strpos( $folded_phrase, '<span class="wpcpm-sponsor__state">3 syncs need a look</span>' . $cue . $admin_toggle ) ),
	array( false, true )
);
$fold( true );
$no_cue = administrator_card( 'reports', 'Semester reports', 1 );
$fold( false, 'Review' );
$after_off = administrator_card( 'reports', 'Semester reports', 1 );
ck( 'fold( true ) with no cue folds the card and prints no cue, and fold( false ) prints none whatever words it is given',
	array( strpos( $no_cue, ' open>' ), strpos( $no_cue, 'wpcpm-card__cue' ), false !== strpos( $after_off, ' open>' ), strpos( $after_off, 'wpcpm-card__cue' ) ),
	array( false, false, true, false )
);
// The Sponsor Dashboard's views draw every card open (1.123.80, the owner: "by default the tabs with
// information should be open, not closed"). unfold() outweighs a card's own rule to fold until it is switched
// off; fold( true ) switches it off, and forget() does too, so nothing after the views is drawn open by it.
$unfold = static function ( $on ) {
	if ( is_callable( array( 'WPCPM_Dashboard_Card', 'unfold' ) ) ) {
		WPCPM_Dashboard_Card::unfold( $on );
	}
};
$own_rule = administrator_card( 'reports', 'Semester reports', 0 );
$unfold( true );
$opened   = administrator_card( 'reports', 'Semester reports', 0 );
$unfold( false );
$back     = administrator_card( 'reports', 'Semester reports', 0 );
$unfold( true );
$fold( true );
$fold_wins = administrator_card( 'reports', 'Semester reports', 0 );
$fold( false );
$after_fold = administrator_card( 'reports', 'Semester reports', 0 );
$unfold( true );
WPCPM_Dashboard_Card::forget();
$after_forget = administrator_card( 'reports', 'Semester reports', 0 );
ck( 'after unfold( true ) a card its own rule folds is drawn open, and after unfold( false ) folded again byte for byte; fold( true ) and forget() each switch it off',
	array( strpos( $own_rule, ' open>' ), false !== strpos( $opened, ' open>' ), $back === $own_rule, strpos( $fold_wins, ' open>' ), $after_fold === $own_rule, $after_forget === $own_rule ),
	array( false, true, true, false, true, true )
);
// The outcome of a decision is printed in the card it came back to, and a folded card would hide it.
WPCPM_Dashboard_Card::hold( 'wpcpm-reports', 'success', 'The report is approved.' );
$fold( true, 'Review' );
$holding = administrator_card( 'reports', 'Semester reports', 0 );
$next    = administrator_card( 'applications', 'Institution applications', 2 );
$fold( false );
WPCPM_Dashboard_Card::forget();
ck( 'while fold( true ) is on, the card that holds the page\'s outcome is drawn open, though it counts nothing, the outcome at the top of its body, and the next card is folded again with nothing held',
	array(
		0 === strpos( $holding, '<section class="wpcpm-administrator__card" id="wpcpm-reports"><details class="wpcpm-administrator__disclosure wpcpm-group wpcpm-group__disclosure" open><summary ' ),
		false !== strpos( $holding, '<div class="wpcpm-group__body"><p class="wpcpm-dashboard__message wpcpm-dashboard__message--success is-success" role="status" tabindex="-1" data-wpcpm-card-message>The report is approved.</p><p>Body.</p></div>' ),
		strpos( $next, ' open>' ),
		strpos( $next, 'data-wpcpm-card-message' ),
	),
	array( true, true, false, false )
);
$age_tag = '<span class="wpcpm-card__age wpcpm-status wpcpm-status--red">65 days &lt;b&gt;waiting&lt;/b&gt;</span>';
$age( 'wpcpm-applications', '65 days <b>waiting</b>' );
$aged  = administrator_card( 'applications', 'Institution applications', 2, array( 'state' => '2 waiting' ) );
$other = administrator_card( 'health', 'Syncs and health', 0, array( 'state' => '0 syncs need a look' ) );
$fold( true, 'Review' );
$aged_cued = administrator_card( 'applications', 'Institution applications', 2, array( 'state' => '2 waiting' ) );
$fold( false );
ck( 'age() puts how long the oldest item waited in the row of the card whose anchor it names, after the phrase and before the cue and the toggle, as the homepage\'s red status tag, escaped; a card it does not name prints none',
	array(
		false !== strpos( $aged, '<span class="wpcpm-sponsor__state">2 waiting</span>' . $age_tag . $admin_toggle ),
		false !== strpos( $aged_cued, '<span class="wpcpm-sponsor__state">2 waiting</span>' . $age_tag . '<span class="wpcpm-card__cue" aria-hidden="true">Review</span>' . $admin_toggle ),
		strpos( $other, 'wpcpm-card__age' ),
		strpos( $aged . $aged_cued, '<b>' ),
	),
	array( true, true, false, false )
);
$age( 'wpcpm-applications', '' );
$taken_back = administrator_card( 'applications', 'Institution applications', 2 );
$age( 'wpcpm-applications', '3 days waiting' );
$fold( true, 'Review' );
WPCPM_Dashboard_Card::forget();
$forgotten = administrator_card( 'applications', 'Institution applications', 2 );
ck( 'age() with no words takes the age back, and forget() clears every age, the fold and its cue, so a page drawn twice in one request draws the second time as the first',
	array( $taken_back, $forgotten ),
	array( $administrator_today['open, with its count'], $administrator_today['open, with its count'] )
);

echo "\n=== The parts' branch, behind the switch (shared parts, Task 9) ===\n";
// Every check above ran with the switch empty and no surface named: the shell printed today's markup. Here the
// Administrator Dashboard is switched on and named, and the shell prints the card fold of design 2.3 through
// WPCPM_UI::fold_head(): the heading a direct child of the summary, the phrase (or the count, only without one),
// the end group (the age tag, the cue, the help slot) and the chevron; the help link outside the summary, laid
// into the slot by the section's grid, with a copy as the body's first line for the phone.
$chev     = '<span class="wpcpm-ui-fold__chev" aria-hidden="true">' . WPCPM_Icons::ui( 'chevron', 20 ) . '</span>';
$help     = '<a class="wpcpm-job-link" href="https://example.test/guide/#a-job">How to do this<span class="screen-reader-text">: Institution applications</span></a>';
// On the parts the link carries the part's own class beside its old one (task V1, ruling 3).
$ui_help  = '<a class="wpcpm-job-link wpcpm-ui-fold__help-link" href="https://example.test/guide/#a-job">How to do this<span class="screen-reader-text">: Institution applications</span></a>';
$slot     = '<span class="wpcpm-ui-fold__help-slot" aria-hidden="true"></span>';
$off_seen = array(
	administrator_card( 'applications', 'Institution applications', 2 ),
	shell( array( 'key' => 'offers', 'title' => 'Offers and codes', 'count' => 3, 'state' => 'Two live.', 'action' => array( 'label' => 'New offer' ) ) ),
);
WPCPM_UI::set_live( array( 'administrator' ) );
ck( 'the switch on but no surface named: today\'s markup, byte for byte', array( administrator_card( 'applications', 'Institution applications', 2 ), WPCPM_UI::surface() ), array( $administrator_today['open, with its count'], '' ) );
WPCPM_UI::enter( 'sponsor' );
ck( 'the Administrator Dashboard on and the Sponsor Dashboard drawing: today\'s markup, byte for byte (Review Focus 5)',
	array( administrator_card( 'applications', 'Institution applications', 2 ), shell( array( 'key' => 'offers', 'title' => 'Offers and codes', 'count' => 3, 'state' => 'Two live.', 'action' => array( 'label' => 'New offer' ) ) ) ),
	$off_seen
);
WPCPM_UI::leave();
WPCPM_UI::set_live( array() );
WPCPM_UI::enter( 'administrator' );
ck( 'the Administrator Dashboard drawing while the switch is empty: today\'s markup, byte for byte', administrator_card( 'applications', 'Institution applications', 2 ), $administrator_today['open, with its count'] );
WPCPM_UI::set_live( array( 'administrator' ) );

$fold( true, 'Review' );
$age( 'wpcpm-applications', '65 days waiting' );
$on_card = administrator_card( 'applications', 'Institution applications', 2, array( 'state' => '2 waiting', 'help' => $help, 'title_id' => true, 'action' => array( 'label' => 'Open the queue' ) ) );
$age( 'wpcpm-applications', '' );
$fold( false );
ck( 'on: a folded Overview card is the card fold: the section keeps its class and anchor, the disclosure only folds, the head in Task 6\'s order with the cue hidden from a screen reader, the help link\'s phone copy the body\'s first line, the help link after the fold, and no action on the Overview',
	$on_card,
	'<section class="wpcpm-administrator__card wpcpm-ui-fold-card" id="wpcpm-applications"><details class="wpcpm-ui-fold"><summary class="wpcpm-ui-fold__head"><h3 class="wpcpm-ui-fold__title" id="wpcpm-applications-title">Institution applications</h3><span class="wpcpm-ui-fold__phrase">2 waiting</span><span class="wpcpm-ui-fold__end"><span class="wpcpm-status wpcpm-status--red">65 days waiting</span><span class="wpcpm-ui-fold__cue" aria-hidden="true">Review</span>' . $slot . '</span>' . $chev . '</summary><div class="wpcpm-ui-fold__body"><p class="wpcpm-ui-fold__help wpcpm-ui-fold__help--phone">' . $ui_help . '</p><p>Body.</p></div></details><p class="wpcpm-ui-fold__help">' . $ui_help . '</p></section>'
);
$summary_of = static function ( $html ) {
	$from = strpos( $html, '<summary' );
	$to   = strpos( $html, '</summary>' );
	return false === $from || false === $to ? '' : substr( $html, $from, $to - $from );
};
$dom_of = static function ( $html ) {
	$doc = new DOMDocument();
	libxml_use_internal_errors( true );
	$doc->loadHTML( '<?xml encoding="utf-8"?><div id="root">' . $html . '</div>' );
	libxml_clear_errors();
	return new DOMXPath( $doc );
};
$x = $dom_of( $on_card );
ck( 'Review Focus 4: no link in the summary; the help link is a sibling of the disclosure, and its phone copy is the body\'s first child',
	array(
		'' !== $summary_of( $on_card ) && false === strpos( $summary_of( $on_card ), '<a' ),
		$x->query( '//section/p[@class="wpcpm-ui-fold__help"]/a[@class="wpcpm-job-link wpcpm-ui-fold__help-link"]' )->length,
		$x->query( '//section/details/div[contains(@class,"wpcpm-ui-fold__body")]/*[1][@class="wpcpm-ui-fold__help wpcpm-ui-fold__help--phone"]/a' )->length,
		strpos( $on_card, 'wpcpm-group__disclosure' ),
		strpos( $on_card, 'wpcpm-group__summary' ),
		strpos( $on_card, 'wpcpm-administrator__disclosure' ),
		strpos( $on_card, 'wpcpm-sponsor__row-action' ),
	),
	array( true, 1, 1, false, false, false, false )
);
// The opener reads only a section's first child: on the parts it is still the disclosure.
ck( 'the anchor stays on the section, whose first child is the disclosure, as assets/js/dashboard-open.js reads it',
	array( $x->query( '//section[@id="wpcpm-applications"]' )->length, $x->query( '//section[@id="wpcpm-applications"]/*[1]' )->item( 0 )->nodeName ?? '' ),
	array( 1, 'details' )
);

// Review Focus 4: a link from a mail or a decision's way back lands on a card that holds the outcome.
WPCPM_Dashboard_Card::hold( 'wpcpm-applications', 'success', 'The application is approved.' );
$fold( true, 'Review' );
$held_on = administrator_card( 'applications', 'Institution applications', 0, array( 'state' => 'Nothing waits', 'help' => $help ) );
$fold( false );
WPCPM_Dashboard_Card::forget();
$xh = $dom_of( $held_on );
ck( 'Review Focus 4: the card holding the page\'s outcome is drawn open, the outcome the body\'s first block after the phone help line, and the help link still outside the summary',
	array(
		false !== strpos( $held_on, '<details class="wpcpm-ui-fold" open><summary class="wpcpm-ui-fold__head">' ),
		false !== strpos( $held_on, '<div class="wpcpm-ui-fold__body"><p class="wpcpm-ui-fold__help wpcpm-ui-fold__help--phone">' . $ui_help . '</p><p class="wpcpm-dashboard__message wpcpm-dashboard__message--success is-success" role="status" tabindex="-1" data-wpcpm-card-message>The application is approved.</p><p>Body.</p></div>' ),
		$xh->query( '//section/p[@class="wpcpm-ui-fold__help"]' )->length,
		false === strpos( $summary_of( $held_on ), '<a' ),
	),
	array( true, true, 1, true )
);

// The cue is said only while fold() draws the cards folded, and "Close" never is (design 2.3, 12.6).
$fold( true, 'Review' );
$cued = administrator_card( 'reports', 'Semester reports', 1 );
$fold( false );
$uncued = administrator_card( 'reports', 'Semester reports', 1 );
ck( 'fold( true, \'Review\' ) prints the cue while the cards are drawn folded, none once fold( false ) is called, and never "Close"',
	array( substr_count( $cued, '<span class="wpcpm-ui-fold__cue" aria-hidden="true">Review</span>' ), strpos( $cued, ' open>' ), strpos( $uncued, 'wpcpm-ui-fold__cue' ), false !== strpos( $uncued, '<details class="wpcpm-ui-fold" open>' ), stripos( $cued . $uncued, 'Close' ) ),
	array( 1, false, false, true, false )
);

// Watch draws its cards folded with no cue, and The program open. Nothing is printed after the fold, whatever action
// the card asks for: the foot inside the body is the card's one way out (task V1, ruling 2; builder's call 21's
// quiet button after the fold is gone).
$fold( true );
$watch = administrator_card( 'duplicates', 'Duplicated students', 2, array( 'state' => '2 pairs', 'action' => array( 'label' => 'Open <b>it</b>', 'context' => 'the students & more' ) ) );
$fold( false );
$program = administrator_card( 'programs', 'Programs', 3, array( 'action' => array( 'label' => 'Open the Institutions screen', 'href' => 'https://example.test/wp-admin/admin.php?page=wpcpm-institutions' ) ) );
ck( 'on Watch and The program nothing is printed after the fold, though the card asks for an action, and no help link where the card has none',
	array(
		substr( $watch, -strlen( '</div></details></section>' ) ),
		substr( $program, -strlen( '</div></details></section>' ) ),
		strpos( $watch . $program, 'wpcpm-ui-fold__action' ),
		strpos( $watch . $program, 'Open &lt;b&gt;it' ),
		strpos( $watch . $program, 'Open the Institutions screen' ),
		strpos( $watch . $program, '<p class="wpcpm-ui-fold__help' ),
		substr_count( $watch . $program, $slot ),
	),
	array( '</div></details></section>', '</div></details></section>', false, false, false, false, 2 )
);

// The count is said once, in words: only a head with no phrase prints it, formatted, or the words a card gives.
ck( 'the count is printed only without a phrase, formatted, in the words a card gives for it, and not at all when there is none',
	array(
		false !== strpos( administrator_card( 'sponsor-reports', 'Sponsor reports', 1234 ), '<h3 class="wpcpm-ui-fold__title">Sponsor reports</h3><span class="wpcpm-ui-count">1,234</span><span class="wpcpm-ui-fold__end">' ),
		false !== strpos( administrator_card( 'posts', 'Posts', 201, array( 'shown' => '200+' ) ), '<span class="wpcpm-ui-count">200+</span>' ),
		strpos( administrator_card( 'posts', 'Posts', 2, array( 'state' => '2 posts' ) ), 'wpcpm-ui-count' ),
		strpos( shell( array( 'key' => 'profile', 'title' => 'Profile', 'prefix' => 'wpcpm-' ) ), 'wpcpm-ui-count' ),
		false !== strpos( administrator_card( 'health', 'Syncs and health', 0 ), '<span class="wpcpm-ui-count">0</span>' ),
	),
	array( true, true, false, false, true )
);
ck( 'the anchor on the disclosure where a card asks for it there, the open state on the disclosure, and a body class after the shared one',
	shell( array( 'key' => 'agreement', 'title' => 'Collaboration Agreement', 'open' => true, 'body_class' => 'wpcpm-agreement' ) ),
	'<section class="wpcpm-sponsor__card wpcpm-ui-fold-card"><details class="wpcpm-ui-fold" id="wpcpm-sponsor-agreement" open><summary class="wpcpm-ui-fold__head"><h3 class="wpcpm-ui-fold__title">Collaboration Agreement</h3><span class="wpcpm-ui-fold__end">' . $slot . '</span>' . $chev . '</summary><div class="wpcpm-ui-fold__body wpcpm-agreement"><p>Body.</p></div></details></section>'
);
$loud_on = shell( array( 'key' => 'x" y', 'title' => 'Offers <b>and</b> codes', 'state' => 'Two <b>live</b>.', 'section_class' => 'a" b', 'body_class' => 'c" d', 'id_on' => 'section', 'prefix' => 'wpcpm-' ) );
ck( 'on, every value is escaped too',
	array( strpos( $loud_on, '<b>' ), 0 === strpos( $loud_on, '<section class="a&quot; b wpcpm-ui-fold-card" id="wpcpm-x&quot; y"><details class="wpcpm-ui-fold">' ), false !== strpos( $loud_on, '<div class="wpcpm-ui-fold__body c&quot; d">' ) ),
	array( false, true, true )
);
// close() prints the branch the card it closes was opened in, whatever the switch says by then.
$mixed = printed(
	static function () {
		WPCPM_Dashboard_Card::open( array( 'key' => 'a', 'title' => 'A', 'action' => array( 'label' => 'Go' ) ) );
		WPCPM_UI::leave();
		WPCPM_Dashboard_Card::close();
		WPCPM_UI::enter( 'administrator' );
	}
);
// The old branch would print today's row action for the card's 'Go'; the parts' branch prints nothing after the fold.
ck( 'close() ends a card in the branch it was opened in', array( substr( $mixed, -strlen( '</div></details></section>' ) ), strpos( $mixed, 'wpcpm-sponsor__row-action' ) ), array( '</div></details></section>', false ) );
WPCPM_UI::leave();
WPCPM_UI::set_live( null );
ck( 'and with the surface left and the switch put back, today\'s markup again', array( administrator_card( 'applications', 'Institution applications', 2 ), WPCPM_UI::surface() ), array( $administrator_today['open, with its count'], '' ) );

echo "\n=== A page that holds one card (1.123.145) ===\n";
// The owner, 30 December 2026: a fold whose heading repeats the page's name, and which empties the page when it closes,
// is no fold. The shell knows only at the view's end how many cards it drew, so `view()` decides there.
$one    = array( 'key' => 'details', 'title' => 'Your institution\'s <details>', 'state' => '3 people', 'count' => 3, 'prefix' => 'wpcpm-', 'section_class' => '', 'id_on' => 'section', 'help' => $help, 'body_class' => 'mine' );
$two    = array( 'key' => 'offers', 'title' => 'Offers and codes', 'state' => 'Two live.', 'action' => array( 'label' => 'New offer' ) );
$view   = static function ( callable $draw ) { return is_callable( array( 'WPCPM_Dashboard_Card', 'view' ) ) ? WPCPM_Dashboard_Card::view( $draw ) : 'NO VIEW'; };
$prints = static function ( ...$pieces ) {
	return static function () use ( $pieces ) {
		foreach ( $pieces as $piece ) {
			echo is_array( $piece ) ? shell( $piece ) : $piece; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A suite's own markup.
		}
	};
};
$opened = static function ( array $args ) { return shell( array( 'open' => true ) + $args ); };
$plain  = '<section class="wpcpm-page-card" id="wpcpm-details"><h3 class="screen-reader-text" id="wpcpm-details-title">Your institution&#039;s &lt;details&gt;</h3>%1$s<div class="%2$s mine wpcpm-page-card__body">%3$s<p>Body.</p></div></section>';
ck( 'off the parts: one card is a plain section, its anchor on it, its title for a screen reader, the help link over its body, and no fold, count, phrase or chevron',
	$view( $prints( $one ) ),
	sprintf( $plain, '<p class="wpcpm-page-card__top">' . $help . '</p>', 'wpcpm-group__body', '' )
);
ck( 'a card whose anchor stood on the disclosure has it on the section, and its action, a folded card\'s, is not drawn',
	$view( $prints( $two ) ),
	'<section class="wpcpm-sponsor__card wpcpm-page-card" id="wpcpm-sponsor-offers"><h3 class="screen-reader-text" id="wpcpm-sponsor-offers-title">Offers and codes</h3><div class="wpcpm-group__body wpcpm-page-card__body"><p>Body.</p></div></section>'
);
ck( 'a card whose phrase is said nowhere in its body keeps it, over the body',
	$view( $prints( array( 'state_stays' => true ) + $two ) ),
	'<section class="wpcpm-sponsor__card wpcpm-page-card" id="wpcpm-sponsor-offers"><h3 class="screen-reader-text" id="wpcpm-sponsor-offers-title">Offers and codes</h3><p class="wpcpm-page-card__top"><span class="wpcpm-sponsor__state">Two live.</span></p><div class="wpcpm-group__body wpcpm-page-card__body"><p>Body.</p></div></section>'
);
WPCPM_UI::set_live( array( 'administrator' ) );
WPCPM_UI::enter( 'administrator' );
ck( 'on the parts: the same section, the body the fold\'s own, so every rule for what stands in one holds; the help link once, with the part\'s look',
	$view( $prints( $one ) ),
	sprintf( $plain, '<p class="wpcpm-page-card__top wpcpm-ui-fold__help">' . $ui_help . '</p>', 'wpcpm-ui-fold__body', '' )
);
ck( 'a wrapper of the card\'s own changes nothing', $view( $prints( '<div id="wpcpm-for-administrators">', $one, '</div>' ) ),
	'<div id="wpcpm-for-administrators">' . sprintf( $plain, '<p class="wpcpm-page-card__top wpcpm-ui-fold__help">' . $ui_help . '</p>', 'wpcpm-ui-fold__body', '' ) . '</div>'
);
ck( 'a state that holds, as a tag, is said over the body', false !== strpos( $view( $prints( array( 'help' => '', 'tag' => array( 'words' => 'Frozen', 'tone' => 'amber' ) ) + $one ) ), '<p class="wpcpm-page-card__top">' . WPCPM_UI::tag( 'Frozen', 'amber' ) . '</p><div ' ), true );
ck( 'two cards are the two folds they were, both open, byte for byte', $view( $prints( $one, $two ) ), $opened( $one ) . $opened( $two ) );
ck( 'one card with anything beside it, words or a field, is the fold it was', array( $view( $prints( '<p>Other.</p>', $one ) ), $view( $prints( $one, '<hr>' ) ) ), array( '<p>Other.</p>' . $opened( $one ), $opened( $one ) . '<hr>' ) );
$shut = array( 'open' => false, 'stays_shut' => true ) + $two;
$ajar = $view( $prints( $one, $shut ) );
// Whether the second card's fold is open: null when it is not on the page.
$tag_of = static function ( $html ) { return preg_match( '#<details(?=[^>]*\sid="wpcpm-sponsor-offers")[^>]*>#', (string) $html, $m ) ? 1 === preg_match( '#\sopen[\s>]#', $m[0] ) : null; };
ck( 'a card whose press cannot be taken back stays shut in a view that opens the others, and opens with the outcome held for it', array(
	substr_count( $ajar, ' open' ),
	$tag_of( $ajar ),
	( static function () use ( $view, $prints, $one, $shut, $tag_of ) {
		WPCPM_Dashboard_Card::hold( 'wpcpm-sponsor-offers', 'success', 'Saved.' );
		$html = $view( $prints( $one, $shut ) );
		WPCPM_Dashboard_Card::forget();
		return $tag_of( $html );
	} )(),
), array( 1, false, true ) );
ck( 'no card: what was printed, trimmed', array( $view( $prints( " <p>Quiet.</p>\n" ) ), $view( $prints( '' ) ) ), array( '<p>Quiet.</p>', '' ) );
WPCPM_Dashboard_Card::hold( 'wpcpm-details', 'success', 'Saved.' );
$held_page = $view( $prints( $one ) );
ck( 'the outcome held for the card opens its body', false !== strpos( $held_page, 'wpcpm-page-card__body"><p class="wpcpm-dashboard__message wpcpm-dashboard__message--success is-success" role="status" tabindex="-1" data-wpcpm-card-message>Saved.</p><p>Body.</p></div></section>' ), true );
ck( 'and settles there: the page\'s slot stays empty', WPCPM_Dashboard_Card::settle( WPCPM_Dashboard_Card::SLOT ), '' );
WPCPM_Dashboard_Card::forget();
WPCPM_UI::leave();
WPCPM_UI::set_live( array() );
WPCPM_Dashboard_Card::hold( 'wpcpm-details', 'error', 'Not saved.' );
ck( 'off the parts too', false !== strpos( $view( $prints( $one ) ), 'wpcpm-page-card__body"><p class="wpcpm-dashboard__message wpcpm-dashboard__message--error is-error" role="alert" tabindex="-1" data-wpcpm-card-message>Not saved.</p><p>Body.</p></div></section>' ), true );
WPCPM_Dashboard_Card::forget();
ck( 'and no card drawn outside a view is a plain section', strpos( shell( $two ), 'wpcpm-page-card' ), false );
ck( 'both dashboards that draw a view\'s cards open draw it through view(), and neither turns the folds on by itself', array(
	substr_count( (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-institutions-dashboard.php' ), 'WPCPM_Dashboard_Card::view(' ),
	substr_count( (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-sponsors-dashboard.php' ), 'WPCPM_Dashboard_Card::view(' ),
	substr_count( (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-institutions-dashboard.php' ) . (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-sponsors-dashboard.php' ), 'WPCPM_Dashboard_Card::unfold(' ),
), array( 1, 1, 0 ) );

echo "\n=== Every card is drawn in the shell ===\n";
// The Sponsor Dashboard's twelve cards and the Administrator Dashboard's twenty, by the file that
// draws them and how many it draws: the tier card draws Sponsorship and Events, the mentors class its
// two cards, the Sponsor Dashboard its People card, and the Administrator Dashboard's cards class all
// twenty of that page, Sponsor offers to review among them since 1.123.18 and Students waiting to graduate since
// 1.123.93. Each opens the shell once per card, closes it wherever a card ends, and
// prints no piece of the shell by hand, so a change to the row reaches every card on both pages at
// once. Some cards end early: Usage when there is no offer, and on the Administrator Dashboard
// Offers running low, Sponsor terms ending, Sponsor reports and Students gone quiet when they hold nothing, and
// Mentor impact when its figures could not be counted. Students gone quiet ends in two more places since 1.123.137:
// while the site does not keep the schools, and when nobody quiet is in what the reader chose. Every other card of the page ends once since the cards' old
// branches left (Task 18b). Mentor impact is the cards class's twenty-second card.
$early    = array(
	'class-wpcpm-sponsor-usage.php'        => 1,
	'class-wpcpm-administrators-cards.php' => 7,
);
$drawers  = array(
	'class-wpcpm-sponsor-tier-card.php'      => 2,
	'class-wpcpm-sponsor-report-card.php'    => 1,
	'class-wpcpm-sponsor-badge.php'          => 1,
	'class-wpcpm-sponsor-offers.php'         => 1,
	'class-wpcpm-sponsor-usage.php'          => 1,
	'class-wpcpm-sponsor-posts.php'          => 1,
	'class-wpcpm-sponsor-mentors.php'        => 2,
	'class-wpcpm-sponsor-profile.php'        => 1,
	'class-wpcpm-sponsors-dashboard.php'     => 1,
	'class-wpcpm-sponsor-agreement-card.php' => 1,
	'class-wpcpm-administrators-cards.php'   => 22,
);
$drawn    = array();
$expected = array();
foreach ( $drawers as $file => $cards ) {
	$src             = (string) file_get_contents( __DIR__ . '/../includes/modules/' . $file );
	$drawn[ $file ]  = array(
		'opens'   => substr_count( $src, 'WPCPM_Dashboard_Card::open(' ),
		'closes'  => substr_count( $src, 'WPCPM_Dashboard_Card::close()' ),
		'by hand' => substr_count( $src, '<section class="wpcpm-sponsor__card">' ) + substr_count( $src, '<section class="wpcpm-administrator__card" id=' ) + substr_count( $src, ' wpcpm-group wpcpm-group__disclosure"' ) + substr_count( $src, 'class="wpcpm-group wpcpm-group__disclosure"' ) + substr_count( $src, '<span class="wpcpm-mentee__toggle" aria-hidden="true"></span>' ) + substr_count( $src, '</details></section>' ),
	);
	$expected[ $file ] = array(
		'opens'   => $cards,
		'closes'  => $cards + ( isset( $early[ $file ] ) ? $early[ $file ] : 0 ),
		'by hand' => 0,
	);
}
ck( 'the thirty-four cards of both pages open and close the shell, and none prints a piece of it by hand', $drawn, $expected );
// Offer more, the interests card, left the Sponsor Dashboard in 1.123.22: its class draws no card.
ck( 'the interests class draws no card any more', substr_count( (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-sponsor-interests.php' ), 'WPCPM_Dashboard_Card::' ), 0 );
$administrator_src = (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-administrators-cards.php' );
ck( 'the Administrator Dashboard\'s own card_open() and card_close() are gone, so its cards have one way to be drawn', array( strpos( $administrator_src, 'card_open' ), strpos( $administrator_src, 'card_close' ) ), array( false, false ) );
/**
 * The argument of every call to the shell's open() in a file's source, read with PHP's own tokens,
 * so a parenthesis inside a string or a nested call never ends one early.
 *
 * @param string $src The file's source.
 * @return string[] Each call's argument, as written.
 */
function shell_opens( $src ) {
	$tokens = token_get_all( $src );
	$calls  = array();
	$count  = count( $tokens );
	for ( $i = 0; $i < $count; $i++ ) {
		if ( ! is_array( $tokens[ $i ] ) || 'WPCPM_Dashboard_Card' !== $tokens[ $i ][1] || ! isset( $tokens[ $i + 2 ] ) || ! is_array( $tokens[ $i + 2 ] ) || 'open' !== $tokens[ $i + 2 ][1] ) {
			continue;
		}
		$depth = 0;
		$text  = '';
		for ( $j = $i + 3; $j < $count; $j++ ) {
			$piece = is_array( $tokens[ $j ] ) ? $tokens[ $j ][1] : $tokens[ $j ];
			if ( '(' === $piece ) { ++$depth; }
			if ( ')' === $piece ) { --$depth; }
			$text .= $piece;
			if ( 0 === $depth ) { break; }
		}
		$calls[] = $text;
	}
	return $calls;
}
// The shell defaults a key and a title to '', since a guard that refused to print would swallow the
// card's body: so each call names both where nothing at run time can empty them, its key by a class
// constant or a literal and its title by a literal through __(), or by a choice between two such literals, as the card
// whose name follows what the site keeps makes.
$named          = array();
$expected_named = array();
foreach ( $drawers as $file => $cards ) {
	$named[ $file ] = array_map(
		static function ( $call ) {
			return array(
				1 === preg_match( "/'key'\\s*=>\\s*(?:self::[A-Z][A-Z_]*|'[a-z][a-z_-]*')\\s*,/", $call ),
				1 === preg_match( "/'title'\\s*=>\\s*(?:\\\$[a-z_]+\\s*\\?\\s*__\\(\\s*'[^']+',\\s*'wpcredits-program-manager'\\s*\\)\\s*:\\s*)?__\\(\\s*'[^']+',\\s*'wpcredits-program-manager'\\s*\\)\\s*,/", $call ),
			);
		},
		shell_opens( (string) file_get_contents( __DIR__ . '/../includes/modules/' . $file ) )
	);
	$expected_named[ $file ] = array_fill( 0, $cards, array( true, true ) );
}
ck( 'and each names its key by a class constant or a literal and its title by a literal, so none can ask the shell for an anchor that names no card', $named, $expected_named );

echo "\n=== The opener ===\n";
$opener_file = __DIR__ . '/../assets/js/dashboard-open.js';
$opener      = is_file( $opener_file ) ? (string) file_get_contents( $opener_file ) : '';
ck( 'assets/js/dashboard-open.js exists, and the Sponsor Dashboard\'s own opener is gone', array( '' !== $opener, is_file( __DIR__ . '/../assets/js/sponsor-open.js' ) ), array( true, false ) );
ck( 'it runs once the document is parsed, straight away when it already is, and again on every change of the fragment',
	array(
		false !== strpos( $opener, "document.addEventListener( 'DOMContentLoaded'" ),
		false !== strpos( $opener, "'loading' !== document.readyState" ),
		false !== strpos( $opener, "window.addEventListener( 'hashchange'" ),
	),
	array( true, true, true )
);
/**
 * A function of the opener's, from its signature to the brace that closes it, or '' when there is none.
 *
 * @param string $js        The script.
 * @param string $signature Its start, `function name(`.
 * @return string
 */
function opener_function( $js, $signature ) {
	$at = strpos( $js, $signature );
	if ( false === $at ) { return ''; }
	$body = substr( $js, $at );
	return substr( $body, 0, (int) strpos( $body, "\n\t}\n" ) );
}
$opens  = opener_function( $opener, 'function openFragment( hash )' );
$around = opener_function( $opener, 'function openAround( node )' );
$target = opener_function( $opener, 'function openTarget()' );
// A Sponsor Dashboard card's anchor is its disclosure's id, and an Administrator Dashboard card's is
// its section's, the disclosure being the section's first child: a fragment naming either opens the
// card, and one naming an element inside a card opens every disclosure around it.
ck( 'it reads the fragment, finds the element it names, and opens that disclosure, the one a section it names opens with, and every disclosure around it, answering the one a section opens with, else the innermost one, whose title takes the focus',
	array(
		false !== strpos( $target, 'openFragment( window.location.hash );' ),
		false !== strpos( $opens, 'target = document.getElementById( id );' ),
		1 === preg_match( "/if \( target && ! isDetails\( target \) && isDetails\( target\.firstElementChild \) \) \{\s*disclosure = target\.firstElementChild;\s*disclosure\.open = true;/", $opens ),
		1 === preg_match( "/around = openAround\( target \);\s*return disclosure \|\| around;/", $opens ),
		1 === preg_match( "/for \( ; node; node = node\.parentElement \) \{\s*if \( isDetails\( node \) \) \{\s*node\.open = true;\s*innermost = innermost \|\| node;/", $around ),
		1 === preg_match( "/function isDetails\( node \) \{\s*return !! node && 'details' === node\.nodeName\.toLowerCase\(\);/", $opener ),
	),
	array( true, true, true, true, true, true )
);
// A link to the fragment already in the address fires no hashchange: a tile or a row's action pressed
// after its card was folded again would open nothing. So a click on a link to one of the page's
// anchors, either page's, opens the card itself, through the same opener, with the fragment the link
// names; the browser then follows the link as it always does.
$clicked = opener_function( $opener, 'function openClicked( event )' );
ck( 'and a click on a link to one of the page\'s anchors opens the card too, on either page, since a link to the fragment already in the address fires no hashchange',
	array(
		false !== strpos( $opener, "document.addEventListener( 'click', openClicked );" ),
		false !== strpos( $clicked, "closest( 'a[href^=\"#wpcpm-\"]' )" ),
		false !== strpos( $clicked, "openFragment( link.getAttribute( 'href' ) )" ),
	),
	array( true, true, true )
);
// A row's action is hidden while its card is open, so the press that opens the card hides the link
// pressed, and a browser drops the focus of what it hides to the page. Once the browser has followed
// the link (a task after the press, so its own handling of the focus comes first), the focus goes to
// the card's summary, unless the link is still on screen or the browser gave the focus to something.
$focus = opener_function( $opener, 'function focusCard( disclosure, link )' );
ck( 'after a press that opened a card and hid the link pressed, the focus moves to the card\'s summary, once the browser has followed the link',
	array(
		1 === preg_match( '/window\.setTimeout\( function \(\) \{\s*focusCard\( disclosure, link \);\s*\}, 0 \);/', $clicked ),
		false !== strpos( $focus, 'link.getClientRects().length' ),
		false !== strpos( $focus, 'active !== document.body && active !== link' ),
		false !== strpos( $focus, 'summary.focus( { preventScroll: true } );' ),
		false !== strpos( $focus, "summary.setAttribute( 'tabindex', '-1' );" ),
	),
	array( true, true, true, true, true )
);
// An At a glance tile stays on screen after its card opens, but the browser following its link
// leaves the focus on the page, or on the tile, and not in the card it opened: a link inside the
// strip's list of tiles, on either page, takes the focus to the card's summary as a hidden row
// action does. One condition, beside the hidden link's, so any other link still on screen keeps
// what the browser did.
ck( 'and after a press on an At a glance tile, which stays on screen, the focus moves to the card\'s summary as well: one condition names the strip\'s list of tiles, so any other link still on screen keeps what the browser did',
	array(
		1 === preg_match( "/\\( link\\.getClientRects\\(\\)\\.length && ! link\\.closest\\( '\\.wpcpm-attention__tiles' \\) && ! link\\.closest\\( '\\[data-wpcpm-focus-card\\]' \\) \\)/", $focus ),
		substr_count( $opener, 'wpcpm-attention__tiles' ),
	),
	array( true, 1 )
);
// Institutions off Airtable, release 2, Task 16 fix round 2 (F2): the Partnerships view's Add a lead stays on screen in the head
// after it opens its fold; marked `data-wpcpm-focus-card`, it moves the focus to the fold's summary as a tile does. The
// mark is the one condition, so no other link on either dashboard changes; only the Partnerships view prints it.
ck( 'a link marked data-wpcpm-focus-card, still on screen, moves the focus to the summary of the fold it opened, and only the Partnerships view marks one (F2)',
	array(
		substr_count( $opener, "link.closest( '[data-wpcpm-focus-card]' )" ),
		array_values( array_filter( array_map( static function ( $file ) {
			return false !== strpos( (string) file_get_contents( $file ), 'wpcpm-focus-card' ) ? basename( $file ) : '';
		}, array_merge( glob( dirname( __DIR__ ) . '/includes/*.php' ), glob( dirname( __DIR__ ) . '/includes/modules/*.php' ) ) ) ) ),
	),
	array( 1, array( 'class-wpcpm-institution-talks-view.php' ) )
);
// A summary that already has a place in the tab order and still did not take the focus keeps its
// place: a tabindex of -1 would take it out of the tab order for good, so the tabindex is given only
// to a summary the browser gave no place of its own.
ck( 'the tabindex that lets a summary take the focus is given only to one with no place in the tab order of its own',
	1 === preg_match( "/if \( document\.activeElement !== summary && summary\.tabIndex < 0 \) \{\s*summary\.setAttribute\( 'tabindex', '-1' \);\s*summary\.focus\( \{ preventScroll: true \} \);/", $focus ),
	true
);
// A press that opens its link somewhere else, a new tab or window (Ctrl, Cmd or Shift held, or a
// button other than the first) or a download (Alt held), is not followed on this page: the opener
// leaves the page as it is, no card opened and no focus moved, and reads a plain press as before.
ck( 'a press that opens the link somewhere else is left to the browser: no card opens on this page and no focus moves',
	array(
		1 === preg_match( "/function elsewhere\( event \) \{\s*return !! \( event\.ctrlKey \|\| event\.metaKey \|\| event\.shiftKey \|\| event\.altKey \) \|\| \( 'number' === typeof event\.button && 0 !== event\.button \);/", $opener ),
		0 === strpos( substr( $clicked, (int) strpos( $clicked, 'var link = ' ) ), "var link = ! elsewhere( event ) && event.target && event.target.closest ? event.target.closest( 'a[href^=\"#wpcpm-\"]' ) : null;" ),
	),
	array( true, true )
);
ck( 'and nothing else: it neither scrolls nor stops the browser from doing so, closes nothing, and depends on no library',
	array( '' !== $opener, strpos( $opener, 'scrollIntoView' ), strpos( $opener, 'scrollTo' ), strpos( $opener, 'preventDefault' ), strpos( $opener, 'jQuery' ), strpos( $opener, '.open = false' ) ),
	array( true, false, false, false, false, false )
);
// The opener is on three pages now, and its header, the first thing a reader of the script reads,
// says which: a header that names two would send the next reader looking for a shell the third page
// does not use.
$opener_header = trim( (string) preg_replace( '/\s*\n \*\s?/', ' ', (string) substr( $opener, 0, (int) strpos( $opener, '( function ()' ) ) ) );
ck( 'the opener\'s header names the three dashboards, says the Institution Dashboard\'s folded parts are drawn by their own cards and that Enroll students is anchored on its section, and no longer speaks of two pages',
	array(
		0 === strpos( $opener_header, '/** Opens the card a link lands on, on the Sponsor Dashboard, the Administrator Dashboard and the Institution Dashboard. ' ),
		false !== strpos( $opener_header, 'each drawn by its own card' ),
		false !== strpos( $opener_header, "an Institution Dashboard part's, `#wpcpm-import` for Enroll students, are their section's" ),
		false === strpos( $opener_header, 'two pages' ),
	),
	array( true, true, true, true )
);

echo "\n=== The opener, run by node on each page it is loaded on ===\n";
// The checks above read the script; this runs it, on a stand-in for the page (bin/js/dashboard-open.js,
// built the way bin/js/modules-arrange.js is): the Institution Dashboard's Enroll students part opens
// for a link to #wpcpm-import and a fragment naming nothing changes nothing, and the other two pages
// open their cards as before. The harness prints each scenario, and the lines are this suite's own.
$node = trim( (string) shell_exec( 'command -v node 2>/dev/null' ) );

if ( '' === $node ) {
	echo "skip the script was not run: node is not on the path\n";
} else {
	$process = proc_open(
		escapeshellarg( $node ) . ' ' . escapeshellarg( __DIR__ . '/js/dashboard-open.js' ) . ' ' . escapeshellarg( $opener_file ) . ' 2>&1',
		array( 1 => array( 'pipe', 'w' ) ),
		$pipes
	);

	$out = explode( "\n", rtrim( (string) stream_get_contents( $pipes[1] ) ) );

	fclose( $pipes[1] );

	$status = proc_close( $process );

	// Each scenario line is counted here, the summary is checked against the lines shown, and anything
	// else is shown as it came.
	$ran     = 0;
	$differ  = 0;
	$summary = null;

	foreach ( $out as $line ) {
		if ( 0 === strpos( $line, 'ok   ' ) ) {
			++$ran;
			++$checks;
			echo $line . "\n";
		} elseif ( 0 === strpos( $line, 'FAIL ' ) ) {
			++$ran;
			++$checks;
			++$differ;
			++$fail;
			echo $line . "\n";
		} elseif ( 0 === strpos( $line, '       ' ) ) {
			echo $line . "\n";
		} elseif ( '' !== trim( $line ) ) {
			if ( preg_match( '/^(\d+) scenarios, (\d+) differ$/', trim( $line ), $counts ) ) {
				$summary = array( (int) $counts[1], (int) $counts[2] );
			}

			echo '     ' . $line . "\n";
		}
	}

	ck( 'the script ran scenarios', $ran > 0, true );
	ck( 'and its own summary counts the scenarios and the failures shown above', $summary, array( $ran, $differ ) );
	ck( 'and node ended with a status of 0, or of 1 when a scenario differed', $status, $differ ? 1 : 0 );
}

echo "\n=== All three dashboards enqueue the opener through the shell ===\n";
$opener_enqueued = static function () {
	$GLOBALS['scripts']              = array();
	$GLOBALS['script_registrations'] = array();
	if ( is_callable( array( 'WPCPM_Dashboard_Card', 'enqueue_opener' ) ) ) {
		WPCPM_Dashboard_Card::enqueue_opener();
	}
	return array( $GLOBALS['scripts'], $GLOBALS['script_registrations'], $GLOBALS['script_src'], $GLOBALS['script_args'] );
};
ck( 'enqueue_opener() registers assets/js/dashboard-open.js once, at the plugin\'s version, in the footer and depending on nothing, and enqueues it', $opener_enqueued(), array(
	array( 'wpcpm-dashboard-open' ),
	array( 'wpcpm-dashboard-open' ),
	array( 'wpcpm-dashboard-open' => WPCPM_PLUGIN_URL . 'assets/js/dashboard-open.js' ),
	array( 'wpcpm-dashboard-open' => array( array(), WPCPM_VERSION, true ) ),
) );
// Something else may register the handle first, as another screen's script can on a site that loads
// both: that registration is the one enqueued, and none is made over it.
$GLOBALS['script_src']  = array( 'wpcpm-dashboard-open' => 'https://example.test/registered-first/dashboard-open.js' );
$GLOBALS['script_args'] = array();
ck( 'and an opener something else registered first is enqueued as it is, and not registered again', $opener_enqueued(), array(
	array( 'wpcpm-dashboard-open' ),
	array(),
	array( 'wpcpm-dashboard-open' => 'https://example.test/registered-first/dashboard-open.js' ),
	array(),
) );
$sponsors_page = (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-sponsors-dashboard.php' );
$admin_page    = (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-administrators-dashboard.php' );
$institution_page = (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-institutions-dashboard.php' );
ck( 'all three dashboards ask the shell for the opener, once, and none registers the script itself', array(
	substr_count( $sponsors_page, 'WPCPM_Dashboard_Card::enqueue_opener();' ),
	substr_count( $admin_page, 'WPCPM_Dashboard_Card::enqueue_opener();' ),
	substr_count( $institution_page, 'WPCPM_Dashboard_Card::enqueue_opener();' ),
	substr_count( $sponsors_page . $admin_page . $institution_page, "'wpcpm-dashboard-open'" ),
), array( 1, 1, 1, 0 ) );

echo "\n=== One group of cards, one shape for both pages ===\n";
/**
 * The markup the shell's group printer prints for a group, or '' while there is none.
 *
 * @param array $group What a page asks of the printer.
 * @return string
 */
function group_printed( array $group ) {
	return printed(
		static function () use ( $group ) {
			if ( is_callable( array( 'WPCPM_Dashboard_Card', 'group' ) ) ) {
				WPCPM_Dashboard_Card::group( $group );
			}
		}
	);
}
// The classes the Administrator Dashboard asks for its groups; the Sponsor Dashboard's are the
// printer's own.
$administrator_group = array(
	'group_class' => 'wpcpm-administrator__group',
	'title_class' => 'wpcpm-administrator__group-title',
	'lead_class'  => 'wpcpm-administrator__group-lead',
);
ck( 'a group whose cards print nothing, or nothing but white space, is not printed at all, on either page',
	array(
		group_printed( array( 'id' => 'offer', 'title' => 'What you offer', 'lead' => 'Lead.', 'cards' => static function () {} ) ),
		group_printed( array( 'id' => 'offer', 'title' => 'What you offer', 'lead' => 'Lead.', 'cards' => static function () { echo " \n\t"; } ) ),
		group_printed( array_merge( $administrator_group, array( 'id' => 'watch', 'title' => 'Watch', 'lead' => 'Lead.', 'cards' => static function () {} ) ) ),
		group_printed( array_merge( $administrator_group, array( 'id' => 'watch', 'title' => 'Watch', 'lead' => 'Lead.', 'cards' => static function () { echo " \n\t"; } ) ) ),
	),
	array( '', '', '', '' )
);
ck( 'and one whose cards print something is its wrapper, its heading in the eyebrow the Resources and Updates headings wear, its one sentence in the note voice and its cards: in the Sponsor Dashboard\'s classes unless the page asks for its own, as the Administrator Dashboard does, and every value escaped',
	array(
		group_printed( array( 'id' => 'offer', 'title' => 'What you <b>offer</b>', 'lead' => 'What your company gives & writes.', 'cards' => static function () { echo '<section class="wpcpm-sponsor__card"></section>'; } ) ),
		group_printed( array_merge( $administrator_group, array( 'id' => 'watch', 'title' => 'Watch <b>it</b>', 'lead' => 'What to keep an eye on & more.', 'cards' => static function () { echo '<section class="wpcpm-administrator__card" id="wpcpm-x"></section>'; } ) ) ),
		group_printed( array( 'id' => 'a" onclick="b', 'title' => 'T', 'lead' => 'L', 'group_class' => 'c" d', 'title_class' => 'e"', 'lead_class' => 'f"', 'cards' => static function () { echo 'x'; } ) ),
	),
	array(
		'<div class="wpcpm-sponsor__group wpcpm-sponsor__group--offer"><h2 class="wpcpm-student__heading wpcpm-sponsor__group-title">What you &lt;b&gt;offer&lt;/b&gt;</h2><p class="wpcpm-student__note wpcpm-sponsor__group-lead">What your company gives &amp; writes.</p><section class="wpcpm-sponsor__card"></section></div>',
		'<div class="wpcpm-administrator__group wpcpm-administrator__group--watch"><h2 class="wpcpm-student__heading wpcpm-administrator__group-title">Watch &lt;b&gt;it&lt;/b&gt;</h2><p class="wpcpm-student__note wpcpm-administrator__group-lead">What to keep an eye on &amp; more.</p><section class="wpcpm-administrator__card" id="wpcpm-x"></section></div>',
		'<div class="c&quot; d c&quot; d--a&quot; onclick=&quot;b"><h2 class="wpcpm-student__heading e&quot;">T</h2><p class="wpcpm-student__note f&quot;">L</p>x</div>',
	)
);
// The Sponsor Dashboard's four sections stopped being groups when they became movable modules
// (Institutions release 3): it draws them through the printer both dashboards draw a module with, and
// the Administrator Dashboard is the shell's one caller left, asking for its own classes. Since the
// version 3 concepts (1.123.69) it calls the printer once for each of its three groups, Waiting for you
// and Watch on the Overview and Reference on its own view, where it called it once in a loop: each call
// merges the page's classes into what it asks. Calls are read where a statement starts, so the class's
// own docblock, which names the printer, is not one. Task V1, ruling 5: Tools from our sponsors is a fourth group on
// the shared parts, after Reference on its view.
preg_match_all( '/WPCPM_Dashboard_Card::group\(\s*array_merge\(\s*self::GROUP,\s*array\(\s*\'id\'\s*=>\s*\'([a-z-]+)\'/', $admin_page, $admin_groups );
// Since 1.123.78 the Sponsor Dashboard's sections are views of its own in the frame, so it draws neither
// a group nor a module.
ck( 'the Administrator Dashboard prints each of its four groups through the shell, Waiting for you, Watch, Reference and Tools from our sponsors, each asking for the page\'s own classes, and neither dashboard prints a group by hand; the Sponsor Dashboard draws its sections as views, neither groups nor modules',
	array(
		substr_count( $sponsors_page, 'WPCPM_Dashboard_Card::group(' ),
		substr_count( $sponsors_page, 'WPCPM_Module_Order::render_module(' ),
		preg_match_all( '/^\s*WPCPM_Dashboard_Card::group\(/m', $admin_page ),
		$admin_groups[1],
		substr_count( $sponsors_page . $admin_page, '__group--%' ) + substr_count( $sponsors_page . $admin_page, '__group-lead">%' ) + substr_count( $sponsors_page . $admin_page, '__group-title">%' ),
		strpos( $admin_page, 'function render_group(' ),
	),
	array( 0, 0, 4, array( 'waiting', 'watch', 'reference', 'tools' ), 0, false )
);

// UI shared parts, Task 14: with the Administrator Dashboard's switch on, a group keeps its wrapper and its classes,
// which the theme's rules and the views' anchors key on, adds the group's part, and draws its heading and its lead
// as the group's own parts (design 2.3's gaps: 4px heading to lead, 12px lead to the first row, in parts.css), no
// lead when it has none, and the heading's modifier for the 4px to a lead only when one follows (fix round 1, ruling 4);
// nothing at all for a group whose cards print nothing, as today. Off, with the switch on
// but no surface named, and on the Sponsor Dashboard (surface `sponsor`, off in this release), today's markup.
$group_fixtures = array(
	'administrator, with a lead'    => array_merge( $administrator_group, array( 'id' => 'waiting', 'title' => 'Waiting <b>for</b> you', 'lead' => 'What needs a decision & more.', 'cards' => static function () { echo '<section class="wpcpm-administrator__card" id="wpcpm-x"></section>'; } ) ),
	'administrator, with no lead'   => array_merge( $administrator_group, array( 'id' => 'watch', 'title' => 'Watch', 'lead' => '', 'cards' => static function () { echo '<section class="wpcpm-administrator__card" id="wpcpm-y"></section>'; } ) ),
	'sponsor\'s classes, a lead'    => array( 'id' => 'offer', 'title' => 'What you offer', 'lead' => 'Lead.', 'cards' => static function () { echo '<section class="wpcpm-sponsor__card"></section>'; } ),
	'sponsor\'s classes, no lead'   => array( 'id' => 'offer', 'title' => 'What you offer', 'lead' => '', 'cards' => static function () { echo '<section class="wpcpm-sponsor__card"></section>'; } ),
);
$group_all = static function () use ( $group_fixtures ) {
	return array_map( 'group_printed', $group_fixtures );
};
$group_off = $group_all();
WPCPM_UI::set_live( array( 'administrator' ) );
$group_unnamed = $group_all();
WPCPM_UI::enter( 'sponsor' );
$group_sponsor = $group_all();
WPCPM_UI::leave();
WPCPM_UI::enter( 'administrator' );
$group_on    = $group_all();
$group_empty = group_printed( array_merge( $administrator_group, array( 'id' => 'watch', 'title' => 'Watch', 'lead' => 'Lead.', 'cards' => static function () { echo " \n\t"; } ) ) );
WPCPM_UI::leave();
WPCPM_UI::set_live( null );
// The digests are of the group as it was printed at 4425185d, before Task 14: these same fixtures run on that
// commit's code, before the printer was changed.
ck( 'off, with the switch on but no surface named, and on the Sponsor Dashboard, a group is the one printed before Task 14, byte for byte, with a lead and without', array(
	$group_unnamed === $group_off,
	$group_sponsor === $group_off,
	array_map( 'md5', $group_off ),
	strpos( implode( '', $group_off ), 'wpcpm-ui-' ),
), array( true, true, array( 'administrator, with a lead' => '6383d5db0c9e4edcaf95e6211bd1b40c', 'administrator, with no lead' => '96a1616e1db8ae9146112592a7b93e9a', 'sponsor\'s classes, a lead' => '394336d0aa3434dd72f088574fec8d31', 'sponsor\'s classes, no lead' => '995394409ce94d11e8bd40fea875f1f0' ), false ) );
ck( 'on, a group keeps its wrapper and its classes and adds the group\'s part; its heading and its lead are the group\'s parts, escaped, the lead left out when it has none; none of today\'s heading classes is printed', array(
	$group_on['administrator, with a lead'],
	$group_on['administrator, with no lead'],
	strpos( implode( '', $group_on ), 'wpcpm-student__' ),
	strpos( implode( '', $group_on ), '__group-title' ),
	strpos( implode( '', $group_on ), '__group-lead' ),
	$group_empty,
), array(
	'<div class="wpcpm-administrator__group wpcpm-administrator__group--waiting wpcpm-ui-group"><h2 class="wpcpm-ui-group__title wpcpm-ui-group__title--lead">Waiting &lt;b&gt;for&lt;/b&gt; you</h2><p class="wpcpm-ui-group__lead">What needs a decision &amp; more.</p><section class="wpcpm-administrator__card" id="wpcpm-x"></section></div>',
	'<div class="wpcpm-administrator__group wpcpm-administrator__group--watch wpcpm-ui-group"><h2 class="wpcpm-ui-group__title">Watch</h2><section class="wpcpm-administrator__card" id="wpcpm-y"></section></div>',
	false,
	false,
	false,
	'',
) );

echo "\n=== One waiting item, a closed line (1.123.145) ===\n";
$waited = static function ( $since ) { return method_exists( 'WPCPM_Dashboard_Card', 'waited' ) ? WPCPM_Dashboard_Card::waited( $since ) : '(not built)'; };
$line   = static function ( array $item, $body = '<p>Inside</p>' ) {
	if ( ! method_exists( 'WPCPM_Dashboard_Card', 'waiting_item' ) ) { return '(not built)'; }
	ob_start();
	WPCPM_Dashboard_Card::waiting_item( $item, static function () use ( $body ) { echo $body; } );
	return (string) ob_get_clean();
};
$now = time();
ck( 'how long, in whole days: today in words, one day, many with their separator, nothing for a time not known, and a time still ahead as today', array( $waited( $now - 60 ), $waited( $now - DAY_IN_SECONDS - 60 ), $waited( $now - 1200 * DAY_IN_SECONDS - 60 ), $waited( 0 ), $waited( $now + 60 ) ), array( 'Waiting since today', '1 day waiting', '1,200 days waiting', '', 'Waiting since today' ) );
$nine = array( 'name' => 'Example <b>& Co</b>', 'since' => $now - 9 * DAY_IN_SECONDS - 60, 'state' => 'New' );
ck( 'the line: the name escaped, how long it waits under it, its state as a tag at the end, closed, and what is inside', $line( $nine ),
	'<details class="wpcpm-ui-fold wpcpm-ui-fold--inner"><summary class="wpcpm-ui-fold__head"><span class="wpcpm-ui-fold__lead"><span class="wpcpm-ui-fold__title">Example &lt;b&gt;&amp; Co&lt;/b&gt;</span><span class="wpcpm-ui-fold__second">9 days waiting</span></span><span class="wpcpm-ui-fold__end">' . WPCPM_UI::tag( 'New', '' ) . '</span><span class="wpcpm-ui-fold__chev" aria-hidden="true">' . WPCPM_Icons::ui( 'chevron', 20 ) . '</span></summary><div class="wpcpm-ui-fold__body"><p>Inside</p></div></details>' );
$full = $line( array( 'mark' => ' <span class="t">Test</span>', 'kind' => 'A mentor is <wanted>', 'state' => 'Overdue', 'tone' => 'red', 'open' => true ) + $nine );
ck( 'a card may add a mark after the name, what is asked before the waiting, and the tag\'s color, and ask for it open', array(
	false !== strpos( $full, 'Co&lt;/b&gt; <span class="t">Test</span></span>' ),
	false !== strpos( $full, '<span class="wpcpm-ui-fold__second">A mentor is &lt;wanted&gt; · 9 days waiting</span>' ),
	false !== strpos( $full, WPCPM_UI::tag( 'Overdue', 'red' ) ),
	0 === strpos( $full, '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner" open>' ),
), array( true, true, true, true ) );
$bare = $line( array( 'name' => 'Example', 'since' => 0 ) );
ck( 'with no state there is no tag, and with no known time no second line', array( strpos( $bare, 'wpcpm-ui-fold__end' ), strpos( $bare, 'wpcpm-ui-fold__second' ) ), array( false, false ) );
ck( 'a refused field or kept typing inside opens the line whatever the card asked', array( 1 === preg_match( '#^<details[^>]* open>#', $line( $nine, '<div class="wpcpm-ui-panel" data-wpcpm-panel data-wpcpm-open></div>' ) ), 1 === preg_match( '#^<details[^>]* open>#', $line( $nine, '<div class="wpcpm-ui-panel" data-wpcpm-panel></div>' ) ) ), array( true, false ) );

echo "\n=== Wiring and house rules ===\n";
$loader    = (string) file_get_contents( __DIR__ . '/../wpcredits-program-manager.php' );
$uninstall = (string) file_get_contents( __DIR__ . '/../uninstall.php' );
$at        = static function ( $src, $needle ) {
	$found = strpos( $src, $needle );
	return false === $found ? -1 : $found;
};
$shell      = "require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboard-card.php';";
$shell_un   = "require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-dashboard-card.php';";
$first_card = array(
	$at( $loader, "includes/modules/class-wpcpm-sponsor-tier-card.php'" ),
	$at( $loader, "includes/modules/class-wpcpm-administrators-cards.php'" ),
);
// Among the plugin's shared classes, after the form stash, the last of them, and so before every
// module, the two whose cards are drawn in it among them.
ck( 'the plugin loads the class among its shared classes, before either page\'s cards, and uninstall.php loads it too',
	array(
		false !== strpos( $loader, "require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-form-stash.php';\n" . $shell . "\n" ),
		$at( $loader, $shell ) >= 0 && $at( $loader, $shell ) < min( $first_card ) && min( $first_card ) >= 0,
		false !== strpos( $uninstall, "require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-form-stash.php';\n" . $shell_un . "\n" ),
		strpos( $loader . $uninstall, 'class-wpcpm-sponsor-card.php' ),
	),
	array( true, true, true, false )
);
ck( 'and the class is no longer one module\'s: its old file is gone', is_file( __DIR__ . '/../includes/modules/class-wpcpm-sponsor-card.php' ), false );
$class_file = __DIR__ . '/../includes/class-wpcpm-dashboard-card.php';
$class_src  = is_file( $class_file ) ? (string) file_get_contents( $class_file ) : '';
ck( 'no em or en dash in the class, the opener or this suite', array( '' !== $class_src, preg_match( '/\x{2013}|\x{2014}/u', $class_src . $opener . (string) file_get_contents( __FILE__ ) ) ), array( true, 0 ) );

printf( "\n%s (%d checks)\n", $fail ? "$fail FAILED" : 'ALL PASS', (int) $checks );
exit( $fail ? 1 : 0 );
