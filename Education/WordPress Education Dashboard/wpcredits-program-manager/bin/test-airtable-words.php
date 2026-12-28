<?php
/**
 * Every sentence of the plugin that names Airtable is on a list, with the reason it may.
 *
 * Once the site keeps the records, no screen speaks of Airtable outside the connection's section of Settings. The list
 * is bin/fixtures/airtable-words.json, by reason, then by file:
 *
 * - `connection`: the connection's section on the Settings screen, which stays until the old base is deleted.
 * - `before-switch`: the words of the time before the site keeps the record; a branch says other words after it.
 * - `command-line`: said by a WP-CLI command alone.
 * - `not-drawn`: stored or compared, or reworded before a screen prints it.
 *
 * A new sentence with the word fails here until somebody has said which of these it is, and a sentence that is gone
 * leaves the list. The screens themselves are held to it by their own suites, in both modes.
 *
 * Run from the plugin root:  php bin/test-airtable-words.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$root   = dirname( __DIR__ );
$listed = json_decode( (string) file_get_contents( __DIR__ . '/fixtures/airtable-words.json' ), true );
$fails  = 0;

/**
 * One check.
 *
 * @param string $label What is held.
 * @param array  $wrong What breaks it; empty when it holds.
 */
function ck( $label, array $wrong ) {
	global $fails;

	if ( array() === $wrong ) {
		echo "ok   $label\n";

		return;
	}

	++$fails;
	echo "FAIL $label\n";

	foreach ( $wrong as $line ) {
		echo "       $line\n";
	}
}

/**
 * The translated strings of one file that name Airtable.
 *
 * @param string $code The file's code.
 * @return string[]
 */
function airtable_sentences( $code ) {
	$calls = array( '__', '_e', '_n', '_x', '_nx', 'esc_html__', 'esc_html_e', 'esc_html_x', 'esc_attr__', 'esc_attr_e', 'esc_attr_x' );
	$open  = array();
	$name  = '';
	$found = array();

	foreach ( token_get_all( $code ) as $token ) {
		if ( '(' === $token ) {
			$open[] = $name;
			$name   = '';
		} elseif ( ')' === $token ) {
			array_pop( $open );
		} elseif ( is_array( $token ) && T_STRING === $token[0] ) {
			$name = $token[1];
		} elseif ( is_array( $token ) && T_CONSTANT_ENCAPSED_STRING === $token[0] && in_array( end( $open ), $calls, true ) && false !== stripos( $token[1], 'airtable' ) ) {
			$quote   = $token[1][0];
			$found[] = str_replace( array( '\\' . $quote, '\\\\' ), array( $quote, '\\' ), substr( $token[1], 1, -1 ) );
		}
	}

	return array_values( array_unique( $found ) );
}

ck( 'the list gives the four reasons and no other', array_merge( array_diff( array( 'connection', 'before-switch', 'command-line', 'not-drawn' ), array_keys( (array) $listed ) ), array_diff( array_keys( (array) $listed ), array( 'connection', 'before-switch', 'command-line', 'not-drawn' ) ) ) );

$allowed = array();

foreach ( (array) $listed as $reason => $files ) {
	foreach ( $files as $file => $sentences ) {
		foreach ( $sentences as $sentence ) {
			$allowed[ $file ][ $sentence ] = $reason;
		}
	}
}

$in_code = array();

foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/includes', FilesystemIterator::SKIP_DOTS ) ) as $file ) {
	if ( 'php' === $file->getExtension() ) {
		$sentences = airtable_sentences( (string) file_get_contents( (string) $file ) );

		if ( array() !== $sentences ) {
			$in_code[ str_replace( $root . '/', '', (string) $file ) ] = $sentences;
		}
	}
}

$new  = array();
$gone = array();

foreach ( $in_code as $file => $sentences ) {
	foreach ( $sentences as $sentence ) {
		if ( ! isset( $allowed[ $file ][ $sentence ] ) ) {
			$new[] = $file . ': ' . $sentence;
		}
	}
}

foreach ( $allowed as $file => $sentences ) {
	foreach ( array_keys( $sentences ) as $sentence ) {
		if ( ! in_array( (string) $sentence, isset( $in_code[ $file ] ) ? $in_code[ $file ] : array(), true ) ) {
			$gone[] = $file . ': ' . $sentence;
		}
	}
}

ck( 'every translated sentence that names Airtable is on the list with its reason', $new );
ck( 'and every sentence on the list is still in the code', $gone );

$settings = array( 'includes/class-wpcpm-settings-screen.php' );
ck( 'the sentences said once the site keeps the record are the Settings screen\'s alone', array_diff( array_keys( isset( $listed['connection'] ) ? $listed['connection'] : array() ), $settings ) );

$guides = array();

foreach ( (array) glob( $root . '/docs/sections/*.md' ) as $guide ) {
	if ( false !== stripos( (string) file_get_contents( $guide ), 'airtable' ) ) {
		$guides[] = basename( $guide );
	}
}

ck( 'no guide names Airtable', $guides );

// The reader finds what it is for, and not a comment or a string nobody translates.
$probe = "<?php // Airtable\n\$a = 'Airtable'; \$b = __( 'It\\'s Airtable\\'s', 'x' ); \$c = sprintf( esc_html__( 'Read %s', 'x' ), 'Airtable' );";
ck( 'the reader takes a translated string, unescaped, and no comment or plain string', array( "It's Airtable's" ) === airtable_sentences( $probe ) ? array() : airtable_sentences( $probe ) );

echo $fails ? "\n$fails FAILURE(S)\n" : "\nALL PASS\n";
exit( $fails ? 1 : 0 );
