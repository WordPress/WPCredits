'use strict';
/*
 * assets/js/unsaved.js, run in node: the Report form view of the Student Report Card asks before its typing is left behind,
 * the other tab's link first of all ("Find it faster", 1 January 2027).
 *
 *   php bin/test-unsaved.php
 *
 * which runs: node bin/js/unsaved.js <path to unsaved.js>
 *
 * The events are sent as a browser sends them: a submit to the window in the capture phase, to forms.js's listener on the
 * document (stood in for by `after`), then to the window again; a leave is `beforeunload`. Prints `ok   <scenario>` or
 * `FAIL <scenario>`, and exits 1 when any differs. The last scenario is a mutation proof.
 */
const fs = require( 'fs' );
const vm = require( 'vm' );
const source = fs.readFileSync( process.argv[ 2 ], 'utf8' );
const QUESTION = 'You have answers here that are not saved. Leave without saving them?';
const HERE = 'https://example.test/student-dashboard/?wpcpm_view=report';
let failed = 0;

function scenario( name, want, build ) {
	let got;
	try {
		got = build();
	} catch ( error ) {
		got = 'threw: ' + error.message;
	}
	const ok = JSON.stringify( got ) === JSON.stringify( want );
	failed += ok ? 0 : 1;
	console.log( ( ok ? 'ok   ' : 'FAIL ' ) + name + ( ok ? '' : '\n       exp: ' + JSON.stringify( want ) + '  got: ' + JSON.stringify( got ) ) );
}

/** An event that can be prevented once. */
function event( more ) {
	const e = Object.assign( { defaultPrevented: false, preventDefault() { e.defaultPrevented = true; } }, more );
	return e;
}

const box = ( type, value ) => ( { type, value, defaultValue: value } );
const tick = ( type, on ) => ( { type, checked: on, defaultChecked: on, value: '1', defaultValue: '1' } );
/** A select, drawn with the option `marked`, or with none marked, when the browser shows the first. */
const pick = ( marked ) => {
	const options = [ 0, 1, 2 ].map( ( at ) => ( { defaultSelected: at === marked, selected: at === Math.max( marked, 0 ) } ) );
	return { type: 'select-one', options, set( at ) { options.forEach( ( option, here ) => { option.selected = here === at; } ); } };
};

/**
 * Two forms of a page, each with one field of every kind, and a form of another press.
 *
 * @param {Object} options now: the first form is drawn from kept typing; answers: what the reader says to each question;
 *                         forms: false for a page with neither.
 */
function world( options = {}, script = source ) {
	const listeners = [];
	const asked = [];
	const answers = ( options.answers || [] ).slice();
	const make = ( now ) => {
		const fields = {
			nonce: box( 'hidden', 'abc' ), words: box( 'textarea', 'Saved.' ), line: box( 'text', 'Saved.' ), address: box( 'url', ' https://example.org/ ' ),
			yes: tick( 'checkbox', true ), rated: tick( 'radio', false ), none: pick( -1 ), chosen: pick( 1 ), picture: { type: 'file', value: '', defaultValue: '', files: [] },
			group: { type: 'fieldset' }, save: { type: 'submit', value: '', defaultValue: 'x' },
		};
		// What a browser makes of an address's outer spaces.
		fields.address.value = 'https://example.org/';
		return { fields, elements: Object.values( fields ), getAttribute: ( name ) => ( { 'data-wpcpm-leave': QUESTION, 'data-wpcpm-unsaved-now': now ? '1' : null }[ name ] ?? null ), reset() { throw new Error( 'a form with typing in it was reset' ); } };
	};
	const forms = [ make( options.now ), make( false ) ];
	const picker = { select: 'Another student', field: 'Another student', dispatchEvent: ( sent ) => { picker.field = 'blur' === sent.type ? picker.select : picker.field; } };
	const other = { reset: () => { picker.select = 'This student'; picker.field = ''; }, querySelectorAll: ( selector ) => ( '[role="combobox"]' === selector ? [ picker ] : [] ) };
	const window = {
		location: { href: HERE },
		addEventListener: ( type, fn, capture ) => { listeners.push( { type, fn, capture: !! capture } ); },
		confirm: ( words ) => { asked.push( words ); return answers.length ? answers.shift() : false; },
	};
	const document = {
		querySelectorAll: ( selector ) => {
			if ( 'form[data-wpcpm-leave]' !== selector ) {
				throw new Error( 'asked for ' + selector );
			}
			return false === options.forms ? [] : forms;
		},
		createElement: () => {
			let held = '';
			return { type: 'text', get value() { return 'url' === this.type ? held.trim() : held; }, set value( to ) { held = to; } };
		},
	};
	vm.runInNewContext( script, { document, window, Event: class { constructor( type ) { this.type = type; } } } );
	const run = ( type, capture, e ) => listeners.filter( ( l ) => type === l.type && capture === l.capture ).forEach( ( l ) => l.fn( e ) );
	const page = {
		asked, listeners, picker, forms,
		first: forms[ 0 ].fields,
		second: forms[ 1 ].fields,
		typed() { run( 'input', false, event( {} ) ); return page; },
		/** A form is submitted: 0 or 1 for the two, else another; `after` is what the page's other listeners do. True: it goes. */
		submit( which, after = () => {} ) {
			const e = event( { target: forms[ which ] || other } );
			run( 'submit', true, e );
			after( e );
			run( 'submit', false, e );
			return ! e.defaultPrevented;
		},
		/** A link is pressed. True: it goes. */
		press( link = {}, more = {} ) {
			const has = Object.assign( { href: HERE + '&wpcpm_page=feedback' }, link );
			const a = { href: has.href, target: has.target || '', hasAttribute: ( name ) => name in has };
			const e = event( Object.assign( { button: 0, target: { closest: ( selector ) => ( 'a[href]' === selector ? a : null ) } }, more ) );
			run( 'click', false, e );
			return ! e.defaultPrevented;
		},
		/** The page is left, by a link, a form or the browser. True: the browser asks. */
		leave() {
			const e = event( {} );
			run( 'beforeunload', false, e );
			return e.defaultPrevented && '' === e.returnValue;
		},
		show() { run( 'pageshow', false, event( {} ) ); return page; },
	};
	return page;
}

scenario( 'nothing typed: the other tab, another press and leaving ask nothing', [ true, true, false, [] ], () => {
	const page = world();
	return [ page.press(), page.submit( 9 ), page.leave(), page.asked ];
} );
scenario( 'a change to any kind of answer is asked about', {
	words: true, line: true, address: true, yes: true, rated: true, none: true, chosen: true, picture: true, nonce: false,
}, () => {
	const change = {
		words: ( f ) => { f.value = 'Typed.'; }, line: ( f ) => { f.value = 'Typed.'; }, address: ( f ) => { f.value = 'https://example.com/'; },
		yes: ( f ) => { f.checked = false; }, rated: ( f ) => { f.checked = true; }, none: ( f ) => f.set( 2 ), chosen: ( f ) => f.set( 0 ),
		picture: ( f ) => { f.files = [ {} ]; }, nonce: ( f ) => { f.value = 'other'; },
	};
	return Object.fromEntries( Object.entries( change ).map( ( [ name, to ] ) => {
		const page = world();
		to( page.first[ name ] );
		return [ name, page.leave() ];
	} ) );
} );
scenario( 'words typed and taken out again ask nothing', false, () => {
	const page = world();
	page.first.words.value = 'Typed.';
	page.first.words.value = 'Saved.';
	return page.leave();
} );
scenario( 'the other tab asks in the page\'s words: No stays, Yes goes without a second question', [ [ false, [ QUESTION ], true ], [ true, [ QUESTION ], false ] ], () => [ false, true ].map( ( answer ) => {
	const page = world( { answers: [ answer ] } );
	page.first.words.value = 'Typed.';
	return [ page.press(), page.asked, page.leave() ];
} ) );
scenario( 'typing a refused save handed back is asked about at once', [ true, false ], () => [ world( { now: true } ).leave(), world().leave() ] );
scenario( 'the form that is saved takes its typing with it, and asks nothing', [ true, false, [] ], () => {
	const page = world();
	page.first.words.value = 'Typed.';
	return [ page.submit( 0 ), page.leave(), page.asked ];
} );
scenario( 'saving one form asks about the typing in the other, and a No leaves both as they are', [ false, [ QUESTION ], 'Typed.', true ], () => {
	const page = world( { answers: [ false ] } );
	page.first.words.value = 'Typed.';
	let seen;
	const gone = page.submit( 1, ( e ) => { seen = e.defaultPrevented; } );
	return [ gone, page.asked, page.first.words.value, seen ];
} );
scenario( 'another press asks too, and a No leaves the switcher on the student the page is about, a Yes leaves the pick', [ 'This student', 'This student', 'Another student' ], () => {
	const [ no, yes ] = [ false, true ].map( ( answer ) => {
		const page = world( { answers: [ answer ] } );
		page.first.words.value = 'Typed.';
		page.submit( 9 );
		return page.picker;
	} );
	return [ no.select, no.field, yes.field ];
} );
scenario( 'a Yes, then a No to a question of the press itself: the typing is still asked about', [ false, true ], () => {
	const page = world( { answers: [ true ] } );
	page.first.words.value = 'Typed.';
	return [ page.submit( 9, ( e ) => e.preventDefault() ), page.leave() ];
} );
scenario( 'a link that leaves this page where it is asks nothing: a new tab, a file, a part of this page, a mail, a press somebody else has taken', [], () => {
	const page = world();
	page.first.words.value = 'Typed.';
	page.press( { target: '_blank' } );
	page.press( { download: '' } );
	page.press( { href: HERE + '#wpcpm-report-row-abc' } );
	page.press( { href: 'mailto:person@example.org' } );
	page.press( {}, { metaKey: true } );
	page.press( {}, { ctrlKey: true } );
	page.press( {}, { button: 1 } );
	page.press( {}, { defaultPrevented: true } );
	return page.asked;
} );
scenario( 'typing after a Yes, and coming back to the page, ask again', [ true, true ], () => [ ( page ) => page.typed(), ( page ) => page.show() ].map( ( then ) => {
	const page = world( { answers: [ true ] } );
	page.first.words.value = 'Typed.';
	page.press();
	return then( page ).leave();
} ) );
scenario( 'on a page with neither form it listens to nothing', 0, () => world( { forms: false } ).listeners.length );
scenario( 'without the test of what is typed the check tells it apart', true, () => {
	const rule = 'if ( leaving || ! unsaved( null ) )';
	if ( ! source.includes( rule ) ) {
		throw new Error( 'the rule to take out was not found' );
	}
	return world( {}, source.replace( rule, 'if ( leaving )' ) ).leave();
} );
process.exit( failed ? 1 : 0 );
