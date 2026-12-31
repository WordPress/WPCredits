'use strict';
/*
 * assets/js/settings.js, run in node: what the Settings page says about a card that was changed and not saved.
 *
 *   php bin/test-settings-view.php
 *
 * which runs:  node bin/js/settings-page.js <path to settings.js>
 *
 * The page is a stand-in: cards with a form, a name and an empty line, a form being a list of named values. Prints
 * `ok   <scenario>` or `FAIL <scenario>`, and exits 1 when any differs.
 */
const fs = require( 'fs' );
const vm = require( 'vm' );

const source = fs.readFileSync( process.argv[ 2 ], 'utf8' );
let differ = 0;

function ck( label, actual, expected ) {
	const same = JSON.stringify( actual ) === JSON.stringify( expected );

	differ += same ? 0 : 1;
	console.log( ( same ? 'ok   ' : 'FAIL ' ) + label );

	if ( ! same ) {
		console.log( '       expected: ' + JSON.stringify( expected ) + '\n       actual:   ' + JSON.stringify( actual ) );
	}
}

/** A page with the script run on it. `answer` is what the person answers to the question. */
function page( answer, withRoot = true, hash = '' ) {
	const heard = { window: {}, root: {} };
	const asked = [];
	const on = ( where ) => ( type, fn ) => ( heard[ where ][ type ] = heard[ where ][ type ] || [] ).push( fn );
	const cards = [ 'Public forms', 'Quiet students', 'Sponsor tiers' ].map( ( title, n ) => {
		const form = { values: [ [ 'days', String( n ) ] ] };
		const says = { textContent: '' };

		return { form, says, querySelector: ( s ) => ( 'form' === s ? form : '.wpcpm-ui-fold__title' === s ? { textContent: title } : says ) };
	} );
	const other = {};
	const words = { 'data-wpcpm-unsaved': 'Not saved.', 'data-wpcpm-ask': 'Lose %s?', 'data-wpcpm-leave': 'Go on without %s?', 'data-wpcpm-elsewhere': '{"wpcpm-areas":"/settings/areas#wpcpm-areas"}' };
	const went = [];
	const root = { querySelectorAll: () => cards, contains: ( node ) => node === other || cards.some( ( card ) => card.form === node ), getAttribute: ( name ) => words[ name ], addEventListener: on( 'root' ) };
	const window = { location: { hash, replace: ( to ) => went.push( to ) }, addEventListener: on( 'window' ), setTimeout: ( fn ) => fn(), confirm: ( text ) => { asked.push( text ); return answer; } };

	vm.runInNewContext( source, {
		window,
		document: { querySelector: () => ( withRoot ? root : null ), getElementById: ( id ) => ( 'wpcpm-settings-quiet-students' === id ? {} : null ) },
		FormData: class { constructor( form ) { this.form = form; } forEach( fn ) { this.form.values.forEach( ( [ name, value ] ) => fn( value, name ) ); } },
	} );

	const fire = ( where, type, event = {} ) => {
		const e = Object.assign( { prevented: false, preventDefault() { this.prevented = true; } }, event );

		( heard[ where ][ type ] || [] ).forEach( ( fn ) => fn( e ) );

		return e;
	};

	return {
		heard,
		asked,
		went,
		says: () => cards.map( ( card ) => card.says.textContent ),
		change: ( n, value ) => { cards[ n ].form.values[ 0 ][ 1 ] = value; fire( 'root', 'input' ); },
		press: ( n ) => fire( 'window', 'submit', { target: 'outside' === n ? {} : 'other' === n ? other : cards[ n ].form } ).prevented,
		leave: () => fire( 'window', 'beforeunload' ).prevented,
		back: () => fire( 'window', 'pageshow' ),
	};
}

let p = page( true );
ck( 'a page nobody changed says nothing, and is left with no question', [ p.says(), p.leave(), p.press( 0 ), p.asked ], [ [ '', '', '' ], false, false, [] ] );

p = page( true );
p.change( 1, '20' );
ck( 'a changed card says it is not saved, and no other does', p.says(), [ '', 'Not saved.', '' ] );
ck( 'leaving the page then asks', p.leave(), true );
p.change( 1, '1' );
ck( 'and once the value is put back, nothing is said or asked', [ p.says(), p.leave() ], [ [ '', '', '' ], false ] );

p = page( true );
p.change( 1, '20' );
ck( 'the changed card saves with no question', [ p.press( 1 ), p.asked, p.leave() ], [ false, [], false ] );

p = page( false );
p.change( 1, '20' );
p.change( 2, '9' );
ck( 'a Save on another card names what it would lose, and a No saves nothing', [ p.press( 0 ), p.asked ], [ true, [ 'Lose "Quiet students", "Sponsor tiers"?' ] ] );
ck( 'and leaving still asks', p.leave(), true );

p = page( true );
p.change( 1, '20' );
ck( 'a Yes saves the one card', [ p.press( 0 ), p.asked.length, p.leave() ], [ false, 1, false ] );
p.back();
ck( 'and the page brought back by the Back button asks again', p.leave(), true );

// Ask and Rebuild the index are forms of the page that save no card. forms.js locks their button on a submit nobody stopped,
// so the question has to come before it: asked by the browser afterward, a No left the button locked.
p = page( false );
p.change( 1, '20' );
ck( 'a press that saves no card asks too, in its own words, and a No stops it before the button is locked', [ p.press( 'other' ), p.asked, p.leave() ], [ true, [ 'Go on without "Quiet students"?' ], true ] );
p = page( true );
p.change( 0, '20' );
p.change( 1, '20' );
ck( 'a Yes goes on, with no second question', [ p.press( 'other' ), p.asked, p.leave() ], [ false, [ 'Go on without "Public forms", "Quiet students"?' ], false ] );
p = page( false );
ck( 'and with nothing changed it asks nothing', [ p.press( 'other' ), p.asked ], [ false, [] ] );

p = page( false );
p.change( 1, '20' );
ck( 'a form outside the page of Settings is left alone', [ p.press( 'outside' ), p.asked ], [ false, [] ] );

p = page( true );
ck( 'a page opened with no anchor stays', p.went, [] );
p = page( true, true, '#wpcpm-areas' );
ck( 'an anchor of a card on another page of Settings opens that page, at the card', p.went, [ '/settings/areas#wpcpm-areas' ] );
p = page( true, true, '#wpcpm-settings-quiet-students' );
ck( 'and any other anchor is left to the browser', p.went, [] );
p = page( true, true, '#%E0%A4%A' );
ck( 'as is one that cannot be read', p.went, [] );

p = page( true, false );
ck( 'a page without the cards hears nothing', p.heard, { window: {}, root: {} } );

process.exit( differ ? 1 : 0 );
