'use strict';
/*
 * assets/js/report-editor.js, run in node: the page a semester report is written on (Write, 1.123.145) asks before it is
 * left with unsaved words, and the closed line of a section reads as its box does.
 *
 *   php bin/test-report-editor.php
 *
 * which runs: node bin/js/report-editor.js <path to report-editor.js>
 *
 * The events are sent as a browser sends them: a submit to the window in the capture phase, to forms.js's listener on the
 * document (stood in for by `after`), then to the window again; a leave is `beforeunload`. Prints `ok   <scenario>` or
 * `FAIL <scenario>`, and exits 1 when any differs. The last scenarios are mutation proofs.
 */
const fs = require( 'fs' );
const vm = require( 'vm' );
const source = fs.readFileSync( process.argv[ 2 ], 'utf8' );
const QUESTION = 'You have words here that are not saved. Leave without saving them?';
const HERE = 'https://example.test/institution-dashboard/?wpcpm_view=reports';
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

/**
 * Write, with two sections (one holds words, one nothing), a checkbox of the quotes, and a form of another press.
 *
 * @param {Object} options now: typing handed back once; answers: what the reader says to each question; form: false for a
 *                         page with no report on it; restored: words the browser put back in the second box; quoted: what
 *                         the second section's line says while a quote is ticked, as Student Feedback's does.
 */
function world( options = {}, script = source ) {
	const listeners = [];
	const asked = [];
	const answers = ( options.answers || [] ).slice();
	const field = ( type, value ) => ( { type, value, defaultValue: value, checked: false, defaultChecked: false } );
	const section = ( value, quoted = null ) => {
		const box = field( 'textarea', value );
		const out = field( 'checkbox', '1' );
		const second = { textContent: 'as drawn' };
		const tag = { hidden: true };
		const fold = {
			getAttribute: ( name ) => ( { 'data-wpcpm-nothing': 'Nothing written yet', 'data-wpcpm-quoted': quoted }[ name ] ?? null ),
			querySelector: ( selector ) => ( { '.wpcpm-ui-fold__second': second, '.wpcpm-report-left-out': tag, textarea: box, 'input[type="checkbox"]': out }[ selector ] ),
		};
		return { box, out, second, tag, fold };
	};
	const sections = [ section( 'The first section.' ), section( '', options.quoted ) ];
	const quote = Object.assign( field( 'checkbox', '1' ), { name: 'quote_include_abc' } );
	sections[ 1 ].box.value = options.restored || '';
	const form = {
		elements: [ field( 'hidden', '2026' ), ...sections.flatMap( ( s ) => [ s.box, s.out ] ), quote, { type: 'submit', value: 'Save the report' } ],
		getAttribute: ( name ) => ( { 'data-wpcpm-leave': QUESTION, 'data-wpcpm-unsaved-now': options.now ? '1' : null }[ name ] ?? null ),
		querySelectorAll: ( selector ) => {
			if ( 'details[data-wpcpm-nothing]' !== selector ) {
				throw new Error( 'asked for ' + selector );
			}
			return sections.map( ( s ) => s.fold );
		},
	};
	// The Viewing as switcher, as switcher.js keeps it: a field that reads its select again when it is left.
	const picker = { select: 'Another school', field: 'Another school', dispatchEvent: ( sent ) => { picker.field = 'blur' === sent.type ? picker.select : picker.field; } };
	const other = { tagName: 'FORM', reset: () => { picker.select = 'This school'; picker.field = ''; }, querySelectorAll: ( selector ) => ( '[role="combobox"]' === selector ? [ picker ] : [] ) };
	const window = {
		location: { href: HERE },
		addEventListener: ( type, fn, capture ) => { listeners.push( { on: 'window', type, fn, capture: !! capture } ); },
		confirm: ( words ) => { asked.push( words ); return answers.length ? answers.shift() : false; },
	};
	const document = {
		readyState: 'complete',
		addEventListener: ( type, fn, capture ) => { listeners.push( { on: 'document', type, fn, capture: !! capture } ); },
		querySelector: ( selector ) => {
			if ( 'form[data-wpcpm-leave]' !== selector ) {
				throw new Error( 'asked for ' + selector );
			}
			return false === options.form ? null : form;
		},
	};
	vm.runInNewContext( script, { document, window, URL, Event: class { constructor( type ) { this.type = type; } } } );
	const run = ( type, capture, e ) => listeners.filter( ( l ) => type === l.type && capture === l.capture ).forEach( ( l ) => l.fn( e ) );
	const page = {
		sections, quote, asked, listeners, picker,
		/** Somebody types or ticks. */
		put( control, to ) {
			control[ 'checkbox' === control.type ? 'checked' : 'value' ] = to;
			const e = event( { target: Object.assign( control, { form } ) } );
			run( 'input', true, e );
			run( 'input', false, e );
			return page;
		},
		/** A form is submitted: `own` for the report's; `after` is what the other listeners of the page do. True: it goes. */
		submit( own, after = () => {} ) {
			const e = event( { target: own ? form : other } );
			run( 'submit', true, e );
			after( e );
			run( 'submit', false, e );
			return ! e.defaultPrevented;
		},
		/** A link is pressed. True: it goes. */
		press( link = {}, more = {} ) {
			const has = Object.assign( { href: '/institution-dashboard/?wpcpm_view=overview' }, link );
			const a = { href: new URL( has.href, HERE ).href, target: has.target || '', hasAttribute: ( name ) => name in has };
			const e = event( Object.assign( { button: 0, target: { closest: ( selector ) => ( 'a[href]' === selector ? a : null ) } }, more ) );
			run( 'click', true, e );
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
		lines: () => sections.map( ( s ) => [ s.second.textContent, ! s.tag.hidden ] ),
	};
	return page;
}

scenario( 'nothing typed: leaving, a link and another press ask nothing', [ false, true, true, [] ], () => {
	const page = world();
	return [ page.leave(), page.press(), page.submit( false ), page.asked ];
} );
scenario( 'words typed, a section left out or a quote unticked: the browser asks', [ true, true, true ], () => [
	( ( page ) => page.put( page.sections[ 1 ].box, 'Typed.' ).leave() )( world() ),
	( ( page ) => page.put( page.sections[ 0 ].out, true ).leave() )( world() ),
	( ( page ) => page.put( page.quote, true ).leave() )( world() ),
] );
scenario( 'words typed and taken out again ask nothing', false, () => {
	const page = world();
	return page.put( page.sections[ 1 ].box, 'Typed.' ).put( page.sections[ 1 ].box, '' ).leave();
} );
scenario( 'typing the question page handed back is asked about at once', [ true, false ], () => [ world( { now: true } ).leave(), world().leave() ] );
scenario( 'Save the report and Approve this report take the words with them, and ask nothing', [ true, false, [] ], () => {
	const page = world();
	page.put( page.sections[ 1 ].box, 'Typed.' );
	return [ page.submit( true ), page.leave(), page.asked ];
} );
scenario( 'Approve answered with No goes nowhere, so the words are still asked about', [ false, true ], () => {
	const page = world();
	page.put( page.sections[ 1 ].box, 'Typed.' );
	return [ page.submit( true, ( e ) => e.preventDefault() ), page.leave() ];
} );
scenario( 'another press of the page asks in its own words, and a No stops it before forms.js locks its button', [ false, [ QUESTION ], true, true ], () => {
	const page = world( { answers: [ false ] } );
	let seen;
	page.put( page.sections[ 1 ].box, 'Typed.' );
	const gone = page.submit( false, ( e ) => { seen = e.defaultPrevented; } );
	return [ gone, page.asked.slice(), seen, page.leave() ];
} );
scenario( 'a No to another school leaves the switcher on the school the page is about, and a Yes leaves the pick', [ 'This school', 'This school', 'Another school' ], () => {
	const [ no, yes ] = [ false, true ].map( ( answer ) => {
		const page = world( { answers: [ answer ] } );
		page.put( page.sections[ 1 ].box, 'Typed.' ).submit( false );
		return page.picker;
	} );
	return [ no.select, no.field, yes.field ];
} );
scenario( 'a Yes lets it go, and the browser does not ask again', [ true, 1, false ], () => {
	const page = world( { answers: [ true ] } );
	page.put( page.sections[ 1 ].box, 'Typed.' );
	return [ page.submit( false ), page.asked.length, page.leave() ];
} );
scenario( 'a Yes, then a No to a question of the press itself: the words are still asked about', [ false, true ], () => {
	const page = world( { answers: [ true ] } );
	page.put( page.sections[ 1 ].box, 'Typed.' );
	return [ page.submit( false, ( e ) => e.preventDefault() ), page.leave() ];
} );
scenario( 'a link asks too, in the page\'s words: No stays, Yes goes without a second question', [ [ false, true ], [ true, false ] ], () => [ false, true ].map( ( answer ) => {
	const page = world( { answers: [ answer ] } );
	page.put( page.sections[ 1 ].box, 'Typed.' );
	return [ page.press(), page.leave() ];
} ) );
scenario( 'a link that leaves this page where it is asks nothing: a new tab, a file, a part of this page, a mail, a press somebody else has taken', [], () => {
	const page = world();
	page.put( page.sections[ 1 ].box, 'Typed.' );
	page.press( { target: '_blank' } );
	page.press( { download: '' } );
	page.press( { href: HERE + '#wpcpm-report-quotes' } );
	page.press( { href: 'mailto:person@example.org' } );
	page.press( {}, { metaKey: true } );
	page.press( {}, { ctrlKey: true } );
	page.press( {}, { button: 1 } );
	page.press( {}, { defaultPrevented: true } );
	return page.asked;
} );
scenario( 'typing after a Yes, and coming back to the page, ask again', [ true, true ], () => {
	const typed = world( { answers: [ true ] } );
	typed.put( typed.sections[ 1 ].box, 'Typed.' );
	typed.press();
	const back = world( { answers: [ true ] } );
	back.put( back.sections[ 1 ].box, 'Typed.' );
	back.press();
	return [ typed.put( typed.sections[ 1 ].box, 'Typed more.' ).leave(), back.show().leave() ];
} );
scenario( 'the closed line follows the box: its first words in whole words, nothing written, a word longer than the line, a sentence that ends at the cut', [ 'Two  words on lines', 'Nothing written yet', 'Zażółć gęślą jaźń, example example example example example example example…', 'x'.repeat( 80 ) + '…', '😀'.repeat( 80 ) + '…', 'example '.repeat( 9 ) + 'end…' ].map( ( w ) => w.replace( '  ', ' ' ) ), () => {
	const page = world();
	return [ ' Two \n words\ton  lines ', '  \n ', '  Zażółć   gęślą\njaźń, ' + 'example '.repeat( 20 ) + 'end.', 'x'.repeat( 200 ), '😀'.repeat( 90 ), 'example '.repeat( 9 ) + 'end. Another sentence after it.' ].map( ( words ) => page.put( page.sections[ 1 ].box, words ).lines()[ 1 ][ 0 ] );
} );
scenario( 'without words of its own, Student Feedback says what a ticked quote fills, and that nothing is left with the last one unticked', [ 'Nothing written yet', 'Filled', 'Nothing written yet', 'Ours.', 'Nothing written yet' ], () => {
	const page = world( { quoted: 'Filled' } );
	const said = [ '', true, false ].map( ( to ) => page.put( page.quote, !! to ).lines()[ 1 ][ 0 ] );
	said.push( page.put( page.quote, true ).put( page.sections[ 1 ].box, 'Ours.' ).lines()[ 1 ][ 0 ] );
	const other = world();
	return said.concat( other.put( other.quote, true ).lines()[ 1 ][ 0 ] );
} );
scenario( 'and says when the section is left out, and no more when it is not', [ [ 'The first section.', true ], [ 'The first section.', false ] ], () => {
	const page = world();
	return [ true, false ].map( ( out ) => page.put( page.sections[ 0 ].out, out ).lines()[ 0 ] );
} );
scenario( 'words the browser put back in a box are on its line when the page is drawn, and count as unsaved', [ 'Put back.', true ], () => {
	const page = world( { restored: 'Put back.' } );
	return [ page.lines()[ 1 ][ 0 ], page.leave() ];
} );
scenario( 'on a page with no report being written it listens to nothing', 0, () => world( { form: false } ).listeners.length );
for ( const [ name, rule, want ] of [
	[ 'without the test of what is typed the check tells it apart', 'if ( leaving || ! unsaved() )', ( page ) => page.leave() ],
] ) {
	scenario( name, true, () => {
		if ( ! source.includes( rule ) ) {
			throw new Error( 'the rule to take out was not found' );
		}
		return want( world( {}, source.replace( rule, 'if ( leaving )' ) ) );
	} );
}
process.exit( failed ? 1 : 0 );
