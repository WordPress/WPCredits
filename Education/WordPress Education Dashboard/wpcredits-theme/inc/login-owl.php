<?php
/**
 * The owl on the login screen. Its own file, because it is a drawing: inc/login.php holds none, so the brand
 * on the card stays the site's name alone, as in the header.
 *
 * @package WPCredits_Theme
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The owl that sits on the card and reads: the one Need help? shows while the site writes an answer
 * (the plugin's assets/images/waiting-owl.svg), drawn larger and with wings.
 *
 * It is part of the page and not a picture of its own, so login.css can answer the form: the owl holds
 * the book over its eyes while a password field is in use. It says nothing, so screen readers pass it by.
 *
 * @return string
 */
function wpcredits_login_owl() {
	return '<div class="wpc-login__owl" aria-hidden="true"><svg viewBox="0 0 64 64" width="128" height="128" focusable="false">'
		. '<path d="M25.5 55v6.5M22 62.2l3.5-3 3.5 3M38.5 55v6.5M35 62.2l3.5-3 3.5 3" fill="none" stroke="#1e1e1e" stroke-width="4.4" stroke-linecap="round" stroke-linejoin="round"/>'
		. '<path d="M25.5 55v6.5M22 62.2l3.5-3 3.5 3M38.5 55v6.5M35 62.2l3.5-3 3.5 3" fill="none" stroke="#f0b849" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>'
		. '<path class="wpc-login__owl-line" d="M16 34c-3 14 4 22 16 22s19-8 16-22z" fill="#eff2ff"/>'
		. '<path class="wpc-login__owl-line" d="M27 41l2 2 2-2M33 41l2 2 2-2" fill="none" stroke-width="1.6"/>'
		. '<g class="wpc-login__owl-head">'
		. '<path class="wpc-login__owl-line" d="M14 6l8 4.5a24 24 0 0 1 20 0L50 6c1 6 1.5 11 1.5 17C51.5 34 43 40 32 40S12.5 34 12.5 23C12.5 17 13 12 14 6z" fill="#fff"/>'
		. '<circle cx="23" cy="23" r="7.6" fill="#eff2ff" stroke="#3858e9" stroke-width="2.6"/>'
		. '<circle cx="41" cy="23" r="7.6" fill="#eff2ff" stroke="#3858e9" stroke-width="2.6"/>'
		. '<path d="M30.6 22q1.4-1.4 2.8 0" fill="none" stroke="#3858e9" stroke-width="2.6" stroke-linecap="round"/>'
		. '<g class="wpc-login__owl-eyes"><g class="wpc-login__owl-pupils"><circle cx="23" cy="23" r="3" fill="#1e1e1e"/><circle cx="41" cy="23" r="3" fill="#1e1e1e"/></g></g>'
		. '<path d="M32 28.5l3 3.2-3 3.8-3-3.8z" fill="#f0b849" stroke="#1e1e1e" stroke-width="1.6" stroke-linejoin="round"/>'
		. '</g>'
		. '<g class="wpc-login__owl-book">'
		. '<path class="wpc-login__owl-line" d="M32 51.5C27 48.5 19 48 12 49.5V61c7-1.5 15-1 20 1.5 5-2.5 13-3 20-1.5V49.5c-7-1.5-15-1-20 2zM32 51.5v11" fill="#fff"/>'
		. '<path class="wpc-login__owl-page" d="M32 51.5c5-3 11-3.5 16-2.8V59c-5-.5-11 .5-16 3.3z" fill="#eff2ff" stroke="#3858e9" stroke-width="1.6" stroke-linejoin="round"/>'
		. '</g>'
		. '<path class="wpc-login__owl-line wpc-login__owl-wing" d="M16.5 36c-5 3-7 9-4.5 16 5-1.5 8-6 8.5-12z" fill="#fff"/>'
		. '<path class="wpc-login__owl-line wpc-login__owl-wing wpc-login__owl-wing--right" d="M47.5 36c5 3 7 9 4.5 16-5-1.5-8-6-8.5-12z" fill="#fff"/>'
		. '</svg></div>';
}
