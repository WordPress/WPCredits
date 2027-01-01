/**
 * Notices - one whose last day has passed goes off a page that was drawn before it ended.
 *
 * The server leaves an ended notice out of every page it draws (`WPCPM_Notices::current()`). A page kept in a cache for
 * some minutes, or left open overnight, was drawn earlier, so each notice with a last day carries the moment it ends, and
 * this takes it away then. Loaded only where such a notice shows. Without it the notice stays until the page is loaded again.
 */
( function () {
	'use strict';

	// A browser's timer holds about 24 days; a later end is waited for a day at a time.
	var LONGEST = 24 * 60 * 60 * 1000;

	var timer = 0;

	/**
	 * Take away every notice that has ended, the strip too when it holds no other, and wait for the next end.
	 */
	function check() {
		var items = document.querySelectorAll( '.wpcpm-notices__item[data-wpcpm-ends]' );
		var now = Date.now();
		var next = Infinity;
		var at, ends, strip;

		for ( at = 0; at < items.length; at++ ) {
			ends = Number( items[ at ].getAttribute( 'data-wpcpm-ends' ) ) * 1000;

			if ( ends > now ) {
				next = Math.min( next, ends );
				continue;
			}

			strip = items[ at ].parentNode;
			strip.removeChild( items[ at ] );

			if ( ! strip.querySelector( '.wpcpm-notices__item' ) ) {
				strip.parentNode.removeChild( strip );
			}
		}

		window.clearTimeout( timer );

		if ( next < Infinity ) {
			timer = window.setTimeout( check, Math.min( next - now, LONGEST ) );
		}
	}

	check();

	// A computer that slept may not have run the timer on time.
	document.addEventListener( 'visibilitychange', check );
}() );
