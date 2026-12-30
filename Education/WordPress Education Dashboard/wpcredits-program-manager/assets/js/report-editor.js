/**
 * The page a semester report is written on: Write, of the Institution Dashboard's Semester reports view (1.123.145).
 *
 * Two things, both on the form that holds the typing (`data-wpcpm-leave`, whose value is the question):
 *
 * 1. Leaving with something that is not saved asks first. A link, and any other form of the page (Ask the students, Check
 *    the students' answers again, Put this version back), ask in the page's own words; a closed tab, a typed address and
 *    Back ask in the browser's. Save the report and Approve this report carry the typing with them, so they ask nothing.
 * 2. The closed line of a section follows its box: its first words, or what the report holds there without any, and whether
 *    it is left out.
 *
 * Unsaved is a box or a checkbox that is not as the page was drawn, or typing the question page handed back
 * (`data-wpcpm-unsaved-now`). With JavaScript off the form works as it did: nothing asks, and a closed line says what was
 * there when the page was drawn.
 */
( function () {
	'use strict';

	// Letters of a closed line; WPCPM_Semester_Report_Screen::FIRST_WORDS has the same number.
	var FIRST_WORDS = 80;

	var form = document.querySelector( 'form[data-wpcpm-leave]' );
	var leaving = false;

	if ( ! form ) {
		return;
	}

	function unsaved() {
		return '1' === form.getAttribute( 'data-wpcpm-unsaved-now' ) || Array.prototype.some.call( form.elements, function ( control ) {
			if ( 'checkbox' === control.type ) {
				return control.checked !== control.defaultChecked;
			}

			return 'textarea' === control.type && control.value !== control.defaultValue;
		} );
	}

	/** Whether the page may be left: nothing is lost by it, or the reader says so. */
	function may() {
		return leaving || ! unsaved() || window.confirm( form.getAttribute( 'data-wpcpm-leave' ) );
	}

	/** Cut as WPCPM_Semester_Report_Screen::first_words() cuts: between two words, never inside a letter, no stop before the mark. */
	function firstWords( text ) {
		var letters = Array.from( text.replace( /\s+/g, ' ' ).trim() );
		var space;

		if ( letters.length <= FIRST_WORDS ) {
			return letters.join( '' );
		}

		space = letters.slice( 0, FIRST_WORDS + 1 ).lastIndexOf( ' ' );

		return letters.slice( 0, space > 0 ? space : FIRST_WORDS ).join( '' ).replace( /[.,:;]+$/, '' ) + '…';
	}

	/** What a section with no words of its own will hold: `nothing`, or for the feedback a quote that is ticked, in a fold beside it. */
	function without( fold ) {
		var quoted = fold.getAttribute( 'data-wpcpm-quoted' );

		return quoted && Array.prototype.some.call( form.elements, function ( control ) {
			return control.checked && 0 === ( control.name || '' ).indexOf( 'quote_include_' );
		} ) ? quoted : fold.getAttribute( 'data-wpcpm-nothing' );
	}

	function lines() {
		Array.prototype.forEach.call( form.querySelectorAll( 'details[data-wpcpm-nothing]' ), function ( fold ) {
			var box = fold.querySelector( 'textarea' );
			var second = fold.querySelector( '.wpcpm-ui-fold__second' );
			var out = fold.querySelector( 'input[type="checkbox"]' );
			var tag = fold.querySelector( '.wpcpm-report-left-out' );

			if ( box && second ) {
				second.textContent = firstWords( box.value ) || without( fold );
			}

			if ( out && tag ) {
				tag.hidden = ! out.checked;
			}
		} );
	}

	window.addEventListener( 'input', function ( event ) {
		if ( event.target.form === form ) {
			leaving = false;
			lines();
		}
	} );

	// Capture, on the window: before forms.js locks the pressed form, so a No leaves its button ready.
	window.addEventListener( 'submit', function ( event ) {
		if ( event.target === form || may() ) {
			return;
		}

		event.preventDefault();

		// The Viewing as switcher sends its form on a pick, so it names the other school by now: back to this page's own,
		// which its field reads from its select when it is left (switcher.js).
		event.target.reset();
		Array.prototype.forEach.call( event.target.querySelectorAll( '[role="combobox"]' ), function ( field ) {
			field.dispatchEvent( new Event( 'blur' ) );
		} );
	}, true );

	// And once every other listener has had its say (Approve asks a question of its own): the form goes.
	window.addEventListener( 'submit', function ( event ) {
		if ( ! event.defaultPrevented ) {
			leaving = true;
		}
	} );

	window.addEventListener( 'click', function ( event ) {
		var link = event.target.closest ? event.target.closest( 'a[href]' ) : null;

		if ( ! link || event.defaultPrevented || event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ) {
			return;
		}

		// A new tab, a file, a mail and a part of this page leave the typing where it is.
		if ( ( link.target && '_self' !== link.target ) || link.hasAttribute( 'download' ) || ! /^https?:/.test( link.href ) ) {
			return;
		}

		if ( -1 !== link.href.indexOf( '#' ) && link.href.split( '#' )[ 0 ] === window.location.href.split( '#' )[ 0 ] ) {
			return;
		}

		if ( may() ) {
			leaving = true;
		} else {
			event.preventDefault();
		}
	} );

	window.addEventListener( 'beforeunload', function ( event ) {
		if ( leaving || ! unsaved() ) {
			return;
		}

		event.preventDefault();
		event.returnValue = '';
	} );

	// Back to this page as it was left, from the browser's memory: what is unsaved is still unsaved.
	window.addEventListener( 'pageshow', function () {
		leaving = false;
		lines();
	} );

	lines();
}() );
