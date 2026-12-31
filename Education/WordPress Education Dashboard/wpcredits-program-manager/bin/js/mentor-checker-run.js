'use strict';
/*
 * assets/js/mentor-checker.js, run in node: a check from the press to the page that opens with what it found, what the
 * status line says and how often, and what is left on the page when a check stops.
 *
 *   php bin/test-mentor-checker.php
 *
 * which runs this file the way bin/test-dashboard-switcher.php runs bin/js/switcher-filter.js:
 *
 *   node bin/js/mentor-checker-run.js <path to mentor-checker.js>
 *
 * The script is run on a stand-in for the page: elements that keep their text, whether they are hidden and their
 * listeners, and a fetch the harness answers by hand.
 *
 * Prints `ok   <scenario>` or `FAIL <scenario>` with what was expected and what happened, then a summary line, and
 * exits 1 when any scenario differs.
 */
const fs = require( 'fs' );
const path = require( 'path' );
const vm = require( 'vm' );

const SCRIPT = path.resolve( process.argv[ 2 ] || path.join( __dirname, '..', '..', 'assets', 'js', 'mentor-checker.js' ) );
const source = fs.existsSync( SCRIPT ) ? fs.readFileSync( SCRIPT, 'utf8' ) : '';
const PAGE = 'https://example.test/administrator-dashboard/?wpcpm_view=mentor-status-checker';

let ran = 0;
let failed = 0;

function scenario( name, want, build ) {
	return Promise.resolve()
		.then( build )
		.catch( ( error ) => 'threw: ' + error.message )
		.then( ( got ) => {
			const ok = JSON.stringify( got ) === JSON.stringify( want );

			ran++;
			failed += ok ? 0 : 1;
			console.log( ( ok ? 'ok   ' : 'FAIL ' ) + name );

			if ( ! ok ) {
				console.log( '       exp: ' + JSON.stringify( want ) + '  got: ' + JSON.stringify( got ) );
			}
		} );
}

const I18N = {
	starting: 'Looking up who to check',
	keep: 'The check has started. Keep this page open until it is finished.',
	checking: 'Reading the profiles',
	progress: '%1$d of %2$d people are checked.',
	count: '%1$d of %2$d, %3$d%%',
	meta: '%1$d completed the course, %2$d could not be read, %3$s so far',
	etaOne: 'about 1 minute left',
	etaMany: 'about %d minutes left',
	etaSoon: 'almost done',
	done: 'The check is finished. The page is loading the results.',
	failed: 'The check stopped: %s',
	answer: 'The site did not answer. Try again in a minute.',
	see: 'See who was checked before it stopped',
};

const IDS = [ 'start-line', 'start', 'status', 'progress', 'progress-bar', 'progress-label', 'progress-count', 'progress-meta', 'progress-eta', 'last', 'results' ];

/**
 * The page the script runs on.
 *
 * @param {Object}   answers What the server answers, by action name: a function of the posted body, whose answer is the
 *                           data, `{ refused: 'why' }`, or `{ broken: 502 }` for an answer that is no JSON.
 * @param {string[]} without The ids the page does not have.
 * @return {Object}
 */
function build( answers, without ) {
	const page = { said: [], posts: [], went: [], seen: [], byId: {} };

	class Element {
		constructor( tag ) {
			this.tagName = tag.toUpperCase();
			this.hidden = false;
			this.disabled = false;
			this.listeners = {};
			this.children = [];
			this.text = '';
		}
		get textContent() {
			return this.text + this.children.map( ( child ) => ( 'string' === typeof child ? child : child.textContent ) ).join( '' );
		}
		set textContent( value ) {
			this.children = [];
			this.text = String( value );
			if ( this === page.byId.status && '' !== this.text ) {
				page.said.push( this.text );
			}
		}
		append() {
			this.children.push( ...arguments );
		}
		addEventListener( type, listener ) {
			( this.listeners[ type ] = this.listeners[ type ] || [] ).push( listener );
		}
	}

	IDS.forEach( ( id ) => {
		if ( ( without || [] ).indexOf( id ) === -1 ) {
			page.byId[ id ] = new Element( 'div' );
		}
	} );

	// As the server draws them.
	[ 'start-line', 'progress' ].forEach( ( id ) => {
		if ( page.byId[ id ] ) {
			page.byId[ id ].hidden = true;
		}
	} );

	const window = {
		wpcpmCheckerData: { ajaxUrl: 'https://example.test/wp-admin/admin-ajax.php', nonce: 'n', page: PAGE, i18n: I18N },
		setInterval: () => 1,
		clearInterval: () => {},
		location: { assign: ( url ) => page.went.push( url ) },
	};

	vm.runInNewContext( source, {
		window,
		document: {
			getElementById: ( id ) => page.byId[ id.replace( /^wpcpm-checker-/, '' ) ] || null,
			createElement: ( tag ) => new Element( tag ),
		},
		URLSearchParams,
		fetch: ( url, options ) => {
			const posted = new URLSearchParams( options.body );
			const answer = answers[ posted.get( 'action' ) ]( posted );

			page.posts.push( [ posted.get( 'action' ).replace( 'wpcpm_checker_', '' ), posted.get( 'offset' ) ] );
			page.seen.push( shown( page ) );

			return Promise.resolve( {
				status: answer.broken || 200,
				json: () => ( answer.broken ? Promise.reject( new Error( 'no JSON' ) ) : Promise.resolve( answer.refused ? { success: false, data: { message: answer.refused } } : { success: true, data: answer } ) ),
			} );
		},
	} );

	page.press = () => {
		page.byId.start.listeners.click.forEach( ( listener ) => listener( {} ) );

		return new Promise( ( resolve ) => setTimeout( resolve, 40 ) );
	};

	return page;
}

/**
 * What of the page is in sight.
 *
 * @param {Object} page `build()`.
 * @return {string[]}
 */
function shown( page ) {
	return [ 'start-line', 'progress', 'last', 'results' ].filter( ( id ) => page.byId[ id ] && ! page.byId[ id ].hidden );
}

// A check of `total` people in batches of `size`, the server answering each.
function checks( total, size, stops ) {
	return {
		wpcpm_checker_start_run: () => ( { run_id: 'run1', total } ),
		wpcpm_checker_process_batch: ( posted ) => {
			const offset = parseInt( posted.get( 'offset' ), 10 );
			const next = Math.min( offset + size, total );

			if ( stops && offset >= stops.at ) {
				return stops.with;
			}

			return { next_offset: next, total, done: next >= total, completed: next > offset ? 1 : 0, unread: 0 };
		},
	};
}

const scenarios = [
	scenario( 'the button is drawn hidden and the script shows it, with nothing started', {
		before: [ 'start-line', 'last', 'results' ],
		posts: [],
	}, () => {
		const page = build( checks( 1, 1 ) );

		return { before: shown( page ), posts: page.posts };
	} ),

	scenario( 'a page without the button is left as it is', { shown: [ 'last', 'results' ] }, () => ( { shown: shown( build( checks( 1, 1 ), [ 'start', 'start-line', 'progress' ] ) ) } ) ),

	scenario( 'a press starts one check, walks it to the end and opens the page with what it found', {
		posts: [ [ 'start_run', null ], [ 'process_batch', '0' ], [ 'process_batch', '2' ], [ 'process_batch', '4' ] ],
		went: [ PAGE ],
		during: [ 'start-line', 'progress' ],
		value: 100,
		count: '5 of 5, 100%',
		meta: '3 completed the course, 0 could not be read, 0:00 so far',
		disabled: true,
	}, () => {
		const page = build( checks( 5, 2 ) );

		return page.press().then( () => ( {
			posts: page.posts,
			went: page.went,
			during: page.seen[ 1 ],
			value: page.byId[ 'progress-bar' ].value,
			count: page.byId[ 'progress-count' ].textContent,
			meta: page.byId[ 'progress-meta' ].textContent,
			disabled: page.byId.start.disabled,
		} ) );
	} ),

	scenario( 'a second press while a check runs starts no other', [ 'start_run', 'process_batch' ], () => {
		const page = build( checks( 1, 1 ) );

		page.press();

		return page.press().then( () => page.posts.map( ( post ) => post[ 0 ] ) );
	} ),

	scenario( 'with nobody to check the run is still finished on the site, which then says so', {
		posts: [ [ 'start_run', null ], [ 'process_batch', '0' ] ],
		went: [ PAGE ],
	}, () => {
		const page = build( checks( 0, 1 ) );

		return page.press().then( () => ( { posts: page.posts, went: page.went } ) );
	} ),

	scenario( 'progress is said at each quarter and at the end, and not after every batch', [
		'The check has started. Keep this page open until it is finished.',
		'15 of 60 people are checked.',
		'30 of 60 people are checked.',
		'45 of 60 people are checked.',
		'The check is finished. The page is loading the results.',
	], () => {
		const page = build( checks( 60, 5 ) );

		return page.press().then( () => page.said );
	} ),

	scenario( 'fewer than four people: only the start and the end are said', [
		'The check has started. Keep this page open until it is finished.',
		'The check is finished. The page is loading the results.',
	], () => {
		const page = build( checks( 3, 1 ) );

		return page.press().then( () => page.said );
	} ),

	scenario( 'a batch that passes two quarters at once is said once', 1, () => {
		const page = build( checks( 12, 9 ) );

		return page.press().then( () => page.said.filter( ( line ) => / people are checked/.test( line ) ).length );
	} ),

	scenario( 'a check that cannot start says why, and the page is as it was with its button', {
		said: 'Another check is running.',
		shown: [ 'start-line', 'last', 'results' ],
		disabled: false,
		went: [],
	}, () => {
		const page = build( { wpcpm_checker_start_run: () => ( { refused: 'Another check is running.' } ) } );

		return page.press().then( () => ( { said: page.said.pop(), shown: shown( page ), disabled: page.byId.start.disabled, went: page.went } ) );
	} ),

	scenario( 'a check that stops half way says why and links to what it has read; the old results do not come back', {
		said: 'The check stopped: The site did not answer. Try again in a minute. See who was checked before it stopped',
		link: [ 'A', PAGE ],
		shown: [ 'start-line' ],
		disabled: false,
		went: [],
	}, () => {
		const page = build( checks( 6, 2, { at: 2, with: { broken: 502 } } ) );

		return page.press().then( () => {
			const link = page.byId.status.children.filter( ( child ) => 'string' !== typeof child )[ 0 ];

			return { said: page.byId.status.textContent, link: [ link.tagName, link.href ], shown: shown( page ), disabled: page.byId.start.disabled, went: page.went };
		} );
	} ),
];

Promise.all( scenarios ).then( () => {
	console.log( ran + ' scenarios, ' + failed + ' differ' );
	process.exit( failed ? 1 : 0 );
} );
