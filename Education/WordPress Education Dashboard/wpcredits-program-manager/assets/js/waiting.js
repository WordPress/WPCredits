/**
 * The line that shows a reader the site is at work on an answer: a small owl reading a book, and a word that changes.
 *
 * Need help? (handbook.js) and the AI Mentor (tutor.js) start it where the answer will appear, and stop it when
 * the answer, or a failure, takes its place. It is hidden from screen readers, which each box tells once, in its
 * own line, that an answer is on its way.
 */
( function () {
	'use strict';

	/** How long a word stays, and when the wait is long enough to say so, in milliseconds. */
	var WORD = 2000;
	var LONG = 12000;

	/**
	 * Draw the line at the end of an element, and change its word until it is stopped.
	 *
	 * @param {Element}  host    Where the answer will appear.
	 * @param {Object}   strings `words`, shown one at a time, and `longer`, which takes their place after LONG.
	 * @return {Function|null} Takes the line away, harmless when called again; null when there was nothing to draw.
	 */
	function start( host, strings ) {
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

		return function () {
			window.clearTimeout( timer );
			line.remove();
		};
	}

	window.wpcpmWaiting = { start: start };
}() );
