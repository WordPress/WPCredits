'use strict';
/*
 * The stand-in for a page that the script harnesses in this folder share: elements that keep attributes, children,
 * text and listeners, `hidden` and `disabled` read from their attributes, and a parser for the server's own markup.
 * An innerHTML takes only '' (any markup throws), so a script that writes some fails its scenario.
 */

class Text {
	constructor( data ) {
		this.nodeType = 3;
		this.data = String( data );
		this.parentNode = null;
	}

	get textContent() {
		return this.data;
	}
}

const BOOLEAN = [ 'hidden', 'disabled' ];
const REFLECT = { id: 'id', className: 'class', type: 'type', href: 'href', target: 'target', rel: 'rel', rows: 'rows', maxLength: 'maxlength', tabIndex: 'tabindex', htmlFor: 'for' };

class Element {
	constructor( doc, tag ) {
		this.nodeType = 1;
		this.ownerDocument = doc;
		this.tagName = String( tag ).toUpperCase();
		this.attributes = {};
		this.childNodes = [];
		this.parentNode = null;
		this.listeners = {};
		this.value = '';
		this.scrollTop = 0;
		this.scrollHeight = 1000;

		BOOLEAN.forEach( ( name ) => {
			Object.defineProperty( this, name, {
				get: () => this.hasAttribute( name ),
				set: ( on ) => ( on ? this.setAttribute( name, '' ) : this.removeAttribute( name ) ),
			} );
		} );

		Object.keys( REFLECT ).forEach( ( prop ) => {
			Object.defineProperty( this, prop, {
				get: () => {
					const value = this.getAttribute( REFLECT[ prop ] );

					return 'maxLength' === prop || 'rows' === prop || 'tabIndex' === prop ? ( null === value ? -1 : Number( value ) ) : ( null === value ? '' : value );
				},
				set: ( value ) => this.setAttribute( REFLECT[ prop ], String( value ) ),
			} );
		} );
	}

	get children() {
		return this.childNodes.filter( ( node ) => 1 === node.nodeType );
	}

	get firstChild() {
		return this.childNodes[ 0 ] || null;
	}

	get textContent() {
		return this.childNodes.map( ( node ) => node.textContent ).join( '' );
	}

	set textContent( value ) {
		this.childNodes.forEach( ( node ) => {
			node.parentNode = null;
		} );
		this.childNodes = [];

		if ( '' !== String( value ) ) {
			this.appendChild( new Text( value ) );
		}
	}

	set innerHTML( value ) {
		if ( '' !== value ) {
			throw new Error( 'innerHTML was given markup: ' + value );
		}

		this.textContent = '';
	}

	get innerHTML() {
		throw new Error( 'innerHTML was read' );
	}

	getAttribute( name ) {
		return Object.prototype.hasOwnProperty.call( this.attributes, name ) ? this.attributes[ name ] : null;
	}

	setAttribute( name, value ) {
		this.attributes[ name ] = String( value );
	}

	hasAttribute( name ) {
		return Object.prototype.hasOwnProperty.call( this.attributes, name );
	}

	removeAttribute( name ) {
		delete this.attributes[ name ];
	}

	appendChild( node ) {
		return this.insertBefore( node, null );
	}

	insertBefore( node, reference ) {
		if ( node.parentNode ) {
			node.parentNode.removeChild( node );
		}

		const at = reference ? this.childNodes.indexOf( reference ) : -1;

		this.childNodes.splice( at < 0 ? this.childNodes.length : at, 0, node );
		node.parentNode = this;

		return node;
	}

	removeChild( node ) {
		this.childNodes.splice( this.childNodes.indexOf( node ), 1 );
		node.parentNode = null;

		return node;
	}

	remove() {
		if ( this.parentNode ) {
			this.parentNode.removeChild( this );
		}
	}

	all() {
		const out = [];
		const walk = ( node ) => {
			node.children.forEach( ( child ) => {
				out.push( child );
				walk( child );
			} );
		};

		walk( this );

		return out;
	}

	// One compound selector: a tag, `.class` and `[attribute]`, together.
	is( compound ) {
		const bits = compound.match( /[a-z0-9]+|\.[a-z0-9_-]+|\[[a-z0-9_-]+\]/gi ) || [];

		return bits.join( '' ) === compound && bits.every( ( bit ) => {
			if ( '.' === bit[ 0 ] ) {
				return this.className.split( /\s+/ ).indexOf( bit.slice( 1 ) ) !== -1;
			}

			if ( '[' === bit[ 0 ] ) {
				return this.hasAttribute( bit.slice( 1, -1 ) );
			}

			return this.tagName === bit.toUpperCase();
		} );
	}

	// The selectors the script and the scenarios use: compounds, a descendant of another, in a list.
	matches( selector ) {
		return selector.split( ',' ).some( ( part ) => {
			const compounds = part.trim().split( /\s+/ );

			if ( ! this.is( compounds.pop() ) ) {
				return false;
			}

			let node = this.parentNode;

			while ( compounds.length && node && 1 === node.nodeType ) {
				if ( node.is( compounds[ compounds.length - 1 ] ) ) {
					compounds.pop();
				}

				node = node.parentNode;
			}

			return ! compounds.length;
		} );
	}

	querySelectorAll( selector ) {
		return this.all().filter( ( node ) => node.matches( selector ) );
	}

	querySelector( selector ) {
		return this.querySelectorAll( selector )[ 0 ] || null;
	}

	closest( selector ) {
		let node = this;

		while ( node && 1 === node.nodeType ) {
			if ( node.matches( selector ) ) {
				return node;
			}

			node = node.parentNode;
		}

		return null;
	}

	contains( node ) {
		return node === this || this.all().indexOf( node ) !== -1;
	}

	addEventListener( type, listener ) {
		( this.listeners[ type ] = this.listeners[ type ] || [] ).push( listener );
	}

	// An event at this element, then up through its ancestors, as a click and a submit bubble.
	dispatch( type, props ) {
		const event = Object.assign( {
			type,
			target: this,
			defaultPrevented: false,
			preventDefault() {
				this.defaultPrevented = true;
			},
		}, props || {} );
		let node = this;

		while ( node && 1 === node.nodeType ) {
			( node.listeners[ type ] || [] ).forEach( ( listener ) => listener.call( node, event ) );
			node = node.parentNode;
		}

		return event;
	}

	focus() {
		if ( ! this.disabled ) {
			this.ownerDocument.activeElement = this;
		}
	}

	/** The class attribute as a list, changed in place. */
	get classList() {
		const names = () => this.className.split( /\s+/ ).filter( Boolean );
		const set = ( list ) => {
			this.className = list.join( ' ' );
		};

		return {
			contains: ( name ) => names().includes( name ),
			add: ( name ) => set( names().filter( ( one ) => one !== name ).concat( name ) ),
			remove: ( name ) => set( names().filter( ( one ) => one !== name ) ),
			toggle: ( name, on ) => set( names().filter( ( one ) => one !== name ).concat( on ? name : [] ) ),
		};
	}
}

function decode( text ) {
	return text.replace( /&(#0*39|#0*38|#\d+|amp|lt|gt|quot);/g, ( all, name ) => {
		const named = { amp: '&', lt: '<', gt: '>', quot: '"' };

		if ( named[ name ] ) {
			return named[ name ];
		}

		return String.fromCharCode( Number( name.replace( /^#0*/, '' ) ) );
	} );
}

// The server's own markup, which is well formed: tags, quoted attributes, bare attributes, self-closing tags, text.
function parse( html, doc, parent ) {
	const voids = [ 'br', 'input', 'img', 'hr' ];
	const stack = [ parent ];
	const tokens = /<!--[\s\S]*?-->|<\/([a-z0-9]+)\s*>|<([a-z0-9]+)((?:\s+[^\s=>/]+(?:="[^"]*")?)*)\s*(\/?)>|([^<]+)/gi;
	let match;

	while ( ( match = tokens.exec( html ) ) ) {
		if ( match[ 1 ] ) {
			const open = stack.pop();

			if ( ! open || open.tagName !== match[ 1 ].toUpperCase() ) {
				throw new Error( 'the markup closes </' + match[ 1 ] + '> where ' + ( open ? open.tagName : 'nothing' ) + ' is open' );
			}
		} else if ( match[ 2 ] ) {
			const element = doc.createElement( match[ 2 ] );
			const pairs = /([^\s=>/]+)(?:="([^"]*)")?/g;
			let pair;

			while ( ( pair = pairs.exec( match[ 3 ] || '' ) ) ) {
				element.attributes[ pair[ 1 ] ] = undefined === pair[ 2 ] ? '' : decode( pair[ 2 ] );
			}

			stack[ stack.length - 1 ].appendChild( element );

			if ( ! match[ 4 ] && voids.indexOf( match[ 2 ].toLowerCase() ) === -1 ) {
				stack.push( element );
			}
		} else if ( match[ 5 ] ) {
			stack[ stack.length - 1 ].appendChild( new Text( decode( match[ 5 ] ) ) );
		}
	}

	if ( 1 !== stack.length ) {
		throw new Error( 'the markup leaves ' + stack[ stack.length - 1 ].tagName + ' open' );
	}
}

module.exports = { Text, Element, decode, parse };
