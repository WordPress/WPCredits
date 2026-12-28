'use strict';
/*
 * The script of the table under a growth chart (assets/js/stats-figures.js), run in node on the table
 * the theme prints (bin/test-stats-js.php).
 *
 *   node bin/js/stats-figures-harness.js <theme root>  < pages.json
 *
 * Each page runs the script once, in a `vm` context of its own, on a stand-in document that knows the
 * table's frames, the fold around each and the table inside it. A frame's widths are set here, by the
 * page's name, as a browser would measure them: at load, then after each step of the page's story (the
 * fold opened, the window made wider, the table grown, the keyboard gone). What a frame holds depends
 * on how its table is drawn, as a table or as blocks, so the stand-in answers by the frame's class.
 * `ResizeObserver` records what it is asked to watch and is fired by hand; the page named `noobserver`
 * has none. `requestAnimationFrame` keeps what it is handed, and the browser's next frame is run by
 * hand too. `MutationObserver` records what it is asked to watch of an element, and a fold that opens
 * or closes calls it by hand. Three pages have `document.fonts`. On `latefont` it records who listens
 * for a typeface that has arrived, and names no typeface. On `quietfont` it tells of none by an event
 * and names two typefaces, each of which records who waits for its word that it has arrived. On
 * `eagerfont` its two typefaces have arrived already and say so at once.
 *
 * Prints one JSON object, page name => what was recorded: `printed`, each frame's `tabindex` as the
 * server printed it; `after`, each frame's `tabindex` after the load and after every step (null when
 * the frame has none); `blocks`, whether each frame's table is drawn as blocks, at the same moments;
 * `inside`, the same, read after an observer was fired and before the browser's next frame;
 * `observed`, what of the first frame is watched; `fold`, what the script watches of the first
 * frame's fold; `waits`, how many wait for a typeface's word that it has arrived, at the same
 * moments as `after`; `asks`, how often a typeface was asked for that word; `excused`, how many of
 * those asks also said what to do if the typeface fails; `frames`, how many of the browser's frames
 * were asked for when typefaces arrived together; and `error`, the message of anything the script
 * threw, or null.
 */
const fs = require( 'fs' );
const path = require( 'path' );
const vm = require( 'vm' );

const ROOT = path.resolve( process.argv[ 2 ] || path.join( __dirname, '..', '..' ) );
const PAGES = JSON.parse( fs.readFileSync( 0, 'utf8' ) );
const SCRIPT = fs.readFileSync( path.join( ROOT, 'assets/js/stats-figures.js' ), 'utf8' );

// A frame's widths as [ what it holds with its table drawn as a table, what it shows ], one list for
// each frame of the page. A third number is what the frame holds with the table drawn as blocks; without
// one the blocks fit. A step may also say where the keyboard is (`focus`: a frame's number, or null for
// elsewhere) and what happens (`fire`): the fold is opened or closed (`fold`: its `open` attribute
// changes), the frame or the table changes its size, the keyboard leaves the frame (`blur`), a
// typeface arrives and an event says so (`fonts`), or the typefaces the page names say they have
// arrived (`faces`).
const STORIES = {
	fits: { load: [ [ 1135, 1135 ] ] },
	wide: { load: [ [ 259, 230 ] ] },
	onepixel: { load: [ [ 231, 230 ] ] },
	folded: { load: [ [ 0, 0 ] ], steps: [ { size: [ [ 259, 230 ] ], fire: 'fold' }, { size: [ [ 0, 0 ] ], fire: 'fold' } ] },
	resized: { load: [ [ 259, 230 ] ], steps: [ { size: [ [ 300, 300 ] ], fire: 'frame' }, { size: [ [ 259, 230 ] ], fire: 'frame' } ] },
	tablegrows: { load: [ [ 230, 230 ] ], steps: [ { size: [ [ 280, 230 ] ], fire: 'table' } ] },
	stillwide: { load: [ [ 259, 230, 240 ] ] },
	latefont: { load: [ [ 270, 259 ] ], steps: [ { size: [ [ 259, 259 ] ], fire: 'fonts' } ] },
	quietfont: { load: [ [ 270, 259 ] ], steps: [ { fire: 'blur' }, { size: [ [ 259, 259 ] ], fire: 'faces' }, { fire: 'blur' } ] },
	eagerfont: { load: [ [ 259, 230 ] ], steps: [ { fire: 'blur' } ] },
	focused: { load: [ [ 259, 230, 240 ] ], steps: [ { focus: 0, size: [ [ 300, 300 ] ], fire: 'frame' }, { focus: null, fire: 'blur' } ] },
	noobserver: { load: [ [ 259, 230 ] ] },
	two: { load: [ [ 1135, 1135 ], [ 259, 230 ] ] },
	none: { load: [] },
};

function element( tag, attributes ) {
	const listeners = {};

	const classes = () => ( attributes.class || '' ).split( /\s+/ ).filter( Boolean );

	return {
		tag,
		attributes,
		scrollWidth: 0,
		clientWidth: 0,
		classList: {
			contains: ( name ) => classes().includes( name ),
			add: ( name ) => {
				attributes.class = classes().filter( ( one ) => one !== name ).concat( name ).join( ' ' );
			},
			remove: ( name ) => {
				attributes.class = classes().filter( ( one ) => one !== name ).join( ' ' );
			},
		},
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
	const got = { printed: [], after: [], blocks: [], inside: [], observed: [], fold: [], waits: [], asks: 0, excused: 0, frames: [], error: null };
	const all = frames( markup );
	const observers = [];
	const watchers = [];
	const listening = [];
	const waiting = [];
	const asked = [];
	const context = { document: { querySelectorAll: ( selector ) => ( '.chart-figures-scroll' === selector ? all : [] ), activeElement: null } };
	const measure = ( sizes ) => ( sizes || [] ).forEach( ( [ holds, shows, asBlocks ], at ) => {
		Object.defineProperty( all[ at ], 'scrollWidth', { configurable: true, get: () => ( all[ at ].classList.contains( 'is-blocks' ) ? ( undefined === asBlocks ? shows : asBlocks ) : holds ) } );
		all[ at ].clientWidth = shows;
	} );
	const drawn = () => all.map( ( frame ) => frame.classList.contains( 'is-blocks' ) );
	const record = () => {
		got.after.push( all.map( ( frame ) => frame.getAttribute( 'tabindex' ) ) );
		got.blocks.push( drawn() );
		got.waits.push( waiting.length );
	};
	const resized = ( target ) => observers.filter( ( observer ) => observer.targets.includes( target ) ).forEach( ( observer ) => observer.callback( [], observer ) );
	const nextFrame = () => asked.splice( 0 ).forEach( ( callback ) => callback( 0 ) );

	context.window = context;
	context.requestAnimationFrame = ( callback ) => asked.push( callback );
	context.MutationObserver = function ( callback ) {
		return { observe: ( target, options ) => watchers.push( { callback, target, options } ) };
	};

	// A typeface of the page: asked for its word that it has arrived, it gives it at once if it has, and
	// otherwise keeps who asked. Asked a thousand times, the typefaces are taken to be asked without
	// end, and the story is stopped.
	const face = ( arrived ) => ( {
		loaded: {
			then: ( told, failed ) => {
				got.asks++;
				got.excused += 'function' === typeof failed ? 1 : 0;

				if ( got.asks > 1000 ) {
					throw new Error( 'the typefaces were asked without end' );
				}

				if ( arrived ) {
					told();
				} else {
					waiting.push( told );
				}
			},
		},
	} );
	const faces = ( arrived ) => ( { forEach: ( each ) => [ face( arrived ), face( arrived ) ].forEach( ( one ) => each( one ) ), addEventListener: () => {} } );

	if ( 'latefont' === name ) {
		context.document.fonts = { addEventListener: ( type, listener ) => listening.push( { type, listener } ) };
	}

	if ( 'quietfont' === name ) {
		context.document.fonts = faces( false );
	}

	if ( 'eagerfont' === name ) {
		context.document.fonts = faces( true );
	}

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
				if ( 'fold' === step.fire && frame.fold ) {
					watchers.filter( ( watcher ) => watcher.target === frame.fold ).forEach( ( watcher ) => watcher.callback( [], watcher ) );
				} else if ( 'blur' === step.fire ) {
					frame.fire( 'blur' );
				} else if ( 'frame' === step.fire ) {
					resized( frame );
				} else if ( 'table' === step.fire ) {
					resized( frame.table );
				}
			} );

			if ( 'fonts' === step.fire ) {
				listening.filter( ( one ) => 'loadingdone' === one.type ).forEach( ( one ) => one.listener( { type: 'loadingdone' } ) );
			}

			if ( 'faces' === step.fire ) {
				waiting.splice( 0 ).forEach( ( told ) => told() );
				got.frames.push( asked.length );
				got.inside.push( drawn() );
			}

			if ( 'frame' === step.fire || 'table' === step.fire ) {
				got.inside.push( drawn() );
			}

			nextFrame();
			record();
		}
	} catch ( error ) {
		got.error = String( error.message );
	}

	if ( all.length ) {
		const watched = observers.reduce( ( targets, observer ) => targets.concat( observer.targets ), [] );

		got.observed = [ [ 'frame', all[ 0 ] ], [ 'table', all[ 0 ].table ] ].filter( ( pair ) => watched.includes( pair[ 1 ] ) ).map( ( pair ) => pair[ 0 ] );
		got.fold = watchers.filter( ( watcher ) => watcher.target === all[ 0 ].fold ).map( ( watcher ) => watcher.options );
	}

	return got;
}

const results = {};

for ( const [ name, markup ] of Object.entries( PAGES ) ) {
	results[ name ] = run( name, markup );
}

process.stdout.write( JSON.stringify( results ) );
