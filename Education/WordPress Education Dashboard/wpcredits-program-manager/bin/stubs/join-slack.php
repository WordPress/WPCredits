<?php
/**
 * How to join Slack, as far as a dashboard's menu and the registration page ask for it: the line's words and the
 * steps on the FAQ page. The real one, `WPCPM_Help_Center_Content::join_slack()`, is checked in
 * bin/test-help-center.php, with the page that takes over while there is no FAQ page.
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
