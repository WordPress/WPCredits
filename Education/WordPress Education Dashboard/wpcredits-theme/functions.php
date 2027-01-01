<?php
/**
 * WPCredits - a block theme, and the front end for the WPCredits Program Manager
 * plugin.
 *
 * Everything the site owner can arrange lives in theme.json, the templates and
 * the patterns. This file is only for what those cannot express: request-time
 * facts (who is signed in, whether the plugin is active), the dashboard skin's
 * conditional loading, and the login screen.
 *
 * The theme adds no program data or behavior of its own. The mentor page is the
 * plugin's markup, restyled, with grouping and search layered over what it has
 * already rendered.
 *
 * @package WPCredits_Theme
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Read from the stylesheet header rather than written out here.
 *
 * **A hand-kept copy of the version drifts, and the drift is invisible.** This one sat at 1.7.1
 * through ten releases, and since it is the `ver` on every stylesheet and script the theme
 * enqueues, every browser and every edge cache kept serving whatever they had from the last time
 * that number changed. The symptom is not a broken page - it is a fix that "did not work", on a
 * page that is being drawn by CSS from months ago.
 *
 * `wp_get_theme()` reads the header WordPress has already parsed and caches it, so this costs
 * nothing per request and cannot disagree with `style.css`. No argument, so it is the *stylesheet*
 * theme's version - which is the one that matches the files, since `get_theme_file_uri()` and
 * `get_stylesheet_uri()` both prefer a child theme's copy.
 */
if ( ! defined( 'WPCREDITS_VERSION' ) ) {
	define( 'WPCREDITS_VERSION', (string) wp_get_theme()->get( 'Version' ) );
}

require_once get_theme_file_path( 'inc/icons.php' );
require_once get_theme_file_path( 'inc/template-tags.php' );
require_once get_theme_file_path( 'inc/dashboard.php' );
require_once get_theme_file_path( 'inc/login-owl.php' );
require_once get_theme_file_path( 'inc/lost-owl.php' );
require_once get_theme_file_path( 'inc/login.php' );
require_once get_theme_file_path( 'inc/guide.php' );
require_once get_theme_file_path( 'inc/hub.php' );
require_once get_theme_file_path( 'inc/hub-content.php' );
require_once get_theme_file_path( 'inc/header.php' );
require_once get_theme_file_path( 'inc/notices.php' );
require_once get_theme_file_path( 'inc/get-involved.php' );
require_once get_theme_file_path( 'inc/site-menu.php' );
require_once get_theme_file_path( 'inc/faq.php' );
require_once get_theme_file_path( 'inc/stats.php' );
require_once get_theme_file_path( 'inc/mentor-impact.php' );
require_once get_theme_file_path( 'inc/partners.php' );
require_once get_theme_file_path( 'inc/migrate-1-32-0.php' );
require_once get_theme_file_path( 'inc/migrate-1-32-1.php' );
require_once get_theme_file_path( 'inc/migrate-1-32-12.php' );

/**
 * Theme supports.
 *
 * Block themes get most of this for free; what is left is the text domain, the
 * editor stylesheet, and turning off the parts of the block editor this design
 * has no room for.
 */
function wpcredits_setup() {
	load_theme_textdomain( 'wpcredits-theme', get_theme_file_path( 'languages' ) );

	add_theme_support( 'title-tag' );
	add_theme_support( 'automatic-feed-links' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'responsive-embeds' );
	add_theme_support( 'html5', array( 'search-form', 'gallery', 'caption', 'style', 'script' ) );

	// The dashboards the plugin draws in its own frame, a top bar, a menu down the side and a main area
	// as wide as the window (WPCredits Program Manager 1.123.69): their templates are a bare canvas
	// under the WordPress.org bar, and the plugin prints the page's top bar and its one H1 itself. The
	// Administrator guide is drawn in the Administrator Dashboard's frame too (plugin 1.123.70), and each
	// program update an Administrator reads (plugin 1.123.71). The Sponsor Dashboard, the Sponsor guide and each
	// update a sponsor reads follow in the Sponsor Dashboard's frame (plugin 1.123.78), and the Institution
	// Dashboard, the Institution guide and each update an institution reads in the Institution Dashboard's, and the
	// Mentor Report Card and the Student Report Card, their guides and their updates in a frame of their own.
	add_theme_support( 'wpcpm-dashboard-frame', array( 'administrator', 'administrator-guide', 'administrator-updates', 'sponsor', 'sponsor-guide', 'sponsor-updates', 'institution', 'institution-guide', 'institution-updates', 'mentor', 'mentor-guide', 'mentor-updates', 'student', 'student-guide', 'student-updates' ) );

	// The site's own header is drawn on those pages too, above the frame, so its menu is the same for everyone on every
	// page (theme 1.32.42; the product owner, 29 December 2026). The plugin then leaves the bar it printed there out
	// (WPCredits Program Manager 1.123.134).
	add_theme_support( 'wpcpm-site-header' );

	// The chrome's own styles apply inside the editor, so the Site Editor shows
	// the sticky bar and the landing sections as the front end renders them.
	add_editor_style( array( 'style.css', 'assets/css/editor.css' ) );
}
add_action( 'after_setup_theme', 'wpcredits_setup' );

/**
 * Front-end assets.
 *
 * The theme's own stylesheet is registered as a block-theme style so it loads
 * after theme.json's generated CSS and can rely on the presets it defines.
 *
 * The dashboard skin is not here: inc/dashboard.php owns it, because only that
 * file knows whether the plugin is rendering on this request and which of the
 * plugin's own stylesheets it has to load after.
 *
 * The header height script goes wherever the stylesheet does: every template
 * draws the sticky header part, and on a page without one the script does
 * nothing. Deferred, so it never holds up the page, and it needs nothing else
 * loaded first.
 */
function wpcredits_assets() {
	wp_enqueue_style( 'wpcredits-style', get_stylesheet_uri(), array(), WPCREDITS_VERSION );

	wp_enqueue_script(
		'wpcredits-header-height',
		get_theme_file_uri( 'assets/js/header-height.js' ),
		array(),
		WPCREDITS_VERSION,
		array( 'strategy' => 'defer' )
	);
}
add_action( 'wp_enqueue_scripts', 'wpcredits_assets' );

/**
 * Register the theme's own blocks.
 *
 * The Program index, the Courses band and the Field of study rows (theme 1.32.0), and the Partner
 * levels (1.32.1), draw their inner blocks themselves, so core is told not to render them first:
 * `skip_inner_blocks`, which block.json has no key for, is passed here, as core passes it for its own
 * blocks that do the same.
 */
function wpcredits_register_blocks() {
	register_block_type( get_theme_file_path( 'blocks/viewer-chip' ) );
	register_block_type( get_theme_file_path( 'blocks/handbook-launcher' ) );
	register_block_type( get_theme_file_path( 'blocks/guide-toc' ) );
	register_block_type( get_theme_file_path( 'blocks/program-stat' ) );
	register_block_type( get_theme_file_path( 'blocks/stats-section' ) );
	register_block_type( get_theme_file_path( 'blocks/mentor-impact-section' ) );
	register_block_type( get_theme_file_path( 'blocks/program-index' ), array( 'skip_inner_blocks' => true ) );
	register_block_type( get_theme_file_path( 'blocks/pathway' ) );
	register_block_type( get_theme_file_path( 'blocks/sign-in' ) );
	register_block_type( get_theme_file_path( 'blocks/program-card' ) );
	register_block_type( get_theme_file_path( 'blocks/course-band' ), array( 'skip_inner_blocks' => true ) );
	register_block_type( get_theme_file_path( 'blocks/course-card' ) );
	register_block_type( get_theme_file_path( 'blocks/fit-list' ), array( 'skip_inner_blocks' => true ) );
	register_block_type( get_theme_file_path( 'blocks/fit-row' ) );
	register_block_type( get_theme_file_path( 'blocks/partner-levels' ), array( 'skip_inner_blocks' => true ) );
	register_block_type( get_theme_file_path( 'blocks/partner-level' ) );
	register_block_type( get_theme_file_path( 'blocks/partner-glance' ) );
	register_block_type( get_theme_file_path( 'blocks/get-involved' ) );
	register_block_type( get_theme_file_path( 'blocks/sponsor-card' ) );
	register_block_type( get_theme_file_path( 'blocks/notice-forward' ) );
}
add_action( 'init', 'wpcredits_register_blocks' );

/**
 * A category of its own for the program patterns, so they are not lost among
 * core's.
 */
function wpcredits_register_pattern_category() {
	if ( ! function_exists( 'register_block_pattern_category' ) ) {
		return;
	}

	register_block_pattern_category(
		'wpcredits',
		array(
			'label'       => __( 'WPCredits program', 'wpcredits-theme' ),
			'description' => __( 'Sections for the program’s landing page.', 'wpcredits-theme' ),
		)
	);
}
add_action( 'init', 'wpcredits_register_pattern_category' );

/**
 * Block styles the design uses, registered so they are choices in the editor
 * rather than classes someone has to know to type.
 */
function wpcredits_register_block_styles() {
	register_block_style(
		'core/group',
		array(
			'name'  => 'card',
			'label' => __( 'Card', 'wpcredits-theme' ),
		)
	);

	register_block_style(
		'core/group',
		array(
			'name'  => 'band',
			'label' => __( 'Pale band', 'wpcredits-theme' ),
		)
	);

	register_block_style(
		'core/paragraph',
		array(
			'name'  => 'eyebrow',
			'label' => __( 'Eyebrow', 'wpcredits-theme' ),
		)
	);

	register_block_style(
		'core/paragraph',
		array(
			'name'  => 'pill',
			'label' => __( 'Pill', 'wpcredits-theme' ),
		)
	);
}
add_action( 'init', 'wpcredits_register_block_styles' );

/**
 * Pick the word "Education" out of the site title in brand blue.
 *
 * Filtered rather than hard-coded into the header part so the block stays a real
 * Site Title block - renaming the site in Settings keeps working, and a site
 * without the word simply loses the accent.
 *
 * @param string $content Rendered block HTML.
 * @param array  $block   Parsed block.
 * @return string
 */
function wpcredits_accent_site_title( $content, $block ) {
	if ( empty( $block['blockName'] ) || 'core/site-title' !== $block['blockName'] ) {
		return $content;
	}

	$name = trim( wp_strip_all_tags( (string) get_bloginfo( 'name', 'display' ) ) );

	if ( '' === $name || false === strpos( $content, $name ) ) {
		return $content;
	}

	$accented = wpcredits_accent_word( $name );

	if ( $accented === $name ) {
		return $content;
	}

	// Replaces the one occurrence of the title text, not every match: the title
	// can legitimately appear in an attribute on the same element.
	$position = strpos( $content, $name );

	return substr_replace( $content, $accented, $position, strlen( $name ) );
}
add_filter( 'render_block', 'wpcredits_accent_site_title', 10, 2 );

/**
 * Body classes the dashboard skin keys off.
 *
 * @param string[] $classes Body classes.
 * @return string[]
 */
function wpcredits_body_class( $classes ) {
	if ( wpcredits_is_dashboard_page() ) {
		$classes[] = 'wpc-dashboard-page';
	}

	if ( wpcredits_is_student_page() ) {
		$classes[] = 'wpc-student-page';
	}

	if ( wpcredits_is_institution_page() ) {
		$classes[] = 'wpc-institution-page';
	}

	if ( wpcredits_is_administrator_page() ) {
		$classes[] = 'wpc-administrator-page';
	}

	if ( wpcredits_is_sponsor_page() ) {
		$classes[] = 'wpc-sponsor-page';
	}

	// A page the plugin draws in its frame is on a bare canvas, with no sticky header, so style.css lands
	// an anchor there below nothing but the admin bar (theme 1.32.31).
	if ( wpcredits_is_frame_page() ) {
		$classes[] = 'wpc-frame-page';
	}

	if ( is_user_logged_in() ) {
		$classes[] = 'wpc-signed-in';
	}

	return $classes;
}
add_filter( 'body_class', 'wpcredits_body_class' );

/**
 * No sharing buttons under a post.
 *
 * Jetpack prints "Share this: X / Facebook / Customize buttons" after the content on
 * every post. This site is a signed-in intranet for a program's students and mentors -
 * nothing on it is public, so every one of those buttons shares a page the recipient
 * cannot open, and "Customize buttons" is an admin control shown to readers.
 *
 * Filtered rather than switched off in Jetpack's settings so the theme carries its own
 * decision: the site is rebuilt from this repository, and a setting toggled in wp-admin
 * would not come with it. Likes and related posts are Jetpack's to configure.
 */
add_filter( 'sharing_show', '__return_false' );
