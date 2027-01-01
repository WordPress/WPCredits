'use strict';
/*
 * assets/js/waiting.js, run in node: the owl's flight from its seat beside a chat's first line to the answer and back.
 *
 *   php bin/test-owl.php          runs it
 *   node bin/js/owl-flight.js <path to waiting.js>
 *
 * The page is dom.js's, with a place in the window for each element and an animation the harness ends by hand. Prints
 * `ok   <scenario>` or `FAIL <scenario>`, then a summary line, and exits 1 when any scenario differs.
 */
const fs = require( 'fs' );
const vm = require( 'vm' );
const { Element, Text } = require( './dom.js' );

const source = fs.readFileSync( process.argv[ 2 ], 'utf8' );
let ran = 0;
let failed = 0;

function scenario( name, want, run ) {
	let got;

	try {
		got = run();
	} catch ( error ) {
		got = 'threw: ' + error.message;
	}

	const ok = JSON.stringify( got ) === JSON.stringify( want );

	ran++;
	failed += ok ? 0 : 1;
	console.log( ( ok ? 'ok   ' : 'FAIL ' ) + name );

	if ( ! ok ) {
		console.log( '       exp: ' + JSON.stringify( want ) );
		console.log( '       got: ' + JSON.stringify( got ) );
	}
}

/**
 * A chat: a card at 100, 100, its first line with the seat at the top, and a turn for the answer 400 pixels under it.
 *
 * @param {Object} more `still` for a reader who asked for less movement, `folded` for a first line not on show, `rtl`.
 * @return {Object} The page, and the means to let a frame and a flight pass.
 */
function chat( more = {} ) {
	const doc = { createElement: ( tag ) => Object.assign( new Element( doc, tag ), { style: {} } ), createTextNode: ( data ) => new Text( data ) };
	const page = { frames: [], flights: [], doc };
	const box = ( left, top, width, height ) => ( { left, top, width, height, right: left + width, bottom: top + height } );
	const make = ( cls, place ) => {
		const element = new Element( doc, 'div' );

		element.className = cls;
		element.place = place;

		return element;
	};

	const window = {
		setTimeout: () => 1,
		clearTimeout: () => {},
		requestAnimationFrame: ( fn ) => page.frames.push( fn ),
		cancelAnimationFrame: ( id ) => {
			page.frames[ id - 1 ] = null;
		},
		matchMedia: () => ( { matches: !! more.still } ),
		getComputedStyle: ( element, part ) => ( part ? { content: '""', marginInlineStart: '-7px' } : { direction: more.rtl ? 'rtl' : 'ltr' } ),
		Element,
	};

	Element.prototype.getBoundingClientRect = function () {
		if ( this.classList.contains( 'wpcpm-owl-flight' ) ) {
			return box( this.at ? this.at[ 0 ] - 11 : 0, this.at ? this.at[ 1 ] : 0, 66, 44 );
		}

		return this.classList.contains( 'wpcpm-waiting__owl' ) ? page.reads : this.place;
	};
	Element.prototype.animate = function ( frames, options ) {
		const flight = { frames, options, onfinish: null };

		page.flights.push( flight );

		return flight;
	};

	page.reads = box( 120, 560, 44, 44 );
	page.card = make( 'wpcpm-tutor', box( 100, 100, 400, 700 ) );
	page.seat = make( 'wpcpm-tutor__intro', more.folded ? box( 0, 0, 0, 0 ) : box( 120, 110, 360, 60 ) );
	page.turn = make( 'wpcpm-tutor__turn', box( 120, 500, 360, 100 ) );
	page.card.appendChild( page.seat );
	page.card.appendChild( page.turn );
	[ page.card, page.seat, page.turn ].forEach( ( element ) => Object.assign( element, { clientLeft: 0, clientTop: 0, scrollLeft: 0, scrollTop: 0 } ) );
	Object.defineProperty( Element.prototype, 'isConnected', { configurable: true, get() {
		let node = this;

		while ( node.parentNode ) {
			node = node.parentNode;
		}

		return node === page.card;
	} } );

	vm.runInNewContext( source, { window, document: doc } );
	page.ask = () => window.wpcpmWaiting.start( page.turn, { words: [ 'Thinking' ] }, { sky: page.card, seat: page.seat } );
	page.place = () => window.wpcpmWaiting.place( page.seat );
	page.frame = () => page.frames.splice( 0 ).forEach( ( fn ) => fn && fn() );
	page.owl = () => page.card.querySelectorAll( '.wpcpm-owl-flight' );
	page.lands = () => page.flights[ page.flights.length - 1 ].onfinish();
	/** What is on show: owls in the air, whether the line waits for its owl, and whether the seat is kept empty. */
	page.now = () => [ page.owl().length, page.card.querySelectorAll( '.is-coming' ).length, page.card.classList.contains( 'wpcpm-owl-away' ) ? 1 : 0 ];
	/** Where the last flight starts in the card, and how far it goes. */
	page.trip = () => {
		const frames = page.flights[ page.flights.length - 1 ].frames;
		const end = /translate\((-?[\d.]+)px, (-?[\d.]+)px\) rotate\((-?[\d.]+)deg\) scale\(([\d.]+)\)/.exec( frames[ frames.length - 1 ].transform );
		const air = page.owl()[ 0 ];

		return [ air.style.left, air.style.top ].concat( end.slice( 1 ).map( Number ).map( Math.abs ).map( ( value, i ) => ( i < 2 ? Math.round( value ) : value ) ) );
	};

	return page;
}

scenario( 'a question calls the owl down: from its seat to the line, upright when it lands, and no other owl meanwhile', { air: [ 1, 1, 0 ], trip: [ '13px', '18px', 7, 442, 0, 1 ], landed: [ 0, 0, 0 ] }, () => {
	const page = chat();

	page.ask();
	page.frame();

	const air = page.now();
	const trip = page.trip();

	page.lands();

	return { air, trip, landed: page.now() };
} );

scenario( 'the answer sends it back to its seat, which stays empty until it lands', { off: [ 0, 0, 1 ], air: [ 1, 0, 1 ], trip: [ '20px', '460px', 7, 442, 0, 1 ], home: [ 0, 0, 0 ], lines: 0 }, () => {
	const page = chat();
	const stop = page.ask();

	page.frame();
	page.lands();
	stop();

	const off = page.now();

	page.frame();

	const air = page.now();
	const trip = page.trip();

	page.lands();

	return { off, air, trip, home: page.now(), lines: page.card.querySelectorAll( '.wpcpm-waiting' ).length };
} );

scenario( 'an answer that comes before it lands turns it around where it is', { air: [ 1, 0, 1 ], from: [ '60px', '200px' ], home: [ 0, 0, 0 ] }, () => {
	const page = chat();
	const stop = page.ask();

	page.frame();
	page.owl()[ 0 ].at = [ 160, 300 ];
	stop();
	page.frame();

	const air = page.now();
	const from = page.trip().slice( 0, 2 );

	page.lands();

	return { air, from, home: page.now() };
} );

scenario( 'the next question calls it down again from where it is on its way back', { air: [ 1, 1, 0 ], from: [ '60px', '200px' ], landed: [ 0, 0, 0 ] }, () => {
	const page = chat();
	const stop = page.ask();

	page.frame();
	page.lands();
	stop();
	page.frame();
	page.owl()[ 0 ].at = [ 160, 300 ];
	page.ask();
	page.frame();

	const air = page.now();
	const from = page.trip().slice( 0, 2 );

	page.lands();

	return { air, from, landed: page.now() };
} );

scenario( 'an answer that is there at once leaves it in its seat', { now: [ 0, 0, 0 ], flights: 0 }, () => {
	const page = chat();

	page.ask()();
	page.frame();

	return { now: page.now(), flights: page.flights.length };
} );

scenario( 'for a reader who asked for less movement nothing flies: the line has its owl at once, and the seat its own after', { place: null, asked: [ 0, 0, 0 ], after: [ 0, 0, 0 ], flights: 0, frames: 0 }, () => {
	const page = chat( { still: true } );
	const stop = page.ask();
	const asked = page.now();

	stop();

	return { place: page.place(), asked, after: page.now(), flights: page.flights.length, frames: page.frames.length };
} );

scenario( 'with its first line not on show it does not fly in, and is beside the word at once', { now: [ 0, 0, 0 ], flights: 0 }, () => {
	const page = chat( { folded: true } );

	page.ask();
	page.frame();

	return { now: page.now(), flights: page.flights.length };
} );

scenario( 'in a right-to-left page it leaves the seat on the right', { left: 443, top: 118 }, () => chat( { rtl: true } ).place() );

console.log( `${ ran } scenarios, ${ failed } differ` );
process.exit( failed ? 1 : 0 );
