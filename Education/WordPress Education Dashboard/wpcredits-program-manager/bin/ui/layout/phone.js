/*
 * Runs in the harness's page (bin/ui/layout/page.mjs) at a phone's width. phone.mjs evaluates this file and then calls
 * window.wpcpmPhone(), which opens every details and answers, per case, { name, faults }:
 *
 *   ALONE "<words>": a tab (`WPCPM_UI::pages()`) that stands by itself on a line of a row that has more than one line.
 *   TARGET <kind> <px>: "<words>": something to press whose target is under 44px high.
 *   NEAR <kind> and <kind> <px>: "<words>" "<words>": two targets less than 8px apart (the page answers by whole pixels,
 *     so 7 is the least that is read for 8). Two heads that open, or two boxes of a list whose rows are 44px high and
 *     stand on each other, are two rows, and a row's target is the row. An action laid on its own row's head, as Add a
 *     note is in My students, is part of that row; its distance to every other row is read.
 *   STARS "<words>": a scale of stars whose five do not stand on one line, or whose word for the first or the last star
 *     is not on the line under them at that star's edge, or is faded.
 *   REFUSED <kind>: a refused control (`aria-invalid`, or a choice of a refused group) with no red edge: its border, the
 *     line around a tick or the browser's file box, the edge of Choose a file, the outline of a star. Or a refusal's
 *     sentence that is not red.
 *   PALE <kind> <ratio>: "<words>": a text under 4.5 to 1 with its ground, every color and every opacity up to the page laid
 *     over each other as the page shows them. Not asked: what is disabled.
 *   FAINT <kind> <ratio>: a control whose edge, or whose own ground where that is stronger, is under 3 to 1 with what is
 *     around it: a field, a tick, a button, a code to copy, and the outline of a star. Not asked: the items of a filter, a
 *     choice made and the pages of a list, which are known by their words and not by an edge.
 *   ROW "<words>": a fact in a mentor's row of a student that is neither the call nor a question waiting: on a phone the row
 *     holds the name, the call and Add a note, and the opened card the rest.
 *   OUT <kind> <px>: "<words>": something in the main area past the line its text ends at, that no box on the way scrolls.
 *   MORE <kind>: a box that scrolls to the right with no edge that says so while there is more, or with one at its end. Read
 *     by window.wpcpmMore(), with the parts' script on the page, which marks the box.
 *
 * A target is where a press is answered, not what is drawn: it is read off the page from the middle of the control
 * out, so the room a control takes around itself (its ::after) counts and a neighbour that covers it does not.
 * Asked: buttons, the heads that open, ticks and choices, the items of a filter, the choices made, the pages and sizes
 * of a list, the tabs, the way back. Not asked: a field to type in, and a link in a sentence or in a cell, whose line is
 * its size (WCAG 2.5.8 leaves both out); a box to select a row is held to its distance from the row's name too.
 *
 * What is not drawn is left out, and so is the frame's side menu and its bar, which the reader opens by themselves.
 */
( function () {
	'use strict';

	const words = e => ( e.textContent || e.value || e.getAttribute( 'aria-label' ) || '' ).trim().replace( /\s+/g, ' ' ).slice( 0, 60 );
	const drawn = e => e.getClientRects().length > 0;

	/** The tabs of a row by the line they stand on. */
	function lines( row ) {
		const out = new Map();
		for ( const a of row.querySelectorAll( 'a' ) ) {
			const y = Math.round( a.getBoundingClientRect().top / 8 );
			out.set( y, [ ...( out.get( y ) || [] ), a ] );
		}
		return [ ...out.values() ];
	}

	function alone( box ) {
		const out = [];
		for ( const row of box.querySelectorAll( '.wpcpm-ui-pages' ) ) {
			const all = drawn( row ) ? lines( row ) : [];
			if ( all.length > 1 ) {
				for ( const line of all ) {
					if ( 1 === line.length ) {
						out.push( `ALONE "${ words( line[ 0 ] ) }"` );
					}
				}
			}
		}
		return out;
	}

	/** What stands out past the main area, the outermost of it alone: what is inside goes with it. */
	function past( box ) {
		const main = box.querySelector( '.wpcpm-frame__main' ) || box;
		const edge = main.getBoundingClientRect().right - parseFloat( getComputedStyle( main ).paddingRight ) + 1;
		const over = e => e.getBoundingClientRect().width > 1 && e.getBoundingClientRect().right > edge;
		const held = e => {
			for ( let p = e.parentElement; p && p !== main; p = p.parentElement ) {
				if ( 'visible' !== getComputedStyle( p ).overflowX || ( over( p ) && drawn( p ) ) ) {
					return true;
				}
			}
			return false;
		};
		return [ ...main.querySelectorAll( '*' ) ].filter( e => drawn( e ) && over( e ) && ! held( e ) )
			.map( e => `OUT ${ kind( e ) } ${ Math.round( e.getBoundingClientRect().right - edge ) + 1 }: "${ words( e ) }"` );
	}

	function rows( box ) {
		return [ ...box.querySelectorAll( '.wpcpm-mentee__summary :is( .wpcpm-roster__cell, .wpcpm-roster__school )' ) ]
			.filter( e => drawn( e ) && ! /^(Next|Last) call/.test( words( e ) ) )
			.map( e => `ROW "${ words( e ) }"` );
	}

	/** The scales of stars: five on a line, and under them the word for the first and the word for the last. */
	function stars( box ) {
		const out = [];
		for ( const scale of box.querySelectorAll( '.wpcpm-rating' ) ) {
			const steps = [ ...scale.querySelectorAll( '.wpcpm-rating__step' ) ].map( e => e.getBoundingClientRect() );
			const ends = [ '--low', '--high' ].map( end => scale.querySelector( '.wpcpm-rating__end' + end ) );
			if ( ! drawn( scale ) || ends.includes( null ) ) {
				continue;
			}
			const [ low, high ] = ends.map( e => { const r = document.createRange(); r.selectNodeContents( e ); return r.getBoundingClientRect(); } );
			const last = steps[ steps.length - 1 ];
			const line = steps.every( r => Math.abs( r.top - steps[ 0 ].top ) < 1 );
			const under = low.top >= last.bottom - 1 && Math.abs( low.top - high.top ) < 1;
			const edges = Math.abs( low.left - steps[ 0 ].left ) < 1 && Math.abs( high.right - last.right ) < 1;
			if ( ! line || ! under || ! edges || ends.some( e => '1' !== getComputedStyle( e ).opacity ) ) {
				out.push( `STARS "${ ends.map( words ).join( ' / ' ) }"` );
			}
		}
		return out;
	}

	/** The refused controls and the sentences that say why, against the shared red. */
	function refused( box ) {
		const RED = 'rgb(204, 24, 24)';
		const red = e => {
			const s = getComputedStyle( e );
			return ( parseFloat( s.borderTopWidth ) > 0 && RED === s.borderTopColor ) || ( 'none' !== s.outlineStyle && RED === s.outlineColor );
		};
		const out = [];
		for ( const e of box.querySelectorAll( '[aria-invalid="true"], .wpcpm-ui-choices.wpcpm-ui-field .wpcpm-ui-choice__input' ) ) {
			const stars = [ ...e.querySelectorAll( '.wpcpm-rating__star' ) ];
			const seen = e.matches( '.wpcpm-ui-file__input--hidden' ) ? e.parentElement.querySelector( '.wpcpm-ui-file__choose' ) : e;
			if ( drawn( e ) && ! ( stars.length ? stars.every( star => RED === getComputedStyle( star ).stroke ) : red( seen ) ) ) {
				out.push( `REFUSED ${ kind( e ) }` );
			}
		}
		for ( const e of box.querySelectorAll( '.wpcpm-field__problem' ) ) {
			if ( drawn( e ) && RED !== getComputedStyle( e ).color ) {
				out.push( `REFUSED words in ${ kind( e.parentElement ) }` );
			}
		}
		return out;
	}

	const PRESSED = 'button:not( .button ), summary, .wpcpm-btn, .wpcpm-button, label:has( input[type="checkbox"]:enabled, input[type="radio"]:enabled ), .wpcpm-ui-filter__item, .wpcpm-ui-paging a, .wpcpm-ui-chosen__item, .wpcpm-ui-pages a, .wpcpm-ui-back a';
	const LEFT_OUT = '.wpcpm-frame__menu, .wpcpm-frame__bar, [hidden]';
	const kind = e => String( e.className ).split( /\s+/ ).filter( c => c && ! /^(is-|js-)/.test( c ) ).slice( 0, 3 ).join( '.' ) || e.tagName.toLowerCase();

	/** Where a press on an element is answered, from its middle out, in the page's own pixels. */
	function target( e ) {
		let box = e.getBoundingClientRect();
		if ( box.top < 60 || box.bottom > window.innerHeight - 60 ) {
			window.scrollTo( { top: box.top + window.scrollY - 200, behavior: 'instant' } );
			box = e.getBoundingClientRect();
		}
		const x = box.left + box.width / 2;
		const y = box.top + box.height / 2;
		const mine = ( px, py ) => { const hit = document.elementFromPoint( px, py ); return !! hit && ( hit === e || e.contains( hit ) ); };
		// How far out a press is still answered, to a quarter of a pixel, found by halving: a target has no hole in it.
		const reach = ( dx, dy, most ) => {
			let yes = 0, no = Math.ceil( most * 4 ) + 1;
			while ( no - yes > 1 ) {
				const at = Math.floor( ( yes + no ) / 2 );
				if ( mine( x + dx * at / 4, y + dy * at / 4 ) ) { yes = at; } else { no = at; }
			}
			return yes / 4;
		};
		const up = reach( 0, -1, box.height / 2 + 24 ), down = reach( 0, 1, box.height / 2 + 24 ), left = reach( -1, 0, box.width / 2 + 24 ), right = reach( 1, 0, box.width / 2 + 24 );
		const top = y - up + window.scrollY, start = x - left;
		return { e, top, bottom: top + up + down, left: start, right: start + left + right, high: up + down };
	}

	/** Whether a row's action is laid on that same row's head, as Add a note in My students: a press beside it opens the row. */
	function onItsRow( head, action ) {
		return head.matches( 'summary.wpcpm-mentee__summary' ) && action.matches( '.wpcpm-roster__action > a' ) && head.parentElement.parentElement === action.parentElement.parentElement;
	}

	function targets( box ) {
		const out = [];
		const all = [ ...box.querySelectorAll( PRESSED ) ].filter( e => drawn( e ) && ! e.closest( LEFT_OUT ) && e.getBoundingClientRect().height > 2 && e.getBoundingClientRect().width > 2 ).map( target );
		for ( const t of all ) {
			if ( t.high < 43.5 ) {
				out.push( `TARGET ${ kind( t.e ) } ${ t.high }: "${ words( t.e ) }"` );
			}
		}
		const names = [ ...box.querySelectorAll( '.wpcpm-ui-pick-cell__name a' ) ].filter( drawn ).map( e => { const r = e.getBoundingClientRect(); return { e, top: r.top + window.scrollY, bottom: r.bottom + window.scrollY, left: r.left, right: r.right }; } );
		for ( let i = 0; i < all.length; i++ ) {
			for ( const u of [ ...all.slice( i + 1 ), ...( all[ i ].e.matches( '.wpcpm-ui-pick' ) ? names : [] ) ] ) {
				const t = all[ i ];
				if ( t.e.contains( u.e ) || u.e.contains( t.e ) || onItsRow( t.e, u.e ) || onItsRow( u.e, t.e ) || [ 'summary', '.wpcpm-ui-pick' ].some( rows => t.e.matches( rows ) && u.e.matches( rows ) ) ) {
					continue;
				}
				const across = Math.max( t.left, u.left ) - Math.min( t.right, u.right );
				const down = Math.max( t.top, u.top ) - Math.min( t.bottom, u.bottom );
				const gap = Math.round( Math.max( across, down ) * 2 ) / 2;
				if ( gap < 7 ) {
					out.push( `NEAR ${ kind( t.e ) } and ${ kind( u.e ) } ${ gap }: "${ words( t.e ) }" "${ words( u.e ) }"` );
				}
			}
		}
		return out;
	}

	window.wpcpmPhone = function () {
		document.querySelectorAll( 'details' ).forEach( d => { d.open = true; } );
		// Expand all, which the page's script shows.
		document.querySelectorAll( '[data-wpcpm-roster-bulk], [data-wpcpm-bulk]' ).forEach( e => { e.hidden = false; } );
		return [ ...document.querySelectorAll( '.h-case' ) ].map( box => ( { name: box.dataset.name, faults: [ ...new Set( [ ...alone( box ), ...stars( box ), ...refused( box ), ...rows( box ), ...past( box ), ...pale( box ), ...targets( box ) ] ) ] } ) );
	};

	/** A color as [ red, green, blue, alpha ], from `rgb()`, `rgba()` or the `color( srgb )` a mixed color reads as. */
	function rgba( color ) {
		const mixed = /^color\(srgb /.test( color );
		const n = ( String( color ).match( /\(([^)]+)\)/ ) || [ '', '0 0 0 0' ] )[ 1 ].replace( 'srgb', '' ).split( /[,\s/]+/ ).filter( Boolean ).map( Number );
		return [ ...n.slice( 0, 3 ).map( v => mixed ? v * 255 : v ), n.length > 3 ? n[ 3 ] : 1 ];
	}

	/** One color laid over another. */
	function over( a, b ) {
		const alpha = a[ 3 ] + b[ 3 ] * ( 1 - a[ 3 ] );
		return alpha ? [ ...[ 0, 1, 2 ].map( i => ( a[ i ] * a[ 3 ] + b[ i ] * b[ 3 ] * ( 1 - a[ 3 ] ) ) / alpha ), alpha ] : [ 0, 0, 0, 0 ];
	}

	/** The contrast of two colors, as WCAG counts it. */
	function contrast( a, b ) {
		const light = c => [ 0.2126, 0.7152, 0.0722 ].reduce( ( sum, part, i ) => { const v = c[ i ] / 255; return sum + part * ( v <= 0.04045 ? v / 12.92 : Math.pow( ( v + 0.055 ) / 1.055, 2.4 ) ); }, 0 );
		const [ x, y ] = [ light( a ), light( b ) ].sort( ( m, n ) => n - m );
		return ( x + 0.05 ) / ( y + 0.05 );
	}

	/** How a color on an element stands out as the page shows it: from the element's own ground, or from what is around it. */
	function shown( color, from, around ) {
		let top = rgba( color );
		let ground = [ 0, 0, 0, 0 ];
		for ( let e = from; e; e = e.parentElement ) {
			const s = getComputedStyle( e );
			if ( e !== from || ! around ) {
				top = over( top, rgba( s.backgroundColor ) );
				ground = over( ground, rgba( s.backgroundColor ) );
			}
			top = [ ...top.slice( 0, 3 ), top[ 3 ] * s.opacity ];
			ground = [ ...ground.slice( 0, 3 ), ground[ 3 ] * s.opacity ];
		}
		return contrast( over( top, [ 255, 255, 255, 1 ] ), over( ground, [ 255, 255, 255, 1 ] ) );
	}

	function pale( box ) {
		const out = [];
		const seen = e => e.checkVisibility( { visibilityProperty: true, opacityProperty: true } ) && ! e.closest( '[disabled], [aria-disabled="true"]' );
		const walk = document.createTreeWalker( box, NodeFilter.SHOW_TEXT );
		while ( walk.nextNode() ) {
			const e = walk.currentNode.parentElement;
			const line = document.createRange();
			line.selectNodeContents( walk.currentNode );
			if ( ! walk.currentNode.data.trim() || e.closest( 'script, style, option, .screen-reader-text' ) || ! seen( e ) || line.getBoundingClientRect().width < 2 ) {
				continue;
			}
			const ratio = shown( getComputedStyle( e ).color, e );
			if ( ratio < 4.495 ) {
				out.push( `PALE ${ kind( e ) } ${ ratio.toFixed( 2 ) }: "${ words( e ) }"` );
			}
		}
		for ( const e of box.querySelectorAll( 'input:not( [type="hidden"] ):not( [type="file"] ), select, textarea, button, .wpcpm-btn, .wpcpm-button, .wpcpm-tools__code, .wpcpm-rating__star' ) ) {
			const s = getComputedStyle( e );
			const star = e.matches( '.wpcpm-rating__star' );
			if ( ! seen( e ) || e.matches( '.wpcpm-ui-chosen__item' ) || ( star ? 'none' === s.stroke : ! parseFloat( s.borderLeftWidth ) || ! parseFloat( s.borderBottomWidth ) ) ) {
				continue;
			}
			const ratio = star ? shown( s.stroke, e ) : Math.max( shown( s.borderBottomColor, e, true ), shown( s.backgroundColor, e, true ) );
			if ( ratio < 2.995 ) {
				out.push( `FAINT ${ star ? 'wpcpm-rating__star' : kind( e ) } ${ ratio.toFixed( 2 ) }` );
			}
		}
		return out;
	}

	/** Two frames, in which the script's observers and its scroll listener have run. */
	const settled = () => new Promise( done => requestAnimationFrame( () => requestAnimationFrame( () => setTimeout( done, 0 ) ) ) );

	window.wpcpmMore = async function () {
		const edge = e => 'none' !== getComputedStyle( e ).maskImage;
		const out = [];
		await settled();
		for ( const box of document.querySelectorAll( '.h-case' ) ) {
			const faults = [];
			for ( const e of box.querySelectorAll( 'div, figure' ) ) {
				if ( ! drawn( e ) || ! /auto|scroll/.test( getComputedStyle( e ).overflowX ) || e.scrollWidth <= e.clientWidth + 1 ) {
					continue;
				}
				const first = edge( e );
				e.scrollLeft = e.scrollWidth;
				await settled();
				if ( ! first || edge( e ) ) {
					faults.push( `MORE ${ kind( e ) }` );
				}
				e.scrollLeft = 0;
			}
			out.push( { name: box.dataset.name, faults } );
		}
		return out;
	};
}() );
