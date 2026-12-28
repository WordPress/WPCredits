<?php
/**
 * The translations the theme ships, against how WordPress loads them (1.32.37).
 *
 * WordPress loads a theme's own catalog from the theme's languages/ folder by the language's name
 * alone: languages/de_DE.mo. A catalog named after the text domain, wpcredits-theme-de_DE.mo, is how
 * a plugin's catalog is named, and a theme's in wp-content/languages/themes. In the theme's own
 * folder WordPress never opens a file of that name, and says nothing about it: the page stays in
 * English. Seen on WordPress 7.2 on 28 December 2026, with the same catalog under both names.
 *
 * So these checks hold every catalog to the name that loads, and to what a catalog taken from
 * translate.wordpress.org may hold: strings of the theme's own template, the same placeholders as
 * the English, no address, link or markup the English does not have, and no translator's name.
 *
 * With no catalog in the folder every check passes: a language that falls under the mark is taken
 * out again, and the last one may go.
 *
 * Run from the theme root:  php bin/test-language-files.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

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
 * The pairs of a gettext catalog: what it translates (with its context, as gettext keeps it) and into what.
 *
 * @param string $bytes The catalog's content.
 * @return array<string,string>|null Null when the bytes are not a catalog.
 */
function wpcredits_test_catalog_pairs( $bytes ) {
	$magic = substr( $bytes, 0, 4 );
	if ( "\xde\x12\x04\x95" === $magic ) {
		$int = 'V';
	} elseif ( "\x95\x04\x12\xde" === $magic ) {
		$int = 'N';
	} else {
		return null;
	}
	$head = unpack( $int . 'revision/' . $int . 'count/' . $int . 'originals/' . $int . 'translations', substr( $bytes, 4, 16 ) );
	if ( ! $head ) {
		return null;
	}
	$pairs = array();
	for ( $i = 0; $i < $head['count']; $i++ ) {
		$from = unpack( $int . 'length/' . $int . 'offset', substr( $bytes, $head['originals'] + 8 * $i, 8 ) );
		$to   = unpack( $int . 'length/' . $int . 'offset', substr( $bytes, $head['translations'] + 8 * $i, 8 ) );
		if ( ! $from || ! $to ) {
			return null;
		}
		$pairs[ substr( $bytes, $from['offset'], $from['length'] ) ] = substr( $bytes, $to['offset'], $to['length'] );
	}
	return $pairs;
}

/**
 * The strings of a translation template, each as a catalog keys it: its context first, when it has one.
 *
 * @param string $pot The template's content.
 * @return array<string,true>
 */
function wpcredits_test_template_strings( $pot ) {
	$strings = array();
	foreach ( preg_split( '/\n{2,}/', $pot ) as $block ) {
		if ( ! preg_match( '/^msgid ((?:"(?:[^"\\\\]|\\\\.)*"\n?)+)/m', $block, $id ) ) {
			continue;
		}
		$read = static function ( $quoted ) {
			preg_match_all( '/"((?:[^"\\\\]|\\\\.)*)"/', $quoted, $parts );
			return stripcslashes( implode( '', $parts[1] ) );
		};
		$key  = $read( $id[1] );
		if ( '' === $key ) {
			continue;
		}
		if ( preg_match( '/^msgctxt ((?:"(?:[^"\\\\]|\\\\.)*"\n?)+)/m', $block, $context ) ) {
			$key = $read( $context[1] ) . "\x04" . $key;
		}
		$strings[ $key ] = true;
	}
	return $strings;
}

echo "=== languages/ ===\n";

$dir      = dirname( __DIR__ ) . '/languages';
$template = wpcredits_test_template_strings( (string) file_get_contents( $dir . '/wpcredits-theme.pot' ) );
ck( 'the template is read', count( $template ) > 100, true );

// A language's name as WordPress writes it: de_DE, en_GB, pt_BR, sr_RS, de_DE_formal, ast.
$locale = '[a-z]{2,3}(?:_[A-Z]{2})?(?:_[a-z0-9]+)?';
$odd    = array();
$mo     = array();
foreach ( (array) glob( $dir . '/*' ) as $path ) {
	$name = basename( $path );
	if ( 'wpcredits-theme.pot' === $name ) {
		continue;
	}
	if ( ! preg_match( '/^' . $locale . '\.(mo|l10n\.php)$/', $name ) ) {
		$odd[] = $name;
	} elseif ( '.mo' === substr( $name, -3 ) ) {
		$mo[] = $name;
	}
}
ck( 'the folder holds the template and catalogs named after their language alone, the name WordPress loads from a theme\'s own folder', $odd, array() );

$broken    = array();
$foreign   = array();
$holders   = array();
$extras    = array();
$named     = array();
$known     = array( 'po-revision-date', 'mime-version', 'content-type', 'content-transfer-encoding', 'plural-forms', 'x-generator', 'language', 'project-id-version' );
$holder_of = static function ( $text ) {
	preg_match_all( '/%(?:\d+\$)?[sdf]/', $text, $found );
	sort( $found[0] );
	return $found[0];
};
foreach ( $mo as $name ) {
	$pairs = wpcredits_test_catalog_pairs( (string) file_get_contents( $dir . '/' . $name ) );
	if ( null === $pairs ) {
		$broken[] = $name;
		continue;
	}
	foreach ( $pairs as $from => $to ) {
		if ( '' === $from ) {
			// The catalog's own header: only the fields translate.wordpress.org writes, none of which names a person.
			foreach ( preg_split( '/\n/', $to ) as $line ) {
				if ( '' !== trim( $line ) && ! in_array( strtolower( trim( (string) strstr( $line, ':', true ) ) ), $known, true ) ) {
					$named[] = $name . ': ' . trim( (string) strstr( $line, ':', true ) );
				}
			}
			if ( false !== strpos( $to, '@' ) ) {
				$named[] = $name . ': an address in the header';
			}
			continue;
		}
		// A plural is kept as "one\0many": the template lists it under the one.
		$key = explode( "\x00", $from )[0];
		if ( ! isset( $template[ $key ] ) ) {
			$foreign[] = $name . ': ' . str_replace( "\x04", ' | ', $key );
		}
		$english = explode( "\x04", $key );
		$english = (string) end( $english );
		foreach ( explode( "\x00", $to ) as $form ) {
			if ( $holder_of( $form ) !== $holder_of( $english ) ) {
				$holders[] = $name . ': ' . $english;
			}
			$adds_address = preg_match( '/[^\s@]+@[^\s@]+\.[a-z]{2,}/i', $form ) && ! preg_match( '/[^\s@]+@[^\s@]+\.[a-z]{2,}/i', $from );
			$adds_link    = preg_match( '#https?://#i', $form ) && ! preg_match( '#https?://#i', $from );
			$adds_markup  = preg_match( '#<[a-z/!]#i', $form ) && ! preg_match( '#<[a-z/!]#i', $from );
			if ( $adds_address || $adds_link || $adds_markup ) {
				$extras[] = $name . ': ' . $english;
			}
		}
	}
}
ck( 'every catalog is a gettext catalog', $broken, array() );
ck( 'every string a catalog translates is one of the template\'s', $foreign, array() );
ck( 'no translation changes the placeholders of its English', array_values( array_unique( $holders ) ), array() );
ck( 'no translation adds an address, a link or markup its English does not have', array_values( array_unique( $extras ) ), array() );
ck( 'a catalog\'s header holds only the fields translate.wordpress.org writes, and no address', $named, array() );

echo "\n" . ( $fail ? "$fail FAILURE(S)\n" : "ALL PASS\n" );
exit( $fail ? 1 : 0 );
