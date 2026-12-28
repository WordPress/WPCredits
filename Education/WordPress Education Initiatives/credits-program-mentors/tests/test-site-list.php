<?php
/**
 * The directory reads the site's own list of mentors, and nothing else.
 *
 * Covers what a page shows with no list and with an empty one, the `view`
 * attribute that older placements may carry, and that no code of the plugin
 * makes a request of its own.
 *
 * @package CreditsProgramMentors
 */

// Load the plugin classes under test.
require_once __DIR__ . '/../includes/class-credprme-settings.php';
require_once __DIR__ . '/../includes/class-credprme-avatars.php';
require_once __DIR__ . '/../includes/class-credprme-map.php';
require_once __DIR__ . '/../includes/class-credprme-source.php';
require_once __DIR__ . '/../includes/class-credprme-shortcode.php';
require_once __DIR__ . '/../includes/class-credprme-block.php';

$GLOBALS['credprme_options'][ CREDPRME_Settings::OPTION_KEY ] = array( 'show_map' => false );

$site_shortcode = new CREDPRME_Shortcode();
$site_block     = new CREDPRME_Block( $site_shortcode );
$site_settings  = new CREDPRME_Settings();

/**
 * The status line of the settings screen.
 *
 * @param CREDPRME_Settings $settings Settings screen.
 * @return string
 */
function credprme_test_status_line( CREDPRME_Settings $settings ) {
	ob_start();
	$settings->render_source_intro();
	return ob_get_clean();
}

/*
 * 1. No list: nothing for visitors, one sentence for Administrators.
 */
remove_all_filters( CREDPRME_Source::SITE_FILTER );

$no_list = CREDPRME_Source::get_records();
t_ok( is_wp_error( $no_list ), 'No list gives an error' );
t_eq( is_wp_error( $no_list ) ? $no_list->get_error_code() : '', 'credprme_no_site_list', 'No list has its own error code' );
t_eq( $site_shortcode->render( array() ), '', 'No list shows a visitor nothing' );

$GLOBALS['credprme_can'] = true;
$sentence                = 'This site offers no list of mentors yet. It comes from WPCredits Program Manager 1.123.62 or later.';
t_eq(
	$site_shortcode->render( array() ),
	'<div class="credprme-mentors credprme-mentors--error"><strong>Credits Program Mentors:</strong> ' . $sentence . '</div>',
	'No list tells an Administrator why'
);
$GLOBALS['credprme_can'] = false;
t_eq( credprme_test_status_line( $site_settings ), '<p>' . $sentence . '</p>', 'The settings screen says there is no list' );

/*
 * 2. An empty list is a list: the page says there is nobody to show.
 */
add_filter(
	CREDPRME_Source::SITE_FILTER,
	static function () {
		return array();
	}
);
t_ok( false !== strpos( $site_shortcode->render( array() ), 'No mentors to display.' ), 'An empty list says there is nobody to show' );

/*
 * 3. A list, and the `view` attribute of an older placement: accepted, ignored.
 */
remove_all_filters( CREDPRME_Source::SITE_FILTER );
add_filter(
	CREDPRME_Source::SITE_FILTER,
	static function () {
		return array(
			array(
				'name'      => 'Ada Example',
				'profile'   => 'https://profiles.wordpress.org/example-ada/',
				'country'   => 'Poland',
				'languages' => array( 'Polish', 'English' ),
				'sponsored' => true,
				'sponsors'  => array( 'Example Hosting' ),
			),
			array(
				'name'      => 'Bo Example',
				'country'   => 'Spain',
				'languages' => array( 'Spanish' ),
			),
		);
	}
);

$bare = array( 'filters' => 'no' );
$html = $site_shortcode->render( $bare );
t_eq( substr_count( $html, '<article ' ), 2, 'Every mentor of the list has a card' );
t_eq( substr_count( $html, 'credprme-badge--sponsored' ), 1, 'The sponsored mentor has the chip' );
t_eq( $site_shortcode->render( $bare + array( 'view' => 'viwExample' ) ), $html, 'A shortcode with a view renders as one without' );
t_eq(
	$site_block->render(
		array(
			'filters' => false,
			'view'    => 'viwExample',
		)
	),
	$site_block->render( array( 'filters' => false ) ),
	'A block with a view renders as one without'
);

$block_json = json_decode( file_get_contents( __DIR__ . '/../blocks/credits-program-mentors/block.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
t_ok( isset( $block_json['attributes']['view'] ), 'The block still accepts a view' );
t_ok( false !== strpos( credprme_test_status_line( $site_settings ), '2 active mentors' ), 'The settings screen counts the list' );

/*
 * 4. No code of the plugin makes a request: every PHP file outside the tests.
 */
$plugin_dir = dirname( __DIR__ );
$scanned    = 0;
$requests   = array();
foreach ( array_merge( glob( $plugin_dir . '/*.php' ), glob( $plugin_dir . '/includes/*.php' ) ) as $file ) {
	++$scanned;
	if ( preg_match( '/wp_(safe_)?remote_|WP_Http|curl_|fsockopen|stream_socket_client/', file_get_contents( $file ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
		$requests[] = basename( $file );
	}
}
t_ok( $scanned > 5, 'The search for requests reads the plugin files' );
t_eq( $requests, array(), 'No wp_remote_* call is left in the plugin' );

remove_all_filters( CREDPRME_Source::SITE_FILTER );
