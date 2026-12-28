<?php
/**
 * Title: Mentor impact page
 * Slug: wpcredits/mentor-impact-page
 * Categories: wpcredits
 * Description: The whole mentor impact page: a hero in the stats page's shape, a band with the mentors and the growth of their community, a band with the mentoring and the contribution areas mentors cover, and a last row that leads to the two mentor pages.
 * Keywords: mentors, mentor impact, figures, stats
 * Viewport Width: 1400
 *
 * A page at the path mentor-impact, on the landing template (`templates/page-landing.html`), is made
 * from it. The page prints totals alone and says so in its second line: every figure is a mentor impact
 * section block (`wpcredits/mentor-impact-section`, inc/mentor-impact.php), which draws what the
 * WPCredits Program Manager counts from its record, or nothing, so the pattern holds no figure of its
 * own. The picture beside the copy is the mentors' landing page's (the pattern mentors-mountain),
 * decoration only. The last row's links are asked for, never written out: the mentors' landing page under
 * the site's own address, and the mentor application wherever its form page is published
 * (`wpcredits_mentor_application_url()`, inc/hub-content.php), as every other link to that form is.
 *
 * @package WPCredits_Theme
 */

?>
<!-- wp:group {"align":"wide","className":"wpc-hub-hero","layout":{"type":"default"}} -->
<div class="wp-block-group alignwide wpc-hub-hero"><!-- wp:columns {"className":"wpc-hub-hero__cols wpc-hub-stack","style":{"spacing":{"padding":{"top":"0","bottom":"52px","left":"0","right":"0"}}}} -->
<div class="wp-block-columns wpc-hub-hero__cols wpc-hub-stack" style="padding-top:0;padding-right:0;padding-bottom:52px;padding-left:0"><!-- wp:column {"width":"47%","className":"wpc-hub-hero__copy"} -->
<div class="wp-block-column wpc-hub-hero__copy" style="flex-basis:47%"><!-- wp:paragraph {"className":"wpc-pill","style":{"spacing":{"margin":{"top":"0","bottom":"20px"}}}} -->
<p class="wpc-pill" style="margin-top:0;margin-bottom:20px"><?php esc_html_e( 'The mentors\' figures', 'wpcredits-theme' ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:heading {"level":1,"className":"wpc-hero__title","fontSize":"display","style":{"spacing":{"margin":{"top":"0","bottom":"18px"}}}} -->
<h1 class="wp-block-heading wpc-hero__title has-display-font-size" style="margin-top:0;margin-bottom:18px"><?php printf( /* translators: The page's title, "Mentor impact in numbers." 1: the opening tag of the words set in italic, 2: the opening tag of the word under the brush stroke, 3: the two closing tags. */ esc_html__( 'Mentor impact %1$sin %2$snumbers.%3$s', 'wpcredits-theme' ), '<em>', '<span class="wpc-hub-brush">', '</span></em>' ); ?></h1>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"wpc-hub-lede","textColor":"ink-70","style":{"spacing":{"margin":{"top":"0","bottom":"26px"}}}} -->
<p class="wpc-hub-lede has-ink-70-color has-text-color" style="margin-top:0;margin-bottom:26px"><?php esc_html_e( 'Mentors from the WordPress community guide WordPress Credits students to their first contribution. These are the program\'s own figures: who mentors, and what the mentoring adds up to.', 'wpcredits-theme' ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"textColor":"ink-70"} -->
<p class="has-ink-70-color has-text-color"><?php esc_html_e( 'Every figure is an anonymous total, counted from the program\'s records. Nobody is named on this page.', 'wpcredits-theme' ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:wpcredits/mentor-impact-section {"section":"updated"} /--></div>
<!-- /wp:column -->

<!-- wp:column {"verticalAlignment":"bottom","width":"49%","className":"wpc-hub-hero__art"} -->
<div class="wp-block-column is-vertically-aligned-bottom wpc-hub-hero__art" style="flex-basis:49%"><!-- wp:pattern {"slug":"wpcredits/mentors-mountain"} /--></div>
<!-- /wp:column --></div>
<!-- /wp:columns --></div>
<!-- /wp:group -->

<!-- wp:group {"align":"wide","style":{"spacing":{"padding":{"top":"48px","bottom":"48px"}}},"layout":{"type":"default"}} -->
<div class="wp-block-group alignwide" style="padding-top:48px;padding-bottom:48px"><!-- wp:group {"className":"wpc-hub-head"} -->
<div class="wp-block-group wpc-hub-head"><!-- wp:paragraph {"className":"is-style-eyebrow"} -->
<p class="is-style-eyebrow"><?php esc_html_e( 'Mentors', 'wpcredits-theme' ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:heading -->
<h2 class="wp-block-heading"><?php esc_html_e( 'The mentor community', 'wpcredits-theme' ); ?></h2>
<!-- /wp:heading --></div>
<!-- /wp:group -->

<!-- wp:wpcredits/mentor-impact-section {"section":"mentors"} /-->

<!-- wp:wpcredits/mentor-impact-section {"section":"growth"} /--></div>
<!-- /wp:group -->

<!-- wp:group {"align":"wide","style":{"spacing":{"padding":{"top":"48px","bottom":"48px"}}},"layout":{"type":"default"}} -->
<div class="wp-block-group alignwide" style="padding-top:48px;padding-bottom:48px"><!-- wp:group {"className":"wpc-hub-head"} -->
<div class="wp-block-group wpc-hub-head"><!-- wp:paragraph {"className":"is-style-eyebrow"} -->
<p class="is-style-eyebrow"><?php esc_html_e( 'Mentoring', 'wpcredits-theme' ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:heading -->
<h2 class="wp-block-heading"><?php esc_html_e( 'What the mentoring adds up to', 'wpcredits-theme' ); ?></h2>
<!-- /wp:heading --></div>
<!-- /wp:group -->

<!-- wp:wpcredits/mentor-impact-section {"section":"mentoring"} /-->

<!-- wp:wpcredits/mentor-impact-section {"section":"teams"} /--></div>
<!-- /wp:group -->

<!-- wp:group {"align":"wide","style":{"spacing":{"padding":{"top":"0","bottom":"48px"}}},"layout":{"type":"default"}} -->
<div class="wp-block-group alignwide" style="padding-top:0;padding-bottom:48px"><!-- wp:buttons -->
<div class="wp-block-buttons"><!-- wp:button {"className":"wpc-button--large"} -->
<div class="wp-block-button wpc-button--large"><a class="wp-block-button__link wp-element-button" href="<?php echo esc_url( home_url( '/mentors/' ) ); ?>"><?php esc_html_e( 'Meet the mentors', 'wpcredits-theme' ); ?></a></div>
<!-- /wp:button -->

<!-- wp:button {"className":"is-style-outline wpc-button--large"} -->
<div class="wp-block-button is-style-outline wpc-button--large"><a class="wp-block-button__link wp-element-button" href="<?php echo esc_url( wpcredits_mentor_application_url() ); ?>"><?php esc_html_e( 'Become a mentor', 'wpcredits-theme' ); ?></a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons --></div>
<!-- /wp:group -->
