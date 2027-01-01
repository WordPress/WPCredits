<?php
/**
 * Student registration on the site (1.123.54): the settings, the Students columns, the record, the
 * Airtable row, the process, the form and the Registrations tab.
 *
 * Design of 5 November 2026. What each of the seven pins, and why:
 *
 * - **The settings.** No section of their own: each check sets them through the stand-in
 *   `WPCPM_Settings` below (the switch, the institution stages offered, the two retention periods,
 *   the program's contact address, the Airtable connection), and the sections read what each does.
 *   The fields of the Settings tab are bin/test-settings.php's.
 *
 * - **The columns.** Every Students column the row will write is read by `WPCPM_Mentors_Sync::fields()`
 *   under one key, and each name is a column of the Students table as the fixture
 *   `bin/fixtures/students-registration-columns.json` records it: a name Airtable does not know is a
 *   422 for the whole record, since `create_records()` sends no `typecast`. The nine choices of
 *   "Your field of study" are the ones the institutions' student form already offers, in its order.
 *
 * - **The record.** The private post a registration is kept in: the states, the answers kept whole
 *   with a typed backslash, the address kept as its hash, the one registration that holds an address,
 *   the outcome, the tries, Put back's requeue, and retention.
 *
 * - **The row.** The Students row a registration writes, shaped by each column's type, what it leaves
 *   out and the sentence that says so, the copy of the Languages table, and the search by address,
 *   all through the real `WPCPM_Airtable` with the transport stood in.
 *
 * - **The process.** What happens to a registration: the account, the registration held already, the
 *   Students row that holds the address, the new row, Airtable down or refusing, the 72 hours, a
 *   create whose answer was lost, the address's lock and the read again under it, the hourly run with
 *   its forty and the ones it passes over, and the three emails, word for word.
 *
 * - **The form.** The fourteen questions with the Airtable form's words, each refusal with its problem
 *   and its sentence, the page with each reason it is closed, the redraw with every answer kept, the
 *   submit path in the mentor form's order (read off the source, then exercised at each boundary),
 *   the two daily limits, the page that answers before the process runs on `shutdown`, and the one
 *   thank-you every path lands on.
 *
 * - **The tab.** The Registrations tab: who may see it and press, the views and their counts, the
 *   newest first and bounded, what each row says became of it, and the three presses.
 *
 * Run from the plugin root:  php bin/test-student-registration.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/mentor-applications.php';
require_once __DIR__ . '/stubs/settings-link.php';

$GLOBALS['settings'] = array();

/** The settings the registration reads, as a check sets them. */
class WPCPM_Settings {
	public static function get() {
		return $GLOBALS['settings'];
	}
	public static function get_value( $key, $fallback = null ) {
		return array_key_exists( $key, $GLOBALS['settings'] ) ? $GLOBALS['settings'][ $key ] : $fallback;
	}
	public static function is_connected() {
		$settings = self::get();

		return ! empty( $settings['api_token'] ) && ! empty( $settings['base_id'] );
	}
	public static function airtable_record_url( $table_key, $record_id ) {
		$settings  = self::get();
		$base      = isset( $settings['base_id'] ) ? trim( (string) $settings['base_id'] ) : '';
		$table     = isset( $settings[ $table_key ] ) ? trim( (string) $settings[ $table_key ] ) : '';
		$record_id = trim( (string) $record_id );

		if ( '' === $base || '' === $table || '' === $record_id ) {
			return '';
		}

		return 'https://airtable.com/' . rawurlencode( $base ) . '/' . rawurlencode( $table ) . '/' . rawurlencode( $record_id );
	}
}

require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-student-form.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-registration.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-typed-text.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-airtable.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-airtable-row.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ceiling.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-lock.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-form-guard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/mail/class-wpcpm-mail-catalog.php';
require_once WPCPM_PLUGIN_DIR . 'includes/mail/class-wpcpm-mail-templates.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-registration-process.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-admin-redirects.php';
require_once __DIR__ . '/stubs/guide-jobs.php';
require_once __DIR__ . '/stubs/join-slack.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-request.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-field-value.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-form-stash.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboards.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsors-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-test-institutions.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-import.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-application-form.php';

$GLOBALS['enqueued']   = array();
$GLOBALS['registered'] = array();

function shortcode_atts( $pairs, $atts, $shortcode = '' ) {
	$out = array();
	foreach ( $pairs as $name => $default ) {
		$out[ $name ] = array_key_exists( $name, (array) $atts ) ? $atts[ $name ] : $default;
	}
	return $out;
}
function is_admin() { return true; }
function wp_get_referer() { return 'https://example.test/wp-admin/admin.php?page=wpcpm-students&tab=registrations'; }
function wp_referer_field( $display = true ) { return ''; }
function _x( $text, $context, $domain = null ) { return $text; }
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

/** What the mail layer throws when a check has it die in the middle of a send. */
class WPCPM_Test_Mail_Died extends Exception {}

/** The mail layer at its contract: what a builder returns, to whom and under which id, or a refusal. */
class WPCPM_Mail {
	public static function send_to( $email, $context, $build, $locale = '' ) {
		if ( ! empty( $GLOBALS['mail_dies'] ) ) {
			throw new WPCPM_Test_Mail_Died( 'The mail layer died.' );
		}

		if ( ! is_email( $email ) || ! is_callable( $build ) || ! empty( $GLOBALS['mail_fails'] ) ) {
			return false;
		}

		$mail              = (array) call_user_func( $build, $email );
		$mail['to']        = $email;
		$mail['context']   = $context;
		$GLOBALS['mail'][] = $mail;

		// What another request does the moment after this email is sent, as a check plants it: run once, and forgotten.
		if ( isset( $GLOBALS['after_mail'] ) && is_callable( $GLOBALS['after_mail'] ) ) {
			$then                  = $GLOBALS['after_mail'];
			$GLOBALS['after_mail'] = null;
			$then();
		}

		return true;
	}
	public static function site_name() {
		return 'WordPress Credits';
	}
}

/** The lost-password page, as core draws its address. */
function wp_lostpassword_url( $redirect = '' ) {
	return 'https://example.test/wp-login.php?action=lostpassword';
}

/**
 * `wp_update_post()` as far as the process reaches it: the title, and the slug, which core makes again
 * from the title when it is handed an empty one for a private post, and the post's two dates, which a
 * registration takes when its address is confirmed. Each call is kept
 * (`$GLOBALS['updated_posts']`, unslashed), and while `$GLOBALS['update_fails']` is set it is refused,
 * as core refuses one the database would not take.
 */
function wp_update_post( $postarr, $wp_error = false ) {
	$data = wp_unslash( (array) $postarr );
	$post = get_post( isset( $data['ID'] ) ? (int) $data['ID'] : 0 );

	$GLOBALS['updated_posts'][] = $data;

	if ( ! $post || ! empty( $GLOBALS['update_fails'] ) ) {
		return $wp_error ? new WP_Error( 'db_update_error', 'Could not update post in the database.' ) : 0;
	}

	if ( isset( $data['post_title'] ) ) {
		$post->post_title = (string) $data['post_title'];
	}

	if ( array_key_exists( 'post_name', $data ) ) {
		$post->post_name = '' !== (string) $data['post_name'] ? (string) $data['post_name'] : trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( $post->post_title ) ), '-' );
	}

	// Its dates, as given: core keeps the pair it is handed.
	foreach ( array( 'post_date', 'post_date_gmt' ) as $date ) {
		if ( isset( $data[ $date ] ) ) {
			$post->$date = (string) $data[ $date ];
		}
	}

	return $post->ID;
}

$GLOBALS['mail'] = array();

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

/** A site where registrations are open, on invented IDs and an example.test address. */
function reset_world() {
	$GLOBALS['opts']     = array();
	$GLOBALS['settings'] = array(
		'students_table'                => 'tblSTUDENTS000001',
		'reports_table'                 => 'tblREPORTS0000001',
		'base_id'                       => 'appTESTBASE000001',
		'api_token'                     => 'patTESTNOTAREALTOKEN',
		'student_registrations_enabled' => true,
		'student_registration_stages'   => array( 'Confirmed' ),
		'application_spam_days'         => 30,
		'application_rejected_days'     => 365,
		'mail_contact'                  => 'programs@example.test',
	);
}

reset_world();

require_once __DIR__ . '/stubs/options-lock-wpdb.php';

echo "\n=== The columns ===\n";

$fixture_path = WPCPM_PLUGIN_DIR . 'bin/fixtures/students-registration-columns.json';
$fixture      = is_readable( $fixture_path ) ? json_decode( (string) file_get_contents( $fixture_path ), true ) : null;
$columns      = is_array( $fixture ) && isset( $fixture['columns'] ) ? (array) $fixture['columns'] : array();
$fields       = WPCPM_Mentors_Sync::fields();

$written = array(
	'student_record_name',
	'student_email',
	'student_institution',
	'student_study',
	'student_tutor',
	'student_tutor_email',
	'student_start',
	'student_end',
	'student_hours',
	'student_languages',
	'student_preferred_language',
	'student_access',
	'student_english',
	'student_privacy',
	'student_requested_track',
	'student_status',
);

$names = array();

foreach ( $written as $key ) {
	$names[ $key ] = isset( $fields[ $key ] ) ? $fields[ $key ] : null;
}

ck( 'the fixture is there, with the Students table, the day it was read and sixteen columns',
	array( is_array( $fixture ), isset( $fixture['students_table'] ) ? $fixture['students_table'] : null, isset( $fixture['read'] ) ? $fixture['read'] : null, count( $columns ) ),
	array( true, 'tbla8GZg5x6NY7aWt', '2026-11-05', 16 ) );
ck( 'the sixteen keys the row writes are the sync\'s own names, seven of them new, the Tutor column with its space and the preferred language with one r',
	$names,
	array(
		'student_record_name'        => 'Full Name',
		'student_email'              => 'Email',
		'student_institution'        => 'Educational Institutions',
		'student_study'              => 'Your field of study',
		'student_tutor'              => 'Tutor ',
		'student_tutor_email'        => 'Tutor email',
		'student_start'              => 'Start Date',
		'student_end'                => 'End Date',
		'student_hours'              => 'Total hours',
		'student_languages'          => 'Languages',
		'student_preferred_language' => 'Prefered language',
		'student_access'             => 'Accessibility needs',
		'student_english'            => 'English and proactivity acceptance',
		'student_privacy'            => 'Privacy Policy Compliance',
		'student_requested_track'    => 'Requested track',
		'student_status'             => 'Status',
	) );
ck( 'the Requested track column the release asks for is single line text, so a new track needs no change in Airtable',
	isset( $columns['Requested track'] ) ? $columns['Requested track'] : null, 'singleLineText' );
ck( 'every name the row writes is a column of the fixture, and the fixture holds no other',
	array( array_diff( array_values( $names ), array_keys( $columns ) ), array_diff( array_keys( $columns ), array_values( $names ) ) ),
	array( array(), array() ) );
ck( 'the Tutor column keeps its space and the preferred language its one r, in the fixture as in the sync',
	array( array_key_exists( 'Tutor ', $columns ), array_key_exists( 'Tutor', $columns ), array_key_exists( 'Prefered language', $columns ), array_key_exists( 'Preferred language', $columns ) ),
	array( true, false, true, false ) );
ck( 'the types are the table\'s: the tutor\'s address an email, the hours a number, the two languages links, the two acceptances checkboxes',
	array( isset( $columns['Tutor email'] ) ? $columns['Tutor email'] : null, isset( $columns['Total hours'] ) ? $columns['Total hours'] : null, isset( $columns['Languages'] ) ? $columns['Languages'] : null, isset( $columns['Prefered language'] ) ? $columns['Prefered language'] : null, isset( $columns['English and proactivity acceptance'] ) ? $columns['English and proactivity acceptance'] : null, isset( $columns['Privacy Policy Compliance'] ) ? $columns['Privacy Policy Compliance'] : null ),
	array( 'email', 'number', 'multipleRecordLinks', 'multipleRecordLinks', 'checkbox', 'checkbox' ) );
ck( 'the nine fields of study the fixture records are the ones the institutions\' student form offers, in its order',
	isset( $fixture['choices']['Your field of study'] ) ? $fixture['choices']['Your field of study'] : null,
	WPCPM_Institution_Student_Form::choices( 'field_of_study' ) );


echo "\n=== The record ===\n";

/** A post of another type, to read a registration through. */
function reg_plain_post() {
	return wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'A page' ) );
}

/** A registration's answers, as the form will hand them over: an invented student on example.test. */
function reg_fields( $email = 'ada@example.test', $name = 'Ada Tester' ) {
	return array(
		'name'  => $name,
		'email' => $email,
		'note'  => 'Typed a backslash: C:\\temp and a "quote"',
	);
}

$consent = array( 'at' => 1790000000, 'text' => 'I agree', 'version' => 'v1' );

ck( 'the post type, the states in order including pending publication, the lock and the wait',
	array( WPCPM_Student_Registration::POST_TYPE, WPCPM_Student_Registration::states(), WPCPM_Student_Registration::LOCK_PREFIX, WPCPM_Student_Registration::LOCK_TTL, WPCPM_Student_Registration::WAIT_HOURS ),
	array( 'wpcpm_stu_reg', array( 'waiting', 'written', 'account', 'already', 'failed', 'spam', 'unconfirmed', 'publishing' ), 'wpcpm_sreg_lock_', 300, 72 ) );

WPCPM_Student_Registration::init();
WPCPM_Student_Registration::register_post_type();

ck( 'the post type is private, with no screen, no REST, no query variable and a capability no role holds',
	isset( $GLOBALS['post_types'][ WPCPM_Student_Registration::POST_TYPE ] )
		? array_intersect_key( $GLOBALS['post_types'][ WPCPM_Student_Registration::POST_TYPE ], array_flip( array( 'public', 'show_ui', 'show_in_rest', 'query_var', 'capability_type' ) ) )
		: null,
	array( 'public' => false, 'show_ui' => false, 'show_in_rest' => false, 'query_var' => false, 'capability_type' => array( 'wpcpm_stu_reg', 'wpcpm_stu_regs' ) ) );

ck( 'the hash is lower case and trimmed, and empty for no address',
	array( WPCPM_Student_Registration::email_hash( '  Ada@Example.TEST ' ) === WPCPM_Student_Registration::email_hash( 'ada@example.test' ), WPCPM_Student_Registration::email_hash( 'ada@example.test' ) === wp_hash( 'ada@example.test' ), WPCPM_Student_Registration::email_hash( '   ' ) ),
	array( true, true, '' ) );
ck( 'the lock name is the prefix and the first 32 characters of the hash',
	WPCPM_Student_Registration::lock_name( 'Ada@example.test' ),
	'wpcpm_sreg_lock_' . substr( wp_hash( 'ada@example.test' ), 0, 32 ) );

$id   = WPCPM_Student_Registration::store( reg_fields( '  Ada@Example.TEST ' ), 'waiting', array( 'fast' ), $consent );
$post = WPCPM_Student_Registration::registration( $id );

ck( 'a stored registration is private, authored by nobody, titled with the name',
	array( $post instanceof WP_Post, $post ? $post->post_type : null, $post ? $post->post_status : null, $post ? $post->post_author : null, $post ? $post->post_title : null ),
	array( true, 'wpcpm_stu_reg', 'private', 0, 'Ada Tester' ) );
ck( 'it is waiting, and holds the answers whole with the typed backslash, the consent and the signals',
	array( WPCPM_Student_Registration::state_of( $post ), WPCPM_Student_Registration::fields_of( $post ), WPCPM_Student_Registration::consent_of( $post ), WPCPM_Student_Registration::signals_of( $post ), WPCPM_Student_Registration::name_of( $post ) ),
	array( 'waiting', reg_fields( '  Ada@Example.TEST ' ), $consent, array( 'fast' ), 'Ada Tester' ) );
ck( 'the address is kept as its hash, the same for any spelling of it',
	array( get_post_meta( $id, WPCPM_Student_Registration::META_EMAIL, true ), WPCPM_Student_Registration::email_of( $post ) ),
	array( WPCPM_Student_Registration::email_hash( 'ada@example.test' ), WPCPM_Student_Registration::email_hash( 'ada@example.test' ) ) );
ck( 'it is queued now, not settled, and has no first',
	array( abs( (int) get_post_meta( $id, WPCPM_Student_Registration::META_QUEUED, true ) - time() ) < 5, get_post_meta( $id, WPCPM_Student_Registration::META_SETTLED, true ), get_post_meta( $id, WPCPM_Student_Registration::META_FIRST, true ) ),
	array( true, '', '' ) );
ck( 'the outcome reads with every key present',
	WPCPM_Student_Registration::outcome_of( $post ),
	array( 'record' => '', 'records' => array(), 'found_on' => '', 'user' => 0, 'left_out' => array(), 'error' => '', 'tries' => 0, 'tried_at' => 0, 'create_sent' => 0, 'mail' => '' ) );
ck( 'a registration of a post that is not one, or of none, is null',
	array( WPCPM_Student_Registration::registration( 999999 ), WPCPM_Student_Registration::registration( reg_plain_post() ) ),
	array( null, null ) );

$none = WPCPM_Student_Registration::registration( WPCPM_Student_Registration::store( array( 'email' => 'nobody@example.test' ), 'surprise', array(), array() ) );

ck( 'a state that is not one is waiting, and a registration with no name is titled so',
	array( WPCPM_Student_Registration::state_of( $none ), $none->post_title ),
	array( 'waiting', 'Registration with no name' ) );

$spam = WPCPM_Student_Registration::registration( WPCPM_Student_Registration::store( reg_fields( 'bot@example.test', 'Bot' ), 'spam', array( 'hidden-field' ), $consent ) );

ck( 'a spam registration is settled when it is stored',
	array( WPCPM_Student_Registration::state_of( $spam ), abs( (int) get_post_meta( $spam->ID, WPCPM_Student_Registration::META_SETTLED, true ) - time() ) < 5 ),
	array( 'spam', true ) );

$already_id = WPCPM_Student_Registration::store( reg_fields( 'ada@example.test' ), 'already', array(), $consent, $id );
$already    = WPCPM_Student_Registration::registration( $already_id );

ck( 'an already entry keeps no answers, points at the first, and is settled',
	array( WPCPM_Student_Registration::state_of( $already ), isset( $GLOBALS['pmeta'][ $already_id ][ WPCPM_Student_Registration::META_FIELDS ] ), (int) get_post_meta( $already_id, WPCPM_Student_Registration::META_FIRST, true ), abs( (int) get_post_meta( $already_id, WPCPM_Student_Registration::META_SETTLED, true ) - time() ) < 5, WPCPM_Student_Registration::fields_of( $already ), $already->post_title ),
	array( 'already', false, $id, true, array(), 'Registration with no name' ) );

$GLOBALS['insert_fails'] = true;
ck( 'a registration WordPress refuses is 0', WPCPM_Student_Registration::store( reg_fields(), 'waiting', array(), $consent ), 0 );
$GLOBALS['insert_fails'] = false;

echo "\n=== The record: the one that holds an address ===\n";

$hash = WPCPM_Student_Registration::email_hash( 'held@example.test' );
$mk   = function ( $state, $email = 'held@example.test' ) use ( $consent ) {
	$new = WPCPM_Student_Registration::store( reg_fields( $email ), 'waiting', array(), $consent );
	if ( 'waiting' !== $state ) {
		WPCPM_Student_Registration::set_state( $new, $state );
	}

	return $new;
};

ck( 'nothing holds an address nobody registered', WPCPM_Student_Registration::held_for( $hash, 0 ), null );

$first = $mk( 'written' );
$held  = WPCPM_Student_Registration::held_for( $hash, 0 );

ck( 'a written registration holds it', $held ? $held->ID : null, $first );
ck( 'but never the one excluded', WPCPM_Student_Registration::held_for( $hash, $first ), null );

$GLOBALS['posts'] = array();
$GLOBALS['pmeta'] = array();

$older = $mk( 'waiting' );
$newer = $mk( 'waiting' );

$held = WPCPM_Student_Registration::held_for( $hash, $newer );
ck( 'an older waiting registration holds it against a newer one', $held ? $held->ID : null, $older );
ck( 'a newer waiting registration holds nothing against an older one', WPCPM_Student_Registration::held_for( $hash, $older ), null );

foreach ( array( 'failed', 'spam', 'account', 'already' ) as $state ) {
	$GLOBALS['posts'] = array();
	$GLOBALS['pmeta'] = array();

	$other = $mk( $state );
	$mine  = $mk( 'waiting' );

	ck( 'a ' . $state . ' registration holds nothing', WPCPM_Student_Registration::held_for( $hash, $mine ), null );
}

$GLOBALS['posts'] = array();
$GLOBALS['pmeta'] = array();

echo "\n=== The record: state, tries, requeue ===\n";

$a = $mk( 'waiting', 'a@example.test' );
$b = $mk( 'waiting', 'b@example.test' );

ck( 'a state that is not one is refused and changes nothing',
	array( WPCPM_Student_Registration::set_state( $a, 'lost' ), WPCPM_Student_Registration::state_of( WPCPM_Student_Registration::registration( $a ) ) ),
	array( false, 'waiting' ) );
ck( 'writing a state settles it, merges the outcome and keeps what was there',
	array( WPCPM_Student_Registration::set_state( $a, 'written', array( 'record' => 'recSTUDENT0000001' ) ), WPCPM_Student_Registration::set_state( $a, 'written', array( 'mail' => 'received' ) ) ),
	array( true, true ) );

$post_a  = WPCPM_Student_Registration::registration( $a );
$outcome = WPCPM_Student_Registration::outcome_of( $post_a );

ck( 'the outcome keeps both merges', array( $outcome['record'], $outcome['mail'] ), array( 'recSTUDENT0000001', 'received' ) );
ck( 'and the registration is settled', abs( (int) get_post_meta( $a, WPCPM_Student_Registration::META_SETTLED, true ) - time() ) < 5, true );

WPCPM_Student_Registration::set_state( $b, 'waiting' );
ck( 'setting waiting does not settle it', get_post_meta( $b, WPCPM_Student_Registration::META_SETTLED, true ), '' );

WPCPM_Student_Registration::note_try( $b, 'Airtable said no', 1790000100 );
WPCPM_Student_Registration::note_try( $b, 'Airtable said no again', 1790003700 );

$outcome = WPCPM_Student_Registration::outcome_of( WPCPM_Student_Registration::registration( $b ) );

ck( 'two tries count 2, the last error and time kept', array( $outcome['tries'], $outcome['error'], $outcome['tried_at'] ), array( 2, 'Airtable said no again', 1790003700 ) );

$s = $mk( 'waiting', 's@example.test' );
WPCPM_Student_Registration::set_state( $s, 'spam', array( 'error' => 'caught' ) );

ck( 'requeue puts a spam registration back to waiting, queued now, settled and outcome cleared',
	array( WPCPM_Student_Registration::requeue( $s ), WPCPM_Student_Registration::state_of( WPCPM_Student_Registration::registration( $s ) ), get_post_meta( $s, WPCPM_Student_Registration::META_SETTLED, true ), abs( (int) get_post_meta( $s, WPCPM_Student_Registration::META_QUEUED, true ) - time() ) < 5, WPCPM_Student_Registration::outcome_of( WPCPM_Student_Registration::registration( $s ) )['error'] ),
	array( true, 'waiting', '', true, '' ) );
ck( 'requeue leaves a registration that is not spam alone', array( WPCPM_Student_Registration::requeue( $a ), WPCPM_Student_Registration::state_of( WPCPM_Student_Registration::registration( $a ) ) ), array( false, 'written' ) );

ck( 'in_states lists by date then ID, oldest first when asked, and count_in counts',
	array(
		array_map( function ( $p ) { return $p->ID; }, WPCPM_Student_Registration::in_states( array( 'waiting' ), 0, 'ASC' ) ),
		array_map( function ( $p ) { return $p->ID; }, WPCPM_Student_Registration::in_states( array( 'waiting' ) ) ),
		array_map( function ( $p ) { return $p->ID; }, WPCPM_Student_Registration::in_states( array( 'waiting', 'written' ), 2 ) ),
		WPCPM_Student_Registration::count_in( array( 'waiting' ) ),
		WPCPM_Student_Registration::count_in( array( 'waiting', 'written', 'spam' ) ),
		WPCPM_Student_Registration::count_in( array( 'nonsense' ) ),
	),
	array( array( $b, $s ), array( $s, $b ), array( $s, $b ), 2, 3, 0 ) );

echo "\n=== The record: retention ===\n";

$GLOBALS['posts'] = array();
$GLOBALS['pmeta'] = array();

$now  = 1800000000;
$aged = function ( $state, $days_ago, $email ) use ( $mk, $now ) {
	$new = $mk( $state, $email );

	update_post_meta( $new, WPCPM_Student_Registration::META_SETTLED, $now - (int) round( $days_ago * DAY_IN_SECONDS ) );

	return $new;
};

$rows = array(
	'spam_old'     => $aged( 'spam', 31, 'p1@example.test' ),
	'spam_new'     => $aged( 'spam', 29, 'p2@example.test' ),
	'written_old'  => $aged( 'written', 366, 'p3@example.test' ),
	'written_new'  => $aged( 'written', 364, 'p4@example.test' ),
	'account_old'  => $aged( 'account', 366, 'p5@example.test' ),
	'already_old'  => $aged( 'already', 366, 'p6@example.test' ),
	'failed_old'   => $aged( 'failed', 366, 'p7@example.test' ),
	'failed_new'   => $aged( 'failed', 364, 'p8@example.test' ),
	'spam_between' => $aged( 'spam', 100, 'p9@example.test' ),
);

$waiting = $mk( 'waiting', 'p10@example.test' );
update_post_meta( $waiting, WPCPM_Student_Registration::META_QUEUED, $now - 400 * DAY_IN_SECONDS );

ck( 'purge with the defaults answers how many it removed', WPCPM_Student_Registration::purge( $now ), 6 );
ck( 'it removed spam past 30 days and the rest past 365, and kept what is younger and what waits',
	array_map( function ( $id ) { return null !== get_post( $id ); }, $rows + array( 'waiting' => $waiting ) ),
	array( 'spam_old' => false, 'spam_new' => true, 'written_old' => false, 'written_new' => true, 'account_old' => false, 'already_old' => false, 'failed_old' => false, 'failed_new' => true, 'spam_between' => false, 'waiting' => true ) );

$GLOBALS['settings']['application_spam_days']     = 0;
$GLOBALS['settings']['application_rejected_days'] = 0;

$old = $aged( 'spam', 4000, 'q1@example.test' );
$old2 = $aged( 'written', 4000, 'q2@example.test' );

ck( 'with both settings 0 nothing is removed', array( WPCPM_Student_Registration::purge( $now ), null !== get_post( $old ), null !== get_post( $old2 ) ), array( 0, true, true ) );

reset_world();

$one = $mk( 'waiting', 'r1@example.test' );
WPCPM_Student_Registration::forget_cached( $one );

WPCPM_Student_Registration::delete_all();

ck( 'delete_all removes every registration and its meta', array( count( WPCPM_Student_Registration::in_states( WPCPM_Student_Registration::states() ) ), isset( $GLOBALS['pmeta'][ $one ] ) ), array( 0, false ) );
ck( 'and an unmodeled query was never asked', $GLOBALS['unmodeled'] ?? array(), array() );

echo "\n=== The row ===\n";

/** The Students table as `fetch_schema()` gives one table, on the fixture's sixteen columns. */
function students_table_spec( array $changes = array() ) {
	global $columns, $fixture;

	$spec = array();

	foreach ( $columns as $name => $type ) {
		$options = array();

		if ( 'Your field of study' === $name ) {
			$options['choices'] = array();

			foreach ( $fixture['choices']['Your field of study'] as $choice ) {
				$options['choices'][] = array( 'name' => $choice );
			}
		}

		if ( 'Languages' === $name || 'Prefered language' === $name ) {
			$options['linkedTableId'] = 'tblLANGUAGES00001';
		}

		$spec[ $name ] = array(
			'type'    => $type,
			'options' => $options,
		);
	}

	foreach ( $changes as $name => $column ) {
		if ( null === $column ) {
			unset( $spec[ $name ] );
		} else {
			$spec[ $name ] = $column;
		}
	}

	return array(
		'name'    => 'Students',
		'primary' => 'Full Name',
		'columns' => $spec,
	);
}

/** The links the form's draw holds: record ID to name, for the institutions and the languages. */
function links() {
	return array(
		'institutions' => array(
			'recINSTITUTION001' => 'Example University',
			'recINSTITUTION002' => 'Sample College',
		),
		'languages'    => array(
			'recLANGENGLISH001' => 'English',
			'recLANGPOLISH0001' => 'Polish',
			'recLANGSPANISH001' => 'Spanish',
		),
	);
}

/** The answers as the form stores them. */
function answers( array $more = array() ) {
	return array_merge(
		array(
			'name'             => 'Ada Example',
			'email'            => 'ada@example.test',
			'institution'      => 'recINSTITUTION001',
			'institution_name' => 'Example University',
			'study'            => 'technology & engineering',
			'tutor'            => 'Tutor Example',
			'tutor_email'      => 'tutor@example.test',
			'start'            => '2026-12-01',
			'end'              => '2027-03-31',
			'hours'            => '150.5',
			'languages'        => array( 'Polish', 'English' ),
			'preferred'        => 'English',
			'access'           => 'Large text &amp; a screen reader, "please" &lt; 3 steps.',
			'english'          => true,
			'privacy'          => true,
		),
		$more
	);
}

$row = WPCPM_Student_Airtable_Row::cells_for( answers(), students_table_spec(), links() );

ck( 'the row a registration writes, column by column: the answers by each column\'s type, Tutor with its space, the two boxes ticked',
	$row['cells'],
	array(
		'Full Name'                          => 'Ada Example',
		'Email'                              => 'ada@example.test',
		'Educational Institutions'           => array( 'recINSTITUTION001' ),
		'Your field of study'                => 'Technology & Engineering',
		'Tutor '                             => 'Tutor Example',
		'Tutor email'                        => 'tutor@example.test',
		'Start Date'                         => '2026-12-01',
		'End Date'                           => '2027-03-31',
		'Total hours'                        => 150.5,
		'Languages'                          => array( 'recLANGPOLISH0001', 'recLANGENGLISH001' ),
		'Prefered language'                  => array( 'recLANGENGLISH001' ),
		'Accessibility needs'                => 'Large text & a screen reader, "please" < 3 steps.',
		'English and proactivity acceptance' => true,
		'Privacy Policy Compliance'          => true,
	) );
ck( 'and Status is not sent, so Airtable keeps it empty', array_key_exists( 'Status', $row['cells'] ), false );
ck( 'and nothing is left out', $row['left_out'], array() );

$row = WPCPM_Student_Airtable_Row::cells_for( answers( array( 'languages' => array( 'Polish', 'Klingon' ) ) ), students_table_spec(), links() );

ck( 'a language the copy lacks is left out by name and the one it holds is written',
	array( $row['cells']['Languages'], $row['left_out'] ),
	array( array( 'recLANGPOLISH0001' ), array( 'Languages' => array( 'why' => 'unmatched', 'values' => array( 'Klingon' ) ) ) ) );
ck( 'and says so, word for word', WPCPM_Student_Airtable_Row::left_out_sentence( $row['left_out'] ), 'Languages: not in the base: Klingon.' );

$gone = links();
unset( $gone['institutions']['recINSTITUTION001'] );
$row  = WPCPM_Student_Airtable_Row::cells_for( answers(), students_table_spec(), $gone );

ck( 'an institution the links no longer hold is left out by its name, and the rest of the row is written',
	array( array_key_exists( 'Educational Institutions', $row['cells'] ), $row['cells']['Full Name'], $row['left_out'] ),
	array( false, 'Ada Example', array( 'Educational Institutions' => array( 'why' => 'unmatched', 'values' => array( 'Example University' ) ) ) ) );
ck( 'and says so', WPCPM_Student_Airtable_Row::left_out_sentence( $row['left_out'] ), 'Educational Institutions: not in the base: Example University.' );

$row = WPCPM_Student_Airtable_Row::cells_for( answers( array( 'study' => 'Basket Weaving' ) ), students_table_spec(), links() );

ck( 'a field of study the column lacks is left out by name',
	array( array_key_exists( 'Your field of study', $row['cells'] ), $row['left_out'] ),
	array( false, array( 'Your field of study' => array( 'why' => 'unmatched', 'values' => array( 'Basket Weaving' ) ) ) ) );

$row = WPCPM_Student_Airtable_Row::cells_for( answers(), students_table_spec( array( 'Accessibility needs' => null ) ), links() );

ck( 'a column the table lacks is left out as no-column, and said so',
	array( array_key_exists( 'Accessibility needs', $row['cells'] ), $row['left_out'], WPCPM_Student_Airtable_Row::left_out_sentence( $row['left_out'] ) ),
	array( false, array( 'Accessibility needs' => array( 'why' => 'no-column', 'values' => array() ) ), 'Accessibility needs: the Students table has no such column.' ) );

$row = WPCPM_Student_Airtable_Row::cells_for( answers(), students_table_spec( array( 'Total hours' => array( 'type' => 'rating', 'options' => array() ) ) ), links() );

ck( 'a column of a type the site does not write is left out as type, and said so',
	array( array_key_exists( 'Total hours', $row['cells'] ), $row['left_out'], WPCPM_Student_Airtable_Row::left_out_sentence( $row['left_out'] ) ),
	array( false, array( 'Total hours' => array( 'why' => 'type', 'values' => array( 'rating' ) ) ), 'Total hours: the column is a rating, which the site does not write.' ) );

$row = WPCPM_Student_Airtable_Row::cells_for(
	answers( array( 'languages' => array( 'Klingon' ), 'study' => 'Basket Weaving' ) ),
	students_table_spec( array( 'Total hours' => array( 'type' => 'rating', 'options' => array() ), 'Tutor email' => null ) ),
	links()
);

ck( 'several are said in the order of the row, joined by a space',
	WPCPM_Student_Airtable_Row::left_out_sentence( $row['left_out'] ),
	'Your field of study: not in the base: Basket Weaving. Tutor email: the Students table has no such column. Total hours: the column is a rating, which the site does not write. Languages: not in the base: Klingon.' );

$row = WPCPM_Student_Airtable_Row::cells_for( answers( array( 'track' => 'Developer Track', 'track_name' => 'Developer Track' ) ), students_table_spec(), links() );

ck( 'the track a student asked for is written as its name, in the Requested track column, and nothing else changes',
	array( $row['cells']['Requested track'], count( $row['cells'] ), $row['left_out'] ),
	array( 'Developer Track', 15, array() ) );

$row = WPCPM_Student_Airtable_Row::cells_for( answers( array( 'track' => 'not-sure', 'track_name' => 'Not sure yet' ) ), students_table_spec(), links() );

ck( 'Not sure yet is written as those words, never the posted key', $row['cells']['Requested track'], 'Not sure yet' );

$row = WPCPM_Student_Airtable_Row::cells_for( answers(), students_table_spec(), links() );

ck( 'a registration with no track asked writes no cell and leaves nothing out', array( array_key_exists( 'Requested track', $row['cells'] ), $row['left_out'] ), array( false, array() ) );

$row = WPCPM_Student_Airtable_Row::cells_for( answers( array( 'track' => 'Developer Track', 'track_name' => 'Developer Track' ) ), students_table_spec( array( 'Requested track' => null ) ), links() );
$ref = WPCPM_Student_Airtable_Row::cells_for( answers(), students_table_spec( array( 'Requested track' => null ) ), links() );

ck( 'a base without the column gets the row without it, the column named as no-column, and the other cells unchanged',
	array( array_key_exists( 'Requested track', $row['cells'] ), $row['cells'] === $ref['cells'], $row['left_out'], WPCPM_Student_Airtable_Row::left_out_sentence( $row['left_out'] ) ),
	array( false, true, array( 'Requested track' => array( 'why' => 'no-column', 'values' => array() ) ), 'Requested track: the Students table has no such column.' ) );
ck( 'and nothing left out is no sentence', WPCPM_Student_Airtable_Row::left_out_sentence( array() ), '' );

$row = WPCPM_Student_Airtable_Row::cells_for( answers(), students_table_spec( array( 'Tutor email' => array( 'type' => 'singleLineText', 'options' => array() ) ) ), links() );

ck( 'Tutor email as a single line of text takes the address too', array( $row['cells']['Tutor email'], $row['left_out'] ), array( 'tutor@example.test', array() ) );

$row = WPCPM_Student_Airtable_Row::cells_for( answers( array( 'tutor' => '', 'tutor_email' => '', 'access' => '' ) ), students_table_spec(), links() );

ck( 'an empty tutor, tutor address and accessibility answer send nothing and are not left out',
	array( array_key_exists( 'Tutor ', $row['cells'] ), array_key_exists( 'Tutor email', $row['cells'] ), array_key_exists( 'Accessibility needs', $row['cells'] ), $row['left_out'] ),
	array( false, false, false, array() ) );

/* ---- the transport ---------------------------------------------------------------------------- */

$GLOBALS['now']      = 1700000000.0;
$GLOBALS['sent']     = array();
$GLOBALS['airtable'] = array();

function wp_remote_request( $url, $args = array() ) {
	$GLOBALS['sent'][] = array( 'url' => $url, 'args' => $args );

	$method = isset( $args['method'] ) ? $args['method'] : 'GET';

	if ( false !== strpos( $url, '/meta/bases/' ) ) {
		$route = 'schema';
	} elseif ( 'POST' === $method ) {
		$route = 'create';
	} elseif ( false !== strpos( $url, '/tblLANGUAGES00001' ) ) {
		$route = 'languages';
	} elseif ( false !== strpos( $url, '/tblSTUDENTS000001' ) ) {
		$route = 'find';
	} elseif ( false !== strpos( $url, '/tblREPORTS0000001' ) ) {
		$route = 'find_report';
	} else {
		throw new Exception( 'wp_remote_request() called for a URL no route holds: ' . $url );
	}

	if ( ! isset( $GLOBALS['airtable'][ $route ] ) ) {
		// In site mode a request is kept in the list and refused, so a check after each block names it.
		if ( ! empty( $GLOBALS['transport_refuses'] ) ) {
			return new WP_Error( 'http_request_failed', 'No request is answered in site mode.' );
		}

		throw new Exception( 'wp_remote_request() called for ' . $route . ' with nothing set: ' . $url );
	}

	return $GLOBALS['airtable'][ $route ];
}
function wp_remote_retrieve_response_code( $r ) {
	return is_array( $r ) ? ( $r['response']['code'] ?? 200 ) : 0;
}
function wp_remote_retrieve_body( $r ) {
	return is_array( $r ) ? ( $r['body'] ?? '' ) : '';
}
function wp_remote_retrieve_header( $r, $h ) {
	foreach ( ( is_array( $r ) && isset( $r['headers'] ) ) ? $r['headers'] : array() as $name => $value ) {
		if ( strtolower( $name ) === strtolower( $h ) ) {
			return $value;
		}
	}

	return '';
}

/** A canned answer in the shape `wp_remote_request()` returns. */
function api_answer( $code, $body ) {
	return array(
		'response' => array( 'code' => $code ),
		'headers'  => array(),
		'body'     => is_string( $body ) ? $body : json_encode( $body ),
	);
}

/** The base's schema as Airtable's meta endpoint answers it, built from the Students table spec and a Languages table. */
function schema_answer() {
	$fields = array();
	$index  = 0;

	foreach ( students_table_spec()['columns'] as $name => $column ) {
		$fields[] = array(
			'id'      => 'fldSTU' . ++$index,
			'name'    => $name,
			'type'    => $column['type'],
			'options' => $column['options'],
		);
	}

	return api_answer(
		200,
		array(
			'tables' => array(
				array(
					'id'             => 'tblSTUDENTS000001',
					'name'           => 'Students',
					'primaryFieldId' => 'fldSTU1',
					'fields'         => $fields,
				),
				array(
					'id'             => 'tblLANGUAGES00001',
					'name'           => 'Languages',
					'primaryFieldId' => 'fldLANG1',
					'fields'         => array( array( 'id' => 'fldLANG1', 'name' => 'Name', 'type' => 'singleLineText' ) ),
				),
			),
		)
	);
}

/** A client on the suite's clock, with nothing recorded, sent or kept. */
function fresh_client() {
	reset_world();

	$GLOBALS['now']               = 1700000000.0;
	$GLOBALS['sent']              = array();
	$GLOBALS['transients']        = array();
	$GLOBALS['transport_refuses'] = false;
	$GLOBALS['airtable']   = array( 'schema' => schema_answer() );

	WPCPM_Airtable::for_tests(
		static function () {
			return $GLOBALS['now'];
		},
		static function ( $seconds ) {
			$GLOBALS['now'] += $seconds;
		}
	);

	return new WPCPM_Airtable( array( 'api_token' => 'patTESTNOTAREALTOKEN', 'base_id' => 'appTESTBASE000001' ) );
}

$client = fresh_client();
$table    = WPCPM_Student_Airtable_Row::students_table( $client );

ck( 'the Students table is the one the setting names, as the schema gives it',
	array( is_array( $table ), $table['name'] ?? null, $table['primary'] ?? null, array_keys( $table['columns'] ?? array() ) === array_keys( $columns ) ),
	array( true, 'Students', 'Full Name', true ) );

$GLOBALS['settings']['students_table'] = 'tblNOSUCHTABLE01';
$client                              = fresh_client();
$GLOBALS['settings']['students_table'] = 'tblNOSUCHTABLE01';
$missing                               = WPCPM_Student_Airtable_Row::students_table( $client );

ck( 'a table the base lacks is the client\'s own error, as it came', array( is_wp_error( $missing ), $missing->get_error_code() ), array( true, 'wpcpm_airtable_no_table' ) );

$client                          = fresh_client();
$GLOBALS['airtable']['schema']     = api_answer( 403, array( 'error' => array( 'type' => 'NOT_AUTHORIZED' ) ) );
$refused                           = WPCPM_Student_Airtable_Row::students_table( $client );

ck( 'and a schema the token is refused is the error as it came', array( is_wp_error( $refused ), $refused->get_error_code() ), array( true, 'wpcpm_airtable_error' ) );

echo "\n--- Finding a row by address ---\n";

$client                  = fresh_client();
$GLOBALS['airtable']['find'] = api_answer( 200, array( 'records' => array( array( 'id' => 'recSTUDENTROW0001', 'fields' => array() ), array( 'id' => 'not-an-id', 'fields' => array() ) ) ) );
$found                     = WPCPM_Student_Airtable_Row::find_by_email( '  Ada.O\'Brien+wp@Example.test ', $client );

ck( 'the IDs found are the record IDs Airtable gave, and only those', $found, array( 'recSTUDENTROW0001' ) );
ck( 'and one GET was sent', array( count( $GLOBALS['sent'] ), $GLOBALS['sent'][0]['args']['method'] ), array( 1, 'GET' ) );

parse_str( (string) parse_url( $GLOBALS['sent'][0]['url'], PHP_URL_QUERY ), $query );

ck( 'whose formula compares the address trimmed and in lower case, the quote escaped', $query['filterByFormula'] ?? null, "TRIM(LOWER({Email})) = 'ada.o\\'brien+wp@example.test'" );
ck( 'and whose URL carries the plus sign as %2B, so Airtable does not read a space', false !== strpos( $GLOBALS['sent'][0]['url'], '%2B' ), true );
ck( 'and asks for the address column alone', $query['fields'] ?? null, array( 'Email' ) );

$empty = WPCPM_Student_Airtable_Row::find_by_email( '   ', $client );

ck( 'an empty address is an error, and nothing more is sent', array( is_wp_error( $empty ), count( $GLOBALS['sent'] ) ), array( true, 1 ) );

$GLOBALS['airtable']['find'] = api_answer( 200, array( 'records' => array() ) );

ck( 'an address nobody has is no IDs', WPCPM_Student_Airtable_Row::find_by_email( 'nobody@example.test', $client ), array() );

$GLOBALS['airtable']['find'] = api_answer( 500, array( 'error' => 'SERVER' ) );
$failed                      = WPCPM_Student_Airtable_Row::find_by_email( 'ada@example.test', $client );

ck( 'and a failed read is the error', is_wp_error( $failed ), true );

$client                             = fresh_client();
$GLOBALS['airtable']['find_report'] = api_answer( 200, array( 'records' => array( array( 'id' => 'recREPORTROW00001', 'fields' => array() ), array( 'id' => 'not-an-id', 'fields' => array() ) ) ) );
$found                              = WPCPM_Student_Airtable_Row::find_report_by_email( '  Ada.O\'Brien+wp@Example.test ', $client );

ck( 'the Students Reports table is read the same way: the record IDs Airtable gave, and only those', $found, array( 'recREPORTROW00001' ) );

parse_str( (string) parse_url( $GLOBALS['sent'][0]['url'], PHP_URL_QUERY ), $query );

ck( 'one GET to the Students Reports table, the address compared trimmed and in lower case, the address column alone',
	array( count( $GLOBALS['sent'] ), $GLOBALS['sent'][0]['args']['method'], false !== strpos( $GLOBALS['sent'][0]['url'], '/tblREPORTS0000001?' ), $query['filterByFormula'] ?? null, $query['fields'] ?? null ),
	array( 1, 'GET', true, "TRIM(LOWER({Email})) = 'ada.o\\'brien+wp@example.test'", array( 'Email' ) ) );
ck( 'an empty address is an error there too, and nothing more is sent',
	array( is_wp_error( WPCPM_Student_Airtable_Row::find_report_by_email( '  ', $client ) ), count( $GLOBALS['sent'] ) ), array( true, 1 ) );

$GLOBALS['airtable']['find_report'] = api_answer( 500, array( 'error' => 'SERVER' ) );

ck( 'and a failed read is the error', is_wp_error( WPCPM_Student_Airtable_Row::find_report_by_email( 'ada@example.test', $client ) ), true );

echo "\n--- Creating the row ---\n";

$client                      = fresh_client();
$GLOBALS['airtable']['create'] = api_answer( 200, array( 'records' => array( array( 'id' => 'recSTUDENTROW0001', 'fields' => array() ) ) ) );
$created                       = WPCPM_Student_Airtable_Row::create( array( 'Full Name' => 'Ada Example' ), $client );
$posted                        = json_decode( (string) $GLOBALS['sent'][0]['args']['body'], true );

ck( 'a created row answers its record ID', $created, 'recSTUDENTROW0001' );
ck( 'with one POST of the one record and no typecast', array( count( $GLOBALS['sent'] ), $GLOBALS['sent'][0]['args']['method'], $posted ), array( 1, 'POST', array( 'records' => array( array( 'fields' => array( 'Full Name' => 'Ada Example' ) ) ) ) ) );

$GLOBALS['airtable']['create'] = api_answer( 200, array( 'records' => array() ) );
$none                          = WPCPM_Student_Airtable_Row::create( array( 'Full Name' => 'Ada Example' ), $client );

ck( 'an answer without a record ID is the error that says so', array( is_wp_error( $none ), $none->get_error_message() ), array( true, 'Airtable did not answer with a record ID.' ) );

$GLOBALS['airtable']['create'] = api_answer( 422, array( 'error' => array( 'type' => 'INVALID_VALUE_FOR_COLUMN', 'message' => 'Field is invalid' ) ) );
update_option( WPCPM_Student_Airtable_Row::LANGUAGES_OPTION, array( 'read' => 1700000000, 'table' => 'tblLANGUAGES00001', 'names' => array( 'recLANGENGLISH001' => 'English' ), 'stale' => false ), false );
$refused = WPCPM_Student_Airtable_Row::create( array( 'Full Name' => 'Ada Example' ), $client );

ck( 'a 422 is the error as it came', array( is_wp_error( $refused ), $refused->get_error_data()['status'] ?? null ), array( true, 422 ) );
ck( 'and marks the copy of the Languages table stale, keeping its names', array( get_option( WPCPM_Student_Airtable_Row::LANGUAGES_OPTION )['stale'], WPCPM_Student_Airtable_Row::languages() ), array( true, array( 'recLANGENGLISH001' => 'English' ) ) );

echo "\n--- The copy of the Languages table ---\n";

$languages_answer = api_answer(
	200,
	array(
		'records' => array(
			array( 'id' => 'recLANGSPANISH001', 'fields' => array( 'Name' => 'Spanish' ) ),
			array( 'id' => 'recLANGPOLISH0001', 'fields' => array( 'Name' => ' Polish ' ) ),
			array( 'id' => 'recLANGENGLISH001', 'fields' => array( 'Name' => 'english' ) ),
			array( 'id' => 'recLANGBLANK00001', 'fields' => array() ),
			array( 'id' => 'recLANGDUPPOLISH1', 'fields' => array( 'Name' => 'polish' ) ),
			array( 'id' => 'not-an-id', 'fields' => array( 'Name' => 'Latin' ) ),
		),
	)
);

$client                      = fresh_client();
$GLOBALS['airtable']['languages'] = $languages_answer;
$NOW                           = 1700000000;

ck( 'with no copy, languages() is empty', WPCPM_Student_Airtable_Row::languages(), array() );
ck( 'refresh_languages() reads the table the Languages column links and answers true', WPCPM_Student_Airtable_Row::refresh_languages( $client, $NOW ), true );
ck( 'the copy is record ID to name, A to Z without regard to case, a name held twice, a row with no name and a row with no record ID passed over',
	WPCPM_Student_Airtable_Row::languages(),
	array( 'recLANGENGLISH001' => 'english', 'recLANGPOLISH0001' => 'Polish', 'recLANGSPANISH001' => 'Spanish' ) );

ck( 'and what is stored holds those three alone: the row with no name and the row with no record ID never reach the option',
	array_keys( get_option( WPCPM_Student_Airtable_Row::LANGUAGES_OPTION )['names'] ),
	array( 'recLANGENGLISH001', 'recLANGPOLISH0001', 'recLANGSPANISH001' ) );

$reads = static function () {
	return count( array_filter( $GLOBALS['sent'], static function ( $request ) {
		return false !== strpos( $request['url'], '/tblLANGUAGES00001' );
	} ) );
};

ck( 'and it was one read of the linked table, asking for its first column alone', array( $reads(), false !== strpos( $GLOBALS['sent'][ count( $GLOBALS['sent'] ) - 1 ]['url'], 'fields%5B%5D=Name' ) ), array( 1, true ) );
ck( 'within the day it does not read again', array( WPCPM_Student_Airtable_Row::refresh_languages( $client, $NOW + 3600 ), $reads() ), array( false, 1 ) );
ck( 'a day on it reads again', array( WPCPM_Student_Airtable_Row::refresh_languages( $client, $NOW + 90000 ), $reads() ), array( true, 2 ) );

$GLOBALS['airtable']['create'] = api_answer( 422, array( 'error' => 'INVALID' ) );
WPCPM_Student_Airtable_Row::create( array( 'Full Name' => 'Ada Example' ), $client );

ck( 'a refused create marks it stale, and then it reads again within the day', array( get_option( WPCPM_Student_Airtable_Row::LANGUAGES_OPTION )['stale'], WPCPM_Student_Airtable_Row::refresh_languages( $client, $NOW + 90100 ), $reads() ), array( true, true, 3 ) );
ck( 'and the copy is fresh again', get_option( WPCPM_Student_Airtable_Row::LANGUAGES_OPTION )['stale'], false );

$GLOBALS['airtable']['languages'] = api_answer( 500, array( 'error' => 'SERVER' ) );
$failed                           = WPCPM_Student_Airtable_Row::refresh_languages( $client, $NOW + 2 * 90000 );

ck( 'a failed read answers the error and keeps the old copy', array( is_wp_error( $failed ), array_keys( WPCPM_Student_Airtable_Row::languages() ) ), array( true, array( 'recLANGENGLISH001', 'recLANGPOLISH0001', 'recLANGSPANISH001' ) ) );

echo "\n--- The institutions ---\n";

update_option(
	WPCPM_Institutions_Index::OPT_NAME,
	array(
		'v'    => WPCPM_Institutions_Index::VERSION,
		'read' => 1700000000,
		'rows' => array(
			'recINSTITUTION001' => array( 'record_id' => 'recINSTITUTION001', 'name' => 'Example University ' ),
			'recINSTITUTION002' => array( 'record_id' => 'recINSTITUTION002', 'name' => 'Sample College' ),
		),
	)
);

ck( 'institution_links() is every row of the index, record ID to its name trimmed',
	WPCPM_Student_Airtable_Row::institution_links(),
	array( 'recINSTITUTION001' => 'Example University', 'recINSTITUTION002' => 'Sample College' ) );

echo "\n=== What happens to a registration ===\n";

$T = 1800000000;

/** The transport answers a failed connection, with no status, for each route named (all of them by default). */
function airtable_down( array $routes = array( 'schema', 'find', 'create', 'languages' ) ) {
	foreach ( $routes as $route ) {
		$GLOBALS['airtable'][ $route ] = new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' );
	}
}

/** The create is refused with a status. */
function airtable_refuses( $code ) {
	$GLOBALS['airtable']['create'] = api_answer( $code, array( 'error' => array( 'type' => 'INVALID_VALUE_FOR_COLUMN', 'message' => 'Field is invalid' ) ) );
}

/** The search answers these record IDs. */
function airtable_holds( array $ids ) {
	$records = array();

	foreach ( $ids as $id ) {
		$records[] = array( 'id' => $id, 'fields' => array() );
	}

	$GLOBALS['airtable']['find'] = api_answer( 200, array( 'records' => $records ) );
}

/** A site with registrations open, Airtable answering, the languages and institutions the row needs, and nothing sent. */
/** A new request: what the freeze's class keeps for the rest of one request (a freeze it saw afresh) is gone. */
function freeze_new_request() {
	if ( class_exists( 'WPCPM_People_Freeze', false ) && property_exists( 'WPCPM_People_Freeze', 'seen_fresh' ) ) {
		Closure::bind( static function () { self::$seen_fresh = null; }, null, 'WPCPM_People_Freeze' )();
	}
}

function process_world() {
	freeze_new_request();
	global $T, $languages_answer;

	$client = fresh_client();

	$GLOBALS['users']     = array();
	$GLOBALS['posts']     = array();
	$GLOBALS['pmeta']     = array();
	$GLOBALS['mail']      = array();
	$GLOBALS['mail_fails'] = false;
	$GLOBALS['cron']      = array();

	$GLOBALS['update_fails']  = false;
	$GLOBALS['updated_posts'] = array();

	airtable_holds( array() );

	$GLOBALS['airtable']['find_report'] = api_answer( 200, array( 'records' => array() ) );
	$GLOBALS['airtable']['create']    = api_answer( 200, array( 'records' => array( array( 'id' => 'recSTUDENTROW0001', 'fields' => array() ) ) ) );
	$GLOBALS['airtable']['languages'] = $languages_answer;

	update_option( WPCPM_Student_Airtable_Row::LANGUAGES_OPTION, array( 'read' => $T - 100, 'table' => 'tblLANGUAGES00001', 'names' => links()['languages'], 'stale' => false ), false );
	update_option(
		WPCPM_Institutions_Index::OPT_NAME,
		array(
			'v'    => WPCPM_Institutions_Index::VERSION,
			'read' => 1700000000,
			'rows' => array(
				'recINSTITUTION001' => array( 'record_id' => 'recINSTITUTION001', 'name' => 'Example University' ),
				'recINSTITUTION002' => array( 'record_id' => 'recINSTITUTION002', 'name' => 'Sample College' ),
			),
		)
	);

	return $client;
}

/** The answers as the form stores them: the privacy tick is the consent's, not an answer. */
function stored_answers( array $more = array() ) {
	$answers = answers( $more );

	unset( $answers['privacy'] );

	return $answers;
}

/** A waiting registration, queued this many seconds before the suite's now. */
function waiting_reg( array $more = array(), $age = 60 ) {
	global $T, $consent;

	$id = WPCPM_Student_Registration::store( stored_answers( $more ), 'waiting', array(), $consent );

	update_post_meta( $id, WPCPM_Student_Registration::META_QUEUED, $T - $age );

	return $id;
}

/** A registration's state, or null once it is deleted. */
function reg_state( $id ) {
	$post = WPCPM_Student_Registration::registration( $id );

	return null === $post ? null : WPCPM_Student_Registration::state_of( $post );
}

/** A registration's outcome, or null once it is deleted. */
function reg_outcome( $id ) {
	$post = WPCPM_Student_Registration::registration( $id );

	return null === $post ? null : WPCPM_Student_Registration::outcome_of( $post );
}

/** A registration's signals, or null once it is deleted. */
function reg_signals( $id ) {
	$post = WPCPM_Student_Registration::registration( $id );

	return null === $post ? null : WPCPM_Student_Registration::signals_of( $post );
}

/** How many requests of a method the transport has seen. */
function requests( $method ) {
	return count( array_filter( $GLOBALS['sent'], static function ( $request ) use ( $method ) {
		return $method === ( isset( $request['args']['method'] ) ? $request['args']['method'] : 'GET' );
	} ) );
}

/** The contexts and recipients of the mail sent. */
function mail_log() {
	return array_map( static function ( $mail ) {
		return $mail['context'] . ' to ' . $mail['to'];
	}, $GLOBALS['mail'] );
}

ck( 'the constants: the hourly hook, the run lock, its time, the batch, the mail key, the three email ids and the four signals',
	array(
		WPCPM_Student_Registration_Process::CRON_HOURLY,
		WPCPM_Student_Registration_Process::RUN_LOCK,
		WPCPM_Student_Registration_Process::RUN_TTL,
		WPCPM_Student_Registration_Process::BATCH,
		WPCPM_Student_Registration_Process::MAIL_KEY,
		WPCPM_Student_Registration_Process::MAIL_RECEIVED,
		WPCPM_Student_Registration_Process::MAIL_ACCOUNT,
		WPCPM_Student_Registration_Process::MAIL_ALREADY,
		WPCPM_Student_Registration_Process::SIGNAL_SITE_CEILING,
		WPCPM_Student_Registration_Process::SIGNAL_MAIL_CEILING,
		WPCPM_Student_Registration_Process::SIGNAL_MAIL_FAILED,
		WPCPM_Student_Registration_Process::SIGNAL_HELD,
	),
	array( 'wpcpm_student_registrations_hourly', 'wpcpm_sreg_lock_run', 900, 40, 'student-register-mail', 'student-registration-received', 'student-registration-account', 'student-registration-already', 'site-ceiling', 'mail-ceiling', 'mail-failed', 'held' ) );

echo "\n--- The hourly job on the clock ---\n";

process_world();
$GLOBALS['hooks'] = array();
WPCPM_Student_Registration_Process::init();

ck( 'init() hangs the run on the hourly hook and the schedule on init at 20',
	array( isset( $GLOBALS['hooks'][ WPCPM_Student_Registration_Process::CRON_HOURLY ] ), isset( $GLOBALS['hooks']['init'] ) ),
	array( true, true ) );

WPCPM_Student_Registration_Process::schedule();
$first_event = $GLOBALS['cron'][ WPCPM_Student_Registration_Process::CRON_HOURLY ];
WPCPM_Student_Registration_Process::schedule();

ck( 'schedule() puts one hourly event five minutes out, and again changes nothing',
	array( $first_event['every'], abs( $first_event['at'] - ( time() + 5 * MINUTE_IN_SECONDS ) ) < 5, $GLOBALS['cron'][ WPCPM_Student_Registration_Process::CRON_HOURLY ] === $first_event ),
	array( 'hourly', true, true ) );

WPCPM_Student_Registration_Process::unschedule();

ck( 'unschedule() takes it off the clock', isset( $GLOBALS['cron'][ WPCPM_Student_Registration_Process::CRON_HOURLY ] ), false );

echo "\n--- The account path ---\n";

foreach ( array( 'a student' => array( 'wpcpm_student' ), 'a mentor' => array( 'wpcpm_mentor' ), 'an Administrator' => array( 'administrator' ) ) as $who => $roles ) {
	$client = process_world();
	an_account( 77, 'Ada Account', 'Ada@Example.test', $roles );

	$id     = waiting_reg( array( 'email' => 'Ada@Example.test' ) );
	$result = WPCPM_Student_Registration_Process::process( $id, $client, $T );

	ck( 'an account with the address, ' . $who . ': account, its ID kept, no request, one email to the address as typed',
		array( $result, reg_state( $id ), reg_outcome( $id )['user'], $GLOBALS['sent'], mail_log() ),
		array( 'account', 'account', 77, array(), array( 'student-registration-account to Ada@Example.test' ) ) );
}

$body = $GLOBALS['mail'][0]['body'];

ck( 'and the account email carries the sign-in link and the password reset link, and the site\'s name',
	array( false !== strpos( $body, "\nhttps://example.test/wp-login.php\n" ), false !== strpos( $body, 'set a new one here: https://example.test/wp-login.php?action=lostpassword' ), false !== strpos( $body, 'an account on WordPress Credits, so' ) ),
	array( true, true, true ) );

echo "\n--- The existing registration ---\n";

$client = process_world();
$one    = waiting_reg();
$two    = waiting_reg( array( 'email' => 'ADA@example.test', 'name' => 'Ada Again' ) );

// Core makes a private post's slug from its title, so a stored registration's slug holds the name.
$GLOBALS['posts'][ $two ]->post_name = 'ada-again';

ck( 'the first registration is written', WPCPM_Student_Registration_Process::process( $one, $client, $T ), 'written' );

$before = count( $GLOBALS['sent'] );
$result = WPCPM_Student_Registration_Process::process( $two, $client, $T );

ck( 'a second one for the address is already: it points at the first, keeps no answers and no name, sends the already email and asks Airtable nothing',
	array(
		$result,
		reg_state( $two ),
		(int) get_post_meta( $two, WPCPM_Student_Registration::META_FIRST, true ),
		isset( $GLOBALS['pmeta'][ $two ][ WPCPM_Student_Registration::META_FIELDS ] ),
		WPCPM_Student_Registration::registration( $two )->post_title,
		count( $GLOBALS['sent'] ) - $before,
		mail_log(),
		reg_outcome( $two )['mail'],
	),
	array( 'already', 'already', $one, false, 'Registration with no name', 0, array( 'student-registration-received to ada@example.test', 'student-registration-already to ADA@example.test' ), 'sent' ) );
ck( 'and its slug no longer holds the name either: the title and an empty slug are handed over together, and core makes the slug again from the title',
	array( WPCPM_Student_Registration::registration( $two )->post_name, $GLOBALS['updated_posts'] ),
	array( 'registration-with-no-name', array( array( 'ID' => $two, 'post_title' => 'Registration with no name', 'post_name' => '' ) ) ) );

$client = process_world();
$one    = waiting_reg();
$two    = waiting_reg( array( 'name' => 'Ada Again' ) );

WPCPM_Student_Registration_Process::process( $one, $client, $T );

$GLOBALS['mail']         = array();
$GLOBALS['sent']         = array();
$GLOBALS['update_fails'] = true;
$result                  = WPCPM_Student_Registration_Process::process( $two, $client, $T );

ck( 'WordPress refusing to take the name off: not filed as already, a failed try that says why, the answers and the name kept, no email, no request',
	array( $result, reg_state( $two ), reg_outcome( $two )['tries'], reg_outcome( $two )['error'], WPCPM_Student_Registration::name_of( WPCPM_Student_Registration::registration( $two ) ), WPCPM_Student_Registration::registration( $two )->post_title, get_post_meta( $two, WPCPM_Student_Registration::META_FIRST, true ), $GLOBALS['mail'], $GLOBALS['sent'] ),
	array( 'waiting', 'waiting', 1, 'WordPress did not take the name off the registration, so it is not filed as registered already yet.', 'Ada Again', 'Ada Again', '', array(), array() ) );

$GLOBALS['update_fails'] = false;

ck( 'and the next try files it, with the already email',
	array( WPCPM_Student_Registration_Process::process( $two, $client, $T + 3600 ), WPCPM_Student_Registration::registration( $two )->post_title, (int) get_post_meta( $two, WPCPM_Student_Registration::META_FIRST, true ), mail_log() ),
	array( 'already', 'Registration with no name', $one, array( 'student-registration-already to ada@example.test' ) ) );

echo "\n--- The Students row that holds the address ---\n";

$client = process_world();
airtable_holds( array( 'recEXISTINGROW001' ) );

$id     = waiting_reg();
$GLOBALS['posts'][ $id ]->post_name = 'ada-example';
$result = WPCPM_Student_Registration_Process::process( $id, $client, $T );

ck( 'a row that has the address is already, with its record, the already email and no POST',
	array( $result, reg_state( $id ), reg_outcome( $id )['records'], reg_outcome( $id )['record'], mail_log(), requests( 'POST' ) ),
	array( 'already', 'already', array( 'recEXISTINGROW001' ), '', array( 'student-registration-already to ada@example.test' ), 0 ) );
ck( 'its outcome names no Students Reports find', reg_outcome( $id )['found_on'] ?? null, '' );
ck( 'and it keeps the answers, the name, the title and the slug: only an entry under an earlier registration of the site\'s own is cut short',
	array( WPCPM_Student_Registration::fields_of( WPCPM_Student_Registration::registration( $id ) ), WPCPM_Student_Registration::registration( $id )->post_title, WPCPM_Student_Registration::registration( $id )->post_name, $GLOBALS['updated_posts'], get_post_meta( $id, WPCPM_Student_Registration::META_FIRST, true ) ),
	array( stored_answers(), 'Ada Example', 'ada-example', array(), '' ) );

echo "\n--- The Students Reports row that holds the address ---\n";

$client                             = process_world();
$GLOBALS['airtable']['find_report'] = api_answer( 200, array( 'records' => array( array( 'id' => 'recREPORTROW00001', 'fields' => array() ) ) ) );

$id     = waiting_reg();
$GLOBALS['posts'][ $id ]->post_name = 'ada-example';
$result = WPCPM_Student_Registration_Process::process( $id, $client, $T );

ck( 'a report row that has the address is already, the already email, and no Students row created',
	array( $result, reg_state( $id ), reg_outcome( $id )['record'], mail_log(), requests( 'POST' ) ),
	array( 'already', 'already', '', array( 'student-registration-already to ada@example.test' ), 0 ) );
ck( 'and its outcome says the address was found on the Students Reports side, with no rows kept',
	array( reg_outcome( $id )['found_on'] ?? null, reg_outcome( $id )['records'] ), array( 'reports', array() ) );
ck( 'and it keeps the answers, the name, the title and the slug, as a Students hit does',
	array( WPCPM_Student_Registration::fields_of( WPCPM_Student_Registration::registration( $id ) ), WPCPM_Student_Registration::registration( $id )->post_title, WPCPM_Student_Registration::registration( $id )->post_name, $GLOBALS['updated_posts'], get_post_meta( $id, WPCPM_Student_Registration::META_FIRST, true ) ),
	array( stored_answers(), 'Ada Example', 'ada-example', array(), '' ) );

$client = process_world();
airtable_holds( array( 'recEXISTINGROW001' ) );
$id = waiting_reg();
WPCPM_Student_Registration_Process::process( $id, $client, $T );

ck( 'a Students hit needs no read of the Students Reports table',
	count( array_filter( $GLOBALS['sent'], static function ( $r ) { return false !== strpos( $r['url'], '/tblREPORTS0000001' ); } ) ), 0 );

$client = process_world();
airtable_down( array( 'find_report' ) );
$id     = waiting_reg();
$result = WPCPM_Student_Registration_Process::process( $id, $client, $T );

ck( 'down at the Students Reports search: waiting, one try, the error and the time kept, no email, no create',
	array( $result, reg_state( $id ), reg_outcome( $id )['tries'], reg_outcome( $id )['error'], reg_outcome( $id )['tried_at'], $GLOBALS['mail'], requests( 'POST' ), reg_outcome( $id )['create_sent'] ),
	array( 'waiting', 'waiting', 1, 'cURL error 28: Operation timed out', $T, array(), 0, 0 ) );

echo "\n--- The new row ---\n";

$client = process_world();
$users  = $GLOBALS['users'];
$id     = waiting_reg();
$result = WPCPM_Student_Registration_Process::process( $id, $client, $T );
$posted = null;

foreach ( $GLOBALS['sent'] as $request ) {
	if ( isset( $request['args']['method'] ) && 'POST' === $request['args']['method'] ) {
		$posted = json_decode( (string) $request['args']['body'], true );
	}
}

$expected = WPCPM_Student_Airtable_Row::cells_for( answers(), students_table_spec(), links() );

$report_reads = array_values( array_filter( $GLOBALS['sent'], static function ( $r ) { return false !== strpos( $r['url'], '/tblREPORTS0000001' ); } ) );

parse_str( (string) parse_url( isset( $report_reads[0] ) ? $report_reads[0]['url'] : '', PHP_URL_QUERY ), $query );

ck( 'with one more read before it: one GET of the Students Reports table for the address, its address column alone',
	array( count( $report_reads ), $report_reads[0]['args']['method'] ?? null, $query['filterByFormula'] ?? null, $query['fields'] ?? null ),
	array( 1, 'GET', "TRIM(LOWER({Email})) = 'ada@example.test'", array( 'Email' ) ) );
ck( 'a new address is written: one POST of one record whose fields are the row\'s cells for the same answers',
	array( $result, reg_state( $id ), requests( 'POST' ), $posted, reg_outcome( $id )['record'] ),
	array( 'written', 'written', 1, array( 'records' => array( array( 'fields' => $expected['cells'] ) ) ), 'recSTUDENTROW0001' ) );
ck( 'with the Students row\'s cells for the answers and the privacy tick, and nothing left out', array( $posted['records'][0]['fields']['Privacy Policy Compliance'], reg_outcome( $id )['left_out'], reg_outcome( $id )['create_sent'] ), array( true, array(), 0 ) );
ck( 'and one email, the received one, to the address, naming the institution and the student',
	array( mail_log(), false !== strpos( $GLOBALS['mail'][0]['body'], 'for Example University' ), 0 === strpos( $GLOBALS['mail'][0]['body'], 'Hi Ada Example,' ), reg_outcome( $id )['mail'] ),
	array( array( 'student-registration-received to ada@example.test' ), true, true, 'sent' ) );
ck( 'and nothing else: no PATCH, no DELETE, no invitation, no email to anybody else, no account made',
	array( requests( 'PATCH' ), requests( 'DELETE' ), count( array_filter( array_column( $GLOBALS['mail'], 'context' ), static function ( $c ) { return 0 === strpos( $c, 'invite-' ); } ) ), $GLOBALS['users'] === $users ),
	array( 0, 0, 0, true ) );
// Review Focus 5: the hourly retry writes the name the student saw, not today's label of the status.
$client = process_world();
$id     = waiting_reg( array( 'track' => 'In Sensei', 'track_name' => 'Developer Track' ) );

$GLOBALS['filtered']['wpcpm_program_labels'] = static function () {
	return array( 'In Sensei' => 'Developer Track (2027)' );
};

$run    = WPCPM_Student_Registration_Process::run_hourly( $T, $client );
$posted = null;

foreach ( $GLOBALS['sent'] as $request ) {
	if ( isset( $request['args']['method'] ) && 'POST' === $request['args']['method'] ) {
		$posted = json_decode( (string) $request['args']['body'], true );
	}
}

unset( $GLOBALS['filtered']['wpcpm_program_labels'] );

ck( 'a registration stored with Developer Track, written by the hourly retry after the labels renamed that status, still writes Developer Track',
	array( reg_state( $id ), $posted['records'][0]['fields']['Requested track'] ?? null ),
	array( 'written', 'Developer Track' ) );

ck( 'a written registration is not taken again', array( WPCPM_Student_Registration_Process::process( $id, $client, $T ), count( $GLOBALS['mail'] ), requests( 'POST' ) ), array( 'skipped', 1, 1 ) );
ck( 'nor is a post that is no registration', WPCPM_Student_Registration_Process::process( reg_plain_post(), $client, $T ), 'skipped' );

$left = process_world();
$id   = waiting_reg( array( 'languages' => array( 'Polish', 'Klingon' ) ) );

WPCPM_Student_Registration_Process::process( $id, $left, $T );

ck( 'a language the base lacks is left out and kept on the registration, the rest written', reg_outcome( $id )['left_out'], array( 'Languages' => array( 'why' => 'unmatched', 'values' => array( 'Klingon' ) ) ) );

echo "\n--- Airtable unreachable or refusing ---\n";

$client = process_world();
airtable_down( array( 'find' ) );
$id     = waiting_reg();
$result = WPCPM_Student_Registration_Process::process( $id, $client, $T );

ck( 'down at the search: waiting, one try, the error and the time kept, no email, no create',
	array( $result, reg_state( $id ), reg_outcome( $id )['tries'], reg_outcome( $id )['error'], reg_outcome( $id )['tried_at'], $GLOBALS['mail'], requests( 'POST' ), reg_outcome( $id )['create_sent'] ),
	array( 'waiting', 'waiting', 1, 'cURL error 28: Operation timed out', $T, array(), 0, 0 ) );

$result = WPCPM_Student_Registration_Process::process( $id, $client, $T + 3600 );

ck( 'and an hour on, still down: a second try', array( $result, reg_outcome( $id )['tries'] ), array( 'waiting', 2 ) );

$client = process_world();
airtable_down( array( 'create' ) );
$id     = waiting_reg();
$result = WPCPM_Student_Registration_Process::process( $id, $client, $T );

ck( 'down at the create: waiting, and the create stays marked as sent, since the row may have been made',
	array( $result, reg_state( $id ), reg_outcome( $id )['create_sent'], $GLOBALS['mail'] ),
	array( 'waiting', 'waiting', $T, array() ) );

$client = process_world();
airtable_refuses( 422 );
$id     = waiting_reg();
$result = WPCPM_Student_Registration_Process::process( $id, $client, $T );

ck( 'a 422 at the create: waiting, and the mark cleared, since Airtable said nothing was made',
	array( $result, reg_state( $id ), reg_outcome( $id )['create_sent'], false !== strpos( reg_outcome( $id )['error'], 'HTTP 422' ), $GLOBALS['mail'] ),
	array( 'waiting', 'waiting', 0, true, array() ) );

$client = process_world();
airtable_down( array( 'schema' ) );
$id     = waiting_reg();

ck( 'the schema unreachable is a failed try too, and nothing is created', array( WPCPM_Student_Registration_Process::process( $id, $client, $T ), requests( 'POST' ) ), array( 'waiting', 0 ) );

$client                            = process_world();
$GLOBALS['settings']['api_token'] = '';
$id                                = waiting_reg();

ck( 'with Airtable not connected: a failed try that says so, and no request',
	array( WPCPM_Student_Registration_Process::process( $id, $client, $T ), reg_outcome( $id )['error'], $GLOBALS['sent'] ),
	array( 'waiting', 'Airtable is not connected.', array() ) );

echo "\n--- The 72 hours ---\n";

$client = process_world();
airtable_down();
$young  = waiting_reg( array( 'email' => 'young@example.test' ), 71 * HOUR_IN_SECONDS );
$old    = waiting_reg( array( 'email' => 'old@example.test' ), 73 * HOUR_IN_SECONDS );

ck( 'queued 71 hours ago and down: still waiting; 73 hours ago: failed',
	array( WPCPM_Student_Registration_Process::process( $young, $client, $T ), reg_state( $young ), WPCPM_Student_Registration_Process::process( $old, $client, $T ), reg_state( $old ) ),
	array( 'waiting', 'waiting', 'failed', 'failed' ) );
ck( 'and a failed registration that fails again stays failed, with another try counted',
	array( WPCPM_Student_Registration_Process::process( $old, $client, $T + 100 ), reg_state( $old ), reg_outcome( $old )['tries'] ),
	array( 'failed', 'failed', 2 ) );

$client = process_world();
$stuck  = waiting_reg( array(), 80 * HOUR_IN_SECONDS );

WPCPM_Student_Registration::set_state( $stuck, 'failed', array( 'error' => 'gave up' ) );

ck( 'a failed registration found in time: written, with the received email',
	array( WPCPM_Student_Registration_Process::process( $stuck, $client, $T ), reg_state( $stuck ), mail_log() ),
	array( 'written', 'written', array( 'student-registration-received to ada@example.test' ) ) );

echo "\n--- Review Focus 1: a create whose answer was lost ---\n";

$client = process_world();
airtable_down( array( 'create' ) );
$id     = waiting_reg( array( 'languages' => array( 'Polish', 'Klingon' ) ) );

WPCPM_Student_Registration_Process::process( $id, $client, $T );

$klingon = array( 'Languages' => array( 'why' => 'unmatched', 'values' => array( 'Klingon' ) ) );

ck( 'a create whose answer was lost keeps, beside its mark, what the row it sent left out',
	array( reg_outcome( $id )['create_sent'], reg_outcome( $id )['left_out'] ),
	array( $T, $klingon ) );

airtable_holds( array( 'recSTUDENTROW0001' ) );

$result = WPCPM_Student_Registration_Process::process( $id, $client, $T + 3600 );

ck( 'the next try finds exactly one row: written with that row, the received email once, one POST in all',
	array( $result, reg_state( $id ), reg_outcome( $id )['record'], reg_outcome( $id )['create_sent'], mail_log(), requests( 'POST' ) ),
	array( 'written', 'written', 'recSTUDENTROW0001', 0, array( 'student-registration-received to ada@example.test' ), 1 ) );
ck( 'and the recovered registration says what the row it was built with left out',
	array( reg_outcome( $id )['left_out'], WPCPM_Student_Airtable_Row::left_out_sentence( reg_outcome( $id )['left_out'] ) ),
	array( $klingon, 'Languages: not in the base: Klingon.' ) );

$client = process_world();
airtable_refuses( 422 );
$id     = waiting_reg( array( 'languages' => array( 'Polish', 'Klingon' ) ) );

WPCPM_Student_Registration_Process::process( $id, $client, $T );

ck( 'a create Airtable refused with a status made no row, so nothing is said to be left out of one',
	array( reg_outcome( $id )['create_sent'], reg_outcome( $id )['left_out'] ),
	array( 0, array() ) );

$client = process_world();
airtable_down( array( 'create' ) );
$id     = waiting_reg();

WPCPM_Student_Registration_Process::process( $id, $client, $T );

airtable_holds( array( 'recSTUDENTROW0001', 'recSTUDENTROW0002' ) );

ck( 'but with two rows it is already, and nothing is written again',
	array( WPCPM_Student_Registration_Process::process( $id, $client, $T + 3600 ), reg_outcome( $id )['records'], requests( 'POST' ) ),
	array( 'already', array( 'recSTUDENTROW0001', 'recSTUDENTROW0002' ), 1 ) );

$client = process_world();
$id     = waiting_reg();

airtable_holds( array( 'recSTUDENTROW0001' ) );

ck( 'and a row with no mark that the site sent a create is somebody else\'s: already',
	array( WPCPM_Student_Registration_Process::process( $id, $client, $T ), requests( 'POST' ) ),
	array( 'already', 0 ) );

echo "\n--- Review Focus 2: one at a time under the address's lock ---\n";

$client = process_world();
$id     = waiting_reg();

$GLOBALS['opts'][ WPCPM_Student_Registration::lock_name( 'ada@example.test' ) ] = (string) ( time() + 300 );

ck( 'the address\'s lock held by another request: busy, still waiting, nothing asked, nothing sent',
	array( WPCPM_Student_Registration_Process::process( $id, $client, $T ), reg_state( $id ), $GLOBALS['sent'], $GLOBALS['mail'] ),
	array( 'busy', 'waiting', array(), array() ) );

unset( $GLOBALS['opts'][ WPCPM_Student_Registration::lock_name( 'ada@example.test' ) ] );

$older = $id;
$newer = waiting_reg( array( 'name' => 'Ada Twice' ), 30 );
$run   = WPCPM_Student_Registration_Process::run_hourly( $T, $client );

ck( 'with the lock gone, two waiting registrations for one address: the older is written and the newer filed already under it, one POST',
	array( reg_state( $older ), reg_state( $newer ), (int) get_post_meta( $newer, WPCPM_Student_Registration::META_FIRST, true ) === $older, requests( 'POST' ), mail_log() ),
	array( 'written', 'already', true, 1, array( 'student-registration-received to ada@example.test', 'student-registration-already to ada@example.test' ) ) );
ck( 'and the lock is let go after each', array_values( array_filter( array_keys( $GLOBALS['opts'] ), static function ( $name ) { return 0 === strpos( (string) $name, WPCPM_Student_Registration::LOCK_PREFIX ); } ) ), array() );
ck( 'and the run says what it did',
	array( $run['tried'], $run['written'], $run['settled'], $run['waiting'], $run['failed'], $run['busy'] ),
	array( 2, 1, 2, 0, 0, false ) );

echo "\n--- The registration is read again under the lock ---\n";

$client            = process_world();
$id                = waiting_reg();
$GLOBALS['events'] = array();

WPCPM_Student_Registration_Process::process( $id, $client, $T );

ck( 'the address\'s lock is taken, then this request\'s copy of the registration is dropped, before anything under the lock is read',
	array_slice( $GLOBALS['events'], 0, 2 ), array( 'lock insert', 'drop post_meta ' . $id ) );

unset( $GLOBALS['events'] );

// Another request settles the registration in the moment between this one's first read and its
// lock: a lock that request left behind is taken over, and the registration, read again under it,
// is written.
$client = process_world();
$raced  = waiting_reg();

$GLOBALS['opts'][ WPCPM_Student_Registration::lock_name( 'ada@example.test' ) ] = '1';
$GLOBALS['wpdb']->before_takeover = static function () use ( $raced ) {
	WPCPM_Student_Registration::set_state( $raced, WPCPM_Student_Registration::STATE_WRITTEN, array( 'record' => 'recSTUDENTROW0009' ) );
};

ck( 'a registration settled between the first read and the lock is skipped: no request, no email, the other request\'s row kept, the lock let go',
	array( WPCPM_Student_Registration_Process::process( $raced, $client, $T ), $GLOBALS['sent'], $GLOBALS['mail'], reg_outcome( $raced )['record'], array_key_exists( WPCPM_Student_Registration::lock_name( 'ada@example.test' ), $GLOBALS['opts'] ) ),
	array( 'skipped', array(), array(), 'recSTUDENTROW0009', false ) );

$GLOBALS['wpdb']->before_takeover = null;

echo "\n--- Review Focus 3: an address compared trimmed and in lower case ---\n";

$client = process_world();
an_account( 78, 'Ada Account', "ada.o'brien+wp@example.test", array( 'wpcpm_student' ) );

$id = waiting_reg( array( 'email' => "  Ada.O'Brien+wp@Example.test " ) );

ck( 'an account with the address in lower case answers a registration typed with capitals and spaces',
	array( WPCPM_Student_Registration_Process::process( $id, $client, $T ), reg_outcome( $id )['user'], $GLOBALS['sent'] ),
	array( 'account', 78, array() ) );

$client = process_world();
$one    = waiting_reg( array( 'email' => "ada.o'brien+wp@example.test" ) );
$two    = waiting_reg( array( 'email' => "ADA.O'BRIEN+WP@EXAMPLE.TEST " ) );

WPCPM_Student_Registration_Process::process( $one, $client, $T );

ck( 'a written registration answers the same address in other capitals too',
	array( WPCPM_Student_Registration_Process::process( $two, $client, $T ), (int) get_post_meta( $two, WPCPM_Student_Registration::META_FIRST, true ) === $one, requests( 'POST' ) ),
	array( 'already', true, 1 ) );

echo "\n--- Review Focus 4: at most forty a run, oldest first ---\n";

$client = process_world();
$ids    = array();

for ( $i = 1; $i <= 45; $i++ ) {
	$ids[] = waiting_reg( array( 'email' => 'student' . $i . '@example.test', 'name' => 'Student ' . $i ), ( 100 - $i ) );
}

$run  = WPCPM_Student_Registration_Process::run_hourly( $T, $client );
$left = array_map( static function ( $post ) { return $post->ID; }, WPCPM_Student_Registration::in_states( array( 'waiting' ), 0, 'ASC' ) );

ck( 'forty-five waiting at forty-five addresses: one run tries forty, and the five newest are left', array( $run['tried'], $run['written'], $left === array_slice( $ids, 40 ) ), array( 40, 40, true ) );

$run = WPCPM_Student_Registration_Process::run_hourly( $T + 3600, $client );

ck( 'the next run tries the five', array( $run['tried'], $run['written'], count( WPCPM_Student_Registration::in_states( array( 'waiting' ) ) ) ), array( 5, 5, 0 ) );

echo "\n--- A registration held for an Administrator ---\n";

$client = process_world();
$held   = waiting_reg( array( 'email' => 'held@example.test', 'name' => 'Held Student' ), 200 );

update_post_meta( $held, WPCPM_Student_Registration::META_SIGNALS, array( WPCPM_Student_Registration_Process::SIGNAL_HELD, WPCPM_Student_Registration_Process::SIGNAL_SITE_CEILING ) );

$ids = array();

for ( $i = 1; $i <= 41; $i++ ) {
	$ids[] = waiting_reg( array( 'email' => 'student' . $i . '@example.test', 'name' => 'Student ' . $i ), ( 100 - $i ) );
}

$run  = WPCPM_Student_Registration_Process::run_hourly( $T, $client );
$left = array_map( static function ( $post ) { return $post->ID; }, WPCPM_Student_Registration::in_states( array( 'waiting' ), 0, 'ASC' ) );

ck( 'a held registration, the oldest waiting, is passed over by the hourly run and not counted toward its forty: forty others are tried, and the held one and the newest are left',
	array( $run['tried'], $run['written'], $left === array( $held, $ids[40] ), reg_state( $held ), reg_signals( $held ), reg_outcome( $held )['tries'] ),
	array( 40, 40, true, 'waiting', array( 'held', 'site-ceiling' ), 0 ) );
ck( 'and no request named its address, and nobody was mailed there',
	array( count( array_filter( $GLOBALS['sent'], static function ( $request ) { return false !== strpos( urldecode( $request['url'] ), 'held@example.test' ); } ) ), in_array( 'student-registration-received to held@example.test', mail_log(), true ) ),
	array( 0, false ) );

$run = WPCPM_Student_Registration_Process::run_hourly( $T + 3600, $client );

ck( 'the next run tries the one left and passes over the held one again', array( $run['tried'], $run['written'], reg_state( $held ) ), array( 1, 1, 'waiting' ) );

echo "\n--- The hourly run again ---\n";

$client = process_world();
$id     = waiting_reg();

an_account( 79, 'Ada Later', 'ada@example.test', array( 'wpcpm_student' ) );

$run = WPCPM_Student_Registration_Process::run_hourly( $T, $client );

ck( 'an account made since the registration waited: account, no POST',
	array( reg_state( $id ), requests( 'POST' ), $run['settled'], $run['written'] ),
	array( 'account', 0, 1, 0 ) );

$client = process_world();
$id     = waiting_reg();

$GLOBALS['opts'][ WPCPM_Student_Registration_Process::RUN_LOCK ] = (string) ( time() + 900 );

$run = WPCPM_Student_Registration_Process::run_hourly( $T, $client );

ck( 'the run lock held: busy, nothing tried, nothing asked, the registration still waiting',
	array( $run['busy'], $run['tried'], $GLOBALS['sent'], reg_state( $id ) ),
	array( true, 0, array(), 'waiting' ) );

unset( $GLOBALS['opts'][ WPCPM_Student_Registration_Process::RUN_LOCK ] );

$client = process_world();
delete_option( WPCPM_Student_Airtable_Row::LANGUAGES_OPTION );

$reads = static function () {
	return count( array_filter( $GLOBALS['sent'], static function ( $request ) {
		return false !== strpos( $request['url'], '/tblLANGUAGES00001' );
	} ) );
};

WPCPM_Student_Registration_Process::run_hourly( $T, $client );
$after_first = $reads();
WPCPM_Student_Registration_Process::run_hourly( $T + 3600, $client );

ck( 'the languages are read when absent and not again within the day', array( $after_first, $reads(), array_keys( WPCPM_Student_Airtable_Row::languages() ) ), array( 1, 1, array( 'recLANGENGLISH001', 'recLANGPOLISH0001', 'recLANGSPANISH001' ) ) );

$client = process_world();
delete_option( WPCPM_Student_Airtable_Row::LANGUAGES_OPTION );
$GLOBALS['airtable']['languages'] = new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' );
$id = waiting_reg();

$run = WPCPM_Student_Registration_Process::run_hourly( $T, $client );

ck( 'a failed read of the languages is recorded and the run goes on', array( $run['languages_error'], $run['tried'] ), array( 'cURL error 28: Operation timed out', 1 ) );

$client = process_world();
$aged   = waiting_reg( array( 'email' => 'aged@example.test' ) );

WPCPM_Student_Registration::set_state( $aged, 'written' );
update_post_meta( $aged, WPCPM_Student_Registration::META_SETTLED, $T - 400 * DAY_IN_SECONDS );

WPCPM_Student_Registration_Process::run_hourly( $T, $client );

ck( 'purge() runs at the end: a registration settled over a year ago is gone', null === get_post( $aged ), true );

echo "\n--- The mail ceiling and a failed hand-off ---\n";

$client = process_world();

for ( $i = 0; $i < WPCPM_Form_Guard::MAIL_PER_DAY; $i++ ) {
	WPCPM_Form_Guard::claim_mail( WPCPM_Student_Registration_Process::MAIL_KEY, WPCPM_Form_Guard::MAIL_PER_DAY );
}

$id     = waiting_reg();
$result = WPCPM_Student_Registration_Process::process( $id, $client, $T );

ck( 'the day\'s mail spent: written all the same, no email, the outcome says ceiling and the registration carries the signal',
	array( $result, reg_state( $id ), $GLOBALS['mail'], reg_outcome( $id )['mail'], reg_signals( $id ) ),
	array( 'written', 'written', array(), 'ceiling', array( 'mail-ceiling' ) ) );

$client = process_world();

for ( $i = 0; $i < WPCPM_Form_Guard::MAIL_PER_RECIPIENT; $i++ ) {
	WPCPM_Ceiling::claim( WPCPM_Form_Guard::recipient_key( 'often@example.edu' ), WPCPM_Form_Guard::MAIL_PER_RECIPIENT, DAY_IN_SECONDS );
}

$id     = waiting_reg( array( 'email' => 'often@example.edu' ) );
$result = WPCPM_Student_Registration_Process::process( $id, $client, $T );

ck( 'the fourth acknowledgement to one address in a day is not sent, and the registration is marked as for the form\'s spent day',
	array( $result, reg_state( $id ), $GLOBALS['mail'], reg_outcome( $id )['mail'], reg_signals( $id ), WPCPM_Ceiling::count( WPCPM_Student_Registration_Process::MAIL_KEY, DAY_IN_SECONDS ) ),
	array( 'written', 'written', array(), 'ceiling', array( 'mail-ceiling' ), 0 ) );

$client                = process_world();
$GLOBALS['mail_fails'] = true;
$id                    = waiting_reg( array( 'email' => 'other@example.test' ) );
$result                = WPCPM_Student_Registration_Process::process( $id, $client, $T );

ck( 'a hand-off the mail layer refuses: written all the same, the outcome says failed and the registration carries the signal',
	array( $result, reg_state( $id ), reg_outcome( $id )['mail'], reg_signals( $id ) ),
	array( 'written', 'written', 'failed', array( 'mail-failed' ) ) );

$GLOBALS['mail_fails'] = false;

ck( 'and it is not sent again', array( WPCPM_Student_Registration_Process::process( $id, $client, $T + 3600 ), $GLOBALS['mail'] ), array( 'skipped', array() ) );

echo "\n--- The reply address ---\n";

$client = process_world();
$id     = waiting_reg();

WPCPM_Student_Registration_Process::process( $id, $client, $T );

ck( 'each email carries the program\'s Reply-To', $GLOBALS['mail'][0]['headers'], array( 'Reply-To: programs@example.test' ) );

$client = process_world();
$GLOBALS['settings']['mail_contact'] = '';
$id = waiting_reg();

WPCPM_Student_Registration_Process::process( $id, $client, $T );

ck( 'and with no contact address set, none', $GLOBALS['mail'][0]['headers'], array() );

echo "\n--- The three emails, word for word ---\n";

$all = WPCPM_Mail_Templates::all();

ck( 'the registry holds the three, and the confirmation of an address after them, after the Mentor applications\' and before the Enrollments\' five (with no live track, no welcome), the Student interests\' two (1.123.64) and the Quiet students\'', array_slice( array_keys( $all ), -15, 4 ), array( 'student-registration-received', 'student-registration-account', 'student-registration-already', 'student-registration-confirm' ) );
ck( 'the subjects are the design\'s',
	array( $all['student-registration-received']['subject'], $all['student-registration-account']['subject'], $all['student-registration-already']['subject'] ),
	array( 'Registration received - WordPress Credits Program', 'You already have an account - WordPress Credits Program', 'You are already registered - WordPress Credits Program' ) );
ck( 'the received email\'s body is the design\'s, with "An Administrator" where the design wrote "A program manager" (the owner, 4 December 2026)', $all['student-registration-received']['body'], implode( "\n\n", array(
	'Hi {student_name},',
	'Thank you for registering for the WordPress Credits Program. We have received your registration for {institution_name}.',
	'An Administrator will be in touch by email with the next steps, including your mentor and your course.',
	'If you have any questions in the meantime, reply to this email.',
) ) );
ck( 'the account email\'s body is the design\'s, with "an Administrator" where the design wrote "a program manager"', $all['student-registration-account']['body'], implode( "\n\n", array(
	'Hi,',
	'Someone, probably you, just registered for the WordPress Credits Program with this address. You already have an account on {site_name}, so there is nothing more to fill in: sign in here.',
	'{login_link}',
	'If you do not remember your password, set a new one here: {lost_password_link}',
	'If you would like to join another course, reply to this email and an Administrator will help.',
	'If this was not you, you can ignore this email.',
) ) );
ck( 'the already email\'s body is the design\'s, with "An Administrator" where the design wrote "A program manager"', $all['student-registration-already']['body'], implode( "\n\n", array(
	'Hi,',
	'Someone, probably you, just registered for the WordPress Credits Program with this address. We already have your registration, so there is nothing more to fill in. An Administrator will be in touch by email with the next steps.',
	'If you have any questions, reply to this email. If this was not you, you can ignore this email.',
) ) );
ck( 'each is in the Student registrations area, for an applicant',
	array_map( static function ( $id ) use ( $all ) { return $all[ $id ]['module'] . ' / ' . $all[ $id ]['audience']; }, array( 'student-registration-received', 'student-registration-account', 'student-registration-already' ) ),
	array( 'student-registrations / applicant', 'student-registrations / applicant', 'student-registrations / applicant' ) );
ck( 'the student\'s name goes in a body alone, and the sign-in and password links are required in the account email',
	array(
		$all['student-registration-received']['placeholders']['student_name']['body_only'],
		$all['student-registration-account']['placeholders']['login_link']['required'],
		$all['student-registration-account']['placeholders']['lost_password_link']['required'],
		array_keys( $all['student-registration-received']['placeholders'] ),
		array_keys( $all['student-registration-account']['placeholders'] ),
		array_keys( $all['student-registration-already']['placeholders'] ),
	),
	array( true, true, true, array( 'student_name', 'institution_name' ), array( 'site_name', 'login_link', 'lost_password_link' ), array() ) );
ck( 'and the triggers say when each is sent',
	array( $all['student-registration-received']['trigger'], $all['student-registration-account']['trigger'], $all['student-registration-already']['trigger'] ),
	array(
		'When a student registers through the form on the site and the registration is written to Airtable: to the address the registration gives.',
		'When somebody registers through the student registration form with the address of an account on this site: to that address.',
		'When somebody registers through the student registration form with an address already registered: to that address.',
	) );

echo "\n=== The form ===\n";

require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-start-pages.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-registration-form.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-program.php';

/** The institution records' store, stood in: record ID to answers (`$GLOBALS['records']`). */
class WPCPM_Institution_Record {
	public static function answers_for( array $ids ) {
		$GLOBALS['record_reads'][] = $ids;

		return array_intersect_key( isset( $GLOBALS['records'] ) ? $GLOBALS['records'] : array(), array_flip( $ids ) );
	}

	public static function get( $record_id ) {
		return isset( $GLOBALS['records'][ $record_id ] ) ? $GLOBALS['records'][ $record_id ] : array();
	}
}

require_once WPCPM_PLUGIN_DIR . 'includes/tracks/class-wpcpm-track-choice.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-tracks.php';
// The tracks a new student can join are the plugin's own list, the one Enroll students offers a school.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-module.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sync-module.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/trait-wpcpm-accounts-screen.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions.php';

/** The institutions the site holds, in the stages the form's setting names and out of them. */
function form_institutions() {
	return array(
		'recINSTITUTION001' => array( 'record_id' => 'recINSTITUTION001', 'name' => 'Example University ', 'stage' => 'Confirmed' ),
		'recINSTITUTION002' => array( 'record_id' => 'recINSTITUTION002', 'name' => 'Sample College', 'stage' => 'Confirmed' ),
		'recINSTITUTION003' => array( 'record_id' => 'recINSTITUTION003', 'name' => 'Agreement Institute', 'stage' => 'Agreement Sent' ),
		'recINSTITUTION004' => array( 'record_id' => 'recINSTITUTION004', 'name' => 'Pipeline Institute', 'stage' => 'Pipeline' ),
		'recINSTITUTION005' => array( 'record_id' => 'recINSTITUTION005', 'name' => 'TEST - Example institution', 'stage' => 'Confirmed' ),
		'recINSTITUTION006' => array( 'record_id' => 'recINSTITUTION006', 'name' => 'test college', 'stage' => 'Confirmed' ),
		'recINSTITUTION007' => array( 'record_id' => 'recINSTITUTION007', 'name' => 'Testing Academy', 'stage' => 'Confirmed' ),
	);
}

/** A site where the form is drawn: registrations on, Airtable answering, the page, the languages and the institutions. */
function form_world() {
	process_world();

	$GLOBALS['uid']        = 0;
	$GLOBALS['manage']     = array();
	$GLOBALS['slugs']      = array();
	$GLOBALS['enqueued']   = array();
	$GLOBALS['registered'] = array();
	$GLOBALS['nocache']    = 0;
	$GLOBALS['next_id']    = 500;
	$GLOBALS['finished']   = array();

	unset( $GLOBALS['on_page'], $GLOBALS['hooks']['shutdown'] );

	// A server that finishes the answer early, as PHP-FPM's `fastcgi_finish_request()` does: the
	// moment it would let the connection go is kept, with what had happened by then.
	ignore_user_abort( false );
	WPCPM_Student_Registration_Form::for_tests( 'form_finish_answer' );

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
	$GLOBALS['slugs'][42] = 'student-registration';
	$GLOBALS['opts'][ WPCPM_Student_Registration_Form::OPT_PAGE ] = 42;

	update_option( WPCPM_Institutions_Index::OPT_NAME, array( 'v' => WPCPM_Institutions_Index::VERSION, 'read' => 1700000000, 'rows' => form_institutions() ) );
}

/** The stand-in for `fastcgi_finish_request()`: what had happened when the answer went out. */
function form_finish_answer() {
	$regs = form_regs();

	$GLOBALS['finished'][] = array(
		'abort ignored' => 1 === (int) ignore_user_abort(),
		'requests'      => count( $GLOBALS['sent'] ),
		'mail'          => count( $GLOBALS['mail'] ),
		'states'        => array_map( 'WPCPM_Student_Registration::state_of', $regs ),
	);

	return true;
}

/**
 * The end of the request after the redirect: what the submit hung on `shutdown`, run once, as core runs
 * it when the request exits. Answers how many callbacks there were.
 *
 * @return int
 */
function form_answered() {
	$callbacks = isset( $GLOBALS['hooks']['shutdown'] ) ? $GLOBALS['hooks']['shutdown'] : array();

	unset( $GLOBALS['hooks']['shutdown'] );

	foreach ( $callbacks as $callback ) {
		call_user_func( $callback );
	}

	return count( $callbacks );
}

/** A dwell token of a given age, signed the way the guard signs one for this form. */
function form_token( $age = 30 ) {
	$issued = time() - (int) $age;
	$random = wp_generate_password( 12, false, false );

	return $issued . '.' . $random . '.' . substr( wp_hash( WPCPM_Student_Registration_Form::DWELL_SCOPE . '|' . $issued . '|' . $random . '|' . wp_create_nonce( WPCPM_Student_Registration_Form::ACTION_SUBMIT ) ), 0, 32 );
}

/** The answers a good registration carries, as the form posts them; null takes one out. */
function form_posted( array $more = array() ) {
	$values = array_merge(
		array(
			'name'        => 'Ada Example',
			'email'       => 'ada@example.test',
			'institution' => 'recINSTITUTION001',
			'study'       => 'Technology & Engineering',
			'tutor'       => 'Tutor Example',
			'tutor_email' => 'tutor@example.test',
			'start'       => '2026-12-01',
			'end'         => '2027-03-31',
			'hours'       => '150,55',
			'languages'   => array( 'Polish', 'English' ),
			'preferred'   => 'English',
			'access'      => 'Large text.',
			'english'     => '1',
			'consent'     => '1',
		),
		$more
	);

	return array_filter( $values, static function ( $value ) {
		return null !== $value;
	} );
}

/** Read a redirect the way the page behind it would. */
function form_landed( $url ) {
	$stash = array();

	if ( preg_match( '/[?&]' . WPCPM_Student_Registration_Form::QUERY_STASH . '=([^&]+)/', $url, $id ) ) {
		$stash = (array) get_transient( WPCPM_Student_Registration_Form::TRANSIENT_PREFIX . $id[1] );
	} elseif ( preg_match( '/[?&]' . WPCPM_Student_Registration_Form::QUERY_OUTCOME . '=([^&]+)/', $url, $said ) ) {
		$stash = array( 'outcome' => $said[1] );
	}

	return array(
		'outcome' => isset( $stash['outcome'] ) ? $stash['outcome'] : '',
		'stash'   => $stash,
		'url'     => $url,
	);
}

/**
 * Post the form once and answer with where it landed and what the stash holds.
 *
 * @param array $answers What to post.
 * @param array $extra   `token`, `honeypot`, `nonce`, `ip`.
 * @return array `outcome`, `stash`, `url`.
 */
function form_submit( array $answers, array $extra = array() ) {
	$_POST = array(
		'action'                                         => WPCPM_Student_Registration_Form::ACTION_SUBMIT,
		'_wpnonce'                                       => array_key_exists( 'nonce', $extra ) ? $extra['nonce'] : wp_create_nonce( WPCPM_Student_Registration_Form::ACTION_SUBMIT ),
		WPCPM_Student_Registration_Form::FIELD_ANSWERS   => wp_slash( $answers ),
		WPCPM_Student_Registration_Form::TOKEN_FIELD     => array_key_exists( 'token', $extra ) ? $extra['token'] : form_token(),
		WPCPM_Student_Registration_Form::HONEYPOT        => isset( $extra['honeypot'] ) ? $extra['honeypot'] : '',
	);

	if ( isset( $extra['ip'] ) ) {
		$_SERVER['REMOTE_ADDR'] = $extra['ip'];
	}

	$out = run( array( 'WPCPM_Student_Registration_Form', 'handle_submit' ) );

	return form_landed( str_replace( 'redirect: ', '', $out['stop'] ) );
}

/** The page as the request a redirect led to would draw it. */
function form_redraw( array $landed ) {
	$_GET = array();

	if ( preg_match( '/[?&]' . WPCPM_Student_Registration_Form::QUERY_STASH . '=([^&]+)/', $landed['url'], $id ) ) {
		$_GET[ WPCPM_Student_Registration_Form::QUERY_STASH ] = $id[1];
	} elseif ( preg_match( '/[?&]' . WPCPM_Student_Registration_Form::QUERY_OUTCOME . '=([^&]+)/', $landed['url'], $said ) ) {
		$_GET[ WPCPM_Student_Registration_Form::QUERY_OUTCOME ] = $said[1];
	}

	return WPCPM_Student_Registration_Form::render();
}

/** Every registration, oldest first. */
function form_regs() {
	return WPCPM_Student_Registration::in_states( WPCPM_Student_Registration::states(), 0, 'ASC' );
}

/** The one registration this check made, or null. */
function form_only() {
	$regs = form_regs();

	return 1 === count( $regs ) ? $regs[0] : null;
}

/** The state and the signals of the one registration, or null for none. */
function form_only_state() {
	$reg = form_only();

	return $reg ? array( WPCPM_Student_Registration::state_of( $reg ), WPCPM_Student_Registration::signals_of( $reg ) ) : null;
}

/** One method of a class's source, up to the end of its body. */
function form_method_body( $src, $name ) {
	$body = substr( $src, (int) strpos( $src, 'function ' . $name . '(' ) );

	return substr( $body, 0, (int) strpos( $body, "\n\t}\n" ) );
}

/** The sentence drawn under one question, as the page prints it, or null for none. */
function form_problem_drawn( $page, $key ) {
	return 1 === preg_match( '#id="wpcpm-student-registration-' . $key . '-problem">(.*?)</span>#', $page, $found ) ? $found[1] : null;
}

echo "\n--- The hooks, the constants and the page's pieces ---\n";

form_world();
$GLOBALS['hooks'] = array();
WPCPM_Student_Registration_Form::init();

ck( 'the form posts for visitors signed in and signed out alike, registers on init and keeps its page out of the cache',
	array( isset( $GLOBALS['hooks']['init'] ), isset( $GLOBALS['hooks']['admin_post_wpcpm_student_register'] ), isset( $GLOBALS['hooks']['admin_post_nopriv_wpcpm_student_register'] ), isset( $GLOBALS['hooks']['template_redirect'] ) ),
	array( true, true, true, true ) );

$GLOBALS['hooks'] = array();
WPCPM_Student_Registration_Form::register();

ck( 'registering adds the shortcode and the block, and the mentor form\'s stylesheet under its own handle',
	array( isset( $GLOBALS['hooks']['shortcode:wpcpm_student_registration'] ), isset( $GLOBALS['hooks']['block:student-registration'] ), $GLOBALS['registered'][ WPCPM_Mentor_Application_Form::STYLE ] ),
	array( true, true, 'https://example.test/wp-content/plugins/wpcredits-program-manager/assets/css/application.css' ) );

ck( 'the names it goes by',
	array(
		WPCPM_Student_Registration_Form::SHORTCODE, WPCPM_Student_Registration_Form::BLOCK, WPCPM_Student_Registration_Form::OPT_PAGE, WPCPM_Student_Registration_Form::SLUG,
		WPCPM_Student_Registration_Form::ACTION_SUBMIT, WPCPM_Student_Registration_Form::DWELL_SCOPE, WPCPM_Student_Registration_Form::ACTOR_PREFIX, WPCPM_Student_Registration_Form::SITE_KEY,
		WPCPM_Student_Registration_Form::TRANSIENT_PREFIX, WPCPM_Student_Registration_Form::TRANSIENT_MINUTES, WPCPM_Student_Registration_Form::PER_HOUR,
		WPCPM_Student_Registration_Form::QUERY_STASH, WPCPM_Student_Registration_Form::QUERY_OUTCOME, WPCPM_Student_Registration_Form::FIELD_ANSWERS,
		WPCPM_Student_Registration_Form::HONEYPOT, WPCPM_Student_Registration_Form::TOKEN_FIELD, WPCPM_Student_Registration_Form::CONTACT,
		WPCPM_Student_Registration_Form::MAX_TEXT,
	),
	array(
		'wpcpm_student_registration', 'wpcpm/student-registration', 'wpcpm_student_registration_page_id', 'student-registration',
		'wpcpm_student_register', 'wpcpm-student-registration-dwell', 'student-register', 'student-register-site',
		'wpcpm_sreg_', 30, 30,
		'wpcpm_sreg', 'wpcpm_sreg_said', 'wpcpm_student_registration',
		'wpcpm_confirm_campus', 'wpcpm_student_registration_token', 'education@wordpressfoundation.org',
		2000,
	) );

$block_json = json_decode( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'blocks/student-registration/block.json' ), true );

ck( 'the block: its name, title, description, keywords and the two attributes the mentor block has',
	array( $block_json['name'], $block_json['title'], $block_json['description'], $block_json['keywords'], array_keys( $block_json['attributes'] ), $block_json['editorScript'] ),
	array( 'wpcpm/student-registration', 'Student Registration Form', 'The public form a student fills in to register for the WordPress Credits Program.', array( 'student', 'registration', 'register', 'wpcredits' ), array( 'title', 'thanks' ), 'file:./editor.js' ) );

$editor = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'blocks/student-registration/editor.js' );

ck( 'and its editor script registers it, with the thank-you help in its words and a summary for the preview',
	array( false !== strpos( $editor, "registerBlockType( 'wpcpm/student-registration'" ), false !== strpos( $editor, "'Shown to a student once the form is sent. Leave blank for the plugin\\'s own sentence.'" ), false !== strpos( $editor, "block: 'wpcpm/student-registration'" ), false !== strpos( $editor, 'mentor' ), file_exists( WPCPM_PLUGIN_DIR . 'blocks/student-registration/editor.asset.php' ) ),
	array( true, true, true, false, true ) );

echo "\n--- The institution import's three cleaners, now public ---\n";

ck( 'text() collapses white space and trims, is_formula() reads the first character, has_control() reads a tab, a line break and a bar',
	array( WPCPM_Institution_Import::text( '  Ada   Example ' ), WPCPM_Institution_Import::is_formula( '=SUM(1)' ), WPCPM_Institution_Import::is_formula( 'Ada' ), WPCPM_Institution_Import::has_control( "Ada\tExample" ), WPCPM_Institution_Import::has_control( 'Ada|Example' ), WPCPM_Institution_Import::has_control( 'Ada Example' ) ),
	array( 'Ada Example', true, false, true, true, false ) );

echo "\n--- The fourteen questions ---\n";

$fields = WPCPM_Student_Registration_Form::fields();

ck( 'the fourteen questions, in the Airtable form\'s order, and the track question (#304) straight after Department / Area of Study', array_keys( $fields ),
	array( 'name', 'email', 'institution', 'study', 'track', 'tutor', 'tutor_email', 'start', 'end', 'hours', 'languages', 'preferred', 'access', 'english', 'consent' ) );
ck( 'with its labels, its two en dashes written as hyphens', array_values( array_column( $fields, 'label' ) ),
	array( 'Full Name', 'Email', 'Educational Institution', 'Department / Area of Study', 'Which track would you like to join?', 'Tutor Name: the professor or main contact person at your educational institution', 'Your tutor\'s email address', 'Preferred Start Date', 'Estimated End Date', 'Total Expected Hours (Approximate)', 'Languages You Speak', 'Preferred Language', 'Do you have any accessibility needs we should be aware of?', 'Compliance declaration', 'Privacy Policy Compliance' ) );
ck( 'the help of five, in its words, the track question\'s among them, and none under the dates', array_filter( array_map( function ( $spec ) { return isset( $spec['help'] ) ? $spec['help'] : ''; }, $fields ) ), array(
	'track'     => 'Your choice is a wish: an Administrator decides. Not sure yet is a fine answer.',
	'tutor'     => 'If your educational institution doesn\'t require you to indicate a tutor, you can skip this question.',
	'hours'     => 'Format: Decimal',
	'languages' => 'Select as many as you speak.',
	'preferred' => 'Select only one.',
	'access'    => 'Optional. Leave blank if none.',
) );
ck( 'every one required but the track (the check decides it), the tutor, the tutor\'s address and the accessibility needs',
	array_keys( array_filter( $fields, function ( $spec ) { return empty( $spec['required'] ); } ) ), array( 'track', 'tutor', 'tutor_email', 'access' ) );
ck( 'the two boxes\' words, the policy\'s address its link', array( $fields['english']['box'], $fields['consent']['box'] ), array(
	'I understand that the course is conducted in English, requires written communication, and involves proactive, independent remote work.',
	'By clicking this checkbox, you understand that your information will be used in accordance with our Privacy Policy (<a href="https://wordpress.org/about/privacy/">https://wordpress.org/about/privacy/</a>).',
) );
ck( 'the institution\'s line under its field, the hours\' bounds', array( $fields['institution']['note'], $fields['hours']['min'], $fields['hours']['max'] ),
	array( 'Is your institution not on the list? Ask a faculty member or your administration office to contact us.', 1, 2000 ) );
ck( 'with the institution application published the line leads to it, on this site, and no line leads to a form on Airtable (1.123.63)',
	array(
		WPCPM_Student_Registration_Form::institution_note( 'https://example.test/institution-application/' ),
		defined( 'WPCPM_Student_Registration_Form::INTEREST_URL' ),
		substr_count( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-registration-form.php' ), 'airtable.com' ),
	),
	array( 'Is your institution not on the list? Ask a faculty member or your administration office to fill in the <a href="https://example.test/institution-application/">institution application</a>.', false, 0 ) );

// Since 1.123.64 the line leads to the student interest form first, while that form is open and on a
// published page; the addresses are passed in, and `fields()` passes the two the site has.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-interest.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-interest-form.php';

ck( 'with the student interest form\'s address the line leads to it, whether or not the institution application is published, its address escaped',
	array(
		WPCPM_Student_Registration_Form::institution_note( 'https://example.test/institution-application/', 'https://example.test/student-interest/' ),
		WPCPM_Student_Registration_Form::institution_note( '', 'https://example.test/student-interest/?a=1&b=2' ),
	),
	array(
		'Is your institution not on the list? Fill in the <a href="https://example.test/student-interest/">student interest form</a> and we will get in touch with your institution.',
		'Is your institution not on the list? Fill in the <a href="https://example.test/student-interest/?a=1&#038;b=2">student interest form</a> and we will get in touch with your institution.',
	) );
ck( 'with no address for it the line is what it was: the institution application\'s link, or the sentence to get in touch',
	array(
		WPCPM_Student_Registration_Form::institution_note( 'https://example.test/institution-application/', '' ),
		WPCPM_Student_Registration_Form::institution_note( '', '' ),
		WPCPM_Student_Registration_Form::institution_note( '' ),
	),
	array(
		'Is your institution not on the list? Ask a faculty member or your administration office to fill in the <a href="https://example.test/institution-application/">institution application</a>.',
		'Is your institution not on the list? Ask a faculty member or your administration office to contact us.',
		'Is your institution not on the list? Ask a faculty member or your administration office to contact us.',
	) );

$interest_page              = new WP_Post();
$interest_page->ID          = 77;
$interest_page->post_type   = 'page';
$interest_page->post_status = 'publish';

$GLOBALS['posts'][77] = $interest_page;
$GLOBALS['slugs'][77] = 'student-interest';
$GLOBALS['opts'][ WPCPM_Student_Interest_Form::OPT_PAGE ] = 77;

$hint_open = WPCPM_Student_Registration_Form::fields()['institution']['note'];

$GLOBALS['settings']['student_interest_open'] = false;
$hint_closed = WPCPM_Student_Registration_Form::fields()['institution']['note'];

unset( $GLOBALS['settings']['student_interest_open'] );
$interest_page->post_status = 'draft';
$hint_draft = WPCPM_Student_Registration_Form::fields()['institution']['note'];

unset( $GLOBALS['posts'][77], $GLOBALS['slugs'][77], $GLOBALS['opts'][ WPCPM_Student_Interest_Form::OPT_PAGE ] );

ck( 'the form passes the student interest form\'s address while that form is open and its page published, and none while it is closed or its page is a draft',
	array( $hint_open, $hint_closed, $hint_draft ),
	array(
		'Is your institution not on the list? Fill in the <a href="https://example.test/student-interest/">student interest form</a> and we will get in touch with your institution.',
		'Is your institution not on the list? Ask a faculty member or your administration office to contact us.',
		'Is your institution not on the list? Ask a faculty member or your administration office to contact us.',
	) );
ck( 'the Airtable form\'s date format line is not there', array_key_exists( 'help', $fields['start'] ) || array_key_exists( 'help', $fields['end'] ), false );

echo "\n--- The lists the site holds ---\n";

form_world();

ck( 'the institutions are those in a stage the setting names, trimmed, A to Z, less a test one (the word TEST in capitals, as the site reads it): "test college" and "Testing Academy" are offered',
	WPCPM_Student_Registration_Form::institutions(),
	array( 'recINSTITUTION001' => 'Example University', 'recINSTITUTION002' => 'Sample College', 'recINSTITUTION006' => 'test college', 'recINSTITUTION007' => 'Testing Academy' ) );

$GLOBALS['settings']['student_registration_stages'] = array( 'Confirmed', 'Agreement Sent' );

ck( 'a stage added to the setting adds its institutions, still A to Z',
	array_values( WPCPM_Student_Registration_Form::institutions() ),
	array( 'Agreement Institute', 'Example University', 'Sample College', 'test college', 'Testing Academy' ) );

$GLOBALS['settings']['student_registration_stages'] = array();

ck( 'and with no stage named none is offered', WPCPM_Student_Registration_Form::institutions(), array() );

form_world();

ck( 'the languages are the copy\'s names, A to Z', WPCPM_Student_Registration_Form::languages(), array( 'English', 'Polish', 'Spanish' ) );

echo "\n--- Each answer, cleaned ---\n";

form_world();

$problem = static function ( $key, $raw ) {
	$cleaned = WPCPM_Student_Registration_Form::clean( $key, $raw );

	return $cleaned['ok'] ? 'ok:' . ( is_array( $cleaned['value'] ) ? implode( ',', $cleaned['value'] ) : var_export( $cleaned['value'], true ) ) : $cleaned['problem'];
};

ck( 'a name: kept with its white space collapsed, a formula, a tab or a bar and a length outside 2 to 200 refused',
	array( $problem( 'name', ' Ada   Example ' ), $problem( 'name', '=HYPERLINK("x")' ), $problem( 'name', "Ada\tExample" ), $problem( 'name', 'Ada|Example' ), $problem( 'name', 'A' ), $problem( 'name', str_repeat( 'a', 201 ) ), $problem( 'name', str_repeat( 'a', 200 ) ) === 'ok:' . var_export( str_repeat( 'a', 200 ), true ), $problem( 'name', array( 'x' ) ) ),
	array( "ok:'Ada Example'", 'formula', 'control', 'control', 'name_length', 'name_length', true, 'not_scalar' ) );
ck( 'an empty one is left for requiredness', array( WPCPM_Student_Registration_Form::clean( 'name', '' ), WPCPM_Student_Registration_Form::clean( 'email', '' ), WPCPM_Student_Registration_Form::clean( 'institution', '' ) ),
	array_fill( 0, 3, array( 'ok' => true, 'value' => '', 'problem' => '' ) ) );
ck( 'an email: an address kept, anything else refused, the tutor\'s the same and optional',
	array( $problem( 'email', ' Ada@Example.test ' ), $problem( 'email', 'not-an-address' ), $problem( 'tutor_email', 'nope' ), $problem( 'tutor_email', '' ), $problem( 'tutor_email', 'tutor@example.test' ) ),
	array( "ok:'Ada@Example.test'", 'bad_email', 'bad_email', "ok:''", "ok:'tutor@example.test'" ) );
ck( 'the institution: a record ID the form offers is kept, one at another stage or off the list refused',
	array( $problem( 'institution', 'recINSTITUTION001' ), $problem( 'institution', 'recINSTITUTION003' ), $problem( 'institution', 'recINSTITUTION005' ), $problem( 'institution', 'nonsense' ), $problem( 'institution', 'Example University' ) ),
	array( "ok:'recINSTITUTION001'", 'bad_choice', 'bad_choice', 'bad_choice', 'bad_choice' ) );
ck( 'the field of study: one of the nine, spelled as they are, never as an entity',
	array( $problem( 'study', 'Technology & Engineering' ), $problem( 'study', 'Languages, Communication & Writing' ), $problem( 'study', 'Cooking' ), $problem( 'study', 'Technology &amp; Engineering' ), $problem( 'study', '' ) ),
	array( "ok:'Technology & Engineering'", "ok:'Languages, Communication & Writing'", 'bad_choice', 'bad_choice', "ok:''" ) );
ck( 'the tutor: optional, a formula or a control refused, 120 characters kept and 121 refused',
	array( $problem( 'tutor', '' ), $problem( 'tutor', '+Tutor' ), $problem( 'tutor', "Tu\ttor" ), $problem( 'tutor', str_repeat( 't', 121 ) ), $problem( 'tutor', str_repeat( 't', 120 ) ) === 'ok:' . var_export( str_repeat( 't', 120 ), true ) ),
	array( "ok:''", 'formula', 'control', 'too_long', true ) );
ck( 'the dates: a real day in the browser\'s shape, nothing else',
	array( $problem( 'start', '2026-12-01' ), $problem( 'start', '2026-02-30' ), $problem( 'start', '05/12/2026' ), $problem( 'end', 'tomorrow' ), $problem( 'end', '' ) ),
	array( "ok:'2026-12-01'", 'bad_date', 'bad_date', 'bad_date', "ok:''" ) );
ck( 'the hours: a decimal kept to one place as a dot, a comma read as the point, a bound or a word refused',
	array( $problem( 'hours', '150,55' ), $problem( 'hours', '150.55' ), $problem( 'hours', '2' ), $problem( 'hours', '2.50' ), $problem( 'hours', 'ten' ), $problem( 'hours', '0.5' ), $problem( 'hours', '2000.1' ), $problem( 'hours', '2000' ), $problem( 'hours', '1' ), $problem( 'hours', '' ) ),
	array( "ok:'150.6'", "ok:'150.6'", "ok:'2'", "ok:'2.5'", 'not_a_number', 'below_min', 'above_max', "ok:'2000'", "ok:'1'", "ok:''" ) );
ck( 'the languages: the ones the copy holds, each once, in its order; one it lacks dropped; none left is no refusal here',
	array( $problem( 'languages', array( 'Polish', 'Klingon', 'English', 'Polish' ) ), $problem( 'languages', array( 'Klingon' ) ), $problem( 'languages', 'Spanish' ), $problem( 'languages', array( array( 'English' ) ) ) ),
	array( 'ok:English,Polish', 'ok:', 'ok:Spanish', 'ok:' ) );
ck( 'the preferred language: one the copy holds, one it lacks refused',
	array( $problem( 'preferred', 'Polish' ), $problem( 'preferred', 'Klingon' ), $problem( 'preferred', '' ) ),
	array( "ok:'Polish'", 'bad_choice', "ok:''" ) );
ck( 'the accessibility needs: kept as typed, a tag or a percent code refused, cut to 2,000 characters',
	array( $problem( 'access', 'A ramp, please.' ), $problem( 'access', 'Needs <b>bold</b>' ), $problem( 'access', 'I get 10%cashback' ), strlen( WPCPM_Student_Registration_Form::clean( 'access', str_repeat( 'a', 2001 ) )['value'] ) ),
	array( "ok:'A ramp, please.'", 'markup', 'markup', 2000 ) );
ck( 'the two boxes: ticked only by a 1 or a true, never by a word, a zero or an array',
	array( $problem( 'english', '1' ), $problem( 'english', 'true' ), $problem( 'english', 'yes' ), $problem( 'english', '0' ), $problem( 'consent', '' ), $problem( 'consent', array( '1' ) ), $problem( 'consent', '1' ) ),
	array( 'ok:true', 'ok:true', 'ok:false', 'ok:false', 'ok:false', 'ok:false', 'ok:true' ) );
ck( 'a key nobody asked is refused', $problem( 'website', 'x' ), 'unknown_field' );

echo "\n--- The page ---\n";

$closed_said = '<div class="wpcpm-application"><p class="wpcpm-application__message is-info" role="status">Student registrations through this form are closed for now.</p></div>';
$closed      = array(
	'the switch off'            => array(
		static function () {
			$GLOBALS['settings']['student_registrations_enabled'] = false;
		},
		'The student registration form is switched off. When the program is ready to take registrations, tick "Student registration is open" in Settings on the Administrator Dashboard, under Public forms.',
	),
	'Airtable not connected'    => array(
		static function () {
			$GLOBALS['settings']['api_token'] = '';
		},
		'This form is not shown yet: Airtable is not connected, so no registration could be written. Connect it on the Connection tab of WPCredits Program > Settings.',
	),
	'no institution to offer'   => array(
		static function () {
			$GLOBALS['settings']['student_registration_stages'] = array( 'Pipeline Stage Nobody Holds' );
		},
		'This form is not shown yet: no institution the site holds is at a stage ticked under "Institutions a student can choose", in Settings on the Administrator Dashboard, under Public forms. New partners arrive with the institutions sync, every three hours.',
	),
	'no languages read yet'     => array(
		static function () {
			delete_option( WPCPM_Student_Airtable_Row::LANGUAGES_OPTION );
		},
		'This form is not shown yet: the languages have not been read from Airtable yet. They are read within the hour.',
	),
);

foreach ( $closed as $case => $set ) {
	form_world();
	$set[0]();

	$public            = WPCPM_Student_Registration_Form::render();
	$GLOBALS['uid']    = 9;
	$GLOBALS['manage'] = array( 9 );
	$admin             = WPCPM_Student_Registration_Form::render();

	ck( sprintf( 'closed with %s: the public reads the closed sentence once and no form', $case ), array( $public, WPCPM_Student_Registration_Form::is_open() ), array( $closed_said, 'the switch off' === $case ? false : true ) );
	ck( sprintf( '   an Administrator also reads the reason, in one notice, with the way to the Public forms card when a setting is the reason, and the form is not drawn for them either', $case ),
		array( substr_count( $admin, 'Student registrations through this form are closed for now.' ), false !== strpos( $admin, '<p class="wpcpm-application__notice">' . esc_html( $set[1] ) . ( in_array( $case, array( 'the switch off', 'no institution to offer' ), true ) ? ' <a href="https://example.test/administrator-dashboard/?view=settings#public-forms">Open Public forms</a></p>' : '</p>' ) ), false !== strpos( $admin, '<form' ) ),
		array( 1, true, false ) );
	ck( sprintf( '   and a post is refused as closed, nothing stored', $case ), array( form_submit( form_posted() )['outcome'], count( form_regs() ) ), array( 'closed', 0 ) );
}

// The Institutions check (words only): with no institution to offer the reason names the run new partners arrive with,
// the institutions sync while Airtable keeps the institutions' record (pinned above) and the Institutions check once the
// site does.
form_world();
$GLOBALS['settings']['student_registration_stages'] = array( 'Pipeline Stage Nobody Holds' );
$GLOBALS['settings']['institutions_on_site']        = true;
$GLOBALS['uid']                                     = 9;
$GLOBALS['manage']                                  = array( 9 );
$admin                                              = WPCPM_Student_Registration_Form::render();
ck( 'closed with no institution to offer once the site keeps the institutions\' record: new partners arrive with the Institutions check, and the reason says sync nowhere',
	array(
		false !== strpos( $admin, '<p class="wpcpm-application__notice">' . esc_html( 'This form is not shown yet: no institution the site holds is at a stage ticked under "Institutions a student can choose", in Settings on the Administrator Dashboard, under Public forms. New partners arrive with the Institutions check, every three hours.' ) . ' <a href="https://example.test/administrator-dashboard/?view=settings#public-forms">Open Public forms</a></p>' ),
		1 === preg_match( '/sync/i', html_entity_decode( strip_tags( $admin ), ENT_QUOTES ) ),
	),
	array( true, false ) );

form_world();
$page = WPCPM_Student_Registration_Form::render();

preg_match_all( '#name="wpcpm_student_registration\[([a-z_]+)\]#', $page, $named );

ck( 'open, the form asks every question in order, under the site\'s keys, but the track question, which is not drawn while the site runs no track', array_values( array_unique( $named[1] ) ), array_values( array_diff( array_keys( WPCPM_Student_Registration_Form::fields() ), array( 'track' ) ) ) );
ck( 'it posts to its handler with a nonce, a token and the honeypot, its button and its busy words',
	array( false !== strpos( $page, 'name="action" value="wpcpm_student_register"' ), false !== strpos( $page, 'name="_wpnonce" value="nonce-wpcpm_student_register"' ), false !== strpos( $page, 'name="wpcpm_student_registration_token"' ), false !== strpos( $page, 'name="wpcpm_confirm_campus"' ), false !== strpos( $page, 'data-wpcpm-busy="Sending..." data-wpcpm-status="Sending your registration."' ), false !== strpos( $page, '>Send this registration</button>' ), false !== strpos( $page, 'data-wpcpm-once' ) ),
	array( true, true, true, true, true, true, true ) );
ck( 'the stylesheet is the mentor form\'s, and five legends group the questions, in the form\'s order (1.123.66)',
	array( in_array( WPCPM_Mentor_Application_Form::STYLE, $GLOBALS['enqueued'], true ), in_array( 'wpcpm-forms', $GLOBALS['enqueued'], true ), ( preg_match_all( '#<legend>([^<]+)</legend>#', $page, $legends ) ? $legends[1] : array() ), array_keys( WPCPM_Student_Registration_Form::groups() ) ),
	array( true, true, array( 'About you', 'Your institution', 'Dates and hours', 'Languages and access', 'Before you send this' ), array( 'about', 'institution', 'time', 'languages', 'last' ) ) );
$drawn_order = preg_match_all( '#(?:id|for)="wpcpm-student-registration-([a-z_]+)"#', $page, $drawn ) ? array_values( array_unique( $drawn[1] ) ) : array();
ck( 'every question names a group there is, and the questions are drawn in the order they had',
	array( array_diff( array_column( WPCPM_Student_Registration_Form::fields(), 'group' ), array_keys( WPCPM_Student_Registration_Form::groups() ) ), array_values( array_intersect( $drawn_order, array_keys( WPCPM_Student_Registration_Form::fields() ) ) ) ),
	array( array(), array_values( array_diff( array_keys( WPCPM_Student_Registration_Form::fields() ), array( 'track' ) ) ) ) );
ck( 'the institution is the one field to type and pick: its label marked Required, the list from an empty first entry, the offered institutions A to Z, the field that takes typing beside it',
	array(
		false !== strpos( $page, '<label for="wpcpm-student-registration-institution" id="wpcpm-student-registration-institution-label">Educational Institution <span class="wpcpm-field__required">Required</span></label>' ),
		false !== strpos( $page, '<option value="" selected=\'selected\'>Choose your institution</option><option value="recINSTITUTION001">Example University</option><option value="recINSTITUTION002">Sample College</option><option value="recINSTITUTION006">test college</option><option value="recINSTITUTION007">Testing Academy</option></select>' ),
		false !== strpos( $page, 'role="combobox"' ),
		in_array( WPCPM_Dashboards::SWITCHER_SCRIPT, $GLOBALS['enqueued'], true ),
		array( false !== strpos( $page, 'Pipeline Institute' ), false !== strpos( $page, 'Agreement Institute' ), false !== strpos( $page, 'TEST - Example institution' ) ),
	),
	array( true, true, true, true, array( false, false, false ) ) );
ck( 'and the line for a student whose institution is not listed sits under it',
	array( strpos( $page, 'to contact us.</span>' ) > strpos( $page, 'wpcpm-student-registration-institution-list' ), false !== strpos( $page, '<span class="wpcpm-field__hint" id="wpcpm-student-registration-institution-note">Is your institution not on the list? Ask a faculty member or your administration office to contact us.</span>' ) ),
	array( true, true ) );
ck( 'each group\'s questions sit in a box that sets the short answers two to a row where there is room, the last closed before the button, and the two questions about the tutor each take a whole row (1.123.64, grouped in 1.123.66)',
	array(
		substr_count( $page, '<div class="wpcpm-application__columns">' ),
		false !== strpos( $page, '</div></fieldset><p class="wpcpm-application__send">' ),
		substr_count( $page, 'wpcpm-field--wide' ),
		false !== strpos( $page, '<p class="wpcpm-field wpcpm-field--text wpcpm-field--wide"><label for="wpcpm-student-registration-tutor">' ),
		false !== strpos( $page, '<p class="wpcpm-field wpcpm-field--email wpcpm-field--wide"><label for="wpcpm-student-registration-tutor_email">' ),
	),
	array( 5, true, 2, true, true ) );
ck( 'the preferred language is the other combobox, over the copy\'s names',
	array( false !== strpos( $page, '<label for="wpcpm-student-registration-preferred" id="wpcpm-student-registration-preferred-label">Preferred Language <span class="wpcpm-field__required">Required</span></label>' ), false !== strpos( $page, '<option value="" selected=\'selected\'>Choose a language</option><option value="English">English</option><option value="Polish">Polish</option><option value="Spanish">Spanish</option></select>' ), substr_count( $page, 'role="combobox"' ) ),
	array( true, true, 2 ) );
ck( 'the languages are boxes in a named group, with their help',
	array( substr_count( $page, 'name="wpcpm_student_registration[languages][]"' ), false !== strpos( $page, 'role="group" aria-labelledby="wpcpm-student-registration-languages-label"' ), false !== strpos( $page, '<span class="wpcpm-field__hint" id="wpcpm-student-registration-languages-help">Select as many as you speak.</span>' ) ),
	array( 3, true, true ) );
$study_options = array();

foreach ( WPCPM_Institution_Student_Form::choices( 'field_of_study' ) as $choice ) {
	$study_options[] = false !== strpos( $page, '<option value="' . esc_attr( $choice ) . '">' . esc_html( $choice ) . '</option>' );
}

ck( 'the field of study is a list of the nine, spelled as they are', array( count( $study_options ), array_unique( $study_options ) ), array( 9, array( true ) ) );
ck( 'the two dates are the browser\'s date field, and say nothing of a format',
	array( 1 === preg_match( '#<input type="date" id="wpcpm-student-registration-start" name="wpcpm_student_registration\[start\]" value="" required="required"#', $page ), 1 === preg_match( '#<input type="date" id="wpcpm-student-registration-end" name="wpcpm_student_registration\[end\]" value="" required="required"#', $page ), substr_count( $page, 'type="date"' ), false !== strpos( $page, 'dd/mm/yyyy' ) ),
	array( true, true, 2, false ) );
ck( 'the hours take a decimal to one place, in steps of a tenth, between 1 and 2,000, with their help',
	array( 1 === preg_match( '#<input type="number" id="wpcpm-student-registration-hours" name="wpcpm_student_registration\[hours\]" value="" min="1" max="2000" step="0\.1" inputmode="decimal" required="required"#', $page ), false !== strpos( $page, '<span class="wpcpm-field__hint" id="wpcpm-student-registration-hours-help">Format: Decimal</span>' ) ),
	array( true, true ) );
ck( 'the tutor and the accessibility needs are not marked Required, the free text a box of 2,000',
	array( false !== strpos( $page, 'Tutor Name: the professor or main contact person at your educational institution</label>' ), false !== strpos( $page, 'Your tutor&#039;s email address</label>' ), false !== strpos( $page, 'we should be aware of?</label>' ), false !== strpos( $page, '<textarea id="wpcpm-student-registration-access" name="wpcpm_student_registration[access]" rows="4" maxlength="2000"' ) ),
	array( true, true, true, true ) );
ck( 'the compliance declaration is its heading, marked Required, and the box with its words',
	array( false !== strpos( $page, '<span class="wpcpm-field__label" id="wpcpm-student-registration-english-label">Compliance declaration <span class="wpcpm-field__required">Required</span></span>' ), false !== strpos( $page, '<label for="wpcpm-student-registration-english">I understand that the course is conducted in English, requires written communication, and involves proactive, independent remote work.</label>' ) ),
	array( true, true ) );
ck( 'and the privacy policy is its heading and the Airtable form\'s sentence beside its box, the policy linked by its address',
	false !== strpos( $page, '<span class="wpcpm-field__label" id="wpcpm-student-registration-consent-label">Privacy Policy Compliance <span class="wpcpm-field__required">Required</span></span><span class="wpcpm-field__consent"><input type="checkbox" id="wpcpm-student-registration-consent" name="wpcpm_student_registration[consent]" value="1" required="required" /><label for="wpcpm-student-registration-consent">By clicking this checkbox, you understand that your information will be used in accordance with our Privacy Policy (<a href="https://wordpress.org/about/privacy/">https://wordpress.org/about/privacy/</a>).</label></span>' ),
	true );

echo "\n--- A test institution: left out for the public, offered to an Administrator (1.123.55) ---\n";

/**
 * The institutions of `form_institutions()` and two more, both Confirmed: "TEST: Example Campus", a
 * test one, and "TESTAMENT College", which is not (no break after the word). And a test institution
 * at a stage the setting does not name, which only an Administrator is offered.
 */
function form_test_world() {
	form_world();

	$index = form_institutions();

	$index['recINSTITUTION008'] = array( 'record_id' => 'recINSTITUTION008', 'name' => 'TEST: Example Campus', 'stage' => 'Confirmed' );
	$index['recINSTITUTION009'] = array( 'record_id' => 'recINSTITUTION009', 'name' => 'TESTAMENT College', 'stage' => 'Confirmed' );
	$index['recINSTITUTION010'] = array( 'record_id' => 'recINSTITUTION010', 'name' => 'TEST - Pipeline Campus', 'stage' => 'Pipeline' );

	update_option( WPCPM_Institutions_Index::OPT_NAME, array( 'v' => WPCPM_Institutions_Index::VERSION, 'read' => 1700000000, 'rows' => $index ) );
}

/** Sign in as an Administrator (the stand-in manager) or as nobody. */
function form_sign_in( $administrator ) {
	$GLOBALS['uid']    = $administrator ? 9 : 0;
	$GLOBALS['manage'] = $administrator ? array( 9 ) : array();
}

form_test_world();
form_sign_in( false );

ck( 'the public list offers "TESTAMENT College" and not "TEST: Example Campus", the old four unchanged, A to Z',
	WPCPM_Student_Registration_Form::institutions(),
	array( 'recINSTITUTION001' => 'Example University', 'recINSTITUTION002' => 'Sample College', 'recINSTITUTION006' => 'test college', 'recINSTITUTION009' => 'TESTAMENT College', 'recINSTITUTION007' => 'Testing Academy' ) );
$body   = static function ( $class, $name ) {
	$method = new ReflectionMethod( $class, $name );
	return implode( '', array_slice( file( $method->getFileName() ), $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1 ) );
};
$shared = $body( 'WPCPM_Institutions_Index', 'offered_to_forms' );
$source = $body( 'WPCPM_Student_Registration_Form', 'offered' );

// The rule moved to the index in 1.123.67, so the mentor application form offers the same
// institutions this form does (WordPress/WPCredits#302). It still has to ask the one helper, and
// this form still has to ask the index rather than keep a second copy of the rule.
ck( 'the one helper is asked, and never the name rule itself', array( false !== strpos( $shared, 'WPCPM_Test_Institutions::is_test(' ), false !== strpos( $shared, 'is_test_name(' ) ), array( true, false ) );
ck( 'and this form asks the index for the list rather than building its own', array( false !== strpos( $source, 'WPCPM_Institutions_Index::offered_to_forms(' ), false !== strpos( $source, 'WPCPM_Test_Institutions::' ) ), array( true, false ) );

$visitor = form_submit( form_posted( array( 'institution' => 'recINSTITUTION008' ) ) );

ck( 'a visitor who posts a test institution\'s record ID is refused under its question, and nothing is stored',
	array( $visitor['outcome'], $visitor['stash']['problems'] ?? null, count( form_regs() ) ),
	array( 'again', array( 'institution' => 'bad_choice' ), 0 ) );

$visitor = form_submit( form_posted( array( 'institution' => 'recINSTITUTION010' ) ) );

ck( 'so is one at a stage the setting does not name',
	array( $visitor['outcome'], $visitor['stash']['problems'] ?? null, count( form_regs() ) ),
	array( 'again', array( 'institution' => 'bad_choice' ), 0 ) );

form_sign_in( true );

ck( 'an Administrator\'s list adds every test institution the index holds, whatever its stage, named "(Test)", A to Z by name',
	WPCPM_Student_Registration_Form::institutions(),
	array(
		'recINSTITUTION001' => 'Example University',
		'recINSTITUTION002' => 'Sample College',
		'recINSTITUTION005' => 'TEST - Example institution (Test)',
		'recINSTITUTION010' => 'TEST - Pipeline Campus (Test)',
		'recINSTITUTION006' => 'test college',
		'recINSTITUTION008' => 'TEST: Example Campus (Test)',
		'recINSTITUTION009' => 'TESTAMENT College',
		'recINSTITUTION007' => 'Testing Academy',
	) );

$GLOBALS['settings']['student_registration_stages'] = array();

ck( 'whatever the setting says: with no stage named an Administrator is still offered the test institutions, a visitor none',
	array( array_keys( WPCPM_Student_Registration_Form::institutions() ), ( static function () { form_sign_in( false ); return WPCPM_Student_Registration_Form::institutions(); } )() ),
	array( array( 'recINSTITUTION005', 'recINSTITUTION010', 'recINSTITUTION008' ), array() ) );

form_test_world();
form_sign_in( true );

$page = WPCPM_Student_Registration_Form::render();

$admin_page = WPCPM_Student_Registration_Form::render();

form_sign_in( false );

$public_page = WPCPM_Student_Registration_Form::render();

ck( 'the form an Administrator is drawn offers the test institution marked, and the public\'s does not',
	array( false !== strpos( $admin_page, 'value="recINSTITUTION008"' ), false !== strpos( $admin_page, 'TEST: Example Campus (Test)' ), false !== strpos( $public_page, 'recINSTITUTION008' ) ),
	array( true, true, false ) );

form_sign_in( true );

form_test_world();
$GLOBALS['option_reads'] = array();
form_sign_in( false );
WPCPM_Student_Registration_Form::institutions();
$public_reads = isset( $GLOBALS['option_reads'][ WPCPM_Institutions_Index::OPT_NAME ] ) ? $GLOBALS['option_reads'][ WPCPM_Institutions_Index::OPT_NAME ] : 0;
$GLOBALS['option_reads'] = array();
form_sign_in( true );
WPCPM_Student_Registration_Form::institutions();
$admin_reads = isset( $GLOBALS['option_reads'][ WPCPM_Institutions_Index::OPT_NAME ] ) ? $GLOBALS['option_reads'][ WPCPM_Institutions_Index::OPT_NAME ] : 0;
unset( $GLOBALS['option_reads'] );

ck( 'the list reads the index once for the ten it holds, for the public and for an Administrator, not once per row', array( $public_reads, $admin_reads ), array( 1, 1 ) );

$admin = form_submit( form_posted( array( 'institution' => 'recINSTITUTION008' ) ) );

ck( 'an Administrator\'s post of the test institution is accepted, as any other, and kept',
	array( $admin['outcome'], count( form_regs() ) ),
	array( 'sent', 1 ) );
ck( 'and the name kept with it is the index\'s, without the "(Test)" of the list',
	array_map( static function ( $post ) { return WPCPM_Student_Registration::fields_of( $post )['institution_name'] ?? null; }, array_values( form_regs() ) ),
	array( 'TEST: Example Campus' ) );

echo "\n--- A redraw keeps every answer and marks each problem ---\n";

form_world();
$bounced = form_submit( form_posted( array( 'email' => 'not-an-address', 'end' => '2026-11-01', 'hours' => 'ten', 'preferred' => 'Spanish', 'tutor' => '+Tutor', 'access' => 'Needs <b>bold</b> help' ) ) );
$problems = $bounced['stash']['problems'] ?? array();
ksort( $problems );
$again = form_redraw( $bounced );

ck( 'a refused post comes back as again with each problem, nothing stored',
	array( $bounced['outcome'], $problems, count( form_regs() ) ),
	array( 'again', array( 'access' => 'markup', 'email' => 'bad_email', 'end' => 'end_before_start', 'hours' => 'not_a_number', 'preferred' => 'preferred_not_spoken', 'tutor' => 'formula' ), 0 ) );
ck( 'the page says what happened, in the summary of the six problems, and draws the form',
	array( false !== strpos( $again, '<div class="wpcpm-errors" role="alert" tabindex="-1"><h2 class="wpcpm-errors__title">Six answers need a change</h2>' ), false !== strpos( $again, '<form' ) ),
	array( true, true ) );
ck( 'every answer that was fine, and the ones refused for how they sit beside another, is back in its box',
	array(
		false !== strpos( $again, 'id="wpcpm-student-registration-name" name="wpcpm_student_registration[name]" value="Ada Example"' ),
		false !== strpos( $again, '<option value="recINSTITUTION001" selected=\'selected\'>Example University</option>' ),
		false !== strpos( $again, '<option value="Technology &amp; Engineering" selected=\'selected\'>' ),
		false !== strpos( $again, 'name="wpcpm_student_registration[tutor_email]" value="tutor@example.test"' ),
		false !== strpos( $again, 'name="wpcpm_student_registration[start]" value="2026-12-01"' ),
		false !== strpos( $again, 'name="wpcpm_student_registration[end]" value="2026-11-01"' ),
		1 === preg_match( '#value="English" checked="checked" /> <span>English</span>#', $again ) && 1 === preg_match( '#value="Polish" checked="checked" /> <span>Polish</span>#', $again ) && 1 === preg_match( '#value="Spanish" /> <span>Spanish</span>#', $again ),
		false !== strpos( $again, '<option value="Spanish" selected=\'selected\'>Spanish</option>' ),
		false !== strpos( $again, 'name="wpcpm_student_registration[english]" value="1" checked="checked"' ),
		// The consent tick is kept with the rest (1.123.58, trial T2).
		false !== strpos( $again, 'name="wpcpm_student_registration[consent]" value="1" checked="checked"' ),
	),
	array_fill( 0, 10, true ) );
// The tick is the sender's own work, kept with the other answers (1.123.58, trial T2): a box drawn
// empty again is refused by the browser itself on the next Send, before anything is said.
form_world();
$ticked = form_submit( form_posted( array( 'name' => '' ) ) );
$drawn  = form_redraw( $ticked );
ck( 'a ticked consent box comes back ticked after a refusal for another answer', array( $ticked['outcome'], array_keys( $ticked['stash']['problems'] ?? array() ), $ticked['stash']['values']['consent'] ?? null, 1 === preg_match( '#name="wpcpm_student_registration\[consent\]" value="1" checked="checked" required="required"#', $drawn ), count( form_regs() ) ), array( 'again', array( 'name' ), true, true, 0 ) );
ck( 'and what was typed in a free text and the tutor, which were refused, comes back as typed and escaped, a tag of it no tag on the page',
	array( false !== strpos( $again, 'name="wpcpm_student_registration[tutor]" value="+Tutor"' ), false !== strpos( $again, '>Needs &lt;b&gt;bold&lt;/b&gt; help</textarea>' ), false !== strpos( $again, '<b>bold' ) ),
	array( true, true, false ) );
ck( 'each problem is marked on its question: the field invalid, described by the sentence under it',
	array( 1 === preg_match( '#id="wpcpm-student-registration-email"[^>]*aria-invalid="true" aria-describedby="wpcpm-student-registration-email-problem"#', $again ), 1 === preg_match( '#id="wpcpm-student-registration-preferred"[^>]*aria-invalid="true"#', $again ), 1 === preg_match( '#id="wpcpm-student-registration-preferred-input"[^>]*aria-invalid="true"#', $again ), 1 === preg_match( '#id="wpcpm-student-registration-institution"[^>]*aria-invalid="true"#', $again ) ),
	array( true, true, true, false ) );

// The sentences, by problem. Four posts between them raise every problem the form words.
$words = array(
	'required'             => 'Fill this in.',
	'formula'              => 'This cannot start with an equals sign, a plus sign, a hyphen or an at sign.',
	'control'              => 'This cannot hold a tab, a line break or a "|".',
	'name_length'          => 'Give your full name, from 2 to 200 characters.',
	'bad_email'            => 'That does not look like an email address.',
	'bad_choice'           => 'Choose one of the options offered.',
	'too_long'             => 'Keep this to 120 characters.',
	'bad_date'             => 'Give a date.',
	'end_before_start'     => 'The end date has to be on or after the start date.',
	'not_a_number'         => 'Give a number of hours.',
	'below_min'            => 'Give at least one hour.',
	'above_max'            => 'Give at most 2,000 hours.',
	'preferred_not_spoken' => 'Your preferred language has to be one of the languages you ticked above.',
	'unticked'             => 'The program can only take students who can say this, so please tick it.',
);
$posts = array(
	array( 'name' => '', 'email' => 'not-an-address', 'institution' => 'nonsense', 'study' => 'Cooking', 'tutor' => str_repeat( 't', 121 ), 'tutor_email' => 'nope', 'start' => '2026-02-30', 'end' => '05/12/2026', 'hours' => '0.5', 'languages' => null, 'preferred' => 'Klingon', 'english' => null ),
	array( 'name' => 'A', 'start' => '2026-12-01', 'end' => '2026-11-01', 'hours' => 'ten', 'preferred' => 'Spanish', 'tutor' => '=1+1' ),
	array( 'name' => "Ada\tExample", 'hours' => '2000.1', 'institution' => 'recINSTITUTION003' ),
);
$drawn = array();

foreach ( $posts as $post ) {
	form_world();

	$landed = form_submit( form_posted( $post ) );
	$page   = form_redraw( $landed );

	foreach ( (array) ( $landed['stash']['problems'] ?? array() ) as $key => $slug ) {
		$drawn[ $slug ][ $key ] = form_problem_drawn( $page, $key );
	}
}

$wrong = array();

foreach ( $words as $slug => $sentence ) {
	foreach ( (array) ( $drawn[ $slug ] ?? array() ) as $key => $said ) {
		if ( esc_html( $sentence ) !== $said ) {
			$wrong[ $slug . ' on ' . $key ] = $said;
		}
	}
}

ck( 'every problem the form raises is worded in the site\'s voice, each as the design words it', array( $wrong, array_keys( array_diff_key( $words, $drawn ) ) ), array( array(), array() ) );
ck( 'and the markup problem is the plugin\'s own sentence for text the cleaner would cut, naming the box',
	form_problem_drawn( $again, 'access' ), esc_html( WPCPM_Typed_Text::loss_message( 'Do you have any accessibility needs we should be aware of?', 'send' ) ) );

if ( ! class_exists( 'WPCPM_Tracks' ) ) {
	/** The tracks the site runs, status => row, as the suite sets them. */
	final class WPCPM_Tracks {
		public static function live() {
			return isset( $GLOBALS['live_tracks'] ) ? $GLOBALS['live_tracks'] : array();
		}
		public static function confirmed_automation_statuses() {
			return array();
		}
	}
}

echo "\n--- The track question (#304) ---\n";

// A has two tracks, B one, C none, D one of its two no longer run; the site runs four.
function track_labels() {
	return array(
		'In Sensei'       => 'WordPress Credits Program 150h',
		'In Sensei 50h'   => 'WordPress Credits Program 50h',
		'Designer Track'  => 'Designer Track',
		'Developer Track' => 'Developer Track',
	);
}

$GLOBALS['filtered']['wpcpm_program_labels'] = 'track_labels';

function track_world( array $a = array( 'In Sensei 50h', 'Developer Track' ) ) {
	form_world();

	$GLOBALS['settings']['student_registration_stages'] = array( 'Confirmed', 'Agreement Sent' );
	$GLOBALS['records'] = array(
		'recINSTITUTION001' => array( WPCPM_Institution_Tracks::RECORD_KEY => $a ),
		'recINSTITUTION002' => array( WPCPM_Institution_Tracks::RECORD_KEY => array( 'Developer Track' ) ),
		'recINSTITUTION006' => array( WPCPM_Institution_Tracks::RECORD_KEY => array( 'Developer Track', 'Not Run Track' ) ),
	);
}

/** The track question as a page draws it: its opening tag, its radios' values, their words and the ones checked. */
function track_drawn( $page ) {
	$from  = strpos( $page, '<fieldset class="wpcpm-field wpcpm-field--track' );
	$block = false === $from ? '' : substr( $page, $from, strpos( $page, '</fieldset>', $from ) - $from );

	preg_match( '#^<fieldset[^>]*>#', $block, $tag );
	preg_match_all( '#<input type="radio" name="wpcpm_student_registration\[track\]" value="([^"]*)"([^>]*)> <span>([^<]*)</span></label>#', $block, $radios );

	return array(
		'tag'     => $tag[0] ?? '',
		'values'  => $radios[1],
		'words'   => $radios[3],
		'checked' => array_values( array_intersect_key( $radios[1], array_filter( $radios[2], static function ( $rest ) { return false !== strpos( $rest, ' checked' ); } ) ) ),
	);
}

/** The cleaned answers of a post, without sending it. */
function track_clean( array $posted ) {
	$probe = new ReflectionMethod( 'WPCPM_Student_Registration_Form', 'clean_all' );
	$probe->setAccessible( true );

	return $probe->invoke( null, $posted );
}

track_world();

$fields = WPCPM_Student_Registration_Form::fields();
$keys   = array_keys( $fields );
$at     = array_search( 'study', $keys, true );

ck( 'the track question comes straight after Department / Area of Study, in its group, with its label and help, and is not required by its spec',
	array( $keys[ $at + 1 ], $fields['track']['group'], $fields['track']['label'], $fields['track']['type'], $fields['track']['required'], $fields['track']['help'] ),
	array( 'track', 'institution', 'Which track would you like to join?', 'track', false, 'Your choice is a wish: an Administrator decides. Not sure yet is a fine answer.' ) );

$no_track = form_submit( form_posted() );

ck( 'a post for an institution that offers two tracks and carries none is refused at the question, every other answer kept, nothing stored',
	array( $no_track['outcome'], $no_track['stash']['problems'] ?? null, $no_track['stash']['values']['name'] ?? null, $no_track['stash']['values']['institution'] ?? null, isset( $no_track['stash']['values']['track'] ), count( form_regs() ) ),
	array( 'again', array( 'track' => 'track_needed' ), 'Ada Example', 'recINSTITUTION001', false, 0 ) );
ck( 'and the refusal reads Choose a track, or Not sure yet.',
	form_problem_drawn( form_redraw( $no_track ), 'track' ), 'Choose a track, or Not sure yet.' );

$took = form_submit( form_posted( array( 'track' => 'Developer Track' ) ) );
ck( 'a track the institution offers is taken',
	array( $took['outcome'], count( form_regs() ) ),
	array( 'sent', 1 ) );

$taken = track_clean( form_posted( array( 'track' => 'Developer Track' ) ) );
ck( 'the cleaned values hold the posted track and its name',
	array( $taken['problems'], $taken['values']['track'] ?? null, $taken['values']['track_name'] ?? null ),
	array( array(), 'Developer Track', 'Developer Track' ) );

$sure = track_clean( form_posted( array( 'track' => 'not-sure' ) ) );
ck( 'not-sure is taken, its name Not sure yet', array( $sure['problems'], $sure['values']['track'] ?? null, $sure['values']['track_name'] ?? null ), array( array(), 'not-sure', 'Not sure yet' ) );

$named = track_clean( form_posted( array( 'track' => 'In Sensei 50h' ) ) );
ck( 'the name is the Track Builder\'s, not the status', $named['values']['track_name'] ?? null, 'WordPress Credits Program 50h' );

$other = track_clean( form_posted( array( 'track' => 'In Sensei' ) ) );
ck( 'a track the institution does not offer is refused at the question, and none is kept',
	array( $other['problems'], isset( $other['values']['track'] ), isset( $other['values']['track_name'] ) ),
	array( array( 'track' => 'track_not_offered' ), false, false ) );

$other = form_submit( form_posted( array( 'track' => 'In Sensei' ) ) );
$again = form_redraw( $other );
ck( 'the refusal says so and names what to do, nothing is stored, and the page draws the institution\'s own tracks to pick from, every other answer kept',
	array( form_problem_drawn( $again, 'track' ), count( form_regs() ), track_drawn( $again )['values'], track_drawn( $again )['checked'], false !== strpos( $again, 'value="Ada Example"' ) ),
	array( 'Your institution does not offer that track. Choose one of the tracks listed, or Not sure yet.', 1, array( 'In Sensei 50h', 'Developer Track', 'not-sure' ), array(), true ) );

// Every other institution: one track ticked, none, and one of its two no longer run by the site.
foreach ( array( 'one track ticked' => 'recINSTITUTION002', 'none ticked' => 'recINSTITUTION003', 'two ticked, one no longer run' => 'recINSTITUTION006' ) as $name => $id ) {
	$bare = track_clean( form_posted( array( 'institution' => $id ) ) );

	ck( sprintf( 'an institution with %s asks as well: a post without a track is refused at the question', $name ),
		array( $bare['problems'], isset( $bare['values']['track'] ) ), array( array( 'track' => 'track_needed' ), false ) );

	$post = track_clean( form_posted( array( 'institution' => $id, 'track' => 'In Sensei' ) ) );

	ck( sprintf( 'with %s any track a new student can join is taken, kept as its key and its name', $name ),
		array( $post['problems'], $post['values']['track'] ?? null, $post['values']['track_name'] ?? null ),
		array( array(), 'In Sensei', 'WordPress Credits Program 150h' ) );

	$sure = track_clean( form_posted( array( 'institution' => $id, 'track' => 'not-sure' ) ) );

	ck( sprintf( 'with %s Not sure yet is taken, as it always was', $name ),
		array( $sure['problems'], $sure['values']['track'] ?? null, $sure['values']['track_name'] ?? null ),
		array( array(), 'not-sure', 'Not sure yet' ) );
}

// A track the form never drew: one the site does not run, and a value nobody can pick.
foreach ( array( 'Not Run Track', '<b>x</b>', '__proto__' ) as $posted_track ) {
	$closed_track = track_clean( form_posted( array( 'institution' => 'recINSTITUTION003', 'track' => $posted_track ) ) );

	ck( sprintf( 'a track no new student can join (%s) is refused at the question, and none is kept', $posted_track ),
		array( $closed_track['problems'], isset( $closed_track['values']['track'] ) ), array( array( 'track' => 'track_closed' ), false ) );
}

ck( 'an array only a crafted post sends is no answer', track_clean( form_posted( array( 'track' => array( 'Developer Track' ) ) ) )['problems'], array( 'track' => 'track_needed' ) );

$closed_track = form_redraw( form_submit( form_posted( array( 'institution' => 'recINSTITUTION003', 'track' => 'Not Run Track' ) ) ) );
ck( 'and that refusal names what to do too, over every track a new student can join',
	array( form_problem_drawn( $closed_track, 'track' ), track_drawn( $closed_track )['values'] ),
	array( 'New students cannot join that track now. Choose one of the tracks listed, or Not sure yet.', array( 'In Sensei', 'In Sensei 50h', 'Designer Track', 'Developer Track', 'not-sure' ) ) );

// The institution forgotten: the track picked on the first page is kept, for the page that asks for the institution.
$no_school = form_submit( form_posted( array( 'institution' => '', 'track' => 'Designer Track' ) ) );
$again     = form_redraw( $no_school );
ck( 'a post without an institution keeps the track picked, and asks for the institution alone',
	array( $no_school['stash']['problems'], track_drawn( $again )['checked'], track_drawn( $again )['values'] ),
	array( array( 'institution' => 'required' ), array( 'Designer Track' ), array( 'In Sensei', 'In Sensei 50h', 'Designer Track', 'Developer Track', 'not-sure' ) ) );
ck( 'and one with neither asks for both at once',
	form_submit( form_posted( array( 'institution' => '' ) ) )['stash']['problems'], array( 'track' => 'track_needed', 'institution' => 'required' ) );

track_world( array( 'In Sensei 50h', 'Designer Track', 'Developer Track' ) );
$before = track_clean( form_posted( array( 'track' => 'Developer Track' ) ) );
$GLOBALS['filtered']['wpcpm_program_labels'] = static function () {
	return array( 'In Sensei 50h' => 'WordPress Credits Program 50h', 'Designer Track' => 'Designer Track' );
};
$gone = track_clean( form_posted( array( 'track' => 'Developer Track' ) ) );
ck( 'a status the institution held, unpublished by the site since the page was drawn, is refused at the question, never taken stale',
	array( $before['problems'], $gone['problems'], isset( $gone['values']['track'] ) ), array( array(), array( 'track' => 'track_closed' ), false ) );
$GLOBALS['filtered']['wpcpm_program_labels'] = 'track_labels';

// The page.
track_world();
$page = WPCPM_Student_Registration_Form::render();

ck( 'the form carries every track once, by status and name in the Track Builder\'s order, and the statuses of each institution with a list of its own, no other institution\'s',
	1 === preg_match( '#<form[^>]* data-wpcpm-tracks="([^"]*)"#', $page, $map ) ? html_entity_decode( $map[1], ENT_QUOTES ) : null,
	'{"all":[["In Sensei","WordPress Credits Program 150h"],["In Sensei 50h","WordPress Credits Program 50h"],["Designer Track","Designer Track"],["Developer Track","Developer Track"]],"only":[],"own":{"recINSTITUTION001":["In Sensei 50h","Developer Track"]}}' );

$drawn = track_drawn( $page );

ck( 'a fresh form asks the question at once, open, so a student without a script answers it on the first page: every track a new student can join, then Not sure yet, none picked for them',
	array( false === strpos( $drawn['tag'], ' hidden' ) && false === strpos( $drawn['tag'], ' disabled' ), $drawn['values'], $drawn['words'], $drawn['checked'] ),
	array(
		true,
		array( 'In Sensei', 'In Sensei 50h', 'Designer Track', 'Developer Track', 'not-sure' ),
		array( 'WordPress Credits Program 150h', 'WordPress Credits Program 50h', 'Designer Track', 'Developer Track', 'Not sure yet' ),
		array(),
	) );
ck( 'tied to the institution\'s select by name, with its legend marked Required, its help tied to the group, and every radio required',
	array(
		false !== strpos( $drawn['tag'], ' data-wpcpm-tracks-for="wpcpm_student_registration[institution]"' ),
		false !== strpos( $page, '<legend>Which track would you like to join? <span class="wpcpm-field__required">Required</span></legend>' ),
		false !== strpos( $page, 'id="wpcpm-student-registration-track-help">Your choice is a wish: an Administrator decides. Not sure yet is a fine answer.</span>' ),
		false !== strpos( $drawn['tag'], 'aria-describedby="wpcpm-student-registration-track-help"' ),
		preg_match_all( '#type="radio"[^>]* required="required"#', $page ),
	),
	array( true, true, true, true, 5 ) );
ck( 'the wrapper sits straight after the study, before the tutor',
	1 === preg_match( '#wpcpm-student-registration-study.*?wpcpm-field--track.*?wpcpm-student-registration-tutor#s', $page ), true );

$bounced = form_submit( form_posted( array( 'name' => '', 'track' => 'In Sensei' ) ) );
$again   = form_redraw( $bounced );
$wrap    = 1 === preg_match( '#<fieldset[^>]*wpcpm-field--track[^>]*>#', $again, $found ) ? $found[0] : '';

ck( 'a redraw whose institution has two tracks ticked draws those two and Not sure yet as radios',
	array( false === strpos( $wrap, ' hidden' ) && false === strpos( $wrap, ' disabled' ), track_drawn( $again )['values'], track_drawn( $again )['words'] ),
	array( true, array( 'In Sensei 50h', 'Developer Track', 'not-sure' ), array( 'WordPress Credits Program 50h', 'Developer Track', 'Not sure yet' ) ) );
ck( 'and a track the institution does not offer comes back with nothing checked',
	preg_match_all( '#type="radio"[^>]*? checked#', $again ), 0 );

$bounced = form_submit( form_posted( array( 'name' => '', 'track' => 'not-sure' ) ) );
$again   = form_redraw( $bounced );
ck( 'the posted track is checked on the redraw, and no other',
	preg_match_all( '#<input type="radio" name="wpcpm_student_registration\[track\]" value="([^"]*)"[^>]*? checked#', $again, $checked ) ? $checked[1] : array(),
	array( 'not-sure' ) );

$bounced = form_submit( form_posted() );
$again   = form_redraw( $bounced );
ck( 'a track refused is drawn with its sentence under the radios, the group described by its help and its problem',
	array(
		false !== strpos( $again, 'id="wpcpm-student-registration-track-problem">Choose a track, or Not sure yet.</span>' ),
		1 === preg_match( '#<fieldset[^>]*wpcpm-field--track[^>]*aria-describedby="wpcpm-student-registration-track-help wpcpm-student-registration-track-problem"#', $again ),
	),
	array( true, true ) );

foreach ( array( 'one track ticked' => 'recINSTITUTION002', 'none ticked' => 'recINSTITUTION003', 'two ticked, one no longer run' => 'recINSTITUTION006' ) as $name => $id ) {
	$drawn = track_drawn( form_redraw( form_submit( form_posted( array( 'institution' => $id, 'name' => '', 'track' => 'Designer Track' ) ) ) ) );

	ck( sprintf( 'a redraw whose institution has %s draws every track a new student can join, the one picked still picked', $name ),
		array( $drawn['values'], $drawn['checked'] ),
		array( array( 'In Sensei', 'In Sensei 50h', 'Designer Track', 'Developer Track', 'not-sure' ), array( 'Designer Track' ) ) );
}

// What is stored at an institution with none ticked: the two answers every reader of a registration reads.
foreach ( array( 'Designer Track' => 'Designer Track', 'In Sensei' => 'WordPress Credits Program 150h', 'not-sure' => 'Not sure yet' ) as $key => $words ) {
	track_world();
	form_submit( form_posted( array( 'institution' => 'recINSTITUTION003', 'track' => $key ) ) );
	$kept = form_only() ? WPCPM_Student_Registration::fields_of( form_only() ) : array();
	ck( sprintf( 'a registration from an institution with none ticked is stored with its answer (%s) as its key and its words, as one from an institution that asked was', $key ),
		array( $kept['track'] ?? null, $kept['track_name'] ?? null ), array( $key, $words ) );
}

// A form drawn before 1.123.162 at an institution that asked nothing then: it posts no track.
track_world();
$old_form = form_submit( form_posted( array( 'institution' => 'recINSTITUTION003' ) ) );
$again    = form_redraw( $old_form );
ck( 'a form drawn before the question was asked everywhere comes back with the question as its one problem, nothing stored',
	array( $old_form['outcome'], $old_form['stash']['problems'], form_problem_drawn( $again, 'track' ), count( form_regs() ) ),
	array( 'again', array( 'track' => 'track_needed' ), 'Choose a track, or Not sure yet.', 0 ) );
ck( 'and with everything the student typed, picked and ticked',
	array_map(
		static function ( $html ) use ( $again ) {
			return substr_count( $again, $html );
		},
		array(
			'value="Ada Example"', 'value="ada@example.test"', '<option value="recINSTITUTION003" selected=\'selected\'>', '<option value="Technology &amp; Engineering" selected=\'selected\'>',
			'value="Tutor Example"', 'value="tutor@example.test"', 'value="2026-12-01"', 'value="2027-03-31"', 'value="150.6"', 'value="English" checked="checked"', 'value="Polish" checked="checked"',
			'<option value="English" selected=\'selected\'>', '>Large text.</textarea>', 'name="wpcpm_student_registration[english]" value="1" checked="checked"', 'name="wpcpm_student_registration[consent]" value="1" checked="checked"',
		)
	),
	array_fill( 0, 15, 1 ) );

track_world();
$GLOBALS['record_reads'] = array();
$page = WPCPM_Student_Registration_Form::render();
ck( 'drawing the form reads the offered institutions\' records in one bulk read, not one for each',
	array( count( $GLOBALS['record_reads'] ), count( $GLOBALS['record_reads'][0] ?? array() ) > 1 ),
	array( 1, true ) );

// Two institutions with a list of their own: each name once in what the script reads.
$GLOBALS['records']['recINSTITUTION002'] = array( WPCPM_Institution_Tracks::RECORD_KEY => array( 'In Sensei 50h', 'Designer Track' ) );
$page = WPCPM_Student_Registration_Form::render();
preg_match( '#<form[^>]* data-wpcpm-tracks="([^"]*)"#', $page, $map );
ck( 'a second institution with a list of its own adds its statuses, and no track\'s name a second time',
	array( array_keys( json_decode( html_entity_decode( $map[1] ?? '', ENT_QUOTES ), true )['own'] ?? array() ), substr_count( $map[1] ?? '', 'WordPress Credits Program 50h' ) ),
	array( array( 'recINSTITUTION001', 'recINSTITUTION002' ), 1 ) );

$GLOBALS['records'] = array();
$page = WPCPM_Student_Registration_Form::render();
ck( 'with no institution holding a list of its own the question is drawn all the same, with every track and nothing for the script',
	array( track_drawn( $page )['values'], false !== strpos( $page, ' data-wpcpm-tracks="' ) ),
	array( array( 'In Sensei', 'In Sensei 50h', 'Designer Track', 'Developer Track', 'not-sure' ), false ) );

// A track for ticked schools only: the Designer Track, ticked at no school, then as the one ticked track of a school.
$GLOBALS['live_tracks'] = array( 'Designer Track' => array( 'key' => 'design', 'post' => 903 ), 'Developer Track' => array( 'key' => 'dev', 'post' => 904 ) );
$three                  = array( 'In Sensei', 'In Sensei 50h', 'Developer Track', 'not-sure' );
$script                 = static function ( $page ) { return 1 === preg_match( '#<form[^>]* data-wpcpm-tracks="([^"]*)"#', $page, $map ) ? json_decode( html_entity_decode( $map[1], ENT_QUOTES ), true ) : null; };

track_world();
update_option( WPCPM_Track_Choice::OPTION, array( 903 ), false );
$page = WPCPM_Student_Registration_Form::render();
ck( 'a track for ticked schools only, ticked nowhere, is nowhere on a fresh form: not among the radios, and not in what the script reads',
	array( track_drawn( $page )['values'], strpos( $page, 'Designer Track' ) ), array( $three, false ) );

$GLOBALS['records']['recINSTITUTION003'] = array( WPCPM_Institution_Tracks::RECORD_KEY => array( 'Designer Track' ) );
$page = WPCPM_Student_Registration_Form::render();
ck( 'ticked at one school, a fresh form still does not show it, and tells the script which school does',
	array( track_drawn( $page )['values'], $script( $page )['only'] ?? null, $script( $page )['own'] ?? null, array_column( $script( $page )['all'] ?? array(), 0 ) ),
	array( $three, array( 'Designer Track' ), array( 'recINSTITUTION001' => array( 'In Sensei 50h', 'Developer Track' ), 'recINSTITUTION003' => array( 'In Sensei', 'In Sensei 50h', 'Designer Track', 'Developer Track' ) ), array( 'In Sensei', 'In Sensei 50h', 'Designer Track', 'Developer Track' ) ) );

$at_it = track_clean( form_posted( array( 'institution' => 'recINSTITUTION003', 'track' => 'Designer Track' ) ) );
$drawn = track_drawn( form_redraw( form_submit( form_posted( array( 'institution' => 'recINSTITUTION003', 'name' => '', 'track' => 'Designer Track' ) ) ) ) );
ck( 'a student there can choose it, and any track that is for every school',
	array( $at_it['problems'], $at_it['values']['track'] ?? null, $drawn['values'], $drawn['checked'], track_clean( form_posted( array( 'institution' => 'recINSTITUTION003', 'track' => 'In Sensei' ) ) )['problems'] ),
	array( array(), 'Designer Track', array( 'In Sensei', 'In Sensei 50h', 'Designer Track', 'Developer Track', 'not-sure' ), array( 'Designer Track' ), array() ) );

foreach ( array( 'two others ticked' => 'recINSTITUTION001', 'one other ticked' => 'recINSTITUTION002' ) as $name => $id ) {
	$refused = form_submit( form_posted( array( 'institution' => $id, 'track' => 'Designer Track' ) ) );
	$again   = form_redraw( $refused );

	ck( sprintf( 'posted from a school with %s it is refused as a track the school does not offer, and is not among the ones to pick from', $name ),
		array( $refused['stash']['problems'] ?? null, form_problem_drawn( $again, 'track' ), in_array( 'Designer Track', track_drawn( $again )['values'], true ), track_drawn( $again )['checked'] ),
		array( array( 'track' => 'track_not_offered' ), 'Your institution does not offer that track. Choose one of the tracks listed, or Not sure yet.', false, array() ) );
}

$unnamed = form_submit( form_posted( array( 'institution' => '', 'track' => 'Designer Track' ) ) );
ck( 'posted with no institution it is not said to be missing at theirs: the form asks for the institution first',
	array( $unnamed['stash']['problems'] ?? null, form_problem_drawn( form_redraw( $unnamed ), 'track' ) ),
	array( array( 'track' => 'track_before_school', 'institution' => 'required' ), 'Pick your institution first, then choose a track, or Not sure yet.' ) );

// Once the school itself has answered (1.123.165), its list is complete, one track included; the Designer Track is still
// for ticked schools only. One school of each kind, all on one page.
track_world();
update_option( WPCPM_Track_Choice::OPTION, array( 903 ), false );
$said_so            = static function ( array $tracks ) { return array( WPCPM_Institution_Tracks::RECORD_KEY => $tracks, WPCPM_Institution_Tracks::SAID_KEY => array( 'by' => 'school', 'on' => '2026-12-31', 'answered' => true ) ); };
$ticked_there       = static function ( array $tracks ) { return array( WPCPM_Institution_Tracks::RECORD_KEY => $tracks ); };
$at_schools         = static function ( array $records ) use ( $script ) {
	$out = array();
	foreach ( $records as $kind => $record ) {
		$GLOBALS['records'] = array( 'recINSTITUTION003' => $record );
		$map                = $script( WPCPM_Student_Registration_Form::render() );
		$redrawn            = track_drawn( form_redraw( form_submit( form_posted( array( 'institution' => 'recINSTITUTION003', 'name' => '', 'track' => 'not-sure' ) ) ) ) );
		$taken              = array();
		foreach ( array( 'In Sensei', 'In Sensei 50h', 'Designer Track', 'Developer Track', 'not-sure' ) as $track ) {
			if ( ! isset( track_clean( form_posted( array( 'institution' => 'recINSTITUTION003', 'track' => $track ) ) )['problems']['track'] ) ) { $taken[] = $track; }
		}
		// What the server draws once the school is known, what the script draws as it is picked, and what the check takes.
		$own          = $map['own']['recINSTITUTION003'] ?? null;
		$out[ $kind ] = array( $redrawn['values'], array_merge( null === $own ? array( 'In Sensei', 'In Sensei 50h', 'Developer Track' ) : $own, array( 'not-sure' ) ), $taken );
	}
	return $out;
};
ck( 'the form, its script and its check agree, for a school with no answer, one ticked, two ticked, and one or two said by the school, with a track for ticked schools only among them',
	$at_schools(
		array(
			'nothing ticked'                     => array(),
			'one ticked by an Administrator'     => $ticked_there( array( 'In Sensei' ) ),
			'the ticked-only one, by an Administrator' => $ticked_there( array( 'Designer Track' ) ),
			'two ticked by an Administrator'     => $ticked_there( array( 'In Sensei', 'Designer Track' ) ),
			'one said by the school'             => $said_so( array( 'In Sensei' ) ),
			'the ticked-only one, by the school' => $said_so( array( 'Designer Track' ) ),
			'two said by the school'             => $said_so( array( 'Designer Track', 'Developer Track' ) ),
		)
	),
	array_map(
		static function ( $list ) { return array_fill( 0, 3, array_merge( $list, array( 'not-sure' ) ) ); },
		array(
			'nothing ticked'                     => array( 'In Sensei', 'In Sensei 50h', 'Developer Track' ),
			'one ticked by an Administrator'     => array( 'In Sensei', 'In Sensei 50h', 'Developer Track' ),
			'the ticked-only one, by an Administrator' => array( 'In Sensei', 'In Sensei 50h', 'Designer Track', 'Developer Track' ),
			'two ticked by an Administrator'     => array( 'In Sensei', 'Designer Track' ),
			'one said by the school'             => array( 'In Sensei' ),
			'the ticked-only one, by the school' => array( 'Designer Track' ),
			'two said by the school'             => array( 'Designer Track', 'Developer Track' ),
		)
	) );
$GLOBALS['records'] = array( 'recINSTITUTION003' => $said_so( array( 'In Sensei' ) ) );
$refused            = form_submit( form_posted( array( 'institution' => 'recINSTITUTION003', 'track' => 'Developer Track' ) ) );
ck( 'a track the school did not say, picked on the first page without a script, is refused at the question, with the school\'s own to pick from',
	array( $refused['stash']['problems'] ?? null, form_problem_drawn( form_redraw( $refused ), 'track' ), track_drawn( form_redraw( $refused ) )['values'] ),
	array( array( 'track' => 'track_not_offered' ), 'Your institution does not offer that track. Choose one of the tracks listed, or Not sure yet.', array( 'In Sensei', 'not-sure' ) ) );
track_world();
$GLOBALS['records']['recINSTITUTION003'] = $said_so( array( 'In Sensei' ) );
$GLOBALS['record_reads']                 = array();
WPCPM_Student_Registration_Form::render();
ck( 'and the form still reads the schools once', count( $GLOBALS['record_reads'] ), 1 );

// At how many schools it is ticked, as the track's page tells an Administrator: the schools a visitor is offered.
track_world();
$GLOBALS['uid']    = 1;
$GLOBALS['manage'] = array( 1 );
$ticked            = static function ( array $ids ) {
	$GLOBALS['records'] = array_fill_keys( $ids, array( WPCPM_Institution_Tracks::RECORD_KEY => array( 'Designer Track' ) ) );
	return WPCPM_Student_Registration_Form::ticked_at( 'Designer Track' );
};
ck( 'a track is counted at each school the form offers that has it ticked: none, one or more',
	array( $ticked( array() ), $ticked( array( 'recINSTITUTION003' ) ), $ticked( array( 'recINSTITUTION001', 'recINSTITUTION002', 'recINSTITUTION003' ) ) ), array( 0, 1, 3 ) );
ck( 'not at the test institution, which this Administrator is offered and a visitor is not, nor at a school in another stage',
	array( isset( WPCPM_Student_Registration_Form::institutions()['recINSTITUTION005'] ), $ticked( array( 'recINSTITUTION004', 'recINSTITUTION005' ) ) ), array( true, 0 ) );
$GLOBALS['records']['recINSTITUTION001'] = array( WPCPM_Institution_Tracks::RECORD_KEY => array( 'Developer Track' ) );
$GLOBALS['record_reads']                 = array();
ck( 'nor at a school that has another track ticked, and from one read of the records',
	array( WPCPM_Student_Registration_Form::ticked_at( 'Designer Track' ), count( $GLOBALS['record_reads'] ) ), array( 0, 1 ) );
$GLOBALS['uid']    = 0;
$GLOBALS['manage'] = array();

delete_option( WPCPM_Track_Choice::OPTION );
unset( $GLOBALS['live_tracks'] );
$GLOBALS['records'] = array();

// The site runs no track: there is nothing to choose, so nothing is asked. The rest of the suite runs on such a site.
unset( $GLOBALS['filtered']['wpcpm_program_labels'] );
$page = WPCPM_Student_Registration_Form::render();
$bare = track_clean( form_posted( array( 'track' => 'Developer Track' ) ) );
ck( 'on a site that runs no track the question is not drawn, and a post is taken without one',
	array( false !== strpos( $page, 'wpcpm-field--track' ), $bare['problems'], isset( $bare['values']['track'] ) ),
	array( false, array(), false ) );

$js = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/js/forms.js' );
ck( 'the forms script documents its track hook in the header list and reads both data attributes',
	array( 1 === preg_match( '#^ \* - `data-wpcpm-tracks`#m', $js ), false !== strpos( $js, 'data-wpcpm-tracks-for' ) ),
	array( true, true ) );

echo "\n--- The thank-you, and the page's other words ---\n";

$thanks_said = 'Thank you. We have received your registration and will email you at the address you gave.';
$thanks_html = '<div class="wpcpm-application is-sent"><div class="wpcpm-application__done"><h3>' . esc_html( $thanks_said ) . '</h3><p>If you have a question about your registration, write to <a href="mailto:education@wordpressfoundation.org">education@wordpressfoundation.org</a>.</p></div></div>';
$outcomes    = WPCPM_Student_Registration_Form::outcomes();

ck( 'the outcomes beside closed, in the words the design gives and the mentor form\'s for the three it shares, and the two of a link that confirms an address after them',
	array( $outcomes['lost'][1], $outcomes['closed'][1], $outcomes['stale'][1], $outcomes['expired'][1], $outcomes['busy'][1] === WPCPM_Form_Stash::outcomes()['busy'][1], array_keys( $outcomes ) ),
	array(
		'Something went wrong at our end and the registration was not saved. Try once more.',
		'Student registrations through this form are closed for now.',
		'This form had been open for a long time, so it was not sent. Your answers are still here: please send it again.',
		'This form had been open for a while and could not be sent. Your answers are still here: please send it again.',
		true,
		// A refused send says no sentence since 1.123.58: the summary of its problems says it.
		array( 'busy', 'busy-kept', 'busy-unkept', 'stash-gone', 'stale', 'expired', 'lost', 'closed', 'link-ended', 'link-busy' ),
	) );

form_world();
$_GET = array( WPCPM_Student_Registration_Form::QUERY_OUTCOME => 'sent' );

ck( 'the thank-you is one sentence in one heading, and draws no form', WPCPM_Student_Registration_Form::render(), $thanks_html );

$owner = array();

foreach ( array( 'block' => array( 'WPCPM_Student_Registration_Form', 'render_block' ), 'shortcode' => array( 'WPCPM_Student_Registration_Form', 'render' ) ) as $how => $draw ) {
	$drawn_owner   = call_user_func( $draw, array( 'thanks' => 'Thanks, <b>student</b>: we read every one.' ) );
	$owner[ $how ] = array( false !== strpos( $drawn_owner, '<h3>Thanks, &lt;b&gt;student&lt;/b&gt;: we read every one.</h3>' ), false !== strpos( $drawn_owner, 'We have received your registration' ), false !== strpos( $drawn_owner, '<form' ) );
}

ck( 'the owner\'s thank-you, given to the block or the shortcode, takes the plugin\'s place, escaped', $owner, array_fill_keys( array( 'block', 'shortcode' ), array( true, false, false ) ) );
ck( 'a title given to the block heads the page', 1 === preg_match( '#^<div class="wpcpm-application is-sent"><h2 class="wpcpm-application__title">Join us</h2>#', WPCPM_Student_Registration_Form::render_block( array( 'title' => 'Join us' ) ) ), true );

$_GET = array( WPCPM_Student_Registration_Form::QUERY_OUTCOME => 'unheard-of' );

ck( 'an outcome nobody defined is the plain form', array( false !== strpos( WPCPM_Student_Registration_Form::render(), '<form' ), false !== strpos( WPCPM_Student_Registration_Form::render(), 'wpcpm-application__message' ) ), array( true, false ) );

$_GET = array( WPCPM_Student_Registration_Form::QUERY_OUTCOME => 'busy' );

$time_format = $GLOBALS['opts']['time_format'] ?? null;
unset( $GLOBALS['opts']['time_format'] );
ck( 'with no time format on the site, the hour\'s turn is given as H:i, so the sentence never ends "after ."', 1 === preg_match( '/ after \d\d:00\.$/', WPCPM_Form_Stash::outcomes()['busy'][1] ), true );
if ( null !== $time_format ) {
	$GLOBALS['opts']['time_format'] = $time_format;
}
ck( 'a busy answer says so and draws no form', array( false !== strpos( WPCPM_Student_Registration_Form::render(), 'Too many attempts were made from this connection in this hour' ), false !== strpos( WPCPM_Student_Registration_Form::render(), '<form' ) ), array( true, false ) );

$_GET = array();

echo "\n--- The submit path, in the mentor form's order ---\n";

$source      = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-registration-form.php' );
$submit_path = form_method_body( $source, 'handle_submit' );
$offsets     = array(
	'actor'     => strpos( $submit_path, 'WPCPM_Form_Guard::claim_actor(' ),
	'nonce'     => strpos( $submit_path, 'wp_verify_nonce(' ),
	'closed'    => strpos( $submit_path, 'self::closed_reason()' ),
	'honeypot'  => strpos( $submit_path, 'WPCPM_Form_Guard::honeypot_filled(' ),
	'dwell'     => strpos( $submit_path, 'WPCPM_Form_Guard::check_token(' ),
	'answers'   => strpos( $submit_path, '$cleaned  = self::clean_all(' ),
	'required'  => strpos( $submit_path, 'self::add_required(' ),
	'consent'   => strpos( $submit_path, "self::clean( 'consent'" ),
	'hold'      => strpos( $submit_path, 'WPCPM_Form_Guard::claim_site( self::SITE_HOLD_KEY, self::HOLD_PER_DAY )' ),
	'site'      => strpos( $submit_path, 'WPCPM_Form_Guard::claim_site( self::SITE_KEY, WPCPM_Form_Guard::PER_DAY )' ),
	'store'     => strpos( $submit_path, 'WPCPM_Student_Registration::store(' ),
	'answer'    => ( 1 === preg_match( "/add_action\\(\\s*'shutdown',/", $submit_path, $hung, PREG_OFFSET_CAPTURE ) ) ? $hung[0][1] : false,
);
$in_order    = $offsets;
asort( $in_order );
$after_path  = form_method_body( $source, 'process_after_answer' );

ck( 'the submit path reads in the mentor form\'s order, every one of its twelve steps there, the day\'s 200 claimed before its 40 and the process hung on shutdown last', array( array_keys( $in_order ), in_array( false, $offsets, true ) ), array( array_keys( $offsets ), false ) );
ck( 'and it never runs the process itself: the request answers first', false !== strpos( $submit_path, 'WPCPM_Student_Registration_Process::process(' ), false );
ck( 'what runs on shutdown lets the visitor go first and then processes, in that order', array( (int) strpos( $after_path, 'ignore_user_abort( true )' ) > 0, strpos( $after_path, 'ignore_user_abort( true )' ) < strpos( $after_path, 'call_user_func( $finish )' ), strpos( $after_path, 'call_user_func( $finish )' ) < strpos( $after_path, 'WPCPM_Student_Registration_Process::process(' ) ), array( true, true, true ) );
ck( 'and neither holds a lock of its own when it hands the registration to the process, which takes the address\'s', array( false !== strpos( $submit_path, 'WPCPM_Lock::' ), false !== strpos( $after_path, 'WPCPM_Lock::' ) ), array( false, false ) );
ck( 'the answers are stored as the walk of fields() gives them, the consent never one of them', false !== strpos( $source, "unset( \$values['consent'] );" ), true );

form_world();
$outcomes_first = array();

for ( $i = 0; $i < WPCPM_Student_Registration_Form::PER_HOUR; $i++ ) {
	$outcomes_first[] = form_submit( form_posted(), array( 'nonce' => 'nonce-stale' ) )['outcome'];
}

$busy = form_submit( form_posted( array( 'email' => 'more@example.test' ) ) );

ck( '1. the per-actor ceiling comes first: thirty posts from one address in an hour are all taken, even those whose nonce failed, and the thirty-first is refused and stores nothing',
	array( array_unique( $outcomes_first ), count( $outcomes_first ), $busy['outcome'], count( form_regs() ) ),
	array( array( 'expired' ), 30, 'busy-kept', 0 ) );

form_world();
$expired = form_submit( form_posted(), array( 'nonce' => 'nonce-stale' ) );

ck( '2. a nonce that fails stores nothing and hands back every answer, the tick it was sent with among them', array( $expired['outcome'], count( form_regs() ), $expired['stash']['values']['name'] ?? null, $expired['stash']['values']['hours'] ?? null, $expired['stash']['values']['consent'] ?? null ), array( 'expired', 0, 'Ada Example', '150.6', true ) );

form_world();
$GLOBALS['settings']['student_registrations_enabled'] = false;

ck( '3. with the switch off, a post is closed and stores nothing', array( form_submit( form_posted() )['outcome'], count( form_regs() ), count( $GLOBALS['sent'] ) ), array( 'closed', 0, 0 ) );

form_world();
$honey = form_submit( form_posted(), array( 'honeypot' => 'https://spam.example.test' ) );

ck( '4. the honeypot files the registration as spam, says sent, asks Airtable nothing and mails nobody',
	array( $honey['outcome'], form_only_state(), count( $GLOBALS['sent'] ), count( $GLOBALS['mail'] ) ),
	array( 'sent', array( 'spam', array( 'honeypot' ) ), 0, 0 ) );

form_world();
$honey_blank = form_submit( form_posted( array( 'name' => '', 'languages' => array() ) ), array( 'honeypot' => 'https://spam.example.test' ) );

ck( '   and before requiredness: a honeypot post with blank answers is stored as spam, not sent back to be finished', array( $honey_blank['outcome'], form_only_state() ), array( 'sent', array( 'spam', array( 'honeypot' ) ) ) );

form_world();
form_submit( form_posted( array( 'name' => '=HYPERLINK("x")', 'tutor' => '+Tutor' ) ), array( 'honeypot' => 'https://spam.example.test' ) );
$spam_all = form_only() ? json_encode( $GLOBALS['pmeta'][ form_only()->ID ] ) : '';

ck( '   and a spam registration stores no refused typing, only the answers that were cleaned', array( false !== strpos( $spam_all, 'HYPERLINK' ), false !== strpos( $spam_all, 'Tutor"' ), false !== strpos( $spam_all, 'ada@example.test' ) ), array( false, false, true ) );

form_world();
$stale = form_submit( form_posted(), array( 'token' => form_token( 13 * HOUR_IN_SECONDS ) ) );

ck( '5. a stale token bounces with the answers, storing nothing', array( $stale['outcome'], count( form_regs() ), $stale['stash']['values']['name'] ?? null ), array( 'stale', 0, 'Ada Example' ) );

$fast = form_submit( form_posted(), array( 'token' => form_token( 1 ) ) );

ck( '   a token seconds old is taken all the same, marked dwell-fast, and processed once the answer has gone',
	array( $fast['outcome'], form_only_state(), form_answered(), form_only_state(), mail_log() ),
	array( 'sent', array( 'waiting', array( 'dwell-fast' ) ), 1, array( 'written', array( 'dwell-fast' ) ), array( 'student-registration-received to ada@example.test' ) ) );

form_world();
$forged = form_submit( form_posted(), array( 'token' => '1.abc.forged' ) );

ck( '   a token this site never signed is spam: stored, says sent, no request, no email', array( $forged['outcome'], form_only_state(), count( $GLOBALS['sent'] ), count( $GLOBALS['mail'] ) ), array( 'sent', array( 'spam', array( 'dwell' ) ), 0, 0 ) );

form_world();

foreach ( array( null, '0', 'yes', '' ) as $tick ) {
	$refused = form_submit( form_posted( array( 'consent' => $tick ) ) );

	ck( sprintf( '8. the privacy tick %s refuses the whole submission, marked at the box, and stores nothing, not even as spam', var_export( $tick, true ) ), array( $refused['outcome'], $refused['stash']['problems'] ?? null, count( form_regs() ) ), array( 'again', array( 'consent' => 'consent' ), 0 ) );
}

form_world();
$again = form_submit( form_posted( array( 'name' => '', 'english' => null, 'languages' => array(), 'institution' => 'nonsense' ) ) );
$wrong = $again['stash']['problems'] ?? array();
ksort( $wrong );

ck( '7 and 8. a refused answer, a blank one and an unticked declaration come back marked, with the rest of the answers, and nothing is stored',
	array( $again['outcome'], $wrong, $again['stash']['values']['email'] ?? null, isset( $again['stash']['values']['institution_name'] ), count( form_regs() ) ),
	array( 'again', array( 'english' => 'unticked', 'institution' => 'bad_choice', 'languages' => 'required', 'name' => 'required' ), 'ada@example.test', false, 0 ) );

form_world();
$good = form_submit( form_posted() );
$reg  = form_only();

ck( '11. the page answers first: at the redirect the registration is stored waiting, no request has gone to Airtable, nobody is mailed, and one callback waits on shutdown',
	array( $good['outcome'], form_only_state(), $GLOBALS['sent'], $GLOBALS['mail'], count( isset( $GLOBALS['hooks']['shutdown'] ) ? $GLOBALS['hooks']['shutdown'] : array() ), $GLOBALS['finished'] ),
	array( 'sent', array( 'waiting', array() ), array(), array(), 1, array() ) );

$answered = form_answered();

ck( '   and on shutdown, with an early finish to hand, the visitor is let go first and the process runs after: the connection ends with the abort ignored, no request made and nothing settled',
	array( $answered, $GLOBALS['finished'] ),
	array( 1, array( array( 'abort ignored' => true, 'requests' => 0, 'mail' => 0, 'states' => array( 'waiting' ) ) ) ) );

ck( '12. a good one is stored with the answers the walk of fields() gives, the institution\'s name beside its ID, the hours as one dot decimal, the declaration true and the privacy tick no value',
	$reg ? WPCPM_Student_Registration::fields_of( $reg ) : null,
	array(
		'name'             => 'Ada Example',
		'email'            => 'ada@example.test',
		'institution'      => 'recINSTITUTION001',
		'institution_name' => 'Example University',
		'study'            => 'Technology & Engineering',
		'tutor'            => 'Tutor Example',
		'tutor_email'      => 'tutor@example.test',
		'start'            => '2026-12-01',
		'end'              => '2027-03-31',
		'hours'            => '150.6',
		'languages'        => array( 'English', 'Polish' ),
		'preferred'        => 'English',
		'access'           => 'Large text.',
		'english'          => true,
	) );
ck( '   then written through the process: one row created, the received email sent, and the page said sent with nothing stashed',
	array( $good['outcome'], $good['stash'], $reg ? WPCPM_Student_Registration::state_of( $reg ) : null, requests( 'POST' ), mail_log(), $reg ? reg_outcome( $reg->ID )['record'] : null ),
	array( 'sent', array( 'outcome' => 'sent' ), 'written', 1, array( 'student-registration-received to ada@example.test' ), 'recSTUDENTROW0001' ) );

$evidence = $reg ? WPCPM_Student_Registration::consent_of( $reg ) : array();

ck( '   with the consent evidence: the sentence agreed to, the policy\'s address, the time and the truncated address',
	array( $evidence['sentence'] ?? null, $evidence['url'] ?? null, abs( ( $evidence['at'] ?? 0 ) - time() ) < 5, $evidence['ip'] ?? null ),
	array( 'By clicking this checkbox, you understand that your information will be used in accordance with our Privacy Policy (https://wordpress.org/about/privacy/).', 'https://wordpress.org/about/privacy/', true, '203.0.113.0' ) );

echo "\n--- Review focus 4 and 5 ---\n";

form_world();

for ( $i = 0; $i < WPCPM_Form_Guard::PER_DAY; $i++ ) {
	WPCPM_Ceiling::claim( WPCPM_Student_Registration_Form::SITE_KEY, WPCPM_Form_Guard::PER_DAY, DAY_IN_SECONDS );
}

$degraded = form_submit( form_posted() );

ck( 'the site\'s day spent: the registration is stored waiting with site-ceiling, nothing waits on shutdown, no request goes to Airtable, no email, and the page says sent',
	array( $degraded['outcome'], form_only_state(), form_answered(), count( $GLOBALS['sent'] ), count( $GLOBALS['mail'] ) ),
	array( 'sent', array( 'waiting', array( 'site-ceiling' ) ), 0, 0, 0 ) );

echo "\n--- The page answers first, and the second daily limit ---\n";

ck( 'the second daily limit: 200 registrations a day, under its own key', array( WPCPM_Student_Registration_Form::HOLD_PER_DAY, WPCPM_Student_Registration_Form::SITE_HOLD_KEY ), array( 200, 'student-register-hold' ) );

/** Spend part of the day's two ceilings, as so many registrations before this one would have. */
$spend = static function ( $hold, $site ) {
	for ( $i = 0; $i < $hold; $i++ ) {
		WPCPM_Ceiling::claim( WPCPM_Student_Registration_Form::SITE_HOLD_KEY, WPCPM_Student_Registration_Form::HOLD_PER_DAY, DAY_IN_SECONDS );
	}

	for ( $i = 0; $i < $site; $i++ ) {
		WPCPM_Ceiling::claim( WPCPM_Student_Registration_Form::SITE_KEY, WPCPM_Form_Guard::PER_DAY, DAY_IN_SECONDS );
	}
};

$within = array();

foreach ( array( 40, 120, 199 ) as $before ) {
	form_world();
	$spend( $before, 40 );

	$landed = form_submit( form_posted() );

	$within[ $before + 1 ] = array( $landed['outcome'], form_only_state(), form_answered(), count( $GLOBALS['sent'] ) );
}

ck( 'the 41st to the 200th of a day still wait for the hourly job as today: waiting with site-ceiling and not held, nothing on shutdown, no request',
	$within,
	array_fill_keys( array( 41, 121, 200 ), array( 'sent', array( 'waiting', array( 'site-ceiling' ) ), 0, 0 ) ) );

form_world();
$spend( 200, 40 );

$held_landed = form_submit( form_posted() );

ck( 'the 201st of a day is still taken: stored waiting and held, nothing on shutdown, no request, no email, and the student sees the same thank-you',
	array( $held_landed['outcome'], $held_landed['stash'], form_only_state(), form_answered(), $GLOBALS['sent'], $GLOBALS['mail'], form_redraw( $held_landed ) === $thanks_html ),
	array( 'sent', array( 'outcome' => 'sent' ), array( 'waiting', array( 'held', 'site-ceiling' ) ), 0, array(), array(), true ) );

$run = WPCPM_Student_Registration_Process::run_hourly( $T );

ck( '   and the hourly job leaves it held for an Administrator', array( $run['tried'], form_only_state(), $GLOBALS['sent'] ), array( 0, array( 'waiting', array( 'held', 'site-ceiling' ) ), array() ) );

form_world();
$spend( 199, 40 );

form_submit( form_posted( array( 'email' => 'bot@example.test' ) ), array( 'honeypot' => 'https://spam.example.test' ) );
$after_spam = form_submit( form_posted() );
$regs       = form_regs();

ck( 'spam claims none of the 200: after 199 and a spam one, the next is the 200th, and is not held',
	array( $after_spam['outcome'], array_map( 'WPCPM_Student_Registration::state_of', $regs ), array_map( 'WPCPM_Student_Registration::signals_of', $regs ) ),
	array( 'sent', array( 'spam', 'waiting' ), array( array( 'honeypot', 'site-ceiling' ), array( 'site-ceiling' ) ) ) );

form_world();
WPCPM_Student_Registration_Form::for_tests( false );

$no_early = form_submit( form_posted() );

ck( 'on a server that cannot finish the answer early, the callback on shutdown does nothing: the registration stays waiting, with no request and no email',
	array( $no_early['outcome'], form_answered(), $GLOBALS['finished'], form_only_state(), $GLOBALS['sent'], $GLOBALS['mail'] ),
	array( 'sent', 1, array(), array( 'waiting', array() ), array(), array() ) );

$run = WPCPM_Student_Registration_Process::run_hourly( $T );

ck( '   and the next hourly run writes it, with the received email',
	array( $run['tried'], $run['written'], form_only_state(), requests( 'POST' ), mail_log() ),
	array( 1, 1, array( 'written', array() ), 1, array( 'student-registration-received to ada@example.test' ) ) );

form_world();
$page_before = WPCPM_Student_Registration_Form::render();
$index       = form_institutions();

$index['recINSTITUTION001']['stage'] = 'Pipeline';

update_option( WPCPM_Institutions_Index::OPT_NAME, array( 'v' => WPCPM_Institutions_Index::VERSION, 'read' => 1700000000, 'rows' => $index ) );

$moved  = form_submit( form_posted() );
$values = $moved['stash']['values'] ?? array();

ck( 'an institution moved off the stages ticked between the draw and the post: again, the institution refused, every other answer kept, nothing stored',
	array( false !== strpos( $page_before, 'value="recINSTITUTION001"' ), $moved['outcome'], $moved['stash']['problems'] ?? null, isset( $values['institution'] ), $values['name'] ?? null, $values['email'] ?? null, $values['study'] ?? null, $values['hours'] ?? null, count( form_regs() ) ),
	array( true, 'again', array( 'institution' => 'bad_choice' ), false, 'Ada Example', 'ada@example.test', 'Technology & Engineering', '150.6', 0 ) );

echo "\n--- The same page on every path ---\n";

$paths = array(
	'a new student, written' => array(
		static function () {},
		'written', 1,
	),
	'an account with the address' => array(
		static function () {
			an_account( 79, 'Ada Account', 'ada@example.test', array( 'wpcpm_student' ) );
		},
		'account', 0,
	),
	'an address already registered' => array(
		static function () {
			global $consent;

			$first = WPCPM_Student_Registration::store( stored_answers(), 'waiting', array(), $consent );
			WPCPM_Student_Registration::set_state( $first, 'written' );
		},
		'already', 0,
	),
	'Airtable down' => array(
		static function () {
			airtable_down();
		},
		'waiting', 0,
	),
	'spam' => array(
		static function () {
			$GLOBALS['honeypot_post'] = 'https://spam.example.test';
		},
		'spam', 0,
	),
	'the address\'s lock held' => array(
		static function () {
			$GLOBALS['opts'][ WPCPM_Student_Registration::lock_name( 'ada@example.test' ) ] = (string) ( time() + 300 );
		},
		'waiting', 0,
	),
);
$landings   = array();
$at_answer  = array();
$states     = array();

foreach ( $paths as $case => $path ) {
	form_world();
	unset( $GLOBALS['honeypot_post'] );
	$path[0]();

	$landed = form_submit( form_posted(), array( 'honeypot' => isset( $GLOBALS['honeypot_post'] ) ? $GLOBALS['honeypot_post'] : '' ) );
	$regs   = form_regs();
	$last   = $regs ? $regs[ count( $regs ) - 1 ] : null;

	$landings[ $case ]  = array( $landed['outcome'], $landed['stash'], false === strpos( $landed['url'], WPCPM_Student_Registration_Form::QUERY_STASH . '=' ), form_redraw( $landed ) === $thanks_html );
	$at_answer[ $case ] = array( count( $GLOBALS['sent'] ), count( $GLOBALS['mail'] ), $last ? WPCPM_Student_Registration::state_of( $last ) : null, form_answered() );
	$states[ $case ]    = array( $last ? WPCPM_Student_Registration::state_of( $last ) : null, requests( 'POST' ) );
}

ck( 'account, already, written, waiting, spam and a held address lock each land on the same bare answer, with no stash, and the page draws the same thank-you',
	$landings, array_fill_keys( array_keys( $paths ), array( 'sent', array( 'outcome' => 'sent' ), true, true ) ) );
ck( 'and on every path the redirect is issued before any request to Airtable and any email, the registration stored as waiting (spam as spam), with the process waiting on shutdown for all but spam',
	$at_answer,
	array(
		'a new student, written'        => array( 0, 0, 'waiting', 1 ),
		'an account with the address'   => array( 0, 0, 'waiting', 1 ),
		'an address already registered' => array( 0, 0, 'waiting', 1 ),
		'Airtable down'                 => array( 0, 0, 'waiting', 1 ),
		'spam'                          => array( 0, 0, 'spam', 0 ),
		'the address\'s lock held'      => array( 0, 0, 'waiting', 1 ),
	) );
ck( 'while what became of each once the answer had gone is what it should: the state of the registration, and the rows created',
	$states,
	array(
		'a new student, written'        => array( 'written', 1 ),
		'an account with the address'   => array( 'account', 0 ),
		'an address already registered' => array( 'already', 0 ),
		'Airtable down'                 => array( 'waiting', 0 ),
		'spam'                          => array( 'spam', 0 ),
		'the address\'s lock held'      => array( 'waiting', 0 ),
	) );

// A cached copy of any page the form is drawn on would hand one visitor another's token, answers or
// confirmation, so every draw sends the headers, the block's and the shortcode's alike (1.123.58).
form_world();
$GLOBALS['on_page'] = 99;
$GLOBALS['nocache'] = 0;
WPCPM_Student_Registration_Form::render();
ck( 'a draw of the form on a page that is not its configured one sends the no-cache headers', array( $GLOBALS['nocache'], defined( 'DONOTCACHEPAGE' ) ), array( 1, true ) );
unset( $GLOBALS['on_page'] );

echo "\n--- A refusal keeps every answer and says it once (1.123.58) ---\n";

/** The transients written under the form's own prefix. */
function form_kept_transients() {
	return array_values( preg_grep( '/^' . WPCPM_Student_Registration_Form::TRANSIENT_PREFIX . '/', array_keys( $GLOBALS['transients'] ) ) );
}

/** The ceiling at its limit for this connection, at 13:20 on the suite's clock, the time shown as H:i. */
function form_at_the_limit() {
	$GLOBALS['opts']['time_format'] = 'H:i';
	$GLOBALS['site_offset']         = 0;
	WPCPM_Ceiling::for_tests(
		function () {
			return gmmktime( 13, 20, 0, 11, 6, 2026 );
		}
	);
	for ( $i = 0; $i < WPCPM_Student_Registration_Form::PER_HOUR; $i++ ) {
		WPCPM_Form_Guard::claim_actor( WPCPM_Form_Guard::actor_key( WPCPM_Student_Registration_Form::ACTOR_PREFIX ), WPCPM_Student_Registration_Form::PER_HOUR );
	}
}

form_world();
$refused = form_submit( form_posted( array( 'name' => '', 'email' => '' ) ) );
$page    = form_redraw( $refused );
$summary = strpos( $page, '<div class="wpcpm-errors" role="alert" tabindex="-1"><h2 class="wpcpm-errors__title">Two answers need a change</h2>' );
$name_at = strpos( $page, '<a href="#wpcpm-student-registration-name">Full Name</a>' );
$mail_at = strpos( $page, '<a href="#wpcpm-student-registration-email">Email</a>' );
// The form asks its questions with no fieldset, so the summary stands before the first question.
$set_at  = strpos( $page, 'class="wpcpm-field ' );
ck(
	'a refused send opens the form with the summary: its heading counts the problems, and each links its field by the field\'s label',
	array( false !== $summary && $summary < $set_at, false !== $name_at && $summary < $name_at && $name_at < $mail_at, false !== $mail_at && $mail_at < $set_at ),
	array( true, true, true )
);
ck( 'and the old generic sentence is gone', strpos( $page, 'Please look at the answers marked below' ), false );

form_world();
$both = form_submit( form_posted( array( 'name' => '', 'consent' => null ) ) );
$page = form_redraw( $both );
ck(
	'consent is checked in the same pass as the other answers: one bounce marks the box and the missing answer together',
	array( array_keys( $both['stash']['problems'] ?? array() ), false !== strpos( $page, 'Tick this box to send the form.' ), 1 === preg_match( '#id="wpcpm-student-registration-consent" name="[^"]+" value="1" required="required" aria-invalid="true" aria-describedby="wpcpm-student-registration-consent-problem"#', $page ), count( form_regs() ) ),
	array( array( 'name', 'consent' ), true, true, 0 )
);

form_world();
form_at_the_limit();
$busy = form_submit( form_posted() );
$page = form_redraw( $busy );
ck(
	'a busy connection with a good nonce keeps the answers and draws the form, with the sentence that says when to try again',
	array( false !== strpos( $busy['url'], WPCPM_Student_Registration_Form::QUERY_STASH . '=' ), $busy['outcome'], $busy['stash']['values']['name'] ?? null, false !== strpos( $page, 'Too many attempts were made from this connection in this hour, so this one was not taken. Your answers are still here: send the form again after 14:00.' ), false !== strpos( $page, 'Send this registration</button>' ), false !== strpos( $page, 'value="Ada Example"' ), count( form_regs() ) ),
	array( true, 'busy-kept', 'Ada Example', true, true, true, 0 )
);

form_world();
form_at_the_limit();
$busy = form_submit( form_posted(), array( 'nonce' => 'nonce-stale' ) );
$page = form_redraw( $busy );
ck(
	'a busy post with no valid nonce stores no stash',
	array( form_kept_transients(), $busy['url'], false !== strpos( $page, 'Too many attempts were made from this connection in this hour, so this one was not taken. Send the form again after 14:00.' ), strpos( $page, '<form' ) ),
	array( array(), 'https://example.test/student-registration/?' . WPCPM_Student_Registration_Form::QUERY_OUTCOME . '=busy', true, false )
);

form_world();
form_at_the_limit();
$busy = form_submit( form_posted( array( 'access' => str_repeat( 'a', 60001 ) ) ) );
$page = form_redraw( $busy );
ck(
	'a busy post too long to keep keeps nothing and says so',
	array( form_kept_transients(), $busy['outcome'], false !== strpos( $page, 'Too many attempts were made from this connection in this hour, so this one was not taken, and the answers were too long to keep here. Send the form again after 14:00.' ), strpos( $page, '<form' ) ),
	array( array(), 'busy-unkept', true, false )
);
WPCPM_Ceiling::for_tests( null );
$GLOBALS['site_offset'] = 2 * HOUR_IN_SECONDS;

form_world();
$typo = form_submit( form_posted( array( 'email' => 'name@campus' ) ) );
$page = form_redraw( $typo );
ck(
	'a refused address comes back as typed',
	array( $typo['stash']['problems'] ?? null, false !== strpos( $page, 'id="wpcpm-student-registration-email" name="wpcpm_student_registration[email]" value="name@campus"' ) ),
	array( array( 'email' => 'bad_email' ), true )
);

form_world();
$token  = form_token();
$first  = form_submit( form_posted(), array( 'token' => $token ) );
$second = form_submit( form_posted(), array( 'token' => $token ) );
ck(
	'a second press with the same token goes to the first press\'s confirmation and stores nothing',
	array( count( form_regs() ), $first['outcome'], $second['outcome'], $second['url'] ),
	array( 1, 'sent', 'sent', 'https://example.test/student-registration/?' . WPCPM_Student_Registration_Form::QUERY_OUTCOME . '=sent' )
);

form_world();
$token = form_token();
$_POST = array( '_wpnonce' => wp_create_nonce( WPCPM_Student_Registration_Form::ACTION_SUBMIT ) );
WPCPM_Form_Guard::check_token( WPCPM_Student_Registration_Form::DWELL_SCOPE, $token );
$key   = WPCPM_Form_Guard::token_key( WPCPM_Student_Registration_Form::DWELL_SCOPE, $token );
$reads = 0;
$GLOBALS['filtered']['wpcpm_form_guard_pause'] = function () use ( &$reads, $key ) {
	return function ( $microseconds ) use ( &$reads, $key ) {
		if ( 3 === ++$reads ) {
			WPCPM_Form_Guard::landed( $key, WPCPM_Student_Registration::store( array( 'name' => 'Ada Example', 'email' => 'ada@example.test' ), WPCPM_Student_Registration::STATE_WAITING, array(), WPCPM_Form_Guard::consent_evidence( 'x' ) ) );
		}
	};
};
$second = form_submit( form_posted(), array( 'token' => $token ) );
unset( $GLOBALS['filtered'] );
ck(
	'a second press while the first is still in flight waits for its row',
	array( count( form_regs() ), $reads, $second['outcome'] ),
	array( 1, 3, 'sent' )
);

form_world();
$token  = form_token();
$first  = form_submit( form_posted( array( 'consent' => null ) ), array( 'token' => $token ) );
$second = form_submit( form_posted(), array( 'token' => $token ) );
ck(
	'a used token whose first press bounced bounces stale with the answers',
	array( $first['outcome'], $second['outcome'], $second['stash']['values']['name'] ?? null, count( form_regs() ) ),
	array( 'again', 'stale', 'Ada Example', 0 )
);

form_world();
$_GET = array( WPCPM_Student_Registration_Form::QUERY_STASH => 'answersthathaveexpired' );
$page = WPCPM_Student_Registration_Form::render();
ck(
	'a stash id whose answers have expired draws the form empty, with the sentence that says so, and marks no field',
	array( false !== strpos( $page, 'The answers kept for this page have expired, so the form is empty again. If you sent the form, nothing more is needed; if you did not, fill it in and send it again.' ), false !== strpos( $page, '<form' ), strpos( $page, 'aria-invalid' ), strpos( $page, 'wpcpm-errors' ) ),
	array( true, true, false, false )
);
$_GET = array();

echo "\n--- The page the plugin makes ---\n";

form_world();
unset( $GLOBALS['opts'][ WPCPM_Student_Registration_Form::OPT_PAGE ] );
$GLOBALS['posts'][42]->post_content = '<!-- wp:paragraph --><p>Register in Airtable.</p><!-- /wp:paragraph -->';
$adopted                            = WPCPM_Student_Registration_Form::ensure_page();
$adopted_content                    = get_post( 42 )->post_content;

unset( $GLOBALS['posts'][42], $GLOBALS['slugs'][42], $GLOBALS['opts'][ WPCPM_Student_Registration_Form::OPT_PAGE ] );

$made = WPCPM_Student_Registration_Form::ensure_page();

ck( 'the page at student-registration is adopted as it is when it is there, made when it is not',
	array( $adopted, $adopted_content, get_post( $made )->post_name, get_post( $made )->post_title, get_post( $made )->post_status, get_option( WPCPM_Student_Registration_Form::OPT_PAGE ), WPCPM_Student_Registration_Form::ensure_page() ),
	array( 42, '<!-- wp:paragraph --><p>Register in Airtable.</p><!-- /wp:paragraph -->', 'student-registration', 'Student registration', 'publish', $made, $made ) );
ck( 'and a page it makes is three paragraph blocks, the Airtable form\'s introduction with the program\'s address linked, then the form',
	get_post( $made )->post_content,
	"<!-- wp:paragraph {\"className\":\"wpcpm-application-intro\"} -->\n<p class=\"wpcpm-application-intro\">Welcome!</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:paragraph {\"className\":\"wpcpm-application-intro\"} -->\n<p class=\"wpcpm-application-intro\">Fill out this short form to express your interest in joining the program. It only takes a few minutes and helps us better understand your background and availability.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:paragraph {\"className\":\"wpcpm-application-intro\"} -->\n<p class=\"wpcpm-application-intro\">If you have any questions before submitting your interest, feel free to contact us at <a href=\"mailto:education@wordpressfoundation.org\">education@wordpressfoundation.org</a></p>\n<!-- /wp:paragraph -->\n\n<!-- wp:wpcpm/student-registration /-->" );
$student_css = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/css/application.css' );
ck( 'the stylesheet lets the consent label and the introduction break a long word, puts the instructions above a sent form away, and no longer holds the flat form\'s button rule, the form being grouped (1.123.66)',
	array(
		1 === preg_match( '#\.wpcpm-field__consent label \{[^}]*overflow-wrap: anywhere;#', $student_css ),
		1 === preg_match( '#\.wpcpm-application-intro \{[^}]*overflow-wrap: anywhere;#', $student_css ),
		1 === preg_match( '#:is\( p, ul, ol, h2, h3, h4 \):has\( ~ \.wpcpm-application\.is-sent \) \{\s+display: none;#', $student_css ),
		false === strpos( $student_css, 'wpcpm-application__send--flat' ),
		false !== strpos( $student_css, '.wpcpm-application__send {' ),
	),
	array( true, true, true, true, true ) );
ck( 'it is never gated: no access level is written on it', isset( $GLOBALS['pmeta'][ $made ] ), false );
ck( 'the address it is found at is the permalink while it is published, and none while it is not',
	array( WPCPM_Student_Registration_Form::page_url(), ( static function () use ( $made ) { $GLOBALS['posts'][ $made ]->post_status = 'draft'; return WPCPM_Student_Registration_Form::page_url(); } )() ),
	array( 'https://example.test/student-registration/', '' ) );

$GLOBALS['posts'][ $made ]->post_status = 'publish';
$GLOBALS['nocache']                     = 0;
$GLOBALS['on_page']                     = 9999;
WPCPM_Student_Registration_Form::no_cache();
$elsewhere = $GLOBALS['nocache'];
$GLOBALS['on_page'] = $made;
WPCPM_Student_Registration_Form::no_cache();

ck( 'its page alone is kept out of every cache', array( $elsewhere, $GLOBALS['nocache'], defined( 'DONOTCACHEPAGE' ) ), array( 0, 1, true ) );

ck( 'nothing was asked of WordPress that the stand-ins do not model', isset( $GLOBALS['unmodeled'] ) ? $GLOBALS['unmodeled'] : array(), array() );


echo "\n=== The tab ===\n";

require_once __DIR__ . '/stubs/caps.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-flash.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-return.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-registrations-tab.php';

/** An account's profile screen, as core addresses it. */
function get_edit_user_link( $user_id = null ) {
	return 'https://example.test/wp-admin/user-edit.php?user_id=' . (int) $user_id;
}

$tab_consent = array(
	'sentence' => 'By clicking this checkbox, you understand that your information will be used in accordance with our Privacy Policy (https://example.test/privacy/).',
	'url'      => 'https://example.test/privacy/',
	'policy'   => 0,
	'modified' => '',
	'at'       => 1700000000,
	'ip'       => '203.0.113.0',
	'agent'    => 'Mozilla/5.0 (test)',
);

/** A site where an Administrator is signed in, Airtable answering, and nothing registered. */
function tab_world() {
	form_world();

	an_account( 9, 'Ida Admin', 'ida@example.test', array( 'administrator' ) );

	$GLOBALS['uid']    = 9;
	$GLOBALS['manage'] = array( 9 );
	$GLOBALS['umeta']  = array();
	$GLOBALS['opts']['date_format'] = 'F j, Y';
	$GLOBALS['opts']['time_format'] = 'g:i a';
}

/** One registration in a state, with the outcome the process would have left. */
function tab_reg( $state, array $more = array(), array $outcome = array(), array $signals = array() ) {
	global $tab_consent;

	$id = WPCPM_Student_Registration::store( stored_answers( $more ), 'spam' === $state ? 'spam' : 'waiting', $signals, $tab_consent );

	if ( ! in_array( $state, array( 'waiting', 'spam' ), true ) ) {
		WPCPM_Student_Registration::set_state( $id, $state, $outcome );
	} elseif ( array() !== $outcome ) {
		update_post_meta( $id, WPCPM_Student_Registration::META_OUTCOME, array_merge( WPCPM_Student_Registration::outcome_of( WPCPM_Student_Registration::registration( $id ) ), $outcome ) );
	}

	return $id;
}

/** The tab as the signed-in request draws it. */
function tab_html( array $query = array() ) {
	$_GET     = $query;
	$_REQUEST = $query;

	return run( array( 'WPCPM_Student_Registrations_Tab', 'render' ) )['html'];
}

/** One press: the handler, the posted fields (a nonce by default), and how the request ended. */
function tab_press( $method, $action, $id, array $more = array(), $nonce = true ) {
	$_POST = array_merge(
		// Deleting is asked about first (1.123.140): the press here is the one the person has answered.
		'handle_delete' === $method ? array( WPCPM_Request::CONFIRMED => WPCPM_Request::CONFIRMED_VALUE ) : array(),
		array(
			'action'                                     => $action,
			WPCPM_Student_Registrations_Tab::FIELD_REGISTRATION => (string) $id,
		),
		$nonce ? array( '_wpnonce' => wp_create_nonce( $action . '_' . $id ) ) : array(),
		$more
	);
	$_REQUEST = $_POST;
	$_GET     = array();

	return run( array( 'WPCPM_Student_Registrations_Tab', $method ) )['stop'];
}

/** The outcome the last press left for the Students screen, read from the store. */
function tab_flashed() {
	$flash = get_user_meta( 9, 'wpcpm_flash', true );

	return is_array( $flash ) && isset( $flash[ WPCPM_Student_Registrations_Tab::FLASH ] ) ? $flash[ WPCPM_Student_Registrations_Tab::FLASH ] : null;
}

$back = 'redirect: https://example.test/wp-admin/admin.php?page=wpcpm-students&tab=registrations';

ck( 'the actions, the field, the view argument, the list\'s bound and the screen\'s flash channel',
	array( WPCPM_Student_Registrations_Tab::ACTION_WRITE, WPCPM_Student_Registrations_Tab::ACTION_RESTORE, WPCPM_Student_Registrations_Tab::ACTION_DELETE, WPCPM_Student_Registrations_Tab::FIELD_REGISTRATION, WPCPM_Student_Registrations_Tab::VIEW_ARG, WPCPM_Student_Registrations_Tab::LIST_MAX, WPCPM_Student_Registrations_Tab::FLASH ),
	array( 'wpcpm_sreg_write', 'wpcpm_sreg_restore', 'wpcpm_sreg_delete', 'wpcpm_sreg_id', 'sreg_view', 50, 'students_admin' ) );

$GLOBALS['hooks'] = array();
WPCPM_Student_Registrations_Tab::init();

ck( 'the four presses are hooked for a signed-in request alone, never for a visitor',
	array_keys( $GLOBALS['hooks'] ),
	array( 'admin_post_wpcpm_sreg_write', 'admin_post_wpcpm_sreg_restore', 'admin_post_wpcpm_sreg_delete', 'admin_post_wpcpm_sreg_spam' ) );

tab_world();

ck( 'the four views, with their words and the states each lists; spam is listed under Spam alone',
	array_map( static function ( $view ) { return array( $view['label'], $view['states'] ); }, WPCPM_Student_Registrations_Tab::views() ),
	array(
		'all'     => array( 'All', array( 'waiting', 'failed', 'written', 'account', 'already' ) ),
		'waiting' => array( 'Waiting to be written', array( 'waiting' ) ),
		'failed'  => array( 'Could not be written', array( 'failed' ) ),
		'spam'    => array( 'Spam', array( 'spam' ) ),
	) );
ck( 'each view has an address on the tab, All the bare one',
	array( WPCPM_Student_Registrations_Tab::view_url(), WPCPM_Student_Registrations_Tab::view_url( 'all' ), WPCPM_Student_Registrations_Tab::view_url( 'spam' ) ),
	array( 'https://example.test/wp-admin/admin.php?page=wpcpm-students&tab=registrations', 'https://example.test/wp-admin/admin.php?page=wpcpm-students&tab=registrations', 'https://example.test/wp-admin/admin.php?page=wpcpm-students&tab=registrations&sreg_view=spam' ) );
ck( 'the eight notices, in the Administrators\' words',
	WPCPM_Student_Registrations_Tab::messages(),
	array(
		'sreg-written' => array( 'success', 'The registration is written to Airtable, and the student is sent the received email.' ),
		'sreg-settled' => array( 'success', 'The registration is settled without a new row: the address has an account or is registered already, and the student is sent that email.' ),
		'sreg-waiting' => array( 'warning', 'Airtable could not take the registration; it waits, and is tried again every hour.' ),
		'sreg-failed'  => array( 'error', 'Airtable refused the registration again. The reason is on it.' ),
		'sreg-busy'    => array( 'warning', 'Another request is writing a registration for that address at this moment. Reload the page in a minute.' ),
		'sreg-deleted' => array( 'success', 'The registration is deleted for good.' ),
		'sreg-unknown' => array( 'error', 'There is no registration with that ID.' ),
		'sreg-state'   => array( 'error', 'That registration is not in a state this press applies to. Reload the page to see where it got to.' ),
	) );

echo "\n--- Who may see and press ---\n";

$spam_id    = tab_reg( 'spam' );
$failed_id  = tab_reg( 'failed', array(), array( 'error' => 'Airtable said no' ) );
$GLOBALS['manage'] = array();

ck( 'an account without the capability draws nothing', tab_html(), '' );

$before = array( reg_state( $spam_id ), reg_state( $failed_id ) );
$denied = array();

foreach ( array(
	array( 'handle_write', WPCPM_Student_Registrations_Tab::ACTION_WRITE, $failed_id ),
	array( 'handle_restore', WPCPM_Student_Registrations_Tab::ACTION_RESTORE, $spam_id ),
	array( 'handle_delete', WPCPM_Student_Registrations_Tab::ACTION_DELETE, $spam_id ),
) as $press ) {
	$denied[ $press[0] ] = array( tab_press( $press[0], $press[1], $press[2], array(), false ), tab_press( $press[0], $press[1], $press[2] ) );
}

ck( 'and each press is refused with a 403 before the nonce or the registration is read, whatever it carries',
	$denied,
	array_fill_keys( array( 'handle_write', 'handle_restore', 'handle_delete' ), array( 'wp_die: You do not have permission to manage the program.', 'wp_die: You do not have permission to manage the program.' ) ) );
ck( 'nothing changed, nothing was asked of Airtable', array( array( reg_state( $spam_id ), reg_state( $failed_id ) ), count( $GLOBALS['sent'] ), get_post( $spam_id ) !== null ), array( $before, 0, true ) );

$GLOBALS['manage'] = array( 9 );

ck( 'with the capability, a press with no nonce or another press\'s nonce is stopped by the nonce, and changes nothing',
	array(
		tab_press( 'handle_write', WPCPM_Student_Registrations_Tab::ACTION_WRITE, $failed_id, array(), false ),
		tab_press( 'handle_write', WPCPM_Student_Registrations_Tab::ACTION_WRITE, $failed_id, array( '_wpnonce' => wp_create_nonce( 'wpcpm_sreg_delete_' . $failed_id ) ) ),
		tab_press( 'handle_delete', WPCPM_Student_Registrations_Tab::ACTION_DELETE, $spam_id, array( '_wpnonce' => wp_create_nonce( 'wpcpm_sreg_delete_' . $failed_id ) ) ),
		reg_state( $failed_id ),
		get_post( $spam_id ) !== null,
		count( $GLOBALS['sent'] ),
	),
	array( 'nonce refused: wpcpm_sreg_write_' . $failed_id, 'nonce refused: wpcpm_sreg_write_' . $failed_id, 'nonce refused: wpcpm_sreg_delete_' . $spam_id, 'failed', true, 0 ) );

echo "\n--- The views and their counts ---\n";

tab_world();

$w = tab_reg( 'waiting' );
$h = tab_reg( 'waiting', array( 'email' => 'held@example.test' ), array(), array( 'held' ) );
$f = tab_reg( 'failed', array(), array( 'error' => 'Airtable said no' ) );
$r = tab_reg( 'written', array(), array( 'record' => 'recSTUDENTROW0001' ) );
$a = tab_reg( 'account', array(), array( 'user' => 79 ) );
tab_reg( 'spam' );
tab_reg( 'spam' );

$page = tab_html();

// The help link (M3): one, at the end of the tab's own sentence, to the job in the Administrator guide;
// none on a site with no published guide.

if ( ! class_exists( 'WP_Post' ) ) {
	class WP_Post {
		public $ID = 0, $post_status = 'publish', $post_name = 'administrator-guide';
	}
}
$guide_post                   = new WP_Post();
$guide_post->ID               = 9001;
$guide_post->post_type        = 'page';
$guide_post->post_status      = 'publish';
$GLOBALS['posts'][9001]       = $guide_post;
$GLOBALS['slugs'][9001]       = 'administrator-guide';
$GLOBALS['wpcpm_guide_page']  = $guide_post;
WPCPM_Guide_Jobs::forget();
$with_guide                   = tab_html();
unset( $GLOBALS['wpcpm_guide_page'], $GLOBALS['posts'][9001], $GLOBALS['slugs'][9001] );
WPCPM_Guide_Jobs::forget();
ck( 'the Registrations tab ends its sentence with one help link to the student registration job; a site with no guide draws none',
	array( substr_count( $with_guide, 'wpcpm-job-link' ), 1 === preg_match( '#Could not be written\. <a class="wpcpm-job-link" href="https://example.test/administrator-guide/\#review-a-registration">How to do this<span class="screen-reader-text">: Student registrations</span></a></p>#', $with_guide ), substr_count( $page, 'wpcpm-job-link' ) ),
	array( 1, true, 0 ) );

ck( 'the card is headed Student registrations with the count waiting (a held one among them) and could not be written, then the one sentence',
	array(
		false !== strpos( $page, '<h2>Student registrations <span class="wpcpm-count">3</span></h2>' ),
		false !== strpos( $page, '<p class="description">Students who registered through the form on the site, newest first. A registration is written to the Airtable Students table unless the address has an account or is registered already; one Airtable could not take waits and is tried again every hour, and after 72 hours shows as Could not be written.</p>' ),
	),
	array( true, true ) );
ck( 'the four views carry their counts: All holds everything but spam, and Waiting to be written the held one too',
	array(
		false !== strpos( $page, '<li class="all"><a href="https://example.test/wp-admin/admin.php?page=wpcpm-students&#038;tab=registrations" class="current" aria-current="page">All <span class="count">(5)</span></a>' ),
		false !== strpos( $page, 'Waiting to be written <span class="count">(2)</span>' ),
		false !== strpos( $page, 'Could not be written <span class="count">(1)</span>' ),
		false !== strpos( $page, 'Spam <span class="count">(2)</span>' ),
	),
	array( true, true, true, true ) );
ck( 'All draws five rows and no spam; Spam draws its two alone; Waiting to be written draws the held one with the other',
	array(
		substr_count( $page, 'class="wpcpm-queue-item"' ),
		substr_count( tab_html( array( 'sreg_view' => 'spam' ) ), 'class="wpcpm-queue-item"' ),
		substr_count( tab_html( array( 'sreg_view' => 'spam' ) ), '<strong>Spam</strong>' ),
		substr_count( $page, '<strong>Spam</strong>' ),
		substr_count( tab_html( array( 'sreg_view' => 'waiting' ) ), 'class="wpcpm-queue-item"' ),
		substr_count( tab_html( array( 'sreg_view' => 'nope' ) ), 'class="wpcpm-queue-item"' ),
		false !== strpos( tab_html( array( 'sreg_view' => 'waiting' ) ), 'id="wpcpm-sreg-' . $h . '"' ),
	),
	array( 5, 2, 2, 0, 2, 5, true ) );

tab_world();

ck( 'with nothing registered the tab says Nothing here.', false !== strpos( tab_html(), '<p>Nothing here.</p>' ), true );

echo "\n--- Newest first, and bounded ---\n";

tab_world();

$ids = array();

for ( $i = 1; $i <= 53; $i++ ) {
	$ids[ $i ] = tab_reg( 'written', array( 'email' => 'student' . $i . '@example.test' ), array( 'record' => 'recSTUDENTROW' . sprintf( '%04d', $i ) ) );
}

$GLOBALS['posts'][ $ids[1] ]->post_date     = gmdate( 'Y-m-d H:i:s', 1700000000 + 86400 + 7200 );
$GLOBALS['posts'][ $ids[1] ]->post_date_gmt = gmdate( 'Y-m-d H:i:s', 1700000000 + 86400 );

$page = tab_html();
preg_match_all( '/id="wpcpm-sreg-(\d+)"/', $page, $drawn );

ck( 'fifty are drawn of fifty-three, with the sentence that says so',
	array( count( $drawn[1] ), false !== strpos( $page, '<p class="description">Showing the newest 50 of 53.</p>' ) ),
	array( 50, true ) );
ck( 'the one dated a day later comes first, then the rest by ID, newest first',
	array( (int) $drawn[1][0], (int) $drawn[1][1], (int) $drawn[1][49] ),
	array( $ids[1], $ids[53], $ids[5] ) );

tab_world();
tab_reg( 'written' );

ck( 'under fifty there is no such sentence', false === strpos( tab_html(), 'Showing the newest' ), true );

echo "\n--- A test institution's registration: listed and marked, left out of every count (1.123.55) ---\n";

/** The tab's figures as a reader sees them: the heading's number, the four views' counts, the rows drawn and the "Showing" sentence. */
function tab_figures( array $query = array() ) {
	$page = tab_html( $query );

	preg_match( '#<h2>Student registrations <span class="wpcpm-count">(\d+)</span></h2>#', $page, $heading );
	preg_match_all( '#<span class="count">\((\d+)\)</span>#', $page, $counts );
	preg_match( '#Showing the newest (\d+) of (\d+)\.#', $page, $showing );

	return array( 'heading' => $heading[1] ?? null, 'views' => $counts[1], 'rows' => substr_count( $page, 'class="wpcpm-queue-item"' ), 'showing' => array_slice( $showing, 1 ), 'page' => $page );
}

tab_world();

tab_reg( 'waiting' );
tab_reg( 'waiting', array( 'email' => 'held@example.test' ), array(), array( 'held' ) );
tab_reg( 'failed', array(), array( 'error' => 'Airtable said no' ) );
tab_reg( 'written', array(), array( 'record' => 'recSTUDENTROW0001' ) );
tab_reg( 'spam' );

$without = tab_figures();

$test_waiting = tab_reg( 'waiting', array( 'email' => 'test-waiting@example.test', 'institution' => 'recINSTITUTION005', 'institution_name' => 'TEST - Example institution' ) );
$test_failed  = tab_reg( 'failed', array( 'email' => 'test-failed@example.test', 'institution' => 'recINSTITUTION005' ), array( 'error' => 'Airtable said no' ) );
$test_named   = tab_reg( 'written', array( 'email' => 'test-named@example.test', 'institution' => 'TEST: Typed by name' ), array( 'record' => 'recSTUDENTROW0009' ) );
$with         = tab_figures();

ck( 'with test registrations the heading and every view count are the numbers they were without them',
	array( $with['heading'], $with['views'] ),
	array( $without['heading'], $without['views'] ) );
ck( 'and the three rows are listed all the same, one of them waiting, one failed and one written, each with its institution read "(Test)"',
	array(
		$without['rows'] + 3 === $with['rows'],
		false !== strpos( $with['page'], 'id="wpcpm-sreg-' . $test_waiting . '"' ),
		1 === preg_match( '#id="wpcpm-sreg-' . $test_waiting . '">.*?<p class="wpcpm-queue-age">[^<]*TEST - Example institution \(Test\)</p>#s', $with['page'] ),
		1 === preg_match( '#id="wpcpm-sreg-' . $test_failed . '">.*?<p class="wpcpm-queue-age">[^<]*TEST - Example institution \(Test\)</p>#s', $with['page'] ),
		1 === preg_match( '#id="wpcpm-sreg-' . $test_named . '">.*?<p class="wpcpm-queue-age">[^<]*TEST: Typed by name \(Test\)</p>#s', $with['page'] ),
		1 === preg_match( '#id="wpcpm-sreg-' . $test_waiting . '">.*?<td>TEST - Example institution \(Test\)</td>#s', $with['page'] ),
		false === strpos( $without['page'], '(Test)' ),
	),
	array( true, true, true, true, true, true, true ) );
ck( 'a real institution\'s row reads as it did, with no mark',
	array( substr_count( $with['page'], '(Test)' ) ),
	array( 6 ) );

// The newest first and bounded: fifty rows are drawn, one of them a test registration, and the
// sentence counts the real ones, drawn and all.
tab_world();

for ( $i = 1; $i <= 52; $i++ ) {
	tab_reg( 'written', array( 'email' => 'student' . $i . '@example.test' ), array( 'record' => 'recSTUDENTROW' . sprintf( '%04d', $i ) ) );
}

$full = tab_figures();

tab_reg( 'written', array( 'email' => 'newest-test@example.test', 'institution' => 'recINSTITUTION005' ), array( 'record' => 'recSTUDENTROW0099' ) );
$over = tab_figures();

ck( 'fifty are drawn of fifty-two real ones; the newest test one is among the fifty and not in the count, so the sentence reads 49 of 52',
	array( $full['rows'], $full['showing'], $over['rows'], $over['showing'], $over['views'][0] ),
	array( 50, array( '50', '52' ), 50, array( '49', '52' ), '52' ) );

// A site with no test institution: the same figures, the numbers are plain.
tab_world();
update_option( WPCPM_Institutions_Index::OPT_NAME, array( 'v' => WPCPM_Institutions_Index::VERSION, 'read' => 1700000000, 'rows' => array( 'recINSTITUTION001' => array( 'record_id' => 'recINSTITUTION001', 'name' => 'Example University', 'stage' => 'Confirmed' ) ) ) );
tab_reg( 'waiting' );
tab_reg( 'written', array( 'email' => 'w@example.test' ), array( 'record' => 'recSTUDENTROW0001' ) );

$none = tab_figures();

ck( 'with no test institution the figures are plain, as in 1.123.54',
	array( $none['heading'], $none['views'], $none['rows'], false === strpos( $none['page'], '(Test)' ), WPCPM_Test_Institutions::test_ids() ),
	array( '1', array( '2', '1', '0', '0' ), 2, true, array() ) );

echo "\n--- What happened to each ---\n";

tab_world();
update_option( 'date_format', 'F j, Y' );
$GLOBALS['settings']['base_id']        = 'appTESTBASE000001';
$GLOBALS['settings']['students_table'] = 'tblSTUDENTS000001';

$written = tab_reg( 'written', array( 'name' => 'Ada <b>Example</b>' ), array(
	'record'   => 'recSTUDENTROW0001',
	'left_out' => array( 'Languages' => array( 'why' => 'unmatched', 'values' => array( 'Klingon' ) ) ),
) );
$account = tab_reg( 'account', array( 'email' => 'acct@example.test' ), array( 'user' => 79 ) );
$first   = tab_reg( 'written', array( 'email' => 'first@example.test', 'name' => 'First Student' ), array( 'record' => 'recSTUDENTROW0002' ) );
$later   = WPCPM_Student_Registration::store( array( 'email' => 'first@example.test' ), 'already', array(), $tab_consent, $first );
WPCPM_Student_Registration::set_state( $later, 'already', array( 'records' => array( 'recSTUDENTROW0002' ) ) );
$earlier = WPCPM_Student_Registration::store( array( 'email' => 'first@example.test' ), 'already', array(), $tab_consent, $first );
WPCPM_Student_Registration::set_state( $earlier, 'already', array( 'records' => array() ) );
$waiting = tab_reg( 'waiting', array( 'email' => 'wait@example.test' ), array( 'tries' => 2, 'tried_at' => 1700000000, 'error' => 'cURL error 28: Operation timed out' ) );
$past40  = tab_reg( 'waiting', array( 'email' => 'past40@example.test' ), array(), array( 'site-ceiling' ) );
$held    = tab_reg( 'waiting', array( 'email' => 'held@example.test' ), array(), array( 'held', 'site-ceiling' ) );
$byrow   = tab_reg( 'already', array( 'email' => 'byrow@example.test', 'name' => 'Row Student' ), array( 'records' => array( 'recEXISTINGROW001' ) ) );
$byrep   = tab_reg( 'already', array( 'email' => 'byreport@example.test', 'name' => 'Report Student' ), array( 'records' => array(), 'found_on' => 'reports' ) );
$failed  = tab_reg( 'failed', array( 'email' => 'fail@example.test' ), array( 'error' => 'Airtable said: Field is invalid <script>' ) );
$noreach = tab_reg( 'written', array( 'email' => 'cap@example.test' ), array( 'record' => 'recSTUDENTROW0003' ), array( 'mail-ceiling' ) );
$nomail  = tab_reg( 'written', array( 'email' => 'nomail@example.test' ), array( 'record' => 'recSTUDENTROW0004' ), array( 'mail-failed' ) );

$page = tab_html();
$rowof = static function ( $id ) use ( $page ) {
	preg_match( '#<li class="wpcpm-queue-item" id="wpcpm-sreg-' . $id . '">.*?</li>#s', $page, $m );

	return isset( $m[0] ) ? $m[0] : '';
};

ck( 'a row carries its anchor, the name and address escaped, the date and the institution\'s name',
	array(
		false !== strpos( $rowof( $written ), '<span class="wpcpm-inst-name__text">Ada &lt;b&gt;Example&lt;/b&gt;</span> <span class="wpcpm-inst-muted">ada@example.test</span>' ),
		false !== strpos( $rowof( $written ), '<p class="wpcpm-queue-age">November 15, 2023 ' ),
	),
	array( true, true ) );
ck( 'Written to Airtable links the Students row in Airtable',
	false !== strpos( $rowof( $written ), '<strong>Written to Airtable</strong>: <a href="https://airtable.com/appTESTBASE000001/tblSTUDENTS000001/recSTUDENTROW0001" rel="noopener">the row</a>' ), true );
ck( 'and says what the row left out',
	false !== strpos( $rowof( $written ), '<p class="wpcpm-sreg-leftout">Languages: not in the base: Klingon.</p>' ), true );
ck( 'Already has an account links the account\'s edit screen',
	false !== strpos( $rowof( $account ), '<strong>Already has an account</strong>: <a href="https://example.test/wp-admin/user-edit.php?user_id=79">the account</a>' ), true );
ck( 'Already registered links the row Airtable found',
	false !== strpos( $rowof( $later ), '<strong>Already registered</strong>: <a href="https://airtable.com/appTESTBASE000001/tblSTUDENTS000001/recSTUDENTROW0002" rel="noopener">the row</a>' ), true );
ck( 'Already registered on a Students Reports hit says where the address was found, in words and with no link',
	array( false !== strpos( $rowof( $byrep ), '<strong>Already registered</strong>: the address is on a Students Reports row.' ), false !== strpos( $rowof( $byrep ), '<a href="https://airtable.com' ) ),
	array( true, false ) );
ck( 'or, where Airtable named none, an earlier registration on this page, which the entry is also named by',
	array(
		false !== strpos( $rowof( $earlier ), '<strong>Already registered</strong>: <a href="#wpcpm-sreg-' . $first . '">an earlier registration</a>' ),
		false !== strpos( $rowof( $earlier ), '<span class="wpcpm-inst-name__text">First Student</span> <span class="wpcpm-inst-muted">first@example.test</span>' ),
		false !== strpos( $rowof( $earlier ), 'No answers are kept' ),
	),
	array( true, true, true ) );
ck( 'Waiting to be written says why, the tries, the last try and its error',
	false !== strpos( $rowof( $waiting ), '<strong>Waiting to be written</strong>: Airtable could not take it yet; it is tried again every hour. Tried 2 times, last on November 15, 2023 12:13 am. cURL error 28: Operation timed out' ), true );
ck( 'one past the day\'s 40 says so, and offers no press: the hourly job writes it',
	array( false !== strpos( $rowof( $past40 ), '<strong>Waiting to be written</strong>: Past the day&#039;s limit of 40: the hourly job writes it.</p>' ), false !== strpos( $rowof( $past40 ), 'Airtable could not' ), false !== strpos( $rowof( $past40 ), 'wpcpm_sreg_write' ) ),
	array( true, false, false ) );
ck( 'one held past the day\'s 200 says it is held for an Administrator, and offers Write it now with its own nonce',
	array(
		false !== strpos( $rowof( $held ), '<strong>Waiting to be written</strong>: Held for an Administrator: more than 200 registrations arrived that day.</p>' ),
		false !== strpos( $rowof( $held ), 'Past the day' ),
		false !== strpos( $rowof( $held ), '>Write it now</button>' ),
		false !== strpos( $rowof( $held ), 'name="_wpnonce" value="nonce-wpcpm_sreg_write_' . $held . '"' ),
		false !== strpos( $rowof( $waiting ), 'wpcpm_sreg_write' ),
	),
	array( true, false, true, true, false ) );
ck( 'an entry a Students row answered keeps its answers, and its fold shows them',
	array( false !== strpos( $rowof( $byrow ), '<th scope="row">Full Name</th><td>Row Student</td>' ), false !== strpos( $rowof( $byrow ), 'No answers are kept' ), false !== strpos( $rowof( $byrow ), '<span class="wpcpm-inst-name__text">Row Student</span>' ) ),
	array( true, false, true ) );
ck( 'Could not be written gives the error, escaped, and Write it now',
	array(
		false !== strpos( $rowof( $failed ), '<strong>Could not be written</strong>: Airtable said: Field is invalid &lt;script&gt;' ),
		false !== strpos( $rowof( $failed ), 'name="action" value="wpcpm_sreg_write"' ),
		false !== strpos( $rowof( $failed ), '>Write it now</button>' ),
		false !== strpos( $rowof( $failed ), 'name="_wpnonce" value="nonce-wpcpm_sreg_write_' . $failed . '"' ),
		false !== strpos( $rowof( $failed ), 'name="wpcpm_sreg_id" value="' . $failed . '"' ),
		false !== strpos( $rowof( $failed ), 'name="sreg_view" value="all"' ),
		false === strpos( $rowof( $written ), 'wpcpm_sreg_write' ),
	),
	array( true, true, true, true, true, true, true ) );
ck( 'an email that was not sent says why: the limit, or the hand-off',
	array(
		false !== strpos( $rowof( $noreach ), '<p class="wpcpm-sreg-mail">The email was not sent: the day&#039;s limit on emails was reached.</p>' ),
		false !== strpos( $rowof( $nomail ), '<p class="wpcpm-sreg-mail">The email could not be handed off.</p>' ),
		false === strpos( $rowof( $written ), 'wpcpm-sreg-mail' ),
	),
	array( true, true, true ) );
ck( 'the answers and the consent are folded under each row: the labels, the answers escaped, the sentence, the time, the truncated address and the browser',
	array(
		1 === substr_count( $rowof( $written ), '<details class="wpcpm-sreg-details"><summary>Answers and consent</summary>' ),
		false !== strpos( $rowof( $written ), '<th scope="row">Full Name</th><td>Ada &lt;b&gt;Example&lt;/b&gt;</td>' ),
		false !== strpos( $rowof( $written ), '<th scope="row">Languages You Speak</th><td>Polish, English</td>' ),
		false !== strpos( $rowof( $written ), '<th scope="row">Educational Institution</th><td>Example University</td>' ),
		false !== strpos( $rowof( $written ), '<th scope="row">Compliance declaration</th><td>Agreed</td>' ),
		false === strpos( $rowof( $written ), 'Privacy Policy Compliance' ),
		false !== strpos( $rowof( $written ), 'Agreed to: By clicking this checkbox, you understand that your information will be used in accordance with our Privacy Policy (https://example.test/privacy/). Time: November 15, 2023 12:13 am. Address: 203.0.113.0. Browser: Mozilla/5.0 (test).' ),
	),
	array( true, true, true, true, true, true, true ) );

$with_track = tab_reg( 'written', array( 'email' => 'track1@example.test', 'track' => 'In Sensei', 'track_name' => 'Developer Track' ) );
$no_track   = tab_reg( 'written', array( 'email' => 'track2@example.test' ) );
$sure_track = tab_reg( 'written', array( 'email' => 'track3@example.test', 'track' => 'not-sure', 'track_name' => 'Not sure yet' ) );
$page       = tab_html();
$rowof      = static function ( $id ) use ( $page ) {
	preg_match( '#<li class="wpcpm-queue-item" id="wpcpm-sreg-' . $id . '">.*?</li>#s', $page, $m );

	return isset( $m[0] ) ? $m[0] : '';
};

ck( 'the track question is one of the folded answers, under its label: the track\'s name or Not sure yet, and no row (not "no answer") for a registration never asked',
	array(
		false !== strpos( $rowof( $with_track ), '<th scope="row">Which track would you like to join?</th><td>Developer Track</td>' ),
		false !== strpos( $rowof( $sure_track ), '<th scope="row">Which track would you like to join?</th><td>Not sure yet</td>' ),
		false === strpos( $rowof( $no_track ), 'Which track would you like to join?' ) && '' !== $rowof( $no_track ),
		false === strpos( $rowof( $with_track ), '>In Sensei<' ),
	),
	array( true, true, true, true ) );

echo "\n--- The three presses ---\n";

tab_world();

$f1 = tab_reg( 'failed', array(), array( 'error' => 'Airtable refused it' ) );
$out = tab_press( 'handle_write', WPCPM_Student_Registrations_Tab::ACTION_WRITE, $f1, array( 'sreg_view' => 'failed' ) );

ck( 'Write it now on a failed registration writes it, and comes back to the view it was pressed on with the written notice',
	array( $out, reg_state( $f1 ), reg_outcome( $f1 )['record'], tab_flashed(), requests( 'POST' ) ),
	array( $back . '&sreg_view=failed', 'written', 'recSTUDENTROW0001', 'sreg-written', 1 ) );

tab_world();
$h1  = tab_reg( 'waiting', array(), array(), array( 'held', 'site-ceiling' ) );
$out = tab_press( 'handle_write', WPCPM_Student_Registrations_Tab::ACTION_WRITE, $h1, array( 'sreg_view' => 'waiting' ) );

ck( 'Write it now on a held registration takes the hold off and writes it at once, back on the view with the written notice',
	array( $out, reg_state( $h1 ), reg_signals( $h1 ), reg_outcome( $h1 )['record'], tab_flashed(), requests( 'POST' ), mail_log() ),
	array( $back . '&sreg_view=waiting', 'written', array( 'site-ceiling' ), 'recSTUDENTROW0001', 'sreg-written', 1, array( 'student-registration-received to ada@example.test' ) ) );

tab_world();
$h2 = tab_reg( 'waiting', array(), array(), array( 'held' ) );
airtable_down();
$out = tab_press( 'handle_write', WPCPM_Student_Registrations_Tab::ACTION_WRITE, $h2 );

ck( 'with Airtable down the hold is off all the same: it waits, and the hourly job tries it from then on',
	array( $out, reg_state( $h2 ), reg_signals( $h2 ), tab_flashed(), reg_outcome( $h2 )['tries'] ),
	array( $back, 'waiting', array(), 'sreg-waiting', 1 ) );

$GLOBALS['airtable']['find']   = api_answer( 200, array( 'records' => array() ) );
$GLOBALS['airtable']['schema'] = schema_answer();
$GLOBALS['airtable']['create'] = api_answer( 200, array( 'records' => array( array( 'id' => 'recSTUDENTROW0001', 'fields' => array() ) ) ) );

$run = WPCPM_Student_Registration_Process::run_hourly( $T );

ck( '   and the next run writes it', array( $run['tried'], reg_state( $h2 ) ), array( 1, 'written' ) );

tab_world();
$plain_wait = tab_reg( 'waiting', array(), array(), array( 'site-ceiling' ) );
$out        = tab_press( 'handle_write', WPCPM_Student_Registrations_Tab::ACTION_WRITE, $plain_wait );

ck( 'Write it now on a waiting registration that is not held is refused as the wrong state, and nothing is asked of Airtable',
	array( $out, tab_flashed(), reg_state( $plain_wait ), reg_signals( $plain_wait ), $GLOBALS['sent'] ),
	array( $back, 'sreg-state', 'waiting', array( 'site-ceiling' ), array() ) );

tab_world();
$f2 = tab_reg( 'failed', array(), array( 'error' => 'Airtable refused it' ) );
airtable_down();
$out = tab_press( 'handle_write', WPCPM_Student_Registrations_Tab::ACTION_WRITE, $f2 );

ck( 'Airtable down again: it is still failed, with the new reason, and the notice says Airtable refused it again',
	array( $out, reg_state( $f2 ), tab_flashed(), '' !== reg_outcome( $f2 )['error'] ),
	array( $back, 'failed', 'sreg-failed', true ) );

tab_world();
$sp = tab_reg( 'spam' );
an_account( 79, 'Ada Account', 'ada@example.test', array( 'wpcpm_student' ) );
$out = tab_press( 'handle_restore', WPCPM_Student_Registrations_Tab::ACTION_RESTORE, $sp, array( 'sreg_view' => 'spam' ) );

ck( 'Put back on spam whose address now has an account settles it as account, sends the account email, and says settled',
	array( $out, reg_state( $sp ), reg_outcome( $sp )['user'], array_map( static function ( $m ) { return $m['to']; }, $GLOBALS['mail'] ), tab_flashed(), requests( 'POST' ) ),
	array( $back . '&sreg_view=spam', 'account', 79, array( 'ada@example.test' ), 'sreg-settled', 0 ) );

tab_world();
$sp  = tab_reg( 'spam' );
$out = tab_press( 'handle_restore', WPCPM_Student_Registrations_Tab::ACTION_RESTORE, $sp );

ck( 'Put back on spam of a new address writes it, as a new registration is', array( $out, reg_state( $sp ), tab_flashed() ), array( $back, 'written', 'sreg-written' ) );

tab_world();
$sp = tab_reg( 'spam' );
airtable_down();
$out = tab_press( 'handle_restore', WPCPM_Student_Registrations_Tab::ACTION_RESTORE, $sp );

ck( 'Put back with Airtable down leaves it waiting, to be tried every hour', array( $out, reg_state( $sp ), tab_flashed() ), array( $back, 'waiting', 'sreg-waiting' ) );

tab_world();
$sp  = tab_reg( 'spam' );
$out = tab_press( 'handle_delete', WPCPM_Student_Registrations_Tab::ACTION_DELETE, $sp, array( 'sreg_view' => 'spam', WPCPM_Request::CONFIRMED => '' ) );
ck( 'Delete, where the browser did not ask: the question on a page of its own, and nothing is deleted yet',
	array( 0 === strpos( (string) $out, 'wp_die: ' ), false !== strpos( (string) $out, 'for good? It cannot be brought back.' ), null !== get_post( $sp ) ), array( true, true, true ) );
$out = tab_press( 'handle_delete', WPCPM_Student_Registrations_Tab::ACTION_DELETE, $sp, array( 'sreg_view' => 'spam' ) );

ck( 'Delete for good on spam removes it', array( $out, get_post( $sp ), tab_flashed() ), array( $back . '&sreg_view=spam', null, 'sreg-deleted' ) );

tab_world();
$wr = tab_reg( 'written', array(), array( 'record' => 'recSTUDENTROW0001' ) );
$out = tab_press( 'handle_delete', WPCPM_Student_Registrations_Tab::ACTION_DELETE, $wr );

ck( 'Delete for good on a written registration is refused as the wrong state, and it is kept', array( $out, reg_state( $wr ), tab_flashed() ), array( $back, 'written', 'sreg-state' ) );

$out = tab_press( 'handle_write', WPCPM_Student_Registrations_Tab::ACTION_WRITE, $wr );
$spm = tab_reg( 'spam' );
$out2 = tab_press( 'handle_write', WPCPM_Student_Registrations_Tab::ACTION_WRITE, $spm );
$out3 = tab_press( 'handle_restore', WPCPM_Student_Registrations_Tab::ACTION_RESTORE, $wr );

ck( 'Write it now takes a failed one alone, and Put back a spam one alone',
	array( $out, $out2, $out3, reg_state( $wr ), reg_state( $spm ), requests( 'POST' ) ),
	array( $back, $back, $back, 'written', 'spam', 0 ) );

$out = tab_press( 'handle_delete', WPCPM_Student_Registrations_Tab::ACTION_DELETE, 99999 );

ck( 'a press on a registration that is not there says so', array( $out, tab_flashed() ), array( $back, 'sreg-unknown' ) );

$plain = reg_plain_post();
$out   = tab_press( 'handle_delete', WPCPM_Student_Registrations_Tab::ACTION_DELETE, $plain );

ck( 'and a post that is no registration is not one, and is kept', array( $out, tab_flashed(), get_post( $plain ) !== null ), array( $back, 'sreg-unknown', true ) );

tab_world();
$sp = tab_reg( 'spam', array( 'name' => 'Spam "Quoted" <i>Name</i>' ) );
$sh = array_values( array_filter( array( tab_html( array( 'sreg_view' => 'spam' ) ) ) ) )[0];

ck( 'a spam row offers Put back and Delete for good, and Delete asks first, in words with the name escaped',
	array(
		false !== strpos( $sh, 'name="action" value="wpcpm_sreg_restore"' ),
		false !== strpos( $sh, '>Put back</button>' ),
		false !== strpos( $sh, 'name="action" value="wpcpm_sreg_delete"' ),
		false !== strpos( $sh, '>Delete for good</button>' ),
		false !== strpos( $sh, 'data-wpcpm-confirm="Delete the registration of Spam &quot;Quoted&quot; &lt;i&gt;Name&lt;/i&gt; for good? It cannot be brought back."' ),
		false === strpos( $sh, 'wpcpm_sreg_write' ),
		1 === substr_count( $sh, 'data-wpcpm-confirm' ),
	),
	array( true, true, true, true, true, true, true ) );
ck( 'and nothing was asked of WordPress that the stand-ins do not model', isset( $GLOBALS['unmodeled'] ) ? $GLOBALS['unmodeled'] : array(), array() );

echo "\n=== The record kept on the site ===\n";

/*
 * From the day the site keeps the students' record a registration becomes an enrollment waiting for
 * a decision, held by its address; while the record is frozen for the move it waits. The freeze is
 * the plugin's own class; the mode, the keys, the enrollments and the live tracks are stood in whole,
 * each only where the plugin's own is not loaded, the enrollments' insert recording what it is given.
 */
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-move-card.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-freeze.php';

if ( ! class_exists( 'WPCPM_People' ) ) {
	/** The one test of the mode, read from the suite's settings. */
	final class WPCPM_People {
		public static function on_site(): bool {
			return ! empty( $GLOBALS['settings']['people_on_site'] );
		}
	}
}

if ( ! class_exists( 'WPCPM_People_Keys' ) ) {
	/** The keys: the plugin's shapes, and a mint that counts up, or throws while the suite says so. */
	final class WPCPM_People_Keys {
		public static function is_enrollment_key( $value ): bool {
			return is_string( $value ) && 1 === preg_match( '/^(rec|enr)[A-Za-z0-9]{14}\z/', $value );
		}
		public static function mint_enrollment(): string {
			if ( ! empty( $GLOBALS['mint_throws'] ) ) {
				throw new Exception( 'There is no source of randomness.' );
			}

			$GLOBALS['minted'] = isset( $GLOBALS['minted'] ) ? $GLOBALS['minted'] + 1 : 1;

			return 'enrSITE' . sprintf( '%010d', $GLOBALS['minted'] );
		}
	}
}

/** What a request killed in the middle of its work throws, in the suite. */
class WPCPM_Test_Killed extends Exception {}

if ( ! class_exists( 'WPCPM_Enrollments' ) ) {
	/**
	 * The record's enrollments, as far as registration reaches them: an insert that records its
	 * arguments, refuses a key it ever held (a removed one among them) as the store does, and refuses
	 * or dies after its write when the suite says so; the one current enrollment of an account or an
	 * address; a key looked up, removed ones only when asked; and the writers that move or change one,
	 * which record any call. A callable in `$GLOBALS['enr_during_insert']` runs once inside an insert,
	 * as another request would while this one works. An insert that is made is kept among the
	 * enrollments made (`$GLOBALS['enr_made']`), as the store fires `wpcpm_enrollment_made` once for each,
	 * after its write; one that dies before its answer fires nothing. The remover records each call
	 * (`$GLOBALS['enr_removes']`: the key, the actor, and whether the registration the suite watches
	 * still held its try at that moment), refuses while the suite says so, and marks the enrollment removed.
	 */
	final class WPCPM_Enrollments {
		public static function insert( array $fields, $actor = 0, $ground = 'system', $source = '', bool $confirmed = false ) {
			// Beside the calls, so a check of one call's fields need not name it.
			$GLOBALS['enr_confirmed'][] = $confirmed;
			$GLOBALS['enr_inserts'][]   = array(
				'fields' => $fields,
				'actor'  => $actor,
				'ground' => $ground,
				'source' => $source,
			);

			if ( ! empty( $GLOBALS['enr_during_insert'] ) ) {
				$during                       = $GLOBALS['enr_during_insert'];
				$GLOBALS['enr_during_insert'] = null;
				$GLOBALS['enr_during_out'][]  = call_user_func( $during );
			}

			if ( ! empty( $GLOBALS['enr_refuse'] ) ) {
				return new WP_Error( $GLOBALS['enr_refuse'], 'This student already has a current enrollment. Close it first, or change its track.' );
			}

			if ( isset( $GLOBALS['enr'][ $fields['key'] ] ) ) {
				return new WP_Error( 'wpcpm_enr_exists', 'This enrollment key is already in use.' );
			}

			$id = 80000 + count( $GLOBALS['enr'] ) + 1;

			$GLOBALS['enr'][ $fields['key'] ] = array_merge( array( 'user_id' => 0, 'email' => '' ), $fields, array( 'post_id' => $id ) );

			if ( ! empty( $GLOBALS['enr_killed'] ) ) {
				$GLOBALS['enr_killed'] = false;

				throw new WPCPM_Test_Killed( 'The request died after the enrollment was written.' );
			}

			$GLOBALS['enr_made'][] = array( $fields['key'], isset( $fields['state'] ) ? $fields['state'] : '', (int) $actor, (string) $source );

			return $id;
		}
		public static function remove( $key, $actor ) {
			$watched = isset( $GLOBALS['watch_reg'] ) ? WPCPM_Student_Registration::registration( (int) $GLOBALS['watch_reg'] ) : null;

			$GLOBALS['enr_removes'][] = array( $key, $actor, null === $watched ? null : array_key_exists( 'enrollment_try', WPCPM_Student_Registration::outcome_of( $watched ) ) );

			if ( ! empty( $GLOBALS['enr_remove_refuse'] ) ) {
				return new WP_Error( 'wpcpm_person_locked', 'Somebody else is changing this student\'s record. Try again in a minute.' );
			}

			if ( ! isset( $GLOBALS['enr'][ $key ] ) ) {
				return new WP_Error( 'wpcpm_enr_unknown', 'There is no enrollment with that key.' );
			}

			$GLOBALS['enr'][ $key ]['removed'] = true;

			return true;
		}
		public static function current_of( $user_id, $email = '' ): int {
			foreach ( $GLOBALS['enr'] as $row ) {
				$mine = (int) $user_id > 0
					? (int) $row['user_id'] === (int) $user_id
					: 0 === (int) $row['user_id'] && strtolower( trim( (string) $row['email'] ) ) === strtolower( trim( (string) $email ) ) && '' !== trim( (string) $email );

				if ( $mine && empty( $row['removed'] ) && in_array( $row['state'], array( 'registered', 'enrolled', 'paused', 'pending' ), true ) ) {
					return (int) $row['post_id'];
				}
			}

			return 0;
		}
		/**
		 * The person seen whole, as the store's own reads one (`WPCPM_Enrollments::current_of_person()`): for an address,
		 * one it holds with no account; else one stored at it under any account; else one held by the account whose own
		 * address it is. Addresses compared lowercased and trimmed, as the store keeps them. Each question is kept
		 * (`$GLOBALS['person_asked']`).
		 */
		public static function current_of_person( $user_id, $email = '', $except = 0 ): int {
			$GLOBALS['person_asked'][] = array( (int) $user_id, (string) $email );

			$address = strtolower( trim( (string) $email ) );
			$current = static function ( $row ) use ( $except ) {
				return empty( $row['removed'] ) && (int) $row['post_id'] !== (int) $except && in_array( $row['state'], array( 'registered', 'enrolled', 'paused', 'pending' ), true );
			};
			$stored  = static function ( $row ) use ( $address ) {
				return strtolower( trim( (string) $row['email'] ) ) === $address;
			};

			if ( (int) $user_id > 0 ) {
				foreach ( $GLOBALS['enr'] as $row ) {
					if ( (int) $row['user_id'] === (int) $user_id && $current( $row ) ) {
						return (int) $row['post_id'];
					}
				}
			}

			if ( '' === $address ) {
				return 0;
			}

			foreach ( $GLOBALS['enr'] as $row ) {
				if ( 0 === (int) $row['user_id'] && $stored( $row ) && $current( $row ) ) {
					return (int) $row['post_id'];
				}
			}

			foreach ( $GLOBALS['enr'] as $row ) {
				if ( $stored( $row ) && $current( $row ) ) {
					return (int) $row['post_id'];
				}
			}

			$account = get_user_by( 'email', $address );

			if ( ! is_object( $account ) || strtolower( (string) $account->user_email ) !== $address || (int) $account->ID === (int) $user_id ) {
				return 0;
			}

			foreach ( $GLOBALS['enr'] as $row ) {
				if ( (int) $row['user_id'] === (int) $account->ID && $current( $row ) ) {
					return (int) $row['post_id'];
				}
			}

			return 0;
		}
		public static function find_by_key( $key, $with_removed = false ): int {
			// By its key, or by the Students row it came from, as the store finds one: among several
			// enrollments of one Students row, the lowest post ID, whatever order the suite wrote them in.
			$ids = array();

			foreach ( is_string( $key ) ? $GLOBALS['enr'] : array() as $row_key => $row ) {
				if ( ( $row_key === $key || ( isset( $row['students'] ) && $row['students'] === $key ) ) && ( $with_removed || empty( $row['removed'] ) ) ) {
					$ids[] = (int) $row['post_id'];
				}
			}

			return array() === $ids ? 0 : min( $ids );
		}
		public static function get( $post_id ): ?array {
			foreach ( $GLOBALS['enr'] as $row ) {
				if ( (int) $row['post_id'] === (int) $post_id ) {
					return array_merge( array( 'removed' => false ), $row );
				}
			}

			return null;
		}
		public static function patch( $post_id, array $changes, $actor, $ground ) {
			$GLOBALS['enr_changes'][] = array( 'patch', $post_id, $changes );

			return array();
		}
		public static function assign_account( $post_id, $user_id, $actor, $ground ) {
			$GLOBALS['enr_changes'][] = array( 'assign_account', $post_id, $user_id );

			return true;
		}
	}
}

if ( ! class_exists( 'WPCPM_Enrollment_States' ) ) {
	/** The states that are current, as the record reads one. */
	final class WPCPM_Enrollment_States {
		public static function is_current( $state ): bool {
			return in_array( $state, array( 'registered', 'enrolled', 'paused', 'pending' ), true );
		}
	}
}

/** Freeze the record, as `people_freeze on` leaves its option, or lift it. */
function record_freeze( $on = true ) {
	freeze_new_request();
	if ( $on ) {
		update_option( WPCPM_People_Freeze::OPT, array( 'since' => 1798412400, 'until' => 1798423200, 'by' => 0, 'moved' => 0 ), false );
	} else {
		delete_option( WPCPM_People_Freeze::OPT );
	}
}

/**
 * The process's world with the record's stand-ins emptied: the setting as given, nothing frozen, the
 * live track `track-a` under the status Developer Track, and in site mode no request the transport
 * answers: each is kept in the list and refused.
 */
function site_world( $site = true ) {
	$client = process_world();

	$GLOBALS['settings']['people_on_site'] = (bool) $site;
	$GLOBALS['enr']                        = array();
	$GLOBALS['enr_inserts']                = array();
	$GLOBALS['enr_changes']                = array();
	$GLOBALS['enr_refuse']                 = '';
	$GLOBALS['enr_killed']                 = false;
	$GLOBALS['mint_throws']                = false;
	$GLOBALS['minted']                     = 0;
	$GLOBALS['enr_during_insert']          = null;
	$GLOBALS['enr_during_out']             = array();
	$GLOBALS['mail_dies']                  = false;
	$GLOBALS['live_tracks']                = array(
		'Developer Track' => array( 'key' => 'track-a', 'label' => 'Developer Track' ),
		'Designer Track'  => array( 'key' => 'track-b', 'label' => 'Designer Track' ),
	);

	record_freeze( false );

	if ( $site ) {
		$GLOBALS['airtable']          = array();
		$GLOBALS['transport_refuses'] = true;
	}

	return $client;
}

/** In site mode no request reached Airtable in the block just run. */
function no_request( $block ) {
	ck( '   and no request reached Airtable (' . $block . ')', $GLOBALS['sent'], array() );
}

/** The answers of the site-mode student: a new address, a name in a Latin script with marks, the live track asked. */
function site_answers( array $more = array() ) {
	return array_merge(
		array(
			'email'       => 'pad@example.org',
			'tutor_email' => 'tutor@example.org',
			'name'        => 'Pădure Înaltă',
			'track'       => 'Developer Track',
			'track_name'  => 'Developer Track',
			'languages'   => array( 'polish', 'English' ),
			'access'      => '',
		),
		$more
	);
}

/** One insert's fields, without the minted key. */
function inserted_fields( $n = 0 ) {
	// None made: no fields, so a check that reads one fails by its name and the suite goes on.
	$fields = isset( $GLOBALS['enr_inserts'][ $n ]['fields'] ) ? $GLOBALS['enr_inserts'][ $n ]['fields'] : array( 'registration' => array() );

	unset( $fields['key'] );

	return $fields;
}

/** A registration's meta as stored, but the time it settled (the code reads `time()` there). */
function reg_meta( $id ) {
	$meta = isset( $GLOBALS['pmeta'][ $id ] ) ? $GLOBALS['pmeta'][ $id ] : array();

	unset( $meta[ WPCPM_Student_Registration::META_SETTLED ] );

	return $meta;
}

/**
 * A registration queued this many hours before PHP's own clock: `held_for()` reads `time()`, which a
 * suite cannot hold still, so the time it was queued is moved instead.
 */
function queued_hours_ago( $id, $hours ) {
	update_post_meta( $id, WPCPM_Student_Registration::META_QUEUED, time() - $hours * HOUR_IN_SECONDS );

	return $id;
}

/** A method that may not be built yet: its answer, or `missing`. */
function call_if_built( $class, $method, ...$args ) {
	return method_exists( $class, $method ) ? call_user_func_array( array( $class, $method ), $args ) : 'missing';
}

echo "\n--- Off and not frozen: settle() as today, request for request ---\n";

/** The answers of the student the off recording follows, on example.org. */
function off_answers() {
	return array( 'email' => 'ada@example.org', 'tutor_email' => 'tutor@example.org' );
}

/**
 * What `settle()` does with the setting off and no freeze, for each of today's four outcomes: the
 * answer, the state, the outcome, the registration's meta, every request, every email and every post
 * write. The posts are numbered from one place, so the recording reads the same on every run.
 */
function off_recording() {
	global $T;

	$out = array();

	foreach ( array( 'account', 'already by a registration', 'already by a Students row', 'written' ) as $case ) {
		$client             = site_world( false );
		$GLOBALS['next_id'] = 61000;

		if ( 'account' === $case ) {
			an_account( 77, 'Ada Account', 'Ada@Example.org', array( 'wpcpm_student' ) );
		} elseif ( 'already by a registration' === $case ) {
			WPCPM_Student_Registration::set_state( waiting_reg( off_answers() ), WPCPM_Student_Registration::STATE_WRITTEN, array( 'record' => 'recSTUDENTROW0001' ) );
		} elseif ( 'already by a Students row' === $case ) {
			airtable_holds( array( 'recEXISTINGROW001' ) );
		}

		$id     = waiting_reg( off_answers() );
		$result = WPCPM_Student_Registration_Process::process( $id, $client, $T );

		$out[ $case ] = array(
			'result'   => $result,
			'state'    => reg_state( $id ),
			'outcome'  => reg_outcome( $id ),
			'meta'     => reg_meta( $id ),
			'requests' => array_map(
				static function ( $request ) {
					return array( $request['url'], isset( $request['args']['method'] ) ? $request['args']['method'] : 'GET', isset( $request['args']['body'] ) ? $request['args']['body'] : '' );
				},
				$GLOBALS['sent']
			),
			'mail'     => $GLOBALS['mail'],
			'posts'    => $GLOBALS['updated_posts'],
			'inserts'  => $GLOBALS['enr_inserts'],
		);
	}

	return $out;
}

$recording = off_recording();

ck( 'the recording holds each of the four, with the answer today\'s code gives',
	array_map( static function ( $one ) { return array( $one['result'], $one['state'], count( $one['requests'] ), count( $one['mail'] ) ); }, $recording ),
	array(
		'account'                   => array( 'account', 'account', 0, 1 ),
		'already by a registration' => array( 'already', 'already', 0, 1 ),
		'already by a Students row' => array( 'already', 'already', 1, 1 ),
		'written'                   => array( 'written', 'written', 4, 1 ),
	) );
// A repeat filed under its holder now gets its pointer before its answers are deleted, so the pointer comes
// before its outcome among its meta. Put back where the code before wrote it, last, the recording is the
// one taken then, byte for byte: the same values, the same requests, the same emails and post writes. The digest was
// taken again when the received, the account and the already registered emails came to say "an Administrator"
// where they said "a program manager": their sentences are the only difference.
$as_before = $recording;
$pointer   = $as_before['already by a registration']['meta'][ WPCPM_Student_Registration::META_FIRST ] ?? null;

unset( $as_before['already by a registration']['meta'][ WPCPM_Student_Registration::META_FIRST ] );
$as_before['already by a registration']['meta'][ WPCPM_Student_Registration::META_FIRST ] = $pointer;

ck( 'and, request for request, email for email and write for write, it is the recording taken on the code before the record was kept on the site',
	md5( serialize( $as_before ) ),
	'9ce5ebfe75aeb9c3b5d35c3cfccfa3ee' );
ck( '   but for the place of the repeat\'s pointer, written now before its answers go and its outcome is set',
	array_slice( array_keys( $recording['already by a registration']['meta'] ), -2 ),
	array( WPCPM_Student_Registration::META_FIRST, WPCPM_Student_Registration::META_OUTCOME ) );

$client = site_world( false );
$old    = queued_hours_ago( waiting_reg( off_answers() ), 100 );
$new    = waiting_reg( off_answers() );
$holder = WPCPM_Student_Registration::held_for( WPCPM_Student_Registration::email_hash( 'ada@example.org' ), $new );

ck( 'off: a waiting registration queued 100 hours ago still holds its address, as today',
	null === $holder ? null : (int) $holder->ID,
	$old );

echo "\n--- Frozen, the setting off: a registration waits, and the hourly run does nothing ---\n";

$client = site_world( false );
record_freeze();

$id     = waiting_reg( off_answers() );
$result = WPCPM_Student_Registration_Process::process( $id, $client, $T );

ck( 'frozen: process() answers waiting, asks Airtable nothing, sends nothing, notes no try and leaves it waiting',
	array( $result, $GLOBALS['sent'], $GLOBALS['mail'], reg_state( $id ), reg_outcome( $id )['tries'], $GLOBALS['enr_inserts'] ),
	array( 'waiting', array(), array(), 'waiting', 0, array() ) );

$spam = WPCPM_Student_Registration::store( stored_answers( array( 'email' => 'bot@example.org' ) ), 'spam', array(), $consent );
update_post_meta( $spam, WPCPM_Student_Registration::META_SETTLED, $T - 40 * DAY_IN_SECONDS );

// The run lock held by another run: a run that asked for it would answer busy.
$held_run = WPCPM_Lock::take( WPCPM_Student_Registration_Process::RUN_LOCK, 60 );
$run      = WPCPM_Student_Registration_Process::run_hourly( $T, $client );
WPCPM_Lock::release( WPCPM_Student_Registration_Process::RUN_LOCK, $held_run );

ck( 'frozen: the hourly run answers every count 0, asks for no run lock, tries nothing and purges nothing (a spam registration past its days is still there)',
	array( $run, reg_state( $id ), null !== get_post( $spam ), $GLOBALS['sent'] ),
	array(
		array( 'tried' => 0, 'written' => 0, 'settled' => 0, 'waiting' => 0, 'failed' => 0, 'busy' => false, 'languages_error' => '' ),
		'waiting',
		true,
		array(),
	) );

record_freeze( false );
$run = WPCPM_Student_Registration_Process::run_hourly( $T, $client );

ck( '   and once the freeze is lifted the next run writes it and purges the spam, as today',
	array( $run['written'], reg_state( $id ), null === get_post( $spam ) ),
	array( 1, 'written', true ) );

echo "\n--- Site mode: a registration becomes an enrollment waiting for a decision ---\n";

$client = site_world();
$id     = waiting_reg( site_answers() );
$result = WPCPM_Student_Registration_Process::process( $id, $client, $T );
$key    = isset( $GLOBALS['enr_inserts'][0]['fields']['key'] ) ? $GLOBALS['enr_inserts'][0]['fields']['key'] : '';

ck( 'site mode: one insert, of a key the site minted, at Waiting for a decision, held by the address (user_id 0), on the system ground, from a registration',
	array(
		$result,
		count( $GLOBALS['enr_inserts'] ),
		$key,
		isset( $GLOBALS['enr_inserts'][0] ) ? array( $GLOBALS['enr_inserts'][0]['actor'], $GLOBALS['enr_inserts'][0]['ground'], $GLOBALS['enr_inserts'][0]['source'] ) : null,
	),
	array( 'written', 1, 'enrSITE0000000001', array( 0, 'system', 'registration' ) ) );
ck( 'its fields: the name, the address, the school, the live track\'s key for the status asked, the dates, and the answers under the Students columns\' names, the languages by their names',
	isset( $GLOBALS['enr_inserts'][0] ) ? inserted_fields() : null,
	array(
		'user_id'      => 0,
		'state'        => 'registered',
		'name'         => 'Pădure Înaltă',
		'email'        => 'pad@example.org',
		'institution'  => 'recINSTITUTION001',
		'track'        => 'track-a',
		'start'        => '2026-12-01',
		'end'          => '2027-03-31',
		'registration' => array(
			'Full Name'                          => 'Pădure Înaltă',
			'Email'                              => 'pad@example.org',
			'Educational Institutions'           => 'Example University',
			'Your field of study'                => 'technology & engineering',
			'Tutor '                             => 'Tutor Example',
			'Tutor email'                        => 'tutor@example.org',
			'Start Date'                         => '2026-12-01',
			'End Date'                           => '2027-03-31',
			'Total hours'                        => '150.5',
			'Languages'                          => 'Polish, English',
			'Prefered language'                  => 'English',
			'English and proactivity acceptance' => '1',
			'Requested track'                    => 'Developer Track',
		),
	) );
ck( 'the registration is written, its outcome the enrollment\'s key, and the received email goes once, to the address',
	array( reg_state( $id ), reg_outcome( $id )['enrollment'] ?? null, reg_outcome( $id )['record'], mail_log() ),
	array( 'written', 'enrSITE0000000001', '', array( 'student-registration-received to pad@example.org' ) ) );
ck( 'no request reached Airtable, none of the three Airtable keys of the answer is written, and nothing was moved or given an account',
	array( $GLOBALS['sent'], array_key_exists( 'airtable', inserted_fields() ), array_key_exists( 'access', inserted_fields() ), array_key_exists( 'Accessibility needs', inserted_fields()['registration'] ), array_key_exists( 'Privacy Policy Compliance', inserted_fields()['registration'] ), $GLOBALS['enr_changes'] ),
	array( array(), false, false, false, false, array() ) );

$process_src = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-registration-process.php' );
$body        = form_method_body( $process_src, 'to_enrollment' ) . form_method_body( $process_src, 'registration_answers' );

preg_match_all( '/WPCPM_Student_Airtable_Row::([A-Za-z_]+)/', $body, $row_calls );

ck( 'the site\'s path names nothing of the Airtable row but its list of answers and the site\'s two copies of names (read off the source)',
	array_values( array_unique( $row_calls[1] ) ),
	array( 'institution_links', 'languages', 'ANSWERS' ) );

$client = site_world();
an_account( 81, 'Pad Account', 'Pad@Example.org', array( 'subscriber' ) );
$id     = waiting_reg( site_answers() );
$result = WPCPM_Student_Registration_Process::process( $id, $client, $T );

ck( 'site mode, an account has the address and holds no enrollment: one enrollment, held by the address (user_id 0), and no account email',
	array( $result, count( $GLOBALS['enr_inserts'] ), inserted_fields()['user_id'] ?? null, mail_log(), reg_outcome( $id )['user'] ),
	array( 'written', 1, 0, array( 'student-registration-received to pad@example.org' ), 0 ) );

no_request( 'the account with the address' );

echo "\n--- Site mode: the one-current rule ---\n";

$client = site_world();
$GLOBALS['enr']['recOTHERSCHOOL001'] = array( 'key' => 'recOTHERSCHOOL001', 'user_id' => 0, 'email' => 'pad@example.org', 'state' => 'enrolled', 'institution' => 'recINSTITUTION002', 'post_id' => 79001 );
$id      = waiting_reg( site_answers( array( 'email' => '  PAD@Example.ORG ' ) ) );
$result  = WPCPM_Student_Registration_Process::process( $id, $client, $T );
$fields  = WPCPM_Student_Registration::fields_of( WPCPM_Student_Registration::registration( $id ) );

ck( 'the address, typed in another case and with spaces, holds a current enrollment at another school: no insert, nothing moved, filed already with its answers and its name, the already email once',
	array( $result, $GLOBALS['enr_inserts'], $GLOBALS['enr_changes'], reg_state( $id ), $fields['name'] ?? null, WPCPM_Student_Registration::registration( $id )->post_title, mail_log(), $GLOBALS['sent'] ),
	array( 'already', array(), array(), 'already', 'Pădure Înaltă', 'Pădure Înaltă', array( 'student-registration-already to PAD@Example.ORG' ), array() ) );

$client = site_world();
an_account( 82, 'Pad Account', 'pad@example.org', array( 'wpcpm_student' ) );
$GLOBALS['enr']['recACCOUNTS00001'] = array( 'key' => 'recACCOUNTS00001', 'user_id' => 82, 'email' => 'pad.old@example.org', 'state' => 'paused', 'post_id' => 79002 );
$id     = waiting_reg( site_answers() );
$result = WPCPM_Student_Registration_Process::process( $id, $client, $T );

ck( 'apart, the account that has the address holds a current enrollment: no insert, nothing moved, already with its answers kept, the already email once',
	array( $result, $GLOBALS['enr_inserts'], $GLOBALS['enr_changes'], reg_state( $id ), WPCPM_Student_Registration::name_of( WPCPM_Student_Registration::registration( $id ) ), mail_log() ),
	array( 'already', array(), array(), 'already', 'Pădure Înaltă', array( 'student-registration-already to pad@example.org' ) ) );

$client = site_world();
$GLOBALS['enr']['recCLOSED0000001'] = array( 'key' => 'recCLOSED0000001', 'user_id' => 0, 'email' => 'pad@example.org', 'state' => 'graduated', 'post_id' => 79003 );
$id = waiting_reg( site_answers() );

ck( 'an enrollment of the address that is closed holds nothing: the enrollment is made',
	array( WPCPM_Student_Registration_Process::process( $id, $client, $T ), count( $GLOBALS['enr_inserts'] ) ),
	array( 'written', 1 ) );

$client = site_world();
an_account( 83, 'Stored Elsewhere', 'own@example.org', array( 'wpcpm_student' ) );
$GLOBALS['enr']['recSTOREDAT00001'] = array( 'key' => 'recSTOREDAT00001', 'user_id' => 83, 'email' => 'stored@example.org', 'state' => 'enrolled', 'post_id' => 79004 );
$GLOBALS['person_asked']            = array();
$id     = waiting_reg( site_answers( array( 'email' => 'Stored@Example.org' ) ) );
$result = WPCPM_Student_Registration_Process::process( $id, $client, $T );

ck( 'an account\'s current enrollment stored at another address, registered again from that stored address: already, no insert, nothing moved, the already email once; the store was asked once, for the address alone',
	array( $result, $GLOBALS['enr_inserts'], $GLOBALS['enr_changes'], reg_state( $id ), mail_log(), $GLOBALS['person_asked'] ),
	array( 'already', array(), array(), 'already', array( 'student-registration-already to Stored@Example.org' ), array( array( 0, 'Stored@Example.org' ) ) ) );

$client = site_world();
an_account( 83, 'Stored Elsewhere', 'own@example.org', array( 'wpcpm_student' ) );
$GLOBALS['enr']['recSTOREDAT00001'] = array( 'key' => 'recSTOREDAT00001', 'user_id' => 83, 'email' => 'stored@example.org', 'state' => 'graduated', 'post_id' => 79004 );
$id = waiting_reg( site_answers( array( 'email' => 'stored@example.org' ) ) );

ck( 'and once that enrollment is closed it holds nothing: the enrollment is made',
	array( WPCPM_Student_Registration_Process::process( $id, $client, $T ), count( $GLOBALS['enr_inserts'] ) ),
	array( 'written', 1 ) );
unset( $GLOBALS['person_asked'] );

no_request( 'the one-current rule' );

echo "\n--- Site mode: a waiting registration holds the address for 72 hours only ---\n";

$client = site_world();
$early  = queued_hours_ago( waiting_reg( site_answers() ), 10 );
$id     = waiting_reg( site_answers( array( 'name' => 'Pad Again' ) ) );
$result = WPCPM_Student_Registration_Process::process( $id, $client, $T );

ck( 'another waiting registration of the address queued 10 hours ago holds it: already, as today, and no insert',
	array( $result, (int) get_post_meta( $id, WPCPM_Student_Registration::META_FIRST, true ), $GLOBALS['enr_inserts'] ),
	array( 'already', $early, array() ) );

$client = site_world();
$early  = queued_hours_ago( waiting_reg( site_answers() ), 80 );
$id     = waiting_reg( site_answers() );
$result = WPCPM_Student_Registration_Process::process( $id, $client, $T );

ck( 'queued 80 hours ago, past the 72, it holds nothing: the enrollment is made',
	array( $result, count( $GLOBALS['enr_inserts'] ), reg_outcome( $id )['enrollment'] ?? null ),
	array( 'written', 1, 'enrSITE0000000001' ) );

record_freeze();

$holder = WPCPM_Student_Registration::held_for( WPCPM_Student_Registration::email_hash( 'pad@example.org' ), $id + 1 );

ck( 'during the freeze a written registration whose enrollment is current holds its address, and the waiting one queued 80 hours ago is passed over',
	null === $holder ? null : (int) $holder->ID,
	$id );

record_freeze( false );
$client = site_world();
$stale  = queued_hours_ago( waiting_reg( site_answers() ), 80 );
record_freeze();

ck( '   and the one queued 80 hours ago holds nothing then',
	WPCPM_Student_Registration::held_for( WPCPM_Student_Registration::email_hash( 'pad@example.org' ), $stale + 1 ),
	null );

no_request( 'the 72 hours' );

echo "\n--- Site mode: the accessibility needs ---\n";

$client = site_world();
$id     = waiting_reg( site_answers( array( 'access' => '  Screen reader ' ) ) );
WPCPM_Student_Registration_Process::process( $id, $client, $T );

ck( 'access "Screen reader" is passed, trimmed, as access, and in no answer', array( inserted_fields()['access'] ?? null, array_key_exists( 'Accessibility needs', inserted_fields()['registration'] ) ), array( 'Screen reader', false ) );

$client = site_world();
$id     = waiting_reg( site_answers( array( 'access' => '   ' ) ) );
WPCPM_Student_Registration_Process::process( $id, $client, $T );

ck( 'empty, it is not passed', array_key_exists( 'access', inserted_fields() ), false );

no_request( 'the accessibility needs' );

echo "\n--- Site mode: the track asked ---\n";

foreach ( array( 'not-sure' => array( 'not-sure', 'Not sure yet' ), 'none' => array( '', '' ), 'a track no longer live' => array( 'Old Track', 'Old Track' ) ) as $what => $pair ) {
	$client = site_world();
	$id     = waiting_reg( site_answers( array( 'track' => $pair[0], 'track_name' => $pair[1] ) ) );
	WPCPM_Student_Registration_Process::process( $id, $client, $T );

	ck( 'the track asked as ' . $what . ': the enrollment has no track', inserted_fields()['track'] ?? null, '' );
}

no_request( 'the track asked' );

echo "\n--- to_enrollment() for the switch ---\n";

// Site mode with the freeze still held: the switch between its last two steps.
$client = site_world();
record_freeze();
$id     = waiting_reg( site_answers() );
$answer = call_if_built( 'WPCPM_Student_Registration_Process', 'to_enrollment', $id, array( 'now' => $T, 'notify' => false ) );

ck( 'with notify false: the enrollment\'s key, source switch, the registration written, no email at all',
	array( $answer, $GLOBALS['enr_inserts'][0]['source'] ?? null, reg_state( $id ), $GLOBALS['mail'] ),
	array( 'enrSITE0000000001', 'switch', 'written', array() ) );
ck( 'called again: already, and no second insert, no email',
	array( call_if_built( 'WPCPM_Student_Registration_Process', 'to_enrollment', $id, array( 'now' => $T, 'notify' => false ) ), count( $GLOBALS['enr_inserts'] ), $GLOBALS['mail'] ),
	array( 'already', 1, array() ) );
record_freeze( false );

ck( '   and so with notify true once the freeze is lifted', array( call_if_built( 'WPCPM_Student_Registration_Process', 'to_enrollment', $id, array( 'now' => $T ) ), count( $GLOBALS['enr_inserts'] ), $GLOBALS['mail'] ), array( 'already', 1, array() ) );

$client = site_world( false );
record_freeze();
$id     = waiting_reg( site_answers() );
$answer = call_if_built( 'WPCPM_Student_Registration_Process', 'to_enrollment', $id, array( 'now' => $T, 'notify' => false ) );

ck( 'frozen, the setting still off, with notify false (the switch\'s step 2): the enrollment is made, source switch, the registration written, no email',
	array( $answer, count( $GLOBALS['enr_inserts'] ), $GLOBALS['enr_inserts'][0]['source'] ?? null, reg_state( $id ), $GLOBALS['mail'], $GLOBALS['sent'] ),
	array( 'enrSITE0000000001', 1, 'switch', 'written', array(), array() ) );

$client = site_world();
record_freeze();
$id     = waiting_reg( site_answers() );
$answer = call_if_built( 'WPCPM_Student_Registration_Process', 'to_enrollment', $id, array( 'now' => $T ) );

ck( 'frozen, with notify true: waiting, no insert, nothing written on the registration, no email',
	array( $answer, $GLOBALS['enr_inserts'], reg_state( $id ), reg_outcome( $id )['tries'], array_key_exists( 'enrollment', reg_outcome( $id ) ), $GLOBALS['mail'] ),
	array( 'waiting', array(), 'waiting', 0, false, array() ) );

record_freeze( false );

ck( 'a post that is no registration is refused',
	is_wp_error( call_if_built( 'WPCPM_Student_Registration_Process', 'to_enrollment', reg_plain_post(), array( 'now' => $T ) ) ),
	true );

no_request( 'to_enrollment() for the switch' );

echo "\n--- Site mode, the freeze held between the setting and its lifting ---\n";

$client = site_world();
record_freeze();
$id     = waiting_reg( site_answers() );

ck( 'site mode and frozen (the switch between its last two steps): process() waits, and writes, asks and sends nothing',
	array( WPCPM_Student_Registration_Process::process( $id, $client, $T ), $GLOBALS['enr_inserts'], $GLOBALS['mail'], $GLOBALS['sent'], reg_outcome( $id )['tries'] ),
	array( 'waiting', array(), array(), array(), 0 ) );

record_freeze( false );

ck( '   and in the minute the freeze is lifted it is made, once',
	array( WPCPM_Student_Registration_Process::process( $id, $client, $T + 60 ), count( $GLOBALS['enr_inserts'] ), mail_log() ),
	array( 'written', 1, array( 'student-registration-received to pad@example.org' ) ) );

no_request( 'the freeze between the last two steps' );

echo "\n--- Site mode: a try that does not settle ---\n";

$client                 = site_world();
$GLOBALS['mint_throws'] = true;
$id                     = waiting_reg( site_answers() );
$result                 = WPCPM_Student_Registration_Process::process( $id, $client, $T );

ck( 'no key could be made: waiting, the try noted in the plan\'s words, nothing inserted, no email',
	array( $result, reg_state( $id ), reg_outcome( $id )['tries'], reg_outcome( $id )['error'], $GLOBALS['enr_inserts'], $GLOBALS['mail'] ),
	array( 'waiting', 'waiting', 1, 'The site could not make a key for the enrollment. It is tried again within the hour.', array(), array() ) );

$client                = site_world();
$GLOBALS['enr_refuse'] = 'wpcpm_enr_write';
$id                    = waiting_reg( site_answers() );
$result                = WPCPM_Student_Registration_Process::process( $id, $client, $T );

ck( 'the insert refused: waiting, the try noted with the refusal\'s code and not its sentence, no email',
	array( $result, reg_state( $id ), reg_outcome( $id )['error'], $GLOBALS['mail'] ),
	array( 'waiting', 'waiting', 'wpcpm_enr_write', array() ) );

$GLOBALS['enr_refuse'] = '';
update_post_meta( $id, WPCPM_Student_Registration::META_QUEUED, $T - 73 * HOUR_IN_SECONDS );
$GLOBALS['enr_refuse'] = 'wpcpm_person_locked';

ck( '   refused again past the 72 hours: failed, as a registration Airtable never took',
	array( WPCPM_Student_Registration_Process::process( $id, $client, $T ), reg_state( $id ), reg_outcome( $id )['error'] ),
	array( 'failed', 'failed', 'wpcpm_person_locked' ) );

$GLOBALS['enr_refuse'] = '';

ck( '   and Write it now makes it, with the key it minted first, once',
	array( WPCPM_Student_Registration_Process::process( $id, $client, $T ), reg_state( $id ), reg_outcome( $id )['enrollment'] ?? null, count( $GLOBALS['enr'] ), mail_log() ),
	array( 'written', 'written', 'enrSITE0000000001', 1, array( 'student-registration-received to pad@example.org' ) ) );

no_request( 'a try that does not settle' );

echo "\n--- Site mode: a request killed between the insert and the registration's own mark ---\n";

$client                = site_world();
$GLOBALS['enr_killed'] = true;
$id                    = waiting_reg( site_answers() );
$killed                = '';

try {
	WPCPM_Student_Registration_Process::process( $id, $client, $T );
} catch ( WPCPM_Test_Killed $e ) {
	$killed = $e->getMessage();
}

ck( 'the request died once the enrollment was written: the registration still waits, and the key it was making is on it as a try, not as an enrollment',
	array( '' !== $killed, reg_state( $id ), reg_outcome( $id )['enrollment_try'] ?? null, array_key_exists( 'enrollment', reg_outcome( $id ) ), count( $GLOBALS['enr'] ), $GLOBALS['mail'] ),
	array( true, 'waiting', 'enrSITE0000000001', false, 1, array() ) );

$run = WPCPM_Student_Registration_Process::run_hourly( $T + 3600, $client );

ck( 'the next run neither loses the person nor makes them twice: the enrollment it finds by that key is taken for its own, the registration written, the received email sent once',
	array( $run['written'], reg_state( $id ), reg_outcome( $id )['enrollment'] ?? null, count( $GLOBALS['enr_inserts'] ), count( $GLOBALS['enr'] ), $GLOBALS['minted'], mail_log() ),
	array( 1, 'written', 'enrSITE0000000001', 1, 1, 1, array( 'student-registration-received to pad@example.org' ) ) );

no_request( 'the killed request' );

echo "\n--- Site mode: the same person registering twice in one second ---\n";

$client = site_world();
$one    = waiting_reg( site_answers(), 0 );
$two    = waiting_reg( site_answers( array( 'email' => 'Pad@Example.org ', 'name' => 'Pad Twice' ) ), 0 );

// The second request comes while the first holds the address's lock.
$lock  = WPCPM_Student_Registration::lock_name( ' PAD@example.ORG' );
$token = WPCPM_Lock::take( $lock, 60 );

ck( 'while one request holds the address\'s lock (taken in another case and spacing), the other is busy and writes nothing',
	array( WPCPM_Student_Registration_Process::process( $two, $client, $T ), $GLOBALS['enr_inserts'], reg_state( $two ) ),
	array( 'busy', array(), 'waiting' ) );

WPCPM_Lock::release( $lock, $token );

ck( 'then each in turn: the first makes the one enrollment, the second is filed under it with no answers and no name, its enrollment being current',
	array(
		WPCPM_Student_Registration_Process::process( $one, $client, $T ),
		WPCPM_Student_Registration_Process::process( $two, $client, $T ),
		count( $GLOBALS['enr_inserts'] ),
		(int) get_post_meta( $two, WPCPM_Student_Registration::META_FIRST, true ),
		WPCPM_Student_Registration::fields_of( WPCPM_Student_Registration::registration( $two ) ),
		mail_log(),
	),
	array( 'written', 'already', 1, $one, array(), array( 'student-registration-received to pad@example.org', 'student-registration-already to Pad@Example.org' ) ) );
no_request( 'twice in one second' );

$client = site_world();
$one    = waiting_reg( site_answers() );
$two    = waiting_reg( site_answers( array( 'email' => 'PAD@example.org' ) ) );

// The second registration of the address is made into an enrollment while the first is being inserted.
$GLOBALS['enr_during_insert'] = static function () use ( $two ) {
	return WPCPM_Student_Registration_Process::to_enrollment( $two, array( 'now' => 1800000000 ) );
};

ck( 'two calls at once for two registrations of one address: the one inside the other\'s insert is busy and writes nothing, and one enrollment is made',
	array( WPCPM_Student_Registration_Process::to_enrollment( $one, array( 'now' => $T ) ), $GLOBALS['enr_during_out'], reg_state( $two ), count( $GLOBALS['enr'] ) ),
	array( 'enrSITE0000000001', array( 'busy' ), 'waiting', 1 ) );
ck( '   and the second, tried again, is already', array( WPCPM_Student_Registration_Process::to_enrollment( $two, array( 'now' => $T ) ), count( $GLOBALS['enr'] ) ), array( 'already', 1 ) );

echo "\n--- Site mode: the hourly run ---\n";

$client = site_world();
$id     = waiting_reg( site_answers() );
update_option( WPCPM_Student_Airtable_Row::LANGUAGES_OPTION, array( 'read' => 1, 'table' => 'tblLANGUAGES00001', 'names' => links()['languages'], 'stale' => true ), false );
$run = WPCPM_Student_Registration_Process::run_hourly( $T );

ck( 'site mode: the hourly run makes the enrollment and asks Airtable nothing, not even for the languages a day old',
	array( $run, reg_state( $id ), $GLOBALS['sent'] ),
	array(
		array( 'tried' => 1, 'written' => 1, 'settled' => 1, 'waiting' => 0, 'failed' => 0, 'busy' => false, 'languages_error' => '' ),
		'written',
		array(),
	) );

no_request( 'the hourly run' );

echo "\n--- Nothing a student typed in a try, a history row or an error ---\n";

$typed = array();

foreach ( array( 'mint', 'refuse' ) as $how ) {
	$client                 = site_world();
	$GLOBALS['mint_throws'] = 'mint' === $how;
	$GLOBALS['enr_refuse']  = 'refuse' === $how ? 'wpcpm_enr_write' : '';
	$id                     = waiting_reg( site_answers() );
	WPCPM_Student_Registration_Process::process( $id, $client, $T );

	$error = (string) reg_outcome( $id )['error'];

	$typed[ $how ] = array( false !== stripos( $error, 'pad@example.org' ), false !== strpos( $error, 'Pădure' ) );
}

ck( 'a try that did not settle notes no name and no address', $typed, array( 'mint' => array( false, false ), 'refuse' => array( false, false ) ) );

no_request( 'the notes of a try' );

echo "\n--- back_to_waiting() ---\n";

/** A written registration whose outcome names both a Students row and an enrollment, as no writer leaves one. */
function written_reg_by_hand() {
	$id = waiting_reg( array( 'email' => 'both@example.org' ) );

	WPCPM_Student_Registration::set_state( $id, WPCPM_Student_Registration::STATE_WRITTEN, array( 'record' => 'recSTUDENTROW0001', 'enrollment' => 'enrSITE0000000009' ) );

	return $id;
}

$client = site_world();
$made   = waiting_reg( site_answers() );
WPCPM_Student_Registration_Process::process( $made, $client, $T );

$back_answer = call_if_built( 'WPCPM_Student_Registration', 'back_to_waiting', $made );

ck( 'a registration the site made into an enrollment goes back: waiting, queued now, not settled, its outcome cleared as requeue() leaves a spam one, but that it went back and that its email went',
	array( $back_answer, reg_state( $made ), abs( (int) get_post_meta( $made, WPCPM_Student_Registration::META_QUEUED, true ) - time() ) < 5, isset( $GLOBALS['pmeta'][ $made ][ WPCPM_Student_Registration::META_SETTLED ] ), get_post_meta( $made, WPCPM_Student_Registration::META_OUTCOME, true ) ),
	array( true, 'waiting', true, false, array( 'back' => true, 'mail' => 'sent' ) ) );

// The address nobody confirmed, made into an enrollment, put back and made into another: never said to be confirmed.
$back_said = $GLOBALS['enr_confirmed'];
WPCPM_Student_Registration_Process::process( $made, $client, $T );
ck( '   and nobody having confirmed its address, neither the enrollment it made nor the one it makes again says so', array( end( $back_said ), end( $GLOBALS['enr_confirmed'] ), WPCPM_Student_Registration::address_confirmed( $made ) ), array( false, false, false ) );

$spam_one = WPCPM_Student_Registration::store( stored_answers( array( 'email' => 'bot@example.org' ) ), 'spam', array(), $consent );
$wait_one = waiting_reg( array( 'email' => 'wait@example.org' ) );
$air_one  = waiting_reg( array( 'email' => 'air@example.org' ) );
WPCPM_Student_Registration::set_state( $air_one, WPCPM_Student_Registration::STATE_WRITTEN, array( 'record' => 'recSTUDENTROW0001' ) );

$refusals = array();

foreach ( array( 'spam' => $spam_one, 'waiting' => $wait_one, 'written to Airtable' => $air_one ) as $what => $reg ) {
	$before = reg_meta( $reg );
	$answer = call_if_built( 'WPCPM_Student_Registration', 'back_to_waiting', $reg );

	$refusals[ $what ] = array( is_wp_error( $answer ) ? $answer->get_error_code() : $answer, is_wp_error( $answer ) ? $answer->get_error_message() : '', reg_meta( $reg ) === $before );
}

ck( 'a spam one, a waiting one and one written to Airtable are refused, each unchanged',
	$refusals,
	array_fill_keys( array( 'spam', 'waiting', 'written to Airtable' ), array( 'wpcpm_sreg_back', 'Only a registration the site made into an enrollment can go back to waiting.', true ) ) );
$both = written_reg_by_hand();

ck( 'a registration whose outcome holds both a Students row and an enrollment, built by hand, is refused all the same',
	array( is_wp_error( WPCPM_Student_Registration::back_to_waiting( $both ) ) ? WPCPM_Student_Registration::back_to_waiting( $both )->get_error_code() : 'taken', reg_state( $both ) ),
	array( 'wpcpm_sreg_back', 'written' ) );
ck( 'and requeue() still takes a spam one alone, which in site mode is put back to ask for its link', array( WPCPM_Student_Registration::requeue( $air_one ), WPCPM_Student_Registration::requeue( $spam_one ), reg_state( $spam_one ) ), array( false, true, 'unconfirmed' ) );

no_request( 'back_to_waiting()' );

echo "\n--- The way back: nobody hears twice ---\n";

/** Turn the site back to Airtable's copies, Airtable answering a create, no Students row holding the address. */
function back_to_copies() {
	global $languages_answer;

	$GLOBALS['settings']['people_on_site'] = false;
	$GLOBALS['transport_refuses']          = false;
	$GLOBALS['airtable']                   = array( 'schema' => schema_answer(), 'languages' => $languages_answer, 'find_report' => api_answer( 200, array( 'records' => array() ) ), 'create' => api_answer( 200, array( 'records' => array( array( 'id' => 'recSTUDENTROW0001', 'fields' => array() ) ) ) ) );
	airtable_holds( array() );
	$GLOBALS['mail'] = array();
}

// Told on the site: the registration made an enrollment and its received email went.
$client = site_world();
$told   = waiting_reg( site_answers() );
WPCPM_Student_Registration_Process::process( $told, $client, $T );
$told_on_site = mail_log();
$told_back    = WPCPM_Student_Registration::back_to_waiting( $told );

ck( 'made on the site, the received email went once; back to waiting, the outcome keeps that it went back and that the email went, and nothing else',
	array( $told_on_site, $told_back, reg_state( $told ), get_post_meta( $told, WPCPM_Student_Registration::META_OUTCOME, true ) ),
	array( array( 'student-registration-received to pad@example.org' ), true, 'waiting', array( 'back' => true, 'mail' => 'sent' ) ) );

back_to_copies();

ck( 'the hourly run writes it to Airtable after the way back, and the student is not told a second time',
	array( WPCPM_Student_Registration_Process::process( $told, $client, $T ), reg_outcome( $told )['record'], mail_log(), reg_outcome( $told )['mail'] ),
	array( 'written', 'recSTUDENTROW0001', array(), 'sent' ) );

// Made at the switch with nothing sent: its mail empty, so the hourly run tells the student, once.
$client = site_world();
$silent = waiting_reg( site_answers() );
WPCPM_Student_Registration::set_state( $silent, WPCPM_Student_Registration::STATE_WRITTEN, array( 'enrollment' => 'enrSITE0000000077' ) );
WPCPM_Student_Registration::back_to_waiting( $silent );
back_to_copies();

ck( 'one made at the switch with nothing sent goes back with only that it went back, and the hourly run sends the received email once',
	array( get_post_meta( $silent, WPCPM_Student_Registration::META_OUTCOME, true ), WPCPM_Student_Registration_Process::process( $silent, $client, $T ), mail_log(), reg_outcome( $silent )['mail'] ),
	array( array( 'back' => true ), 'written', array( 'student-registration-received to pad@example.org' ), 'sent' ) );

// A way back killed at each of back_to_waiting()'s four writes, then the way back's recovery (which takes every
// registration still written with its enrollment again) and the hourly run on Airtable's copies: one registration
// waiting with a new queued time, never failed by the age of the old one, written to Airtable, and told once.
$cut = array();

foreach ( array( 'queued', 'settled', 'state', 'outcome' ) as $kill_at ) {
	$client = site_world();
	$id     = waiting_reg( site_answers() );
	WPCPM_Student_Registration_Process::process( $id, $client, $T );
	$told_before = count( $GLOBALS['mail'] );
	// Queued 100 hours before now: a try after the way back that read this time would fail it for its age.
	update_post_meta( $id, WPCPM_Student_Registration::META_QUEUED, time() - 100 * HOUR_IN_SECONDS );
	$settled = get_post_meta( $id, WPCPM_Student_Registration::META_SETTLED, true );
	$started = time();

	$GLOBALS['throw_on_write'] = array( 'queued' => WPCPM_Student_Registration::META_QUEUED, 'settled' => WPCPM_Student_Registration::META_STATE, 'state' => WPCPM_Student_Registration::META_STATE, 'outcome' => WPCPM_Student_Registration::META_OUTCOME )[ $kill_at ];
	try {
		WPCPM_Student_Registration::back_to_waiting( $id );
	} catch ( RuntimeException $e ) {
		unset( $e );
	}
	unset( $GLOBALS['throw_on_write'] );

	// Killed before the settled time was taken away: it is there again, as the kill left it.
	if ( 'settled' === $kill_at ) {
		update_post_meta( $id, WPCPM_Student_Registration::META_SETTLED, $settled );
	}

	if ( 'written' === reg_state( $id ) ) {
		WPCPM_Student_Registration::back_to_waiting( $id );
	}

	back_to_copies();
	$GLOBALS['mail'] = array_fill( 0, $told_before, array( 'context' => 'student-registration-received', 'to' => 'pad@example.org' ) );
	unset( $GLOBALS['airtable']['find'] );
	$GLOBALS['transport_refuses'] = true;
	$refused_try                  = WPCPM_Student_Registration_Process::process( $id, $client, time() );
	$GLOBALS['transport_refuses'] = false;
	airtable_holds( array() );
	$cut[ $kill_at ] = array( $refused_try, (int) get_post_meta( $id, WPCPM_Student_Registration::META_QUEUED, true ) >= $started, WPCPM_Student_Registration_Process::process( $id, $client, time() ), mail_log() );
}

ck( 'killed at each of the four writes of the way back, then the recovery and the hourly run: waiting with a new queued time (a refused try leaves it waiting), then written, the student told once',
	$cut,
	array_fill_keys( array( 'queued', 'settled', 'state', 'outcome' ), array( 'waiting', true, 'written', array( 'student-registration-received to pad@example.org' ) ) ) );

$GLOBALS['settings']['people_on_site'] = true;

echo "\n--- The switch's path sends nothing when it files a registration already ---\n";

// The freeze with the setting off: the switch's second step.
$client = site_world( false );
$GLOBALS['enr']['recCURRENT000001'] = array( 'key' => 'recCURRENT000001', 'user_id' => 0, 'email' => 'pad@example.org', 'state' => 'enrolled', 'post_id' => 79101 );
record_freeze();
$id     = waiting_reg( site_answers() );
$answer = call_if_built( 'WPCPM_Student_Registration_Process', 'to_enrollment', $id, array( 'now' => $T, 'notify' => false ) );

ck( 'notify false, the address holds a current enrollment: already, no email, and the registration\'s mail left empty for the last step to send',
	array( $answer, reg_state( $id ), reg_outcome( $id )['found_on'], $GLOBALS['mail'], reg_outcome( $id )['mail'], reg_signals( $id ), $GLOBALS['enr_inserts'] ),
	array( 'already', 'already', 'record', array(), '', array(), array() ) );

$client = site_world( false );
record_freeze();
$early  = queued_hours_ago( waiting_reg( site_answers() ), 10 );
$id     = waiting_reg( site_answers( array( 'name' => 'Pad Again' ) ) );
$answer = call_if_built( 'WPCPM_Student_Registration_Process', 'to_enrollment', $id, array( 'now' => $T, 'notify' => false ) );

ck( 'notify false, another registration holds the address: already under it, no email, the mail left empty',
	array( $answer, (int) get_post_meta( $id, WPCPM_Student_Registration::META_FIRST, true ), $GLOBALS['mail'], reg_outcome( $id )['mail'], $GLOBALS['enr_inserts'] ),
	array( 'already', $early, array(), '', array() ) );

$client = site_world();
$GLOBALS['enr']['recCURRENT000001'] = array( 'key' => 'recCURRENT000001', 'user_id' => 0, 'email' => 'pad@example.org', 'state' => 'enrolled', 'post_id' => 79101 );
$id = waiting_reg( site_answers() );

ck( 'site mode, notify true, the address holds a current enrollment: the already email once, its mail sent',
	array( call_if_built( 'WPCPM_Student_Registration_Process', 'to_enrollment', $id, array( 'now' => $T ) ), mail_log(), reg_outcome( $id )['mail'] ),
	array( 'already', array( 'student-registration-already to pad@example.org' ), 'sent' ) );

$client = site_world();
$early  = queued_hours_ago( waiting_reg( site_answers() ), 10 );
$id     = waiting_reg( site_answers() );

ck( 'site mode, notify true, another registration holds the address: the already email once, its mail sent',
	array( call_if_built( 'WPCPM_Student_Registration_Process', 'to_enrollment', $id, array( 'now' => $T ) ), mail_log(), reg_outcome( $id )['mail'] ),
	array( 'already', array( 'student-registration-already to pad@example.org' ), 'sent' ) );
no_request( 'the already email' );

echo "\n--- A try is not an enrollment ---\n";

// The insert refused in site mode, then the way back: the Airtable path writes the registration.
$client                = site_world();
$GLOBALS['enr_refuse'] = 'wpcpm_enr_write';
$id                    = waiting_reg( site_answers() );
WPCPM_Student_Registration_Process::process( $id, $client, $T );

ck( 'a refused insert keeps its key as a try, never as an enrollment',
	array( reg_outcome( $id )['enrollment_try'] ?? null, array_key_exists( 'enrollment', reg_outcome( $id ) ) ),
	array( 'enrSITE0000000001', false ) );
no_request( 'the refused insert' );

$GLOBALS['enr_refuse']                 = '';
$GLOBALS['settings']['people_on_site'] = false;
$GLOBALS['transport_refuses']          = false;
$GLOBALS['airtable']                   = array( 'schema' => schema_answer(), 'languages' => $languages_answer, 'find_report' => api_answer( 200, array( 'records' => array() ) ), 'create' => api_answer( 200, array( 'records' => array( array( 'id' => 'recSTUDENTROW0001', 'fields' => array() ) ) ) ) );
airtable_holds( array() );

ck( 'the way back: the Airtable path writes it, with its Students row',
	array( WPCPM_Student_Registration_Process::process( $id, $client, $T ), reg_outcome( $id )['record'] ),
	array( 'written', 'recSTUDENTROW0001' ) );

$went_back = call_if_built( 'WPCPM_Student_Registration', 'back_to_waiting', $id );

ck( '   and back_to_waiting() refuses it, the try it carries notwithstanding, and leaves it written',
	array( is_wp_error( $went_back ) ? $went_back->get_error_code() : $went_back, reg_state( $id ) ),
	array( 'wpcpm_sreg_back', 'written' ) );

$GLOBALS['settings']['people_on_site'] = true;
an_account( 9, 'Ida Admin', 'ida@example.org', array( 'administrator' ) );
$GLOBALS['uid']    = 9;
$GLOBALS['manage'] = array( 9 );
$page              = tab_html();

ck( '   and the tab in site mode draws it, and never says the site made an enrollment of it',
	array( false !== strpos( $page, 'id="wpcpm-sreg-' . $id . '"' ), false !== strpos( $page, 'Made an enrollment on the site' ), false !== strpos( $page, 'enrSITE0000000001' ) ),
	array( true, false, false ) );

// A request killed after the insert; the enrollment is then removed by an abandon of the switch.
$client                = site_world();
$GLOBALS['enr_killed'] = true;
$id                    = waiting_reg( site_answers() );

try {
	WPCPM_Student_Registration_Process::process( $id, $client, $T );
} catch ( WPCPM_Test_Killed $e ) {
	$GLOBALS['enr']['enrSITE0000000001']['removed'] = true;
}

$run = WPCPM_Student_Registration_Process::run_hourly( $T + 3600, $client );

ck( 'killed after its insert, the enrollment then removed: the next run mints a new key in place of the removed one and makes the enrollment, the received email once',
	array( $run['written'], reg_state( $id ), reg_outcome( $id )['enrollment'] ?? null, array_key_exists( 'enrollment_try', reg_outcome( $id ) ), count( $GLOBALS['enr_inserts'] ), mail_log() ),
	array( 1, 'written', 'enrSITE0000000002', false, 2, array( 'student-registration-received to pad@example.org' ) ) );
no_request( 'the removed key' );

echo "\n--- to_enrollment() guards itself ---\n";

$client = site_world( false );
$id     = waiting_reg( site_answers() );
$off    = call_if_built( 'WPCPM_Student_Registration_Process', 'to_enrollment', $id, array( 'now' => $T ) );
$silent = call_if_built( 'WPCPM_Student_Registration_Process', 'to_enrollment', $id, array( 'now' => $T, 'notify' => false ) );

ck( 'setting off and nothing frozen: refused, wpcpm_sreg_mode, nothing written',
	array( is_wp_error( $off ) ? array( $off->get_error_code(), $off->get_error_message() ) : $off, $GLOBALS['enr_inserts'], reg_state( $id ), array_key_exists( 'enrollment_try', reg_outcome( $id ) ) ),
	array( array( 'wpcpm_sreg_mode', 'The site does not keep the students\' and mentors\' record yet, so no enrollment was made.' ), array(), 'waiting', false ) );
ck( 'notify false, nothing frozen: refused, wpcpm_sreg_mode, nothing written',
	array( is_wp_error( $silent ) ? array( $silent->get_error_code(), $silent->get_error_message() ) : $silent, $GLOBALS['enr_inserts'] ),
	array( array( 'wpcpm_sreg_mode', 'Only the switch makes an enrollment without the received email, and it runs while the record is frozen.' ), array() ) );

$client = site_world();
$id     = waiting_reg( site_answers() );
$silent = call_if_built( 'WPCPM_Student_Registration_Process', 'to_enrollment', $id, array( 'now' => $T, 'notify' => false ) );

ck( '   so in site mode too, unfrozen, notify false is refused',
	is_wp_error( $silent ) ? $silent->get_error_code() : $silent,
	'wpcpm_sreg_mode' );

$client = site_world( false );
record_freeze();
$id     = waiting_reg( site_answers() );
$answer = call_if_built( 'WPCPM_Student_Registration_Process', 'to_enrollment', $id, array( 'now' => $T, 'notify' => false ) );
$lock   = WPCPM_Student_Registration::lock_name( 'pad@example.org' );
$again  = WPCPM_Lock::take( $lock, 60 );

ck( 'notify false under the freeze with no lock passed: the enrollment is made, and the address\'s lock was taken and let go',
	array( $answer, count( $GLOBALS['enr'] ), '' !== $again ),
	array( 'enrSITE0000000001', 1, true ) );

$id2  = waiting_reg( site_answers( array( 'email' => 'second@example.org' ) ) );
$held = WPCPM_Lock::take( WPCPM_Student_Registration::lock_name( 'second@example.org' ), 60 );

ck( 'with the address\'s lock held by another request: busy, nothing written',
	array( call_if_built( 'WPCPM_Student_Registration_Process', 'to_enrollment', $id2, array( 'now' => $T, 'notify' => false ) ), count( $GLOBALS['enr_inserts'] ), reg_state( $id2 ), array_key_exists( 'enrollment_try', reg_outcome( $id2 ) ) ),
	array( 'busy', 1, 'waiting', false ) );

WPCPM_Lock::release( WPCPM_Student_Registration::lock_name( 'second@example.org' ), $held );
WPCPM_Lock::release( $lock, $again );

$client = site_world();
$id     = waiting_reg( site_answers() );
$lock   = WPCPM_Student_Registration::lock_name( 'pad@example.org' );
$before = count( $GLOBALS['wpdb']->statements );
$result = WPCPM_Student_Registration_Process::process( $id, $client, $T );
$takes  = count(
	array_filter(
		array_slice( $GLOBALS['wpdb']->statements, $before ),
		static function ( $sql ) use ( $lock ) {
			return 0 === strpos( ltrim( $sql ), 'INSERT IGNORE' ) && false !== strpos( $sql, $lock );
		}
	)
);

ck( 'through settle() the address\'s lock is asked for once, by process(), never again by to_enrollment()',
	array( $result, $takes ),
	array( 'written', 1 ) );
no_request( 'the lock' );

echo "\n--- The record decides who is registered already ---\n";

/** A written registration of the address, with what it made: an enrollment's key, or a Students row. */
function written_reg( array $outcome ) {
	$id = waiting_reg( site_answers() );

	WPCPM_Student_Registration::set_state( $id, WPCPM_Student_Registration::STATE_WRITTEN, $outcome );

	return $id;
}

foreach ( array( 'site mode' => true, 'the freeze, notify false' => false ) as $how => $site ) {
	$cases = array();

	// What the earlier registration made, and that enrollment as the record holds it now.
	$earlier = array(
		'its enrollment closed'                          => array( array( 'enrollment' => 'enrSITEOLD0000001' ), array( 'key' => 'enrSITEOLD0000001', 'user_id' => 0, 'email' => 'pad@example.org', 'state' => 'dropped_out' ) ),
		'its enrollment current'                         => array( array( 'enrollment' => 'enrSITEOLD0000001' ), array( 'key' => 'enrSITEOLD0000001', 'user_id' => 0, 'email' => 'pad@example.org', 'state' => 'registered' ) ),
		'its enrollment current, given to an account of another address' => array( array( 'enrollment' => 'enrSITEOLD0000001' ), array( 'key' => 'enrSITEOLD0000001', 'user_id' => 77, 'email' => 'other@example.org', 'state' => 'enrolled' ) ),
		'its enrollment removed'                         => array( array( 'enrollment' => 'enrSITEOLD0000001' ), array( 'key' => 'enrSITEOLD0000001', 'user_id' => 77, 'email' => 'other@example.org', 'state' => 'enrolled', 'removed' => true ) ),
		'a Students row never imported'                  => array( array( 'record' => 'recSTUDENTROW0001' ), null ),
		'a Students row whose enrollment is current'     => array( array( 'record' => 'recSTUDENTROW0001' ), array( 'key' => 'recREPORTROW00001', 'students' => 'recSTUDENTROW0001', 'user_id' => 77, 'email' => 'other@example.org', 'state' => 'enrolled' ) ),
		'a Students row whose enrollment is closed'      => array( array( 'record' => 'recSTUDENTROW0001' ), array( 'key' => 'recREPORTROW00001', 'students' => 'recSTUDENTROW0001', 'user_id' => 77, 'email' => 'other@example.org', 'state' => 'graduated' ) ),
		// Two tracks from one Students row, both under an account of another address: the store finds
		// the older, closed one (the lowest post ID); the newer is current. Written newer first, so the
		// stand-in's lowest-ID answer is not the order of the list.
		'a Students row with an older closed and a newer current enrollment' => array(
			array( 'record' => 'recSTUDENTROW0001' ),
			array(
				array( 'key' => 'recREPORTROW00002', 'students' => 'recSTUDENTROW0001', 'user_id' => 77, 'email' => 'other@example.org', 'state' => 'enrolled', 'post_id' => 79202 ),
				array( 'key' => 'recREPORTROW00001', 'students' => 'recSTUDENTROW0001', 'user_id' => 77, 'email' => 'other@example.org', 'state' => 'graduated', 'post_id' => 79201 ),
			),
		),
		'an enrollment no account holds, closed'         => array( array( 'enrollment' => 'enrSITEOLD0000001' ), array( 'key' => 'enrSITEOLD0000001', 'user_id' => 0, 'email' => 'other@example.org', 'state' => 'graduated' ) ),
	);

	foreach ( $earlier as $case => $pair ) {
		$client = site_world( $site );

		if ( ! $site ) {
			record_freeze();
		}

		$first = written_reg( $pair[0] );

		foreach ( null === $pair[1] ? array() : ( isset( $pair[1]['key'] ) ? array( $pair[1] ) : $pair[1] ) as $row ) {
			$GLOBALS['enr'][ $row['key'] ] = array_merge( array( 'post_id' => 79201 ), $row );
		}

		$id     = waiting_reg( site_answers( array( 'name' => 'Pad Again' ) ) );
		$answer = $site ? WPCPM_Student_Registration_Process::process( $id, $client, $T ) : call_if_built( 'WPCPM_Student_Registration_Process', 'to_enrollment', $id, array( 'now' => $T, 'notify' => false ) );
		$filed  = (int) get_post_meta( $id, WPCPM_Student_Registration::META_FIRST, true );
		$live   = 0;

		foreach ( $GLOBALS['enr'] as $row ) {
			$live += empty( $row['removed'] ) && in_array( $row['state'], array( 'registered', 'enrolled', 'paused', 'pending' ), true ) ? 1 : 0;
		}

		$cases[ $case ] = array( $answer, $filed === $first ? 'filed under the earlier one' : 'not filed under it', count( $GLOBALS['enr_inserts'] ), $live, mail_log(), WPCPM_Student_Registration::name_of( WPCPM_Student_Registration::registration( $id ) ), $GLOBALS['sent'] );
	}

	$made = array( $site ? 'written' : 'enrSITE0000000001', 'not filed under it', 1, 1, $site ? array( 'student-registration-received to pad@example.org' ) : array(), 'Pad Again', array() );
	$held = array( 'already', 'filed under the earlier one', 0, 1, $site ? array( 'student-registration-already to pad@example.org' ) : array(), '', array() );

	ck( $how . ': a written registration holds its address while the person it names holds a current enrollment, and only then; else the record decides',
		$cases,
		array(
			'its enrollment closed'                          => $made,
			'its enrollment current'                         => $held,
			'its enrollment current, given to an account of another address' => $held,
			'its enrollment removed'                         => $made,
			'a Students row never imported'                  => $made,
			'a Students row whose enrollment is current'     => $held,
			'a Students row whose enrollment is closed'      => $made,
			'a Students row with an older closed and a newer current enrollment' => $held,
			'an enrollment no account holds, closed'         => $made,
		) );
}

$client = site_world( false );
$stale  = queued_hours_ago( waiting_reg( site_answers() ), 80 );
record_freeze();

ck( 'the freeze with the setting off (the switch\'s step 2): a waiting registration queued 80 hours ago does not hold the address',
	WPCPM_Student_Registration::held_for( WPCPM_Student_Registration::email_hash( 'pad@example.org' ), $stale + 1 ),
	null );

echo "\n--- The registration names its enrollment before the try is taken out ---\n";

// The request dies at the state's write, where the try would already be gone were it taken out first.
$client                    = site_world();
$id                        = waiting_reg( site_answers() );
$GLOBALS['throw_on_write'] = WPCPM_Student_Registration::META_STATE;
$died                      = false;

try {
	WPCPM_Student_Registration_Process::process( $id, $client, $T );
} catch ( RuntimeException $e ) {
	$died = true;
}

unset( $GLOBALS['throw_on_write'] );
$run = WPCPM_Student_Registration_Process::run_hourly( $T + 3600 );

ck( 'killed at the state\'s write: the try is still there, so the next run takes its own enrollment, makes nothing more and sends the received email once, never the already one',
	array( $died, reg_state( $id ), reg_outcome( $id )['enrollment'] ?? null, count( $GLOBALS['enr_inserts'] ), mail_log() ),
	array( true, 'written', 'enrSITE0000000001', 1, array( 'student-registration-received to pad@example.org' ) ) );

// The request dies after the state and its enrollment are written, before the settled time and the try's removal.
$client                    = site_world();
$id                        = waiting_reg( site_answers() );
$GLOBALS['throw_on_write'] = WPCPM_Student_Registration::META_SETTLED;
$died                      = false;

try {
	WPCPM_Student_Registration_Process::process( $id, $client, $T );
} catch ( RuntimeException $e ) {
	$died = true;
}

unset( $GLOBALS['throw_on_write'] );
$run = WPCPM_Student_Registration_Process::run_hourly( $T + 3600 );

ck( 'killed between the two writes: the registration is written and names its enrollment; the next run makes nothing and sends nothing, as the built order has it',
	array( $died, reg_state( $id ), reg_outcome( $id )['enrollment'] ?? null, $run['tried'], count( $GLOBALS['enr_inserts'] ), $GLOBALS['mail'] ),
	array( true, 'written', 'enrSITE0000000001', 0, 1, array() ) );
no_request( 'the order of the two writes' );

echo "\n--- A registration is never lost between two writes ---\n";

/**
 * What the readers of a registration see: its state, the two keys of its outcome, what `back_to_waiting()`
 * answers (run on a copy of the meta, which is put back after), and the state line the tab draws in site mode.
 */
function readers_of( $id ) {
	$saved = $GLOBALS['pmeta'][ $id ];
	$back  = WPCPM_Student_Registration::back_to_waiting( $id );
	$back  = is_wp_error( $back ) ? $back->get_error_code() : $back;

	$GLOBALS['pmeta'][ $id ] = $saved;

	$site = ! empty( $GLOBALS['settings']['people_on_site'] );
	$uid  = isset( $GLOBALS['uid'] ) ? $GLOBALS['uid'] : 0;

	$GLOBALS['settings']['people_on_site'] = true;
	an_account( 9, 'Ida Admin', 'ida@example.org', array( 'administrator' ) );
	$GLOBALS['uid']    = 9;
	$GLOBALS['manage'] = array( 9 );
	$page              = tab_html();
	$GLOBALS['uid']    = $uid;

	$GLOBALS['settings']['people_on_site'] = $site;

	preg_match( '#<li class="wpcpm-queue-item" id="wpcpm-sreg-' . $id . '">.*?<p class="wpcpm-sreg-outcome">(.*?)</p>#s', $page, $m );

	return array(
		'state'          => reg_state( $id ),
		'enrollment'     => reg_outcome( $id )['enrollment'] ?? null,
		'enrollment_try' => reg_outcome( $id )['enrollment_try'] ?? null,
		'back'           => $back,
		'line'           => isset( $m[1] ) ? strtok( wp_strip_all_tags( $m[1] ), ':' ) : null,
	);
}

/** Run a call while the stand-in throws at a write of one meta key; true when it threw. */
function killed_at( $key, callable $call ) {
	$GLOBALS['throw_on_write'] = $key;

	try {
		call_user_func( $call );

		return false;
	} catch ( RuntimeException $e ) {
		return true;
	} finally {
		unset( $GLOBALS['throw_on_write'] );
	}
}

foreach ( array( 'site mode' => true, 'the switch' => false ) as $how => $notify ) {
	// Killed after the outcome names the enrollment and before the state: the state's write is the one refused.
	$client = site_world();
	$id     = waiting_reg( site_answers() );

	if ( ! $notify ) {
		record_freeze();
	}

	$make = static function () use ( $id, $notify ) {
		return WPCPM_Student_Registration_Process::to_enrollment( $id, array( 'now' => $GLOBALS['T'], 'notify' => $notify ) );
	};
	$died = killed_at( WPCPM_Student_Registration::META_STATE, $make );

	ck( $how . ', killed before the state: the registration waits with both the enrollment and the try on it, one enrollment in the store, nothing sent',
		array( $died, reg_state( $id ), reg_outcome( $id )['enrollment'] ?? null, reg_outcome( $id )['enrollment_try'] ?? null, count( $GLOBALS['enr'] ), $GLOBALS['mail'] ),
		array( true, 'waiting', 'enrSITE0000000001', 'enrSITE0000000001', 1, array() ) );
	ck( $how . ', killed before the state: no reader takes the waiting registration for a filed one (way back refused, tab Waiting to be written)',
		array( readers_of( $id )['back'], readers_of( $id )['line'] ),
		array( 'wpcpm_sreg_back', 'Waiting to be written' ) );
	ck( $how . ', killed before the state: the next call finishes it under the try\'s key, the try gone, still one enrollment, the received email ' . ( $notify ? 'once' : 'not at all' ),
		array( $make(), reg_state( $id ), reg_outcome( $id )['enrollment'] ?? null, array_key_exists( 'enrollment_try', reg_outcome( $id ) ), count( $GLOBALS['enr'] ), count( $GLOBALS['enr_inserts'] ), mail_log(), reg_outcome( $id )['mail'] ),
		array( 'enrSITE0000000001', 'written', 'enrSITE0000000001', false, 1, 1, $notify ? array( 'student-registration-received to pad@example.org' ) : array(), $notify ? 'sent' : '' ) );

	// Killed after the state and before the try is taken out: the settled time is the write refused.
	$client = site_world();
	$id     = waiting_reg( site_answers() );

	if ( ! $notify ) {
		record_freeze();
	}

	$make = static function () use ( $id, $notify ) {
		return WPCPM_Student_Registration_Process::to_enrollment( $id, array( 'now' => $GLOBALS['T'], 'notify' => $notify ) );
	};
	$died = killed_at( WPCPM_Student_Registration::META_SETTLED, $make );

	ck( $how . ', killed after the state: written with its enrollment, every reader finds it (way back taken, tab Made an enrollment on the site)',
		array( $died, readers_of( $id ) ),
		array( true, array( 'state' => 'written', 'enrollment' => 'enrSITE0000000001', 'enrollment_try' => 'enrSITE0000000001', 'back' => true, 'line' => 'Made an enrollment on the site' ) ) );
	$before = reg_meta( $id );

	ck( $how . ', killed after the state: the next call changes nothing and sends nothing',
		array( $make(), reg_meta( $id ) === $before, count( $GLOBALS['enr_inserts'] ), $GLOBALS['mail'] ),
		array( 'already', true, 1, array() ) );

	// Not killed: the try is taken out last.
	$client = site_world();
	$id     = waiting_reg( site_answers() );

	if ( ! $notify ) {
		record_freeze();
	}

	$GLOBALS['write_log'] = array();
	WPCPM_Student_Registration_Process::to_enrollment( $id, array( 'now' => $T, 'notify' => $notify ) );
	$log = $GLOBALS['write_log'];
	unset( $GLOBALS['write_log'] );

	ck( $how . ', not killed: written, the try gone, and every reader finds it',
		readers_of( $id ),
		array( 'state' => 'written', 'enrollment' => 'enrSITE0000000001', 'enrollment_try' => null, 'back' => true, 'line' => 'Made an enrollment on the site' ) );
	ck( $how . ', not killed: the outcome names the enrollment before the state is written, and the try is taken out after it',
		array_values( array_filter( $log, static function ( $key ) { return in_array( $key, array( WPCPM_Student_Registration::META_STATE, WPCPM_Student_Registration::META_OUTCOME ), true ); } ) ),
		array_merge(
			array( WPCPM_Student_Registration::META_OUTCOME, WPCPM_Student_Registration::META_OUTCOME, WPCPM_Student_Registration::META_STATE, WPCPM_Student_Registration::META_OUTCOME, WPCPM_Student_Registration::META_OUTCOME ),
			$notify ? array( WPCPM_Student_Registration::META_OUTCOME ) : array()
		) );
}

record_freeze( false );

// Killed before the state, then the way back: the registration waits, so the hourly run writes it to Airtable,
// tells the student once, and its outcome names the Students row alone.
$client = site_world();
$id     = waiting_reg( site_answers() );
killed_at( WPCPM_Student_Registration::META_STATE, static function () use ( $id, $client ) {
	WPCPM_Student_Registration_Process::process( $id, $client, $GLOBALS['T'] );
} );
back_to_copies();

ck( 'killed before the state, then the way back: written to Airtable once, the received email once, and no key of the site\'s enrollment left on it',
	array( WPCPM_Student_Registration_Process::process( $id, $client, $T ), reg_outcome( $id )['record'], mail_log(), array_key_exists( 'enrollment', reg_outcome( $id ) ), array_key_exists( 'enrollment_try', reg_outcome( $id ) ) ),
	array( 'written', 'recSTUDENTROW0001', array( 'student-registration-received to pad@example.org' ), false, false ) );
ck( '   and back in site mode no reader takes it for one the site made (way back refused, tab Written before the record moved)',
	array( readers_of( $id )['back'], readers_of( $id )['line'] ),
	array( 'wpcpm_sreg_back', 'Written before the record moved to this site' ) );

$GLOBALS['settings']['people_on_site'] = true;

echo "\n--- A repeat keeps its answers until it is filed ---\n";

/**
 * A repeat's world: the holder of the address and the call that files a repeat under it. With the setting off the
 * holder is written to Airtable; in site mode and through the switch it is written with a current enrollment.
 *
 * @return array The holder, the repeat, the call, and a callable that makes the holder stop holding.
 */
function repeat_world( $way ) {
	$client = site_world( 'site' === $way );

	if ( 'switch' === $way ) {
		record_freeze();
	}

	$holder = waiting_reg( site_answers() );

	if ( 'off' === $way ) {
		WPCPM_Student_Registration::set_state( $holder, WPCPM_Student_Registration::STATE_WRITTEN, array( 'record' => 'recSTUDENTROW0001' ) );
	} else {
		WPCPM_Student_Registration::set_state( $holder, WPCPM_Student_Registration::STATE_WRITTEN, array( 'enrollment' => 'enrSITEOLD0000001' ) );
		$GLOBALS['enr']['enrSITEOLD0000001'] = array( 'key' => 'enrSITEOLD0000001', 'user_id' => 0, 'email' => 'pad@example.org', 'state' => 'registered', 'post_id' => 79301 );
	}

	$id   = waiting_reg( site_answers( array( 'email' => 'Pad@Example.org', 'name' => 'Pad Again' ) ) );
	$file = static function () use ( $id, $way, $client ) {
		return 'switch' === $way
			? WPCPM_Student_Registration_Process::to_enrollment( $id, array( 'now' => $GLOBALS['T'], 'notify' => false ) )
			: WPCPM_Student_Registration_Process::process( $id, $client, $GLOBALS['T'] );
	};
	$stop = static function () use ( $holder, $way ) {
		if ( 'off' === $way ) {
			WPCPM_Student_Registration::set_state( $holder, WPCPM_Student_Registration::STATE_FAILED );
		} else {
			$GLOBALS['enr']['enrSITEOLD0000001']['state'] = 'graduated';
		}
	};

	return array( $holder, $id, $file, $stop );
}

foreach ( array( 'off' => 'off', 'site mode' => 'site', 'the switch' => 'switch' ) as $how => $way ) {
	// Killed after the pointer, at the state's write: nothing of the filing holds but the pointer.
	list( $holder, $id, $file, $stop ) = repeat_world( $way );

	$died = killed_at( WPCPM_Student_Registration::META_STATE, $file );

	ck( $how . ', a repeat killed after its pointer: still waiting, its answers and its name there, nothing sent',
		array( $died, reg_state( $id ), WPCPM_Student_Registration::name_of( WPCPM_Student_Registration::registration( $id ) ), (int) get_post_meta( $id, WPCPM_Student_Registration::META_FIRST, true ) === $holder, $GLOBALS['mail'] ),
		array( true, 'waiting', 'Pad Again', true, array() ) );

	// The holder's enrollment closes (with the setting off, the holder fails) before the next call: decided again.
	$stop();
	$answer = $file();

	ck( $how . ', killed after its pointer, the holder then no longer holding: the next call decides it again from the start and does not file it under the holder',
		array( is_wp_error( $answer ) ? $answer->get_error_code() : ( 'switch' === $way ? ( WPCPM_People_Keys::is_enrollment_key( $answer ) ? 'a key' : $answer ) : $answer ), reg_state( $id ), WPCPM_Student_Registration::name_of( WPCPM_Student_Registration::registration( $id ) ), count( $GLOBALS['enr_inserts'] ) ),
		'off' === $way ? array( 'written', 'written', 'Pad Again', 0 ) : array( 'switch' === $way ? 'a key' : 'written', 'written', 'Pad Again', 1 ) );

	// Killed after the state, at its settled time's write: filed, its answers still there.
	list( $holder, $id, $file ) = repeat_world( $way );

	$died   = killed_at( WPCPM_Student_Registration::META_SETTLED, $file );
	$before = reg_meta( $id );

	ck( $how . ', a repeat killed after its state: filed under the holder, its answers and the pointer there',
		array( $died, reg_state( $id ), (int) get_post_meta( $id, WPCPM_Student_Registration::META_FIRST, true ) === $holder, array() !== WPCPM_Student_Registration::fields_of( WPCPM_Student_Registration::registration( $id ) ) ),
		array( true, 'already', true, true ) );

	$again = $file();

	ck( $how . ', killed after its state: the next call changes nothing and sends nothing',
		array( is_wp_error( $again ) ? $again->get_error_code() : $again, reg_meta( $id ) === $before, $GLOBALS['mail'], count( $GLOBALS['enr_inserts'] ) ),
		array( 'switch' === $way ? 'wpcpm_sreg_state' : 'skipped', true, array(), 0 ) );

	// Nothing killed: filed with no answers and no name, as today.
	list( $holder, $id, $file ) = repeat_world( $way );

	ck( $how . ', a repeat not killed: filed under the holder, its answers gone and its name off, ' . ( 'switch' === $way ? 'nothing sent' : 'the already email once' ),
		array( $file(), reg_state( $id ), (int) get_post_meta( $id, WPCPM_Student_Registration::META_FIRST, true ) === $holder, WPCPM_Student_Registration::fields_of( WPCPM_Student_Registration::registration( $id ) ), WPCPM_Student_Registration::registration( $id )->post_title, count( mail_log() ) ),
		array( 'already', 'already', true, array(), 'Registration with no name', 'switch' === $way ? 0 : 1 ) );
}

record_freeze( false );

$client = site_world( false );
$holder = waiting_reg( site_answers() );
WPCPM_Student_Registration::set_state( $holder, WPCPM_Student_Registration::STATE_WRITTEN, array( 'record' => 'recSTUDENTROW0001' ) );
$id                   = waiting_reg( site_answers( array( 'name' => 'Pad Again' ) ) );
$GLOBALS['write_log'] = array();
WPCPM_Student_Registration_Process::process( $id, $client, $T );
$log = $GLOBALS['write_log'];
unset( $GLOBALS['write_log'] );

ck( 'off: a repeat filed under its holder writes the pointer first of its meta, then its state',
	array_slice( $log, 0, 2 ),
	array( WPCPM_Student_Registration::META_FIRST, WPCPM_Student_Registration::META_STATE ) );

// In site mode the same refusal is noted on the try, and the registration waits.
$client                  = site_world();
$holder                  = queued_hours_ago( waiting_reg( site_answers() ), 10 );
$id                      = waiting_reg( site_answers( array( 'name' => 'Pad Again' ) ) );
$GLOBALS['update_fails'] = true;
$result                  = WPCPM_Student_Registration_Process::process( $id, $client, $T );
$GLOBALS['update_fails'] = false;

ck( 'site mode, WordPress refusing to take the name off a repeat: waiting, the try noted with why, the answers kept, nothing sent',
	array( $result, reg_state( $id ), reg_outcome( $id )['tries'], reg_outcome( $id )['error'], WPCPM_Student_Registration::name_of( WPCPM_Student_Registration::registration( $id ) ), $GLOBALS['mail'] ),
	array( 'waiting', 'waiting', 1, 'WordPress did not take the name off the registration, so it is not filed as registered already yet.', 'Pad Again', array() ) );

echo "\n--- A registration that made its enrollment is never filed under another ---\n";

// An older registration whose enrollment, held by an account, is closed; the newer one makes its own enrollment
// and its request dies; the account then gets a current enrollment, so the older one holds the address again.
foreach ( array( 'after the insert' => 'insert', 'after the outcome names it' => WPCPM_Student_Registration::META_STATE ) as $when => $kill ) {
	$client = site_world();
	$older  = waiting_reg( site_answers() );
	WPCPM_Student_Registration::set_state( $older, WPCPM_Student_Registration::STATE_WRITTEN, array( 'enrollment' => 'enrSITEOLD0000001' ) );
	$GLOBALS['enr']['enrSITEOLD0000001'] = array( 'key' => 'enrSITEOLD0000001', 'user_id' => 77, 'email' => 'other@example.org', 'state' => 'graduated', 'post_id' => 79401 );

	$id = waiting_reg( site_answers( array( 'name' => 'Pad Newer' ) ) );

	if ( 'insert' === $kill ) {
		$GLOBALS['enr_killed'] = true;

		try {
			WPCPM_Student_Registration_Process::process( $id, $client, $T );
		} catch ( WPCPM_Test_Killed $e ) {
			unset( $e );
		}
	} else {
		killed_at( $kill, static function () use ( $id, $client ) {
			WPCPM_Student_Registration_Process::process( $id, $client, $GLOBALS['T'] );
		} );
	}

	$GLOBALS['enr']['enrSITENEW0000077'] = array( 'key' => 'enrSITENEW0000077', 'user_id' => 77, 'email' => 'other@example.org', 'state' => 'enrolled', 'post_id' => 79402 );
	$holds = WPCPM_Student_Registration::held_for( WPCPM_Student_Registration::email_hash( 'pad@example.org' ), $id );
	$run   = WPCPM_Student_Registration_Process::run_hourly( $T + 3600, $client );
	$mine  = count( array_filter( $GLOBALS['enr'], static function ( $row ) { return 'pad@example.org' === $row['email']; } ) );

	ck( 'killed ' . $when . ', the older one holding again by the next run: the newer is written with its own enrollment, its answers kept, the received email once, one enrollment of its own',
		array( null === $holds ? null : (int) $holds->ID === $older, $run['written'], reg_state( $id ), reg_outcome( $id )['enrollment'] ?? null, WPCPM_Student_Registration::name_of( WPCPM_Student_Registration::registration( $id ) ), mail_log(), $mine ),
		array( true, 1, 'written', 'enrSITE0000000001', 'Pad Newer', array( 'student-registration-received to pad@example.org' ), 1 ) );
}

// The same through the switch's door, nothing sent: killed during the move's second step, the older one holding
// again by the time the step is run again.
foreach ( array( 'after the insert' => 'insert', 'after the outcome names it' => WPCPM_Student_Registration::META_STATE ) as $when => $kill ) {
	$client = site_world( false );
	record_freeze();
	$older = waiting_reg( site_answers() );
	WPCPM_Student_Registration::set_state( $older, WPCPM_Student_Registration::STATE_WRITTEN, array( 'enrollment' => 'enrSITEOLD0000001' ) );
	$GLOBALS['enr']['enrSITEOLD0000001'] = array( 'key' => 'enrSITEOLD0000001', 'user_id' => 77, 'email' => 'other@example.org', 'state' => 'graduated', 'post_id' => 79401 );

	$id   = waiting_reg( site_answers( array( 'name' => 'Pad Newer' ) ) );
	$make = static function () use ( $id ) {
		return WPCPM_Student_Registration_Process::to_enrollment( $id, array( 'now' => $GLOBALS['T'], 'notify' => false ) );
	};

	if ( 'insert' === $kill ) {
		$GLOBALS['enr_killed'] = true;

		try {
			$make();
		} catch ( WPCPM_Test_Killed $e ) {
			unset( $e );
		}
	} else {
		killed_at( $kill, $make );
	}

	$GLOBALS['enr']['enrSITENEW0000077'] = array( 'key' => 'enrSITENEW0000077', 'user_id' => 77, 'email' => 'other@example.org', 'state' => 'enrolled', 'post_id' => 79402 );
	$answer = $make();
	$mine   = count( array_filter( $GLOBALS['enr'], static function ( $row ) { return 'pad@example.org' === $row['email']; } ) );

	ck( 'through the switch, killed ' . $when . ', the older one holding again: the newer is written with its own enrollment, its answers kept, nothing sent, one enrollment of its own',
		array( $answer, reg_state( $id ), reg_outcome( $id )['enrollment'] ?? null, WPCPM_Student_Registration::name_of( WPCPM_Student_Registration::registration( $id ) ), $GLOBALS['mail'], reg_outcome( $id )['mail'], $mine ),
		array( 'enrSITE0000000001', 'written', 'enrSITE0000000001', 'Pad Newer', array(), '', 1 ) );

	record_freeze( false );
}

no_request( 'a registration that made its enrollment' );

echo "\n--- The store refuses the insert as current ---\n";

foreach ( array( 'site mode' => true, 'the switch' => false ) as $how => $notify ) {
	$client                = site_world();
	$GLOBALS['enr_refuse'] = 'wpcpm_enr_current';

	if ( ! $notify ) {
		record_freeze();
	}

	$id     = waiting_reg( site_answers() );
	$answer = $notify ? WPCPM_Student_Registration_Process::process( $id, $client, $T ) : WPCPM_Student_Registration_Process::to_enrollment( $id, array( 'now' => $T, 'notify' => false ) );

	ck( $how . ': the store answers that the person holds a current enrollment: filed registered already with its answers and its name, under no registration, the try gone, ' . ( $notify ? 'the already email once' : 'nothing sent' ),
		array(
			$answer,
			reg_state( $id ),
			reg_outcome( $id )['found_on'],
			reg_outcome( $id )['records'],
			(int) get_post_meta( $id, WPCPM_Student_Registration::META_FIRST, true ),
			WPCPM_Student_Registration::name_of( WPCPM_Student_Registration::registration( $id ) ),
			array_key_exists( 'enrollment_try', reg_outcome( $id ) ),
			array_key_exists( 'enrollment', reg_outcome( $id ) ),
			count( $GLOBALS['enr_inserts'] ),
			mail_log(),
			reg_outcome( $id )['mail'],
		),
		array( 'already', 'already', 'record', array(), 0, 'Pădure Înaltă', false, false, 1, $notify ? array( 'student-registration-already to pad@example.org' ) : array(), $notify ? 'sent' : '' ) );

	record_freeze( false );

	$run = WPCPM_Student_Registration_Process::run_hourly( $T + 3600, $client );

	ck( $how . ':    and nothing waits: the hourly run does not ask again',
		array( $run['tried'], $run['waiting'], count( $GLOBALS['enr_inserts'] ), WPCPM_Student_Registration::count_in( array( WPCPM_Student_Registration::STATE_WAITING ) ) ),
		array( 0, 0, 1, 0 ) );
}

$GLOBALS['enr_refuse'] = '';
no_request( 'never lost between two writes' );

echo "\n--- A registration that went back keeps its answers ---\n";

// With the setting off an older registration holds its address with no limit of time; one the way back put back
// to waiting (its outcome holding `back`) is filed under it with its answers and its name kept.
foreach ( array( 'told on the site' => array( 'back' => true, 'mail' => 'sent' ), 'never told' => array( 'back' => true ) ) as $how => $outcome ) {
	$client = site_world( false );
	$holder = waiting_reg( site_answers() );
	WPCPM_Student_Registration::set_state( $holder, WPCPM_Student_Registration::STATE_WRITTEN, array( 'record' => 'recSTUDENTROW0001' ) );
	$id = waiting_reg( site_answers( array( 'name' => 'Pad Returned' ) ) );
	update_post_meta( $id, WPCPM_Student_Registration::META_OUTCOME, $outcome );

	ck( 'went back, ' . $how . ': filed under the older one with its answers, its name and its title kept, ' . ( isset( $outcome['mail'] ) ? 'and not told again' : 'the already email once' ),
		array(
			WPCPM_Student_Registration_Process::process( $id, $client, $T ),
			(int) get_post_meta( $id, WPCPM_Student_Registration::META_FIRST, true ) === $holder,
			WPCPM_Student_Registration::name_of( WPCPM_Student_Registration::registration( $id ) ),
			WPCPM_Student_Registration::registration( $id )->post_title,
			mail_log(),
		),
		array( 'already', true, 'Pad Returned', 'Pad Returned', isset( $outcome['mail'] ) ? array() : array( 'student-registration-already to pad@example.org' ) ) );
}

echo "\n--- announce_switched(): the one sender of the move's two registration emails ---\n";

/** A registration in a state, its answers as given, its outcome as given (the switch's path leaves `mail` empty). */
function switched_reg( $state, array $answers, array $outcome = array() ) {
	$id = waiting_reg( site_answers( $answers ) );

	if ( 'spam' === $state || 'waiting' === $state ) {
		update_post_meta( $id, WPCPM_Student_Registration::META_STATE, $state );
		update_post_meta( $id, WPCPM_Student_Registration::META_OUTCOME, $outcome );
	} else {
		WPCPM_Student_Registration::set_state( $id, $state, $outcome );
	}

	return $id;
}

/** What `announce_switched()` answers: the string, the error's code, or `missing` before it is built. */
function switched( $id ) {
	$answer = call_if_built( 'WPCPM_Student_Registration_Process', 'announce_switched', $id );

	return is_wp_error( $answer ) ? $answer->get_error_code() : $answer;
}

$zdzblo = array( 'name' => 'Źdźbło Łąkowe', 'email' => 'zdzblo@example.org', 'institution_name' => 'School A' );

foreach ( array( 'the setting off, nothing frozen' => array( false, false ), 'the setting on' => array( true, false ), 'the freeze' => array( true, true ) ) as $mode => $pair ) {
	$client = site_world( $pair[0] );

	if ( $pair[1] ) {
		record_freeze();
	}

	$id     = switched_reg( 'written', $zdzblo, array( 'enrollment' => 'enrSITE0000000091' ) );
	$first  = switched( $id );
	$sent   = mail_log();
	$body   = isset( $GLOBALS['mail'][0] ) ? serialize( $GLOBALS['mail'][0] ) : '';
	$second = switched( $id );

	ck( $mode . ': a registration written with its enrollment and nothing sent: the received email once, with the name and the school; called again, told',
		array( $first, $sent, false !== strpos( $body, 'Źdźbło Łąkowe' ), false !== strpos( $body, 'School A' ), reg_outcome( $id )['mail'], $second, count( $GLOBALS['mail'] ) ),
		array( 'sent', array( 'student-registration-received to zdzblo@example.org' ), true, true, 'sent', 'told', 1 ) );

	record_freeze( false );
}

$client = site_world( false );
$id     = switched_reg( 'written', $zdzblo, array( 'enrollment' => ' enrSITE0000000091 ' ) );

ck( 'the enrollment\'s key padded: taken', array( switched( $id ), mail_log() ), array( 'sent', array( 'student-registration-received to zdzblo@example.org' ) ) );

$client = site_world( false );
$holder = switched_reg( 'written', array( 'name' => 'الواحة الخضراء', 'email' => 'WAHAT@example.org' ), array( 'record' => 'recSTUDENTROW0001' ) );
$id     = switched_reg( 'already', array( 'name' => 'الواحة الخضراء', 'email' => 'wahat@example.org' ), array( 'found_on' => 'record' ) );
$plain  = switched_reg( 'already', array( 'name' => 'Ola Zwykła', 'email' => 'ola@example.org' ), array( 'found_on' => 'record' ) );

// Filed under a holder and cut short after its state, before its answers went: it keeps them, and the pointer.
update_post_meta( $id, WPCPM_Student_Registration::META_FIRST, $holder );

ck( 'filed already with its answers kept, with or without a pointer to a holder: the already email once each, to its own address',
	array( switched( $id ), switched( $plain ), mail_log() ),
	array( 'sent', 'sent', array( 'student-registration-already to wahat@example.org', 'student-registration-already to ola@example.org' ) ) );

$client = site_world( false );
$holder = switched_reg( 'written', array( 'name' => '架空 花子', 'email' => 'hanako@example.org' ), array( 'record' => 'recSTUDENTROW0001' ) );
$id     = switched_reg( 'already', array( 'name' => 'Repeat Entry', 'email' => 'Hanako@Example.org ' ) );
delete_post_meta( $id, WPCPM_Student_Registration::META_FIELDS );
update_post_meta( $id, WPCPM_Student_Registration::META_FIRST, $holder );

ck( 'filed already under a holder, its answers gone: the already email once, to the holder\'s address', array( switched( $id ), mail_log() ), array( 'sent', array( 'student-registration-already to hanako@example.org' ) ) );

$client = site_world( false );
$holder = switched_reg( 'written', array( 'name' => '架空 花子', 'email' => 'hanako@example.org' ), array( 'record' => 'recSTUDENTROW0001' ) );
$id     = switched_reg( 'already', array( 'name' => 'Repeat Entry' ) );
delete_post_meta( $id, WPCPM_Student_Registration::META_FIELDS );
delete_post_meta( $holder, WPCPM_Student_Registration::META_FIELDS );
update_post_meta( $id, WPCPM_Student_Registration::META_FIRST, $holder );

ck( '   the holder\'s answers gone too: failed, the signal, no email', array( switched( $id ), reg_outcome( $id )['mail'], reg_signals( $id ), $GLOBALS['mail'] ), array( 'failed', 'failed', array( 'mail-failed' ), array() ) );

$client  = site_world( false );
$refused = array();

foreach ( array(
	'waiting'                        => array( 'waiting', array() ),
	'spam'                           => array( 'spam', array() ),
	'written to Airtable before'     => array( 'written', array( 'record' => 'recSTUDENTROW0001' ) ),
	'put back by the way back'       => array( 'waiting', array( 'enrollment' => 'enrSITE0000000091', 'back' => true ) ),
	'written with no enrollment key' => array( 'written', array( 'enrollment' => 'not a key' ) ),
) as $what => $pair ) {
	$id     = switched_reg( $pair[0], $zdzblo, $pair[1] );
	$before = reg_meta( $id );

	$refused[ $what ] = array( switched( $id ), reg_meta( $id ) === $before );
}

ck( 'a waiting, a spam, one written to Airtable, one put back to waiting and one with no enrollment key: each refused, nothing written',
	array( $refused, $GLOBALS['mail'] ),
	array( array_fill_keys( array( 'waiting', 'spam', 'written to Airtable before', 'put back by the way back', 'written with no enrollment key' ), array( 'wpcpm_sreg_state', true ) ), array() ) );
ck( 'a post that is no registration: refused', switched( reg_plain_post() ), 'wpcpm_sreg_state' );

$client = site_world( false );
$id     = switched_reg( 'written', $zdzblo, array( 'enrollment' => 'enrSITE0000000091' ) );
$lock   = WPCPM_Student_Registration::lock_name( 'zdzblo@example.org' );
$token  = WPCPM_Lock::take( $lock, 60 );
$before = reg_meta( $id );

ck( 'the address\'s lock held elsewhere: busy, nothing written, no email', array( switched( $id ), reg_meta( $id ) === $before, $GLOBALS['mail'] ), array( 'busy', true, array() ) );

WPCPM_Lock::release( $lock, $token );

ck( '   let go: sent', switched( $id ), 'sent' );

$client = site_world( false );

for ( $i = 0; $i < WPCPM_Form_Guard::MAIL_PER_DAY; $i++ ) {
	WPCPM_Form_Guard::claim_mail( WPCPM_Student_Registration_Process::MAIL_KEY, WPCPM_Form_Guard::MAIL_PER_DAY );
}

$id = switched_reg( 'written', $zdzblo, array( 'enrollment' => 'enrSITE0000000091' ) );

ck( 'the day\'s limit spent: ceiling, the signal, no email; called again, told',
	array( switched( $id ), reg_signals( $id ), $GLOBALS['mail'], switched( $id ) ),
	array( 'ceiling', array( 'mail-ceiling' ), array(), 'told' ) );

$client                = site_world( false );
$GLOBALS['mail_fails'] = true;
$id                    = switched_reg( 'written', $zdzblo, array( 'enrollment' => 'enrSITE0000000091' ) );

ck( 'the mail layer refusing: failed, the signal; called again, told',
	array( switched( $id ), reg_signals( $id ), $GLOBALS['mail'], switched( $id ) ),
	array( 'failed', array( 'mail-failed' ), array(), 'told' ) );

$GLOBALS['mail_fails'] = false;

// End to end: the switch's own path leaves `mail` empty, and the sender tells each once.
$client = site_world( false );
record_freeze();
$made   = waiting_reg( site_answers() );
$GLOBALS['enr']['recCURRENT000001'] = array( 'key' => 'recCURRENT000001', 'user_id' => 0, 'email' => 'cur@example.org', 'state' => 'enrolled', 'post_id' => 79501 );
$filed  = waiting_reg( site_answers( array( 'email' => 'cur@example.org' ) ) );
WPCPM_Student_Registration_Process::to_enrollment( $made, array( 'now' => $T, 'notify' => false ) );
WPCPM_Student_Registration_Process::to_enrollment( $filed, array( 'now' => $T, 'notify' => false ) );
$silent = $GLOBALS['mail'];

ck( 'the switch\'s path sends nothing, and the sender then tells each once: the received and the already email',
	array( $silent, switched( $made ), switched( $filed ), mail_log(), switched( $made ), switched( $filed ), count( $GLOBALS['mail'] ) ),
	array( array(), 'sent', 'sent', array( 'student-registration-received to pad@example.org', 'student-registration-already to cur@example.org' ), 'told', 'told', 2 ) );

record_freeze( false );

$switched_body = form_method_body( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-registration-process.php' ), 'announce_switched' );

ck( 'it sends through announce() alone, with no call of the mail layer of its own (read off the source)',
	array( '' !== $switched_body, false !== strpos( $switched_body, 'self::announce(' ), false !== strpos( $switched_body, 'WPCPM_Mail::' ) ),
	array( true, true, false ) );
no_request( 'announce_switched()' );

echo "\n--- announce_switched() reads the registration again under the address's lock ---\n";

$zdzblo_lock = WPCPM_Student_Registration::lock_name( 'zdzblo@example.org' );

// The copy dropped before the first read, and again right after the lock is taken; the lock let go after a send.
$client            = site_world( false );
$id                = switched_reg( 'written', $zdzblo, array( 'enrollment' => 'enrSITE0000000091' ) );
$GLOBALS['events'] = array();
switched( $id );
$seen = $GLOBALS['events'];
unset( $GLOBALS['events'] );
$taken = array_search( 'lock insert', $seen, true );

ck( 'the copy of the registration is dropped before its first read, and again right after the address\'s lock is taken; the lock is let go after the send',
	array( $seen[0] ?? null, false === $taken ? null : ( $seen[ $taken + 1 ] ?? null ), array_key_exists( $zdzblo_lock, $GLOBALS['opts'] ) ),
	array( 'drop post_meta ' . $id, 'drop post_meta ' . $id, false ) );

// Another request, played between the first read and the lock: a stale lock row is there, so the take-over's
// moment comes, and the other request acts in it.
$raced = array(
	'tells the person'          => array( static function ( $id ) { update_post_meta( $id, WPCPM_Student_Registration::META_OUTCOME, array( 'enrollment' => 'enrSITE0000000091', 'mail' => 'sent' ) ); }, 'told' ),
	'puts it back to waiting'   => array( static function ( $id ) { update_post_meta( $id, WPCPM_Student_Registration::META_STATE, WPCPM_Student_Registration::STATE_WAITING ); }, 'wpcpm_sreg_state' ),
	'deletes it'                => array( static function ( $id ) { wp_delete_post( $id, true ); }, 'wpcpm_sreg_state' ),
	'files it already'          => array( static function ( $id ) { update_post_meta( $id, WPCPM_Student_Registration::META_STATE, WPCPM_Student_Registration::STATE_ALREADY ); }, 'wpcpm_sreg_state' ),
	'files it under an account' => array( static function ( $id ) { update_post_meta( $id, WPCPM_Student_Registration::META_STATE, WPCPM_Student_Registration::STATE_ACCOUNT ); }, 'wpcpm_sreg_state' ),
);
$races = array();

foreach ( $raced as $what => $pair ) {
	$client = site_world( false );
	$id     = switched_reg( 'written', $zdzblo, array( 'enrollment' => 'enrSITE0000000091' ) );
	$other  = $pair[0];

	$GLOBALS['opts'][ $zdzblo_lock ]  = '1';
	$GLOBALS['wpdb']->before_takeover = static function () use ( $other, $id ) {
		$other( $id );
	};

	$races[ $what ] = array( switched( $id ), $GLOBALS['mail'], array_key_exists( $zdzblo_lock, $GLOBALS['opts'] ) );
}

$GLOBALS['wpdb']->before_takeover = null;

ck( 'another request between the first read and the lock: told, or refused, nothing sent, and the lock let go each time',
	$races,
	array_map( static function ( $pair ) { return array( $pair[1], array(), false ); }, $raced ) );

$client  = site_world( false );
$refused = array();

foreach ( array( 'filed under an account' => array( 'account', array( 'user' => 79, 'enrollment' => 'enrSITE0000000091' ) ), 'failed' => array( 'failed', array( 'enrollment' => 'enrSITE0000000091' ) ) ) as $what => $pair ) {
	$id = switched_reg( $pair[0], $zdzblo, $pair[1] );

	$refused[ $what ] = switched( $id );
}

ck( 'a registration filed under an account, and a failed one, each holding an enrollment key: refused, nothing sent',
	array( $refused, $GLOBALS['mail'] ),
	array( array( 'filed under an account' => 'wpcpm_sreg_state', 'failed' => 'wpcpm_sreg_state' ), array() ) );

echo "\n--- The hourly run tells whoever is owed a registration email ---\n";

if ( ! class_exists( 'WPCPM_People_Switch' ) ) {
	/** The switch's stamped steps, as the suite sets them. */
	final class WPCPM_People_Switch {
		public static function steps(): array {
			return isset( $GLOBALS['switch_steps'] ) ? $GLOBALS['switch_steps'] : array();
		}
	}
}

/** Date a registration's post: when it arrived, in UTC and on the site's clock; one settled was filed then too. */
function arrived_at( $id, $at ) {
	$post = get_post( $id );

	$post->post_date_gmt = gmdate( 'Y-m-d H:i:s', (int) $at );
	$post->post_date     = gmdate( 'Y-m-d H:i:s', (int) $at + (int) $GLOBALS['site_offset'] );

	if ( '' !== (string) get_post_meta( $id, WPCPM_Student_Registration::META_SETTLED, true ) ) {
		update_post_meta( $id, WPCPM_Student_Registration::META_SETTLED, (int) $at );
	}

	return $id;
}

/** The move's freeze began at this time, as step 1's facts keep it; 0 for no stamped step 1. */
function freeze_began( $at ) {
	$GLOBALS['switch_steps'] = $at > 0 ? array( 1 => array( 'at' => $at, 'by' => 0, 'facts' => array( 'since' => $at ) ) ) : array();
}

// Killed after its state, before its email: written with its enrollment, `mail` empty.
$client = site_world();
freeze_began( $T - 2 * DAY_IN_SECONDS );
$id = arrived_at( waiting_reg( site_answers() ), $T - HOUR_IN_SECONDS );
killed_at( WPCPM_Student_Registration::META_SETTLED, static function () use ( $id, $client ) {
	WPCPM_Student_Registration_Process::process( $id, $client, $GLOBALS['T'] );
} );
$killed_mail = $GLOBALS['mail'];
WPCPM_Student_Registration_Process::run_hourly( $T, $client );
$first_run = mail_log();
WPCPM_Student_Registration_Process::run_hourly( $T + HOUR_IN_SECONDS, $client );

ck( 'a registration killed after its state, nobody told: the next hourly run tells it once, and the one after does not',
	array( $killed_mail, reg_state( $id ), $first_run, mail_log(), reg_outcome( $id )['mail'] ),
	array( array(), 'written', array( 'student-registration-received to pad@example.org' ), array( 'student-registration-received to pad@example.org' ), 'sent' ) );

// An already of before the freeze began, and one of eight days ago with the freeze ten days old: neither is told.
$client = site_world();
freeze_began( $T - 2 * DAY_IN_SECONDS );
$old = arrived_at( switched_reg( 'already', array( 'email' => 'before@example.org' ), array( 'found_on' => 'record' ) ), $T - 3 * DAY_IN_SECONDS );
WPCPM_Student_Registration_Process::run_hourly( $T, $client );
$before_freeze = $GLOBALS['mail'];
$old_mail      = reg_outcome( $old )['mail'];

$client = site_world();
freeze_began( $T - 10 * DAY_IN_SECONDS );
$week = arrived_at( switched_reg( 'already', array( 'email' => 'week@example.org' ), array( 'found_on' => 'record' ) ), $T - 8 * DAY_IN_SECONDS );
WPCPM_Student_Registration_Process::run_hourly( $T, $client );

ck( 'one filed before the freeze began is never told, and one eight days old, after a freeze ten days old, is not told',
	array( $before_freeze, $old_mail, $GLOBALS['mail'], reg_outcome( $week )['mail'] ),
	array( array(), '', array(), '' ) );

// With no freeze stamped nobody is told.
$client = site_world();
freeze_began( 0 );
arrived_at( switched_reg( 'already', array( 'email' => 'nofreeze@example.org' ), array( 'found_on' => 'record' ) ), $T - HOUR_IN_SECONDS );
WPCPM_Student_Registration_Process::run_hourly( $T, $client );

ck( 'no freeze of the move stamped: nobody is told', $GLOBALS['mail'], array() );

// Frozen, and the setting off: nobody is told, and with the setting off the owed are not even asked for.
$client = site_world();
freeze_began( $T - 2 * DAY_IN_SECONDS );
$owed = arrived_at( switched_reg( 'already', array( 'email' => 'owed@example.org' ), array( 'found_on' => 'record' ) ), $T - HOUR_IN_SECONDS );
record_freeze();
WPCPM_Student_Registration_Process::run_hourly( $T, $client );
$frozen_mail = $GLOBALS['mail'];
record_freeze( false );
$GLOBALS['settings']['people_on_site'] = false;
$GLOBALS['posts_asked']                = array();
WPCPM_Student_Registration_Process::run_hourly( $T, $client );
$asked = array_filter( $GLOBALS['posts_asked'], static function ( $query ) {
	foreach ( isset( $query['meta_query'] ) ? (array) $query['meta_query'] : array() as $clause ) {
		if ( is_array( $clause ) && isset( $clause['value'] ) && is_array( $clause['value'] ) && in_array( 'already', $clause['value'], true ) && in_array( 'written', $clause['value'], true ) ) {
			return true;
		}
	}

	return false;
} );
unset( $GLOBALS['posts_asked'] );

ck( 'frozen: nobody told; the setting off: nobody told, and no query asks for the written and the already',
	array( $frozen_mail, $GLOBALS['mail'], count( $asked ), reg_outcome( $owed )['mail'] ),
	array( array(), array(), 0, '' ) );

// Thirty owed: twenty-five told, the oldest.
$client = site_world();
freeze_began( $T - 2 * DAY_IN_SECONDS );
$thirty = array();

for ( $i = 0; $i < 30; $i++ ) {
	$thirty[] = arrived_at( switched_reg( 'already', array( 'email' => sprintf( 'owed%02d@example.org', $i ) ), array( 'found_on' => 'record' ) ), $T - DAY_IN_SECONDS + $i * 60 );
}

WPCPM_Student_Registration_Process::run_hourly( $T, $client );

ck( 'thirty owed: twenty-five told in one run, the oldest',
	mail_log(),
	array_map( static function ( $i ) { return sprintf( 'student-registration-already to owed%02d@example.org', $i ); }, range( 0, 24 ) ) );

// Forty older registrations owed nothing, then one owed: the owed one is reached in the same run.
foreach ( array( 'told already' => array( 'already', array( 'found_on' => 'record', 'mail' => 'sent' ) ), 'written to Airtable' => array( 'written', array( 'record' => 'recSTUDENTROW0001' ) ) ) as $what => $pair ) {
	$client = site_world();
	freeze_began( $T - 2 * DAY_IN_SECONDS );

	for ( $i = 0; $i < 40; $i++ ) {
		arrived_at( switched_reg( $pair[0], array( 'email' => sprintf( 'older%02d@example.org', $i ) ), $pair[1] ), $T - DAY_IN_SECONDS + $i * 60 );
	}

	arrived_at( switched_reg( 'already', array( 'email' => 'owed@example.org' ), array( 'found_on' => 'record' ) ), $T - HOUR_IN_SECONDS );
	WPCPM_Student_Registration_Process::run_hourly( $T, $client );

	ck( 'forty older ' . $what . ', then one owed: the owed one is told in the same run', mail_log(), array( 'student-registration-already to owed@example.org' ) );
}

/** When a registration was filed: its settled time, set apart from when it arrived. */
function filed_at( $id, $at ) {
	update_post_meta( $id, WPCPM_Student_Registration::META_SETTLED, (int) $at );

	return $id;
}

// The freeze's start is step 1's `since`, read in UTC: the stamp's own time is set apart from it, and the site's
// clock runs two hours ahead of UTC.
$client                  = site_world();
$GLOBALS['switch_steps'] = array( 1 => array( 'at' => $T - DAY_IN_SECONDS, 'by' => 0, 'facts' => array( 'since' => $T - 2 * DAY_IN_SECONDS ) ) );
$bounds                  = array(
	'between the freeze\'s start and the stamp' => arrived_at( switched_reg( 'already', array( 'email' => 'between@example.org' ), array( 'found_on' => 'record' ) ), $T - 2 * DAY_IN_SECONDS + 600 ),
	'in the freeze\'s first second'             => arrived_at( switched_reg( 'already', array( 'email' => 'first@example.org' ), array( 'found_on' => 'record' ) ), $T - 2 * DAY_IN_SECONDS ),
	'a second before it'                        => arrived_at( switched_reg( 'already', array( 'email' => 'second@example.org' ), array( 'found_on' => 'record' ) ), $T - 2 * DAY_IN_SECONDS - 1 ),
);
WPCPM_Student_Registration_Process::run_hourly( $T, $client );

ck( 'filed between the freeze\'s start and step 1\'s stamp: told; in the freeze\'s first second: told; a second before it: not told',
	array_map( static function ( $id ) { return reg_outcome( $id )['mail']; }, $bounds ),
	array( 'between the freeze\'s start and the stamp' => 'sent', 'in the freeze\'s first second' => 'sent', 'a second before it' => '' ) );

// Both bounds count from when a registration was filed, its settled time; one with none counts from its arrival.
$client = site_world();
freeze_began( $T - 10 * DAY_IN_SECONDS );
$filed = array(
	'arrived eight days ago, filed an hour ago'   => filed_at( arrived_at( switched_reg( 'already', array( 'email' => 'late@example.org' ), array( 'found_on' => 'record' ) ), $T - 8 * DAY_IN_SECONDS ), $T - HOUR_IN_SECONDS ),
	'arrived and filed eight days ago'            => filed_at( arrived_at( switched_reg( 'already', array( 'email' => 'eight@example.org' ), array( 'found_on' => 'record' ) ), $T - 8 * DAY_IN_SECONDS ), $T - 8 * DAY_IN_SECONDS ),
	'arrived before the freeze, filed after it'   => filed_at( arrived_at( switched_reg( 'already', array( 'email' => 'waited@example.org' ), array( 'found_on' => 'record' ) ), $T - 11 * DAY_IN_SECONDS ), $T - 2 * HOUR_IN_SECONDS ),
	'arrived and filed before the freeze'         => filed_at( arrived_at( switched_reg( 'already', array( 'email' => 'older@example.org' ), array( 'found_on' => 'record' ) ), $T - 12 * DAY_IN_SECONDS ), $T - 11 * DAY_IN_SECONDS ),
);
$unsettled = arrived_at( switched_reg( 'already', array( 'email' => 'unsettled@example.org' ), array( 'found_on' => 'record' ) ), $T - 3 * HOUR_IN_SECONDS );
delete_post_meta( $unsettled, WPCPM_Student_Registration::META_SETTLED );
$filed['no settled time, arrived three hours ago'] = $unsettled;
WPCPM_Student_Registration_Process::run_hourly( $T, $client );

ck( 'the bounds count from when a registration was filed: filed an hour ago, told; filed eight days ago, not; filed after the freeze, told; filed before it, never; with no settled time, from its arrival',
	array_map( static function ( $id ) { return reg_outcome( $id )['mail']; }, $filed ),
	array(
		'arrived eight days ago, filed an hour ago' => 'sent',
		'arrived and filed eight days ago'          => '',
		'arrived before the freeze, filed after it' => 'sent',
		'arrived and filed before the freeze'       => '',
		'no settled time, arrived three hours ago'  => 'sent',
	) );

unset( $GLOBALS['switch_steps'] );
no_request( 'the owed' );

echo "\n--- The registration is marked before its email goes ---\n";

$client               = site_world();
$GLOBALS['mail_dies'] = true;
$id                   = waiting_reg( site_answers() );
$died                 = false;

try {
	WPCPM_Student_Registration_Process::process( $id, $client, $T );
} catch ( WPCPM_Test_Mail_Died $e ) {
	$died = true;
}

$GLOBALS['mail_dies'] = false;
$run                  = WPCPM_Student_Registration_Process::run_hourly( $T + 3600 );

ck( 'the mail layer died in the received email: the registration was written first, and the next run sends nothing more and makes nothing more',
	array( $died, reg_state( $id ), reg_outcome( $id )['enrollment'] ?? null, $run['tried'], $GLOBALS['mail'], count( $GLOBALS['enr_inserts'] ) ),
	array( true, 'written', 'enrSITE0000000001', 0, array(), 1 ) );
no_request( 'the mail layer' );

echo "\n--- The Registrations tab ---\n";

/** The tab's world: an Administrator signed in, the setting as given, and a registration of each state. */
function site_tab_world( $site ) {
	tab_world();

	$GLOBALS['settings']['people_on_site'] = (bool) $site;
	$GLOBALS['settings']['base_id']        = 'appTESTBASE000001';
	$GLOBALS['settings']['students_table'] = 'tblSTUDENTS000001';
	$GLOBALS['next_id']                    = 62000;
	$GLOBALS['enr']                        = array();
	$GLOBALS['enr_inserts']                = array();
	$GLOBALS['minted']                     = 0;
	record_freeze( false );

	$rows = array(
		'site'    => tab_reg( 'written', array( 'email' => 'site@example.org' ), array( 'enrollment' => 'enrSITE0000000007' ) ),
		'airtable' => tab_reg( 'written', array( 'email' => 'air@example.org' ), array( 'record' => 'recSTUDENTROW0001', 'left_out' => array( 'Languages' => array( 'why' => 'unmatched', 'values' => array( 'Klingon' ) ) ) ) ),
		'waiting' => tab_reg( 'waiting', array( 'email' => 'wait@example.org' ), array( 'tries' => 2, 'tried_at' => 1700000000, 'error' => 'wpcpm_person_locked' ) ),
		'failed'  => tab_reg( 'failed', array( 'email' => 'fail@example.org' ), array( 'error' => 'The site could not make a key for the enrollment. It is tried again within the hour.' ) ),
		'byrow'   => tab_reg( 'already', array( 'email' => 'row@example.org' ), array( 'records' => array( 'recEXISTINGROW001' ) ) ),
		'current' => tab_reg( 'already', array( 'email' => 'current@example.org' ), array( 'records' => array(), 'found_on' => 'record' ) ),
		'account' => tab_reg( 'account', array( 'email' => 'acct@example.org' ), array( 'user' => 79 ) ),
		'spam'    => tab_reg( 'spam', array( 'email' => 'bot@example.org' ) ),
	);

	return $rows;
}

site_tab_world( false );
$off_page = tab_html();

ck( 'off: the tab, drawn whole, is byte for byte the drawing of the code before the record was kept on the site',
	md5( $off_page ),
	'20cc1b7ccf29c448a8cdc4e158e0c709' );
// A registration that waits since before the switch noted Airtable's own answer: once the site keeps the record the tab
// says the save failed, and that it is tried again, and no word of Airtable.
$old_answer = 'Airtable request failed (HTTP 422): Unknown field name';
$answer_of  = new ReflectionMethod( 'WPCPM_Student_Registrations_Tab', 'error_text' );

if ( PHP_VERSION_ID < 80100 ) {
	$answer_of->setAccessible( true );
}

ck( 'an answer of Airtable noted on a registration is printed as it is before the switch, and in the site\'s words after it',
	array( $answer_of->invoke( null, $old_answer, false, true ), $answer_of->invoke( null, $old_answer, true, true ), $answer_of->invoke( null, $old_answer, true, false ), $answer_of->invoke( null, 'The site could not make a key for the enrollment.', true, false ) ),
	array( $old_answer, 'The registration could not be saved at that moment. It is tried again every hour.', 'The registration could not be saved at that moment.', 'The site could not make a key for the enrollment.' ) );

// The form's page and the received email's trigger, in each mode.
$words_mode = $GLOBALS['settings']['people_on_site'] ?? false;
$closed_of  = new ReflectionMethod( 'WPCPM_Student_Registration_Form', 'closed_reason' );

if ( PHP_VERSION_ID < 80100 ) {
	$closed_of->setAccessible( true );
}

$closed_said = array();

foreach ( array( 'off' => false, 'on' => true ) as $words_when => $words_on ) {
	form_world();
	$GLOBALS['settings']['people_on_site'] = $words_on;
	$GLOBALS['settings']['api_token']      = '';
	$closed_said[ $words_when ]['no token'] = (string) $closed_of->invoke( null );
	form_world();
	$GLOBALS['settings']['people_on_site'] = $words_on;
	delete_option( WPCPM_Student_Airtable_Row::LANGUAGES_OPTION );
	$closed_said[ $words_when ]['no languages'] = (string) $closed_of->invoke( null );
	$words_templates                            = include WPCPM_PLUGIN_DIR . 'includes/mail/templates/student-registrations.php';
	$closed_said[ $words_when ]['trigger']      = $words_templates['student-registration-received']['trigger'] ?? '';
}

$GLOBALS['settings']['people_on_site'] = $words_mode;
ck( 'the form asks for the connection and for the languages read from Airtable before the switch; once the site keeps the record it needs no connection, and with no languages it says so with no word of Airtable; and so does the trigger of the received email',
	$closed_said,
	array(
		'off' => array(
			'no token'     => 'This form is not shown yet: Airtable is not connected, so no registration could be written. Connect it on the Connection tab of WPCredits Program > Settings.',
			'no languages' => 'This form is not shown yet: the languages have not been read from Airtable yet. They are read within the hour.',
			'trigger'      => 'When a student registers through the form on the site and the registration is written to Airtable: to the address the registration gives.',
		),
		'on'  => array(
			'no token'     => '',
			'no languages' => 'This form is not shown yet: the site\'s list of languages is empty. Tell the person who maintains the site.',
			'trigger'      => 'When a student registers through the form on the site and becomes a student waiting for a decision: to the address the registration gives.',
		),
	) );
site_tab_world( false );

ck( 'off: the eight notices are today\'s', md5( serialize( WPCPM_Student_Registrations_Tab::messages() ) ), md5( serialize( array(
	'sreg-written' => array( 'success', 'The registration is written to Airtable, and the student is sent the received email.' ),
	'sreg-settled' => array( 'success', 'The registration is settled without a new row: the address has an account or is registered already, and the student is sent that email.' ),
	'sreg-waiting' => array( 'warning', 'Airtable could not take the registration; it waits, and is tried again every hour.' ),
	'sreg-failed'  => array( 'error', 'Airtable refused the registration again. The reason is on it.' ),
	'sreg-busy'    => array( 'warning', 'Another request is writing a registration for that address at this moment. Reload the page in a minute.' ),
	'sreg-deleted' => array( 'success', 'The registration is deleted for good.' ),
	'sreg-unknown' => array( 'error', 'There is no registration with that ID.' ),
	'sreg-state'   => array( 'error', 'That registration is not in a state this press applies to. Reload the page to see where it got to.' ),
) ) ) );

$tab_rows = site_tab_world( true );

// Rows only site mode draws: refusals by each code that can occur and one that cannot, and an entry a
// Students Reports row answered before the switch.
$tab_rows['current_code'] = tab_reg( 'waiting', array( 'email' => 'code1@example.org' ), array( 'error' => 'wpcpm_enr_current' ) );
$tab_rows['write_code']   = tab_reg( 'failed', array( 'email' => 'code2@example.org' ), array( 'error' => 'wpcpm_enr_write' ) );
$tab_rows['other_code']   = tab_reg( 'failed', array( 'email' => 'code3@example.org' ), array( 'error' => 'wpcpm_enr_key' ) );
$tab_rows['reports']      = tab_reg( 'already', array( 'email' => 'reports@example.org' ), array( 'records' => array(), 'found_on' => 'reports' ) );

$page     = tab_html();

// The one sentence reworded since that drawing: what a registration that waits for the hourly run says.
$waits_now  = 'The student could not be added yet. The site tries again every hour.';
$waits_then = 'It could not be made into an enrollment yet; it is tried again every hour.';

$unconfirmed_view = '<li class="unconfirmed"><a href="' . esc_url( WPCPM_Student_Registrations_Tab::view_url( 'unconfirmed' ) ) . '">Not confirmed yet <span class="count">(0)</span></a> |</li>';

ck( 'site mode: the tab, drawn whole with an entry of each kind of today, is byte for byte the drawing of the code before an entry filed under another could keep its own answers, but for the view of the unconfirmed, right after Waiting to be written',
	array( md5( str_replace( array( $unconfirmed_view, $waits_now ), array( '', $waits_then ), $page ) ), substr_count( $page, '</a> |</li>' . $unconfirmed_view . '<li class="failed">' ), false !== strpos( $page, '<li class="waiting">' ) && strpos( $page, '<li class="waiting">' ) < strpos( $page, $unconfirmed_view ) ),
	array( '5ef314520e9cfc9ddf92a75037a7ec78', 1, true ) );

$rowof    = static function ( $id ) use ( $page ) {
	preg_match( '#<li class="wpcpm-queue-item" id="wpcpm-sreg-' . $id . '">.*?</li>#s', $page, $m );

	return isset( $m[0] ) ? $m[0] : '';
};

ck( 'site mode: the row the site made says Made an enrollment on the site, with the key, and never Written to Airtable or a link to Airtable',
	array(
		false !== strpos( $rowof( $tab_rows['site'] ), '<strong>Made an enrollment on the site</strong>: enrSITE0000000007</p>' ),
		false !== strpos( $rowof( $tab_rows['site'] ), 'Written to Airtable' ),
		false !== strpos( $rowof( $tab_rows['site'] ), 'airtable.com' ),
	),
	array( true, false, false ) );
ck( 'site mode: the introduction is the site\'s',
	false !== strpos( $page, '<p class="description">Students who registered through the form on the site, newest first. A registration becomes a student waiting for a decision on the Students view unless the address is registered already; one that cannot be made waits and is tried again every hour, and after 72 hours shows as Could not be written.</p>' ),
	true );
ck( 'site mode: nothing on the tab says Airtable or links to it, a registration written there before the move among the rows',
	array( stripos( $page, 'airtable' ), false !== strpos( $page, 'not in the base' ) ),
	array( false, false ) );
ck( 'site mode: the waiting row says why in the site\'s words, and a refusal\'s code is given in a sentence of the tab\'s own',
	false !== strpos( $rowof( $tab_rows['waiting'] ), '<strong>Waiting to be written</strong>: The student could not be added yet. The site tries again every hour. Tried 2 times, last on November 15, 2023 12:13 am. Somebody else was changing this student&#039;s record at that moment. It is tried again every hour.</p>' ),
	true );
ck( 'site mode: each refusal that can occur in a sentence of its own, any other with its code in brackets; a waiting row adds that it is tried again',
	array(
		false !== strpos( $rowof( $tab_rows['current_code'] ), 'The site tries again every hour. The address already holds a current enrollment. It is tried again every hour.</p>' ),
		false !== strpos( $rowof( $tab_rows['write_code'] ), '<strong>Could not be written</strong>: The site could not save the enrollment.</p>' ),
		false !== strpos( $rowof( $tab_rows['other_code'] ), '<strong>Could not be written</strong>: The site could not make the enrollment (wpcpm_enr_key).</p>' ),
	),
	array( true, true, true ) );
ck( 'site mode: an entry a Students Reports row answered before the switch is Already registered, with no reason that names a table of Airtable\'s',
	array( false !== strpos( $rowof( $tab_rows['reports'] ), '<strong>Already registered</strong></p>' ), false !== strpos( $rowof( $tab_rows['reports'] ), 'Students Reports' ) ),
	array( true, false ) );
ck( 'site mode: the failed row gives its sentence as noted, and an entry the one-current rule filed says why',
	array(
		false !== strpos( $rowof( $tab_rows['failed'] ), '<strong>Could not be written</strong>: The site could not make a key for the enrollment. It is tried again within the hour.' ),
		false !== strpos( $rowof( $tab_rows['current'] ), '<strong>Already registered</strong>: the address already holds a current enrollment.' ),
		false !== strpos( $rowof( $tab_rows['airtable'] ), '<strong>Written before the record moved to this site</strong></p>' ),
		false !== strpos( $rowof( $tab_rows['byrow'] ), '<strong>Already registered</strong></p>' ),
	),
	array( true, true, true, true ) );
ck( 'site mode: the four notices of the site, word for word, the rest as they were, and the five of a registration put back to ask for its link',
	WPCPM_Student_Registrations_Tab::messages(),
	array(
		'sreg-written'         => array( 'success', 'The student is added and waits for a decision under Students. An email tells them the registration was received.' ),
		'sreg-settled'         => array( 'info', 'Nobody was added: this email address is registered already.' ),
		'sreg-waiting'         => array( 'warning', 'The student could not be added yet. The site tries again every hour.' ),
		'sreg-failed'          => array( 'error', 'The student could not be added. The registration says why.' ),
		'sreg-busy'            => array( 'warning', 'Another request is writing a registration for that address at this moment. Reload the page in a minute.' ),
		'sreg-deleted'         => array( 'success', 'The registration is deleted for good.' ),
		'sreg-unknown'         => array( 'error', 'There is no registration with that ID.' ),
		'sreg-state'           => array( 'error', 'That registration is not in a state this press applies to. Reload the page to see where it got to.' ),
		'sreg-spam'            => array( 'success', 'The registration is marked as spam. The student is sent nothing.' ),
		'sreg-written-unsent'  => array( 'warning', 'The student is added and waits for a decision under Students. The email to them was not sent: the registration says why.' ),
		'sreg-link-sent'       => array( 'success', 'The registration is put back, not confirmed: its address is sent a link, and the registration counts once the link is followed.' ),
		'sreg-link-covered'    => array( 'success', 'The registration is put back, not confirmed: the address holds a link that still works, and that link now confirms this registration, so no new link was sent.' ),
		'sreg-link-superseded' => array( 'warning', 'The registration is put back, not confirmed: a registration from the same address sent after this one replaces it, so this one is sent no link and cannot be confirmed.' ),
		'sreg-link-later'      => array( 'warning', 'The registration is put back, not confirmed: its link could not be sent at this moment, and the hourly run tries again for three days.' ),
		'sreg-link-failed'     => array( 'error', 'The registration is put back, not confirmed, but the email with its link could not be sent.' ),
	) );

$GLOBALS['airtable']          = array();
$GLOBALS['transport_refuses'] = true;
$out                          = tab_press( 'handle_write', WPCPM_Student_Registrations_Tab::ACTION_WRITE, $tab_rows['failed'] );

ck( 'site mode: Write it now on a failed registration makes the enrollment and asks Airtable nothing',
	array( $out, reg_state( $tab_rows['failed'] ), tab_flashed(), count( $GLOBALS['enr_inserts'] ), $GLOBALS['sent'] ),
	array( $back, 'written', 'sreg-written', 1, array() ) );

$unsent_reg            = tab_reg( 'failed', array( 'email' => 'unsent-one@example.org', 'name' => 'Unsent Person' ) );
$GLOBALS['mail_fails'] = true;
tab_press( 'handle_write', WPCPM_Student_Registrations_Tab::ACTION_WRITE, $unsent_reg );
$GLOBALS['mail_fails'] = false;
ck( 'site mode: Write it now whose email the mail host refused makes the enrollment and says that the email was not sent',
	array( reg_state( $unsent_reg ), tab_flashed() ),
	array( 'written', 'sreg-written-unsent' ) );

echo "\n--- The Registrations tab heads an entry by its own answers when it has them ---\n";

/** The heading of a registration's row: the name, then the address. */
function row_heading( $page, $id ) {
	preg_match( '#<li class="wpcpm-queue-item" id="wpcpm-sreg-' . (int) $id . '"><h3 class="wpcpm-queue-title"><span class="wpcpm-inst-name__text">(.*?)</span> <span class="wpcpm-inst-muted">(.*?)</span></h3>#s', $page, $m );

	return isset( $m[1] ) ? array( $m[1], $m[2] ) : null;
}

$kept  = array();
$today = array();

foreach ( array( 'off' => false, 'site mode' => true ) as $how => $site ) {
	site_tab_world( $site );

	$holder = tab_reg( 'written', array( 'email' => 'holder@example.org', 'name' => 'Holder Person' ), $site ? array( 'enrollment' => 'enrSITE0000000008' ) : array( 'record' => 'recSTUDENTROW0001' ) );
	// An entry of today: the form filed it under the holder, with no answers.
	$bare = WPCPM_Student_Registration::store( array( 'email' => 'Holder@Example.org', 'name' => 'Gone Name' ), 'already', array(), $tab_consent, $holder );

	// The view of the unconfirmed, which site mode adds after Waiting to be written, taken out.
	$today[ $how ] = md5( str_replace( array( '<li class="unconfirmed"><a href="' . esc_url( WPCPM_Student_Registrations_Tab::view_url( 'unconfirmed' ) ) . '">Not confirmed yet <span class="count">(0)</span></a> |</li>', $waits_now ), array( '', $waits_then ), tab_html() ) );

	// Three kinds that keep their own answers: one that went back, a repeat cut short after its state, and one
	// cut short after its pointer and then filed another way.
	$went  = tab_reg( 'already', array( 'email' => 'holder@example.org', 'name' => 'Back Again' ), array( 'back' => true, 'mail' => 'sent' ) );
	$cut   = tab_reg( 'already', array( 'email' => 'holder@example.org', 'name' => 'Cut After State' ) );
	$other = tab_reg( 'already', array( 'email' => 'holder@example.org', 'name' => 'Filed Otherwise' ), array( 'found_on' => 'record' ) );

	foreach ( array( $went, $cut, $other ) as $one ) {
		update_post_meta( $one, WPCPM_Student_Registration::META_FIRST, $holder );
	}

	$page = tab_html();

	$kept[ $how ] = array(
		'no answers'      => row_heading( $page, $bare ),
		'went back'       => row_heading( $page, $went ),
		'cut after state' => row_heading( $page, $cut ),
		'filed otherwise' => row_heading( $page, $other ),
	);
}

ck( 'an entry filed under another is headed by its own name and address when it keeps its answers, and by the holder\'s only when it has none',
	$kept,
	array_fill_keys(
		array( 'off', 'site mode' ),
		array(
			'no answers'      => array( 'Holder Person', 'holder@example.org' ),
			'went back'       => array( 'Back Again', 'holder@example.org' ),
			'cut after state' => array( 'Cut After State', 'holder@example.org' ),
			'filed otherwise' => array( 'Filed Otherwise', 'holder@example.org' ),
		)
	) );
ck( 'with the entries of today alone (a holder and one filed under it with no answers), the tab is byte for byte the drawing of the code before, off and in site mode, but for the view of the unconfirmed',
	$today,
	array( 'off' => 'eedb2b88daf08130ebb7306a17dc2293', 'site mode' => 'e02895dee7aab40775471932c03778a1' ) );

echo "\n--- The Registrations tab during the freeze ---\n";

$tab_rows = site_tab_world( false );
record_freeze();
$h3  = tab_reg( 'waiting', array( 'email' => 'held3@example.org' ), array(), array( 'held' ) );
$out = tab_press( 'handle_write', WPCPM_Student_Registrations_Tab::ACTION_WRITE, $h3 );

ck( 'frozen: Write it now on a held one takes the hold off, the registration waits and Airtable is asked nothing, and the notice is the freeze\'s line, which promises nothing kept',
	array( $out, reg_state( $h3 ), reg_signals( $h3 ), tab_flashed(), $GLOBALS['sent'], WPCPM_Student_Registrations_Tab::messages()['sreg-frozen'] ?? null ),
	array( $back, 'waiting', array(), 'sreg-frozen', array(), array( 'warning', 'The program\'s records are being moved to this site. You can read everything; saving comes back by ' . WPCPM_People_Move_Card::utc( 1798423200 ) . '.' ) ) );

record_freeze( false );

ck( '   and once the freeze is lifted that notice is no notice at all: none is drawn', array_key_exists( 'sreg-frozen', WPCPM_Student_Registrations_Tab::messages() ), false );

echo "\n--- The hourly run rebuilds the views once ---\n";

/*
 * Once the site keeps the record, every enrollment made rebuilds that person's views, and each rebuild scans the
 * record: the hourly run settles its registrations inside one `WPCPM_People_Views::batch()`, so the views are
 * rebuilt once after them. Each scenario runs first while the views class is not loaded, then with a stand-in
 * whose `batch()` keeps how deep each entry was and how many enrollments were made inside it, and runs the work,
 * throwing on what it throws, as the real one does.
 */

/**
 * One hourly run, from its own world, read whole but for the registrations' post IDs.
 *
 * @param string $which `site` (two waiting registrations), `off` (one, the setting off) or `thrown` (the request
 *                      dies once the first enrollment is written).
 * @return array
 */
function hourly_scenario( $which ) {
	global $T;

	$client = site_world( 'off' !== $which );
	$ids    = array( waiting_reg( site_answers() ) );

	if ( 'site' === $which ) {
		$ids[] = waiting_reg( site_answers( array( 'email' => 'second@example.org', 'name' => '架空 花子' ) ) );
	}

	if ( 'thrown' === $which ) {
		$GLOBALS['enr_killed'] = true;

		try {
			WPCPM_Student_Registration_Process::run_hourly( $T, $client );

			return array( 'nothing thrown' );
		} catch ( WPCPM_Test_Killed $thrown ) {
			return array( get_class( $thrown ), $thrown->getMessage(), count( $GLOBALS['enr_inserts'] ), array_map( 'reg_state', $ids ) );
		}
	}

	$run = WPCPM_Student_Registration_Process::run_hourly( $T, $client );

	return array( $run, array_map( 'reg_state', $ids ), count( $GLOBALS['enr_inserts'] ), count( $GLOBALS['sent'] ), mail_log() );
}

$hourly_without = array();

foreach ( array( 'site', 'off', 'thrown' ) as $which ) {
	$hourly_without[ $which ] = hourly_scenario( $which );
}

ck( 'without the views class the hourly run settles as it did: two enrollments made in site mode, a throw coming out of the run',
	array( class_exists( 'WPCPM_People_Views' ), $hourly_without['site'][2], $hourly_without['thrown'][0] ),
	array( false, 2, 'WPCPM_Test_Killed' ) );

if ( ! class_exists( 'WPCPM_People_Views' ) ) {
	/** The views' batch: each entry's depth, the enrollments made inside each, and the work run. */
	final class WPCPM_People_Views {
		public static $entries = array();
		public static $made    = array();
		public static $depth   = 0;

		public static function batch( callable $work ) {
			self::$entries[] = self::$depth;
			$before          = count( $GLOBALS['enr_inserts'] );
			++self::$depth;

			try {
				return $work();
			} finally {
				--self::$depth;
				self::$made[] = count( $GLOBALS['enr_inserts'] ) - $before;
			}
		}

		public static function account_keys_for( $user_id, $profiles = true ) {
			return array();
		}
	}
}

$hourly_with = array();

foreach ( array( 'site', 'off', 'thrown' ) as $which ) {
	WPCPM_People_Views::$entries = array();
	WPCPM_People_Views::$made    = array();
	WPCPM_People_Views::$depth   = 0;
	$hourly_with[ $which ]       = array( hourly_scenario( $which ), WPCPM_People_Views::$entries, WPCPM_People_Views::$made, WPCPM_People_Views::$depth );
}

ck( 'site mode: the hourly run enters batch() once, both enrollments made inside it, and answers, settles and sends the same',
	array( $hourly_with['site'][1], $hourly_with['site'][2], $hourly_with['site'][0] === $hourly_without['site'] ),
	array( array( 0 ), array( 2 ), true ) );
ck( 'with the setting off it enters batch() once too, which runs the work alone, and answers, asks and sends the same',
	array( $hourly_with['off'][1], $hourly_with['off'][0] === $hourly_without['off'] ),
	array( array( 0 ), true ) );
ck( 'a throw inside the work comes out of the run as it did, and the batch is left',
	array( $hourly_with['thrown'][0], $hourly_with['thrown'][1], $hourly_with['thrown'][3] ),
	array( $hourly_without['thrown'], array( 0 ), 0 ) );

echo "\n=== The hourly run asks the freeze afresh before each registration and each email ===\n";

/*
 * A real request keeps a copy of each option it read: one that read "not frozen" goes on being told so by
 * `WPCPM_People_Freeze::holds()`. The hourly run settles one registration after another, and once the site keeps the
 * record tells one owed person after another, so it asks the freeze's own row (`holds_fresh()`) before each. Each
 * scenario keeps the request's copies (`$GLOBALS['request_copies']`) and has another request write the freeze straight
 * into the table the moment the first email goes, and compares the run's ending with the ending the same freeze gives
 * a run that sees it.
 */

/** The read of the freeze's row, as `holds_fresh()` sends it. */
const FREEZE_READ = "SELECT option_value FROM wp_options WHERE option_name = 'wpcpm_people_freeze'";

/**
 * The statements of a run with the reads of the freeze's row counted apart: how many, and every other statement as
 * sent.
 *
 * @param string[] $statements As sent.
 * @return array{0: int, 1: string[]}
 */
function freeze_reads_apart( array $statements ) {
	$reads  = 0;
	$others = array();

	foreach ( $statements as $sql ) {
		if ( FREEZE_READ === $sql ) {
			++$reads;
			continue;
		}
		$others[] = $sql;
	}

	return array( $reads, $others );
}

/**
 * The statements the locks sent, each read as its kind and the option it names, so two runs compare whatever their
 * tokens and times.
 *
 * @param string[] $statements As sent.
 * @return string[]
 */
function statement_kinds( array $statements ) {
	return array_map(
		static function ( $sql ) {
			preg_match( "/^(INSERT IGNORE|UPDATE|DELETE|SELECT)\b.*?(?:VALUES \(|option_name = )'([^']*)'/", $sql, $m );

			return isset( $m[2] ) ? $m[1] . ' ' . $m[2] : $sql;
		},
		$statements
	);
}

/** The freeze another request writes straight into the table. */
function freeze_behind() {
	$GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] = array( 'since' => 1798412400, 'until' => 1798423200, 'by' => 0, 'moved' => 0 );
}

/**
 * One hourly run over three registrations, oldest first, from a world with nothing else in it.
 *
 * @param bool   $site   Whether the site keeps the record.
 * @param string $what   `waiting`, three waiting registrations; `owed`, three filed already and owed their email.
 * @param string $when   `never`; `behind`, the freeze written into the table the moment the first email goes;
 *                       `before`, written after the request read "not frozen", before the run.
 * @param bool   $copies Whether the request keeps its copies of the options, as a real one does.
 * @param bool   $fail   Whether the read of the freeze's row fails.
 * @return array{ending: string, reads: int, others: string[], first: bool, mail: string[], states: string[]}
 */
function hourly_with_freeze( $site, $what, $when, $copies, $fail = false ) {
	global $T;

	$client = site_world( $site );
	$ids    = array();
	freeze_began( $T - 2 * DAY_IN_SECONDS );

	foreach ( array( 'one', 'two', 'three' ) as $i => $who ) {
		$answers = array( 'email' => $who . '@example.org', 'name' => 'Invented ' . ucfirst( $who ) );
		$ids[]   = 'owed' === $what
			? arrived_at( switched_reg( 'already', $answers, array( 'found_on' => 'record' ) ), $T - HOUR_IN_SECONDS + $i * 60 )
			: queued_at( waiting_reg( $site ? site_answers( $answers ) : $answers ), $T - 3 * HOUR_IN_SECONDS + $i * 60 );
	}

	$GLOBALS['mail']             = array();
	$GLOBALS['sent']             = array();
	$GLOBALS['copies']           = array();
	$GLOBALS['request_copies']   = $copies;
	$GLOBALS['wpdb']->statements = array();
	$GLOBALS['wpdb_fail_read']   = $fail ? WPCPM_People_Freeze::OPT : null;

	// The request read the freeze once already, as every page it drew did.
	$first = WPCPM_People_Freeze::holds();

	if ( 'before' === $when ) {
		freeze_behind();
	}

	$GLOBALS['after_mail'] = 'behind' === $when ? 'freeze_behind' : null;
	$out                   = WPCPM_Student_Registration_Process::run_hourly( $T, $client );

	$GLOBALS['after_mail']     = null;
	$GLOBALS['request_copies'] = false;
	$GLOBALS['wpdb_fail_read'] = null;
	$apart                     = freeze_reads_apart( $GLOBALS['wpdb']->statements );
	$states                    = array();
	$meta                      = array();

	foreach ( $ids as $id ) {
		$states[] = reg_state( $id );
		$meta[]   = reg_meta( $id );
	}

	$opts = $GLOBALS['opts'];
	unset( $opts[ WPCPM_People_Freeze::OPT ] );
	record_freeze( false );

	return array(
		'ending' => json_encode( array( $out, $meta, $GLOBALS['sent'], mail_log(), $GLOBALS['enr_inserts'], $GLOBALS['enr_changes'], $opts ) ),
		'reads'  => $apart[0],
		'others' => statement_kinds( $apart[1] ),
		'first'  => $first,
		'mail'   => mail_log(),
		'states' => $states,
		'out'    => $out,
	);
}

/** Move a registration's queued time, so the run takes the three in the order made. */
function queued_at( $id, $at ) {
	update_post_meta( $id, WPCPM_Student_Registration::META_QUEUED, (int) $at );

	return arrived_at( $id, $at );
}

ck(
	'the reads of the freeze\'s row are counted apart, and that statement alone: another read beside it is kept',
	freeze_reads_apart( array( FREEZE_READ, "SELECT option_value FROM wp_options WHERE option_name = 'wpcpm_people_freezer'", FREEZE_READ ) ),
	array( 2, array( "SELECT option_value FROM wp_options WHERE option_name = 'wpcpm_people_freezer'" ) )
);

foreach ( array( 'the setting off' => false, 'site mode' => true ) as $mode => $site ) {
	$seen   = hourly_with_freeze( $site, 'waiting', 'behind', false );
	$behind = hourly_with_freeze( $site, 'waiting', 'behind', true );
	ck(
		"$mode: the freeze begun behind the request's back as the first registration's email goes: the request had read \"not frozen\", the first is settled and told, the second and third wait, nothing asked or sent for them, and the run ends as a run that sees the freeze ends",
		array( $behind['first'], $behind['states'], $behind['mail'], $behind['ending'] ),
		array( false, array( 'written', 'waiting', 'waiting' ), array( 'student-registration-received to one@example.org' ), $seen['ending'] )
	);
	ck(
		"$mode: counted as a freeze answered for each registration counts it: three tried, one written and settled, two waiting",
		array_intersect_key( $behind['out'], array_flip( array( 'tried', 'written', 'settled', 'waiting', 'failed', 'busy' ) ) ),
		array( 'tried' => 3, 'written' => 1, 'settled' => 1, 'waiting' => 2, 'failed' => 0, 'busy' => false )
	);
	ck( "$mode: and the freeze's row was read twice, before the first registration and before the second", $behind['reads'], 2 );

	$never_copies = hourly_with_freeze( $site, 'waiting', 'never', true );
	$never_plain  = hourly_with_freeze( $site, 'waiting', 'never', false );
	ck(
		"$mode: never frozen, a run keeping its copies settles all three and stores, asks and sends exactly what a run that keeps none does, with one read of the freeze's row a registration",
		array( $never_copies['states'], $never_copies['ending'] === $never_plain['ending'], $never_copies['reads'] ),
		array( array( 'written', 'written', 'written' ), true, 3 )
	);

	$failed = hourly_with_freeze( $site, 'waiting', 'never', true, true );
	$before = hourly_with_freeze( $site, 'waiting', 'before', true );
	ck(
		"$mode: the read of the freeze's row failing: nothing is settled, asked or sent, and the run ends as under a freeze begun before its first registration",
		array( $failed['states'], $failed['mail'], $failed['ending'] ),
		array( array( 'waiting', 'waiting', 'waiting' ), array(), $before['ending'] )
	);
}

// What the locks send in a run never frozen, the freeze's reads apart: the run's lock, then each registration's own, as
// before the run asked the freeze's row (taken on the code before it did, the same in both modes).
foreach ( array( 'the setting off' => false, 'site mode' => true ) as $mode => $site ) {
	ck(
		"never frozen, $mode: the run sends the locks' statements it sent before, and nothing else beside the freeze's reads",
		hourly_with_freeze( $site, 'waiting', 'never', true )['others'],
		array(
			'INSERT IGNORE wpcpm_sreg_lock_run',
			'INSERT IGNORE wpcpm_sreg_lock_ac7b63b91b893cdafdfbbcd32344d4f0',
			'DELETE wpcpm_sreg_lock_ac7b63b91b893cdafdfbbcd32344d4f0',
			'INSERT IGNORE wpcpm_sreg_lock_87b8b66d738ab55202b5586934687314',
			'DELETE wpcpm_sreg_lock_87b8b66d738ab55202b5586934687314',
			'INSERT IGNORE wpcpm_sreg_lock_2255839bc38ead96c1da93c7f0bb1602',
			'DELETE wpcpm_sreg_lock_2255839bc38ead96c1da93c7f0bb1602',
			'DELETE wpcpm_sreg_lock_run',
		)
	);
}

/**
 * An hourly run in site mode over three waiting registrations, with a spam registration past its retention and one
 * owed its email, the request keeping its copies.
 *
 * @param string $when `never`, or `behind`: the freeze written into the table the moment the first email goes.
 * @return array{spam: bool, owed: string, reads: int, states: string[]}
 */
function hourly_tail( $when ) {
	global $T;

	site_world( true );
	freeze_began( $T - 2 * DAY_IN_SECONDS );
	$spam = queued_at( switched_reg( 'spam', array( 'email' => 'old-spam@example.org' ) ), $T - 40 * DAY_IN_SECONDS );
	$owed = arrived_at( switched_reg( 'already', array( 'email' => 'owed-tail@example.org' ), array( 'found_on' => 'record' ) ), $T - HOUR_IN_SECONDS );
	$ids  = array();

	foreach ( array( 'one', 'two', 'three' ) as $i => $who ) {
		$ids[] = queued_at( waiting_reg( site_answers( array( 'email' => $who . '@example.org' ) ) ), $T - 3 * HOUR_IN_SECONDS + $i * 60 );
	}

	$GLOBALS['mail']             = array();
	$GLOBALS['copies']           = array();
	$GLOBALS['request_copies']   = true;
	$GLOBALS['wpdb']->statements = array();
	WPCPM_People_Freeze::holds();
	$GLOBALS['after_mail'] = 'behind' === $when ? 'freeze_behind' : null;
	WPCPM_Student_Registration_Process::run_hourly( $T );
	$GLOBALS['after_mail']     = null;
	$GLOBALS['request_copies'] = false;
	$states                    = array_map( 'reg_state', $ids );
	$out                       = array(
		'spam'   => null !== WPCPM_Student_Registration::registration( $spam ),
		'owed'   => (string) reg_outcome( $owed )['mail'],
		'reads'  => freeze_reads_apart( $GLOBALS['wpdb']->statements )[0],
		'states' => $states,
	);
	record_freeze( false );

	return $out;
}

ck(
	'site mode, never frozen: the run settles the three, tells the one owed and removes the spam past its retention',
	hourly_tail( 'never' ),
	array( 'spam' => false, 'owed' => 'sent', 'reads' => 4, 'states' => array( 'written', 'written', 'written' ) )
);
ck(
	'site mode, the freeze begun behind the request\'s back as the first email goes: the run\'s tail is a frozen run\'s, the spam kept, the one owed not told and the freeze\'s row not read for it',
	hourly_tail( 'behind' ),
	array( 'spam' => true, 'owed' => '', 'reads' => 2, 'states' => array( 'written', 'waiting', 'waiting' ) )
);

$told_seen   = hourly_with_freeze( true, 'owed', 'behind', false );
$told_behind = hourly_with_freeze( true, 'owed', 'behind', true );
ck(
	'site mode, three owed their email: the freeze begun behind the request\'s back as the first is told: the second and third are not, their mail left empty, and the run ends as a run that sees the freeze ends',
	array( $told_behind['first'], $told_behind['mail'], $told_behind['ending'] ),
	array( false, array( 'student-registration-already to one@example.org' ), $told_seen['ending'] )
);
ck( 'and the freeze\'s row was read twice, before the first email and before the second', $told_behind['reads'], 2 );
$told_never = hourly_with_freeze( true, 'owed', 'never', true );
ck(
	'never frozen, the three owed are told, one read of the freeze\'s row an email',
	array( $told_never['mail'], $told_never['reads'], $told_never['ending'] === hourly_with_freeze( true, 'owed', 'never', false )['ending'] ),
	array( array( 'student-registration-already to one@example.org', 'student-registration-already to two@example.org', 'student-registration-already to three@example.org' ), 3, true )
);

$told_failed = hourly_with_freeze( true, 'owed', 'never', true, true );
ck( 'the read of the freeze\'s row failing: nobody owed is told', $told_failed['mail'], array() );

echo "\n=== A registration confirmed by its address ===\n";

/*
 * Once the site keeps the students' record, and while the record is frozen for the move, a sent form is stored as
 * unconfirmed and is nobody's registration until its address follows a signed link: one email with the link goes to
 * the address once the answer has gone, the form answers every sender the same sentence, and the link, read on the
 * form's own page by the server, makes it a registration that waits, which the process then takes as it takes any
 * other. With the setting off and nothing frozen every path is the one before, byte for byte.
 *
 * The guard's count of what is owed is the plugin's own here, its two other readers stood in when not loaded.
 */
if ( ! class_exists( 'WPCPM_Mentor_Provision' ) ) {
	/** The mentor's provision, for the name of the account meta the guard counts. */
	final class WPCPM_Mentor_Provision {
		const USER_ROW_PENDING = 'wpcpm_mentor_row_pending';
	}
}

if ( ! class_exists( 'WPCPM_Student_Graduation' ) ) {
	/** Graduation, owing nothing. */
	final class WPCPM_Student_Graduation {
		public static function owing() {
			return array();
		}
	}
}

require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-guard.php';

/** A constant that may not be built yet: its value, or `missing`. */
function confirm_const( $name ) {
	return defined( $name ) ? constant( $name ) : 'missing';
}

// One text for everybody (1.123.160): it says when no second email comes, so it never says that one was sent, and never
// whether this address has registered before.
$check_said     = 'Check your email. A link to confirm your registration goes to the address you gave, and it works for three days.';
$check_html     = '<div class="wpcpm-application is-sent"><div class="wpcpm-application__done"><h3>' . esc_html( $check_said ) . '</h3><p>Did you register in the last three days, and not use the link yet? Then no second email comes: the link in the first one still works.</p><p>No email? Look in your spam folder. If nothing is there, write to <a href="mailto:education@wordpressfoundation.org">education@wordpressfoundation.org</a>.</p></div></div>';
$confirmed_said = 'Your address is confirmed. Your registration is sent, and you will hear from us by email.';
// The registration is in the program's hands then, so the message also leads to the steps for joining Slack. The message
// before it (`$check_html`) does not: there the one next step is the email.
$confirmed_html = '<div class="wpcpm-application is-sent"><div class="wpcpm-application__done"><h3>' . esc_html( $confirmed_said ) . '</h3><p>To ask questions and meet the community, see <a href="https://example.test/faq/#join-slack">how to join us on Slack</a>. You need a free WordPress.org account first.</p><p>If you have a question about your registration, write to <a href="mailto:education@wordpressfoundation.org">education@wordpressfoundation.org</a>.</p></div></div>';
$ended_said     = 'This link does not work any more. Register again and use the new link within three days.';
$busy_said      = 'This link could not be used at this moment. Open it again in a minute.';

/** The confirmation emails sent, as the mail layer was handed them. */
function confirm_mails() {
	return array_values(
		array_filter(
			$GLOBALS['mail'],
			static function ( $mail ) {
				return 'student-registration-confirm' === $mail['context'];
			}
		)
	);
}

/** The link of the last confirmation email, read out of its body; '' for none. */
function confirm_link_sent() {
	$mails = confirm_mails();
	$last  = $mails ? $mails[ count( $mails ) - 1 ] : array();

	return isset( $last['body'] ) && 1 === preg_match( '#https?://\S*wpcpm_sreg_token=[^\s&]+#', (string) $last['body'], $found ) ? $found[0] : '';
}

/** A link's query, as the page it opens reads it. */
function link_query( $url ) {
	$query = array();

	parse_str( (string) parse_url( (string) $url, PHP_URL_QUERY ), $query );

	return $query;
}

/** The token of the last confirmation email, or ''. */
function confirm_token_sent() {
	$query = link_query( confirm_link_sent() );

	return isset( $query['wpcpm_sreg_token'] ) ? (string) $query['wpcpm_sreg_token'] : '';
}

/** What `confirm()` answers: true, the error's code and sentence, or `missing` before it is built. */
function confirmed( $id, $token, $now = 0 ) {
	$answer = call_if_built( 'WPCPM_Student_Registration', 'confirm', $id, $token, $now );

	return is_wp_error( $answer ) ? array( $answer->get_error_code(), $answer->get_error_message() ) : $answer;
}

/**
 * A site where the form is drawn and an address is confirmed: the setting on (`site`), or the record frozen with the
 * setting off (`frozen`), or neither (`off`); the record's stand-ins emptied, as `site_world()` empties them, and in
 * site mode every request to Airtable refused and kept.
 */
function confirm_world( $how = 'site' ) {
	form_world();

	$GLOBALS['settings']['people_on_site'] = 'site' === $how;
	$GLOBALS['enr']                        = array();
	$GLOBALS['enr_inserts']                = array();
	$GLOBALS['enr_changes']                = array();
	$GLOBALS['enr_made']                   = array();
	$GLOBALS['enr_removes']                = array();
	$GLOBALS['enr_refuse']                 = '';
	$GLOBALS['enr_remove_refuse']          = false;
	$GLOBALS['enr_killed']                 = false;
	$GLOBALS['mint_throws']                = false;
	$GLOBALS['minted']                     = 0;
	$GLOBALS['enr_during_insert']          = null;
	$GLOBALS['enr_during_out']             = array();
	$GLOBALS['mail_dies']                  = false;
	$GLOBALS['switch_steps']               = array();
	$GLOBALS['live_tracks']                = array(
		'Developer Track' => array( 'key' => 'track-a', 'label' => 'Developer Track' ),
	);

	unset( $GLOBALS['watch_reg'] );
	record_freeze( 'frozen' === $how );

	if ( 'site' === $how ) {
		$GLOBALS['airtable']          = array();
		$GLOBALS['transport_refuses'] = true;
	}
}

/** The answers a student posts, their address and name as given. */
function confirm_posted( $email = 'pad@example.org', $name = 'Pădure Înaltă' ) {
	return form_posted(
		array(
			'email' => $email,
			'name'  => $name,
		)
	);
}

/** The newest registration, or null. */
function newest_reg() {
	$regs = form_regs();

	return $regs ? $regs[ count( $regs ) - 1 ] : null;
}

/** A freeze of the move that began an hour before now, as `people_freeze on` leaves its option. */
function freeze_an_hour_ago() {
	freeze_new_request();
	update_option( WPCPM_People_Freeze::OPT, array( 'since' => time() - HOUR_IN_SECONDS, 'until' => time() + DAY_IN_SECONDS, 'by' => 0, 'moved' => 0 ), false );
}

echo "\n--- The names, and when an address is confirmed ---\n";

ck( 'the confirmation\'s names: the state, the meta of the link, the 72 hours, the seven days kept after, the email\'s id',
	array( confirm_const( 'WPCPM_Student_Registration::STATE_UNCONFIRMED' ), confirm_const( 'WPCPM_Student_Registration::META_CONFIRM' ), confirm_const( 'WPCPM_Student_Registration::CONFIRM_HOURS' ), confirm_const( 'WPCPM_Student_Registration::UNCONFIRMED_KEEP_DAYS' ), confirm_const( 'WPCPM_Student_Registration_Process::MAIL_CONFIRM' ) ),
	array( 'unconfirmed', '_wpcpm_sreg_confirm', 72, 7, 'student-registration-confirm' ) );

$confirms = array();

foreach ( array( 'the setting off, nothing frozen' => array( 'off', false ), 'the setting on' => array( 'site', false ), 'frozen, the setting off' => array( 'frozen', false ), 'the setting on, frozen' => array( 'site', true ) ) as $what => $pair ) {
	confirm_world( $pair[0] );

	if ( $pair[1] ) {
		record_freeze();
	}

	$confirms[ $what ] = call_if_built( 'WPCPM_Student_Registration_Process', 'confirms' );
}

ck( 'confirms(): once the site keeps the record, or while the record is frozen, and never else',
	$confirms,
	array( 'the setting off, nothing frozen' => false, 'the setting on' => true, 'frozen, the setting off' => true, 'the setting on, frozen' => true ) );

echo "\n--- Off and not frozen: the form as it was, byte for byte ---\n";

/**
 * A submit with the setting off and nothing frozen, for a new address, a spam one, one past the day's 200 and one on a
 * server that cannot let the answer go first, with the hourly run after it: where each landed, the state at the answer
 * and after it, the registration's meta (but its times), every email, request, post write and enrollment, the page
 * drawn after the redirect, and every query of the registrations.
 */
function confirm_off_recording() {
	global $T;

	$out = array();

	foreach ( array( 'new', 'spam', 'held', 'no early finish' ) as $case ) {
		confirm_world( 'off' );

		if ( 'held' === $case ) {
			for ( $i = 0; $i < WPCPM_Student_Registration_Form::HOLD_PER_DAY; $i++ ) {
				WPCPM_Ceiling::claim( WPCPM_Student_Registration_Form::SITE_HOLD_KEY, WPCPM_Student_Registration_Form::HOLD_PER_DAY, DAY_IN_SECONDS );
			}
		}

		// A server that lets the answer go first, as the suite's own stand-in does but asking nothing, or one that cannot.
		WPCPM_Student_Registration_Form::for_tests(
			'no early finish' === $case ? false : static function () {
				return true;
			}
		);

		// The product's queries alone are kept: the suite's own helpers ask for the registrations too.
		$GLOBALS['posts_asked'] = array();
		$landed                 = form_submit( form_posted(), array( 'honeypot' => 'spam' === $case ? 'https://spam.example.test' : '' ) );
		$asked                  = $GLOBALS['posts_asked'];

		unset( $GLOBALS['posts_asked'] );
		$at_answer = form_only_state();

		$GLOBALS['posts_asked'] = array();
		$answered               = form_answered();
		$run                    = 'no early finish' === $case ? WPCPM_Student_Registration_Process::run_hourly( $T ) : null;
		$page                   = form_redraw( $landed );
		$asked                  = array_merge( $asked, $GLOBALS['posts_asked'] );

		unset( $GLOBALS['posts_asked'] );
		$reg = form_only();
		$meta      = $reg && isset( $GLOBALS['pmeta'][ $reg->ID ] ) ? $GLOBALS['pmeta'][ $reg->ID ] : array();

		unset( $meta[ WPCPM_Student_Registration::META_QUEUED ], $meta[ WPCPM_Student_Registration::META_SETTLED ] );

		if ( isset( $meta[ WPCPM_Student_Registration::META_CONSENT ][0]['at'] ) ) {
			unset( $meta[ WPCPM_Student_Registration::META_CONSENT ][0]['at'] );
		}

		$out[ $case ] = array(
			'landed'    => $landed,
			'at answer' => $at_answer,
			'answered'  => $answered,
			'run'       => $run,
			'state'     => form_only_state(),
			'meta'      => $meta,
			'mail'      => $GLOBALS['mail'],
			'requests'  => array_map(
				static function ( $request ) {
					return array( $request['url'], isset( $request['args']['method'] ) ? $request['args']['method'] : 'GET', isset( $request['args']['body'] ) ? $request['args']['body'] : '' );
				},
				$GLOBALS['sent']
			),
			'posts'     => $GLOBALS['updated_posts'],
			'inserts'   => $GLOBALS['enr_inserts'],
			'page'      => $page,
			'asked'     => $asked,
		);
	}

	return $out;
}

$off_recording = confirm_off_recording();
// The digest was taken again when the received email came to say "an Administrator" where it said "a program
// manager", and again when the page came to say whom to write to and that the form is sent (`is-sent`): those words
// are the only difference.

ck( 'off: the four submits land as before: a new one written, the spam one spam, the 201st held, and the one on a server with no early finish written by the hourly run',
	array_map(
		static function ( $one ) {
			return array( $one['landed']['outcome'], $one['state'], count( $one['mail'] ), count( $one['requests'] ) );
		},
		$off_recording
	),
	array(
		'new'             => array( 'sent', array( 'written', array() ), 1, 4 ),
		'spam'            => array( 'sent', array( 'spam', array( 'honeypot' ) ), 0, 0 ),
		'held'            => array( 'sent', array( 'waiting', array( 'held' ) ), 0, 0 ),
		'no early finish' => array( 'sent', array( 'written', array() ), 1, 4 ),
	) );
ck( 'and, landing for landing, write for write, email for email, request for request and query for query, it is the recording taken on the code before an address was confirmed',
	md5( serialize( $off_recording ) ),
	'1c415a04344883cb70b76f7191d2022c' );

$off_written = serialize( array_column( $off_recording, 'meta' ) ) . serialize( array_column( $off_recording, 'asked' ) ) . serialize( array_column( $off_recording, 'mail' ) );

ck( 'off: nothing of the confirmation is written or asked: no registration unconfirmed, no link kept, no confirmation email, no query of the unconfirmed',
	array( false !== strpos( $off_written, 'unconfirmed' ), false !== strpos( $off_written, '_wpcpm_sreg_confirm' ), false !== strpos( $off_written, 'student-registration-confirm' ), false !== strpos( $off_written, 'confirm_mail' ) ),
	array( false, false, false, false ) );

confirm_world( 'off' );
$GLOBALS['hooks'] = array();
WPCPM_Student_Registration_Form::init();
$_GET               = array( 'p' => '42' );
$GLOBALS['on_page'] = 42;
$plain_redirects    = array();

foreach ( isset( $GLOBALS['hooks']['template_redirect'] ) ? $GLOBALS['hooks']['template_redirect'] : array() as $callback ) {
	$plain_redirects[] = run(
		static function () use ( $callback ) {
			call_user_func( $callback );
		}
	);
}

unset( $GLOBALS['on_page'] );
$_GET = array();

ck( 'off: the form\'s page opened with no link in its address writes nothing, draws nothing and sends nobody anywhere',
	array( array_column( $plain_redirects, 'stop' ), array_column( $plain_redirects, 'html' ), form_regs(), $GLOBALS['mail'] ),
	array( array_fill( 0, count( $plain_redirects ), '' ), array_fill( 0, count( $plain_redirects ), '' ), array(), array() ) );

echo "\n--- Site mode: a sent form is held as unconfirmed, and the address is sent a link ---\n";

confirm_world( 'site' );
$landed    = form_submit( confirm_posted() );
$at_answer = array( form_only_state(), $GLOBALS['mail'], $GLOBALS['enr_inserts'], $GLOBALS['sent'], $GLOBALS['enr_made'] );
$answered  = form_answered();
$id        = form_only() ? form_only()->ID : 0;

ck( 'site mode: at the answer the registration is stored unconfirmed, and nothing is sent, asked or made: no process, no Administrator\'s notice',
	$at_answer,
	array( array( 'unconfirmed', array() ), array(), array(), array(), array() ) );
ck( '   and the form answers with the sentence alone, nothing stashed, no form drawn',
	array( $landed['stash'], false === strpos( $landed['url'], WPCPM_Student_Registration_Form::QUERY_STASH . '=' ), form_redraw( $landed ) ),
	array( array( 'outcome' => $landed['outcome'] ), true, $check_html ) );
ck( '   once the answer has gone: one confirmation email to the address, the registration still unconfirmed, nothing made, asked or noticed',
	array( $answered, form_only_state(), mail_log(), $GLOBALS['enr_inserts'], $GLOBALS['sent'], $GLOBALS['enr_made'], $GLOBALS['finished'][0]['mail'] ?? null ),
	array( 1, array( 'unconfirmed', array() ), array( 'student-registration-confirm to pad@example.org' ), array(), array(), array(), 0 ) );

$mails  = confirm_mails();
$link   = confirm_link_sent();
$token  = confirm_token_sent();
$query  = link_query( $link );
$stored = get_post_meta( $id, '_wpcpm_sreg_confirm', true );
$stored = is_array( $stored ) ? $stored : array();

ck( 'the link opens the form\'s own page, with the registration\'s ID and a token of 64 hexadecimal characters, and nothing else',
	array( strtok( $link, '?' ), array_keys( $query ), (int) ( $query['wpcpm_sreg'] ?? 0 ), 1 === preg_match( '/^[0-9a-f]{64}$/', $token ) ),
	array( 'https://example.test/student-registration/', array( 'wpcpm_sreg', 'wpcpm_sreg_token' ), $id, true ) );
ck( 'the email: the plan\'s subject, and its body in the plan\'s words, the site\'s name, the link and when it ends, in UTC',
	array(
		$mails[0]['subject'] ?? null,
		isset( $mails[0]['body'] ) ? str_replace( array( $link, WPCPM_People_Move_Card::utc( $stored['expires'] ?? 0 ) ), array( '{confirm_link}', '{expires}' ), (string) $mails[0]['body'] ) : null,
	),
	array(
		'Confirm your address - WordPress Credits Program',
		implode(
			"\n\n",
			array(
				'Hi,',
				'Someone, probably you, registered for the WordPress Credits Program on WordPress Credits with this address. Confirm it here to send your registration:',
				'{confirm_link}',
				'The link works until {expires}. If this was not you, you can ignore this email: nothing is kept after that.',
			)
		),
	) );
ck( 'the registration keeps the token\'s sha256 alone, with when the link was sent and when it ends, 72 hours later',
	array( array_keys( $stored ), $stored['hash'] ?? null, ( $stored['expires'] ?? 0 ) - ( $stored['sent'] ?? 0 ), abs( ( $stored['sent'] ?? 0 ) - time() ) < 5 ),
	array( array( 'hash', 'sent', 'expires' ), '' !== $token ? hash( 'sha256', $token ) : 'no token', 72 * HOUR_IN_SECONDS, true ) );
ck( 'and the token itself is in no post meta, no option and no transient',
	array( '' !== $token, '' !== $token && false !== strpos( serialize( $GLOBALS['pmeta'] ), $token ), '' !== $token && false !== strpos( serialize( $GLOBALS['opts'] ), $token ), '' !== $token && false !== strpos( serialize( $GLOBALS['transients'] ), $token ) ),
	array( true, false, false, false ) );

$store_src = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-registration.php' );

ck( 'confirm() and the link\'s page compare the token\'s sha256 with the one stored by hash_equals(), in the one reader both call, before the lock, while waiting for it and under it; a used link\'s token the same way (read off the source)',
	array( false !== strpos( form_method_body( $store_src, 'link_matches' ), 'hash_equals(' ), false !== strpos( form_method_body( $store_src, 'link_matches' ), "hash( 'sha256'" ), substr_count( form_method_body( $store_src, 'confirm' ), 'self::link_matches(' ), substr_count( form_method_body( $store_src, 'link_registration' ), 'self::link_matches(' ), false !== strpos( form_method_body( $store_src, 'confirm_token' ), 'random_bytes( 32 )' ), false !== strpos( form_method_body( $store_src, 'used_matches' ), 'hash_equals(' ), false !== strpos( form_method_body( $store_src, 'used_matches' ), "hash( 'sha256'" ) ),
	array( true, true, 3, 1, true, true, true ) );
ck( 'the press drops its copy of the registration each time it waits for the lock, and again under it: forget_cached() twice in confirm() (read off the source)',
	substr_count( form_method_body( $store_src, 'confirm' ), 'self::forget_cached( $post_id );' ),
	2 );

// Every sender is answered the same, whatever the address holds.
$kinds = array(
	'a new address'                         => static function () {},
	'an address with an account'            => static function () {
		an_account( 84, 'Pad Account', 'Pad@Example.org', array( 'wpcpm_student' ) );
	},
	'an address registered already'         => static function () {
		global $consent;

		$first = WPCPM_Student_Registration::store( stored_answers( array( 'email' => 'pad@example.org' ) ), 'waiting', array(), $consent );

		WPCPM_Student_Registration::set_state( $first, 'written', array( 'enrollment' => 'enrSITEOLD0000001' ) );

		$GLOBALS['enr']['enrSITEOLD0000001'] = array( 'key' => 'enrSITEOLD0000001', 'user_id' => 0, 'email' => 'pad@example.org', 'state' => 'registered', 'post_id' => 79501 );
	},
	'an address holding a current enrollment' => static function () {
		$GLOBALS['enr']['recCURRENT000001'] = array( 'key' => 'recCURRENT000001', 'user_id' => 0, 'email' => 'pad@example.org', 'state' => 'enrolled', 'post_id' => 79502 );
	},
	'an address whose link still works'     => static function () {
		form_submit( confirm_posted() );
		form_answered();
		$GLOBALS['mail'] = array();
	},
	'a sender caught as spam'               => static function () {
		$GLOBALS['honeypot_post'] = 'https://spam.example.test';
	},
);
$answers = array();
$after   = array();

foreach ( $kinds as $kind => $setup ) {
	confirm_world( 'site' );
	unset( $GLOBALS['honeypot_post'] );
	$setup();

	$landed            = form_submit( confirm_posted(), array( 'honeypot' => isset( $GLOBALS['honeypot_post'] ) ? $GLOBALS['honeypot_post'] : '' ) );
	$answers[ $kind ]  = array( $landed['url'], $landed['stash'], form_redraw( $landed ) );
	$after[ $kind ]    = array( WPCPM_Student_Registration::state_of( newest_reg() ), form_answered(), $GLOBALS['enr_inserts'], $GLOBALS['enr_made'] );
}

unset( $GLOBALS['honeypot_post'] );

ck( 'site mode: every sender is answered the same, whatever the address holds: the same address, nothing stashed, the same page, byte for byte',
	array_map(
		static function ( $answer ) use ( $answers, $check_html ) {
			return $answer === $answers['a new address'] && $check_html === $answer[2];
		},
		$answers
	),
	array_fill_keys( array_keys( $kinds ), true ) );
ck( '   and none is made into anything when it is sent: each is unconfirmed (the spam one spam), no enrollment, no notice',
	$after,
	array(
		'a new address'                           => array( 'unconfirmed', 1, array(), array() ),
		'an address with an account'              => array( 'unconfirmed', 1, array(), array() ),
		'an address registered already'           => array( 'unconfirmed', 1, array(), array() ),
		'an address holding a current enrollment' => array( 'unconfirmed', 1, array(), array() ),
		'an address whose link still works'       => array( 'unconfirmed', 1, array(), array() ),
		'a sender caught as spam'                 => array( 'spam', 0, array(), array() ),
	) );

// Frozen, the setting off: the same.
confirm_world( 'frozen' );
$landed = form_submit( confirm_posted() );

ck( 'frozen with the setting off: the same answer, stored unconfirmed, the link sent once the answer has gone, nothing asked of Airtable',
	array( form_redraw( $landed ), form_only_state(), form_answered(), mail_log(), $GLOBALS['sent'] ),
	array( $check_html, array( 'unconfirmed', array() ), 1, array( 'student-registration-confirm to pad@example.org' ), array() ) );

// Two presses of one token: the second is answered as the first was.
confirm_world( 'site' );
$press_token = form_token();
$first_press = form_submit( confirm_posted(), array( 'token' => $press_token ) );
$second      = form_submit( confirm_posted(), array( 'token' => $press_token ) );

ck( 'a second press of the same form is answered as the first was, and stores nothing more',
	array( form_redraw( $second ) === form_redraw( $first_press ), $second['url'] === $first_press['url'], count( form_regs() ) ),
	array( true, true, 1 ) );

echo "\n--- The link confirms the address ---\n";

confirm_world( 'site' );
form_submit( confirm_posted() );
form_answered();
$id     = form_only() ? form_only()->ID : 0;
$token  = confirm_token_sent();
$stored = get_post_meta( $id, '_wpcpm_sreg_confirm', true );
$stored = is_array( $stored ) ? $stored : array();
$GLOBALS['mail'] = array();

$answer = confirmed( $id, $token );
$after  = get_post_meta( $id, '_wpcpm_sreg_confirm', true );

ck( 'confirm() with the right token within the 72 hours: true, and the process takes it as any other: one enrollment from a registration, the registration written, the received email once, the Administrator\'s notice once',
	array( $answer, count( $GLOBALS['enr_inserts'] ), $GLOBALS['enr_inserts'][0]['source'] ?? null, reg_state( $id ), reg_outcome( $id )['enrollment'] ?? null, mail_log(), array_column( $GLOBALS['enr_made'], 3 ) ),
	array( true, 1, 'registration', 'written', 'enrSITE0000000001', array( 'student-registration-received to pad@example.org' ), array( 'registration' ) ) );
ck( '   its link used: its hash kept as used, when it was sent and when it ends kept; queued afresh, its post dated when it was confirmed',
	array( is_array( $after ) ? array_keys( $after ) : $after, is_array( $after ) && hash( 'sha256', $token ) === ( $after['used'] ?? '' ), abs( (int) get_post_meta( $id, WPCPM_Student_Registration::META_QUEUED, true ) - time() ) < 5, abs( (int) strtotime( get_post( $id )->post_date_gmt . ' UTC' ) - time() ) < 5 ),
	array( array( 'sent', 'expires', 'used' ), true, true, true ) );

ck( '   and the enrollment is told the address is confirmed', array( end( $GLOBALS['enr_confirmed'] ), WPCPM_Student_Registration::address_confirmed( $id ) ), array( true, true ) );

$GLOBALS['wpdb']->statements = array();
$meta_now                    = reg_meta( $id );
$used_again                  = confirmed( $id, $token );

ck( 'the same link again: answered as the first time, true, with nothing written and nothing more made or sent',
	array( $used_again, written_statements(), reg_meta( $id ) === $meta_now, count( $GLOBALS['enr_inserts'] ), count( $GLOBALS['mail'] ), reg_state( $id ) ),
	array( true, array(), true, 1, 1, 'written' ) );
ck( '   and once the link\'s end has passed, refused as any link that does not work',
	confirmed( $id, $token, (int) ( $after['expires'] ?? 0 ) + 1 ),
	array( 'wpcpm_sreg_confirm', $ended_said ) );

confirm_world( 'site' );
form_submit( confirm_posted() );
form_answered();
$id     = form_only() ? form_only()->ID : 0;
$token  = confirm_token_sent();
$stored = get_post_meta( $id, '_wpcpm_sreg_confirm', true );
$stored = is_array( $stored ) ? $stored : array( 'expires' => 0 );
$before = reg_meta( $id );

ck( 'a wrong token, a token in capitals, an empty one, and the right one a second past the 72 hours: each refused with the sentence, the registration unconfirmed and unchanged',
	array( confirmed( $id, str_repeat( 'a', 64 ) ), confirmed( $id, strtoupper( $token ) ), confirmed( $id, '' ), confirmed( $id, $token, (int) $stored['expires'] + 1 ), reg_state( $id ), reg_meta( $id ) === $before, $GLOBALS['enr_inserts'] ),
	array( array( 'wpcpm_sreg_confirm', $ended_said ), array( 'wpcpm_sreg_confirm', $ended_said ), array( 'wpcpm_sreg_confirm', $ended_said ), array( 'wpcpm_sreg_confirm', $ended_said ), 'unconfirmed', true, array() ) );
ck( '   and at the 72nd hour itself the link still works', confirmed( $id, $token, (int) $stored['expires'] ), true );

confirm_world( 'site' );
$waiting = waiting_reg( site_answers() );

ck( 'a post that is no registration, and a registration that waits, are refused the same way',
	array( confirmed( reg_plain_post(), str_repeat( 'a', 64 ) ), confirmed( 999999, str_repeat( 'a', 64 ) ), confirmed( $waiting, str_repeat( 'a', 64 ) ), reg_state( $waiting ) ),
	array( array( 'wpcpm_sreg_confirm', $ended_said ), array( 'wpcpm_sreg_confirm', $ended_said ), array( 'wpcpm_sreg_confirm', $ended_said ), 'waiting' ) );

echo "\n--- The link opens a page that shows the answers, and only a press confirms ---\n";

$ended_line = '<p class="wpcpm-application__message is-error" role="status">' . esc_html( $ended_said ) . '</p>';

/** The statements the last steps sent to the database that were no read. */
function written_statements() {
	return array_values(
		array_filter(
			$GLOBALS['wpdb']->statements,
			static function ( $sql ) {
				return 0 !== stripos( ltrim( (string) $sql ), 'SELECT' );
			}
		)
	);
}

/**
 * Open a link as a browser or a mail scanner does, with a GET: the form's hooks on `template_redirect` run, on the
 * form's own page unless another is named (0 for a page that is not the form's), and where none answers with a
 * redirect the page is drawn with the link's query. Answers where a redirect sent it (`url`, '' for none) and the
 * outcome it carried, the page as the visitor reads it (`html`: the one drawn, or the one the redirect leads to), what
 * the opening wrote (the database's statements, and whether any post or post meta changed), and how often the no-cache
 * headers were sent before the page was drawn.
 */
function form_link_page( $url, $page = 42 ) {
	$GLOBALS['hooks'] = array();
	WPCPM_Student_Registration_Form::init();

	$_GET                        = link_query( $url );
	$_REQUEST                    = $_GET;
	$GLOBALS['wpdb']->statements = array();
	$GLOBALS['nocache']          = 0;
	$before                      = serialize( array( $GLOBALS['posts'], $GLOBALS['pmeta'] ) );
	$stop                        = '';

	if ( $page ) {
		$GLOBALS['on_page'] = $page;
	}

	foreach ( isset( $GLOBALS['hooks']['template_redirect'] ) ? $GLOBALS['hooks']['template_redirect'] : array() as $callback ) {
		$ran = run(
			static function () use ( $callback ) {
				call_user_func( $callback );
			}
		);

		if ( '' !== $ran['stop'] ) {
			$stop = $ran['stop'];
			break;
		}
	}

	$nocache = $GLOBALS['nocache'];
	$html    = '' === $stop ? WPCPM_Student_Registration_Form::render() : '';
	$writes  = array( written_statements(), serialize( array( $GLOBALS['posts'], $GLOBALS['pmeta'] ) ) !== $before );

	unset( $GLOBALS['on_page'] );
	$_GET     = array();
	$_REQUEST = array();

	$landed = form_landed( str_replace( 'redirect: ', '', $stop ) );

	return array(
		'url'     => '' === $stop ? '' : $landed['url'],
		'outcome' => '' === $stop ? '' : $landed['outcome'],
		'html'    => '' === $stop ? $html : form_redraw( $landed ),
		'writes'  => $writes,
		'nocache' => $nocache,
	);
}

/** The hidden fields of a page's form, by name, as a browser posts them. */
function page_fields( $html ) {
	$fields = array();

	preg_match_all( '#<input type="hidden" name="([^"]*)" value="([^"]*)" />#', (string) $html, $found, PREG_SET_ORDER );

	foreach ( $found as $one ) {
		$fields[ html_entity_decode( $one[1], ENT_QUOTES ) ] = html_entity_decode( $one[2], ENT_QUOTES );
	}

	return $fields;
}

/**
 * Press the link page's button: post its fields to admin-post.php as a browser does, which runs the handlers hooked to
 * the posted action for a visitor who is signed out. Answers where it landed (`form_landed()`), with the statements
 * the press wrote and how often it sent the no-cache headers; the outcome `missing` when no handler is hooked.
 */
function form_press_link( array $fields ) {
	$GLOBALS['hooks'] = array();
	WPCPM_Student_Registration_Form::init();

	$_POST                       = wp_slash( $fields );
	$_REQUEST                    = $_POST;
	$_GET                        = array();
	$GLOBALS['wpdb']->statements = array();
	$GLOBALS['nocache']          = 0;
	$action                      = isset( $fields['action'] ) && is_string( $fields['action'] ) ? $fields['action'] : '';
	$callbacks                   = '' !== $action && isset( $GLOBALS['hooks'][ 'admin_post_nopriv_' . $action ] ) ? $GLOBALS['hooks'][ 'admin_post_nopriv_' . $action ] : array();
	$stop                        = '';

	foreach ( $callbacks as $callback ) {
		$ran = run(
			static function () use ( $callback ) {
				call_user_func( $callback );
			}
		);

		if ( '' !== $ran['stop'] ) {
			$stop = $ran['stop'];
			break;
		}
	}

	$_POST    = array();
	$_REQUEST = array();

	$landed            = array() === $callbacks ? array( 'outcome' => 'missing', 'stash' => array(), 'url' => '' ) : form_landed( str_replace( 'redirect: ', '', $stop ) );
	$landed['writes']  = written_statements();
	$landed['nocache'] = $GLOBALS['nocache'];

	return $landed;
}

/** What the press of a page posts for a link and a token, as its form holds them. */
function link_press_fields( $link_id, $shown_id, $token ) {
	return array(
		'action'           => 'wpcpm_student_register_confirm',
		'wpcpm_sreg'       => (string) $link_id,
		'wpcpm_sreg_shown' => (string) $shown_id,
		'wpcpm_sreg_token' => $token,
	);
}

/** The answers of `confirm_posted()` as the link's page shows them, label by label, escaped as the page prints them. */
function link_answers( $name = 'Pădure Înaltă' ) {
	return array(
		'Full Name'                  => $name,
		'Email'                      => 'pad@example.org',
		'Educational Institution'    => 'Example University',
		'Department / Area of Study' => 'Technology &amp; Engineering',
		'Tutor Name: the professor or main contact person at your educational institution' => 'Tutor Example',
		'Your tutor&#039;s email address' => 'tutor@example.test',
		'Preferred Start Date'       => '2026-12-01',
		'Estimated End Date'         => '2027-03-31',
		'Total Expected Hours (Approximate)' => '150.6',
		'Languages You Speak'        => 'English, Polish',
		'Preferred Language'         => 'English',
		'Do you have any accessibility needs we should be aware of?' => 'Large text.',
		'Compliance declaration'     => 'Agreed',
	);
}

/** The link's page, word for word: the answers shown, the one line, and the one button in a form that posts the link. */
function link_page_html( array $answers, $link_id, $shown_id, $token ) {
	$rows = '';

	foreach ( $answers as $label => $text ) {
		$rows .= '<tr><th scope="row">' . $label . '</th><td>' . $text . '</td></tr>';
	}

	return '<div class="wpcpm-application"><table class="wpcpm-application__answers"><tbody>' . $rows . '</tbody></table>'
		. '<p>If something here is wrong, send the form again with the right answers, then open this link again.</p>'
		. '<form class="wpcpm-application__form" method="post" action="https://example.test/wp-admin/admin-post.php">'
		. '<input type="hidden" name="action" value="wpcpm_student_register_confirm" />'
		. '<input type="hidden" name="wpcpm_sreg" value="' . (int) $link_id . '" />'
		. '<input type="hidden" name="wpcpm_sreg_shown" value="' . (int) $shown_id . '" />'
		. '<input type="hidden" name="wpcpm_sreg_token" value="' . $token . '" />'
		. '<p class="wpcpm-application__send"><button type="submit" class="wpcpm-button">Confirm my registration</button></p>'
		. '</form></div>';
}

confirm_world( 'site' );
form_submit( confirm_posted() );
form_answered();
$id              = form_only() ? form_only()->ID : 0;
$link            = confirm_link_sent();
$token           = confirm_token_sent();
$sent_at         = $id ? (int) strtotime( get_post( $id )->post_date_gmt . ' UTC' ) : 0;
$GLOBALS['mail'] = array();
$scan            = form_link_page( $link );
$again           = form_link_page( $link );

ck( 'the link opened with a GET, twice, as a mail scanner opens every link in an email: nothing confirmed, nothing written, no lock taken, nothing made or sent, and no redirect',
	array( reg_state( $id ), $scan['url'], $again['url'], $scan['writes'], $again['writes'], $GLOBALS['enr_inserts'], $GLOBALS['mail'] ),
	array( 'unconfirmed', '', '', array( array(), false ), array( array(), false ), array(), array() ) );
ck( '   the page shows the answers under the form\'s own labels, then the one line and the one button, every word byte for byte, the same the second time',
	array( $scan['html'], $again['html'] === $scan['html'] ),
	array( link_page_html( link_answers(), $id, $id, $token ), true ) );
ck( '   it holds no script, the form\'s own not even asked for, and the token travels in the form it posts, as the link carried it',
	array( false !== strpos( $scan['html'], '<script' ), in_array( 'wpcpm-forms', $GLOBALS['enqueued'], true ), page_fields( $scan['html'] )['wpcpm_sreg_token'] ?? null ),
	array( false, false, $token ) );

$press = form_press_link( page_fields( $scan['html'] ) );

ck( 'the press confirms: the registration made as any other, the received email once, and the page lands on the sentence with no token in its address',
	array( $press['outcome'], reg_state( $id ), count( $GLOBALS['enr_inserts'] ), mail_log(), false !== strpos( $press['url'], 'wpcpm_sreg_token' ), form_redraw( $press ) ),
	array( 'confirmed', 'written', 1, array( 'student-registration-received to pad@example.org' ), false, $confirmed_html ) );
ck( '   the time the form was sent is kept beside the post, which is dated when it was confirmed',
	array( (int) get_post_meta( $id, '_wpcpm_sreg_sent_on', true ) === $sent_at, $sent_at > 0 ),
	array( true, true ) );

$twice = form_press_link( page_fields( $scan['html'] ) );
$late  = form_link_page( $link );

ck( 'the same press again, and the link opened again: each lands on the sentence that the address is confirmed, as the first press did, nothing written and nothing more made or sent',
	array( $twice['outcome'], $twice['writes'], $late['outcome'], $late['writes'], $late['html'], count( $GLOBALS['enr_inserts'] ), count( $GLOBALS['mail'] ) ),
	array( 'confirmed', array(), 'confirmed', array( array(), false ), $confirmed_html, 1, 1 ) );
ck( '   a reload of the page the press landed on says its sentence again and uses nothing', array( form_redraw( $press ), count( $GLOBALS['enr_inserts'] ) ), array( $confirmed_html, 1 ) );

$forged = form_link_page( WPCPM_Student_Registration_Form::page_url() . '?wpcpm_sreg=' . $id . '&wpcpm_sreg_token=' . str_repeat( 'b', 64 ) );
$other  = form_link_page( WPCPM_Student_Registration_Form::page_url() . '?wpcpm_sreg=' . reg_plain_post() . '&wpcpm_sreg_token=' . str_repeat( 'b', 64 ) );

ck( 'a token never sent, and an ID that is no registration, land on the sentence that the link does not work any more, the form drawn under it',
	array( $forged['outcome'], $other['outcome'], 0 === strpos( $forged['html'], '<div class="wpcpm-application">' . $ended_line ), false !== strpos( $forged['html'], '<form' ), 0 === strpos( $other['html'], '<div class="wpcpm-application">' . $ended_line ) ),
	array( 'link-ended', 'link-ended', true, true, true ) );

$used_link = get_post_meta( $id, '_wpcpm_sreg_confirm', true );
update_post_meta( $id, '_wpcpm_sreg_confirm', array_merge( is_array( $used_link ) ? $used_link : array(), array( 'expires' => time() - 1 ) ) );
$past_open  = form_link_page( $link );
$past_press = form_press_link( page_fields( $scan['html'] ) );

ck( '   once the link\'s end has passed, the used link, opened or pressed, lands on the sentence that the link does not work any more, nothing written',
	array( $past_open['outcome'], $past_open['writes'], $past_press['outcome'], $past_press['writes'] ),
	array( 'link-ended', array( array(), false ), 'link-ended', array() ) );

// A stranger sends the form first with somebody's address; the person sends their own later, within the 72 hours.
confirm_world( 'site' );
form_submit( confirm_posted( 'pad@example.org', 'Stranger Typed' ) );
form_answered();
$stranger = newest_reg() ? newest_reg()->ID : 0;
$link     = confirm_link_sent();
$token    = confirm_token_sent();
form_submit( confirm_posted() );
form_answered();
$own             = newest_reg() ? newest_reg()->ID : 0;
$emails          = count( confirm_mails() );
$GLOBALS['mail'] = array();
$page            = form_link_page( $link );
$press           = form_press_link( page_fields( $page['html'] ) );

ck( 'a stranger\'s registration first, then the person\'s own with the same address: one email went, and its link opens on the later registration\'s answers',
	array( $emails, reg_outcome( $own )['confirm_mail'] ?? null, $page['html'] ),
	array( 1, 'covered', link_page_html( link_answers(), $stranger, $own, $token ) ) );
ck( '   the press confirms the person\'s own, made with their name; the stranger\'s stays unconfirmed with its link used, to end by itself; one link, one confirmation',
	array( $press['outcome'], reg_state( $own ), inserted_fields()['name'] ?? null, reg_state( $stranger ), array_key_exists( 'hash', (array) get_post_meta( $stranger, '_wpcpm_sreg_confirm', true ) ), mail_log(), form_press_link( page_fields( $page['html'] ) )['outcome'], count( $GLOBALS['enr_inserts'] ) ),
	array( 'confirmed', 'written', 'Pădure Înaltă', 'unconfirmed', false, array( 'student-registration-received to pad@example.org' ), 'confirmed', 1 ) );

// The person sends the form, then sends it again to correct their name.
confirm_world( 'site' );
form_submit( confirm_posted( 'pad@example.org', 'Padure Inalta' ) );
form_answered();
$typo  = newest_reg() ? newest_reg()->ID : 0;
$link  = confirm_link_sent();
$token = confirm_token_sent();
form_submit( confirm_posted() );
form_answered();
$fixed = newest_reg() ? newest_reg()->ID : 0;
$page  = form_link_page( $link );
$press = form_press_link( page_fields( $page['html'] ) );

ck( 'a registration sent again to correct a typo: the first one\'s link shows the corrected answers, and the press confirms the corrected one, the first left unconfirmed',
	array( $page['html'], $press['outcome'], reg_state( $fixed ), reg_state( $typo ), inserted_fields()['name'] ?? null ),
	array( link_page_html( link_answers(), $typo, $fixed, $token ), 'confirmed', 'written', 'unconfirmed', 'Pădure Înaltă' ) );

// Another registration of the address arrives after the page was drawn and before its button is pressed.
confirm_world( 'site' );
form_submit( confirm_posted() );
form_answered();
$first = newest_reg() ? newest_reg()->ID : 0;
$link  = confirm_link_sent();
$token = confirm_token_sent();
$page  = form_link_page( $link );
form_submit( confirm_posted( 'pad@example.org', 'Later Name' ) );
form_answered();
$later = newest_reg() ? newest_reg()->ID : 0;
$press = form_press_link( page_fields( $page['html'] ) );

ck( 'one that arrives between the page and the press: the press confirms nothing it did not show, and sends the visitor back to the link, whose page now shows the newer answers',
	array( reg_state( $first ), reg_state( $later ), $GLOBALS['enr_inserts'], $press['url'] === $link, form_link_page( $link )['html'] ),
	array( 'unconfirmed', 'unconfirmed', array(), true, link_page_html( link_answers( 'Later Name' ), $first, $later, $token ) ) );

// Another address's registration arrives after the link was sent, the site's newest unconfirmed one.
confirm_world( 'site' );
form_submit( confirm_posted(), array( 'ip' => '198.51.100.70' ) );
form_answered();
$mine  = newest_reg() ? newest_reg()->ID : 0;
$link  = confirm_link_sent();
$token = confirm_token_sent();
form_submit( confirm_posted( 'other@example.org', 'Other Person' ), array( 'ip' => '198.51.100.71' ) );
form_answered();
$theirs = newest_reg() ? newest_reg()->ID : 0;
$page   = form_link_page( $link );
$naming = form_press_link( link_press_fields( $mine, $theirs, $token ) );

ck( 'a newer registration of another address: the link\'s page shows its own address\'s answers, and a press naming the other one confirms nothing and goes back to the link',
	array( $page['html'], $naming['url'] === $link, reg_state( $mine ), reg_state( $theirs ), $GLOBALS['enr_inserts'] ),
	array( link_page_html( link_answers(), $mine, $mine, $token ), true, 'unconfirmed', 'unconfirmed', array() ) );

// A newer form at the same address is caught as spam while the link works.
confirm_world( 'site' );
form_submit( confirm_posted(), array( 'ip' => '198.51.100.72' ) );
form_answered();
$mine  = newest_reg() ? newest_reg()->ID : 0;
$link  = confirm_link_sent();
$token = confirm_token_sent();
form_submit( confirm_posted( 'pad@example.org', 'Spam Typed' ), array( 'honeypot' => 'https://spam.example.test', 'ip' => '198.51.100.73' ) );
form_answered();
$caught = newest_reg() ? newest_reg()->ID : 0;
$page   = form_link_page( $link );
$naming = form_press_link( link_press_fields( $mine, $caught, $token ) );
$press  = form_press_link( page_fields( $page['html'] ) );

ck( '   a newer form at the same address caught as spam: neither shown nor confirmed, and the press confirms the link\'s own',
	array( $page['html'], $naming['url'] === $link, $press['outcome'], reg_state( $caught ), reg_state( $mine ), inserted_fields()['name'] ?? null ),
	array( link_page_html( link_answers(), $mine, $mine, $token ), true, 'confirmed', 'spam', 'written', 'Pădure Înaltă' ) );

echo "\n--- Nothing is written before the token is checked, and the token is read as it was sent ---\n";

confirm_world( 'site' );
form_submit( confirm_posted() );
form_answered();
$id      = form_only() ? form_only()->ID : 0;
$token   = confirm_token_sent();
$written = waiting_reg( site_answers() );
WPCPM_Student_Registration::set_state( $written, 'written', array( 'enrollment' => 'enrSITE0000000009' ) );
$wrong = str_repeat( 'b', 64 );
$lock  = WPCPM_Student_Registration::lock_name( 'pad@example.org' );
$junk  = array();

foreach ( array( 'the lock free' => false, 'the lock held by another request' => true ) as $how => $held ) {
	$taken = $held ? WPCPM_Lock::take( $lock, 60 ) : '';

	foreach ( array( 'unconfirmed' => $id, 'written' => $written ) as $which => $target ) {
		$open                        = form_link_page( WPCPM_Student_Registration_Form::page_url() . '?wpcpm_sreg=' . $target . '&wpcpm_sreg_token=' . $wrong );
		$press                       = form_press_link( link_press_fields( $target, $target, $wrong ) );
		$GLOBALS['wpdb']->statements = array();
		$direct                      = confirmed( $target, $wrong );

		$junk[ $how ][ $which ] = array( $open['outcome'], $open['writes'], $press['outcome'], $press['writes'], $direct, written_statements() );
	}

	if ( $held ) {
		WPCPM_Lock::release( $lock, $taken );
	}
}

ck( 'a token that is not the one sent, for an unconfirmed registration and for a written one: opened, pressed or handed to confirm(), it is the link that does not work, nothing written, whether or not another request holds the address\'s lock',
	$junk,
	array_fill_keys(
		array( 'the lock free', 'the lock held by another request' ),
		array_fill_keys( array( 'unconfirmed', 'written' ), array( 'link-ended', array( array(), false ), 'link-ended', array(), array( 'wpcpm_sreg_confirm', $ended_said ), array() ) )
	) );
ck( '   and each registration is as it was, nothing made', array( reg_state( $id ), reg_state( $written ), $GLOBALS['enr_inserts'] ), array( 'unconfirmed', 'written', array() ) );

$variants = array(
	'in capitals'         => strtoupper( $token ),
	'with a tail'         => $token . '!!',
	'with a space inside' => substr( $token, 0, 32 ) . ' ' . substr( $token, 32 ),
	'one short'           => substr( $token, 0, 63 ),
	'empty'               => '',
);
$read     = array();

foreach ( $variants as $what => $variant ) {
	$read[ $what ] = array(
		form_link_page( WPCPM_Student_Registration_Form::page_url() . '?wpcpm_sreg=' . $id . '&wpcpm_sreg_token=' . rawurlencode( $variant ) )['outcome'],
		form_press_link( link_press_fields( $id, $id, $variant ) )['outcome'],
	);
}

$read['as a list'] = array(
	form_link_page( WPCPM_Student_Registration_Form::page_url() . '?wpcpm_sreg=' . $id . '&wpcpm_sreg_token[]=' . $token )['outcome'],
	form_press_link( array_merge( link_press_fields( $id, $id, '' ), array( 'wpcpm_sreg_token' => array( $token ) ) ) )['outcome'],
);

ck( 'the token is read as it was sent, opened and pressed: in capitals, with a tail, with a space inside, one character short, empty or as a list, it is the link that does not work',
	array( $read, reg_state( $id ), $GLOBALS['enr_inserts'] ),
	array( array_fill_keys( array_merge( array_keys( $variants ), array( 'as a list' ) ), array( 'link-ended', 'link-ended' ) ), 'unconfirmed', array() ) );
ck( '   and the token as it was sent still opens the page, and its press confirms',
	form_press_link( page_fields( form_link_page( WPCPM_Student_Registration_Form::page_url() . '?wpcpm_sreg=' . $id . '&wpcpm_sreg_token=' . $token )['html'] ) )['outcome'],
	'confirmed' );

confirm_world( 'site' );
form_submit( confirm_posted() );
form_answered();
$id    = form_only() ? form_only()->ID : 0;
$link  = confirm_link_sent();
$token = confirm_token_sent();
$page  = form_link_page( $link );
$lock  = WPCPM_Student_Registration::lock_name( 'pad@example.org' );
$taken = WPCPM_Lock::take( $lock, 60 );
$waits = array();

$GLOBALS['filtered']['wpcpm_form_guard_pause'] = static function () use ( &$waits ) {
	return static function ( $microseconds ) use ( &$waits ) {
		$waits[] = $microseconds;
	};
};

$busy = form_press_link( page_fields( $page['html'] ) );

unset( $GLOBALS['filtered']['wpcpm_form_guard_pause'] );
WPCPM_Lock::release( $lock, $taken );

ck( 'pressed while another request holds the address\'s lock past five seconds: the press waits, trying again every half second, then nothing is written, the page says to open the link again, and the link still works',
	array( $busy['outcome'], $waits, reg_state( $id ), form_redraw( $busy ), form_press_link( page_fields( form_link_page( $link )['html'] ) )['outcome'], reg_state( $id ) ),
	array( 'link-busy', array_fill( 0, 10, 500000 ), 'unconfirmed', '<div class="wpcpm-application"><p class="wpcpm-application__message is-info" role="status">' . esc_html( $busy_said ) . '</p></div>', 'confirmed', 'written' ) );

// A double click: the first press holds the address's lock as it confirms when the second arrives.
confirm_world( 'site' );
form_submit( confirm_posted() );
form_answered();
$id              = form_only() ? form_only()->ID : 0;
$link            = confirm_link_sent();
$token           = confirm_token_sent();
$page            = form_link_page( $link );
$lock            = WPCPM_Student_Registration::lock_name( 'pad@example.org' );
$taken           = WPCPM_Lock::take( $lock, 60 );
$waits           = 0;
$first_press     = array();
$GLOBALS['mail'] = array();

$GLOBALS['filtered']['wpcpm_form_guard_pause'] = static function () use ( &$waits, &$first_press, &$taken, $lock, $id, $token ) {
	return static function () use ( &$waits, &$first_press, &$taken, $lock, $id, $token ) {
		if ( 2 === ++$waits ) {
			// The first press lets go of the lock once it has confirmed.
			WPCPM_Lock::release( $lock, $taken );
			$first_press                 = array( confirmed( $id, $token ), reg_meta( $id ) );
			$GLOBALS['wpdb']->statements = array();
		}
	};
};

$second = form_press_link( page_fields( $page['html'] ) );

unset( $GLOBALS['filtered']['wpcpm_form_guard_pause'] );

ck( 'a double click: the second press finds the first holding the lock, waits for it, and once the first lets go answers as the first did, confirmed, with nothing written by it and nothing made or sent twice',
	array( $first_press[0] ?? null, $second['outcome'], $second['writes'], $waits, reg_meta( $id ) === ( $first_press[1] ?? null ), reg_state( $id ), count( $GLOBALS['enr_inserts'] ), mail_log() ),
	array( true, 'confirmed', array(), 2, true, 'written', 1, array( 'student-registration-received to pad@example.org' ) ) );

// The link is used by another request in the moment this press takes the address's lock, over a row a request that
// died left behind.
confirm_world( 'site' );
form_submit( confirm_posted() );
form_answered();
$id                       = form_only() ? form_only()->ID : 0;
$link                     = confirm_link_sent();
$token                    = confirm_token_sent();
$page                     = form_link_page( $link );
$lock                     = WPCPM_Student_Registration::lock_name( 'pad@example.org' );
$left                     = (string) ( time() - 10 );
$other_request            = array();
$GLOBALS['mail']          = array();
$GLOBALS['opts'][ $lock ] = $left;

$GLOBALS['wpdb']->before_takeover = static function () use ( &$other_request, $lock, $left, $id, $token ) {
	unset( $GLOBALS['opts'][ $lock ] );
	$other_request            = array( confirmed( $id, $token ), reg_meta( $id ) );
	$GLOBALS['opts'][ $lock ] = $left;
};

$late_press = form_press_link( page_fields( $page['html'] ) );

$GLOBALS['wpdb']->before_takeover = null;

ck( '   and a link another request used in the moment this press took the lock: read again under the lock, it answers as that request did, confirmed, writing nothing of the registration',
	array( $other_request[0] ?? null, $late_press['outcome'], reg_meta( $id ) === ( $other_request[1] ?? null ), count( $GLOBALS['enr_inserts'] ), mail_log() ),
	array( true, 'confirmed', true, 1, array( 'student-registration-received to pad@example.org' ) ) );

echo "\n--- The link's page is never cached, and two sends make one link ---\n";

confirm_world( 'site' );
form_submit( confirm_posted() );
form_answered();
$link     = confirm_link_sent();
$token    = confirm_token_sent();
$id       = form_only() ? form_only()->ID : 0;
$valid    = form_link_page( $link, 0 );
$pressing = form_press_link( link_press_fields( $id, $id, $token ) );
$ended    = form_link_page( $link, 0 );

ck( 'a link opened on a page of the site that is not the form\'s sends the no-cache headers all the same, whether it works or was used, and so does the press',
	array( $valid['nocache'], $ended['nocache'], $pressing['nocache'] > 0, $pressing['outcome'] ),
	array( 1, 1, true, 'confirmed' ) );

confirm_world( 'site' );
form_submit( confirm_posted() );
$id     = form_only() ? form_only()->ID : 0;
$first  = call_if_built( 'WPCPM_Student_Registration_Process', 'send_confirmation', $id );
$minted = get_post_meta( $id, '_wpcpm_sreg_confirm', true );
$second = call_if_built( 'WPCPM_Student_Registration_Process', 'send_confirmation', $id );
form_answered();

ck( 'two sends for one registration, each under the address\'s lock in turn, and the one the form hung on shutdown after them: one email, one token minted, the later ones told it is decided',
	array( $first, $second, count( confirm_mails() ), get_post_meta( $id, '_wpcpm_sreg_confirm', true ) === $minted, is_array( $minted ) && ! empty( $minted['hash'] ) ),
	array( 'sent', 'told', 1, true, true ) );

echo "\n--- A confirmed address stays confirmed, whichever way the enrollment is made ---\n";

// Confirmed while the record is frozen, so the switch makes the enrollment, telling nobody.
confirm_world( 'frozen' );
form_submit( confirm_posted() );
form_answered();
$id     = form_only() ? form_only()->ID : 0;
$answer = confirmed( $id, confirm_token_sent() );
$made   = WPCPM_Student_Registration_Process::to_enrollment( $id, array( 'notify' => false ) );
record_freeze( false );
$GLOBALS['settings']['people_on_site'] = true;
ck( 'confirmed while the record is frozen and made into an enrollment by the switch: from the switch, its address confirmed', array( $answer, WPCPM_People_Keys::is_enrollment_key( $made ), end( $GLOBALS['enr_inserts'] )['source'], end( $GLOBALS['enr_confirmed'] ) ), array( true, true, 'switch', true ) );

// The way back clears the outcome; the address was confirmed all the same.
$GLOBALS['enr'] = array();
$requeued       = WPCPM_Student_Registration::back_to_waiting( $id );
WPCPM_Student_Registration_Process::process( $id );
ck( 'put back by the way back and made again: the outcome was cleared, the confirmed address was not', array( $requeued, end( $GLOBALS['enr_inserts'] )['source'], end( $GLOBALS['enr_confirmed'] ), reg_state( $id ) ), array( true, 'registration', true, 'written' ) );

// Two forms of one address, the first one's link followed: what is sent on is the second, and it is the one confirmed.
confirm_world( 'site' );
form_submit( confirm_posted() );
form_answered();
$first = form_only() ? form_only()->ID : 0;
$token = confirm_token_sent();
$last  = WPCPM_Student_Registration::store( WPCPM_Student_Registration::fields_of( get_post( $first ) ), 'unconfirmed', array(), $consent );
$answer = WPCPM_Student_Registration::confirm( $first, $token );
ck( 'the link of an earlier form of the address confirms the last one sent, and that one is told confirmed, not the one the link was made for', array( $answer, WPCPM_Student_Registration::address_confirmed( $last ), WPCPM_Student_Registration::address_confirmed( $first ), end( $GLOBALS['enr_confirmed'] ) ), array( true, true, false, true ) );

// The confirmation itself could not be kept: the press is refused, and nothing it would have led to is done.
confirm_world( 'site' );
form_submit( confirm_posted() );
form_answered();
$id    = form_only() ? form_only()->ID : 0;
$token = confirm_token_sent();
$last  = WPCPM_Student_Registration::store( WPCPM_Student_Registration::fields_of( get_post( $id ) ), 'unconfirmed', array(), $consent );
$links = array( get_post_meta( $id, '_wpcpm_sreg_confirm', true ), get_post_meta( $last, '_wpcpm_sreg_confirm', true ) );
$GLOBALS['enr_inserts']   = array();
$GLOBALS['write_refused'] = array( WPCPM_Student_Registration::META_CONFIRMED );
$answer = WPCPM_Student_Registration::confirm( $id, $token );
ck( 'a confirmation the site could not keep is refused with "open it again in a minute": both registrations stay unconfirmed, their links unused, and no enrollment is made', array( is_wp_error( $answer ) ? $answer->get_error_code() : $answer, reg_state( $id ), reg_state( $last ), array( get_post_meta( $id, '_wpcpm_sreg_confirm', true ), get_post_meta( $last, '_wpcpm_sreg_confirm', true ) ) === $links, $GLOBALS['enr_inserts'] ), array( 'wpcpm_sreg_busy', 'unconfirmed', 'unconfirmed', true, array() ) );
unset( $GLOBALS['write_refused'] );
$answer = WPCPM_Student_Registration::confirm( $id, $token );
ck( 'and the same link works on the next press, with the address confirmed', array( $answer, WPCPM_Student_Registration::address_confirmed( $last ), reg_state( $last ), end( $GLOBALS['enr_confirmed'] ) ), array( true, true, 'written', true ) );

echo "\n--- confirm() asks the freeze afresh ---\n";

/**
 * A registration stored unconfirmed during a freeze that was then lifted, and its link opened by a request that read
 * "not frozen" before another request froze the record again (`behind`), or with nothing frozen meanwhile.
 */
function confirm_after_a_lift( $behind ) {
	confirm_world( 'frozen' );
	form_submit( confirm_posted() );
	form_answered();

	$id    = form_only() ? form_only()->ID : 0;
	$token = confirm_token_sent();

	record_freeze( false );

	$GLOBALS['mail']             = array();
	$GLOBALS['sent']             = array();
	$GLOBALS['copies']           = array();
	$GLOBALS['request_copies']   = true;
	$GLOBALS['wpdb']->statements = array();

	$first = WPCPM_People_Freeze::holds();

	if ( $behind ) {
		freeze_behind();
	}

	$answer = confirmed( $id, $token );

	$GLOBALS['request_copies'] = false;

	$out = array( $first, $answer, reg_state( $id ), count( $GLOBALS['sent'] ), mail_log(), freeze_reads_apart( $GLOBALS['wpdb']->statements )[0] );

	record_freeze( false );

	return $out;
}

ck( 'the setting off, nothing frozen since: the link opened makes the registration the old way, its Students row written and the received email sent once',
	confirm_after_a_lift( false ),
	array( false, true, 'written', 4, array( 'student-registration-received to pad@example.org' ), 1 ) );
ck( 'a freeze begun by another request after this one read "not frozen": confirm() reads the freeze\'s own row before it moves the state, so the registration waits, nothing asked of Airtable and nothing sent',
	confirm_after_a_lift( true ),
	array( false, true, 'waiting', 0, array(), 1 ) );

// One sent past the day's 200 waits for an Administrator; confirmed, it waits the same.
confirm_world( 'site' );

for ( $i = 0; $i < WPCPM_Student_Registration_Form::HOLD_PER_DAY; $i++ ) {
	WPCPM_Ceiling::claim( WPCPM_Student_Registration_Form::SITE_HOLD_KEY, WPCPM_Student_Registration_Form::HOLD_PER_DAY, DAY_IN_SECONDS );
}

form_submit( confirm_posted() );
form_answered();
$id              = form_only() ? form_only()->ID : 0;
$token           = confirm_token_sent();
$GLOBALS['mail'] = array();
$answer          = confirmed( $id, $token );

ck( 'one sent past the day\'s 200 is sent its link as any other, and confirmed it waits as held: nothing made, nothing sent',
	array( '' !== $token, $answer, reg_state( $id ), in_array( WPCPM_Student_Registration_Process::SIGNAL_HELD, WPCPM_Student_Registration::signals_of( get_post( $id ) ), true ), $GLOBALS['enr_inserts'], mail_log() ),
	array( true, true, 'waiting', true, array(), array() ) );

echo "\n--- An unconfirmed registration is nobody's ---\n";

confirm_world( 'site' );
form_submit( confirm_posted() );
form_answered();
$unconfirmed = form_only() ? form_only()->ID : 0;
$hash        = WPCPM_Student_Registration::email_hash( 'pad@example.org' );
$holders     = array();

foreach ( array( 'site' => array( true, false ), 'frozen' => array( false, true ), 'off' => array( false, false ) ) as $mode => $pair ) {
	$GLOBALS['settings']['people_on_site'] = $pair[0];
	record_freeze( $pair[1] );
	$holders[ $mode ] = WPCPM_Student_Registration::held_for( $hash, PHP_INT_MAX );
}

record_freeze( false );
$GLOBALS['settings']['people_on_site'] = true;

ck( 'held_for() passes over an unconfirmed registration, in site mode, frozen and with the setting off',
	$holders,
	array( 'site' => null, 'frozen' => null, 'off' => null ) );
ck( 'the process, the switch\'s path and the sender of the move\'s emails take none: process() skips it, to_enrollment() refuses it, announce_switched() refuses it, and nothing is written',
	array(
		WPCPM_Student_Registration_Process::process( $unconfirmed, null, $T ),
		is_wp_error( WPCPM_Student_Registration_Process::to_enrollment( $unconfirmed, array( 'now' => $T ) ) ) ? WPCPM_Student_Registration_Process::to_enrollment( $unconfirmed, array( 'now' => $T ) )->get_error_code() : 'taken',
		switched( $unconfirmed ),
		reg_state( $unconfirmed ),
		$GLOBALS['enr_inserts'],
	),
	array( 'skipped', 'wpcpm_sreg_state', 'wpcpm_sreg_state', 'unconfirmed', array() ) );

$GLOBALS['mail'] = array();
$run             = WPCPM_Student_Registration_Process::run_hourly( time() );

ck( 'the hourly run in site mode tries none, counts none and tells none',
	array( $run['tried'], $run['waiting'], $run['settled'], $GLOBALS['mail'], reg_state( $unconfirmed ) ),
	array( 0, 0, 0, array(), 'unconfirmed' ) );

record_freeze();
$step_two = WPCPM_Student_Registration::in_states( array( WPCPM_Student_Registration::STATE_WAITING ), 0, 'ASC', WPCPM_Student_Registration_Process::SIGNAL_HELD );
$silent   = WPCPM_Student_Registration_Process::to_enrollment( $unconfirmed, array( 'now' => $T, 'notify' => false ) );
record_freeze( false );

$switch_src = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-switch.php' );

ck( 'the switch\'s second step asks the registrations at waiting alone, those held left out (read off its source)',
	1 === preg_match( "/WPCPM_Student_Registration::in_states\\(\\s*array\\(\\s*WPCPM_Student_Registration::STATE_WAITING\\s*\\),\\s*0,\\s*'ASC',\\s*WPCPM_Student_Registration_Process::SIGNAL_HELD\\s*\\)/", form_method_body( $switch_src, 'arrivals' ) ),
	true );
ck( '   and that question lists no unconfirmed registration, and the switch\'s path refuses one put to it, writing nothing',
	array( $step_two, is_wp_error( $silent ) ? $silent->get_error_code() : $silent, $GLOBALS['enr_inserts'], reg_state( $unconfirmed ) ),
	array( array(), 'wpcpm_sreg_state', array(), 'unconfirmed' ) );

// One stored before this freeze, as one of an earlier sitting, and never confirmed: still nobody's.
$earlier = WPCPM_Student_Registration::store( stored_answers( array( 'email' => 'earlier@example.org' ) ), 'unconfirmed', array(), $consent );
freeze_an_hour_ago();
$owed_frozen = WPCPM_People_Guard::owed()['registrations'];
record_freeze( false );

ck( 'the guard\'s count of what is owed counts no unconfirmed registration, frozen or not, whenever it arrived',
	array( reg_state( $earlier ), $owed_frozen, WPCPM_People_Guard::owed()['registrations'] ),
	array( 'unconfirmed', 0, 0 ) );

// Stored unconfirmed during an earlier sitting, its link opened during this one: it arrives when it is confirmed, so
// it is no debt of before the freeze, and the switch's second step takes it as one of the freeze.
confirm_world( 'frozen' );
form_submit( confirm_posted() );
form_answered();
$id    = form_only() ? form_only()->ID : 0;
$token = confirm_token_sent();
freeze_an_hour_ago();
$arrived_before = strtotime( get_post( $id )->post_date_gmt . ' UTC' ) < time() - HOUR_IN_SECONDS;
$opened_now     = confirmed( $id, $token );

ck( 'one stored in an earlier sitting and confirmed during this freeze: it waits, its post dated when it was confirmed, owed to nobody, and the second step takes it',
	array( $arrived_before, $opened_now, reg_state( $id ), abs( (int) strtotime( get_post( $id )->post_date_gmt . ' UTC' ) - time() ) < 5, WPCPM_People_Guard::owed()['registrations'], array_map( static function ( $post ) { return (int) $post->ID; }, WPCPM_Student_Registration::in_states( array( WPCPM_Student_Registration::STATE_WAITING ), 0, 'ASC', WPCPM_Student_Registration_Process::SIGNAL_HELD ) ) ),
	array( true, true, 'waiting', true, 0, array( $id ) ) );
record_freeze( false );

// The Registrations tab draws and counts it nowhere.
tab_world();
$GLOBALS['settings']['people_on_site'] = true;
$GLOBALS['enr']                        = array();
tab_reg( 'waiting', array( 'email' => 'wait@example.org' ) );
tab_reg( 'written', array( 'email' => 'done@example.org' ), array( 'enrollment' => 'enrSITE0000000005' ) );
$tab_before = array();

foreach ( array( 'all', 'waiting', 'failed', 'spam' ) as $view ) {
	$tab_before[ $view ] = tab_html( array( WPCPM_Student_Registrations_Tab::VIEW_ARG => $view ) );
}

$hidden    = WPCPM_Student_Registration::store( stored_answers( array( 'email' => 'hidden@example.org' ) ), 'unconfirmed', array(), $tab_consent );
$tab_after = array();

foreach ( array( 'all', 'waiting', 'failed', 'spam' ) as $view ) {
	$tab_after[ $view ] = tab_html( array( WPCPM_Student_Registrations_Tab::VIEW_ARG => $view ) );
}

$none_yet = 'Not confirmed yet <span class="count">(0)</span>';
$one_yet  = 'Not confirmed yet <span class="count">(1)</span>';
$as_none  = array_map(
	static function ( $html ) use ( $one_yet, $none_yet ) {
		return str_replace( $one_yet, $none_yet, $html );
	},
	$tab_after
);

ck( 'the Registrations tab draws an unconfirmed registration in no other view and counts it in no other state: each view is drawn byte for byte as without it, but for the count of Not confirmed yet',
	array( WPCPM_Student_Registration::state_of( WPCPM_Student_Registration::registration( $hidden ) ), $as_none === $tab_before, substr_count( implode( '', $tab_before ), $none_yet ), substr_count( implode( '', $tab_after ), $one_yet ), substr_count( implode( '', $tab_after ), 'id="wpcpm-sreg-' . $hidden . '"' ) ),
	array( 'unconfirmed', true, 4, 4, 0 ) );

// A second registration of the address, confirmed, makes the enrollment; the first stays as it was.
confirm_world( 'site' );
$first = WPCPM_Student_Registration::store( stored_answers( array( 'email' => 'pad@example.org' ) ), 'unconfirmed', array(), $consent );
form_submit( confirm_posted() );
form_answered();
$later = newest_reg() ? newest_reg()->ID : 0;

ck( 'an unconfirmed registration holds no address: a second one of the address, its link sent and followed, makes the enrollment, and the first stays unconfirmed, filed under nothing',
	array( $first !== $later, mail_log(), confirmed( $later, confirm_token_sent() ), reg_state( $later ), count( $GLOBALS['enr_inserts'] ), reg_state( $first ), get_post_meta( $later, WPCPM_Student_Registration::META_FIRST, true ) ),
	array( true, array( 'student-registration-confirm to pad@example.org' ), true, 'written', 1, 'unconfirmed', '' ) );

echo "\n--- One link at a time for an address, and the mail ceiling ---\n";

confirm_world( 'site' );
$one = form_submit( confirm_posted() );
form_answered();
$one_id = newest_reg() ? newest_reg()->ID : 0;
$two    = form_submit( confirm_posted( 'PAD@example.org', 'Pad Again' ) );
form_answered();
$two_id = newest_reg() ? newest_reg()->ID : 0;

ck( 'two registrations of one address while the first link works: one confirmation email; the second stored unconfirmed with no link of its own, its email not sent; the two answers byte for byte the same',
	array( mail_log(), reg_state( $two_id ), get_post_meta( $two_id, '_wpcpm_sreg_confirm', true ), reg_outcome( $two_id )['confirm_mail'] ?? null, array( $one['url'], $one['stash'] ) === array( $two['url'], $two['stash'] ), form_redraw( $one ) === form_redraw( $two ) ),
	array( array( 'student-registration-confirm to pad@example.org' ), 'unconfirmed', '', 'covered', true, true ) );

$first_link = get_post_meta( $one_id, '_wpcpm_sreg_confirm', true );
update_post_meta( $one_id, '_wpcpm_sreg_confirm', array_merge( is_array( $first_link ) ? $first_link : array(), array( 'expires' => time() - 1 ) ) );
form_submit( confirm_posted() );
form_answered();
$three_id = newest_reg() ? newest_reg()->ID : 0;
$three    = confirm_token_sent();
$kept     = array( reg_meta( $one_id ), reg_meta( $two_id ) );

ck( '   once the first link has ended, the next registration of the address is sent a link of its own',
	array( mail_log(), reg_outcome( $three_id )['confirm_mail'] ?? null ),
	array( array( 'student-registration-confirm to pad@example.org', 'student-registration-confirm to pad@example.org' ), 'sent' ) );
ck( '   and confirming it leaves the other two of the address as they were, to end by themselves',
	array( confirmed( $three_id, $three ), reg_state( $one_id ), reg_state( $two_id ), array( reg_meta( $one_id ), reg_meta( $two_id ) ) === $kept ),
	array( true, 'unconfirmed', 'unconfirmed', true ) );

confirm_world( 'site' );

for ( $i = 0; $i < WPCPM_Form_Guard::MAIL_PER_RECIPIENT; $i++ ) {
	WPCPM_Form_Guard::claim_mail( 'another-form-mail', WPCPM_Form_Guard::MAIL_PER_DAY, 'pad@example.org' );
}

form_submit( confirm_posted() );
form_answered();
$id = form_only() ? form_only()->ID : 0;

ck( 'the mail ceiling applies as to every email: the address\'s three a day spent by other forms, no confirmation email goes, the registration says so, and no link is kept',
	array( $GLOBALS['mail'], reg_outcome( $id )['confirm_mail'] ?? null, reg_signals( $id ), get_post_meta( $id, '_wpcpm_sreg_confirm', true ) ),
	array( array(), 'ceiling', array( 'mail-ceiling' ), '' ) );

confirm_world( 'site' );

for ( $i = 0; $i < WPCPM_Form_Guard::MAIL_PER_DAY; $i++ ) {
	WPCPM_Ceiling::claim( WPCPM_Student_Registration_Process::MAIL_KEY, WPCPM_Form_Guard::MAIL_PER_DAY, DAY_IN_SECONDS );
}

form_submit( confirm_posted() );
form_answered();
$id = form_only() ? form_only()->ID : 0;

ck( '   and so the site\'s day of the registration emails, spent: none goes',
	array( $GLOBALS['mail'], reg_outcome( $id )['confirm_mail'] ?? null ),
	array( array(), 'ceiling' ) );

confirm_world( 'site' );
$GLOBALS['mail_fails'] = true;
form_submit( confirm_posted() );
form_answered();
$failed_id             = form_only() ? form_only()->ID : 0;
$GLOBALS['mail_fails'] = false;
form_submit( confirm_posted() );
form_answered();

ck( 'a hand-off the mail layer refuses keeps no link, so the next registration of the address is sent one',
	array( reg_outcome( $failed_id )['confirm_mail'] ?? null, reg_signals( $failed_id ), get_post_meta( $failed_id, '_wpcpm_sreg_confirm', true ), mail_log() ),
	array( 'failed', array( 'mail-failed' ), '', array( 'student-registration-confirm to pad@example.org' ) ) );

echo "\n--- The hourly run sends a link a server could not send after its answer ---\n";

confirm_world( 'frozen' );
WPCPM_Student_Registration_Form::for_tests( false );
form_submit( confirm_posted() );
$on_shutdown = array( form_answered(), $GLOBALS['mail'] );
$id          = form_only() ? form_only()->ID : 0;
arrived_at( $id, time() - 10 * MINUTE_IN_SECONDS );
$run   = WPCPM_Student_Registration_Process::run_hourly( time() );
$sent  = mail_log();
$again = WPCPM_Student_Registration_Process::run_hourly( time() + HOUR_IN_SECONDS );

ck( 'on a server that cannot let the answer go first, nothing is sent on shutdown, and the hourly run sends the link once, frozen as the record is, answering as a frozen run answers',
	array( $on_shutdown, $sent, mail_log(), $run, reg_state( $id ) ),
	array(
		array( 1, array() ),
		array( 'student-registration-confirm to pad@example.org' ),
		array( 'student-registration-confirm to pad@example.org' ),
		array( 'tried' => 0, 'written' => 0, 'settled' => 0, 'waiting' => 0, 'failed' => 0, 'busy' => false, 'languages_error' => '' ),
		'unconfirmed',
	) );

confirm_world( 'site' );
WPCPM_Student_Registration_Form::for_tests( false );
form_submit( confirm_posted() );
form_answered();
$id = form_only() ? form_only()->ID : 0;
arrived_at( $id, time() - 73 * HOUR_IN_SECONDS );
WPCPM_Student_Registration_Process::run_hourly( time() );

ck( '   one that arrived more than 72 hours ago is sent nothing', $GLOBALS['mail'], array() );

echo "\n--- A registration put back from spam asks for its link ---\n";

/** The confirming site of `confirm_world()`, with an Administrator signed in once the form is sent. */
function confirm_admin() {
	an_account( 9, 'Ida Admin', 'ida@example.org', array( 'administrator' ) );

	$GLOBALS['uid']                 = 9;
	$GLOBALS['manage']              = array( 9 );
	$GLOBALS['umeta']               = array();
	$GLOBALS['opts']['date_format'] = 'F j, Y';
	$GLOBALS['opts']['time_format'] = 'g:i a';
}

$put_back = array();

foreach ( array( 'the setting on' => 'site', 'frozen, the setting off' => 'frozen' ) as $what => $how ) {
	confirm_world( $how );

	$caught = form_submit( confirm_posted( 'pad@example.org', 'Stranger Typed' ), array( 'honeypot' => 'https://spam.example.test' ) );
	form_answered();

	$id     = form_only() ? form_only()->ID : 0;
	$before = array( $caught['outcome'], reg_state( $id ), $GLOBALS['mail'] );

	confirm_admin();

	$out = tab_press( 'handle_restore', WPCPM_Student_Registrations_Tab::ACTION_RESTORE, $id );

	$put_back[ $what ] = array( $before, $out, reg_state( $id ), mail_log(), $GLOBALS['enr_inserts'], $GLOBALS['sent'], tab_flashed(), '' !== confirm_token_sent() );
}

ck( 'a stranger\'s form caught as spam, put back by an Administrator: unconfirmed, one link to the address, nothing made or asked, the notice says so; frozen the same',
	$put_back,
	array_fill_keys(
		array( 'the setting on', 'frozen, the setting off' ),
		array( array( 'check-email', 'spam', array() ), $back, 'unconfirmed', array( 'student-registration-confirm to pad@example.org' ), array(), array(), 'sreg-link-sent', true )
	) );

confirm_world( 'site' );
form_submit( confirm_posted( 'pad@example.org', 'Stranger Typed' ), array( 'honeypot' => 'https://spam.example.test' ) );
form_answered();
$id        = form_only() ? form_only()->ID : 0;
$caught_at = time() - 5 * DAY_IN_SECONDS;
arrived_at( $id, $caught_at );
confirm_admin();
tab_press( 'handle_restore', WPCPM_Student_Registrations_Tab::ACTION_RESTORE, $id );
$redated = abs( (int) strtotime( get_post( $id )->post_date_gmt . ' UTC' ) - time() ) < 5;
$page    = form_link_page( confirm_link_sent() );
$press = form_press_link( page_fields( $page['html'] ) );

ck( '   put back five days after it was caught, it arrives anew, the day it came kept; its link\'s page shows what it holds, and once pressed it is made as any registration is',
	array( $redated, (int) get_post_meta( $id, '_wpcpm_sreg_sent_on', true ), false !== strpos( $page['html'], '<td>Stranger Typed</td>' ), $press['outcome'], reg_state( $id ), inserted_fields()['name'] ?? null ),
	array( true, $caught_at, true, 'confirmed', 'written', 'Stranger Typed' ) );

$notices = array();

foreach ( array( 'covered', 'later', 'failed' ) as $case ) {
	confirm_world( 'site' );

	if ( 'covered' === $case ) {
		form_submit( confirm_posted() );
		form_answered();
	}

	form_submit( confirm_posted( 'pad@example.org', 'Stranger Typed' ), array( 'honeypot' => 'https://spam.example.test' ) );
	form_answered();

	$id = newest_reg() ? newest_reg()->ID : 0;

	if ( 'later' === $case ) {
		for ( $i = 0; $i < WPCPM_Form_Guard::MAIL_PER_DAY; $i++ ) {
			WPCPM_Ceiling::claim( WPCPM_Student_Registration_Process::MAIL_KEY, WPCPM_Form_Guard::MAIL_PER_DAY, DAY_IN_SECONDS );
		}
	}

	$GLOBALS['mail']       = array();
	$GLOBALS['mail_fails'] = 'failed' === $case;
	confirm_admin();
	tab_press( 'handle_restore', WPCPM_Student_Registrations_Tab::ACTION_RESTORE, $id );
	$GLOBALS['mail_fails'] = false;

	$notices[ $case ] = array( reg_state( $id ), reg_outcome( $id )['confirm_mail'] ?? null, tab_flashed(), WPCPM_Student_Registrations_Tab::messages()[ (string) tab_flashed() ] ?? null );
}

ck( '   a link the address holds already, the day\'s ceiling spent, and a hand-off the mail layer refuses: each put back unconfirmed, each notice saying what became of the link',
	$notices,
	array(
		'covered' => array( 'unconfirmed', 'covered', 'sreg-link-covered', array( 'success', 'The registration is put back, not confirmed: the address holds a link that still works, and that link now confirms this registration, so no new link was sent.' ) ),
		'later'   => array( 'unconfirmed', 'ceiling', 'sreg-link-later', array( 'warning', 'The registration is put back, not confirmed: its link could not be sent at this moment, and the hourly run tries again for three days.' ) ),
		'failed'  => array( 'unconfirmed', 'failed', 'sreg-link-failed', array( 'error', 'The registration is put back, not confirmed, but the email with its link could not be sent.' ) ),
	) );
ck( '   and the notice of a link sent, word for word',
	WPCPM_Student_Registrations_Tab::messages()['sreg-link-sent'] ?? null,
	array( 'success', 'The registration is put back, not confirmed: its address is sent a link, and the registration counts once the link is followed.' ) );

// A stranger's form is caught as spam two days before the person sends their own; the person's link works when an
// Administrator puts the stranger's back.
confirm_world( 'site' );
form_submit( confirm_posted( 'pad@example.org', 'Stranger Typed' ), array( 'honeypot' => 'https://spam.example.test', 'ip' => '203.0.113.60' ) );
form_answered();
$caught = newest_reg() ? newest_reg()->ID : 0;
form_submit( confirm_posted(), array( 'ip' => '198.51.100.61' ) );
form_answered();
$own = newest_reg() ? newest_reg()->ID : 0;
arrived_at( $caught, time() - 2 * DAY_IN_SECONDS );
arrived_at( $own, time() - HOUR_IN_SECONDS );
$link  = confirm_link_sent();
$token = confirm_token_sent();
confirm_admin();
tab_press( 'handle_restore', WPCPM_Student_Registrations_Tab::ACTION_RESTORE, $caught );
$restored       = array( tab_flashed(), reg_state( $caught ), count( confirm_mails() ) );
$caught_row     = unconfirmed_row( $caught );
$caught_back    = arrived( $caught );
$caught_sent    = (int) get_post_meta( $caught, WPCPM_Student_Registration::META_SENT_ON, true );
$GLOBALS['uid'] = 0;
$page           = form_link_page( $link );
$press          = form_press_link( page_fields( $page['html'] ) );

ck( 'a stranger\'s form caught two days before the person\'s own, put back while the person\'s link works: no new link, and the notice says this one cannot be confirmed; the link still opens on the person\'s answers, sent last, and its press confirms theirs, the stranger\'s left to end by itself',
	array( $restored, WPCPM_Student_Registrations_Tab::messages()[ (string) $restored[0] ] ?? null, $page['html'], $press['outcome'], reg_state( $own ), reg_state( $caught ), inserted_fields()['name'] ?? null ),
	array( array( 'sreg-link-superseded', 'unconfirmed', 1 ), array( 'warning', 'The registration is put back, not confirmed: a registration from the same address sent after this one replaces it, so this one is sent no link and cannot be confirmed.' ), link_page_html( link_answers(), $own, $own, $token ), 'confirmed', 'written', 'unconfirmed', 'Pădure Înaltă' ) );
ck( '   its row, drawn after the Restore: dated the day its form was sent, not the day it was put back, and saying a later registration replaces it and the day it is deleted',
	array( tab_day( $caught_sent ) !== tab_day( $caught_back ), $caught_row ),
	array( true, array( tab_day( $caught_sent ) . ' Example University', unconfirmed_said( 'A registration sent later from this address replaces this one, so this one cannot be confirmed. It is deleted on ' . tab_day( $caught_back + 72 * HOUR_IN_SECONDS + 7 * DAY_IN_SECONDS ) . '.' ) ) ) );

$GLOBALS['mail'] = array();
WPCPM_Student_Registration_Process::run_hourly( time() + HOUR_IN_SECONDS );
WPCPM_Student_Registration_Process::run_hourly( time() + 73 * HOUR_IN_SECONDS );

ck( '   and the stranger\'s is sent no link, by the next run or once the person\'s link would have ended: it stays unconfirmed, superseded, to end by itself',
	array( reg_state( $caught ), reg_outcome( $caught )['confirm_mail'] ?? null, $GLOBALS['mail'] ),
	array( 'unconfirmed', 'superseded', array() ) );

// Put back while a later form of the address is still caught as spam: sent last counts the unconfirmed alone.
confirm_world( 'site' );
$first_caught   = sent_form( time() - 3 * HOUR_IN_SECONDS, 'pad@example.org', 'Stranger Typed', array( 'honeypot' => 'https://spam.example.test', 'ip' => '203.0.113.80' ) );
$own            = sent_form( time() - 2 * HOUR_IN_SECONDS, 'pad@example.org', 'Pădure Înaltă', array( 'ip' => '198.51.100.80' ) );
$link           = confirm_link_sent();
$later_caught   = sent_form( time() - HOUR_IN_SECONDS, 'pad@example.org', 'Other Spam', array( 'honeypot' => 'https://spam.example.test', 'ip' => '203.0.113.81' ) );
confirm_admin();
tab_press( 'handle_restore', WPCPM_Student_Registrations_Tab::ACTION_RESTORE, $first_caught );
$flash          = tab_flashed();
$line           = unconfirmed_row( $first_caught )[1];
$GLOBALS['uid'] = 0;
$page           = form_link_page( $link );

ck( '   put back while a later form of the address is still caught as spam: the link confirms the person\'s own, sent after this one, and the notice and the row say this one cannot be confirmed',
	array( $flash, $line, false !== strpos( $page['html'], '<td>Pădure Înaltă</td>' ), false !== strpos( $page['html'], '<td>Stranger Typed</td>' ), reg_state( $later_caught ) ),
	array( 'sreg-link-superseded', unconfirmed_said( 'A registration sent later from this address replaces this one, so this one cannot be confirmed. It is deleted on ' . tab_day( arrived( $first_caught ) + 72 * HOUR_IN_SECONDS + 7 * DAY_IN_SECONDS ) . '.' ), true, false, 'spam' ) );

echo "\n--- A registration the ceiling stopped is sent its link later, a batch at a time ---\n";

confirm_world( 'site' );

for ( $i = 0; $i < WPCPM_Form_Guard::MAIL_PER_DAY; $i++ ) {
	WPCPM_Ceiling::claim( WPCPM_Student_Registration_Process::MAIL_KEY, WPCPM_Form_Guard::MAIL_PER_DAY, DAY_IN_SECONDS );
}

form_submit( confirm_posted() );
form_answered();
$id      = form_only() ? form_only()->ID : 0;
$stopped = array( reg_outcome( $id )['confirm_mail'] ?? null, $GLOBALS['mail'] );
arrived_at( $id, time() );

WPCPM_Ceiling::for_tests(
	static function () {
		return time() + DAY_IN_SECONDS;
	}
);
WPCPM_Student_Registration_Process::run_hourly( time() + DAY_IN_SECONDS );
$next_day = array( mail_log(), reg_outcome( $id )['confirm_mail'] ?? null, reg_signals( $id ), ! empty( get_post_meta( $id, '_wpcpm_sreg_confirm', true )['hash'] ) );
WPCPM_Student_Registration_Process::run_hourly( time() + DAY_IN_SECONDS + HOUR_IN_SECONDS );
WPCPM_Ceiling::for_tests( null );

ck( 'stopped by the day\'s ceiling, no link went; the next day\'s run, within its 72 hours, sends it once and takes the ceiling\'s signal off; the run after sends nothing more',
	array( $stopped, $next_day, count( confirm_mails() ) ),
	array( array( 'ceiling', array() ), array( array( 'student-registration-confirm to pad@example.org' ), 'sent', array(), true ), 1 ) );

confirm_world( 'site' );

for ( $i = 0; $i < WPCPM_Form_Guard::MAIL_PER_DAY; $i++ ) {
	WPCPM_Ceiling::claim( WPCPM_Student_Registration_Process::MAIL_KEY, WPCPM_Form_Guard::MAIL_PER_DAY, DAY_IN_SECONDS );
}

form_submit( confirm_posted() );
form_answered();
$id = form_only() ? form_only()->ID : 0;
arrived_at( $id, time() );

WPCPM_Ceiling::for_tests(
	static function () {
		return time() + 73 * HOUR_IN_SECONDS;
	}
);
WPCPM_Student_Registration_Process::run_hourly( time() + 73 * HOUR_IN_SECONDS );
WPCPM_Ceiling::for_tests( null );

ck( '   one the ceiling stopped is sent nothing once its 72 hours are past', array( $GLOBALS['mail'], reg_outcome( $id )['confirm_mail'] ?? null ), array( array(), 'ceiling' ) );

confirm_world( 'site' );
$GLOBALS['mail_fails'] = true;
form_submit( confirm_posted() );
form_answered();
$refused               = form_only() ? form_only()->ID : 0;
$GLOBALS['mail_fails'] = false;
arrived_at( $refused, time() );
$GLOBALS['mail'] = array();
WPCPM_Student_Registration_Process::run_hourly( time() + HOUR_IN_SECONDS );
$after_refused = array( $GLOBALS['mail'], reg_outcome( $refused )['confirm_mail'] ?? null );

confirm_world( 'site' );
form_submit( confirm_posted( 'pad@example.org', 'Stranger Typed' ) );
form_answered();
$linked = newest_reg() ? newest_reg()->ID : 0;
form_submit( confirm_posted() );
form_answered();
$covered = newest_reg() ? newest_reg()->ID : 0;
arrived_at( $linked, time() - 72 * HOUR_IN_SECONDS - 1 );
update_post_meta( $linked, WPCPM_Student_Registration::META_CONFIRM, array_merge( (array) get_post_meta( $linked, WPCPM_Student_Registration::META_CONFIRM, true ), array( 'sent' => time() - 72 * HOUR_IN_SECONDS - 1, 'expires' => time() - 1 ) ) );
arrived_at( $covered, time() - 60 * HOUR_IN_SECONDS );
$GLOBALS['mail'] = array();
WPCPM_Student_Registration_Process::run_hourly( time() );

ck( '   but one whose link the mail layer refused, and one a working link covered whose link has since ended, are sent nothing by the next run, though within their 72 hours',
	array( $after_refused, array( $GLOBALS['mail'], reg_outcome( $covered )['confirm_mail'] ?? null ) ),
	array( array( array(), 'failed' ), array( array(), 'covered' ) ) );

/** An unconfirmed registration of an address, stored as the form stores one, arrived now; with a link sent already, or owed one. */
function unconfirmed_reg( $email, $linked ) {
	global $consent;

	$id = WPCPM_Student_Registration::store( stored_answers( array( 'email' => $email ) ), 'unconfirmed', array(), $consent );

	arrived_at( $id, time() );

	if ( $linked ) {
		update_post_meta( $id, WPCPM_Student_Registration::META_CONFIRM, array( 'hash' => hash( 'sha256', $email ), 'sent' => time(), 'expires' => time() + 72 * HOUR_IN_SECONDS ) );
		update_post_meta( $id, WPCPM_Student_Registration::META_OUTCOME, array( 'confirm_mail' => 'sent' ) );
	}

	return $id;
}

/** The queries of the unconfirmed registrations a run read: those that name the state, and no one address; how many each reads, from where, and in which order of their dates. */
function unconfirmed_sweeps( array $asked ) {
	$sweeps = array();

	foreach ( $asked as $query ) {
		$clauses = isset( $query['meta_query'] ) ? (array) $query['meta_query'] : array();
		$state   = false;
		$address = false;

		foreach ( $clauses as $clause ) {
			$state   = $state || ( is_array( $clause ) && WPCPM_Student_Registration::META_STATE === ( $clause['key'] ?? '' ) && in_array( 'unconfirmed', (array) ( $clause['value'] ?? array() ), true ) );
			$address = $address || ( is_array( $clause ) && WPCPM_Student_Registration::META_EMAIL === ( $clause['key'] ?? '' ) );
		}

		if ( $state && ! $address ) {
			$sweeps[] = array( $query['numberposts'] ?? ( $query['posts_per_page'] ?? null ), $query['offset'] ?? 0, $query['orderby']['date'] ?? null );
		}
	}

	return $sweeps;
}

confirm_world( 'site' );

for ( $i = 1; $i <= WPCPM_Student_Registration_Process::OWED_BATCH + 5; $i++ ) {
	unconfirmed_reg( 'batch' . $i . '@example.org', false );
}

$GLOBALS['posts_asked'] = array();
WPCPM_Student_Registration_Process::run_hourly( time() );
$asked = $GLOBALS['posts_asked'];
unset( $GLOBALS['posts_asked'] );
$first_run = count( confirm_mails() );
WPCPM_Student_Registration_Process::run_hourly( time() + HOUR_IN_SECONDS );

ck( 'thirty owed their link: the hourly run sends 25, reading the unconfirmed 25 at a time and never all at once, and the next run the other five',
	array( $first_run, count( confirm_mails() ) - $first_run, array_values( array_unique( array_column( unconfirmed_sweeps( $asked ), 0 ) ) ) ),
	array( 25, 5, array( 25 ) ) );

confirm_world( 'site' );
$owed = unconfirmed_reg( 'owed@example.org', false );

for ( $i = 1; $i <= WPCPM_Student_Registration_Process::OWED_BATCH; $i++ ) {
	unconfirmed_reg( 'linked' . $i . '@example.org', true );
}

$GLOBALS['posts_asked'] = array();
WPCPM_Student_Registration_Process::run_hourly( time() );
$asked = $GLOBALS['posts_asked'];
unset( $GLOBALS['posts_asked'] );

ck( '   one owed its link behind a full batch of newer ones sent theirs: the run reads the next batch and sends it; the purge then reads one batch, oldest first, and stops at the first, too recent to be past its days',
	array( mail_log(), unconfirmed_sweeps( $asked ) ),
	array( array( 'student-registration-confirm to owed@example.org' ), array( array( 25, 0, 'DESC' ), array( 25, 25, 'DESC' ), array( 25, 0, 'ASC' ) ) ) );

confirm_world( 'site' );

for ( $i = 1; $i <= 2; $i++ ) {
	unconfirmed_reg( 'recent' . $i . '@example.org', false );
}

for ( $i = 1; $i <= WPCPM_Student_Registration_Process::OWED_BATCH + 5; $i++ ) {
	arrived_at( unconfirmed_reg( 'older' . $i . '@example.org', false ), time() - 80 * HOUR_IN_SECONDS );
}

$GLOBALS['posts_asked'] = array();
WPCPM_Student_Registration_Process::run_hourly( time() );
$asked = $GLOBALS['posts_asked'];
unset( $GLOBALS['posts_asked'] );

ck( '   two owed their link before thirty that arrived more than 72 hours ago: the run sends the two and reads no batch past the first older one; the purge reads one batch and stops at its first',
	array( count( confirm_mails() ), unconfirmed_sweeps( $asked ) ),
	array( 2, array( array( 25, 0, 'DESC' ), array( 25, 0, 'ASC' ) ) ) );

confirm_world( 'site' );
form_submit( confirm_posted() );
$GLOBALS['mail_dies'] = true;
$died                 = false;

try {
	form_answered();
} catch ( WPCPM_Test_Mail_Died $e ) {
	$died = true;
}

$GLOBALS['mail_dies'] = false;
$cut                  = form_only() ? form_only()->ID : 0;
$cut_link             = get_post_meta( $cut, '_wpcpm_sreg_confirm', true );
form_submit( confirm_posted( 'pad@example.org', 'Pad Again' ) );
form_answered();
$again = newest_reg() ? newest_reg()->ID : 0;
WPCPM_Student_Registration_Process::run_hourly( time() + HOUR_IN_SECONDS );

ck( 'a send cut short after its link was made leaves that link unsent, covering nothing: the next form from the address is sent its own link, and the one cut short is sent nothing, then or by the next run',
	array( $died, is_array( $cut_link ) && ! empty( $cut_link['hash'] ), mail_log(), reg_outcome( $again )['confirm_mail'] ?? null, reg_outcome( $cut )['confirm_mail'] ?? null ),
	array( true, true, array( 'student-registration-confirm to pad@example.org' ), 'sent', null ) );

echo "\n--- Who is told what, and when ---\n";

// Confirmed during the freeze, before the switch's second step: held as every registration of the freeze is, made by
// the step with nothing sent, told by the last step.
confirm_world( 'frozen' );
form_submit( confirm_posted() );
form_answered();
$id              = form_only() ? form_only()->ID : 0;
$token           = confirm_token_sent();
$GLOBALS['mail'] = array();

ck( 'confirmed before the second step: it waits, nothing written, asked or sent',
	array( confirmed( $id, $token ), reg_state( $id ), $GLOBALS['enr_inserts'], $GLOBALS['sent'], $GLOBALS['mail'] ),
	array( true, 'waiting', array(), array(), array() ) );

$step = WPCPM_Student_Registration_Process::to_enrollment( $id, array( 'now' => $T, 'notify' => false ) );

ck( '   the second step makes it, from the switch, sending nothing; the last step tells the student once',
	array( $step, $GLOBALS['enr_inserts'][0]['source'] ?? null, $GLOBALS['mail'], switched( $id ), mail_log(), switched( $id ) ),
	array( 'enrSITE0000000001', 'switch', array(), 'sent', array( 'student-registration-received to pad@example.org' ), 'told' ) );

// Confirmed after the second step ran: held the same way, made by the open site once the freeze is lifted.
confirm_world( 'frozen' );
form_submit( confirm_posted() );
form_answered();
$id              = form_only() ? form_only()->ID : 0;
$token           = confirm_token_sent();
$GLOBALS['mail'] = array();
confirmed( $id, $token );
$GLOBALS['settings']['people_on_site'] = true;
$GLOBALS['transport_refuses']          = true;
$GLOBALS['airtable']                   = array();
$between                               = WPCPM_Student_Registration_Process::run_hourly( $T );
record_freeze( false );
$open = WPCPM_Student_Registration_Process::run_hourly( $T + HOUR_IN_SECONDS );

ck( 'confirmed after the second step: it waits through the setting\'s turn; the first hourly run after the freeze is lifted makes it, from a registration, the received email and the Administrator\'s notice once each',
	array( $between['tried'], $open['written'], reg_state( $id ), $GLOBALS['enr_inserts'][0]['source'] ?? null, mail_log(), array_column( $GLOBALS['enr_made'], 3 ), $GLOBALS['sent'] ),
	array( 0, 1, 'written', 'registration', array( 'student-registration-received to pad@example.org' ), array( 'registration' ), array() ) );

// Never confirmed: the confirmation email alone, nothing else, ever.
confirm_world( 'site' );
form_submit( confirm_posted() );
form_answered();
$id = form_only() ? form_only()->ID : 0;
WPCPM_Student_Registration_Process::run_hourly( time() + HOUR_IN_SECONDS );
WPCPM_Student_Registration_Process::run_hourly( time() + DAY_IN_SECONDS );
$within = reg_state( $id );
$ends   = (int) ( get_post_meta( $id, WPCPM_Student_Registration::META_CONFIRM, true )['expires'] ?? 0 );
WPCPM_Student_Registration_Process::run_hourly( $ends + WPCPM_Student_Registration::UNCONFIRMED_KEEP_DAYS * DAY_IN_SECONDS + 1 );

ck( 'never confirmed: the student is sent the confirmation email and nothing more, and no Administrator hears of it; seven days past its link\'s end the hourly run deletes it',
	array( mail_log(), $within, reg_kept( $id ), $GLOBALS['enr_inserts'], $GLOBALS['enr_made'] ),
	array( array( 'student-registration-confirm to pad@example.org' ), 'unconfirmed', false, array(), array() ) );

echo "\n--- A half-made enrollment of a registration written the old way ---\n";

/**
 * The switch's second step killed inside the insert: the enrollment written, the registration still waiting with the
 * key it was making as its try. Then the freeze is lifted by hand, the setting off, and Airtable answers a create.
 */
function half_made() {
	global $T;

	$client = site_world( false );

	record_freeze();

	$GLOBALS['enr_killed']  = true;
	$GLOBALS['enr_removes'] = array();
	$id                     = waiting_reg( site_answers() );

	try {
		WPCPM_Student_Registration_Process::to_enrollment( $id, array( 'now' => $T, 'notify' => false ) );
	} catch ( WPCPM_Test_Killed $e ) {
		unset( $e );
	}

	record_freeze( false );

	$GLOBALS['watch_reg'] = $id;

	return array( $id, $client, isset( reg_outcome( $id )['enrollment_try'] ) ? reg_outcome( $id )['enrollment_try'] : '' );
}

list( $id, $client, $try ) = half_made();

ck( 'the play: the request died inside the insert, the registration waits with its try, and the enrollment the try made is live',
	array( reg_state( $id ), $try, empty( $GLOBALS['enr'][ $try ]['removed'] ) ),
	array( 'waiting', 'enrSITE0000000001', true ) );

$run = WPCPM_Student_Registration_Process::run_hourly( $T + HOUR_IN_SECONDS, $client );

ck( 'written the old way by the hourly run: the enrollment its try made is removed by the store, the try still on the registration at that moment, then the registration written with its Students row and its try taken out, the received email once',
	array( $run['written'], $GLOBALS['enr_removes'], ! empty( $GLOBALS['enr'][ $try ]['removed'] ), reg_state( $id ), reg_outcome( $id )['record'], array_key_exists( 'enrollment_try', reg_outcome( $id ) ), mail_log() ),
	array( 1, array( array( $try, 0, true ) ), true, 'written', 'recSTUDENTROW0001', false, array( 'student-registration-received to pad@example.org' ) ) );

// Every old path, not the row's alone: an account with the address (step 1), an older registration of the site that
// holds it (step 2), and Students rows that have it (step 3) each file it, and each takes the try's enrollment away.
$old_paths = array();

foreach ( array( 'an account has the address', 'an older registration holds it', 'two Students rows have it' ) as $play ) {
	list( $id, $client, $try ) = half_made();

	if ( 'an account has the address' === $play ) {
		an_account( 77, 'Pad Account', 'pad@example.org', array( 'subscriber' ) );
	} elseif ( 'an older registration holds it' === $play ) {
		$holder = WPCPM_Student_Registration::store( stored_answers( site_answers() ), 'waiting', array(), $consent );
		WPCPM_Student_Registration::set_state( $holder, 'written', array( 'record' => 'recOLDERROW000001' ) );
	} else {
		airtable_holds( array( 'recSTUDENTROW0001', 'recSTUDENTROW0002' ) );
	}

	WPCPM_Student_Registration_Process::run_hourly( $T + HOUR_IN_SECONDS, $client );

	$old_paths[ $play ] = array( reg_state( $id ), $GLOBALS['enr_removes'], ! empty( $GLOBALS['enr'][ $try ]['removed'] ), array_key_exists( 'enrollment_try', reg_outcome( $id ) ), mail_log() );
}

ck( 'filed the old way as an account or as registered already, the enrollment its try made is removed by the store first, the try still on it then, and the try taken out',
	$old_paths,
	array(
		'an account has the address'     => array( 'account', array( array( 'enrSITE0000000001', 0, true ) ), true, false, array( 'student-registration-account to pad@example.org' ) ),
		'an older registration holds it' => array( 'already', array( array( 'enrSITE0000000001', 0, true ) ), true, false, array( 'student-registration-already to pad@example.org' ) ),
		'two Students rows have it'      => array( 'already', array( array( 'enrSITE0000000001', 0, true ) ), true, false, array( 'student-registration-already to pad@example.org' ) ),
	) );

list( $id, $client, $try ) = half_made();
$GLOBALS['enr_remove_refuse'] = true;
$refused                      = WPCPM_Student_Registration_Process::run_hourly( $T + HOUR_IN_SECONDS, $client );

ck( 'a removal the store refuses keeps the try: the registration waits before anything is filed, its try on it, no row asked for, the reason noted, nobody told',
	array( $refused['written'], reg_state( $id ), reg_outcome( $id )['enrollment_try'] ?? null, (int) reg_outcome( $id )['create_sent'] > 0, requests( 'POST' ), empty( $GLOBALS['enr'][ $try ]['removed'] ), reg_outcome( $id )['error'], $GLOBALS['mail'] ),
	array( 0, 'waiting', $try, false, 0, true, 'The enrollment the site made for this registration could not be removed yet.', array() ) );

$GLOBALS['enr_remove_refuse'] = false;
$next                         = WPCPM_Student_Registration_Process::run_hourly( $T + 2 * HOUR_IN_SECONDS, $client );

ck( '   and the next run asks again: the enrollment removed, then the registration written with the one row it makes, the received email once',
	array( $next['written'], count( $GLOBALS['enr_removes'] ), ! empty( $GLOBALS['enr'][ $try ]['removed'] ), reg_state( $id ), reg_outcome( $id )['record'], requests( 'POST' ), array_key_exists( 'enrollment_try', reg_outcome( $id ) ), mail_log() ),
	array( 1, 2, true, 'written', 'recSTUDENTROW0001', 1, false, array( 'student-registration-received to pad@example.org' ) ) );

unset( $GLOBALS['watch_reg'] );

$client                 = site_world( false );
$GLOBALS['enr_removes'] = array();
$id                     = waiting_reg( site_answers() );

ck( 'a registration with no try written the old way removes nothing',
	array( WPCPM_Student_Registration_Process::process( $id, $client, $T ), $GLOBALS['enr_removes'] ),
	array( 'written', array() ) );

// A try whose insert the store refused made no enrollment: nothing to remove.
$client                = site_world();
$GLOBALS['enr_refuse'] = 'wpcpm_enr_write';
$id                    = waiting_reg( site_answers() );
WPCPM_Student_Registration_Process::process( $id, $client, $T );
$GLOBALS['enr_refuse']                 = '';
$GLOBALS['enr_removes']                = array();
$GLOBALS['settings']['people_on_site'] = false;
$GLOBALS['transport_refuses']          = false;
$GLOBALS['airtable']                   = array( 'schema' => schema_answer(), 'languages' => $languages_answer, 'find_report' => api_answer( 200, array( 'records' => array() ) ), 'create' => api_answer( 200, array( 'records' => array( array( 'id' => 'recSTUDENTROW0001', 'fields' => array() ) ) ) ) );
airtable_holds( array() );

ck( 'a try whose insert was refused made no enrollment: written the old way, nothing is removed and the try is taken out',
	array( WPCPM_Student_Registration_Process::process( $id, $client, $T ), $GLOBALS['enr_removes'], array_key_exists( 'enrollment_try', reg_outcome( $id ) ) ),
	array( 'written', array(), false ) );

echo "\n--- An unconfirmed registration ends by itself, and is counted nowhere ---\n";

$keep_for = WPCPM_Student_Registration::UNCONFIRMED_KEEP_DAYS * DAY_IN_SECONDS;
$link_for = WPCPM_Student_Registration::CONFIRM_HOURS * HOUR_IN_SECONDS;

/** A day as the Registrations tab prints one. */
function tab_day( $time ) {
	return wp_date( 'F j, Y', (int) $time );
}

/** One registration's row on the tab's view of the unconfirmed: the date it shows and the line under its name; '' for each where it is not drawn. */
function unconfirmed_row( $id ) {
	$page = tab_html( array( WPCPM_Student_Registrations_Tab::VIEW_ARG => 'unconfirmed' ) );
	$row  = 1 === preg_match( '#<li class="wpcpm-queue-item" id="wpcpm-sreg-' . (int) $id . '">.*?</li>#s', $page, $found ) ? $found[0] : '';

	return array(
		1 === preg_match( '#<p class="wpcpm-queue-age">(.*?)</p>#', $row, $age ) ? $age[1] : '',
		1 === preg_match( '#<p class="wpcpm-sreg-outcome">(.*?)</p>#', $row, $line ) ? $line[1] : '',
	);
}

/** The line of an unconfirmed registration's row, as the tab draws it. */
function unconfirmed_said( $line ) {
	return '<strong>Not confirmed yet</strong>: ' . $line;
}

/** Whether a registration is still kept. */
function reg_kept( $id ) {
	return null !== WPCPM_Student_Registration::registration( $id );
}

/** A registration the form stored and answered, its post dated as given; answers its ID, the highest so far. */
function sent_form( $at, $email = 'pad@example.org', $name = 'Pădure Înaltă', array $how = array() ) {
	form_submit( confirm_posted( $email, $name ), $how );
	form_answered();

	$id = 0;

	foreach ( $GLOBALS['posts'] as $post ) {
		if ( WPCPM_Student_Registration::POST_TYPE === $post->post_type ) {
			$id = max( $id, (int) $post->ID );
		}
	}

	arrived_at( $id, $at );

	return $id;
}

/** When a registration's link ends, as kept with it; 0 for none. */
function link_end( $id ) {
	$link = get_post_meta( $id, WPCPM_Student_Registration::META_CONFIRM, true );

	return is_array( $link ) && isset( $link['expires'] ) ? (int) $link['expires'] : 0;
}

/** When a registration's post says it arrived, UTC. */
function arrived( $id ) {
	return (int) strtotime( get_post( $id )->post_date_gmt . ' UTC' );
}

/** Whether `purge()` at one time kept a registration, and at a later one deleted it. */
function purged_between( $id, $kept_at, $gone_at ) {
	WPCPM_Student_Registration::purge( $kept_at );
	$kept = reg_kept( $id );
	WPCPM_Student_Registration::purge( $gone_at );

	return array( $kept, reg_kept( $id ) );
}

foreach ( array( 'the setting on' => 'site', 'frozen, the setting off' => 'frozen' ) as $what => $how ) {
	confirm_world( $how );

	$named = array();

	foreach ( WPCPM_Student_Registrations_Tab::views() as $slug => $view ) {
		$named[ $slug ] = array( $view['label'], $view['states'] );
	}

	ck( $what . ': the tab\'s views, Not confirmed yet a filter of its own right after Waiting to be written, listing the unconfirmed alone',
		$named,
		array(
			'all'         => array( 'All', array( 'waiting', 'failed', 'written', 'account', 'already' ) ),
			'waiting'     => array( 'Waiting to be written', array( 'waiting' ) ),
			'unconfirmed' => array( 'Not confirmed yet', array( 'unconfirmed' ) ),
			'failed'      => array( 'Could not be written', array( 'failed' ) ),
			'spam'        => array( 'Spam', array( 'spam' ) ),
		) );
}

confirm_world( 'site' );
$older = unconfirmed_reg( 'held@example.org', true );
$asker = WPCPM_Student_Registration::store( stored_answers( array( 'email' => 'held@example.org' ) ), 'waiting', array(), $consent );

ck( 'an unconfirmed registration of the address holds nothing against a later one: held_for() passes over it',
	array( reg_state( $older ), WPCPM_Student_Registration::held_for( WPCPM_Student_Registration::email_hash( 'held@example.org' ), $asker ) ),
	array( 'unconfirmed', null ) );

// Three forms of one address, the site's time zone moved between the second and the third: on the site's clock the
// third was sent first.
confirm_world( 'site' );
$t0   = time() - 5 * HOUR_IN_SECONDS;
$tok  = str_repeat( 'a1', 32 );
$p    = unconfirmed_reg( 'pad@example.org', false );
$o    = unconfirmed_reg( 'pad@example.org', false );
$q    = unconfirmed_reg( 'pad@example.org', false );

foreach ( array( array( $p, $t0, 9 ), array( $o, $t0 + HOUR_IN_SECONDS, 9 ), array( $q, $t0 + 2 * HOUR_IN_SECONDS, -5 ) ) as $row ) {
	get_post( $row[0] )->post_date_gmt = gmdate( 'Y-m-d H:i:s', $row[1] );
	get_post( $row[0] )->post_date     = gmdate( 'Y-m-d H:i:s', $row[1] + $row[2] * HOUR_IN_SECONDS );
}

update_post_meta( $o, WPCPM_Student_Registration::META_CONFIRM, array( 'hash' => hash( 'sha256', $tok ), 'sent' => $t0 + HOUR_IN_SECONDS, 'expires' => time() + 60 * HOUR_IN_SECONDS ) );
update_post_meta( $o, WPCPM_Student_Registration::META_OUTCOME, array( 'confirm_mail' => 'sent' ) );
$shown = WPCPM_Student_Registration::link_registration( $o, $tok );
$press = confirmed( $o, $tok );

ck( 'the time zone moved between two forms of one address: the link opens on the one sent last, the highest ID, whatever the site\'s clock says, and its press confirms that one, the two before it left as they were',
	array( null !== $shown ? (int) $shown->ID : 0, $press, reg_state( $q ), reg_state( $o ), reg_state( $p ) ),
	array( $q, true, 'written', 'unconfirmed', 'unconfirmed' ) );

// When each kind of unconfirmed registration ends, and the purge seven days after.
$ends = array();

confirm_world( 'site' );
$id                   = sent_form( time() );
$ends['its own link'] = array( link_end( $id ) > 0, purged_between( $id, link_end( $id ) + $keep_for - 1, link_end( $id ) + $keep_for + 1 ) );

confirm_world( 'site' );
sent_form( time() - 10 * HOUR_IN_SECONDS );
$id                                 = sent_form( time() );
$ends['covered by another\'s link'] = array( reg_outcome( $id )['confirm_mail'] ?? null, purged_between( $id, arrived( $id ) + $link_for + $keep_for - 1, arrived( $id ) + $link_for + $keep_for + 1 ) );

confirm_world( 'site' );

for ( $i = 0; $i < WPCPM_Form_Guard::MAIL_PER_DAY; $i++ ) {
	WPCPM_Ceiling::claim( WPCPM_Student_Registration_Process::MAIL_KEY, WPCPM_Form_Guard::MAIL_PER_DAY, DAY_IN_SECONDS );
}

$id                                  = sent_form( time() );
$ends['stopped by the mail ceiling'] = array( reg_outcome( $id )['confirm_mail'] ?? null, purged_between( $id, arrived( $id ) + $link_for + $keep_for - 1, arrived( $id ) + $link_for + $keep_for + 1 ) );

confirm_world( 'site' );
$GLOBALS['mail_fails']          = true;
$id                             = sent_form( time() );
$GLOBALS['mail_fails']          = false;
$ends['its link could not go'] = array( reg_outcome( $id )['confirm_mail'] ?? null, purged_between( $id, arrived( $id ) + $link_for + $keep_for - 1, arrived( $id ) + $link_for + $keep_for + 1 ) );

ck( 'an unconfirmed registration ends at its own link\'s end, or with none at its arrival and 72 hours, and purge() deletes it seven days after: kept a second before, gone a second past',
	$ends,
	array(
		'its own link'                => array( true, array( true, false ) ),
		'covered by another\'s link'  => array( 'covered', array( true, false ) ),
		'stopped by the mail ceiling' => array( 'ceiling', array( true, false ) ),
		'its link could not go'       => array( 'failed', array( true, false ) ),
	) );

// Stopped by the ceiling, then sent its link ten hours later, within its 72 hours: it ends when that link ends.
confirm_world( 'site' );

for ( $i = 0; $i < WPCPM_Form_Guard::MAIL_PER_DAY; $i++ ) {
	WPCPM_Ceiling::claim( WPCPM_Student_Registration_Process::MAIL_KEY, WPCPM_Form_Guard::MAIL_PER_DAY, DAY_IN_SECONDS );
}

$id = sent_form( time() - 10 * HOUR_IN_SECONDS );
WPCPM_Ceiling::for_tests(
	static function () {
		return time() + DAY_IN_SECONDS;
	}
);
$later = WPCPM_Student_Registration_Process::send_confirmation( $id );
WPCPM_Ceiling::for_tests( null );

ck( '   one the ceiling stopped and then sent its link ends when that link ends, not 72 hours after it arrived',
	array( $later, abs( link_end( $id ) - arrived( $id ) - 10 * HOUR_IN_SECONDS - $link_for ) < 5, purged_between( $id, link_end( $id ) + $keep_for - 1, link_end( $id ) + $keep_for + 1 ) ),
	array( 'sent', true, array( true, false ) ) );

// Caught as spam a month ago and put back today, its link not sent: its 72 hours run from the Restore.
confirm_world( 'site' );
$id = sent_form( time() - 30 * DAY_IN_SECONDS, 'pad@example.org', 'Stranger Typed', array( 'honeypot' => 'https://spam.example.test' ) );
confirm_admin();
$GLOBALS['mail_fails'] = true;
tab_press( 'handle_restore', WPCPM_Student_Registrations_Tab::ACTION_RESTORE, $id );
$GLOBALS['mail_fails'] = false;
$restored_at           = arrived( $id );

ck( '   one put back from spam ends 72 hours after the Restore, not after the day its form was sent',
	array( reg_state( $id ), abs( $restored_at - time() ) < 5, (int) get_post_meta( $id, WPCPM_Student_Registration::META_SENT_ON, true ) < time() - 29 * DAY_IN_SECONDS, purged_between( $id, $restored_at + $link_for + $keep_for - 1, $restored_at + $link_for + $keep_for + 1 ) ),
	array( 'unconfirmed', true, true, array( true, false ) ) );

// A link that confirmed a later registration of its address: the used hash it keeps holds back no purge, and the
// registration it confirmed, and one confirmed by its own link, are never deleted by this rule.
confirm_world( 'site' );
$GLOBALS['settings']['application_spam_days']     = 0;
$GLOBALS['settings']['application_rejected_days'] = 0;
$user  = sent_form( time() - HOUR_IN_SECONDS );
$token = confirm_token_sent();
$later = sent_form( time() );
$press = confirmed( $user, $token );
$own   = sent_form( time(), 'own@example.org', 'Own Link' );
$mine  = confirmed( $own, confirm_token_sent() );
$wait  = WPCPM_Student_Registration::store( stored_answers( array( 'email' => 'wait@example.org' ) ), 'waiting', array(), $consent );
arrived_at( $wait, time() - 400 * DAY_IN_SECONDS );
$used = get_post_meta( $user, WPCPM_Student_Registration::META_CONFIRM, true );

ck( '   a link used to confirm a later form of its address: its registration, unconfirmed, keeps the used hash and is deleted seven days after the link\'s end all the same',
	array( $press, reg_state( $user ), reg_state( $later ), is_array( $used ) && isset( $used['used'] ) && ! isset( $used['hash'] ), purged_between( $user, link_end( $user ) + $keep_for - 1, link_end( $user ) + $keep_for + 1 ) ),
	array( true, 'unconfirmed', 'written', true, array( true, false ) ) );

WPCPM_Student_Registration::purge( time() + 4000 * DAY_IN_SECONDS );

ck( '   and a confirmed registration of any age, its link used or another\'s, and a waiting one of any age, are never deleted by it',
	array( $mine, reg_kept( $later ), reg_kept( $own ), reg_state( $own ), reg_kept( $wait ) ),
	array( true, true, true, 'written', true ) );

// The retention settings at 0 keep every other kind for ever; an unconfirmed registration past its seven days goes all the same.
confirm_world( 'site' );
$GLOBALS['settings']['application_spam_days']     = 0;
$GLOBALS['settings']['application_rejected_days'] = 0;
$gone    = unconfirmed_reg( 'gone@example.org', true );
$spam    = WPCPM_Student_Registration::store( stored_answers( array( 'email' => 'spam@example.org' ) ), 'spam', array(), $consent );
$written = WPCPM_Student_Registration::store( stored_answers( array( 'email' => 'done@example.org' ) ), 'waiting', array(), $consent );
WPCPM_Student_Registration::set_state( $written, 'written', array( 'enrollment' => 'enrSITE0000000009' ) );
$waiting = WPCPM_Student_Registration::store( stored_answers( array( 'email' => 'wait@example.org' ) ), 'waiting', array(), $consent );

foreach ( array( $spam, $written, $waiting ) as $aged ) {
	arrived_at( $aged, time() - 4000 * DAY_IN_SECONDS );
	update_post_meta( $aged, WPCPM_Student_Registration::META_QUEUED, time() - 4000 * DAY_IN_SECONDS );
}

update_post_meta( $spam, WPCPM_Student_Registration::META_SETTLED, time() - 4000 * DAY_IN_SECONDS );
update_post_meta( $written, WPCPM_Student_Registration::META_SETTLED, time() - 4000 * DAY_IN_SECONDS );
$count = WPCPM_Student_Registration::purge( link_end( $gone ) + $keep_for + 1 );

ck( 'with the spam and rejected days both 0, the unconfirmed registration past its seven days is still deleted, and nothing else is',
	array( $count, reg_kept( $gone ), reg_kept( $spam ), reg_kept( $written ), reg_kept( $waiting ) ),
	array( 1, false, true, true, true ) );

confirm_world( 'site' );
$gone = unconfirmed_reg( 'gone@example.org', true );
$spam = WPCPM_Student_Registration::store( stored_answers( array( 'email' => 'spam@example.org' ) ), 'spam', array(), $consent );
update_post_meta( $spam, WPCPM_Student_Registration::META_SETTLED, time() - 31 * DAY_IN_SECONDS );

ck( '   with the defaults, the count purge() answers holds the unconfirmed one with the spam past its 30 days',
	array( WPCPM_Student_Registration::purge( link_end( $gone ) + $keep_for + 1 ), reg_kept( $gone ), reg_kept( $spam ) ),
	array( 2, false, false ) );

// The purge reads the unconfirmed oldest first, a batch at a time, never all at once.
confirm_world( 'site' );
$batch = array();

for ( $i = 1; $i <= 30; $i++ ) {
	$batch[] = arrived_at( unconfirmed_reg( 'old' . $i . '@example.org', false ), time() - 20 * DAY_IN_SECONDS );
}

$GLOBALS['posts_asked'] = array();
$count                  = WPCPM_Student_Registration::purge();
$asked                  = $GLOBALS['posts_asked'];
unset( $GLOBALS['posts_asked'] );

ck( 'thirty unconfirmed registrations past their seven days: one purge deletes the thirty, reading them 25 at a time, oldest first',
	array( $count, count( array_filter( array_map( 'reg_kept', $batch ) ) ), unconfirmed_sweeps( $asked ) ),
	array( 30, 0, array( array( 25, 0, 'ASC' ), array( 25, 0, 'ASC' ), array( 1, 0, 'DESC' ), array( 1, 0, 'DESC' ) ) ) );

confirm_world( 'site' );
$batch = array();

for ( $i = 1; $i <= 25; $i++ ) {
	$late = arrived_at( unconfirmed_reg( 'late' . $i . '@example.org', false ), time() - $keep_for - 100 * HOUR_IN_SECONDS );
	update_post_meta( $late, WPCPM_Student_Registration::META_CONFIRM, array( 'hash' => hash( 'sha256', 'late' . $i ), 'sent' => time() - $keep_for - 28 * HOUR_IN_SECONDS, 'expires' => time() - $keep_for + 44 * HOUR_IN_SECONDS ) );
	update_post_meta( $late, WPCPM_Student_Registration::META_OUTCOME, array( 'confirm_mail' => 'sent' ) );
	$batch[] = $late;
}

$past                   = arrived_at( unconfirmed_reg( 'past@example.org', false ), time() - $keep_for - 99 * HOUR_IN_SECONDS );
$recent                 = unconfirmed_reg( 'recent@example.org', false );
$GLOBALS['posts_asked'] = array();
$count                  = WPCPM_Student_Registration::purge();
$asked                  = $GLOBALS['posts_asked'];
unset( $GLOBALS['posts_asked'] );

ck( '   25 old ones whose links were sent late and still count their days, then one past them: the next batch reads past those kept, deletes that one, and stops at the first that arrived too lately to be past its days',
	array( $count, count( array_filter( array_map( 'reg_kept', $batch ) ) ), reg_kept( $past ), reg_kept( $recent ), unconfirmed_sweeps( $asked ) ),
	array( 1, 25, false, true, array( array( 25, 0, 'ASC' ), array( 25, 25, 'ASC' ) ) ) );

// What each row says will happen to it: the two covered cases from one address. Sent in this order: a stranger's form
// caught as spam (put back later), the person's own with its link, and a form sent again, covered.
confirm_world( 'site' );
$caught_at = time() - 2 * DAY_IN_SECONDS;
$stranger  = sent_form( $caught_at, 'pad@example.org', 'Stranger Typed', array( 'honeypot' => 'https://spam.example.test', 'ip' => '203.0.113.70' ) );
$linked    = sent_form( time() - 2 * HOUR_IN_SECONDS, 'pad@example.org', 'Pădure Înaltă', array( 'ip' => '198.51.100.71' ) );
$again     = sent_form( time() - HOUR_IN_SECONDS, 'pad@example.org', 'Pad Again', array( 'ip' => '198.51.100.72' ) );
confirm_admin();
tab_press( 'handle_restore', WPCPM_Student_Registrations_Tab::ACTION_RESTORE, $stranger );
$flash = tab_flashed();
$back  = arrived( $stranger );

ck( 'the rows of one address: the one sent last, covered, says the link works until it ends; the one that holds the link and the one put back say a later registration replaces it, each with the day it is deleted',
	array( $flash, reg_outcome( $again )['confirm_mail'] ?? null, unconfirmed_row( $again )[1], unconfirmed_row( $linked )[1], unconfirmed_row( $stranger )[1] ),
	array(
		'sreg-link-superseded',
		'covered',
		unconfirmed_said( 'The link in the email works until ' . tab_day( link_end( $linked ) ) . '.' ),
		unconfirmed_said( 'A registration sent later from this address replaces this one, so this one cannot be confirmed. It is deleted on ' . tab_day( link_end( $linked ) + $keep_for ) . '.' ),
		unconfirmed_said( 'A registration sent later from this address replaces this one, so this one cannot be confirmed. It is deleted on ' . tab_day( $back + $link_for + $keep_for ) . '.' ),
	) );
ck( '   each row dated when its form was sent: the one put back by the day it came, not the day of its Restore',
	array( unconfirmed_row( $stranger )[0], unconfirmed_row( $again )[0] ),
	array( tab_day( $caught_at ) . ' Example University', tab_day( arrived( $again ) ) . ' Example University' ) );

$draw = tab_html( array( WPCPM_Student_Registrations_Tab::VIEW_ARG => 'unconfirmed' ) );

ck( '   listed under Not confirmed yet alone, newest first, with no press',
	array( preg_match_all( '#<li class="wpcpm-queue-item" id="wpcpm-sreg-(\d+)">#', $draw, $found ) ? array_map( 'intval', $found[1] ) : array(), substr_count( $draw, '<form' ), false !== strpos( $draw, 'Not confirmed yet <span class="count">(3)</span>' ) ),
	array( array( $stranger, $again, $linked ), 0, true ) );

// Its link's three days past.
$ended_at = time() - HOUR_IN_SECONDS;
arrived_at( $linked, $ended_at - $link_for );
update_post_meta( $linked, WPCPM_Student_Registration::META_CONFIRM, array( 'hash' => hash( 'sha256', 'ended' ), 'sent' => $ended_at - $link_for, 'expires' => $ended_at ) );

ck( '   once its link has ended a row says when, and the day it is deleted',
	unconfirmed_row( $linked )[1],
	unconfirmed_said( 'The link ended on ' . tab_day( $ended_at ) . '; this registration is deleted on ' . tab_day( $ended_at + $keep_for ) . '.' ) );

// The covering link ended before the covered one's own 72 hours: what would have confirmed it is gone.
confirm_world( 'site' );
$holder   = sent_form( time() - 70 * HOUR_IN_SECONDS );
$covered  = sent_form( time() - 20 * HOUR_IN_SECONDS, 'pad@example.org', 'Pad Again', array( 'ip' => '198.51.100.73' ) );
$ended_at = time() - HOUR_IN_SECONDS;
update_post_meta( $holder, WPCPM_Student_Registration::META_CONFIRM, array_merge( (array) get_post_meta( $holder, WPCPM_Student_Registration::META_CONFIRM, true ), array( 'expires' => $ended_at ) ) );
update_post_meta( $covered, WPCPM_Student_Registration::META_OUTCOME, array( 'confirm_mail' => 'covered', 'covered_until' => $ended_at ) );
confirm_admin();

ck( '   covered by a link that has since ended, within its own 72 hours: the link ended on that link\'s day, and it is deleted seven days after its own',
	array( reg_outcome( $covered )['confirm_mail'] ?? null, unconfirmed_row( $covered )[1] ),
	array( 'covered', unconfirmed_said( 'The link ended on ' . tab_day( $ended_at ) . '; this registration is deleted on ' . tab_day( arrived( $covered ) + $link_for + $keep_for ) . '.' ) ) );

// Past its own 72 hours, but the address's registration sent last while an older one's link, sent late, still works:
// that link confirms it.
confirm_world( 'site' );
$late_link = unconfirmed_reg( 'pad@example.org', true );
$past_own  = arrived_at( unconfirmed_reg( 'pad@example.org', false ), time() - $link_for - HOUR_IN_SECONDS );
update_post_meta( $past_own, WPCPM_Student_Registration::META_OUTCOME, array( 'confirm_mail' => 'covered' ) );
confirm_admin();

ck( '   past its own 72 hours but sent last while a link of the address works: the link works until it ends, since it confirms this one',
	array( unconfirmed_row( $past_own )[1], unconfirmed_row( $late_link )[1] ),
	array(
		unconfirmed_said( 'The link in the email works until ' . tab_day( link_end( $late_link ) ) . '.' ),
		unconfirmed_said( 'A registration sent later from this address replaces this one, so this one cannot be confirmed. It is deleted on ' . tab_day( link_end( $late_link ) + $keep_for ) . '.' ),
	) );

$lines = array();

confirm_world( 'site' );

for ( $i = 0; $i < WPCPM_Form_Guard::MAIL_PER_DAY; $i++ ) {
	WPCPM_Ceiling::claim( WPCPM_Student_Registration_Process::MAIL_KEY, WPCPM_Form_Guard::MAIL_PER_DAY, DAY_IN_SECONDS );
}

$id         = sent_form( time() - 5 * HOUR_IN_SECONDS );
$ceiling_at = arrived( $id );
confirm_admin();
$lines['stopped by the mail ceiling'] = unconfirmed_row( $id )[1];

confirm_world( 'site' );
$GLOBALS['mail_fails'] = true;
$id                    = sent_form( time() - 5 * HOUR_IN_SECONDS );
$GLOBALS['mail_fails'] = false;
$failed_at             = arrived( $id );
confirm_admin();
$lines['its link could not go'] = unconfirmed_row( $id )[1];

confirm_world( 'site' );
form_submit( confirm_posted() );
$GLOBALS['mail_dies']   = true;
$lines['the send died'] = 'lived';

try {
	form_answered();
} catch ( WPCPM_Test_Mail_Died $e ) {
	$lines['the send died'] = 'died';
}

$GLOBALS['mail_dies'] = false;
$id                   = form_only() ? form_only()->ID : 0;
arrived_at( $id, time() - 5 * HOUR_IN_SECONDS );
$died_end = link_end( $id );
confirm_admin();
$lines['the send died'] .= ': ' . unconfirmed_row( $id )[1];

ck( '   the ceiling\'s says the hourly run tries again until its 72 hours end; one whose link could not go, or whose send died with nothing kept, says it cannot be confirmed, when it is deleted, and that the student can send the form again',
	$lines,
	array(
		'stopped by the mail ceiling' => unconfirmed_said( 'The email with the link is not sent yet. The site tries again every hour until ' . tab_day( $ceiling_at + $link_for ) . '.' ),
		'its link could not go'       => unconfirmed_said( 'The email with the link could not be sent, so this registration cannot be confirmed. It is deleted on ' . tab_day( $failed_at + $link_for + $keep_for ) . '. The student can send the form again.' ),
		'the send died'               => 'died: ' . unconfirmed_said( 'The email with the link could not be sent, so this registration cannot be confirmed. It is deleted on ' . tab_day( $died_end + $keep_for ) . '. The student can send the form again.' ),
	) );

confirm_world( 'off' );
$GLOBALS['posts_asked'] = array();
WPCPM_Student_Registration::purge( time() + 4000 * DAY_IN_SECONDS );
$asked = $GLOBALS['posts_asked'];
unset( $GLOBALS['posts_asked'] );

ck( 'off and not frozen: the tab keeps its four views, and purge() asks for no unconfirmed registration',
	array( array_keys( WPCPM_Student_Registrations_Tab::views() ), unconfirmed_sweeps( $asked ) ),
	array( array( 'all', 'waiting', 'failed', 'spam' ), array() ) );

$GLOBALS['settings']['people_on_site'] = false;
WPCPM_Student_Registration_Form::for_tests( 'form_finish_answer' );
record_freeze( false );


// An older registration never receives a link once another unconfirmed form replaces it.
function fill_confirmation_ceiling() {
	for ( $i = 0; $i < WPCPM_Form_Guard::MAIL_PER_DAY; $i++ ) {
		WPCPM_Ceiling::claim( WPCPM_Student_Registration_Process::MAIL_KEY, WPCPM_Form_Guard::MAIL_PER_DAY, DAY_IN_SECONDS );
	}
}
function replaced_row( $id ) {
	return unconfirmed_said( 'A registration sent later from this address replaces this one, so this one cannot be confirmed. It is deleted on ' . tab_day( arrived( $id ) + 72 * HOUR_IN_SECONDS + 7 * DAY_IN_SECONDS ) . '.' );
}
foreach ( array( 'failed later form', 'ended later form', 'full ceiling' ) as $case ) {
	confirm_world( 'site' );
	$older = sent_form( time() - 30 * DAY_IN_SECONDS, 'pad@example.org', 'Pad Earlier', array( 'honeypot' => 'https://spam.example.org' ) );
	$GLOBALS['mail_fails'] = true;
	$later = sent_form( time() - ( 'ended later form' === $case ? 20 * DAY_IN_SECONDS : 2 * HOUR_IN_SECONDS ) );
	$GLOBALS['mail_fails'] = false;
	if ( 'full ceiling' === $case ) {
		fill_confirmation_ceiling();
	}
	confirm_admin();
	$GLOBALS['mail'] = array();
	tab_press( 'handle_restore', WPCPM_Student_Registrations_Tab::ACTION_RESTORE, $older );
	ck( 'Restore with ' . $case . ': the earlier form is superseded, no email or token, and the row says replaced',
		array( tab_flashed(), reg_outcome( $older )['confirm_mail'] ?? '', count( confirm_mails() ), get_post_meta( $older, WPCPM_Student_Registration::META_CONFIRM, true ), unconfirmed_row( $older )[1] ),
		array( 'sreg-link-superseded', 'superseded', 0, '', replaced_row( $older ) ) );
	if ( 'ended later form' === $case ) {
		$n = WPCPM_Student_Registration::purge();
		ck( 'the ended later form is purged and the restored one holds no link that could change targets',
			array( $n, reg_kept( $later ), reg_kept( $older ), link_end( $older ), count( confirm_mails() ) ),
			array( 1, false, true, 0, 0 ) );
	}
	WPCPM_Ceiling::for_tests( static function () { return time() + DAY_IN_SECONDS; } );
	WPCPM_Student_Registration_Process::run_hourly( time() + HOUR_IN_SECONDS );
	WPCPM_Ceiling::for_tests( null );
	ck( 'the hourly retry after Restore with ' . $case . ' never sends the replaced form a link',
		array( count( confirm_mails() ), reg_outcome( $older )['confirm_mail'] ?? '', link_end( $older ) ),
		array( 0, 'superseded', 0 ) );
}

// A ceiling retry and a busy retry reach the same decision without Restore.
foreach ( array( 'ceiling', 'busy' ) as $case ) {
	confirm_world( 'site' );
	if ( 'ceiling' === $case ) {
		fill_confirmation_ceiling();
	} else {
		$lock = WPCPM_Student_Registration::lock_name( 'pad@example.org' );
		$held = WPCPM_Lock::take( $lock, WPCPM_Student_Registration::LOCK_TTL );
	}
	$older = sent_form( time() - 3 * HOUR_IN_SECONDS );
	if ( 'busy' === $case ) {
		WPCPM_Lock::release( $lock, $held );
	}
	WPCPM_Ceiling::for_tests( static function () { return time() + DAY_IN_SECONDS; } );
	$GLOBALS['mail_fails'] = true;
	sent_form( time() - 2 * HOUR_IN_SECONDS, 'pad@example.org', 'Pad Later' );
	$GLOBALS['mail_fails'] = false;
	$GLOBALS['mail'] = array();
	WPCPM_Student_Registration_Process::run_hourly( time() + HOUR_IN_SECONDS );
	WPCPM_Ceiling::for_tests( null );
	confirm_admin();
	ck( 'the ' . $case . ' retry records superseded and draws the replaced row without sending a link',
		array( count( confirm_mails() ), reg_outcome( $older )['confirm_mail'] ?? '', link_end( $older ), unconfirmed_row( $older )[1] ),
		array( 0, 'superseded', 0, replaced_row( $older ) ) );
}

// A later confirmed form holds no link against an earlier restored form.
confirm_world( 'site' );
$older = sent_form( time() - 3 * DAY_IN_SECONDS, 'pad@example.org', 'Pad Earlier', array( 'honeypot' => 'https://spam.example.org' ) );
$later = sent_form( time() - 2 * DAY_IN_SECONDS );
confirmed( $later, confirm_token_sent() );
fill_confirmation_ceiling();
confirm_admin();
tab_press( 'handle_restore', WPCPM_Student_Registrations_Tab::ACTION_RESTORE, $older );
ck( 'a later written form leaves the restored form owed a link, with the later notice and unsent row',
	array( tab_flashed(), unconfirmed_row( $older )[1] ),
	array( 'sreg-link-later', unconfirmed_said( 'The email with the link is not sent yet. The site tries again every hour until ' . tab_day( arrived( $older ) + 72 * HOUR_IN_SECONDS ) . '.' ) ) );
WPCPM_Ceiling::for_tests( static function () { return time() + DAY_IN_SECONDS; } );
$GLOBALS['mail'] = array();
WPCPM_Student_Registration_Process::run_hourly( time() + HOUR_IN_SECONDS );
WPCPM_Ceiling::for_tests( null );
$answer = confirmed( $older, confirm_token_sent() );
ck( 'the next hour sends the restored form its own usable link and files it under the written form',
	array( count( confirm_mails() ), $answer, reg_state( $older ), (int) get_post_meta( $older, WPCPM_Student_Registration::META_FIRST, true ) ),
	array( 1, true, 'already', $later ) );

confirm_world( 'site' );
$holder = sent_form( time() - 2 * HOUR_IN_SECONDS );
$token = confirm_token_sent();
$later = sent_form( time() - HOUR_IN_SECONDS );
confirmed( $holder, $token );
confirm_admin();
ck( 'a used link whose press confirmed a later form draws the replaced row',
	unconfirmed_row( $holder )[1],
	unconfirmed_said( 'A registration sent later from this address replaces this one, so this one cannot be confirmed. It is deleted on ' . tab_day( link_end( $holder ) + 7 * DAY_IN_SECONDS ) . '.' ) );

// Covering and own deadlines remain distinct even after both have passed.
confirm_world( 'site' );
$at = time() - 12 * DAY_IN_SECONDS;
$holder = arrived_at( unconfirmed_reg( 'pad@example.org', true ), $at );
$end = $at + 72 * HOUR_IN_SECONDS;
update_post_meta( $holder, WPCPM_Student_Registration::META_CONFIRM, array( 'hash' => hash( 'sha256', 'ended' ), 'expires' => $end ) );
$covered = arrived_at( unconfirmed_reg( 'pad@example.org', false ), $at + 71 * HOUR_IN_SECONDS );
update_post_meta( $covered, WPCPM_Student_Registration::META_OUTCOME, array( 'confirm_mail' => 'covered' ) );
confirm_admin();
ck( 'past its own end a covered row still names the covering link deadline and its own deletion day',
	unconfirmed_row( $covered )[1],
	unconfirmed_said( 'The link ended on ' . tab_day( $end ) . '; this registration is deleted on ' . tab_day( arrived( $covered ) + 72 * HOUR_IN_SECONDS + 7 * DAY_IN_SECONDS ) . '.' ) );

foreach ( array( 'failed', 'ceiling' ) as $case ) {
	confirm_world( 'site' );
	if ( 'failed' === $case ) {
		$GLOBALS['mail_fails'] = true;
	} else {
		fill_confirmation_ceiling();
	}
	$id = sent_form( time() - 4 * DAY_IN_SECONDS );
	$GLOBALS['mail_fails'] = false;
	confirm_admin();
	$end = arrived( $id ) + 72 * HOUR_IN_SECONDS;
	ck( 'an ended ' . $case . ' form with no token says it was not confirmed by its deadline',
		array( get_post_meta( $id, WPCPM_Student_Registration::META_CONFIRM, true ), unconfirmed_row( $id )[1] ),
		array( '', unconfirmed_said( 'It was not confirmed by ' . tab_day( $end ) . '; this registration is deleted on ' . tab_day( $end + 7 * DAY_IN_SECONDS ) . '.' ) ) );
}

confirm_world( 'site' );
$id = sent_form( time() - 2 * HOUR_IN_SECONDS );
sent_form( time() - HOUR_IN_SECONDS, 'pad@example.org', 'Pad Spam', array( 'honeypot' => 'https://spam.example.org' ) );
confirm_admin();
ck( 'a later spam form does not replace the row whose link still works',
	unconfirmed_row( $id )[1],
	unconfirmed_said( 'The link in the email works until ' . tab_day( link_end( $id ) ) . '.' ) );

confirm_world( 'site' );
$holder = sent_form( time() - 3 * HOUR_IN_SECONDS );
$middle = sent_form( time() - 2 * HOUR_IN_SECONDS, 'pad@example.org', 'Pad Middle', array( 'honeypot' => 'https://spam.example.org' ) );
sent_form( time() - HOUR_IN_SECONDS );
confirm_admin();
tab_press( 'handle_restore', WPCPM_Student_Registrations_Tab::ACTION_RESTORE, $middle );
ck( 'Restore between an earlier link holder and a later covered form uses the replacement notice',
	WPCPM_Student_Registrations_Tab::messages()[ tab_flashed() ] ?? null,
	array( 'warning', 'The registration is put back, not confirmed: a registration from the same address sent after this one replaces it, so this one is sent no link and cannot be confirmed.' ) );

function observe_unconfirmed_marker() {
	$GLOBALS['after_write']['wpcpm_sreg_unconfirmed'] = static function () {
		$id = max( array_keys( $GLOBALS['posts'] ) );
		$GLOBALS['option_state']['wpcpm_sreg_unconfirmed'] = get_post_meta( $id, WPCPM_Student_Registration::META_STATE, true );
	};
}

// The option is written after the state, including when a spam form is restored.
$marker = 'wpcpm_sreg_unconfirmed';
confirm_world( 'site' );
observe_unconfirmed_marker();
$id = unconfirmed_reg( 'leftover@example.org', false );
ck( 'storing an unconfirmed form sets the autoloaded marker after its state',
	array( get_option( $marker, false ), $GLOBALS['option_autoload'][ $marker ] ?? null, $GLOBALS['option_state'][ $marker ] ?? null ),
	array( true, true, 'unconfirmed' ) );
$GLOBALS['settings']['people_on_site'] = false;
confirm_admin();
ck( 'with confirmation off a leftover stays listed under Not confirmed yet',
	array( array_keys( WPCPM_Student_Registrations_Tab::views() ), false !== strpos( unconfirmed_row( $id )[1], 'The email with the link could not be sent' ) ),
	array( array( 'all', 'waiting', 'unconfirmed', 'failed', 'spam' ), true ) );
$GLOBALS['mail'] = array();
WPCPM_Student_Registration_Process::run_hourly( time() + HOUR_IN_SECONDS );
ck( 'with confirmation off an owed leftover sends no email', count( confirm_mails() ), 0 );
$count = WPCPM_Student_Registration::purge( arrived( $id ) + 10 * DAY_IN_SECONDS + 1 );
ck( 'with confirmation off the leftover is swept at its date and the empty marker is removed',
	array( $count, reg_kept( $id ), get_option( $marker, false ), array_keys( WPCPM_Student_Registrations_Tab::views() ) ),
	array( 1, false, false, array( 'all', 'waiting', 'failed', 'spam' ) ) );

confirm_world( 'site' );
$id = sent_form( time(), 'restored@example.org', 'Pad Restored', array( 'honeypot' => 'https://spam.example.org' ) );
delete_option( $marker );
observe_unconfirmed_marker();
WPCPM_Student_Registration::requeue( $id );
ck( 'restoring a spam form sets the autoloaded marker after its unconfirmed state',
	array( get_option( $marker, false ), $GLOBALS['option_autoload'][ $marker ] ?? null, $GLOBALS['option_state'][ $marker ] ?? null ),
	array( true, true, 'unconfirmed' ) );

confirm_world( 'site' );
update_option( $marker, true, true );
$GLOBALS['filtered']['get_posts_result'] = static function ( $rows, $args ) {
	foreach ( $args['meta_query'] ?? array() as $clause ) {
		if ( WPCPM_Student_Registration::META_STATE === ( $clause['key'] ?? '' ) && in_array( 'unconfirmed', (array) ( $clause['value'] ?? array() ), true ) && 1 === ( $args['numberposts'] ?? 0 ) && ! $rows ) {
			unset( $GLOBALS['filtered']['get_posts_result'] );
			$GLOBALS['appeared'] = unconfirmed_reg( 'appeared@example.org', false );
			break;
		}
	}
	return $rows;
};
WPCPM_Student_Registration::purge();
unset( $GLOBALS['filtered']['get_posts_result'] );
$GLOBALS['settings']['people_on_site'] = false;
ck( 'a form stored after the empty read keeps the marker and remains visible with confirmation off',
	array( isset( $GLOBALS['appeared'] ) && reg_kept( $GLOBALS['appeared'] ), get_option( $marker, false ), isset( WPCPM_Student_Registrations_Tab::views()['unconfirmed'] ) ),
	array( true, true, true ) );

confirm_world( 'site' );
$id = sent_form( time() );
$link = confirm_link_sent();
$GLOBALS['settings']['people_on_site'] = false;
$GLOBALS['sent'] = array();
$before = count( $GLOBALS['enr_inserts'] );
$page = form_link_page( $link );
$press = form_press_link( page_fields( $page['html'] ) );
ck( 'pressing a valid link with confirmation off confirms into waiting without making an enrollment',
	array( $press['outcome'], reg_state( $id ), reg_outcome( $id )['tries'], count( $GLOBALS['sent'] ), count( $GLOBALS['enr_inserts'] ) - $before ),
	array( 'confirmed', 'waiting', 1, 1, 0 ) );

// A truthy deletion filter may keep every row; the sweep must advance past them.
confirm_world( 'site' );
$kept = array();
for ( $i = 0; $i < 26; $i++ ) {
	$kept[] = arrived_at( unconfirmed_reg( 'kept' . $i . '@example.org', false ), time() - 20 * DAY_IN_SECONDS );
}
$queries = 0;
$GLOBALS['filtered']['pre_delete_post'] = static function () { return true; };
$GLOBALS['filtered']['get_posts_result'] = static function ( $rows, $args ) use ( &$queries ) {
	if ( 25 === ( $args['numberposts'] ?? 0 ) && ++$queries > 4 ) {
		throw new RuntimeException( 'The sweep repeated its batch.' );
	}
	return $rows;
};
$count = 'repeated';
try {
	$count = WPCPM_Student_Registration::purge();
} catch ( RuntimeException $e ) {
	// The bounded stand-in makes a repeated batch observable without hanging the suite.
}
unset( $GLOBALS['filtered']['pre_delete_post'], $GLOBALS['filtered']['get_posts_result'] );
ck( 'a truthy pre_delete_post filter keeps its rows, counts none purged, and ends after two batches',
	array( $count, count( array_filter( array_map( 'reg_kept', $kept ) ) ), $queries, get_option( $marker, false ) ),
	array( 0, 26, 2, true ) );

// The editor's draw comes last: the constant it defines turns every later draw of the page into the editor's.
echo "\n--- The editor's draw ---\n";

form_world();
define( 'REST_REQUEST', true );
$preview = WPCPM_Student_Registration_Form::render();

ck( 'in the editor the block is a static summary of the questions, with no form, no nonce and no token',
	array( false !== strpos( $preview, 'wpcpm-application--preview' ), false !== strpos( $preview, '<form' ), false !== strpos( $preview, 'nonce' ), false !== strpos( $preview, 'Full Name' ), false !== strpos( $preview, 'Privacy Policy Compliance' ) ),
	array( true, false, false, true, true ) );

$GLOBALS['settings']['student_registrations_enabled'] = false;

ck( 'and with the form closed the editor reads why', WPCPM_Student_Registration_Form::render(), '<div class="wpcpm-application"><p class="wpcpm-application__notice">' . esc_html( $closed['the switch off'][1] ) . '</p></div>' );

// Completed forms arriving during selection must be published before the holder commits.
foreach ( array( 'submit', 'restore' ) as $arrival ) {
	confirm_world( 'site' );
	$id = 'restore' === $arrival ? sent_form( time(), 'locked@example.org', 'Lock answers', array( 'honeypot' => 'spam' ) ) : 0;
	$GLOBALS['publication_held'] = false;
	$GLOBALS['after_write'][ WPCPM_Student_Registration::OPT_UNCONFIRMED ] = static function () {
		$GLOBALS['publication_held'] = WPCPM_Lock::until( WPCPM_Student_Registration::lock_name( 'locked@example.org' ) ) > time();
	};
	if ( 'restore' === $arrival ) {
		WPCPM_Student_Registration::requeue( $id );
	} else {
		sent_form( time(), 'locked@example.org', 'Lock answers' );
	}
	ck( $arrival . ': publication holds the same address lock as the sender and confirmation', $GLOBALS['publication_held'], true );
}

foreach ( array( 'press', 'send' ) as $during ) {
	confirm_world( 'site' );
	$older = 'press' === $during ? sent_form( time(), 'pad@example.org', 'Old answers' ) : unconfirmed_reg( 'pad@example.org', false );
	$token = confirm_token_sent();
	$GLOBALS['filtered']['get_posts_result'] = static function ( $rows, $args ) {
		if ( 1 === ( $args['numberposts'] ?? 0 ) && array( 'ID' => 'DESC' ) === ( $args['orderby'] ?? array() ) ) {
			unset( $GLOBALS['filtered']['get_posts_result'] );
			$GLOBALS['arriving_form'] = sent_form( time(), 'pad@example.org', 'Corrected answers' );
			$GLOBALS['arriving_state'] = reg_state( $GLOBALS['arriving_form'] );
		}
		return $rows;
	};
	$result = 'press' === $during ? WPCPM_Student_Registration::confirm( $older, $token, time(), $older ) : WPCPM_Student_Registration_Process::send_confirmation( $older );
	$later = $GLOBALS['arriving_form'];
	ck( $during . ': the complete concurrent form stays unpublished until the address holder takes it',
		$GLOBALS['arriving_state'], 'publishing' );
	ck( $during . ': selection yields to the later completed form without confirming or sending the older one',
		array( is_wp_error( $result ) ? $result->get_error_code() : $result, reg_state( $older ), count( confirm_mails() ), $GLOBALS['enr_inserts'] ),
		array( 'press' === $during ? 'wpcpm_sreg_newer' : 'superseded', 'unconfirmed', 'press' === $during ? 1 : 0, array() ) );
	if ( 'press' === $during ) {
		ck( 'an interrupted press withdraws its stale token without recording a successful confirmation or moving its deadline',
			array( WPCPM_Student_Registration::link_used( $older, $token ), WPCPM_Student_Registration::link_registration( $older, $token ), link_end( $older ) > time(), reg_outcome( $older )['confirm_mail'] ?? '' ),
			array( false, null, true, 'superseded' ) );
	}
	WPCPM_Student_Registration_Process::run_hourly();
	ck( $during . ': the later form receives its own link and its press files the corrected answers',
		array( reg_outcome( $later )['confirm_mail'] ?? '', confirmed( $later, confirm_token_sent() ), reg_state( $later ), inserted_fields()['name'] ?? '' ),
		array( 'sent', true, 'written', 'Corrected answers' ) );
}

foreach ( array( 'submit', 'restore' ) as $arrival ) {
	confirm_world( 'site' );
	$id = 'restore' === $arrival ? sent_form( time(), 'held@example.org', 'Held answers', array( 'honeypot' => 'spam' ) ) : 0;
	$lock = WPCPM_Student_Registration::lock_name( 'held@example.org' );
	$held = WPCPM_Lock::take( $lock, WPCPM_Student_Registration::LOCK_TTL );
	if ( 'restore' === $arrival ) {
		confirm_admin();
		tab_press( 'handle_restore', WPCPM_Student_Registrations_Tab::ACTION_RESTORE, $id );
	} else {
		$id = sent_form( time(), 'held@example.org', 'Held answers' );
	}
	$last = WPCPM_Student_Registration::sent_last( WPCPM_Student_Registration::email_hash( 'held@example.org' ) );
	ck( $arrival . ': a held lock preserves all answers without publishing a link candidate',
		array( reg_state( $id ), WPCPM_Student_Registration::fields_of( get_post( $id ) )['name'] ?? '', null === $last, count( confirm_mails() ), 'restore' === $arrival ? tab_flashed() : 'sreg-link-later' ),
		array( 'publishing', 'Held answers', true, 0, 'sreg-link-later' ) );
	WPCPM_Lock::release( $lock, $held );
	WPCPM_Student_Registration_Process::run_hourly();
	ck( $arrival . ': the next hourly run publishes the preserved form and sends a usable link',
		array( reg_state( $id ), reg_outcome( $id )['confirm_mail'] ?? '', count( confirm_mails() ), confirmed( $id, confirm_token_sent() ), inserted_fields()['name'] ?? '' ),
		array( 'unconfirmed', 'sent', 1, true, 'Held answers' ) );
}

confirm_world( 'site' );
$lock = WPCPM_Student_Registration::lock_name( 'left-pending@example.org' );
$held = WPCPM_Lock::take( $lock, WPCPM_Student_Registration::LOCK_TTL );
$id = sent_form( time(), 'left-pending@example.org', 'Pending answers' );
$GLOBALS['settings']['people_on_site'] = false;
WPCPM_Student_Registration_Process::run_hourly();
$kept_marker = get_option( WPCPM_Student_Registration::OPT_UNCONFIRMED, false );
WPCPM_Lock::release( $lock, $held );
WPCPM_Student_Registration_Process::run_hourly();
ck( 'with confirmation off a busy pending form keeps its marker and is later published without sending',
	array( $kept_marker, reg_state( $id ), count( confirm_mails() ), reg_kept( $id ) ),
	array( true, 'unconfirmed', 0, true ) );
WPCPM_Student_Registration::purge( arrived( $id ) + 10 * DAY_IN_SECONDS + 1 );
ck( 'the recovered pending form still expires from its own arrival', reg_kept( $id ), false );

// A covered form keeps the actual link deadline beyond the holder's retention.
confirm_world( 'site' );
$base = time() - 11 * DAY_IN_SECONDS;
$holder = arrived_at( unconfirmed_reg( 'legacy@example.org', true ), $base );
$end = $base + 72 * HOUR_IN_SECONDS;
update_post_meta( $holder, WPCPM_Student_Registration::META_CONFIRM, array( 'hash' => hash( 'sha256', 'expired' ), 'sent' => $base, 'expires' => $end ) );
$covered = arrived_at( unconfirmed_reg( 'legacy@example.org', false ), $base + 48 * HOUR_IN_SECONDS );
update_post_meta( $covered, WPCPM_Student_Registration::META_OUTCOME, array( 'confirm_mail' => 'covered' ) );
confirm_admin();
WPCPM_Student_Registration::purge();
ck( 'purging the holder preserves a missing covering deadline for an older covered row',
	array( reg_kept( $holder ), reg_kept( $covered ), unconfirmed_row( $covered )[1] ),
	array( false, true, unconfirmed_said( 'The link ended on ' . tab_day( $end ) . '; this registration is deleted on ' . tab_day( $base + 12 * DAY_IN_SECONDS ) . '.' ) ) );

confirm_world( 'site' );
$holder = sent_form( time(), 'covered@example.org', 'Link holder' );
$covered = sent_form( time(), 'covered@example.org', 'Covered answers' );
$base = time() - 11 * DAY_IN_SECONDS;
$end = $base + 72 * HOUR_IN_SECONDS;
$link = get_post_meta( $holder, WPCPM_Student_Registration::META_CONFIRM, true );
$original_end = $link['expires'];
$link['sent'] = $base;
$link['expires'] = $end;
update_post_meta( $holder, WPCPM_Student_Registration::META_CONFIRM, $link );
arrived_at( $holder, $base );
arrived_at( $covered, $base + 48 * HOUR_IN_SECONDS );
// Move the kept deadline with the fixture's clock, if it was recorded by the sender.
$outcome = reg_outcome( $covered );
ck( 'the covering deadline is saved when covered is recorded', $outcome['covered_until'] ?? 0, $original_end );
if ( isset( $outcome['covered_until'] ) ) {
	$outcome['covered_until'] = $end;
	update_post_meta( $covered, WPCPM_Student_Registration::META_OUTCOME, $outcome );
}
confirm_admin();
$purged = WPCPM_Student_Registration::purge();
ck( 'the covered sentence keeps its link deadline after the holder is purged and keeps its own retention',
	array( $purged, reg_kept( $holder ), reg_kept( $covered ), unconfirmed_row( $covered )[1], get_post_meta( $covered, WPCPM_Student_Registration::META_CONFIRM, true ) ),
	array( 1, false, true, unconfirmed_said( 'The link ended on ' . tab_day( $end ) . '; this registration is deleted on ' . tab_day( $base + 12 * DAY_IN_SECONDS ) . '.' ), '' ) );

// A late link's deadline can follow this form's own deadline without extending its retention.
$outcome['covered_until'] = $base + 6 * DAY_IN_SECONDS;
update_post_meta( $covered, WPCPM_Student_Registration::META_OUTCOME, $outcome );
ck( 'a saved covering deadline after the form deadline is shown exactly without moving deletion',
	unconfirmed_row( $covered )[1],
	unconfirmed_said( 'The link ended on ' . tab_day( $base + 6 * DAY_IN_SECONDS ) . '; this registration is deleted on ' . tab_day( $base + 12 * DAY_IN_SECONDS ) . '.' ) );

// Concurrent Restore serialization: two Restores of one registration cannot both prepare it.
confirm_world( 'site' );
$id = sent_form( time(), 'restore-race@example.org', 'Restored answers', array( 'honeypot' => 'spam' ) );
$GLOBALS['inner_restored'] = null;
$GLOBALS['inner_send']     = null;
$GLOBALS['meta_snapshot']  = static function ( $read_id, $key, $value ) use ( $id ) {
	if ( (int) $read_id === $id && WPCPM_Student_Registration::META_STATE === $key && 'spam' === $value ) {
		unset( $GLOBALS['meta_snapshot'] );
		$GLOBALS['inner_restored'] = WPCPM_Student_Registration::requeue( $id );
		$GLOBALS['inner_send']     = WPCPM_Student_Registration_Process::send_confirmation( $id );
	}
};
$outer      = WPCPM_Student_Registration::requeue( $id );
$outer_send = WPCPM_Student_Registration_Process::send_confirmation( $id );
$sent_token = confirm_token_sent();
unset( $GLOBALS['meta_snapshot'] );
ck( 'concurrent Restore sends one valid link and blocks the overlapping Restore',
	array( $GLOBALS['inner_restored'], $GLOBALS['inner_send'], $outer, $outer_send, count( confirm_mails() ), null !== WPCPM_Student_Registration::link_registration( $id, $sent_token ) ),
	array( false, 'skipped', true, 'sent', 1, true ) );

confirm_world( 'site' );
$id = sent_form( time(), 'restore-confirm@example.org', 'Restored answers', array( 'honeypot' => 'spam' ) );
$GLOBALS['inner_restored']  = null;
$GLOBALS['inner_confirmed'] = null;
$GLOBALS['meta_snapshot']   = static function ( $read_id, $key, $value ) use ( $id ) {
	if ( (int) $read_id === $id && WPCPM_Student_Registration::META_STATE === $key && 'spam' === $value ) {
		unset( $GLOBALS['meta_snapshot'] );
		$GLOBALS['inner_restored']  = WPCPM_Student_Registration::requeue( $id );
		WPCPM_Student_Registration_Process::send_confirmation( $id );
		$token                      = confirm_token_sent();
		$GLOBALS['inner_confirmed'] = '' !== $token && confirmed( $id, $token );
	}
};
$outer = WPCPM_Student_Registration::requeue( $id );
unset( $GLOBALS['meta_snapshot'] );
ck( 'concurrent Restore cannot interleave a full confirmation and then rewind it',
	array( $GLOBALS['inner_restored'], $GLOBALS['inner_confirmed'], $outer, reg_state( $id ), count( $GLOBALS['enr_inserts'] ) ),
	array( false, false, true, 'unconfirmed', 0 ) );

confirm_world( 'site' );
$id = sent_form( time(), 'restore-after-confirm@example.org', 'Confirmed answers', array( 'honeypot' => 'spam' ) );
confirm_admin();
$GLOBALS['inner_token']     = '';
$GLOBALS['inner_confirmed'] = false;
$GLOBALS['meta_snapshot']   = static function ( $read_id, $key, $value ) use ( $id ) {
	if ( (int) $read_id === $id && WPCPM_Student_Registration::META_STATE === $key && 'spam' === $value ) {
		unset( $GLOBALS['meta_snapshot'] );
		WPCPM_Student_Registration::requeue( $id );
		WPCPM_Student_Registration_Process::send_confirmation( $id );
		$GLOBALS['inner_token']     = confirm_token_sent();
		$GLOBALS['inner_confirmed'] = confirmed( $id, $GLOBALS['inner_token'] );
	}
};
tab_press( 'handle_restore', WPCPM_Student_Registrations_Tab::ACTION_RESTORE, $id );
unset( $GLOBALS['meta_snapshot'] );
ck( 'a Restore arriving after another Restore confirmed the registration does nothing and keeps it written',
	array( $GLOBALS['inner_confirmed'], reg_state( $id ), WPCPM_Student_Registration::link_used( $id, $GLOBALS['inner_token'] ), count( $GLOBALS['enr_inserts'] ), tab_flashed() ),
	array( true, 'written', true, 1, 'sreg-state' ) );

confirm_world( 'site' );
$id           = sent_form( time(), 'restore-busy@example.org', 'Busy restore answers', array( 'honeypot' => 'spam' ) );
$restore_lock = WPCPM_Student_Registration::LOCK_PREFIX . 'restore_' . $id;
$restore_held = WPCPM_Lock::take( $restore_lock, WPCPM_Student_Registration::LOCK_TTL );
confirm_admin();
tab_press( 'handle_restore', WPCPM_Student_Registrations_Tab::ACTION_RESTORE, $id );
WPCPM_Lock::release( $restore_lock, $restore_held );
ck( 'a busy Restore lock leaves the spam registration untouched and uses the existing busy notice',
	array( reg_state( $id ), tab_flashed(), WPCPM_Student_Registrations_Tab::messages()[ tab_flashed() ][1] ?? '', count( confirm_mails() ) ),
	array( 'spam', 'sreg-busy', 'Another request is writing a registration for that address at this moment. Reload the page in a minute.', 0 ) );

confirm_world( 'site' );
$id                = sent_form( time(), 'restore-fresh@example.org', 'Fresh read answers', array( 'honeypot' => 'spam' ) );
$addr_lock         = WPCPM_Student_Registration::lock_name( 'restore-fresh@example.org' );
$addr_held         = WPCPM_Lock::take( $addr_lock, WPCPM_Student_Registration::LOCK_TTL );
$GLOBALS['events'] = array();
WPCPM_Student_Registration::requeue( $id );
$recorded_events = $GLOBALS['events'];
unset( $GLOBALS['events'] );
WPCPM_Lock::release( $addr_lock, $addr_held );
ck( 'Restore drops cached post metadata under its lock before reading state',
	in_array( 'drop post_meta ' . $id, $recorded_events, true ),
	true );

// Hourly publication scans past busy rows within bounded lock attempts.
confirm_world( 'site' );
$blocked = array();
for ( $i = 0; $i < 25; $i++ ) {
	$email     = 'blocked' . $i . '@example.org';
	$lock      = WPCPM_Student_Registration::lock_name( $email );
	$held      = WPCPM_Lock::take( $lock, WPCPM_Student_Registration::LOCK_TTL );
	$bid       = WPCPM_Student_Registration::store( stored_answers( array( 'email' => $email ) ), 'unconfirmed', array(), array() );
	arrived_at( $bid, time() - 3600 );
	$blocked[] = array( $bid, $lock, $held );
}
$tail_lock = WPCPM_Student_Registration::lock_name( 'free-tail@example.org' );
$tail_held = WPCPM_Lock::take( $tail_lock, WPCPM_Student_Registration::LOCK_TTL );
$tail      = WPCPM_Student_Registration::store( stored_answers( array( 'email' => 'free-tail@example.org', 'name' => 'Free tail' ) ), 'unconfirmed', array(), array() );
arrived_at( $tail, time() );
WPCPM_Lock::release( $tail_lock, $tail_held );
WPCPM_Student_Registration_Process::run_hourly();
ck( 'hourly publication scans past 25 busy rows and publishes and sends a free 26th form in one run',
	array( reg_state( $tail ), reg_outcome( $tail )['confirm_mail'] ?? '', count( confirm_mails() ), count( WPCPM_Student_Registration::in_states( array( WPCPM_Student_Registration::STATE_PUBLISHING ) ) ) ),
	array( 'unconfirmed', 'sent', 1, 25 ) );
foreach ( $blocked as $row ) {
	WPCPM_Lock::release( $row[1], $row[2] );
}

confirm_world( 'site' );
$blocked = array();
for ( $i = 0; $i < 105; $i++ ) {
	$email     = 'capped' . $i . '@example.org';
	$lock      = WPCPM_Student_Registration::lock_name( $email );
	$held      = WPCPM_Lock::take( $lock, WPCPM_Student_Registration::LOCK_TTL );
	$bid       = WPCPM_Student_Registration::store( stored_answers( array( 'email' => $email ) ), 'unconfirmed', array(), array() );
	arrived_at( $bid, time() - 3600 );
	$blocked[] = array( $bid, $lock, $held );
}
$far_lock = WPCPM_Student_Registration::lock_name( 'far-tail@example.org' );
$far_held = WPCPM_Lock::take( $far_lock, WPCPM_Student_Registration::LOCK_TTL );
$far_tail = WPCPM_Student_Registration::store( stored_answers( array( 'email' => 'far-tail@example.org', 'name' => 'Far tail' ) ), 'unconfirmed', array(), array() );
arrived_at( $far_tail, time() );
WPCPM_Lock::release( $far_lock, $far_held );
WPCPM_Student_Registration_Process::run_hourly();
ck( 'hourly publication stops scanning busy rows at its fixed lock-attempt cap',
	array( reg_state( $far_tail ), count( confirm_mails() ) ),
	array( 'publishing', 0 ) );
foreach ( $blocked as $row ) {
	WPCPM_Lock::release( $row[1], $row[2] );
}

// Retention sweeps publishing forms past their arrival-based end, whether busy or not, and beyond one publication batch.
confirm_world( 'site' );
$lock = WPCPM_Student_Registration::lock_name( 'pending-retention@example.org' );
$held = WPCPM_Lock::take( $lock, WPCPM_Student_Registration::LOCK_TTL );
$id   = WPCPM_Student_Registration::store( stored_answers( array( 'email' => 'pending-retention@example.org', 'name' => 'Pending retention' ) ), 'unconfirmed', array(), array() );
arrived_at( $id, time() - 11 * DAY_IN_SECONDS );
$count = WPCPM_Student_Registration::purge();
WPCPM_Lock::release( $lock, $held );
ck( 'retention deletes an expired publishing form even while its address lock is held',
	array( $count, reg_kept( $id ) ),
	array( 1, false ) );

confirm_world( 'site' );
$expired_pending = array();
for ( $i = 0; $i < 30; $i++ ) {
	$email             = 'backlog' . $i . '@example.org';
	$lock              = WPCPM_Student_Registration::lock_name( $email );
	$held              = WPCPM_Lock::take( $lock, WPCPM_Student_Registration::LOCK_TTL );
	$pid               = WPCPM_Student_Registration::store( stored_answers( array( 'email' => $email ) ), 'unconfirmed', array(), array() );
	arrived_at( $pid, time() - 11 * DAY_IN_SECONDS );
	$expired_pending[] = array( $pid, $lock, $held );
}
$count = WPCPM_Student_Registration::purge();
foreach ( $expired_pending as $row ) {
	WPCPM_Lock::release( $row[1], $row[2] );
}
ck( 'retention sweeps an expired publishing backlog larger than one publication batch in one run',
	array( $count, count( WPCPM_Student_Registration::in_states( array( WPCPM_Student_Registration::STATE_PUBLISHING ) ) ) ),
	array( 30, 0 ) );

confirm_world( 'site' );
$large_backlog = array();
for ( $i = 0; $i < 260; $i++ ) {
	$email           = 'large-backlog' . $i . '@example.org';
	$lock            = WPCPM_Student_Registration::lock_name( $email );
	$held            = WPCPM_Lock::take( $lock, WPCPM_Student_Registration::LOCK_TTL );
	$pid             = WPCPM_Student_Registration::store( stored_answers( array( 'email' => $email ) ), 'unconfirmed', array(), array() );
	arrived_at( $pid, time() - 11 * DAY_IN_SECONDS );
	$large_backlog[] = array( $pid, $lock, $held );
}
$first_sweep  = WPCPM_Student_Registration::purge();
$marker_after = get_option( WPCPM_Student_Registration::OPT_UNCONFIRMED, false );
$second_sweep = WPCPM_Student_Registration::purge();
foreach ( $large_backlog as $row ) {
	WPCPM_Lock::release( $row[1], $row[2] );
}
ck( 'retention bounds a large expired publishing backlog per run and clears the rest on the next run',
	array( $first_sweep, $marker_after, $second_sweep, count( WPCPM_Student_Registration::in_states( array( WPCPM_Student_Registration::STATE_PUBLISHING ) ) ), get_option( WPCPM_Student_Registration::OPT_UNCONFIRMED, false ) ),
	array( 250, true, 10, 0, false ) );

// Publication refuses a row that is past its send window and writes and sends nothing.
confirm_world( 'site' );
$lock = WPCPM_Student_Registration::lock_name( 'past-window@example.org' );
$held = WPCPM_Lock::take( $lock, WPCPM_Student_Registration::LOCK_TTL );
$id   = WPCPM_Student_Registration::store( stored_answers( array( 'email' => 'past-window@example.org', 'name' => 'Past window' ) ), 'unconfirmed', array(), array() );
arrived_at( $id, time() - 4 * DAY_IN_SECONDS );
WPCPM_Lock::release( $lock, $held );
$published_direct = WPCPM_Student_Registration::publish( $id );
WPCPM_Student_Registration_Process::run_hourly();
ck( 'publication writes and sends nothing for a publishing form past its send window',
	array( $published_direct, reg_state( $id ), count( confirm_mails() ) ),
	array( false, 'publishing', 0 ) );

// Expired holder deletion never waits on a covered row's refused metadata write; refused writes are counted.
confirm_world( 'site' );
$base    = time() - 11 * DAY_IN_SECONDS;
$holder  = arrived_at( unconfirmed_reg( 'deadline-refused@example.org', true ), $base );
$end     = $base + 72 * HOUR_IN_SECONDS;
update_post_meta( $holder, WPCPM_Student_Registration::META_CONFIRM, array( 'hash' => hash( 'sha256', 'old' ), 'sent' => $base, 'expires' => $end ) );
$covered = arrived_at( unconfirmed_reg( 'deadline-refused@example.org', false ), $base + 48 * HOUR_IN_SECONDS );
update_post_meta( $covered, WPCPM_Student_Registration::META_OUTCOME, array( 'confirm_mail' => 'covered' ) );
$GLOBALS['write_refused'] = array( WPCPM_Student_Registration::META_OUTCOME );
$refused_writes           = 0;
$count                    = WPCPM_Student_Registration::purge( 0, $refused_writes );
unset( $GLOBALS['write_refused'] );
ck( 'refused covering-deadline write does not delay expired holder deletion and reports the refusal count',
	array( $count, $refused_writes, reg_kept( $holder ), reg_kept( $covered ) ),
	array( 1, 1, false, true ) );

confirm_world( 'site' );
$base    = time() - 11 * DAY_IN_SECONDS;
$holder  = arrived_at( unconfirmed_reg( 'hourly-refused@example.org', true ), $base );
$end     = $base + 72 * HOUR_IN_SECONDS;
update_post_meta( $holder, WPCPM_Student_Registration::META_CONFIRM, array( 'hash' => hash( 'sha256', 'old-hourly' ), 'sent' => $base, 'expires' => $end ) );
$covered = arrived_at( unconfirmed_reg( 'hourly-refused@example.org', false ), $base + 48 * HOUR_IN_SECONDS );
update_post_meta( $covered, WPCPM_Student_Registration::META_OUTCOME, array( 'confirm_mail' => 'covered' ) );
$GLOBALS['write_refused'] = array( WPCPM_Student_Registration::META_OUTCOME );
$run                      = WPCPM_Student_Registration_Process::run_hourly();
unset( $GLOBALS['write_refused'] );
ck( 'hourly run deletes expired holder despite refused covering-deadline write and counts the refused write in its answer',
	array( reg_kept( $holder ), reg_kept( $covered ), $run['deadline_writes_refused'] ?? 0 ),
	array( false, true, 1 ) );

confirm_world( 'site' );
$holder  = sent_form( time(), 'kept-covered@example.org', 'Holder answers' );
$covered = sent_form( time(), 'kept-covered@example.org', 'Covered answers' );
$base    = time() - 11 * DAY_IN_SECONDS;
$end     = $base + 72 * HOUR_IN_SECONDS;
$link    = get_post_meta( $holder, WPCPM_Student_Registration::META_CONFIRM, true );
$link['sent']    = $base;
$link['expires'] = $end;
update_post_meta( $holder, WPCPM_Student_Registration::META_CONFIRM, $link );
$outcome                  = reg_outcome( $covered );
$outcome['covered_until'] = $end;
update_post_meta( $covered, WPCPM_Student_Registration::META_OUTCOME, $outcome );
arrived_at( $holder, $base );
arrived_at( $covered, $base + 48 * HOUR_IN_SECONDS );
$GLOBALS['write_refused'] = array( WPCPM_Student_Registration::META_OUTCOME );
$refused_saved            = 0;
$count_saved              = WPCPM_Student_Registration::purge( 0, $refused_saved );
unset( $GLOBALS['write_refused'] );
ck( 'a covered row keeps the deadline saved when it was covered even when metadata writes are refused during holder purge',
	array( $count_saved, $refused_saved, reg_kept( $holder ), reg_kept( $covered ), reg_outcome( $covered )['covered_until'] ?? 0 ),
	array( 1, 0, false, true, $end ) );

// Publication checks that both fresh fields and stored address still match the caller's locked address hash.
confirm_world( 'site' );
$old        = unconfirmed_reg( 'source@example.org', false );
$src_lock   = WPCPM_Student_Registration::lock_name( 'source@example.org' );
$src_held   = WPCPM_Lock::take( $src_lock, WPCPM_Student_Registration::LOCK_TTL );
$moved_id   = WPCPM_Student_Registration::store( stored_answers( array( 'email' => 'source@example.org', 'name' => 'Moved answers' ) ), 'unconfirmed', array(), array() );
arrived_at( $moved_id, time() );
WPCPM_Lock::release( $src_lock, $src_held );
$dst_lock = WPCPM_Student_Registration::lock_name( 'destination@example.org' );
$dst_held = WPCPM_Lock::take( $dst_lock, WPCPM_Student_Registration::LOCK_TTL );
$GLOBALS['filtered']['get_posts_result'] = static function ( $rows, $args ) use ( $moved_id ) {
	foreach ( $args['meta_query'] ?? array() as $clause ) {
		if ( WPCPM_Student_Registration::META_STATE === ( $clause['key'] ?? '' ) && WPCPM_Student_Registration::STATE_PUBLISHING === ( $clause['value'] ?? '' ) ) {
			unset( $GLOBALS['filtered']['get_posts_result'] );
			$fields          = WPCPM_Student_Registration::fields_of( get_post( $moved_id ) );
			$fields['email'] = 'destination@example.org';
			update_post_meta( $moved_id, WPCPM_Student_Registration::META_FIELDS, $fields );
			update_post_meta( $moved_id, WPCPM_Student_Registration::META_EMAIL, WPCPM_Student_Registration::email_hash( 'destination@example.org' ) );
			break;
		}
	}
	return $rows;
};
WPCPM_Student_Registration_Process::send_confirmation( $old );
unset( $GLOBALS['filtered']['get_posts_result'] );
$dst_still_held = WPCPM_Lock::until( $dst_lock ) > time();
WPCPM_Lock::release( $dst_lock, $dst_held );
ck( 'locked selection leaves a pending row publishing when its address changed to another locked address',
	array( reg_state( $moved_id ), $dst_still_held ),
	array( 'publishing', true ) );

class WPCPM_Test_Insert_Hook_Wpdb extends WPCPM_Test_Options_Wpdb {
	public $after_insert = null;
	public function query( $sql ) {
		$result = parent::query( $sql );
		if ( 1 === $result && 0 === strpos( $sql, 'INSERT IGNORE' ) && is_callable( $this->after_insert ) ) {
			$callback           = $this->after_insert;
			$this->after_insert = null;
			$callback();
		}
		return $result;
	}
}

confirm_world( 'site' );
$orig_wpdb       = $GLOBALS['wpdb'];
$GLOBALS['wpdb'] = new WPCPM_Test_Insert_Hook_Wpdb();
$a_lock          = WPCPM_Student_Registration::lock_name( 'address-before@example.org' );
$a_held          = WPCPM_Lock::take( $a_lock, WPCPM_Student_Registration::LOCK_TTL );
$moved_direct    = WPCPM_Student_Registration::store( stored_answers( array( 'email' => 'address-before@example.org', 'name' => 'Moving answers' ) ), 'unconfirmed', array(), array() );
arrived_at( $moved_direct, time() );
WPCPM_Lock::release( $a_lock, $a_held );
$b_lock = WPCPM_Student_Registration::lock_name( 'address-after@example.org' );
$b_held = WPCPM_Lock::take( $b_lock, WPCPM_Student_Registration::LOCK_TTL );
$GLOBALS['wpdb']->after_insert = static function () use ( $moved_direct ) {
	$fields          = WPCPM_Student_Registration::fields_of( get_post( $moved_direct ) );
	$fields['email'] = 'address-after@example.org';
	update_post_meta( $moved_direct, WPCPM_Student_Registration::META_FIELDS, $fields );
	update_post_meta( $moved_direct, WPCPM_Student_Registration::META_EMAIL, WPCPM_Student_Registration::email_hash( 'address-after@example.org' ) );
};
$direct_result = WPCPM_Student_Registration::publish( $moved_direct );
$b_still_held  = WPCPM_Lock::until( $b_lock ) > time();
WPCPM_Lock::release( $b_lock, $b_held );
ck( 'direct publisher revalidates fresh fields and stored address against the acquired lock',
	array( $direct_result, reg_state( $moved_direct ), $b_still_held ),
	array( false, 'publishing', true ) );

// A mismatch in stored email hash alone also prevents publication under the old lock.
$half_lock = WPCPM_Student_Registration::lock_name( 'half-before@example.org' );
$half_held = WPCPM_Lock::take( $half_lock, WPCPM_Student_Registration::LOCK_TTL );
$half_id   = WPCPM_Student_Registration::store( stored_answers( array( 'email' => 'half-before@example.org', 'name' => 'Half moved' ) ), 'unconfirmed', array(), array() );
arrived_at( $half_id, time() );
WPCPM_Lock::release( $half_lock, $half_held );
$GLOBALS['wpdb']->after_insert = static function () use ( $half_id ) {
	update_post_meta( $half_id, WPCPM_Student_Registration::META_EMAIL, WPCPM_Student_Registration::email_hash( 'half-after@example.org' ) );
};
$half_result = WPCPM_Student_Registration::publish( $half_id );
ck( 'direct publisher leaves a row publishing when stored address hash no longer matches the acquired lock',
	array( $half_result, reg_state( $half_id ) ),
	array( false, 'publishing' ) );

// A mismatch in fresh fields alone also prevents publication under the old lock.
$fields_lock = WPCPM_Student_Registration::lock_name( 'fields-before@example.org' );
$fields_held = WPCPM_Lock::take( $fields_lock, WPCPM_Student_Registration::LOCK_TTL );
$fields_id   = WPCPM_Student_Registration::store( stored_answers( array( 'email' => 'fields-before@example.org', 'name' => 'Fields moved' ) ), 'unconfirmed', array(), array() );
arrived_at( $fields_id, time() );
WPCPM_Lock::release( $fields_lock, $fields_held );
$GLOBALS['wpdb']->after_insert = static function () use ( $fields_id ) {
	$fields          = WPCPM_Student_Registration::fields_of( get_post( $fields_id ) );
	$fields['email'] = 'fields-after@example.org';
	update_post_meta( $fields_id, WPCPM_Student_Registration::META_FIELDS, $fields );
};
$fields_result = WPCPM_Student_Registration::publish( $fields_id );
ck( 'direct publisher leaves a row publishing when fresh fields address no longer matches the acquired lock',
	array( $fields_result, reg_state( $fields_id ) ),
	array( false, 'publishing' ) );

// Direct publisher also writes nothing when the row is deleted after the lock is acquired.
$gone_lock = WPCPM_Student_Registration::lock_name( 'gone-under-lock@example.org' );
$gone_held = WPCPM_Lock::take( $gone_lock, WPCPM_Student_Registration::LOCK_TTL );
$gone_id   = WPCPM_Student_Registration::store( stored_answers( array( 'email' => 'gone-under-lock@example.org', 'name' => 'Gone answers' ) ), 'unconfirmed', array(), array() );
arrived_at( $gone_id, time() );
WPCPM_Lock::release( $gone_lock, $gone_held );
$GLOBALS['wpdb']->after_insert = static function () use ( $gone_id ) {
	wp_delete_post( $gone_id, true );
};
$gone_result = WPCPM_Student_Registration::publish( $gone_id );
$GLOBALS['wpdb'] = $orig_wpdb;
ck( 'direct publisher writes nothing when the row is deleted before publication under the lock',
	array( $gone_result, reg_kept( $gone_id ), isset( $GLOBALS['pmeta'][ $gone_id ] ) ),
	array( false, false, false ) );

// Shared hourly publication bound: at most 25 published per run across publisher and selection drain, never sending an older link.
confirm_world( 'site' );
$one_lock = WPCPM_Student_Registration::lock_name( 'one-batch@example.org' );
$one_held = WPCPM_Lock::take( $one_lock, WPCPM_Student_Registration::LOCK_TTL );
$one_ids  = array();
for ( $i = 0; $i < 30; $i++ ) {
	$pid       = WPCPM_Student_Registration::store( stored_answers( array( 'email' => 'one-batch@example.org', 'name' => 'Revision ' . $i ) ), 'unconfirmed', array(), array() );
	arrived_at( $pid, time() );
	$one_ids[] = $pid;
}
WPCPM_Lock::release( $one_lock, $one_held );
WPCPM_Student_Registration_Process::run_hourly();
ck( 'one hourly run publishes at most 25 forms across publisher and selection drain and sends no older link',
	array( count( WPCPM_Student_Registration::in_states( array( WPCPM_Student_Registration::STATE_PUBLISHING ) ) ), count( WPCPM_Student_Registration::in_states( array( WPCPM_Student_Registration::STATE_UNCONFIRMED ) ) ), count( confirm_mails() ) ),
	array( 5, 25, 0 ) );
WPCPM_Student_Registration_Process::run_hourly();
ck( 'the next hourly run finishes publishing the address and sends one usable link for the final form',
	array( count( WPCPM_Student_Registration::in_states( array( WPCPM_Student_Registration::STATE_PUBLISHING ) ) ), count( confirm_mails() ), confirmed( end( $one_ids ), confirm_token_sent() ), inserted_fields()['name'] ?? '' ),
	array( 0, 1, true, 'Revision 29' ) );

// Partial shared budget: independent addresses publish and send while an address stopped mid-drain waits without sending an older link.
confirm_world( 'site' );
$partial_locks = array();
for ( $i = 0; $i < 15; $i++ ) {
	$email           = 'indep' . $i . '@example.org';
	$lock            = WPCPM_Student_Registration::lock_name( $email );
	$held            = WPCPM_Lock::take( $lock, WPCPM_Student_Registration::LOCK_TTL );
	$pid             = WPCPM_Student_Registration::store( stored_answers( array( 'email' => $email, 'name' => 'Indep ' . $i ) ), 'unconfirmed', array(), array() );
	arrived_at( $pid, time() - 600 );
	$partial_locks[] = array( $lock, $held );
}
$shared_older = unconfirmed_reg( 'shared-cap@example.org', false );
arrived_at( $shared_older, time() - 300 );
$shared_lock = WPCPM_Student_Registration::lock_name( 'shared-cap@example.org' );
$shared_held = WPCPM_Lock::take( $shared_lock, WPCPM_Student_Registration::LOCK_TTL );
$shared_ids  = array();
for ( $i = 0; $i < 15; $i++ ) {
	$pid          = WPCPM_Student_Registration::store( stored_answers( array( 'email' => 'shared-cap@example.org', 'name' => 'Shared ' . $i ) ), 'unconfirmed', array(), array() );
	arrived_at( $pid, time() );
	$shared_ids[] = $pid;
}
foreach ( $partial_locks as $pair ) {
	WPCPM_Lock::release( $pair[0], $pair[1] );
}
WPCPM_Lock::release( $shared_lock, $shared_held );
WPCPM_Student_Registration_Process::run_hourly();
$shared_mails_first = array_filter( confirm_mails(), static function ( $m ) { return 'shared-cap@example.org' === ( $m['to'] ?? '' ); } );
ck( 'a shared hourly bound publishes at most 25 across independent and same-address forms and defers the incomplete address',
	array( count( WPCPM_Student_Registration::in_states( array( WPCPM_Student_Registration::STATE_PUBLISHING ) ) ), count( $shared_mails_first ) ),
	array( 5, 0 ) );
WPCPM_Student_Registration_Process::run_hourly();
$shared_mails_second = array_values( array_filter( confirm_mails(), static function ( $m ) { return 'shared-cap@example.org' === ( $m['to'] ?? '' ); } ) );
preg_match( '/wpcpm_sreg_token=([0-9a-f]{64})/', (string) ( $shared_mails_second[0]['body'] ?? '' ), $shared_match );
ck( 'after the partial run the next hour publishes the remainder and sends the final form link',
	array( count( WPCPM_Student_Registration::in_states( array( WPCPM_Student_Registration::STATE_PUBLISHING ) ) ), count( $shared_mails_second ), confirmed( end( $shared_ids ), $shared_match[1] ?? '' ), inserted_fields()['name'] ?? '' ),
	array( 0, 1, true, 'Shared 14' ) );

// Past-window publishing forms leave the pending queue so they do not starve fresh forms or block an address.
confirm_world( 'site' );
$now = time();
for ( $i = 0; $i < 250; $i++ ) {
	$email = 'past-prefix' . $i . '@example.org';
	$lock  = WPCPM_Student_Registration::lock_name( $email );
	$held  = WPCPM_Lock::take( $lock, WPCPM_Student_Registration::LOCK_TTL );
	$pid   = WPCPM_Student_Registration::store( stored_answers( array( 'email' => $email, 'name' => 'Past prefix ' . $i ) ), 'unconfirmed', array(), array() );
	arrived_at( $pid, $now - WPCPM_Student_Registration::CONFIRM_HOURS * HOUR_IN_SECONDS - 1 );
	WPCPM_Lock::release( $lock, $held );
}
$fresh_lock = WPCPM_Student_Registration::lock_name( 'fresh-after-expired@example.org' );
$fresh_held = WPCPM_Lock::take( $fresh_lock, WPCPM_Student_Registration::LOCK_TTL );
$fresh_id   = WPCPM_Student_Registration::store( stored_answers( array( 'email' => 'fresh-after-expired@example.org', 'name' => 'Fresh behind expired' ) ), 'unconfirmed', array(), array() );
arrived_at( $fresh_id, $now );
WPCPM_Lock::release( $fresh_lock, $fresh_held );
WPCPM_Student_Registration_Process::run_hourly( $now );
ck( 'a prefix of 250 past-window publishing forms does not starve a fresh form in the next hourly run',
	array( reg_state( $fresh_id ), reg_outcome( $fresh_id )['confirm_mail'] ?? '', count( confirm_mails() ), count( WPCPM_Student_Registration::in_states( array( WPCPM_Student_Registration::STATE_PUBLISHING ) ) ) ),
	array( 'unconfirmed', 'sent', 1, 250 ) );

// Inclusive send-window boundary: a publishing form at exactly 72 hours is still published; one second past is excluded.
confirm_world( 'site' );
$now        = time();
$edge_in_lk = WPCPM_Student_Registration::lock_name( 'edge-inclusive@example.org' );
$edge_in_hd = WPCPM_Lock::take( $edge_in_lk, WPCPM_Student_Registration::LOCK_TTL );
$edge_in    = WPCPM_Student_Registration::store( stored_answers( array( 'email' => 'edge-inclusive@example.org', 'name' => 'Edge inclusive' ) ), 'unconfirmed', array(), array() );
arrived_at( $edge_in, $now - WPCPM_Student_Registration::CONFIRM_HOURS * HOUR_IN_SECONDS );
WPCPM_Lock::release( $edge_in_lk, $edge_in_hd );
$edge_out_lk = WPCPM_Student_Registration::lock_name( 'edge-expired@example.org' );
$edge_out_hd = WPCPM_Lock::take( $edge_out_lk, WPCPM_Student_Registration::LOCK_TTL );
$edge_out    = WPCPM_Student_Registration::store( stored_answers( array( 'email' => 'edge-expired@example.org', 'name' => 'Edge expired' ) ), 'unconfirmed', array(), array() );
arrived_at( $edge_out, $now - WPCPM_Student_Registration::CONFIRM_HOURS * HOUR_IN_SECONDS - 1 );
WPCPM_Lock::release( $edge_out_lk, $edge_out_hd );
$edge_pub = WPCPM_Student_Registration::publish_pending( $now );
ck( 'pending publication includes a form at the exact 72-hour send-window boundary and excludes one a second past it',
	array( $edge_pub, reg_state( $edge_in ), reg_state( $edge_out ) ),
	array( 1, 'unconfirmed', 'publishing' ) );

// Multi-wave expired backlogs: after day-10 retention clears wave 1, an expired wave 2 still leaves wave 3 publishable.
confirm_world( 'site' );
$wave_t0 = time() - 12 * DAY_IN_SECONDS;
for ( $i = 0; $i < 250; $i++ ) {
	$email = 'wave1-' . $i . '@example.org';
	$lock  = WPCPM_Student_Registration::lock_name( $email );
	$held  = WPCPM_Lock::take( $lock, WPCPM_Student_Registration::LOCK_TTL );
	$pid   = WPCPM_Student_Registration::store( stored_answers( array( 'email' => $email ) ), 'unconfirmed', array(), array() );
	arrived_at( $pid, $wave_t0 );
	WPCPM_Lock::release( $lock, $held );
}
for ( $i = 0; $i < 250; $i++ ) {
	$email = 'wave2-' . $i . '@example.org';
	$lock  = WPCPM_Student_Registration::lock_name( $email );
	$held  = WPCPM_Lock::take( $lock, WPCPM_Student_Registration::LOCK_TTL );
	$pid   = WPCPM_Student_Registration::store( stored_answers( array( 'email' => $email ) ), 'unconfirmed', array(), array() );
	arrived_at( $pid, $wave_t0 + 73 * HOUR_IN_SECONDS );
	WPCPM_Lock::release( $lock, $held );
}
$wave_day10 = $wave_t0 + 241 * HOUR_IN_SECONDS;
$wave3_lock = WPCPM_Student_Registration::lock_name( 'wave3-fresh@example.org' );
$wave3_held = WPCPM_Lock::take( $wave3_lock, WPCPM_Student_Registration::LOCK_TTL );
$wave3_id   = WPCPM_Student_Registration::store( stored_answers( array( 'email' => 'wave3-fresh@example.org', 'name' => 'Wave three' ) ), 'unconfirmed', array(), array() );
arrived_at( $wave3_id, $wave_day10 );
WPCPM_Lock::release( $wave3_lock, $wave3_held );
$wave1_purged = WPCPM_Student_Registration::purge( $wave_day10 );
WPCPM_Student_Registration_Process::run_hourly( $wave_day10 );
ck( 'a second wave of 250 past-window publishing forms after retention clears the first does not starve a new wave',
	array( $wave1_purged, reg_state( $wave3_id ), reg_outcome( $wave3_id )['confirm_mail'] ?? '', count( confirm_mails() ), count( WPCPM_Student_Registration::in_states( array( WPCPM_Student_Registration::STATE_PUBLISHING ) ) ) ),
	array( 250, 'unconfirmed', 'sent', 1, 250 ) );

// 251 past-window publishing forms on one address do not block confirmation of a live link or sending a new link for that address.
confirm_world( 'site' );
$now        = time();
$flood_addr = 'expired-flood@example.org';
$live_id    = sent_form( $now - HOUR_IN_SECONDS, $flood_addr, 'Live link answers' );
$live_token = confirm_token_sent();
$flood_lock = WPCPM_Student_Registration::lock_name( $flood_addr );
$flood_held = WPCPM_Lock::take( $flood_lock, WPCPM_Student_Registration::LOCK_TTL );
for ( $i = 0; $i < 251; $i++ ) {
	$pid = WPCPM_Student_Registration::store( stored_answers( array( 'email' => $flood_addr, 'name' => 'Old pending ' . $i ) ), 'unconfirmed', array(), array() );
	arrived_at( $pid, $now - 74 * HOUR_IN_SECONDS );
}
WPCPM_Lock::release( $flood_lock, $flood_held );
$confirm_past_flood = confirmed( $live_id, $live_token, $now );
$new_form_id        = WPCPM_Student_Registration::store( stored_answers( array( 'email' => $flood_addr, 'name' => 'Fresh after flood' ) ), 'unconfirmed', array(), array() );
arrived_at( $new_form_id, $now );
$send_past_flood = WPCPM_Student_Registration_Process::send_confirmation( $new_form_id, $now );
ck( '251 past-window publishing forms of one address do not block a live link confirmation or a new confirmation link',
	array( $confirm_past_flood, reg_state( $live_id ), count( $GLOBALS['enr_inserts'] ), $send_past_flood, count( confirm_mails() ), count( WPCPM_Student_Registration::in_states( array( WPCPM_Student_Registration::STATE_PUBLISHING ) ) ) ),
	array( true, 'written', 1, 'sent', 2, 251 ) );

// Spam retention and Delete serialize with Restore under the per-registration Restore lock.
confirm_world( 'site' );
$GLOBALS['settings']['application_spam_days'] = 30;
$spam_race_id = sent_form( time() - 31 * DAY_IN_SECONDS, 'spam-purge-restore@example.org', 'Restored during purge', array( 'honeypot' => 'spam' ) );
$GLOBALS['meta_snapshot'] = static function ( $read_id, $key ) use ( $spam_race_id ) {
	if ( (int) $read_id === $spam_race_id && WPCPM_Student_Registration::META_SETTLED === $key ) {
		unset( $GLOBALS['meta_snapshot'] );
		WPCPM_Student_Registration::requeue( $spam_race_id );
		WPCPM_Student_Registration_Process::send_confirmation( $spam_race_id );
	}
};
$spam_purged_restored = WPCPM_Student_Registration::purge();
unset( $GLOBALS['meta_snapshot'] );
$restored_token = confirm_token_sent();
ck( 'spam retention keeps a registration restored and emailed while purge is in flight and its link still works',
	array( $spam_purged_restored, reg_kept( $spam_race_id ), reg_state( $spam_race_id ), null !== WPCPM_Student_Registration::link_registration( $spam_race_id, $restored_token ) ),
	array( 0, true, 'unconfirmed', true ) );

confirm_world( 'site' );
$GLOBALS['settings']['application_spam_days'] = 30;
$spam_written_id = sent_form( time() - 31 * DAY_IN_SECONDS, 'spam-purge-written@example.org', 'Confirmed during purge', array( 'honeypot' => 'spam' ) );
$GLOBALS['meta_snapshot'] = static function ( $read_id, $key ) use ( $spam_written_id ) {
	if ( (int) $read_id === $spam_written_id && WPCPM_Student_Registration::META_SETTLED === $key ) {
		unset( $GLOBALS['meta_snapshot'] );
		WPCPM_Student_Registration::requeue( $spam_written_id );
		WPCPM_Student_Registration_Process::send_confirmation( $spam_written_id );
		confirmed( $spam_written_id, confirm_token_sent() );
	}
};
$spam_purged_written = WPCPM_Student_Registration::purge();
unset( $GLOBALS['meta_snapshot'] );
ck( 'spam retention keeps a registration restored and confirmed to written while purge is in flight',
	array( $spam_purged_written, reg_kept( $spam_written_id ), reg_state( $spam_written_id ), count( $GLOBALS['enr_inserts'] ) ),
	array( 0, true, 'written', 1 ) );

confirm_world( 'site' );
$GLOBALS['settings']['application_spam_days']     = 30;
$GLOBALS['settings']['application_rejected_days'] = 365;
$spam_state_only_id = sent_form( time() - 5 * DAY_IN_SECONDS, 'spam-fresh-state@example.org', 'Confirmed within rejected retention', array( 'honeypot' => 'spam' ) );
$GLOBALS['meta_snapshot'] = static function ( $read_id, $key ) use ( $spam_state_only_id ) {
	if ( (int) $read_id === $spam_state_only_id && WPCPM_Student_Registration::META_SETTLED === $key ) {
		unset( $GLOBALS['meta_snapshot'] );
		WPCPM_Student_Registration::requeue( $spam_state_only_id );
		WPCPM_Student_Registration_Process::send_confirmation( $spam_state_only_id );
		confirmed( $spam_state_only_id, confirm_token_sent() );
	}
};
$spam_future_purged = WPCPM_Student_Registration::purge( time() + 31 * DAY_IN_SECONDS );
unset( $GLOBALS['meta_snapshot'] );
ck( 'spam retention checks fresh state under the Restore lock and keeps a confirmed registration past spam days',
	array( $spam_future_purged, reg_kept( $spam_state_only_id ), reg_state( $spam_state_only_id ) ),
	array( 0, true, 'written' ) );

confirm_world( 'site' );
$GLOBALS['settings']['application_spam_days'] = 30;
$restore_purge_id = sent_form( time() - 31 * DAY_IN_SECONDS, 'restore-vs-purge@example.org', 'Purge inside restore', array( 'honeypot' => 'spam' ) );
$GLOBALS['inner_spam_purged'] = null;
$GLOBALS['meta_snapshot']     = static function ( $read_id, $key, $value ) use ( $restore_purge_id ) {
	if ( (int) $read_id === $restore_purge_id && WPCPM_Student_Registration::META_STATE === $key && 'spam' === $value ) {
		unset( $GLOBALS['meta_snapshot'] );
		$GLOBALS['inner_spam_purged'] = WPCPM_Student_Registration::purge();
	}
};
$restore_during_purge = WPCPM_Student_Registration::requeue( $restore_purge_id );
unset( $GLOBALS['meta_snapshot'] );
ck( 'a spam purge running inside Restore skips the locked form leaving no orphaned metadata or empty unconfirmed marker',
	array( $GLOBALS['inner_spam_purged'], $restore_during_purge, reg_kept( $restore_purge_id ), reg_state( $restore_purge_id ), get_option( WPCPM_Student_Registration::OPT_UNCONFIRMED, false ), count( WPCPM_Student_Registration::in_states( array( WPCPM_Student_Registration::STATE_UNCONFIRMED ) ) ) ),
	array( 0, true, true, 'unconfirmed', true, 1 ) );

// Spam purge drops caches under the Restore lock and re-checks the fresh retention timestamp before deleting.
confirm_world( 'site' );
$GLOBALS['settings']['application_spam_days'] = 30;
$spam_recheck_id = sent_form( time() - 31 * DAY_IN_SECONDS, 'spam-recheck@example.org', 'Fresh retention check', array( 'honeypot' => 'spam' ) );
$GLOBALS['meta_snapshot'] = static function ( $read_id, $key ) use ( $spam_recheck_id ) {
	if ( (int) $read_id === $spam_recheck_id && WPCPM_Student_Registration::META_SETTLED === $key ) {
		unset( $GLOBALS['meta_snapshot'] );
		update_post_meta( $spam_recheck_id, WPCPM_Student_Registration::META_SETTLED, time() );
	}
};
$GLOBALS['events'] = array();
$rechecked_purged  = WPCPM_Student_Registration::purge();
$purge_events      = $GLOBALS['events'];
unset( $GLOBALS['events'], $GLOBALS['meta_snapshot'] );
ck( 'spam retention drops caches under the Restore lock, re-checks the retention timestamp, and releases the lock',
	array(
		$rechecked_purged,
		reg_kept( $spam_recheck_id ),
		in_array( 'drop posts ' . $spam_recheck_id, $purge_events, true ),
		in_array( 'drop post_meta ' . $spam_recheck_id, $purge_events, true ),
		WPCPM_Lock::until( WPCPM_Student_Registration::restore_lock_name( $spam_recheck_id ) ),
	),
	array( 0, true, true, true, 0 ) );

// Delete takes the Restore lock, reports busy while held, and checks fresh state under the lock.
confirm_world( 'site' );
$del_busy_id   = sent_form( time(), 'delete-busy@example.org', 'Busy delete answers', array( 'honeypot' => 'spam' ) );
$del_busy_lock = WPCPM_Student_Registration::restore_lock_name( $del_busy_id );
$del_busy_held = WPCPM_Lock::take( $del_busy_lock, WPCPM_Student_Registration::LOCK_TTL );
confirm_admin();
tab_press( 'handle_delete', WPCPM_Student_Registrations_Tab::ACTION_DELETE, $del_busy_id );
WPCPM_Lock::release( $del_busy_lock, $del_busy_held );
ck( 'deleting a spam form whose Restore lock is held leaves it untouched and uses the existing busy notice',
	array( reg_kept( $del_busy_id ), reg_state( $del_busy_id ), tab_flashed(), WPCPM_Student_Registrations_Tab::messages()[ tab_flashed() ][1] ?? '' ),
	array( true, 'spam', 'sreg-busy', 'Another request is writing a registration for that address at this moment. Reload the page in a minute.' ) );

confirm_world( 'site' );
$del_race_id = sent_form( time(), 'delete-vs-restore@example.org', 'Restored before delete lock', array( 'honeypot' => 'spam' ) );
confirm_admin();
$GLOBALS['meta_snapshot'] = static function ( $read_id, $key, $value ) use ( $del_race_id ) {
	if ( (int) $read_id === $del_race_id && WPCPM_Student_Registration::META_STATE === $key && 'spam' === $value ) {
		unset( $GLOBALS['meta_snapshot'] );
		WPCPM_Student_Registration::requeue( $del_race_id );
		WPCPM_Student_Registration_Process::send_confirmation( $del_race_id );
	}
};
tab_press( 'handle_delete', WPCPM_Student_Registrations_Tab::ACTION_DELETE, $del_race_id );
unset( $GLOBALS['meta_snapshot'] );
ck( 'deleting a spam form that another request restored before the lock keeps it and its working link',
	array( reg_kept( $del_race_id ), reg_state( $del_race_id ), tab_flashed(), null !== WPCPM_Student_Registration::link_registration( $del_race_id, confirm_token_sent() ), WPCPM_Lock::until( WPCPM_Student_Registration::restore_lock_name( $del_race_id ) ) ),
	array( true, 'unconfirmed', 'sreg-state', true, 0 ) );

// A busy address is tried once per hourly run so many pending rows of one busy address do not exhaust lock attempts.
confirm_world( 'site' );
$one_busy_addr = 'one-busy-addr@example.org';
$one_busy_lock = WPCPM_Student_Registration::lock_name( $one_busy_addr );
$one_busy_held = WPCPM_Lock::take( $one_busy_lock, WPCPM_Student_Registration::LOCK_TTL );
for ( $i = 0; $i < 100; $i++ ) {
	$pid = WPCPM_Student_Registration::store( stored_answers( array( 'email' => $one_busy_addr, 'name' => 'Busy same ' . $i ) ), 'unconfirmed', array(), array() );
	arrived_at( $pid, time() - 3600 );
}
$free_behind_lock = WPCPM_Student_Registration::lock_name( 'free-behind-one@example.org' );
$free_behind_held = WPCPM_Lock::take( $free_behind_lock, WPCPM_Student_Registration::LOCK_TTL );
$free_behind_id   = WPCPM_Student_Registration::store( stored_answers( array( 'email' => 'free-behind-one@example.org', 'name' => 'Free behind one' ) ), 'unconfirmed', array(), array() );
arrived_at( $free_behind_id, time() );
WPCPM_Lock::release( $free_behind_lock, $free_behind_held );
WPCPM_Student_Registration_Process::run_hourly();
WPCPM_Lock::release( $one_busy_lock, $one_busy_held );
ck( '100 pending forms of one busy address consume one lock attempt and let a free address behind them publish and send in one run',
	array( reg_state( $free_behind_id ), reg_outcome( $free_behind_id )['confirm_mail'] ?? '', count( confirm_mails() ), count( WPCPM_Student_Registration::in_states( array( WPCPM_Student_Registration::STATE_PUBLISHING ) ) ) ),
	array( 'unconfirmed', 'sent', 1, 100 ) );

// Publication writes only the state metadata (never a redundant address hash write) once verified under the address lock.
confirm_world( 'site' );
$pub_write_addr = 'publish-state-only@example.org';
$pub_write_lock = WPCPM_Student_Registration::lock_name( $pub_write_addr );
$pub_write_held = WPCPM_Lock::take( $pub_write_lock, WPCPM_Student_Registration::LOCK_TTL );
$pub_write_id   = WPCPM_Student_Registration::store( stored_answers( array( 'email' => $pub_write_addr, 'name' => 'State only write' ) ), 'unconfirmed', array(), array() );
arrived_at( $pub_write_id, time() );
WPCPM_Lock::release( $pub_write_lock, $pub_write_held );
$GLOBALS['write_log'] = array();
$pub_write_ok         = WPCPM_Student_Registration::publish( $pub_write_id );
$pub_writes           = $GLOBALS['write_log'];
unset( $GLOBALS['write_log'] );
ck( 'publication writes only the state metadata after verifying the stored address hash under the lock',
	array( $pub_write_ok, reg_state( $pub_write_id ), $pub_writes, WPCPM_Student_Registration::email_of( get_post( $pub_write_id ) ) ),
	array( true, 'unconfirmed', array( WPCPM_Student_Registration::META_STATE ), WPCPM_Student_Registration::email_hash( $pub_write_addr ) ) );

// Restore whose link the hourly run already sent shows the real outcome notice instead of sreg-state.
confirm_world( 'site' );
$hourly_beat_id = sent_form( time(), 'hourly-beat-restore@example.org', 'Sent by hourly first', array( 'honeypot' => 'spam' ) );
confirm_admin();
$GLOBALS['meta_snapshot'] = static function ( $read_id, $key, $value ) use ( $hourly_beat_id ) {
	if ( (int) $read_id === $hourly_beat_id && WPCPM_Student_Registration::META_STATE === $key && WPCPM_Student_Registration::STATE_UNCONFIRMED === $value ) {
		unset( $GLOBALS['meta_snapshot'] );
		WPCPM_Student_Registration_Process::run_hourly();
	}
};
tab_press( 'handle_restore', WPCPM_Student_Registrations_Tab::ACTION_RESTORE, $hourly_beat_id );
unset( $GLOBALS['meta_snapshot'] );
$hourly_beat_flash = tab_flashed();
ck( 'a Restore whose link the hourly run already sent flashes the sent notice and sends only one valid link',
	array( count( confirm_mails() ), reg_outcome( $hourly_beat_id )['confirm_mail'] ?? '', null !== WPCPM_Student_Registration::link_registration( $hourly_beat_id, confirm_token_sent() ), $hourly_beat_flash, WPCPM_Student_Registrations_Tab::messages()[ $hourly_beat_flash ][0] ?? '' ),
	array( 1, 'sent', true, 'sreg-link-sent', 'success' ) );

// Other already-decided outcomes returned as told map to their existing notices, and unknown falls back to sreg-state.
$told_cases = array(
	'covered_newest' => array( 'covered', 'sreg-link-covered' ),
	'superseded'     => array( 'superseded', 'sreg-link-superseded' ),
	'ceiling'        => array( 'ceiling', 'sreg-link-later' ),
	'failed'         => array( 'failed', 'sreg-link-failed' ),
	'unknown'        => array( '', 'sreg-state' ),
);
$told_got      = array();
$told_expected = array();
foreach ( $told_cases as $label => $spec ) {
	confirm_world( 'site' );
	$tid = sent_form( time(), 'told-' . $label . '@example.org', 'Told ' . $label, array( 'honeypot' => 'spam' ) );
	confirm_admin();
	$decided                  = $spec[0];
	$GLOBALS['meta_snapshot'] = static function ( $read_id, $key, $value ) use ( $tid, $decided ) {
		if ( (int) $read_id === $tid && WPCPM_Student_Registration::META_STATE === $key && WPCPM_Student_Registration::STATE_UNCONFIRMED === $value ) {
			unset( $GLOBALS['meta_snapshot'] );
			if ( '' !== $decided ) {
				update_post_meta( $tid, WPCPM_Student_Registration::META_OUTCOME, array( 'confirm_mail' => $decided ) );
			}
			if ( '' === $decided || 'ceiling' === $decided ) {
				update_post_meta( $tid, WPCPM_Student_Registration::META_CONFIRM, array( 'sent' => time(), 'expires' => time() + DAY_IN_SECONDS ) );
			}
		}
	};
	tab_press( 'handle_restore', WPCPM_Student_Registrations_Tab::ACTION_RESTORE, $tid );
	unset( $GLOBALS['meta_snapshot'] );
	$told_got[ $label ]      = tab_flashed();
	$told_expected[ $label ] = $spec[1];
}
ck( 'an already-decided Restore maps each fresh confirmation outcome to its notice and falls back to sreg-state when none matches',
	$told_got,
	$told_expected );

// Locked selection includes a pending form at the last second of its send window.
confirm_world( 'site' );
$now       = time();
$edge_addr = 'locked-edge@example.org';
$edge_lock = WPCPM_Student_Registration::lock_name( $edge_addr );
$edge_held = WPCPM_Lock::take( $edge_lock, WPCPM_Student_Registration::LOCK_TTL );
$edge_id   = WPCPM_Student_Registration::store( stored_answers( array( 'email' => $edge_addr ) ), 'unconfirmed', array(), array() );
arrived_at( $edge_id, $now - WPCPM_Student_Registration::CONFIRM_HOURS * HOUR_IN_SECONDS );
$budget   = null;
$selected = WPCPM_Student_Registration::sent_last_locked( WPCPM_Student_Registration::email_hash( $edge_addr ), $published, $budget, $incomplete, $now );
WPCPM_Lock::release( $edge_lock, $edge_held );
ck( 'locked selection names the form at exactly the end of its send window',
	array( $selected ? (int) $selected->ID : 0, reg_state( $edge_id ), $published, $incomplete ),
	array( $edge_id, 'unconfirmed', true, false ) );

// Both send-window queries pass UTC date parts, including the daylight-saving gap's wall clock.
confirm_world( 'site' );
$now         = strtotime( '2026-04-01 02:30:17 UTC' );
$date_parts  = array( 'year' => 2026, 'month' => 3, 'day' => 29, 'hour' => 2, 'minute' => 30, 'second' => 17 );
$GLOBALS['posts_asked'] = array();
WPCPM_Student_Registration::publish_pending( $now );
$hourly_queries = $GLOBALS['posts_asked'];
$GLOBALS['posts_asked'] = array();
$budget = null;
WPCPM_Student_Registration::sent_last_locked( WPCPM_Student_Registration::email_hash( 'date-parts@example.org' ), $published, $budget, $incomplete, $now );
$locked_queries = $GLOBALS['posts_asked'];
unset( $GLOBALS['posts_asked'] );
ck( 'hourly publication passes the exact UTC cutoff as six date parts', $hourly_queries[0]['date_query'][0]['after'] ?? null, $date_parts );
ck( 'locked selection passes the exact UTC cutoff as six date parts', $locked_queries[1]['date_query'][0]['after'] ?? null, $date_parts );

// A mismatched stored address refuses one form without skipping its address's next complete form.
confirm_world( 'site' );
$now         = time();
$retry_addr  = 'publish-after-refusal@example.org';
$retry_lock  = WPCPM_Student_Registration::lock_name( $retry_addr );
$retry_held  = WPCPM_Lock::take( $retry_lock, WPCPM_Student_Registration::LOCK_TTL );
$refused_id  = WPCPM_Student_Registration::store( stored_answers( array( 'email' => $retry_addr ) ), 'unconfirmed', array(), array() );
$accepted_id = WPCPM_Student_Registration::store( stored_answers( array( 'email' => $retry_addr ) ), 'unconfirmed', array(), array() );
arrived_at( $refused_id, $now - 1 );
arrived_at( $accepted_id, $now );
$wrong_fields = WPCPM_Student_Registration::fields_of( get_post( $refused_id ) );
$wrong_fields['email'] = 'mismatched-form@example.org';
update_post_meta( $refused_id, WPCPM_Student_Registration::META_FIELDS, $wrong_fields );
WPCPM_Lock::release( $retry_lock, $retry_held );
$published_count = WPCPM_Student_Registration::publish_pending( $now );
ck( 'a refused publication without a busy lock lets the same address publish its next form in one run',
	array( $published_count, reg_state( $refused_id ), reg_state( $accepted_id ) ),
	array( 1, 'publishing', 'unconfirmed' ) );

confirm_world( 'site' );
$refused_delete_id = sent_form( time(), 'kept-delete@example.org', 'Kept form', array( 'honeypot' => 'spam' ) );
$GLOBALS['undeletable'] = array( $refused_delete_id );
confirm_admin();
tab_press( 'handle_delete', WPCPM_Student_Registrations_Tab::ACTION_DELETE, $refused_delete_id );
unset( $GLOBALS['undeletable'] );
ck( 'a refused deletion keeps the spam form, releases its lock and uses the existing state notice',
	array( reg_kept( $refused_delete_id ), reg_state( $refused_delete_id ), WPCPM_Lock::until( WPCPM_Student_Registration::restore_lock_name( $refused_delete_id ) ), tab_flashed() ),
	array( true, 'spam', 0, 'sreg-state' ) );

ck( 'nothing unmodeled was asked', $GLOBALS['unmodeled'] ?? array(), array() );

reset_world();

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILURE(S)', $fails ) : 'ALL PASS', $total );

exit( $fails ? 1 : 0 );
