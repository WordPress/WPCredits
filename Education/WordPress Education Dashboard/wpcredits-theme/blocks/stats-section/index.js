/**
 * Editor registration for a section of the stats page: a preview of what the server renders, and an
 * inserter variation for each section.
 *
 * Hand-written against the `wp.*` globals rather than built from JSX, so the theme has no build step.
 * As with the program figure, the block registers itself here so WordPress does not show it as one the
 * site "doesn't include support for", and lets the server draw it.
 */
( function ( blocks, element, blockEditor, ServerSideRender, i18n ) {
	'use strict';

	var el = element.createElement;
	var __ = i18n.__;

	/**
	 * One section's entry in the inserter, shown as the block's name once its section is chosen.
	 *
	 * @param {string} title      The entry's name.
	 * @param {Object} attributes The section it sets.
	 * @return {Object} The variation.
	 */
	function variation( title, attributes ) {
		return { name: attributes.section, title: title, attributes: attributes, isActive: [ 'section' ] };
	}

	blocks.registerBlockType( 'wpcredits/stats-section', {
		variations: [
			variation( __( 'Last updated', 'wpcredits-theme' ), { section: 'updated' } ),
			variation( __( 'Program scale', 'wpcredits-theme' ), { section: 'scale' } ),
			variation( __( 'Growth over time', 'wpcredits-theme' ), { section: 'growth' } ),
			variation( __( 'Where students are', 'wpcredits-theme' ), { section: 'map' } ),
			variation( __( 'Fields of study', 'wpcredits-theme' ), { section: 'field-of-study' } ),
			variation( __( 'Outcomes', 'wpcredits-theme' ), { section: 'outcomes' } ),
			variation( __( 'What students produce', 'wpcredits-theme' ), { section: 'produce' } ),
			variation( __( 'Skills', 'wpcredits-theme' ), { section: 'skills' } ),
			variation( __( 'Voices', 'wpcredits-theme' ), { section: 'voices' } ),
		],

		edit: function ( props ) {
			return el( 'div', blockEditor.useBlockProps(), el( ServerSideRender, { block: 'wpcredits/stats-section', attributes: props.attributes } ) );
		},

		// Server-rendered: nothing is stored in post content.
		save: function () {
			return null;
		},
	} );
}( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.serverSideRender, window.wp.i18n ) );
