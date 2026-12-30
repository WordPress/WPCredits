<?php
/**
 * Plugin Name:       WordPress.org Global Header and Footer
 * Description:       The official wordpress.org header and footer, vendored from WordPress/wporg-mu-plugins, for sites outside the wordpress.org network. Adds the wporg/global-header and wporg/global-footer blocks.
 * Version:           1.0.1
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Author:            WordPress Education
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wporg-global-header-footer
 *
 * The blocks themselves are the WordPress.org project's own code, copied unmodified from
 * `mu-plugins/blocks/global-header-footer` in https://github.com/WordPress/wporg-mu-plugins.
 * The commit they came from is recorded in `vendor/UPSTREAM_SHA`, and `bin/update-vendor.sh`
 * refreshes them — worth running periodically, because that repository's own README warns that
 * changes there "must be tested on all sites": it is the network's internal code and carries no
 * compatibility promise to anybody outside it.
 *
 * **What this file adds is only what the copy needs in order to run off-network.** Nothing in
 * `vendor/` is edited, so re-vendoring is a copy rather than a merge. There is less to shim than
 * there looks:
 *
 * - The Rosetta paths (locale sites, `switch_to_blog()`) all sit behind `is_rosetta_site()`, which
 *   tests `$rosetta instanceof Rosetta_Sites`. Off the network there is no such global and no such
 *   class, and `instanceof` against an undefined class is simply false rather than an error — so
 *   those branches are unreachable here and need nothing.
 * - The global menu is a list of absolute `wordpress.org` URLs written into the source, not
 *   something fetched, so it works anywhere.
 * - The logos are `require`d from `vendor/global-header-footer/images/`, so they are local.
 *
 * @package WPORG_Global_Header_Footer
 */

namespace WPORG_Global_Header_Footer;

defined( 'ABSPATH' ) || exit;

const VENDOR = __DIR__ . '/vendor/global-header-footer';

/**
 * Load the vendored blocks.
 *
 * On `plugins_loaded` rather than at file scope: the vendored code hooks `init` and
 * `rest_api_init` itself, and loading it before WordPress has finished booting its own plugins
 * would register block types before the block registry is ready.
 */
function boot() {
	// A site that is actually on the wordpress.org network already has these, from the real
	// mu-plugin. Registering them twice is a `_doing_it_wrong` for every block on every request.
	if ( function_exists( '\WordPressdotorg\MU_Plugins\Global_Header_Footer\render_global_header' ) ) {
		return;
	}

	if ( ! is_readable( VENDOR . '/blocks.php' ) ) {
		return;
	}

	fill_server_globals();

	require_once VENDOR . '/blocks.php';
}
add_action( 'plugins_loaded', __NAMESPACE__ . '\boot' );

/**
 * Give the vendored code the request variables it reads directly.
 *
 * It reads three of them without checking they exist: `SERVER_NAME` to skip itself on
 * `login.wordpress.org`, and `HTTP_HOST` + `REQUEST_URI` to work out which menu item is the current
 * one. On a web request all three are set and this does nothing. **Under WP-CLI none of them are**,
 * and the undefined-key warnings land in the middle of whatever a cron or a sync was printing —
 * which is how this surfaced: `wp eval` rendering the header printed a PHP warning above it.
 *
 * Filled rather than patched, so `vendor/` stays a copy and re-vendoring stays a copy.
 */
function fill_server_globals() {
	$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );

	// phpcs:disable WordPress.Security.ValidatedSanitizedInput -- Assigning known-safe values from the site's own URL, not reading input.
	if ( ! isset( $_SERVER['SERVER_NAME'] ) ) {
		$_SERVER['SERVER_NAME'] = $host;
	}

	if ( ! isset( $_SERVER['HTTP_HOST'] ) ) {
		$_SERVER['HTTP_HOST'] = $host;
	}

	if ( ! isset( $_SERVER['REQUEST_URI'] ) ) {
		$_SERVER['REQUEST_URI'] = '/';
	}
	// phpcs:enable WordPress.Security.ValidatedSanitizedInput
}

/**
 * The header and footer as they should be placed in a block theme.
 *
 * A convenience for template parts: `wporg_ghf_header()` echoes the same thing as putting
 * `<!-- wp:wporg/global-header /-->` in a template, for themes that render their chrome in PHP.
 *
 * @return string
 */
function header_markup() {
	return do_blocks( '<!-- wp:wporg/global-header /-->' );
}

/**
 * The footer, as above.
 *
 * @return string
 */
function footer_markup() {
	return do_blocks( '<!-- wp:wporg/global-footer /-->' );
}

/**
 * Put the header and footer in a Classic theme.
 *
 * A block theme places these as template parts and WordPress enqueues their stylesheet while
 * rendering the template, which happens before `wp_head()`. A Classic theme calls
 * `get_header()` **after** `wp_head()` has already run, so the same enqueue lands too late and
 * the stylesheet is printed in the footer — the page loads unstyled and then snaps into place.
 *
 * So a Classic theme gets the style enqueued up front instead. `wporg_global_header()` and
 * `wporg_global_footer()` below are what the theme actually calls.
 */
function classic_theme_assets() {
	if ( wp_is_block_theme() || ! apply_filters( 'wporg_ghf_classic_theme', true ) ) {
		return;
	}

	wp_enqueue_style( 'wporg-global-header-footer' );
	wp_enqueue_script( 'wporg-global-header-script' );
}
add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\classic_theme_assets', 20 );

/**
 * Keep the arrows after outside links as text.
 *
 * An iPhone draws the bare character as a blue emoji wherever no typeface of the page holds it. The network's own Inter
 * does (see off_network_styles()), and until that file has loaded, or where it cannot, the variation selector U+FE0E asks
 * for the text form. Only the element the vendored code wraps each arrow in is touched, so an arrow in an address or a
 * label stays as it is, and markup the search cannot read (it is not valid UTF-8) comes back unchanged.
 *
 * @param string $markup The block's markup.
 * @return string
 */
function arrows_as_text( $markup ) {
	$text = preg_replace( '/(class="wp-exclude-emoji">[\x{2190}-\x{2199}])(?=<)/u', "$1\u{FE0E}", (string) $markup );

	return null === $text ? (string) $markup : $text;
}
add_filter( 'render_block_wporg/global-header', __NAMESPACE__ . '\arrows_as_text' );
add_filter( 'render_block_wporg/global-footer', __NAMESPACE__ . '\arrows_as_text' );

/**
 * The two things the footer takes from the network's own theme and fonts, so it looks here as it does there.
 *
 * - The arrows after outside links, from the network's Inter: one file of 2 KB that holds U+2190 to U+2199, which the
 *   Inter of a site off the network usually leaves out. Under a name of its own: a browser never joins it to a site's
 *   Inter, whose weights are declared another way.
 * - The space between the footer's columns. The footer asks for the theme's spacing preset 20, which is 20px in the
 *   network's themes and something else in others.
 *
 * On the block's own stylesheet, which is registered at 200.
 */
function off_network_styles() {
	$css = '@font-face{font-family:"WordPress.org arrows";font-weight:100 900;font-style:normal;font-display:swap;src:url("'
		. esc_url_raw( plugins_url( 'vendor/global-fonts/Inter/Inter-arrows.woff2', __FILE__ ) )
		. '") format("woff2");unicode-range:U+2190-2199}'
		. '.global-header .wp-exclude-emoji,.global-footer .wp-exclude-emoji{font-family:"WordPress.org arrows",Inter,sans-serif}'
		. '.global-footer .global-footer__navigation-container{column-gap:20px}';

	wp_add_inline_style( 'wporg-global-header-footer', $css );
}
add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\off_network_styles', 210 );

require_once __DIR__ . '/template-tags.php';
