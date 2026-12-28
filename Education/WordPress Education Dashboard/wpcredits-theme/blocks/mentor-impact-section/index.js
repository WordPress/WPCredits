/**
 * Editor registration for a section of the mentor impact page: a preview of what the server renders,
 * and an inserter variation for each section.
 *
 * Hand-written against the `wp.*` globals rather than built from JSX, so the theme has no build step.
 * As with the stats section, the block registers itself here so WordPress does not show it as one the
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

	blocks.registerBlockType( 'wpcredits/mentor-impact-section', {
		variations: [
			variation( __( 'Last updated', 'wpcredits-theme' ), { section: 'updated' } ),
			variation( __( 'The mentors', 'wpcredits-theme' ), { section: 'mentors' } ),
			variation( __( 'The mentoring', 'wpcredits-theme' ), { section: 'mentoring' } ),
			variation( __( 'Mentor growth', 'wpcredits-theme' ), { section: 'growth' } ),
			variation( __( 'Contribution areas', 'wpcredits-theme' ), { section: 'teams' } ),
		],

		edit: function ( props ) {
			return el( 'div', blockEditor.useBlockProps(), el( ServerSideRender, { block: 'wpcredits/mentor-impact-section', attributes: props.attributes } ) );
		},

		// Server-rendered: nothing is stored in post content.
		save: function () {
			return null;
		},
	} );
}( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.serverSideRender, window.wp.i18n ) );
