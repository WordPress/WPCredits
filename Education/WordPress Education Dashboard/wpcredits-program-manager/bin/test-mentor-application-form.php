<?php
/**
 * The mentor application form (1.122.31): `WPCPM_Mentor_Application_Form`.
 *
 * Design of 16 October 2026, section 4. What each block pins, and why:
 *
 * - **The questions are the Airtable form's eleven, in its order and with its labels** (section 2.3,
 *   the form as read on 16 October 2026), kept under site keys, never Airtable columns; the
 *   compliance declaration is the form's statement word for word, with its two links; the
 *   contribution areas are the one optional choice; the countries and the contribution teams are
 *   the site's own lists, the languages a fixed list in code.
 * - **Each answer is cleaned by its type.** The WordPress.org profile is a username or an address
 *   that names one on WordPress.org, reduced by the mentors sync's own rule, and anything else is
 *   refused, a host on its own and a page that is nobody's profile included; the hours take a
 *   decimal, held to one place; the free text refuses what the cleaner would take out of it, a "<"
 *   or a "%" alike; a country, a language or a team the lists do not offer is never stored.
 * - **A refused free text and profile come back as typed.** In their boxes, escaped and cut to the
 *   length of the box, from the stash alone: a row filed as spam stores none of it.
 * - **The sponsor form's order of checks**, read off the source in that order, and each exercised at
 *   its boundary with real submissions: the per-actor ceiling (counting posts whose nonce failed),
 *   the nonce, the switch, the honeypot (which files a row as spam before requiredness is asked), the
 *   dwell token, consent, requiredness, the site-wide degrade, content scoring.
 * - **Duplicates hold, read from the site alone**: another application in the queue or waiting for
 *   the course, by address or username; a mentor account of any standing by address, username or
 *   the profile the sync keeps; a mentor the last sync read. A closed application is no duplicate.
 * - **Two emails, gated as the sponsor form gates them**: the acknowledgement, with the confirming
 *   link and the program's Reply-To, for any row that is not spam; the notice for a new row only,
 *   through the `mentor_notify` setting. An acknowledgement the mail layer cannot hand off is
 *   recorded on the row as a signal, and the row is stored as it would have been.
 * - **The confirming link**: a bad signature and a page are one answer; the first visit confirms,
 *   the second says it was confirmed already.
 * - **The page**: closed for the public, with one sentence for an Administrator, while the switch is
 *   off, the policy missing or either list empty; the form when open, the country as the one field
 *   for a long list; the thank-you with the reference, in the owner's words when the block or the
 *   shortcode gives them; the page made with the Airtable form's introduction, or adopted as it is,
 *   never gated.
 *
 * Run from the plugin root:  php bin/test-mentor-application-form.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/mentor-applications.php';
require_once __DIR__ . '/stubs/settings-link.php';

$GLOBALS['mail']       = array();
$GLOBALS['notices']    = array();
$GLOBALS['settings']   = array();
$GLOBALS['disallowed'] = false;
$GLOBALS['enqueued']   = array();
$GLOBALS['registered'] = array();

function shortcode_atts( $pairs, $atts, $shortcode = '' ) {
	$out = array();
	foreach ( $pairs as $name => $default ) {
		$out[ $name ] = array_key_exists( $name, (array) $atts ) ? $atts[ $name ] : $default;
	}
	return $out;
}
function wp_style_is( $handle, $list = 'enqueued' ) {
	return isset( $GLOBALS['registered'][ $handle ] );
}
function wp_script_is( $handle, $list = 'enqueued' ) {
	return isset( $GLOBALS['registered'][ $handle ] );
}
function wp_register_style( $handle, $src, $deps = array(), $ver = false ) {
	$GLOBALS['registered'][ $handle ] = $src;
}
function wp_register_script( $handle, $src, $deps = array(), $ver = false, $footer = false ) {
	$GLOBALS['registered'][ $handle ] = $src;
}
function wp_enqueue_style( $handle ) {
	$GLOBALS['enqueued'][] = $handle;
}
function wp_enqueue_script( $handle ) {
	$GLOBALS['enqueued'][] = $handle;
}
function wp_check_comment_disallowed_list( $author, $email, $url, $comment, $ip, $agent ) {
	$GLOBALS['disallowed_asked'] = $comment;

	// A word to find in the text, or whether everything matches.
	return is_string( $GLOBALS['disallowed'] ) ? false !== strpos( $comment, $GLOBALS['disallowed'] ) : (bool) $GLOBALS['disallowed'];
}

/** The settings the form reads, as a check sets them. */
class WPCPM_Settings {
	public static function get() {
		return $GLOBALS['settings'];
	}
	public static function get_value( $key, $fallback = null ) {
		return array_key_exists( $key, $GLOBALS['settings'] ) ? $GLOBALS['settings'][ $key ] : $fallback;
	}
}

/** The mail layer at its contract: what a builder returns, to whom and under which id, or a refusal. */
class WPCPM_Mail {
	public static function send_to( $email, $context, $build, $locale = '' ) {
		if ( ! is_email( $email ) || ! is_callable( $build ) || ! empty( $GLOBALS['mail_fails'] ) ) {
			return false;
		}
		$mail              = (array) call_user_func( $build, $email );
		$mail['to']        = $email;
		$mail['context']   = $context;
		$GLOBALS['mail'][] = $mail;
		return true;
	}
	public static function site_name() {
		return 'WordPress Credits';
	}
}

/** Who the Administrators' notice goes to is the institutions module's; here, which setting it read. */
class WPCPM_Institutions {
	public static function notify_managers( $context, $build, $setting_key = 'agreement_notify' ) {
		$mail                 = (array) call_user_func( $build, null );
		$mail['context']      = $context;
		$mail['setting']      = $setting_key;
		$GLOBALS['notices'][] = $mail;
		return 1;
	}
}

// The name rule the test-institutions helper asks, and the record-ID reader it asks first.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsors-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-test-institutions.php';
// The real index, not a stand-in: the list of institutions a form may offer is its rule since
// 1.123.67, and a copy of that rule here would be the second copy the student form's suite
// refuses. Its rows are read from the option the harness already models
// (WordPress/WPCredits#302).
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-airtable.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-request.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ceiling.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-field-value.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-typed-text.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-form-guard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-flash.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-contribution-teams.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboards.php';
// The other names of a language, which a typed one is read by.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-impact.php';
require_once WPCPM_PLUGIN_DIR . 'includes/mail/class-wpcpm-mail-catalog.php';
require_once WPCPM_PLUGIN_DIR . 'includes/mail/class-wpcpm-mail-templates.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-countries-added.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-countries.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-application.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-admin-redirects.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-application-form.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-registration-form.php';

$fails = 0;
$total = 0;

function ck( $label, $got, $want ) {
	global $fails, $total;

	++$total;

	if ( $got === $want ) {
		printf( "ok   %s\n", $label );
		return;
	}

	++$fails;
	printf( "FAIL %s\n     got:  %s\n     want: %s\n", $label, var_export( $got, true ), var_export( $want, true ) );
}

/**
 * A site where the form is drawn: applications on, the page, the two lists, a privacy page of the
 * site's own, which the form no longer links (1.123.24), and nobody's mail sent yet.
 */
function reset_world() {
	$GLOBALS['opts']       = array();
	$GLOBALS['transients'] = array();
	$GLOBALS['posts']      = array();
	$GLOBALS['pmeta']      = array();
	$GLOBALS['users']      = array();
	$GLOBALS['umeta']      = array();
	$GLOBALS['slugs']      = array();
	$GLOBALS['mail']       = array();
	$GLOBALS['mail_fails'] = false;
	$GLOBALS['notices']    = array();
	$GLOBALS['uid']        = 0;
	$GLOBALS['manage']     = array();
	$GLOBALS['policy']     = 'https://example.test/privacy/';
	$GLOBALS['disallowed'] = false;
	$GLOBALS['next_id']    = 500;
	$GLOBALS['settings']   = array(
		'mentor_applications_enabled' => true,
		'application_trusted_proxy'   => '',
		'mail_contact'                => 'programs@example.test',
	);

	$_POST                      = array();
	$_GET                       = array();
	$_REQUEST                   = array();
	$_SERVER['REMOTE_ADDR']     = '203.0.113.7';
	$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (test)';

	$page              = new WP_Post();
	$page->ID          = 42;
	$page->post_type   = 'page';
	$page->post_status = 'publish';
	$GLOBALS['posts'][42] = $page;
	$GLOBALS['slugs'][42] = 'become-a-mentor';
	$GLOBALS['opts'][ WPCPM_Mentor_Application_Form::OPT_PAGE ] = 42;

	// Four institutions the site holds: two Confirmed, one still being talked to and one a test
	// institution, so the offered list is read against all three rules (WordPress/WPCredits#302).
	$GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ] = array(
		'v'    => WPCPM_Institutions_Index::VERSION,
		'read' => 1762300000,
		'rows' => array(
			'recINST0000000001' => array( 'name' => 'Universidad de Prueba', 'stage' => 'Confirmed' ),
			'recINST0000000002' => array( 'name' => 'Aalto University', 'stage' => 'Confirmed' ),
			'recINST0000000003' => array( 'name' => 'Still Talking College', 'stage' => 'Under Review' ),
			'recINST0000000004' => array( 'name' => 'TEST - Institution 20', 'stage' => 'Confirmed' ),
		),
	);

	$policy                    = new WP_Post();
	$policy->ID                = 43;
	$policy->post_type         = 'page';
	$policy->post_status       = 'publish';
	$policy->post_modified_gmt = '2026-08-20 11:30:00';
	$GLOBALS['posts'][43]                          = $policy;
	$GLOBALS['opts']['wp_page_for_privacy_policy'] = 43;

	// The site's own lists: the countries the institutions sync read, the teams the mentors sync read.
	$GLOBALS['opts'][ WPCPM_Countries::OPT_NAME ]       = array(
		'v'    => WPCPM_Countries::VERSION,
		'read' => 1,
		'rows' => array(
			'recCOUNTRY0000001' => array( 'name' => 'Poland', 'manager' => '', 'email' => '', 'calendly' => '' ),
			'recCOUNTRY0000002' => array( 'name' => 'Costa Rica', 'manager' => '', 'email' => '', 'calendly' => '' ),
		),
	);
	$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LOOKUPS ] = array(
		'v'     => WPCPM_Mentors_Sync::LOOKUPS_VERSION,
		'teams' => array(
			'recTEAM0000000001' => 'Polyglots',
			'recTEAM0000000002' => 'Core',
			'recTEAM0000000003' => 'Training',
		),
	);
}

/** A dwell token of a given age, signed the way the guard signs one for this form. */
function dwell_token( $age = 30 ) {
	$issued = time() - (int) $age;
	$random = wp_generate_password( 12, false, false );

	return $issued . '.' . $random . '.' . substr( wp_hash( WPCPM_Mentor_Application_Form::DWELL_SCOPE . '|' . $issued . '|' . $random . '|' . wp_create_nonce( WPCPM_Mentor_Application_Form::ACTION_SUBMIT ) ), 0, 32 );
}

/** The answers a good application carries, as the form posts them; null takes one out. */
function answers( array $more = array() ) {
	$values = array_merge(
		array(
			'name'      => 'Ada Okonjo',
			'email'     => 'ada@example.test',
			'profile'   => 'https://profiles.wordpress.org/ada-example/',
			'country'   => 'Poland',
			'teacher'   => 'No',
			'languages' => array( 'Polish', 'English' ),
			'expertise' => array( 'Training', 'Polyglots' ),
			'hours'     => '2,5',
			'sponsored' => 'No',
			'wants_sponsor' => 'Yes',
			'gpl'       => '1',
			'anything'  => 'I lead a meetup.',
			'consent'   => '1',
		),
		$more
	);

	return array_filter(
		$values,
		function ( $value ) {
			return null !== $value;
		}
	);
}

/**
 * Post the form once and answer with where it landed and what the stash holds.
 *
 * @param array $answers What to post.
 * @param array $extra   `token`, `honeypot`, `nonce`, `ip`.
 * @return array `outcome`, `stash`, `url`.
 */
function submit( array $answers, array $extra = array() ) {
	$_POST = array(
		'action'                                       => WPCPM_Mentor_Application_Form::ACTION_SUBMIT,
		'_wpnonce'                                     => array_key_exists( 'nonce', $extra ) ? $extra['nonce'] : wp_create_nonce( WPCPM_Mentor_Application_Form::ACTION_SUBMIT ),
		WPCPM_Mentor_Application_Form::FIELD_ANSWERS   => wp_slash( $answers ),
		WPCPM_Mentor_Application_Form::TOKEN_FIELD     => array_key_exists( 'token', $extra ) ? $extra['token'] : dwell_token(),
		WPCPM_Mentor_Application_Form::HONEYPOT        => isset( $extra['honeypot'] ) ? $extra['honeypot'] : '',
	);

	if ( isset( $extra['ip'] ) ) {
		$_SERVER['REMOTE_ADDR'] = $extra['ip'];
	}

	$out = run( array( 'WPCPM_Mentor_Application_Form', 'handle_submit' ) );

	return landed( str_replace( 'redirect: ', '', $out['stop'] ) );
}

/** Read a redirect the way the page behind it would. */
function landed( $url ) {
	$stash = array();

	if ( preg_match( '/[?&]' . WPCPM_Mentor_Application_Form::QUERY_STASH . '=([^&]+)/', $url, $id ) ) {
		$stash = (array) get_transient( WPCPM_Mentor_Application_Form::TRANSIENT_PREFIX . $id[1] );
	} elseif ( preg_match( '/[?&]' . WPCPM_Mentor_Application_Form::QUERY_OUTCOME . '=([^&]+)/', $url, $said ) ) {
		$stash = array( 'outcome' => $said[1] );
	}

	return array(
		'outcome' => isset( $stash['outcome'] ) ? $stash['outcome'] : '',
		'stash'   => $stash,
		'url'     => $url,
	);
}

/** Every application row, oldest first. */
function rows() {
	return WPCPM_Mentor_Application::applications( WPCPM_Mentor_Application::states() );
}

/** The one row this check made, or null. */
function only_row() {
	$rows = rows();

	return 1 === count( $rows ) ? $rows[0] : null;
}

/** One method of a class's source, up to the end of its body. */
function method_body( $src, $name ) {
	$body = substr( $src, (int) strpos( $src, 'function ' . $name . '(' ) );

	return substr( $body, 0, (int) strpos( $body, "\n\t}\n" ) );
}

echo "=== The hooks ===\n";

reset_world();
$GLOBALS['hooks'] = array();
WPCPM_Mentor_Application_Form::init();
ck(
	'the form posts, and the confirming link lands, for visitors signed in and signed out alike',
	array( isset( $GLOBALS['hooks']['admin_post_nopriv_wpcpm_mentor_apply'] ), isset( $GLOBALS['hooks']['admin_post_wpcpm_mentor_apply'] ), isset( $GLOBALS['hooks']['admin_post_nopriv_wpcpm_mentor_apply_verify'] ), isset( $GLOBALS['hooks']['admin_post_wpcpm_mentor_apply_verify'] ), isset( $GLOBALS['hooks']['template_redirect'] ) ),
	array( true, true, true, true, true )
);

echo "\n=== The questions ===\n";

ck(
	'the questions are the Airtable form\'s eleven, in its order, with its labels, under the site\'s own keys, with the Mentors table\'s three sponsorship questions after the hours since 1.123.52, and the institution a teacher names after the teacher question since 1.123.67',
	array_map(
		function ( $spec ) {
			return $spec['label'];
		},
		WPCPM_Mentor_Application_Form::fields()
	),
	array(
		'name'      => 'Full name',
		'email'     => 'Email',
		'profile'   => 'WordPress.org profile URL',
		'country'   => 'Country',
		'teacher'   => 'Are you a teacher from a WordPress Credits participating institution?',
		'institution' => 'Which institution do you teach at?',
		'languages' => 'Languages in which you could mentor students',
		'expertise' => 'In which WordPress contribution areas do you have expertise?',
		'hours'     => 'Available hours per week to mentor students',
		'sponsored' => 'Are you sponsored to contribute to WordPress?',
		'sponsor_company' => 'Which company sponsors you?',
		'wants_sponsor' => 'Would you like to be on the list of mentors looking for a sponsor?',
		'gpl'       => 'Compliance declaration',
		'anything'  => 'Anything else you\'d like us to know?',
		'consent'   => 'Privacy policy',
	)
);
ck(
	'the compliance declaration\'s box carries the form\'s statement word for word, its two links to the license and the trademark policy, and nothing else',
	array( wp_strip_all_tags( WPCPM_Mentor_Application_Form::fields()['gpl']['box'] ), preg_match_all( '#<a href="([^"]+)">([^<]+)</a>#', WPCPM_Mentor_Application_Form::fields()['gpl']['box'], $declared, PREG_SET_ORDER ), array_map( function ( $link ) { return $link[2] . ' ' . $link[1]; }, $declared ) ),
	array( 'I confirm that I comply with the GPL and do not violate, endorse, or work for companies that violate the WordPress trademark, misuse the WordPress name or logo, or distribute non-GPL-compliant derivatives of WordPress.', 2, array( 'GPL https://wordpress.org/about/license/', 'WordPress trademark https://wordpressfoundation.org/trademark-policy/' ) )
);
ck(
	'the required ones: everything but the contribution areas, the sponsor\'s company (asked of a sponsored applicant only, below) and the free text',
	array_keys( array_filter( WPCPM_Mentor_Application_Form::fields(), function ( $spec ) { return ! empty( $spec['required'] ); } ) ),
	array( 'name', 'email', 'profile', 'country', 'teacher', 'languages', 'hours', 'sponsored', 'wants_sponsor', 'gpl', 'consent' )
);
ck(
	'the help is the form\'s: where a profile is, as many languages and areas as apply, none for somebody new to contributing',
	array( WPCPM_Mentor_Application_Form::fields()['profile']['help'], WPCPM_Mentor_Application_Form::fields()['languages']['help'], WPCPM_Mentor_Application_Form::fields()['expertise']['help'] ),
	array( 'Your profile\'s address, which is https://profiles.wordpress.org/ followed by your username, or just your username. If you do not have a profile yet, create one at https://login.wordpress.org/register.', 'Add as many as apply.', 'This refers to your experience as a WordPress.org contributor. Add as many as apply. If you are new to contributing, select nothing.' )
);
ck( 'the countries are the site\'s own list, by name, A to Z', WPCPM_Mentor_Application_Form::countries(), array( 'Costa Rica', 'Poland' ) );
ck( 'and so are the contribution teams', WPCPM_Mentor_Application_Form::teams(), array( 'Core', 'Polyglots', 'Training' ) );
ck( 'the languages are a fixed list, A to Z, each once', array( count( WPCPM_Mentor_Application_Form::languages() ), WPCPM_Mentor_Application_Form::languages() === array_values( array_unique( WPCPM_Mentor_Application_Form::languages() ) ), array_slice( WPCPM_Mentor_Application_Form::languages(), 0, 3 ) ), array( 43, true, array( 'Bengali', 'Catalan', 'Croatian' ) ) );
$in_order = WPCPM_Mentor_Application_Form::languages();
sort( $in_order, SORT_STRING );
ck( 'Czech, Dutch, Swedish and Ukrainian are among them, each in its place', array( array_values( array_intersect( WPCPM_Mentor_Application_Form::languages(), array( 'Czech', 'Dutch', 'Swedish', 'Ukrainian' ) ) ), WPCPM_Mentor_Application_Form::languages() === $in_order ), array( array( 'Czech', 'Dutch', 'Swedish', 'Ukrainian' ), true ) );

echo "\n=== Each answer, cleaned ===\n";

$profile = array();
foreach ( array( '@ada-example', 'ada-example', 'https://profiles.wordpress.org/ada-example/', 'HTTPS://PROFILES.WORDPRESS.ORG/Ada-Example/profile/', ' ada-example ', 'profiles.wordpress.org/ada-example', 'https://wordpress.org/support/users/ada-example/', 'https://profiles.wordpress.org/ada-example', 'https://profiles.wordpress.org/ada-example?locale=en', 'https://wordpress.org/support/users/ada-example', 'www.wordpress.org/support/users/Ada-Example/topics/' ) as $typed ) {
	$profile[ $typed ] = WPCPM_Mentor_Application_Form::clean( 'profile', $typed )['value'];
}
ck( 'a profile is a username, with or without its @, or an address that names one on WordPress.org (the first segment on profiles.wordpress.org, /support/users/<username> on wordpress.org, more path after it allowed), and each is kept as the username', $profile, array_fill_keys( array_keys( $profile ), 'ada-example' ) );
$refused = array();
foreach ( array( 'Ada Example', 'https://github.com/ada-example', 'https://www.linkedin.com/in/ada-example/', 'https://example.test/about', 'my site: ada.example.test', 'https://wordpress.org/', '@@ada-example' ) as $typed ) {
	$refused[ $typed ] = WPCPM_Mentor_Application_Form::clean( 'profile', $typed )['problem'];
}
ck( 'anything else is refused, a name, a link to another site, an address on WordPress.org that names nobody, and a second @', $refused, array_fill_keys( array_keys( $refused ), 'bad_profile' ) );
$hosts = array();
foreach ( array( 'https://wordpress.org', 'wordpress.org', 'wordpress.org?x=1', 'www.wordpress.org', 'https://profiles.wordpress.org', 'profiles.wordpress.org', '.', '-', '..', '_', '@.' ) as $typed ) {
	$hosts[ $typed ] = WPCPM_Mentor_Application_Form::clean( 'profile', $typed )['problem'];
}
ck( 'a host on its own, and text with no letter or digit in it, have the shape of a username and are refused, kept as no username', $hosts, array_fill_keys( array_keys( $hosts ), 'bad_profile' ) );
$nobody = array();
foreach ( array( 'https://profiles.wordpress.org/', 'https://profiles.wordpress.org/ada-example extra/', 'https://wordpress.org/plugins/akismet/', 'https://wordpress.org/support/users/', 'https://wordpress.org/support/forums/', 'https://wordpress.org/support/plugin/akismet/', 'https://wordpress.org/support/topic/hello-world/', 'https://www.wordpress.org/about/' ) as $typed ) {
	$nobody[ $typed ] = WPCPM_Mentor_Application_Form::clean( 'profile', $typed )['problem'];
}
ck( 'and so is any other path on those hosts, which names nobody: no username, words after it that are no path, a plugin, a forum, a topic', $nobody, array_fill_keys( array_keys( $nobody ), 'bad_profile' ) );
$components = array();
foreach ( array( 'profile', 'profiles', 'activity', 'badges', 'notifications', 'messages' ) as $component ) {
	$components[ $component ] = WPCPM_Mentor_Application_Form::clean( 'profile', 'https://profiles.wordpress.org/' . $component . '/' )['problem'];
}
ck( 'and so is a component of a profile on its own, which the sync leaves out of an address', $components, array_fill_keys( array_keys( $components ), 'bad_profile' ) );
$segments = array();
foreach ( array( 'https://profiles.wordpress.org/adaexample/profile/', 'https://profiles.wordpress.org/adaexample/activity/forums/', 'https://wordpress.org/support/users/adaexample/topics/', 'https://www.wordpress.org/support/users/adaexample/replies/page/2/' ) as $typed ) {
	$segments[ $typed ] = WPCPM_Mentor_Application_Form::clean( 'profile', $typed )['value'];
}
ck( 'the username is the first path segment on profiles.wordpress.org and the one after /support/users/ on wordpress.org, whatever path follows it', $segments, array_fill_keys( array_keys( $segments ), 'adaexample' ) );
ck(
	'an empty one is left for requiredness, an array refused, and the refusal says what to give',
	array( WPCPM_Mentor_Application_Form::clean( 'profile', '' ), WPCPM_Mentor_Application_Form::clean( 'profile', array( 'x' ) )['problem'], submit( answers( array( 'profile' => 'Ada Example' ) ) )['stash']['problems']['profile'] ?? null ),
	array( array( 'ok' => true, 'value' => '', 'problem' => '' ), 'not_scalar', 'bad_profile' )
);
ck(
	'a country on the list is kept by name, one off it refused',
	array( WPCPM_Mentor_Application_Form::clean( 'country', 'Poland' )['value'], WPCPM_Mentor_Application_Form::clean( 'country', 'Atlantis' )['problem'], WPCPM_Mentor_Application_Form::clean( 'country', 'recCOUNTRY0000001' )['problem'] ),
	array( 'Poland', 'bad_choice', 'bad_choice' )
);
ck(
	'languages and teams keep the listed ones, each once, in the list\'s order, and drop the rest',
	array( WPCPM_Mentor_Application_Form::clean( 'languages', array( 'Polish', 'Klingon', 'English', 'Polish' ) )['value'], WPCPM_Mentor_Application_Form::clean( 'expertise', 'Core' )['value'], WPCPM_Mentor_Application_Form::clean( 'expertise', array( array( 'Core' ) ) )['value'] ),
	array( array( 'English', 'Polish' ), array( 'Core' ), array() )
);
$hours = array();
foreach ( array( '2.5', '2.25', '3', '3.0', '2,5', '40', '2' ) as $typed ) {
	$hours[ $typed ] = WPCPM_Mentor_Application_Form::clean( 'hours', $typed )['value'];
}
ck( 'hours take a decimal, held to one place, a comma read as the point, and kept as the number they then read', $hours, array( '2.5' => '2.5', '2.25' => '2.3', '3' => '3', '3.0' => '3', '2,5' => '2.5', '40' => '40', '2' => '2' ) );
// Mentoring asks for at least two hours a week (the owner, 31 Dec 2026), so the form takes no less. A mentor already in
// the program who offers less keeps what is on record: that is the mentor's own page, not this form.
ck( 'fewer than two hours a week is refused, two is taken',
	array( WPCPM_Mentor_Application_Form::clean( 'hours', '1.9' )['problem'], WPCPM_Mentor_Application_Form::clean( 'hours', '2' )['problem'], WPCPM_Mentor_Application_Form::clean( 'hours', '2' )['value'] ?? null ),
	array( 'below_min', '', '2' ) );
ck(
	'and are held between 2 and 40, a word refused, an empty answer left for requiredness',
	array( WPCPM_Mentor_Application_Form::clean( 'hours', '0.5' )['problem'], WPCPM_Mentor_Application_Form::clean( 'hours', '40.1' )['problem'], WPCPM_Mentor_Application_Form::clean( 'hours', 'two' )['problem'], WPCPM_Mentor_Application_Form::clean( 'hours', '' )['value'], WPCPM_Mentor_Application_Form::clean( 'hours', array( '2' ) )['problem'] ),
	array( 'below_min', 'above_max', 'not_a_number', '', 'not_scalar' )
);
ck(
	'the teacher question takes Yes or No and nothing else; the declaration is ticked by the value its box carries alone',
	array( WPCPM_Mentor_Application_Form::clean( 'teacher', 'Yes' )['value'], WPCPM_Mentor_Application_Form::clean( 'teacher', 'maybe' )['problem'], WPCPM_Mentor_Application_Form::clean( 'gpl', '1' )['value'], WPCPM_Mentor_Application_Form::clean( 'gpl', 'yes' )['value'] ),
	array( 'Yes', 'bad_choice', true, false )
);
ck(
	'the free text refuses what the cleaner would take out of it, and keeps a lone "<", quotes, an ampersand and an apostrophe',
	array( WPCPM_Mentor_Application_Form::clean( 'anything', 'I wrote the <Navigation> block docs.' )['problem'], WPCPM_Mentor_Application_Form::clean( 'anything', 'a < b' )['ok'], WPCPM_Mentor_Application_Form::clean( 'anything', 'Tom & Jerry\'s "quote"' )['value'] ),
	array( 'markup', true, 'Tom & Jerry\'s "quote"' )
);
ck(
	'a "%" and two hexadecimal digits are refused as well, since the cleaner would take them for a URL octet, and a "%" before anything else is kept',
	array( WPCPM_Mentor_Application_Form::clean( 'anything', 'I get 10%cashback' )['problem'], WPCPM_Mentor_Application_Form::clean( 'anything', 'Save 50% now' )['ok'] ),
	array( 'markup', true )
);
ck(
	'and an empty choice of contribution areas is an answer, not a blank',
	array( WPCPM_Mentor_Application_Form::clean( 'expertise', array() )['value'], submit( answers( array( 'expertise' => null ) ) )['outcome'] ),
	array( array(), 'sent' )
);
ck( 'a key nobody asks about is refused', WPCPM_Mentor_Application_Form::clean( 'role', 'administrator' )['problem'], 'unknown_field' );

echo "\n=== Sponsorship (1.123.52) ===\n";

$sponsorship = WPCPM_Mentor_Application_Form::fields();
ck( 'the three are a Yes or No, a line of text up to 120 characters and a Yes or No, in the part about you and the program',
	array( $sponsorship['sponsored']['type'], $sponsorship['sponsor_company']['type'], $sponsorship['sponsor_company']['maxlength'], $sponsorship['wants_sponsor']['type'], array_unique( array( $sponsorship['sponsored']['group'], $sponsorship['sponsor_company']['group'], $sponsorship['wants_sponsor']['group'] ) ) ),
	array( 'yesno', 'text', 120, 'yesno', array( 'program' ) ) );
ck( 'each with its help line: what sponsored means, that the company is asked of a sponsored applicant, and what sponsors see of the list and when',
	array( $sponsorship['sponsored']['help'], $sponsorship['sponsor_company']['help'], $sponsorship['wants_sponsor']['help'] ),
	array(
		'Sponsored means a company pays for the time you give to WordPress.org.',
		'Only if you answered Yes above.',
		'Sponsors see this list on their Sponsor Dashboard once you are an active mentor and are not sponsored: your name, your WordPress.org profile photo, your contribution areas and how many students you have had.',
	) );

reset_world();
$no_company = submit( answers( array( 'sponsored' => 'Yes' ) ) );
ck( 'a sponsored applicant who names no company is asked for it, and nothing is stored',
	array( $no_company['stash']['problems']['sponsor_company'] ?? null, count( rows() ) ),
	array( 'company_needed', 0 ) );
$said_company = new ReflectionMethod( 'WPCPM_Mentor_Application_Form', 'problem_text' );
$said_company->setAccessible( true );
ck( 'in a sentence of its own', $said_company->invoke( null, 'company_needed' ), 'Name the company that sponsors you.' );

reset_world();
$named = submit( answers( array( 'sponsored' => 'Yes', 'sponsor_company' => '  Acme Hosting ', 'wants_sponsor' => 'No' ) ) );
$named_row = only_row();
ck( 'one who names it is sent, and the three answers are kept',
	array( $named['outcome'], array_intersect_key( $named_row ? WPCPM_Mentor_Application::fields_of( $named_row ) : array(), array_flip( array( 'sponsored', 'sponsor_company', 'wants_sponsor' ) ) ) ),
	array( 'sent', array( 'sponsored' => 'Yes', 'sponsor_company' => 'Acme Hosting', 'wants_sponsor' => 'No' ) ) );

reset_world();
$not_sponsored = submit( answers( array( 'sponsored' => 'No', 'sponsor_company' => 'Acme Hosting' ) ) );
$not_row       = only_row();
ck( 'a company typed beside a No is not kept: the answer that counts is the No',
	array( $not_sponsored['outcome'], $not_row ? WPCPM_Mentor_Application::fields_of( $not_row )['sponsor_company'] : null ),
	array( 'sent', '' ) );

reset_world();
$unsaid = submit( answers( array( 'sponsored' => null, 'wants_sponsor' => null, 'sponsor_company' => 'Acme Hosting' ) ) );
ck( 'both Yes or No questions must be answered, and a company typed while the first is unanswered comes back in its box',
	array( $unsaid['stash']['problems']['sponsored'] ?? null, $unsaid['stash']['problems']['wants_sponsor'] ?? null, $unsaid['stash']['problems']['sponsor_company'] ?? null, $unsaid['stash']['values']['sponsor_company'] ?? null ),
	array( 'required', 'required', null, 'Acme Hosting' ) );

echo "\n=== The checks, in the sponsor form's order ===\n";

// The order the design fixes, read off the source: each check must come before the next, so a
// reordering that every boundary below would survive fails here.
$submit_path = method_body( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-application-form.php' ), 'handle_submit' );
$offsets     = array(
	'actor'      => strpos( $submit_path, 'WPCPM_Form_Guard::claim_actor(' ),
	'nonce'      => strpos( $submit_path, 'wp_verify_nonce(' ),
	'closed'     => strpos( $submit_path, 'self::closed_reason()' ),
	'honeypot'   => strpos( $submit_path, 'WPCPM_Form_Guard::honeypot_filled(' ),
	'dwell'      => strpos( $submit_path, 'WPCPM_Form_Guard::check_token(' ),
	'answers'    => strpos( $submit_path, '$cleaned  = self::clean_all(' ),
	'required'   => strpos( $submit_path, 'self::add_required(' ),
	'consent'    => strpos( $submit_path, "self::clean( 'consent'" ),
	'site'       => strpos( $submit_path, 'WPCPM_Form_Guard::claim_site(' ),
	'scoring'    => strpos( $submit_path, 'self::score(' ),
	'duplicates' => strpos( $submit_path, 'self::duplicate_signals(' ),
	'store'      => strpos( $submit_path, 'WPCPM_Mentor_Application::store(' ),
	'mail'       => strpos( $submit_path, 'self::mail_applicant(' ),
	'notice'     => strpos( $submit_path, 'self::mail_administrators(' ),
);
$in_order    = $offsets;
asort( $in_order );
ck( 'the submit path reads in the order the design fixes, every one of its fourteen steps there', array( array_keys( $in_order ), in_array( false, $offsets, true ) ), array( array_keys( $offsets ), false ) );

reset_world();
for ( $i = 0; $i < WPCPM_Form_Guard::PER_HOUR; $i++ ) {
	submit( answers(), array( 'nonce' => 'nonce-stale' ) );
}
$busy = submit( answers( array( 'email' => 'six@example.test' ) ) );
ck( '1. the per-actor ceiling comes first: after five posts whose nonce failed, the sixth from one address in an hour is refused and stores nothing', array( $busy['outcome'], count( rows() ) ), array( 'busy-kept', 0 ) );

reset_world();
$expired = submit( answers(), array( 'nonce' => 'nonce-stale' ) );
ck( '2. a nonce that fails stores nothing and hands back every answer, the tick it was sent with among them', array( $expired['outcome'], count( rows() ), $expired['stash']['values']['name'] ?? null, $expired['stash']['values']['consent'] ?? null ), array( 'expired', 0, 'Ada Okonjo', true ) );

reset_world();
$GLOBALS['settings']['mentor_applications_enabled'] = false;
ck( '3. with the switch off, a post is closed and stores nothing', array( submit( answers() )['outcome'], count( rows() ) ), array( 'closed', 0 ) );

reset_world();
$honey = submit( answers(), array( 'honeypot' => 'https://spam.example.test' ) );
$row   = only_row();
ck( '4. the honeypot files the row as spam, says sent, and mails nobody', array( $honey['outcome'], $row ? WPCPM_Mentor_Application::state_of( $row ) : null, $row ? WPCPM_Mentor_Application::signals_of( $row ) : null, count( $GLOBALS['mail'] ), count( $GLOBALS['notices'] ) ), array( 'sent', 'spam', array( 'honeypot' ), 0, 0 ) );
reset_world();
$honey_blank = submit( answers( array( 'name' => '', 'languages' => array() ) ), array( 'honeypot' => 'https://spam.example.test' ) );
ck( '   and before requiredness: a honeypot post with blank answers is stored as spam, not sent back to be finished', array( $honey_blank['outcome'], only_row() ? WPCPM_Mentor_Application::state_of( only_row() ) : null ), array( 'sent', 'spam' ) );

reset_world();
$stale = submit( answers(), array( 'token' => dwell_token( 13 * HOUR_IN_SECONDS ) ) );
ck( '5. a stale token bounces with the answers', array( $stale['outcome'], count( rows() ), $stale['stash']['values']['name'] ?? null ), array( 'stale', 0, 'Ada Okonjo' ) );
$fast = submit( answers(), array( 'token' => dwell_token( 1 ) ) );
ck( '   a token seconds old holds the row, and its sender is acknowledged', array( $fast['outcome'], WPCPM_Mentor_Application::state_of( only_row() ), WPCPM_Mentor_Application::signals_of( only_row() ), count( $GLOBALS['mail'] ) ), array( 'sent', 'held', array( 'dwell-fast' ), 1 ) );
reset_world();
$forged = submit( answers(), array( 'token' => '1.abc.forged' ) );
ck( '   a token this site never signed is spam', array( $forged['outcome'], WPCPM_Mentor_Application::state_of( only_row() ) ), array( 'sent', 'spam' ) );

reset_world();
foreach ( array( null, '0', 'yes', '' ) as $tick ) {
	$refused = submit( answers( array( 'consent' => $tick ) ) );
	ck( sprintf( '8. consent %s refuses the whole submission, marked at the box, and stores nothing, not even as spam', var_export( $tick, true ) ), array( $refused['outcome'], $refused['stash']['problems'] ?? null, count( rows() ) ), array( 'again', array( 'consent' => 'consent' ), 0 ) );
}

reset_world();
$again = submit( answers( array( 'name' => '', 'gpl' => null, 'languages' => array(), 'profile' => 'https://example.test/' ) ) );
ck(
	'7. requiredness: each blank answer, an unticked statement and a profile that is no username come back marked, with the rest of the answers, and nothing is stored',
	array( $again['outcome'], $again['stash']['problems'] ?? null, $again['stash']['values']['email'] ?? null, count( rows() ) ),
	array( 'again', array( 'profile' => 'bad_profile', 'name' => 'required', 'languages' => 'required', 'gpl' => 'unticked' ), 'ada@example.test', 0 )
);
$again = page_after( $again );
ck( '   and the languages come back with their fold open under the sentence, where the summary\'s link leads', array(
	1 === preg_match( '#<div class="wpcpm-field wpcpm-field--languages has-problem" id="wpcpm-mentor-application-languages">.*?<span class="wpcpm-field__problem" id="wpcpm-mentor-application-languages-problem">[^<]+</span><details class="wpcpm-ui-ticks" data-wpcpm-ticks="Choose at least one" open>#', $again ),
	substr_count( $again, 'id="wpcpm-mentor-application-languages-problem"' ),
	false !== strpos( $again, '<a href="#wpcpm-mentor-application-languages">' ),
), array( true, 1, true ) );
$again = page_after( submit( answers( array( 'name' => '' ) ) ) );
ck( '   while ticked ones come back in a closed fold whose line names them', 1 === preg_match( '#data-wpcpm-ticks="Choose at least one"><summary [^>]*><span [^>]*>English, Polish</span>#', $again ), true );

reset_world();
for ( $i = 0; $i < WPCPM_Form_Guard::PER_DAY; $i++ ) {
	WPCPM_Ceiling::claim( WPCPM_Mentor_Application_Form::SITE_KEY, WPCPM_Form_Guard::PER_DAY, DAY_IN_SECONDS );
}
$degraded = submit( answers() );
ck( '9. past the day\'s forty the row is kept and held, and the Administrators are not mailed', array( $degraded['outcome'], WPCPM_Mentor_Application::state_of( only_row() ), WPCPM_Mentor_Application::signals_of( only_row() ), count( $GLOBALS['notices'] ) ), array( 'sent', 'held', array( 'site-ceiling' ), 0 ) );

reset_world();
submit( answers( array( 'anything' => 'https://a.example.test https://b.example.test https://c.example.test' ) ) );
ck( '10. three links in the free text hold the row', WPCPM_Mentor_Application::signals_of( only_row() ), array( 'links' ) );
reset_world();
$GLOBALS['disallowed'] = true;
submit( answers() );
ck( '   and so does a match on the site\'s disallowed list', WPCPM_Mentor_Application::signals_of( only_row() ), array( 'disallowed' ) );

echo "\n=== Another language, named by the applicant ===\n";

/** An answer to the languages question: what is ticked, the box Another language, and what its field holds. */
function speaks( array $ticked, $box, $name ) {
	return answers( array( 'languages' => array_filter( array_merge( $ticked, array( 'another' => $box ? '1' : '', 'name' => $name ) ), 'strlen' ) ) );
}
/** The languages the one application this check made holds. */
function spoken() {
	return only_row() ? WPCPM_Mentor_Application::fields_of( only_row() )['languages'] : 'no application';
}

reset_world();
submit( speaks( array( 'Polish', 'English' ), true, ' Icelandic ' ) );
ck( 'a language that is not on the list is kept, after the ticked ones', spoken(), array( 'English', 'Polish', 'Icelandic' ) );
reset_world();
submit( speaks( array(), false, 'Icelandic' ) );
ck( 'its name counts with the box not ticked, and is an answer by itself', spoken(), array( 'Icelandic' ) );
reset_world();
submit( speaks( array( 'English' ), true, 'bangla' ) );
ck( 'another name of one on the list becomes the one on the list', spoken(), array( 'Bengali', 'English' ) );

reset_world();
$unnamed = submit( speaks( array( 'Polish', 'English' ), true, '' ) );
$again   = page_after( $unnamed );
ck( 'the box ticked with no name: the form comes back and nothing is kept as an application', array( $unnamed['outcome'], count( rows() ), $unnamed['stash']['problems'] ), array( 'again', 0, array( 'languages' => 'language_missing' ) ) );
ck( '   the sentence is at the field, which is marked, in the open fold; the question itself is not marked', array(
	1 === preg_match( '#<p class="wpcpm-field wpcpm-field--another has-problem" data-wpcpm-another-name><label for="wpcpm-mentor-application-languages-name">Which language\?</label><input type="text" id="wpcpm-mentor-application-languages-name" name="wpcpm_mentor_application\[languages\]\[name\]" value="" maxlength="40" aria-invalid="true" aria-describedby="wpcpm-mentor-application-languages-name-problem" /><span class="wpcpm-field__problem" id="wpcpm-mentor-application-languages-name-problem">Name the language, or untick Another language\.</span></p>#', $again ),
	1 === preg_match( '#<div class="wpcpm-field wpcpm-field--languages" id="wpcpm-mentor-application-languages">.*?</span></span><details class="wpcpm-ui-ticks" data-wpcpm-ticks="Choose at least one" open><summary [^>]*><span [^>]*>English, Polish, Another language</span>#', $again ),
	false !== strpos( $again, 'id="wpcpm-mentor-application-languages-problem"' ),
), array( true, true, false ) );
ck( '   the summary at the top names the question and leads to the field', 1 === preg_match( '#<a href="\#wpcpm-mentor-application-languages-name">Languages in which you could mentor students</a>[^<]*Name the language, or untick Another language\.#', $again ), true );
ck( '   and everything ticked and typed is still there', array( 1 === preg_match( '#value="Polish" checked="checked"#', $again ), 1 === preg_match( '#value="English" checked="checked"#', $again ), 1 === preg_match( '#\[languages\]\[another\]" value="1" data-wpcpm-another checked="checked"#', $again ), false !== strpos( $again, 'I lead a meetup.' ) ), array( true, true, true, true ) );

reset_world();
$odd   = submit( speaks( array( 'Polish' ), false, 'C++ <b>& "more"</b>' ) );
$again = page_after( $odd );
ck( 'what is no name of a language is refused, and comes back as it was typed, with its box ticked', array(
	$odd['stash']['problems'], count( rows() ),
	false !== strpos( $again, 'name="wpcpm_mentor_application[languages][name]" value="C++ &lt;b&gt;&amp; &quot;more&quot;&lt;/b&gt;" maxlength="40" aria-invalid="true"' ),
	false !== strpos( $again, '>Name one language, with letters, spaces, hyphens, apostrophes and parentheses only.</span>' ),
	1 === preg_match( '#\[languages\]\[another\]" value="1" data-wpcpm-another checked="checked"#', $again ),
), array( array( 'languages' => 'language_letters' ), 0, true, true, true ) );
reset_world();
$long = submit( speaks( array( 'Polish' ), true, str_repeat( 'Long ', 9 ) ) );
ck( 'and so is a name longer than 40 characters', array( $long['stash']['problems'], false !== strpos( page_after( $long ), '>Use no more than 40 characters.</span>' ) ), array( array( 'languages' => 'language_long' ), true ) );

reset_world();
$again = page_after( submit( array_merge( speaks( array( 'Polish' ), true, 'Icelandic' ), array( 'name' => '' ) ) ) );
ck( 'a form that comes back for another question has the name in its field, and the closed line names it', array(
	1 === preg_match( '#data-wpcpm-ticks="Choose at least one"><summary [^>]*><span [^>]*>Polish, Icelandic</span>#', $again ),
	false !== strpos( $again, 'name="wpcpm_mentor_application[languages][name]" value="Icelandic" maxlength="40" />' ),
), array( true, true ) );

reset_world();
$GLOBALS['disallowed'] = 'Icelandic';
submit( speaks( array( 'English' ), true, 'Icelandic' ) );
ck( 'the site\'s disallowed list is asked about a typed name, as about the free text', array( WPCPM_Mentor_Application::signals_of( only_row() ), $GLOBALS['disallowed_asked'] ), array( array( 'disallowed' ), "I lead a meetup.\nIcelandic" ) );
reset_world();
submit( speaks( array( 'English' ), false, '' ) );
ck( '   and the names of the list, which nobody typed, are not', $GLOBALS['disallowed_asked'], 'I lead a meetup.' );

echo "\n=== Duplicates hold, read from the site alone ===\n";

reset_world();
submit( answers() );
$second = submit( answers( array( 'email' => 'ADA@example.test', 'profile' => 'someone-example' ) ) );
$rows   = rows();
ck( 'another open application with the same address, in any case, holds the second and marks it', array( WPCPM_Mentor_Application::state_of( $rows[0] ), WPCPM_Mentor_Application::state_of( $rows[1] ), WPCPM_Mentor_Application::signals_of( $rows[1] ) ), array( 'new', 'held', array( 'duplicate' ) ) );

reset_world();
submit( answers() );
WPCPM_Mentor_Application::decide( rows()[0]->ID, 'selected', 'selected', 7 );
submit( answers( array( 'email' => 'other@example.test', 'profile' => '@Ada-Example' ) ) );
ck( 'one waiting for the course with the same username holds it too', WPCPM_Mentor_Application::signals_of( rows()[1] ), array( 'duplicate' ) );

reset_world();
submit( answers() );
WPCPM_Mentor_Application::decide( rows()[0]->ID, 'declined', 'declined', 7 );
submit( answers() );
ck( 'but a declined one is no duplicate: the same person may apply again', array( WPCPM_Mentor_Application::state_of( rows()[1] ), WPCPM_Mentor_Application::signals_of( rows()[1] ) ), array( 'new', array() ) );

$mentor_cases = array(
	'an account with the address and the Mentor role'         => function () {
		an_account( 30, 'Ada Okonjo', 'ada@example.test', array( 'wpcpm_mentor' ) );
	},
	'a former mentor\'s account, named for the username, with a record and no role' => function () {
		an_account( 31, 'Ada Okonjo', 'old@example.test', array( 'subscriber' ), array( WPCPM_Mentors_Sync::META_RECORD_ID => 'recMENTOR00000001' ) );
		$GLOBALS['users'][31]->user_login = 'ada-example';
	},
	'an account whose kept profile is the same username'      => function () {
		an_account( 32, 'A. Okonjo', 'elsewhere@example.test', array( 'wpcpm_mentor' ), array( WPCPM_Mentors_Sync::META_PROFILE => 'https://profiles.wordpress.org/ada-example/' ) );
	},
	'a mentor the last mentors sync read from Airtable'       => function () {
		$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_SPONSORSHIP ] = array( 'rows' => array( 'recMENTOR00000002' => array( 'name' => 'Ada Okonjo', 'profile' => 'ada-example' ) ) );
	},
);
foreach ( $mentor_cases as $case => $plant ) {
	reset_world();
	$plant();
	submit( answers() );
	ck( sprintf( 'a mentor the site knows holds it: %s', $case ), array( WPCPM_Mentor_Application::state_of( only_row() ), WPCPM_Mentor_Application::signals_of( only_row() ) ), array( 'held', array( 'mentor' ) ) );
}
reset_world();
an_account( 33, 'Ada Okonjo', 'ada@example.test', array( 'wpcpm_student' ) );
submit( answers() );
ck( 'and an account with the address that is no mentor\'s holds nothing', WPCPM_Mentor_Application::state_of( only_row() ), 'new' );

echo "\n=== The row and the two emails ===\n";

reset_world();
$sent = submit( answers( array( 'anything' => 'Line one.' . "\r\n" . 'C:\\path & "quotes"' ) ) );
$row  = only_row();
ck( 'a good application lands as a new row, and the page says sent, with the reference and the address', array( $sent['outcome'], WPCPM_Mentor_Application::state_of( $row ), $sent['stash']['reference'] ?? null, $sent['stash']['email'] ?? null ), array( 'sent', 'new', 'MAPP-2026-0500', 'ada@example.test' ) );
ck(
	'the answers are kept cleaned, the username for the profile and the country by name, the statement as ticked, and no consent among them',
	WPCPM_Mentor_Application::fields_of( $row ),
	array(
		'name'      => 'Ada Okonjo',
		'email'     => 'ada@example.test',
		'profile'   => 'ada-example',
		'country'   => 'Poland',
		'teacher'   => 'No',
		'institution' => '',
		'languages' => array( 'English', 'Polish' ),
		'expertise' => array( 'Polyglots', 'Training' ),
		'hours'     => '2.5',
		'sponsored' => 'No',
		'sponsor_company' => '',
		'wants_sponsor' => 'Yes',
		'gpl'       => true,
		// As a browser posts a text box, each line break CRLF, and kept so.
		'anything'  => "Line one.\r\nC:\\path & \"quotes\"",
	)
);
// The address agreed to, WordPress.org's, with no post and no modified time: the site's own page is
// not what the applicant read (1.123.24).
$agreed = get_post_meta( $row->ID, WPCPM_Mentor_Application::META_CONSENT, true );
ck( 'the consent evidence names the sentence beside the box and the policy agreed to, no page of this site', array( $agreed['sentence'] ?? null, $agreed['url'] ?? null, $agreed['policy'] ?? null, $agreed['modified'] ?? null ), array( 'I confirm I have read the WordPress.org privacy policy and that my answers can be kept under it while the program reviews my application.', 'https://wordpress.org/about/privacy/', 0, '' ) );

$ack = $GLOBALS['mail'][0] ?? array();
ck( 'the acknowledgement goes to the address, under its own id, with the program\'s Reply-To', array( $ack['to'] ?? null, $ack['context'] ?? null, $ack['headers'] ?? null ), array( 'ada@example.test', 'mentor-application-received', array( 'Reply-To: programs@example.test' ) ) );
ck( 'and carries the automation\'s subject and greeting, and the link that confirms the address', array( $ack['subject'] ?? null, false !== strpos( $ack['body'] ?? '', WPCPM_Mentor_Application::verify_url( $row->ID ) ), 0 === strpos( $ack['body'] ?? '', "Hi!\n\n" ) ), array( 'Mentor application received - WordPress Credits Program', true, true ) );
$notice = $GLOBALS['notices'][0] ?? array();
ck( 'the Administrators are told through the mentor_notify setting, with the name, the profile and the queue, and none of the other answers', array( $notice['context'] ?? null, $notice['setting'] ?? null, false !== strpos( $notice['body'] ?? '', "Ada Okonjo, https://profiles.wordpress.org/ada-example/" ), false !== strpos( $notice['body'] ?? '', 'admin.php?page=wpcpm-mentors&tab=queue' ), false !== strpos( $notice['body'] ?? '', 'meetup' ), false !== strpos( $notice['subject'] ?? '', 'Ada' ) ), array( 'mentor-application-notice', 'mentor_notify', true, true, false, false ) );

reset_world();
$GLOBALS['settings']['mail_contact'] = '';
submit( answers( array( 'anything' => 'https://a.example.test https://b.example.test https://c.example.test' ) ) );
ck( 'a held row is acknowledged and the Administrators are not mailed; with no contact address, no Reply-To', array( count( $GLOBALS['mail'] ), count( $GLOBALS['notices'] ), $GLOBALS['mail'][0]['headers'] ?? null ), array( 1, 0, array() ) );

reset_world();
for ( $i = 0; $i < WPCPM_Form_Guard::MAIL_PER_RECIPIENT; $i++ ) {
	WPCPM_Ceiling::claim( WPCPM_Form_Guard::recipient_key( 'ada@example.test' ), WPCPM_Form_Guard::MAIL_PER_RECIPIENT, DAY_IN_SECONDS );
}
$fourth = submit( answers() );
ck( 'the fourth acknowledgement to one address in a day is not sent, and the row is marked as for the form\'s spent day', array( $fourth['outcome'], WPCPM_Mentor_Application::signals_of( only_row() ), count( $GLOBALS['mail'] ), WPCPM_Ceiling::count( WPCPM_Mentor_Application_Form::MAIL_KEY, DAY_IN_SECONDS ) ), array( 'sent-quiet', array( 'mail-ceiling' ), 0, 0 ) );

reset_world();
for ( $i = 0; $i < WPCPM_Form_Guard::MAIL_PER_DAY; $i++ ) {
	WPCPM_Form_Guard::claim_mail( WPCPM_Mentor_Application_Form::MAIL_KEY, WPCPM_Form_Guard::MAIL_PER_DAY );
}
$quiet = submit( answers() );
ck( 'past the day\'s mail ceiling the row is stored, marked, and the page says the acknowledgement could not go', array( $quiet['outcome'], WPCPM_Mentor_Application::signals_of( only_row() ), count( $GLOBALS['mail'] ) ), array( 'sent-quiet', array( 'mail-ceiling' ), 0 ) );
$late = WPCPM_Mentor_Application_Form::mail_applicant( (int) only_row()->ID );
ck(
	'and the acknowledgement\'s sender is public, the one way it goes, for Put back in the queue to send it later to a row that never had it: asked, it goes, the day\'s ceiling being the form\'s alone, with the link that confirms the address',
	array( $late, count( $GLOBALS['mail'] ), $GLOBALS['mail'][0]['context'] ?? null, false !== strpos( $GLOBALS['mail'][0]['body'] ?? '', WPCPM_Mentor_Application::verify_url( (int) only_row()->ID ) ) ),
	array( true, 1, 'mentor-application-received', true )
);

reset_world();
$thanked = submit( answers() );
$good    = only_row();
$_GET         = array( WPCPM_Mentor_Application_Form::QUERY_STASH => substr( $thanked['url'], strpos( $thanked['url'], '=' ) + 1 ) );
$thanked_page = WPCPM_Mentor_Application_Form::render();
ck( 'the thank-you page speaks plainly: no sentence starts with Please (1.123.59)', array( false !== strpos( $thanked_page, 'If you have a question about your application, write to <a href="mailto:education@wordpressfoundation.org">education@wordpressfoundation.org</a> and give this reference.</p>' ), false !== strpos( $thanked_page, 'with a link that confirms the address. Follow it, so that the program knows the address is yours and can write to you about your application.' ), substr_count( $thanked_page, 'Please' ) ), array( true, true, 0 ) );
ck( 'and its wrapper says that the form is sent, so the stylesheet puts the page\'s instructions away', strpos( $thanked_page, '<div class="wpcpm-application is-sent">' ), 0 );
$told = array();
foreach ( array( 'verified', 'verified-already', 'verify-failed' ) as $outcome ) {
	$_GET             = array( WPCPM_Mentor_Application_Form::QUERY_OUTCOME => $outcome );
	$told[ $outcome ] = WPCPM_Mentor_Application_Form::render();
}
ck(
	'the confirming link\'s page says what comes next and whom to write to, and claims nothing about an application decided since; a link that could not be read keeps the form and its instructions',
	array(
		false !== strpos( $told['verified'], '<div class="wpcpm-application is-sent"><p class="wpcpm-application__message is-success" role="status">Thank you. Your address is confirmed. Every application is read by hand, and a reply can take several weeks. If you have a question, write to <a href="mailto:education@wordpressfoundation.org">education@wordpressfoundation.org</a>.</p></div>' ),
		false !== strpos( $told['verified-already'], '<div class="wpcpm-application is-sent"><p class="wpcpm-application__message is-info" role="status">This address was already confirmed, so there is nothing more to do. If you have a question, write to <a href="mailto:education@wordpressfoundation.org">education@wordpressfoundation.org</a>.</p></div>' ),
		0 === strpos( $told['verify-failed'], '<div class="wpcpm-application"><p class="wpcpm-application__message is-error"' ),
	),
	array( true, true, true )
);
$_GET         = array();
$state   = function ( $row ) {
	return array( WPCPM_Mentor_Application::state_of( $row ), WPCPM_Mentor_Application::fields_of( $row ), array_column( WPCPM_Mentor_Application::events( (int) $row->ID ), 'event' ), WPCPM_Mentor_Application::reference_of( $row ), get_post_meta( $row->ID, WPCPM_Mentor_Application::META_EMAIL, true ), get_post_meta( $row->ID, WPCPM_Mentor_Application::META_CONSENT, true )['sentence'] ?? null );
};
$whole = $state( $good );
$ok    = WPCPM_Mentor_Application::signals_of( $good );
reset_world();
$GLOBALS['mail_fails'] = true;
$quieted = submit( answers() );
$unsent  = only_row();
ck(
	'an acknowledgement the mail layer cannot hand off is recorded on the row as mail-failed, and nothing else of the row differs: the same state, answers, history, reference, address hash and consent, nothing sent, the Administrators still told',
	array( $ok, WPCPM_Mentor_Application::signals_of( $unsent ), $state( $unsent ) === $whole, count( $GLOBALS['mail'] ), count( $GLOBALS['notices'] ) ),
	array( array(), array( 'mail-failed' ), true, 0, 1 )
);
$_GET       = array( WPCPM_Mentor_Application_Form::QUERY_STASH => substr( $quieted['url'], strpos( $quieted['url'], '=' ) + 1 ) );
$quiet_page = WPCPM_Mentor_Application_Form::render();
ck(
	'and the applicant is shown the quiet thank-you, the one the day\'s limit shows, not the one that says an acknowledgement was sent: the reference kept, and the address told the acknowledgement could not be sent',
	array( $thanked['outcome'], $quieted['outcome'], false !== strpos( $quiet_page, 'MAPP-2026-0500' ), false !== strpos( $quiet_page, 'We could not send the acknowledgement to ada@example.test today' ), false === strpos( $quiet_page, 'We have sent an acknowledgement' ), false === strpos( $quiet_page, '<form' ) ),
	array( 'sent', 'sent-quiet', true, true, true, true )
);

reset_world();
$GLOBALS['mail_fails'] = true;
$held_out = submit( answers( array( 'anything' => 'https://a.example.test https://b.example.test https://c.example.test' ) ) );
ck( 'and the signal is added to what the checks raised: a held row whose acknowledgement could not go carries both, and its applicant is shown the quiet thank-you too', array( WPCPM_Mentor_Application::state_of( only_row() ), WPCPM_Mentor_Application::signals_of( only_row() ), $held_out['outcome'] ), array( 'held', array( 'links', 'mail-failed' ), 'sent-quiet' ) );

reset_world();
for ( $i = 0; $i < WPCPM_Form_Guard::MAIL_PER_DAY; $i++ ) {
	WPCPM_Form_Guard::claim_mail( WPCPM_Mentor_Application_Form::MAIL_KEY, WPCPM_Form_Guard::MAIL_PER_DAY );
}
$GLOBALS['mail_fails'] = true;
submit( answers() );
ck( 'while past the day\'s limit no hand-off is tried, so the row carries the limit and not a failure', WPCPM_Mentor_Application::signals_of( only_row() ), array( 'mail-ceiling' ) );

reset_world();
$GLOBALS['mail_fails'] = true;
submit( answers(), array( 'honeypot' => 'https://spam.example.test' ) );
ck( 'and a row the checks filed as spam is sent nothing, so none is tried and none fails', WPCPM_Mentor_Application::signals_of( only_row() ), array( 'honeypot' ) );

reset_world();
$GLOBALS['insert_fails'] = true;
ck( 'when WordPress refuses the row, the page says so and keeps the answers', array( submit( answers() )['outcome'], count( $GLOBALS['mail'] ) ), array( 'lost', 0 ) );
$GLOBALS['insert_fails'] = false;

echo "\n=== The confirming link ===\n";

reset_world();
submit( answers() );
$row  = only_row();
$link = function ( $app, $sig ) {
	$_GET     = array(
		'action' => WPCPM_Mentor_Application::ACTION_VERIFY,
		'app'    => (string) $app,
		't'      => $sig,
	);
	$_REQUEST = $_GET;

	return landed( str_replace( 'redirect: ', '', run( array( 'WPCPM_Mentor_Application_Form', 'handle_verify' ) )['stop'] ) )['outcome'];
};
ck(
	'a wrong signature and a page are one answer, and confirm nothing',
	array( $link( $row->ID, 'nope' ), $link( 42, WPCPM_Mentor_Application::verify_signature( 42 ) ), WPCPM_Mentor_Application::is_confirmed( $row->ID ) ),
	array( 'verify-failed', 'verify-failed', false )
);
ck(
	'the link confirms the address once, and says so again on a second visit',
	array( $link( $row->ID, WPCPM_Mentor_Application::verify_signature( $row->ID ) ), WPCPM_Mentor_Application::is_confirmed( $row->ID ), $link( $row->ID, WPCPM_Mentor_Application::verify_signature( $row->ID ) ) ),
	array( 'verified', true, 'verified-already' )
);

echo "\n=== The page ===\n";

$closed = array(
	'the switch off'         => function () {
		$GLOBALS['settings']['mentor_applications_enabled'] = false;
	},
	'no countries to offer'  => function () {
		unset( $GLOBALS['opts'][ WPCPM_Countries::OPT_NAME ] );
	},
	'no teams to offer'      => function () {
		unset( $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LOOKUPS ] );
	},
);
// With the switch off the public are told, since 1.123.26, in the one sentence the form's outcomes
// already had for it, as the institution and sponsor forms say theirs; a form that cannot be drawn
// for a want of countries or teams is not switched off, and says nothing to the public.
$closed_said = '<div class="wpcpm-application"><p class="wpcpm-application__message is-info" role="status">The program is not taking mentor applications through this form at the moment.</p></div>';
foreach ( $closed as $case => $close ) {
	reset_world();
	$close();
	$public = WPCPM_Mentor_Application_Form::render();
	$GLOBALS['uid']    = 9;
	$GLOBALS['manage'] = array( 9 );
	$admin  = WPCPM_Mentor_Application_Form::render();
	ck( sprintf( 'closed with %s: the public sees %s, an Administrator one sentence and no form', $case, 'the switch off' === $case ? 'that applications are closed' : 'nothing' ), array( $public, false !== strpos( $admin, 'wpcpm-application__notice' ), false !== strpos( $admin, '<form' ) ), array( 'the switch off' === $case ? $closed_said : '', true, false ) );
}

// The Institutions check (words only): with no country to offer an Administrator is told which run to try and on which
// tab, the institutions sync on Sync and storage while Airtable keeps the institutions' record and the Institutions check
// on Checks and storage once the site does.
$no_countries = array();
foreach ( array( 'off' => false, 'on' => true ) as $state => $on ) {
	reset_world();
	unset( $GLOBALS['opts'][ WPCPM_Countries::OPT_NAME ] );
	$GLOBALS['settings']['institutions_on_site'] = $on;
	$GLOBALS['uid']                              = 9;
	$GLOBALS['manage']                           = array( 9 );
	$no_countries[ $state ]                      = html_entity_decode( strip_tags( WPCPM_Mentor_Application_Form::render() ), ENT_QUOTES );
}
reset_world();
ck( 'closed with no countries to offer: an Administrator is told which run to try, on which tab, in each state\'s words',
	array(
		false !== strpos( $no_countries['off'], 'every application names a country. Run the institutions sync on the Institutions screen\'s Sync and storage tab.' ),
		false !== strpos( $no_countries['on'], 'every application names a country. Run the Institutions check, under Scheduled tasks and health on the Administrator Dashboard.' ),
		1 === preg_match( '/sync/i', $no_countries['on'] ),
	),
	array( true, true, false ) );

// The same with no team to offer. The teams are the list the mentors sync read; once the site keeps the mentors' record
// no sync runs and the Mentors screen has no Sync tab, so the sentence may not send an Administrator to either.
if ( ! class_exists( 'WPCPM_People' ) ) {
	/** Who keeps the mentors' record, stood in here and not before, so every check above ran with it not loaded. */
	final class WPCPM_People {
		public static function on_site(): bool {
			return ! empty( $GLOBALS['people_on_site'] );
		}
	}
}

$no_teams = array();
foreach ( array( 'off' => false, 'on' => true ) as $state => $on ) {
	reset_world();
	unset( $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LOOKUPS ] );
	$GLOBALS['people_on_site'] = $on;
	$GLOBALS['uid']            = 9;
	$GLOBALS['manage']         = array( 9 );
	$no_teams[ $state ]        = html_entity_decode( strip_tags( WPCPM_Mentor_Application_Form::render() ), ENT_QUOTES );
}
$GLOBALS['people_on_site'] = false;
reset_world();
ck( 'closed with no teams to offer: an Administrator is sent to the mentors sync only while it runs',
	array(
		false !== strpos( $no_teams['off'], 'every application names the teams its mentor knows. Run the mentors sync on the Mentors screen\'s Sync tab.' ),
		false !== strpos( $no_teams['on'], 'This form is not shown yet: the contribution teams list is empty, and every application names the teams its mentor knows.' ),
		1 === preg_match( '/sync/i', $no_teams['on'] ),
	),
	array( true, true, false ) );

// Since 1.123.24 the form links the WordPress.org privacy policy (the site's owner, 22 October
// 2026), so a site with no privacy page of its own draws it all the same, for the public and for an
// Administrator, with no sentence about a missing page.
reset_world();
$GLOBALS['policy'] = '';
$public            = WPCPM_Mentor_Application_Form::render();
$GLOBALS['uid']    = 9;
$GLOBALS['manage'] = array( 9 );
$admin             = WPCPM_Mentor_Application_Form::render();
ck( 'with no privacy page on the site the form is drawn all the same, for the public and an Administrator, linking WordPress.org\'s policy', array( false !== strpos( $public, '<form' ), false !== strpos( $public, 'href="https://wordpress.org/about/privacy/" rel="noopener">here</a>' ), false !== strpos( $admin, '<form' ), strpos( $admin, 'wpcpm-application__notice' ) ), array( true, true, true, false ) );

reset_world();
$page = WPCPM_Mentor_Application_Form::render();
preg_match_all( '#name="wpcpm_mentor_application\[([a-z_]+)\]#', $page, $named );
ck( 'open, the form asks every question in order, under the site\'s keys', array_values( array_unique( $named[1] ) ), array_keys( WPCPM_Mentor_Application_Form::fields() ) );
ck(
	'it posts to its handler with a nonce, a token and the honeypot',
	array( false !== strpos( $page, 'name="action" value="wpcpm_mentor_apply"' ), false !== strpos( $page, 'name="_wpnonce" value="nonce-wpcpm_mentor_apply"' ), false !== strpos( $page, 'name="wpcpm_mentor_application_token"' ), false !== strpos( $page, 'name="wpcpm_confirm_handle"' ) ),
	array( true, true, true, true )
);
ck(
	'the country is the one field for a long list: the label marked Required, the list with its empty first entry chosen, the field that takes typing beside it',
	array( false !== strpos( $page, '<label for="wpcpm-mentor-application-country" id="wpcpm-mentor-application-country-label">Country <span class="wpcpm-field__required">Required</span></label>' ), false !== strpos( $page, '<option value="" selected=\'selected\'>Choose a country</option><option value="Costa Rica">Costa Rica</option><option value="Poland">Poland</option>' ), false !== strpos( $page, 'role="combobox"' ), in_array( WPCPM_Dashboards::SWITCHER_SCRIPT, $GLOBALS['enqueued'], true ) ),
	array( true, true, true, true )
);
ck(
	'the languages and the teams are boxes in a named group, the contribution areas not marked Required, the teacher question two radios',
	array( substr_count( $page, 'name="wpcpm_mentor_application[languages][]"' ), substr_count( $page, 'name="wpcpm_mentor_application[expertise][]"' ), false !== strpos( $page, 'id="wpcpm-mentor-application-expertise-label">In which WordPress contribution areas do you have expertise?</span>' ), substr_count( $page, 'type="radio" name="wpcpm_mentor_application[teacher]"' ), false !== strpos( $page, 'role="group" aria-labelledby="wpcpm-mentor-application-languages-label"' ) ),
	array( 43, 3, true, 2, true )
);
// The 43 languages in a closed fold whose line says what is ticked (1 January 2027). The boxes are in the page, so a browser
// with no script opens the fold, ticks and sends; a refused form comes back with the fold open under its sentence.
$speaks_fold = static function ( $html ) {
	return 1 === preg_match( '#<div class="wpcpm-field wpcpm-field--languages[^>]*>.*?</details>.*?</div>(?=<div|<p|</)#s', $html, $m ) ? $m[0] : '';
};
ck( 'the languages are in a closed fold named by the question, the first line of it what is ticked: nothing yet', array(
	1 === preg_match( '#^<div class="wpcpm-field wpcpm-field--languages" id="wpcpm-mentor-application-languages"><span class="wpcpm-field__label" id="wpcpm-mentor-application-languages-label">.*?</span></span><details class="wpcpm-ui-ticks" data-wpcpm-ticks="Choose at least one"><summary class="wpcpm-ui-ticks__line" aria-labelledby="wpcpm-mentor-application-languages-label wpcpm-mentor-application-languages-ticks"><span class="wpcpm-ui-ticks__words" id="wpcpm-mentor-application-languages-ticks" data-wpcpm-ticks-words>Choose at least one</span>#', $speaks_fold( $page ) ),
	substr_count( strstr( strstr( $speaks_fold( $page ), '<details' ), '</details>', true ), 'type="checkbox"' ),
	substr_count( $page, 'id="wpcpm-mentor-application-languages"' ),
	substr_count( $page, 'data-wpcpm-ticks="Choose at least one"' ),
), array( true, 44, 1, 1 ) );
ck( 'the last box of them is Another language, with its field under the boxes, inside the fold: no script, and the field is there', 1 === preg_match( '#Yue Chinese \(Cantonese\)</span></label><label class="wpcpm-field__check"><input type="checkbox" name="wpcpm_mentor_application\[languages\]\[another\]" value="1" data-wpcpm-another /> <span>Another language</span></label></span><p class="wpcpm-field wpcpm-field--another" data-wpcpm-another-name><label for="wpcpm-mentor-application-languages-name">Which language\?</label><input type="text" id="wpcpm-mentor-application-languages-name" name="wpcpm_mentor_application\[languages\]\[name\]" value="" maxlength="40" /></p></div></details>#', $page ), true );
// The contribution areas, 25 of them on the live site, stand in the same fold; they may stay empty, and the line says so.
ck( 'the contribution areas are in a closed fold too, whose line says that none is ticked', array(
	1 === preg_match( '#<div class="wpcpm-field wpcpm-field--teams" id="wpcpm-mentor-application-expertise"><span class="wpcpm-field__label" id="wpcpm-mentor-application-expertise-label">[^<]+</span><details class="wpcpm-ui-ticks" data-wpcpm-ticks="None ticked"><summary class="wpcpm-ui-ticks__line" aria-labelledby="wpcpm-mentor-application-expertise-label wpcpm-mentor-application-expertise-ticks"><span class="wpcpm-ui-ticks__words" id="wpcpm-mentor-application-expertise-ticks" data-wpcpm-ticks-words>None ticked</span>#', $page ),
	substr_count( $page, 'id="wpcpm-mentor-application-expertise"' ),
	substr_count( $page, 'data-wpcpm-ticks=' ),
), array( true, 1, 2 ) );
ck(
	'the hours take a decimal to one place, in steps of a tenth, between 2 and 40, as the site keeps them',
	1 === preg_match( '#<input type="number" id="wpcpm-mentor-application-hours" name="wpcpm_mentor_application\[hours\]" value="" min="2" max="40" step="0\.1" inputmode="decimal" required="required"#', $page ),
	true
);
ck(
	'the compliance declaration is its heading, marked Required, and the box with the statement and its two links, opening where the form is',
	array( false !== strpos( $page, '<span class="wpcpm-field__label" id="wpcpm-mentor-application-gpl-label">Compliance declaration <span class="wpcpm-field__required">Required</span></span>' ), false !== strpos( $page, '<label for="wpcpm-mentor-application-gpl">I confirm that I comply with the <a href="https://wordpress.org/about/license/">GPL</a> and do not violate, endorse, or work for companies that violate the <a href="https://wordpressfoundation.org/trademark-policy/">WordPress trademark</a>, misuse the WordPress name or logo, or distribute non-GPL-compliant derivatives of WordPress.</label>' ), substr_count( $page, 'target=' ) ),
	array( true, true, 0 )
);
ck(
	'and the privacy policy is its heading and the consent sentence beside its box',
	false !== strpos( $page, '<span class="wpcpm-field__label" id="wpcpm-mentor-application-consent-label">Privacy policy <span class="wpcpm-field__required">Required</span></span><span class="wpcpm-field__consent"><input type="checkbox" id="wpcpm-mentor-application-consent" name="wpcpm_mentor_application[consent]" value="1" required="required" /><label for="wpcpm-mentor-application-consent">I confirm I have read the WordPress.org privacy policy and that my answers can be kept under it while the program reviews my application.</label></span>' ),
	true
);
ck(
	'and the line under it links WordPress.org\'s policy, not the page this site has set, opening where the form is',
	array( false !== strpos( $page, '<span class="wpcpm-field__hint">You can read the WordPress.org privacy policy <a href="https://wordpress.org/about/privacy/" rel="noopener">here</a>.</span>' ), strpos( $page, 'href="https://example.test/privacy/"' ) ),
	array( true, false )
);

reset_world();
$bounced = submit( answers( array( 'profile' => 'Ada Example', 'anything' => 'I wrote the <Navigation> block docs.' ) ) );
$_GET    = array( WPCPM_Mentor_Application_Form::QUERY_STASH => substr( $bounced['url'], strpos( $bounced['url'], '=' ) + 1 ) );
$again   = WPCPM_Mentor_Application_Form::render();
$loss    = esc_html( WPCPM_Typed_Text::loss_message( 'Anything else you\'d like us to know?', 'send' ) );
ck(
	'a profile that is no username and a free text with a tag come back with the sentence that says what to give',
	array( $bounced['outcome'], false !== strpos( $again, '<span class="wpcpm-field__problem" id="wpcpm-mentor-application-profile-problem">Give your WordPress.org username or your profile&#039;s address.</span>' ), false !== strpos( $again, '<span class="wpcpm-field__problem" id="wpcpm-mentor-application-anything-problem">' . $loss . '</span>' ) ),
	array( 'again', true, true )
);
ck(
	'the free text\'s sentence is the plugin\'s own for text the cleaner would cut: it names the "<" and the "%" and how to type them, and the box',
	array( false !== strpos( $loss, 'in &quot;Anything else you&#039;d like us to know?&quot;' ), false !== strpos( $loss, 'put a space after each &quot;&lt;&quot; (or write &quot;less than&quot;) and after each &quot;%&quot;' ) ),
	array( true, true )
);
ck(
	'what was typed comes back in its box, the profile as typed and the free text with its tag escaped, and nothing of it is a tag on the page',
	array( false !== strpos( $again, '<input type="text" id="wpcpm-mentor-application-profile" name="wpcpm_mentor_application[profile]" value="Ada Example" maxlength="200"' ), false !== strpos( $again, 'aria-describedby="wpcpm-mentor-application-anything-problem">I wrote the &lt;Navigation&gt; block docs.</textarea>' ), false !== strpos( $again, '<Navigation>' ), count( rows() ) ),
	array( true, true, false, 0 )
);

// The country is the question a person types into, so a refusal marks the field they type in and the
// select behind it as invalid, as every other question's control is; a refusal of another question
// leaves the country's pair unmarked, and so does the form before any post.
$country_invalid = static function ( $page ) {
	return array( 1 === preg_match( '#id="wpcpm-mentor-application-country"[^>]*aria-invalid="true"#', $page ), 1 === preg_match( '#id="wpcpm-mentor-application-country-input"[^>]*aria-invalid="true"#', $page ) );
};
ck( 'a form handed back over another question leaves the country unmarked, and so does the form before any post', array( $country_invalid( $again ), $country_invalid( $page ) ), array( array( false, false ), array( false, false ) ) );

reset_world();
$no_country = submit( answers( array( 'country' => 'Atlantis' ) ) );
$_GET       = array( WPCPM_Mentor_Application_Form::QUERY_STASH => substr( $no_country['url'], strpos( $no_country['url'], '=' ) + 1 ) );
$again      = WPCPM_Mentor_Application_Form::render();
ck(
	'a country off the list is refused, and the form handed back marks the select and the field invalid, described by the sentence under them',
	array( $no_country['outcome'], $country_invalid( $again ), false !== strpos( $again, 'id="wpcpm-mentor-application-country" autocomplete="off" aria-invalid="true" aria-describedby="wpcpm-mentor-application-country-problem">' ), false !== strpos( $again, 'placeholder="Type to find your country" aria-invalid="true" aria-describedby="wpcpm-mentor-application-country-problem" />' ) ),
	array( 'again', array( true, true ), true, true )
);

reset_world();
$hostile = submit( answers( array( 'profile' => '"><script>alert(1)</script>', 'anything' => '</textarea><script>alert(2)</script>' ) ) );
$_GET    = array( WPCPM_Mentor_Application_Form::QUERY_STASH => substr( $hostile['url'], strpos( $hostile['url'], '=' ) + 1 ) );
$drawn   = WPCPM_Mentor_Application_Form::render();
ck(
	'a typing handed back is escaped where it is drawn: each box holds it whole, as text, and no tag of it reaches the page',
	array( false !== strpos( $drawn, '<script>' ), false !== strpos( $drawn, 'value="&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;"' ), false !== strpos( $drawn, '>&lt;/textarea&gt;&lt;script&gt;alert(2)&lt;/script&gt;</textarea>' ), substr_count( $drawn, '</textarea>' ) ),
	array( false, true, true, 1 )
);

reset_world();
$percent = submit( answers( array( 'anything' => 'I get 10%cashback' ) ) );
$_GET    = array( WPCPM_Mentor_Application_Form::QUERY_STASH => substr( $percent['url'], strpos( $percent['url'], '=' ) + 1 ) );
$drawn   = WPCPM_Mentor_Application_Form::render();
ck(
	'a free text with a percent code is refused with the sentence that names it, and comes back in its box as typed',
	array( $percent['outcome'], $percent['stash']['problems']['anything'] ?? null, false !== strpos( $drawn, 'and after each &quot;%&quot;, then send it again.' ), false !== strpos( $drawn, '>I get 10%cashback</textarea>' ) ),
	array( 'again', 'markup', true, true )
);

reset_world();
$one  = submit( answers( array( 'hours' => '1.5' ) ) );
$_GET = array( WPCPM_Mentor_Application_Form::QUERY_STASH => substr( $one['url'], strpos( $one['url'], '=' ) + 1 ) );
preg_match( '#<input[^>]*id="wpcpm-mentor-application-hours"[^>]*>#', WPCPM_Mentor_Application_Form::render(), $box );
ck(
	'hours under two are refused, and come back in their box as typed',
	array( $one['outcome'], $one['stash']['problems']['hours'] ?? null, 1 === preg_match( '#value="1\.5"#', $box[0] ?? '' ) ),
	array( 'again', 'below_min', true )
);

reset_world();
$long = submit( answers( array( 'profile' => str_repeat( 'x y ', 100 ), 'anything' => str_repeat( 'a', 3999 ) . '<' . str_repeat( 'b', 1000 ) . '>' ) ) );
ck(
	'what a refused answer was typed as is cut to the length of its box in the stash: 200 characters for the profile, 4000 for the free text',
	array( $long['outcome'], mb_strlen( $long['stash']['typed']['profile'] ?? '' ), mb_strlen( $long['stash']['typed']['anything'] ?? '' ), substr( $long['stash']['typed']['anything'] ?? '', -2 ) ),
	array( 'again', 200, 4000, 'a<' )
);

reset_world();
$crafted = submit( answers( array( 'profile' => array( 'x' ), 'anything' => "bad \xff bytes <b>" ) ) );
ck(
	'an array and text that is not valid UTF-8, which only a crafted post sends, are refused and handed back as no typing at all, the answers that were fine as they were',
	array( $crafted['outcome'], $crafted['stash']['problems']['profile'] ?? null, $crafted['stash']['problems']['anything'] ?? null, isset( $crafted['stash']['typed'] ), $crafted['stash']['values']['name'] ?? null ),
	array( 'again', 'not_scalar', 'markup', false, 'Ada Okonjo' )
);

reset_world();
$filed    = submit( answers( array( 'profile' => 'Ada Example', 'anything' => 'I wrote the <Navigation> block docs.' ) ), array( 'honeypot' => 'https://spam.example.test' ) );
$spam_row = only_row();
$spam_all = $spam_row ? json_encode( $GLOBALS['pmeta'][ $spam_row->ID ] ) : '';
ck(
	'a row filed as spam stores no refused typing: the free text and the profile that were refused are in none of its meta, and the page says sent',
	array( $filed['outcome'], $spam_row ? WPCPM_Mentor_Application::state_of( $spam_row ) : null, $spam_row ? array_keys( WPCPM_Mentor_Application::fields_of( $spam_row ) ) : null, false !== strpos( $spam_all, 'Navigation' ), false !== strpos( $spam_all, 'Ada Example' ) ),
	array( 'sent', 'spam', array( 'name', 'email', 'country', 'teacher', 'institution', 'languages', 'expertise', 'hours', 'sponsored', 'sponsor_company', 'wants_sponsor', 'gpl' ), false, false )
);

reset_world();
$sent = submit( answers() );
$_GET = array( WPCPM_Mentor_Application_Form::QUERY_STASH => substr( $sent['url'], strpos( $sent['url'], '=' ) + 1 ) );
$thanks = WPCPM_Mentor_Application_Form::render();
ck( 'the thank-you names the reference and the address, says to confirm it, and draws no form', array( false !== strpos( $thanks, 'MAPP-2026-0500' ), false !== strpos( $thanks, 'ada@example.test with a link that confirms the address' ), false !== strpos( $thanks, '<form' ) ), array( true, true, false ) );
// Read, not taken (1.123.58, FORM-06): within its thirty minutes a reload draws it again.
ck( 'a reload of the thank-you within its 30 minutes draws the confirmation again, with the reference', array( WPCPM_Mentor_Application_Form::render() === $thanks, false !== strpos( $thanks, 'MAPP-2026-0500' ) ), array( true, true ) );
$GLOBALS['transients'] = array();
$gone                  = WPCPM_Mentor_Application_Form::render();
ck( 'after the stash is gone, the page draws the empty form under the expired sentence, which says nothing was lost either way', array( false !== strpos( $gone, 'The answers kept for this page have expired, so the form is empty again. If you sent the form, nothing more is needed; if you did not, fill it in and send it again.' ), false !== strpos( $gone, '<form' ), strpos( $gone, 'MAPP-' ) ), array( true, true, false ) );
$owner = array();
foreach ( array( 'block' => array( 'WPCPM_Mentor_Application_Form', 'render_block' ), 'shortcode' => array( 'WPCPM_Mentor_Application_Form', 'render' ) ) as $how => $draw ) {
	reset_world();
	$sent           = submit( answers() );
	$_GET           = array( WPCPM_Mentor_Application_Form::QUERY_STASH => substr( $sent['url'], strpos( $sent['url'], '=' ) + 1 ) );
	$drawn          = call_user_func( $draw, array( 'thanks' => 'Thanks, <b>mentor</b>: we read every one.' ) );
	$owner[ $how ] = array( false !== strpos( $drawn, '<h3>Thanks, &lt;b&gt;mentor&lt;/b&gt;: we read every one.</h3>' ), false !== strpos( $drawn, 'Thank you for applying to mentor' ), false !== strpos( $drawn, 'MAPP-2026-0500' ) );
}
ck( 'the owner\'s thank-you, given to the block or the shortcode, takes the plugin\'s place, escaped, above the reference', $owner, array_fill_keys( array( 'block', 'shortcode' ), array( true, false, true ) ) );

reset_world();
unset( $GLOBALS['opts'][ WPCPM_Mentor_Application_Form::OPT_PAGE ] );
$GLOBALS['posts'][42]->post_content = '<!-- wp:paragraph --><p>Apply in Airtable.</p><!-- /wp:paragraph -->';
$adopted                            = WPCPM_Mentor_Application_Form::ensure_page();
$adopted_content                    = get_post( 42 )->post_content;
unset( $GLOBALS['posts'][42], $GLOBALS['slugs'][42], $GLOBALS['opts'][ WPCPM_Mentor_Application_Form::OPT_PAGE ] );
$made = WPCPM_Mentor_Application_Form::ensure_page();
ck( 'the page at become-a-mentor is adopted as it is when it is there, made when it is not', array( $adopted, $adopted_content, get_post( $made )->post_name, get_option( WPCPM_Mentor_Application_Form::OPT_PAGE ) ), array( 42, '<!-- wp:paragraph --><p>Apply in Airtable.</p><!-- /wp:paragraph -->', 'become-a-mentor', $made ) );
ck(
	'and a page it makes starts with the Airtable form\'s introduction, the call for mentors page linked by its words (a bare address is wider than a phone screen), then the form',
	get_post( $made )->post_content,
	"<!-- wp:paragraph -->\n<p>We are looking for dedicated mentors to guide the next generation of contributors in WordPress Credits, a flagship educational program of the WordPress Foundation.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:paragraph -->\n<p>We cannot ensure sponsorship for mentors. By applying you confirm that you have at least two hours each week for your students. Before applying, read <a href=\"https://make.wordpress.org/community/handbook/education/credits/how-to-participate/call-for-mentors/\">the call for mentors page</a>.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:wpcpm/mentor-application /-->"
);
ck( 'and it is never gated: no access level is written on it', isset( $GLOBALS['pmeta'][ $made ] ), false );
// A cached copy of any page the form is drawn on would hand one visitor another's token, answers or
// confirmation, so every draw sends the headers, the block's and the shortcode's alike (1.123.58).
reset_world();
$GLOBALS['on_page'] = 99;
$GLOBALS['nocache'] = 0;
WPCPM_Mentor_Application_Form::render();
ck( 'a draw of the form on a page that is not its configured one sends the no-cache headers', array( $GLOBALS['nocache'], defined( 'DONOTCACHEPAGE' ) ), array( 1, true ) );
unset( $GLOBALS['on_page'] );

echo "\n=== A refusal keeps every answer and says it once (1.123.58) ===\n";

/** The page a redirect lands on, drawn from the address it carries. */
function page_after( array $landed ) {
	$_GET = array();

	if ( preg_match( '/[?&]([a-z_]+)=([^&]+)$/', $landed['url'], $arg ) ) {
		$_GET = array( $arg[1] => $arg[2] );
	}

	return WPCPM_Mentor_Application_Form::render();
}

/** The transients written under the form's own prefix. */
function kept_transients() {
	return array_values(
		array_filter(
			array_keys( $GLOBALS['transients'] ),
			function ( $key ) {
				return 0 === strpos( $key, WPCPM_Mentor_Application_Form::TRANSIENT_PREFIX );
			}
		)
	);
}

/** The ceiling at its limit for this connection, at 13:20 on the suite's clock, the time shown as H:i. */
function at_the_limit() {
	$GLOBALS['opts']['time_format'] = 'H:i';
	$GLOBALS['site_offset']         = 0;
	WPCPM_Ceiling::for_tests(
		function () {
			return gmmktime( 13, 20, 0, 11, 6, 2026 );
		}
	);
	for ( $i = 0; $i < WPCPM_Form_Guard::PER_HOUR; $i++ ) {
		WPCPM_Form_Guard::claim_actor( WPCPM_Form_Guard::actor_key( WPCPM_Mentor_Application_Form::ACTOR_PREFIX ), WPCPM_Form_Guard::PER_HOUR );
	}
}

reset_world();
$refused = submit( answers( array( 'name' => '', 'email' => '' ) ) );
$page    = page_after( $refused );
$summary = strpos( $page, '<div class="wpcpm-errors" role="alert" tabindex="-1"><h2 class="wpcpm-errors__title">Two answers need a change</h2>' );
$name_at = strpos( $page, '<a href="#wpcpm-mentor-application-name">Full name</a>' );
$mail_at = strpos( $page, '<a href="#wpcpm-mentor-application-email">Email</a>' );
$set_at  = strpos( $page, '<fieldset' );
ck(
	'a refused send opens the form with the summary: its heading counts the problems, and each links its field by the field\'s label',
	array( false !== $summary && $summary < $set_at, false !== $name_at && $summary < $name_at && $name_at < $mail_at, false !== $mail_at && $mail_at < $set_at ),
	array( true, true, true )
);
ck( 'and the old generic sentence is gone', strpos( $page, 'Please look at the answers marked below' ), false );
ck( 'the summary is inside the form, its first child', false !== strpos( $page, 'data-wpcpm-status="Sending your application."><div class="wpcpm-errors"' ), true );

reset_world();
$both = submit( answers( array( 'name' => '', 'consent' => null ) ) );
$page = page_after( $both );
ck(
	'consent is checked in the same pass as the other answers: one bounce marks the box and the missing answer together',
	array( array_keys( $both['stash']['problems'] ?? array() ), false !== strpos( $page, 'Tick this box to send the form.' ), 1 === preg_match( '#id="wpcpm-mentor-application-consent" name="[^"]+" value="1" required="required" aria-invalid="true" aria-describedby="wpcpm-mentor-application-consent-problem"#', $page ), count( rows() ) ),
	array( array( 'name', 'consent' ), true, true, 0 )
);
// The tick is the sender's own work, kept with the other answers (1.123.58, trial T2): a box drawn
// empty again is refused by the browser itself on the next Send, before anything is said.
reset_world();
$ticked = submit( answers( array( 'name' => '' ) ) );
$page   = page_after( $ticked );
ck( 'a ticked consent box comes back ticked after a refusal for another answer', array( $ticked['outcome'], array_keys( $ticked['stash']['problems'] ?? array() ), $ticked['stash']['values']['consent'] ?? null, false !== strpos( $page, 'id="wpcpm-mentor-application-consent" name="wpcpm_mentor_application[consent]" value="1" checked="checked" required="required" />' ), count( rows() ) ), array( 'again', array( 'name' ), true, true, 0 ) );
reset_world();
$spam_unticked = submit( answers( array( 'name' => '', 'consent' => null ) ), array( 'honeypot' => 'https://spam.example.test' ) );
ck( 'and a post headed for the spam pile is still refused without it, told of the box alone', array( $spam_unticked['outcome'], $spam_unticked['stash']['problems'] ?? null, count( rows() ) ), array( 'again', array( 'consent' => 'consent' ), 0 ) );

reset_world();
at_the_limit();
$busy = submit( answers() );
$page = page_after( $busy );
ck(
	'a busy connection with a good nonce keeps the answers and draws the form, with the sentence that says when to try again',
	array( false !== strpos( $busy['url'], WPCPM_Mentor_Application_Form::QUERY_STASH . '=' ), $busy['outcome'], $busy['stash']['values']['name'] ?? null, $busy['stash']['values']['languages'] ?? null, false !== strpos( $page, 'Too many attempts were made from this connection in this hour, so this one was not taken. Your answers are still here: send the form again after 14:00.' ), false !== strpos( $page, 'Send this application</button>' ), false !== strpos( $page, 'value="Ada Okonjo"' ), count( rows() ) ),
	array( true, 'busy-kept', 'Ada Okonjo', array( 'English', 'Polish' ), true, true, true, 0 )
);

reset_world();
at_the_limit();
$busy = submit( answers(), array( 'nonce' => 'nonce-stale' ) );
$page = page_after( $busy );
ck(
	'a busy post with no valid nonce stores no stash',
	array( kept_transients(), $busy['url'], false !== strpos( $page, 'Too many attempts were made from this connection in this hour, so this one was not taken. Send the form again after 14:00.' ), strpos( $page, '<form' ) ),
	array( array(), 'https://example.test/become-a-mentor/?' . WPCPM_Mentor_Application_Form::QUERY_OUTCOME . '=busy', true, false )
);

reset_world();
at_the_limit();
$busy = submit( speaks( array( 'Polish' ), true, '' ) );
ck( 'the ticks and the box Another language come back from a busy connection too', array( $busy['outcome'], 1 === preg_match( '#>Polish, Another language</span>#', page_after( $busy ) ) ), array( 'busy-kept', true ) );

reset_world();
at_the_limit();
$busy = submit( answers( array( 'anything' => str_repeat( 'a', WPCPM_Flash::KEPT_MAX + 1 ) ) ) );
$page = page_after( $busy );
ck(
	'a busy post too long to keep keeps nothing and says so',
	array( kept_transients(), $busy['outcome'], false !== strpos( $page, 'Too many attempts were made from this connection in this hour, so this one was not taken, and the answers were too long to keep here. Send the form again after 14:00.' ), strpos( $page, '<form' ) ),
	array( array(), 'busy-unkept', true, false )
);
WPCPM_Ceiling::for_tests( null );
$GLOBALS['site_offset'] = 2 * HOUR_IN_SECONDS;

reset_world();
$typo = submit( answers( array( 'email' => 'name@campus' ) ) );
$page = page_after( $typo );
ck(
	'a refused address comes back as typed',
	array( $typo['stash']['problems'] ?? null, 1 === preg_match( '#<input type="email" id="wpcpm-mentor-application-email" name="[^"]+" value="name@campus"#', $page ) ),
	array( array( 'email' => 'bad_email' ), true )
);

reset_world();
$token  = dwell_token();
$first  = submit( answers(), array( 'token' => $token ) );
$second = submit( answers(), array( 'token' => $token ) );
ck(
	'a second press with the same token goes to the first press\'s confirmation and stores nothing',
	array( count( rows() ), $first['outcome'], $second['outcome'], $second['stash']['reference'] ?? null, $second['stash']['email'] ?? null, count( $GLOBALS['mail'] ) ),
	array( 1, 'sent', 'sent', 'MAPP-2026-0500', 'ada@example.test', 1 )
);

reset_world();
$GLOBALS['mail_fails'] = true;
$token  = dwell_token();
$first  = submit( answers(), array( 'token' => $token ) );
$second = submit( answers(), array( 'token' => $token ) );
$path   = method_body( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-application-form.php' ), 'handle_submit' );
ck(
	'the second press names the first press\'s real outcome, its record landing after the mail step: a quiet thank-you for an acknowledgement that did not go',
	array( count( rows() ), $first['outcome'], $second['outcome'], $second['stash']['reference'] ?? null, strpos( $path, 'WPCPM_Form_Guard::landed(' ) > strpos( $path, 'self::mail_administrators(' ) ),
	array( 1, 'sent-quiet', 'sent-quiet', 'MAPP-2026-0500', true )
);

reset_world();
$token = dwell_token();
$_POST = array( '_wpnonce' => wp_create_nonce( WPCPM_Mentor_Application_Form::ACTION_SUBMIT ) );
WPCPM_Form_Guard::check_token( WPCPM_Mentor_Application_Form::DWELL_SCOPE, $token );
$key   = WPCPM_Form_Guard::token_key( WPCPM_Mentor_Application_Form::DWELL_SCOPE, $token );
$reads = 0;
$GLOBALS['filtered']['wpcpm_form_guard_pause'] = function () use ( &$reads, $key ) {
	return function ( $microseconds ) use ( &$reads, $key ) {
		if ( 3 === ++$reads ) {
			WPCPM_Form_Guard::landed( $key, WPCPM_Mentor_Application::store( array( 'name' => 'Ada Okonjo', 'email' => 'ada@example.test' ), WPCPM_Mentor_Application::STATE_NEW, array(), WPCPM_Form_Guard::consent_evidence( 'x' ) ) );
		}
	};
};
$second = submit( answers(), array( 'token' => $token ) );
unset( $GLOBALS['filtered'] );
ck(
	'a second press while the first is still in flight waits for its row',
	array( count( rows() ), $reads, $second['outcome'], $second['stash']['reference'] ?? null ),
	array( 1, 3, 'sent', 'MAPP-2026-0500' )
);

reset_world();
$token  = dwell_token();
$first  = submit( answers( array( 'consent' => null ) ), array( 'token' => $token ) );
$second = submit( answers(), array( 'token' => $token ) );
ck(
	'a used token whose first press bounced bounces stale with the answers',
	array( $first['outcome'], $second['outcome'], $second['stash']['values']['name'] ?? null, count( rows() ), WPCPM_Form_Guard::row_of( WPCPM_Form_Guard::token_key( WPCPM_Mentor_Application_Form::DWELL_SCOPE, $token ) ) ),
	array( 'again', 'stale', 'Ada Okonjo', 0, null )
);

reset_world();
$_GET = array( WPCPM_Mentor_Application_Form::QUERY_STASH => 'answersthathaveexpired' );
$page = WPCPM_Mentor_Application_Form::render();
ck(
	'a stash id whose answers have expired draws the form empty, with the sentence that says so, and marks no field',
	array( false !== strpos( $page, 'The answers kept for this page have expired, so the form is empty again. If you sent the form, nothing more is needed; if you did not, fill it in and send it again.' ), false !== strpos( $page, '<form' ), strpos( $page, 'aria-invalid' ), strpos( $page, 'wpcpm-errors' ) ),
	array( true, true, false, false )
);

echo "\n=== The institution a teacher names (WordPress/WPCredits#302) ===\n";

reset_world();
$spec = WPCPM_Mentor_Application_Form::fields();

ck( 'the form asks for an institution', isset( $spec['institution'] ), true );
ck( 'beside the teacher question', isset( $spec['institution'] ) ? $spec['institution']['group'] : null, 'about' );
ck( 'as a type of its own, which draws the type-to-pick field', isset( $spec['institution'] ) ? $spec['institution']['type'] : null, 'institution' );
ck( 'not required on its own, because the teacher answer decides', empty( $spec['institution']['required'] ), true );

$offered = WPCPM_Mentor_Application_Form::institutions();

ck( 'the list offers a Confirmed institution by name', isset( $offered['recINST0000000002'] ) ? $offered['recINST0000000002'] : null, 'Aalto University' );
ck( 'it leaves out one the program is still talking to', isset( $offered['recINST0000000003'] ), false );
ck( 'and leaves out a test institution', isset( $offered['recINST0000000004'] ), false );
ck( 'A to Z, whatever order the index holds', array_values( $offered ), array( 'Aalto University', 'Universidad de Prueba' ) );

reset_world();
$named = submit( answers( array( 'teacher' => 'Yes', 'institution' => 'recINST0000000002' ) ) );
ck( 'a teacher who names an offered institution is taken', isset( $named['stash']['problems']['institution'] ), false );
ck( 'and the record it names is what is kept', WPCPM_Mentor_Application::fields_of( only_row() )['institution'] ?? null, 'recINST0000000002' );
ck( 'and the application is stored', count( rows() ), 1 );

reset_world();
$elsewhere = submit( answers( array( 'teacher' => 'Yes', 'institution' => 'recINST0000000003' ) ) );
ck( 'an institution the form does not offer is refused, and nothing is stored',
	array( $elsewhere['stash']['problems']['institution'] ?? null, count( rows() ) ),
	array( 'bad_choice', 0 ) );

reset_world();
$none = submit( answers( array( 'teacher' => 'Yes' ) ) );
ck( 'a teacher who names none is asked for one, and nothing is stored',
	array( $none['stash']['problems']['institution'] ?? null, count( rows() ) ),
	array( 'institution_needed', 0 ) );

$said_inst = new ReflectionMethod( 'WPCPM_Mentor_Application_Form', 'problem_text' );
$said_inst->setAccessible( true );
ck( 'in a sentence of its own', $said_inst->invoke( null, 'institution_needed' ), 'Choose the institution you teach at.' );

reset_world();
$not_teacher = submit( answers( array( 'teacher' => 'No', 'institution' => 'recINST0000000002' ) ) );
ck( 'an institution named beside a No is dropped', WPCPM_Mentor_Application::fields_of( only_row() )['institution'] ?? null, '' );
ck( 'and is no problem, so the application is stored',
	array( isset( $not_teacher['stash']['problems']['institution'] ), count( rows() ) ),
	array( false, 1 ) );

reset_world();
echo "\n=== A No makes the institution irrelevant, its error too (the 1.123.67 review) ===\n";

reset_world();
$stale = submit( answers( array( 'teacher' => 'No', 'institution' => 'recINST0000000003' ) ) );
ck( 'an institution the form no longer offers, left behind a No, blocks nothing',
	array( isset( $stale['stash']['problems']['institution'] ), count( rows() ) ),
	array( false, 1 ) );

echo "\n=== A person the import brought is still a duplicate ===\n";

require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-move.php';

reset_world();
submit( answers() );
WPCPM_Mentor_Application::decide( rows()[0]->ID, 'selected', 'selected', 0 );
update_post_meta( rows()[0]->ID, WPCPM_People_Move::META_IMPORTED, 'recMNT00000000002' );
submit( answers( array( 'profile' => 'someone-else' ) ) );
ck( 'the same address again, with the first selected and brought by the import, is held and marked as a duplicate', array( WPCPM_Mentor_Application::state_of( rows()[1] ), WPCPM_Mentor_Application::signals_of( rows()[1] ) ), array( 'held', array( 'duplicate' ) ) );

reset_world();
ck( 'nothing was asked of WordPress that the stand-ins do not model', isset( $GLOBALS['unmodeled'] ) ? $GLOBALS['unmodeled'] : array(), array() );

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILURE(S)', $fails ) : 'ALL PASS', $total );

exit( $fails ? 1 : 0 );
