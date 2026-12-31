'use strict';
/*
 * The forms of the Emails pages, pressed with assets/js/forms.js running, on the DOM stand-in of forms-harness/run.js.
 *
 *   node bin/js/emails-forms.js <path to forms.js> < forms.json
 *
 * bin/test-email-page-view.php hands it the forms as the pages drew them: name => { attrs, controls: [ { tag, attrs,
 * label } ] }. Each is pressed as a person would, twice, once with every question answered No and once with Yes. Prints
 * one JSON object: name => { no, yes }, each with the questions asked, whether each press was posted, what the button
 * reads afterwards, and the names of the boxes that would no longer be posted.
 */
const path = require( 'path' );
const { mk, load, flush, dispatch, reset } = require( './forms-harness/run.js' );

const FORMS = path.resolve( process.argv[ 2 ] );
const drawn = JSON.parse( require( 'fs' ).readFileSync( 0, 'utf8' ) );

function press( { attrs, controls }, answer ) {
	reset();

	const form = mk( 'form', attrs );
	const made = controls.map( ( control ) => {
		const el = mk( control.tag, control.attrs );

		el.textContent = control.label;
		form.add( el );

		return el;
	} );
	const button = made.find( ( el ) => 'BUTTON' === el.tagName );
	const { log, state } = load( FORMS );

	state.answer = answer;

	const posted = [ 1, 2 ].map( () => {
		dispatch( button, 'mousedown' );
		const event = dispatch( form, 'submit', { submitter: button } );
		flush( log );

		return ! event.defaultPrevented;
	} );

	return {
		asked: log.confirms,
		posted,
		reads: button.textContent,
		lost: made.filter( ( el ) => 'BUTTON' !== el.tagName && ( el.disabled || null !== el.getAttribute( 'disabled' ) ) ).map( ( el ) => el.getAttribute( 'name' ) ),
	};
}

const out = {};

Object.keys( drawn ).forEach( ( name ) => {
	out[ name ] = { no: press( drawn[ name ], false ), yes: press( drawn[ name ], true ) };
} );

console.log( JSON.stringify( out ) );
