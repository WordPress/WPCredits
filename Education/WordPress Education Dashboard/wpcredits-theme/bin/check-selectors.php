<?php
/**
 * Static check: every class the theme dresses is one that something prints.
 *
 * The theme skins markup it does not write. The plugin prints the dashboards, these
 * stylesheets name their classes, and nothing ties the two together: a class the plugin
 * stops printing leaves its rule behind, styling nothing, and the file reads exactly as it
 * did. Anybody tuning such a rule changes nothing on any page.
 *
 * So every class a selector of the theme's stylesheets names, whatever its family, has to be one of these
 * (theme 1.32.54; until then three families were looked up, each in its own way):
 *   - printed: a whole name in a PHP, JS, HTML or JSON file of the plugin or the theme, read without its
 *     comments, in a guide of the plugin, or in the copies of the pages saved in the editor that this folder
 *     keeps for the suites. A name right after a `.` is a selector a script looks for, not a class it prints,
 *     so it vouches for nothing, and neither do a migration, a plan, a design or a note;
 *   - built at run time: its parts are joined at a `-`, `--` or `__`, as `wpcpm-badge--50h` is printed as
 *     `'wpcpm-badge--' . $modifier`. The first part is in the source where a value is put after it, and the rest
 *     is a quoted word somewhere, or a number. These are listed, so a reader can see what was taken on trust;
 *   - an exception: `$elsewhere` below, with the reason for each. An exception that is needed no more fails the
 *     check too, so the list stays short.
 *
 * The plugin's classes the theme's scripts read (theme 1.24.20) are looked up the other way round:
 * every `wpcpm-` name inside a quoted string of the theme's `assets/js/*.js` and of each block's
 * `view.js`, read without comments, has to be in the plugin's own PHP, JS, HTML and JSON source,
 * read without comments too. The plugin's alone, since in the theme the script that reads a name
 * would vouch for it: the header's menu script reads `wpcpm-hb-open`, the class the plugin puts on
 * the root element while its handbook assistant is open. A name that follows a hyphen is part of
 * another, so the data attribute in `[data-wpcpm-handbook-open]` is not read as a class. A miss is
 * listed with the file and line that read it.
 *
 * Usage:  php bin/check-selectors.php [plugin-path]      (run from the theme root)
 *
 * The plugin defaults to `../wpcredits-program-manager`, beside the theme's own folder, which
 * is where both live in the working copy. Exits 1 on a miss, so it sits beside `phpcs` in the
 * same run and fails it the day a class goes.
 *
 * @package WPCreditsTheme
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$theme  = dirname( __DIR__ );
$plugin = isset( $argv[1] ) ? rtrim( $argv[1], '/' ) : dirname( $theme ) . '/wpcredits-program-manager';

if ( ! is_dir( $plugin . '/includes' ) ) {
	fwrite( STDERR, "No plugin at $plugin - pass its path as the first argument.\n" );
	exit( 1 );
}

/**
 * Whether a file sits in one of the folders a walk leaves out, judged by its path below the
 * root.
 *
 * @param string   $root Directory the walk started from.
 * @param string   $path The file's whole path.
 * @param string[] $skip Folder names, each between slashes.
 * @return bool
 */
function wpcredits_skipped( $root, $path, array $skip ) {
	$below = substr( $path, strlen( rtrim( $root, '/' ) ) );

	foreach ( $skip as $part ) {
		if ( false !== strpos( $below, $part ) ) {
			return true;
		}
	}

	return false;
}

/**
 * The source files under a root, by extension.
 *
 * Skips what is not source: version control, the hidden folders where linked worktrees and
 * session files hold other copies of the plugin and the theme (a class only another line of
 * development prints must not vouch for a rule here), dependencies, the development scripts
 * (this one names classes in its own comments) and the documentation. Each is looked for in
 * the path below the root, not in the root's own: a root that is itself a linked worktree
 * sits under `.worktrees/`, and matching the whole path would skip every file of it and
 * leave the check passing with nothing checked.
 *
 * @param string   $root       Directory.
 * @param string[] $extensions Lower-case extensions, without the dot.
 * @return string[] Paths, sorted.
 */
function wpcredits_source_files( $root, array $extensions ) {
	$skip  = array( '/.git/', '/.worktrees/', '/.superpowers/', '/node_modules/', '/vendor/', '/bin/', '/docs/' );
	$files = array();

	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
		$path = $file->getPathname();

		if ( ! $file->isFile() || ! in_array( strtolower( $file->getExtension() ), $extensions, true ) ) {
			continue;
		}

		if ( wpcredits_skipped( $root, $path, $skip ) ) {
			continue;
		}

		$files[] = $path;
	}

	sort( $files );

	return $files;
}

/**
 * Every class a stylesheet's selectors name, with the line each is on.
 *
 * Comments are blanked first, line for line, so a class mentioned in prose is not counted
 * and the line numbers still point into the file. Only the selector of each rule is read -
 * the text between the previous brace and the next `{` - and at-rules are skipped. What is
 * between quotes in a selector, as an address in `[href$=".pdf"]`, is no class.
 *
 * @param string $css The stylesheet.
 * @return array[] Rows of `class`, `line`.
 */
function wpcredits_classes_dressed( $css ) {
	$marked = preg_replace_callback(
		'#/\*.*?\*/#s',
		function ( $m ) {
			return str_repeat( "\n", substr_count( $m[0], "\n" ) );
		},
		$css
	);

	preg_match_all( '/([^{}]*)\{/', $marked, $preludes, PREG_OFFSET_CAPTURE );

	$rows = array();

	foreach ( $preludes[1] as $prelude ) {
		$selector = trim( $prelude[0] );

		if ( '' === $selector || '@' === $selector[0] ) {
			continue;
		}

		$unquoted = preg_replace_callback(
			'/"[^"]*"|\'[^\']*\'/',
			static function ( $m ) {
				return str_repeat( ' ', strlen( $m[0] ) );
			},
			$prelude[0]
		);

		preg_match_all( '/\.(-?[A-Za-z_][A-Za-z0-9_-]*)/', $unquoted, $classes, PREG_OFFSET_CAPTURE );

		foreach ( $classes[1] as $class ) {
			$rows[] = array(
				'class' => $class[0],
				'line'  => substr_count( $marked, "\n", 0, $prelude[1] + $class[1] ) + 1,
			);
		}
	}

	return $rows;
}

/**
 * Whether a name appears whole somewhere in the source.
 *
 * Whole, so `wpcpm-student` is not vouched for by `wpcpm-student__grid`.
 *
 * @param string $corpus Every source file, concatenated.
 * @param string $name   Class name, or a stem ending in `--`.
 * @return bool
 */
function wpcredits_printed( $corpus, $name ) {
	return (bool) preg_match( '/(?<![A-Za-z0-9_-])' . preg_quote( $name, '/' ) . '(?![A-Za-z0-9_-])/', $corpus );
}

/**
 * The alternatives that match one JavaScript string literal, double-quoted, single-quoted or a template
 * literal, with its escapes: what both the comment stripper below and the scan of the scripts' quoted
 * names read a string by, so they cannot come to disagree about where a string ends.
 */
const WPCREDITS_JS_STRING = <<<'REGEX'
"(?:[^"\\\n]|\\.)*"|'(?:[^'\\\n]|\\.)*'|`(?:[^`\\]|\\.)*`
REGEX;

/**
 * A PHP or JavaScript file's source without its comments, so a class named only in a comment is not
 * taken as printed. PHP is read with the tokenizer, which knows a comment from a string holding two
 * slashes; JavaScript by a pattern that keeps every string and drops what is between its quotes only
 * if it is a comment, which a regular expression literal holding a quote would confuse (none of the
 * theme's scripts has one). A JavaScript comment leaves its line breaks behind, or a space, so a line
 * counted in what is returned is the file's line. Any other kind of file is returned as it is: an
 * HTML comment in a template holds a block's attributes, which are printed.
 *
 * @param string $source    The file's contents.
 * @param string $extension Its lower-case extension.
 * @return string
 */
function wpcredits_without_comments( $source, $extension ) {
	if ( 'php' === $extension ) {
		$code = '';

		foreach ( token_get_all( $source ) as $token ) {
			if ( ! is_array( $token ) ) {
				$code .= $token;
			} elseif ( ! in_array( $token[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) {
				$code .= $token[1];
			}
		}

		return $code;
	}

	if ( 'js' === $extension ) {
		// A string is kept whole; a block comment or a line comment, met outside one, is dropped.
		$pattern = '~(' . WPCREDITS_JS_STRING . ')|/\*.*?\*/|//[^\n]*~s';

		return (string) preg_replace_callback(
			$pattern,
			function ( $m ) {
				if ( isset( $m[1] ) && '' !== $m[1] ) {
					return $m[1];
				}

				$breaks = substr_count( $m[0], "\n" );

				return $breaks ? str_repeat( "\n", $breaks ) : ' ';
			},
			$source
		);
	}

	return $source;
}

/**
 * Every whole name in some source that is not a selector: nothing right before it that would make it part of
 * another name, and no `.` either.
 *
 * @param string $source Source without its comments.
 * @return array Name => true.
 */
function wpcredits_names( $source ) {
	preg_match_all( '/(?<![A-Za-z0-9_.-])[A-Za-z][A-Za-z0-9_-]*/', $source, $found );

	return array_fill_keys( $found[0], true );
}

/**
 * How a class is put together at run time, or '' when nothing in the source does: cut at one of its joints
 * (`-`, `--`, `__`), its first part stands in the source right before the end of a string or a value, and the
 * rest is a quoted word of the source; or it ends in a number, and what is before the number stands so.
 *
 * @param string $class  The class.
 * @param string $source Source without its comments.
 * @return string `'first part' . 'rest'`, or ''.
 */
function wpcredits_built( $class, $source ) {
	$joined = static function ( $stem ) use ( $source ) {
		return (bool) preg_match( '/(?<![A-Za-z0-9_.-])' . preg_quote( $stem, '/' ) . '(?=[\'"%]|\$\{|\{\$|<\?)/', $source );
	};

	if ( preg_match( '/^(.*[A-Za-z_-])\d+$/', $class, $number ) && $joined( $number[1] ) ) {
		return "'" . $number[1] . "' . a number";
	}

	preg_match_all( '/(?:--|__|-)/', $class, $joints, PREG_OFFSET_CAPTURE );

	foreach ( array_reverse( $joints[0] ) as $joint ) {
		$stem = substr( $class, 0, $joint[1] + strlen( $joint[0] ) );
		$rest = substr( $class, strlen( $stem ) );

		if ( '' !== $rest && $joined( $stem ) && preg_match( '/[\'"]' . preg_quote( $rest, '/' ) . '[\'"]/', $source ) ) {
			return "'" . $stem . "' . '" . $rest . "'";
		}
	}

	return '';
}

// Classes that neither the plugin nor the theme prints, and who does. A pattern that no longer covers a class
// fails the check: take it out.
$elsewhere = array(
	'/^(?:wp-block-|block-editor-|editor-styles-wrapper$)/' => 'WordPress prints it: a block\'s own class, or the editor\'s',
	'/^(?:admin-bar|always-shown|current-menu-item|has-child|page-numbers|skip-link|wp-site-blocks)$/' => 'WordPress prints it on the site\'s pages',
	'/^(?:forgetmenot|interim-login|privacy-policy-page-link|wp-core-ui|wp-hide-pw|wp-login-logo)$/' => 'WordPress prints it on the sign-in page',
	'/^leaflet-/' => 'the map\'s own script prints it',
	'/^is-style-(?:band|pill)$/' => 'a block style the theme registers: the editor writes it into a page',
	'/^wpc-faq(?:-|__)/' => 'the FAQ page prints it: the page is written in the editor, and its text is not in the theme',
	'/^wpc-nav__partner$/' => 'a menu saved in the Site Editor may still hold it',
);

// What may print a class: the code of both, without its comments; the plugin's guides; and the copy of the
// Partners page, which lives in the editor. A migration names the classes it replaces, so it prints none.
$source = '';

foreach ( array( $plugin, $theme ) as $root ) {
	foreach ( wpcredits_source_files( $root, array( 'php', 'js', 'html', 'json' ) ) as $path ) {
		if ( ! preg_match( '#/inc/migrate-[^/]*\.php$#', $path ) ) {
			$source .= "\n" . wpcredits_without_comments( (string) file_get_contents( $path ), strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ) );
		}
	}
}

foreach ( array_merge( glob( $plugin . '/docs/sections/*.md' ) ?: array(), array( $theme . '/bin/fixtures/saved-partners.html' ) ) as $path ) {
	$source .= "\n" . (string) file_get_contents( $path );
}

// Class name => every `file:line` that dresses it.
$dressed = array();
$sheets  = array_values( array_filter( wpcredits_source_files( $theme, array( 'css' ) ), static function ( $path ) {
	return false === strpos( $path, '/assets/lib/' ); // A library's own sheet dresses what the library draws.
} ) );

foreach ( $sheets as $sheet ) {
	foreach ( wpcredits_classes_dressed( (string) file_get_contents( $sheet ) ) as $row ) {
		$dressed[ $row['class'] ][] = substr( $sheet, strlen( $theme ) + 1 ) . ':' . $row['line'];
	}
}

ksort( $dressed );

$names   = wpcredits_names( $source );
$needed  = array();
$misses  = 0;
$built   = 0;
$allowed = 0;

foreach ( $dressed as $class => $where ) {
	if ( isset( $names[ $class ] ) ) {
		continue;
	}

	foreach ( $elsewhere as $pattern => $reason ) {
		if ( preg_match( $pattern, $class ) ) {
			++$allowed;
			$needed[ $pattern ] = true;
			continue 2;
		}
	}

	$parts = wpcredits_built( $class, $source );

	if ( '' !== $parts ) {
		++$built;
		printf( "  built  .%-44s %s  (%s)\n", $class, $parts, implode( ', ', $where ) );
		continue;
	}

	++$misses;
	printf( "  MISS   .%-44s nothing prints it  (%s)\n", $class, implode( ', ', $where ) );
}

foreach ( array_diff_key( $elsewhere, $needed ) as $pattern => $reason ) {
	++$misses;
	printf( "  STALE  %s  no class needs this exception any more: %s\n", $pattern, $reason );
}

printf(
	"\n%d classes dressed across %d stylesheets: %d built at run time, %d printed by something else, %d printed by nothing.\n",
	count( $dressed ),
	count( $sheets ),
	$built,
	$allowed,
	$misses
);

// Every custom property the theme reads must be one it declares. A `var( --wpc-x )` that is
// never defined resolves to its fallback or to nothing, and the browser says nothing: 1.19.2
// found the report card's input borders drawn in the card hairline and the rating stars
// without a focus ring for exactly this reason.
$token_files = array_merge( glob( $theme . '/*.css' ) ?: array(), glob( $theme . '/assets/css/*.css' ) ?: array() );
$tokens_used = array();
$tokens_set  = array();
foreach ( $token_files as $path ) {
	$css = (string) file_get_contents( $path );
	preg_match_all( '/var\(\s*(--wpc-[a-z0-9-]+)/', $css, $m );
	foreach ( $m[1] as $token ) {
		$tokens_used[ $token ][ basename( $path ) ] = true;
	}
	preg_match_all( '/(--wpc-[a-z0-9-]+)\s*:/', $css, $m );
	foreach ( $m[1] as $token ) {
		$tokens_set[ $token ] = true;
	}
}
$undefined = array_diff_key( $tokens_used, $tokens_set );
foreach ( $undefined as $token => $where ) {
	printf( "  TOKEN  %-44s read but never declared  (%s)\n", $token, implode( ', ', array_keys( $where ) ) );
}
printf( "%d tokens read, %d declared, %d undefined.\n", count( $tokens_used ), count( $tokens_set ), count( $undefined ) );
if ( $undefined ) {
	exit( 1 );
}

// The shared dashboard-table dressing keeps its scope.
//
// One block dresses the Student Report Card's tables, the Institution Dashboard's, the Sponsor
// Dashboard's Usage card and the Administrator Dashboard's queues, so that a manager moving
// between the pages sees one table drawn one way (deep check FFRNT-7). Writing it once meant
// writing it without the page prefixes the rest of the sheet uses, which widened it from "a
// table on a dashboard" to "any table this theme draws", on a post as much as on a dashboard;
// nothing shows it today only because no plugin rule outweighs it yet (the whole-branch review
// of 1.99.0). A rule that dresses several pages has to say which pages it is for.
//
// Two rules, both read off the comment-stripped source:
//   - a block whose selector list names more than one of the four table classes is the shared
//     dressing, and every selector in it has to carry a `.wpc-...-page` body class;
//   - `.wpcpm-usage` and `.wpcpm-admin-table` are dressed nowhere else in this theme, so every
//     selector naming either one has to carry one too.
//
// The Institution Dashboard's own mentee-table card and its narrow-screen stack are left out on
// purpose: those are one page's layout, they were never prefixed, and widening this check to
// them would be a cascade change rather than a scope restored.
$table_classes = array( 'wpcpm-student__table', 'wpcpm-mentee__table', 'wpcpm-usage', 'wpcpm-admin-table' );
$only_here     = array( 'wpcpm-usage', 'wpcpm-admin-table' );
$unscoped      = array();

foreach ( $sheets as $path ) {
	$css = preg_replace( '#/\*.*?\*/#s', '', (string) file_get_contents( $path ) );

	if ( ! preg_match_all( '/([^{}]+)\{/', $css, $blocks ) ) {
		continue;
	}

	foreach ( $blocks[1] as $block ) {
		$selectors = array();
		$named     = array();

		foreach ( explode( ',', $block ) as $selector ) {
			$selector = trim( preg_replace( '/\s+/', ' ', $selector ) );

			if ( '' === $selector || 0 === strpos( $selector, '@' ) ) {
				continue;
			}

			$selectors[] = $selector;

			foreach ( $table_classes as $class ) {
				if ( preg_match( '/\.' . preg_quote( $class, '/' ) . '\b/', $selector ) ) {
					$named[ $class ] = true;
				}
			}
		}

		if ( ! $named ) {
			continue;
		}

		$shared = count( $named ) > 1 || array_intersect( array_keys( $named ), $only_here );

		if ( ! $shared ) {
			continue;
		}

		foreach ( $selectors as $selector ) {
			if ( ! preg_match( '/\.wpc-[a-z0-9-]*-page\b/', $selector ) && preg_match( '/\.wpcpm-/', $selector ) ) {
				$unscoped[ basename( $path ) . '  ' . $selector ] = true;
			}
		}
	}
}

foreach ( array_keys( $unscoped ) as $where ) {
	printf( "  SCOPE  %s\n", $where );
}

printf( "%d shared table selectors without a dashboard body class.\n", count( $unscoped ) );

if ( $unscoped ) {
	exit( 1 );
}

// The plugin's classes the theme's scripts read.
//
// The header's menu script gives the focus back to the Menu button when the handbook assistant
// closes, and it knows the assistant is open by the class the plugin puts on the root element,
// `wpcpm-hb-open`. A class the plugin stops setting leaves the script waiting for a change that
// never comes, and nothing on the page says so. So every `wpcpm-` name inside a quoted string of the
// theme's scripts, read without their comments, has to be in the plugin's own source, read without
// its comments: the plugin's alone, not the corpus above, in which the theme's script would vouch
// for itself. A name right after a hyphen is part of another, as `data-wpcpm-handbook-open` is.
$plugin_corpus = '';

foreach ( wpcredits_source_files( $plugin, array( 'php', 'js', 'html', 'json' ) ) as $path ) {
	$plugin_corpus .= "\n" . wpcredits_without_comments( (string) file_get_contents( $path ), strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ) );
}

$script_files = array_merge( glob( $theme . '/assets/js/*.js' ) ?: array(), glob( $theme . '/blocks/*/view.js' ) ?: array() );
$script_reads = array();
$quoted       = '~' . WPCREDITS_JS_STRING . '~s';

sort( $script_files );

foreach ( $script_files as $path ) {
	$code = wpcredits_without_comments( (string) file_get_contents( $path ), 'js' );

	preg_match_all( $quoted, $code, $strings, PREG_OFFSET_CAPTURE );

	foreach ( $strings[0] as $string ) {
		preg_match_all( '/(?<![A-Za-z0-9_-])wpcpm-[A-Za-z0-9_-]+/', $string[0], $names, PREG_OFFSET_CAPTURE );

		foreach ( $names[0] as $name ) {
			$script_reads[ $name[0] ][] = substr( $path, strlen( $theme ) + 1 ) . ':' . ( substr_count( $code, "\n", 0, $string[1] + $name[1] ) + 1 );
		}
	}
}

ksort( $script_reads );

$script_misses = 0;

foreach ( $script_reads as $name => $where ) {
	if ( ! wpcredits_printed( $plugin_corpus, $name ) ) {
		++$script_misses;
		printf( "  MISS   %-45s the plugin sets it nowhere  (%s)\n", $name, implode( ', ', $where ) );
	}
}

printf( "%d plugin %s read by the theme's scripts, %d set by nothing.\n", count( $script_reads ), 1 === count( $script_reads ) ? 'class' : 'classes', $script_misses );

// Placements the owner ruled, pinned where a later rule could undo them unseen: "dashboards look
// alike", so a block takes the values its neighbors on the same page take. Each is read as the
// rules naming the selector leave it, off the comment-stripped dashboard sheet in source order, at
// a desktop width and at 900px, where the dashboards narrow their inset: a rule that matches later
// wins, so a rule written after the 900px list, or a second rule for the same block, shows here.
//
//   - Nothing of the theme puts the Sponsor Dashboard's help at the foot of the page.
//   - The Sponsor Dashboard's Events card opens its Change the event fold with the room the
//     offers' own fold opens with, and a sub-heading that follows something in a card stands
//     24px under it, as the offers' own sub-headings do.
//   - A card's row action shows only while its card is folded, on the Sponsor Dashboard (plugin
//     1.118.0) and the Administrator Dashboard (plugin 1.119.0): the plugin prints it on every card
//     that has one, open or folded, and one rule outside every query hides it once the card's
//     disclosure is open, whatever opened it, each page's selector on that rule; the row keeps room
//     for it only while the disclosure is folded, so an open card's row is as wide as any open
//     card's.

/**
 * Every style rule of a stylesheet, in source order: its selectors, its declarations and the media
 * query it sits in, '' for none. Comments are dropped first; at-rules other than the rules inside
 * a media query are skipped.
 *
 * @param string $css The stylesheet.
 * @return array[] Rows of `selectors` (string[]), `decls` (property => value) and `media`.
 */
function wpcredits_rules( $css ) {
	$css   = (string) preg_replace( '#/\*.*?\*/#s', '', $css );
	$rules = array();
	$stack = array();
	$buf   = '';
	$len   = strlen( $css );

	for ( $i = 0; $i < $len; $i++ ) {
		$char = $css[ $i ];

		if ( '{' === $char ) {
			$stack[] = trim( $buf );
			$buf     = '';
			continue;
		}

		if ( '}' !== $char ) {
			$buf .= $char;
			continue;
		}

		$prelude = array_pop( $stack );

		if ( is_string( $prelude ) && '' !== $prelude && '@' !== $prelude[0] ) {
			$media = '';

			foreach ( $stack as $outer ) {
				if ( 0 === strpos( $outer, '@media' ) ) {
					$media = $outer;
				}
			}

			$decls = array();

			foreach ( explode( ';', $buf ) as $decl ) {
				$pair = explode( ':', $decl, 2 );

				if ( 2 === count( $pair ) ) {
					$decls[ strtolower( trim( $pair[0] ) ) ] = trim( $pair[1] );
				}
			}

			$rules[] = array(
				'selectors' => array_map( 'trim', explode( ',', (string) preg_replace( '/\s+/', ' ', $prelude ) ) ),
				'decls'     => $decls,
				'media'     => $media,
			);
		}

		$buf = '';
	}

	return $rules;
}

/**
 * One side of a box property, as the rules that name a selector leave it at a width: the last
 * rule in source order that sets it wins, the shorthand read side by side and a longhand after
 * it. A rule inside a `max-width` query counts at that width or narrower; other queries are not
 * read.
 *
 * @param array[] $rules    As `wpcredits_rules()` answers.
 * @param string  $selector One selector, spelled as the sheet spells it.
 * @param string  $box      `padding` or `margin`.
 * @param string  $side     `top`, `right`, `bottom` or `left`.
 * @param int     $width    The viewport's width in pixels.
 * @return string The value, or '' when no rule sets it.
 */
function wpcredits_side( array $rules, $selector, $box, $side, $width ) {
	$sides = array( 'top', 'right', 'bottom', 'left' );
	$value = '';

	foreach ( $rules as $rule ) {
		if ( ! in_array( $selector, $rule['selectors'], true ) ) {
			continue;
		}

		if ( '' !== $rule['media'] ) {
			if ( ! preg_match( '/^@media\s*\(\s*max-width:\s*(\d+)px\s*\)$/', $rule['media'], $max ) || $width > (int) $max[1] ) {
				continue;
			}
		}

		if ( isset( $rule['decls'][ $box ] ) ) {
			$parts = preg_split( '/\s+/', $rule['decls'][ $box ] );
			$four  = array( $parts[0], isset( $parts[1] ) ? $parts[1] : $parts[0], isset( $parts[2] ) ? $parts[2] : $parts[0] );
			$four[] = isset( $parts[3] ) ? $parts[3] : $four[1];
			$value  = $four[ array_search( $side, $sides, true ) ];
		}

		if ( isset( $rule['decls'][ $box . '-' . $side ] ) ) {
			$value = $rule['decls'][ $box . '-' . $side ];
		}
	}

	return $value;
}

/**
 * Whether a rule applies at a width: not inside a query, or inside a `max-width` one the width is
 * within. Other queries are not read, as in `wpcredits_side()`.
 *
 * @param array $rule  One row of `wpcredits_rules()`.
 * @param int   $width The viewport's width in pixels.
 * @return bool
 */
function wpcredits_applies( array $rule, $width ) {
	if ( '' === $rule['media'] ) {
		return true;
	}

	return (bool) preg_match( '/^@media\s*\(\s*max-width:\s*(\d+)px\s*\)$/', $rule['media'], $max ) && $width <= (int) $max[1];
}

/**
 * One property of a selector, as the rules that name it leave it at a width: a side of padding or
 * margin through `wpcredits_side()`, which reads the shorthand, any other property as the last rule
 * that sets it has it.
 *
 * @param array[] $rules    As `wpcredits_rules()` answers.
 * @param string  $selector One selector, spelled as the sheet spells it.
 * @param string  $prop     The property, such as `padding-top` or `border-top`.
 * @param int     $width    The viewport's width in pixels.
 * @return string The value, or '' when no rule sets it.
 */
function wpcredits_declared( array $rules, $selector, $prop, $width ) {
	if ( preg_match( '/^(padding|margin)-(top|right|bottom|left)$/', $prop, $box ) ) {
		return wpcredits_side( $rules, $selector, $box[1], $box[2], $width );
	}

	$value = '';

	foreach ( $rules as $rule ) {
		if ( in_array( $selector, $rule['selectors'], true ) && wpcredits_applies( $rule, $width ) && isset( $rule['decls'][ $prop ] ) ) {
			$value = $rule['decls'][ $prop ];
		}
	}

	return $value;
}

$placed    = wpcredits_rules( (string) file_get_contents( $theme . '/assets/css/dashboard.css' ) );
$misplaced = array();

foreach ( array( 1280, 900 ) as $width ) {
	$fold = wpcredits_side( $placed, '.wpc-sponsor-page .wpcpm-offer__edit[open] > summary', 'margin', 'bottom', $width );
	$got  = wpcredits_side( $placed, '.wpc-sponsor-page .wpcpm-sevent__change[open] > summary', 'margin', 'bottom', $width );

	if ( '' === $fold || $fold !== $got ) {
		$misplaced[] = sprintf( 'the Change the event fold opens %s under its toggle at %dpx, the offers\' fold %s', '' === $got ? 'unset' : $got, $width, '' === $fold ? 'unset' : $fold );
	}
}

// The Sponsor Dashboard's sections' titles and leads, its At a glance strip with its waiting tile's red edge,
// and the Offers card's two columns are gone since WPCredits Program Manager 1.123.78, which draws the page in
// its frame, a view for each section; the placements this checker held them to went with them (theme 1.32.27).
// The module twins that held its sections to the Institution Dashboard's modules went with the Institution
// Dashboard's module rules, which match nothing since that page is drawn in its frame too. The Sponsor
// Dashboard's own module rules stay for a plugin rolled back before 1.123.78, so they are held to the values the
// twins held them to, at every width (the page's phone value is the 900px query's, so 375px reads it too): one
// line and 20px over a section's title, 22px between two sections, a card's bare top, 10px between two cards.
$sponsor_modules = array(
	'.wpc-sponsor-page .wpcpm-module'                                               => array(
		'border-top'  => '1px solid var( --wpc-line-soft )',
		'padding-top' => '20px',
	),
	'.wpc-sponsor-page .wpcpm-module + .wpcpm-module'                               => array( 'margin-top' => '22px' ),
	'.wpc-sponsor-page .wpcpm-module > .wpcpm-sponsor__card'                        => array(
		'border-top'    => '0',
		'margin-bottom' => '0',
		'margin-top'    => '0',
		'padding-top'   => '0',
	),
	'.wpc-sponsor-page .wpcpm-module > .wpcpm-sponsor__card + .wpcpm-sponsor__card' => array( 'margin-top' => '10px' ),
);

foreach ( $sponsor_modules as $selector => $props ) {
	foreach ( array( 1280, 900, 375 ) as $width ) {
		foreach ( $props as $prop => $want ) {
			$got = wpcredits_declared( $placed, $selector, $prop, $width );

			if ( $want !== $got ) {
				$misplaced[] = sprintf( '%s  %s at %dpx is %s, not the module\'s %s', $selector, $prop, $width, '' === $got ? 'unset' : $got, $want );
			}
		}
	}
}

// The help was the third block of the Sponsor Dashboard, under the strip, until plugin 1.123.78 moved its
// links into the frame's menu. No selector of the theme that names the Sponsor Dashboard places it, which is
// what the foot of the page used to need.
foreach ( $placed as $rule ) {
	foreach ( $rule['selectors'] as $selector ) {
		if ( false !== strpos( $selector, '.wpc-sponsor-page' ) && false !== strpos( $selector, '.wpcpm-handbook__resources' ) ) {
			$misplaced[] = sprintf( 'the Sponsor Dashboard\'s help is placed by a rule of its own: %s', $selector );
		}
	}
}

// Each page that draws a card's row action, by the selector of its open card's action.
$hidden = array(
	'.wpc-sponsor-page .wpcpm-sponsor__card:has( > .wpcpm-group__disclosure[open] ) > .wpcpm-sponsor__row-action'               => false,
	'.wpc-administrator-page .wpcpm-administrator__card:has( > .wpcpm-group__disclosure[open] ) > .wpcpm-sponsor__row-action' => false,
);

foreach ( $placed as $rule ) {
	foreach ( array_keys( $hidden ) as $open_action ) {
		if ( in_array( $open_action, $rule['selectors'], true ) && '' === $rule['media'] && isset( $rule['decls']['display'] ) && 'none' === $rule['decls']['display'] ) {
			$hidden[ $open_action ] = true;
		}
	}

	foreach ( $rule['selectors'] as $selector ) {
		if ( false !== strpos( $selector, '.wpcpm-sponsor__row-action ) > .wpcpm-group__disclosure' ) && false === strpos( $selector, '.wpcpm-group__disclosure:not([open])' ) ) {
			$misplaced[] = sprintf( 'a row keeps room for its action while its card is open: %s', $selector );
		}
	}
}

foreach ( $hidden as $open_action => $is_hidden ) {
	if ( ! $is_hidden ) {
		$misplaced[] = sprintf( 'an open card\'s row action is not hidden: no rule outside the queries sets display none on %s', $open_action );
	}
}

// The dashboards' two tables with column headers, the Sponsor Dashboard's Usage card and the
// Administrator Dashboard's queues, are wider than a phone. Each sits in a box the plugin prints
// around it (`.wpcpm-administrator__scroll`, plugin 1.122.35; `.wpcpm-usage__scroll`, plugin
// 1.123.17), a tab stop and a named region, and under 782px the plugin's sheets let that box, not the
// table, scroll sideways, the Usage card's box by the queues' rule value for value (open at 390px the
// Usage card took the page to 595px before either scrolled). This theme dresses the boxes and the
// tables without saying their scroll again, so the plugin's two box rules have to read the same, no
// rule of the plugin's may give either table's own box a display, an overflow or a position, which
// would put the scroll back on the table, and no rule of this theme may give a table's own box or a
// scroll box one, which would undo the scroll on one page and widen it again.
//
// Since plugin 1.123.92 the Administrator Dashboard draws its tables through the shared interface
// parts (`WPCPM_UI::LIVE` holds `administrator`): its queues are `.wpcpm-ui-table`, which the parts'
// sheet stacks row by row on a phone, and the plugin prints no `.wpcpm-administrator__scroll` and
// says no rule for it (the markup went in its b4436e1e, the rule in its 2dce1c5b). Read against that
// plugin, the old comparison held the Usage card's box to a rule nobody writes any more and failed
// on every theme (theme 1.32.28). So each dashboard is read the way the plugin it is given draws it:
//   - a dashboard whose box the plugin's source still prints draws the old way, whatever its switch
//     says (an old branch behind the switch still runs), and its box under 782px has to read the
//     queues' rule of plugin 1.122.35 value for value, so two old-way dashboards still agree with
//     each other and with what the theme's frame on the box was written for;
//   - a dashboard the plugin prints no box for has to be one the parts draw (its name in
//     `WPCPM_UI::LIVE`, read off includes/class-wpcpm-ui.php), and then the parts' sheet has to
//     stack `.wpcpm-ui-table` from a phone's width down (display block on the table and a grid on
//     each row, in a `max-width` query of 782px or less), which is what keeps that page from
//     widening; it is left out of the box comparison, since it has no box;
//   - a dashboard with neither a box nor the parts fails: its wide table has nothing that keeps a
//     phone's page from widening.
// `bin/test-check-selectors.php` runs this against made-up plugins for both directions.
$box_props = array( 'display', 'overflow', 'overflow-x', 'position' );
$phone_box = array();
$said      = array();
$boxes     = array(
	'administrator.css' => array( '.wpcpm-administrator__scroll', 'administrator', 'the Administrator Dashboard\'s boxes' ),
	'sponsor.css'       => array( '.wpcpm-usage__scroll', 'sponsor', 'the Usage card\'s box' ),
);
$queues_box = array( 'display' => 'block', 'overflow-x' => 'auto', 'position' => 'relative' );
$ui_file    = $plugin . '/includes/class-wpcpm-ui.php';
$on_parts   = array();

if ( is_file( $ui_file ) && preg_match( '/const LIVE = array\((.*?)\);/s', wpcredits_without_comments( (string) file_get_contents( $ui_file ), 'php' ), $found ) && preg_match_all( '/\'([a-z0-9-]+)\'/', $found[1], $live ) ) {
	$on_parts = $live[1];
}

foreach ( $boxes as $sheet => $dashboard ) {
	$box               = $dashboard[0];
	$phone_box[ $box ] = array();
	$file              = $plugin . '/assets/css/' . $sheet;

	foreach ( wpcredits_rules( is_file( $file ) ? (string) file_get_contents( $file ) : '' ) as $rule ) {
		if ( in_array( $box, $rule['selectors'], true ) && '@media ( max-width: 782px )' === $rule['media'] ) {
			$phone_box[ $box ] = array_merge( $phone_box[ $box ], array_intersect_key( $rule['decls'], array_flip( $box_props ) ) );
		}
	}

	ksort( $phone_box[ $box ] );
	$said[ $box ] = $phone_box[ $box ] ? implode( '; ', array_map( static function ( $prop, $value ) { return $prop . ': ' . $value; }, array_keys( $phone_box[ $box ] ), $phone_box[ $box ] ) ) : 'unset';
}

$stacked = array(
	'table' => false,
	'row'   => false,
);
$parts   = $plugin . '/assets/css/parts.css';

foreach ( wpcredits_rules( is_file( $parts ) ? (string) file_get_contents( $parts ) : '' ) as $rule ) {
	if ( ! preg_match( '/^@media\s*\(\s*max-width:\s*(\d+)px\s*\)$/', $rule['media'], $max ) || (int) $max[1] > 782 || ! isset( $rule['decls']['display'] ) ) {
		continue;
	}

	if ( in_array( '.wpcpm-ui-table', $rule['selectors'], true ) && 'block' === $rule['decls']['display'] ) {
		$stacked['table'] = true;
	}

	if ( in_array( '.wpcpm-ui-table tr', $rule['selectors'], true ) && 'grid' === $rule['decls']['display'] ) {
		$stacked['row'] = true;
	}
}

foreach ( $boxes as $sheet => $dashboard ) {
	list( $box, $surface, $name ) = $dashboard;

	if ( wpcredits_printed( $plugin_corpus, substr( $box, 1 ) ) ) {
		if ( $queues_box !== $phone_box[ $box ] ) {
			$misplaced[] = sprintf( '%s under 782px read %s in the plugin\'s %s, not the old-way boxes\' display: block; overflow-x: auto; position: relative', $name, $said[ $box ], $sheet );
		}
	} elseif ( ! in_array( $surface, $on_parts, true ) ) {
		$misplaced[] = sprintf( 'the %s dashboard\'s box %s is printed by nothing and the dashboard is not on the shared parts, so its table has nothing that keeps a phone\'s page from widening', $surface, $box );
	} elseif ( ! $stacked['table'] || ! $stacked['row'] ) {
		$misplaced[] = sprintf( 'the %s dashboard draws its tables through the shared parts, and the plugin\'s parts.css does not stack .wpcpm-ui-table on a phone (display block on the table and grid on .wpcpm-ui-table tr, in a max-width query of 782px or less)', $surface );
	}
}

foreach ( array_keys( $boxes ) as $sheet ) {
	$file = $plugin . '/assets/css/' . $sheet;

	foreach ( wpcredits_rules( is_file( $file ) ? (string) file_get_contents( $file ) : '' ) as $rule ) {
		$set = array_intersect_key( $rule['decls'], array_flip( $box_props ) );

		if ( ! $set ) {
			continue;
		}

		foreach ( $rule['selectors'] as $selector ) {
			if ( preg_match( '/\.wpcpm-(usage|admin-table)$/', $selector ) ) {
				$misplaced[] = sprintf( 'the plugin\'s %s  %s sets %s on the table\'s own box, which sits in a box that scrolls on a phone', $sheet, $selector, implode( ', ', array_keys( $set ) ) );
			}
		}
	}
}

foreach ( $sheets as $path ) {
	foreach ( wpcredits_rules( (string) file_get_contents( $path ) ) as $rule ) {
		$set = array_intersect_key( $rule['decls'], array_flip( $box_props ) );

		if ( ! $set ) {
			continue;
		}

		foreach ( $rule['selectors'] as $selector ) {
			if ( preg_match( '/\.wpcpm-(usage|admin-table)$/', $selector ) ) {
				$misplaced[] = sprintf( '%s  %s sets %s on the table\'s own box, which sits in a box that scrolls on a phone', substr( $path, strlen( $theme ) + 1 ), $selector, implode( ', ', array_keys( $set ) ) );
			} elseif ( preg_match( '/\.wpcpm-(usage|administrator)__scroll$/', $selector ) ) {
				$misplaced[] = sprintf( '%s  %s sets %s on the box the plugin lets scroll on a phone', substr( $path, strlen( $theme ) + 1 ), $selector, implode( ', ', array_keys( $set ) ) );
			} elseif ( preg_match( '/\.wpcpm-ui-table(?: tr)?$/', $selector ) ) {
				// A dashboard on the shared parts keeps its page from widening by the parts' stacked table, not a box.
				$misplaced[] = sprintf( '%s  %s sets %s on the parts\' table, which the parts stack on a phone', substr( $path, strlen( $theme ) + 1 ), $selector, implode( ', ', array_keys( $set ) ) );
			}
		}
	}
}

foreach ( $misplaced as $where ) {
	printf( "  PLACE  %s\n", $where );
}

printf( "%d placements off the values their neighbors take.\n", count( $misplaced ) );

if ( $misplaced ) {
	exit( 1 );
}

// The house rule, enforced here too: plain hyphens only, in every text file of the theme. The
// hidden folders are left out as above: another line's working copy is not this theme.
$dashes = array();
$walk   = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $theme, FilesystemIterator::SKIP_DOTS ) );
foreach ( $walk as $file ) {
	$path = $file->getPathname();
	if ( wpcredits_skipped( $theme, $path, array( '/.git/', '/.worktrees/', '/.superpowers/', '/node_modules/' ) ) || ! preg_match( '/\.(php|css|js|json|md|txt|html)$/', $path ) ) {
		continue;
	}
	$text = (string) file_get_contents( $path );
	if ( false !== strpos( $text, "\xE2\x80\x94" ) || false !== strpos( $text, "\xE2\x80\x93" ) ) {
		$dashes[] = substr( $path, strlen( $theme ) + 1 );
	}
}
if ( $dashes ) {
	echo "Em or en dashes (U+2014 / U+2013) in: ", implode( ', ', $dashes ), "\n";
	exit( 1 );
}
echo "No em or en dashes in the theme.\n";

exit( $misses || $script_misses ? 1 : 0 );
