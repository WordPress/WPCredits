'use strict';
/*
 * assets/js/help-center.js, run in node: what the Help Center's store does with the button, the keys, the search
 * and the AI Mentor view.
 *
 *   php bin/test-help-center.php
 *
 * which builds the store's state with the real WPCPM_Help_Center::state() and runs this file with it on its
 * standard input, as JSON (`state`, the server's state; `card`, the AI Mentor card's markup the route returns):
 *
 *   node bin/js/help-center.js <path to help-center.js>
 *
 * The module's one import, `@wordpress/interactivity`, is swapped for a stand-in store that merges the server's
 * state into the module's, as the Interactivity API does, and hands back the same objects. The page is a small
 * stand-in: elements by id that take focus, hidden flags, and a clock and fetch answered by hand. A watch callback
 * runs after every action, as the Interactivity API runs it after the state it reads changes.
 *
 * Prints `ok   <scenario>` or `FAIL <scenario>` with what was expected and what happened, then `<n> scenarios,
 * <m> differ`, and exits 1 when any scenario differs.
 */
const fs = require( 'fs' );
const vm = require( 'vm' );

const SCRIPT = process.argv[ 2 ];
const input = JSON.parse( fs.readFileSync( 0, 'utf8' ) );
const source = fs.readFileSync( SCRIPT, 'utf8' );

let ran = 0;
let failed = 0;
const queue = [];

function scenario( name, want, build ) {
	queue.push( () =>
		Promise.resolve()
			.then( build )
			.catch( ( error ) => 'threw: ' + error.message )
			.then( ( got ) => {
				const ok = JSON.stringify( got ) === JSON.stringify( want );

				ran++;
				failed += ok ? 0 : 1;
				console.log( ( ok ? 'ok   ' : 'FAIL ' ) + name );

				if ( ! ok ) {
					console.log( '       exp: ' + JSON.stringify( want ) );
					console.log( '       got: ' + JSON.stringify( got ) );
				}
			} )
	);
}

/* ---- The page ---- */

class Node {
	constructor( doc, tag, id ) {
		this.ownerDocument = doc;
		this.tagName = String( tag ).toUpperCase();
		this.id = id || '';
		this.hidden = false;
		this.value = '';
		this.attributes = {};
		this.children = [];
		this.parentNode = null;
		this.textContent = '';
		this.scrolled = false;
		// Layout, as a test lays it out: the box getBoundingClientRect() gives, the computed style, inline style.
		this.rect = null;
		this.computed = {};
		this.style = {};
	}

	getBoundingClientRect() {
		return this.rect || { top: 0, bottom: 0, left: 0, right: 0, width: 0, height: 0 };
	}

	focus() {
		this.ownerDocument.activeElement = this;
	}

	select() {}

	setAttribute( name, value ) {
		this.attributes[ name ] = String( value );
	}

	getAttribute( name ) {
		return Object.prototype.hasOwnProperty.call( this.attributes, name ) ? this.attributes[ name ] : null;
	}

	hasAttribute( name ) {
		return Object.prototype.hasOwnProperty.call( this.attributes, name );
	}

	removeAttribute( name ) {
		delete this.attributes[ name ];
	}

	appendChild( child ) {
		if ( child.parentNode ) {
			child.parentNode.removeChild( child );
		}

		child.parentNode = this;
		this.children.push( child );

		return child;
	}

	removeChild( child ) {
		this.children = this.children.filter( ( c ) => c !== child );
		child.parentNode = null;

		return child;
	}

	replaceChildren( ...nodes ) {
		this.children.slice().forEach( ( c ) => this.removeChild( c ) );
		nodes.forEach( ( n ) => this.appendChild( n ) );
	}

	contains( other ) {
		for ( let n = other; n; n = n.parentNode ) {
			if ( n === this ) {
				return true;
			}
		}

		return false;
	}

	querySelector( selector ) {
		return this.find( ( n ) => n.matches( selector ) );
	}

	matches( selector ) {
		if ( -1 !== selector.indexOf( ',' ) ) {
			return selector.split( ',' ).some( ( one ) => this.matches( one.trim() ) );
		}

		const tagged = /^([a-z]+)\[([a-z_-]+)\]$/.exec( selector );

		if ( tagged ) {
			return this.tagName === tagged[ 1 ].toUpperCase() && this.hasAttribute( tagged[ 2 ] );
		}

		const attr = /^\[([a-z_-]+)\]$/.exec( selector );

		if ( attr ) {
			return this.hasAttribute( attr[ 1 ] );
		}

		if ( '#' === selector[ 0 ] ) {
			return this.id === selector.slice( 1 );
		}

		if ( '.' === selector[ 0 ] ) {
			return ( this.getAttribute( 'class' ) || '' ).split( ' ' ).indexOf( selector.slice( 1 ) ) !== -1;
		}

		return this.tagName === selector.toUpperCase();
	}

	querySelectorAll( selector ) {
		const out = [];
		const walk = ( node ) => {
			node.children.forEach( ( child ) => {
				if ( child.matches( selector ) ) {
					out.push( child );
				}

				walk( child );
			} );
		};

		walk( this );

		return out;
	}

	find( test ) {
		for ( const child of this.children ) {
			if ( test( child ) ) {
				return child;
			}

			const deeper = child.find( test );

			if ( deeper ) {
				return deeper;
			}
		}

		return null;
	}

	scrollIntoView() {
		this.scrolled = true;
	}
}

function makePage() {
	const doc = {
		activeElement: null,
		byId: {},
		body: null,
		heard: {},
		// `toggle` does not bubble: heard on the document it has to be caught on its way down.
		addEventListener( type, listener, capture ) {
			if ( 'toggle' !== type || true === capture ) {
				this.heard[ type ] = listener;
			}
		},
		getElementById( id ) {
			const found = this.byId[ id ];

			if ( found && this.body.contains( found ) ) {
				return found;
			}

			return this.body.querySelector( '#' + id );
		},
		querySelector( selector ) {
			return this.body.querySelector( selector );
		},
		querySelectorAll( selector ) {
			return this.body.querySelectorAll( selector );
		},
		createElement( tag ) {
			return new Node( doc, tag );
		},
		createTextNode( text ) {
			const node = new Node( doc, '#text' );

			node.tagName = '#text';
			node.textContent = String( text );

			return node;
		},
		add( tag, id, parent ) {
			const node = new Node( doc, tag, id );

			this.byId[ id ] = node;
			( parent || this.body ).appendChild( node );

			return node;
		},
	};

	doc.body = new Node( doc, 'body', 'body' );
	doc.body.parentNode = null;
	// The page's size: 1280 x 900 with a 15px scrollbar, 3000px long, at its top.
	doc.documentElement = { scrollHeight: 3000, clientWidth: 1265 };

	// The Help Center's root, the button and the panel in it, as the server draws them.
	const root = doc.add( 'div', 'wpcpm-hc-root' );

	root.setAttribute( 'class', 'wpcpm-hc' );
	doc.add( 'button', 'wpcpm-hc-button', root );

	const panel = doc.add( 'div', 'wpcpm-hc-panel', root );

	doc.add( 'h2', 'wpcpm-hc-title', panel );

	// The More button and its menu, in their wrapper, as the server draws them.
	const more = doc.add( 'div', 'wpcpm-hc-more-wrap', panel );

	more.setAttribute( 'class', 'wpcpm-hc__more' );
	doc.add( 'button', 'wpcpm-hc-more-button', more );
	doc.add( 'a', 'wpcpm-hc-more-item', doc.add( 'ul', 'wpcpm-hc-more', more ) );
	doc.add( 'input', 'wpcpm-hc-search', panel );
	doc.add( 'div', 'wpcpm-hc-mentor', panel );

	return doc;
}

/* ---- The store ---- */

function merge( into, from ) {
	Object.keys( from ).forEach( ( key ) => {
		const value = from[ key ];

		if ( value && 'object' === typeof value && ! Array.isArray( value ) && into[ key ] && 'object' === typeof into[ key ] ) {
			merge( into[ key ], value );
		} else {
			into[ key ] = value;
		}
	} );

	return into;
}

/**
 * Load the store on a fresh page.
 *
 * @param {Object} options `state` overrides, `page` a function that adds to the page before the store loads.
 * @return {Object} The page, the store, the requests and helpers that drive it.
 */
function boot( options = {} ) {
	const doc = makePage();
	const frames = [];
	const timers = [];
	const requests = [];
	let made = null;

	if ( options.page ) {
		options.page( doc );
	}

	const interactivity = {
		store( namespace, definition ) {
			const state = merge( merge( {}, JSON.parse( JSON.stringify( input.state ) ) ), JSON.parse( JSON.stringify( options.state || {} ) ) );

			merge( state, definition.state || {} );
			Object.keys( input.state ).forEach( ( key ) => {
				if ( Object.prototype.hasOwnProperty.call( options.state || {}, key ) ) {
					state[ key ] = options.state[ key ];
				}
			} );
			made = { namespace, state, actions: definition.actions || {}, callbacks: definition.callbacks || {} };

			return made;
		},
		getElement() {
			return { ref: made.lastRef || null };
		},
		getContext() {
			return made.context || {};
		},
	};

	const window = {
		requestAnimationFrame( fn ) {
			frames.push( fn );

			return frames.length;
		},
		setTimeout( fn, ms ) {
			timers.push( { fn, ms } );

			return timers.length;
		},
		clearTimeout( id ) {
			if ( timers[ id - 1 ] ) {
				timers[ id - 1 ].fn = null;
			}
		},
		fetch( url, init ) {
			return new Promise( ( resolve ) => {
				requests.push( { url, init, resolve } );
			} );
		},
		DOMParser: class {
			parseFromString( markup ) {
				const body = new Node( doc, 'body', '' );

				window.parsed.push( markup );

				if ( -1 === markup.indexOf( 'data-wpcpm-tutor' ) ) {
					return { body };
				}

				const card = new Node( doc, 'section', 'wpcpm-tutor' );
				const box = new Node( doc, 'textarea', 'wpcpm-tutor-message' );
				const referer = new Node( doc, 'input', '' );

				card.setAttribute( 'data-wpcpm-tutor', '' );
				box.setAttribute( 'data-wpcpm-tutor-input', '' );
				referer.setAttribute( 'name', '_wp_http_referer' );
				referer.value = '/wp-json/wpcpm/v1/help/ai-mentor';
				card.appendChild( box );
				card.appendChild( referer );

				if ( -1 !== markup.indexOf( 'wpcpm-tutor__memory' ) ) {
					const fold = new Node( doc, 'details', '' );
					const summary = new Node( doc, 'summary', '' );

					fold.setAttribute( 'class', 'wpcpm-tutor__memory' );
					fold.open = false;
					fold.appendChild( summary );
					card.appendChild( fold );
				}

				body.appendChild( card );

				return { body };
			}
		},
		parsed: [],
		innerHeight: 900,
		scrollY: 0,
		getComputedStyle( node ) {
			return Object.assign( { display: 'block', paddingBottom: '0px' }, node.computed );
		},
		location: { pathname: '/student-report-card/', search: '?wpcpm_view=overview' },
		// The AI Mentor's own script: starts a card and says so, or, given `mount: false`, does not.
		wpcpmTutorMount( card ) {
			window.mounted.push( card.id );

			return undefined === options.mount ? true : options.mount;
		},
		mounted: [],
		document: doc,
	};

	window.window = window;

	const code = source.replace( /^import \{([^}]+)\} from '@wordpress[/]interactivity';$/m, 'const {$1} = __wpi;' );

	if ( code === source ) {
		throw new Error( 'the module does not import the Interactivity API on one line' );
	}

	vm.runInNewContext( code, { __wpi: interactivity, window, document: doc, getComputedStyle: window.getComputedStyle, console, Promise, JSON, Object, Array, String, Number, Math, encodeURIComponent, URLSearchParams, setTimeout: window.setTimeout, clearTimeout: window.clearTimeout, requestAnimationFrame: window.requestAnimationFrame, fetch: window.fetch, DOMParser: window.DOMParser } );

	const store = made;

	/** Run what the page runs after a change: the watch callbacks, then the frames. */
	function settle() {
		Object.keys( store.callbacks ).forEach( ( name ) => {
			if ( 'moveFocus' === name ) {
				store.callbacks[ name ]();
			}
		} );

		while ( frames.length ) {
			frames.shift()();
		}
	}

	/** Run an action as the Interactivity API does, a generator stepped through with what it yields. */
	async function run( name, event ) {
		const result = store.actions[ name ]( event );

		if ( result && 'function' === typeof result.next ) {
			let step = result.next();

			while ( ! step.done ) {
				let value;

				try {
					value = await step.value;
				} catch ( error ) {
					step = result.throw( error );
					continue;
				}

				step = result.next( value );
			}
		} else if ( result && 'function' === typeof result.then ) {
			await result;
		}

		settle();
	}

	/** Answer the oldest open request. */
	async function answer( status, body ) {
		const request = requests.find( ( r ) => ! r.answered );

		request.answered = true;
		request.resolve( { status, ok: status >= 200 && status < 300, json: () => Promise.resolve( body ) } );
		await new Promise( ( resolve ) => setImmediate( resolve ) );
		await new Promise( ( resolve ) => setImmediate( resolve ) );
		settle();
	}

	/** Run the timers that are due. */
	function tick() {
		const due = timers.splice( 0 );

		due.forEach( ( t ) => t.fn && t.fn() );
	}

	function focused() {
		return doc.activeElement ? doc.activeElement.id : '';
	}

	return { doc, store, state: store.state, run, answer, requests, timers, tick, settle, focused, window };
}

/* ---- The button and the panel ---- */

scenario( 'F7: the store starts with its init callback, and only then is the button the toggle: started is false until it runs', [ false, true ], async () => {
	const page = boot();
	const before = page.state.started;

	if ( 'function' !== typeof page.store.callbacks.start ) {
		return 'no callbacks.start';
	}

	page.store.callbacks.start();

	return [ before, page.state.started ];
} );

scenario( 'the button opens the panel, moves focus to its title, and notes the first open once with the REST nonce', [ true, 'wpcpm-hc-title', true, 1, 'https://example.test/wp-json/wpcpm/v1/help/seen', 'POST', 'nonce-wp_rest' ], async () => {
	const page = boot();

	await page.run( 'toggle' );

	return [ page.state.open, page.focused(), page.state.seen, page.requests.length, page.requests[ 0 ].url, page.requests[ 0 ].init.method, page.requests[ 0 ].init.headers[ 'X-WP-Nonce' ] ];
} );

scenario( 'opened again, it notes nothing more', 1, async () => {
	const page = boot();

	await page.run( 'toggle' );
	await page.run( 'toggle' );
	await page.run( 'toggle' );

	return page.requests.length;
} );

scenario( 'an account that has opened it before notes nothing', 0, async () => {
	const page = boot( { state: { seen: true } } );

	await page.run( 'toggle' );

	return page.requests.length;
} );

scenario( 'the button closes an open panel and keeps focus', [ false, 'wpcpm-hc-button' ], async () => {
	const page = boot();

	await page.run( 'toggle' );
	await page.run( 'toggle' );

	return [ page.state.open, page.focused() ];
} );

scenario( 'Close shuts the panel and gives focus back to the button', [ false, false, 'wpcpm-hc-button' ], async () => {
	const page = boot();

	await page.run( 'toggle' );
	await page.run( 'toggleMore' );
	await page.run( 'close' );

	return [ page.state.open, page.state.moreOpen, page.focused() ];
} );

scenario( 'Escape shuts the panel and gives focus back to the button', [ false, 'wpcpm-hc-button' ], async () => {
	const page = boot();

	await page.run( 'toggle' );
	await page.run( 'onKeydown', { key: 'Escape' } );

	return [ page.state.open, page.focused() ];
} );

scenario( 'Escape with the More menu open shuts the menu alone, and focus goes back to More', [ true, false, 'wpcpm-hc-more-button' ], async () => {
	const page = boot();

	await page.run( 'toggle' );
	await page.run( 'toggleMore' );
	await page.run( 'onKeydown', { key: 'Escape' } );

	return [ page.state.open, page.state.moreOpen, page.focused() ];
} );

scenario( 'F8: a click outside the More menu closes it, focus staying where it is; a click on More or inside the menu leaves it to them', [ false, 'wpcpm-hc-title', true, true ], async () => {
	const page = boot();

	if ( 'function' !== typeof page.store.actions.onDocumentClick ) {
		return 'no actions.onDocumentClick';
	}

	await page.run( 'toggle' );
	await page.run( 'toggleMore' );
	await page.run( 'onDocumentClick', { target: page.doc.getElementById( 'wpcpm-hc-title' ) } );

	const outside = [ page.state.moreOpen, page.focused() ];

	await page.run( 'toggleMore' );
	await page.run( 'onDocumentClick', { target: page.doc.getElementById( 'wpcpm-hc-more-item' ) } );

	const inside = page.state.moreOpen;

	await page.run( 'onDocumentClick', { target: page.doc.getElementById( 'wpcpm-hc-more-button' ) } );

	return [ ...outside, inside, page.state.moreOpen ];
} );

scenario( 'F8: focus leaving the More menu closes it; focus moving inside it, or to nothing (a click elsewhere, left to the click), does not', [ false, true, true, true ], async () => {
	const page = boot();

	if ( 'function' !== typeof page.store.actions.moreFocusOut ) {
		return 'no actions.moreFocusOut';
	}

	await page.run( 'toggle' );
	await page.run( 'toggleMore' );
	await page.run( 'moreFocusOut', { relatedTarget: page.doc.getElementById( 'wpcpm-hc-search' ) } );

	const left = page.state.moreOpen;

	await page.run( 'toggleMore' );
	await page.run( 'moreFocusOut', { relatedTarget: page.doc.getElementById( 'wpcpm-hc-more-item' ) } );

	const within = page.state.moreOpen;

	await page.run( 'moreFocusOut', { relatedTarget: page.doc.getElementById( 'wpcpm-hc-more-button' ) } );

	const back = page.state.moreOpen;

	await page.run( 'moreFocusOut', { relatedTarget: null } );

	return [ left, within, back, page.state.moreOpen ];
} );

scenario( 'Escape while Need help? is open over the panel leaves the panel to it', [ true, '' ], async () => {
	const page = boot( { page: ( doc ) => {
		doc.add( 'div', 'wpcpm-hb-panel' ).hidden = false;
	} } );

	await page.run( 'toggle' );
	page.doc.activeElement = null;
	await page.run( 'onKeydown', { key: 'Escape' } );

	return [ page.state.open, page.focused() ];
} );

scenario( 'once Need help? is closed, Escape shuts the panel again', false, async () => {
	const page = boot( { page: ( doc ) => {
		doc.add( 'div', 'wpcpm-hb-panel' ).hidden = true;
	} } );

	await page.run( 'toggle' );
	await page.run( 'onKeydown', { key: 'Escape' } );

	return page.state.open;
} );

scenario( 'Escape on a closed panel, and any other key, does nothing', [ false, '', true ], async () => {
	const page = boot();

	await page.run( 'onKeydown', { key: 'Escape' } );
	const closed = [ page.state.open, page.focused() ];

	await page.run( 'toggle' );
	await page.run( 'onKeydown', { key: 'Enter' } );

	return [ ...closed, page.state.open ];
} );

/* ---- Room at the page's end (B, F9) ---- */

/**
 * A page with a site footer (`footer` box and the template part around it, `display: contents`) holding a link,
 * the link `at` a box in the window, the page at its top.
 */
function footerPage( at, padding ) {
	return ( doc ) => {
		const part = doc.add( 'footer', 'part' );
		const footer = doc.add( 'footer', 'site-footer', part );
		const link = doc.add( 'a', 'last-link', footer );

		part.computed = { display: 'contents' };
		footer.rect = { top: 2700, bottom: 3000, left: 0, right: 1265, width: 1265, height: 300 };
		footer.computed = { paddingBottom: padding || '24px' };
		link.setAttribute( 'href', '#' );
		link.rect = Object.assign( { width: at.right - at.left, height: at.bottom - at.top }, at );
	};
}

scenario( 'B: a link where the button sits at the page\'s end gets room under it: the site footer\'s own bottom padding grows by what it takes, with an 8px gap', '74px', async () => {
	// The button is 68px, 20px from the window's edges: at the page's end it covers 2912 to 2980, 1177 to 1245.
	const page = boot( { page: footerPage( { top: 2930, bottom: 2954, left: 1100, right: 1240 } ) } );

	if ( 'function' !== typeof page.store.callbacks.makeRoom ) {
		return 'no callbacks.makeRoom';
	}

	page.store.callbacks.makeRoom();
	page.settle();

	return page.doc.getElementById( 'site-footer' ).style.paddingBottom;
} );

scenario( 'measured again, after a resize, the room is not added twice; the footer\'s own padding is put back first', '74px', async () => {
	const page = boot( { page: footerPage( { top: 2930, bottom: 2954, left: 1100, right: 1240 } ) } );

	page.store.callbacks.makeRoom();
	page.settle();
	page.store.callbacks.makeRoom();
	page.settle();

	return page.doc.getElementById( 'site-footer' ).style.paddingBottom;
} );

scenario( 'F9: with nothing under the button, no room is added, so no empty strip under the footer', [ '', '' ], async () => {
	const page = boot( { page: footerPage( { top: 2930, bottom: 2954, left: 20, right: 300 } ) } );

	page.store.callbacks.makeRoom();
	page.settle();

	return [ page.doc.getElementById( 'site-footer' ).style.paddingBottom || '', page.doc.getElementById( 'wpcpm-hc-root' ).style.height || '' ];
} );

// In a closed fold a control keeps a box where it would stand, and nobody can press it.
scenario( 'a link the browser does not show, in a closed fold, takes no room; shown, it takes it again; a browser that cannot say counts it', [ '', '74px', '74px' ], async () => {
	const page = boot( { page: footerPage( { top: 2930, bottom: 2954, left: 1100, right: 1240 } ) } );
	const link = page.doc.getElementById( 'last-link' );
	const measured = () => {
		page.store.callbacks.makeRoom();
		page.settle();

		return page.doc.getElementById( 'site-footer' ).style.paddingBottom || '';
	};
	const rooms = [];

	link.checkVisibility = () => false;
	rooms.push( measured() );
	link.checkVisibility = () => true;
	rooms.push( measured() );
	delete link.checkVisibility;
	rooms.push( measured() );

	return rooms;
} );

scenario( 'a fold that opens or closes has the room measured again', [ '', '74px' ], async () => {
	const page = boot( { page: footerPage( { top: 2930, bottom: 2954, left: 1100, right: 1240 } ) } );
	const link = page.doc.getElementById( 'last-link' );
	const footer = page.doc.getElementById( 'site-footer' );

	link.checkVisibility = () => false;
	page.store.callbacks.start();
	page.settle();

	const closed = footer.style.paddingBottom || '';

	link.checkVisibility = () => true;

	if ( ! page.doc.heard.toggle ) {
		return 'the page does not hear a fold';
	}

	page.doc.heard.toggle( { type: 'toggle' } );
	page.settle();

	return [ closed, footer.style.paddingBottom || '' ];
} );

scenario( 'and once the link no longer sits there, the room added before goes', '', async () => {
	const page = boot( { page: footerPage( { top: 2930, bottom: 2954, left: 1100, right: 1240 } ) } );

	page.store.callbacks.makeRoom();
	page.settle();
	page.doc.getElementById( 'last-link' ).rect = { top: 2930, bottom: 2954, left: 20, right: 300, width: 280, height: 24 };
	page.store.callbacks.makeRoom();
	page.settle();

	return page.doc.getElementById( 'site-footer' ).style.paddingBottom || '';
} );

scenario( 'with no footer, the Help Center itself keeps the room at the end of the page; the Help Center\'s own controls and the toolbar\'s never count', [ '50px', '' ], async () => {
	const page = boot( { page: ( doc ) => {
		const link = doc.add( 'a', 'last-link' );
		const bar = doc.add( 'div', 'wpadminbar' );
		const tool = doc.add( 'a', 'bar-link', bar );

		link.setAttribute( 'href', '#' );
		link.rect = { top: 2930, bottom: 2954, left: 1100, right: 1240, width: 140, height: 24 };
		tool.setAttribute( 'href', '#' );
		tool.rect = { top: 2950, bottom: 2990, left: 1180, right: 1240, width: 60, height: 40 };
	} } );

	page.doc.getElementById( 'wpcpm-hc-search' ).rect = { top: 2950, bottom: 2990, left: 1180, right: 1240, width: 60, height: 40 };
	page.store.callbacks.makeRoom();
	page.settle();

	const kept = page.doc.getElementById( 'wpcpm-hc-root' ).style.height;

	page.doc.getElementById( 'last-link' ).rect = { top: 100, bottom: 124, left: 1100, right: 1240, width: 140, height: 24 };
	page.store.callbacks.makeRoom();
	page.settle();

	return [ kept, page.doc.getElementById( 'wpcpm-hc-root' ).style.height || '' ];
} );

/* ---- The search ---- */

function typed( value ) {
	return { target: { value } };
}

function flush() {
	return new Promise( ( resolve ) => setImmediate( resolve ) ).then( () => new Promise( ( resolve ) => setImmediate( resolve ) ) );
}

const THREE = [
	{ key: 'r1', heading: 'Booking a call', guide: 'Student guide', url: 'https://example.test/student-guide/#booking', parts: [ { text: 'Pick an ', mark: false }, { text: 'hour', mark: true } ] },
	{ key: 'r2', heading: 'Calls', guide: 'Student guide', url: 'https://example.test/student-guide/#calls', parts: [] },
	{ key: 'r3', heading: 'Group sessions', guide: 'Student guide', url: 'https://example.test/student-guide/#group', parts: [] },
];

scenario( 'a search waits 250 ms, then asks the route once with the words and the nonce', [ 0, 250, 1, 'https://example.test/wp-json/wpcpm/v1/help/search?q=booking%20a%20call', 'nonce-wp_rest', true ], async () => {
	const page = boot();
	const running = page.run( 'search', typed( 'booking a call' ) );
	const before = page.requests.length;
	const wait = page.timers[ 0 ].ms;

	page.tick();
	await flush();

	const out = [ before, wait, page.requests.length, page.requests[ 0 ].url, page.requests[ 0 ].init.headers[ 'X-WP-Nonce' ], page.state.loading ];

	await page.answer( 200, { results: [] } );
	await running;

	return out;
} );

scenario( 'with the route under plain permalinks, the words join its query', 'https://example.test/?rest_route=/wpcpm/v1/help/search&q=hours', async () => {
	const page = boot( { state: { endpoints: { search: 'https://example.test/?rest_route=/wpcpm/v1/help/search', seen: '', mentor: '' } } } );
	const running = page.run( 'search', typed( 'hours' ) );

	page.tick();
	await flush();

	const url = page.requests[ 0 ].url;

	await page.answer( 200, { results: [] } );
	await running;

	return url;
} );

scenario( 'typing on within 250 ms asks once, for the last words', [ 1, 'https://example.test/wp-json/wpcpm/v1/help/search?q=boo' ], async () => {
	const page = boot();
	const first = page.run( 'search', typed( 'bo' ) );
	const second = page.run( 'search', typed( 'boo' ) );

	page.tick();
	await flush();

	const out = [ page.requests.length, page.requests[ 0 ].url ];

	await page.answer( 200, { results: [] } );
	await first;
	await second;

	return out;
} );

scenario( 'the answer shows the results, the count and the ask row, in place of the lists', [ true, true, 3, '3 results in the guides', '', 'Ask the AI Mentor about "booking"', false ], async () => {
	const page = boot();
	const running = page.run( 'search', typed( 'booking' ) );

	page.tick();
	await flush();
	await page.answer( 200, { query: 'booking', results: THREE } );
	await running;

	return [ page.state.searched, page.state.hasResults, page.state.results.length, page.state.resultsLine, page.state.message, page.state.askLine, page.state.loading ];
} );

scenario( 'one result is counted in the singular', '1 result in the guides', async () => {
	const page = boot();
	const running = page.run( 'search', typed( 'booking' ) );

	page.tick();
	await flush();
	await page.answer( 200, { results: THREE.slice( 0, 1 ) } );
	await running;

	return page.state.resultsLine;
} );

scenario( 'none found says so, and still offers to ask: Need help? for an account without the AI Mentor', [ true, false, 'Nothing in the guides matches those words.', 'Ask about the program: "zebra"' ], async () => {
	const page = boot( { state: { aiMentor: false, ask: true } } );
	const running = page.run( 'search', typed( 'zebra' ) );

	page.tick();
	await flush();
	await page.answer( 200, { results: [] } );
	await running;

	return [ page.state.searched, page.state.hasResults, page.state.message, page.state.askLine ];
} );

scenario( 'F4: the ask row shows the words as typed, $& and $\' included', 'Ask the AI Mentor about "cost $& and $\' and $1"', async () => {
	const page = boot();
	const running = page.run( 'search', typed( 'cost $& and $\' and $1' ) );

	page.tick();
	await flush();
	await page.answer( 200, { results: [] } );
	await running;

	return page.state.askLine;
} );

scenario( 'an account that may do neither gets no ask row', '', async () => {
	const page = boot( { state: { aiMentor: false, ask: false } } );
	const running = page.run( 'search', typed( 'zebra' ) );

	page.tick();
	await flush();
	await page.answer( 200, { results: [] } );
	await running;

	return page.state.askLine;
} );

scenario( 'an answer to words since changed is dropped, and the newer answer shows', [ 0, false, 1, 'Calls' ], async () => {
	const page = boot();
	const first = page.run( 'search', typed( 'book' ) );

	page.tick();
	await flush();

	const second = page.run( 'search', typed( 'calls' ) );

	await page.answer( 200, { results: THREE } );
	await first;

	const stale = [ page.state.results.length, page.state.searched ];

	page.tick();
	await flush();
	await page.answer( 200, { results: THREE.slice( 1, 2 ) } );
	await second;

	return [ ...stale, page.state.results.length, page.state.results[ 0 ].heading ];
} );

scenario( 'past the limit it says to wait a minute and shows no results', [ true, false, 0, 'That is a lot of searches at once. Wait a minute, then try again.' ], async () => {
	const page = boot();
	const running = page.run( 'search', typed( 'booking' ) );

	page.tick();
	await flush();
	await page.answer( 429, { code: 'wpcpm_help_busy', message: 'That is a lot of searches at once. Wait a minute, then try again.' } );
	await running;

	return [ page.state.searched, page.state.hasResults, page.state.results.length, page.state.message ];
} );

scenario( 'a failed search says to try again', [ 'The search did not work. Try again in a moment.', false ], async () => {
	const page = boot();
	const running = page.run( 'search', typed( 'booking' ) );

	page.tick();
	await flush();
	await page.answer( 500, null );
	await running;

	return [ page.state.message, page.state.loading ];
} );

scenario( 'under two characters it asks nothing and clears what showed', [ 0, false, false, 0, '' ], async () => {
	const page = boot( { state: { searched: true, hasResults: true, results: THREE, resultsLine: '3 results in the guides', askLine: 'x' } } );

	await page.run( 'search', typed( 'b' ) );

	return [ page.requests.length, page.state.searched, page.state.hasResults, page.state.results.length, page.state.askLine ];
} );

scenario( 'Clear the search empties the words and the results and puts focus back in the box', [ '', false, 0, 'wpcpm-hc-search' ], async () => {
	const page = boot( { state: { query: 'booking', searched: true, hasResults: true, results: THREE } } );

	await page.run( 'clear' );

	return [ page.state.query, page.state.searched, page.state.results.length, page.focused() ];
} );

scenario( 'the Need help? ask row hands it the words', 'booking a call', async () => {
	const page = boot( { state: { query: '  booking a call ' }, page: ( doc ) => {
		doc.add( 'textarea', 'wpcpm-hb-panel-input' );
	} } );

	await page.run( 'askProgram' );

	return page.doc.getElementById( 'wpcpm-hb-panel-input' ).value;
} );

scenario( 'a snippet is drawn as text, with the words found marked', [ [ '#text', 'Pick an ' ], [ 'MARK', 'hour' ], [ '#text', ' free' ] ], async () => {
	const page = boot();
	const host = page.doc.createElement( 'span' );

	page.store.context = { result: { parts: [ { text: 'Pick an ', mark: false }, { text: 'hour', mark: true }, { text: ' free', mark: false } ] } };
	page.store.lastRef = host;
	page.store.callbacks.snippet();

	return host.children.map( ( n ) => [ n.tagName, n.textContent ] );
} );

scenario( 'and markup in a snippet stays text', [ [ '#text', '<img src=x onerror=alert(1)>' ] ], async () => {
	const page = boot();
	const host = page.doc.createElement( 'span' );

	page.store.context = { result: { parts: [ { text: '<img src=x onerror=alert(1)>', mark: false } ] } };
	page.store.lastRef = host;
	page.store.callbacks.snippet();

	return host.children.map( ( n ) => [ n.tagName, n.textContent ] );
} );

/* ---- The AI Mentor inside the panel ---- */

const CARD = '<section class="wpcpm-student__section wpcpm-tutor" id="wpcpm-tutor" data-wpcpm-tutor>...</section>';
const REMEMBERS = '<section id="wpcpm-tutor" data-wpcpm-tutor><details class="wpcpm-tutor__memory"></details></section>';

scenario( 'Ask the AI Mentor opens its view, fetches the card once with the nonce, starts it, and moves focus to its box', [ true, true, 1, 'https://example.test/wp-json/wpcpm/v1/help/ai-mentor', 'nonce-wp_rest', false, [ 'wpcpm-tutor' ], true, 'wpcpm-tutor-message' ], async () => {
	const page = boot( { state: { open: true, seen: true } } );
	const opening = page.run( 'openMentor' );
	const shown = [ page.state.inMentor, page.state.mentorLoading ];

	await flush();
	await page.answer( 200, { html: CARD } );
	await opening;

	const host = page.doc.getElementById( 'wpcpm-hc-mentor' );

	return [ ...shown, page.requests.length, page.requests[ 0 ].url, page.requests[ 0 ].init.headers[ 'X-WP-Nonce' ], page.state.mentorLoading, page.window.mounted, host.contains( page.doc.getElementById( 'wpcpm-tutor' ) ), page.focused() ];
} );

scenario( 'Back returns to the Help Center; the AI Mentor again opens the same card, fetched no second time', [ false, 'wpcpm-hc-title', true, 1, 1, 'wpcpm-tutor-message' ], async () => {
	const page = boot( { state: { open: true, seen: true } } );
	const opening = page.run( 'openMentor' );

	await flush();
	await page.answer( 200, { html: CARD } );
	await opening;
	await page.run( 'back' );

	const back = [ page.state.inMentor, page.focused() ];

	await page.run( 'openMentor' );

	return [ ...back, page.state.inMentor, page.requests.length, page.window.mounted.length, page.focused() ];
} );

scenario( 'two quick presses fetch once', 1, async () => {
	const page = boot( { state: { open: true, seen: true } } );
	const one = page.run( 'openMentor' );
	const two = page.run( 'openMentor' );

	await flush();
	await page.answer( 200, { html: CARD } );
	await one;
	await two;

	return page.requests.length;
} );

scenario( 'the card\'s Forget forms come back to this page, not to the route', '/student-report-card/?wpcpm_view=overview', async () => {
	const page = boot( { state: { open: true, seen: true } } );
	const opening = page.run( 'openMentor' );

	await flush();
	await page.answer( 200, { html: CARD } );
	await opening;

	return page.doc.getElementById( 'wpcpm-hc-mentor' ).querySelectorAll( 'input' )[ 0 ].value;
} );

scenario( 'a card that does not come says so, and the next press tries again', [ true, false, [], 2 ], async () => {
	const page = boot( { state: { open: true, seen: true } } );
	const opening = page.run( 'openMentor' );

	await flush();
	await page.answer( 403, { code: 'wpcpm_help_no_ai_mentor' } );
	await opening;

	const failed = [ page.state.mentorFailed, page.state.mentorLoading, page.window.mounted.slice() ];
	const again = page.run( 'openMentor' );

	await flush();
	await page.answer( 200, { html: CARD } );
	await again;

	return [ ...failed, page.requests.length ];
} );

scenario( 'F3: a card the AI Mentor\'s script does not start is taken away and the view says it did not open, and the next press tries again', [ true, false, 0, false, 2 ], async () => {
	const page = boot( { state: { open: true, seen: true }, mount: false } );
	const opening = page.run( 'openMentor' );

	await flush();
	await page.answer( 200, { html: CARD } );
	await opening;

	const host = page.doc.getElementById( 'wpcpm-hc-mentor' );
	const failed = [ page.state.mentorFailed, page.state.mentorLoaded, host.children.length, page.state.mentorLoading ];
	const again = page.run( 'openMentor' );

	await flush();
	await page.answer( 200, { html: CARD } );
	await again;

	return [ ...failed, page.requests.length ];
} );

scenario( 'F3: and with no AI Mentor script on the page at all, the same', [ true, false, 0 ], async () => {
	const page = boot( { state: { open: true, seen: true } } );

	page.window.wpcpmTutorMount = undefined;

	const opening = page.run( 'openMentor' );

	await flush();
	await page.answer( 200, { html: CARD } );
	await opening;

	return [ page.state.mentorFailed, page.state.mentorLoaded, page.doc.getElementById( 'wpcpm-hc-mentor' ).children.length ];
} );

scenario( 'on a page already showing the AI Mentor card, the button takes the person to it, closes the panel and fetches nothing', [ 0, false, false, true, 'page-box' ], async () => {
	const page = boot( { state: { open: true, seen: true }, page: ( doc ) => {
		const card = doc.add( 'section', 'page-card' );

		card.setAttribute( 'data-wpcpm-tutor', '' );
		doc.add( 'textarea', 'page-box', card ).setAttribute( 'data-wpcpm-tutor-input', '' );
	} } );

	await page.run( 'openMentor' );

	return [ page.requests.length, page.state.open, page.state.inMentor, page.doc.getElementById( 'page-card' ).scrolled, page.focused() ];
} );

scenario( 'Ask the AI Mentor about the words fills its box with them', [ 'booking a call', 'wpcpm-tutor-message' ], async () => {
	const page = boot( { state: { open: true, seen: true, query: ' booking a call ' } } );
	const opening = page.run( 'askAbout' );

	await flush();
	await page.answer( 200, { html: CARD } );
	await opening;

	return [ page.doc.getElementById( 'wpcpm-tutor-message' ).value, page.focused() ];
} );

scenario( 'and on the page\'s own card, fills that box', 'hours', async () => {
	const page = boot( { state: { open: true, seen: true, query: 'hours' }, page: ( doc ) => {
		const card = doc.add( 'section', 'page-card' );

		card.setAttribute( 'data-wpcpm-tutor', '' );
		doc.add( 'textarea', 'page-box', card ).setAttribute( 'data-wpcpm-tutor-input', '' );
	} } );

	await page.run( 'askAbout' );

	return page.doc.getElementById( 'page-box' ).value;
} );

scenario( 'What the AI Mentor remembers about you opens the card with its memory unfolded', [ true, false, true, 'SUMMARY' ], async () => {
	const page = boot( { state: { open: true, seen: true, moreOpen: true } } );
	const opening = page.run( 'memory' );

	await flush();
	await page.answer( 200, { html: REMEMBERS } );
	await opening;

	const fold = page.doc.getElementById( 'wpcpm-hc-mentor' ).querySelector( '.wpcpm-tutor__memory' );

	return [ page.state.inMentor, page.state.moreOpen, fold.open, page.doc.activeElement ? page.doc.activeElement.tagName : '' ];
} );

( async () => {
	for ( const next of queue ) {
		await next();
	}

	console.log( '\n' + ran + ' scenarios, ' + failed + ' differ' );
	process.exit( failed ? 1 : 0 );
} )();
