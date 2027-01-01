'use strict';
/*
 * assets/js/notices.js, run in node: a notice whose last day has passed goes off a page that was drawn before it ended,
 * one kept in a cache or left open.
 *
 *   php bin/test-notices-view.php
 *
 * which runs:
 *
 *   node bin/js/notices.js <path to notices.js>
 *
 * The page is a stand-in: strips of notices, each notice with the moment it ends or with none, a clock a scenario moves,
 * and one timer, as the script sets it.
 *
 * Prints `ok   <scenario>` or `FAIL <scenario>` with what was expected and what happened, then
 * `<n> scenarios, <m> differ`, and exits 1 when any scenario differs.
 */
const fs = require( 'fs' );
const vm = require( 'vm' );

const SCRIPT = fs.existsSync( process.argv[ 2 ] || '' ) ? fs.readFileSync( process.argv[ 2 ], 'utf8' ) : 'throw new Error( "there is no notices.js" );';
const NOON = 1800000000;
const DAY = 86400;

let ran = 0;
let failed = 0;

function scenario( name, want, build ) {
	let got;

	try {
		got = build();
	} catch ( error ) {
		got = 'threw: ' + error.message;
	}

	const ok = JSON.stringify( got ) === JSON.stringify( want );

	ran++;
	failed += ok ? 0 : 1;
	console.log( ( ok ? 'ok   ' : 'FAIL ' ) + name );

	if ( ! ok ) {
		console.log( '       exp: ' + JSON.stringify( want ) + '  got: ' + JSON.stringify( got ) );
	}
}

/**
 * A page with these strips, each a list of notices: a name, and when it ends in seconds, or null.
 */
function page( strips ) {
	const timers = [];
	const heard = {};
	let now = NOON;

	const bands = strips.map( ( notices ) => {
		const band = { there: true, items: [] };

		band.items = notices.map( ( [ name, ends ] ) => ( {
			name,
			parentNode: band,
			getAttribute: ( key ) => ( 'data-wpcpm-ends' === key && null !== ends ? String( ends ) : null ),
		} ) );
		band.removeChild = ( item ) => {
			band.items = band.items.filter( ( other ) => other !== item );
		};
		band.querySelector = ( selector ) => {
			if ( '.wpcpm-notices__item' !== selector ) {
				throw new Error( 'asked a strip for ' + selector );
			}

			return band.items[ 0 ] || null;
		};
		band.parentNode = { removeChild: () => ( band.there = false ) };

		return band;
	} );

	const world = {
		Date: { now: () => now * 1000 },
		document: {
			hidden: false,
			querySelectorAll: ( selector ) => {
				if ( '.wpcpm-notices__item[data-wpcpm-ends]' !== selector ) {
					throw new Error( 'asked the page for ' + selector );
				}

				return [].concat( ...bands.map( ( band ) => band.items.filter( ( item ) => null !== item.getAttribute( 'data-wpcpm-ends' ) ) ) );
			},
			addEventListener: ( type, run ) => ( heard[ type ] = run ),
		},
	};

	world.window = {
		setTimeout: ( run, wait ) => {
			// A wait past this many milliseconds runs at once in a browser.
			if ( wait > 2147483647 ) {
				throw new Error( 'a wait no browser can hold' );
			}

			timers.push( { run, at: now + wait / 1000 } );

			return timers.length;
		},
		clearTimeout: ( id ) => {
			if ( timers[ id - 1 ] ) {
				timers[ id - 1 ].off = true;
			}
		},
	};

	vm.runInNewContext( SCRIPT, world );

	return {
		shown: () => bands.map( ( band ) => ( band.there ? band.items.map( ( item ) => item.name ) : 'gone' ) ),
		waiting: () => timers.filter( ( timer ) => ! timer.off && ! timer.ran ).length,
		// The clock goes on, and every timer due on the way runs at its time.
		pass: ( seconds ) => {
			const end = now + seconds;

			for ( ;; ) {
				const due = timers.filter( ( timer ) => ! timer.off && ! timer.ran && timer.at <= end ).sort( ( a, b ) => a.at - b.at )[ 0 ];

				if ( ! due ) {
					break;
				}

				now = due.at;
				due.ran = true;
				due.run();
			}

			now = end;
		},
		// The computer slept: the clock has gone on and no timer ran.
		sleep: ( seconds ) => ( now += seconds ),
		look: () => heard.visibilitychange && heard.visibilitychange(),
	};
}

scenario( 'a page from a cache, drawn before the notice ended, shows it to nobody, and no empty strip', [ 'gone' ], () => page( [ [ [ 'a', NOON - 60 ] ] ] ).shown() );
scenario( 'the other notice of the strip stays', [ [ 'b' ] ], () => page( [ [ [ 'a', NOON ], [ 'b', null ] ] ] ).shown() );
scenario( 'a notice still to end stays until its moment, and goes then with the page open', [ [ [ 'a', 'b' ] ], [ [ 'a', 'b' ] ], [ [ 'b' ] ] ], () => {
	const open = page( [ [ [ 'a', NOON + 600 ], [ 'b', null ] ] ] );
	const seen = [ open.shown() ];

	open.pass( 599 );
	seen.push( open.shown() );
	open.pass( 1 );
	seen.push( open.shown() );

	return seen;
} );
scenario( 'two that end at two times go one after the other, and then nothing is waited for', [ [ [ 'b' ] ], [ 'gone' ], 0 ], () => {
	const open = page( [ [ [ 'a', NOON + 60 ], [ 'b', NOON + 120 ] ] ] );

	open.pass( 60 );

	const first = open.shown();

	open.pass( 60 );

	return [ first, open.shown(), open.waiting() ];
} );
scenario( 'an end months away is waited for, longer than a browser\'s timer can hold', [ [ [ 'a' ] ], [ 'gone' ] ], () => {
	const open = page( [ [ [ 'a', NOON + 200 * DAY ] ] ] );

	open.pass( 199 * DAY );

	const before = open.shown();

	open.pass( DAY );

	return [ before, open.shown() ];
} );
scenario( 'after a computer slept past it, the notice goes when the page is looked at', [ 'gone' ], () => {
	const open = page( [ [ [ 'a', NOON + 600 ] ] ] );

	open.sleep( 3 * DAY );
	open.look();

	return open.shown();
} );
scenario( 'a page looked at again and again waits with one timer', 1, () => {
	const open = page( [ [ [ 'a', NOON + 600 ] ] ] );

	open.look();
	open.look();

	return open.waiting();
} );

console.log( ran + ' scenarios, ' + failed + ' differ' );
process.exit( failed ? 1 : 0 );
