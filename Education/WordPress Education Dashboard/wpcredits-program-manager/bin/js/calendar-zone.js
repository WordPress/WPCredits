'use strict';
/*
 * assets/js/calendar.js, run in node: the student's "Show times in" select and the hint under it (Scan release 2,
 * CARD-06).
 *
 *   php bin/test-call-zone.php
 *
 * which runs this file as:
 *
 *   node bin/js/calendar-zone.js <path to calendar.js> [<the zone form the PHP suite drew>]
 *
 * The select always shows the zone the slots below are drawn in. For a student with no saved zone whose device
 * names another one PHP knows, the script fills the hint in with both zones and puts the device's zone on the
 * hint's one button, which posts the zone form with it; the select is not touched. The page is a stand-in built
 * from the PHP suite's markup when it is given, so the attributes the script reads are the ones PHP prints.
 *
 * Prints `ok   <scenario>` or `FAIL <scenario>`, then "N scenarios, M differ", and exits 1 when any differs.
 */
const fs = require( 'fs' );
const path = require( 'path' );
const vm = require( 'vm' );

const SCRIPT = path.resolve( process.argv[ 2 ] || path.join( __dirname, '..', '..', 'assets', 'js', 'calendar.js' ) );
const PRINTED = process.argv[ 3 ] || '';
const PRINTED_OFFSET = process.argv[ 4 ] || '';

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

/** One element of the stand-in: its attributes, its text, its children. */
function el( attrs, text, kids ) {
	const node = {
		attrs: Object.assign( {}, attrs ),
		textContent: text || '',
		value: ( attrs && attrs.value ) || '',
		hidden: !! ( attrs && Object.prototype.hasOwnProperty.call( attrs, 'hidden' ) ),
		children: kids || [],
		getAttribute( name ) {
			return Object.prototype.hasOwnProperty.call( this.attrs, name ) ? this.attrs[ name ] : null;
		},
		setAttribute( name, value ) {
			this.attrs[ name ] = String( value );
		},
		all() {
			return this.children.reduce( ( out, kid ) => out.concat( [ kid ], kid.all() ), [] );
		},
		querySelector( selector ) {
			const name = selector.replace( /^\[|\]$/g, '' );

			return this.all().find( ( kid ) => null !== kid.getAttribute( name ) ) || null;
		},
	};

	return node;
}

/** Read the PHP suite's zone form into the stand-in: the select, its options, the hint and its two parts. */
function fromMarkup( html ) {
	const attrsOf = ( tag ) => {
		const out = {};

		tag.replace( /([a-z-]+)(?:="([^"]*)")?/g, ( all, name, value ) => {
			out[ name ] = undefined === value ? '' : value.replace( /&#039;/g, '\'' ).replace( /&quot;/g, '"' ).replace( /&amp;/g, '&' );
		} );

		return out;
	};
	const selectTag = html.match( /<select ([^>]*)>/ );
	const options = [];

	html.replace( /<option value="([^"]*)"( selected(?:='selected')?)?>([^<]*)<\/option>/g, ( all, value, chosen, label ) => {
		options.push( { value, label, chosen: !! chosen } );
	} );

	const formTag = html.match( /<form ([^>]*)>/ );
	const hintTag = html.match( /<(?:span|div) ([^>]*data-wpcpm-zone-hint[^>]*)>/ );
	const textTag = html.match( /<span ([^>]*data-wpcpm-zone-text[^>]*)>/ );
	const saveTag = html.match( /<button ([^>]*data-wpcpm-zone-save[^>]*)>([^<]*)<\/button>/ );

	return {
		form: formTag ? attrsOf( formTag[ 1 ] ) : null,
		select: selectTag ? attrsOf( selectTag[ 1 ] ) : null,
		options,
		hint: hintTag ? attrsOf( hintTag[ 1 ] ) : null,
		text: textTag ? attrsOf( textTag[ 1 ] ) : null,
		save: saveTag ? Object.assign( attrsOf( saveTag[ 1 ] ), { label: saveTag[ 2 ] } ) : null,
	};
}

/**
 * Run the script on a page: `drawn` is the zone the select was drawn with, `device` what the browser names,
 * `hinted` whether PHP printed the hint (only for a student with no saved zone).
 */
function run( drawn, device, hinted, parts ) {
	const markup = parts || {
		select: { 'data-wpcpm-zone': drawn, 'data-wpcpm-zone-label': drawn.replace( '/', ' / ' ) },
		options: [ 'UTC', 'Europe/Warsaw', 'America/Chicago' ].map( ( value ) => ( { value, label: value.replace( '/', ' / ' ), chosen: value === drawn } ) ),
		hint: { 'data-wpcpm-zone-hint': '', hidden: '' },
		text: { 'data-wpcpm-zone-text': '', 'data-wpcpm-words': 'Your device is set to %1$s, and the times here are in %2$s.' },
		save: { 'data-wpcpm-zone-save': '', name: 'timezone', value: '', 'data-wpcpm-words': 'Show times in %s', label: 'Use my device\'s timezone' },
	};
	const select = el( markup.select );
	const chosen = markup.options.find( ( o ) => o.chosen ) || markup.options[ 0 ];

	select.options = markup.options.map( ( o ) => el( { value: o.value }, o.label ) );
	select.value = parts ? chosen.value : drawn;

	const text = hinted && markup.text ? el( markup.text ) : null;
	const save = hinted && markup.save ? el( markup.save, markup.save.label ) : null;
	const hint = hinted && markup.hint ? el( markup.hint, '', [ text, save ].filter( Boolean ) ) : null;
	const page = [ select ].concat( hint ? [ hint ] : [] );

	const document = {
		readyState: 'complete',
		querySelector( selector ) {
			const name = selector.replace( /^\[|\]$/g, '' );
			const all = page.reduce( ( out, node ) => out.concat( [ node ], node.all() ), [] );

			return all.find( ( node ) => null !== node.getAttribute( name ) ) || null;
		},
		getElementById() {
			return null;
		},
	};
	const Intl = { DateTimeFormat: () => ( { resolvedOptions: () => ( { timeZone: device } ) } ) };

	vm.runInNewContext( fs.readFileSync( SCRIPT, 'utf8' ), { document, Intl, window: {} } );

	return {
		select: select.value,
		hint: hint ? ! hint.hidden : null,
		words: text ? text.textContent : null,
		button: save ? [ save.value, save.textContent, save.getAttribute( 'name' ) ] : null,
	};
}

scenario(
	'a student with no saved zone whose device is elsewhere: the select stays on the zone the slots are in',
	'UTC',
	() => run( 'UTC', 'Europe/Warsaw', true ).select
);

scenario(
	'and the hint opens, naming both zones, with one button that posts the device\'s zone as the timezone',
	{ hint: true, words: 'Your device is set to Europe / Warsaw, and the times here are in UTC.', button: [ 'Europe/Warsaw', 'Show times in Europe / Warsaw', 'timezone' ] },
	() => {
		const got = run( 'UTC', 'Europe/Warsaw', true );

		return { hint: got.hint, words: got.words, button: got.button };
	}
);

scenario(
	'a device in the zone already shown: nothing opens and nothing changes',
	{ select: 'UTC', hint: false, words: '', button: [ '', 'Use my device\'s timezone', 'timezone' ] },
	() => run( 'UTC', 'UTC', true )
);

scenario(
	'a device zone PHP does not list: nothing is offered',
	{ select: 'UTC', hint: false },
	() => {
		const got = run( 'UTC', 'Mars/Olympus_Mons', true );

		return { select: got.select, hint: got.hint };
	}
);

scenario(
	'a student who chose a zone gets no hint from PHP, and the script changes nothing',
	{ select: 'America/Chicago', hint: null, words: null, button: null },
	() => run( 'America/Chicago', 'Europe/Warsaw', false )
);

if ( PRINTED ) {
	scenario(
		'the zone form PHP draws: the select stays as drawn, and the hint\'s button carries the device\'s zone',
		{ select: 'UTC', hint: true, button: [ 'Europe/Warsaw', 'Show times in Europe / Warsaw', 'timezone' ] },
		() => {
			const got = run( 'UTC', 'Europe/Warsaw', true, fromMarkup( PRINTED ) );

			return { select: got.select, hint: got.hint, button: got.button };
		}
	);
}

if ( PRINTED ) {
	// The review's fix pass. assets/js/forms.js guards the zone form: it keeps a pressed button's label in
	// `data-wpcpm-label`, and when the page comes back from the browser's cache it writes that attribute back over
	// every button of the form that carries one. The hint's button holds the words this script fills in, so those
	// words must sit in an attribute the forms script does not own, or a Back writes "Show times in %s" on it. Run
	// through the forms script itself, on the form PHP drew, after this script labeled the button.
	scenario(
		'the zone form PHP draws, sent with its own button and shown again from the browser\'s cache: the hint\'s button still reads the zone it offered',
		{ sent: '1', back: 'Show times in Europe / Warsaw' },
		() => {
			const harness = require( './forms-harness/run.js' );
			const printed = fromMarkup( PRINTED );
			const labeled = run( 'UTC', 'Europe/Warsaw', true, printed ).button[ 1 ];
			const attrs = Object.assign( {}, printed.save );

			delete attrs.label;
			harness.reset();

			const form = harness.mk( 'form', printed.form );
			const use = harness.mk( 'button', { type: 'submit' } );
			const save = harness.mk( 'button', attrs );

			use.textContent = 'Use this timezone';
			save.textContent = labeled;
			form.add( use, save );

			const { log } = harness.load( path.join( path.dirname( SCRIPT ), 'forms.js' ) );

			harness.dispatch( use, 'mousedown' );
			harness.dispatch( form, 'submit', { submitter: use } );
			harness.flush( log );

			const sent = form.getAttribute( 'data-wpcpm-sent' );

			harness.pageshow( log, true );

			return { sent, back: save.textContent };
		}
	);
}

if ( PRINTED_OFFSET ) {
	// Fix round, F3: a site zone that is a raw offset, which the list does not hold. A browser shows the first option
	// when none is selected, so the script must name the zone the select says it shows, never the select's value.
	scenario(
		'the zone form PHP draws for a raw offset: the hint names the offset as the zone the times are in',
		{ select: '+05:45', words: 'Your device is set to Europe / Warsaw, and the times here are in +05:45.' },
		() => {
			const got = run( '+05:45', 'Europe/Warsaw', true, fromMarkup( PRINTED_OFFSET ) );

			return { select: got.select, words: got.words };
		}
	);
}

console.log( '\n' + ran + ' scenarios, ' + failed + ' differ' );
process.exit( failed ? 1 : 0 );
