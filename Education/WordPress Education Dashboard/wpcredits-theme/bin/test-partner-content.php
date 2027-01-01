<?php
/**
 * The theme's files hold no content of the Partners page. The levels, their amounts and the page's wording
 * are content of the site, in the copy of the Partners template saved there; the theme holds what draws
 * them, and a neutral page for a site with no saved copy. So every file is read here, the tests, their
 * fixtures and the language files among them: no level is written anywhere but invented ones, no amount
 * of money but the one the Education Hub names for a program, and no address in an `.html` file.
 *
 * The page's own words cannot be listed in this file. Somebody who has them saves them in a text file
 * outside the repository, one text to a line, and names it:
 *
 *     WPCREDITS_PRIVATE_TEXTS=/path/to/texts.txt php bin/test-partner-content.php
 *
 * Each is then looked for in every file, whatever its case and white space. What is found is told by its
 * file and its line in the list, never by its words. Without the variable that check is said to be skipped.
 *
 * Run from the theme root:  php bin/test-partner-content.php
 *
 * @package WPCredits_Theme
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$root  = dirname( __DIR__ ) . '/';
$fail  = 0;
$total = 0;

/**
 * One check.
 *
 * @param string $label    What is asked.
 * @param mixed  $actual   What happened.
 * @param mixed  $expected What should have happened.
 */
function ck( $label, $actual, $expected ) {
	global $fail, $total;

	++$total;

	$ok = $actual === $expected;

	if ( ! $ok ) {
		++$fail;
	}

	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n";

	if ( ! $ok ) {
		echo '       expected: ' . var_export( $expected, true ) . "\n";
		echo '       actual:   ' . var_export( $actual, true ) . "\n";
	}
}

/**
 * Every file of the theme that holds text, by its path from the root, what a tool leaves beside them
 * left out.
 *
 * @param string $root The theme's folder, with its slash.
 * @return array<string, string> Each file's content.
 */
function theme_files( $root ) {
	$files = array();
	$walk  = new RecursiveIteratorIterator(
		new RecursiveCallbackFilterIterator(
			new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ),
			static function ( $file ) {
				return ! in_array( $file->getFilename(), array( '.git', '.worktrees', 'node_modules', '.DS_Store' ), true );
			}
		)
	);

	foreach ( $walk as $file ) {
		// A picture or a font is no text, and this file's own patterns would find themselves.
		if ( ! preg_match( '/\.(?:jpe?g|png|gif|webp|avif|ico|woff2?)$/i', $file->getFilename() ) && __FILE__ !== $file->getRealPath() ) {
			$files[ substr( $file->getPathname(), strlen( $root ) ) ] = (string) file_get_contents( $file->getPathname() );
		}
	}

	ksort( $files );

	return $files;
}

/**
 * Where a pattern is found in some files, each place as `file:line`, the text found never said.
 *
 * @param array<string, string> $files   The files.
 * @param string                $pattern A regular expression.
 * @return string[]
 */
function found_in( array $files, $pattern ) {
	$places = array();

	foreach ( $files as $name => $content ) {
		preg_match_all( $pattern, $content, $hits, PREG_OFFSET_CAPTURE );

		foreach ( $hits[0] as $hit ) {
			$places[] = $name . ':' . ( 1 + substr_count( $content, "\n", 0, $hit[1] ) );
		}
	}

	return array_values( array_unique( $places ) );
}

/**
 * A text as it is compared: small letters, its typographic quotes plain, white space run together.
 *
 * @param string $text A text.
 * @return string
 */
function plain_text( $text ) {
	$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$text = str_replace( array( "\u{2018}", "\u{2019}", "\u{201C}", "\u{201D}", "\u{00A0}", "\\'", '\\"' ), array( "'", "'", '"', '"', ' ', "'", '"' ), $text );

	return strtolower( trim( (string) preg_replace( '/\s+/', ' ', $text ) ) );
}

$files = theme_files( $root );

// The levels written in a file: the name of a Partner level block, and of a card as theme 1.31 drew one.
// A name a test makes up as it goes, in PHP or in JavaScript, is not markup and not read here.
$levels = array();

foreach ( $files as $name => $content ) {
	preg_match_all( '#wp:wpcredits/partner-level \{"name":"([^"]*)"|wpc-partners-level__name">([^<]+)<#', $content, $hits, PREG_SET_ORDER );

	foreach ( $hits as $hit ) {
		$level = trim( '' !== $hit[1] ? $hit[1] : $hit[2] );

		if ( '' !== $level && ! preg_match( '/^(?:Example |\' \.)/', $level ) ) {
			$levels[ $name ] = ( $levels[ $name ] ?? 0 ) + 1;
		}
	}
}

ck( 'every level written as markup in a file of the theme is an invented one, its name beginning with "Example"', $levels, array() );

ck( 'the theme\'s own template and patterns hold no levels: neither the block of a level nor the code that would write one',
	found_in(
		array_filter( $files, static function ( $name ) { return (bool) preg_match( '#^(templates|parts|patterns)/#', $name ); }, ARRAY_FILTER_USE_KEY ),
		'#wp:wpcredits/partner-level|wpcredits_partner_levels#'
	),
	array() );

ck( 'no function of the theme lists levels of its own, neither the ones a site without a saved copy would show nor the ones the 1.32.1 migration would write',
	found_in(
		array_filter( $files, static function ( $name ) { return (bool) preg_match( '#^(functions\.php|inc/|blocks/|patterns/)#', $name ); }, ARRAY_FILTER_USE_KEY ),
		'#function wpcredits_(partner_levels_defaults|migrate_1_32_1_levels)\b|\'(amount|short)\'\s*=>\s*(__|_x|\'[^\'])#'
	),
	array() );

// The amount a program of the Education Hub names is that program's award, not a partner's.
$priced = array_map( static function ( $content ) { return preg_replace( '/\\\\*\$1,000 (?:for completers|award)/', '', $content ); }, $files );

ck( 'no file names an amount of money, a currency\'s sign before it or its name after, but the award of a program on the Education Hub',
	found_in( $priced, '/(?:[$€£]|&euro;|&pound;|&#36;)\s?\d{1,3}(?:[,.]\d{3})+|(?:[$€£]|&euro;|&pound;|&#36;)\s?\d{3,}|\b\d{1,3}(?:,\d{3})+ (?:a year|USD|dollars)\b/' ),
	array() );

ck( 'no .html file holds an email address',
	found_in( array_filter( $files, static function ( $name ) { return (bool) preg_match( '/\.html$/', $name ); }, ARRAY_FILTER_USE_KEY ), '/[\w.+-]+@[\w-]+(?:\.[\w-]+)+|mailto:/' ),
	array() );

$list = (string) getenv( 'WPCREDITS_PRIVATE_TEXTS' );

if ( '' === $list ) {
	echo "skip the page's own texts: WPCREDITS_PRIVATE_TEXTS names no list\n";
} else {
	$texts = is_readable( $list ) ? array_filter( array_map( 'trim', (array) file( $list ) ) ) : array();
	$found = array();
	$plain = array();

	foreach ( $files as $name => $content ) {
		// A string a language file breaks over lines is one string, and a comment's stars are not its words.
		$content        = preg_match( '/\.pot?$/', $name ) ? preg_replace( '/"\n"/', '', $content ) : preg_replace( '#\n\s*(?:\*|//)\s#', ' ', $content );
		$plain[ $name ] = plain_text( $content );
	}

	foreach ( $texts as $at => $text ) {
		foreach ( $plain as $name => $content ) {
			if ( false !== strpos( $content, plain_text( $text ) ) ) {
				$found[] = $name . ', text ' . ( $at + 1 );
			}
		}
	}

	ck( 'none of the ' . count( $texts ) . ' texts of the private list is in any file of the theme, the list being there to read', array( count( $texts ) > 0, $found ), array( true, array() ) );
}

printf( "\n%s (%d checks)\n", $fail ? sprintf( '%d FAILURE(S)', $fail ) : 'ALL PASS', $total );

exit( $fail ? 1 : 0 );
