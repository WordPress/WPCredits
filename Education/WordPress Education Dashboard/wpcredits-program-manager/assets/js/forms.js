/**
 * Submit guard - every form marked `data-wpcpm-once` is posted once, and says it is working.
 *
 * Pressing a time slot on the booking calendar looked like nothing had happened until the
 * page reloaded, so students pressed again - and a second press can hit the booking lock
 * and be told "another booking was going through" when their own first press is what was
 * going through. Every form the dashboards post has the same shape of problem, which is
 * why the opt-in is an attribute on the form rather than a list of forms in here.
 *
 * Its own file, rather than the tail of calendar.js where it started: the calendar's two
 * pages were the only ones with a form worth guarding, so the guard rode along with the
 * calendar script and reached the other dashboard forms because they share those pages.
 * The Institutions screens have forms and no calendar, and loading a calendar for a guard
 * that has nothing to do with it would have been the price of keeping them together. The
 * calendar script now declares this one as a dependency, so every page that had the guard
 * still has it, loaded first.
 *
 * Nothing here is a control. With JavaScript off every form posts exactly as before, only
 * without the "working" state. The markup it reads:
 *
 * - `data-wpcpm-once` on the form opts it in, and is read for any form on the page when that form is
 *   submitted, including one inserted after the page loaded;
 * - `data-wpcpm-busy` is the label the pressed control shows while the request is in flight;
 * - `data-wpcpm-status`, optional, is a sentence for the form's `[data-wpcpm-busy-status]`
 *   live region, for a screen reader that cannot see the button change;
 * - `data-wpcpm-select` on an element selects its text on click (a claimed sponsor code);
 * - `data-wpcpm-shows-for="codes|shared"` on an element shows it while the form's checked
 *   `wpcpm_kind` radio has that value (the offer forms on the Sponsor Dashboard);
 * - `data-wpcpm-needs="<name>"` on a control makes it required, and open, only while the form's
 *   one control of that name holds a value (the count of a repeat rule on the planning form);
 *   a name shared by radios is not a control and is left alone;
 * - `data-wpcpm-tracks` on a form is JSON (the student registration form): `all`, every track as
 *   `[status, name]`, `only`, the statuses of those drawn for no institution but the ones that list
 *   them, and `own`, institution record ID to a list of statuses, for the institutions whose students
 *   choose among others than the rest. `data-wpcpm-tracks-for="<name>"` on the question's wrapper names
 *   the institution select it follows. While the select holds an ID in `own` the radios are that
 *   institution's tracks and Not sure yet, otherwise every track not in `only` and Not sure yet; a pick
 *   still among them is kept. `data-wpcpm-tracks-name` is the radios' name, `data-wpcpm-tracks-not-sure`
 *   the words of the Not sure yet choice and `data-wpcpm-tracks-choices` the element the radios are
 *   drawn in. The institution combo sets its select and sends no `change`, so the select is read again
 *   after a click, a key or a blur in the form as well as on `change`;
 * - `data-wpcpm-ticks` on a fold holding a long list of boxes is what its line says while none is ticked;
 *   otherwise the line, `data-wpcpm-ticks-words` in it, names the ticked ones, "English, Polish". The server
 *   prints it so, and it is written again at each tick, and when the browser brings a page back with its ticks;
 * - `data-wpcpm-another` on a box of such a fold is Another language, and `data-wpcpm-another-name` in the same fold
 *   wraps the field that names it. The field shows while the box is ticked and is not sent while it is not, and the
 *   line names what is typed in it in place of the box's words. With no script the field is always there;
 * - `data-wpcpm-confirm` on a form or on a submit control is a question asked with
 *   `window.confirm()` before the form posts, and a No posts nothing. A yes adds the hidden field
 *   `wpcpm_confirmed` to the form, so a handler guarded by `WPCPM_Request::ask_first()` does not ask
 *   again on a page of its own (Scan release 2). It is read for any form on the page when that form
 *   is submitted, including one inserted after the page loaded;
 * - `.wpcpm-errors`, a refused form's error summary, or else `data-wpcpm-card-message`, the outcome
 *   a card's handler left in its card, takes the focus when the page loads (1.123.58).
 */
( function () {
	'use strict';

	/*
	 * The field a yes adds to its form: `WPCPM_Request::CONFIRMED`, the one name the server reads
	 * (bin/test-confirm.php pins the two together).
	 */
	var CONFIRMED_FIELD = 'wpcpm_confirmed';

	function ready( fn ) {
		if ( 'loading' !== document.readyState ) {
			fn();
			return;
		}

		document.addEventListener( 'DOMContentLoaded', fn );
	}

	/**
	 * Whether a control submits its form when pressed: a button that is not `type="button"` or
	 * `type="reset"`, or an input of type submit or image.
	 *
	 * The tracker below records these and nothing else. A text field clicked before Enter, or a
	 * "show details" button that opens a panel, is not the control a submit comes from: taking it for
	 * one would put the guard's busy label and `disabled` on a text field, and leave the confirm
	 * reader with no question to ask.
	 *
	 * @param {Element|null} control The element to test.
	 * @return {boolean} Whether it is a submit control.
	 */
	function isSubmitControl( control ) {
		if ( ! control ) {
			return false;
		}

		if ( 'BUTTON' === control.tagName ) {
			return 'button' !== control.type && 'reset' !== control.type;
		}

		return 'INPUT' === control.tagName && ( 'submit' === control.type || 'image' === control.type );
	}

	/**
	 * The last submit control pressed in each form, for browsers without `event.submitter`.
	 *
	 * Keyed by the form, in a map rather than a property on the form: a form control named like the
	 * property would shadow it, since the HTML spec exposes named controls as properties of their form.
	 */
	var pressedIn = new WeakMap();

	/**
	 * @param {HTMLFormElement} form The form to ask about.
	 * @return {HTMLElement|null} The last submit control pressed in it, or null.
	 */
	function lastPressed( form ) {
		return pressedIn.get( form ) || null;
	}

	/**
	 * Track the last submit control pressed, in every form on the page.
	 *
	 * Two listeners on the document, in the capture phase, rather than two on each form: they cover a
	 * form inserted after the page loaded, and a handler further down that stops the event cannot hide
	 * a press from them. The control is filed under the form it belongs to, which `form="<id>"` can
	 * place outside the form it sits in. The guard and the confirm reader both read it.
	 *
	 * `mousedown` rather than `click`, because `click` on a submit button and the form's `submit`
	 * event race in some browsers.
	 */
	function watchPressed() {
		document.addEventListener( 'mousedown', function ( event ) {
			var target = event.target;

			while ( target ) {
				if ( isSubmitControl( target ) ) {
					if ( target.form ) {
						pressedIn.set( target.form, target );
					}

					return;
				}

				target = target.parentNode;
			}
		}, true );

		document.addEventListener( 'keydown', function ( event ) {
			var target = event.target;

			if ( ( 'Enter' === event.key || ' ' === event.key ) && isSubmitControl( target ) && target.form ) {
				pressedIn.set( target.form, target );
			}
		}, true );
	}

	/**
	 * Stop a form being submitted twice, and say that it is working.
	 *
	 * The trap this has to avoid: the slot buttons carry the value being submitted
	 * (`name="start" value="..."`), and a *disabled* control is not serialized. Disabling the
	 * pressed button inside the submit handler would therefore post the form with no slot
	 * in it - booking would break outright, which is a good deal worse than the confusion
	 * this fixes. So the pressed button is disabled from a `setTimeout`, after the browser
	 * has already built the request; the buttons that were *not* pressed carry nothing and
	 * are safe to disable immediately.
	 *
	 * Changing a button's text is always safe: for `<button name value>` the submitted
	 * value is the `value` attribute, never the label.
	 *
	 * It reads the form off the event, so a form inserted after the page loaded is guarded as the
	 * ones the page was drawn with are, and it stands aside for a form without the mark. It runs
	 * inside the document's one submit listener, after the confirm reader (see watchSubmits()).
	 *
	 * @param {Event} event A submit event, on the document in the capture phase.
	 */
	function guardSubmit( event ) {
		var form = event.target;

		if ( ! form || 'FORM' !== form.tagName || null === form.getAttribute( 'data-wpcpm-once' ) ) {
			return;
		}

		/*
		 * The confirm reader has already run: a Cancel has called preventDefault() and nothing was
		 * submitted. Locking the form "Working" for a press that went nowhere misreports the page,
		 * and the decisions with a confirm are exactly the destructive ones, where a wrong "Working"
		 * is worst. A submit some other listener on the document prevented first is left alone too.
		 */
		if ( event.defaultPrevented ) {
			return;
		}

		if ( form.getAttribute( 'data-wpcpm-sent' ) ) {
			// Already on its way. Swallow the repeat rather than posting twice.
			event.preventDefault();
			return;
		}

		form.setAttribute( 'data-wpcpm-sent', '1' );
		form.setAttribute( 'aria-busy', 'true' );
		form.className += ' is-sending';

		var button = event.submitter || lastPressed( form );
		var busy = form.getAttribute( 'data-wpcpm-busy' );
		var buttons = form.querySelectorAll( 'button, input[type="submit"]' );
		var i;

		for ( i = 0; i < buttons.length; i++ ) {
			if ( buttons[ i ] !== button ) {
				// Not the pressed control, so it contributes nothing to this request.
				buttons[ i ].disabled = true;
			}
		}

		if ( button && busy ) {
			// `innerHTML` because a slot button is two spans - a time and an end time -
			// and restoring a saved `textContent` would bring them back as one run-on
			// string. It is this button's own markup, none of it from input.
			button.setAttribute( 'data-wpcpm-label', button.innerHTML );
			button.textContent = busy;
		}

		var status = form.querySelector( '[data-wpcpm-busy-status]' );

		if ( status ) {
			status.textContent = form.getAttribute( 'data-wpcpm-status' ) || busy || '';
		}

		// After the request has been built. See the note above.
		if ( button ) {
			window.setTimeout( function () {
				button.disabled = true;
			}, 0 );
		}
	}

	/**
	 * Take the busy state off every control in a list.
	 *
	 * Every one of them: the loop's bound is the length of the list and nothing else. A version
	 * that stopped short would leave part of a form disabled after a Back, with nothing on the
	 * page saying why, and no static check would see it.
	 *
	 * @param {NodeList} controls Controls to re-enable and re-label.
	 */
	function releaseControls( controls ) {
		var j;

		for ( j = 0; j < controls.length; j++ ) {
			controls[ j ].disabled = false;

			var label = controls[ j ].getAttribute( 'data-wpcpm-label' );

			if ( null !== label ) {
				controls[ j ].innerHTML = label;
				controls[ j ].removeAttribute( 'data-wpcpm-label' );
			}
		}
	}

	/**
	 * Undo the busy state when a page comes back from the browser's cache.
	 *
	 * Going back to a booking page would otherwise show every slot disabled and one of them
	 * still reading "Booking...", with nothing a student could do about it.
	 *
	 * A control does not have to sit inside the form it submits, which is why the form's own
	 * descendants are not the whole list. The sponsor's "Void unclaimed codes" button is printed
	 * inside the Add-codes form and posts the void form through `form="wpcpm-offer-void-<id>"`,
	 * and that form holds nothing but hidden inputs: asking it for its buttons found none, so
	 * after a Back the button stayed disabled and still read "Voiding" until a full reload (deep
	 * check FFRNT-1). Anything naming the form in a `form` attribute is released with it.
	 */
	function releaseOnRestore() {
		window.addEventListener( 'pageshow', function ( event ) {
			if ( ! event.persisted ) {
				return;
			}

			var forms = document.querySelectorAll( 'form[data-wpcpm-sent]' );
			var i;

			for ( i = 0; i < forms.length; i++ ) {
				var form = forms[ i ];

				form.removeAttribute( 'data-wpcpm-sent' );
				form.removeAttribute( 'aria-busy' );
				form.className = form.className.replace( / ?is-sending/, '' );

				releaseControls( form.querySelectorAll( 'button, input[type="submit"]' ) );

				// A form with no id owns nothing outside itself, and `[form=""]` is a selector
				// worth nobody's time.
				//
				// The id goes straight into a selector, so it is escaped on the way in. Every id
				// this plugin prints is its own integer, but one carrying a quote, a bracket or
				// a space would make `[form="..."]` a selector the browser refuses - and the
				// exception is thrown here, inside the pageshow handler, which ends this loop
				// and leaves every form after it on the page disabled with its button still
				// reading "Sending". CSS.escape where the browser has it; a backslash before the
				// two characters that can close a CSS string where it does not.
				if ( form.id ) {
					var id = window.CSS && CSS.escape ? CSS.escape( form.id ) : form.id.replace( /["\\]/g, '\\$&' );

					releaseControls( document.querySelectorAll( '[form="' + id + '"]' ) );
				}

				var status = form.querySelector( '[data-wpcpm-busy-status]' );

				if ( status ) {
					status.textContent = '';
				}
			}
		} );
	}

	/**
	 * Select everything inside one element. The one routine both listeners below call, so a
	 * click and a key press cannot drift apart.
	 *
	 * @param {Element|null} target The element to select, or null.
	 */
	function selectContents( target ) {
		if ( ! target || ! window.getSelection || ! document.createRange ) {
			return;
		}

		var range = document.createRange();
		var selection = window.getSelection();

		range.selectNodeContents( target );
		selection.removeAllRanges();
		selection.addRange( range );
	}

	/**
	 * A claimed code is a `<button type="button" class="wpcpm-tools__code" data-wpcpm-select>`:
	 * one click, or Enter or Space while it has focus, selects the whole thing, so a person
	 * copies it with the shortcut they already know. No clipboard API, which asks for a
	 * permission on some browsers and silently does nothing on others; a selection works
	 * everywhere and the person sees what they are about to copy.
	 *
	 * It was a `<code data-wpcpm-select tabindex="0">` until 1.99.0 - a tab stop that announced
	 * neither a role nor a name, so a screen reader reached it and could say nothing about it
	 * (deep check FFRNT-6). The hook is still the attribute rather than the element, because
	 * nothing here should care which element the markup chose.
	 */
	function selectOnClick() {
		document.addEventListener( 'click', function ( event ) {
			selectContents( event.target && event.target.closest ? event.target.closest( '[data-wpcpm-select]' ) : null );
		} );

		// A button answers Enter and Space by itself, so on today's markup this listener only
		// gets there first. It stays for the same reason the hook is an attribute: an element
		// that is focusable without being a button - which is what carried this until 1.99.0 -
		// gets no key handling from the browser at all. preventDefault() so Space selects
		// instead of scrolling the page.
		document.addEventListener( 'keydown', function ( event ) {
			if ( 'Enter' !== event.key && ' ' !== event.key ) {
				return;
			}

			var target = event.target && event.target.closest ? event.target.closest( '[data-wpcpm-select]' ) : null;

			if ( ! target ) {
				return;
			}

			selectContents( target );
			event.preventDefault();
		} );
	}

	/**
	 * Show the box that belongs to the kind of offer chosen.
	 *
	 * The offer forms ask for one thing a pool needs (the codes) and one thing a shared offer
	 * needs (the code or link); showing both left sponsors filling in the wrong one. Every
	 * element marked `data-wpcpm-shows-for` inside a form is shown while the form's checked
	 * `wpcpm_kind` radio has that value and hidden otherwise, on load and on every change.
	 *
	 * A convenience, never a control: with JavaScript off both boxes stay visible, a form with
	 * no such radio (the kind is fixed once the pool holds anything) shows everything, and the
	 * handler reads only the box that belongs to the kind posted.
	 */
	function showForKind() {
		var forms = document.querySelectorAll( 'form' );
		var i;

		for ( i = 0; i < forms.length; i++ ) {
			bindShowForKind( forms[ i ] );
		}
	}

	/**
	 * @param {HTMLFormElement} form A form that may carry kind radios and marked boxes.
	 */
	function bindShowForKind( form ) {
		var marked = form.querySelectorAll( '[data-wpcpm-shows-for]' );
		var radios = form.querySelectorAll( 'input[type="radio"][name="wpcpm_kind"]' );
		var i;

		if ( ! marked.length || ! radios.length ) {
			return;
		}

		function apply() {
			var checked = form.querySelector( 'input[type="radio"][name="wpcpm_kind"]:checked' );
			var kind = checked ? checked.value : '';
			var j;

			for ( j = 0; j < marked.length; j++ ) {
				marked[ j ].hidden = '' !== kind && marked[ j ].getAttribute( 'data-wpcpm-shows-for' ) !== kind;
			}
		}

		for ( i = 0; i < radios.length; i++ ) {
			radios[ i ].addEventListener( 'change', apply );
		}

		apply();
	}

	/**
	 * Require a control only while the control it depends on holds a value.
	 *
	 * The planning form's Sessions count means nothing under "Does not repeat" and is the one
	 * thing a repeat rule cannot do without, so it is required, and open, only once a rule is
	 * chosen; before that it is disabled, so a number left in it is neither validated by the
	 * browser nor posted (the owner, 15 September 2026: required bound to a chosen rule).
	 *
	 * A convenience, never a control: with JavaScript off the box is open and optional, and the
	 * handler refuses a rule without a count either way. Applied again on `pageshow`, since a
	 * page restored from the back-forward cache keeps the select's value and the box's state
	 * has to follow it.
	 */
	function requireWith() {
		var marked = document.querySelectorAll( '[data-wpcpm-needs]' );
		var i;

		for ( i = 0; i < marked.length; i++ ) {
			bindRequireWith( marked[ i ] );
		}
	}

	/**
	 * @param {HTMLInputElement} control A control marked `data-wpcpm-needs`.
	 */
	function bindRequireWith( control ) {
		var form = control.form;
		var source = form ? form.elements[ control.getAttribute( 'data-wpcpm-needs' ) ] : null;

		// A name shared by radios answers a list, which has a value but takes no listener; a
		// mark naming one is left open and optional rather than stopping every mark after it.
		if ( ! source || 'undefined' === typeof source.value || 'function' !== typeof source.addEventListener ) {
			return;
		}

		function apply() {
			var needed = '' !== source.value;

			control.required = needed;
			control.disabled = ! needed;
		}

		source.addEventListener( 'change', apply );
		window.addEventListener( 'pageshow', apply );
		apply();
	}

	/**
	 * Take every submit on the page: first ask before a destructive press goes, then guard the form
	 * against a second press.
	 *
	 * Asking: a form marked `data-wpcpm-confirm`, or one holding a submit control marked with it,
	 * posts only once the person has said yes to the question the mark carries. "Cancel the session"
	 * and "Leave the session" carried the mark and nothing read it, so one press canceled a session for
	 * everybody on it (the deep check of 1.109.1, SESSIONS-6). A convenience, never a control: with
	 * JavaScript off the form posts. Guarding: a form marked `data-wpcpm-once` is locked at its first
	 * press and says it is working.
	 *
	 * One listener on the document, in the capture phase, for both, rather than a listener on each
	 * form: it reads the form being submitted off the event, so a form inserted after the page loaded
	 * is asked and guarded like one the page was drawn with, and it runs before any listener on a
	 * form, whichever was added first. The two steps run in the order written below, and the order is
	 * the point. A No has called preventDefault() when the guard looks, and the guard, which stands
	 * aside for a prevented submit, leaves the form as it was rather than showing it working for a
	 * press that went nowhere. And the reader leaves a form the guard has already sent alone, so a
	 * guard that ran first would lock the form and its question would never be asked. A script that
	 * cancels a guarded form's submit of its own accord runs after both and would find the form already
	 * locked, so such a form does not carry the mark.
	 */
	function watchSubmits() {
		document.addEventListener( 'submit', function ( event ) {
			askConfirm( event );
			guardSubmit( event );
		}, true );
	}

	/**
	 * The first control in a form that carries the mark and submits the form. A marked control
	 * inside the form's markup that names another form in its `form` attribute posts that other
	 * form, so it is not this form's control and is skipped.
	 *
	 * @param {HTMLFormElement} form The form to look in.
	 * @return {HTMLElement|null} The control, or null.
	 */
	function firstMarkedSubmit( form ) {
		var marked = form.querySelectorAll( '[data-wpcpm-confirm]' );
		var i;

		for ( i = 0; i < marked.length; i++ ) {
			if ( isSubmitControl( marked[ i ] ) && marked[ i ].form === form ) {
				return marked[ i ];
			}
		}

		return null;
	}

	/**
	 * @param {Event} event A submit event, on the document in the capture phase.
	 */
	function askConfirm( event ) {
		var form = event.target;

		if ( ! form || 'FORM' !== form.tagName ) {
			return;
		}

		/*
		 * A form the guard has already sent is not asked again: a repeat press (Enter in a field while
		 * the request is on its way) is swallowed by the guard, and a question for a press that goes
		 * nowhere only makes the person answer twice. A form answered No is not sent, so it asks on the
		 * next press, and a form the guard does not lock is asked every time.
		 */
		if ( form.getAttribute( 'data-wpcpm-sent' ) ) {
			return;
		}

		/*
		 * The browser's word on what was pressed, else the last submit control pressed in this form,
		 * else the first one marked. That first-marked fallback is also what a press gets when
		 * nothing identifies it and the tracker holds nothing (a requestSubmit() with no argument, or
		 * a click the tracker never saw) in a form of several submit buttons: the form's marked
		 * question is asked rather than none. The offer's state form marks End alone among its
		 * buttons, so an unidentified press of Pause asks the End question, and a No leaves the offer
		 * as it was. That errs toward a question, where the other choice would let a destructive
		 * press post unasked.
		 */
		var control = event.submitter || lastPressed( form ) || firstMarkedSubmit( form );
		var question = control ? control.getAttribute( 'data-wpcpm-confirm' ) : null;

		if ( null === question ) {
			question = form.getAttribute( 'data-wpcpm-confirm' );
		}

		if ( question && ! window.confirm( question ) ) {
			event.preventDefault();
			return;
		}

		if ( question ) {
			markConfirmed( form );
		}
	}

	/**
	 * Leave the mark of a yes on the form, so the server does not ask again (Scan release 2): a hidden
	 * `CONFIRMED_FIELD` of 1, added once. A handler that guards its press with `WPCPM_Request::ask_first()`
	 * goes on when the mark is posted and asks on a page of its own when it is not, which is what a
	 * press with scripts off gets. The mark is a yes, never a permission: the handler's capability and
	 * nonce still decide.
	 *
	 * @param {HTMLFormElement} form The form the yes was for.
	 */
	function markConfirmed( form ) {
		var input;

		if ( form.querySelector( 'input[name="' + CONFIRMED_FIELD + '"]' ) ) {
			return;
		}

		input = document.createElement( 'input' );
		input.setAttribute( 'type', 'hidden' );
		input.setAttribute( 'name', CONFIRMED_FIELD );
		input.setAttribute( 'value', '1' );
		form.appendChild( input );
	}

	/**
	 * Move the focus to what a refused or answered form says, once the page has loaded (1.123.58):
	 * the error summary a refused form opens with (`WPCPM_Form_Errors::summary()`), else the message a
	 * card's handler left inside the card it came back to (`WPCPM_Dashboard_Card::message()`). The
	 * first of either on the page; a page with neither is left as it is. With scripts off, the
	 * summary's `role="alert"` and the message's own role are what a screen reader hears.
	 *
	 * Every closed `details` element around the target is opened first (1.123.58, trial T11): a
	 * dashboard card is one, opened at the anchor by the dashboards' own script, which may run after
	 * this one, and an element inside a closed `details` takes no focus.
	 */
	function focusOutcome() {
		var target = document.querySelector( '.wpcpm-errors' ) || document.querySelector( '[data-wpcpm-card-message]' );
		var node;

		if ( ! target || 'function' !== typeof target.focus ) {
			return;
		}

		for ( node = target.parentNode; node; node = node.parentNode ) {
			if ( 'DETAILS' === node.tagName && ! node.open ) {
				node.open = true;
			}
		}

		target.focus();
	}

	/**
	 * Take the focus again after the browser has followed the address's fragment (Gate B, B1). A handler's way back
	 * names its card's anchor (`#wpcpm-people`), and a browser that follows a fragment runs the focusing steps on its
	 * target: a card's section takes no focus, so the focus falls to the page, after `focusOutcome()` has run on
	 * DOMContentLoaded. So on a page whose address has a fragment the outcome is focused once more when the page has
	 * loaded, in a task of its own after the browser's, and only while the focus is on the page: a reader who has moved
	 * it keeps it. A reader who has scrolled or pressed a key or the page since the first focus is not pulled back either
	 * (Gate B round 2, F5): the second focus is not made. The scroll the browser makes to the fragment is not a reader's,
	 * so the scroll event is not read; a wheel, a touch move, a key and a press are. An address with no fragment needs
	 * none of this.
	 */
	function focusAfterFragment() {
		var hash = window.location && window.location.hash ? String( window.location.hash ) : '';
		var touched = false;
		var kinds = [ 'keydown', 'wheel', 'touchmove', 'pointerdown' ];
		var i;

		function reader() {
			touched = true;
		}

		function again() {
			window.setTimeout( function () {
				var active = document.activeElement;

				for ( i = 0; i < kinds.length; i++ ) {
					document.removeEventListener( kinds[ i ], reader, true );
				}

				if ( ! touched && ( ! active || active === document.body ) ) {
					focusOutcome();
				}
			}, 0 );
		}

		if ( hash.length < 2 ) {
			return;
		}

		for ( i = 0; i < kinds.length; i++ ) {
			document.addEventListener( kinds[ i ], reader, true );
		}

		if ( 'complete' === document.readyState ) {
			again();
			return;
		}

		window.addEventListener( 'load', again );
	}

	/**
	 * Offer the registration form's track question the tracks of the institution picked.
	 *
	 * A convenience, never a control: the server draws the question open with every track, and its check
	 * says when the institution does not offer the one picked, so with no script a student answers it all
	 * the same.
	 */
	function trackQuestion() {
		var forms = document.querySelectorAll( 'form[data-wpcpm-tracks]' );
		var i;

		for ( i = 0; i < forms.length; i++ ) {
			bindTrackQuestion( forms[ i ] );
		}
	}

	/**
	 * @param {HTMLFormElement} form A form carrying `data-wpcpm-tracks`.
	 */
	function bindTrackQuestion( form ) {
		var map;
		var wrap = form.querySelector( '[data-wpcpm-tracks-for]' );
		var source = wrap ? form.elements[ wrap.getAttribute( 'data-wpcpm-tracks-for' ) ] : null;
		var holder = wrap ? wrap.querySelector( '[data-wpcpm-tracks-choices]' ) : null;
		var last = null;

		try {
			map = JSON.parse( form.getAttribute( 'data-wpcpm-tracks' ) );
		} catch ( error ) {
			return;
		}

		if ( ! map || ! map.all || ! map.only || ! map.own || ! holder || ! source || 'undefined' === typeof source.value || 'function' !== typeof source.addEventListener ) {
			return;
		}

		/**
		 * One radio, with its words.
		 *
		 * @param {string}  value   The status, or the Not sure yet key.
		 * @param {string}  text    The words beside the radio.
		 * @param {boolean} checked Whether it is the pick.
		 * @return {HTMLLabelElement}
		 */
		function radio( value, text, checked ) {
			var label = document.createElement( 'label' );
			var input = document.createElement( 'input' );
			var words = document.createElement( 'span' );

			label.className = 'wpcpm-field__check';
			input.setAttribute( 'type', 'radio' );
			input.name = wrap.getAttribute( 'data-wpcpm-tracks-name' );
			input.value = value;
			input.required = true;
			input.checked = checked;
			words.textContent = text;
			label.appendChild( input );
			label.appendChild( words );

			return label;
		}

		/**
		 * The tracks to choose from at the institution picked, then Not sure yet.
		 *
		 * @return {Array} Each `[status, name]`.
		 */
		function wanted() {
			var own = Object.prototype.hasOwnProperty.call( map.own, source.value ) ? map.own[ source.value ] : null;
			var list = map.all.filter( function ( track ) {
				return own ? -1 !== own.indexOf( track[ 0 ] ) : -1 === map.only.indexOf( track[ 0 ] );
			} );

			return list.concat( [ [ 'not-sure', wrap.getAttribute( 'data-wpcpm-tracks-not-sure' ) ] ] );
		}

		function apply() {
			var list = wanted();
			var radios = holder.querySelectorAll( 'input[type="radio"]' );
			var same = radios.length === list.length;
			var kept = '';
			var j;

			last = source.value;

			for ( j = 0; j < radios.length; j++ ) {
				kept = radios[ j ].checked ? radios[ j ].value : kept;
				same = same && radios[ j ].value === list[ j ][ 0 ];
			}

			if ( same ) {
				return;
			}

			while ( holder.firstChild ) {
				holder.removeChild( holder.firstChild );
			}

			for ( j = 0; j < list.length; j++ ) {
				holder.appendChild( radio( list[ j ][ 0 ], list[ j ][ 1 ], list[ j ][ 0 ] === kept ) );
			}
		}

		function check() {
			// Only a change of institution does anything, so a key typed in another box costs a read.
			if ( source.value !== last ) {
				apply();
			}
		}

		function later() {
			window.setTimeout( check, 0 );
		}

		source.addEventListener( 'change', check );

		// The combo sets the select's chosen option itself and fires nothing on it, so what it does
		// fire (a click on a name, Enter, the blur that follows) is watched on the form, and the select
		// is read once that has run.
		form.addEventListener( 'click', later );
		form.addEventListener( 'keydown', later );
		form.addEventListener( 'keyup', later );
		form.addEventListener( 'focusout', later );
		window.addEventListener( 'pageshow', later );
		apply();
	}

	/**
	 * The field that names Another language.
	 *
	 * @param {HTMLElement} fold The fold.
	 * @return {HTMLInputElement|null} The field, or null where the list has none.
	 */
	function anotherField( fold ) {
		var wrap = fold.querySelector( '[data-wpcpm-another-name]' );

		return wrap ? wrap.querySelector( 'input' ) : null;
	}

	/**
	 * Show the field that names Another language while its box is ticked. Hidden, it is not sent: a name nobody sees any
	 * more would count as an answer.
	 *
	 * @param {HTMLElement|null} fold The fold, or null.
	 */
	function showAnother( fold ) {
		var box = fold ? fold.querySelector( '[data-wpcpm-another]' ) : null;
		var field = box ? anotherField( fold ) : null;

		if ( field ) {
			field.closest( '[data-wpcpm-another-name]' ).hidden = ! box.checked;
			field.disabled = ! box.checked;
		}
	}

	/**
	 * Write a fold's line again: the words of its ticked boxes, in the list's order, or its own words for none.
	 *
	 * @param {HTMLElement|null} fold The fold, or null.
	 */
	function sayTicks( fold ) {
		var line = fold ? fold.querySelector( '[data-wpcpm-ticks-words]' ) : null;
		var boxes = line ? fold.querySelectorAll( 'input[type="checkbox"]' ) : [];
		var words = [];
		var i;
		var label;
		var another;

		for ( i = 0; i < boxes.length; i++ ) {
			label = boxes[ i ].checked ? boxes[ i ].closest( 'label' ) : null;

			if ( label ) {
				another = null !== boxes[ i ].getAttribute( 'data-wpcpm-another' ) ? anotherField( fold ) : null;
				words.push( ( another && another.value.trim() ) || label.textContent.trim() );
			}
		}

		if ( line ) {
			line.textContent = words.length ? words.join( ', ' ) : fold.getAttribute( 'data-wpcpm-ticks' );
		}
	}

	/**
	 * Bring a fold up to what is ticked in it: its line, and the field of Another language.
	 *
	 * @param {HTMLElement|null} fold The fold, or null.
	 */
	function readTicks( fold ) {
		showAnother( fold );
		sayTicks( fold );
	}

	function readEveryTick() {
		var folds = document.querySelectorAll( '[data-wpcpm-ticks]' );
		var i;

		for ( i = 0; i < folds.length; i++ ) {
			readTicks( folds[ i ] );
		}
	}

	function nameTicks() {
		function read( event ) {
			readTicks( event.target && event.target.closest ? event.target.closest( '[data-wpcpm-ticks]' ) : null );
		}

		document.addEventListener( 'change', read );
		document.addEventListener( 'input', read );

		// A page the browser brings back, from its cache or with the answers it kept, holds the ticks and not the line.
		window.addEventListener( 'pageshow', readEveryTick );
		readEveryTick();
	}

	ready( function () {
		focusOutcome();
		focusAfterFragment();
		watchPressed();
		watchSubmits();
		releaseOnRestore();
		selectOnClick();
		showForKind();
		requireWith();
		trackQuestion();
		nameTicks();
	} );
}() );
