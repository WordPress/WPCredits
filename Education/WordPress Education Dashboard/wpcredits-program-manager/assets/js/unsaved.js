/**
 * Asks before typing that is not saved is left behind: the report and the feedback forms of the Student Report Card.
 *
 * The two are pages of their own, a tab each, so a press on the other tab loads a page and what was typed would be gone.
 * A form carries its question in `data-wpcpm-leave`. A link of the page, and any other form of it (another feedback form,
 * Remove beside a screenshot, the menu's Log out), ask in the page's own words; a closed tab, a typed address and Back ask
 * in the browser's. The form that is sent carries its own typing with it, so it asks for the others alone.
 *
 * Unsaved is a field that is not as the page was drawn, or a form drawn from typing a refused save handed back
 * (`data-wpcpm-unsaved-now`). With JavaScript off the forms work as they did, and nothing asks.
 */
( function () {
	'use strict';

	var forms = Array.prototype.slice.call( document.querySelectorAll( 'form[data-wpcpm-leave]' ) );
	var leaving = false;

	if ( ! forms.length ) {
		return;
	}

	/** Whether a select stands on another option than the one it was drawn with: the marked one, or the first without one. */
	function moved( select ) {
		var options = Array.prototype.slice.call( select.options );
		var drawn = options.filter( function ( option ) {
			return option.defaultSelected;
		} )[ 0 ] || options[ 0 ];

		return !! drawn && ! drawn.selected;
	}

	/** Whether a field of a form is not as the page was drawn. A file is never drawn, so a chosen one is a change. */
	function changed( control ) {
		var probe;

		switch ( control.type ) {
			case 'hidden':
			case 'submit':
			case 'button':
			case 'fieldset':
				return false;
			case 'checkbox':
			case 'radio':
				return control.checked !== control.defaultChecked;
			case 'file':
				return !! control.files && control.files.length > 0;
			case 'select-one':
				return moved( control );
			case 'textarea':
				return control.value !== control.defaultValue;
		}

		// A browser tidies what a box holds, an address's outer spaces say, so the drawn value is read through a like box.
		probe = document.createElement( 'input' );
		probe.type = control.type;
		probe.value = control.defaultValue;

		return control.value !== probe.value;
	}

	/**
	 * The first form with something unsaved, but one.
	 *
	 * @param {HTMLFormElement|null} but The form that is being sent.
	 * @return {HTMLFormElement|undefined} That form.
	 */
	function unsaved( but ) {
		return forms.filter( function ( form ) {
			return form !== but && ( '1' === form.getAttribute( 'data-wpcpm-unsaved-now' ) || Array.prototype.some.call( form.elements, changed ) );
		} )[ 0 ];
	}

	/** Whether the page may be left: nothing is lost by it, or the reader says so. */
	function may( but ) {
		var form = leaving ? null : unsaved( but );

		return ! form || window.confirm( form.getAttribute( 'data-wpcpm-leave' ) );
	}

	// Typing after a press that did not leave, a download say, is asked about again.
	window.addEventListener( 'input', function () {
		leaving = false;
	} );

	// Capture, on the window: before forms.js locks the pressed form, so a No leaves its button ready.
	window.addEventListener( 'submit', function ( event ) {
		if ( may( event.target ) ) {
			return;
		}

		event.preventDefault();

		// The Viewing as switcher sends its form on a pick, so it names another student by now: back to this page's own,
		// which its field reads from its select when it is left (switcher.js). A form with typing in it is left as it is.
		if ( -1 === forms.indexOf( event.target ) ) {
			event.target.reset();
			Array.prototype.forEach.call( event.target.querySelectorAll( '[role="combobox"]' ), function ( field ) {
				field.dispatchEvent( new Event( 'blur' ) );
			} );
		}
	}, true );

	// And once every other listener has had its say (Remove asks a question of its own): the form goes.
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

		if ( may( null ) ) {
			leaving = true;
		} else {
			event.preventDefault();
		}
	} );

	window.addEventListener( 'beforeunload', function ( event ) {
		if ( leaving || ! unsaved( null ) ) {
			return;
		}

		event.preventDefault();
		event.returnValue = '';
	} );

	// Back to this page as it was left, from the browser's memory: what is unsaved is still unsaved.
	window.addEventListener( 'pageshow', function () {
		leaving = false;
	} );
}() );
