<?php
/**
 * The site header's wrap above 640px (theme 1.24.16), read from the sheet and the part as they are
 * written.
 *
 * The bar was designed to wrap: `.wpc-header__inner { flex-wrap: wrap }`, so a group that does not fit
 * beside the brand drops to a row of its own. That rule never took effect, because the header part's
 * group declares `"flexWrap":"nowrap"` and core prints `flex-wrap: nowrap` for it at the same single
 * class, after this sheet, and the viewer chip of a signed-in Administrator (462px, unable to shrink)
 * pushed the page sideways from 641px to about 806px. The wrap is now said at two classes above 640px.
 *
 * A static check cannot see the cascade; it pins what the cascade rests on: the rule, the class the
 * part gives its group, and the three one-class rules the two-class one must not replace. The render
 * is measured in a browser, at 641, 700, 760, 806, 807, 848 and 900px, in iframes of fixed width.
 *
 * The markup the menu needs (theme 1.24.20): the head mark, the logo link's name, the lone navigation
 * item's marks, and the Menu button, the panel's ID and the class a signed-in reader's header gets,
 * run on the stand-ins of bin/stubs/hub-wp.php over the markup of bin/stubs/header-markup.php. Each
 * class the entry count names is counted on its own (theme 1.24.21), the three filters are hooked at
 * their priority with the arguments they take, the logo link's name is plain text, and the Menu
 * label has its translators note, in the source and in the template.
 *
 * The menu layout (theme 1.24.20), read from the sheet as it is written: each rule the one-row bar, the
 * panel, the account picture, the rows and the signed-out phone row rest on is in the sheet once, in its
 * at-rule, with the declarations the cascade and the layout depend on; every rule of it is under
 * `.wpc-js .wpc-header--menu` and inside the screen query below 1200px; the submenu rules outrank every
 * rule outside the menu layout that reveals a submenu, and core's reveal on focus, each selector weighed
 * on its own (theme 1.24.21); nothing but the open panel and the picture is made visible; and the layout
 * comes after the header rules it restates, so a tie of specificity goes its way. The signed-out phone
 * row is judged inside its own block of the sheet.
 *
 * The menu script (theme 1.24.20): the callbacks hooked on `wp_enqueue_scripts` enqueue it for a
 * signed-in reader alone, deferred, and the handbook launcher's comment names the plugin's class it
 * reads. What the script does on the page is bin/test-header-js.php's to run.
 *
 * Run from the theme root:  php bin/test-header.php
 *
 * @package WPCredits_Theme
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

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
 * A file of the theme.
 *
 * @param string $path Below the theme root.
 * @return string
 */
function theme_file( $path ) {
	return (string) file_get_contents( dirname( __DIR__ ) . '/' . $path );
}

require_once __DIR__ . '/stubs/hub-wp.php';
require_once __DIR__ . '/stubs/header-markup.php';
/**
 * The plugin, as far as the Get involved rows ask it (inc/get-involved.php, theme 1.32.12): while
 * `$GLOBALS['offered_nothing']` is true the reader is a mentor who acts for a sponsor and an institution, so a
 * signed-in reader is offered no row and the header's entries are its own; the Get involved checks set it false.
 */
class WPCPM_Mentors_Dashboard {
	public static function is_mentor() { return ! empty( $GLOBALS['offered_nothing'] ); }
}

class WPCPM_Roles {
	const ROLE_MENTOR = 'wpcpm_mentor';
	public static function user_has_role( $user, $role ) { return false; }
}

class WPCPM_Sponsors_Dashboard {
	public static function is_member( $user = null ) { return ! empty( $GLOBALS['offered_nothing'] ); }
}

class WPCPM_Institutions_Dashboard {
	public static function is_member( $user = null ) { return ! empty( $GLOBALS['offered_nothing'] ); }
}

$GLOBALS['offered_nothing'] = true;

require_once WPCREDITS_THEME_DIR . 'inc/icons.php';
require_once WPCREDITS_THEME_DIR . 'inc/template-tags.php';
require_once WPCREDITS_THEME_DIR . 'inc/hub-content.php';
require_once WPCREDITS_THEME_DIR . 'inc/partners.php';
require_once WPCREDITS_THEME_DIR . 'inc/header.php';
require_once WPCREDITS_THEME_DIR . 'inc/get-involved.php';

/**
 * Every style rule of style.css, or of another sheet of the theme, in the order the sheet has them, each
 * with the at-rules it sits in, comments left out. A rule is a prelude and a body with no braces inside;
 * an at-rule that holds rules (`@media`, `@supports`) is entered, whatever its depth, and one that holds
 * declarations (`@font-face`) is read as a rule of its own.
 *
 * @param string $path The sheet, below the theme root; style.css unless given.
 * @return array[] Each as `array( 'at' => at-rules joined by " > " or '', 'selector' => the selector
 *                 list, whitespace run together, 'declarations' => the declarations, one per entry,
 *                 whitespace run together, 'block' => the number of the innermost at-rule block the
 *                 rule sits in, counted from 1 in the order the sheet opens them, or 0 outside any )`.
 */
function sheet_rules( $path = 'style.css' ) {
	$css    = preg_replace( '#/\*.*?\*/#s', '', theme_file( $path ) );
	$rules  = array();
	$stack  = array();
	$blocks = array();
	$opened = 0;

	preg_match_all( '/\{|\}|"(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\'|[^{}"\']+/s', $css, $tokens );

	$prelude = '';
	$body    = null;
	$depth   = 0;

	foreach ( $tokens[0] as $token ) {
		if ( '{' === $token ) {
			if ( null !== $body ) {
				// A brace inside a rule's body: not a sheet this reader can read.
				$body .= $token;
				++$depth;
				continue;
			}

			$name = trim( preg_replace( '/\s+/', ' ', $prelude ) );

			if ( preg_match( '/^@(?:media|supports|container|layer)\b/', $name ) ) {
				$stack[]  = $name;
				$blocks[] = ++$opened;
				$prelude  = '';
			} else {
				$body = '';
			}

			continue;
		}

		if ( '}' === $token ) {
			if ( null !== $body ) {
				if ( $depth > 0 ) {
					--$depth;
					$body .= $token;
					continue;
				}

				$declarations = array();

				foreach ( explode( ';', $body ) as $declaration ) {
					$declaration = trim( preg_replace( '/\s+/', ' ', $declaration ) );

					if ( '' !== $declaration ) {
						$declarations[] = $declaration . ';';
					}
				}

				$rules[] = array(
					'at'           => implode( ' > ', $stack ),
					'selector'     => trim( preg_replace( '/\s+/', ' ', $prelude ) ),
					'declarations' => $declarations,
					'block'        => $blocks ? end( $blocks ) : 0,
				);

				$body    = null;
				$prelude = '';
			} else {
				array_pop( $stack );
				array_pop( $blocks );
				$prelude = '';
			}

			continue;
		}

		if ( null !== $body ) {
			$body .= $token;
		} else {
			$prelude .= $token;
		}
	}

	return $rules;
}

/**
 * The declarations of every rule whose selector list is exactly the one given, inside exactly the at-rule
 * given (`''` for none), in the order the sheet has them.
 *
 * @param string $selector The selector list, as the sheet writes it.
 * @param string $at       The at-rule, as the sheet writes it, such as `@media ( min-width: 641px )`.
 * @return array[] Each rule's declarations.
 */
function rules_of( $selector, $at = '' ) {
	$found = array();

	foreach ( sheet_rules() as $rule ) {
		if ( $rule['selector'] === $selector && $rule['at'] === $at ) {
			$found[] = $rule['declarations'];
		}
	}

	return $found;
}

/**
 * How many rules of the sheet name a selector list exactly, wherever they sit.
 *
 * @param string $selector The selector list.
 * @return int
 */
function rules_anywhere( $selector ) {
	return count( array_filter( sheet_rules(), static function ( $rule ) use ( $selector ) { return $rule['selector'] === $selector; } ) );
}

echo "=== The wrap above 640px ===\n";

$wide = '@media ( min-width: 641px )';

ck( 'above 640px the bar wraps and its rows sit 4px apart: one rule for `.wpc-header .wpc-header__inner`, two classes deep so it outranks the one-class `flex-wrap: nowrap` and block gap core prints for the part\'s group, in either print order, declaring the wrap and the row gap and nothing else (the column gap stays what it renders with)',
	rules_of( '.wpc-header .wpc-header__inner', $wide ),
	array( array( 'flex-wrap: wrap;', 'row-gap: 4px;' ) ) );

ck( 'that rule is only for the wide bar: no rule of the same two classes outside the 641px query, which would reach the phone block and outrank its one-class padding and height',
	array( rules_anywhere( '.wpc-header .wpc-header__inner' ), rules_of( '.wpc-header .wpc-header__inner' ) ),
	array( 1, array() ) );

echo "\n=== What the wrap rests on ===\n";

$part = new DOMDocument();

libxml_use_internal_errors( true );
$part->loadHTML( '<?xml encoding="UTF-8"><html><body>' . theme_file( 'parts/header.html' ) . '</body></html>' );
libxml_clear_errors();

$xpath  = new DOMXPath( $part );
$has    = static function ( $name ) { return 'contains(concat(" ", normalize-space(@class), " "), " ' . $name . ' ")'; };
$inner  = $xpath->query( '//header[' . $has( 'wpc-header' ) . ']/div[' . $has( 'wp-block-group' ) . '][' . $has( 'wpc-header__inner' ) . ']' );
$inside = $inner->length ? $xpath->query( './div[' . $has( 'wpc-brand' ) . ']', $inner->item( 0 ) )->length : 0;

ck( 'parts/header.html still gives its inner group the class `wpc-header__inner`, as the header\'s one direct child group holding the brand: the hook the wrap rule needs',
	array( $inner->length, $inside, (bool) preg_match( '/<!-- wp:group \{"className":"wpc-header__inner",/', theme_file( 'parts/header.html' ) ) ),
	array( 1, 1, true ) );

$site_title = json_decode( theme_file( 'theme.json' ), true )['styles']['blocks']['core/site-title']['typography'] ?? array();
$name_sized = array();

foreach ( sheet_rules() as $rule ) {
	if ( '.wpc-brand__name' === $rule['selector'] && preg_grep( '/^(font-size|line-height):/', $rule['declarations'] ) ) {
		$name_sized[] = $rule['at'];
	}
}

ck( 'the site\'s name is 30px on a 1.2 line, twice the 15px it showed until 1.24.25: theme.json\'s Site Title style says so, which WordPress prints after the sheet at one class; so no one-class rule of the sheet sizes the name, where it could never show, and the phone\'s size, which follows the window so the name stays on one line (theme 1.32.6), is said at two classes',
	array( $site_title, $name_sized, rules_of( '.wpc-header .wpc-brand__name', '@media ( max-width: 640px )' ) ),
	array( array( 'fontSize' => '30px', 'fontWeight' => '600', 'lineHeight' => '1.2' ), array(), array( array( 'font-size: clamp( 16px, calc( 11.7vw - 26px ), 30px );' ) ) ) );

$justified = static function ( $lines ) {
	return array_values( array_filter( $lines, static function ( $line ) { return 0 === strpos( $line, 'justify-content:' ); } ) );
};

ck( 'the group of the navigation, the help button and the viewer chip ends at the right edge of the content on the wide bar: parts/header.html says "justifyContent":"right" for it, the justification core prints at one class after the sheet, agreeing with the sheet\'s own flex-end (while the part said "center", until 1.24.23, the group sat centered between the brand and the edge); the phone\'s second row still starts under the brand, said at two classes so core\'s rule does not move it, and the phone\'s one-class rule no longer says it',
	array(
		preg_match( '/<!-- wp:group \{"className":"wpc-nav__center","layout":\{[^}]*"justifyContent":"([a-z]+)"/', theme_file( 'parts/header.html' ), $group_layout ) ? $group_layout[1] : '',
		$justified( rules_of( '.wpc-nav__center' )[0] ?? array() ),
		rules_of( '.wpc-header .wpc-nav__center', '@media ( max-width: 640px )' ),
		$justified( rules_of( '.wpc-nav__center', '@media ( max-width: 640px )' )[0] ?? array() ),
	),
	array( 'right', array( 'justify-content: flex-end;' ), array( array( 'justify-content: flex-start;' ) ), array() ) );

ck( 'the bar\'s one-class rules are still one class: the base rule, once, outside any query, with the wrap and the 4px row gap it was designed with, so a later edit does not turn it into a two-class rule that would outrank the phone block\'s',
	array( count( rules_of( '.wpc-header__inner' ) ), array_intersect( array( 'flex-wrap: wrap;', 'row-gap: 4px;', 'column-gap: var( --wpc-chrome-space );' ), rules_of( '.wpc-header__inner' )[0] ?? array() ) ),
	array( 1, array( 'flex-wrap: wrap;', 'row-gap: 4px;', 'column-gap: var( --wpc-chrome-space );' ) ) );

ck( 'the 960px block still narrows the column gap with its one-class `.wpc-header__inner` rule',
	rules_of( '.wpc-header__inner', '@media ( max-width: 960px )' ),
	array( array( 'column-gap: 16px;' ) ) );

$phone = rules_of( '.wpc-header__inner', '@media ( max-width: 640px )' );

ck( 'the 640px block still carries its one-class `.wpc-header__inner` rule, with the height and the padding it sets for the phone\'s two rows',
	array( count( $phone ), array_values( array_intersect( array( 'min-height: 0;', 'padding-bottom: 10px;', 'padding-top: 10px;' ), $phone[0] ?? array() ) ) ),
	array( 1, array( 'min-height: 0;', 'padding-bottom: 10px;', 'padding-top: 10px;' ) ) );

echo "\n=== One line at every width (theme 1.32.6) ===\n";

/**
 * The px value of a `clamp( MIN, calc( Avw - Bpx ), MAX )` or `clamp( MIN, calc( Avw + Bpx ), MAX )`
 * at a window of `$w` pixels, or null for any other shape.
 *
 * @param string $value A declared value.
 * @param int    $w     The window's width in px.
 * @return float|null
 */
function clamp_at( $value, $w ) {
	if ( ! preg_match( '/^clamp\( (\d+)px, calc\( ([\d.]+)vw ([-+]) (\d+)px \), (\d+)px \)$/', $value, $m ) ) {
		return null;
	}

	$preferred = $m[2] * $w / 100 + ( '-' === $m[3] ? -1 : 1 ) * $m[4];

	return round( max( (float) $m[1], min( (float) $m[5], $preferred ) ), 1 );
}

$root_tokens = array();

foreach ( rules_of( ':root' ) as $root_rule ) {
	foreach ( $root_rule as $line ) {
		if ( preg_match( '/^(--wpc-chrome-(?:space|item-pad|chip-gap)): (.+);$/', $line, $m ) ) {
			$root_tokens[ $m[1] ] = $m[2];
		}
	}
}

ck( 'the wide bar\'s spacing follows the window, so its items stay on one line from 1200px, where the signed-in bar starts, up: three tokens, each at its old size from 1440px up and shrinking in a straight line to its least at 1200px, the gap between the brand and the menu 40px to 24px, the side padding of each link 12px to 8px, the gap inside the viewer chip 18px to 10px; at 1200px that is 80px less for an Administrator\'s bar, which wrapped from 1200px to about 1235px with the fixed spacing',
	array(
		$root_tokens,
		array_map( static function ( $v ) { return array( clamp_at( $v, 1200 ), clamp_at( $v, 1320 ), clamp_at( $v, 1440 ), clamp_at( $v, 1920 ) ); }, $root_tokens ),
	),
	array(
		array(
			'--wpc-chrome-space'    => 'clamp( 24px, calc( 6.667vw - 56px ), 40px )',
			'--wpc-chrome-item-pad' => 'clamp( 8px, calc( 1.667vw - 12px ), 12px )',
			'--wpc-chrome-chip-gap' => 'clamp( 10px, calc( 3.333vw - 30px ), 18px )',
		),
		array(
			'--wpc-chrome-space'    => array( 24.0, 32.0, 40.0, 40.0 ),
			'--wpc-chrome-item-pad' => array( 8.0, 10.0, 12.0, 12.0 ),
			'--wpc-chrome-chip-gap' => array( 10.0, 14.0, 18.0, 18.0 ),
		),
	) );

ck( 'the wide bar reads the tokens: the gap between the brand and the menu, the side padding of the menu\'s links and submenu toggles, of the outline button (7px above and below, for its 1px border), and the gap inside the chip; each the rule\'s only spacing that changed',
	array(
		array_values( preg_grep( '/^padding:/', rules_of( '.wpc-header .wpc-nav .wp-block-navigation-item__content, .wpc-header .wpc-nav .wp-block-navigation-submenu__toggle' )[0] ?? array() ) ),
		array_values( preg_grep( '/^padding:/', rules_of( '.wpc-header .wpc-nav .wpc-nav__partner > .wp-block-navigation-item__content' )[0] ?? array() ) ),
		array_values( preg_grep( '/^gap:/', rules_of( '.wpc-viewer' )[0] ?? array() ) ),
	),
	array(
		array( 'padding: 8px var( --wpc-chrome-item-pad );' ),
		array( 'padding: 7px var( --wpc-chrome-item-pad );' ),
		array( 'gap: var( --wpc-chrome-chip-gap );' ),
	) );

ck( 'the items of the group, the navigation, Need help? and the viewer chip, stand 6px apart on every page: the one-class `.wpc-nav__center { gap: 6px }` ties with WordPress\'s `:root :where(.is-layout-flex) { gap: 20px }`, which some pages (the Partners page among them) print after the sheet, so the 6px is said again at two classes, as the column gap alone, leaving the row gaps of a wrapped bar to their own rules',
	array( rules_of( '.wpc-header .wpc-nav__center' ), array_values( preg_grep( '/gap/', rules_of( '.wpc-nav__center' )[0] ?? array() ) ) ),
	array( array( array( 'column-gap: 6px;' ) ), array( 'gap: 6px;' ) ) );

// Measured on the Docker copy on 25 October 2026 (headless Chrome, theme 1.32.6): "Education Directory" is
// 255.7px wide at 30px, so 8.523px per px of its size; on a signed-out phone the rest of the row is 212.8px
// (20px gutters, the 12px gap, the 44px menu button, the group's two 6px gaps, the 37px language, the 67.8px Log
// in), and on a signed-in one 188px (the gutters, 46px kept for the picture, 46px for the language, the 12px gap,
// the 44px Menu button). The language since theme 1.32.41, measured on a local copy on 29 December 2026.
$phone_name = rules_of( '.wpc-header .wpc-brand__name', '@media ( max-width: 640px )' )[0][0] ?? '';
$phone_name = preg_replace( '/^font-size: (.+);$/', '$1', $phone_name );
$fits       = array();

foreach ( array( 360, 375, 390, 414, 430, 480, 640 ) as $phone_w ) {
	$name_w = 8.523 * clamp_at( $phone_name, $phone_w );

	$fits[ $phone_w ] = array( $name_w + 212.8 + 9 <= $phone_w, $name_w + 188 + 9 <= $phone_w );
}

ck( 'on a phone the site\'s name is sized to the window, so it fits on one line beside the signed-out bar\'s menu button, language and Log in and beside the signed-in bar\'s language, picture and Menu button, at every common phone width from 360px to 640px, with at least 9px to spare: 16px at the least, from about 358px down, where from about 350px it takes two lines, and 30px, theme.json\'s size, from about 479px up',
	array( $fits, clamp_at( $phone_name, 325 ), clamp_at( $phone_name, 375 ), clamp_at( $phone_name, 480 ) ),
	array( array_fill_keys( array( 360, 375, 390, 414, 430, 480, 640 ), array( true, true ) ), 16.0, 17.9, 30.0 ) );

echo "\n=== The row spans the window (theme 1.32.6) ===\n";

ck( 'the header row spans the browser width: its one base rule has no `max-width` and no centering margin (`margin: 0` keeps the block gap off it), is as wide as the bar (`width: 100%`), and holds the brand and the menu off the window\'s edges by the page gutter (`padding: 0 var( --wpc-chrome-gutter )`); the wrap, the row gap and the 76px height are what they were, and the gap between the brand and the menu follows the window (below)',
	rules_of( '.wpc-header__inner' ),
	array( array( 'column-gap: var( --wpc-chrome-space );', 'flex-wrap: wrap;', 'margin: 0;', 'min-height: var( --wpc-header-height );', 'padding: 0 var( --wpc-chrome-gutter );', 'row-gap: 4px;', 'width: 100%;' ) ) );

$capped = array();

foreach ( sheet_rules() as $rule ) {
	if ( ! preg_grep( '/^max-width:/', $rule['declarations'] ) ) {
		continue;
	}

	foreach ( explode( ',', $rule['selector'] ) as $capped_selector ) {
		if ( preg_match( '/\.wpc-header(__inner)?(\.[\w-]+)*$/', trim( $capped_selector ) ) ) {
			$capped[] = trim( $rule['at'] . ' ' . $rule['selector'] );
		}
	}
}

ck( 'nothing caps the header\'s width at the shell the row had until 1.32.6: no rule whose selector ends at the header or at its row declares a `max-width` (a cap inside the bar, a dropdown\'s say, is not this check\'s), and the shell token (the measure plus both gutters) is gone from the sheet, so a rule that assumed the cap would name a token that is not there',
	array( $capped, false !== strpos( theme_file( 'style.css' ), 'chrome-shell' ) ),
	array( array(), false ) );

$gutters = array();

foreach ( sheet_rules() as $rule ) {
	if ( ':root' === $rule['selector'] ) {
		foreach ( preg_grep( '/^--wpc-chrome-gutter:/', $rule['declarations'] ) as $declaration ) {
			$gutters[] = array( $rule['at'], $declaration );
		}
	}
}

ck( 'the gutter the row reads is the page\'s: 40px, and 20px from 640px down, each said once, so the brand sits 40px (20px on a phone) from the window\'s left edge and the menu the same from its right',
	$gutters,
	array( array( '', '--wpc-chrome-gutter: 40px;' ), array( '@media ( max-width: 640px )', '--wpc-chrome-gutter: 20px;' ) ) );

$positioned = array();

foreach ( sheet_rules() as $rule ) {
	if ( preg_match( '/wpc-header__inner\s*$/', $rule['selector'] ) && preg_grep( '/^(position|transform):/', $rule['declarations'] ) ) {
		$positioned[] = trim( $rule['at'] . ' ' . $rule['selector'] );
	}
}

ck( 'the header, not its row, is the box a phone\'s open menu hangs from, so the row\'s width does not reach it: `.wpc-header` is positioned in the query that has the menu (the panel as wide as the header, at its foot); no rule positions the row',
	array( rules_of( '.wpc-header', '@media ( max-width: 960px )' ), $positioned ),
	array( array( array( 'position: relative;' ) ), array() ) );

echo "\n=== The markup the menu needs ===\n";

$page_of = static function ( $html ) {
	$doc = new DOMDocument();

	libxml_use_internal_errors( true );
	$doc->loadHTML( '<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>' );
	libxml_clear_errors();

	return new DOMXPath( $doc );
};

$hooked_priority_of = static function ( $hook, $function ) {
	foreach ( isset( $GLOBALS['hooks'][ $hook ] ) ? $GLOBALS['hooks'][ $hook ] : array() as $hooked ) {
		if ( $function === $hooked[0] ) {
			return $hooked[1];
		}
	}

	return null;
};

$hooked_as = static function ( $hook, $function ) {
	foreach ( isset( $GLOBALS['hooks'][ $hook ] ) ? $GLOBALS['hooks'][ $hook ] : array() as $hooked ) {
		if ( $function === $hooked[0] ) {
			return array( $hooked[1], $hooked[2] );
		}
	}

	return null;
};

$printed_by = static function ( $function ) {
	ob_start();
	$function();

	return (string) ob_get_clean();
};

$three_with_submenu = wpcredits_test_three_with_submenu();
$no_extras          = array(
	'help'    => false,
	'student' => false,
	'mentor'  => false,
);

ck( 'the page is marked as running JavaScript first thing in the head: `wpcredits_js_mark()` on `wp_head` at priority 1, printing one line',
	array( $hooked_priority_of( 'wp_head', 'wpcredits_js_mark' ), trim( $printed_by( 'wpcredits_js_mark' ) ) ),
	array( 1, "<script>document.documentElement.classList.add( 'wpc-js' );</script>" ) );

$GLOBALS['logged_in'] = true;

$lone_and_home = static function ( array $items ) use ( $page_of, $has ) {
	$nav = $page_of( wpcredits_lone_nav_item( wpcredits_test_navigation( $items ) ) );

	return array(
		(bool) $nav->query( '//nav[' . $has( 'wpc-nav--lone' ) . ']' )->length,
		(bool) $nav->query( '//nav[' . $has( 'wpc-nav--home' ) . ']' )->length,
	);
};

ck( 'a navigation of one item is marked lone, and home too when its item leads to the home page, with or without the trailing slash; another lone item, and the three items with a submenu, are not marked home',
	array(
		$lone_and_home( array( array( 'Homepage', 'https://site.example/' ) ) ),
		$lone_and_home( array( array( 'Homepage', 'https://site.example' ) ) ),
		$lone_and_home( array( array( 'About', 'https://site.example/about/' ) ) ),
		$lone_and_home( $three_with_submenu ),
	),
	array( array( true, true ), array( true, true ), array( true, false ), array( false, false ) ) );

// A navigation that holds the Get involved item, a visitor's (theme 1.32.12), is a menu, never a lone item: on a
// phone its rows open the menu panel. The two buttons of 1.32.9 to 1.32.11, which the lone count skipped, are
// gone from the navigation; a Home Link wearing their old class is an item like another.
$involve_item = array( 'html' => '<li class="wp-block-navigation-item wpc-involve"><button type="button" class="wpc-involve__toggle" aria-expanded="false" aria-controls="wpc-involve-9">Get involved</button><div class="wpc-involve__panel" id="wpc-involve-9"></div></li>' );

ck( 'the Get involved item makes a navigation a menu: alone, beside a link home, beside another link; one link alone is still lone, and home when it leads home',
	array(
		$lone_and_home( array( $involve_item ) ),
		$lone_and_home( array( array( 'Homepage', 'https://site.example/' ), $involve_item ) ),
		$lone_and_home( array( array( 'About', 'https://site.example/about/' ), $involve_item ) ),
		$lone_and_home( array( array( 'Homepage', 'https://site.example/' ) ) ),
	),
	array( array( false, false ), array( false, false ), array( false, false ), array( true, true ) ) );

/**
 * The PHP files of the theme, below bin/, that hold a text, as paths below the theme's root. Folders
 * of other lines of development and of tools are skipped by the path below the root, so a linked
 * worktree's copy of the theme is never counted, nor a root that is itself one.
 *
 * @param string $needle The text.
 * @return string[] Sorted.
 */
$definitions_of = static function ( $needle ) {
	$root  = dirname( __DIR__ );
	$found = array();

	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
		$below = substr( $file->getPathname(), strlen( $root ) );

		if ( ! $file->isFile() || 'php' !== strtolower( $file->getExtension() ) ) {
			continue;
		}

		foreach ( array( '/.git/', '/.worktrees/', '/.superpowers/', '/node_modules/', '/bin/' ) as $skip ) {
			if ( false !== strpos( $below, $skip ) ) {
				continue 2;
			}
		}

		if ( false !== strpos( (string) file_get_contents( $file->getPathname() ), $needle ) ) {
			$found[] = ltrim( $below, '/' );
		}
	}

	sort( $found );

	return $found;
};

ck( 'functions.php requires inc/header.php right after inc/hub-content.php, and the navigation filter is written once, in inc/header.php',
	array(
		false !== strpos( theme_file( 'functions.php' ), "require_once get_theme_file_path( 'inc/hub-content.php' );\nrequire_once get_theme_file_path( 'inc/header.php' );" ),
		$definitions_of( 'function wpcredits_lone_nav_item(' ),
	),
	array( true, array( 'inc/header.php' ) ) );

ck( 'the lone item\'s filter is hooked at 10 taking one argument, and nothing filters the header\'s group any more: the header is one for everyone',
	array( $hooked_as( 'render_block_core/navigation', 'wpcredits_lone_nav_item' ), isset( $GLOBALS['hooks']['render_block_core/group'] ) ),
	array( array( 10, 1 ), false ) );

$brand_part = preg_match( '#<div class="wp-block-group wpc-brand">(.*?)</div>#s', theme_file( 'parts/header.html' ), $brand_said ) ? $brand_said[1] : '';
$brand_page = $page_of( wpcredits_test_header() );

ck( 'no WordPress mark beside the site\'s name (1.24.24): the header part\'s brand group holds the site title alone, no Site Logo block; nothing in the theme draws the mark in its place, filters the Site Logo block or defines the mark; the stand-in header\'s brand holds no picture; and the login screen\'s brand, the same lockup, prints no mark either',
	array(
		$brand_part,
		$definitions_of( 'render_block_core/site-logo' ),
		$definitions_of( 'function wpcredits_site_logo_fallback(' ),
		$definitions_of( 'function wpcredits_get_logo(' ),
		$brand_page->query( '//div[' . $has( 'wpc-brand' ) . ']//*[self::svg or self::img]' )->length,
		$brand_page->query( '//div[' . $has( 'wpc-brand' ) . ']/*' )->length,
		false !== strpos( theme_file( 'inc/login.php' ), '<svg' ) || false !== strpos( theme_file( 'inc/login.php' ), 'logo(' ),
	),
	array( '<!-- wp:site-title {"level":0,"className":"wpc-brand__name"} /-->', array(), array(), array(), 0, 1, false ) );

/**
 * The classes among those given that a PHP file of the theme does not print in its code, read with the
 * tokenizer without its comments, as whole class names.
 *
 * @param array $files File below the theme root => the classes it prints.
 * @return string[] Each as "file: class".
 */
$classes_missing_from = static function ( array $files ) {
	$missing = array();

	foreach ( $files as $file => $classes ) {
		$code = '';

		foreach ( token_get_all( theme_file( $file ) ) as $token ) {
			if ( ! is_array( $token ) ) {
				$code .= $token;
			} elseif ( ! in_array( $token[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) {
				$code .= $token[1];
			}
		}

		foreach ( $classes as $class ) {
			if ( ! preg_match( '/(?<![A-Za-z0-9_-])' . preg_quote( $class, '/' ) . '(?![A-Za-z0-9_-])/', $code ) ) {
				$missing[] = $file . ': ' . $class;
			}
		}
	}

	return $missing;
};

ck( 'the fixture prints the classes the blocks print: each of wpc-ask, wpc-viewer__link, wpc-viewer__logout, wpc-viewer__avatar and wpc-viewer__signin is in its render.php, read without its comments',
	$classes_missing_from(
		array(
			'blocks/handbook-launcher/render.php' => array( 'wpc-ask' ),
			'blocks/viewer-chip/render.php'       => array( 'wpc-viewer__link', 'wpc-viewer__logout', 'wpc-viewer__avatar', 'wpc-viewer__signin' ),
		)
	),
	array() );

ck( 'the header is one for everyone (theme 1.32.41, the product owner, 29 December 2026): nothing in the sheet or the theme\'s code tells a signed-in reader\'s bar from a visitor\'s, and the retired Menu button and its panel are named nowhere',
	array( preg_match( '/wpc-signed-in|wpc-header--menu|wpc-header--open|wpc-menu-toggle/', theme_file( 'style.css' ) ), $definitions_of( 'wpc-header--menu' ), $definitions_of( 'wpc-menu-toggle' ), is_file( WPCREDITS_THEME_DIR . 'assets/js/header-menu.js' ) ),
	array( 0, array(), array(), false ) );

$chip_php = theme_file( 'blocks/viewer-chip/render.php' );
ck( 'the reader\'s own links stand behind their picture, where a visitor has Log in: a `<details>` whose summary holds the picture, the first name, an arrow and "Your account" for a screen reader, then the Report Cards, Need help? from its own block, and Log out last',
	array( 1 === preg_match( '#<details class="wpc-viewer__account">.*?<summary class="wpc-viewer__summary">.*?wpc-viewer__avatar.*?wpc-viewer__name.*?wpc-viewer__chevron.*?Your account.*?</summary>\s*<div class="wpc-viewer__menu">.*?Student Report Card.*?Mentor Report Card.*?wp:wpcredits/handbook-launcher /.*?wpc-viewer__logout.*?</div>\s*</details>#s', $chip_php ), $definitions_of( 'wp:wpcredits/handbook-launcher' ) ),
	array( true, array( 'blocks/viewer-chip/render.php' ) ) );

ck( 'its list hangs under the picture at the bar\'s right edge, over the page; on a phone, and between the navigation\'s full row and the wide bar, the picture stands alone and the name is kept for screen readers',
	array(
		array_values( preg_grep( '/^(inset|position|z-index)/', rules_of( '.wpc-viewer__menu' )[0] ?? array() ) ),
		in_array( 'clip-path: inset( 50% );', rules_of( '.wpc-viewer__name', '@media ( max-width: 640px )' )[0] ?? array(), true ),
		in_array( 'clip-path: inset( 50% );', rules_of( '.wpc-header .wpcpm-language--menu .wpcpm-language__current > .wpcpm-language__flag + .wpcpm-language__name, .wpc-header .wpc-viewer__name', '@media ( min-width: 960px ) and ( max-width: 1279px )' )[0] ?? array(), true ),
	),
	array( array( 'inset-block-start: calc( 100% + 4px );', 'inset-inline-end: 0;', 'position: absolute;', 'z-index: 60;' ), true, true ) );

/**
 * What a selector weighs against another: its classes, attribute selectors and pseudo-classes. The
 * argument of `:not()` is counted and `:not` itself is not; type selectors and pseudo-elements are not.
 *
 * @param string $selector One selector.
 * @return int
 */
$specificity = static function ( $selector ) {
	$attributes = preg_match_all( '/\[[^\]]*\]/', $selector );
	$selector   = preg_replace( array( '/\[[^\]]*\]/', '/::[a-z-]+/', '/:not\(/' ), array( '', '', '(' ), $selector );

	return $attributes + preg_match_all( '/\.[A-Za-z_-][\w-]*/', $selector ) + preg_match_all( '/:[a-z-]+/', $selector );
};

/**
 * The selectors of a selector list, split at the commas outside parentheses and brackets.
 *
 * @param string $list The selector list.
 * @return string[]
 */
$selectors_of = static function ( $list ) {
	$found   = array();
	$depth   = 0;
	$current = '';

	foreach ( str_split( $list ) as $char ) {
		if ( '(' === $char || '[' === $char ) {
			++$depth;
		} elseif ( ')' === $char || ']' === $char ) {
			--$depth;
		}

		if ( ',' === $char && 0 === $depth ) {
			$found[] = trim( $current );
			$current = '';
			continue;
		}

		$current .= $char;
	}

	$found[] = trim( $current );

	return $found;
};

echo "\n=== The header's script ===\n";

/**
 * The scripts the callbacks hooked on `wp_enqueue_scripts` enqueue, run in priority order through
 * `$GLOBALS['hooks']` for a reader signed in or out; the globals they read and write are put back.
 *
 * @param bool $logged_in Whether the reader is signed in.
 * @return array Handle => `array( src, deps, ver, args )`.
 */
$scripts_enqueued_for = static function ( $logged_in ) {
	$was       = array( $GLOBALS['logged_in'], $GLOBALS['scripts'] );
	$callbacks = isset( $GLOBALS['hooks']['wp_enqueue_scripts'] ) ? $GLOBALS['hooks']['wp_enqueue_scripts'] : array();

	usort( $callbacks, static function ( $a, $b ) { return $a[1] - $b[1]; } );

	$GLOBALS['logged_in'] = $logged_in;
	$GLOBALS['scripts']   = array();

	foreach ( $callbacks as $callback ) {
		call_user_func( $callback[0] );
	}

	$scripts = $GLOBALS['scripts'];

	list( $GLOBALS['logged_in'], $GLOBALS['scripts'] ) = $was;

	return $scripts;
};

$scripts_when_signed_in  = $scripts_enqueued_for( true );
$scripts_when_signed_out = $scripts_enqueued_for( false );

ck( 'the header\'s script is enqueued for everyone: deferred, no dependency, the theme\'s version',
	array( $scripts_when_signed_in, $scripts_when_signed_out === $scripts_when_signed_in ),
	array( array( 'wpcredits-header-details' => array( 'https://site.example/wp-content/themes/wpcredits-theme/assets/js/header-details.js', array(), '9.9.9', array( 'strategy' => 'defer' ) ) ), true ) );


echo "\n=== The open overlay's rows (theme 1.32.8) ===\n";

$overlay_rows = '.wpc-header .wpc-nav .wp-block-navigation__responsive-container.is-menu-open .wp-block-navigation__container';

ck( 'the open phone overlay\'s rows stand 8px apart, every row: measured at 375px and 900px they stood 2px apart, so the two outline buttons at the end of a visitor\'s menu nearly touched; one rule, in the 960px block, saying that and nothing else',
	array( rules_of( $overlay_rows, '@media ( max-width: 960px )' ), rules_anywhere( $overlay_rows ) ),
	array( array( array( 'gap: 8px;' ) ), 1 ) );

// The product owner (theme 1.32.12): core centers the open overlay's column, by the navigation's justification,
// so the links stood centered under the Get involved rows, which read from the left. The overlay's content, its
// list, each item and each submenu stretch to its width, and each link and submenu toggle reads from the left,
// its text 12px in, as the Get involved heading's and the rows' left edge are; its 16px and its weight unchanged.
// Its box is its full width, its 12px padding inside it (`box-sizing: border-box`), so it ends where the rows end,
// at the overlay's right gutter: with the padding outside it, it ran 24px past them, to the window's edge (375px).
// Core's rules are four classes deep; these five and six. Only the open overlay: the signed-in Menu panel and the
// wide bar never have it.
$open_at        = '@media ( max-width: 960px )';
$overlay_column = '.wpc-header .wpc-nav .wp-block-navigation__responsive-container.is-menu-open .wp-block-navigation__responsive-container-content, .wpc-header .wpc-nav .wp-block-navigation__responsive-container.is-menu-open .wp-block-navigation__container, .wpc-header .wpc-nav .wp-block-navigation__responsive-container.is-menu-open .wp-block-navigation-item, .wpc-header .wpc-nav .wp-block-navigation__responsive-container.is-menu-open .wp-block-navigation__submenu-container';
$overlay_links  = '.wpc-header .wpc-nav .wp-block-navigation__responsive-container.is-menu-open .wp-block-navigation-item__content, .wpc-header .wpc-nav .wp-block-navigation__responsive-container.is-menu-open .wp-block-navigation-submenu__toggle';
$core_column    = array(
	'.wp-block-navigation__responsive-container.is-menu-open .wp-block-navigation__responsive-container-content .wp-block-navigation__container',
	'.wp-block-navigation__responsive-container.is-menu-open .wp-block-navigation__responsive-container-content .wp-block-navigation-item',
);

ck( 'the open phone overlay\'s links read from the left, as the Get involved rows above them do: one rule in the 960px block stretches the overlay\'s content, its list, each item and each submenu to the overlay\'s width over core\'s centered column (deeper than core\'s four classes), and the links\' rule there puts each link\'s text at the left, 12px in, 16px as before, its box the overlay\'s width with its padding inside, so it ends where the rows end; the Get involved heading and rows are 12px in too; no rule of the signed-in Menu panel or of the wide bar changes',
	array(
		rules_of( $overlay_column, $open_at ),
		rules_of( $overlay_links, $open_at ),
		rules_of( '.wpc-header .wpc-nav .wp-block-navigation__responsive-container.is-menu-open .wpc-involve-list__title, .wpc-header .wpc-nav .wp-block-navigation__responsive-container.is-menu-open .wpc-involve-list .wpc-involve__link', $open_at ),
		min( array_map( $specificity, $selectors_of( $overlay_column ) ) ) > max( array_map( $specificity, $core_column ) ),
		count( array_filter( sheet_rules(), static function ( $rule ) { return false !== strpos( str_replace( ':not( .is-menu-open )', '', $rule['selector'] ), 'is-menu-open' ) && '@media ( max-width: 960px )' !== $rule['at'] && '@media ( max-width: 640px )' !== $rule['at'] && '@media ( max-width: 960px ) and ( max-height: 340px )' !== $rule['at']; } ) ),
	),
	array(
		array( array( 'align-items: stretch;', 'text-align: left;' ) ),
		array( array( 'box-sizing: border-box;', 'font-size: 16px;', 'justify-content: flex-start;', 'padding: 12px;', 'text-align: left;', 'width: 100%;' ) ),
		array( array( 'padding-left: 12px;', 'padding-right: 12px;' ) ),
		true,
		0,
	) );

// The open menu ends inside the window (theme 1.32.43): it had no height of its own while core keeps the page behind
// it from scrolling, so on a phone its last rows lay under the browser's bar, out of reach.
$open_panel = '.wpc-header .wpc-nav.wp-block-navigation .wp-block-navigation__responsive-container.is-menu-open';
$open_parts = array( '.wp-block-navigation__responsive-close', '.wp-block-navigation__responsive-dialog' );

ck( 'the open menu is no taller than the window under it, its list scrolls inside it, starting below the Close button (a margin: padding would scroll with the rows, which then slid under the button), and a shadow at its lower edge says there is more until the list ends; every wrapper between the two may shrink',
	array(
		array_values( preg_grep( '/^(box-sizing|max-height|overflow)/', rules_of( $open_panel, $open_at )[0] ) ),
		rules_of( $open_panel . ' ' . $open_parts[0] . ', ' . $open_panel . ' ' . $open_parts[1], $open_at ),
		rules_of( $open_panel . ' .wp-block-navigation__responsive-container-content', $open_at ),
	),
	array(
		array( 'box-sizing: border-box;', 'max-height: calc( 100vh - var( --wpc-menu-top, 216px ) );', 'max-height: calc( 100dvh - var( --wpc-menu-top, 216px ) );', 'overflow: hidden;' ),
		array( array( 'display: flex;', 'flex: 0 1 auto;', 'flex-direction: column;', 'margin-top: 0;', 'min-height: 0;' ) ),
		array( array( 'background: linear-gradient( to top, var( --wpc-surface ) 14px, rgba( 255, 255, 255, 0 ) ) bottom / 100% 36px no-repeat local, linear-gradient( to top, rgba( 0, 0, 0, .24 ), rgba( 0, 0, 0, 0 ) ) bottom / 100% 14px no-repeat scroll;', 'flex: 0 1 auto;', 'flex-wrap: nowrap;', 'margin-top: 44px;', 'min-height: 0;', 'overflow-y: auto;', 'overscroll-behavior: contain;', 'padding-bottom: calc( 20px + env( safe-area-inset-bottom, 0px ) );', 'padding-top: 0;' ) ),
	) );

ck( 'the open menu hangs off the header at every width that has it, one rule for all of them: pinned to the window, it covered the header from 641px to 960px wherever the page stood at its top',
	array(
		array_values( preg_grep( '/^(position|top):/', rules_of( $open_panel, $open_at )[0] ) ),
		rules_of( '.wpc-header', $open_at ),
		rules_of( '.wpc-header .wpc-nav.wp-block-navigation', $open_at ),
		count( array_filter( sheet_rules(), static function ( $rule ) use ( $open_panel ) { return '@media ( max-width: 960px ) and ( max-height: 340px )' !== $rule['at'] && 1 === preg_match( '/\.is-menu-open\s*(,|$)/', $rule['selector'] ) && preg_grep( '/^(position|top):/', $rule['declarations'] ); } ) ),
	),
	array( array( 'position: absolute;', 'top: 100%;' ), array( array( 'position: relative;' ) ), array( array( 'position: static;' ) ), 1 ) );

ck( 'in a window too low for the bars and a menu under them (a phone on its side, or a page zoomed to 400%), the open menu takes the whole window under the admin bar: under the header there was room for the Close button and hardly a row',
	rules_of( $open_panel, '@media ( max-width: 960px ) and ( max-height: 340px )' ),
	array( array( 'max-height: calc( 100vh - var( --wp-admin--admin-bar--height, 0px ) );', 'max-height: calc( 100dvh - var( --wp-admin--admin-bar--height, 0px ) );', 'position: fixed;', 'top: var( --wp-admin--admin-bar--height, 0px );' ) ) );

ck( 'while the menu is open, the header stands above the WordPress.org bar (250) and the plugin\'s Help button (99990), which lay over the Close button of a low window and over the last rows of a phone; the admin bar (99999) stays above it',
	rules_of( '.wpc-header-part:has( .is-menu-open )', $open_at ),
	array( array( 'z-index: 99995;' ) ) );

ck( 'in the open menu no row is gray by itself: the row over a submenu, which is always open there, and the first row, which gets the focus as the menu opens, looked like the page the reader is on; under a pointer or the keyboard it is gray like every row',
	rules_of( '.wpc-header .wpc-nav .wp-block-navigation__responsive-container.is-menu-open .wp-block-navigation-item__content:focus:not( :hover ):not( :focus-visible ), .wpc-header .wpc-nav .wp-block-navigation__responsive-container.is-menu-open .wp-block-navigation-submenu__toggle[aria-expanded="true"]:not( :hover ):not( :focus-visible )', $open_at ),
	array( array( 'background: none;' ) ) );

$header_php = theme_file( 'inc/header.php' );
$lone_head  = substr( $header_php, 0, (int) strpos( $header_php, 'function wpcredits_lone_nav_item(' ) );
$lone_doc   = preg_replace( '/\s*\n\s*\*\s*/', ' ', substr( $lone_head, (int) strrpos( $lone_head, '/**' ) ) );

ck( 'the lone-item comment of inc/header.php does not say the theme\'s own items make the menu two or more: with the levels off there is no Partners link, so the menu can still hold one item; it says that the Get involved menu makes a navigation a menu, never a lone item',
	array( false !== strpos( $header_php, 'the theme\'s own items make it two' ), false !== strpos( $lone_doc, 'can still hold one item' ), false !== strpos( $lone_doc, 'never a lone item' ), false !== strpos( $lone_doc, '`wpc-involve`' ) ),
	array( false, true, true, true ) );


echo "\n=== Under the WordPress.org header (theme 1.32.11) ===\n";

// Core spaces every child of the page column but the first: `:where(.wp-site-blocks) > * { margin-block-start: 20px }`.
// The WordPress.org header is the first child and the site header's part the second, so the part
// stood 20px below the dark bar, a white strip between them (WordPress/WPCredits#289).
$gap_sheet = preg_replace( '#/\*.*?\*/#s', '', theme_file( 'style.css' ) );

ck( 'the site header sits flush under the WordPress.org header: the header part takes core\'s top-level gap off at two classes, which outranks core\'s `:where()` rule, as the dashboard and content pages\' mains and the footer do, in one rule of its own outside any at-rule; and the Menu panel\'s height cap no longer takes that gap off the window, since there is none, so the sheet names `--wp--style--block-gap` nowhere outside its comments',
	array(
		rules_of( '.wp-site-blocks > .wpc-header-part' ),
		rules_anywhere( '.wp-site-blocks > .wpc-header-part' ),
		substr_count( $gap_sheet, '--wp--style--block-gap' ),
	),
	array( array( array( 'margin-block-start: 0;' ) ), 1, 0 ) );

$GLOBALS['logged_in'] = false;

// The plugin's language switcher (WPCredits Program Manager, block `wpcpm/language`) sits between the
// navigation and the viewer chip, once; it prints nothing until a translation ships, and nothing without the plugin.
ck( 'parts/header.html places the language switcher once, between the navigation and the viewer chip, and no handbook launcher, which is in the account\'s menu',
	array( substr_count( theme_file( 'parts/header.html' ), '<!-- wp:wpcpm/language /-->' ), (bool) preg_match( '~<!-- wp:navigation [^\n]*/-->\s*<!-- wp:wpcpm/language /-->\s*<!-- wp:wpcredits/viewer-chip /-->~', theme_file( 'parts/header.html' ) ) ),
	array( 1, true )
);

printf( "\n%s (%d checks)\n", $fail ? sprintf( '%d FAILURE(S)', $fail ) : 'ALL PASS', $total );

exit( $fail ? 1 : 0 );
