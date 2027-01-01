'use strict';
/*
 * assets/js/dashboard-open.js, run in node: an old link to the Mentor Report Card or the Student Report Card that names
 * only an anchor moves to the view that holds the card (plan Task 14 of the Report Cards in the frame).
 *
 *   php bin/test-report-card-anchors.php
 *
 * which runs this file with the maps taken from the rendered Overviews' printed markup, the way
 * bin/test-institution-anchors.php runs bin/js/institution-anchors.js:
 *
 *   node bin/js/report-card-anchors.js <path to dashboard-open.js> [<the four printed maps' texts as one JSON object>]
 *
 * Run on its own, with no second argument, it asks the PHP suite for the four maps extracted from the rendered
 * Overviews (`php bin/test-report-card-anchors.php --maps`), so its four real-map scenarios run what the Overviews print.
 *
 * Old anchor-only links name a card on the bare page: `/mentor-dashboard/#wpcpm-availability`,
 * `/student-dashboard/#wpcpm-report-form`, a guide's `#wpcpm-calls`, and the Book a call link of the quiet-student
 * reminders sent before the frame, `/student-dashboard/#wpcpm-module-calls`. The bare page is now the Overview, which
 * holds no card. Each Overview prints a map from each anchor of the reader's views to the view's address, in the
 * Institution Dashboard's `<script type="application/json" class="wpcpm-anchor-views">`. Once the page is parsed, when
 * the fragment names no element on the page and the map holds it, the script replaces the address with the view's, the
 * fragment kept.
 *
 * The script is run on a stand-in for the page: an address that can be replaced (each call recorded), the elements the
 * fragment may name and the map's tags, each with its text.
 *
 * Prints `ok   <scenario>` or `FAIL <scenario>` with what was expected and what happened, then a summary line, and
 * exits 1 when any scenario differs. The last scenarios are mutation proofs: the script without each of its three
 * guards must go wrong where it matters.
 */
const fs = require( 'fs' );
const path = require( 'path' );
const vm = require( 'vm' );
const childProcess = require( 'child_process' );

const SCRIPT = path.resolve( process.argv[ 2 ] || path.join( __dirname, '..', '..', 'assets', 'js', 'dashboard-open.js' ) );
const MENTOR = 'https://example.test/mentor-dashboard/';
const STUDENT = 'https://example.test/student-dashboard/';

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
 * The map as the Overview prints it: `wp_json_encode()` with its slashes escaped.
 *
 * @param {object} map Anchor to address.
 * @return {string}
 */
function printed( map ) {
	return JSON.stringify( map ).replace( /\//g, '\\/' );
}

/**
 * The four maps taken from the Overviews' printed markup: from the second argument, or else from the PHP suite itself.
 * Each is the tag's text, or null when the Overview printed none; the whole is null when PHP could not be asked.
 *
 * @return {object|null}
 */
function printedMaps() {
	if ( process.argv[ 3 ] ) {
		return JSON.parse( process.argv[ 3 ] );
	}

	const root = path.join( __dirname, '..', '..' );
	const run = childProcess.spawnSync( 'php', [ path.join( 'bin', 'test-report-card-anchors.php' ), '--maps' ], { cwd: root, encoding: 'utf8' } );

	if ( run.error ) {
		return null;
	}

	if ( 0 !== run.status ) {
		return {};
	}

	try {
		return JSON.parse( String( run.stdout ).trim().split( '\n' ).pop() );
	} catch ( error ) {
		return {};
	}
}

// The maps as the two Overviews build them for the fixture's pages, the reader's own card and an Administrator's.
const MENTOR_MAP = printed( {
	'wpcpm-mentees': MENTOR + '?wpcpm_view=students',
	'wpcpm-calls': MENTOR + '?wpcpm_view=calls',
	'wpcpm-availability': MENTOR + '?wpcpm_view=availability',
} );
const MENTOR_ADMIN_MAP = printed( {
	'wpcpm-calls': MENTOR + '?wpcpm_view=calls&wpcpm_mentor=7',
	'wpcpm-availability': MENTOR + '?wpcpm_view=availability&wpcpm_mentor=7',
} );
const STUDENT_MAP = printed( {
	'wpcpm-report-form': STUDENT + '?wpcpm_view=report',
	'wpcpm-calls': STUDENT + '?wpcpm_view=mentor',
	'wpcpm-module-calls': STUDENT + '?wpcpm_view=mentor',
} );
const STUDENT_ADMIN_MAP = printed( {
	'wpcpm-report-form': STUDENT + '?wpcpm_view=report&wpcpm_student_view=21',
	'wpcpm-module-calls': STUDENT + '?wpcpm_view=mentor&wpcpm_student_view=21',
} );

/**
 * A page for the script to run on.
 *
 * @param {string} source The script.
 * @param {object} at     `href`, the address it loads at; `ids`, the ids of the elements on the page; `maps`, the text
 *                        of each map tag, in order; `parsing`, whether the document is still being parsed.
 * @return {object} `replaced`, the addresses the script replaced the page's with; `parsed()`.
 */
function load( source, at ) {
	const url = new URL( at.href );
	const replaced = [];
	const listeners = { window: {}, document: {} };
	const scripts = ( at.maps || [] ).map( ( text ) => ( { nodeName: 'SCRIPT', textContent: text } ) );
	const sandbox = {};

	const location = {
		get hash() {
			return url.hash;
		},
		get search() {
			return url.search;
		},
		get href() {
			return url.href;
		},
		replace: ( to ) => {
			replaced.push( String( to ) );
		},
	};

	const document = {
		readyState: at.parsing ? 'loading' : 'complete',
		body: {},
		activeElement: null,
		addEventListener: ( type, listener ) => {
			( listeners.document[ type ] = listeners.document[ type ] || [] ).push( listener );
		},
		getElementById: ( id ) => ( ( at.ids || [] ).includes( id ) ? { nodeName: 'SECTION', id, parentElement: null, firstElementChild: null } : null ),
		// No row of pages on this page (bin/js/pages-anchors.js has one).
		querySelectorAll: () => [],
		querySelector: ( selector ) => {
			if ( 'script.wpcpm-anchor-views' !== selector ) {
				throw new Error( 'asked for ' + selector );
			}

			return scripts[ 0 ] || null;
		},
	};

	sandbox.document = document;
	sandbox.window = {
		location,
		addEventListener: ( type, listener ) => {
			( listeners.window[ type ] = listeners.window[ type ] || [] ).push( listener );
		},
		setTimeout: () => {},
	};

	vm.runInNewContext( source, sandbox );

	const fire = ( where, type ) => ( listeners[ where ][ type ] || [] ).forEach( ( listener ) => listener( {} ) );

	return {
		replaced,
		parsed: () => {
			document.readyState = 'interactive';
			fire( 'document', 'DOMContentLoaded' );
		},
	};
}

// The addresses a page loaded at an address was replaced with, once parsed.
function moved( source, href, maps, ids ) {
	const world = load( source, { href, maps, ids, parsing: true } );

	world.parsed();

	return world.replaced;
}

// The script with one rule taken out; a rule that is not found fails the proof instead of passing it.
function without( script, rule ) {
	if ( -1 === script.indexOf( rule ) ) {
		throw new Error( 'the rule to take out was not found' );
	}

	return script.replace( rule, '' );
}

const source = fs.existsSync( SCRIPT ) ? fs.readFileSync( SCRIPT, 'utf8' ) : '';

scenario(
	'an old link to #wpcpm-availability on the Mentor Report Card\'s Overview moves to the Availability view, the anchor kept',
	[ MENTOR + '?wpcpm_view=availability#wpcpm-availability' ],
	() => moved( source, MENTOR + '#wpcpm-availability', [ MENTOR_MAP ] )
);

scenario(
	'a guide\'s #wpcpm-calls on the Mentor Report Card moves to Calls, and on the Student Report Card to My mentor',
	{ mentor: [ MENTOR + '?wpcpm_view=calls#wpcpm-calls' ], student: [ STUDENT + '?wpcpm_view=mentor#wpcpm-calls' ] },
	() => ( {
		mentor: moved( source, MENTOR + '#wpcpm-calls', [ MENTOR_MAP ] ),
		student: moved( source, STUDENT + '#wpcpm-calls', [ STUDENT_MAP ] ),
	} )
);

scenario(
	'an old link to #wpcpm-report-form on the Student Report Card\'s Overview moves to the Report form view, the anchor kept',
	[ STUDENT + '?wpcpm_view=report#wpcpm-report-form' ],
	() => moved( source, STUDENT + '#wpcpm-report-form', [ STUDENT_MAP ] )
);

scenario(
	'a reminder\'s Book a call link, #wpcpm-module-calls, moves to My mentor, where the calendar is',
	[ STUDENT + '?wpcpm_view=mentor#wpcpm-module-calls' ],
	() => moved( source, STUDENT + '#wpcpm-module-calls', [ STUDENT_MAP ] )
);

scenario(
	'an Administrator\'s maps keep the person: the move lands on the view at the mentor, and at the student',
	{ mentor: [ MENTOR + '?wpcpm_view=availability&wpcpm_mentor=7#wpcpm-availability' ], student: [ STUDENT + '?wpcpm_view=mentor&wpcpm_student_view=21#wpcpm-module-calls' ] },
	() => ( {
		mentor: moved( source, MENTOR + '?wpcpm_mentor=7#wpcpm-availability', [ MENTOR_ADMIN_MAP ] ),
		student: moved( source, STUDENT + '?wpcpm_student_view=21#wpcpm-module-calls', [ STUDENT_ADMIN_MAP ] ),
	} )
);

scenario(
	'an anchor the map does not hold moves nowhere: a view the reader may not open, or no card at all',
	{ tools: [], nothing: [], none: [] },
	() => ( {
		tools: moved( source, MENTOR + '?wpcpm_mentor=7#wpcpm-tools', [ MENTOR_ADMIN_MAP ] ),
		nothing: moved( source, STUDENT + '#wpcpm-nothing-here', [ STUDENT_MAP ] ),
		none: moved( source, STUDENT, [ STUDENT_MAP ] ),
	} )
);

scenario(
	'the card on the page moves nowhere, a page with no map moves nowhere, and an address that names a view moves nowhere',
	{ card: [], nomap: [], named: [] },
	() => ( {
		card: moved( source, MENTOR + '#wpcpm-availability', [ MENTOR_MAP ], [ 'wpcpm-availability' ] ),
		nomap: moved( source, MENTOR + '?wpcpm_view=calls#wpcpm-availability', [] ),
		named: moved( source, STUDENT + '?wpcpm_view=report#wpcpm-module-calls', [ STUDENT_MAP ] ),
	} )
);

scenario(
	'after a move, the address it moved to makes no second move',
	[],
	() => moved( source, moved( source, STUDENT + '#wpcpm-module-calls', [ STUDENT_MAP ] )[ 0 ], [ STUDENT_MAP ] )
);

const maps = printedMaps();

if ( null === maps ) {
	console.log( 'the maps printed by the Overviews were not read: php is not on the path, so their four scenarios are not run' );
} else {
	const own = ( who ) => ( maps && 'string' === typeof maps[ who ] ? [ maps[ who ] ] : [] );

	scenario(
		'the map printed by the mentor\'s Overview: #wpcpm-availability, #wpcpm-calls and a student\'s card each move to their view',
		{
			availability: [ MENTOR + '?wpcpm_view=availability#wpcpm-availability' ],
			calls: [ MENTOR + '?wpcpm_view=calls#wpcpm-calls' ],
			student: [ MENTOR + '?wpcpm_view=students&wpcpm_student=recEXAMENTEE00001#wpcpm-student-recEXAMENTEE00001' ],
		},
		() => ( {
			availability: moved( source, MENTOR + '#wpcpm-availability', own( 'mentor' ) ),
			calls: moved( source, MENTOR + '#wpcpm-calls', own( 'mentor' ) ),
			student: moved( source, MENTOR + '#wpcpm-student-recEXAMENTEE00001', own( 'mentor' ) ),
		} )
	);

	scenario(
		'the map printed by an Administrator viewing that mentor: #wpcpm-availability, #wpcpm-calls and #wpcpm-tools move at the mentor',
		{
			availability: [ MENTOR + '?wpcpm_view=availability&wpcpm_mentor=7#wpcpm-availability' ],
			calls: [ MENTOR + '?wpcpm_view=calls&wpcpm_mentor=7#wpcpm-calls' ],
			tools: [ MENTOR + '?wpcpm_view=tools&wpcpm_mentor=7#wpcpm-tools' ],
		},
		() => ( {
			availability: moved( source, MENTOR + '?wpcpm_mentor=7#wpcpm-availability', own( 'mentor_admin' ) ),
			calls: moved( source, MENTOR + '?wpcpm_mentor=7#wpcpm-calls', own( 'mentor_admin' ) ),
			tools: moved( source, MENTOR + '?wpcpm_mentor=7#wpcpm-tools', own( 'mentor_admin' ) ),
		} )
	);

	scenario(
		'the map printed by the student\'s Overview: #wpcpm-report-form, #wpcpm-module-calls, #wpcpm-calls, a feedback form and the two old ways to the tools each move to their view',
		{
			report: [ STUDENT + '?wpcpm_view=report#wpcpm-report-form' ],
			module: [ STUDENT + '?wpcpm_view=mentor#wpcpm-module-calls' ],
			calls: [ STUDENT + '?wpcpm_view=mentor#wpcpm-calls' ],
			feedback: [ STUDENT + '?wpcpm_view=report&wpcpm_page=feedback#wpcpm-feedback-f2' ],
			tools: [ STUDENT + '?wpcpm_view=tools#wpcpm-tools' ],
			moduleTools: [ STUDENT + '?wpcpm_view=tools#wpcpm-module-tools' ],
		},
		() => ( {
			report: moved( source, STUDENT + '#wpcpm-report-form', own( 'student' ) ),
			module: moved( source, STUDENT + '#wpcpm-module-calls', own( 'student' ) ),
			calls: moved( source, STUDENT + '#wpcpm-calls', own( 'student' ) ),
			feedback: moved( source, STUDENT + '#wpcpm-feedback-f2', own( 'student' ) ),
			tools: moved( source, STUDENT + '#wpcpm-tools', own( 'student' ) ),
			moduleTools: moved( source, STUDENT + '#wpcpm-module-tools', own( 'student' ) ),
		} )
	);

	scenario(
		'the map printed by an Administrator viewing that student: #wpcpm-report-form, #wpcpm-module-calls, #wpcpm-calls and #wpcpm-tools move at the student',
		{
			report: [ STUDENT + '?wpcpm_view=report&wpcpm_student_view=21#wpcpm-report-form' ],
			module: [ STUDENT + '?wpcpm_view=mentor&wpcpm_student_view=21#wpcpm-module-calls' ],
			calls: [ STUDENT + '?wpcpm_view=mentor&wpcpm_student_view=21#wpcpm-calls' ],
			tools: [ STUDENT + '?wpcpm_view=tools&wpcpm_student_view=21#wpcpm-tools' ],
		},
		() => ( {
			report: moved( source, STUDENT + '?wpcpm_student_view=21#wpcpm-report-form', own( 'student_admin' ) ),
			module: moved( source, STUDENT + '?wpcpm_student_view=21#wpcpm-module-calls', own( 'student_admin' ) ),
			calls: moved( source, STUDENT + '?wpcpm_student_view=21#wpcpm-calls', own( 'student_admin' ) ),
			tools: moved( source, STUDENT + '?wpcpm_student_view=21#wpcpm-tools', own( 'student_admin' ) ),
		} )
	);
}

/* Mutation proofs */
scenario(
	'the script without the test that the fragment names no element on the page is told apart: the card there moves away',
	[ MENTOR + '?wpcpm_view=availability#wpcpm-availability' ],
	() => moved( without( source, 'if ( document.getElementById( id ) ) {\n\t\t\treturn false;\n\t\t}' ), MENTOR + '#wpcpm-availability', [ MENTOR_MAP ], [ 'wpcpm-availability' ] )
);

scenario(
	'and without the test of the address\'s view, an address that names a view moves again',
	[ STUDENT + '?wpcpm_view=mentor#wpcpm-module-calls' ],
	() => moved( without( source, 'VIEW_NAMED.test( String( location.search ) ) ||' ), STUDENT + '?wpcpm_view=report#wpcpm-module-calls', [ STUDENT_MAP ] )
);

scenario(
	'and without the test of the address itself, a map that names the page\'s own address replaces it with itself',
	[ STUDENT + '#wpcpm-module-calls' ],
	() => moved( without( source, 'String( location.href ).split( \'#\' )[ 0 ] === target ||' ), STUDENT + '#wpcpm-module-calls', [ printed( { 'wpcpm-module-calls': STUDENT } ) ] )
);

console.log( ran + ' scenarios, ' + failed + ' differ' );
process.exit( failed ? 1 : 0 );
