<?php
/**
 * The page of WordPress Playground under Tools and resources.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What a reader can start in WordPress Playground, each one press away (1.123.190): a site from a Blueprint, or one thing
 * on an empty site; then how to keep what they made, and how to make a Blueprint of their own.
 *
 * Every link opens Playground itself, by the arguments its handbook names: `url` (the page to open), `language`, and
 * `blueprint-url` (a Blueprint of the community's collection, github.com/WordPress/blueprints). The names of its buttons
 * are Playground's own and stay in English, as Playground does. The pictures are the plugin's own screenshots.
 */
final class WPCPM_Playground_Page {

	/** Where WordPress Playground is. */
	const URL = 'https://playground.wordpress.net/';

	/** The community's collection of Blueprints, to look through. */
	const GALLERY = 'https://wordpress.github.io/blueprints/';

	/** One Blueprint of that collection, by its folder. */
	const BLUEPRINT = 'https://raw.githubusercontent.com/WordPress/blueprints/trunk/blueprints/%s/blueprint.json';

	/** How to write one. */
	const HANDBOOK = 'https://developer.wordpress.org/playground/blueprints/getting-started/';

	/** The address of the Blueprints on the page. */
	const ANCHOR = 'wpcpm-blueprints';

	/**
	 * The sentence under the page's title.
	 *
	 * @return string
	 */
	public static function lede(): string {
		return __( 'A whole WordPress site in your browser, to try things and to make things.', 'wpcredits-program-manager' );
	}

	/**
	 * What there is to know before opening it.
	 *
	 * @return array<string, string> A name => what it is.
	 */
	public static function facts(): array {
		return array(
			__( 'Price', 'wpcredits-program-manager' )      => __( 'Free', 'wpcredits-program-manager' ),
			__( 'Account', 'wpcredits-program-manager' )    => __( 'None needed', 'wpcredits-program-manager' ),
			__( 'To install', 'wpcredits-program-manager' ) => __( 'Nothing', 'wpcredits-program-manager' ),
			__( 'Ready in', 'wpcredits-program-manager' )   => __( 'About 10 seconds', 'wpcredits-program-manager' ),
			__( 'Made by', 'wpcredits-program-manager' )    => 'WordPress.org',
		);
	}

	/**
	 * The page under its head.
	 *
	 * @return string Escaped markup.
	 */
	public static function body(): string {
		$prints = '';
		$starts = '';

		foreach ( self::blueprints() as $one ) {
			$prints .= '<li class="wpcpm-play__blueprint"><a href="' . esc_url( self::blueprint_url( $one[0] ) ) . '" target="_blank" rel="noopener">'
				. WPCPM_Tools_Page::picture( 'blueprint-' . $one[1] . '.jpg', 900, 472 ) . '<span class="wpcpm-play__name">' . esc_html( $one[2] ) . '</span>' . self::leaves()
				. '</a><p>' . esc_html( $one[3] ) . '</p></li>';
		}

		foreach ( self::starts() as $one ) {
			$starts .= WPCPM_Resources::link( $one[0], $one[1], $one[2] );
		}

		return '<section class="wpcpm-ui-block"><div class="wpcpm-play__head">' . WPCPM_UI::heading( __( 'Start from a Blueprint', 'wpcredits-program-manager' ), 'h3', self::ANCHOR )
			. '<a href="' . esc_url( self::GALLERY ) . '" target="_blank" rel="noopener">' . esc_html__( 'All Blueprints', 'wpcredits-program-manager' ) . self::leaves() . '</a></div>'
			. WPCPM_UI::intro( __( 'A Blueprint sets up a site for you: theme, plugins and content. Pick one and make it yours.', 'wpcredits-program-manager' ), 'muted' )
			. '<ul class="wpcpm-play__blueprints">' . $prints . '</ul></section>'
			. '<section class="wpcpm-ui-block">' . WPCPM_UI::heading( __( 'Or start with one thing', 'wpcredits-program-manager' ), 'h3' )
			. '<div class="wpcpm-play__starts">' . WPCPM_UI::list_open( array( 'facts' => 'under' ) ) . $starts . WPCPM_UI::list_close() . '</div></section>'
			. '<div class="wpcpm-shelf-two"><section class="wpcpm-ui-block">' . self::keep() . '</section><section class="wpcpm-ui-block">' . self::make() . '</section></div>';
	}

	/**
	 * The address that opens one Blueprint of the collection in Playground.
	 *
	 * @param string $folder Its folder there.
	 * @return string Not escaped.
	 */
	private static function blueprint_url( string $folder ): string {
		return self::URL . '?blueprint-url=' . rawurlencode( sprintf( self::BLUEPRINT, $folder ) );
	}

	/**
	 * The Blueprints shown, in their order.
	 *
	 * @return array<int, array{string, string, string, string}> Its folder, its picture, its name and a sentence.
	 */
	private static function blueprints(): array {
		return array(
			array( 'student-cv-swiss', 'cv', __( 'Student CV', 'wpcredits-program-manager' ), __( 'Your studies, projects and contacts on one page.', 'wpcredits-program-manager' ) ),
			array( 'personal-substrata', 'blog', __( 'Personal Blog', 'wpcredits-program-manager' ), __( 'A quiet blog for longer texts.', 'wpcredits-program-manager' ) ),
			array( 'portfolio-grammer', 'photos', __( 'Photography Portfolio', 'wpcredits-program-manager' ), __( 'A wall of large pictures.', 'wpcredits-program-manager' ) ),
			array( 'slide-deck', 'slides', __( 'Slide Deck Studio', 'wpcredits-program-manager' ), __( 'Design slides, present them, print them to PDF.', 'wpcredits-program-manager' ) ),
			array( 'session-planner-for-wordcamps', 'wordcamps', __( 'Session Planner for WordCamps', 'wpcredits-program-manager' ), __( 'Save the talks you want to see and follow your day.', 'wpcredits-program-manager' ) ),
			array( 'learn-app', 'learn', __( 'Learn WordPress', 'wpcredits-program-manager' ), __( 'Plan your course and tick off its lessons.', 'wpcredits-program-manager' ) ),
		);
	}

	/**
	 * The single things to start with, each on an empty site of one's own.
	 *
	 * @return array<int, array{string, string, string}> Its name, its address and what opens.
	 */
	private static function starts(): array {
		$on = static function ( string $page ): string {
			return self::URL . '?url=' . rawurlencode( '/wp-admin/' . $page );
		};

		return array(
			array( __( 'Write a post', 'wpcredits-program-manager' ), $on( 'post-new.php' ), __( 'Opens the editor with an empty post.', 'wpcredits-program-manager' ) ),
			array( __( 'Change a whole site', 'wpcredits-program-manager' ), $on( 'site-editor.php' ), __( 'Opens the Site Editor: header, footer, colors and fonts.', 'wpcredits-program-manager' ) ),
			array( __( 'Try a theme', 'wpcredits-program-manager' ), $on( 'theme-install.php?browse=popular' ), __( 'Opens the list of themes. Install any of them.', 'wpcredits-program-manager' ) ),
			array( __( 'Try a plugin', 'wpcredits-program-manager' ), $on( 'plugin-install.php' ), __( 'Opens the list of plugins. Install any of them.', 'wpcredits-program-manager' ) ),
			array( __( 'Use WordPress in your language', 'wpcredits-program-manager' ), self::URL . '?language=browser&url=' . rawurlencode( '/wp-admin/' ), __( 'Opens it in the language of your browser.', 'wpcredits-program-manager' ) ),
			array( __( 'Test a change before its release', 'wpcredits-program-manager' ), self::URL . 'gutenberg.html', __( 'Type the number of a pull request on GitHub and try it.', 'wpcredits-program-manager' ) ),
		);
	}

	/**
	 * How to keep what one made.
	 *
	 * @return string Escaped markup.
	 */
	private static function keep(): string {
		$lines = array(
			esc_html__( 'Playground saves by itself, but only in this browser, and only your five latest sites.', 'wpcredits-program-manager' ),
			/* translators: 1: a button of WordPress Playground, 2: the button it leads to; both are in English there. */
			sprintf( esc_html__( 'To keep a site longer, press %1$s, then %2$s.', 'wpcredits-program-manager' ), '<strong>Autosaved</strong>', '<strong>Save</strong>' ),
			/* translators: 1: a button of WordPress Playground, 2: the button it leads to; both are in English there. */
			sprintf( esc_html__( 'For a copy on your computer, press %1$s, then %2$s.', 'wpcredits-program-manager' ), '<strong>Export</strong>', '<strong>Download as .zip</strong>' ),
			/* translators: 1: a button of WordPress Playground, 2: the button it leads to; both are in English there. */
			sprintf( esc_html__( 'To open that copy again, press %1$s, then %2$s.', 'wpcredits-program-manager' ), '<strong>New</strong>', '<strong>Import .zip</strong>' ),
		);

		return WPCPM_UI::heading( __( 'Keep your work', 'wpcredits-program-manager' ), 'h3' ) . '<ul class="wpcpm-play__keep"><li>' . implode( '</li><li>', $lines ) . '</li></ul>';
	}

	/**
	 * How to make a Blueprint of one's own.
	 *
	 * @return string Escaped markup.
	 */
	private static function make(): string {
		return WPCPM_UI::heading( __( 'Make your own Blueprint', 'wpcredits-program-manager' ), 'h3' )
			. WPCPM_UI::intro( __( 'A Blueprint is a small text file: a list of what Playground should install, fill in and open.', 'wpcredits-program-manager' ), 'muted' )
			. WPCPM_UI::list_open( array( 'facts' => 'under' ) )
			. WPCPM_Resources::link( 'Playground Builder', self::blueprint_url( 'playground-builder' ), __( 'Choose themes and plugins. It writes the Blueprint for you.', 'wpcredits-program-manager' ) )
			. WPCPM_Resources::link( __( 'Getting started with Blueprints', 'wpcredits-program-manager' ), self::HANDBOOK, __( 'The handbook, for writing one yourself.', 'wpcredits-program-manager' ) )
			. WPCPM_UI::list_close();
	}

	/**
	 * What every link of the page ends with: it leaves the site, in a tab of its own.
	 *
	 * @return string Escaped markup.
	 */
	private static function leaves(): string {
		return '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'wpcredits-program-manager' ) . '</span>' . WPCPM_Icons::svg( 'external', 16 );
	}
}
