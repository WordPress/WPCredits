/*
 * The table under a growth chart: in a frame it does not fit in, each month is drawn as a block, and
 * the frame is a stop of the keyboard only where something is left to move.
 *
 * A table wider than its frame is cut off at the frame's edge: the last column's figures end at the
 * table's far side, out of sight. So this script measures the table as a table, and where it is wider
 * than its frame, by one pixel or by many, it marks the frame. The stylesheet then draws each month
 * as a block, a count a line under its column's name (assets/css/stats.css), and nothing is cut off
 * or moves sideways. It measures again when the fold opens or closes, when the frame or the table
 * changes its size, and when a typeface arrives.
 *
 * The server prints the frame as a stop of the keyboard (inc/stats.php,
 * wpcredits_stats_figures_html()), because one browser, Safari, gives the keyboard no other way to
 * move what is wider than its card. Where the whole of it fits, as a table or as blocks, the stop does
 * nothing: the keyboard halts on it and its ring is drawn around what cannot move. So the stop is
 * taken away there, and it is left where even the blocks are wider than the frame. A frame the
 * keyboard is on keeps its stop until the keyboard leaves it.
 *
 * Without this script, or in a browser that cannot watch a size, the table and its frame stay as the
 * server printed them: a table that moves sideways in a frame that is a stop at every width.
 */
( function () {
	'use strict';

	if ( typeof ResizeObserver === 'undefined' ) { return; }

	Array.prototype.forEach.call( document.querySelectorAll( '.chart-figures-scroll' ), function ( frame ) {
		var table = frame.querySelector( 'table' );
		var fold = frame.closest( 'details' );
		var asked = false;
		var watch;

		function sync() {
			// The table is measured as a table, so the mark is taken off for the measure and put back
			// in the same breath: the browser draws nothing in between.
			frame.classList.remove( 'is-blocks' );

			if ( frame.scrollWidth > frame.clientWidth ) {
				frame.classList.add( 'is-blocks' );
			}

			// What the frame holds now, a table that fits or blocks: is any of it still wider?
			if ( frame.scrollWidth > frame.clientWidth ) {
				frame.setAttribute( 'tabindex', '0' );
			} else if ( document.activeElement !== frame ) {
				frame.removeAttribute( 'tabindex' );
			}
		}

		// A change of size is answered at the browser's next frame and not inside the observer's own
		// call. The block view changes the height of what is watched, and a change made inside that
		// call is reported to the page as a loop.
		function later() {
			if ( asked ) { return; }

			asked = true;

			window.requestAnimationFrame( function () {
				asked = false;
				sync();
			} );
		}

		// The table is watched as well as the frame: a late typeface or longer words can make the table
		// wider while the frame keeps its width.
		watch = new ResizeObserver( later );
		watch.observe( frame );
		if ( table ) { watch.observe( table ); }
		// The fold is watched by its open attribute and not by its toggle event. The event comes a
		// task after the fold has opened, when a browser that measures nothing in a closed fold may
		// already have drawn the table cut off at its frame. A change of the attribute is told
		// before anything is drawn.
		if ( fold ) { new MutationObserver( sync ).observe( fold, { attributes: true, attributeFilter: [ 'open' ] } ); }
		// A typeface that arrives late can make the table narrower. Drawn as blocks, the table keeps
		// its size then, so the observer above says nothing and the browser's own word is taken.
		if ( document.fonts && document.fonts.addEventListener ) { document.fonts.addEventListener( 'loadingdone', sync ); }
		// One browser tells of a typeface that has arrived by no event, so each typeface the page
		// names is also asked for its own word. Each is asked here, once, and gives its word once:
		// nothing that measures the table asks again, so the script cannot keep itself busy. The
		// answer waits for the browser's next frame, so typefaces that arrive together are answered
		// with one measure. A typeface that fails changes nothing.
		if ( document.fonts && document.fonts.forEach ) {
			document.fonts.forEach( function ( face ) {
				if ( face && face.loaded && face.loaded.then ) { face.loaded.then( later, function () {} ); }
			} );
		}
		frame.addEventListener( 'blur', sync );
		sync();
	} );
}() );
