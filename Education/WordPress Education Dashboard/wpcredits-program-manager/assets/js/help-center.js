/**
 * The Help Center's store (design of 14 December 2026): the floating button opens and closes the panel, Escape and
 * Close shut it and give focus back to the button, opening moves focus to the panel's title, and the first open is
 * noted once for the account, so the button stops pulsing. The search asks the guide search 250 ms after the last
 * key, drops an answer to words since changed, and draws each snippet as text with the words found marked. The
 * AI Mentor view fetches the account's card once a page, adds it and hands it to the AI Mentor's own script
 * (`window.wpcpmTutorMount()`); on a page already showing the card, the AI Mentor button takes the person there.
 *
 * The server draws the panel and prints the state (`WPCPM_Help_Center::state()`); every value is plain, so the
 * server's directives and the browser's read the same thing. Nothing here builds markup from a string.
 */
import { store, getContext, getElement } from '@wordpress/interactivity';

/**
 * What a route answers, or null when it failed.
 *
 * @param {string} url    The route.
 * @param {Object} init   fetch()'s options.
 * @param {string} nonce  The REST nonce.
 * @return {Promise<{status: number, body: Object|null}>} The status, and the parsed body or null.
 */
async function call( url, init, nonce ) {
	try {
		const response = await window.fetch( url, {
			credentials: 'same-origin',
			...init,
			headers: { 'X-WP-Nonce': nonce, ...( init.headers || {} ) },
		} );
		let body = null;

		try {
			body = await response.json();
		} catch ( error ) {
			body = null;
		}

		return { status: response.status, body };
	} catch ( error ) {
		return { status: 0, body: null };
	}
}

/** How long the search waits after a key before it asks, in milliseconds. */
const WAIT = 250;

/**
 * A sentence with its one placeholder, `%d` or `%s`, filled.
 *
 * @param {string} sentence The sentence.
 * @param {*}      value    What goes in.
 * @return {string} The sentence.
 */
function fill( sentence, value ) {
	// A function, so what the person typed goes in as typed: a string would read `$&` and its kind as patterns.
	return String( sentence || '' ).replace( /%[ds]/, () => String( value ) );
}

/**
 * Whether an element is the More button, its menu, or inside either.
 *
 * @param {Element|null} element The element.
 * @return {boolean} Whether it is.
 */
function inMore( element ) {
	const button = document.getElementById( 'wpcpm-hc-more-button' );
	const menu = document.getElementById( 'wpcpm-hc-more' );

	return !! element && ( ( !! button && button.contains( element ) ) || ( !! menu && menu.contains( element ) ) );
}

/**
 * The route with the words in its query, whether or not it already has one (plain permalinks).
 *
 * @param {string} url   The route.
 * @param {string} words The words.
 * @return {string} The URL.
 */
function withWords( url, words ) {
	return url + ( -1 === url.indexOf( '?' ) ? '?' : '&' ) + 'q=' + encodeURIComponent( words );
}

/**
 * Focus an element once the frame in which it shows has drawn.
 *
 * @param {Element|null} element The element.
 */
function focusLater( element ) {
	if ( element ) {
		window.requestAnimationFrame( () => element.focus() );
	}
}

/** What a person can press, for the room the page keeps at its end. */
const CONTROLS = 'a[href], button, input, select, textarea, summary, [tabindex]';

/** The space kept between a control and the button, in pixels. */
const GAP = 8;

/** The button's size and its distance from the window's edges, while it has no box to measure (open on a phone). */
const BUTTON = { size: 68, edge: 20 };

/** The element the room was added to and its own inline padding, or null; and whether a measure is waiting. */
let room = null;
let roomWaiting = false;

/**
 * The page's last footer that draws a box, outside the Help Center: the site's own footer, in its own background.
 * A template part drawn as `display: contents` has no box, so the footer inside it is the one.
 *
 * @param {Element} root The Help Center.
 * @return {Element|null} The footer.
 */
function lastFooter( root ) {
	const footers = Array.from( document.querySelectorAll( 'footer' ) ).filter( ( footer ) => ! root.contains( footer ) );

	for ( let i = footers.length - 1; i >= 0; i-- ) {
		if ( 'contents' !== getComputedStyle( footers[ i ] ).display && footers[ i ].getBoundingClientRect().height > 0 ) {
			return footers[ i ];
		}
	}

	return null;
}

/**
 * Keep room at the page's end, so that scrolled to it, the button sits over nothing a person can press: measure,
 * with any room added before taken away first, where the button falls at the page's end, find the lowest control
 * under it (the Help Center's own, the toolbar's and those the browser does not show aside), and add what it takes,
 * plus a gap, to the bottom padding of the site's last footer, or, with no footer, to the Help Center's own height.
 * Nothing under it, no room.
 */
function measureRoom() {
	const root = document.querySelector( '.wpcpm-hc' );

	if ( ! root ) {
		return;
	}

	if ( room ) {
		room.element.style[ room.property ] = room.inline;
		room = null;
	}

	const html = document.documentElement;
	const height = window.innerHeight;
	const end = Math.max( html.scrollHeight, height );
	const button = document.getElementById( 'wpcpm-hc-button' );
	const link = root.querySelector( '.wpcpm-hc__button--link' );
	const drawn = [ button, link ].map( ( b ) => ( b ? b.getBoundingClientRect() : null ) ).find( ( box ) => box && box.width > 0 );
	const box = drawn || { top: height - BUTTON.edge - BUTTON.size, bottom: height - BUTTON.edge, left: html.clientWidth - BUTTON.edge - BUTTON.size, right: html.clientWidth - BUTTON.edge };
	const top = end - ( height - box.top );
	const bottom = end - ( height - box.bottom );
	const bar = document.getElementById( 'wpadminbar' );
	let need = 0;

	document.querySelectorAll( CONTROLS ).forEach( ( control ) => {
		if ( root.contains( control ) || ( bar && bar.contains( control ) ) ) {
			return;
		}

		// In a closed fold a control keeps a box where it would stand, and nobody can press it there.
		if ( control.checkVisibility && ! control.checkVisibility() ) {
			return;
		}

		const at = control.getBoundingClientRect();
		const from = at.top + window.scrollY;
		const to = at.bottom + window.scrollY;

		if ( at.width < 1 || at.height < 1 || at.right <= box.left - GAP || at.left >= box.right + GAP || to <= top - GAP || from >= bottom + GAP ) {
			return;
		}

		need = Math.max( need, Math.ceil( to + GAP - top ) );
	} );

	if ( need < 1 ) {
		return;
	}

	const footer = lastFooter( root );
	const element = footer || root;
	const property = footer ? 'paddingBottom' : 'height';
	const own = footer ? parseFloat( getComputedStyle( footer ).paddingBottom ) || 0 : 0;

	room = { element, property, inline: element.style[ property ] || '' };
	element.style[ property ] = own + need + 'px';
}

/**
 * The AI Mentor card the page itself shows, outside the panel, such as the Student Report Card's, or null.
 *
 * @return {Element|null} The card.
 */
function pageCard() {
	const host = document.getElementById( 'wpcpm-hc-mentor' );
	const card = document.querySelector( '[data-wpcpm-tutor]' );

	return card && ! ( host && host.contains( card ) ) ? card : null;
}

/**
 * Open the AI Mentor: on a page showing its card, take the person there and close the panel; else open the
 * panel's AI Mentor view, with the card fetched the first time, added and started by the AI Mentor's own script.
 * Then put the words, if any, in its box and focus it.
 *
 * @param {string} words What to put in the box, or ''.
 * @return {Generator} Steps for the Interactivity API to run.
 */
function* openMentorView( words ) {
	const own = pageCard();

	if ( own ) {
		const box = own.querySelector( '[data-wpcpm-tutor-input]' );

		state.open = false;
		state.moreOpen = false;
		own.scrollIntoView( { block: 'start' } );

		if ( box && words ) {
			box.value = words;
		}

		focusLater( box );

		return own;
	}

	state.inMentor = true;
	state.moreOpen = false;

	const host = document.getElementById( 'wpcpm-hc-mentor' );

	if ( ! host ) {
		state.mentorFailed = true;

		return null;
	}

	if ( ! state.mentorLoaded ) {
		if ( state.mentorLoading ) {
			return null;
		}

		state.mentorLoading = true;
		state.mentorFailed = false;

		const answer = yield call( state.endpoints.mentor, { method: 'GET' }, state.nonce );
		const html = 200 === answer.status && answer.body && 'string' === typeof answer.body.html ? answer.body.html : '';
		const parsed = html ? new window.DOMParser().parseFromString( html, 'text/html' ) : null;
		const card = parsed ? parsed.body.querySelector( '[data-wpcpm-tutor]' ) : null;

		state.mentorLoading = false;

		if ( ! card || 'function' !== typeof window.wpcpmTutorMount ) {
			state.mentorFailed = true;

			return null;
		}

		// The card's forms (Forget) go back to the page they were posted from: this page, not the route.
		card.querySelectorAll( 'input' ).forEach( ( field ) => {
			if ( '_wp_http_referer' === field.getAttribute( 'name' ) ) {
				field.value = window.location.pathname + window.location.search;
			}
		} );

		host.replaceChildren( card );

		// A card its script did not start would be a box and a Send that do nothing: take it away and say so.
		if ( true !== window.wpcpmTutorMount( card ) ) {
			host.replaceChildren();
			state.mentorFailed = true;

			return null;
		}

		state.mentorLoaded = true;
	}

	const card = host.querySelector( '[data-wpcpm-tutor]' );
	const box = card ? card.querySelector( '[data-wpcpm-tutor-input]' ) : null;

	if ( box && words ) {
		box.value = words;
	}

	focusLater( box );

	return card;
}

const { state, actions, callbacks } = store( 'wpcpm/help-center', {
	state: {
		// Where focus goes once the panel has drawn: 'title', 'button', 'more' or ''.
		focus: '',
	},
	actions: {
		/**
		 * The button: open the panel, or close it.
		 */
		toggle() {
			if ( state.open ) {
				actions.close();

				return;
			}

			actions.open();
		},

		/**
		 * Open the panel, move focus to its title, and note the first open once.
		 */
		open() {
			state.open = true;
			state.moreOpen = false;
			state.focus = 'title';

			if ( ! state.seen ) {
				state.seen = true;
				call( state.endpoints.seen, { method: 'POST' }, state.nonce );
			}
		},

		/**
		 * Close the panel and give focus back to the button.
		 */
		close() {
			state.open = false;
			state.moreOpen = false;
			state.focus = 'button';
		},

		/**
		 * Escape closes the More menu, then the panel; Need help?, open over it, keeps its own Escape.
		 *
		 * @param {KeyboardEvent} event The key.
		 */
		onKeydown( event ) {
			if ( 'Escape' !== event.key || ! state.open ) {
				return;
			}

			const needHelp = document.getElementById( 'wpcpm-hb-panel' );

			if ( needHelp && ! needHelp.hidden ) {
				return;
			}

			if ( state.moreOpen ) {
				state.moreOpen = false;
				state.focus = 'more';

				return;
			}

			actions.close();
		},

		/**
		 * The More menu: open or close it.
		 */
		toggleMore() {
			state.moreOpen = ! state.moreOpen;
		},

		/**
		 * A click anywhere on the page: one outside More and its menu closes the menu. Focus stays where it is.
		 *
		 * @param {MouseEvent} event The click.
		 */
		onDocumentClick( event ) {
			if ( state.moreOpen && ! inMore( event.target ) ) {
				state.moreOpen = false;
			}
		},

		/**
		 * Focus leaving More and its menu, by Tab or Shift+Tab, closes the menu. Focus going to nothing, as a click
		 * on something that takes no focus sends it in some browsers, is left to the click.
		 *
		 * @param {FocusEvent} event The focus leaving.
		 */
		moreFocusOut( event ) {
			if ( state.moreOpen && event.relatedTarget && ! inMore( event.relatedTarget ) ) {
				state.moreOpen = false;
			}
		},

		/**
		 * The search box: the words as they are typed. Under the shortest search the results go; from it, the
		 * search waits 250 ms for the next key, then asks, and shows the answer only while the words are the same.
		 *
		 * @param {InputEvent} event The input.
		 */
		*search( event ) {
			state.query = event.target.value;

			const words = state.query.trim();

			if ( words.length < state.minChars ) {
				actions.reset();

				return;
			}

			yield new Promise( ( resolve ) => window.setTimeout( resolve, WAIT ) );

			if ( state.query.trim() !== words ) {
				return;
			}

			state.loading = true;

			const answer = yield call( withWords( state.endpoints.search, words ), { method: 'GET' }, state.nonce );

			if ( state.query.trim() !== words ) {
				return;
			}

			const found = 200 === answer.status && answer.body && Array.isArray( answer.body.results ) ? answer.body.results : null;
			let ask = '';

			if ( state.aiMentor ) {
				ask = fill( state.strings.askMentor, words );
			} else if ( state.ask ) {
				ask = fill( state.strings.askProgram, words );
			}

			state.loading = false;
			state.searched = true;
			state.results = found || [];
			state.hasResults = state.results.length > 0;
			state.resultsLine = fill( 1 === state.results.length ? state.strings.resultsOne : state.strings.resultsMany, state.results.length );
			state.askLine = ask;

			if ( 429 === answer.status ) {
				state.message = state.strings.busy;
			} else if ( null === found ) {
				state.message = state.strings.failed;
			} else {
				state.message = state.hasResults ? '' : state.strings.resultsNone;
			}
		},

		/**
		 * Back to the lists: no results, no count, no ask row.
		 */
		reset() {
			state.loading = false;
			state.searched = false;
			state.results = [];
			state.hasResults = false;
			state.resultsLine = '';
			state.message = '';
			state.askLine = '';
		},

		/**
		 * Clear the search, and put focus back in the box.
		 */
		clear() {
			state.query = '';
			actions.reset();
			state.focus = 'search';
		},

		/**
		 * The ask row for an account without the AI Mentor: Need help?, which opens on the same click, gets the words.
		 */
		askProgram() {
			const input = document.getElementById( 'wpcpm-hb-panel-input' );

			if ( input ) {
				input.value = state.query.trim();
			}
		},

		/**
		 * Ask the AI Mentor: its view in the panel, or the page's own card.
		 */
		*openMentor() {
			yield* openMentorView( '' );
		},

		/**
		 * The ask row: the AI Mentor, with the words searched in its box.
		 */
		*askAbout() {
			yield* openMentorView( state.query.trim() );
		},

		/**
		 * The More menu's What the AI Mentor remembers about you: the AI Mentor, with its memory unfolded.
		 */
		*memory() {
			const card = yield* openMentorView( '' );
			const fold = card ? card.querySelector( '.wpcpm-tutor__memory' ) : null;

			if ( fold ) {
				fold.open = true;
				focusLater( fold.querySelector( 'summary' ) );
			}
		},

		/**
		 * Back from the AI Mentor view to the Help Center.
		 */
		back() {
			state.inMentor = false;
			state.moreOpen = false;
			state.focus = 'title';
		},
	},
	callbacks: {
		/**
		 * The store has started: the button becomes the toggle, in place of the plain link to the account's guide
		 * the page shows until then.
		 */
		start() {
			state.started = true;
			callbacks.makeRoom();

			// A fold's event does not bubble, so it is heard on its way down to the fold.
			document.addEventListener( 'toggle', callbacks.makeRoom, true );
		},

		/**
		 * Measure the room the page keeps at its end, once the frame has drawn: as the store starts, as the page
		 * finishes loading, as the window changes size and as a fold opens or closes.
		 */
		makeRoom() {
			if ( roomWaiting ) {
				return;
			}

			roomWaiting = true;
			window.requestAnimationFrame( () => {
				roomWaiting = false;
				measureRoom();
			} );
		},

		/**
		 * Move focus where the last action asked, once the panel has drawn: after the frame in which it shows, or the
		 * browser refuses to focus what is still hidden.
		 */
		moveFocus() {
			const target = state.focus;

			if ( ! target ) {
				return;
			}

			const ids = {
				title: 'wpcpm-hc-title',
				button: 'wpcpm-hc-button',
				more: 'wpcpm-hc-more-button',
				search: 'wpcpm-hc-search',
			};

			window.requestAnimationFrame( () => {
				const element = document.getElementById( ids[ target ] || '' );

				if ( element ) {
					element.focus();
				}
			} );

			state.focus = '';
		},

		/**
		 * A result's snippet: its parts as text, the words found in a mark each. Never markup from a string.
		 */
		snippet() {
			const { result } = getContext();
			const { ref } = getElement();

			if ( ! ref || ! result ) {
				return;
			}

			const nodes = ( result.parts || [] ).map( ( part ) => {
				if ( ! part.mark ) {
					return document.createTextNode( String( part.text ) );
				}

				const mark = document.createElement( 'mark' );

				mark.textContent = String( part.text );

				return mark;
			} );

			ref.replaceChildren( ...nodes );
		},
	},
} );

