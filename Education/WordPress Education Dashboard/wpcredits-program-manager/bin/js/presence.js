'use strict';
/*
 * assets/js/presence.js, run in node: a record's page checks in while somebody looks at it, says who else has the
 * record open, and takes its opening away when it closes (Presence, Release A).
 *
 *   php bin/test-presence.php
 *
 * which runs:
 *
 *   node bin/js/presence.js <path to presence.js>
 *
 * The page is a stand-in: the box as `WPCPM_Presence::line()` prints it, jQuery as far as the script uses it (`on()`
 * on the document), WordPress's Heartbeat as two functions that write down what they were asked, and a beat a scenario
 * sends and answers by hand. `hide()`, `show()`, `close()` and `back()` are what a browser tells a page.
 *
 * Prints `ok   <scenario>` or `FAIL <scenario>` with what was expected and what happened, then
 * `<n> scenarios, <m> differ`, and exits 1 when any scenario differs.
 */
const fs = require( 'fs' );
const vm = require( 'vm' );

const SCRIPT = fs.existsSync( process.argv[ 2 ] || '' ) ? fs.readFileSync( process.argv[ 2 ], 'utf8' ) : 'throw new Error( "there is no presence.js" );';

let ran = 0;
let failed = 0;

function scenario( name, want, build ) {
	let got;

	try {
		got = build();
	} catch ( error ) {
		got = 'threw: ' + error.message;
	}

	const ok = JSON.stringify( got ) === JSON.stringify( want );

	ran++;
	failed += ok ? 0 : 1;
	console.log( ( ok ? 'ok   ' : 'FAIL ' ) + name );

	if ( ! ok ) {
		console.log( '       exp: ' + JSON.stringify( want ) + '  got: ' + JSON.stringify( got ) );
	}
}

// An element that keeps attributes and children. `innerHTML` throws: a name is only ever put in as text.
class Element {
	constructor( tag, attrs ) {
		this.tag = tag;
		this.attrs = attrs || {};
		this.className = '';
		this.kids = [];
		this.words = '';
		this.changes = 0;
	}

	getAttribute( name ) {
		return Object.prototype.hasOwnProperty.call( this.attrs, name ) ? this.attrs[ name ] : null;
	}

	appendChild( kid ) {
		this.kids.push( kid );
		this.changes++;

		return kid;
	}

	get firstElementChild() {
		return this.kids[ 0 ] || null;
	}

	get textContent() {
		return this.words + this.kids.map( ( kid ) => kid.textContent ).join( '' );
	}

	set textContent( words ) {
		this.kids = [];
		this.words = String( words );
		this.changes++;
	}

	set innerHTML( html ) {
		throw new Error( 'innerHTML was set' );
	}
}

class Form {
	constructor() {
		this.fields = {};
	}

	append( name, value ) {
		this.fields[ name ] = value;
	}
}

// Load the script on a page. `options.words` is the line the server drew; `options.box` false is a page without one.
function load( options ) {
	const opts = Object.assign( { words: '', box: true, hidden: false, heartbeat: true }, options || {} );
	const box = new Element( 'div', { 'data-wpcpm-kind': 'student', 'data-wpcpm-key': 'recA', 'data-wpcpm-opening': 'aaaaaaaaaaaa' } );
	const heard = {};
	const beats = {};
	const page = { box, now: 0, intervals: [], sent: [], timers: new Map() };

	if ( opts.words ) {
		const line = new Element( 'p' );

		line.className = 'wpcpm-ui-intro';
		line.textContent = opts.words;
		box.appendChild( line );
	}

	box.changes = 0;

	const listen = ( where ) => ( type, run ) => {
		( heard[ where + type ] = heard[ where + type ] || [] ).push( run );
	};
	const tell = ( name, event ) => ( heard[ name ] || [] ).forEach( ( run ) => run( event || {} ) );
	const document = {
		visibilityState: opts.hidden ? 'hidden' : 'visible',
		querySelector: ( selector ) => ( '.wpcpm-presence' === selector && opts.box ? box : null ),
		createElement: ( tag ) => new Element( tag ),
		addEventListener: listen( 'document ' ),
	};
	const bound = {
		on( type, run ) {
			const name = type.split( '.' )[ 0 ];

			( beats[ name ] = beats[ name ] || [] ).push( run );

			return bound;
		},
	};
	const wp = opts.heartbeat ? {
		heartbeat: {
			interval( seconds ) {
				page.intervals.push( seconds );
			},
			connectNow() {
				page.now++;
			},
		},
	} : {};
	const window = { document, wp, addEventListener: listen( 'window ' ), wpcpmPresence: { ajax: 'https://example.test/ajax', nonce: 'n1', every: 30, keep: 150 } };

	window.window = window;
	window.jQuery = () => bound;
	window.navigator = { sendBeacon: ( to, form ) => page.sent.push( [ to, form.fields ] ) };
	window.FormData = Form;

	let timer = 0;

	window.setTimeout = ( run, wait ) => page.timers.set( ++timer, [ run, wait ] ) && timer;
	window.clearTimeout = ( id ) => page.timers.delete( id );

	vm.runInNewContext( SCRIPT, window );

	page.listening = () => Object.keys( heard ).concat( Object.keys( beats ) ).length;
	// One beat: what the script adds to it.
	page.beat = () => {
		const data = {};

		( beats[ 'heartbeat-send' ] || [] ).forEach( ( run ) => run( {}, data ) );

		return data;
	};
	// Its answer. WordPress puts `server_time` in every answer of its own.
	page.answer = ( data ) => ( beats[ 'heartbeat-tick' ] || [] ).forEach( ( run ) => run( {}, data ) );
	page.lose = () => ( beats[ 'heartbeat-connection-lost' ] || [] ).forEach( ( run ) => run( {} ) );
	// So many seconds with no answer: what was set to run by then runs.
	page.wait = ( seconds ) => [ ...page.timers ].forEach( ( [ id, [ run, wait ] ] ) => wait <= seconds * 1000 && page.timers.delete( id ) && run() );
	page.says = ( words ) => page.answer( { server_time: 1, 'wpcpm-presence': { words } } );
	page.hide = () => {
		document.visibilityState = 'hidden';
		tell( 'document visibilitychange' );
	};
	page.show = () => {
		document.visibilityState = 'visible';
		tell( 'document visibilitychange' );
	};
	page.close = () => tell( 'window pagehide', { persisted: false } );
	page.back = ( persisted ) => tell( 'window pageshow', { persisted } );
	page.line = () => box.kids.map( ( kid ) => [ kid.tag, kid.className, kid.textContent ] );

	return page;
}

const PLACE = { 'wpcpm-presence': { kind: 'student', key: 'recA', opening: 'aaaaaaaaaaaa' } };

scenario( 'it asks Heartbeat for a beat every 30 seconds, and for none at once: the page has just been drawn', [ [ 30 ], 0 ], () => {
	const page = load();

	return [ page.intervals, page.now ];
} );

scenario( 'a page in view adds its kind, key and opening to a beat', PLACE, () => load().beat() );

scenario( 'a hidden page adds nothing', [ {}, {} ], () => {
	const page = load();

	page.hide();

	return [ page.beat(), load( { hidden: true } ).beat() ];
} );

scenario( 'hiding a page asks for no beat, and showing it again asks for one at once, with its place in it', [ 0, 1, PLACE ], () => {
	const page = load();

	page.hide();
	const hidden = page.now;
	page.show();

	return [ hidden, page.now, page.beat() ];
} );

scenario( 'an answer with words puts them in the box, in the shared line', [ [ 'p', 'wpcpm-ui-intro', 'Example Bea has this open too.' ] ], () => {
	const page = load();

	page.beat();
	page.says( 'Example Bea has this open too.' );

	return page.line();
} );

scenario( 'a name with markup in it stays text', [ [ 'p', 'wpcpm-ui-intro', 'Example <img src=x> has this open too.' ] ], () => {
	const page = load();

	page.beat();
	page.says( 'Example <img src=x> has this open too.' );

	return page.line();
} );

scenario( 'other words take the place of the line that is there', [ [ 'p', 'wpcpm-ui-intro', 'Example Cyd has this open too.' ] ], () => {
	const page = load( { words: 'Example Bea has this open too.' } );

	page.beat();
	page.says( 'Example Cyd has this open too.' );

	return page.line();
} );

scenario( 'the same words again change nothing, so a screen reader does not read them twice', 0, () => {
	const page = load( { words: 'Example Bea has this open too.' } );
	const line = page.box.kids[ 0 ];

	line.changes = 0;
	page.beat();
	page.says( 'Example Bea has this open too.' );

	return page.box.changes + line.changes;
} );

scenario( 'an answer with no words empties the box', [ [], '' ], () => {
	const page = load( { words: 'Example Bea has this open too.' } );

	page.beat();
	page.says( '' );

	return [ page.line(), page.box.textContent ];
} );

scenario( 'an answer of WordPress\'s with nothing for this page empties it too: signed out, or presence switched off', [], () => {
	const page = load( { words: 'Example Bea has this open too.' } );

	page.beat();
	page.answer( { server_time: 1 } );

	return page.line();
} );

scenario( 'so do an answer that the page is too old to ask, and a lost connection: nobody knows any more', [ [], [] ], () => {
	const old = load( { words: 'Example Bea has this open too.' } );
	const lost = load( { words: 'Example Bea has this open too.' } );

	old.beat();
	old.answer( { nonces_expired: true } );
	lost.beat();
	lost.lose();

	return [ old.line(), lost.line() ];
} );

scenario( 'an answer to a beat this page asked nothing in leaves the line, and so does one passed on by another tab', [ 1, 1 ], () => {
	const hidden = load( { words: 'Example Bea has this open too.', hidden: true } );
	const passed = load( { words: 'Example Bea has this open too.' } );

	hidden.beat();
	hidden.answer( { server_time: 1 } );
	passed.beat();
	passed.answer( { 'presence-online-hash': 'x' } );

	return [ hidden.line().length, passed.line().length ];
} );

scenario( 'closing the page says goodbye once, with its place and the nonce', [ [ 'https://example.test/ajax', { action: 'wpcpm_presence_leave', nonce: 'n1', kind: 'student', key: 'recA', opening: 'aaaaaaaaaaaa' } ] ], () => {
	const page = load();

	page.close();
	page.close();

	return page.sent;
} );

scenario( 'the goodbye goes with the newest nonce a beat was answered with: the one of the page runs out within a day', [ 'n1', 'n2', 'n2' ], () => {
	const page = load();
	const goodbye = () => {
		page.close();
		page.back( true );

		return page.sent[ page.sent.length - 1 ][ 1 ].nonce;
	};
	const first = goodbye();

	page.beat();
	page.answer( { server_time: 1, 'wpcpm-presence': { words: '', nonce: 'n2' } } );
	const second = goodbye();

	page.beat();
	page.says( '' );

	return [ first, second, goodbye() ];
} );

scenario( 'a page the browser kept and brings back checks in at once, and says goodbye again when it closes', [ 1, 2 ], () => {
	const page = load();

	page.close();
	page.back( true );
	page.close();

	return [ page.now, page.sent.length ];
} );

scenario( 'and shows no name of before until it is answered', [ [], [ [ 'p', 'wpcpm-ui-intro', 'Example Cyd has this open too.' ] ] ], () => {
	const page = load( { words: 'Example Bea has this open too.' } );

	page.close();
	page.back( true );
	const waiting = page.line();

	page.beat();
	page.says( 'Example Cyd has this open too.' );

	return [ waiting, page.line() ];
} );

scenario( 'a name goes when no answer has come for as long as a row is kept: WordPress stops the beats of a page nobody touches', [ 1, 0, 1, 0 ], () => {
	const drawn = load( { words: 'Example Bea has this open too.' } );
	const out = [];

	drawn.wait( 149 );
	out.push( drawn.line().length );
	drawn.wait( 150 );
	out.push( drawn.line().length );

	const told = load();

	told.beat();
	told.says( 'Example Bea has this open too.' );
	told.wait( 149 );
	out.push( told.line().length );
	told.wait( 150 );
	out.push( told.line().length );

	return out;
} );

scenario( 'it goes too where Heartbeat never starts', [ 1, 0 ], () => {
	const page = load( { words: 'Example Bea has this open too.', heartbeat: false } );
	const drawn = page.line().length;

	page.wait( 150 );

	return [ drawn, page.line().length ];
} );

scenario( 'every answer starts that time again, with one clock running', [ 1, 1 ], () => {
	const page = load( { words: 'Example Bea has this open too.' } );
	const first = [ ...page.timers.keys() ];

	page.beat();
	page.says( 'Example Bea has this open too.' );

	return [ page.timers.size, [ ...page.timers.keys() ].filter( ( id ) => ! first.includes( id ) ).length ];
} );

scenario( 'the first showing of a page is no coming back', 0, () => {
	const page = load();

	page.back( false );

	return page.now;
} );

scenario( 'without the box, or without Heartbeat, the script does nothing and throws nothing', [ 0, 0 ], () => [ load( { box: false } ).listening(), load( { heartbeat: false } ).listening() ] );

console.log( ran + ' scenarios, ' + failed + ' differ' );
process.exit( failed ? 1 : 0 );
