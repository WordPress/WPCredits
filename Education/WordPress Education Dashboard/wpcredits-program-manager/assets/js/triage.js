/**
 * Mentor Report Card roster: group filters, search and note actions.
 *
 * The server draws the columns, groups and controls. Enhancement keeps the same folds and forms,
 * and uses the server's group when supplied. No records are fetched or written here.
 */
( function () {
	'use strict';

	var data = window.wpcpmTriage;
	if ( ! data || ! data.students ) {
		return;
	}
	var STUDENTS = data.students;
	var GROUPS = data.groups || [];
	var TEXT = data.i18n || {};
	var ENDING_SOON = ( data.windows && data.windows.endingSoon ) || 60;
	var STALE_NOTE = ( data.windows && data.windows.staleNote ) || 30;
	var DAY = 86400000;

	document.addEventListener( 'DOMContentLoaded', function () {
		var root = document.querySelector( '.wpcpm-dashboard' );
		if ( ! root || root.classList.contains( 'wpc-dash-enhanced' ) || root.classList.contains( 'wpcpm-dashboard--notice' ) ) {
			return;
		}
		root.classList.add( 'wpc-dash-enhanced' );
		var bulk = root.querySelector( '[data-wpcpm-roster-bulk]' );
		if ( bulk ) {
			bulk.hidden = false;
			var toggle = bulk.querySelector( '[data-wpcpm-roster-toggle]' );
			var expanded = false;
			toggle.addEventListener( 'click', function () {
				expanded = ! expanded;
				Array.prototype.forEach.call( root.querySelectorAll( '.wpcpm-mentee__disclosure, .wpcpm-group__disclosure' ), function ( fold ) {
					fold.open = expanded;
				} );
				toggle.textContent = toggle.getAttribute( expanded ? 'data-collapse' : 'data-expand' );
			} );
		}
		var list = root.querySelector( '.wpcpm-group:not(.wpcpm-group--past) .wpcpm-mentees' );
		var rows = list ? collect( root, list ) : [];
		var past = collectPast( root, list );
		rows.concat( past.rows ).forEach( decorate );
		if ( list ) {
			groupInto( list, rows );
		}
		var band = root.querySelector( '.wpcpm-ui-filter' );
		var input = root.querySelector( '#wpc-student-search' );
		if ( ! band || ! input ) {
			return;
		}
		Array.prototype.forEach.call( band.querySelectorAll( '[data-wpcpm-filter]' ), function ( link ) {
			var button = document.createElement( 'button' );
			button.type = 'button';
			button.className = link.className;
			button.innerHTML = link.innerHTML;
			button.setAttribute( 'data-wpcpm-filter', link.getAttribute( 'data-wpcpm-filter' ) );
			button.setAttribute( 'aria-pressed', 'all' === link.getAttribute( 'data-wpcpm-filter' ) ? 'true' : 'false' );
			link.parentNode.replaceChild( button, link );
		} );
		var view = {
			input: input,
			clear: root.querySelector( '.wpcpm-roster__clear' ),
			status: root.querySelector( '.wpc-dash__count' ),
			hint: root.querySelector( '.wpc-dash__hint' ),
			total: rows.length + past.rows.length,
		};
		input.placeholder = TEXT.searchHint || '';
		input.autocomplete = 'off';
		view.hint.textContent = TEXT.collapsedHint || '';
		wire( root, rows, past, band, view );
		root.addEventListener( 'click', function ( event ) {
			var link = event.target.closest( '[data-wpcpm-note-link]' );
			if ( ! link ) {
				return;
			}
			event.preventDefault();
			event.stopPropagation();
			var card = link.closest( '.wpcpm-mentee' );
			// The row's note box, the old one (textarea.wpcpm-notes__input) or the field part's on the Report Card (Gate B, 18 Dec).
			var field = card ? card.querySelector( '.wpcpm-notes__form textarea' ) : null;
			if ( card ) {
				open( card );
			}
			if ( field ) {
				field.focus();
			}
		} );
	} );

	function collect( root, list ) {
		var byId = {};

		Object.keys( STUDENTS ).forEach( function ( record ) {
			byId[ 'wpcpm-student-' + record ] = record;
		} );

		return Array.prototype.slice
			.call( list.querySelectorAll( '.wpcpm-mentee' ) )
			.map( function ( el ) {
				var record = byId[ el.id ] || el.id.replace( /^wpcpm-student-/, '' );
				var info = STUDENTS[ record ] || {};
				var last = lastNoteAge( el );
				var notes = typeof info.notes === 'number' ? info.notes : countNotes( el );

				var row = {
					el: el,
					record: record,
					info: info,
					notes: notes,
					lastNoteDays: last,
					daysLeft: daysUntil( info.end ),
				};

				row.group = classify( row );

				return row;
			} );
	}


	function collectPast( root, list ) {
		var section = root.querySelector( '.wpcpm-group--past' );
		var pastList = section ? section.querySelector( '.wpcpm-mentees' ) : null;

		if ( ! pastList || pastList === list ) {
			return { rows: [], section: null };
		}

		var count = section.querySelector( '.wpcpm-group__count' );
		var disclosure = section.querySelector( '.wpcpm-group__disclosure' );

		return {
			rows: collect( root, pastList ),
			section: section,
			disclosure: disclosure,
			count: count,
			// The total to put back once the search is cleared, and whether the section
			// was open to begin with - the plugin opens it when a note was just saved
			// against a past student, and a search must not close it behind them.
			label: count ? count.textContent : '',
			wasOpen: disclosure ? disclosure.open : false,
		};
	}


	function classify( row ) {
		var stale;

		// Mentoring has finished, so there is no call to schedule and no note
		// overdue. Belt and braces: past students are in a list this script does
		// not read, but a mixed list must not turn graduates into chores.
		if ( row.info && row.info.isPast ) {
			return 'ok';
		}

		// The server has already worked it out, by the same rule, from the same four facts, so
		// this page and the Overview cannot file a student under two piles. The rule below is
		// kept for a payload that has none.
		if ( row.info && ( 'call' === row.info.group || 'ending' === row.info.group || 'ok' === row.info.group ) ) {
			return row.info.group;
		}

		if ( 0 === row.notes ) {
			stale = true;
		} else if ( null === row.lastNoteDays ) {
			// Notes exist but their dates are not on the page - a viewer who may not
			// read them, for instance. Unknown is not the same as overdue.
			stale = false;
		} else {
			stale = row.lastNoteDays > STALE_NOTE;
		}

		if ( stale ) {
			return 'call';
		}

		if ( null !== row.daysLeft && row.daysLeft <= ENDING_SOON ) {
			return 'ending';
		}

		return 'ok';
	}


	function daysUntil( date ) {
		if ( ! date || ! data.today ) {
			return null;
		}

		var target = Date.parse( date + 'T00:00:00Z' );
		var today = Date.parse( data.today + 'T00:00:00Z' );

		if ( isNaN( target ) || isNaN( today ) ) {
			return null;
		}

		return Math.round( ( target - today ) / DAY );
	}


	function lastNoteAge( el ) {
		var stamps = Array.prototype.slice
			.call( el.querySelectorAll( '.wpcpm-note__meta time[datetime]' ) )
			.map( function ( time ) {
				return Date.parse( time.getAttribute( 'datetime' ) );
			} )
			.filter( function ( value ) {
				return ! isNaN( value );
			} );

		if ( ! stamps.length ) {
			return null;
		}

		var newest = Math.max.apply( null, stamps );
		var today = Date.parse( data.today + 'T00:00:00Z' );

		if ( isNaN( today ) ) {
			return null;
		}

		return Math.max( 0, Math.round( ( today - newest ) / DAY ) );
	}


	function countNotes( el ) {
		return el.querySelectorAll( '.wpcpm-notes__list .wpcpm-note' ).length;
	}


	/** Keep the payload's searchable words and group on each existing fold. */
	function decorate( row ) {
		row.el.setAttribute( 'data-wpc-group', row.group );
		if ( row.info.search ) {
			row.el.setAttribute( 'data-wpc-search', row.info.search );
		}
	}

	/** Reorder the same folds under the server's groups without changing their open state. */
	function groupInto( list, rows ) {
		Array.prototype.forEach.call( list.querySelectorAll( '.wpcpm-roster__group' ), function ( header ) {
			header.parentNode.removeChild( header );
		} );
		var fragment = document.createDocumentFragment();
		GROUPS.forEach( function ( group ) {
			var members = rows.filter( function ( row ) { return row.group === group.key; } ).sort( byEndDate );
			if ( ! members.length ) {
				return;
			}
			var header = document.createElement( 'div' );
			header.className = 'wpcpm-roster__group';
			header.id = 'wpcpm-roster-' + group.key;
			header.setAttribute( 'data-wpc-group', group.key );
			var name = span( 'wpcpm-roster__group-name', group.label + ' ' );
			name.appendChild( span( 'wpc-group__count', String( members.length ) ) );
			header.appendChild( name );
			header.appendChild( span( 'wpcpm-roster__rule', group.why || '' ) );
			fragment.appendChild( header );
			members.forEach( function ( row ) {
				row.header = header;
				fragment.appendChild( row.el );
			} );
		} );
		list.appendChild( fragment );
	}

	function byEndDate( a, b ) {
		if ( null === a.daysLeft && null === b.daysLeft ) {
			return ( a.info.name || '' ).localeCompare( b.info.name || '' );
		}

		if ( null === a.daysLeft ) {
			return 1;
		}

		if ( null === b.daysLeft ) {
			return -1;
		}

		return a.daysLeft - b.daysLeft;
	}


	function wire( root, rows, past, band, view ) {
		var state = { filter: '', query: '' };

		band.addEventListener( 'click', function ( event ) {
			var button = event.target.closest( '[data-wpcpm-filter]' );

			if ( ! button ) {
				return;
			}

			event.preventDefault();
			var key = button.getAttribute( 'data-wpcpm-filter' );
			key = 'all' === key ? '' : key;

			// Clicking the active count clears it, so the strip is a toggle rather
			// than a trap with no way back to the whole list.
			state.filter = state.filter === key ? '' : key;

			Array.prototype.forEach.call( band.children, function ( item ) {
				var pressed = item.getAttribute( 'data-wpcpm-filter' ) === ( state.filter || 'all' );

				item.setAttribute( 'aria-pressed', pressed ? 'true' : 'false' );
				item.classList.toggle( 'wpcpm-ui-filter__item--current', pressed );
			} );

			apply( root, rows, past, view, state );
		} );

		var timer = null;

		view.input.addEventListener( 'input', function () {
			window.clearTimeout( timer );

			timer = window.setTimeout( function () {
				state.query = view.input.value.trim().toLowerCase();
				view.clear.hidden = '' === state.query;
				apply( root, rows, past, view, state );
			}, 120 );
		} );

		view.clear.addEventListener( 'click', function () {
			view.input.value = '';
			state.query = '';
			view.clear.hidden = true;
			apply( root, rows, past, view, state );
			view.input.focus();
		} );

		// Escape clears the search from inside the field, which is where anyone
		// who has just mistyped a name already is.
		view.input.addEventListener( 'keydown', function ( event ) {
			if ( 'Escape' === event.key && '' !== view.input.value ) {
				event.preventDefault();
				view.clear.click();
			}
		} );
	}


	function apply( root, rows, past, view, state ) {
		var matched = {};
		var total = 0;

		rows.forEach( function ( row ) {
			var visible = ( '' === state.filter || row.group === state.filter )
				&& matches( row, state.query );

			row.el.hidden = ! visible;

			if ( visible ) {
				matched[ row.group ] = ( matched[ row.group ] || 0 ) + 1;
				total += 1;
			}

		} );

		GROUPS.forEach( function ( group ) {
			var header = headerFor( rows, group.key );

			if ( ! header ) {
				return;
			}

			var count = matched[ group.key ] || 0;

			header.hidden = 0 === count;

			var label = header.querySelector( '.wpc-group__count' );

			if ( ! label ) {
				return;
			}

			label.textContent = '' === state.query
				? String( count )
				: format( TEXT.groupMatches, String( count ) );
		} );

		total += applyPast( past, state );

		root.classList.toggle( 'is-filtered', '' !== state.filter || '' !== state.query );

		view.hint.hidden = '' === state.query;

		if ( '' === state.query ) {
			view.status.textContent = '';

			return;
		}

		view.status.textContent = 0 === total
			? TEXT.noMatches
			: format( TEXT.matchCount, String( total ), String( view.total ) );
	}


	function applyPast( past, state ) {
		if ( ! past.section ) {
			return 0;
		}

		var matched = 0;

		past.rows.forEach( function ( row ) {
			var visible = '' === state.filter && matches( row, state.query );

			row.el.hidden = ! visible;

			if ( visible ) {
				matched += 1;
			}

		} );

		past.section.hidden = 0 === matched;

		if ( past.count ) {
			past.count.textContent = '' === state.query
				? past.label
				: format( TEXT.groupMatches, String( matched ) );
		}

		// Put back the way it was found once the search is cleared, rather than left
		// standing open over a list nobody asked to see.
		if ( past.disclosure ) {
			past.disclosure.open = '' === state.query ? past.wasOpen : matched > 0;
		}

		return matched;
	}


	function matches( row, query ) {
		if ( '' === query ) {
			return true;
		}

		var haystack = row.el.getAttribute( 'data-wpc-search' );

		if ( ! haystack ) {
			haystack = row.el.textContent.toLowerCase();
		}

		return haystack.indexOf( query ) > -1;
	}


	function headerFor( rows, key ) {
		for ( var i = 0; i < rows.length; i++ ) {
			if ( rows[ i ].group === key && rows[ i ].header ) {
				return rows[ i ].header;
			}
		}

		return null;
	}


	function open( el ) {
		var details = el.querySelector( '.wpcpm-mentee__disclosure' );

		if ( details ) {
			details.open = true;
		}
	}


	function span( className, text ) {
		var el = document.createElement( 'span' );

		el.className = className;
		el.textContent = text || '';

		return el;
	}


	function format( template ) {
		var args = Array.prototype.slice.call( arguments, 1 );

		if ( ! template ) {
			return args.join( ' ' );
		}

		var index = 0;

		return template.replace( /%(\d+\$)?s/g, function ( match, position ) {
			if ( position ) {
				return args[ parseInt( position, 10 ) - 1 ];
			}

			return args[ index++ ];
		} );
	}

}() );
