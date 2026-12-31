<?php
/**
 * The Emails tool in wp-admin: gone from the menu once the Administrator Dashboard has a page, whole while it has none.
 *
 * What each block pins:
 *
 * - **The tool**: its name, its three presses and nothing else booted, and the status line the Tools screen prints.
 * - **While the dashboard has no page** the tool is listed and its screen draws the same pages, to the letter but for their
 *   addresses, and a press made there comes back there. Nobody is locked out.
 * - **Once it has one** each old address leads to its new place: the list, an email, the signature and footer, and the log
 *   with what it was narrowed to.
 * - **A form of a page opened before the move** is answered: an old Save lands on the new boxes with what was typed in them,
 *   to look at before it is stored, and the old form of the contact address saves nothing and is told where the setting is.
 * - **No word and no link of the plugin's sends anybody to the old screen.**
 *
 * Run from the plugin root:  php bin/test-emails-screen.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/emails-world.php';

const OLD = 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-emails';

new_administrator();

/** The tool's screen in wp-admin at an address: what follows its page's name there. */
function screen( $address = OLD ) {
	parse_str( (string) parse_url( $address, PHP_URL_QUERY ), $_GET );

	$_REQUEST = $_GET;
	$_POST    = array();

	ob_start();

	try {
		( new WPCPM_Emails() )->render_admin_page();
	} finally {
		$out = (string) ob_get_clean();
	}

	return $out;
}

echo "=== The tool ===\n";

$tool = new WPCPM_Emails();
$tool->boot();

ck( 'it is Emails at wpcpm-tool-emails, always ready, and keeps no setting', array( $tool->id(), $tool->label(), $tool->page_slug(), $tool->is_ready(), $tool->settings_keys() ), array( 'emails', 'Emails', 'wpcpm-tool-emails', true, array() ) );
ck( 'it boots its three presses and nothing else: the log boots from the plugin\'s bootstrap, and one place answers an address WordPress refuses', $GLOBALS['hooked'], array( 'admin_post_wpcpm_email_save', 'admin_post_wpcpm_email_restore', 'admin_post_wpcpm_email_test' ) );

/** An email in the log, sent this long ago. */
function sent_ago( $seconds ) {
	WPCPM_Mail_Log::add( array( 'sent_at' => gmdate( 'Y-m-d H:i:s', time() - $seconds ), 'to_email' => 'ben@example.test', 'module' => 'calls', 'template' => 'call-reminder', 'subject' => 'Reminder', 'status' => 'failed' ) );
}

$GLOBALS['opts'][ WPCPM_Mail_Log::OPT_PURGED ] = time();

$says = array( $tool->status_line() );
sent_ago( HOUR_IN_SECONDS );
sent_ago( 40 * DAY_IN_SECONDS );
$says[] = $tool->status_line();
$GLOBALS['wpdb']->drop_mail_log();
WPCPM_Mail_Log::reset();
$says[] = $tool->status_line();
$GLOBALS['wpdb']->create_mail_log();
WPCPM_Mail_Log::reset();
ck( 'its status line counts the last 30 days\' emails, or says that the log is not ready', $says, array( '0 emails in the last 30 days.', '1 email in the last 30 days.', 'The email log is not ready yet.' ) );

echo "\n=== The dashboard has a page ===\n";

ck( 'the tool is out of the menu and off the Tools screen', array( WPCPM_Admin_Redirects::emails_moved(), $tool->listed() ), array( true, false ) );

/** Where an old address leads. */
function leads( $query ) {
	parse_str( $query, $args );

	return WPCPM_Admin_Redirects::target( array( 'page' => 'wpcpm-tool-emails' ) + $args );
}

$log = EMAILS . '&wpcpm_emails=log';

foreach ( array(
	''                                         => EMAILS,
	'tab=templates'                            => EMAILS,
	'tab=settings'                             => EMAILS,
	'edit=invite-student'                      => EMAILS . '&wpcpm_emails_one=invite-student',
	'tab=templates&edit=invite-student'        => EMAILS . '&wpcpm_emails_one=invite-student',
	'tab=templates&edit=no-such-email'         => EMAILS,
	'tab=templates&edit=footer'                => EMAILS,
	'tab=templates&edit[]=invite-student'      => EMAILS,
	'tab=footer'                               => EMAILS . '&wpcpm_emails=footer',
	'tab=log'                                  => $log,
	'tab=log&status=failed'                    => $log . '&wpcpm_log_status=failed',
	'tab=log&s=a%2Bb%40example.test'           => $log . '&wpcpm_log_find=a%2Bb%40example.test',
	'tab=log&module=calls&type=mentor&email=call-reminder&when=7&paged=3' => $log . '&wpcpm_log_email=call-reminder&wpcpm_log_area=calls&wpcpm_log_type=mentor&wpcpm_log_when=7',
	'tab=log&when=range&from=2026-10-01&to=2026-10-02' => $log . '&wpcpm_log_from=2026-10-01&wpcpm_log_to=2026-10-02',
	'tab=log&from=2026-10-01'                  => $log . '&wpcpm_log_from=2026-10-01',
	'tab=log&when=today&from=2026-10-01'       => $log . '&wpcpm_log_when=today',
	'tab=log&status=nope&module=nope&type=nope&email=nope&when=nope&from=yesterday&to=2026-13-40' => $log,
) as $query => $place ) {
	ck( 'the old address "' . $query . '" leads to its place', leads( $query ), $place );
}

$GLOBALS['tool_out'] = true;
ck( 'on a site that takes the tool out it leads nowhere, as the pages are not there', leads( 'tab=log' ), '' );
$GLOBALS['tool_out'] = false;

/** What an old address answers when it is opened, or posted to: where the person is taken. */
function opened( $query = '', array $post = array() ) {
	parse_str( 'page=wpcpm-tool-emails&' . $query, $_GET );

	$_POST                  = $post;
	$GLOBALS['plugin_page'] = 'wpcpm-tool-emails';
	$went                   = 'left to WordPress';

	try {
		WPCPM_Admin_Redirects::handle_denied_page();
	} catch ( RedirectSignal $e ) {
		$went = $e->getMessage();
	} catch ( DieSignal $e ) {
		$went = 'died: ' . $e->getMessage();
	}

	unset( $GLOBALS['plugin_page'] );
	$_POST = array();

	return $went;
}

$went           = opened( 'tab=log&status=failed' );
$GLOBALS['can'] = false;
$refused        = opened( 'tab=log&status=failed' );
$GLOBALS['can'] = true;
ck( 'an Administrator who opens one is taken there, and anybody else keeps WordPress\'s refusal', array( $went, $refused ), array( $log . '&wpcpm_log_status=failed', 'left to WordPress' ) );

// The contact address was saved by a form of the old screen, which a page opened before the move still holds.
$old_form = array( WPCPM_Settings_Screen::SETTINGS_NONCE => 'nonce:' . WPCPM_Settings_Screen::SETTINGS_NONCE, 'wpcpm_tab' => 'tool:emails', 'mail_contact' => 'typed@example.test' );
$stored   = $GLOBALS['opts'];
$went     = opened( 'tab=footer', $old_form );
$left     = $GLOBALS['umeta'][ $GLOBALS['uid'] ][ WPCPM_Flash::META ] ?? array();
ck( 'the old form of the contact address saves nothing, and is told so on the page that has the setting', array( $went, $GLOBALS['opts'], $left['settings'] ?? null, $left['settings-scope'] ?? null ), array( WPCPM_Settings_View::group_url( 'emails' ), $stored, 'moved', 'tool:emails' ) );
ck( 'and a form with no nonce of its own is refused', opened( 'tab=footer', array( WPCPM_Settings_Screen::SETTINGS_NONCE => 'x' ) + $old_form ), 'died: The link you followed has expired.' );

echo "\n=== An editor opened before the move ===\n";

$ships  = WPCPM_Mail_Templates::original( 'invite-student' );
$editor = array( '_wpnonce' => 'nonce:wpcpm_email_save', 'wpcpm_email' => 'invite-student', 'wpcpm_edit_at' => '0', 'subject' => $ships['subject'], 'body' => $ships['body'] );

new_administrator();
$stored = $GLOBALS['opts'];
$boxes  = EMAILS . '&wpcpm_emails_one=invite-student&wpcpm_emails_do=edit';
$went   = array();

foreach ( array( array(), array( 'wpcpm_then' => 'test' ) ) as $button ) {
	$went[] = press( 'handle_save', $button + array( 'body' => $ships['body'] . "\n\nPRIVATE-MARKER." ) + $editor );
	$went[] = has( html_entity_decode( page( $boxes ), ENT_QUOTES | ENT_HTML5 ), 'PRIVATE-MARKER.</textarea>' );
}

ck( 'its Save and its Send me a test land on the email\'s boxes, with what was typed in them, and nothing is stored or sent', array( $went, $GLOBALS['opts'], $GLOBALS['mail'] ), array( array( $boxes, true, $boxes, true ), $stored, array() ) );
ck( 'the footer\'s Save lands on the footer\'s box, and an email the site does not have on the list', array(
	press( 'handle_save', array( 'wpcpm_email' => 'footer', 'body' => 'Kind regards' ) + $editor ),
	press( 'handle_restore', array( '_wpnonce' => 'nonce:wpcpm_email_restore', 'wpcpm_email' => 'nope' ) ),
	$GLOBALS['opts'],
), array( EMAILS . '&wpcpm_emails=footer&wpcpm_emails_do=edit', EMAILS, $stored ) );

echo "\n=== The dashboard has no page ===\n";

/** A page as the dashboard draws it, and the same page in wp-admin: what differs besides their addresses and the wrap. */
function unlike( $query ) {
	new_administrator();
	$there = (string) strstr( page( 'https://example.test/?' . $query ), '<p class="wpcpm-head__title">' );

	$GLOBALS['dashboard'] = '';
	new_administrator();
	$html                 = screen( OLD . '&' . $query );
	$GLOBALS['dashboard'] = DASHBOARD;

	$there = str_replace(
		array( esc_url( EMAILS ), DASHBOARD . '?wpcpm_view=settings&#038;', DASHBOARD, '<input type="hidden" name="wpcpm_view" value="emails" />', '<!-- the page\'s own messages -->' ),
		array( esc_url( OLD ), 'https://example.test/wp-admin/admin.php?page=wpcpm-settings&#038;tab=program&#038;', 'https://example.test/wp-admin/admin.php', '<input type="hidden" name="page" value="wpcpm-tool-emails" />', '' ),
		$there
	);
	$here  = preg_replace( '#</div>\z#', '', (string) strstr( $html, '<p class="wpcpm-head__title">' ) );

	if ( $there === $here ) {
		return '';
	}

	$at = strspn( $there ^ $here, "\0" );

	return 'there: ' . substr( $there, max( 0, $at - 60 ), 200 ) . "\nhere: " . substr( $here, max( 0, $at - 60 ), 200 );
}

$GLOBALS['dashboard'] = '';
$listed               = array( WPCPM_Admin_Redirects::emails_moved(), $tool->listed(), leads( 'tab=log' ) );
$urls                 = array( WPCPM_Emails_View::url(), WPCPM_Emails_View::url( 'footer', '', true ), WPCPM_Emails_View::url( '', 'invite-student' ), WPCPM_Email_Log_View::address( array( 'status' => 'failed' ) ) );
$html                 = screen();
$GLOBALS['dashboard'] = DASHBOARD;

ck( 'the tool is in the menu and on the Tools screen, and its address leads nowhere else', $listed, array( false, true, '' ) );
ck( 'every address of the pages is one of its screen\'s', $urls, array( OLD, OLD . '&wpcpm_emails=footer&wpcpm_emails_do=edit', OLD . '&wpcpm_emails_one=invite-student', OLD . '&wpcpm_emails=log&wpcpm_log_status=failed' ) );
ck( 'the screen is wp-admin\'s own, with one heading of the first level', array( 0 === strpos( $html, '<div class="wrap wpcpm-wrap wpcpm-wrap--emails wpcpm-administrator--emails"><header class="wpcpm-head"><div class="wpcpm-head__copy"><h1 class="screen-reader-text">Emails</h1>' ), substr_count( $html, '<h1' ), WPCPM_UI::surface() ), array( true, 1, '' ) );

foreach ( array(
	'Email texts'            => 'x=',
	'Email texts, narrowed'  => 'wpcpm_emails_find=invitation&wpcpm_emails_state=unedited',
	'one email'              => 'wpcpm_emails_one=session-reminder',
	'its boxes'              => 'wpcpm_emails_one=session-reminder&wpcpm_emails_do=edit',
	'the Email log, narrowed'                => 'wpcpm_emails=log&wpcpm_log_find=ben&wpcpm_log_status=failed',
) as $name => $query ) {
	ck( 'it draws ' . $name . ' as the dashboard does', unlike( $query ), '' );
}

$GLOBALS['dashboard'] = '';
$footer               = screen( OLD . '&wpcpm_emails=footer' );
$contact              = links_of( $footer )['Change the contact address'] ?? '';
$boxes                = forms_of( screen( OLD . '&wpcpm_emails=footer&wpcpm_emails_do=edit' ) );
$went                 = array( $contact );
new_administrator();
$forms                = forms_of( screen( OLD . '&wpcpm_emails_one=invite-student' ) );
$went[]               = press( 'handle_test', fields_of( $forms['wpcpm_email_test'] ?? '' ) );
$after                = screen( end( $went ) );
$form                 = forms_of( screen( OLD . '&wpcpm_emails_one=invite-student&wpcpm_emails_do=edit' ) )['wpcpm_email_save'] ?? '';
$went[]               = press( 'handle_save', array( 'body' => 'No link' ) + fields_of( $form ) );
$GLOBALS['dashboard'] = DASHBOARD;

ck( 'the signature and footer are read and edited there too', array( has( words_of( $footer ), 'Signature and footer' ), fields_of( $boxes['wpcpm_email_save'] ?? '' )['body'] ?? '' ), array( true, str_replace( "\n", "\r\n", WPCPM_Mail_Templates::original( WPCPM_Mail_Templates::FOOTER )['body'] ) ) );
ck( 'the contact address leads to its card, which is in wp-admin then too, and a press comes back to this screen and says what it did', array( $went, has( words_of( $after ), 'The test is on its way to your own address' ), count( $GLOBALS['mail'] ) ), array(
	array( 'https://example.test/wp-admin/admin.php?page=wpcpm-settings&tab=program&wpcpm_settings=emails#wpcpm-settings-mail-contact', OLD . '&wpcpm_emails_one=invite-student', OLD . '&wpcpm_emails_one=invite-student&wpcpm_emails_do=edit' ),
	true,
	1,
) );

$GLOBALS['can'] = false;
$died           = '';
try {
	screen();
} catch ( DieSignal $e ) {
	$died = $e->getMessage();
}
$GLOBALS['can'] = true;
ck( 'without the right to manage the program the screen draws nothing', $died, 'You do not have permission to manage the program.' );

echo "\n=== Every other place names the new one ===\n";

$words = array();
$links = array();
$read  = 0;

foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WPCPM_PLUGIN_DIR . 'includes', FilesystemIterator::SKIP_DOTS ) ) as $file ) {
	if ( 'php' !== $file->getExtension() ) {
		continue;
	}

	++$read;
	$code = (string) file_get_contents( $file->getPathname() );

	if ( 1 === preg_match( '/Tools > Emails/', $code ) ) {
		$words[] = $file->getBasename();
	}

	if ( has( $code, 'wpcpm-tool-emails' ) ) {
		$links[] = $file->getBasename();
	}
}

ck( 'the whole plugin is read', $read > 200, true );
ck( 'only the original text of an invitation says Tools > Emails: a changed word there would mark every edit of it as outdated', $words, array( 'invitations.php' ) );
ck( 'and only the table of the old addresses writes the old one', $links, array( 'class-wpcpm-admin-redirects.php' ) );

finish();
