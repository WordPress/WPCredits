/**
 * Presence - a record's page says who else has it open, and keeps saying it while somebody looks.
 *
 * The server draws the box (`WPCPM_Presence::line()`) with whoever is there at that moment. From then on the page
 * checks in with WordPress's own Heartbeat every 30 seconds and puts the answer in the box. Loaded only where the box
 * is, so only for Administrators and only while Presence API and its check are in place.
 *
 * - **Only a page in view checks in.** A tab in the background sends nothing, so its opening runs out by itself, and
 *   it checks in again at once when it is looked at.
 * - **Closing the page says goodbye**, so the name goes at once and not after 150 seconds.
 * - **A beat that is answered with nothing for this page empties the box**: the reader signed out, or presence was
 *   switched off. So does a lost connection, and so do 150 seconds with no answer: WordPress slows the beats of a page
 *   nobody touches and then stops them. An old name is worse than none.
 *
 * Presence API's own check-in shares the same beats. Nothing here touches what it sends.
 */
( function () {
	'use strict';

	var KEY = 'wpcpm-presence';

	var box = document.querySelector( '.' + KEY );
	var settings = window.wpcpmPresence;
	var heartbeat = window.wp && window.wp.heartbeat;

	if ( ! box || ! settings ) {
		return;
	}

	var place = {
		kind: box.getAttribute( 'data-wpcpm-kind' ),
		key: box.getAttribute( 'data-wpcpm-key' ),
		opening: box.getAttribute( 'data-wpcpm-opening' )
	};

	// Whether the last beat asked for this page, and whether this showing of it has said goodbye.
	var asked = false;
	var gone = false;

	// Runs when the last answer is too old to stand.
	var old = 0;

	/**
	 * Put the words in the box, as text: a name is whatever somebody typed.
	 *
	 * @param {string} words What the server answered, '' for nobody.
	 */
	function show( words ) {
		var line = box.firstElementChild;

		// The box is a live region: writing the same words again would have them read out again.
		if ( words === box.textContent ) {
			return;
		}

		if ( ! words ) {
			box.textContent = '';
			return;
		}

		if ( ! line ) {
			line = document.createElement( 'p' );
			line.className = 'wpcpm-ui-intro';
			line.textContent = words;
			box.appendChild( line );
			return;
		}

		line.textContent = words;
	}

	/** Start the time an answer stands for, from now. */
	function fresh() {
		window.clearTimeout( old );
		old = window.setTimeout( function () {
			show( '' );
		}, settings.keep * 1000 );
	}

	// From the moment the page was drawn, and also where nothing will ever answer.
	fresh();

	if ( ! heartbeat || ! window.jQuery ) {
		return;
	}

	window.jQuery( document )
		.on( 'heartbeat-send.' + KEY, function ( event, data ) {
			asked = 'visible' === document.visibilityState;

			if ( asked ) {
				data[ KEY ] = { kind: place.kind, key: place.key, opening: place.opening };
			}
		} )
		.on( 'heartbeat-tick.' + KEY, function ( event, data ) {
			var answer = data && data[ KEY ];

			if ( answer && 'string' === typeof answer.words ) {
				settings.nonce = answer.nonce || settings.nonce;
				show( answer.words );
				fresh();
				return;
			}

			// WordPress puts its clock in every answer of its own, or says that the page is too old to ask. With neither,
			// this is another script passing something on.
			if ( asked && data && ( data.server_time || data.nonces_expired ) ) {
				show( '' );
			}
		} )
		.on( 'heartbeat-connection-lost.' + KEY, function () {
			show( '' );
		} );

	document.addEventListener( 'visibilitychange', function () {
		if ( 'visible' === document.visibilityState ) {
			heartbeat.connectNow();
		}
	} );

	window.addEventListener( 'pagehide', function () {
		var goodbye;

		if ( gone || ! window.navigator.sendBeacon ) {
			return;
		}

		gone = true;
		goodbye = new window.FormData();
		goodbye.append( 'action', 'wpcpm_presence_leave' );
		goodbye.append( 'nonce', settings.nonce );
		goodbye.append( 'kind', place.kind );
		goodbye.append( 'key', place.key );
		goodbye.append( 'opening', place.opening );
		window.navigator.sendBeacon( settings.ajax, goodbye );
	} );

	// Back from the browser's own copy of the page: it said goodbye, so it checks in again. The name on that copy is as
	// old as the copy, so it goes first.
	window.addEventListener( 'pageshow', function ( event ) {
		if ( event.persisted ) {
			gone = false;
			show( '' );
			heartbeat.connectNow();
		}
	} );

	heartbeat.interval( settings.every );
}() );
