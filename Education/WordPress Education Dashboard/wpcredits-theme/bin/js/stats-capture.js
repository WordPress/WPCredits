// bin/js/stats-capture.js
// Writes bin/fixtures/stats-<section>.html: what WPCredits-Tracker's page script prints for the input file.
// The fixtures were captured from WPCredits-Tracker 1.8.7.
// Run once, from the theme root:  LC_ALL=en_US.UTF-8 node bin/js/stats-capture.js <tracker>/assets/js/dashboard.js
'use strict';
const fs = require( 'fs' ), path = require( 'path' ), vm = require( 'vm' );
const fixtures = path.join( __dirname, '..', 'fixtures' );
const input = JSON.parse( fs.readFileSync( path.join( fixtures, 'stats-tracker-input.json' ), 'utf8' ) );
const data = input.data;
data.students = [];
data.fos.forEach( ( f ) => {
	for ( let i = 0; i < f.in_program; i++ ) { data.students.push( { fieldOfStudy: f.name === 'Unspecified' ? '' : f.name, is_graduate: false } ); }
	for ( let i = 0; i < f.graduated; i++ ) { data.students.push( { fieldOfStudy: f.name === 'Unspecified' ? '' : f.name, is_graduate: true } ); }
} );
delete data.fos;

const text = ( s ) => String( s ).replace( /&/g, '&amp;' ).replace( /</g, '&lt;' ).replace( />/g, '&gt;' );
const element = () => ( { value: '', set textContent( v ) { this.value = v; }, get innerHTML() { return text( this.value ); } } );
const keys = [ 'scale', 'growth', 'map', 'field-of-study', 'skills', 'produce', 'outcomes', 'voices' ];
const roots = keys.map( ( key ) => {
	const donut = { innerHTML: '' };
	return { key, donut, dataset: {}, innerHTML: '', getAttribute: ( n ) => ( n === 'data-wpct-section' ? key : null ), querySelector: ( s ) => ( s === '.wpct-fos' ? donut : null ) };
} );
vm.runInNewContext( fs.readFileSync( process.argv[ 2 ], 'utf8' ), {
	window: { WPCT_DATA: data, WPCT_MARKERS: input.markers, WPCT_VOICES: input.voices },
	document: { readyState: 'complete', createElement: element, querySelectorAll: () => roots, addEventListener() {} },
} );
roots.forEach( ( root ) => {
	const html = root.innerHTML.replace( '<div class="wpct-fos"></div>', '<div class="wpct-fos">' + root.donut.innerHTML + '</div>' );
	fs.writeFileSync( path.join( fixtures, 'stats-' + root.key + '.html' ), html + '\n' );
} );
