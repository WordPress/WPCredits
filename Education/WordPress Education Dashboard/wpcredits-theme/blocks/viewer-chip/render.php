<?php
/**
 * Server render for the viewer chip.
 *
 * Who is signed in, whether they hold the plugin's Mentor role, and whether the
 * mentor page exists are all request-time facts, which is why the header carries
 * a dynamic block here rather than static links.
 *
 * Each link names its page by its product name, Student Report Card and Mentor
 * Report Card, whoever is signed in, as the plugin's toolbar does, so the header and
 * the admin bar never disagree about what the same page is called. An administrator
 * looking at somebody else's page is told whose it is by the page's own "Viewing as"
 * switcher.
 *
 * @package WPCredits_Theme
 */

// Signed out, Log in is the plain login address, naming no page to return to: the plugin then
// sends each person to their own page as they sign in, a student to the Student Report Card, a
// mentor to the Mentor Report Card, an institution contact or a sponsor to their dashboard. Until
// 1.32.11 it named the mentor page, and everyone but a mentor landed on that page's "no access"
// screen (WordPress/WPCredits#290).
if ( ! is_user_logged_in() ) {
	printf(
		// get_block_wrapper_attributes() returns an already-escaped attribute
		// string; running it through an escaper again would mangle the quotes.
		'<div %1$s><a class="wpc-viewer__signin" href="%2$s">%3$s</a></div>',
		get_block_wrapper_attributes( array( 'class' => 'wpc-viewer wpc-viewer--guest' ) ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		esc_url( wp_login_url() ),
		esc_html__( 'Log in', 'wpcredits-theme' )
	);

	return;
}

$wpcredits_page = wpcredits_mentor_page_url();

$wpcredits_user = wp_get_current_user();

$wpcredits_can_manage = wpcredits_plugin_active() && class_exists( 'WPCPM_Roles' )
	&& current_user_can( WPCPM_Roles::CAP_MANAGE );
$wpcredits_is_mentor  = wpcredits_viewer_is_mentor();
$wpcredits_on_page    = wpcredits_is_mentor_page();

// A student's own page. Shown alongside the mentor link rather than instead of it:
// somebody can legitimately be both, and hiding one of them would strand them.
$wpcredits_student_page = wpcredits_student_page_url();
$wpcredits_is_student   = class_exists( 'WPCPM_Students_Dashboard' )
	&& WPCPM_Students_Dashboard::is_student();
$wpcredits_on_student   = wpcredits_is_student_page();

// The name beside the picture is the first name, as in the dashboards' own bar.
$wpcredits_first = trim( (string) $wpcredits_user->first_name );

if ( '' === $wpcredits_first ) {
	$wpcredits_first = (string) strtok( trim( (string) $wpcredits_user->display_name ), ' ' );
}

// The picture opens the reader's own links, where a visitor has Log in (theme 1.32.41): the site's menu beside it is
// the same for everyone. Need help? is the handbook launcher's own block, which prints nothing for a reader outside
// the assistant's audience.
?>
<div <?php echo get_block_wrapper_attributes( array( 'class' => 'wpc-viewer' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Already-escaped attribute string from core. ?>>
	<details class="wpc-viewer__account">
		<summary class="wpc-viewer__summary">
			<span class="wpc-viewer__avatar" data-initials="<?php echo esc_attr( wpcredits_initials( $wpcredits_user->display_name ) ); ?>"><?php echo get_avatar( $wpcredits_user->ID, 56, '', '', array( 'class' => 'wpc-viewer__photo' ) ); ?></span>
			<span class="wpc-viewer__name"><?php echo esc_html( $wpcredits_first ); ?></span>
			<?php echo wpcredits_get_icon( 'chevron-down', 16, 'wpc-viewer__chevron' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The icon escapes its own attributes. ?>
			<span class="screen-reader-text"><?php esc_html_e( 'Your account', 'wpcredits-theme' ); ?></span>
		</summary>
		<div class="wpc-viewer__menu">
			<?php if ( '' !== $wpcredits_student_page && ( $wpcredits_is_student || $wpcredits_can_manage ) ) : ?>
				<a
					class="wpc-viewer__link<?php echo $wpcredits_on_student ? ' is-current' : ''; ?>"
					href="<?php echo esc_url( $wpcredits_student_page ); ?>"
					<?php echo $wpcredits_on_student ? 'aria-current="page"' : ''; ?>
				>
					<?php esc_html_e( 'Student Report Card', 'wpcredits-theme' ); ?>
				</a>
			<?php endif; ?>

			<?php if ( '' !== $wpcredits_page && ( $wpcredits_is_mentor || $wpcredits_can_manage ) ) : ?>
				<a
					class="wpc-viewer__link<?php echo $wpcredits_on_page ? ' is-current' : ''; ?>"
					href="<?php echo esc_url( $wpcredits_page ); ?>"
					<?php echo $wpcredits_on_page ? 'aria-current="page"' : ''; ?>
				>
					<?php esc_html_e( 'Mentor Report Card', 'wpcredits-theme' ); ?>
				</a>
			<?php endif; ?>

			<?php echo do_blocks( '<!-- wp:wpcredits/handbook-launcher /-->' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The theme's own block, which escapes what it prints. ?>

			<a class="wpc-viewer__logout" href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>">
				<?php esc_html_e( 'Log out', 'wpcredits-theme' ); ?>
			</a>
		</div>
	</details>
</div>
