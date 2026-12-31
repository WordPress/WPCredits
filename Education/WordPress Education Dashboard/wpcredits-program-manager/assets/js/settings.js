/**
 * A page of Settings: a few cards, each a form that saves only itself.
 *
 * So two changed cards need two Saves, and the first Save loads the page again without the other's change. This says on a
 * changed card that it is not saved yet, and asks before a Save, a press of another button of the page that loads it again
 * (Ask, Rebuild the index), or a way off the page, the links to the other pages of Settings among them, that would lose
 * what was changed. With JavaScript off every card saves as before.
 *
 * An old link can name a card by an anchor alone, which the server never sees: when the card is on another page,
 * `data-wpcpm-elsewhere` has its address, and that page is opened.
 *
 * The words come from the page: `data-wpcpm-unsaved` for the card, `data-wpcpm-ask` for the question before a Save and
 * `data-wpcpm-leave` for the one before any other button, whose `%s` is the cards' names. The question is asked on the
 * window, before the submit guard of forms.js on the document, which leaves a submit alone that was stopped before it.
 * Asked by the browser afterward (`beforeunload`), a No would leave the button locked.
 */
( function () {
	'use strict';

	var root = document.querySelector( '[data-wpcpm-settings]' );
	var cards = [];
	var saving = false;

	if ( ! root ) {
		return;
	}

	/** Open the page that has the card the address's anchor names, when this one has it not. */
	function moveOn() {
		var id = '';
		var places = {};

		try {
			id = decodeURIComponent( String( window.location.hash || '' ).slice( 1 ) );
			places = JSON.parse( root.getAttribute( 'data-wpcpm-elsewhere' ) ) || {};
		} catch ( error ) {
			return;
		}

		if ( id && ! document.getElementById( id ) && Object.prototype.hasOwnProperty.call( places, id ) ) {
			window.location.replace( places[ id ] );
		}
	}

	moveOn();
	window.addEventListener( 'hashchange', moveOn );

	/**
	 * What a form would post now.
	 *
	 * @param {HTMLFormElement} form A card's form.
	 * @return {string} Its fields and values, in order.
	 */
	function answers( form ) {
		var out = [];

		new FormData( form ).forEach( function ( value, name ) {
			out.push( name + '=' + value );
		} );

		return out.join( '\n' );
	}

	/**
	 * The cards changed since the page was drawn, but one.
	 *
	 * @param {HTMLFormElement|null} but The form left out.
	 * @return {Object[]} Those cards.
	 */
	function changed( but ) {
		return cards.filter( function ( card ) {
			return card.form !== but && answers( card.form ) !== card.drawn;
		} );
	}

	Array.prototype.forEach.call( root.querySelectorAll( '.wpcpm-settings__card' ), function ( section ) {
		var form = section.querySelector( 'form' );
		var title = section.querySelector( '.wpcpm-ui-fold__title' );

		if ( ! form ) {
			return;
		}

		cards.push( {
			form: form,
			title: title ? title.textContent : '',
			says: section.querySelector( '.wpcpm-settings__unsaved' ),
			drawn: answers( form )
		} );
	} );

	/** Say on each card whether it holds a change that is not saved. */
	function mark() {
		var open = changed( null );

		cards.forEach( function ( card ) {
			var words = -1 === open.indexOf( card ) ? '' : root.getAttribute( 'data-wpcpm-unsaved' );

			if ( card.says && card.says.textContent !== words ) {
				card.says.textContent = words;
			}
		} );
	}

	root.addEventListener( 'input', mark );
	root.addEventListener( 'change', mark );
	// The type-and-pick box sets its field and sends neither.
	root.addEventListener( 'click', function () {
		window.setTimeout( mark, 0 );
	} );
	root.addEventListener( 'keyup', mark );

	window.addEventListener( 'submit', function ( event ) {
		var mine = cards.some( function ( card ) {
			return card.form === event.target;
		} );
		var names;

		if ( ! root.contains( event.target ) ) {
			return;
		}

		names = changed( mine ? event.target : null ).map( function ( card ) {
			return '"' + card.title + '"';
		} );

		if ( names.length && ! window.confirm( root.getAttribute( mine ? 'data-wpcpm-ask' : 'data-wpcpm-leave' ).replace( '%s', function () {
			return names.join( ', ' );
		} ) ) ) {
			event.preventDefault();

			return;
		}

		saving = true;
	}, true );

	window.addEventListener( 'beforeunload', function ( event ) {
		if ( ! saving && changed( null ).length ) {
			event.preventDefault();
			// The older way to ask, which some browsers still need.
			event.returnValue = '';
		}
	} );

	// The Back button can bring the page back as it was left, after a Save.
	window.addEventListener( 'pageshow', function () {
		saving = false;
		mark();
	} );
}() );
