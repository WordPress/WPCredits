'use strict';
/*
 * The mentor impact page's script (assets/js/mentor-impact.js), run in node on the growth section the
 * theme draws (bin/test-mentor-impact-js.php).
 *
 *   node bin/js/mentor-impact-harness.js <theme root>  < pages.json
 *
 * Each page runs the script once, in a `vm` context of its own, on a stand-in document that knows the
 * elements the script asks for. `Chart` records its two arguments. The page named `nolibs` has no
 * library, and the page named `still` is read by someone who asks for less motion. On the page named
 * `badchart`, `Chart` throws. Prints one JSON object, page name => what was recorded, with `error` the
 * message of anything the script threw, or null, and `logged` the messages of the errors it told the
 * console.
 */
const fs = require( 'fs' );
const path = require( 'path' );
const vm = require( 'vm' );

const ROOT = path.resolve( process.argv[ 2 ] || path.join( __dirname, '..', '..' ) );
const PAGES = JSON.parse( fs.readFileSync( 0, 'utf8' ) );
const SCRIPT = fs.readFileSync( path.join( ROOT, 'assets/js/mentor-impact.js' ), 'utf8' );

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
	};
}

function run( name, markup ) {
	const got = { charts: [], error: null, logged: [] };
	const context = {
		document: document( markup ),
		matchMedia: ( query ) => ( { matches: 'still' === name && '(prefers-reduced-motion: reduce)' === query } ),
		console: { error: ( error ) => got.logged.push( String( error.message ) ) },
	};
	context.window = context;

	if ( 'nolibs' !== name ) {
		context.Chart = function ( canvas, config ) {
			if ( 'badchart' === name ) {
				throw new Error( 'the chart failed' );
			}

			got.charts.push( { canvas: canvas.attributes.class, type: config.type, data: config.data, options: config.options } );
		};
	}

	try {
		vm.runInContext( SCRIPT, vm.createContext( context ) );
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
