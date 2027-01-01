<?php
/**
 * The owl on the page that is not there (theme 1.32.53). Its own file, because it is a drawing.
 *
 * On this page the trail up the hero's mountain breaks off. The owl follows it, looks for the rest, and flies on to
 * the flag: what the title says, "This path doesn't lead anywhere. Keep climbing." It moves once, for under five
 * seconds (assets/css/lost-owl.css), and is then a picture of an owl beside the flag; a reader who asks for less motion
 * sees that picture from the start. It says nothing, so screen readers pass it by.
 *
 * @package WPCredits_Theme
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The trail of the 404 page: the hero's, without the stretch that is missing.
 */
const WPCREDITS_LOST_TRAIL = 'M150 384 L330 316 L296 230 L60 186 L118 149.4 M206 93.8 L250 66 L330 12 L430 -14 L378 -44 L390 -70';

/**
 * The owl Need help? and the login screen show, with its wings spread and folded: lost-owl.css shows the one the moment
 * asks for. Drawn in a space of 64 by 64, its feet at 32, 61.
 *
 * @return string
 */
function wpcredits_lost_owl() {
	return '<g class="wpc-lost-owl__body">'
		. '<g class="wpc-lost-owl__spread"><path class="wpc-lost-owl__line wpc-lost-owl__left" d="M19 34C10 28-3 26-13 30c1 5 4 7 8 8-1 4 3 7 8 6 2 4 9 5 15 1" fill="#fff"/>'
		. '<path class="wpc-lost-owl__line wpc-lost-owl__right" d="M45 34c9-6 22-8 32-4-1 5-4 7-8 8 1 4-3 7-8 6-2 4-9 5-15 1" fill="#fff"/></g>'
		. '<path d="M23.5 61q0-4 2.5-4t2.5 4zM35.5 61q0-4 2.5-4t2.5 4z" fill="#f0b849" stroke="#1e1e1e" stroke-width="1.6" stroke-linejoin="round"/>'
		. '<path class="wpc-lost-owl__line" d="M16 34c-3 14 4 23 16 23s19-9 16-23" fill="#eff2ff"/>'
		. '<path class="wpc-lost-owl__line wpc-lost-owl__line--thin" d="M25 44l2 2 2-2M35 44l2 2 2-2M30 50l2 2 2-2" fill="none"/>'
		. '<path class="wpc-lost-owl__line wpc-lost-owl__folded" d="M16 35c-5 5-5.5 13-1.5 18 4-3 6-9 5-16M48 35c5 5 5.5 13 1.5 18-4-3-6-9-5-16" fill="#fff"/>'
		. '<g class="wpc-lost-owl__head">'
		. '<path class="wpc-lost-owl__line" d="M14 6l8 4.5a24 24 0 0 1 20 0L50 6c1 6 1.5 11 1.5 17C51.5 34 43 40 32 40S12.5 34 12.5 23C12.5 17 13 12 14 6z" fill="#fff"/>'
		. '<circle cx="23" cy="23" r="7.6" fill="#eff2ff" stroke="#3858e9" stroke-width="2.6"/><circle cx="41" cy="23" r="7.6" fill="#eff2ff" stroke="#3858e9" stroke-width="2.6"/>'
		. '<path d="M30.6 22q1.4-1.4 2.8 0" fill="none" stroke="#3858e9" stroke-width="2.6" stroke-linecap="round"/>'
		. '<g class="wpc-lost-owl__eyes"><circle cx="23" cy="23.5" r="3" fill="#1e1e1e"/><circle cx="41" cy="23.5" r="3" fill="#1e1e1e"/></g>'
		. '<path d="M32 28.5l3 3.2-3 3.8-3-3.8z" fill="#f0b849" stroke="#1e1e1e" stroke-width="1.6" stroke-linejoin="round"/>'
		. '</g></g>';
}

/**
 * The owl over the mountain: svg markup that `wpcredits_hub_mountain_svg()` takes as its `$extra`.
 *
 * @return string
 */
function wpcredits_lost_owl_on_mountain() {
	return '<g class="wpc-lost-owl"><g class="wpc-lost-owl__ask"><path d="M-10-100c0-7 4-11 10-11s10 4 10 9c0 7-9 7-9 14M1-79v.5" stroke="#fff" stroke-width="11"/><path d="M-10-100c0-7 4-11 10-11s10 4 10 9c0 7-9 7-9 14M1-79v.5" stroke="#3858e9" stroke-width="4"/></g><g class="wpc-lost-owl__lean"><g transform="scale(1.1) translate(-32 -61)">' . wpcredits_lost_owl() . '</g></g></g>';
}

/**
 * The owl by itself, for a phone, where the mountain is not shown.
 *
 * @return string
 */
function wpcredits_lost_owl_alone() {
	return '<div class="wpc-lost-owl-alone" aria-hidden="true"><svg viewBox="-16 0 96 64" width="120" height="80" focusable="false"><g class="wpc-lost-owl wpc-lost-owl--alone">' . wpcredits_lost_owl() . '</g></svg></div>';
}
