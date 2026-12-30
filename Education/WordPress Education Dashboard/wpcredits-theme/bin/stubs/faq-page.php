<?php
/**
 * The FAQ page as the Get involved menu looks it up: `$GLOBALS['faq_page']`, or no such page. The real lookup is
 * inc/site-menu.php's (`wpcredits_site_menu_page()`), checked in bin/test-site-menu.php, and the path is inc/faq.php's.
 *
 * @package WPCredits_Theme
 */

if ( ! defined( 'WPCREDITS_FAQ_SLUG' ) ) {
	define( 'WPCREDITS_FAQ_SLUG', 'faq' );
}

if ( ! function_exists( 'wpcredits_site_menu_page' ) ) {
	function wpcredits_site_menu_page( $path ) {
		return WPCREDITS_FAQ_SLUG === $path ? ( $GLOBALS['faq_page'] ?? null ) : null;
	}
}
