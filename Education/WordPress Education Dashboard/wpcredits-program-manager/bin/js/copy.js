/**
 * Runs assets/js/copy.js on a stand-in for a page and prints, as JSON, what each Copy button put on the clipboard and what
 * was said beside it. Used by bin/test-sponsor-tools.php: `node bin/js/copy.js <path of copy.js>`.
 *
 * The targets are what the plugin's pages have: a code drawn as a button (a button has a value, and an empty one), a code
 * that is a link (no value), and the HTML for a sponsor's page in a textarea, whose typed value counts and not its text.
 */
'use strict';
const fs = require( 'fs' );
const said = {};
let onClick = null;
const targets = {
	'#button': { nodeName: 'BUTTON', value: '', textContent: 'CODE-EXAMPLE-1' },
	'#link': { nodeName: 'A', textContent: 'https://example.org/claim' },
	'#textarea': { nodeName: 'TEXTAREA', value: '<a>typed</a>', textContent: '<a>first</a>' },
	'#input': { nodeName: 'INPUT', value: 'typed', textContent: '' },
};
const copied = {};
let asked = '';
global.document = {
	addEventListener: ( name, fn ) => { onClick = 'click' === name ? fn : onClick; },
	querySelector: ( selector ) => targets[ selector ] || null,
};
global.window = { isSecureContext: true, setTimeout: ( fn ) => fn() };
Object.defineProperty( global, 'navigator', { configurable: true, value: { clipboard: { writeText: ( text ) => { copied[ asked ] = text; return { then: ( done ) => done() }; } } } } );
( 0, eval )( fs.readFileSync( process.argv[ 2 ], 'utf8' ) );
Object.keys( targets ).forEach( ( selector ) => {
	const status = { textContent: '' };
	const button = { parentNode: { querySelector: () => status }, getAttribute: ( name ) => ( { 'data-wpcpm-copy': selector, 'data-wpcpm-copied': 'Copied.' } )[ name ] || null };
	asked = selector;
	onClick( { target: { closest: () => button } } );
	said[ selector ] = status.textContent;
} );
console.log( JSON.stringify( { copied, said } ) );
