<?php
/**
 * How to join Slack and the FAQ page, as far as a dashboard's menu, its Tools and resources and the registration page
 * ask for them. The real ones, `WPCPM_Help_Center_Content::join_slack()` and `faq()`, are checked in
 * bin/test-help-center.php and bin/test-resources.php, with the page that takes over while there is no FAQ page.
 *
 * @package WPCreditsProgramManager
 */

class WPCPM_Help_Center_Content {
	public static function join_slack( $user = null ) {
		return array(
			'label'    => 'Join the WordPress Slack',
			'url'      => 'https://example.test/faq/#join-slack',
			'external' => false,
		);
	}

	public static function faq( WP_User $user ): ?array {
		return ! empty( $GLOBALS['no_faq'] ) ? null : array( 'label' => 'Frequently asked questions', 'url' => 'https://example.test/faq/', 'external' => false );
	}
}

/**
 * A page with the menu's line on how to join Slack taken out: the page as it was drawn before 1.123.142. A suite that
 * holds the hash of an older drawing reads it through this, so the hash still says that nothing else on the page moved.
 *
 * @param string $html The page.
 * @return string
 */
function without_join_slack( $html ) {
	return (string) preg_replace( '~<li><a class="wpcpm-frame__item" href="https://example\.test/faq/#join-slack">.*?</a></li>~s', '', (string) $html );
}

/**
 * A page with the menu's Tools and resources taken out: the page as it was drawn before 1.123.149, for a reader who had
 * no Tools there. For a suite that holds the hash of an older drawing, as `without_join_slack()`.
 *
 * @param string $html The page.
 * @return string
 */
function without_resources( $html ) {
	return (string) preg_replace( '~<li><a class="wpcpm-frame__item" href="[^"]*">(?:(?!</a>).)*<span[^>]*>Tools and resources</span>(?:(?!</a>).)*</a></li>~s', '', (string) $html );
}
