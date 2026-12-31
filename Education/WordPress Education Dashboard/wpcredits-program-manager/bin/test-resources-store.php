<?php
/**
 * The store of Tools and resources (1.123.149): the rows Administrators add and the built-in rows they hide.
 *
 *   php bin/test-resources-store.php
 *
 * What is pinned here and why:
 *
 * - an address is a page of this site or an https address, and each refused kind has a reason of its own;
 * - a row is stored whole or not at all, its words cleaned and within their lengths;
 * - a save reads the option again under the lock, so what another Administrator saved a moment before is kept, and an edit
 *   of a row somebody changed meanwhile changes nothing;
 * - an option that cannot be read, or holds half a row, answers what can be read and never an error.
 *
 * @package WPCreditsProgramManager
 */

// phpcs:disable -- A test harness: stand-ins for WordPress and the lock, defined in this file.

define( 'ABSPATH', __DIR__ . '/' );

$fails = 0;
$total = 0;

function ck( $label, $got, $want ) {
	global $fails, $total;
	++$total;

	if ( $got === $want ) {
		echo "ok   $label\n";

		return;
	}

	++$fails;
	echo "FAIL $label\n       exp: " . var_export( $want, true ) . "\n       got: " . var_export( $got, true ) . "\n";
}

$GLOBALS['opts']  = array();
$GLOBALS['cache'] = array();
$GLOBALS['uid']   = 6;

/** As core reads one: this request's cache first, then the table, whose value the cache then holds. */
function get_option( $name, $fallback = false ) {
	if ( isset( $GLOBALS['cache']['options'][ $name ] ) ) {
		return $GLOBALS['cache']['options'][ $name ];
	}

	if ( isset( $GLOBALS['cache']['options']['notoptions'][ $name ] ) || ! array_key_exists( $name, $GLOBALS['opts'] ) ) {
		$GLOBALS['cache']['options']['notoptions'][ $name ] = true;

		return $fallback;
	}

	return $GLOBALS['cache']['options'][ $name ] = $GLOBALS['opts'][ $name ];
}

/** As core writes one: false for the value it already reads, and false when the database refuses the write. */
function update_option( $name, $value, $autoload = null ) {
	if ( ! empty( $GLOBALS['write_fails'] ) || get_option( $name ) === $value ) {
		return false;
	}

	unset( $GLOBALS['cache']['options']['notoptions'][ $name ] );
	$GLOBALS['cache']['options'][ $name ] = $GLOBALS['opts'][ $name ] = $value;
	$GLOBALS['autoload'][]                = $autoload;

	return true;
}

function wp_cache_get( $key, $group = '' ) { return $GLOBALS['cache'][ $group ][ $key ] ?? false; }
function wp_cache_set( $key, $value, $group = '' ) { $GLOBALS['cache'][ $group ][ $key ] = $value; return true; }
function wp_cache_delete( $key, $group = '' ) { unset( $GLOBALS['cache'][ $group ][ $key ] ); return true; }
function get_current_user_id() { return $GLOBALS['uid']; }
function wp_json_encode( $value ) { return json_encode( $value ); }
function sanitize_text_field( $text ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $text ) ) ); }
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
function home_url( $path = '' ) { return $GLOBALS['home'] . '/' . ltrim( (string) $path, '/' ); }
function esc_url_raw( $url, $protocols = null ) { return preg_replace( '/[^a-z0-9-~+_.?#=!&;,\/:%@$|*\'()\[\]\x80-\xff]/i', '', (string) $url ); }

/** The lock: refused while a check holds it; what another request saved just before it was taken is played in `on_take`. */
class WPCPM_Lock {
	public static function take( $name, $ttl ) {
		$GLOBALS['taken'][] = $name;

		if ( ! empty( $GLOBALS['held'] ) ) {
			return '';
		}

		if ( isset( $GLOBALS['on_take'] ) ) {
			$planted            = $GLOBALS['on_take'];
			$GLOBALS['on_take'] = null;
			$planted();
		}

		return 'token';
	}

	public static function release( $name, $token ) {
		$GLOBALS['released'][] = $name . ':' . $token;

		return true;
	}
}

require dirname( __DIR__ ) . '/includes/class-wpcpm-resources-store.php';

$GLOBALS['home'] = 'https://example.org';

/** An empty store, nothing cached, the lock free. */
function clear( $value = null ) {
	$GLOBALS['opts']        = null === $value ? array() : array( WPCPM_Resources_Store::OPTION => $value );
	$GLOBALS['cache']       = array();
	$GLOBALS['autoload']    = array();
	$GLOBALS['taken']       = array();
	$GLOBALS['released']    = array();
	$GLOBALS['held']        = false;
	$GLOBALS['on_take']     = null;
	$GLOBALS['write_fails'] = false;
}

/** A row as a form sends it. */
function typed( array $change = array() ) {
	return $change + array(
		'name'  => 'Design handbook',
		'about' => 'How the Design team works.',
		'url'   => 'https://make.wordpress.org/design/handbook/',
		'group' => 'guides',
		'roles' => array( 'student', 'mentor' ),
	);
}

/** Another Administrator's request: it reads and writes the table with a cache of its own, and leaves this one's as it was. */
function elsewhere( callable $work ) {
	$cache            = $GLOBALS['cache'];
	$GLOBALS['cache'] = array();
	$work();
	$GLOBALS['cache'] = $cache;
}

function names( $rows = null ) {
	return array_values( array_column( null === $rows ? WPCPM_Resources_Store::rows() : $rows, 'name' ) );
}

echo "=== An address: a page of this site or https, and why not ===\n";
$why = static function ( $url ) {
	return WPCPM_Resources_Store::address( $url )['why'];
};

foreach ( array(
	'https://make.wordpress.org/design/handbook/',
	'https://example.org/faq/',
	'https://example.org:8443/page/?a=b&c=d#part',
	'https://learn.wordpress.org/course/%F0%9F%8E%93/',
	'https://notairtable.com/airtable.com/',
	'https://example.org/how-to-use-wp-admin/',
	'HTTPS://Example.org/Page/',
	'https://example.net/search?tag[]=design',
) as $url ) {
	ck( 'taken: ' . $url, array( $why( $url ), WPCPM_Resources_Store::address( $url )['url'] ), array( '', $url ) );
}

ck( 'a path is a page of this site, kept as its whole address', WPCPM_Resources_Store::address( ' /faq/?a=b#c ' ), array( 'url' => 'https://example.org/faq/?a=b#c', 'why' => '' ) );

foreach ( array(
	''                                              => 'empty',
	'   '                                           => 'empty',
	'http://example.net/page/'                      => 'http',
	'HTTP://example.net/page/'                      => 'http',
	'http://example.org/faq/'                       => 'http',
	'make.wordpress.org/design/'                    => 'not-address',
	'faq'                                           => 'not-address',
	'//example.net/page/'                           => 'not-address',
	'javascript:alert(1)'                           => 'not-address',
	'data:text/html,hello'                          => 'not-address',
	'mailto:person@example.org'                     => 'not-address',
	'ftp://example.net/file'                        => 'not-address',
	'https://'                                      => 'not-address',
	'https:///page/'                                => 'not-address',
	'https:example.net'                             => 'not-address',
	'https://localhost/page/'                       => 'not-address',
	'https://example.net/two words/'                => 'not-address',
	"https://example.net/two\nlines/"               => 'not-address',
	'https://example.net\\@airtable.com/'           => 'not-address',
	'https://exa<b>mple.net/'                       => 'not-address',
	'https://name:secret@example.net/'              => 'sign-in',
	'https://name@example.net/'                     => 'sign-in',
	'https://@example.net/'                         => 'sign-in',
	'https://example.org/wp-admin/'                 => 'admin',
	'https://example.org/wp-admin'                  => 'admin',
	'https://example.org/WP-Admin/options.php'      => 'admin',
	'https://example.org/wp%2Dadmin/'               => 'admin',
	'https://example.org//wp-admin/edit.php?a=b'    => 'admin',
	'https://example.net/site/wp-admin/'            => 'admin',
	'/wp-admin/users.php'                           => 'admin',
	'https://example.org/wp-login.php'              => 'admin',
	'https://airtable.com/app123/tbl456'            => 'airtable',
	'https://www.airtable.com/'                     => 'airtable',
	'https://AirTable.com/shr1'                     => 'airtable',
	'https://airtable.com./shr1'                    => 'airtable',
	'https://a.b.airtable.com/embed/'               => 'airtable',
	'http://airtable.com/shr1'                      => 'airtable',
	'https://name:secret' . '@airtable.com/'        => 'sign-in',
	'https://example.net/' . str_repeat( 'a', 2048 ) => 'long',
) as $url => $reason ) {
	ck( "refused as '$reason': " . substr( str_replace( "\n", '\n', $url ), 0, 60 ), WPCPM_Resources_Store::address( $url ), array( 'url' => '', 'why' => $reason ) );
}

ck( 'an address is checked as WordPress writes it in a link: a character that is dropped there hides nothing', array( $why( 'https://example.org/wp-{admin/' ), WPCPM_Resources_Store::address( 'https://example.net/a{b/' )['url'] ), array( 'admin', 'https://example.net/ab/' ) );

$GLOBALS['home'] = 'http://localhost:8900';
ck( 'on a site that is itself http, a copy on one computer, its own pages are taken and any other http address is not', array( $why( 'http://localhost:8900/faq/' ), $why( '/faq/' ), $why( 'http://example.net/' ), $why( 'http://localhost:8900/wp-admin/' ) ), array( '', '', 'http', 'admin' ) );
$GLOBALS['home'] = 'https://example.org';

echo "\n=== A row as it is typed ===\n";
clear();
ck( 'words are cleaned, the roles are the five in their order, and nothing else of what is sent is kept', WPCPM_Resources_Store::clean( typed( array( 'name' => "  Design <b>handbook</b>\n", 'about' => " How  it\tworks. ", 'roles' => array( 'mentor', 'student', 'mentor', 'manager' ), 'shown' => false, 'by' => 1 ) ) ), array( 'name' => 'Design handbook', 'about' => 'How it works.', 'url' => 'https://make.wordpress.org/design/handbook/', 'group' => 'guides', 'roles' => array( 'student', 'mentor' ) ) );
ck( 'what is no word at all is an empty one', WPCPM_Resources_Store::clean( array( 'name' => array( 'x' ), 'roles' => 'student', 'group' => null ) ), array( 'name' => '', 'about' => '', 'url' => '', 'group' => '', 'roles' => array() ) );
ck( 'a whole row has no problem', WPCPM_Resources_Store::problems( WPCPM_Resources_Store::clean( typed() ) ), array() );
ck( 'an empty form says what each field misses', WPCPM_Resources_Store::problems( WPCPM_Resources_Store::clean( array() ) ), array( 'name' => 'empty', 'about' => 'empty', 'url' => 'empty', 'group' => 'empty', 'roles' => 'empty' ) );
ck( '80 letters of a name and 160 of a sentence are taken, whatever the alphabet', WPCPM_Resources_Store::problems( WPCPM_Resources_Store::clean( typed( array( 'name' => str_repeat( 'ż', 80 ), 'about' => str_repeat( '日', 160 ) ) ) ) ), array() );
ck( 'one more of each is not', WPCPM_Resources_Store::problems( WPCPM_Resources_Store::clean( typed( array( 'name' => str_repeat( 'ż', 81 ), 'about' => str_repeat( '日', 161 ) ) ) ) ), array( 'name' => 'long', 'about' => 'long' ) );
ck( 'a group the page does not have is none', WPCPM_Resources_Store::problems( WPCPM_Resources_Store::clean( typed( array( 'group' => 'offers' ) ) ) ), array( 'group' => 'empty' ) );

echo "\n=== Adding, changing and removing ===\n";
clear();
ck( 'nothing stored: no row, nothing hidden, no error', array( WPCPM_Resources_Store::rows(), WPCPM_Resources_Store::hidden() ), array( array(), array() ) );
ck( 'a row is added', WPCPM_Resources_Store::save( '', typed() ), 'saved' );
$id  = (string) key( WPCPM_Resources_Store::rows() );
$one = $GLOBALS['opts'][ WPCPM_Resources_Store::OPTION ];
ck( 'its name starts with "row-", so it is never a built-in row\'s', 1 === preg_match( '/^row-[0-9a-f]{8}\z/', $id ), true );
ck( 'the option holds what is hidden, the rows, who saved and when, and is not loaded with every page', array( array_keys( $one ), $one['rows'], $one['by'], abs( time() - $one['at'] ) < 5, $GLOBALS['autoload'] ), array( array( 'hidden', 'rows', 'by', 'at' ), array( $id => typed() + array( 'shown' => true ) ), 6, true, array( false ) ) );
ck( 'the lock was taken once and let go', array( $GLOBALS['taken'], $GLOBALS['released'] ), array( array( WPCPM_Resources_Store::LOCK ), array( WPCPM_Resources_Store::LOCK . ':token' ) ) );

clear();
ck( 'a row with a problem is not stored, and the lock is never asked', array( WPCPM_Resources_Store::save( '', typed( array( 'url' => 'http://example.net/' ) ) ), $GLOBALS['opts'], $GLOBALS['taken'] ), array( 'refused', array(), array() ) );

foreach ( array( 'First example', 'Second example', 'Third example' ) as $name ) {
	WPCPM_Resources_Store::save( '', typed( array( 'name' => $name ) ) );
}

list( $a, $b, $c ) = array_keys( WPCPM_Resources_Store::rows() );
$mark              = WPCPM_Resources_Store::mark( $b );
ck( 'rows stand in the order they were added', names(), array( 'First example', 'Second example', 'Third example' ) );
ck( 'a row is changed in its place, and only it', array( WPCPM_Resources_Store::save( $b, typed( array( 'name' => 'Second example, new' ) ), $mark ), names() ), array( 'saved', array( 'First example', 'Second example, new', 'Third example' ) ) );
ck( 'the same form sent again from the page as it was changes nothing: the row is not as it was read', array( WPCPM_Resources_Store::save( $b, typed( array( 'name' => 'Second example, old page' ) ), $mark ), names()[1] ), array( 'changed', 'Second example, new' ) );
ck( 'the same row saved with nothing changed is saved, and writes nothing', array( ( static function () use ( $b ) { $writes = count( $GLOBALS['autoload'] ); return array( WPCPM_Resources_Store::save( $b, typed( array( 'name' => 'Second example, new' ) ), WPCPM_Resources_Store::mark( $b ) ), count( $GLOBALS['autoload'] ) - $writes ); } )() ), array( array( 'saved', 0 ) ) );
ck( 'a row is hidden and shown again', array( WPCPM_Resources_Store::show( $b, false ), WPCPM_Resources_Store::rows()[ $b ]['shown'], WPCPM_Resources_Store::show( $b, true ), WPCPM_Resources_Store::rows()[ $b ]['shown'] ), array( 'saved', false, 'saved', true ) );
WPCPM_Resources_Store::show( $b, false );
WPCPM_Resources_Store::save( $b, typed( array( 'name' => 'Second example' ) ), WPCPM_Resources_Store::mark( $b ) );
ck( 'changing a hidden row does not show it', WPCPM_Resources_Store::rows()[ $b ]['shown'], false );
ck( 'the rows of a role are those shown to it', array( names( WPCPM_Resources_Store::rows_for( array( 'student' ) ) ), names( WPCPM_Resources_Store::rows_for( array( 'sponsor' ) ) ), names( WPCPM_Resources_Store::rows_for( array( 'sponsor', 'mentor' ) ) ) ), array( array( 'First example', 'Third example' ), array(), array( 'First example', 'Third example' ) ) );
ck( 'a row is removed', array( WPCPM_Resources_Store::remove( $b ), names() ), array( 'saved', array( 'First example', 'Third example' ) ) );
ck( 'a row that is gone cannot be changed, hidden, moved or removed', array( WPCPM_Resources_Store::save( $b, typed(), 'x' ), WPCPM_Resources_Store::show( $b, false ), WPCPM_Resources_Store::move( $b, $a, 'before' ), WPCPM_Resources_Store::remove( $b ), names() ), array( 'gone', 'gone', 'gone', 'gone', array( 'First example', 'Third example' ) ) );

echo "\n=== Moving ===\n";
clear();
foreach ( array( 'First example', 'Second example', 'Third example', 'Fourth example' ) as $name ) {
	WPCPM_Resources_Store::save( '', typed( array( 'name' => $name ) ) );
}
list( $a, $b, $c, $d ) = array_keys( WPCPM_Resources_Store::rows() );
ck( 'a row goes before another', array( WPCPM_Resources_Store::move( $c, $b, 'before' ), names() ), array( 'saved', array( 'First example', 'Third example', 'Second example', 'Fourth example' ) ) );
ck( 'or after it, past what stands between them', array( WPCPM_Resources_Store::move( $a, $b, 'after' ), names() ), array( 'saved', array( 'Third example', 'Second example', 'First example', 'Fourth example' ) ) );
ck( 'next to a row that is gone it stays', array( WPCPM_Resources_Store::move( $a, 'row-00000000', 'after' ), names() ), array( 'gone', array( 'Third example', 'Second example', 'First example', 'Fourth example' ) ) );
ck( 'next to itself it stays', array( WPCPM_Resources_Store::move( $a, $a, 'after' ), names()[2] ), array( 'saved', 'First example' ) );

echo "\n=== Built-in rows ===\n";
clear();
ck( 'a built-in row is hidden, once, and shown again', array( WPCPM_Resources_Store::show( 'faq', false ), WPCPM_Resources_Store::show( 'faq', false ), WPCPM_Resources_Store::hidden(), WPCPM_Resources_Store::show( 'faq', true ), WPCPM_Resources_Store::hidden() ), array( 'saved', 'saved', array( 'faq' ), 'saved', array() ) );
ck( 'a name no built-in row has is not kept', array( WPCPM_Resources_Store::show( 'offers', false ), WPCPM_Resources_Store::hidden() ), array( 'gone', array() ) );
ck( 'every built-in row can be hidden', array_unique( array_map( static function ( $id ) { return WPCPM_Resources_Store::show( $id, false ); }, WPCPM_Resources_Store::BUILT_IN ) ), array( 'saved' ) );

echo "\n=== Two saves at once ===\n";
clear();
WPCPM_Resources_Store::save( '', typed( array( 'name' => 'Mine, before' ) ) );
$mine = (string) key( WPCPM_Resources_Store::rows() );
$GLOBALS['on_take'] = static function () {
	elsewhere( static function () {
		WPCPM_Resources_Store::save( '', typed( array( 'name' => 'Theirs' ) ) );
		WPCPM_Resources_Store::show( 'handbook', false );
	} );
};
ck( 'what somebody else saved between this request\'s read and its write is kept, both ways', array( WPCPM_Resources_Store::save( '', typed( array( 'name' => 'Mine' ) ) ), names(), WPCPM_Resources_Store::hidden() ), array( 'saved', array( 'Mine, before', 'Theirs', 'Mine' ), array( 'handbook' ) ) );

clear();
WPCPM_Resources_Store::rows();
$GLOBALS['on_take'] = static function () {
	elsewhere( static function () {
		WPCPM_Resources_Store::save( '', typed( array( 'name' => 'Theirs' ) ) );
	} );
};
ck( 'the first row of all too, which this request remembers as not being there', array( WPCPM_Resources_Store::save( '', typed( array( 'name' => 'Mine' ) ) ), names() ), array( 'saved', array( 'Theirs', 'Mine' ) ) );

clear();
WPCPM_Resources_Store::save( '', typed( array( 'name' => 'Mine' ) ) );
$mine               = (string) key( WPCPM_Resources_Store::rows() );
$mark               = WPCPM_Resources_Store::mark( $mine );
$GLOBALS['on_take'] = static function () use ( $mine, $mark ) {
	elsewhere( static function () use ( $mine, $mark ) {
		WPCPM_Resources_Store::save( $mine, typed( array( 'name' => 'Theirs' ) ), $mark );
	} );
};
ck( 'the same row changed by two at once: the second is told, and the first one\'s words stay', array( WPCPM_Resources_Store::save( $mine, typed( array( 'name' => 'Mine again' ) ), $mark ), names() ), array( 'changed', array( 'Theirs' ) ) );

clear();
$GLOBALS['held'] = true;
ck( 'while another save holds the lock, this one is told, and nothing is written or let go', array( WPCPM_Resources_Store::save( '', typed() ), WPCPM_Resources_Store::show( 'faq', false ), $GLOBALS['opts'], $GLOBALS['released'] ), array( 'busy', 'busy', array(), array() ) );

clear();
$GLOBALS['write_fails'] = true;
ck( 'a write the database refuses is said, and the lock is let go', array( WPCPM_Resources_Store::save( '', typed() ), names(), count( $GLOBALS['released'] ) ), array( 'not-saved', array(), 1 ) );

echo "\n=== An option that cannot be read ===\n";
$whole = typed() + array( 'shown' => true );

foreach ( array(
	'a word'                      => 'broken',
	'a number'                    => 7,
	'false'                       => false,
	'an empty list'               => array(),
	'an object'                   => (object) array( 'rows' => array( 'row-0000000a' => $whole ) ),
	'words in place of its lists' => array( 'hidden' => 'faq', 'rows' => 'x', 'by' => array(), 'at' => null ),
) as $what => $value ) {
	clear( $value );
	ck( $what . ': no row, nothing hidden, no error', array( WPCPM_Resources_Store::rows(), WPCPM_Resources_Store::hidden(), WPCPM_Resources_Store::rows_for( array( 'student' ) ) ), array( array(), array(), array() ) );
	ck( $what . ': the next save stands', array( WPCPM_Resources_Store::save( '', typed() ), names() ), array( 'saved', array( 'Design handbook' ) ) );
}

clear(
	array(
		'hidden' => array( 'faq', 'faq', 'offers', array( 'x' ), 3 ),
		'rows'   => array(
			'row-0000000a' => $whole,
			'row-0000000b' => 'half',
			'row-0000000c' => array( 'name' => 'Half a row' ),
			'row-0000000d' => array( 'url' => 'javascript:alert(1)' ) + $whole,
			'row-0000000e' => array( 'roles' => array( 'manager' ) ) + $whole,
			'other'        => $whole,
			4              => $whole,
			'row-0000000f' => array_diff_key( $whole, array( 'shown' => 1 ) ),
		),
	)
);
ck( 'half a store: the whole rows and the names it knows are read, the rest is left out', array( array_keys( WPCPM_Resources_Store::rows() ), WPCPM_Resources_Store::hidden() ), array( array( 'row-0000000a', 'row-0000000f' ), array( 'faq' ) ) );
ck( 'a row that does not say whether it is shown is not', WPCPM_Resources_Store::rows()['row-0000000f']['shown'], false );

echo "\n=== The file ===\n";
$source = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-wpcpm-resources-store.php' );
$plugin = (string) file_get_contents( dirname( __DIR__ ) . '/wpcredits-program-manager.php' );
$gone   = (string) file_get_contents( dirname( __DIR__ ) . '/uninstall.php' );
ck( 'it has no words of its own: what a reason says is the screen\'s', preg_match_all( '/\b(?:__|_n|_x|esc_html__|esc_attr__)\s*\(/', $source ), 0 );
ck( 'the plugin loads it', substr_count( $plugin, "'includes/class-wpcpm-resources-store.php'" ), 1 );
ck( 'deleting the plugin deletes the option and the lock', array( substr_count( $gone, "'includes/class-wpcpm-resources-store.php'" ), substr_count( $gone, 'delete_option( WPCPM_Resources_Store::OPTION );' ), substr_count( $gone, 'delete_option( WPCPM_Resources_Store::LOCK );' ) ), array( 1, 1, 1 ) );
ck( 'no em or en dash', preg_match( '/[\x{2013}\x{2014}]/u', $source ), 0 );

echo "\n" . ( $fails ? "$fails FAILED ($total checks)" : "ALL PASS ($total checks)" ) . "\n";
exit( $fails ? 1 : 0 );
