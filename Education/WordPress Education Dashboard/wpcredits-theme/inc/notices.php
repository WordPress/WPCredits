<?php
/**
 * The WPCredits Program Manager's header notices: one band under the WordPress.org bar.
 *
 * The plugin puts a notice at the start of the page's content. On a dashboard that is the top of the
 * window, and in a post or a guide it is the middle of the page, under the title. So the theme prints
 * the notices itself, after the WordPress.org bar and above the site's header, in the same place on
 * every page, and takes the plugin's own place away. A page without that bar keeps the plugin's place,
 * so a notice is never lost.
 *
 * A notice that only says "read this page" is not shown on that page.
 *
 * @package WPCredits_Theme
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Print the reader's notices after the WordPress.org bar.
 *
 * The bar is drawn before the page's content, so the plugin's filter is taken off in time. Where it is
 * not hooked, another part of the site places the notices, and nothing is added.
 *
 * @param string $content The template part, drawn.
 * @param array  $block   The parsed block.
 * @return string
 */
function wpcredits_notices_band( $content, $block ) {
	if ( ! isset( $block['attrs']['slug'] ) || 'wporg-header' !== $block['attrs']['slug'] || ! is_callable( array( 'WPCPM_Notices', 'markup' ) ) ) {
		return $content;
	}

	if ( ! remove_filter( 'the_content', array( 'WPCPM_Notices', 'prepend' ), 5 ) ) {
		return $content;
	}

	// Only here: where another part of the site places the notices, it decides which of them to show.
	add_filter( 'wpcpm_current_notices', 'wpcredits_notices_not_here' );

	return $content . WPCPM_Notices::markup();
}
add_filter( 'render_block_core/template-part', 'wpcredits_notices_band', 10, 2 );

/**
 * Leave out a notice whose every link opens the post or page being read.
 *
 * WordPress itself says which post an address opens, so a permalink, a short address (`?p=7`) and an
 * address with a section or a card's number after it are all known, and two addresses are never taken
 * for the same page because they look alike.
 *
 * @param array<string, string> $notices Audience to notice HTML.
 * @return array<string, string>
 */
function wpcredits_notices_not_here( $notices ) {
	$here = is_singular() ? get_queried_object_id() : 0;

	if ( $here < 1 ) {
		return $notices;
	}

	foreach ( (array) $notices as $audience => $html ) {
		$tags  = new WP_HTML_Tag_Processor( (string) $html );
		$links = array();

		while ( $tags->next_tag( array( 'tag_name' => 'A' ) ) ) {
			$links[] = url_to_postid( (string) $tags->get_attribute( 'href' ) );
		}

		if ( array( $here ) === array_values( array_unique( $links ) ) ) {
			unset( $notices[ $audience ] );
		}
	}

	return $notices;
}
