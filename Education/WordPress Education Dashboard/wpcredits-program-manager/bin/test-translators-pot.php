<?php
/**
 * The template translators are given, and the download of what they translated (1.123.72).
 *
 * `bin/translators-pot.php` cuts the full template down to the files students and mentors read, and
 * `bin/download-translations.php` brings the finished catalogs back. These checks pin the cut (an
 * entry is kept when any of its references is a listed file, the header survives, a listed file no
 * entry names is reported), that the list still matches the plugin (every listed file exists and
 * the real template has strings from each), and the download's choices: which languages ship, what
 * counts as a catalog, and which old files go.
 *
 * Nothing here touches the network.
 *
 * Run from the plugin root:  php bin/test-translators-pot.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'WPCPM_TRANSLATORS_POT_AS_LIBRARY', true );
define( 'WPCPM_DOWNLOAD_TRANSLATIONS_AS_LIBRARY', true );
require __DIR__ . '/translators-pot.php';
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

echo "=== The cut ===\n";

$pot = "# Copyright\nmsgid \"\"\nmsgstr \"\"\n\"Project-Id-Version: Test 1.0\\n\"\n\"X-Domain: wpcredits-program-manager\\n\"\n\n"
	. "#: includes/a.php:10\nmsgid \"Student line\"\nmsgstr \"\"\n\n"
	. "#: includes/b.php:5\nmsgid \"Administrator line\"\nmsgstr \"\"\n\n"
	. "#. translators: %d: a count.\n#: includes/b.php:9 includes/a.php:44\nmsgid \"%d call\"\nmsgid_plural \"%d calls\"\nmsgstr[0] \"\"\nmsgstr[1] \"\"\n\n"
	. "#: includes/b.php:12\n#: includes/c.php:3\nmsgctxt \"button\"\nmsgid \"Save\"\nmsgstr \"\"\n\n"
	. "#: includes/a.php.bak:1\nmsgid \"A look-alike path\"\nmsgstr \"\"\n";

$cut = wpcpm_translators_pot( $pot, array( 'includes/a.php', 'includes/c.php' ) );
ck( 'three of the five entries are kept', $cut['count'], 3 );
ck( 'the header comes first', 0 === strpos( $cut['pot'], "# Copyright\nmsgid \"\"\nmsgstr \"\"\n\"Project-Id-Version: Test 1.0\\n\"" ), true );
ck( 'a listed file\'s entry is kept', false !== strpos( $cut['pot'], 'msgid "Student line"' ), true );
ck( 'an entry of no listed file is dropped', false === strpos( $cut['pot'], 'Administrator line' ), true );
ck( 'an entry shared with a listed file is kept, plural and comment whole', false !== strpos( $cut['pot'], "#. translators: %d: a count.\n#: includes/b.php:9 includes/a.php:44\nmsgid \"%d call\"\nmsgid_plural \"%d calls\"\nmsgstr[0] \"\"\nmsgstr[1] \"\"" ), true );
ck( 'a reference on a second line counts, and the context stays', false !== strpos( $cut['pot'], "msgctxt \"button\"\nmsgid \"Save\"" ), true );
ck( 'a path that only starts like a listed file does not', false === strpos( $cut['pot'], 'look-alike' ), true );
ck( 'every listed file was used', $cut['unused'], array() );
ck( 'the template ends with one newline', "\n" === substr( $cut['pot'], -1 ) && "\n\n" !== substr( $cut['pot'], -2 ), true );

$cut = wpcpm_translators_pot( $pot, array( 'includes/a.php', 'includes/gone.php' ) );
ck( 'a listed file no entry names is reported', $cut['unused'], array( 'includes/gone.php' ) );
$cut = wpcpm_translators_pot( str_replace( "\n", "\r\n", $pot ), array( 'includes/a.php' ) );
ck( 'Windows line endings read the same', $cut['count'], 2 );

ck(
	'a list kept as text reads one path to a line, comments and blanks passed over',
	wpcpm_translators_list( "# What a student sees.\ninc/a.php\n\n  inc/b.php  # the menu\r\ninc/c.php" ),
	array( 'inc/a.php', 'inc/b.php', 'inc/c.php' )
);

echo "\n=== The list against the plugin ===\n";

$root    = dirname( __DIR__ );
$files   = wpcpm_translators_files();
$missing = array_values( array_filter( $files, static function ( $file ) use ( $root ) {
	return ! is_file( $root . '/' . $file );
} ) );
ck( 'every listed file exists', $missing, array() );
ck( 'no file is listed twice', count( $files ), count( array_unique( $files ) ) );

$real = wpcpm_translators_pot( (string) file_get_contents( $root . '/languages/wpcredits-program-manager.pot' ), $files );
ck( 'the real template has strings from every listed file', $real['unused'], array() );
ck( 'the cut is far smaller than the whole, and not empty', $real['count'] > 300 && $real['count'] < 2000, true );
ck( 'the domain is unchanged', false !== strpos( $real['pot'], 'X-Domain: wpcredits-program-manager\n' ), true );

echo "\n=== The download's choices ===\n";

$set = static function ( $locale, $wp, $percent, $slug = 'default' ) {
	return array( 'locale' => $locale, 'slug' => $slug, 'wp_locale' => $wp, 'percent_translated' => $percent );
};
$pick = wpcpm_translations_pick(
	array( $set( 'pl', 'pl_PL', 98 ), $set( 'de', 'de_DE', 51 ), $set( 'de', 'de_DE_formal', 99, 'formal' ), $set( 'pt-br', 'pt_BR', 80 ), $set( 'fr', 'fr_FR', 0 ) ),
	80
);
ck( 'a language at or over the mark ships', array_column( $pick['ship'], 'locale' ), array( 'pl_PL', 'pt_BR' ) );
ck( 'a started language under it is listed as short', array_column( $pick['short'], 'locale' ), array( 'de_DE' ) );
ck( 'the export address uses the site\'s own slug', $pick['ship'][1]['slug'], 'pt-br' );
ck( 'an empty answer is refused', wpcpm_translations_pick( array(), 80 ), null );
ck( 'an answer in another shape is refused', wpcpm_translations_pick( array( array( 'locale' => 'pl' ) ), 80 ), null );
$odd = wpcpm_translations_pick( array( $set( '../x', 'pl_PL', 90 ), $set( 'pl', 'pl/../x', 90 ), $set( 'tlh', '', 90 ), $set( 'la', null, 90 ), array( 'locale' => 'la', 'slug' => 'default', 'percent_translated' => 90 ), $set( 'cs', 'cs_CZ', 90 ) ), 80 );
ck( 'a set whose names are not a locale\'s is passed over, and the rest ship', array_column( $odd['ship'], 'locale' ), array( 'cs_CZ' ) );

ck( 'a little-endian catalog is one', wpcpm_translations_is_mo( "\xde\x12\x04\x95rest" ), true );
ck( 'a big-endian catalog is one', wpcpm_translations_is_mo( "\x95\x04\x12\xderest" ), true );
ck( 'an error page is not', wpcpm_translations_is_mo( '<!DOCTYPE html>' ), false );

ck(
	'a catalog of a language that no longer ships goes, and nothing else',
	wpcpm_translations_stale( array( 'wpcredits-program-manager-pl_PL.mo', 'wpcredits-program-manager-de_DE.mo', 'wpcredits-program-manager.pot', 'other-de_DE.mo' ), array( 'pl_PL' ) ),
	array( 'wpcredits-program-manager-de_DE.mo' )
);

ck(
	'another plugin\'s catalogs are told from this one\'s by their name',
	wpcpm_translations_stale( array( 'other-plugin-de_DE.mo', 'wpcredits-program-manager-de_DE.mo' ), array(), 'other-plugin' ),
	array( 'other-plugin-de_DE.mo' )
);

echo "\n=== A theme's own catalogs ===\n";

// WordPress loads a catalog in a theme's own folder only as <locale>.mo (wp-includes/l10n.php: "Themes with their
// language directory outside of WP_LANG_DIR have a different file name"); <domain>-<locale>.mo there never loads.
ck( 'a plugin\'s catalog carries the text domain', wpcpm_translations_file_name( 'de_DE', 'wpcredits-program-manager', false ), 'wpcredits-program-manager-de_DE.mo' );
ck( 'a theme\'s own catalog is its locale alone', wpcpm_translations_file_name( 'de_DE', 'wpcredits-theme', true ), 'de_DE.mo' );
ck( 'a three-letter locale too', wpcpm_translations_file_name( 'ckb', 'wpcredits-theme', true ), 'ckb.mo' );

ck(
	'in a theme\'s folder, a catalog of a language that no longer ships goes, and nothing else',
	wpcpm_translations_stale( array( 'pl_PL.mo', 'de_DE.mo', 'ckb.mo', 'wpcredits-theme.pot', 'wpcredits-theme-de_DE.mo', 'de_DE.l10n.php', 'notes.txt' ), array( 'pl_PL' ), 'wpcredits-theme', true ),
	array( 'de_DE.mo', 'ckb.mo' )
);
ck(
	'in a theme\'s folder, every shipped language keeps its catalog',
	wpcpm_translations_stale( array( 'pl_PL.mo', 'de_DE.mo' ), array( 'pl_PL', 'de_DE' ), 'wpcredits-theme', true ),
	array()
);
ck(
	'in a plugin\'s folder, a file named as a theme\'s is left alone',
	wpcpm_translations_stale( array( 'de_DE.mo', 'wpcredits-program-manager-de_DE.mo' ), array(), 'wpcredits-program-manager', false ),
	array( 'wpcredits-program-manager-de_DE.mo' )
);

$wpcpm_tmp_root = sys_get_temp_dir() . '/wpcpm-theme-folder-' . getmypid();
mkdir( $wpcpm_tmp_root . '/a-theme/languages', 0700, true );
mkdir( $wpcpm_tmp_root . '/a-plugin/languages', 0700, true );
mkdir( $wpcpm_tmp_root . '/not-a-theme/languages', 0700, true );
file_put_contents( $wpcpm_tmp_root . '/a-theme/style.css', "/*\nTheme Name: Example Theme\nText Domain: example-theme\n*/\n" );
file_put_contents( $wpcpm_tmp_root . '/a-plugin/a-plugin.php', "<?php\n/**\n * Plugin Name: Example Plugin\n */\n" );
file_put_contents( $wpcpm_tmp_root . '/not-a-theme/style.css', "body { margin: 0; } /* a stylesheet with no theme header */\n" );
ck( 'a folder under a theme\'s style.css is a theme\'s own folder', wpcpm_translations_is_theme_folder( $wpcpm_tmp_root . '/a-theme/languages' ), true );
ck( 'with a slash at the end too', wpcpm_translations_is_theme_folder( $wpcpm_tmp_root . '/a-theme/languages/' ), true );
ck( 'a plugin\'s folder is not', wpcpm_translations_is_theme_folder( $wpcpm_tmp_root . '/a-plugin/languages' ), false );
ck( 'a stylesheet without a theme header does not make one', wpcpm_translations_is_theme_folder( $wpcpm_tmp_root . '/not-a-theme/languages' ), false );
ck( 'a folder that is not there is not', wpcpm_translations_is_theme_folder( $wpcpm_tmp_root . '/nowhere/languages' ), false );
ck( 'this plugin\'s own languages folder is not', wpcpm_translations_is_theme_folder( dirname( __DIR__ ) . '/languages' ), false );
foreach ( array( '/a-theme/style.css', '/a-plugin/a-plugin.php', '/not-a-theme/style.css' ) as $wpcpm_tmp_file ) {
	unlink( $wpcpm_tmp_root . $wpcpm_tmp_file );
}
foreach ( array( '/a-theme/languages', '/a-theme', '/a-plugin/languages', '/a-plugin', '/not-a-theme/languages', '/not-a-theme', '' ) as $wpcpm_tmp_dir ) {
	rmdir( $wpcpm_tmp_root . $wpcpm_tmp_dir );
}

echo "\n=== A catalog cut to its own template ===\n";

// The merged project's export holds the plugin's strings and the theme's; each folder keeps its own.
$template = "msgid \"\"\nmsgstr \"\"\n\"X-Domain: x\\n\"\n\n#: a.php:1\nmsgid \"Save\"\nmsgstr \"\"\n\n#: a.php:2\nmsgctxt \"button\"\nmsgid \"Save\"\nmsgstr \"\"\n\n"
	. "#: a.php:3\nmsgid \"%d call\"\nmsgid_plural \"%d calls\"\nmsgstr[0] \"\"\nmsgstr[1] \"\"\n\n#: a.php:4\nmsgid \"\"\n\"A long line \"\n\"in two parts, with \\\"quotes\\\"\"\nmsgstr \"\"\n";
$own      = wpcpm_translations_template( $template );
ck( 'the template is read: context, plural and a line in parts', array_keys( $own ), array( 'Save', "button\x04Save", '%d call', 'A long line in two parts, with "quotes"' ) );

$pairs = array(
	''                        => "Language: nl\nPlural-Forms: nplurals=2; plural=n != 1;\n",
	'Save'                    => 'Opslaan',
	"button\x04Save"          => 'Bewaren',
	"%d call\x00%d calls"     => "%d gesprek\x00%d gesprekken",
	'A string of the theme'   => 'Een tekst van het thema',
);
$whole = wpcpm_translations_write_mo( $pairs );
ck( 'what is written is a catalog', wpcpm_translations_is_mo( $whole ), true );
$back = wpcpm_translations_read_mo( $whole );
ksort( $pairs );
ck( 'and reads back as it was', $back, $pairs );
ck( 'its strings stand in byte order, as gettext searches them', array_keys( $back ), array( '', "%d call\x00%d calls", 'A string of the theme', 'Save', "button\x04Save" ) );
ck( 'a big-endian catalog reads the same', wpcpm_translations_read_mo( "\x95\x04\x12\xde" . pack( 'N6', 0, 1, 28, 36, 0, 44 ) . pack( 'N2', 4, 44 ) . pack( 'N2', 7, 49 ) . "Save\x00Opslaan\x00" ), array( 'Save' => 'Opslaan' ) );
ck( 'a catalog cut short is refused', wpcpm_translations_read_mo( substr( $whole, 0, -20 ) ), null );
ck( 'an error page is refused', wpcpm_translations_read_mo( '<!DOCTYPE html>' ), null );

$cut = wpcpm_translations_read_mo( (string) wpcpm_translations_cut( $whole, $own ) );
ck( 'the cut keeps the header and the template\'s own strings, plural whole', $cut, array_diff_key( $pairs, array( 'A string of the theme' => 1 ) ) );
ck( 'a catalog that is not one is not cut', wpcpm_translations_cut( 'nonsense', $own ), null );

echo "\n=== The release check ===\n";

$row   = static function ( $locale, $percent, $modified = '' ) {
	return array( 'slug' => strtolower( $locale ), 'locale' => $locale, 'percent' => $percent, 'modified' => $modified );
};
$state = wpcpm_translations_compare(
	array( 'ship' => array( $row( 'nl_NL', 100 ), $row( 'fa_IR', 84 ) ), 'short' => array( $row( 'de_DE', 79 ), $row( 'ca', 8 ) ) ),
	array( 'nl_NL' => '', 'de_DE' => '' )
);
ck( 'a language past the mark with no file is missing', $state['missing'], array( 'fa_IR (84%)' ) );
ck( 'a language with a file that fell under it is told', $state['fallen'], array( 'de_DE (79%)' ) );
$state = wpcpm_translations_compare(
	array( 'ship' => array( $row( 'nl_NL', 100, '2026-12-28 19:16:15' ), $row( 'cs_CZ', 99, '2026-12-28 14:17:07' ), $row( 'mr', 84, '' ) ), 'short' => array() ),
	array( 'nl_NL' => '2026-12-27 10:00:00', 'cs_CZ' => '2026-12-28 14:17:07', 'mr' => '2026-12-01 00:00:00', 'xx_XX' => '' )
);
ck( 'a file older than the last approval is told', $state['older'], array( 'nl_NL' ) );
ck( 'nothing is missing when every language has its file', $state['missing'], array() );
ck( 'a file of a language the project does not have is told', $state['fallen'], array( 'xx_XX (not in the project)' ) );
ck( 'the date of a catalog is read from its header', wpcpm_translations_date( "Language: nl\nPO-Revision-Date: 2026-12-28 19:16:15+0000\n" ), '2026-12-28 19:16:15' );
ck( 'a header with no date gives none', wpcpm_translations_date( 'Language: nl' ), '' );
ck( 'the pick keeps when a language last changed', wpcpm_translations_pick( array( $set( 'pl', 'pl_PL', 98 ) + array( 'last_modified' => '2026-12-28 19:16:15' ) ), 80 )['ship'][0]['modified'], '2026-12-28 19:16:15' );
ck( 'and none when it never did', $pick['ship'][0]['modified'], '' );
ck( 'the project is the merged one', WPCPM_TRANSLATIONS_PROJECT, 'meta/credits' );

echo "\n" . ( $fail ? "$fail FAILURE(S)\n" : "ALL PASS\n" );
exit( $fail ? 1 : 0 );
