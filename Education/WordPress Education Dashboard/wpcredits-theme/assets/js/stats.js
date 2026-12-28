/*
 * The stats page's growth chart and partner map, drawn in the browser.
 *
 * The server prints each section with its own part of the figures in a data attribute (inc/stats.php,
 * blocks/stats-section/render.php). The chart's part also holds the words the chart prints, in the
 * page's language. What is drawn from it, with Chart.js and Leaflet as the theme
 * bundles them (assets/lib), is the WPCredits-Tracker's (assets/js/dashboard.js), with its options,
 * colors, tiles and popups. A library that did not arrive, or an attribute that cannot be read, leaves
 * the section's frame as it is, and a section that fails does not stop the ones after it.
 */
( function () {
	'use strict';

	// Every string that reaches a popup's markup goes through this first: institution and city names
	// are text from a form.
	function esc( value ) {
		var div = document.createElement( 'div' );
		div.textContent = String( value == null ? '' : value );
		return div.innerHTML;
	}

	function initGrowth( scope, gr ) {
		var cv = scope.querySelector( '.wpct-growth' );
		if ( ! gr || ! cv || ! gr.months || ! gr.months.length || typeof Chart === 'undefined' ) { return; }
		// The chart draws on a canvas, so it cannot read the stylesheet: the type and the
		// colors are the stylesheet's own values (Inter; ink, brand, muted; the hairline).
		var font = { family: 'Inter, -apple-system, system-ui, "Segoe UI", Roboto, "Helvetica Neue", sans-serif', size: 12 };
		var ticks = { color: '#656a71', font: font };
		var still = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
		// Nor can a canvas be translated where it is drawn: the names a tooltip gives the series and the
		// titles of the two axes are the server's words, handed over with the lists. A page that hands
		// over none is drawn all the same, with no name in a tooltip and no title on an axis.
		var words = gr.words || {};
		var axis = function ( text ) { return { display: !! text, text: text, color: '#656a71', font: font }; };
		// A series with a lower order is drawn later: the line and its points lie over the bars.
		new Chart( cv, {
			data: { labels: gr.months, datasets: [
				{ type: 'bar', label: words.joined, data: gr.joined, backgroundColor: '#3858e9', yAxisID: 'y', order: 1 },
				{ type: 'bar', label: words.graduated, data: gr.graduated, backgroundColor: '#1e1e1e', yAxisID: 'y', order: 1 },
				{ type: 'line', label: words.cumulative, data: gr.cumulative, borderColor: '#656a71', backgroundColor: '#656a71', borderWidth: 2, tension: 0.3, pointRadius: 2, yAxisID: 'y1', order: 0 }
			] },
			options: { responsive: true, maintainAspectRatio: false, animation: still ? false : undefined,
				plugins: { legend: { display: false }, tooltip: { titleFont: font, bodyFont: font } },
				scales: { x: { grid: { display: false }, ticks: { autoSkip: true, maxRotation: 45, minRotation: 45, color: '#656a71', font: font } },
					y: { beginAtZero: true, grid: { color: '#ededed' }, ticks: ticks, title: axis( words.perMonth ) },
					y1: { position: 'right', beginAtZero: true, grid: { drawOnChartArea: false }, ticks: ticks, title: axis( words.runningTotal ) } } }
		} );
	}

	// Whether a marker can be drawn: a point on the map and a list of schools.
	function isMarker( m ) {
		return !! m && Number.isFinite( m.lat ) && Number.isFinite( m.lng ) && Array.isArray( m.institutions );
	}

	function initMap( scope, markers ) {
		var mapEl = scope.querySelector( '.wpct-map' );
		if ( ! mapEl || ! Array.isArray( markers ) || typeof L === 'undefined' ) { return; }

		var map = L.map( mapEl, { scrollWheelZoom: false, zoomControl: true } ).setView( [ 30, 10 ], 2 );
		// OpenStreetMap's standard tiles, which need no API key. CARTO's light_all
		// basemap used to serve anonymous tiles and now stamps "API KEY REQUIRED"
		// across every one of them, while still answering 200 with a valid PNG, so
		// it failed silently. Keep this URL without {s} (OSM serves from a single
		// host now) and without {r} (OSM has no @2x tiles, so a retina suffix would
		// 404 on exactly the screens that asked for it).
		L.tileLayer( 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
			attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
			maxZoom: 19
		} ).addTo( map );

		var wpIcon = L.divIcon( {
			className: 'wp-marker',
			html: '<div class="wpct-marker"></div>',
			iconSize: [ 28, 28 ], iconAnchor: [ 14, 14 ], popupAnchor: [ 0, -16 ]
		} );
		var wpIconMulti = function ( count ) {
			return L.divIcon( {
				className: 'wp-marker',
				html: '<div class="wpct-marker">' + count + '</div>',
				iconSize: [ 32, 32 ], iconAnchor: [ 16, 16 ], popupAnchor: [ 0, -18 ]
			} );
		};

		markers.filter( isMarker ).forEach( function ( m ) {
			var icon = m.institutions.length > 1 ? wpIconMulti( m.institutions.length ) : wpIcon;
			var list = m.institutions.map( function ( n ) { return '<li>' + esc( n ) + '</li>'; } ).join( '' );
			var popup = '<h4>' + esc( m.city ) + ', ' + esc( m.country ) + '</h4><ul>' + list + '</ul>';
			L.marker( [ m.lat, m.lng ], { icon: icon } ).addTo( map ).bindPopup( popup, { maxWidth: 280 } );
		} );

		setTimeout( function () { map.invalidateSize(); }, 200 );
	}

	// Draw each scope that carries an attribute, when the attribute can be read.
	function draw( attribute, init ) {
		Array.prototype.forEach.call( document.querySelectorAll( '.wpc-stats[' + attribute + ']' ), function ( scope ) {
			var part;
			try {
				part = JSON.parse( scope.getAttribute( attribute ) );
			} catch ( error ) {
				return;
			}
			try {
				init( scope, part );
			} catch ( error ) {
				// The sections after this one are still drawn; the console says what failed here.
				window.console.error( error );
			}
		} );
	}

	draw( 'data-growth', initGrowth );
	draw( 'data-markers', initMap );
}() );
