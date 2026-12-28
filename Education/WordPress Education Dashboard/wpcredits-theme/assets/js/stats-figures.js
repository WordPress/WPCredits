/*
 * The table under a growth chart: its frame is a stop of the keyboard only where there is a table to
 * move.
 *
 * The server prints the frame as a stop (inc/stats.php, wpcredits_stats_figures_html()), because one
 * browser, Safari, gives the keyboard no other way to move a table that is wider than its card. Where
 * the whole table fits, the stop does nothing: the keyboard halts on it and its ring is drawn around a
 * table that cannot move. So this script takes the stop away while the table fits and gives it back
 * when it does not: when the fold opens or closes, and when the frame or the table changes its size.
 * A frame the keyboard is on keeps its stop until the keyboard leaves it.
 *
 * Without this script, or in a browser that cannot watch a size, the frame stays as the server printed
 * it: a stop at every width.
 */
( function () {
	'use strict';

	if ( typeof ResizeObserver === 'undefined' ) { return; }

	Array.prototype.forEach.call( document.querySelectorAll( '.chart-figures-scroll' ), function ( frame ) {
		var table = frame.querySelector( 'table' );
		var fold = frame.closest( 'details' );
		var watch;

		function sync() {
			// A table wider than the frame by one pixel is a table to move too: the last figures end at
			// the table's edge.
			if ( frame.scrollWidth > frame.clientWidth ) {
				frame.setAttribute( 'tabindex', '0' );
			} else if ( document.activeElement !== frame ) {
				frame.removeAttribute( 'tabindex' );
			}
		}

		// The table is watched as well as the frame: a late typeface or longer words can make the table
		// wider while the frame keeps its width.
		watch = new ResizeObserver( sync );
		watch.observe( frame );
		if ( table ) { watch.observe( table ); }
		if ( fold ) { fold.addEventListener( 'toggle', sync ); }
		frame.addEventListener( 'blur', sync );
		sync();
	} );
}() );
