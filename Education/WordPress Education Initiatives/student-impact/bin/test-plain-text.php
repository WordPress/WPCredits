<?php
/**
 * What a graduate's record holds stays text on the page: WordPress looks for shortcodes in a page
 * after its blocks have drawn, so the blocks write no bracket one can begin with. The page is run
 * through the_content, as a reader gets it. bootstrap.php puts back what the suite touches.
 */
require __DIR__ . '/bootstrap.php';

$ok = 0; $n = 0;
$check = function ( $label, $cond ) use ( &$ok, &$n ) { $n++; if ( $cond ) { $ok++; } echo ( $cond ? 'ok   ' : 'FAIL ' ) . $label . "\n"; };

// The plugin started after `init`, when a site registers its blocks.
if ( ! WP_Block_Type_Registry::get_instance()->is_registered( 'student-impact/showcase' ) ) {
	SI_Block::instance()->register();
}

$ran = 0;
add_shortcode( 'si_example_code', static function () use ( &$ran ) { ++$ran; return 'IT RAN'; } );

update_option( SI_OPT_PROFILES, array( 'student-one' => array( 'panel' => true, 'score' => 40, 'contributions' => 12, 'high' => 1, 'recent90' => 5, 'avatar' => '', 'read' => time() ) ), false );
add_filter( 'wpcpm_graduates_shown', static function () { return array( 'count' => 1, 'source' => 'record', 'graduates' => array( array( 'name' => 'Cy [si_example_code] Example', 'username' => 'student-one', 'team' => 'Docs [si_example_code]' ) ) ); }, PHP_INT_MAX );
update_option( SI_OPT_TOTALS, array( 'students' => 1, 'profiles' => 1, 'contributions' => 12, 'impact' => 40, 'active' => 1 ) );

$page = apply_filters( 'the_content', '<!-- wp:student-impact/showcase {"title":"Our [si_example_code] graduates"} /-->' );
$check( 'the graduate is on the page', false !== strpos( $page, 'Cy ' ) && false !== strpos( $page, ' Example' ) );
$check( 'a shortcode in a name does not run', 0 === $ran && false === strpos( $page, 'IT RAN' ) );
$check( 'the name shows as it was typed', false !== strpos( html_entity_decode( $page, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), 'Cy [si_example_code] Example' ) );

$ran  = 0;
$page = apply_filters( 'the_content', '<!-- wp:student-impact/stats {"title":"Our [si_example_code] figures"} /-->' );
$check( 'the figures are on the page', false !== strpos( $page, 'figures' ) );
$check( 'a shortcode in the figures does not run', 0 === $ran && false === strpos( $page, 'IT RAN' ) );

// In a synced pattern WordPress runs the shortcodes while the blocks are drawn, and then once more over the page.
foreach ( array( '[student_impact]', '[student_impact_stats title="Our figures"]', '[ei_student_stories]' ) as $code ) {
	$ran  = 0;
	$once = do_shortcode( $code );
	$page = do_shortcode( $once );
	$check( "$code draws the graduates", false !== strpos( $once, 'class=' ) );
	$check( "$code leaves no bracket for a second reading", false === strpos( $once, '[' ) );
	$check( "$code: a shortcode in a name does not run when the page is read twice", 0 === $ran && false === strpos( $page, 'IT RAN' ) );
}

echo "$ok of $n\n";
