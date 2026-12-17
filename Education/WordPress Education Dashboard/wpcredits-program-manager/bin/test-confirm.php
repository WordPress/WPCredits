<?php
/**
 * The question a press asks before it acts, asked by the server when the script did not (Scan release 2).
 *
 * `WPCPM_Request::ask_first()` lets a request through when it posts the mark forms.js adds on a yes, and
 * otherwise draws the question on a page of its own: the question, one button that posts the first
 * request again with the mark, and a link back. These checks read that page, that the first request's
 * nonce is checked before it is drawn, and that the script adds the field this class reads.
 *
 * Run from the plugin root:  php bin/test-confirm.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );

function __( $text, $domain = null ) {
	return $text;
}
function esc_html__( $text, $domain = null ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}
// As core's: an existing character reference is left alone (`_wp_specialchars()` does not encode twice).
function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8', false );
}
function esc_attr( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8', false );
}
function esc_url( $url ) {
	return htmlspecialchars( (string) $url, ENT_QUOTES );
}
function sanitize_key( $key ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}
function sanitize_text_field( $text ) {
	return trim( (string) $text );
}
function wp_unslash( $value ) {
	return is_array( $value ) ? array_map( 'wp_unslash', $value ) : stripslashes( (string) $value );
}
function admin_url( $path = '' ) {
	return 'https://admin.example.test/wp-admin/' . $path;
}
function wp_get_referer() {
	return $GLOBALS['referer'];
}
function wp_verify_nonce( $nonce, $action = -1 ) {
	return 'nonce-' . $action === (string) $nonce ? 1 : false;
}
function wp_nonce_ays( $action ) {
	throw new Exception( 'ays: ' . $action );
}
function wp_die( $message = '', $title = '', $args = array() ) {
	$GLOBALS['died'] = array( 'message' => $message, 'title' => $title, 'args' => $args );
	throw new Exception( 'wp_die' );
}

require_once dirname( __DIR__ ) . '/includes/class-wpcpm-request.php';

$fail = 0;
function ck( $l, $a, $e ) {
	global $fail; $ok = $a === $e; if ( ! $ok ) { $fail++; }
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $l . "\n";
	if ( ! $ok ) { echo '       exp: ' . var_export( $e, true ) . '  got: ' . var_export( $a, true ) . "\n"; }
}

/** Run ask_first() over a posted request: 'through', 'asked' with the page, or 'ays' with its action. */
function press( array $post, array $args ) {
	$_POST             = $post;
	$GLOBALS['died']   = null;

	try {
		WPCPM_Request::ask_first( $args );
	} catch ( Exception $e ) {
		return 0 === strpos( $e->getMessage(), 'ays: ' ) ? array( 'ays', substr( $e->getMessage(), 5 ) ) : array( 'asked', $GLOBALS['died'] );
	}

	return array( 'through', null );
}

$GLOBALS['referer'] = 'https://admin.example.test/wp-admin/admin.php?page=wpcpm-sponsors&tab=queue';

$args = array(
	'question'     => 'Delete the application from Example Studio for good? This cannot be undone.',
	'button'       => 'Delete for good',
	'nonce_action' => 'wpcpm_sapp_purge_42',
);
$first = array(
	'action'           => 'wpcpm_sapp_purge',
	'wpcpm_app'        => '42',
	'_wpnonce'         => 'nonce-wpcpm_sapp_purge_42',
	'_wp_http_referer' => '/wp-admin/admin.php?page=wpcpm-sponsors',
	'wpcpm_note'       => "Line one\nAda\\'s \"note\" <b>",
	'wpcpm_ids'        => array( '7', '9' ),
	'wpcpm_map'        => array( 'a' => 'x' ),
);

ck( 'the field forms.js adds and this class reads is one name', WPCPM_Request::CONFIRMED, 'wpcpm_confirmed' );

$through = press( array_merge( $first, array( WPCPM_Request::CONFIRMED => '1' ) ), $args );
ck( 'with the mark posted the handler goes on, and nothing is drawn', $through, array( 'through', null ) );

ck( 'a mark of any other value is no yes', press( array_merge( $first, array( WPCPM_Request::CONFIRMED => 'yes' ) ), $args )[0], 'asked' );

$asked = press( $first, $args );
ck( 'without it the question is drawn on a page of its own, and the handler stops there', $asked[0], 'asked' );
ck( 'as a page that answers 200, with no back link of WordPress\'s own', $asked[1]['args'], array( 'response' => 200, 'back_link' => false ) );
ck( 'its title says what the page is for', $asked[1]['title'], 'Check before you go on' );

$page = (string) $asked[1]['message'];
ck( 'the page asks the question in its words, escaped', false !== strpos( $page, '<h1>Check before you go on</h1><p>Delete the application from Example Studio for good? This cannot be undone.</p>' ), true );
ck( 'one button names the act', 1 === substr_count( $page, '<button' ) && false !== strpos( $page, '<button type="submit" class="button button-primary">Delete for good</button>' ), true );
ck( 'and posts to admin-post.php', false !== strpos( $page, '<form method="post" action="https://admin.example.test/wp-admin/admin-post.php">' ), true );
ck( 'every field of the first request is posted again, its nonce and its referer field included', array(
	false !== strpos( $page, '<input type="hidden" name="action" value="wpcpm_sapp_purge" />' ),
	false !== strpos( $page, '<input type="hidden" name="wpcpm_app" value="42" />' ),
	false !== strpos( $page, '<input type="hidden" name="_wpnonce" value="nonce-wpcpm_sapp_purge_42" />' ),
	false !== strpos( $page, '<input type="hidden" name="_wp_http_referer" value="/wp-admin/admin.php?page=wpcpm-sponsors" />' ),
), array( true, true, true, true ) );
ck( 'a typed note comes back as it was typed, unslashed once and escaped, its line break kept', false !== strpos( $page, '<input type="hidden" name="wpcpm_note" value="Line one' . "\n" . 'Ada&#039;s &quot;note&quot; &lt;b&gt;" />' ), true );
ck( 'a list and a map come back under their names with their keys', array(
	false !== strpos( $page, 'name="wpcpm_ids[0]" value="7"' ),
	false !== strpos( $page, 'name="wpcpm_ids[1]" value="9"' ),
	false !== strpos( $page, 'name="wpcpm_map[a]" value="x"' ),
), array( true, true, true ) );
ck( 'with the mark, once', 1 === substr_count( $page, 'name="wpcpm_confirmed"' ) && false !== strpos( $page, '<input type="hidden" name="wpcpm_confirmed" value="1" />' ), true );
ck( 'and a link back to the page the press came from, which changes nothing', false !== strpos( $page, '<a href="https://admin.example.test/wp-admin/admin.php?page=wpcpm-sponsors&amp;tab=queue">Go back without changing anything</a>' ), true );

// A press from a link (fix round, F2): the action, the key and the nonce travel in the address alone, and the first
// nonce is read as the handlers' check_admin_referer() reads it, the form's first, then the address's.
$_GET  = array( 'action' => 'wpcpm_sponsor_provision', 'wpcpm_sponsor' => 'recSPONSOR0000001', '_wpnonce' => 'nonce-wpcpm_sapp_purge_42' );
$link  = press( array(), $args );
$_GET  = array();
ck( 'a press from a link has its address\'s fields posted again, its nonce among them, with nothing posted', array(
	$link[0],
	false !== strpos( (string) ( is_array( $link[1] ) ? $link[1]['message'] : '' ), '<input type="hidden" name="action" value="wpcpm_sponsor_provision" />' ),
	false !== strpos( (string) ( is_array( $link[1] ) ? $link[1]['message'] : '' ), '<input type="hidden" name="wpcpm_sponsor" value="recSPONSOR0000001" />' ),
	false !== strpos( (string) ( is_array( $link[1] ) ? $link[1]['message'] : '' ), '<input type="hidden" name="_wpnonce" value="nonce-wpcpm_sapp_purge_42" />' ),
), array( 'asked', true, true, true ) );
$_GET       = array( 'action' => 'wpcpm_sponsor_provision', '_wpnonce' => 'nonce-something-else' );
$link_stale = press( array(), $args );
$_GET       = array();
ck( 'a link whose nonce fails is refused by WordPress\'s own screen, and no question is drawn', array( $link_stale, $GLOBALS['died'] ), array( array( 'ays', 'wpcpm_sapp_purge_42' ), null ) );
$_GET        = array( 'action' => 'wpcpm_sponsor_provision', '_wpnonce' => 'nonce-wpcpm_sapp_purge_42', WPCPM_Request::CONFIRMED => WPCPM_Request::CONFIRMED_VALUE );
$link_marked = press( array(), $args );
$_GET        = array();
ck( 'a link whose address carries the mark is still asked: the mark counts only when posted, and the page carries it once', array( $link_marked[0], substr_count( (string) ( is_array( $link_marked[1] ) ? $link_marked[1]['message'] : '' ), 'name="wpcpm_confirmed"' ) ), array( 'asked', 1 ) );

$stale = press( array_merge( $first, array( '_wpnonce' => 'nonce-something-else' ) ), $args );
ck( 'a first request whose nonce fails is refused by WordPress\'s own screen, and no question is drawn', array( $stale, $GLOBALS['died'] ), array( array( 'ays', 'wpcpm_sapp_purge_42' ), null ) );

$own_name = press( array( 'wpcpm_nonce' => 'nonce-wpcpm_card' ), array( 'question' => 'Q?', 'button' => 'Go', 'nonce_action' => 'wpcpm_card', 'nonce_name' => 'wpcpm_nonce' ) );
ck( 'a handler whose nonce has a field name of its own names it, and is asked', $own_name[0], 'asked' );

$given = press( $first, array_merge( $args, array( 'back' => 'https://dashboard.example.test/institution/?view=agreement', 'to' => 'https://dashboard.example.test/wp-admin/admin-post.php' ) ) );
ck( 'the link back and the form\'s address can be the handler\'s own', array(
	false !== strpos( (string) $given[1]['message'], 'action="https://dashboard.example.test/wp-admin/admin-post.php"' ),
	false !== strpos( (string) $given[1]['message'], 'href="https://dashboard.example.test/institution/?view=agreement"' ),
), array( true, true ) );

$GLOBALS['referer'] = false;
$no_referer = press( $first, $args );
ck( 'with no page to go back to, the link goes to the dashboard of wp-admin', false !== strpos( (string) $no_referer[1]['message'], 'href="https://admin.example.test/wp-admin/"' ), true );

$hostile = WPCPM_Request::question_page( array( 'question' => 'Delete <script>x</script>?', 'button' => '"Go"', 'back' => 'https://admin.example.test/"x' ), array( 'a"b' => 'c' ) );
ck( 'the question, the button, a field\'s name and the link are escaped', array(
	false !== strpos( $hostile, 'Delete &lt;script&gt;x&lt;/script&gt;?' ),
	false !== strpos( $hostile, '>&quot;Go&quot;</button>' ),
	false !== strpos( $hostile, 'name="a&quot;b"' ),
	false !== strpos( $hostile, 'href="https://admin.example.test/&quot;x"' ),
), array( true, true, true, true ) );

// The final review's fix pass (Scan release 2): typing that holds a character reference, the page sent once, and
// what a handler keeps before the question.
$typed_refs = 'R&amp;D said &lt;b&gt;no&lt;/b&gt; & "more"';
$refs       = press( array_merge( $first, array( 'wpcpm_note' => $typed_refs ) ), $args );
$found      = array();
preg_match( '/name="wpcpm_note" value="([^"]*)"/', (string) $refs[1]['message'], $found );
ck( 'a typed note that holds a character reference is printed with every ampersand written once more', isset( $found[1] ) ? $found[1] : '', 'R&amp;amp;D said &amp;lt;b&amp;gt;no&amp;lt;/b&amp;gt; &amp; &quot;more&quot;' );
ck( 'so what a browser posts back from the page is what was first posted', html_entity_decode( isset( $found[1] ) ? $found[1] : '', ENT_QUOTES | ENT_HTML5, 'UTF-8' ), $typed_refs );

ck( 'the page\'s own form is sent once: a script after it stops a second press while the first is on its way, and lets the form go again when the page comes back', array(
	substr_count( $page, '</form><script>' ),
	false !== strpos( $page, "f.setAttribute( 'data-wpcpm-sent', '1' )" ),
	false !== strpos( $page, "e.preventDefault()" ),
	false !== strpos( $page, "'pageshow'" ),
), array( 1, true, true, true ) );

$kept      = array();
$keep_args = array_merge(
	$args,
	array(
		'keep' => function () use ( &$kept ) {
			$kept[] = 'kept';
		},
	)
);
$GLOBALS['referer'] = 'https://admin.example.test/wp-admin/admin.php?page=wpcpm-sponsors&tab=queue';
press( $first, $keep_args );
ck( 'what the handler asks to keep is kept before the page is drawn, once', $kept, array( 'kept' ) );
$kept = array();
press( array_merge( $first, array( WPCPM_Request::CONFIRMED => '1' ) ), $keep_args );
press( array_merge( $first, array( '_wpnonce' => 'nonce-something-else' ) ), $keep_args );
ck( 'and not when the press goes through, nor when its nonce fails', $kept, array() );

$script = (string) file_get_contents( dirname( __DIR__ ) . '/assets/js/forms.js' );
ck( 'assets/js/forms.js adds the same field this class reads', 1 === preg_match( "/var CONFIRMED_FIELD = '" . preg_quote( WPCPM_Request::CONFIRMED, '/' ) . "';/", $script ), true );

echo $fail ? "\n$fail FAILED\n" : "\nALL PASS\n";
exit( $fail ? 1 : 0 );
