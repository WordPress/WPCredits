<?php
/**
 * What a browser would post from a form as it is drawn, for a suite that presses Save with nothing changed.
 *
 * Loaded with `require_once __DIR__ . '/stubs/browser-post.php';` by the suites that draw the settings' forms and post
 * them back: bin/test-settings-choices.php and bin/test-settings-view.php.
 */

/**
 * An element's attributes, as a browser reads them.
 *
 * @param string $tag The attributes of one opening tag.
 * @return array<string, string>
 */
function attrs( $tag ) {
	preg_match_all( '#([a-z][a-z-]*)(?:=(["\'])(.*?)\2)?#i', $tag, $found, PREG_SET_ORDER );

	$out = array();

	foreach ( $found as $attr ) {
		$out[ strtolower( $attr[1] ) ] = isset( $attr[3] ) ? html_entity_decode( $attr[3], ENT_QUOTES ) : '';
	}

	return $out;
}

/**
 * What a browser posts from this markup: each named input, its checked boxes only and never a
 * disabled one, each select's chosen option or its first, each textarea's text; a name ending in
 * `[]` as a list, in the order drawn.
 *
 * @param string $html A form's markup.
 * @return array The request, by name.
 */
function browser_post( $html ) {
	$post = array();
	$add  = function ( $name, $value ) use ( &$post ) {
		if ( '[]' === substr( $name, -2 ) ) {
			$post[ substr( $name, 0, -2 ) ][] = $value;
		} else {
			$post[ $name ] = $value;
		}
	};

	preg_match_all( '#<(input|select|textarea)\b([^>]*)>(?:(.*?)</\1>)?#s', $html, $controls, PREG_SET_ORDER );

	foreach ( $controls as $control ) {
		$a = attrs( $control[2] );

		if ( ! isset( $a['name'] ) || isset( $a['disabled'] ) ) {
			continue;
		}

		if ( 'input' === $control[1] ) {
			$type = isset( $a['type'] ) ? strtolower( $a['type'] ) : 'text';

			if ( 'submit' === $type || ( in_array( $type, array( 'checkbox', 'radio' ), true ) && ! isset( $a['checked'] ) ) ) {
				continue;
			}

			$add( $a['name'], isset( $a['value'] ) ? $a['value'] : '' );
		} elseif ( 'select' === $control[1] ) {
			preg_match_all( '#<option\b([^>]*)>#', isset( $control[3] ) ? $control[3] : '', $options );

			$first  = null;
			$chosen = null;

			foreach ( $options[1] as $option ) {
				$o     = attrs( $option );
				$first = null === $first ? ( isset( $o['value'] ) ? $o['value'] : '' ) : $first;

				if ( isset( $o['selected'] ) ) {
					$chosen = isset( $o['value'] ) ? $o['value'] : '';
				}
			}

			$add( $a['name'], null !== $chosen ? $chosen : (string) $first );
		} else {
			// A browser drops a line break right after the opening tag.
			$add( $a['name'], html_entity_decode( (string) preg_replace( '/^\n/', '', isset( $control[3] ) ? $control[3] : '' ), ENT_QUOTES ) );
		}
	}

	return $post;
}
