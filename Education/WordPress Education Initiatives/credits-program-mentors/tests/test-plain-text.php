<?php
/**
 * What a mentor's record holds stays text on the page.
 *
 * WordPress looks for shortcodes in a page after its blocks have drawn, so the
 * block writes no bracket a shortcode can begin with. In a synced pattern it looks
 * at the output of the shortcode once more, so that is written the same way.
 *
 * @package CreditsProgramMentors
 */

require_once __DIR__ . '/../includes/class-credprme-settings.php';
require_once __DIR__ . '/../includes/class-credprme-avatars.php';
require_once __DIR__ . '/../includes/class-credprme-map.php';
require_once __DIR__ . '/../includes/class-credprme-source.php';
require_once __DIR__ . '/../includes/class-credprme-shortcode.php';
require_once __DIR__ . '/../includes/class-credprme-block.php';

$GLOBALS['credprme_options'][ CREDPRME_Settings::OPTION_KEY ] = array( 'show_map' => false );

$plain_shortcode = new CREDPRME_Shortcode();
$plain_block     = new CREDPRME_Block( $plain_shortcode );

remove_all_filters( CREDPRME_Source::SITE_FILTER );
add_filter(
	CREDPRME_Source::SITE_FILTER,
	static function () {
		return array(
			array(
				'name'      => 'Cy [example_code] Example',
				'country'   => 'Spain [example_code]',
				'languages' => array( 'Spanish [example_code]' ),
				'sponsored' => true,
				'sponsors'  => array( 'Example [example_code] Hosting' ),
			),
		);
	}
);

foreach ( array( 'grid', 'table' ) as $layout ) {
	$drawn = $plain_block->render( array( 'layout' => $layout ) );
	t_ok( false !== strpos( $drawn, 'Cy &#091;example_code] Example' ), "The block shows the bracket of a name as text ($layout)" );
	t_eq( substr_count( $drawn, '[' ), 0, "The block writes no bracket a shortcode can begin with ($layout)" );
	t_eq(
		html_entity_decode( $drawn, ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
		html_entity_decode( $plain_shortcode->render( array( 'layout' => $layout ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
		"The block and the shortcode show the same ($layout)"
	);
}

$raw = $plain_shortcode->render( array( 'layout' => 'grid' ) );
t_ok( false !== strpos( $raw, '[example_code]' ), 'The shortcode itself draws the name as the record holds it' );
t_eq( substr_count( apply_filters( 'do_shortcode_tag', $raw, 'credits_program_mentors' ), '[' ), 0, 'WordPress gets the output of the shortcode with no bracket another one can begin with' );
t_eq( apply_filters( 'do_shortcode_tag', 'Another [example_code]', 'example_list' ), 'Another [example_code]', "Another plugin's shortcode is left alone" );

remove_all_filters( CREDPRME_Source::SITE_FILTER );
