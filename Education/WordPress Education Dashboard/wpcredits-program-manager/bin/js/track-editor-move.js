'use strict';
/*
 * assets/js/track-editor.js, run in node: what the page does with the answer to a question move.
 *
 *   php bin/test-track-builder.php
 *
 * which runs this file the way bin/test-dashboard-switcher.php runs bin/js/switcher-filter.js:
 *
 *   node bin/js/track-editor-move.js <path to track-editor.js>
 *
 * The script is run on a stand-in for the page: a small tree of elements that keep attributes,
 * classes, children and listeners, and a fetch the harness answers by hand. The page is a track's
 * with its property form's hidden revision field and three questions of one group.
 *
 * Five scenarios: a kept move writes the answer's revision into the property form (so the next
 * Save of the page is not stale); a move whose request fails on the network puts the kept order back
 * and says the move could not be sent; a refused move still says it was not saved; the presses still waiting behind a refused
 * one are not sent; and a page with no property form takes a kept move without a word.
 *
 * Given a second path, the scenarios are others, on a page as the plugin draws it: the markup of
 * the dashboard's Questions page as a tree in JSON (tag, attrs, children), which
 * bin/test-track-questions-view.php writes:
 *
 *   node bin/js/track-editor-move.js <path to track-editor.js> <path to the page's tree>
 *
 * With `rows` after that, the scenarios are about the headings between the questions, on the page that
 * bin/test-track-rows.php writes: each heading goes with the question that carries it.
 *
 * Prints `ok   <scenario>` or `FAIL <scenario>` with what was expected and what happened, then a
 * summary line, and exits 1 when any scenario differs.
 */
const fs = require( 'fs' );
const path = require( 'path' );
const vm = require( 'vm' );

const SCRIPT = path.resolve( process.argv[ 2 ] || path.join( __dirname, '..', '..', 'assets', 'js', 'track-editor.js' ) );
const PAGE = process.argv[ 3 ] ? JSON.parse( fs.readFileSync( process.argv[ 3 ], 'utf8' ) ) : null;
const ROWS = 'rows' === process.argv[ 4 ];
const UNSENT = 'The move could not be sent. The questions are back in the order last saved.';
const REFUSED = 'The move was not saved. The question is back where it was.';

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

/* ---- The page ---- */

class Element {
	constructor( tag, attrs ) {
		this.tagName = tag.toUpperCase();
		this.attrs = Object.assign( {}, attrs || {} );
		this.id = this.attrs.id || '';
		this.className = this.attrs.class || '';
		this.name = this.attrs.name || '';
		this.value = this.attrs.value || '';
		this.disabled = false;
		this.hidden = undefined !== this.attrs.hidden;
		this.textContent = '';
		this.children = [];
		this.parentNode = null;
		this.listeners = {};
	}

	get firstChild() {
		return this.children[ 0 ] || null;
	}

	append( child ) {
		child.parentNode = this;
		this.children.push( child );

		return child;
	}

	all() {
		const out = [];
		const walk = ( node ) => {
			node.children.forEach( ( child ) => {
				out.push( child );
				walk( child );
			} );
		};

		walk( this );

		return out;
	}

	matches( selector ) {
		return selector.split( ',' ).some( ( part ) => {
			const text = part.trim();

			if ( 'button:not([disabled])' === text ) {
				return 'BUTTON' === this.tagName && ! this.disabled;
			}

			if ( 'input[name="wpcpm_track_revision"]' === text ) {
				return 'INPUT' === this.tagName && 'wpcpm_track_revision' === this.name;
			}

			if ( '.' === text[ 0 ] ) {
				return this.className.split( ' ' ).indexOf( text.slice( 1 ) ) !== -1;
			}

			return this.tagName === text.toUpperCase();
		} );
	}

	closest( selector ) {
		let node = this;

		while ( node ) {
			if ( node.matches && node.matches( selector ) ) {
				return node;
			}

			node = node.parentNode;
		}

		return null;
	}

	querySelectorAll( selector ) {
		return this.all().filter( ( node ) => node.matches( selector ) );
	}

	querySelector( selector ) {
		return this.querySelectorAll( selector )[ 0 ] || null;
	}

	contains( node ) {
		return node === this || this.all().indexOf( node ) !== -1;
	}

	insertBefore( node, reference ) {
		if ( node.parentNode ) {
			node.parentNode.children.splice( node.parentNode.children.indexOf( node ), 1 );
		}

		this.children.splice( reference ? this.children.indexOf( reference ) : this.children.length, 0, node );
		node.parentNode = this;

		return node;
	}

	removeChild( node ) {
		this.children.splice( this.children.indexOf( node ), 1 );
		node.parentNode = null;
	}

	appendChild( node ) {
		return this.insertBefore( node, null );
	}

	addEventListener( type, listener ) {
		( this.listeners[ type ] = this.listeners[ type ] || [] ).push( listener );
	}

	getAttribute( name ) {
		return Object.prototype.hasOwnProperty.call( this.attrs, name ) ? this.attrs[ name ] : null;
	}

	setAttribute( name, value ) {
		this.attrs[ name ] = value;
	}

	focus() {}
}

/**
 * The page the script runs on, and the means to press an arrow on it.
 *
 * @param {string}  source   The script.
 * @param {boolean} withForm Whether the property form's hidden revision field is on the page.
 * @return {object}
 */
function build( source, withForm ) {
	const page = { posted: [], answers: [], loaded: 0 };
	const document = new Element( 'html' );
	const body = document.append( new Element( 'body' ) );
	const pairs = {};
	const columns = [ 'Slack name', 'Your blog', 'Your team' ];
	const ready = [];

	document.activeElement = body;
	document.createElement = ( tag ) => new Element( tag );
	document.createComment = () => new Element( '#comment' );
	document.contains = ( node ) => document.all().indexOf( node ) !== -1;
	document.getElementById = ( id ) => document.all().filter( ( node ) => node.id === id )[ 0 ] || null;
	document.querySelectorAll = ( selector ) => document.all().filter( ( node ) => node.matches( selector ) );
	document.querySelector = ( selector ) => document.querySelectorAll( selector )[ 0 ] || null;
	document.addEventListener = ( type, listener ) => {
		if ( 'DOMContentLoaded' === type ) {
			ready.push( listener );
		}
	};

	if ( withForm ) {
		body.append( new Element( 'input', { type: 'hidden', id: 'wpcpm-track-revision', name: 'wpcpm_track_revision', value: '2026-11-01 10:00:00' } ) );
	}

	const plant = ( parent, node ) => {
		const element = parent.append( new Element( node.tag, node.attrs ) );

		node.children.forEach( ( child ) => plant( element, child ) );

		// A list holds the option that is marked, or its first.
		if ( 'SELECT' === element.tagName ) {
			const options = element.querySelectorAll( 'option' );
			const marked = options.filter( ( option ) => null !== option.getAttribute( 'selected' ) )[ 0 ] || options[ 0 ];

			element.value = marked ? marked.value : '';
		}
	};

	if ( PAGE ) {
		PAGE.children.forEach( ( node ) => plant( body, node ) );
		body.querySelectorAll( '.wpcpm-question' ).forEach( ( row ) => {
			pairs[ row.getAttribute( 'data-wpcpm-column' ) ] = {
				form: row.querySelector( '.wpcpm-question__mover' ),
				up: row.querySelector( '.wpcpm-question__move--up' ),
				down: row.querySelector( '.wpcpm-question__move--down' ),
			};
		} );
	}

	const list = PAGE ? body.querySelector( '.wpcpm-questions' ) : body.append( new Element( 'div', { class: 'wpcpm-questions' } ) );

	( PAGE ? [] : columns ).forEach( ( column ) => {
		const row = list.append( new Element( 'div', { class: 'wpcpm-question', 'data-wpcpm-group': 'project', 'data-wpcpm-column': column } ) );
		const form = row.append( new Element( 'form', { class: 'wpcpm-question__mover', action: 'https://example.test/wp-admin/admin-post.php', 'data-wpcpm-refused': REFUSED, 'data-wpcpm-unsent': UNSENT } ) );

		form.append( new Element( 'input', { type: 'hidden', name: 'wpcpm_question', value: column } ) );
		pairs[ column ] = { form };

		[ 'up', 'down' ].forEach( ( direction ) => {
			pairs[ column ][ direction ] = form.append( new Element( 'button', {
				class: 'wpcpm-question__move wpcpm-question__move--' + direction,
				name: 'wpcpm_direction',
				value: direction,
				'data-wpcpm-moved': column + ' moved ' + direction + '.',
			} ) );
		} );
	} );

	const sandbox = {
		window: { fetch: true, FormData: true, location: { reload: () => page.loaded++ } },
		document,
		FormData: function ( form ) {
			this.entries = form.all().filter( ( node ) => node.name && -1 !== [ 'INPUT', 'SELECT', 'TEXTAREA' ].indexOf( node.tagName ) ).map( ( node ) => [ node.name, node.value ] );
			this.has = ( name ) => this.entries.some( ( entry ) => name === entry[ 0 ] );
			this.forEach = ( each ) => this.entries.slice().forEach( ( entry ) => each( entry[ 1 ], entry[ 0 ] ) );
			this.append = ( name, value ) => {
				this.entries.push( [ name, value ] );
			};
		},
		fetch: ( url, options ) => {
			const answer = page.answers.shift() || { ok: false };

			page.posted.push( options.body.entries );

			if ( answer.meanwhile ) {
				answer.meanwhile();
			}

			if ( answer.reject ) {
				return Promise.reject( new TypeError( 'Failed to fetch' ) );
			}

			return Promise.resolve( {
				ok: answer.ok,
				redirected: false,
				json: () => Promise.resolve( answer.ok ? { success: true, data: { order: answer.order, revision: answer.revision } } : { success: false, data: { message: '', reload: true === answer.reload } } ),
			} );
		},
	};

	vm.runInNewContext( source, sandbox );
	ready.forEach( ( listener ) => listener() );

	return {
		page,
		order: () => list.querySelectorAll( '.wpcpm-question' ).map( ( row ) => row.getAttribute( 'data-wpcpm-column' ) ),
		revision: () => ( document.getElementById( 'wpcpm-track-revision' ) || { value: null } ).value,
		// The revision each request carried, in the order they were sent, and how often the page was loaded anew.
		sent: () => page.posted.map( ( entries ) => entries.filter( ( entry ) => 'wpcpm_track_revision' === entry[ 0 ] ).map( ( entry ) => entry[ 1 ] )[ 0 ] ),
		loaded: () => page.loaded,
		// What the requests carried under a name, one list for each.
		carried: ( name ) => page.posted.map( ( entries ) => entries.filter( ( entry ) => name === entry[ 0 ] ).map( ( entry ) => entry[ 1 ] ) ),
		byId: ( id ) => document.getElementById( id ),
		// The place after a question, as the list of places names it: its mark and its group.
		placeAfter: ( column ) => {
			const row = list.querySelectorAll( '.wpcpm-question' ).filter( ( one ) => column === one.getAttribute( 'data-wpcpm-column' ) )[ 0 ];

			return row.id.replace( 'wpcpm-question-', 'after-' ) + '-' + row.getAttribute( 'data-wpcpm-group' );
		},
		// The lines of the list, top to bottom: a question as its column, a heading that is shown as `=`, one that is not as `-`,
		// each with the column of the question that carries it.
		lines: () => list.all().filter( ( node ) => node.matches( '.wpcpm-question, .wpcpm-questions__heading' ) ).map( ( node ) => {
			const column = node.getAttribute( 'data-wpcpm-column' );
			const carries = ( id ) => list.querySelectorAll( '.wpcpm-question' ).filter( ( row ) => row.id === id )[ 0 ].getAttribute( 'data-wpcpm-column' );

			return column || ( node.hidden ? '- ' : '= ' ) + carries( node.id.replace( 'wpcpm-heading-', 'wpcpm-question-' ) );
		} ),
		// The reader follows "Add a question here" of the heading a question carries: whether the script took the press.
		here: ( column ) => {
			const row = list.querySelectorAll( '.wpcpm-question' ).filter( ( one ) => column === one.getAttribute( 'data-wpcpm-column' ) )[ 0 ];
			const link = document.getElementById( row.id.replace( 'wpcpm-question-', 'wpcpm-heading-' ) ).querySelector( 'a' );
			let taken = false;

			list.listeners.click[ 0 ]( { target: link, button: 0, preventDefault: () => { taken = true; } } );

			return taken;
		},
		// The reader follows a link of the lessons' fold: whether the script took the press for its own.
		follow: ( words, held ) => {
			const fold = document.getElementById( 'wpcpm-questions-lessons' );
			const link = fold.all().filter( ( node ) => 'A' === node.tagName && -1 !== ( node.getAttribute( 'href' ) || '' ).indexOf( words ) )[ 0 ];
			let taken = false;

			fold.listeners.click[ 0 ]( Object.assign( { target: link, button: 0, preventDefault: () => { taken = true; } }, held || {} ) );

			return taken;
		},
		// The notice above the list, and what the live region says.
		notice: () => {
			const found = body.querySelector( '.wpcpm-questions__refused' );

			return found ? found.firstChild.textContent : null;
		},
		// How that notice looks: the classes it wears beside its own.
		look: () => {
			const found = body.querySelector( '.wpcpm-questions__refused' );

			return found ? found.className : null;
		},
		live: () => body.children.filter( ( node ) => 'P' === node.tagName )[ 0 ].textContent,
		// One more answer of the server, for a request no press of the reader's asked for.
		answer: ( answer ) => page.answers.push( answer ),
		// The reader presses an arrow, the request is answered, and the answer is handled.
		press: ( column, direction, answer ) => {
			const button = pairs[ column ][ direction ];

			if ( answer ) {
				page.answers.push( answer );
			}

			button.disabled = false;
			pairs[ column ].form.listeners.submit[ 0 ]( { submitter: button, preventDefault() {} } );

			return new Promise( ( resolve ) => setTimeout( resolve, 5 ) );
		},
	};
}

const source = fs.existsSync( SCRIPT ) ? fs.readFileSync( SCRIPT, 'utf8' ) : '';

( async () => {
	if ( PAGE && ROWS ) {
		const drawn = [ 'Alone', '= One', 'One', 'Two', '= Three', 'Three', '- Four', 'Four', '= Five', 'Five' ];
		const answer = { ok: true, order: [], revision: '2026-12-31 09:30:00' };
		const kept = ( ...order ) => Object.assign( {}, answer, { order } );

		await scenario( 'the headings stay as the page was drawn while nothing is moved', drawn, async () => build( source, false ).lines() );

		await scenario(
			'a heading goes with the question that carries it, up and down',
			[
				[ 'Alone', 'Two', '= One', 'One', '= Three', 'Three', '- Four', 'Four', '= Five', 'Five' ],
				[ '= One', 'One', 'Alone', 'Two', '= Three', 'Three', '- Four', 'Four', '= Five', 'Five' ],
			],
			async () => {
				const down = build( source, false );
				const up = build( source, false );

				await down.press( 'One', 'down', kept( 'Alone', 'Two', 'One', 'Three', 'Four', 'Five' ) );
				await up.press( 'One', 'up', kept( 'One', 'Alone', 'Two', 'Three', 'Four', 'Five' ) );

				return [ down.lines(), up.lines() ];
			}
		);

		await scenario(
			'a subheading is shown over the first question that has it, whichever that is',
			[ 'Alone', '= One', 'One', 'Two', '= Four', 'Four', '- Three', 'Three', '= Five', 'Five' ],
			async () => {
				const world = build( source, false );

				await world.press( 'Four', 'up', kept( 'Alone', 'One', 'Two', 'Four', 'Three', 'Five' ) );

				return world.lines();
			}
		);

		await scenario(
			'a refused move puts the headings back too',
			drawn,
			async () => {
				const world = build( source, false );

				await world.press( 'One', 'down', { ok: false } );

				return world.lines();
			}
		);

		await scenario(
			'Add a question here chooses the place behind the last question under the heading, as the rows stand now, and keeps what is typed',
			{ taken: true, place: true, drawn: '', typed: 'Typed already', focus: true, then: true },
			async () => {
				const world = build( source, false );
				const box = world.byId( 'wpcpm_add_label' );
				const place = ( column ) => world.byId( 'wpcpm_add_place' ).value === world.placeAfter( column );
				let focus = false;

				box.value = 'Typed already';
				box.focus = () => { focus = true; };

				const got = { taken: world.here( 'One' ), place: place( 'Two' ), drawn: world.byId( 'wpcpm_add_place_drawn' ).value, typed: box.value, focus };

				await world.press( 'Two', 'up', kept( 'Alone', 'Two', 'One', 'Three', 'Four', 'Five' ) );
				world.here( 'One' );
				got.then = place( 'One' );

				return got;
			}
		);

		console.log( ran + ' scenarios, ' + failed + ' differ' );
		process.exit( failed ? 1 : 0 );
	}

	if ( PAGE ) {
		const order = build( source, false ).order();
		const swapped = [ order[ 1 ], order[ 0 ] ].concat( order.slice( 2 ) );

		await scenario(
			'on the page as drawn, a move takes the row down one place and says so, with no notice',
			{ order: swapped, notice: null },
			async () => {
				const world = build( source, false );

				await world.press( order[ 0 ], 'down', { ok: true, order: swapped, revision: '2026-12-31 09:30:00' } );

				return { order: world.order(), notice: world.notice() };
			}
		);

		await scenario(
			'on the page as drawn, a refused move puts the row back and says it in the dashboard\'s own message',
			{ order, notice: REFUSED, look: 'wpcpm-dashboard__message wpcpm-dashboard__message--error is-error wpcpm-questions__refused' },
			async () => {
				const world = build( source, false );

				await world.press( order[ 0 ], 'down', { ok: false } );

				return { order: world.order(), notice: world.notice(), look: world.look() };
			}
		);

		await scenario(
			'on the page as drawn, two quick presses are sent one after the other, the second with the revision the first was answered with',
			[ true, '2026-12-31 09:31:00', '2026-12-31 09:32:00' ],
			async () => {
				const world = build( source, false );
				const first = world.press( order[ 0 ], 'down', { ok: true, order: swapped, revision: '2026-12-31 09:31:00' } );
				const second = world.press( order[ 0 ], 'up', { ok: true, order, revision: '2026-12-31 09:32:00' } );

				await Promise.all( [ first, second ] );
				await world.press( order[ 0 ], 'down', { ok: true, order: swapped, revision: '2026-12-31 09:33:00' } );

				return [ 'string' === typeof world.sent()[ 0 ] && '' !== world.sent()[ 0 ] ].concat( world.sent().slice( 1 ) );
			}
		);

		await scenario(
			'on the page as drawn, asking about a lesson chooses it in the form above, keeps what is typed there and goes to its first box',
			{ taken: true, lesson: '903', typed: 'Typed already', focus: true, other: false },
			async () => {
				const world = build( source, false );
				const box = world.byId( 'wpcpm_add_label' );
				let focus = false;

				box.value = 'Typed already';
				box.focus = () => { focus = true; };

				const taken = world.follow( 'wpcpm_lesson=903' );

				return { taken, lesson: world.byId( 'wpcpm_add_lesson' ).value, typed: box.value, focus, other: world.follow( 'wpcpm_lesson=903', { metaKey: true } ) };
			}
		);

		await scenario(
			'on the page as drawn, the list of places goes along with a move, the end of the group stays the end, and a place that was chosen stays chosen',
			{ before: true, moved: true, value: true, drawn: true, chosen: true, back: true },
			async () => {
				const world = build( source, false );
				const list = world.byId( 'wpcpm_add_place' );
				const drawn = world.byId( 'wpcpm_add_place_drawn' );
				const last = order[ order.length - 1 ];
				const place = world.placeAfter;
				const listed = () => list.querySelectorAll( 'option' ).map( ( option ) => option.value ).filter( ( value ) => -1 !== order.map( place ).indexOf( value ) );
				const same = ( one, other ) => JSON.stringify( one ) === JSON.stringify( other );
				const got = { before: same( listed(), order.map( place ) ) && list.value === place( last ) };
				const up = order.slice( 0, -2 ).concat( [ last, order[ order.length - 2 ] ] );

				await world.press( last, 'up', { ok: true, order: up, revision: '2026-12-31 09:30:00' } );
				got.moved = same( listed(), up.map( place ) );
				got.value = list.value === place( up[ up.length - 1 ] );
				got.drawn = drawn.value === list.value;

				list.value = place( order[ 0 ] );
				await world.press( last, 'down', { ok: true, order, revision: '2026-12-31 09:31:00' } );
				got.chosen = list.value === place( order[ 0 ] );
				await world.press( order[ 0 ], 'down', { ok: false } );
				got.back = same( listed(), order.map( place ) );

				return got;
			}
		);

		await scenario(
			'on the page as drawn, a move from an older page loads the page anew, and sends nothing after it',
			{ loaded: 1, sent: 1 },
			async () => {
				const world = build( source, false );
				const first = world.press( order[ 0 ], 'down', { ok: false, reload: true } );
				const second = world.press( order[ 0 ], 'up', { ok: true, order, revision: '2026-12-31 09:32:00' } );

				await Promise.all( [ first, second ] );

				return { loaded: world.loaded(), sent: world.sent().length };
			}
		);

		await scenario(
			'on the page as drawn, what is typed in Add a question goes with a move, and what is typed while it is on its way too, before the page is loaded anew',
			{ loaded: 1, label: [ [ 'Typed already' ], [ 'Typed already, and more' ] ], asked: [ [ order[ 0 ] ], [ order[ 0 ] ] ], action: [ [ 'wpcpm_question_move' ], [ 'wpcpm_question_move' ] ], group: [ [ 'onboarding' ], [ 'onboarding' ] ] },
			async () => {
				const world = build( source, false );
				const box = world.byId( 'wpcpm_add_label' );

				box.value = 'Typed already';

				const pressed = world.press( order[ 0 ], 'down', { ok: false, reload: true, meanwhile: () => { box.value = 'Typed already, and more'; } } );

				world.answer( { ok: false, reload: true } );
				await pressed;

				return { loaded: world.loaded(), label: world.carried( 'wpcpm_label' ), asked: world.carried( 'wpcpm_question' ), action: world.carried( 'action' ), group: world.carried( 'wpcpm_add_group' ) };
			}
		);

		await scenario(
			'on the page as drawn, the presses waiting behind a refused one are not sent, the order is the saved one, and the next press is sent',
			{ sent: 1, order, notice: REFUSED, then: 2, last: swapped, clear: null },
			async () => {
				const world = build( source, false );
				const first = world.press( order[ 0 ], 'down', { ok: false } );
				const second = world.press( order[ 0 ], 'down' );
				const third = world.press( order[ 2 ], 'up' );

				await Promise.all( [ first, second, third ] );

				const was = { sent: world.sent().length, order: world.order(), notice: world.notice() };

				await world.press( order[ 0 ], 'down', { ok: true, order: swapped, revision: '2026-12-31 09:33:00' } );

				return Object.assign( was, { then: world.sent().length, last: world.order(), clear: world.notice() } );
			}
		);

		console.log( ran + ' scenarios, ' + failed + ' differ' );
		process.exit( failed ? 1 : 0 );
	}

	await scenario(
		'a move\'s answer writes the new revision into the property form',
		{ order: [ 'Your blog', 'Slack name', 'Your team' ], revision: '2026-11-06 09:30:00', notice: null },
		async () => {
			const world = build( source, true );

			await world.press( 'Slack name', 'down', { ok: true, order: [ 'Your blog', 'Slack name', 'Your team' ], revision: '2026-11-06 09:30:00' } );

			return { order: world.order(), revision: world.revision(), notice: world.notice() };
		}
	);

	await scenario(
		'a question move whose request fails puts the kept order back and says the move could not be sent',
		{ order: [ 'Your blog', 'Slack name', 'Your team' ], notice: UNSENT, live: UNSENT, revision: '2026-11-06 09:30:00' },
		async () => {
			const world = build( source, true );

			await world.press( 'Slack name', 'down', { ok: true, order: [ 'Your blog', 'Slack name', 'Your team' ], revision: '2026-11-06 09:30:00' } );
			await world.press( 'Your team', 'up', { reject: true } );

			return { order: world.order(), notice: world.notice(), live: world.live(), revision: world.revision() };
		}
	);

	await scenario(
		'and a move that was refused still says it was not saved, and leaves the revision as it was',
		{ order: [ 'Slack name', 'Your blog', 'Your team' ], notice: REFUSED, revision: '2026-11-01 10:00:00' },
		async () => {
			const world = build( source, true );

			await world.press( 'Slack name', 'down', { ok: false } );

			return { order: world.order(), notice: world.notice(), revision: world.revision() };
		}
	);

	await scenario(
		'a press waiting behind one that got no answer is not sent: the page is back in the order last saved, and says so',
		{ order: [ 'Slack name', 'Your blog', 'Your team' ], notice: UNSENT, revision: '2026-11-01 10:00:00', sent: 1 },
		async () => {
			const world = build( source, true );

			// Both arrows are pressed before the first is answered: the second was chosen on an order the server never kept.
			const first = world.press( 'Slack name', 'down', { reject: true } );
			const second = world.press( 'Your team', 'up' );

			await Promise.all( [ first, second ] );

			return { order: world.order(), notice: world.notice(), revision: world.revision(), sent: world.sent().length };
		}
	);

	await scenario(
		'a page with no property form takes a kept move without a word',
		{ order: [ 'Your blog', 'Slack name', 'Your team' ], revision: null, notice: null },
		async () => {
			const world = build( source, false );

			await world.press( 'Slack name', 'down', { ok: true, order: [ 'Your blog', 'Slack name', 'Your team' ], revision: '2026-11-06 09:30:00' } );

			return { order: world.order(), revision: world.revision(), notice: world.notice() };
		}
	);

	console.log( ran + ' scenarios, ' + failed + ' differ' );
	process.exit( failed ? 1 : 0 );
} )();
