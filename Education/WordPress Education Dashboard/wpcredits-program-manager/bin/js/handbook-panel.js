'use strict';
/*
 * assets/js/handbook.js, run in node: what the Need help? panel does while an answer is on its way.
 *
 *   php bin/test-handbook.php
 *
 * which draws the panel with the real WPCPM_Handbook_Assistant and runs this file with that markup and the page's
 * script data on its standard input, as JSON (`page`, `config`):
 *
 *   node bin/js/handbook-panel.js <path to handbook.js> <path to waiting.js>
 *
 * The page is dom.js's. fetch and the timers are the harness's, answered by hand. Prints `ok   <scenario>` or
 * `FAIL <scenario>`, then a summary line, and exits 1 when any scenario differs.
 */
const fs = require( 'fs' );
const vm = require( 'vm' );
const { Element, Text, parse } = require( './dom.js' );

const source = fs.readFileSync( process.argv[ 2 ], 'utf8' );
const waiting = fs.readFileSync( process.argv[ 3 ], 'utf8' );
const input = JSON.parse( fs.readFileSync( 0, 'utf8' ) );

// The answer is the server's own markup, the one innerHTML the panel writes: kept here as its text.
Object.defineProperty( Element.prototype, 'innerHTML', {
	set( value ) {
		this.childNodes.slice().forEach( ( node ) => this.removeChild( node ) );

		if ( '' !== String( value ) ) {
			this.appendChild( new Text( String( value ).replace( /<[^>]+>/g, '' ) ) );
		}
	},
} );

let ran = 0;
let failed = 0;

async function scenario( name, want, run ) {
	const got = await Promise.resolve().then( run ).catch( ( error ) => 'threw: ' + error.message );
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
 * The panel on a page with a button that opens it.
 *
 * @param {Object} more `bare` for a page without the waiting line's script, `config` for other script data, and
 *                      `old` for a browser without AbortController.
 * @return {Object} The page, and the means to ask, answer and let time pass.
 */
function build( more = {} ) {
	const listeners = {};
	const page = { requests: [], timers: [] };
	const doc = {
		createElement: ( tag ) => new Element( doc, tag ),
		createTextNode: ( data ) => new Text( data ),
		getElementById: ( id ) => root.all().filter( ( node ) => node.id === id )[ 0 ] || null,
		querySelector: ( selector ) => root.querySelector( selector ),
		querySelectorAll: ( selector ) => root.querySelectorAll( selector ),
		contains: ( node ) => root.contains( node ),
		addEventListener: ( type, listener ) => {
			listeners[ type ] = listener;
		},
	};
	const root = new Element( doc, 'body' );

	doc.documentElement = new Element( doc, 'html' );
	doc.activeElement = root;
	parse( '<button data-wpcpm-handbook-open data-wpcpm-handbook-for="student">Ask</button>' + input.page, doc, root );

	const window = {
		wpcpmHandbook: Object.assign( JSON.parse( JSON.stringify( input.config ) ), more.config || {} ),
		document: doc,
		requestAnimationFrame: ( fn ) => fn(),
		setTimeout: ( fn, ms ) => page.timers.push( { fn, ms, off: false } ),
		clearTimeout: ( id ) => {
			if ( page.timers[ id - 1 ] ) {
				page.timers[ id - 1 ].off = true;
			}
		},
		fetch: ( url, options ) => new Promise( ( resolve, reject ) => {
			page.requests.push( { question: JSON.parse( options.body ).question, resolve, reject, signal: options.signal } );

			if ( options.signal ) {
				options.signal.addEventListener( 'abort', () => reject( Object.assign( new Error( 'aborted' ), { name: 'AbortError' } ) ) );
			}
		} ),
	};

	if ( ! more.bare ) {
		vm.runInNewContext( waiting, { window, document: doc, Math: { random: () => 0, floor: Math.floor } } );
	}

	vm.runInNewContext( source, { window, document: doc, AbortController: more.old ? undefined : AbortController, console } );

	page.q = ( selector ) => root.querySelector( selector );
	page.body = () => page.q( '[data-wpcpm-handbook-body]' );
	page.box = page.q( '.wpcpm-hb-panel__input' );
	page.box.select = () => {};
	page.open = () => listeners.click( { target: page.q( '[data-wpcpm-handbook-open]' ), preventDefault() {} } );
	page.close = () => {
		listeners.click( { target: page.q( '[data-wpcpm-handbook-close]' ), preventDefault() {} } );
		page.fire( 200 );
	};
	page.ask = ( question ) => {
		page.box.value = question;
		page.q( '[data-wpcpm-handbook-form]' ).dispatch( 'submit' );
	};
	page.answer = async ( at, text ) => {
		page.requests[ at ].resolve( { ok: true, json: () => Promise.resolve( { html: '<p>' + text + '</p>' } ) } );
		await settle();
	};
	page.fire = ( ms, last ) => page.timers.filter( ( timer ) => timer.ms === ms && ! timer.off ).slice( last ? -1 : 0 ).forEach( ( timer ) => {
		timer.off = true;
		timer.fn();
	} );
	page.owls = () => root.querySelectorAll( '.wpcpm-waiting' ).length;
	page.says = () => page.body().children.filter( ( node ) => ! node.classList.contains( 'wpcpm-waiting' ) ).map( ( node ) => node.textContent );

	return page;
}

const settle = async () => {
	for ( let i = 0; i < 6; i++ ) {
		await new Promise( ( resolve ) => setImmediate( resolve ) );
	}
};
const { thinking, slow, failed: broken, empty } = input.config.strings;

( async () => {
	await scenario( 'a question shows the owl for the eye and one line for a screen reader, until the answer takes their place',
		{ owls: 1, line: [ thinking, 'screen-reader-text' ], after: [ 0, [ 'On Friday.' ] ] },
		async () => {
			const page = build();

			page.open();
			page.ask( 'When?' );

			const label = page.body().children[ 0 ];
			const got = { owls: page.owls(), line: [ label.textContent, label.className ] };

			await page.answer( 0, 'On Friday.' );
			got.after = [ page.owls(), page.says() ];

			return got;
		} );

	for ( const old of [ false, true ] ) {
		await scenario( 'a second question ends the first' + ( old ? ', in a browser that cannot call a request back too' : '' ),
			{ late: [ 1, [ thinking ] ], timer: [ 1, [ thinking ] ], last: [ 0, [ 'B' ] ] },
			async () => {
				const page = build( { old } );
				const got = {};

				page.open();
				page.ask( 'A?' );
				page.ask( 'B?' );
				await page.answer( 0, 'A' );
				got.late = [ page.owls(), page.says() ];

				// The first question's own limit, reached while the second is on its way.
				const first = page.timers.filter( ( timer ) => 75000 === timer.ms )[ 0 ];

				if ( ! first.off ) {
					first.fn();
				}

				await settle();
				got.timer = [ page.owls(), page.says() ];
				await page.answer( 1, 'B' );
				got.last = [ page.owls(), page.says() ];

				return got;
			} );
	}

	await scenario( 'an answer that comes after the panel gave up changes nothing', [ [ 0, [ slow ] ], [ 0, [ slow ] ] ], async () => {
		const page = build( { old: true } );

		page.open();
		page.ask( 'A?' );
		page.fire( 75000 );

		const got = [ [ page.owls(), page.says() ] ];

		await page.answer( 0, 'A' );
		got.push( [ page.owls(), page.says() ] );

		return got;
	} );

	await scenario( 'closed and opened again while the answer is on its way, the panel still shows that it is', [ [ 1, [ thinking ] ], [ 0, [ 'A' ] ] ], async () => {
		const page = build();

		page.open();
		page.ask( 'A?' );
		page.close();
		page.open();

		const got = [ [ page.owls(), page.says() ] ];

		await page.answer( 0, 'A' );
		got.push( [ page.owls(), page.says() ] );

		return got;
	} );

	await scenario( 'the owl sits beside the first line of an opened panel, and nowhere once a question is asked', [ [ 'wpcpm-hb-panel__hint wpcpm-greeting', 1 ], 0, 0 ], async () => {
		const page = build();
		const greetings = () => page.body().children.filter( ( child ) => /\bwpcpm-greeting\b/.test( child.className ) ).length;

		page.open();

		const got = [ [ page.body().children[ 0 ].className, greetings() ] ];

		page.ask( 'A?' );
		got.push( greetings() );
		await page.answer( 0, 'A' );
		got.push( greetings() );

		return got;
	} );

	await scenario( 'an empty question asks for one, and takes nothing away while an answer is on its way', [ [ empty ], [ 1, [ thinking ] ], 1 ], async () => {
		const page = build();

		page.open();
		page.ask( ' ' );

		const got = [ page.says() ];

		page.ask( 'A?' );
		page.ask( ' ' );
		got.push( [ page.owls(), page.says() ], page.requests.length );

		return got;
	} );

	await scenario( 'a failure takes the owl away and says so', [ 0, [ broken ] ], async () => {
		const page = build();

		page.open();
		page.ask( 'A?' );
		page.requests[ 0 ].reject( new Error( 'network' ) );
		await settle();

		return [ page.owls(), page.says() ];
	} );

	await scenario( 'an answer that cannot be read is a failure too, never an empty panel', [ 0, [ broken ] ], async () => {
		const page = build();

		page.open();
		page.ask( 'A?' );
		page.requests[ 0 ].resolve( { ok: true, json: () => Promise.resolve( null ) } );
		await settle();

		return [ page.owls(), page.says() ];
	} );

	for ( const [ why, more ] of [ [ 'its script', { bare: true } ], [ 'its words', { config: { strings: Object.assign( {}, input.config.strings, { waiting: { words: [] } } ) } } ] ] ) {
		await scenario( 'without ' + why + ' the owl stays away and the line is there for everybody', [ 0, [ thinking ], 'wpcpm-hb-panel__hint' ], async () => {
			const page = build( more );

			page.open();
			page.ask( 'A?' );

			return [ page.owls(), page.says(), page.body().children[ 0 ].className ];
		} );
	}

	console.log( ran + ' scenarios, ' + ( failed ? failed + ' FAILED' : 'all pass' ) );
	process.exit( failed ? 1 : 0 );
} )();
