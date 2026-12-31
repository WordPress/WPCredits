<?php
/**
 * What people typed stays text on the page.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A page is drawn by blocks, and WordPress goes over the whole of it after the blocks have drawn: it runs the short codes
 * it finds, and makes quote marks and dashes of the straight ones. The blocks of the plugin print what students, mentors,
 * schools, sponsors and applicants typed, and so do the blocks of the program's theme, which print the plugin's figures. So
 * without this class a short code somebody typed in a form ran on the page of whoever read it, and a text box came back with
 * other characters than were saved, which the next save then kept.
 *
 * Both are kept away in one place, for every block of the plugin and of the theme, and every one they will have
 * (1.123.148):
 *
 * - An opening bracket in a block's output is written as a character reference. A browser shows the bracket, in the text
 *   and in a field, and WordPress finds no short code to run.
 * - A text box joins the elements whose words WordPress leaves as they are.
 *
 * What one of the plugin's own short codes drew is written the same way. On a page WordPress does not read it again, but in
 * a synced pattern it does: the pattern's short codes run while the page's blocks are drawn, and the page is read after
 * that.
 *
 * What the plugin adds to a page outside a block and a short code goes through `text()` where it is made, when somebody's
 * words are in it: the banner above a sponsor's post, and the list of sponsors an Administrator pastes into another page.
 */
final class WPCPM_Plain_Text {

	/**
	 * The bracket a short code begins with, and how it is written: with the zero, as WordPress writes it. `&#91;` is the
	 * mark WordPress makes for itself while it runs short codes, and it makes a bracket of each one when it is done.
	 */
	private const BRACKET   = '[';
	private const REFERENCE = '&#091;';

	/**
	 * What the names of the plugin's blocks and of the theme's begin with. A theme block that holds other blocks draws its
	 * own cards and rows and nothing else, so no short code an Administrator put in one is lost.
	 */
	private const BLOCKS = array( 'wpcpm/', 'wpcredits/' );

	/** What the plugin's short codes begin with. */
	private const SHORT_CODES = 'wpcpm_';

	/**
	 * Hook them, after whatever else changes the output of a block or a short code.
	 */
	public static function init(): void {
		add_filter( 'render_block', array( __CLASS__, 'in_block' ), 999, 2 );
		add_filter( 'do_shortcode_tag', array( __CLASS__, 'in_short_code' ), 999, 2 );
		add_filter( 'no_texturize_tags', array( __CLASS__, 'text_boxes' ) );
	}

	/**
	 * `render_block`: the output of a block of the plugin or the theme, with no bracket a short code can begin with.
	 *
	 * @param mixed $html  What the block drew.
	 * @param mixed $block The block as it was parsed, with its `blockName`.
	 * @return mixed The output; another block's as it came.
	 */
	public static function in_block( $html, $block ) {
		$name = is_array( $block ) && isset( $block['blockName'] ) ? (string) $block['blockName'] : '';

		foreach ( self::BLOCKS as $ours ) {
			if ( is_string( $html ) && 0 === strpos( $name, $ours ) ) {
				return self::text( $html );
			}
		}

		return $html;
	}

	/**
	 * `do_shortcode_tag`: the output of a short code of the plugin, with no bracket another one can begin with.
	 *
	 * @param mixed $html What the short code drew.
	 * @param mixed $tag  Its name.
	 * @return mixed The output; another short code's as it came.
	 */
	public static function in_short_code( $html, $tag ) {
		return is_string( $html ) && 0 === strpos( (string) $tag, self::SHORT_CODES ) ? self::text( $html ) : $html;
	}

	/**
	 * Markup of the plugin with no bracket a short code can begin with, for what it adds to a page before WordPress looks for
	 * short codes.
	 *
	 * @param string $html The markup, its typed words escaped.
	 * @return string
	 */
	public static function text( string $html ): string {
		if ( false === strpos( $html, self::BRACKET ) ) {
			return $html;
		}

		// A script and a style hold brackets of their own, and a browser reads no character reference in them. No typed text
		// makes one: it is escaped where it is printed.
		$parts = preg_split( '#(<script\b[^>]*>.*?</script\s*>|<style\b[^>]*>.*?</style\s*>)#is', $html, -1, PREG_SPLIT_DELIM_CAPTURE );

		if ( false === $parts ) {
			return str_replace( self::BRACKET, self::REFERENCE, $html );
		}

		foreach ( $parts as $at => $part ) {
			if ( 0 === $at % 2 ) {
				$parts[ $at ] = str_replace( self::BRACKET, self::REFERENCE, $part );
			}
		}

		return implode( '', $parts );
	}

	/**
	 * `no_texturize_tags`: the elements whose words WordPress leaves as they are, a text box among them.
	 *
	 * @param mixed $tags The elements' names.
	 * @return string[]
	 */
	public static function text_boxes( $tags ): array {
		return array_values( array_unique( array_merge( is_array( $tags ) ? $tags : array(), array( 'textarea' ) ) ) );
	}
}
