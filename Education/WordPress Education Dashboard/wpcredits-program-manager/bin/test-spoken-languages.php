<?php
/**
 * The languages the forms offer, and the one a person names beside them: `WPCPM_Spoken_Languages`.
 *
 * What each block pins, and why:
 *
 * - **The list** is the plugin's own names and the ones an Administrator added, A to Z, each once. What the option holds is
 *   read with care: a name that is no text, is empty or is on the plugin's own list is left out.
 * - **A typed name** is one language of no more than 40 characters, in letters, spaces, hyphens, apostrophes and
 *   parentheses. One that is on the list in another case, or is another name of one on it, becomes the one on the list.
 * - **An answer** is the ticked names and, last, the typed one. The box ticked with no name is refused; a name with the box
 *   not ticked counts. A plain list of names, as an import hands one over, is read as it always was.
 * - **What is drawn again** is what was posted, whichever part of it was refused.
 * - **Adding and taking off** change the option and nothing else.
 *
 * Run from the plugin root:  php bin/test-spoken-languages.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['opts']  = array();
$GLOBALS['saved'] = array();
$GLOBALS['fail']  = 0;
$GLOBALS['count'] = 0;

function ck( $l, $got, $want = true ) {
	++$GLOBALS['count'];
	if ( $got === $want ) {
		echo "ok   $l\n";
		return;
	}
	++$GLOBALS['fail'];
	echo "FAIL $l\n     got:  " . var_export( $got, true ) . "\n     want: " . var_export( $want, true ) . "\n";
}
function __( $text, $domain = '' ) { return $text; }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function apply_filters( $hook, $value ) { return $value; }
function get_option( $name, $default = false ) { return array_key_exists( $name, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $name ] : $default; }
function update_option( $name, $value, $autoload = null ) {
	$GLOBALS['opts'][ $name ] = $value;
	$GLOBALS['saved'][]       = array( $name, $autoload );
	return true;
}
function delete_option( $name ) {
	unset( $GLOBALS['opts'][ $name ] );
	return true;
}
function remove_accents( $text ) { return strtr( $text, array( 'Í' => 'I', 'í' => 'i', 'Ö' => 'O' ) ); }

require dirname( __DIR__ ) . '/includes/class-wpcpm-spoken-languages.php';
require dirname( __DIR__ ) . '/includes/modules/class-wpcpm-mentor-impact.php';

echo "\n=== The list ===\n";

$own = WPCPM_Spoken_Languages::names();
ck( 'with none added, the list is the plugin\'s 43, and nobody has added one', array( count( $own ), WPCPM_Spoken_Languages::added() ), array( 43, array() ) );
$GLOBALS['opts'][ WPCPM_Spoken_Languages::OPTION ] = array( 'Íslenska', 'Afrikaans', 'icelandic', 'English', 'NEPALI', '', 7, array( 'x' ), 'Afrikaans' );
ck( 'the added ones stand among them, A to Z with accents aside', array( WPCPM_Spoken_Languages::added(), array_slice( WPCPM_Spoken_Languages::names(), 0, 2 ), array_slice( WPCPM_Spoken_Languages::names(), 14, 5 ) ), array( array( 'Afrikaans', 'icelandic', 'Íslenska' ), array( 'Afrikaans', 'Bengali' ), array( 'Hindi', 'icelandic', 'Indonesian', 'Iranian Persian', 'Íslenska' ) ) );
ck( 'and each name once, the plugin\'s own over an added one', count( WPCPM_Spoken_Languages::names() ), 46 );
$GLOBALS['opts'][ WPCPM_Spoken_Languages::OPTION ] = 'nonsense';
ck( 'an option that holds no list adds nothing', WPCPM_Spoken_Languages::names(), $own );
$GLOBALS['opts'] = array();

echo "\n=== A typed name ===\n";

$read = static function ( $typed ) {
	$out = WPCPM_Spoken_Languages::name_of( $typed );
	return $out['ok'] ? $out['value'] : 'refused: ' . $out['problem'];
};
ck( 'a name the list lacks is kept as it was typed, its spaces put right', array_map( $read, array( 'Icelandic', 'ICELANDIC', '  scottish   gaelic ', "K'iche'", 'K’iche’', 'Serbo-Croatian', 'Norwegian (Nynorsk)', 'Română', 'ქართული' ) ), array( 'Icelandic', 'ICELANDIC', 'scottish gaelic', "K'iche'", "K'iche'", 'Serbo-Croatian', 'Norwegian (Nynorsk)', 'Română', 'ქართული' ) );
ck( 'a name that is on the list in another case becomes the one on the list', array_map( $read, array( 'nepali', 'GERMAN', 'mandarin chinese', 'tagalog (filipino)' ) ), array( 'Nepali', 'German', 'Mandarin Chinese', 'Tagalog (Filipino)' ) );
ck( 'another name of one on the list becomes it too: Bangla, and either half of a name that gives two', array_map( $read, array( 'Bangla', 'bangla', 'Tagalog', 'filipino', 'Cantonese', 'Wu Chinese' ) ), array( 'Bengali', 'Bengali', 'Tagalog (Filipino)', 'Tagalog (Filipino)', 'Yue Chinese (Cantonese)', 'Wu Chinese (Shanghainese)' ) );
ck( 'no more than 40 characters, counted as characters', array( $read( str_repeat( 'ą', 40 ) ), $read( str_repeat( 'a', 41 ) ) ), array( str_repeat( 'ą', 40 ), 'refused: language_long' ) );
ck( 'one language, in letters, spaces, hyphens, apostrophes and parentheses only', array_unique( array_map( $read, array( 'Icelandic, Faroese', 'Icelandic/Faroese', 'Icelandic;', 'C++', 'English 2', 'https://example.org', 'Icelandic <b>', 'me@example.org', '-', '()', "bad\xff" ) ) ), array( 'refused: language_letters' ) );
ck( 'nothing typed is no name', array_map( $read, array( '', '   ', array( 'Icelandic' ), null ) ), array_fill( 0, 4, 'refused: language_missing' ) );
$GLOBALS['opts'][ WPCPM_Spoken_Languages::OPTION ] = array( 'Icelandic' );
ck( 'an added name is on the list like the others', $read( 'ICELANDIC' ), 'Icelandic' );
ck( 'a name on a record is listed or not by the same rule', array_map( array( 'WPCPM_Spoken_Languages', 'known' ), array( 'English', 'nepali', 'Bangla', 'Icelandic', 'Faroese', '' ) ), array( 'English', 'Nepali', 'Bengali', 'Icelandic', '', '' ) );
ck( 'the names of an answer the list lacks', WPCPM_Spoken_Languages::unlisted( array( 'English', 'Faroese', 'nepali', 'Icelandic', 7 ) ), array( 'Faroese' ) );
$GLOBALS['opts'] = array();

echo "\n=== An answer ===\n";

$box  = WPCPM_Spoken_Languages::BOX;
$name = WPCPM_Spoken_Languages::NAME;
$said = static function ( $raw, array $held = array() ) {
	$out = WPCPM_Spoken_Languages::clean( $raw, $held );
	return $out['ok'] ? $out['value'] : 'refused: ' . $out['problem'];
};
ck( 'a plain list of names is read as it always was: in the list\'s order, an unknown one left out', array( $said( array( 'Spanish', 'English', 'Klingon', 'English' ) ), $said( 'English' ), $said( '' ), $said( array() ) ), array( array( 'English', 'Spanish' ), array( 'English' ), array(), array() ) );
ck( 'the typed name comes last', $said( array( 'Spanish', 'English', $box => '1', $name => 'Icelandic' ) ), array( 'English', 'Spanish', 'Icelandic' ) );
ck( 'a name with the box not ticked counts as ticked', $said( array( 'English', $name => 'Icelandic' ) ), array( 'English', 'Icelandic' ) );
ck( 'the box ticked with no name is refused, whatever else is ticked', array( $said( array( 'English', $box => '1', $name => ' ' ) ), $said( array( $box => '1' ) ) ), array( 'refused: language_missing', 'refused: language_missing' ) );
ck( 'the field left empty with the box not ticked says nothing', $said( array( 'English', $name => '' ) ), array( 'English' ) );
ck( 'a typed name that is on the list is the one on the list, in its place and once', array( $said( array( 'Spanish', $box => '1', $name => 'bangla' ) ), $said( array( 'English', $box => '1', $name => 'ENGLISH' ) ) ), array( array( 'Bengali', 'Spanish' ), array( 'English' ) ) );
ck( 'a name the record holds stays while it is ticked, spelled as the list has it or else as the record does, and a typed one is never a second of it', array( $said( array( 'English', 'nepali' ), array( 'nepali', 'Klingon' ) ), $said( array( 'English', $name => 'klingon' ), array( 'Klingon' ) ), $said( array( 'Klingon', $name => 'KLINGON' ), array( 'Klingon' ) ) ), array( array( 'English', 'Nepali' ), array( 'English', 'Klingon' ), array( 'Klingon' ) ) );

echo "\n=== What is drawn again ===\n";

ck( 'an answer that was taken: its names, and the one the list lacks in the field', WPCPM_Spoken_Languages::drawn( array( 'English', 'Icelandic' ) ), array( 'names' => array( 'English' ), 'ticked' => true, 'typed' => 'Icelandic' ) );
ck( 'an answer that was refused: what was ticked and what was typed, as it was typed', WPCPM_Spoken_Languages::drawn( WPCPM_Spoken_Languages::kept( array( 'English', 'Klingon', $box => '1', $name => 'Icelandic, Faroese' ) ) ), array( 'names' => array( 'English' ), 'ticked' => true, 'typed' => 'Icelandic, Faroese' ) );
ck( 'the box ticked with no name stays ticked', WPCPM_Spoken_Languages::drawn( WPCPM_Spoken_Languages::kept( array( 'English', $box => '1', $name => '' ) ) ), array( 'names' => array( 'English' ), 'ticked' => true, 'typed' => '' ) );
ck( 'nothing yet', WPCPM_Spoken_Languages::drawn( null ), array( 'names' => array(), 'ticked' => false, 'typed' => '' ) );
ck( 'bytes that are no text are no typing', WPCPM_Spoken_Languages::kept( array( 'English', $name => "bad\xff" ) ), array( 'English' ) );
ck( 'the line of the closed list names what was typed, and the box while nothing is', array(
	WPCPM_Spoken_Languages::words( array( 'names' => array( 'English' ), 'ticked' => true, 'typed' => 'Icelandic' ) ),
	WPCPM_Spoken_Languages::words( array( 'names' => array( 'English' ), 'ticked' => true, 'typed' => '' ) ),
	WPCPM_Spoken_Languages::words( array( 'names' => array( 'English' ), 'ticked' => false, 'typed' => '' ) ),
), array( array( 'English', 'Icelandic' ), array( 'English', 'Another language' ), array( 'English' ) ) );

echo "\n=== What a refusal says ===\n";

ck( 'each in one place, and nothing for a problem that is not the name\'s', array_map( array( 'WPCPM_Spoken_Languages', 'problem_text' ), array( 'language_missing', 'language_letters', 'language_long', 'required' ) ), array( 'Name the language, or untick Another language.', 'Name one language, with letters, spaces, hyphens, apostrophes and parentheses only.', 'Use no more than 40 characters.', '' ) );

echo "\n=== Adding one, and taking it off ===\n";

ck( 'a name is added once, and the list has it from then on', array( WPCPM_Spoken_Languages::add( 'Icelandic' ), WPCPM_Spoken_Languages::add( 'icelandic' ), WPCPM_Spoken_Languages::added(), in_array( 'Icelandic', WPCPM_Spoken_Languages::names(), true ) ), array( 'added', 'listed', array( 'Icelandic' ), true ) );
ck( 'a name of the plugin\'s own list, or another name of one, is not added again', array( WPCPM_Spoken_Languages::add( 'Bangla' ), WPCPM_Spoken_Languages::added() ), array( 'listed', array( 'Icelandic' ) ) );
ck( 'what is no name is not added', array( WPCPM_Spoken_Languages::add( 'Icelandic, Faroese' ), WPCPM_Spoken_Languages::add( '' ), WPCPM_Spoken_Languages::added() ), array( 'refused', 'refused', array( 'Icelandic' ) ) );
ck( 'the option is read where the forms are and not on every page', array_unique( array_map( 'serialize', $GLOBALS['saved'] ) ), array( serialize( array( WPCPM_Spoken_Languages::OPTION, false ) ) ) );
WPCPM_Spoken_Languages::add( 'Faroese' );
ck( 'one is taken off and the others stay', array( WPCPM_Spoken_Languages::remove( 'Icelandic' ), WPCPM_Spoken_Languages::remove( 'Icelandic' ), WPCPM_Spoken_Languages::remove( 'English' ), WPCPM_Spoken_Languages::added() ), array( 'removed', 'unknown', 'unknown', array( 'Faroese' ) ) );
ck( 'with the last one gone the option is gone', array( WPCPM_Spoken_Languages::remove( 'Faroese' ), $GLOBALS['opts'] ), array( 'removed', array() ) );

$written = static function ( $typed ) {
	$GLOBALS['opts'] = array();
	$out             = WPCPM_Spoken_Languages::add( $typed );
	return array( $out, WPCPM_Spoken_Languages::added()[0] ?? '', WPCPM_Spoken_Languages::unlisted( array( $typed ) ), WPCPM_Spoken_Languages::add( $typed ) );
};
$one_case = array( 'ICELANDIC' => 'Icelandic', 'icelandic' => 'Icelandic', 'SCOTTISH GAELIC' => 'Scottish Gaelic', 'serbo-croatian' => 'Serbo-Croatian', "K'ICHE'" => "K'iche'", 'NORWEGIAN (NYNORSK)' => 'Norwegian (Nynorsk)', 'ÍSLENSKA' => 'Íslenska', 'română' => 'Română', 'БЪЛГАРСКИ' => 'Български', 'İSLANDCA' => 'İslandca' );
ck( 'one typed all in capitals or all in small letters is added with a capital first letter in each word, and as it was typed it is on the list from then on', array_map( $written, array_combine( array_keys( $one_case ), array_keys( $one_case ) ) ), array_map( static function ( $name ) { return array( 'added', $name, array(), 'listed' ); }, $one_case ) );
ck( 'every other spelling is added as it was typed, and so is one in a script without capitals', array_map( static function ( $name ) use ( $written ) { return $written( $name )[1]; }, array( 'isiZulu', 'Te reo Māori', 'ASL (American)', 'ქართული', 'العربية', '한국어' ) ), array( 'isiZulu', 'Te reo Māori', 'ASL (American)', 'ქართული', 'العربية', '한국어' ) );
$GLOBALS['opts'] = array();

echo "\n=== On a record ===\n";

WPCPM_Spoken_Languages::add( 'Icelandic' );
ck( 'a name on the list is spelled as the list has it, in any spelling and once, and one that is not stays as it was typed', WPCPM_Spoken_Languages::spelled( array( 'ENGLISH', 'FAROESE', 'ICELANDIC', 'Bangla', 'icelandic', 'klingon' ) ), array( 'English', 'FAROESE', 'Icelandic', 'Bengali', 'klingon' ) );
$old = array( 'English', 'ICELANDIC' );
ck( 'a form of a record that has it in another spelling ticks the one on the list, and so does one drawn before it was on the list', array( WPCPM_Spoken_Languages::drawn( $old, array( 'ICELANDIC' ) )['names'], WPCPM_Spoken_Languages::kept( $old, array( 'ICELANDIC' ) ), WPCPM_Spoken_Languages::clean( $old, array( 'ICELANDIC' ) )['value'] ), array( array( 'English', 'Icelandic' ), array( 'English', 'Icelandic' ), array( 'English', 'Icelandic' ) ) );
$GLOBALS['opts'] = array();

echo "\n" . ( $GLOBALS['fail'] ? $GLOBALS['fail'] . ' FAILURE(S)' : 'ALL PASS' ) . ' (' . $GLOBALS['count'] . " checks)\n";
exit( $GLOBALS['fail'] ? 1 : 0 );
