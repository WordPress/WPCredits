'use strict';
/*
 * The stats page's script (assets/js/stats.js), run in node on the sections the theme draws
 * (bin/test-stats-js.php).
 *
 *   node bin/js/stats-harness.js <theme root>  < pages.json
 *
 * Each page runs the script once, in a `vm` context of its own, on a stand-in document that knows the
 * elements the script asks for. `Chart` records its two arguments and `L` records what the map is given.
 * The page named `nolibs` has neither library, and the page named `still` is read by someone who asks
 * for less motion. On the page named `badchart`, `Chart` throws. Prints one JSON object, page name => what
 * was recorded, with `error` the message of anything the script threw, or null, and `logged` the messages
 * of the errors it told the console.
 */
const fs = require( 'fs' );
const path = require( 'path' );
const vm = require( 'vm' );

const ROOT = path.resolve( process.argv[ 2 ] || path.join( __dirname, '..', '..' ) );
const PAGES = JSON.parse( fs.readFileSync( 0, 'utf8' ) );
const SCRIPT = fs.readFileSync( path.join( ROOT, 'assets/js/stats.js' ), 'utf8' );

const ENTITIES = { '&quot;': '"', '&#039;': '\'', '&lt;': '<', '&gt;': '>', '&amp;': '&' };

// The elements of a page, in order, each with its attributes. Attribute values are escaped, so no
// `>` is inside one.
function elements( markup ) {
	return Array.from( markup.matchAll( /<[a-z][a-z0-9]*((?:\s+[a-z-]+(?:="[^"]*")?)*)\s*\/?>/g ), ( tag ) => {
		const attributes = {};

		for ( const [ , name, value ] of tag[ 1 ].matchAll( /([a-z-]+)(?:="([^"]*)")?/g ) ) {
			attributes[ name ] = ( value || '' ).replace( /&(?:quot|#039|lt|gt|amp);/g, ( entity ) => ENTITIES[ entity ] );
		}

		return { attributes, getAttribute: ( name ) => ( name in attributes ? attributes[ name ] : null ) };
	} );
}

const has = ( element, name ) => ( element.attributes.class || '' ).split( /\s+/ ).includes( name );

// The stats scopes of a page. What is inside one runs to the next one's start.
function document( markup ) {
	const all = elements( markup );

	all.forEach( ( element, at ) => {
		element.querySelector = ( selector ) => {
			for ( const inside of all.slice( at + 1 ) ) {
				if ( has( inside, 'wpc-stats' ) ) {
					break;
				}

				if ( has( inside, selector.slice( 1 ) ) ) {
					return inside;
				}
			}

			return null;
		};
	} );

	return {
		querySelectorAll( selector ) {
			const [ , name, attribute ] = /^\.([\w-]+)\[([\w-]+)\]$/.exec( selector );

			return all.filter( ( element ) => has( element, name ) && attribute in element.attributes );
		},
		// What the script's escaping uses: text put in, markup read back, as a browser writes text.
		createElement() {
			let text = '';

			return {
				set textContent( value ) {
					text = String( value );
				},
				get innerHTML() {
					return text.replace( /&/g, '&amp;' ).replace( /</g, '&lt;' ).replace( />/g, '&gt;' );
				},
			};
		},
	};
}

function run( name, markup ) {
	const got = { charts: [], maps: [], tiles: [], markers: [], popups: [], maxWidths: [], delays: [], resized: 0, error: null, logged: [] };
	const queued = [];
	const context = {
		document: document( markup ),
		matchMedia: ( query ) => ( { matches: 'still' === name && '(prefers-reduced-motion: reduce)' === query } ),
		console: { error: ( error ) => got.logged.push( String( error.message ) ) },
		setTimeout: ( callback, delay ) => {
			got.delays.push( delay );
			queued.push( callback );
		},
	};
	context.window = context;

	if ( 'nolibs' !== name ) {
		context.Chart = function ( canvas, config ) {
			if ( 'badchart' === name ) {
				throw new Error( 'the chart failed' );
			}

			got.charts.push( { canvas: canvas.attributes.class, type: config.type, data: config.data, options: config.options } );
		};

		const map = {
			setView( center, zoom ) {
				Object.assign( got.maps[ got.maps.length - 1 ], { center, zoom } );
				return map;
			},
			invalidateSize() {
				got.resized++;
			},
		};

		context.L = {
			map( element, options ) {
				got.maps.push( { element: element.attributes.class, options } );
				return map;
			},
			tileLayer( url, options ) {
				got.tiles.push( { url, options } );
				return { addTo() {} };
			},
			divIcon: ( options ) => options,
			marker( latlng, options ) {
				got.markers.push( Object.assign( { latlng }, options.icon ) );
				const marker = {
					addTo: () => marker,
					bindPopup( popup, popupOptions ) {
						got.popups.push( popup );
						got.maxWidths.push( popupOptions.maxWidth );
						return marker;
					},
				};
				return marker;
			},
		};
	}

	try {
		vm.runInContext( SCRIPT, vm.createContext( context ) );
		queued.forEach( ( callback ) => callback() );
	} catch ( error ) {
		got.error = String( error.message );
	}

	return got;
}

const results = {};

for ( const [ name, markup ] of Object.entries( PAGES ) ) {
	results[ name ] = run( name, markup );
}

process.stdout.write( JSON.stringify( results ) );
