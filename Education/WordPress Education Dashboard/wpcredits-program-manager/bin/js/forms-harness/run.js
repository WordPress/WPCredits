'use strict';
/*
 * A small DOM stand-in, enough to run assets/js/forms.js: the confirm reader, the submit guard
 * and the tracker of the last control pressed. There is no jsdom on the machines this runs on and
 * the harness takes no dependency, so this holds only the parts of the DOM the script touches.
 *
 * Events travel as the DOM specifies: capture listeners from the document down, then the target's
 * own (capturing ones first), then bubbling listeners back up to the document. Listeners on one
 * node run in the order they were added. stopPropagation() keeps the event from the nodes after
 * the current one, and stopImmediatePropagation() from the rest of the current node's listeners too.
 */
const fs = require( 'fs' );
const vm = require( 'vm' );

class El {
	constructor( tag, attrs ) {
		this.tagName = tag.toUpperCase();
		this.attrs = Object.assign( {}, attrs || {} );
		this.children = [];
		this.parentNode = null;
		this.listeners = [];
		this.disabled = false;
		this.className = this.attrs.class || '';
		this.innerHTML = '';
		this.textContent = '';
	}

	// A label read back as it was written, either way: setting one is setting the other, as it is on a
	// page for a label that holds no markup, so a control the script re-labels and restores reads as it did.
	get innerHTML() {
		return this.label;
	}

	set innerHTML( value ) {
		this.label = value;
	}

	get textContent() {
		return this.label;
	}

	set textContent( value ) {
		this.label = value;
	}

	// The type a browser reports: lower case, and the default of a button or an input.
	get type() {
		const given = this.attrs.type;

		if ( given ) {
			return given.toLowerCase();
		}

		return 'BUTTON' === this.tagName ? 'submit' : ( 'INPUT' === this.tagName ? 'text' : undefined );
	}

	get id() {
		return this.attrs.id || '';
	}

	// The form owner: the `form="<id>"` attribute when there is one, else the nearest form above.
	get form() {
		if ( this.attrs.form ) {
			return registry.find( ( e ) => 'FORM' === e.tagName && e.attrs.id === this.attrs.form ) || null;
		}

		let parent = this.parentNode;

		while ( parent && 'FORM' !== parent.tagName ) {
			parent = parent.parentNode;
		}

		return parent || null;
	}

	add( ...kids ) {
		kids.forEach( ( kid ) => {
			kid.parentNode = this;
			this.children.push( kid );
		} );

		return this;
	}

	appendChild( kid ) {
		if ( kid.parentNode && kid.parentNode.children ) {
			kid.parentNode.children = kid.parentNode.children.filter( ( c ) => c !== kid );
		}

		this.add( kid );

		return kid;
	}

	removeChild( kid ) {
		this.children = this.children.filter( ( c ) => c !== kid );
		kid.parentNode = null;

		return kid;
	}

	get firstChild() {
		return this.children[ 0 ] || null;
	}

	getAttribute( name ) {
		return Object.prototype.hasOwnProperty.call( this.attrs, name ) ? this.attrs[ name ] : null;
	}

	setAttribute( name, value ) {
		this.attrs[ name ] = String( value );
	}

	removeAttribute( name ) {
		delete this.attrs[ name ];
	}

	// A details element's `open`, which reflects its attribute, as on a page.
	get open() {
		return null !== this.getAttribute( 'open' );
	}

	set open( value ) {
		if ( value ) {
			this.attrs.open = '';
		} else {
			delete this.attrs.open;
		}
	}

	// Where the focus is, as the page's `document.activeElement` says (1.123.58). As in a browser, an
	// element inside a closed details element is not rendered and takes no focus.
	focus() {
		for ( let node = this.parentNode; node; node = node.parentNode ) {
			if ( 'DETAILS' === node.tagName && ! node.open ) {
				return;
			}
		}

		doc.activeElement = this;
	}

	addEventListener( type, fn, options ) {
		const capture = true === options || !! ( options && options.capture );

		this.listeners.push( { type, fn, capture } );
	}

	// As on a page: the listener of that type, function and phase is taken off.
	removeEventListener( type, fn, options ) {
		const capture = true === options || !! ( options && options.capture );

		this.listeners = this.listeners.filter( ( l ) => ! ( l.type === type && l.fn === fn && l.capture === capture ) );
	}

	descendants() {
		const out = [];

		( function walk( node ) {
			node.children.forEach( ( child ) => {
				out.push( child );
				walk( child );
			} );
		}( this ) );

		return out;
	}

	// Comma lists of `tag.class[attr][attr="value"]`: all the script's selectors are of that shape.
	matches( selector ) {
		return selector.split( ',' ).map( ( s ) => s.trim() ).some( ( part ) => {
			const m = part.match( /^([a-z]*)((?:\.[a-z0-9_-]+)*)((?:\[[^\]]+\])*)$/i );

			if ( ! m ) {
				return false;
			}

			if ( m[ 1 ] && this.tagName !== m[ 1 ].toUpperCase() ) {
				return false;
			}

			const classes = ( this.attrs.class || '' ).split( /\s+/ );

			if ( ! ( m[ 2 ].match( /\.[a-z0-9_-]+/gi ) || [] ).every( ( dot ) => classes.includes( dot.slice( 1 ) ) ) ) {
				return false;
			}

			return ( m[ 3 ].match( /\[[^\]]+\]/g ) || [] ).every( ( test ) => {
				const mm = test.match( /^\[([^=\]]+)(?:="([^"]*)")?\]$/ );
				const value = this.getAttribute( mm[ 1 ] );

				return undefined === mm[ 2 ] ? null !== value : value === mm[ 2 ];
			} );
		} );
	}

	querySelectorAll( selector ) {
		return this.descendants().filter( ( e ) => e.matches( selector ) );
	}

	querySelector( selector ) {
		return this.querySelectorAll( selector )[ 0 ] || null;
	}

	closest( selector ) {
		let node = this;

		while ( node && node.matches && ! node.matches( selector ) ) {
			node = node.parentNode;
		}

		return node && node.matches ? node : null;
	}
}

// Every element made since the last reset(), in the order made: the document's tree, flat.
const registry = [];
const doc = new El( 'document' );

doc.readyState = 'complete';
doc.querySelectorAll = ( selector ) => registry.filter( ( e ) => e.matches( selector ) );
doc.querySelector = ( selector ) => doc.querySelectorAll( selector )[ 0 ] || null;
doc.createElement = ( tag ) => mk( tag );

// A new element, attached to the document until something adopts it with add().
function mk( tag, attrs ) {
	const el = new El( tag, attrs );

	el.parentNode = doc;
	registry.push( el );

	return el;
}

// The page's body: what a browser's document.activeElement falls back to when it drops the focus, as it does when it
// follows the address's fragment to an element that takes none (Gate B, B1). Not in the registry, so no selector
// finds it.
doc.body = new El( 'body' );

function reset() {
	registry.length = 0;
	doc.listeners = [];
	doc.readyState = 'complete';
	doc.activeElement = null;
}

// Run forms.js in a fresh context, as a page that has just loaded it. `state.answer` is what
// window.confirm() answers; `log.confirms` holds every question asked; `log.timeouts` holds the
// callbacks handed to setTimeout(), which flush() runs; `log.windowListeners` holds the listeners the
// script put on the window, which pageshow() and loaded() fire. `hash` is the address's fragment, '' for none.
function load( path, hash ) {
	const log = { confirms: [], timeouts: [], windowListeners: [] };
	const state = { answer: true };
	const win = {
		confirm: ( question ) => {
			log.confirms.push( question );

			return state.answer;
		},
		setTimeout: ( fn ) => {
			log.timeouts.push( fn );
		},
		addEventListener( type, fn ) {
			log.windowListeners.push( { type, fn } );
		},
		getSelection() {},
		location: { hash: hash || '' },
		CSS: undefined,
	};

	win.window = win;
	win.document = doc;
	vm.runInNewContext( fs.readFileSync( path, 'utf8' ), { window: win, document: doc, CSS: undefined } );

	return { log, state };
}

function flush( log ) {
	log.timeouts.splice( 0 ).forEach( ( fn ) => fn() );
}

// The browser shows a page again: `persisted` is true when it comes back from the back-forward cache,
// the case the script undoes a form's busy state for.
function pageshow( log, persisted ) {
	log.windowListeners.filter( ( l ) => 'pageshow' === l.type ).forEach( ( l ) => l.fn( { type: 'pageshow', persisted: !! persisted } ) );
}

// The browser has loaded the page: the window's load listeners run.
function loaded( log ) {
	log.windowListeners.filter( ( l ) => 'load' === l.type ).forEach( ( l ) => l.fn( { type: 'load' } ) );
}

// Dispatch an event at `target` through the capture, target and bubble phases.
function dispatch( target, type, init ) {
	const event = Object.assign( {
		type,
		target,
		defaultPrevented: false,
		stopped: false,
		stoppedNow: false,
		preventDefault() {
			this.defaultPrevented = true;
		},
		stopPropagation() {
			this.stopped = true;
		},
		stopImmediatePropagation() {
			this.stopped = true;
			this.stoppedNow = true;
		},
	}, init || {} );
	const ancestors = [];

	for ( let node = target.parentNode; node; node = node.parentNode ) {
		ancestors.push( node );
	}

	const run = ( node, capture ) => {
		if ( event.stopped ) {
			return;
		}

		node.listeners.slice()
			.filter( ( l ) => l.type === type && l.capture === capture )
			.forEach( ( l ) => {
				if ( event.stoppedNow ) {
					return;
				}

				event.currentTarget = node;
				l.fn( event );
			} );
	};

	ancestors.slice().reverse().forEach( ( node ) => run( node, true ) );
	run( target, true );
	run( target, false );
	ancestors.forEach( ( node ) => run( node, false ) );

	return event;
}

module.exports = { El, mk, load, flush, pageshow, loaded, dispatch, reset, registry, doc };
