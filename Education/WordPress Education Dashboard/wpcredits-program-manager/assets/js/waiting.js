/**
 * The line that shows a reader the site is at work on an answer: a small owl reading a book, and a word that changes.
 *
 * Need help? (handbook.js) and the AI Mentor (tutor.js) start it where the answer will appear, and stop it when
 * the answer, or a failure, takes its place. It is hidden from screen readers, which each box tells once, in its
 * own line, that an answer is on its way. An owl that is on show when the question is asked flies to the line, and from
 * the AI Mentor's back to its seat when the answer is there.
 */
( function () {
	'use strict';

	/** How long a word stays, and when the wait is long enough to say so, in milliseconds. */
	var WORD = 2000;
	var LONG = 12000;

	/** The owl's size in both of its places (waiting.css), in pixels. */
	var OWL = 44;

	/** The class of a box whose owl is on its way back to its seat, which stays empty until it lands (waiting.css). */
	var AWAY = 'wpcpm-owl-away';

	/** The owls on their way back, each by the box it flies in: the next question may call one down again. */
	var returning = new WeakMap();

	/**
	 * Whether the owl flies: only in a browser that can, and never for a reader who asked for less movement.
	 *
	 * @return {boolean}
	 */
	function flies() {
		return !! ( window.requestAnimationFrame && window.matchMedia && window.Element && window.Element.prototype.animate ) &&
			! window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	}

	/**
	 * Where the owl sits beside a chat's first line. The sheet draws it there, so its place is worked out from the line.
	 *
	 * @param {Element} seat The line.
	 * @return {Object|null} `left` and `top` in the window; null when no owl is on show there.
	 */
	function place( seat ) {
		if ( ! flies() ) {
			return null;
		}

		var box = seat.getBoundingClientRect();
		var owl = window.getComputedStyle( seat, '::before' );
		var inset = parseFloat( owl.marginInlineStart ) || 0;

		if ( ! box.width || 'none' === owl.content ) {
			return null;
		}

		return {
			left: 'rtl' === window.getComputedStyle( seat ).direction ? box.right - inset - OWL : box.left + inset,
			top: box.top + ( box.height - OWL ) / 2
		};
	}

	/**
	 * Where the owl reads, kept inside the conversation when that has scrolled past it.
	 *
	 * @param {Element} owl The owl of the line.
	 * @return {Object|null} `left` and `top` in the window; null when it is not on show.
	 */
	function spot( owl ) {
		var box = owl.getBoundingClientRect();
		var log = owl.closest( '.wpcpm-tutor__log' );
		var top = box.top;

		if ( ! box.width ) {
			return null;
		}

		if ( log ) {
			log = log.getBoundingClientRect();
			top = Math.max( log.top, Math.min( top, log.bottom - OWL ) );
		}

		return { left: box.left, top: top };
	}

	/**
	 * Fly from one place to another: a small hop, a curve to the side, and down onto its feet.
	 *
	 * @param {Element}  sky    The box it flies in, over everything there.
	 * @param {Object}   from   `left` and `top` in the window.
	 * @param {Object}   to     The same.
	 * @param {Function} landed Called once, when it arrives; not when it is called away first.
	 * @return {Function} Takes it out of the air, and says where it was.
	 */
	function fly( sky, from, to, landed ) {
		var air = document.createElement( 'span' );
		var box = sky.getBoundingClientRect();
		var x = to.left - from.left;
		var y = to.top - from.top;
		var far = Math.sqrt( x * x + y * y );
		// To the middle of the box, whichever side the text starts from.
		var side = from.left + OWL / 2 < box.left + box.width / 2 ? 1 : -1;
		var sway = side * Math.min( 48, far / 5 );
		var frames = [];
		var over = false;
		var flight;

		for ( var step = 0; step <= 24; step++ ) {
			var at = step / 24;
			var gone = ( 1 - Math.cos( Math.PI * at ) ) / 2;
			var arc = Math.sin( Math.PI * at );

			frames.push( {
				transform: 'translate(' + ( x * gone + sway * arc ).toFixed( 2 ) + 'px, ' + ( y * gone - 10 * Math.sin( Math.PI * Math.min( 1, at * 3 ) ) ).toFixed( 2 ) + 'px) rotate(' + ( side * 10 * Math.sin( 2 * Math.PI * at ) ).toFixed( 2 ) + 'deg) scale(' + ( 1 + 0.15 * arc ).toFixed( 3 ) + ')'
			} );
		}

		air.className = 'wpcpm-owl-flight';
		air.setAttribute( 'aria-hidden', 'true' );
		air.style.left = ( from.left - box.left - sky.clientLeft + sky.scrollLeft ) + 'px';
		air.style.top = ( from.top - box.top - sky.clientTop + sky.scrollTop ) + 'px';
		sky.appendChild( air );
		flight = air.animate( frames, { duration: Math.max( 500, Math.min( 1000, 380 + far * 0.9 ) ), fill: 'both' } );

		function leave() {
			var now = air.getBoundingClientRect();

			over = true;
			air.remove();

			return { left: now.left + ( now.width - OWL ) / 2, top: now.top + ( now.height - OWL ) / 2 };
		}

		flight.onfinish = function () {
			if ( ! over ) {
				leave();
				landed();
			}
		};

		return leave;
	}

	/**
	 * Send the owl back to its seat once the answer stands where it read.
	 *
	 * @param {Element} sky  The box it flies in.
	 * @param {Element} seat The line it sits beside.
	 * @param {Object}  from Where it was.
	 */
	function home( sky, seat, from ) {
		var leave = null;
		var frame = 0;

		function seated() {
			returning.delete( sky );
			sky.classList.remove( AWAY );
		}

		sky.classList.add( AWAY );
		returning.set( sky, function () {
			window.cancelAnimationFrame( frame );
			seated();

			return leave ? leave() : from;
		} );

		// The answer is drawn and the conversation scrolled by then.
		frame = window.requestAnimationFrame( function () {
			var to = place( seat );

			if ( to ) {
				leave = fly( sky, from, to, seated );
			} else {
				seated();
			}
		} );
	}

	/**
	 * Draw the line at the end of an element, and change its word until it is stopped.
	 *
	 * @param {Element}  host    Where the answer will appear.
	 * @param {Object}   strings `words`, shown one at a time, and `longer`, which takes their place after LONG.
	 * @param {Object}   roost   Where the owl comes from, when it is on show already: `sky`, the box it flies in, with
	 *                           `seat`, the line it sits beside and goes back to, or `from`, a place given by place().
	 * @return {Function|null} Takes the line away, harmless when called again; null when there was nothing to draw.
	 */
	function start( host, strings, roost ) {
		var words = strings && strings.words && strings.words.length ? strings.words : [];
		var longer = strings && strings.longer ? strings.longer : '';

		if ( ! host || ! words.length ) {
			return null;
		}

		var line = document.createElement( 'p' );
		var owl = document.createElement( 'span' );
		var shown = 0;
		var waited = 0;
		var timer = 0;
		var sky = roost && roost.sky && flies() ? roost.sky : null;
		var from = null;
		var leave = null;
		var frame = 0;

		if ( sky ) {
			from = returning.has( sky ) ? returning.get( sky )() : roost.from || ( roost.seat ? place( roost.seat ) : null );
		}

		line.className = 'wpcpm-waiting';
		line.setAttribute( 'aria-hidden', 'true' );
		owl.className = 'wpcpm-waiting__owl';
		line.appendChild( owl );
		host.appendChild( line );

		/**
		 * Put a word in the line: a new element each time, so its entrance plays again.
		 *
		 * @param {string} text The word.
		 */
		function say( text ) {
			var word = document.createElement( 'span' );

			word.className = 'wpcpm-waiting__word';
			// A word not translated yet keeps its dots at its end on a page written from right to left.
			word.setAttribute( 'dir', 'auto' );
			word.textContent = text + '...';

			if ( line.children.length > 1 ) {
				line.children[ 1 ].remove();
			}

			line.appendChild( word );
		}

		function next() {
			// A box that drew something else in the meantime took the line with it.
			if ( false === line.isConnected ) {
				return;
			}

			waited += WORD;

			if ( longer && waited >= LONG ) {
				say( longer );

				return;
			}

			// Any word but the one just shown.
			shown = ( shown + 1 + Math.floor( Math.random() * ( words.length - 1 ) ) ) % words.length;
			say( words[ shown ] );
			timer = window.setTimeout( next, WORD );
		}

		say( words[ 0 ] );
		timer = window.setTimeout( next, WORD );

		if ( from ) {
			// Its place beside the word stays empty until it lands. Measured once the box has drawn and scrolled.
			line.classList.add( 'is-coming' );
			frame = window.requestAnimationFrame( function () {
				var to = line.isConnected ? spot( owl ) : null;

				frame = 0;

				if ( ! to ) {
					line.classList.remove( 'is-coming' );

					return;
				}

				leave = fly( sky, from, to, function () {
					leave = null;
					line.classList.remove( 'is-coming' );
				} );
			} );
		}

		return function () {
			var at = null;

			window.clearTimeout( timer );

			if ( frame ) {
				// Answered before it left its seat.
				window.cancelAnimationFrame( frame );
			} else if ( leave ) {
				at = leave();
			} else if ( sky && line.isConnected ) {
				at = spot( owl );
			}

			frame = 0;
			leave = null;
			line.remove();

			if ( at && roost.seat && flies() ) {
				home( sky, roost.seat, at );
			}

			sky = null;
		};
	}

	window.wpcpmWaiting = { start: start, place: place };
}() );
