<?php
/**
 * The pages of this site an answer names, as links: WPCPM_Answer_Links (includes/tools/class-wpcpm-answer-links.php).
 *
 * Run from the plugin root:  php bin/test-answer-links.php
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );

function __( $t ) { return $t; }
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8', false ); }
function esc_url( $u ) { return str_replace( array( '&', "'" ), array( '&#038;', '&#039;' ), (string) $u ); }
function esc_url_raw( $u ) { return preg_replace( '|[^a-z0-9-~+_.?#=!&;,/:%@$\|*\'()\[\]\x80-\xff]|i', '', (string) $u ); }
function home_url( $p = '' ) { return 'https://program.example.org' . $p; }
function wp_parse_url( $u, $part = -1 ) { return parse_url( $u, $part ); }
$GLOBALS['site']  = array( '/institution-application/' => array( 11, 'publish' ), '/student-interest/' => array( 12, 'publish' ), '/partners/' => array( 13, 'pending' ), '/administrator-dashboard/' => array( 14, 'publish' ) );
$GLOBALS['asked'] = 0;
function url_to_postid( $u ) { ++$GLOBALS['asked']; $path = rtrim( (string) parse_url( $u, PHP_URL_PATH ), '/' ) . '/'; return $GLOBALS['site'][ $path ][0] ?? 0; }
function get_post_status( $id ) { foreach ( $GLOBALS['site'] as $page ) { if ( $page[0] === $id ) { return $page[1]; } } return false; }

/** The forms and dashboards the class asks for their addresses. */
foreach ( array( 'WPCPM_Student_Interest_Form' => array( '/student-interest/', true ), 'WPCPM_Institution_Application' => array( '/institution-application/', true ), 'WPCPM_Mentor_Application_Form' => array( '/become-a-mentor/', false ), 'WPCPM_Sponsor_Application' => array( '/sponsor-application/', true ) ) as $class => $of ) {
	eval( "final class $class { public static function page_url() { return home_url( '{$of[0]}' ); } public static function is_open() { return " . ( $of[1] ? 'true' : 'false' ) . '; } }' );
}
final class WPCPM_Administrators_Dashboard { public static function page_url() { return home_url( '/administrator-dashboard/' ); } }

require WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-answer-links.php';

$failed = 0;
$passed = 0;
function ck( $name, $got, $want ) { global $failed, $passed; $ok = $got === $want; $ok ? ++$passed : ++$failed; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { echo '       want: ' . var_export( $want, true ) . "\n       got:  " . var_export( $got, true ) . "\n"; } }
function at( $path, $words ) { return '<a href="https://program.example.org' . $path . '" target="_blank" rel="noopener noreferrer">' . $words . '</a>'; }

$html = static function ( $text ) { return WPCPM_Answer_Links::html( $text ); };

ck( 'the path of a page of the site is a link to it, and what stands around it stays as it was', $html( 'Use the form at /institution-application/ [1, 2].' ), 'Use the form at ' . at( '/institution-application/', '/institution-application/' ) . ' [1, 2].' );
ck( 'each time it is named, and the full address too, without the full stop after it', $html( "Go to /institution-application/.\nOr https://program.example.org/student-interest/." ), 'Go to ' . at( '/institution-application/', '/institution-application/' ) . ".\nOr " . at( '/student-interest/', 'https://program.example.org/student-interest/' ) . '.' );
ck( 'a page named and its address after it in brackets is one link with the page\'s name', $html( 'Fill in the student interest form (/student-interest/).' ), 'Fill in the ' . at( '/student-interest/', 'student interest form' ) . '.' );
ck( 'another name before the brackets stays, and the address in them is the link', $html( 'el formulario (/student-interest/)' ), 'el formulario (' . at( '/student-interest/', '/student-interest/' ) . ')' );
ck( 'a page nobody can read, and a path that is no page, stay words', array( $html( 'See /partners/ and /no-such-page/.' ), $html( 'and/or, 24/7, n/a, 1/2' ) ), array( 'See /partners/ and /no-such-page/.', 'and/or, 24/7, n/a, 1/2' ) );
ck( 'WordPress.org and its sites are links; any other site stays words', array( $html( 'https://learn.wordpress.org/course/x/' ), $html( 'https://wordpress.org.example.net/ and http://wordpress.org/ and https://example.net/' ) ), array( '<a href="https://learn.wordpress.org/course/x/" target="_blank" rel="noopener noreferrer">https://learn.wordpress.org/course/x/</a>', 'https://wordpress.org.example.net/ and http://wordpress.org/ and https://example.net/' ) );
ck( 'a view of a dashboard is kept in its address; any other request stays words', array( $html( '/administrator-dashboard/?wpcpm_view=mentor-applications' ), $html( '/administrator-dashboard/?action=delete' ) ), array( at( '/administrator-dashboard/?wpcpm_view=mentor-applications', '/administrator-dashboard/?wpcpm_view=mentor-applications' ), '/administrator-dashboard/?action=delete' ) );
ck( 'a tag in the answer is shown as text', $html( '<b>/student-interest/</b> & "x"' ), '&lt;b&gt;' . at( '/student-interest/', '/student-interest/' ) . '&lt;/b&gt; &amp; &quot;x&quot;' );
ck( 'the script gets the answer in pieces, in order, its links among them, and nothing for an answer without one', array( WPCPM_Answer_Links::pieces( 'The student interest form (/student-interest/), then /institution-application/.' ), WPCPM_Answer_Links::pieces( 'See /partners/.' ) ), array( array(
	array( 'text' => 'The ', 'url' => '' ),
	array( 'text' => 'student interest form', 'url' => 'https://program.example.org/student-interest/' ),
	array( 'text' => ', then ', 'url' => '' ),
	array( 'text' => '/institution-application/', 'url' => 'https://program.example.org/institution-application/' ),
	array( 'text' => '.', 'url' => '' ),
), array() ) );
ck( 'an address that stays words keeps the path in it as words, when the same path is a link after it', $html( 'https://example.net/student-interest/ or /student-interest/' ), 'https://example.net/student-interest/ or ' . at( '/student-interest/', '/student-interest/' ) );
ck( 'an answer already drawn as markup gets its links too, in its text alone', WPCPM_Answer_Links::in_html( '<ul><li><strong>Go</strong> to /student-interest/ &amp; write</li></ul>' ), '<ul><li><strong>Go</strong> to ' . at( '/student-interest/', '/student-interest/' ) . ' &amp; write</li></ul>' );
// The review of 1.123.177: what a browser reads another way than PHP, and what a person would be led astray by.
ck( 'an address whose host a browser reads another way, or with a user in it, never leads to WordPress.org\'s place', array( $html( 'https://example.net\\' . '@wordpress.org/login' ), $html( 'https://example.net' . '@wordpress.org/login' ), WPCPM_Answer_Links::pieces( 'Administrator Dashboard (https://example.net\\' . '@wordpress.org/login)' ) ), array( 'https://example.net\\' . '@wordpress.org/login', 'https://example.net' . '@wordpress.org/login', array() ) );
ck( 'a sign that ends a phrase is not part of an address, in any script', array_map( static function ( $end ) use ( $html ) { return $html( 'https://wordpress.org/news/' . $end ); }, array( '”', '’', '»', '…', '।', '،', '؟' ) ), array_map( static function ( $end ) { return '<a href="https://wordpress.org/news/" target="_blank" rel="noopener noreferrer">https://wordpress.org/news/</a>' . $end; }, array( '”', '’', '»', '…', '।', '،', '؟' ) ) );
ck( 'a page\'s name covers its own address alone: over another one the address stays in sight, and is the link', array( $html( 'Student interest form (/institution-application/)' ), $html( 'Student interest form (https://wordpress.org/news/)' ), $html( 'Administrator Dashboard (/administrator-dashboard/?wpcpm_view=settings)' ) ), array( 'Student interest form (' . at( '/institution-application/', '/institution-application/' ) . ')', 'Student interest form (<a href="https://wordpress.org/news/" target="_blank" rel="noopener noreferrer">https://wordpress.org/news/</a>)', at( '/administrator-dashboard/?wpcpm_view=settings', 'Administrator Dashboard' ) ) );
ck( 'a part of a longer path is no link', $html( '/student-interest.html /student-interest/more_things/ /student-interest/caf%C3%A9 /student-interest//x' ), '/student-interest.html /student-interest/more_things/ /student-interest/caf%C3%A9 /student-interest//x' );
ck( 'a page is a link before a letter of another script, and before the next sentence when its address ends in a slash', array( $html( '/student-interest/を見て' ), $html( 'Open /student-interest/.Then write.' ), $html( '/student-interest.html' ) ), array( at( '/student-interest/', '/student-interest/' ) . 'を見て', 'Open ' . at( '/student-interest/', '/student-interest/' ) . '.Then write.', '/student-interest.html' ) );
$GLOBALS['asked'] = 0;
$many             = implode( ' ', array_map( static function ( $n ) { return '/made-up-' . $n . '/'; }, range( 1, 500 ) ) );
ck( 'an answer made of paths is looked up twenty times at most', array( $html( $many ), $GLOBALS['asked'] ), array( $many, 20 ) );
$GLOBALS['asked'] = 0;
WPCPM_Answer_Links::in_html( '<ul><li>' . implode( '</li><li>', array_map( static function ( $n ) { return '/listed-' . $n . '/'; }, range( 1, 300 ) ) ) . '</li></ul>' );
ck( 'and so is one drawn as markup, all its parts together', $GLOBALS['asked'], 20 );
$GLOBALS['asked'] = 0;
$html( '/student-interest/ /student-interest/ /student-interest/' );
ck( 'a page is looked up once a request', $GLOBALS['asked'], 0 );
ck( 'the model is given the open forms and the dashboards by name, with their addresses; a closed form and the sponsors\' form are not in the list', explode( "\n", WPCPM_Answer_Links::for_model() ), array(
	'Pages of this site, each with its address. When you send the reader to one of them, write its name and then its address in round brackets, exactly as here, and the site makes it a link. Give no other address of this site unless a passage holds it.',
	'Student interest form (/student-interest/)',
	'Institution application form (/institution-application/)',
	'Administrator Dashboard (/administrator-dashboard/)',
) );

echo "\n" . ( $passed + $failed ) . " checks, $failed failed\n";
exit( $failed > 0 ? 1 : 0 );
