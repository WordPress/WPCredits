<?php
/**
 * Does one run of the accounts check rebuild every gate from the site's own list, give a school its
 * first account, and take the accounts of one that has left the pipeline, and nothing else?
 *
 * The site's list is bin/fixtures/institutions-index-seed.json, written into the index before each run
 * (`keep_record()`). The other pieces of the module are stood in for at their contracts and record what
 * they were asked, which is what most of the assertions read: `rebuild()` called once per record with the
 * Drive link the index must not hold, `detach()` called for the members of an institution at `Not Moving
 * Forward` and of one the list does not hold, and not for the member of a Confirmed one. No Airtable
 * client is loaded or stood in for, so a run that made one would stop with a fatal error.
 *
 * The failure this pins hardest is the list lost: an index that reads as empty while agreements or
 * accounts stand must stop the run, or the revoke phase would take everybody's account.
 *
 * And the one invitation the sync sends at once, as the Students and Mentors syncs do for an
 * accounts list's row: refused for an account that is not there, one without the Institution
 * role and one sent an invitation inside the mail layer's gap, and otherwise one message and the
 * institutions' stamp, written by the mail layer's one stamping rule. The mail layer is stood in
 * for at the gap it keeps and the rule it stamps by.
 *
 * Run from the plugin root:  php bin/test-institutions-sync.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'MONTH_IN_SECONDS', 2592000 );

$GLOBALS['opts']     = array();
$GLOBALS['autoload'] = array();
$GLOBALS['cron']     = array();
$GLOBALS['users']    = array();
$GLOBALS['umeta']    = array();
$GLOBALS['calls']    = array();

class WP_Error {
	public $code = '';
	public $message = '';
	public $data = null;
	public function __construct( $c = '', $m = '', $d = null ) { $this->code = $c; $this->message = $m; $this->data = $d; }
	public function get_error_message() { return $this->message; }
	public function get_error_code() { return $this->code; }
	public function get_error_data() { return $this->data; }
}
class WP_User {
	public $ID = 0, $roles = array(), $display_name = '', $user_email = '', $user_login = '';
	public function __construct( $id = 0 ) {
		$this->ID = (int) $id;
		if ( isset( $GLOBALS['users'][ $this->ID ] ) ) {
			$this->roles      = $GLOBALS['users'][ $this->ID ]['roles'];
			$this->user_email = isset( $GLOBALS['users'][ $this->ID ]['email'] ) ? $GLOBALS['users'][ $this->ID ]['email'] : '';
			$this->user_login = isset( $GLOBALS['users'][ $this->ID ]['login'] ) ? $GLOBALS['users'][ $this->ID ]['login'] : '';
		}
	}
	public function exists() { return $this->ID > 0; }
}

function is_wp_error( $t ) { return $t instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function did_action( $hook ) { return 1; }
function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function absint( $v ) { return abs( (int) $v ); }
function is_email( $e ) { return false !== filter_var( (string) $e, FILTER_VALIDATE_EMAIL ) ? $e : false; }
function number_format_i18n( $n, $d = 0 ) { return (string) $n; }
function apply_filters( $t, $v ) { return $v; }
function add_action( $hook, $cb ) { $GLOBALS['calls']['add_action'][] = $hook; }
function remove_filter() { return true; }
// **Recorded, not dropped.** `wp_schedule_event()` below refuses a recurrence nothing has
// registered, and this plugin's three-hour recurrence exists only while
// `WPCPM_Students_Sync::cron_interval()` is on the `cron_schedules` filter. A stub that threw
// the callback away could not tell a sync that registers the interval before it schedules from
// one that leaves the site with no event at all.
// Keyed the way core keys a callback, so the same static method added twice is one registration
// and a check can say so.
function add_filter( $hook, $callback = null ) {
	$id = is_array( $callback ) ? $callback[0] . '::' . $callback[1] : (string) $callback;
	$GLOBALS['filters'][ $hook ][ $id ] = $callback;
}
// A name in `stale` reads as absent, as a stale cache can answer, while the table still holds it.
function get_option( $k, $d = false ) { if ( in_array( $k, (array) ( $GLOBALS['stale'] ?? array() ), true ) ) { return $d; } return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) {
	$GLOBALS['opts'][ $k ]     = $v;
	$GLOBALS['autoload'][ $k ] = $a;

	// What another request does the moment after this write: fired once, and forgotten (1.123.58).
	if ( isset( $GLOBALS['after_write'][ $k ] ) && is_callable( $GLOBALS['after_write'][ $k ] ) ) {
		$then = $GLOBALS['after_write'][ $k ];
		unset( $GLOBALS['after_write'][ $k ] );
		$then();
	}
	return true;
}
function add_option( $k, $v, $dep = '', $a = null ) {
	if ( array_key_exists( $k, $GLOBALS['opts'] ) ) {
		return false;
	}
	$GLOBALS['opts'][ $k ] = $v;
	return true;
}
function delete_option( $k ) {
	$GLOBALS['calls']['delete_option'][] = $k;
	$GLOBALS['calls']['order'][]         = 'delete ' . $k;
	// As core's: whether an option stood and was deleted. One another request deleted first answers false.
	if ( in_array( $k, (array) ( $GLOBALS['deleted_elsewhere'] ?? array() ), true ) ) {
		unset( $GLOBALS['opts'][ $k ] );
		return false;
	}
	$had = array_key_exists( $k, $GLOBALS['opts'] );
	unset( $GLOBALS['opts'][ $k ] );
	return $had;
}
function wp_next_scheduled( $hook ) { return isset( $GLOBALS['cron'][ $hook ] ) ? $GLOBALS['cron'][ $hook ] : false; }
/**
 * Core's four recurrences plus whatever the `cron_schedules` filter adds.
 *
 * This is the whole reason the filter matters: a recurrence WordPress cannot name here does
 * not exist, however carefully a constant spells it.
 */
function wp_get_schedules() {
	$schedules = array(
		'hourly'     => array( 'interval' => HOUR_IN_SECONDS ),
		'twicedaily' => array( 'interval' => 12 * HOUR_IN_SECONDS ),
		'daily'      => array( 'interval' => DAY_IN_SECONDS ),
		'weekly'     => array( 'interval' => 7 * DAY_IN_SECONDS ),
	);

	$filters = isset( $GLOBALS['filters']['cron_schedules'] ) ? $GLOBALS['filters']['cron_schedules'] : array();
	foreach ( $filters as $callback ) {
		$schedules = call_user_func( $callback, $schedules );
	}

	return $schedules;
}
// **Refuses an unregistered recurrence, the way core does**: `wp_schedule_event()` returns
// false and nothing is queued. The stub used to return true whatever it was handed, which hid
// the one request that gets this wrong - the activation request, where `plugins_loaded` has
// already fired, so `wpcpm_bootstrap()` has not run and nothing has added the filter yet.
function wp_schedule_event( $ts, $rec, $hook ) {
	$schedules = wp_get_schedules();

	if ( ! isset( $schedules[ $rec ] ) ) {
		return false;
	}

	$GLOBALS['cron'][ $hook ]            = $ts;
	$GLOBALS['cron_recurrence'][ $hook ] = $rec;
	return true;
}
function wp_schedule_single_event( $ts, $hook ) { $GLOBALS['cron'][ $hook ] = $ts; return true; }
// Clearing drops the recurrence with the event. Leaving it behind would let a schedule() that
// only cleared - and never rescheduled - still read as being on the right recurrence.
function wp_clear_scheduled_hook( $hook ) { unset( $GLOBALS['cron'][ $hook ], $GLOBALS['cron_recurrence'][ $hook ] ); return 0; }
function wp_get_schedule( $hook ) { return isset( $GLOBALS['cron_recurrence'][ $hook ] ) ? $GLOBALS['cron_recurrence'][ $hook ] : false; }
/**
 * The event as core reports it, which is how a recurrence is read back.
 *
 * An event scheduled before the recurrence was recorded reads as `daily`: that is the state a
 * site upgrading from an earlier version is in, and it is the state the migration has to notice.
 */
function wp_get_scheduled_event( $hook ) {
	if ( ! isset( $GLOBALS['cron'][ $hook ] ) ) {
		return false;
	}

	return (object) array(
		'hook'      => $hook,
		'timestamp' => $GLOBALS['cron'][ $hook ],
		'schedule'  => isset( $GLOBALS['cron_recurrence'][ $hook ] ) ? $GLOBALS['cron_recurrence'][ $hook ] : 'daily',
	);
}
// `$GLOBALS['ids_as_rows']` answers a request for IDs with rows, as WordPress can (see
// `WPCPM_Roles::id_of()`).
function get_users( $args ) {
	$ids = array();
	foreach ( $GLOBALS['users'] as $id => $user ) {
		if ( ! empty( $args['role'] ) && ! in_array( $args['role'], $user['roles'], true ) ) {
			continue;
		}
		$ids[] = ( ! empty( $GLOBALS['ids_as_rows'] ) && isset( $args['fields'] ) && 'ID' === $args['fields'] ) ? (object) array( 'ID' => (string) $id ) : $id;
	}
	return $ids;
}
function get_user_by( $field, $value ) {
	if ( 'id' === $field ) {
		return isset( $GLOBALS['users'][ (int) $value ] ) ? new WP_User( (int) $value ) : false;
	}
	foreach ( $GLOBALS['users'] as $id => $user ) {
		if ( 'email' === $field && isset( $user['email'] ) && strtolower( $user['email'] ) === strtolower( (string) $value ) ) {
			return new WP_User( $id );
		}
	}
	return false;
}
function username_exists( $login ) {
	foreach ( $GLOBALS['users'] as $id => $user ) {
		if ( isset( $user['login'] ) && $user['login'] === $login ) {
			return $id;
		}
	}
	return false;
}
function sanitize_user( $login, $strict = false ) { return preg_replace( '/[^a-z0-9 _.\-@]/i', '', (string) $login ); }
function wp_generate_password( $length = 12, $special = true, $extra = false ) { return str_repeat( 'x', (int) $length ); }
function get_user_meta( $id, $key = '', $single = false ) { return isset( $GLOBALS['umeta'][ (int) $id ][ $key ] ) ? $GLOBALS['umeta'][ (int) $id ][ $key ] : ''; }
function update_user_meta( $id, $key, $value ) { $GLOBALS['umeta'][ (int) $id ][ $key ] = $value; return true; }
/**
 * Core's new-user notification, recorded rather than sent: one invitation is one call, and what
 * each call was asked for is what the checks read.
 */
function wp_new_user_notification( $user_id, $deprecated = null, $notify = '' ) {
	$GLOBALS['calls']['wp_new_user_notification'][] = array( (int) $user_id, $deprecated, $notify );
}

/**
 * Creates an account, and can be made to fail or to die the way a real request can.
 *
 * `insert_fails` returns the WP_Error wp_insert_user() gives a duplicate login; `insert_dies`
 * throws, which is a request that never came back, so nothing after it in that tick runs and
 * the run state stays as the last completed slice left it.
 */
// The account's fields here are kept as they are handed over, so the slash is the identity
// (bin/test-insert-user.php holds the helper's slashed copy to core's, which unslashes it).
function wp_slash( $v ) { return $v; }
function wp_insert_user( $args ) {
	$GLOBALS['calls']['wp_insert_user'][] = $args;
	$n = count( $GLOBALS['calls']['wp_insert_user'] );

	if ( ! empty( $GLOBALS['insert_dies'] ) && (int) $GLOBALS['insert_dies'] === $n ) {
		throw new RuntimeException( 'the request died' );
	}

	if ( ! empty( $GLOBALS['insert_fails'] ) && (int) $GLOBALS['insert_fails'] === $n ) {
		return new WP_Error( 'existing_user_login', 'Sorry, that username already exists!' );
	}

	$id                     = 100 + $n;
	$GLOBALS['users'][ $id ] = array(
		'roles' => array( $args['role'] ),
		'email' => $args['user_email'],
		'login' => $args['user_login'],
	);

	return $id;
}

define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/' );
define( 'WPCPM_VERSION', 'test' );

/* ---- stand-ins for the other pieces, at their contracts -------------------- */

if ( ! class_exists( 'WPCPM_Mentors_Sync' ) ) {
	class WPCPM_Mentors_Sync {
		public static function is_record_id( $value ) {
			return (bool) preg_match( '/^rec[A-Za-z0-9]{14}$/', trim( (string) $value ) );
		}
	}
}

// The real class, not a stand-in. Since 1.98.2 the institutions sync reads its recurrence and
// its cycle origin from here, and a stub would let the two drift apart without a failure.
require_once dirname( __DIR__ ) . '/includes/modules/class-wpcpm-students-sync.php';
// And the count check whose stops its wait never retries (1.123.58).
require_once dirname( __DIR__ ) . '/includes/modules/class-wpcpm-sync-guard.php';

if ( ! class_exists( 'WPCPM_Countries' ) ) {
	class WPCPM_Countries {
		const OPT_NAME = 'wpcpm_countries';
		public static function all() {
			$stored = get_option( self::OPT_NAME );
			return isset( $stored['rows'] ) ? $stored['rows'] : array();
		}
		public static function name_of( $record_id ) {
			$rows = self::all();
			return isset( $rows[ $record_id ] ) ? $rows[ $record_id ]['name'] : '';
		}
	}
}

if ( ! class_exists( 'WPCPM_Institution_Agreement' ) ) {
	class WPCPM_Institution_Agreement {
		const STAGE_ORDER      = array( 'First Contact Made', 'Call Scheduled', 'Info Sent', 'Waiting on Reply', 'Under Review', 'Agreement Sent', 'Confirmed', 'Student' );
		const TERMINAL_STAGES  = array( 'Not Moving Forward', 'SPAM', 'Revisit Later' );
		const AIRTABLE_SETTLED = array( 'Accepted', 'On file' );
		const OPT_PREFIX    = 'wpcpm_agreement_';
		const RECORD_DOCUMENT = 'agreement_document';
		public static function option_name( $record_id ) { return self::OPT_PREFIX . $record_id; }
		public static function option( $record_id ) {
			$option = get_option( self::option_name( $record_id ) );
			return is_array( $option ) ? $option : null;
		}
		public static function rebuild( $record_id, array $airtable ) {
			$GLOBALS['calls']['rebuild'][ $record_id ] = $airtable;
			// A rebuild that answers nothing, as the real one does for a gate the site did not save and for a lock
			// another request held (`$GLOBALS['rebuild_refused']` names the schools).
			if ( in_array( $record_id, (array) ( $GLOBALS['rebuild_refused'] ?? array() ), true ) ) { return array(); }
			$settled = in_array( $airtable['status'], self::AIRTABLE_SETTLED, true ) && ( 'On file' !== $airtable['status'] || '' !== $airtable['document'] );
			$option  = array( 'v' => 1, 'settled' => $settled, 'airtable_status' => $airtable['status'], 'drive_url' => $airtable['document'], 'updated' => time() );
			update_option( self::option_name( $record_id ), $option, false );
			return $option;
		}
		/** Whether a status Airtable's cells hold settles an agreement, at the real class's contract (round 2, R1). */
		public static function status_settles( $status ) {
			return in_array( trim( (string) $status ), self::AIRTABLE_SETTLED, true );
		}
		public static function is_settled( $record_id ) {
			$option = get_option( self::option_name( $record_id ) );
			return is_array( $option ) && ! empty( $option['settled'] );
		}
		/** The index changes the agreement path owes (R2, Task 13): counted; `$GLOBALS['owed']` names the schools still owed. */
		public static function pay_index_debts() {
			$GLOBALS['calls']['pay_index_debts'] = ( $GLOBALS['calls']['pay_index_debts'] ?? 0 ) + 1;
			return 0;
		}
		/**
		 * Whether a school is still owed, asked by the rebuild slice in site mode. `$GLOBALS['write_meanwhile']` is an
		 * agreement write landing on a row after the records phase read the rows: patched in the moment it is first asked.
		 */
		public static function owes_index( $record_id ) {
			$GLOBALS['calls']['owes_index'][] = $record_id;
			if ( isset( $GLOBALS['write_meanwhile'][ $record_id ] ) ) {
				WPCPM_Institutions_Index::patch( $record_id, $GLOBALS['write_meanwhile'][ $record_id ] );
				// The write's own rebuild leaves the option at the status it wrote, as every agreement path does; set here
				// without a `rebuild` call, so the run's own rebuild is still the one the checks read (the outside review, O1).
				$written = $GLOBALS['write_meanwhile'][ $record_id ]['agreement']['status'] ?? null;
				if ( null !== $written && is_array( $GLOBALS['opts'][ self::option_name( $record_id ) ] ?? null ) ) {
					$GLOBALS['opts'][ self::option_name( $record_id ) ]['airtable_status'] = $written;
				}
				unset( $GLOBALS['write_meanwhile'][ $record_id ] );
			}
			return in_array( $record_id, (array) ( $GLOBALS['owed'] ?? array() ), true );
		}
		/** The record IDs owed a change, read once for a list of schools (1.123.102, Part C1): counted, as `owes_index()` is. */
		public static function records_owing_index() {
			$GLOBALS['calls']['records_owing_index'] = ( $GLOBALS['calls']['records_owing_index'] ?? 0 ) + 1;
			return array_values( array_map( 'strval', (array) ( $GLOBALS['owed'] ?? array() ) ) );
		}
		/** The record's Drive link, as the real one reads it from the site's answers (`$GLOBALS['site_answers']`). */
		public static function record_document( $record_id ) {
			$kept = $GLOBALS['site_answers'][ (string) $record_id ] ?? array();
			return isset( $kept[ self::RECORD_DOCUMENT ] ) ? trim( (string) $kept[ self::RECORD_DOCUMENT ] ) : '';
		}
		/** A school's index change owed, paid (R2, Task 13): noted; `$GLOBALS['pays']` names the schools a pay clears. */
		public static function keep_index( $record, array $changed, $confirm = '', $ground = '' ) {
			$GLOBALS['calls']['keep_index'][] = (string) $record;
			if ( in_array( (string) $record, (array) ( $GLOBALS['pays'] ?? array() ), true ) ) {
				$GLOBALS['owed'] = array_values( array_diff( (array) ( $GLOBALS['owed'] ?? array() ), array( (string) $record ) ) );
				return true;
			}
			return false;
		}
		public static function stored_records() {
			$out = array();
			foreach ( array_keys( $GLOBALS['opts'] ) as $name ) {
				if ( 0 === strpos( $name, self::OPT_PREFIX ) ) {
					$suffix = substr( $name, strlen( self::OPT_PREFIX ) );
					if ( WPCPM_Mentors_Sync::is_record_id( $suffix ) ) {
						$out[] = $suffix;
					}
				}
			}
			return $out;
		}
	}
}

if ( ! class_exists( 'WPCPM_Mail' ) ) {
	// The one key this suite's stand-in for the stamping rule writes: a key under it was written by
	// the rule and by no caller. Which keys the real rule writes is bin/test-mail.php's to pin.
	define( 'WPCPM_TEST_RULE_STAMP', 'wpcpm_test_rule_stamp' );

	/**
	 * The invitation queue: what matters here is who was queued, and that it was queued once.
	 *
	 * And the gap the mail layer keeps between two invitations to one account, answered as it
	 * answers it: from the latest of the four stamps (bin/stubs/stamps.php, the map every stand-in
	 * mail class reads), whichever audience's it is, refused with the mail layer's code while the
	 * gap runs. And its one stamping rule, which notes each account it is asked to stamp and the
	 * moment it is given (0 for now, which the real rule reads as the time of the call), and writes
	 * the one key WPCPM_TEST_RULE_STAMP at that moment, which the gap reads beside the four. And the
	 * rule a sync hands one account's invitation to (`send_invite_now()`), answered as the real one
	 * answers it, by that gap, core's notification to the account alone and that stamping rule, with
	 * each account handed to it noted. Its lock is bin/test-mail.php's to pin.
	 */
	class WPCPM_Mail {
		const INVITE_GAP = 900;
		public static function stamp_invited( WP_User $user, $time = 0 ) {
			$GLOBALS['calls']['stamp_invited'][]    = (int) $user->ID;
			$GLOBALS['calls']['stamp_invited_at'][] = (int) $time;
			update_user_meta( $user->ID, WPCPM_TEST_RULE_STAMP, $time ? (int) $time : time() );
			return array( WPCPM_TEST_RULE_STAMP );
		}
		public static function queue_invites( array $user_ids ) {
			$GLOBALS['calls']['queue_invites'][] = array_values( array_map( 'intval', $user_ids ) );
			return count( $user_ids );
		}
		public static function may_invite( $user_id ) {
			$last = 0;
			foreach ( array_merge( array_values( WPCPM_STUB_STAMPS ), array( WPCPM_TEST_RULE_STAMP ) ) as $meta ) {
				$last = max( $last, (int) get_user_meta( (int) $user_id, $meta, true ) );
			}
			$wait = $last ? $last + self::INVITE_GAP - time() : 0;
			return $wait <= 0 ? true : new WP_Error( 'wpcpm_invite_too_soon', 'This person was sent an invitation less than 15 minutes ago.', array( 'wait' => $wait ) );
		}
		public static function send_invite_now( WP_User $user ) {
			$GLOBALS['calls']['send_invite_now'][] = (int) $user->ID;
			$allowed                               = self::may_invite( $user->ID );
			if ( is_wp_error( $allowed ) ) {
				return $allowed;
			}
			wp_new_user_notification( $user->ID, null, 'user' );
			self::stamp_invited( $user );
			return true;
		}
	}
}

if ( ! class_exists( 'WPCPM_Institution_Members' ) ) {
	class WPCPM_Institution_Members {
		const HOW_PROVISIONED = 'provisioned';
		/** Stands in for the real attach(): the stamp, the flag and the role, or a refusal. */
		public static function attach( $user_id, $record_id, $how, $actor_id, $invite_id = 0 ) {
			$GLOBALS['calls']['attach'][] = array( (int) $user_id, $record_id, $how, (int) $actor_id );

			if ( ! empty( $GLOBALS['attach_fails'] ) ) {
				return new WP_Error( 'wpcpm_member_not_indexed', 'That institution is not in the pipeline index yet.' );
			}

			$GLOBALS['members'][ $user_id ] = $record_id;

			if ( ! in_array( WPCPM_Roles::ROLE_INSTITUTION, $GLOBALS['users'][ $user_id ]['roles'], true ) ) {
				$GLOBALS['users'][ $user_id ]['roles'][] = WPCPM_Roles::ROLE_INSTITUTION;
			}

			return true;
		}
		public static function institution_of( $user = null ) {
			$id = $user instanceof WP_User ? $user->ID : (int) $user;
			return isset( $GLOBALS['members'][ $id ] ) ? $GLOBALS['members'][ $id ] : '';
		}
		public static function members_of( $record_id ) {
			$out = array();
			foreach ( $GLOBALS['members'] as $id => $record ) {
				if ( 0 === strcmp( $record, $record_id ) ) {
					$out[] = new WP_User( $id );
				}
			}
			return $out;
		}
		public static function former_members_of( $record_id ) {
			$out = array();
			foreach ( isset( $GLOBALS['former'] ) ? $GLOBALS['former'] : array() as $id => $record ) {
				if ( 0 === strcmp( $record, $record_id ) ) {
					$out[] = new WP_User( $id );
				}
			}
			return $out;
		}
		public static function detach( $user_id, $reason, $actor_id ) {
			$GLOBALS['calls']['detach'][] = array( $user_id, $reason, $actor_id );
			$GLOBALS['calls']['order'][]  = 'detach ' . $user_id;
			unset( $GLOBALS['members'][ $user_id ] );
			$GLOBALS['users'][ $user_id ]['roles'] = array( 'subscriber' );
			return true;
		}
	}
}

if ( ! class_exists( 'WPCPM_Institution_Record' ) ) {
	class WPCPM_Institution_Record {
		/** The answers kept on the site, from `$GLOBALS['site_answers']`, for the IDs asked that have some; each ask noted. */
		public static function answers_for( array $record_ids ) {
			$GLOBALS['calls']['answers_for'][] = count( $record_ids );
			$out                               = array();
			foreach ( $record_ids as $record_id ) {
				if ( isset( $GLOBALS['site_answers'][ (string) $record_id ] ) ) {
					$out[ (string) $record_id ] = $GLOBALS['site_answers'][ (string) $record_id ];
				}
			}
			return $out;
		}
	}
}

/** The options cache, as far as the records phase drops its copy of the index before it reads it. */
function wp_cache_delete( $key, $group = '' ) {
	$GLOBALS['calls']['cache_delete'][] = $group . ':' . $key;
	return true;
}
// The two lists WordPress asks before an option's own copy, which this suite keeps none of: the drop of an option reads them.
function wp_cache_get( $key, $group = '' ) { return false; }
function wp_cache_set( $key, $value, $group = '' ) { return true; }

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once __DIR__ . '/stubs/stamps.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-settings.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsors-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-groups.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-test-institutions.php';
// The tick lock is a row of the options table the lock writes straight to it (1.123.58): the stand-in
// runs its statements over `$GLOBALS['opts']`.
require_once __DIR__ . '/stubs/options-lock-wpdb.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-lock.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions-sync.php';

$fail = 0;
function ck( $label, $actual, $expected ) {
	global $fail;
	$ok = $actual === $expected;
	if ( ! $ok ) { $fail++; }
	echo ( $ok ? "ok   " : "FAIL " ) . $label . "\n";
	if ( ! $ok ) {
		echo "       expected: " . var_export( $expected, true ) . "\n";
		echo "       actual:   " . var_export( $actual, true ) . "\n";
	}
}

/**
 * The seed fixture, decoded, or an empty array when it is missing or not JSON.
 *
 * @return array
 */
function seed() {
	$path = WPCPM_PLUGIN_DIR . 'bin/fixtures/institutions-index-seed.json';
	$data = file_exists( $path ) ? json_decode( (string) file_get_contents( $path ), true ) : null;

	return is_array( $data ) ? $data : array();
}

/**
 * Keep the fixture as the site's own record: a row per school in the index, the countries map, and the
 * Drive link of a school that has one in its record.
 *
 * @param array $seed     The fixture.
 * @param array $override Per record ID, what to change: a key of the row, a key of its agreement block
 *                        under `agreement`, or the link under `document`.
 */
function keep_record( array $seed, array $override = array() ) {
	$countries = array();
	$rows      = array();

	foreach ( $seed['countries'] as $c ) {
		$countries[ $c['id'] ] = array( 'name' => $c['name'], 'manager' => '', 'email' => '', 'calendly' => '' );
	}

	foreach ( $seed['institutions'] as $inst ) {
		$id      = $inst['id'];
		$change  = isset( $override[ $id ] ) ? $override[ $id ] : array();
		$block   = array_merge( $inst['agreement'], isset( $change['agreement'] ) ? $change['agreement'] : array() );
		$link    = isset( $change['document'] ) ? $change['document'] : '';
		$country = ! empty( $inst['country'] ) ? (string) $inst['country'][0] : '';

		unset( $change['agreement'], $change['document'] );

		$block['has_document'] = '' !== $link;
		$rows[ $id ]           = array_merge(
			array(
				'record_id'    => $id,
				'name'         => $inst['name'],
				'stage'        => $inst['stage'],
				'country'      => $country,
				'country_name' => isset( $countries[ $country ] ) ? $countries[ $country ]['name'] : '',
				'city'         => $inst['city'],
				'website'      => $inst['website'],
				'created'      => substr( $inst['createdTime'], 0, 10 ),
				'consent'      => ! empty( $inst['consent'] ),
				'confirmed_on' => $inst['confirmed_on'],
			),
			$change,
			array( 'agreement' => $block )
		);

		if ( '' !== $link ) {
			$GLOBALS['site_answers'][ $id ] = array( WPCPM_Institution_Agreement::RECORD_DOCUMENT => $link );
		}
	}

	$GLOBALS['opts'][ WPCPM_Countries::OPT_NAME ] = array( 'v' => 1, 'read' => 1000, 'rows' => $countries );
	WPCPM_Institutions_Index::write( $rows, 1000 );
}

/**
 * Drive a run to the end, the way the browser poll does, with a ceiling so a run that
 * never finishes fails the suite instead of hanging it.
 *
 * @return int Ticks taken.
 */
/** Whether the markup holds the text (round 3, P3). */
function has_text( $html, $text ) { return false !== strpos( (string) $html, (string) $text ); }

function run_to_end() {
	$ticks = 0;
	while ( WPCPM_Institutions_Sync::is_running() && $ticks < 50 ) {
		WPCPM_Institutions_Sync::tick( WPCPM_Institutions_Sync::BUDGET_AJAX );
		++$ticks;
	}
	return $ticks;
}

/**
 * A clean site: no connection to anything saved, the fixture kept as the site's record, no members.
 *
 * @param array $seed     The fixture.
 * @param array $override What to change in particular records (`keep_record()`).
 */
function reset_site( array $seed, array $override = array() ) {
	$GLOBALS['opts']            = array();
	$GLOBALS['autoload']        = array();
	$GLOBALS['cron']            = array();
	$GLOBALS['cron_recurrence'] = array();
	$GLOBALS['calls']           = array();
	$GLOBALS['users']           = array();
	$GLOBALS['ids_as_rows']     = false;
	$GLOBALS['umeta']           = array();
	$GLOBALS['members']         = array();
	$GLOBALS['former']          = array();
	$GLOBALS['insert_fails']    = 0;
	$GLOBALS['insert_dies']     = 0;
	$GLOBALS['attach_fails']    = false;
	$GLOBALS['site_answers']    = array();

	$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = WPCPM_Settings::defaults();

	keep_record( $seed, $override );

	$GLOBALS['calls'] = array();
}

/**
 * An institution account holding the Institution role and a live membership.
 *
 * @param int    $id     User ID.
 * @param string $record Institution record ID.
 */
function member( $id, $record ) {
	$GLOBALS['users'][ $id ]   = array( 'roles' => array( WPCPM_Roles::ROLE_INSTITUTION ) );
	$GLOBALS['members'][ $id ] = $record;
}

$seed = seed();
$SEEDED = count( $seed['institutions'] );
ck( 'the fixture loaded', array( $SEEDED > 0, $SEEDED === (int) $seed['counts']['institutions'] ), array( true, true ) );

/* ---- one full run --------------------------------------------------------- */

echo "=== One full run ===\n";

$not_moving = 'recSEED0000000010'; // Institution 5, Not Moving Forward.
$confirmed  = 'recSEED0000000008'; // Institution 4, Confirmed.
$gone       = 'recGONE0000000001'; // Not on the site's list.
$spam       = 'recSEED0000000118'; // SPAM.

// An agreement accepted, as a school's row holds it.
$accepted = array( 'agreement' => array( 'status' => 'Accepted', 'kind' => 'Template', 'accepted_on' => '2026-10-01' ) );

reset_site( $seed, array( $not_moving => $accepted, $confirmed => $accepted, $spam => $accepted ) );

member( 40, $not_moving );
member( 41, $confirmed );
member( 42, $gone );
member( 43, $spam );
// An account with the role but no live membership (detached earlier): institution_of() is ''.
$GLOBALS['users'][44] = array( 'roles' => array( WPCPM_Roles::ROLE_INSTITUTION ) );

// Agreement options standing from a previous run, for the three the revoke phase must close
// and the one it must not.
foreach ( array( $not_moving, $confirmed, $gone, $spam ) as $record ) {
	$GLOBALS['opts'][ WPCPM_Institution_Agreement::option_name( $record ) ] = array( 'v' => 1, 'settled' => true );
}

$index_kept = serialize( get_option( WPCPM_Institutions_Index::OPT_NAME ) );

ck( 'start() accepts a site with no token and no base saved', array( WPCPM_Settings::is_connected(), WPCPM_Institutions_Sync::start(), get_option( WPCPM_Institutions_Sync::OPT_ERROR, '' ) ), array( false, true, '' ) );
ck( 'a tick is queued as the safety net', isset( $GLOBALS['cron'][ WPCPM_Institutions_Sync::CRON_TICK ] ), true );
ck( 'the run begins with the countries', WPCPM_Institutions_Sync::progress()['phase'], 'countries' );

$ticks = run_to_end();

ck( 'the run finished', WPCPM_Institutions_Sync::is_running(), false );
ck( 'in a handful of ticks', array( $ticks > 0 && $ticks < 50 ), array( true ) );

// The index.
$rows = WPCPM_Institutions_Index::rows();
ck( 'the index holds every record', count( $rows ), $SEEDED );
ck( 'and the run writes nothing to it: it is byte for byte as it was', serialize( get_option( WPCPM_Institutions_Index::OPT_NAME ) ) === $index_kept, true );

$counts = array_map( 'count', WPCPM_Institutions_Index::by_stage() );
$want   = $seed['counts']['by_stage'];
ksort( $counts, SORT_STRING );
ksort( $want, SORT_STRING );
ck( 'with the fixture\'s stage counts', $counts, $want );

$drive = 0;
foreach ( $rows as $row ) {
	if ( isset( $row['drive_url'] ) || isset( $row['document'] ) || isset( $row['agreement']['document'] ) ) {
		++$drive;
	}
}
ck( 'no row carries a Drive link', $drive, 0 );

// The gate: one rebuild per record, with the Drive link the index does not hold.
ck( 'rebuild() was called once per record', count( $GLOBALS['calls']['rebuild'] ), $SEEDED );
$rebuilt = array_keys( $GLOBALS['calls']['rebuild'] );
$all     = array_keys( $rows );
sort( $rebuilt );
sort( $all );
ck( 'for exactly the records in the index', $rebuilt, $all );
ck( 'each with the eight agreement values',
	array_keys( $GLOBALS['calls']['rebuild'][ $confirmed ] ),
	array( 'status', 'kind', 'accepted_on', 'signed_on', 'accepted_by', 'document', 'submitted_on', 'template_version' ) );

// Revoke: the member of a terminal-stage institution, of a SPAM one, and of one the list
// does not hold; not the member of a Confirmed one; not the account with no membership.
$detached = array();
foreach ( $GLOBALS['calls']['detach'] as $call ) {
	$detached[] = $call[0];
}
sort( $detached );
ck( 'detach() ran for the Not Moving Forward, SPAM and vanished institutions\' members', $detached, array( 40, 42, 43 ) );
ck( 'with reason revoked and the system as actor', $GLOBALS['calls']['detach'][0][1] . ':' . $GLOBALS['calls']['detach'][0][2], 'revoked:0' );
ck( 'the Confirmed institution\'s member was left alone', isset( $GLOBALS['members'][41] ), true );

ck( 'the departed institutions\' agreement options were deleted',
	array(
		array_key_exists( WPCPM_Institution_Agreement::option_name( $not_moving ), $GLOBALS['opts'] ),
		array_key_exists( WPCPM_Institution_Agreement::option_name( $gone ), $GLOBALS['opts'] ),
		array_key_exists( WPCPM_Institution_Agreement::option_name( $spam ), $GLOBALS['opts'] ),
	),
	array( false, false, false ) );
ck( 'and the Confirmed one\'s was rebuilt, not deleted', array_key_exists( WPCPM_Institution_Agreement::option_name( $confirmed ), $GLOBALS['opts'] ), true );

// The report.
$report = get_option( WPCPM_Institutions_Sync::OPT_REPORT );
// `locked` counts institutions whose gate was closed, not members: every institution that
// has left the active stages loses its agreement option whether or not anybody holds an
// account for it. Counted from the fixture and the settings rather than written down, so a
// refreshed seed moves the expected number with the data.
$active_stages = WPCPM_Settings::defaults()['institution_active_stages'];
$outside       = 0;
foreach ( $seed['institutions'] as $row ) {
	if ( ! in_array( $row['stage'], $active_stages, true ) ) {
		++$outside;
	}
}
ck( 'the report counts the run', array( $report['stats']['records_seen'], $report['stats']['rebuilt'], $report['stats']['countries'], $report['stats']['revoked'], $report['stats']['provisioned'] ), array( $SEEDED, $SEEDED, 196, 3, 0 ) );
// Provisioning is off by default, and off means the phase does not even look: the first run
// of a sync that mails people is a decision for a human, as it is for the welcome email.
ck( 'and with provisioning off nothing was created or even considered', array( isset( $GLOBALS['calls']['wp_insert_user'] ), $report['stats']['provision_skipped'], $report['stats']['conflicts'] ), array( false, 0, 0 ) );
// `locked` counts institutions whose gate was closed: every seeded row outside the active
// stages, plus the one the list does not hold.
ck( 'and locks every institution that has left the active stages', $report['stats']['locked'], $outside + 1 );
ck( 'and has nothing to say to a person', $report['notices'], array() );
ck( 'the last-run time is stamped', array( WPCPM_Institutions_Sync::last_read() > 0 ), array( true ) );
ck( 'the state and lock are gone', array( get_option( WPCPM_Institutions_Sync::OPT_STATE ), get_option( WPCPM_Institutions_Sync::OPT_LOCK ) ), array( false, false ) );
ck( 'the tick event is cleared', isset( $GLOBALS['cron'][ WPCPM_Institutions_Sync::CRON_TICK ] ), false );
ck( 'every option was written with autoload off',
	array( $GLOBALS['autoload'][ WPCPM_Institutions_Sync::OPT_REPORT ], $GLOBALS['autoload'][ WPCPM_Institutions_Sync::OPT_LAST ] ),
	array( false, false ) );

/* ---- provisioning --------------------------------------------------------- */

echo "\n=== Provisioning: one institution, one account ===\n";

/**
 * What makes an institution ready for an account: a contact, an address, and an
 * agreement On file with a Drive link behind it.
 *
 * @param string $email  Contact address.
 * @param string $person Contact person.
 * @return array
 */
function ready_cells( $email, $person = 'A Rector' ) {
	return array(
		'contact_email'  => $email,
		'contact_person' => $person,
		'agreement'      => array(
			'status' => 'On file',
			'kind'   => 'Legacy',
		),
		'document'       => 'https://drive.google.com/drive/folders/seed',
	);
}

$CONFIRMED_ROWS = (int) $seed['counts']['by_stage']['Confirmed'];

reset_site( $seed, array( $confirmed => ready_cells( 'rector@example.edu' ) ) );
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['institution_provision'] = true;

WPCPM_Institutions_Sync::start();
run_to_end();

$rows   = WPCPM_Institutions_Index::rows();
$report = get_option( WPCPM_Institutions_Sync::OPT_REPORT );

ck( 'the school\'s link, which its row does not hold, went to rebuild()', $GLOBALS['calls']['rebuild'][ $confirmed ]['document'], 'https://drive.google.com/drive/folders/seed' );

ck( 'exactly one account was created', count( $GLOBALS['calls']['wp_insert_user'] ), 1 );
$made = $GLOBALS['calls']['wp_insert_user'][0];
ck( 'with the Institution role and the contact address', array( $made['role'], $made['user_email'] ), array( WPCPM_Roles::ROLE_INSTITUTION, 'rector@example.edu' ) );
ck( 'named for the contact person, not the school', array( $made['display_name'], $made['nickname'] ), array( 'A Rector', 'A Rector' ) );
ck( 'on a free login from the address, with a password nobody knows', array( $made['user_login'], strlen( $made['user_pass'] ) ), array( 'rector', 24 ) );
ck( 'the stamp names this institution, provisioned, by the sync', $GLOBALS['calls']['attach'], array( array( 101, $confirmed, 'provisioned', 0 ) ) );
ck( 'and it holds the role and the membership', array( in_array( WPCPM_Roles::ROLE_INSTITUTION, $GLOBALS['users'][101]['roles'], true ), WPCPM_Institution_Members::institution_of( new WP_User( 101 ) ) ), array( true, $confirmed ) );
ck( 'one invitation was queued, for that account alone', $GLOBALS['calls']['queue_invites'], array( array( 101 ) ) );
ck( 'the run counts it, with the other Confirmed rows skipped for want of an address',
	array( $report['stats']['provisioned'], $report['stats']['provision_skipped'], $report['stats']['conflicts'], $report['stats']['provision_failed'] ),
	array( 1, $CONFIRMED_ROWS - 1, 0, 0 ) );
ck( 'and nothing was named in the notices, because nothing needs a person', $report['notices'], array() );

// The rule that matters most, from the other side: run it again and the institution now has a
// member, so it is skipped rather than given a second account.
WPCPM_Institutions_Sync::start();
run_to_end();
ck( 'a second run creates nothing for an institution that now has a member',
	array( count( $GLOBALS['calls']['wp_insert_user'] ), get_option( WPCPM_Institutions_Sync::OPT_REPORT )['stats']['provisioned'] ),
	array( 1, 0 ) );

echo "\n=== An address that already has an account is a conflict ===\n";

reset_site( $seed, array( $confirmed => ready_cells( 'rector@example.edu' ) ) );
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['institution_provision'] = true;
// Somebody who registered here for something else, in a case the record does not use.
$GLOBALS['users'][9] = array( 'roles' => array( 'subscriber' ), 'email' => 'Rector@Example.EDU', 'login' => 'rector' );

WPCPM_Institutions_Sync::start();
run_to_end();

$report = get_option( WPCPM_Institutions_Sync::OPT_REPORT );
ck( 'no account was created and none was adopted', array( isset( $GLOBALS['calls']['wp_insert_user'] ), isset( $GLOBALS['calls']['attach'] ), isset( $GLOBALS['members'][9] ) ), array( false, false, false ) );
ck( 'the conflict is counted rather than skipped in silence', array( $report['stats']['conflicts'], $report['stats']['provisioned'] ), array( 1, 0 ) );
ck( 'and named, with the institution and what a conflict is', array(
	false !== strpos( implode( "\n", $report['notices'] ), 'Institution 4' ),
	false !== strpos( implode( "\n", $report['notices'] ), 'a conflict and not a match' ),
), array( true, true ) );

echo "\n=== The history rule, and the gate ===\n";

reset_site( $seed, array( $confirmed => ready_cells( 'rector@example.edu' ) ) );
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['institution_provision'] = true;
$GLOBALS['former'][77] = $confirmed;
WPCPM_Institutions_Sync::start();
run_to_end();
ck( 'an institution with a former member is skipped, not provisioned again',
	array( isset( $GLOBALS['calls']['wp_insert_user'] ), get_option( WPCPM_Institutions_Sync::OPT_REPORT )['stats']['provisioned'], get_option( WPCPM_Institutions_Sync::OPT_REPORT )['stats']['provision_skipped'] ),
	array( false, 0, $CONFIRMED_ROWS ) );

reset_site( $seed, array( $confirmed => array( 'contact_email' => 'rector@example.edu', 'contact_person' => 'A Rector' ) ) );
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['institution_provision'] = true;
WPCPM_Institutions_Sync::start();
run_to_end();
ck( 'nor is one whose agreement is not recorded', array( isset( $GLOBALS['calls']['wp_insert_user'] ), get_option( WPCPM_Institutions_Sync::OPT_REPORT )['stats']['provisioned'] ), array( false, 0 ) );

// The block reasons the manager screen reads, from the same one copy of the rule.
ck( 'provision_block() names why, in the order it decides', array(
	WPCPM_Institutions_Sync::provision_block( 'recNOTINDEXED0001' ),
	WPCPM_Institutions_Sync::provision_block( 'not a record id' ),
	WPCPM_Institutions_Sync::provision_block( $not_moving ),
	WPCPM_Institutions_Sync::provision_block( $confirmed ),
), array( 'not_indexed', 'not_indexed', 'not_confirmed', 'no_agreement' ) );
ck( 'and the no-agreement wording names the Drive link, which is what a manager has to find', array(
	false !== strpos( WPCPM_Institutions_Sync::provision_message( WPCPM_Institutions_Sync::BLOCK_NO_AGREEMENT ), 'Drive link' ),
	'' === WPCPM_Institutions_Sync::provision_message( 'something else' ),
), array( true, true ) );
// F3 (c): a school is Confirmed by its agreement. And 1.123.102, Part A, items 17 and 18: its contact email is changed in
// Your institution's details on its Institution Dashboard, and a school the list does not hold is said as one the site
// does not have; no sync is asked for.
ck( 'F3: the not-Confirmed refusal names the agreement', WPCPM_Institutions_Sync::provision_message( WPCPM_Institutions_Sync::BLOCK_NOT_CONFIRMED ), 'Only a Confirmed institution is given an account. It is Confirmed once its Collaboration Agreement is accepted or recorded as on file.' );
ck( 'A17 and A18: the three refusals name the site\'s institutions and the details card', array_map( array( 'WPCPM_Institutions_Sync', 'provision_message' ), array( WPCPM_Institutions_Sync::BLOCK_NOT_INDEXED, WPCPM_Institutions_Sync::BLOCK_NO_EMAIL, WPCPM_Institutions_Sync::BLOCK_CONFLICT ) ), array(
	'That institution is not among the site\'s institutions.',
	'It has no contact email, and WordPress cannot create an account without an address. Add one in Your institution\'s details, on its Institution Dashboard.',
	'The contact email already belongs to an account on this site, which is a conflict and not a match. Added on the school\'s page, that account is adopted only when it is a mentor\'s; for any other, correct the contact email in Your institution\'s details, on the same page, or the account\'s address first.',
) );
ck( 'provision() refuses the same way, with the reason in the error data', array(
	is_wp_error( WPCPM_Institutions_Sync::provision( $confirmed ) ),
	WPCPM_Institutions_Sync::provision( $confirmed )->get_error_code(),
	WPCPM_Institutions_Sync::provision( $confirmed )->get_error_data()['reason'],
	isset( $GLOBALS['calls']['wp_insert_user'] ),
), array( true, WPCPM_Institutions_Sync::PROVISION_ERROR, 'no_agreement', false ) );

echo "\n=== An agreement revoked from under an account that already exists ===\n";

// Design spec 7.4's T8: the option deleted, the stage left at Confirmed, and the account left
// standing, because a revocation locks a member out rather than removing them. The row that
// produces is the one this block pins. Read in the wrong order it is an institution "waiting
// for its first agreement", which is three wrong things at once: the worklist tells a manager
// to record an agreement for a partner that already has an account, the bulk button is shut
// for every other institution while that row is there, and the row is missing from the count
// of the ones that already have an account.
$second = '';
foreach ( $seed['institutions'] as $institution ) {
	if ( 'Confirmed' === $institution['stage'] && $institution['id'] !== $confirmed ) {
		$second = $institution['id'];
		break;
	}
}

reset_site(
	$seed,
	array(
		$confirmed => ready_cells( 'rector@example.edu' ),
		// A second Confirmed institution with an address and no agreement: the one the gate
		// exists for, so the assertions below can tell the two rows apart.
		$second    => array( 'contact_email' => 'dean@example.edu', 'contact_person' => 'A Dean' ),
	)
);
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['institution_provision'] = true;
WPCPM_Institutions_Sync::start();
run_to_end();

ck( 'the settled institution got its one account', array( count( $GLOBALS['calls']['wp_insert_user'] ), WPCPM_Institution_Members::institution_of( new WP_User( 101 ) ) ), array( 1, $confirmed ) );

// The revoke, on the site's side: the gate's option deleted and nothing else touched.
delete_option( WPCPM_Institution_Agreement::option_name( $confirmed ) );

ck( 'a revoked institution is one that already has an account, whatever its agreement says now',
	WPCPM_Institutions_Sync::provision_block( $confirmed ), WPCPM_Institutions_Sync::BLOCK_HAS_MEMBER );
ck( 'and the sentence beside it says so rather than asking for the agreement again',
	WPCPM_Institutions_Sync::provision_message( WPCPM_Institutions_Sync::provision_block( $confirmed ) ),
	WPCPM_Institutions_Sync::provision_message( WPCPM_Institutions_Sync::BLOCK_HAS_MEMBER ) );

// The manager card's two lists, built the way it builds them: the count of the institutions
// that already have an account, and the list whose emptiness decides whether the bulk button
// is offered to anybody at all.
$reasons = array();
foreach ( WPCPM_Institutions_Index::rows() as $record_id => $row ) {
	if ( 'Confirmed' === trim( (string) $row['stage'] ) ) {
		$reasons[ $record_id ] = WPCPM_Institutions_Sync::provision_block( $record_id );
	}
}

ck( 'so the revoked one is counted among the institutions that already have an account',
	array_keys( $reasons, WPCPM_Institutions_Sync::BLOCK_HAS_MEMBER, true ), array( $confirmed ) );
ck( 'and the only institution holding the bulk button shut is the one that really has no agreement',
	array_keys( $reasons, WPCPM_Institutions_Sync::BLOCK_NO_AGREEMENT, true ), array( $second ) );

// One detach later the account is gone from the membership and is history instead, which the
// sync must not undo either: the same question, one reason further down the list.
WPCPM_Institution_Members::detach( 101, 'revoked', 0 );
$GLOBALS['former'][101] = $confirmed; // The stand-in detach() drops the stamp; the real one moves it to `_was`.

// A former member does not excuse a missing agreement. Only a LIVE account is "already has an
// account"; once that account is gone, an institution with no recorded agreement belongs back on
// the list of what a manager still has to do, or a school whose contact once left would slip
// out of the one list that names it. The former member is reported only once the agreement is.
ck( 'and once that member is removed it is an institution with no recorded agreement first, its former member notwithstanding',
	WPCPM_Institutions_Sync::provision_block( $confirmed ), WPCPM_Institutions_Sync::BLOCK_NO_AGREEMENT );

// The record's own half of T8, so the next run rebuilds the gate as Revoked rather than as the
// `On file` it held: neither institution may be given an account by it.
keep_record(
	$seed,
	array(
		$confirmed => array_merge( ready_cells( 'rector@example.edu' ), array( 'agreement' => array( 'status' => 'Revoked', 'kind' => 'Legacy' ) ) ),
		$second    => array( 'contact_email' => 'dean@example.edu', 'contact_person' => 'A Dean' ),
	)
);

WPCPM_Institutions_Sync::start();
run_to_end();

ck( 'and the next sync run creates no second account for either of them',
	array( count( $GLOBALS['calls']['wp_insert_user'] ), get_option( WPCPM_Institutions_Sync::OPT_REPORT )['stats']['provisioned'] ),
	array( 1, 0 ) );

echo "\n=== A run that dies part way through provisioning ===\n";

// Six institutions ready at once, so the phase has to take more than one batch.
$confirmed_ids = array();
foreach ( $seed['institutions'] as $institution ) {
	if ( 'Confirmed' === $institution['stage'] ) {
		$confirmed_ids[] = $institution['id'];
	}
}
$six      = array_slice( $confirmed_ids, 0, 6 );
$override = array();
foreach ( $six as $n => $id ) {
	$override[ $id ] = ready_cells( 'contact' . $n . '@example.edu', 'Contact ' . $n );
}

reset_site( $seed, $override );
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['institution_provision'] = true;
$GLOBALS['insert_dies'] = WPCPM_Institutions_Sync::PROVISION_BATCH + 1;

WPCPM_Institutions_Sync::start();
$died = '';
try {
	run_to_end();
} catch ( RuntimeException $e ) {
	$died = $e->getMessage();
}

$state = get_option( WPCPM_Institutions_Sync::OPT_STATE );
ck( 'the request never came back', $died, 'the request died' );
ck( 'the accounts made before it stand', count( $GLOBALS['calls']['attach'] ), WPCPM_Institutions_Sync::PROVISION_BATCH );
ck( 'the run is still in the provision phase, with the rest of the candidates pending',
	array( $state['phase'], count( $state['provision'] ), $state['stats']['provisioned'] ),
	array( 'provision', $CONFIRMED_ROWS - WPCPM_Institutions_Sync::PROVISION_BATCH, WPCPM_Institutions_Sync::PROVISION_BATCH ) );
ck( 'and the lock it died holding is still held', array( get_option( WPCPM_Institutions_Sync::OPT_LOCK ) > 0 ), array( true ) );

// The next tick, once the lock has gone stale, carries on from the batch it had reached.
$GLOBALS['insert_dies'] = 0;
$GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_LOCK ] = time() - WPCPM_Institutions_Sync::LOCK_TIMEOUT - 1;
run_to_end();

$report = get_option( WPCPM_Institutions_Sync::OPT_REPORT );
ck( 'the run finished', WPCPM_Institutions_Sync::is_running(), false );
ck( 'the six ready institutions have six accounts between them, not eleven',
	array( $report['stats']['provisioned'], count( $GLOBALS['calls']['attach'] ), count( array_unique( array_map( static function ( $call ) { return $call[1]; }, $GLOBALS['calls']['attach'] ) ) ) ),
	array( 6, 6, 6 ) );
ck( 'each was invited once', count( $GLOBALS['calls']['queue_invites'] ), 6 );
ck( 'and the ones with no address were skipped', $report['stats']['provision_skipped'], $CONFIRMED_ROWS - 6 );

echo "\n=== An account that cannot be created, and one that cannot be stamped ===\n";

reset_site( $seed, array( $confirmed => ready_cells( 'rector@example.edu' ) ) );
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['institution_provision'] = true;
$GLOBALS['insert_fails'] = 1;
WPCPM_Institutions_Sync::start();
run_to_end();
$report = get_option( WPCPM_Institutions_Sync::OPT_REPORT );
ck( 'a refused insert is counted and named, and nothing is stamped',
	array( $report['stats']['provision_failed'], $report['stats']['provisioned'], isset( $GLOBALS['calls']['attach'] ), false !== strpos( implode( "\n", $report['notices'] ), 'already exists' ) ),
	array( 1, 0, false, true ) );

reset_site( $seed, array( $confirmed => ready_cells( 'rector@example.edu' ) ) );
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['institution_provision'] = true;
$GLOBALS['attach_fails'] = true;
WPCPM_Institutions_Sync::start();
run_to_end();
$report = get_option( WPCPM_Institutions_Sync::OPT_REPORT );
// The account is left standing rather than deleted, and it is not invited: an invitation to an
// account that acts for nobody is worse than none. The next run finds the address taken and
// says so, which is a person's problem to look at rather than a loop.
ck( 'a refused stamp leaves the account, sends nothing, and is named',
	array( $report['stats']['provision_failed'], isset( $GLOBALS['calls']['queue_invites'] ), isset( $GLOBALS['users'][101] ), false !== strpos( implode( "\n", $report['notices'] ), 'pipeline index' ) ),
	array( 1, false, true, true ) );

$GLOBALS['attach_fails'] = false;
WPCPM_Institutions_Sync::start();
run_to_end();
ck( 'and the next run names it as a conflict rather than trying again', get_option( WPCPM_Institutions_Sync::OPT_REPORT )['stats']['conflicts'], 1 );

/* ---- one invitation, sent at once ----------------------------------------- */

echo "\n=== One invitation, sent at once ===\n";

/**
 * What `send_invite()` answered: true, or a refusal as its code and its sentence.
 *
 * A method that is not there fails the checks that call it, rather than ending the run.
 *
 * @param int $user_id User ID.
 * @return mixed
 */
function invite_one( $user_id ) {
	try {
		$result = WPCPM_Institutions_Sync::send_invite( $user_id );
	} catch ( Error $e ) {
		return $e->getMessage();
	}

	return is_wp_error( $result ) ? array( $result->get_error_code(), $result->get_error_message() ) : $result;
}

/**
 * The new-user notifications sent so far, each as `wp_new_user_notification()` was asked for it.
 *
 * @return array
 */
function sends() {
	return isset( $GLOBALS['calls']['wp_new_user_notification'] ) ? $GLOBALS['calls']['wp_new_user_notification'] : array();
}

// What an accounts list's row asks its audience's sync for: one message to one account, now. An
// account that is not there, or holds no Institution role, is refused in a sentence of the sync's
// own; one sent an invitation of any kind inside the mail layer's gap is refused by the gap,
// because an account has one password and a second message cancels the link in the first.
reset_site( $seed );
$GLOBALS['users'][60] = array( 'roles' => array( WPCPM_Roles::ROLE_INSTITUTION ) );
$GLOBALS['users'][61] = array( 'roles' => array( WPCPM_Roles::ROLE_MENTOR ) );
$GLOBALS['users'][62] = array( 'roles' => array( WPCPM_Roles::ROLE_MENTOR, WPCPM_Roles::ROLE_INSTITUTION ) );
$mentor_sent          = time() - MINUTE_IN_SECONDS;
$GLOBALS['umeta'][62] = array( 'wpcpm_mentor_invited' => $mentor_sent );

ck( 'an account that does not exist is refused', invite_one( 99 ), array( 'wpcpm_no_user', 'That user does not exist.' ) );
ck( 'and so is an account without the Institution role, a mentor\'s', invite_one( 61 ), array( 'wpcpm_not_institution', 'That account does not hold the Institution role.' ) );
$recent = invite_one( 62 );
ck( 'and an institution account sent a mentor\'s invitation a minute ago, by the gap', is_array( $recent ) ? $recent[0] : $recent, 'wpcpm_invite_too_soon' );
ck( 'none of the three was sent anything or stamped', array( sends(), $GLOBALS['umeta'] ), array( array(), array( 62 => array( 'wpcpm_mentor_invited' => $mentor_sent ) ) ) );
ck( 'the two the sync refuses itself never reach the mail layer: only the account that holds the role is handed to its rule for one invitation', $GLOBALS['calls']['send_invite_now'] ?? array(), array( 62 ) );

$before = time();

ck( 'an institution account never invited is sent its invitation', invite_one( 60 ), true );
ck( 'one message, core\'s new-user notification to the user alone', sends(), array( array( 60, null, 'user' ) ) );
ck( 'stamped by the mail layer\'s one rule, the one the queue stamps by, asked once for that account, for the moment of the call',
	array(
		isset( $GLOBALS['calls']['stamp_invited'] ) ? $GLOBALS['calls']['stamp_invited'] : array(),
		isset( $GLOBALS['calls']['stamp_invited_at'] ) ? $GLOBALS['calls']['stamp_invited_at'] : array(),
	),
	array( array( 60 ), array( 0 ) ) );
ck( 'and stamped by nothing else: the account holds the rule\'s key alone, no stamp of the sync\'s own (which keys the rule writes for an institution account is pinned in bin/test-mail.php, "One stamping rule")',
	array(
		array_keys( isset( $GLOBALS['umeta'][60] ) ? $GLOBALS['umeta'][60] : array() ),
		isset( $GLOBALS['umeta'][60][ WPCPM_TEST_RULE_STAMP ] ) && $GLOBALS['umeta'][60][ WPCPM_TEST_RULE_STAMP ] >= $before && $GLOBALS['umeta'][60][ WPCPM_TEST_RULE_STAMP ] <= time(),
	),
	array( array( WPCPM_TEST_RULE_STAMP ), true ) );

$again = invite_one( 60 );
ck( 'a second press inside the gap sends nothing more', array( is_array( $again ) ? $again[0] : $again, count( sends() ) ), array( 'wpcpm_invite_too_soon', 1 ) );

// The gap is a pause, not a lock; and the Institution role is what is asked for, beside any other.
$GLOBALS['umeta'][62]['wpcpm_mentor_invited'] = time() - 16 * MINUTE_IN_SECONDS;
ck( 'past the gap, the account holding the Mentor role beside the Institution role is sent one', array( invite_one( 62 ), count( sends() ) ), array( true, 2 ) );

/* ---- keep, not revoke ----------------------------------------------------- */

echo "\n=== institution_on_inactive = keep ===\n";

reset_site( $seed );
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['institution_on_inactive'] = 'keep';
member( 40, $not_moving );
$GLOBALS['opts'][ WPCPM_Institution_Agreement::option_name( $not_moving ) ] = array( 'v' => 1, 'settled' => true );

WPCPM_Institutions_Sync::start();
run_to_end();

ck( 'the membership is kept', array( isset( $GLOBALS['calls']['detach'] ), isset( $GLOBALS['members'][40] ) ), array( false, true ) );
ck( 'but the gate still closes', array_key_exists( WPCPM_Institution_Agreement::option_name( $not_moving ), $GLOBALS['opts'] ), false );
ck( 'and the report says so', array( get_option( WPCPM_Institutions_Sync::OPT_REPORT )['stats']['locked'], get_option( WPCPM_Institutions_Sync::OPT_REPORT )['stats']['revoked'] ), array( $outside, 0 ) );

/* ---- every stage: the accounts given, kept and taken ------------------------ */

echo "\n=== Every stage: the accounts given, kept and taken ===\n";

/**
 * One run over five schools at one stage, and whose accounts it gave, kept and took.
 *
 * A has an account. B is ready for one: an address, a settled agreement, nobody yet. C is ready too, but
 * somebody was its member once. D has an address and no agreement. E is ready but for its address.
 *
 * @param string $stage The stage.
 * @param string $rule  `institution_on_inactive`: `revoke` or `keep`.
 * @param bool   $gives `institution_provision`.
 * @return string The schools whose accounts were given, kept and taken, those left open, and the invitations queued.
 */
function accounts_at( $stage, $rule, $gives ) {
	$letters = array();
	$rows    = array();
	$ready   = ready_cells( 'x@example.org' );

	foreach ( array( 'A', 'B', 'C', 'D', 'E' ) as $letter ) {
		$id             = 'recSTAGE00000000' . $letter;
		$letters[ $id ] = $letter;
		$rows[]         = array(
			'id'           => $id,
			'name'         => 'Example School ' . $letter,
			'stage'        => $stage,
			'country'      => array(),
			'city'         => '',
			'website'      => '',
			'createdTime'  => '2026-09-01T10:00:00.000Z',
			'consent'      => false,
			'confirmed_on' => '',
			'agreement'    => array( 'status' => '', 'kind' => '', 'accepted_on' => '', 'signed_on' => '', 'accepted_by' => '', 'submitted_on' => '', 'template_version' => '' ),
		);
	}

	reset_site(
		array( 'countries' => array(), 'institutions' => $rows ),
		array(
			'recSTAGE00000000A' => array_merge( $ready, array( 'contact_email' => 'a@example.org' ) ),
			'recSTAGE00000000B' => array_merge( $ready, array( 'contact_email' => 'b@example.org' ) ),
			'recSTAGE00000000C' => array_merge( $ready, array( 'contact_email' => 'c@example.org' ) ),
			'recSTAGE00000000D' => array( 'contact_email' => 'd@example.org' ),
			'recSTAGE00000000E' => array_merge( $ready, array( 'contact_email' => '' ) ),
		)
	);
	$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['institution_on_inactive'] = $rule;
	$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['institution_provision']   = $gives;
	member( 90, 'recSTAGE00000000A' );
	$GLOBALS['former'][91] = 'recSTAGE00000000C';

	WPCPM_Institutions_Sync::start();
	run_to_end();

	$given = array();
	$taken = array();
	$open  = array();

	foreach ( isset( $GLOBALS['calls']['attach'] ) ? $GLOBALS['calls']['attach'] : array() as $call ) {
		$given[] = $letters[ $call[1] ];
	}
	foreach ( isset( $GLOBALS['calls']['detach'] ) ? $GLOBALS['calls']['detach'] : array() as $call ) {
		$taken[] = 90 === (int) $call[0] ? 'A' : '?';
	}
	foreach ( $letters as $id => $letter ) {
		if ( WPCPM_Institution_Agreement::is_settled( $id ) ) {
			$open[] = $letter;
		}
	}

	return sprintf(
		'given %s, kept %s, taken %s, open %s, invited %d',
		$given ? implode( '', $given ) : '-',
		isset( $GLOBALS['members'][90] ) ? 'A' : '-',
		$taken ? implode( '', $taken ) : '-',
		$open ? implode( '', $open ) : '-',
		count( isset( $GLOBALS['calls']['queue_invites'] ) ? $GLOBALS['calls']['queue_invites'] : array() )
	);
}

// Every stage by name, so a stage that changes sides is seen here: what a run does to the five schools where
// members are taken off a school that left the pipeline, where they are kept, and where no account is made.
$stays = 'given -, kept A, taken -, open ABCE, invited 0';
foreach ( array(
	'First Contact Made'  => array( $stays, $stays, $stays ),
	'Call Scheduled'      => array( $stays, $stays, $stays ),
	'Info Sent'           => array( $stays, $stays, $stays ),
	'Waiting on Reply'    => array( $stays, $stays, $stays ),
	'Under Review'        => array( $stays, $stays, $stays ),
	'Agreement Sent'      => array( $stays, $stays, $stays ),
	'Confirmed'           => array( 'given B, kept A, taken -, open ABCE, invited 1', 'given B, kept A, taken -, open ABCE, invited 1', $stays ),
	'Student'             => array( $stays, $stays, $stays ),
	'Not Moving Forward'  => array( 'given -, kept -, taken A, open -, invited 0', 'given -, kept A, taken -, open -, invited 0', 'given -, kept -, taken A, open -, invited 0' ),
	'SPAM'                => array( 'given -, kept -, taken A, open -, invited 0', 'given -, kept A, taken -, open -, invited 0', 'given -, kept -, taken A, open -, invited 0' ),
	'Revisit Later'       => array( 'given -, kept -, taken A, open -, invited 0', 'given -, kept A, taken -, open -, invited 0', 'given -, kept -, taken A, open -, invited 0' ),
	'A stage of no list'  => array( 'given -, kept -, taken A, open -, invited 0', 'given -, kept A, taken -, open -, invited 0', 'given -, kept -, taken A, open -, invited 0' ),
	''                    => array( $stays, $stays, $stays ),
) as $stage => $want ) {
	ck(
		'accounts at ' . ( '' === $stage ? 'no stage' : $stage ) . ': given, kept and taken, with members revoked, members kept, and no account made',
		array( accounts_at( (string) $stage, 'revoke', true ), accounts_at( (string) $stage, 'keep', true ), accounts_at( (string) $stage, 'revoke', false ) ),
		$want
	);
}

/* ---- a school with no stage is left alone --------------------------------- */

echo "\n=== A school with no stage ===\n";

// The owner's decision of 13 November 2026: an empty stage is not a stage outside the list. The
// school is added to a copy of the fixture, so the shared file stays as it is.
$blank_id    = 'recBLANK000000001';
$missing_id  = 'recMISS0000000001';
$blank_seed  = $seed;
$blank_row   = $seed['institutions'][0];
$blank_row['id']    = $blank_id;
$blank_row['name']  = 'Institution Blank';
$blank_row['stage'] = '';
$blank_seed['institutions'][] = $blank_row;

foreach ( array( 'revoke', 'keep' ) as $rule ) {
	reset_site( $blank_seed );
	$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['institution_on_inactive'] = $rule;
	member( 50, $blank_id );
	member( 51, $missing_id );
	member( 52, $not_moving );
	foreach ( array( $blank_id, $missing_id, $not_moving ) as $record ) {
		$GLOBALS['opts'][ WPCPM_Institution_Agreement::option_name( $record ) ] = array( 'v' => 1, 'settled' => true );
	}

	WPCPM_Institutions_Sync::start();
	run_to_end();

	$blank_report = get_option( WPCPM_Institutions_Sync::OPT_REPORT );
	$blank_gone   = array();
	foreach ( $GLOBALS['calls']['detach'] ?? array() as $call ) {
		$blank_gone[] = $call[0];
	}
	sort( $blank_gone );

	ck( "[$rule] the index holds the school with an empty stage", WPCPM_Institutions_Index::rows()[ $blank_id ]['stage'], '' );
	ck( "[$rule] a school with no stage keeps its agreement option", array_key_exists( WPCPM_Institution_Agreement::option_name( $blank_id ), $GLOBALS['opts'] ), true );
	ck( "[$rule] a school missing from the index is still closed", array_key_exists( WPCPM_Institution_Agreement::option_name( $missing_id ), $GLOBALS['opts'] ), false );
	ck( "[$rule] a school at a stage outside the list is still closed", array_key_exists( WPCPM_Institution_Agreement::option_name( $not_moving ), $GLOBALS['opts'] ), false );
	// Every stored option the run should delete: each seeded school at a stage outside the list
	// (the rebuild stores one for every record), plus the record missing from the index; not the
	// school with no stage.
	$blank_expect = 1;
	foreach ( $blank_seed['institutions'] as $row ) {
		if ( '' !== $row['stage'] && ! in_array( $row['stage'], WPCPM_Settings::defaults()['institution_active_stages'], true ) ) {
			++$blank_expect;
		}
	}
	ck( "[$rule] locked counts the schools outside the list and the one missing from the index, not the school with no stage", $blank_report['stats']['locked'], $blank_expect );
	ck(
		"[$rule] the member of a school with no stage keeps the membership",
		array( isset( $GLOBALS['members'][50] ), in_array( 50, $blank_gone, true ) ),
		array( true, false )
	);
	ck( "[$rule] and still holds the Institution role", in_array( WPCPM_Roles::ROLE_INSTITUTION, $GLOBALS['users'][50]['roles'], true ), true );
	if ( 'revoke' === $rule ) {
		ck( '[revoke] the members of the missing and the outside-the-list schools are detached, as before', $blank_gone, array( 51, 52 ) );
	} else {
		ck( '[keep] nobody is detached', $blank_gone, array() );
	}
}

/* ---- an ID query answered with rows -------------------------------------- */

echo "\n=== The revoke, where WordPress answers a request for IDs with rows ===\n";

// The revoke asks for the Institution accounts by ID, which WordPress can answer with rows (see
// `WPCPM_Roles::id_of()`). Cast to an int, every row is account 1, with a warning for each: account
// 1 holds no membership, so nobody whose institution left the active stages would lose it.
reset_site( $seed );
member( 40, $not_moving );
member( 41, $confirmed );
$GLOBALS['ids_as_rows'] = true;
$row_warnings           = array();
set_error_handler( static function ( $number, $message ) use ( &$row_warnings ) { $row_warnings[] = $message; return true; } );

WPCPM_Institutions_Sync::start();
run_to_end();

restore_error_handler();
$GLOBALS['ids_as_rows'] = false;

ck( 'the member of the Not Moving Forward institution is detached, the Confirmed one\'s is left alone, and nothing warns',
	array( isset( $GLOBALS['calls']['detach'] ) ? array_column( $GLOBALS['calls']['detach'], 0 ) : array(), isset( $GLOBALS['members'][41] ), get_option( WPCPM_Institutions_Sync::OPT_REPORT )['stats']['revoked'], $row_warnings ),
	array( array( 40 ), true, 1, array() ) );

/* ---- cancel, lock, start ------------------------------------------------- */

echo "\n=== cancel(), the lock, start() ===\n";

reset_site( $seed );
WPCPM_Institutions_Sync::start();
WPCPM_Institutions_Sync::cancel();
ck( 'cancel() clears the state, the lock and the tick', array( get_option( WPCPM_Institutions_Sync::OPT_STATE ), get_option( WPCPM_Institutions_Sync::OPT_LOCK ), isset( $GLOBALS['cron'][ WPCPM_Institutions_Sync::CRON_TICK ] ) ), array( false, false, false ) );
ck( 'and the run is no longer running', WPCPM_Institutions_Sync::is_running(), false );

reset_site( $seed );
WPCPM_Institutions_Sync::start();
// The lock's row holds the time it runs to (1.123.58, `WPCPM_Lock`): one another tick took just now.
$GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_LOCK ] = (string) ( time() + WPCPM_Institutions_Sync::LOCK_TIMEOUT );
WPCPM_Institutions_Sync::tick();
ck( 'a fresh lock held elsewhere makes a tick do nothing', array( WPCPM_Institutions_Sync::progress()['phase'], get_option( WPCPM_Institutions_Sync::OPT_STATE )['steps'] ), array( 'countries', array() ) );

$GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_LOCK ] = time() - WPCPM_Institutions_Sync::LOCK_TIMEOUT - 1;
WPCPM_Institutions_Sync::tick( 1 );
ck( 'a stale lock is taken over', array( 'countries' !== WPCPM_Institutions_Sync::progress()['phase'] ), array( true ) );

/* ---- the progress payload ------------------------------------------------- */

echo "\n=== The progress payload ===\n";

// With stubbed I/O a one-second budget finishes the whole run, so the mid-run payload is
// read by placing the state where a tick would leave it: countries done, records begun.
reset_site( $seed );
WPCPM_Institutions_Sync::start();
$GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_STATE ]['phase'] = 'records';
$GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_STATE ]['steps'] = array( 'countries' => 1 );
$GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_STATE ]['stats']['records_seen'] = 100;

$progress = WPCPM_Institutions_Sync::progress();
$keys     = array_keys( $progress );
sort( $keys );
ck( 'the payload has every key the students sync has', $keys, array( 'detail', 'elapsed', 'error', 'idle', 'label', 'percent', 'phase', 'running', 'stalled', 'stats', 'step', 'step_label', 'step_total' ) );
ck( 'the keys admin.js reads are typed as it expects',
	array( is_bool( $progress['running'] ), is_string( $progress['label'] ), is_string( $progress['step_label'] ), is_int( $progress['percent'] ), is_string( $progress['detail'] ), is_int( $progress['elapsed'] ), is_bool( $progress['stalled'] ) ),
	array( true, true, true, true, true, true, true ) );
ck( 'running, on step two of four', array( $progress['running'], $progress['step'], $progress['step_total'], $progress['step_label'], $progress['phase'] ), array( true, 2, 4, 'Step 2 of 4', 'records' ) );
ck( 'the label names the phase and the detail counts it', array( $progress['label'], $progress['detail'] ), array( 'Reading the site\'s institutions…', '100 institutions read · 0 agreement records rebuilt' ) );
ck( 'the percent is the countries\' weight once they are done', $progress['percent'], 15 );

$GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_STATE ]['steps'] = array( 'countries' => 1, 'records' => 3 );
ck( 'and climbs through the records phase by its slices', WPCPM_Institutions_Sync::progress()['percent'], 34 );
ck( 'the phase weights are the design\'s', array_map( static function ( $p ) { return $p['weight']; }, WPCPM_Institutions_Sync::phases() ), array( 'countries' => 15, 'records' => 45, 'provision' => 25, 'revoke' => 15 ) );
// 1.123.102, Part A, item 22, and round 6, G2: the countries step reads nothing and only counts the countries the site
// keeps, so it is Starting, and its detail says what it counts: the progress line has no empty part between its separators.
$GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_STATE ]['phase'] = 'countries';
$a22_countries = WPCPM_Institutions_Sync::progress();
ck( 'A22: the countries step is Starting and counts the site\'s countries', array( $a22_countries['label'], $a22_countries['detail'], $a22_countries['step_label'] ), array( 'Starting…', 'Counting the countries the site keeps…', 'Step 1 of 4' ) );

// The provision phase says what it is doing rather than what it would do, and counts both
// halves a manager cares about: the accounts made, and the addresses that stopped one.
$GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_STATE ]['phase']                 = 'provision';
$GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_STATE ]['stats']['provisioned']  = 3;
$GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_STATE ]['stats']['conflicts']    = 2;
ck( 'the provision phase names the work and counts it', array( WPCPM_Institutions_Sync::progress()['label'], WPCPM_Institutions_Sync::progress()['detail'] ), array( 'Creating the institution accounts…', '3 accounts created · 2 addresses already taken' ) );
$GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_STATE ]['phase'] = 'records';

ck( 'a run whose ticks keep coming is not stalled', WPCPM_Institutions_Sync::progress()['stalled'], false );
$GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_STATE ]['touched'] = time() - WPCPM_Institutions_Sync::LOCK_TIMEOUT - 5;
ck( 'a run whose ticks stopped reads as stalled', WPCPM_Institutions_Sync::progress()['stalled'], true );

run_to_end();
ck( 'a finished run reports 100 and not running', array( WPCPM_Institutions_Sync::progress()['percent'], WPCPM_Institutions_Sync::progress()['running'] ), array( 100, false ) );

/* ---- the schedule --------------------------------------------------------- */

echo "\n=== The schedule ===\n";

// Since 1.98.2 every sync runs on the one three-hour recurrence, staggered by the
// minute of the cycle each takes so that no two of them start in the same WP-Cron request:
// students at +0:30, mentors at +1:00, institutions at +1:30, sponsors at +2:00. The cycle's
// origin is the students sync's next run less its own offset, so the four positions are
// measured from one point rather than chained off each other.
reset_site( $seed );
$GLOBALS['cron'][ WPCPM_Students_Sync::CRON_AUTO ]            = 2000000000;
$GLOBALS['cron_recurrence'][ WPCPM_Students_Sync::CRON_AUTO ] = WPCPM_Students_Sync::EVERY_THREE_HOURS;
$cycle = 2000000000 - WPCPM_Students_Sync::SCHEDULE_OFFSET_MINUTES * MINUTE_IN_SECONDS;

WPCPM_Institutions_Sync::schedule();

ck( 'the run sits at +1:30 of the three-hour cycle', $GLOBALS['cron'][ WPCPM_Institutions_Sync::CRON_DAILY ], $cycle + 90 * MINUTE_IN_SECONDS );
ck( 'on the three-hour recurrence the students sync registers', wp_get_schedule( WPCPM_Institutions_Sync::CRON_DAILY ), WPCPM_Students_Sync::EVERY_THREE_HOURS );
ck( 'and no daily event is left behind', 'daily' === wp_get_schedule( WPCPM_Institutions_Sync::CRON_DAILY ), false );
// The recurrence is registered once, by the students sync, and referenced here. Registering a
// second interval under another name would give two sets of events nobody could keep in step.
ck( 'the offset is read from the class rather than copied', WPCPM_Institutions_Sync::SCHEDULE_OFFSET_MINUTES, 90 );
// The mentors run is named here too, because it is the neighbor this one is nearest to: it
// takes +1:00 and this takes +1:30. Its offset is read from the source rather than the class -
// this suite carries a one-method stand-in for WPCPM_Mentors_Sync and the real one needs an
// Airtable stand-in that is not here - and every offset of the cycle is held apart from the
// others in bin/test-sync-schedule.php, where every class that takes one is loaded.
$mentors_src = file_get_contents( dirname( __DIR__ ) . '/includes/modules/class-wpcpm-mentors-sync.php' );
$mentors_off = preg_match( '/const SCHEDULE_OFFSET_MINUTES\s*=\s*(\d+);/', $mentors_src, $m ) ? (int) $m[1] : 0;

ck( 'and it is a different minute of the cycle from the students run and the mentors run, inside the cycle',
	array(
		$mentors_off > 0,
		WPCPM_Institutions_Sync::SCHEDULE_OFFSET_MINUTES === WPCPM_Students_Sync::SCHEDULE_OFFSET_MINUTES,
		WPCPM_Institutions_Sync::SCHEDULE_OFFSET_MINUTES === $mentors_off,
		WPCPM_Institutions_Sync::SCHEDULE_OFFSET_MINUTES < 180,
	),
	array( true, false, false, true ) );

// A second call changes nothing: the recurrence already matches, so the event keeps its moment.
$placed = $GLOBALS['cron'][ WPCPM_Institutions_Sync::CRON_DAILY ];
WPCPM_Institutions_Sync::schedule();
ck( 'a second call leaves the event where it is', $GLOBALS['cron'][ WPCPM_Institutions_Sync::CRON_DAILY ], $placed );

// **The upgrade path.** An event already in the cron array keeps whatever schedule it was
// created with, so a site that has been running this sync daily would go on running it daily
// forever with the code here saying three hours and nothing anywhere reporting the
// disagreement. The recurrence is checked, not merely the existence.
$GLOBALS['cron'][ WPCPM_Institutions_Sync::CRON_DAILY ]            = 1234;
$GLOBALS['cron_recurrence'][ WPCPM_Institutions_Sync::CRON_DAILY ] = 'daily';

WPCPM_Institutions_Sync::schedule();

ck( 'a daily event left by an earlier version moves onto the three-hour recurrence', wp_get_schedule( WPCPM_Institutions_Sync::CRON_DAILY ), WPCPM_Students_Sync::EVERY_THREE_HOURS );
ck( 'and takes the cycle offset rather than keeping its old moment', $GLOBALS['cron'][ WPCPM_Institutions_Sync::CRON_DAILY ], $cycle + 90 * MINUTE_IN_SECONDS );

$placed = $GLOBALS['cron'][ WPCPM_Institutions_Sync::CRON_DAILY ];
WPCPM_Institutions_Sync::schedule();
ck( 'and the run after the upgrade changes nothing again', array( $GLOBALS['cron'][ WPCPM_Institutions_Sync::CRON_DAILY ], wp_get_schedule( WPCPM_Institutions_Sync::CRON_DAILY ) ), array( $placed, WPCPM_Students_Sync::EVERY_THREE_HOURS ) );

reset_site( $seed );
$before = time();
WPCPM_Institutions_Sync::schedule();
ck( 'with no students sync scheduled, the cycle starts now',
	array(
		$GLOBALS['cron'][ WPCPM_Institutions_Sync::CRON_DAILY ] >= $before + 90 * MINUTE_IN_SECONDS,
		$GLOBALS['cron'][ WPCPM_Institutions_Sync::CRON_DAILY ] <= time() + 90 * MINUTE_IN_SECONDS,
	),
	array( true, true ) );
ck( 'still on the three-hour recurrence', wp_get_schedule( WPCPM_Institutions_Sync::CRON_DAILY ), WPCPM_Students_Sync::EVERY_THREE_HOURS );

// **A stalled site keeps the stagger.** `cycle_start()` reads the students sync's next run, and
// on a site whose WP-Cron has not fired for hours that timestamp is already in the past: the
// cycle it names is over, and every offset measured into it is overdue with it, so the one
// catch-up request that finally comes fires two syncs together - the single thing the offsets
// exist to prevent. The origin is never earlier than now, so the first run after a stall is
// staggered again.
reset_site( $seed );
$GLOBALS['cron'][ WPCPM_Students_Sync::CRON_AUTO ]            = time() - 5 * HOUR_IN_SECONDS;
$GLOBALS['cron_recurrence'][ WPCPM_Students_Sync::CRON_AUTO ] = WPCPM_Students_Sync::EVERY_THREE_HOURS;
$before = time();
WPCPM_Institutions_Sync::schedule();
ck( 'a students run five hours overdue does not drag this one into the past with it',
	array(
		WPCPM_Students_Sync::cycle_start() >= $before,
		$GLOBALS['cron'][ WPCPM_Institutions_Sync::CRON_DAILY ] >= $before + 90 * MINUTE_IN_SECONDS,
	),
	array( true, true ) );

WPCPM_Institutions_Sync::start();
WPCPM_Institutions_Sync::unschedule();
ck( 'unschedule() drops both events', array( isset( $GLOBALS['cron'][ WPCPM_Institutions_Sync::CRON_DAILY ] ), isset( $GLOBALS['cron'][ WPCPM_Institutions_Sync::CRON_TICK ] ) ), array( false, false ) );

reset_site( $seed );
WPCPM_Institutions_Sync::register_cron();
ck( 'register_cron() listens on both hooks and schedules', array( $GLOBALS['calls']['add_action'], isset( $GLOBALS['cron'][ WPCPM_Institutions_Sync::CRON_DAILY ] ) ), array( array( 'wpcpm_institutions_sync_daily', 'wpcpm_institutions_sync_tick' ), true ) );

// The daily entry point: off when auto_sync is off, and never on top of a live run.
reset_site( $seed );
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['auto_sync'] = false;
WPCPM_Institutions_Sync::cron_daily();
ck( 'cron_daily() does nothing with auto_sync off', WPCPM_Institutions_Sync::is_running(), false );

reset_site( $seed );
WPCPM_Institutions_Sync::start();
$GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_STATE ]['phase']   = 'records';
$GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_STATE ]['started'] = 1500000000;
WPCPM_Institutions_Sync::cron_daily();
ck( 'cron_daily() leaves a live run alone', array( get_option( WPCPM_Institutions_Sync::OPT_STATE )['phase'], get_option( WPCPM_Institutions_Sync::OPT_STATE )['started'] ), array( 'records', 1500000000 ) );

$GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_STATE ]['touched'] = time() - WPCPM_Institutions_Sync::LOCK_TIMEOUT - 5;
WPCPM_Institutions_Sync::cron_daily();
ck( 'but restarts a stalled one from the top', array( get_option( WPCPM_Institutions_Sync::OPT_STATE )['phase'], get_option( WPCPM_Institutions_Sync::OPT_STATE )['started'] > 1500000000 ), array( 'countries', true ) );

reset_site( $seed );
// **Nothing has registered the recurrence yet, and that is the activation request exactly.**
// `register_activation_hook()` fires in a request where `plugins_loaded` has already run, so
// `wpcpm_bootstrap()` has not, so `WPCPM_Students_Sync::register_cron()` has not put
// `cron_interval()` on the `cron_schedules` filter. Core drops an event whose recurrence it
// cannot name, so `schedule()` has to register the interval itself before it schedules or the
// site comes up with no event at all and nothing saying so.
$GLOBALS['filters'] = array();
WPCPM_Institutions_Sync::activate();
ck( 'activate() schedules the run', isset( $GLOBALS['cron'][ WPCPM_Institutions_Sync::CRON_DAILY ] ), true );
// A fresh activation goes straight onto the three-hour recurrence: there is no daily event to
// migrate from, and the site must not spend a day on the old cadence waiting for one.
ck( 'and a fresh activation schedules the three-hour event directly', wp_get_schedule( WPCPM_Institutions_Sync::CRON_DAILY ), WPCPM_Students_Sync::EVERY_THREE_HOURS );
ck( 'because it registered the recurrence itself first', array_key_exists( WPCPM_Students_Sync::EVERY_THREE_HOURS, wp_get_schedules() ), true );
WPCPM_Institutions_Sync::schedule();
ck( 'and registered it once, however many times schedule() runs', count( isset( $GLOBALS['filters']['cron_schedules'] ) ? $GLOBALS['filters']['cron_schedules'] : array() ), 1 );
WPCPM_Institutions_Sync::deactivate();
ck( 'deactivate() unschedules', isset( $GLOBALS['cron'][ WPCPM_Institutions_Sync::CRON_DAILY ] ), false );

// **Only the syncs moved.** The housekeeping runs sweep the site's own tables and the
// mentor checker scrapes WordPress.org profiles; neither reads Airtable, so neither has a
// reason to run eight times a day. Read from the source, because the classes that schedule
// them are not loaded here and the point is that the recurrence in the code did not change.
$housekeeping = file_get_contents( dirname( __DIR__ ) . '/includes/modules/class-wpcpm-institutions.php' );
$checker      = file_get_contents( dirname( __DIR__ ) . '/includes/tools/class-wpcpm-mentor-checker-runner.php' );

// The six are one list, `daily_jobs()`, and one call puts each of them on the clock, daily.
$daily_jobs = substr( $housekeeping, (int) strpos( $housekeeping, 'private static function daily_jobs()' ) );
$daily_jobs = substr( $daily_jobs, 0, (int) strpos( $daily_jobs, "\n\t}\n" ) );
ck( 'the ceiling\'s sweep and the application purge are still daily', array(
	1 === substr_count( $housekeeping, 'wp_schedule_event(' ) && false !== strpos( $housekeeping, "'daily', \$hook );" ),
	false !== strpos( $daily_jobs, 'WPCPM_Ceiling::CRON_SWEEP' ),
	false !== strpos( $daily_jobs, 'self::CRON_PURGE' ),
), array( true, true, true ) );
// The checker moved too, on its own and later: from weekly to daily in 1.122.4, at the owner's
// request, and still not onto the syncs' three hours.
ck( 'and the mentor checker runs daily, not on the syncs\' three hours', 1 === preg_match( "#const RECURRENCE\s*=\s*'daily';#", $checker ), true );

echo "\n=== One run at a time, on the atomic lock (LOG-05, LOG-07, 1.123.58) ===\n";

/** A run part of the way through the site's list, last moved on `$ago` seconds ago. */
function going_state( $ago ) {
	return array(
		'phase'     => 'records',
		'started'   => time() - $ago - 60,
		'touched'   => time() - $ago,
		'steps'     => array( 'countries' => 1 ),
		'rows'      => array(),
		'documents' => array(),
		'indexed'   => false,
		'rebuild'   => array(),
		'stats'     => WPCPM_Institutions_Sync::empty_stats(),
		'notices'   => array(),
		'marker'    => 'the run going',
	);
}

/** The tick lock's private steps, as a tick takes them. */
function institutions_lock( $method ) {
	$m = new ReflectionMethod( 'WPCPM_Institutions_Sync', $method );
	if ( PHP_VERSION_ID < 80100 ) {
		$m->setAccessible( true );
	}

	return $m->invoke( null );
}

reset_site( $seed );
update_option( WPCPM_Institutions_Sync::OPT_STATE, going_state( 10 ) );
$GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_LOCK ] = (string) ( time() + 100 );
$lock_before                                         = $GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_LOCK ];
$refused                                             = WPCPM_Institutions_Sync::start();
ck( 'start() refuses while a run is going and has not stalled, and leaves the state and the lock as they were',
	array( is_wp_error( $refused ) ? $refused->get_error_code() : $refused, get_option( WPCPM_Institutions_Sync::OPT_STATE ) === going_state( 10 ), $GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_LOCK ] ?? null, get_option( WPCPM_Institutions_Sync::OPT_ERROR ) ),
	array( 'wpcpm_sync_running', true, $lock_before, false ) );

update_option( WPCPM_Institutions_Sync::OPT_STATE, going_state( 200 ) );
$started = WPCPM_Institutions_Sync::start();
$fresh   = get_option( WPCPM_Institutions_Sync::OPT_STATE );
ck( 'a stalled run may be started again', array( $started, $fresh['phase'], array_key_exists( 'marker', $fresh ) ), array( true, 'countries', false ) );

update_option( WPCPM_Institutions_Sync::OPT_STATE, going_state( 10 ) );
$restarted = WPCPM_Institutions_Sync::start( false, true );
$fresh     = get_option( WPCPM_Institutions_Sync::OPT_STATE );
ck( 'start() with restart starts again from the beginning, and lets the lock go with the run it replaced',
	array( $restarted, $fresh['phase'], array_key_exists( 'marker', $fresh ), isset( $GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_LOCK ] ) ),
	array( true, 'countries', false, false ) );
WPCPM_Institutions_Sync::cancel();

$GLOBALS['wpdb'] = new WPCPM_Test_Options_Wpdb();
$first           = institutions_lock( 'acquire_lock' );
$second          = institutions_lock( 'acquire_lock' );
ck( 'two ticks taking the lock at once: one gets it', array( $first, $second, count( preg_grep( '/^INSERT IGNORE INTO wp_options .*wpcpm_institutions_lock/', $GLOBALS['wpdb']->statements ) ) ), array( true, false, 2 ) );
ck( 'and while it is held, a tick holds the run\'s lock', WPCPM_Institutions_Sync::lock_held(), true );
institutions_lock( 'release_lock' );
ck( 'and the one that got it lets it go', array( isset( $GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_LOCK ] ), WPCPM_Institutions_Sync::lock_held() ), array( false, false ) );

institutions_lock( 'acquire_lock' );
// The lock ran out under this tick, and a second tick took it over.
$GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_LOCK ] = (string) ( time() + 500 );
institutions_lock( 'release_lock' );
ck( 'a tick whose lock was taken over does not let go of its successor\'s', WPCPM_Lock::until( WPCPM_Institutions_Sync::OPT_LOCK ), time() + 500 );
unset( $GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_LOCK ] );

// Every slice holds the lock for longer, so a run of many slices in one tick is not taken over by another.
reset_site( $seed );
$GLOBALS['wpdb'] = new WPCPM_Test_Options_Wpdb();
update_option( WPCPM_Institutions_Sync::OPT_STATE, array_merge( going_state( 0 ), array( 'indexed' => true, 'rebuild' => array_map( static function ( $n ) { return sprintf( 'recNOTREAD%07d', $n ); }, range( 1, 3 * WPCPM_Institutions_Sync::REBUILD_BATCH ) ) ) ) );
WPCPM_Institutions_Sync::tick( 60 );
ck( 'the lock is held for longer after every slice: three of the agreements, one of the accounts given, one of those taken',
	array( count( preg_grep( '/^UPDATE wp_options .*wpcpm_institutions_lock/', $GLOBALS['wpdb']->statements ) ), WPCPM_Institutions_Sync::is_running() ),
	array( 5, false ) );

// A restart while a tick rebuilds the agreements: the restart lets the
// lock go, and the old tick finds it gone before its next state write, and stops.
reset_site( $seed );
$GLOBALS['wpdb'] = new WPCPM_Test_Options_Wpdb();
$rebuilding      = array_merge( going_state( 0 ), array( 'indexed' => true, 'rebuild' => array_map( static function ( $n ) { return sprintf( 'recNOTREAD%07d', $n ); }, range( 1, 3 * WPCPM_Institutions_Sync::REBUILD_BATCH ) ) ) );
$restarted_run   = array_merge( going_state( 0 ), array( 'phase' => 'countries', 'marker' => 'the restarted run' ) );
update_option( WPCPM_Institutions_Sync::OPT_STATE, $rebuilding );
$GLOBALS['after_write'][ WPCPM_Institutions_Sync::OPT_STATE ] = static function () use ( $restarted_run ) {
	$GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_STATE ] = $restarted_run;
	$GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_LOCK ]  = (string) ( time() + 900 );
};
WPCPM_Institutions_Sync::tick( 60 );
ck( 'a tick whose lock was taken over stops before its next state write',
	array( isset( $GLOBALS['after_write'][ WPCPM_Institutions_Sync::OPT_STATE ] ), get_option( WPCPM_Institutions_Sync::OPT_STATE ) === $restarted_run, WPCPM_Lock::until( WPCPM_Institutions_Sync::OPT_LOCK ) ),
	array( false, true, time() + 900 ) );
unset( $GLOBALS['after_write'], $GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_LOCK ] );

/* ---- the record on the site (R2) ------------------------------------------- */

echo "\n=== The record on the site ===\n";

// A site that has run once: its index, its countries map, and the agreement options that run wrote.
reset_site( $seed );
WPCPM_Institutions_Sync::start();
run_to_end();

$site_rows = WPCPM_Institutions_Index::rows();
$with_doc  = 'recSEED0000000008'; // Confirmed: its Drive link is in its record on the site.
$opt_doc   = 'recSEED0000000010'; // Not Moving Forward: the link only its agreement option holds.


// What a school is part of (`WPCPM_Institution_Groups`) is on its row, and the run below keeps it.
$GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ]['rows'][ $opt_doc ]['part_of'] = $with_doc;
WPCPM_Institutions_Index::forget_cached();
$site_rows = WPCPM_Institutions_Index::rows();

$GLOBALS['site_answers'][ $with_doc ] = array( WPCPM_Institution_Agreement::RECORD_DOCUMENT => ' https://drive.google.com/file/d/SITEDOC0001/view ' );
$GLOBALS['opts'][ WPCPM_Institution_Agreement::option_name( $opt_doc ) ]['drive_url'] = 'https://drive.google.com/file/d/OPTDOC0001/view';

member( 50, $not_moving );
member( 51, $confirmed );
member( 52, $gone );

$index_before     = serialize( get_option( WPCPM_Institutions_Index::OPT_NAME ) );
$countries_before = serialize( get_option( WPCPM_Countries::OPT_NAME ) );
$tests_before     = serialize( get_option( WPCPM_Test_Institutions::OPTION ) );
$GLOBALS['calls'] = array();

WPCPM_Institutions_Sync::start();
run_to_end();
$site_report = get_option( WPCPM_Institutions_Sync::OPT_REPORT );

ck( 'Review Focus 2: the whole run asks Airtable nothing: its client is not even loaded', class_exists( 'WPCPM_Airtable', false ), false );
ck( 'the index, the countries map and the remembered test institutions are left byte for byte as they were',
	array( serialize( get_option( WPCPM_Institutions_Index::OPT_NAME ) ) === $index_before, serialize( get_option( WPCPM_Countries::OPT_NAME ) ) === $countries_before, serialize( get_option( WPCPM_Test_Institutions::OPTION ) ) === $tests_before ),
	array( true, true, true ) );
ck( 'a run that reads the site\'s own list keeps what a school is part of', WPCPM_Institutions_Index::row( $opt_doc )['part_of'] ?? null, $with_doc );
ck( 'the countries phase counts the stored map, and the records phase the index\'s rows, every one rebuilt',
	array( $site_report['stats']['countries'], $site_report['stats']['records_seen'], $site_report['stats']['rebuilt'] ),
	array( count( WPCPM_Countries::all() ), count( $site_rows ), count( $site_rows ) ) );
ck( 'the run read the records\' links once, for every row at once', isset( $GLOBALS['calls']['answers_for'] ) ? $GLOBALS['calls']['answers_for'] : null, array( count( $site_rows ) ) );

$want_blocks = array();
foreach ( $site_rows as $record_id => $row ) {
	$block                     = $row['agreement'];
	$want_blocks[ $record_id ] = array(
		'status'           => $block['status'],
		'kind'             => $block['kind'],
		'accepted_on'      => $block['accepted_on'],
		'signed_on'        => $block['signed_on'],
		'accepted_by'      => $block['accepted_by'],
		'document'         => $with_doc === $record_id ? 'https://drive.google.com/file/d/SITEDOC0001/view' : ( $opt_doc === $record_id ? 'https://drive.google.com/file/d/OPTDOC0001/view' : '' ),
		'submitted_on'     => $block['submitted_on'],
		'template_version' => $block['template_version'],
	);
}
ck( 'every agreement option is rebuilt from the index row\'s agreement block and the record\'s link, trimmed, and a school whose record has no link keeps the one its option holds',
	$GLOBALS['calls']['rebuild'],
	$want_blocks );
ck( 'the revoke phase runs as today: the members of the school at Not Moving Forward and of the one the index does not hold are detached, the Confirmed one\'s member kept',
	array( array_map( static function ( $call ) { return $call[0]; }, isset( $GLOBALS['calls']['detach'] ) ? $GLOBALS['calls']['detach'] : array() ), isset( $GLOBALS['members'][51] ) ),
	array( array( 50, 52 ), true ) );
ck( 'the run pays the index changes the agreement path owes, once, and asks of every school rebuilt whether one is still owed',
	array( $GLOBALS['calls']['pay_index_debts'] ?? 0, count( $GLOBALS['calls']['owes_index'] ?? array() ) ),
	array( 1, count( $site_rows ) ) );

// An acceptance whose index patch its lock refused: the school is still owed, so its option, which the acceptance
// wrote, is not rebuilt from a row that lacks the change. And an agreement write that lands on a row after the
// records phase read the rows: the option is rebuilt from the row as it is now, not as the run first read it.
$owed_school       = $confirmed;
$meanwhile         = $opt_doc;
$owed_option       = get_option( WPCPM_Institution_Agreement::option_name( $owed_school ) );
$meanwhile_block   = WPCPM_Institutions_Index::row( $meanwhile )['agreement'];
$GLOBALS['owed']   = array( $owed_school );
$GLOBALS['calls']  = array();
$GLOBALS['write_meanwhile'] = array( $meanwhile => array( 'agreement' => array_merge( $meanwhile_block, array( 'status' => 'Revoked' ) ) ) );
WPCPM_Institutions_Sync::start();
run_to_end();
ck( 'a school still owed an index change keeps the option its agreement write left, and is not rebuilt',
	array( array_key_exists( $owed_school, $GLOBALS['calls']['rebuild'] ?? array() ), get_option( WPCPM_Institution_Agreement::option_name( $owed_school ) ) === $owed_option ),
	array( false, true ) );
ck( 'and a row an agreement write changed after the records phase read it is rebuilt as it is now',
	$GLOBALS['calls']['rebuild'][ $meanwhile ]['status'] ?? null,
	'Revoked' );
$GLOBALS['owed'] = array();
WPCPM_Institutions_Index::patch( $meanwhile, array( 'agreement' => $meanwhile_block ) );

// The outside review, O1: a row behind its school's option (a change to the row that was lost) never takes the school's access away. The option stays, the school is
// counted and named; a school whose option and row agree is rebuilt as today; one with a change owed is passed over
// without the notice.
$o1_school = $confirmed;
$o1_name   = trim( (string) WPCPM_Institutions_Index::row( $o1_school )['name'] );
$o1_block  = WPCPM_Institutions_Index::row( $o1_school )['agreement'];
WPCPM_Institutions_Index::patch( $o1_school, array( 'agreement' => array_merge( $o1_block, array( 'status' => 'Awaiting review' ) ) ) );
$GLOBALS['opts'][ WPCPM_Institution_Agreement::option_name( $o1_school ) ] = array( 'v' => 1, 'settled' => true, 'airtable_status' => ' Accepted ', 'drive_url' => '', 'updated' => 1 );
$o1_option = get_option( WPCPM_Institution_Agreement::option_name( $o1_school ) );
$o1_wrote  = serialize( $GLOBALS['opts'] );
$GLOBALS['calls'] = array();
WPCPM_Institutions_Sync::start();
run_to_end();
$o1_report   = get_option( WPCPM_Institutions_Sync::OPT_REPORT );
$o1_sentence = 'The site\'s list is behind on the agreement of ' . $o1_name . ', so its page was left as it is. Tell the product owner.';
ck( 'o1_behind_left_as_is: a row behind its school\'s option leaves the option as it is, settled, not rebuilt; the school counted beside rebuilt and settled, and named in one notice',
	array( get_option( WPCPM_Institution_Agreement::option_name( $o1_school ) ) === $o1_option, array_key_exists( $o1_school, $GLOBALS['calls']['rebuild'] ?? array() ), $o1_report['stats']['behind'] ?? null, $o1_report['stats']['rebuilt'] ?? null, count( array_keys( (array) $o1_report['notices'], $o1_sentence, true ) ) ),
	array( true, false, 1, count( $site_rows ) - 1, 1 ) );
ck( 'and its settled option is still counted settled; every other school is rebuilt as today',
	array( ( $o1_report['stats']['settled'] ?? 0 ) >= 1, count( $GLOBALS['calls']['rebuild'] ?? array() ) ),
	array( true, count( $site_rows ) - 1 ) );

// A school with no name is named by its record ID.
WPCPM_Institutions_Index::patch( $o1_school, array( 'name' => '' ) );
WPCPM_Institutions_Sync::start();
run_to_end();
ck( 'a school with no name is named by its record ID',
	in_array( 'The site\'s list is behind on the agreement of ' . $o1_school . ', so its page was left as it is. Tell the product owner.', (array) get_option( WPCPM_Institutions_Sync::OPT_REPORT )['notices'], true ),
	true );
WPCPM_Institutions_Index::patch( $o1_school, array( 'name' => $o1_name ) );

// A change owed for that school: passed over as today, with no notice and no count.
$GLOBALS['owed']  = array( $o1_school );
$GLOBALS['calls'] = array();
WPCPM_Institutions_Sync::start();
run_to_end();
$o1_owed = get_option( WPCPM_Institutions_Sync::OPT_REPORT );
ck( 'a school with a change owed is passed over as today, without the notice',
	array( array_key_exists( $o1_school, $GLOBALS['calls']['rebuild'] ?? array() ), $o1_owed['stats']['behind'] ?? null, in_array( $o1_sentence, (array) $o1_owed['notices'], true ) ),
	array( false, 0, false ) );
$GLOBALS['owed'] = array();

// Option and row agreeing again: rebuilt as today, no notice. The option as a rebuild from that row leaves it: settled
// only when its status settles (round 2, R1).
WPCPM_Institutions_Index::patch( $o1_school, array( 'agreement' => $o1_block ) );
$GLOBALS['opts'][ WPCPM_Institution_Agreement::option_name( $o1_school ) ]['airtable_status'] = (string) $o1_block['status'];
$GLOBALS['opts'][ WPCPM_Institution_Agreement::option_name( $o1_school ) ]['settled']         = WPCPM_Institution_Agreement::status_settles( $o1_block['status'] );
$GLOBALS['calls'] = array();
WPCPM_Institutions_Sync::start();
run_to_end();
$o1_agree = get_option( WPCPM_Institutions_Sync::OPT_REPORT );
ck( 'a school whose option and row agree is rebuilt as today',
	array( array_key_exists( $o1_school, $GLOBALS['calls']['rebuild'] ?? array() ), $o1_agree['stats']['behind'] ?? null, $o1_agree['stats']['rebuilt'] ?? null, in_array( $o1_sentence, (array) $o1_agree['notices'], true ) ),
	array( true, 0, count( $site_rows ), false ) );

// Round 2, R1: only a settled option over a row whose status does not settle, with nothing owed, is passed over. A
// row ahead of its option (a template generated, an upload whose own Airtable write was refused) is rebuilt from the
// row, as before O1.
$r1_run = static function ( array $option, $row_status ) use ( $o1_school, $o1_block, $o1_sentence ) {
	WPCPM_Institutions_Index::patch( $o1_school, array( 'agreement' => array_merge( $o1_block, array( 'status' => $row_status ) ) ) );
	$GLOBALS['opts'][ WPCPM_Institution_Agreement::option_name( $o1_school ) ] = array_merge( array( 'v' => 1, 'drive_url' => '', 'updated' => 1 ), $option );
	$before           = get_option( WPCPM_Institution_Agreement::option_name( $o1_school ) );
	$GLOBALS['calls'] = array();
	WPCPM_Institutions_Sync::start();
	run_to_end();
	$report = get_option( WPCPM_Institutions_Sync::OPT_REPORT );
	return array(
		array_key_exists( $o1_school, $GLOBALS['calls']['rebuild'] ?? array() ),
		$report['stats']['behind'] ?? null,
		in_array( $o1_sentence, (array) $report['notices'], true ),
		get_option( WPCPM_Institution_Agreement::option_name( $o1_school ) ) === $before,
	);
};
ck( 'r1_settled_over_awaiting: a settled option over a row at Awaiting review is passed over, counted, named, the option untouched', $r1_run( array( 'settled' => true, 'airtable_status' => 'Accepted' ), 'Awaiting review' ), array( false, 1, true, true ) );
ck( 'r1_settled_over_sent: and over a row at Sent the same', $r1_run( array( 'settled' => true, 'airtable_status' => 'On file' ), 'Sent' ), array( false, 1, true, true ) );
ck( 'r1_template_generated: an option at Not started over a row at Template generated is rebuilt from the row, no notice, not counted', $r1_run( array( 'settled' => false, 'airtable_status' => 'Not started' ), 'Template generated' ), array( true, 0, false, false ) );
ck( 'r1_refused_upload: an option at Awaiting review over a row at Awaiting review (an upload whose write was refused) is rebuilt, no notice', array_slice( $r1_run( array( 'settled' => false, 'airtable_status' => 'Awaiting review' ), 'Awaiting review' ), 0, 3 ), array( true, 0, false ) );
ck( 'r1_settled_over_settled: a settled option over a settled row with another status (Accepted over On file) is rebuilt, no notice', array_slice( $r1_run( array( 'settled' => true, 'airtable_status' => 'Accepted' ), 'On file' ), 0, 3 ), array( true, 0, false ) );

// Round 3, P3: the Institutions screen draws one warning notice naming each school the rule protects now, found by the
// one predicate the run uses; read only when the last finished run counted one.
// The reads of the changes owed are counted whichever way they are asked: per school (`owes_index()`) or once for the
// list (`records_owing_index()`, 1.123.102, Part C1). The third answer is how many of them were per school.
$p3_notice = static function () {
	$GLOBALS['calls']['owes_index']          = array();
	$GLOBALS['calls']['records_owing_index'] = 0;
	ob_start();
	WPCPM_Institutions_Sync::render_behind_notice();
	return array( (string) ob_get_clean(), count( $GLOBALS['calls']['owes_index'] ) + $GLOBALS['calls']['records_owing_index'], count( $GLOBALS['calls']['owes_index'] ) );
};
$p3_line   = static function ( $name ) {
	return '<li>' . esc_html( 'The site\'s list is behind on the agreement of ' . $name . ', so its page was left as it is. Tell the product owner.' ) . '</li>';
};
$p3_second       = $opt_doc;
$p3_second_name  = trim( (string) WPCPM_Institutions_Index::row( $p3_second )['name'] );
$p3_second_block = WPCPM_Institutions_Index::row( $p3_second )['agreement'];
$p3_second_opt   = get_option( WPCPM_Institution_Agreement::option_name( $p3_second ) );
// At an active stage for these checks, so the run's revoke phase keeps its option (it is at Not Moving Forward).
$p3_second_stage = (string) WPCPM_Institutions_Index::row( $p3_second )['stage'];
WPCPM_Institutions_Index::patch( $p3_second, array( 'stage' => 'Confirmed' ) );
$r1_run( array( 'settled' => true, 'airtable_status' => 'Accepted' ), 'Awaiting review' );
list( $p3_one, $p3_one_reads ) = $p3_notice();
ck( 'p3_one_school: the screen draws one warning notice in WordPress\'s markup, one line for the one school, as the sync says it',
	array( substr_count( $p3_one, '<div class="notice notice-warning' ), substr_count( $p3_one, '<li>' ), has_text( $p3_one, $p3_line( $o1_name ) ), $p3_one_reads > 0 ),
	array( 1, 1, true, true ) );
WPCPM_Institutions_Index::patch( $p3_second, array( 'agreement' => array_merge( $p3_second_block, array( 'status' => 'Sent' ) ) ) );
$GLOBALS['opts'][ WPCPM_Institution_Agreement::option_name( $p3_second ) ] = array( 'v' => 1, 'settled' => true, 'airtable_status' => 'On file', 'drive_url' => 'https://drive.google.com/file/d/OPTDOC0001/view', 'updated' => 1 );
$r1_run( array( 'settled' => true, 'airtable_status' => 'Accepted' ), 'Awaiting review' );
list( $p3_two, $p3_two_reads, $p3_two_each ) = $p3_notice();
ck( 'p3_two_schools: with two such schools, one notice, a line for each',
	array( get_option( WPCPM_Institutions_Sync::OPT_REPORT )['stats']['behind'], substr_count( $p3_two, '<div class="notice notice-warning' ), substr_count( $p3_two, '<li>' ), has_text( $p3_two, $p3_line( $o1_name ) ), has_text( $p3_two, $p3_line( $p3_second_name ) ) ),
	array( 2, 1, 2, true, true ) );
// 1.123.102, Part C1: the changes owed are read once for the whole list, never once per school.
ck( 'c1_read_once: for a list of several schools the changes owed are read once, and no school is asked one by one', array( $p3_two_reads, $p3_two_each, count( WPCPM_Institutions_Index::rows() ) > 2 ), array( 1, 0, true ) );
$GLOBALS['owed'] = array( $o1_school );
list( $c1_owed, $c1_owed_reads ) = $p3_notice();
$GLOBALS['owed'] = array();
ck( 'c1_owed_passed: a school the list names as owed is answered by that one read and is not listed, the other one still is', array( $c1_owed_reads, has_text( $c1_owed, $p3_line( $o1_name ) ), has_text( $c1_owed, $p3_line( $p3_second_name ) ) ), array( 1, false, true ) );
// A school the rule does not protect (its row ahead of its option) is rebuilt by the run, and the screen does not list it.
$GLOBALS['opts'][ WPCPM_Institution_Agreement::option_name( $p3_second ) ] = array( 'v' => 1, 'settled' => false, 'airtable_status' => 'Not started', 'drive_url' => '', 'updated' => 1 );
WPCPM_Institutions_Index::patch( $p3_second, array( 'agreement' => array_merge( $p3_second_block, array( 'status' => 'Template generated' ) ) ) );
list( $p3_rebuilt ) = $p3_notice();
ck( 'p3_rebuilt_not_listed: a school that is rebuilt, not protected, is not listed', array( substr_count( $p3_rebuilt, '<li>' ), has_text( $p3_rebuilt, $p3_second_name ) ), array( 1, false ) );
// The last finished run counted none: nothing is read and nothing is drawn.
$p3_report = get_option( WPCPM_Institutions_Sync::OPT_REPORT );
$GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_REPORT ]['stats']['behind'] = 0;
ck( 'p3_report_none_reads_nothing: a report with behind at 0 reads no school and draws nothing', $p3_notice(), array( '', 0, 0 ) );
$GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_REPORT ] = $p3_report;
ck( 'p3_one_predicate: rebuild_slice() and the screen ask the one public predicate, and the screen draws it above the tabs',
	array( 1 === preg_match( '/function rebuild_slice\(.*?self::is_behind\(/s', (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions-sync.php' ) ), 1 === preg_match( '/render_not_connected\(\);\s*WPCPM_Institutions_Sync::render_behind_notice\(\);\s*WPCPM_Screen_Tabs::render\(/', (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions.php' ) ) ),
	array( true, true ) );
WPCPM_Institutions_Index::patch( $p3_second, array( 'agreement' => $p3_second_block, 'stage' => $p3_second_stage ) );
$GLOBALS['opts'][ WPCPM_Institution_Agreement::option_name( $p3_second ) ] = $p3_second_opt;
WPCPM_Institutions_Index::patch( $o1_school, array( 'agreement' => $o1_block ) );
$GLOBALS['opts'][ WPCPM_Institution_Agreement::option_name( $o1_school ) ]['airtable_status'] = (string) $o1_block['status'];

// An index that reads as empty while the site holds agreement options is a list lost, not a program with
// no schools: the run stops before the revoke phase, which would take every member off their school.
$kept_index = get_option( WPCPM_Institutions_Index::OPT_NAME );
$GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ] = array( 'v' => 99, 'read' => time(), 'rows' => array() );
member( 53, $confirmed );
$GLOBALS['calls'] = array();
WPCPM_Institutions_Sync::start();
unset( $GLOBALS['cron'][ WPCPM_Institutions_Sync::CRON_TICK ] );
run_to_end();
ck( 'an index that reads as empty while agreement options stand stops the run with its sentence, before any rebuild or detach, and books no tick to try again',
	array(
		get_option( WPCPM_Institutions_Sync::OPT_ERROR ),
		isset( $GLOBALS['calls']['rebuild'] ),
		isset( $GLOBALS['calls']['detach'] ),
		isset( $GLOBALS['members'][53] ),
		isset( $GLOBALS['cron'][ WPCPM_Institutions_Sync::CRON_TICK ] ),
		get_option( WPCPM_Institutions_Sync::OPT_STATE )['notices'],
	),
	array( 'The site\'s list of institutions reads as empty, but agreements or accounts are still held for institutions, so the run stopped and nobody\'s access was changed. The list may have been lost: restore it before the next run.', false, false, true, false, array() ) );
WPCPM_Institutions_Sync::cancel();

// And with no agreement option at all: an account that still holds a membership is the other witness.
$kept_options = array();
foreach ( array_keys( $GLOBALS['opts'] ) as $name ) {
	if ( 0 === strpos( $name, WPCPM_Institution_Agreement::OPT_PREFIX ) ) {
		$kept_options[ $name ] = $GLOBALS['opts'][ $name ];
		unset( $GLOBALS['opts'][ $name ] );
	}
}
$GLOBALS['calls'] = array();
delete_option( WPCPM_Institutions_Sync::OPT_ERROR );
WPCPM_Institutions_Sync::start();
run_to_end();
ck( 'and so does one while no agreement option stands but an account still holds a membership',
	array( get_option( WPCPM_Institutions_Sync::OPT_ERROR ), isset( $GLOBALS['calls']['detach'] ), isset( $GLOBALS['members'][53] ) ),
	array( 'The site\'s list of institutions reads as empty, but agreements or accounts are still held for institutions, so the run stopped and nobody\'s access was changed. The list may have been lost: restore it before the next run.', false, true ) );
WPCPM_Institutions_Sync::cancel();

// With neither, an empty list is a program with no schools yet, and the run goes on.
$members_were       = $GLOBALS['members'];
$GLOBALS['members'] = array();
delete_option( WPCPM_Institutions_Sync::OPT_ERROR );
WPCPM_Institutions_Sync::start();
run_to_end();
ck( 'with neither, an empty list runs to the end with nothing to rebuild', array( get_option( WPCPM_Institutions_Sync::OPT_ERROR ), WPCPM_Institutions_Sync::is_running() ), array( false, false ) );
$GLOBALS['members'] = $members_were;
$GLOBALS['opts']    = array_merge( $GLOBALS['opts'], $kept_options );
$GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ] = $kept_index;

/* ---- the gate closed and opened for one school (R2, Task 15) ---------------- */

echo "\n=== close_gate() and open_gate(), for the Partnership card ===\n";

reset_site( $seed );
WPCPM_Institutions_Sync::start();
run_to_end();
$gate_school = $confirmed;
$other       = 'recSEED0000000118';
member( 70, $gate_school );
member( 71, $gate_school );
member( 72, $other );
$GLOBALS['opts'][ WPCPM_Institution_Agreement::option_name( $gate_school ) ] = array( 'v' => 1, 'settled' => true );
$GLOBALS['opts'][ WPCPM_Institution_Agreement::option_name( $other ) ]       = array( 'v' => 1, 'settled' => true );
$GLOBALS['calls'] = array();

$closed = WPCPM_Institutions_Sync::close_gate( $gate_school, 9 );
ck( 'close_gate() deletes the school\'s agreement option and says it locked it',
	array( $closed['locked'], array_key_exists( WPCPM_Institution_Agreement::option_name( $gate_school ), $GLOBALS['opts'] ), WPCPM_Institution_Agreement::is_settled( $gate_school ) ),
	array( true, false, false ) );
ck( 'and under revoke detaches each of its members with reason revoked, by the actor given, and no other school\'s',
	array( $closed['revoked'], $GLOBALS['calls']['detach'] ?? array(), isset( $GLOBALS['members'][72] ), array_key_exists( WPCPM_Institution_Agreement::option_name( $other ), $GLOBALS['opts'] ) ),
	array( 2, array( array( 70, 'revoked', 9 ), array( 71, 'revoked', 9 ) ), true, true ) );
ck( 'a second close finds nothing left to lock or detach', array_intersect_key( WPCPM_Institutions_Sync::close_gate( $gate_school, 9 ), array( 'locked' => 1, 'revoked' => 1 ) ), array( 'locked' => false, 'revoked' => 0 ) );

$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['institution_on_inactive'] = 'keep';
member( 73, $other );
$GLOBALS['calls'] = array();
$kept_closed      = WPCPM_Institutions_Sync::close_gate( $other, 9 );
ck( 'under keep, close_gate() locks the school and detaches nobody', array( $kept_closed['locked'], $kept_closed['revoked'], isset( $GLOBALS['calls']['detach'] ), isset( $GLOBALS['members'][72], $GLOBALS['members'][73] ) ), array( true, 0, false, true ) );

// Back in the talks: the gate is rebuilt from the school's own index row and record, the Drive link included.
$gate_row = WPCPM_Institutions_Index::row( $other );
WPCPM_Institutions_Index::patch( $other, array( 'agreement' => array_merge( $gate_row['agreement'], array( 'status' => 'Accepted', 'kind' => 'Template', 'accepted_on' => '2026-10-01' ) ) ) );
$GLOBALS['site_answers'][ $other ] = array( WPCPM_Institution_Agreement::RECORD_DOCUMENT => 'https://drive.google.com/file/d/GATEDOC0001/view' );
$GLOBALS['calls'] = array();
ck( 'open_gate() rebuilds the option from the index row\'s block and the record\'s Drive link, so the school is open again',
	array( WPCPM_Institutions_Sync::open_gate( $other ), $GLOBALS['calls']['rebuild'][ $other ]['status'] ?? null, $GLOBALS['calls']['rebuild'][ $other ]['document'] ?? null, WPCPM_Institution_Agreement::is_settled( $other ) ),
	array( true, 'Accepted', 'https://drive.google.com/file/d/GATEDOC0001/view', true ) );

// A school still owed an index change is not rebuilt from a row that lacks it: the change is paid first, or nothing is rebuilt.
delete_option( WPCPM_Institution_Agreement::option_name( $other ) );
$GLOBALS['owed']  = array( $other );
$GLOBALS['pays']  = array();
$GLOBALS['calls'] = array();
ck( 'open_gate() for a school still owed, whose change cannot be paid now, rebuilds nothing and says so',
	array( WPCPM_Institutions_Sync::open_gate( $other ), $GLOBALS['calls']['keep_index'] ?? array(), isset( $GLOBALS['calls']['rebuild'] ), array_key_exists( WPCPM_Institution_Agreement::option_name( $other ), $GLOBALS['opts'] ) ),
	array( false, array( $other ), false, false ) );
$GLOBALS['pays']  = array( $other );
$GLOBALS['calls'] = array();
ck( 'and once the change is paid it rebuilds from the row as it is then',
	array( WPCPM_Institutions_Sync::open_gate( $other ), $GLOBALS['calls']['keep_index'] ?? array(), isset( $GLOBALS['calls']['rebuild'][ $other ] ) ),
	array( true, array( $other ), true ) );
$GLOBALS['owed'] = array();
$GLOBALS['pays'] = array();
ck( 'open_gate() rebuilds nothing for a school the index does not hold, or a malformed key', array( WPCPM_Institutions_Sync::open_gate( 'recNOTINDEX000001' ), WPCPM_Institutions_Sync::open_gate( 'lead-5' ) ), array( false, false ) );

// Fix round 2, R5: the delete is always asked, so a cache that reads the option as gone cannot keep it standing.
$GLOBALS['opts'][ WPCPM_Institution_Agreement::option_name( $other ) ] = array( 'v' => 1, 'settled' => true );
$GLOBALS['stale'] = array( WPCPM_Institution_Agreement::option_name( $other ) );
ck( 'close_gate() deletes an option a stale cache reads as gone, and says what delete_option() answered', array( WPCPM_Institutions_Sync::close_gate( $other, 9 )['locked'], array_key_exists( WPCPM_Institution_Agreement::option_name( $other ), $GLOBALS['opts'] ) ), array( true, false ) );
$GLOBALS['stale'] = array();
// The sync's revoke phase does what it did at 122136b8 (fix round 1, L5): every closing school's option first, then
// the members, each half the step close_gate() takes for one school.
$revoke_source = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions-sync.php' );
ck( 'phase_revoke() and close_gate() share the two halves, delete_gate() and revoke_member()', array( 1 === preg_match( '/function phase_revoke\(.*?self::delete_gate\(.*?self::revoke_member\(/s', $revoke_source ), 1 === preg_match( '/function close_school\(.*?self::delete_gate\(.*?self::revoke_member\(/s', $revoke_source ) ), array( true, true ) );
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['institution_on_inactive'] = 'revoke';
reset_site( $seed );
member( 80, $not_moving );
member( 81, $spam );
member( 82, $not_moving );
foreach ( array( $not_moving, $spam ) as $record ) {
	$GLOBALS['opts'][ WPCPM_Institution_Agreement::option_name( $record ) ] = array( 'v' => 1, 'settled' => true );
}
WPCPM_Institutions_Sync::start();
run_to_end();
$order = array_values( array_filter( $GLOBALS['calls']['order'] ?? array(), static function ( $step ) use ( $not_moving, $spam ) {
	return in_array( $step, array( 'delete ' . WPCPM_Institution_Agreement::option_name( $not_moving ), 'delete ' . WPCPM_Institution_Agreement::option_name( $spam ), 'detach 80', 'detach 81', 'detach 82' ), true );
} ) );
ck( 'the revoke phase deletes both schools\' options first and detaches their members after, as before', array( array_slice( $order, 0, 2 ) == array( 'delete ' . WPCPM_Institution_Agreement::option_name( $not_moving ), 'delete ' . WPCPM_Institution_Agreement::option_name( $spam ) ) || array_slice( $order, 0, 2 ) == array( 'delete ' . WPCPM_Institution_Agreement::option_name( $spam ), 'delete ' . WPCPM_Institution_Agreement::option_name( $not_moving ) ), array_slice( $order, 2 ) ), array( true, array( 'detach 80', 'detach 81', 'detach 82' ) ) );
$locked_counted = get_option( WPCPM_Institutions_Sync::OPT_REPORT )['stats']['locked'];
// Fix wave, F1: locked counts every closing school, as at 122136b8, also one whose option another request deleted
// between the read and the delete (delete_option() then answers false).
reset_site( $seed );
foreach ( array( $not_moving, $spam ) as $record ) {
	$GLOBALS['opts'][ WPCPM_Institution_Agreement::option_name( $record ) ] = array( 'v' => 1, 'settled' => true );
}
$GLOBALS['deleted_elsewhere'] = array( WPCPM_Institution_Agreement::option_name( $spam ) );
WPCPM_Institutions_Sync::start();
run_to_end();
$GLOBALS['deleted_elsewhere'] = array();
ck( 'phase_revoke_counts_every_closing_school: locked is the old number, a delete another request made first counted too', get_option( WPCPM_Institutions_Sync::OPT_REPORT )['stats']['locked'], $locked_counted );
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['institution_on_inactive'] = 'revoke';

// The outside review of the first fixes (ruling 3): a rebuild that answers nothing is not a school rebuilt. The run
// asks for it, as for every school, and counts one fewer.
reset_site( $seed );
WPCPM_Institutions_Sync::start();
run_to_end();
$r3_all                     = (int) get_option( WPCPM_Institutions_Sync::OPT_REPORT )['stats']['rebuilt'];
$r3_school                  = (string) array_key_first( $GLOBALS['calls']['rebuild'] );
$GLOBALS['rebuild_refused'] = array( $r3_school );
$GLOBALS['calls']           = array();
WPCPM_Institutions_Sync::start();
run_to_end();
$GLOBALS['rebuild_refused'] = array();
$r3_report                  = get_option( WPCPM_Institutions_Sync::OPT_REPORT );
ck( 'Ruling 3: a rebuild that answers nothing is asked for and is not counted: the run counts one school fewer as rebuilt',
	array( $r3_all > 1, array_key_exists( $r3_school, $GLOBALS['calls']['rebuild'] ?? array() ), count( $GLOBALS['calls']['rebuild'] ?? array() ), $r3_report['stats']['rebuilt'] ?? null ),
	array( true, true, $r3_all, $r3_all - 1 ) );

echo "\n" . ( $fail ? "$fail FAILURE(S)\n" : "ALL PASS\n" );
exit( $fail ? 1 : 0 );
