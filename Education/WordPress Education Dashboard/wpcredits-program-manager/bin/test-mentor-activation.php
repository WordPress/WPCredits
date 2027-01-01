<?php
/**
 * The activation step (1.122.33): `WPCPM_Mentor_Activation`.
 *
 * Design of 16 October 2026, section 3, decisions 6 and 7, and section 7: one step makes a selected
 * applicant a mentor, the account first, then the invitation, then the Airtable row, so a mentor is
 * never kept waiting on Airtable. What each block pins, and why:
 *
 * - **The switch.** Nothing activates while Make mentors from applications is off (owner item 1):
 *   no lock, no account, no row, no invitation.
 * - **A new mentor**: the account named after the username, the application active, the invitation
 *   queued whatever the sync's invitation setting says, since it carries the welcome, the Slack line
 *   as from an application, and the row written with its record id on the account. Once is all: a
 *   second activation, an application not selected and a number that is none are refused.
 * - **Somebody the site or the table knows** (Review Focus 1): a former mentor on their own account
 *   and their own row; a current mentor filed as already a mentor with nothing sent (owner item 4),
 *   an Administrator linked and active as a mentor among them;
 *   a row that holds the address set back to Active and linked (owner item 3); the account that
 *   holds that row's record id before another that holds the address (ruling P9); an Administrator
 *   whose roles are never touched and who is sent no invitation; a student linked, not duplicated;
 *   an account found by its stored profile; one found by its username alone linked and sent no
 *   invitation until a person confirms it (ruling R5).
 * - **Airtable says no** (Review Focus 2): the mentor made and invited all the same, the refusal on
 *   the application, written again until it succeeds, never a second row; the account waits for its
 *   row, and settles once the sync or a person links it (rulings R1 and R2), or once it is gone.
 * - **The mentors sync meanwhile**: an account waiting for its row, or made a mentor during the run,
 *   is not revoked.
 * - **Two at once** (Review Focus 3): one lock per application, which the activation, its retry, the
 *   lapse clock and settling take; a held lock refuses, and a lock left behind runs out.
 * - **No account**: the reason stays on the application, which stays selected.
 * - **The Activated list**: the rows waiting for their Airtable write first, then the newest.
 *
 * Runs on the shared stand-in (bin/stubs/mentor-applications.php) with the real
 * WPCPM_Mentor_Application, WPCPM_Mentor_Provision, WPCPM_Mentor_Airtable_Row, WPCPM_Mentors_Sync,
 * WPCPM_Roles, WPCPM_Typed_Text, and the real WPCPM_Lock over bin/stubs/options-lock-wpdb.php. The
 * Airtable client, the invitation queue, the Slack message and the settings are stood in below, so
 * every outside answer comes from here.
 *
 * Run from the plugin root:  php bin/test-mentor-activation.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/mentor-applications.php';
require_once __DIR__ . '/stubs/options-lock-wpdb.php';

$GLOBALS['settings']  = array();
$GLOBALS['connected'] = true;
$GLOBALS['queue']     = array();
$GLOBALS['slack']     = array();
$GLOBALS['unmodeled'] = array();

/** The settings the step and the row read, as a check sets them. */
class WPCPM_Settings {
	public static function get() {
		return array_merge(
			array(
				'mentors_table'             => 'tblMENTORS0000001',
				'mentor_status'             => 'Active',
				'checker_source_status'     => 'Vetted - positive',
				'checker_target_status'     => 'Active',
				'mentor_activation_enabled' => true,
			),
			$GLOBALS['settings']
		);
	}

	public static function get_value( $key, $fallback = null ) {
		$settings = self::get();

		return array_key_exists( $key, $settings ) ? $settings[ $key ] : $fallback;
	}

	public static function is_connected() {
		return (bool) $GLOBALS['connected'];
	}
}

/** The invitation queue, at its contract: an account is queued once, and none while another request holds its lock. */
class WPCPM_Mail {
	const QUEUE_BUSY = -1;
	public static function queue() {
		return $GLOBALS['queue'];
	}
	public static function queue_invite( $user_id ) {
		// What another request does in the moment an account is queued, as a check plants it: run once.
		if ( isset( $GLOBALS['on_queue'] ) && is_callable( $GLOBALS['on_queue'] ) ) {
			$then = $GLOBALS['on_queue'];
			unset( $GLOBALS['on_queue'] );
			$then();
		}

		if ( ! empty( $GLOBALS['queue_held'] ) ) {
			return self::QUEUE_BUSY;
		}

		if ( in_array( (int) $user_id, $GLOBALS['queue'], true ) ) {
			return 0;
		}

		$GLOBALS['queue'][] = (int) $user_id;

		return 1;
	}
}

/** The Mentor Status Checker's Slack message: each mentor it is told of is kept. */
class WPCPM_Mentor_Checker_Slack {
	public static function record( array $mentor ) {
		$GLOBALS['slack'][] = $mentor;
	}
}

/**
 * The Airtable client, at its contract, as bin/test-mentor-airtable-row.php has it. The answers come
 * from the globals a check sets; every read and write is kept for the check to read.
 */
class WPCPM_Airtable {
	const RECORD_ID_PATTERN = '/^rec[A-Za-z0-9]{14}$/';

	public function cached_schema() {
		if ( $GLOBALS['schema_error'] instanceof WP_Error ) {
			return $GLOBALS['schema_error'];
		}

		return array(
			'schema' => $GLOBALS['schema'],
			'age'    => 0,
		);
	}

	public function fetch_schema() {
		return $GLOBALS['schema_error'] instanceof WP_Error ? $GLOBALS['schema_error'] : $GLOBALS['schema'];
	}

	public function fetch_all( $table, array $args = array() ) {
		if ( isset( $GLOBALS['linked_error'][ $table ] ) ) {
			return $GLOBALS['linked_error'][ $table ];
		}

		return isset( $GLOBALS['linked'][ $table ] ) ? $GLOBALS['linked'][ $table ] : array();
	}

	public function fetch_page( $table, array $args = array() ) {
		$GLOBALS['searched'][] = array(
			'table' => $table,
			'args'  => $args,
		);

		if ( $GLOBALS['refuse_search'] instanceof WP_Error ) {
			return $GLOBALS['refuse_search'];
		}

		$records = array();

		foreach ( $GLOBALS['by_email'] as $id ) {
			$records[] = array(
				'id'     => $id,
				'fields' => array( 'Email' => 'ada@example.test' ),
			);
		}

		return array(
			'records' => $records,
			'offset'  => null,
		);
	}

	public function create_records( $table, array $records ) {
		// What happens in the moment before Airtable answers, played once: the clock moving on.
		if ( is_callable( $GLOBALS['before_create'] ) ) {
			$run                      = $GLOBALS['before_create'];
			$GLOBALS['before_create'] = null;
			$run();
		}

		if ( $GLOBALS['refuse_create'] instanceof WP_Error ) {
			return $GLOBALS['refuse_create'];
		}

		foreach ( $records as $record ) {
			$GLOBALS['created'][] = $record;
		}

		return $GLOBALS['created_ids'];
	}

	public function update_records( $table, array $records ) {
		if ( $GLOBALS['refuse_update'] instanceof WP_Error ) {
			return $GLOBALS['refuse_update'];
		}

		$done = array();

		foreach ( $records as $record ) {
			$GLOBALS['updated'][]  = $record;
			$done[ $record['id'] ] = true;
		}

		return $done;
	}

	public static function table_in( array $schema, $table ) {
		$table = (string) $table;

		if ( isset( $schema[ $table ] ) && is_array( $schema[ $table ] ) ) {
			return $schema[ $table ];
		}

		return new WP_Error( 'wpcpm_airtable_no_table', 'The base has no table ' . $table . '.', array( 'table' => $table ) );
	}

	public function formula_in( $field, array $values, $lower = false, $trim = false ) {
		$values = array_values( array_filter( array_map( 'trim', array_map( 'strval', $values ) ), 'strlen' ) );

		if ( empty( $values ) ) {
			return '';
		}

		return 'TRIM(LOWER({' . $field . '})) = \'' . mb_strtolower( $values[0] ) . '\'';
	}

	public static function flatten( $value, $glue = ', ' ) {
		if ( is_array( $value ) ) {
			return implode( $glue, array_filter( array_map( 'strval', array_filter( $value, 'is_scalar' ) ), 'strlen' ) );
		}

		return is_scalar( $value ) ? (string) $value : '';
	}

	public static function is_record_id( $value ) {
		return is_scalar( $value ) && 1 === preg_match( self::RECORD_ID_PATTERN, trim( (string) $value ) );
	}
}

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-lock.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-typed-text.php';
// The count check the syncs ask before they take a role (1.123.58), and the count it is given.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sync-guard.php';
require_once __DIR__ . '/stubs/user-count-query.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-application.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-provision.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-airtable-row.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-spoken-languages.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-activation.php';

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

/** A choice list as the schema keeps one. */
function choices( array $names ) {
	return array(
		'choices' => array_map(
			function ( $name ) {
				return array( 'name' => $name );
			},
			$names
		),
	);
}

/** The bare schema, table id to table, as bin/test-mentor-airtable-row.php has it. */
function schema() {
	$columns = array(
		'Full Name'                                   => array( 'type' => 'singleLineText' ),
		'WordPress profile'                           => array( 'type' => 'url' ),
		'Email'                                       => array( 'type' => 'email' ),
		'Status'                                      => array(
			'type'    => 'singleSelect',
			'options' => choices( array( 'Interested', 'Vetted - positive', 'Active', 'Inactive' ) ),
		),
		'Country'                                     => array(
			'type'    => 'multipleRecordLinks',
			'options' => array( 'linkedTableId' => 'tblCOUNTRIES00001' ),
		),
		'Languages'                                   => array(
			'type'    => 'multipleRecordLinks',
			'options' => array( 'linkedTableId' => 'tblLANGUAGES00001' ),
		),
		'Contribution Area - Expertise'               => array(
			'type'    => 'multipleSelects',
			'options' => choices( array( 'Polyglots', 'Training' ) ),
		),
		'Available hours per week'                    => array( 'type' => 'number' ),
		'Teacher from a participating institution?'   => array(
			'type'    => 'singleSelect',
			'options' => choices( array( 'Yes', 'No' ) ),
		),
		"Anything else you\u{2019}d like us to know?" => array( 'type' => 'multilineText' ),
	);
	$linked  = array(
		'name'    => 'Linked',
		'primary' => 'Name',
		'fields'  => array( 'Name' => '' ),
		'columns' => array( 'Name' => array( 'type' => 'singleLineText' ) ),
		'ids'     => array(),
	);

	return array(
		'tblMENTORS0000001' => array(
			'name'    => 'Mentors',
			'primary' => 'Full Name',
			'fields'  => array_fill_keys( array_keys( $columns ), '' ),
			'columns' => $columns,
			'ids'     => array(),
		),
		'tblCOUNTRIES00001' => array_merge( $linked, array( 'name' => 'Countries' ) ),
		'tblLANGUAGES00001' => array_merge( $linked, array( 'name' => 'Languages' ) ),
	);
}

/** A site with no accounts and no applications, the stand-ins emptied, and the settings given. */
function fresh( array $settings = array() ) {
	$GLOBALS['settings']      = $settings;
	$GLOBALS['connected']     = true;
	$GLOBALS['opts']          = array();
	$GLOBALS['transients']    = array();
	$GLOBALS['posts']         = array();
	$GLOBALS['pmeta']         = array();
	$GLOBALS['users']         = array();
	$GLOBALS['umeta']         = array();
	$GLOBALS['next_id']       = 500;
	$GLOBALS['next_user']     = 1000;
	$GLOBALS['insert_error']  = null;
	$GLOBALS['queue']         = array();
	$GLOBALS['queue_held']    = false;
	$GLOBALS['slack']         = array();
	$GLOBALS['cache_deleted'] = array();
	$GLOBALS['before_create'] = null;
	unset( $GLOBALS['write_log'], $GLOBALS['events'], $GLOBALS['throw_on_write'] );

	$GLOBALS['wpdb']->statements = array();

	$GLOBALS['schema']        = schema();
	$GLOBALS['schema_error']  = null;
	$GLOBALS['linked']        = array(
		'tblCOUNTRIES00001' => array(
			array(
				'id'     => 'recCOUNTRYPL00001',
				'fields' => array( 'Name' => 'Poland' ),
			),
		),
		'tblLANGUAGES00001' => array(
			array(
				'id'     => 'recLANGENGLISH001',
				'fields' => array( 'Name' => 'English' ),
			),
			array(
				'id'     => 'recLANGPOLISH0001',
				'fields' => array( 'Name' => 'Polish' ),
			),
		),
	);
	$GLOBALS['linked_error']  = array();
	$GLOBALS['searched']      = array();
	$GLOBALS['by_email']      = array();
	$GLOBALS['created']       = array();
	$GLOBALS['created_ids']   = array( 'recNEWMENTOR00001' );
	$GLOBALS['updated']       = array();
	$GLOBALS['refuse_search'] = null;
	$GLOBALS['refuse_create'] = null;
	$GLOBALS['refuse_update'] = null;
}

/** The answers as the form stores them, as bin/test-mentor-airtable-row.php has them. */
function answers( array $more = array() ) {
	return array_merge(
		array(
			'name'      => 'Ada Example',
			'email'     => 'ada@example.test',
			'profile'   => 'ada-example',
			'country'   => 'Poland',
			'teacher'   => 'No',
			'languages' => array( 'English', 'Polish' ),
			'expertise' => array( 'Polyglots', 'Training' ),
			'hours'     => '2.5',
			'anything'  => 'Tom & Jerry\'s "quote", and a &lt; b, Zoë &amp; co.',
		),
		$more
	);
}

/**
 * An application with those answers, its address confirmed and the applicant selected: its ID. Not
 * `selected()`, which the stand-in already defines as WordPress's own form helper.
 */
function selected_app( array $more = array() ) {
	$id = WPCPM_Mentor_Application::store( answers( $more ), 'new', array(), array() );

	WPCPM_Mentor_Application::confirm( $id );
	WPCPM_Mentor_Application::decide( $id, WPCPM_Mentor_Application::STATE_SELECTED, WPCPM_Mentor_Application::EVENT_SELECTED, 1 );

	return $id;
}

/** The newest `$n` event names of an application, oldest of them first. */
function last_events( $id, $n ) {
	return array_slice( array_column( WPCPM_Mentor_Application::events( $id ), 'event' ), -$n );
}

/** The event `$back` rows from the newest (1 is the newest). */
function event_back( $id, $back ) {
	$events = WPCPM_Mentor_Application::events( $id );

	return $events[ count( $events ) - $back ];
}

/**
 * The mentors sync's revoke phase, run on its own, as a run that started at `$started` reaches it.
 *
 * The run read no mentor, which the count check would stop (1.123.58): it is accepted, so the step
 * reaches the accounts, which is what these checks read.
 */
function revoke( $started ) {
	$state  = array(
		'mentors'  => array(),
		'stats'    => WPCPM_Mentors_Sync::empty_stats(),
		'started'  => $started,
		'accepted' => true,
	);
	$method = new ReflectionMethod( 'WPCPM_Mentors_Sync', 'phase_revoke' );

	// Needed before PHP 8.1, and deprecated from 8.5, as bin/test-students-sync.php has it.
	if ( PHP_VERSION_ID < 80100 ) {
		$method->setAccessible( true );
	}
	$method->invokeArgs( null, array( &$state, array( 'on_inactive' => 'revoke' ) ) );

	return $state;
}

/** The lock row of an application, as the options table holds it, or null. */
function lock_row( $id ) {
	$name = WPCPM_Mentor_Application::lock_name( $id );

	return isset( $GLOBALS['opts'][ $name ] ) ? $GLOBALS['opts'][ $name ] : null;
}

// Every warning, notice and deprecation of the run is kept; the last check names any.
$php_warnings = array();

set_error_handler(
	static function ( $number, $message ) use ( &$php_warnings ) {
		$php_warnings[] = $message;

		return true;
	}
);

echo "=== The names ===\n";

ck( 'one lock per application, under the prefix the uninstaller sweeps, held ten minutes at most', array( WPCPM_Mentor_Application::LOCK_PREFIX, WPCPM_Mentor_Application::LOCK_TTL, WPCPM_Mentor_Application::lock_name( 501 ) ), array( 'wpcpm_mapp_lock_', 600, 'wpcpm_mapp_lock_501' ) );
ck( 'the application keeps its account, its Airtable row, its problem and when it was made a mentor as site fields',
	array( WPCPM_Mentor_Application::META_USER, WPCPM_Mentor_Application::META_AIRTABLE, WPCPM_Mentor_Application::META_PROBLEM, WPCPM_Mentor_Application::META_ACTIVATED_AT ),
	array( '_wpcpm_mapp_user', '_wpcpm_mapp_airtable', '_wpcpm_mapp_problem', '_wpcpm_mapp_activated' ) );
ck( 'and its history four events more',
	array( WPCPM_Mentor_Application::EVENT_AIRTABLE_WRITTEN, WPCPM_Mentor_Application::EVENT_AIRTABLE_REFUSED, WPCPM_Mentor_Application::EVENT_ALREADY_MENTOR, WPCPM_Mentor_Application::EVENT_AIRTABLE_SETTLED ),
	array( 'Airtable row written', 'Airtable row refused', 'already a mentor', 'Airtable row settled' ) );

echo "\n=== The switch ===\n";

fresh( array( 'mentor_activation_enabled' => false ) );
$off = selected_app();
$r   = WPCPM_Mentor_Activation::activate( $off, 0 );
ck( 'with Make mentors from applications off, nothing is made: no lock taken, no account, no row, no invitation',
	array( $r['outcome'], $GLOBALS['wpdb']->statements, count( $GLOBALS['users'] ), $GLOBALS['created'], $GLOBALS['queue'], WPCPM_Mentor_Application::state_of( get_post( $off ) ) ),
	array( 'off', array(), 0, array(), array(), 'selected' ) );
ck( 'and the answer says where the switch is', $r['message'], 'Nothing was done: Make mentors from applications is off, in Settings under Mentor applications.' );
ck( 'the switch is the setting, off unless it is switched on',
	array( WPCPM_Mentor_Activation::enabled(), ( function () { $GLOBALS['settings'] = array( 'mentor_activation_enabled' => true ); return WPCPM_Mentor_Activation::enabled(); } )(), ( function () { $GLOBALS['settings'] = array( 'mentor_activation_enabled' => null ); return WPCPM_Mentor_Activation::enabled(); } )() ),
	array( false, true, false ) );

echo "\n=== A new mentor ===\n";

fresh();
$ada = selected_app();
$r   = WPCPM_Mentor_Activation::activate( $ada, 0 );
$uid = $r['user_id'];
ck( 'the course shown, a selected applicant is made a mentor: an account named after their username, the new row\'s record id on it, the invitation queued once, the application active',
	array( $r['outcome'], $r['airtable'], get_userdata( $uid )->user_login, get_user_meta( $uid, 'wpcpm_mentor_record_id', true ), $GLOBALS['queue'], WPCPM_Mentor_Application::state_of( get_post( $ada ) ), WPCPM_Mentor_Application::user_of( get_post( $ada ) ) ),
	array( 'activated', 'created', 'ada-example', 'recNEWMENTOR00001', array( $uid ), 'active', $uid ) );
ck( 'the answer says the invitation was queued, and has nothing more to say', array( $r['invited'], $r['held'], $r['message'] ), array( true, '', '' ) );
ck( 'and nothing on the account holds the invitation back', isset( $GLOBALS['umeta'][ $uid ][ WPCPM_Mentor_Provision::USER_INVITE_HELD ] ), false );
ck( 'and the answer says the account was made, not linked', $r['linked'], false );
ck( 'its history says it was made a mentor by the daily check, then that the row was written; the account is no longer waiting for its row',
	array( last_events( $ada, 2 ), get_user_meta( $uid, WPCPM_Mentor_Provision::USER_ROW_PENDING, true ), get_user_meta( $uid, WPCPM_Mentor_Provision::USER_ACTIVATED_AT, true ) > 0 ),
	array( array( 'activated', 'Airtable row written' ), '', true ) );
ck( 'both by the daily check, which is nobody, with nothing left out of the row to say', array( event_back( $ada, 2 )['actor'], event_back( $ada, 1 )['actor'], event_back( $ada, 1 )['note'] ), array( 0, 0, '' ) );
ck( 'the row Airtable was sent is the one the answers make, and what is kept of the write says so',
	array( $GLOBALS['created'][0]['fields']['Full Name'], WPCPM_Mentor_Application::airtable_of( get_post( $ada ) )['state'], WPCPM_Mentor_Application::airtable_of( get_post( $ada ) )['record'] ),
	array( 'Ada Example', 'created', 'recNEWMENTOR00001' ) );
ck( 'what is kept of the write has every key, the time among them',
	array_keys( WPCPM_Mentor_Application::airtable_of( get_post( $ada ) ) ),
	array( 'state', 'how', 'record', 'error', 'left_out', 'at' ) );
ck( 'the moment it was made a mentor is kept on the application, and nothing is wrong with it',
	array( (int) get_post_meta( $ada, WPCPM_Mentor_Application::META_ACTIVATED_AT, true ) > 0, WPCPM_Mentor_Application::problem_of( get_post( $ada ) ) ),
	array( true, array() ) );
ck( 'the Slack message is told of the mentor made, as from an application', $GLOBALS['slack'], array( array( 'id' => 'app-' . $ada, 'name' => 'Ada Example', 'profile' => 'https://profiles.wordpress.org/ada-example/', 'source' => 'site' ) ) );
ck( 'and the lock is let go', lock_row( $ada ), null );
$r = WPCPM_Mentor_Activation::activate( $ada, 0 );
ck( 'a second activation of the same application leaves it alone and says so: no second account, row or invitation',
	array( $r['outcome'], count( $GLOBALS['created'] ), $GLOBALS['queue'], count( $GLOBALS['users'] ) ),
	array( 'already', 1, array( $uid ), 1 ) );
ck( 'in a sentence', $r['message'], 'This application was made a mentor already, so nothing was changed.' );
$r = WPCPM_Mentor_Activation::activate( WPCPM_Mentor_Application::store( answers(), 'new', array(), array() ), 0 );
ck( 'an application that is not selected is not made a mentor', array( $r['outcome'], $r['message'] ), array( 'not-selected', 'This application is not approved, so it was not made a mentor.' ) );
$r = WPCPM_Mentor_Activation::activate( 999999, 0 );
ck( 'and a number that is no application is nobody', array( $r['outcome'], $r['message'] ), array( 'unknown', 'There is no such mentor application.' ) );

fresh();
$GLOBALS['events'] = array();
$fresh_read        = selected_app();
WPCPM_Mentor_Activation::activate( $fresh_read, 0 );
ck( 'the application is read again once its lock is held: the lock is taken, then this request\'s copy of the row is dropped, before anything is read',
	array_slice( $GLOBALS['events'], 0, 2 ), array( 'lock insert', 'drop post_meta ' . $fresh_read ) );

fresh( array( 'send_welcome_email' => false ) );
$r = WPCPM_Mentor_Activation::activate( selected_app(), 0 );
ck( 'the invitation is queued with the sync\'s invitation emails off, since it carries the welcome', $GLOBALS['queue'], array( $r['user_id'] ) );

echo "\n=== Somebody the site or the table knows ===\n";

fresh();
an_account( 61, 'Cy Example', 'ada@example.test', array( 'subscriber' ), array( 'wpcpm_mentor_record_id' => 'recRETURNING00001', 'wpcpm_mentor_active' => 0 ) );
$cy = selected_app();
$r  = WPCPM_Mentor_Activation::activate( $cy, 0 );
ck( 'a former mentor is made a mentor again on their own account and their own row: its Status set back to Active, nothing created',
	array( $r['outcome'], $r['airtable'], $r['user_id'], $GLOBALS['created'], $GLOBALS['updated'], get_user_meta( 61, 'wpcpm_mentor_active', true ), WPCPM_Mentor_Application::airtable_of( get_post( $cy ) )['how'] ),
	array( 'activated', 'reactivated', 61, array(), array( array( 'id' => 'recRETURNING00001', 'fields' => array( 'Status' => 'Active' ) ) ), 1, 'reactivate' ) );
ck( 'and they are sent the invitation with the welcome again', array( $GLOBALS['queue'], $r['invited'] ), array( array( 61 ), true ) );
ck( 'and the answer says the account they had was linked, not made', $r['linked'], true );
ck( 'their own record id is trusted first: the table is not searched by the address', $GLOBALS['searched'], array() );

// The row an activation writes is its account's (1.123.58): a match waiting under Needs confirming for
// that record, on another account, is taken off the list, so Confirm cannot link a second account to it.
// A new mentor: the account is made with no record, and the row the activation writes is created
// as recNEWMENTOR00001, so only the row's write can take the match away.
fresh();
an_account( 62, 'Lee Login', 'other@example.test', array( 'subscriber' ) );
update_option( WPCPM_Mentor_Provision::OPT_UNCONFIRMED, array( 'recNEWMENTOR00001' => array( 'name' => 'Ada Example', 'profile' => '', 'user_id' => 62, 'at' => 1 ), 'recOTHERMENTOR001' => array( 'name' => 'Zoe Example', 'profile' => '', 'user_id' => 62, 'at' => 1 ) ) );
WPCPM_Mentor_Activation::activate( selected_app(), 0 );
ck( 'the record an activation writes is taken off Needs confirming, leaving the others waiting',
	array( array_keys( get_option( WPCPM_Mentor_Provision::OPT_UNCONFIRMED ) ), get_user_meta( 62, 'wpcpm_mentor_record_id', true ) ),
	array( array( 'recOTHERMENTOR001' ), '' ) );

fresh();
an_account( 64, 'Eli Example', 'ada@example.test', array( 'wpcpm_mentor' ), array( 'wpcpm_mentor_record_id' => 'recCURRENT0000001', 'wpcpm_mentor_active' => 1 ) );
$eli = selected_app();
$r   = WPCPM_Mentor_Activation::activate( $eli, 0 );
ck( 'a current mentor selected again is filed as already a mentor: nothing sent, nothing written, no Slack line',
	array( $r['outcome'], WPCPM_Mentor_Application::state_of( get_post( $eli ) ), last_events( $eli, 1 ), $GLOBALS['queue'], $GLOBALS['created'], $GLOBALS['updated'], $GLOBALS['slack'], WPCPM_Mentor_Application::airtable_of( get_post( $eli ) )['state'] ),
	array( 'already-mentor', 'active', array( 'already a mentor' ), array(), array(), array(), array(), 'already' ) );
ck( 'filed with their account and record, a dated index for the Activated list, and the note that says why nothing went',
	array( WPCPM_Mentor_Application::user_of( get_post( $eli ) ), WPCPM_Mentor_Application::airtable_of( get_post( $eli ) )['record'], (int) get_post_meta( $eli, WPCPM_Mentor_Application::META_ACTIVATED_AT, true ) > 0, event_back( $eli, 1 )['note'], $r['invited'] ),
	array( 64, 'recCURRENT0000001', true, 'A mentor on this site already: nothing was sent, and nothing was written to Airtable.', false ) );
ck( 'and the answer says so', $r['message'], 'The applicant is a mentor on this site already: the application is filed as already a mentor, and nothing was sent or written to Airtable.' );

fresh();
$GLOBALS['by_email'] = array( 'recADOPTED0000001' );
$fay                 = selected_app();
$r                   = WPCPM_Mentor_Activation::activate( $fay, 0 );
ck( 'a row that already holds the address is set back to Active and linked: one row for the person',
	array( $r['airtable'], get_user_meta( $r['user_id'], 'wpcpm_mentor_record_id', true ), $GLOBALS['created'], $GLOBALS['updated'] ),
	array( 'adopted', 'recADOPTED0000001', array(), array( array( 'id' => 'recADOPTED0000001', 'fields' => array( 'Status' => 'Active' ) ) ) ) );

fresh();
an_account( 71, 'Old Example', 'old-address@example.test', array( 'subscriber' ), array( 'wpcpm_mentor_record_id' => 'recHOLDER00000001', 'wpcpm_mentor_active' => 0 ) );
an_account( 72, 'Ada Example', 'ada@example.test', array( 'wpcpm_student' ) );
$GLOBALS['users'][71]->user_login = 'old-example';
$GLOBALS['by_email']              = array( 'recHOLDER00000001' );
$ho                               = selected_app();
$r                                = WPCPM_Mentor_Activation::activate( $ho, 0 );
ck( 'an account holding the record id of the Mentors row with the address, and another holding the address, resolve to the record holder: its own row set back to Active, and no second account gets the record id',
	array( $r['outcome'], $r['user_id'], $r['airtable'], get_user_meta( 72, 'wpcpm_mentor_record_id', true ), get_userdata( 72 )->roles, $GLOBALS['created'], $GLOBALS['updated'], count( $GLOBALS['users'] ), $GLOBALS['queue'] ),
	array( 'activated', 71, 'reactivated', '', array( 'wpcpm_student' ), array(), array( array( 'id' => 'recHOLDER00000001', 'fields' => array( 'Status' => 'Active' ) ) ), 2, array() ) );
ck( 'two accounts answering for one applicant hold the invitation, as a match by username alone does: nothing queued, the answer says it is held and why, and the application says how the account was found',
	array( $GLOBALS['queue'], $r['invited'], $r['held'], WPCPM_Mentor_Application::linked_by_of( get_post( $ho ) ), $r['message'] ),
	array( array(), false, 'record', 'record', 'Made a mentor, but the invitation is held: another account holds the applicant\'s address. Confirm which account is the person\'s, then press Send invite or Resend invite for them under Mentors.' ) );
ck( 'and the record holder\'s account is marked held, with the reason, so the bulk invite passes it over until it is sent from its row',
	array( get_user_meta( 71, WPCPM_Mentor_Provision::USER_INVITE_HELD, true ), isset( $GLOBALS['umeta'][ 72 ][ WPCPM_Mentor_Provision::USER_INVITE_HELD ] ) ),
	array( 'record', false ) );
ck( 'and the history says another account holds the applicant\'s address, so an Administrator confirms which account is the person\'s before pressing Resend invite',
	event_back( $ho, 2 )['note'],
	'Another account, "adaexample", holds the applicant\'s address. The account linked to the Mentors row with the applicant\'s address, "old-example", was made a mentor. Added the Mentor role to the existing account "old-example" (Ada Example). No invitation was sent: once it is confirmed which of the two accounts is the person\'s, press Send invite or Resend invite for them under Mentors.' );

fresh();
an_account( 74, 'Login Example', 'other@example.test', array( 'subscriber' ) );
an_account( 75, 'Old Example', 'older@example.test', array( 'subscriber' ), array( 'wpcpm_mentor_record_id' => 'recHOLDER00000004', 'wpcpm_mentor_active' => 0 ) );
$GLOBALS['users'][74]->user_login = 'ada-example';
$GLOBALS['users'][75]->user_login = 'old-example';
$GLOBALS['by_email']              = array( 'recHOLDER00000004' );
$by_name                          = selected_app();
$r                                = WPCPM_Mentor_Activation::activate( $by_name, 0 );
ck( 'another account named after the applicant\'s username, not holding the address, is said to be that, in the history and in the answer, and the invitation is held all the same',
	array( $r['user_id'], $GLOBALS['queue'], $r['held'], event_back( $by_name, 2 )['note'], $r['message'] ),
	array( 75, array(), 'record', 'Another account, "ada-example", is named after the applicant\'s WordPress.org username. The account linked to the Mentors row with the applicant\'s address, "old-example", was made a mentor. Added the Mentor role to the existing account "old-example" (Ada Example). No invitation was sent: once it is confirmed which of the two accounts is the person\'s, press Send invite or Resend invite for them under Mentors.', 'Made a mentor, but the invitation is held: another account is named after the applicant\'s WordPress.org username. Confirm which account is the person\'s, then press Send invite or Resend invite for them under Mentors.' ) );

fresh();
an_account( 76, 'Ada Example', 'ada@example.test', array( 'wpcpm_student' ) );
an_account( 77, 'Cur Example', 'current@example.test', array( 'wpcpm_mentor' ), array( 'wpcpm_mentor_record_id' => 'recHOLDER00000005', 'wpcpm_mentor_active' => 1 ) );
$GLOBALS['users'][77]->user_login = 'cur-example';
$GLOBALS['by_email']              = array( 'recHOLDER00000005' );
$cur                              = selected_app();
$r                                = WPCPM_Mentor_Activation::activate( $cur, 0 );
ck( 'a record holder who is a mentor already is filed as already a mentor, and the history never says it was made one',
	array( $r['outcome'], $r['user_id'], event_back( $cur, 1 )['note'], false === strpos( event_back( $cur, 1 )['note'], 'was made a mentor' ) ),
	array( 'already-mentor', 77, 'A mentor on this site already: nothing was sent, and nothing was written to Airtable. Another account, "adaexample", holds the applicant\'s address. The account linked to the Mentors row with the applicant\'s address, "cur-example", is a mentor on this site already.', true ) );

fresh();
an_account( 73, 'Ada Example', 'ada@example.test', array( 'subscriber' ), array( 'wpcpm_mentor_record_id' => 'recHOLDER00000003', 'wpcpm_mentor_active' => 0 ) );
$GLOBALS['by_email'] = array( 'recHOLDER00000003' );
$same                = WPCPM_Mentor_Activation::activate( selected_app(), 0 );
ck( 'when the account that holds the address also holds the row\'s record id, it is one account for the applicant, and the invitation goes as planned',
	array( $same['user_id'], $same['airtable'], $GLOBALS['queue'], $same['invited'], $same['held'], $same['message'] ),
	array( 73, 'reactivated', array( 73 ), true, '', '' ) );

fresh();
an_account( 62, 'Ada Example', 'ada@example.test', array( 'administrator' ) );
$adm = selected_app();
$r   = WPCPM_Mentor_Activation::activate( $adm, 0 );
ck( 'an Administrator who applied keeps their roles and is sent no invitation, and the activated event\'s note says why',
	array( WPCPM_Mentor_Application::user_of( get_post( $adm ) ), get_userdata( 62 )->roles, $GLOBALS['queue'], 'activated' === event_back( $adm, 2 )['event'] && false !== strpos( event_back( $adm, 2 )['note'], 'no invitation was sent' ), $r['invited'] ),
	array( 62, array( 'administrator' ), array(), true, false ) );
ck( 'which is no invitation held for a person to confirm', array( $r['held'], $r['message'], isset( $GLOBALS['umeta'][ 62 ][ WPCPM_Mentor_Provision::USER_INVITE_HELD ] ) ), array( '', '', false ) );
ck( 'in these words', event_back( $adm, 2 )['note'], 'The account is an Administrator\'s, which signs in already: no invitation was sent.' );

// The shared step never gives an Administrator the Mentor role, so an Administrator who is a mentor
// already is known by the record id and the active flag alone.
fresh();
an_account( 78, 'Ada Example', 'ada@example.test', array( 'administrator' ), array( 'wpcpm_mentor_record_id' => 'recADMINMENTOR001', 'wpcpm_mentor_active' => 1 ) );
$adm_mentor = selected_app();
$r          = WPCPM_Mentor_Activation::activate( $adm_mentor, 0 );
$counted    = array_sum( array_column( WPCPM_Mentor_Application::month_counts_of( get_post( $adm_mentor ) ), 'activated' ) );
ck( 'an Administrator who is a linked, active mentor already is filed as already a mentor: nothing sent, nothing written, no Slack line, not counted as made a mentor, roles untouched',
	array( $r['outcome'], $r['user_id'], last_events( $adm_mentor, 1 ), $GLOBALS['queue'], $GLOBALS['created'], $GLOBALS['updated'], $GLOBALS['searched'], $GLOBALS['slack'], $counted, get_userdata( 78 )->roles, WPCPM_Mentor_Application::airtable_of( get_post( $adm_mentor ) )['state'] ),
	array( 'already-mentor', 78, array( 'already a mentor' ), array(), array(), array(), array(), array(), 0, array( 'administrator' ), 'already' ) );

fresh();
an_account( 63, 'Ada Example', 'ada@example.test', array( 'wpcpm_student' ) );
ck( 'a student\'s account is linked, not duplicated', array( WPCPM_Mentor_Activation::activate( selected_app(), 0 )['user_id'], get_userdata( 63 )->roles, count( $GLOBALS['users'] ), $GLOBALS['queue'] ), array( 63, array( 'wpcpm_student', 'wpcpm_mentor' ), 1, array( 63 ) ) );

fresh();
an_account( 66, 'Hal Example', 'old-address@example.test', array( 'subscriber' ), array( 'wpcpm_mentor_record_id' => 'recRETURNING00001', 'wpcpm_mentor_profile' => 'https://profiles.wordpress.org/ada-example/' ) );
$GLOBALS['users'][66]->user_login = 'hal-old';
$r                                = WPCPM_Mentor_Activation::activate( selected_app(), 0 );
ck( 'an account found by its stored profile is the one made a mentor, with its own row: no second account by the new address',
	array( $r['user_id'], count( $GLOBALS['users'] ), $GLOBALS['updated'][0]['id'], $r['invited'] ),
	array( 66, 1, 'recRETURNING00001', true ) );

fresh();
an_account( 65, 'Gus Example', 'gus@example.test', array(), array() );
$GLOBALS['users'][65]->user_login = 'ada-example';
$gus                              = selected_app();
$r                                = WPCPM_Mentor_Activation::activate( $gus, 7, 'Wrote in on Monday.' );
ck( 'the press\'s note and what the provisioning noticed are kept in the history, by who pressed, and why no invitation went',
	array( event_back( $gus, 2 )['actor'], event_back( $gus, 2 )['note'] ),
	array( 7, 'Wrote in on Monday. Added the Mentor role to the existing account "ada-example" (Ada Example). Linked mentor record to the pre-existing account "ada-example" (Ada Example) by username. Confirm it is the same person. No invitation was sent, since a match by username alone may be somebody else: once that is confirmed, press Send invite or Resend invite for them under Mentors.' ) );
ck( 'an account found by its username alone is made a mentor and sent no invitation until a person confirms it is the same person',
	array( $r['outcome'], $r['user_id'], $GLOBALS['queue'], $r['invited'], WPCPM_Mentor_Application::linked_by_of( get_post( $gus ) ) ),
	array( 'activated', 65, array(), false, 'login' ) );
ck( 'and the answer says the invitation is held, and why',
	array( $r['held'], $r['message'] ),
	array( 'login', 'Made a mentor, but the invitation is held: the account was matched by its username alone. Confirm it is the same person, then press Send invite or Resend invite for them under Mentors.' ) );
ck( 'and the account is marked held, with the reason, so the bulk invite passes it over until it is sent from its row', get_user_meta( 65, WPCPM_Mentor_Provision::USER_INVITE_HELD, true ), 'login' );

// An account an earlier activation held, found by the address this time, is the person's: the
// invitation goes, and nothing holds it back any more.
fresh();
an_account( 79, 'Ada Example', 'ada@example.test', array( 'subscriber' ), array( WPCPM_Mentor_Provision::USER_INVITE_HELD => 'login' ) );
$r = WPCPM_Mentor_Activation::activate( selected_app(), 0 );
ck( 'an account held before, found by its address this time, is sent the invitation and is held no longer',
	array( $r['user_id'], $r['invited'], $GLOBALS['queue'], isset( $GLOBALS['umeta'][ 79 ][ WPCPM_Mentor_Provision::USER_INVITE_HELD ] ) ),
	array( 79, true, array( 79 ), false ) );

echo "\n=== How each account was found, for the Activated list ===\n";

fresh();
$made_new = selected_app();
WPCPM_Mentor_Activation::activate( $made_new, 0 );
an_account( 67, 'Ada Example', 'cy@example.test', array( 'subscriber' ) );
$by_mail = selected_app( array( 'email' => 'cy@example.test', 'profile' => 'cy-example' ) );
WPCPM_Mentor_Activation::activate( $by_mail, 0 );
an_account( 68, 'Ada Example', 'old-address@example.test', array( 'subscriber' ), array( 'wpcpm_mentor_profile' => 'https://profiles.wordpress.org/hal-example/' ) );
$by_profile = selected_app( array( 'email' => 'hal@example.test', 'profile' => 'hal-example' ) );
WPCPM_Mentor_Activation::activate( $by_profile, 0 );
an_account( 69, 'Old Example', 'older@example.test', array( 'subscriber' ), array( 'wpcpm_mentor_record_id' => 'recHOLDER00000002' ) );
$GLOBALS['by_email'] = array( 'recHOLDER00000002' );
$by_record           = selected_app( array( 'email' => 'new-address@example.test', 'profile' => 'old-example' ) );
$GLOBALS['queue']    = array();
$by_row              = WPCPM_Mentor_Activation::activate( $by_record, 0 );
ck( 'a new account, one found by the address, by the stored profile, by the record of the row that holds the address with no other account answering, and none yet for an application not made a mentor',
	array( WPCPM_Mentor_Application::linked_by_of( get_post( $made_new ) ), WPCPM_Mentor_Application::linked_by_of( get_post( $by_mail ) ), WPCPM_Mentor_Application::linked_by_of( get_post( $by_profile ) ), WPCPM_Mentor_Application::linked_by_of( get_post( $by_record ) ), WPCPM_Mentor_Application::user_of( get_post( $by_record ) ), WPCPM_Mentor_Application::linked_by_of( get_post( selected_app() ) ) ),
	array( 'created', 'email', 'profile', 'row', 69, '' ) );
ck( 'the record holder made a mentor with no other account answering for the applicant is sent the invitation as planned', array( $GLOBALS['queue'], $by_row['invited'], $by_row['held'] ), array( array( 69 ), true, '' ) );

echo "\n=== Airtable says no ===\n";

fresh();
$GLOBALS['refuse_create'] = new WP_Error( 'airtable', 'Airtable refused the write.' );
$bo                       = selected_app();
$r                        = WPCPM_Mentor_Activation::activate( $bo, 0 );
ck( 'Airtable refusing the row keeps nobody waiting: the account made, the invitation queued, the application active, the refusal on it in Airtable\'s words',
	array( $r['outcome'], $r['airtable'], WPCPM_Mentor_Application::state_of( get_post( $bo ) ), $GLOBALS['queue'], WPCPM_Mentor_Application::airtable_of( get_post( $bo ) )['state'], WPCPM_Mentor_Application::airtable_of( get_post( $bo ) )['error'], last_events( $bo, 1 ) ),
	array( 'activated', 'refused', 'active', array( $r['user_id'] ), 'refused', 'Airtable refused the write.', array( 'Airtable row refused' ) ) );
ck( 'the refusal is the event\'s note, by the daily check, and the answer says it', array( event_back( $bo, 1 )['note'], event_back( $bo, 1 )['actor'], $r['message'] ), array( 'Airtable refused the write.', 0, 'Made a mentor, but the Airtable row was not written: Airtable refused the write.' ) );
ck( 'the account holds no record id until the row is written, waits for its row, and is one with no row yet',
	array( get_user_meta( $r['user_id'], 'wpcpm_mentor_record_id', true ), get_user_meta( $r['user_id'], WPCPM_Mentor_Provision::USER_ROW_PENDING, true ), WPCPM_Mentor_Activation::unwritten_count() ),
	array( '', 1, 1 ) );
$GLOBALS['refuse_create'] = null;
$GLOBALS['events']        = array();
$again                    = WPCPM_Mentor_Activation::retry_airtable( $bo, 7 );
ck( 'Write the Airtable row again writes it, stores the record id on the account and says so, by whoever pressed',
	array( $again['outcome'], get_user_meta( $r['user_id'], 'wpcpm_mentor_record_id', true ), last_events( $bo, 1 ), event_back( $bo, 1 )['actor'], WPCPM_Mentor_Activation::unwritten_count(), get_user_meta( $r['user_id'], WPCPM_Mentor_Provision::USER_ROW_PENDING, true ) ),
	array( 'written', 'recNEWMENTOR00001', array( 'Airtable row written' ), 7, 0, '' ) );
ck( 'under the application\'s lock, read again once it is held, and in a sentence',
	array( array_slice( $GLOBALS['events'], 0, 2 ), $again['message'] ),
	array( array( 'lock insert', 'drop post_meta ' . $bo ), 'The Airtable row is written, and the mentor\'s account holds its record.' ) );
$second = WPCPM_Mentor_Activation::retry_airtable( $bo, 7 );
ck( 'and a second press writes nothing', array( $second['outcome'], count( $GLOBALS['created'] ), $second['message'] ), array( 'not-needed', 1, 'Nothing was written: the mentor\'s Airtable row needs nothing more.' ) );

fresh();
$GLOBALS['refuse_create'] = new WP_Error( 'airtable', 'Airtable refused the write.' );
$re                       = selected_app();
WPCPM_Mentor_Activation::activate( $re, 0 );
$refused_again = WPCPM_Mentor_Activation::retry_airtable( $re, 7 );
ck( 'a retry Airtable refuses again keeps the refusal, by who pressed, and says it', array( $refused_again['outcome'], $refused_again['message'], last_events( $re, 2 ), event_back( $re, 1 )['actor'], WPCPM_Mentor_Application::airtable_of( get_post( $re ) )['state'], count( $GLOBALS['queue'] ) ), array( 'refused', 'The Airtable row was not written: Airtable refused the write.', array( 'Airtable row refused', 'Airtable row refused' ), 7, 'refused', 1 ) );

fresh();
$GLOBALS['refuse_create'] = new WP_Error( 'airtable', 'The connection was reset.' );
$died                     = selected_app();
WPCPM_Mentor_Activation::activate( $died, 0 );
$GLOBALS['refuse_create'] = null;
$GLOBALS['by_email']      = array( 'recDIEDROW0000001' );
ck( 'a retry finds the row a request that died had made, by its address, and creates nothing',
	array( WPCPM_Mentor_Activation::retry_airtable( $died, 7 )['outcome'], $GLOBALS['created'], WPCPM_Mentor_Application::airtable_of( get_post( $died ) )['record'] ),
	array( 'written', array(), 'recDIEDROW0000001' ) );

fresh();
$GLOBALS['refuse_create'] = new WP_Error( 'airtable', 'Airtable refused the write.' );
$di                       = selected_app();
$r                        = WPCPM_Mentor_Activation::activate( $di, 0 );
update_user_meta( $r['user_id'], 'wpcpm_mentor_record_id', 'recBYHAND00000001' );
$GLOBALS['refuse_create'] = null;
$by_hand                  = WPCPM_Mentor_Activation::retry_airtable( $di, 7 );
ck( 'a row a person made by hand that the sync linked meanwhile is not written twice: the retry finds the account\'s record and writes nothing',
	array( $by_hand['outcome'], $GLOBALS['created'], WPCPM_Mentor_Application::airtable_of( get_post( $di ) )['state'], WPCPM_Mentor_Application::airtable_of( get_post( $di ) )['record'] ),
	array( 'not-needed', array(), 'found', 'recBYHAND00000001' ) );
ck( 'and the history says so, by who pressed, as settled and never as written', array( last_events( $di, 1 ), event_back( $di, 1 )['actor'], event_back( $di, 1 )['note'], get_user_meta( $r['user_id'], WPCPM_Mentor_Provision::USER_ROW_PENDING, true ), $by_hand['message'] ), array( array( 'Airtable row settled' ), 7, 'The account already holds its Airtable record; nothing was written.', '', 'Nothing was written: the mentor\'s account holds its Airtable record already.' ) );

fresh();
$GLOBALS['refuse_create'] = new WP_Error( 'airtable', 'Airtable refused the write.' );
$jo                       = selected_app();
$r                        = WPCPM_Mentor_Activation::activate( $jo, 0 );
$report                   = array();
WPCPM_Mentor_Provision::provision( array( 'record_id' => 'recBYHAND00000002', 'name' => 'Ada Example', 'profile' => 'https://profiles.wordpress.org/ada-example/', 'email' => 'ada@example.test' ), $report );
ck( 'once the sync links the account to a row, it is no longer one with no row, and the sync may revoke it as any other',
	array( get_user_meta( $r['user_id'], WPCPM_Mentor_Provision::USER_ROW_PENDING, true ), WPCPM_Mentor_Activation::unwritten_count() ), array( '', 0 ) );
$jo_events = WPCPM_Mentor_Application::events( $jo );
ck( 'and the application settles: its Airtable line reads found with that record, and the history says who may have linked it, by the site and never as a write',
	array( WPCPM_Mentor_Application::airtable_of( get_post( $jo ) )['state'], WPCPM_Mentor_Application::airtable_of( get_post( $jo ) )['record'], last_events( $jo, 1 ), end( $jo_events )['note'], end( $jo_events )['actor'] ),
	array( 'found', 'recBYHAND00000002', array( 'Airtable row settled' ), 'Linked by the mentors sync or by hand; nothing was written from here.', 0 ) );
$GLOBALS['settings']['application_approved_days'] = 30;
ck( 'so retention no longer keeps it for ever: past the approved days it goes, as any written one does', array( WPCPM_Mentor_Application::purge( time() + 31 * DAY_IN_SECONDS ), get_post( $jo ) ), array( 1, null ) );

fresh();
$GLOBALS['refuse_create'] = new WP_Error( 'airtable', 'Airtable refused the write.' );
$daily                    = selected_app();
$r                        = WPCPM_Mentor_Activation::activate( $daily, 0 );
$report                   = array();
WPCPM_Mentor_Provision::provision( array( 'record_id' => 'recBYHAND00000004', 'name' => 'Ada Example', 'profile' => 'https://profiles.wordpress.org/ada-example/', 'email' => 'ada@example.test' ), $report );
WPCPM_Mentor_Application::daily();
ck( 'the daily run settles a row the sync linked, so it no longer reads as refused', array( WPCPM_Mentor_Application::airtable_of( get_post( $daily ) )['state'], WPCPM_Mentor_Activation::settle_all() ), array( 'found', 0 ) );

fresh();
$GLOBALS['write_log']     = array();
$GLOBALS['refuse_create'] = new WP_Error( 'airtable', 'Airtable refused the write.' );
$ky                       = selected_app();
WPCPM_Mentor_Activation::activate( $ky, 0 );
ck( 'the account is marked as waiting for its row before the application says its row is pending',
	array_slice( array_values( array_intersect( $GLOBALS['write_log'], array( WPCPM_Mentor_Provision::USER_ROW_PENDING, WPCPM_Mentor_Application::META_AIRTABLE ) ) ), 0, 2 ),
	array( WPCPM_Mentor_Provision::USER_ROW_PENDING, WPCPM_Mentor_Application::META_AIRTABLE ) );
delete_user_meta( WPCPM_Mentor_Application::user_of( get_post( $ky ) ), WPCPM_Mentor_Provision::USER_ROW_PENDING );
update_user_meta( WPCPM_Mentor_Application::user_of( get_post( $ky ) ), 'wpcpm_mentor_record_id', 'recBYHAND00000003' );
$GLOBALS['opts'][ WPCPM_Mentor_Application::lock_name( $ky ) ] = (string) ( time() + 600 );
ck( 'settle() leaves an application whose lock another request holds', array( WPCPM_Mentor_Activation::settle( get_post( $ky ) ), WPCPM_Mentor_Application::airtable_of( get_post( $ky ) )['state'] ), array( false, 'refused' ) );
unset( $GLOBALS['opts'][ WPCPM_Mentor_Application::lock_name( $ky ) ] );
$GLOBALS['wpdb']->statements = array();
$GLOBALS['events']           = array();
ck( 'and settles it once the lock is free, read again under the lock', array( WPCPM_Mentor_Activation::settle( get_post( $ky ) ), WPCPM_Mentor_Application::airtable_of( get_post( $ky ) )['state'], array_slice( $GLOBALS['events'], 0, 2 ) ), array( true, 'found', array( 'lock insert', 'drop post_meta ' . $ky ) ) );

fresh();
$written = selected_app();
WPCPM_Mentor_Activation::activate( $written, 0 );
$GLOBALS['refuse_create'] = new WP_Error( 'airtable', 'Airtable refused the write.' );
$waiting                  = selected_app( array( 'email' => 'w1@example.test', 'profile' => 'waiting-one' ) );
WPCPM_Mentor_Activation::activate( $waiting, 0 );
$GLOBALS['wpdb']->statements = array();
ck( 'settle() asks no lock of an application with nothing to settle: a written row, or one still waiting for its row, as a screen draws them',
	array( WPCPM_Mentor_Activation::settle( get_post( $written ) ), WPCPM_Mentor_Activation::settle( get_post( $waiting ) ), WPCPM_Mentor_Activation::unwritten_count(), count( WPCPM_Mentor_Activation::activated_posts( 50 ) ), WPCPM_Mentor_Activation::settle_all(), $GLOBALS['wpdb']->statements ),
	array( false, false, 1, 2, 0, array() ) );

fresh();
$GLOBALS['refuse_create'] = new WP_Error( 'airtable', 'Airtable refused the write.' );
$lo                       = selected_app();
WPCPM_Mentor_Activation::activate( $lo, 0 );
unset( $GLOBALS['users'][ WPCPM_Mentor_Application::user_of( get_post( $lo ) ) ] );
$GLOBALS['settings']['application_approved_days'] = 30;
ck( 'an application whose account is gone settles as gone, so retention applies to it',
	array( WPCPM_Mentor_Activation::settle( get_post( $lo ) ), WPCPM_Mentor_Application::airtable_of( get_post( $lo ) )['state'], last_events( $lo, 1 ), event_back( $lo, 1 )['note'], WPCPM_Mentor_Application::purge( time() + 31 * DAY_IN_SECONDS ), get_post( $lo ) ),
	array( true, 'gone', array( 'Airtable row settled' ), 'The account made for this mentor no longer exists; nothing more is written for it.', 1, null ) );

fresh();
$GLOBALS['refuse_create'] = new WP_Error( 'airtable', 'Airtable refused the write.' );
$gone_retry               = selected_app();
WPCPM_Mentor_Activation::activate( $gone_retry, 0 );
unset( $GLOBALS['users'][ WPCPM_Mentor_Application::user_of( get_post( $gone_retry ) ) ] );
$GLOBALS['refuse_create'] = null;
$gone_press               = WPCPM_Mentor_Activation::retry_airtable( $gone_retry, 7 );
ck( 'Write the Airtable row again for an account that is gone writes nothing, and settles the row as gone',
	array( $gone_press['outcome'], $gone_press['message'], $GLOBALS['created'], WPCPM_Mentor_Application::airtable_of( get_post( $gone_retry ) )['state'] ),
	array( 'gone', 'The account made for this mentor no longer exists; nothing more is written for it.', array(), 'gone' ) );

fresh();
$GLOBALS['connected'] = false;
$ed                   = selected_app();
$r                    = WPCPM_Mentor_Activation::activate( $ed, 0 );
ck( 'with Airtable not connected the mentor is made and the refusal says so, and nothing is asked of Airtable',
	array( $r['outcome'], WPCPM_Mentor_Application::airtable_of( get_post( $ed ) )['error'], $GLOBALS['created'], $GLOBALS['updated'], $GLOBALS['searched'], $r['message'] ),
	array( 'activated', 'Airtable is not connected.', array(), array(), array(), 'Made a mentor, but the Airtable row was not written: Airtable is not connected.' ) );
$not_active = WPCPM_Mentor_Activation::retry_airtable( selected_app(), 7 );
ck( 'Write the Airtable row again is refused on an application that is not active', array( $not_active['outcome'], $not_active['message'] ), array( 'not-active', 'Only an application that was made a mentor has an Airtable row to write, and this one was not.' ) );
ck( 'and on a number that is no application', WPCPM_Mentor_Activation::retry_airtable( 999999, 7 )['outcome'], 'unknown' );
$GLOBALS['opts'][ WPCPM_Mentor_Application::lock_name( $ed ) ] = (string) ( time() + 600 );
$busy_press = WPCPM_Mentor_Activation::retry_airtable( $ed, 7 );
ck( 'and while another request holds the application, with nothing asked of Airtable', array( $busy_press['outcome'], $busy_press['message'], $GLOBALS['searched'] ), array( 'busy', 'Another request is working on this application at this moment, so nothing was done.', array() ) );

echo "\n=== The mentors sync meanwhile ===\n";

fresh();
an_account( 81, 'Waiting Example', 'w81@example.test', array( 'wpcpm_mentor' ), array( 'wpcpm_mentor_record_id' => 'recRETURNING00001', 'wpcpm_mentor_active' => 1, WPCPM_Mentor_Provision::USER_ROW_PENDING => 1 ) );
an_account( 82, 'Fresh Example', 'f82@example.test', array( 'wpcpm_mentor' ), array( 'wpcpm_mentor_record_id' => 'recNEWMENTOR00001', 'wpcpm_mentor_active' => 1, WPCPM_Mentor_Provision::USER_ACTIVATED_AT => time() ) );
an_account( 83, 'Gone Example', 'g83@example.test', array( 'wpcpm_mentor' ), array( 'wpcpm_mentor_record_id' => 'recGONE0000000001', 'wpcpm_mentor_active' => 1 ) );
an_account( 84, 'Earlier Example', 'e84@example.test', array( 'wpcpm_mentor' ), array( 'wpcpm_mentor_record_id' => 'recEARLIER0000001', 'wpcpm_mentor_active' => 1, WPCPM_Mentor_Provision::USER_ACTIVATED_AT => time() - DAY_IN_SECONDS ) );
revoke( time() - 60 );
ck( 'the mentors sync leaves an account alone while its row is not written, and one made a mentor during its run, and revokes the rest as before, one made a mentor before the run among them',
	array( get_user_meta( 81, 'wpcpm_mentor_active', true ), get_user_meta( 82, 'wpcpm_mentor_active', true ), get_user_meta( 83, 'wpcpm_mentor_active', true ), get_user_meta( 84, 'wpcpm_mentor_active', true ) ),
	array( 1, 1, 0, 0 ) );

fresh();
$GLOBALS['refuse_create'] = new WP_Error( 'airtable', 'Airtable refused the write.' );
$later_row                = selected_app();
$r                        = WPCPM_Mentor_Activation::activate( $later_row, 0 );
update_user_meta( $r['user_id'], WPCPM_Mentor_Provision::USER_ACTIVATED_AT, time() - DAY_IN_SECONDS );
$GLOBALS['refuse_create'] = null;
WPCPM_Mentor_Activation::retry_airtable( $later_row, 7 );
revoke( time() - 60 );
ck( 'a row written again after a sync run started keeps the mentor: the write stamps the account before its wait ends, so the run, which did not read the new row, passes it by',
	array( get_user_meta( $r['user_id'], WPCPM_Mentor_Provision::USER_ROW_PENDING, true ), get_user_meta( $r['user_id'], WPCPM_Mentor_Provision::USER_ACTIVATED_AT, true ) >= time() - 60, get_user_meta( $r['user_id'], 'wpcpm_mentor_active', true ) ),
	array( '', true, 1 ) );

fresh();
$GLOBALS['before_create'] = static function () {
	foreach ( array_keys( $GLOBALS['umeta'] ) as $account ) {
		$GLOBALS['umeta'][ $account ][ WPCPM_Mentor_Provision::USER_ACTIVATED_AT ] = time() - DAY_IN_SECONDS;
	}
};
$r = WPCPM_Mentor_Activation::activate( selected_app(), 0 );
revoke( time() - 60 );
ck( 'and so does a run that started between the activation and its own first write',
	array( $r['airtable'], get_user_meta( $r['user_id'], 'wpcpm_mentor_active', true ) ), array( 'created', 1 ) );

fresh();
$GLOBALS['refuse_create'] = new WP_Error( 'airtable', 'Airtable refused the write.' );
$found_row                = selected_app();
$r                        = WPCPM_Mentor_Activation::activate( $found_row, 0 );
update_user_meta( $r['user_id'], WPCPM_Mentor_Provision::USER_ACTIVATED_AT, time() - DAY_IN_SECONDS );
update_user_meta( $r['user_id'], 'wpcpm_mentor_record_id', 'recBYHAND00000005' );
WPCPM_Mentor_Activation::retry_airtable( $found_row, 7 );
revoke( time() - 60 );
ck( 'and so does a row the retry finds linked by hand, which ends the wait the same way', array( WPCPM_Mentor_Application::airtable_of( get_post( $found_row ) )['state'], get_user_meta( $r['user_id'], 'wpcpm_mentor_active', true ) ), array( 'found', 1 ) );

echo "\n=== Two at once ===\n";

fresh();
$fa   = selected_app();
$held = (string) ( time() + 600 );
$GLOBALS['opts'][ WPCPM_Mentor_Application::lock_name( $fa ) ] = $held;
$r = WPCPM_Mentor_Activation::activate( $fa, 0 );
ck( 'an activation already in hand is refused, and nothing is made', array( $r['outcome'], count( $GLOBALS['users'] ), $GLOBALS['created'], $GLOBALS['queue'], WPCPM_Mentor_Application::state_of( get_post( $fa ) ) ), array( 'busy', 0, array(), array(), 'selected' ) );
ck( 'and told it is in hand', $r['message'], 'Another request is making this applicant a mentor at this moment, so nothing was done.' );
ck( 'and the lock another request holds is left to it', lock_row( $fa ), $held );
ck( 'the lapse clock leaves an application whose activation is in hand', array( WPCPM_Mentor_Application::lapse( time() + 92 * DAY_IN_SECONDS ), WPCPM_Mentor_Application::state_of( get_post( $fa ) ), lock_row( $fa ) ), array( 0, 'selected', $held ) );
$GLOBALS['opts'][ WPCPM_Mentor_Application::lock_name( $fa ) ] = (string) ( time() - 1 );
ck( 'a lock left by a request that died is taken over once it has run out, and let go of after', array( WPCPM_Mentor_Activation::activate( $fa, 0 )['outcome'], lock_row( $fa ) ), array( 'activated', null ) );

fresh();
$late = selected_app();
$GLOBALS['events'] = array();
ck( 'the lapse clock takes the application\'s lock to lapse it, reads it again under the lock, and lets it go', array( WPCPM_Mentor_Application::lapse( time() + 92 * DAY_IN_SECONDS ), WPCPM_Mentor_Application::state_of( get_post( $late ) ), array_slice( $GLOBALS['events'], 0, 2 ), lock_row( $late ) ), array( 1, 'lapsed', array( 'lock insert', 'drop post_meta ' . $late ), null ) );

fresh();
$throws                    = selected_app();
$GLOBALS['throw_on_write'] = WPCPM_Mentor_Application::META_AIRTABLE;
$caught                    = '';
try {
	WPCPM_Mentor_Activation::activate( $throws, 0 );
} catch ( RuntimeException $e ) {
	$caught = $e->getMessage();
}
unset( $GLOBALS['throw_on_write'] );
ck( 'an activation that fails part way lets the application\'s lock go, and the failure reaches the caller', array( $caught, lock_row( $throws ) ), array( 'write refused: _wpcpm_mapp_airtable', null ) );

fresh();
$GLOBALS['refuse_create'] = new WP_Error( 'airtable', 'Airtable refused the write.' );
$throws                   = selected_app();
WPCPM_Mentor_Activation::activate( $throws, 0 );
$GLOBALS['refuse_create']  = null;
$GLOBALS['throw_on_write'] = WPCPM_Mentor_Application::META_AIRTABLE;
$caught                    = '';
try {
	WPCPM_Mentor_Activation::retry_airtable( $throws, 7 );
} catch ( RuntimeException $e ) {
	$caught = $e->getMessage();
}
unset( $GLOBALS['throw_on_write'] );
ck( 'so does a retry', array( $caught, lock_row( $throws ) ), array( 'write refused: _wpcpm_mapp_airtable', null ) );

fresh();
$GLOBALS['refuse_create'] = new WP_Error( 'airtable', 'Airtable refused the write.' );
$throws                   = selected_app();
$r                        = WPCPM_Mentor_Activation::activate( $throws, 0 );
delete_user_meta( $r['user_id'], WPCPM_Mentor_Provision::USER_ROW_PENDING );
update_user_meta( $r['user_id'], 'wpcpm_mentor_record_id', 'recBYHAND00000006' );
$GLOBALS['throw_on_write'] = WPCPM_Mentor_Application::META_AIRTABLE;
$caught                    = '';
try {
	WPCPM_Mentor_Activation::settle( get_post( $throws ) );
} catch ( RuntimeException $e ) {
	$caught = $e->getMessage();
}
unset( $GLOBALS['throw_on_write'] );
ck( 'and so does settling', array( $caught, lock_row( $throws ) ), array( 'write refused: _wpcpm_mapp_airtable', null ) );

echo "\n=== No account ===\n";

fresh();
$GLOBALS['insert_error'] = new WP_Error( 'existing_user_login', 'Sorry, that username already exists!' );
$gu                      = selected_app();
$r                       = WPCPM_Mentor_Activation::activate( $gu, 0 );
ck( 'an account WordPress will not make leaves the application selected, with why, and nothing goes to Airtable, the queue or Slack',
	array( $r['outcome'], WPCPM_Mentor_Application::state_of( get_post( $gu ) ), WPCPM_Mentor_Application::problem_of( get_post( $gu ) )['message'], $GLOBALS['created'], $GLOBALS['queue'], $GLOBALS['slack'] ),
	array( 'no-account', 'selected', 'Could not create the account "ada-example": Sorry, that username already exists!', array(), array(), array() ) );
ck( 'with when, and the answer says why in a sentence', array( WPCPM_Mentor_Application::problem_of( get_post( $gu ) )['at'] > 0, $r['message'] ), array( true, 'The account could not be made, so the application stays approved: Could not create the account "ada-example": Sorry, that username already exists!' ) );
$GLOBALS['insert_error'] = null;
ck( 'and once it can be made, the reason goes', array( WPCPM_Mentor_Activation::activate( $gu, 0 )['outcome'], WPCPM_Mentor_Application::problem_of( get_post( $gu ) ) ), array( 'activated', array() ) );

echo "\n=== The Activated list ===\n";

fresh();
$GLOBALS['refuse_create'] = new WP_Error( 'airtable', 'Airtable refused the write.' );
$first                    = selected_app();
WPCPM_Mentor_Activation::activate( $first, 0 );
$GLOBALS['refuse_create'] = null;
$later                    = array();
for ( $i = 0; $i < 51; $i++ ) {
	$one     = selected_app( array( 'email' => 'm' . $i . '@example.test', 'profile' => 'mentor-' . $i ) );
	$later[] = $one;
	WPCPM_Mentor_Activation::activate( $one, 0 );
	update_post_meta( $one, WPCPM_Mentor_Application::META_ACTIVATED_AT, time() + $i );
}
$drawn = array_map( function ( $p ) { return $p->ID; }, WPCPM_Mentor_Activation::activated_posts( 50 ) );
ck( 'the Activated list puts the row waiting for its Airtable write first, even behind 51 newer ones, then the newest',
	array( $drawn[0], $drawn[1], count( $drawn ) ), array( $first, end( $later ), 50 ) );
ck( 'and the rows with no row yet are the one waiting', array_map( function ( $p ) { return $p->ID; }, WPCPM_Mentor_Activation::unwritten() ), array( $first ) );

fresh();
$GLOBALS['refuse_create'] = new WP_Error( 'airtable', 'Airtable refused the write.' );
$older_wait               = selected_app();
WPCPM_Mentor_Activation::activate( $older_wait, 0 );
$newer_wait = selected_app( array( 'email' => 'n1@example.test', 'profile' => 'newer-one' ) );
WPCPM_Mentor_Activation::activate( $newer_wait, 0 );
$tied = selected_app( array( 'email' => 'n2@example.test', 'profile' => 'newer-two' ) );
WPCPM_Mentor_Activation::activate( $tied, 0 );
update_post_meta( $older_wait, WPCPM_Mentor_Application::META_ACTIVATED_AT, 1000 );
update_post_meta( $newer_wait, WPCPM_Mentor_Application::META_ACTIVATED_AT, 2000 );
update_post_meta( $tied, WPCPM_Mentor_Application::META_ACTIVATED_AT, 2000 );
ck( 'the rows waiting for their row are oldest first, a tie by the ID', array_map( function ( $p ) { return $p->ID; }, WPCPM_Mentor_Activation::unwritten() ), array( $older_wait, $newer_wait, $tied ) );
ck( 'and a bound of none still draws one', count( WPCPM_Mentor_Activation::activated_posts( 0 ) ), 1 );

echo "\n=== The record kept on the site ===\n";

/*
 * From the day the site keeps the mentors' record, the activation makes the mentor's record on the
 * site and writes no Airtable row; while the record is frozen for the move it does nothing. The
 * freeze is the plugin's own class; the mode, the keys, the imported application's key and the
 * mentor records are stood in whole, each only where the plugin's own is not loaded. The records'
 * stand-in keeps every write it is asked for, and the action the store fires after its lock, since
 * the shared stand-in's `do_action()` keeps nothing.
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
		public static function is_mentor_key( $value ): bool {
			return is_string( $value ) && 1 === preg_match( '/^(rec|mnt)[A-Za-z0-9]{14}\z/', $value );
		}
		public static function mint_mentor(): string {
			if ( ! empty( $GLOBALS['mint_throws'] ) ) {
				throw new Exception( 'There is no source of randomness.' );
			}

			$GLOBALS['minted'] = isset( $GLOBALS['minted'] ) ? $GLOBALS['minted'] + 1 : 1;

			return 'mntMINT' . sprintf( '%010d', $GLOBALS['minted'] );
		}
	}
}

if ( ! class_exists( 'WPCPM_People_Move' ) ) {
	/** The import of the applications: the key it stamps an application it made with, the real one's name. */
	final class WPCPM_People_Move {
		const META_IMPORTED = '_wpcpm_mapp_people_import';
	}
}

if ( ! class_exists( 'WPCPM_Mentor_Records' ) ) {
	/**
	 * The mentor records, at the store's contract as far as the activation reaches it: an account's one
	 * live record, a record by key or post, and the three writers, each kept in `$log` with what it was
	 * given. `insert()` refuses a key any record holds (`wpcpm_mrec_exists`) and an account that holds a
	 * live record (`wpcpm_mrec_twice`), as the store does under the key's lock; a refusal the suite plants
	 * in `$refuse` answers first and writes nothing. A callable in `$between` runs once inside `insert()`,
	 * after its checks and before its write, as another request would while this one holds a different
	 * key's lock. Every write that changed something fires `wpcpm_mentor_rec_changed`, kept in `$actions`.
	 */
	final class WPCPM_Mentor_Records {
		const ACTIVE   = 'active';
		const INACTIVE = 'inactive';

		public static $log     = array();
		public static $actions = array();
		public static $records = array();
		public static $refuse  = array();
		public static $between = null;
		public static $next    = 9000;

		public static function reset() {
			self::$log     = array();
			self::$actions = array();
			self::$records = array();
			self::$refuse  = array();
			self::$between = null;
			self::$next    = 9000;
		}

		/** A record the suite puts there, as a fill or an earlier activation left it: its post ID. */
		public static function plant( array $fields ) {
			$id                   = self::$next++;
			self::$records[ $id ] = array_merge(
				array(
					'key'         => '',
					'user_id'     => 0,
					'state'       => self::ACTIVE,
					'application' => 0,
					'removed'     => false,
				),
				$fields
			);

			return $id;
		}

		public static function for_user( $user_id ): int {
			foreach ( self::$records as $id => $record ) {
				if ( (int) $user_id > 0 && (int) $record['user_id'] === (int) $user_id && ! $record['removed'] && '' !== $record['key'] ) {
					return $id;
				}
			}

			return 0;
		}

		public static function find_by_key( $key, $with_removed = false ): int {
			foreach ( self::$records as $id => $record ) {
				if ( $record['key'] === $key && ( $with_removed || ! $record['removed'] ) ) {
					return $id;
				}
			}

			return 0;
		}

		public static function get( $post_id ): ?array {
			return isset( self::$records[ (int) $post_id ] ) ? array_merge( self::$records[ (int) $post_id ], array( 'post_id' => (int) $post_id ) ) : null;
		}

		public static function insert( array $fields, $actor = 0, $ground = 'system', $source = '' ) {
			self::$log[] = array( 'insert', $fields, $actor, $ground, $source );

			if ( isset( self::$refuse['insert'] ) ) {
				return self::$refuse['insert'];
			}

			if ( ! WPCPM_People_Keys::is_mentor_key( isset( $fields['key'] ) ? $fields['key'] : null ) ) {
				return new WP_Error( 'wpcpm_mrec_key', 'That is not a mentor key.' );
			}

			if ( 0 !== self::find_by_key( $fields['key'], true ) ) {
				return new WP_Error( 'wpcpm_mrec_exists', 'This mentor key is already in use.' );
			}

			$user_id = isset( $fields['user_id'] ) ? $fields['user_id'] : 0;

			if ( ! is_int( $user_id ) ) {
				return new WP_Error( 'wpcpm_mrec_field', 'The mentor record has no field user_id.' );
			}

			if ( $user_id > 0 && 0 !== self::for_user( $user_id ) ) {
				return new WP_Error( 'wpcpm_mrec_twice', 'This account already has a mentor record.' );
			}

			if ( is_callable( self::$between ) ) {
				$between       = self::$between;
				self::$between = null;
				$between();
			}

			$id = self::plant( array_merge( $fields, array( 'removed' => false ) ) );

			self::$actions[] = array( 'wpcpm_mentor_rec_changed', $fields['key'], array( 'made' => array( 'from' => false, 'to' => true ) ), $actor );

			return $id;
		}

		public static function set_state( $key, $state, array $args = array() ) {
			self::$log[] = array( 'set_state', $key, $state, $args );

			if ( isset( self::$refuse['set_state'] ) ) {
				return self::$refuse['set_state'];
			}

			$id = self::find_by_key( $key );

			if ( 0 === $id ) {
				return new WP_Error( 'wpcpm_mrec_unknown', 'The mentor record was not found.' );
			}

			if ( self::$records[ $id ]['state'] !== $state ) {
				self::$actions[]                = array( 'wpcpm_mentor_rec_changed', $key, array( 'state' => array( 'from' => self::$records[ $id ]['state'], 'to' => $state ) ), isset( $args['actor'] ) ? $args['actor'] : 0 );
				self::$records[ $id ]['state'] = $state;
			}

			return true;
		}

		public static function patch( $post_id, array $changes, $actor, $ground ) {
			self::$log[] = array( 'patch', $post_id, $changes, $actor, $ground );

			if ( isset( self::$refuse['patch'] ) ) {
				return self::$refuse['patch'];
			}

			if ( ! isset( self::$records[ (int) $post_id ] ) || self::$records[ (int) $post_id ]['removed'] ) {
				return new WP_Error( 'wpcpm_mrec_unknown', 'The mentor record was not found.' );
			}

			$diff = array();

			foreach ( $changes as $field => $to ) {
				if ( in_array( $field, array( 'key', 'state', 'airtable', 'source' ), true ) ) {
					return new WP_Error( 'wpcpm_mrec_field', 'The mentor record has no field ' . $field . '.' );
				}

				$from = isset( self::$records[ (int) $post_id ][ $field ] ) ? self::$records[ (int) $post_id ][ $field ] : '';

				if ( $from !== $to ) {
					$diff[ $field ]                          = array( 'from' => $from, 'to' => $to );
					self::$records[ (int) $post_id ][ $field ] = $to;
				}
			}

			if ( array() !== $diff ) {
				self::$actions[] = array( 'wpcpm_mentor_rec_changed', self::$records[ (int) $post_id ]['key'], $diff, $actor );
			}

			return $diff;
		}
	}
}

/** A value with every Unix time of this run written `T`, so a recording reads the same on every run. */
function untimed( $value ) {
	if ( is_array( $value ) ) {
		return array_map( 'untimed', $value );
	}

	if ( is_int( $value ) && abs( $value - time() ) < DAY_IN_SECONDS ) {
		return 'T';
	}

	if ( is_string( $value ) ) {
		return preg_replace_callback(
			'/\b\d{10}\b/',
			static function ( $digits ) {
				return abs( (int) $digits[0] - time() ) < DAY_IN_SECONDS ? 'T' : $digits[0];
			},
			$value
		);
	}

	return $value;
}

/**
 * What `activate()` does with the setting off and no freeze, for each of four outcomes: the answer,
 * every request to Airtable, every account and its meta, the application's meta and its history,
 * the order of the writes, the lock's statements, the invitations and the Slack lines.
 */
function off_recording() {
	$out = array();

	foreach ( array( 'activated', 'activated, the row refused', 'already-mentor', 'no-account' ) as $case ) {
		fresh();
		WPCPM_Mentor_Records::reset();

		if ( 'activated, the row refused' === $case ) {
			$GLOBALS['refuse_create'] = new WP_Error( 'airtable', 'Airtable refused the write.' );
		} elseif ( 'already-mentor' === $case ) {
			an_account( 64, 'Eli Example', 'eli@example.org', array( 'wpcpm_mentor' ), array( 'wpcpm_mentor_record_id' => 'recCURRENT0000001', 'wpcpm_mentor_active' => 1 ) );
		} elseif ( 'no-account' === $case ) {
			$GLOBALS['insert_error'] = new WP_Error( 'existing_user_login', 'Sorry, that username already exists!' );
		}

		$id                          = selected_app( array( 'email' => 'eli@example.org' ) );
		$GLOBALS['write_log']        = array();
		$GLOBALS['events']           = array();
		$GLOBALS['wpdb']->statements = array();
		$answer                      = WPCPM_Mentor_Activation::activate( $id, 7, 'Wrote in on Monday.' );

		$out[ $case ] = untimed(
			array(
				'answer'     => $answer,
				'searched'   => $GLOBALS['searched'],
				'created'    => $GLOBALS['created'],
				'updated'    => $GLOBALS['updated'],
				'accounts'   => array_map(
					static function ( $user ) {
						return array( $user->ID, $user->user_login, $user->user_email, $user->roles );
					},
					$GLOBALS['users']
				),
				'umeta'      => $GLOBALS['umeta'],
				'pmeta'      => $GLOBALS['pmeta'][ $id ],
				'writes'     => $GLOBALS['write_log'],
				'events'     => $GLOBALS['events'],
				'statements' => $GLOBALS['wpdb']->statements,
				'queue'      => $GLOBALS['queue'],
				'slack'      => $GLOBALS['slack'],
				'records'    => WPCPM_Mentor_Records::$log,
			)
		);
	}

	unset( $GLOBALS['write_log'], $GLOBALS['events'] );

	return $out;
}

$recording = off_recording();

// Whether the queue did not take the invitation is said since, and is false in each of the four: read here, and taken off
// so the pin compares the rest.
ck( 'none of the four misses its invitation because the queue was busy', array_column( array_column( $recording, 'answer' ), 'unqueued' ), array( false, false, false, false ) );
foreach ( array_keys( $recording ) as $case ) { unset( $recording[ $case ]['answer']['unqueued'] ); }

ck( 'the recording holds each of the four, with the answer today\'s code gives, and no mentor record is asked for',
	array_map( static function ( $one ) { return array( $one['answer']['outcome'], $one['answer']['airtable'], count( $one['created'] ), count( $one['writes'] ), $one['records'] ); }, $recording ),
	array(
		'activated'                  => array( 'activated', 'created', 1, 12, array() ),
		'activated, the row refused' => array( 'activated', 'refused', 0, 10, array() ),
		'already-mentor'             => array( 'already-mentor', '', 0, 5, array() ),
		'no-account'                 => array( 'no-account', '', 0, 1, array() ),
	) );
$as_recorded = static function ( $what ) use ( &$as_recorded ) {
	return is_array( $what ) ? array_map( $as_recorded, $what ) : ( is_string( $what ) ? str_replace( array( 'the application stays approved', 'This application is not approved, so' ), array( 'the application stays selected', 'This application is not selected, so' ), $what ) : $what );
};
ck( 'and, request for request and write for write, it is the recording taken on the code before the record was kept on the site',
	// The word a mentor application is approved by was selected until 1.123.174.
	md5( serialize( $as_recorded( $recording ) ) ),
	'6bd9ab037356a30ac3cdb09b812e66f8' );

/** A site whose record is kept on the site, or not, with no mentor record and no key minted yet. */
function site_world( $on_site = true, array $more = array() ) {
	fresh( array_merge( $on_site ? array( 'people_on_site' => true ) : array(), $more ) );
	WPCPM_Mentor_Records::reset();
	$GLOBALS['minted']      = 0;
	$GLOBALS['mint_throws'] = false;
	$GLOBALS['site_offset'] = 0;
}

/** The record frozen for the move until Monday 28 December, 02:00 UTC. */
function freeze_on() {
	update_option(
		WPCPM_People_Freeze::OPT,
		array(
			'since' => time() - 60,
			'until' => gmmktime( 2, 0, 0, 12, 28, 2026 ),
			'by'    => 1,
			'moved' => 0,
		)
	);
}

/** A selected applicant with a name in another script, a country, two languages and the sponsor answers. */
function zdzblo_app( array $more = array() ) {
	return selected_app(
		array_merge(
			array(
				'name'            => 'Źdźbło Łąkowe',
				'email'           => 'zdzblo@example.org',
				'profile'         => 'zdzblo-example',
				'country'         => 'Polska',
				'languages'       => array( 'Polski', 'English' ),
				'expertise'       => array( 'Polyglots' ),
				'hours'           => '4',
				'teacher'         => 'No',
				'anything'        => 'Weekends only',
				'sponsored'       => 'Yes',
				'sponsor_company' => 'Example Co',
			),
			$more
		)
	);
}

/** The writes the mentor records were asked for, by name. */
function record_writes() {
	return array_column( WPCPM_Mentor_Records::$log, 0 );
}

/** Whether any of the texts is anywhere in what the site kept: every post's meta, every account's meta, the options. */
function kept_anywhere( array $texts ) {
	$kept = serialize( array( $GLOBALS['pmeta'], $GLOBALS['umeta'], $GLOBALS['opts'] ) );

	foreach ( $texts as $text ) {
		if ( false !== strpos( $kept, $text ) ) {
			return true;
		}
	}

	return false;
}

$frozen_line = "The program's records are being moved to this site. You can read everything; saving comes back by Monday 28 December, 02:00\u{00A0}UTC.";

site_world( false );
$fz = selected_app();
freeze_on();
$GLOBALS['wpdb']->statements = array();
$r                           = WPCPM_Mentor_Activation::activate( $fz, 7, 'Wrote in on Monday.' );
ck( 'while the record is frozen, with the setting off, The course is completed makes nothing: no lock row taken, nothing asked of Airtable, no account, no record, the application selected',
	array( $r['outcome'], $GLOBALS['wpdb']->statements, $GLOBALS['searched'], $GLOBALS['created'], $GLOBALS['updated'], $GLOBALS['users'], $GLOBALS['umeta'], WPCPM_Mentor_Records::$log, WPCPM_Mentor_Application::state_of( get_post( $fz ) ), last_events( $fz, 1 ), $GLOBALS['queue'], $GLOBALS['slack'] ),
	array( 'frozen', array(), array(), array(), array(), array(), array(), array(), 'selected', array( 'selected' ), array(), array() ) );
ck( 'and it says what is true while nothing typed is kept: the freeze\'s line, read from the freeze', array( $r['message'], $r['message'] === WPCPM_People_Freeze::card_line() ), array( $frozen_line, true ) );
$GLOBALS['settings']['people_on_site'] = true;
ck( 'in site mode too, the freeze is asked first', array( WPCPM_Mentor_Activation::activate( $fz, 0 )['outcome'], WPCPM_Mentor_Records::$log, $GLOBALS['wpdb']->statements ), array( 'frozen', array(), array() ) );

site_world( false );
$GLOBALS['refuse_create'] = new WP_Error( 'airtable', 'Airtable refused the write.' );
$fzr                      = selected_app();
WPCPM_Mentor_Activation::activate( $fzr, 0 );
$GLOBALS['refuse_create']    = null;
$GLOBALS['searched']         = array();
$GLOBALS['wpdb']->statements = array();
$umeta_before                = $GLOBALS['umeta'];
freeze_on();
$r = WPCPM_Mentor_Activation::retry_airtable( $fzr, 7 );
ck( 'and Write the Airtable row again on an active one answers the same, asking nothing of Airtable and taking no lock',
	array( $r, $GLOBALS['searched'], $GLOBALS['created'], $GLOBALS['wpdb']->statements, $GLOBALS['umeta'] === $umeta_before, WPCPM_Mentor_Application::airtable_of( get_post( $fzr ) )['state'] ),
	array( array( 'outcome' => 'frozen', 'message' => $frozen_line ), array(), array(), array(), true, 'refused' ) );

site_world();
$z = zdzblo_app();
$r = WPCPM_Mentor_Activation::activate( $z, 0 );
$made = isset( WPCPM_Mentor_Records::$log[0] ) ? WPCPM_Mentor_Records::$log[0] : array( '', array(), null, null, null );
$key  = isset( $made[1]['key'] ) ? $made[1]['key'] : '';
ck( 'in site mode an applicant is made a mentor on the site\'s record: one insert, from the activation, by the site, active, of this application and the account made, under a new mentor key',
	array( record_writes(), $made[4], $made[2], $made[3], $made[1]['state'] ?? null, $made[1]['application'] ?? null, $made[1]['user_id'] ?? null, 1 === preg_match( '/^mnt[A-Za-z0-9]{14}\z/', $key ), abs( (int) ( $made[1]['since'] ?? 0 ) - time() ) <= 2 ),
	array( array( 'insert' ), 'activation', 0, 'system', 'active', $z, $r['user_id'], true, true ) );
ck( 'the record holds the answers as the fill keeps a mentor\'s: the name as typed, the address, the profile, the country and the hours as text, the languages and expertise as names, the answers and the sponsorship by their Mentors columns, non-empty ones only',
	array_diff_key( $made[1], array_flip( array( 'key', 'user_id', 'state', 'since', 'application' ) ) ),
	array(
		'name'        => 'Źdźbło Łąkowe',
		'email'       => 'zdzblo@example.org',
		'profile'     => 'https://profiles.wordpress.org/zdzblo-example/',
		'country'     => 'Polska',
		'languages'   => array( 'Polski', 'English' ),
		'expertise'   => array( 'Polyglots' ),
		'hours'       => '4',
		'answers'     => array(
			'Teacher from a participating institution?'   => 'No',
			"Anything else you\u{2019}d like us to know?" => 'Weekends only',
		),
		'sponsorship' => array(
			'Sponsored'       => 'Yes',
			'Sponsor company' => 'Example Co',
		),
	) );
// A language the applicant typed under Another language is an answer as the others are: it goes to the record as it was typed.
site_world();
WPCPM_Mentor_Activation::activate( zdzblo_app( array( 'languages' => array( 'English', "K'iche'" ) ) ), 0 );
ck( 'a language the applicant typed goes to the record with the ones of the list', WPCPM_Mentor_Records::$log[0][1]['languages'] ?? null, array( 'English', "K'iche'" ) );
site_world();
WPCPM_Spoken_Languages::add( 'Icelandic' );
$z = zdzblo_app( array( 'languages' => array( 'English', 'ICELANDIC', 'FAROESE' ) ) );
WPCPM_Mentor_Activation::activate( $z, 0 );
ck( 'one that is on the list by now goes there as the list spells it, one that is not as it was typed, and the application keeps both', array( WPCPM_Mentor_Records::$log[0][1]['languages'] ?? null, WPCPM_Mentor_Application::fields_of( WPCPM_Mentor_Application::application( $z ) )['languages'] ), array( array( 'English', 'Icelandic', 'FAROESE' ), array( 'English', 'ICELANDIC', 'FAROESE' ) ) );
WPCPM_Spoken_Languages::remove( 'Icelandic' );

site_world();
$z = zdzblo_app();
$r = WPCPM_Mentor_Activation::activate( $z, 0 );
$made = isset( WPCPM_Mentor_Records::$log[0] ) ? WPCPM_Mentor_Records::$log[0] : array( '', array(), null, null, null );
$key  = isset( $made[1]['key'] ) ? $made[1]['key'] : '';
ck( 'the account made holds the key, is a Mentor, waits for no Airtable row and is stamped as made a mentor now',
	array( get_user_meta( $r['user_id'], 'wpcpm_mentor_record_id', true ), get_userdata( $r['user_id'] )->roles, isset( $GLOBALS['umeta'][ $r['user_id'] ][ WPCPM_Mentor_Provision::USER_ROW_PENDING ] ), abs( (int) get_user_meta( $r['user_id'], WPCPM_Mentor_Provision::USER_ACTIVATED_AT, true ) - time() ) <= 2 ),
	array( $key, array( 'wpcpm_mentor' ), false, true ) );
ck( 'and nothing is asked of Airtable: no search, no row, no link names',
	array( $GLOBALS['searched'], $GLOBALS['created'], $GLOBALS['updated'] ),
	array( array(), array(), array() ) );
ck( 'the answer: made a mentor, no Airtable row, invited, nothing more to say',
	array( $r['outcome'], $r['airtable'], $r['invited'], $r['held'], $r['linked'], $r['message'], $GLOBALS['queue'], count( $GLOBALS['slack'] ) ),
	array( 'activated', '', true, '', false, '', array( $r['user_id'] ), 1 ) );
ck( 'the application is active, its row kept as the site\'s record, which waits for nothing: its history gains no Airtable event, and Write the Airtable row again has nothing to do',
	array( WPCPM_Mentor_Application::state_of( get_post( $z ) ), array_intersect_key( WPCPM_Mentor_Application::airtable_of( get_post( $z ) ), array_flip( array( 'state', 'how', 'record', 'error' ) ) ), WPCPM_Mentor_Application::row_unwritten( get_post( $z ) ), WPCPM_Mentor_Activation::unwritten_count(), last_events( $z, 1 ), WPCPM_Mentor_Activation::retry_airtable( $z, 7 )['outcome'] ),
	array( 'active', array( 'state' => 'site', 'how' => 'create', 'record' => $key, 'error' => '' ), false, 0, array( 'activated' ), 'not-needed' ) );
ck( 'the store fires its action once, for the record made',
	WPCPM_Mentor_Records::$actions,
	array( array( 'wpcpm_mentor_rec_changed', $key, array( 'made' => array( 'from' => false, 'to' => true ) ), 0 ) ) );
ck( 'an Administrator\'s press makes it on the manager ground, by who pressed',
	( function () {
		site_world();
		WPCPM_Mentor_Activation::activate( zdzblo_app(), 7 );
		return array( WPCPM_Mentor_Records::$log[0][2] ?? null, WPCPM_Mentor_Records::$log[0][3] ?? null );
	} )(),
	array( 7, 'manager' ) );

site_world();
$padded = zdzblo_app();
update_post_meta( $padded, WPCPM_People_Move::META_IMPORTED, ' recMNT00000000001 ' );
WPCPM_Mentor_Activation::activate( $padded, 0 );
$with_id = WPCPM_Mentor_Records::$log[0][1] ?? array();
site_world();
$nonsense = zdzblo_app();
update_post_meta( $nonsense, WPCPM_People_Move::META_IMPORTED, 'nonsense' );
WPCPM_Mentor_Activation::activate( $nonsense, 0 );
ck( 'an application the import made gives the record its Mentors row ID, trimmed; one that holds no such ID gives none',
	array( $with_id['airtable'] ?? null, array_key_exists( 'airtable', WPCPM_Mentor_Records::$log[0][1] ?? array( 'airtable' => null ) ) ),
	array( 'recMNT00000000001', false ) );
ck( 'the stand-in\'s name for the import\'s key is the plugin\'s',
	1 === preg_match( "/const META_IMPORTED = '" . preg_quote( WPCPM_People_Move::META_IMPORTED, '/' ) . "';/", (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-move.php' ) ),
	true );

$scripts = array();
foreach ( array( 'one' => 'Pădure Înaltă', 'two' => 'الواحة الخضراء', 'three' => '架空 花子' ) as $n => $script_name ) {
	site_world();
	$r                       = WPCPM_Mentor_Activation::activate( zdzblo_app( array( 'name' => $script_name, 'profile' => 'script-' . $n, 'email' => 'script' . $n . '@example.org' ) ), 0 );
	$scripts[ $script_name ] = WPCPM_Mentor_Records::get( WPCPM_Mentor_Records::for_user( $r['user_id'] ) )['name'] ?? null;
}
ck( 'names in other scripts are stored byte for byte', $scripts, array( 'Pădure Înaltă' => 'Pădure Înaltă', 'الواحة الخضراء' => 'الواحة الخضراء', '架空 花子' => '架空 花子' ) );

site_world();
an_account( 64, 'Eli Example', 'zdzblo@example.org', array( 'wpcpm_mentor' ), array( 'wpcpm_mentor_record_id' => 'mntSITE0000000001', 'wpcpm_mentor_active' => 1 ) );
WPCPM_Mentor_Records::plant( array( 'key' => 'mntSITE0000000001', 'user_id' => 64, 'application' => 77 ) );
$al = zdzblo_app();
$r  = WPCPM_Mentor_Activation::activate( $al, 0 );
ck( 'an account holding an active record and the Mentor role is filed as already a mentor, with its key: no record made, nothing sent, nothing asked of Airtable',
	array( $r['outcome'], $r['user_id'], record_writes(), $GLOBALS['queue'], $GLOBALS['slack'], $GLOBALS['searched'], array_intersect_key( WPCPM_Mentor_Application::airtable_of( get_post( $al ) ), array_flip( array( 'state', 'record' ) ) ), last_events( $al, 1 ) ),
	array( 'already-mentor', 64, array(), array(), array(), array(), array( 'state' => 'already', 'record' => 'mntSITE0000000001' ), array( 'already a mentor' ) ) );

// The move off Airtable gave each mentor's record the application of its address, a selected one too: a
// mentor made one before the move, whose application then waits for a course they have completed.
$moved = array();
foreach ( array(
	'a Mentor'         => array( 'wpcpm_mentor' ),
	'an Administrator' => array( 'administrator' ),
) as $kind => $held_roles ) {
	site_world();
	an_account( 68, 'Moved Example', 'zdzblo@example.org', $held_roles, array( 'wpcpm_mentor_record_id' => 'recMNT00000000002', 'wpcpm_mentor_active' => 1, WPCPM_Mentor_Provision::USER_ACTIVATED_AT => 1700000000 ) );
	$mv = zdzblo_app();
	update_post_meta( $mv, WPCPM_People_Move::META_IMPORTED, 'recMNT00000000002' );
	WPCPM_Mentor_Records::plant( array( 'key' => 'recMNT00000000002', 'user_id' => 68, 'application' => $mv ) );
	$r              = WPCPM_Mentor_Activation::activate( $mv, 0 );
	$moved[ $kind ] = array( $r['outcome'], $r['user_id'], record_writes(), $GLOBALS['queue'], $GLOBALS['slack'], (int) get_user_meta( 68, WPCPM_Mentor_Provision::USER_ACTIVATED_AT, true ), isset( $GLOBALS['umeta'][68][ WPCPM_Mentor_Provision::USER_INVITE_HELD ] ), WPCPM_Mentor_Application::state_of( get_post( $mv ) ), last_events( $mv, 1 ), WPCPM_Mentor_Activation::activate( $mv, 0 )['outcome'] );
}
$moved_quietly = array( 'already-mentor', 68, array(), array(), array(), 1700000000, false, 'active', array( 'already a mentor' ), 'already' );
ck( 'a mentor whose active record the move linked to this very application is filed as already a mentor: no second invitation, no Slack line, the day they were made one kept, and the application waits no more',
	$moved,
	array( 'a Mentor' => $moved_quietly, 'an Administrator' => $moved_quietly ) );

site_world();
an_account( 66, 'Ida Example', 'zdzblo@example.org', array( 'administrator' ) );
WPCPM_Mentor_Records::plant( array( 'key' => 'mntSITE0000000003', 'user_id' => 66 ) );
ck( 'and so is an Administrator\'s account holding an active record', array( WPCPM_Mentor_Activation::activate( zdzblo_app(), 0 )['outcome'], record_writes() ), array( 'already-mentor', array() ) );

site_world();
an_account( 65, 'Old Example', 'zdzblo@example.org', array( 'subscriber' ), array( 'wpcpm_mentor_record_id' => 'mntSITE0000000002', 'wpcpm_mentor_active' => 0 ) );
$old = WPCPM_Mentor_Records::plant( array( 'key' => 'mntSITE0000000002', 'user_id' => 65, 'state' => 'inactive', 'application' => 12 ) );
$in  = zdzblo_app();
$r   = WPCPM_Mentor_Activation::activate( $in, 7 );
ck( 'an account holding an inactive record is set back to active on that record, and the record names this application: no second record',
	array( WPCPM_Mentor_Records::$log, WPCPM_Mentor_Records::get( $old )['state'], WPCPM_Mentor_Records::get( $old )['application'], count( WPCPM_Mentor_Records::$records ) ),
	array(
		array(
			array( 'set_state', 'mntSITE0000000002', 'active', array( 'actor' => 7, 'ground' => 'manager' ) ),
			array( 'patch', $old, array( 'application' => $in ), 7, 'manager' ),
		),
		'active',
		$in,
		1,
	) );
ck( 'the mentor made again on their own account: linked, a Mentor, the key on it, invited, the application active',
	array( $r['outcome'], $r['user_id'], $r['linked'], $r['airtable'], get_userdata( 65 )->roles, get_user_meta( 65, 'wpcpm_mentor_record_id', true ), $GLOBALS['queue'], WPCPM_Mentor_Application::state_of( get_post( $in ) ), WPCPM_Mentor_Application::airtable_of( get_post( $in ) )['record'] ),
	array( 'activated', 65, true, '', array( 'subscriber', 'wpcpm_mentor' ), 'mntSITE0000000002', array( 65 ), 'active', 'mntSITE0000000002' ) );

$roles = array();
foreach ( array(
	'student'       => array( 'wpcpm_student' ),
	'Administrator' => array( 'administrator' ),
	'school member' => array( 'wpcpm_institution' ),
) as $kind => $held_roles ) {
	site_world();
	an_account( 90, 'Kept Example', 'zdzblo@example.org', $held_roles, 'student' === $kind ? array( 'wpcpm_student_record_id' => 'enrSITE0000000001' ) : array() );
	$r              = WPCPM_Mentor_Activation::activate( zdzblo_app(), 0 );
	$roles[ $kind ] = array( $r['outcome'], $r['user_id'], count( $GLOBALS['users'] ), get_userdata( 90 )->roles, get_user_meta( 90, 'wpcpm_mentor_record_id', true ), get_user_meta( 90, 'wpcpm_student_record_id', true ), WPCPM_Mentor_Records::$log[0][1]['user_id'] ?? null, $r['invited'] );
}
ck( 'an address whose account is a student\'s, an Administrator\'s or a school member\'s: that account is the mentor, no second one; it keeps its roles and keys, gains the Mentor role but for an Administrator, holds the new key, and is invited but for an Administrator',
	$roles,
	array(
		'student'       => array( 'activated', 90, 1, array( 'wpcpm_student', 'wpcpm_mentor' ), 'mntMINT0000000001', 'enrSITE0000000001', 90, true ),
		'Administrator' => array( 'activated', 90, 1, array( 'administrator' ), 'mntMINT0000000001', '', 90, false ),
		'school member' => array( 'activated', 90, 1, array( 'wpcpm_institution', 'wpcpm_mentor' ), 'mntMINT0000000001', '', 90, true ),
	) );

$erased_words = 'No mentor record was made: this person\'s record is being erased or was erased at their request, so the application stays approved. If the erasure is not finished, run it again in Tools > Erase Personal Data. If it is, this account cannot be a mentor again: withdraw the application.';
foreach ( array( 'set_state', 'patch' ) as $where ) {
	site_world();
	an_account( 67, 'Erased Example', 'zdzblo@example.org', array( 'subscriber' ), array( 'wpcpm_mentor_record_id' => 'mntSITE0000000004', 'wpcpm_mentor_active' => 0 ) );
	WPCPM_Mentor_Records::plant( array( 'key' => 'mntSITE0000000004', 'user_id' => 67, 'state' => 'inactive', 'application' => 12 ) );
	WPCPM_Mentor_Records::$refuse[ $where ] = new WP_Error( 'wpcpm_mrec_erased', 'The mentor record is erased.' );
	$re = zdzblo_app();
	$r  = WPCPM_Mentor_Activation::activate( $re, 0 );
	ck( 'a record whose erasure has begun, met while the mentor is made again (' . $where . '), says so and leaves the application selected, never "Try again"',
		array( $r['outcome'], $r['message'], WPCPM_Mentor_Application::state_of( get_post( $re ) ), WPCPM_Mentor_Application::problem_of( get_post( $re ) )['message'] ?? null ),
		array( 'no-account', $erased_words, 'selected', $erased_words ) );
}
WPCPM_Mentor_Records::$refuse = array();

// Every other refusal of the record's own store, met while the mentor is made again, keeps the old sentence: a record
// whose lock another request holds, a write the database refused.
$try_words = 'The mentor record could not be made, so the application stays approved. Try again in a minute.';
foreach ( array( 'set_state' => 'wpcpm_mrec_locked', 'patch' => 'wpcpm_mrec_write' ) as $where => $code ) {
	site_world();
	an_account( 67, 'Erased Example', 'zdzblo@example.org', array( 'subscriber' ), array( 'wpcpm_mentor_record_id' => 'mntSITE0000000004', 'wpcpm_mentor_active' => 0 ) );
	WPCPM_Mentor_Records::plant( array( 'key' => 'mntSITE0000000004', 'user_id' => 67, 'state' => 'inactive', 'application' => 12 ) );
	WPCPM_Mentor_Records::$refuse[ $where ] = new WP_Error( $code, 'Refused.' );
	$re = zdzblo_app();
	$r  = WPCPM_Mentor_Activation::activate( $re, 0 );
	ck( 'a record the store refuses with ' . $code . ', met while the mentor is made again (' . $where . '), says "Try again in a minute" and leaves the application selected, not the erased sentence',
		array( $r['outcome'], $r['message'], WPCPM_Mentor_Application::problem_of( get_post( $re ) )['message'] ?? null ),
		array( 'no-account', $try_words, $try_words ) );
}
WPCPM_Mentor_Records::$refuse = array();

$refused_words = array( 'This account already has a mentor record.', 'wpcpm_mrec_twice' );
site_world();
WPCPM_Mentor_Records::$refuse['insert'] = new WP_Error( 'wpcpm_mrec_twice', 'This account already has a mentor record.' );
$ri                                     = zdzblo_app();
$r                                      = WPCPM_Mentor_Activation::activate( $ri, 0 );
$account                                = WPCPM_Mentor_Application::user_of( get_post( $ri ) );
$made_by                                = $GLOBALS['users'] ? max( array_keys( $GLOBALS['users'] ) ) : 0;
ck( 'a record the store refuses leaves the application selected, with the record\'s sentence, never the store\'s words',
	array( $r['outcome'], $r['message'], WPCPM_Mentor_Application::state_of( get_post( $ri ) ), WPCPM_Mentor_Application::problem_of( get_post( $ri ) )['message'] ?? null, kept_anywhere( $refused_words ), $GLOBALS['queue'], $GLOBALS['slack'], $account ),
	array( 'no-account', 'The mentor record could not be made, so the application stays approved. Try again in a minute.', 'selected', 'The mentor record could not be made, so the application stays approved. Try again in a minute.', false, array(), array(), 0 ) );
ck( 'the account made is kept, a Mentor whose key names no record, so the Mentor Dashboard would open on no students; no invitation went',
	array( count( $GLOBALS['users'] ), get_userdata( $made_by )->roles, get_user_meta( $made_by, 'wpcpm_mentor_record_id', true ), WPCPM_Mentor_Records::find_by_key( 'mntMINT0000000001', true ), get_user_meta( $made_by, 'wpcpm_mentees', true ) ),
	array( 1, array( 'wpcpm_mentor' ), 'mntMINT0000000001', 0, '' ) );
WPCPM_Mentor_Records::$refuse = array();
$r                            = WPCPM_Mentor_Activation::activate( $ri, 0 );
ck( 'the next try takes the same account and a new key, which replaces the stamp that named no record: one account, one record, the application active',
	array( $r['outcome'], $r['user_id'], count( $GLOBALS['users'] ), count( WPCPM_Mentor_Records::$records ), get_user_meta( $made_by, 'wpcpm_mentor_record_id', true ), WPCPM_Mentor_Records::find_by_key( get_user_meta( $made_by, 'wpcpm_mentor_record_id', true ) ) > 0, WPCPM_Mentor_Application::state_of( get_post( $ri ) ), WPCPM_Mentor_Application::problem_of( get_post( $ri ) ) ),
	array( 'activated', $made_by, 1, 1, 'mntMINT0000000002', true, 'active', array() ) );

site_world();
$GLOBALS['mint_throws'] = true;
$mt                     = zdzblo_app();
$r                      = WPCPM_Mentor_Activation::activate( $mt, 0 );
ck( 'a key the site cannot make: nothing is written, no account, no record, the application selected, in its sentence',
	array( $r['outcome'], $r['message'], $GLOBALS['users'], WPCPM_Mentor_Records::$log, WPCPM_Mentor_Application::state_of( get_post( $mt ) ), WPCPM_Mentor_Application::problem_of( get_post( $mt ) ), $GLOBALS['umeta'] ),
	array( 'no-account', 'The site could not make a key for the mentor, so the application stays approved. Try again in a minute.', array(), array(), 'selected', array(), array() ) );

echo "\n=== The record kept on the site: a request that dies, and two at once ===\n";

site_world();
$kd                              = zdzblo_app();
WPCPM_Mentor_Records::$between   = static function () {
	throw new RuntimeException( 'the request died' );
};
$caught = '';
try {
	WPCPM_Mentor_Activation::activate( $kd, 0 );
} catch ( RuntimeException $e ) {
	$caught = $e->getMessage();
}
$first_account = $GLOBALS['users'] ? max( array_keys( $GLOBALS['users'] ) ) : 0;
ck( 'a request that dies between the account and the record lets the application\'s lock go and leaves the account holding a key no record holds',
	array( $caught, lock_row( $kd ), count( WPCPM_Mentor_Records::$records ), get_user_meta( $first_account, 'wpcpm_mentor_record_id', true ), WPCPM_Mentor_Application::state_of( get_post( $kd ) ) ),
	array( 'the request died', null, 0, 'mntMINT0000000001', 'selected' ) );
$r = WPCPM_Mentor_Activation::activate( $kd, 0 );
ck( 'the next try makes the same person a mentor once: the same account, one record under a new key, which the account holds, and one invitation',
	array( $r['outcome'], $r['user_id'], count( $GLOBALS['users'] ), count( WPCPM_Mentor_Records::$records ), get_user_meta( $first_account, 'wpcpm_mentor_record_id', true ), $GLOBALS['queue'] ),
	array( 'activated', $first_account, 1, 1, 'mntMINT0000000002', array( $first_account ) ) );

site_world();
$kr                        = zdzblo_app();
$GLOBALS['throw_on_write'] = WPCPM_Mentor_Application::META_USER;
$caught                    = '';
try {
	WPCPM_Mentor_Activation::activate( $kr, 0 );
} catch ( RuntimeException $e ) {
	$caught = $e->getMessage();
}
unset( $GLOBALS['throw_on_write'] );
$second_account = $GLOBALS['users'] ? max( array_keys( $GLOBALS['users'] ) ) : 0;
ck( 'a request that dies between the record and the application\'s own mark leaves the record made and the application selected',
	array( $caught, lock_row( $kr ), count( WPCPM_Mentor_Records::$records ), WPCPM_Mentor_Application::state_of( get_post( $kr ) ), $GLOBALS['queue'] ),
	array( 'write refused: _wpcpm_mapp_user', null, 1, 'selected', array() ) );
$r = WPCPM_Mentor_Activation::activate( $kr, 0 );
ck( 'the next try finishes it on that record: made a mentor, not filed as one already, no second record or account, the invitation sent once',
	array( $r['outcome'], $r['user_id'], record_writes(), count( WPCPM_Mentor_Records::$records ), count( $GLOBALS['users'] ), $GLOBALS['queue'], last_events( $kr, 1 ), WPCPM_Mentor_Application::airtable_of( get_post( $kr ) )['record'] ),
	array( 'activated', $second_account, array( 'insert' ), 1, 1, array( $second_account ), array( 'activated' ), 'mntMINT0000000001' ) );

site_world();
$kf                        = zdzblo_app();
$GLOBALS['throw_on_write'] = WPCPM_Mentor_Application::META_STATE;
$caught                    = '';
try {
	WPCPM_Mentor_Activation::activate( $kf, 0 );
} catch ( RuntimeException $e ) {
	$caught = $e->getMessage();
}
unset( $GLOBALS['throw_on_write'] );
$third_account = $GLOBALS['users'] ? max( array_keys( $GLOBALS['users'] ) ) : 0;
$no_hold       = ! isset( $GLOBALS['umeta'][ $third_account ][ WPCPM_Mentor_Provision::USER_INVITE_HELD ] );
$r             = WPCPM_Mentor_Activation::activate( $kf, 0 );
ck( 'a request that dies while the application is filed, the hold let go already, is finished by the next try too: the account on the application tells it, and the invitation goes once',
	array( $caught, $no_hold, $r['outcome'], $r['user_id'], count( WPCPM_Mentor_Records::$records ), count( $GLOBALS['users'] ), $GLOBALS['queue'] ),
	array( 'write refused: ' . WPCPM_Mentor_Application::META_STATE, true, 'activated', $third_account, 1, 1, array( $third_account ) ) );

site_world();
$twice                         = zdzblo_app();
$inner                         = array();
WPCPM_Mentor_Records::$between = static function () use ( $twice, &$inner ) {
	$inner[] = WPCPM_Mentor_Activation::activate( $twice, 0 )['outcome'];
};
$r = WPCPM_Mentor_Activation::activate( $twice, 7 );
ck( 'a press and the daily check at the same moment, or two presses in one second: the second waits on the application\'s lock, and there is one record, one account and one invitation',
	array( $r['outcome'], $inner, count( WPCPM_Mentor_Records::$records ), count( $GLOBALS['users'] ), $GLOBALS['queue'], WPCPM_Mentor_Activation::activate( $twice, 0 )['outcome'] ),
	array( 'activated', array( 'busy' ), 1, 1, array( $r['user_id'] ), 'already' ) );

// Two applications from one address, activated in the same moment, hold two applications' locks; the
// account's own lock, taken around reading its record and making one, keeps them to one record. The
// second, meeting the lock, waits like a held application, and is filed as already a mentor after.
site_world();
$one                           = zdzblo_app();
$other                         = zdzblo_app();
$inner                         = array();
WPCPM_Mentor_Records::$between = static function () use ( $other, &$inner ) {
	$inner[] = WPCPM_Mentor_Activation::activate( $other, 0 )['outcome'];
};
$r = WPCPM_Mentor_Activation::activate( $one, 0 );
ck( 'two applications of one address activated in the same moment: the second meets the account\'s lock and makes nothing, so one account holds one record',
	array( $r['outcome'], $inner, count( $GLOBALS['users'] ), count( WPCPM_Mentor_Records::$records ), WPCPM_Mentor_Application::state_of( get_post( $other ) ), lock_row( $other ) ),
	array( 'activated', array( 'busy' ), 1, 1, 'selected', null ) );
$second = WPCPM_Mentor_Activation::activate( $other, 0 );
ck( 'and its next try finds the first\'s record and files it as already a mentor: one record, one invitation',
	array( $second['outcome'], count( WPCPM_Mentor_Records::$records ), $GLOBALS['queue'] ),
	array( 'already-mentor', 1, array( $r['user_id'] ) ) );
ck( 'the account\'s lock is named beside the application\'s, under the prefix the uninstaller sweeps, and by the account',
	array( WPCPM_Mentor_Activation::ACCOUNT_LOCK, 0 === strpos( WPCPM_Mentor_Activation::ACCOUNT_LOCK, WPCPM_Mentor_Application::LOCK_PREFIX ), WPCPM_Mentor_Activation::account_lock_name( 42 ) ),
	array( 'wpcpm_mapp_lock_account_', true, 'wpcpm_mapp_lock_account_42' ) );
site_world();
an_account( 91, 'Held Example', 'zdzblo@example.org', array( 'wpcpm_student' ) );
$GLOBALS['opts'][ WPCPM_Mentor_Activation::account_lock_name( 91 ) ] = (string) ( time() + 600 );
$lk = zdzblo_app();
$r  = WPCPM_Mentor_Activation::activate( $lk, 0 );
ck( 'while another request holds the account\'s lock, nothing is written: busy, in its sentence, the application selected, the account as it was',
	array( $r['outcome'], $r['message'], WPCPM_Mentor_Records::$log, get_userdata( 91 )->roles, isset( $GLOBALS['umeta'][91] ) ? $GLOBALS['umeta'][91] : array(), WPCPM_Mentor_Application::state_of( get_post( $lk ) ), lock_row( $lk ), $GLOBALS['queue'] ),
	array( 'busy', 'Another request is making this applicant a mentor at this moment, so nothing was done.', array(), array( 'wpcpm_student' ), array(), 'selected', null, array() ) );
site_world();
$one = zdzblo_app();
WPCPM_Mentor_Activation::activate( $one, 0 );
ck( 'one after the other, the second application of a mentor is filed as already a mentor', array( WPCPM_Mentor_Activation::activate( zdzblo_app(), 0 )['outcome'], count( WPCPM_Mentor_Records::$records ) ), array( 'already-mentor', 1 ) );

echo "\n=== An invitation the queue did not take ===\n";

// Another request holds the queue's lock for as long as the site waits for it: the mentor is made, and nobody was told
// that no invitation is on its way.
$unsent = 'The invitation could not be queued: the queue was busy. Press Send invite or Resend invite for them under Mentors.';

foreach ( array( 'the record on the site', 'the record in Airtable' ) as $which ) {
	'the record on the site' === $which ? site_world() : fresh();
	$GLOBALS['queue_held'] = true;
	$qb                    = 'the record on the site' === $which ? zdzblo_app() : selected_app();
	$r                     = WPCPM_Mentor_Activation::activate( $qb, 7 );
	$told                  = array_values( array_filter( WPCPM_Mentor_Application::events( $qb ), static function ( $one ) { return 'invitation not queued' === $one['event']; } ) );
	ck( "$which: the mentor is made and the application filed all the same",
		array( $r['outcome'], WPCPM_Mentor_Application::state_of( get_post( $qb ) ), $GLOBALS['queue'], count( $GLOBALS['slack'] ) ), array( 'activated', 'active', array(), 1 ) );
	ck( '  the answer says that it was not queued, which is no invitation held, and what to do',
		array( $r['invited'], $r['unqueued'] ?? null, $r['held'], $r['message'] ), array( false, true, '', $unsent ) );
	ck( '  the history says it once, after the mentor was made, as the site\'s own line',
		array_map( static function ( $one ) { return array( $one['actor'], $one['note'] ); }, $told ), array( array( 0, 'The queue was busy. Press Send invite or Resend invite for them under Mentors.' ) ) );
	ck( '  nothing holds the account back, so every way to invite them is open', isset( $GLOBALS['umeta'][ $r['user_id'] ][ WPCPM_Mentor_Provision::USER_INVITE_HELD ] ), false );
}

fresh();
$GLOBALS['queue_held']    = true;
$GLOBALS['refuse_create'] = new WP_Error( 'airtable', 'Airtable refused the write.' );
$r                       = WPCPM_Mentor_Activation::activate( selected_app(), 0 );
ck( 'an Airtable row refused is said after it', $r['message'], $unsent . ' The Airtable row was not written: Airtable refused the write.' );

site_world();
an_account( 92, 'Waiting Example', 'zdzblo@example.org', array( 'wpcpm_student' ) );
$GLOBALS['queue']      = array( 92 );
$GLOBALS['queue_held'] = true;
$r                     = WPCPM_Mentor_Activation::activate( zdzblo_app(), 0 );
ck( 'an account that waits in the queue already gets its invitation, so nothing is said', array( $r['user_id'], $r['invited'], $r['unqueued'] ?? null, $r['message'] ), array( 92, true, false, '' ) );

site_world();
an_account( 93, 'Admin Example', 'zdzblo@example.org', array( 'administrator' ) );
$GLOBALS['queue_held'] = true;
$r                     = WPCPM_Mentor_Activation::activate( zdzblo_app(), 0 );
ck( 'an Administrator, who is sent none, is not said to miss one', array( $r['user_id'], $r['invited'], $r['unqueued'] ?? null, $r['message'] ), array( 93, false, false, '' ) );

echo "\n=== The record kept on the site: the invitation, another's record, the old rows, the words ===\n";

/** The accounts the invitation queue would send to: queued, and not held. */
function sendable() {
	return array_values(
		array_filter(
			$GLOBALS['queue'],
			static function ( $id ) {
				return ! isset( $GLOBALS['umeta'][ $id ][ WPCPM_Mentor_Provision::USER_INVITE_HELD ] );
			}
		)
	);
}

site_world( true, array( 'send_welcome_email' => true ) );
WPCPM_Mentor_Records::$refuse['insert'] = new WP_Error( 'wpcpm_mrec_write', 'The mentor record could not be written. Try again in a while.' );
$iv                                     = zdzblo_app();
$r                                      = WPCPM_Mentor_Activation::activate( $iv, 0 );
$made_by                                = $GLOBALS['users'] ? max( array_keys( $GLOBALS['users'] ) ) : 0;
ck( 'with invitation emails on, a record the store refuses sends nothing: the account made is held, so the queue passes it over',
	array( $r['outcome'], sendable(), isset( $GLOBALS['umeta'][ $made_by ][ WPCPM_Mentor_Provision::USER_INVITE_HELD ] ) ),
	array( 'no-account', array(), true ) );
WPCPM_Mentor_Records::$refuse = array();
$r                            = WPCPM_Mentor_Activation::activate( $iv, 0 );
ck( 'the next try lets the hold go and the invitation is queued once, and it answers as the account its own try made, not one linked',
	array( $r['outcome'], $r['user_id'], sendable(), $r['invited'], $r['linked'], WPCPM_Mentor_Application::linked_by_of( get_post( $iv ) ) ),
	array( 'activated', $made_by, array( $made_by ), true, false, 'created' ) );

site_world( true, array( 'send_welcome_email' => true ) );
$kv                            = zdzblo_app();
WPCPM_Mentor_Records::$between = static function () {
	throw new RuntimeException( 'the request died' );
};
try {
	WPCPM_Mentor_Activation::activate( $kv, 0 );
} catch ( RuntimeException $e ) {
	unset( $e );
}
$made_by = $GLOBALS['users'] ? max( array_keys( $GLOBALS['users'] ) ) : 0;
ck( 'a request that dies between the account and the record has already held the account: nothing will be sent',
	array( sendable(), isset( $GLOBALS['umeta'][ $made_by ][ WPCPM_Mentor_Provision::USER_INVITE_HELD ] ) ),
	array( array(), true ) );
$r = WPCPM_Mentor_Activation::activate( $kv, 0 );
ck( 'and the next try sends one invitation, as to an account made',
	array( $r['outcome'], sendable(), $r['linked'] ),
	array( 'activated', array( $made_by ), false ) );

site_world();
an_account( 92, 'Other Person', 'someone-else@example.org', array( 'subscriber' ) );
$GLOBALS['users'][92]->user_login = 'zdzblo-example';
$theirs                           = WPCPM_Mentor_Records::plant( array( 'key' => 'mntSITE0000000005', 'user_id' => 92, 'application' => 31 ) );
$by_login                         = zdzblo_app();
$r                                = WPCPM_Mentor_Activation::activate( $by_login, 0 );
ck( 'an account found by its username alone that holds another application\'s active record is a mentor already, whatever its roles: nothing patched, no role given, nothing sent',
	array( $r['outcome'], $r['user_id'], WPCPM_Mentor_Records::$log, WPCPM_Mentor_Records::get( $theirs )['application'], get_userdata( 92 )->roles, $GLOBALS['queue'] ),
	array( 'already-mentor', 92, array(), 31, array( 'subscriber' ), array() ) );

// The earlier window of the race: a second application of the same address runs in the moment right
// after the shared step made the account for the first, before the first locks it. The second links
// that account and makes the one record; the first then finds it and is filed as already a mentor.
site_world( true, array( 'send_welcome_email' => true ) );
$early_one          = zdzblo_app();
$early_two          = zdzblo_app();
$early_inner        = array();
$GLOBALS['on_queue'] = static function () use ( $early_two, &$early_inner ) {
	$early_inner[] = WPCPM_Mentor_Activation::activate( $early_two, 0 )['outcome'];
};
$r       = WPCPM_Mentor_Activation::activate( $early_one, 0 );
$made_by = $GLOBALS['users'] ? max( array_keys( $GLOBALS['users'] ) ) : 0;
ck( 'a second application of the address activated right after the account is made: it makes the one record, the first is filed as already a mentor, and one invitation goes, the account held no longer',
	array( $early_inner, $r['outcome'], count( $GLOBALS['users'] ), count( WPCPM_Mentor_Records::$records ), sendable(), isset( $GLOBALS['umeta'][ $made_by ][ WPCPM_Mentor_Provision::USER_INVITE_HELD ] ), get_user_meta( $made_by, 'wpcpm_mentor_record_id', true ) === ( array_values( WPCPM_Mentor_Records::$records )[0]['key'] ?? null ), lock_row( $early_one ), $GLOBALS['opts'][ WPCPM_Mentor_Activation::account_lock_name( $made_by ) ] ?? null ),
	array( array( 'activated' ), 'already-mentor', 1, 1, array( $made_by ), false, true, null, null ) );

// A new account whose lock another request holds by the time it is made: busy, with the account kept
// for the next try, which finishes on it as the account made.
site_world( true, array( 'send_welcome_email' => true ) );
$GLOBALS['opts'][ WPCPM_Mentor_Activation::account_lock_name( 1000 ) ] = (string) ( time() + 600 );
$bz = zdzblo_app();
$r  = WPCPM_Mentor_Activation::activate( $bz, 0 );
ck( 'a new account whose lock is found held answers busy: the account a Mentor, stamped with a key no record holds yet, held, kept on the application, which stays selected with no problem noted',
	array( $r['outcome'], array_keys( $GLOBALS['users'] ), get_userdata( 1000 )->roles, get_user_meta( 1000, 'wpcpm_mentor_record_id', true ), WPCPM_Mentor_Records::$records, get_user_meta( 1000, WPCPM_Mentor_Provision::USER_INVITE_HELD, true ), (int) get_post_meta( $bz, '_wpcpm_mapp_made_account', true ), WPCPM_Mentor_Application::state_of( get_post( $bz ) ), WPCPM_Mentor_Application::problem_of( get_post( $bz ) ), sendable() ),
	array( 'busy', array( 1000 ), array( 'wpcpm_mentor' ), 'mntMINT0000000001', array(), 'unrecorded', 1000, 'selected', array(), array() ) );
unset( $GLOBALS['opts'][ WPCPM_Mentor_Activation::account_lock_name( 1000 ) ] );
$r = WPCPM_Mentor_Activation::activate( $bz, 0 );
ck( 'and the next try makes the mentor on that account, as an account made: one record, one invitation, no lock left',
	array( $r['outcome'], $r['user_id'], $r['linked'], count( $GLOBALS['users'] ), count( WPCPM_Mentor_Records::$records ), sendable(), $GLOBALS['opts'][ WPCPM_Mentor_Activation::account_lock_name( 1000 ) ] ?? null, lock_row( $bz ) ),
	array( 'activated', 1000, false, 1, 1, array( 1000 ), null, null ) );

// An Administrator's account is never invited, so it is never held, at any point.
$admin_held = array();
site_world( true, array( 'send_welcome_email' => true ) );
an_account( 94, 'Admin Example', 'zdzblo@example.org', array( 'administrator' ) );
WPCPM_Mentor_Records::$refuse['insert'] = new WP_Error( 'wpcpm_mrec_write', 'The mentor record could not be written. Try again in a while.' );
$ad                                     = zdzblo_app();
$admin_held[]                           = WPCPM_Mentor_Activation::activate( $ad, 0 )['outcome'];
$admin_held[]                           = isset( $GLOBALS['umeta'][94][ WPCPM_Mentor_Provision::USER_INVITE_HELD ] );
WPCPM_Mentor_Records::$refuse           = array();
$admin_held[]                           = WPCPM_Mentor_Activation::activate( $ad, 0 )['outcome'];
$admin_held[]                           = isset( $GLOBALS['umeta'][94][ WPCPM_Mentor_Provision::USER_INVITE_HELD ] );
ck( 'an Administrator\'s account found for an applicant carries no hold after a refused record or after the mentor is made, and is never invited',
	array( $admin_held, $GLOBALS['queue'], get_userdata( 94 )->roles ),
	array( array( 'no-account', false, 'activated', false ), array(), array( 'administrator' ) ) );

site_world( false, array( 'mentor_activation_enabled' => false ) );
$sw = selected_app();
freeze_on();
ck( 'the freeze is asked before anything else: frozen with Make mentors from applications off answers frozen', WPCPM_Mentor_Activation::activate( $sw, 0 )['outcome'], 'frozen' );

site_world();
an_account( 93, 'Stamped Example', 'zdzblo@example.org', array( 'subscriber' ), array( 'wpcpm_mentor_record_id' => 'mntSITE0000000009' ) );
$r = WPCPM_Mentor_Activation::activate( zdzblo_app( array( 'profile' => '' ) ), 0 );
ck( 'a stamp taken off for the shared step is put back when the step then refuses the account',
	array( $r['outcome'], get_user_meta( 93, 'wpcpm_mentor_record_id', true ), WPCPM_Mentor_Records::$log ),
	array( 'no-account', 'mntSITE0000000009', array() ) );

site_world( false );
$GLOBALS['refuse_create'] = new WP_Error( 'airtable', 'Airtable refused the write.' );
$old_row                  = selected_app();
WPCPM_Mentor_Activation::activate( $old_row, 0 );
$GLOBALS['refuse_create']              = null;
$GLOBALS['searched']                   = array();
$GLOBALS['settings']['people_on_site'] = true;
$r                                     = WPCPM_Mentor_Activation::retry_airtable( $old_row, 7 );
ck( 'in site mode Write the Airtable row again on a row Airtable refused before the switch writes nothing and asks nothing',
	array( $r, $GLOBALS['searched'], $GLOBALS['created'], $GLOBALS['updated'], WPCPM_Mentor_Application::airtable_of( get_post( $old_row ) )['state'] ),
	array( array( 'outcome' => 'not-needed', 'message' => 'There is nothing to write: the mentor\'s record is on the site already.' ), array(), array(), array(), 'refused' ) );
$newer = selected_app( array( 'email' => 'newer@example.org', 'profile' => 'newer-example' ) );
WPCPM_Mentor_Activation::activate( $newer, 0 );
update_post_meta( $old_row, WPCPM_Mentor_Application::META_ACTIVATED_AT, 1000 );
update_post_meta( $newer, WPCPM_Mentor_Application::META_ACTIVATED_AT, 2000 );
$GLOBALS['settings']['people_on_site'] = false;
$off_order                             = array_map( function ( $p ) { return $p->ID; }, WPCPM_Mentor_Activation::activated_posts( 50 ) );
$GLOBALS['settings']['people_on_site'] = true;
ck( 'the Activated list puts the rows waiting for their row first with the setting off, and in site mode the newest made mentors first, with no such group',
	array( $off_order, array_map( function ( $p ) { return $p->ID; }, WPCPM_Mentor_Activation::activated_posts( 50 ) ) ),
	array( array( $old_row, $newer ), array( $newer, $old_row ) ) );

site_world();
an_account( 64, 'Eli Example', 'zdzblo@example.org', array( 'wpcpm_mentor' ) );
WPCPM_Mentor_Records::plant( array( 'key' => 'mntSITE0000000001', 'user_id' => 64, 'application' => 77 ) );
$al = zdzblo_app();
$r  = WPCPM_Mentor_Activation::activate( $al, 0 );
ck( 'in site mode a mentor already is told so without Airtable, in the answer and in the history',
	array( $r['message'], event_back( $al, 1 )['note'] ),
	array( 'The applicant is a mentor on this site already: the application is filed as already a mentor, and nothing was sent or changed.', 'A mentor on this site already: nothing was sent, and nothing was changed.' ) );

echo "\n=== What the step reaches ===\n";

ck( 'nothing was asked of WordPress that the stand-ins do not model', array( isset( $GLOBALS['unmodeled'] ) ? $GLOBALS['unmodeled'] : array(), $GLOBALS['wpdb']->unmodeled ), array( array(), array() ) );
ck( 'and the run raised no PHP warning or notice', $php_warnings, array() );

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILURE(S)', $fails ) : 'ALL PASS', $total );

exit( $fails ? 1 : 0 );
