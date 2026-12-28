'use strict';
/*
 * The script of the table under a growth chart (assets/js/stats-figures.js), run in node on the table
 * the theme prints (bin/test-stats-js.php).
 *
 *   node bin/js/stats-figures-harness.js <theme root>  < pages.json
 *
 * Each page runs the script once, in a `vm` context of its own, on a stand-in document that knows the
 * table's frames, the fold around each and the table inside it. A frame's two widths are set here, by
 * the page's name, as a browser would measure them: at load, then after each step of the page's story
 * (the fold opened, the window made wider, the table grown, the keyboard gone). `ResizeObserver`
 * records what it is asked to watch and is fired by hand; the page named `noobserver` has none.
 *
 * Prints one JSON object, page name => what was recorded: `printed`, each frame's `tabindex` as the
 * server printed it; `after`, each frame's `tabindex` after the load and after every step (null when
 * the frame has none); `observed`, what of the first frame is watched; and `error`, the message of
 * anything the script threw, or null.
 */
const fs = require( 'fs' );
const path = require( 'path' );
const vm = require( 'vm' );

const ROOT = path.resolve( process.argv[ 2 ] || path.join( __dirname, '..', '..' ) );
const PAGES = JSON.parse( fs.readFileSync( 0, 'utf8' ) );
const SCRIPT = fs.readFileSync( path.join( ROOT, 'assets/js/stats-figures.js' ), 'utf8' );

// A frame's widths as [ what it holds, what it shows ], one pair for each frame of the page. A step
// may also say where the keyboard is (`focus`: a frame's number, or null for elsewhere) and what
// happens (`fire`): the fold is opened or closed, the frame or the table changes its size, or the
// keyboard leaves the frame.
const STORIES = {
	fits: { load: [ [ 1135, 1135 ] ] },
	wide: { load: [ [ 259, 230 ] ] },
	onepixel: { load: [ [ 231, 230 ] ] },
	folded: { load: [ [ 0, 0 ] ], steps: [ { size: [ [ 259, 230 ] ], fire: 'toggle' }, { size: [ [ 0, 0 ] ], fire: 'toggle' } ] },
	resized: { load: [ [ 259, 230 ] ], steps: [ { size: [ [ 300, 300 ] ], fire: 'frame' }, { size: [ [ 259, 230 ] ], fire: 'frame' } ] },
	tablegrows: { load: [ [ 230, 230 ] ], steps: [ { size: [ [ 280, 230 ] ], fire: 'table' } ] },
	focused: { load: [ [ 259, 230 ] ], steps: [ { focus: 0, size: [ [ 300, 300 ] ], fire: 'frame' }, { focus: null, fire: 'blur' } ] },
	noobserver: { load: [ [ 1135, 1135 ] ] },
	two: { load: [ [ 1135, 1135 ], [ 259, 230 ] ] },
	none: { load: [] },
};

function element( tag, attributes ) {
	const listeners = {};

	return {
		tag,
		attributes,
		scrollWidth: 0,
		clientWidth: 0,
		getAttribute: ( name ) => ( name in attributes ? attributes[ name ] : null ),
		hasAttribute: ( name ) => name in attributes,
		setAttribute: ( name, value ) => {
			attributes[ name ] = String( value );
		},
		removeAttribute: ( name ) => {
			delete attributes[ name ];
		},
		addEventListener: ( type, listener ) => {
			( listeners[ type ] = listeners[ type ] || [] ).push( listener );
		},
		fire: ( type ) => ( listeners[ type ] || [] ).forEach( ( listener ) => listener( { type } ) ),
	};
}

// The frames of a page, each with the fold before it and the table after it. Attribute values are
// escaped, so no `>` is inside one.
function frames( markup ) {
	const all = Array.from( markup.matchAll( /<([a-z][a-z0-9]*)((?:\s+[a-z-]+(?:="[^"]*")?)*)\s*\/?>/g ), ( tag ) => {
		const attributes = {};

		for ( const [ , name, value ] of tag[ 2 ].matchAll( /([a-z-]+)(?:="([^"]*)")?/g ) ) {
			attributes[ name ] = value || '';
		}

		return element( tag[ 1 ], attributes );
	} );

	return all.filter( ( one, at ) => {
		if ( ! ( one.attributes.class || '' ).split( /\s+/ ).includes( 'chart-figures-scroll' ) ) {
			return false;
		}

		const fold = all.slice( 0, at ).reverse().find( ( before ) => 'details' === before.tag ) || null;
		const table = all.slice( at + 1 ).find( ( after ) => 'table' === after.tag ) || null;

		one.fold = fold;
		one.table = table;
		one.closest = ( selector ) => ( 'details' === selector ? fold : null );
		one.querySelector = ( selector ) => ( 'table' === selector ? table : null );

		return true;
	} );
}

function run( name, markup ) {
	const story = STORIES[ name ];
	const got = { printed: [], after: [], observed: [], error: null };
	const all = frames( markup );
	const observers = [];
	const context = { document: { querySelectorAll: ( selector ) => ( '.chart-figures-scroll' === selector ? all : [] ), activeElement: null } };
	const measure = ( sizes ) => ( sizes || [] ).forEach( ( [ holds, shows ], at ) => {
		all[ at ].scrollWidth = holds;
		all[ at ].clientWidth = shows;
	} );
	const record = () => got.after.push( all.map( ( frame ) => frame.getAttribute( 'tabindex' ) ) );
	const resized = ( target ) => observers.filter( ( observer ) => observer.targets.includes( target ) ).forEach( ( observer ) => observer.callback( [], observer ) );

	context.window = context;

	if ( 'noobserver' !== name ) {
		context.ResizeObserver = function ( callback ) {
			const observer = { callback, targets: [], observe: ( target ) => observer.targets.push( target ) };

			observers.push( observer );

			return observer;
		};
	}

	got.printed = all.map( ( frame ) => frame.getAttribute( 'tabindex' ) );
	measure( story.load );

	try {
		vm.runInContext( SCRIPT, vm.createContext( context ) );
		record();

		for ( const step of story.steps || [] ) {
			if ( 'focus' in step ) {
				context.document.activeElement = null === step.focus ? null : all[ step.focus ];
			}

			measure( step.size );

			all.forEach( ( frame ) => {
				if ( 'toggle' === step.fire && frame.fold ) {
					frame.fold.fire( 'toggle' );
				} else if ( 'blur' === step.fire ) {
					frame.fire( 'blur' );
				} else if ( 'frame' === step.fire ) {
					resized( frame );
				} else if ( 'table' === step.fire ) {
					resized( frame.table );
				}
			} );

			record();
		}
	} catch ( error ) {
		got.error = String( error.message );
	}

	if ( all.length ) {
		const watched = observers.reduce( ( targets, observer ) => targets.concat( observer.targets ), [] );

		got.observed = [ [ 'frame', all[ 0 ] ], [ 'table', all[ 0 ].table ] ].filter( ( pair ) => watched.includes( pair[ 1 ] ) ).map( ( pair ) => pair[ 0 ] );
	}

	return got;
}

const results = {};

for ( const [ name, markup ] of Object.entries( PAGES ) ) {
	results[ name ] = run( name, markup );
}

process.stdout.write( JSON.stringify( results ) );
