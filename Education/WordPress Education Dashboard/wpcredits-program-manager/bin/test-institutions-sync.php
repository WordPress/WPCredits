<?php
/**
 * Does one run of the institutions sync produce the index, rebuild every gate, and close
 * the ones that have left the pipeline, and nothing else?
 *
 * The Airtable client is stood in for by a pager over bin/fixtures/institutions-index-seed.json,
 * so the run reads whatever the seed fixture last read from the base. The other pieces of
 * the module are stood in for at their contracts and record what they were asked, which
 * is what most of the assertions read: the countries map refreshed once and first, the
 * columns requested (and the prose columns not), `rebuild()` called once per record with
 * the Drive link the index must not hold, `detach()` called for the members of an
 * institution at `Not Moving Forward` and of one the base no longer has, and not for the
 * member of a Confirmed one.
 *
 * The failure this pins hardest is the half-written index: a page that errors must leave
 * the previous run's index in place, because a manager screen drawn from half a table would
 * show institutions as gone and the revoke phase would act on it.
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

/* ---- the Airtable client: a pager over the fixture ------------------------- */

/**
 * Returns pages from `$GLOBALS['pages'][ $table ]`, records what it was asked, and fails
 * on the page named in `$GLOBALS['fail_page']` (1-based) with a WP_Error.
 */
class WPCPM_Airtable {
	public function __construct( $settings = null ) {}

	public function fetch_page( $table, array $args = array() ) {
		$GLOBALS['calls']['fetch_page'][] = array( 'table' => $table, 'args' => $args );

		$pages  = isset( $GLOBALS['pages'][ $table ] ) ? $GLOBALS['pages'][ $table ] : array();
		$number = ! empty( $args['offset'] ) ? (int) substr( $args['offset'], 4 ) : 1;

		if ( ! empty( $GLOBALS['fail_page'] ) && (int) $GLOBALS['fail_page'] === $number ) {
			return isset( $GLOBALS['fail_error'] ) ? $GLOBALS['fail_error'] : new WP_Error( 'wpcpm_airtable_http', 'Airtable said 503 on page ' . $number );
		}

		$records = isset( $pages[ $number - 1 ] ) ? $pages[ $number - 1 ] : array();

		return array(
			'records' => $records,
			'offset'  => isset( $pages[ $number ] ) ? 'page' . ( $number + 1 ) : null,
		);
	}

	public function fetch_all( $table, array $args = array() ) {
		$GLOBALS['calls']['fetch_all'][] = array( 'table' => $table, 'args' => $args );
		$records = array();
		$offset  = null;
		do {
			$args['offset'] = $offset;
			$page           = $this->fetch_page( $table, $args );
			if ( is_wp_error( $page ) ) {
				return $page;
			}
			$records = array_merge( $records, $page['records'] );
			$offset  = $page['offset'];
		} while ( $offset );
		return $records;
	}

	/** One record's read, recorded: no path of the sync makes one, and site mode must not. */
	public function get_record( $table, $record_id ) {
		$GLOBALS['calls']['get_record'][] = array( 'table' => $table, 'args' => array( 'id' => $record_id ) );
		return new WP_Error( 'wpcpm_airtable_http', 'Not modeled.' );
	}

	/* Copied from the real client: the sync leans on both. */
	public static function flatten( $value, $glue = ', ' ) {
		if ( is_array( $value ) ) {
			if ( isset( $value['name'] ) && is_scalar( $value['name'] ) ) {
				return (string) $value['name'];
			}
			$parts = array();
			foreach ( $value as $item ) {
				if ( is_scalar( $item ) ) {
					$parts[] = (string) $item;
				} elseif ( is_array( $item ) && isset( $item['name'] ) && is_scalar( $item['name'] ) ) {
					$parts[] = (string) $item['name'];
				}
			}
			return implode( $glue, array_filter( $parts, 'strlen' ) );
		}
		if ( is_scalar( $value ) ) {
			return (string) $value;
		}
		return '';
	}

	public static function link_ids( $value ) {
		if ( ! is_array( $value ) ) {
			return array();
		}
		$ids = array();
		foreach ( $value as $item ) {
			if ( is_string( $item ) && 0 === strpos( $item, 'rec' ) ) {
				$ids[] = $item;
			} elseif ( is_array( $item ) && ! empty( $item['id'] ) ) {
				$ids[] = (string) $item['id'];
			}
		}
		return $ids;
	}
}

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
		public static function refresh( $airtable = null ) {
			$GLOBALS['calls']['countries_refresh'][] = $airtable instanceof WPCPM_Airtable;
			if ( ! empty( $GLOBALS['countries_error'] ) ) {
				return 'no-table' === $GLOBALS['countries_error'] ? new WP_Error( 'wpcpm_countries_no_table', 'No Countries table is set.' ) : new WP_Error( 'wpcpm_countries_http', 'Countries unreadable' );
			}
			update_option( self::OPT_NAME, array( 'v' => 1, 'read' => time(), 'rows' => $GLOBALS['countries'] ), false );
			return true;
		}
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
		/**
		 * The retry, run every three hours, at the two things this file cares about: it is
		 * called, its answer is a count, and a mark it clears ends in a `rebuild()` that writes
		 * the agreement option back. `retry_cleared` is how many cells a run had to finish and
		 * `retry_rebuilds` names the institution whose option the real method would rewrite,
		 * which is what makes the order of this phase provable rather than assumed.
		 *
		 * @return int
		 */
		public static function retry_airtable() {
			$GLOBALS['calls']['retry_airtable'] = ( isset( $GLOBALS['calls']['retry_airtable'] ) ? (int) $GLOBALS['calls']['retry_airtable'] : 0 ) + 1;
			if ( ! empty( $GLOBALS['retry_rebuilds'] ) ) {
				self::rebuild( (string) $GLOBALS['retry_rebuilds'], array( 'status' => 'Accepted', 'document' => '' ) );
			}
			return isset( $GLOBALS['retry_cleared'] ) ? (int) $GLOBALS['retry_cleared'] : 0;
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

/*
 * The four pieces the records phase reaches for when it gives a school new to the index its area's
 * Administrator (1.123.84), at their contracts: the areas as a map the check sets
 * (`$GLOBALS['areas']`, country record ID => user ID), the school's lock by its real name, the record's
 * cache, and the assignment as the institution's record holds it (`$GLOBALS['assigned']`, record ID =>
 * user ID, 0 for Nobody chosen). `assign()` answers as the real one does: false for the same
 * Administrator, true for a change, and an email to the new Administrator unless the caller asked for
 * none, the email naming the school as the index holds it at that moment. Each call notes whether the
 * school's lock was held while it ran.
 */
if ( ! class_exists( 'WPCPM_Institution_Areas' ) ) {
	class WPCPM_Institution_Areas {
		public static function administrator_for( $country_id ) {
			$GLOBALS['calls']['administrator_for'][] = (string) $country_id;
			return isset( $GLOBALS['areas'][ (string) $country_id ] ) ? (int) $GLOBALS['areas'][ (string) $country_id ] : 0;
		}
	}
}

if ( ! class_exists( 'WPCPM_Institution_Request' ) ) {
	class WPCPM_Institution_Request {
		const LOCK_TTL = 300;
		public static function school_lock_name( $institution ) { return 'wpcpm_req_lock_details_' . trim( (string) $institution ); }
	}
}

if ( ! class_exists( 'WPCPM_Institution_Record' ) ) {
	class WPCPM_Institution_Record {
		public static function forget_cached( $record_id ) { $GLOBALS['calls']['record_forgotten'][] = (string) $record_id; }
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

if ( ! class_exists( 'WPCPM_Institution_Assignment' ) ) {
	class WPCPM_Institution_Assignment {
		public static function stored_of( $record_id ) {
			return isset( $GLOBALS['assigned'][ $record_id ] ) ? (int) $GLOBALS['assigned'][ $record_id ] : 0;
		}
		public static function has_choice( $record_id ) {
			return isset( $GLOBALS['assigned'] ) && array_key_exists( $record_id, $GLOBALS['assigned'] );
		}
		public static function label( $user_id ) { return 'Administrator ' . (int) $user_id; }
		public static function assign( $record_id, $user_id, $actor, $notify = true, &$emailed = null ) {
			$emailed = false;
			$GLOBALS['calls']['assign'][] = array(
				'record' => (string) $record_id,
				'user'   => (int) $user_id,
				'actor'  => (int) $actor,
				'notify' => (bool) $notify,
				'locked' => WPCPM_Lock::until( WPCPM_Institution_Request::school_lock_name( $record_id ) ) > time(),
			);
			if ( ! empty( $GLOBALS['assign_refuses'] ) ) {
				return new WP_Error( 'wpcpm_assign_not_kept', 'The assignment could not be kept. Try again.' );
			}
			if ( self::stored_of( $record_id ) === (int) $user_id ) {
				return false;
			}
			$GLOBALS['assigned'][ $record_id ] = (int) $user_id;
			if ( $notify && $user_id > 0 && (int) $user_id !== (int) $actor ) {
				if ( ! empty( $GLOBALS['assign_mail_fails'] ) ) {
					return true;
				}
				$row                                = WPCPM_Institutions_Index::row( $record_id );
				$GLOBALS['calls']['assigned_mail'][] = array( (int) $user_id, is_array( $row ) ? trim( $row['name'] ) : (string) $record_id );
				$emailed                            = true;
			}
			return true;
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
 * The fixture as Airtable would return it: records with `id`, `createdTime` and `fields`
 * holding only the cells that are set, the way the API omits empty ones.
 *
 * @param array $seed     The fixture.
 * @param array $override Per record ID, cells to add or replace.
 * @return array Pages of 100 records.
 */
function airtable_pages( array $seed, array $override = array() ) {
	$records = array();

	foreach ( $seed['institutions'] as $inst ) {
		$fields = array();

		if ( '' !== $inst['name'] ) {
			$fields['Name'] = $inst['name'];
		}
		if ( '' !== $inst['stage'] ) {
			$fields['Current Stage'] = $inst['stage'];
		}
		if ( ! empty( $inst['country'] ) ) {
			$fields['Country'] = $inst['country'];
		}
		foreach ( array( 'City' => 'city', 'Website' => 'website', 'Confirmed on' => 'confirmed_on' ) as $column => $key ) {
			if ( '' !== $inst[ $key ] ) {
				$fields[ $column ] = $inst[ $key ];
			}
		}
		if ( ! empty( $inst['consent'] ) ) {
			$fields['Privacy Policy Compliance'] = true;
		}
		foreach ( array( 'Agreement Status' => 'status', 'Agreement Kind' => 'kind', 'Agreement Accepted On' => 'accepted_on', 'Agreement Signed On' => 'signed_on', 'Agreement Accepted By' => 'accepted_by', 'Agreement Submitted On' => 'submitted_on', 'Agreement Template Version' => 'template_version' ) as $column => $key ) {
			if ( '' !== $inst['agreement'][ $key ] ) {
				$fields[ $column ] = $inst['agreement'][ $key ];
			}
		}
		if ( isset( $override[ $inst['id'] ] ) ) {
			$fields = array_merge( $fields, $override[ $inst['id'] ] );
		}

		$records[] = array(
			'id'          => $inst['id'],
			'createdTime' => $inst['createdTime'],
			'fields'      => $fields,
		);
	}

	return array_chunk( $records, 100 );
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
 * A clean site: settings connected, the fixture loaded into the client, no members.
 *
 * @param array $seed     The fixture.
 * @param array $override Cells to add to particular records.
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
	$GLOBALS['fail_page']       = 0;
	$GLOBALS['countries_error'] = false;
	$GLOBALS['insert_fails']    = 0;
	$GLOBALS['insert_dies']     = 0;
	$GLOBALS['attach_fails']    = false;
	$GLOBALS['retry_cleared']   = 0;
	$GLOBALS['retry_rebuilds']  = '';
	$GLOBALS['areas']           = array();
	$GLOBALS['assigned']        = array();
	$GLOBALS['assign_refuses']  = false;
	$GLOBALS['site_answers']    = array();

	$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = array_merge(
		WPCPM_Settings::defaults(),
		array(
			'api_token' => 'patTESTTOKEN',
			'base_id'   => 'appIzQKfwTn5dyPVp',
		)
	);

	$GLOBALS['countries'] = array();
	foreach ( $seed['countries'] as $c ) {
		$GLOBALS['countries'][ $c['id'] ] = array( 'name' => $c['name'], 'manager' => '', 'email' => '', 'calendly' => '' );
	}

	$GLOBALS['pages'] = array( 'tbl4V0FEbzRP7I2w2' => airtable_pages( $seed, $override ) );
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

reset_site( $seed );

$not_moving = 'recSEED0000000010'; // Institution 5, Not Moving Forward.
$confirmed  = 'recSEED0000000008'; // Institution 4, Confirmed.
$gone       = 'recGONE0000000001'; // Not in the base.
$spam       = 'recSEED0000000118'; // SPAM.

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

ck( 'start() accepts a connected site', WPCPM_Institutions_Sync::start(), true );
ck( 'a tick is queued as the safety net', isset( $GLOBALS['cron'][ WPCPM_Institutions_Sync::CRON_TICK ] ), true );
ck( 'the run begins with the countries', WPCPM_Institutions_Sync::progress()['phase'], 'countries' );

$ticks = run_to_end();

ck( 'the run finished', WPCPM_Institutions_Sync::is_running(), false );
ck( 'in a handful of ticks', array( $ticks > 0 && $ticks < 50 ), array( true ) );

// Countries: once, first, with the run's own client.
ck( 'the countries map was refreshed once', count( $GLOBALS['calls']['countries_refresh'] ), 1 );
ck( 'with the run\'s Airtable client', $GLOBALS['calls']['countries_refresh'][0], true );

// The read: the Institutions table, an explicit column list, no prose.
$reads = array_filter( $GLOBALS['calls']['fetch_page'], static function ( $call ) { return 'tbl4V0FEbzRP7I2w2' === $call['table']; } );
$reads = array_values( $reads );
ck( 'the Institutions table was paged twice', count( $reads ), 2 );
ck( 'each page asked for the seventeen columns and only those',
	$reads[0]['args']['fields'],
	array( 'Name', 'Current Stage', 'Country', 'City', 'Website', 'Contact Person', 'Contact Email', 'Confirmed on', 'Privacy Policy Compliance', 'Agreement Status', 'Agreement Kind', 'Agreement Accepted On', 'Agreement Signed On', 'Agreement Accepted By', 'Agreement Document', 'Agreement Submitted On', 'Agreement Template Version' ) );
ck( 'the second page carried the offset', $reads[1]['args']['offset'], 'page2' );

$prose = array( 'Why are you interested in offering WordPress Credits to your students?', 'Comments', 'Notes', 'Department', 'Anything else you’d like us to know?', 'Feedback', 'Students', 'Mentors', 'Tutors' );
ck( 'no prose or link column was requested', array_values( array_intersect( $reads[0]['args']['fields'], $prose ) ), array() );

// The index.
$rows = WPCPM_Institutions_Index::rows();
ck( 'the index holds every record', count( $rows ), $SEEDED );
ck( 'read at the run\'s start time', array( WPCPM_Institutions_Index::read()['read'] > 0 ), array( true ) );

$counts = array_map( 'count', WPCPM_Institutions_Index::by_stage() );
$want   = $seed['counts']['by_stage'];
ksort( $counts, SORT_STRING );
ksort( $want, SORT_STRING );
ck( 'with the fixture\'s stage counts', $counts, $want );

$built = $rows[ $confirmed ];
ck( 'a row is built from the cells', array( $built['name'], $built['stage'], $built['city'], $built['confirmed_on'], $built['created'], $built['consent'] ), array( 'Institution 4', 'Confirmed', 'City 4', '2025-06-26', '2025-07-17', false ) );
ck( 'the country resolves to a name through the map', array( $built['country'], $built['country_name'] ), array( 'recSEED0000000009', 'Italy' ) );
ck( 'the contact columns are empty because the fixture has none', array( $built['contact_person'], $built['contact_email'] ), array( '', '' ) );

$trailing = 0;
$nameless = 0;
foreach ( $rows as $row ) {
	if ( '' === $row['name'] ) {
		++$nameless;
	} elseif ( rtrim( $row['name'] ) !== $row['name'] ) {
		++$trailing;
	}
}
ck( 'names keep their trailing spaces', $trailing, $seed['counts']['trailing_space_names'] );
ck( 'the nameless records are kept', $nameless, $seed['counts']['nameless'] );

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

// Revoke: the member of a terminal-stage institution, of a SPAM one, and of one the base
// no longer has; not the member of a Confirmed one; not the account with no membership.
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
ck( 'the report counts the run', array( $report['stats']['records_seen'], $report['stats']['rebuilt'], $report['stats']['countries'], $report['stats']['revoked'], $report['stats']['nameless'], $report['stats']['provisioned'] ), array( $SEEDED, $SEEDED, 196, 3, (int) $seed['counts']['nameless'], 0 ) );
// Provisioning is off by default, and off means the phase does not even look: the first run
// of a sync that mails people is a decision for a human, as it is for the welcome email.
ck( 'and with provisioning off nothing was created or even considered', array( isset( $GLOBALS['calls']['wp_insert_user'] ), $report['stats']['provision_skipped'], $report['stats']['conflicts'] ), array( false, 0, 0 ) );
// `locked` counts institutions whose gate was closed: every seeded row outside the active
// stages, plus the one this scenario removes from the base altogether.
ck( 'and locks every institution that has left the active stages', $report['stats']['locked'], $outside + 1 );
// The first thing the last phase does. On a run with nothing owed it writes nothing, counts
// nothing and says nothing, which is every run but the rare one.
ck( 'the run finishes the writes an earlier request could not make', array( $GLOBALS['calls']['retry_airtable'], $report['stats']['agreements'] ), array( 1, 0 ) );
ck( 'a nameless record would be named in the notices', count( $report['notices'] ), (int) $seed['counts']['nameless'] );
ck( 'the last-run time is stamped', array( WPCPM_Institutions_Sync::last_read() > 0 ), array( true ) );
ck( 'the state and lock are gone', array( get_option( WPCPM_Institutions_Sync::OPT_STATE ), get_option( WPCPM_Institutions_Sync::OPT_LOCK ) ), array( false, false ) );
ck( 'the tick event is cleared', isset( $GLOBALS['cron'][ WPCPM_Institutions_Sync::CRON_TICK ] ), false );
ck( 'every option was written with autoload off',
	array( $GLOBALS['autoload'][ WPCPM_Institutions_Sync::OPT_REPORT ], $GLOBALS['autoload'][ WPCPM_Institutions_Sync::OPT_LAST ], $GLOBALS['autoload'][ WPCPM_Institutions_Index::OPT_NAME ] ),
	array( false, false, false ) );

/* ---- a nameless record ---------------------------------------------------- */

echo "\n=== A record with no name ===\n";

// Proven with a record the suite empties rather than one the base happens to hold: the two that
// were nameless on 2 September were deleted by a program manager the same day, and this
// behavior has to keep working the next time somebody adds a blank row.
reset_site( $seed, array( $confirmed => array( 'Name' => '' ) ) );

WPCPM_Institutions_Sync::start();
run_to_end();

$rows = WPCPM_Institutions_Index::rows();
ck( 'a nameless record is kept, under its own ID', array( isset( $rows[ $confirmed ] ), $rows[ $confirmed ]['name'] ), array( true, '' ) );
ck( 'and the index is not one row short', count( $rows ), $SEEDED );
$notices = get_option( WPCPM_Institutions_Sync::OPT_REPORT )['notices'];
ck( 'the run names it so a manager can find it in the grid', array( 1, false !== strpos( implode( "\n", $notices ), $confirmed ) ), array( count( $notices ), true ) );
ck( 'and counts it', get_option( WPCPM_Institutions_Sync::OPT_REPORT )['stats']['nameless'], 1 );

/* ---- provisioning --------------------------------------------------------- */

echo "\n=== Provisioning: one institution, one account ===\n";

/**
 * The cells that make an institution ready for an account: a contact, an address, and an
 * agreement Airtable calls On file with a Drive link behind it.
 *
 * @param string $email  Contact address.
 * @param string $person Contact person.
 * @return array
 */
function ready_cells( $email, $person = 'A Rector' ) {
	return array(
		'Contact Email'      => $email,
		'Contact Person'     => $person,
		'Agreement Status'   => 'On file',
		'Agreement Kind'     => 'Legacy',
		'Agreement Document' => 'https://drive.google.com/drive/folders/seed',
	);
}

$CONFIRMED_ROWS = (int) $seed['counts']['by_stage']['Confirmed'];

reset_site( $seed, array( $confirmed => ready_cells( 'Rector@Example.EDU' ) ) );
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['institution_provision'] = true;

WPCPM_Institutions_Sync::start();
run_to_end();

$rows   = WPCPM_Institutions_Index::rows();
$report = get_option( WPCPM_Institutions_Sync::OPT_REPORT );

ck( 'the contact email is lowercased', $rows[ $confirmed ]['contact_email'], 'rector@example.edu' );
ck( 'the agreement columns reach the index, the link only as a flag', $rows[ $confirmed ]['agreement'], array( 'status' => 'On file', 'kind' => 'Legacy', 'accepted_on' => '', 'signed_on' => '', 'accepted_by' => '', 'submitted_on' => '', 'template_version' => '', 'has_document' => true ) );
ck( 'and the link itself went to rebuild()', $GLOBALS['calls']['rebuild'][ $confirmed ]['document'], 'https://drive.google.com/drive/folders/seed' );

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
// Somebody who registered here for something else, in the case the base does not use.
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

reset_site( $seed, array( $confirmed => array( 'Contact Email' => 'rector@example.edu', 'Contact Person' => 'A Rector' ) ) );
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
// F3 (c): once the site keeps the record, a school is Confirmed by its agreement, not by a stage set in Airtable.
$f3_was = $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['institutions_on_site'] ?? null;
$f3_off = WPCPM_Institutions_Sync::provision_message( WPCPM_Institutions_Sync::BLOCK_NOT_CONFIRMED );
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['institutions_on_site'] = true;
$f3_on = WPCPM_Institutions_Sync::provision_message( WPCPM_Institutions_Sync::BLOCK_NOT_CONFIRMED );
if ( null === $f3_was ) {
	unset( $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['institutions_on_site'] );
} else {
	$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['institutions_on_site'] = $f3_was;
}
ck( 'F3: the not-Confirmed refusal names the agreement in site mode, and Airtable with the setting off', array( $f3_on, $f3_off ), array(
	'Only a Confirmed institution is given an account. It is Confirmed once its Collaboration Agreement is accepted or recorded as on file.',
	'Only a Confirmed institution is given an account. Move it to Confirmed in Airtable first.',
) );
// 1.123.102, Part A, items 17 and 18: in site mode the school's contact email is changed in Your institution's details on its
// Institution Dashboard, and a school the list does not hold is said as one the site does not have; no sync is asked for.
$a17_was = $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['institutions_on_site'] ?? null;
$a17_off = array_map( array( 'WPCPM_Institutions_Sync', 'provision_message' ), array( WPCPM_Institutions_Sync::BLOCK_NOT_INDEXED, WPCPM_Institutions_Sync::BLOCK_NO_EMAIL, WPCPM_Institutions_Sync::BLOCK_CONFLICT ) );
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['institutions_on_site'] = true;
$a17_on = array_map( array( 'WPCPM_Institutions_Sync', 'provision_message' ), array( WPCPM_Institutions_Sync::BLOCK_NOT_INDEXED, WPCPM_Institutions_Sync::BLOCK_NO_EMAIL, WPCPM_Institutions_Sync::BLOCK_CONFLICT ) );
if ( null === $a17_was ) {
	unset( $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['institutions_on_site'] );
} else {
	$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['institutions_on_site'] = $a17_was;
}
ck( 'A17 and A18: in site mode the three refusals name the site\'s institutions and the details card, and with the setting off read as before', array( $a17_on, $a17_off ), array(
	array(
		'That institution is not among the site\'s institutions.',
		'It has no contact email, and WordPress cannot create an account without an address. Add one in Your institution\'s details, on its Institution Dashboard.',
		'The contact email already belongs to an account on this site, which is a conflict and not a match. Under Manage members that account is adopted only when it is a mentor\'s; for any other, correct the contact email in Your institution\'s details, on its Institution Dashboard, or the account\'s address first.',
	),
	array(
		'The pipeline index does not hold that institution. Run the institutions sync, then try again.',
		'Airtable holds no Contact Email for it, and WordPress cannot create an account without an address.',
		'The Contact Email already belongs to an account on this site, which is a conflict and not a match. Under Manage members that account is adopted only when it is a mentor\'s; for any other, correct the Contact Email in Airtable or the account\'s address first.',
	),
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
		$second    => array( 'Contact Email' => 'dean@example.edu', 'Contact Person' => 'A Dean' ),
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

// Airtable's own half of T8, so the next run rebuilds the gate as Revoked rather than as the
// `On file` the fixture holds: neither institution may be given an account by it.
$GLOBALS['pages']['tbl4V0FEbzRP7I2w2'] = airtable_pages(
	$seed,
	array(
		$confirmed => array_merge( ready_cells( 'rector@example.edu' ), array( 'Agreement Status' => 'Revoked' ) ),
		$second    => array( 'Contact Email' => 'dean@example.edu', 'Contact Person' => 'A Dean' ),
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

// Two agreement cells an earlier request could not write, finished by this run.
$GLOBALS['retry_cleared'] = 2;

WPCPM_Institutions_Sync::start();
run_to_end();

ck( 'the membership is kept', array( isset( $GLOBALS['calls']['detach'] ), isset( $GLOBALS['members'][40] ) ), array( false, true ) );
ck( 'but the gate still closes', array_key_exists( WPCPM_Institution_Agreement::option_name( $not_moving ), $GLOBALS['opts'] ), false );
ck( 'and the report says so', array( get_option( WPCPM_Institutions_Sync::OPT_REPORT )['stats']['locked'], get_option( WPCPM_Institutions_Sync::OPT_REPORT )['stats']['revoked'] ), array( $outside, 0 ) );
ck( 'the agreements the base had not been told about are counted and named',
	array(
		get_option( WPCPM_Institutions_Sync::OPT_REPORT )['stats']['agreements'],
		false !== strpos( implode( "\n", get_option( WPCPM_Institutions_Sync::OPT_REPORT )['notices'] ), '2 Collaboration Agreements the base had not been told about were written in this sync run.' ),
	),
	array( 2, true ) );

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

/* ---- the gate has the last word ------------------------------------------- */

echo "\n=== The retry cannot reopen a gate this phase closes ===\n";

// Clearing a mark ends in a `rebuild()`, and the option that writes is the only thing
// `is_settled()` reads. Run after the gate lock-down, that rebuild would hand a settled option
// back to an institution the program had just dropped, and it would stand there until the next
// run came round. So it runs first, and the lock-down has the last word.
reset_site( $seed );
$GLOBALS['retry_cleared']  = 1;
$GLOBALS['retry_rebuilds'] = $not_moving;

WPCPM_Institutions_Sync::start();
run_to_end();

ck( 'an institution outside the active stages whose mark was finished in this run still ends locked',
	array(
		array_key_exists( WPCPM_Institution_Agreement::option_name( $not_moving ), $GLOBALS['opts'] ),
		WPCPM_Institution_Agreement::is_settled( $not_moving ),
		$GLOBALS['calls']['retry_airtable'],
		get_option( WPCPM_Institutions_Sync::OPT_REPORT )['stats']['agreements'],
	),
	array( false, false, 1, 1 ) );

/* ---- an error mid-records ------------------------------------------------- */

echo "\n=== A page fails ===\n";

reset_site( $seed );
$GLOBALS['fail_page'] = 2;
member( 40, $not_moving );

// The previous run's index: one row, an old read time.
WPCPM_Institutions_Index::write( array( 'recLASTRUN0000001' => array( 'record_id' => 'recLASTRUN0000001', 'name' => 'Last run', 'stage' => 'Confirmed' ) ), 1000 );

WPCPM_Institutions_Sync::start();
run_to_end();

ck( 'the run stopped', array( WPCPM_Institutions_Sync::is_running(), WPCPM_Institutions_Sync::progress()['phase'] ), array( true, 'records' ) );
ck( 'with the error recorded', WPCPM_Institutions_Sync::progress()['error'], 'Airtable said 503 on page 2' );
ck( 'the previous index is untouched', array( count( WPCPM_Institutions_Index::rows() ), WPCPM_Institutions_Index::read()['read'] ), array( 1, 1000 ) );
ck( 'no gate was rebuilt', isset( $GLOBALS['calls']['rebuild'] ), false );
ck( 'and nobody was detached', isset( $GLOBALS['calls']['detach'] ), false );
ck( 'the countries were still refreshed, because they come first', count( $GLOBALS['calls']['countries_refresh'] ), 1 );

// Every poll retried the failed page and nothing else: the first page was not read again.
$retries = array_filter( $GLOBALS['calls']['fetch_page'], static function ( $call ) { return 'page2' === $call['args']['offset']; } );
ck( 'every tick retried the failed page', array( count( $retries ) > 1, count( $retries ) + 1 === count( $GLOBALS['calls']['fetch_page'] ) ), array( true, true ) );

// Once the error clears, a tick resumes from the failed page rather than from the top.
$GLOBALS['fail_page']           = 0;
$GLOBALS['calls']['fetch_page'] = array();
run_to_end();
ck( 'the next tick resumed from page two, not page one',
	array_map( static function ( $call ) { return $call['args']['offset']; }, $GLOBALS['calls']['fetch_page'] ),
	array( 'page2' ) );
ck( 'and the run finished', array( WPCPM_Institutions_Sync::is_running(), count( WPCPM_Institutions_Index::rows() ) ), array( false, $SEEDED ) );

// A refusal the base takes back is waited out (LOG-06, 1.123.58), as the students sync waits one out:
// the tick is booked for after the wait, and the run says once that it waited.
reset_site( $seed );
$GLOBALS['fail_page'] = 2;
WPCPM_Institutions_Sync::start();
unset( $GLOBALS['cron'][ WPCPM_Institutions_Sync::CRON_TICK ] );
$refused_at = time();
WPCPM_Institutions_Sync::tick( WPCPM_Institutions_Sync::BUDGET_AJAX );
WPCPM_Institutions_Sync::tick( WPCPM_Institutions_Sync::BUDGET_AJAX );
$waited = get_option( WPCPM_Institutions_Sync::OPT_STATE );
ck( 'a passing refusal books the tick after the wait and says so in the run\'s notices',
	array( isset( $GLOBALS['cron'][ WPCPM_Institutions_Sync::CRON_TICK ] ) && $GLOBALS['cron'][ WPCPM_Institutions_Sync::CRON_TICK ] >= $refused_at + 30 && $GLOBALS['cron'][ WPCPM_Institutions_Sync::CRON_TICK ] <= $refused_at + 31, $waited['notices'], $waited['retried'] ),
	array( true, array( 'A read was refused during this run (Airtable said 503 on page 2). The run waited and carried on from where it stopped.' ), 2 ) );
$GLOBALS['fail_page'] = 0;
run_to_end();
ck( 'and the run that waited finishes with no error left for the screen, the wait in its report', array( WPCPM_Institutions_Sync::is_running(), get_option( WPCPM_Institutions_Sync::OPT_ERROR, '' ), in_array( 'A read was refused during this run (Airtable said 503 on page 2). The run waited and carried on from where it stopped.', get_option( WPCPM_Institutions_Sync::OPT_REPORT )['notices'], true ) ), array( false, '', true ) );

reset_site( $seed );
$GLOBALS['fail_page'] = 2;
WPCPM_Institutions_Sync::start();
unset( $GLOBALS['cron'][ WPCPM_Institutions_Sync::CRON_TICK ] );
$GLOBALS['fail_error'] = new WP_Error( 'wpcpm_airtable_error', 'Airtable request failed (HTTP 403): NOT_AUTHORIZED', array( 'status' => 403 ) );
WPCPM_Institutions_Sync::tick( WPCPM_Institutions_Sync::BUDGET_AJAX );
ck( 'a refusal that will not pass books nothing and says nothing of a wait', array( isset( $GLOBALS['cron'][ WPCPM_Institutions_Sync::CRON_TICK ] ), get_option( WPCPM_Institutions_Sync::OPT_STATE )['notices'] ), array( false, array() ) );
unset( $GLOBALS['fail_error'] );
$GLOBALS['fail_page'] = 0;

reset_site( $seed );
$GLOBALS['countries_error'] = true;
WPCPM_Institutions_Sync::start();
run_to_end();
ck( 'a failed countries read stops the run before the table is touched', array( WPCPM_Institutions_Sync::is_running(), isset( $GLOBALS['calls']['fetch_page'] ), WPCPM_Institutions_Sync::progress()['error'] ), array( true, false, 'Countries unreadable' ) );

// No Countries table set is a setting to put right, not a refusal to wait out (1.123.58).
reset_site( $seed );
$GLOBALS['countries_error'] = 'no-table';
WPCPM_Institutions_Sync::start();
unset( $GLOBALS['cron'][ WPCPM_Institutions_Sync::CRON_TICK ] );
WPCPM_Institutions_Sync::tick( WPCPM_Institutions_Sync::BUDGET_AJAX );
ck( 'a countries read with no Countries table set books no tick and says nothing of a wait',
	array( isset( $GLOBALS['cron'][ WPCPM_Institutions_Sync::CRON_TICK ] ), get_option( WPCPM_Institutions_Sync::OPT_STATE )['notices'], WPCPM_Institutions_Sync::progress()['error'] ),
	array( false, array(), 'No Countries table is set.' ) );
$GLOBALS['countries_error'] = false;

// A read that comes back with records carrying no fields is Airtable's answer to an
// unknown field name, not an empty table.
reset_site( $seed );
$blank = array();
foreach ( $GLOBALS['pages']['tbl4V0FEbzRP7I2w2'] as $page ) {
	$stripped = array();
	foreach ( $page as $record ) {
		$stripped[] = array( 'id' => $record['id'], 'createdTime' => $record['createdTime'], 'fields' => array() );
	}
	$blank[] = $stripped;
}
$GLOBALS['pages']['tbl4V0FEbzRP7I2w2'] = $blank;
WPCPM_Institutions_Index::write( array( 'recLASTRUN0000001' => array( 'record_id' => 'recLASTRUN0000001', 'name' => 'Last run', 'stage' => 'Confirmed' ) ), 1000 );
WPCPM_Institutions_Sync::start();
run_to_end();
ck( 'records with no fields at all do not replace the index', array( count( WPCPM_Institutions_Index::rows() ), WPCPM_Institutions_Sync::is_running() ), array( 1, true ) );
ck( 'and the error names the settings to check', array( false !== strpos( WPCPM_Institutions_Sync::progress()['error'], 'name field' ) ), array( true ) );

/* ---- test institutions are remembered where the index is written -------------- */

echo "\n=== Test institutions are remembered where the index is written ===\n";

$seed_test = 'recSEED0000000001'; // "TEST - Institution 20", Under Review, in the seed.
$renamed   = 'recSEED0000000008'; // Institution 4, Confirmed.

reset_site( $seed );
WPCPM_Institutions_Sync::start();
run_to_end();

ck( 'a full run remembers the seed\'s TEST record, not autoloaded', array( WPCPM_Test_Institutions::remembered(), $GLOBALS['autoload'][ WPCPM_Test_Institutions::OPTION ] ), array( array( $seed_test ), false ) );

// Renamed in Airtable between two runs: the one leaves the list, the other joins it at the write
// that renames it in the index.
$GLOBALS['pages']['tbl4V0FEbzRP7I2w2'] = airtable_pages( $seed, array( $seed_test => array( 'Name' => 'Institution 20' ), $renamed => array( 'Name' => 'TEST - Institution 4' ) ) );
WPCPM_Institutions_Sync::start();
run_to_end();

ck( 'a second run with the names swapped leaves the renamed-away record off the list and puts the renamed one on it', WPCPM_Test_Institutions::remembered(), array( $renamed ) );
ck( 'and the helper reads the same: the first is real, the second a test', array( WPCPM_Test_Institutions::is_test( $seed_test ), WPCPM_Test_Institutions::is_test( $renamed ) ), array( false, true ) );

// The test row removed from Airtable after testing: the run that drops it from the index remembers it.
$kept = array();
foreach ( airtable_pages( $seed, array( $seed_test => array( 'Name' => 'Institution 20' ), $renamed => array( 'Name' => 'TEST - Institution 4' ) ) ) as $page ) {
	foreach ( $page as $record ) {
		if ( $renamed !== $record['id'] ) {
			$kept[] = $record;
		}
	}
}
$GLOBALS['pages']['tbl4V0FEbzRP7I2w2'] = array_chunk( $kept, 100 );
WPCPM_Institutions_Sync::start();
run_to_end();

ck( 'a third run without the record leaves the index without it', WPCPM_Institutions_Index::row( $renamed ), null );
ck( 'the list still holds it', WPCPM_Test_Institutions::remembered(), array( $renamed ) );
ck( 'and it is still a test institution', WPCPM_Test_Institutions::is_test( $renamed ), true );

// A read the no-fields guard refuses changes neither the index nor the list.
$index_before = WPCPM_Institutions_Index::rows();
$list_before  = WPCPM_Test_Institutions::remembered();
$blank        = array();
foreach ( $GLOBALS['pages']['tbl4V0FEbzRP7I2w2'] as $page ) {
	$stripped = array();
	foreach ( $page as $record ) {
		$stripped[] = array( 'id' => $record['id'], 'createdTime' => $record['createdTime'], 'fields' => array() );
	}
	$blank[] = $stripped;
}
$GLOBALS['pages']['tbl4V0FEbzRP7I2w2'] = $blank;
WPCPM_Institutions_Sync::start();
run_to_end();

ck( 'a run the no-fields guard refuses changes neither the index nor the list', array( WPCPM_Institutions_Index::rows() === $index_before, WPCPM_Test_Institutions::remembered() === $list_before, WPCPM_Institutions_Sync::is_running() ), array( true, true, true ) );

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
ck( 'a fresh lock held elsewhere makes a tick do nothing', array( WPCPM_Institutions_Sync::progress()['phase'], isset( $GLOBALS['calls']['countries_refresh'] ) ), array( 'countries', false ) );

$GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_LOCK ] = time() - WPCPM_Institutions_Sync::LOCK_TIMEOUT - 1;
WPCPM_Institutions_Sync::tick( 1 );
ck( 'a stale lock is taken over', array( isset( $GLOBALS['calls']['countries_refresh'] ) ), array( true ) );

reset_site( $seed );
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['api_token'] = '';
$result = WPCPM_Institutions_Sync::start();
ck( 'start() refuses an unconnected site', array( is_wp_error( $result ), WPCPM_Institutions_Sync::is_running() ), array( true, false ) );
ck( 'and records why', array( '' !== get_option( WPCPM_Institutions_Sync::OPT_ERROR ) ), array( true ) );
ck( 'in the words that say what to add', $result->get_error_message(), 'Add an Airtable Personal Access Token and Base ID before syncing.' );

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
ck( 'the label names the phase and the detail counts it', array( $progress['label'], $progress['detail'] ), array( 'Reading the Institutions table…', '100 institutions read · 0 agreement records rebuilt' ) );
ck( 'the percent is the countries\' weight once they are done', $progress['percent'], 15 );

$GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_STATE ]['steps'] = array( 'countries' => 1, 'records' => 3 );
ck( 'and climbs through the records phase by its slices', WPCPM_Institutions_Sync::progress()['percent'], 34 );
ck( 'the phase weights are the design\'s', array_map( static function ( $p ) { return $p['weight']; }, WPCPM_Institutions_Sync::phases() ), array( 'countries' => 15, 'records' => 45, 'provision' => 25, 'revoke' => 15 ) );
// 1.123.102, Part A, item 22: in site mode the countries step reads nothing, so it shows no label and no detail, and the
// records step says it reads the site's institutions; the weights and the steps are the same.
$a22_state = $GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_STATE ];
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['institutions_on_site'] = true;
$a22_records = WPCPM_Institutions_Sync::progress();
$GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_STATE ]['phase'] = 'countries';
$a22_countries = WPCPM_Institutions_Sync::progress();
$a22_phases    = WPCPM_Institutions_Sync::phases();
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['institutions_on_site'] = false;
$a22_off = WPCPM_Institutions_Sync::progress();
$GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_STATE ] = $a22_state;
// Round 6, G2: the countries step reads nothing then and only counts the countries the site keeps, so it is Starting, and
// its detail says what it counts: the progress line has no empty part between its separators.
ck( 'A22: in site mode the records step reads the site\'s institutions, the countries step is Starting and counts the site\'s countries, with the same weights and steps; off, the countries step reads as before', array(
	$a22_records['label'], $a22_countries['label'], $a22_countries['detail'], $a22_countries['step_label'],
	array_map( static function ( $p ) { return $p['weight']; }, $a22_phases ),
	array( $a22_off['label'], $a22_off['detail'] ),
), array(
	'Reading the site\'s institutions…', 'Starting…', 'Counting the countries the site keeps…', 'Step 1 of 4',
	array( 'countries' => 15, 'records' => 45, 'provision' => 25, 'revoke' => 15 ),
	array( 'Reading the Countries table…', 'Reading the country routing map…' ),
) );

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

// Since 1.98.2 every Airtable sync runs on the one three-hour recurrence, staggered by the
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
// this suite carries a two-method stand-in for WPCPM_Mentors_Sync and the real one needs an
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
ck( 'activate() schedules and refreshes the countries', array( isset( $GLOBALS['cron'][ WPCPM_Institutions_Sync::CRON_DAILY ] ), count( $GLOBALS['calls']['countries_refresh'] ) ), array( true, 1 ) );
// A fresh activation goes straight onto the three-hour recurrence: there is no daily event to
// migrate from, and the site must not spend a day on the old cadence waiting for one.
ck( 'and a fresh activation schedules the three-hour event directly', wp_get_schedule( WPCPM_Institutions_Sync::CRON_DAILY ), WPCPM_Students_Sync::EVERY_THREE_HOURS );
ck( 'because it registered the recurrence itself first', array_key_exists( WPCPM_Students_Sync::EVERY_THREE_HOURS, wp_get_schedules() ), true );
WPCPM_Institutions_Sync::schedule();
ck( 'and registered it once, however many times schedule() runs', count( isset( $GLOBALS['filters']['cron_schedules'] ) ? $GLOBALS['filters']['cron_schedules'] : array() ), 1 );
WPCPM_Institutions_Sync::deactivate();
ck( 'deactivate() unschedules', isset( $GLOBALS['cron'][ WPCPM_Institutions_Sync::CRON_DAILY ] ), false );

// **Only the Airtable syncs moved.** The housekeeping runs sweep the site's own tables and the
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

/** A run part of the way through the Institutions table, last moved on `$ago` seconds ago. */
function going_state( $ago ) {
	return array(
		'phase'     => 'records',
		'offset'    => 'page2',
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

reset_site( $seed );
$three                                     = array_slice( airtable_pages( $seed )[0], 0, 3 );
$GLOBALS['pages']['tbl4V0FEbzRP7I2w2']     = array( array( $three[0] ), array( $three[1] ), array( $three[2] ) );
$records_step                              = new ReflectionMethod( 'WPCPM_Institutions_Sync', 'phase_records' );
if ( PHP_VERSION_ID < 80100 ) {
	$records_step->setAccessible( true );
}
$state           = going_state( 0 );
$state['offset'] = null;
institutions_lock( 'acquire_lock' );
$untils = array( WPCPM_Lock::until( WPCPM_Institutions_Sync::OPT_LOCK ) );
for ( $page = 1; $page <= 3; $page++ ) {
	$records_step->invokeArgs( null, array( &$state, new WPCPM_Airtable(), WPCPM_Settings::get() ) );
	$untils[] = WPCPM_Lock::until( WPCPM_Institutions_Sync::OPT_LOCK );
}
institutions_lock( 'release_lock' );
ck( 'a long read refreshes its lock after every page',
	array( $untils[1] > $untils[0], $untils[2] > $untils[1], $untils[3] > $untils[2], count( $GLOBALS['calls']['fetch_page'] ), ! empty( $state['indexed'] ) ),
	array( true, true, true, 3, true ) );

// A restart while a tick rebuilds the agreements, a phase that reads no pages: the restart lets the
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
ck( 'a tick whose lock was taken over in a non-paging phase stops before its next state write',
	array( isset( $GLOBALS['after_write'][ WPCPM_Institutions_Sync::OPT_STATE ] ), get_option( WPCPM_Institutions_Sync::OPT_STATE ) === $restarted_run, WPCPM_Lock::until( WPCPM_Institutions_Sync::OPT_LOCK ) ),
	array( false, true, time() + 900 ) );
unset( $GLOBALS['after_write'], $GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_LOCK ] );

/* ---- a school new to the index is given its area's Administrator (1.123.84) ---- */

echo "\n=== A school added in Airtable is given its area's Administrator ===\n";

/**
 * The seed's pages with records the base has gained since, on the last page.
 *
 * @param array $seed The fixture.
 * @param array $new  Record ID => its cells.
 * @return array
 */
function pages_with( array $seed, array $new ) {
	$pages = airtable_pages( $seed );
	$last  = count( $pages ) - 1;

	foreach ( $new as $id => $fields ) {
		$pages[ $last ][] = array(
			'id'          => $id,
			'createdTime' => '2026-11-11T10:00:00.000Z',
			'fields'      => $fields,
		);
	}

	return $pages;
}

/** A school typed into the Institutions table, in a country. */
function new_school( $name, $country ) {
	return array( 'Name' => $name, 'Current Stage' => 'First Contact Made', 'Country' => array( $country ) );
}

$italy = 'recSEED0000000009';
$other = '';
foreach ( $seed['countries'] as $c ) {
	if ( $italy !== $c['id'] ) {
		$other = $c['id'];
		break;
	}
}
$known      = 'recSEED0000000008'; // Institution 4, in Italy, read by the first run.
$covered    = 'recNEW00000000001';
$uncovered  = 'recNEW00000000002';
$held_by    = 'recNEW00000000003';
$nobody     = 'recNEW00000000004';
$no_country = 'recNEW00000000005';
$table      = 'tbl4V0FEbzRP7I2w2';

reset_site( $seed );
$GLOBALS['areas'] = array( $italy => 11 );
WPCPM_Institutions_Sync::start();
run_to_end();
ck( 'the first read, with no index before it, assigns nobody, though an area covers Italy',
	array( WPCPM_Institutions_Sync::is_running(), isset( $GLOBALS['calls']['assign'] ), isset( $GLOBALS['calls']['assigned_mail'] ), $GLOBALS['assigned'], isset( $GLOBALS['calls']['administrator_for'] ) ),
	array( false, false, false, array(), false ) );

// The second run finds five records the first did not: one in a covered country, one in a country no
// area covers, one an Administrator assigned already, one whose card says Nobody, and one with no country.
$GLOBALS['assigned'][ $held_by ] = 12;
$GLOBALS['assigned'][ $nobody ]  = 0;
$GLOBALS['calls']                = array();
$five                            = array(
	$covered    => new_school( 'New School One ', $italy ),
	$uncovered  => new_school( 'New School Two', $other ),
	$held_by    => new_school( 'New School Three', $italy ),
	$nobody     => new_school( 'New School Four', $italy ),
	$no_country => array( 'Name' => 'New School Five', 'Current Stage' => 'First Contact Made' ),
);
$GLOBALS['pages'][ $table ] = pages_with( $seed, $five );
WPCPM_Institutions_Sync::start();
run_to_end();
$report  = get_option( WPCPM_Institutions_Sync::OPT_REPORT );
$notices = implode( "\n", $report['notices'] );

ck( 'a new row in a covered country is assigned to its area\'s Administrator by the site, with the email asked for, under the school\'s lock',
	isset( $GLOBALS['calls']['assign'] ) ? $GLOBALS['calls']['assign'] : array(),
	array( array( 'record' => $covered, 'user' => 11, 'actor' => 0, 'notify' => true, 'locked' => true ) ) );
ck( 'and its Administrator is emailed once, naming the school as the index holds it once written',
	isset( $GLOBALS['calls']['assigned_mail'] ) ? $GLOBALS['calls']['assigned_mail'] : array(),
	array( array( 11, 'New School One' ) ) );
ck( 'the record is read again under the lock, and the lock is let go',
	array( in_array( $covered, isset( $GLOBALS['calls']['record_forgotten'] ) ? $GLOBALS['calls']['record_forgotten'] : array(), true ), WPCPM_Lock::until( 'wpcpm_req_lock_details_' . $covered ) ),
	array( true, 0 ) );
ck( 'a new row in a country no area covers, and one with no country, stay unassigned',
	array( WPCPM_Institution_Assignment::has_choice( $uncovered ), WPCPM_Institution_Assignment::has_choice( $no_country ) ),
	array( false, false ) );
ck( 'a new row assigned already keeps its Administrator, and one whose card says Nobody keeps Nobody',
	array( $GLOBALS['assigned'][ $held_by ], $GLOBALS['assigned'][ $nobody ] ),
	array( 12, 0 ) );
ck( 'a row the index held before is untouched, though it is in Italy and has nobody',
	array( WPCPM_Institution_Assignment::has_choice( $known ), in_array( $known, array_column( isset( $GLOBALS['calls']['assign'] ) ? $GLOBALS['calls']['assign'] : array(), 'record' ), true ) ),
	array( false, false ) );
ck( 'the areas are asked about the new rows with a country, and no other', count( isset( $GLOBALS['calls']['administrator_for'] ) ? $GLOBALS['calls']['administrator_for'] : array() ), 4 );
ck( 'the index is read from the table, not this request\'s copy, before it is compared', in_array( 'options:' . WPCPM_Institutions_Index::OPT_NAME, isset( $GLOBALS['calls']['cache_delete'] ) ? $GLOBALS['calls']['cache_delete'] : array(), true ), true );
ck( 'the report counts it and names it', array( isset( $report['stats']['assigned'] ) ? $report['stats']['assigned'] : null, false !== strpos( $notices, 'New School One is new in the pipeline and is assigned to Administrator 11, the Administrator of its area, who was emailed.' ) ), array( 1, true ) );

// The same table again: nothing is new.
$GLOBALS['calls'] = array();
WPCPM_Institutions_Sync::start();
run_to_end();
ck( 'a run that finds nothing new assigns nothing and mails nobody', array( isset( $GLOBALS['calls']['assign'] ), isset( $GLOBALS['calls']['assigned_mail'] ), get_option( WPCPM_Institutions_Sync::OPT_REPORT )['stats']['assigned'] ), array( false, false, 0 ) );

// Six at once: five emails, and the sixth assigned without one.
$six = array();
for ( $n = 1; $n <= 6; $n++ ) {
	$six[ sprintf( 'recSIX%011d', $n ) ] = new_school( 'Six School ' . $n, $italy );
}
$GLOBALS['calls']           = array();
$GLOBALS['pages'][ $table ] = pages_with( $seed, array_merge( $five, $six ) );
WPCPM_Institutions_Sync::start();
run_to_end();
$sixth = get_option( WPCPM_Institutions_Sync::OPT_REPORT );
ck( 'six new rows in a covered country: six assigned, five emails, the sixth asked for none',
	array( count( isset( $GLOBALS['calls']['assign'] ) ? $GLOBALS['calls']['assign'] : array() ), count( isset( $GLOBALS['calls']['assigned_mail'] ) ? $GLOBALS['calls']['assigned_mail'] : array() ), array_column( isset( $GLOBALS['calls']['assign'] ) ? $GLOBALS['calls']['assign'] : array(), 'notify' ) ),
	array( 6, 5, array( true, true, true, true, true, false ) ) );
ck( 'all six to the area\'s Administrator', array_map( array( 'WPCPM_Institution_Assignment', 'stored_of' ), array_keys( $six ) ), array( 11, 11, 11, 11, 11, 11 ) );
ck( 'and the report says the sixth was not emailed, and why', array( $sixth['stats']['assigned'], false !== strpos( implode( "\n", $sixth['notices'] ), 'Six School 6 is new in the pipeline and is assigned to Administrator 11, the Administrator of its area. No email was sent: this run had sent 5 already.' ) ), array( 6, true ) );

// A rebuild: the stored index is of another version, so it reads as empty, and nothing is compared.
$GLOBALS['calls']                                             = array();
$GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ]['v'] = 0;
$GLOBALS['pages'][ $table ]                                   = pages_with( $seed, array_merge( $five, $six, array( 'recNEW00000000006' => new_school( 'New School Six', $italy ) ) ) );
WPCPM_Institutions_Sync::start();
run_to_end();
ck( 'an index rebuilt from nothing assigns nothing, though a row is new and its country covered', array( isset( $GLOBALS['calls']['assign'] ), WPCPM_Institution_Assignment::has_choice( 'recNEW00000000006' ), WPCPM_Institutions_Index::has( 'recNEW00000000006' ) ), array( false, false, true ) );

// A school whose record somebody is changing at that moment, and one whose assignment the site refuses.
$busy  = 'recNEW00000000007';
$taken = WPCPM_Lock::take( 'wpcpm_req_lock_details_' . $busy, 300 );
$GLOBALS['calls']           = array();
$GLOBALS['pages'][ $table ] = pages_with( $seed, array_merge( $five, $six, array( 'recNEW00000000006' => new_school( 'New School Six', $italy ), $busy => new_school( 'Busy School', $italy ) ) ) );
WPCPM_Institutions_Sync::start();
run_to_end();
ck( 'a new row whose school lock another request holds is left unassigned, and the report says so',
	array( '' !== $taken, WPCPM_Institution_Assignment::has_choice( $busy ), isset( $GLOBALS['calls']['assign'] ), false !== strpos( implode( "\n", get_option( WPCPM_Institutions_Sync::OPT_REPORT )['notices'] ), 'Busy School is new in the pipeline, but its record was being changed, so it was not given its area\'s Administrator. Assign it on its details card.' ) ),
	array( true, false, false, true ) );
WPCPM_Lock::release( 'wpcpm_req_lock_details_' . $busy, $taken );

$GLOBALS['calls']             = array();
$GLOBALS['assign_mail_fails'] = true;
$GLOBALS['pages'][ $table ]   = pages_with( $seed, array_merge( $five, $six, array( 'recNEW00000000006' => new_school( 'New School Six', $italy ), $busy => new_school( 'Busy School', $italy ), 'recNEW00000000009' => new_school( 'Quiet School', $italy ) ) ) );
WPCPM_Institutions_Sync::start();
run_to_end();
$GLOBALS['assign_mail_fails'] = false;
ck( 'an email the mail host would not take is not called sent',
	array( WPCPM_Institution_Assignment::stored_of( 'recNEW00000000009' ), false !== strpos( implode( "\n", get_option( WPCPM_Institutions_Sync::OPT_REPORT )['notices'] ), 'Quiet School is new in the pipeline and is assigned to Administrator 11, the Administrator of its area. The email to them could not be sent.' ) ),
	array( 11, true ) );
ck( 'and a school whose lock was held when it was new is not new to a later run: the report was its one mention', WPCPM_Institution_Assignment::has_choice( $busy ), false );

$GLOBALS['calls']           = array();
$GLOBALS['assign_refuses']  = true;
$GLOBALS['pages'][ $table ] = pages_with( $seed, array_merge( $five, $six, array( 'recNEW00000000006' => new_school( 'New School Six', $italy ), $busy => new_school( 'Busy School', $italy ), 'recNEW00000000009' => new_school( 'Quiet School', $italy ), 'recNEW00000000008' => new_school( 'Refused School', $italy ) ) ) );
WPCPM_Institutions_Sync::start();
run_to_end();
$GLOBALS['assign_refuses'] = false;
ck( 'a refused assignment stops nothing else, and the report gives the reason',
	array( WPCPM_Institutions_Sync::is_running(), false !== strpos( implode( "\n", get_option( WPCPM_Institutions_Sync::OPT_REPORT )['notices'] ), 'Refused School is new in the pipeline, but it was not assigned: The assignment could not be kept. Try again.' ) ),
	array( false, true ) );

// Everything the base has gained so far, so each run below adds only what it names.
$so_far = array_merge( $five, $six, array( 'recNEW00000000006' => new_school( 'New School Six', $italy ), $busy => new_school( 'Busy School', $italy ), 'recNEW00000000009' => new_school( 'Quiet School', $italy ), 'recNEW00000000008' => new_school( 'Refused School', $italy ) ) );

// A test institution new in a covered country (1.123.84): assigned, never emailed, and the five not touched.
$test_school                = 'recTST00000000001';
$so_far[ $test_school ]     = new_school( 'TEST - New School Seven', $italy );
$GLOBALS['calls']           = array();
$GLOBALS['pages'][ $table ] = pages_with( $seed, $so_far );
WPCPM_Institutions_Sync::start();
run_to_end();
$test_report = get_option( WPCPM_Institutions_Sync::OPT_REPORT );
ck( 'a new test institution in a covered country is assigned without the email, and the run\'s email count stays 0',
	array(
		WPCPM_Institution_Assignment::stored_of( $test_school ),
		array_column( isset( $GLOBALS['calls']['assign'] ) ? $GLOBALS['calls']['assign'] : array(), 'notify' ),
		isset( $GLOBALS['calls']['assigned_mail'] ),
		$test_report['stats']['assign_emails'],
		false !== strpos( implode( "\n", $test_report['notices'] ), 'TEST - New School Seven is new in the pipeline and is assigned to Administrator 11, the Administrator of its area. No email was sent: it is a test institution.' ),
	),
	array( 11, array( false ), false, 0, true ) );

// More than ten new in one read is a switched table or a lost index, not a busy week: nobody is assigned.
$eleven = array();
for ( $n = 1; $n <= 11; $n++ ) {
	$eleven[ sprintf( 'recELV%011d', $n ) ] = new_school( 'Eleven School ' . $n, $italy );
}
$GLOBALS['calls']           = array();
$GLOBALS['pages'][ $table ] = pages_with( $seed, array_merge( $so_far, $eleven ) );
WPCPM_Institutions_Sync::start();
run_to_end();
$eleven_report = get_option( WPCPM_Institutions_Sync::OPT_REPORT );
ck( 'eleven new records in a covered country: none assigned, nobody emailed, and the report says why',
	array(
		isset( $GLOBALS['calls']['assign'] ),
		isset( $GLOBALS['calls']['assigned_mail'] ),
		array_filter( array_map( array( 'WPCPM_Institution_Assignment', 'has_choice' ), array_keys( $eleven ) ) ),
		$eleven_report['stats']['assigned'],
		false !== strpos( implode( "\n", $eleven_report['notices'] ), '11 schools are new in the pipeline in this read, more than 10, so none was given an Administrator. Assign them on their details cards.' ),
	),
	array( false, false, array(), 0, true ) );
$so_far = array_merge( $so_far, $eleven );

// Ten is still a busy week: all ten assigned, five emailed.
$ten = array();
for ( $n = 1; $n <= 10; $n++ ) {
	$ten[ sprintf( 'recTEN%011d', $n ) ] = new_school( 'Ten School ' . $n, $italy );
}
$GLOBALS['calls']           = array();
$GLOBALS['pages'][ $table ] = pages_with( $seed, array_merge( $so_far, $ten ) );
WPCPM_Institutions_Sync::start();
run_to_end();
ck( 'ten new records in a covered country: all ten assigned, five emailed',
	array(
		count( isset( $GLOBALS['calls']['assign'] ) ? $GLOBALS['calls']['assign'] : array() ),
		count( isset( $GLOBALS['calls']['assigned_mail'] ) ? $GLOBALS['calls']['assigned_mail'] : array() ),
		array_map( array( 'WPCPM_Institution_Assignment', 'stored_of' ), array_keys( $ten ) ),
	),
	array( 10, 5, array_fill( 0, 10, 11 ) ) );

/* ---- the record on the site: a run that reads nothing of Institutions or Countries (R2) ---- */

echo "\n=== Site mode: the record on the site, and no read of Institutions or Countries ===\n";

// A site the Airtable mode has filled: the index and the countries map as the last read left them, and
// the agreement options that read wrote.
reset_site( $seed );
WPCPM_Institutions_Sync::start();
run_to_end();

$site_rows = WPCPM_Institutions_Index::rows();
$with_doc  = 'recSEED0000000008'; // Confirmed: its Drive link is in its record on the site.
$opt_doc   = 'recSEED0000000010'; // Not Moving Forward: the link only its agreement option holds.

ck( 'the Airtable-mode run left an index and a countries map to keep', array( count( $site_rows ) > 0, count( WPCPM_Countries::all() ) > 0 ), array( true, true ) );

// What a school is part of (`WPCPM_Institution_Groups`) is on its row and nowhere in the base: a run that builds its
// rows from the base keeps it, and so does the run below that reads the site's own list.
$GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ]['rows'][ $opt_doc ]['part_of'] = $with_doc;
WPCPM_Institutions_Index::forget_cached();
WPCPM_Institutions_Sync::start();
run_to_end();
ck( 'a run that reads the base keeps what a school is part of', WPCPM_Institutions_Index::row( $opt_doc )['part_of'] ?? null, $with_doc );
$site_rows = WPCPM_Institutions_Index::rows();

$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['institutions_on_site'] = true;
$GLOBALS['site_answers'][ $with_doc ] = array( WPCPM_Institution_Agreement::RECORD_DOCUMENT => ' https://drive.google.com/file/d/SITEDOC0001/view ' );
$GLOBALS['opts'][ WPCPM_Institution_Agreement::option_name( $opt_doc ) ]['drive_url'] = 'https://drive.google.com/file/d/OPTDOC0001/view';

member( 50, $not_moving );
member( 51, $confirmed );
member( 52, $gone );

// Were Airtable read, this run would meet a school new to the index in a country with an Administrator,
// and would assign it and mail them. It is not read, so nothing of that happens.
$GLOBALS['areas'] = array();
foreach ( $seed['countries'] as $c ) {
	$GLOBALS['areas'][ $c['id'] ] = 11;
}
$GLOBALS['pages']['tbl4V0FEbzRP7I2w2'][0][] = array( 'id' => 'recNEWSITE0000001', 'createdTime' => '2026-11-19T10:00:00.000Z', 'fields' => array( 'Name' => 'New School', 'Current Stage' => 'Info Sent', 'Country' => array( $seed['countries'][0]['id'] ) ) );

$index_before     = serialize( get_option( WPCPM_Institutions_Index::OPT_NAME ) );
$countries_before = serialize( get_option( WPCPM_Countries::OPT_NAME ) );
$tests_before     = serialize( get_option( WPCPM_Test_Institutions::OPTION ) );
$GLOBALS['calls'] = array();

// And no connection is saved, in the whole of this section: a run that reads nothing from Airtable needs none.
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['api_token'] = '';
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['base_id']   = '';

ck( 'the setting is what on_site() says, and Airtable is not connected', array( WPCPM_Institutions_Index::on_site(), WPCPM_Settings::is_connected() ), array( true, false ) );
ck( 'start() accepts a site-mode run with no token and no base saved', array( WPCPM_Institutions_Sync::start(), WPCPM_Institutions_Sync::is_running(), get_option( WPCPM_Institutions_Sync::OPT_ERROR, '' ) ), array( true, true, '' ) );
run_to_end();
$site_report = get_option( WPCPM_Institutions_Sync::OPT_REPORT );

$site_reads = array();
foreach ( array( 'fetch_page', 'fetch_all', 'get_record' ) as $site_kind ) {
	foreach ( isset( $GLOBALS['calls'][ $site_kind ] ) ? $GLOBALS['calls'][ $site_kind ] : array() as $site_call ) {
		$site_reads[] = $site_kind . ' ' . $site_call['table'];
	}
}
$named_tables = array_values( array_filter( $site_reads, static function ( $read ) {
	$settings = WPCPM_Settings::get();
	return false !== strpos( $read, (string) $settings['institutions_table'] ) || false !== strpos( $read, (string) $settings['countries_table'] );
} ) );
ck( 'Review Focus 2: the whole run makes no fetch_page, fetch_all or get_record of any table, none naming Institutions or Countries, and refreshes no countries map',
	array( $site_reads, $named_tables, isset( $GLOBALS['calls']['countries_refresh'] ) ),
	array( array(), array(), false ) );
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
ck( 'and retry_agreements() runs as today', isset( $GLOBALS['calls']['retry_airtable'] ) ? $GLOBALS['calls']['retry_airtable'] : 0, 1 );
ck( 'no school is given an Administrator and no assignment email goes',
	array( isset( $GLOBALS['calls']['assign'] ), isset( $GLOBALS['calls']['assigned_mail'] ), WPCPM_Institutions_Index::has( 'recNEWSITE0000001' ) ),
	array( false, false, false ) );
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
ck( 'in site mode a school still owed an index change keeps the option its agreement write left, and is not rebuilt',
	array( array_key_exists( $owed_school, $GLOBALS['calls']['rebuild'] ?? array() ), get_option( WPCPM_Institution_Agreement::option_name( $owed_school ) ) === $owed_option ),
	array( false, true ) );
ck( 'and a row an agreement write changed after the records phase read it is rebuilt as it is now',
	$GLOBALS['calls']['rebuild'][ $meanwhile ]['status'] ?? null,
	'Revoked' );
$GLOBALS['owed'] = array();
WPCPM_Institutions_Index::patch( $meanwhile, array( 'agreement' => $meanwhile_block ) );

// The outside review, O1: a row behind its school's option (an agreement decided in the instant the setting was turned
// on, or a change to the row that was lost) never takes the school's access away. The option stays, the school is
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
// one predicate the run uses; read only when the last finished run counted one, and never outside site mode.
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
ck( 'p3_one_school: in site mode the screen draws one warning notice in WordPress\'s markup, one line for the one school, as the sync says it',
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
// The setting off: nothing is read and nothing is drawn.
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['institutions_on_site'] = false;
ck( 'p3_setting_off: with the setting off nothing is read and nothing is drawn', $p3_notice(), array( '', 0, 0 ) );
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['institutions_on_site'] = true;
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
run_to_end();
ck( 'in site mode an index that reads as empty while agreement options stand stops the run with its sentence, before any rebuild or detach, and is not retried',
	array(
		get_option( WPCPM_Institutions_Sync::OPT_ERROR ),
		isset( $GLOBALS['calls']['rebuild'] ),
		isset( $GLOBALS['calls']['detach'] ),
		isset( $GLOBALS['members'][53] ),
		WPCPM_Students_Sync::retry_delay( new WP_Error( 'wpcpm_institutions_empty_index', 'x' ) ),
	),
	array( 'The site\'s list of institutions reads as empty, but agreements or accounts are still held for institutions, so the run stopped and nobody\'s access was changed. The list may have been lost: restore it before the next run.', false, false, true, 0 ) );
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

$GLOBALS['calls'] = array();
WPCPM_Institutions_Sync::activate();
ck( 'activate() in site mode schedules and reads no countries', array( isset( $GLOBALS['cron'][ WPCPM_Institutions_Sync::CRON_DAILY ] ), isset( $GLOBALS['calls']['countries_refresh'] ) ), array( true, false ) );

// Off again, and connected again: the sync reads Airtable again and rewrites the site's list, the new school with it.
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['institutions_on_site'] = false;
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['api_token']            = 'patTESTTOKEN';
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['base_id']              = 'appIzQKfwTn5dyPVp';
// O1 with the setting off: an option whose status is not the one read is rebuilt as today, nothing counted or said.
$GLOBALS['opts'][ WPCPM_Institution_Agreement::option_name( $o1_school ) ]['airtable_status'] = 'Some other status';
$GLOBALS['calls'] = array();
WPCPM_Institutions_Sync::start();
run_to_end();
$o1_off = get_option( WPCPM_Institutions_Sync::OPT_REPORT );
ck( 'o1_off_unchanged: with the setting off a school whose option differs from the read is rebuilt as today, none counted behind, no notice',
	array( array_key_exists( $o1_school, $GLOBALS['calls']['rebuild'] ?? array() ), $o1_off['stats']['behind'] ?? null, $o1_off['stats']['rebuilt'] === count( $GLOBALS['calls']['rebuild'] ?? array() ), array() === preg_grep( '/is behind on the agreement of/', (array) $o1_off['notices'] ) ),
	array( true, 0, true, true ) );
ck( 'with the setting off, the run refreshes the countries and pages the Institutions table again, and the index holds what it read',
	array( count( isset( $GLOBALS['calls']['countries_refresh'] ) ? $GLOBALS['calls']['countries_refresh'] : array() ), count( isset( $GLOBALS['calls']['fetch_page'] ) ? $GLOBALS['calls']['fetch_page'] : array() ) > 0, WPCPM_Institutions_Index::has( 'recNEWSITE0000001' ), WPCPM_Institutions_Index::on_site() ),
	array( 1, true, true, false ) );
ck( 'and pays no index change and asks of no school whether one is owed: the base is the record again',
	array( isset( $GLOBALS['calls']['pay_index_debts'] ), isset( $GLOBALS['calls']['owes_index'] ) ),
	array( false, false ) );
$GLOBALS['calls'] = array();
WPCPM_Institutions_Sync::activate();
ck( 'and activate() reads the countries again', count( isset( $GLOBALS['calls']['countries_refresh'] ) ? $GLOBALS['calls']['countries_refresh'] : array() ), 1 );

/* ---- the gate closed and opened for one school (R2, Task 15) ---------------- */

echo "\n=== close_gate() and open_gate(), for the Partnership card ===\n";

reset_site( $seed );
WPCPM_Institutions_Sync::start();
run_to_end();
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['institutions_on_site'] = true;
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
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['institutions_on_site']    = false;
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
ck( 'with the setting off the revoke phase deletes both schools\' options first and detaches their members after, as before', array( array_slice( $order, 0, 2 ) == array( 'delete ' . WPCPM_Institution_Agreement::option_name( $not_moving ), 'delete ' . WPCPM_Institution_Agreement::option_name( $spam ) ) || array_slice( $order, 0, 2 ) == array( 'delete ' . WPCPM_Institution_Agreement::option_name( $spam ), 'delete ' . WPCPM_Institution_Agreement::option_name( $not_moving ) ), array_slice( $order, 2 ) ), array( true, array( 'detach 80', 'detach 81', 'detach 82' ) ) );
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
ck( 'phase_revoke_counts_every_closing_school: with the setting off, locked is the old number, a delete another request made first counted too', get_option( WPCPM_Institutions_Sync::OPT_REPORT )['stats']['locked'], $locked_counted );
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['institution_on_inactive'] = 'revoke';
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['institutions_on_site']   = false;

/* ---- the whole-branch wave, W1: the switch's three questions ------------- */

echo "\n=== The switch to the site's record asks three questions first (W1) ===\n";

if ( ! function_exists( 'wp_sprintf_l' ) ) {
	function wp_sprintf_l( $pattern, $args ) { $args = array_values( (array) $args ); if ( count( $args ) < 2 ) { return implode( '', $args ); } $last = array_pop( $args ); return implode( ', ', $args ) . ( count( $args ) > 1 ? ', and ' : ' and ' ) . $last; }
}

/**
 * What the switch's guard answers: true, or the code and the sentence of its refusal.
 *
 * @return true|array
 */
function move_answer() {
	$answer = WPCPM_Institutions_Index::may_turn_on();

	return is_wp_error( $answer ) ? array( $answer->get_error_code(), $answer->get_error_message() ) : $answer;
}

/**
 * Set the time the Institutions table was last read into the site's list (the index's own `read`), or take it away.
 *
 * @param int|null $time Unix time, or null for none.
 */
function listed_at( $time ) {
	if ( null === $time ) {
		unset( $GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ]['read'] );
	} else {
		$GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ]['read'] = (int) $time;
	}
	WPCPM_Institutions_Index::forget_cached();
}

$move_running = 'The institutions\' record was not moved: the sync is running. Wait until it finishes, then save again.';
$move_stale   = 'The institutions\' record was not moved: the site has not finished reading the Institutions table in the last 15 minutes. Run the sync on Institutions > Sync and storage, then save again.';

reset_site( $seed );
WPCPM_Institutions_Sync::start();
run_to_end();
$move_rows = WPCPM_Institutions_Index::rows();
$move_ids  = array_keys( $move_rows );

ck( 'switch_guard_clean: after a whole read, the sync idle and every option matching its row, the switch may be made', move_answer(), true );
ck( 'switch_guard_minutes: the read may be at most 15 minutes old, a constant', WPCPM_Institutions_Index::MOVE_READ_MINUTES, 15 );

$GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_STATE ] = going_state( 5 );
ck( 'switch_guard_running: a run in flight refuses it, with its sentence', move_answer(), array( 'wpcpm_move_running', $move_running ) );
$GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_STATE ] = going_state( 900 );
ck( 'and a run that stalled is still in flight', move_answer(), array( 'wpcpm_move_running', $move_running ) );
unset( $GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_STATE ] );

listed_at( time() - 15 * 60 );
$at_limit   = move_answer();
listed_at( time() - 15 * 60 - 1 );
$past_limit = move_answer();
listed_at( null );
$never = move_answer();
listed_at( 0 );
ck( 'switch_guard_stale: a read 15 minutes old passes, one older, none or 0 refuses it, with its sentence',
	array( $at_limit, $past_limit, $never, move_answer() ),
	array( true, array( 'wpcpm_move_stale', $move_stale ), array( 'wpcpm_move_stale', $move_stale ), array( 'wpcpm_move_stale', $move_stale ) ) );
listed_at( time() );

// Question 3: an option whose Airtable status is not its row's, both trimmed.
$move_first = $move_ids[0];
$move_name  = trim( (string) $move_rows[ $move_first ]['name'] );
$move_opt   = WPCPM_Institution_Agreement::option_name( $move_first );
$move_held  = $GLOBALS['opts'][ $move_opt ];

$GLOBALS['opts'][ $move_opt ]['airtable_status'] = ' ' . $move_rows[ $move_first ]['agreement']['status'] . ' ';
$trimmed_same                                    = move_answer();
$GLOBALS['opts'][ $move_opt ]['airtable_status'] = 'Accepted';
$one_behind                                      = move_answer();
unset( $GLOBALS['opts'][ $move_opt ] );
$no_option                                       = move_answer();

ck( 'switch_guard_behind_one: one school whose option is not its row\'s refuses it, naming the school; spaces are no difference, and a school with no option asks nothing',
	array( $trimmed_same, $one_behind, $no_option ),
	array( true, array( 'wpcpm_move_behind', 'The institutions\' record was not moved: the site\'s list is behind on the agreement of ' . $move_name . '. Run the sync on Institutions > Sync and storage, then save again.' ), true ) );

// Seven behind, the second with no name: named by its record ID, the first five in the index's order.
$GLOBALS['opts'][ $move_opt ] = $move_held;
$behind_names                 = array();

foreach ( array_slice( $move_ids, 0, 7 ) as $i => $record ) {
	$GLOBALS['opts'][ WPCPM_Institution_Agreement::option_name( $record ) ]['airtable_status'] = 'Revoked';

	if ( 1 === $i ) {
		WPCPM_Institutions_Index::patch( $record, array( 'name' => '   ' ) );
	}

	$behind_names[] = 1 === $i ? $record : trim( (string) $move_rows[ $record ]['name'] );
}

WPCPM_Institutions_Index::forget_cached();

ck( 'switch_guard_behind_many: more than one names the count and the first five, a nameless school by its record ID',
	move_answer(),
	array( 'wpcpm_move_behind', 'The institutions\' record was not moved: the site\'s list is behind on the agreements of 7 institutions (' . wp_sprintf_l( '%l', array_slice( $behind_names, 0, 5 ) ) . '). Run the sync on Institutions > Sync and storage, then save again.' ) );

// The order: running first, then the read, then the agreements.
listed_at( 0 );
$stale_and_behind                                        = move_answer();
$GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_STATE ] = going_state( 5 );
$all_three                                               = move_answer();
unset( $GLOBALS['opts'][ WPCPM_Institutions_Sync::OPT_STATE ] );
listed_at( time() );

ck( 'switch_guard_order: asked in order, the run before the read before the agreements',
	array( $all_three[0], $stale_and_behind[0], move_answer()[0] ),
	array( 'wpcpm_move_running', 'wpcpm_move_stale', 'wpcpm_move_behind' ) );

// Round 2, point 4: the list question 3 builds is a method of its own, the schools the refusal names.
ck( 'behind_on_agreements_alone: behind_on_agreements() answers the seven schools the refusal names, record ID to name, a nameless one by its record ID, in the index\'s order',
	WPCPM_Institutions_Index::behind_on_agreements(),
	array_combine( array_slice( $move_ids, 0, 7 ), $behind_names ) );

// Round 2, point 3: question 2 reads the time the table was last read into the list, which a run in site mode does
// not move, though it moves the time of the last completed run.
reset_site( $seed );
WPCPM_Institutions_Sync::start();
run_to_end();
listed_at( time() - 3600 );
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['institutions_on_site'] = true;
WPCPM_Institutions_Sync::start();
run_to_end();
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['institutions_on_site'] = false;
$site_run_last = WPCPM_Institutions_Sync::last_read() >= time() - 5;
$site_run      = move_answer();
WPCPM_Institutions_Sync::start();
run_to_end();

ck( 'switch_guard_reads_list_clock: on, a run, off: the run in site mode moved the last run\'s time but not the list\'s, so the switch is refused as stale; a read of Airtable then makes it fresh',
	array( $site_run_last, $site_run, move_answer() ),
	array( true, array( 'wpcpm_move_stale', $move_stale ), true ) );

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
