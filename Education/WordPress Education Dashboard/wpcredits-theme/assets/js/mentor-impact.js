/*
 * The mentor impact page's growth chart, drawn in the browser.
 *
 * The server prints the growth section with its three lists, and the words the chart prints, in a data
 * attribute of its own (inc/mentor-impact.php, blocks/mentor-impact-section/render.php). What is drawn
 * from it, with
 * Chart.js as the theme bundles it (assets/lib), is the stats page's growth chart (assets/js/stats.js)
 * with its options and colors: bars for the mentors who joined each month and a line for the running
 * total. This script reads its own attribute and its own canvas only, and the stats page's script
 * reads neither, so a page that holds both charts draws each of them once. A library that did not
 * arrive, or an attribute that cannot be read, leaves the section's frame as it is, and a chart that
 * fails does not stop the ones after it.
 */
( function () {
	'use strict';

	function initGrowth( scope, gr ) {
		var cv = scope.querySelector( '.wpc-mentor-growth' );
		if ( ! gr || ! cv || ! gr.months || ! gr.months.length || typeof Chart === 'undefined' ) { return; }
		// The chart draws on a canvas, so it cannot read the stylesheet: the type and the
		// colors are the stylesheet's own values (Inter; brand, muted; the hairline).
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
				{ type: 'line', label: words.cumulative, data: gr.cumulative, borderColor: '#656a71', backgroundColor: '#656a71', borderWidth: 2, tension: 0.3, pointRadius: 2, yAxisID: 'y1', order: 0 }
			] },
			options: { responsive: true, maintainAspectRatio: false, animation: still ? false : undefined,
				plugins: { legend: { display: false }, tooltip: { titleFont: font, bodyFont: font } },
				scales: { x: { grid: { display: false }, ticks: { autoSkip: true, maxRotation: 45, minRotation: 45, color: '#656a71', font: font } },
					y: { beginAtZero: true, grid: { color: '#ededed' }, ticks: ticks, title: axis( words.perMonth ) },
					y1: { position: 'right', beginAtZero: true, grid: { drawOnChartArea: false }, ticks: ticks, title: axis( words.runningTotal ) } } }
		} );
	}

	// Draw each scope that carries the attribute, when the attribute can be read.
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
				// The charts after this one are still drawn; the console says what failed here.
				window.console.error( error );
			}
		} );
	}

	draw( 'data-mentor-growth', initGrowth );
}() );
