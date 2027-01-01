/**
 * The Track Builder's question list: a question moves the moment its arrow is pressed, and a lesson nobody asks about yet is
 * chosen in the form above it.
 *
 * Each row carries two arrows, a form that posts "move this question up or down" and comes back
 * to the page. Without this file that round trip is the whole feature, and it works. With it the
 * row moves in place the moment an arrow is pressed and the same form is posted in the background
 * to remember the order, so the page never waits on the server to show what the person did.
 * The answer carries the order the server kept, and the page is put in that order.
 *
 * A move stays inside the question's group: the server swaps a question with its neighbor in the
 * same group and nothing else, so the page does the same, and an arrow at the edge of its group
 * is disabled rather than pressed into doing nothing.
 *
 * When the server refuses the move - a nonce that expired while the page sat open, or a track
 * that can no longer be saved - the row goes back where it started, and the page says the move
 * was not kept, with the server's reason when it gave one: in the live region, and in a notice
 * above the list, so that a sighted person is told too. The server answers a refusal as JSON with
 * a status that is not 2xx; an answer that is not the order the server kept, a redirect the fetch
 * followed among them, reads the same way (the deep check of 1.109.1, BUILDER-4: a refusal
 * answered with a redirect left the row moved and said nothing). The reason is set as text, never
 * as markup. A request that gets no answer at all (a dropped connection, a timeout) cannot say
 * whether the move was kept, so it is told as a refusal is: the questions go back to the order
 * last saved and the page says the move could not be sent (1.123.58).
 *
 * The answer to a kept move also carries the track's new revision, which is written into every
 * hidden field of the page that holds it: the person's own move is not a change made elsewhere, so
 * the next Save or move of the same page is not refused as stale. For the same reason quick presses
 * are sent one after another, each with the revision the one before was answered with. Behind a move
 * that was not kept the ones still waiting are not sent: each was chosen on an order the server never
 * had. A move the server refuses because the track was saved elsewhere loads the page anew, which says
 * so, with what was typed in "Add a question": it goes with every move, and the server gives it back.
 */
( function () {
	'use strict';

	/**
	 * "Add a question" beside a lesson chooses the lesson in the form above it and goes to the form's first box, so that what
	 * is typed there already stays. Without this the link opens the page anew with the lesson chosen.
	 */
	document.addEventListener( 'DOMContentLoaded', function () {
		var fold   = document.getElementById( 'wpcpm-questions-lessons' );
		var choice = document.getElementById( 'wpcpm_add_lesson' );
		var first  = document.getElementById( 'wpcpm_add_label' );

		if ( ! fold || ! choice || ! first ) {
			return;
		}

		fold.addEventListener( 'click', function ( event ) {
			var link   = event.target.closest( 'a' );
			var lesson = link && /[?&]wpcpm_lesson=(\d+)/.exec( link.getAttribute( 'href' ) );

			// A press that opens another tab is the browser's.
			if ( ! lesson || event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ) {
				return;
			}

			choice.value = lesson[ 1 ];

			// A lesson the list does not hold leaves it with nothing chosen: the link then does it.
			if ( choice.value !== lesson[ 1 ] ) {
				return;
			}

			event.preventDefault();
			first.focus();
		} );
	} );

	document.addEventListener( 'DOMContentLoaded', function () {
		var forms = Array.prototype.slice.call( document.querySelectorAll( '.wpcpm-question__mover' ) );

		if ( ! forms.length || ! window.fetch || ! window.FormData ) {
			return;
		}

		var list   = document.querySelector( '.wpcpm-questions' );
		var live   = document.createElement( 'p' );
		var sent   = 0;
		var notice = null;

		// The order the server is known to hold, the presses on their way to it, and whether the page is being loaded anew.
		var kept    = columns( rows() );
		var queue   = Promise.resolve();
		var leaving = false;

		// The newest press there was when a move was not kept: it and those before it are not sent any more.
		var stopped = 0;

		live.className = 'screen-reader-text';
		live.setAttribute( 'aria-live', 'polite' );
		list.parentNode.insertBefore( live, list );

		/**
		 * Every question row, in the order the page shows.
		 *
		 * @return {Element[]}
		 */
		function rows() {
			return Array.prototype.slice.call( document.querySelectorAll( '.wpcpm-question' ) );
		}

		/**
		 * The column each row in a list carries, verbatim.
		 *
		 * @param {Element[]} list Rows.
		 * @return {string[]}
		 */
		function columns( list ) {
			return list.map( function ( row ) {
				return row.getAttribute( 'data-wpcpm-column' );
			} );
		}

		/**
		 * The rows of one group, in page order.
		 *
		 * @param {Element} row Any row of the group.
		 * @return {Element[]}
		 */
		function peers( row ) {
			var group = row.getAttribute( 'data-wpcpm-group' );

			return rows().filter( function ( other ) {
				return other.getAttribute( 'data-wpcpm-group' ) === group;
			} );
		}

		/**
		 * The first of a group cannot go up and the last cannot go down.
		 */
		function refresh() {
			rows().forEach( function ( row ) {
				var group = peers( row );
				var i     = group.indexOf( row );
				var up    = row.querySelector( '.wpcpm-question__move--up' );
				var down  = row.querySelector( '.wpcpm-question__move--down' );

				if ( up ) {
					up.disabled = 0 === i;
				}

				if ( down ) {
					down.disabled = i === group.length - 1;
				}
			} );
			headings();
			places();
		}

		/**
		 * The line of the heading that a question carries, which goes where the question goes.
		 *
		 * @param {Node} row The question's row; anything without a row's id has none.
		 * @return {Element|null}
		 */
		function heading( row ) {
			var id = ( row.id || '' ).replace( 'wpcpm-question-', 'wpcpm-heading-' );

			return id && id !== row.id ? document.getElementById( id ) : null;
		}

		/**
		 * Put a question before another one, each with its heading.
		 *
		 * @param {Element} row  The question's row.
		 * @param {Element} next The row it goes before, or anything else of the same parent.
		 */
		function before( row, next ) {
			var line = heading( row );
			var at   = heading( next ) || next;

			if ( line ) {
				at.parentNode.insertBefore( line, at );
			}

			at.parentNode.insertBefore( row, at );
		}

		/**
		 * A subheading starts a row of the student's form where the one before it in the group is another: its line is shown
		 * there, and nowhere else (`WPCPM_Student_Report_Form::proof_runs()`).
		 */
		function headings() {
			var last = Object.create( null );

			rows().forEach( function ( row ) {
				var group = row.getAttribute( 'data-wpcpm-group' );
				var line  = heading( row );
				var words = line ? line.getAttribute( 'data-wpcpm-subgroup' ) || '' : '';

				if ( line ) {
					line.hidden = ! line.getAttribute( 'data-wpcpm-lead' ) && words === last[ group ];
				}

				last[ group ] = words || last[ group ];
			} );
		}

		/**
		 * The last question of the row that a heading starts.
		 *
		 * @param {Element} line The heading's line.
		 * @return {Element|null}
		 */
		function under( line ) {
			var last = null;
			var here = false;

			rows().forEach( function ( row ) {
				var own = heading( row );

				if ( own && ! own.hidden ) {
					here = own === line;
				}

				last = here ? row : last;
			} );

			return last;
		}

		/**
		 * The place after a row's question, as the list of places has it (`WPCPM_Track_Place::after()`).
		 *
		 * @param {Element} row A question's row.
		 * @return {string}
		 */
		function placeAfter( row ) {
			return row.id.replace( 'wpcpm-question-', 'after-' ) + '-' + row.getAttribute( 'data-wpcpm-group' );
		}

		/**
		 * "Add a question here" chooses the place in the form that adds one and goes to its first box, so that what is typed
		 * there stays. Without this the link opens the page anew with the place chosen.
		 */
		list.addEventListener( 'click', function ( event ) {
			var link  = event.target.closest( 'a' );
			var line  = link && link.closest( '.wpcpm-questions__heading' );
			var place = document.getElementById( 'wpcpm_add_place' );
			var drawn = document.getElementById( 'wpcpm_add_place_drawn' );
			var first = document.getElementById( 'wpcpm_add_label' );
			var last  = line && under( line );

			// A press that opens another tab is the browser's.
			if ( ! last || ! place || ! drawn || ! first || event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ) {
				return;
			}

			event.preventDefault();
			place.value = placeAfter( last );
			drawn.value = '';
			first.focus();
		} );

		/**
		 * The list of places in "Add a question" follows the rows, so that it reads as the page does. The end of the group
		 * stays the end while nobody chose another place.
		 */
		function places() {
			var list  = document.getElementById( 'wpcpm_add_place' );
			var drawn = document.getElementById( 'wpcpm_add_place_drawn' );
			var value = list ? list.value : '';
			var left  = drawn && '' !== drawn.value && drawn.value === value;
			var last  = '';

			if ( ! list ) {
				return;
			}

			rows().forEach( function ( row ) {
				var place  = placeAfter( row );
				var option = Array.prototype.filter.call( list.querySelectorAll( 'option' ), function ( one ) {
					return one.value === place;
				} )[ 0 ];

				if ( option ) {
					option.parentNode.appendChild( option );
					last = place;
				}
			} );

			if ( left && last ) {
				value       = last;
				drawn.value = last;
			}

			list.value = value;
		}

		/**
		 * Put the page in the order the server kept, group by group, touching nothing that is
		 * already in place.
		 *
		 * The rows do not share a parent: the list is one table a group, so a row only ever
		 * moves within its own group's body, and the server's order (every group's, as one
		 * list) is filtered to the group at hand. Compared element by element rather than as
		 * a joined string, because a column name can hold a space; and the lookup has no
		 * prototype, so a column named like one of its properties cannot be mistaken for a
		 * row (the Task 6 review). When something really moves - on this page that means the
		 * save was refused - focus goes back where it was, so a keyboard user is not left on a moved row.
		 *
		 * @param {string[]}     order   Column names, in the order the server kept.
		 * @param {Element|null} pressed The arrow the person pressed, when there was one.
		 */
		function arrange( order, pressed ) {
			var current = rows();
			var focused = document.activeElement;
			var groups  = Object.create( null );
			var moved   = false;

			if ( ! current.length ) {
				return;
			}

			if ( pressed && document.contains( pressed ) && mover( focused ) === mover( pressed ) ) {
				focused = pressed;
			}

			current.forEach( function ( row ) {
				var group = row.getAttribute( 'data-wpcpm-group' );

				if ( ! groups[ group ] ) {
					groups[ group ] = [];
				}

				groups[ group ].push( row );
			} );

			Object.keys( groups ).forEach( function ( group ) {
				var list     = groups[ group ];
				var byColumn = Object.create( null );
				var wanted;
				var same;
				var parent;
				var marker;

				list.forEach( function ( row ) {
					byColumn[ row.getAttribute( 'data-wpcpm-column' ) ] = row;
				} );

				wanted = order.filter( function ( column ) {
					return byColumn[ column ];
				} );

				same = wanted.length === list.length && wanted.every( function ( column, i ) {
					return byColumn[ column ] === list[ i ];
				} );

				if ( same ) {
					return;
				}

				parent = list[ 0 ].parentNode;
				marker = document.createComment( 'wpcpm-questions' );
				parent.insertBefore( marker, heading( list[ 0 ] ) || list[ 0 ] );

				wanted.forEach( function ( column ) {
					before( byColumn[ column ], marker );
				} );

				parent.removeChild( marker );
				moved = true;
			} );

			if ( moved ) {
				refresh();
				restore( focused );
			}
		}

		/**
		 * The mover an element sits in, or null.
		 *
		 * @param {Element|null} element Any element.
		 * @return {Element|null}
		 */
		function mover( element ) {
			return element && element.closest ? element.closest( '.wpcpm-question__mover' ) : null;
		}

		/**
		 * Put focus back on the arrow that had it, or its neighbor when it went quiet.
		 *
		 * @param {Element|null} focused The control that had focus.
		 */
		function restore( focused ) {
			var pair;

			if ( ! focused || ! focused.focus || ! document.contains( focused ) ) {
				return;
			}

			if ( focused.disabled ) {
				pair    = mover( focused );
				focused = ( pair && pair.querySelector( 'button:not([disabled])' ) ) || focused;
			}

			focused.focus();
		}

		/**
		 * Say that a move was not kept, and why when the server said: in the live region, and in a
		 * notice above the list, set as text.
		 *
		 * @param {string} words  The page's own sentence, from the form.
		 * @param {string} reason The server's reason, or ''.
		 */
		function refused( words, reason ) {
			var message;

			words = reason ? words + ' ' + reason : words;

			if ( ! notice ) {
				notice           = document.createElement( 'div' );
				message          = document.createElement( 'p' );
				notice.className = 'notice notice-error inline wpcpm-questions__refused';

				// The dashboard's list names the classes of its own message, in place of wp-admin's.
				if ( list.getAttribute( 'data-wpcpm-refusal' ) ) {
					notice.className = list.getAttribute( 'data-wpcpm-refusal' ) + ' wpcpm-questions__refused';
					notice.setAttribute( 'data-wpcpm-said', '' );
				}

				notice.appendChild( message );
				list.parentNode.insertBefore( notice, list );
			}

			message             = notice.firstChild;
			message.textContent = words;
			live.textContent    = words;
		}

		/**
		 * Hand every form of the page the track's new revision, so that a move made on this page is
		 * not taken for a change made elsewhere by the next one.
		 *
		 * @param {*} revision The revision the server answered with.
		 */
		function stamp( revision ) {
			if ( 'string' !== typeof revision ) {
				return;
			}

			Array.prototype.forEach.call( document.querySelectorAll( 'input[name="wpcpm_track_revision"]' ), function ( field ) {
				field.value = revision;
			} );
		}

		/**
		 * Take the last refusal's notice away: a new press is about another move.
		 */
		function forget() {
			if ( notice && notice.parentNode ) {
				notice.parentNode.removeChild( notice );
			}

			notice = null;
		}

		/**
		 * After a move that was not kept: the questions go back to the order last saved, the page says so, and the presses
		 * still waiting are not sent.
		 *
		 * @param {string}  words  The page's own sentence, from the form.
		 * @param {string}  reason The server's reason, or ''.
		 * @param {Element} button The arrow pressed.
		 */
		function stop( words, reason, button ) {
			stopped = sent;
			refused( words, reason );
			arrange( kept, button );
		}

		/**
		 * What "Add a question" holds now, by its boxes' names, without those the mover's own form has. The group it is in goes
		 * under a name of its own, since the mover's names the page.
		 *
		 * @param {Element} form The mover's form.
		 * @return {Array[]} Each a name and a value.
		 */
		function typed( form ) {
			var box   = document.getElementById( 'wpcpm_add_label' ) || document.getElementById( 'wpcpm_label' );
			var adder = box && box.closest( 'form' );
			var own   = new FormData( form );
			var held  = [];

			if ( adder ) {
				new FormData( adder ).forEach( function ( value, name ) {
					if ( 'wpcpm_group' === name ) {
						held.push( [ 'wpcpm_add_group', value ] );
					} else if ( ! own.has( name ) ) {
						held.push( [ name, value ] );
					}
				} );
			}

			return held;
		}

		/**
		 * Send one press, and put the page in the order the server answers with.
		 *
		 * @param {Element} form      The row's form.
		 * @param {Element} button    The arrow pressed.
		 * @param {string}  direction Its value.
		 * @param {number}  ticket    Which press this is: only the newest arranges the page.
		 * @return {Promise}
		 */
		function send( form, button, direction, ticket ) {
			var data = new FormData( form );
			var held = typed( form );

			held.forEach( function ( box ) {
				data.append( box[ 0 ], box[ 1 ] );
			} );
			data.append( button.name, direction );
			data.append( 'wpcpm_async', '1' );

			// The attribute, not `form.action`: the hidden `action` field WordPress admin-post
			// needs shadows that property with the input element itself.
			return fetch( form.getAttribute( 'action' ), {
				method: 'POST',
				body: data,
				credentials: 'same-origin',
				headers: { 'X-Requested-With': 'XMLHttpRequest' }
			} )
				.then( function ( response ) {
					// A redirect the fetch followed is a page, not an answer, and a body that is
					// not JSON is none either: both read as a refusal, with no reason to give.
					if ( response.redirected ) {
						return null;
					}

					return response.json().catch( function () {
						return null;
					} );
				} )
				.then( function ( json ) {
					var order  = json && json.success && json.data && json.data.order;
					var reason = json && ! json.success && json.data && 'string' === typeof json.data.message ? json.data.message : '';

					if ( json && ! json.success && json.data && true === json.data.reload ) {
						// Typed on while the move was on its way: sent once more, to be refused the same way with the newer words.
						if ( JSON.stringify( held ) !== JSON.stringify( typed( form ) ) ) {
							return send( form, button, direction, ticket );
						}

						leaving = true;
						window.location.reload();

						return;
					}

					if ( Array.isArray( order ) ) {
						kept = order;
						stamp( json.data.revision );

						// An answer that kept the order takes the "could not be sent" notice of an
						// older press away: it said the questions were back in an order the page
						// is no longer in.
						forget();

						if ( ticket === sent ) {
							arrange( kept, button );
						}
					} else {
						// Refused: replace what the live region already said.
						stop( form.getAttribute( 'data-wpcpm-refused' ) || '', reason, button );
					}
				} )
				.catch( function () {
					// A request that got no answer: the page cannot know the move was kept, so
					// the questions go back to the order last saved and the page says so.
					stop( form.getAttribute( 'data-wpcpm-unsent' ) || '', '', button );
				} );
		}

		refresh();

		forms.forEach( function ( form ) {
			form.addEventListener( 'submit', function ( event ) {
				var button = event.submitter || document.activeElement;
				var row    = form.closest( '.wpcpm-question' );
				var group;
				var index;
				var direction;
				var neighbor;
				var ticket;

				if ( ! row || ! button || 'BUTTON' !== button.tagName || ! form.contains( button ) ) {
					return;
				}

				event.preventDefault();
				forget();

				group     = peers( row );
				index     = group.indexOf( row );
				direction = button.value;
				neighbor  = 'up' === direction ? group[ index - 1 ] : group[ index + 1 ];

				if ( ! neighbor ) {
					return;
				}

				if ( 'up' === direction ) {
					before( row, neighbor );
				} else {
					before( neighbor, row );
				}

				refresh();
				( button.disabled ? form.querySelector( 'button:not([disabled])' ) || button : button ).focus();
				live.textContent = button.getAttribute( 'data-wpcpm-moved' ) || '';

				ticket = ++sent;
				queue  = queue.then( function () {
					return leaving || ticket <= stopped ? null : send( form, button, direction, ticket );
				} );
			} );
		} );
	} );
}() );
