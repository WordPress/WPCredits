'use strict';
/*
 * assets/js/dashboard-open.js, run in node: a link to a part that stands on another page of the same record moves there
 * (short pages, 1.123.145). `WPCPM_UI::pages()` prints on each link the anchors its page holds, `data-wpcpm-anchors`.
 *
 *   php bin/test-ui-pages-facts.php
 *
 * which runs: node bin/js/pages-anchors.js <path to dashboard-open.js>
 *
 * Emails sent before a page was split, and links typed since, name the view and the anchor and no page. The server never
 * sees an anchor, so only the browser can tell that the part is not here. Prints `ok   <scenario>` or `FAIL <scenario>`,
 * and exits 1 when any differs. The last scenario is a mutation proof.
 */
const fs = require( 'fs' );
const vm = require( 'vm' );
const source = fs.readFileSync( process.argv[ 2 ], 'utf8' );
const AT = 'https://example.test/institution-dashboard/?wpcpm_view=institution';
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

// A page at an address, the parts it holds, and its links: [ page, anchors, whether it is the one shown ].
function world( script, hash, here, links ) {
	const url = new URL( AT + hash );
	const replaced = [];
	const listeners = {};
	const drawn = links.map( ( [ page, anchors, shown ] ) => {
		const has = { href: AT + '&wpcpm_page=' + page, 'data-wpcpm-anchors': anchors, 'aria-current': shown ? 'page' : null };
		return { nodeName: 'A', href: has.href, getAttribute: ( name ) => ( undefined === has[ name ] ? null : has[ name ] ) };
	} );
	const document = {
		readyState: 'complete',
		body: {},
		activeElement: null,
		addEventListener: () => {},
		getElementById: ( id ) => ( here.includes( id ) ? { nodeName: 'SECTION', parentElement: null, firstElementChild: null } : null ),
		querySelector: () => null,
		querySelectorAll: ( selector ) => {
			if ( '.wpcpm-ui-pages a[data-wpcpm-anchors]' !== selector ) {
				throw new Error( 'asked for ' + selector );
			}
			return drawn;
		},
	};
	const location = { get hash() { return url.hash; }, get search() { return url.search; }, get href() { return url.href; }, replace: ( to ) => { replaced.push( to ); } };
	vm.runInNewContext( script, { document, window: { location, addEventListener: ( type, fn ) => { listeners[ type ] = fn; }, setTimeout: () => {} } } );
	return { replaced, go: ( to ) => { url.hash = to; listeners.hashchange( {} ); } };
}

const LINKS = [ [ 'details', 'wpcpm-details wpcpm-tracks', true ], [ 'people', 'wpcpm-people wpcpm-people-2', false ] ];
const THERE = AT + '&wpcpm_page=people#wpcpm-people';

scenario( 'an old link to a part of another page moves there, the anchor kept', [ THERE ], () => world( source, '#wpcpm-people', [ 'wpcpm-details' ], LINKS ).replaced );
scenario( 'a part that is on this page moves nowhere', [], () => world( source, '#wpcpm-details', [ 'wpcpm-details' ], LINKS ).replaced );
scenario( 'a part of this page that is not drawn now moves nowhere, so no page can send a reader round in a circle', [], () => world( source, '#wpcpm-tracks', [ 'wpcpm-details' ], LINKS ).replaced );
scenario( 'an anchor no page holds, none, and one that does not decode move nowhere', [ [], [], [] ], () => [ '#wpcpm-peopl', '', '#wpcpm-people%E0%A4%A' ].map( ( hash ) => world( source, hash, [], LINKS ).replaced ) );
scenario( 'a page with no row of links moves nowhere', [], () => world( source, '#wpcpm-people', [], [] ).replaced );
scenario( 'a link pressed on the page to a part of another page moves there too', [ THERE ], () => {
	const page = world( source, '', [ 'wpcpm-details' ], LINKS );
	page.go( '#wpcpm-people' );
	return page.replaced;
} );
scenario( 'without the test of the page shown the check tells it apart', 1, () => {
	const rule = "'page' !== link.getAttribute( 'aria-current' ) && ";
	if ( ! source.includes( rule ) ) {
		throw new Error( 'the rule to take out was not found' );
	}
	return world( source.replace( rule, '' ), '#wpcpm-tracks', [], LINKS ).replaced.length;
} );
process.exit( failed ? 1 : 0 );
