<?php
/**
 * Title: Partners page, the sponsor application
 * Slug: wpcredits/partners-apply
 * Categories: wpcredits
 * Description: A card that leads a company to the sponsor application, to close the page.
 * Keywords: partners, sponsors, apply
 * Viewport Width: 1400
 *
 * The application is the site's own page, read when the pattern renders.
 *
 * @package WPCredits_Theme
 */

?>
<!-- wp:group {"align":"wide","anchor":"apply","className":"wpc-partners-apply wpc-hub-anchored","style":{"spacing":{"padding":{"top":"48px","bottom":"48px"}}},"layout":{"type":"default"}} -->
<div id="apply" class="wp-block-group alignwide wpc-partners-apply wpc-hub-anchored" style="padding-top:48px;padding-bottom:48px"><!-- wp:group {"className":"is-style-card wpc-hub-cta__card wpc-partners-apply__card","layout":{"type":"default"}} -->
<div class="wp-block-group is-style-card wpc-hub-cta__card wpc-partners-apply__card"><!-- wp:heading {"fontSize":"large"} -->
<h2 class="wp-block-heading has-large-font-size"><?php esc_html_e( 'Become a sponsor', 'wpcredits-theme' ); ?></h2>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"wpc-hub-cta__text"} -->
<p class="wpc-hub-cta__text"><?php esc_html_e( 'Tell us about your company in the sponsor application.', 'wpcredits-theme' ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:buttons -->
<div class="wp-block-buttons"><!-- wp:button {"className":"wpc-button--large"} -->
<div class="wp-block-button wpc-button--large"><a class="wp-block-button__link wp-element-button" href="<?php echo esc_url( wpcredits_hub_url( 'sponsor_application' ) ); ?>"><?php esc_html_e( 'Open the sponsor application', 'wpcredits-theme' ); ?></a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons --></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
