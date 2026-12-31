<?php
/**
 * The Email log's address, for a suite of a card or a screen that links it: the page, then what it is narrowed to, as the
 * real `WPCPM_Email_Log_View::address()` writes them (bin/test-emails-screen.php and bin/test-email-log-view.php hold the
 * real one).
 */

const EMAIL_LOG = 'https://example.test/administrator-dashboard/?wpcpm_view=emails&wpcpm_emails=log';

class WPCPM_Email_Log_View {
	public static function address( array $asked = array() ): string {
		$url = EMAIL_LOG;

		foreach ( $asked as $name => $value ) {
			$url .= '&wpcpm_log_' . $name . '=' . $value;
		}

		return $url;
	}
}
