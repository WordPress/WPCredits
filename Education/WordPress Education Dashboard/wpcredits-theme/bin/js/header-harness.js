'use strict';
/*
 * The site header's scripts, run in node on the header's own server markup (bin/test-header-js.php).
 *
 *   node bin/js/header-harness.js <theme root>  < markup.json
 *
 * The markup comes on stdin, as bin/test-header-js.php renders it with the theme's own header filter:
 * a JSON object of named pages. Each scenario opens a page in the stand-in of bin/js/hub-dom.js, runs
 * assets/js/header-height.js, assets/js/header-details.js and the Get involved block's view script
 * (blocks/get-involved/view.js, theme 1.32.12) as a browser runs deferred scripts,
 * after the markup, and drives the page as a person does: a press (a pointerdown alone, or a full
 * one with the focus and the click after it), a touch, a key pressed on the element that has the
 * focus, the focus moved, a link followed.
 *
 * What the height script reads of the layout is stood in for on the page's window: a ResizeObserver
 * whose callback is kept and called by the page's `resize()`, frames that are queued and run by
 * `resize()` after the callback, and getComputedStyle() answering an element's `position` property,
 * 'static' when it has none.
 *
 * The plugin's handbook assistant is stood in for as its footer script behaves, listening on the
 * document, in the bubble phase, before the theme's scripts run: a click on
 * `[data-wpcpm-handbook-open]` is prevented, keeps that button as what opened the assistant, puts
 * `wpcpm-hb-open` on the root element and gives the focus to the page's `<main>`; the page's
 * `closeAssistant()` takes the class away, then gives the focus back to what opened it, as the
 * plugin's own close does.
 *
 * A scenario may return a promise, awaited before its answer is compared, so the mutation records a
 * browser delivers in a microtask have been delivered. Prints `ok   <scenario>` or `FAIL <scenario>`
 * with what was expected and what happened, then `N scenarios, M differ`, and exits 1 when any
 * differs.
 */
const fs = require( 'fs' );
const path = require( 'path' );
const vm = require( 'vm' );
const { page, pressKey, makeEvent } = require( './hub-dom.js' );

const ROOT = path.resolve( process.argv[ 2 ] || path.join( __dirname, '..', '..' ) );
const PAGES = JSON.parse( fs.readFileSync( 0, 'utf8' ) );
const readIfThere = ( file ) => ( fs.existsSync( path.join( ROOT, file ) ) ? fs.readFileSync( path.join( ROOT, file ), 'utf8' ) : '' );
const SCRIPTS = {
	height: fs.readFileSync( path.join( ROOT, 'assets/js/header-height.js' ), 'utf8' ),
	menu: fs.readFileSync( path.join( ROOT, 'assets/js/header-details.js' ), 'utf8' ),
	// The Get involved block's view script (theme 1.32.12), which a page with the menu loads.
	involve: readIfThere( 'blocks/get-involved/view.js' ),
};

const scenarios = [];

function scenario( name, want, build ) {
	scenarios.push( { name, want, build } );
}

/**
 * A step a scenario's answer rests on. When it does not hold, the scenario stops and says which, so a
 * step that went wrong early cannot leave the answer looking right.
 *
 * @param {boolean} fact Whether the step holds.
 * @param {string}  what What it says.
 */
function holds( fact, what ) {
	if ( ! fact ) {
		throw new Error( what );
	}
}

/**
 * Open a named page and run the header's scripts on it.
 *
 * @param {string}   name   A page of PAGES.
 * @param {Function} before Optional: called with the page before the scripts run, as where a scenario
 *                          lays out the boxes the height script reads as it starts, or takes away
 *                          something the window would have.
 * @return {Object} The page, with its `resize()` and `closeAssistant()`.
 */
function open( name, before ) {
	const where = page( PAGES[ name ], '' );
	const root = where.document.documentElement;
	const observers = [];
	const frames = [];
	let opener = null;

	where.window.ResizeObserver = class {
		constructor( callback ) {
			this.callback = callback;
			observers.push( this );
		}

		observe( target ) {
			this.target = target;
		}
	};

	// A frame's number is never 0, as a browser's is not.
	where.window.requestAnimationFrame = ( callback ) => frames.push( callback );
	where.window.getComputedStyle = ( element ) => ( { position: element.position || 'static' } );

	where.resize = () => {
		observers.forEach( ( observer ) => observer.callback( [ { target: observer.target } ], observer ) );
		frames.splice( 0 ).forEach( ( frame ) => frame( 0 ) );
	};

	where.document.addEventListener( 'click', ( event ) => {
		const trigger = event.target.closest( '[data-wpcpm-handbook-open]' );

		if ( trigger ) {
			event.preventDefault();
			opener = trigger;
			root.classList.add( 'wpcpm-hb-open' );
			where.document.querySelector( 'main' ).focus();
		}
	} );

	where.closeAssistant = () => {
		root.classList.remove( 'wpcpm-hb-open' );

		if ( opener && root.contains( opener ) ) {
			opener.focus();
		}

		opener = null;
	};

	if ( before ) {
		before( where );
	}

	const context = vm.createContext( { document: where.document, window: where.window } );

	[ 'height', 'menu', 'involve' ].forEach( ( key ) => vm.runInContext( SCRIPTS[ key ], context ) );

	return where;
}

/**
 * Focus an element, then click it, as a keyboard or a tap that focuses does.
 *
 * @param {Element} element The element.
 */
function tap( element ) {
	element.focus();
	element.click();
}

/**
 * A press as a browser makes it with a mouse: a pointerdown on the element, then the focus (to the
 * link, button or element with a tabindex the element is or sits in, or, where there is none, away
 * from whatever had it), then the click. A button is focused by the press here; Safari does not focus
 * one, which a scenario makes with `blur()` and `click()`.
 *
 * @param {Element} element What is pressed.
 */
function fullPress( element ) {
	const focusable = element.closest( 'a[href], button, [tabindex]' );
	const had = element.ownerDocument.activeElement;

	press( element );

	if ( focusable ) {
		focusable.focus();
	} else if ( had ) {
		had.blur();
	}

	element.click();
}

/**
 * Wait until every microtask queued so far, and every one those queue, has run.
 *
 * @return {Promise} Settled after them.
 */
function settled() {
	return new Promise( ( resolve ) => setImmediate( resolve ) );
}

const header = ( where ) => where.document.querySelector( '.wpc-header' );
const account = ( where ) => where.document.querySelector( '.wpc-viewer__account' );
const language = ( where ) => where.document.querySelector( '.wpcpm-language' );
const isOpen = ( menu ) => null !== menu.getAttribute( 'open' );
const unfold = ( menu ) => menu.setAttribute( 'open', '' );
const marked = ( where, name ) => header( where ).classList.contains( name );
const help = ( where ) => where.document.querySelector( '[data-wpcpm-handbook-open]' );
const text = ( where ) => where.document.querySelector( 'main p' );
const pageLink = ( where ) => where.document.querySelector( 'main a[href]' );
const focused = ( where, element ) => where.document.activeElement === element;
const assistantOpen = ( where ) => where.document.documentElement.classList.contains( 'wpcpm-hb-open' );
const press = ( element ) => element.dispatchEvent( makeEvent( 'pointerdown' ) );

/* ---- the account and the language ------------------------------------------------- */

scenario( 'a press outside closes the open account menu, as a touch alone or a click, and moves no focus; a press on a link in it does not', [ [ false, true ], false, true ], () => {
	const where = open( 'admin' );
	const menu = account( where );
	const summary = menu.querySelector( 'summary' );
	const answers = [];

	summary.focus();
	unfold( menu );
	press( text( where ) );
	answers.push( [ isOpen( menu ), focused( where, summary ) ] );
	unfold( menu );
	text( where ).click();
	answers.push( isOpen( menu ) );
	unfold( menu );
	press( menu.querySelector( '.wpc-viewer__logout' ) );
	answers.push( isOpen( menu ) );

	return answers;
} );

scenario( 'pressing the language closes the account, and the other way round', [ [ false, true ], [ true, false ] ], () => {
	const where = open( 'admin' );
	const answers = [];

	unfold( account( where ) );
	press( language( where ).querySelector( 'summary' ) );
	unfold( language( where ) );
	answers.push( [ isOpen( account( where ) ), isOpen( language( where ) ) ] );
	press( account( where ).querySelector( 'summary' ) );
	unfold( account( where ) );
	answers.push( [ isOpen( account( where ) ), isOpen( language( where ) ) ] );

	return answers;
} );

scenario( 'Escape closes the open one and puts the focus on what opened it; with both closed it moves no focus', [ [ false, true ], true ], () => {
	const where = open( 'admin' );
	const menu = account( where );

	unfold( menu );
	menu.querySelector( '.wpc-viewer__logout' ).focus();
	pressKey( where, 'Escape' );

	const closed = [ isOpen( menu ), focused( where, menu.querySelector( 'summary' ) ) ];

	pageLink( where ).focus();
	pressKey( where, 'Escape' );

	return [ closed, focused( where, pageLink( where ) ) ];
} );

scenario( 'the focus moving to the page closes it; moving inside it, or to nothing, leaves it open', [ true, true, false ], () => {
	const where = open( 'admin' );
	const menu = account( where );
	const states = [];

	unfold( menu );
	menu.querySelector( '.wpc-viewer__link' ).focus();
	states.push( isOpen( menu ) );
	menu.querySelector( '.wpc-viewer__link' ).blur();
	states.push( isOpen( menu ) );
	pageLink( where ).focus();
	states.push( isOpen( menu ) );

	return states;
} );

scenario( 'Need help? in the account menu opens the assistant, the menu stays open behind it, and the focus comes back to Need help? when the assistant closes', [ true, true, true ], () => {
	const where = open( 'admin' );
	const menu = account( where );

	unfold( menu );
	tap( help( where ) );

	const opened = assistantOpen( where );

	where.closeAssistant();

	return [ opened, isOpen( menu ), focused( where, help( where ) ) ];
} );

scenario( 'a visitor\'s header, which has no account, is left alone: nothing throws, and the language closes the same', false, () => {
	const where = open( 'guest' );

	unfold( language( where ) );
	text( where ).click();

	return isOpen( language( where ) );
} );

const involve = ( where ) => where.document.querySelector( '.wpc-involve__toggle' );
const involvePanel = ( where ) => where.document.getElementById( involve( where ).getAttribute( 'aria-controls' ) );
const involved = ( where ) => involve( where ).getAttribute( 'aria-expanded' );
const involveRows = ( where ) => involvePanel( where ).querySelectorAll( 'a[href]' );

/**
 * Open the visitor's page and check the menu is there, closed, naming its panel.
 *
 * @return {Object} The page.
 */
function openVisitor() {
	const where = open( 'visitor' );

	holds( !! involve( where ), 'the visitor\'s page has no Get involved button' );
	holds( !! involvePanel( where ), 'the button names no panel on the page' );
	holds( 'false' === involved( where ), 'the menu is not closed as the page opens' );

	return where;
}

// The review of 935f4b5 (M2): the server prints a plain button, and the script makes it a disclosure.
scenario( 'Get involved: the script gives the plain button its disclosure state, collapsed, and names the panel, the item\'s own, by its ID', [ 'false', true, true ], () => {
	const where = openVisitor();
	const button = involve( where );
	const panel = where.document.querySelector( '.wpc-involve__panel' );

	return [ button.getAttribute( 'aria-expanded' ), !! panel.id && panel.id === button.getAttribute( 'aria-controls' ), panel === involvePanel( where ) ];
} );

scenario( 'Get involved: the button opens its panel and closes it again, aria-expanded saying so, the focus staying on the button; a full press does the same, once each', [ [ 'true', true ], [ 'false', true ], [ 'true', 'false' ] ], () => {
	const where = openVisitor();
	const button = involve( where );
	const states = [];

	tap( button );
	states.push( [ involved( where ), focused( where, button ) ] );
	tap( button );
	states.push( [ involved( where ), focused( where, button ) ] );

	const pressed = [];

	fullPress( button );
	pressed.push( involved( where ) );
	fullPress( button );
	pressed.push( involved( where ) );
	states.push( pressed );

	return states;
} );

scenario( 'Get involved: Escape closes the open panel from the button or from any row and puts the focus on the button; with the panel closed Escape changes nothing and moves no focus', [ [ [ 'false', true ], [ 'false', true ], [ 'false', true ] ], [ 'false', true ] ], () => {
	const where = openVisitor();
	const button = involve( where );
	const answers = [ button ].concat( involveRows( where ).slice( 0, 2 ) ).map( ( element ) => {
		tap( button );
		element.focus();
		pressKey( where, 'Escape' );

		return [ involved( where ), focused( where, button ) ];
	} );

	pageLink( where ).focus();
	pressKey( where, 'Escape' );

	return [ answers, [ involved( where ), focused( where, pageLink( where ) ) ] ];
} );

scenario( 'Get involved: a click or a touch outside closes the panel and moves no focus; a press inside the panel, on its own padding, or on the button\'s own pointerdown, does not', [ 'false', 'false', 'true', 'true' ], () => {
	const where = openVisitor();
	const button = involve( where );
	const states = [];

	tap( button );
	text( where ).click();
	states.push( involved( where ) );

	tap( button );
	press( text( where ) );
	states.push( involved( where ) );

	tap( button );
	press( involvePanel( where ) );
	involvePanel( where ).click();
	states.push( involved( where ) );
	press( button );
	states.push( involved( where ) );

	return states;
} );

scenario( 'Get involved: a press outside still closes it when the page\'s content stops the pointerdown or the click, since the menu listens in the capture phase', [ 'false', 'false' ], () => [
	( where ) => press( text( where ) ),
	( where ) => text( where ).click(),
].map( ( pressOutside ) => {
	const where = openVisitor();

	[ 'pointerdown', 'click' ].forEach( ( type ) => where.document.querySelector( 'main' ).addEventListener( type, ( event ) => event.stopPropagation() ) );
	tap( involve( where ) );
	pressOutside( where );

	return involved( where );
} ) );

scenario( 'Get involved: the focus leaving the panel and the button for the page closes it; moving between the button and the rows, or to nothing (a press Safari does not focus), leaves it open', [ 'false', 'true', 'true' ], () => {
	const where = openVisitor();
	const button = involve( where );
	const [ first, second ] = involveRows( where );
	const states = [];

	tap( button );
	first.focus();
	pageLink( where ).focus();
	states.push( involved( where ) );

	tap( button );
	first.focus();
	second.focus();
	button.focus();
	states.push( involved( where ) );

	first.focus();
	first.blur();
	holds( null === where.document.activeElement, 'something kept the focus after blur()' );
	states.push( involved( where ) );

	return states;
} );

scenario( 'Get involved: a row followed closes the panel, its default prevented or not; one followed with Ctrl, Cmd, Shift or Alt held opens elsewhere and leaves it open', [ [ 'false', 'false' ], [ 'true', 'true', 'true', 'true' ] ], () => {
	const where = openVisitor();
	const button = involve( where );
	const [ first, second ] = involveRows( where );
	const followed = [];
	const elsewhere = [];

	tap( button );
	tap( first );
	followed.push( involved( where ) );

	second.addEventListener( 'click', ( event ) => event.preventDefault() );
	tap( button );
	tap( second );
	followed.push( involved( where ) );

	tap( button );
	[ 'ctrlKey', 'metaKey', 'shiftKey', 'altKey' ].forEach( ( key ) => {
		first.click( { [ key ]: true } );
		elsewhere.push( involved( where ) );
	} );

	return [ followed, elsewhere ];
} );

// The phone's list, at the top of the open menu, is links under a heading: the script gives it no button and
// no behavior, and a row there is a plain link.
scenario( 'Get involved: the phone\'s list holds the same rows as links under its heading, with nothing for the script to open', [ 'Get involved', 2, 0 ], () => {
	const list = openVisitor().document.querySelector( '.wpc-involve-list' );

	holds( !! list, 'the visitor\'s page has no list' );

	return [ list.querySelector( '.wpc-involve-list__title' ).textContent.trim(), list.querySelectorAll( 'a[href]' ).length, list.querySelectorAll( 'button' ).length ];
} );

/* ---- the height script ----------------------------------------------------------- */

scenario( 'the bar is marked stacked while the group holding the links sits below the brand in the row, and never while the group is out of the row', [ true, false ], () => {
	const where = open( 'admin', ( page ) => {
		page.document.querySelector( '.wpc-brand' ).box = { top: 10, bottom: 54 };
		page.document.querySelector( '.wpc-nav__center' ).box = { top: 64, bottom: 300 };
	} );
	const seen = [ marked( where, 'wpc-header--stacked' ) ];

	where.document.querySelector( '.wpc-nav__center' ).position = 'absolute';
	where.resize();
	seen.push( marked( where, 'wpc-header--stacked' ) );

	return seen;
} );

scenario( 'the header\'s height is written on the root as before, rounded up', '65px', () => {
	const where = open( 'admin', ( page ) => {
		page.document.querySelector( '.wpc-header-part' ).box = { top: 0, bottom: 64.2 };
	} );

	return where.document.documentElement.style.getPropertyValue( '--wpc-header-live' );
} );

scenario( 'opening the phone menu writes where it starts, the header\'s lower edge rounded up, so its list ends inside the window; a closed menu writes nothing, and the header or the window changing, or the page moving, while it is open writes it again', [ '', '167px', '191px', '58px', '125px', '125px' ], () => {
	const where = open( 'admin', ( page ) => {
		page.document.querySelector( '.wpc-header' ).box = { top: 90, bottom: 166.4 };
	} );
	const menu = where.document.querySelector( '.wp-block-navigation__responsive-container' );
	const top = () => where.document.documentElement.style.getPropertyValue( '--wpc-menu-top' ) || '';
	const move = ( bottom ) => {
		where.document.querySelector( '.wpc-header' ).box = { top: 0, bottom };
	};
	const seen = [];

	where.resize();
	seen.push( top() );
	menu.classList.add( 'is-menu-open' );

	return settled().then( () => {
		seen.push( top() );
		move( 190.2 );
		where.resize();
		seen.push( top() );
		move( 58 );
		where.window.resizeTo( 393 );
		seen.push( top() );
		move( 124.5 );
		( where.window.listeners.scroll || [] ).forEach( ( listener ) => listener( makeEvent( 'scroll' ) ) );
		seen.push( top() );
		menu.classList.remove( 'is-menu-open' );

		return settled();
	} ).then( () => {
		move( 300 );
		where.resize();
		seen.push( top() );

		return seen;
	} );
} );

( async () => {
	let failed = 0;

	for ( const one of scenarios ) {
		let got;

		try {
			got = await one.build();
		} catch ( error ) {
			got = 'threw: ' + error.message;
		}

		const ok = JSON.stringify( got ) === JSON.stringify( one.want );

		failed += ok ? 0 : 1;
		console.log( ( ok ? 'ok   ' : 'FAIL ' ) + one.name );

		if ( ! ok ) {
			console.log( '       exp: ' + JSON.stringify( one.want ) + '  got: ' + JSON.stringify( got ) );
		}
	}

	console.log( scenarios.length + ' scenarios, ' + failed + ' differ' );
	process.exit( failed ? 1 : 0 );
} )();
