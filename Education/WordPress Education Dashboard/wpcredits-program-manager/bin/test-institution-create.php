<?php
/**
 * Creating the students of one confirmed batch, and what makes retrying it free.
 *
 * What each block pins, and why it is worth pinning:
 *
 * - **The guard runs before every slice, whoever runs it.** A three hundred row batch takes a
 *   dozen slices over several minutes, most of them under cron with nobody signed in. An
 *   agreement returned, or the confirming member removed, part way through has to stop the
 *   rest, so the account that pressed Confirm is stored on the batch and re-asked every time.
 *   A guard that read `wp_get_current_user()` would answer "nobody" under cron and a revoke
 *   during a long batch would stop precisely nothing.
 * - An actor of 0 is refused rather than passed to the policy: `WPCPM_Roles::resolve_user()`
 *   reads a zero as "no argument" and falls back to the current user, which under a browser
 *   request is whoever is signed in and is never the account that confirmed.
 * - **A lost response creates one record, not two.** The row's state is written before the
 *   request rather than after, so a row that was in flight can be told from one that was never
 *   sent, and every record carries a `Site import key` that names the batch and the row, so
 *   the record that already exists can be found instead of made again.
 * - An address that matches but carries no key is somebody else's student. It is never adopted:
 *   the wrong ID stamped is the wrong person fenced onto this school's roster.
 * - **One row per `create_records()` call.** A batch call returns a re-indexed list of the IDs
 *   Airtable accepted, so one dropped row mis-assigns every ID after it.
 * - A `WP_Error` fails that row with the message word for word and the loop carries on.
 * - The duplicate ladder runs again before creating, `near-name` rows included, and a verdict
 *   that has changed since the preview blocks that row and says so.
 * - No `create_records()` call ever carries an empty or absent `Educational Institutions` cell,
 *   which is how a manager import with no institution would otherwise make a silent orphan per
 *   row that no roster and no fence can see afterwards.
 * - Nothing is written but the ten cells the design spec prints: not `Mentor`, not either
 *   consent box, not `Students Reports`, which the automation creates when a mentor is assigned.
 *
 * Run from the plugin root:  php bin/test-institution-create.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );

$GLOBALS['opts']     = array();
$GLOBALS['posts']    = array();
$GLOBALS['pmeta']    = array();
$GLOBALS['next_id']  = 700;
$GLOBALS['uid']      = 11;
$GLOBALS['allowed']  = true;
$GLOBALS['ground']   = 'member';
$GLOBALS['settled']  = true;
$GLOBALS['calls']    = array();
$GLOBALS['audit']    = array();
$GLOBALS['requests'] = array();
$GLOBALS['inserted'] = array();
$GLOBALS['cron']     = array();
$GLOBALS['created']  = array();
$GLOBALS['all']      = array();
$GLOBALS['base']     = array();
$GLOBALS['roster']   = array();
$GLOBALS['site']     = array();
$GLOBALS['refuse']   = array();
$GLOBALS['lose']     = array();
$GLOBALS['slow']     = 0;
$GLOBALS['fail']     = '';
$GLOBALS['hooks']    = array();

/*
 * A warning, a notice or a deprecation PHP raises while the suite runs, from its first line on, is a failure of the
 * suite, counted at its end: a check can pass on a value PHP had to make up (an array key a fixture left out reads as
 * null) while the warning scrolls by.
 */
$GLOBALS['php_said'] = array();
set_error_handler(
	static function ( $level, $message, $file, $line ) {
		$GLOBALS['php_said'][] = $message . ' (' . basename( (string) $file ) . ':' . $line . ')';
		return false;
	},
	E_WARNING | E_NOTICE | E_DEPRECATED | E_USER_WARNING | E_USER_NOTICE | E_USER_DEPRECATED
);

function __( $t, $d = null ) { return $t; }
function esc_html__( $t, $d = null ) { return $t; }
function _n( $one, $many, $n, $d = null ) { return 1 === (int) $n ? $one : $many; }
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); }
function esc_attr( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); }
function sanitize_text_field( $s ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $s ) ) ); }
function sanitize_textarea_field( $s ) { return (string) $s; }
function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); }
function sanitize_key( $k ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ); }
function sanitize_email( $e ) { return filter_var( trim( (string) $e ), FILTER_SANITIZE_EMAIL ); }
function is_email( $e ) { return (bool) filter_var( (string) $e, FILTER_VALIDATE_EMAIL ); }
function absint( $v ) { return abs( (int) $v ); }
function number_format_i18n( $n ) { return (string) $n; }
function wp_json_encode( $v ) { return json_encode( $v ); }
function wp_date( $f, $t = null, $z = null ) { return gmdate( $f, null === $t ? time() : (int) $t ); }
function add_action( $hook = '', $callback = null ) { $GLOBALS['hooks'][] = array( $hook, $callback ); }
function do_action() {}
function trailingslashit( $s ) { return rtrim( (string) $s, '/' ) . '/'; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( (string) $u ); }

/*
 * The options. With `$GLOBALS['request_copies']` on, the request keeps a copy of each option it read, as WordPress
 * keeps one: an option once read, present or absent, is answered from the copy until this request writes it, so a
 * freeze another request writes straight into the table (`$GLOBALS['opts']`) is not seen by `get_option()`.
 */
function get_option( $k, $d = false ) {
	if ( ! empty( $GLOBALS['request_copies'] ) ) {
		if ( ! isset( $GLOBALS['copies'] ) || ! array_key_exists( $k, $GLOBALS['copies'] ) ) {
			$GLOBALS['copies'][ $k ] = array_key_exists( $k, $GLOBALS['opts'] ) ? array( $GLOBALS['opts'][ $k ] ) : array();
		}
		return $GLOBALS['copies'][ $k ] ? $GLOBALS['copies'][ $k ][0] : $d;
	}
	return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d;
}
function update_option( $k, $v, $a = null ) { if ( isset( $GLOBALS['on_option'] ) && is_callable( $GLOBALS['on_option'] ) ) { call_user_func( $GLOBALS['on_option'], $k ); } unset( $GLOBALS['copies'][ $k ] ); $GLOBALS['opts'][ $k ] = $v; return true; }
function add_option( $k, $v, $x = '', $a = null ) { if ( isset( $GLOBALS['on_lock'] ) && is_callable( $GLOBALS['on_lock'] ) && 0 === strpos( (string) $k, 'wpcpm_import_lock_' ) ) { $hook = $GLOBALS['on_lock']; $GLOBALS['on_lock'] = null; call_user_func( $hook, $k ); } if ( array_key_exists( $k, $GLOBALS['opts'] ) ) { return false; } unset( $GLOBALS['copies'][ $k ] ); $GLOBALS['opts'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['copies'][ $k ], $GLOBALS['opts'][ $k ] ); if ( isset( $GLOBALS['on_release'] ) && is_callable( $GLOBALS['on_release'] ) && 0 === strpos( (string) $k, 'wpcpm_import_lock_' ) ) { $hook = $GLOBALS['on_release']; $GLOBALS['on_release'] = null; call_user_func( $hook, $k ); } return true; }
if ( ! function_exists( 'maybe_unserialize' ) ) {
	function maybe_unserialize( $v ) { return is_string( $v ) && 1 === preg_match( '/^(a|O|s|i|b|d|N)[:;]/', $v ) ? unserialize( $v ) : $v; }
}

function wp_insert_post( $args, $e = false ) {
	$id                      = ++$GLOBALS['next_id'];
	$GLOBALS['posts'][ $id ] = (object) array_merge( array( 'ID' => $id, 'post_type' => '', 'post_author' => 0, 'post_status' => '' ), $args );
	return $id;
}
function wp_delete_post( $id, $f = false ) { $g = isset( $GLOBALS['posts'][ (int) $id ] ); unset( $GLOBALS['posts'][ (int) $id ], $GLOBALS['pmeta'][ (int) $id ] ); return $g; }
function get_post( $id ) { return isset( $GLOBALS['posts'][ (int) $id ] ) ? $GLOBALS['posts'][ (int) $id ] : null; }
// As core's: what is written is unslashed first, at any depth, so words reach it as slashed copies.
function update_post_meta( $id, $k, $v ) { unset( $GLOBALS['meta_copy'][ (int) $id ] ); $GLOBALS['pmeta'][ (int) $id ][ $k ] = stripslashes_deep( $v ); return true; }
function delete_post_meta( $id, $k ) { unset( $GLOBALS['meta_copy'][ (int) $id ] ); unset( $GLOBALS['pmeta'][ (int) $id ][ $k ] ); return true; }
// A request's own copy of a post's meta, when a scenario plants one, answers before the table, until the request drops it.
function get_post_meta( $id, $k, $s = false ) {
	if ( isset( $GLOBALS['meta_copy'][ (int) $id ] ) && array_key_exists( $k, $GLOBALS['meta_copy'][ (int) $id ] ) ) {
		return $GLOBALS['meta_copy'][ (int) $id ][ $k ];
	}

	return isset( $GLOBALS['pmeta'][ (int) $id ][ $k ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $k ] : '';
}
if ( ! function_exists( 'wp_cache_delete' ) ) {
	function wp_cache_delete( $key, $group = '' ) {
		if ( 'post_meta' === $group ) {
			unset( $GLOBALS['meta_copy'][ (int) $key ] );
		}

		return true;
	}
}
function wp_slash( $v ) { if ( is_array( $v ) ) { return array_map( 'wp_slash', $v ); } return is_string( $v ) ? addslashes( $v ) : $v; }
function stripslashes_deep( $v ) { return is_array( $v ) ? array_map( 'stripslashes_deep', $v ) : ( is_string( $v ) ? stripslashes( $v ) : $v ); }
function get_posts( $args ) {
	// The record's enrollments are rows of their stand-in, found as the database would find them.
	if ( 'wpcpm_enrollment' === $args['post_type'] ) {
		return WPCPM_Enrollments::query( $args );
	}
	$out = array();
	foreach ( $GLOBALS['posts'] as $id => $post ) {
		if ( $post->post_type !== $args['post_type'] ) { continue; }
		$ok = true;
		foreach ( isset( $args['meta_query'] ) ? $args['meta_query'] : array() as $c ) {
			if ( get_post_meta( $id, $c['key'], true ) !== $c['value'] ) { $ok = false; break; }
		}
		if ( $ok ) { $out[] = $id; }
	}
	return $out;
}
function register_post_type( $t, $a ) { return true; }
function get_user_by( $by, $v ) { return isset( $GLOBALS['site'][ strtolower( (string) $v ) ] ) ? (object) array( 'ID' => 3 ) : false; }
function get_current_user_id() { return (int) $GLOBALS['uid']; }
function wp_get_current_user() { return (object) array( 'ID' => (int) $GLOBALS['uid'] ); }

function wp_next_scheduled( $hook, $args = array() ) {
	$key = $hook . ':' . json_encode( $args );
	return isset( $GLOBALS['cron'][ $key ] ) ? $GLOBALS['cron'][ $key ] : false;
}
function wp_schedule_single_event( $when, $hook, $args = array() ) {
	$GLOBALS['cron'][ $hook . ':' . json_encode( $args ) ] = (int) $when;
	return true;
}

/**
 * The code and the data matter here, not only the message.
 *
 * `blame()` reads both to decide whether a refusal belongs to the row or to the base, so a
 * stub that carried only the message could not tell the two apart and the tests below would
 * all be about the same branch.
 */
class WP_Error {
	public $code;
	public $message;
	public $data;
	public function __construct( $c = '', $m = '', $d = null ) { $this->code = $c; $this->message = $m; $this->data = $d; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}
function is_wp_error( $t ) { return $t instanceof WP_Error; }

/** A killed request: the create reached Airtable and its answer never got back. */
class Lost extends Exception {}

// Declares add_filter() and apply_filters(), which run what is hooked: the program map is made of filters.
require_once __DIR__ . '/stubs/compiled-seeds.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-program.php';

/**
 * The institutions module, stood in for its one question here: which programs may be offered.
 *
 * The four built-in statuses are always offered; a Track Builder track joins them only once
 * somebody ticks its reports automation item (the design's decision 10).
 */
class WPCPM_Institutions {
	public static $gated = array();

	public static function offered_programs() {
		$out = array();

		foreach ( WPCPM_Program::labels() as $status => $label ) {
			if ( ! in_array( (string) $status, self::$gated, true ) ) {
				$out[ (string) $status ] = (string) $label;
			}
		}

		return $out;
	}
}

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ceiling.php';

class WPCPM_Mentors_Sync {
	public static function is_record_id( $id ) { return (bool) preg_match( '/^rec[A-Za-z0-9]{14}$/', (string) $id ); }
	public static function wporg_username( $raw ) {
		$v = strtolower( trim( ltrim( trim( (string) $raw ), '@' ) ) );
		$v = preg_replace( '#^https?://#', '', $v );
		$v = trim( (string) preg_replace( '#^profiles\.wordpress\.org/#', '', $v ), '/' );
		return preg_match( '/^[a-z0-9][a-z0-9._\-]{0,59}$/', $v ) ? $v : '';
	}
	public static function typed_username( $raw ) { return self::wporg_username( $raw ); }
	public static function fields() {
		return array(
			'student_record_name' => 'Full Name',
			'student_email'       => 'Email',
			'student_status'      => 'Status',
			'student_institution' => 'Educational Institutions',
			'student_start'       => 'Start Date',
			'student_end'         => 'End Date',
			'student_profile'     => 'WP Profile',
			'student_import_key'  => 'Site import key',
			'report_name'         => 'Name',
			'report_email'        => 'Email',
			'report_status'       => 'Status',
			'report_instituton'   => 'Educational institution',
			'report_profile'      => 'WordPress Profile',
		);
	}
}

/**
 * A base that answers the formulas this module builds, and can lose an answer on demand.
 *
 * The point of filtering with the formula rather than returning a canned list is the import
 * key search: a stub that answered every query with the same row would pass just as happily
 * with the key left out of the formula, which is the one bug this suite exists to catch.
 */
class WPCPM_Airtable {
	public function __construct( $s = null ) { $GLOBALS['clients'][] = 'airtable'; }

	public function formula_in( $field, array $values, $lower = false ) {
		$values = array_values( array_filter( array_map( 'strval', $values ), 'strlen' ) );
		return empty( $values ) ? '' : 'in:' . $field . ':' . implode( ',', array_map( 'strtolower', $values ) );
	}

	public function formula_contains( $field, array $needles, $lower = true ) {
		$needles = array_values( array_filter( array_map( 'strval', $needles ), 'strlen' ) );
		return empty( $needles ) ? '' : 'has:' . $field . ':' . implode( ',', array_map( 'strtolower', $needles ) );
	}

	public function fetch_all( $table, array $args = array() ) {
		$formula              = isset( $args['formula'] ) ? (string) $args['formula'] : '';
		$GLOBALS['queries'][] = $formula;

		if ( '' !== $GLOBALS['fail'] && $GLOBALS['fail'] === $table ) {
			return new WP_Error( 'airtable', 'the base said no' );
		}

		if ( '' === $formula ) {
			return array();
		}

		// `{Column} = 'value'`, which is the shape the import key search builds by hand.
		if ( preg_match( "/^\{(.+)\} = '(.*)'$/", $formula, $m ) ) {
			$out = array();
			foreach ( $GLOBALS['base'] as $row ) {
				if ( isset( $row['fields'][ $m[1] ] ) && (string) $row['fields'][ $m[1] ] === $m[2] ) {
					$out[] = $row;
				}
			}
			return $out;
		}

		list( $kind, $field, $list ) = explode( ':', $formula, 3 );
		$wanted                      = explode( ',', $list );
		$out                         = array();

		foreach ( $GLOBALS['base'] as $row ) {
			$cell = isset( $row['fields'][ $field ] ) ? $row['fields'][ $field ] : '';
			$cell = is_array( $cell ) ? implode( ', ', $cell ) : (string) $cell;

			foreach ( $wanted as $needle ) {
				$hit = 'in' === $kind ? strtolower( $cell ) === $needle : false !== strpos( strtolower( $cell ), $needle );

				if ( $hit ) {
					$out[] = $row;
					break;
				}
			}
		}

		return $out;
	}

	public function create_records( $table, array $records ) {
		// Recorded whole and never trimmed: the map assertions read these back, and the last
		// block of the suite walks every call this run made looking for an orphan.
		$GLOBALS['calls'][] = array( 'create', count( $records ) );

		if ( $GLOBALS['slow'] > 0 ) {
			usleep( (int) $GLOBALS['slow'] );
		}

		$ids = array();

		foreach ( $records as $record ) {
			$fields               = $record['fields'];
			$GLOBALS['created'][] = $fields;
			// Never reset between scenarios: the last block of the suite walks every call the
			// whole run made looking for a record that would have been an orphan.
			$GLOBALS['all'][]     = $fields;
			$email                = isset( $fields['Email'] ) ? (string) $fields['Email'] : '';

			// The shape the real client answers with when Airtable took the request and refused
			// this one record: the code the client always uses, and the status in the data. The
			// status is what tells this row's own fault from a credential or a rate limit, so a
			// fixture without it would be testing the wrong branch of `blame()`.
			if ( in_array( $email, $GLOBALS['refuse'], true ) ) {
				return new WP_Error( 'wpcpm_airtable_error', 'INVALID_MULTIPLE_CHOICE_OPTIONS: Your field of study', array( 'status' => 422 ) );
			}

			// A refusal that is about the base rather than this record: the client hands the
			// same object back for every call that follows, so the slice has to stop.
			if ( ! empty( $GLOBALS['base_refusal'] ) ) {
				// Four shapes of "the whole import, not this row": a backoff the client honors
				// before sending, the base being unwell, a table that is not there (a wrong
				// students-table setting), and a request the client built too large.
				switch ( $GLOBALS['base_refusal'] ) {
					case 'unsent':
						return new WP_Error( 'wpcpm_airtable_rate_limited', 'Airtable asked us to wait 30 seconds before sending more requests.' );
					case 'not-found':
						return new WP_Error( 'wpcpm_airtable_error', 'Airtable request failed (HTTP 404): NOT_FOUND: Could not find table tblNOPE in application appX', array( 'status' => 404 ) );
					case 'too-large':
						return new WP_Error( 'wpcpm_airtable_error', 'Airtable request failed (HTTP 413): REQUEST_TOO_LARGE', array( 'status' => 413 ) );
					case 'after-created':
						// The real client's answer when a request after the first fails (1.123.58): the
						// error, carrying the IDs the earlier requests created, which are in the base.
						$made              = sprintf( 'rec%014d', count( $GLOBALS['base'] ) + 1 );
						$GLOBALS['base'][] = array(
							'id'     => $made,
							'fields' => $fields,
						);

						return new WP_Error( 'wpcpm_airtable_error', 'Airtable request failed (HTTP 503): the service is unavailable', array( 'status' => 503, 'created' => array( $made ) ) );
					default:
						return new WP_Error( 'wpcpm_airtable_error', 'Airtable request failed (HTTP 503): the service is unavailable', array( 'status' => 503 ) );
				}
			}

			if ( ! empty( $GLOBALS['on_create'] ) && is_callable( $GLOBALS['on_create'] ) ) {
				call_user_func( $GLOBALS['on_create'], count( $GLOBALS['base'] ) );
			}

			$id            = sprintf( 'rec%014d', count( $GLOBALS['base'] ) + 1 );
			$GLOBALS['base'][] = array(
				'id'     => $id,
				'fields' => $fields,
			);
			$ids[]         = $id;

			if ( in_array( $email, $GLOBALS['lose'], true ) ) {
				// Written in the base, and the caller never hears about it.
				throw new Lost( $email );
			}
		}

		return $ids;
	}

	public static function flatten( $v, $g = ', ' ) { return is_array( $v ) ? implode( $g, array_map( 'strval', $v ) ) : (string) $v; }
	public static function link_ids( $v ) { return array_values( array_filter( (array) $v, 'strlen' ) ); }
}

class WPCPM_Roster_Index {
	public static function rows( $r ) { return isset( $GLOBALS['roster'][ $r ] ) ? $GLOBALS['roster'][ $r ] : array(); }
	public static function insert( $r, array $row ) { $GLOBALS['inserted'][] = array( $r, $row ); }
}
class WPCPM_Settings {
	public static function get() { return array( 'students_table' => 'tblStudents', 'reports_table' => 'tblReports' ); }
	public static function get_value( $k ) { return false; }
}
class WPCPM_Institution_Student_Form {
	public static function choices( $n ) { return 'field_of_study' === $n ? array( 'Technology & Engineering' ) : array(); }
}
class WPCPM_Institution_Agreement {
	public static function is_settled( $r ) { $GLOBALS['calls'][] = array( 'settled', $r ); return (bool) $GLOBALS['settled']; }
}
class WPCPM_Institution_Audit {
	const GROUND_MANAGER = 'manager';
	const GROUND_MEMBER  = 'member';
	const GROUND_SYSTEM  = 'system';
	const EVIDENCE_CACHE = 'cache';
	const EVIDENCE_LIVE  = 'live';
	public static function grounds() { return array( 'manager', 'member', 'system' ); }
	public static function record( array $entry ) { $GLOBALS['audit'][] = $entry; return 1; }
}
class WPCPM_Institution_Request {
	const KIND_ADD  = 'add';
	const KIND_HELD = 'held';
	// The list's number an add request is raised with (close an import at once, 18 Dec 2026) is kept apart, so the
	// checks of the other five arguments read as they did.
	public static function raise( $k, $i, $s, $a, $g = '', $b = 0 ) { $GLOBALS['requests'][] = array( $k, $i, $s, $a, $g ); $GLOBALS['request_lists'][] = func_num_args() > 5 ? $b : 'no list'; return 1; }
	/**
	 * Every request about a list asked for, with its arguments (`held_asked`), and the store's rule kept as the real class
	 * keeps it: never two open for one list, and a new one only when the list's own held and failed rows now are more
	 * than any closed request of it kept. The requests are kept by batch (`held_raised`, each its state and what it kept
	 * at its close). The real class's refusals and what it writes are bin/test-institution-request.php's.
	 */
	public static function raise_held( $i, $b, $c, $a, $g = '' ) {
		$GLOBALS['held_asked'][] = array( $i, $b, $c, $a, $g );
		// Whether the school's import lock was held when it was asked.
		$GLOBALS['held_locked'][] = array_key_exists( 'wpcpm_import_lock_' . $i, $GLOBALS['opts'] );
		$asked = isset( $GLOBALS['held_raised'][ (int) $b ] ) ? $GLOBALS['held_raised'][ (int) $b ] : array();
		$seen  = 0;
		foreach ( $asked as $one ) {
			if ( 'open' === $one['state'] ) {
				return new WP_Error( 'wpcpm_request_open', 'There is already a request about this list.' );
			}
			$seen = max( $seen, $one['seen'] );
		}
		if ( array() !== $asked && self::tally_now( $b ) <= $seen ) {
			return new WP_Error( 'wpcpm_request_open', 'There is already a request about this list.' );
		}
		$GLOBALS['held_raised'][ (int) $b ][] = array( 'asked' => array( $i, $c, $a, $g ), 'state' => 'open', 'seen' => 0 );
		return 1;
	}
	public static function held_for_batch( $b, $open_only = false ) {
		foreach ( isset( $GLOBALS['held_raised'][ (int) $b ] ) ? $GLOBALS['held_raised'][ (int) $b ] : array() as $one ) {
			if ( ! $open_only || 'open' === $one['state'] ) {
				return 1;
			}
		}
		return 0;
	}
	/** An Administrator closes the list's open request, which keeps the list's tally now, as `settle()` keeps it. */
	public static function close_held( $b ) {
		foreach ( $GLOBALS['held_raised'][ (int) $b ] as $n => $one ) {
			if ( 'open' === $one['state'] ) {
				$GLOBALS['held_raised'][ (int) $b ][ $n ] = array_merge( $one, array( 'state' => 'done', 'seen' => self::tally_now( $b ) ) );
			}
		}
	}
	/** The list's held and failed rows now. */
	private static function tally_now( $b ) {
		$tally = WPCPM_Institution_Create::tally( WPCPM_Institution_Import::batch( (int) $b )['rows'] );
		return $tally['held'] + $tally['failed'];
	}
}
class WPCPM_Institution_Policy {
	const ACT_ADD_STUDENT = 'add_student';
	public static function subject_institution( $id ) { return array( 'institution' => $id ); }
	public static function decide( $action, $subject, $user = null ) {
		// The user this was asked about is recorded, because "which account was the policy
		// asked about" is the whole of the revoke assertion.
		$GLOBALS['calls'][] = array( 'decide', isset( $subject['institution'] ) ? $subject['institution'] : '', $user );
		return array(
			'allowed'     => (bool) $GLOBALS['allowed'],
			'ground'      => (string) $GLOBALS['ground'],
			'institution' => isset( $subject['institution'] ) ? $subject['institution'] : '',
		);
	}
}

/*
 * The site's own record, for the slices run once the site keeps it. The suite loads none of the record's classes, so
 * each is stood in whole while `class_exists()` says it is not loaded: the mode, read from `WPCPM_People::$site`; the
 * enrollments as rows in memory, with an `insert()` that records its arguments and keeps the store's own rules (a key
 * once held is never taken again, and an address with no account holds one current enrollment); the keys, with a
 * mint that can be made to throw; the views' `batch()`, counted; the mentor records and the registrations the check
 * reads. The freeze is the real class, kept in its option as the site keeps it.
 */
if ( ! class_exists( 'WPCPM_People' ) ) {
	class WPCPM_People {
		const SOURCE_RECORD = 'record';
		public static $site = false;
		public static function on_site(): bool { return self::$site; }
		public static function roster_rows( $institution, $source = '' ): array {
			$rows = array();
			foreach ( WPCPM_Enrollments::$records as $record ) {
				// What the real `roster_row()` leaves out: one shown to no school (Spam, and Duplicated, archived),
				// and a removed one.
				if ( $record['institution'] !== $institution || in_array( $record['state'], array( 'spam', 'archived' ), true ) || ! empty( $record['removed'] ) ) {
					continue;
				}
				$rows[ $record['key'] ] = array(
					'record_id'   => $record['key'],
					'name'        => $record['name'],
					'email'       => $record['email'],
					'email_key'   => strtolower( $record['email'] ),
					'status'      => '',
					'institution' => $record['institution'],
					'start'       => $record['start'],
				);
			}
			return $rows;
		}
	}
}
if ( ! class_exists( 'WPCPM_People_Keys' ) ) {
	class WPCPM_People_Keys {
		public static $throw  = false;
		public static $minted = 0;
		public static function is_enrollment_key( $value ): bool { return is_string( $value ) && 1 === preg_match( '/^(rec|enr)[A-Za-z0-9]{14}\z/', $value ); }
		public static function is_site_key( $value ): bool { return is_string( $value ) && 1 === preg_match( '/^(enr|mnt)[A-Za-z0-9]{14}\z/', $value ); }
		public static function mint_enrollment(): string {
			if ( self::$throw ) {
				throw new Exception( 'no randomness' );
			}
			return sprintf( 'enrMINT%010d', ++self::$minted );
		}
	}
}
if ( ! class_exists( 'WPCPM_Enrollments' ) ) {
	class WPCPM_Enrollments {
		const POST_TYPE     = 'wpcpm_enrollment';
		const META_EMAIL    = '_wpcpm_enr_email';
		const META_USERNAME = '_wpcpm_enr_username';
		const READ_STATUSES = array( 'private' );
		public static $records = array();
		/** Every insert asked for: its fields, actor, ground and source, and the batch's rows as they stood when it was asked. */
		public static $inserts = array();
		/** An answer to give in place of making the enrollment, by address: a code of the store's refusals. */
		public static $refuse = array();
		/** Called before the insert is answered, to kill the request or change the world in that moment. */
		public static $during = null;
		/** Called once the enrollment is made, before it is answered: a request killed in that moment. */
		public static $after = null;
		public static $next = 5000;
		public static function get( $post_id ) { return isset( self::$records[ (int) $post_id ] ) ? self::$records[ (int) $post_id ] : null; }
		public static function find_by_key( $key, $with_removed = false ): int {
			foreach ( self::$records as $id => $record ) {
				if ( $record['key'] === $key && ( $with_removed || empty( $record['removed'] ) ) ) {
					return (int) $id;
				}
			}
			return 0;
		}
		public static function insert( array $fields, $actor = 0, $ground = 'system', $source = '' ) {
			$batch_rows      = array();
			foreach ( $GLOBALS['pmeta'] as $post_id => $meta ) {
				if ( isset( $meta[ WPCPM_Institution_Import::META_ROWS ] ) ) {
					$batch_rows[ $post_id ] = $meta[ WPCPM_Institution_Import::META_ROWS ];
				}
			}
			self::$inserts[] = array(
				'fields' => $fields,
				'actor'  => $actor,
				'ground' => $ground,
				'source' => $source,
				'rows'   => $batch_rows,
			);
			if ( is_callable( self::$during ) ) {
				call_user_func( self::$during, $fields );
			}
			$email = isset( $fields['email'] ) ? (string) $fields['email'] : '';
			if ( isset( self::$refuse[ $email ] ) ) {
				return new WP_Error( self::$refuse[ $email ], 'The store said no: ' . $email );
			}
			if ( 0 !== self::find_by_key( $fields['key'], true ) ) {
				return new WP_Error( 'wpcpm_enr_exists', 'That key is already in use.' );
			}
			foreach ( self::$records as $record ) {
				if ( empty( $record['removed'] ) && 0 === (int) $record['user_id'] && $record['email'] === $email && in_array( $record['state'], array( 'registered', 'enrolled', 'pending' ), true ) ) {
					return new WP_Error( 'wpcpm_enr_current', 'This student already has a current enrollment.' );
				}
			}
			$id                   = ++self::$next;
			self::$records[ $id ] = array_merge(
				array( 'username' => '', 'start' => '', 'end' => '', 'tutor' => array(), 'registration' => array(), 'airtable' => array(), 'removed' => false ),
				$fields,
				array( 'post_id' => $id )
			);
			if ( is_callable( self::$after ) ) {
				call_user_func( self::$after, $fields );
			}
			return $id;
		}
		public static function query( array $args ) {
			$found = array();
			foreach ( self::$records as $id => $record ) {
				if ( ! empty( $record['removed'] ) ) {
					continue;
				}
				if ( isset( $args['post__in'] ) && ! in_array( $id, array_map( 'intval', $args['post__in'] ), true ) ) {
					continue;
				}
				if ( isset( $args['author__in'] ) && ! in_array( (int) $record['user_id'], array_map( 'intval', $args['author__in'] ), true ) ) {
					continue;
				}
				if ( isset( $args['meta_key'] ) && self::META_EMAIL === $args['meta_key'] && strtolower( (string) $record['email'] ) !== strtolower( (string) $args['meta_value'] ) ) {
					continue;
				}
				if ( isset( $args['meta_query'] ) ) {
					$hit = false;
					foreach ( $args['meta_query'] as $name => $clause ) {
						if ( 'relation' !== $name ) {
							$column = self::META_EMAIL === $clause['key'] ? 'email' : 'username';
							$hit    = $hit || in_array( strtolower( (string) $record[ $column ] ), array_map( 'strtolower', (array) $clause['value'] ), true );
						}
					}
					if ( ! $hit ) {
						continue;
					}
				}
				$found[] = $id;
			}
			return $found;
		}
	}
}
if ( ! class_exists( 'WPCPM_People_Views' ) ) {
	class WPCPM_People_Views {
		public static $entered = 0;
		public static function batch( callable $work ) { ++self::$entered; return $work(); }

		public static function account_keys_for( $user_id, $profiles = true ) {
			return array();
		}
	}
}
if ( ! class_exists( 'WPCPM_Mentor_Records' ) ) {
	class WPCPM_Mentor_Records {
		public static $rows = array();
		public static function all( $state = '' ): array { return self::$rows; }
	}
}
if ( ! class_exists( 'WPCPM_Student_Registration' ) ) {
	class WPCPM_Student_Registration {
		public static function email_hash( $email ) { return md5( strtolower( trim( (string) $email ) ) ); }
		public static function held_for( $hash, $exclude_id ) { return isset( $GLOBALS['reg_held'][ $hash ] ) ? (object) array( 'ID' => 1 ) : null; }
	}
}
/**
 * The options table, as far as two queries reach it: the names by their beginning (the LIKE pattern's escapes undone,
 * its trailing wildcard read as "begins with", compared without regard to letter case as the database's collation
 * compares them, the rows of `$GLOBALS['opts']` answered), and one option's row by its
 * name, through `get_var()`, as `WPCPM_People_Freeze::holds_fresh()` reads the freeze's: the value as the column holds
 * it, or null. Each read of one row is kept as sent (`$statements`); a read planted to fail (`$GLOBALS['wpdb_fail_read']`,
 * the option's name) answers null with the reason left in `last_error`, as a lock wait does.
 */
class Options_Table {
	public $options    = 'wp_options';
	public $statements = array();
	public $last_error = '';
	private $like      = '';
	public function esc_like( $text ) { return addcslashes( (string) $text, '_%\\' ); }
	public function prepare( $query, $like ) {
		$this->like = (string) $like;
		if ( false !== strpos( (string) $query, 'option_name = %s' ) ) {
			return str_replace( '%s', "'" . addslashes( (string) $like ) . "'", (string) $query );
		}
		return (string) $query;
	}
	public function get_var( $query ) {
		$this->statements[] = (string) $query;
		$this->last_error   = '';
		if ( ! preg_match( "/^SELECT option_value FROM wp_options WHERE option_name = '((?:[^'\\\\]|\\\\.)*)'$/", (string) $query, $m ) ) {
			$this->last_error = 'not modeled';
			return null;
		}
		$name = stripslashes( $m[1] );
		if ( isset( $GLOBALS['wpdb_fail_read'] ) && $GLOBALS['wpdb_fail_read'] === $name ) {
			$this->last_error = 'Lock wait timeout exceeded; try restarting transaction';
			return null;
		}
		if ( ! array_key_exists( $name, $GLOBALS['opts'] ) ) {
			return null;
		}
		$value = $GLOBALS['opts'][ $name ];
		return is_array( $value ) || is_object( $value ) ? serialize( $value ) : (string) $value;
	}
	public function get_results( $query ) {
		$begins = stripslashes( rtrim( $this->like, '%' ) );
		$out    = array();
		foreach ( $GLOBALS['opts'] as $name => $value ) {
			// The database compares names under its collation, which does not tell letter case apart.
			if ( 0 === strncasecmp( (string) $name, $begins, strlen( $begins ) ) ) {
				$out[] = (object) array( 'option_name' => $name, 'option_value' => is_scalar( $value ) ? (string) $value : '' );
			}
		}
		return $out;
	}
}
$GLOBALS['wpdb'] = new Options_Table();

/** The accounts query, as far as the check asks it: one account's ID and address by its address. */
function get_users( $args ) {
	$address = strtolower( (string) $args['search'] );
	return isset( $GLOBALS['accounts'][ $address ] ) ? array( (object) array( 'ID' => $GLOBALS['accounts'][ $address ], 'user_email' => $address ) ) : array();
}
if ( ! function_exists( '_prime_post_caches' ) ) {
	function _prime_post_caches( $ids, $terms = true, $meta = true ) {}
}
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-states.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-move-card.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-freeze.php';
$GLOBALS['accounts'] = array();
$GLOBALS['reg_held'] = array();

require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-import.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-create.php';
// The form's words for a slice's outcome, read by the one check below that asks what the school is told.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-import-form.php';

// The program map is the compiled tracks' (bin/stubs/compiled-seeds.php), planted by fresh().
WPCPM_Tracks::init();

$fails = 0;
$total = 0;

function ck( $label, $actual, $expected ) {
	global $fails, $total;
	++$total;

	if ( $actual === $expected ) {
		printf( "ok   %s\n", $label );
		return;
	}

	++$fails;
	printf( "FAIL %s\n     got:  %s\n     want: %s\n", $label, var_export( $actual, true ), var_export( $expected, true ) );
}

$HERE  = 'recHERE0000000001';
$THERE = 'recTHERE000000001';

/** A cleaned row in the shape the checker leaves it. */
function row( $line, $name, $email, array $over = array() ) {
	return array_merge(
		array(
			'line'           => $line,
			'name'           => $name,
			'email'          => $email,
			'email_key'      => strtolower( $email ),
			'profile'        => '',
			'handle'         => '',
			'field_of_study' => '',
			'tutor'          => '',
			'verdict'        => WPCPM_Institution_Import::OK,
			'problems'       => array(),
			'warnings'       => array(),
			'detail'         => array(),
			'manager_reason' => '',
		),
		$over
	);
}

/** A staged batch, confirmed by one account, in a world with nothing else in it. */
function stage( $institution, array $rows, array $over = array(), $actor = 11 ) {
	$values = array_merge(
		array(
			'status'   => WPCPM_Program::STATUS_150H,
			'start'    => '2026-09-07',
			'end'      => '',
			'notified' => true,
		),
		$over
	);

	$id = WPCPM_Institution_Import::stage( $institution, $actor, $values, $rows );
	WPCPM_Institution_Create::claim( $id, $actor, 'member' );

	return $id;
}

/** Everything a scenario must not inherit from the one before it. */
/** A new request: what the freeze's class keeps for the rest of one request (a freeze it saw afresh) is gone. */
function freeze_new_request() {
	if ( class_exists( 'WPCPM_People_Freeze', false ) && property_exists( 'WPCPM_People_Freeze', 'seen_fresh' ) ) {
		Closure::bind( static function () { self::$seen_fresh = null; }, null, 'WPCPM_People_Freeze' )();
	}
}

function fresh() {
	freeze_new_request();
	$GLOBALS['posts']    = array();
	$GLOBALS['pmeta']    = array();
	$GLOBALS['meta_copy'] = array();
	$GLOBALS['on_lock']  = null;
	$GLOBALS['opts']     = array();
	$GLOBALS['calls']    = array();
	$GLOBALS['audit']    = array();
	$GLOBALS['requests'] = array();
	$GLOBALS['request_lists'] = array();
	$GLOBALS['held_asked']  = array();
	$GLOBALS['held_locked'] = array();
	$GLOBALS['held_raised'] = array();
	$GLOBALS['inserted'] = array();
	$GLOBALS['cron']     = array();
	$GLOBALS['created']  = array();
	$GLOBALS['base']     = array();
	$GLOBALS['roster']   = array();
	$GLOBALS['site']     = array();
	$GLOBALS['refuse']   = array();
	$GLOBALS['lose']     = array();
	$GLOBALS['queries']  = array();
	$GLOBALS['slow']     = 0;
	$GLOBALS['fail']     = '';
	$GLOBALS['allowed']  = true;
	$GLOBALS['ground']   = 'member';
	$GLOBALS['settled']  = true;
	$GLOBALS['uid']      = 11;

	// The site's four tracks are not a scenario's to inherit or to lose: every world has them.
	wpcpm_seed_compiled_options( $GLOBALS['opts'] );
}

/** The stored rows of a batch. */
function rows_of( $id ) {
	return WPCPM_Institution_Import::batch( $id )['rows'];
}

/** The state of a batch. */
function state_of( $id ) {
	return WPCPM_Institution_Import::batch( $id )['state'];
}

/** The states of every row, in order, so a block reads as one line. */
function row_states( $id ) {
	$out = array();

	foreach ( rows_of( $id ) as $row ) {
		$out[] = WPCPM_Institution_Create::state_of( $row );
	}

	return $out;
}

echo "=== What is written, and nothing else ===\n";

fresh();

$batch_id = stage(
	$HERE,
	array(
		row( 2, 'Anna Kowalska', 'anna@institution-3.example' ),
	)
);
$batch = WPCPM_Institution_Import::batch( $batch_id );
$cells = WPCPM_Institution_Create::fields_for( $batch, $batch['rows'][0], 0 );

// The six that are always sent. Every one of them is a cell the design spec prints.
ck(
	'the required cells, and only those, when nothing optional is given',
	array_keys( $cells ),
	array( 'Full Name', 'Email', 'Status', 'Educational Institutions', 'Start Date', 'Site import key' )
);
// From the batch, which stored it from `resolve_institution()`, and never from a form.
ck( 'the institution is the batch\'s, as a link list', $cells['Educational Institutions'], array( $HERE ) );

// **Both of the next two are asked against a row that disagrees, or they prove nothing.** A
// reviewer mutated `fields_for()` to prefer a per-row institution over the batch's, and to
// write the address as typed instead of the key, and all 367 checks stayed green: the fixture
// row carried no competing institution and its address was already lowercase, so each
// assertion was comparing a value with itself.
$hostile = WPCPM_Institution_Create::fields_for(
	$batch,
	array_merge(
		// Mixed case on both halves on purpose: the local part and the domain are lowercased
		// by different code, and a placeholder domain that was already lower case tested only one.
		row( 2, 'Anna Kowalska', 'Anna@INSTITUTION-3.example' ),
		// What a forged preview row would carry, and what a later feature might add innocently.
		array( 'institution' => $THERE )
	),
	0
);

ck( 'a row naming another school is written to the batch\'s all the same', $hostile['Educational Institutions'], array( $HERE ) );
ck( 'and never to the one on the row', in_array( $THERE, $hostile['Educational Institutions'], true ), false );
// Lowercased: the base holds addresses as typed, and every join in this plugin compares keys.
ck( 'the address is the lowercased one', $cells['Email'], 'anna@institution-3.example' );
ck( 'a mixed-case address is written lowercased', $hostile['Email'], 'anna@institution-3.example' );
ck( 'the status is the batch\'s program', $cells['Status'], WPCPM_Program::STATUS_150H );
// Names the batch and the row, which is what tells a lost response from somebody else's work.
ck( 'the import key names the batch and the row', $cells['Site import key'], 'imp-' . $batch_id . '-0' );

$full = WPCPM_Institution_Create::fields_for(
	array_merge( $batch, array( 'values' => array_merge( $batch['values'], array( 'end' => '2027-02-07' ) ) ) ),
	row( 3, 'Bartek Zielinski', 'bartek@institution-3.example', array( 'profile' => 'https://profiles.wordpress.org/student-two/', 'field_of_study' => 'Technology & Engineering', 'tutor' => 'Dr Nowak' ) ),
	1
);

ck(
	'and the four optional ones appear only when they are given',
	array_keys( $full ),
	array( 'Full Name', 'Email', 'Status', 'Educational Institutions', 'Start Date', 'Site import key', 'End Date', 'WP Profile', 'Your field of study', 'Tutor ' )
);
// The column's real name ends in a space. Dropping it writes nothing and reads nothing back,
// which is why the fixture records it as load-bearing rather than as a typo.
ck( 'the tutor column keeps its trailing space', $full['Tutor '], 'Dr Nowak' );

// Airtable is sent no typecast, so an empty string in a single-select is a 422 for the whole
// record: a school that left the column out would lose the student rather than the cell.
$blank = WPCPM_Institution_Create::fields_for( $batch, row( 4, 'Cecylia Nowak', 'cecylia@institution-3.example', array( 'field_of_study' => '' ) ), 2 );
ck( 'an empty optional cell is absent rather than empty', isset( $blank['Your field of study'] ), false );

// The automation creates the report and the feedback rows when a mentor is assigned; the
// consent boxes are the student's own acts, and the batch's tick is the school's statement.
foreach ( array( 'Mentor', 'Notes', 'Privacy Policy Compliance', 'English and proactivity acceptance', 'Total hours', 'Students Reports', 'Feedback', 'HelpScout', 'Contribution Area', 'Tutor email' ) as $never ) {
	ck( sprintf( '%s is never written', $never ), isset( $full[ $never ] ), false );
}

// Every column named here is one the base actually has. A rename in Airtable that nobody
// noticed is a 422 per record, on every student of every import.
$fixture = json_decode( file_get_contents( __DIR__ . '/fixtures/students-table-fields.json' ), true );

foreach ( array_keys( $full ) as $column ) {
	ck( sprintf( '"%s" is a column the base has', $column ), in_array( $column, $fixture['fields'], true ), true );
}

// A batch with no readable institution can only make rows belonging to nobody, which is the
// one shape of orphan no roster and no fence in this module can see afterwards.
$orphan = WPCPM_Institution_Create::fields_for( array_merge( $batch, array( 'institution' => '' ) ), $batch['rows'][0], 0 );
ck( 'a batch with no institution produces no map at all', $orphan, array() );

echo "\n=== The guard, before every slice, whoever runs it ===\n";

fresh();
$batch_id = stage( $HERE, array( row( 2, 'Anna Kowalska', 'anna@institution-3.example' ), row( 3, 'Bartek Zielinski', 'bartek@institution-3.example' ) ) );

$GLOBALS['settled'] = false;
$out                = WPCPM_Institution_Create::create_slice( $batch_id );

// The agreement is checked apart from the policy, because a manager is not gated by it and an
// import is the institution's own act on its own roster.
ck( 'an unsettled agreement stops the slice', $out['problem'], 'agreement' );
ck( 'and nothing was created', count( $GLOBALS['created'] ), 0 );
ck( 'and the batch is parked', state_of( $batch_id ), WPCPM_Institution_Import::STATE_BLOCKED );
// The reason is the audit row's, the one account of a stop: a copy on the batch had no reader.
ck( 'with no reason written on the batch', array( get_post_meta( $batch_id, '_wpcpm_batch_reason', true ), defined( 'WPCPM_Institution_Create::META_REASON' ) ), array( '', false ) );
ck( 'and one audit row saying so', count( $GLOBALS['audit'] ), 1 );
ck( 'named as the import stopping', $GLOBALS['audit'][0]['kind'], WPCPM_Institution_Create::LOG_STOPPED );
ck( 'which still carries the reason', $GLOBALS['audit'][0]['data']['reason'], 'agreement' );

fresh();
$batch_id = stage( $HERE, array( row( 2, 'Anna Kowalska', 'anna@institution-3.example' ) ), array(), 42 );
$GLOBALS['allowed'] = false;
// Nobody is signed in, which is exactly the state a cron continuation runs in.
$GLOBALS['uid']     = 0;
$out                = WPCPM_Institution_Create::create_slice( $batch_id );

ck( 'a revoked actor stops the slice under cron too', $out['problem'], 'not-allowed' );
ck( 'and nothing was created', count( $GLOBALS['created'] ), 0 );
ck( 'and the batch is parked', state_of( $batch_id ), WPCPM_Institution_Import::STATE_BLOCKED );

$asked = array();
foreach ( $GLOBALS['calls'] as $call ) { if ( 'decide' === $call[0] ) { $asked[] = $call[2]; } }
// **The whole of the revoke rule.** The policy is asked about the account that pressed
// Confirm, read off the batch, and never about whoever is signed in now - which under cron
// is nobody at all.
ck( 'the policy was asked about the account that confirmed', $asked, array( 42 ) );

fresh();
$batch_id = WPCPM_Institution_Import::stage( $HERE, 11, array( 'status' => WPCPM_Program::STATUS_150H, 'start' => '2026-09-07', 'end' => '' ), array( row( 2, 'Anna Kowalska', 'anna@institution-3.example' ) ) );
$out      = WPCPM_Institution_Create::create_slice( $batch_id );

// Nobody claimed it, so there is no account to hold to the rule. `resolve_user()` reads a zero
// as "no argument" and falls back to the current user, so passing it on would decide about
// whoever happened to be signed in.
ck( 'a batch nobody claimed creates nothing', $out['problem'], 'no-actor' );
$asked = array();
foreach ( $GLOBALS['calls'] as $call ) { if ( 'decide' === $call[0] ) { $asked[] = $call[2]; } }
ck( 'and the policy was never asked with a zero', $asked, array() );

echo "\n=== A revoke between two slices ===\n";

fresh();
$rows = array();
foreach ( range( 1, 4 ) as $n ) {
	$rows[] = row( $n + 1, 'Student ' . $n, 'student' . $n . '@institution-3.example' );
}
$batch_id = stage( $HERE, $rows );

// Four rows, a one second budget and a create that takes a third of it: the slice stops part
// way through by itself, which is the only honest way to reach a second slice.
$GLOBALS['slow'] = 350000;
$first           = WPCPM_Institution_Create::create_slice( $batch_id, 1 );
$GLOBALS['slow'] = 0;

ck( 'the first slice stopped with rows left', $first['problem'], 'progress' );
ck( 'and created some of them', $first['created'] > 0 && $first['created'] < 4, true );
ck( 'and the batch is still being created', state_of( $batch_id ), WPCPM_Institution_Import::STATE_CREATING );
// Cron carries it on when nobody is watching, with the batch named in the arguments so two
// schools' imports are two events rather than one.
ck( 'and a continuation is scheduled', false !== wp_next_scheduled( WPCPM_Institution_Import::CRON_TICK, array( $batch_id ) ), true );

$made               = $first['created'];
$GLOBALS['allowed'] = false;
$second             = WPCPM_Institution_Create::create_slice( $batch_id );

// The point of the whole piece: a revoke part way through a long batch stops the rest of it.
ck( 'the next slice creates nothing further', count( $GLOBALS['created'] ), $made );
ck( 'and parks the batch', state_of( $batch_id ), WPCPM_Institution_Import::STATE_BLOCKED );
ck( 'and says why', $second['problem'], 'not-allowed' );
// The students already created keep their records: the import stopped, it did not roll back.
ck( 'and the students already created are still counted', $second['created'], $made );

echo "\n=== The lock ===\n";

fresh();
$batch_id = stage( $HERE, array( row( 2, 'Anna Kowalska', 'anna@institution-3.example' ) ) );

// Somebody else's slice is running. `add_option()` is the test and set: two requests reaching
// it together cannot both be told yes.
add_option( 'wpcpm_import_lock_' . $HERE, time(), '', false );
$out = WPCPM_Institution_Create::create_slice( $batch_id );

ck( 'a slice will not start while another holds the lock', $out['problem'], 'locked' );
ck( 'and creates nothing', count( $GLOBALS['created'] ), 0 );
ck( 'and leaves the batch where it was', state_of( $batch_id ), WPCPM_Institution_Import::STATE_STAGED );

// Older than a slice can take, so the request holding it is gone. Left alone, a lock a killed
// request was holding would strand the batch until somebody noticed.
update_option( 'wpcpm_import_lock_' . $HERE, time() - WPCPM_Institution_Create::LOCK_TIMEOUT - 1 );
$out = WPCPM_Institution_Create::create_slice( $batch_id );

ck( 'a stale lock is taken over', $out['problem'], 'created' );
ck( 'and the row is created', count( $GLOBALS['created'] ), 1 );
ck( 'and the lock is let go afterwards', get_option( 'wpcpm_import_lock_' . $HERE ), false );

echo "\n=== The ladder runs again, right before creating ===\n";

fresh();
$batch_id = stage(
	$HERE,
	array(
		row( 2, 'Anna Kowalska', 'anna@institution-3.example' ),
		// A soft warning at preview time. It has to be asked again, or the one row the school
		// was told was fine is the one row nothing checks.
		row( 3, 'Bartek Zielinski', 'bartek@institution-3.example', array( 'verdict' => WPCPM_Institution_Import::NEAR_NAME, 'detail' => array( 'near' => 'Bartosz Zielinski' ) ) ),
	)
);

// Somebody enrolled Bartek at another university between the preview and the confirm.
$GLOBALS['base'][] = array(
	'id'     => 'recOTHER000000001',
	'fields' => array( 'Email' => 'bartek@institution-3.example', 'Full Name' => 'Bartek Zielinski', 'Educational Institutions' => array( $THERE ), 'Status' => 'In Sensei' ),
);

$out = WPCPM_Institution_Create::create_slice( $batch_id );

ck( 'the row whose answer changed is not created', count( $GLOBALS['created'] ), 1 );
ck( 'the other one is', $GLOBALS['created'][0]['Email'], 'anna@institution-3.example' );
ck( 'and the changed row is blocked', row_states( $batch_id ), array( 'created', 'blocked' ) );

$changed = rows_of( $batch_id )[1];
// Named rather than silently dropped: a school reading a refusal on a line the screen called
// ready ten seconds ago is owed the sentence saying the answer moved.
ck( 'and named as having changed', ! empty( $changed['changed'] ), true );
ck( 'with the one refusal every outside hit gets', $changed['verdict'], WPCPM_Institution_Import::BLOCKED );
// The reason is kept for a program manager and never shown: answering per row would turn a
// preview into a lookup service for anybody who can paste addresses.
ck( 'and the reason kept for a program manager', $changed['manager_reason'], 'students row at another institution' );

fresh();
$batch_id = stage( $HERE, array( row( 2, 'Anna Kowalska', 'anna@institution-3.example' ) ) );
$GLOBALS['fail'] = 'tblStudents';
$out             = WPCPM_Institution_Create::create_slice( $batch_id );

// Creating on the strength of a check this slice could not make is creating on a preview that
// may be minutes old. Nothing goes out, and the batch waits for the base to come back.
ck( 'a base that cannot be read creates nothing', count( $GLOBALS['created'] ), 0 );
ck( 'and says so, in the creating stage\'s own word', $out['problem'], 'create-unreadable' );
ck( 'and the batch is still going', state_of( $batch_id ), WPCPM_Institution_Import::STATE_CREATING );
ck( 'and a continuation is scheduled', false !== wp_next_scheduled( WPCPM_Institution_Import::CRON_TICK, array( $batch_id ) ), true );

// 1.123.58, INS-09: the creating stage's hiccup has its own outcome. The check's `unreadable` says
// nothing was created, while a slice that stopped partway has created records and carries on.
fresh();
$twelve = array();
for ( $i = 1; $i <= 12; ++$i ) {
	$twelve[] = row( $i + 1, 'Student ' . $i, sprintf( 'student-%d@institution-3.example', $i ) );
}
$batch_id = stage( $HERE, $twelve );
$GLOBALS['on_create'] = function ( $n ) { if ( 6 === $n ) { $GLOBALS['base_refusal'] = 'base'; } };
$out = WPCPM_Institution_Create::create_slice( $batch_id );
$GLOBALS['on_create']    = null;
$GLOBALS['base_refusal'] = '';
$said = WPCPM_Institution_Import_Form::outcome_sentence( $out['problem'], array( 'created' => $out['created'] ) );
ck(
	'an Airtable hiccup while creating says how many were created and that the rest carry on, and the check\'s unreadable is not said',
	array( $out['problem'], $out['created'], false !== strpos( $said, '7 student records were created' ), false !== strpos( $said, 'the rest are created by themselves' ), false !== strpos( $said, 'Nothing was created' ), false !== strpos( $said, 'the list was not checked' ) ),
	array( 'create-unreadable', 7, true, true, false, false )
);
ck( 'and one record created is said in the singular', false !== strpos( WPCPM_Institution_Import_Form::outcome_sentence( 'create-unreadable', array( 'created' => 1 ) ), '1 student record was created' ), true );

echo "\n=== A lost response creates one record, not two ===\n";

fresh();
$batch_id = stage(
	$HERE,
	array(
		row( 2, 'Anna Kowalska', 'anna@institution-3.example' ),
		row( 3, 'Bartek Zielinski', 'bartek@institution-3.example' ),
		row( 4, 'Cecylia Nowak', 'cecylia@institution-3.example' ),
	)
);

// Row two reaches Airtable and the process dies before the answer is stored.
$GLOBALS['lose'] = array( 'bartek@institution-3.example' );

try {
	WPCPM_Institution_Create::create_slice( $batch_id );
	ck( 'the request was killed part way', false, true );
} catch ( Lost $e ) {
	ck( 'the request was killed part way', $e->getMessage(), 'bartek@institution-3.example' );
}

$GLOBALS['lose'] = array();

ck( 'two records reached the base', count( $GLOBALS['base'] ), 2 );
// **Written before the request and never after.** Saved afterwards, this row would say
// `pending` and the next slice would create Bartek a second time.
ck( 'the row in flight says it was being created', row_states( $batch_id ), array( 'created', 'creating', 'pending' ) );
ck( 'and carries no record ID', rows_of( $batch_id )[1]['record_id'], '' );
// The killed request never got to release it. Production waits out LOCK_TIMEOUT; here the
// wait is asserted and then skipped.
ck( 'and its lock is still held', WPCPM_Institution_Create::create_slice( $batch_id )['problem'], 'locked' );

update_option( 'wpcpm_import_lock_' . $HERE, time() - WPCPM_Institution_Create::LOCK_TIMEOUT - 1 );

$made  = count( $GLOBALS['created'] );
$again = WPCPM_Institution_Create::create_slice( $batch_id );

// One more create for row three, and none for row two: the retry found what row two had
// already made and adopted it instead of making a second Bartek.
ck( 'the retry creates the row that was never sent, and only that one', count( $GLOBALS['created'] ) - $made, 1 );
ck( 'so the base holds three students and not four', count( $GLOBALS['base'] ), 3 );
ck( 'every row is created', row_states( $batch_id ), array( 'created', 'created', 'created' ) );
ck( 'and the batch is done', state_of( $batch_id ), WPCPM_Institution_Import::STATE_DONE );

$recovered = rows_of( $batch_id )[1];
ck( 'the recovered row carries the record it had already made', $recovered['record_id'], $GLOBALS['base'][1]['id'] );

$searched = false;
foreach ( $GLOBALS['queries'] as $formula ) {
	if ( false !== strpos( $formula, "{Site import key} = 'imp-" . $batch_id . "-1'" ) ) { $searched = true; }
}
// The key is the only question with a true answer: email alone cannot tell "created a second
// ago, response lost" from "somebody else enrolled this student".
ck( 'and it was found by its import key', $searched, true );

echo "\n=== An address that matches is not the same as a record of ours ===\n";

fresh();
$batch_id = stage( $HERE, array( row( 2, 'Anna Kowalska', 'anna@institution-3.example' ) ) );

// The row is mid-flight, and the address now belongs to a record this batch did not make.
$rows          = rows_of( $batch_id );
$rows[0]['state'] = WPCPM_Institution_Create::ROW_CREATING;
update_post_meta( $batch_id, WPCPM_Institution_Import::META_ROWS, $rows );
update_post_meta( $batch_id, WPCPM_Institution_Import::META_STATE, WPCPM_Institution_Import::STATE_CREATING );

$GLOBALS['base'][] = array(
	'id'     => 'recSOMEONE0000001',
	'fields' => array( 'Email' => 'anna@institution-3.example', 'Full Name' => 'Anna Kowalska', 'Educational Institutions' => array( $THERE ) ),
);

WPCPM_Institution_Create::create_slice( $batch_id );

// Adopting it would stamp somebody else's record onto this school's row, and every fence in
// this module downstream reads that ID as "this school's student".
ck( 'a record with no key of ours is never adopted', WPCPM_Institution_Create::record_of( rows_of( $batch_id )[0] ), '' );
ck( 'the row is blocked instead', row_states( $batch_id ), array( 'blocked' ) );
ck( 'and nothing was created', count( $GLOBALS['created'] ), 0 );

echo "\n=== One refused row does not stop the others ===\n";

fresh();
$batch_id = stage(
	$HERE,
	array(
		row( 2, 'Anna Kowalska', 'anna@institution-3.example' ),
		row( 3, 'Bartek Zielinski', 'bartek@institution-3.example' ),
		row( 4, 'Cecylia Nowak', 'cecylia@institution-3.example' ),
	)
);

$GLOBALS['refuse'] = array( 'bartek@institution-3.example' );
$GLOBALS['base_refusal'] = '';
$out               = WPCPM_Institution_Create::create_slice( $batch_id );

ck( 'the rows after the refused one are still created', row_states( $batch_id ), array( 'created', 'failed', 'created' ) );
ck( 'the batch finishes', state_of( $batch_id ), WPCPM_Institution_Import::STATE_DONE );
ck( 'and the summary names all three outcomes', array( $out['created'], $out['blocked'], $out['failed'] ), array( 2, 0, 1 ) );

echo "\n=== A refusal that is not this row's stops the slice ===\n";

/**
 * `create_records()` answers with a WP_Error for two quite different things, and the loop
 * treated them alike: a value Airtable would not accept in this record, and a condition that
 * refuses every call after it too. An expired token or an open rate-limit window would have
 * marked three hundred students terminally failed in one pass and finished the batch, leaving
 * nothing pending for a later slice. A reviewer traced it; these pin the difference.
 */
// A 404 (the table or base is not there) and a 413 refuse the next row exactly as a 5xx does;
// filing them as the row's own fault terminally failed every row of an import whose only
// fault was a setting, where a halt keeps the list recoverable.
foreach ( array( 'unsent' => 'pending', 'base' => 'creating', 'not-found' => 'creating', 'too-large' => 'creating' ) as $kind => $expected ) {
	fresh();
	$batch_id = stage(
		$HERE,
		array(
			row( 2, 'Anna Kowalska', 'anna@institution-3.example' ),
			row( 3, 'Bartek Zielinski', 'bartek@institution-3.example' ),
			row( 4, 'Cecylia Nowak', 'cecylia@institution-3.example' ),
		)
	);
	$GLOBALS['base_refusal'] = $kind;
	$before = count( $GLOBALS['base'] );
	$out    = WPCPM_Institution_Create::create_slice( $batch_id );
	$GLOBALS['base_refusal'] = '';

	ck( sprintf( 'a %s refusal does not finish the batch', $kind ), state_of( $batch_id ), WPCPM_Institution_Import::STATE_CREATING );
	// Not one row failed: every one of them is still there to try again.
	ck( sprintf( 'and writes off no row (%s)', $kind ), in_array( 'failed', row_states( $batch_id ), true ), false );
	ck( sprintf( 'nothing was created (%s)', $kind ), count( $GLOBALS['base'] ), $before );
	// A slice the base stopped is a slice to try again: something has to come back for it.
	ck( sprintf( 'and a continuation is scheduled (%s)', $kind ), false !== wp_next_scheduled( WPCPM_Institution_Import::CRON_TICK, array( $batch_id ) ), true );
	// Where nothing was sent the row is safe to put back. Where it may have been sent, it
	// stays `creating`, the one state find_created() can recover a lost record from: calling
	// it failed would strand a student who exists in Airtable and is on nobody's roster.
	ck( sprintf( 'the first row is left %s', $expected ), row_states( $batch_id )[0], $expected );
}

// A refusal that comes after the client created records (LOG-13, 1.123.58): the IDs it carries are
// students the base now holds, so the row is stamped with its ID before the stop is reported, and a
// retry does not create it again.
fresh();
$batch_id = stage(
	$HERE,
	array(
		row( 2, 'Anna Kowalska', 'anna@institution-3.example' ),
		row( 3, 'Bartek Zielinski', 'bartek@institution-3.example' ),
	)
);
$GLOBALS['base_refusal'] = 'after-created';
WPCPM_Institution_Create::create_slice( $batch_id );
$GLOBALS['base_refusal'] = '';
$made_before             = array_column( $GLOBALS['base'], 'id' );
ck( 'the ids created before a failure are recorded on the batch before the failure is reported',
	array( row_states( $batch_id ), rows_of( $batch_id )[0]['record_id'] ?? '', state_of( $batch_id ), count( $made_before ) ),
	array( array( 'created', 'pending' ), end( $made_before ), WPCPM_Institution_Import::STATE_CREATING, 1 ) );
WPCPM_Institution_Create::create_slice( $batch_id );
ck( 'and the retry creates only the row that was not', array( row_states( $batch_id ), count( $GLOBALS['base'] ), rows_of( $batch_id )[0]['record_id'] ), array( array( 'created', 'created' ), 2, $made_before[0] ) );

// The lock a slice holds is a heartbeat with a token, released only by its holder. A slice of a
// full batch can outlive the 120-second timeout while still working; before this the next tick
// took the lock and both slices created the same students.
fresh();
$batch_id = stage( $HERE, array( row( 2, 'Anna Kowalska', 'anna@institution-3.example' ), row( 3, 'Bartek Zielinski', 'bartek@institution-3.example' ) ) );
$lock     = WPCPM_Institution_Create::LOCK_PREFIX . $HERE;
$seen     = array();
$GLOBALS['on_create'] = function () use ( $lock, &$seen ) { $seen[] = (string) get_option( $lock ); };
WPCPM_Institution_Create::create_slice( $batch_id );
$GLOBALS['on_create'] = null;
ck( 'the lock is written before every row, carrying a time and a token', count( $seen ) === 2 && preg_match( '/^\d+:[A-Za-z0-9]{12}$/', $seen[0] ) === 1, true );
ck( 'the same token for the whole slice', substr( $seen[0], strpos( $seen[0], ':' ) ), substr( $seen[1], strpos( $seen[1], ':' ) ) );
ck( 'and released when the slice ends', get_option( $lock ), false );

// A newcomer that took the lock over mid-slice keeps it: the finishing slice sees a token that
// is not its own and leaves the option alone.
fresh();
$batch_id = stage( $HERE, array( row( 2, 'Anna Kowalska', 'anna@institution-3.example' ), row( 3, 'Bartek Zielinski', 'bartek@institution-3.example' ) ) );
$GLOBALS['on_create'] = function ( $n ) use ( $lock ) { if ( 1 === $n ) { update_option( $lock, time() . ':newcomer0000' ); } };
WPCPM_Institution_Create::create_slice( $batch_id );
$GLOBALS['on_create'] = null;
ck( "a lock another slice took over is not released by the one that lost it", (string) get_option( $lock ), time() . ':newcomer0000' );
delete_option( $lock );

// A stale lock is still taken over, which is what keeps a killed request from stranding a batch.
fresh();
$batch_id = stage( $HERE, array( row( 2, 'Anna Kowalska', 'anna@institution-3.example' ) ) );
update_option( $lock, ( time() - WPCPM_Institution_Create::LOCK_TIMEOUT - 5 ) . ':deadslice000' );
$out = WPCPM_Institution_Create::create_slice( $batch_id );
ck( 'a lock older than the timeout is taken over', $out['problem'], 'created' );
update_option( $lock, time() . ':liveslice000' );
ck( 'while a fresh one is honoured', WPCPM_Institution_Create::create_slice( stage( $HERE, array( row( 2, 'Anna Kowalska', 'anna@institution-3.example' ) ) ) )['problem'], 'locked' );
delete_option( $lock );

// The reverse, so the two branches are told apart rather than both landing on "stop": a 422
// names this record, and the next row may be perfectly good.
fresh();
$batch_id = stage(
	$HERE,
	array(
		row( 2, 'Anna Kowalska', 'anna@institution-3.example' ),
		row( 3, 'Bartek Zielinski', 'bartek@institution-3.example' ),
		row( 4, 'Cecylia Nowak', 'cecylia@institution-3.example' ),
	)
);
$GLOBALS['refuse'] = array( 'bartek@institution-3.example' );
WPCPM_Institution_Create::create_slice( $batch_id );
$GLOBALS['refuse'] = array();
ck( 'a refusal naming the record still fails only that row', row_states( $batch_id ), array( 'created', 'failed', 'created' ) );
// Word for word: the base's own account of what it refused is the only clue a program manager
// gets, and a paraphrase would cost them it.
ck( 'the message is the base\'s own, verbatim', rows_of( $batch_id )[1]['error'], 'INVALID_MULTIPLE_CHOICE_OPTIONS: Your field of study' );

// A batch call returns a re-indexed list of the IDs Airtable accepted, so one dropped row
// mis-assigns every ID after it, and the wrong ID stamped is the wrong person fenced.
$sizes = array();
foreach ( $GLOBALS['calls'] as $call ) { if ( 'create' === $call[0] ) { $sizes[] = $call[1]; } }
ck( 'every create carried exactly one row', array_unique( $sizes ), array( 1 ) );
ck( 'and there was one call per row attempted', count( $sizes ), 3 );

echo "\n=== What a created student joins ===\n";

fresh();
$batch_id = stage(
	$HERE,
	array( row( 2, 'Anna Kowalska', 'Anna@institution-3.example', array( 'profile' => 'https://profiles.wordpress.org/student-one/', 'handle' => 'student-one', 'tutor' => 'Dr Nowak' ) ) ),
	array( 'end' => '2027-02-07' )
);

WPCPM_Institution_Create::create_slice( $batch_id );

ck( 'the student is on the roster at once', count( $GLOBALS['inserted'] ), 1 );
ck( 'on this institution\'s roster', $GLOBALS['inserted'][0][0], $HERE );

$indexed = $GLOBALS['inserted'][0][1];
ck( 'carrying the record that was just made', $indexed['record_id'], $GLOBALS['base'][0]['id'] );
ck( 'and the batch\'s program and dates', array( $indexed['status'], $indexed['start'], $indexed['end'] ), array( WPCPM_Program::STATUS_150H, '2026-09-07', '2027-02-07' ) );
// Waiting for a mentor is the state every imported student starts in, and the roster says so
// from this flag rather than from the absence of a value.
ck( 'and no mentor', $indexed['has_mentor'], false );
ck( 'and the import key, so the sync can join to it', $indexed['import_key'], 'imp-' . $batch_id . '-0' );

ck( 'and a request is opened for a mentor', count( $GLOBALS['requests'] ), 1 );
ck( 'of the add kind, about this student', array( $GLOBALS['requests'][0][0], $GLOBALS['requests'][0][2] ), array( 'add', $GLOBALS['base'][0]['id'] ) );
// The ground is re-derived every slice, so the queue says which ground actually carried it.
ck( 'raised on the ground this slice was allowed on', $GLOBALS['requests'][0][4], 'member' );
ck( 'and with its list\'s number, so the Administrator Dashboard can close the list\'s requests at once', $GLOBALS['request_lists'], array( $batch_id ) );

ck( 'one audit row for the batch', count( $GLOBALS['audit'] ), 1 );
ck( 'saying the import finished', $GLOBALS['audit'][0]['kind'], WPCPM_Institution_Create::LOG_CREATED );
ck( 'about this institution', $GLOBALS['audit'][0]['institution'], $HERE );
// Live rather than cached: every one of these rows was written to the base by this module,
// and the count is of answers Airtable gave.
ck( 'against live evidence', $GLOBALS['audit'][0]['evidence'], WPCPM_Institution_Audit::EVIDENCE_LIVE );

echo "\n=== A slice that read the list before another finished it ===\n";

// The first slice read the batch while it was staged; before it took the school's lock a second one made every row
// and finished the list, and an erasure blanked a row of it. The first one, holding the lock now, reads the list again,
// past its own copy of the meta, and writes nothing.
fresh();
$GLOBALS['clients'] = array();
$batch_id           = stage( $HERE, array( row( 2, 'Anna Kowalska', 'anna@institution-3.example' ), row( 3, 'Bartek Zielinski', 'bartek@institution-3.example' ) ) );
$read_rows          = $GLOBALS['pmeta'][ $batch_id ][ WPCPM_Institution_Import::META_ROWS ];
$read_state         = $GLOBALS['pmeta'][ $batch_id ][ WPCPM_Institution_Import::META_STATE ];
$GLOBALS['on_lock'] = static function () use ( $batch_id, $read_rows, $read_state ) {
	$GLOBALS['second_slice'] = WPCPM_Institution_Create::create_slice( $batch_id );
	$blanked                 = rows_of( $batch_id );
	$blanked[0]['name']      = 'Erased';
	$blanked[0]['email']     = '';
	$blanked[0]['email_key'] = '';
	update_post_meta( $batch_id, WPCPM_Institution_Import::META_ROWS, wp_slash( $blanked ) );
	$GLOBALS['after_second'] = array( serialize( $GLOBALS['pmeta'][ $batch_id ] ), count( $GLOBALS['created'] ), count( $GLOBALS['audit'] ), count( $GLOBALS['requests'] ), $GLOBALS['opts'] );
	$GLOBALS['meta_copy'][ $batch_id ] = array(
		WPCPM_Institution_Import::META_ROWS  => $read_rows,
		WPCPM_Institution_Import::META_STATE => $read_state,
	);
};
$GLOBALS['second_slice'] = null;
$GLOBALS['after_second'] = null;
$first_slice             = WPCPM_Institution_Create::create_slice( $batch_id );
$GLOBALS['meta_copy']    = array();

ck( 'the second slice made both rows and finished the list', array( $GLOBALS['second_slice']['problem'], count( $GLOBALS['after_second'] ) > 0 ? $GLOBALS['after_second'][1] : null ), array( 'created', 2 ) );
ck( 'the first slice stops: the list is not in a state to create, and it says so, counting the rows as the list holds them', array( $first_slice['problem'], $first_slice['state'], $first_slice['created'] ), array( 'wrong-state', WPCPM_Institution_Import::STATE_DONE, 2 ) );
ck( 'it writes nothing: the list as the erasure left it, no record made twice, no second history row, no request, and its lock let go', array( serialize( $GLOBALS['pmeta'][ $batch_id ] ) === $GLOBALS['after_second'][0], count( $GLOBALS['created'] ), count( $GLOBALS['audit'] ), count( $GLOBALS['requests'] ), $GLOBALS['opts'] === $GLOBALS['after_second'][4], rows_of( $batch_id )[0]['name'] ), array( true, 2, 1, 2, true, 'Erased' ) );

// The list was not finished by the second slice, only carried on: it made the first row. The first slice works from the
// list as it holds it now, so it makes the second row alone.
fresh();
$GLOBALS['clients'] = array();
$batch_id           = stage( $HERE, array( row( 2, 'Anna Kowalska', 'anna@institution-3.example' ), row( 3, 'Bartek Zielinski', 'bartek@institution-3.example' ) ) );
$read_rows          = $GLOBALS['pmeta'][ $batch_id ][ WPCPM_Institution_Import::META_ROWS ];
$read_state         = $GLOBALS['pmeta'][ $batch_id ][ WPCPM_Institution_Import::META_STATE ];
$GLOBALS['on_lock'] = static function () use ( $batch_id, $read_rows, $read_state ) {
	$carried                 = rows_of( $batch_id );
	$carried[0]['state']     = WPCPM_Institution_Create::ROW_CREATED;
	$carried[0]['record_id'] = 'recMADEBYSECOND1';
	update_post_meta( $batch_id, WPCPM_Institution_Import::META_ROWS, wp_slash( $carried ) );
	update_post_meta( $batch_id, WPCPM_Institution_Import::META_STATE, WPCPM_Institution_Import::STATE_CREATING );
	$GLOBALS['meta_copy'][ $batch_id ] = array(
		WPCPM_Institution_Import::META_ROWS  => $read_rows,
		WPCPM_Institution_Import::META_STATE => $read_state,
	);
};
$carried_slice        = WPCPM_Institution_Create::create_slice( $batch_id );
$GLOBALS['meta_copy'] = array();

ck( 'a slice that read the list before a second one carried it on makes only the rows still pending, and keeps the one the second made', array( $carried_slice['problem'], row_states( $batch_id ), rows_of( $batch_id )[0]['record_id'], count( $GLOBALS['created'] ), array_column( $GLOBALS['created'], 'Full Name' ) ), array( 'created', array( 'created', 'created' ), 'recMADEBYSECOND1', 1, array( 'Bartek Zielinski' ) ) );

// A slice that makes the last row finishes the list under the school's lock: another slice of the same list that takes
// the lock the moment the first lets go finds it done, writes nothing, and no second history row is written.
fresh();
$GLOBALS['clients'] = array();
$batch_id           = stage( $HERE, array( row( 2, 'Anna Kowalska', 'anna@institution-3.example' ) ) );
$GLOBALS['on_release']   = static function () use ( $batch_id ) {
	$GLOBALS['before_next'] = array( serialize( $GLOBALS['pmeta'][ $batch_id ] ), count( $GLOBALS['created'] ), count( $GLOBALS['requests'] ) );
	$GLOBALS['next_slice']  = WPCPM_Institution_Create::create_slice( $batch_id );
	$GLOBALS['after_next']  = array( serialize( $GLOBALS['pmeta'][ $batch_id ] ), count( $GLOBALS['created'] ), count( $GLOBALS['requests'] ) );
};
$GLOBALS['next_slice']   = null;
$GLOBALS['before_next']  = null;
$GLOBALS['after_next']   = null;
$last_slice              = WPCPM_Institution_Create::create_slice( $batch_id );
$GLOBALS['on_release']   = null;

ck( 'the slice that makes the last row answers created and done', array( $last_slice['problem'], $last_slice['state'] ), array( 'created', WPCPM_Institution_Import::STATE_DONE ) );
ck( 'a second slice taking the lock as the first lets go finds the list done and writes nothing', array( $GLOBALS['next_slice']['problem'], $GLOBALS['next_slice']['state'], $GLOBALS['before_next'] === $GLOBALS['after_next'], $GLOBALS['before_next'][0] === serialize( $GLOBALS['pmeta'][ $batch_id ] ) ), array( 'wrong-state', WPCPM_Institution_Import::STATE_DONE, true, true ) );
ck( 'one history row says the import finished, and the list is done once', array( count( $GLOBALS['audit'] ), $GLOBALS['audit'][0]['message'], state_of( $batch_id ), get_option( WPCPM_Institution_Create::LOCK_PREFIX . $HERE ) ), array( 1, 'Import finished: 1 created, 0 blocked, 0 failed.', WPCPM_Institution_Import::STATE_DONE, false ) );

echo "\n=== A finished batch creates nothing again ===\n";

$before = count( $GLOBALS['created'] );
$out    = WPCPM_Institution_Create::create_slice( $batch_id );

// The browser's back button, and it has to be free.
ck( 'a second slice of a done batch creates nothing', count( $GLOBALS['created'] ), $before );
ck( 'and says the state is wrong for it', $out['problem'], 'wrong-state' );
ck( 'and no second audit row is written', count( $GLOBALS['audit'] ), 1 );

echo "\n=== Rows the preview blocked are never sent ===\n";

fresh();
$batch_id = stage(
	$HERE,
	array(
		row( 2, '', 'nobody@institution-3.example', array( 'verdict' => WPCPM_Institution_Import::INVALID, 'problems' => array( 'name_missing' ) ) ),
		row( 3, 'Anna Kowalska', 'anna@institution-3.example', array( 'verdict' => WPCPM_Institution_Import::EXISTS_HERE ) ),
		row( 4, 'Bartek Zielinski', 'bartek@institution-3.example', array( 'verdict' => WPCPM_Institution_Import::DUPLICATE_FILE, 'duplicate_of' => 5 ) ),
		row( 5, 'Cecylia Nowak', 'cecylia@institution-3.example' ),
	)
);

$out = WPCPM_Institution_Create::create_slice( $batch_id );

ck( 'only the creatable row is created', count( $GLOBALS['created'] ), 1 );
ck( 'and the other three are counted as blocked', $out['blocked'], 3 );
ck( 'so the numbers add up to the list that was sent', $out['created'] + $out['blocked'] + $out['failed'], 4 );

echo "\n=== The unattended continuation ===\n";

fresh();
$GLOBALS['hooks'] = array();
WPCPM_Institution_Create::init();

$hooked = array();
foreach ( $GLOBALS['hooks'] as $hook ) { $hooked[] = $hook[0]; }

// Without this the batch is scheduled and nothing ever answers: the event fires, no callback
// is registered for it, and a school's import simply stops with rows left and no error.
ck( 'the tick hook is registered', in_array( WPCPM_Institution_Import::CRON_TICK, $hooked, true ), true );

$batch_id = stage( $HERE, array( row( 2, 'Anna Kowalska', 'anna@institution-3.example' ) ), array(), 42 );
// Cron runs with nobody signed in. Every check the confirm made has to be makeable again
// from here, out of what the batch itself remembers.
$GLOBALS['uid'] = 0;
WPCPM_Institution_Create::handle_tick( $batch_id );

ck( 'the cron path creates the row', count( $GLOBALS['created'] ), 1 );
ck( 'and finishes the batch', state_of( $batch_id ), WPCPM_Institution_Import::STATE_DONE );

$asked = array();
foreach ( $GLOBALS['calls'] as $call ) { if ( 'decide' === $call[0] ) { $asked[] = $call[2]; } }
ck( 'having asked the policy about the account that confirmed', $asked, array( 42 ) );
// Nobody is emailed by an import. The student hears from the program when a mentor is
// assigned, and gets their login when their account is made.
ck( 'and the created student is only waiting for a mentor', $GLOBALS['requests'][0][0], 'add' );

echo "\n=== No call, anywhere in this run, could make an orphan ===\n";

// **A manager import with no institution would otherwise create a silent orphan per row**:
// a Students record linked to nothing, which no roster shows, no fence sees and nobody finds
// again except by reading the whole table. Asserted over every call the whole suite made,
// rather than in the one scenario that was thinking about it.
$orphans = 0;

foreach ( $GLOBALS['all'] as $fields ) {
	$link = isset( $fields['Educational Institutions'] ) ? $fields['Educational Institutions'] : null;

	if ( ! is_array( $link ) || empty( $link ) || '' === trim( (string) $link[0] ) ) {
		++$orphans;
	}
}

ck( 'every create carried an institution', $orphans, 0 );
ck( 'and there were creates to check', count( $GLOBALS['all'] ) > 0, true );

echo "\n=== This module writes to one table ===\n";

$source = file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-create.php' );

/**
 * The module with its comments removed.
 *
 * Scanned instead of the raw text, because the comments name the things the module does not
 * do in order to explain why. Reading the raw source made "nothing here sends mail" fail on
 * the sentence saying no email is sent now, which is the assertion punishing the
 * documentation for being specific.
 */
$code = '';

foreach ( token_get_all( $source ) as $token ) {
	if ( is_array( $token ) && in_array( $token[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) {
		// Below PHP 8.0 a line comment's token holds its line's end: keep it, so no two lines join.
		$code .= "\n" === substr( $token[1], -1 ) ? "\n" : '';
		continue;
	}

	$code .= is_array( $token ) ? $token[1] : $token;
}

// The Students table and nothing else. The reports row and the feedback row are made by the
// Airtable automation when a mentor is assigned, and pre-creating either is how a second
// report row appears against one student.
ck( 'nothing is written to the reports table', false !== strpos( $code, 'reports_table' ), false );
ck( 'nothing here updates an existing record', false !== strpos( $code, 'update_records' ), false );
// No email goes out from an import. The student hears from the program when a mentor is
// assigned, and gets their login when their account is made.
ck( 'nothing here sends mail', false !== strpos( $code, 'wp_mail' ), false );
// Who is asking is settled before this file is reached; a superglobal in here would be a
// second answer to that question, in the half that has no business asking it.
foreach ( array( '$_POST', '$_GET', '$_FILES' ) as $forbidden ) {
	ck( sprintf( 'no %s anywhere in it', $forbidden ), false !== strpos( $code, $forbidden ), false );
}

// Never in this project, chat, code or comment alike.
foreach ( array( 'module' => $source, 'suite' => file_get_contents( __FILE__ ) ) as $what => $text ) {
	ck( sprintf( 'no dash but the plain hyphen in the %s', $what ), preg_match( '/[\x{2013}\x{2014}]/u', $text ), 0 );
}

echo "\n=== The institution gate reaches institution create too (decision 10) ===\n";

// The batch is read back out of storage here, so a track whose automation item was unticked
// between staging and creating is refused at the write rather than putting students on a track
// that generates no report rows.
WPCPM_Institutions::$gated = array( WPCPM_Program::STATUS_150H );

ck( 'a batch whose program is gated creates nothing',
    WPCPM_Institution_Create::fields_for( $batch, $batch['rows'][0], 0 ),
    array() );

WPCPM_Institutions::$gated = array();

ck( 'and the same batch creates once the item is ticked again',
    array() !== WPCPM_Institution_Create::fields_for( $batch, $batch['rows'][0], 0 ),
    true );

echo "\n=== A name keeps its backslashes through a slice ===\n";

// Post meta unslashes what it is handed, as core's does, and the rows are written back after each
// one is created: a name keeps a backslash only when every write of the rows is a slashed copy.
fresh();
$typed_name = 'Anna C:\drafts, two \\\\ in a row, "Kowalska"';
$batch_id   = stage( $HERE, array( row( 2, $typed_name, 'anna@institution-3.example' ) ) );
WPCPM_Institution_Create::create_slice( $batch_id );
ck( 'the row was created', WPCPM_Institution_Create::state_of( rows_of( $batch_id )[0] ), 'created' );
ck( 'and keeps the name exactly as the file held it', rows_of( $batch_id )[0]['name'], $typed_name );


echo "\n=== With the setting off and nothing frozen, a batch is created as it always was ===\n";

/**
 * Everything a batch of three writes and asks on its way through two slices, with the batch's own number taken out:
 * the requests to the base, the calls of the agreement, the policy and the creates, each row as it ends, the roster's
 * inserts, the requests raised, the history rows, the continuation booked, and what each slice answered.
 *
 * @param int   $batch_id The batch.
 * @param array $slices   What each slice answered.
 * @return string
 */
function off_recording( $batch_id, array $slices ) {
	$rows = array();

	foreach ( rows_of( $batch_id ) as $row ) {
		$rows[] = array( WPCPM_Institution_Create::state_of( $row ), isset( $row['record_id'] ) ? $row['record_id'] : '', isset( $row['import_key'] ) ? $row['import_key'] : '', isset( $row['error'] ) ? $row['error'] : '', ! empty( $row['changed'] ) );
	}

	$answers = array();

	foreach ( $slices as $slice ) {
		$answers[] = array_intersect_key( $slice, array_flip( array( 'ok', 'problem', 'state', 'created', 'blocked', 'failed', 'remaining' ) ) );
	}

	return str_replace(
		(string) $batch_id,
		'B',
		json_encode(
			array(
				'queries'  => $GLOBALS['queries'],
				'calls'    => $GLOBALS['calls'],
				'created'  => $GLOBALS['created'],
				'rows'     => $rows,
				'state'    => state_of( $batch_id ),
				'roster'   => $GLOBALS['inserted'],
				'requests' => $GLOBALS['requests'],
				'audit'    => $GLOBALS['audit'],
				'cron'     => array_keys( $GLOBALS['cron'] ),
				'answers'  => $answers,
			)
		)
	);
}

fresh();
$batch_id = stage(
	$HERE,
	array(
		row( 2, 'Anna Kowalska', 'anna@institution-3.example' ),
		row( 3, 'Bartek Zielinski', 'bartek@institution-3.example' ),
		row( 4, 'Cecylia Nowak', 'cecylia@institution-3.example' ),
	)
);

$GLOBALS['refuse'] = array( 'bartek@institution-3.example' );
$GLOBALS['lose']   = array( 'cecylia@institution-3.example' );
$slices            = array();

try {
	$slices[] = WPCPM_Institution_Create::create_slice( $batch_id );
} catch ( Lost $e ) {
	$slices[] = array( 'lost' => $e->getMessage() );
}

$GLOBALS['refuse'] = array();
$GLOBALS['lose']   = array();
update_option( 'wpcpm_import_lock_' . $HERE, time() - WPCPM_Institution_Create::LOCK_TIMEOUT - 1 );
$slices[] = WPCPM_Institution_Create::create_slice( $batch_id );

// Taken on the code before the site could keep the record, and pinned here whole.
$off_pinned = <<<'PINNED'
{"queries":["in:Email:anna@institution-3.example,bartek@institution-3.example,cecylia@institution-3.example","in:Email:anna@institution-3.example,bartek@institution-3.example,cecylia@institution-3.example","{Site import key} = 'imp-B-2'"],"calls":[["settled","recHERE0000000001"],["decide","recHERE0000000001",11],["create",1],["create",1],["create",1],["settled","recHERE0000000001"],["decide","recHERE0000000001",11]],"created":[{"Full Name":"Anna Kowalska","Email":"anna@institution-3.example","Status":"In Sensei","Educational Institutions":["recHERE0000000001"],"Start Date":"2026-09-07","Site import key":"imp-B-0"},{"Full Name":"Bartek Zielinski","Email":"bartek@institution-3.example","Status":"In Sensei","Educational Institutions":["recHERE0000000001"],"Start Date":"2026-09-07","Site import key":"imp-B-1"},{"Full Name":"Cecylia Nowak","Email":"cecylia@institution-3.example","Status":"In Sensei","Educational Institutions":["recHERE0000000001"],"Start Date":"2026-09-07","Site import key":"imp-B-2"}],"rows":[["created","rec00000000000001","imp-B-0","",false],["failed","","","INVALID_MULTIPLE_CHOICE_OPTIONS: Your field of study",false],["created","rec00000000000002","imp-B-2","",false]],"state":"done","roster":[["recHERE0000000001",{"record_id":"rec00000000000001","name":"Anna Kowalska","email":"anna@institution-3.example","email_key":"anna@institution-3.example","status":"In Sensei","institution":"recHERE0000000001","start":"2026-09-07","end":"","has_mentor":false,"username":"","field_of_study":"","tutor":"","import_key":"imp-B-0"}],["recHERE0000000001",{"record_id":"rec00000000000002","name":"Cecylia Nowak","email":"cecylia@institution-3.example","email_key":"cecylia@institution-3.example","status":"In Sensei","institution":"recHERE0000000001","start":"2026-09-07","end":"","has_mentor":false,"username":"","field_of_study":"","tutor":"","import_key":"imp-B-2"}]],"requests":[["add","recHERE0000000001","rec00000000000001",11,"member"],["add","recHERE0000000001","rec00000000000002",11,"member"]],"audit":[{"kind":"import_created","institution":"recHERE0000000001","subject":"batch-B","actor":11,"ground":"member","evidence":"live","message":"Import finished: 2 created, 0 blocked, 1 failed.","data":{"batch":B,"created":2,"blocked":0,"failed":1}}],"cron":[],"answers":[[],{"ok":true,"problem":"created","state":"done","created":2,"blocked":0,"failed":1,"remaining":0}]}
PINNED;

ck( 'a batch of three, one row refused and one answer lost, writes and asks exactly what it did', off_recording( $batch_id, $slices ), $off_pinned );
$request_posts = array_filter( $GLOBALS['posts'], static function ( $post ) { return 'wpcpm_inst_request' === $post->post_type; } );
ck( 'and asks for no request about the list, though a row of it failed: no request post, and no list on any', array( $GLOBALS['held_asked'], $request_posts, false !== strpos( json_encode( $GLOBALS['pmeta'] ), '_wpcpm_req_batch' ) ), array( array(), array(), false ) );
ck( 'and the list keeps no moment of its confirmation: with the setting off its meta are what they were', false !== strpos( json_encode( $GLOBALS['pmeta'] ), '_wpcpm_batch_confirmed_at' ), false );

echo "\n=== While the record is frozen for the move, no slice creates anything ===\n";

/** A request killed where it stood: not an exception any handler of the module would catch. */
class Killed extends Error {}

/** The freeze as the site keeps it, until an hour from now. */
function freeze_now() {
	$GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] = array(
		'since' => time() - 60,
		'until' => time() + HOUR_IN_SECONDS,
		'by'    => 0,
		'moved' => 0,
	);
}

/** The freeze lifted. */
function thaw() {
	freeze_new_request();
	unset( $GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] );
}

/** Whether the next unattended slice of a batch is booked. */
function tick_booked( $batch_id ) {
	return false !== wp_next_scheduled( WPCPM_Institution_Import::CRON_TICK, array( (int) $batch_id ) );
}

fresh();
$GLOBALS['clients'] = array();
$batch_id           = stage( $HERE, array( row( 2, 'Anna Kowalska', 'anna@institution-3.example' ), row( 3, 'Bartek Zielinski', 'bartek@institution-3.example' ) ) );
freeze_now();
$frozen_staged = WPCPM_Institution_Create::create_slice( $batch_id );
ck(
	'frozen, a staged batch answers frozen: nothing created, nothing asked of the base, no lock taken, still staged, and no tick booked for it',
	array( $frozen_staged['problem'], count( $GLOBALS['created'] ), $GLOBALS['queries'], get_option( 'wpcpm_import_lock_' . $HERE ), state_of( $batch_id ), tick_booked( $batch_id ) ),
	array( 'frozen', 0, array(), false, WPCPM_Institution_Import::STATE_STAGED, false )
);

// A batch the freeze meets part way: the row being created when it began is made, and the slice stops there.
thaw();
$GLOBALS['on_create'] = function ( $n ) { if ( 0 === $n ) { freeze_now(); } };
$met                  = WPCPM_Institution_Create::create_slice( $batch_id );
$GLOBALS['on_create'] = null;
ck(
	'a slice the freeze begins under stops after the row in hand: frozen, one created, one waiting, the batch still being created and its next tick booked',
	array( $met['problem'], row_states( $batch_id ), state_of( $batch_id ), tick_booked( $batch_id ) ),
	array( 'frozen', array( 'created', 'pending' ), WPCPM_Institution_Import::STATE_CREATING, true )
);

$GLOBALS['cron']    = array();
$GLOBALS['queries'] = array();
$made               = count( $GLOBALS['created'] );
$waiting            = WPCPM_Institution_Create::create_slice( $batch_id );
ck(
	'the next tick under the freeze creates nothing, asks nothing, takes no lock and books the tick after it: the batch waits and is never parked',
	array( $waiting['problem'], count( $GLOBALS['created'] ) - $made, $GLOBALS['queries'], get_option( 'wpcpm_import_lock_' . $HERE ), state_of( $batch_id ), tick_booked( $batch_id ) ),
	array( 'frozen', 0, array(), false, WPCPM_Institution_Import::STATE_CREATING, true )
);

thaw();
$after_thaw = WPCPM_Institution_Create::create_slice( $batch_id );
ck( 'once the freeze is lifted the batch goes on and finishes', array( $after_thaw['problem'], row_states( $batch_id ), state_of( $batch_id ) ), array( 'created', array( 'created', 'created' ), WPCPM_Institution_Import::STATE_DONE ) );

echo "\n=== Once the site keeps the record, a school's list makes enrollments ===\n";

$SCHOOL = 'recSCH00000000001';
$ELSE   = 'recSCH00000000002';
$TRACK  = WPCPM_Tracks::live()[ WPCPM_Program::STATUS_150H ]['key'];

/** The record's world: the mode on, the record empty, nothing recorded. */
function site_world() {
	fresh();
	thaw();
	WPCPM_People::$site               = true;
	WPCPM_Enrollments::$records       = array();
	WPCPM_Enrollments::$inserts       = array();
	WPCPM_Enrollments::$refuse        = array();
	WPCPM_Enrollments::$during        = null;
	WPCPM_Enrollments::$after         = null;
	WPCPM_People_Keys::$throw         = false;
	WPCPM_People_Views::$entered      = 0;
	WPCPM_Mentor_Records::$rows       = array();
	$GLOBALS['accounts']              = array();
	$GLOBALS['reg_held']              = array();
	$GLOBALS['clients']               = array();
}

/** One enrollment already in the record. */
function site_enr( array $fields ) {
	$id                                = ++WPCPM_Enrollments::$next;
	WPCPM_Enrollments::$records[ $id ] = array_merge(
		array(
			'key'          => sprintf( 'enrHAVE%010d', $id ),
			'user_id'      => 0,
			'name'         => 'Invented Person',
			'email'        => '',
			'username'     => '',
			'state'        => 'enrolled',
			'institution'  => '',
			'start'        => '2026-09-07',
			'registration' => array(),
			'airtable'     => array(),
			'removed'      => false,
			'post_id'      => $id,
		),
		$fields
	);
	return $id;
}

/** What each insert was asked to make, by the fields a reader compares. */
function inserted_fields() {
	$out = array();
	foreach ( WPCPM_Enrollments::$inserts as $insert ) {
		$out[] = $insert['fields'];
	}
	return $out;
}

/** The addresses inserted, in order. */
function inserted_addresses() {
	return array_map(
		static function ( $insert ) {
			return $insert['fields']['email'];
		},
		WPCPM_Enrollments::$inserts
	);
}

site_world();
$names    = array( 'Źdźbło Łąkowe', 'Pădure Înaltă', 'الواحة الخضراء', '架空 花子' );
$four     = array();
foreach ( $names as $i => $name ) {
	$four[] = row( $i + 2, $name, 'student' . ( $i + 1 ) . '@example.edu', array( 'held' => false ) );
}
$four[0]  = array_merge( $four[0], array( 'handle' => 'student-one', 'profile' => 'https://profiles.wordpress.org/student-one/', 'tutor' => 'Invented Tutor', 'field_of_study' => 'Technology & Engineering' ) );
$batch_id = stage( $SCHOOL, $four, array( 'end' => '2027-02-07' ) );
$out      = WPCPM_Institution_Create::create_slice( $batch_id );
$fields   = inserted_fields();

ck( 'four rows, four inserts', count( WPCPM_Enrollments::$inserts ), 4 );
ck(
	'each at Enrolled, held by no account, at the batch\'s school, on the live track of the batch\'s program, with its dates and no mentor',
	array_map(
		static function ( $f ) {
			return array( $f['state'], $f['user_id'], $f['institution'], $f['track'], $f['start'], $f['end'], array_key_exists( 'mentor', $f ) );
		},
		$fields
	),
	array_fill( 0, 4, array( 'enrolled', 0, $SCHOOL, $TRACK, '2026-09-07', '2027-02-07', false ) )
);
ck(
	'made by the school\'s import, for the account that confirmed, on the ground the slice was allowed on',
	array_map(
		static function ( $insert ) {
			return array( $insert['source'], $insert['actor'], $insert['ground'] );
		},
		WPCPM_Enrollments::$inserts
	),
	array_fill( 0, 4, array( 'import', 11, 'member' ) )
);
ck( 'the four names are stored byte for byte', array_map( static function ( $f ) { return $f['name']; }, $fields ), $names );
ck( 'each address is the lowercased key', inserted_addresses(), array( 'student1@example.edu', 'student2@example.edu', 'student3@example.edu', 'student4@example.edu' ) );
ck(
	'a row\'s WordPress.org username is passed as the check canonicalized it, its tutor as a tutor by name, its field of study as the record keeps a registration\'s answer',
	array( $fields[0]['username'], $fields[0]['tutor'], $fields[0]['registration'] ),
	array( 'student-one', array( 'name' => 'Invented Tutor', 'email' => '', 'official' => array() ), array( 'Your field of study' => 'Technology & Engineering' ) )
);
ck( 'and a row with none of the three gives none of them', array( isset( $fields[1]['username'] ), isset( $fields[1]['tutor'] ), isset( $fields[1]['registration'] ) ), array( false, false, false ) );

$written_first = array();
foreach ( WPCPM_Enrollments::$inserts as $i => $insert ) {
	$seen            = $insert['rows'][ $batch_id ][ $i ];
	$written_first[] = array( $seen['enrollment'] === $insert['fields']['key'], $seen['state'] );
}
ck( 'each key is written into its batch row, the row creating, before its insert is asked (the rows as stored when each insert ran)', $written_first, array_fill( 0, 4, array( true, 'creating' ) ) );
ck( 'every key is a key the site minted, and no two alike', array( count( array_unique( array_map( static function ( $f ) { return $f['key']; }, $fields ) ) ), count( array_filter( $fields, static function ( $f ) { return WPCPM_People_Keys::is_site_key( $f['key'] ); } ) ) ), array( 4, 4 ) );
ck(
	'each row is created with its enrollment\'s key as its record',
	array_map(
		static function ( $row ) {
			return array( WPCPM_Institution_Create::state_of( $row ), $row['record_id'] === $row['enrollment'], WPCPM_Institution_Create::record_of( $row ) === $row['enrollment'] );
		},
		rows_of( $batch_id )
	),
	array_fill( 0, 4, array( 'created', true, true ) )
);
ck(
	'no Airtable client is built and no request made; no roster row is written (the enrollment\'s own listeners do that), and a mentor is asked for each student by the enrollment\'s key, as the account that confirmed, on the slice\'s ground',
	array( $GLOBALS['clients'], $GLOBALS['queries'], count( $GLOBALS['created'] ), $GLOBALS['inserted'], $GLOBALS['requests'] ),
	array(
		array(),
		array(),
		0,
		array(),
		array_map(
			static function ( $f ) use ( $SCHOOL ) {
				return array( 'add', $SCHOOL, $f['key'], 11, 'member' );
			},
			$fields
		),
	)
);
ck( 'and a list whose every row was enrolled asks for no request about the list', $GLOBALS['held_asked'], array() );
ck( 'the batch is done, and its slice ran its inserts inside one rebuild of the views', array( $out['problem'], state_of( $batch_id ), WPCPM_People_Views::$entered ), array( 'created', WPCPM_Institution_Import::STATE_DONE, 1 ) );
$finished = end( $GLOBALS['audit'] );
ck(
	'the history row says what the import made, in the record\'s words',
	array( $finished['kind'], $finished['message'], $finished['data'] ),
	array( WPCPM_Institution_Create::LOG_CREATED, 'Import finished: 4 created, 0 held, 0 failed.', array( 'batch' => $batch_id, 'created' => 4, 'held' => 0, 'failed' => 0, 'held_rows' => array() ) )
);

echo "\n=== A retry never makes a student twice ===\n";

site_world();
$batch_id = stage( $SCHOOL, array( row( 2, 'Invented Made', 'made@example.edu' ), row( 3, 'Invented Unmade', 'unmade@example.edu' ) ) );
$rows     = rows_of( $batch_id );
$made_id  = site_enr( array( 'key' => 'enrKEPT0000000001', 'email' => 'made@example.edu', 'institution' => $SCHOOL, 'name' => 'Invented Made' ) );
$rows[0]  = array_merge( $rows[0], array( 'state' => 'creating', 'record_id' => '', 'enrollment' => 'enrKEPT0000000001' ) );
$rows[1]  = array_merge( $rows[1], array( 'state' => 'creating', 'record_id' => '', 'enrollment' => 'enrKEPT0000000002' ) );
update_post_meta( $batch_id, WPCPM_Institution_Import::META_ROWS, $rows );
update_post_meta( $batch_id, WPCPM_Institution_Import::META_STATE, WPCPM_Institution_Import::STATE_CREATING );
WPCPM_Institution_Create::create_slice( $batch_id );
ck( 'a row left creating whose key a post holds is stamped with that key, and no insert is asked for it', array( rows_of( $batch_id )[0]['state'], rows_of( $batch_id )[0]['record_id'], in_array( 'made@example.edu', inserted_addresses(), true ) ), array( 'created', 'enrKEPT0000000001', false ) );
ck( 'a row left creating whose key no post holds is inserted once, under the same key', array( inserted_addresses(), WPCPM_Enrollments::$inserts[0]['fields']['key'], rows_of( $batch_id )[1]['record_id'] ), array( array( 'unmade@example.edu' ), 'enrKEPT0000000002', 'enrKEPT0000000002' ) );
ck( 'a mentor is asked for each, by its key, once', $GLOBALS['requests'], array( array( 'add', $SCHOOL, 'enrKEPT0000000001', 11, 'member' ), array( 'add', $SCHOOL, 'enrKEPT0000000002', 11, 'member' ) ) );

// A key whose enrollment was removed since: the row made it, and the removal is an Administrator's and not the
// import's to undo. The row is created under that key; nothing is inserted and no key is minted.
site_world();
$batch_id = stage( $SCHOOL, array( row( 2, 'Invented Removed', 'removed@example.edu' ) ) );
$rows     = rows_of( $batch_id );
site_enr( array( 'key' => 'enrGONE0000000001', 'email' => 'removed@example.edu', 'institution' => $SCHOOL, 'removed' => true ) );
$rows[0] = array_merge( $rows[0], array( 'state' => 'creating', 'record_id' => '', 'enrollment' => 'enrGONE0000000001' ) );
update_post_meta( $batch_id, WPCPM_Institution_Import::META_ROWS, $rows );
update_post_meta( $batch_id, WPCPM_Institution_Import::META_STATE, WPCPM_Institution_Import::STATE_CREATING );
$minted = WPCPM_People_Keys::$minted;
WPCPM_Institution_Create::create_slice( $batch_id );
ck( 'a kept key held only by a removed enrollment means the row was made: created under that key, nothing inserted, no key minted', array( count( WPCPM_Enrollments::$inserts ), rows_of( $batch_id )[0]['state'], rows_of( $batch_id )[0]['record_id'], WPCPM_People_Keys::$minted - $minted ), array( 0, 'created', 'enrGONE0000000001', 0 ) );
ck( 'and nobody is asked for a mentor for a removed enrollment', $GLOBALS['requests'], array() );

/** The live and the removed enrollments at an address. */
function live_and_removed( $email ) {
	$out = array( 0, 0 );
	foreach ( WPCPM_Enrollments::$records as $record ) {
		if ( $record['email'] === $email ) {
			++$out[ empty( $record['removed'] ) ? 0 : 1 ];
		}
	}
	return $out;
}

// Made, the request killed as the store announces it, the enrollment removed by an Administrator, then the retry.
site_world();
$batch_id                 = stage( $SCHOOL, array( row( 2, 'Invented Undone', 'undone@example.edu' ) ) );
WPCPM_Enrollments::$after = static function ( $f ) { WPCPM_Enrollments::$after = null; throw new Killed(); };
try {
	WPCPM_Institution_Create::create_slice( $batch_id );
} catch ( Killed $e ) {
	unset( $e );
}
update_option( 'wpcpm_import_lock_' . $SCHOOL, time() - WPCPM_Institution_Create::LOCK_TIMEOUT - 1 );
$first_key = rows_of( $batch_id )[0]['enrollment'];
foreach ( WPCPM_Enrollments::$records as $id => $record ) {
	WPCPM_Enrollments::$records[ $id ]['removed'] = true;
}
WPCPM_Institution_Create::create_slice( $batch_id );
ck( 'made, killed, removed by an Administrator, retried: one removed enrollment at the address and no live one, the row created under its first key', array( live_and_removed( 'undone@example.edu' ), count( WPCPM_Enrollments::$inserts ), rows_of( $batch_id )[0]['state'], rows_of( $batch_id )[0]['record_id'] ), array( array( 0, 1 ), 1, 'created', $first_key ) );

// The store answers that the key is held, by an enrollment removed in the moment between the look and the insert.
site_world();
$batch_id                  = stage( $SCHOOL, array( row( 2, 'Invented Raced Away', 'raced-away@example.edu' ) ) );
WPCPM_Enrollments::$during = static function ( $f ) use ( $SCHOOL ) { WPCPM_Enrollments::$during = null; site_enr( array( 'key' => $f['key'], 'email' => $f['email'], 'institution' => $SCHOOL, 'removed' => true ) ); };
WPCPM_Institution_Create::create_slice( $batch_id );
ck( 'an insert refused because a removed enrollment holds the key: the row is created under it, and no live enrollment made', array( rows_of( $batch_id )[0]['state'], rows_of( $batch_id )[0]['record_id'] === rows_of( $batch_id )[0]['enrollment'], live_and_removed( 'raced-away@example.edu' ), count( WPCPM_Enrollments::$inserts ), WPCPM_Institution_Create::remaining( rows_of( $batch_id ) ) ), array( 'created', true, array( 0, 1 ), 1, 0 ) );

// No key can be made: the row stays as it was, and the slice stops to be tried again.
site_world();
$batch_id                 = stage( $SCHOOL, array( row( 2, 'Invented Keyless', 'keyless@example.edu' ) ) );
WPCPM_People_Keys::$throw = true;
$keyless                  = WPCPM_Institution_Create::create_slice( $batch_id );
WPCPM_People_Keys::$throw = false;
ck( 'a key that cannot be minted leaves the row pending with no key, inserts nothing, and books the next tick', array( row_states( $batch_id ), rows_of( $batch_id )[0]['enrollment'] ?? '', count( WPCPM_Enrollments::$inserts ), state_of( $batch_id ), tick_booked( $batch_id ) ), array( array( 'pending' ), '', 0, WPCPM_Institution_Import::STATE_CREATING, true ) );
ck( 'and the next slice makes it', array( WPCPM_Institution_Create::create_slice( $batch_id )['problem'], row_states( $batch_id ), count( WPCPM_Enrollments::$inserts ) ), array( 'created', array( 'created' ), 1 ) );

echo "\n=== Every point a slice can die at ===\n";

/** Run a slice that may be killed, and let its lock go as the timeout would. */
function slice_killed( $batch_id ) {
	global $SCHOOL;
	try {
		WPCPM_Institution_Create::create_slice( $batch_id );
		$died = false;
	} catch ( Killed $e ) {
		$died = true;
	}
	update_option( 'wpcpm_import_lock_' . $SCHOOL, time() - WPCPM_Institution_Create::LOCK_TIMEOUT - 1 );
	return $died;
}

/** A batch of three for the school, made fresh. */
function three_for_school() {
	global $SCHOOL;
	return stage( $SCHOOL, array( row( 2, 'Invented One', 'one@example.edu' ), row( 3, 'Invented Two', 'two@example.edu' ), row( 4, 'Invented Three', 'three@example.edu' ) ) );
}

/** The record's enrollments by address, counted. */
function made_per_address() {
	$out = array();
	foreach ( WPCPM_Enrollments::$records as $record ) {
		$out[ $record['email'] ] = ( $out[ $record['email'] ] ?? 0 ) + 1;
	}
	ksort( $out );
	return $out;
}

$whole = array( 'one@example.edu' => 1, 'three@example.edu' => 1, 'two@example.edu' => 1 );

// Between the key and the insert (and inside the insert, before the store wrote: a post the store half wrote has no
// key and is taken up by the next insert of that key).
site_world();
$batch_id                  = three_for_school();
WPCPM_Enrollments::$during = static function ( $f ) { if ( 'two@example.edu' === $f['email'] ) { WPCPM_Enrollments::$during = null; throw new Killed(); } };
$died                      = slice_killed( $batch_id );
$kept_key                  = rows_of( $batch_id )[1]['enrollment'];
ck( 'killed between the key and the insert: the row says creating and keeps its key', array( $died, row_states( $batch_id ), '' !== $kept_key ), array( true, array( 'created', 'creating', 'pending' ), true ) );
WPCPM_Institution_Create::create_slice( $batch_id );
ck( 'and the next slice makes it under the same key, once, and every student once', array( WPCPM_Enrollments::$inserts[2]['fields']['key'], row_states( $batch_id ), made_per_address() ), array( $kept_key, array( 'created', 'created', 'created' ), $whole ) );

// Between the insert and the row's stamp.
site_world();
$batch_id                 = three_for_school();
WPCPM_Enrollments::$after = static function ( $f ) { if ( 'two@example.edu' === $f['email'] ) { WPCPM_Enrollments::$after = null; throw new Killed(); } };
slice_killed( $batch_id );
$asked = count( WPCPM_Enrollments::$inserts );
WPCPM_Institution_Create::create_slice( $batch_id );
ck( 'killed between the insert and the stamp: the next slice finds the key held and stamps it, asking one insert more (the third row\'s) and making nobody twice', array( count( WPCPM_Enrollments::$inserts ) - $asked, row_states( $batch_id ), made_per_address() ), array( 1, array( 'created', 'created', 'created' ), $whole ) );

// Before the key is saved: the mint is where a key is made, and a request killed there saved nothing.
site_world();
$batch_id = three_for_school();
WPCPM_Enrollments::$after = static function ( $f ) { if ( 'one@example.edu' === $f['email'] ) { WPCPM_Enrollments::$after = null; WPCPM_People_Keys::$throw = true; } };
WPCPM_Institution_Create::create_slice( $batch_id );
WPCPM_People_Keys::$throw = false;
ck( 'with no key made for the second row, it is left pending with no key and nothing more is inserted', array( row_states( $batch_id ), rows_of( $batch_id )[1]['enrollment'] ?? '', count( WPCPM_Enrollments::$inserts ) ), array( array( 'created', 'pending', 'pending' ), '', 1 ) );
WPCPM_Institution_Create::create_slice( $batch_id );
ck( 'and the next slice makes the other two, each once', array( row_states( $batch_id ), made_per_address() ), array( array( 'created', 'created', 'created' ), $whole ) );

// Between two rows: the first stamped and saved, the request killed as the second is begun (the lock's heartbeat is
// the first thing each row does).
site_world();
$batch_id             = three_for_school();
$GLOBALS['between']   = 0;
$GLOBALS['on_option'] = static function ( $name ) use ( $SCHOOL ) { if ( 'wpcpm_import_lock_' . $SCHOOL === $name && 2 === ++$GLOBALS['between'] ) { $GLOBALS['on_option'] = null; throw new Killed(); } };
$died                 = slice_killed( $batch_id );
$at_death             = row_states( $batch_id );
WPCPM_Institution_Create::create_slice( $batch_id );
ck( 'killed between two rows: the first stamped, the second untouched', array( $died, $at_death, rows_of( $batch_id )[0]['record_id'] === WPCPM_Enrollments::$inserts[0]['fields']['key'] ), array( true, array( 'created', 'pending', 'pending' ), true ) );
ck( 'and the next slice does not ask the stamped row again, and every student is made once', array( count( array_filter( inserted_addresses(), static function ( $a ) { return 'one@example.edu' === $a; } ) ), made_per_address() ), array( 1, $whole ) );

// Before the batch's own state is saved: every row stamped, the batch still creating and its history row unwritten.
site_world();
$batch_id = three_for_school();
WPCPM_Institution_Create::create_slice( $batch_id );
update_post_meta( $batch_id, WPCPM_Institution_Import::META_STATE, WPCPM_Institution_Import::STATE_CREATING );
$GLOBALS['audit'] = array();
$asked            = count( WPCPM_Enrollments::$inserts );
$late             = WPCPM_Institution_Create::create_slice( $batch_id );
ck( 'killed before the batch was marked done: the next slice inserts nothing and finishes it, with its one history row', array( count( WPCPM_Enrollments::$inserts ) - $asked, $late['problem'], state_of( $batch_id ), count( $GLOBALS['audit'] ) ), array( 0, 'created', WPCPM_Institution_Import::STATE_DONE, 1 ) );

// A tick and a press of Continue at the same moment: the one that comes second meets the school's lock.
site_world();
$batch_id                  = three_for_school();
$GLOBALS['second']         = null;
WPCPM_Enrollments::$during = static function ( $f ) use ( $batch_id ) { if ( null === $GLOBALS['second'] ) { $GLOBALS['second'] = WPCPM_Institution_Create::create_slice( $batch_id ); } };
WPCPM_Institution_Create::create_slice( $batch_id );
WPCPM_Enrollments::$during = null;
ck( 'a second slice started while the first is inserting is refused by the school\'s lock and inserts nothing; every student once', array( $GLOBALS['second']['problem'], count( WPCPM_Enrollments::$inserts ), made_per_address() ), array( 'locked', 3, $whole ) );

// Somebody else changing the same person at that moment: the row waits, and the slice stops to be tried again.
site_world();
$batch_id                                       = three_for_school();
WPCPM_Enrollments::$refuse['two@example.edu'] = 'wpcpm_person_locked';
$locked                                         = WPCPM_Institution_Create::create_slice( $batch_id );
unset( WPCPM_Enrollments::$refuse['two@example.edu'] );
ck( 'a person\'s lock held elsewhere leaves the row creating with its key, stops the slice, and books the next tick', array( row_states( $batch_id ), '' !== rows_of( $batch_id )[1]['enrollment'], tick_booked( $batch_id ), $locked['remaining'] ), array( array( 'created', 'creating', 'pending' ), true, true, 2 ) );
WPCPM_Institution_Create::create_slice( $batch_id );
ck( 'and the next slice makes it, and every student once', array( row_states( $batch_id ), made_per_address() ), array( array( 'created', 'created', 'created' ), $whole ) );

echo "\n=== A row known elsewhere is held, and enrolled nowhere ===\n";

site_world();
$batch_id = stage(
	$SCHOOL,
	array(
		row( 2, 'Invented Staged', 'staged@example.edu', array( 'held' => true, 'manager_reason' => 'mentor record' ) ),
		row( 3, 'Invented Since', 'since@example.edu', array( 'held' => false ) ),
		row( 4, 'Invented Free', 'free@example.edu', array( 'held' => false ) ),
		row( 5, 'Invented Also', 'also@example.edu', array( 'held' => false ) ),
	)
);
// Since the check: the address gained a current enrollment at another school.
site_enr( array( 'email' => 'since@example.edu', 'institution' => $ELSE ) );
$held_out = WPCPM_Institution_Create::create_slice( $batch_id );
$rows     = rows_of( $batch_id );
ck( 'neither the staged held row nor the one the check holds now is inserted', inserted_addresses(), array( 'free@example.edu', 'also@example.edu' ) );
ck( 'both are held, neither marked as checked again', array( row_states( $batch_id ), ! empty( $rows[0]['changed'] ), ! empty( $rows[1]['changed'] ) ), array( array( 'held', 'held', 'created', 'created' ), false, false ) );
ck( 'each keeps its line, name, address and reason in the batch, for an Administrator', array( array( $rows[0]['line'], $rows[0]['name'], $rows[0]['email_key'], $rows[0]['manager_reason'] ), array( $rows[1]['line'], $rows[1]['name'], $rows[1]['email_key'], $rows[1]['manager_reason'] ) ), array( array( 2, 'Invented Staged', 'staged@example.edu', 'mentor record' ), array( 3, 'Invented Since', 'since@example.edu', 'enrollment elsewhere' ) ) );
ck( 'the slice answers the two held apart from the blocked and the failed', array( $held_out['created'], $held_out['held'], $held_out['blocked'], $held_out['failed'] ), array( 2, 2, 0, 0 ) );
ck( 'the member\'s day of held rows counts both, against the account that confirmed', WPCPM_Institution_Import::held_used_by( 11 ), 2 );
$finished = end( $GLOBALS['audit'] );
ck( 'the history row counts them', array( $finished['message'], $finished['data']['held'], $finished['data']['held_rows'] ), array( 'Import finished: 2 created, 2 held, 0 failed.', 2, array( array( 'line' => 2, 'reason' => 'mentor record' ), array( 'line' => 3, 'reason' => 'enrollment elsewhere' ) ) ) );
$history_text = json_encode( $GLOBALS['audit'] );
ck( 'and holds no name and no address of the list', array( false !== strpos( $history_text, 'Invented' ), false !== strpos( $history_text, 'example.edu' ) ), array( false, false ) );
$said_two = WPCPM_Institution_Import_Form::outcome_sentence( 'created', array( 'created' => 2, 'blocked' => 0, 'failed' => 0, 'held' => 2 ) );
$said_one = WPCPM_Institution_Import_Form::outcome_sentence( 'created', array( 'created' => 2, 'blocked' => 0, 'failed' => 0, 'held' => 1 ) );
ck( 'the summary says it in one sentence after today\'s line', $said_two, 'Done: 2 students created, 0 blocked, 0 failed. Nobody has been emailed. 2 students were not enrolled from here. An Administrator has been told and will write to you.' );
ck( 'and in the singular for one', $said_one, 'Done: 2 students created, 0 blocked, 0 failed. Nobody has been emailed. 1 student was not enrolled from here. An Administrator has been told and will write to you.' );
ck( 'with none held, today\'s line alone', WPCPM_Institution_Import_Form::outcome_sentence( 'created', array( 'created' => 2, 'blocked' => 0, 'failed' => 0 ) ), 'Done: 2 students created, 0 blocked, 0 failed. Nobody has been emailed.' );

// A held row whose name resembles a name on this roster is warned of the resemblance and held all the same, at the
// preview and at the slice alike.
site_world();
site_enr( array( 'email' => 'here-same@example.edu', 'institution' => $SCHOOL, 'name' => 'Pădure Înaltă' ) );
site_enr( array( 'email' => 'near-since@example.edu', 'institution' => $ELSE ) );
$batch_id = stage(
	$SCHOOL,
	array(
		row( 2, 'Pădure Înaltă', 'near-staged@example.edu', array( 'verdict' => WPCPM_Institution_Import::NEAR_NAME, 'detail' => array( 'near' => 'Pădure Înaltă' ), 'held' => true, 'manager_reason' => 'registration' ) ),
		row( 3, 'Pădure Înaltă', 'near-since@example.edu', array( 'held' => false ) ),
	)
);
WPCPM_Institution_Create::create_slice( $batch_id );
ck( 'a resembling name held at the preview, and one held at the slice, are both held and neither inserted', array( row_states( $batch_id ), array_column( rows_of( $batch_id ), 'verdict' ), array_column( rows_of( $batch_id ), 'manager_reason' ), inserted_addresses() ), array( array( 'held', 'held' ), array( WPCPM_Institution_Import::NEAR_NAME, WPCPM_Institution_Import::NEAR_NAME ), array( 'registration', 'enrollment elsewhere' ), array() ) );

// An enrollment given to an account whose own address is another: the store's one-current rule reads the address's
// enrollments only, so it is the check at the slice that holds the row.
site_world();
$GLOBALS['accounts']['someone-else@example.org'] = 55;
site_enr( array( 'user_id' => 55, 'email' => 'given@example.edu', 'institution' => $ELSE ) );
$batch_id = stage( $SCHOOL, array( row( 2, 'Invented Given', 'given@example.edu', array( 'held' => false ) ) ) );
WPCPM_Institution_Create::create_slice( $batch_id );
ck( 'a student whose enrollment was given to an account with another address is held at the slice, and not enrolled again', array( inserted_addresses(), row_states( $batch_id ), rows_of( $batch_id )[0]['manager_reason'] ), array( array(), array( 'held' ), 'enrollment elsewhere' ) );

// The store answers that a current enrollment appeared in the moment between the check and the insert.
site_world();
$batch_id                                     = stage( $SCHOOL, array( row( 2, 'Invented Raced', 'raced@example.edu' ), row( 3, 'Invented Broken', 'broken@example.edu' ) ) );
WPCPM_Enrollments::$during                    = static function ( $f ) use ( $ELSE ) { if ( 'raced@example.edu' === $f['email'] ) { site_enr( array( 'email' => 'raced@example.edu', 'institution' => $ELSE ) ); } };
WPCPM_Enrollments::$refuse['broken@example.edu'] = 'wpcpm_enr_write';
$raced                                        = WPCPM_Institution_Create::create_slice( $batch_id );
$rows                                         = rows_of( $batch_id );
ck( 'a current enrollment found by the store at the insert holds the row, with the check\'s reason and no mark of a second check', array( row_states( $batch_id )[0], $rows[0]['manager_reason'], ! empty( $rows[0]['changed'] ) ), array( 'held', 'enrollment elsewhere', false ) );
ck( 'any other refusal fails the row in the site\'s sentence', array( row_states( $batch_id )[1], $rows[1]['error'] ), array( 'failed', 'The site could not enroll this student. An Administrator can see why.' ) );
ck( 'and the refusal\'s own words are in no field of any row', false !== strpos( json_encode( $rows ), 'The store said no' ), false );

// The same student on two schools' lists, confirmed at the same moment: one enrollment, the other row held.
site_world();
$here_batch                = stage( $SCHOOL, array( row( 2, 'Invented Twice', 'twice@example.edu' ) ) );
$else_batch                = stage( $ELSE, array( row( 2, 'Invented Twice', 'twice@example.edu' ) ) );
WPCPM_Enrollments::$during = static function ( $f ) use ( $else_batch ) { if ( null !== WPCPM_Enrollments::$during ) { WPCPM_Enrollments::$during = null; WPCPM_Institution_Create::create_slice( $else_batch ); } };
WPCPM_Institution_Create::create_slice( $here_batch );
ck( 'two schools at once: one enrollment of the student, and the other school\'s row held', array( made_per_address(), row_states( $here_batch ), row_states( $else_batch ) ), array( array( 'twice@example.edu' => 1 ), array( 'held' ), array( 'created' ) ) );

// A row the check now finds on this school's own roster is the school's to know: blocked and said as today.
site_world();
site_enr( array( 'email' => 'mine@example.edu', 'institution' => $SCHOOL, 'name' => 'Invented Mine' ) );
$batch_id = stage( $SCHOOL, array( row( 2, 'Invented Mine', 'mine@example.edu' ) ) );
WPCPM_Institution_Create::create_slice( $batch_id );
ck( 'a row that reached this school\'s roster since the check is blocked and marked checked again, as today', array( row_states( $batch_id ), ! empty( rows_of( $batch_id )[0]['changed'] ), rows_of( $batch_id )[0]['verdict'], count( WPCPM_Enrollments::$inserts ) ), array( array( 'blocked' ), true, WPCPM_Institution_Import::EXISTS_HERE, 0 ) );

echo "\n=== A list of sixty, in several slices ===\n";

site_world();
$sixty = array();
for ( $n = 1; $n <= 60; $n++ ) {
	$sixty[] = row( $n + 1, 'Invented Student ' . $n, sprintf( 'sixty%02d@example.edu', $n ), array( 'held' => false ) );
}
$sixty[9]  = array_merge( $sixty[9], array( 'held' => true, 'manager_reason' => 'account on this site' ) );
$sixty[29] = array_merge( $sixty[29], array( 'verdict' => WPCPM_Institution_Import::EXISTS_HERE, 'detail' => array( 'name' => 'Invented Student 30', 'status' => 'Enrolled', 'start' => '2026-09-07', 'record' => 'enrHAVE0000000030' ) ) );
$batch_id                                          = stage( $SCHOOL, $sixty );
WPCPM_Enrollments::$refuse['sixty20@example.edu'] = 'wpcpm_enr_write';
WPCPM_Enrollments::$during                         = static function () { usleep( 30000 ); };
$slices                                            = 0;
do {
	$GLOBALS['cron'] = array();
	$sixty_out       = WPCPM_Institution_Create::create_slice( $batch_id, 1 );
	++$slices;
} while ( 'progress' === $sixty_out['problem'] && $slices < 20 );
WPCPM_Enrollments::$during = null;
ck( 'it takes more than one slice', $slices > 1, true );
ck( 'and each slice\'s inserts ran inside one rebuild of the views: entered once a slice', WPCPM_People_Views::$entered, $slices );
ck( 'fifty-seven made, one held, one failed, one blocked as on the roster', array( $sixty_out['problem'], $sixty_out['created'], $sixty_out['held'], $sixty_out['failed'], $sixty_out['blocked'] ), array( 'created', 57, 1, 1, 1 ) );
ck( 'no student made twice and none asked twice', array( count( WPCPM_Enrollments::$records ), count( array_unique( inserted_addresses() ) ), count( inserted_addresses() ) ), array( 57, 58, 58 ) );
ck( 'the held row was never asked for', in_array( 'sixty10@example.edu', inserted_addresses(), true ), false );
ck( 'the member\'s day counts the one held row once', WPCPM_Institution_Import::held_used_by( 11 ), 1 );
ck( 'and the history row says so', end( $GLOBALS['audit'] )['message'], 'Import finished: 57 created, 1 held, 1 failed.' );

echo "\n=== A track that stopped being live ===\n";

site_world();
$batch_id = stage( $SCHOOL, array( row( 2, 'Invented Late', 'late@example.edu' ) ), array( 'status' => 'No Such Track' ) );
WPCPM_Institution_Create::create_slice( $batch_id );
ck( 'a batch whose program names no live track fails each row in its sentence and inserts nothing', array( row_states( $batch_id ), rows_of( $batch_id )[0]['error'], count( WPCPM_Enrollments::$inserts ), rows_of( $batch_id )[0]['enrollment'] ?? '' ), array( array( 'failed' ), 'This row\'s program is not a live track.', 0, '' ) );

echo "\n=== A batch begun before the switch and carried on after it ===\n";

// Before the switch: the first row is written to Airtable, the second is sent and its answer lost, the third waits.
site_world();
WPCPM_People::$site = false;
$batch_id           = stage( $HERE, array( row( 2, 'Invented Before', 'before@example.edu' ), row( 3, 'Invented Lost', 'lost@example.edu' ), row( 4, 'Invented After', 'after@example.edu' ) ) );
$GLOBALS['lose']    = array( 'lost@example.edu' );
try {
	WPCPM_Institution_Create::create_slice( $batch_id );
} catch ( Lost $e ) {
	unset( $e );
}
$GLOBALS['lose'] = array();
update_option( 'wpcpm_import_lock_' . $HERE, time() - WPCPM_Institution_Create::LOCK_TIMEOUT - 1 );
$before_switch = rows_of( $batch_id );

// The switch: the fill brought both Airtable rows into the record, each with the import key its Students row carries.
WPCPM_People::$site = true;
site_enr( array( 'key' => $before_switch[0]['record_id'], 'email' => 'before@example.edu', 'institution' => $HERE, 'registration' => array( 'Site import key' => 'imp-' . $batch_id . '-0' ) ) );
$lost_key = $GLOBALS['base'][1]['id'];
site_enr( array( 'key' => $lost_key, 'email' => 'lost@example.edu', 'institution' => $HERE, 'registration' => array( 'Site import key' => 'imp-' . $batch_id . '-1' ) ) );
$GLOBALS['clients'] = array();
$GLOBALS['queries'] = array();
$created_before     = count( $GLOBALS['created'] );
WPCPM_Institution_Create::create_slice( $batch_id );
ck( 'before the switch: one row written to Airtable, one sent and unanswered, one waiting', array( $before_switch[0]['state'], $before_switch[1]['state'], $before_switch[2]['state'] ), array( 'created', 'creating', 'pending' ) );
ck( 'after it: the written row stays created under its Airtable record, the unanswered one is found by its import key and stamped, the waiting one is enrolled on the site', array( row_states( $batch_id ), rows_of( $batch_id )[0]['record_id'], rows_of( $batch_id )[1]['record_id'], inserted_addresses() ), array( array( 'created', 'created', 'created' ), $before_switch[0]['record_id'], $lost_key, array( 'after@example.edu' ) ) );
ck( 'nobody is made in both places, and the slice after the switch asks Airtable nothing', array( made_per_address(), count( $GLOBALS['created'] ) - $created_before, $GLOBALS['queries'], $GLOBALS['clients'] ), array( array( 'after@example.edu' => 1, 'before@example.edu' => 1, 'lost@example.edu' => 1 ), 0, array(), array() ) );

// The unanswered create never reached Airtable: nothing in the record carries its key, so the row is checked again
// as one not yet made, and enrolled on the site.
site_world();
WPCPM_People::$site = false;
$batch_id           = stage( $HERE, array( row( 2, 'Invented Unsent', 'unsent@example.edu' ) ) );
$rows               = rows_of( $batch_id );
$rows[0]['state']   = 'creating';
update_post_meta( $batch_id, WPCPM_Institution_Import::META_ROWS, $rows );
update_post_meta( $batch_id, WPCPM_Institution_Import::META_STATE, WPCPM_Institution_Import::STATE_CREATING );
WPCPM_People::$site = true;
WPCPM_Institution_Create::create_slice( $batch_id );
ck( 'an unanswered create the record holds no trace of is checked again and enrolled on the site, once', array( row_states( $batch_id ), inserted_addresses() ), array( array( 'created' ), array( 'unsent@example.edu' ) ) );


echo "\n=== A row sent before the switch is this row's only by its own key, at this school ===\n";

/** A batch of one at the school, its row left creating with no key, as a create whose answer was lost. */
function sent_and_lost( $email ) {
	global $SCHOOL;
	$batch_id         = stage( $SCHOOL, array( row( 2, 'Invented Sent', $email ) ) );
	$rows             = rows_of( $batch_id );
	$rows[0]['state'] = 'creating';
	// Whole, as a row the first slice began: every begun row carries its record, empty until it is made.
	$rows[0]['record_id'] = '';
	update_post_meta( $batch_id, WPCPM_Institution_Import::META_ROWS, $rows );
	update_post_meta( $batch_id, WPCPM_Institution_Import::META_STATE, WPCPM_Institution_Import::STATE_CREATING );
	return $batch_id;
}

site_world();
$batch_id = sent_and_lost( 'sent-other@example.edu' );
site_enr( array( 'key' => 'enrOTHERKEY000001', 'email' => 'sent-other@example.edu', 'institution' => $ELSE, 'registration' => array( 'Site import key' => 'imp-999-0' ) ) );
site_enr( array( 'key' => 'enrTHEREKEY000001', 'email' => 'sent-other@example.edu', 'institution' => $ELSE, 'registration' => array( 'Site import key' => 'imp-' . $batch_id . '-0' ) ) );
WPCPM_Institution_Create::create_slice( $batch_id );
ck( 'an enrollment at another school carrying this row\'s import key is not this row\'s: the row is not stamped with it', rows_of( $batch_id )[0]['record_id'] !== 'enrTHEREKEY000001', true );
ck( 'the row is checked again as one not made: held, for the current enrollment its address holds elsewhere, with no record and nothing inserted', array( row_states( $batch_id ), rows_of( $batch_id )[0]['record_id'], WPCPM_Institution_Create::record_of( rows_of( $batch_id )[0] ), rows_of( $batch_id )[0]['manager_reason'], count( WPCPM_Enrollments::$inserts ) ), array( array( 'held' ), '', '', 'enrollment elsewhere', 0 ) );

site_world();
$batch_id = sent_and_lost( 'sent-here@example.edu' );
site_enr( array( 'key' => 'enrHEREKEY0000001', 'email' => 'sent-here@example.edu', 'institution' => $SCHOOL, 'registration' => array( 'Site import key' => 'imp-999-0' ) ) );
WPCPM_Institution_Create::create_slice( $batch_id );
ck( 'an enrollment at this school, at the row\'s address, carrying another import key is not this row\'s: the row is not stamped with it', rows_of( $batch_id )[0]['record_id'] !== 'enrHEREKEY0000001', true );
ck( 'the row is checked again as one not made: blocked as on this school\'s roster, with no record and nothing inserted', array( row_states( $batch_id ), rows_of( $batch_id )[0]['record_id'], WPCPM_Institution_Create::record_of( rows_of( $batch_id )[0] ), rows_of( $batch_id )[0]['verdict'], count( WPCPM_Enrollments::$inserts ) ), array( array( 'blocked' ), '', '', WPCPM_Institution_Import::EXISTS_HERE, 0 ) );

echo "\n=== A row left creating whose key no live post holds is judged again before its insert ===\n";

// Killed inside the insert, before the store wrote its key; meanwhile the address gains an account on the site.
site_world();
$batch_id                  = stage( $SCHOOL, array( row( 2, 'Invented Halfway', 'halfway@example.edu' ) ) );
WPCPM_Enrollments::$during = static function ( $f ) { WPCPM_Enrollments::$during = null; throw new Killed(); };
try {
	WPCPM_Institution_Create::create_slice( $batch_id );
} catch ( Killed $e ) {
	unset( $e );
}
update_option( 'wpcpm_import_lock_' . $SCHOOL, time() - WPCPM_Institution_Create::LOCK_TIMEOUT - 1 );
$GLOBALS['accounts']['halfway@example.edu'] = 77;
$asked                                      = count( WPCPM_Enrollments::$inserts );
WPCPM_Institution_Create::create_slice( $batch_id );
ck( 'the next slice holds the row as an account on this site, and enrolls nobody', array( row_states( $batch_id ), rows_of( $batch_id )[0]['manager_reason'], count( WPCPM_Enrollments::$inserts ) - $asked, count( WPCPM_Enrollments::$records ) ), array( array( 'held' ), 'account on this site', 0, 0 ) );

echo "\n=== A batch being created always has its next try booked ===\n";

/** How many ticks are booked for a batch. */
function ticks_for( $batch_id ) {
	return count( array_filter( array_keys( $GLOBALS['cron'] ), static function ( $k ) use ( $batch_id ) { return WPCPM_Institution_Import::CRON_TICK . ':' . json_encode( array( (int) $batch_id ) ) === $k; } ) );
}

fresh();
WPCPM_People::$site = false;
$batch_id           = stage( $HERE, array( row( 2, 'Anna Kowalska', 'anna@institution-3.example' ) ) );
update_post_meta( $batch_id, WPCPM_Institution_Import::META_STATE, WPCPM_Institution_Import::STATE_CREATING );
add_option( 'wpcpm_import_lock_' . $HERE, time() . ':deadbeef0000', '', false );
$met = WPCPM_Institution_Create::create_slice( $batch_id );
WPCPM_Institution_Create::create_slice( $batch_id );
ck( 'a tick that meets the lock on a batch being created books one tick, however often it is met', array( $met['problem'], ticks_for( $batch_id ), count( $GLOBALS['created'] ) ), array( 'locked', 1, 0 ) );
update_option( 'wpcpm_import_lock_' . $HERE, ( time() - WPCPM_Institution_Create::LOCK_TIMEOUT - 1 ) . ':deadbeef0000' );
$GLOBALS['cron'] = array();
WPCPM_Institution_Create::handle_tick( $batch_id );
ck( 'and once the lock is stale the next tick takes the batch up with no press', array( row_states( $batch_id ), state_of( $batch_id ) ), array( array( 'created' ), WPCPM_Institution_Import::STATE_DONE ) );

fresh();
$batch_id = stage( $HERE, array( row( 2, 'Anna Kowalska', 'anna@institution-3.example' ) ) );
add_option( 'wpcpm_import_lock_' . $HERE, time() . ':deadbeef0000', '', false );
$met = WPCPM_Institution_Create::create_slice( $batch_id );
ck( 'a staged batch that meets the lock books none: only a confirm starts one', array( $met['problem'], ticks_for( $batch_id ), state_of( $batch_id ) ), array( 'locked', 0, WPCPM_Institution_Import::STATE_STAGED ) );

echo "\n=== A wait on the site is not an Airtable outage ===\n";

site_world();
$batch_id                                            = stage( $SCHOOL, array( row( 2, 'Invented One', 'wait-one@example.edu' ), row( 3, 'Invented Two', 'wait-two@example.edu' ) ) );
WPCPM_Enrollments::$refuse['wait-two@example.edu'] = 'wpcpm_person_locked';
$waited                                              = WPCPM_Institution_Create::create_slice( $batch_id );
unset( WPCPM_Enrollments::$refuse['wait-two@example.edu'] );
ck( 'on the site, a slice that waits for a person\'s lock answers create-waiting and books its next tick', array( $waited['problem'], $waited['created'], tick_booked( $batch_id ) ), array( 'create-waiting', 1, true ) );
ck( 'said in the singular', WPCPM_Institution_Import_Form::outcome_sentence( 'create-waiting', array( 'created' => 1 ) ), 'The import paused partway. 1 student record was created, and the rest are created by themselves in a moment. Nothing needs to be sent again.' );
ck( 'and in the plural', WPCPM_Institution_Import_Form::outcome_sentence( 'create-waiting', array( 'created' => 3 ) ), 'The import paused partway. 3 student records were created, and the rest are created by themselves in a moment. Nothing needs to be sent again.' );
ck( 'with the setting off, the outage\'s sentence is as it was', WPCPM_Institution_Import_Form::outcome_sentence( 'create-unreadable', array( 'created' => 3 ) ), 'The program records stopped answering partway. 3 student records were created, and the rest are created by themselves as soon as the records answer again. Nothing needs to be sent again.' );

site_world();
$batch_id                 = stage( $SCHOOL, array( row( 2, 'Invented Keyless', 'wait-keyless@example.edu' ) ) );
WPCPM_People_Keys::$throw = true;
$keyless_wait             = WPCPM_Institution_Create::create_slice( $batch_id );
WPCPM_People_Keys::$throw = false;
ck( 'a key that cannot be minted is a wait too', $keyless_wait['problem'], 'create-waiting' );

echo "\n=== A list that held or failed rows asks Administrators once ===\n";

/**
 * The four rows the request suite reads too: one enrolled, two known elsewhere and held at the preview (a mentor record,
 * a registration), and one the store refuses; confirmed by account 7.
 *
 * @return int The batch.
 */
function list_of_four() {
	global $SCHOOL;
	WPCPM_Enrollments::$refuse['hanako@example.org'] = 'wpcpm_enr_write';
	return stage(
		$SCHOOL,
		array(
			row( 2, 'Źdźbło Łąkowe', 'zdzblo@example.org', array( 'held' => false ) ),
			row( 3, 'Pădure Înaltă', 'padure@example.org', array( 'held' => true, 'manager_reason' => 'mentor record' ) ),
			row( 4, 'الواحة الخضراء', 'wahat@example.org', array( 'held' => true, 'manager_reason' => 'registration' ) ),
			row( 5, '架空 花子', 'hanako@example.org', array( 'held' => false ) ),
		),
		array(),
		7
	);
}

site_world();
$batch_id = list_of_four();
$four_out = WPCPM_Institution_Create::create_slice( $batch_id );
ck( 'the list of four: one enrolled, two held, one failed, and done', array( $four_out['problem'], $four_out['created'], $four_out['held'], $four_out['failed'], row_states( $batch_id ) ), array( 'created', 1, 2, 1, array( 'created', 'held', 'held', 'failed' ) ) );
ck( 'the enrolled student is asked a mentor for by the enrollment\'s key, as account 7, on the slice\'s ground', array( $GLOBALS['requests'], WPCPM_People_Keys::is_site_key( rows_of( $batch_id )[0]['record_id'] ) ), array( array( array( 'add', $SCHOOL, rows_of( $batch_id )[0]['record_id'], 7, 'member' ) ), true ) );
ck( 'and one request about the list is asked for: the school, the batch, the three rows held or failed, account 7, the slice\'s ground', $GLOBALS['held_asked'], array( array( $SCHOOL, $batch_id, 3, 7, 'member' ) ) );
ck( 'the enrolled student\'s request carries the list\'s number here too', $GLOBALS['request_lists'], array( $batch_id ) );
ck( 'asked while the school\'s import lock is held, which is let go after it', array( $GLOBALS['held_locked'], array_key_exists( 'wpcpm_import_lock_' . $SCHOOL, $GLOBALS['opts'] ) ), array( array( true ), false ) );
$confirmed_at = (int) get_post_meta( $batch_id, '_wpcpm_batch_confirmed_at', true );
ck( 'the list keeps the moment it was confirmed, which its request is dated at', abs( time() - $confirmed_at ) <= 5, true );
$GLOBALS['cron'] = array();
$four_again      = WPCPM_Institution_Create::create_slice( $batch_id );
ck( 'a tick of the done batch makes nothing and asks for nothing more', array( $four_again['problem'], count( $GLOBALS['held_asked'] ), count( $GLOBALS['requests'] ) ), array( 'wrong-state', 1, 1 ) );

// A slice the import paused already holds a row back: the request is raised by it, the first slice whose summary says an
// Administrator has been told; the next slice asks again and the store refuses it, so there is one.
site_world();
$batch_id                                       = stage( $SCHOOL, array( row( 2, 'Invented Kept', 'kept@example.edu', array( 'held' => true, 'manager_reason' => 'account on this site' ) ), row( 3, 'Invented Busy', 'busy@example.edu', array( 'held' => false ) ) ), array(), 7 );
WPCPM_Enrollments::$refuse['busy@example.edu'] = 'wpcpm_person_locked';
$paused                                         = WPCPM_Institution_Create::create_slice( $batch_id );
$asked_paused                                   = $GLOBALS['held_asked'];
unset( WPCPM_Enrollments::$refuse['busy@example.edu'] );
$resumed = WPCPM_Institution_Create::create_slice( $batch_id );
ck( 'a slice the import paused, holding one row back, asks for the request, with a count of one', array( $paused['problem'], $asked_paused ), array( 'create-waiting', array( array( $SCHOOL, $batch_id, 1, 7, 'member' ) ) ) );
ck( 'the next slice finishes the list and asks again, and the one request there refuses it: one request about the list', array( $resumed['problem'], count( $GLOBALS['held_asked'] ), array_keys( $GLOBALS['held_raised'] ) ), array( 'created', 2, array( $batch_id ) ) );

// Closed by an Administrator after the first slice: a later slice that holds back nothing more raises nothing; one that
// fails a row more raises a second request.
site_world();
$batch_id                                       = stage( $SCHOOL, array( row( 2, 'Invented Kept', 'kept@example.edu', array( 'held' => true, 'manager_reason' => 'account on this site' ) ), row( 3, 'Invented Busy', 'busy@example.edu', array( 'held' => false ) ) ), array(), 7 );
WPCPM_Enrollments::$refuse['busy@example.edu'] = 'wpcpm_person_locked';
WPCPM_Institution_Create::create_slice( $batch_id );
WPCPM_Institution_Request::close_held( $batch_id );
unset( WPCPM_Enrollments::$refuse['busy@example.edu'] );
WPCPM_Institution_Create::create_slice( $batch_id );
ck( 'closed after the first slice, the list holding back nothing more: the next slice raises nothing', array( count( $GLOBALS['held_asked'] ), count( $GLOBALS['held_raised'][ $batch_id ] ), WPCPM_Institution_Request::held_for_batch( $batch_id, true ) ), array( 2, 1, 0 ) );
site_world();
$batch_id                                       = stage( $SCHOOL, array( row( 2, 'Invented Kept', 'kept@example.edu', array( 'held' => true, 'manager_reason' => 'account on this site' ) ), row( 3, 'Invented Busy', 'busy@example.edu', array( 'held' => false ) ) ), array(), 7 );
WPCPM_Enrollments::$refuse['busy@example.edu'] = 'wpcpm_person_locked';
WPCPM_Institution_Create::create_slice( $batch_id );
WPCPM_Institution_Request::close_held( $batch_id );
WPCPM_Enrollments::$refuse['busy@example.edu'] = 'wpcpm_enr_write';
WPCPM_Institution_Create::create_slice( $batch_id );
ck( 'closed after the first slice, the list then failing a row: the next slice raises a second request, which is open', array( count( $GLOBALS['held_raised'][ $batch_id ] ), WPCPM_Institution_Request::held_for_batch( $batch_id, true ), end( $GLOBALS['held_asked'] )[2] ), array( 2, 1, 2 ) );

// A slice the freeze stops part way, holding a row back: the request is raised by it too.
site_world();
$batch_id                 = stage( $SCHOOL, array( row( 2, 'Invented Kept', 'kept@example.edu', array( 'held' => true, 'manager_reason' => 'registration' ) ), row( 3, 'Invented First', 'first@example.edu', array( 'held' => false ) ), row( 4, 'Invented Second', 'second@example.edu', array( 'held' => false ) ) ), array(), 7 );
WPCPM_Enrollments::$after = static function () {
	freeze_now();
	WPCPM_Enrollments::$after = null;
};
$stopped = WPCPM_Institution_Create::create_slice( $batch_id );
thaw();
ck( 'a slice the freeze stops after its first row, holding one row back, asks for the request', array( $stopped['problem'], $GLOBALS['held_asked'] ), array( 'frozen', array( array( $SCHOOL, $batch_id, 1, 7, 'member' ) ) ) );

site_world();
$batch_id = list_of_four();
freeze_now();
$frozen_four = WPCPM_Institution_Create::create_slice( $batch_id );
thaw();
ck( 'frozen before it begins, the slice asks for no request', array( $frozen_four['problem'], $GLOBALS['held_asked'], $GLOBALS['requests'] ), array( 'frozen', array(), array() ) );

site_world();
$batch_id                                         = stage( $SCHOOL, array( row( 2, 'Invented Made', 'made@example.edu', array( 'held' => false ) ), row( 3, 'Invented Refused', 'refused@example.edu', array( 'held' => false ) ) ), array(), 7 );
WPCPM_Enrollments::$refuse['refused@example.edu'] = 'wpcpm_enr_write';
WPCPM_Institution_Create::create_slice( $batch_id );
ck( 'a list that failed a row and held none asks for the request, with a count of one', array( row_states( $batch_id ), $GLOBALS['held_asked'] ), array( array( 'created', 'failed' ), array( array( $SCHOOL, $batch_id, 1, 7, 'member' ) ) ) );

echo "\n=== Whether a school's import is running ===\n";

fresh();
ck( 'no lock: not running', WPCPM_Institution_Create::running(), false );
add_option( 'wpcpm_import_lock_' . $HERE, time() . ':deadbeef0000', '', false );
$held_opts = $GLOBALS['opts'];
ck( 'one held now: running, and nothing was taken or written', array( WPCPM_Institution_Create::running(), $GLOBALS['opts'] === $held_opts ), array( true, true ) );
update_option( 'wpcpm_import_lock_' . $HERE, ( time() - WPCPM_Institution_Create::LOCK_TIMEOUT - 1 ) . ':deadbeef0000' );
ck( 'one left by a dead request, older than the takeover time: not running', WPCPM_Institution_Create::running(), false );
fresh();
add_option( 'wpcpm_import_lockout_' . $HERE, time() . ':deadbeef0000', '', false );
add_option( 'wpcpm_other_lock_' . $HERE, time() . ':deadbeef0000', '', false );
ck( 'a lock of another kind: not running', WPCPM_Institution_Create::running(), false );

// The options table finds names by their beginning without regard to letter case, as the database's collation does
// (the stand-in compares them so too): only a name that begins with the prefix exactly is read as a school's lock.
fresh();
add_option( strtoupper( 'wpcpm_import_lock_' ) . $HERE, time() . ':deadbeef0000', '', false );
$case_running  = WPCPM_Institution_Create::running();
$found_by_like = $GLOBALS['wpdb']->get_results( 'the same LIKE again' );
ck( 'a fresh lock whose name differs from the prefix in letter case alone: the database finds it, and it is not a school\'s lock, so not running', array( count( $found_by_like ), $case_running ), array( 1, false ) );
// No writer but `acquire_lock()` names an option under the prefix, so a fresh one that continues it otherwise is read as
// a held lock: the freeze, which asks before it begins, then refuses to begin, the safe way to be wrong.
fresh();
add_option( 'wpcpm_import_lock_left-by-hand', time() . ':deadbeef0000', '', false );
ck( 'a fresh lock under the exact prefix that goes on with something no school is called: running', WPCPM_Institution_Create::running(), true );

echo "\n=== A slice asks the freeze afresh before each row ===\n";

/*
 * A real request keeps a copy of each option it read: one that read "not frozen" goes on being told so by
 * `WPCPM_People_Freeze::holds()` however long it runs. A slice writes one row after another, so it asks the freeze's
 * own row (`holds_fresh()`) before each. Each scenario runs one slice of three rows, in copies mode and on the site,
 * with the request keeping its copies (`$GLOBALS['request_copies']`) and the freeze written straight into the table by
 * another request, and compares the slice's ending with the ending the same freeze gives a slice that sees it.
 */

/** The read of the freeze's row, as `holds_fresh()` sends it. */
const FREEZE_READ = "SELECT option_value FROM wp_options WHERE option_name = 'wpcpm_people_freeze'";

/**
 * The statements of a run with the reads of the freeze's row counted apart: how many, and every other statement as
 * sent, so a recording of the rest is the recording it was.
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
 * One slice of three rows, from a world with nothing else in it.
 *
 * @param bool   $site   Whether the site keeps the record (the rows are enrolled) or Airtable does (they are created).
 * @param string $when   `never`; `behind`, the freeze written into the table while the first row is made; `before`,
 *                       written into the table after the request read "not frozen", before the slice; `continuing`,
 *                       never frozen in a slice that goes on from one the freeze stopped after its first row.
 * @param bool   $copies Whether the request keeps its copies of the options, as a real one does.
 * @param bool   $fail   Whether the read of the freeze's row fails.
 * @return array{ending: string, reads: int, others: string[], first: bool, made: int}
 */
function slice_with_freeze( $site, $when, $copies, $fail = false ) {
	if ( $site ) {
		site_world();
	} else {
		fresh();
		thaw();
		WPCPM_People::$site          = false;
		WPCPM_Enrollments::$records  = array();
		WPCPM_Enrollments::$inserts  = array();
		WPCPM_Enrollments::$after    = null;
		WPCPM_People_Views::$entered = 0;
	}

	$GLOBALS['next_id']         = 700;
	WPCPM_People_Keys::$minted  = 0;
	WPCPM_Enrollments::$next    = 5000;
	$GLOBALS['clients']         = array();
	$institution                = $site ? $GLOBALS['SCHOOL'] : $GLOBALS['HERE'];
	$batch_id                   = stage( $institution, array( row( 2, 'Invented Alpha', 'alpha@example.edu' ), row( 3, 'Invented Beta', 'beta@example.edu' ), row( 4, 'Invented Gamma', 'gamma@example.edu' ) ) );

	// A slice before this one, which the freeze stopped after its first row; the freeze lifted since.
	if ( 'continuing' === $when ) {
		if ( $site ) {
			WPCPM_Enrollments::$after = static function () {
				freeze_now();
				WPCPM_Enrollments::$after = null;
			};
		} else {
			$GLOBALS['on_create'] = static function ( $n ) {
				if ( 0 === $n ) {
					freeze_now();
				}
			};
		}
		WPCPM_Institution_Create::create_slice( $batch_id );
		$GLOBALS['on_create']     = null;
		WPCPM_Enrollments::$after = null;
		thaw();
	}

	$GLOBALS['copies']          = array();
	$GLOBALS['request_copies']  = $copies;
	$GLOBALS['wpdb']->statements = array();
	$GLOBALS['wpdb_fail_read']  = $fail ? WPCPM_People_Freeze::OPT : null;

	// The request read the freeze once already, as every page it drew did.
	$first = WPCPM_People_Freeze::holds();

	if ( 'before' === $when ) {
		freeze_now();
	}

	if ( 'behind' === $when && $site ) {
		WPCPM_Enrollments::$after = static function () {
			freeze_now();
			WPCPM_Enrollments::$after = null;
		};
	}

	if ( 'behind' === $when && ! $site ) {
		$GLOBALS['on_create'] = static function ( $n ) {
			if ( 0 === $n ) {
				freeze_now();
			}
		};
	}

	$out = WPCPM_Institution_Create::create_slice( $batch_id );

	$GLOBALS['on_create']      = null;
	WPCPM_Enrollments::$after  = null;
	$GLOBALS['request_copies'] = false;
	$GLOBALS['wpdb_fail_read'] = null;
	$apart                     = freeze_reads_apart( $GLOBALS['wpdb']->statements );
	$ending                    = array(
		'answer'   => $out,
		'rows'     => rows_of( $batch_id ),
		'state'    => state_of( $batch_id ),
		'tick'     => tick_booked( $batch_id ),
		'lock'     => array_key_exists( 'wpcpm_import_lock_' . $institution, $GLOBALS['opts'] ),
		'created'  => $GLOBALS['created'],
		'calls'    => $GLOBALS['calls'],
		'queries'  => $GLOBALS['queries'],
		'audit'    => $GLOBALS['audit'],
		'roster'   => $GLOBALS['inserted'],
		'requests' => $GLOBALS['requests'],
		'inserts'  => inserted_fields(),
		'records'  => array_values( WPCPM_Enrollments::$records ),
		'views'    => WPCPM_People_Views::$entered,
	);
	thaw();

	return array(
		'ending' => json_encode( $ending ),
		'reads'  => $apart[0],
		'others' => $apart[1],
		'first'  => $first,
		'made'   => $site ? count( WPCPM_Enrollments::$inserts ) : count( $GLOBALS['created'] ),
	);
}

ck(
	'the reads of the freeze\'s row are counted apart, and that statement alone: another read beside it is kept',
	freeze_reads_apart( array( FREEZE_READ, "SELECT option_value FROM wp_options WHERE option_name = 'wpcpm_people_freezer'", FREEZE_READ ) ),
	array( 2, array( "SELECT option_value FROM wp_options WHERE option_name = 'wpcpm_people_freezer'" ) )
);

foreach ( array( 'copies mode' => false, 'on the site' => true ) as $where => $on_site ) {
	$seen   = slice_with_freeze( $on_site, 'behind', false );
	$behind = slice_with_freeze( $on_site, 'behind', true );
	ck(
		"$where: the freeze begun behind the request's back while the first row is made: the request had read \"not frozen\", the first row is made, the second and third are not, and the slice ends as a slice that sees the freeze ends (frozen, the batch still being created, its next tick booked, the lock let go)",
		array( $behind['first'], $behind['made'], $behind['ending'] ),
		array( false, 1, $seen['ending'] )
	);
	ck( "$where: and so it asked the freeze's row twice, before the first row and before the second, and sent nothing else", array( $behind['reads'], $behind['others'] ), array( 2, array() ) );
	$answer = json_decode( $behind['ending'], true );
	ck( "$where: the slice answers frozen, one row made and two waiting", array( $answer['answer']['problem'], $answer['answer']['created'], $answer['answer']['remaining'], $answer['state'], $answer['tick'], $answer['lock'] ), array( 'frozen', 1, 2, WPCPM_Institution_Import::STATE_CREATING, true, false ) );

	$continuing = slice_with_freeze( $on_site, 'continuing', true );
	ck(
		"$where: a slice going on from one that made the first row: it makes the other two and reads the freeze's row before each of them alone, not before the row already made",
		array( $continuing['made'], $continuing['reads'], $continuing['others'], array_column( json_decode( $continuing['ending'], true )['rows'], 'state' ) ),
		array( 3, 2, array(), array( 'created', 'created', 'created' ) )
	);

	$never_copies = slice_with_freeze( $on_site, 'never', true );
	$never_plain  = slice_with_freeze( $on_site, 'never', false );
	ck(
		"$where: never frozen, a slice keeping its copies makes every row and writes, asks and answers exactly what a slice that keeps none does, with one read of the freeze's row a row and no other statement",
		array( $never_copies['made'], $never_copies['ending'] === $never_plain['ending'], $never_copies['reads'], $never_copies['others'], json_decode( $never_copies['ending'], true )['answer']['problem'] ),
		array( 3, true, 3, array(), 'created' )
	);

	$failed = slice_with_freeze( $on_site, 'never', true, true );
	$before = slice_with_freeze( $on_site, 'before', true );
	ck(
		"$where: the read of the freeze's row failing: nothing is made, and the slice ends as under a freeze begun before its first row",
		array( $failed['made'], $failed['ending'] ),
		array( 0, $before['ending'] )
	);
}

WPCPM_People::$site = false;

ck( 'PHP raised no warning, no notice and no deprecation while the suite ran', $GLOBALS['php_said'], array() );

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );

exit( $fails ? 1 : 0 );
