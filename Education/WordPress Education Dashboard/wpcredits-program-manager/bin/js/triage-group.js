'use strict';
/*
 * assets/js/triage.js, run in node: which group each student of the current list is filed under.
 *
 *   php bin/test-mentor-report-waiting.php
 *
 * which runs this file the way bin/test-institution-anchors.php runs bin/js/institution-anchors.js:
 *
 *   node bin/js/triage-group.js <path to triage.js> '<scenario as JSON>'
 *
 * The scenario is `{ "today": "2026-12-14", "students": { "<record>": { "info": {...}, "dates": [...], "cards": 0 } } }`:
 * `info` is what the plugin hands the script for the student (`wpcpmTriage.students`: `notes`, `end`, `isPast` and,
 * from the server, `group`), `dates` the `datetime` of each note the card prints, and `cards` how many notes the card
 * holds when the payload does not say.
 *
 * The script is run on a stand-in for the page: one `.wpcpm-dashboard` root holding the current students' list, one
 * `.wpcpm-mentee` card per student, each with the notes it prints. The stand-in keeps attributes, classes and
 * children and answers only the selectors the script asks the page for; whatever the script builds on top (the band,
 * the search, the group headings) is kept and ignored. The script files a card by the attribute it sets on it, and that
 * attribute is what this file prints, one line per student, `<record> <group>`, in the order of the scenario, then a
 * last line `done`.
 */
const fs = require( 'fs' );
const path = require( 'path' );
const vm = require( 'vm' );

const SCRIPT = path.resolve( process.argv[ 2 ] || path.join( __dirname, '..', '..', 'assets', 'js', 'triage.js' ) );
const SCENARIO = JSON.parse( process.argv[ 3 ] || '{}' );

class ClassList {
	constructor() {
		this.names = new Set();
	}

	add( ...names ) {
		names.forEach( ( name ) => this.names.add( name ) );
	}

	remove( ...names ) {
		names.forEach( ( name ) => this.names.delete( name ) );
	}

	contains( name ) {
		return this.names.has( name );
	}

	toggle( name, force ) {
		const on = undefined === force ? ! this.names.has( name ) : !! force;

		if ( on ) {
			this.names.add( name );
		} else {
			this.names.delete( name );
		}

		return on;
	}
}

class Element {
	constructor( tag, attrs ) {
		this.nodeName = String( tag ).toUpperCase();
		this.attrs = Object.assign( {}, attrs || {} );
		this.id = this.attrs.id || '';
		this.className = '';
		this.classList = new ClassList();
		this.children = [];
		this.parentNode = null;
		this.hidden = false;
		this.open = false;
		this.textContent = '';
		this.value = '';
		this.focused = false;
		this.innerHTML = '';
		this.listeners = {};
		this.found = {};
	}

	get firstChild() {
		return this.children[ 0 ] || null;
	}

	get nextSibling() {
		if ( ! this.parentNode ) {
			return null;
		}

		const at = this.parentNode.children.indexOf( this );

		return this.parentNode.children[ at + 1 ] || null;
	}

	appendChild( child ) {
		if ( child.parentNode ) {
			child.parentNode.removeChild( child );
		}

		if ( 'DOCUMENT-FRAGMENT' === child.nodeName ) {
			child.children.slice().forEach( ( inner ) => this.appendChild( inner ) );

			return child;
		}

		child.parentNode = this;
		this.children.push( child );

		return child;
	}

	insertBefore( child, before ) {
		if ( child.parentNode ) {
			child.parentNode.removeChild( child );
		}

		const at = before ? this.children.indexOf( before ) : -1;

		child.parentNode = this;

		if ( at < 0 ) {
			this.children.push( child );
		} else {
			this.children.splice( at, 0, child );
		}

		return child;
	}

	removeChild( child ) {
		const at = this.children.indexOf( child );

		if ( at >= 0 ) {
			this.children.splice( at, 1 );
		}

		child.parentNode = null;

		return child;
	}

	setAttribute( name, value ) {
		this.attrs[ name ] = String( value );

		if ( 'id' === name ) {
			this.id = String( value );
		}
	}

	getAttribute( name ) {
		return Object.prototype.hasOwnProperty.call( this.attrs, name ) ? this.attrs[ name ] : null;
	}

	removeAttribute( name ) { delete this.attrs[ name ]; }

	replaceChild( child, old ) {
		const at = this.children.indexOf( old );
		this.children[ at ] = child;
		child.parentNode = this;
		old.parentNode = null;
	}

	click() {
		( this.listeners.click || [] ).forEach( ( handler ) => handler( eventFor( this ) ) );
	}

	addEventListener( type, listener ) {
		( this.listeners[ type ] = this.listeners[ type ] || [] ).push( listener );
	}

	querySelector( selector ) {
		const found = this.found[ selector ];

		if ( found ) { return found[ 0 ] || null; }
		return this.querySelectorAll( selector )[ 0 ] || null;
	}

	querySelectorAll( selector ) {
		if ( this.found[ selector ] ) { return this.found[ selector ].slice(); }
		const found = [];
		this.children.forEach( ( child ) => {
			if ( selector[ 0 ] === '.' && child.className.split( ' ' ).includes( selector.slice( 1 ) ) ) { found.push( child ); }
			found.push( ...child.querySelectorAll( selector ) );
		} );
		return found;
	}

	focus() { this.focused = true; }

	closest( selector ) {
		if ( '[data-wpcpm-filter]' === selector && null !== this.getAttribute( 'data-wpcpm-filter' ) ) { return this; }
		if ( '[data-wpcpm-note-link]' === selector && null !== this.getAttribute( 'data-wpcpm-note-link' ) ) { return this; }
		if ( '.wpcpm-mentee' === selector && this.classList.contains( 'wpcpm-mentee' ) ) { return this; }
		return this.parentNode ? this.parentNode.closest( selector ) : null;
	}
}

function make( tag, attrs ) {
	return new Element( tag, attrs );
}

function eventFor( target ) {
	return { target, key: '', preventDefault() {}, stopPropagation() {} };
}

/* ---- The page ---- */

const root = make( 'div' );
const list = make( 'div' );
const cards = {};
const order = Object.keys( SCENARIO.students || {} );

root.classList.add( 'wpcpm-dashboard' );
list.classList.add( 'wpcpm-mentees' );
root.found[ '.wpcpm-group:not(.wpcpm-group--past) .wpcpm-mentees' ] = [ list ];
// With "head" in the scenario the root starts with the page head, as the Mentor Report Card in the frame draws it.
if ( SCENARIO.head ) {
	const head = make( 'header' );
	head.className = 'wpcpm-head';
	head.classList.add( 'wpcpm-head' );
	root.found[ '.wpcpm-head' ] = [ head ];
	root.appendChild( head );
}
const toolbar = make( 'div' );
toolbar.className = 'wpcpm-ui-bar';
const filter = make( 'div' );
const input = make( 'input' );
const clear = make( 'button' );
const status = make( 'p' );
const hint = make( 'p' );
[ 'all', 'call', 'ending', 'ok' ].forEach( ( key ) => {
	const link = make( 'a', { 'data-wpcpm-filter': key } );
	link.className = 'wpcpm-ui-filter__item';
	filter.appendChild( link );
} );
filter.found[ '[data-wpcpm-filter]' ] = filter.children.slice();
root.found[ '.wpcpm-ui-filter' ] = [ filter ];
root.found[ '#wpc-student-search' ] = [ input ];
root.found[ '.wpcpm-roster__clear' ] = [ clear ];
root.found[ '.wpc-dash__count' ] = [ status ];
root.found[ '.wpc-dash__hint' ] = [ hint ];
toolbar.appendChild( filter );
toolbar.appendChild( input );
root.appendChild( toolbar );
root.appendChild( list );

const infos = {};

order.forEach( ( record ) => {
	const student = SCENARIO.students[ record ];
	const card = make( 'article', { id: 'wpcpm-student-' + record } );
	const times = ( student.dates || [] ).map( ( stamp ) => make( 'time', { datetime: stamp } ) );
	const notes = [];

	for ( let i = 0; i < ( student.cards || 0 ); i++ ) {
		notes.push( make( 'li' ) );
	}

	card.classList.add( 'wpcpm-mentee' );
	card.id = 'wpcpm-student-' + record;
	card.found[ '.wpcpm-note__meta time[datetime]' ] = times;
	card.found[ '.wpcpm-notes__list .wpcpm-note' ] = notes;
	card.found[ '.wpcpm-mentee__disclosure' ] = [ make( 'details' ) ];
	// The box under the row's note form, on the old markup (textarea.wpcpm-notes__input) and on the parts (the field
	// part's textarea, Gate B, 18 Dec) alike.
	card.found[ '.wpcpm-notes__form textarea' ] = [ make( 'textarea' ) ];
	list.appendChild( card );
	list.found[ '.wpcpm-mentee' ] = ( list.found[ '.wpcpm-mentee' ] || [] ).concat( [ card ] );
	cards[ record ] = card;
	infos[ record ] = Object.assign( { name: record }, student.info || {} );
} );

const pastSection = make( 'section' );
const pastDisclosure = make( 'details' );
if ( SCENARIO.exercise ) {
	const pastList = make( 'div' );
	const pastCard = make( 'article', { id: 'wpcpm-student-examplePast' } );
	const pastCount = make( 'span' );
	pastCount.textContent = '1';
	pastSection.found[ '.wpcpm-mentees' ] = [ pastList ];
	pastSection.found[ '.wpcpm-group__count' ] = [ pastCount ];
	pastSection.found[ '.wpcpm-group__disclosure' ] = [ pastDisclosure ];
	pastList.found[ '.wpcpm-mentee' ] = [ pastCard ];
	pastCard.found[ '.wpcpm-note__meta time[datetime]' ] = [];
	pastCard.found[ '.wpcpm-notes__list .wpcpm-note' ] = [];
	cards.examplePast = pastCard;
	infos.examplePast = { name: 'Example Past', search: 'examplepast', isPast: true };
	root.found[ '.wpcpm-group--past' ] = [ pastSection ];
}

const documentElement = { lang: 'en' };
const handlers = [];
const document = {
	documentElement,
	createElement: ( tag ) => make( tag ),
	createDocumentFragment: () => make( 'document-fragment' ),
	querySelector: ( selector ) => ( '.wpcpm-dashboard' === selector ? root : null ),
	addEventListener: ( type, handler ) => {
		if ( 'DOMContentLoaded' === type ) {
			handlers.push( handler );
		}
	},
};
const window = {
	setTimeout: ( callback ) => { callback(); return 1; },
	clearTimeout() {},
	wpcpmTriage: {
		today: SCENARIO.today,
		students: infos,
		groups: [
			{ key: 'call', label: 'No recent note' },
			{ key: 'ending', label: 'Ending soon' },
			{ key: 'ok', label: 'On track' },
		],
		windows: SCENARIO.windows || { endingSoon: 60, staleNote: 30 },
		i18n: { noMatches: 'No students match that search.', matchCount: '%1$s of %2$s students match' },
		icons: {},
	},
};
let bulk, toggle;
if ( SCENARIO.parts ) {
	root.classList.add( 'wpcpm-ui-on' );
	bulk = make( 'div' );
	toggle = make( 'button', { 'data-expand': 'Expand all', 'data-collapse': 'Collapse all' } );
	bulk.hidden = true;
	bulk.found[ '[data-wpcpm-roster-toggle]' ] = [ toggle ];
	root.found[ '[data-wpcpm-roster-bulk]' ] = [ bulk ];
	root.found[ '.wpcpm-mentee__disclosure, .wpcpm-group__disclosure' ] = Object.values( cards ).map( card => ( card.found[ '.wpcpm-mentee__disclosure' ] || [] )[0] ).filter(Boolean);
}
const context = vm.createContext( { window, document, Date, Math, Object, Array, String, Number, isNaN, parseInt } );

vm.runInContext( fs.readFileSync( SCRIPT, 'utf8' ), context, { filename: SCRIPT } );
handlers.forEach( ( handler ) => handler() );

if ( SCENARIO.parts ) {
	if ( bulk.hidden ) throw new Error( 'the shared bulk control is revealed' );
	toggle.click();
	if ( ! root.found[ '.wpcpm-mentee__disclosure, .wpcpm-group__disclosure' ].every( fold => fold.open ) || toggle.textContent !== 'Collapse all' ) throw new Error( 'one toggle expands every fold' );
	toggle.click();
	if ( root.found[ '.wpcpm-mentee__disclosure, .wpcpm-group__disclosure' ].some( fold => fold.open ) || toggle.textContent !== 'Expand all' ) throw new Error( 'one toggle collapses every fold' );
}
order.forEach( ( record ) => {
	console.log( record + ' ' + ( cards[ record ].getAttribute( 'data-wpc-group' ) || 'none' ) );
} );
console.log( 'order ' + root.children.map( ( child ) => child.className || child.nodeName.toLowerCase() ).join( ',' ) );
if ( SCENARIO.exercise ) {
	const pressFilter = ( key ) => {
		const button = filter.children.find( ( item ) => item.getAttribute( 'data-wpcpm-filter' ) === key );
		( filter.listeners.click || [] ).forEach( ( handler ) => handler( eventFor( button ) ) );
	};
	const check = ( yes, words ) => { if ( ! yes ) { throw new Error( words ); } };
	pressFilter( 'call' );
	check( ! cards.exampleCall.hidden && cards.exampleOk.hidden && pastSection.hidden, 'the group filter hides other groups and past students' );
	check( filter.children.find( ( item ) => item.getAttribute( 'data-wpcpm-filter' ) === 'call' ).getAttribute( 'aria-pressed' ) === 'true', 'the filter announces its state' );
	pressFilter( 'call' );
	check( ! cards.exampleOk.hidden, 'the selected filter toggles back to All' );
	input.value = 'EXAMPLEOK';
	( input.listeners.input || [] ).forEach( ( handler ) => handler() );
	check( cards.exampleCall.hidden && ! cards.exampleOk.hidden, 'search matches the payload without case' );
	input.value = 'EXAMPLEPAST';
	( input.listeners.input || [] ).forEach( ( handler ) => handler() );
	check( pastDisclosure.open && ! cards.examplePast.hidden && ! pastSection.hidden, 'search finds and opens a past student' );
	clear.click();
	check( ! pastDisclosure.open && ! cards.examplePast.hidden, 'clearing search restores the past fold state' );
	input.value = 'missing example';
	( input.listeners.input || [] ).forEach( ( handler ) => handler() );
	check( status.textContent === 'No students match that search.', 'the empty search announces no matches' );
	const escape = eventFor( input );
	escape.key = 'Escape';
	( input.listeners.keydown || [] ).forEach( ( handler ) => handler( escape ) );
	check( ! cards.exampleCall.hidden && input.value === '', 'Escape clears the search' );
	const link = make( 'a', { 'data-wpcpm-note-link': '' } );
	cards.exampleOk.appendChild( link );
	( root.listeners.click || [] ).forEach( ( handler ) => handler( eventFor( link ) ) );
	check( cards.exampleOk.found[ '.wpcpm-mentee__disclosure' ][ 0 ].open && cards.exampleOk.found[ '.wpcpm-notes__form textarea' ][ 0 ].focused, 'a note action opens the row and focuses its field' );
	pressFilter( 'call' );
	pressFilter( 'all' );
	check( cards.exampleOk.found[ '.wpcpm-mentee__disclosure' ][ 0 ].open, 'filters preserve the open state' );
	console.log( 'interaction passed' );
}
console.log( 'done' );
