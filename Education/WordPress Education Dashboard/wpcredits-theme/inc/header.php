<?php
/**
 * The site header's request-time markup.
 *
 * The header part is a template file, so what depends on the request is added to its rendered blocks
 * here: the mark that says the page runs JavaScript, the class a lone navigation item gets, and the script
 * that closes the header's two menus, the account and the language, on a press outside them. The menu itself
 * is the same for everyone (inc/site-menu.php and inc/get-involved.php).
 *
 * @package WPCredits_Theme
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Mark the page as running JavaScript, first thing in the head.
 *
 * The stylesheet opens a submenu under the pointer and in focus where this class is missing, so a reader
 * without JavaScript reaches every link rather than finding a button that cannot open. It is printed ahead of everything else in the head so the layout is right at the first paint, and for
 * every reader: it says what the page can do, not who is reading it.
 */
function wpcredits_js_mark() {
	wp_print_inline_script_tag( "document.documentElement.classList.add( 'wpc-js' );" );
}
add_action( 'wp_head', 'wpcredits_js_mark', 1 );

/**
 * Mark a navigation that holds a single item, so it is not hidden behind a toggle.
 *
 * Below 960px the header collapses its menu into a hamburger, which is the right thing for a
 * menu. This site's menu once held one entry (since 1.32.6 the theme adds its own items at the menu's
 * end, but a signed-in reader is hooked the Partners link alone, and with the partnership levels off
 * there is no Partners link, so the menu can still hold one item), and a mentor testing on a phone
 * reported the obvious: tapping a hamburger to reveal one link looks broken. It is not worth a toggle, an overlay and two taps to reach something that fits beside
 * the logo.
 *
 * So the count is taken here, where the rendered list actually is, and the stylesheet shows a lone
 * item inline instead. Counted from the markup rather than from `$block['innerBlocks']` because a
 * navigation that stores its items in a `wp_navigation` post resolves them at render time and has
 * no inner blocks to count. The moment a second item is added the class stops being applied and
 * the hamburger comes back on its own, with nothing to remember.
 *
 * A navigation that holds the Get involved menu (`wpc-involve`, inc/get-involved.php) is a
 * menu, never a lone item, whatever else it holds: on a phone its rows open the menu panel, under their
 * heading, so the hamburger stays (theme 1.32.12).
 *
 * A lone item that leads to the home page is marked `wpc-nav--home` as well: on a signed-out phone
 * the site title already leads there, so the stylesheet leaves that one link out, and only
 * that one.
 *
 * @param string $content Rendered block HTML.
 * @return string
 */
function wpcredits_lone_nav_item( $content ) {
	if ( ! class_exists( 'WP_HTML_Tag_Processor' ) || false === strpos( $content, 'wpc-nav' ) ) {
		return $content;
	}

	$items = 0;
	$count = new WP_HTML_Tag_Processor( $content );

	while ( $count->next_tag( array( 'class_name' => 'wp-block-navigation-item' ) ) ) {
		// The Get involved menu makes it a menu: on a phone its rows open the panel.
		if ( $count->has_class( 'wpc-involve' ) ) {
			return $content;
		}

		++$items;

		// Two is enough to know it is a real menu; there is no need to walk a long one.
		if ( $items > 1 ) {
			return $content;
		}
	}

	if ( 1 !== $items ) {
		return $content;
	}

	$link = new WP_HTML_Tag_Processor( $content );
	$href = $link->next_tag( array( 'class_name' => 'wp-block-navigation-item__content' ) ) ? $link->get_attribute( 'href' ) : null;

	$nav = new WP_HTML_Tag_Processor( $content );

	if ( ! $nav->next_tag( array( 'tag_name' => 'NAV' ) ) ) {
		return $content;
	}

	$nav->add_class( 'wpc-nav--lone' );

	if ( untrailingslashit( (string) $href ) === untrailingslashit( home_url( '/' ) ) ) {
		$nav->add_class( 'wpc-nav--home' );
	}

	return $nav->get_updated_html();
}
add_filter( 'render_block_core/navigation', 'wpcredits_lone_nav_item' );

/**
 * The header's script: a press outside the account or the language menu closes it, and so do Escape and opening
 * the other one. Both are `<details>`, so each opens and closes without it.
 */
function wpcredits_header_script() {
	wp_enqueue_script(
		'wpcredits-header-details',
		get_theme_file_uri( 'assets/js/header-details.js' ),
		array(),
		WPCREDITS_VERSION,
		array( 'strategy' => 'defer' )
	);
}
add_action( 'wp_enqueue_scripts', 'wpcredits_header_script' );
