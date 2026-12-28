<?php
/**
 * The translations the plugin ships, against the English they stand for (1.123.128).
 *
 * `bin/download-translations.php` puts them in `languages/`. A translation is text other people wrote,
 * printed on a student's and a mentor's page and in their emails, so every catalog is held here to what
 * it may hold: strings of the plugin's own template, the placeholders of the English (a lost `%s` is a
 * missing name, one too many stops the page), and no address, link or markup the English does not have.
 *
 * With no catalog in the folder every check passes: a language that falls under the mark is taken
 * out again, and the last one may go.
 *
 * Run from the plugin root:  php bin/test-language-files.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'WPCPM_DOWNLOAD_TRANSLATIONS_AS_LIBRARY', true );
require __DIR__ . '/download-translations.php';

$fail = 0;
function ck( $label, $got, $want ) {
	global $fail;
	if ( $got === $want ) {
		echo "  ok    $label\n";
		return;
	}
	++$fail;
	echo "  FAIL  $label\n        got:  " . var_export( $got, true ) . "\n        want: " . var_export( $want, true ) . "\n";
}

/**
 * The parts of a sentence a translation has to keep, sorted: placeholders, and tags by their name.
 *
 * @param string $text A sentence.
 * @return string[]
 */
function wpcpm_test_kept_parts( $text ) {
	preg_match_all( '/%%|%(?:\d+\$)?[-+0 ]*\d*(?:\.\d+)?[bcdeEfFgGosuxX]|\{[a-z_]+\}|<\/?[a-z][a-z0-9]*/i', $text, $found );
	sort( $found[0] );
	return $found[0];
}

/**
 * The web and email addresses in a sentence, without the full stop that ends it.
 *
 * @param string $text A sentence.
 * @return string[]
 */
function wpcpm_test_addresses( $text ) {
	preg_match_all( '#https?://[^\s"\'<>]+|[^\s@<>"]+@[^\s@<>"]+\.[a-z]{2,}#i', $text, $found );
	return array_map(
		static function ( $address ) {
			return rtrim( $address, '.,;:)' );
		},
		$found[0]
	);
}

echo "=== The checks themselves ===\n";

ck( 'a numbered placeholder is not the same as a plain one', wpcpm_test_kept_parts( 'a %1$s b' ) === wpcpm_test_kept_parts( 'a %s b' ), false );
ck( 'placeholders may change places', wpcpm_test_kept_parts( '%2$s of %1$d' ), wpcpm_test_kept_parts( '%1$d: %2$s' ) );
ck( 'a tag left open is seen', wpcpm_test_kept_parts( '<strong>a' ) === wpcpm_test_kept_parts( '<strong>a</strong>' ), false );
ck( 'an address keeps its own end, not the sentence\'s', wpcpm_test_addresses( 'See https://example.org/a/. Or b@example.org.' ), array( 'https://example.org/a/', 'b@example.org' ) );

echo "\n=== languages/ ===\n";

$dir      = dirname( __DIR__ ) . '/languages';
$template = wpcpm_translations_template( (string) file_get_contents( $dir . '/wpcredits-program-manager.pot' ) );
ck( 'the template is read', count( $template ) > 1000, true );

$odd     = array();
$broken  = array();
$foreign = array();
$parts   = array();
$links   = array();
$empty   = array();
$plurals = array();
$named   = array();
$known   = array( 'po-revision-date', 'mime-version', 'content-type', 'content-transfer-encoding', 'plural-forms', 'x-generator', 'language', 'project-id-version' );

foreach ( (array) glob( $dir . '/*' ) as $path ) {
	$name = basename( $path );
	if ( 'wpcredits-program-manager.pot' === $name ) {
		continue;
	}
	// A language's name as WordPress writes it: de_DE, en_GB, pt_BR, mr, yor.
	if ( ! preg_match( '/^wpcredits-program-manager-[a-z]{2,3}(?:_[A-Z]{2})?(?:_[a-z0-9]+)?\.mo$/', $name ) ) {
		$odd[] = $name;
		continue;
	}
	$pairs = wpcpm_translations_read_mo( (string) file_get_contents( $path ) );
	if ( ! $pairs || ! isset( $pairs[''] ) ) {
		$broken[] = $name;
		continue;
	}
	foreach ( explode( "\n", trim( $pairs[''] ) ) as $line ) {
		// Only the fields translate.wordpress.org writes, none of which names a person.
		if ( ! in_array( strtolower( (string) strstr( $line, ':', true ) ), $known, true ) || false !== strpos( $line, '@' ) ) {
			$named[] = "$name: $line";
		}
	}
	$forms = preg_match( '/nplurals=(\d+)/', $pairs[''], $m ) ? (int) $m[1] : 0;
	unset( $pairs[''] );

	foreach ( $pairs as $key => $translation ) {
		$both = explode( "\x00", (string) $key );
		if ( ! isset( $template[ $both[0] ] ) ) {
			$foreign[] = "$name: {$both[0]}";
		}
		$both[0] = (string) substr( (string) strrchr( "\x04" . $both[0], "\x04" ), 1 );
		$said    = explode( "\x00", $translation );
		if ( isset( $both[1] ) && count( $said ) !== $forms ) {
			$plurals[] = "$name: {$both[0]}";
		}
		foreach ( $said as $form ) {
			if ( '' === trim( $form ) ) {
				$empty[] = "$name: {$both[0]}";
			}
			// A plural's form may keep to the one or to the many: "One call" and "%d calls" differ.
			if ( ! in_array( wpcpm_test_kept_parts( $form ), array_map( 'wpcpm_test_kept_parts', $both ), true ) ) {
				$parts[] = "$name: {$both[0]}";
			}
			$hosts = static function ( $address ) {
				return preg_match( '#^https?://([^/]+)#i', $address, $m ) ? strtolower( $m[1] ) : $address;
			};
			// By host: a translator may put an example's last word in their language, never another site.
			if ( array_diff( array_map( $hosts, wpcpm_test_addresses( $form ) ), array_map( $hosts, wpcpm_test_addresses( implode( ' ', $both ) ) ) ) ) {
				$links[] = "$name: {$both[0]}";
			}
		}
	}
}

ck( 'the folder holds the template and catalogs named as WordPress loads a plugin\'s', $odd, array() );
ck( 'every catalog is whole', $broken, array() );
ck( 'every string a catalog translates is one of the template\'s', $foreign, array() );
ck( 'no translation is empty', $empty, array() );
ck( 'every plural has as many forms as its language', $plurals, array() );
ck( 'no translation loses, adds or changes a placeholder or a tag of its English', array_values( array_unique( $parts ) ), array() );
ck( 'no translation leads to a site or an address its English does not name', array_values( array_unique( $links ) ), array() );
ck( 'a catalog\'s header names nobody', $named, array() );

echo "\n" . ( $fail ? "$fail FAILURE(S)\n" : "ALL PASS\n" );
exit( $fail ? 1 : 0 );
