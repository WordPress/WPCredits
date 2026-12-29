/**
 * The header's two menus, the account (blocks/viewer-chip) and the language (the plugin's block): each is a
 * `<details>`, which opens and closes by itself. This script closes an open one:
 *
 * - on a press outside it, so opening one closes the other. A press is a `pointerdown` as well as a `click`, as a
 *   phone may send the document no click for a tap on plain text;
 * - on Escape, and puts the focus back on what opened it;
 * - when the focus moves out of it to another element; the focus moving to nothing leaves it open.
 *
 * Need help? hands over to the plugin's assistant, which gives the focus back to the button when it closes, so the
 * account menu stays open behind it: while the plugin's `wpcpm-hb-open` is on the root element nothing is closed.
 */
( function () {
	'use strict';

	var root = document.documentElement;

	function open() {
		return Array.prototype.slice.call( document.querySelectorAll( '.wpc-header .wpc-viewer__account[open], .wpc-header .wpcpm-language[open]' ) );
	}

	function closeOutside( event ) {
		if ( root.classList.contains( 'wpcpm-hb-open' ) ) {
			return;
		}

		open().forEach( function ( menu ) {
			if ( ! menu.contains( event.target ) ) {
				menu.removeAttribute( 'open' );
			}
		} );
	}

	document.addEventListener( 'pointerdown', closeOutside, true );
	document.addEventListener( 'click', closeOutside, true );
	document.addEventListener( 'focusin', closeOutside, true );

	document.addEventListener( 'keydown', function ( event ) {
		if ( 'Escape' !== event.key || root.classList.contains( 'wpcpm-hb-open' ) ) {
			return;
		}

		open().forEach( function ( menu ) {
			menu.removeAttribute( 'open' );
			menu.querySelector( 'summary' ).focus();
		} );
	} );
}() );
