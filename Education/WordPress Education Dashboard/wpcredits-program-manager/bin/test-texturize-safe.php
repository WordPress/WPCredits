<?php
/**
 * The plugin's words as WordPress prints them: no spaced hyphen that wptexturize turns into a dash.
 *
 * Every dashboard and form renders inside a page, where wptexturize runs after the blocks (priority 10, after
 * do_blocks at 9) and turns " - " into an en dash and " -- " into an em dash. The owner's rule is no dashes on
 * any screen, so a string a person reads uses a full stop, a colon or a comma instead. Read in every gettext
 * string under includes/ and blocks/; the mail templates are left out (mail is never texturized, and their
 * texts are the owner's), and so are the names below, which no page prints.
 *
 * Run from the plugin root:  php bin/test-texturize-safe.php
 *
 * @package WPCreditsProgramManager
 */

// phpcs:disable

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$n    = 0;
$fail = 0;
function ck( $label, $got, $want ) {
	global $n, $fail;
	++$n;
	if ( $got === $want ) {
		echo "ok   $label\n";
		return;
	}
	++$fail;
	echo "FAIL $label\n     got:  " . var_export( $got, true ) . "\n     want: " . var_export( $want, true ) . "\n";
}

// Names no page prints, each with where it goes: the titles of the plugin's own private records (read only
// on their screens in wp-admin, where nothing is texturized), the agreement document's name in Drive, and
// command-line sentences that quote Airtable's own value or a literal hyphen argument.
$allowed = array(
	'Group session - %s',                       // A group session's private record title.
	'Call with %1$s - %2$s',                    // A booked call's private record title.
	'Note on %1$s - %2$s',                      // A mentor note's private record title.
	'Group session note, %1$s students - %2$s', // A group note's private record title.
	'Need help? note - %s',                     // A Need help? note's private record title.
	'Question - %s',                            // A student question's private record title.
	'Invitation to %1$s - %2$s',                // An institution invitation's private record title.
	'%1$s on %2$s - %3$s',                      // A history row's private record title.
	'WordPress Credits Program - Collaboration Agreement - template %1$s (%2$s) - generated for %3$s on %4$s', // The document's name in Drive.
);

$functions = array( '__', '_e', '_x', '_ex', '_n', '_nx', 'esc_html__', 'esc_html_e', 'esc_html_x', 'esc_attr__', 'esc_attr_e', 'esc_attr_x', '_n_noop', '_nx_noop' );
$root      = dirname( __DIR__ );
$found     = array();
$read      = 0;

foreach ( array( 'includes', 'blocks' ) as $top ) {
	$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/' . $top, FilesystemIterator::SKIP_DOTS ) );

	foreach ( $files as $file ) {
		$path = substr( $file->getPathname(), strlen( $root ) + 1 );

		if ( '.php' !== substr( $path, -4 ) || 0 === strpos( $path, 'includes/mail/templates/' ) ) {
			continue;
		}

		$tokens = token_get_all( (string) file_get_contents( $file->getPathname() ) );
		$count  = count( $tokens );

		for ( $i = 0; $i < $count; $i++ ) {
			if ( ! is_array( $tokens[ $i ] ) || T_STRING !== $tokens[ $i ][0] || ! in_array( $tokens[ $i ][1], $functions, true ) ) {
				continue;
			}

			$j = $i + 1;
			while ( isset( $tokens[ $j ] ) && is_array( $tokens[ $j ] ) && T_WHITESPACE === $tokens[ $j ][0] ) {
				++$j;
			}
			if ( '(' !== ( $tokens[ $j ] ?? '' ) ) {
				continue;
			}

			// The first argument, and for _n() and _n_noop() the plural after it: every string before the domain.
			for ( $k = $j + 1; isset( $tokens[ $k ] ) && ')' !== $tokens[ $k ]; $k++ ) {
				if ( ! is_array( $tokens[ $k ] ) || T_CONSTANT_ENCAPSED_STRING !== $tokens[ $k ][0] ) {
					continue;
				}

				$text = stripcslashes( substr( $tokens[ $k ][1], 1, -1 ) );

				if ( 'wpcredits-program-manager' === $text ) {
					break;
				}

				++$read;

				// A spaced hyphen or a spaced double hyphen, as wptexturize matches them; a hyphen inside a word, a
				// command's --option and a lone "-" for standard output are not dashes.
				if ( preg_match( '/(?:^|\s)--?(?=\s|$)/', $text ) && ! preg_match( '/(?:^|\s)-(?: for standard output|\.$)/', $text ) && ! in_array( $text, $allowed, true ) && false === strpos( $text, 'Vetted - positive' ) ) {
					$found[] = $path . ':' . $tokens[ $k ][2] . ' ' . substr( $text, 0, 90 );
				}
			}
		}
	}
}

ck( 'the gettext strings under includes/ and blocks/ were read', $read > 1000, true );
ck( 'no string a page prints holds a spaced hyphen that WordPress turns into a dash', $found, array() );
ck( 'every name the list allows is still in the plugin (a name that left is taken off the list)', array_values( array_filter( $allowed, static function ( $name ) use ( $root ) {
	return '' === trim( (string) shell_exec( 'grep -rlF ' . escapeshellarg( $name ) . ' ' . escapeshellarg( $root . '/includes' ) ) );
} ) ), array() );

printf( "\n%s (%d checks)\n", $fail ? "$fail of $n checks failed" : 'all passed', $n );
exit( $fail ? 1 : 0 );
