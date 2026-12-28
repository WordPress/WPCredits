<?php
/**
 * What each mentor has been told about, and the email for a new student (WPCPM_Mentor_Assigned).
 *
 * What this pins, and why:
 *
 * - The first run remembers every student on every list and emails nobody: the students mentors
 *   already have are not news (Review Focus 1). It also takes `known`, the lists the sync read
 *   through `stored_lists()` before it replaced them, which a later run ignores.
 * - The set only grows. A list that empties and comes back, a mentor missing from one run, or a
 *   mentor record moved to another account announces nobody twice (Review Focus 2).
 * - A student is remembered only once their email was accepted, and the set is written after each
 *   email, so a run that dies midway repeats at most one email (Review Focus 3).
 * - With the switch off the set keeps growing, so switching it on later sends no backlog (Review
 *   Focus 4).
 * - A ceiling of emails per run and a brake for a run that would tell far too many mentors at once.
 * - One student's line: name, track, institution, start date and address, on one line (Review
 *   Focus 5); a start date before the site's today reads "started". No student's name in a subject or in what `run()` answers.
 * - In site mode a change that sets a mentor writes the pair's own row and books one event a minute
 *   on; that event and the daily one tell, under one lock, one email a mentor, under the UTC day's
 *   ceiling, and a row goes only once its pair is told or has nothing to tell. With the setting off
 *   nothing is read past the setting; while frozen nothing is booked or told.
 * - A mentor record erased (`WPCPM_People_Privacy::is_erased()`: every field the store blanks, blank) is passed
 *   over and the rows owing it a telling are dropped; one half erased is told as before. `forget_mentor()`, which
 *   the eraser calls, drops the rows owing one mentor, each only while it holds the value read, and answers how
 *   many it deleted and how many it could not.
 *
 * Every person here is invented, at example.org.
 *
 * Run from the plugin root:  php bin/test-mentor-assigned.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );

$GLOBALS['opts']     = array( 'date_format' => 'j F Y' );
$GLOBALS['writes']   = array();
$GLOBALS['mail']     = array();
$GLOBALS['take']     = true;
$GLOBALS['throw_at'] = 0;
$GLOBALS['card']     = 'https://example.org/mentor-report-card/';
$GLOBALS['setting']  = true;
$GLOBALS['umeta']    = array();
$GLOBALS['refuse_write'] = false;
$GLOBALS['refused']  = array();
$GLOBALS['reads']    = array();
$GLOBALS['deleted']  = array();
$GLOBALS['site']     = false;
$GLOBALS['settings_read'] = array();

// A request's own copy of an option, which a check can set apart from the table (`$GLOBALS['stale']`, null for absent).
$GLOBALS['stale']     = array();
$GLOBALS['unmodeled'] = array();
function get_option( $k, $d = false ) {
	$GLOBALS['reads'][] = $k;
	if ( array_key_exists( $k, $GLOBALS['stale'] ) ) {
		return null === $GLOBALS['stale'][ $k ] ? $d : $GLOBALS['stale'][ $k ];
	}
	return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) {
	if ( ! empty( $GLOBALS['refuse_write'] ) ) {
		$GLOBALS['refused'][] = $k;
		return false;
	}
	$GLOBALS['opts'][ $k ] = $v;
	$GLOBALS['writes'][]   = array( $k, $a );
	return true;
}
function delete_option( $k ) {
	$GLOBALS['deleted'][] = $k;
	unset( $GLOBALS['opts'][ $k ] );
	return true;
}
function __( $s, $d = null ) { return $s; }
function _n( $one, $many, $n, $d = null ) { return 1 === (int) $n ? $one : $many; }
function number_format_i18n( $n ) { return number_format( (float) $n ); }
function get_user_meta( $id, $key, $single = false ) { return isset( $GLOBALS['umeta'][ (int) $id ][ $key ] ) ? $GLOBALS['umeta'][ (int) $id ][ $key ] : ''; }
function get_users( $args = array() ) {
	$out = array();
	foreach ( $GLOBALS['umeta'] as $id => $meta ) {
		foreach ( isset( $args['meta_query'] ) ? (array) $args['meta_query'] : array() as $clause ) {
			if ( ! array_key_exists( $clause['key'], $meta ) ) {
				continue 2;
			}
		}
		$out[] = (string) $id;
	}
	return $out;
}
function home_url( $path = '' ) { return 'https://example.org' . $path; }
function date_i18n( $format, $time ) { return gmdate( $format, $time ); }
// The site's clock: `$GLOBALS['now']` when a check sets it, so "today" is a day the check chooses, and else the
// suite's own day, 13 November 2026, never the machine's: a row that "starts 2 December 2026" must read the same
// on whatever day the suite is run.
define( 'WPCPM_TEST_TODAY', gmmktime( 12, 0, 0, 11, 13, 2026 ) );
function wp_date( $format, $time = null ) { return gmdate( $format, null === $time ? ( isset( $GLOBALS['now'] ) ? (int) $GLOBALS['now'] : WPCPM_TEST_TODAY ) : $time ); }

class WP_User {
	public $ID = 0, $user_email = '';
	public function __construct( $id ) { $this->ID = $id; $this->user_email = 'mentor' . $id . '@example.org'; }
}

/** The switch and the record's mode, as the settings hold them; a read of the mode is recorded. */
class WPCPM_Settings {
	public static function get_value( $key, $default = null ) {
		if ( 'people_on_site' === $key ) {
			$GLOBALS['settings_read'][] = $key;
			return $GLOBALS['site'];
		}
		return 'mentor_assigned_email' === $key ? $GLOBALS['setting'] : $default;
	}
}

/** Track names, as the real reader prints them. */
class WPCPM_Program {
	public static function label( $status ) {
		$labels = array( 'Credits 150h' => 'WordPress Credits Program 150h' );
		$status = trim( (string) $status );
		return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
	}
}

/** A test institution is one whose name starts with the word TEST in capitals, as on the site (`WPCPM_Sponsors_Index::is_test_name()`). */
class WPCPM_Test_Institutions {
	public static function is_test( $name ) { return is_string( $name ) && 1 === preg_match( '/^TEST(?![\p{L}\p{N}])/u', trim( $name ) ); }
}

class WPCPM_Mail_Catalog {
	const TYPE_MENTOR      = 'mentor';
	const TYPE_STUDENT     = 'student';
	const TYPE_INSTITUTION = 'institution';
	const TYPE_SPONSOR     = 'sponsor';
	const TYPE_ADMIN       = 'admin';
}

/** The two keys the first run reads a stored list by. */
class WPCPM_Mentors_Sync {
	const META_RECORD_ID = 'wpcpm_mentor_record_id';
	const META_MENTEES   = 'wpcpm_mentees';
}

function _x( $s, $c, $d = null ) { return $s; }

// The shipped subject and body, read from the template file itself, so the subject checked below is
// the one the template really produces. The fill is the registry's one pass of `strtr`; its sentence
// rules have nothing to leave out here, since every placeholder of this email is given.
$GLOBALS['template'] = ( include dirname( __DIR__ ) . '/includes/mail/templates/invitations.php' )['student-assigned-mentor'];

/** The template layer, stubbed: fills the shipped subject and a body that shows every value. */
class WPCPM_Mail_Templates {
	public static function page_of_type( $type ) { return WPCPM_Mail_Catalog::TYPE_MENTOR === $type ? $GLOBALS['card'] : ''; }
	public static function mail( $id, $values ) {
		$GLOBALS['values'] = $values;
		$fill = array();
		foreach ( $values as $k => $v ) {
			$fill[ '{' . $k . '}' ] = $v;
		}
		return array(
			'subject' => strtr( $GLOBALS['template']['subject'], $fill ),
			'body'    => strtr( $GLOBALS['template']['body'], $fill ),
		);
	}
}

/** The mail layer, stubbed: builds the email as the real one does and records it. */
class WPCPM_Mail {
	public static function site_name() { return 'Example Site'; }
	public static function send( $user_id, $context, $build ) {
		$n = count( $GLOBALS['mail'] ) + 1;
		if ( $GLOBALS['throw_at'] === $n ) {
			throw new RuntimeException( 'mailer down' );
		}
		$mail = call_user_func( $build, new WP_User( $user_id ) );
		$GLOBALS['mail'][] = array( 'to' => $user_id, 'context' => $context, 'subject' => $mail['subject'], 'body' => $mail['body'], 'values' => $GLOBALS['values'] );
		return is_callable( $GLOBALS['take'] ) ? (bool) call_user_func( $GLOBALS['take'], $user_id ) : (bool) $GLOBALS['take'];
	}
}

// The record's mode, the freeze, the keys, the states and the lock, loaded real; the enrollments, the mentor
// records and the mentor's list stood in whole when the suite has not loaded them, each recording its calls, so a
// check can say that nothing was read.
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}
if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}

foreach ( array( 'modules/class-wpcpm-people.php', 'modules/class-wpcpm-people-freeze.php', 'modules/class-wpcpm-people-keys.php', 'modules/class-wpcpm-enrollment-states.php', 'class-wpcpm-lock.php' ) as $file ) {
	require_once dirname( __DIR__ ) . '/includes/' . $file;
}

$GLOBALS['enr']           = array();
$GLOBALS['mrec']          = array();
$GLOBALS['calls']         = array();
$GLOBALS['hooks']         = array();
$GLOBALS['cron']          = array();
$GLOBALS['booked']        = array();
$GLOBALS['cache_deletes'] = array();
$GLOBALS['opt_ids']       = array();
$GLOBALS['next_opt_id']   = 1;
$GLOBALS['autoload']      = array();
$GLOBALS['before_delete'] = null;
$GLOBALS['throw_get']     = array();

function add_action( $hook, $callback, $priority = 10, $args = 1 ) { $GLOBALS['hooks'][] = array( $hook, $callback, $priority, $args ); return true; }
function wp_next_scheduled( $hook, $args = array() ) { return isset( $GLOBALS['cron'][ $hook ] ) ? $GLOBALS['cron'][ $hook ] : false; }
function wp_schedule_single_event( $at, $hook, $args = array() ) { $GLOBALS['cron'][ $hook ] = (int) $at; $GLOBALS['booked'][] = array( $hook, (int) $at ); return true; }
function wp_cache_delete( $key, $group = '' ) { $GLOBALS['cache_deletes'][] = $group . ':' . $key; return true; }
if ( ! function_exists( 'maybe_serialize' ) ) {
	function maybe_serialize( $v ) { return is_array( $v ) || is_object( $v ) ? serialize( $v ) : $v; }
}
if ( ! function_exists( 'maybe_unserialize' ) ) {
	function maybe_unserialize( $v ) {
		if ( is_string( $v ) && 1 === preg_match( '/^(a|O|s|i|b|d):/', $v ) ) {
			$u = @unserialize( $v ); // phpcs:ignore
			return false === $u && 'b:0;' !== $v ? $v : $u;
		}
		return $v;
	}
}

/** The row ID an option gets when it is first written, so "oldest first" can be read by it. */
function opt_id( $name ) {
	if ( ! isset( $GLOBALS['opt_ids'][ $name ] ) ) {
		$GLOBALS['opt_ids'][ $name ] = $GLOBALS['next_opt_id']++;
	}
	return $GLOBALS['opt_ids'][ $name ];
}

/**
 * The options table, as far as the statements of this class, of the lock and of the freeze reach it: each
 * statement kept with its arguments; the value as stored is `maybe_serialize()` of `$GLOBALS['opts']`. A check
 * can play another request in the moment before a row's delete (`$GLOBALS['before_delete']`, called once).
 */
class Assigned_Test_Wpdb {
	public $options    = 'wp_options';
	public $statements = array();
	public $unmodeled  = array();
	private $args      = array();
	public function esc_like( $text ) { return addcslashes( (string) $text, '_%\\' ); }
	public function prepare( $query, ...$args ) {
		$i   = 0;
		$sql = preg_replace_callback( '/%[sd]/', function ( $m ) use ( &$i, $args ) { $v = $args[ $i++ ]; return '%d' === $m[0] ? (string) (int) $v : "'" . addslashes( (string) $v ) . "'"; }, $query );
		$this->args[ $sql ] = $args;
		return $sql;
	}
	public function query( $sql ) {
		$this->statements[] = $sql;
		$a = isset( $this->args[ $sql ] ) ? $this->args[ $sql ] : array();
		if ( 0 === strpos( $sql, 'INSERT IGNORE INTO wp_options' ) ) {
			if ( array_key_exists( $a[0], $GLOBALS['opts'] ) ) {
				return 0;
			}
			opt_id( $a[0] );
			$GLOBALS['opts'][ $a[0] ] = $a[1];
			return 1;
		}
		if ( 0 === strpos( $sql, 'UPDATE wp_options SET option_value = ' ) && false !== strpos( $sql, 'AND option_value = ' ) ) {
			if ( array_key_exists( $a[1], $GLOBALS['opts'] ) && (string) $GLOBALS['opts'][ $a[1] ] === (string) $a[2] ) {
				$GLOBALS['opts'][ $a[1] ] = $a[0];
				return 1;
			}
			return 0;
		}
		if ( 0 === strpos( $sql, 'UPDATE wp_options SET option_value = ' ) && false !== strpos( $sql, 'CAST( option_value AS UNSIGNED )' ) ) {
			if ( array_key_exists( $a[1], $GLOBALS['opts'] ) && (int) $GLOBALS['opts'][ $a[1] ] <= (int) $a[2] ) {
				$GLOBALS['opts'][ $a[1] ] = $a[0];
				return 1;
			}
			return 0;
		}
		if ( 0 === strpos( $sql, 'INSERT INTO wp_options (option_name, option_value, autoload) VALUES (' ) && false !== strpos( $sql, 'ON DUPLICATE KEY UPDATE' ) ) {
			$had = array_key_exists( $a[0], $GLOBALS['opts'] );
			opt_id( $a[0] );
			$GLOBALS['opts'][ $a[0] ]     = maybe_unserialize( $a[1] );
			$GLOBALS['autoload'][ $a[0] ] = false !== strpos( $sql, "'off')" ) ? 'off' : 'on';
			return $had ? 2 : 1;
		}
		if ( 0 === strpos( $sql, 'DELETE FROM wp_options WHERE option_name = ' ) ) {
			if ( null !== $GLOBALS['before_delete'] && 0 === strpos( (string) $a[0], 'wpcpm_people_mentee_owed_' ) ) {
				$play                     = $GLOBALS['before_delete'];
				$GLOBALS['before_delete'] = null;
				call_user_func( $play );
			}
			if ( ! array_key_exists( $a[0], $GLOBALS['opts'] ) ) {
				return 0;
			}
			if ( false !== strpos( $sql, 'AND option_value = ' ) && (string) maybe_serialize( $GLOBALS['opts'][ $a[0] ] ) !== (string) $a[1] ) {
				return 0;
			}
			unset( $GLOBALS['opts'][ $a[0] ] );
			return 1;
		}
		$this->unmodeled[] = $sql;
		return false;
	}
	public function get_var( $sql ) {
		$this->statements[] = $sql;
		$a = isset( $this->args[ $sql ] ) ? $this->args[ $sql ] : array();
		if ( 0 === strpos( $sql, 'SELECT option_value FROM wp_options WHERE option_name = ' ) ) {
			return array_key_exists( $a[0], $GLOBALS['opts'] ) ? (string) maybe_serialize( $GLOBALS['opts'][ $a[0] ] ) : null;
		}
		$this->unmodeled[] = $sql;
		return null;
	}
	public function get_results( $sql, $output = null ) {
		$this->statements[] = $sql;
		$a = isset( $this->args[ $sql ] ) ? $this->args[ $sql ] : array();
		if ( 0 === strpos( $sql, 'SELECT option_id, option_name, option_value FROM wp_options WHERE option_name LIKE ' ) && false !== strpos( $sql, 'ORDER BY option_id ASC LIMIT ' ) ) {
			$prefix = stripcslashes( rtrim( (string) $a[0], '%' ) );
			$after  = false !== strpos( $sql, 'AND option_id > ' ) ? (int) $a[1] : 0;
			$limit  = false !== strpos( $sql, 'AND option_id > ' ) ? (int) $a[2] : (int) $a[1];
			$found  = array();
			foreach ( $GLOBALS['opts'] as $name => $value ) {
				if ( 0 === strpos( (string) $name, $prefix ) && opt_id( $name ) > $after ) {
					$found[ opt_id( $name ) ] = array( 'option_id' => (string) opt_id( $name ), 'option_name' => (string) $name, 'option_value' => (string) maybe_serialize( $value ) );
				}
			}
			ksort( $found );
			return array_slice( array_values( $found ), 0, $limit );
		}
		$this->unmodeled[] = $sql;
		return array();
	}
}
$GLOBALS['wpdb'] = new Assigned_Test_Wpdb();

if ( ! class_exists( 'WPCPM_Enrollments' ) ) {
	/** Enrollments by key, from `$GLOBALS['enr']`: post IDs 1001 onwards in the order they were added. */
	class WPCPM_Enrollments {
		public static function find_by_key( $key, $with_removed = false ): int {
			$GLOBALS['calls'][] = 'WPCPM_Enrollments::find_by_key';
			$i = 1000;
			foreach ( $GLOBALS['enr'] as $k => $e ) {
				++$i;
				if ( WPCPM_People_Keys::is_enrollment_key( $key ) && (string) $k === $key && ( $with_removed || empty( $e['removed'] ) ) ) {
					return $i;
				}
			}
			return 0;
		}
		public static function get( $post_id ): ?array {
			$GLOBALS['calls'][] = 'WPCPM_Enrollments::get';
			$keys = array_keys( $GLOBALS['enr'] );
			$at   = (int) $post_id - 1001;
			if ( ! isset( $keys[ $at ] ) ) {
				return null;
			}
			if ( isset( $GLOBALS['throw_get'][ $keys[ $at ] ] ) ) {
				throw new RuntimeException( 'the read failed' );
			}
			$e = $GLOBALS['enr'][ $keys[ $at ] ];
			return array(
				'key'     => (string) $keys[ $at ],
				'mentor'  => isset( $e['mentor'] ) ? $e['mentor'] : '',
				'state'   => isset( $e['state'] ) ? $e['state'] : 'enrolled',
				'name'    => $e['name'],
				'email'   => $e['email'],
				'post_id' => (int) $post_id,
				'user_id' => 0,
				'removed' => ! empty( $e['removed'] ),
			);
		}
		/** The rule of the class itself: the erasure's name, and no address and no username. */
		public static function is_erased( array $record ): bool {
			return 'Erased' === $record['name'] && '' === trim( (string) ( $record['email'] ?? '' ) ) && '' === trim( (string) ( $record['username'] ?? '' ) );
		}
	}
}

if ( ! class_exists( 'WPCPM_Mentor_Records' ) ) {
	/** Mentor records by key, from `$GLOBALS['mrec']`: post IDs 2001 onwards in the order they were added. */
	class WPCPM_Mentor_Records {
		const ACTIVE   = 'active';
		const INACTIVE = 'inactive';
		public static function find_by_key( $key, $with_removed = false ): int {
			$GLOBALS['calls'][] = 'WPCPM_Mentor_Records::find_by_key';
			$i = 2000;
			foreach ( $GLOBALS['mrec'] as $k => $m ) {
				++$i;
				if ( WPCPM_People_Keys::is_mentor_key( $key ) && (string) $k === $key && ( $with_removed || empty( $m['removed'] ) ) ) {
					return $i;
				}
			}
			return 0;
		}
		public static function get( $post_id ): ?array {
			$GLOBALS['calls'][] = 'WPCPM_Mentor_Records::get';
			$keys = array_keys( $GLOBALS['mrec'] );
			$at   = (int) $post_id - 2001;
			if ( ! isset( $keys[ $at ] ) ) {
				return null;
			}
			$m = $GLOBALS['mrec'][ $keys[ $at ] ];
			return array(
				'key'         => (string) $keys[ $at ],
				'state'       => $m['state'],
				'name'        => $m['name'],
				'email'       => $m['email'],
				'profile'     => isset( $m['profile'] ) ? $m['profile'] : '',
				'sponsorship' => isset( $m['sponsorship'] ) ? $m['sponsorship'] : array(),
				'answers'     => isset( $m['answers'] ) ? $m['answers'] : array(),
				'help_desk'   => isset( $m['help_desk'] ) ? $m['help_desk'] : '',
				'post_id'     => (int) $post_id,
				'user_id'     => (int) $m['user_id'],
				'removed'     => ! empty( $m['removed'] ),
			);
		}
	}
}

if ( ! class_exists( 'WPCPM_People_Views' ) ) {
	/**
	 * A mentor's list as the views build it, in the order the enrollments were added: a current row for an
	 * enrollment at Enrolled, Paused or Pending graduation, a past row at Graduated, and none at Waiting for a
	 * decision, a closed state off the lists, or a status on neither of the settings' lists (`offlist`).
	 */
	class WPCPM_People_Views {
		public static function mentees_for( $mentor_key ): array {
			$GLOBALS['calls'][] = 'WPCPM_People_Views::mentees_for';
			$rows = array();
			foreach ( $GLOBALS['enr'] as $k => $e ) {
				$state = isset( $e['state'] ) ? $e['state'] : 'enrolled';
				if ( ! isset( $e['mentor'] ) || $e['mentor'] !== $mentor_key || ! empty( $e['removed'] ) ) {
					continue;
				}
				if ( in_array( $state, array( 'enrolled', 'paused', 'pending' ), true ) && empty( $e['offlist'] ) ) {
					$rows[] = row( (string) $k, $e['name'], array( 'email' => $e['email'], 'institution' => '' ) );
				} elseif ( 'graduated' === $state ) {
					$rows[] = row( (string) $k, $e['name'], array( 'email' => $e['email'], 'institution' => '', 'is_past' => true ) );
				}
			}
			return $rows;
		}

		public static function account_keys_for( $user_id, $profiles = true ) {
			return array();
		}
	}
}

require_once dirname( __DIR__ ) . '/includes/class-wpcpm-dates.php';

// The eraser's class, for its test of an erased record.
require_once dirname( __DIR__ ) . '/includes/modules/class-wpcpm-people-privacy.php';

if ( file_exists( dirname( __DIR__ ) . '/includes/modules/class-wpcpm-mentor-assigned.php' ) ) {
	require_once dirname( __DIR__ ) . '/includes/modules/class-wpcpm-mentor-assigned.php';
}

$fails = 0;
function ck( $label, $got, $want ) {
	global $fails;
	if ( $got === $want ) {
		echo "ok   $label\n";
		return;
	}
	++$fails;
	printf( "FAIL %s\n     got:  %s\n     want: %s\n", $label, var_export( $got, true ), var_export( $want, true ) );
}

if ( ! class_exists( 'WPCPM_Mentor_Assigned' ) ) {
	ck( 'the class exists', false, true );
	exit( 1 );
}

/** A mentee row, as the sync stores it. */
function row( $id, $name = 'Ada Example', array $more = array() ) {
	return array_merge(
		array(
			'record_id'   => $id,
			'name'        => $name,
			'email'       => strtolower( strtok( $name, ' ' ) ) . '@example.org',
			'status'      => 'Credits 150h',
			'is_past'     => false,
			'start'       => '2026-12-02',
			'institution' => 'Example University',
		),
		$more
	);
}

/** A mentor's entry in `$lists`. */
function mentor( $user_id, array $rows ) {
	return array( 'user_id' => $user_id, 'rows' => $rows );
}

/** A clean slate: no option, no mail, the switch on. */
function fresh() {
	$GLOBALS['opts']     = array( 'date_format' => 'j F Y' );
	$GLOBALS['writes']   = array();
	$GLOBALS['mail']     = array();
	$GLOBALS['take']     = true;
	$GLOBALS['throw_at'] = 0;
	$GLOBALS['card']     = 'https://example.org/mentor-report-card/';
	$GLOBALS['setting']  = true;
	$GLOBALS['umeta']    = array();
	$GLOBALS['refuse_write'] = false;
	$GLOBALS['refused']  = array();
	$GLOBALS['site']     = false;
}

/** The IDs the option holds for one mentor, sorted. */
function told_of( $mentor ) {
	$opt = get_option( WPCPM_Mentor_Assigned::OPT_TOLD );
	$ids = isset( $opt['told'][ $mentor ] ) ? array_values( $opt['told'][ $mentor ] ) : array();
	sort( $ids );
	return $ids;
}

/** A static reader of the class, or null when it has none (so a missing one fails its check). */
function assigned_call( $method ) {
	return method_exists( 'WPCPM_Mentor_Assigned', $method ) ? call_user_func( array( 'WPCPM_Mentor_Assigned', $method ) ) : null;
}

/** Run, after clearing the recorded mail and writes. */
function go( array $lists, array $options = array() ) {
	$GLOBALS['mail']   = array();
	$GLOBALS['writes'] = array();
	return WPCPM_Mentor_Assigned::run( $lists, $options );
}

/** `$n` mentors, each with one known student, as a seeded field. */
function field( $n, $prefix = 'recM' ) {
	$lists = array();
	for ( $i = 1; $i <= $n; $i++ ) {
		$m           = sprintf( '%s%011d', $prefix, $i );
		$lists[ $m ] = mentor( 100 + $i, array( row( sprintf( 'recS%013d', $i ), 'Ben Example' ) ) );
	}
	return $lists;
}

/** Give the first `$k` mentors of a field one new current student each. */
function with_new( array $lists, $k ) {
	$i = 0;
	foreach ( $lists as $m => $entry ) {
		if ( ++$i > $k ) {
			break;
		}
		$lists[ $m ]['rows'][] = row( 'recN' . substr( $m, 4 ), 'Cy Example' );
	}
	return $lists;
}

ck( 'the constants', array( WPCPM_Mentor_Assigned::OPT_TOLD, WPCPM_Mentor_Assigned::MAX_EMAILS, WPCPM_Mentor_Assigned::BRAKE_MIN ), array( 'wpcpm_mentees_told', 25, 20 ) );

echo "\n=== Review Focus 1: the first run remembers and emails nobody ===\n";
fresh();
$lists = array(
	'recMentorA000001' => mentor( 11, array( row( 'recStudA0000001' ), row( 'recStudP0000001', 'Old Example', array( 'is_past' => true ) ) ) ),
	'recMentorB000001' => mentor( 12, array( row( 'recStudB0000001', 'Bea Example' ) ) ),
	'recMentorC000001' => mentor( 13, array( row( 'recStudC0000001', 'Cal Example' ), row( 'recStudC0000002', 'Cat Example' ) ) ),
);
$r = go( $lists );
ck( 'nothing is sent', count( $GLOBALS['mail'] ), 0 );
ck( 'the answer says it seeded', $r, array( 'seeded' => true, 'told' => 0, 'students' => 0, 'waiting' => 0, 'failed' => 0, 'braked' => 0, 'unsaved' => false ) );
ck( 'mentor A\'s IDs are held, the past row too', told_of( 'recMentorA000001' ), array( 'recStudA0000001', 'recStudP0000001' ) );
ck( 'mentor B\'s', told_of( 'recMentorB000001' ), array( 'recStudB0000001' ) );
ck( 'mentor C\'s', told_of( 'recMentorC000001' ), array( 'recStudC0000001', 'recStudC0000002' ) );
$opt = get_option( WPCPM_Mentor_Assigned::OPT_TOLD );
ck( 'the option is version 1 with a seeded time', array( $opt['v'], is_int( $opt['seeded'] ) && $opt['seeded'] > 0 ), array( 1, true ) );
ck( 'and written with autoload off', $GLOBALS['writes'], array( array( 'wpcpm_mentees_told', false ) ) );

$r = go( $lists );
ck( 'a second run with the same lists sends nothing', count( $GLOBALS['mail'] ), 0 );
ck( 'and is not a seed', $r['seeded'], false );
ck( 'and writes nothing', $GLOBALS['writes'], array() );

echo "\n=== A new student ===\n";
$lists['recMentorB000001']['rows'][] = row( 'recStudB0000002', 'Ada Example' );
$r = go( $lists );
ck( 'one email', count( $GLOBALS['mail'] ), 1 );
ck( 'to mentor B\'s account', $GLOBALS['mail'][0]['to'], 12 );
ck( 'told 1, students 1', array( $r['told'], $r['students'], $r['waiting'], $r['failed'], $r['braked'], $r['seeded'] ), array( 1, 1, 0, 0, 0, false ) );
ck( 'the ID is in the set afterwards', told_of( 'recMentorB000001' ), array( 'recStudB0000001', 'recStudB0000002' ) );
ck( 'the email is the catalog\'s student-assigned-mentor', $GLOBALS['mail'][0]['context'], 'student-assigned-mentor' );
ck( 'the subject counts and names nobody', $GLOBALS['mail'][0]['subject'], '[Example Site] 1 student assigned to you' );
ck( 'the subject holds neither the name nor the address', array( false !== strpos( $GLOBALS['mail'][0]['subject'], 'Ada' ), false !== strpos( $GLOBALS['mail'][0]['subject'], 'example.org' ) ), array( false, false ) );
ck( 'the body holds the line', false !== strpos( $GLOBALS['mail'][0]['body'], 'Ada Example, WordPress Credits Program 150h, Example University, starts 2 December 2026: ada@example.org' ), true );
ck( 'one new row reads 1 student', $GLOBALS['mail'][0]['values']['count'], '1 student' );
ck( 'the link is the Mentor Report Card', $GLOBALS['mail'][0]['values']['dashboard_link'], 'https://example.org/mentor-report-card/' );
ck( 'the site name is the site\'s', $GLOBALS['mail'][0]['values']['site_name'], 'Example Site' );
ck( 'the answer holds numbers and yes-or-no values only', array_map( 'gettype', $r ), array( 'seeded' => 'boolean', 'told' => 'integer', 'students' => 'integer', 'waiting' => 'integer', 'failed' => 'integer', 'braked' => 'integer', 'unsaved' => 'boolean' ) );
$r = go( $lists );
ck( 'a third run sends nothing', count( $GLOBALS['mail'] ), 0 );

echo "\n=== Two new students ===\n";
$lists['recMentorC000001']['rows'][] = row( 'recStudC0000003', 'Dee Example' );
$lists['recMentorC000001']['rows'][] = row( 'recStudC0000004', 'Eve Example' );
$r = go( $lists );
ck( 'one email', count( $GLOBALS['mail'] ), 1 );
ck( 'whose list has two lines', count( explode( "\n", $GLOBALS['mail'][0]['values']['students_list'] ) ), 2 );
ck( 'and the body holds both, one to a line', array( 1 === preg_match( '/^Dee Example, [^\n]*: dee@example\.org$/m', $GLOBALS['mail'][0]['body'] ), 1 === preg_match( '/^Eve Example, [^\n]*: eve@example\.org$/m', $GLOBALS['mail'][0]['body'] ) ), array( true, true ) );
ck( 'the real subject reads 2 students', $GLOBALS['mail'][0]['subject'], '[Example Site] 2 students assigned to you' );
ck( 'count reads 2 students', $GLOBALS['mail'][0]['values']['count'], '2 students' );
ck( 'told 1, students 2', array( $r['told'], $r['students'] ), array( 1, 2 ) );

echo "\n=== One student, two mentors ===\n";
$lists['recMentorA000001']['rows'][] = row( 'recStudShared01', 'Fay Example' );
$lists['recMentorB000001']['rows'][] = row( 'recStudShared01', 'Fay Example' );
$r = go( $lists );
ck( 'each mentor is told once', array_column( $GLOBALS['mail'], 'to' ), array( 11, 12 ) );
$r = go( $lists );
ck( 'and not again', count( $GLOBALS['mail'] ), 0 );

echo "\n=== A student moved from mentor A to mentor B ===\n";
$a_before = told_of( 'recMentorA000001' );
$lists['recMentorA000001']['rows'] = array_values( array_filter( $lists['recMentorA000001']['rows'], function ( $r ) { return 'recStudA0000001' !== $r['record_id']; } ) );
$lists['recMentorB000001']['rows'][] = row( 'recStudA0000001' );
$r = go( $lists );
ck( 'B is told, A is not', array_column( $GLOBALS['mail'], 'to' ), array( 12 ) );
ck( 'and A\'s set is unchanged', told_of( 'recMentorA000001' ), $a_before );

echo "\n=== A past student, and a test institution's ===\n";
$lists['recMentorC000001']['rows'][] = row( 'recStudPast0002', 'Gus Example', array( 'is_past' => true ) );
$r = go( $lists );
ck( 'a new past row sends nothing', count( $GLOBALS['mail'] ), 0 );
ck( 'and is remembered', in_array( 'recStudPast0002', told_of( 'recMentorC000001' ), true ), true );
ck( 'in one write', count( $GLOBALS['writes'] ), 1 );
foreach ( $lists['recMentorC000001']['rows'] as $i => $one ) {
	if ( 'recStudPast0002' === $one['record_id'] ) {
		$lists['recMentorC000001']['rows'][ $i ]['is_past'] = false;
	}
}
$r = go( $lists );
ck( 'that row current later: still nothing', count( $GLOBALS['mail'] ), 0 );
$lists['recMentorC000001']['rows'][] = row( 'recStudTest0001', 'Hal Example', array( 'institution' => 'TEST University' ) );
$r = go( $lists );
ck( 'a test institution\'s student sends nothing', count( $GLOBALS['mail'] ), 0 );
ck( 'and is remembered', in_array( 'recStudTest0001', told_of( 'recMentorC000001' ), true ), true );

echo "\n=== A mentor with no account, and a mentor new to the site ===\n";
$lists['recMentorD000001'] = mentor( 0, array( row( 'recStudD0000001', 'Ida Example' ) ) );
$r = go( $lists );
ck( 'no account: nothing sent', count( $GLOBALS['mail'] ), 0 );
ck( 'and nothing remembered', array_key_exists( 'recMentorD000001', get_option( WPCPM_Mentor_Assigned::OPT_TOLD )['told'] ), false );
ck( 'and nothing written', $GLOBALS['writes'], array() );
$lists['recMentorD000001']['user_id'] = 14;
$r = go( $lists );
ck( 'given an account, told then', array_column( $GLOBALS['mail'], 'to' ), array( 14 ) );
$lists['recMentorE000001'] = mentor( 15, array( row( 'recStudE0000001', 'Jo Example' ), row( 'recStudE0000002', 'Kit Example' ) ) );
$r = go( $lists );
ck( 'a mentor new to the site is told about both students', array( array_column( $GLOBALS['mail'], 'to' ), $r['students'] ), array( array( 15 ), 2 ) );

echo "\n=== Review Focus 2: a list that shrinks and comes back ===\n";
$keep = $lists['recMentorE000001']['rows'];
$lists['recMentorE000001']['rows'] = array();
$r = go( $lists );
ck( 'rows empty: nothing sent', count( $GLOBALS['mail'] ), 0 );
ck( 'and the set keeps the mentor', told_of( 'recMentorE000001' ), array( 'recStudE0000001', 'recStudE0000002' ) );
$lists['recMentorE000001']['rows'] = $keep;
$r = go( $lists );
ck( 'rows back: nothing sent', count( $GLOBALS['mail'] ), 0 );
$gone = $lists['recMentorE000001'];
unset( $lists['recMentorE000001'] );
$r = go( $lists );
ck( 'mentor missing from the run: nothing sent', count( $GLOBALS['mail'] ), 0 );
$lists['recMentorE000001'] = $gone;
$r = go( $lists );
ck( 'mentor back: nothing sent', count( $GLOBALS['mail'] ), 0 );
$lists['recMentorE000001']['user_id'] = 99;
$r = go( $lists );
ck( 'the same mentor record on another account: nothing sent', count( $GLOBALS['mail'] ), 0 );

echo "\n=== A refused send ===\n";
$lists['recMentorE000001']['rows'][] = row( 'recStudE0000003', 'Lu Example' );
$GLOBALS['take'] = false;
$r = go( $lists );
ck( 'failed 1', array( $r['failed'], $r['told'], $r['students'] ), array( 1, 0, 0 ) );
ck( 'the ID is not remembered', in_array( 'recStudE0000003', told_of( 'recMentorE000001' ), true ), false );
$GLOBALS['take'] = true;
$r = go( $lists );
ck( 'the next run sends again', array( count( $GLOBALS['mail'] ), $r['told'] ), array( 1, 1 ) );

echo "\n=== Review Focus 3: the mailer throws on the second email ===\n";
fresh();
$lists = field( 3 );
go( $lists );
$lists = with_new( $lists, 3 );
$GLOBALS['throw_at'] = 2;
$thrown = false;
try {
	go( $lists );
} catch ( RuntimeException $e ) {
	$thrown = true;
}
ck( 'the exception leaves run()', $thrown, true );
ck( 'the first mentor\'s IDs are already stored', told_of( 'recM00000000001' ), array( 'recN00000000001', 'recS0000000000001' ) );
ck( 'the second mentor\'s are not', told_of( 'recM00000000002' ), array( 'recS0000000000002' ) );
$GLOBALS['throw_at'] = 0;
$r = go( $lists );
ck( 'the next run tells the two left', array_column( $GLOBALS['mail'], 'to' ), array( 102, 103 ) );

echo "\n=== Review Focus 4: the switch off ===\n";
fresh();
$lists = field( 3 );
go( $lists );
$lists = with_new( $lists, 2 );
$GLOBALS['setting'] = false;
$r = go( $lists );
ck( 'off: nothing sent', count( $GLOBALS['mail'] ), 0 );
ck( 'and the new IDs are remembered', array( told_of( 'recM00000000001' ), told_of( 'recM00000000002' ) ), array( array( 'recN00000000001', 'recS0000000000001' ), array( 'recN00000000002', 'recS0000000000002' ) ) );
ck( 'in one write', count( $GLOBALS['writes'] ), 1 );
ck( 'the answer counts nothing', array( $r['told'], $r['students'], $r['waiting'], $r['failed'], $r['braked'] ), array( 0, 0, 0, 0, 0 ) );
$GLOBALS['setting'] = true;
$r = go( $lists );
ck( 'on in the next run: nothing sent for them', count( $GLOBALS['mail'] ), 0 );

echo "\n=== The ceiling ===\n";
fresh();
$lists = field( 60 );
go( $lists );
$lists = with_new( $lists, 27 );
$r = go( $lists );
ck( '27 mentors to tell: 25 emails', count( $GLOBALS['mail'] ), 25 );
ck( 'waiting 2', array( $r['told'], $r['waiting'], $r['braked'] ), array( 25, 2, 0 ) );
ck( 'told in record ID order', array( $GLOBALS['mail'][0]['to'], $GLOBALS['mail'][24]['to'] ), array( 101, 125 ) );
ck( 'the two waiting are not remembered', array( told_of( 'recM00000000026' ), told_of( 'recM00000000027' ) ), array( array( 'recS0000000000026' ), array( 'recS0000000000027' ) ) );
ck( 'one write per email', count( $GLOBALS['writes'] ), 25 );
$r = go( $lists );
ck( 'the next run sends the 2', array( array_column( $GLOBALS['mail'], 'to' ), $r['waiting'] ), array( array( 126, 127 ), 0 ) );

fresh();
$lists = field( 60 );
go( $lists );
$lists = with_new( $lists, 27 );
$GLOBALS['take'] = function ( $user_id ) { return 101 !== $user_id; };
$r = go( $lists );
ck( 'a refused email does not use up the ceiling: 25 attempts, 24 told, 1 failed', array( count( $GLOBALS['mail'] ), $r['told'], $r['failed'], $r['waiting'] ), array( 25, 24, 1, 2 ) );

fresh();
$lists = field( 60 );
go( $lists );
$lists = with_new( $lists, 27 );
$GLOBALS['take'] = false;
$r = go( $lists );
ck( 'a broken mailer stops after 25 attempts', array( count( $GLOBALS['mail'] ), $r['told'], $r['failed'], $r['waiting'] ), array( 25, 0, 25, 2 ) );
ck( 'and writes once, at the end: only the refused list, nothing told', array( count( $GLOBALS['writes'] ), count( get_option( 'wpcpm_mentees_told' )['failed'] ), told_of( 'recM00000000001' ) ), array( 1, 25, array( 'recS0000000000001' ) ) );

echo "\n=== The brake ===\n";
fresh();
$lists = field( 60 );
go( $lists );
$lists = with_new( $lists, 31 );
$r = go( $lists );
ck( '31 of 60 to tell: nothing sent', count( $GLOBALS['mail'] ), 0 );
ck( 'braked 31', array( $r['braked'], $r['told'], $r['waiting'] ), array( 31, 0, 0 ) );
ck( 'nothing remembered', told_of( 'recM00000000001' ), array( 'recS0000000000001' ) );
ck( 'nothing written', $GLOBALS['writes'], array() );
$r = go( $lists, array( 'by_hand' => true ) );
ck( 'by hand: 25 sent, waiting 6', array( count( $GLOBALS['mail'] ), $r['told'], $r['waiting'], $r['braked'] ), array( 25, 25, 6, 0 ) );

fresh();
$lists = field( 30 );
go( $lists );
$lists = with_new( $lists, 19 );
$r = go( $lists );
ck( '19 of 30 to tell: sent, under the brake\'s minimum', array( count( $GLOBALS['mail'] ), $r['braked'] ), array( 19, 0 ) );

fresh();
$lists = field( 60 );
go( $lists );
$lists = with_new( $lists, 31 );
$lists['recM00000000001']['rows'][] = row( 'recPastNew00001', 'Max Example', array( 'is_past' => true ) );
$r = go( $lists );
ck( 'under the brake a new past row is still remembered', array( $r['braked'], in_array( 'recPastNew00001', told_of( 'recM00000000001' ), true ), in_array( 'recN00000000001', told_of( 'recM00000000001' ), true ) ), array( 31, true, false ) );

echo "\n=== alive ===\n";
fresh();
$lists = field( 10 );
go( $lists );
$lists = with_new( $lists, 3 );
$asked = 0;
$r = go( $lists, array( 'alive' => function () use ( &$asked ) { ++$asked; return false; } ) );
ck( 'alive false before the second email: one sent, the rest waiting', array( count( $GLOBALS['mail'] ), $r['told'], $r['waiting'] ), array( 1, 1, 2 ) );
ck( 'and alive was not asked before the first', $asked, 1 );


echo "\n=== A refused write stops the sending ===\n";
fresh();
$lists = field( 3 );
go( $lists );
$lists = with_new( $lists, 3 );
$before = get_option( WPCPM_Mentor_Assigned::OPT_TOLD );
$GLOBALS['refuse_write'] = true;
$r = go( $lists );
ck( 'one email, and the two others wait', array( count( $GLOBALS['mail'] ), $r['told'], $r['students'], $r['waiting'], $r['failed'], $r['braked'] ), array( 1, 1, 1, 2, 0, 0 ) );
ck( 'one write was tried, and nothing more', $GLOBALS['refused'], array( 'wpcpm_mentees_told' ) );
ck( 'and the stored set is as it was', get_option( WPCPM_Mentor_Assigned::OPT_TOLD ), $before );

echo "\n=== The first run reads the stored lists too ===\n";
fresh();
$GLOBALS['umeta'][21] = array( 'wpcpm_mentor_record_id' => ' recMentorZ000001 ', 'wpcpm_mentees' => array( row( 'recStudZ0000001', 'Zed Example' ), row( '', 'Nob Example' ), 'junk' ) );
$GLOBALS['umeta'][22] = array( 'wpcpm_mentees' => array( row( 'recStudY0000001', 'Yan Example' ) ) );
$GLOBALS['umeta'][23] = array( 'wpcpm_mentor_record_id' => 'recMentorX000001', 'wpcpm_mentees' => 'not a list' );
$lists = field( 2 );
$r = go( $lists );
ck( 'seeded, nothing sent', array( $r['seeded'], count( $GLOBALS['mail'] ) ), array( true, 0 ) );
ck( 'a mentor this read missed is seeded from their account\'s stored list', told_of( 'recMentorZ000001' ), array( 'recStudZ0000001' ) );
ck( 'an account with no mentor record ID is skipped', array_key_exists( '', get_option( WPCPM_Mentor_Assigned::OPT_TOLD )['told'] ) || in_array( 'recStudY0000001', array_merge( array(), ...array_values( get_option( WPCPM_Mentor_Assigned::OPT_TOLD )['told'] ) ), true ), false );
ck( 'and this run\'s rows are seeded beside it', told_of( 'recM00000000001' ), array( 'recS0000000000001' ) );
$lists['recMentorZ000001'] = mentor( 21, array( row( 'recStudZ0000001', 'Zed Example' ) ) );
$r = go( $lists );
ck( 'the next full run tells that mentor nothing', count( $GLOBALS['mail'] ), 0 );

fresh();
$r = go( array( 'recMentorQ000001' => mentor( 0, array( row( 'recStudQ0000001' ) ) ), 'recMentorR000001' => mentor( 31, array() ) ) );
ck( 'a first run with nothing to seed answers no seed and sends nothing', array( $r['seeded'], count( $GLOBALS['mail'] ) ), array( false, 0 ) );
ck( 'and writes nothing: the option stays absent', array( $GLOBALS['writes'], array_key_exists( 'wpcpm_mentees_told', $GLOBALS['opts'] ) ), array( array(), false ) );
$r = go( array() );
ck( 'nor does an empty read', array( $r['seeded'], $GLOBALS['writes'] ), array( false, array() ) );
$r = go( with_new( field( 2 ), 2 ) );
ck( 'the next run with data seeds silently', array( $r['seeded'], count( $GLOBALS['mail'] ), told_of( 'recM00000000001' ) ), array( true, 0, array( 'recN00000000001', 'recS0000000000001' ) ) );

echo "\n=== The stored lists, read before the sync replaces them ===\n";
fresh();
$GLOBALS['umeta'][21] = array( 'wpcpm_mentor_record_id' => ' recMentorZ000001 ', 'wpcpm_mentees' => array( row( ' recStudZ0000001 ', 'Zed Example' ), row( '', 'Nob Example' ), 'junk' ) );
$GLOBALS['umeta'][22] = array( 'wpcpm_mentees' => array( row( 'recStudY0000001', 'Yan Example' ) ) );
$GLOBALS['umeta'][23] = array( 'wpcpm_mentor_record_id' => 'recMentorX000001', 'wpcpm_mentees' => 'not a list' );
$GLOBALS['umeta'][24] = array( 'wpcpm_mentor_record_id' => 'recMentorW000001', 'wpcpm_mentees' => array( row( 'recStudW0000001' ), row( 'recStudW0000002' ) ) );
ck( 'stored_lists(): record ID => report IDs only, trimmed, an account with no record ID or no ID skipped',
	assigned_call( 'stored_lists' ),
	array( 'recMentorZ000001' => array( 'recStudZ0000001' ), 'recMentorW000001' => array( 'recStudW0000001', 'recStudW0000002' ) ) );
ck( 'has_baseline() is false with no set', assigned_call( 'has_baseline' ), false );
$GLOBALS['opts']['wpcpm_mentees_told'] = array( 'v' => 9, 'seeded' => 1, 'told' => array() );
ck( 'and with a set of another version', assigned_call( 'has_baseline' ), false );
$GLOBALS['opts']['wpcpm_mentees_told'] = array( 'v' => 1, 'seeded' => 1, 'told' => 'junk' );
ck( 'and with a set whose told is not a list', assigned_call( 'has_baseline' ), false );
unset( $GLOBALS['opts']['wpcpm_mentees_told'] );

fresh();
$r = go( field( 2 ), array( 'known' => array( ' recMentorK000001 ' => array( ' recStudK0000001 ', '', 7 ), 'recM00000000001' => array( 'recStudK0000009' ), '' => array( 'recStudK0000008' ), 'recMentorJ000001' => 'junk' ) ) );
ck( 'run() with known: seeded, nothing sent', array( $r['seeded'], count( $GLOBALS['mail'] ) ), array( true, 0 ) );
ck( 'a mentor known before the sync replaced their list is seeded', told_of( 'recMentorK000001' ), array( '7', 'recStudK0000001' ) );
ck( 'known is unioned with this run\'s rows', told_of( 'recM00000000001' ), array( 'recS0000000000001', 'recStudK0000009' ) );
ck( 'an entry with no record ID, or not a list, adds nothing', array( array_key_exists( 'recMentorJ000001', get_option( WPCPM_Mentor_Assigned::OPT_TOLD )['told'] ), in_array( 'recStudK0000008', array_merge( array(), ...array_values( get_option( WPCPM_Mentor_Assigned::OPT_TOLD )['told'] ) ), true ) ), array( false, false ) );
ck( 'has_baseline() is true once the set is written', assigned_call( 'has_baseline' ), true );
$lists = field( 2 );
$lists['recMentorK000001'] = mentor( 41, array( row( 'recStudK0000001', 'Kit Example' ) ) );
$r = go( $lists );
ck( 'the next run tells that mentor nothing', count( $GLOBALS['mail'] ), 0 );
$r = go( field( 2 ), array( 'known' => array( 'recMentorL000001' => array( 'recStudL0000001' ) ) ) );
ck( 'known is ignored once a baseline exists', array( count( $GLOBALS['mail'] ), told_of( 'recMentorL000001' ), $GLOBALS['writes'] ), array( 0, array(), array() ) );

fresh();
$r = go( array(), array( 'known' => array( 'recMentorK000001' => array( 'recStudK0000001' ) ) ) );
ck( 'a first run with only known seeds it', array( $r['seeded'], told_of( 'recMentorK000001' ) ), array( true, array( 'recStudK0000001' ) ) );

echo "\n=== The quiet way past the brake: the switch off ===\n";
fresh();
$lists = field( 60 );
go( $lists );
$lists = with_new( $lists, 31 );
$GLOBALS['setting'] = false;
$r = go( $lists );
ck( 'off: the brake is not applied, braked 0, nothing sent', array( $r['braked'], count( $GLOBALS['mail'] ), $r['told'], $r['waiting'] ), array( 0, 0, 0, 0 ) );
ck( 'every new ID of every mentor is remembered', array( told_of( 'recM00000000001' ), told_of( 'recM00000000031' ) ), array( array( 'recN00000000001', 'recS0000000000001' ), array( 'recN00000000031', 'recS0000000000031' ) ) );
ck( 'in one write', count( $GLOBALS['writes'] ), 1 );
$GLOBALS['setting'] = true;
$r = go( $lists );
ck( 'on again: the next run tells nobody about them', array( count( $GLOBALS['mail'] ), $r['braked'] ), array( 0, 0 ) );

echo "\n=== A damaged option ===\n";
fresh();
$GLOBALS['opts']['wpcpm_mentees_told'] = array( 'v' => 1, 'seeded' => 5, 'told' => 'damaged' );
$r = go( with_new( field( 2 ), 2 ) );
ck( 'told not an array: seeded again, nothing sent', array( $r['seeded'], count( $GLOBALS['mail'] ), told_of( 'recM00000000002' ) ), array( true, 0, array( 'recN00000000002', 'recS0000000000002' ) ) );

fresh();
$GLOBALS['opts']['wpcpm_mentees_told'] = array( 'v' => 1, 'seeded' => 5, 'told' => array( 'recM00000000001' => 'damaged', ' recM00000000002 ' => array( 'recS0000000000002' ) ) );
$r = go( with_new( field( 2 ), 2 ) );
ck( 'one mentor\'s entry not a list: their list is taken in silently, the other mentor is told', array( array_column( $GLOBALS['mail'], 'to' ), $r['told'] ), array( array( 102 ), 1 ) );
ck( 'every row of that mentor is remembered', told_of( 'recM00000000001' ), array( 'recN00000000001', 'recS0000000000001' ) );
ck( 'a stored mentor ID is read trimmed', told_of( 'recM00000000002' ), array( 'recN00000000002', 'recS0000000000002' ) );

fresh();
$lists = field( 2 );
go( $lists );
$r = go( array( ' recM00000000001 ' => mentor( 101, array( row( 'recS0000000000001', 'Ben Example' ), row( 'recNew000000001', 'Ole Example' ) ) ) ) );
ck( 'a mentor ID from the lists is read trimmed', array( count( $GLOBALS['mail'] ), told_of( 'recM00000000001' ), array_key_exists( ' recM00000000001 ', get_option( 'wpcpm_mentees_told' )['told'] ) ), array( 1, array( 'recNew000000001', 'recS0000000000001' ), false ) );

echo "\n=== Mentors whose email was refused go last at the next sync ===\n";

/** The mentor record IDs the option holds as refused, sorted. */
function failed_of() {
	$opt = get_option( WPCPM_Mentor_Assigned::OPT_TOLD );
	$ids = isset( $opt['failed'] ) && is_array( $opt['failed'] ) ? array_values( $opt['failed'] ) : array();
	sort( $ids );
	return $ids;
}

/** The mentor record IDs of a field, from `$from` to `$to`. */
function mentor_ids( $from, $to ) {
	$ids = array();
	for ( $i = $from; $i <= $to; $i++ ) {
		$ids[] = sprintf( 'recM%011d', $i );
	}
	return $ids;
}

// (a) 26 to tell, and the mailer refuses the first 25 by record ID.
fresh();
$lists = field( 60 );
go( $lists );
$lists = with_new( $lists, 26 );
$GLOBALS['take'] = function ( $user_id ) { return $user_id > 125; };
$r = go( $lists );
ck( '(a) run 1: the first 25 by record ID are attempted and refused, mentor 26 waits', array( array_column( $GLOBALS['mail'], 'to' ), $r['told'], $r['failed'], $r['waiting'] ), array( range( 101, 125 ), 0, 25, 1 ) );
ck( '(a) run 1: failed holds those 25', failed_of(), mentor_ids( 1, 25 ) );
ck( '(a) run 1: mentor 26 is not remembered', told_of( 'recM00000000026' ), array( 'recS0000000000026' ) );
$r = go( $lists );
ck( '(a) run 2: mentor 26 first, and emailed, then 24 of the failed', array( array_column( $GLOBALS['mail'], 'to' ), $r['told'], $r['failed'], $r['waiting'] ), array( array_merge( array( 126 ), range( 101, 124 ) ), 1, 24, 1 ) );
ck( '(a) run 2: mentor 26 is remembered', told_of( 'recM00000000026' ), array( 'recN00000000026', 'recS0000000000026' ) );
ck( '(a) run 2: failed holds the 24 refused and the one not attempted', failed_of(), mentor_ids( 1, 25 ) );
// (e) in the same run.
$to = array_column( $GLOBALS['mail'], 'to' );
ck( '(e) run 2: nobody attempted twice, and no more than the ceiling', array( count( $to ) === count( array_unique( $to ) ), count( $to ) <= WPCPM_Mentor_Assigned::MAX_EMAILS ), array( true, true ) );

// (b) A mentor in failed whose email is then accepted leaves failed.
fresh();
$lists = field( 5 );
go( $lists );
$lists = with_new( $lists, 2 );
$GLOBALS['take'] = function ( $user_id ) { return 101 !== $user_id; };
go( $lists );
ck( '(b) the refused mentor is in failed', failed_of(), array( 'recM00000000001' ) );
$GLOBALS['take'] = true;
$r = go( $lists );
ck( '(b) emailed at the next run, and gone from failed', array( array_column( $GLOBALS['mail'], 'to' ), $r['told'], failed_of() ), array( array( 101 ), 1, array() ) );

// (c) A mentor in failed who is no longer pending leaves failed.
fresh();
$lists = field( 5 );
go( $lists );
$lists = with_new( $lists, 2 );
$GLOBALS['take'] = false;
go( $lists );
ck( '(c) both refused mentors are in failed', failed_of(), array( 'recM00000000001', 'recM00000000002' ) );
$lists['recM00000000001']['rows'] = array( row( 'recS0000000000001', 'Ben Example' ) );
$r = go( $lists );
ck( '(c) the mentor with nobody new leaves failed; the one refused again stays', array( array_column( $GLOBALS['mail'], 'to' ), failed_of() ), array( array( 102 ), array( 'recM00000000002' ) ) );

// (d) A set stored without failed behaves as before.
fresh();
$GLOBALS['opts']['wpcpm_mentees_told'] = array(
	'v'      => 1,
	'seeded' => 5,
	'told'   => array(
		'recM00000000001' => array( 'recS0000000000001' ),
		'recM00000000002' => array( 'recS0000000000002' ),
		'recM00000000003' => array( 'recS0000000000003' ),
	),
);
$r = go( with_new( field( 3 ), 3 ) );
ck( '(d) no failed key: told in record ID order, as before', array( $r['seeded'], array_column( $GLOBALS['mail'], 'to' ), $r['told'], $r['failed'], failed_of() ), array( false, array( 101, 102, 103 ), 3, 0, array() ) );

// (e) A stored failed list with repeats, padding and junk attempts nobody twice.
fresh();
$lists = field( 60 );
go( $lists );
$lists = with_new( $lists, 28 );
$stored           = get_option( WPCPM_Mentor_Assigned::OPT_TOLD );
$stored['failed'] = array_merge( mentor_ids( 1, 28 ), array( ' recM00000000001 ', 'recM00000000002', null, array(), 'recNobody000001' ) );
$GLOBALS['opts']['wpcpm_mentees_told'] = $stored;
$GLOBALS['take'] = false;
$r  = go( $lists );
$to = array_column( $GLOBALS['mail'], 'to' );
ck( '(e) a failed list with repeats and junk: 25 attempts, each mentor once', array( count( $to ), count( array_unique( $to ) ), $to ), array( 25, 25, range( 101, 125 ) ) );
ck( '(e) and failed is read clean: the 28 still pending, once each', failed_of(), mentor_ids( 1, 28 ) );

echo "\n=== Damage is taken in silently ===\n";

// (f) A set whose told is empty is not a set.
fresh();
$GLOBALS['opts']['wpcpm_mentees_told'] = array( 'v' => 1, 'seeded' => 5, 'told' => array() );
ck( '(f) an empty told is no baseline', assigned_call( 'has_baseline' ), false );
$r = go( field( 5 ) );
ck( '(f) an empty told: seeded again, nothing sent', array( $r['seeded'], count( $GLOBALS['mail'] ) ), array( true, 0 ) );
ck( '(f) and the set holds the current students', array( told_of( 'recM00000000001' ), told_of( 'recM00000000005' ) ), array( array( 'recS0000000000001' ), array( 'recS0000000000005' ) ) );

// (g) An entry that is a list of nothing usable is damaged.
fresh();
$GLOBALS['opts']['wpcpm_mentees_told'] = array(
	'v'      => 1,
	'seeded' => 5,
	'told'   => array(
		'recM00000000001' => array( null, array() ),
		'recM00000000002' => array( 'recS0000000000002' ),
		'recM00000000003' => array( 'recS0000000000003' ),
	),
);
$lists = field( 3 );
$lists['recM00000000001']['rows'] = array( row( 'recS0000000000001', 'Ben Example' ), row( 'recG00000000001', 'Gus Example' ), row( 'recG00000000002', 'Gia Example' ) );
$lists['recM00000000002']['rows'][] = row( 'recN00000000002', 'Cy Example' );
$r = go( $lists );
ck( '(g) an entry of only junk: no mail to that mentor, another mentor\'s new student still told', array( array_column( $GLOBALS['mail'], 'to' ), $r['told'] ), array( array( 102 ), 1 ) );
ck( '(g) the three IDs are remembered', told_of( 'recM00000000001' ), array( 'recG00000000001', 'recG00000000002', 'recS0000000000001' ) );

// (h) An entry that is a genuinely empty list: a known mentor with no students.
fresh();
$GLOBALS['opts']['wpcpm_mentees_told'] = array(
	'v'      => 1,
	'seeded' => 5,
	'told'   => array(
		'recM00000000001' => array(),
		'recM00000000002' => array( 'recS0000000000002' ),
	),
);
$r = go( field( 2 ) );
ck( '(h) an empty entry and a first student: emailed', array( array_column( $GLOBALS['mail'], 'to' ), $r['students'] ), array( array( 101 ), 1 ) );

// (i) An entry with some usable IDs and some junk keeps its usable IDs.
fresh();
$GLOBALS['opts']['wpcpm_mentees_told'] = array(
	'v'      => 1,
	'seeded' => 5,
	'told'   => array(
		'recM00000000001' => array( 'recA', null ),
		'recM00000000002' => array( 'recS0000000000002' ),
	),
);
$lists = field( 2 );
$lists['recM00000000001']['rows'] = array( row( 'recA', 'Ann Example' ), row( 'recB', 'Bob Example' ) );
$r = go( $lists );
$body = isset( $GLOBALS['mail'][0]['body'] ) ? $GLOBALS['mail'][0]['body'] : '';
ck( '(i) some junk beside a usable ID: only the new student is announced', array( array_column( $GLOBALS['mail'], 'to' ), $r['students'], false !== strpos( $body, 'Bob Example' ), false !== strpos( $body, 'Ann Example' ) ), array( array( 101 ), 1, true, false ) );

echo "\n=== A set that could not be saved is said, and tried again ===\n";

// (j) The first run, with the write refused.
fresh();
$GLOBALS['refuse_write'] = true;
$r = go( field( 3 ) );
ck( '(j) a refused seed: not seeded, unsaved, no mail, no set stored', array( $r['seeded'], $r['unsaved'] ?? null, count( $GLOBALS['mail'] ), array_key_exists( 'wpcpm_mentees_told', $GLOBALS['opts'] ) ), array( false, true, 0, false ) );
$GLOBALS['refuse_write'] = false;
$r = go( field( 3 ) );
ck( '(j) the next run with writes working seeds', array( $r['seeded'], $r['unsaved'] ?? null, count( $GLOBALS['mail'] ), told_of( 'recM00000000003' ) ), array( true, false, 0, array( 'recS0000000000003' ) ) );

// (k) The switch off, one new student, the write refused.
fresh();
$lists = field( 3 );
go( $lists );
$lists = with_new( $lists, 1 );
$GLOBALS['setting']      = false;
$GLOBALS['refuse_write'] = true;
$r = go( $lists );
ck( '(k) switch off and the write refused: unsaved, no mail', array( $r['unsaved'] ?? null, count( $GLOBALS['mail'] ) ), array( true, 0 ) );
$GLOBALS['refuse_write'] = false;
$r = go( $lists );
ck( '(k) the next run, still off, remembers the student', array( $r['unsaved'] ?? null, told_of( 'recM00000000001' ) ), array( false, array( 'recN00000000001', 'recS0000000000001' ) ) );
$GLOBALS['setting'] = true;
go( $lists );
ck( '(k) and a run with the switch on sends nothing', count( $GLOBALS['mail'] ), 0 );

// The brake's write refused.
fresh();
$lists = field( 60 );
go( $lists );
$lists = with_new( $lists, 31 );
$lists['recM00000000001']['rows'][] = row( 'recPastNew00001', 'Max Example', array( 'is_past' => true ) );
$GLOBALS['refuse_write'] = true;
$r = go( $lists );
ck( 'under the brake a refused write is unsaved too, and nothing is sent', array( $r['braked'], $r['unsaved'] ?? null, count( $GLOBALS['mail'] ) ), array( 31, true, 0 ) );

// (l) The sending path.
fresh();
$lists = field( 3 );
go( $lists );
$GLOBALS['refuse_write'] = true;
$r = go( with_new( $lists, 3 ) );
ck( '(l) a refused write after an accepted email: unsaved, and the sending stops', array( $r['unsaved'] ?? null, count( $GLOBALS['mail'] ), $r['waiting'] ), array( true, 1, 2 ) );
fresh();
$lists = field( 3 );
go( $lists );
$GLOBALS['take']         = false;
$GLOBALS['refuse_write'] = true;
$r = go( with_new( $lists, 1 ) );
ck( '(l) only the refused list\'s write refused at the end: not unsaved', array( $r['unsaved'] ?? null, $r['failed'], $GLOBALS['refused'] ), array( false, 1, array( 'wpcpm_mentees_told' ) ) );
fresh();
$lists = field( 3 );
go( $lists );
$r = go( with_new( $lists, 2 ) );
ck( '(l) writes that work: not unsaved', array( $r['unsaved'] ?? null, $r['told'] ), array( false, 2 ) );

echo "\n=== The ceiling holds across a sync that runs its last step again ===\n";

/** 60 mentors seeded, each with one new student. */
function sixty_new() {
	$lists = field( 60 );
	go( $lists );
	return with_new( $lists, 60 );
}

/** Run, and say whether the mailer threw out of it. */
function go_catching( array $lists, array $options ) {
	try {
		go( $lists, $options );
	} catch ( RuntimeException $e ) {
		return true;
	}
	return false;
}

// (n) 24 accepted, then the mailer throws; the same sync's last step runs again.
fresh();
$lists = sixty_new();
$GLOBALS['throw_at'] = 25;
$thrown = go_catching( $lists, array( 'by_hand' => true, 'run' => 1000 ) );
ck( '(n) 24 accepted, then the mailer throws', array( $thrown, count( $GLOBALS['mail'] ) ), array( true, 24 ) );
$GLOBALS['throw_at'] = 0;
$r = go( $lists, array( 'by_hand' => true, 'run' => 1000 ) );
ck( '(n) the same run again sends 1 more: 25 in all', array( count( $GLOBALS['mail'] ), $r['told'] ), array( 1, 1 ) );
$stored = get_option( WPCPM_Mentor_Assigned::OPT_TOLD );
ck( '(n) the set keeps the run and what it sent', isset( $stored['run'] ) ? $stored['run'] : null, array( 'id' => 1000, 'sent' => 25 ) );
$r = go( $lists, array( 'by_hand' => true, 'run' => 1000 ) );
ck( '(n) and a third time sends nothing', array( count( $GLOBALS['mail'] ), $r['told'] ), array( 0, 0 ) );

// (o) Another run starts a fresh budget.
$r = go( $lists, array( 'by_hand' => true, 'run' => 2000 ) );
ck( '(o) another run starts a fresh budget of 25', array( count( $GLOBALS['mail'] ), $r['told'] ), array( 25, 25 ) );
ck( '(o) under its own id', get_option( WPCPM_Mentor_Assigned::OPT_TOLD )['run'] ?? null, array( 'id' => 2000, 'sent' => 25 ) );

// (p) Without the option, as today.
fresh();
$lists = sixty_new();
$a = go( $lists, array( 'by_hand' => true ) );
$n = count( $GLOBALS['mail'] );
$b = go( $lists, array( 'by_hand' => true ) );
ck( '(p) no run given: two calls send 25 and 25', array( $n, count( $GLOBALS['mail'] ), $a['told'], $b['told'] ), array( 25, 25, 25, 25 ) );

echo "\n=== The last write of a run, and the count a run answers ===\n";

// (t) Rows remembered silently, and the run's one write refused: it is said.
fresh();
$lists = field( 3 );
go( $lists );
$lists['recM00000000001']['rows'][] = row( 'recPastNew00002', 'Max Example', array( 'is_past' => true ) );
$GLOBALS['refuse_write'] = true;
$r = go( $lists );
ck( '(t) a past row to remember and the write refused: unsaved, no mail', array( $r['unsaved'] ?? null, count( $GLOBALS['mail'] ) ), array( true, 0 ) );
$GLOBALS['refuse_write'] = false;
$r = go( $lists );
ck( '(t) the next run remembers it and says nothing', array( $r['unsaved'] ?? null, in_array( 'recPastNew00002', (array) told_of( 'recM00000000001' ), true ) ), array( false, true ) );

// (u) The answer counts every email accepted under the run.
fresh();
$lists = sixty_new();
$GLOBALS['throw_at'] = 25;
go_catching( $lists, array( 'by_hand' => true, 'run' => 1000 ) );
$GLOBALS['throw_at'] = 0;
$r = go( $lists, array( 'by_hand' => true, 'run' => 1000 ) );
ck( '(u) the step run again answers this call\'s 1 and the run\'s 25', array( $r['told'], $r['run_sent'] ?? null ), array( 1, 25 ) );
$r = go( $lists, array( 'by_hand' => true ) );
ck( '(u) no run given: the answer holds no count of a run', array_key_exists( 'run_sent', $r ), false );

// (v) Refused mentors take turns: more of them than one run tries, and then one's email works again.
fresh();
$lists = field( 60 );
go( $lists );
$lists = with_new( $lists, 26 );
$GLOBALS['take'] = false;
go( $lists ); // Run 1: mentors 1 to 25 tried and refused, mentor 26 waits.
go( $lists ); // Run 2: mentor 26 first and refused, then 24 of the others; mentor 25 is not tried.
$GLOBALS['take'] = function ( $user_id ) { return 126 === $user_id; };
$r = go( $lists );
ck( '(v) run 3: the one not tried last time goes first, then the one refused longest ago', array_slice( array_column( $GLOBALS['mail'], 'to' ), 0, 2 ), array( 125, 126 ) );
ck( '(v) run 3: the mentor whose email works again is emailed', array( $r['told'], in_array( 'recN00000000026', (array) told_of( 'recM00000000026' ), true ) ), array( 1, true ) );
$to = array_column( $GLOBALS['mail'], 'to' );
ck( '(v) run 3: nobody tried twice, and no more than the ceiling', array( count( $to ) === count( array_unique( $to ) ), count( $to ) ), array( true, 25 ) );

// (w) The switch turned off before an interrupted run's step runs again: its count is still answered.
fresh();
$lists = sixty_new();
$GLOBALS['throw_at'] = 3;
go_catching( $lists, array( 'by_hand' => true, 'run' => 1000 ) );
$GLOBALS['throw_at'] = 0;
$GLOBALS['setting']  = false;
$r = go( $lists, array( 'by_hand' => true, 'run' => 1000 ) );
ck( '(w) switched off before the step runs again: nothing sent, and the run still answers its 2', array( count( $GLOBALS['mail'] ), $r['run_sent'] ?? null ), array( 0, 2 ) );

echo "\n=== A set with no usable entry is not a set ===\n";

// (q) Only a blank mentor key.
fresh();
$GLOBALS['opts']['wpcpm_mentees_told'] = array( 'v' => 1, 'seeded' => 5, 'told' => array( ' ' => array( 'recOld' ) ) );
ck( '(q) a blank mentor key alone is no baseline', assigned_call( 'has_baseline' ), false );
$r = go( field( 5 ) );
ck( '(q) seeded again, no mail', array( $r['seeded'], count( $GLOBALS['mail'] ), told_of( 'recM00000000005' ) ), array( true, 0, array( 'recS0000000000005' ) ) );

// (r) Only damaged entries.
foreach ( array( false, 'junk', array( null ), array() ) as $junk ) {
	fresh();
	$GLOBALS['opts']['wpcpm_mentees_told'] = array( 'v' => 1, 'seeded' => 5, 'told' => array( 'recA' => $junk ) );
	$base = assigned_call( 'has_baseline' );
	$r    = go( field( 3 ) );
	ck( '(r) an entry of ' . str_replace( "\n", '', var_export( $junk, true ) ) . ' alone: no baseline, seeded, no mail', array( $base, $r['seeded'], count( $GLOBALS['mail'] ) ), array( false, true, 0 ) );
}

// (s) One damaged entry among good ones is still a set.
fresh();
$GLOBALS['opts']['wpcpm_mentees_told'] = array( 'v' => 1, 'seeded' => 5, 'told' => array( 'recM00000000001' => 'junk', 'recM00000000002' => array( 'recS0000000000002' ) ) );
ck( '(s) one damaged entry among good ones: still a baseline', assigned_call( 'has_baseline' ), true );
$r = go( with_new( field( 2 ), 2 ) );
ck( '(s) not seeded; the damaged mentor is taken in, the other told', array( $r['seeded'], array_column( $GLOBALS['mail'], 'to' ) ), array( false, array( 102 ) ) );

echo "\n=== Boundaries ===\n";
fresh();
$lists = field( 40 );
go( $lists );
$r = go( with_new( $lists, 20 ) );
ck( '20 to tell of 40 with students: sent', array( count( $GLOBALS['mail'] ), $r['braked'] ), array( 20, 0 ) );
fresh();
$lists = field( 39 );
go( $lists );
$r = go( with_new( $lists, 20 ) );
ck( '20 of 39: held', array( count( $GLOBALS['mail'] ), $r['braked'] ), array( 0, 20 ) );
fresh();
$lists = field( 60 );
go( $lists );
$r = go( with_new( $lists, 25 ) );
ck( 'exactly 25 to tell: 25 sent, none waiting', array( count( $GLOBALS['mail'] ), $r['told'], $r['waiting'] ), array( 25, 25, 0 ) );

foreach ( array( array( '1', 1 ), array( 1, 1 ), array( '', 0 ), array( null, 0 ) ) as $case ) {
	fresh();
	$lists = field( 2 );
	go( $lists );
	$GLOBALS['setting'] = $case[0];
	go( with_new( $lists, 1 ) );
	ck( 'the setting read as ' . var_export( $case[0], true ), count( $GLOBALS['mail'] ), $case[1] );
}

fresh();
$lists = field( 3 );
go( $lists );
$asked = 0;
$r = go( with_new( $lists, 1 ), array( 'alive' => function () use ( &$asked ) { ++$asked; return true; } ) );
ck( 'a single mentor to tell: alive is never asked', array( count( $GLOBALS['mail'] ), $asked ), array( 1, 0 ) );

fresh();
$lists = field( 5 );
go( $lists );
$r = go( with_new( $lists, 3 ), array( 'alive' => 'not a function' ) );
ck( 'alive given but not callable reads false: one sent, the rest wait', array( count( $GLOBALS['mail'] ), $r['told'], $r['waiting'] ), array( 1, 1, 2 ) );

echo "\n=== The link with no Mentor Report Card ===\n";
fresh();
$lists = field( 2 );
go( $lists );
$lists = with_new( $lists, 1 );
$GLOBALS['card'] = '';
go( $lists );
ck( 'the home address', $GLOBALS['mail'][0]['values']['dashboard_link'], 'https://example.org/' );

echo "\n=== Another version of the option ===\n";
fresh();
$GLOBALS['opts']['wpcpm_mentees_told'] = array( 'v' => 2, 'seeded' => 1, 'told' => array() );
$r = go( with_new( field( 2 ), 2 ) );
ck( 'is treated as none: seeded, nothing sent', array( $r['seeded'], count( $GLOBALS['mail'] ) ), array( true, 0 ) );
ck( 'and replaced by version 1', get_option( 'wpcpm_mentees_told' )['v'], 1 );

echo "\n=== Rows with no record ID ===\n";
fresh();
$lists = field( 2 );
go( $lists );
$lists['recM00000000001']['rows'][] = row( '', 'No Example' );
$lists['recM00000000001']['rows'][] = array( 'name' => 'Nil Example', 'is_past' => false );
$r = go( $lists );
ck( 'are ignored', array( count( $GLOBALS['mail'] ), $GLOBALS['writes'] ), array( 0, array() ) );

echo "\n=== Review Focus 5: one student's line ===\n";
$GLOBALS['now'] = gmmktime( 12, 0, 0, 11, 13, 2026 );
ck( 'a full row', WPCPM_Mentor_Assigned::line( row( 'recX', 'Ada Example' ) ), 'Ada Example, WordPress Credits Program 150h, Example University, starts 2 December 2026: ada@example.org' );
ck( 'no institution and no start date', WPCPM_Mentor_Assigned::line( row( 'recX', 'Ada Example', array( 'institution' => '', 'start' => '' ) ) ), 'Ada Example, WordPress Credits Program 150h: ada@example.org' );
ck( 'no institution', WPCPM_Mentor_Assigned::line( row( 'recX', 'Ada Example', array( 'institution' => '  ' ) ) ), 'Ada Example, WordPress Credits Program 150h, starts 2 December 2026: ada@example.org' );
ck( 'a name with a line break is one line', WPCPM_Mentor_Assigned::line( row( 'recX', "Ada\r\nExample", array( 'email' => 'ada@example.org' ) ) ), 'Ada Example, WordPress Credits Program 150h, Example University, starts 2 December 2026: ada@example.org' );
ck( 'angle brackets kept as typed', WPCPM_Mentor_Assigned::line( row( 'recX', 'Ada <Example>', array( 'email' => 'ada@example.org' ) ) ), 'Ada <Example>, WordPress Credits Program 150h, Example University, starts 2 December 2026: ada@example.org' );
ck( 'an empty name reads A student', WPCPM_Mentor_Assigned::line( row( 'recX', '  ', array( 'email' => 'ada@example.org' ) ) ), 'A student, WordPress Credits Program 150h, Example University, starts 2 December 2026: ada@example.org' );
ck( 'an institution still an Airtable record ID is left out', WPCPM_Mentor_Assigned::line( row( 'recX', 'Ada Example', array( 'institution' => 'recSEED0000000009' ) ) ), 'Ada Example, WordPress Credits Program 150h, starts 2 December 2026: ada@example.org' );
ck( 'an unreadable start date is left out', WPCPM_Mentor_Assigned::line( row( 'recX', 'Ada Example', array( 'start' => 'soon' ) ) ), 'Ada Example, WordPress Credits Program 150h, Example University: ada@example.org' );

ck( 'a start date before today reads started', WPCPM_Mentor_Assigned::line( row( 'recX', 'Ada Example', array( 'start' => '2026-09-02' ) ) ), 'Ada Example, WordPress Credits Program 150h, Example University, started 2 September 2026: ada@example.org' );
ck( 'the day before today reads started', WPCPM_Mentor_Assigned::line( row( 'recX', 'Ada Example', array( 'start' => '2026-11-12' ) ) ), 'Ada Example, WordPress Credits Program 150h, Example University, started 12 November 2026: ada@example.org' );
ck( 'today reads starts', WPCPM_Mentor_Assigned::line( row( 'recX', 'Ada Example', array( 'start' => '2026-11-13' ) ) ), 'Ada Example, WordPress Credits Program 150h, Example University, starts 13 November 2026: ada@example.org' );
ck( 'a future date reads starts', WPCPM_Mentor_Assigned::line( row( 'recX', 'Ada Example', array( 'start' => '2026-11-14' ) ) ), 'Ada Example, WordPress Credits Program 150h, Example University, starts 14 November 2026: ada@example.org' );
$GLOBALS['now'] = gmmktime( 23, 30, 0, 11, 12, 2026 );
ck( 'today is the site\'s day: on the evening before, the same date still reads starts', WPCPM_Mentor_Assigned::line( row( 'recX', 'Ada Example', array( 'start' => '2026-11-12' ) ) ), 'Ada Example, WordPress Credits Program 150h, Example University, starts 12 November 2026: ada@example.org' );
unset( $GLOBALS['now'] );
$src = (string) file_get_contents( dirname( __DIR__ ) . '/includes/modules/class-wpcpm-mentor-assigned.php' );
ck( 'both words are translatable phrases with a translators\' comment', array( (bool) preg_match( "#/\\* translators: [^*]+\\*/\\s*\\\$\\w+\\[\\] = sprintf\\( __\\( 'started %s', 'wpcredits-program-manager' \\)#", $src ), (bool) preg_match( "#/\\* translators: [^*]+\\*/\\s*\\\$\\w+\\[\\] = sprintf\\( __\\( 'starts %s', 'wpcredits-program-manager' \\)#", $src ) ), array( true, true ) );
ck( 'a test institution needs TEST in capitals, as on the site', array( WPCPM_Test_Institutions::is_test( 'TEST College' ), WPCPM_Test_Institutions::is_test( 'Test College' ), WPCPM_Test_Institutions::is_test( 'TESTING College' ) ), array( true, false, false ) );

echo "\n=== A mentor set on an enrollment on the site ===\n";

/** A key of the site's own: `enr` or `mnt`, then SITE and ten digits. */
function site_key( $prefix, $n ) {
	return sprintf( '%sSITE%010d', $prefix, $n );
}

/** The site keeps the record, nothing frozen, a set of this version holding one imported pair, and 4 December 2026. */
function site_fresh() {
	fresh();
	$GLOBALS['site']          = true;
	$GLOBALS['enr']           = array();
	$GLOBALS['mrec']          = array();
	$GLOBALS['calls']         = array();
	$GLOBALS['reads']         = array();
	$GLOBALS['settings_read'] = array();
	$GLOBALS['deleted']       = array();
	$GLOBALS['cron']          = array();
	$GLOBALS['booked']        = array();
	$GLOBALS['cache_deletes'] = array();
	$GLOBALS['autoload']      = array();
	$GLOBALS['before_delete'] = null;
	$GLOBALS['throw_get']     = array();
	$GLOBALS['stale']         = array();
	$GLOBALS['unmodeled']     = array_merge( $GLOBALS['unmodeled'], $GLOBALS['wpdb']->unmodeled );
	$GLOBALS['wpdb']          = new Assigned_Test_Wpdb();
	$GLOBALS['clock']         = gmmktime( 9, 0, 0, 12, 4, 2026 );
	$GLOBALS['opts'][ WPCPM_Mentor_Assigned::OPT_TOLD ] = array(
		'v'      => 1,
		'seeded' => gmmktime( 0, 0, 0, 11, 1, 2026 ),
		'told'   => array( 'recMNT00000000001' => array( 'recSTU00000000010' ) ),
		'failed' => array(),
		'run'    => array(),
	);
}

/** A mentor record. */
function mrec( $key, $user_id, $state = 'active', $name = 'Mira Example' ) {
	$GLOBALS['mrec'][ $key ] = array( 'state' => $state, 'user_id' => $user_id, 'name' => $name, 'email' => 'mira.' . strtolower( substr( $key, -4 ) ) . '@example.org' );
}

/** An enrollment, its mentor set. */
function enrol( $key, $mentor, $name = 'Ola Example', $email = 'ola@example.org', $state = 'enrolled', $offlist = false ) {
	$GLOBALS['enr'][ $key ] = array( 'mentor' => $mentor, 'name' => $name, 'email' => $email, 'state' => $state, 'offlist' => $offlist );
}

/** The action `move()` fires, heard by the class, after forgetting what was recorded. */
function moved( $key, $from, $to ) {
	clear_records();
	if ( method_exists( 'WPCPM_Mentor_Assigned', 'on_moved' ) ) {
		WPCPM_Mentor_Assigned::on_moved( $key, $from, $to, 7 );
	}
}

/** An action fired as WordPress fires it: the hooked callbacks by priority, each given the arguments it takes. */
function fire( $hook, ...$args ) {
	$on = array_values( array_filter( $GLOBALS['hooks'], function ( $h ) use ( $hook ) { return $h[0] === $hook; } ) );
	usort( $on, function ( $a, $b ) { return $a[2] - $b[2]; } );
	foreach ( $on as $h ) {
		call_user_func_array( $h[1], array_slice( $args, 0, $h[3] ) );
	}
}

/** Forget what was recorded: mail, writes, reads, calls, statements and events booked. */
function clear_records() {
	$GLOBALS['mail']          = array();
	$GLOBALS['writes']        = array();
	$GLOBALS['reads']         = array();
	$GLOBALS['calls']         = array();
	$GLOBALS['booked']        = array();
	$GLOBALS['settings_read'] = array();
	$GLOBALS['wpdb']->statements = array();
}

/** The action as `patch()` fires it for a new mentor: its enrollment names the mentor first, as after a patch. */
function changed( $key, $to, $from = '' ) {
	if ( isset( $GLOBALS['enr'][ $key ] ) && WPCPM_People_Keys::is_mentor_key( trim( (string) $to ) ) ) {
		$GLOBALS['enr'][ $key ]['mentor'] = trim( (string) $to );
	}
	clear_records();
	WPCPM_Mentor_Assigned::on_changed( $key, array( 'mentor' => array( 'from' => $from, 'to' => $to ) ), 7 );
}

/** An event of the teller (its own or the daily one), after forgetting what was recorded; the booked event is spent. */
function event() {
	clear_records();
	unset( $GLOBALS['cron'][ 'wpcpm_people_mentees_tell' ] );
	WPCPM_Mentor_Assigned::tell_owed();
}

/** The pairs' rows: enrollment key => mentor key, oldest first. */
function pairs() {
	$out = array();
	foreach ( $GLOBALS['opts'] as $name => $value ) {
		if ( 0 === strpos( (string) $name, 'wpcpm_people_mentee_owed_' ) ) {
			$out[ opt_id( $name ) ] = array( substr( $name, strlen( 'wpcpm_people_mentee_owed_' ) ), is_array( $value ) && isset( $value['mentor'] ) ? $value['mentor'] : null );
		}
	}
	ksort( $out );
	$pairs = array();
	foreach ( $out as $p ) {
		$pairs[ $p[0] ] = $p[1];
	}
	return $pairs;
}

/** The UTC day's 00:00 of the clock. */
function day_of_clock() {
	return $GLOBALS['clock'] - ( $GLOBALS['clock'] % DAY_IN_SECONDS );
}

/** The set as if `$sent` emails were accepted already under today's run. */
function spent_today( $sent ) {
	$GLOBALS['opts'][ WPCPM_Mentor_Assigned::OPT_TOLD ]['run'] = array( 'id' => day_of_clock(), 'sent' => $sent );
}

/** The emails accepted under today's run, as the set keeps them. */
function sent_today() {
	$o = $GLOBALS['opts'][ WPCPM_Mentor_Assigned::OPT_TOLD ];
	return isset( $o['run']['id'], $o['run']['sent'] ) && day_of_clock() === $o['run']['id'] ? $o['run']['sent'] : 0;
}

/** Each email as its account and its list of students, one line each. */
function mails() {
	return array_map( function ( $m ) { return array( $m['to'], $m['values']['students_list'] ); }, $GLOBALS['mail'] );
}

/** `$n` mentors from `$from`, each set on one enrollment of their own, in one sitting. */
function sitting( $from, $n ) {
	for ( $i = $from; $i < $from + $n; $i++ ) {
		mrec( site_key( 'mnt', $i ), 100 + $i );
		enrol( site_key( 'enr', $i ), site_key( 'mnt', $i ) );
		changed( site_key( 'enr', $i ), site_key( 'mnt', $i ) );
	}
}

ck( 'the names: the row\'s prefix, the event, the lock', array( defined( 'WPCPM_Mentor_Assigned::OWED_PREFIX' ) ? WPCPM_Mentor_Assigned::OWED_PREFIX : null, defined( 'WPCPM_Mentor_Assigned::CRON_TELL' ) ? WPCPM_Mentor_Assigned::CRON_TELL : null, defined( 'WPCPM_Mentor_Assigned::OPT_OWED' ) ), array( 'wpcpm_people_mentee_owed_', 'wpcpm_people_mentees_tell', false ) );

if ( ! method_exists( 'WPCPM_Mentor_Assigned', 'on_changed' ) || ! method_exists( 'WPCPM_Mentor_Assigned', 'tell_owed' ) || ! method_exists( 'WPCPM_Mentor_Assigned', 'init' ) ) {
	ck( 'init(), on_changed() and tell_owed() exist', false, true );
	echo "\n" . ( $fails ? "$fails FAILED\n" : "All checks passed.\n" );
	exit( 1 );
}

WPCPM_Mentor_Assigned::$clock = static function () {
	return $GLOBALS['clock'];
};

$e1 = site_key( 'enr', 1 );
$m1 = site_key( 'mnt', 1 );
$p1 = 'wpcpm_people_mentee_owed_' . $e1;

// With the setting off nothing at all is read past the setting, nothing written, nobody emailed.
site_fresh();
$GLOBALS['site'] = false;
mrec( $m1, 41 );
enrol( $e1, $m1 );
$GLOBALS['opts'][ $p1 ] = array( 'mentor' => $m1, 'token' => 'aaaa' );
changed( $e1, $m1 );
ck( 'off: on_changed() reads the setting and nothing else', array( $GLOBALS['settings_read'], $GLOBALS['reads'], $GLOBALS['calls'], $GLOBALS['wpdb']->statements ), array( array( 'people_on_site' ), array(), array(), array() ) );
ck( 'off: on_changed() writes nothing, books nothing and emails nobody', array( $GLOBALS['writes'], $GLOBALS['booked'], $GLOBALS['mail'], $GLOBALS['opts'][ $p1 ] ), array( array(), array(), array(), array( 'mentor' => $m1, 'token' => 'aaaa' ) ) );
event();
ck( 'off: tell_owed() reads the setting and nothing else', array( $GLOBALS['settings_read'], $GLOBALS['reads'], $GLOBALS['calls'], $GLOBALS['wpdb']->statements ), array( array( 'people_on_site' ), array(), array(), array() ) );
ck( 'off: tell_owed() writes nothing and emails nobody, and the row stays', array( $GLOBALS['writes'], $GLOBALS['mail'], pairs() ), array( array(), array(), array( $e1 => $m1 ) ) );

// The sync's own call of run(), with more mentors waiting than the ceiling: no row is read or written.
fresh();
$GLOBALS['wpdb'] = new Assigned_Test_Wpdb();
go( field( 30 ) );
$r = go( with_new( field( 30 ), 30 ), array( 'by_hand' => true ) );
ck( 'run() alone sends no statement and writes no row, however many wait', array( $r['waiting'], $GLOBALS['wpdb']->statements, pairs() ), array( 5, array(), array() ) );

// The request: it writes the pair and books one event a minute on; it reads no record and sends nothing.
site_fresh();
mrec( $m1, 41 );
enrol( $e1, $m1, '架空 花子', 'hanako@example.org' );
changed( $e1, $m1 );
ck( 'the change: one row of its own, the mentor\'s key and a token, autoload off', array( pairs(), is_array( $GLOBALS['opts'][ $p1 ] ) ? array_keys( $GLOBALS['opts'][ $p1 ] ) : null, $GLOBALS['autoload'] ), array( array( $e1 => $m1 ), array( 'mentor', 'token' ), array( $p1 => 'off' ) ) );
ck( 'and the event booked once, a minute on', $GLOBALS['booked'], array( array( 'wpcpm_people_mentees_tell', $GLOBALS['clock'] + 60 ) ) );
ck( 'the request reads no record, sends nothing, and reads no option but the freeze', array( $GLOBALS['calls'], $GLOBALS['mail'], $GLOBALS['reads'], count( $GLOBALS['wpdb']->statements ) ), array( array(), array(), array( 'wpcpm_people_freeze' ), 1 ) );
$token = $GLOBALS['opts'][ $p1 ]['token'];
changed( $e1, $m1 );
ck( 'the same change again: the row written with a new token, no second event', array( $GLOBALS['opts'][ $p1 ]['token'] !== $token, $GLOBALS['booked'], count( $GLOBALS['cron'] ) ), array( true, array(), 1 ) );
$stored = serialize( $GLOBALS['opts'][ $p1 ] );
ck( 'the row holds no name and no address', array( strpos( $stored, '架空' ), strpos( $stored, 'hanako' ), strpos( $stored, 'mira.' ), strpos( $stored, '@' ) ), array( false, false, false, false ) );
$before = $GLOBALS['opts'];
changed( $e1, '' , $m1 );
$GLOBALS['enr'][ $e1 ]['mentor'] = $m1;
ck( 'a change to no mentor writes, deletes and books nothing', array( $GLOBALS['opts'] === $before, $GLOBALS['wpdb']->statements, $GLOBALS['booked'] ), array( true, array(), array() ) );
changed( $e1, 'nonsense' );
clear_records();
WPCPM_Mentor_Assigned::on_changed( $e1, array( 'hours' => array( 'from' => '4', 'to' => '6' ) ), 7 );
ck( 'nor does a change to a value that is no mentor key, or of the hours only', array( $GLOBALS['opts'] === $before, $GLOBALS['wpdb']->statements ), array( true, array() ) );

// The event: one email, by the email's own rules, and the row gone.
event();
ck( 'the event: one email to the mentor\'s account, as the catalog\'s email', array( count( $GLOBALS['mail'] ), isset( $GLOBALS['mail'][0] ) ? $GLOBALS['mail'][0]['to'] : 0, isset( $GLOBALS['mail'][0] ) ? $GLOBALS['mail'][0]['context'] : '' ), array( 1, 41, 'student-assigned-mentor' ) );
ck( 'its line names the student, the track, the day and the address', isset( $GLOBALS['mail'][0] ) ? $GLOBALS['mail'][0]['values']['students_list'] : '', '架空 花子, WordPress Credits Program 150h, starts 2 December 2026: hanako@example.org' );
ck( 'the told set holds the enrollment under the mentor, the imported pair kept, and the row is gone', array( told_of( $m1 ), told_of( 'recMNT00000000001' ), pairs() ), array( array( $e1 ), array( 'recSTU00000000010' ), array() ) );
ck( 'the run is today\'s UTC day', $GLOBALS['opts'][ WPCPM_Mentor_Assigned::OPT_TOLD ]['run'], array( 'id' => gmmktime( 0, 0, 0, 12, 4, 2026 ), 'sent' => 1 ) );
ck( 'the lock is let go', array_key_exists( 'wpcpm_people_mentees_lock', $GLOBALS['opts'] ), false );
changed( $e1, $m1 );
event();
ck( 'the same change again, and its event: no second email, and the row dropped', array( count( $GLOBALS['mail'] ), pairs() ), array( 0, array() ) );
event();
ck( 'an event with no row sends nothing, reads no record and no option, and sends the table four statements: the freeze, the lock, the list, the lock let go', array( count( $GLOBALS['mail'] ), $GLOBALS['calls'], $GLOBALS['reads'], array_map( function ( $q ) { return strtok( $q, ' ' ); }, $GLOBALS['wpdb']->statements ) ), array( 0, array(), array(), array( 'SELECT', 'INSERT', 'SELECT', 'DELETE' ) ) );
mrec( 'recMNT00000000001', 43 );
enrol( 'recSTU00000000010', 'recMNT00000000001' );
changed( 'recSTU00000000010', 'recMNT00000000001' );
event();
ck( 'a pair the sync told before the switch: no email, the row dropped', array( count( $GLOBALS['mail'] ), pairs() ), array( 0, array() ) );

// A request that dies after the change and before any telling: the row is there, and the next event tells.
site_fresh();
mrec( $m1, 41 );
enrol( $e1, $m1 );
changed( $e1, $m1 );
$GLOBALS['cron'] = array();
ck( 'the request died: the row is written, nothing told', array( pairs(), count( $GLOBALS['mail'] ) ), array( array( $e1 => $m1 ), 0 ) );
event();
$a = count( $GLOBALS['mail'] );
event();
ck( 'the next event tells the mentor once', array( $a, count( $GLOBALS['mail'] ), pairs() ), array( 1, 0, array() ) );

// No set of this version: the first event seeds and tells nobody.
site_fresh();
unset( $GLOBALS['opts'][ WPCPM_Mentor_Assigned::OPT_TOLD ] );
mrec( $m1, 41 );
enrol( $e1, $m1 );
changed( $e1, $m1 );
event();
ck( 'no set yet: the event seeds it with the pair, sends nothing, and the row goes', array( count( $GLOBALS['mail'] ), told_of( $m1 ), pairs() ), array( 0, array( $e1 ), array() ) );

// Two changes at once, each writing its pair: neither loses the other's.
site_fresh();
mrec( $m1, 41 );
mrec( site_key( 'mnt', 2 ), 42 );
enrol( $e1, $m1 );
enrol( site_key( 'enr', 2 ), site_key( 'mnt', 2 ) );
changed( $e1, $m1 );
changed( site_key( 'enr', 2 ), site_key( 'mnt', 2 ) );
ck( 'two changes at once: both rows are there', pairs(), array( $e1 => $m1, site_key( 'enr', 2 ) => site_key( 'mnt', 2 ) ) );

// Two tellers at once: the second finds the lock held and tells nothing; 25 and no more in the day.
site_fresh();
sitting( 1, 30 );
$GLOBALS['nested'] = 0;
$GLOBALS['take']   = function ( $uid ) {
	if ( 0 === $GLOBALS['nested'] ) {
		$GLOBALS['nested'] = count( $GLOBALS['mail'] );
		WPCPM_Mentor_Assigned::tell_owed();
		$GLOBALS['nested'] = count( $GLOBALS['mail'] ) - $GLOBALS['nested'];
	}
	return true;
};
event();
$GLOBALS['take'] = true;
ck( 'two tellers at once: the second tells nothing, and the day holds 25', array( $GLOBALS['nested'], count( $GLOBALS['mail'] ), sent_today(), count( pairs() ) ), array( 0, 25, 25, 5 ) );
event();
ck( 'another event the same day sends nothing', count( $GLOBALS['mail'] ), 0 );
$GLOBALS['clock'] += DAY_IN_SECONDS;
event();
ck( 'the next day the five left are told, and no row stays', array( count( $GLOBALS['mail'] ), pairs() ), array( 5, array() ) );
mrec( site_key( 'mnt', 31 ), 131 );
changed( $e1, site_key( 'mnt', 31 ), $m1 );
changed( $e1, $m1, site_key( 'mnt', 31 ) );
event();
ck( 'a mentor changed away and back is not told about the same student again', array( count( $GLOBALS['mail'] ), pairs(), told_of( site_key( 'mnt', 31 ) ) ), array( 0, array(), array() ) );

// The teller decides to drop a row; before its delete, a change writes the row again: the row stays.
site_fresh();
mrec( $m1, 41 );
mrec( site_key( 'mnt', 2 ), 42 );
mrec( site_key( 'mnt', 9 ), 49 );
enrol( $e1, $m1 );
changed( $e1, $m1 );
$GLOBALS['enr'][ $e1 ]['mentor'] = site_key( 'mnt', 9 );
$GLOBALS['before_delete'] = function () use ( $e1 ) {
	$GLOBALS['enr'][ $e1 ]['mentor'] = site_key( 'mnt', 2 );
	WPCPM_Mentor_Assigned::on_changed( $e1, array( 'mentor' => array( 'from' => site_key( 'mnt', 9 ), 'to' => site_key( 'mnt', 2 ) ) ), 7 );
};
event();
ck( 'a row written again between the teller\'s read and its delete stays', array( count( $GLOBALS['mail'] ), pairs() ), array( 0, array( $e1 => site_key( 'mnt', 2 ) ) ) );
event();
ck( 'and the next event tells the new mentor once', array( mails(), pairs() ), array( array( array( 42, 'Ola Example, WordPress Credits Program 150h, starts 2 December 2026: ola@example.org' ) ), array() ) );

// A student waiting for a decision: the mentor is told once the student is on their list.
site_fresh();
mrec( $m1, 41 );
enrol( $e1, $m1, 'Ola Example', 'ola@example.org', 'registered' );
changed( $e1, $m1 );
event();
event();
$GLOBALS['clock'] += DAY_IN_SECONDS;
event();
ck( 'set on a student waiting for a decision: nothing sent, the row kept through events', array( count( $GLOBALS['mail'] ), pairs() ), array( 0, array( $e1 => $m1 ) ) );
$GLOBALS['enr'][ $e1 ]['state'] = 'enrolled';
event();
$a = count( $GLOBALS['mail'] );
event();
ck( 'the student enrolled: the next event tells the mentor once', array( $a, count( $GLOBALS['mail'] ), pairs() ), array( 1, 0, array() ) );
enrol( site_key( 'enr', 2 ), $m1, 'Ola Example', 'ola@example.org', 'registered' );
changed( site_key( 'enr', 2 ), $m1 );
event();
$GLOBALS['enr'][ site_key( 'enr', 2 ) ]['state'] = 'not_moving_forward';
event();
ck( 'the student turned away instead: the row dropped unsent', array( count( $GLOBALS['mail'] ), pairs() ), array( 0, array() ) );

// Five students set on one mentor in a sitting: one email, five lines, in the list's order.
site_fresh();
mrec( $m1, 41 );
$names = array( 3 => 'Cyd Example', 1 => 'Ada Example', 5 => 'Eve Example', 2 => 'Bea Example', 4 => 'Dan Example' );
foreach ( $names as $i => $name ) {
	enrol( site_key( 'enr', $i ), $m1, $name, strtolower( strtok( $name, ' ' ) ) . '@example.org' );
}
for ( $i = 1; $i <= 5; $i++ ) {
	changed( site_key( 'enr', $i ), $m1 );
}
event();
ck( 'five students on one mentor in a sitting: one email, five lines in the list\'s order, one of the day\'s 25', array( count( $GLOBALS['mail'] ), isset( $GLOBALS['mail'][0] ) ? $GLOBALS['mail'][0]['values']['count'] : '', isset( $GLOBALS['mail'][0] ) ? array_map( function ( $l ) { return strtok( $l, ',' ); }, explode( "\n", $GLOBALS['mail'][0]['values']['students_list'] ) ) : array(), sent_today(), pairs() ), array( 1, '5 students', array_values( $names ), 1, array() ) );
site_fresh();
mrec( $m1, 41 );
mrec( site_key( 'mnt', 2 ), 42 );
for ( $i = 1; $i <= 5; $i++ ) {
	$m = $i <= 3 ? $m1 : site_key( 'mnt', 2 );
	enrol( site_key( 'enr', $i ), $m );
	changed( site_key( 'enr', $i ), $m );
}
event();
ck( 'two mentors with three and two students: two emails', array_map( function ( $m ) { return array( $m['to'], $m['values']['count'] ); }, $GLOBALS['mail'] ), array( array( 41, '3 students' ), array( 42, '2 students' ) ) );

// Many mentors set in one sitting: the brake does not hold them; the ceiling does.
site_fresh();
sitting( 1, 21 );
event();
ck( 'twenty-one mentors set in one sitting: 21 emails', count( $GLOBALS['mail'] ), 21 );
site_fresh();
sitting( 1, 30 );
event();
$a = count( $GLOBALS['mail'] );
$GLOBALS['clock'] += DAY_IN_SECONDS;
event();
ck( 'thirty: 25 that day and 5 the next', array( $a, count( $GLOBALS['mail'] ), pairs() ), array( 25, 5, array() ) );

// A refused send keeps its row and is told once at the next event.
site_fresh();
sitting( 1, 2 );
$GLOBALS['take'] = function ( $uid ) { return 102 !== $uid; };
event();
ck( 'a refused send keeps its row, the accepted one\'s goes', pairs(), array( site_key( 'enr', 2 ) => site_key( 'mnt', 2 ) ) );
$GLOBALS['take'] = true;
event();
$a = mails();
event();
ck( 'and the next event tells it once', array( count( $a ), isset( $a[0] ) ? $a[0][0] : 0, count( $GLOBALS['mail'] ), pairs() ), array( 1, 102, 0, array() ) );
site_fresh();
sitting( 1, 40 );
$GLOBALS['take'] = false;
event();
$GLOBALS['take'] = true;
ck( 'a mailer refusing everything, forty rows: no more attempts in one event than run()\'s cap, and every row kept', array( count( $GLOBALS['mail'] ), count( pairs() ) ), array( 25, 40 ) );

// A mentor with no account is kept, not forgotten, and takes none of the day's places.
site_fresh();
mrec( site_key( 'mnt', 50 ), 0 );
enrol( site_key( 'enr', 50 ), site_key( 'mnt', 50 ) );
changed( site_key( 'enr', 50 ), site_key( 'mnt', 50 ) );
mrec( site_key( 'mnt', 51 ), 151 );
enrol( site_key( 'enr', 51 ), site_key( 'mnt', 51 ) );
changed( site_key( 'enr', 51 ), site_key( 'mnt', 51 ) );
spent_today( 24 );
event();
ck( 'no account: kept in its place, and the pair behind it takes the one place left', array( mails() ? mails()[0][0] : 0, count( $GLOBALS['mail'] ), pairs() ), array( 151, 1, array( site_key( 'enr', 50 ) => site_key( 'mnt', 50 ) ) ) );
$GLOBALS['clock'] += DAY_IN_SECONDS;
event();
ck( 'still no account the next day: kept, nothing sent', array( count( $GLOBALS['mail'] ), count( pairs() ) ), array( 0, 1 ) );
$GLOBALS['mrec'][ site_key( 'mnt', 50 ) ]['user_id'] = 150;
event();
$a = mails();
event();
ck( 'the account made: told once, and the row gone', array( count( $a ), isset( $a[0] ) ? $a[0][0] : 0, count( $GLOBALS['mail'] ), pairs() ), array( 1, 150, 0, array() ) );

// Pairs with nothing left to tell are dropped unsent.
site_fresh();
foreach ( array( 31, 32, 33, 34, 35, 36, 37 ) as $i ) {
	mrec( site_key( 'mnt', $i ), 100 + $i );
	enrol( site_key( 'enr', $i ), site_key( 'mnt', $i ) );
	changed( site_key( 'enr', $i ), site_key( 'mnt', $i ) );
}
mrec( site_key( 'mnt', 39 ), 139 );
$GLOBALS['enr'][ site_key( 'enr', 31 ) ]['mentor'] = site_key( 'mnt', 39 );
unset( $GLOBALS['enr'][ site_key( 'enr', 32 ) ] );
$GLOBALS['mrec'][ site_key( 'mnt', 33 ) ]['state']   = 'inactive';
$GLOBALS['mrec'][ site_key( 'mnt', 34 ) ]['removed'] = true;
$GLOBALS['enr'][ site_key( 'enr', 35 ) ]['removed']  = true;
$GLOBALS['enr'][ site_key( 'enr', 36 ) ]['mentor']   = '';
$GLOBALS['enr'][ site_key( 'enr', 37 ) ]['state']    = 'failed';
$GLOBALS['opts'][ 'wpcpm_people_mentee_owed_junk' ] = 'nonsense';
$GLOBALS['opts'][ 'wpcpm_people_mentee_owed_' . site_key( 'enr', 38 ) ] = array( 'mentor' => 'nonsense', 'token' => 'x' );
event();
ck( 'dropped unsent: another mentor, the enrollment gone, the record inactive, the record removed, the enrollment removed, no mentor, closed off the lists, and rows that hold no pair', array( count( $GLOBALS['mail'] ), pairs() ), array( 0, array() ) );

// Frozen: the change writes its row and books nothing; an event reads the setting and the freeze and nothing else.
site_fresh();
mrec( $m1, 41 );
enrol( $e1, $m1 );
$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => gmmktime( 2, 0, 0, 12, 4, 2026 ) );
changed( $e1, $m1 );
ck( 'frozen: the change writes its row, books nothing, sends nothing', array( pairs(), $GLOBALS['booked'], $GLOBALS['mail'] ), array( array( $e1 => $m1 ), array(), array() ) );
$told_before = $GLOBALS['opts'][ WPCPM_Mentor_Assigned::OPT_TOLD ];
$row_before  = $GLOBALS['opts'][ $p1 ];
event();
ck( 'frozen: an event reads the setting and the freeze\'s row, and nothing else', array( $GLOBALS['settings_read'], $GLOBALS['reads'], $GLOBALS['calls'], $GLOBALS['wpdb']->statements ), array( array( 'people_on_site' ), array(), array(), array( "SELECT option_value FROM wp_options WHERE option_name = 'wpcpm_people_freeze'" ) ) );
ck( 'frozen: nothing sent, the row and the told set as they were', array( $GLOBALS['mail'], $GLOBALS['opts'][ $p1 ], $GLOBALS['opts'][ WPCPM_Mentor_Assigned::OPT_TOLD ] ), array( array(), $row_before, $told_before ) );
unset( $GLOBALS['opts']['wpcpm_people_freeze'] );
$GLOBALS['clock'] += DAY_IN_SECONDS;
event();
$a = count( $GLOBALS['mail'] );
event();
ck( 'after the freeze, the daily event tells once', array( $a, count( $GLOBALS['mail'] ), pairs() ), array( 1, 0, array() ) );
site_fresh();
mrec( $m1, 41 );
enrol( $e1, $m1 );
changed( $e1, $m1 );
$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => gmmktime( 9, 0, 30, 12, 4, 2026 ) );
$GLOBALS['stale']['wpcpm_people_freeze'] = null;
event();
ck( 'a freeze begun behind the request\'s back: the event tells nothing', array( count( $GLOBALS['mail'] ), pairs() ), array( 0, array( $e1 => $m1 ) ) );

// Every row is read, in pages: rows that wait never hold back the rows behind them.
site_fresh();
mrec( $m1, 41 );
for ( $i = 1; $i <= 200; $i++ ) {
	enrol( site_key( 'enr', $i ), $m1, 'Ola Example', 'ola@example.org', 'registered' );
	changed( site_key( 'enr', $i ), $m1 );
}
mrec( site_key( 'mnt', 2 ), 42 );
enrol( site_key( 'enr', 999 ), site_key( 'mnt', 2 ) );
changed( site_key( 'enr', 999 ), site_key( 'mnt', 2 ) );
event();
ck( '200 waiting rows ahead of a tellable one: it is told at the first event, and the 200 stay', array( array_column( $GLOBALS['mail'], 'to' ), count( pairs() ), isset( pairs()[ site_key( 'enr', 999 ) ] ) ), array( array( 42 ), 200, false ) );
site_fresh();
mrec( $m1, 0 );
for ( $i = 1; $i <= 449; $i++ ) {
	enrol( site_key( 'enr', $i ), $m1 );
	changed( site_key( 'enr', $i ), $m1 );
}
mrec( site_key( 'mnt', 2 ), 42 );
enrol( site_key( 'enr', 450 ), site_key( 'mnt', 2 ), 'Ola Example', 'ola@example.org', 'enrolled', true );
enrol( site_key( 'enr', 451 ), site_key( 'mnt', 2 ) );
changed( site_key( 'enr', 450 ), site_key( 'mnt', 2 ) );
changed( site_key( 'enr', 451 ), site_key( 'mnt', 2 ) );
event();
$listings = count( array_filter( $GLOBALS['wpdb']->statements, function ( $q ) { return 0 === strpos( $q, 'SELECT option_id' ); } ) );
ck( '451 rows, the last tellable and the one before it enrolled at a status off the lists: told at the first event, read in three pages', array( array_column( $GLOBALS['mail'], 'to' ), count( pairs() ), isset( pairs()[ site_key( 'enr', 450 ) ] ), $listings ), array( array( 42 ), 450, true, 3 ) );

// The teller keeps its lock while it sends, and stops when the lock is no longer its own.
site_fresh();
sitting( 1, 4 );
$GLOBALS['take'] = function ( $uid ) {
	if ( 101 === $uid ) {
		// The lock's time passes during this send.
		$GLOBALS['opts']['wpcpm_people_mentees_lock'] = '1';
	}
	return true;
};
event();
$GLOBALS['take'] = true;
$first = array_column( $GLOBALS['mail'], 'to' );
event();
$second = array_column( $GLOBALS['mail'], 'to' );
ck( 'the lock\'s time passed during a send: the teller stops, a second teller tells the rest, each mentor told once in all', array( $first, $second, pairs() ), array( array( 101 ), array( 102, 103, 104 ), array() ) );
site_fresh();
sitting( 1, 4 );
$GLOBALS['take'] = function ( $uid ) {
	if ( 102 === $uid ) {
		// Another request holds the lock now.
		$GLOBALS['opts']['wpcpm_people_mentees_lock'] = (string) ( time() + 250 );
	}
	return true;
};
event();
$GLOBALS['take'] = true;
$first = array_column( $GLOBALS['mail'], 'to' );
$rows  = array_keys( pairs() );
unset( $GLOBALS['opts']['wpcpm_people_mentees_lock'] );
event();
ck( 'the lock taken by another request in the middle of a run: the sending stops, the rows not sent stay, the next event tells them once', array( $first, $rows, array_column( $GLOBALS['mail'], 'to' ), pairs() ), array( array( 101, 102 ), array( site_key( 'enr', 3 ), site_key( 'enr', 4 ) ), array( 103, 104 ), array() ) );
site_fresh();
sitting( 1, 1 );
$extends = 0;
$GLOBALS['take'] = function () use ( &$extends ) {
	$extends = count( array_filter( $GLOBALS['wpdb']->statements, function ( $q ) { return 0 === strpos( $q, 'UPDATE wp_options SET option_value = ' ) && false !== strpos( $q, 'AND option_value = ' ); } ) );
	return true;
};
event();
$GLOBALS['take'] = true;
ck( 'the lock is held longer once after the pairs are read, before the first email', $extends, 1 );

// An event that finds the lock held books the next one.
site_fresh();
mrec( $m1, 41 );
enrol( $e1, $m1 );
changed( $e1, $m1 );
$GLOBALS['opts']['wpcpm_people_mentees_lock'] = (string) ( time() + 200 );
event();
ck( 'the lock held: nothing sent, the row kept, the next event booked a minute on', array( count( $GLOBALS['mail'] ), pairs(), $GLOBALS['booked'] ), array( 0, array( $e1 => $m1 ), array( array( 'wpcpm_people_mentees_tell', $GLOBALS['clock'] + 60 ) ) ) );
clear_records();
WPCPM_Mentor_Assigned::tell_owed();
ck( 'and with one booked already, not booked again', array( $GLOBALS['booked'], count( $GLOBALS['mail'] ) ), array( array(), 0 ) );
unset( $GLOBALS['opts']['wpcpm_people_mentees_lock'] );

// A student enrolled is told about within a minute: the move books the teller when a row waits on it.
site_fresh();
mrec( $m1, 41 );
enrol( $e1, $m1, 'Ola Example', 'ola@example.org', 'registered' );
changed( $e1, $m1 );
event();
$GLOBALS['enr'][ $e1 ]['state'] = 'enrolled';
moved( $e1, 'registered', 'enrolled' );
ck( 'the move of an enrollment a row waits on books the event, reading that one row and no record', array( $GLOBALS['booked'], $GLOBALS['calls'], $GLOBALS['wpdb']->statements, $GLOBALS['writes'] ), array( array( array( 'wpcpm_people_mentees_tell', $GLOBALS['clock'] + 60 ) ), array(), array( "SELECT option_value FROM wp_options WHERE option_name = 'wpcpm_people_mentee_owed_" . $e1 . "'" ), array() ) );
event();
ck( 'and the event it booked tells the mentor', array_column( $GLOBALS['mail'], 'to' ), array( 41 ) );
enrol( site_key( 'enr', 2 ), $m1 );
moved( site_key( 'enr', 2 ), 'registered', 'enrolled' );
ck( 'a move of an enrollment with no row books nothing', $GLOBALS['booked'], array() );
changed( site_key( 'enr', 2 ), $m1 );
$GLOBALS['cron'] = array();
$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => gmmktime( 2, 0, 0, 12, 4, 2026 ) );
moved( site_key( 'enr', 2 ), 'registered', 'enrolled' );
ck( 'frozen: the move books nothing and reads no row', array( $GLOBALS['booked'], $GLOBALS['wpdb']->statements ), array( array(), array() ) );
unset( $GLOBALS['opts']['wpcpm_people_freeze'] );
$GLOBALS['site'] = false;
moved( site_key( 'enr', 2 ), 'registered', 'enrolled' );
ck( 'off: the move reads the setting and nothing else', array( $GLOBALS['settings_read'], $GLOBALS['reads'], $GLOBALS['wpdb']->statements, $GLOBALS['booked'] ), array( array( 'people_on_site' ), array(), array(), array() ) );
$GLOBALS['site'] = true;

// A fault inside the teller ends only the teller.
site_fresh();
sitting( 1, 3 );
$GLOBALS['throw_at'] = 2;
$thrown = 'none';
try {
	event();
} catch ( Throwable $e ) {
	$thrown = get_class( $e );
}
$GLOBALS['throw_at'] = 0;
ck( 'run() throws on the second email: the teller ends quietly, the lock is let go, the rows stay', array( $thrown, array_key_exists( 'wpcpm_people_mentees_lock', $GLOBALS['opts'] ), count( pairs() ) ), array( 'none', false, 3 ) );
event();
ck( 'and the next event tells the rest once', array_column( $GLOBALS['mail'], 'to' ), array( 102, 103 ) );
site_fresh();
sitting( 1, 3 );
$GLOBALS['throw_get'] = array( site_key( 'enr', 2 ) => true );
$thrown = 'none';
try {
	event();
} catch ( Throwable $e ) {
	$thrown = get_class( $e );
}
$GLOBALS['throw_get'] = array();
ck( 'one pair\'s read throws: the others are told, and its row stays', array( $thrown, array_column( $GLOBALS['mail'], 'to' ), pairs() ), array( 'none', array( 101, 103 ), array( site_key( 'enr', 2 ) => site_key( 'mnt', 2 ) ) ) );

// Only the pairs written down are sent.
site_fresh();
mrec( $m1, 41 );
enrol( site_key( 'enr', 1 ), $m1, 'Ada Example', 'ada@example.org' );
enrol( site_key( 'enr', 2 ), $m1, 'Bea Example', 'bea@example.org' );
enrol( site_key( 'enr', 3 ), $m1, 'Cyd Example', 'cyd@example.org' );
changed( site_key( 'enr', 2 ), $m1 );
event();
ck( 'three students on the list, one written down: the email names that one, and the told set gains that one', array( mails(), told_of( $m1 ) ), array( array( array( 41, 'Bea Example, WordPress Credits Program 150h, starts 2 December 2026: bea@example.org' ) ), array( site_key( 'enr', 2 ) ) ) );

// The change is written down before a later listener on the same action can fail.
site_fresh();
mrec( $m1, 41 );
enrol( $e1, $m1 );
// The views and the accounts hook the action before this class does, at the default priority.
$GLOBALS['hooks'] = array( array( 'wpcpm_enrollment_changed', function () { throw new RuntimeException( 'a later listener fails' ); }, 10, 3 ) );
WPCPM_Mentor_Assigned::init();
$thrown = 'none';
try {
	fire( 'wpcpm_enrollment_changed', $e1, array( 'mentor' => array( 'from' => '', 'to' => $m1 ) ), 7 );
} catch ( RuntimeException $e ) {
	$thrown = $e->getMessage();
}
ck( 'a listener hooked earlier at the default priority throws: the row is written already', array( $thrown, pairs() ), array( 'a later listener fails', array( $e1 => $m1 ) ) );

// A mentor record erased: the event passes over it, sends nothing and leaves no row owing it.
$erased_fields = array( 'name' => 'Erased', 'email' => '', 'profile' => '', 'sponsorship' => array(), 'answers' => array(), 'help_desk' => '' );
site_fresh();
mrec( $m1, 41 );
enrol( $e1, $m1 );
changed( $e1, $m1 );
$GLOBALS['mrec'][ $m1 ] = array_merge( $GLOBALS['mrec'][ $m1 ], $erased_fields );
event();
ck( 'an owed row, the mentor erased: the next event sends nothing and leaves no row', array( mails(), pairs() ), array( array(), array() ) );

// The student erased instead: the mentor set on what is left of the enrollment is told nothing about it.
site_fresh();
mrec( $m1, 41 );
enrol( $e1, $m1 );
changed( $e1, $m1 );
$GLOBALS['enr'][ $e1 ] = array_merge( $GLOBALS['enr'][ $e1 ], array( 'name' => 'Erased', 'email' => '', 'username' => '' ) );
event();
ck( 'an owed row, the student erased: the next event sends nothing and leaves no row', array( mails(), pairs() ), array( array(), array() ) );

// Half erased (its name and address blank, its profile not): not yet erased, so told as before.
site_fresh();
mrec( $m1, 41 );
enrol( $e1, $m1 );
changed( $e1, $m1 );
$GLOBALS['mrec'][ $m1 ] = array_merge( $GLOBALS['mrec'][ $m1 ], $erased_fields, array( 'profile' => 'A profile not yet blanked' ) );
event();
ck( 'a mentor record half erased is not passed over: told, and its row gone once told', array( count( $GLOBALS['mail'] ), pairs() ), array( 1, array() ) );

// The eraser drops the rows owing a mentor it erases: only that mentor's, each only while it holds the value read.
$m2 = site_key( 'mnt', 2 );
$e2 = site_key( 'enr', 2 );
$e3 = site_key( 'enr', 3 );
$forget = function ( $key ) {
	clear_records();
	return method_exists( 'WPCPM_Mentor_Assigned', 'forget_mentor' ) ? WPCPM_Mentor_Assigned::forget_mentor( $key ) : null;
};
site_fresh();
mrec( $m1, 41 );
mrec( $m2, 42 );
enrol( $e1, $m1 );
enrol( $e2, $m1 );
enrol( $e3, $m2 );
changed( $e1, $m1 );
changed( $e2, $m1 );
changed( $e3, $m2 );
$GLOBALS['mail'] = array();
ck( 'forget_mentor(): the rows owing that mentor go, another mentor\'s stays, and nobody is emailed', array( $forget( $m1 ), pairs(), $GLOBALS['mail'] ), array( array( 'deleted' => 2, 'left' => 0 ), array( $e3 => $m2 ), array() ) );
ck( 'forget_mentor() of a mentor owed nothing deletes nothing', array( $forget( $m1 ), pairs() ), array( array( 'deleted' => 0, 'left' => 0 ), array( $e3 => $m2 ) ) );
$GLOBALS['before_delete'] = function () use ( $e3, $m2 ) {
	$GLOBALS['opts'][ 'wpcpm_people_mentee_owed_' . $e3 ] = array( 'mentor' => $m2, 'token' => 'written-again' );
};
ck( 'a row written again for the same mentor in the moment before its delete is kept, and said', array( $forget( $m2 ), pairs() ), array( array( 'deleted' => 0, 'left' => 1 ), array( $e3 => $m2 ) ) );
ck( 'and the next call deletes it', array( $forget( $m2 ), pairs() ), array( array( 'deleted' => 1, 'left' => 0 ), array() ) );
changed( $e1, $m1 );
$GLOBALS['before_delete'] = function () use ( $e1, $m2 ) {
	$GLOBALS['opts'][ 'wpcpm_people_mentee_owed_' . $e1 ] = array( 'mentor' => $m2, 'token' => 'another-mentor' );
};
ck( 'a row written again for another mentor in that moment is kept, and owes the erased mentor nothing', array( $forget( $m1 ), pairs() ), array( array( 'deleted' => 0, 'left' => 0 ), array( $e1 => $m2 ) ) );
$GLOBALS['wpdb']->statements = array();
ck( 'forget_mentor() of a value that is no mentor key reads and deletes nothing', array( $forget( 'nonsense' ), $forget( '' ), $GLOBALS['wpdb']->statements, pairs() ), array( array( 'deleted' => 0, 'left' => 0 ), array( 'deleted' => 0, 'left' => 0 ), array(), array( $e1 => $m2 ) ) );

// The hooks.
$GLOBALS['hooks'] = array();
$GLOBALS['cron']  = array();
WPCPM_Mentor_Assigned::init();
ck( 'init() without the daily run\'s class: on_changed() on the enrollment\'s change at priority 5, before the views and the accounts, on_moved() on its move, tell_owed() on its own event, nothing on the daily one, nothing scheduled', array( $GLOBALS['hooks'], $GLOBALS['cron'] ), array( array( array( 'wpcpm_enrollment_changed', array( 'WPCPM_Mentor_Assigned', 'on_changed' ), 5, 3 ), array( 'wpcpm_enrollment_moved', array( 'WPCPM_Mentor_Assigned', 'on_moved' ), 10, 4 ), array( 'wpcpm_people_mentees_tell', array( 'WPCPM_Mentor_Assigned', 'tell_owed' ), 10, 0 ) ), array() ) );
if ( ! class_exists( 'WPCPM_Student_Graduation' ) ) {
	/** The daily event's owner, as far as `init()` reads it. */
	class WPCPM_Student_Graduation {
		const CRON_DAILY = 'wpcpm_enrollments_daily';
	}
}
$GLOBALS['hooks'] = array();
WPCPM_Mentor_Assigned::init();
ck( 'init() with it: tell_owed() on the daily event too', $GLOBALS['hooks'], array( array( 'wpcpm_enrollment_changed', array( 'WPCPM_Mentor_Assigned', 'on_changed' ), 5, 3 ), array( 'wpcpm_enrollment_moved', array( 'WPCPM_Mentor_Assigned', 'on_moved' ), 10, 4 ), array( 'wpcpm_people_mentees_tell', array( 'WPCPM_Mentor_Assigned', 'tell_owed' ), 10, 0 ), array( 'wpcpm_enrollments_daily', array( 'WPCPM_Mentor_Assigned', 'tell_owed' ), 10, 0 ) ) );
ck( 'and no statement the suite does not know was sent', array_merge( $GLOBALS['unmodeled'], $GLOBALS['wpdb']->unmodeled ), array() );
$GLOBALS['site'] = false;

echo "\n=== The source: no names in a log line ===\n";
$src = (string) file_get_contents( dirname( __DIR__ ) . '/includes/modules/class-wpcpm-mentor-assigned.php' );
ck( 'the class logs nothing', (bool) preg_match( '/\b(error_log|WPCPM_Log|trigger_error)\b/', $src ), false );
$outside = (string) preg_replace( '/public static function init\(\)[^{]*\{.*?\n\t\}\n/s', '', $src );
ck( 'and hooks only in init()', array( (bool) preg_match( '/\badd_(action|filter)\s*\(/', $src ), (bool) preg_match( '/\badd_(action|filter)\s*\(/', $outside ) ), array( true, false ) );
preg_match_all( '/\bwp_(schedule_(single_)?event|clear_scheduled_hook|unschedule_event|unschedule_hook)\s*\([^;]*;/', $src, $scheduling );
ck( 'and books only its own single event, a minute on, and clears none', $scheduling[0], array( 'wp_schedule_single_event( self::now() + self::TELL_AFTER, self::CRON_TELL );' ) );
$main = (string) file_get_contents( dirname( __DIR__ ) . '/wpcredits-program-manager.php' );
ck( 'the plugin calls init() inside wpcpm_bootstrap() and clears the event inside wpcpm_deactivate()', array( (bool) preg_match( '/function wpcpm_bootstrap\(\) \{(?:(?!\n\}).)*?\n\tWPCPM_Mentor_Assigned::init\(\);/s', $main ), (bool) preg_match( "/function wpcpm_deactivate\\(\\) \\{(?:(?!\\n\\}).)*?\\n\\twp_unschedule_hook\\( 'wpcpm_people_mentees_tell' \\);/s", $main ) ), array( true, true ) );

echo "\n" . ( $fails ? "$fails FAILED\n" : "All checks passed.\n" );
exit( $fails ? 1 : 0 );
