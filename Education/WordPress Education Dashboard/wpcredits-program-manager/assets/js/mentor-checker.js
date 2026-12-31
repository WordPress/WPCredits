/**
 * Starts a check on the Mentor Status Checker's page and walks it to its end.
 *
 * A check is done in batches: one person can take several requests to WordPress.org, so one long request would risk a
 * timeout. The page shows how far it is, and opens again when it is finished: the server draws who is ready, so there is
 * one drawing of the lists. A browser without JavaScript keeps the page, without the button (`<noscript>` says so).
 */
( function () {
	'use strict';

	var data = window.wpcpmCheckerData || {};
	var i18n = data.i18n || {};

	function part( id ) {
		return document.getElementById( 'wpcpm-checker-' + id );
	}

	var startLine = part( 'start-line' );
	var start = part( 'start' );
	var statusEl = part( 'status' );
	var progress = part( 'progress' );
	var progressBar = part( 'progress-bar' );
	var labelEl = part( 'progress-label' );
	var countEl = part( 'progress-count' );
	var metaEl = part( 'progress-meta' );
	var etaEl = part( 'progress-eta' );
	// What the last check found: out of sight while a new one is under way, so nobody acts on it.
	var old = [ part( 'last' ), part( 'results' ) ];

	if ( ! startLine || ! start || ! statusEl || ! progress ) {
		return;
	}

	var busy = false;
	var startedAt = 0;
	var ticker = null;
	var quartersSaid = 0;
	var found = { completed: 0, unread: 0 };

	/**
	 * Fill a translated template. Handles %s, %d, positional %1$s / %1$d, and %%.
	 *
	 * @param {string} template Format string from the localized strings.
	 * @param {Array}  values   Replacements, in order for the non-positional forms.
	 * @return {string} The formatted string.
	 */
	function sprintf( template, values ) {
		var i = 0;

		return String( template ).replace( /%(\d+)\$[ds]|%d|%s|%%/g, function ( match, index ) {
			if ( '%%' === match ) {
				return '%';
			}

			return index ? values[ parseInt( index, 10 ) - 1 ] : values[ i++ ];
		} );
	}

	function announce( message ) {
		statusEl.textContent = message;
	}

	function showOld( state ) {
		old.forEach( function ( element ) {
			if ( element ) {
				element.hidden = ! state;
			}
		} );
	}

	function post( action, body ) {
		var params = new URLSearchParams( body );

		params.set( 'action', action );
		params.set( 'nonce', data.nonce );

		return fetch( data.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: params.toString()
		} )
			.then( function ( response ) {
				return response.json();
			} )
			.catch( function () {
				throw new Error( i18n.answer );
			} )
			.then( function ( payload ) {
				if ( ! payload || ! payload.success ) {
					throw new Error( payload && payload.data && payload.data.message ? payload.data.message : i18n.answer );
				}

				return payload.data;
			} );
	}

	function elapsedText() {
		var seconds = Math.round( ( Date.now() - startedAt ) / 1000 );
		var rest = seconds % 60;

		return Math.floor( seconds / 60 ) + ':' + ( rest < 10 ? '0' : '' ) + rest;
	}

	/**
	 * Estimate the time left from how long the people checked so far took.
	 *
	 * @param {number} done  People checked so far.
	 * @param {number} total People in the check.
	 * @return {string} A phrase, or '' while there is not enough to go by.
	 */
	function etaText( done, total ) {
		if ( done < 2 || done >= total ) {
			return '';
		}

		var remaining = ( ( Date.now() - startedAt ) / done ) * ( total - done ) / 1000;

		if ( remaining < 45 ) {
			return i18n.etaSoon;
		}

		var minutes = Math.round( remaining / 60 );

		return 1 === minutes ? i18n.etaOne : sprintf( i18n.etaMany, [ minutes ] );
	}

	/**
	 * Repaint the progress.
	 *
	 * @param {number} done  People checked so far.
	 * @param {number} total People in the check.
	 * @param {string} label What is being done.
	 */
	function paintProgress( done, total, label ) {
		var percent = total > 0 ? Math.round( ( done / total ) * 100 ) : 0;

		progress.hidden = false;
		progressBar.value = percent;
		labelEl.textContent = label;
		countEl.textContent = total > 0 ? sprintf( i18n.count, [ done, total, percent ] ) : '';
		metaEl.textContent = total > 0 ? sprintf( i18n.meta, [ found.completed, found.unread, elapsedText() ] ) : '';
		etaEl.textContent = etaText( done, total );
	}

	function stopTicker() {
		window.clearInterval( ticker );
	}

	/**
	 * Say how far the check is, at each quarter and not after every batch.
	 *
	 * With fewer than four people nothing is said here, a batch that passes two quarters is said once, and the end is left
	 * to the sentence that closes the check.
	 *
	 * @param {number} done  People checked so far.
	 * @param {number} total People in the check.
	 */
	function announceQuarter( done, total ) {
		if ( total < 4 || done >= total ) {
			return;
		}

		var quarter = Math.floor( ( done * 4 ) / total );

		if ( quarter > quartersSaid ) {
			quartersSaid = quarter;
			announce( sprintf( i18n.progress, [ done, total ] ) );
		}
	}

	/**
	 * Check one batch after another until the server says that was the last. It is asked once even when there is nobody to
	 * check, since it closes the run.
	 *
	 * @param {string} runId  The run.
	 * @param {number} offset How many are checked.
	 * @param {number} total  People in the check.
	 * @return {Promise} Settled when the check is finished.
	 */
	function processBatch( runId, offset, total ) {
		paintProgress( offset, total, i18n.checking );
		stopTicker();
		ticker = window.setInterval( function () {
			paintProgress( offset, total, i18n.checking );
		}, 1000 );

		return post( 'wpcpm_checker_process_batch', { run_id: runId, offset: offset } ).then( function ( batch ) {
			found.completed += batch.completed;
			found.unread += batch.unread;
			paintProgress( batch.next_offset, batch.total, i18n.checking );
			announceQuarter( batch.next_offset, batch.total );

			return batch.done ? batch : processBatch( runId, batch.next_offset, batch.total );
		} );
	}

	start.addEventListener( 'click', function () {
		if ( busy ) {
			return;
		}

		var begun = false;

		busy = true;
		start.disabled = true;
		startedAt = Date.now();
		quartersSaid = 0;
		found = { completed: 0, unread: 0 };
		showOld( false );
		announce( i18n.keep );
		paintProgress( 0, 0, i18n.starting );

		post( 'wpcpm_checker_start_run', {} )
			.then( function ( run ) {
				begun = true;

				return processBatch( run.run_id, 0, run.total );
			} )
			.then( function () {
				stopTicker();
				announce( i18n.done );
				window.location.assign( data.page );
			} )
			.catch( function ( error ) {
				stopTicker();
				progress.hidden = true;
				// One that never began has not stopped: the site's sentence says why.
				announce( begun ? sprintf( i18n.failed, [ error.message ] ) : error.message );
				busy = false;
				start.disabled = false;

				if ( ! begun ) {
					showOld( true );
					return;
				}

				// The site keeps the new run in place of the old one: the page has to be opened again to show it.
				var link = document.createElement( 'a' );

				link.href = data.page;
				link.textContent = i18n.see;
				statusEl.append( ' ', link );
			} );
	} );

	startLine.hidden = false;
}() );
