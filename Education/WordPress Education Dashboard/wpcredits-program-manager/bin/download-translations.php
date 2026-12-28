<?php
/**
 * Downloads the approved translations from translate.wordpress.org into languages/.
 *
 * A release step, run from the plugin root before the version bump is committed:
 *
 *     php bin/download-translations.php
 *     php bin/download-translations.php --min=50
 *     php bin/download-translations.php --dry-run
 *     php bin/download-translations.php --check
 *
 * It asks translate.wordpress.org which languages the project has, and writes one
 * `wpcredits-program-manager-<locale>.mo` for each that is at least `--min` percent translated
 * (80 unless said). A language that has fallen below the mark loses its file: a student would
 * otherwise read a screen that is half English. Only approved translations are exported.
 *
 * Nothing in languages/ changes unless every download succeeded: the files are fetched into a
 * temporary folder first, each is checked to be a gettext catalog, and only then moved into place.
 *
 * The theme's translations come the same way and from the same project, into the theme's own folder:
 *
 *     php bin/download-translations.php --domain=wpcredits-theme --dir=<theme>/languages
 *
 * There each file is `<locale>.mo`: WordPress loads a catalog in a theme's own folder under that name
 * only. The script sees a theme's folder by the theme's `style.css` in the folder above it.
 *
 * The project holds the plugin's strings and the theme's in one template (Meta Trac #8494), so an
 * export holds both. Each folder keeps the strings of its own template, `<domain>.pot` beside the
 * catalogs, and the rest is left out.
 *
 * `--dry-run` prints the table and writes nothing. `--check` writes nothing either and compares the
 * folder with the project; the release check runs it, so a release cannot leave the languages behind
 * unnoticed. Its exit status is 0 when every language at or over the mark has its file, 1 when one
 * has none, and 2 when translate.wordpress.org could not be read. A file older than the last approval
 * and a file of a language under the mark are told and do not fail the check.
 *
 * @package WPCredits_Program_Manager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

// The project's path on translate.wordpress.org: the merged one. Its two sub-projects, credits-plugin and
// credits-theme, hold an earlier set of strings and no approvals since; a download from them ships too little.
const WPCPM_TRANSLATIONS_PROJECT = 'meta/credits';
const WPCPM_TRANSLATIONS_HOST    = 'https://translate.wordpress.org';
const WPCPM_TRANSLATIONS_DOMAIN  = 'wpcredits-program-manager';
const WPCPM_TRANSLATIONS_MIN     = 80;

/**
 * Which of a project's translation sets ship, and which fall short.
 *
 * A variant (German formal, say) is left out: only a language's default set is exported.
 *
 * @param mixed $sets What the API answered under `translation_sets`.
 * @param int   $min  The percent a language needs to ship.
 * @return array{ship:array<int,array{slug:string,locale:string,percent:int,modified:string}>,short:array<int,array{slug:string,locale:string,percent:int,modified:string}>}|null
 *         Null when the answer is not in the shape this script knows.
 */
function wpcpm_translations_pick( $sets, $min ) {
	if ( ! is_array( $sets ) || ! $sets ) {
		return null;
	}
	$out = array(
		'ship'  => array(),
		'short' => array(),
	);
	foreach ( $sets as $set ) {
		if ( ! is_array( $set ) || ! isset( $set['locale'], $set['slug'], $set['percent_translated'] ) ) {
			return null;
		}
		// A language WordPress has no locale for (Latin, say) comes without one, and cannot ship.
		if ( ! isset( $set['wp_locale'] ) ) {
			continue;
		}
		if ( 'default' !== $set['slug'] || 0 === strpos( (string) $set['wp_locale'], 'en_US' ) ) {
			continue;
		}
		// Both become part of a URL or a file name, so a set whose names are anything but what a
		// locale is made of is passed over (the site lists a few with no WordPress locale at all).
		if ( ! preg_match( '/^[a-z0-9]+(-[a-z0-9]+)*$/', (string) $set['locale'] ) || ! preg_match( '/^[A-Za-z0-9_]+$/', (string) $set['wp_locale'] ) ) {
			continue;
		}
		$percent = (int) $set['percent_translated'];
		if ( 0 === $percent ) {
			continue;
		}
		$row = array(
			'slug'     => (string) $set['locale'],
			'locale'   => (string) $set['wp_locale'],
			'percent'  => $percent,
			// When a translation was last approved; the site answers false for a language with none.
			'modified' => isset( $set['last_modified'] ) && is_string( $set['last_modified'] ) ? $set['last_modified'] : '',
		);
		$out[ $percent >= $min ? 'ship' : 'short' ][] = $row;
	}
	return $out;
}

/**
 * Whether these bytes are a gettext catalog (.mo), in either byte order.
 *
 * @param string $bytes The file's content.
 * @return bool
 */
function wpcpm_translations_is_mo( $bytes ) {
	$magic = substr( (string) $bytes, 0, 4 );
	return "\xde\x12\x04\x95" === $magic || "\x95\x04\x12\xde" === $magic;
}

/**
 * Whether a folder is a theme's own languages folder: the folder above it holds a theme's style.css.
 *
 * @param string $dir The folder the catalogs go into.
 * @return bool
 */
function wpcpm_translations_is_theme_folder( $dir ) {
	$style = dirname( (string) $dir ) . '/style.css';
	return is_file( $style ) && 1 === preg_match( '/^[ \t\/*#@]*Theme Name:/mi', (string) file_get_contents( $style, false, null, 0, 8192 ) );
}

/**
 * A catalog's file name, as WordPress loads it.
 *
 * A plugin's catalog is `<domain>-<locale>.mo`. A catalog in a theme's own folder is `<locale>.mo` and nothing
 * else: WordPress never loads `<domain>-<locale>.mo` from there.
 *
 * @param string $locale The WordPress locale.
 * @param string $domain The text domain.
 * @param bool   $theme  Whether the catalogs go into a theme's own folder.
 * @return string
 */
function wpcpm_translations_file_name( $locale, $domain, $theme ) {
	return $theme ? $locale . '.mo' : $domain . '-' . $locale . '.mo';
}

/**
 * The catalogs in languages/ that belong to none of the shipped locales.
 *
 * @param string[] $present File names in languages/.
 * @param string[] $locales The WordPress locales that ship.
 * @param string   $domain  The text domain a plugin's catalogs are named after.
 * @param bool     $theme   Whether this is a theme's own folder, where a catalog is `<locale>.mo`.
 * @return string[] The file names to remove.
 */
function wpcpm_translations_stale( array $present, array $locales, $domain = WPCPM_TRANSLATIONS_DOMAIN, $theme = false ) {
	$stale   = array();
	$pattern = $theme ? '/^([A-Za-z0-9_]+)\.mo$/' : '/^' . preg_quote( $domain, '/' ) . '-([A-Za-z0-9_]+)\.mo$/';
	foreach ( $present as $name ) {
		if ( preg_match( $pattern, $name, $m ) && ! in_array( $m[1], $locales, true ) ) {
			$stale[] = $name;
		}
	}
	return $stale;
}

/**
 * The strings of a gettext catalog, as it keeps them: a context before its string ("button\x04Save"), a plural
 * after it ("%d call\x00%d calls"), and the header under the empty string.
 *
 * @param string $bytes The file's content.
 * @return array<string,string>|null Null when the bytes are not a whole catalog.
 */
function wpcpm_translations_read_mo( $bytes ) {
	$bytes = (string) $bytes;
	if ( ! wpcpm_translations_is_mo( $bytes ) || strlen( $bytes ) < 28 ) {
		return null;
	}
	$int   = "\xde\x12\x04\x95" === substr( $bytes, 0, 4 ) ? 'V' : 'N';
	$head  = unpack( $int . '3', substr( $bytes, 8, 12 ) );
	$size  = strlen( $bytes );
	$pairs = array();
	for ( $i = 0; $i < $head[1]; $i++ ) {
		$pair = array();
		foreach ( array( $head[2], $head[3] ) as $table ) {
			if ( $table + 8 * $i + 8 > $size ) {
				return null;
			}
			$at = unpack( $int . '2', substr( $bytes, $table + 8 * $i, 8 ) );
			if ( $at[1] + $at[2] > $size ) {
				return null;
			}
			$pair[] = substr( $bytes, $at[2], $at[1] );
		}
		$pairs[ $pair[0] ] = $pair[1];
	}
	return $pairs;
}

/**
 * A gettext catalog of these strings: little-endian, in byte order, without the optional hash table.
 *
 * @param array<string,string> $pairs What `wpcpm_translations_read_mo()` answers.
 * @return string
 */
function wpcpm_translations_write_mo( array $pairs ) {
	ksort( $pairs, SORT_STRING );
	$count  = count( $pairs );
	$tables = array( '', '' );
	$text   = '';
	$start  = 28 + 16 * $count;
	foreach ( array( array_map( 'strval', array_keys( $pairs ) ), array_values( $pairs ) ) as $side => $strings ) {
		foreach ( $strings as $string ) {
			$tables[ $side ] .= pack( 'V2', strlen( $string ), $start + strlen( $text ) );
			$text            .= $string . "\x00";
		}
	}
	return "\xde\x12\x04\x95" . pack( 'V6', 0, $count, 28, 28 + 8 * $count, 0, $start ) . $tables[0] . $tables[1] . $text;
}

/**
 * The strings of a template (.pot), each as a catalog keys it, without its plural.
 *
 * @param string $pot The template's content.
 * @return array<string,true>
 */
function wpcpm_translations_template( $pot ) {
	$strings = array();
	$quoted  = '((?:"(?:[^"\\\\]|\\\\.)*"\s*)+)';
	$read    = static function ( $lines ) {
		preg_match_all( '/"((?:[^"\\\\]|\\\\.)*)"/', $lines, $parts );
		return stripcslashes( implode( '', $parts[1] ) );
	};
	foreach ( (array) preg_split( '/\R{2,}/', (string) $pot ) as $entry ) {
		if ( ! preg_match( '/^msgid ' . $quoted . '/m', $entry, $id ) || '' === $read( $id[1] ) ) {
			continue;
		}
		$context = preg_match( '/^msgctxt ' . $quoted . '/m', $entry, $in ) ? $read( $in[1] ) . "\x04" : '';

		$strings[ $context . $read( $id[1] ) ] = true;
	}
	return $strings;
}

/**
 * A catalog cut to the strings of one template, its header kept.
 *
 * @param string             $bytes    The catalog.
 * @param array<string,true> $template What `wpcpm_translations_template()` answers.
 * @return string|null Null when the bytes are not a whole catalog.
 */
function wpcpm_translations_cut( $bytes, array $template ) {
	$pairs = wpcpm_translations_read_mo( $bytes );
	if ( null === $pairs ) {
		return null;
	}
	foreach ( array_keys( $pairs ) as $key ) {
		$string = explode( "\x00", (string) $key )[0];
		if ( '' !== $string && ! isset( $template[ $string ] ) ) {
			unset( $pairs[ $key ] );
		}
	}
	return wpcpm_translations_write_mo( $pairs );
}

/**
 * When a catalog's last translation was approved, from its header, as translate.wordpress.org writes it.
 *
 * @param string $header The catalog's header.
 * @return string `2026-12-28 19:16:15`, or '' when the header does not say.
 */
function wpcpm_translations_date( $header ) {
	return preg_match( '/^PO-Revision-Date: (\d{4}-\d\d-\d\d \d\d:\d\d:\d\d)/m', (string) $header, $m ) ? $m[1] : '';
}

/**
 * How a folder's catalogs stand against the project.
 *
 * @param array                $pick  What `wpcpm_translations_pick()` answers.
 * @param array<string,string> $files The locales that have a file, each with its catalog's date.
 * @return array{missing:string[],older:string[],fallen:string[]}
 */
function wpcpm_translations_compare( array $pick, array $files ) {
	$out  = array(
		'missing' => array(),
		'older'   => array(),
		'fallen'  => array(),
	);
	$ship = array_column( $pick['ship'], null, 'locale' );
	$low  = array_column( $pick['short'], null, 'locale' );
	foreach ( $ship as $locale => $row ) {
		if ( ! isset( $files[ $locale ] ) ) {
			$out['missing'][] = "$locale ({$row['percent']}%)";
		} elseif ( '' !== $row['modified'] && $files[ $locale ] < $row['modified'] ) {
			$out['older'][] = (string) $locale;
		}
	}
	foreach ( array_keys( array_diff_key( $files, $ship ) ) as $locale ) {
		$out['fallen'][] = $locale . ( isset( $low[ $locale ] ) ? " ({$low[ $locale ]['percent']}%)" : ' (not in the project)' );
	}
	return $out;
}

// Loaded by the test for the functions above: nothing below runs.
if ( defined( 'WPCPM_DOWNLOAD_TRANSLATIONS_AS_LIBRARY' ) ) {
	return;
}

/**
 * Fetches a URL, waiting and trying again when translate.wordpress.org says it was asked too often.
 *
 * @param string $url The address.
 * @return array{status:int,body:string}
 */
function wpcpm_translations_get( $url ) {
	$status = 0;
	$body   = '';
	for ( $attempt = 1; $attempt <= 3; $attempt++ ) {
		$context = stream_context_create(
			array(
				'http' => array(
					'header'        => "User-Agent: WPCredits Program Manager translations\r\n",
					'timeout'       => 30,
					'ignore_errors' => true,
				),
			)
		);
		$body    = @file_get_contents( $url, false, $context ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A command-line tool, outside WordPress.
		$status  = 0;
		$wait    = 15;
		// PHP 8.4 added the function and 8.5 deprecated the variable it replaces.
		$headers = function_exists( 'http_get_last_response_headers' ) ? (array) http_get_last_response_headers() : array();
		if ( ! $headers ) {
			// Read by name, so PHP 8.5 does not report the variable at compile time.
			$local   = get_defined_vars();
			$headers = isset( $local['http_response_header'] ) ? (array) $local['http_response_header'] : array();
		}
		foreach ( $headers as $line ) {
			if ( preg_match( '#^HTTP/\S+ (\d{3})#', $line, $m ) ) {
				$status = (int) $m[1];
			} elseif ( preg_match( '/^retry-after:\s*(\d+)/i', $line, $m ) ) {
				$wait = min( 60, max( 1, (int) $m[1] ) );
			}
		}
		if ( 429 !== $status || 3 === $attempt ) {
			break;
		}
		sleep( $wait );
	}
	return array(
		'status' => $status,
		'body'   => false === $body ? '' : (string) $body,
	);
}

/**
 * Stops with a sentence. The status is 2, so the release check can tell "could not look" from "a language is missing".
 *
 * @param string $sentence What went wrong.
 * @return void
 */
function wpcpm_translations_stop( $sentence ) {
	fwrite( STDERR, $sentence . " Nothing in languages/ was changed.\n" );
	exit( 2 );
}

$wpcpm_project = WPCPM_TRANSLATIONS_PROJECT;
$wpcpm_min     = WPCPM_TRANSLATIONS_MIN;
$wpcpm_dry     = false;
$wpcpm_check   = false;
$wpcpm_domain  = WPCPM_TRANSLATIONS_DOMAIN;
$wpcpm_dir     = dirname( __DIR__ ) . '/languages';
foreach ( array_slice( $argv, 1 ) as $wpcpm_arg ) {
	if ( 0 === strpos( $wpcpm_arg, '--project=' ) ) {
		$wpcpm_project = substr( $wpcpm_arg, 10 );
	} elseif ( preg_match( '/^--min=(\d{1,3})$/', $wpcpm_arg, $wpcpm_m ) ) {
		$wpcpm_min = min( 100, (int) $wpcpm_m[1] );
	} elseif ( preg_match( '/^--domain=([a-z0-9-]+)$/', $wpcpm_arg, $wpcpm_m ) ) {
		$wpcpm_domain = $wpcpm_m[1];
	} elseif ( 0 === strpos( $wpcpm_arg, '--dir=' ) ) {
		$wpcpm_dir = rtrim( substr( $wpcpm_arg, 6 ), '/' );
	} elseif ( '--dry-run' === $wpcpm_arg ) {
		$wpcpm_dry = true;
	} elseif ( '--check' === $wpcpm_arg ) {
		$wpcpm_check = true;
	} else {
		wpcpm_translations_stop( "Unknown argument: $wpcpm_arg." );
	}
}
if ( ! preg_match( '#^[a-z0-9-]+(/[a-z0-9-]+)*$#', $wpcpm_project ) ) {
	wpcpm_translations_stop( 'Say which project to read: --project=meta/<slug>, as translate.wordpress.org names it.' );
}

if ( ! is_dir( $wpcpm_dir ) ) {
	wpcpm_translations_stop( "There is no folder $wpcpm_dir." );
}
$wpcpm_theme    = wpcpm_translations_is_theme_folder( $wpcpm_dir );
$wpcpm_pot      = $wpcpm_dir . '/' . $wpcpm_domain . '.pot';
$wpcpm_template = is_file( $wpcpm_pot ) ? wpcpm_translations_template( (string) file_get_contents( $wpcpm_pot ) ) : array();
if ( ! $wpcpm_template ) {
	wpcpm_translations_stop( "There is no template $wpcpm_domain.pot in $wpcpm_dir to say which strings are this folder's." );
}

$wpcpm_api = wpcpm_translations_get( WPCPM_TRANSLATIONS_HOST . '/api/projects/' . $wpcpm_project . '/' );
if ( 404 === $wpcpm_api['status'] ) {
	wpcpm_translations_stop( "translate.wordpress.org has no project $wpcpm_project." );
}
if ( 200 !== $wpcpm_api['status'] ) {
	wpcpm_translations_stop( "translate.wordpress.org answered {$wpcpm_api['status']} for the project." );
}
$wpcpm_data = json_decode( $wpcpm_api['body'], true );
$wpcpm_pick = wpcpm_translations_pick( is_array( $wpcpm_data ) && isset( $wpcpm_data['translation_sets'] ) ? $wpcpm_data['translation_sets'] : null, $wpcpm_min );
if ( null === $wpcpm_pick ) {
	wpcpm_translations_stop( 'translate.wordpress.org answered in a shape this script does not know.' );
}

if ( $wpcpm_check ) {
	$wpcpm_files = array();
	foreach ( (array) glob( $wpcpm_dir . '/*.mo' ) as $wpcpm_file ) {
		// Every catalog of this folder is stale when no locale ships: the same rule that removes them names them.
		if ( ! wpcpm_translations_stale( array( basename( $wpcpm_file ) ), array(), $wpcpm_domain, $wpcpm_theme ) ) {
			continue;
		}
		$wpcpm_pairs = wpcpm_translations_read_mo( (string) file_get_contents( $wpcpm_file ) );

		$wpcpm_files[ substr( basename( $wpcpm_file, '.mo' ), $wpcpm_theme ? 0 : strlen( $wpcpm_domain ) + 1 ) ] = wpcpm_translations_date( isset( $wpcpm_pairs[''] ) ? $wpcpm_pairs[''] : '' );
	}
	$wpcpm_state = wpcpm_translations_compare( $wpcpm_pick, $wpcpm_files );
	if ( $wpcpm_state['older'] ) {
		echo 'NOTE: approved since these files were taken: ' . implode( ', ', $wpcpm_state['older'] ) . ".\n";
	}
	if ( $wpcpm_state['fallen'] ) {
		echo "NOTE: under $wpcpm_min% and still in the build: " . implode( ', ', $wpcpm_state['fallen'] ) . ".\n";
	}
	if ( $wpcpm_state['missing'] ) {
		echo "MISSING: at least $wpcpm_min% approved on translate.wordpress.org and not in the build: " . implode( ', ', $wpcpm_state['missing'] ) . ".\n";
		exit( 1 );
	}
	echo 'Every language at or over ' . $wpcpm_min . '% is in the build: ' . count( $wpcpm_pick['ship'] ) . ".\n";
	exit( 0 );
}

$wpcpm_tmp = sys_get_temp_dir() . '/wpcpm-translations-' . getmypid();
if ( ! $wpcpm_dry && ! mkdir( $wpcpm_tmp, 0700 ) ) {
	wpcpm_translations_stop( 'The temporary folder could not be made.' );
}
foreach ( $wpcpm_pick['ship'] as $wpcpm_row ) {
	if ( $wpcpm_dry ) {
		continue;
	}
	$wpcpm_mo = wpcpm_translations_get( WPCPM_TRANSLATIONS_HOST . '/projects/' . $wpcpm_project . '/' . $wpcpm_row['slug'] . '/default/export-translations/?format=mo' );
	$wpcpm_own = 200 === $wpcpm_mo['status'] ? wpcpm_translations_cut( $wpcpm_mo['body'], $wpcpm_template ) : null;
	if ( null === $wpcpm_own ) {
		array_map( 'unlink', (array) glob( $wpcpm_tmp . '/*' ) );
		rmdir( $wpcpm_tmp );
		wpcpm_translations_stop( "The export for {$wpcpm_row['locale']} answered {$wpcpm_mo['status']}, or was not a gettext catalog." );
	}
	file_put_contents( $wpcpm_tmp . '/' . wpcpm_translations_file_name( $wpcpm_row['locale'], $wpcpm_domain, $wpcpm_theme ), $wpcpm_own );
}

$wpcpm_locales = array_column( $wpcpm_pick['ship'], 'locale' );
$wpcpm_stale   = wpcpm_translations_stale( array_map( 'basename', (array) glob( $wpcpm_dir . '/*.mo' ) ), $wpcpm_locales, $wpcpm_domain, $wpcpm_theme );
if ( ! $wpcpm_dry ) {
	foreach ( (array) glob( $wpcpm_tmp . '/*.mo' ) as $wpcpm_file ) {
		rename( $wpcpm_file, $wpcpm_dir . '/' . basename( $wpcpm_file ) );
	}
	rmdir( $wpcpm_tmp );
	foreach ( $wpcpm_stale as $wpcpm_name ) {
		unlink( $wpcpm_dir . '/' . $wpcpm_name );
	}
}

echo 'Files in ' . $wpcpm_dir . ' are named ' . wpcpm_translations_file_name( '<locale>', $wpcpm_domain, $wpcpm_theme ) . ( $wpcpm_theme ? " (a theme's own folder).\n" : ".\n" );
echo ( $wpcpm_dry ? 'Would ship' : 'Shipped' ) . " (at least $wpcpm_min%):\n";
foreach ( $wpcpm_pick['ship'] as $wpcpm_row ) {
	echo "  {$wpcpm_row['locale']}  {$wpcpm_row['percent']}%\n";
}
echo $wpcpm_pick['ship'] ? '' : "  none\n";
echo "Started, below the mark:\n";
foreach ( $wpcpm_pick['short'] as $wpcpm_row ) {
	echo "  {$wpcpm_row['locale']}  {$wpcpm_row['percent']}%\n";
}
echo $wpcpm_pick['short'] ? '' : "  none\n";
if ( $wpcpm_stale ) {
	echo ( $wpcpm_dry ? 'Would remove: ' : 'Removed: ' ) . implode( ', ', $wpcpm_stale ) . "\n";
}
